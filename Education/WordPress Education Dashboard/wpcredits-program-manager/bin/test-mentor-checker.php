<?php
/**
 * The Mentor Status Checker's daily schedule and the Slack message it sends after a promotion.
 *
 * The owner's request of 7 October 2026: run the check every day instead of every week, let it
 * promote on its own, and after every promotion tell the program's administrators on Slack who was
 * moved to Active, with each mentor's WordPress.org profile and Slack name, so one of them adds the
 * mentors to the mentors' channel. One message per action - a run, a press for the people selected -
 * and a message Slack refused is kept and goes out with the next one.
 *
 * WordPress, Airtable, the profile reader and Slack are stood in: the options table is an ordered
 * array that `$wpdb` can list by prefix, Airtable is a table of records by ID, a profile check
 * answers from a table of usernames, and Slack is a table of answers with every request it was sent
 * kept, so a check can see what was posted, how often, and where. Two hooks let a check act as
 * another request would in the middle of a send: while a profile is read, and while Slack is asked.
 *
 * Since 1.122.33 the check reads the site's selected mentor applications first and Airtable's mentors after them
 * until Stop checking mentors in Airtable is ticked (the sections from "The site's applications" on): the
 * record of applications and the activation step are stood in, each call kept, so a check can see who was made
 * a mentor, by whom, and what the checker noted on an application.
 *
 * Run from the plugin root:  php bin/test-mentor-checker.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_Post {
	public $ID        = 0;
	public $post_type = 'wpcpm_ment_app';
	public function __construct( $id = 0 ) { $this->ID = (int) $id; }
}

class WP_User {
	public $ID;
	public $display_name;
	public function __construct( $id = 0, $name = '' ) { $this->ID = $id; $this->display_name = $name; }
	public function exists() { return $this->ID > 0; }
}

// Translation, with a locale that can differ from the site's: a request in a manager's own Spanish
// translates every string, and `switch_to_locale()` moves to another and back, as core's does. Core
// answers false, and switches nothing, when asked for the locale already in use.
$GLOBALS['site_locale'] = 'en_US';
$GLOBALS['locale']      = 'en_US';
$GLOBALS['locales']     = array();
function __( $s, $d = null ) { return 'es_ES' === $GLOBALS['locale'] ? '[es] ' . $s : $s; }
function _n( $a, $b, $n, $d = null ) { return __( 1 === (int) $n ? $a : $b ); }
function get_locale() { return $GLOBALS['site_locale']; }
function switch_to_locale( $locale ) {
	if ( $locale === $GLOBALS['locale'] ) {
		return false;
	}
	$GLOBALS['locales'][] = $GLOBALS['locale'];
	$GLOBALS['locale']    = $locale;
	return true;
}
function restore_previous_locale() {
	$GLOBALS['locale'] = array_pop( $GLOBALS['locales'] );
	return $GLOBALS['locale'];
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function number_format_i18n( $n, $d = 0 ) { return (string) $n; }
function human_time_diff( $from, $to = 0 ) { return '5 mins'; }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, (array) $args ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_password( $n = 12, $s = true, $e = false ) { return 'tok' . ( ++$GLOBALS['runs'] ); }
$GLOBALS['actions'] = array();
function add_action( $hook, $callback = null, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $hook ][] = $callback; return true; }
// Every action fired is kept by its name, so a check can say a run fired none.
$GLOBALS['fired'] = array();
function do_action( $tag, ...$args ) { $GLOBALS['fired'][] = $tag; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $v ) { return $v; }
// The tool hands each row back drawn, so its drawing's escaping is stood in as core's.
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( __( $s ) ); }
function esc_html_e( $s, $d = null ) { echo esc_html( __( $s ) ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function wp_date( $format, $ts = null ) { return gmdate( $format, (int) $ts ); }

// Core's list sentence: "A", "A and B", "A, B, and C".
function wp_sprintf( $pattern, ...$args ) {
	if ( '%l' !== $pattern ) {
		return vsprintf( $pattern, $args );
	}
	$items = array_values( (array) $args[0] );
	if ( count( $items ) < 3 ) {
		return implode( ' and ', $items );
	}
	$last = array_pop( $items );
	return implode( ', ', $items ) . ', and ' . $last;
}

// The options table, in the order rows were added. `add_option()` refuses a name it finds, as core's
// does after its own read; core's then upserts, so two requests can both take a name in the same
// instant, which the lock's docblock owns up to.
$GLOBALS['opts'] = array();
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
function update_option( $k, $v, $a = null ) { unset( $GLOBALS['copies'][ $k ] ); $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $dep = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	unset( $GLOBALS['copies'][ $k ] );
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['copies'][ $k ], $GLOBALS['opts'][ $k ] ); return true; }
/** The request's copy of an option dropped, so the next read comes from the table. */
function wp_cache_delete( $k, $group = '' ) { if ( 'options' === $group ) { unset( $GLOBALS['copies'][ $k ] ); } return true; }

/**
 * `$wpdb`, for the two questions asked of it: the options under a prefix, oldest first, each row as
 * MySQL hands it back - the name, and the value serialized, every question kept with its argument;
 * and one option's row by its name, through `get_var()`, as `WPCPM_People_Freeze::holds_fresh()` reads
 * the freeze's: the value as the column holds it, or null, each read kept as sent (`$statements`). A
 * read planted to fail (`$GLOBALS['wpdb_fail_read']`, the option's name) answers null with the reason
 * left in `last_error`, as a lock wait does.
 */
class Options_Table {
	public $options    = 'wp_options';
	public $asked      = array();
	public $statements = array();
	public $last_error = '';

	public function get_var( $prepared ) {
		list( $query, $args ) = $prepared;
		$sql                  = str_replace( '%s', "'" . addslashes( (string) $args[0] ) . "'", $query );
		$this->statements[]   = $sql;
		$this->last_error     = '';

		if ( "SELECT option_value FROM wp_options WHERE option_name = %s" !== $query ) {
			$this->last_error = 'not modeled';
			return null;
		}

		if ( isset( $GLOBALS['wpdb_fail_read'] ) && $GLOBALS['wpdb_fail_read'] === $args[0] ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';
			return null;
		}

		if ( ! array_key_exists( $args[0], $GLOBALS['opts'] ) ) {
			return null;
		}

		$value = $GLOBALS['opts'][ $args[0] ];

		return is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value;
	}

	/** The lock's statements, run on the same options by the lock's own stand-in. */
	public function query( $prepared ) {
		$lock = new WPCPM_Test_Options_Wpdb();

		return $lock->query( $lock->prepare( $prepared[0], ...$prepared[1] ) );
	}

	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }

	public function prepare( $query, ...$args ) { return array( $query, $args ); }

	public function get_results( $prepared, $output = 'OBJECT' ) {
		list( $query, $args ) = $prepared;
		$this->asked[]        = array( $query, $args );
		$prefix               = stripcslashes( substr( $args[0], 0, -1 ) );
		$rows                 = array();

		foreach ( $GLOBALS['opts'] as $name => $value ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				$rows[] = array( 'option_name' => $name, 'option_value' => is_array( $value ) ? serialize( $value ) : (string) $value );
			}
		}

		return $rows;
	}
}
// Core's: a serialized string comes back as what was stored, anything else as it is.
function maybe_unserialize( $data ) {
	if ( is_string( $data ) && preg_match( '/^(a|s|i|b|d|O|N):/', $data ) ) {
		$value = @unserialize( $data );
		return false === $value && 'b:0;' !== $data ? $data : $value;
	}
	return $data;
}
$GLOBALS['wpdb'] = new Options_Table();
require_once __DIR__ . '/stubs/options-lock-wpdb.php';

$GLOBALS['transients'] = array();
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }

// Cron, as the array core keeps: hook => (timestamp, schedule).
$GLOBALS['cron'] = array();
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ]['timestamp'] : false; }
function wp_get_scheduled_event( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? (object) array_merge( array( 'hook' => $hook ), $GLOBALS['cron'][ $hook ] ) : false; }
function wp_schedule_event( $ts, $recurrence, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'timestamp' => $ts, 'schedule' => $recurrence ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); return 1; }
function wp_schedule_single_event( $ts, $hook ) { $GLOBALS['cron'][ $hook ] = array( 'timestamp' => $ts, 'schedule' => false ); $GLOBALS['singles'][] = $hook; return true; }
$GLOBALS['singles'] = array();
$GLOBALS['doing_cron'] = false;
function wp_doing_cron() { return $GLOBALS['doing_cron']; }

$GLOBALS['user'] = new WP_User( 7, 'Ada Admin' );
function wp_get_current_user() { return $GLOBALS['user']; }
function get_current_user_id() { return $GLOBALS['user']->ID; }
function current_user_can( $cap ) { return true; }
function check_ajax_referer( $a = -1, $q = false, $stop = true ) { return 1; }
$_SERVER['REQUEST_METHOD'] = 'POST'; // As the page's script asks.

// Slack, as a table of answers: the next answers in order, then "ok". Every request is kept with its
// address and body; an answer of null is a network failure, the shape `wp_remote_post()` gives when
// nothing answers.
$GLOBALS['slack_answers'] = array();
$GLOBALS['posted']        = array();
$GLOBALS['during_post']   = null;
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['posted'][] = array( 'url' => $url, 'args' => $args, 'payload' => json_decode( $args['body'], true ) );
	if ( is_callable( $GLOBALS['during_post'] ) ) {
		call_user_func( $GLOBALS['during_post'] );
	}
	$answer = array() === $GLOBALS['slack_answers'] ? 'ok' : array_shift( $GLOBALS['slack_answers'] );
	if ( null === $answer ) {
		return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' );
	}
	return is_array( $answer ) ? $answer : array( 'response' => array( 'code' => 200 ), 'body' => $answer );
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? $r['body'] : ''; }

// An AJAX answer ends the request; here it ends the call, with what would have been sent.
class Json_Sent extends Exception {
	public $ok;
	public $data;
	public function __construct( $ok, $data ) { parent::__construct( 'json' ); $this->ok = $ok; $this->data = $data; }
}
function wp_send_json_success( $data = null ) { throw new Json_Sent( true, $data ); }
function wp_send_json_error( $data = null, $code = null ) { throw new Json_Sent( false, $data ); }

// Made up, and put together here rather than written out: GitHub's push protection reads any literal
// in the shape of a Slack webhook as a leaked secret and refuses the public mirror's push.
define( 'WEBHOOK', 'https://hooks.slack.com/services/' . 'T00000000/B00000000/' . str_repeat( 'x', 24 ) );

/**
 * The plugin's settings, as the checker reads them: the defaults that matter here and whatever a
 * check sets.
 */
class WPCPM_Settings {
	public static $values    = array();
	public static $connected = true;

	public static function get() {
		return array_merge(
			array(
				'api_token'                 => 'patTEST',
				'base_id'                   => 'appTEST0000000000',
				'mentors_table'             => 'tblMENTORS0000000',
				'checker_source_status'     => 'Vetted - positive',
				'checker_target_status'     => 'Active',
				'checker_course_slug'       => 'wordpress-credits-mentors-course',
				'checker_course_title'      => "WordPress Credits Mentor's Course",
				'checker_completion_phrase' => 'Completed the course',
				'checker_timeline_filter'   => 'meta',
				'checker_max_pages'         => 15,
				'checker_batch_size'        => 1,
				'checker_request_delay'     => 0,
				'checker_cache_ttl'         => 0,
				'checker_cron_enabled'      => true,
				'checker_cron_promotes'     => true,
				'checker_skip_airtable'     => false,
				'checker_slack_webhook'     => WEBHOOK,
				'checker_slack_channel'     => '#mentors',
			),
			self::$values
		);
	}

	public static function is_connected() { return self::$connected; }

	public static function get_value( $key, $fallback = null ) {
		$all = self::get();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}
}

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage';
}

class WPCPM_Mentors_Sync {
	public static function fields() {
		return array( 'mentor_name' => 'Full Name', 'mentor_profile' => 'WordPress profile', 'mentor_status' => 'Status' );
	}
}

/**
 * The Mentors table: records by ID, each write applied, and a switch that makes the next writes fail.
 * Every request is kept in `$requests`, in order, so a check can say none was made.
 */
class WPCPM_Airtable {
	public static $records    = array();
	public static $fail_write = false;
	public static $fail_read  = false;
	public static $requests   = array();

	public function __construct( $settings = array() ) {}

	public static function mentor( $id, $name, $profile, $status = 'Vetted - positive' ) {
		self::$records[ $id ] = array(
			'id'     => $id,
			'fields' => array( 'Full Name' => $name, 'WordPress profile' => $profile, 'Status' => $status ),
		);
	}

	public function fetch_all( $table, $args = array() ) {
		self::$requests[] = array( 'fetch_all', $table );

		if ( self::$fail_read ) {
			return new WP_Error( 'airtable', 'Airtable is out of reach.' );
		}

		return array_values(
			array_filter(
				self::$records,
				function ( $r ) {
					return 'Vetted - positive' === $r['fields']['Status'];
				}
			)
		);
	}

	public function formula_in( $field, $values ) { return ''; }

	public function get_record( $table, $id ) {
		self::$requests[] = array( 'get_record', $id );

		return isset( self::$records[ $id ] ) ? self::$records[ $id ] : new WP_Error( 'not_found', 'Record not found.' );
	}

	public function update_records( $table, $rows ) {
		self::$requests[] = array( 'update_records', array_column( $rows, 'id' ) );

		if ( self::$fail_write ) {
			return new WP_Error( 'airtable', 'Airtable refused the write.' );
		}
		foreach ( $rows as $row ) {
			self::$records[ $row['id'] ]['fields'] = array_merge( self::$records[ $row['id'] ]['fields'], $row['fields'] );
		}
		return $rows;
	}

	public static function flatten( $v ) { return is_array( $v ) ? implode( ', ', $v ) : (string) $v; }

	public static function is_record_id( $id ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $id ); }
}

/**
 * The profile reader: the usernames that completed the course, and the username a profile field
 * reduces to (the last segment of the address).
 */
class WPCPM_Mentor_Checker_Profile {
	const KEPT_COMPLETED = 'completed';
	public static $completed  = array();
	public static $cache_used = null;

	/** What happens on the site while one profile is read, called with the username; and the profiles WordPress.org does not answer for. */
	public static $during = null;
	public static $silent = array();

	/** What else the real reader answers with, by username: an answer kept from before, or a page that failed part way. */
	public static $given = array();

	public function __construct( $settings = array() ) {}

	public static function normalize_username( $profile ) {
		$parts = array_values( array_filter( explode( '/', trim( (string) $profile ) ) ) );
		return empty( $parts ) ? '' : strtolower( ltrim( end( $parts ), '@' ) );
	}

	public function check( $profile, $use_cache = true ) {
		self::$cache_used = $use_cache;

		$username  = self::normalize_username( $profile );
		$completed = in_array( $username, self::$completed, true );

		if ( is_callable( self::$during ) ) {
			call_user_func( self::$during, $username );
		}

		if ( in_array( $username, self::$silent, true ) ) {
			return array( 'username' => $username, 'completed' => false, 'state' => 'error', 'message' => 'WordPress.org returned HTTP 503.', 'timestamp' => 0, 'pages' => 0, 'cached' => false );
		}

		return ( self::$given[ $username ] ?? array() ) + array(
			'username'  => $username,
			'completed' => $completed,
			'state'     => $completed ? 'completed' : 'not_completed',
			'message'   => '',
			'timestamp' => 0,
			'pages'     => 1,
			'cached'    => false,
		);
	}

	public static function flush_cache() {}
}

/**
 * The public profile reader, for the Slack name: a table of names by username, every lookup kept,
 * and a hook for what another request does while one is read.
 */
class WPCPM_WPorg_Profile {
	public static $slack   = array();
	public static $looked  = array();
	public static $reading = null;

	public static function get( $username, $use_cache = true ) {
		self::$looked[] = $username;
		if ( is_callable( self::$reading ) ) {
			call_user_func( self::$reading );
		}
		return array_key_exists( $username, self::$slack ) ? array( 'username' => $username, 'slack' => self::$slack[ $username ] ) : null;
	}
}

/**
 * The applications the site holds, as the checker reads them: `$selected` maps an application's ID to
 * its `name`, `handle` and `selected_at`, and every ID in it is in the selected state; any other ID is in the
 * state `$left` gives it, and active without one. `note_check()` keeps what the checker noted, as `array( ID, state )`.
 */
class WPCPM_Mentor_Application {
	const POST_TYPE      = 'wpcpm_ment_app';
	const STATE_SELECTED = 'selected';
	const STATE_ACTIVE   = 'active';
	const EVENT_SELECTED = 'selected';

	public static $selected = array();
	public static $checked  = array();
	public static $left     = array();

	public static function applications( array $states, $limit = 0 ) {
		return array_map(
			function ( $id ) {
				return new WP_Post( $id );
			},
			array_keys( self::$selected )
		);
	}

	public static function application( $post_id ) { return new WP_Post( $post_id ); }

	/** As `applications()`, less those the import brought while the setting is off, which the real query passes over. */
	public static function listed( array $states, $limit = 0 ) {
		return array_values(
			array_filter(
				self::applications( $states, $limit ),
				function ( $post ) {
					return ! WPCPM_People_Move::is_dormant( $post->ID );
				}
			)
		);
	}

	public static function state_of( WP_Post $post ) { return isset( self::$selected[ $post->ID ] ) ? self::STATE_SELECTED : ( self::$left[ $post->ID ] ?? self::STATE_ACTIVE ); }

	public static function last_at( $post_id, $event = '' ) { return isset( self::$selected[ $post_id ] ) ? self::$selected[ $post_id ]['selected_at'] : 0; }

	public static function name_of( WP_Post $post ) { return self::$selected[ $post->ID ]['name']; }

	public static function handle_of( WP_Post $post ) { return self::$selected[ $post->ID ]['handle']; }

	public static function profile_url( $handle ) {
		$handle = trim( (string) $handle );

		return '' === $handle ? '' : 'https://profiles.wordpress.org/' . rawurlencode( $handle ) . '/';
	}

	public static function note_check( $post_id, $state, $message ) { self::$checked[] = array( (int) $post_id, $state ); }

