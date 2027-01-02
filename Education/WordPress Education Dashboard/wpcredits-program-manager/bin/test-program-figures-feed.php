<?php
/**
 * The public feed of the program's figures: `WPCPM_Program_Figures_Feed`, `GET /wp-json/wpcpm/v1/program-figures`.
 *
 * What each block pins, and why:
 *
 * - **The route.** Public, `GET`, under `wpcpm/v1`, reading no argument; `init()` adds the one action that registers
 *   it and no other hook.
 * - **Off (the copies).** With the setting off the feed reads no enrollment, no history row and no feedback. What the
 *   copies cannot give is `null`, never a guess: the five student figures of every month, the tracks, the countries,
 *   the two student counts and the feedback. A confirmed school's figure is the roster's current count, and the
 *   mentors are counted from the copies' accounts.
 * - **Site mode, today.** From the list view: the current enrollments by track, by country and by confirmed school,
 *   a registered one left out as the roster leaves it out; a removed enrollment, a spam one and one at a test school
 *   counted nowhere; the mentors by state; the current enrollments on an active mentor and the rest.
 * - **Site mode, by month.** From the history, from the switch's month on (UTC), each enrollment once per figure in
 *   a month; a month before the switch's month is `null` for the five; the mentors activated as the applications
 *   feed counts them, month for month, on either clock.
 * - **The switch's own month.** The switch of 27 December 2026, 23:05:19 UTC, adds what was counted by hand for the days
 *   before it, so December shows its number to date; a switch at any other moment has no such count, and its month is
 *   `null`.
 * - **Feedback.** The rating and choice questions, the consents left out, each answer as the question offers it, in
 *   its order; a free text and an answer the question does not offer are never in the answer.
 * - **Never a person.** The serialized answer is searched for every name, address, username, key, reason, note,
 *   free text and accessibility answer the fixture holds, for a key's shape, and for the names of the schools that
 *   are not confirmed or are tests.
 * - **Small-count rule.** Broken-down counts of 1 to 4 in `now.by_country`, `now.by_institution` and `feedback`
 *   become `"<5"`; 0 and `null` stay as they are; `months`, `by_track` and `mentors` are untouched.
 * - **Cached and metered.** 60 requests an hour per address build once and carry `Cache-Control: public, max-age=900`;
 *   the 61st is refused with 429 before any build; another address reads the transient; expiry rebuilds; `delete_all()`
 *   clears the transient.
 * - **A reader.** A build writes nothing.
 *
 * Run from the plugin root:  php bin/test-program-figures-feed.php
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

$GLOBALS['opts']          = array();
$GLOBALS['opt_reads']     = array();
$GLOBALS['writes']        = 0;
$GLOBALS['users']         = array();
$GLOBALS['umeta']         = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['pmeta_log']     = array();
$GLOBALS['primed']        = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooked']        = array();
$GLOBALS['routes']        = array();
$GLOBALS['next_id']       = 100;
$GLOBALS['now']           = gmmktime( 12, 0, 0, 12, 7, 2026 );
$GLOBALS['site_offset']   = 0;
$GLOBALS['index_rows']    = array();
$GLOBALS['roster_counts'] = array();
$GLOBALS['roster_asked']  = array();
$GLOBALS['live_tracks']   = array();
$GLOBALS['filters']       = array();
$GLOBALS['page_events']   = array();
$GLOBALS['query_pages']   = array();
$GLOBALS['one_page']      = false;
$GLOBALS['unrelated_where'] = array();
$GLOBALS['query_failure'] = false;
$GLOBALS['transients']    = array();
$GLOBALS['transient_log'] = array();
$GLOBALS['build_count']   = 0;

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return null; }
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
		$this->user_login   = strtolower( str_replace( ' ', '-', $name ) );
		$this->roles        = $roles;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Post {
	public $ID            = 0;
	public $post_type     = 'post';
	public $post_status   = 'draft';
	public $post_title    = '';
	public $post_author   = '0';
	public $post_content  = '';
	public $post_date     = '';
	public $post_date_gmt = '';
}

class WP_Query {
	private $args;
	public function __construct( array $args ) { $this->args = $args; }
	public function get( $key ) { return isset( $this->args[ $key ] ) ? $this->args[ $key ] : ''; }
}
class wpdb {
	public $posts = 'wp_posts';
	public function prepare( $sql, $value ) { return sprintf( $sql, (int) $value ); }
}
$GLOBALS['wpdb'] = new wpdb();

class WP_REST_Request {}

class WP_REST_Response {
	public $data;
	public $status;
	public $headers = array();
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function header( $key, $value ) { $this->headers[ $key ] = $value; }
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
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function remove_accents( $s ) { return (string) $s; }
function is_email( $s ) { return false !== strpos( (string) $s, chr( 64 ) ); }

/** The site's clock: `$GLOBALS['now']` in UTC, the site `$GLOBALS['site_offset']` seconds ahead of it. */
function wp_date( $format, $timestamp = null, $timezone = null ) {
	return gmdate( $format, ( null === $timestamp ? (int) $GLOBALS['now'] : (int) $timestamp ) + (int) $GLOBALS['site_offset'] );
}

/** The hooks, every add recorded with its callback. */
function add_filter( $tag, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][] = array( 'filter', $tag, $callback );
	$GLOBALS['filters'][ $tag ][] = $callback;
	return true;
}
function add_action( $tag, $callback = null, $priority = 10, $args = 1 ) {
	$GLOBALS['hooked'][] = array( 'action', $tag, $callback );
	return true;
}
function remove_filter( $tag, $callback, $priority = 10 ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $i => $held ) {
		if ( $callback === $held ) { unset( $GLOBALS['filters'][ $tag ][ $i ] ); }
	}
	return true;
}
function apply_filters( $tag, $value, ...$args ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function do_action() {}
function register_rest_route( $namespace, $route, $args = array() ) {
	$GLOBALS['routes'][ $namespace ][ $route ] = $args;
	return true;
}

/** Options, every read recorded by name, every write counted. */
function get_option( $key, $fallback = false ) {
	$GLOBALS['opt_reads'][] = $key;
	if ( class_exists( 'WPCPM_Mentor_Application' ) && WPCPM_Mentor_Application::OPT_KEPT === $key ) {
		++$GLOBALS['build_count'];
	}
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback;
}
function update_option( $key, $value, $autoload = null ) {
	++$GLOBALS['writes'];
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) { return false; }
	return update_option( $key, $value, $autoload );
}
function wp_hash( $value ) { return hash_hmac( 'md5', (string) $value, 'figures-test-salt' ); }

/** Transients expire on the stand-in's clock; every read, write and deletion is recorded. */
function get_transient( $key ) {
	$GLOBALS['transient_log'][] = array( 'get', $key );
	if ( ! isset( $GLOBALS['transients'][ $key ] ) ) { return false; }
	$row = $GLOBALS['transients'][ $key ];
	if ( $row['until'] <= $GLOBALS['now'] ) {
		unset( $GLOBALS['transients'][ $key ] );
		return false;
	}
	return $row['value'];
}
function set_transient( $key, $value, $seconds ) {
	$GLOBALS['transient_log'][] = array( 'set', $key, $seconds );
	$GLOBALS['transients'][ $key ] = array( 'value' => $value, 'until' => $GLOBALS['now'] + $seconds );
	return true;
}
function delete_transient( $key ) {
	$GLOBALS['transient_log'][] = array( 'delete', $key );
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}

/** Accounts and their meta, as bin/test-graduates.php keeps them. */
function get_user_meta( $id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : null;
	if ( null === $value ) {
		return $single ? '' : array();
	}
	return $single ? $value : array( $value );
}
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( ( 'id' === $field && $user->ID === (int) $value ) || ( 'email' === $field && $user->user_email === $value ) ) {
			return $user;
		}
	}
	return false;
}
function wp_get_current_user() { return new WP_User( 0 ); }
function get_current_user_id() { return 0; }
/** The users query: a role, a meta key that exists, `number`. */
function get_users( $args = array() ) {
	$found = array();
	foreach ( $GLOBALS['users'] as $user ) {
		$meta = isset( $GLOBALS['umeta'][ $user->ID ] ) ? $GLOBALS['umeta'][ $user->ID ] : array();
		if ( isset( $args['role'] ) && ! in_array( $args['role'], $user->roles, true ) ) {
			continue;
		}
		if ( isset( $args['meta_query'][0]['key'] ) && ! array_key_exists( $args['meta_query'][0]['key'], $meta ) ) {
			continue;
		}
		$found[] = $user;
	}
	return $found;
}

/** Posts and their meta: every query, every meta read and every cache prime recorded; every write counted. */
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
function update_meta_cache( $type, $ids ) {
	$GLOBALS['primed'][] = array( $type, array_values( array_map( 'intval', (array) $ids ) ) );
	$GLOBALS['page_events'][] = array( 'prime', array_values( $ids ) );
	return true;
}
/** As core's, for the stats page's read: the meta of the posts read in one go. */
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	if ( $update_meta_cache ) {
		update_meta_cache( 'post', $ids );
	}
}
function wp_cache_delete( $id, $group = '' ) {
	$GLOBALS['page_events'][] = array( 'delete', (int) $id, $group );
	return true;
}
function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_status( $id ) {
	$post = get_post( $id );
	return $post ? $post->post_status : false;
}
/** As core's: a scalar comes back as text, an array as it was stored. */
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$GLOBALS['pmeta_log'][] = array( (int) $id, $key );
	$GLOBALS['page_events'][] = array( 'meta', (int) $id );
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
function update_post_meta( $id, $key, $value ) {
	++$GLOBALS['writes'];
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	++$GLOBALS['writes'];
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = $value;
	return true;
}
/** A post dated on the clock: `post_date` on the site's, `post_date_gmt` in UTC, as core dates one. */
function wp_insert_post( $args, $wp_error = false ) {
	++$GLOBALS['writes'];
	$post                = new WP_Post();
	$post->ID            = $GLOBALS['next_id']++;
	$post->post_type     = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
	$post->post_status   = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	$post->post_author   = (string) ( isset( $args['post_author'] ) ? (int) $args['post_author'] : 0 );
	$post->post_title    = isset( $args['post_title'] ) ? (string) $args['post_title'] : '';
	$post->post_content  = isset( $args['post_content'] ) ? (string) $args['post_content'] : '';
	$post->post_date     = gmdate( 'Y-m-d H:i:s', (int) $GLOBALS['now'] + (int) $GLOBALS['site_offset'] );
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', (int) $GLOBALS['now'] );

	$GLOBALS['posts'][ $post->ID ] = $post;

	return $post->ID;
}

// As core's update: the fields given set on the post already there, kept as the insert keeps them; its ID, or 0 for
// none. Since eraser fix 7 a history row's words are written by one, after the key that lists the row.
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0; }
	foreach ( array( 'post_title', 'post_content', 'post_status' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = $postarr[ $field ]; }
	}
	return $id;
}

/**
 * `get_posts()` as core answers the queries this feed and the classes it reads make: one type; a status or a list
 * of them (`any` for every one); `meta_key` with `meta_value`; a `meta_query` of `=`, `IN` and `EXISTS` clauses, all
 * of which must hold; a `date_query` of `after` and `before` on a column (`post_date` unless named), inclusive when
 * asked; `orderby` `ID`, `date`, or an array of the two; `numberposts` (core's default is five); `fields` `ids`.
 *
 * @param array $args The query.
 * @return array
 */
