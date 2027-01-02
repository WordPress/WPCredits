<?php
/**
 * WPCPM_People_Accounts: the account an enrolled student's enrollment follows once the site keeps the record.
 *
 * What is pinned here and why:
 *
 * - **The public face**, by reflection: `init()`, `follow( $key )` and the two callbacks, and what `init()` hooks.
 * - **Off.** With the setting off each callback returns after its one test of the mode: no account is read, made or
 *   changed, no post is read, nothing is queued and no row is written.
 * - **Frozen.** In either mode `follow()` answers `wpcpm_people_frozen` with the Student Report Card's line and reads
 *   no account; with the setting on and the record frozen (the switch's last two steps) the callbacks change nothing.
 * - **Made.** An enrolled student with no account gets one: the students sync's login, the Student role, the name
 *   byte for byte in four scripts, the invitation queued only while invitations are on; the enrollment's author is
 *   the account, through the store, with its one "Given the student's account." row; the account holds one stamp,
 *   the key. When the store's action fires, no person's lock is held, only this class's own by the address.
 * - **Found.** The stamp first, compared exactly (a padded stamp is not the key's); then the address, trimmed and in
 *   lower case, never a login; a plus tag, other dots or an address changed since are other addresses.
 * - **The fence.** A mentor's, a school member's, a former member's or a sponsor's account is never adopted: one
 *   `fenced` row, the account unchanged, the enrollment held by its address. An Administrator's, or any account that
 *   may manage the program, is never adopted or changed, with no row. An account with no role is adopted, as the
 *   students sync adopts it today.
 * - **One person, one account.** Two follows of one key at once make one account; a give the store refuses keeps the
 *   account made, which the next follow finds by its stamp; a request cut short before the give, before or after the
 *   stamp, leaves no second account; a second enrollment of one address finds the account the first made, and the
 *   store's one-current rule decides; a student enrolled, dropped and enrolled again keeps one account.
 * - **The role follows the record** whenever an enrollment is followed: given at Enrolled, Paused or Pending
 *   graduation, nothing at Waiting for a decision, kept at Graduated; under `student_on_inactive` at `revoke` a closed
 *   enrollment takes it (Subscriber left when none remains), but not from an account that holds another current
 *   enrollment or a graduated one, nor an Administrator's; at `keep` nothing is taken. Under the account's lock, read
 *   again under it; a lock held books the try again. `heal()` puts wrong roles right, one query a kind.
 * - **A mentor's role.** A mentor record made inactive takes the Mentor role under `on_inactive` at `revoke`, made
 *   active gives it back; the account is kept, an Administrator's is never changed, a record with no author answers
 *   nothing.
 * - **An account left behind** at an address corrected since it was made, holding no enrollment: under its own lock,
 *   taken before its stamp goes, its queued invitation is taken back, its owed mark goes, and under `revoke` its
 *   Student role; one that holds an enrollment, or may manage the program, keeps all but the stamp.
 * - **The twin login** gives what the students sync's private rule gives, for six inputs.
 * - **Nothing personal** in a history row's data, a lock's name or an answer's words.
 *
 * The record, its store, its history, the person's lock, the fence and the login rule are the plugin's own classes;
 * WordPress's posts, users and options are stood in, as `bin/test-enrollments.php` and
 * `bin/test-institutions-accounts.php` stand them in, and the invitation queue is recorded.
 *
 * Run from the plugin root:  php bin/test-people-accounts.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

/** Every table and recording the suite keeps, emptied by `fresh()`. */
/** A new request: what the freeze's class keeps for the rest of one request (a freeze it saw afresh) is gone. */
function freeze_new_request() {
	if ( class_exists( 'WPCPM_People_Freeze', false ) && property_exists( 'WPCPM_People_Freeze', 'seen_fresh' ) ) {
		Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
	}
}

function fresh( $on_site = true ) {
	freeze_new_request();
	$GLOBALS['posts']         = array();
	$GLOBALS['pmeta']         = array();
	$GLOBALS['posts_next_id'] = 100;
	$GLOBALS['users']         = array();
	$GLOBALS['umeta']         = array();
	$GLOBALS['caps']          = array();
	$GLOBALS['users_next_id'] = 500;
	$GLOBALS['wp_options']    = array();
	$GLOBALS['opts']          = array();
	$GLOBALS['on_site']       = $on_site;
	$GLOBALS['welcome']       = true;
	$GLOBALS['student_on_inactive'] = 'revoke';
	$GLOBALS['on_inactive']         = 'revoke';
	$GLOBALS['invites']       = array();
	$GLOBALS['made_users']    = array();
	$GLOBALS['events']        = array();
	$GLOBALS['reads']         = array();
	$GLOBALS['dispatch']      = true;
	$GLOBALS['random_fails']  = false;
	$GLOBALS['insert_user_answer'] = null;
	$GLOBALS['on_insert_user']     = null;
	$GLOBALS['die_after_stamp']    = false;
	$GLOBALS['die_at_invite']      = false;
	$GLOBALS['cron']               = array();
	$GLOBALS['die_before_key']     = '';
	$GLOBALS['die_at_register']    = false;
	$GLOBALS['queue_answer']       = null;
	$GLOBALS['on_changed']         = null;
	$GLOBALS['on_made']            = null;
	$GLOBALS['unqueued']           = array();
	$GLOBALS['unqueue_answer']     = null;
	$GLOBALS['heal_queries']       = array();
	$GLOBALS['heal_prepared']      = array();
	if ( isset( $GLOBALS['wpdb'] ) ) {
		$GLOBALS['wpdb']->take_hook = null;
	}
}

fresh();
$GLOBALS['hooks'] = array();

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_data( $code = '' ) {
		return $this->data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'post';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_name    = '';
	public $post_author  = '0';
	public $post_content = '';
}

/** An account, as core fills it from the users table the suite keeps; each change of a role is recorded. */
class WP_User {
	public $ID           = 0;
	public $user_login   = '';
	public $user_email   = '';
	public $display_name = '';
	public $roles        = array();

	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;

		if ( isset( $GLOBALS['users'][ $this->ID ] ) ) {
			$row                = $GLOBALS['users'][ $this->ID ];
			$this->user_login   = $row['login'];
			$this->user_email   = $row['email'];
			$this->display_name = $row['display_name'];
			$this->roles        = $row['roles'];
		}
	}

	public function exists() {
		return isset( $GLOBALS['users'][ $this->ID ] );
	}

	public function add_role( $role ) {
		$GLOBALS['events'][] = 'add_role ' . $this->ID . ' ' . $role;

		if ( ! in_array( $role, $GLOBALS['users'][ $this->ID ]['roles'], true ) ) {
			$GLOBALS['users'][ $this->ID ]['roles'][] = $role;
		}

		$this->roles = $GLOBALS['users'][ $this->ID ]['roles'];
	}

	public function remove_role( $role ) {
		$GLOBALS['events'][] = 'remove_role ' . $this->ID . ' ' . $role;

		$GLOBALS['users'][ $this->ID ]['roles'] = array_values( array_diff( $GLOBALS['users'][ $this->ID ]['roles'], array( $role ) ) );
		$this->roles                            = $GLOBALS['users'][ $this->ID ]['roles'];
	}

	public function set_role( $role ) {
		$GLOBALS['events'][] = 'set_role ' . $this->ID . ' ' . $role;

		$GLOBALS['users'][ $this->ID ]['roles'] = array( $role );
		$this->roles                            = $GLOBALS['users'][ $this->ID ]['roles'];
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $args );
}

// As core: each callback hooked to the action, by priority, then in the order hooked, with as many arguments as it
// asked for. A check can stop the dispatch (`$GLOBALS['dispatch']` false) to call `follow()` itself.
function do_action( $hook, ...$args ) {
	$GLOBALS['events'][] = 'action ' . $hook;

	if ( 'wpcpm_enrollment_changed' === $hook && is_callable( $GLOBALS['on_changed'] ) ) {
		call_user_func( $GLOBALS['on_changed'], ...$args );
	}

	if ( 'wpcpm_enrollment_made' === $hook && is_callable( $GLOBALS['on_made'] ) ) {
		call_user_func( $GLOBALS['on_made'], ...$args );
	}

	if ( ! $GLOBALS['dispatch'] ) {
		return;
	}

	$hooked = array_values(
		array_filter(
			$GLOBALS['hooks'],
			static function ( $row ) use ( $hook ) {
				return $row[0] === $hook;
			}
		)
	);

	usort(
		$hooked,
		static function ( $a, $b ) {
			return $a[2] - $b[2];
		}
	);

	foreach ( $hooked as $row ) {
		call_user_func_array( $row[1], array_slice( $args, 0, $row[3] ) );
	}
}

// The filter `WPCPM_Roles::insert_user()` puts around core's insert, and takes off after it.
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][] = 'add ' . $hook;
}

function remove_filter( $hook, $callback, $priority = 10 ) {
	$GLOBALS['filters'][] = 'remove ' . $hook;
}

function register_post_type( $type, $args ) {}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

$GLOBALS['post_statuses'] = array();

function update_meta_cache( $type, $ids ) {}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function absint( $number ) {
	return abs( (int) $number );
}

function wp_date( $format, $timestamp = null, $timezone = null ) {
	return gmdate( $format, null === $timestamp ? 1798423200 : (int) $timestamp );
}

function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	return 1764000000 + (int) ( is_object( $post ) ? $post->ID : $post );
}

function get_current_user_id() {
	return 0;
}

function wp_slash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_slash', $value );
	}

	return is_string( $value ) ? addslashes( $value ) : $value;
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );

	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';
	}

	$id   = $GLOBALS['posts_next_id']++;
	$post = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->ID          = $id;
	$post->post_author = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';

	$GLOBALS['posts'][ $id ] = $post;

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( $postarr['ID'] ?? 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['events'][]                  = 'author ' . (int) $postarr['post_author'];
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	if ( isset( $postarr['post_status'] ) ) {
		$GLOBALS['posts'][ $id ]->post_status = $postarr['post_status'];
	}

	// The words too: since eraser fix 7 a history row's are written by an update, after the key that lists it.
	if ( isset( $postarr['post_content'] ) ) {
		$GLOBALS['posts'][ $id ]->post_content = $postarr['post_content'];
	}

	return $id;
}

function get_post( $id ) {
	$GLOBALS['reads'][] = 'get_post';

	if ( is_object( $id ) ) {
		return $id;
	}

	return $GLOBALS['posts'][ (int) $id ] ?? null;
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
}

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
	$GLOBALS['reads'][] = 'get_post_meta';
	$rows               = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

function update_post_meta( $id, $key, $value ) {
	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();

	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	return $had;
}

/** The query, stood in as `bin/test-enrollments.php` stands it in: type, statuses, author, one meta pair, by ID. */
function get_posts( $args = array() ) {
	$GLOBALS['reads'][] = 'get_posts';
	$out                = array();
	$known              = array_merge( array( 'publish', 'private', 'draft' ), array_keys( $GLOBALS['post_statuses'] ) );

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		if ( ! in_array( $post->post_status, array_intersect( (array) ( $args['post_status'] ?? 'publish' ), $known ), true ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		// A meta_query of key and value clauses, every one to match, compared as the database compares them.
		$clauses_hold = true;

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}

			$found = false;

			foreach ( get_post_meta( $post->ID, $clause['key'], false ) as $have ) {
				if ( is_scalar( $have ) && 0 === strcasecmp( (string) $have, (string) ( $clause['value'] ?? '' ) ) ) {
					$found = true;
				}
			}

			$clauses_hold = $clauses_hold && $found;
		}

		if ( ! $clauses_hold ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$match = false;

			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && 0 === strcasecmp( (string) $have, (string) ( $args['meta_value'] ?? '' ) ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		$out[] = $post;
	}

	// Newest first when the date is asked for descending (the history's readers), as one second per post ID.
	if ( isset( $args['orderby'] ) && is_array( $args['orderby'] ) && 'DESC' === ( $args['orderby']['date'] ?? '' ) ) {
		$out = array_reverse( $out );
	}

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	if ( 'ids' === ( $args['fields'] ?? '' ) ) {
		return array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	return $out;
}

// The options as far as the freeze reads them; the person's lock keeps its own rows (`$GLOBALS['opts']`).
// With `$GLOBALS['request_copies']` on, the request keeps a copy of each option it read, as WordPress keeps one: an
// option once read, present or absent, is answered from the copy, so a freeze another request writes straight into the
// table (`$GLOBALS['wp_options']`) is not seen by `get_option()`.
function get_option( $name, $fallback = false ) {
	$GLOBALS['reads'][] = 'get_option ' . $name;

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		if ( ! isset( $GLOBALS['copies'] ) || ! array_key_exists( $name, $GLOBALS['copies'] ) ) {
			$GLOBALS['copies'][ $name ] = array_key_exists( $name, $GLOBALS['wp_options'] ) ? array( $GLOBALS['wp_options'][ $name ] ) : array();
		}

		return $GLOBALS['copies'][ $name ] ? $GLOBALS['copies'][ $name ][0] : $fallback;
	}

	return array_key_exists( $name, $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['wp_options'][ $name ] = $value;

	return true;
}

// The users table: as the database compares an address, without regard to letter case, an accent or a space at its
// end, so it hands back an account whose address is not the one asked for.
function wpcpm_test_collate( $value ) {
	return strtr( strtolower( rtrim( (string) $value ) ), array( 'ó' => 'o', 'ł' => 'l', 'ź' => 'z', 'ż' => 'z', 'ą' => 'a' ) );
}

function metadata_exists( $type, $id, $key ) {
	$GLOBALS['reads'][] = 'metadata_exists';

	return 'user' === $type && isset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
}

// The cron, as far as single events go: one event per hook and arguments, as core refuses a second.
function wp_next_scheduled( $hook, $args = array() ) {
	foreach ( $GLOBALS['cron'] as $event ) {
		if ( $event[0] === $hook && $event[1] === $args ) {
			return $event[2];
		}
	}

	return false;
}

function wp_schedule_single_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cron'][] = array( $hook, $args, (int) $timestamp );

	return true;
}

/** Run the booked events of a hook, as cron runs them: each taken off before its callback is called. */
function run_events( $hook ) {
	$due             = array_values(
		array_filter(
			$GLOBALS['cron'],
			static function ( $event ) use ( $hook ) {
				return $event[0] === $hook;
			}
		)
	);
	$GLOBALS['cron'] = array_values(
		array_filter(
			$GLOBALS['cron'],
			static function ( $event ) use ( $hook ) {
				return $event[0] !== $hook;
			}
		)
	);

	foreach ( $due as $event ) {
		do_action( $hook, ...$event[1] );
	}
}

function get_userdata( $id ) {
	$GLOBALS['reads'][] = 'get_userdata';

	if ( ! isset( $GLOBALS['users'][ (int) $id ] ) ) {
		return false;
	}

	$user = new WP_User( (int) $id );

	// This request's own copy of the address, as core keeps the row it read once: another request's change is not in it.
	if ( isset( $GLOBALS['user_copies'] ) ) {
		$GLOBALS['user_copies'][ (int) $id ] = $GLOBALS['user_copies'][ (int) $id ] ?? $user->user_email;
		$user->user_email                    = $GLOBALS['user_copies'][ (int) $id ];
	}

	return $user;
}

function wp_cache_delete( $key, $group = '' ) {
	if ( 'users' === $group ) {
		unset( $GLOBALS['user_copies'][ (int) $key ] );
	}

	return true;
}

// Each lookup recorded twice: as a lookup, and as the lookup of the class that asked (`get_user_by from <class>`), so a
// check can tell this class's own lookups from the store's.
function get_user_by( $field, $value ) {
	$GLOBALS['reads'][] = 'get_user_by';
	$caller             = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 );
	$GLOBALS['reads'][] = 'get_user_by from ' . ( $caller[1]['class'] ?? '' );

	foreach ( $GLOBALS['users'] as $id => $row ) {
		if ( ( 'email' === $field && wpcpm_test_collate( $row['email'] ) === wpcpm_test_collate( $value ) )
			|| ( 'login' === $field && wpcpm_test_collate( $row['login'] ) === wpcpm_test_collate( $value ) )
			|| ( 'id' === $field && (int) $value === (int) $id ) ) {
			return new WP_User( $id );
		}
	}

	return false;
}

// The accounts by one meta pair, as WP_User_Query answers it: the value compared without regard to letter case or a
// space at its end, as the database compares it, by ID. Every call is recorded.
function get_users( $args = array() ) {
	$GLOBALS['reads'][]        = 'get_users';
	$GLOBALS['user_queries'][] = $args;
	$out                       = array();

	foreach ( $GLOBALS['users'] as $id => $row ) {
		foreach ( $GLOBALS['umeta'][ $id ][ $args['meta_key'] ?? '' ] ?? array() as $have ) {
			if ( strtolower( rtrim( (string) $have ) ) === strtolower( rtrim( (string) ( $args['meta_value'] ?? '' ) ) ) ) {
				$out[] = new WP_User( $id );
				break;
			}
		}
	}

	return $out;
}

