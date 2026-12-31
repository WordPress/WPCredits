<?php
/**
 * Which institution the viewer is, what a claim costs, and the four roster groups.
 *
 * Four things are asserted here that nothing else can assert. That `resolve_institution()`
 * reads the switcher argument with `text()` and not `key()`, proved by a record ID with
 * capitals in it that `sanitize_key()` would quietly ruin. That `claim()` spends nothing
 * before it is sure: a 4KB paste, an unknown record type and a record on somebody else's
 * roster each refuse with the stubbed Airtable client untouched, and the client counts
 * every call so a regression shows as a number rather than as a slow page. That the
 * live decision is made on the **Students** row's link and never on the reports row's own,
 * proved by a fixture where the two disagree: the member of the institution the Students
 * table names is allowed, and the member of the one the reports row names is refused.
 *
 * And that a claim carries the roster's columns and not the row. The stand-in answers with
 * `Accessibility needs` and `Notes` whatever field list it was sent - which is the honest
 * behavior, since Airtable's `fields[]` is a request and not a promise - and the fence has
 * to be what removes them. The disclosure was made to the program, not to the school
 * (design spec 7.5), and `claim()` is the one call in the module that turns a record ID
 * into live Airtable columns.
 *
 * The refusal is compared byte for byte every time, because "not yours", "no such record"
 * and "the base said 404" reading differently is a membership oracle.
 *
 * Each of the three ways a report resolves to a student has its own fixture, because the
 * link branches carry no traffic yet - both sides of the link are empty on all 795 rows -
 * and an untested branch is the one that breaks on the day somebody fills the column in.
 * The counted calls are what tells them apart: the link route reads two records and no
 * lookup, the address route reads one and then filters, and neither of the two guards in
 * front of an unfiltered lookup lets one be sent.
 *
 * Once the site keeps the students' and mentors' record, a claim and the cheap subject are
 * decided on the school the enrollment names, read from the record (the store, the keys and
 * the reader real, on post stand-ins), and Airtable is asked nothing: the stand-in fails every
 * request then. With the setting off, every request the claims above made is recorded and
 * pinned as it was before the record could decide anything. Two further runs of the suite in
 * a process of their own: one with the record's classes not loaded, and the single-student
 * export, real, on the same real policy, claim and record, beside the student card's verdict.
 *
 * Run from the plugin root:  php bin/test-institution-roster.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['users']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['manage']      = array();
$GLOBALS['memberships'] = array();
$GLOBALS['settled']     = array();
$GLOBALS['umeta']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['opts']        = array();
$GLOBALS['audit']       = array();
$GLOBALS['air']         = array(
	'calls'    => array(),
	'log'      => array(),
	'records'  => array(),
	'students' => array(),
);
$GLOBALS['people_on_site'] = false;

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_User {
	public $ID = 0, $roles = array(), $display_name = '', $user_email = '';
	public function __construct( $id = 0, $name = '', $email = '' ) { $this->ID = $id; $this->display_name = $name; $this->user_email = $email; }
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_status = 'private', $post_author = '0', $post_title = '';
	public function __construct( $id = 0, $type = '' ) { $this->ID = $id; $this->post_type = $type; }
}

function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function apply_filters( $t, $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $v ) ) ); }
function sanitize_textarea_field( $v ) { return (string) $v; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_date( $format ) { return gmdate( $format ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function is_multisite() { return false; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_user_by( $f, $v ) { return isset( $GLOBALS['users'][ (int) $v ] ) ? $GLOBALS['users'][ (int) $v ] : false; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_get_current_user() { return isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? $GLOBALS['users'][ $GLOBALS['uid'] ] : new WP_User( 0 ); }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ''; }
// The site's own record, as its store reads it: the posts in `$GLOBALS['posts']`, their meta one row per value in
// `$GLOBALS['pmeta']`, as core keeps it. Nothing stores a post until the record's checks near the end, so every check
// before them reads no post, and `$GLOBALS['post_queries']` counts every query the record was asked.
$GLOBALS['posts']        = array();
$GLOBALS['post_queries'] = 0;
function get_post_meta( $id, $k = '', $single = false ) {
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $k ] : array();
	return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows;
}
function get_post( $id = null ) { return is_object( $id ) ? $id : ( isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null ); }
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
/**
 * The query, as far as the record's store asks it: by type, status, author or `author__in`, and one meta pair,
 * compared without regard to letter case as the database compares it, in post ID order, IDs when asked.
 *
 * @param array $a The query's arguments.
 * @return array
 */
function get_posts( $a = array() ) {
	++$GLOBALS['post_queries'];
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) {
			continue;
		}
		if ( isset( $a['post_status'] ) && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) {
			continue;
		}
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) {
			continue;
		}
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $a['meta_key'] ) ) {
			$rows = isset( $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ) ? $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] : array();
			$low  = array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows );
			if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), $low, true ) ) ) {
				continue;
			}
		}
		$out[] = $post;
	}
	usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
	return ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}
function user_can( $u, $c ) {
	$id = is_object( $u ) ? $u->ID : (int) $u;
	return WPCPM_Roles::CAP_MANAGE === $c && in_array( $id, $GLOBALS['manage'], true );
}
function current_user_can( $c ) { return user_can( $GLOBALS['uid'], $c ); }

/**
 * `get_users()` with the one thing that matters here: the database's collation.
 *
 * MySQL's default collation is case-insensitive, so a meta query for `recABC…` also
 * returns a row holding `recabc…`, and every caller in this plugin has to check the case
 * again in PHP. The stand-in matches case-insensitively on purpose, so a caller that
 * forgot fails here rather than in production.
 *
 * @param array $args Only `meta_key` and `meta_value` are honored.
 * @return WP_User[]
 */
function get_users( $args = array() ) {
	$key   = isset( $args['meta_key'] ) ? (string) $args['meta_key'] : '';
	$value = isset( $args['meta_value'] ) ? (string) $args['meta_value'] : '';
	$out   = array();

	foreach ( $GLOBALS['umeta'] as $id => $meta ) {
		if ( ! isset( $meta[ $key ] ) || ! is_scalar( $meta[ $key ] ) ) {
			continue;
		}

		if ( 0 !== strcasecmp( (string) $meta[ $key ], $value ) ) {
			continue;
		}

		if ( isset( $GLOBALS['users'][ (int) $id ] ) ) {
			$out[] = $GLOBALS['users'][ (int) $id ];
		}
	}

	return $out;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

/**
 * `WPCPM_Mentors_Sync::fields()` as the real file declares it, parsed out of the source.
 *
 * The stand-in has to answer `fields()` because the fence takes every column name from
 * there, and a hand-copied map would let this suite go on passing after the real names
 * moved. So the pairs are read out of the real file and the assertion below names the ones
 * this module depends on: rename `Accessibility needs` in the base and in `fields()`, and
 * the check that the fence withholds it goes on testing the column that is really there.
 *
 * @return array<string, string> `fields()` key to Airtable column name.
 */
function mentors_fields_from_source() {
	$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php' );

	if ( ! preg_match( '/public static function fields\(\).*?\n\t\}/s', $source, $body ) ) {
		return array();
	}

	// Only `'key' => 'value',` pairs, so the filter name the body opens with - a quoted
	// string with no arrow in front of it - is not read as a column.
	preg_match_all( "/'([a-z_]+)'\s*=>\s*'([^']*)',/", $body[0], $pairs, PREG_SET_ORDER );

	$fields = array();

	foreach ( $pairs as $pair ) {
		$fields[ $pair[1] ] = $pair[2];
	}

	return $fields;
}

$GLOBALS['mentor_fields'] = mentors_fields_from_source();

/*
 * Stand-ins for everything the roster leans on, each to its contract. The policy, the
 * cohort, the program, the request reader, the pipeline index and the roster index itself
 * are loaded for real below: the point of this suite is what those five do together.
 */
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	/** Stands in for the mentors sync: the record-ID shape, the column names, and the two status lists. */
	class WPCPM_Mentors_Sync {
		const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
		public static function is_record_id( $value ) { return (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) ); }
		public static function fields() { return $GLOBALS['mentor_fields']; }
		public static function tracked_statuses( $settings = null ) {
			return array(
				'active' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' ),
				'past'   => array( 'Graduate', 'Dropped out' ),
				'all'    => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation', 'Graduate', 'Dropped out' ),
			);
		}
		/** A stored link as text, as the real one reads a value that names no record (the views' program row asks it). */
		public static function resolve_stored( $value, $type ) { return is_scalar( $value ) ? trim( (string) $value ) : ''; }
		/** The username a WordPress.org profile address names, '' for none (the views' mentor card asks it). */
		public static function wporg_username( $profile ) { return preg_match( '#profiles\.wordpress\.org/([^/]+)#', (string) $profile, $m ) ? $m[1] : ''; }
	}
}
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	/** Stands in for the students sync: the three meta keys, and the account for a report record. */
	class WPCPM_Students_Sync {
		const META_RECORD_ID  = 'wpcpm_student_record_id';
		const META_PROGRAM    = 'wpcpm_student_program';
		const META_MENTOR     = 'wpcpm_student_mentor';
		const META_INSTITUTION = 'wpcpm_student_institution';
		public static function user_for_record( $record_id ) {
			$found = get_users( array( 'meta_key' => self::META_RECORD_ID, 'meta_value' => (string) $record_id ) );
			return empty( $found[0] ) ? null : $found[0];
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/** Stands in for the members module: the live stamp, and the flag the switcher's fallback queries. */
	class WPCPM_Institution_Members {
		const LEVEL_REPRESENTATIVE = 'representative';
		const LEVEL_TUTOR          = 'tutor';
		/** The level the account holds: a tutor where the fixture says so (`$GLOBALS['levels']`), a representative otherwise, as the real class reads it. */
		public static function level_of( $user = null ) {
			$id = is_object( $user ) ? (int) $user->ID : (int) $user;
			return isset( $GLOBALS['levels'][ $id ] ) && 'tutor' === $GLOBALS['levels'][ $id ] ? 'tutor' : 'representative';
		}
		const META_ACTIVE = 'wpcpm_institution_active';
		public static function institution_of( $user = null ) {
			$id = is_object( $user ) ? $user->ID : (int) $user;
			$mine = isset( $GLOBALS['memberships'][ $id ] ) ? $GLOBALS['memberships'][ $id ] : array();
			return empty( $mine[0] ) ? '' : (string) $mine[0];
		}
		public static function memberships_of( $user = null ) {
			$record = self::institution_of( $user );
			return '' === $record ? array() : array( $record );
		}
		public static function is_member( $user = null ) { return '' !== self::institution_of( $user ); }
	}
}
if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/** Stands in for the agreement module: whether that institution's gate is open. */
	class WPCPM_Institution_Agreement {
		const STAGE_ORDER     = array( 'First Contact Made', 'Confirmed' );
		const TERMINAL_STAGES = array( 'Not Moving Forward', 'SPAM' );
		public static function is_settled( $record_id ) { return in_array( $record_id, $GLOBALS['settled'], true ); }
	}
}
if ( ! class_exists( 'WPCPM_Settings' ) ) {
	/** Stands in for the settings: the two table IDs a claim reads, and whether the site keeps the record (`$GLOBALS['people_on_site']`). */
	class WPCPM_Settings {
		public static function get() {
			return array(
				'students_table' => 'tblStudents',
				'reports_table'  => 'tblReports',
				'people_on_site' => ! empty( $GLOBALS['people_on_site'] ),
			);
		}
		public static function get_value( $key, $fallback = null ) {
			$settings = self::get();
			return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
	/** Stands in for the audit log: one row per recorded event, kept for inspection. */
	class WPCPM_Institution_Audit {
		const GROUND_MANAGER = 'manager';
		const GROUND_MEMBER  = 'member';
		const GROUND_TUTOR   = 'tutor';
		const GROUND_SYSTEM  = 'system';
		const EVIDENCE_INDEX = 'index';
		const EVIDENCE_CACHE = 'cache';
		const EVIDENCE_LIVE  = 'live';
		public static function record( array $entry ) {
			$GLOBALS['audit'][] = $entry;
			return count( $GLOBALS['audit'] );
		}
	}
}
if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/**
	 * Stands in for the Airtable client, counting every call it is asked to make.
	 *
	 * `formula_in()` and `link_ids()` reproduce the real ones so the formula this suite
	 * inspects is the formula the base would have been sent; the source check further down
	 * asserts the real file still declares all four members by these names.
	 *
	 * `fields[]` is recorded and then **ignored**: the whole row is answered whatever was
	 * asked for. That is the point of it. Airtable's field list is a request and not a
	 * promise, so a base that answers with a column nobody asked for is exactly what the
	 * fence on the way out is for, and a stand-in that honored the list would prove nothing
	 * about it.
	 *
	 * Every request is also kept, in order, in `$GLOBALS['air']['log']`, which nothing clears: the recording of every
	 * request the claims made with the setting off. Once the site keeps the record, every request fails as it is
	 * recorded, so a claim that still asked Airtable shows in what it answers as well as in the count.
	 */
	class WPCPM_Airtable {
		public function __construct( $settings = null ) {}
		/** Keep the request just recorded, and refuse it once the site keeps the record: nothing may be asked of Airtable then. */
		private static function asked() {
			$GLOBALS['air']['log'][] = end( $GLOBALS['air']['calls'] );
			return empty( $GLOBALS['people_on_site'] ) ? null : new WP_Error( 'wpcpm_test_site_mode', 'Airtable was asked while the site keeps the record.' );
		}
		public function get_record( $table, $record_id ) {
			$GLOBALS['air']['calls'][] = array( 'get_record', $table, (string) $record_id );
			$refused                   = self::asked();

			if ( null !== $refused ) {
				return $refused;
			}

			if ( ! isset( $GLOBALS['air']['records'][ (string) $record_id ] ) ) {
				return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 404): NOT_FOUND', array( 'status' => 404 ) );
			}

			$answer = $GLOBALS['air']['records'][ (string) $record_id ];

			if ( $answer instanceof WP_Error ) {
				return $answer;
			}

			return array( 'id' => (string) $record_id, 'fields' => $answer );
		}
		public function fetch_page( $table, array $args = array() ) {
			$formula                   = isset( $args['formula'] ) ? (string) $args['formula'] : '';
			$GLOBALS['air']['calls'][] = array( 'fetch_page', $table, $formula, isset( $args['fields'] ) ? (array) $args['fields'] : array() );
			$refused                   = self::asked();

			if ( null !== $refused ) {
				return $refused;
			}

			if ( isset( $GLOBALS['air']['fetch_error'] ) && $GLOBALS['air']['fetch_error'] instanceof WP_Error ) {
				return $GLOBALS['air']['fetch_error'];
			}

			// No filter is no filter: the base answers an empty `filterByFormula` with every
			// row of the table, not with none of them. The stand-in has to be honest about that
			// or the guard against ever sending one could not be shown to be doing anything.
			if ( '' === $formula ) {
				$all = array();

				foreach ( $GLOBALS['air']['students'] as $id => $fields ) {
					$all[] = array( 'id' => (string) $id, 'fields' => $fields );
				}

				return array( 'records' => $all, 'offset' => null );
			}

			// One match that is not a row. Airtable does not answer like this; a proxy, a
			// truncated body or a decode that half worked can, and a claim has to fail closed
			// on it rather than fatally on the type hint behind it.
			if ( ! empty( $GLOBALS['air']['malformed'] ) ) {
				return array( 'records' => array( 'not a row at all' ), 'offset' => null );
			}

			// Only the one formula shape this class ever sends is understood, which is itself
			// an assertion: a claim that built any other formula finds nobody here.
			if ( ! preg_match( "/^LOWER\(\{Email\}\) = '(.*)'$/", $formula, $m ) ) {
				return array( 'records' => array(), 'offset' => null );
			}

			$records = array();

			foreach ( $GLOBALS['air']['students'] as $id => $fields ) {
				$email = isset( $fields['Email'] ) ? strtolower( (string) $fields['Email'] ) : '';

				if ( $email === $m[1] ) {
					$records[] = array( 'id' => (string) $id, 'fields' => $fields );
				}
			}

			return array( 'records' => $records, 'offset' => null );
		}
		public function formula_in( $field, array $values, $lower = false ) {
			// A client that cannot build a formula is not a state the caller can reach on its
			// own - an address it could not filter on was refused an instant earlier - which is
			// why the guard behind it needs a way to be reached at all. Deleted, that guard
			// sends a lookup with no filter, and the answer above is the whole table.
			if ( ! empty( $GLOBALS['air']['no_formula'] ) ) {
				return '';
			}

			$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );

			if ( empty( $values ) ) {
				return '';
			}

			$tests = array();

			foreach ( $values as $value ) {
				$tests[] = $lower
					? sprintf( "LOWER({%s}) = '%s'", $field, strtolower( $value ) )
					: sprintf( "{%s} = '%s'", $field, $value );
			}

			return 1 === count( $tests ) ? $tests[0] : 'OR(' . implode( ',', $tests ) . ')';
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
		public static function flatten( $value, $glue = ', ' ) {
			if ( is_array( $value ) ) {
				return isset( $value['name'] ) ? (string) $value['name'] : implode( $glue, array_map( 'strval', $value ) );
			}

			return is_scalar( $value ) ? (string) $value : '';
		}
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once __DIR__ . '/../includes/class-wpcpm-refusal-meter.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
// The site's own record, real, on the post stand-ins above: the keys, the states, the store and the one reader. With
// the setting off nothing of theirs is reached, which the recording below holds to.
//
// A run of this suite as `unloaded-child` loads none of the record's classes and stands in the reader alone, saying
// the site keeps the record: the one state in which the site cannot read the record it is in charge of. What that run
// answers is read by the check of it further down.
$unloaded_child = isset( $argv[1] ) && 'unloaded-child' === $argv[1];
if ( $unloaded_child ) {
	/** The reader alone, saying the site keeps the record. */
	class WPCPM_People {
		public static function on_site() { return true; }
	}
} else {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
}
// The real rule for a test name and the one helper that asks it (Ruling 21).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
if ( ! function_exists( '_x' ) ) {
	function _x( $text, $context, $domain = 'default' ) { return $text; }
}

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
 * Sign somebody in and clear both request arrays.
 *
 * Every resolver assertion starts from nothing in the request, so a leftover argument
 * cannot make the next one pass.
 *
 * @param int $user_id Who is looking.
 */
function viewing( $user_id ) {
	$GLOBALS['uid'] = (int) $user_id;
	$_GET           = array();
	$_POST          = array();
}

/**
 * Forget every call the stubbed client was asked to make, and every way it was told to fail.
 *
 * Both failures are cleared here rather than at the end of the block that set them, so a
 * fixture left standing cannot make the next assertion pass for the wrong reason.
 */
function reset_calls() {
	$GLOBALS['air']['calls'] = array();
	unset( $GLOBALS['air']['fetch_error'] );
	unset( $GLOBALS['air']['no_formula'] );
	unset( $GLOBALS['air']['malformed'] );
}

/**
 * What a refused claim looks like, whatever refused it.
 *
 * @param mixed $result What claim() returned.
 * @return string The code and message, or a description of what came back instead.
 */
function refusal_of( $result ) {
	if ( ! $result instanceof WP_Error ) {
		return 'not a WP_Error: ' . gettype( $result );
	}

	return $result->get_error_code() . '|' . $result->get_error_message();
}

/* ---- the fixture ---------------------------------------------------------- */

$A     = 'rec' . str_repeat( 'A', 14 );
$B     = 'rec' . str_repeat( 'B', 14 );
$MIX   = 'recMiXeDcAsE12345';                 // 3 + 14, with capitals sanitize_key() would eat.
$EMPTY = 'rec' . str_repeat( 'E', 14 );       // In the index, first, and nobody acts for it.
$GHOST = 'rec' . str_repeat( 'G', 14 );       // Well-formed, and the index has never heard of it.

$S_CURRENT = 'recS' . str_repeat( '1', 13 );
$S_WAITING = 'recS' . str_repeat( '2', 13 );
$S_PAST    = 'recS' . str_repeat( '3', 13 );
$S_NONE    = 'recS' . str_repeat( '4', 13 );
$S_SPAM    = 'recS' . str_repeat( '5', 13 );
$S_DUPE    = 'recS' . str_repeat( '6', 13 );
$S_ODD     = 'recS' . str_repeat( '7', 13 );
$S_BLANK   = 'recS' . str_repeat( '8', 13 );
$S_H2      = 'recS' . str_repeat( '9', 13 );
$S_B1      = 'recB' . str_repeat( '1', 13 );
$S_STALE   = 'recT' . str_repeat( '1', 13 );
$S_TWICE_1 = 'recW' . str_repeat( '1', 13 );
$S_TWICE_2 = 'recW' . str_repeat( '2', 13 );
$S_LINKED  = 'recL' . str_repeat( '1', 13 );   // Only the `Students` link finds this one.

$R_CURRENT = 'recR' . str_repeat( '1', 13 );
$R_STALE   = 'recR' . str_repeat( '2', 13 );
$R_ORPHAN  = 'recR' . str_repeat( '3', 13 );
$R_TWICE   = 'recR' . str_repeat( '4', 13 );
$R_LINKED  = 'recR' . str_repeat( '5', 13 );   // One `Students` link, and an address naming somebody else.
$R_TWO     = 'recR' . str_repeat( '6', 13 );   // Two, which is a student nobody can name.
$R_JUNK    = 'recR' . str_repeat( '7', 13 );   // A link that is not a record ID.
$R_NOMAIL  = 'recR' . str_repeat( '8', 13 );   // No link and no address: the 3 rows in the base.

$GLOBALS['users'] = array(
	1  => new WP_User( 1, 'Manager', 'manager@example.org' ),
	2  => new WP_User( 2, 'Member of A', 'a@example.org' ),
	3  => new WP_User( 3, 'Member of B', 'b@example.org' ),
	4  => new WP_User( 4, 'Stranger', 'nobody@example.org' ),
	5  => new WP_User( 5, 'Member of the mixed-case institution', 'mix@example.org' ),
	10 => new WP_User( 10, 'Ada Example', 'ada@example.org' ),
	11 => new WP_User( 11, 'Stale Example', 'stale@example.org' ),
	12 => new WP_User( 12, 'Orphan Example', 'orphan@example.org' ),
	13 => new WP_User( 13, 'Twice Example', 'twice@example.org' ),
	14 => new WP_User( 14, 'Reports-only Example', 'reports-only@example.org' ),
	15 => new WP_User( 15, 'Students-side Example', 'students-side@example.org' ),
	16 => new WP_User( 16, 'Another school Example', 'other@example.org' ),
	17 => new WP_User( 17, 'Case-mangled Example', 'mangled@example.org' ),
	18 => new WP_User( 18, 'Linked Example', 'linked@example.org' ),
	19 => new WP_User( 19, 'Two-students Example', 'two@example.org' ),
	20 => new WP_User( 20, 'Junk-link Example', 'junk@example.org' ),
	21 => new WP_User( 21, 'No-address Example', 'no-address@example.org' ),
);
$GLOBALS['manage']      = array( 1 );
$GLOBALS['memberships'] = array(
	2 => array( $A ),
	3 => array( $B ),
	5 => array( $MIX ),
);
$GLOBALS['settled'] = array( $A, $B, $MIX );

// The student accounts: the stamp the sync wrote, and the report record each was read from.
$GLOBALS['umeta'] = array(
	5  => array( WPCPM_Institution_Members::META_ACTIVE => 1 ),
	2  => array( WPCPM_Institution_Members::META_ACTIVE => 1 ),
	3  => array( WPCPM_Institution_Members::META_ACTIVE => 1 ),
	10 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_CURRENT,
	),
	11 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_STALE,
	),
	12 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_ORPHAN,
	),
	13 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_TWICE,
	),
	// Four more accounts of A, one per way the report-to-student join can go, so that each
	// of them gets past the cheap decision and is answered by the live read rather than by
	// step 2. None of them carries a program row, so none reaches the unlinked list below.
	18 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_LINKED,
	),
	19 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_TWO,
	),
	20 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_JUNK,
	),
	21 => array(
		WPCPM_Students_Sync::META_INSTITUTION => $A,
		WPCPM_Students_Sync::META_RECORD_ID   => $R_NOMAIL,
	),
);