function get_posts( $args = array() ) {
	$GLOBALS['pqueries'][] = $args;
	if ( ! empty( $args['wpcpm_figures_page'] ) ) {
		$GLOBALS['unrelated_where'][] = apply_filters( 'posts_where', ' WHERE unrelated', new WP_Query( array() ) );
		if ( ! empty( $GLOBALS['query_failure'] ) ) { throw new RuntimeException( 'A simulated read failure.' ); }
	}
	$statuses              = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );
	$out                   = array();
	$where                 = empty( $args['suppress_filters'] ) ? apply_filters( 'posts_where', '', new WP_Query( $args ) ) : '';
	$after                 = preg_match( '/wp_posts\.ID > ([0-9]+)/', $where, $match ) ? (int) $match[1] : 0;

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $post->ID <= $after && ! $GLOBALS['one_page'] ) { continue; }
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( ! in_array( 'any', $statuses, true ) && ! in_array( $post->post_status, $statuses, true ) ) {
			continue;
		}

		$meta = isset( $GLOBALS['pmeta'][ $post->ID ] ) ? $GLOBALS['pmeta'][ $post->ID ] : array();

		if ( isset( $args['meta_key'] ) ) {
			$match = false;
			foreach ( isset( $meta[ $args['meta_key'] ] ) ? $meta[ $args['meta_key'] ] : array() as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) ) {
					$match = true;
				}
			}
			if ( ! $match ) {
				continue;
			}
		}

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}
			$rows    = isset( $meta[ $clause['key'] ] ) ? $meta[ $clause['key'] ] : array();
			$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
			$held    = false;
			foreach ( $rows as $have ) {
				if ( ! is_scalar( $have ) ) {
					continue;
				}
				if ( 'IN' === $compare && in_array( (string) $have, array_map( 'strval', (array) $clause['value'] ), true ) ) {
					$held = true;
				} elseif ( '=' === $compare && (string) $have === (string) $clause['value'] ) {
					$held = true;
				}
			}
			if ( 'EXISTS' === $compare ) {
				$held = ! empty( $rows );
			}
			if ( ! $held ) {
				continue 2;
			}
		}

		foreach ( isset( $args['date_query'] ) ? (array) $args['date_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}
			$column    = isset( $clause['column'] ) ? $clause['column'] : 'post_date';
			$value     = (string) $post->$column;
			$inclusive = ! empty( $clause['inclusive'] );
			if ( isset( $clause['after'] ) && ( $inclusive ? strcmp( $value, $clause['after'] ) < 0 : strcmp( $value, $clause['after'] ) <= 0 ) ) {
				continue 2;
			}
			if ( isset( $clause['before'] ) && ( $inclusive ? strcmp( $value, $clause['before'] ) > 0 : strcmp( $value, $clause['before'] ) >= 0 ) ) {
				continue 2;
			}
		}

		$out[] = $post;
	}

	$orderby = isset( $args['orderby'] ) ? $args['orderby'] : 'date';
	$by_date = is_array( $orderby ) ? isset( $orderby['date'] ) : 'date' === $orderby;
	usort(
		$out,
		static function ( $a, $b ) use ( $by_date ) {
			return $by_date ? array( $a->post_date, $a->ID ) <=> array( $b->post_date, $b->ID ) : $a->ID - $b->ID;
		}
	);

	$limit = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : 5;
	if ( $limit > 0 && ! $GLOBALS['one_page'] ) {
		$out = array_slice( $out, 0, $limit );
	}

	$ids = array_map( static function ( $post ) { return $post->ID; }, $out );
	$GLOBALS['query_pages'][] = array( $args, $ids, $where );
	$GLOBALS['page_events'][] = array( 'query', $args['post_type'], $ids );
	if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
		$out = array_map( static function ( $post ) { return $post->ID; }, $out );
	}

	return $out;
}

// ---- What the feed reads beside the record, stood in --------------------------------------

/** The institutions index, as the sync keeps it: rows by record ID. */
final class WPCPM_Institutions_Index {
	public static function rows() {
		return $GLOBALS['index_rows'];
	}
	public static function row( $record_id ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return null;
		}
		$record_id = trim( (string) $record_id );
		return isset( $GLOBALS['index_rows'][ $record_id ] ) && is_array( $GLOBALS['index_rows'][ $record_id ] ) ? $GLOBALS['index_rows'][ $record_id ] : null;
	}
	/** A name as two are compared, as the index folds one: one space between words, lower case. */
	public static function fold( $name ) {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', is_scalar( $name ) ? (string) $name : '' ) ), 'UTF-8' );
	}
}

/** The roster the copies keep: a school's current count, every school asked recorded. */
final class WPCPM_Roster_Index {
	public static function current_count( $record_id, $cohort = '' ) {
		$GLOBALS['roster_asked'][] = $record_id;
		return isset( $GLOBALS['roster_counts'][ $record_id ] ) ? $GLOBALS['roster_counts'][ $record_id ] : 0;
	}
}

/** The tracks the site runs, as the compiled rows hold them: status => row with its key. */
final class WPCPM_Tracks {
	public static function live() {
		return $GLOBALS['live_tracks'];
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-palette.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-program-figures-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-program-stats.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-impact.php';

// The removed status is registered by its real call, as `init` does.
WPCPM_Enrollments::register_post_status();
WPCPM_Ceiling::for_tests(
	static function () {
		return (int) $GLOBALS['now'];
	}
);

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
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( WPCPM_People::SETTING => (bool) $on );
}

/** Forget what the stand-ins recorded. */
function forget() {
	$GLOBALS['opt_reads']    = array();
	$GLOBALS['pqueries']     = array();
	$GLOBALS['pmeta_log']    = array();
	$GLOBALS['primed']       = array();
	$GLOBALS['roster_asked'] = array();
	$GLOBALS['writes']       = 0;
	$GLOBALS['page_events']  = array();
	$GLOBALS['query_pages']  = array();
	$GLOBALS['unrelated_where'] = array();
	$GLOBALS['transient_log']   = array();
}

/** A moment in UTC. */
function utc( $year, $month, $day, $hour = 12, $minute = 0, $second = 0 ) {
	return gmmktime( $hour, $minute, $second, $month, $day, $year );
}

/** The feed's moment: 28 January 2027, two in the morning UTC. */
const NOW = 1801101600;

/** The switch's seventh step: the first second of December 2026 in UTC, so that December is a whole month. */
const SWITCHED = 1796083200;

/** The live site's own switch: 27 December 2026, 23:05:19 UTC. December before it was counted by hand. */
const SWITCHED_LIVE = 1798412719;

/** An enrollment's key, a mentor record's key and a school's record ID, as the record keeps them. */
function enr( $n ) { return sprintf( 'enrSTUDENT%07d', $n ); }
function mnt( $n ) { return sprintf( 'mntMENTOR%08d', $n ); }
function sch( $n ) { return sprintf( 'recSCH%011d', $n ); }

/**
 * Put an enrollment straight into the stand-in's tables, as the record keeps one, the key last.
 *
 * @param int    $n      Its number, for its key.
 * @param array  $fields Field names of `WPCPM_Enrollments::FIELDS`.
 * @param string $status Post status.
 * @return int The post ID.
 */
function an_enrollment( $n, array $fields, $status = 'private' ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Enrollments::POST_TYPE;
	$post->post_status = $status;
	$post->post_title  = enr( $n );

	$GLOBALS['posts'][ $post->ID ] = $post;

	foreach ( $fields as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $value );
	}

	$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::META_KEY ] = array( enr( $n ) );

	return $post->ID;
}

/** A mentor record, the same way. */
function a_mentor_record( $n, $name, $email, $state ) {
	$post              = new WP_Post();
	$post->ID          = $GLOBALS['next_id']++;
	$post->post_type   = WPCPM_Mentor_Records::POST_TYPE;
	$post->post_status = 'private';
	$post->post_title  = mnt( $n );

	$GLOBALS['posts'][ $post->ID ] = $post;
	$GLOBALS['pmeta'][ $post->ID ] = array(
		WPCPM_Mentor_Records::META_NAME  => array( $name ),
		WPCPM_Mentor_Records::META_EMAIL => array( $email ),
		WPCPM_Mentor_Records::META_STATE => array( $state ),
		WPCPM_Mentor_Records::META_KEY   => array( mnt( $n ) ),
	);

	return $post->ID;
}

/**
 * A mentor application, dated as it arrived, with its decisions.
 *
 * @param int    $arrived When it arrived.
 * @param string $state   Its state now.
 * @param array  $events  Each `array( event, at )`.
 * @return int The post ID.
 */
function an_application( $arrived, $state, array $events ) {
	$GLOBALS['now'] = $arrived;
	$id             = wp_insert_post(
		array(
			'post_type'   => WPCPM_Mentor_Application::POST_TYPE,
			'post_status' => 'private',
			'post_title'  => 'Wnioskodawczyni Przykładowa',
		)
	);

	$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_STATE ]  = array( $state );
	$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_FIELDS ] = array( array( 'name' => 'Wnioskodawczyni Przykładowa' ) );

	foreach ( $events as $event ) {
		$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_EVENT ][] = array(
			'event' => $event[0],
			'at'    => $event[1],
			'actor' => 7,
			'note'  => 'Notatka do wniosku, przykład',
		);
	}

	return $id;
}

/** One history row about an enrollment, written by the audit's own writer at a moment. */
function history( $at, $n, $kind, array $data ) {
	$GLOBALS['now'] = $at;
	$row            = WPCPM_Institution_Audit::record_enrollment(
		array(
			'kind'       => $kind,
			'enrollment' => enr( $n ),
			'subject'    => enr( $n ),
			'actor'      => 0,
			'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
			'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
			'message'    => 'Wiadomość przykładowa',
			'data'       => $data,
		)
	);

	if ( ! is_int( $row ) ) {
		echo 'FAIL the fixture could not write a history row' . "\n";
		exit( 1 );
	}
}

/** A move, as `WPCPM_Enrollment_States::move()` writes its row. */
function moved( $at, $n, $from, $to, $reason = '', $note = '' ) {
	$data = array(
		'from'   => $from,
		'to'     => $to,
		'reason' => $reason,
	);
	if ( '' !== $note ) {
		$data['note'] = $note;
	}
	history( $at, $n, WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, $data );
}

/** An enrollment made, as `WPCPM_Enrollments::insert()` writes its row. */
function made( $at, $n, $source ) {
	history( $at, $n, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, array( 'made' => $source ) );
}

/** One month's six figures, in the answer's order. */
function six( $registered, $enrolled, $graduated, $dropped_out, $not_continuing, $activated ) {
	return array(
		'registered'        => $registered,
		'enrolled'          => $enrolled,
		'graduated'         => $graduated,
		'dropped_out'       => $dropped_out,
		'not_continuing'    => $not_continuing,
		'mentors_activated' => $activated,
	);
}

/** Every feedback column the feed counts: the rating and choice questions of each form, the consents left out. */
function counted_columns() {
	$columns = array();
	foreach ( WPCPM_Student_Feedback::forms() as $form ) {
		foreach ( $form['fields'] as $column => $spec ) {
			if ( in_array( $spec['type'], array( 'rating', 'select' ), true ) && ! ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) ) {
				$columns[] = $column;
			}
		}
	}
	return $columns;
}