function get_user_meta( $id, $key = '', $single = false ) {
	$GLOBALS['reads'][] = 'get_user_meta';
	$rows               = $GLOBALS['umeta'][ (int) $id ][ $key ] ?? array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

// As core's update_metadata(): a key with no row gets one; every row of a key is set; false for a value held.
function update_user_meta( $id, $key, $value ) {
	// A request cut short just before this key is written.
	if ( $GLOBALS['die_before_key'] === $key ) {
		$GLOBALS['die_before_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}

	$GLOBALS['events'][] = 'user meta ' . $key;
	$rows                = $GLOBALS['umeta'][ (int) $id ][ $key ] ?? array();
	$value               = wp_unslash( $value );

	if ( array() === $rows ) {
		$GLOBALS['umeta'][ (int) $id ][ $key ] = array( $value );
	} else {
		$GLOBALS['umeta'][ (int) $id ][ $key ] = array_fill( 0, count( $rows ), $value );
	}

	// A request cut short right after the stamp of a new account was written.
	if ( $GLOBALS['die_after_stamp'] && 'wpcpm_student_record_id' === $key ) {
		$GLOBALS['die_after_stamp'] = false;
		throw new RuntimeException( 'The request was cut short.' );
	}

	return true;
}

function add_user_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['umeta'][ (int) $id ][ $key ][] = $value;

	return true;
}

function delete_user_meta( $id, $key, $value = '' ) {
	$GLOBALS['events'][] = 'user meta deleted ' . $key;
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );

	return true;
}

// An Administrator may manage the program, and so may an account given the capability by another role.
function user_can( $user, $capability ) {
	$id = $user instanceof WP_User ? $user->ID : (int) $user;

	return ( 'wpcpm_manage_program' === $capability && in_array( 'administrator', $GLOBALS['users'][ $id ]['roles'] ?? array(), true ) )
		|| in_array( $capability, $GLOBALS['caps'][ $id ] ?? array(), true );
}

function username_exists( $login ) {
	foreach ( $GLOBALS['users'] as $id => $row ) {
		if ( wpcpm_test_collate( $row['login'] ) === wpcpm_test_collate( $login ) ) {
			return $id;
		}
	}

	return false;
}

// As core's sanitize_user() for the logins here: tags and entities out, then, strictly, only letters, digits, a space
// and _ . - and the at-sign kept; trimmed, inner spaces made one.
function sanitize_user( $username, $strict = false ) {
	$username = strip_tags( (string) $username );
	$username = preg_replace( '|%([a-fA-F0-9][a-fA-F0-9])|', '', $username );
	$username = preg_replace( '/&.+?;/', '', $username );

	if ( $strict ) {
		$username = preg_replace( '|[^a-z0-9 _.\-\x40]|i', '', $username );
	}

	return preg_replace( '|\s+|', ' ', trim( $username ) );
}

// As core's is_email(), for the addresses here: one at-sign, a local part of the characters core takes, a domain with
// a dot.
function is_email( $email ) {
	$parts = explode( chr( 64 ), (string) $email );

	return 2 === count( $parts ) && 1 === preg_match( '/^[a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]+$/', $parts[0] ) && 1 === preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $parts[1] ) ? $email : false;
}

function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
	if ( $GLOBALS['random_fails'] ) {
		throw new Exception( 'Could not gather sufficient random data' );
	}

	return str_repeat( 'p', (int) $length );
}

// As core's wp_insert_user(), as far as it decides here: a login or an address already held is refused, else one
// account with the one role given. Each account made is recorded with what it was given.
function wp_insert_user( $data ) {
	$data = wp_unslash( $data );

	if ( null !== $GLOBALS['insert_user_answer'] ) {
		return $GLOBALS['insert_user_answer'];
	}

	if ( false !== username_exists( $data['user_login'] ) ) {
		return new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
	}

	foreach ( $GLOBALS['users'] as $row ) {
		if ( wpcpm_test_collate( $row['email'] ) === wpcpm_test_collate( $data['user_email'] ) ) {
			return new WP_Error( 'existing_user_email', 'Sorry, that email address is already used!' );
		}
	}

	// Another request, played once in the moment after core's checks and before its row is written: the database
	// holds no unique key on an address, so two requests in that moment would both make an account.
	if ( is_callable( $GLOBALS['on_insert_user'] ) ) {
		$hook                      = $GLOBALS['on_insert_user'];
		$GLOBALS['on_insert_user'] = null;
		$hook();
	}

	$id                   = $GLOBALS['users_next_id']++;
	$GLOBALS['events'][]  = 'account made ' . $id;
	$GLOBALS['users'][ $id ] = array(
		'login'        => $data['user_login'],
		'email'        => $data['user_email'],
		'display_name' => $data['display_name'],
		'roles'        => array( $data['role'] ),
	);
	$GLOBALS['made_users'][ $id ] = $data;

	// As core: the meta handed in `meta_input` is written in its own loop, before `user_register` fires.
	foreach ( isset( $data['meta_input'] ) && is_array( $data['meta_input'] ) ? $data['meta_input'] : array() as $key => $value ) {
		$GLOBALS['events'][]                 = 'meta_input ' . $key;
		$GLOBALS['umeta'][ $id ][ $key ]     = array( $value );
	}

	// A request cut short as `user_register` runs, the account and its meta written: an Error, as a fatal one is,
	// which the class's catch of an Exception from the insert does not take.
	if ( $GLOBALS['die_at_register'] ) {
		$GLOBALS['die_at_register'] = false;
		throw new Error( 'The request was cut short.' );
	}

	return $id;
}

// The settings, as far as this class reads them: the release 2 setting and the invitations' switch.
class WPCPM_Settings {
	public static function get_value( $key, $fallback = null ) {
		$GLOBALS['reads'][] = 'setting ' . $key;

		if ( 'people_on_site' === $key ) {
			return $GLOBALS['on_site'];
		}

		if ( 'send_welcome_email' === $key ) {
			return $GLOBALS['welcome'];
		}

		if ( 'student_on_inactive' === $key || 'on_inactive' === $key ) {
			return $GLOBALS[ $key ];
		}

		return $fallback;
	}

	public static function get() {
		return array();
	}
}

// The invitation queue, recorded: who was put in line. Its answer can be the queue's lock held (`QUEUE_BUSY`), when
// nobody is put in line; an account already waiting answers 0, as the queue does.
class WPCPM_Mail {
	const QUEUE_BUSY = -1;

	const STAMPS = array(
		'wpcpm_student'     => 'wpcpm_student_invited',
		'wpcpm_mentor'      => 'wpcpm_mentor_invited',
		'wpcpm_institution' => 'wpcpm_inst_invited',
		'wpcpm_sponsor'     => 'wpcpm_sponsor_invited',
	);

	public static function queue_invite( $user_id ) {
		if ( null !== $GLOBALS['queue_answer'] ) {
			$answer                  = $GLOBALS['queue_answer'];
			$GLOBALS['queue_answer'] = null;

			return $answer;
		}

		if ( in_array( (int) $user_id, $GLOBALS['invites'], true ) ) {
			return 0;
		}

		// A request cut short as the invitation is queued.
		if ( $GLOBALS['die_at_invite'] ) {
			$GLOBALS['die_at_invite'] = false;
			throw new RuntimeException( 'The request was cut short.' );
		}

		$GLOBALS['events'][]  = 'invite queued ' . (int) $user_id;
		$GLOBALS['invites'][] = (int) $user_id;

		return 1;
	}

	// The queue as `$GLOBALS['invites']`: an account taken back out of it is never sent. Every call is recorded; the
	// answer can be the queue's lock held, when nothing is taken out.
	public static function unqueue_invite( $user_id ) {
		$GLOBALS['unqueued'][] = (int) $user_id;

		if ( null !== $GLOBALS['unqueue_answer'] ) {
			return $GLOBALS['unqueue_answer'];
		}

		$at = array_search( (int) $user_id, $GLOBALS['invites'], true );

		if ( false === $at ) {
			return false;
		}

		unset( $GLOBALS['invites'][ $at ] );
		$GLOBALS['invites'] = array_values( $GLOBALS['invites'] );

		return true;
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/** The lock's options table, with one more door: a check can play another request once, before the next take. */
class WPCPM_Test_Take_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;

	public $posts    = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $users    = 'wp_users';
	public $usermeta = 'wp_usermeta';

	public function get_blog_prefix() {
		return 'wp_';
	}

	// Every statement prepared for the pass that puts roles right, as written, with the values it was prepared with.
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		if ( false !== strpos( (string) $query, 'SELECT DISTINCT p.post_author' ) ) {
			$GLOBALS['heal_prepared'][] = array( (string) $query, array_values( $args ) );
		}

		return parent::prepare( $query, $args );
	}

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	// The two queries of the pass that puts roles right, answered from the tables the suite keeps, as the
	// database would answer them: the accounts, by ID, that hold a live record of the kind whose state asks for a
	// role they lack (or, for a mentor under revoke, holds one it should not). Each is recorded.
	public function get_col( $sql ) {
		$GLOBALS['heal_queries'][] = (string) $sql;
		$out                       = array();
		$mentor                    = false !== strpos( (string) $sql, "'wpcpm_mentor_rec'" );
		$revoke                    = false !== strpos( (string) $sql, "'inactive'" );

		foreach ( $GLOBALS['posts'] as $post ) {
			$author = (int) $post->post_author;

			if ( $author <= 0 || ! isset( $GLOBALS['users'][ $author ] ) || 'private' !== $post->post_status ) {
				continue;
			}

			$roles = $GLOBALS['users'][ $author ]['roles'];

			if ( ! $mentor && 'wpcpm_enrollment' === $post->post_type ) {
				$state = $GLOBALS['pmeta'][ $post->ID ]['_wpcpm_enr_state'][0] ?? '';

				if ( in_array( $state, array( 'enrolled', 'paused', 'pending' ), true ) && ! in_array( 'wpcpm_student', $roles, true ) ) {
					$out[] = $author;
				}
			}

			if ( $mentor && 'wpcpm_mentor_rec' === $post->post_type ) {
				$state = $GLOBALS['pmeta'][ $post->ID ]['_wpcpm_mrec_state'][0] ?? '';
				$holds = in_array( 'wpcpm_mentor', $roles, true );

				if ( ( 'active' === $state && ! $holds ) || ( $revoke && 'inactive' === $state && $holds ) ) {
					$out[] = $author;
				}
			}
		}

		$out = array_values( array_unique( $out ) );
		sort( $out );

		return array_map( 'strval', $out );
	}

	// The freeze's row (`WPCPM_People_Freeze::holds_fresh()`) is read from the options the freeze keeps
	// (`$GLOBALS['wp_options']`), kept as sent; a read planted to fail answers null with the reason in `last_error`.
	public function get_var( $sql ) {
		if ( "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'" !== (string) $sql ) {
			return parent::get_var( $sql );
		}

		$this->statements[] = (string) $sql;
		$this->last_error   = '';

		if ( isset( $GLOBALS['wpdb_fail_read'] ) && 'wpcpm_people_freeze' === $GLOBALS['wpdb_fail_read'] ) {
			$this->last_error = 'Lock wait timeout exceeded; try restarting transaction';

			return null;
		}

		return array_key_exists( 'wpcpm_people_freeze', $GLOBALS['wp_options'] ) ? serialize( $GLOBALS['wp_options']['wpcpm_people_freeze'] ) : null;
	}

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook( $sql );
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Take_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';

WPCPM_Enrollments::register_post_status();

$total = 0;
$fails = 0;

function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;

	if ( $actual === $expected ) {
		echo "  ok   {$label}\n";
		return;
	}

	++$fails;
	echo "  FAIL {$label}\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}

function said( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-accounts.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

WPCPM_People_Accounts::init();

const KEY_ONE   = 'enrSITE0000000001';
const KEY_TWO   = 'enrSITE0000000002';
const KEY_THREE = 'enrSITE0000000003';
const KEY_FOUR  = 'enrSITE0000000004';
const STAMP     = 'wpcpm_student_record_id';
const OWED      = 'wpcpm_people_invite_owed';
const RETRY     = 'wpcpm_people_account_retry';
const RETRY_ADDRESS = 'wpcpm_people_address_retry';

const FENCED   = 'The address belongs to an account that cannot be a student\'s, so no account was given.';
const MANAGER  = 'This address belongs to an Administrator\'s account, so no student account was given.';
const NOT_MADE = 'The student account could not be made. Try again in a minute.';
const LOCKED   = 'Somebody else is changing this student\'s record. Try again in a minute.';
const NO_ADDRESS = 'The enrollment\'s address is not one an account can be made for, so no account was given.';

/** An account in the users table: a login, an address, roles, and its meta. */
function account( $login, $email, array $roles, array $meta = array() ) {
	$id                      = $GLOBALS['users_next_id']++;
	$GLOBALS['users'][ $id ] = array(
		'login'        => $login,
		'email'        => $email,
		'display_name' => $login,
		'roles'        => $roles,
	);

	foreach ( $meta as $key => $value ) {
		$GLOBALS['umeta'][ $id ][ $key ] = array( $value );
	}

	return $id;
}

/** An enrollment made through the store, at a state, held by an address, with the listeners heard or not. */
function enroll( $key, $email, $state = 'enrolled', array $over = array(), $heard = false ) {
	$GLOBALS['dispatch'] = $heard;

	$made = WPCPM_Enrollments::insert(
		array_merge(
			array(
				'key'      => $key,
				'name'     => 'Źdźbło Łąkowe',
				'email'    => $email,
				'username' => '',
				'track'    => 'designer',
				'state'    => $state,
				'user_id'  => 0,
			),
			$over
		),
		0,
		'system',
		'import'
	);

	$GLOBALS['dispatch'] = true;

	return $made;
}

/**
 * An enrollment written as the fill writes it from Airtable, which asks only `current_of()` (the account, else the
 * address): so an address can hold a current enrollment while the account whose own address it is holds another, as
 * data filled before the switch can hold it. The site's writers no longer make that.
 */
function filled( $key, $email, $state = 'enrolled', array $over = array() ) {
	$GLOBALS['dispatch'] = false;

	$answer = WPCPM_Enrollments::fill(
		array_merge(
			array(
				'key'      => $key,
				'name'     => 'Źdźbło Łąkowe',
				'email'    => $email,
				'username' => '',
				'track'    => 'developer',
				'state'    => $state,
				'user_id'  => 0,
			),
			$over
		),
		'hash-' . $key
	);

	$GLOBALS['dispatch'] = true;

	return $answer;
}

/** An enrollment as the store reads it now. */
function record( $key ) {
	return WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $key, true ) );
}

/** The history rows of an enrollment, oldest first: each its message and data. */
function rows( $key ) {
	$out = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( 'wpcpm_audit_entry' === $post->post_type && array( $key ) === ( $GLOBALS['pmeta'][ $post->ID ]['_wpcpm_log_enrollment'] ?? array() ) ) {
			$out[] = array( $post->post_content, $GLOBALS['pmeta'][ $post->ID ]['_wpcpm_log_data'][0] ?? null );
		}
	}

	return $out;
}

/** How many rows of the history say one message. */
function rows_saying( $key, $message ) {
	return count(
		array_filter(
			rows( $key ),
			static function ( $row ) use ( $message ) {
				return $row[0] === $message;
			}
		)
	);
}

/** The accounts, each its login, address, roles and meta. */
function accounts() {
	$out = array();

	foreach ( $GLOBALS['users'] as $id => $row ) {
		$out[ $id ] = array( $row['login'], $row['email'], $row['roles'], $GLOBALS['umeta'][ $id ] ?? array() );
	}

	return $out;
}

/** How many reads of a kind were made since the reads were last emptied. */
function reads( $kind ) {
	return count(
		array_filter(
			$GLOBALS['reads'],
			static function ( $read ) use ( $kind ) {
				return $read === $kind;
			}
		)
	);
}

/** What happened, but the lock's own statements. */
function unlocked( array $events ) {
	return array_values(
		array_filter(
			$events,
			static function ( $event ) {
				return 0 !== strpos( $event, 'lock ' );
			}
		)
	);
}

/** The lock rows held now, by name. */
function locks_held() {
	return array_keys( $GLOBALS['opts'] );
}

/** The freeze, held as the command writes it. */
function freeze() {
	$GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ] = array(
		'since' => 1798416000,
		'until' => 1798423200,
		'by'    => 0,
		'moved' => 0,
	);
}

echo "=== The public face ===\n";

$reflection = new ReflectionClass( 'WPCPM_People_Accounts' );
ck( 'the class is final', $reflection->isFinal(), true );

$public = array();
foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$params = array();
	foreach ( $method->getParameters() as $param ) {
		$params[] = '$' . $param->getName();
	}
	$public[ $method->getName() ] = ( $method->isStatic() ? 'static ' : '' ) . '(' . implode( ', ', $params ) . ')';
}
ksort( $public );
ck(
	'init(), follow( $key ), follow_mentor( $key ), heal( $limit ), the callbacks and the two tries again, every one static',
	$public,
	array(
		'follow'             => 'static ($key)',
		'follow_mentor'      => 'static ($key)',
		'heal'               => 'static ($limit)',
		'init'               => 'static ()',
		'on_address_retry'   => 'static ($user_id, $before)',
		'on_enrollment_changed' => 'static ($key, $changes, $actor)',
		'on_enrollment_made' => 'static ($key, $state, $actor, $source)',
		'on_enrollment_moved' => 'static ($key, $from, $to, $actor)',
		'on_mentor_rec_changed' => 'static ($key, $changes, $actor)',
		'on_profile_update'  => 'static ($user_id, $old)',
		'on_retry'           => 'static ($key)',
	)
);

$public_constants = array();
foreach ( $reflection->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$public_constants[] = $constant->getName();
	}
}
ck( 'and one public constant, the name of the invitation owed, which the eraser of WordPress\'s privacy tools reads', $public_constants, array( 'META_INVITE_OWED' ) );
ck( 'its name is the one the account is written with', WPCPM_People_Accounts::META_INVITE_OWED, 'wpcpm_people_invite_owed' );

