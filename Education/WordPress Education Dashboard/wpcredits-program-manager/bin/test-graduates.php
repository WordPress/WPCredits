<?php
/**
 * WPCPM_Graduates: Student Impact asks the plugin for the program's graduates through the filter `wpcpm_graduates`.
 *
 * What each block pins, and why:
 *
 * - **Off (the copies).** With the setting off, the answer is read from the program rows the students sync keeps on
 *   the accounts: one walk of the accounts that hold a row, each row through `WPCPM_People::program_row()`, a
 *   graduate being a past student whose status reads as a graduation, as the sync tells one. `count` counts every
 *   graduate; `graduates` lists the ones with a username, by name. No enrollment is read.
 * - **On (the record).** With the setting on, the answer is read from the live enrollments at Graduated, found in
 *   one query and primed together; the team is the report's "Main Contribution Team" answer. No copy is read: no
 *   program row, no walk of the accounts by it.
 * - **Nothing but the three fields.** The answer leaves the plugin for another plugin, so it holds a name, a
 *   username, a team and the count, and no address, key or account ID. The serialized answer is searched for an
 *   at-sign and for a key's shape.
 * - **The filters.** `init()` hooks two, `wpcpm_graduates` and `wpcpm_graduates_shown`, and no file of this plugin
 *   asks either, so no page of the plugin reaches the answers.
 * - **Who agreed (`wpcpm_graduates_shown`).** Only a graduate who agreed in their own account is named, once, with the
 *   fields cleaned as in the first answer. It starts from the accounts that agreed: with nobody, no enrollment is
 *   read; with some, one query of those accounts' enrollments. Another state, a removed or erased enrollment, an
 *   account taken off its enrollment or deleted is not shown, whatever the account holds. Off the record, nobody.
 *
 * Run from the plugin root:  php bin/test-graduates.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

// ---- The stand-in site (the suite's own) --------------------------------------------------

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

$GLOBALS['opts']      = array();
$GLOBALS['umeta']     = array();
$GLOBALS['users']     = array();
$GLOBALS['queries']   = array();
$GLOBALS['umeta_log'] = array();
$GLOBALS['uqueries']  = 0;
$GLOBALS['filters']   = array();
$GLOBALS['hooked']    = array();

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_User {
	public $ID           = 0;
	public $display_name = '';
	public $user_email   = '';
	public $user_login   = '';
	public $roles        = array();
	public function __construct( $id = 0, $name = '', $email = '', array $roles = array() ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = strtolower( str_replace( ' ', '', $name ) );
		$this->roles        = $roles;
	}
	public function exists() { return $this->ID > 0; }
}

/** A users query made the long way: counted, so a check can say none was made. */
class WP_User_Query {
	public function __construct( $args = array() ) {
		++$GLOBALS['uqueries'];
		$GLOBALS['queries'][] = $args;
	}
	public function get_results() { return array(); }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
/** As core's: the tags taken out, each run of line breaks, tabs and spaces made one space, trimmed. */
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function remove_accents( $s ) { return (string) $s; }

/** The hooks, run as core runs them, every add recorded. */
function add_filter( $tag, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][]          = array( 'filter', $tag );
	$GLOBALS['filters'][ $tag ][] = $callback;
	return true;
}
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][] = array( 'action', $tag );
	return true;
}
function apply_filters( $tag, $value ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $callback ) {
		$value = call_user_func( $callback, $value );
	}
	return $value;
}
function add_shortcode() {}
function do_action() {}
function is_email( $s ) { return false !== strpos( (string) $s, chr( 64 ) ); }
function get_option( $key, $fallback = false ) { return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function get_user_meta( $id, $key = '', $single = false ) {
	$GLOBALS['umeta_log'][] = array( (int) $id, $key );
	$value                  = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function update_user_meta( $id, $key, $value ) { $GLOBALS['umeta'][ (int) $id ][ $key ] = $value; return true; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) || ( 'login' === $field && $user->user_login === $value ) ) {
			return $user;
		}
	}
	return false;
}
function wp_get_current_user() { return new WP_User( 0 ); }
function get_current_user_id() { return 0; }

/**
 * The users query, as `bin/test-people-reader.php` has it: a meta key with a value, a meta key that exists, a role;
 * `number`, `fields` (`ID` answers `stdClass` rows, as this program's site has). Every query is recorded.
 */