	/** Each closing of the applications that are due: how many looks were noted before it, and whether a check still ran. */
	public static $closings = array();
	public static function lapse( $now = 0 ) { self::$closings[] = array( count( self::$checked ), WPCPM_Mentor_Checker_Runner::running() > 0 ); return 0; }
}

/**
 * The activation step: every call kept as `array( ID, actor )`, the answer a check sets, and the switch.
 * `$during` is what another request does while one activation runs, before it answers.
 */
class WPCPM_Mentor_Activation {
	public static $calls   = array();
	public static $answer  = array( 'outcome' => 'activated', 'user_id' => 9, 'airtable' => 'created', 'message' => '' );
	public static $enabled = true;
	public static $during  = null;

	/** Whether it asks the freeze first, as the plugin's own does: frozen, it does nothing and answers `frozen`. */
	public static $asks_freeze = false;

	public static function activate( $post_id, $actor = 0, $note = '' ) {
		if ( self::$asks_freeze && WPCPM_People_Freeze::holds() ) {
			return array( 'outcome' => 'frozen', 'user_id' => 0, 'airtable' => '', 'message' => WPCPM_People_Freeze::card_line() );
		}

		self::$calls[] = array( (int) $post_id, (int) $actor );

		if ( is_callable( self::$during ) ) {
			call_user_func( self::$during );
		}

		return self::$answer;
	}

	public static function enabled() { return self::$enabled; }
}

class WPCPM_Request {
	public static function key( $k ) { return ''; }
}

$GLOBALS['runs'] = 0;

require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-runner.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-press.php';
// The mode, the freeze and the site's sentence, the plugin's own: the setting is read from the stand-in's
// settings, the freeze from its option, and the site-mode sentence from its one home in the students sync.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
// The import's own key; the post meta it is kept in is stood in, a row of `$GLOBALS['pmeta']` for each post.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		return new WP_Post( $id );
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : '';
	}
}

$total = 0;
$fail  = 0;

function ck( $label, $actual, $expected ) {
	global $total, $fail;
	++$total;

	if ( $actual === $expected ) {
		echo "ok   $label\n";

		return;
	}

	++$fail;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

/**
 * A clean slate: no records, no requests, nothing waiting, Slack answering "ok", the site's locale.
 */
/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

function reset_world() {
	freeze_new_request();
	$GLOBALS['opts']          = array();
	$GLOBALS['transients']    = array();
	$GLOBALS['cron']          = array();
	$GLOBALS['singles']       = array();
	$GLOBALS['actions']       = array();
	$GLOBALS['fired']         = array();
	$GLOBALS['wpdb']->asked   = array();
	$GLOBALS['posted']        = array();
	$GLOBALS['slack_answers'] = array();
	$GLOBALS['during_post']   = null;
	$GLOBALS['doing_cron']    = false;
	$GLOBALS['locale']        = 'en_US';
	$GLOBALS['locales']       = array();
	$GLOBALS['user']          = new WP_User( 7, 'Ada Admin' );
	$_POST                    = array();

	WPCPM_Settings::$values                   = array();
	WPCPM_Settings::$connected                = true;
	WPCPM_Airtable::$records                  = array();
	WPCPM_Airtable::$fail_write               = false;
	WPCPM_Airtable::$fail_read                = false;
	WPCPM_Airtable::$requests                 = array();
	WPCPM_Mentor_Checker_Profile::$completed  = array();
	WPCPM_Mentor_Checker_Profile::$cache_used = null;
	WPCPM_Mentor_Checker_Profile::$during     = null;
	WPCPM_Mentor_Checker_Profile::$silent     = array();
	WPCPM_Mentor_Checker_Profile::$given      = array();
	WPCPM_Mentor_Application::$left           = array();
	WPCPM_Mentor_Application::$selected       = array();
	WPCPM_Mentor_Application::$checked        = array();
	WPCPM_Mentor_Application::$closings       = array();
	WPCPM_Mentor_Activation::$calls           = array();
	WPCPM_Mentor_Activation::$answer          = array( 'outcome' => 'activated', 'user_id' => 9, 'airtable' => 'created', 'message' => '' );
	WPCPM_Mentor_Activation::$enabled         = true;
	WPCPM_Mentor_Activation::$during          = null;
	WPCPM_Mentor_Activation::$asks_freeze     = false;
	WPCPM_WPorg_Profile::$slack               = array();
	WPCPM_WPorg_Profile::$looked              = array();
	WPCPM_WPorg_Profile::$reading             = null;
}

/**
 * Record a promotion as the runner does, for a mentor known by a short name.
 *
 * @param string $who One of the mentors below.
 */
function promoted( $who ) {
	$mentors = array(
		'one'   => array( 'id' => 'recMENTOR00000001', 'name' => 'Mentor One', 'profile' => 'https://profiles.wordpress.org/mentor-one/' ),
		'two'   => array( 'id' => 'recMENTOR00000002', 'name' => 'Mentor Two', 'profile' => 'mentor-two' ),
		'three' => array( 'id' => 'recMENTOR00000003', 'name' => 'Mentor Three', 'profile' => 'mentor-three' ),
	);

	WPCPM_Mentor_Checker_Slack::record( $mentors[ $who ] );
}

/**
 * The record IDs waiting, oldest first.
 *
 * @return string[]
 */
function waiting() {
	return array_column( WPCPM_Mentor_Checker_Slack::waiting(), 'record_id' );
}

/**
 * Whom a check would read: one is started and left there, and some minutes pass, so nobody holds its lock any more.
 *
 * @return array|WP_Error What `start()` answers.
 */
function queued() {
	$start = ( new WPCPM_Mentor_Checker_Runner() )->start( false );

	unset( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] );

	return $start;
}

/**
 * Run an AJAX handler of the tool and hand back what it would have answered.
 *
 * @param string $method The handler.
 * @return Json_Sent
 */
function ajax( $method ) {
	$tool = new WPCPM_Mentor_Checker();

	try {
		$tool->$method();
	} catch ( Json_Sent $sent ) {
		return $sent;
	}

	return new Json_Sent( null, 'no answer' );
}

/**
 * A press that makes mentors, as `WPCPM_Mentor_Checker::make()` answers the page's button.
 *
 * @param string[]|null $ids The rows' keys; null for everyone the last run left ready, as the page offers them.
 * @return array `rows`, `left` and `why`.
 */
function press( $ids = null ) {
	if ( null === $ids ) {
		$run = WPCPM_Mentor_Checker::shown_run();
		$ids = array();

		foreach ( isset( $run['rows'] ) ? $run['rows'] : array() as $row ) {
			if ( isset( $row['action'] ) && 'eligible' === $row['action'] && ! WPCPM_Mentor_Checker_Runner::waits_for_switch( $row ) ) {
				$ids[] = $row['record_id'];
			}
		}
	}

	return WPCPM_Mentor_Checker::make( $ids );
}

/**
 * The text of each message posted to Slack, in order.
 *
 * @return string[]
 */
function texts() {
	return array_map(
		function ( $p ) {
			return $p['payload']['text'];
		},
		$GLOBALS['posted']
	);
}

/**
 * A message's last line.
 *
 * @param string $text The message.
 * @return string
 */
function last_line( $text ) {
	return substr( $text, strrpos( $text, "\n" ) + 1 );
}

$one = array( 'record_id' => 'recMENTOR00000001', 'name' => 'Mentor One', 'username' => 'mentor-one', 'via' => 'cron', 'by' => '', 'slack' => 'mentor.one' );
$two = array( 'record_id' => 'recMENTOR00000002', 'name' => 'Mentor Two', 'username' => 'mentor-two', 'via' => 'user', 'by' => 'Ada Admin', 'slack' => '' );

echo "=== The message ===\n";

reset_world();

ck( 'one mentor: the channel is called, the count is singular, the profile is a link and the Slack name follows as code',
    WPCPM_Mentor_Checker_Slack::message( array( $one ) ),
    "<!channel> 1 mentor was moved to Active. Please add them to #mentors:\n"
    . "• Mentor One - <https://profiles.wordpress.org/mentor-one/|@mentor-one> - Slack: `mentor.one`\n"
    . 'Promoted by the daily check.' );

ck( 'three mentors: plural, one line each, a mentor whose profile lists no Slack name has none, and each who is named once',
    WPCPM_Mentor_Checker_Slack::message( array( $one, $two, array_merge( $one, array( 'record_id' => 'recX', 'name' => 'Mentor Six', 'username' => 'mentor-six', 'slack' => '' ) ) ) ),
    "<!channel> 3 mentors were moved to Active. Please add them to #mentors:\n"
    . "• Mentor One - <https://profiles.wordpress.org/mentor-one/|@mentor-one> - Slack: `mentor.one`\n"
    . "• Mentor Two - <https://profiles.wordpress.org/mentor-two/|@mentor-two>\n"
    . "• Mentor Six - <https://profiles.wordpress.org/mentor-six/|@mentor-six>\n"
    . 'Promoted by the daily check and Ada Admin.' );

ck( 'what Slack would read as markup is escaped: a name or Slack name with <, > or & arrives as typed',
    WPCPM_Mentor_Checker_Slack::message( array( array_merge( $one, array( 'name' => 'Tom <b> & Jerry', 'slack' => 'tom>jerry' ) ) ) ),
    "<!channel> 1 mentor was moved to Active. Please add them to #mentors:\n"
    . "• Tom &lt;b&gt; &amp; Jerry - <https://profiles.wordpress.org/mentor-one/|@mentor-one> - Slack: `tom&gt;jerry`\n"
    . 'Promoted by the daily check.' );

ck( 'a name or Slack name over several lines is one line, so it cannot draw a bullet of its own; a backtick cannot end the Slack name\'s code early',
    explode( "\n", WPCPM_Mentor_Checker_Slack::message( array( array_merge( $one, array( 'name' => "Mentor\n• Someone Else  -  no WordPress.org profile", 'slack' => "evil`\nhttps://evil.test" ) ) ) ) )[1],
    '• Mentor • Someone Else - no WordPress.org profile - <https://profiles.wordpress.org/mentor-one/|@mentor-one> - Slack: `evil https://evil.test`' );

WPCPM_Settings::$values = array( 'checker_slack_channel' => 'mentors', 'checker_target_status' => 'Active mentor' );

ck( 'the channel is printed with one # however it was typed, and the status is the one the tool promotes to',
    strtok( WPCPM_Mentor_Checker_Slack::message( array( $one ) ), "\n" ),
    '<!channel> 1 mentor was moved to Active mentor. Please add them to #mentors:' );

WPCPM_Settings::$values = array( 'checker_slack_channel' => '' );

ck( 'with no channel set the sentence still reads',
    strtok( WPCPM_Mentor_Checker_Slack::message( array( $one ) ), "\n" ),
    '<!channel> 1 mentor was moved to Active. Please add them to the mentors channel:' );

ck( 'a mentor with no username is named without a link rather than linked to nobody',
    explode( "\n", WPCPM_Mentor_Checker_Slack::message( array( array_merge( $one, array( 'username' => '', 'slack' => '' ) ) ) ) )[1],
    '• Mentor One - no WordPress.org profile' );

ck( 'WP-CLI, and a manager with no display name, are named too',
    array(
        last_line( WPCPM_Mentor_Checker_Slack::message( array( array_merge( $one, array( 'via' => 'cli' ) ) ) ) ),
        last_line( WPCPM_Mentor_Checker_Slack::message( array( array_merge( $one, array( 'via' => 'user', 'by' => '' ) ) ) ) ),
    ),
    array( 'Promoted by WP-CLI.', 'Promoted by an administrator.' ) );

reset_world();
$GLOBALS['locale'] = 'es_ES';
$message           = WPCPM_Mentor_Checker_Slack::message( array( $one ) );

ck( 'a manager reading wp-admin in another language still sends the message in the site\'s, and their own comes back after',
    array( false === strpos( $message, '[es]' ), $GLOBALS['locale'], $GLOBALS['locales'] ),
    array( true, 'es_ES', array() ) );

echo "\n=== Who promoted ===\n";

reset_world();

ck( 'a manager pressing a button is kept by their display name', WPCPM_Mentor_Checker_Slack::actor(), array( 'via' => 'user', 'by' => 'Ada Admin' ) );

$GLOBALS['doing_cron'] = true;

ck( 'the scheduled run is kept as the daily check, named only when the message is written', WPCPM_Mentor_Checker_Slack::actor(), array( 'via' => 'cron', 'by' => '' ) );

echo "\n=== The webhook ===\n";

ck( 'an incoming webhook address on hooks.slack.com is accepted', WPCPM_Mentor_Checker_Slack::is_webhook( WEBHOOK ), true );
ck( 'any other address is not: another host, plain http, a workflow trigger, a look-alike host, a query, a trailing line break, or not a string',
    array(
        WPCPM_Mentor_Checker_Slack::is_webhook( 'https://example.test/services/T0/B0/x' ),
        WPCPM_Mentor_Checker_Slack::is_webhook( 'http://hooks.slack.com/services/T0/B0/x' ),
        WPCPM_Mentor_Checker_Slack::is_webhook( 'https://hooks.slack.com/triggers/T0/1/x' ),
        WPCPM_Mentor_Checker_Slack::is_webhook( 'https://hooks.slack.com.evil.test/services/T0/B0/x' ),
        WPCPM_Mentor_Checker_Slack::is_webhook( WEBHOOK . '?then=https://evil.test/' ),
        WPCPM_Mentor_Checker_Slack::is_webhook( WEBHOOK . "\n" ),
        WPCPM_Mentor_Checker_Slack::is_webhook( array( WEBHOOK ) ),
        WPCPM_Mentor_Checker_Slack::is_webhook( '' ),
    ),
    array( false, false, false, false, false, false, false, false ) );

echo "\n=== Recording a promotion ===\n";

reset_world();
WPCPM_Settings::$values = array( 'checker_slack_webhook' => '' );
promoted( 'one' );

ck( 'with no webhook nothing is kept, so a webhook added later does not announce old promotions', waiting(), array() );

reset_world();
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'recMENTOR00000001', 'name' => 'Mentor One', 'profile' => 'https://profiles.wordpress.org/Mentor-One/' ) );
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'recMENTOR00000001', 'name' => 'Mentor One', 'profile' => 'https://profiles.wordpress.org/Mentor-One/' ) );
promoted( 'two' );

ck( 'each promotion is kept in a row of its own, with the username its profile reduces to and who promoted, once however often it is recorded',
    array( WPCPM_Mentor_Checker_Slack::waiting(), array_keys( $GLOBALS['opts'] ) ),
    array(
        array(
            array( 'record_id' => 'recMENTOR00000001', 'name' => 'Mentor One', 'username' => 'mentor-one', 'source' => '', 'via' => 'user', 'by' => 'Ada Admin' ),
            array( 'record_id' => 'recMENTOR00000002', 'name' => 'Mentor Two', 'username' => 'mentor-two', 'source' => '', 'via' => 'user', 'by' => 'Ada Admin' ),
        ),
        array( 'wpcpm_checker_slack_pending_recMENTOR00000001', 'wpcpm_checker_slack_pending_recMENTOR00000002' ),
    ) );

echo "\n=== Sending ===\n";

reset_world();
promoted( 'one' );
WPCPM_Mentor_Checker_Slack::waiting();

ck( 'the waiting rows are asked for by their prefix, escaped for LIKE, with their values, oldest first',
    $GLOBALS['wpdb']->asked,
    array( array( 'SELECT option_name, option_value FROM wp_options WHERE option_name LIKE %s ORDER BY option_id ASC', array( 'wpcpm\\_checker\\_slack\\_pending\\_%' ) ) ) );

$GLOBALS['opts']['wpcpm_checker_slack_pending_recBROKEN000000009'] = 'not an entry';

ck( 'a row that is not an entry is no mentor', count( WPCPM_Mentor_Checker_Slack::waiting() ), 1 );

// Rows written by something other than the plugin, under its prefix: one naming another record than
// its own name does, which a send could never delete, so the retry would post it every minute; and
// one with nothing but an ID, which must read without a PHP warning.
reset_world();
$GLOBALS['opts']['wpcpm_checker_slack_pending_recAAAA0000000001'] = array( 'record_id' => 'recBBBB0000000002', 'name' => 'Elsewhere', 'username' => 'mentor-seven', 'via' => 'user', 'by' => 'X' );
$GLOBALS['opts']['wpcpm_checker_slack_pending_recCCCC0000000003'] = array( 'record_id' => 'recCCCC0000000003' );
$warnings = array();
set_error_handler(
	function ( $no, $str ) use ( &$warnings ) {
		$warnings[] = $str;
		return true;
	}
);
$entries = WPCPM_Mentor_Checker_Slack::waiting();
WPCPM_Mentor_Checker_Slack::flush();
restore_error_handler();

ck( 'a row that names another record than its own name is no mentor, so it is never sent and never retried',
    array( array_column( $entries, 'record_id' ), count( $GLOBALS['posted'] ), substr_count( texts()[0] ?? '', 'Elsewhere' ), $GLOBALS['singles'] ) ,
    array( array( 'recCCCC0000000003' ), 1, 0, array() ) );
ck( 'a row with nothing but its ID is read whole, sent as an unnamed mentor with no profile, without a warning',
    array( $entries[0], explode( "\n", texts()[0] )[1], last_line( texts()[0] ), $warnings ),
    array(
        array( 'record_id' => 'recCCCC0000000003', 'name' => '', 'username' => '', 'source' => '', 'via' => 'user', 'by' => '' ),
        '• (unnamed) - no WordPress.org profile',
        'Promoted by an administrator.',
        array(),
    ) );

reset_world();

ck( 'nothing waiting: Slack is not asked', array( WPCPM_Mentor_Checker_Slack::flush(), $GLOBALS['posted'] ), array( null, array() ) );

WPCPM_WPorg_Profile::$slack = array( 'mentor-one' => 'mentor.one' );
promoted( 'one' );
$began = microtime( true );
$sent  = WPCPM_Mentor_Checker_Slack::flush();
$took  = microtime( true ) - $began;

ck( 'one message is sent without a pause', $took < 1.0, true );
$post = $GLOBALS['posted'][0];