ck(
	'init() hooks the made and the moved actions with their four arguments, the changed action and a mentor record\'s with their three, the try again with its key, and an account\'s own change with its try again, and nothing else',
	array_values(
		array_map(
			static function ( $row ) {
				return array( $row[0], $row[1], $row[2], $row[3] );
			},
			$GLOBALS['hooks']
		)
	),
	array(
		array( 'wpcpm_enrollment_made', array( 'WPCPM_People_Accounts', 'on_enrollment_made' ), 10, 4 ),
		array( 'wpcpm_enrollment_moved', array( 'WPCPM_People_Accounts', 'on_enrollment_moved' ), 10, 4 ),
		array( 'wpcpm_enrollment_changed', array( 'WPCPM_People_Accounts', 'on_enrollment_changed' ), 10, 3 ),
		array( RETRY, array( 'WPCPM_People_Accounts', 'on_retry' ), 10, 1 ),
		array( 'wpcpm_mentor_rec_changed', array( 'WPCPM_People_Accounts', 'on_mentor_rec_changed' ), 10, 3 ),
		array( 'profile_update', array( 'WPCPM_People_Accounts', 'on_profile_update' ), 10, 2 ),
		array( RETRY_ADDRESS, array( 'WPCPM_People_Accounts', 'on_address_retry' ), 10, 2 ),
	)
);

echo "\n=== With the setting off nothing runs ===\n";

fresh( false );
enroll( KEY_ONE, 'zdzblo@example.org' );
account( 'zdzblo-own', 'zdzblo@example.org', array( 'subscriber' ) );
$before_accounts = accounts();
$before_rows     = rows( KEY_ONE );
$GLOBALS['reads']  = array();
$GLOBALS['events'] = array();

do_action( 'wpcpm_enrollment_made', KEY_ONE, 'enrolled', 0, 'import' );
do_action( 'wpcpm_enrollment_moved', KEY_ONE, 'registered', 'enrolled', 0 );

ck( 'each callback made one test of the mode, and read nothing else: no account, no post, no option', $GLOBALS['reads'], array( 'setting people_on_site', 'setting people_on_site' ) );
ck( 'no account made, adopted or changed, no role, no meta', accounts(), $before_accounts );
ck( 'no invitation queued', $GLOBALS['invites'], array() );
ck( 'no history row written', rows( KEY_ONE ), $before_rows );
ck( 'and the enrollment is still held by its address', record( KEY_ONE )['user_id'], 0 );
ck( 'nothing happened but the two actions themselves', $GLOBALS['events'], array( 'action wpcpm_enrollment_made', 'action wpcpm_enrollment_moved' ) );

$GLOBALS['reads'] = array();
ck( 'follow() called with the setting off answers that nothing was given', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );
ck( 'and reads no post and no account', array( reads( 'get_posts' ), reads( 'get_post' ), reads( 'get_users' ), reads( 'get_user_by' ) ), array( 0, 0, 0, 0 ) );
ck( 'and still nothing changed', array( accounts(), $GLOBALS['invites'], rows( KEY_ONE ) ), array( $before_accounts, array(), $before_rows ) );

echo "\n=== While the record is frozen nothing is given, in either mode ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
freeze();
$GLOBALS['reads'] = array();

do_action( 'wpcpm_enrollment_made', KEY_ONE, 'enrolled', 0, 'switch' );
do_action( 'wpcpm_enrollment_moved', KEY_ONE, 'registered', 'enrolled', 0 );

ck( 'the setting on and the record frozen (the switch\'s last two steps): the two callbacks make no account', accounts(), array() );
ck( 'and look for none', array( reads( 'get_users' ), reads( 'get_user_by' ) ), array( 0, 0 ) );
ck( 'and the enrollment is held by its address, with its one row', array( record( KEY_ONE )['user_id'], count( rows( KEY_ONE ) ) ), array( 0, 1 ) );
ck( 'follow() answers the freeze with the Student Report Card\'s line', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) );
ck( 'which is the line, not empty', '' !== WPCPM_People_Freeze::card_line(), true );

$GLOBALS['on_site'] = false;
ck( 'with the setting off and the record frozen too', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) );
ck( 'and still nothing is made', array( accounts(), $GLOBALS['invites'] ), array( array(), array() ) );

echo "\n=== An enrolled student with no account gets one ===\n";

fresh( true );
$GLOBALS['on_made'] = static function () {
	$GLOBALS['locks_at_made'] = locks_held();
};
$GLOBALS['on_changed'] = static function ( $key, $changes ) {
	$GLOBALS['locks_at_changed'][] = locks_held();
	$GLOBALS['changes'][]          = array( $key, $changes );
};
$GLOBALS['locks_at_changed'] = array();
$GLOBALS['changes']          = array();
$GLOBALS['events']           = array();

enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );

$made = array_keys( $GLOBALS['made_users'] );
ck( 'the made action at Enrolled made one account', count( $made ), 1 );
$id   = $made[0];
$data = $GLOBALS['made_users'][ $id ];
ck( 'its login is the address\'s local part, by the students sync\'s rule', $data['user_login'], 'zdzblo' );
ck( 'its address is the enrollment\'s', $data['user_email'], 'zdzblo@example.org' );
ck( 'its role is Student, and only that', $GLOBALS['users'][ $id ]['roles'], array( 'wpcpm_student' ) );
ck( 'its display name and nickname are the student\'s name, byte for byte', array( $data['display_name'], $data['nickname'] ), array( 'Źdźbło Łąkowe', 'Źdźbło Łąkowe' ) );
ck( 'a password of 24, and no profile with no username', array( strlen( $data['user_pass'] ), $data['user_url'] ), array( 24, '' ) );
ck( 'with invitations on, one invitation queued, for it', $GLOBALS['invites'], array( $id ) );
ck( 'the enrollment\'s author is the account', record( KEY_ONE )['user_id'], $id );
ck( 'one "Given the student\'s account." row, the store\'s, after the made row', rows( KEY_ONE ), array( array( 'The enrollment was made by a school\'s import.', array( 'made' => 'import' ) ), array( 'Given the student\'s account.', array( 'account' => true ) ) ) );
ck( 'the account holds one stamp, the key', $GLOBALS['umeta'][ $id ][ STAMP ], array( KEY_ONE ) );
ck( 'the store announced the account once, from no account to it', $GLOBALS['changes'], array( array( KEY_ONE, array( 'user_id' => array( 'from' => 0, 'to' => $id ) ) ) ) );
ck( 'when the made action fired, no lock was held', $GLOBALS['locks_at_made'], array() );
ck(
	'when the store\'s action fired, no person\'s lock was held: only this class\'s own, by the address\'s hash',
	array_map(
		static function ( $names ) {
			return array_map(
				static function ( $name ) {
					return preg_replace( '/[0-9a-f]{32}$/', '<hash>', $name );
				},
				$names
			);
		},
		$GLOBALS['locks_at_changed']
	),
	array( array( 'wpcpm_people_account_<hash>' ) )
);
ck( 'and every lock is let go after', locks_held(), array() );
ck(
	'in this order: the made row; the account made with its stamp and its invitation owed, the invitation queued and no longer owed; the store\'s row, the author, the store\'s action; the stamp again',
	unlocked( $GLOBALS['events'] ),
	array( 'history row', 'action wpcpm_enrollment_made', 'account made ' . $id, 'meta_input ' . STAMP, 'meta_input ' . OWED, 'invite queued ' . $id, 'user meta deleted ' . OWED, 'history row', 'author ' . $id, 'action wpcpm_enrollment_changed', 'user meta ' . STAMP )
);
ck( 'no lock name holds the address or its local part', false !== strpos( implode( ' ', $GLOBALS['wpdb']->statements ), 'zdzblo' ), false );

$GLOBALS['on_made']    = null;
$GLOBALS['on_changed'] = null;

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
$id     = record( KEY_ONE )['user_id'];
ck( 'follow() answers the account, made, not adopted, the role given', $answer, array( 'account' => $id, 'made' => true, 'adopted' => false, 'role' => 'given' ) );
ck( 'and a second follow() of the same key gives nothing more: the author, nothing made, the role kept', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $id, 'made' => false, 'adopted' => false, 'role' => 'kept' ) );
ck( 'one account, one "Given" row, one invitation', array( count( $GLOBALS['users'] ), rows_saying( KEY_ONE, 'Given the student\'s account.' ), count( $GLOBALS['invites'] ) ), array( 1, 1, 1 ) );

fresh( true );
$GLOBALS['welcome'] = false;
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
ck( 'with invitations off, the account is made and no invitation queued', array( count( $GLOBALS['users'] ), $GLOBALS['invites'] ), array( 1, array() ) );

