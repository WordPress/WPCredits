<?php
/**
 * The semester report, read from the site's record.
 *
 * With the site keeping the students' and mentors' record, a school's report reads its students' reports and their
 * Feedback form 3 answers from the enrollments, and nothing asks Airtable. With the setting off it reads Airtable as it
 * always did. What is pinned here and why:
 *
 * - **Site mode reads the record and nothing else.** No request is recorded, no transient is read or written (a
 *   five-minute cache would hide a student's withdrawn consent), and the snapshot lists what the enrollments say, under
 *   the same joining and consent rules: the institution link keeps or drops a row, a quote nobody released is held
 *   nowhere, a removed enrollment and another school's enrollment of the same address are never counted.
 * - **A changed answer shows at once.** The next consent check reads the record again.
 * - **The columns are the two lists the report always asked Airtable for.** Hours, status, grades, ratings and the
 *   project summary are read from neither source, and a planted value in each is never in the snapshot.
 * - **The one new sentence.** With the roster gone, the consent check says "Try again in a while." in site mode and
 *   "Try again after the next sync." with the setting off.
 * - **Off is as built.** Chunked Airtable reads, two transients, no list view read, and the report writes nothing to the
 *   record in either mode, the freeze included.
 *
 * Run from the plugin root:  php bin/test-semester-report-record.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['posts']          = array();
$GLOBALS['pmeta']          = array();
$GLOBALS['post_statuses']  = array();
$GLOBALS['opts']           = array(
	'date_format' => 'Y-m-d',
	'time_format' => 'H:i',
);
$GLOBALS['option_reads']   = array();
$GLOBALS['transients']     = array();
$GLOBALS['transient_log']  = array();
$GLOBALS['people_on_site'] = false;
$GLOBALS['requests']       = array();
$GLOBALS['airtable']       = array();
$GLOBALS['record_writes']  = 0;
$GLOBALS['primed']         = array();
$GLOBALS['last_changed']   = 1;
$GLOBALS['next_id']        = 100;
$GLOBALS['clock']          = 1700000000.0;

// The live tracks, as the Track Builder compiles them: the one track the fixture's enrollments are on.
$GLOBALS['opts']['wpcpm_tracks'] = array(
	'In Sensei' => array(
		'key'   => 'in_sensei',
		'label' => 'In Sensei',
	),
);

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID                = 0;
	public $post_type         = 'post';
	public $post_status       = 'draft';
	public $post_title        = '';
	public $post_content      = '';
	public $post_author       = '0';
	public $post_parent       = 0;
	public $post_modified_gmt = '';
	public $post_date_gmt     = '';
}

$GLOBALS['settings'] = array(
	'api_token'        => 'pat.test',
	'base_id'          => 'appTESTBASE',
	'reports_table'    => 'tblReports',
	'feedback_table'   => 'tblFeedback',
	'student_statuses' => array( 'In Sensei', 'Developer Track' ),
	'past_statuses'    => array( 'Graduate', 'Dropped out' ),
);

/** The settings, as far as the report, the views and the client read them. */
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		if ( 'people_on_site' === $key ) {
			return $GLOBALS['people_on_site'];
		}

		return array_key_exists( $key, $GLOBALS['settings'] ) ? $GLOBALS['settings'][ $key ] : $fallback;
	}

	public static function get() {
		return $GLOBALS['settings'];
	}
}

/** The institutions index, two schools stood in. */
class WPCPM_Institutions_Index {
	public static function rows() {
		return array(
			'recSCH00000000001' => array( 'name' => 'Szkoła Źdźbło' ),
			'recSCH00000000002' => array( 'name' => 'School B' ),
		);
	}

	public static function row( $id ) {
		$rows = self::rows();

		return isset( $rows[ $id ] ) ? $rows[ $id ] : null;
	}
}

/** The student form's field list, as far as the labels go: none. */
class WPCPM_Student_Report_Form {
	public static function fields( $track ) {
		return array();
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function _x( $text, $context = '', $domain = null ) {
	return $text;
}

function _n( $one, $many, $number, $domain = null ) {
	return 1 === (int) $number ? $one : $many;
}

function add_action( $hook = '', $callback = null, $priority = 10, $accepted_args = 1 ) {
	return true;
}

function add_filter() {}

function has_action( $hook, $callback = false ) {
	return false;
}

function do_action() {}

function apply_filters( $hook, $value ) {
	if ( 'wpcpm_program_labels' === $hook ) {
		return array( 'In Sensei' => 'In Sensei' );
	}

	return $value;
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function trailingslashit( $text ) {
	return rtrim( (string) $text, '/' ) . '/';
}

function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( (string) $url ) : parse_url( (string) $url, $component );
}

function esc_url_raw( $url, $protocols = null ) {
	$url = trim( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	$allowed = null === $protocols ? array( 'http', 'https', 'mailto' ) : (array) $protocols;
	$scheme  = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );

	if ( '' === $scheme ) {
		return 'http://' . $url;
	}

	return in_array( $scheme, $allowed, true ) ? $url : '';
}

function is_email( $value ) {
	return is_string( $value ) && (bool) filter_var( $value, FILTER_VALIDATE_EMAIL );
}

function wp_hash( $value, $scheme = 'auth' ) {
	return md5( (string) $value );
}

function wp_date( $format, $timestamp = null, $zone = null ) {
	return gmdate( (string) $format, null === $timestamp ? time() : (int) $timestamp );
}

function get_current_user_id() {
	return 7;
}

function wp_doing_cron() {
	return false;
}

function stripslashes_deep( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'stripslashes_deep', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_slash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_slash', $value );
	}

	return is_string( $value ) ? addslashes( $value ) : $value;
}

function wp_unslash( $value ) {
	return stripslashes_deep( $value );
}

/* ---- the options, the transients and the posts ------------------------------------------------------------------ */

function get_option( $name, $fallback = false ) {
	$GLOBALS['option_reads'][] = $name;

	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['opts'][ $name ] = $value;

	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	$GLOBALS['opts'][ $name ] = $value;

	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['opts'][ $name ] );