function get_users( $args = array() ) {
	$GLOBALS['queries'][] = $args;
	$found                = array();

	foreach ( $GLOBALS['users'] as $user ) {
		$meta = isset( $GLOBALS['umeta'][ $user->ID ] ) ? $GLOBALS['umeta'][ $user->ID ] : array();

		if ( isset( $args['role'] ) && ! in_array( $args['role'], $user->roles, true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && ( ! array_key_exists( $args['meta_key'], $meta ) || (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) {
			continue;
		}
		if ( isset( $args['meta_query'][0]['key'] ) && ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
			continue;
		}

		$found[] = $user;
	}

	if ( isset( $args['number'] ) && $args['number'] > 0 ) {
		$found = array_slice( $found, 0, (int) $args['number'] );
	}
	if ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) {
		$found = array_map( static function ( $user ) { return (object) array( 'ID' => (string) $user->ID ); }, $found );
	}

	return $found;
}

// ---- The record's stand-ins, as bin/test-people-reader.php keeps them ------------------------

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['pmeta_log']     = array();
$GLOBALS['primed']        = array();
$GLOBALS['umeta_primed']  = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['last_changed']  = 1;

class WP_Post {
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_author = '0';
}

function wp_cache_get_last_changed( $group ) { return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1'; }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) { $GLOBALS['umeta_primed'][] = array( $type, array_values( array_map( 'intval', (array) $ids ) ) ); }
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) { $GLOBALS['primed'][] = array( array_values( array_map( 'intval', (array) $ids ) ), $update_meta_cache ); }
function get_transient( $name ) { return false; }
function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$GLOBALS['pmeta_log'][] = array( (int) $id, $key );
	$rows                   = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$rows                   = array_map(
		static function ( $value ) {
			return is_array( $value ) ? $value : ( null === $value ? '' : (string) $value );
		},
		$rows
	);
	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	$known                 = array_merge( array( 'publish', 'draft', 'pending', 'private', 'trash' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out                   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( ! in_array( $post->post_status, array_intersect( (array) ( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' ), $known ), true ) ) {
			continue;
		}
		// As core's: an empty list of authors is no limit.
		if ( ! empty( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				// The database compares a meta value without regard to letter case; `IN` asks for any of a list.
				foreach ( (array) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) as $asked ) {
					$match = $match || ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) $asked ) );
				}
			}
			if ( ! $match ) {
				continue;
			}
		}
		$out[] = $post;
	}

	usort( $out, static function ( $a, $b ) { return $a->ID - $b->ID; } );

	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		$out = array_map( static function ( $post ) { return $post->ID; }, $out );
	}

	return $out;
}

require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-impact-consent.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-graduates.php';

// The removed status is registered by its real call, as `init` does.
WPCPM_Enrollments::register_post_status();

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
function ck( $label, $got, $want ) {
	global $fails, $total;
	++$total;
	if ( $got === $want ) {
		echo 'ok   ' . $label . "\n";
		return;
	}
	++$fails;
	echo 'FAIL ' . $label . "\n";
	echo '       expected: ' . var_export( $want, true ) . "\n";
	echo '       actual:   ' . var_export( $got, true ) . "\n";
}

/** Turn the setting on or off, the one way `WPCPM_People::on_site()` reads it. */
function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

/** Forget what the stand-ins recorded. */
function forget() {
	$GLOBALS['queries']      = array();
	$GLOBALS['umeta_log']    = array();
	$GLOBALS['uqueries']     = 0;
	$GLOBALS['pqueries']     = array();
	$GLOBALS['pmeta_log']    = array();
	$GLOBALS['primed']       = array();
	$GLOBALS['umeta_primed'] = array();
}

/** The answer, asked as Student Impact asks it. */
function ask() {
	return apply_filters( 'wpcpm_graduates', array() );
}

/** Whether a serialized answer holds an at-sign or a key's shape. */
function leaks( $answer ) {
	$text = serialize( $answer );

	return array(
		'at'  => false !== strpos( $text, chr( 64 ) ),
		'key' => 1 === preg_match( '/(rec|enr|mnt)[A-Za-z0-9]{14}/', $text ),
	);
}

/**
 * Put an enrollment straight into the stand-in's tables, as the fill leaves one.
 *
 * @param int    $author The account, 0 for a person held by address.
 * @param array  $fields Field names of `WPCPM_Enrollments::FIELDS`.
 * @param string $status Post status.
 * @return int The post ID.
 */
function rec_enrollment( $author, array $fields, $status = 'private' ) {
	$GLOBALS['next_id'] = isset( $GLOBALS['next_id'] ) ? $GLOBALS['next_id'] + 1 : 100;

	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id'];
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $status;
	$post->post_title  = $fields['key'];
	$post->post_author = (string) (int) $author;

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}

	++$GLOBALS['last_changed'];

	return $post->ID;
}

// ---- The copies: three accounts, and one past student who did not graduate ------------------

$GLOBALS['users'] = array(
	41 => new WP_User( 41, 'Zdzblo Lakowe', 'zdzblo@example.org', array( 'wpcpm_student' ) ),
	42 => new WP_User( 42, 'Kaku Hanako', 'kaku@example.org', array( 'wpcpm_student' ) ),
	43 => new WP_User( 43, 'Student C', 'student.c@example.org', array( 'wpcpm_student' ) ),
	44 => new WP_User( 44, 'Student D', 'student.d@example.org', array( 'subscriber' ) ),
	45 => new WP_User( 45, 'Mentor A', 'mentor.a@example.org', array( 'wpcpm_mentor' ) ),
);

// A graduate with a username and a team, as the students sync writes the row (no `is_graduate` kept on it).
$GLOBALS['umeta'][41] = array(
	'wpcpm_student_record_id' => 'recSTUDENTZ000001',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTZ0000001',
		'name'           => 'Źdźbło Łąkowe',
		'email'          => 'zdzblo@example.org',
		'program'        => 'Graduated',
		'is_past'        => true,
		'username'       => 'zdzblo',
		'team'           => 'Polyglots',
		'field_of_study' => 'Linguistics',
		'accessibility'  => 'None',
	),
);
// A graduate with no username.
$GLOBALS['umeta'][42] = array(
	'wpcpm_student_record_id' => 'recSTUDENTK000001',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTK0000001',
		'name'           => '架空 花子',
		'email'          => 'kaku@example.org',
		'program'        => 'Graduated',
		'is_past'        => true,
		'username'       => '',
		'team'           => 'Core',
		'field_of_study' => 'History',
		'accessibility'  => 'None',
	),
);
// An enrolled student.
$GLOBALS['umeta'][43] = array(
	'wpcpm_student_record_id' => 'recSTUDENTC000001',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTC0000001',
		'name'           => 'Student C',
		'email'          => 'student.c@example.org',
		'program'        => 'Designer Track',
		'is_past'        => false,
		'username'       => 'studentc',
		'team'           => 'Design',
		'field_of_study' => 'Design',
		'accessibility'  => 'None',
	),
);
// A past student who did not complete: past, and no graduate.
$GLOBALS['umeta'][44] = array(
	'wpcpm_student_record_id' => 'recSTUDENTD000001',
	'wpcpm_student_program'   => array(
		'record_id'      => 'recREPORTD0000001',
		'name'           => 'Student D',
		'email'          => 'student.d@example.org',
		'program'        => 'Did not complete',
		'is_past'        => true,
		'username'       => 'studentd',
		'team'           => 'Training',
		'field_of_study' => 'Physics',
		'accessibility'  => 'None',
	),
);
// A mentor, with no program row: not walked.
$GLOBALS['umeta'][45] = array( 'wpcpm_mentor_record_id' => 'recMENTORA0000001' );