/** The answer as JSON, the way a reader receives it, with its letters and slashes as they are. */
function as_json( $answer ) {
	return (string) json_encode( $answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

// ---- The fixture ---------------------------------------------------------------------------

// The feedback columns the fixture answers.
const RATING   = 'F1 - How easy was it to get started?';
const CLARITY  = 'F1 - How clear was choosing your contribution and project?';
const HELPED   = 'F1 - What helped you most in getting started?';
const HOURS    = 'F2 - Do the required hours feel achievable?';
const LISTED   = 'F3 - Report: my institution may list me in its semester report';
const CONTACT  = 'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.';
const QUOTE    = 'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below';
const LANGUAGE = 'F1 - Are the course materials available in a language you are comfortable working in?';

// Everything a person or a school not to be named is, for the search of the answer.
$private = array(
	'Źdźbło Łąkowe',
	'Pădure Înaltă',
	'الواحة الخضراء',
	'架空 花子',
	'Student Five',
	'Student Six',
	'Student Seven',
	'Student Eight',
	'Student Nine',
	'Student Ten',
	'Student Eleven',
	'Student Twelve',
	'Student Thirteen',
	'zdzblo.lakowe',
	'example.org',
	'student-one',
	'student-two',
	'student-five',
	'Mentorka Przykładowa',
	'Mentor Exemplu',
	'Mentor Nieaktywny',
	'Mentor Copy One',
	'Mentor Copy Two',
	'Wnioskodawczyni Przykładowa',
	'Notatka do wniosku, przykład',
	'Wiadomość przykładowa',
	'Powód przykładowy',
	'Notatka przykładowa',
	'Pomogła mi mentorka, przykład',
	'Cytat przykładowy',
	'Napisy do nagrań, przykład',
	'Jasne jak słońce',
	'Yes, with my name',
	'TEST School',
	'Colegiul Exemplu',
);

/** Whether a serialized answer holds anything of a person: each private value, an at-sign, a key's shape. */
function leaks( $answer, array $private ) {
	$text  = as_json( $answer ) . serialize( $answer );
	$found = array();

	foreach ( $private as $value ) {
		if ( false !== strpos( $text, $value ) ) {
			$found[] = $value;
		}
	}
	if ( false !== strpos( $text, chr( 64 ) ) ) {
		$found[] = 'an at-sign';
	}
	if ( 1 === preg_match( '/(rec|enr|mnt)[A-Za-z0-9]{14}/', $text ) ) {
		$found[] = 'a key';
	}

	return $found;
}

/** The site of the fixture: the schools, the tracks, the mentors, thirteen enrollments, their history, applications. */
function the_fixture() {
	$GLOBALS['opts']          = array();
	$GLOBALS['posts']         = array();
	$GLOBALS['pmeta']         = array();
	$GLOBALS['users']         = array();
	$GLOBALS['umeta']         = array();
	$GLOBALS['next_id']       = 100;
	$GLOBALS['site_offset']   = 0;
	$GLOBALS['transients']    = array();
	$GLOBALS['transient_log'] = array();
	$GLOBALS['build_count']   = 0;
	$_SERVER['REMOTE_ADDR']   = '203.0.113.10';
	$GLOBALS['live_tracks']   = array(
		'Track A Status' => array(
			'key'   => 'track-a',
			'label' => 'Track A',
		),
		'Track B Status' => array(
			'key'   => 'track-b',
			'label' => 'Track B',
		),
	);
	$GLOBALS['index_rows']    = array(
		sch( 1 ) => array(
			'name'         => 'Szkoła Źdźbło',
			'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
			'country'      => 'recCOUNTRYPL00001',
			'country_name' => 'Poland',
		),
		sch( 2 ) => array(
			'name'         => 'TEST School',
			'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
			'country'      => 'recCOUNTRYPL00001',
			'country_name' => 'Poland',
		),
		sch( 3 ) => array(
			'name'         => 'Colegiul Exemplu',
			'stage'        => 'Interested',
			'country'      => 'recCOUNTRYRO00001',
			'country_name' => 'Romania',
		),
		sch( 5 ) => array(
			'name'         => 'Uniwersytet Przykładowy',
			'stage'        => ' ' . WPCPM_Institution_Agreement::STAGE_CONFIRMED,
			'country'      => 'recCOUNTRYPL00001',
			'country_name' => 'Poland',
		),
	);
	$GLOBALS['roster_counts'] = array(
		sch( 1 ) => 17,
		sch( 2 ) => 99,
		sch( 3 ) => 50,
		sch( 5 ) => 3,
	);

	// The switch turned the setting on at its seventh step.
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => SWITCHED ) );

	// Two active mentor records and an inactive one.
	a_mentor_record( 1, 'Mentorka Przykładowa', 'mentorka.przykladowa@example.org', WPCPM_Mentor_Records::ACTIVE );
	a_mentor_record( 2, 'Mentor Exemplu', 'mentor.exemplu@example.org', WPCPM_Mentor_Records::ACTIVE );
	a_mentor_record( 3, 'Mentor Nieaktywny', 'mentor.nieaktywny@example.org', WPCPM_Mentor_Records::INACTIVE );

	// Seven current: four on track-a at school 1, two on track-b at school 3, one on track-b at no school; five of
	// them on an active mentor (one held with spaces round the key), one on the inactive mentor, one on none.
	an_enrollment(
		1,
		array(
			'name'        => 'Źdźbło Łąkowe',
			'email'       => 'zdzblo.lakowe@example.org',
			'username'    => 'student-one',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 1 ),
			'access'      => 'Napisy do nagrań, przykład',
			'feedback'    => array(
				'f1' => array(
					'answers' => array(
						RATING  => '5',
						CLARITY => 'Neutral',
						HELPED  => 'Pomogła mi mentorka, przykład',
					),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 20 ),
				),
			),
		)
	);
	an_enrollment(
		2,
		array(
			'name'        => 'Pădure Înaltă',
			'email'       => 'padure.inalta@example.org',
			'username'    => 'student-two',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array( RATING => '4' ),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 21 ),
				),
			),
		)
	);
	an_enrollment(
		3,
		array(
			'name'        => 'الواحة الخضراء',
			'email'       => 'student.three@example.org',
			'username'    => 'student-three',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::PAUSED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 2 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array(
						RATING  => '4',
						CLARITY => 'Very clear',
					),
					'mentor'  => mnt( 2 ),
					'time'    => utc( 2026, 12, 22 ),
				),
			),
		)
	);
	// Answers the questions do not offer: a rating past its scale, a choice not among its choices.
	an_enrollment(
		4,
		array(
			'name'        => '架空 花子',
			'email'       => 'student.four@example.org',
			'username'    => 'student-four',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::PENDING,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 2 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array(
						RATING  => '9',
						CLARITY => 'Jasne jak słońce',
					),
					'mentor'  => '',
					'time'    => 0,
				),
			),
		)
	);
	an_enrollment(
		5,
		array(
			'name'        => 'Student Five',
			'email'       => 'student.five@example.org',
			'username'    => 'student-five',
			'track'       => 'track-b',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 3 ),
			'mentor'      => ' ' . mnt( 1 ) . ' ',
		)
	);
	an_enrollment(
		6,
		array(
			'name'        => 'Student Six',
			'email'       => 'student.six@example.org',
			'username'    => 'student-six',
			'track'       => 'track-b',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 3 ),
			'mentor'      => mnt( 3 ),
		)
	);
	an_enrollment(
		7,
		array(
			'name'     => 'Student Seven',
			'email'    => 'student.seven@example.org',
			'username' => 'student-seven',
			'track'    => 'track-b',
			'state'    => WPCPM_Enrollment_States::ENROLLED,
		)
	);
	// Two graduated; one holds the consents and a quote.
	an_enrollment(
		8,
		array(
			'name'        => 'Student Eight',
			'email'       => 'student.eight@example.org',
			'username'    => 'student-eight',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::GRADUATED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f3' => array(
					'answers' => array(
						LISTED  => 'Yes, with my name',
						CONTACT => '1',
						QUOTE   => 'Cytat przykładowy',
					),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 23 ),
				),
			),
		)
	);
	an_enrollment(
		9,
		array(
			'name'        => 'Student Nine',
			'email'       => 'student.nine@example.org',
			'username'    => 'student-nine',
			'track'       => 'track-b',
			'state'       => WPCPM_Enrollment_States::GRADUATED,
			'institution' => sch( 3 ),
		)
	);
	// Registered, waiting for a decision, on an active mentor.
	an_enrollment(
		10,
		array(
			'name'        => 'Student Ten',
			'email'       => 'student.ten@example.org',
			'username'    => 'student-ten',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::REGISTERED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f2' => array(
					'answers' => array( HOURS => 'No' ),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 24 ),
				),
			),
		)
	);
	// Spam.
	an_enrollment(
		11,
		array(
			'name'        => 'Student Eleven',
			'email'       => 'student.eleven@example.org',
			'username'    => 'eleventh-example',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::SPAM,
			'institution' => sch( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array( RATING => '1' ),
					'mentor'  => '',
					'time'    => 0,
				),
			),
		)
	);
	// Removed, at a current state.
	an_enrollment(
		12,
		array(
			'name'        => 'Student Twelve',
			'email'       => 'student.twelve@example.org',
			'username'    => 'twelfth-example',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 1 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array( RATING => '2' ),
					'mentor'  => mnt( 1 ),
					'time'    => 0,
				),
			),
		),
		WPCPM_People_Keys::STATUS_REMOVED
	);
	// Current, at the test school, on an active mentor.
	an_enrollment(
		13,
		array(
			'name'        => 'Student Thirteen',
			'email'       => 'student.thirteen@example.org',
			'username'    => 'thirteenth-example',
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 2 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array(
						RATING  => '3',
						CLARITY => 'Very unclear',
					),
					'mentor'  => mnt( 1 ),
					'time'    => 0,
				),
			),
		)
	);

	// The history. The last second of November is before the switch's month, the first of December is in it.
	moved( utc( 2026, 11, 30, 23, 59, 59 ), 2, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
	moved( utc( 2026, 12, 1, 0, 0, 0 ), 7, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::DROPPED_OUT, 'Powód przykładowy' );
	moved( utc( 2026, 12, 3 ), 1, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::ENROLLED );
	made( utc( 2026, 12, 5 ), 5, 'import' );
	history( utc( 2026, 12, 6 ), 1, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, array( 'mentor' => array( 'from' => '', 'to' => mnt( 1 ) ) ) );
	moved( utc( 2026, 12, 10 ), 1, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
	moved( utc( 2026, 12, 12 ), 8, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::GRADUATED );
	made( utc( 2026, 12, 15 ), 10, 'registration' );
	made( utc( 2026, 12, 16 ), 11, 'registration' );
	made( utc( 2026, 12, 17 ), 12, 'registration' );
	moved( utc( 2026, 12, 18 ), 13, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
	history( utc( 2026, 12, 19 ), 3, WPCPM_Institution_Audit::KIND_ENROLLMENT_FILLED, array( 'made' => 'registration' ) );
	moved( utc( 2026, 12, 20 ), 3, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::PAUSED );
	made( utc( 2026, 12, 28, 1 ), 6, 'switch' );
	made( utc( 2026, 12, 21 ), 3, 'administrator' );
	made( utc( 2026, 12, 22 ), 4, '' );
	moved( utc( 2026, 12, 23 ), 1, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
	moved( utc( 2027, 1, 5 ), 6, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::DROPPED_OUT, 'Powód przykładowy', 'Notatka przykładowa' );
	moved( utc( 2027, 1, 7 ), 4, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::NOT_MOVING_FORWARD );
	moved( utc( 2027, 1, 8 ), 9, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::FAILED );
	moved( utc( 2027, 2, 2 ), 9, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::GRADUATED );

	// Mentor applications: activated in September and on the 20th and the last half hour of November; a spam row
	// with an activation; one that only arrived, in January. Deleted rows left counts: July received only, October an
	// activation, and three values no month walk may read.
	an_application(
		utc( 2026, 9, 10 ),
		WPCPM_Mentor_Application::STATE_ACTIVE,
		array( array( WPCPM_Mentor_Application::EVENT_SELECTED, utc( 2026, 9, 15 ) ), array( WPCPM_Mentor_Application::EVENT_ACTIVATED, utc( 2026, 9, 25 ) ) )
	);
	an_application(
		utc( 2026, 11, 2 ),
		WPCPM_Mentor_Application::STATE_ACTIVE,
		array( array( WPCPM_Mentor_Application::EVENT_SELECTED, utc( 2026, 11, 10 ) ), array( WPCPM_Mentor_Application::EVENT_ACTIVATED, utc( 2026, 11, 20, 10 ) ) )
	);
	an_application(
		utc( 2026, 11, 3 ),
		WPCPM_Mentor_Application::STATE_ACTIVE,
		array( array( WPCPM_Mentor_Application::EVENT_ACTIVATED, utc( 2026, 11, 30, 23, 30 ) ) )
	);
	an_application(
		utc( 2026, 12, 2 ),
		WPCPM_Mentor_Application::STATE_SPAM,
		array( array( WPCPM_Mentor_Application::EVENT_ACTIVATED, utc( 2026, 12, 3 ) ) )
	);
	an_application( utc( 2027, 1, 10 ), WPCPM_Mentor_Application::STATE_NEW, array() );

	$GLOBALS['opts'][ WPCPM_Mentor_Application::OPT_KEPT ] = array(
		'2026-07' => array(
			'received'  => 1,
			'selected'  => 0,
			'activated' => 0,
			'declined'  => 0,
			'lapsed'    => 0,
		),
		'2026-08' => 'not a row of counts',
		'2026-10' => array(
			'received'  => 2,
			'selected'  => 1,
			'activated' => 1,
			'declined'  => 0,
			'lapsed'    => 0,
		),
		'2026-13' => array( 'activated' => 9 ),
		'2027-05' => array( 'activated' => 4 ),
	);

	// The copies' mentors: one active, one not, and an account with the role and no record, which is no mentor row.
	$GLOBALS['users'] = array(
		61 => new WP_User( 61, 'Mentor Copy One', 'mentor.copy.one@example.org', array( WPCPM_Roles::ROLE_MENTOR ) ),
		62 => new WP_User( 62, 'Mentor Copy Two', 'mentor.copy.two@example.org', array( WPCPM_Roles::ROLE_MENTOR ) ),
		63 => new WP_User( 63, 'Mentor Copy Three', 'mentor.copy.three@example.org', array( WPCPM_Roles::ROLE_MENTOR ) ),
	);
	$GLOBALS['umeta']  = array(
		61 => array(
			WPCPM_Mentors_Sync::META_RECORD_ID => 'recMENTORCOPY0001',
			WPCPM_Mentors_Sync::META_ACTIVE    => '1',
		),
		62 => array(
			WPCPM_Mentors_Sync::META_RECORD_ID => 'recMENTORCOPY0002',
			WPCPM_Mentors_Sync::META_ACTIVE    => '0',
		),
	);

	$GLOBALS['now'] = NOW;
}

// ---- The route ----------------------------------------------------------------------------

echo "=== The route ===\n";

ck(
	'the seven constants of the interface',
	array( WPCPM_Program_Figures_Feed::ROUTE, WPCPM_Program_Figures_Feed::TRANSIENT, WPCPM_Program_Figures_Feed::CEILING, WPCPM_Program_Figures_Feed::PER_HOUR, WPCPM_Program_Figures_Feed::CACHE_SECONDS, WPCPM_Program_Figures_Feed::SMALL, WPCPM_Program_Figures_Feed::VERSION ),
	array( '/program-figures', 'wpcpm_program_figures_feed_3', 'program-figures-feed', 60, 900, 5, 1 )
);

$GLOBALS['hooked'] = array();
WPCPM_Program_Figures_Feed::init();
ck( 'init() adds one action, on rest_api_init, to register the route, and no other hook', $GLOBALS['hooked'], array( array( 'action', 'rest_api_init', array( 'WPCPM_Program_Figures_Feed', 'register_route' ) ) ) );

WPCPM_Program_Figures_Feed::register_route();
$route = isset( $GLOBALS['routes']['wpcpm/v1']['/program-figures'] ) ? $GLOBALS['routes']['wpcpm/v1']['/program-figures'] : array();
ck(
	'the feed is GET /wp-json/wpcpm/v1/program-figures, public, reading no argument',
	array(
		isset( $route['methods'] ) ? $route['methods'] : null,
		isset( $route['permission_callback'] ) ? $route['permission_callback'] : null,
		isset( $route['callback'] ) ? $route['callback'] : null,
		isset( $route['args'] ),
	),
	array( 'GET', '__return_true', array( 'WPCPM_Program_Figures_Feed', 'rest_figures' ), false )
);

// ---- Off: the copies ----------------------------------------------------------------------

echo "\n=== Off: the copies ===\n";

the_fixture();
set_on_site( false );
$GLOBALS['index_rows'][ sch( 6 ) ] = $GLOBALS['index_rows'][ sch( 1 ) ];
$GLOBALS['roster_counts'][ sch( 6 ) ] = 4;
forget();
$off_before = array( $GLOBALS['writes'], $GLOBALS['opts'], $GLOBALS['pmeta'], count( $GLOBALS['posts'] ) );
$off_answer = WPCPM_Program_Figures_Feed::build( NOW );

ck( 'off, a build writes nothing: no option, no post, no meta', array( $GLOBALS['writes'], $GLOBALS['opts'], $GLOBALS['pmeta'], count( $GLOBALS['posts'] ) ), $off_before );
ck( 'off, schools of the same name have their roster counts summed', $off_answer['now']['by_institution']['Szkoła Źdźbło'], 20 );

$enrollment_or_history = array();
foreach ( $GLOBALS['pqueries'] as $query ) {
	if ( isset( $query['post_type'] ) && in_array( $query['post_type'], array( WPCPM_Enrollments::POST_TYPE, WPCPM_Institution_Audit::POST_TYPE, WPCPM_Mentor_Records::POST_TYPE ), true ) ) {
		$enrollment_or_history[] = $query['post_type'];
	}
}
ck( 'off, no query asks for an enrollment, a history row or a mentor record', $enrollment_or_history, array() );

$record_reads = array();
foreach ( $GLOBALS['pmeta_log'] as $read ) {
	$post = get_post( $read[0] );
	if ( $post && in_array( $post->post_type, array( WPCPM_Enrollments::POST_TYPE, WPCPM_Institution_Audit::POST_TYPE, WPCPM_Mentor_Records::POST_TYPE ), true ) ) {
		$record_reads[] = $read[1];
	}
	if ( WPCPM_Enrollments::META_FEEDBACK === $read[1] ) {
		$record_reads[] = $read[1];
	}
}
ck( 'off, no meta of an enrollment, a history row or a mentor record is read, feedback least of all', $record_reads, array() );
ck( 'off, the list view and the switch\'s steps are not read', array_values( array_intersect( $GLOBALS['opt_reads'], array( WPCPM_People_Views::OPT_LIST, WPCPM_People_Switch::OPT_STEPS ) ) ), array() );
ck( 'off, the roster is asked for each confirmed school that is no test, once', $GLOBALS['roster_asked'], array( sch( 1 ), sch( 5 ), sch( 6 ) ) );

$off_months = array(
	'2026-09' => six( null, null, null, null, null, 1 ),
	'2026-10' => six( null, null, null, null, null, 1 ),
	'2026-11' => six( null, null, null, null, null, 2 ),
	'2026-12' => six( null, null, null, null, null, 0 ),
	'2027-01' => six( null, null, null, null, null, 0 ),
);

ck(
	'off, the whole answer: the five student figures, the tracks, the countries, the two student counts and the feedback null; each confirmed school\'s roster count by name; the mentors from the copies',
	$off_answer,
	array(
		'v'        => 1,
		'built'    => '2027-01-28T02:00:00+00:00',
		'months'   => $off_months,
		'now'      => array(
			'by_track'       => null,
			'by_country'     => null,
			'by_institution' => array(
				'Szkoła Źdźbło'           => 20,
				'Uniwersytet Przykładowy' => '<5',
			),
			'mentors'        => array(
				'active'                  => 1,
				'inactive'                => 1,
				'students_with_mentor'    => null,
				'students_without_mentor' => null,
			),
			'starting_later' => null,
		),
		'feedback' => null,
	)
);
ck( 'off, nothing of a person and no key is in the answer', leaks( $off_answer, $private ), array() );

// ---- Site mode: today ---------------------------------------------------------------------

echo "\n=== Site mode: today ===\n";

the_fixture();
set_on_site( true );
forget();
$opts_before  = $GLOBALS['opts'];
$meta_before  = $GLOBALS['pmeta'];
$posts_before = count( $GLOBALS['posts'] );
$site_answer  = WPCPM_Program_Figures_Feed::build( NOW );
$site_asked   = $GLOBALS['pqueries'];
$site_primed  = $GLOBALS['primed'];

ck( 'a build writes nothing: no option, no post, no meta', array( $GLOBALS['writes'], $GLOBALS['opts'] === $opts_before, $GLOBALS['pmeta'] === $meta_before, count( $GLOBALS['posts'] ) ), array( 0, true, true, $posts_before ) );
ck( 'the answer\'s parts, in order', array_keys( $site_answer ), array( 'v', 'built', 'months', 'now', 'feedback' ) );
ck( 'v and built', array( $site_answer['v'], $site_answer['built'] ), array( 1, '2027-01-28T02:00:00+00:00' ) );
ck( 'today\'s parts, in order', array_keys( $site_answer['now'] ), array( 'by_track', 'by_country', 'by_institution', 'mentors', 'starting_later' ) );
ck( 'by track: each live track, the current enrollments on it; a registered, a spam, a removed and a test school\'s one counted nowhere', $site_answer['now']['by_track'], array( 'track-a' => 4, 'track-b' => 3 ) );
ck( 'the stats page counts as in the program exactly the enrollments the feed counts on its tracks', WPCPM_Program_Stats::answer( null )['scale']['in_program'], array_sum( $site_answer['now']['by_track'] ) );
delete_transient( WPCPM_Program_Stats::TRANSIENT ); // The checks after this one find the store as it was.
$impact = WPCPM_Mentor_Impact::totals();
ck(
	'while nobody starts later and nobody has two enrollments, the mentor impact page counts with a mentor now, and with no active mentor, exactly the students the feed counts, and the same mentor records',
	array( $impact['mentoring']['now'] ?? null, $impact['totals']['no_active_mentor'] ?? null, $impact['totals']['active'] ?? null, $impact['totals']['inactive'] ?? null ),
	array( $site_answer['now']['mentors']['students_with_mentor'], $site_answer['now']['mentors']['students_without_mentor'], $site_answer['now']['mentors']['active'], $site_answer['now']['mentors']['inactive'] )
);
delete_transient( WPCPM_Mentor_Impact::TRANSIENT );
ck( 'nobody starts later while no start date is held', $site_answer['now']['starting_later'], 0 );
// One current enrollment starts tomorrow, one today, one on no real day; a registered one next month.
$held_meta = $GLOBALS['pmeta'];
foreach ( array( 1 => '2027-01-29', 3 => '2027-01-28', 4 => '2027-02-30', 10 => '2027-02-15' ) as $n => $start ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Enrollments::POST_TYPE === $post->post_type && enr( $n ) === $post->post_title ) {
			$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS['start'] ] = array( $start );
		}
	}
}
forget();
$starts = WPCPM_Program_Figures_Feed::build( NOW )['now'];
ck( 'starting later: the current one of tomorrow alone, still counted on its track', array( $starts['starting_later'], array_sum( $starts['by_track'] ) ), array( 1, array_sum( $site_answer['now']['by_track'] ) ) );
$stats_read = new ReflectionMethod( 'WPCPM_Program_Stats', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$stats_read->setAccessible( true );
}
$stats_read = $stats_read->invoke( null );
ck( 'and without it the total is the stats page\'s students in the program at that moment', WPCPM_Program_Stats::build( $stats_read[0], array( 'now' => NOW ) + $stats_read[1] )['scale']['in_program'], array_sum( $starts['by_track'] ) - $starts['starting_later'] );