/* ---- the pipeline index, written through the real writer ------------------ */

WPCPM_Institutions_Index::write(
	array(
		$EMPTY => array( 'record_id' => $EMPTY, 'name' => 'Nobody University', 'stage' => 'Confirmed' ),
		$A     => array( 'record_id' => $A, 'name' => 'Universidad Example ', 'stage' => 'Confirmed' ),
		$B     => array( 'record_id' => $B, 'name' => 'Beta Institute', 'stage' => 'Confirmed' ),
		$MIX   => array( 'record_id' => $MIX, 'name' => '', 'stage' => 'Confirmed' ),
	),
	1756800000
);

/* ---- the roster index, written through the real writer -------------------- */

/**
 * One roster row, in the shape the students sync hands over.
 *
 * @param string $record_id Students record ID.
 * @param array  $extra     What this row is about: status, start, reports, institution.
 * @return array
 */
function roster_row( $record_id, array $extra = array() ) {
	return array_merge(
		array(
			'record_id'   => $record_id,
			'name'        => 'Student ' . substr( $record_id, 3, 4 ),
			'email'       => strtolower( $record_id ) . '@example.org',
			'status'      => 'In Sensei',
			'institution' => 'rec' . str_repeat( 'A', 14 ),
			'start'       => '2026-02-16',
			'end'         => '2026-06-30',
			'has_mentor'  => true,
			'reports'     => array(),
			'user_id'     => 0,
		),
		$extra
	);
}

$rows_a = array(
	$S_CURRENT => roster_row( $S_CURRENT, array( 'reports' => array( $R_CURRENT ), 'user_id' => 10 ) ),
	$S_WAITING => roster_row( $S_WAITING, array( 'has_mentor' => false ) ),
	$S_PAST    => roster_row( $S_PAST, array( 'status' => 'Graduate', 'reports' => array( 'recP' . str_repeat( '1', 13 ) ) ) ),
	$S_NONE    => roster_row( $S_NONE, array( 'status' => 'Not moving forward' ) ),
	$S_SPAM    => roster_row( $S_SPAM, array( 'status' => 'SPAM' ) ),
	$S_DUPE    => roster_row( $S_DUPE, array( 'status' => 'Duplicated' ) ),
	$S_ODD     => roster_row( $S_ODD, array( 'status' => 'In Sensei Self-onboarding' ) ),
	$S_BLANK   => roster_row( $S_BLANK, array( 'status' => '' ) ),
	$S_H2      => roster_row( $S_H2, array( 'start' => '2026-09-01', 'reports' => array( 'recH' . str_repeat( '2', 13 ) ) ) ),
	$S_STALE   => roster_row( $S_STALE, array( 'reports' => array( $R_STALE ), 'user_id' => 11 ) ),
);
$rows_b = array(
	$S_B1 => roster_row( $S_B1, array( 'institution' => $B, 'has_mentor' => false ) ),
);

WPCPM_Roster_Index::write_all(
	array( $A => $rows_a, $B => $rows_b ),
	array(),
	array( $A => array(), $B => array() ),
	array(),
	1756800000
);

/* ---- what Airtable would answer ------------------------------------------- */

$GLOBALS['air']['students'] = array(
	// `Accessibility needs` and `Notes` are on the two rows a claim actually resolves to,
	// answered by the stand-in whatever field list it was sent, because the fence is the one
	// on the way out and this is the row it has to cut down.
	$S_CURRENT => array(
		'Email'                    => 'Ada@Example.org',
		'Educational Institutions' => array( $A ),
		'Full Name'                => 'Ada Example',
		'Status'                   => 'In Sensei',
		'Accessibility needs'      => 'A disclosure the school must never see',
		'Notes'                    => 'A note the program keeps about this student',
		// Neither withheld by name nor disclosed: simply not on the list. An allowlist drops
		// it; a denylist of the two names above would let it through.
		'Phone'                    => '+1 555 0100',
	),
	$S_STALE   => array( 'Email' => 'stale@example.org', 'Educational Institutions' => array( $B ) ),
	$S_B1      => array(
		'Email'                    => 'beta@example.org',
		'Educational Institutions' => array( $B ),
		'Full Name'                => 'Beta Example',
		'Accessibility needs'      => 'A disclosure the school must never see',
		'Notes'                    => 'A note the program keeps about this student',
	),
	$S_TWICE_1 => array( 'Email' => 'twice@example.org', 'Educational Institutions' => array( $A ) ),
	$S_TWICE_2 => array( 'Email' => 'Twice@Example.org', 'Educational Institutions' => array( $A ) ),
	$S_LINKED  => array( 'Email' => 'linked@example.org', 'Educational Institutions' => array( $A ), 'Full Name' => 'Linked Example', 'Phone' => '+1 555 0100' ),
);
$GLOBALS['air']['records'] = array(
	// The reports rows. Note the institution each names on its own side: `Educational
	// institution`, lowercase i, and deliberately the wrong school on the first two.
	$R_CURRENT => array( 'Email' => 'ada@example.org', 'Educational institution' => array( $B ) ),
	$R_STALE   => array( 'Email' => 'stale@example.org', 'Educational institution' => array( $A ) ),
	$R_ORPHAN  => array( 'Email' => 'nobody-in-students@example.org', 'Educational institution' => array( $A ) ),
	$R_TWICE   => array( 'Email' => 'twice@example.org', 'Educational institution' => array( $A ) ),
	// The `Students` link, empty on all 795 rows of the base today and filled in here, since
	// the day somebody fills it in is the day it becomes the join every claim takes. Each of
	// these carries `ada@example.org` as well, which names a **different** Students row: the
	// address is the fallback, so a claim that took it when a link was there is visible.
	$R_LINKED  => array( 'Email' => 'ada@example.org', 'Students' => array( $S_LINKED ), 'Educational institution' => array( $A ) ),
	$R_TWO     => array( 'Email' => 'ada@example.org', 'Students' => array( $S_LINKED, $S_CURRENT ), 'Educational institution' => array( $A ) ),
	$R_JUNK    => array( 'Email' => 'ada@example.org', 'Students' => array( 'recNOPE' ), 'Educational institution' => array( $A ) ),
	// Three reports rows in the base have no address at all, and this is one of them.
	$R_NOMAIL  => array( 'Educational institution' => array( $A ) ),
);

foreach ( $GLOBALS['air']['students'] as $id => $fields ) {
	$GLOBALS['air']['records'][ $id ] = $fields;
}

$R = 'WPCPM_Institution_Roster';
$P = 'WPCPM_Institution_Policy';

/* ---- the fixture is the shape the plugin believes in ---------------------- */

// The run without the record's classes: four claims by the member of A, a malformed value, a Students ID, a report
// record and a key the site made, each refused; then what was counted, asked and looked in, and what the cheap subject
// and the public reader answer.
if ( $unloaded_child ) {
	$GLOBALS['people_on_site'] = true;
	$answers                   = array();
	foreach ( array( 'not a key', $S_CURRENT, $R_CURRENT, 'enrSITE0000000062' ) as $asked ) {
		$answers[] = refusal_of( WPCPM_Institution_Roster::claim( $asked, $P::ACT_VIEW_REPORT, 'report', 2 ) );
	}
	echo json_encode(
		array(
			'loaded'   => array( class_exists( 'WPCPM_People_Keys', false ), class_exists( 'WPCPM_Enrollments', false ), class_exists( 'WPCPM_Enrollment_States', false ) ),
			'claims'   => $answers,
			'counted'  => refusals_of( 2 ),
			'requests' => count( $GLOBALS['air']['calls'] ),
			'queries'  => $GLOBALS['post_queries'],
			'subject'  => WPCPM_Institution_Roster::cached_subject( $S_CURRENT, 'student' ),
			'reader'   => WPCPM_Institution_Roster::enrollment_for( $S_CURRENT, 'student' ),
		)
	);
	exit( 0 );
}