// ---- The record: four enrollments, which disagree with the copies on purpose ----------------

$e_pad = rec_enrollment( 51, array( 'key' => 'enrPADURE00000001', 'name' => 'Pădure Înaltă', 'email' => 'padure@example.org', 'username' => ' pad ', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => ' Polyglots ', 'Slack Name' => 'pad' ) ) );
$e_oasis = rec_enrollment( 52, array( 'key' => 'enrOASIS000000001', 'name' => 'الواحة الخضراء', 'email' => 'oasis@example.org', 'username' => '', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'Core' ) ) );
$e_enr = rec_enrollment( 53, array( 'key' => 'enrENROLLED000001', 'name' => 'Student E', 'email' => 'student.e@example.org', 'username' => 'studente', 'state' => 'enrolled', 'current' => '1' ) );
$e_gone = rec_enrollment( 54, array( 'key' => 'enrREMOVED0000001', 'name' => 'Student R', 'email' => 'student.r@example.org', 'username' => 'studentr', 'state' => 'graduated' ), WPCPM_People_Keys::STATUS_REMOVED );

// ---- The filter --------------------------------------------------------------------------------

echo "=== The filter ===\n";

ck( 'the filter\'s name is wpcpm_graduates', WPCPM_Graduates::FILTER, 'wpcpm_graduates' );
ck( 'before init() the filter passes its value through', ask(), array() );

$GLOBALS['hooked'] = array();
WPCPM_Graduates::init();
ck( 'init() adds exactly two filters, wpcpm_graduates and wpcpm_graduates_shown, and no action', $GLOBALS['hooked'], array( array( 'filter', 'wpcpm_graduates' ), array( 'filter', 'wpcpm_graduates_shown' ) ) );

// ---- Off: the copies ---------------------------------------------------------------------------

echo "\n=== Off: the copies ===\n";

set_on_site( false );
forget();
$off = ask();

ck(
	'two graduates are counted, the answer says it came from the copies, and the one with a username is listed with its name, username and team',
	$off,
	array(
		'count'     => 2,
		'source'    => 'copies',
		'graduates' => array(
			array(
				'name'     => 'Źdźbło Łąkowe',
				'username' => 'zdzblo',
				'team'     => 'Polyglots',
			),
		),
	)
);

$walks = array_values(
	array_filter(
		$GLOBALS['queries'],
		static function ( $args ) {
			return isset( $args['meta_query'][0]['key'] ) && 'wpcpm_student_program' === $args['meta_query'][0]['key'];
		}
	)
);
ck( 'the accounts that hold a program row are walked in one users query, as IDs', array( count( $walks ), isset( $walks[0]['fields'] ) ? $walks[0]['fields'] : '', isset( $walks[0]['number'] ) ? $walks[0]['number'] : 0 ), array( 1, 'ID', -1 ) );
ck( 'and their meta is read into the cache in one go', $GLOBALS['umeta_primed'], array( array( 'user', array( 41, 42, 43, 44 ) ) ) );
ck( 'no WP_User_Query is made the long way', $GLOBALS['uqueries'], 0 );

$enrollment_queries = array_filter(
	$GLOBALS['pqueries'],
	static function ( $args ) {
		return isset( $args['post_type'] ) && WPCPM_Enrollments::POST_TYPE === $args['post_type'];
	}
);
$enrollment_meta    = array_filter(
	$GLOBALS['pmeta_log'],
	static function ( $call ) {
		return isset( $GLOBALS['posts'][ $call[0] ] ) || 0 === strpos( (string) $call[1], '_wpcpm_enr_' );
	}
);
ck( 'off, no enrollment is read: no query of the post type, no enrollment meta', array( count( $enrollment_queries ), count( $enrollment_meta ), count( $GLOBALS['primed'] ) ), array( 0, 0, 0 ) );
ck( 'off, the answer holds no at-sign and no key', leaks( $off ), array( 'at' => false, 'key' => false ) );
ck( 'off, the answer\'s keys are the count, the source and the list, in that order', array_keys( $off ), array( 'count', 'source', 'graduates' ) );

// ---- On: the record ----------------------------------------------------------------------------

echo "\n=== On: the record ===\n";

set_on_site( true );
forget();
$on = ask();

ck(
	'two live graduated enrollments are counted, the answer says it came from the record, and the one with a username is listed trimmed, its team the report\'s answer',
	$on,
	array(
		'count'     => 2,
		'source'    => 'record',
		'graduates' => array(
			array(
				'name'     => 'Pădure Înaltă',
				'username' => 'pad',
				'team'     => 'Polyglots',
			),
		),
	)
);