// The mentor impact page counts as the stats page does: a student from their start day, and a person once (the Mentor
// impact design, section 14). Its read is private, as the stats reader's is, so both are asked for what they hand on.
$impact_read = new ReflectionMethod( 'WPCPM_Mentor_Impact', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$impact_read->setAccessible( true );
}
$impact_read = $impact_read->invoke( null );
$impact_then = WPCPM_Mentor_Impact::build( $impact_read[0], $impact_read[1], array( 'now' => NOW ) + $impact_read[2] );
ck(
	'the mentor impact page leaves out the one who starts tomorrow too: its students in the program are the stats page\'s, and with a mentor now it is under the feed by that one',
	array( $impact_then['mentoring']['now'] + $impact_then['totals']['no_active_mentor'], $starts['mentors']['students_with_mentor'] - $impact_then['mentoring']['now'], $impact_then['totals']['not_started'] ),
	array( array_sum( $starts['by_track'] ) - $starts['starting_later'], 1, 1 )
);

// Two enrollments become one person's by an account, and two more by an address: both readers have to say so alike.
$held_authors = array();
foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Enrollments::POST_TYPE !== $post->post_type ) {
		continue;
	}
	$held_authors[ $post->ID ] = $post->post_author;
	if ( in_array( $post->post_title, array( enr( 3 ), enr( 4 ) ), true ) ) {
		$post->post_author = '9041';
	}
	if ( in_array( $post->post_title, array( enr( 8 ), enr( 9 ) ), true ) ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS['email'] ] = array( 'one.person@example.org' );
	}
}
forget();
$whose = static function ( array $rows ) {
	return array_map(
		static function ( $row ) {
			return $row['person'] ?? null;
		},
		$rows
	);
};
$stats_people  = new ReflectionMethod( 'WPCPM_Program_Stats', 'read' );
$impact_people = new ReflectionMethod( 'WPCPM_Mentor_Impact', 'read' );
if ( PHP_VERSION_ID < 80100 ) {
	$stats_people->setAccessible( true );
	$impact_people->setAccessible( true );
}
$stats_people  = $stats_people->invoke( null );
$impact_people = $impact_people->invoke( null );
$stats_twice   = WPCPM_Program_Stats::build( $stats_people[0], array( 'now' => NOW ) + $stats_people[1] );
$impact_twice  = WPCPM_Mentor_Impact::build( $impact_people[0], $impact_people[1], array( 'now' => NOW ) + $impact_people[2] );
ck(
	'the two readers number the people of one record alike, enrollment by enrollment, and two pairs are one person each',
	array( $whose( $impact_people[1] ) === $whose( $stats_people[0] ), count( $impact_people[1] ) - count( array_unique( array_filter( $whose( $impact_people[1] ), 'is_int' ) ) ) ),
	array( true, 2 )
);
ck(
	'and count the same students in the program, each person once',
	array( $impact_twice['mentoring']['now'] + $impact_twice['totals']['no_active_mentor'], $impact_twice['mentoring']['mentored'] <= $stats_twice['scale']['joined'], $impact_twice['mentoring']['graduates'] <= $stats_twice['outcomes']['graduates'] ),
	array( $stats_twice['scale']['in_program'], true, true )
);
foreach ( $GLOBALS['posts'] as $post ) {
	if ( isset( $held_authors[ $post->ID ] ) ) {
		$post->post_author = $held_authors[ $post->ID ];
	}
}
$GLOBALS['pmeta'] = $held_meta;
forget();
ck( 'by country: the country of each current enrollment\'s school, any stage; no school under none, last', $site_answer['now']['by_country'], array( 'Poland' => '<5', 'Romania' => '<5', 'none' => '<5' ) );
ck( 'by institution: each confirmed school by name, one with none at 0; no school at another stage and no test school', $site_answer['now']['by_institution'], array( 'Szkoła Źdźbło' => '<5', 'Uniwersytet Przykładowy' => 0 ) );
ck( 'mentors: the records by state; the current enrollments on an active mentor (a key held with spaces is that mentor\'s) and the rest', $site_answer['now']['mentors'], array( 'active' => 2, 'inactive' => 1, 'students_with_mentor' => 5, 'students_without_mentor' => 2 ) );

// ---- Site mode: by month -------------------------------------------------------------------

echo "\n=== Site mode: by month ===\n";