// A run of this suite as `export-child <key> <reader> <on|off>` sends account 61's single-student file through the real
// export, on the real policy, the real claim and the record: the student card's verdict, then the file or the refusal,
// then how many requests Airtable was asked. Account 61's stamp names School B, the record places her at School A, and
// her own key is `valid` (her enrollment's), `empty`, `malformed` (no key once read) or `unknown` (well shaped, held by
// no enrollment); the reader is School A's member, School B's or an Administrator. The handler ends the request, which
// is why each is a run of its own.
//
// Four keys more. `empty-with-role` and `unknown-with-role` are the two above on an account with the student role, and
// `removed` names an enrollment the record removed, on such an account too. `shared` is one Students row that became two
// tracks: an enrollment at School A she dropped out of, keyed by that row's Students ID, and the one she is on at School
// B, keyed by its Students Reports ID; her key is the Students ID, and the claim decides on the one she is on. The run
// also prints whether the card draws the download link, asked as the card asks it, and the file's course mark, read by
// the report form's stand-in from the enrollment the export names.
//
// Four keys more, read through the real views (`shared_fixture()`): two enrollments of hers that share one Students ID,
// one at each school, the one at School A keyed by that Students ID. `shared-closed-a-first` and `shared-closed-b-first`
// close both, School A's graduated and School B's dropped out, made in either order; `shared-a-current-b-first` keeps
// School A's current; `shared-same-school` keeps School A's current and places the other at School A too, made last. The
// views write her account's keys and the schools' rows, the roster index holds the rows, and the run prints beside the
// rest what the views wrote and what the record answers each key (`data`), the roster file of each school this reader is
// allowed (`rosters`) and the single-student file whole (`file`). `shared-fifty-pending-a-first` and
// `shared-fifty-closed-b-first` put School B's on the 50-hour track, its answers that form's: waiting to graduate, made
// last, or dropped out, made first, as in the two closed ones.
if ( isset( $argv[1] ) && 'export-child' === $argv[1] ) {
	function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false; }
	function check_admin_referer( $action = -1, $arg = '_wpnonce' ) { return true; }
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function sanitize_title( $s ) { return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
	function sanitize_file_name( $s ) { return (string) $s; }
	function nocache_headers() {}
	function wp_die( $message = '', $code = 0 ) { throw new Exception( 'wp_die:' . $code . ':' . $message ); }
	/**
	 * The report form's two answers the export asks: its course marks, one on every track but the 50-hour one, whose
	 * form asks three, and their values as the real one reads them once the site keeps the record, from the enrollment
	 * the key names (`WPCPM_People::enrollment()`); none with the setting off.
	 */
	class WPCPM_Student_Report_Form {
		public static function fields( $track = '' ) {
			$marks = '50h' === $track ? array( 'Fifty mark 1', 'Fifty mark 2', 'Fifty mark 3' ) : array( 'Course mark A' );
			$form  = array();
			foreach ( $marks as $mark ) {
				$form[ $mark ] = array( 'label' => $mark, 'type' => 'number', 'group' => 'onboarding' );
			}
			return $form;
		}
		public static function image_columns() { return array(); }
		public static function values( $key ) {
			if ( empty( $GLOBALS['people_on_site'] ) ) {
				return array();
			}
			$enrollment = WPCPM_People::enrollment( trim( (string) $key ), WPCPM_People::SOURCE_RECORD );
			return null === $enrollment ? new WP_Error( 'wpcpm_no_record', 'Your record could not be found in the program data.' ) : array_map( 'strval', is_array( $enrollment['answers'] ) ? $enrollment['answers'] : array() );
		}
	}
	// The views the mentor calls read an account's keys from: the shared runs load the real ones (`shared_fixture()`), the
	// others hold none, as a site that has not kept the record yet does.
	if ( 0 !== strpos( (string) ( $argv[2] ?? '' ), 'shared-' ) ) {
		class WPCPM_People_Views {
			public static function account_keys_for( $user_id, $profiles = true ) {
				return array();
			}
		}
	}
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster-view.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-view.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';

	$school_a = 'recSCHOOLA0000001';
	$school_b = 'recSCHOOLB0000001';
	$keys     = array(
		'valid'             => 'recREP0000000061A',
		'empty'             => '',
		'malformed'         => 'not a key',
		'unknown'           => 'recUNKNOWN0000061',
		'empty-with-role'   => '',
		'unknown-with-role' => 'recUNKNOWN0000061',
		'removed'           => 'recREP0000000079A',
		'shared'            => 'recSTU0000000076S',
	);
	$through_views = in_array( $argv[2] ?? '', array( 'shared-closed-a-first', 'shared-closed-b-first', 'shared-a-current-b-first', 'shared-same-school', 'shared-fifty-pending-a-first', 'shared-fifty-closed-b-first' ), true );
	$readers  = array(
		'member-a' => 40,
		'member-b' => 41,
		'admin'    => 1,
	);

	$GLOBALS['people_on_site']  = isset( $argv[4] ) && 'on' === $argv[4];
	$GLOBALS['users'][40]       = new WP_User( 40, 'Member of School A', 'member-a@example.org' );
	$GLOBALS['users'][41]       = new WP_User( 41, 'Member of School B', 'member-b@example.org' );
	$GLOBALS['users'][61]       = new WP_User( 61, 'Źdźbło Łąkowe', 'zdzblo.lakowe@example.org' );
	$GLOBALS['memberships'][40] = array( $school_a );
	$GLOBALS['memberships'][41] = array( $school_b );
	$GLOBALS['settled']         = array( $school_a, $school_b );
	$GLOBALS['umeta'][61]       = array(
		WPCPM_Students_Sync::META_INSTITUTION => $school_b,
		WPCPM_Students_Sync::META_RECORD_ID   => isset( $keys[ $argv[2] ?? '' ] ) ? $keys[ $argv[2] ] : '',
		WPCPM_Students_Sync::META_PROGRAM     => array( 'name' => 'Źdźbło Łąkowe', 'program' => 'In Sensei', 'hours' => '12' ),
	);
	$person = array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo.lakowe@example.org', 'track' => 'track-a', 'status' => 'In Sensei', 'hours' => '12' );

	$data = array();
	if ( $through_views ) {
		$data = shared_fixture( $argv[2], $school_a, $school_b );
	} elseif ( 'shared' === ( $argv[2] ?? '' ) ) {
		record_enrollment( 'recSTU0000000076S', 61, array_merge( $person, array( 'status' => 'Dropped out', 'state' => 'dropped_out', 'current' => '0', 'institution' => $school_a, 'answers' => array( 'Course mark A' => 'A-ONLY-76' ) ) ), array( 'students' => 'recSTU0000000076S' ) );
		record_enrollment( 'recREP0000000076B', 61, array_merge( $person, array( 'state' => 'enrolled', 'current' => '1', 'institution' => $school_b, 'answers' => array( 'Course mark A' => 'B-76' ) ) ), array( 'students' => 'recSTU0000000076S', 'reports' => 'recREP0000000076B' ) );
	} else {
		record_enrollment( 'recREP0000000061A', 61, array_merge( $person, array( 'state' => 'enrolled', 'current' => '1', 'institution' => $school_a ) ), array( 'students' => 'recSTU0000000061B', 'reports' => 'recREP0000000061A' ) );
	}
	if ( 'removed' === ( $argv[2] ?? '' ) ) {
		record_enrollment( 'recREP0000000079A', 61, array_merge( $person, array( 'state' => 'enrolled', 'current' => '1', 'institution' => $school_a ) ), array( 'reports' => 'recREP0000000079A' ), WPCPM_People_Keys::STATUS_REMOVED );
	}
	if ( in_array( $argv[2] ?? '', array( 'empty-with-role', 'unknown-with-role', 'removed' ), true ) ) {
		$GLOBALS['users'][61]->roles = array( WPCPM_Roles::ROLE_STUDENT );
	}

	$GLOBALS['uid'] = isset( $readers[ $argv[3] ?? '' ] ) ? $readers[ $argv[3] ] : 0;
	$_GET           = array( WPCPM_Institution_Export::ARG_STUDENT => '61' );
	$card           = WPCPM_Institution_Student_View::shows( 61 );
	$decision       = new ReflectionMethod( 'WPCPM_Institution_Student_View', 'decision' );
	if ( PHP_VERSION_ID < 80100 ) {
		$decision->setAccessible( true );
	}
	$link = $card && ! empty( $decision->invoke( null, 61, null, WPCPM_Institution_Policy::ACT_EXPORT )['allowed'] );

	// Each school's roster file, for a reader the policy allows it, from the rows the views wrote.
	$rosters = array();
	if ( $through_views ) {
		foreach ( array( 'a' => $school_a, 'b' => $school_b ) as $which => $school ) {
			$allowed            = WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_EXPORT, WPCPM_Institution_Policy::subject_institution( $school ) );
			$rosters[ $which ] = empty( $allowed['allowed'] ) ? '' : ltrim( WPCPM_Institution_Export::csv( WPCPM_Institution_Export::roster_matrix( $school, '', $allowed ) ), "\xEF\xBB\xBF" );
		}
	}

	ob_start();
	register_shutdown_function(
		static function () use ( $card, $link, $through_views, $data, $rosters ) {
			$sent = ltrim( (string) ob_get_clean(), "\xEF\xBB\xBF" );
			$rows = 0 === strpos( $sent, 'wp_die:' ) ? array() : array_map( static function ( $line ) { return str_getcsv( $line, ',', '"', '\\' ); }, explode( "\n", trim( $sent ) ) );
			$mark = isset( $rows[0] ) ? array_search( 'Course mark A', $rows[0], true ) : false;
			$out  = array(
				'card'     => $card,
				'link'     => $link,
				'sent'     => 0 === strpos( $sent, 'wp_die:' ) ? trim( $sent ) : ( isset( $rows[1][1] ) ? 'the file of ' . $rows[1][1] : 'nothing' ),
				'mark'     => false === $mark ? null : ( isset( $rows[1][ $mark ] ) ? $rows[1][ $mark ] : null ),
				'requests' => count( $GLOBALS['air']['calls'] ),
			);
			if ( $through_views ) {
				$out['data']    = $data;
				$out['rosters'] = $rosters;
				$out['file']    = 0 === strpos( $sent, 'wp_die:' ) ? '' : $sent;
			}
			echo json_encode( $out, JSON_UNESCAPED_UNICODE );
		}
	);
	try {
		WPCPM_Institution_Export::handle_student();
	} catch ( Exception $e ) {
		echo $e->getMessage();
	}
	exit( 0 );
}

echo "=== The stand-ins ===\n";

ck( 'every fixture record ID is well-formed',
	array_map( array( 'WPCPM_Mentors_Sync', 'is_record_id' ), array( $A, $B, $MIX, $EMPTY, $GHOST, $S_CURRENT, $R_CURRENT ) ),
	array( true, true, true, true, true, true, true ) );

// The pattern is declared on the Airtable client now; the Mentors sync keeps a one-release alias.
$airtable_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php' );
preg_match( "/const RECORD_ID_PATTERN\s*=\s*'([^']+)'/", $airtable_src, $m );
ck( 'the record-ID pattern is the one the plugin uses', isset( $m[1] ) ? $m[1] : '', WPCPM_Mentors_Sync::RECORD_ID_PATTERN );

$airtable_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php' );
foreach ( array( 'get_record', 'fetch_page', 'formula_in', 'link_ids', 'flatten' ) as $method ) {
	ck( "the real Airtable client still declares $method()", false !== strpos( $airtable_src, 'function ' . $method . '(' ), true );
}

$settings_src = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php' );
ck( 'and the settings still name both tables',
	array( false !== strpos( $settings_src, "'students_table'" ), false !== strpos( $settings_src, "'reports_table'" ) ),
	array( true, true ) );

$declared = array_intersect_key(
	$GLOBALS['mentor_fields'],
	array_flip( array_merge( WPCPM_Institution_Roster::disclosed_keys(), array( WPCPM_Institution_Roster::KEY_WITHHELD ) ) )
);
ksort( $declared );

ck( 'the mentors sync declares every Students column this fence is built from, spelled its way',
	$declared,
	array(
		'student_access'      => 'Accessibility needs',
		'student_email'       => 'Email',
		'student_end'         => 'End Date',
		'student_import_key'  => 'Site import key',
		'student_institution' => 'Educational Institutions',
		'student_mentor'      => 'Mentor',
		'student_profile'     => 'WP Profile',
		'student_record_name' => 'Full Name',
		'student_start'       => 'Start Date',
		'student_status'      => 'Status',
		'student_study'       => 'Your field of study',
		// The trailing space is the column's real name, and it is here rather than in the
		// fence so that nobody tidying one file quietly changes what the other one reads.
		'student_tutor'       => 'Tutor ',
		'student_tutors'      => 'Tutors official',
	) );

$stub = new WPCPM_Airtable();
$open = $stub->fetch_page( 'tblStudents', array() );
reset_calls();

ck( 'and the stand-in answers a lookup with no filter the way the base does, with every row',
	count( $open['records'] ), count( $GLOBALS['air']['students'] ) );

/* ---- 5.5: which institution the viewer is --------------------------------- */

echo "\n=== resolve_institution() ===\n";

viewing( 2 );
ck( 'a member gets their own institution', WPCPM_Institution_Roster::resolve_institution( 2, false ), $A );