$enrollment_queries = array_values(
	array_filter(
		$GLOBALS['pqueries'],
		static function ( $args ) {
			return isset( $args['post_type'] ) && WPCPM_Enrollments::POST_TYPE === $args['post_type'];
		}
	)
);
ck(
	'the enrollments at Graduated are found in one query of live ones, by the state',
	array( count( $enrollment_queries ), isset( $enrollment_queries[0]['post_status'] ) ? $enrollment_queries[0]['post_status'] : null, isset( $enrollment_queries[0]['meta_key'] ) ? $enrollment_queries[0]['meta_key'] : '', isset( $enrollment_queries[0]['meta_value'] ) ? $enrollment_queries[0]['meta_value'] : '' ),
	array( 1, array( 'private' ), '_wpcpm_enr_state', 'graduated' )
);
ck( 'and their posts and meta are read into the caches in one go', $GLOBALS['primed'], array( array( array( $e_pad, $e_oasis ), true ) ) );

$program_reads = array_filter(
	$GLOBALS['umeta_log'],
	static function ( $call ) {
		return 'wpcpm_student_program' === $call[1];
	}
);
$program_walks = array_filter(
	$GLOBALS['queries'],
	static function ( $args ) {
		return ( isset( $args['meta_key'] ) && 'wpcpm_student_program' === $args['meta_key'] ) || ( isset( $args['meta_query'][0]['key'] ) && 'wpcpm_student_program' === $args['meta_query'][0]['key'] );
	}
);
ck( 'on, no copy is read: no program row, no walk of the accounts by it', array( count( $program_reads ), count( $program_walks ) ), array( 0, 0 ) );
ck( 'on, no account is read or queried at all', array( count( $GLOBALS['umeta_log'] ), count( $GLOBALS['queries'] ), $GLOBALS['uqueries'] ), array( 0, 0, 0 ) );
ck( 'on, the answer holds no at-sign and no key', leaks( $on ), array( 'at' => false, 'key' => false ) );
ck( 'on, the answer\'s keys are the count, the source and the list, in that order', array_keys( $on ), array( 'count', 'source', 'graduates' ) );

// ---- The order, and the rows a graduate holds --------------------------------------------------

echo "\n=== The order ===\n";

// Two more graduates with a username, one whose name sorts first, and one whose state was stored in another case:
// the database finds it, and the state compared exactly leaves it out.
rec_enrollment( 55, array( 'key' => 'enrAARDVARK000001', 'name' => 'Aardvark Student', 'email' => 'aardvark@example.org', 'username' => 'aardvark', 'state' => 'graduated' ) );
rec_enrollment( 56, array( 'key' => 'enrZEBRA000000001', 'name' => 'zebra Student', 'email' => 'zebra@example.org', 'username' => 'zebra', 'state' => 'graduated' ) );
rec_enrollment( 57, array( 'key' => 'enrCASE0000000001', 'name' => 'Case Student', 'email' => 'case@example.org', 'username' => 'case', 'state' => 'Graduated' ) );

$on   = ask();
$rows = isset( $on['graduates'] ) && is_array( $on['graduates'] ) ? $on['graduates'] : array();
ck( 'the list is in name order, letter case and accents aside', array_column( $rows, 'name' ), array( 'Aardvark Student', 'Pădure Înaltă', 'zebra Student' ) );
ck( 'every graduate is counted, the one listed with no username among them; a state in another case is none', isset( $on['count'] ) ? $on['count'] : null, 4 );
ck( 'each row holds the three fields and nothing more', array_values( array_unique( array_map( static function ( $row ) { return implode( ',', array_keys( $row ) ); }, $rows ) ) ), array( 'name,username,team' ) );
ck( 'a row with no team answers an empty team', isset( $rows[0]['team'] ) ? $rows[0]['team'] : null, '' );

// ---- Typed text, and a person counted and listed once: the copies -------------------------------

echo "\n=== Typed text: the copies ===\n";

/**
 * A program row as the students sync writes it, for a past graduate unless the fields say otherwise.
 *
 * @param int   $user_id The account.
 * @param array $fields  Fields of the row over the defaults.
 * @param array $meta    Other account keys.
 */
function copy_row( $user_id, array $fields, array $meta = array() ) {
	$GLOBALS['users'][ $user_id ] = new WP_User( $user_id, 'Account ' . $user_id, 'account' . $user_id . '@example.org', array( 'wpcpm_student' ) );
	$GLOBALS['umeta'][ $user_id ] = array_merge(
		array(
			'wpcpm_student_program' => array_merge(
				array(
					'record_id'      => '',
					'program'        => 'Graduated',
					'is_past'        => true,
					'field_of_study' => 'Design',
					'accessibility'  => 'None',
				),
				$fields
			),
		),
		$meta
	);
}