$history_queries = array();
foreach ( $site_asked as $query ) {
	if ( isset( $query['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $query['post_type'] ) {
		$history_queries[] = $query;
	}
}
ck( 'the history is read in one query', count( $history_queries ), 1 );
ck(
	'of the two kinds of enrollment row, from the first second of the switch\'s month in UTC, in pages of 500',
	array(
		isset( $history_queries[0]['meta_query'][0]['value'] ) ? $history_queries[0]['meta_query'][0]['value'] : null,
		isset( $history_queries[0]['date_query'][0]['after'] ) ? $history_queries[0]['date_query'][0]['after'] : null,
		isset( $history_queries[0]['date_query'][0]['column'] ) ? $history_queries[0]['date_query'][0]['column'] : null,
		isset( $history_queries[0]['numberposts'] ) ? $history_queries[0]['numberposts'] : null,
	),
	array( array( WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED ), '2026-12-01 00:00:00', 'post_date_gmt', 500 )
);

$site_months = array(
	'2026-09' => six( null, null, null, null, null, 1 ),
	'2026-10' => six( null, null, null, null, null, 1 ),
	'2026-11' => six( null, null, null, null, null, 2 ),
	'2026-12' => six( 1, 2, 1, 1, 0, 0 ),
	'2027-01' => six( 0, 0, 0, 1, 1, 0 ),
);
ck( 'every month from the first activation to this one; null for the five before the switch\'s month', array_keys( $site_answer['months'] ), array_keys( $site_months ) );
ck( 'November, before the switch\'s month: the five null, and its two activations', $site_answer['months']['2026-11'], $site_months['2026-11'] );
ck( 'December: one registration (a spam and a removed one not), two enrolled (a new enrollment twice, an import once), one graduated, the dropped out of its first second; a switch\'s own, a row made by Administrators, an empty source, a fill\'s row, a patch and a pause count for nothing', $site_answer['months']['2026-12'], $site_months['2026-12'] );
ck( 'January: a dropped out and a not continuing; a failed is no figure, and a row after this month is not counted', $site_answer['months']['2027-01'], $site_months['2027-01'] );
ck( 'the whole of the months', $site_answer['months'], $site_months );

// A switch later in its month, one nobody counted for: that month's few days are no month's figures.
$held_steps = $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ];
$switched   = static function ( $at, $now = NOW ) {
	$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => $at ) );
	$GLOBALS['pqueries']                               = array();
	forget();
	return WPCPM_Program_Figures_Feed::build( $now )['months'];
};
$late       = $switched( SWITCHED + 27 * DAY_IN_SECONDS );
$late_reads = array_values( array_filter( $GLOBALS['pqueries'], static function ( $q ) { return isset( $q['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $q['post_type']; } ) );
ck( 'a switch on 28 December: December\'s five are null, not the zeros of its last days, and its mentors stay', $late['2026-12'], six( null, null, null, null, null, $site_months['2026-12']['mentors_activated'] ) );
ck( 'and January, the first whole month, is counted as before', $late['2027-01'], $site_months['2027-01'] );
ck( 'the history is asked from the first second of January', $late_reads[0]['date_query'][0]['after'] ?? null, '2027-01-01 00:00:00' );
ck( 'one second into December is too late for December, the first second is not', array( $switched( SWITCHED + 1 )['2026-12']['registered'], $switched( SWITCHED )['2026-12']['registered'] ), array( null, 1 ) );
$same_month = $switched( SWITCHED + 27 * DAY_IN_SECONDS, SWITCHED + 28 * DAY_IN_SECONDS );
ck( 'the day after the switch no month has the five figures, and the history is not read', array( array_filter( array_column( $same_month, 'registered' ), 'is_int' ), count( array_filter( $GLOBALS['pqueries'], static function ( $q ) { return isset( $q['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $q['post_type']; } ) ) ), array( array(), 0 ) );

// The live site's own switch: December is what was counted for the days before it, and the history from it on.
$counted_before = array( 34, 156, 35, 15, 3, 3 ); // The last: the mentors of Airtable's own list who became active that month.
$december       = static function ( array $since, $activated ) use ( $counted_before ) {
	return six( $counted_before[0] + $since[0], $counted_before[1] + $since[1], $counted_before[2] + $since[2], $counted_before[3] + $since[3], $counted_before[4] + $since[4], $counted_before[5] + $activated );
};
$zero           = $site_months['2026-12']['mentors_activated']; // What the site's own applications give, which the count is added to.
ck( 'the live switch: December holds the count of the days before it, and none of the moves the history holds from those days', $switched( SWITCHED_LIVE )['2026-12'], $december( array( 0, 0, 0, 0, 0 ), $zero ) );
$live_reads = array_values( array_filter( $GLOBALS['pqueries'], static function ( $q ) { return isset( $q['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $q['post_type']; } ) );
ck( 'the history is asked from the second of the switch', $live_reads[0]['date_query'][0]['after'] ?? null, '2026-12-27 23:05:19' );
ck( 'ten minutes after the switch December already shows its number to date', $switched( SWITCHED_LIVE, SWITCHED_LIVE + 600 )['2026-12'], $december( array( 0, 0, 0, 0, 0 ), $zero ) );
$held_posts = $GLOBALS['posts'];
$held_meta  = $GLOBALS['pmeta'];
$held_now   = $GLOBALS['now'];
moved( SWITCHED_LIVE - 1, 4, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::DROPPED_OUT );
moved( SWITCHED_LIVE, 1, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::GRADUATED );
made( utc( 2026, 12, 29 ), 5, 'registration' );
moved( utc( 2026, 12, 30 ), 5, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
moved( utc( 2026, 12, 31, 23, 59, 59 ), 3, WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::NOT_MOVING_FORWARD );
$GLOBALS['now'] = $held_now;
$with_moves     = $switched( SWITCHED_LIVE );
ck( 'what the site records from the switch\'s second to the last of December is added; the second before it is not', $with_moves['2026-12'], $december( array( 1, 1, 1, 0, 1 ), $zero ) );
ck( 'January and November are as they were: nothing of the count reaches them', array( $with_moves['2027-01'], $with_moves['2026-11'] ), array( $site_months['2027-01'], $site_months['2026-11'] ) );
$GLOBALS['posts'] = $held_posts;
$GLOBALS['pmeta'] = $held_meta;
ck( 'a switch a second later, a minute earlier or a day after has no such count: its December is null', array( $switched( SWITCHED_LIVE + 1 )['2026-12']['graduated'], $switched( SWITCHED_LIVE - 60 )['2026-12']['graduated'], $switched( SWITCHED_LIVE + DAY_IN_SECONDS )['2026-12']['graduated'] ), array( null, null, null ) );
ck( 'a switch still to come counts nothing yet: the second before it December is null, at it the count is there', array( $switched( SWITCHED_LIVE, SWITCHED_LIVE - 1 )['2026-12']['graduated'], $switched( SWITCHED_LIVE, SWITCHED_LIVE )['2026-12']['graduated'] ), array( null, 35 ) );
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
ck( 'nor does a switch of 1 January while the site\'s clock, ahead of UTC, already shows January', $switched( gmmktime( 0, 0, 0, 1, 1, 2027 ), gmmktime( 23, 0, 0, 12, 31, 2026 ) )['2027-01']['graduated'], null );
$GLOBALS['site_offset'] = 0;
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = $held_steps;
forget();

// The mentors activated agree with the applications feed's, month for month, on either clock.
foreach ( array( 0, 2 * HOUR_IN_SECONDS ) as $offset ) {
	$GLOBALS['site_offset'] = $offset;
	$theirs                 = WPCPM_Mentor_Application_Feed::build( NOW )['months'];
	$ours                   = WPCPM_Program_Figures_Feed::build( NOW )['months'];
	$agree                  = array();
	foreach ( $theirs as $month => $row ) {
		if ( $row['activated'] > 0 || isset( $ours[ $month ] ) ) {
			$agree[ $month ] = isset( $ours[ $month ] ) ? $ours[ $month ]['mentors_activated'] : 'missing';
		}
	}
	$want = array();
	foreach ( $theirs as $month => $row ) {
		if ( $row['activated'] > 0 || isset( $ours[ $month ] ) ) {
			$want[ $month ] = $row['activated'];
		}
	}
	ck( sprintf( 'the mentors activated are the applications feed\'s, month for month, the site %d hours ahead of UTC', $offset / HOUR_IN_SECONDS ), $agree, $want );
}
ck( 'two hours ahead, the last half hour of November is December\'s on the site\'s clock', array( $ours['2026-11']['mentors_activated'], $ours['2026-12']['mentors_activated'] ), array( 1, 1 ) );

// The line ends at the later of this month in UTC and this month on the site's clock, so neither feed's month is cut.
$GLOBALS['site_offset'] = 2 * HOUR_IN_SECONDS;
$late                   = WPCPM_Program_Figures_Feed::build( utc( 2027, 1, 31, 23 ) )['months'];
$GLOBALS['site_offset'] = -5 * HOUR_IN_SECONDS;
$early                  = WPCPM_Program_Figures_Feed::build( utc( 2027, 2, 1, 2 ) )['months'];
$GLOBALS['site_offset'] = 0;
ck( 'the months end in February in the last hour of January in UTC on a site two hours ahead, and in the first hours of February in UTC on a site five hours behind', array( array_key_last( $late ), array_key_last( $early ) ), array( '2027-02', '2027-02' ) );

// ---- Feedback ------------------------------------------------------------------------------

echo "\n=== Site mode: feedback ===\n";

$feedback = $site_answer['feedback'];

ck( 'every rating and choice question of every form, the consents left out, in the forms\' order', array_keys( $feedback ), counted_columns() );
ck( 'the rating: each answer as stored, how many hold it, by number; past its scale, a spam, a removed and a test school\'s answer counted nowhere', $feedback[ RATING ], array( 4 => '<5', 5 => '<5' ) );
ck( 'and in the order of its numbers', array_keys( $feedback[ RATING ] ), array( 4, 5 ) );
ck( 'a choice: as the question offers its choices, in their order; one it does not offer left out', $feedback[ CLARITY ], array( 'Very clear' => '<5', 'Neutral' => '<5' ) );
ck( 'a later form\'s choice, answered by a registered enrollment', $feedback[ HOURS ], array( 'No' => '<5' ) );
ck( 'a free text, a quote, a tick and a consent are not columns of the answer', array( isset( $feedback[ HELPED ] ), isset( $feedback[ QUOTE ] ), isset( $feedback[ CONTACT ] ), isset( $feedback[ LISTED ] ) ), array( false, false, false, false ) );
ck( 'a question nobody answered is an empty object', $feedback[ LANGUAGE ] instanceof stdClass && array() === get_object_vars( $feedback[ LANGUAGE ] ), true );

$ids_queries = array();
foreach ( $site_asked as $query ) {
	if ( isset( $query['post_type'], $query['fields'] ) && WPCPM_Enrollments::POST_TYPE === $query['post_type'] && 'ids' === $query['fields'] ) {
		$ids_queries[] = $query;
	}
}
$live_ids = array();
foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Enrollments::POST_TYPE === $post->post_type && in_array( $post->post_status, WPCPM_Enrollments::READ_STATUSES, true ) ) {
		$live_ids[] = $post->ID;
	}
}
ck( 'the enrollments are read for it in one query of IDs, every live one, and one prime of their meta', array( count( $ids_queries ), isset( $ids_queries[0]['post_status'] ) ? $ids_queries[0]['post_status'] : null, isset( $ids_queries[0]['numberposts'] ) ? $ids_queries[0]['numberposts'] : null, in_array( array( 'post', $live_ids ), $site_primed, true ) ), array( 1, WPCPM_Enrollments::READ_STATUSES, 500, true ) );

// ---- Never a person ------------------------------------------------------------------------

echo "\n=== Never a person ===\n";

ck( 'site mode, nothing of a person, no key, no test school and no school at another stage is in the answer', leaks( $site_answer, $private ), array() );

$json = as_json( $site_answer );
ck( 'as a reader receives it: the months, today\'s maps and an unanswered question are objects, a rating\'s numbers are keys', array( false !== strpos( $json, '"months":{"2026-09":{' ), false !== strpos( $json, '"' . RATING . '":{"4":"<5","5":"<5"}' ), false !== strpos( $json, '"' . LANGUAGE . '":{}' ), false !== strpos( $json, '"by_country":{"Poland":"<5","Romania":"<5","none":"<5"}' ) ), array( true, true, true, true ) );

// ---- Site mode before the switch is stamped -------------------------------------------------

echo "\n=== Site mode, no switch stamped ===\n";

unset( $GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] );
forget();
$unstamped = WPCPM_Program_Figures_Feed::build( NOW );
$fives     = array();
foreach ( $unstamped['months'] as $month => $row ) {
	$fives[ $month ] = array_slice( $row, 0, 5 );
}
ck( 'with no switch stamped, every month\'s five student figures are null, and the history is not read', array( array_unique( array_map( 'serialize', $fives ) ), count( array_filter( $GLOBALS['pqueries'], static function ( $q ) { return isset( $q['post_type'] ) && WPCPM_Institution_Audit::POST_TYPE === $q['post_type']; } ) ) ), array( array( '2026-09' => serialize( array_fill_keys( array( 'registered', 'enrolled', 'graduated', 'dropped_out', 'not_continuing' ), null ) ) ), 0 ) );
ck( 'and the mentors activated are as before', array_column( $unstamped['months'], 'mentors_activated' ), array( 1, 1, 2, 0, 0 ) );

// ---- Odd rows ------------------------------------------------------------------------------

echo "\n=== Odd rows ===\n";

the_fixture();
set_on_site( true );

// A second confirmed school of the same name, held with a space after it; a confirmed school with no name; one whose
// name has a record ID's shape; a school the sync remembers as a test and the index no longer holds.
$GLOBALS['index_rows'][ sch( 6 ) ] = array(
	'name'         => 'Szkoła Źdźbło ',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => 'recCOUNTRYPL00001',
	'country_name' => ' Poland',
);
$GLOBALS['index_rows'][ sch( 7 ) ] = array(
	'name'         => '',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => '',
	'country_name' => 'recCOUNTRYRO00001',
);
$GLOBALS['index_rows'][ sch( 8 ) ] = array(
	'name'         => 'recABCDEFGHIJKLMN',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => 'recCOUNTRYRO00001',
	'country_name' => 'Romania',
);
$GLOBALS['opts'][ WPCPM_Test_Institutions::OPTION ] = array( sch( 9 ) );

// One at the second school on a track the site no longer runs; one at the nameless school with a track that is no
// key; one at the remembered test school.
an_enrollment(
	14,
	array(
		'name'        => 'Student Fourteen',
		'track'       => 'track-old',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'institution' => sch( 6 ),
	)
);
an_enrollment(
	15,
	array(
		'name'        => 'Student Fifteen',
		'track'       => 'Not a key!',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'institution' => sch( 7 ),
	)
);
an_enrollment(
	16,
	array(
		'name'        => 'Student Sixteen',
		'track'       => 'track-b',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'institution' => sch( 9 ),
	)
);

$odd = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'by track: a key the site no longer runs after the live ones, sorted; a track that is no key under none, last', $odd['now']['by_track'], array( 'track-a' => 4, 'track-b' => 3, 'track-old' => 1, 'none' => 1 ) );
ck( 'by institution: two schools of one name summed under it; a school with no name and one named like a record ID left out', $odd['now']['by_institution'], array( 'Szkoła Źdźbło' => 5, 'Uniwersytet Przykładowy' => 0 ) );
ck( 'by country: a country held with a space is that country; a country shaped like a record ID under none; a remembered test school counted nowhere', $odd['now']['by_country'], array( 'Poland' => 5, 'Romania' => '<5', 'none' => '<5' ) );
ck( 'and the students on no active mentor', $odd['now']['mentors'], array( 'active' => 2, 'inactive' => 1, 'students_with_mentor' => 5, 'students_without_mentor' => 4 ) );
ck( 'nothing of a person and no key is in it', leaks( $odd, array_merge( $private, array( 'Student Fourteen', 'Student Fifteen', 'Student Sixteen', 'Not a key!' ) ) ), array() );

// ---- New enrollments and stored values ----------------------------------------------------

the_fixture();
set_on_site( true );
moved( utc( 2027, 1, 9 ), 2, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::ENROLLED );
$resumed = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'a lone resume from Paused does not add a new enrollment in January', $resumed['months']['2027-01']['enrolled'], 0 );
moved( utc( 2027, 1, 10 ), 3, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::ENROLLED );
$returned = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'a return from Pending graduation does not add a new enrollment in January', $returned['months']['2027-01']['enrolled'], 0 );
moved( utc( 2027, 1, 11 ), 9, WPCPM_Enrollment_States::DROPPED_OUT, WPCPM_Enrollment_States::ENROLLED );
$reopened = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'a Reopen does not add a new enrollment in January', $reopened['months']['2027-01']['enrolled'], 0 );

// Read stored values directly, without rebuilding and trimming the list first.
the_fixture();
set_on_site( true );
$stored = WPCPM_People_Views::build_list();
$stored['enrollments'][ enr( 1 ) ]['key'] = ' ' . enr( 1 ) . ' ';
$stored['enrollments'][ enr( 13 ) ]['institution'] = ' ' . sch( 2 ) . ' ';
$stored['enrollments'][ enr( 1 ) ]['mentor'] = ' ' . mnt( 1 ) . ' ';
$stored['enrollments'][ enr( 1 ) ]['institution'] = ' ' . sch( 1 ) . ' ';
$stored['enrollments'][ enr( 1 ) ]['track'] = ' track-a ';
$stored['enrollments'][ enr( 1 ) ]['state'] = ' enrolled ';
$stored['mentors'][ mnt( 1 ) ]['key'] = ' ' . mnt( 1 ) . ' ';
$stored['mentors'][ mnt( 1 ) ]['state'] = ' active ';
$GLOBALS['index_rows'][ sch( 1 ) ]['stage'] = ' ' . WPCPM_Institution_Agreement::STAGE_CONFIRMED . ' ';
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $stored;
$padded = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'a key held with spaces is that mentor\'s in the stored list', $padded['now']['mentors'], $site_answer['now']['mentors'] );
ck( 'a school ID held with spaces counts for that confirmed school', $padded['now']['by_institution'], $site_answer['now']['by_institution'] );
ck( 'a track and state held with spaces count for that track', $padded['now']['by_track'], $site_answer['now']['by_track'] );

// ---- Paged reads --------------------------------------------------------------------------

/** Check page boundaries, meta priming and release before each following query. */
function pages_of( $type ) {
	$pages = array();
	$pending = array();
	$primed = array();
	$clean = true;
	foreach ( $GLOBALS['page_events'] as $event ) {
		if ( 'query' === $event[0] ) {
			if ( $pending ) { $clean = false; }
			if ( $type === $event[1] ) {
				$pages[] = $event[2];
				foreach ( $event[2] as $id ) { $pending[ $id ] = array( 'posts' => true, 'post_meta' => true ); }
			}
		} elseif ( 'prime' === $event[0] ) {
			foreach ( $event[1] as $id ) { if ( isset( $pending[ $id ] ) ) { $primed[ $id ] = true; } }
		} elseif ( 'meta' === $event[0] && isset( $pending[ $event[1] ] ) && ! isset( $primed[ $event[1] ] ) ) {
			$clean = false;
		} elseif ( 'delete' === $event[0] ) {
			unset( $pending[ $event[1] ][ $event[2] ] );
			if ( empty( $pending[ $event[1] ] ) ) { unset( $pending[ $event[1] ] ); }
		}
	}
	return array( $pages, $clean && ! $pending );
}

the_fixture();
set_on_site( true );
foreach ( $GLOBALS['posts'] as $id => $post ) {
	if ( WPCPM_Institution_Audit::POST_TYPE === $post->post_type ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] ); }
}
$history_ids = array();
for ( $i = 0; $i < 1201; ++$i ) {
	// Distinct IDs with gaps and nonchronological dates; the only new graduation is on the last page.
	$GLOBALS['next_id'] += 2;
	moved( utc( 2026, 12, 1 + $i % 20 ), 1, WPCPM_Enrollment_States::REGISTERED, WPCPM_Enrollment_States::ENROLLED );
	$history_ids[] = $GLOBALS['next_id'] - 1;
}
$GLOBALS['pmeta'][ $history_ids[1200] ][ WPCPM_Institution_Audit::META_DATA ] = array( array( 'from' => 'pending_graduation', 'to' => 'graduated' ) );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = WPCPM_People_Views::build_list();
forget();
$paged = WPCPM_Program_Figures_Feed::build( NOW );
list( $pages, $released ) = pages_of( WPCPM_Institution_Audit::POST_TYPE );
ck( '1201 history rows are read by ascending ID in three pages', $pages, array_chunk( $history_ids, 500 ) );
$history_queries = array_values( array_filter( $GLOBALS['query_pages'], static function ( $page ) { return WPCPM_Institution_Audit::POST_TYPE === $page[0]['post_type']; } ) );
$shape = array();
foreach ( $history_queries as $page ) {
	$shape[] = array( $page[0]['numberposts'], $page[0]['orderby'], $page[0]['order'], isset( $page[0]['cache_results'] ) ? $page[0]['cache_results'] : null, $page[2] );
}
ck( 'history queries use 500 rows, ID ascending and a strict cursor above the preceding page without retaining query caches', $shape, array(
	array( 500, 'ID', 'ASC', false, ' AND wp_posts.ID > 0' ),
	array( 500, 'ID', 'ASC', false, ' AND wp_posts.ID > ' . $history_ids[499] ),
	array( 500, 'ID', 'ASC', false, ' AND wp_posts.ID > ' . $history_ids[999] ),
) );
ck( 'each history page is primed before counting and its post and meta caches released before the next query', $released, true );
ck( 'the history keeps a new figure on the last page and counts an enrollment once across pages', $paged['months']['2026-12'], six( 0, 1, 1, 0, 0, 0 ) );
$GLOBALS['one_page'] = true;
$single = WPCPM_Program_Figures_Feed::build( NOW );
$GLOBALS['one_page'] = false;
ck( 'the paged history has the same answer as a single page', as_json( $paged ), as_json( $single ) );

// Exactly 501 live enrollments, feedback on the last one, and a removed enrollment after it.
the_fixture();
set_on_site( true );
foreach ( $GLOBALS['posts'] as $id => $post ) {
	if ( WPCPM_Enrollments::POST_TYPE === $post->post_type ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] ); }
}
$feedback_ids = array();
for ( $i = 1; $i <= 501; ++$i ) {
	$feedback_ids[] = an_enrollment( $i, array( 'state' => 'enrolled', 'track' => 'track-a', 'feedback' => array( 'f1' => array( 'answers' => array( RATING => 501 === $i ? '5' : '4' ) ) ) ) );
}
an_enrollment( 502, array( 'state' => 'enrolled', 'feedback' => array( 'f1' => array( 'answers' => array( RATING => '1' ) ) ) ), WPCPM_People_Keys::STATUS_REMOVED );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = WPCPM_People_Views::build_list();
forget();
$paged_feedback = WPCPM_Program_Figures_Feed::build( NOW );
list( $pages, $released ) = pages_of( WPCPM_Enrollments::POST_TYPE );
ck( '501 live enrollments are read by ascending ID in two feedback pages', $pages, array_chunk( $feedback_ids, 500 ) );
ck( 'each feedback page is primed before counting and its post and meta caches released before the next query', $released, true );
ck( 'feedback includes the second page and excludes the removed enrollment', $paged_feedback['feedback'][ RATING ], array( 4 => 500, 5 => '<5' ) );
$GLOBALS['one_page'] = true;
$single_feedback = WPCPM_Program_Figures_Feed::build( NOW );
$GLOBALS['one_page'] = false;
ck( 'the paged feedback has the same answer as a single page', as_json( $paged_feedback ), as_json( $single_feedback ) );
ck( 'the page cursor leaves unrelated queries alone', array_values( array_unique( $GLOBALS['unrelated_where'] ) ), array( ' WHERE unrelated' ) );
ck( 'the paging filter is removed after both walks', empty( $GLOBALS['filters']['posts_where'] ), true );

$GLOBALS['query_failure'] = true;
$threw = false;
try {
	WPCPM_Program_Figures_Feed::build( NOW );
} catch ( RuntimeException $error ) {
	$threw = true;
}
$GLOBALS['query_failure'] = false;
ck( 'a failed page read removes its cursor filter', array( $threw, empty( $GLOBALS['filters']['posts_where'] ) ), array( true, true ) );

// ---- An empty site -------------------------------------------------------------------------

echo "\n=== An empty site ===\n";

$GLOBALS['opts']        = array( WPCPM_People_Switch::OPT_STEPS => array( 7 => array( 'at' => SWITCHED ) ) );
$GLOBALS['posts']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['index_rows']  = array();
$GLOBALS['live_tracks'] = array();
set_on_site( true );
$empty = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'site mode, nothing held: the months, the three maps and the mentors\' counts are empty objects and zeros', array( $empty['months'] instanceof stdClass, $empty['now']['by_track'] instanceof stdClass, $empty['now']['by_country'] instanceof stdClass, $empty['now']['by_institution'] instanceof stdClass, $empty['now']['mentors'] ), array( true, true, true, true, array( 'active' => 0, 'inactive' => 0, 'students_with_mentor' => 0, 'students_without_mentor' => 0 ) ) );
set_on_site( false );
$empty_off = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'off, nothing held: the months and the schools are empty objects', array( $empty_off['months'] instanceof stdClass, $empty_off['now']['by_institution'] instanceof stdClass ), array( true, true ) );

set_on_site( true );
$GLOBALS['opts'][ WPCPM_People_Switch::OPT_STEPS ] = array( 7 => array( 'at' => SWITCHED_LIVE ) );
forget();
ck( 'the live switch, nothing recorded since: December is still there with what was counted before it, January with zeros', WPCPM_Program_Figures_Feed::build( NOW )['months'], array( '2026-12' => six( 34, 156, 35, 15, 3, 3 ), '2027-01' => six( 0, 0, 0, 0, 0, 0 ) ) );
set_on_site( false );

// ---- Small-count rule -----------------------------------------------------------------------

echo "\n=== Small-count rule ===\n";

the_fixture();
set_on_site( false );
$GLOBALS['index_rows'][ sch( 10 ) ] = array(
	'name'         => 'School Five',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => 'recCOUNTRYDE00001',
	'country_name' => 'Germany',
);
$GLOBALS['index_rows'][ sch( 11 ) ] = array(
	'name'         => 'School Zero',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => 'recCOUNTRYES00001',
	'country_name' => 'Spain',
);
$GLOBALS['roster_counts'][ sch( 10 ) ] = 5;
$GLOBALS['roster_counts'][ sch( 11 ) ] = 0;
$off_small = WPCPM_Program_Figures_Feed::build( NOW );
ck(
	'off: small-count rule turns 3 into "<5", keeps 5 and 0, and leaves nulls as they are',
	array(
		$off_small['now']['by_institution']['Uniwersytet Przykładowy'],
		$off_small['now']['by_institution']['School Five'],
		$off_small['now']['by_institution']['School Zero'],
		$off_small['now']['by_track'],
		$off_small['now']['by_country'],
		$off_small['now']['mentors']['students_with_mentor'],
		$off_small['now']['mentors']['students_without_mentor'],
		$off_small['feedback'],
		$off_small['months']['2026-12']['registered'],
	),
	array( '<5', 5, 0, null, null, null, null, null, null )
);

the_fixture();
set_on_site( true );
$GLOBALS['index_rows'][ sch( 10 ) ] = array(
	'name'         => 'School Five',
	'stage'        => WPCPM_Institution_Agreement::STAGE_CONFIRMED,
	'country'      => 'recCOUNTRYDE00001',
	'country_name' => 'Germany',
);
$GLOBALS['index_rows'][ sch( 11 ) ] = array(
	'name'         => 'School One',
	'stage'        => 'Interested',
	'country'      => 'recCOUNTRYES00001',
	'country_name' => 'Spain',
);
for ( $i = 20; $i < 25; ++$i ) {
	an_enrollment(
		$i,
		array(
			'name'        => 'Student ' . $i,
			'email'       => 'student.' . $i . '@example.org',
			'username'    => 'student-' . $i,
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( 10 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array( RATING => '3' ),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 25 ),
				),
			),
		)
	);
}
for ( $i = 25; $i < 27; ++$i ) {
	an_enrollment(
		$i,
		array(
			'name'        => 'Student ' . $i,
			'email'       => 'student.' . $i . '@example.org',
			'username'    => 'student-' . $i,
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::GRADUATED,
			'institution' => sch( 10 ),
			'mentor'      => mnt( 1 ),
			'feedback'    => array(
				'f1' => array(
					'answers' => array( RATING => '3' ),
					'mentor'  => mnt( 1 ),
					'time'    => utc( 2026, 12, 26 ),
				),
			),
		)
	);
}
an_enrollment(
	27,
	array(
		'name'        => 'Student 27',
		'email'       => 'student.27@example.org',
		'username'    => 'student-27',
		'track'       => 'track-a',
		'state'       => WPCPM_Enrollment_States::ENROLLED,
		'institution' => sch( 11 ),
		'mentor'      => mnt( 1 ),
	)
);
$site_small = WPCPM_Program_Figures_Feed::build( NOW );
ck(
	'site mode: school of 4 reads "<5", school of 5 reads 5, school of 0 reads 0',
	$site_small['now']['by_institution'],
	array(
		'School Five'             => 5,
		'Szkoła Źdźbło'           => '<5',
		'Uniwersytet Przykładowy' => 0,
	)
);
ck(
	'site mode: country of 1 reads "<5" and country of 5 reads 5',
	array(
		$site_small['now']['by_country']['Spain'],
		$site_small['now']['by_country']['Germany'],
		$site_small['now']['by_country']['Poland'],
	),
	array( '<5', 5, '<5' )
);
ck(
	'site mode: feedback answer of 2 reads "<5" and feedback answer of 7 reads 5',
	$site_small['feedback'][ RATING ],
	array(
		3 => 5,
		4 => '<5',
		5 => '<5',
	)
);
ck(
	'site mode: by_track 3 and students_without_mentor 2 stay numbers, and months counts stay numbers',
	array(
		$site_small['now']['by_track']['track-b'],
		$site_small['now']['mentors']['students_without_mentor'],
		$site_small['months']['2026-12'],
	),
	array( 3, 2, six( 1, 2, 1, 1, 0, 0 ) )
);

// ---- Counts of five or more, to the nearest five --------------------------------------------

echo "\n=== Counts to the nearest five ===\n";

/** Forget every enrollment and the stored list view, so a fixture of its own is all that is counted. */
function clear_enrollments() {
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Enrollments::POST_TYPE === $post->post_type ) {
			unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
		}
	}
	unset( $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] );
}