	return true;
}

function get_transient( $name ) {
	$GLOBALS['transient_log'][] = array( 'get', $name );

	return array_key_exists( $name, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $name ] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['transient_log'][]     = array( 'set', $name );
	$GLOBALS['transients'][ $name ] = $value;

	return true;
}

function delete_transient( $name ) {
	$GLOBALS['transient_log'][] = array( 'delete', $name );
	unset( $GLOBALS['transients'][ $name ] );

	return true;
}

/** Just enough `$wpdb` for the roster index's sweep: `esc_like()`, `prepare()` and a `get_col()` over the options. */
class WPCPM_Fake_WPDB {
	public $options = 'wp_options';

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function prepare( $sql, ...$args ) {
		return array(
			'sql'  => $sql,
			'args' => $args,
		);
	}

	public function get_col( $query ) {
		$pattern = (string) ( $query['args'][0] ?? '' );
		$regex   = '';

		for ( $i = 0, $n = strlen( $pattern ); $i < $n; $i++ ) {
			$c = $pattern[ $i ];

			if ( '\\' === $c && $i + 1 < $n ) {
				$regex .= preg_quote( $pattern[ ++$i ], '/' );
			} elseif ( '%' === $c ) {
				$regex .= '.*';
			} elseif ( '_' === $c ) {
				$regex .= '.';
			} else {
				$regex .= preg_quote( $c, '/' );
			}
		}

		return array_values(
			array_filter(
				array_keys( $GLOBALS['opts'] ),
				static function ( $name ) use ( $regex ) {
					return (bool) preg_match( '/^' . $regex . '$/', (string) $name );
				}
			)
		);
	}
}
$GLOBALS['wpdb'] = new WPCPM_Fake_WPDB();

/** As WordPress keeps it: the posts group's last-changed value moves on every write to a post or to its meta. */
function wp_cache_get_last_changed( $group ) {
	return 'posts' === $group ? '0.' . $GLOBALS['last_changed'] : '0.1';
}

function posts_changed() {
	++$GLOBALS['last_changed'];
}

function register_post_type( $type, $args = array() ) {
	return true;
}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function update_meta_cache( $type, $ids ) {}

// Core's priming of the post and meta caches, recorded: the report primes the enrollments it reads once.
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	$GLOBALS['primed'][] = array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache );
}

function get_post( $id = null ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
}

function get_post_field( $field, $post = null, $context = 'display' ) {
	$post = get_post( $post );

	return $post && isset( $post->$field ) ? $post->$field : '';
}

// A scalar comes back from post meta as a string, as core gives it; an array comes back with its own types.
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}

	return null === $value ? '' : (string) $value;
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	$rows = array_map( 'wpcpm_test_as_meta', $rows );

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

/** Whether a post of the stand-in is an enrollment or a mentor record: a write to one is a write to the record. */
function wpcpm_test_is_record( $id ) {
	$post = get_post( $id );

	return $post && in_array( $post->post_type, array( 'wpcpm_enrollment', 'wpcpm_mentor_rec' ), true );
}

function update_post_meta( $id, $key, $value ) {
	if ( wpcpm_test_is_record( $id ) ) {
		++$GLOBALS['record_writes'];
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( stripslashes_deep( $value ) );
	posts_changed();

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	return update_post_meta( $id, $key, $value );
}

function delete_post_meta( $id, $key, $value = '' ) {
	if ( wpcpm_test_is_record( $id ) ) {
		++$GLOBALS['record_writes'];
	}

	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	posts_changed();

	return true;
}

function wp_insert_post( $args, $error = false ) {
	$id   = ++$GLOBALS['next_id'];
	$post = new WP_Post();

	foreach ( (array) $args as $key => $value ) {
		if ( property_exists( $post, $key ) ) {
			$post->$key = stripslashes_deep( $value );
		}
	}

	if ( in_array( $post->post_type, array( 'wpcpm_enrollment', 'wpcpm_mentor_rec' ), true ) ) {
		++$GLOBALS['record_writes'];
	}

	$post->ID                = $id;
	$post->post_modified_gmt = gmdate( 'Y-m-d H:i:s', 1757000000 + $id );
	$post->post_date_gmt     = $post->post_modified_gmt;
	$GLOBALS['posts'][ $id ] = $post;
	posts_changed();

	return $id;
}

function wp_update_post( $args, $error = false ) {
	$id = isset( $args['ID'] ) ? (int) $args['ID'] : 0;

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return 0;
	}

	if ( wpcpm_test_is_record( $id ) ) {
		++$GLOBALS['record_writes'];
	}

	foreach ( (array) $args as $key => $value ) {
		if ( 'ID' !== $key && property_exists( $GLOBALS['posts'][ $id ], $key ) ) {
			$GLOBALS['posts'][ $id ]->$key = stripslashes_deep( $value );
		}
	}

	posts_changed();

	return $id;
}

function wp_delete_post( $id, $force = false ) {
	unset( $GLOBALS['posts'][ (int) $id ] );
	posts_changed();

	return true;
}