// Pending graduation, not past: its status reads as a graduation, and it is none yet.
copy_row( 46, array( 'name' => 'Pending Student', 'program' => 'Pending graduation', 'is_past' => false, 'username' => 'pending', 'team' => 'Core' ) );
// An address in each of the three fields, one graduate a field.
copy_row( 47, array( 'name' => 'Addr Name addr.name' . chr( 64 ) . 'example.org', 'username' => 'addrname', 'team' => 'Docs' ) );
copy_row( 48, array( 'name' => 'Username Address', 'username' => 'user.addr' . chr( 64 ) . 'example.org', 'team' => 'Docs' ) );
copy_row( 49, array( 'name' => 'Team Address', 'username' => 'teamaddr', 'team' => 'team' . chr( 64 ) . 'example.org' ) );
// Markup and a line break in the name, a control character and markup in the team.
copy_row( 50, array( 'name' => "<b>Markup</b>\nName", 'username' => 'markup', 'team' => "Core\x07<i>Team</i>" ) );
// A username typed as a profile address.
copy_row( 51, array( 'name' => 'Profile User', 'username' => 'https://profiles.wordpress.org/graduate-one/', 'team' => 'Meta' ) );
// Blank fields the sync heals from a mentor's card: read through the reader, each would cost one more users query.
copy_row(
	52,
	array( 'name' => 'Healable Grad', 'username' => 'healable', 'team' => 'Test', 'field_of_study' => '', 'accessibility' => '' ),
	array(
		'wpcpm_student_record_id' => 'recSTUDENTH000001',
		'wpcpm_student_mentor'    => array( 'record_id' => 'recMENTORA0000001', 'name' => 'Mentor A' ),
	)
);
$GLOBALS['umeta'][45]['wpcpm_mentees'] = array( array( 'record_id' => 'recSTUDENTH000001', 'field_of_study' => 'Testing', 'accessibility' => 'None' ) );
// A web address in the name and in the team.
copy_row( 53, array( 'name' => 'Visit www.example.org', 'username' => 'wwwname', 'team' => 'https://example.org/team' ) );

set_on_site( false );
forget();
$off = ask();

ck(
	'off, each field is cleaned: an address in a name gives the username, in a username no row, in a team no team; markup and control characters go; a profile address gives its username',
	$off,
	array(
		'count'     => 9,
		'source'    => 'copies',
		'graduates' => array(
			array(
				'name'     => 'addrname',
				'username' => 'addrname',
				'team'     => 'Docs',
			),
			array(
				'name'     => 'Healable Grad',
				'username' => 'healable',
				'team'     => 'Test',
			),
			array(
				'name'     => 'Markup Name',
				'username' => 'markup',
				'team'     => 'CoreTeam',
			),
			array(
				'name'     => 'Profile User',
				'username' => 'graduate-one',
				'team'     => 'Meta',
			),
			array(
				'name'     => 'Team Address',
				'username' => 'teamaddr',
				'team'     => '',
			),
			array(
				'name'     => 'wwwname',
				'username' => 'wwwname',
				'team'     => '',
			),
			array(
				'name'     => 'Źdźbło Łąkowe',
				'username' => 'zdzblo',
				'team'     => 'Polyglots',
			),
		),
	)
);
ck( 'off, the answer makes exactly one users query, whatever the rows hold', array( count( $GLOBALS['queries'] ), $GLOBALS['uqueries'] ), array( 1, 0 ) );
ck( 'off, the typed fixtures leave no at-sign and no key', leaks( $off ), array( 'at' => false, 'key' => false ) );

// ---- Typed text, and a person counted and listed once: the record --------------------------------

echo "\n=== Typed text and people: the record ===\n";

// A graduate of two tracks under one account: listed once, from the newer enrollment; counted once.
rec_enrollment( 58, array( 'key' => 'enrTWOTRACKOLD001', 'name' => 'Two Track Old', 'email' => 'two@example.org', 'username' => 'twotrack', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'Old' ) ) );
rec_enrollment( 58, array( 'key' => 'enrTWOTRACKNEW001', 'name' => 'Two Track New', 'email' => 'two@example.org', 'username' => 'TwoTrack', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'New' ) ) );
// Two graduated enrollments held by one address and no account: counted once, listed once.
rec_enrollment( 0, array( 'key' => 'enrHELDOLD0000001', 'name' => 'Held Old', 'email' => ' Held' . chr( 64 ) . 'Example.org ', 'username' => 'Held.One', 'state' => 'graduated' ) );
rec_enrollment( 0, array( 'key' => 'enrHELDNEW0000001', 'name' => 'Held New', 'email' => 'held' . chr( 64 ) . 'example.org', 'username' => 'held.one', 'state' => 'graduated' ) );
// An erased graduated enrollment: no account, no address, no username. Counted once by its key, never listed.
rec_enrollment( 0, array( 'key' => 'enrERASED00000001', 'name' => 'Erased', 'email' => '', 'username' => '', 'state' => 'graduated' ) );
// An address in each of the three fields, one graduate a field.
rec_enrollment( 60, array( 'key' => 'enrMAILNAME000001', 'name' => 'Mail Name mail' . chr( 64 ) . 'example.org', 'email' => 'mail' . chr( 64 ) . 'example.org', 'username' => 'mailname', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'Docs' ) ) );
rec_enrollment( 61, array( 'key' => 'enrUSERMAIL000001', 'name' => 'User Mail', 'email' => 'user.mail' . chr( 64 ) . 'example.org', 'username' => 'user.mail' . chr( 64 ) . 'example.org', 'state' => 'graduated' ) );
rec_enrollment( 62, array( 'key' => 'enrTEAMMAIL000001', 'name' => 'Team Mail', 'email' => 'team.mail' . chr( 64 ) . 'example.org', 'username' => 'teammail', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => 'team' . chr( 64 ) . 'example.org' ) ) );
// Markup and a line break in the name, a control character and markup in the team.
rec_enrollment( 63, array( 'key' => 'enrMARKUP00000001', 'name' => "<b>Mark</b>\nUp", 'email' => 'mark' . chr( 64 ) . 'example.org', 'username' => 'markup', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => "Core\x07<i>Team</i>" ) ) );
// A username typed as a profile address, with no scheme.
rec_enrollment( 64, array( 'key' => 'enrPROFILE0000001', 'name' => 'Profile Record', 'email' => 'profile' . chr( 64 ) . 'example.org', 'username' => 'profiles.wordpress.org/graduate-two', 'state' => 'graduated' ) );
// A name and a team past 100 characters.
rec_enrollment( 65, array( 'key' => 'enrLONGNAME000001', 'name' => str_repeat( 'A', 101 ), 'email' => 'long' . chr( 64 ) . 'example.org', 'username' => 'longname', 'state' => 'graduated', 'answers' => array( 'Main Contribution Team' => str_repeat( 'T', 101 ) ) ) );