ck( 'one request, to the webhook, as JSON, following no redirect, with the message and no link previews',
    array( count( $GLOBALS['posted'] ), $post['url'], $post['args']['headers']['Content-Type'], $post['args']['redirection'], $post['payload']['unfurl_links'], $post['payload']['unfurl_media'] ),
    array( 1, WEBHOOK, 'application/json; charset=utf-8', 0, false, false ) );
ck( 'the message names the mentor with the Slack name read from their profile',
    $post['payload']['text'],
    "<!channel> 1 mentor was moved to Active. Please add them to #mentors:\n"
    . "• Mentor One - <https://profiles.wordpress.org/mentor-one/|@mentor-one> - Slack: `mentor.one`\n"
    . 'Promoted by Ada Admin.' );
ck( 'a sent message forgets its mentors and is remembered as sent, with how many it named, and asks for no other send',
    array( $sent, waiting(), get_option( WPCPM_Mentor_Checker_Slack::LAST )['ok'], get_option( WPCPM_Mentor_Checker_Slack::LAST )['count'], $GLOBALS['singles'] ),
    array( true, array(), true, 1, array() ) );
ck( 'and the lock is let go', get_option( WPCPM_Mentor_Checker_Slack::LOCK, 'free' ), 'free' );

reset_world();
WPCPM_WPorg_Profile::$slack = array( 'mentor-one' => 'mentor.one', 'mentor-two' => 'mentor.two' );
promoted( 'one' );
$GLOBALS['slack_answers'] = array( array( 'response' => array( 'code' => 404 ), 'body' => 'no_service' ) );
$refused                  = WPCPM_Mentor_Checker_Slack::flush();
$last                     = get_option( WPCPM_Mentor_Checker_Slack::LAST );

ck( 'a message Slack refuses is an error, the mentor stays waiting for the next run or press rather than a retry a minute on, and the failure is remembered',
    array( is_wp_error( $refused ), waiting(), $last['ok'], $last['error'], $GLOBALS['singles'] ),
    array( true, array( 'recMENTOR00000001' ), false, 'HTTP 404: no_service', array() ) );

promoted( 'two' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'the next message carries the one that waited and the new one, the waiting one first',
    array( count( $GLOBALS['posted'] ), substr_count( texts()[1], '• ' ), strpos( texts()[1], 'Mentor One' ) < strpos( texts()[1], 'Mentor Two' ), waiting() ),
    array( 2, 2, true, array() ) );

reset_world();
promoted( 'one' );
$GLOBALS['slack_answers'] = array( 'invalid_token' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'an answer of 200 that is not "ok" is not taken as sent', waiting(), array( 'recMENTOR00000001' ) );

reset_world();
promoted( 'one' );
$GLOBALS['slack_answers'] = array( null );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'a network failure keeps the mentor waiting too, and says what failed',
    array( waiting(), get_option( WPCPM_Mentor_Checker_Slack::LAST )['error'] ),
    array( array( 'recMENTOR00000001' ), 'cURL error 28: Connection timed out' ) );

reset_world();
WPCPM_WPorg_Profile::$slack = array( 'mentor-one' => 'mentor.one' );
promoted( 'one' );
WPCPM_WPorg_Profile::$reading = function () {
	WPCPM_WPorg_Profile::$reading = null;
	promoted( 'two' );
};
WPCPM_Mentor_Checker_Slack::flush();

ck( 'a mentor promoted by another request while a profile is read is not lost: not in this message, waiting for the next, which is asked for in about a minute',
    array( substr_count( texts()[0], '• ' ), waiting(), $GLOBALS['singles'] ), array( 1, array( 'recMENTOR00000002' ), array( WPCPM_Mentor_Checker_Slack::RETRY_HOOK ) ) );

reset_world();
promoted( 'one' );
$GLOBALS['during_post'] = function () {
	$GLOBALS['during_post'] = null;
	promoted( 'two' );
};
WPCPM_Mentor_Checker_Slack::flush();

ck( 'nor is one promoted while the message is on its way', array( substr_count( texts()[0], '• ' ), waiting() ), array( 1, array( 'recMENTOR00000002' ) ) );

reset_world();
promoted( 'one' );
$GLOBALS['slack_answers'] = array( 'invalid_payload' );
$GLOBALS['during_post']   = function () {
	$GLOBALS['during_post'] = null;
	promoted( 'two' );
};
WPCPM_Mentor_Checker_Slack::flush();

ck( 'nor when Slack refuses that message: both wait', waiting(), array( 'recMENTOR00000001', 'recMENTOR00000002' ) );

reset_world();

for ( $i = 1; $i <= 30; $i++ ) {
	WPCPM_Mentor_Checker_Slack::record( array( 'id' => sprintf( 'recMANY%010d', $i ), 'name' => 'Mentor ' . $i, 'profile' => 'mentor-' . $i ) );
}

$GLOBALS['slack_answers'] = array( 'ok', 'ok' );
$began                    = microtime( true );
WPCPM_Mentor_Checker_Slack::flush();
$took                     = microtime( true ) - $began;

ck( 'a long list goes in messages of 25, each counting its own, a second apart for Slack\'s limit of one a second',
    array( count( $GLOBALS['posted'] ), substr_count( texts()[0], '• ' ), substr_count( texts()[1], '• ' ), strtok( texts()[1], "\n" ), waiting(), get_option( WPCPM_Mentor_Checker_Slack::LAST )['count'], $took >= 1.0 ),
    array( 2, 25, 5, '<!channel> 5 mentors were moved to Active. Please add them to #mentors:', array(), 30, true ) );

reset_world();

for ( $i = 1; $i <= 30; $i++ ) {
	WPCPM_Mentor_Checker_Slack::record( array( 'id' => sprintf( 'recMANY%010d', $i ), 'name' => 'Mentor ' . $i, 'profile' => 'mentor-' . $i ) );
}

$GLOBALS['slack_answers'] = array( 'ok', 'invalid_payload' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'when a later part is refused, the parts sent are forgotten and the rest waits',
    array( count( $GLOBALS['posted'] ), count( waiting() ), waiting()[0], get_option( WPCPM_Mentor_Checker_Slack::LAST )['ok'] ),
    array( 2, 5, 'recMANY0000000026', false ) );

reset_world();
promoted( 'one' );
update_option( WPCPM_Mentor_Checker_Slack::LOCK, ( time() - 30 ) . '|other' );

ck( 'while another request is sending, this one sends nothing and leaves the list to it',
    array( WPCPM_Mentor_Checker_Slack::flush(), $GLOBALS['posted'], waiting() ),
    array( null, array(), array( 'recMENTOR00000001' ) ) );

$retry = $GLOBALS['cron'][ WPCPM_Mentor_Checker_Slack::RETRY_HOOK ] ?? null;
WPCPM_Mentor_Checker_Slack::flush();

ck( 'but asks for a send of its own in about a minute, once however often it finds the lock held, so its mentor does not wait for the next run',
    array( is_array( $retry ), false === ( $retry['schedule'] ?? null ), abs( ( $retry['timestamp'] ?? 0 ) - ( time() + 60 ) ) <= 2, $GLOBALS['singles'] ),
    array( true, true, true, array( WPCPM_Mentor_Checker_Slack::RETRY_HOOK ) ) );

update_option( WPCPM_Mentor_Checker_Slack::LOCK, ( time() - 3600 ) . '|other' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'a lock left by a request that died is taken over', count( $GLOBALS['posted'] ), 1 );

reset_world();
promoted( 'one' );
update_option( WPCPM_Mentor_Checker_Slack::LOCK, ( time() + 3600 ) . '|other' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'and so is one dated more than its timeout ahead, which no request of this site wrote', count( $GLOBALS['posted'] ), 1 );

reset_world();
promoted( 'one' );
$GLOBALS['during_post'] = function () {
	update_option( WPCPM_Mentor_Checker_Slack::LOCK, time() . '|someone-else' );
};
WPCPM_Mentor_Checker_Slack::flush();

ck( 'a lock another request took over meanwhile is theirs to let go', get_option( WPCPM_Mentor_Checker_Slack::LOCK ), time() . '|someone-else' );

reset_world();
promoted( 'one' );
WPCPM_Settings::$values = array( 'checker_slack_webhook' => '' );

ck( 'a webhook removed after a promotion was kept: nothing is sent and nothing is held for ever',
    array( WPCPM_Mentor_Checker_Slack::flush(), $GLOBALS['posted'], waiting() ),
    array( null, array(), array() ) );

reset_world();
WPCPM_WPorg_Profile::$slack = array( 'mentor-one' => 'mentor.one' );
promoted( 'one' );
WPCPM_Settings::$values = array( 'checker_slack_webhook' => WEBHOOK . "\n" );

ck( 'a stored webhook is checked again before use: one that is not a webhook any more sends nothing',
    array( WPCPM_Mentor_Checker_Slack::flush(), $GLOBALS['posted'] ), array( null, array() ) );

echo "\n=== What the screen says ===\n";

reset_world();

ck( 'never sent: nothing to say', WPCPM_Mentor_Checker_Slack::status_sentence(), '' );

update_option( WPCPM_Mentor_Checker_Slack::LAST, array( 'time' => time() - 300, 'ok' => true, 'count' => 2, 'error' => '' ) );

ck( 'sent', WPCPM_Mentor_Checker_Slack::status_sentence(), 'Last Slack message sent 5 mins ago, naming 2 mentors.' );

promoted( 'two' );

ck( 'sent, with somebody promoted since and waiting', WPCPM_Mentor_Checker_Slack::status_sentence(), 'Last Slack message sent 5 mins ago, naming 2 mentors. 1 mentor waits for the next one.' );

delete_option( WPCPM_Mentor_Checker_Slack::PENDING_PREFIX . 'recMENTOR00000002' );

ck( 'asked about what happened since a moment, a send before it is not this run\'s to report; one at or after it is',
    array( WPCPM_Mentor_Checker_Slack::status_sentence( time() - 60 ), WPCPM_Mentor_Checker_Slack::status_sentence( time() - 600 ) ),
    array( '', 'Last Slack message sent 5 mins ago, naming 2 mentors.' ) );

promoted( 'two' );

ck( 'but with nothing sent since and somebody waiting, it says they wait, as a run whose send found the lock held must',
    WPCPM_Mentor_Checker_Slack::status_sentence( time() - 60 ), '1 mentor waits for the next Slack message.' );

delete_option( WPCPM_Mentor_Checker_Slack::PENDING_PREFIX . 'recMENTOR00000002' );

update_option( WPCPM_Mentor_Checker_Slack::LAST, array( 'time' => time() - 300, 'ok' => false, 'count' => 1, 'error' => 'HTTP 404: no_service' ) );
promoted( 'one' );

ck( 'refused, with how many wait for the next message',
    WPCPM_Mentor_Checker_Slack::status_sentence(),
    'The last Slack message could not be sent 5 mins ago (HTTP 404: no_service). 1 mentor waits for the next one.' );

WPCPM_Settings::$values = array( 'checker_slack_webhook' => '' );

ck( 'no webhook: nothing to say, whatever was sent before', WPCPM_Mentor_Checker_Slack::status_sentence(), '' );

echo "\n=== Promotions are recorded where they happen ===\n";

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'https://profiles.wordpress.org/mentor-one/' );
WPCPM_Airtable::mentor( 'recMENTOR00000004', 'Mentor Four', 'mentor-four', 'Inactive' );
WPCPM_Airtable::mentor( 'recMENTOR00000005', 'Mentor Five', 'mentor-five' );
$runner = new WPCPM_Mentor_Checker_Runner();

$runner->promote( 'recMENTOR00000004' );

ck( 'a mentor whose status changed meanwhile is left alone and not announced', waiting(), array() );

WPCPM_Airtable::$fail_write = true;
$runner->promote( 'recMENTOR00000005' );
WPCPM_Airtable::$fail_write = false;

ck( 'a write Airtable refused is not announced', waiting(), array() );

$runner->promote( 'recMENTOR00000001' );

ck( 'a mentor actually moved is kept for the message', waiting(), array( 'recMENTOR00000001' ) );
ck( 'and promote() alone sends nothing: the action that called it does', $GLOBALS['posted'], array() );

echo "\n=== One message per action ===\n";

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
WPCPM_Airtable::mentor( 'recMENTOR00000002', 'Mentor Two', 'mentor-two' );
WPCPM_Airtable::mentor( 'recMENTOR00000003', 'Mentor Three', 'mentor-three' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'mentor-one', 'mentor-two' );
$GLOBALS['doing_cron']                   = true;
$runner                                  = new WPCPM_Mentor_Checker_Runner();
$start                                   = $runner->start( true );
$runner->process_batch( $start['run_id'], 0 );
$runner->process_batch( $start['run_id'], 1 );
$after_two = count( $GLOBALS['posted'] );
$runner->process_batch( $start['run_id'], 2 );

ck( 'a promoting run over three batches sends nothing until it ends, then one message naming both promoted by the daily check',
    array( $after_two, count( $GLOBALS['posted'] ), substr_count( texts()[0], '• ' ), last_line( texts()[0] ) ),
    array( 0, 1, 2, 'Promoted by the daily check.' ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'mentor-one' );
$GLOBALS['doing_cron']                   = true;
WPCPM_Mentor_Checker_Runner::run_cron();

ck( 'the scheduled run promotes and announces on its own',
    array( WPCPM_Airtable::$records['recMENTOR00000001']['fields']['Status'], count( $GLOBALS['posted'] ), last_line( texts()[0] ) ),
    array( 'Active', 1, 'Promoted by the daily check.' ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'mentor-one' );
WPCPM_Settings::$values                  = array( 'checker_cron_promotes' => false );
$GLOBALS['doing_cron']                   = true;
WPCPM_Mentor_Checker_Runner::run_cron();

ck( 'a scheduled run that only reports moves nobody and announces nobody',
    array( WPCPM_Airtable::$records['recMENTOR00000001']['fields']['Status'], $GLOBALS['posted'] ), array( 'Vetted - positive', array() ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
promoted( 'two' );
$runner = new WPCPM_Mentor_Checker_Runner();
$runner->run_all( false );

ck( 'a report-only run still sends what an earlier message failed to, so with the daily check on a mentor waits a day at most',
    array( count( $GLOBALS['posted'] ), waiting() ), array( 1, array() ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'mentor-one' );
$answer                                  = press( array( 'recMENTOR00000001' ) );

ck( 'a press for one row: the mentor is moved and one message names them, promoted by the manager who pressed it',
    array( '' === $answer['why'], WPCPM_Airtable::$records['recMENTOR00000001']['fields']['Status'], count( $GLOBALS['posted'] ), last_line( texts()[0] ) ),
    array( true, 'Active', 1, 'Promoted by Ada Admin.' ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
press( array( 'recMENTOR00000001' ) );

ck( 'a press for a mentor the re-check no longer finds: nothing moved, nothing sent',
    array( WPCPM_Airtable::$records['recMENTOR00000001']['fields']['Status'], $GLOBALS['posted'] ), array( 'Vetted - positive', array() ) );

reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
WPCPM_Airtable::mentor( 'recMENTOR00000002', 'Mentor Two', 'mentor-two' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'mentor-one', 'mentor-two' );
update_option(
	WPCPM_Mentor_Checker_Runner::RESULT_KEY,
	array(
		'run_id' => 'old',
		'rows'   => array(
			array( 'record_id' => 'recMENTOR00000001', 'action' => 'eligible' ),
			array( 'record_id' => 'recMENTOR00000002', 'action' => 'eligible' ),
		),
	)
);
$answer = press();

ck( 'a press for two rows: both moved, one message naming both',
    array( array() === $answer['left'], count( $GLOBALS['posted'] ), substr_count( texts()[0], '• ' ) ), array( true, 1, 2 ) );

echo "\n=== Every day ===\n";

reset_world();
WPCPM_Mentor_Checker_Runner::register_cron();

ck( 'switched on and not yet scheduled: scheduled daily', $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['schedule'], 'daily' );

$at = $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['timestamp'];
WPCPM_Mentor_Checker_Runner::register_cron();

ck( 'already daily: left where it is', $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['timestamp'], $at );

reset_world();
$GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ] = array( 'timestamp' => time() + 6 * DAY_IN_SECONDS, 'schedule' => 'weekly' );
WPCPM_Mentor_Checker_Runner::register_cron();

ck( 'a site still on the weekly event is moved to daily on its first request after the update, the next run within the hour rather than in six days',
    array( $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['schedule'], $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['timestamp'] <= time() + HOUR_IN_SECONDS ),
    array( 'daily', true ) );

reset_world();
$GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ] = array( 'timestamp' => time() + DAY_IN_SECONDS, 'schedule' => 'weekly' );
WPCPM_Mentor_Checker_Runner::sync_cron( true );

ck( 'a save that switches it on moves a weekly event to daily too', $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ]['schedule'], 'daily' );

WPCPM_Mentor_Checker_Runner::sync_cron( false );

ck( 'and switching it off takes it away', isset( $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ] ), false );

reset_world();
WPCPM_Settings::$values = array( 'checker_cron_enabled' => false );
WPCPM_Mentor_Checker_Runner::register_cron();

ck( 'switched off: nothing is scheduled', isset( $GLOBALS['cron'][ WPCPM_Mentor_Checker_Runner::CRON_HOOK ] ), false );

echo "\n=== The retry ===\n";

reset_world();
( new WPCPM_Mentor_Checker() )->boot();

ck( 'the tool listens for the retry, which sends what waits',
    $GLOBALS['actions'][ WPCPM_Mentor_Checker_Slack::RETRY_HOOK ] ?? null, array( array( 'WPCPM_Mentor_Checker_Slack', 'flush' ) ) );

$GLOBALS['cron'][ WPCPM_Mentor_Checker_Slack::RETRY_HOOK ] = array( 'timestamp' => time() + 60, 'schedule' => false );
( new WPCPM_Mentor_Checker() )->deactivate();

ck( 'deactivation takes a waiting retry away with the daily check', array_keys( $GLOBALS['cron'] ), array() );

echo "\n=== Uninstall ===\n";

reset_world();
promoted( 'one' );
promoted( 'two' );
update_option( WPCPM_Mentor_Checker_Slack::LAST, array( 'time' => 1, 'ok' => true, 'count' => 1, 'error' => '' ) );
update_option( WPCPM_Mentor_Checker_Slack::LOCK, '1|x' );
update_option( WPCPM_Mentor_Checker_Runner::LOCK, '1' );
update_option( 'wpcpm_checker_other', 'kept' );
$GLOBALS['opts']['wpcpm_checker_slack_pending_recBROKEN000000009']   = 'not an entry';
$GLOBALS['cron'][ WPCPM_Mentor_Checker_Slack::RETRY_HOOK ]           = array( 'timestamp' => time() + 60, 'schedule' => false );
( new WPCPM_Mentor_Checker() )->uninstall();

ck( 'uninstall forgets every waiting row, one that is no entry included, the last send, the locks and a waiting retry, and nothing else of the checker\'s',
    array( array_keys( $GLOBALS['opts'] ), array_keys( $GLOBALS['cron'] ) ), array( array( 'wpcpm_checker_other' ), array() ) );

echo "\n=== The site's applications ===\n";

reset_world();
WPCPM_Mentor_Application::$selected = array(
	501 => array( 'name' => 'Ada Example', 'handle' => 'ada-example', 'selected_at' => 100 ),
	502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ),
	503 => array( 'name' => 'Cy Example', 'handle' => 'cy-example', 'selected_at' => 300 ),
);
WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'di-example' );
ck( 'Airtable\'s mentors are checked after the site\'s until Stop checking mentors in Airtable is ticked, and the site\'s newest selection first, the higher ID first on a tie',
	array_column( queued()['queue'], 'record_id' ), array( 'app-503', 'app-502', 'app-501', 'recVETTED00000001' ) );
WPCPM_Settings::$values = array( 'checker_skip_airtable' => true );
ck( 'and once it is ticked, only the site\'s', array_column( queued()['queue'], 'record_id' ), array( 'app-503', 'app-502', 'app-501' ) );
WPCPM_Settings::$values    = array();
WPCPM_Settings::$connected = false;
$result                    = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
ck( 'without the Airtable connection the site\'s applications are checked, and the one whose course shows is made a mentor by whoever ran the check',
	array( count( $result['rows'] ), WPCPM_Mentor_Activation::$calls, $result['summary']['activated'], array_keys( $result['summary'] ) ),
	array( 3, array( array( 502, 7 ) ), 1, array( 'checked', 'completed', 'eligible', 'waiting', 'promoted', 'activated', 'skipped', 'failed', 'problems' ) ) );
ck( 'every site row\'s check is kept on its application', WPCPM_Mentor_Application::$checked, array( array( 503, 'not_completed' ), array( 502, 'completed' ), array( 501, 'not_completed' ) ) );
ck( 'and the row reads what happened', array( $result['rows'][1]['action'], $result['rows'][1]['action_note'], $result['rows'][1]['status'] ), array( 'activated', 'Made a mentor on this site.', 'Made a mentor' ) );
WPCPM_Settings::$connected        = true;
WPCPM_Mentor_Activation::$calls   = array();
WPCPM_Mentor_Activation::$enabled = false;
$waits                            = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
ck( 'an application whose course shows waits while Make mentors from applications is off, and nobody is made a mentor: the row keeps only that it is ready, and the waiting is said when the row is drawn, while the switch is off',
	array( $waits['rows'][1]['action'], $waits['rows'][1]['action_note'], WPCPM_Mentor_Activation::$calls, method_exists( 'WPCPM_Mentor_Checker_Runner', 'note_of' ) ? WPCPM_Mentor_Checker_Runner::note_of( $waits['rows'][1] ) : 'no note_of()' ),
	array( 'eligible', 'Ready to be made a mentor.', array(), 'Ready to be made a mentor; it waits until Make mentors from applications is switched on.' ) );
WPCPM_Mentor_Activation::$enabled = true;
$dry                              = ( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
ck( 'report only, a site row whose course shows is ready, and nobody is made a mentor', array( $dry['rows'][1]['action'], $dry['rows'][1]['action_note'], WPCPM_Mentor_Activation::$calls ), array( 'eligible', 'Ready to be made a mentor.', array() ) );
WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'already-mentor', 'user_id' => 9, 'airtable' => '', 'message' => '' );
ck( 'making a mentor of a site row re-checks the profile, never the cache, and an applicant who is a mentor already is skipped',
	array( ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'app-502' )['action'], WPCPM_Mentor_Checker_Profile::$cache_used, end( WPCPM_Mentor_Activation::$calls ) ),
	array( 'skipped', false, array( 502, 7 ) ) );