/** The query, stood in: by type, by the statuses named, by meta equality; in post ID order. */
function get_posts( $args = array() ) {
	$type   = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
	$fields = isset( $args['fields'] ) ? (string) $args['fields'] : '';
	$status = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	$status = 'any' === $status ? array( 'publish', 'private', 'draft', 'pending', 'future', 'inherit' ) : array_intersect( (array) $status, wpcpm_test_registered_statuses() );
	$out    = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( ! in_array( $post->post_type, $type, true ) || ! in_array( $post->post_status, $status, true ) ) {
			continue;
		}

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( is_array( $clause ) && isset( $clause['key'] ) && get_post_meta( $id, $clause['key'], true ) !== $clause['value'] ) {
				continue 2;
			}
		}

		$out[] = 'ids' === $fields ? $id : $post;
	}

	return $out;
}

/** The transport: every request is recorded and answered from `$GLOBALS['airtable']`, the table named in the URL. */
function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['requests'][] = $url;
	$path                  = (string) parse_url( $url, PHP_URL_PATH );
	$table                 = basename( $path );
	$query                 = array();

	parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

	$wanted = array();

	if ( preg_match_all( "/'([^']*)'/", isset( $query['filterByFormula'] ) ? $query['filterByFormula'] : '', $found ) ) {
		foreach ( $found[1] as $value ) {
			$wanted[ strtolower( $value ) ] = true;
		}
	}

	$records = array();

	foreach ( isset( $GLOBALS['airtable'][ $table ] ) ? $GLOBALS['airtable'][ $table ] : array() as $record ) {
		if ( isset( $wanted[ strtolower( (string) $record['fields']['Email'] ) ] ) ) {
			$records[] = $record;
		}
	}

	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'records' => $records ) ),
	);
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? $response['response']['code'] : 0;
}

function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? $response['body'] : '';
}

function wp_remote_retrieve_header( $response, $name ) {
	return '';
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';

// Read once here, as a request reads them.
WPCPM_Tracks::live();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php';

// No sleeping and no waiting between requests: a clock that moves a second on every read.
WPCPM_Airtable::for_tests(
	static function () {
		$GLOBALS['clock'] += 1;

		return $GLOBALS['clock'];
	},
	static function ( $seconds ) {
		$GLOBALS['clock'] += $seconds;
	},
	static function () {
		return false;
	}
);

$fail  = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/* ---- the fixture ------------------------------------------------------------------------------------------------ */

const SCHOOL_1 = 'recSCH00000000001';
const SCHOOL_2 = 'recSCH00000000002';
const COHORT   = '2026-H2';

/**
 * An enrollment as the site stores it, put straight into the stand-in's tables.
 *
 * @param string $key      Enrollment key.
 * @param string $name     Name.
 * @param string $email    Address.
 * @param int    $account  The account.
 * @param string $school   Institutions record ID.
 * @param string $state    State.
 * @param string $status   The words the base used.
 * @param array  $answers  Column => answer.
 * @param array  $f3       Feedback form 3's answers, or an empty array for none.
 * @param string $post_status The post's status.
 * @return int The post ID.
 */
function enr( $key, $name, $email, $account, $school, $state, $status, array $answers, array $f3, $post_status = 'private' ) {
	$id           = ++$GLOBALS['next_id'];
	$post         = new WP_Post();
	$post->ID     = $id;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $post_status;
	$post->post_title  = $key;
	$post->post_author = (string) $account;

	$GLOBALS['posts'][ $id ] = $post;

	$meta = array(
		WPCPM_Enrollments::META_KEY         => $key,
		WPCPM_Enrollments::META_NAME        => $name,
		WPCPM_Enrollments::META_EMAIL       => $email,
		WPCPM_Enrollments::META_STATE       => $state,
		WPCPM_Enrollments::META_STATUS      => $status,
		WPCPM_Enrollments::META_INSTITUTION => $school,
		WPCPM_Enrollments::META_START       => '2026-09-07',
		WPCPM_Enrollments::META_ANSWERS     => $answers,
	);

	if ( array() !== $f3 ) {
		$meta[ WPCPM_Enrollments::META_FEEDBACK ] = array(
			'f3' => array(
				'answers' => $f3,
				'mentor'  => '',
				'time'    => 1760000000,
			),
		);
	}

	foreach ( $meta as $meta_key => $value ) {
		$GLOBALS['pmeta'][ $id ][ $meta_key ] = array( $value );
	}

	posts_changed();

	return $id;
}

/** Change one answer of an enrollment's Feedback form 3, as a student's save would. */
function set_f3_answer( $id, $column, $value ) {
	$feedback                                    = $GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_FEEDBACK ][0];
	$feedback['f3']['answers'][ $column ]        = $value;
	$GLOBALS['pmeta'][ $id ][ WPCPM_Enrollments::META_FEEDBACK ] = array( $feedback );
	posts_changed();
}

/** Write the roster options from the record, as the switch does. */
function write_rosters() {
	WPCPM_People_Views::write_rosters( WPCPM_People_Views::FOR_SWITCH );
}

$list_named = WPCPM_Semester_Report::LIST_NAMED;
$quote_anon = WPCPM_Semester_Report::QUOTE_ANONYMOUS;