set_on_site( true );
forget();
$on = ask();

ck(
	'on, each person once: two tracks of one account and two enrollments of one address are one row and one count; the erased one is counted and not listed; each field cleaned as off',
	$on,
	array(
		'count'     => 13,
		'source'    => 'record',
		'graduates' => array(
			array(
				'name'     => 'Aardvark Student',
				'username' => 'aardvark',
				'team'     => '',
			),
			array(
				'name'     => 'Held New',
				'username' => 'held.one',
				'team'     => '',
			),
			array(
				'name'     => 'longname',
				'username' => 'longname',
				'team'     => '',
			),
			array(
				'name'     => 'mailname',
				'username' => 'mailname',
				'team'     => 'Docs',
			),
			array(
				'name'     => 'Mark Up',
				'username' => 'markup',
				'team'     => 'CoreTeam',
			),
			array(
				'name'     => 'Profile Record',
				'username' => 'graduate-two',
				'team'     => '',
			),
			array(
				'name'     => 'Pădure Înaltă',
				'username' => 'pad',
				'team'     => 'Polyglots',
			),
			array(
				'name'     => 'Team Mail',
				'username' => 'teammail',
				'team'     => '',
			),
			array(
				'name'     => 'Two Track New',
				'username' => 'twotrack',
				'team'     => 'New',
			),
			array(
				'name'     => 'zebra Student',
				'username' => 'zebra',
				'team'     => '',
			),
		),
	)
);
ck( 'on, the typed fixtures leave no at-sign and no key', leaks( $on ), array( 'at' => false, 'key' => false ) );
ck( 'on, still no account is read or queried', array( count( $GLOBALS['umeta_log'] ), count( $GLOBALS['queries'] ) ), array( 0, 0 ) );

// ---- Who agreed to be shown --------------------------------------------------------------------

echo "\n=== The graduates who agreed ===\n";

/** The second answer, asked as Student Impact asks it each time it draws the page. */
function ask_shown( $value = null ) {
	return apply_filters( 'wpcpm_graduates_shown', $value );
}

/** An account that holds a graduate's own yes for one username, as WPCPM_Impact_Consent keeps it. */
function agrees( $user_id, $username ) {
	if ( ! isset( $GLOBALS['users'][ $user_id ] ) ) {
		$GLOBALS['users'][ $user_id ] = new WP_User( $user_id, 'Account ' . $user_id, 'account' . $user_id . '@example.org', array( 'wpcpm_student' ) );
	}
	$GLOBALS['umeta'][ $user_id ]['wpcpm_impact_shown'] = array( 'at' => 1798700000, 'username' => $username );
}

/** Who an answer names. */
function named( $answer ) {
	return array_column( is_array( $answer ) && isset( $answer['graduates'] ) ? $answer['graduates'] : array(), 'username' );
}

$nobody = array(
	'count'     => 0,
	'source'    => 'record',
	'graduates' => array(),
);

ck( 'the second filter\'s name is wpcpm_graduates_shown', defined( 'WPCPM_Graduates::FILTER_SHOWN' ) ? constant( 'WPCPM_Graduates::FILTER_SHOWN' ) : null, 'wpcpm_graduates_shown' );

set_on_site( true );
forget();
$before = ask();
forget();
ck( 'with nobody who agreed the answer is the record\'s, and empty', ask_shown( array( 'anything' ) ), $nobody );
ck( 'and one users query is all it cost: no enrollment was looked for', array( count( $GLOBALS['queries'] ), count( $GLOBALS['pqueries'] ) ), array( 1, 0 ) );

// A graduate; one with no username; one still enrolled; one whose enrollment was removed; one of two tracks; one whose
// state was stored in another case; one with no enrollment at all.
array_map( 'agrees', array( 51, 52, 53, 54, 58, 57, 47 ), array( 'pad', '', 'studente', 'studentr', 'twotrack', 'case', 'addrname' ) );
forget();
$shown = ask_shown();
ck(
	'only the graduates who agreed are named, once each, with the fields cleaned as in the first answer; one with no username has no yes, since a yes is for one username',
	$shown,
	array(
		'count'     => 2,
		'source'    => 'record',
		'graduates' => array(
			array(
				'name'     => 'Pădure Înaltă',
				'username' => 'pad',
				'team'     => 'Polyglots',
			),
			array(
				'name'     => 'Two Track New',
				'username' => 'twotrack',
				'team'     => 'New',
			),
		),
	)
);
$asked = isset( $GLOBALS['pqueries'][0]['author__in'] ) ? array_map( 'intval', $GLOBALS['pqueries'][0]['author__in'] ) : array();
sort( $asked );
ck( 'it starts from the accounts that agreed: one users query, one enrollments query of those accounts alone, and one that asks who else holds their usernames', array( count( $GLOBALS['queries'] ), count( $GLOBALS['pqueries'] ), $asked, $GLOBALS['pqueries'][1]['meta_value'] ?? null ), array( 1, 2, array( 47, 51, 52, 53, 54, 57, 58 ), array( 'pad', 'twotrack' ) ) );
$primed = $GLOBALS['umeta_primed'][0] ?? array( '', array() );
sort( $primed[1] );
ck( 'the accounts\' meta, where the yes is, is read in one go', array( count( $GLOBALS['umeta_primed'] ), $primed ), array( 1, array( 'user', array( 47, 51, 52, 53, 54, 57, 58 ) ) ) );
ck( 'the first answer is what it was before anybody agreed', ask(), $before );
ck( 'the answer holds no at-sign and no key', leaks( $shown ), array( 'at' => false, 'key' => false ) );