unset( WPCPM_Mentor_Application::$selected[503] );
WPCPM_Mentor_Application::$left[503] = 'declined';
$gone = ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'app-503' );
ck( 'and on an application no longer waiting for the course it is refused', array( is_wp_error( $gone ) ? $gone->get_error_code() : $gone, is_wp_error( $gone ) ? $gone->get_error_message() : '' ), array( 'wpcpm_checker_not_selected', 'That application is no longer waiting for the course.' ) );
ck( 'a key names an application only as app- and digits', array( WPCPM_Mentor_Checker_Runner::application_of( 'app-502' ), WPCPM_Mentor_Checker_Runner::application_of( 'app-5x' ), WPCPM_Mentor_Checker_Runner::application_of( "app-502\n" ), WPCPM_Mentor_Checker_Runner::application_of( 'recVETTED00000001' ) ), array( 502, 0, 0, 0 ) );
WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'activated', 'user_id' => 9, 'airtable' => 'created', 'message' => '' );
WPCPM_Mentor_Activation::$calls  = array();
( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
press();
ck( 'a press for everyone ready makes a mentor of each site row, with the Airtable ones', WPCPM_Mentor_Activation::$calls, array( array( 502, 7 ) ) );
WPCPM_Airtable::$fail_read = true;
$kept                      = queued();
ck( 'an Airtable read that fails leaves the site\'s applications checked, and the run keeps the error', array( count( $kept['queue'] ), WPCPM_Mentor_Checker_Runner::get_last_run()['airtable_error'] ), array( 2, 'Airtable is out of reach.' ) );

echo "\n=== The daily check without Airtable ===\n";
WPCPM_Airtable::$fail_read      = false;
WPCPM_Settings::$connected      = false;
$GLOBALS['doing_cron']          = true;
WPCPM_Mentor_Activation::$calls = array();
WPCPM_Mentor_Checker_Runner::run_cron();
$GLOBALS['doing_cron'] = false;
ck( 'the daily check runs without the Airtable connection for the site\'s applications, and makes its mentors as the daily check', WPCPM_Mentor_Activation::$calls, array( array( 502, 0 ) ) );
ck( 'and the tool is ready without it, its line saying what is not checked', array( ( new WPCPM_Mentor_Checker() )->is_ready(), ( new WPCPM_Mentor_Checker() )->status_line() ), array( true, 'Airtable is not connected: the applications approved on this site are checked, and Airtable\'s mentors are not.' ) );

echo "\n=== What an application closes on is a look of that day ===\n";
/** Two applications selected on the site. */
function two_selected() {
	reset_world();
	WPCPM_Settings::$connected          = false;
	WPCPM_Mentor_Application::$selected = array(
		501 => array( 'name' => 'Ana Example', 'handle' => 'ana-example', 'selected_at' => 100 ),
		502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 200 ),
	);
}
two_selected();
WPCPM_Mentor_Checker_Runner::run_cron();
ck( 'the daily check closes the applications that are due once it has looked at everybody and is over', WPCPM_Mentor_Application::$closings, array( array( 2, false ) ) );
two_selected();
WPCPM_Mentor_Checker_Profile::$silent = array( 'ana-example', 'bo-example' );
WPCPM_Mentor_Checker_Runner::run_cron();
ck( 'and when it could read nobody, since one may have waited its two days', WPCPM_Mentor_Application::$closings, array( array( 2, false ) ) );
two_selected();
( new WPCPM_Mentor_Checker_Runner() )->run_all( false, null, WPCPM_Mentor_Checker_Runner::BY_PERSON );
ck( 'a check a person starts closes nobody', WPCPM_Mentor_Application::$closings, array() );
two_selected();
WPCPM_Settings::$values = array( 'checker_cron_enabled' => false );
WPCPM_Mentor_Checker_Runner::run_cron();
ck( 'nor does the daily check while it is off: nothing of it runs', array( WPCPM_Mentor_Application::$closings, WPCPM_Mentor_Application::$checked ), array( array(), array() ) );
$kept_by = array();
foreach ( array( WPCPM_Mentor_Checker_Runner::BY_DAILY, '' ) as $by ) {
	two_selected();
	( new WPCPM_Mentor_Checker_Runner() )->run_all( false, null, $by );
	$kept_by[] = WPCPM_Mentor_Checker_Profile::$cache_used;
}
ck( 'every check reads an applicant\'s profile anew, unless the site kept that the course is there: what it kept of yesterday is no look of today', $kept_by, array_fill( 0, 2, WPCPM_Mentor_Checker_Profile::KEPT_COMPLETED ) );
reset_world();
WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
( new WPCPM_Mentor_Checker_Runner() )->run_all( false, null, WPCPM_Mentor_Checker_Runner::BY_DAILY );
ck( 'while for anybody else the daily check goes by all it kept, as before', WPCPM_Mentor_Checker_Profile::$cache_used, true );

echo "\n=== The Slack line ===\n";
reset_world();
WPCPM_Mentor_Checker_Slack::forget();
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'app-502', 'name' => 'Bo Example', 'profile' => 'https://profiles.wordpress.org/bo-example/', 'source' => 'site' ) );
ck( 'a mentor made from an application is named as the others are, the line saying where they came from',
	explode( "\n", WPCPM_Mentor_Checker_Slack::message( WPCPM_Mentor_Checker_Slack::waiting() ) )[1],
	'• Bo Example - <https://profiles.wordpress.org/bo-example/|@bo-example> - from an application on the site' );

echo "\n=== What an activation answers, row by row ===\n";

reset_world();
WPCPM_Mentor_Application::$selected      = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example' );
$answers                                 = array(
	'activated, with what was held' => array( 'outcome' => 'activated', 'user_id' => 9, 'airtable' => 'refused', 'message' => 'Made a mentor, but the invitation is held: confirm the account first.' ),
	'already a mentor'              => array( 'outcome' => 'already-mentor', 'user_id' => 9, 'airtable' => '', 'message' => 'The applicant is a mentor on this site already.' ),
	'already made'                  => array( 'outcome' => 'already', 'user_id' => 9, 'airtable' => '', 'message' => 'This application was made a mentor already.' ),
	'busy'                          => array( 'outcome' => 'busy', 'user_id' => 0, 'airtable' => '', 'message' => 'Another request is making this applicant a mentor at this moment, so nothing was done.' ),
	'no account'                    => array( 'outcome' => 'no-account', 'user_id' => 0, 'airtable' => '', 'message' => 'The account could not be made, so the application stays approved: no.' ),
	'switched off meanwhile'        => array( 'outcome' => 'off', 'user_id' => 0, 'airtable' => '', 'message' => 'Nothing was done: Make mentors from applications is off.' ),
);
$rows                                    = array();

foreach ( $answers as $which => $answer ) {
	WPCPM_Mentor_Activation::$answer = $answer;
	$row                             = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true )['rows'][0];
	$rows[ $which ]                  = array( $row['action'], $row['action_note'], $row['status'] );
}

ck( 'a mentor made says so and what was held or not written after it; one who was one already is skipped, whichever way the step says it; one another request is making a mentor at this moment has not failed; and every other outcome fails with the step\'s own sentence, the application still waiting',
	$rows,
	array(
		'activated, with what was held' => array( 'activated', 'Made a mentor on this site. Made a mentor, but the invitation is held: confirm the account first.', 'Made a mentor' ),
		'already a mentor'              => array( 'skipped', 'Already a mentor on this site; left unchanged.', 'Made a mentor' ),
		'already made'                  => array( 'skipped', 'Already a mentor on this site; left unchanged.', 'Made a mentor' ),
		'busy'                          => array( 'busy', 'Another request is making this applicant a mentor at this moment, so nothing was done.', 'Approved on this site' ),
		'no account'                    => array( 'failed', 'The account could not be made, so the application stays approved: no.', 'Approved on this site' ),
		'switched off meanwhile'        => array( 'failed', 'Nothing was done: Make mentors from applications is off.', 'Approved on this site' ),
	) );

WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'unheard-of', 'user_id' => 0, 'airtable' => '', 'message' => '' );
$unheard                         = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true )['rows'][0];
$summary                         = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true )['summary'];

ck( 'an answer with no sentence still says it failed, and the run counts it so', array( $unheard['action'], $unheard['action_note'], $summary['failed'], $summary['activated'] ), array( 'failed', 'The application was not made a mentor. Open it to see why, then try again.', 1, 0 ) );

echo "\n=== A press on one site row ===\n";

reset_world();
WPCPM_Mentor_Application::$selected      = array(
	501 => array( 'name' => 'Ada Example', 'handle' => 'ada-example', 'selected_at' => 100 ),
	502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ),
);
WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'di-example' );
( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
$pressed  = press( array( 'app-502' ) );
$stored   = array_column( WPCPM_Mentor_Checker_Runner::get_last_run()['rows'], 'action', 'record_id' );

ck( 'a press for a site row makes the mentor as the manager who pressed it, answers the row, and the stored run reads the row as made',
	array( WPCPM_Mentor_Activation::$calls, $pressed['rows'][0]['action'], $stored['app-502'], $stored['app-501'] ),
	array( array( array( 502, 7 ) ), 'activated', 'activated', 'none' ) );

WPCPM_Mentor_Activation::$calls = array();
press( array( 'recVETTED00000001' ) );

ck( 'and an Airtable record is promoted as it was', array( WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'], WPCPM_Mentor_Activation::$calls ), array( 'Active', array() ) );

// A site row the last run found eligible, whose application has left the selected state since, comes
// back from a press as a failed row named as the run named it, from the application, never without a
// name, with its profile and the reason, and the run keeps it so.
reset_world();
WPCPM_Mentor_Application::$selected      = array(
	502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ),
	503 => array( 'name' => 'Cy Example', 'handle' => 'cy-example', 'selected_at' => 200 ),
);
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'cy-example' );
( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
unset( WPCPM_Mentor_Application::$selected[503] );
WPCPM_Mentor_Application::$left[503] = 'declined';
$moved = press();
$left  = array_column( $moved['rows'], null, 'record_id' );
$kept  = array_column( WPCPM_Mentor_Checker_Runner::get_last_run()['rows'], null, 'record_id' );

ck( 'a press names a site row that has left the selected state since the run from its application, says why it failed, and the run keeps the reason',
	array( isset( $left['app-503'] ) ? array( $left['app-503']['action'], $left['app-503']['name'], $left['app-503']['action_note'] ) : 'no row', $kept['app-503']['action_note'], WPCPM_Mentor_Activation::$calls ),
	array( array( 'failed', 'Cy Example', 'That application is no longer waiting for the course.' ), 'That application is no longer waiting for the course.', array( array( 502, 7 ) ) ) );

/** One press after another, or at the same moment, for people the first one made mentors. */
function pressed_twice_world() {
	reset_world();
	WPCPM_Mentor_Application::$selected      = array(
		502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ),
		503 => array( 'name' => 'Cy Example', 'handle' => 'cy-example', 'selected_at' => 200 ),
	);
	WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'cy-example' );
	( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
}

pressed_twice_world();
WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'activated', 'user_id' => 9, 'airtable' => 'site', 'message' => 'The invitation is held.' );
press( array( 'app-502' ) );
unset( WPCPM_Mentor_Application::$selected[502] );
WPCPM_Mentor_Activation::$calls = array();
$again                          = press( array( 'app-502' ) );
$kept                           = array_column( WPCPM_Mentor_Checker_Runner::get_last_run()['rows'], null, 'record_id' );
ck( 'a second press for somebody the first one made a mentor counts them as one already, does nothing, and leaves what the first one noted',
	array( $again['rows'][0]['action'], $again['rows'][0]['name'], WPCPM_Mentor_Activation::$calls, $kept['app-502']['action'], $kept['app-502']['action_note'] ),
	array( 'skipped', 'Bo Example', array(), 'activated', 'Made a mentor on this site. The invitation is held.' ) );

// The two at the same moment: the second asks while the first is making the mentor, and both read the results before.
pressed_twice_world();
$GLOBALS['request_copies']       = true;
$GLOBALS['copies']               = array();
WPCPM_Mentor_Checker_Runner::get_last_run();
WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'busy', 'user_id' => 0, 'airtable' => '', 'message' => 'Another request is making this applicant a mentor at this moment, so nothing was done.' );
WPCPM_Mentor_Activation::$during = static function () {
	foreach ( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ]['rows'] as $at => $row ) {
		if ( 'app-502' === $row['record_id'] ) {
			$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ]['rows'][ $at ] = array( 'action' => 'activated', 'action_note' => 'Made a mentor on this site. The invitation is held.' ) + $row;
		}
	}
};
$second                          = press( array( 'app-502' ) );
$GLOBALS['request_copies']       = false;
$kept                            = array_column( WPCPM_Mentor_Checker_Runner::get_last_run()['rows'], null, 'record_id' );
ck( '  and one that comes while the first is at work has not failed, and writes nothing over the mentor made',
	array( $second['rows'][0]['action'], $kept['app-502']['action'], $kept['app-502']['action_note'] ),
	array( 'busy', 'activated', 'Made a mentor on this site. The invitation is held.' ) );

pressed_twice_world();
WPCPM_Mentor_Checker_Profile::$silent = array( 'bo-example' );
$silent                               = press( array( 'app-502' ) );
WPCPM_Mentor_Checker_Profile::$silent    = array();
WPCPM_Mentor_Checker_Profile::$completed = array( 'cy-example' );
$undone                                  = ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'app-502' );
ck( 'when WordPress.org does not answer in the last look, the row says that and to try again; when it answers without the course, that the course is not there; and neither makes a mentor',
	array( $silent['rows'][0]['action'], $silent['rows'][0]['action_note'], $undone['action'], $undone['action_note'], WPCPM_Mentor_Activation::$calls ),
	array( 'failed', 'WordPress.org returned HTTP 503. Nothing was changed: check the profiles again in a few minutes.', 'failed', 'Re-check did not find the course completion; nothing was changed.', array() ) );