$e1 = enr(
	'enrSITE0000000001',
	'Źdźbło Łąkowe',
	'zdzblo@example.org',
	51,
	SCHOOL_1,
	'enrolled',
	'In Sensei',
	array(
		'Personal Website URL'         => 'https://zdzblo.example.org',
		'Main Contribution Team'       => 'Polyglots, Core',
		'Closing post URL'             => 'https://zdzblo.example.org/closing',
		// An answer left blank is no cell.
		'Post Reflection: Halfway Check-In' => '',
		// Read from neither source: a value planted in each column the report never reads.
		'Contribution Project Summary' => 'PLANTED-PROJECT-SUMMARY',
		'Hours'                        => 'PLANTED-HOURS',
		'Grade'                        => 'PLANTED-GRADE',
	),
	array(
		WPCPM_Semester_Report::FIELD_LIST             => $list_named,
		WPCPM_Semester_Report::FIELD_QUOTE_PERMISSION => $quote_anon,
		WPCPM_Semester_Report::FIELD_QUOTE            => 'Mój pierwszy patch',
		'F3 - Rating: my mentor'                      => 'PLANTED-RATING',
	)
);
$e2 = enr(
	'enrSITE0000000002',
	'Pădure Înaltă',
	'padure@example.org',
	53,
	SCHOOL_1,
	'enrolled',
	'In Sensei',
	array(),
	array(
		WPCPM_Semester_Report::FIELD_LIST             => WPCPM_Semester_Report::ANSWER_NO,
		WPCPM_Semester_Report::FIELD_QUOTE_PERMISSION => '',
		WPCPM_Semester_Report::FIELD_QUOTE            => 'Nie publikować',
	)
);
$e3 = enr( 'enrSITE0000000003', 'الواحة الخضراء', 'alwaha@example.org', 54, SCHOOL_1, 'enrolled', 'In Sensei', array(), array() );
$e4 = enr(
	'enrSITE0000000004',
	'الواحة الخضراء',
	'alwaha@example.org',
	54,
	SCHOOL_2,
	'graduated',
	'Graduate',
	array(),
	array( WPCPM_Semester_Report::FIELD_LIST => $list_named )
);
$e5 = enr( 'enrSITE0000000005', '架空 花子', 'kakuu@example.org', 55, SCHOOL_1, 'enrolled', 'In Sensei', array(), array( WPCPM_Semester_Report::FIELD_LIST => $list_named ) );