fresh( true );
enroll( KEY_ONE, 'padure@example.org', 'enrolled', array( 'username' => 'padure-example', 'name' => 'Pădure Înaltă' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
$data = array_values( $GLOBALS['made_users'] )[0];
ck( 'with a WordPress.org username: the login is the username, the profile its address', array( $data['user_login'], $data['user_url'] ), array( 'padure-example', 'https://profiles.wordpress.org/padure-example/' ) );

foreach ( array( 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子' ) as $n => $name ) {
	fresh( true );
	enroll( KEY_ONE, 'student-' . $n . '@example.edu', 'enrolled', array( 'name' => $name ) );
	WPCPM_People_Accounts::follow( KEY_ONE );
	$data = array_values( $GLOBALS['made_users'] )[0];
	ck( 'the display name of "' . $name . '" is kept byte for byte', array( $data['display_name'], $data['nickname'] ), array( $name, $name ) );
}

echo "\n=== The stamp first, compared exactly ===\n";

// The database finds a stamp with a space at its end, or in another letter case, by the key; neither is the key.
foreach ( array( 'padded on both sides' => ' ' . KEY_ONE . ' ', 'padded at its end' => KEY_ONE . ' ', 'in another letter case' => strtoupper( KEY_ONE ) ) as $what => $stamp ) {
	fresh( true );
	enroll( KEY_ONE, 'zdzblo@example.org' );
	$GLOBALS['user_queries'] = array();
	$padded                  = account( 'padded', 'padded@example.org', array( 'subscriber' ), array( STAMP => $stamp ) );
	$kept                    = accounts();
	$answer                  = WPCPM_People_Accounts::follow( KEY_ONE );
	ck( 'an account stamped with the key ' . $what . ' is not the key\'s: a new account is made', array( $answer['made'], $answer['account'] !== $padded ), array( true, true ) );
	ck( 'and that account is left as it was', accounts()[ $padded ], $kept[ $padded ] );
	ck( 'the stamp was asked for once, by the key', array_column( $GLOBALS['user_queries'], 'meta_value' ), array( KEY_ONE ) );
}

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$stamped          = account( 'stamped-one', 'zdzblo@example.org', array( 'subscriber' ), array( STAMP => KEY_ONE ) );
$GLOBALS['reads'] = array();
ck( 'an account stamped with the key exactly, at the enrollment\'s address, is used', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $stamped, 'made' => false, 'adopted' => true, 'role' => 'given' ) );
ck( 'found by the stamp: this class looks no address up; the give\'s one lookup is the store\'s, of the whole person', array( reads( 'get_user_by from WPCPM_People_Accounts' ), reads( 'get_user_by from WPCPM_Enrollments' ), reads( 'get_user_by' ) ), array( 0, 1, 1 ) );
ck( 'it is the author, gained the Student role, and holds the stamp once; nothing made, no invitation', array( record( KEY_ONE )['user_id'], $GLOBALS['users'][ $stamped ]['roles'], $GLOBALS['umeta'][ $stamped ][ STAMP ], count( $GLOBALS['made_users'] ), $GLOBALS['invites'] ), array( $stamped, array( 'subscriber', 'wpcpm_student' ), array( KEY_ONE ), 0, array() ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$elsewhere = account( 'stamped-one', 'stamped@example.org', array( 'wpcpm_student' ), array( STAMP => KEY_ONE ) );
$there     = account( 'zdzblo', 'zdzblo@example.org', array( 'subscriber' ) );
ck( 'an account stamped with the key at another address is not the key\'s: the account at the address is adopted', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $there, 'made' => false, 'adopted' => true, 'role' => 'given' ) );
ck( 'the stamp is taken off the account at the other address; holding no enrollment, under revoke it loses the Student role, and nothing else of it changed', accounts()[ $elsewhere ], array( 'stamped-one', 'stamped@example.org', array( 'subscriber' ), array() ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$mentor_stamped = account( 'held-account', 'zdzblo@example.org', array( 'wpcpm_mentor' ), array( STAMP => KEY_ONE, 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) );
$kept           = accounts();
ck( 'an account stamped with the key that the fence blocks (a mentor\'s) is fenced', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_fenced', FENCED ) );
ck( 'nothing given, nothing made, the account unchanged, one fenced row', array( record( KEY_ONE )['user_id'], accounts(), rows_saying( KEY_ONE, FENCED ) ), array( 0, $kept, 1 ) );

// An enrollment made at a mistyped address; the give refused; the address corrected; followed again.
fresh( true );
enroll( KEY_ONE, 'zdzbol@example.org' );
$name  = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token = WPCPM_Lock::take( $name, 30 );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped = array_keys( $GLOBALS['users'] )[0];
ck( 'at the mistyped address an account was made and stamped, and the give refused', array( $GLOBALS['umeta'][ $mistyped ][ STAMP ], record( KEY_ONE )['user_id'] ), array( array( KEY_ONE ), 0 ) );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
$id = record( KEY_ONE )['user_id'];
ck( 'the address corrected: a new account at the corrected address holds the record', array( $id > 0 && $id !== $mistyped, $GLOBALS['users'][ $id ]['email'] ?? null, $GLOBALS['umeta'][ $id ][ STAMP ] ?? null ), array( true, 'zdzblo@example.org', array( KEY_ONE ) ) );
ck( 'the account at the mistyped address holds no stamp and no record', array( isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ), WPCPM_Enrollments::by_person( $mistyped ) ), array( false, array() ) );
ck( 'holding no enrollment, under revoke it loses the Student role as an account does on a close: Subscriber left, its address kept', array( $GLOBALS['users'][ $mistyped ]['roles'], $GLOBALS['users'][ $mistyped ]['email'] ), array( array( 'subscriber' ), 'zdzbol@example.org' ) );
ck( 'the account at the corrected address keeps its role', $GLOBALS['users'][ $id ]['roles'], array( 'wpcpm_student' ) );

// The same, the queue busy at the make: the invitation is owed by a mark, never queued.
fresh( true );
enroll( KEY_ONE, 'zdzbol@example.org' );
$name                    = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token                   = WPCPM_Lock::take( $name, 30 );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped = array_keys( $GLOBALS['users'] )[0];
ck( 'made at the mistyped address with the queue busy: owed its invitation, none queued', array( isset( $GLOBALS['umeta'][ $mistyped ][ OWED ] ), $GLOBALS['invites'] ), array( true, array() ) );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
$id = record( KEY_ONE )['user_id'];
run_events( RETRY );
ck( 'the address corrected: the old account owes no invitation, holds no stamp, and none is ever queued for it', array( isset( $GLOBALS['umeta'][ $mistyped ][ OWED ] ), isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ), in_array( $mistyped, $GLOBALS['invites'], true ), $id > 0 && $id !== $mistyped ), array( false, false, false, true ) );
ck( 'and under revoke has Subscriber left', $GLOBALS['users'][ $mistyped ]['roles'], array( 'subscriber' ) );

// The same under keep.
fresh( true );
$GLOBALS['student_on_inactive'] = 'keep';
enroll( KEY_ONE, 'zdzbol@example.org' );
$name                    = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token                   = WPCPM_Lock::take( $name, 30 );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped = array_keys( $GLOBALS['users'] )[0];
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
ck( 'under keep the old account keeps the Student role, and still owes no invitation and holds no stamp', array( $GLOBALS['users'][ $mistyped ]['roles'], isset( $GLOBALS['umeta'][ $mistyped ][ OWED ] ), isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ) ), array( array( 'wpcpm_student' ), false, false ) );

// The old account holds another enrollment, a graduated one: it is left alone but for the stamp.
fresh( true );
enroll( KEY_ONE, 'zdzbol@example.org' );
$name                    = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token                   = WPCPM_Lock::take( $name, 30 );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped = array_keys( $GLOBALS['users'] )[0];
enroll( KEY_TWO, 'zdzbol@example.org', 'graduated', array( 'user_id' => $mistyped ) );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
ck( 'an old account that holds another enrollment keeps its role and its owed mark', array( $GLOBALS['users'][ $mistyped ]['roles'], isset( $GLOBALS['umeta'][ $mistyped ][ OWED ] ), isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ) ), array( array( 'wpcpm_student' ), true, false ) );

echo "\n=== The address, in lower case, never a login ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$subscriber = account( 'someone-else', 'Zdzblo@Example.ORG', array( 'subscriber' ) );
ck( 'a Subscriber at the address in another letter case is adopted', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $subscriber, 'made' => false, 'adopted' => true, 'role' => 'given' ) );
ck( 'it gains the Student role, keeps its own, and its address is not touched', array( $GLOBALS['users'][ $subscriber ]['roles'], $GLOBALS['users'][ $subscriber ]['email'] ), array( array( 'subscriber', 'wpcpm_student' ), 'Zdzblo@Example.ORG' ) );
ck( 'no invitation for an account adopted', $GLOBALS['invites'], array() );
ck( 'its stamp is the key, once', $GLOBALS['umeta'][ $subscriber ][ STAMP ], array( KEY_ONE ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$student = account( 'zdzblo-student', 'zdzblo@example.org', array( 'wpcpm_student' ) );
ck( 'a Student at the address is adopted and keeps the role it holds', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $student, 'made' => false, 'adopted' => true, 'role' => 'kept' ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$by_login = account( 'zdzblo', 'other-person@example.org', array( 'subscriber' ) );
$kept     = accounts();
$answer   = WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an account whose login is the local part and whose address differs is never found: a new account is made', array( $answer['made'], $GLOBALS['users'][ $answer['account'] ]['login'] ), array( true, 'zdzblo2' ) );
ck( 'and the account of that login is left as it was', accounts()[ $by_login ], $kept[ $by_login ] );

fresh( true );
enroll( KEY_ONE, 'zdzblo+wp@example.org' );
$plain  = account( 'zdzblo', 'zdzblo@example.org', array( 'subscriber' ) );
$kept   = accounts();
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an address with a plus tag is another address: a new account at it', array( $answer['made'], $GLOBALS['users'][ $answer['account'] ]['email'] ), array( true, 'zdzblo+wp@example.org' ) );
ck( 'and the account at the plain address is left as it was', accounts()[ $plain ], $kept[ $plain ] );

fresh( true );
enroll( KEY_ONE, 'ana.maria@example.org' );
$dotless = account( 'anamaria', 'anamaria@example.org', array( 'subscriber' ) );
$answer  = WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an address with other dots is another address', array( $answer['made'], $answer['account'] !== $dotless ), array( true, true ) );

// The database hands back an account whose address differs by an accent or a space at its end; neither is this
// address's, and core then refuses a second account at it.
foreach ( array( 'an accent' => 'zdzbló@example.org', 'a space at its end' => 'zdzblo@example.org ' ) as $what => $near ) {
	fresh( true );
	enroll( KEY_ONE, 'zdzblo@example.org' );
	$alike = account( 'alike', $near, array( 'subscriber' ) );
	$kept  = accounts();
	ck( 'an account whose address differs by ' . $what . ' is not adopted: no account could be made', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_made', NOT_MADE ) );
	ck( 'that account is left as it was, and the enrollment held by its address', array( accounts(), record( KEY_ONE )['user_id'] ), array( $kept, 0 ) );
}

fresh( true );
$changed = account( 'old-address', 'old@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'old@example.org' );
$GLOBALS['users'][ $changed ]['email'] = 'new@example.org';
$kept   = accounts();
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an account whose address was changed after the enrollment was made is not found by it: a new account is made', array( $answer['made'], $GLOBALS['users'][ $answer['account'] ]['email'] ), array( true, 'old@example.org' ) );
ck( 'and the changed account is left as it was', accounts()[ $changed ], $kept[ $changed ] );

echo "\n=== The fence, and Administrators ===\n";

$fenced_cases = array(
	'a mentor\'s account'              => array( array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) ),
	'a mentor\'s account with the Subscriber role' => array( array( 'subscriber' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) ),
	'a school member\'s account'       => array( array( 'subscriber' ), array( 'wpcpm_institution_record_id' => 'recINSTITUTION001' ) ),
	'a former school member\'s account' => array( array( 'subscriber' ), array( 'wpcpm_institution_record_id_was' => 'recINSTITUTION001' ) ),
	'a sponsor\'s account'             => array( array( 'wpcpm_sponsor' ), array() ),
	'an account with an editor\'s role' => array( array( 'editor' ), array() ),
);

foreach ( $fenced_cases as $what => $case ) {
	fresh( true );
	enroll( KEY_ONE, 'zdzblo@example.org' );
	$held = account( 'held-account', 'zdzblo@example.org', $case[0], $case[1] );
	$kept = accounts();

	ck( $what . ' at the address is fenced, with its sentence', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_fenced', FENCED ) );
	ck( $what . ': one row, the sentence, and only that it was fenced', array_slice( rows( KEY_ONE ), 1 ), array( array( FENCED, array( 'fenced' => true ) ) ) );
	ck( $what . ': the account unchanged, none made, no invitation, the enrollment held by its address', array( accounts(), $GLOBALS['invites'], record( KEY_ONE )['user_id'] ), array( $kept, array(), 0 ) );
}

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
ck( 'heard from the made action, a fenced address makes nothing', count( $GLOBALS['users'] ), 1 );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
account( 'held-account', 'zdzblo@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'a second try at a fenced address writes no second row', rows_saying( KEY_ONE, FENCED ), 1 );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$bare = account( 'no-role', 'zdzblo@example.org', array() );
ck( 'an account with no role is adopted, as the students sync adopts it today, and gains Student', array( WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $bare ]['roles'] ), array( array( 'account' => $bare, 'made' => false, 'adopted' => true, 'role' => 'given' ), array( 'wpcpm_student' ) ) );

$manager_cases = array(
	'an Administrator\'s account'                     => array( array( 'administrator' ), array(), array() ),
	'an Administrator\'s account that is a student too' => array( array( 'administrator', 'wpcpm_student' ), array(), array() ),
	'an account given the capability to manage'      => array( array( 'subscriber' ), array( 'wpcpm_manage_program' ), array() ),
	'an Administrator\'s account stamped with the key' => array( array( 'administrator' ), array(), array( STAMP => KEY_ONE ) ),
);

foreach ( $manager_cases as $what => $case ) {
	fresh( true );
	enroll( KEY_ONE, 'zdzblo@example.org' );
	$admin                     = account( 'admin-account', 'zdzblo@example.org', $case[0], $case[2] );
	$GLOBALS['caps'][ $admin ] = $case[1];
	$kept                      = accounts();
	$GLOBALS['events']         = array();

	ck( $what . ' is never adopted', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_manager', MANAGER ) );
	ck( $what . ': nothing changed, nothing made, no row, no invitation', array( accounts(), unlocked( $GLOBALS['events'] ), count( rows( KEY_ONE ) ), $GLOBALS['invites'], record( KEY_ONE )['user_id'] ), array( $kept, array(), 1, array(), 0 ) );
}

echo "\n=== Only an enrolled enrollment held by its address ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'registered' );
ck( 'follow() of an enrollment waiting for a decision makes nothing', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );
ck( 'no account, no row but the made one', array( accounts(), count( rows( KEY_ONE ) ) ), array( array(), 1 ) );

fresh( true );
$GLOBALS['reads'] = array();
enroll( KEY_ONE, 'zdzblo@example.org', 'registered', array(), true );
ck( 'the made action at Waiting for a decision reaches nothing: no account looked for or made by this class; both lookups are the store\'s insert (the whole person\'s locks, then its one-current rule)', array( accounts(), reads( 'get_users' ), reads( 'get_user_by from WPCPM_People_Accounts' ), reads( 'get_user_by from WPCPM_Enrollments' ), reads( 'get_user_by' ) ), array( array(), 0, 0, 2, 2 ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'paused' );
ck( 'a paused enrollment is not followed', WPCPM_People_Accounts::follow( KEY_ONE )['made'], false );

fresh( true );
$owner = account( 'owner', 'zdzblo@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $owner ) );
ck( 'an enrollment that has its account, which holds the role, answers it and changes nothing', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $owner, 'made' => false, 'adopted' => false, 'role' => 'kept' ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
WPCPM_Enrollments::remove( KEY_ONE, 0 );
ck( 'a removed enrollment is not followed', array( WPCPM_People_Accounts::follow( KEY_ONE ), accounts() ), array( array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ), array() ) );
ck( 'nor a key no enrollment holds', WPCPM_People_Accounts::follow( KEY_TWO ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'paused', array( 'ground' => 'system' ) );
$GLOBALS['dispatch'] = true;
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
ck( 'a move back to Enrolled is followed: the account made and given', array( count( $GLOBALS['users'] ), record( KEY_ONE )['user_id'] > 0 ), array( 1, true ) );

echo "\n=== One person, one account ===\n";

// The store refuses the give: another request holds the person's lock of the address.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$name  = WPCPM_Enrollments::lock_name( 0, 'zdzblo@example.org' );
$token = WPCPM_Lock::take( $name, 30 );
ck( 'the store refusing the give answers its refusal unchanged', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_person_locked', LOCKED ) );
$made = array_keys( $GLOBALS['made_users'] );
ck( 'the account made is kept, stamped with the key, and the enrollment still held by its address', array( count( $made ), $GLOBALS['umeta'][ $made[0] ][ STAMP ], record( KEY_ONE )['user_id'] ), array( 1, array( KEY_ONE ), 0 ) );
ck( 'no "Given" row was written', rows_saying( KEY_ONE, 'Given the student\'s account.' ), 0 );
WPCPM_Lock::release( $name, $token );
ck( 'the next follow() finds it by its stamp, and makes no second account', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $made[0], 'made' => false, 'adopted' => true, 'role' => 'kept' ) );
ck( 'one account, the author, one "Given" row, one invitation, one stamp', array( count( $GLOBALS['users'] ), record( KEY_ONE )['user_id'], rows_saying( KEY_ONE, 'Given the student\'s account.' ), $GLOBALS['invites'], $GLOBALS['umeta'][ $made[0] ][ STAMP ] ), array( 1, $made[0], 1, array( $made[0] ), array( KEY_ONE ) ) );

// Two follows of one key at once: the made action in one request, a moved action in another, played while the first
// is making the account.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['on_insert_user'] = static function () {
	$GLOBALS['second'] = WPCPM_People_Accounts::follow( KEY_ONE );
};
$first = WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'two follows of one key at once: the second is refused while the first works', said( $GLOBALS['second'] ), array( 'wpcpm_person_locked', LOCKED ) );
ck( 'the first made the account and gave it', is_array( $first ) ? array( $first['made'], record( KEY_ONE )['user_id'] === $first['account'] ) : said( $first ), array( true, true ) );
ck( 'and the second, tried again, finds it given', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => is_array( $first ) ? $first['account'] : 0, 'made' => false, 'adopted' => false, 'role' => 'kept' ) );
ck( 'one account, one author, one "Given" row', array( count( $GLOBALS['users'] ), rows_saying( KEY_ONE, 'Given the student\'s account.' ) ), array( 1, 1 ) );

// A request cut short after the give, as the stamp is written once more.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['die_after_stamp'] = true;
try {
	WPCPM_People_Accounts::follow( KEY_ONE );
	$cut = false;
} catch ( RuntimeException $e ) {
	$cut = true;
}
$made = array_keys( $GLOBALS['users'] );
ck( 'a request cut short after the give, as the stamp is written again, leaves the record given and the stamp the key', array( $cut, count( $made ), record( KEY_ONE )['user_id'], $GLOBALS['umeta'][ $made[0] ][ STAMP ] ), array( true, 1, $made[0], array( KEY_ONE ) ) );
ck( 'and lets this class\'s lock go', locks_held(), array() );
ck( 'the next follow() gives nothing more: one account, one "Given" row', array( WPCPM_People_Accounts::follow( KEY_ONE ), count( $GLOBALS['users'] ), rows_saying( KEY_ONE, 'Given the student\'s account.' ) ), array( array( 'account' => $made[0], 'made' => false, 'adopted' => false, 'role' => 'kept' ), 1, 1 ) );

// A request cut short after the account, as its invitation is asked for.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['die_at_invite'] = true;
try {
	WPCPM_People_Accounts::follow( KEY_ONE );
	$cut = false;
} catch ( RuntimeException $e ) {
	$cut = true;
}
$made = array_keys( $GLOBALS['users'] );
ck( 'a request cut short after the account, as its invitation is asked for, leaves it stamped and owed its invitation, with no author', array( $cut, count( $made ), $GLOBALS['umeta'][ $made[0] ][ STAMP ], isset( $GLOBALS['umeta'][ $made[0] ][ OWED ] ), $GLOBALS['invites'], record( KEY_ONE )['user_id'] ), array( true, 1, array( KEY_ONE ), true, array(), 0 ) );
ck( 'the next follow() finds it by its stamp: no second account', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $made[0], 'made' => false, 'adopted' => true, 'role' => 'kept' ) );
ck( 'one account, the author, its stamp the key; its invitation queued by the later follow, once', array( count( $GLOBALS['users'] ), record( KEY_ONE )['user_id'], $GLOBALS['umeta'][ $made[0] ][ STAMP ], $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $made[0] ][ OWED ] ) ), array( 1, $made[0], array( KEY_ONE ), array( $made[0] ), false ) );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'and another follow queues none again', $GLOBALS['invites'], array( $made[0] ) );

// A request cut short as the account is made, once core has written it with its meta: its stamp and its mark are there.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['die_at_register'] = true;
try {
	WPCPM_People_Accounts::follow( KEY_ONE );
	$cut = false;
} catch ( Error $e ) {
	$cut = true;
}
$made = array_keys( $GLOBALS['users'] );
ck( 'a request cut short as the account is made leaves it stamped and owed its invitation, with no author', array( $cut, count( $made ), $GLOBALS['umeta'][ $made[0] ][ STAMP ] ?? null, isset( $GLOBALS['umeta'][ $made[0] ][ OWED ] ), record( KEY_ONE )['user_id'] ), array( true, 1, array( KEY_ONE ), true, 0 ) );
$GLOBALS['reads'] = array();
ck( 'the next follow() finds it by its stamp, not its address, and gives it the record: no second account; the one lookup is the store\'s give', array( WPCPM_People_Accounts::follow( KEY_ONE ), reads( 'get_user_by from WPCPM_People_Accounts' ), reads( 'get_user_by from WPCPM_Enrollments' ), count( $GLOBALS['users'] ), record( KEY_ONE )['user_id'] ), array( array( 'account' => $made[0], 'made' => false, 'adopted' => true, 'role' => 'kept' ), 0, 1, 1, $made[0] ) );
ck( 'and queues one invitation, owed no more', array( $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $made[0] ][ OWED ] ) ), array( array( $made[0] ), false ) );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'and none again', $GLOBALS['invites'], array( $made[0] ) );

fresh( true );
$GLOBALS['welcome'] = false;
enroll( KEY_ONE, 'zdzblo@example.org' );
WPCPM_People_Accounts::follow( KEY_ONE );
$data = array_values( $GLOBALS['made_users'] )[0];
ck( 'with invitations off the account is made with its stamp and no mark', $data['meta_input'], array( STAMP => KEY_ONE ) );

echo "\n=== A try that cannot help is not booked ===\n";

fresh( true );
$holder = account( 'holder', 'zdzblo@example.org', array( 'wpcpm_student' ), array( STAMP => KEY_ONE ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $holder ) );
filled( KEY_TWO, 'zdzblo@example.org' );
ck( 'a give refused because the account holds another current enrollment (the second filled from Airtable)', said( WPCPM_People_Accounts::follow( KEY_TWO ) )[0], 'wpcpm_enr_current' );
ck( 'books no try', $GLOBALS['cron'], array() );

fresh( true );
freeze();
foreach ( array( 'not a key', 'enrSITE000000000', array( KEY_ONE ), 42 ) as $value ) {
	WPCPM_People_Accounts::on_retry( $value );
}
ck( 'a try asked for a value that is no enrollment\'s key books nothing', $GLOBALS['cron'], array() );
WPCPM_People_Accounts::on_retry( ' ' . KEY_ONE . ' ' );
ck( 'a padded key is booked by the key itself', array_column( $GLOBALS['cron'], 1 ), array( array( KEY_ONE ) ) );