viewing( 2 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = $B;
ck( 'a member asking for another institution still gets their own',
	WPCPM_Institution_Roster::resolve_institution( 2, false ), $A );
ck( 'even if the caller passed the manager flag by mistake',
	WPCPM_Institution_Roster::resolve_institution( 2, true ), $A );

viewing( 1 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = $B;
ck( 'a manager with the switcher gets the institution it names',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $B );
ck( 'and nothing at all without the capability flag',
	WPCPM_Institution_Roster::resolve_institution( 1, false ), '' );

viewing( 1 );
$_POST[ WPCPM_Institution_Roster::ARG_VIEW ] = $B;
ck( 'the switcher is honoured from a posted form too, where a query string does not survive',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $B );

viewing( 1 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = $GHOST;
ck( 'a record the index has never read is not accepted, and the fallback stands',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $A );

viewing( 1 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = 'not a record id';
ck( 'nor is a value that is not a record ID',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $A );

viewing( 1 );
ck( 'with no argument a manager lands on the first institution in index order with a live member',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $A );

viewing( 4 );
ck( 'a stranger gets nothing', WPCPM_Institution_Roster::resolve_institution( 4, false ), '' );
viewing( 0 );
ck( 'and so does nobody', WPCPM_Institution_Roster::resolve_institution( null, false ), '' );

echo "\n--- the switcher argument is read with text(), never key() ---\n";

viewing( 1 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = $MIX;
ck( 'sanitize_key() really would ruin this record ID', sanitize_key( $MIX ) === $MIX, false );
ck( 'text() hands the record ID back exactly as it arrived', WPCPM_Request::text( WPCPM_Institution_Roster::ARG_VIEW ), $MIX );
ck( 'key() would have lowercased it', WPCPM_Request::key( WPCPM_Institution_Roster::ARG_VIEW ), strtolower( $MIX ) );
ck( 'so the manager reaches the mixed-case institution', WPCPM_Institution_Roster::resolve_institution( 1, true ), $MIX );

viewing( 1 );
$_GET[ WPCPM_Institution_Roster::ARG_VIEW ] = strtolower( $MIX );
ck( 'and the lowercased spelling names nothing the index holds',
	WPCPM_Institution_Roster::resolve_institution( 1, true ), $A );

echo "\n--- the switcher's own list ---\n";

ck( 'every index row, in index order, one entry each',
	WPCPM_Institution_Roster::switcher_options(),
	array(
		$EMPTY => 'Nobody University',
		$A     => 'Universidad Example',
		$B     => 'Beta Institute',
		// The two records in the base with no Name fall back to the ID, which is what the
		// grid shows beside the row; an entry with an empty label is one nobody can pick.
		$MIX   => $MIX,
	) );

// A test institution is listed where a real one is, its entry reading "(Test)" after its name: the
// Viewing as list takes text only, and the order and the other entries are as they were (Task 3).
$TEST_ID   = 'recTESTINSTITUT01';
$held_rows = WPCPM_Institutions_Index::rows();
WPCPM_Institutions_Index::write( $held_rows + array( $TEST_ID => array( 'record_id' => $TEST_ID, 'name' => 'TEST - Example Institution', 'stage' => 'Confirmed' ) ), 1756800000 );
ck( 'a test institution reads "(Test)" after its name in the list, in its place, the real entries unchanged',
	WPCPM_Institution_Roster::switcher_options(),
	array(
		$EMPTY   => 'Nobody University',
		$A       => 'Universidad Example',
		$B       => 'Beta Institute',
		$MIX     => $MIX,
		$TEST_ID => 'TEST - Example Institution (Test)',
	) );
WPCPM_Institutions_Index::write( $held_rows, 1756800000 );

/* ---- 5.3: claim() --------------------------------------------------------- */

echo "\n=== claim(): step 1, the shape, before anything reaches the network ===\n";

viewing( 2 );
reset_calls();
$paste = str_repeat( 'rec0123456789AB ', 256 );   // 4KB of well-formed-looking rubbish.
ck( 'a 4KB paste is 4096 bytes', strlen( $paste ), 4096 );
ck( 'and is refused', refusal_of( WPCPM_Institution_Roster::claim( $paste, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'with the client untouched', count( $GLOBALS['air']['calls'] ), 0 );

reset_calls();
ck( 'a record type this class cannot resolve is refused as well',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'agreement', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'with the client untouched', count( $GLOBALS['air']['calls'] ), 0 );

echo "\n=== claim(): step 2, the cheap decision ===\n";

reset_calls();
ck( "a member reaching for another institution's student is refused",
	refusal_of( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'before any request', count( $GLOBALS['air']['calls'] ), 0 );
ck( 'and a cheap refusal is not logged', count( $GLOBALS['audit'] ), 0 );

reset_calls();
ck( "a member reaching for another institution's report is refused",
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 3 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'before any request', count( $GLOBALS['air']['calls'] ), 0 );

reset_calls();
ck( 'a record nothing on this site has heard of is refused for a member',
	refusal_of( WPCPM_Institution_Roster::claim( $GHOST, $P::ACT_VIEW_STUDENT, 'student', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'before any request', count( $GLOBALS['air']['calls'] ), 0 );

ck( 'nothing cached is an institution-less subject',
	WPCPM_Institution_Roster::cached_subject( $GHOST, 'student' ),
	array( 'type' => 'student', 'id' => $GHOST, 'institution_ids' => array(), 'evidence' => 'cache' ) );
ck( "a Students record is placed by the row's own institution",
	WPCPM_Institution_Roster::cached_subject( $S_B1, 'student' ),
	array( 'type' => 'student', 'id' => $S_B1, 'institution_ids' => array( $B ), 'evidence' => 'cache' ) );
ck( "a report record with an account is placed by the account's stamp",
	WPCPM_Institution_Roster::cached_subject( $R_CURRENT, 'report' ),
	array( 'type' => 'student', 'id' => 10, 'institution_ids' => array( $A ), 'evidence' => 'cache' ) );

echo "\n=== claim(): steps 3 and 4, the live read and the authoritative decision ===\n";

reset_calls();
$claim = WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 );
ck( 'a member claiming their own student is allowed', is_array( $claim ), true );
ck( 'on the member ground, naming their institution',
	is_array( $claim ) ? $claim['decision'] : null,
	array( 'allowed' => true, 'ground' => 'member', 'institution' => $A, 'fields' => null, 'why' => '' ) );
ck( 'and hands back the Students row, not the report',
	is_array( $claim ) ? $claim['record']['id'] : null, $S_CURRENT );
ck( 'read as two requests: the report, then the Students row behind it',
	array_map( static function ( $call ) { return $call[0] . ' ' . $call[1]; }, $GLOBALS['air']['calls'] ),
	array( 'get_record tblReports', 'fetch_page tblStudents' ) );
ck( 'the address was compared case-insensitively, on the field side by Airtable and on ours in PHP',
	$GLOBALS['air']['calls'][1][2], "LOWER({Email}) = 'ada@example.org'" );

echo "\n--- decision 19: the Students side wins, and the reports side is never consulted ---\n";

ck( "the report row names B on its own side", $GLOBALS['air']['records'][ $R_CURRENT ]['Educational institution'], array( $B ) );
ck( 'and the member of B is still refused',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 3 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );

reset_calls();
$GLOBALS['audit'] = array();
$stale            = WPCPM_Institution_Roster::claim( $R_STALE, $P::ACT_VIEW_REPORT, 'report', 2 );
ck( 'a stamp that says A against a Students row that says B is refused',
	refusal_of( $stale ), $P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'with the identical message the cheap refusals give',
	refusal_of( $stale ), refusal_of( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 2 ) ) );
ck( 'and the one refusal worth logging is logged once', count( $GLOBALS['audit'] ), 1 );
ck( "filed under the actor's own institution, on the member ground, against live evidence",
	array(
		$GLOBALS['audit'][0]['kind'],
		$GLOBALS['audit'][0]['institution'],
		$GLOBALS['audit'][0]['subject'],
		$GLOBALS['audit'][0]['actor'],
		$GLOBALS['audit'][0]['ground'],
		$GLOBALS['audit'][0]['evidence'],
	),
	array( WPCPM_Institution_Roster::LOG_REFUSED, $A, $R_STALE, 2, 'member', 'live' ) );

// Institutions release 1: the same live refusal for a tutor of A is filed on the tutor ground, not as a member's.
reset_calls();
$GLOBALS['audit']  = array();
$GLOBALS['levels'] = array( 2 => 'tutor' );
WPCPM_Institution_Roster::claim( $R_STALE, $P::ACT_VIEW_REPORT, 'report', 2 );
ck( 'a tutor\'s refused live read is logged on the tutor ground, as the policy would name it',
	array( count( $GLOBALS['audit'] ), $GLOBALS['audit'][0]['kind'] ?? null, $GLOBALS['audit'][0]['actor'] ?? null, $GLOBALS['audit'][0]['ground'] ?? null ),
	array( 1, WPCPM_Institution_Roster::LOG_REFUSED, 2, 'tutor' ) );
$GLOBALS['levels'] = array();

echo "\n--- zero matches and several matches both fail closed ---\n";

reset_calls();
ck( 'a report whose address the Students table does not hold is refused',
	refusal_of( WPCPM_Institution_Roster::claim( $R_ORPHAN, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'after the read that proved it', count( $GLOBALS['air']['calls'] ), 2 );

reset_calls();
ck( 'and one whose address is on two Students rows is refused as well',
	refusal_of( WPCPM_Institution_Roster::claim( $R_TWICE, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'both rows were seen: this is not a lookup that stopped at the first',
	count( $GLOBALS['air']['calls'] ), 2 );

echo "\n--- the join spec 5.3 names first: the report's own `Students` link ---\n";

reset_calls();
$linked = WPCPM_Institution_Roster::claim( $R_LINKED, $P::ACT_VIEW_REPORT, 'report', 2 );

ck( "the report's address and its link name two different students",
	array( $GLOBALS['air']['records'][ $R_LINKED ]['Email'], $GLOBALS['air']['students'][ $S_LINKED ]['Email'] ),
	array( 'ada@example.org', 'linked@example.org' ) );
ck( 'and the link is the one that is followed', is_array( $linked ) ? $linked['record']['id'] : null, $S_LINKED );
ck( 'read as two record reads and no lookup, because a link needs none',
	array_map( static function ( $call ) { return $call[0] . ' ' . $call[1]; }, $GLOBALS['air']['calls'] ),
	array( 'get_record tblReports', 'get_record tblStudents' ) );

reset_calls();
ck( 'a report naming two students is a student nobody can name, so it is refused',
	refusal_of( WPCPM_Institution_Roster::claim( $R_TWO, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'and the address is not quietly tried instead: the report read is the only one',
	count( $GLOBALS['air']['calls'] ), 1 );

reset_calls();
$junk = WPCPM_Institution_Roster::claim( $R_JUNK, $P::ACT_VIEW_REPORT, 'report', 2 );

ck( 'a link that is not a record ID is no link at all, and the address is used',
	is_array( $junk ) ? $junk['record']['id'] : null, $S_CURRENT );
ck( 'through the lookup, since there was nothing well-formed to read directly',
	array_map( static function ( $call ) { return $call[0] . ' ' . $call[1]; }, $GLOBALS['air']['calls'] ),
	array( 'get_record tblReports', 'fetch_page tblStudents' ) );

echo "\n--- and the ways the address route ends without a student ---\n";

reset_calls();
ck( 'a report with no link and no address is refused',
	refusal_of( WPCPM_Institution_Roster::claim( $R_NOMAIL, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
// Two guards stand between an empty address and a lookup - the address test here and the
// empty-formula test inside `students_row_for_email()` - and either alone gives this same
// refusal, so this pair of checks is what holds them together: remove both and the call
// count is 2, and the second call is the whole Students table.
ck( 'without a lookup, which with no address to filter on is every student in the base',
	array( count( $GLOBALS['air']['calls'] ), $GLOBALS['air']['calls'][0][0] ), array( 1, 'get_record' ) );

reset_calls();
$GLOBALS['air']['no_formula'] = true;
ck( 'a lookup the client could build no filter for is refused rather than sent',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'and again the report read is the only one',
	count( $GLOBALS['air']['calls'] ), 1 );

reset_calls();
$GLOBALS['air']['malformed'] = true;
ck( 'a single match that is not a row is not a student either, and does not fatal on the way',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );

reset_calls();
$GLOBALS['air']['fetch_error'] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable is rate limiting this site. Try again in 30 seconds.', array( 'seconds' => 30 ) );
ck( 'a lookup that failed is handed back as it came, not turned into "not on your roster"',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	'wpcpm_airtable_rate_limited|Airtable is rate limiting this site. Try again in 30 seconds.' );

reset_calls();
$was_report                              = $GLOBALS['air']['records'][ $R_CURRENT ];
$GLOBALS['air']['records'][ $R_CURRENT ] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable is rate limiting this site. Try again in 30 seconds.', array( 'seconds' => 30 ) );
ck( 'and so is a reports read that failed, before the join is even reached',
	refusal_of( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 ) ),
	'wpcpm_airtable_rate_limited|Airtable is rate limiting this site. Try again in 30 seconds.' );
ck( 'with nothing read behind it', count( $GLOBALS['air']['calls'] ), 1 );
$GLOBALS['air']['records'][ $R_CURRENT ] = $was_report;

echo "\n--- a manager, and the two ways a read can fail ---\n";

reset_calls();
$managed = WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 1 );
ck( 'a manager claims any student the base holds', is_array( $managed ), true );
ck( 'on the manager ground, naming the institution the base gave',
	is_array( $managed ) ? $managed['decision']['ground'] . '|' . $managed['decision']['institution'] : null,
	'manager|' . $B );

reset_calls();
ck( 'a record Airtable does not have reads exactly like one that is not yours',
	refusal_of( WPCPM_Institution_Roster::claim( $GHOST, $P::ACT_EDIT_STUDENT, 'student', 1 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );

reset_calls();
$GLOBALS['air']['records'][ $S_CURRENT ] = new WP_Error( 'wpcpm_airtable_rate_limited', 'Airtable is rate limiting this site. Try again in 30 seconds.', array( 'seconds' => 30 ) );
$limited                                 = WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 2 );
ck( 'a read that failed for any other reason is handed back as it came, never swallowed',
	refusal_of( $limited ),
	'wpcpm_airtable_rate_limited|Airtable is rate limiting this site. Try again in 30 seconds.' );
$GLOBALS['air']['records'][ $S_CURRENT ] = $GLOBALS['air']['students'][ $S_CURRENT ];

reset_calls();
$direct = WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 2 );
ck( 'a Students record is claimed with one request and no join',
	array( is_array( $direct ), count( $GLOBALS['air']['calls'] ) ), array( true, 1 ) );

echo "\n--- the fence: a claim carries the roster's columns and not the row ---\n";

ck( 'the list is the Students columns the index already publishes, taken from fields()',
	WPCPM_Institution_Roster::disclosed_fields(),
	array( 'Full Name', 'Email', 'Status', 'Educational Institutions', 'Start Date', 'End Date', 'Mentor', 'WP Profile', 'Tutor ', 'Tutors official', 'Your field of study', 'Site import key' ) );
ck( 'the disclosure is not on it, and neither is a column fields() has never named',
	array(
		in_array( 'Accessibility needs', WPCPM_Institution_Roster::disclosed_fields(), true ),
		in_array( 'Notes', WPCPM_Institution_Roster::disclosed_fields(), true ),
	),
	array( false, false ) );

// `fields()` runs through `wpcpm_mentors_fields`, so the map the fence reads is not beyond
// a site's reach. Pointing a disclosed key at the withheld column is the shape that would
// hand the disclosure over under a name the allowlist does say - which is why the column is
// subtracted by its name and not merely left off the key list.
$was_fields                                = $GLOBALS['mentor_fields'];
$GLOBALS['mentor_fields']['student_study'] = $GLOBALS['mentor_fields'][ WPCPM_Institution_Roster::KEY_WITHHELD ];

ck( 'a filter pointing a disclosed key at the disclosure does not smuggle it through',
	in_array( 'Accessibility needs', WPCPM_Institution_Roster::disclosed_fields(), true ), false );

$GLOBALS['mentor_fields'] = $was_fields;

ck( 'and the list is itself again once the filter is gone',
	count( WPCPM_Institution_Roster::disclosed_fields() ), count( WPCPM_Institution_Roster::disclosed_keys() ) );

ck( 'and the base answers with both of them anyway, whatever it was asked for',
	array_keys( $GLOBALS['air']['students'][ $S_CURRENT ] ),
	array( 'Email', 'Educational Institutions', 'Full Name', 'Status', 'Accessibility needs', 'Notes', 'Phone' ) );

reset_calls();
$claimed = WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 );

ck( 'a claim through the lookup hands over neither of them',
	array_keys( $claimed['record']['fields'] ),
	array( 'Email', 'Educational Institutions', 'Full Name', 'Status' ) );
ck( 'nor their values, anywhere in what comes back',
	array(
		false !== strpos( wp_json_encode_test( $claimed ), 'must never see' ),
		false !== strpos( wp_json_encode_test( $claimed ), 'a note the program keeps' ),
	),
	array( false, false ) );
ck( 'nor a column that is merely not on the list, which is what makes it an allowlist',
	array(
		array_key_exists( 'Phone', $claimed['record']['fields'] ),
		false !== strpos( wp_json_encode_test( $claimed ), '555 0100' ),
	),
	array( false, false ) );
ck( 'and the lookup asked the base for the disclosed columns rather than for the row',
	$GLOBALS['air']['calls'][1][3], WPCPM_Institution_Roster::disclosed_fields() );

reset_calls();
$claimed = WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 2 );

ck( 'a claim by record ID hands over neither of them either, and it could ask for nothing',
	array( array_keys( $claimed['record']['fields'] ), count( $GLOBALS['air']['calls'][0] ) ),
	array( array( 'Email', 'Educational Institutions', 'Full Name', 'Status' ), 3 ) );

reset_calls();
$claimed = WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 1 );

ck( "a program manager's claim is cut down to the same columns",
	array_keys( $claimed['record']['fields'] ),
	array( 'Email', 'Educational Institutions', 'Full Name' ) );
ck( 'because the fence is the module\'s, not the ground\'s: there is nothing here to get wrong',
	false !== strpos( wp_json_encode_test( $claimed ), 'must never see' ), false );

ck( 'the row still carries what the decision is made on',
	$claimed['record']['fields'][ WPCPM_Institution_Roster::FIELD_INSTITUTIONS ], array( $B ) );
ck( 'and its ID, as a string, whatever shape the answer had',
	array( $claimed['record']['id'], gettype( $claimed['record']['id'] ) ), array( $S_B1, 'string' ) );

echo "\n--- owns() is the cache-level decision and nothing more ---\n";

reset_calls();
ck( 'it answers exactly what the policy answers',
	WPCPM_Institution_Roster::owns( $P::subject_institution( $A ), $P::ACT_VIEW_ROSTER, 2 ),
	$P::decide( $P::ACT_VIEW_ROSTER, $P::subject_institution( $A ), 2 ) );
ck( 'and asks Airtable nothing', count( $GLOBALS['air']['calls'] ), 0 );

/* ---- a roster the counts did not name: the first import of a new institution ---- */

echo "\n=== A roster the last sync wrote no counts for ===\n";

// C is the newly approved institution: agreement settled, one member, and no Students rows
// when the last sync ran, so no roster and no entry in the counts. Its first import creates
// Bea, exactly as WPCPM_Institution_Create::announce() does.
$C   = 'rec' . str_repeat( 'C', 14 );
$S_C = 'recS' . str_repeat( 'C', 13 );

$GLOBALS['users'][30]       = new WP_User( 30, 'Member of C', 'c@example.org' );
$GLOBALS['memberships'][30] = array( $C );
$GLOBALS['settled'][]       = $C;
$GLOBALS['umeta'][30]       = array( WPCPM_Institution_Members::META_ACTIVE => 1 );

ck( 'the counts do not name C', isset( WPCPM_Roster_Index::counts()['institutions'][ $C ] ), false );

WPCPM_Roster_Index::insert( $C, roster_row( $S_C, array( 'institution' => $C, 'start' => '2026-09-01' ) ) );

ck( 'insert() registers C among the rosters, with no participation to report yet',
	WPCPM_Roster_Index::counts()['institutions'][ $C ], array() );
ck( 'so the imported student is placed with C from cache, with nothing but the record to go on',
	WPCPM_Institution_Roster::cached_subject( $S_C, 'student' )['institution_ids'], array( $C ) );
ck( 'and the member of C may draw the graduate and withdraw controls for her',
	$P::decide( $P::ACT_CHANGE_STATUS, WPCPM_Institution_Roster::cached_subject( $S_C, 'student' ), 30 )['allowed'], true );

$GLOBALS['air']['students'][ $S_C ] = array( 'Email' => 'bea@example.org', 'Educational Institutions' => array( $C ) );
$GLOBALS['air']['records'][ $S_C ]  = $GLOBALS['air']['students'][ $S_C ];

reset_calls();
ck( "a claim by the member of C for their own imported student gets past step 2 to the live read",
	array( is_array( WPCPM_Institution_Roster::claim( $S_C, $P::ACT_EDIT_STUDENT, 'student', 30 ) ), count( $GLOBALS['air']['calls'] ) ),
	array( true, 1 ) );

echo "\n--- the caller's own roster is opened first, whatever the counts say ---\n";

// A roster the counts have never heard of, written straight into its option: the shape a
// site holds when a roster was written by an older insert() before the counts were kept.
$D   = 'rec' . str_repeat( 'D', 14 );
$S_D = 'recS' . str_repeat( 'D', 13 );

$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $D ) ] = array(
	'v'    => WPCPM_Roster_Index::VERSION,
	'read' => 0,
	'rows' => array( $S_D => roster_row( $S_D, array( 'institution' => $D ) ) ),
);

ck( 'the counts do not name D', isset( WPCPM_Roster_Index::counts()['institutions'][ $D ] ), false );
ck( 'so without a hint the walk cannot place the row', WPCPM_Institution_Roster::cached_subject( $S_D, 'student' )['institution_ids'], array() );
ck( "with the caller's institution as the hint it is placed from D's own roster",
	WPCPM_Institution_Roster::cached_subject( $S_D, 'student', $D )['institution_ids'], array( $D ) );
ck( 'the hint says which roster to open, and the row says whose the student is: a hint naming A places nothing',
	WPCPM_Institution_Roster::cached_subject( $S_D, 'student', $A )['institution_ids'], array() );
ck( 'a hint that is not a record ID opens nothing',
	WPCPM_Institution_Roster::cached_subject( $S_D, 'student', 'pasted' )['institution_ids'], array() );
ck( 'a report record is found through the hinted roster the same way',
	WPCPM_Institution_Roster::cached_subject( $R_CURRENT, 'report', $A )['institution_ids'], array( $A ) );

$GLOBALS['users'][31]       = new WP_User( 31, 'Member of D', 'd@example.org' );
$GLOBALS['memberships'][31] = array( $D );
$GLOBALS['settled'][]       = $D;
$GLOBALS['umeta'][31]       = array( WPCPM_Institution_Members::META_ACTIVE => 1 );

$GLOBALS['air']['students'][ $S_D ] = array( 'Email' => 'dee@example.org', 'Educational Institutions' => array( $D ) );
$GLOBALS['air']['records'][ $S_D ]  = $GLOBALS['air']['students'][ $S_D ];

reset_calls();
ck( "claim() hands the actor's own institution over as the hint, so the member of D reaches the live read",
	array( is_array( WPCPM_Institution_Roster::claim( $S_D, $P::ACT_EDIT_STUDENT, 'student', 31 ) ), count( $GLOBALS['air']['calls'] ) ),
	array( true, 1 ) );

reset_calls();
ck( "while the member of A, whose own roster does not hold it, is refused before any request",
	array( refusal_of( WPCPM_Institution_Roster::claim( $S_D, $P::ACT_EDIT_STUDENT, 'student', 2 ) ), count( $GLOBALS['air']['calls'] ) ),
	array( $P::REFUSAL_CODE . '|That record is not on your roster.', 0 ) );

/* ---- 5.3: the per-acting-user ceiling on refused cheap claims -------------- */

echo "\n=== The ceiling on refused cheap claims ===\n";

/**
 * Forget every ceiling bucket, so a section starts with nobody metered.
 */
function forget_ceilings() {
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( (string) $name, WPCPM_Ceiling::PREFIX ) ) {
			unset( $GLOBALS['opts'][ $name ] );
		}
	}
}

/**
 * How many refused claims the ceiling holds against one account today.
 *
 * @param int $user_id The account.
 * @return int
 */
function refusals_of( $user_id ) {
	return WPCPM_Ceiling::count( WPCPM_Ceiling::key( WPCPM_Institution_Roster::CEILING_REFUSED, (string) $user_id ), DAY_IN_SECONDS );
}

forget_ceilings();
$GLOBALS['audit'] = array();

ck( 'the ceiling is twenty refused claims a day', WPCPM_Institution_Roster::REFUSALS_PER_DAY, 20 );
ck( 'and the two key stems are what the spec names them', array( WPCPM_Institution_Roster::CEILING_REFUSED, WPCPM_Institution_Roster::CEILING_LOCKED ), array( 'claim-refused', 'claim-locked' ) );

reset_calls();
ck( 'before any refusal, the member of B claims their own student', is_array( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 3 ) ), true );
ck( 'and an allowed claim counts nothing', refusals_of( 3 ), 0 );

// Nineteen refusals: nine at step 1, on the shape, and ten at step 2, on another institution's student.
for ( $i = 0; $i < 9; $i++ ) {
	WPCPM_Institution_Roster::claim( 'not a record', $P::ACT_EDIT_STUDENT, 'student', 3 );
}
for ( $i = 0; $i < 10; $i++ ) {
	WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 3 );
}

ck( 'nineteen refusals, at step 1 and at step 2, are counted against the acting account', refusals_of( 3 ), 19 );
ck( 'none of them is logged', count( $GLOBALS['audit'] ), 0 );
ck( 'the account is not locked: its own student is still claimable', is_array( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 3 ) ), true );
ck( 'and nobody is listed as locked', WPCPM_Institution_Roster::locked_today(), array() );

WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 3 );

ck( 'the twentieth fills the bucket', refusals_of( 3 ), 20 );
ck( 'and is the one that writes the audit row', count( $GLOBALS['audit'] ), 1 );
ck( "filed under the actor's own institution, about the actor, on the member ground, against cache",
	array(
		$GLOBALS['audit'][0]['kind'],
		$GLOBALS['audit'][0]['institution'],
		$GLOBALS['audit'][0]['subject'],
		$GLOBALS['audit'][0]['actor'],
		$GLOBALS['audit'][0]['ground'],
		$GLOBALS['audit'][0]['evidence'],
		$GLOBALS['audit'][0]['data'],
	),
	array( WPCPM_Institution_Roster::LOG_LOCKED, $B, '3', 3, 'member', 'cache', array( 'refusals' => 20, 'window' => DAY_IN_SECONDS ) ) );

reset_calls();
ck( 'from then on the member is refused their own student too, with the one refusal',
	refusal_of( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 3 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'before any request', count( $GLOBALS['air']['calls'] ), 0 );

WPCPM_Institution_Roster::claim( 'not a record', $P::ACT_EDIT_STUDENT, 'student', 3 );
WPCPM_Institution_Roster::claim( $S_CURRENT, $P::ACT_EDIT_STUDENT, 'student', 3 );

ck( 'refusals past the ceiling are not counted: the lock refuses before the meter', refusals_of( 3 ), 20 );
ck( 'and the lock is logged once', count( $GLOBALS['audit'] ), 1 );
ck( 'the manager screen lists the locked account, and only it',
	array_map( static function ( $user ) { return $user->ID; }, WPCPM_Institution_Roster::locked_today() ), array( 3 ) );

reset_calls();
ck( 'the member of A, with no refusals today, is untouched by it',
	is_array( WPCPM_Institution_Roster::claim( $R_CURRENT, $P::ACT_VIEW_REPORT, 'report', 2 ) ), true );

echo "\n--- managers and nobody are not metered ---\n";

for ( $i = 0; $i < 21; $i++ ) {
	WPCPM_Institution_Roster::claim( 'not a record', $P::ACT_EDIT_STUDENT, 'student', 1 );
}

ck( 'twenty-one malformed claims by a manager count nothing', refusals_of( 1 ), 0 );
ck( 'and the manager still claims', is_array( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 1 ) ), true );

$buckets = count( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, WPCPM_Ceiling::PREFIX ); } ) );
viewing( 0 );
WPCPM_Institution_Roster::claim( 'not a record', $P::ACT_EDIT_STUDENT, 'student', null );
ck( 'a claim by nobody opens no bucket',
	count( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( (string) $name, WPCPM_Ceiling::PREFIX ); } ) ), $buckets );