// One person, two usernames: the newest graduated enrollment that has one names them, once.
rec_enrollment( 70, array( 'key' => 'enrRENAMEDOLD0001', 'name' => 'Renamed Old', 'email' => 'renamed@example.org', 'username' => 'renamed-old', 'state' => 'graduated' ) );
rec_enrollment( 70, array( 'key' => 'enrRENAMEDNEW0001', 'name' => 'Renamed New', 'email' => 'renamed@example.org', 'username' => 'renamed-new', 'state' => 'graduated' ) );
rec_enrollment( 70, array( 'key' => 'enrRENAMEDLAST001', 'name' => 'Renamed Last', 'email' => 'renamed@example.org', 'username' => '', 'state' => 'graduated' ) );
agrees( 70, 'renamed-new' );
$shown = ask_shown();
ck( 'one account is one card, whatever its enrollments hold: the newest username', array( $shown['count'] ?? null, named( $shown ) ), array( 3, array( 'pad', 'renamed-new', 'twotrack' ) ) );
agrees( 70, 'renamed-old' );
ck( 'and a yes for the older one names nobody', named( ask_shown() ), array( 'pad', 'twotrack' ) );
agrees( 70, 'renamed-new' );

// The enrollment decides, whatever the account holds (point 5).
$GLOBALS['pmeta'][ $e_pad ][ WPCPM_Enrollments::META_STATE ] = array( 'enrolled' );
ck( 'an enrollment moved to another state is not shown', in_array( 'pad', named( ask_shown() ), true ), false );
$GLOBALS['pmeta'][ $e_pad ][ WPCPM_Enrollments::META_STATE ] = array( 'graduated' );
ck( 'and is again once it is at Graduated', in_array( 'pad', named( ask_shown() ), true ), true );
$GLOBALS['posts'][ $e_pad ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'a removed enrollment is not shown', in_array( 'pad', named( ask_shown() ), true ), false );
$GLOBALS['posts'][ $e_pad ]->post_status = 'private';
$GLOBALS['posts'][ $e_pad ]->post_author = '0';
ck( 'an account taken off its enrollment is not shown', in_array( 'pad', named( ask_shown() ), true ), false );
$GLOBALS['posts'][ $e_pad ]->post_author = '51';
$kept_pad = $GLOBALS['pmeta'][ $e_pad ];
foreach ( array( 'name', 'username', 'email' ) as $blanked ) {
	$GLOBALS['pmeta'][ $e_pad ][ WPCPM_Enrollments::FIELDS[ $blanked ] ] = array( '' );
}
ck( 'an erased enrollment is not shown', in_array( 'pad', named( ask_shown() ), true ), false );
$GLOBALS['pmeta'][ $e_pad ] = $kept_pad;
$kept_user = $GLOBALS['users'][51];
unset( $GLOBALS['users'][51] );
ck( 'a deleted account is not shown', in_array( 'pad', named( ask_shown() ), true ), false );
$GLOBALS['users'][51] = $kept_user;
unset( $GLOBALS['umeta'][51]['wpcpm_impact_shown'] );
ck( 'and neither is a graduate who no longer agrees', in_array( 'pad', named( ask_shown() ), true ), false );
agrees( 51, 'pad' );

// ---- A yes is for one username -------------------------------------------------------------------

echo "\n=== A yes is for one username ===\n";

/** What the second answer says of `pad`: named or not, and how many agreed. */
function pad_shown() {
	$answer = ask_shown();
	return array( in_array( 'pad', named( $answer ), true ), $answer['count'] ?? null );
}

$username = WPCPM_Enrollments::FIELDS['username'];
$GLOBALS['pmeta'][ $e_pad ][ $username ] = array( 'aardvark-two' );
$answer                                  = ask_shown();
ck( 'a changed username: the person is named under neither, and their yes does not count', array( pad_shown(), in_array( 'aardvark-two', named( $answer ), true ), false !== strpos( serialize( $answer ), 'aardvark-two' ) ), array( array( false, 2 ), false, false ) );
$GLOBALS['pmeta'][ $e_pad ][ $username ] = array( 'aardvark' );
ck( 'changed to a username another graduate has: that one is not named through it', in_array( 'aardvark', named( ask_shown() ), true ), false );
$GLOBALS['pmeta'][ $e_pad ][ $username ] = array( '' );
ck( 'an emptied username: not named', pad_shown(), array( false, 2 ) );
$GLOBALS['pmeta'][ $e_pad ][ $username ] = array( 'pad' );
ck( 'the same username again: named', pad_shown(), array( true, 3 ) );

foreach ( array( 'a time alone' => 1798700000, 'no username' => array( 'at' => 1798700000 ), 'no time' => array( 'username' => 'pad' ) ) as $what => $value ) {
	$GLOBALS['umeta'][51]['wpcpm_impact_shown'] = $value;
	ck( 'what is kept holds ' . $what . ': no yes', pad_shown(), array( false, 2 ) );
}
agrees( 51, 'pad' );