// This class's own lock held by another request.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$own   = 'wpcpm_people_account_' . substr( hash( 'sha256', 'zdzblo@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $own, 30 );
ck( 'while another request follows the same address, the follow is refused', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_person_locked', LOCKED ) );
ck( 'and nothing is made', array( accounts(), record( KEY_ONE )['user_id'] ), array( array(), 0 ) );
WPCPM_Lock::release( $own, $token );

// Two enrollments of one address in one request, two tracks: the store refuses the second before any account.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$first             = record( KEY_ONE )['user_id'];
$GLOBALS['events'] = array();
$made2             = enroll( KEY_TWO, 'zdzblo@example.org', 'enrolled', array( 'track' => 'developer' ), true );
ck( 'two enrollments of one address in one request: the store refuses the second, the first held by its account', array( said( $made2 ), $first > 0 ), array( array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' ), true ) );
ck( 'nothing made for it, so this class is not reached: no made action, no second account, no record', array( in_array( 'action wpcpm_enrollment_made', $GLOBALS['events'], true ), count( $GLOBALS['users'] ), WPCPM_Enrollments::find_by_key( KEY_TWO, true ) ), array( false, 1, 0 ) );
ck( 'the account\'s stamp stays the first key, and one invitation', array( $GLOBALS['umeta'][ $first ][ STAMP ], $GLOBALS['invites'] ), array( array( KEY_ONE ), array( $first ) ) );

// An account that holds another current enrollment as its author, a student on two tracks.
fresh( true );
$two = account( 'two-tracks', 'zdzblo@example.org', array( 'wpcpm_student' ), array( STAMP => KEY_ONE ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $two ) );
filled( KEY_TWO, 'zdzblo@example.org' );
$kept = accounts();
ck( 'an address whose account holds another current enrollment (the second filled from Airtable): the fence lets it be adopted, the store refuses it', said( WPCPM_People_Accounts::follow( KEY_TWO ) ), array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' ) );
ck( 'the account is left as it was, its stamp the first key, and the enrollment held by its address', array( accounts(), record( KEY_TWO )['user_id'] ), array( $kept, 0 ) );

// A student enrolled, dropped and enrolled again.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
$GLOBALS['dispatch'] = true;
enroll( KEY_THREE, 'zdzblo@example.org', 'enrolled', array(), true );
ck( 'enrolled, dropped and enrolled again: the same account, found at its address, holds the new enrollment', array( count( $GLOBALS['users'] ), record( KEY_THREE )['user_id'] ), array( 1, $student ) );
ck( 'its stamp is the new key, once, and it was invited once', array( $GLOBALS['umeta'][ $student ][ STAMP ], $GLOBALS['invites'] ), array( array( KEY_THREE ), array( $student ) ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
$GLOBALS['dispatch'] = true;
$GLOBALS['users'][ $student ]['email'] = 'moved-on@example.org';
enroll( KEY_FOUR, 'zdzblo@example.org', 'enrolled', array(), true );
ck( 'enrolled again at the old address after the account\'s address changed: a new account is made', array( count( $GLOBALS['users'] ), record( KEY_FOUR )['user_id'] !== $student ), array( 2, true ) );

echo "\n=== An account that cannot be made ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['random_fails'] = true;
ck( 'no source of randomness for the password: the refusal, with its sentence', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_made', NOT_MADE ) );
ck( 'no account, no stamp, no invitation, the enrollment held by its address', array( accounts(), $GLOBALS['invites'], record( KEY_ONE )['user_id'] ), array( array(), array(), 0 ) );
ck( 'and this class\'s lock let go', locks_held(), array() );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['insert_user_answer'] = new WP_Error( 'existing_user_login', 'Sorry, that username already exists!' );
ck( 'WordPress refusing the account: the same refusal, never its words', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_made', NOT_MADE ) );
ck( 'nothing made', array( accounts(), $GLOBALS['invites'] ), array( array(), array() ) );

fresh( true );
enroll( KEY_ONE, '架空@example.org' );
ck( 'an address WordPress takes no account at: the refusal, with its sentence', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_accounts_address', NO_ADDRESS ) );
ck( 'nothing made, the enrollment held as it is, one row: the sentence, and that the address was not one', array( accounts(), record( KEY_ONE )['user_id'], array_slice( rows( KEY_ONE ), 1 ) ), array( array(), 0, array( array( NO_ADDRESS, array( 'address' => false ) ) ) ) );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'asked again, no second row', rows_saying( KEY_ONE, NO_ADDRESS ), 1 );

echo "\n=== The role comes with the record ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$subscriber = account( 'someone-else', 'zdzblo@example.org', array( 'subscriber' ) );
$name       = WPCPM_Enrollments::lock_name( 0, 'zdzblo@example.org' );
$token      = WPCPM_Lock::take( $name, 30 );
ck( 'a Subscriber at the address, the give refused', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_person_locked', LOCKED ) );
ck( 'its roles as they were, no stamp, the enrollment held by its address', array( $GLOBALS['users'][ $subscriber ]['roles'], isset( $GLOBALS['umeta'][ $subscriber ][ STAMP ] ), record( KEY_ONE )['user_id'] ), array( array( 'subscriber' ), false, 0 ) );
WPCPM_Lock::release( $name, $token );
ck( 'the give then made', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $subscriber, 'made' => false, 'adopted' => true, 'role' => 'given' ) );
ck( 'the role and the stamp come with it', array( $GLOBALS['users'][ $subscriber ]['roles'], $GLOBALS['umeta'][ $subscriber ][ STAMP ], record( KEY_ONE )['user_id'] ), array( array( 'subscriber', 'wpcpm_student' ), array( KEY_ONE ), $subscriber ) );

fresh( true );
$holder = account( 'holder', 'zdzblo@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $holder ) );
filled( KEY_TWO, 'zdzblo@example.org' );
ck( 'a Subscriber that holds another current enrollment (the second filled from Airtable): the store refuses the give', said( WPCPM_People_Accounts::follow( KEY_TWO ) )[0], 'wpcpm_enr_current' );
ck( 'and no role was given', $GLOBALS['users'][ $holder ]['roles'], array( 'subscriber' ) );

echo "\n=== The record follows an account's own address ===\n";

/** Somebody changes the address on their account: WordPress writes it, then hands `profile_update` the account before. */
function readdress( $user_id, $email ) {
	$before                                  = (object) array( 'ID' => $user_id, 'user_email' => $GLOBALS['users'][ $user_id ]['email'] );
	$GLOBALS['users'][ $user_id ]['email'] = $email;
	wp_cache_delete( $user_id, 'users' );
	do_action( 'profile_update', $user_id, $before );
}

/** One person who mentors and studies, their two enrollments and their mentor record; what each holds. */
function person_of_three( $on_site = true, $other = 'ania@example.org' ) {
	fresh( true );
	$id = account( 'ania', 'ania@example.org', array( 'wpcpm_student', 'wpcpm_mentor' ) );
	enroll( KEY_ONE, 'ania@example.org', 'graduated', array( 'user_id' => $id ) );
	enroll( KEY_TWO, $other, 'enrolled', array( 'user_id' => $id ) );
	WPCPM_Mentor_Records::insert( array( 'key' => 'mntADDR0000000001', 'state' => 'active', 'name' => 'Ania Example', 'email' => 'ania@example.org', 'user_id' => $id ), 0, 'system', 'activation' );
	$GLOBALS['cron']    = array();
	$GLOBALS['on_site'] = $on_site;
	return $id;
}
$addresses = static function () {
	return array( record( KEY_ONE )['email'], record( KEY_TWO )['email'], WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( 'mntADDR0000000001' ) )['email'] );
};
$ania = person_of_three();
$roles = $GLOBALS['users'][ $ania ]['roles'];
readdress( $ania, ' Ania.New@example.org ' );
ck( 'a person changes the address on their account: both enrollments and the mentor record hold the new one, in lower case', $addresses(), array( 'ania.new@example.org', 'ania.new@example.org', 'ania.new@example.org' ) );
ck( 'each enrollment says so once in its history, the account keeps its roles and nothing is booked', array( count( rows( KEY_ONE ) ) - count( array_filter( rows( KEY_ONE ), static function ( $r ) { return false === stripos( $r[0], 'address' ); } ) ), $GLOBALS['users'][ $ania ]['roles'], $GLOBALS['cron'] ), array( 1, $roles, array() ) );
$history = count( rows( KEY_TWO ) );
readdress( $ania, 'ANIA.new@example.org' );
ck( 'the same address in other letters changes nothing', array( $addresses(), count( rows( KEY_TWO ) ) ), array( array( 'ania.new@example.org', 'ania.new@example.org', 'ania.new@example.org' ), $history ) );

$ania = person_of_three( true, 'ania.school@example.org' );
readdress( $ania, 'ania.new@example.org' );
ck( 'an enrollment kept at another address on purpose stays as it is', $addresses(), array( 'ania.new@example.org', 'ania.school@example.org', 'ania.new@example.org' ) );

$ania = person_of_three( false );
readdress( $ania, 'ania.new@example.org' );
$GLOBALS['on_site'] = true;
ck( 'while the site does not keep the record, nothing changes and nothing is booked', array( $addresses(), $GLOBALS['cron'] ), array( array( 'ania@example.org', 'ania@example.org', 'ania@example.org' ), array() ) );

$ania = person_of_three();
readdress( $ania, '' );
ck( 'an account left with no address changes no record', $addresses(), array( 'ania@example.org', 'ania@example.org', 'ania@example.org' ) );

// The person's lock held by another request: tried again a minute later, with a hash in the address's place.
$ania  = person_of_three();
$name  = WPCPM_Enrollments::lock_name( $ania );
$token = WPCPM_Lock::take( $name, 30 );
readdress( $ania, 'ania.new@example.org' );
ck( 'a held lock keeps the enrollments as they were and books one try', array( $addresses(), count( $GLOBALS['cron'] ), $GLOBALS['cron'][0][0] ?? '', $GLOBALS['cron'][0][1] ?? null ), array( array( 'ania@example.org', 'ania@example.org', 'ania.new@example.org' ), 1, RETRY_ADDRESS, array( $ania, hash( 'sha256', 'ania@example.org' ) ) ) );
WPCPM_Lock::release( $name, $token );
run_events( RETRY_ADDRESS );
ck( 'the try run with the lock free puts them right and books nothing more', array( $addresses(), $GLOBALS['cron'] ), array( array( 'ania.new@example.org', 'ania.new@example.org', 'ania.new@example.org' ), array() ) );

$ania = person_of_three();
freeze();
freeze_new_request();
readdress( $ania, 'ania.new@example.org' );
ck( 'while the record is frozen nothing is written and one try is booked', array( $addresses(), array_column( $GLOBALS['cron'], 0 ) ), array( array( 'ania@example.org', 'ania@example.org', 'ania@example.org' ), array( RETRY_ADDRESS ) ) );
unset( $GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ] );
freeze_new_request();
run_events( RETRY_ADDRESS );
ck( 'and the try after it puts them right', $addresses(), array( 'ania.new@example.org', 'ania.new@example.org', 'ania.new@example.org' ) );

// A record changed by another request between the look at it and the write: what it holds now is not the old address of this person.
$ania   = person_of_three();
$mentor = WPCPM_Mentor_Records::for_user( $ania );
$GLOBALS['wpdb']->take_hook = static function () use ( $mentor ) { WPCPM_Mentor_Records::patch( $mentor, array( 'email' => 'ania.chosen@example.org' ), 0, 'system' ); };
readdress( $ania, 'ania.new@example.org' );
ck( 'a mentor record given another address meanwhile keeps it, and nothing is booked', array( $addresses()[2], $GLOBALS['cron'] ), array( 'ania.chosen@example.org', array() ) );

$ania   = person_of_three();
$mentor = WPCPM_Mentor_Records::for_user( $ania );
$second = account( 'second', 'ania@example.org', array( 'wpcpm_mentor' ) );
$GLOBALS['wpdb']->take_hook = static function () use ( $mentor, $second ) { WPCPM_Mentor_Records::fill( array( 'key' => 'mntADDR0000000001', 'user_id' => $second ), 'handed-over', $mentor ); };
readdress( $ania, 'ania.new@example.org' );
ck( 'one given to another account meanwhile keeps that person\'s address', array( WPCPM_Mentor_Records::get( $mentor )['user_id'], $addresses()[2] ), array( $second, 'ania@example.org' ) );

$ania = person_of_three();
WPCPM_Mentor_Records::remove( 'mntADDR0000000001' );
$GLOBALS['wpdb']->take_hook = static function () { WPCPM_Enrollments::patch( WPCPM_Enrollments::find_by_key( KEY_ONE ), array( 'email' => 'ania.chosen@example.org' ), 0, 'system' ); };
readdress( $ania, 'ania.new@example.org' );
ck( 'an enrollment given another address meanwhile keeps it, and the other follows', array( record( KEY_ONE )['email'], record( KEY_TWO )['email'] ), array( 'ania.chosen@example.org', 'ania.new@example.org' ) );

// An enrollment that stopped being this person's while their address was followed: given to another account, or to none.
$ania_moved = array();
foreach ( array( 'another account' => true, 'no account' => false ) as $moved_how => $moved_to ) {
	$ania   = person_of_three();
	$second = $moved_to ? account( 'second', 'ania@example.org', array( 'wpcpm_student' ) ) : 0;
	WPCPM_Mentor_Records::remove( 'mntADDR0000000001' );
	$GLOBALS['wpdb']->take_hook = static function () use ( $second ) { wp_update_post( array( 'ID' => WPCPM_Enrollments::find_by_key( KEY_TWO ), 'post_author' => $second ) ); };
	readdress( $ania, 'ania.new@example.org' );
	$ania_moved[ $moved_how ] = array( record( KEY_ONE )['email'], record( KEY_TWO )['user_id'] === $second, record( KEY_TWO )['email'], $GLOBALS['cron'] );
}
ck( 'an enrollment no longer theirs keeps its address, and their other one follows', $ania_moved, array_fill_keys( array( 'another account', 'no account' ), array( 'ania.new@example.org', true, 'ania@example.org', array() ) ) );

// The address changed twice at once: the second change runs whole while the first one is writing. Once with a record's lock held too.
$twice = array();
foreach ( array( 'every lock free' => false, 'the enrollments locked' => true ) as $twice_how => $twice_held ) {
	$ania = person_of_three();
	$GLOBALS['user_copies']     = array();
	$GLOBALS['wpdb']->take_hook = static function () use ( $ania ) {
		$mine                   = $GLOBALS['user_copies'];
		$GLOBALS['user_copies'] = array();
		readdress( $ania, 'ania.second@example.org' );
		$GLOBALS['user_copies'] = $mine;
	};
	$token = '';
	if ( $twice_held ) {
		$hook                       = $GLOBALS['wpdb']->take_hook;
		$GLOBALS['wpdb']->take_hook = null;
		$token                      = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( $ania ), 30 );
		$GLOBALS['wpdb']->take_hook = $hook;
	}
	readdress( $ania, 'ania.first@example.org' );
	WPCPM_Lock::release( WPCPM_Enrollments::lock_name( $ania ), $token );
	$GLOBALS['user_copies'] = array(); // The try again is a request of its own.
	run_events( RETRY_ADDRESS );
	$twice[ $twice_how ] = array( $addresses(), $GLOBALS['cron'] );
	unset( $GLOBALS['user_copies'] );
}
$twice_want = array( array( 'ania.second@example.org', 'ania.second@example.org', 'ania.second@example.org' ), array() );
ck( 'an address changed again while the records follow the first change: they end on the account\'s own', $twice, array( 'every lock free' => $twice_want, 'the enrollments locked' => $twice_want ) );

echo "\n=== A refused give is tried again by itself ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$name  = WPCPM_Enrollments::lock_name( 0, 'zdzblo@example.org' );
$token = WPCPM_Lock::take( $name, 30 );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'the give refused by the person\'s lock books one try a minute later, its one argument the key', $GLOBALS['cron'], array( array( RETRY, array( KEY_ONE ), $GLOBALS['cron'][0][2] ) ) );
ck( 'a minute later', $GLOBALS['cron'][0][2] - time() >= 59 && $GLOBALS['cron'][0][2] - time() <= 61, true );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'refused again, it is not booked twice', count( $GLOBALS['cron'] ), 1 );
WPCPM_Lock::release( $name, $token );
run_events( RETRY );
$id = record( KEY_ONE )['user_id'];
ck( 'the try run with the lock free gives the record, with the role and the stamp', array( $id > 0, $GLOBALS['users'][ $id ]['roles'] ?? null, $GLOBALS['umeta'][ $id ][ STAMP ] ?? null, count( $GLOBALS['users'] ) ), array( true, array( 'wpcpm_student' ), array( KEY_ONE ), 1 ) );
ck( 'and books nothing more', $GLOBALS['cron'], array() );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$own   = 'wpcpm_people_account_' . substr( hash( 'sha256', 'zdzblo@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $own, 30 );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'refused by this class\'s own lock: one try booked, once', $GLOBALS['cron'], array( array( RETRY, array( KEY_ONE ), $GLOBALS['cron'][0][2] ) ) );
WPCPM_Lock::release( $own, $token );

fresh( false );
enroll( KEY_ONE, 'zdzblo@example.org' );
wp_schedule_single_event( time() + 60, RETRY, array( KEY_ONE ) );
$GLOBALS['reads'] = array();
run_events( RETRY );
ck( 'with the setting off the try does nothing: one test of the mode, nothing made, nothing booked', array( $GLOBALS['reads'], accounts(), $GLOBALS['cron'] ), array( array( 'setting people_on_site' ), array(), array() ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
freeze();
$GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ]['until'] = time() + 7200;
wp_schedule_single_event( time() + 60, RETRY, array( KEY_ONE ) );
run_events( RETRY );
ck( 'while the record is frozen the try makes nothing and is booked again', array( accounts(), record( KEY_ONE )['user_id'], array_column( $GLOBALS['cron'], 1 ) ), array( array(), 0, array( array( KEY_ONE ) ) ) );
$at = $GLOBALS['cron'][0][2];
ck( 'for the freeze\'s planned end two hours away, plus a minute, and not before', $at >= time() + 7259 && $at <= time() + 7261, true );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
freeze();
$GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ]['until'] = time() - 600;
wp_schedule_single_event( time() + 60, RETRY, array( KEY_ONE ) );
run_events( RETRY );
$at = $GLOBALS['cron'][0][2];
ck( 'the planned end past and the record still frozen: a minute from now', $at >= time() + 59 && $at <= time() + 61, true );
unset( $GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ] );
run_events( RETRY );
ck( 'the freeze lifted, the try gives the record', record( KEY_ONE )['user_id'] > 0, true );

fresh( true );
enroll( KEY_ONE, 'guard.student@example.org' );
$subscriber = account( 'guard-student', 'guard.student@example.org', array( 'subscriber' ) );
$name = 'wpcpm_account_delete_' . $subscriber;
$token = WPCPM_Lock::take( $name, 30 );
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
$at = $GLOBALS['cron'][0][2] ?? 0;
ck( 'a deletion guard refuses the give and books one retry a minute later', array( said( $answer ), array_map( static function ( $event ) { return array_slice( $event, 0, 2 ); }, $GLOBALS['cron'] ), $at >= time() + 59 && $at <= time() + 61, record( KEY_ONE )['user_id'] ), array( array( 'wpcpm_person_locked', LOCKED ), array( array( RETRY, array( KEY_ONE ) ) ), true, 0 ) );
WPCPM_Lock::release( $name, $token );
run_events( RETRY );
ck( 'the retried give works once the deletion guard is free', array( record( KEY_ONE )['user_id'], $GLOBALS['cron'], locks_held() ), array( $subscriber, array(), array() ) );

echo "\n=== A corrected address is heard ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
account( 'held-account', 'zdzblo@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'fixed@example.org' ), 0, 'system' );
$id = record( KEY_ONE )['user_id'];
ck( 'a fenced enrollment whose address is changed to one nobody holds: an account made there and given', array( $id > 0, $GLOBALS['users'][ $id ]['email'] ?? null ), array( true, 'fixed@example.org' ) );

foreach ( array(
	'the give\'s own change, the account' => array( 'user_id' => array( 'from' => 0, 'to' => 7 ) ),
	'a change of the account and the address together' => array( 'user_id' => array( 'from' => 0, 'to' => 7 ), 'email' => array( 'from' => 'a', 'to' => 'b' ) ),
	'a change of the name' => array( 'name' => array( 'from' => 'a', 'to' => 'b' ) ),
) as $what => $changes ) {
	fresh( true );
	enroll( KEY_ONE, 'zdzblo@example.org' );
	$GLOBALS['reads'] = array();
	WPCPM_People_Accounts::on_enrollment_changed( KEY_ONE, $changes, 0 );
	ck( $what . ' is not followed: one test of the mode, nothing read, nothing made', array( $GLOBALS['reads'], accounts() ), array( array( 'setting people_on_site' ), array() ) );
}

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
ck( 'the give the made action leads to is followed once: one account, one "Given" row', array( count( $GLOBALS['users'] ), rows_saying( KEY_ONE, 'Given the student\'s account.' ) ), array( 1, 1 ) );

echo "\n=== A refusal is written once ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
account( 'held-account', 'zdzblo@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) );
account( 'other-held', 'other-mentor@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000002' ) );
for ( $i = 0; $i < 5; $i++ ) {
	WPCPM_People_Accounts::follow( KEY_ONE );
}
ck( 'five asks of a fenced enrollment: one row', rows_saying( KEY_ONE, FENCED ), 1 );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'other-mentor@example.org' ), 0, 'system' );
ck( 'the address corrected and fenced again at another account: a second row', rows_saying( KEY_ONE, FENCED ), 2 );

echo "\n=== An invitation that could not be queued is owed ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
$answer                  = WPCPM_People_Accounts::follow( KEY_ONE );
$id                      = $answer['account'];
ck( 'the queue busy at the make: the account given, no invitation, the invitation owed, a try booked', array( $answer['made'], record( KEY_ONE )['user_id'] === $id, $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $id ][ OWED ] ), array_column( $GLOBALS['cron'], 1 ) ), array( true, true, array(), true, array( array( KEY_ONE ) ) ) );
run_events( RETRY );
ck( 'the try queues the invitation, once, and it is owed no more', array( $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $id ][ OWED ] ), $GLOBALS['cron'] ), array( array( $id ), false, array() ) );
WPCPM_People_Accounts::follow( KEY_ONE );
wp_schedule_single_event( time() + 60, RETRY, array( KEY_ONE ) );
run_events( RETRY );
ck( 'run again, and followed again: no second invitation', $GLOBALS['invites'], array( $id ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$adopted = account( 'someone-else', 'zdzblo@example.org', array( 'subscriber' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_People_Accounts::follow( KEY_ONE );
run_events( RETRY );
ck( 'an adopted account: no invitation ever, none owed', array( $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $adopted ][ OWED ] ) ), array( array(), false ) );

fresh( true );
$GLOBALS['welcome'] = false;
enroll( KEY_ONE, 'zdzblo@example.org' );
$id                 = WPCPM_People_Accounts::follow( KEY_ONE )['account'];
$GLOBALS['welcome'] = true;
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an account made while invitations were off is owed none, and is not invited once they are on', array( $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $id ][ OWED ] ) ), array( array(), false ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
$id                      = WPCPM_People_Accounts::follow( KEY_ONE )['account'];
$GLOBALS['welcome']      = false;
run_events( RETRY );
ck( 'an invitation owed is not queued while invitations are off', $GLOBALS['invites'], array() );
$GLOBALS['welcome']               = true;
$GLOBALS['umeta'][ $id ]['wpcpm_student_invited'] = array( 1798416000 );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'and an account sent its invitation another way is owed none: nothing queued', array( $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $id ][ OWED ] ) ), array( array(), false ) );