echo "\n=== One check at a time ===\n";

/** The lock's row: until when a check is at work, or null. */
function held_until() { return $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] ?? null; }

pressed_twice_world();
$GLOBALS['seen_locks']                = array();
WPCPM_Mentor_Checker_Profile::$during = static function () { $GLOBALS['seen_locks'][] = (int) held_until(); };
$before                               = time();
( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
$held                                 = $GLOBALS['seen_locks'];
ck( 'the lock is moved on before each person, so a check of any length keeps it: it holds for five minutes from each read, and is let go at the end',
	array( count( $held ), $held[0] >= $before + 300, $held[1] > $held[0], held_until(), WPCPM_Mentor_Checker_Runner::running() ),
	array( 2, true, true, null, 0 ) );

pressed_twice_world();
$runner = new WPCPM_Mentor_Checker_Runner();
$mine   = $runner->start( false );
$kept   = array( $GLOBALS['opts'], $GLOBALS['transients'] );
$other  = ( new WPCPM_Mentor_Checker_Runner() )->start( true );
ck( 'while one is at work no other starts, whoever asks, and nothing is written',
	array( is_wp_error( $other ) ? array( $other->get_error_code(), $other->get_error_message() ) : $other, array( $GLOBALS['opts'], $GLOBALS['transients'] ) === $kept, WPCPM_Mentor_Checker_Runner::running() > time() ),
	array( array( 'wpcpm_checker_running', 'Nothing was started: a check is running already. Open the Mentor Status Checker again to see how far it is.' ), true, true ) );
$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] = (string) ( time() - 1 );
$late                                                 = ( new WPCPM_Mentor_Checker_Runner() )->process_batch( $mine['run_id'], 0 );
ck( '  one that fell silent is not at work, and goes on where it stopped as long as no other began', array( is_wp_error( $late ) ? $late->get_error_code() : $late['next_offset'], WPCPM_Mentor_Checker_Runner::running() > time() ), array( 1, true ) );

pressed_twice_world();
WPCPM_Mentor_Checker_Profile::$during = static function ( $username ) {
	if ( 'bo-example' !== $username ) {
		return;
	}
	// This one fell silent for more than five minutes, and another check took over.
	$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ]                 = (string) ( time() + 299 );
	$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ]['run_id'] = 'theotherone';
};
WPCPM_Mentor_Activation::$calls       = array();
$lost                                 = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
ck( 'a check that lost its place to another stops before the next person, and leaves the other one\'s results and lock',
	array( is_wp_error( $lost ) ? $lost->get_error_code() : $lost, WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Checker_Runner::get_last_run()['run_id'], WPCPM_Mentor_Checker_Runner::get_last_run()['rows'], null !== held_until() ),
	array( 'wpcpm_checker_queue_missing', array( array( 502, 7 ) ), 'theotherone', array(), true ) );

/** The daily check, as the site's clock calls it: by nobody, on the hook of the day or on that of one more try. */
function daily_check( $hook = 'wpcpm_checker_weekly_check' ) {
	unset( $GLOBALS['cron'][ $hook ] ); // Core takes an event off the clock before it runs it.
	$GLOBALS['doing_cron'] = true;
	$GLOBALS['fired']      = array();
	foreach ( array_unique( $GLOBALS['actions'][ $hook ] ?? array(), SORT_REGULAR ) as $listener ) { call_user_func( $listener ); } // Core hooks one callback once.
	$GLOBALS['doing_cron'] = false;
}

/** In how many minutes the daily check tries again, or null. */
function tries_again() {
	return isset( $GLOBALS['cron']['wpcpm_checker_daily_again'] ) ? (int) round( ( $GLOBALS['cron']['wpcpm_checker_daily_again']['timestamp'] - time() ) / 60 ) : null;
}

pressed_twice_world();
WPCPM_Mentor_Checker_Runner::register_cron();
$tomorrow = array( 'timestamp' => time() + DAY_IN_SECONDS, 'schedule' => 'daily' );
$persons  = ( new WPCPM_Mentor_Checker_Runner() )->start( false, WPCPM_Mentor_Checker_Runner::BY_PERSON );
daily_check();
$GLOBALS['cron']['wpcpm_checker_weekly_check'] = $tomorrow;
ck( 'a daily check that comes due while a person\'s check runs leaves that one alone, tries once more in ten minutes, and is no failure',
	array( tries_again(), $GLOBALS['fired'], WPCPM_Mentor_Checker_Runner::get_last_run()['run_id'] === $persons['run_id'], WPCPM_Mentor_Activation::$calls ),
	array( 10, array(), true, array() ) );
WPCPM_Mentor_Checker_Runner::register_cron();
ck( '  the next request leaves that try, and the daily time, as they are', array( tries_again(), $GLOBALS['cron']['wpcpm_checker_weekly_check'] ), array( 10, $tomorrow ) );
daily_check( 'wpcpm_checker_daily_again' );
ck( '  a try that meets another check is not lost either', array( tries_again(), $GLOBALS['fired'] ), array( 10, array() ) );
unset( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] );
daily_check( 'wpcpm_checker_daily_again' );
ck( '  once the other one is over, the try is the daily check in full: it makes mentors by nobody\'s name, and books nothing more',
	array( WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Checker_Runner::get_last_run()['by'], $GLOBALS['fired'], tries_again(), $GLOBALS['cron']['wpcpm_checker_weekly_check'] ),
	array( array( array( 502, 0 ), array( 503, 0 ) ), 'daily', array( 'wpcpm_checker_cron_completed' ), null, $tomorrow ) );

foreach ( array( 'switched off since' => 'off', 'the record frozen for the move' => 'frozen' ) as $case => $which ) {
	pressed_twice_world();
	WPCPM_Mentor_Checker_Runner::register_cron();
	( new WPCPM_Mentor_Checker_Runner() )->start( false );
	daily_check();
	$booked = tries_again();
	unset( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] );
	if ( 'off' === $which ) { WPCPM_Settings::$values = array( 'checker_cron_enabled' => false ); } else { freeze_record(); }
	WPCPM_Mentor_Activation::$calls = array();
	daily_check( 'wpcpm_checker_daily_again' );
	ck( "  $case: the try does nothing, as the daily check", array( $booked, WPCPM_Mentor_Activation::$calls, $GLOBALS['fired'], tries_again() ), array( 10, array(), array(), null ) );
}

$cleared = array();
foreach ( array( 'the check switched off', 'the plugin deactivated', 'the plugin uninstalled' ) as $case ) {
	reset_world();
	foreach ( array( 'wpcpm_checker_weekly_check', 'wpcpm_checker_daily_again' ) as $hook ) { $GLOBALS['cron'][ $hook ] = array( 'timestamp' => time() + 60, 'schedule' => false ); }
	if ( 'the check switched off' === $case ) { WPCPM_Mentor_Checker_Runner::sync_cron( false ); }
	if ( 'the plugin deactivated' === $case ) { ( new WPCPM_Mentor_Checker() )->deactivate(); }
	if ( 'the plugin uninstalled' === $case ) { ( new WPCPM_Mentor_Checker() )->uninstall(); }
	$cleared[ $case ] = array_keys( $GLOBALS['cron'] );
}
ck( '  the try goes with the daily check: when it is switched off, on deactivation and on uninstall', $cleared, array_fill_keys( array_keys( $cleared ), array() ) );

reset_world();
WPCPM_Mentor_Checker_Runner::register_cron();
WPCPM_Airtable::$fail_read = true;
daily_check();
ck( '  a daily check that fails for another reason says so as before, and books nothing', array( $GLOBALS['fired'], tries_again() ), array( array( 'wpcpm_checker_cron_failed' ), null ) );

/* What Site checks tells of the daily check: a record of the daily runs alone. */

/** The record of how the runs ended, each time as "now" when it is of the last minute, or why the suite cannot ask. */
function daily_kept() {
	if ( ! method_exists( 'WPCPM_Mentor_Checker_Runner', 'daily' ) ) { return 'no daily()'; }
	$kept = array_intersect_key( WPCPM_Mentor_Checker_Runner::daily(), array( 'since' => 1, 'ok' => 1, 'failed' => 1, 'why' => 1 ) );
	return array_map( static function ( $value ) { return is_int( $value ) && abs( $value - time() ) < 60 ? 'now' : $value; }, $kept );
}

/** A site whose daily check ended well yesterday and failed the day before, with two people to check. */
function daily_world() {
	pressed_twice_world();
	$GLOBALS['opts']['wpcpm_checker_daily'] = array( 'since' => 1000, 'ok' => 3000, 'failed' => 2000, 'why' => 'stopped' );
	WPCPM_Mentor_Checker_Runner::register_cron();
}

pressed_twice_world();
ck( 'the record of the daily runs is empty before the first request after the update', daily_kept(), array( 'since' => 0, 'ok' => 0, 'failed' => 0, 'why' => '' ) );
WPCPM_Mentor_Checker_Runner::register_cron();
ck( '  the first request notes from when it is kept, and no run', daily_kept(), array( 'since' => 'now', 'ok' => 0, 'failed' => 0, 'why' => '' ) );
( new WPCPM_Mentor_Checker_Runner() )->run_all( false, null, WPCPM_Mentor_Checker_Runner::BY_PERSON );
ck( '  a person\'s check is not in it', daily_kept()['ok'] ?? null, 0 );
daily_check();
ck( '  a daily one that ended is', daily_kept(), array( 'since' => 'now', 'ok' => 'now', 'failed' => 0, 'why' => '' ) );

daily_world();
ck( 'a request that finds the record leaves it', daily_kept(), array( 'since' => 1000, 'ok' => 3000, 'failed' => 2000, 'why' => 'stopped' ) );
daily_check();
ck( '  a run that ended well keeps when one failed, and why', daily_kept(), array( 'since' => 1000, 'ok' => 'now', 'failed' => 2000, 'why' => 'stopped' ) );

$kept_of = array();
foreach ( array(
	'nobody\'s profile could be read'             => static function () { WPCPM_Mentor_Checker_Profile::$silent = array( 'bo-example', 'cy-example' ); },
	'one profile of two could not'                => static function () { WPCPM_Mentor_Checker_Profile::$silent = array( 'bo-example' ); },
	'nobody to check'                             => static function () { WPCPM_Mentor_Application::$selected = array(); },
	'Airtable not read, and nobody else to check' => static function () { WPCPM_Mentor_Application::$selected = array(); WPCPM_Airtable::$fail_read = true; },
	'Airtable not read, the site\'s own checked'  => static function () { WPCPM_Airtable::$fail_read = true; },
	'another check took its place'                => static function () {
		WPCPM_Mentor_Checker_Profile::$during = static function () {
			$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ]                 = (string) ( time() + 299 );
			$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ]['run_id'] = 'theotherone';
		};
	},
	'another check at work'                       => static function () { ( new WPCPM_Mentor_Checker_Runner() )->start( false ); },
	'the record frozen for the move'              => static function () { freeze_record(); },
	'switched off'                                => static function () { WPCPM_Settings::$values = array( 'checker_cron_enabled' => false ); },
) as $case => $with ) {
	daily_world();
	$with();
	daily_check();
	$record           = daily_kept();
	$kept_of[ $case ] = is_array( $record ) ? array( $record['ok'], $record['failed'], $record['why'] ) : $record;
}
ck( 'a daily run that failed keeps when, a word for why with no address and no name, and when the last one ended well; one that did not run keeps nothing',
	$kept_of,
	array(
		'nobody\'s profile could be read'             => array( 3000, 'now', 'profiles' ),
		'one profile of two could not'                => array( 'now', 2000, 'stopped' ),
		'nobody to check'                             => array( 'now', 2000, 'stopped' ),
		'Airtable not read, and nobody else to check' => array( 3000, 'now', 'mentors' ),
		'Airtable not read, the site\'s own checked'  => array( 3000, 'now', 'mentors' ),
		'another check took its place'                => array( 3000, 'now', 'stopped' ),
		'another check at work'                       => array( 3000, 2000, 'stopped' ),
		'the record frozen for the move'              => array( 3000, 2000, 'stopped' ),
		'switched off'                                => array( 3000, 2000, 'stopped' ),
	) );

/**
 * How a daily run ends that meets these profiles: '' for well, or the word kept for why not.
 *
 * @param array $profiles How many give each answer: `read`, `kept` (read before, from the cache), `silent` (no answer),
 *                        `part` (a page after the first failed), `gone` (no such profile, which is an answer with no
 *                        page), `none` (no username on record).
 */
function ends_with( array $profiles ) {
	daily_world();
	WPCPM_Mentor_Application::$selected      = array();
	WPCPM_Mentor_Checker_Profile::$completed = array();
	$id                                      = 600;
	foreach ( $profiles as $answer => $many ) {
		for ( $n = 0; $n < $many; $n++ ) {
			$handle = $answer . '-example-' . $n;
			WPCPM_Mentor_Application::$selected[ ++$id ] = array( 'name' => 'Example ' . $id, 'handle' => $handle, 'selected_at' => $id );
			if ( 'silent' === $answer ) { WPCPM_Mentor_Checker_Profile::$silent[] = $handle; }
			if ( 'kept' === $answer ) { WPCPM_Mentor_Checker_Profile::$given[ $handle ] = array( 'cached' => true ); }
			if ( 'part' === $answer ) { WPCPM_Mentor_Checker_Profile::$given[ $handle ] = array( 'state' => 'error', 'pages' => 2 ); }
			if ( 'gone' === $answer ) { WPCPM_Mentor_Checker_Profile::$given[ $handle ] = array( 'state' => 'not_found', 'pages' => 0 ); }
			if ( 'none' === $answer ) { WPCPM_Mentor_Checker_Profile::$given[ $handle ] = array( 'state' => 'no_username', 'username' => '', 'pages' => 0 ); }
		}
	}
	daily_check();
	$kept = daily_kept();
	return array( count( WPCPM_Mentor_Checker_Runner::get_last_run()['rows'] ), 'now' === $kept['ok'] ? '' : $kept['why'] );
}
ck( 'after an Administrator\'s own run the daily one finds everybody\'s answer kept but one, and that one is silent: it ended well, since a kept answer was read', ends_with( array( 'kept' => 9, 'silent' => 1 ) ), array( 10, '' ) );

$most = array();
foreach ( array( 'three of four silent' => array( 'read' => 1, 'silent' => 3 ), 'two of four' => array( 'read' => 2, 'silent' => 2 ), 'two of three, the other one kept' => array( 'kept' => 1, 'silent' => 2 ), 'all four' => array( 'silent' => 4 ) ) as $case => $profiles ) {
	$most[ $case ] = ends_with( $profiles )[1];
}
ck( 'a run in which more than half of the profiles gave no answer did not end well, and half is not more than half', $most, array( 'three of four silent' => 'most', 'two of four' => '', 'two of three, the other one kept' => 'most', 'all four' => 'profiles' ) );

$counts = array();
foreach ( array(
	'a record with no username is nobody asked'   => array( 'none' => 3, 'silent' => 1 ),
	'a profile read in part gave an answer'       => array( 'part' => 3, 'silent' => 1 ),
	'that there is no such profile is an answer'  => array( 'gone' => 3, 'silent' => 1 ),
	'an answer kept from an earlier check is one' => array( 'kept' => 3, 'silent' => 1 ),
	'nobody with a username'                      => array( 'none' => 3 ),
) as $case => $profiles ) {
	$counts[ $case ] = ends_with( $profiles )[1];
}
ck( 'who counts as asked, and what counts as no answer', $counts, array(
	'a record with no username is nobody asked'   => 'profiles',
	'a profile read in part gave an answer'       => '',
	'that there is no such profile is an answer'  => '',
	'an answer kept from an earlier check is one' => '',
	'nobody with a username'                      => '',
) );

/** When the run on record began and how the record reads it: its start, when one last ended well and last failed, and why, in hours ago. */
function daily_ago() {
	$kept = WPCPM_Mentor_Checker_Runner::daily();
	$ago  = static function ( $at ) { return $at > 3000 ? (int) round( ( time() - $at ) / HOUR_IN_SECONDS ) : $at; };
	return array( $ago( $kept['started'] ?? -1 ), $ago( $kept['ok'] ), $ago( $kept['failed'] ), $kept['why'] );
}
/** A daily run that dies: what it was at throws, as a fatal error or the time limit would end it, and nothing after it runs. */
function daily_dies( $when ) {
	daily_world();
	$die = static function () { throw new RuntimeException( 'Maximum execution time exceeded' ); };
	if ( 'at the second person' === $when ) { WPCPM_Mentor_Checker_Profile::$during = static function ( $username ) use ( $die ) { if ( 'cy-example' === $username ) { $die(); } }; }
	if ( 'after the last person' === $when ) {
		WPCPM_Airtable::mentor( 'recMENTOR00000001', 'Mentor One', 'mentor-one' );
		WPCPM_Mentor_Checker_Profile::$completed[] = 'mentor-one';
		$GLOBALS['during_post']                    = $die;
	}
	$died = '';
	try { daily_check(); } catch ( RuntimeException $e ) { $died = $e->getMessage(); }
	$GLOBALS['doing_cron']                = false;
	$GLOBALS['during_post']               = null;
	WPCPM_Mentor_Checker_Profile::$during = null;
	return $died;
}
/** Put the clock on: what the record holds of a run is so many hours older. */
function daily_later( $hours ) {
	foreach ( array( 'started', 'read' ) as $key ) {
		if ( ! empty( $GLOBALS['opts']['wpcpm_checker_daily'][ $key ] ) ) { $GLOBALS['opts']['wpcpm_checker_daily'][ $key ] -= (int) ( $hours * HOUR_IN_SECONDS ); }
	}
	unset( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] );
}

daily_world();
$at_work                              = array();
WPCPM_Mentor_Checker_Profile::$during = static function () use ( &$at_work ) { $at_work[] = daily_ago(); };
daily_check();
ck( 'a daily run that is at work has its start on record, and is no failure', $at_work, array( array( 0, 3000, 2000, 'stopped' ), array( 0, 3000, 2000, 'stopped' ) ) );