/** A school in the index, in a country. */
function a_school( $n, $name, $country, $stage = null ) {
	$GLOBALS['index_rows'][ sch( $n ) ] = array(
		'name'         => $name,
		'stage'        => null === $stage ? WPCPM_Institution_Agreement::STAGE_CONFIRMED : $stage,
		'country'      => 'recCOUNTRY' . sprintf( '%07d', abs( crc32( $country ) ) % 10000000 ),
		'country_name' => $country,
	);
}

/**
 * Enrollments of one school (or none), one after the other from a number.
 *
 * @param int         $first  The first enrollment's number.
 * @param int         $count  How many.
 * @param string      $school A school's record ID, or '' for none.
 * @param string      $state  Their state.
 * @param array       $extra  More fields, as `an_enrollment()` takes them.
 * @return int The number after the last one.
 */
function students_at( $first, $count, $school, $state = WPCPM_Enrollment_States::ENROLLED, array $extra = array() ) {
	for ( $i = 0; $i < $count; ++$i ) {
		an_enrollment(
			$first + $i,
			array_merge(
				array(
					'name'        => 'Student ' . ( $first + $i ),
					'email'       => 'student.' . ( $first + $i ) . '@example.org',
					'username'    => 'student-' . ( $first + $i ),
					'track'       => 'track-a',
					'state'       => $state,
					'institution' => $school,
					'mentor'      => mnt( 1 ),
				),
				$extra
			)
		);
	}
	return $first + $count;
}