// The list view is stored while she is still enrolled, then she is removed: a stored list view can be a step behind
// the record, and the record is what a report goes by. The rosters are written after, as the views write them.
WPCPM_People_Views::write_list();
$GLOBALS['posts'][ $e5 ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
write_rosters();

/** A walk over a stored snapshot: no key of a private kind, and no string that is an address. */
function walk_snapshot( $value, &$problems ) {
	foreach ( (array) $value as $key => $item ) {
		if ( in_array( $key, array( 'email', 'email_key', 'status', 'accessibility', 'hours', 'grade' ), true ) ) {
			$problems[] = 'key ' . $key;
		}

		if ( is_array( $item ) ) {
			walk_snapshot( $item, $problems );
		} elseif ( is_string( $item ) && is_email( $item ) ) {
			$problems[] = 'address ' . $item;
		}
	}
}

/** Everything the snapshot holds, as one string, for a check that a value is held nowhere in it. */
function snapshot_text( array $snapshot ) {
	return json_encode( $snapshot, JSON_UNESCAPED_UNICODE );
}

/** The record writes and requests since the last call, with the counters cleared. */
function wipe() {
	$GLOBALS['requests']      = array();
	$GLOBALS['transient_log'] = array();
	$GLOBALS['transients']    = array();
	$GLOBALS['option_reads']  = array();
	$GLOBALS['primed']        = array();
}

/** One report's snapshot, generated. */
function generated() {
	$id = WPCPM_Semester_Report::generate( SCHOOL_1, COHORT );

	return is_int( $id ) ? array( $id, WPCPM_Semester_Report::snapshot( get_post( $id ) ) ) : array( 0, array() );
}

/** A private static method, called. */
function call_private( $method, ...$args ) {
	$reflection = new ReflectionMethod( 'WPCPM_Semester_Report', $method );

	if ( PHP_VERSION_ID < 80100 ) {
		$reflection->setAccessible( true );
	}

	return $reflection->invokeArgs( null, $args );
}

/* ---- site mode: the report is read from the record -------------------------------------------------------------- */

$GLOBALS['people_on_site'] = true;
wipe();

list( $post_id, $snapshot ) = generated();

ck( 'site mode: generate() makes a report', $post_id > 0, true );

$display = array_column( $snapshot['students'], 'display' );

ck( 'site mode: the snapshot lists the student who answered yes, named', $display, array( 'Źdźbło Łąkowe' ) );

$first = isset( $snapshot['students'][0] ) ? $snapshot['students'][0] : array(
	'named'   => null,
	'website' => null,
	'links'   => array(),
);

ck( 'site mode: she is listed named', $first['named'], true );
ck( 'site mode: her website comes from her answers', $first['website'], 'https://zdzblo.example.org' );
ck(
	'site mode: her closing post is her one link',
	array_column( $first['links'], 'url' ),
	array( 'https://zdzblo.example.org/closing' )
);
$team_counts = array_column( $snapshot['teams'], 'count', 'team' );

ksort( $team_counts );

ck(
	'site mode: the teams are the two names of her team cell, one each',
	$team_counts,
	array(
		'Core'      => 1,
		'Polyglots' => 1,
	)
);
ck( 'site mode: one quote', array_column( $snapshot['quotes'], 'text' ), array( 'Mój pierwszy patch' ) );
ck( 'site mode: the quote is not named', isset( $snapshot['quotes'][0] ) ? $snapshot['quotes'][0]['named'] : null, false );
ck(
	'site mode: withheld holds the declined and the unanswered, and nobody ambiguous',
	array(
		$snapshot['withheld']['declined'],
		$snapshot['withheld']['no_answer'],
		$snapshot['withheld']['ambiguous'],
	),
	array( 1, 1, 0 )
);

$text = snapshot_text( $snapshot );

ck( 'site mode: nothing of the quote nobody released', false !== strpos( $text, 'Nie publikować' ), false );
ck( 'site mode: nothing of the removed student', false !== strpos( $text, '架空' ), false );
ck( 'site mode: nothing of the other school\'s enrollment (its student is not listed)', false !== strpos( $text, 'الواحة' ), false );
ck( 'site mode: no planted summary, hours, grade or rating', 1 === preg_match( '/PLANTED/', $text ), false );

$problems = array();
walk_snapshot( $snapshot, $problems );

ck( 'site mode: the walk finds no address and no private key in the snapshot', $problems, array() );
ck( 'site mode: no request was made', $GLOBALS['requests'], array() );
ck( 'site mode: no transient was read, written or deleted', $GLOBALS['transient_log'], array() );
ck( 'site mode: the report wrote nothing to the record', $GLOBALS['record_writes'], 0 );

/* ---- the rows the reader hands the shapers ---------------------------------------------------------------------- */

wipe();

ck( 'record_rows exists', method_exists( 'WPCPM_Semester_Report', 'record_rows' ), true );

if ( method_exists( 'WPCPM_Semester_Report', 'record_rows' ) ) {
	$emails = array( 'zdzblo@example.org', 'padure@example.org', 'alwaha@example.org', 'kakuu@example.org' );
	$rep    = call_private( 'record_rows', 'reports', SCHOOL_1, $emails );
	$primed = $GLOBALS['primed'];

	wipe();

	$fb = call_private( 'record_rows', 'feedback', SCHOOL_1, $emails );

	ck(
		'reports: every live enrollment of the addresses, in the list\'s order, the removed one passed over though the stored list holds it',
		array_column( $rep, 'id' ),
		array( 'enrSITE0000000001', 'enrSITE0000000002', 'enrSITE0000000003', 'enrSITE0000000004' )
	);
	ck(
		'feedback: only the enrollments that hold a Feedback form 3 answer',
		array_column( $fb, 'id' ),
		array( 'enrSITE0000000001', 'enrSITE0000000002', 'enrSITE0000000004' )
	);
	ck(
		'reports: a school is its link, and a student of another school links that school',
		array(
			$rep[0]['fields']['Educational institution'],
			$rep[3]['fields']['Educational institution'],
		),
		array( array( SCHOOL_1 ), array( SCHOOL_2 ) )
	);
	ck(
		'reports: the cells are the first student\'s name, address, school, website, team and closing post, nothing more',
		$rep[0]['fields'],
		array(
			'Name'                    => 'Źdźbło Łąkowe',
			'Email'                   => 'zdzblo@example.org',
			'Educational institution' => array( SCHOOL_1 ),
			'Main Contribution Team'  => 'Polyglots, Core',
			'Personal Website URL'    => 'https://zdzblo.example.org',
			'Closing post URL'        => 'https://zdzblo.example.org/closing',
		)
	);
	ck(
		'feedback: the cells are the three answers, with the name, address and school, nothing more',
		$fb[0]['fields'],
		array(
			'Name'                                   => 'Źdźbło Łąkowe',
			'Email'                                  => 'zdzblo@example.org',
			WPCPM_Semester_Report::FIELD_INSTITUTION => array( SCHOOL_1 ),
			WPCPM_Semester_Report::FIELD_LIST        => 'Yes, with my name',
			WPCPM_Semester_Report::FIELD_QUOTE_PERMISSION => 'Yes, without my name',
			WPCPM_Semester_Report::FIELD_QUOTE       => 'Mój pierwszy patch',
		)
	);
	ck(
		'feedback: an answer not given is no cell',
		array_keys( $fb[1]['fields'] ),
		array( 'Name', 'Email', WPCPM_Semester_Report::FIELD_INSTITUTION, WPCPM_Semester_Report::FIELD_LIST, WPCPM_Semester_Report::FIELD_QUOTE )
	);
	ck( 'one read: the enrollments of the list are primed once, with their meta', $primed, array( array( array( $e1, $e2, $e3, $e4, $e5 ), false, true ) ) );
	ck( 'one read: the feedback read primes once too', count( $GLOBALS['primed'] ), 1 );

	wipe();

	$one = call_private( 'record_rows', 'reports', SCHOOL_1, array( 'zdzblo@example.org' ) );

	ck( 'an address not asked about is not read', array_column( $one, 'id' ), array( 'enrSITE0000000001' ) );
	ck( 'an address not asked about is not primed either', $GLOBALS['primed'], array( array( array( $e1 ), false, true ) ) );
	ck( 'no address is no row', call_private( 'record_rows', 'reports', SCHOOL_1, array() ), array() );
}

/* ---- the columns -------------------------------------------------------------------------------------------------- */

$report_columns   = array(
	'Name',
	'Email',
	'Educational institution',
	'Main Contribution Team',
	'Personal Website URL',
	'Post Reflection: Building Your Personal Website',
	'Post Reflection: Choosing Your Team and Project',
	'Post Reflection: Your First Contribution',
	'Post Reflection: Halfway Check-In',
	'Closing post URL',
	'WP event participation URL',
);
$feedback_columns = array(
	'Name',
	'Email',
	WPCPM_Semester_Report::FIELD_INSTITUTION,
	WPCPM_Semester_Report::FIELD_LIST,
	WPCPM_Semester_Report::FIELD_QUOTE_PERMISSION,
	WPCPM_Semester_Report::FIELD_QUOTE,
);

$constants = ( new ReflectionClass( 'WPCPM_Semester_Report' ) )->getConstants();

ck( 'the report columns are one private constant, today\'s list', isset( $constants['REPORT_COLUMNS'] ) ? $constants['REPORT_COLUMNS'] : null, $report_columns );
ck( 'the feedback columns are one private constant, today\'s list', isset( $constants['FEEDBACK_COLUMNS'] ) ? $constants['FEEDBACK_COLUMNS'] : null, $feedback_columns );

$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php' );

ck( 'REPORT_COLUMNS is private', 1 === preg_match( '/private const REPORT_COLUMNS = array\(/', $source ), true );
ck( 'FEEDBACK_COLUMNS is private', 1 === preg_match( '/private const FEEDBACK_COLUMNS = array\(/', $source ), true );
ck( 'both Airtable reads and the record read the constants', substr_count( $source, 'self::REPORT_COLUMNS' ) >= 2 && substr_count( $source, 'self::FEEDBACK_COLUMNS' ) >= 2, true );

/* ---- a changed answer shows at once ------------------------------------------------------------------------------ */

$post = get_post( $post_id );

wipe();

$before = WPCPM_Semester_Report::consent_check( $post );

ck( 'consent: before the change she is listed', is_wp_error( $before ) ? array() : array_column( $before['students'], 'display' ), array( 'Źdźbło Łąkowe' ) );

set_f3_answer( $e1, WPCPM_Semester_Report::FIELD_LIST, 'No' );

$after = WPCPM_Semester_Report::consent_check( $post );

ck( 'consent: the next check drops her at once', is_wp_error( $after ) ? 'error' : $after['students'], array() );
ck( 'consent: her quote, released without her name, still stands', is_wp_error( $after ) ? 'error' : array_column( $after['quotes'], 'text' ), array( 'Mój pierwszy patch' ) );
ck( 'consent: no transient, no request', array( $GLOBALS['transient_log'], $GLOBALS['requests'] ), array( array(), array() ) );

set_f3_answer( $e1, WPCPM_Semester_Report::FIELD_LIST, $list_named );

/* ---- the students a consent request would be written to ---------------------------------------------------------- */

$e6 = enr(
	'enrSITE0000000006',
	'Student F',
	'ffolks@example.org',
	52,
	SCHOOL_1,
	'enrolled',
	'In Sensei',
	array(),
	array( WPCPM_Semester_Report::FIELD_QUOTE => 'A contribution I am proud of' )
);

// The views keep the list and the rosters current on every change; the suite does it by hand.
WPCPM_People_Views::write_list();
write_rosters();
wipe();

ck(
	'candidates: the student with a quote and neither permission answered, and nobody else',
	WPCPM_Semester_Report::consent_candidates( $post ),
	array( 52 )
);
ck( 'what is left: whom the site can ask, and how many wrote something the report may not quote yet, she and one who answered the other question alone', WPCPM_Semester_Report::consent_left( $post ), array( 'ask' => array( 52 ), 'silent' => 2 ) );
set_f3_answer( $e6, WPCPM_Semester_Report::FIELD_LIST, $list_named );
ck( 'once she answers the other question alone she is not asked again, and still has not said it may be quoted', WPCPM_Semester_Report::consent_left( $post ), array( 'ask' => array(), 'silent' => 2 ) );
set_f3_answer( $e6, WPCPM_Semester_Report::FIELD_LIST, '' );
wipe();
ck( 'and as she was, she can be asked', WPCPM_Semester_Report::consent_candidates( $post ), array( 52 ) );
ck( 'candidates: no request, no transient', array( $GLOBALS['requests'], $GLOBALS['transient_log'] ), array( array(), array() ) );

// She is not in the roster any more: a report of a school that has no such student asks nobody.
$GLOBALS['posts'][ $e6 ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
WPCPM_People_Views::write_list();
write_rosters();

/* ---- an address changed since the list view was stored ------------------------------------------------------------ */

$e7 = enr( 'enrSITE0000000007', 'Student G', 'old@example.org', 56, SCHOOL_1, 'enrolled', 'In Sensei', array(), array() );

WPCPM_People_Views::write_list();
$GLOBALS['pmeta'][ $e7 ][ WPCPM_Enrollments::META_EMAIL ] = array( 'new@example.org' );
posts_changed();

ck( 'a list a step behind: the record\'s own address decides', call_private( 'record_rows', 'reports', SCHOOL_1, array( 'old@example.org' ) ), array() );

$GLOBALS['posts'][ $e7 ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
posts_changed();
WPCPM_People_Views::write_list();
write_rosters();

/* ---- a padded address in the roster ----------------------------------------------------------------------------- */

$roster_option = WPCPM_Roster_Index::option_name( SCHOOL_1 );
$stored_roster = $GLOBALS['opts'][ $roster_option ];

foreach ( $stored_roster['rows'] as $record_id => $row ) {
	if ( 'enrSITE0000000001' === $record_id ) {
		$stored_roster['rows'][ $record_id ]['email_key'] = ' zdzblo@example.org ';
	}
}

$GLOBALS['opts'][ $roster_option ] = $stored_roster;
wipe();

list( , $padded ) = generated();

ck( 'a padded address in the roster finds the enrollment', array_column( $padded['students'], 'display' ), array( 'Źdźbło Łąkowe' ) );

write_rosters();

/* ---- the roster gone ---------------------------------------------------------------------------------------------- */

$kept_roster = $GLOBALS['opts'][ $roster_option ];

unset( $GLOBALS['opts'][ $roster_option ] );
wipe();

$gone = WPCPM_Semester_Report::consent_check( $post );

ck( 'site mode, no roster: the consent check says no index', is_wp_error( $gone ) ? $gone->get_error_code() : 'no error', 'wpcpm_report_no_index' );
ck(
	'site mode, no roster: the sentence ends with the new words',
	is_wp_error( $gone ) && 1 === preg_match( '/ Try again in a while\.$/', $gone->get_error_message() ),
	true
);
ck(
	'site mode, no roster: the old words are gone',
	is_wp_error( $gone ) && false !== strpos( $gone->get_error_message(), 'after the next sync' ),
	false
);

$GLOBALS['people_on_site'] = false;

$gone_off = WPCPM_Semester_Report::consent_check( $post );

ck( 'off, no roster: the consent check says no index', is_wp_error( $gone_off ) ? $gone_off->get_error_code() : 'no error', 'wpcpm_report_no_index' );
ck(
	'off, no roster: the sentence ends as it always did',
	is_wp_error( $gone_off ) && 1 === preg_match( '/ Try again after the next sync\.$/', $gone_off->get_error_message() ),
	true
);

$GLOBALS['opts'][ $roster_option ] = $kept_roster;

/* ---- off: as built ------------------------------------------------------------------------------------------------ */

$GLOBALS['airtable'] = array(
	'tblReports'  => array(
		array(
			'id'     => 'recREP0000000001',
			'fields' => array(
				'Name'                    => 'Źdźbło Łąkowe',
				'Email'                   => 'zdzblo@example.org',
				'Educational institution' => array( SCHOOL_1 ),
				'Personal Website URL'    => 'https://zdzblo.example.org',
			),
		),
	),
	'tblFeedback' => array(
		array(
			'id'     => 'recFEE0000000001',
			'fields' => array(
				'Name'                                   => 'Źdźbło Łąkowe',
				'Email'                                  => 'zdzblo@example.org',
				WPCPM_Semester_Report::FIELD_INSTITUTION => array( SCHOOL_1 ),
				WPCPM_Semester_Report::FIELD_LIST        => 'Yes, with my name',
			),
		),
	),
);

$writes_before = $GLOBALS['record_writes'];

wipe();

list( , $off ) = generated();

ck( 'off: the report reads Airtable, one request for each table (three addresses, one chunk)', count( $GLOBALS['requests'] ), 2 );
ck(
	'off: the requests are for the two tables',
	array_map( 'basename', array_map( static function ( $url ) {
		return (string) parse_url( $url, PHP_URL_PATH );
	}, $GLOBALS['requests'] ) ),
	array( 'tblReports', 'tblFeedback' )
);
ck(
	'off: the two reads are cached, two transients written',
	count( array_filter( $GLOBALS['transient_log'], static function ( $entry ) {
		return 'set' === $entry[0] && 0 === strpos( $entry[1], WPCPM_Semester_Report::CACHE_PREFIX );
	} ) ),
	2
);
ck( 'off: the list view is never read', in_array( WPCPM_People_Views::OPT_LIST, $GLOBALS['option_reads'], true ), false );
ck( 'off: the snapshot lists what Airtable said', array_column( $off['students'], 'display' ), array( 'Źdźbło Łąkowe' ) );
ck( 'off: the enrollments were not asked for their meta', $GLOBALS['primed'], array() );
ck( 'off: the report wrote nothing to the record', $GLOBALS['record_writes'], $writes_before );

// Frozen: the freeze's option stood in, and the setting off, the report is as it was.
$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array(
	'on'    => true,
	'until' => time() + 3600,
);

wipe();

list( , $frozen ) = generated();

ck( 'frozen, off: the same two requests', count( $GLOBALS['requests'] ), 2 );
ck( 'frozen, off: the same snapshot', array_column( $frozen['students'], 'display' ), array( 'Źdźbło Łąkowe' ) );
ck( 'frozen, off: the report wrote nothing to the record', $GLOBALS['record_writes'], $writes_before );

unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );

// And the same in site mode: the report is no writer of the record.
$GLOBALS['people_on_site'] = true;

wipe();
generated();
WPCPM_Semester_Report::consent_check( $post );
WPCPM_Semester_Report::consent_candidates( $post );

ck( 'site mode: generating and checking write nothing to the record', $GLOBALS['record_writes'], $writes_before );

/* ---- a decline is never outweighed (site mode) ----------------------------------------------------------------- */

$GLOBALS['people_on_site'] = true;

$dw_yes = array(
	WPCPM_Semester_Report::FIELD_LIST             => $list_named,
	WPCPM_Semester_Report::FIELD_QUOTE_PERMISSION => $quote_anon,
	WPCPM_Semester_Report::FIELD_QUOTE            => 'QUOTE-OF-DWA',
);
$dw1 = enr( 'enrSITE0000000011', 'Dwa Wiersze', 'dwa@example.org', 61, SCHOOL_1, 'enrolled', 'In Sensei', array(), $dw_yes );
$dw2 = enr( 'enrSITE0000000012', 'Dwa Wiersze', 'dwa@example.org', 61, '', 'enrolled', 'In Sensei', array(), array( WPCPM_Semester_Report::FIELD_LIST => WPCPM_Semester_Report::ANSWER_NO ) );

WPCPM_People_Views::write_list();
write_rosters();

foreach (
	array(
		'a blank school'                  => '',
		'a name for a school'             => 'Uniwersytet Gdanski',
		'another school\'s record ID'     => SCHOOL_2,
		'this school\'s record ID'        => SCHOOL_1,
	) as $what => $school
) {
	$GLOBALS['pmeta'][ $dw2 ][ WPCPM_Enrollments::META_INSTITUTION ] = array( $school );
	posts_changed();

	wipe();

	list( , $dw_snapshot ) = generated();

	ck( "a linked yes and a no on a row with $what: the student is not listed", in_array( 'Dwa Wiersze', array_column( $dw_snapshot['students'], 'display' ), true ), false );
	ck( "a linked yes and a no on a row with $what: no quote is printed", false !== strpos( snapshot_text( $dw_snapshot ), 'QUOTE-OF-DWA' ), false );

	$dw_check = WPCPM_Semester_Report::consent_check( get_post( generated()[0] ) );

	ck( "a linked yes and a no on a row with $what: the consent check withholds her too", is_wp_error( $dw_check ) ? 'error' : in_array( 'Dwa Wiersze', array_column( $dw_check['students'], 'display' ), true ), false );
}

// The same person with two rows that both say yes is still listed (one linked, one without a school).
$GLOBALS['pmeta'][ $dw2 ][ WPCPM_Enrollments::META_INSTITUTION ] = array( '' );
set_f3_answer( $dw2, WPCPM_Semester_Report::FIELD_LIST, $list_named );
wipe();
list( , $dw_snapshot ) = generated();

ck( 'two yes rows, one linked and one without a school: the student is listed', in_array( 'Dwa Wiersze', array_column( $dw_snapshot['students'], 'display' ), true ), true );

// The setting off is as it was: this reader is the site branch only.
foreach ( array( $dw1, $dw2 ) as $gone ) {
	$GLOBALS['posts'][ $gone ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
}

posts_changed();
WPCPM_People_Views::write_list();
write_rosters();

/* ---- three guards ----------------------------------------------------------------------------------------------- */

// An f3 entry whose answers is a string is skipped, with no crash.
$gs = enr( 'enrSITE0000000021', 'Strunowy Odpowiedź', 'strunowy@example.org', 62, SCHOOL_1, 'enrolled', 'In Sensei', array(), array() );

$GLOBALS['pmeta'][ $gs ][ WPCPM_Enrollments::META_FEEDBACK ] = array( array( 'f3' => array( 'answers' => 'oops' ) ) );
posts_changed();
WPCPM_People_Views::write_list();
write_rosters();

ck( 'an f3 entry whose answers is a string gives no feedback row', call_private( 'record_rows', 'feedback', SCHOOL_1, array( 'strunowy@example.org' ) ), array() );

list( $gs_id, $gs_snapshot ) = generated();

ck( 'an f3 entry whose answers is a string: the report still generates, the student withheld as unanswered', array( $gs_id > 0, in_array( 'Strunowy Odpowiedź', array_column( $gs_snapshot['students'], 'display' ), true ) ), array( true, false ) );

// An answers key "Email" or "Name" never overrides the record's own cell.
$gk = enr(
	'enrSITE0000000022',
	'Prawdziwe Imię',
	'prawdziwy@example.org',
	63,
	SCHOOL_1,
	'enrolled',
	'In Sensei',
	array(
		'Email'                => 'impostor@example.org',
		'Name'                 => 'Impostor',
		'Personal Website URL' => 'https://prawdziwy.example.org',
	),
	array(
		'Email'                           => 'impostor@example.org',
		'Name'                            => 'Impostor',
		WPCPM_Semester_Report::FIELD_LIST => $list_named,
	)
);

WPCPM_People_Views::write_list();
write_rosters();

$gk_reports  = call_private( 'record_rows', 'reports', SCHOOL_1, array( 'prawdziwy@example.org' ) );
$gk_feedback = call_private( 'record_rows', 'feedback', SCHOOL_1, array( 'prawdziwy@example.org' ) );

ck(
	'an answers key Email or Name never overrides the report cells',
	array( isset( $gk_reports[0] ) ? $gk_reports[0]['fields']['Email'] : null, isset( $gk_reports[0] ) ? $gk_reports[0]['fields']['Name'] : null ),
	array( 'prawdziwy@example.org', 'Prawdziwe Imię' )
);
ck(
	'an answers key Email or Name never overrides the feedback cells',
	array( isset( $gk_feedback[0] ) ? $gk_feedback[0]['fields']['Email'] : null, isset( $gk_feedback[0] ) ? $gk_feedback[0]['fields']['Name'] : null ),
	array( 'prawdziwy@example.org', 'Prawdziwe Imię' )
);

// An upper-case address in the stored list, in the wanted list or in the enrollment still matches.
$list = $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ];

foreach ( $list['enrollments'] as $index => $row ) {
	if ( isset( $row['email'] ) && 'prawdziwy@example.org' === $row['email'] ) {
		$list['enrollments'][ $index ]['email'] = 'PRAWDZIWY@Example.ORG';
	}
}

$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $list;

ck( 'an upper-case address in the stored list matches the wanted address', array_column( call_private( 'record_rows', 'reports', SCHOOL_1, array( 'prawdziwy@example.org' ) ), 'id' ), array( 'enrSITE0000000022' ) );

WPCPM_People_Views::write_list();

ck( 'an upper-case wanted address matches the stored list', array_column( call_private( 'record_rows', 'reports', SCHOOL_1, array( 'PRAWDZIWY@EXAMPLE.ORG' ) ), 'id' ), array( 'enrSITE0000000022' ) );

$GLOBALS['pmeta'][ $gk ][ WPCPM_Enrollments::META_EMAIL ] = array( 'Prawdziwy@Example.org' );
posts_changed();

ck( 'an upper-case address on the enrollment itself matches the wanted address', array_column( call_private( 'record_rows', 'reports', SCHOOL_1, array( 'prawdziwy@example.org' ) ), 'id' ), array( 'enrSITE0000000022' ) );

echo "\n" . ( $total - $fail ) . '/' . $total . " checks passed\n";

exit( $fail > 0 ? 1 : 0 );