echo "\n=== A closed enrollment gives up the Student role, and a Reopen gives it back ===\n";

const MKEY = 'mntSITE0000000001';

/** A mentor record made through the store, with the listeners heard or not. */
function mentor_record( $user_id, $state = 'active', $heard = false ) {
	$GLOBALS['dispatch'] = $heard;

	$made = WPCPM_Mentor_Records::insert(
		array(
			'key'     => MKEY,
			'state'   => $state,
			'name'    => 'Pădure Înaltă',
			'email'   => 'padure@example.org',
			'user_id' => $user_id,
		),
		0,
		'system',
		'activation'
	);

	$GLOBALS['dispatch'] = true;

	return $made;
}

/** An enrollment's account made by the made action, then moved without the listeners. */
function student_moved( $key, array $states ) {
	enroll( $key, 'zdzblo@example.org', 'enrolled', array(), true );
	$GLOBALS['dispatch'] = false;

	foreach ( $states as $state ) {
		WPCPM_Enrollment_States::move( $key, $state, array( 'ground' => 'system', 'reason' => 'No participation' ) );
	}

	$GLOBALS['dispatch'] = true;

	return record( $key )['user_id'];
}

// Off: the setting off, the two listeners hear a close and a mentor made inactive.
fresh( false );
$off_student = account( 'zdzblo', 'zdzblo@example.org', array( 'wpcpm_student' ) );
$off_mentor  = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $off_student ) );
mentor_record( $off_mentor );
$before_accounts   = accounts();
$GLOBALS['events'] = array();
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
ck( 'with the setting off, Dropped out and a mentor made inactive change no role and no account', accounts(), $before_accounts );
ck( 'and no role event at all', preg_grep( '/role /', $GLOBALS['events'] ), array() );
$GLOBALS['reads'] = array();
WPCPM_People_Accounts::on_enrollment_moved( KEY_ONE, 'enrolled', 'dropped_out', 0 );
WPCPM_People_Accounts::on_mentor_rec_changed( MKEY, array( 'state' => array( 'from' => 'active', 'to' => 'inactive' ) ), 0 );
ck( 'each of the two callbacks made one test of the mode, and read nothing else', $GLOBALS['reads'], array( 'setting people_on_site', 'setting people_on_site' ) );
ck( 'follow_mentor() with the setting off answers that nothing was changed', WPCPM_People_Accounts::follow_mentor( MKEY ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );

fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
ck( 'Dropped out, under revoke: the Student role is taken', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $student, 'made' => false, 'adopted' => false, 'role' => 'taken' ) );
ck( 'Subscriber left; the account kept with its address and its record', array( $GLOBALS['users'][ $student ]['roles'], $GLOBALS['users'][ $student ]['email'], count( $GLOBALS['users'] ), record( KEY_ONE )['user_id'] ), array( array( 'subscriber' ), 'zdzblo@example.org', 1, $student ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
ck( 'the move itself heard: Dropped out leaves Subscriber', $GLOBALS['users'][ $student ]['roles'], array( 'subscriber' ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
ck( 'and the Reopen heard gives the Student role back', $GLOBALS['users'][ $student ]['roles'], array( 'subscriber', 'wpcpm_student' ) );

fresh( true );
$both = account( 'zdzblo', 'zdzblo@example.org', array( 'wpcpm_student', 'wpcpm_institution' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $both ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'failed', array( 'ground' => 'system' ) );
ck( 'an account with another role loses only the Student role: no Subscriber added', $GLOBALS['users'][ $both ]['roles'], array( 'wpcpm_institution' ) );

fresh( true );
$student = student_moved( KEY_ONE, array( 'graduated' ) );
ck( 'Graduated keeps the Student role', array( WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $student ]['roles'] ), array( array( 'account' => $student, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'wpcpm_student' ) ) );

fresh( true );
$two = account( 'two-tracks', 'zdzblo@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $two ) );
enroll( KEY_TWO, 'zdzblo@example.org', 'not_moving_forward', array( 'user_id' => $two, 'track' => 'developer' ) );
ck( 'Not continuing while the account holds another current enrollment keeps the role', array( WPCPM_People_Accounts::follow( KEY_TWO ), $GLOBALS['users'][ $two ]['roles'] ), array( array( 'account' => $two, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'wpcpm_student' ) ) );

fresh( true );
$graduate = account( 'graduate', 'zdzblo@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'graduated', array( 'user_id' => $graduate ) );
enroll( KEY_TWO, 'zdzblo@example.org', 'not_moving_forward', array( 'user_id' => $graduate, 'track' => 'developer' ) );
ck( 'a graduate whose later enrollment closes keeps the role', array( WPCPM_People_Accounts::follow( KEY_TWO ), $GLOBALS['users'][ $graduate ]['roles'] ), array( array( 'account' => $graduate, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'wpcpm_student' ) ) );

fresh( true );
$GLOBALS['student_on_inactive'] = 'keep';
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
ck( 'with student_on_inactive at keep, nothing is taken', array( WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $student ]['roles'] ), array( array( 'account' => $student, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'wpcpm_student' ) ) );

fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
$GLOBALS['dispatch'] = true;
ck( 'a Reopen gives the role back', array( WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $student ]['roles'] ), array( array( 'account' => $student, 'made' => false, 'adopted' => false, 'role' => 'given' ), array( 'subscriber', 'wpcpm_student' ) ) );
ck( 'and a second follow gives nothing more', WPCPM_People_Accounts::follow( KEY_ONE ), array( 'account' => $student, 'made' => false, 'adopted' => false, 'role' => 'kept' ) );

fresh( true );
$student = student_moved( KEY_ONE, array( 'paused', 'dropped_out' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Enrollment_States::move( KEY_ONE, 'paused', array( 'ground' => 'system' ) );
ck( 'a Reopen to Paused, heard, gives the role back too', $GLOBALS['users'][ $student ]['roles'], array( 'subscriber', 'wpcpm_student' ) );

fresh( true );
$bare = account( 'bare', 'zdzblo@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'paused', array( 'user_id' => $bare ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
ck( 'a move between current states, heard, gives the role to an account that lacks it', $GLOBALS['users'][ $bare ]['roles'], array( 'subscriber', 'wpcpm_student' ) );

fresh( true );
$admin = account( 'admin-student', 'zdzblo@example.org', array( 'administrator', 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $admin ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
ck( 'an Administrator\'s account keeps its roles on a close', array( WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $admin ]['roles'] ), array( array( 'account' => $admin, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'administrator', 'wpcpm_student' ) ) );

fresh( true );
$manager = account( 'manager', 'zdzblo@example.org', array( 'subscriber' ) );
$GLOBALS['caps'][ $manager ] = array( 'wpcpm_manage_program' );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $manager ) );
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
$GLOBALS['dispatch'] = true;
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
ck( 'an account that may manage the program gains no role on a Reopen', array( WPCPM_People_Accounts::follow( KEY_ONE )['role'], $GLOBALS['users'][ $manager ]['roles'] ), array( 'kept', array( 'subscriber' ) ) );

fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
freeze();
ck( 'while the record is frozen a close takes nothing', array( said( WPCPM_People_Accounts::follow( KEY_ONE ) )[0], $GLOBALS['users'][ $student ]['roles'] ), array( 'wpcpm_people_frozen', array( 'wpcpm_student' ) ) );

echo "\n=== The role follows the record whenever the class looks ===\n";

// A Reopen with more than twenty history rows after it.
fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['dispatch'] = false;
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
$GLOBALS['dispatch'] = true;
for ( $i = 0; $i < 21; $i++ ) {
	WPCPM_Institution_Audit::record_enrollment(
		array(
			'kind'       => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
			'enrollment' => KEY_ONE,
			'subject'    => KEY_ONE,
			'actor'      => 0,
			'ground'     => 'system',
			'message'    => 'Changed.',
			'data'       => array(),
		)
	);
}
ck( 'a Reopen with twenty-one history rows after it: the role given', array( WPCPM_People_Accounts::follow( KEY_ONE )['role'], $GLOBALS['users'][ $student ]['roles'] ), array( 'given', array( 'subscriber', 'wpcpm_student' ) ) );

// A move left made with no history row: the state written, the row refused.
fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
$post = record( KEY_ONE )['post_id'];
update_post_meta( $post, WPCPM_Enrollments::META_STATE, 'enrolled' );
update_post_meta( $post, WPCPM_Enrollments::META_CURRENT, '1' );
ck( 'a Reopen whose history row was refused: the role given', array( WPCPM_People_Accounts::follow( KEY_ONE )['role'], $GLOBALS['users'][ $student ]['roles'] ), array( 'given', array( 'subscriber', 'wpcpm_student' ) ) );

// A Reopen to Waiting for a decision gives no role.
fresh( true );
$waiting = account( 'waiting', 'zdzblo@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'registered', array( 'user_id' => $waiting ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'not_moving_forward', array( 'ground' => 'system' ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'registered', array( 'ground' => 'system' ) );
ck( 'a Reopen to Waiting for a decision, heard: no role given', array( record( KEY_ONE )['state'], WPCPM_People_Accounts::follow( KEY_ONE ), $GLOBALS['users'][ $waiting ]['roles'] ), array( 'registered', array( 'account' => $waiting, 'made' => false, 'adopted' => false, 'role' => '' ), array( 'subscriber' ) ) );

fresh( true );
$student = account( 'student', 'zdzblo@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'registered', array( 'user_id' => $student ) );
ck( 'nor is one taken at Waiting for a decision', array( WPCPM_People_Accounts::follow( KEY_ONE )['role'], $GLOBALS['users'][ $student ]['roles'] ), array( '', array( 'wpcpm_student' ) ) );

// The role taken by hand from a current student: the next follow gives it back.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['users'][ $student ]['roles'] = array( 'subscriber' );
ck( 'the role taken by hand from a current student: any follow gives it back', array( WPCPM_People_Accounts::follow( KEY_ONE )['role'], $GLOBALS['users'][ $student ]['roles'] ), array( 'given', array( 'subscriber', 'wpcpm_student' ) ) );

// A close; the role given back by hand; the address corrected: taken again.
fresh( true );
$student = student_moved( KEY_ONE, array( 'dropped_out' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['users'][ $student ]['roles'] = array( 'wpcpm_student' );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo.fixed@example.org' ), 0, 'system' );
ck( 'a close, the role given back by hand, then a corrected address: taken again', $GLOBALS['users'][ $student ]['roles'], array( 'subscriber' ) );

echo "\n=== A role is changed under the account's lock ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$own     = 'wpcpm_people_account_' . substr( hash( 'sha256', 'zdzblo@example.org' ), 0, 32 );
$token   = WPCPM_Lock::take( $own, 30 );
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
ck( 'the account\'s lock held during a close: no role changed, one try booked', array( $GLOBALS['users'][ $student ]['roles'], array_column( $GLOBALS['cron'], 1 ) ), array( array( 'wpcpm_student' ), array( array( KEY_ONE ) ) ) );
ck( 'and follow() answers as a lock held does', said( WPCPM_People_Accounts::follow( KEY_ONE ) ), array( 'wpcpm_person_locked', LOCKED ) );
WPCPM_Lock::release( $own, $token );
run_events( RETRY );
ck( 'the try with the lock free: the role as the record says', array( $GLOBALS['users'][ $student ]['roles'], $GLOBALS['cron'] ), array( array( 'subscriber' ), array() ) );

// Another request makes the student's next enrollment, and gives it, in the moment before the close takes the
// account's lock: once the first is closed the store takes the second, and its made action follows it.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['played'] = false;
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_give'] = static function ( $sql ) {
	if ( false === strpos( $sql, 'wpcpm_people_account_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_give'];
		return;
	}

	$GLOBALS['played'] = is_int( enroll( KEY_TWO, 'zdzblo@example.org', 'enrolled', array( 'track' => 'developer' ), true ) );
};
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
$GLOBALS['wpdb']->take_hook = null;
run_events( RETRY );
ck( 'the next enrollment given in the middle of the close: the student holds it, and ends with the role', array( $GLOBALS['played'], record( KEY_TWO )['user_id'], $GLOBALS['users'][ $student ]['roles'] ), array( true, $student, array( 'wpcpm_student' ) ) );

// Another request reopens the enrollment in the moment before the close takes the account's lock.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['played'] = false;
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_reopen'] = static function ( $sql ) {
	if ( false === strpos( $sql, 'wpcpm_people_account_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_reopen'];
		return;
	}

	$GLOBALS['played']   = true;
	$GLOBALS['dispatch'] = false;
	WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'system' ) );
	$GLOBALS['dispatch'] = true;
};
WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
$GLOBALS['wpdb']->take_hook = null;
ck( 'the enrollment reopened in the middle of the close: read again under the lock, the role kept', array( $GLOBALS['played'], record( KEY_ONE )['state'], $GLOBALS['users'][ $student ]['roles'] ), array( true, 'enrolled', array( 'wpcpm_student' ) ) );

// Another request closes the enrollment in the moment before a give-back takes the account's lock.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['users'][ $student ]['roles'] = array( 'subscriber' );
$GLOBALS['played'] = false;
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_close'] = static function ( $sql ) {
	if ( false === strpos( $sql, 'wpcpm_people_account_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_close'];
		return;
	}

	$GLOBALS['played']   = true;
	$GLOBALS['dispatch'] = false;
	WPCPM_Enrollment_States::move( KEY_ONE, 'dropped_out', array( 'ground' => 'system', 'reason' => 'No participation' ) );
	$GLOBALS['dispatch'] = true;
};
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['wpdb']->take_hook = null;
ck( 'the enrollment closed in the middle of a give-back: read again under the lock, no role given', array( $GLOBALS['played'], $answer['role'] ?? null, $GLOBALS['users'][ $student ]['roles'] ), array( true, 'kept', array( 'subscriber' ) ) );

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
mentor_record( $mentor );
$own   = 'wpcpm_people_account_' . substr( hash( 'sha256', 'padure@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $own, 30 );
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
ck( 'a mentor\'s account lock held: no role changed, and no try booked (the daily pass puts it right)', array( $GLOBALS['users'][ $mentor ]['roles'], said( WPCPM_People_Accounts::follow_mentor( MKEY ) ), $GLOBALS['cron'] ), array( array( 'wpcpm_mentor' ), array( 'wpcpm_person_locked', LOCKED ), array() ) );
WPCPM_Lock::release( $own, $token );

echo "\n=== The account left behind, under its own lock ===\n";

// Its lock held as the address is corrected: the stamp stays, the follow is refused and booked; the next does both.
fresh( true );
enroll( KEY_ONE, 'zdzbol@example.org' );
$name  = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token = WPCPM_Lock::take( $name, 30 );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped = array_keys( $GLOBALS['users'] )[0];
$GLOBALS['cron'] = array();
$old   = 'wpcpm_people_account_' . substr( hash( 'sha256', 'zdzbol@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $old, 30 );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
ck( 'the old account\'s lock held: its stamp and role stay, nothing given, one try booked', array( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ?? null, $GLOBALS['users'][ $mistyped ]['roles'], record( KEY_ONE )['user_id'], array_column( $GLOBALS['cron'], 1 ) ), array( array( KEY_ONE ), array( 'wpcpm_student' ), 0, array( array( KEY_ONE ) ) ) );
WPCPM_Lock::release( $old, $token );
run_events( RETRY );
$id = record( KEY_ONE )['user_id'];
ck( 'the try does both: the old account stripped, a new account given', array( isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ), $GLOBALS['users'][ $mistyped ]['roles'], $id > 0 && $id !== $mistyped ), array( false, array( 'subscriber' ), true ) );
ck( 'and its invitation, queued at its make, is taken back: never sent', in_array( $mistyped, $GLOBALS['invites'], true ), false );

// The queue's lock held as the left-behind account's invitation is taken back.
fresh( true );
enroll( KEY_ONE, 'zdzbol@example.org' );
$name  = WPCPM_Enrollments::lock_name( 0, 'zdzbol@example.org' );
$token = WPCPM_Lock::take( $name, 30 );
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$mistyped                  = array_keys( $GLOBALS['users'] )[0];
$GLOBALS['cron']           = array();
$GLOBALS['unqueue_answer'] = WPCPM_Mail::QUEUE_BUSY;
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'zdzblo@example.org' ), 0, 'system' );
ck( 'the queue busy: the old account left as it is, its stamp kept, one try booked', array( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ?? null, $GLOBALS['users'][ $mistyped ]['roles'], in_array( $mistyped, $GLOBALS['invites'], true ), array_column( $GLOBALS['cron'], 1 ) ), array( array( KEY_ONE ), array( 'wpcpm_student' ), true, array( array( KEY_ONE ) ) ) );
$GLOBALS['unqueue_answer'] = null;
run_events( RETRY );
ck( 'the try takes it back and strips it', array( isset( $GLOBALS['umeta'][ $mistyped ][ STAMP ] ), $GLOBALS['users'][ $mistyped ]['roles'], in_array( $mistyped, $GLOBALS['invites'], true ) ), array( false, array( 'subscriber' ), false ) );

// A manager's account stamped with the key at another address: only the stamp goes.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$boss = account( 'boss', 'boss@example.org', array( 'subscriber', 'wpcpm_student' ), array( STAMP => KEY_ONE, OWED => 1798416000 ) );
$GLOBALS['caps'][ $boss ] = array( 'wpcpm_manage_program' );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'a stamped account elsewhere that may manage the program: the stamp goes, nothing else, nothing taken back', array( $GLOBALS['users'][ $boss ]['roles'], isset( $GLOBALS['umeta'][ $boss ][ STAMP ] ), isset( $GLOBALS['umeta'][ $boss ][ OWED ] ), $GLOBALS['unqueued'] ), array( array( 'subscriber', 'wpcpm_student' ), false, true, array() ) );

// Made with the queue busy, the give refused, found again by its stamp at its own address.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$name                    = WPCPM_Enrollments::lock_name( 0, 'zdzblo@example.org' );
$token                   = WPCPM_Lock::take( $name, 30 );
$GLOBALS['queue_answer'] = WPCPM_Mail::QUEUE_BUSY;
WPCPM_People_Accounts::follow( KEY_ONE );
WPCPM_Lock::release( $name, $token );
$made = array_keys( $GLOBALS['users'] )[0];
ck( 'made with the queue busy and the give refused: owed its invitation', array( isset( $GLOBALS['umeta'][ $made ][ OWED ] ), $GLOBALS['invites'] ), array( true, array() ) );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'found again by its stamp at its own address: given, its invitation queued, its mark gone only then, its role kept', array( record( KEY_ONE )['user_id'], $GLOBALS['invites'], isset( $GLOBALS['umeta'][ $made ][ OWED ] ), $GLOBALS['users'][ $made ]['roles'], $GLOBALS['unqueued'] ), array( $made, array( $made ), false, array( 'wpcpm_student' ), array() ) );

echo "\n=== The pass that puts wrong roles right ===\n";

fresh( true );
$s1 = account( 's1', 's1@example.org', array( 'subscriber' ) );
$s2 = account( 's2', 's2@example.org', array() );
$s3 = account( 's3', 's3@example.org', array( 'subscriber' ) );
$sa = account( 'sa', 'sa@example.org', array( 'administrator' ) );
$ok = account( 'ok', 'ok@example.org', array( 'wpcpm_student' ) );
$gone = account( 'gone', 'gone@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 's1@example.org', 'enrolled', array( 'user_id' => $s1 ) );
enroll( KEY_TWO, 's2@example.org', 'paused', array( 'user_id' => $s2 ) );
enroll( KEY_THREE, 's3@example.org', 'pending', array( 'user_id' => $s3 ) );
enroll( KEY_FOUR, 'sa@example.org', 'enrolled', array( 'user_id' => $sa ) );
enroll( 'enrSITE0000000005', 'ok@example.org', 'enrolled', array( 'user_id' => $ok ) );
enroll( 'enrSITE0000000006', 'gone@example.org', 'dropped_out', array( 'user_id' => $gone ) );
$m1 = account( 'm1', 'm1@example.org', array( 'subscriber' ) );
$m2 = account( 'm2', 'm2@example.org', array( 'wpcpm_mentor' ) );
$GLOBALS['dispatch'] = false;
WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE0000000001', 'state' => 'active', 'name' => 'Mentor One', 'email' => 'm1@example.org', 'user_id' => $m1 ), 0, 'system', 'activation' );
WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE0000000002', 'state' => 'inactive', 'name' => 'Mentor Two', 'email' => 'm2@example.org', 'user_id' => $m2 ), 0, 'system', 'activation' );
$GLOBALS['dispatch'] = true;
$GLOBALS['heal_queries'] = array();
ck( 'three students and two mentors with a wrong role: put right, counted', WPCPM_People_Accounts::heal(), array( 'students' => 3, 'mentors' => 2, 'busy' => 0 ) );
ck( 'each holds what the record says', array( $GLOBALS['users'][ $s1 ]['roles'], $GLOBALS['users'][ $s2 ]['roles'], $GLOBALS['users'][ $s3 ]['roles'], $GLOBALS['users'][ $m1 ]['roles'], $GLOBALS['users'][ $m2 ]['roles'] ), array( array( 'subscriber', 'wpcpm_student' ), array( 'wpcpm_student' ), array( 'subscriber', 'wpcpm_student' ), array( 'subscriber', 'wpcpm_mentor' ), array( 'subscriber' ) ) );
ck( 'the Administrator among them untouched, an account already right and a closed one left as they are', array( $GLOBALS['users'][ $sa ]['roles'], $GLOBALS['users'][ $ok ]['roles'], $GLOBALS['users'][ $gone ]['roles'] ), array( array( 'administrator' ), array( 'wpcpm_student' ), array( 'subscriber' ) ) );
ck( 'one query a kind', count( $GLOBALS['heal_queries'] ), 2 );
ck( 'and run again, nothing left to put right but the Administrator, who is never changed', WPCPM_People_Accounts::heal(), array( 'students' => 0, 'mentors' => 0, 'busy' => 0 ) );

$GLOBALS['users'][ $s1 ]['roles'] = array( 'subscriber' );
$GLOBALS['users'][ $s2 ]['roles'] = array();
$GLOBALS['users'][ $s3 ]['roles'] = array( 'subscriber' );
ck( 'the limit: at most that many accounts changed a call', array( WPCPM_People_Accounts::heal( 2 ), WPCPM_People_Accounts::heal( 2 ) ), array( array( 'students' => 2, 'mentors' => 0, 'busy' => 0 ), array( 'students' => 1, 'mentors' => 0, 'busy' => 0 ) ) );

$GLOBALS['users'][ $s1 ]['roles'] = array( 'subscriber' );
$own   = 'wpcpm_people_account_' . substr( hash( 'sha256', 's1@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $own, 30 );
ck( 'an account whose lock is held is counted busy and left', array( WPCPM_People_Accounts::heal(), $GLOBALS['users'][ $s1 ]['roles'] ), array( array( 'students' => 0, 'mentors' => 0, 'busy' => 1 ), array( 'subscriber' ) ) );
WPCPM_Lock::release( $own, $token );

$GLOBALS['on_site']      = false;
$GLOBALS['heal_queries'] = array();
$GLOBALS['reads']        = array();
ck( 'with the setting off: no query, zeros', array( WPCPM_People_Accounts::heal(), $GLOBALS['heal_queries'], reads( 'get_posts' ), reads( 'get_users' ), $GLOBALS['users'][ $s1 ]['roles'] ), array( array( 'students' => 0, 'mentors' => 0, 'busy' => 0 ), array(), 0, 0, array( 'subscriber' ) ) );
$GLOBALS['on_site'] = true;
freeze();
ck( 'under the freeze: no query, zeros', array( WPCPM_People_Accounts::heal(), $GLOBALS['heal_queries'], $GLOBALS['users'][ $s1 ]['roles'] ), array( array( 'students' => 0, 'mentors' => 0, 'busy' => 0 ), array(), array( 'subscriber' ) ) );
unset( $GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ] );

$GLOBALS['on_inactive'] = 'keep';
$GLOBALS['users'][ $m2 ]['roles'] = array( 'wpcpm_mentor' );
WPCPM_People_Accounts::heal();
ck( 'under on_inactive at keep an inactive mentor\'s role stays', $GLOBALS['users'][ $m2 ]['roles'], array( 'wpcpm_mentor' ) );

echo "\n=== The pass's two queries, in their own words ===\n";

const STUDENTS_SQL = 'SELECT DISTINCT p.post_author FROM wp_posts p INNER JOIN wp_users u ON u.ID = p.post_author INNER JOIN wp_postmeta s ON s.post_id = p.ID AND s.meta_key = %s WHERE p.post_type = %s AND p.post_status = %s AND s.meta_value IN (%s, %s, %s) AND NOT EXISTS ( SELECT 1 FROM wp_usermeta c WHERE c.user_id = p.post_author AND c.meta_key = %s AND c.meta_value LIKE %s ) ORDER BY p.post_author';
const MENTOR_HELD  = 'EXISTS ( SELECT 1 FROM wp_usermeta c WHERE c.user_id = p.post_author AND c.meta_key = %s AND c.meta_value LIKE %s )';

fresh( true );
WPCPM_People_Accounts::heal();
ck( 'under revoke: two statements prepared, the students\' and the mentors\'', count( $GLOBALS['heal_prepared'] ), 2 );
ck(
	'the students\' query: the account must exist (the join leaves out an enrollment no account holds), the three states, the state\'s meta key, the site\'s capabilities key, the Student role\'s escaped pattern',
	$GLOBALS['heal_prepared'][0] ?? null,
	array( STUDENTS_SQL, array( '_wpcpm_enr_state', 'wpcpm_enrollment', 'private', 'enrolled', 'paused', 'pending', 'wp_capabilities', '%"wpcpm\\_student"%' ) )
);
ck( 'and it is prepared with as many values as it has places', substr_count( STUDENTS_SQL, '%s' ), count( $GLOBALS['heal_prepared'][0][1] ?? array() ) );
$mentors_sql = 'SELECT DISTINCT p.post_author FROM wp_posts p INNER JOIN wp_users u ON u.ID = p.post_author INNER JOIN wp_postmeta s ON s.post_id = p.ID AND s.meta_key = %s WHERE p.post_type = %s AND p.post_status = %s AND ( ( s.meta_value = %s AND NOT ' . MENTOR_HELD . ' ) OR ( s.meta_value = %s AND ' . MENTOR_HELD . ' ) ) ORDER BY p.post_author';
ck(
	'the mentors\' query under revoke: active and lacking the Mentor role, or inactive and holding it',
	$GLOBALS['heal_prepared'][1] ?? null,
	array( $mentors_sql, array( '_wpcpm_mrec_state', 'wpcpm_mentor_rec', 'private', 'active', 'wp_capabilities', '%"wpcpm\\_mentor"%', 'inactive', 'wp_capabilities', '%"wpcpm\\_mentor"%' ) )
);
ck( 'prepared with as many values as it has places', substr_count( $mentors_sql, '%s' ), count( $GLOBALS['heal_prepared'][1][1] ?? array() ) );

fresh( true );
$GLOBALS['on_inactive'] = 'keep';
WPCPM_People_Accounts::heal();
$mentors_keep = 'SELECT DISTINCT p.post_author FROM wp_posts p INNER JOIN wp_users u ON u.ID = p.post_author INNER JOIN wp_postmeta s ON s.post_id = p.ID AND s.meta_key = %s WHERE p.post_type = %s AND p.post_status = %s AND ( ( s.meta_value = %s AND NOT ' . MENTOR_HELD . ' ) ) ORDER BY p.post_author';
ck(
	'under keep the mentors\' query has no inactive branch, and six values',
	$GLOBALS['heal_prepared'][1] ?? null,
	array( $mentors_keep, array( '_wpcpm_mrec_state', 'wpcpm_mentor_rec', 'private', 'active', 'wp_capabilities', '%"wpcpm\\_mentor"%' ) )
);

echo "\n=== Five answers ===\n";

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
mentor_record( $mentor, 'active' );
ck( 'an active record whose account holds the Mentor role: kept, nothing changed', array( WPCPM_People_Accounts::follow_mentor( MKEY )['role'], $GLOBALS['users'][ $mentor ]['roles'] ), array( 'kept', array( 'wpcpm_mentor' ) ) );

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_student' ) );
mentor_record( $mentor, 'inactive' );
ck( 'an inactive record whose account lacks the Mentor role: kept, nothing changed', array( WPCPM_People_Accounts::follow_mentor( MKEY )['role'], $GLOBALS['users'][ $mentor ]['roles'] ), array( 'kept', array( 'wpcpm_student' ) ) );

// The account's address changed in the moment before the account's lock is taken.
fresh( true );
$student = account( 'zdzblo', 'zdzblo@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $student ) );
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_address'] = static function ( $sql ) use ( $student ) {
	if ( false === strpos( $sql, 'wpcpm_people_account_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_address'];
		return;
	}

	$GLOBALS['users'][ $student ]['email'] = 'zdzblo.new@example.org';
};
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['wpdb']->take_hook = null;
ck( 'the account\'s address changed between the read and the lock: refused as a lock held, no role changed, a try booked', array( said( $answer ), $GLOBALS['users'][ $student ]['roles'], array_column( $GLOBALS['cron'], 1 ) ), array( array( 'wpcpm_person_locked', LOCKED ), array( 'subscriber' ), array( array( KEY_ONE ) ) ) );

// The mentor record made inactive in the moment before the account's lock is taken.
fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'subscriber' ) );
mentor_record( $mentor, 'active' );
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_mentor'] = static function ( $sql ) {
	if ( false === strpos( $sql, 'wpcpm_people_account_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_mentor'];
		return;
	}

	$GLOBALS['dispatch'] = false;
	WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
	$GLOBALS['dispatch'] = true;
};
$answer = WPCPM_People_Accounts::follow_mentor( MKEY );
$GLOBALS['wpdb']->take_hook = null;
ck( 'a mentor record made inactive between the read and the lock: decided from the record read again, no role given', array( $answer['role'] ?? null, $GLOBALS['users'][ $mentor ]['roles'] ), array( 'kept', array( 'subscriber' ) ) );

// The pass: a mentor's lock held is busy; the limit counts students and mentors together.
fresh( true );
$s1 = account( 's1', 's1@example.org', array( 'subscriber' ) );
$s2 = account( 's2', 's2@example.org', array( 'subscriber' ) );
$m1 = account( 'm1', 'm1@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 's1@example.org', 'enrolled', array( 'user_id' => $s1 ) );
enroll( KEY_TWO, 's2@example.org', 'enrolled', array( 'user_id' => $s2 ) );
mentor_record( $m1, 'active' );
ck( 'the limit counts students and mentors together', WPCPM_People_Accounts::heal( 2 ), array( 'students' => 2, 'mentors' => 0, 'busy' => 0 ) );
$own   = 'wpcpm_people_account_' . substr( hash( 'sha256', 'm1@example.org' ), 0, 32 );
$token = WPCPM_Lock::take( $own, 30 );
ck( 'a mentor whose lock is held is counted busy and left', array( WPCPM_People_Accounts::heal(), $GLOBALS['users'][ $m1 ]['roles'] ), array( array( 'students' => 0, 'mentors' => 0, 'busy' => 1 ), array( 'subscriber' ) ) );
WPCPM_Lock::release( $own, $token );

// A move between two current states gives back a role taken by hand.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$student = record( KEY_ONE )['user_id'];
$GLOBALS['users'][ $student ]['roles'] = array( 'subscriber' );
WPCPM_Enrollment_States::move( KEY_ONE, 'paused', array( 'ground' => 'system' ) );
ck( 'Enrolled to Paused, heard, of an account whose role was taken by hand: given back', $GLOBALS['users'][ $student ]['roles'], array( 'subscriber', 'wpcpm_student' ) );

echo "\n=== A mentor made inactive gives up the Mentor role, and gets it back ===\n";

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
mentor_record( $mentor );
$GLOBALS['dispatch'] = false;
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
$GLOBALS['dispatch'] = true;
ck( 'a mentor record made inactive, under revoke: the Mentor role taken', WPCPM_People_Accounts::follow_mentor( MKEY ), array( 'account' => $mentor, 'made' => false, 'adopted' => false, 'role' => 'taken' ) );
ck( 'Subscriber left, the account kept with its address', array( $GLOBALS['users'][ $mentor ]['roles'], $GLOBALS['users'][ $mentor ]['email'], count( $GLOBALS['users'] ) ), array( array( 'subscriber' ), 'padure@example.org', 1 ) );
$GLOBALS['dispatch'] = false;
WPCPM_Mentor_Records::set_state( MKEY, 'active' );
$GLOBALS['dispatch'] = true;
ck( 'made active: given back', array( WPCPM_People_Accounts::follow_mentor( MKEY ), $GLOBALS['users'][ $mentor ]['roles'] ), array( array( 'account' => $mentor, 'made' => false, 'adopted' => false, 'role' => 'given' ), array( 'subscriber', 'wpcpm_mentor' ) ) );

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor', 'wpcpm_student' ) );
mentor_record( $mentor, 'active', true );
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
ck( 'heard from the store: only the Mentor role goes, no Subscriber added beside another role', $GLOBALS['users'][ $mentor ]['roles'], array( 'wpcpm_student' ) );
WPCPM_Mentor_Records::set_state( MKEY, 'active' );
ck( 'and made active, heard, it is given back', $GLOBALS['users'][ $mentor ]['roles'], array( 'wpcpm_student', 'wpcpm_mentor' ) );

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'subscriber' ) );
mentor_record( $mentor, 'active', true );
ck( 'a record made active gives its account the Mentor role', $GLOBALS['users'][ $mentor ]['roles'], array( 'subscriber', 'wpcpm_mentor' ) );

fresh( true );
$GLOBALS['on_inactive'] = 'keep';
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
mentor_record( $mentor, 'active', true );
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
ck( 'with on_inactive at keep, nothing is taken', array( WPCPM_People_Accounts::follow_mentor( MKEY ), $GLOBALS['users'][ $mentor ]['roles'] ), array( array( 'account' => $mentor, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'wpcpm_mentor' ) ) );

fresh( true );
$admin = account( 'admin-mentor', 'padure@example.org', array( 'administrator', 'wpcpm_mentor' ) );
mentor_record( $admin, 'active', true );
WPCPM_Mentor_Records::set_state( MKEY, 'inactive' );
ck( 'an Administrator\'s account holding a record made inactive: no role changed', array( WPCPM_People_Accounts::follow_mentor( MKEY ), $GLOBALS['users'][ $admin ]['roles'] ), array( array( 'account' => $admin, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'administrator', 'wpcpm_mentor' ) ) );

fresh( true );
$admin = account( 'admin-only', 'padure@example.org', array( 'administrator' ) );
mentor_record( $admin, 'inactive', true );
WPCPM_Mentor_Records::set_state( MKEY, 'active' );
ck( 'an Administrator\'s account holding a record made active: no role changed', array( WPCPM_People_Accounts::follow_mentor( MKEY ), $GLOBALS['users'][ $admin ]['roles'] ), array( array( 'account' => $admin, 'made' => false, 'adopted' => false, 'role' => 'kept' ), array( 'administrator' ) ) );

fresh( true );
mentor_record( 0, 'inactive', true );
ck( 'a record with no author answers nothing', WPCPM_People_Accounts::follow_mentor( MKEY ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );
ck( 'nor a key no record holds', WPCPM_People_Accounts::follow_mentor( 'mntSITE0000000009' ), array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' ) );

fresh( true );
$mentor = account( 'padure', 'padure@example.org', array( 'wpcpm_mentor' ) );
mentor_record( $mentor, 'inactive' );
$GLOBALS['reads'] = array();
WPCPM_People_Accounts::on_mentor_rec_changed( MKEY, array( 'name' => array( 'from' => 'a', 'to' => 'b' ) ), 0 );
ck( 'a change that holds neither the state nor the making is not followed: one test of the mode, no role changed', array( $GLOBALS['reads'], $GLOBALS['users'][ $mentor ]['roles'] ), array( array( 'setting people_on_site' ), array( 'wpcpm_mentor' ) ) );
freeze();
ck( 'while the record is frozen follow_mentor() changes nothing', array( said( WPCPM_People_Accounts::follow_mentor( MKEY ) )[0], $GLOBALS['users'][ $mentor ]['roles'] ), array( 'wpcpm_people_frozen', array( 'wpcpm_mentor' ) ) );

echo "\n=== Against the store's one-current rule ===\n";

// A registration from its first step, at an address whose account holds a closed enrollment.
fresh( true );
$back = account( 'back-again', 'zdzblo@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'dropped_out', array( 'user_id' => $back, 'closed_from' => 'enrolled', 'reason' => 'No participation' ) );
$GLOBALS['dispatch'] = true;
$made                = WPCPM_Enrollments::insert( array( 'key' => KEY_TWO, 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => '', 'track' => 'developer', 'state' => 'registered', 'user_id' => 0 ), 0, 'system', 'registration' );
ck( 'a registration at an address whose account holds a closed enrollment is taken, held by its address, no account touched', array( is_int( $made ), record( KEY_TWO )['user_id'], $GLOBALS['users'][ $back ]['roles'] ), array( true, 0, array( 'subscriber' ) ) );
WPCPM_Enrollment_States::move( KEY_TWO, 'enrolled', array( 'ground' => 'manager', 'actor' => 1 ) );
ck( 'enrolled by an Administrator: that account is given the record and the role, nothing booked, no lock left', array( record( KEY_TWO )['user_id'], $GLOBALS['users'][ $back ]['roles'], count( $GLOBALS['users'] ), $GLOBALS['cron'], locks_held() ), array( $back, array( 'subscriber', 'wpcpm_student' ), 1, array(), array() ) );

// A registration at an address whose account holds a current enrollment at another school.
fresh( true );
$busy = account( 'busy-student', 'zdzblo@example.org', array( 'wpcpm_student' ) );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $busy ) );
$GLOBALS['events'] = array();
$made              = WPCPM_Enrollments::insert( array( 'key' => KEY_TWO, 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'username' => '', 'track' => 'developer', 'state' => 'registered', 'user_id' => 0 ), 0, 'system', 'registration' );
ck( 'a registration at an address whose account holds a current enrollment is refused by the store, in its words', said( $made ), array( 'wpcpm_enr_current', 'This student already has a current enrollment. Close it first, or change its track.' ) );
ck( 'and this class is not reached: no made action, the account as it was', array( in_array( 'action wpcpm_enrollment_made', $GLOBALS['events'], true ), $GLOBALS['users'][ $busy ]['roles'], $GLOBALS['cron'] ), array( false, array( 'wpcpm_student' ), array() ) );

// A registration whose address is corrected, before the decision, to another account's own.
fresh( true );
$owner_b = account( 'owner-b', 'padure@example.org', array( 'subscriber' ) );
enroll( KEY_ONE, 'zdzbol@example.org', 'registered' );
ck( 'the address corrected to another account\'s own, which holds nothing current: taken', array_keys( (array) WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'padure@example.org' ), 1, 'manager' ) ), array( 'email' ) );
WPCPM_Enrollment_States::move( KEY_ONE, 'enrolled', array( 'ground' => 'manager', 'actor' => 1 ) );
ck( 'enrolled: that account is given the record and the role; no account made', array( record( KEY_ONE )['user_id'], $GLOBALS['users'][ $owner_b ]['roles'], count( $GLOBALS['users'] ) ), array( $owner_b, array( 'subscriber', 'wpcpm_student' ), 1 ) );

fresh( true );
$owner_c = account( 'owner-c', 'padure@example.org', array( 'wpcpm_student' ) );
enroll( KEY_TWO, 'padure@example.org', 'enrolled', array( 'user_id' => $owner_c ) );
enroll( KEY_ONE, 'zdzbol@example.org', 'registered' );
ck( 'corrected to the own address of an account that holds a current enrollment: the store refuses the change, nothing followed', array( said( WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'padure@example.org' ), 1, 'manager' ) )[0], record( KEY_ONE )['email'], count( $GLOBALS['users'] ) ), array( 'wpcpm_enr_current', 'zdzbol@example.org', 1 ) );