/** One form's answers, for an enrollment's feedback. */
function answered( $form, array $answers ) {
	return array(
		$form => array(
			'answers' => $answers,
			'mentor'  => mnt( 1 ),
			'time'    => utc( 2026, 12, 25 ),
		),
	);
}

// Each edge of the rule, by school, by country and by answer: 0 stays 0, 1 to 4 is "<5", 5 or more is the nearest multiple of 5.
$edges = array( 0, 1, 4, 5, 7, 8, 12, 13, 17, 18, 22, 23, 302, 303 );
$given = array(
	0  => 0,
	1  => '<5',
	4  => '<5',
	5  => 5,
	7  => 5,
	8  => 10,
	12 => 10,
	13 => 15,
	17 => 15,
	18 => 20,
	22 => 20,
	23 => 25,
	302 => 300,
	303 => 305,
);

the_fixture();
set_on_site( true );
clear_enrollments();
$GLOBALS['index_rows'] = array();
$number                = 300;
foreach ( $edges as $i => $edge ) {
	a_school( 40 + $i, 'Edge School ' . $edge, 'Edge Country ' . $edge );
	$number = students_at( $number, $edge, sch( 40 + $i ) );
}
$edge_answer = WPCPM_Program_Figures_Feed::build( NOW );
$got_schools = array();
$got_lands   = array();
foreach ( $edges as $edge ) {
	$got_schools[ $edge ] = $edge_answer['now']['by_institution'][ 'Edge School ' . $edge ];
	$got_lands[ $edge ]   = isset( $edge_answer['now']['by_country'][ 'Edge Country ' . $edge ] ) ? $edge_answer['now']['by_country'][ 'Edge Country ' . $edge ] : null;
}
$given_lands = $given;
$given_lands[0] = null;
ck( 'by institution: counts through 303 are given to the nearest five, with small counts hidden', $got_schools, $given );
ck( 'by country: the same edges, a country with nobody not listed', $got_lands, $given_lands );
ck(
	'by track and the student counts of the same fixture stay exact',
	array( $edge_answer['now']['by_track']['track-a'], $edge_answer['now']['mentors']['students_with_mentor'], $edge_answer['now']['mentors']['students_without_mentor'] ),
	array( 735, 735, 0 )
);

// The same edges off, from the copies' rosters.
the_fixture();
set_on_site( false );
$GLOBALS['index_rows']    = array();
$GLOBALS['roster_counts'] = array();
foreach ( $edges as $i => $edge ) {
	a_school( 40 + $i, 'Edge School ' . $edge, 'Edge Country ' . $edge );
	$GLOBALS['roster_counts'][ sch( 40 + $i ) ] = $edge;
}
$edge_off = WPCPM_Program_Figures_Feed::build( NOW );
$got_off  = array();
foreach ( $edges as $edge ) {
	$got_off[ $edge ] = $edge_off['now']['by_institution'][ 'Edge School ' . $edge ];
}
ck( 'off, by institution: the same edges', $got_off, $given );

// The same edges by answer: a rating's five numbers and a choice's three answers.
the_fixture();
set_on_site( true );
clear_enrollments();
$GLOBALS['index_rows'] = array();
$number                = 300;
foreach ( array( 1 => 1, 2 => 4, 3 => 5, 4 => 7, 5 => 8 ) as $stars => $how_many ) {
	$number = students_at( $number, $how_many, '', WPCPM_Enrollment_States::ENROLLED, array( 'feedback' => answered( 'f1', array( RATING => (string) $stars ) ) ) );
}
foreach ( array( 'Very clear' => 12, 'Clear enough' => 13, 'Neutral' => 17 ) as $choice => $how_many ) {
	$number = students_at( $number, $how_many, '', WPCPM_Enrollment_States::ENROLLED, array( 'feedback' => answered( 'f1', array( CLARITY => $choice ) ) ) );
}
$edge_feedback = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'by answer, a rating: 1, 4, 5, 7 and 8 are "<5", "<5", 5, 5 and 10', $edge_feedback['feedback'][ RATING ], array( 1 => '<5', 2 => '<5', 3 => 5, 4 => 5, 5 => 10 ) );
ck( 'by answer, a choice: 12, 13 and 17 are 10, 15 and 15', $edge_feedback['feedback'][ CLARITY ], array( 'Very clear' => 10, 'Clear enough' => 15, 'Neutral' => 15 ) );

// What the answer shows no longer adds up to what it hides: the three subtractions that gave a hidden count back.
the_fixture();
set_on_site( true );
clear_enrollments();
a_school( 10, 'School Five', 'Germany' );
a_school( 11, 'School Six', 'Germany' );
a_school( 12, 'School Seven', 'Spain', 'Interested' );
$rating_cols = array();
foreach ( WPCPM_Student_Feedback::forms()['f1']['fields'] as $column => $spec ) {
	if ( 'rating' === $spec['type'] ) {
		$rating_cols[] = $column;
	}
}
$first_rating  = $rating_cols[0];
$second_rating = $rating_cols[1];
// Germany: five at School Five and two at School Six. Spain: one, at a school not confirmed.
foreach ( array( 10, 10, 10, 10, 10, 11, 11, 12 ) as $i => $school ) {
	an_enrollment(
		30 + $i,
		array(
			'name'        => 'Student P' . $i,
			'email'       => 'p' . $i . '@example.org',
			'username'    => 'p-' . $i,
			'track'       => 'track-a',
			'state'       => WPCPM_Enrollment_States::ENROLLED,
			'institution' => sch( $school ),
			'mentor'      => mnt( 1 ),
			'feedback'    => $i < 7 ? answered( 'f1', array( $first_rating => '5', $second_rating => $i < 5 ? '4' : '5' ) ) : array(),
		)
	);
}
$play = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'the shown figures: Germany 7 as 5, Spain 1 as "<5"; School Five 5, School Six 2 as "<5"', array( $play['now']['by_country'], $play['now']['by_institution']['School Five'], $play['now']['by_institution']['School Six'] ), array( array( 'Germany' => 5, 'Spain' => '<5' ), 5, '<5' ) );

$ints            = static function ( $map ) {
	return array_sum( array_filter( (array) $map, 'is_int' ) );
};
$total_current   = $ints( $play['now']['by_track'] );
$derived_country = $total_current - $ints( $play['now']['by_country'] );
$derived_school  = $play['now']['by_country']['Germany'] - $play['now']['by_institution']['School Five'];
$derived_answer  = $ints( $play['feedback'][ $first_rating ] ) - $ints( $play['feedback'][ $second_rating ] );
ck(
	'subtracting the shown from the total does not give the hidden country, the hidden school or the hidden answer (1, 2 and 2)',
	array( $derived_country, $derived_school, $derived_answer ),
	array( 3, 0, 0 )
);

// Counts of exactly five on every counting path, so a fault that doubles or drops one changes the answer.
the_fixture();
set_on_site( true );
clear_enrollments();
$GLOBALS['index_rows'] = array();
a_school( 50, 'Five School', 'Germany' );
a_school( 51, 'Interested School', 'Spain', 'Interested' );
$number = 300;
// Five at a confirmed school, each with a rating and a choice.
$number = students_at( $number, 5, sch( 50 ), WPCPM_Enrollment_States::ENROLLED, array( 'feedback' => answered( 'f1', array( RATING => '4', CLARITY => 'Neutral' ) ) ) );
// Five at no school, and five at a school not confirmed.
$number = students_at( $number, 5, '' );
$number = students_at( $number, 5, sch( 51 ) );
// Five registered, who wait for a decision and answered a later form: not today's counts, but their answers.
$number = students_at( $number, 5, sch( 50 ), WPCPM_Enrollment_States::REGISTERED, array( 'feedback' => answered( 'f2', array( HOURS => 'No' ) ) ) );
$fives  = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'by country: five at a confirmed school, five at no school and five at a school not confirmed, each five', $fives['now']['by_country'], array( 'Germany' => 5, 'Spain' => 5, 'none' => 5 ) );
ck( 'by institution: the confirmed school five, the registered not counted', $fives['now']['by_institution'], array( 'Five School' => 5 ) );
ck(
	'by answer: a rating, a choice and a later form\'s choice, five each',
	array( $fives['feedback'][ RATING ], $fives['feedback'][ CLARITY ], $fives['feedback'][ HOURS ] ),
	array( array( 4 => 5 ), array( 'Neutral' => 5 ), array( 'No' => 5 ) )
);

the_fixture();
set_on_site( false );
$GLOBALS['index_rows']    = array();
$GLOBALS['roster_counts'] = array();
a_school( 50, 'Five School', 'Germany' );
a_school( 51, 'Twin School', 'Germany' );
a_school( 52, 'Twin School', 'Germany' );
$GLOBALS['roster_counts'][ sch( 50 ) ] = 5;
$GLOBALS['roster_counts'][ sch( 51 ) ] = 3;
$GLOBALS['roster_counts'][ sch( 52 ) ] = 2;
$fives_off = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'off, by institution: a roster of five, and two schools of one name with three and two, each five', $fives_off['now']['by_institution'], array( 'Five School' => 5, 'Twin School' => 5 ) );