forget_ceilings();
$GLOBALS['audit'] = array();

ck( 'with the buckets gone, as they are when the day turns, the member of B is themselves again',
	is_array( WPCPM_Institution_Roster::claim( $S_B1, $P::ACT_EDIT_STUDENT, 'student', 3 ) ), true );

/* ---- 7.5: the groups ------------------------------------------------------ */

echo "\n=== groups() ===\n";

$groups = WPCPM_Roster_Index::groups( $A );

ck( 'the five groups are always present, in this order', array_keys( $groups ),
	array( 'registered', 'current', 'waiting', 'finished', 'not_started' ) );
ck( 'while the copies are in charge nobody waits for a decision here: an empty status is a gap in the copy', $groups['registered'], array() );
ck( 'current: a tracked status with a report record',
	array_keys( $groups['current'] ), array( $S_CURRENT, $S_H2, $S_STALE ) );
ck( 'waiting: a tracked status with none', array_keys( $groups['waiting'] ), array( $S_WAITING ) );
ck( 'finished: a past status', array_keys( $groups['finished'] ), array( $S_PAST ) );
ck( 'did not start: Not moving forward, no status at all, and a status the settings do not list',
	array_keys( $groups['not_started'] ), array( $S_NONE, $S_ODD, $S_BLANK ) );

$placed = array_merge(
	array_keys( $groups['current'] ),
	array_keys( $groups['waiting'] ),
	array_keys( $groups['finished'] ),
	array_keys( $groups['not_started'] )
);
ck( 'every row is in exactly one group', count( $placed ), count( array_unique( $placed ) ) );
ck( 'and every row of the roster is placed, but for the two that are never shown',
	count( $placed ), count( $rows_a ) - 2 );
ck( 'SPAM is not one of them', in_array( $S_SPAM, $placed, true ), false );
ck( 'nor is Duplicated', in_array( $S_DUPE, $placed, true ), false );

$b_groups = WPCPM_Roster_Index::groups( $B );
ck( "another institution's roster is another institution's",
	array_keys( $b_groups['waiting'] ), array( $S_B1 ) );

ck( 'a record ID nothing holds gives five empty groups',
	WPCPM_Roster_Index::groups( $GHOST ),
	array( 'registered' => array(), 'current' => array(), 'waiting' => array(), 'finished' => array(), 'not_started' => array() ) );
ck( 'and so does a value that is not one',
	WPCPM_Roster_Index::groups( 'nonsense' ),
	array( 'registered' => array(), 'current' => array(), 'waiting' => array(), 'finished' => array(), 'not_started' => array() ) );

echo "\n--- the cohort narrows first, before anything is placed ---\n";

$h1 = WPCPM_Roster_Index::groups( $A, '2026-H1' );
ck( 'January to June 2026 keeps the rows that started in it',
	array_keys( $h1['current'] ), array( $S_CURRENT, $S_STALE ) );
ck( 'and drops the one that started in July', in_array( $S_H2, array_keys( $h1['current'] ), true ), false );

$h2 = WPCPM_Roster_Index::groups( $A, '2026-H2' );
ck( 'July to December 2026 holds only that one', array_keys( $h2['current'] ), array( $S_H2 ) );
ck( 'and nothing else at all',
	array( count( $h2['waiting'] ), count( $h2['finished'] ), count( $h2['not_started'] ) ), array( 0, 0, 0 ) );

echo "\n=== current_count(): the students enrolled now (WPCredits#259) ===\n";

// What the Institutions screen in wp-admin marks a Confirmed institution with, and what its
// stage heading counts. Current and waiting together: a student with no mentor yet is still
// enrolled, and whether anyone has been assigned is the roster's own question, asked there.
ck( 'current and waiting together', WPCPM_Roster_Index::current_count( $A ), 4 );
ck( 'the finished and the never-started are not on the program now',
	WPCPM_Roster_Index::current_count( $A ) < count( $rows_a ), true );
ck( "another institution's count is its own", WPCPM_Roster_Index::current_count( $B ), 1 );
ck( 'a record ID nothing holds counts none', WPCPM_Roster_Index::current_count( $GHOST ), 0 );
ck( 'and so does a value that is not one', WPCPM_Roster_Index::current_count( 'nonsense' ), 0 );
$GLOBALS['primed'] = array();
if ( ! function_exists( 'wp_prime_option_caches' ) ) { function wp_prime_option_caches( $options ) { $GLOBALS['primed'][] = $options; } }
ck( 'current_counts(): the same figure for each of a list, a value that is no record left out (1.123.139)', WPCPM_Roster_Index::current_counts( array( $A, $B, $GHOST, 'nonsense', '' ) ), array( $A => 4, $B => 1, $GHOST => 0 ) );
ck( 'and their rosters are asked of the database in one go', $GLOBALS['primed'], array( array( 'wpcpm_roster_' . $A, 'wpcpm_roster_' . $B, 'wpcpm_roster_' . $GHOST ) ) );
$GLOBALS['primed'] = array();
ck( 'none asked for reads nothing', array( WPCPM_Roster_Index::current_counts( array( 'nonsense' ) ), $GLOBALS['primed'] ), array( array(), array() ) );
ck( 'narrowed to a semester, only that semester', WPCPM_Roster_Index::current_count( $A, '2026-H2' ), 1 );

$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $A ) ]['rows'][ $S_WAITING ]['start'] = '';
$GLOBALS['opts'][ WPCPM_Roster_Index::option_name( $A ) ]['rows'][ $S_SPAM ]['start']    = '';
$none = WPCPM_Roster_Index::groups( $A, WPCPM_Cohort::NONE );
ck( 'the no-start-date bucket is a cohort like any other', array_keys( $none['waiting'] ), array( $S_WAITING ) );
ck( 'and SPAM is dropped there too, before the filter can count it',
	in_array( $S_SPAM, array_keys( $none['not_started'] ), true ), false );

$all = WPCPM_Roster_Index::groups( $A, 'not a cohort key' );
ck( 'a cohort argument that is not a key shows every row', count( $all['current'] ), 3 );

/* ---- 7.5: the fifth list -------------------------------------------------- */

echo "\n=== unlinked_for() ===\n";

$GLOBALS['users'][14] = new WP_User( 14, 'Reports-only Example', 'reports-only@example.org' );
$GLOBALS['umeta'][14] = array(
	WPCPM_Students_Sync::META_INSTITUTION => $A,
	WPCPM_Students_Sync::META_MENTOR      => array( 'name' => 'A Mentor' ),
	WPCPM_Students_Sync::META_PROGRAM     => array(
		'record_id'          => $R_ORPHAN,
		'name'               => 'Reports-only Example',
		'email'              => 'reports-only@example.org',
		'program'            => 'In Sensei',
		'start'              => '2026-03-01',
		'end'                => '2026-07-01',
		'username'           => 'reportsonly',
		'field_of_study'     => 'Technology & Engineering',
		'tutor'              => 'A Tutor',
		// The disclosure that may never reach an institution, handed in on purpose.
		'accessibility'      => 'A disclosure the school must never see',
		'institution_source' => 'reports',
	),
);
$GLOBALS['umeta'][15] = array(
	WPCPM_Students_Sync::META_INSTITUTION => $A,
	WPCPM_Students_Sync::META_PROGRAM     => array( 'name' => 'Students-side Example', 'institution_source' => 'students' ),
);
$GLOBALS['umeta'][16] = array(
	WPCPM_Students_Sync::META_INSTITUTION => $B,
	WPCPM_Students_Sync::META_PROGRAM     => array( 'name' => 'Another school Example', 'institution_source' => 'reports' ),
);
$GLOBALS['umeta'][17] = array(
	// The same letters, the wrong case: the database would return this row and Airtable
	// would call it another institution.
	WPCPM_Students_Sync::META_INSTITUTION => strtolower( $A ),
	WPCPM_Students_Sync::META_PROGRAM     => array( 'name' => 'Case-mangled Example', 'institution_source' => 'reports' ),
);

$unlinked = WPCPM_Roster_Index::unlinked_for( $A );

ck( 'only the accounts the Students table has no row for, keyed by user', array_keys( $unlinked ), array( 14 ) );
ck( 'the row carries exactly the index keys', array_keys( $unlinked[14] ), WPCPM_Roster_Index::KEYS );
ck( 'the accessibility disclosure is not among them',
	in_array( 'accessibility', array_keys( $unlinked[14] ), true ), false );