// The address corrected after the give, to another account's own: the record stays its account's.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$given   = record( KEY_ONE )['user_id'];
$owner_d = account( 'owner-d', 'padure@example.org', array( 'subscriber' ) );
WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'email' => 'padure@example.org' ), 1, 'manager' );
ck( 'the address corrected after the give, to another account\'s own: the record and the role stay with its account, the other untouched', array( record( KEY_ONE )['user_id'], $GLOBALS['users'][ $given ]['roles'], $GLOBALS['users'][ $owner_d ]['roles'] ), array( $given, array( 'wpcpm_student' ), array( 'subscriber' ) ) );

// A school's list holding one address twice.
fresh( true );
$first  = enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
$second = enroll( KEY_TWO, 'zdzblo@example.org', 'enrolled', array( 'track' => 'developer' ), true );
$third  = enroll( KEY_THREE, 'padure@example.org', 'enrolled', array(), true );
ck( 'a school\'s list with one address twice: the first and the other row made and given, the second refused by the store', array( is_int( $first ), said( $second )[0] ?? null, is_int( $third ), count( $GLOBALS['users'] ), count( $GLOBALS['invites'] ) ), array( true, 'wpcpm_enr_current', true, 2, 2 ) );

// The pass, and the daily run's follow, over a person the fill left with two current enrollments.
fresh( true );
$twice = account( 'twice', 'zdzblo@example.org', array( 'subscriber' ) );
filled( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'user_id' => $twice ) );
filled( KEY_TWO, 'zdzblo@example.org' );
ck( 'the pass over a person filled with two current enrollments: the role given once', array( WPCPM_People_Accounts::heal(), $GLOBALS['users'][ $twice ]['roles'] ), array( array( 'students' => 1, 'mentors' => 0, 'busy' => 0 ), array( 'subscriber', 'wpcpm_student' ) ) );
ck( 'the daily run\'s follow of the second: refused by the store, nothing booked, the account as it is, no lock left', array( said( WPCPM_People_Accounts::follow( KEY_TWO ) )[0], $GLOBALS['cron'], $GLOBALS['users'][ $twice ]['roles'], record( KEY_TWO )['user_id'], locks_held() ), array( 'wpcpm_enr_current', array(), array( 'subscriber', 'wpcpm_student' ), 0, array() ) );