foreach ( array(
	'an account of its own, still enrolled'          => array( 71, 'other@example.org', 'enrolled', 'pad' ),
	'a person held by address, waiting for a decision' => array( 0, 'other@example.org', 'registered', 'pad' ),
	'a person with no address'                       => array( 0, '', 'graduated', 'pad' ),
	'an account that wrote it in capitals'           => array( 71, 'other@example.org', 'graduated', 'PAD' ),
) as $who => $other ) {
	$taken = rec_enrollment( $other[0], array( 'key' => 'enrTAKENPAD000001', 'name' => 'Taken Example', 'email' => $other[1], 'username' => $other[3], 'state' => $other[2] ) );
	ck( 'the username is on another person\'s enrollment too (' . $who . '): nobody is named under it, and the one who agreed still counts', pad_shown(), array( false, 3 ) );
	unset( $GLOBALS['posts'][ $taken ], $GLOBALS['pmeta'][ $taken ] );
}

foreach ( array(
	'a second program on the same account' => array( 51, 'second@example.org', 'enrolled', 'private' ),
	'one held by the same address'         => array( 0, ' Padure@Example.org ', 'registered', 'private' ),
	'one that was found to be spam'        => array( 0, 'other@example.org', 'spam', 'private' ),
	'one that was removed'                 => array( 71, 'other@example.org', 'graduated', WPCPM_People_Keys::STATUS_REMOVED ),
) as $who => $other ) {
	$same = rec_enrollment( $other[0], array( 'key' => 'enrSAMEPAD0000001', 'name' => 'Same Example', 'email' => $other[1], 'username' => 'pad', 'state' => $other[2] ), $other[3] );
	ck( 'an enrollment that is nobody else\'s does not count (' . $who . '): still named', pad_shown(), array( true, 3 ) );
	unset( $GLOBALS['posts'][ $same ], $GLOBALS['pmeta'][ $same ] );
}

set_on_site( false );
forget();
ck( 'while the site does not keep the record nobody is named, and nothing is read', array( ask_shown(), count( $GLOBALS['queries'] ), count( $GLOBALS['pqueries'] ) ), array( array( 'count' => 0, 'source' => 'copies', 'graduates' => array() ), 0, 0 ) );
set_on_site( true );

echo "\n=== One account, for its own card ===\n";

ck( 'a graduate with a username: the name and the username as the page prints them', WPCPM_Graduates::account( 51 ), array( 'graduate' => true, 'name' => 'Pădure Înaltă', 'username' => 'pad', 'shared' => false, 'key' => 'enrPADURE00000001' ) );
ck( 'a graduate of two tracks: the newest enrollment\'s', WPCPM_Graduates::account( 58 ), array( 'graduate' => true, 'name' => 'Two Track New', 'username' => 'twotrack', 'shared' => false, 'key' => 'enrTWOTRACKNEW001' ) );
ck( 'the name is that of the enrollment the username is read from, cleaned as in the answer', array( WPCPM_Graduates::account( 70 )['name'], WPCPM_Graduates::account( 60 )['name'] ), array( 'Renamed New', 'mailname' ) );
ck( 'a graduate with no username', WPCPM_Graduates::account( 52 ), array( 'graduate' => true, 'name' => '', 'username' => '', 'shared' => false, 'key' => 'enrOASIS000000001' ) );
$taken = rec_enrollment( 71, array( 'key' => 'enrTAKENPAD000001', 'name' => 'Taken Example', 'email' => 'other@example.org', 'username' => 'pad', 'state' => 'enrolled' ) );
ck( 'a username another person\'s enrollment holds too', WPCPM_Graduates::account( 51 )['shared'], true );
unset( $GLOBALS['posts'][ $taken ], $GLOBALS['pmeta'][ $taken ] );
$none = array( 'graduate' => false, 'name' => '', 'username' => '', 'shared' => false, 'key' => '' );
ck( 'an enrolled student, a removed enrollment, an account with none and no account are no graduate', array( WPCPM_Graduates::account( 53 ), WPCPM_Graduates::account( 54 ), WPCPM_Graduates::account( 47 ), WPCPM_Graduates::account( 0 ) ), array( $none, $none, $none, $none ) );
set_on_site( false );
ck( 'and nobody is while the site does not keep the record', WPCPM_Graduates::account( 51 ), $none );
set_on_site( true );

// ---- The source --------------------------------------------------------------------------------

echo "\n=== The source ===\n";

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-graduates.php';
$class_code = (string) file_get_contents( $class_file );

$askers = array();
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	if ( 'php' !== $file->getExtension() || realpath( $file->getPathname() ) === realpath( $class_file ) ) {
		continue;
	}
	if ( preg_match( '/apply_filters\(\s*(\'wpcpm_graduates(_shown)?\'|"wpcpm_graduates(_shown)?"|WPCPM_Graduates::FILTER)/', (string) file_get_contents( $file->getPathname() ) ) ) {
		$askers[] = substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) );
	}
}
ck( 'no file under includes/ but the class asks either filter, so no page of this plugin reaches the answers', $askers, array() );
ck( 'the class asks the mode of WPCPM_People::on_site() and reads no setting by its name', array( (bool) preg_match( '/WPCPM_People::on_site\(\)/', $class_code ), (bool) preg_match( '/people_on_site|WPCPM_Settings/', $class_code ) ), array( true, false ) );
ck( 'the class writes nothing: no update, add or delete call, no mail, no Airtable request', (bool) preg_match( '/\b(update_(?!meta_cache)|add_(?!filter)|delete_|wp_mail|wp_insert|wp_update|WPCPM_Airtable)/', $class_code ), false );
ck( 'no dash a copy rule refuses, in the class or this suite', (bool) preg_match( '/\x{2014}|\x{2013}/u', $class_code . file_get_contents( __FILE__ ) ), false );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