ck( 'and its value is nowhere in the row',
	false === strpos( wp_json_encode_test( $unlinked[14] ), 'must never see' ), true );
ck( 'no Students record, because that is what these students do not have', $unlinked[14]['record_id'], '' );
ck( 'the reports record is kept where the index keeps report records',
	$unlinked[14]['reports'], array( $R_ORPHAN ) );
ck( 'with the facts the roster prints',
	array( $unlinked[14]['name'], $unlinked[14]['status'], $unlinked[14]['start'], $unlinked[14]['tutor'], $unlinked[14]['has_mentor'], $unlinked[14]['user_id'] ),
	array( 'Reports-only Example', 'In Sensei', '2026-03-01', 'A Tutor', true, 14 ) );
ck( 'the email key is lowercased for the join', $unlinked[14]['email_key'], 'reports-only@example.org' );
ck( 'the institution stamped on the row is the one asked for', $unlinked[14]['institution'], $A );

ck( 'a stamp naming another institution is on that institution\'s list and not on this one',
	array_keys( WPCPM_Roster_Index::unlinked_for( $B ) ), array( 16 ) );
ck( 'the same letters in the wrong case are a different institution, whatever the collation returned',
	array( in_array( 17, array_keys( $unlinked ), true ), array_keys( WPCPM_Roster_Index::unlinked_for( strtolower( $A ) ) ) ),
	array( false, array( 17 ) ) );
ck( 'a malformed record ID reads nothing at all', WPCPM_Roster_Index::unlinked_for( 'nonsense' ), array() );

/**
 * `wp_json_encode()` by another name, so the assertion above does not depend on a stub.
 *
 * @param mixed $value Anything.
 * @return string
 */
function wp_json_encode_test( $value ) {
	return (string) json_encode( $value );
}

/* ---- the setting off: every claim above asked what it asked before --------- */

echo "\n=== With the setting off, the claims are what they were ===\n";

// Every request the stand-in was asked for by the checks above, in order, each with its table, its record, its formula
// and its field list: taken on the code from before the site could keep the record, and equal after it.
ck( 'off: the recording of every request the claims above made is the one taken before the site could keep the record',
	array( count( $GLOBALS['air']['log'] ), sha1( serialize( $GLOBALS['air']['log'] ) ) ),
	array( 39, '8d9f8cc52dbe06ddad604f351348a612fd5e25a7' ) );
ck( 'off: and the site\'s record was never looked in', $GLOBALS['post_queries'], 0 );

/* ---- the site's own record: a claim decided on the enrollment's school ------ */

echo "\n=== Once the site keeps the record, a claim is decided on the enrollment's school ===\n";

$SA      = 'recSCHOOLA0000001';   // School A.
$SB      = 'recSCHOOLB0000001';   // School B.
$E61     = 'recREP0000000061A';   // Imported: its Students Reports ID is its key.
$E61_STU = 'recSTU0000000061B';   // The Students ID it came from.
$E61_TWO = 'recREP0000000061C';   // A later track of the same Students row.
$E62     = 'enrSITE0000000062';   // Made on the site.
$E63     = 'recREM0000000063A';   // Removed.
$E64     = 'recNOS0000000064A';   // Names no school.

$GLOBALS['users'][40]       = new WP_User( 40, 'Member of School A', 'member-a@example.org' );
$GLOBALS['users'][41]       = new WP_User( 41, 'Member of School B', 'member-b@example.org' );
$GLOBALS['users'][61]       = new WP_User( 61, 'Źdźbło Łąkowe', 'zdzblo.lakowe@example.org' );
$GLOBALS['memberships'][40] = array( $SA );
$GLOBALS['memberships'][41] = array( $SB );
$GLOBALS['settled'][]       = $SA;
$GLOBALS['settled'][]       = $SB;
$GLOBALS['umeta'][40]       = array( WPCPM_Institution_Members::META_ACTIVE => 1 );
$GLOBALS['umeta'][41]       = array( WPCPM_Institution_Members::META_ACTIVE => 1 );
// The stamps the students sync left on account 61: its report record, and School B, which the record no longer says.
$GLOBALS['umeta'][61] = array(
	WPCPM_Students_Sync::META_INSTITUTION => $SB,
	WPCPM_Students_Sync::META_RECORD_ID   => $E61,
);

/**
 * An enrollment as the fill or the site's writers leave it: its fields by name, the Airtable rows it came from one meta
 * row each.
 *
 * @param string $key      The key, also the post's title.
 * @param int    $author   The account, 0 for one held by its address.
 * @param array  $fields   Field names of `WPCPM_Enrollments::FIELDS`.
 * @param array  $airtable Table => record ID.
 * @param string $status   The post status: `private`, or the removed one.
 * @return int The post ID.
 */
function record_enrollment( $key, $author, array $fields, array $airtable = array(), $status = 'private' ) {
	$id                      = 900 + count( $GLOBALS['posts'] );
	$post                    = new WP_Post( $id, WPCPM_Enrollments::POST_TYPE );
	$post->post_status       = $status;
	$post->post_title        = $key;
	$post->post_author       = (string) (int) $author;
	$GLOBALS['posts'][ $id ] = $post;
	foreach ( array_merge( array( 'key' => $key ), $fields ) as $field => $value ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}
	foreach ( $airtable as $table => $record ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_AIRTABLE ][] = $table . ':' . $record;
	}
	return $id;
}

/**
 * Account 61 with two enrollments that share one Students ID, as the record keeps them and as the real views write her
 * account's keys and the schools' rows from them, the rows then held by the roster index.
 *
 * At School A, keyed by the Students ID `recSTU0000000076S` (an imported row that reached no report): Alpha Team, its
 * website, Mentor Alpha, Tutor Alpha, Alpha Studies, 12 hours and the course mark A-ONLY-76, graduated, or current for
 * `shared-a-current-b-first` and `shared-same-school`. At School B, or at School A for `shared-same-school`, keyed by its
 * Students Reports ID `recREP0000000076B` and holding the same Students ID: Bravo Team, its website, Mentor Bravo, Tutor
 * Bravo, Bravo Studies, 999 hours and B-76, dropped out. The account is stamped with the Students ID, so the views follow
 * School A's; the claim, by the same key, decides on the current one of the two, else the last. For
 * `shared-fifty-pending-a-first` and `shared-fifty-closed-b-first`, School B's is on the 50-hour track and answers that
 * form's three course marks, FIFTY-87 each, and no other: waiting to graduate, which the views then follow, or dropped
 * out, as in the two closed ones.
 *
 * @param string $variant  `shared-closed-a-first`, `shared-closed-b-first`, `shared-a-current-b-first`,
 *                         `shared-same-school`, `shared-fifty-pending-a-first` or `shared-fifty-closed-b-first`.
 * @param string $school_a School A's record ID.
 * @param string $school_b School B's record ID.
 * @return array `rows` (school => the views' rows), `keys` (the account's keys), `enrollments` (each key asked => what
 *               the record answers it, `WPCPM_Institution_Roster::enrollment_for()`) and `mentors` (key => name, address).
 */
function shared_fixture( $variant, $school_a, $school_b ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';

	$a_current = in_array( $variant, array( 'shared-a-current-b-first', 'shared-same-school' ), true );
	$person    = array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo.lakowe@example.org', 'username' => 'zdzblolakowe', 'track' => 'track-a' );
	$facts     = static function ( $word, $mark ) {
		return array(
			'mentor'       => 'mntMENTOR' . strtoupper( $word ) . '001',
			'tutor'        => array( 'name' => 'Tutor ' . $word, 'email' => 'tutor.' . strtolower( $word ) . '@example.edu', 'official' => array() ),
			'answers'      => array( 'Main Contribution Team' => $word . ' Team', 'Personal Website URL' => 'https://' . strtolower( $word ) . '.example.org/', 'Course mark A' => $mark ),
			'registration' => array( 'Your field of study' => $word . ' Studies' ),
		);
	};
	$alpha = array_merge( $person, $facts( 'Alpha', 'A-ONLY-76' ), array( 'institution' => $school_a, 'state' => $a_current ? 'enrolled' : 'graduated', 'status' => $a_current ? 'In Sensei' : 'Graduate', 'current' => $a_current ? '1' : '0', 'start' => '2026-07-06', 'end' => '2026-12-18', 'hours' => '12' ) );
	$bravo = array_merge( $person, $facts( 'Bravo', 'B-76' ), array( 'institution' => 'shared-same-school' === $variant ? $school_a : $school_b, 'state' => 'dropped_out', 'status' => 'Dropped out', 'current' => '0', 'start' => '2026-08-03', 'end' => '2026-12-18', 'hours' => '999' ) );
	if ( in_array( $variant, array( 'shared-fifty-pending-a-first', 'shared-fifty-closed-b-first' ), true ) ) {
		$bravo = array_merge( $bravo, array(
			'track'   => '50h',
			'answers' => array( 'Main Contribution Team' => 'Bravo Team', 'Personal Website URL' => 'https://bravo.example.org/', 'Fifty mark 1' => 'FIFTY-87', 'Fifty mark 2' => 'FIFTY-87', 'Fifty mark 3' => 'FIFTY-87' ),
		) );
	}
	if ( 'shared-fifty-pending-a-first' === $variant ) {
		$bravo = array_merge( $bravo, array( 'state' => 'pending', 'status' => 'Pending graduation' ) );
	}
	$made  = array(
		'a' => static function () use ( $alpha ) { record_enrollment( 'recSTU0000000076S', 61, $alpha, array( 'students' => 'recSTU0000000076S' ) ); },
		'b' => static function () use ( $bravo ) { record_enrollment( 'recREP0000000076B', 61, $bravo, array( 'students' => 'recSTU0000000076S', 'reports' => 'recREP0000000076B' ) ); },
	);

	foreach ( in_array( $variant, array( 'shared-closed-a-first', 'shared-same-school', 'shared-fifty-pending-a-first' ), true ) ? array( 'a', 'b' ) : array( 'b', 'a' ) as $which ) {
		$made[ $which ]();
	}

	$mentors = array(
		'mntMENTORALPHA001' => array( 'name' => 'Mentor Alpha', 'email' => 'mentor.alpha@example.org' ),
		'mntMENTORBRAVO001' => array( 'name' => 'Mentor Bravo', 'email' => 'mentor.bravo@example.org' ),
	);
	foreach ( $mentors as $key => $mentor ) {
		$id                      = 900 + count( $GLOBALS['posts'] );
		$post                    = new WP_Post( $id, WPCPM_Mentor_Records::POST_TYPE );
		$GLOBALS['posts'][ $id ] = $post;
		foreach ( array( 'key' => $key, 'state' => WPCPM_Mentor_Records::ACTIVE, 'name' => $mentor['name'], 'email' => $mentor['email'] ) as $field => $value ) {
			$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Records::FIELDS[ $field ] ] = array( $value );
		}
	}

	$GLOBALS['umeta'][61] = array( WPCPM_Students_Sync::META_RECORD_ID => 'recSTU0000000076S' );
	$GLOBALS['umeta'][61] = WPCPM_People_Views::account_keys_for( 61, false );

	$rows = array(
		$school_a => WPCPM_People_Views::roster_rows_for( $school_a ),
		$school_b => WPCPM_People_Views::roster_rows_for( $school_b ),
	);
	WPCPM_Roster_Index::write_all( $rows, array(), array(), array(), 1788336000 );

	$enrollments = array();
	foreach ( array( (string) $GLOBALS['umeta'][61][ WPCPM_Students_Sync::META_RECORD_ID ], 'recSTU0000000076S', 'recREP0000000076B' ) as $key ) {
		$enrollments[ $key ] = WPCPM_Institution_Roster::enrollment_for( $key, WPCPM_Institution_Roster::TYPE_REPORT );
	}

	return array(
		'rows'        => $rows,
		'keys'        => $GLOBALS['umeta'][61],
		'enrollments' => $enrollments,
		'mentors'     => $mentors,
	);
}

// What the record holds and no school may be handed: the accessibility needs, the answers, the files, the rest of the
// registration, the feedback, the graduation, the reason, the help desk, the mail stamps. Each value is distinctive, so
// that a search of what a claim answers finds it if it leaked.
$held = array(
	'access'       => 'Needs captions',
	'answers'      => array( 'Course mark A' => 'A mark held in the answers' ),
	'files'        => array( 'Screenshot' => 'a-file-held-in-the-files.png' ),
	'registration' => array(
		'Your field of study'     => 'Design & Creative Media',
		'Why do you want to join' => 'A registration answer held back',
	),
	'alumni'       => array( 'Current job' => 'An alumni answer held back' ),
	'feedback'     => array( 'f1' => array( 'answers' => array( 'Q' => 'A feedback answer held back' ), 'mentor' => '', 'time' => 1 ) ),
	'graduation'   => array( 'date' => '2027-02-01', 'track' => 'track-a' ),
	'reason'       => 'A reason held back',
	'help_desk'    => 'https://example.org/help-desk-held-back',
	'mailed'       => array( 'enrollment-welcome' => array( 'at' => 1, 'by' => 'site', 'id' => 'mail-held-back', 'owed' => false ) ),
);

$P61 = record_enrollment(
	$E61,
	61,
	array_merge(
		array(
			'name'        => 'Źdźbło Łąkowe',
			'email'       => 'zdzblo.lakowe@example.org',
			'username'    => 'zdzblolakowe',
			'track'       => 'track-a',
			'status'      => 'In Sensei',
			'state'       => 'enrolled',
			'current'     => '1',
			'institution' => $SA,
			'mentor'      => 'recMENTOR00000061',
			'tutor'       => array( 'name' => 'Tutor Example', 'email' => 'tutor@example.org', 'official' => array( 'Official Example' ) ),
			'start'       => '2026-10-01',
			'end'         => '2027-01-31',
			'hours'       => '12',
		),
		$held
	),
	array( 'students' => $E61_STU, 'reports' => $E61 )
);
$P62 = record_enrollment(
	$E62,
	0,
	array(
		'name'        => 'Pădure Înaltă',
		'email'       => 'padure.inalta@example.org',
		'track'       => 'track-a',
		'state'       => 'registered',
		'current'     => '1',
		'institution' => $SA,
	)
);
record_enrollment( $E63, 63, array( 'name' => 'Removed Example', 'state' => 'enrolled', 'institution' => $SA ), array(), WPCPM_People_Keys::STATUS_REMOVED );
record_enrollment( $E64, 64, array( 'name' => 'No School Example', 'state' => 'enrolled', 'current' => '1', 'institution' => '' ) );

$sixteen = array( 'key', 'post_id', 'user_id', 'name', 'email', 'username', 'track', 'status', 'state', 'institution', 'mentor', 'tutor', 'start', 'end', 'hours', 'field_of_study' );

/**
 * `WPCPM_Institution_Roster::enrollment_for()`, or a word saying the class has no such reader, so a check of it fails
 * on its own line rather than stopping the suite.
 *
 * @param mixed  $record The key asked.
 * @param string $type   `student` or `report`.
 * @return array|null|string
 */
function roster_enrollment_for( $record, $type ) {
	return method_exists( 'WPCPM_Institution_Roster', 'enrollment_for' ) ? WPCPM_Institution_Roster::enrollment_for( $record, $type ) : 'no enrollment_for()';
}

echo "\n--- with the setting off, the record is filled and nothing changes ---\n";