$dead = array();
foreach ( array( 'at the second person', 'after the last person' ) as $when ) {
	$dead[ $when ]['died'] = daily_dies( $when );
	foreach ( array( 5, 2 ) as $more ) { // 5 hours later, and 7.
		daily_later( $more );
		$dead[ $when ][] = daily_ago();
	}
}
ck( 'one that died wrote no end: once the longest time a run can take is over it is a run that failed, at the time it began; it says it stopped before everyone was read, or, where everyone was, that it ended with an error',
	$dead,
	array(
		'at the second person'  => array( 'died' => 'Maximum execution time exceeded', array( 5, 3000, 2000, 'stopped' ), array( 7, 3000, 7, 'stopped' ) ),
		'after the last person' => array( 'died' => 'Maximum execution time exceeded', array( 5, 3000, 2000, 'stopped' ), array( 7, 3000, 7, 'error' ) ),
	) );

daily_dies( 'after the last person' );
$GLOBALS['opts']['wpcpm_checker_daily']['failed'] = 0;
$GLOBALS['opts']['wpcpm_checker_daily']['why']    = '';
daily_later( 1 );
$next                                 = array();
WPCPM_Mentor_Checker_Profile::$during = static function () use ( &$next ) { $next[] = daily_ago(); };
daily_check();
$next[] = daily_ago();
ck( '  the next run, which has the lock, finds it dead whatever its age: its failure is on record while the new one is at work, and stays as the last one after that ended well', array( $next[0], end( $next ) ), array( array( 0, 3000, 1, 'error' ), array( 0, 0, 1, 'error' ) ) );

daily_world();
( new WPCPM_Mentor_Checker_Runner() )->start( false );
daily_check();
$refused = daily_ago();
( new WPCPM_Mentor_Checker_Runner() )->run_all( false, null, WPCPM_Mentor_Checker_Runner::BY_PERSON );
ck( '  a daily run that met another check did not begin, and a person\'s own begins none', array( $refused[0], daily_ago()[0] ), array( 0, 0 ) );

daily_world();
WPCPM_Mentor_Checker_Runner::sync_cron( false );
$switched_off = daily_kept();
WPCPM_Mentor_Checker_Runner::register_cron();
ck( 'switched off, or the plugin deactivated, the time it is kept from goes, and the next request with the check on notes a new one: the days it was off are not days without a run',
	array( $switched_off, daily_kept() ),
	array( array( 'since' => 0, 'ok' => 3000, 'failed' => 2000, 'why' => 'stopped' ), array( 'since' => 'now', 'ok' => 3000, 'failed' => 2000, 'why' => 'stopped' ) ) );
$GLOBALS['opts']['wpcpm_checker_daily'] = 'not a record';
ck( '  anything else kept there is no record', daily_kept(), array( 'since' => 0, 'ok' => 0, 'failed' => 0, 'why' => '' ) );
daily_world();
( new WPCPM_Mentor_Checker() )->uninstall();
ck( '  and uninstall takes it away', array_key_exists( 'wpcpm_checker_daily', $GLOBALS['opts'] ), false );

reset_world();
WPCPM_Airtable::$fail_read = true;
$failed                    = ( new WPCPM_Mentor_Checker_Runner() )->start( false );
ck( 'a check that could not begin holds nothing', array( is_wp_error( $failed ), held_until() ), array( true, null ) );

// While Make mentors from applications is off, an application whose course shows waits: it is not
// awaiting promotion, so it is counted apart. The page lists it with no box (bin/test-mentor-checker-view.php).
// Once the switch is on, the same rows are eligible again.
reset_world();
WPCPM_Mentor_Application::$selected      = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'di-example' );
WPCPM_Mentor_Activation::$enabled        = false;
$off_rows                                = ( new WPCPM_Mentor_Checker_Runner() )->run_all( false )['rows'];
$off_sum                                 = WPCPM_Mentor_Checker_Runner::summarize( $off_rows );
$off_line                                = ( new WPCPM_Mentor_Checker() )->status_line();
WPCPM_Mentor_Activation::$enabled        = true;
$on_sum                                  = WPCPM_Mentor_Checker_Runner::summarize( $off_rows );
WPCPM_Mentor_Activation::$enabled        = false;

ck( 'while the switch is off, an application whose course shows is counted as waiting, not as awaiting promotion, and an Airtable mentor as before; with the switch on, both await promotion',
	array( array( $off_sum['eligible'], $off_sum['waiting'] ), array( $on_sum['eligible'], $on_sum['waiting'] ) ),
	array( array( 1, 1 ), array( 2, 0 ) ) );
ck( 'and the tool\'s status line says how many wait for the switch beside how many await promotion',
	$off_line,
	'Last run 5 mins ago: 2 checked, 1 awaiting promotion, 1 waiting for Make mentors from applications.' );

$off_press = press();

ck( 'a press for everyone ready leaves the waiting application out and promotes the Airtable mentor as before',
	array( array_column( $off_press['rows'], 'record_id' ), WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'] ),
	array( array( 'recVETTED00000001' ), array(), 'Active' ) );

// A row the run kept while the switch was off reads that it waits only while the switch is off: once
// it is on, the same row reads as ready. A row an earlier release kept with the waiting words in its
// note reads the same way.
$kept_row = array( 'record_id' => 'app-502', 'name' => 'Bo Example', 'state' => 'completed', 'completed' => true, 'action' => 'eligible', 'action_note' => 'Ready to be made a mentor.' );
$old_row  = array( 'action_note' => 'Ready to be made a mentor; it waits until Make mentors from applications is switched on.' ) + $kept_row;
$kept_off = WPCPM_Mentor_Checker_Runner::note_of( $kept_row );
WPCPM_Mentor_Activation::$enabled = true;
$kept_on                          = WPCPM_Mentor_Checker_Runner::note_of( $kept_row );
$legacy_on                        = WPCPM_Mentor_Checker_Runner::note_of( $old_row );
WPCPM_Mentor_Activation::$enabled = false;

ck( 'a kept row says it waits for the switch only while the switch is off, and once it is on reads as ready, an earlier release\'s note included',
	array( $kept_off, $kept_on, $legacy_on ),
	array( 'Ready to be made a mentor; it waits until Make mentors from applications is switched on.', 'Ready to be made a mentor.', 'Ready to be made a mentor.' ) );

$checker_php = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-view.php' );
ck( 'the progress bar is named by its visible label',
	array(
		1 === preg_match( '#<progress class="wpcpm-checker-progress__bar" id="wpcpm-checker-progress-bar" aria-labelledby="wpcpm-checker-progress-label" max="100" value="0"></progress>#', $checker_php ),
		1 === preg_match( '#<span class="wpcpm-checker-progress__label" id="wpcpm-checker-progress-label"></span>#', $checker_php ),
	),
	array( true, true ) );

echo "\n=== What the script does with a run, run by node ===\n";
// A press starts one check, walks it to its end and opens the page with what it found; a run speaks at each
// quarter and at its end, not after every batch. Run on a stand-in for the page, as
// bin/test-student-modules.php runs its harness; the harness prints each scenario.
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/mentor-checker-run.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/mentor-checker.js' ) . ' 2>&1',
		array( 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status  = proc_close( $process );
	$ran     = 0;
	$differ  = 0;
	$summary = null;

	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) ) {
			++$ran;
			++$total;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			++$total;
			++$differ;
			++$fail;
			echo $line . "\n";
		} elseif ( 0 === strpos( $line, '       ' ) ) {
			echo $line . "\n";
		} elseif ( '' !== trim( $line ) ) {
			if ( preg_match( '/^(\d+) scenarios, (\d+) differ$/', trim( $line ), $counts ) ) {
				$summary = array( (int) $counts[1], (int) $counts[2] );
			}

			echo '     ' . $line . "\n";
		}
	}

	ck( 'the script ran scenarios', $ran > 0, true );
	ck( 'and its own summary counts the scenarios and the failures shown above', $summary, array( $ran, $differ ) );
	ck( 'and node ended with a status of 0, or of 1 when a scenario differed', $status, $differ ? 1 : 0 );
}

echo "\n=== Where the mentors come from ===\n";

reset_world();
WPCPM_Mentor_Application::$selected = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
WPCPM_Airtable::$fail_read = true;
WPCPM_Settings::$connected = false;
$unread                    = queued();

ck( 'Airtable is not asked for its mentors while it is not connected, and nothing is kept as an error', array( count( $unread['queue'] ), $unread['airtable_error'], WPCPM_Mentor_Checker_Runner::get_last_run()['airtable_error'] ), array( 1, '', '' ) );

WPCPM_Settings::$connected = true;
WPCPM_Settings::$values    = array( 'checker_skip_airtable' => true );
$stopped                   = queued();

ck( 'nor once Stop checking mentors in Airtable is ticked', array( count( $stopped['queue'] ), $stopped['airtable_error'] ), array( 1, '' ) );

WPCPM_Settings::$values = array();
WPCPM_Mentor_Application::$selected = array();
$nothing = queued();

ck( 'with no application selected, an Airtable read that fails is the answer, as it was when Airtable was the only source', array( is_wp_error( $nothing ), is_wp_error( $nothing ) ? $nothing->get_error_message() : '' ), array( true, 'Airtable is out of reach.' ) );

WPCPM_Airtable::$fail_read = false;
WPCPM_Airtable::$records   = array();
$empty                     = queued();

ck( 'and with nothing to check from either source the run is empty, not an error', array( is_wp_error( $empty ), $empty['total'], $empty['queue'] ), array( false, 0, array() ) );

reset_world();
WPCPM_Mentor_Application::$selected = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Airtable::$fail_read          = true;
$_POST                              = array( 'nonce' => 'n' );
$started                            = ajax( 'ajax_start_run' );

ck( 'the page\'s run starts on the site\'s applications, answers how many there are and names nobody, and keeps why Airtable\'s mentors were left out',
	array( $started->ok, array_keys( $started->data ), $started->data['total'], WPCPM_Mentor_Checker_Runner::get_last_run()['airtable_error'] ),
	array( true, array( 'run_id', 'total' ), 1, 'Airtable is out of reach.' ) );

reset_world();
ck( 'the tool\'s configuration says whether Airtable\'s mentors are stopped, and the tool keeps no setting on a screen of its own',
	array( WPCPM_Mentor_Checker::config()['skip_airtable'], ( new WPCPM_Mentor_Checker() )->settings_keys() ),
	array( false, array() ) );
WPCPM_Settings::$values = array( 'checker_skip_airtable' => true );
ck( 'ticked, it reads true', WPCPM_Mentor_Checker::config()['skip_airtable'], true );

// The tool's one-line description, on the Tools screen, says what its screen's lede says: Airtable's
// mentors are checked only until the box that stops them is ticked.
reset_world();
ck( 'the tool\'s description says Airtable\'s mentors are checked until Stop checking mentors in Airtable is ticked',
	( new WPCPM_Mentor_Checker() )->description(),
	'Checks every mentor application approved on this site, and, until Stop checking mentors in Airtable is ticked, every mentor whose Airtable status is "' . WPCPM_Mentor_Checker::config()['source_status'] . '", against their WordPress.org profile. An applicant who has completed "' . WPCPM_Mentor_Checker::config()['course_title'] . '" is made a mentor on this site, and an Airtable mentor is moved to "' . WPCPM_Mentor_Checker::config()['target_status'] . '".' );

reset_world();
WPCPM_Mentor_Application::$selected      = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example' );
WPCPM_Settings::$values                  = array( 'checker_cron_promotes' => false );
$GLOBALS['doing_cron']                   = true;
WPCPM_Mentor_Checker_Runner::run_cron();
$GLOBALS['doing_cron'] = false;

ck( 'a daily check that only reports makes nobody a mentor, and the application\'s look is still kept', array( WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Application::$checked ), array( array(), array( array( 502, 'completed' ) ) ) );

reset_world();
WPCPM_Mentor_Application::$selected = array( 502 => array( 'name' => 'Bo Example', 'handle' => '', 'selected_at' => 300 ) );
$noted = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );

ck( 'an application with no WordPress.org username is looked up as none: its look is kept, it is a problem to look at, and nobody is made a mentor',
	array( WPCPM_Mentor_Application::$checked, WPCPM_Mentor_Activation::$calls, $noted['rows'][0]['profile'], $noted['summary']['problems'] ), array( array( array( 502, 'not_completed' ) ), array(), '', 0 ) );

echo "\n=== The Slack line, beside the others ===\n";

reset_world();
WPCPM_Mentor_Checker_Slack::forget();
promoted( 'one' );
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'app-502', 'name' => 'Bo Example', 'profile' => 'https://profiles.wordpress.org/bo-example/', 'source' => 'site' ) );
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'recMENTOR00000003', 'name' => 'Mentor Three', 'profile' => 'mentor-three', 'source' => 'airtable' ) );
WPCPM_WPorg_Profile::$slack = array( 'bo-example' => 'bo.example' );
WPCPM_Mentor_Checker_Slack::flush();

ck( 'a site entry keeps where it came from, any other source is none, and the message ends only a site entry\'s line with it, after the Slack name',
	array( array_column( WPCPM_Mentor_Checker_Slack::waiting(), 'source' ), count( $GLOBALS['posted'] ), explode( "\n", texts()[0] ) ),
	array(
		array(),
		1,
		array(
			'<!channel> 3 mentors were moved to Active. Please add them to #mentors:',
			'• Mentor One - <https://profiles.wordpress.org/mentor-one/|@mentor-one>',
			'• Bo Example - <https://profiles.wordpress.org/bo-example/|@bo-example> - Slack: `bo.example` - from an application on the site',
			'• Mentor Three - <https://profiles.wordpress.org/mentor-three/|@mentor-three>',
			'Promoted by Ada Admin.',
		),
	) );

reset_world();
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'app-502', 'name' => 'Bo Example', 'profile' => 'bo-example', 'source' => 'site' ) );
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'recMENTOR00000003', 'name' => 'Mentor Three', 'profile' => 'mentor-three', 'source' => 'airtable' ) );
WPCPM_Mentor_Checker_Slack::record( array( 'id' => 'recMENTOR00000004', 'name' => 'Mentor Four', 'profile' => 'mentor-four' ) );

ck( 'recorded, a site entry\'s source is kept in its row and read back, and a record promoted in Airtable has none',
	array_column( WPCPM_Mentor_Checker_Slack::waiting(), 'source', 'record_id' ), array( 'app-502' => 'site', 'recMENTOR00000003' => '', 'recMENTOR00000004' => '' ) );

echo "\n=== With the setting off and nothing frozen, as it was ===\n";

/**
 * The world the next checks share: one application selected on the site and two Airtable mentors, the
 * application and the first Airtable mentor with the course on their profiles.
 */
function checker_world() {
	reset_world();
	WPCPM_Mentor_Application::$selected      = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
	WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example', 'di-example' );
	WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
	WPCPM_Airtable::mentor( 'recVETTED00000002', 'Ed Example', 'ed-example' );
}

/**
 * A result row, as the screen reads it.
 *
 * @param array $row A row.
 * @return array
 */
function row_read( array $row ) {
	return array( $row['record_id'], $row['action'], $row['action_note'], $row['status'] );
}

/**
 * Everything a call did: its answer, every Airtable request, the statuses in Airtable, the activations,
 * the looks kept on applications, the Slack messages, the actions fired and the options written.
 *
 * @param mixed $answer What the call answered, read.
 * @return array
 */
function what_happened( $answer ) {
	return array(
		'answer'      => $answer,
		'requests'    => WPCPM_Airtable::$requests,
		'statuses'    => array_map(
			function ( $record ) {
				return $record['fields']['Status'];
			},
			WPCPM_Airtable::$records
		),
		'activations' => WPCPM_Mentor_Activation::$calls,
		'checked'     => WPCPM_Mentor_Application::$checked,
		'posted'      => texts(),
		'fired'       => $GLOBALS['fired'],
		'options'     => array_keys( $GLOBALS['opts'] ),
	);
}

/**
 * What a promoting run, a Promote by key, a press for one row and the daily check do, each from the same world.
 *
 * @return array
 */
function off_recording() {
	$recording = array();

	checker_world();
	$run                  = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
	$recording['run_all'] = what_happened( array( array_map( 'row_read', $run['rows'] ), $run['summary'], $run['airtable_error'] ) );

	checker_world();
	$recording['verify_and_promote'] = what_happened( row_read( ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'recVETTED00000001' ) ) );

	checker_world();
	$pressed            = press( array( 'recVETTED00000001' ) );
	$recording['press'] = what_happened( array( $pressed['why'], row_read( $pressed['rows'][0] ) ) );

	checker_world();
	$GLOBALS['doing_cron'] = true;
	WPCPM_Mentor_Checker_Runner::run_cron();
	$GLOBALS['doing_cron'] = false;
	$recording['run_cron'] = what_happened( null );

	return $recording;
}