// Two requests: a give, while another request changes the person's enrollment at the moment the give takes the
// store's lock. Neither waits; neither holds what the other asks for.
fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org' );
$GLOBALS['wpdb']->take_hook = $GLOBALS['play_patch'] = static function ( $sql ) {
	if ( false === strpos( $sql, 'wpcpm_person_' ) ) {
		$GLOBALS['wpdb']->take_hook = $GLOBALS['play_patch'];
		return;
	}

	$GLOBALS['patched'] = WPCPM_Enrollments::patch( record( KEY_ONE )['post_id'], array( 'name' => 'Pădure Înaltă' ), 1, 'manager' );
};
$answer = WPCPM_People_Accounts::follow( KEY_ONE );
$GLOBALS['wpdb']->take_hook = null;
ck( 'a save of the enrollment in the moment the give takes the store\'s lock: both go through, nothing booked, no lock left', array( array_keys( (array) $GLOBALS['patched'] ), $answer['made'] ?? null, record( KEY_ONE )['user_id'] > 0, record( KEY_ONE )['name'], $GLOBALS['cron'], locks_held() ), array( array( 'name' ), true, true, 'Pădure Înaltă', array(), array() ) );

echo "\n=== The twin of the students sync's login rule ===\n";

$sync_rule = new ReflectionMethod( 'WPCPM_Students_Sync', 'unique_login' );
$twin      = new ReflectionMethod( 'WPCPM_People_Accounts', 'login_for' );

// Needed before PHP 8.1, and deprecated from 8.5, as bin/test-students-sync.php has it.
if ( PHP_VERSION_ID < 80100 ) {
	$sync_rule->setAccessible( true );
	$twin->setAccessible( true );
}

$logins = array();
$inputs = array(
	'a WordPress.org username'                 => array( 'padure-example', 'padure@example.org', array() ),
	'a username of spaces'                     => array( '   ', 'zdzblo@example.org', array() ),
	'no username, a plain address'             => array( '', 'zdzblo@example.org', array() ),
	'an address with capitals, a dot and a plus tag' => array( '', 'Ana.Maria+x@example.org', array() ),
	'an address in another script'            => array( '', '架空@example.org', array() ),
	'a local part that cleans to nothing'      => array( '', '+++@example.org', array() ),
	'a username taken twice'                   => array( 'padure-example', 'padure@example.org', array( 'padure-example', 'padure-example2' ) ),
);

foreach ( $inputs as $what => $input ) {
	fresh( true );

	foreach ( $input[2] as $taken ) {
		account( $taken, $taken . '@example.edu', array( 'subscriber' ) );
	}

	$theirs   = $sync_rule->invoke( null, array( 'username' => $input[0], 'email' => $input[1] ) );
	$ours     = $twin->invoke( null, $input[0], $input[1] );
	$logins[] = $theirs;
	ck( 'the twin gives the students sync\'s login for ' . $what . ' (' . $theirs . ')', $ours, $theirs );
}

ck( 'and the seven logins are the ones the rule should give', $logins, array( 'padure-example', 'student', 'zdzblo', 'ana.mariax', 'student', 'student', 'padure-example3' ) );

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array( 'username' => '   ' ) );
$theirs = $sync_rule->invoke( null, array( 'username' => '   ', 'email' => 'zdzblo@example.org' ) );
WPCPM_People_Accounts::follow( KEY_ONE );
ck( 'an enrollment whose username is spaces gets the login the students sync gives it', array_values( $GLOBALS['made_users'] )[0]['user_login'], $theirs );

echo "\n=== Nothing personal in a row, a lock or an answer ===\n";

fresh( true );
enroll( KEY_ONE, 'zdzblo@example.org', 'enrolled', array(), true );
/**
 * The pass over accounts with a wrong role, the request keeping its copies: three students and one mentor, or with
 * `$mentors_only` two mentors and no student.
 *
 * @param string $when         `never`, or `behind`: the freeze written into the table as the first account's lock is
 *                             taken.
 * @param bool   $fail         Whether the read of the freeze's row fails.
 * @param bool   $mentors_only Whether the accounts are two mentors alone.
 * @return array{done: array, roles: array, reads: int}
 */
function heal_with_freeze( $when, $fail = false, $mentors_only = false ) {
	fresh( true );
	$ids = array();
	foreach ( $mentors_only ? array() : array( 'h1', 'h2', 'h3' ) as $i => $who ) {
		$ids[] = account( $who, $who . '@example.org', array( 'subscriber' ) );
		enroll( sprintf( 'enrHEAL%010d', $i + 1 ), $who . '@example.org', 'enrolled', array( 'user_id' => end( $ids ) ) );
	}
	$GLOBALS['dispatch'] = false;
	foreach ( $mentors_only ? array( 'hm', 'hn' ) : array( 'hm' ) as $i => $who ) {
		$ids[] = account( $who, $who . '@example.org', array( 'subscriber' ) );
		WPCPM_Mentor_Records::insert( array( 'key' => sprintf( 'mntHEAL%010d', $i + 1 ), 'state' => 'active', 'name' => 'Mentor Heal', 'email' => $who . '@example.org', 'user_id' => end( $ids ) ), 0, 'system', 'activation' );
	}
	$GLOBALS['dispatch'] = true;

	$GLOBALS['copies']           = array();
	$GLOBALS['request_copies']   = true;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['wpdb_fail_read']   = $fail ? 'wpcpm_people_freeze' : null;
	WPCPM_People_Freeze::holds();
	$GLOBALS['wpdb']->take_hook = 'behind' === $when ? static function () { freeze(); } : null;
	$done                       = WPCPM_People_Accounts::heal();
	$GLOBALS['wpdb']->take_hook = null;
	$GLOBALS['request_copies']  = false;
	$GLOBALS['wpdb_fail_read']  = null;
	$roles                      = array();
	foreach ( $ids as $id ) {
		$roles[] = $GLOBALS['users'][ $id ]['roles'];
	}
	$reads = count( array_keys( $GLOBALS['wpdb']->statements, "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'", true ) );
	unset( $GLOBALS['wp_options'][ WPCPM_People_Freeze::OPT ] );
	freeze_new_request();

	return array( 'done' => $done, 'roles' => $roles, 'reads' => $reads );
}

$student = array( 'subscriber', 'wpcpm_student' );
$mentor  = array( 'subscriber', 'wpcpm_mentor' );
$wrong   = array( 'subscriber' );
ck(
	'never frozen, a request keeping its copies: three students and the mentor put right, the freeze\'s row read once an account',
	heal_with_freeze( 'never' ),
	array( 'done' => array( 'students' => 3, 'mentors' => 1, 'busy' => 0 ), 'roles' => array( $student, $student, $student, $mentor ), 'reads' => 4 )
);
ck(
	'the freeze begun behind the request\'s back as the first account is put right: that one is, the others are not, and the pass answers what it changed',
	heal_with_freeze( 'behind' ),
	array( 'done' => array( 'students' => 1, 'mentors' => 0, 'busy' => 0 ), 'roles' => array( $student, $wrong, $wrong, $wrong ), 'reads' => 2 )
);
ck(
	'two mentors, the freeze begun behind the request\'s back as the first is put right: that one is, the second is not',
	heal_with_freeze( 'behind', false, true ),
	array( 'done' => array( 'students' => 0, 'mentors' => 1, 'busy' => 0 ), 'roles' => array( $mentor, $wrong ), 'reads' => 2 )
);
ck(
	'the read of the freeze\'s row failing: nobody changed, zeros',
	heal_with_freeze( 'never', true ),
	array( 'done' => array( 'students' => 0, 'mentors' => 0, 'busy' => 0 ), 'roles' => array( $wrong, $wrong, $wrong, $wrong ), 'reads' => 1 )
);
fresh( true );

enroll( KEY_TWO, 'padure@example.org' );
account( 'held-account', 'padure@example.org', array( 'wpcpm_mentor' ), array( 'wpcpm_mentor_record_id' => 'mntSITE0000000001' ) );
$fenced = WPCPM_People_Accounts::follow( KEY_TWO );
$all    = serialize( array( rows( KEY_ONE ), rows( KEY_TWO ), $GLOBALS['wpdb']->statements, said( $fenced ) ) );
ck( 'no address, local part or name in the rows, the lock statements or the answer', array( false !== strpos( $all, 'zdzblo' ), false !== strpos( $all, 'padure' ), false !== strpos( $all, 'Źdźbło' ) ), array( false, false, false ) );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASSED' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