// ---- Departments: by institution -------------------------------------------------------------

echo "\n=== Departments: an institution's records counted together ===\n";

/** A school that is part of an institution. */
function a_department( $n, $name, $part_of, $stage = null ) {
	a_school( $n, $name, 'Germany', $stage );
	$GLOBALS['index_rows'][ sch( $n ) ]['part_of'] = $part_of;
}
/** The eight records of the departments' fixture. */
function the_departments() {
	$GLOBALS['index_rows'] = array();
	a_school( 60, 'Example College', 'Germany' );
	a_department( 61, 'Example City College, Arts', 'name:Example City College' );
	a_department( 62, 'Example City College, Science', 'name:example  CITY college' );
	a_school( 63, 'Example North University', 'Germany' );
	a_department( 64, 'Example North University, Law', sch( 63 ) );
	a_department( 65, 'TEST Example Department', sch( 63 ) );
	a_department( 66, 'TEST Example West Institute, Trial', 'name:Example West Institute' );
	a_department( 67, 'Example West Institute, Talks', 'name:Example West Institute', 'Info Sent' );
	WPCPM_Institution_Groups::forget();
}

the_fixture();
set_on_site( true );
clear_enrollments();
the_departments();
$number = 400;
$number = students_at( $number, 5, sch( 60 ) );
$number = students_at( $number, 3, sch( 61 ) );
$number = students_at( $number, 2, sch( 62 ) );
$number = students_at( $number, 5, sch( 63 ) );
$number = students_at( $number, 5, sch( 64 ) );
$number = students_at( $number, 5, sch( 65 ) );
$number = students_at( $number, 5, sch( 66 ) );
$number = students_at( $number, 5, sch( 67 ) );
$parted = WPCPM_Program_Figures_Feed::build( NOW );
ck(
	'by institution: three entries for eight records; two departments of three and two are five, added up before the small-count rule; an institution and its department are ten',
	$parted['now']['by_institution'],
	array( 'Example City College' => 5, 'Example College' => 5, 'Example North University' => 10 )
);
ck( 'by institution: no department is named, and nothing of an institution whose only confirmed record is a test', array( array_values( array_filter( array_keys( (array) $parted['now']['by_institution'] ), static function ( $name ) { return false !== strpos( $name, ',' ); } ) ), false === strpos( (string) json_encode( $parted ), 'West' ), false === strpos( (string) json_encode( $parted ), 'TEST' ) ), array( array(), true, true ) );

foreach ( array_keys( $GLOBALS['index_rows'] ) as $id ) {
	$GLOBALS['index_rows'][ $id ]['part_of'] = '';
}
WPCPM_Institution_Groups::forget();
$unparted = WPCPM_Program_Figures_Feed::build( NOW );
ck( 'by institution: with nothing part of anything each confirmed record is an entry, the small ones hidden', $unparted['now']['by_institution'], array( 'Example City College, Arts' => '<5', 'Example City College, Science' => '<5', 'Example College' => 5, 'Example North University' => 5, 'Example North University, Law' => 5 ) );
ck( 'and every other part of the answer is the same either way', array_diff_key( $parted['now'], array( 'by_institution' => true ) ) == array_diff_key( $unparted['now'], array( 'by_institution' => true ) ) && $parted['months'] == $unparted['months'], true );

$GLOBALS['index_rows'][ sch( 64 ) ]['part_of'] = 'recZZZZZZZZZZZZZZ';
$GLOBALS['index_rows'][ sch( 61 ) ]['part_of'] = sch( 61 );
$GLOBALS['index_rows'][ sch( 62 ) ]['part_of'] = array( 'name:Example City College' );
WPCPM_Institution_Groups::forget();
ck( 'by institution: a stored value that makes no sense reads as standing alone', WPCPM_Program_Figures_Feed::build( NOW )['now']['by_institution'], $unparted['now']['by_institution'] );

the_fixture();
set_on_site( false );
the_departments();
$GLOBALS['roster_counts'] = array( sch( 60 ) => 5, sch( 61 ) => 3, sch( 62 ) => 2, sch( 63 ) => 5, sch( 64 ) => 5, sch( 65 ) => 5, sch( 66 ) => 5, sch( 67 ) => 5 );
ck( 'off, by institution: the rosters of one institution\'s records are added up under its name', WPCPM_Program_Figures_Feed::build( NOW )['now']['by_institution'], array( 'Example City College' => 5, 'Example College' => 5, 'Example North University' => 10 ) );
$GLOBALS['index_rows']    = array();
$GLOBALS['roster_counts'] = array();
WPCPM_Institution_Groups::forget();

// ---- The route: ceiling, cache, header and delete_all ---------------------------------------

echo "\n=== The route: ceiling, cache, header and delete_all ===\n";

// An unexpired answer under the old name must not supply the route's figures.
the_fixture();
set_on_site( true );
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$expected_answer = WPCPM_Program_Figures_Feed::build( NOW );
$old_answer = $expected_answer;
$old_answer['now']['by_country'] = array( 'Cached Country' => 8 );
set_transient( 'wpcpm_program_figures_feed', $old_answer, 900 );
set_transient( 'wpcpm_program_figures_feed_2', $old_answer, 900 );
$GLOBALS['build_count'] = 0;
$fresh_response = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck(
	'an unexpired answer under the old name is ignored and a fresh rounded answer is stored under the new name',
	array( $fresh_response->status, $fresh_response->data['now'] === $expected_answer['now'], json_encode( $fresh_response->data['feedback'] ) === json_encode( $expected_answer['feedback'] ), $GLOBALS['build_count'], get_transient( 'wpcpm_program_figures_feed_3' ) === $fresh_response->data ),
	array( 200, true, true, 1, true )
);

the_fixture();
set_on_site( true );
$GLOBALS['now']         = NOW;
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$GLOBALS['build_count'] = 0;

$statuses  = array();
$first_res = null;
$second_res = null;
$last_res  = null;
for ( $call = 1; $call <= 60; ++$call ) {
	$res        = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
	$statuses[] = $res instanceof WP_REST_Response ? $res->status : null;
	if ( 1 === $call ) {
		$first_res = $res;
	}
	if ( 2 === $call ) {
		$second_res = $res;
	}
	$last_res = $res;
}
ck( '60 calls from one address all answer 200', array_values( array_unique( $statuses ) ), array( 200 ) );
ck( 'and build once across all 60 calls', $GLOBALS['build_count'], 1 );
ck( 'the Cache-Control header holds public, max-age=900', array( $first_res->headers, $last_res->headers ), array( array( 'Cache-Control' => 'public, max-age=900' ), array( 'Cache-Control' => 'public, max-age=900' ) ) );

$cached_answer = get_transient( WPCPM_Program_Figures_Feed::TRANSIENT );
$set_events    = array_values(
	array_filter(
		$GLOBALS['transient_log'],
		static function ( $entry ) {
			return 'set' === $entry[0] && WPCPM_Program_Figures_Feed::TRANSIENT === $entry[1];
		}
	)
);
ck(
	'the transient is stored for 900 seconds with the small-count rule already applied',
	array(
		is_array( $cached_answer ),
		isset( $set_events[0][2] ) ? $set_events[0][2] : null,
		is_array( $cached_answer ) ? $cached_answer['now']['by_institution']['Szkoła Źdźbło'] : null,
		is_array( $cached_answer ) ? $cached_answer['now']['by_country']['Poland'] : null,
		is_array( $cached_answer ) ? $cached_answer['feedback'][ RATING ][4] : null,
		$second_res->data['now']['by_institution']['Szkoła Źdźbło'],
		$second_res->data['now']['by_country']['Poland'],
		$second_res->data['feedback'][ RATING ][4],
	),
	array( true, 900, '<5', '<5', '<5', '<5', '<5', '<5' )
);

$sixty_first = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck(
	'the 61st call from the same address answers 429 with the code and sentence and does not build',
	array( $sixty_first->status, $sixty_first->data, $GLOBALS['build_count'] ),
	array(
		429,
		array(
			'code'    => 'wpcpm_feed_busy',
			'message' => 'Too many requests. Try again in an hour.',
		),
		1,
	)
);

$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
$other_addr             = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck(
	'a call from another address answers 200 from the transient without rebuilding',
	array( $other_addr->status, $GLOBALS['build_count'], $other_addr->headers, $other_addr->data === $cached_answer ),
	array( 200, 1, array( 'Cache-Control' => 'public, max-age=900' ), true )
);

$GLOBALS['now'] += 899;
$before_expiry   = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'after 899 seconds the transient is still served without rebuilding', array( $before_expiry->status, $GLOBALS['build_count'] ), array( 200, 1 ) );

$GLOBALS['now'] += 2;
$after_expiry    = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'after 901 seconds it builds again and keeps the Cache-Control header', array( $after_expiry->status, $GLOBALS['build_count'], $after_expiry->headers ), array( 200, 2, array( 'Cache-Control' => 'public, max-age=900' ) ) );

set_transient( 'wpcpm_program_figures_feed', $old_answer, 900 );
set_transient( 'wpcpm_program_figures_feed_2', $old_answer, 900 );
WPCPM_Program_Figures_Feed::delete_all();
ck( 'delete_all() removes the transient', get_transient( WPCPM_Program_Figures_Feed::TRANSIENT ), false );
ck( 'delete_all() also removes the two old transients', array( get_transient( 'wpcpm_program_figures_feed' ), get_transient( 'wpcpm_program_figures_feed_2' ) ), array( false, false ) );
$after_delete = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'a call after delete_all() builds fresh', array( $after_delete->status, $GLOBALS['build_count'] ), array( 200, 3 ) );

WPCPM_Program_Figures_Feed::delete_all();
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$log_before             = $GLOBALS['transient_log'];
$refused_empty          = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'a refused call returns 429 and builds nothing', array( $refused_empty->status, $GLOBALS['build_count'] ), array( 429, 3 ) );
ck( 'a refused call reads and sets no transient: the log is as it was before the call', $GLOBALS['transient_log'], $log_before );

$_SERVER['REMOTE_ADDR'] = '198.51.100.20';
WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$log_before             = $GLOBALS['transient_log'];
$refused_cached         = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'a refused call with an answer cached reads and sets nothing, and serves none', array( $refused_cached->status, $refused_cached->data['code'], $GLOBALS['transient_log'] ), array( 429, 'wpcpm_feed_busy', $log_before ) );

// The ceiling's window: an hour, from the clock's own hour. An address refused at its 61st call is admitted again an hour on.
the_fixture();
set_on_site( true );
$GLOBALS['now']         = NOW;
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
for ( $call = 1; $call <= 60; ++$call ) {
	WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
}
$refused_first = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
$GLOBALS['now'] = NOW + 3599;
$still_refused  = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
$GLOBALS['now'] = NOW + 3600;
$admitted_again = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck(
	'refused at the 61st call, still refused 3599 seconds on, admitted again at 3600',
	array( $refused_first->status, $still_refused->status, $admitted_again->status ),
	array( 429, 429, 200 )
);

// The ceiling's key: this route's own, so the applications feed's calls from one address do not spend it, nor it theirs.
the_fixture();
set_on_site( true );
$GLOBALS['now']         = NOW;
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$applications_key       = WPCPM_Form_Guard::actor_key( WPCPM_Mentor_Application_Feed::CEILING );
$spent                  = array();
for ( $call = 1; $call <= 60; ++$call ) {
	$spent[] = WPCPM_Ceiling::claim( $applications_key, 60, HOUR_IN_SECONDS );
}
$next_application = WPCPM_Ceiling::claim( $applications_key, 60, HOUR_IN_SECONDS );
$figures_after    = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck(
	'sixty claims on the applications feed\'s key from one address are all counted, the 61st refused, and this feed still answers 200',
	array( array_unique( $spent ), $next_application, $figures_after->status ),
	array( array( true ), false, 200 )
);

the_fixture();
set_on_site( true );
$GLOBALS['now']         = NOW;
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
for ( $call = 1; $call <= 60; ++$call ) {
	WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
}
ck( 'and sixty calls to this feed leave the applications feed\'s key whole', WPCPM_Ceiling::claim( WPCPM_Form_Guard::actor_key( WPCPM_Mentor_Application_Feed::CEILING ), 60, HOUR_IN_SECONDS ), true );

// ---- The route answers the build -------------------------------------------------------------

echo "\n=== The route's answer ===\n";

the_fixture();
set_on_site( false );
$response = WPCPM_Program_Figures_Feed::rest_figures( new WP_REST_Request() );
ck( 'the route answers 200 with a build', array( $response instanceof WP_REST_Response, $response->status, array_keys( $response->data ), $response->data['v'] ), array( true, 200, array( 'v', 'built', 'months', 'now', 'feedback' ), 1 ) );

echo "\n" . ( $total - $fails ) . ' of ' . $total . ' passed' . "\n";

exit( $fails > 0 ? 1 : 0 );