// Taken on the code before the site could keep the record, and pinned whole.
$moved_by      = "<!channel> 1 mentor was moved to Active. Please add them to #mentors:\n\u{2022} Di Example - <https://profiles.wordpress.org/di-example/|@di-example>\nPromoted by ";
$moved_one     = array( 'recVETTED00000001', 'promoted', 'Moved from "Vetted - positive" to "Active".', 'Active' );
$statuses_then = array( 'recVETTED00000001' => 'Active', 'recVETTED00000002' => 'Vetted - positive' );
$read_and_move = array( array( 'get_record', 'recVETTED00000001' ), array( 'get_record', 'recVETTED00000001' ), array( 'update_records', array( 'recVETTED00000001' ) ) );
$run_requests  = array( array( 'fetch_all', 'tblMENTORS0000000' ), array( 'get_record', 'recVETTED00000001' ), array( 'update_records', array( 'recVETTED00000001' ) ) );
$run_summary   = array( 'checked' => 3, 'completed' => 2, 'eligible' => 0, 'waiting' => 0, 'promoted' => 1, 'activated' => 1, 'skipped' => 0, 'failed' => 0, 'problems' => 0 );
$off_pinned    = array(
	'run_all'            => array(
		'answer'      => array(
			array(
				array( 'app-502', 'activated', 'Made a mentor on this site.', 'Made a mentor' ),
				$moved_one,
				array( 'recVETTED00000002', 'none', '', 'Vetted - positive' ),
			),
			$run_summary,
			'',
		),
		'requests'    => $run_requests,
		'statuses'    => $statuses_then,
		'activations' => array( array( 502, 7 ) ),
		'checked'     => array( array( 502, 'completed' ) ),
		'posted'      => array( $moved_by . 'Ada Admin.' ),
		'fired'       => array(),
		'options'     => array( 'wpcpm_checker_last_run', 'wpcpm_checker_slack_last' ),
	),
	'verify_and_promote' => array(
		'answer'      => $moved_one,
		'requests'    => $read_and_move,
		'statuses'    => $statuses_then,
		'activations' => array(),
		'checked'     => array(),
		'posted'      => array(),
		'fired'       => array(),
		'options'     => array( 'wpcpm_checker_slack_pending_recVETTED00000001' ),
	),
	'press'              => array(
		'answer'      => array( '', $moved_one ),
		'requests'    => $read_and_move,
		'statuses'    => $statuses_then,
		'activations' => array(),
		'checked'     => array(),
		'posted'      => array( $moved_by . 'Ada Admin.' ),
		'fired'       => array(),
		'options'     => array( 'wpcpm_checker_slack_last' ),
	),
	'run_cron'           => array(
		'answer'      => null,
		'requests'    => $run_requests,
		'statuses'    => $statuses_then,
		'activations' => array( array( 502, 0 ) ),
		'checked'     => array( array( 502, 'completed' ) ),
		'posted'      => array( $moved_by . 'the daily check.' ),
		'fired'       => array( 'wpcpm_checker_cron_completed' ),
		'options'     => array( 'wpcpm_checker_daily', 'wpcpm_checker_last_run', 'wpcpm_checker_slack_last' ),
	),
);

ck( 'with the setting off and nothing frozen, a promoting run, a Promote by key, a press for one row and the daily check do what they did before the site kept the record: every Airtable request, status, activation, look, message, action and option',
	off_recording(),
	$off_pinned );

echo "\n=== Once the site keeps the record ===\n";

/**
 * The setting on or off, in the stand-in's settings.
 *
 * @param bool $on Whether the site keeps the record.
 */
function site_keeps( $on ) {
	WPCPM_Settings::$values = array_merge( WPCPM_Settings::$values, array( 'people_on_site' => $on ) );
}

/**
 * An answer read: a refusal's code and words, or a row as the screen reads it.
 *
 * @param mixed $answer What a call answered.
 * @return array
 */
function answer_read( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : row_read( $answer );
}

$site_read = 'The site keeps the students\' and mentors\' record since the switch. Nothing was read.';

checker_world();
site_keeps( true );
$site_run = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );

ck( 'a promoting run reads the site\'s applications only: no Airtable request, the application made a mentor, and its row the one row',
	array( WPCPM_Airtable::$requests, array_map( 'row_read', $site_run['rows'] ), WPCPM_Mentor_Activation::$calls, $site_run['airtable_error'] ),
	array( array(), array( array( 'app-502', 'activated', 'Made a mentor on this site.', 'Made a mentor' ) ), array( array( 502, 7 ) ), '' ) );

$keys = array(
	'an imported mentor\'s Airtable ID' => 'recMNT00000000001',
	'a mentor record\'s key'            => 'mntSITE0000000001',
	'an application\'s key, padded'     => ' app-502 ',
	'nonsense'                          => 'nonsense',
);
$refused = array();

foreach ( $keys as $which => $key ) {
	checker_world();
	site_keeps( true );
	$refused[ $which ] = array( answer_read( ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( $key ) ), WPCPM_Airtable::$requests, WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Checker_Profile::$cache_used, array_keys( $GLOBALS['opts'] ) );
}

ck( 'Promote by a key that is not an application\'s is refused with the site\'s sentence before anything is read: no Airtable request, no profile read, no activation, nothing stored',
	$refused,
	array_fill_keys( array_keys( $keys ), array( array( 'wpcpm_sync_site_mode', $site_read ), array(), array(), null, array() ) ) );
ck( 'the sentence is the students sync\'s own, read from it', $site_read, WPCPM_Students_Sync::site_read_line() );

checker_world();
site_keeps( true );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => gmmktime( 2, 5, 0, 12, 28, 2026 ) ) );
$stamped = ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'recMNT00000000001' );

ck( 'once the switch\'s seventh step is stamped, the sentence says since when, in the UTC form',
	answer_read( $stamped ),
	array( 'wpcpm_sync_site_mode', "The site keeps the students' and mentors' record since Monday 28 December, 02:05\u{00A0}UTC. Nothing was read." ) );

checker_world();
site_keeps( true );
$made = ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( 'app-502' );

ck( 'Promote by an application\'s key makes the mentor through the activation, with no Airtable request',
	array( answer_read( $made ), WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests ),
	array( array( 'app-502', 'activated', 'Made a mentor on this site.', 'Made a mentor' ), array( array( 502, 7 ) ), array() ) );

checker_world();
site_keeps( true );
$kept_promote = ( new WPCPM_Mentor_Checker_Runner() )->promote( 'recVETTED00000001' );

ck( 'promote() of an Airtable mentor is refused with the site\'s sentence, before Airtable is read',
	array( answer_read( $kept_promote ), WPCPM_Airtable::$requests, WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'], array_keys( $GLOBALS['opts'] ) ),
	array( array( 'wpcpm_sync_site_mode', $site_read ), array(), 'Vetted - positive', array() ) );

checker_world();
site_keeps( true );
$pressed = press( array( 'recVETTED00000001', 'mntSITE0000000001', 'app-502' ) );

ck( 'a press that names an Airtable ID or a mentor record\'s key is refused for it with the site\'s sentence, promoting nobody and asking Airtable nothing; an application\'s key beside them makes the mentor',
	array( array_column( $pressed['rows'], 'action_note' ), array_column( $pressed['rows'], 'action' ), WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'] ),
	array( array( $site_read, $site_read, 'Made a mentor on this site.' ), array( 'failed', 'failed', 'activated' ), array( array( 502, 7 ) ), array(), 'Vetted - positive' ) );

checker_world();
site_keeps( true );
$_POST   = array( 'nonce' => 'n', 'apply' => '1' );
$started = ajax( 'ajax_start_run' );

ck( 'the page\'s run starts on the site\'s applications alone, with no Airtable request, and only reads, whatever is posted',
	array( $started->ok, $started->data['total'], WPCPM_Mentor_Checker_Runner::get_last_run()['apply'], WPCPM_Airtable::$requests ),
	array( true, 1, false, array() ) );

checker_world();
site_keeps( true );
$GLOBALS['doing_cron'] = true;
WPCPM_Mentor_Checker_Runner::run_cron();
$GLOBALS['doing_cron'] = false;

ck( 'the daily check runs as before on the site\'s applications, asks Airtable nothing, and says it completed',
	array( WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, $GLOBALS['fired'] ),
	array( array( array( 502, 0 ) ), array(), array( 'wpcpm_checker_cron_completed' ) ) );

// What the Tools card says, and a press for everyone ready after a run made before the switch, whose rows are then stored:
// one mentor of Airtable's waiting, one application waiting and one made a mentor with an Airtable row refused.
$card_site = array();

foreach ( array( 'off' => false, 'site' => true ) as $which => $on ) {
	checker_world();
	site_keeps( $on );
	WPCPM_Settings::$connected = false;
	$description               = ( new WPCPM_Mentor_Checker() )->description();
	$unconnected               = ( new WPCPM_Mentor_Checker() )->status_line();
	WPCPM_Settings::$connected = true;

	$GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ] = array(
		'run_id'         => 'old',
		'started'        => 100,
		'finished'       => 200,
		'airtable_error' => 'Airtable is out of reach.',
		'rows'           => array(
			array( 'record_id' => 'recVETTED00000001', 'name' => 'Old Example', 'state' => 'completed', 'completed' => true, 'action' => 'eligible', 'action_note' => 'Ready to move to Active.' ),
			array( 'record_id' => 'recVETTED00000002', 'name' => 'Same Example', 'state' => 'completed', 'completed' => true, 'action' => 'skipped', 'action_note' => 'Already Active in Airtable; left unchanged.' ),
			array( 'record_id' => 'app-502', 'name' => 'Bo Example', 'state' => 'completed', 'completed' => true, 'action' => 'eligible', 'action_note' => 'Ready to be made a mentor.' ),
			array( 'record_id' => 'app-503', 'name' => 'Cy Example', 'state' => 'completed', 'completed' => true, 'action' => 'activated', 'action_note' => 'Made a mentor on this site. The Airtable row could not be written.' ),
		),
	);

	$ran                 = ( new WPCPM_Mentor_Checker() )->status_line();
	$stored              = $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::RESULT_KEY ];
	$all                 = press();
	$card_site[ $which ] = array( $description, $unconnected, $ran, array_column( $all['rows'], 'record_id' ), array_column( $stored['rows'], 'record_id' ) );
}

$_POST = array();
$ids   = array( 'recVETTED00000001', 'recVETTED00000002', 'app-502', 'app-503' );

ck( 'with the setting off the card is as it was: both sources in the description, Airtable\'s mentors not checked while it is not connected, and every row of the last run counted and promoted',
	array( $card_site['off'][0] === ( new WPCPM_Mentor_Checker() )->description(), array_slice( $card_site['off'], 1 ) ),
	array( false, array( 'Airtable is not connected: the applications approved on this site are checked, and Airtable\'s mentors are not.', 'Last run 5 mins ago: 4 checked, 2 awaiting promotion.', array( 'recVETTED00000001', 'app-502' ), $ids ) ) );
ck( 'in site mode the card names the applications alone, says nothing of a connection, and counts and promotes the applications of a run made before, which stays stored as it was',
	$card_site['site'],
	array(
		'Looks up everyone whose mentor application is approved on their WordPress.org profile. Anyone who has completed "' . WPCPM_Mentor_Checker::config()['course_title'] . '" can be made a mentor on this site.',
		'Never run.',
		'Last run 5 mins ago: 2 checked, 1 awaiting promotion.',
		array( 'app-502' ),
		$ids,
	) );
ck( 'and none of it says Airtable', substr_count( implode( ' ', array_slice( $card_site['site'], 0, 3 ) ), 'Airtable' ), 0 );

echo "\n=== While the record is frozen for the move ===\n";

/**
 * The record frozen until Monday 28 December, 02:00 UTC, as `WPCPM_People_Freeze::on()` stores it.
 */
function freeze_record() {
	$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array(
		'since' => gmmktime( 0, 5, 0, 12, 28, 2026 ),
		'until' => gmmktime( 2, 0, 0, 12, 28, 2026 ),
		'by'    => 7,
		'moved' => 0,
	);
}

$card_line = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";

checker_world();
freeze_record();

ck( 'the freeze\'s line, read from the freeze, is its card line', WPCPM_People_Freeze::card_line(), $card_line );

$frozen_cron = array();

foreach ( array( 'with the setting off' => false, 'with it on' => true ) as $which => $on ) {
	checker_world();
	site_keeps( $on );
	freeze_record();
	$GLOBALS['doing_cron'] = true;
	WPCPM_Mentor_Checker_Runner::run_cron();
	$GLOBALS['doing_cron']  = false;
	$frozen_cron[ $which ] = array( $GLOBALS['fired'], WPCPM_Airtable::$requests, WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Application::$checked, $GLOBALS['posted'], array_keys( $GLOBALS['opts'] ) );
}

ck( 'the daily check does nothing at all, fires neither of its actions, asks Airtable nothing, looks at no profile, sends nothing and stores no run',
	$frozen_cron,
	array_fill_keys( array( 'with the setting off', 'with it on' ), array( array(), array(), array(), array(), array(), array( WPCPM_People_Freeze::OPT ) ) ) );

$frozen_presses = array();
$want_frozen    = array();