forget_ceilings();
$GLOBALS['audit'] = array();
reset_calls();
$queries = $GLOBALS['post_queries'];
ck( 'off: a key the site made is refused at the shape, as the Airtable record test refuses it',
	refusal_of( WPCPM_Institution_Roster::claim( $E62, $P::ACT_EDIT_STUDENT, 'report', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'off: and that refusal is counted against the member, as before', refusals_of( 40 ), 1 );
ck( 'off: a report record is placed by the account\'s stamp, as before, so the member of School A is refused before any request',
	array( refusal_of( WPCPM_Institution_Roster::claim( $E61, $P::ACT_VIEW_REPORT, 'report', 40 ) ), count( $GLOBALS['air']['calls'] ) ),
	array( $P::REFUSAL_CODE . '|That record is not on your roster.', 0 ) );
ck( 'off: the cheap subject is the account\'s stamp, School B',
	WPCPM_Institution_Roster::cached_subject( $E61, 'report' ),
	array( 'type' => 'student', 'id' => 61, 'institution_ids' => array( $SB ), 'evidence' => 'cache' ) );
ck( 'off: an Administrator\'s claim reads the reports row from Airtable, as before',
	array( refusal_of( WPCPM_Institution_Roster::claim( $E61, $P::ACT_VIEW_REPORT, 'report', 1 ) ), $GLOBALS['air']['calls'] ),
	array( $P::REFUSAL_CODE . '|That record is not on your roster.', array( array( 'get_record', 'tblReports', $E61 ) ) ) );
ck( 'off: no claim and no cheap subject looked in the record', $GLOBALS['post_queries'], $queries );
ck( 'off: the record\'s enrollment is answered to nobody', roster_enrollment_for( $E61, 'report' ), null );

echo "\n--- on: the claim of an imported enrollment, by its key ---\n";

$GLOBALS['people_on_site'] = true;
forget_ceilings();
$GLOBALS['audit'] = array();
reset_calls();
$claim = WPCPM_Institution_Roster::claim( $E61, $P::ACT_EDIT_STUDENT, 'report', 40 );
ck( 'on: the member of School A claims the enrollment of School A', is_array( $claim ), true );
ck( 'on: on the member ground, naming School A',
	is_array( $claim ) ? $claim['decision'] : null,
	array( 'allowed' => true, 'ground' => 'member', 'institution' => $SA, 'fields' => null, 'why' => '' ) );
ck( 'on: the record is the enrollment\'s key, with no Students column', is_array( $claim ) ? $claim['record'] : null, array( 'id' => $E61, 'fields' => array() ) );
ck( 'on: the enrollment holds exactly the sixteen keys', is_array( $claim ) && isset( $claim['enrollment'] ) ? array_keys( $claim['enrollment'] ) : null, $sixteen );
ck( 'on: each as the record holds it, the tutor by name alone and the field of study read from the registration',
	is_array( $claim ) && isset( $claim['enrollment'] ) ? $claim['enrollment'] : null,
	array(
		'key'            => $E61,
		'post_id'        => $P61,
		'user_id'        => 61,
		'name'           => 'Źdźbło Łąkowe',
		'email'          => 'zdzblo.lakowe@example.org',
		'username'       => 'zdzblolakowe',
		'track'          => 'track-a',
		'status'         => 'In Sensei',
		'state'          => 'enrolled',
		'institution'    => $SA,
		'mentor'         => 'recMENTOR00000061',
		'tutor'          => array( 'name' => 'Tutor Example', 'official' => array( 'Official Example' ) ),
		'start'          => '2026-10-01',
		'end'            => '2027-01-31',
		'hours'          => '12',
		'field_of_study' => 'Design & Creative Media',
	) );
$leaked = array();
foreach ( array( 'Needs captions', 'tutor@example.org', 'held in the answers', 'held-in-the-files', 'registration answer held back', 'alumni answer held back', 'feedback answer held back', '2027-02-01', 'reason held back', 'help-desk-held-back', 'mail-held-back' ) as $needle ) {
	if ( false !== strpos( (string) json_encode( $claim, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $needle ) ) {
		$leaked[] = $needle;
	}
}
ck( 'on: nothing the record holds back is anywhere in what the claim answers, the accessibility needs and the tutor\'s address first', $leaked, array() );
ck( 'on: the client was asked nothing', $GLOBALS['air']['calls'], array() );
ck( 'on: an allowed claim counts nothing and logs nothing', array( refusals_of( 40 ), count( $GLOBALS['audit'] ) ), array( 0, 0 ) );

echo "\n--- on: by the Students ID it came from, trimmed and compared exactly ---\n";

reset_calls();
$by_students = WPCPM_Institution_Roster::claim( $E61_STU, $P::ACT_CHANGE_STATUS, 'student', 40 );
ck( 'on: the Students ID opens the same enrollment',
	is_array( $by_students ) ? array( $by_students['record']['id'], $by_students['enrollment']['key'], $by_students['decision']['institution'] ) : null,
	array( $E61, $E61, $SA ) );
$padded = WPCPM_Institution_Roster::claim( ' ' . $E61_STU . ' ', $P::ACT_CHANGE_STATUS, 'student', 40 );
ck( 'on: a padded one opens it too, since the value is trimmed',
	is_array( $padded ) ? $padded['enrollment']['key'] : null, $E61 );
ck( 'on: one with a space in place of a character is refused',
	refusal_of( WPCPM_Institution_Roster::claim( 'recSTU 000000061B', $P::ACT_CHANGE_STATUS, 'student', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'on: and so is one with a space put inside it', refusal_of( WPCPM_Institution_Roster::claim( 'recSTU0000 000061B', $P::ACT_CHANGE_STATUS, 'student', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'on: both refusals are counted against the member', refusals_of( 40 ), 2 );
ck( 'on: allows() answers as the claim does, for the member of the school, the other school\'s, a key nobody holds, a shape that is none and a type it cannot resolve, and counts none of them',
	array( WPCPM_Institution_Roster::allows( $E61, $P::ACT_VIEW_REPORT, 'report', 40 ), WPCPM_Institution_Roster::allows( $E61, $P::ACT_VIEW_REPORT, 'report', 41 ), WPCPM_Institution_Roster::allows( 'enrNOBODYHOLDSIT1', $P::ACT_VIEW_REPORT, 'report', 40 ), WPCPM_Institution_Roster::allows( 'not a key', $P::ACT_VIEW_REPORT, 'report', 40 ), WPCPM_Institution_Roster::allows( $E61, $P::ACT_VIEW_REPORT, 'agreement', 40 ), refusals_of( 40 ), refusals_of( 41 ) ),
	array( true, false, false, false, false, 2, 0 ) );
ck( 'on: a type this class cannot resolve is refused and counted',
	array( refusal_of( WPCPM_Institution_Roster::claim( $E61, $P::ACT_EDIT_STUDENT, 'agreement', 40 ) ), refusals_of( 40 ), roster_enrollment_for( $E61, 'agreement' ) ),
	array( $P::REFUSAL_CODE . '|That record is not on your roster.', 3, null ) );
ck( 'on: and still nothing was asked of the client', $GLOBALS['air']['calls'], array() );

echo "\n--- on: another school's member, and a key the site made ---\n";

forget_ceilings();
$GLOBALS['audit'] = array();
reset_calls();
ck( 'on: the member of School B is refused the enrollment of School A, with the one refusal',
	refusal_of( WPCPM_Institution_Roster::claim( $E61, $P::ACT_EDIT_STUDENT, 'report', 41 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'on: counted against them, logged nowhere, nothing asked',
	array( refusals_of( 41 ), count( $GLOBALS['audit'] ), $GLOBALS['air']['calls'] ),
	array( 1, 0, array() ) );

$five = array();
for ( $i = 0; $i < 5; $i++ ) {
	$opened = WPCPM_Institution_Roster::claim( $E62, $P::ACT_VIEW_REPORT, 'report', 40 );
	$five[] = is_array( $opened ) ? $opened['enrollment']['key'] . '|' . $opened['decision']['institution'] : refusal_of( $opened );
}
ck( 'on: the member of School A opens a student their school registered on the site five times in a row, allowed each time',
	$five, array_fill( 0, 5, $E62 . '|' . $SA ) );
ck( 'on: and nothing is counted against them for it', refusals_of( 40 ), 0 );
ck( 'on: the member of School B is refused it',
	refusal_of( WPCPM_Institution_Roster::claim( $E62, $P::ACT_VIEW_REPORT, 'report', 41 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );

echo "\n--- on: what the record cannot answer is refused and counted, an Administrator included ---\n";

forget_ceilings();
reset_calls();
$cannot = array(
	'a mentor\'s key'         => 'mntSITE0000000001',
	'a key nothing holds'     => 'recNOBODY00000001',
	'a removed enrollment'    => $E63,
);
foreach ( $cannot as $what => $key ) {
	$before = refusals_of( 40 );
	ck( "on: $what is refused for a member, and counted",
		array( refusal_of( WPCPM_Institution_Roster::claim( $key, $P::ACT_VIEW_REPORT, 'report', 40 ) ), refusals_of( 40 ) - $before ),
		array( $P::REFUSAL_CODE . '|That record is not on your roster.', 1 ) );
	ck( "on: and for an Administrator", refusal_of( WPCPM_Institution_Roster::claim( $key, $P::ACT_VIEW_REPORT, 'report', 1 ) ),
		$P::REFUSAL_CODE . '|That record is not on your roster.' );
}
ck( 'on: none of them asked the client anything', $GLOBALS['air']['calls'], array() );

// Account 64's stamp names School A, so a decision made on the stamp in place of the record would show.
$GLOBALS['umeta'][64] = array( WPCPM_Students_Sync::META_INSTITUTION => $SA );
ck( 'on: an enrollment that names no school is refused a member, whatever the account\'s stamp says',
	refusal_of( WPCPM_Institution_Roster::claim( $E64, $P::ACT_EDIT_STUDENT, 'report', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
$no_school = WPCPM_Institution_Roster::claim( $E64, $P::ACT_EDIT_STUDENT, 'report', 1 );
ck( 'on: and allowed an Administrator, naming no school',
	is_array( $no_school ) ? array( $no_school['decision']['ground'], $no_school['decision']['institution'], $no_school['enrollment']['key'] ) : refusal_of( $no_school ),
	array( 'manager', '', $E64 ) );

echo "\n--- on: without the record's classes the site's own fault is never counted ---\n";

$unloaded = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg( __FILE__ ) . ' unloaded-child 2>&1' ), true );
ck( 'on, in a run that loads none of the record\'s classes: every claim refused, none counted against the member, nothing asked, nothing looked in',
	$unloaded,
	array(
		'loaded'   => array( false, false, false ),
		'claims'   => array_fill( 0, 4, $P::REFUSAL_CODE . '|That record is not on your roster.' ),
		'counted'  => 0,
		'requests' => 0,
		'queries'  => 0,
		'subject'  => array( 'type' => 'student', 'id' => $S_CURRENT, 'institution_ids' => array(), 'evidence' => 'cache' ),
		'reader'   => null,
	) );

echo "\n--- the single-student export, on the real policy, the claim and the record ---\n";

/**
 * One run of the real single-student export (`export-child`): the card's verdict, the file or the refusal, the requests.
 *
 * @param string $key    `valid`, `empty`, `malformed` or `unknown`.
 * @param string $reader `member-a`, `member-b` or `admin`.
 * @param string $mode   `on` or `off`.
 * @return array|null
 */
function export_child_run( $key, $reader, $mode ) {
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d error_reporting=-1 -d display_errors=1 ' . escapeshellarg( __FILE__ ) . ' export-child ' . escapeshellarg( $key ) . ' ' . escapeshellarg( $reader ) . ' ' . escapeshellarg( $mode ) . ' 2>&1' );
	return json_decode( $out, true );
}

$refused_page = 'wp_die:403:That record is not on your roster.';
$export_runs  = array();
foreach ( array( 'valid member-a on', 'valid member-b on', 'empty member-a on', 'empty member-b on', 'empty admin on', 'malformed member-b on', 'malformed admin on', 'unknown member-b on', 'unknown admin on', 'valid member-a off', 'valid member-b off' ) as $run ) {
	list( $key, $reader, $mode ) = explode( ' ', $run );
	$export_runs[ $run ]         = export_child_run( $key, $reader, $mode );
}
// Every reader is given the file exactly when the card and its link are drawn for them. An account whose key no
// enrollment holds is drawn no card, an Administrator's included, since no file is sent in site mode without the
// claim passing on an enrollment of the record.
ck( 'the real export, account 61\'s stamp naming School B and the record School A: the card, its link and the file agree, no file is sent without the claim passing, Airtable is asked nothing, and with the setting off the stamp decides as before',
	$export_runs,
	array(
		'valid member-a on'     => array( 'card' => true, 'link' => true, 'sent' => 'the file of Źdźbło Łąkowe', 'mark' => '', 'requests' => 0 ),
		'valid member-b on'     => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'empty member-a on'     => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'empty member-b on'     => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'empty admin on'        => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'malformed member-b on' => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'malformed admin on'    => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'unknown member-b on'   => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'unknown admin on'      => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'valid member-a off'    => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'valid member-b off'    => array( 'card' => true, 'link' => true, 'sent' => $refused_page, 'mark' => null, 'requests' => 1 ),
	) );

$export_more = array();
foreach ( array( 'empty-with-role admin on', 'empty-with-role member-a on', 'unknown-with-role admin on', 'unknown-with-role member-b on', 'removed admin on', 'removed member-a on', 'shared member-b on', 'shared member-a on', 'shared admin on' ) as $run ) {
	list( $key, $reader, $mode ) = explode( ' ', $run );
	$export_more[ $run ]         = export_child_run( $key, $reader, $mode );
}
// On an account with the student role, a key that is empty, held by no enrollment or held by one the record removed
// opens no card and draws no link, for an Administrator too, and the file is refused. One Students row that became two
// tracks: the account's key is that row's Students ID, the claim decides on the enrollment she is on at School B, and
// the file's course mark is that enrollment's, never the one at School A the key also names.
ck( 'no card and no link where the file would be refused, an Administrator\'s included; and the file\'s course mark is the decided enrollment\'s',
	$export_more,
	array(
		'empty-with-role admin on'      => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'empty-with-role member-a on'   => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'unknown-with-role admin on'    => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'unknown-with-role member-b on' => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'removed admin on'              => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'removed member-a on'           => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'shared member-b on'            => array( 'card' => true, 'link' => true, 'sent' => 'the file of Źdźbło Łąkowe', 'mark' => 'B-76', 'requests' => 0 ),
		'shared member-a on'            => array( 'card' => false, 'link' => false, 'sent' => $refused_page, 'mark' => null, 'requests' => 0 ),
		'shared admin on'               => array( 'card' => true, 'link' => true, 'sent' => 'the file of Źdźbło Łąkowe', 'mark' => 'B-76', 'requests' => 0 ),
	) );

echo "\n--- on: two enrollments that share one Students ID, through the real views and the real claim ---\n";

/**
 * A file's lines after its headings, each as heading => cell.
 *
 * @param string $csv A file as it is sent, its mark of encoding taken off.
 * @return array[]
 */
function csv_cells( $csv ) {
	$lines = '' === trim( (string) $csv ) ? array() : explode( "\n", trim( (string) $csv ) );
	$rows  = array_map( static function ( $line ) { return str_getcsv( rtrim( $line, "\r" ), ',', '"', '\\' ); }, $lines );
	$head  = (array) array_shift( $rows );

	return array_map( static function ( $row ) use ( $head ) { return count( $row ) === count( $head ) ? array_combine( $head, $row ) : $row; }, $rows );
}

/**
 * Which of the two enrollments' facts a file holds, by each fact's words.
 *
 * @param string $csv A file.
 * @return string[] The words found.
 */
function shared_facts( $csv ) {
	$found = array();
	foreach ( array( 'Alpha', 'Bravo' ) as $word ) {
		foreach ( array( 'Mentor ' . $word, $word . ' Team', strtolower( $word ) . '.example.org', 'Tutor ' . $word, $word . ' Studies' ) as $fact ) {
			if ( false !== strpos( (string) $csv, $fact ) ) {
				$found[] = $fact;
			}
		}
	}
	return $found;
}

$shared_runs = array();
foreach ( array( 'shared-closed-a-first', 'shared-closed-b-first', 'shared-a-current-b-first', 'shared-same-school' ) as $variant ) {
	foreach ( array( 'member-a', 'member-b', 'admin' ) as $reader ) {
		$shared_runs[ $variant ][ $reader ] = export_child_run( $variant, $reader, 'on' );
	}
}
$verdicts = array();
foreach ( $shared_runs as $variant => $runs ) {
	foreach ( $runs as $reader => $run ) {
		$verdicts[ $variant . ' ' . $reader ] = is_array( $run ) ? array( $run['card'], $run['link'], $run['sent'], $run['mark'], $run['requests'] ) : null;
	}
}
$to_b     = array( true, true, 'the file of Źdźbło Łąkowe', 'B-76', 0 );
$to_a     = array( true, true, 'the file of Źdźbło Łąkowe', 'A-ONLY-76', 0 );
$to_none  = array( false, false, $refused_page, null, 0 );
$bravo_76 = array(
	'Roster group'   => 'Finished',
	'Student'        => 'Źdźbło Łąkowe',
	'Program'        => 'Dropped out',
	'Start date'     => '2026-08-03',
	'End date'       => '2026-12-18',
	'Cohort'         => 'July to December 2026',
	'Mentor'         => 'Mentor Bravo',
	'WordPress.org'  => 'zdzblolakowe',
	'Team'           => 'Bravo Team',
	'Website'        => 'https://bravo.example.org/',
	'Field of study' => 'Bravo Studies',
	'Tutor'          => 'Tutor Bravo',
	'Hours'          => '999',
);
$alpha_76 = array_merge( $bravo_76, array(
	'Program'        => 'Graduate',
	'Start date'     => '2026-07-06',
	'Mentor'         => 'Mentor Alpha',
	'Team'           => 'Alpha Team',
	'Website'        => 'https://alpha.example.org/',
	'Field of study' => 'Alpha Studies',
	'Tutor'          => 'Tutor Alpha',
	'Hours'          => '12',
) );
$alpha_on = array_merge( $alpha_76, array( 'Roster group' => 'Current', 'Program' => 'In Sensei' ) );

// Her account is stamped with the Students ID both enrollments hold, School A's own key, and the views follow School A's.
// With both closed the claim decides on School B's, the last, in either order of making; with School A's current, on
// School A's. Each reader is given the card, the link and the file exactly when the claim passes, and the file's course
// mark is the decided enrollment's.
ck( 'one Students ID, two enrollments: the card, its link and the file follow the enrollment the claim decides on, and Airtable is asked nothing', $verdicts, array(
	'shared-closed-a-first member-a'    => $to_none,
	'shared-closed-a-first member-b'    => $to_b,
	'shared-closed-a-first admin'       => $to_b,
	'shared-closed-b-first member-a'    => $to_none,
	'shared-closed-b-first member-b'    => $to_b,
	'shared-closed-b-first admin'       => $to_b,
	'shared-a-current-b-first member-a' => $to_a,
	'shared-a-current-b-first member-b' => $to_none,
	'shared-a-current-b-first admin'    => $to_a,
	'shared-same-school member-a'       => $to_a,
	'shared-same-school member-b'       => $to_none,
	'shared-same-school admin'          => $to_a,
) );
// School A's enrollment made first, School B's row is on School B's roster. Every cell of it, in the school's roster
// file and in the single-student file, is School B's enrollment's, as the views computed it: none is School A's, whose
// blocks the account holds and whose Students ID the row carries.
ck( 'made School A\'s first: School B\'s roster file and her single-student file are School B\'s enrollment\'s alone, to School B\'s member and to an Administrator', array(
	csv_cells( $shared_runs['shared-closed-a-first']['member-b']['rosters']['b'] ?? '' ),
	csv_cells( $shared_runs['shared-closed-a-first']['admin']['rosters']['b'] ?? '' ),
	csv_cells( $shared_runs['shared-closed-a-first']['member-b']['file'] ?? '' ),
	csv_cells( $shared_runs['shared-closed-a-first']['admin']['file'] ?? '' ),
), array(
	array( $bravo_76 ),
	array( $bravo_76 ),
	array( $bravo_76 + array( 'Course mark A' => 'B-76' ) ),
	array( $bravo_76 + array( 'Course mark A' => 'B-76' ) ),
) );
// School B's made first, each enrollment has its own row on its own school's roster though they share a Students ID, so
// her file draws School B's enrollment from its own row and holds nothing of School A's, and School A's roster file is
// School A's enrollment's alone.
ck( 'made School B\'s first: her file to School B\'s member and to an Administrator holds nothing of School A\'s, and School A\'s roster file is School A\'s enrollment\'s', array(
	shared_facts( $shared_runs['shared-closed-b-first']['member-b']['file'] ?? '' ),
	shared_facts( $shared_runs['shared-closed-b-first']['admin']['file'] ?? '' ),
	array_values( array_intersect( (array) ( csv_cells( $shared_runs['shared-closed-b-first']['admin']['file'] ?? '' )[0] ?? array() ), array( 'Graduate', '12', '2026-07-06' ) ) ),
	csv_cells( $shared_runs['shared-closed-b-first']['member-a']['rosters']['a'] ?? '' ),
	csv_cells( $shared_runs['shared-closed-b-first']['admin']['rosters']['a'] ?? '' ),
), array( array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), array(), array( $alpha_76 ), array( $alpha_76 ) ) );
ck( 'School A\'s current: her file to School A\'s member is School A\'s enrollment\'s alone', array(
	csv_cells( $shared_runs['shared-a-current-b-first']['member-a']['file'] ?? '' ),
	csv_cells( $shared_runs['shared-a-current-b-first']['member-a']['rosters']['a'] ?? '' ),
), array( array( $alpha_on + array( 'Course mark A' => 'A-ONLY-76' ) ), array( $alpha_on ) ) );
// Both at School A, School A's current and decided on, School B's made last: School A's roster holds one row for each
// enrollment, each with its own enrollment's facts alone; her file, the decided enrollment's, is drawn from its own row
// and holds nothing of the other's.
ck( 'both at one school: each roster row is the enrollment it stands for, and her file holds nothing of the other enrollment, which shares its Students ID', array(
	csv_cells( $shared_runs['shared-same-school']['member-a']['rosters']['a'] ?? '' ),
	csv_cells( $shared_runs['shared-same-school']['admin']['rosters']['a'] ?? '' ),
	shared_facts( $shared_runs['shared-same-school']['member-a']['file'] ?? '' ),
	array_values( array_intersect( (array) ( csv_cells( $shared_runs['shared-same-school']['member-a']['file'] ?? '' )[0] ?? array() ), array( 'Dropped out', '999', '2026-08-03', 'Finished' ) ) ),
), array( array( $alpha_on, $bravo_76 ), array( $alpha_on, $bravo_76 ), array( 'Mentor Alpha', 'Alpha Team', 'alpha.example.org', 'Tutor Alpha', 'Alpha Studies' ), array() ) );

// School B's on the 50-hour track, School A's graduated: her file's grade columns are the form of the track the
// enrollment the claim decided on holds, each its answer, though its status names no track. Waiting to graduate and made
// last, it is the one her account follows, and its row is on School B's roster. Dropped out and made first, it has its
// own row too, and her account is still stamped with School A's own key, which names School A's enrollment, on another
// track.
$fifty_runs = array();
foreach ( array( 'shared-fifty-pending-a-first', 'shared-fifty-closed-b-first' ) as $variant ) {
	foreach ( array( 'member-a', 'member-b', 'admin' ) as $reader ) {
		$run                                  = export_child_run( $variant, $reader, 'on' );
		$cells                                = csv_cells( is_array( $run ) ? (string) $run['file'] : '' );
		$fifty_runs[ $variant . ' ' . $reader ] = is_array( $run ) ? array( $run['sent'], array_slice( $cells[0] ?? array(), 13 ), $cells[0]['Program'] ?? null, shared_facts( (string) $run['file'] ), $run['requests'] ) : null;
	}
}
$fifty_marks = array( 'Fifty mark 1' => 'FIFTY-87', 'Fifty mark 2' => 'FIFTY-87', 'Fifty mark 3' => 'FIFTY-87' );
$fifty_sent  = 'the file of Źdźbło Łąkowe';

ck( 'one Students ID, School B\'s on the 50-hour track: her file to School B\'s member and to an Administrator carries the three grades of its track, each its answer, waiting to graduate or dropped out, each from its own row, and School A\'s member is sent nothing', $fifty_runs, array(
	'shared-fifty-pending-a-first member-a' => array( $refused_page, array(), null, array(), 0 ),
	'shared-fifty-pending-a-first member-b' => array( $fifty_sent, $fifty_marks, 'Pending graduation', array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), 0 ),
	'shared-fifty-pending-a-first admin'    => array( $fifty_sent, $fifty_marks, 'Pending graduation', array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), 0 ),
	'shared-fifty-closed-b-first member-a'  => array( $refused_page, array(), null, array(), 0 ),
	'shared-fifty-closed-b-first member-b'  => array( $fifty_sent, $fifty_marks, 'Dropped out', array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), 0 ),
	'shared-fifty-closed-b-first admin'     => array( $fifty_sent, $fifty_marks, 'Dropped out', array( 'Mentor Bravo', 'Bravo Team', 'bravo.example.org', 'Tutor Bravo', 'Bravo Studies' ), 0 ),
) );

echo "\n--- on: a member who spent the day's refusals is refused before the shape ---\n";

forget_ceilings();
for ( $i = 0; $i < 20; $i++ ) {
	WPCPM_Institution_Roster::claim( 'not a key', $P::ACT_EDIT_STUDENT, 'report', 40 );
}
$queries = $GLOBALS['post_queries'];
ck( 'on: twenty refusals fill the member\'s day', refusals_of( 40 ), 20 );
ck( 'on: then their own school\'s student is refused too',
	refusal_of( WPCPM_Institution_Roster::claim( $E62, $P::ACT_VIEW_REPORT, 'report', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'on: allows() refuses that member too, and nothing more is counted', array( WPCPM_Institution_Roster::allows( $E61, $P::ACT_VIEW_REPORT, 'report', 40 ), refusals_of( 40 ) ), array( false, 20 ) );
$GLOBALS['people_on_site'] = false;
ck( 'off: allows() is no way in while Airtable keeps the record', WPCPM_Institution_Roster::allows( $E61, $P::ACT_VIEW_REPORT, 'report', 1 ), false );
$GLOBALS['people_on_site'] = true;
$queries = $GLOBALS['post_queries'];
WPCPM_Institution_Roster::claim( $E61, $P::ACT_EDIT_STUDENT, 'report', 40 );
ck( 'on: before the record was looked in, and with nothing more counted', array( $GLOBALS['post_queries'] - $queries, refusals_of( 40 ) ), array( 0, 20 ) );
forget_ceilings();

echo "\n--- on: the cheap subject is the record's, not the account's stamp ---\n";

ck( 'on: account 61\'s stamp names School B, and the subject names the enrollment\'s School A',
	WPCPM_Institution_Roster::cached_subject( $E61, 'report' ),
	array( 'type' => 'report', 'id' => $E61, 'institution_ids' => array( $SA ), 'evidence' => 'live' ) );
ck( 'on: a key the site made is placed by its enrollment',
	WPCPM_Institution_Roster::cached_subject( $E62, 'student' )['institution_ids'], array( $SA ) );
ck( 'on: a key nothing holds is a subject of no school',
	WPCPM_Institution_Roster::cached_subject( 'recNOBODY00000001', 'student' ),
	array( 'type' => 'student', 'id' => 'recNOBODY00000001', 'institution_ids' => array(), 'evidence' => 'cache' ) );
ck( 'on: and so is a value that is no key',
	WPCPM_Institution_Roster::cached_subject( 'not a key', 'student' )['institution_ids'], array() );
ck( 'on: the public reader answers the narrowed enrollment, and the client was asked nothing',
	array( array_keys( (array) roster_enrollment_for( ' ' . $E62 . ' ', 'student' ) ), $GLOBALS['air']['calls'] ),
	array( $sixteen, array() ) );

echo "\n--- on: one Students row, two tracks ---\n";

// Account 61's School A enrollment closed, and a later track from the same Students row runs at School B.
$GLOBALS['pmeta'][ $P61 ][ WPCPM_Enrollments::META_STATE ]   = array( 'dropped_out' );
$GLOBALS['pmeta'][ $P61 ][ WPCPM_Enrollments::META_CURRENT ] = array();
$GLOBALS['pmeta'][ $P61 ][ WPCPM_Enrollments::META_START ]   = array( '2026-02-16' );
$P61C = record_enrollment(
	$E61_TWO,
	61,
	array(
		'name'        => 'Źdźbło Łąkowe',
		'email'       => 'zdzblo.lakowe@example.org',
		'track'       => 'track-b',
		'state'       => 'enrolled',
		'current'     => '1',
		'institution' => $SB,
		'start'       => '2026-10-01',
	),
	array( 'students' => $E61_STU, 'reports' => $E61_TWO )
);

forget_ceilings();
$GLOBALS['audit'] = array();
reset_calls();
ck( 'on: the Students ID names the older enrollment first in the store', WPCPM_Enrollments::find_by_key( $E61_STU ), $P61 );
$shared = WPCPM_Institution_Roster::claim( $E61_STU, $P::ACT_CHANGE_STATUS, 'student', 41 );
ck( 'on: by the Students ID the claim is the current enrollment, at School B',
	is_array( $shared ) ? array( $shared['enrollment']['key'], $shared['decision']['institution'] ) : refusal_of( $shared ),
	array( $E61_TWO, $SB ) );
ck( 'on: so the member of School A is refused it, with the one refusal and no row of the history',
	array( refusal_of( WPCPM_Institution_Roster::claim( $E61_STU, $P::ACT_CHANGE_STATUS, 'student', 40 ) ), count( $GLOBALS['audit'] ) ),
	array( $P::REFUSAL_CODE . '|That record is not on your roster.', 0 ) );
$own_key = WPCPM_Institution_Roster::claim( $E61, $P::ACT_VIEW_REPORT, 'report', 40 );
ck( 'on: the closed enrollment, asked by its own key, is still School A\'s',
	is_array( $own_key ) ? array( $own_key['enrollment']['key'], $own_key['enrollment']['state'] ) : refusal_of( $own_key ),
	array( $E61, 'dropped_out' ) );

// The later track graduated, and account 61 registered on the site for a third track at School A: current, and from
// no Students row, so the Students ID is never answered by it.
$GLOBALS['pmeta'][ $P61C ][ WPCPM_Enrollments::META_STATE ]   = array( 'graduated' );
$GLOBALS['pmeta'][ $P61C ][ WPCPM_Enrollments::META_CURRENT ] = array();
$E61_SITE = 'enrSITE0000000061';
record_enrollment(
	$E61_SITE,
	61,
	array(
		'name'        => 'Źdźbło Łąkowe',
		'email'       => 'zdzblo.lakowe@example.org',
		'track'       => 'track-c',
		'state'       => 'enrolled',
		'current'     => '1',
		'institution' => $SA,
		'start'       => '2026-11-02',
	)
);
$third = WPCPM_Institution_Roster::claim( $E61_SITE, $P::ACT_VIEW_REPORT, 'report', 40 );
ck( 'on: account 61\'s third track, made on the site, is current and School A\'s by its own key',
	is_array( $third ) ? array( $third['enrollment']['key'], $third['enrollment']['state'], $third['decision']['institution'] ) : refusal_of( $third ),
	array( $E61_SITE, 'enrolled', $SA ) );
ck( 'on: and the Students ID is never answered by it, a current enrollment from no Students row',
	array( roster_enrollment_for( $E61_STU, 'student' )['key'] ?? null, WPCPM_Enrollments::current_of( 61 ) === WPCPM_Enrollments::find_by_key( $E61_SITE ) ),
	array( $E61_TWO, true ) );
$last = WPCPM_Institution_Roster::claim( $E61_STU, $P::ACT_VIEW_REPORT, 'report', 41 );
ck( 'on: with neither of the row\'s two current, the Students ID is the last of the two, at School B',
	is_array( $last ) ? array( $last['enrollment']['key'], $last['enrollment']['state'] ) : refusal_of( $last ),
	array( $E61_TWO, 'graduated' ) );
ck( 'on: and the member of School A is refused it',
	refusal_of( WPCPM_Institution_Roster::claim( $E61_STU, $P::ACT_VIEW_REPORT, 'report', 40 ) ),
	$P::REFUSAL_CODE . '|That record is not on your roster.' );
ck( 'on: one Students row\'s two tracks and a third from none asked nothing of the client', $GLOBALS['air']['calls'], array() );

$GLOBALS['people_on_site'] = false;
forget_ceilings();
$GLOBALS['audit'] = array();

/* ---- what a grep can prove about these two files -------------------------- */

echo "\n=== The source ===\n";

$mine = array(
	'includes/modules/class-wpcpm-institution-roster.php',
	'includes/class-wpcpm-roster-index.php',
	'bin/test-institution-roster.php',
);

$dashes      = array();
$comparisons = array();

foreach ( $mine as $rel ) {
	$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . $rel );

	if ( preg_match( '/\x{2013}|\x{2014}/u', $source ) ) {
		$dashes[] = $rel;
	}

	// The regex bin/test-institution-policy.php runs over includes/modules/. The roster
	// index lives one directory up, where that scan does not reach, and it is the file that
	// decides which students a school is shown - so the same grep is run over it here.
	if ( preg_match( '/wpcpm_(student_)?institution(_record_id)?[^;]*===/', $source ) ) {
		$comparisons[] = $rel;
	}
}

ck( 'no dash but the plain hyphen in these three files', $dashes, array() );
ck( 'and no institution ID compared with === in any of them', $comparisons, array() );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