foreach ( array( 'with the setting off' => false, 'with it on' => true ) as $state => $on ) {
	foreach ( array( 'recVETTED00000001', 'mntSITE0000000001', 'app-502', 'nonsense' ) as $key ) {
		checker_world();
		site_keeps( $on );
		freeze_record();
		$sent                                  = press( array( $key ) );
		$frozen_presses[ $state . ' ' . $key ] = array( $sent['rows'], $sent['left'], $sent['why'], WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, $GLOBALS['posted'], WPCPM_Mentor_Checker_Profile::$cache_used, WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'] );
		$want_frozen[ $state . ' ' . $key ]    = array( array(), array( $key ), $card_line, array(), array(), array(), null, 'Vetted - positive' );
	}
}

ck( 'a press for one row, whatever its key and whatever the setting, gives it back with the freeze\'s line: nobody promoted, nothing read, nothing sent',
	$frozen_presses,
	$want_frozen );

$frozen_all = array();

foreach ( array( 'with the setting off' => false, 'with it on' => true ) as $state => $on ) {
	checker_world();
	site_keeps( $on );
	( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
	freeze_record();
	WPCPM_Airtable::$requests = array();
	$sent                     = press();
	$frozen_all[ $state ]     = array( $sent['rows'], count( $sent['left'] ), $sent['why'], WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, $GLOBALS['posted'], WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'] );
}

ck( 'a press for everyone ready gives them all back with the freeze\'s line, whatever the setting: nobody promoted, nothing read, nothing sent',
	$frozen_all,
	array(
		'with the setting off' => array( array(), 2, $card_line, array(), array(), array(), 'Vetted - positive' ),
		'with it on'           => array( array(), 1, $card_line, array(), array(), array(), 'Vetted - positive' ),
	) );

checker_world();
freeze_record();
$_POST  = array( 'nonce' => 'n' );
$looked = ajax( 'ajax_start_run' );

ck( 'the page\'s run still starts, since it only reads',
	array( $looked->ok, $looked->data['total'], WPCPM_Mentor_Checker_Runner::get_last_run()['apply'] ),
	array( true, 3, false ) );

$frozen_keys = array();

foreach ( array( 'with the setting off' => false, 'with it on' => true ) as $state => $on ) {
	foreach ( array( 'recMNT00000000001', 'mntSITE0000000001', 'app-502' ) as $key ) {
		checker_world();
		site_keeps( $on );
		freeze_record();
		$frozen_keys[ $state . ' verify_and_promote ' . $key ] = array( answer_read( ( new WPCPM_Mentor_Checker_Runner() )->verify_and_promote( $key ) ), WPCPM_Airtable::$requests, WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Checker_Profile::$cache_used );
	}

	checker_world();
	site_keeps( $on );
	freeze_record();
	$frozen_keys[ $state . ' promote' ] = array( answer_read( ( new WPCPM_Mentor_Checker_Runner() )->promote( 'recVETTED00000001' ) ), WPCPM_Airtable::$requests, WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Checker_Profile::$cache_used );
}

ck( 'Promote by key and promote() answer wpcpm_people_frozen with the freeze\'s line before anything is read, whatever the key and the setting',
	$frozen_keys,
	array_fill_keys( array_keys( $frozen_keys ), array( array( 'wpcpm_people_frozen', $card_line ), array(), array(), null ) ) );

// A run that began before the freeze: the freeze is written while its first row, an application, is being
// made a mentor, so the activation answers `frozen` and the Airtable mentor after it is refused by promote().
checker_world();
WPCPM_Mentor_Activation::$during = 'freeze_record';
WPCPM_Mentor_Activation::$answer = array( 'outcome' => 'frozen', 'user_id' => 0, 'airtable' => '', 'message' => $card_line );
$GLOBALS['doing_cron']           = true;
WPCPM_Mentor_Checker_Runner::run_cron();
$GLOBALS['doing_cron'] = false;
$caught                = WPCPM_Mentor_Checker_Runner::get_last_run();

ck( 'a daily run already going when the freeze begins reports each row it could not finish as failed, with the freeze\'s line, counts them, and promotes nobody',
	array( array_map( 'row_read', $caught['rows'] ), WPCPM_Mentor_Checker_Runner::summarize( $caught['rows'] )['failed'], WPCPM_Airtable::$requests, WPCPM_Airtable::$records['recVETTED00000001']['fields']['Status'], $GLOBALS['posted'], $GLOBALS['fired'] ),
	array(
		array(
			array( 'app-502', 'failed', $card_line, 'Approved on this site' ),
			array( 'recVETTED00000001', 'failed', $card_line, 'Vetted - positive' ),
			array( 'recVETTED00000002', 'none', '', 'Vetted - positive' ),
		),
		2,
		array( array( 'fetch_all', 'tblMENTORS0000000' ) ),
		'Vetted - positive',
		array(),
		array( 'wpcpm_checker_cron_completed' ),
	) );

echo "\n=== The views rebuilt once for a run ===\n";

/*
 * Once the site keeps the record, every mentor made rebuilds that person's views, and each rebuild scans the
 * record: a run, a page's batch and a press make their changes inside one `WPCPM_People_Views::batch()`,
 * so the views are rebuilt once after them. Each scenario runs first while the views class is not loaded, then
 * with a stand-in whose `batch()` keeps how deep each entry was and how many activations happened inside it,
 * and runs the work, throwing on what it throws, as the real one does.
 */

/**
 * One of the four calls that make many changes, from the same world, its answer read whole.
 *
 * @param string $which `run_all`, `process_batch`, `press` or `thrown`.
 * @return mixed
 */
function batch_scenario( $which ) {
	checker_world();

	if ( 'run_all' === $which ) {
		$run = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );

		return array( $run, WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, texts() );
	}

	if ( 'process_batch' === $which ) {
		$runner = new WPCPM_Mentor_Checker_Runner();
		$start  = $runner->start( true );

		return array( $runner->process_batch( $start['run_id'], 0 ), WPCPM_Mentor_Activation::$calls );
	}

	if ( 'press' === $which ) {
		( new WPCPM_Mentor_Checker_Runner() )->run_all( false );

		// The run that found the rows eligible is not what is counted.
		if ( class_exists( 'WPCPM_People_Views' ) ) {
			WPCPM_People_Views::$entries = array();
			WPCPM_People_Views::$made    = array();
		}

		return array( press(), WPCPM_Mentor_Activation::$calls, WPCPM_Airtable::$requests, texts() );
	}

	WPCPM_Mentor_Activation::$during = function () {
		throw new RuntimeException( 'The request died while the mentor was made.' );
	};

	try {
		( new WPCPM_Mentor_Checker_Runner() )->run_all( true );

		return 'nothing thrown';
	} catch ( RuntimeException $thrown ) {
		return array( get_class( $thrown ), $thrown->getMessage(), WPCPM_Mentor_Activation::$calls );
	}
}

$without_views = array();

foreach ( array( 'run_all', 'process_batch', 'press', 'thrown' ) as $which ) {
	$without_views[ $which ] = batch_scenario( $which );
}

ck( 'without the views class every call runs as it did, a throw coming out of the run', array( class_exists( 'WPCPM_People_Views' ), $without_views['thrown'] ), array( false, array( 'RuntimeException', 'The request died while the mentor was made.', array( array( 502, 7 ) ) ) ) );

if ( ! class_exists( 'WPCPM_People_Views' ) ) {
	/** The views' batch: each entry's depth, the activations made inside each, and the work run. */
	final class WPCPM_People_Views {
		public static $entries = array();
		public static $made    = array();
		public static $depth   = 0;

		public static function batch( callable $work ) {
			self::$entries[] = self::$depth;
			$before          = count( WPCPM_Mentor_Activation::$calls );
			++self::$depth;

			try {
				return $work();
			} finally {
				--self::$depth;
				self::$made[] = count( WPCPM_Mentor_Activation::$calls ) - $before;
			}
		}

		public static function account_keys_for( $user_id, $profiles = true ) {
			return array();
		}
	}
}

/**
 * One scenario with the stand-in counting from nothing.
 *
 * @param string $which The scenario's name.
 * @return array The entries' depths, the activations made inside each (innermost first), and the depth after.
 */
function batch_seen( $which ) {
	WPCPM_People_Views::$entries = array();
	WPCPM_People_Views::$made    = array();
	WPCPM_People_Views::$depth   = 0;
	$answer                      = batch_scenario( $which );

	return array( $answer, WPCPM_People_Views::$entries, WPCPM_People_Views::$made, WPCPM_People_Views::$depth );
}

$seen_run = batch_seen( 'run_all' );

ck( 'a promoting run enters batch() once around its loop, and once more inside it for each of its three batches of one, and the mentor is made inside the outermost; its answer, requests and message are as without the views',
	array_slice( $seen_run, 1 ),
	array( array( 0, 1, 1, 1 ), array( 1, 0, 0, 1 ), 0 ) );
ck( '   the run answers the same', $seen_run[0], $without_views['run_all'] );

$seen_batch = batch_seen( 'process_batch' );

ck( 'a screen\'s batch enters batch() once, the mentor made inside it, and answers the same',
	array( array_slice( $seen_batch, 1 ), $seen_batch[0] === $without_views['process_batch'] ),
	array( array( array( 0 ), array( 1 ), 0 ), true ) );

$seen_all = batch_seen( 'press' );

ck( 'a press enters batch() once, the mentor made inside it, and answers, asks and sends the same',
	array( WPCPM_People_Views::$entries, WPCPM_People_Views::$made, $seen_all[0] === $without_views['press'] ),
	array( array( 0 ), array( 1 ), true ) );

$seen_throw = batch_seen( 'thrown' );

ck( 'a throw inside the work comes out of the run as it did, through both batches, which are left',
	array( $seen_throw[0], $seen_throw[1], $seen_throw[3] ),
	array( $without_views['thrown'], array( 0, 1 ), 0 ) );
ck( 'and the off recording is unchanged with the views class there', off_recording(), $off_pinned );

echo "\n=== A run and a press ask the freeze afresh before each mentor they write ===\n";

/*
 * A real request keeps a copy of each option it read: one that read "not frozen" goes on being told so by
 * `WPCPM_People_Freeze::holds()`. A run and a press for several people write one mentor after another, so each asks the
 * freeze's own row (`holds_fresh()`) before each write. Each scenario keeps the request's copies
 * (`$GLOBALS['request_copies']`), the activation asks the freeze as the plugin's own does, and another request writes
 * the freeze straight into the table while the first application is made a mentor; the ending is compared with the
 * ending the same freeze gives a run that sees it.
 */

/** What a row the freeze refused says when the site could not read whether the record is frozen. */
const UNCHECKED_LINE = 'Not changed: the site could not check whether the record is frozen for the move. The next run tries again.';

/**
 * A line as an ending holds it: in a JSON string, and drawn into a row's HTML.
 *
 * @param string $line The line.
 * @return string[]
 */
function unfrozen_forms( $line ) {
	return array( trim( json_encode( $line ), '"' ), trim( json_encode( esc_html( $line ) ), '"' ) );
}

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

/** Two applications and three Airtable mentors, every one's course shown, the activation asking the freeze. */
function freeze_checker_world() {
	reset_world();
	WPCPM_Mentor_Application::$selected      = array(
		501 => array( 'name' => 'Ana Invented', 'handle' => 'ana-invented', 'selected_at' => 100 ),
		502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ),
	);
	WPCPM_Mentor_Checker_Profile::$completed = array( 'ana-invented', 'bo-example', 'di-example', 'ed-example', 'fay-example' );
	WPCPM_Airtable::mentor( 'recVETTED00000001', 'Di Example', 'https://profiles.wordpress.org/di-example/' );
	WPCPM_Airtable::mentor( 'recVETTED00000002', 'Ed Example', 'ed-example' );
	WPCPM_Airtable::mentor( 'recVETTED00000003', 'Fay Example', 'fay-example' );
	WPCPM_Mentor_Activation::$asks_freeze = true;
}

/**
 * A run that applies, or a press for everyone ready after a run that only checked, from the same world.
 *
 * @param string $which  `run_all` or `press`.
 * @param string $when   `never`; `behind`, the freeze written into the table while the first application is made a
 *                       mentor; `before`, written after the request read "not frozen", before the call.
 * @param bool   $copies Whether the request keeps its copies of the options, as a real one does.
 * @param bool   $fail   Whether the read of the freeze's row fails.
 * @return array{ending: string, reads: int, others: string[], first: bool, activations: array, writes: array}
 */
function checker_with_freeze( $which, $when, $copies, $fail = false ) {
	freeze_checker_world();

	if ( 'press' === $which ) {
		( new WPCPM_Mentor_Checker_Runner() )->run_all( false );
		WPCPM_Airtable::$requests            = array();
		WPCPM_Mentor_Application::$checked   = array();
		WPCPM_WPorg_Profile::$looked         = array();
	}

	$GLOBALS['copies']           = array();
	$GLOBALS['request_copies']   = $copies;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['wpdb_fail_read']   = $fail ? WPCPM_People_Freeze::OPT : null;

	// The request read the freeze once already, as every page it drew did.
	$first = WPCPM_People_Freeze::holds();

	if ( 'before' === $when ) {
		freeze_record();
	}

	WPCPM_Mentor_Activation::$during = 'behind' === $when ? static function () {
		freeze_record();
		WPCPM_Mentor_Activation::$during = null;
	} : null;

	if ( 'run_all' === $which ) {
		$run    = ( new WPCPM_Mentor_Checker_Runner() )->run_all( true );
		$answer = array( array_map( 'row_read', $run['rows'] ), $run['summary'] );
	} else {
		$answer = array( press() );
	}

	// Why each person refused was, in the order refused: the note of the run's rows, or the one reason the press gives
	// for all it hands back.
	$notes = array();

	if ( 'press' === $which ) {
		$notes = array_fill( 0, count( $answer[0]['left'] ), $answer[0]['why'] );
	} else {
		foreach ( $answer[0] as $row ) {
			if ( 'failed' === $row[1] ) {
				$notes[] = $row[2];
			}
		}
	}

	WPCPM_Mentor_Activation::$during = null;
	$GLOBALS['request_copies']       = false;
	$GLOBALS['wpdb_fail_read']       = null;
	$apart                           = freeze_reads_apart( $GLOBALS['wpdb']->statements );
	$stored                          = WPCPM_Mentor_Checker_Runner::get_last_run();

	// The freeze is another request's write, not the call's.
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );

	$happened                        = what_happened( $answer );
	$happened['stored']              = array_map( 'row_read', isset( $stored['rows'] ) ? $stored['rows'] : array() );
	$happened['looked']              = WPCPM_WPorg_Profile::$looked;

	return array(
		'ending'      => json_encode( $happened ),
		'notes'       => $notes,
		'reads'       => $apart[0],
		'others'      => $apart[1],
		'first'       => $first,
		'activations' => WPCPM_Mentor_Activation::$calls,
		'writes'      => array_values(
			array_filter(
				WPCPM_Airtable::$requests,
				function ( $request ) {
					return 'fetch_all' !== $request[0];
				}
			)
		),
		'rows'        => $answer,
	);
}

ck(
	'the reads of the freeze\'s row are counted apart, and that statement alone: another read beside it is kept',
	freeze_reads_apart( array( FREEZE_READ, "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'", FREEZE_READ ) ),
	array( 2, array( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freezer'" ) )
);

foreach ( array( 'a run that applies' => 'run_all', 'a press for everyone ready' => 'press' ) as $what => $which ) {
	$seen   = checker_with_freeze( $which, 'behind', false );
	$behind = checker_with_freeze( $which, 'behind', true );
	ck(
		"$what: the freeze begun behind the request's back while the first application is made a mentor: the request had read \"not frozen\", the first is made, nobody after it, nothing read of Airtable or written for them, and it ends as one that sees the freeze ends, the freeze's line in each refused row",
		array( $behind['first'], $behind['activations'], $behind['writes'], $behind['ending'] ),
		array( false, array( array( 502, 7 ) ), array(), $seen['ending'] )
	);
	ck( "$what: and the freeze's row was read twice, before the first and before the second", array( $behind['reads'], $behind['others'] ), array( 2, array() ) );

	$never_copies = checker_with_freeze( $which, 'never', true );
	$never_plain  = checker_with_freeze( $which, 'never', false );
	ck(
		"$what: never frozen, keeping its copies it makes both mentors, promotes the three, and reads, writes, sends and stores exactly what one that keeps none does, with one read of the freeze's row a mentor written",
		array( count( $never_copies['activations'] ), count( $never_copies['writes'] ), $never_copies['ending'] === $never_plain['ending'], $never_copies['reads'], $never_copies['others'] ),
		array( 2, 'run_all' === $which ? 6 : 9, true, 5, array() )
	);

	ck( "$what: each mentor the freeze refused says why, in the freeze's own line, letter for letter", $behind['notes'], array_fill( 0, 4, $card_line ) );

	$failed = checker_with_freeze( $which, 'never', true, true );
	$before = checker_with_freeze( $which, 'before', true );
	ck(
		"$what: the read of the freeze's row failing with no freeze: nobody made or promoted, nothing read of Airtable or written, and it ends as under a freeze begun before its first mentor, each refused row saying the checker's own sentence for it",
		array( $failed['activations'], $failed['writes'], $failed['notes'], $failed['ending'] ),
		array( array(), array(), array_fill( 0, 5, UNCHECKED_LINE ), str_replace( unfrozen_forms( $card_line ), unfrozen_forms( UNCHECKED_LINE ), $before['ending'] ) )
	);
	ck( "$what: under a freeze begun before it, each refused row says the freeze's line", $before['notes'], array_fill( 0, 5, $card_line ) );
}

$behind_run = checker_with_freeze( 'run_all', 'behind', true );
$seen_run   = checker_with_freeze( 'run_all', 'behind', false );
ck(
	'a run that sees the freeze part way: every row after the first is failed with the freeze\'s line',
	$seen_run['rows'][0],
	array(
		array( 'app-502', 'activated', 'Made a mentor on this site.', 'Made a mentor' ),
		array( 'app-501', 'failed', $card_line, 'Approved on this site' ),
		array( 'recVETTED00000001', 'failed', $card_line, 'Vetted - positive' ),
		array( 'recVETTED00000002', 'failed', $card_line, 'Vetted - positive' ),
		array( 'recVETTED00000003', 'failed', $card_line, 'Vetted - positive' ),
	)
);
ck( 'and a run met by it behind the request\'s back draws the same rows', $behind_run['rows'][0], $seen_run['rows'][0] );

// A runner keeps one mark of being inside a batch's loop: a promote after the batch is a single press, which asks the
// request's copy and not the freeze's row; a second batch on the same runner asks the row again before each write.
freeze_checker_world();
$GLOBALS['wpdb']->statements = array();
$reused                      = new WPCPM_Mentor_Checker_Runner();
$reused_start                = $reused->start( true );
$reused->process_batch( $reused_start['run_id'], 0 );
$first_batch                 = freeze_reads_apart( $GLOBALS['wpdb']->statements )[0];
WPCPM_Airtable::mentor( 'recVETTED00000004', 'Gil Example', 'gil-example' );
WPCPM_Mentor_Checker_Profile::$completed[] = 'gil-example';
$GLOBALS['wpdb']->statements               = array();
$single                                    = $reused->promote( 'recVETTED00000004' );
$single_reads                              = freeze_reads_apart( $GLOBALS['wpdb']->statements )[0];
WPCPM_Airtable::mentor( 'recVETTED00000005', 'Hal Example', 'hal-example' );
WPCPM_Mentor_Checker_Profile::$completed[] = 'hal-example';
$GLOBALS['wpdb']->statements               = array();
unset( $GLOBALS['opts'][ WPCPM_Mentor_Checker_Runner::LOCK ] ); // The first was left there some minutes ago.
$second_start                              = $reused->start( true );
$reused->process_batch( $second_start['run_id'], 0 );
ck(
	'a runner used again: its first batch (one mentor a batch) reads the freeze\'s row once, a promote after it reads none (a single press asks the request\'s copy), and a second batch reads it again',
	array( $first_batch, $single['promoted'], $single_reads, freeze_reads_apart( $GLOBALS['wpdb']->statements )[0] ),
	array( 1, true, 0, 1 )
);

echo "\n=== Applications the import brought wait for the switch ===\n";

/** 801 made by the site, 802 and 803 brought by the import (803's key padded), all selected, the course of each shown. */
function imported_checker_world( $site = false ) {
	reset_world();
	$GLOBALS['pmeta'] = array(
		802 => array( WPCPM_People_Move::META_IMPORTED => 'recMNT00000000002' ),
		803 => array( WPCPM_People_Move::META_IMPORTED => ' recMNT00000000003 ' ),
	);
	WPCPM_Settings::$values                   = $site ? array( 'people_on_site' => true ) : array();
	WPCPM_Mentor_Application::$selected       = array(
		801 => array( 'name' => 'Źdźbło Łąkowe', 'handle' => 'zdzblo-lakowe', 'selected_at' => gmmktime( 10, 0, 0, 12, 1, 2026 ) ),
		802 => array( 'name' => 'Pădure Înaltă', 'handle' => 'padure-inalta', 'selected_at' => gmmktime( 10, 0, 0, 3, 1, 2025 ) ),
		803 => array( 'name' => 'Câmp Larg', 'handle' => 'camp-larg', 'selected_at' => gmmktime( 10, 0, 0, 4, 1, 2025 ) ),
	);
	WPCPM_Mentor_Checker_Profile::$completed  = array( 'zdzblo-lakowe', 'padure-inalta', 'camp-larg' );
	WPCPM_Mentor_Activation::$calls           = array();
	WPCPM_Mentor_Activation::$enabled         = true;
	WPCPM_Mentor_Application::$checked        = array();
	WPCPM_Mentor_Application::$closings       = array();
}

imported_checker_world();
$checker = new WPCPM_Mentor_Checker_Runner();
ck( 'with the setting off the checker lists the application the site made and neither of the two the import brought', array_column( $checker->site_rows(), 'id' ), array( 'app-801' ) );
ck( 'a hand-made Promote of 802 is refused as no longer waiting for the course, and nobody is made a mentor', array( ( function () use ( $checker ) { $one = $checker->verify_and_promote( 'app-802' ); return is_wp_error( $one ) ? array( $one->get_error_code(), $one->get_error_message() ) : $one; } )(), WPCPM_Mentor_Activation::$calls, WPCPM_Mentor_Application::$checked ), array( array( 'wpcpm_checker_not_selected', 'That application is no longer waiting for the course.' ), array(), array() ) );
$padded = $checker->verify_and_promote( 'app-803' );
ck( 'and so is 803, whose key is padded with spaces', array( is_wp_error( $padded ) ? $padded->get_error_code() : $padded, WPCPM_Mentor_Activation::$calls ), array( 'wpcpm_checker_not_selected', array() ) );
ck( 'a run of the whole check reads 801 alone, and makes nobody else a mentor', array( count( $checker->run_all( true )['rows'] ), array_column( WPCPM_Mentor_Activation::$calls, 0 ) ), array( 1, array( 801 ) ) );

imported_checker_world( true );
$checker = new WPCPM_Mentor_Checker_Runner();
ck( 'once the site keeps the record the checker lists all three, the newest selection first', array_column( $checker->site_rows(), 'id' ), array( 'app-801', 'app-803', 'app-802' ) );
$promoted = $checker->verify_and_promote( 'app-802' );
ck( 'and a press for 802 is an application like any other: its course shows, and it is made a mentor', array( is_wp_error( $promoted ) ? $promoted->get_error_code() : $promoted['action'], WPCPM_Mentor_Activation::$calls ), array( 'activated', array( array( 802, 7 ) ) ) );

echo "\n=== Under WP-CLI ===\n";

// Last, since a constant cannot be taken back: nothing after this reads a manager.
reset_world();
define( 'WP_CLI', true );
WPCPM_Mentor_Application::$selected      = array( 502 => array( 'name' => 'Bo Example', 'handle' => 'bo-example', 'selected_at' => 300 ) );
WPCPM_Mentor_Checker_Profile::$completed = array( 'bo-example' );
( new WPCPM_Mentor_Checker_Runner() )->run_all( true );

ck( 'WP-CLI makes its mentors as nobody, as the daily check does, though a manager is signed in', WPCPM_Mentor_Activation::$calls, array( array( 502, 0 ) ) );

echo "\n" . ( $fail ? "$fail FAILURE(S) of $total\n" : "ALL PASS ($total)\n" );
exit( $fail ? 1 : 0 );
