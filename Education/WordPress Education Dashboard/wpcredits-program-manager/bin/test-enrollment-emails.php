<?php

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_types']    = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['hooks']         = array();
$GLOBALS['calls']         = array();
$GLOBALS['queries']       = array();
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['actions']       = array();
$GLOBALS['fired']         = array();
$GLOBALS['opts']          = array();
$GLOBALS['events']        = array();

$GLOBALS['request_copies'] = false;
$GLOBALS['pcopies']        = array();
$GLOBALS['mcopies']        = array();

$GLOBALS['qcopies']        = array();
$GLOBALS['post_loads']     = array();
$GLOBALS['meta_loads']     = array();
$GLOBALS['cache_deletes']  = array();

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
	public $ID          = 0;
	public $post_type   = 'post';
	public $post_status = 'draft';
	public $post_title  = '';
	public $post_name   = '';
	public $post_author = '0';
	public $post_content = '';
}

function wpcpm_test_call( $name, $args ) {
	$GLOBALS['calls'][] = array( $name, $args );
}

function wpcpm_test_calls( $name ) {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) use ( $name ) {
				return $call[0] === $name;
			}
		)
	);
}

function wpcpm_test_writes() {
	return array(
		'wp_insert_post'   => wpcpm_test_calls( 'wp_insert_post' ),
		'wp_update_post'   => wpcpm_test_calls( 'wp_update_post' ),
		'update_post_meta' => wpcpm_test_calls( 'update_post_meta' ),
		'add_post_meta'    => wpcpm_test_calls( 'add_post_meta' ),
		'delete_post_meta' => wpcpm_test_calls( 'delete_post_meta' ),
	);
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	if ( 'the program' === $text ) {
		$GLOBALS['said_in'][] = end( $GLOBALS['locales'] );
	}
	return $text;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $args );
}

function do_action( $hook, ...$args ) {
	wpcpm_test_call( 'do_action', array( $hook ) );
	$GLOBALS['actions'][] = array_merge( array( $hook ), $args );
	$GLOBALS['fired'][]   = $hook;
	$GLOBALS['events'][]  = 'action ' . $hook;
	$hooks = $GLOBALS['hooks'];
	usort( $hooks, static function ( $a, $b ) { return $a[2] <=> $b[2]; } );
	foreach ( $hooks as $row ) {
		if ( $row[0] === $hook ) { call_user_func_array( $row[1], array_slice( $args, 0, $row[3] ) ); }
	}
}

function register_post_type( $type, $args ) {
	$GLOBALS['post_types'][ $type ] = $args;
}

function register_post_status( $status, $args = array() ) {
	wpcpm_test_call( 'register_post_status', array( $status ) );
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

function update_meta_cache( $type, $ids ) { wpcpm_test_call( 'update_meta_cache', array( $type, $ids ) ); }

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

function wp_date( $format, $timestamp = null, $zone = null ) {
	$GLOBALS['date_calls'][] = array( $format, $timestamp, $zone ? $zone->getName() : '' );
	// A date of digits alone, like the one in a history row's title, is the same in every language.
	if ( 1 === preg_match( '/[DlFM]/', $format ) ) {
		$GLOBALS['said_in'][] = end( $GLOBALS['locales'] );
	}
	return ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( $zone ?: new DateTimeZone( 'UTC' ) )->format( $format );
}

function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	$id = (int) ( is_object( $post ) ? $post->ID : $post );
	return isset( $GLOBALS['audit_clock'][ $id ] ) ? $GLOBALS['audit_clock'][ $id ] : 1764000000 + $id;
}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	wpcpm_test_call( '_prime_post_caches', array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache ) );

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		foreach ( (array) $ids as $id ) {
			wpcpm_test_copy_post( $id );

			if ( $update_meta_cache ) {
				wpcpm_test_copy_meta( $id );
			}
		}
	}
}

function wpcpm_test_copy_post( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['pcopies'] ) ) {
		$GLOBALS['post_loads'][]         = (int) $id;
		$GLOBALS['pcopies'][ (int) $id ] = isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
	}
}

function wpcpm_test_copy_meta( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['mcopies'] ) ) {
		$GLOBALS['meta_loads'][]         = (int) $id;
		$GLOBALS['mcopies'][ (int) $id ] = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}
}

function wpcpm_test_table_meta( $id, $key ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
}

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deletes'][] = array( $key, $group );

	if ( 'posts' === $group ) {
		unset( $GLOBALS['pcopies'][ (int) $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['mcopies'][ (int) $key ] );
	}

	return true;
}

function wpcpm_test_new_request( $copies ) {
	$GLOBALS['request_copies'] = (bool) $copies;
	$GLOBALS['pcopies']        = array();
	$GLOBALS['mcopies']        = array();
	$GLOBALS['qcopies']        = array();
	$GLOBALS['post_loads']     = array();
	$GLOBALS['meta_loads']     = array();
	$GLOBALS['cache_deletes']  = array();
	$GLOBALS['actions']        = array();
}

function wpcpm_test_other_request( callable $work ) {
	$mine = array();

	foreach ( array( 'pcopies', 'mcopies', 'qcopies', 'post_loads', 'meta_loads', 'cache_deletes', 'actions' ) as $kept ) {
		$mine[ $kept ]     = $GLOBALS[ $kept ];
		$GLOBALS[ $kept ] = array();
	}

	try {
		return $work();
	} finally {
		foreach ( $mine as $kept => $value ) {
			$GLOBALS[ $kept ] = $value;
		}
	}
}

function wpcpm_test_primed() {
	$primed = array();

	foreach ( $GLOBALS['calls'] as $call ) {
		if ( '_prime_post_caches' === $call[0] ) {
			$primed[] = $call[1];
		}
	}

	return $primed;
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
	wpcpm_test_call( 'wp_insert_post', $postarr );

	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';

		if ( isset( $GLOBALS['on_audit_insert'] ) && is_callable( $GLOBALS['on_audit_insert'] ) ) {
			$hook                       = $GLOBALS['on_audit_insert'];
			$GLOBALS['on_audit_insert'] = null;
			$hook();
		}
	}

	if ( ! empty( $GLOBALS['insert_fails'] ) || ( isset( $GLOBALS['insert_fails_type'] ) && $GLOBALS['insert_fails_type'] === ( $postarr['post_type'] ?? '' ) ) ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}

	$post->ID          = $id;
	$post->post_author = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';

	$GLOBALS['posts'][ $id ] = $post;
	$GLOBALS['qcopies']      = array();

	return $id;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', $postarr );

	if ( ! empty( $GLOBALS['update_fails'] ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}
	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	foreach ( array( 'post_title', 'post_status', 'post_name' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	unset( $GLOBALS['pcopies'][ $id ], $GLOBALS['mcopies'][ $id ] );
	$GLOBALS['qcopies'] = array();

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_post( $id );

		return null === $GLOBALS['pcopies'][ (int) $id ] ? null : clone $GLOBALS['pcopies'][ (int) $id ];
	}

	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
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
	$GLOBALS['reads'][] = array( $id, $key );
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		wpcpm_test_copy_meta( $id );
		$rows = isset( $GLOBALS['mcopies'][ (int) $id ][ $key ] ) ? $GLOBALS['mcopies'][ (int) $id ][ $key ] : array();
	} else {
		$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	}

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

function update_post_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_post_meta', array( $id, $key ) );

	if ( ( $GLOBALS['dies_at_key'] ?? '' ) === $key ) {
		$GLOBALS['dies_at_key'] = '';
		throw new RuntimeException( 'The request was cut short.' );
	}

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		unset( $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function wpcpm_test_refused( $function, $key ) {
	if ( ! isset( $GLOBALS['refuse_call'] ) || ! is_array( $GLOBALS['refuse_call'] ) || $function !== $GLOBALS['refuse_call'][0] || $key !== $GLOBALS['refuse_call'][1] ) {
		return false;
	}

	if ( --$GLOBALS['refuse_call'][2] > 0 ) {
		return false;
	}

	$GLOBALS['refuse_call'] = null;

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key, $unique ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'add_post_meta', $key ) ) {
		return false;
	}

	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );

	if ( ( $GLOBALS['meta_fails_key'] ?? '' ) === $key || wpcpm_test_refused( 'delete_post_meta', $key ) ) {
		return false;
	}

	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( '' === $value || null === $value ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcopies'][ (int) $id ] );
		$GLOBALS['qcopies'] = array();
		return array() !== $rows;
	}

	$kept = array_values( array_filter( $rows, static function ( $row ) use ( $value ) { return serialize( $row ) !== serialize( wpcpm_test_as_meta( wp_unslash( $value ) ) ); } ) );

	if ( count( $kept ) === count( $rows ) ) {
		return false;
	}

	if ( array() === $kept ) {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	} else {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = $kept;
	}

	unset( $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();

	return true;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ], $GLOBALS['pcopies'][ (int) $id ], $GLOBALS['mcopies'][ (int) $id ] );
	$GLOBALS['qcopies'] = array();
	return true;
}

// The options' own cache: every option is read from the table here.
function wp_cache_get( $key, $group = '', $force = false ) {
	return false;
}

function wp_trash_post( $id ) {
	wpcpm_test_call( 'wp_trash_post', array( $id ) );
	return false;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_call( 'update_option', array( $name ) );
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );
	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $message, 'headers' => $headers, 'context' => WPCPM_Mail::take_context() );
	$GLOBALS['events'][] = 'mail';
	if ( is_callable( $GLOBALS['mail_hook'] ?? null ) ) {
		$hook = $GLOBALS['mail_hook'];
		$GLOBALS['mail_hook'] = null;
		$hook();
	}
	return ! in_array( $to, $GLOBALS['refuse_addresses'] ?? array(), true ) && $GLOBALS['accept_mail'];
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'http_request_failed', 'no network in a suite' );
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	$copy_key = serialize( $args );
	$copied   = ! empty( $GLOBALS['request_copies'] ) && 'ids' === ( $args['fields'] ?? '' ) && ( ! array_key_exists( 'cache_results', $args ) || false !== $args['cache_results'] );

	if ( $copied && array_key_exists( $copy_key, $GLOBALS['qcopies'] ) ) {
		return $GLOBALS['qcopies'][ $copy_key ];
	}

	$out = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		$statuses = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';

		if ( 'any' === $statuses ) {
			if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'wpcpm_removed' ), true ) ) {
				continue;
			}
		} elseif ( ! in_array( $post->post_status, array_intersect( (array) $statuses, wpcpm_test_registered_statuses() ), true ) ) {

			continue;
		}

		if ( isset( $args['title'] ) && 0 !== strcasecmp( (string) $post->post_title, (string) $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		$clauses_hold = true;

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}

			$found = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $clause['key'] ) as $have ) {
				if ( isset( $clause['compare'] ) && 'EXISTS' === $clause['compare'] ) {
					$found = true;
				} elseif ( 'IN' === ( $clause['compare'] ?? '' ) ? in_array( $have, (array) $clause['value'], true ) : ( is_scalar( $have ) && wpcpm_test_loose( $have ) === wpcpm_test_loose( $clause['value'] ?? '' ) ) ) {
					$found = true;
				}
			}

			$clauses_hold = $clauses_hold && $found;
		}

		if ( ! $clauses_hold ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$want  = (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' );
			$match = false;

			foreach ( wpcpm_test_table_meta( $post->ID, $args['meta_key'] ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && wpcpm_test_loose( $have ) === wpcpm_test_loose( $want ) ) {
					$match = true;
				}
			}

			if ( ! $match ) {
				continue;
			}
		}

		$out[] = $post;
	}

	$newest_first = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && 'DESC' === ( $args['orderby']['date'] ?? '' );

	usort(
		$out,
		static function ( $a, $b ) use ( $newest_first ) {
			return $newest_first ? $b->ID - $a->ID : $a->ID - $b->ID;
		}
	);

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	if ( 'ids' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ) {
		$out = array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	if ( $copied ) {
		$GLOBALS['qcopies'][ $copy_key ] = $out;
	}

	return $out;
}

function wpcpm_test_loose( $value ) {
	$folded = strtr( (string) $value, array( 'á' => 'a', 'Á' => 'A', 'é' => 'e', 'É' => 'E', 'ó' => 'o', 'Ó' => 'O', 'ą' => 'a', 'ę' => 'e', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z' ) );

	return rtrim( strtolower( $folded ), ' ' );
}

$GLOBALS['users'] = array();

function wpcpm_test_user( $id, $email ) {
	$GLOBALS['users'][ $id ] = (object) array(
		'ID'         => $id,
		'user_email' => $email,
		'user_login' => 'account' . $id,
	);
}

function get_userdata( $id ) {
	return is_numeric( $id ) && isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && wpcpm_test_loose( $user->user_email ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}

		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}
	}

	return false;
}

class WPCPM_Airtable {
	public static $asked = array();

	public function __construct( ...$args ) {
		self::$asked[] = '__construct';
	}

	public function __call( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}

	public static function __callStatic( $name, $args ) {
		self::$asked[] = $name;
		return new WP_Error( 'wpcpm_airtable_refused', 'Every request fails in this suite.' );
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

class WPCPM_Test_Take_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;
	public $postmeta = 'wp_postmeta';

	/** @var array[] Each read of post meta the lists made: the keys asked and the post IDs. */
	public $meta_selects = array();

	/**
	 * The one read of post meta the lists make: the named keys of the named posts, a row for each value, in the order the
	 * table holds them; an array value comes back serialized, as the column holds it.
	 */
	public function get_results( $sql, $output = 'OBJECT' ) {
		if ( 1 !== preg_match( "/^SELECT post_id, meta_key, meta_value FROM wp_postmeta WHERE meta_key IN \\(((?:'[^']*'(?:, )?)+)\\) AND post_id IN \\((\\d+(?:, \\d+)*)\\) ORDER BY meta_id$/", (string) $sql, $m ) ) {
			$this->unmodeled[] = (string) $sql;
			return null;
		}

		$keys = array_map( static function ( $key ) { return trim( $key, "'" ); }, explode( ', ', $m[1] ) );
		$ids  = array_map( 'intval', explode( ', ', $m[2] ) );
		$rows = array();

		$this->meta_selects[] = array( 'keys' => $keys, 'ids' => $ids );

		foreach ( $ids as $id ) {
			foreach ( $keys as $key ) {
				foreach ( isset( $GLOBALS['pmeta'][ $id ][ $key ] ) ? $GLOBALS['pmeta'][ $id ][ $key ] : array() as $value ) {
					$rows[] = array( 'post_id' => (string) $id, 'meta_key' => $key, 'meta_value' => is_array( $value ) ? serialize( $value ) : (string) $value );
				}
			}
		}

		return $rows;
	}

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook();
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Take_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';

/** Enrollment mail behavior over in-memory WordPress stand-ins from bin/test-enrollments.php. */
class WP_User {
	public $ID, $display_name, $user_email, $user_login, $roles;
	public function __construct( $id, $name, $email ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
		$this->user_login = 'student-a'; $this->roles = array( 'wpcpm_student' );
	}
	public function exists() { return $this->ID > 0; }
}
function get_option( $key, $default = false ) { return $GLOBALS['opts'][ $key ] ?? $default; }
function get_user_locale( $id ) { $GLOBALS['locale_users'][] = $id; return 'ro_RO'; }
function get_locale() { return 'en_US'; }
function determine_locale() { return 'en_US'; }
function switch_to_locale( $locale ) { $GLOBALS['locales'][] = $locale; return true; }
function restore_previous_locale() { $GLOBALS['locales'][] = 'restored'; return true; }
function get_current_user_id() { return 0; }
function get_user_meta( $id, $key, $single = false ) { return ''; }
function user_can( $user, $cap ) { return WPCPM_Roles::CAP_MANAGE === $cap && in_array( is_object( $user ) ? (int) $user->ID : (int) $user, $GLOBALS['administrators'] ?? array(), true ); }
function apply_filters( $hook, $value, ...$args ) { return $value; }
function add_filter( ...$args ) {}
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function home_url( $path = '' ) { return 'https://example.org' . $path; }
function get_bloginfo( $key = '' ) { return 'School A'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function is_email( $value ) { return filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : false; }
function _n( $one, $many, $number, $domain = '' ) { return 1 === (int) $number ? $one : $many; }
function wp_login_url() { return home_url( '/wp-login.php' ); }
function wp_lostpassword_url() { return wp_login_url(); }
function admin_url( $path = '' ) { return home_url( '/wp-admin/' . $path ); }
function add_query_arg( ...$args ) {
	$pairs = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url = is_array( $args[0] ) ? $args[1] : $args[2];
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $pairs );
}
function number_format_i18n( $number ) { return number_format( $number ); }
require_once __DIR__ . '/stubs/specialchars.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) { class WPCPM_Mentors_Sync { public static function fields() { return array( 'student_requested_track' => 'Requested track', 'student_import_key' => 'Import key' ); } public static function is_record_id( $value ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $value ); } } }
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
class WPCPM_Settings {
	public static $on = false;
	public static $contact = '';
	public static function get_value( $key, $default = null ) {
		if ( 'people_on_site' === $key ) { return self::$on; }
		if ( 'mail_contact' === $key ) { return self::$contact; }
		return $default;
	}
}
if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
	class WPCPM_People_Switch {
		public static $registrations = array();
		public static function steps() { return array( 2 => array( 'facts' => array( 'registrations' => self::$registrations ) ) ); }
	}
}
if ( ! class_exists( 'WPCPM_Tracks' ) ) {
	class WPCPM_Tracks {
		public static function live() {
			return array( 'In Track A' => array( 'key' => 'track-a', 'label' => 'Track A as compiled' ), 'Pădure Înaltă' => array( 'key' => 'track-b', 'label' => 'Pădure Înaltă' ) );
		}
	}
}
if ( ! class_exists( 'WPCPM_Program' ) ) {
	class WPCPM_Program {
		public static $labels = array( 'In Track A' => 'Track A', 'Pădure Înaltă' => 'Pădure Înaltă' );
		public static function labels() { return self::$labels; }
		public static function course_url( $status ) { return 'https://learn.wordpress.org/course/example/'; }
	}
}
class WPCPM_Students_Dashboard {
	public static function page_url() { return home_url( '/student-report-card/' ); }
}
/** Each track's course invitation link, by the track's status; the real class is held by bin/test-track-invites.php. */
class WPCPM_Track_Invites {
	public static $links = array();
	public static function for_status( $status ) { return self::$links[ $status ] ?? ''; }
}

$total = 0;
$fails = 0;
$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php';
if ( file_exists( $class_file ) ) {
	require_once $class_file;
	WPCPM_Enrollment_Emails::init();
}
// The number of these emails Overview says is kept, and hears of each stamp from the store.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-emails-codes-card.php';
WPCPM_Emails_Codes_Card::init();
WPCPM_Enrollments::register_post_status();

function em_test( $name, callable $check ) {
	global $total, $fails;
	++$total;
	try {
		if ( ! class_exists( 'WPCPM_Enrollment_Emails' ) ) { throw new RuntimeException( 'The sender class is absent.' ); }
		em_reset();
		$answer = $check();
		if ( true !== $answer ) { throw new RuntimeException( var_export( $answer, true ) ); }
		echo "  ok   $name\n";
	} catch ( Throwable $error ) {
		++$fails;
		echo "  FAIL $name: " . $error->getMessage() . "\n";
	}
}
function em_reset() {
	foreach ( array( 'posts', 'pmeta', 'opts', 'calls', 'queries', 'reads', 'mails', 'date_calls', 'events', 'pcopies', 'mcopies', 'qcopies', 'locales', 'locale_users', 'users' ) as $key ) { $GLOBALS[ $key ] = array(); }
	$GLOBALS['request_copies'] = false;
	$GLOBALS['meta_fails_key'] = '';
	$GLOBALS['accept_mail'] = true;
	$GLOBALS['refuse_addresses'] = array();
	$GLOBALS['schools'] = array( 'recSCHOOLA0000001' => array( 'name' => ' School A ' ) );
	$GLOBALS['school_keys'] = array();
	$GLOBALS['member_calls'] = array();
	$GLOBALS['area_calls'] = array();
	$GLOBALS['area_accounts'] = array();
	$GLOBALS['manager_accounts'] = array();
	$GLOBALS['mail_hook'] = null;
	$GLOBALS['posts_next_id'] = 100;
	$GLOBALS['wpdb']->take_hook = null;
	$GLOBALS['wpdb']->meta_selects = array();
	$GLOBALS['audit_clock'] = array();
	$GLOBALS['users'][61] = new WP_User( 61, 'Pădure Înaltă', 'padure@example.org' );
	do_action( 'shutdown' );
	$GLOBALS['mails'] = array();
	$GLOBALS['opts']['date_format'] = 'F j, Y';
	WPCPM_Settings::$on = false;
	WPCPM_Settings::$contact = '';
	WPCPM_People_Switch::$registrations = array();
	WPCPM_Program::$labels = array( 'In Track A' => 'Track A', 'Pădure Înaltă' => 'Pădure Înaltă' );
	$mentor = WPCPM_Mentor_Records::insert( array( 'key' => 'mntSITE0000000001', 'user_id' => 0, 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'state' => 'active' ) );
	if ( is_wp_error( $mentor ) ) { throw new RuntimeException( $mentor->get_error_message() ); }
	WPCPM_Settings::$on = true;
}
function em_seed( array $over = array(), $fire = false ) {
	$fields = array_merge( array( 'key' => 'enrSITE0000000001', 'user_id' => 61, 'name' => 'Pădure Înaltă', 'email' => 'padure@example.org', 'track' => 'track-a', 'status' => 'In Track A', 'state' => 'enrolled', 'mentor' => 'mntSITE0000000001', 'mailed' => array() ), $over );
	$mode = WPCPM_Settings::$on;
	if ( ! $fire ) { WPCPM_Settings::$on = false; }
	$id = WPCPM_Enrollments::insert( $fields, 0, 'system', 'administrator' );
	WPCPM_Settings::$on = $mode;
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	return $id;
}
function em_made( $key = 'enrSITE0000000001', $state = 'enrolled', $source = 'administrator' ) { do_action( 'wpcpm_enrollment_made', $key, $state, 0, $source ); }
function em_changed( $from = '', $to = 'mntSITE0000000001', $key = 'enrSITE0000000001' ) { do_action( 'wpcpm_enrollment_changed', $key, array( 'mentor' => array( 'from' => $from, 'to' => $to ) ), 0 ); }
function em_mailed( $id ) { return WPCPM_Enrollments::get( $id )['mailed']; }
/** Set the time of every move from a closed state to a current one in the enrollment's history (the newest rows, as the moves wrote them). */
function em_reopen_time( $at ) {
	foreach ( WPCPM_Institution_Audit::entries_for_enrollment( 'enrSITE0000000001', 0 ) as $row ) {
		if ( ( $row['data']['to'] ?? '' ) === 'enrolled' || in_array( $row['data']['to'] ?? '', WPCPM_Enrollment_States::current_states(), true ) ) {
			if ( ! isset( $GLOBALS['audit_clock'][ $row['id'] ] ) ) { $GLOBALS['audit_clock'][ $row['id'] ] = $at; }
		}
	}
}
/** Write the time a stamp was made, for each leaving stamp held. */
function em_age_stamps( $id, $at ) {
	$stamps = em_mailed( $id );
	foreach ( array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn' ) as $key ) {
		if ( isset( $stamps[ $key ] ) ) { $stamps[ $key ]['at'] = $at; }
	}
	update_post_meta( $id, WPCPM_Enrollments::META_MAILED, $stamps );
}
/** A Reopen made by hand, with its row of history at a time, as a refused unstamp leaves it. */
/** The enrollment closed again by hand, with no move written. */
function em_hand_close( $id, $to, $reason ) {
	update_post_meta( $id, WPCPM_Enrollments::META_STATE, $to ); update_post_meta( $id, WPCPM_Enrollments::META_REASON, $reason ); update_post_meta( $id, WPCPM_Enrollments::META_CLOSED_FROM, 'enrolled' ); delete_post_meta( $id, WPCPM_Enrollments::META_CURRENT );
}
function em_hand_reopen( $id, $from, $to, $at ) {
	update_post_meta( $id, WPCPM_Enrollments::META_STATE, $to ); update_post_meta( $id, WPCPM_Enrollments::META_CURRENT, '1' ); delete_post_meta( $id, WPCPM_Enrollments::META_CLOSED_FROM );
	WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => 'enrSITE0000000001', 'subject' => 'enrSITE0000000001', 'actor' => 0, 'ground' => WPCPM_Institution_Audit::GROUND_SYSTEM, 'data' => array( 'from' => $from, 'to' => $to, 'reason' => '' ) ) );
	em_reopen_time( $at );
}
function em_stamp( $by = 'before', $owed = false ) { return array( 'at' => 1, 'by' => $by, 'id' => '', 'owed' => $owed ); }
function em_error( $answer, $code, $sentence ) { return is_wp_error( $answer ) && $code === $answer->get_error_code() && $sentence === $answer->get_error_message(); }
function em_reads_clear() { $GLOBALS['reads'] = array(); $GLOBALS['queries'] = array(); }
function em_frozen() { $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => 1, 'until' => 1798423200, 'by' => 0, 'moved' => 0 ); }
function em_recipients( array $to, array $school = array(), $mentor = '' ) { return array( 'to' => $to, 'cc' => array_merge( $school, '' === $mentor ? array() : array( $mentor ) ), 'school' => $school, 'mentor' => $mentor ); }
function em_private( $name, ...$args ) {
	$method = new ReflectionMethod( 'WPCPM_Enrollment_Emails', $name );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	return $method->invoke( null, ...$args );
}
function em_unsent_ids() { return array_map( static function ( $row ) { return $row['email']; }, WPCPM_Enrollment_Emails::unsent() ); }
function em_zero() { return array( 'stamped' => array_fill_keys( array( 'enrollment-welcome', 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered' ), 0 ), 'owed' => 0, 'failed' => array() ); }

em_test( 'listeners run at priority 20 with all action arguments', static function () {
	$found = array();
	foreach ( $GLOBALS['hooks'] as $hook ) {
		if ( is_array( $hook[1] ) && 'WPCPM_Enrollment_Emails' === $hook[1][0] ) { $found[ $hook[0] ] = array( $hook[2], $hook[3], is_callable( $hook[1] ) ); }
	}
	return array( 20, 4, true ) === ( $found['wpcpm_enrollment_made'] ?? null ) && array( 20, 4, true ) === ( $found['wpcpm_enrollment_moved'] ?? null ) && array( 20, 3, true ) === ( $found['wpcpm_enrollment_changed'] ?? null );
} );
em_test( 'off actions send nothing and read nothing', static function () {
	$id = em_seed(); WPCPM_Settings::$on = false; em_reads_clear();
	em_made(); do_action( 'wpcpm_enrollment_moved', 'enrSITE0000000001', 'registered', 'enrolled', 0 ); em_changed();
	$quiet = array() === $GLOBALS['mails'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
	return $quiet && array() === em_mailed( $id );
} );
em_test( 'off forced welcome returns false before reading', static function () {
	em_seed(); WPCPM_Settings::$on = false; em_reads_clear();
	return false === WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ) && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'] && array() === $GLOBALS['mails'];
} );
em_test( 'switch stamping refuses outside the freeze before reading', static function () {
	WPCPM_Settings::$on = false; em_reads_clear();
	return em_error( WPCPM_Enrollment_Emails::stamp_before(), 'wpcpm_emails_switch', 'Only the switch marks the emails sent before the move, inside the freeze.' ) && array() === $GLOBALS['reads'] && array() === $GLOBALS['queries'];
} );
em_test( 'made enrollment sends the real template and stamps exactly once', static function () {
	$id = em_seed( array(), true ); $stamp = em_mailed( $id ); $mail = $GLOBALS['mails'][0] ?? array();
	return 1 === count( $GLOBALS['mails'] ) && 'padure@example.org' === ( $mail['to'] ?? '' ) && 'Welcome to Track A - WordPress Credits Program' === ( $mail['subject'] ?? '' ) && false !== strpos( $mail['body'] ?? '', 'Hi Pădure,' ) && false !== strpos( $mail['body'] ?? '', 'Your mentor is Źdźbło Łąkowe. You can write to them at zdzblo@example.org.' ) && false !== strpos( $mail['body'] ?? '', 'https://learn.wordpress.org/course/example/' ) && false !== strpos( $mail['body'] ?? '', home_url( '/student-report-card/' ) ) && array( 'enrollment-welcome' ) === array_keys( $stamp ) && array( 'at', 'by', 'id', 'owed' ) === array_keys( $stamp['enrollment-welcome'] ) && is_int( $stamp['enrollment-welcome']['at'] ) && abs( time() - $stamp['enrollment-welcome']['at'] ) < 5 && 'site' === $stamp['enrollment-welcome']['by'] && 'enrollment-welcome-track-a' === $stamp['enrollment-welcome']['id'] && false === $stamp['enrollment-welcome']['owed'];
} );
// The outside review of the departments build: the guide says new students on a track get its course invitation link in their
// welcome email, and only the account's invitation carried it. The track's welcome reads the link of the enrollment's
// own track, so a student who already has an account, or who changed track, gets the link of the course they are on.
em_test( 'the welcome of a track with a course invitation link prints it under its own line', static function () {
	WPCPM_Track_Invites::$links = array( 'In Track A' => 'https://learn.wordpress.org/?invite=track-a', 'Pădure Înaltă' => 'https://learn.wordpress.org/?invite=track-b' );
	em_seed( array(), true ); $mail = $GLOBALS['mails'][0] ?? array();
	WPCPM_Track_Invites::$links = array();
	return 1 === count( $GLOBALS['mails'] ) && false !== strpos( $mail['body'] ?? '', "\n\nJoin your course on Learn WordPress:\nhttps://learn.wordpress.org/?invite=track-a\n\n" ) && false === strpos( $mail['body'] ?? '', 'invite=track-b' ) && false === strpos( $mail['subject'] ?? '', 'invite=' );
} );
em_test( 'the welcome of a track without one has neither the line nor the gap it would leave', static function () {
	WPCPM_Track_Invites::$links = array( 'Pădure Înaltă' => 'https://learn.wordpress.org/?invite=track-b' );
	em_seed( array(), true ); $mail = $GLOBALS['mails'][0] ?? array();
	WPCPM_Track_Invites::$links = array();
	return 1 === count( $GLOBALS['mails'] ) && false === strpos( $mail['body'] ?? '', 'Join your course' ) && false === strpos( $mail['body'] ?? '', 'invite=' ) && false === strpos( $mail['body'] ?? '', "\n\n\n" );
} );
em_test( 'the link is the welcome\'s own optional value, kept out of its subject', static function () {
	$about = WPCPM_Mail_Templates::get( 'enrollment-welcome-track-a' )['placeholders']['course_invite_link'] ?? array();
	return array( false, true ) === array( ! empty( $about['required'] ), ! empty( $about['body_only'] ) ) && in_array( 'course_invite_link', WPCPM_Mail_Templates::placeholders_in( WPCPM_Mail_Templates::get( 'enrollment-welcome-track-a' )['body'] ), true );
} );
em_test( 'repeated made action never sends another welcome', static function () {
	em_seed( array(), true ); em_made(); return 1 === count( $GLOBALS['mails'] );
} );
em_test( 'no mentor waits for the real mentor patch', static function () {
	$id = em_seed( array( 'mentor' => '' ), true );
	if ( array() !== $GLOBALS['mails'] || array() !== em_mailed( $id ) || false !== WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ) ) { return false; }
	$patched = WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000001' ), 0, 'system' );
	return ! is_wp_error( $patched ) && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'changing from one mentor to another does not trigger the mentor listener', static function () {
	$id = em_seed();
	$patched = WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000002' ), 0, 'system' );
	return ! is_wp_error( $patched ) && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'mentor and track changes and paused round trip never resend', static function () {
	$id = em_seed( array(), true );
	WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000002' ), 0, 'system' );
	WPCPM_Enrollments::patch( $id, array( 'track' => 'track-b', 'status' => 'Pădure Înaltă' ), 0, 'system' );
	$a = WPCPM_Enrollment_States::move( 'enrSITE0000000001', 'paused', array( 'ground' => 'system' ) );
	$b = WPCPM_Enrollment_States::move( 'enrSITE0000000001', 'enrolled', array( 'ground' => 'system' ) );
	return ! is_wp_error( $a ) && ! is_wp_error( $b ) && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'registered enrollment welcomes only when really moved to enrolled', static function () {
	em_seed( array( 'state' => 'registered' ), true );
	if ( array() !== $GLOBALS['mails'] ) { return false; }
	$moved = WPCPM_Enrollment_States::move( 'enrSITE0000000001', 'enrolled', array( 'ground' => 'system' ) );
	return ! is_wp_error( $moved ) && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'owed before stamp blocks automatic welcome but forced replaces it', static function () {
	$id = em_seed( array( 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000001' ), 0, 'system' );
	if ( array() !== $GLOBALS['mails'] ) { return false; }
	$sent = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true );
	$stamp = em_mailed( $id )['enrollment-welcome'] ?? array();
	return true === $sent && 'site' === ( $stamp['by'] ?? '' ) && false === ( $stamp['owed'] ?? null ) && 'enrollment-welcome-track-a' === ( $stamp['id'] ?? '' );
} );
em_test( 'forced welcome without mentor has no empty sentence or extra blank paragraph', static function () {
	$id = em_seed( array( 'mentor' => '' ) );
	$sent = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true );
	$body = $GLOBALS['mails'][0]['body'] ?? '';
	return true === $sent && false === strpos( $body, 'Your mentor is' ) && false === strpos( $body, 'You can write to them at' ) && false === strpos( $body, "\n\n\n" ) && 'site' === em_mailed( $id )['enrollment-welcome']['by'];
} );
em_test( 'forced welcome cannot replace site or settled before stamps', static function () {
	foreach ( array( 'site', 'before' ) as $by ) {
		em_reset(); em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( $by ) ) ) );
		if ( false !== WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ) || array() !== $GLOBALS['mails'] ) { return false; }
	}
	return true;
} );
em_test( 'refused mail leaves no stamp and the next change sends', static function () {
	$id = em_seed(); $GLOBALS['accept_mail'] = false;
	$answer = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	if ( ! em_error( $answer, 'wpcpm_mail_refused', 'The email could not be sent just now. Nothing was marked as sent.' ) || array() !== em_mailed( $id ) ) { return false; }
	$GLOBALS['accept_mail'] = true; em_changed();
	return 2 === count( $GLOBALS['mails'] ) && 'site' === em_mailed( $id )['enrollment-welcome']['by'];
} );
em_test( 'held person lock defers the listener once until shutdown', static function () {
	em_seed(); $lock = WPCPM_Enrollments::lock_name( 61, '' ); $token = WPCPM_Lock::take( $lock, 30 );
	em_made(); em_made(); $quiet = array() === $GLOBALS['mails']; WPCPM_Lock::release( $lock, $token );
	do_action( 'shutdown' ); do_action( 'shutdown' );
	return $quiet && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'second held shutdown refusal is not kept for another attempt', static function () {
	em_seed(); $lock = WPCPM_Enrollments::lock_name( 61, '' ); $token = WPCPM_Lock::take( $lock, 30 ); em_made();
	do_action( 'shutdown' ); WPCPM_Lock::release( $lock, $token ); do_action( 'shutdown' );
	return array() === $GLOBALS['mails'];
} );
em_test( 'person held by address uses the enrollment address and no account locale', static function () {
	em_seed( array( 'user_id' => 0, 'name' => 'الواحة الخضراء', 'email' => 'student-a@example.org' ) );
	$id = WPCPM_Enrollments::find_by_key( 'enrSITE0000000001' ); update_post_meta( $id, WPCPM_Enrollments::META_EMAIL, 'student-a@example.org' );
	return true === WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ) && 'student-a@example.org' === $GLOBALS['mails'][0]['to'] && array() === $GLOBALS['locale_users'];
} );
em_test( 'current account address and locale take precedence', static function () {
	em_seed(); $GLOBALS['users'][61]->user_email = 'padure.new@example.org'; WPCPM_Settings::$contact = 'contact@example.org';
	return true === WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ) && 'padure.new@example.org' === $GLOBALS['mails'][0]['to'] && array( 61 ) === $GLOBALS['locale_users'] && array( 'ro_RO', 'restored' ) === $GLOBALS['locales'] && in_array( 'Reply-To: contact@example.org', $GLOBALS['mails'][0]['headers'], true );
} );
em_test( 'missing address returns the exact refusal without a stamp', static function () {
	$id = em_seed( array( 'user_id' => 0, 'email' => '' ) );
	return em_error( WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ), 'wpcpm_mail_address', 'This student has no email address, so nothing was sent.' ) && array() === em_mailed( $id ) && array() === $GLOBALS['mails'];
} );
em_test( 'nonlive track returns the exact refusal without mail', static function () {
	$id = em_seed( array( 'track' => 'gone' ) );
	return em_error( WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ), 'wpcpm_mail_track', "This enrollment's track has no welcome email, so nothing was sent." ) && array() === em_mailed( $id ) && array() === $GLOBALS['mails'];
} );
em_test( 'freeze refusal uses the card line before any enrollment read', static function () {
	em_seed(); em_frozen(); em_reads_clear();
	return em_error( WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ), 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) && array() === $GLOBALS['mails'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
} );
em_test( 'freeze refusal runs before the site mode check', static function () {
	em_seed(); WPCPM_Settings::$on = false; em_frozen(); em_reads_clear();
	return em_error( WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ), 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) && array() === $GLOBALS['mails'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
} );
em_test( 'switch stamping requires site mode off even inside the freeze', static function () {
	em_frozen(); em_reads_clear();
	return em_error( WPCPM_Enrollment_Emails::stamp_before(), 'wpcpm_emails_switch', 'Only the switch marks the emails sent before the move, inside the freeze.' ) && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
} );
function em_switch_fixture() {
	$ids = array();
	$states = array( 'enrolled', 'enrolled', 'paused', 'graduated', 'dropped_out', 'registered', 'registered', 'enrolled', 'enrolled', 'pending', 'not_moving_forward', 'failed', 'spam' );
	foreach ( $states as $i => $state ) {
		$key = 'enrSITE' . str_pad( (string) ( $i + 1 ), 10, '0', STR_PAD_LEFT );
		$ids[] = em_seed( array( 'key' => $key, 'user_id' => 0, 'email' => 'student' . $i . '@example.org', 'state' => $state, 'mentor' => 0 === $i ? '' : 'mntSITE0000000001', 'mailed' => 8 === $i ? array( 'enrollment-welcome' => em_stamp( 'site' ) ) : array() ) );
	}
	$GLOBALS['posts'][ $ids[7] ]->post_status = 'wpcpm_removed';
	WPCPM_People_Switch::$registrations = array( 201 => ' ' . 'enrSITE0000000007' . ' ', 202 => 'already', 203 => 'waiting' );
	return $ids;
}
em_test( 'switch stamps exact state counts and preserves existing stamps and arrivals', static function () {
	$ids = em_switch_fixture(); WPCPM_Settings::$on = false; em_frozen();
	$before = count( $GLOBALS['posts'] ); $held = em_mailed( $ids[8] ); $result = WPCPM_Enrollment_Emails::stamp_before();
	$expected = em_zero(); $expected['stamped'] = array( 'enrollment-welcome' => 9, 'enrollment-not-moving-forward' => 5, 'enrollment-dropped-out' => 5, 'enrollment-withdrawn' => 5, 'enrollment-certificate' => 1, 'enrollment-registered' => 1 ); $expected['owed'] = 1;
	return $expected === $result && $held === em_mailed( $ids[8] ) && array() === em_mailed( $ids[6] ) && array() === em_mailed( $ids[7] ) && true === em_mailed( $ids[0] )['enrollment-welcome']['owed'] && false === em_mailed( $ids[1] )['enrollment-welcome']['owed'] && '' === em_mailed( $ids[3] )['enrollment-certificate']['id'] && 'before' === em_mailed( $ids[3] )['enrollment-certificate']['by'] && em_zero() === WPCPM_Enrollment_Emails::stamp_before() && $before === count( $GLOBALS['posts'] ) && array() === $GLOBALS['mails'];
} );
em_test( 'switch continues past held locks and counts only successful retries', static function () {
	$ids = em_switch_fixture(); WPCPM_Settings::$on = false; em_frozen();
	$lock = WPCPM_Enrollments::lock_name( 0, 'student0@example.org' ); $token = WPCPM_Lock::take( $lock, 30 );
	$first = WPCPM_Enrollment_Emails::stamp_before(); WPCPM_Lock::release( $lock, $token );
	$next = WPCPM_Enrollment_Emails::stamp_before(); $expected = em_zero(); $expected['stamped']['enrollment-welcome'] = 1; $expected['owed'] = 1;
	return array( 'enrSITE0000000001' ) === $first['failed'] && 8 === $first['stamped']['enrollment-welcome'] && 0 === $first['owed'] && $expected === $next && em_zero() === WPCPM_Enrollment_Emails::stamp_before();
} );
em_test( 'switch reports refused writes and retries without counting held stamps', static function () {
	em_seed( array( 'mentor' => '' ) ); WPCPM_Settings::$on = false; em_frozen(); $GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED;
	$first = WPCPM_Enrollment_Emails::stamp_before(); $GLOBALS['meta_fails_key'] = '';
	$expected = em_zero(); $expected['failed'] = array( 'enrSITE0000000001' );
	$next = em_zero(); $next['stamped']['enrollment-welcome'] = 1; $next['owed'] = 1;
	return $expected === $first && $next === WPCPM_Enrollment_Emails::stamp_before();
} );
em_test( 'giving a mentor after the switch never sends an old welcome', static function () {
	$id = em_seed( array( 'mentor' => '' ) ); WPCPM_Settings::$on = false; em_frozen(); WPCPM_Enrollment_Emails::stamp_before();
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] ); WPCPM_Settings::$on = true;
	WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000001' ), 0, 'system' );
	return array() === $GLOBALS['mails'] && true === em_mailed( $id )['enrollment-welcome']['owed'];
} );
em_test( 'welcome state reads all four shapes without storage', static function () {
	em_reads_clear(); $states = array();
	foreach ( array( array(), array( 'enrollment-welcome' => em_stamp( 'site' ) ), array( 'enrollment-welcome' => em_stamp( 'before' ) ), array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) as $mailed ) { $states[] = WPCPM_Enrollment_Emails::welcome_state( array( 'mailed' => $mailed ) ); }
	return array( 'not_sent', 'sent', 'before', 'not_sent' ) === $states && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
} );
em_test( 'recipient families use valid account address then enrollment address', static function () {
	$id = em_seed(); $enrollment = WPCPM_Enrollments::get( $id );
	foreach ( array( 'enrollment-welcome-track-a', 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate' ) as $mail ) {
		if ( em_recipients( array( 'padure@example.org' ), array(), 'enrollment-certificate' === $mail ? 'zdzblo@example.org' : '' ) !== WPCPM_Enrollment_Emails::recipients( $mail, $enrollment ) ) { return false; }
	}
	$GLOBALS['users'][61]->user_email = 'invalid';
	return em_recipients( array( 'padure@example.org' ) ) === WPCPM_Enrollment_Emails::recipients( 'enrollment-welcome-track-a', $enrollment ) && em_recipients( array() ) === WPCPM_Enrollment_Emails::recipients( 'enrollment-registered', $enrollment );
} );
em_test( 'padded enrollment track and mentor keys are trimmed at the boundary', static function () {
	$id = em_seed(); update_post_meta( $id, WPCPM_Enrollments::META_MENTOR, ' mntSITE0000000001 ' ); update_post_meta( $id, WPCPM_Enrollments::META_TRACK, ' track-a ' );
	em_changed( ' ', ' mntSITE0000000001 ', ' enrSITE0000000001 ' );
	return 1 === count( $GLOBALS['mails'] ) && false !== strpos( $GLOBALS['mails'][0]['body'], 'Źdźbło Łąkowe' ) && '' === WPCPM_Enrollment_Emails::welcome_id( ' ' ) && 'enrollment-welcome-track-a' === WPCPM_Enrollment_Emails::welcome_id( ' track-a ' );
} );
em_test( 'forced welcome works only in the three allowed current states', static function () {
	foreach ( array( 'enrolled', 'paused', 'pending', 'registered', 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' ) as $state ) {
		em_reset(); em_seed( array( 'state' => $state, 'mentor' => '' ) );
		$expected = in_array( $state, array( 'enrolled', 'paused', 'pending' ), true );
		if ( $expected !== WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ) ) { return false; }
	}
	return true;
} );
em_test( 'unknown removed and switch-source enrollments send nothing', static function () {
	if ( false !== WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000009' ) ) { return false; }
	$id = em_seed(); em_made( 'enrSITE0000000001', 'enrolled', 'switch' );
	if ( array() !== $GLOBALS['mails'] ) { return false; }
	$GLOBALS['posts'][ $id ]->post_status = 'wpcpm_removed';
	return false === WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ) && array() === $GLOBALS['mails'];
} );
em_test( 'lock identity is rechecked against fresh row and metadata', static function () {
	$id = em_seed(); wpcpm_test_new_request( true ); WPCPM_Enrollments::get( $id );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { $GLOBALS['posts'][ $id ]->post_author = '0'; };
	$answer = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	return is_wp_error( $answer ) && 'wpcpm_person_locked' === $answer->get_error_code() && array() === $GLOBALS['mails'];
} );
em_test( 'acceptance stays true when the later stamp write is refused', static function () {
	$id = em_seed(); $GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED;
	return true === WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ) && 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
} );
em_test( 'track label falls back to the live row and names stay intact', static function () {
	WPCPM_Program::$labels = array(); em_seed( array( 'name' => '架空 花子' ) );
	WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	return 'Welcome to Track A as compiled - WordPress Credits Program' === ( $GLOBALS['mails'][0]['subject'] ?? '' ) && false !== strpos( $GLOBALS['mails'][0]['body'] ?? '', 'Hi 架空,' );
} );
em_test( 'second track keeps the shared welcome stamp key with its own template id', static function () {
	$id = em_seed( array( 'track' => 'track-b', 'status' => 'Pădure Înaltă' ) );
	$sent = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	$stamp = em_mailed( $id );
	return true === $sent && 'Welcome to Pădure Înaltă - WordPress Credits Program' === ( $GLOBALS['mails'][0]['subject'] ?? '' ) && array( 'enrollment-welcome' ) === array_keys( $stamp ) && 'enrollment-welcome-track-b' === ( $stamp['enrollment-welcome']['id'] ?? '' );
} );
em_test( 'sender uses the mode reader and variable mail context only', static function () {
	$source = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php' );
	return false === strpos( $source, 'people_on_site' ) && 1 === preg_match( '/send_to\(\s*\$\w+\s*,\s*\$id\s*,/', $source ) && 0 === preg_match( '/send_to\(\s*[^,]+,\s*(?:[\x27\x22]|self::)/', $source );
} );
em_test( 'loader and uninstaller require the sender and bootstrap starts it after people', static function () {
	$loader = file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ); $uninstall = file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );
	return false !== strpos( $loader, "'includes/modules/class-wpcpm-enrollment-emails.php'" ) && false !== strpos( $uninstall, "'includes/modules/class-wpcpm-enrollment-emails.php'" ) && false !== strpos( $loader, 'WPCPM_Enrollment_Emails::init();' ) && strpos( $loader, 'WPCPM_People::init();' ) < strpos( $loader, 'WPCPM_Enrollment_Emails::init();' );
} );

em_test( 'a welcome stamped by another request before the lock is not sent again', static function () {
	$id = em_seed();
	wpcpm_test_new_request( true );
	_prime_post_caches( array( $id ), true, true );
	$other = null;
	$stamp = array();
	$GLOBALS['wpdb']->take_hook = static function () use ( $id, &$other, &$stamp ) {
		$other = wpcpm_test_other_request( static function () use ( $id, &$stamp ) {
			$answer = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
			$stamp = em_mailed( $id );
			return $answer;
		} );
	};
	$mine = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	return true === $other && 'site' === ( $stamp['enrollment-welcome']['by'] ?? '' ) && false === $mine && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'a mentor set while paused waits for the move to enrolled', static function () {
	$id = em_seed( array( 'state' => 'paused', 'mentor' => '' ), true );
	$patched = WPCPM_Enrollments::patch( $id, array( 'mentor' => 'mntSITE0000000001' ), 0, 'system' );
	if ( is_wp_error( $patched ) || array() !== $GLOBALS['mails'] || array() !== em_mailed( $id ) ) { return false; }
	$moved = WPCPM_Enrollment_States::move( 'enrSITE0000000001', 'enrolled', array( 'ground' => 'system' ) );
	return ! is_wp_error( $moved ) && 1 === count( $GLOBALS['mails'] ) && 'site' === ( em_mailed( $id )['enrollment-welcome']['by'] ?? '' );
} );
em_test( 'paused pending and graduated students without mentors owe no welcome at the switch', static function () {
	$ids = array();
	foreach ( array( 'paused', 'pending', 'graduated' ) as $i => $state ) {
		$ids[] = em_seed( array( 'key' => 'enrSITE' . str_pad( (string) ( $i + 1 ), 10, '0', STR_PAD_LEFT ), 'user_id' => 0, 'email' => 'student' . $i . '@example.org', 'state' => $state, 'mentor' => '' ) );
	}
	WPCPM_Settings::$on = false;
	em_frozen();
	$result = WPCPM_Enrollment_Emails::stamp_before();
	foreach ( $ids as $id ) {
		$stamp = em_mailed( $id )['enrollment-welcome'] ?? array();
		if ( 'before' !== ( $stamp['by'] ?? '' ) || false !== ( $stamp['owed'] ?? null ) ) { return false; }
	}
	return 0 === $result['owed'] && 3 === $result['stamped']['enrollment-welcome'] && array() === $result['failed'] && array() === $GLOBALS['mails'];
} );
em_test( 'a padded stored mentor key settles the welcome at the switch', static function () {
	$id = em_seed();
	update_post_meta( $id, WPCPM_Enrollments::META_MENTOR, ' mntSITE0000000001 ' );
	WPCPM_Settings::$on = false;
	em_frozen();
	$result = WPCPM_Enrollment_Emails::stamp_before();
	$stamp = em_mailed( $id )['enrollment-welcome'] ?? array();
	return 0 === $result['owed'] && 1 === $result['stamped']['enrollment-welcome'] && 'before' === ( $stamp['by'] ?? '' ) && false === ( $stamp['owed'] ?? null ) && array() === $GLOBALS['mails'];
} );
em_test( 'an enrollment removed before the lock receives no welcome', static function () {
	$id = em_seed();
	wpcpm_test_new_request( true );
	_prime_post_caches( array( $id ), true, true );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'wpcpm_removed'; };
	$answer = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	return false === $answer && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'a listener mail refusal is not retried at shutdown', static function () {
	$id = em_seed();
	$GLOBALS['accept_mail'] = false;
	em_made();
	$refused = 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
	$GLOBALS['accept_mail'] = true;
	do_action( 'shutdown' );
	return $refused && 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
} );
em_test( 'the person lock still refuses another welcome after a sixty second send', static function () {
	$id = em_seed();
	wpcpm_test_new_request( true );
	_prime_post_caches( array( $id ), true, true );
	$other = null;
	$GLOBALS['mail_hook'] = static function () use ( &$other ) {
		$name = WPCPM_Enrollments::lock_name( 61, '' );
		$token = $GLOBALS['opts'][ $name ];
		$aged = (string) ( (int) $token - 60 );
		$GLOBALS['opts'][ $name ] = $aged;
		try {
			$other = wpcpm_test_other_request( static function () { return WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' ); } );
		} finally {
			// Restore the holder's token after simulating elapsed time so its release matches the row.
			if ( ( $GLOBALS['opts'][ $name ] ?? null ) === $aged ) { $GLOBALS['opts'][ $name ] = $token; }
		}
	};
	$mine = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001' );
	return true === $mine && is_wp_error( $other ) && 'wpcpm_person_locked' === $other->get_error_code() && 1 === count( $GLOBALS['mails'] ) && 'site' === ( em_mailed( $id )['enrollment-welcome']['by'] ?? '' ) && ! isset( $GLOBALS['opts'][ WPCPM_Enrollments::lock_name( 61, '' ) ] );
} );
em_test( 'the bare welcome stamp key has no recipients', static function () {
	$id = em_seed();
	return em_recipients( array() ) === WPCPM_Enrollment_Emails::recipients( 'enrollment-welcome', WPCPM_Enrollments::get( $id ) );
} );


if ( ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_Institutions_Index {
		public static function row( $key ) { $GLOBALS['school_keys'][] = $key; return $GLOBALS['schools'][ $key ] ?? null; }
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
function get_users( $args = array() ) { return array(); }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook, $args = array(), $error = false ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function em_move( $to, $reason = '', $key = 'enrSITE0000000001' ) {
	return WPCPM_Enrollment_States::move( $key, $to, array( 'ground' => 'system', 'reason' => $reason ) );
}
function em_close( $state = 'dropped_out', $reason = 'Withdrew', array $over = array() ) {
	$id = em_seed( array_merge( array( 'institution' => 'recSCHOOLA0000001' ), $over ) );
	$moved = em_move( $state, $reason, $over['key'] ?? 'enrSITE0000000001' );
	if ( true !== $moved ) {
		throw new RuntimeException( is_wp_error( $moved ) ? $moved->get_error_message() : 'Move refused.' );
	}
	return $id;
}
function em_notices( $id ) { return array_values( array_filter( $GLOBALS['mails'], static function ( $mail ) use ( $id ) { return $id === $mail['context']; } ) ); }

em_test( 'off leaving certificate and lists do not read or send', static function () {
	em_seed(); WPCPM_Settings::$on = false; em_reads_clear();
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'graduated', 0 );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'dropped_out', 'enrolled', 0 );
	return false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) && false === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) && array() === WPCPM_Enrollment_Emails::doubtful() && array() === WPCPM_Enrollment_Emails::unsent() && array() === $GLOBALS['reads'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['mails'];
} );
foreach ( array( 'Withdrew' => 'enrollment-withdrawn', 'No participation' => 'enrollment-dropped-out', 'withdrew' => 'enrollment-dropped-out', ' Withdrew ' => 'enrollment-withdrawn' ) as $reason => $notice ) {
	em_test( 'leaving chooses the exact reason ' . $reason, static function () use ( $reason, $notice ) {
		$id = em_close( 'dropped_out', $reason );
		$first = $GLOBALS['mails'][0] ?? array();
		$stamp = em_mailed( $id )[ $notice ] ?? array();
		WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
		$repeat = em_move( 'dropped_out', $reason );
		$want_subject = 'enrollment-withdrawn' === $notice ? 'Your withdrawal from Track A - WordPress Credits Program' : 'You have left Track A - WordPress Credits Program';
		return 1 === count( $GLOBALS['mails'] ) && $notice === ( $first['context'] ?? '' ) && 'padure@example.org' === ( $first['to'] ?? '' ) && $want_subject === ( $first['subject'] ?? '' ) && false === strpos( $first['body'] ?? '', 'We have let' ) && false === strpos( $first['body'] ?? '', trim( $reason ) ) && array( 'at', 'by', 'id', 'owed' ) === array_keys( $stamp ) && 'site' === $stamp['by'] && $notice === $stamp['id'] && false === $stamp['owed'] && is_wp_error( $repeat );
	} );
}
em_test( 'not continuing sends once and failed and spam send nothing', static function () {
	$id = em_close( 'not_moving_forward', '' );
	$first = $GLOBALS['mails'][0] ?? array();
	$sent = 1 === count( em_notices( 'enrollment-not-moving-forward' ) ) && 'Your place in Track A - WordPress Credits Program' === ( $first['subject'] ?? '' ) && false === strpos( $first['body'] ?? '', 'We have let' ) && false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	em_reset(); em_close( 'failed', '' );
	$quiet_failed = false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) && array() === $GLOBALS['mails'];
	em_reset(); em_close( 'spam', '', array( 'state' => 'registered', 'status' => '' ) );
	$quiet_spam = false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) && array() === $GLOBALS['mails'];
	return $sent && $quiet_failed && $quiet_spam;
} );
// An enrollment with no track, or with one that is not live: the email names the program in the track's place, in the
// subject and in the body, and leaves no hole.
foreach ( array(
	'not_moving_forward' => array( 'registered', 'Your place in the program - WordPress Credits Program', 'You are not continuing in the program this time.' ),
	'dropped_out'        => array( 'enrolled', 'You have left the program - WordPress Credits Program', 'We have recorded that you left the program.' ),
	'withdrawn'          => array( 'enrolled', 'Your withdrawal from the program - WordPress Credits Program', 'We have recorded your withdrawal from the program.' ),
) as $left => $want ) {
	foreach ( array( '' => 'no track', 'track-gone' => 'a track that is no longer live' ) as $track => $named ) {
		em_test( 'leaving (' . $left . ') with ' . $named . ' names the program', static function () use ( $left, $want, $track ) {
			em_seed( array( 'track' => $track, 'status' => '', 'state' => $want[0], 'mentor' => '' ) );
			em_move( 'withdrawn' === $left ? 'dropped_out' : $left, 'withdrawn' === $left ? 'Withdrew' : ( 'dropped_out' === $left ? 'No participation' : '' ) );
			$mail = $GLOBALS['mails'][0] ?? array();
			return 1 === count( $GLOBALS['mails'] ) && $want[1] === ( $mail['subject'] ?? '' ) && false !== strpos( $mail['body'] ?? '', $want[2] ) && false === strpos( $mail['body'] ?? '', '  ' );
		} );
	}
}
// A track on a registration is a wish, or a choice the student may not have heard of, until an Administrator enrolls them.
em_test( 'Not continuing for a student who waits names the program and not the track on their record; one who was enrolled reads the track\'s name', static function () {
	$told = array();
	foreach ( array( 'registered', 'enrolled' ) as $from ) {
		em_reset();
		em_seed( array( 'state' => $from, 'mentor' => '' ) );
		em_move( 'not_moving_forward' );
		$told[ $from ] = array( count( $GLOBALS['mails'] ), $GLOBALS['mails'][0]['subject'] ?? '', false !== strpos( $GLOBALS['mails'][0]['body'] ?? '', 'You are not continuing in the program this time.' ), strpos( $GLOBALS['mails'][0]['body'] ?? '', 'Track A' ) );
	}
	return array( 'registered' => array( 1, 'Your place in the program - WordPress Credits Program', true, false ) ) === array_slice( $told, 0, 1 ) && array( 1, 'Your place in Track A - WordPress Credits Program', false ) === array_slice( $told['enrolled'], 0, 3 ) && false !== $told['enrolled'][3];
} );
em_test( 'a certificate with no track names the program', static function () {
	em_seed( array( 'track' => '', 'status' => '', 'state' => 'pending' ) );
	em_move( 'graduated' );
	$mail = em_notices( 'enrollment-certificate' );
	$mail = reset( $mail );
	return 'Your certificate for the program - WordPress Credits Program' === ( $mail['subject'] ?? '' ) && false !== strpos( $mail['body'] ?? '', 'you graduated from the program on' );
} );
foreach ( array( 'graduated' => array( 'pending', '' ), 'dropped_out' => array( 'enrolled', 'Withdrew' ) ) as $to => $how ) {
	em_test( 'the words that stand for a missing track, and a graduation day, are made in the email\'s own language: ' . $to, static function () use ( $to, $how ) {
		em_seed( array( 'track' => '', 'status' => '', 'state' => $how[0] ) );
		$GLOBALS['said_in'] = array();
		em_move( $to, $how[1] );
		return array( 'ro_RO' ) === array_values( array_unique( $GLOBALS['said_in'] ) );
	} );
}
em_test( 'Reopen clears all leaving stamps of either origin and keeps the welcome', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	WPCPM_Enrollments::stamp_mailed( $id, 'enrollment-dropped-out', em_stamp() );
	WPCPM_Enrollments::stamp_mailed( $id, 'enrollment-not-moving-forward', em_stamp( 'site' ) );
	$opened = em_move( 'enrolled' ); $stamps = em_mailed( $id );
	$quiet = 1 === count( $GLOBALS['mails'] );
	em_move( 'dropped_out', 'Withdrew' );
	return true === $opened && array( 'enrollment-welcome' ) === array_keys( $stamps ) && $quiet && 2 === count( em_notices( 'enrollment-withdrawn' ) );
} );
em_test( 'leaving without a school omits the optional sentence', static function () {
	$id = em_seed(); em_move( 'dropped_out', 'Withdrew' );
	return 1 === count( $GLOBALS['mails'] ) && false === strpos( $GLOBALS['mails'][0]['body'], 'We have let' ) && false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
} );
em_test( 'stored padded school track mentor and reason keys are read trimmed', static function () {
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew' ) );
	$GLOBALS['school_keys'] = array();
	foreach ( array( WPCPM_Enrollments::META_INSTITUTION => ' recSCHOOLA0000001 ', WPCPM_Enrollments::META_TRACK => ' track-a ', WPCPM_Enrollments::META_MENTOR => ' mntSITE0000000001 ', WPCPM_Enrollments::META_REASON => ' Withdrew ' ) as $meta => $value ) { update_post_meta( $id, $meta, $value ); }
	$sent = true === WPCPM_Enrollment_Emails::leaving( ' enrSITE0000000001 ' ) && 'enrollment-withdrawn' === $GLOBALS['mails'][0]['context'] && false !== strpos( $GLOBALS['mails'][0]['body'], 'Track A' );
	$values = em_private( 'leaving_values', WPCPM_Enrollments::get( $id ), em_recipients( array( 'padure@example.org' ), array( 'office@example.org' ) ) );
	return $sent && 'School A' === $values['institution_name'] && array( 'recSCHOOLA0000001', 'recSCHOOLA0000001' ) === $GLOBALS['school_keys'];
} );
em_test( 'graduation uses its stored day at noon UTC and never a scheduled day', static function () {
	$id = em_seed( array( 'graduation' => array( 'date' => '2026-12-20' ) ) );
	$method = new ReflectionMethod( 'WPCPM_Student_Graduation', 'graduate_on' );
	if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
	$done = $method->invoke( null, 'enrSITE0000000001', '2026-12-20', array( 'ground' => 'system' ), '2026-12-20' );
	$mail = $GLOBALS['mails'][0] ?? array();
	$sent = 'graduated' === $done && 1 === count( em_notices( 'enrollment-certificate' ) ) && 'Your certificate for Track A - WordPress Credits Program' === ( $mail['subject'] ?? '' ) && false !== strpos( $mail['body'] ?? '', 'you graduated from Track A on December 20, 2026.' ) && false !== strpos( $mail['body'] ?? '', 'is copied on this email' ) && false === strpos( $mail['body'] ?? '', 'student-report-card' ) && in_array( array( 'F j, Y', strtotime( '2026-12-20 12:00:00 UTC' ), 'UTC' ), $GLOBALS['date_calls'], true );
	em_reset(); em_seed();
	$scheduled = WPCPM_Student_Graduation::graduate( 'enrSITE0000000001', gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ), array( 'ground' => 'manager' ) );
	return $sent && 'scheduled' === $scheduled && false === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) && array() === $GLOBALS['mails'];
} );
em_test( 'the daily pass run twice sends one certificate', static function () {
	$id = em_seed(); $day = gmdate( 'Y-m-d', time() + DAY_IN_SECONDS );
	$scheduled = WPCPM_Student_Graduation::graduate( 'enrSITE0000000001', $day, array( 'ground' => 'manager' ) );
	if ( 'scheduled' !== $scheduled || array() !== $GLOBALS['mails'] ) { return false; }
	WPCPM_Student_Graduation::daily( strtotime( $day . ' 12:00:00 UTC' ) ); WPCPM_Student_Graduation::daily( strtotime( $day . ' 12:00:00 UTC' ) );
	return 1 === count( em_notices( 'enrollment-certificate' ) ) && isset( em_mailed( $id )['enrollment-certificate'] );
} );
em_test( 'certificate without a recorded day uses the send day at noon UTC and omits absent mentor', static function () {
	em_seed( array( 'state' => 'graduated', 'mentor' => '' ) );
	return true === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) && false === strpos( $GLOBALS['mails'][0]['body'], 'Your mentor,' ) && in_array( array( 'F j, Y', strtotime( gmdate( 'Y-m-d' ) . ' 12:00:00 UTC' ), 'UTC' ), $GLOBALS['date_calls'], true );
} );
/** The mentor's record as an erasure leaves it: the name "Erased" and no address, with the account still there. */
function em_erase_mentor() {
	$id = WPCPM_Mentor_Records::find_by_key( 'mntSITE0000000001' );
	$GLOBALS['users'][71] = new WP_User( 71, 'Źdźbło Łąkowe', 'zdzblo@example.org' );
	$GLOBALS['posts'][ $id ]->post_author = '71';
	update_post_meta( $id, WPCPM_Mentor_Records::META_NAME, 'Erased' );
	update_post_meta( $id, WPCPM_Mentor_Records::META_EMAIL, '' );
	return $id;
}
/** The enrollment as an erasure leaves it: no name, address or username, with the account still there. */
function em_erase_student( $id ) {
	update_post_meta( $id, WPCPM_Enrollments::META_NAME, 'Erased' );
	update_post_meta( $id, WPCPM_Enrollments::META_EMAIL, '' );
	update_post_meta( $id, WPCPM_Enrollments::META_USERNAME, '' );
}
em_test( 'an enrollment with no name: every email to the student opens with its news and greets nobody', static function () {
	$out = array();
	foreach ( array( 'graduated' => 'certificate', 'enrolled' => 'welcome' ) as $state => $send ) {
		em_reset(); em_seed( array( 'state' => $state, 'name' => '' ) );
		WPCPM_Enrollment_Emails::$send( 'enrSITE0000000001' );
		$out[ $send ] = (string) ( $GLOBALS['mails'][0]['body'] ?? '' );
	}
	foreach ( array( 'dropped_out' => 'Withdrew', 'not_moving_forward' => 'Not a fit' ) as $state => $reason ) {
		em_reset(); em_close( $state, $reason, array( 'name' => '' ) );
		WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
		$out[ $state ] = (string) ( $GLOBALS['mails'][0]['body'] ?? '' );
	}
	foreach ( $out as $body ) {
		if ( '' === trim( $body ) || 0 === strpos( ltrim( $body ), 'Hi' ) || false !== strpos( $body, ' ,' ) ) { echo json_encode( $out ), "\n"; return false; }
	}
	return true;
} );
em_test( 'an erased mentor is neither copied on a certificate nor named in it', static function () {
	em_seed( array( 'state' => 'graduated' ) ); em_erase_mentor();
	$record = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( 'enrSITE0000000001' ) );
	$to = WPCPM_Enrollment_Emails::recipients( 'enrollment-certificate', $record );
	$sent = WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' );
	$mail = $GLOBALS['mails'][0] ?? array();
	return em_recipients( array( 'padure@example.org' ) ) === $to && true === $sent && 1 === count( $GLOBALS['mails'] ) && false === strpos( serialize( $mail ), 'zdzblo@example.org' ) && false === strpos( $mail['body'], 'Your mentor' ) && false === strpos( $mail['body'], 'Erased' );
} );
em_test( 'a mentor record with no address but its own name still copies the account', static function () {
	em_seed( array( 'state' => 'graduated' ) ); $id = em_erase_mentor();
	update_post_meta( $id, WPCPM_Mentor_Records::META_NAME, 'Źdźbło Łąkowe' );
	$record = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( 'enrSITE0000000001' ) );
	return em_recipients( array( 'padure@example.org' ), array(), 'zdzblo@example.org' ) === WPCPM_Enrollment_Emails::recipients( 'enrollment-certificate', $record );
} );
em_test( 'a welcome names no erased mentor', static function () {
	em_seed(); em_erase_mentor();
	$sent = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ); $body = $GLOBALS['mails'][0]['body'] ?? '';
	return true === $sent && '' !== $body && false === strpos( $body, 'Your mentor' ) && false === strpos( $body, 'Erased' );
} );
em_test( 'an erased student is sent no welcome, leaving notice or certificate, and is not listed as owed one', static function () {
	$out = array();
	foreach ( array( 'enrolled', 'not_moving_forward', 'dropped_out', 'graduated' ) as $state ) {
		em_reset(); $id = em_seed( array( 'state' => $state, 'reason' => 'dropped_out' === $state ? 'Withdrew' : '' ) ); em_erase_student( $id );
		$answer = 'enrolled' === $state ? WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true ) : ( 'graduated' === $state ? WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) : WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) );
		$to = WPCPM_Enrollment_Emails::recipients( 'graduated' === $state ? 'enrollment-certificate' : ( 'enrolled' === $state ? 'enrollment-welcome-track-a' : 'enrollment-dropped-out' ), WPCPM_Enrollments::get( $id ) );
		$out[ $state ] = array( $answer, $GLOBALS['mails'], em_mailed( $id ), $to['to'], em_unsent_ids() );
	}
	return array_fill_keys( array_keys( $out ), array( false, array(), array(), array(), array() ) ) === $out;
} );
em_test( 'closing an erased enrollment tells nobody, the school and the tutor included', static function () {
	$id = em_seed( array( 'institution' => 'recSCHOOLA0000001', 'tutor' => array( 'name' => 'Tutor A', 'email' => 'tutor@example.org' ) ) ); em_erase_student( $id );
	$GLOBALS['schools'] = array( 'recSCHOOLA0000001' => array( 'name' => 'School A', 'contact_email' => 'school@example.org' ) );
	em_hand_close( $id, 'dropped_out', 'Withdrew' );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 ); do_action( 'shutdown' );
	return array() === $GLOBALS['mails'];
} );
em_test( 'a before certificate survives Reopen while leaving stamps are cleared', static function () {
	$id = em_seed( array( 'state' => 'graduated', 'closed_from' => 'enrolled', 'mailed' => array( 'enrollment-welcome' => em_stamp(), 'enrollment-not-moving-forward' => em_stamp(), 'enrollment-dropped-out' => em_stamp(), 'enrollment-withdrawn' => em_stamp(), 'enrollment-certificate' => em_stamp() ) ) );
	$opened = em_move( 'enrolled' ); $after_open = em_mailed( $id );
	$again = em_move( 'graduated' );
	return true === $opened && array( 'enrollment-welcome', 'enrollment-certificate' ) === array_keys( $after_open ) && true === $again && isset( em_mailed( $id )['enrollment-certificate'] ) && array() === $GLOBALS['mails'];
} );
em_test( 'refused leaving and certificate answer the exact error and leave no stamp', static function () {
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew' ) ); $GLOBALS['accept_mail'] = false;
	$a = em_error( WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ), 'wpcpm_mail_refused', 'The email could not be sent just now. Nothing was marked as sent.' ) && array() === em_mailed( $id );
	em_reset(); $id = em_seed( array( 'state' => 'graduated' ) ); $GLOBALS['accept_mail'] = false;
	$b = em_error( WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ), 'wpcpm_mail_refused', 'The email could not be sent just now. Nothing was marked as sent.' ) && array() === em_mailed( $id );
	return $a && $b;
} );
foreach ( array( 'dropped_out' => 'enrollment-withdrawn', 'graduated' => 'enrollment-certificate' ) as $state => $notice ) {
	em_test( 'a refused ' . $notice . ' has only one shutdown retry and is listed', static function () use ( $state, $notice ) {
		$GLOBALS['accept_mail'] = false; $id = em_close( $state );
		$first = count( em_notices( $notice ) );
		do_action( 'shutdown' ); $twice = count( em_notices( $notice ) );
		do_action( 'shutdown' );
		return 1 === $first && 2 === $twice && 2 === count( em_notices( $notice ) ) && array() === em_mailed( $id ) && array( 'enrSITE0000000001' => $notice ) === em_unsent_ids();
	} );
}
em_test( 'missing address on leaving or certificate returns the exact refusal and is not retried at shutdown', static function () {
	$id = em_seed( array( 'user_id' => 0, 'email' => '', 'state' => 'dropped_out', 'reason' => 'Withdrew' ) );
	$err = WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	$GLOBALS['users'][61] = new WP_User( 61, 'Pădure Înaltă', 'padure@example.org' );
	$GLOBALS['posts'][ $id ]->post_author = '61';
	do_action( 'shutdown' );
	return em_error( $err, 'wpcpm_mail_address', 'This student has no email address, so nothing was sent.' ) && array() === $GLOBALS['mails'];
} );
em_test( 'unsent lists all closed notice types in post order and excludes sent imported removed and reopened', static function () {
	$GLOBALS['accept_mail'] = false;
	$id1 = em_close( 'not_moving_forward', '', array( 'key' => 'enrSITE0000000001', 'name' => 'Student One', 'user_id' => 0, 'email' => 's1@example.org' ) );
	$id2 = em_close( 'dropped_out', 'No participation', array( 'key' => 'enrSITE0000000002', 'name' => 'Student Two', 'user_id' => 0, 'email' => 's2@example.org' ) );
	$id3 = em_close( 'dropped_out', 'Withdrew', array( 'key' => 'enrSITE0000000003', 'name' => 'الواحة الخضراء', 'user_id' => 0, 'email' => 's3@example.org' ) );
	$id4 = em_close( 'graduated', '', array( 'key' => 'enrSITE0000000004', 'name' => '架空 花子', 'user_id' => 0, 'email' => 's4@example.org' ) );
	do_action( 'shutdown' );
	$GLOBALS['accept_mail'] = true;
	em_close( 'graduated', '', array( 'key' => 'enrSITE0000000005', 'user_id' => 0, 'email' => 's5@example.org' ) );
	em_seed( array( 'key' => 'enrSITE0000000006', 'user_id' => 0, 'email' => 's6@example.org', 'state' => 'dropped_out', 'reason' => 'Withdrew', 'mailed' => array( 'enrollment-dropped-out' => em_stamp() ) ) );
	em_seed( array( 'key' => 'enrSITE0000000007', 'user_id' => 0, 'email' => 's7@example.org', 'state' => 'graduated', 'mailed' => array( 'enrollment-certificate' => em_stamp() ) ) );
	$id8 = em_seed( array( 'key' => 'enrSITE0000000008', 'user_id' => 0, 'email' => 's8@example.org', 'state' => 'graduated' ) );
	$GLOBALS['posts'][ $id8 ]->post_status = 'wpcpm_removed';
	em_reads_clear(); $GLOBALS['calls'] = array(); $GLOBALS['wpdb']->meta_selects = array();
	$got = WPCPM_Enrollment_Emails::unsent();
	$selects = $GLOBALS['wpdb']->meta_selects;
	$want = array(
		'enrSITE0000000001' => array( 'name' => 'Student One', 'email' => 'enrollment-not-moving-forward' ),
		'enrSITE0000000002' => array( 'name' => 'Student Two', 'email' => 'enrollment-dropped-out' ),
		'enrSITE0000000003' => array( 'name' => 'الواحة الخضراء', 'email' => 'enrollment-withdrawn' ),
		'enrSITE0000000004' => array( 'name' => '架空 花子', 'email' => 'enrollment-certificate' ),
	);
	$cost_ok = 1 === count( $GLOBALS['queries'] ) && 'IN' === ( $GLOBALS['queries'][0]['meta_query'][0]['compare'] ?? '' ) && false === ( $GLOBALS['queries'][0]['update_post_meta_cache'] ?? null ) && array() === wpcpm_test_primed() && array() === $GLOBALS['reads'] && 0 === array_sum( wpcpm_test_writes() ) && 2 === count( $selects ) && 4 === count( $selects[0]['keys'] ) && array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::META_USERNAME ) === $selects[1]['keys'] && 4 === count( $selects[1]['ids'] );
	$reopened = em_move( 'enrolled', '', 'enrSITE0000000003' );
	$after = WPCPM_Enrollment_Emails::unsent();
	$whole = $want;
	unset( $want['enrSITE0000000003'] );
	return $got === $whole && $cost_ok && true === $reopened && $want === $after;
} );
em_test( 'doubtful returns only before owed welcomes the card can send, those of Enrolled students, in post order', static function () {
	em_seed( array( 'key' => 'enrSITE0000000001', 'name' => 'Student One', 'user_id' => 0, 'email' => 's1@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000002', 'name' => 'الواحة الخضراء', 'user_id' => 0, 'email' => 's2@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000003', 'name' => 'Student Three', 'user_id' => 0, 'email' => 's3@example.org', 'state' => 'paused', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000004', 'name' => '架空 花子', 'user_id' => 0, 'email' => 's4@example.org', 'state' => 'pending', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000005', 'user_id' => 0, 'email' => 's5@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', false ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000006', 'user_id' => 0, 'email' => 's6@example.org', 'state' => 'dropped_out', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000007', 'user_id' => 0, 'email' => 's7@example.org', 'state' => 'enrolled', 'mentor' => 'mntSITE0000000001', 'mailed' => array() ) );
	em_seed( array( 'key' => 'enrSITE0000000008', 'user_id' => 0, 'email' => 's8@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site', false ) ) ) );
	$id9 = em_seed( array( 'key' => 'enrSITE0000000009', 'user_id' => 0, 'email' => 's9@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	em_seed( array( 'key' => 'enrSITE0000000010', 'user_id' => 0, 'email' => 's10@example.org', 'state' => 'enrolled', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site', true ) ) ) );
	$GLOBALS['posts'][ $id9 ]->post_status = 'wpcpm_removed';
	WPCPM_Settings::$on = false; em_frozen();
	$stamped = WPCPM_Enrollment_Emails::stamp_before();
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] ); WPCPM_Settings::$on = true;
	em_reads_clear(); $GLOBALS['calls'] = array(); $GLOBALS['wpdb']->meta_selects = array();
	$got = WPCPM_Enrollment_Emails::doubtful();
	$selects = $GLOBALS['wpdb']->meta_selects;
	$expected = array(
		'enrSITE0000000001' => array( 'name' => 'Student One' ),
		'enrSITE0000000002' => array( 'name' => 'الواحة الخضراء' ),
	);
	return is_array( $stamped ) && $expected === $got && 1 === count( $GLOBALS['queries'] ) && WPCPM_Enrollments::POST_TYPE === $GLOBALS['queries'][0]['post_type'] && 'IN' === ( $GLOBALS['queries'][0]['meta_query'][0]['compare'] ?? '' ) && false === ( $GLOBALS['queries'][0]['update_post_meta_cache'] ?? null ) && array() === wpcpm_test_primed() && array() === $GLOBALS['reads'] && 0 === array_sum( wpcpm_test_writes() ) && 2 === count( $selects ) && array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::META_USERNAME ) === $selects[1]['keys'] && 2 === count( $selects[1]['ids'] );
} );
/** What Overview's line says of the emails now, and what the kept count cost since the last ask: its writes, the lists read. */
function em_overview() {
	$wrote  = count( array_filter( $GLOBALS['calls'], static function ( $call ) { return 'update_option' === $call[0] && WPCPM_Emails_Codes_Card::OPT_COUNT === $call[1][0]; } ) );
	$before = count( $GLOBALS['wpdb']->meta_selects );
	$words  = WPCPM_Emails_Codes_Card::words( WPCPM_Emails_Codes_Card::counts() );
	$read   = count( $GLOBALS['wpdb']->meta_selects ) - $before;
	$GLOBALS['calls'] = array();
	return array( $words, $wrote, $read > 0 );
}
function em_owed( $number ) { return em_seed( array( 'key' => 'enrSITE000000000' . $number, 'name' => 'Example ' . $number, 'user_id' => 0, 'email' => 'example' . $number . '@example.org', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) ); }
em_test( 'one owed welcome sent: Overview says one less at once, and the count is written once for it', static function () {
	em_owed( 1 ); em_owed( 2 );
	$said = array( em_overview(), em_overview() );
	$sent = WPCPM_Enrollment_Emails::welcome( 'enrSITE0000000001', true );
	$said[] = em_overview(); $said[] = em_overview();
	return true === $sent && array( array( '2 welcome emails may still be owed.', 0, true ), array( '2 welcome emails may still be owed.', 0, false ), array( '1 welcome email may still be owed.', 1, true ), array( '1 welcome email may still be owed.', 0, false ) ) === $said ? true : $said;
} );
em_test( 'many owed welcomes sent one after another write the count once, not once a student', static function () {
	foreach ( range( 1, 6 ) as $number ) { em_owed( $number ); }
	em_overview(); em_overview();
	foreach ( range( 1, 5 ) as $number ) { WPCPM_Enrollment_Emails::welcome( 'enrSITE000000000' . $number, true ); }
	$said = em_overview();
	return 5 === count( $GLOBALS['mails'] ) && array( '1 welcome email may still be owed.', 1, true ) === $said ? true : $said;
} );
em_test( 'an email of leaving and a certificate email that go out later leave the number at once', static function () {
	$GLOBALS['accept_mail'] = false;
	em_close( 'dropped_out', 'Withdrew', array( 'key' => 'enrSITE0000000001', 'user_id' => 0, 'email' => 'example1@example.org' ) );
	em_close( 'graduated', '', array( 'key' => 'enrSITE0000000002', 'user_id' => 0, 'email' => 'example2@example.org' ) );
	do_action( 'shutdown' );
	$GLOBALS['accept_mail'] = true;
	$said = array( em_overview()[0] );
	WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	$said[] = em_overview()[0];
	WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000002' );
	$said[] = em_overview()[0];
	return array( '2 emails are not recorded as sent.', '1 email is not recorded as sent.', '' ) === $said ? true : $said;
} );
em_test( 'a stamp taken off by hand is in the number at once; a stamp refused or kept moves nothing', static function () {
	$id = em_seed( array( 'state' => 'graduated', 'mailed' => array( 'enrollment-certificate' => em_stamp( 'site' ) ) ) );
	$said = array( em_overview()[0] );
	em_overview();
	WPCPM_Enrollments::stamp_mailed( $id, 'enrollment-certificate', em_stamp( 'site' ) );
	WPCPM_Enrollments::unstamp_mailed( $id, array( 'enrollment-withdrawn' ) );
	$said[] = em_overview();
	WPCPM_Enrollments::unstamp_mailed( $id, array( 'enrollment-certificate' ) );
	$said[] = em_overview()[0];
	return array( '', array( '', 0, false ), '1 email is not recorded as sent.' ) === $said ? true : $said;
} );
em_test( 'an enrollment removed is out of the number at once', static function () {
	em_owed( 1 ); em_owed( 2 );
	$said = array( em_overview()[0] );
	WPCPM_Enrollments::remove( 'enrSITE0000000002', 0 );
	$said[] = em_overview()[0];
	return array( '2 welcome emails may still be owed.', '1 welcome email may still be owed.' ) === $said ? true : $said;
} );
em_test( 'freeze refuses both notices before mode and enrollment reads', static function () {
	em_seed(); em_frozen(); WPCPM_Settings::$on = false; em_reads_clear();
	$a = WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ); $b = WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' );
	return em_error( $a, 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) && em_error( $b, 'wpcpm_people_frozen', WPCPM_People_Freeze::card_line() ) && array() === $GLOBALS['reads'] && array() === $GLOBALS['queries'];
} );
foreach ( array( 'leaving' => 'dropped_out', 'certificate' => 'graduated' ) as $method => $state ) {
	em_test( $method . ' reads another request stamp fresh under its lock', static function () use ( $method, $state ) {
		$id = em_seed( array( 'state' => $state, 'reason' => 'Withdrew' ) );
		wpcpm_test_new_request( true ); _prime_post_caches( array( $id ), true, true );
		$other = null;
		$GLOBALS['wpdb']->take_hook = static function () use ( $method, &$other ) { $other = wpcpm_test_other_request( static function () use ( $method ) { return WPCPM_Enrollment_Emails::$method( 'enrSITE0000000001' ); } ); };
		$mine = WPCPM_Enrollment_Emails::$method( 'enrSITE0000000001' );
		return true === $other && false === $mine && 1 === count( $GLOBALS['mails'] );
	} );
	em_test( $method . ' keeps its lock during a sixty second send', static function () use ( $method, $state ) {
		em_seed( array( 'state' => $state, 'reason' => 'Withdrew' ) ); $other = null;
		$GLOBALS['mail_hook'] = static function () use ( $method, &$other ) {
			$name = WPCPM_Enrollments::lock_name( 61, '' ); $token = $GLOBALS['opts'][ $name ]; $aged = (string) ( (int) $token - 60 ); $GLOBALS['opts'][ $name ] = $aged;
			try { $other = wpcpm_test_other_request( static function () use ( $method ) { return WPCPM_Enrollment_Emails::$method( 'enrSITE0000000001' ); } ); }
			finally { if ( ( $GLOBALS['opts'][ $name ] ?? null ) === $aged ) { $GLOBALS['opts'][ $name ] = $token; } }
		};
		$mine = WPCPM_Enrollment_Emails::$method( 'enrSITE0000000001' );
		return true === $mine && is_wp_error( $other ) && 'wpcpm_person_locked' === $other->get_error_code() && 1 === count( $GLOBALS['mails'] );
	} );
	em_test( $method . ' ignores an enrollment removed before its lock', static function () use ( $method, $state ) {
		$id = em_seed( array( 'state' => $state, 'reason' => 'Withdrew' ) );
		wpcpm_test_new_request( true ); _prime_post_caches( array( $id ), true, true );
		$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'wpcpm_removed'; };
		$mine = WPCPM_Enrollment_Emails::$method( 'enrSITE0000000001' );
		return false === $mine && array() === $GLOBALS['mails'];
	} );
}
em_test( 'Reopen retries a held stamp removal once at shutdown', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp(), 'enrollment-withdrawn' => em_stamp() ) ) );
	$held = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 61, '' ), 30 );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'dropped_out', 'enrolled', 0 );
	$kept = isset( em_mailed( $id )['enrollment-withdrawn'] );
	WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 61, '' ), $held ); do_action( 'shutdown' );
	return $kept && array( 'enrollment-welcome' ) === array_keys( em_mailed( $id ) ) && array() === $GLOBALS['mails'];
} );
em_test( 'a move to Enrolled made while the welcome is held sends none, and lets go: the next move to Enrolled sends it', static function () {
	$id = em_seed( array( 'state' => 'paused' ) );
	try {
		WPCPM_Enrollment_Emails::hold_welcome( true );
		$moved = em_move( 'enrolled' );
		$held  = true === $moved && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
	} finally {
		WPCPM_Enrollment_Emails::hold_welcome( false );
	}
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'paused', 'enrolled', 0 );
	return $held && 1 === count( em_notices( 'enrollment-welcome-track-a' ) ) && isset( em_mailed( $id )['enrollment-welcome'] );
} );
em_test( 'the hold keeps back the welcome only: a move to a leaving state still sends its notice while it is held', static function () {
	em_seed( array( 'institution' => 'recSCHOOLA0000001' ) );
	try {
		WPCPM_Enrollment_Emails::hold_welcome( true );
		$moved = em_move( 'dropped_out', 'Withdrew' );
	} finally {
		WPCPM_Enrollment_Emails::hold_welcome( false );
	}
	return true === $moved && 1 === count( em_notices( 'enrollment-withdrawn' ) );
} );
em_test( 'withdrawal reason remains the exact stored choice', static function () { return 'Withdrew' === WPCPM_Enrollment_Emails::WITHDRAWAL_REASON; } );

// ---- An email names only the copies it goes out with ----
function em_copies( array $mail ) { return array_values( array_filter( (array) $mail['headers'], static function ( $line ) { return 0 === strpos( (string) $line, 'Cc:' ); } ) ); }
em_test( 'with nobody in copy no leaving notice names a school and the certificate names no mentor', static function () {
	foreach ( array( array( 'not_moving_forward', '' ), array( 'dropped_out', 'No participation' ), array( 'dropped_out', 'Withdrew' ) ) as $pair ) {
		em_reset();
		em_close( $pair[0], $pair[1] );
		$mail = $GLOBALS['mails'][0] ?? array();
		if ( 1 !== count( $GLOBALS['mails'] ) || false !== strpos( $mail['body'], 'We have let' ) || false !== strpos( $mail['body'], 'School A' ) || array() !== em_copies( $mail ) ) { return false; }
	}
	em_reset(); em_seed( array( 'mentor' => '' ) ); em_move( 'graduated' );
	$mail = $GLOBALS['mails'][0] ?? array();
	return 1 === count( $GLOBALS['mails'] ) && false === strpos( $mail['body'], 'is copied on this email' ) && false === strpos( $mail['body'], 'Źdźbło' ) && array() === em_copies( $mail );
} );
em_test( 'the values name a school or a mentor only when the recipients copy them', static function () {
	$id         = em_seed( array( 'institution' => 'recSCHOOLA0000001' ) );
	$enrollment = WPCPM_Enrollments::get( $id );
	$lists      = array(
		'none'   => em_recipients( array( 'padure@example.org' ) ),
		'school' => em_recipients( array( 'padure@example.org' ), array( 'office@example.org' ) ),
		'mentor' => em_recipients( array( 'padure@example.org' ), array(), 'zdzblo@example.org' ),
		'both'   => em_recipients( array( 'padure@example.org' ), array( 'office@example.org' ), 'zdzblo@example.org' ),
	);
	$school = array();
	$mentor = array();
	foreach ( $lists as $name => $list ) {
		$school[ $name ] = em_private( 'leaving_values', $enrollment, $list )['institution_name'];
		$mentor[ $name ] = em_private( 'certificate_values', $enrollment, $list )['mentor_name'];
	}
	return array( 'none' => '', 'school' => 'School A', 'mentor' => '', 'both' => 'School A' ) === $school && array( 'none' => '', 'school' => '', 'mentor' => 'Źdźbło Łąkowe', 'both' => 'Źdźbło Łąkowe' ) === $mentor;
} );
em_test( 'the school is not looked up when no school contact is in copy', static function () {
	$id = em_seed( array( 'institution' => 'recSCHOOLA0000001' ) ); $GLOBALS['school_keys'] = array();
	em_private( 'leaving_values', WPCPM_Enrollments::get( $id ), em_recipients( array( 'padure@example.org' ), array(), 'zdzblo@example.org' ) );
	return array() === $GLOBALS['school_keys'];
} );

// ---- The certificate names the Student Report Card only when it shows a code ----
function em_graduate_with( array $graduation ) {
	$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = str_repeat( 'ab', 32 );
	$id = em_seed( array( 'state' => 'graduated', 'graduation' => $graduation ) );
	return $id;
}
em_test( 'a graduate whose card shows a code is sent the line with the card, and the email stays valid', static function () {
	$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = str_repeat( 'ab', 32 );
	$sealed = WPCPM_Secret::seal_for_option( 'CODE-MARKER-A' );
	$id     = em_graduate_with( array( 'date' => '2026-12-20', 'code_date' => '2026-12-20', 'code' => $sealed ) );
	$sent   = true === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' );
	$body   = $GLOBALS['mails'][0]['body'] ?? '';
	return $sent && false !== strpos( $body, 'Your certificate code is on your Student Report Card: https://example.org/student-report-card/' ) && false === strpos( $body, 'CODE-MARKER' ) && isset( em_mailed( $id )['enrollment-certificate'] );
} );
em_test( 'a graduate whose card shows no code is sent the certificate without the line', static function () {
	$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = str_repeat( 'ab', 32 );
	$sealed_code = WPCPM_Secret::seal_for_option( 'CODE-MARKER-A' );
	foreach ( array(
		'no day and no code'     => array( 'date' => '2026-12-20' ),
		'a code and no day'      => array( 'date' => '2026-12-20', 'code' => $sealed_code ),
		'a day and no code kept' => array( 'date' => '2026-12-20', 'code_date' => '2026-12-20' ),
	) as $graduation ) {
		em_reset();
		$id   = em_graduate_with( $graduation );
		$sent = true === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' );
		$body = $GLOBALS['mails'][0]['body'] ?? '';
		if ( ! $sent || false !== strpos( $body, 'Student Report Card' ) || false !== strpos( $body, 'certificate code' ) || false === strpos( $body, 'you graduated from Track A on December 20, 2026.' ) || ! isset( em_mailed( $id )['enrollment-certificate'] ) ) { return false; }
	}
	return true;
} );
em_test( 'the certificate asks for its track and day, and not for the Student Report Card', static function () {
	$template = WPCPM_Mail_Templates::get( 'enrollment-certificate' );
	return array( 'track_name', 'graduation_date' ) === WPCPM_Mail_Templates::required( $template['placeholders'] ) && isset( $template['placeholders']['report_card_link'] );
} );

// ---- A Reopen that was refused does not silence the next close ----
em_test( 'a Reopen refused at the move and at shutdown does not silence the next close', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_age_stamps( $id, 100 );
	$name = WPCPM_Enrollments::lock_name( 61, '' );
	$held = WPCPM_Lock::take( $name, 300 );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'dropped_out', 'enrolled', 0 );
	do_action( 'shutdown' );
	WPCPM_Lock::release( $name, $held );
	em_hand_reopen( $id, 'dropped_out', 'enrolled', 200 );
	$kept = array_keys( em_mailed( $id ) );
	$GLOBALS['mails'] = array();
	$again = em_move( 'dropped_out', 'Withdrew' );
	$once  = 1 === count( em_notices( 'enrollment-withdrawn' ) ) && 1 === count( $GLOBALS['mails'] );
	do_action( 'shutdown' );
	$stamp = em_mailed( $id )['enrollment-withdrawn'] ?? array();
	return array( 'enrollment-welcome', 'enrollment-withdrawn' ) === $kept && true === $again && $once && 1 === count( $GLOBALS['mails'] ) && array( 'enrollment-welcome', 'enrollment-withdrawn' ) === array_keys( em_mailed( $id ) ) && 'site' === ( $stamp['by'] ?? '' ) && false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) && 1 === count( $GLOBALS['mails'] ) && array() === WPCPM_Enrollment_Emails::unsent();
} );
em_test( 'a Reopen whose stamps could not be taken off is told by the next close, once', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'No participation' );
	em_age_stamps( $id, 100 );
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED;
	$opened = em_move( 'enrolled' );
	$GLOBALS['meta_fails_key'] = '';
	em_reopen_time( 200 );
	$kept = array_keys( em_mailed( $id ) );
	$GLOBALS['mails'] = array();
	$again = em_move( 'dropped_out', 'No participation' );
	return true === $opened && array( 'enrollment-welcome', 'enrollment-dropped-out' ) === $kept && true === $again && 1 === count( em_notices( 'enrollment-dropped-out' ) ) && array( 'enrollment-welcome', 'enrollment-dropped-out' ) === array_keys( em_mailed( $id ) ) && array() === WPCPM_Enrollment_Emails::unsent();
} );
em_test( 'a stale stamp of another leaving notice is spent too when the close is of a different kind', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'not_moving_forward' );
	em_age_stamps( $id, 100 );
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED; em_move( 'enrolled' ); $GLOBALS['meta_fails_key'] = '';
	em_reopen_time( 200 );
	$GLOBALS['mails'] = array();
	em_move( 'dropped_out', 'Withdrew' );
	return 1 === count( em_notices( 'enrollment-withdrawn' ) ) && array( 'enrollment-welcome', 'enrollment-withdrawn' ) === array_keys( em_mailed( $id ) );
} );
em_test( 'a leaving stamp is kept when no Reopen came between two closes', static function () {
	$id = em_seed( array( 'state' => 'not_moving_forward', 'closed_from' => 'enrolled', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ), 'enrollment-not-moving-forward' => em_stamp( 'site' ) ) ) );
	foreach ( array( array( 'enrolled', 'not_moving_forward' ), array( 'dropped_out', 'not_moving_forward' ) ) as $pair ) {
		WPCPM_Institution_Audit::record_enrollment( array( 'kind' => WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, 'enrollment' => 'enrSITE0000000001', 'subject' => 'enrSITE0000000001', 'actor' => 0, 'ground' => WPCPM_Institution_Audit::GROUND_SYSTEM, 'data' => array( 'from' => $pair[0], 'to' => $pair[1], 'reason' => '' ) ) );
	}
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'dropped_out', 'not_moving_forward', 0 );
	return array() === $GLOBALS['mails'] && array( 'enrollment-welcome', 'enrollment-not-moving-forward' ) === array_keys( em_mailed( $id ) );
} );
em_test( 'the certificate stamp stays through a refused Reopen and the next close', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ), 'enrollment-certificate' => em_stamp( 'before' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED; em_move( 'enrolled' ); $GLOBALS['meta_fails_key'] = '';
	em_move( 'dropped_out', 'Withdrew' );
	return isset( em_mailed( $id )['enrollment-certificate'] ) && 'before' === em_mailed( $id )['enrollment-certificate']['by'];
} );

// ---- A student is never told of the same leaving twice ----
em_test( 'a duplicate move after a second close that followed two refused Reopens sends nothing more', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_age_stamps( $id, 100 );
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED;
	em_move( 'enrolled' );
	em_reopen_time( 200 );
	$GLOBALS['meta_fails_key'] = '';
	$GLOBALS['mails'] = array();
	em_move( 'dropped_out', 'Withdrew' );
	$after_close = count( $GLOBALS['mails'] );
	em_age_stamps( $id, 300 );
	$GLOBALS['mails'] = array();
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	do_action( 'shutdown' );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return 1 === $after_close && array() === $GLOBALS['mails'] && 300 === ( em_mailed( $id )['enrollment-withdrawn']['at'] ?? 0 );
} );
em_test( 'a Reopen refused twice and a second close mail once, and a repeat of the move changes nothing', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_age_stamps( $id, 100 );
	$GLOBALS['meta_fails_key'] = WPCPM_Enrollments::META_MAILED;
	em_move( 'enrolled' );
	em_move( 'dropped_out', 'Withdrew' );
	em_move( 'enrolled' );
	em_reopen_time( 200 );
	$GLOBALS['meta_fails_key'] = '';
	$GLOBALS['mails'] = array();
	em_move( 'dropped_out', 'Withdrew' );
	$once = 1 === count( $GLOBALS['mails'] );
	$stamp = em_mailed( $id )['enrollment-withdrawn']['at'] ?? 0;
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return $once && $stamp > 200 && 1 === count( $GLOBALS['mails'] ) && $stamp === ( em_mailed( $id )['enrollment-withdrawn']['at'] ?? 0 );
} );
em_test( 'a Reopen taken, a second close and a duplicate of its move mail once for each close', static function () {
	$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_move( 'enrolled' );
	em_reopen_time( 200 );
	$mid = array_keys( em_mailed( $id ) );
	em_move( 'dropped_out', 'Withdrew' );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	do_action( 'shutdown' );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return array( 'enrollment-welcome' ) === $mid && 2 === count( em_notices( 'enrollment-withdrawn' ) ) && 2 === count( $GLOBALS['mails'] );
} );
foreach ( array( 'missing' => null, 'unreadable' => 'abc', 'zero' => 0, 'negative' => -1, 'fraction' => 1.5, 'fraction text' => '1.5', 'boolean' => true, 'array' => array( 1 ) ) as $label => $at ) {
	em_test( "a leaving stamp with invalid time ($label) prevents a duplicate after a second close", static function () use ( $at ) {
		$id = em_seed( array( 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
		$first = em_move( 'dropped_out', 'Withdrew' );
		$opened = em_move( 'enrolled' );
		em_reopen_time( 200 );
		$cleared = array( 'enrollment-welcome' ) === array_keys( em_mailed( $id ) );
		$GLOBALS['mails'] = array();
		$second = em_move( 'dropped_out', 'Withdrew' );
		$once = count( em_notices( 'enrollment-withdrawn' ) );
		$stamps = em_mailed( $id );
		if ( null === $at ) {
			unset( $stamps['enrollment-withdrawn']['at'] );
		} else {
			$stamps['enrollment-withdrawn']['at'] = $at;
		}
		update_post_meta( $id, WPCPM_Enrollments::META_MAILED, $stamps );
		WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
		do_action( 'shutdown' );
		WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
		return true === $first && true === $opened && $cleared && true === $second && 1 === $once && 1 === count( $GLOBALS['mails'] ) && $stamps === em_mailed( $id ) && array() === WPCPM_Enrollment_Emails::unsent();
	} );
}
em_test( 'a leaving stamp made in the same second as the Reopen is not spent', static function () {
	$id = em_seed( array( 'state' => 'enrolled' ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_age_stamps( $id, 200 );
	em_hand_reopen( $id, 'dropped_out', 'enrolled', 200 );
	em_hand_close( $id, 'dropped_out', 'Withdrew' );
	$GLOBALS['mails'] = array();
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return array() === $GLOBALS['mails'] && 200 === ( em_mailed( $id )['enrollment-withdrawn']['at'] ?? 0 );
} );

em_test( 'only the move of a close looks for a stamp of a close before, and the newest Reopen is the one that counts', static function () {
	$id = em_seed( array( 'state' => 'enrolled' ) );
	em_move( 'dropped_out', 'Withdrew' );
	em_age_stamps( $id, 150 );
	em_hand_reopen( $id, 'dropped_out', 'enrolled', 100 );
	em_hand_close( $id, 'dropped_out', 'Withdrew' );
	$GLOBALS['mails'] = array();
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	$older_only = array() === $GLOBALS['mails'];
	em_hand_reopen( $id, 'dropped_out', 'enrolled', 200 );
	em_hand_close( $id, 'dropped_out', 'Withdrew' );
	$held = false === WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ) && array() === $GLOBALS['mails'] && 150 === ( em_mailed( $id )['enrollment-withdrawn']['at'] ?? 0 );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return $older_only && $held && 1 === count( $GLOBALS['mails'] );
} );

// ---- A Reopen takes the leaving stamps and nothing else ----
em_test( 'a Reopen leaves every other stamp, the registration one included', static function () {
	$all = array();
	foreach ( array( 'enrollment-welcome', 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn', 'enrollment-certificate', 'enrollment-registered', 'enrollment-welcome-track-a' ) as $key ) { $all[ $key ] = em_stamp( 'site' ); }
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew', 'closed_from' => 'enrolled', 'mailed' => $all ) );
	em_move( 'enrolled' );
	return array( 'enrollment-welcome', 'enrollment-certificate', 'enrollment-registered', 'enrollment-welcome-track-a' ) === array_keys( em_mailed( $id ) );
} );
em_test( 'a Reopen to Paused lets a second leaving be told', static function () {
	$id = em_seed( array( 'state' => 'paused', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ) ) ) );
	em_move( 'dropped_out', 'Withdrew' );
	$opened = em_move( 'paused' );
	$after  = array_keys( em_mailed( $id ) );
	em_move( 'dropped_out', 'Withdrew' );
	return true === $opened && array( 'enrollment-welcome' ) === $after && 2 === count( em_notices( 'enrollment-withdrawn' ) );
} );
em_test( 'a Reopen to Pending takes the leaving stamps and keeps the certificate stamp', static function () {
	$id = em_seed( array( 'state' => 'pending', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ), 'enrollment-dropped-out' => em_stamp( 'before' ), 'enrollment-withdrawn' => em_stamp( 'before' ) ) ) );
	em_move( 'graduated' );
	$certificate = isset( em_mailed( $id )['enrollment-certificate'] );
	$opened      = em_move( 'pending' );
	return true === $opened && $certificate && array( 'enrollment-welcome', 'enrollment-certificate' ) === array_keys( em_mailed( $id ) );
} );
em_test( 'a Reopen asked late, once the enrollment is closed again, takes no stamp', static function () {
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew', 'closed_from' => 'enrolled', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'site' ), 'enrollment-withdrawn' => em_stamp( 'site' ) ) ) );
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'dropped_out', 'enrolled', 0 );
	return array( 'enrollment-welcome', 'enrollment-withdrawn' ) === array_keys( em_mailed( $id ) ) && array() === $GLOBALS['mails'];
} );

// ---- Both notices decide from what is read under the lock ----
em_test( 'the leaving notice follows the state and the reason read under its lock', static function () {
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew', 'closed_from' => 'enrolled' ) );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { update_post_meta( $id, WPCPM_Enrollments::META_STATE, 'enrolled' ); };
	$left = WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	if ( false !== $left || array() !== $GLOBALS['mails'] ) { return false; }
	em_reset();
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew', 'closed_from' => 'enrolled' ) );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { update_post_meta( $id, WPCPM_Enrollments::META_REASON, 'No participation' ); };
	$sent = WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	return true === $sent && 1 === count( em_notices( 'enrollment-dropped-out' ) ) && array() === em_notices( 'enrollment-withdrawn' ) && isset( em_mailed( $id )['enrollment-dropped-out'] );
} );
em_test( 'the certificate follows the state read under its lock', static function () {
	$id = em_seed( array( 'state' => 'graduated', 'closed_from' => 'enrolled' ) );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { update_post_meta( $id, WPCPM_Enrollments::META_STATE, 'enrolled' ); };
	$answer = WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' );
	return false === $answer && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'a notice made for a move keeps its lock during a sixty second send', static function () {
	em_seed( array( 'state' => 'dropped_out', 'reason' => 'Withdrew' ) ); $other = null;
	$GLOBALS['mail_hook'] = static function () use ( &$other ) {
		$name = WPCPM_Enrollments::lock_name( 61, '' ); $token = $GLOBALS['opts'][ $name ]; $aged = (string) ( (int) $token - 60 ); $GLOBALS['opts'][ $name ] = $aged;
		try { $other = wpcpm_test_other_request( static function () { return WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' ); } ); }
		finally { if ( ( $GLOBALS['opts'][ $name ] ?? null ) === $aged ) { $GLOBALS['opts'][ $name ] = $token; } }
	};
	WPCPM_Enrollment_Emails::on_moved( 'enrSITE0000000001', 'enrolled', 'dropped_out', 0 );
	return is_wp_error( $other ) && 'wpcpm_person_locked' === $other->get_error_code() && 1 === count( $GLOBALS['mails'] );
} );

// ---- The lists read what they need and no more ----
function em_sixty() {
	$stamps = array();
	foreach ( array( 'enrollment-welcome', 'enrollment-not-moving-forward', 'enrollment-withdrawn', 'enrollment-certificate' ) as $key ) { $stamps[ $key ] = em_stamp( 'site' ); }
	$states = array( 'enrolled', 'paused', 'pending', 'dropped_out', 'not_moving_forward', 'graduated' );
	for ( $i = 1; $i <= 60; $i++ ) {
		$state = $states[ $i % 6 ];
		em_seed( array( 'key' => sprintf( 'enrSITE%010d', $i ), 'user_id' => 0, 'email' => "s$i@example.org", 'state' => $state, 'mentor' => '', 'reason' => 'dropped_out' === $state ? 'Withdrew' : '', 'answers' => array( 'q1' => 'A long answer ' . $i ), 'mailed' => $stamps ) );
	}
}
em_test( 'with sixty enrollments and none listed the lists read four meta rows of each and no answer', static function () {
	em_sixty();
	em_reads_clear(); $GLOBALS['calls'] = array(); $GLOBALS['wpdb']->meta_selects = array();
	$d = WPCPM_Enrollment_Emails::doubtful(); $u = WPCPM_Enrollment_Emails::unsent();
	$selects = $GLOBALS['wpdb']->meta_selects;
	$four    = array( WPCPM_Enrollments::META_KEY, WPCPM_Enrollments::META_STATE, WPCPM_Enrollments::META_REASON, WPCPM_Enrollments::META_MAILED );
	$answers = 0;
	foreach ( $GLOBALS['reads'] as $read ) { if ( WPCPM_Enrollments::META_ANSWERS === ( $read[1] ?? '' ) ) { ++$answers; } }
	return array() === $d && array() === $u && 2 === count( $selects ) && $four === $selects[0]['keys'] && $four === $selects[1]['keys'] && 10 === count( $selects[0]['ids'] ) && 30 === count( $selects[1]['ids'] ) && array() === wpcpm_test_primed() && array() === $GLOBALS['reads'] && 0 === $answers && array() === $GLOBALS['wpdb']->unmodeled && 0 === array_sum( wpcpm_test_writes() );
} );
em_test( 'the lists ask for the posts with the post and meta caches off', static function () {
	em_sixty(); $GLOBALS['queries'] = array();
	WPCPM_Enrollment_Emails::doubtful(); WPCPM_Enrollment_Emails::unsent();
	foreach ( $GLOBALS['queries'] as $query ) {
		if ( 'ids' !== $query['fields'] || false !== $query['update_post_meta_cache'] || false !== $query['cache_results'] ) { return false; }
	}
	return 2 === count( $GLOBALS['queries'] );
} );
em_test( 'the names are read for the enrollments listed alone, in one more statement', static function () {
	for ( $i = 1; $i <= 5; $i++ ) {
		em_seed( array( 'key' => sprintf( 'enrSITE%010d', $i ), 'name' => 'Student ' . $i, 'user_id' => 0, 'email' => "s$i@example.org", 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', $i > 2 ) ) ) );
	}
	em_reads_clear(); $GLOBALS['wpdb']->meta_selects = array();
	$got = WPCPM_Enrollment_Emails::doubtful(); $selects = $GLOBALS['wpdb']->meta_selects;
	return array( 'enrSITE0000000003' => array( 'name' => 'Student 3' ), 'enrSITE0000000004' => array( 'name' => 'Student 4' ), 'enrSITE0000000005' => array( 'name' => 'Student 5' ) ) === $got && 2 === count( $selects ) && 5 === count( $selects[0]['ids'] ) && array( WPCPM_Enrollments::META_NAME, WPCPM_Enrollments::META_EMAIL, WPCPM_Enrollments::META_USERNAME ) === $selects[1]['keys'] && 3 === count( $selects[1]['ids'] ) && array() === $GLOBALS['reads'];
} );
em_test( 'a list with a padded key or no valid key is read as the store reads it', static function () {
	$id = em_seed( array( 'key' => 'enrSITE0000000001', 'user_id' => 0, 'email' => 's1@example.org', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	update_post_meta( $id, WPCPM_Enrollments::META_STATE, ' enrolled ' );
	$other = em_seed( array( 'key' => 'enrSITE0000000002', 'user_id' => 0, 'email' => 's2@example.org', 'mentor' => '', 'mailed' => array( 'enrollment-welcome' => em_stamp( 'before', true ) ) ) );
	update_post_meta( $other, WPCPM_Enrollments::META_KEY, 'not a key' );
	return array() === WPCPM_Enrollment_Emails::doubtful();
} );

em_test( 'the unsent list decides from the first stored reason when the key has two values', static function () {
	$id = em_seed( array( 'name' => 'Student One', 'state' => 'dropped_out', 'reason' => 'Withdrew' ) );
	add_post_meta( $id, WPCPM_Enrollments::META_REASON, 'No participation' );
	return array( 'Withdrew', 'No participation' ) === get_post_meta( $id, WPCPM_Enrollments::META_REASON ) && array( 'enrSITE0000000001' => array( 'name' => 'Student One', 'email' => 'enrollment-withdrawn' ) ) === WPCPM_Enrollment_Emails::unsent();
} );
em_test( 'the unsent list excludes a dropped out enrollment holding only a withdrawn stamp', static function () {
	$id = em_seed( array( 'state' => 'dropped_out', 'reason' => 'No participation', 'mailed' => array( 'enrollment-withdrawn' => em_stamp( 'site' ) ) ) );
	return array( 'enrollment-withdrawn' ) === array_keys( em_mailed( $id ) ) && array() === WPCPM_Enrollment_Emails::unsent();
} );


if ( ! class_exists( 'WPCPM_Institution_Areas' ) ) {
	class WPCPM_Institution_Areas {
		public static function administrator_for( $country ) {
			$GLOBALS['area_calls'][] = $country;
			$id = $GLOBALS['area_accounts'][ $country ] ?? 0;
			return in_array( $id, array( 7, 8 ), true ) ? $id : 0;
		}
	}
}
if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	/** What a school's record on the site holds, its own Administrator among it: the assignment class that reads it is the real one. */
	class WPCPM_Institution_Record {
		public static function get( $key ) { return $GLOBALS['school_records'][ $key ] ?? array(); }
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
if ( ! class_exists( 'WPCPM_Institutions' ) ) {
	class WPCPM_Institutions {
		public static function managers() { return $GLOBALS['manager_accounts']; }
	}
}
if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	class WPCPM_Institution_Members {
		public static function members_of( $institution ) {
			$GLOBALS['member_calls'][] = $institution;
			return array( new WP_User( 91, 'Student B', 'member.one@school-a.example' ) );
		}
	}
}
if ( ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
	class WPCPM_Administrators_Dashboard {
		public static function view_url( $view = 'overview' ) { return add_query_arg( 'wpcpm_view', $view, home_url( '/administrators/' ) ); }
	}
}
function em_school_fixture() {
	$GLOBALS['schools'] = array(
		'recSCHOOLA0000001' => array( 'name' => ' School A ', 'country' => 'recCOUNTRY0000001', 'contact_email' => ' Contact@School-A.example ' ),
		'recSCHOOLB0000001' => array( 'name' => 'School B', 'country' => 'recCOUNTRY0000002', 'contact_email' => 'contact@school-b.example' ),
	);
	$GLOBALS['users'][7] = new WP_User( 7, 'Student B', ' Administrator.Seven@Example.org ' );
	$GLOBALS['users'][8] = new WP_User( 8, 'Student C', 'administrator.eight@example.org' );
	$GLOBALS['area_accounts'] = array( 'recCOUNTRY0000001' => 7 );
	$GLOBALS['school_records'] = array();
	$GLOBALS['administrators'] = array( 7, 8 );
	$GLOBALS['manager_accounts'] = array( $GLOBALS['users'][7], $GLOBALS['users'][8] );
}
function em_registration( array $over = array() ) {
	return em_seed( array_merge( array( 'state' => 'registered', 'name' => 'Źdźbło Łąkowe', 'institution' => 'recSCHOOLA0000001', 'registration' => array( 'Requested track' => 'Track A' ) ), $over ) );
}
function em_registered() { return WPCPM_Enrollment_Emails::registered( 'enrSITE0000000001' ); }
function em_leaving_copies( array $over = array() ) {
	$id = em_seed( array_merge( array( 'state' => 'dropped_out', 'reason' => 'No participation', 'institution' => 'recSCHOOLA0000001', 'tutor' => array( 'email' => ' Tutor@Example.edu ' ) ), $over ) );
	WPCPM_Enrollment_Emails::leaving( 'enrSITE0000000001' );
	return em_copies( $GLOBALS['mails'][0] );
}

em_test( 'registration off action and direct send read nothing even frozen', static function () {
	em_school_fixture(); em_registration(); WPCPM_Settings::$on = false; em_frozen(); em_reads_clear();
	$GLOBALS['school_keys'] = array(); $GLOBALS['area_calls'] = array(); $GLOBALS['calls'] = array(); $GLOBALS['wpdb']->statements = array();
	em_made( 'enrSITE0000000001', 'registered', 'registration' );
	return false === em_registered() && array() === $GLOBALS['mails'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'] && array() === $GLOBALS['school_keys'] && array() === $GLOBALS['area_calls'] && array() === $GLOBALS['wpdb']->statements && 0 === array_sum( wpcpm_test_writes() );
} );
foreach ( array( 'enrollment-not-moving-forward', 'enrollment-dropped-out', 'enrollment-withdrawn' ) as $notice ) {
	em_test( $notice . ' copies exactly its school contact then tutor without members or mentor', static function () use ( $notice ) {
		em_school_fixture();
		$id = em_seed( array( 'institution' => 'recSCHOOLA0000001', 'tutor' => array( 'email' => ' Tutor@Example.edu ' ) ) );
		$record = WPCPM_Enrollments::get( $id );
		$list = WPCPM_Enrollment_Emails::recipients( $notice, $record );
		$state = 'enrollment-not-moving-forward' === $notice ? 'not_moving_forward' : 'dropped_out';
		em_move( $state, 'enrollment-withdrawn' === $notice ? 'Withdrew' : 'No participation' );
		return array( 'padure@example.org' ) === $list['to'] && array( 'contact@school-a.example', 'tutor@example.edu' ) === $list['cc'] && array( 'contact@school-a.example' ) === $list['school'] && '' === $list['mentor'] && array( 'Cc: contact@school-a.example, tutor@example.edu' ) === em_copies( $GLOBALS['mails'][0] ) && false !== strpos( $GLOBALS['mails'][0]['body'], 'School A' ) && false === strpos( implode( ', ', $GLOBALS['mails'][0]['headers'] ), 'school-b' ) && array() === $GLOBALS['member_calls'];
	} );
}
em_test( 'school contact equal to the student is never copied or named', static function () {
	em_school_fixture(); $GLOBALS['schools']['recSCHOOLA0000001']['contact_email'] = ' PADURE@EXAMPLE.ORG ';
	return array( 'Cc: tutor@example.edu' ) === em_leaving_copies() && false === strpos( $GLOBALS['mails'][0]['body'], 'School A' );
} );
em_test( 'invalid school contact leaves the tutor alone', static function () {
	em_school_fixture(); $GLOBALS['schools']['recSCHOOLA0000001']['contact_email'] = 'not an address';
	return array( 'Cc: tutor@example.edu' ) === em_leaving_copies();
} );
em_test( 'no institution copies the tutor alone and no tutor has no copy header', static function () {
	em_school_fixture();
	$with_tutor = em_leaving_copies( array( 'institution' => '' ) );
	em_reset();
	$without = em_leaving_copies( array( 'institution' => '', 'tutor' => array() ) );
	return array( 'Cc: tutor@example.edu' ) === $with_tutor && array() === $without;
} );
em_test( 'copy addresses are unique and never repeat the normalized to address', static function () {
	em_school_fixture(); $GLOBALS['users'][61]->user_email = ' PADURE@EXAMPLE.ORG ';
	$id = em_seed( array( 'institution' => 'recSCHOOLA0000001', 'tutor' => array( 'email' => ' CONTACT@SCHOOL-A.example ' ) ) );
	$record = WPCPM_Enrollments::get( $id ); $a = WPCPM_Enrollment_Emails::recipients( 'enrollment-dropped-out', $record );
	$record['tutor']['email'] = ' PADURE@EXAMPLE.ORG '; $b = WPCPM_Enrollment_Emails::recipients( 'enrollment-dropped-out', $record );
	$record['tutor']['email'] = 'invalid'; $c = WPCPM_Enrollment_Emails::recipients( 'enrollment-dropped-out', $record );
	return array( 'padure@example.org' ) === $a['to'] && array( 'contact@school-a.example' ) === $a['cc'] && $a['cc'] === $b['cc'] && $b['cc'] === $c['cc'];
} );
em_test( 'certificate copies the mentor alone and uses the mentor record first', static function () {
	em_school_fixture(); $id = em_seed( array( 'state' => 'graduated', 'institution' => 'recSCHOOLA0000001', 'tutor' => array( 'email' => 'tutor@example.edu' ) ) );
	$mentor_id = WPCPM_Mentor_Records::find_by_key( 'mntSITE0000000001' );
	$GLOBALS['posts'][ $mentor_id ]->post_author = '8';
	update_post_meta( $mentor_id, WPCPM_Mentor_Records::META_EMAIL, ' ZDZBLO@EXAMPLE.ORG ' );
	return true === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) && array( 'Cc: zdzblo@example.org' ) === em_copies( $GLOBALS['mails'][0] ) && false !== strpos( $GLOBALS['mails'][0]['body'], 'Źdźbło Łąkowe' ) && array() === $GLOBALS['member_calls'];
} );
em_test( 'certificate uses the mentor account when its record address is refused', static function () {
	em_school_fixture(); $id = em_seed( array( 'state' => 'graduated' ) );
	$mentor_id = WPCPM_Mentor_Records::find_by_key( 'mntSITE0000000001' );
	$GLOBALS['posts'][ $mentor_id ]->post_author = '8';
	update_post_meta( $mentor_id, WPCPM_Mentor_Records::META_EMAIL, 'invalid' );
	return true === WPCPM_Enrollment_Emails::certificate( 'enrSITE0000000001' ) && array( 'Cc: administrator.eight@example.org' ) === em_copies( $GLOBALS['mails'][0] );
} );
em_test( 'registration action routes once to the area Administrator with all values and stamp', static function () {
	em_school_fixture(); $id = em_registration(); em_made( 'enrSITE0000000001', 'registered', 'registration' );
	$mail = $GLOBALS['mails'][0] ?? array(); $stamp = em_mailed( $id )['enrollment-registered'] ?? array();
	em_made( 'enrSITE0000000001', 'registered', 'registration' );
	return 1 === count( $GLOBALS['mails'] ) && 'administrator.seven@example.org' === ( $mail['to'] ?? '' ) && array() === em_copies( $mail ) && false !== strpos( $mail['body'], 'Źdźbło Łąkowe' ) && false !== strpos( $mail['body'], 'School A' ) && false !== strpos( $mail['body'], 'Track A' ) && false !== strpos( $mail['body'], 'wpcpm_view=students' ) && false !== strpos( $mail['body'], 'wpcpm_enrollment=enrSITE0000000001' ) && array( 'recCOUNTRY0000001' ) === $GLOBALS['area_calls'] && array( 'at', 'by', 'id', 'owed' ) === array_keys( $stamp ) && $stamp['at'] > 0 && 'site' === $stamp['by'] && 'enrollment-registered' === $stamp['id'] && false === $stamp['owed'];
} );
em_test( 'a registration goes to the school\'s own Administrator, not to the one of its area, and the areas are not asked', static function () {
	em_school_fixture(); $GLOBALS['school_records'] = array( 'recSCHOOLA0000001' => array( 'assigned' => 8 ), 'recSCHOOLB0000001' => array( 'assigned' => 7 ) );
	$GLOBALS['area_calls'] = array(); $id = em_registration();
	return true === em_registered() && array( 'administrator.eight@example.org' ) === array_column( $GLOBALS['mails'], 'to' ) && array() === $GLOBALS['area_calls'] && isset( em_mailed( $id )['enrollment-registered'] );
} );
em_test( 'the school\'s own one is asked only while that account is an Administrator: else the area\'s, and with none of either every Administrator', static function () {
	em_school_fixture(); $GLOBALS['school_records'] = array( 'recSCHOOLA0000001' => array( 'assigned' => 8 ) ); $GLOBALS['administrators'] = array( 7 );
	$id = em_registration(); $record = WPCPM_Enrollments::get( $id );
	$to = static function () use ( $record ) { return WPCPM_Enrollment_Emails::recipients( 'enrollment-registered', $record )['to']; };
	$area = $to(); $GLOBALS['area_accounts'] = array(); $all = $to();
	$GLOBALS['administrators'] = array( 7, 8 ); $own = $to();
	$GLOBALS['school_records'] = array( 'recSCHOOLA0000001' => array( 'assigned' => 0 ) ); $nobody = $to();
	return array( 'administrator.seven@example.org' ) === $area && array( 'administrator.seven@example.org', 'administrator.eight@example.org' ) === $all && array( 'administrator.eight@example.org' ) === $own && $all === $nobody;
} );
em_test( 'the Administrator guide says the same: in the list of emails and under Choose who is emailed', static function () {
	$table = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/34-admin-operations.md' ); $steps = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/65-admin-steps-site.md' );
	return false !== strpos( $table, '| **New student registered** | The school\'s own Administrator, or its area\'s, or all |' ) && false !== strpos( $steps, 'A student registration has no list. It goes to the school\'s own Administrator, or, if it has none, to the one of its country or region. If there is neither, every Administrator gets it.' );
} );
em_test( 'the school\'s own Administrator with no usable address: the area\'s is asked next', static function () {
	em_school_fixture(); $GLOBALS['school_records'] = array( 'recSCHOOLA0000001' => array( 'assigned' => 8 ) ); $GLOBALS['users'][8]->user_email = 'invalid';
	em_registration();
	return true === em_registered() && array( 'administrator.seven@example.org' ) === array_column( $GLOBALS['mails'], 'to' );
} );
em_test( 'the notice of a registration says the track is what the student asked for', static function () {
	em_school_fixture(); em_registration(); em_registered();
	return false !== strpos( $GLOBALS['mails'][0]['body'] ?? '', "\n\nTrack the student asked for: Track A.\n\n" );
} );
em_test( 'a student who is not sure yet: the notice says so, and names no track', static function () {
	em_school_fixture(); em_registration( array( 'track' => '', 'registration' => array( 'Requested track' => 'Not sure yet' ) ) ); em_registered();
	$body = $GLOBALS['mails'][0]['body'] ?? '';
	return false !== strpos( $body, "\n\nTrack the student asked for: Not sure yet.\n\n" ) && false === strpos( $body, 'Track A' );
} );
em_test( 'a registration with no word about a track: the notice says none is on record', static function () {
	em_school_fixture(); em_registration( array( 'track' => '', 'registration' => array() ) ); em_registered();
	return false !== strpos( $GLOBALS['mails'][0]['body'] ?? '', "\n\nTrack the student asked for: Not recorded.\n\n" );
} );
em_test( 'an erased student who still waits for a decision: Administrators are not told of the registration, and nobody would be written to', static function () {
	em_school_fixture(); $id = em_registration();
	$before = WPCPM_Enrollment_Emails::recipients( 'enrollment-registered', WPCPM_Enrollments::get( $id ) );
	em_erase_student( $id );
	$sent = em_registered();
	return array( 'administrator.seven@example.org' ) === $before['to'] && false === $sent && array() === $GLOBALS['mails'] && array() === em_mailed( $id ) && array() === WPCPM_Enrollment_Emails::recipients( 'enrollment-registered', WPCPM_Enrollments::get( $id ) )['to'];
} );
em_test( 'registration with no area Administrator sends to every manager once per normalized address', static function () {
	em_school_fixture(); $GLOBALS['area_accounts'] = array(); $GLOBALS['manager_accounts'][] = new WP_User( 9, 'Student D', 'ADMINISTRATOR.SEVEN@EXAMPLE.ORG' ); $GLOBALS['manager_accounts'][] = new WP_User( 10, 'Student E', 'invalid' );
	$id = em_registration();
	return true === em_registered() && array( 'administrator.seven@example.org', 'administrator.eight@example.org' ) === array_column( $GLOBALS['mails'], 'to' ) && isset( em_mailed( $id )['enrollment-registered'] );
} );
em_test( 'registration with an unusable area address sends to the remaining Administrator once', static function () {
	em_school_fixture(); $GLOBALS['users'][7]->user_email = 'invalid';
	$GLOBALS['manager_accounts'][] = new WP_User( 9, 'Student D', ' ADMINISTRATOR.EIGHT@EXAMPLE.ORG ' );
	$id = em_registration();
	return true === em_registered() && array( 'administrator.eight@example.org' ) === array_column( $GLOBALS['mails'], 'to' ) && isset( em_mailed( $id )['enrollment-registered'] ) && false === em_registered();
} );
em_test( 'registration stamps when one manager refuses and another accepts', static function () {
	em_school_fixture(); $GLOBALS['area_accounts'] = array(); $GLOBALS['refuse_addresses'] = array( 'administrator.seven@example.org' );
	$id = em_registration();
	return true === em_registered() && 2 === count( $GLOBALS['mails'] ) && isset( em_mailed( $id )['enrollment-registered'] ) && false === em_registered();
} );
em_test( 'registration all refused leaves no stamp and can resume', static function () {
	em_school_fixture(); $id = em_registration(); $GLOBALS['accept_mail'] = false;
	$refused = em_registered(); $held = em_mailed( $id ); $GLOBALS['accept_mail'] = true;
	return em_error( $refused, 'wpcpm_mail_refused', 'The email could not be sent just now. Nothing was marked as sent.' ) && array() === $held && true === em_registered() && false === em_registered() && 2 === count( $GLOBALS['mails'] );
} );
em_test( 'registration action retries refused mail at shutdown and stamps only the accepted send', static function () {
	em_school_fixture(); $id = em_registration(); $GLOBALS['accept_mail'] = false;
	em_made( 'enrSITE0000000001', 'registered', 'registration' );
	$refused = 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
	$GLOBALS['calls'] = array(); $GLOBALS['accept_mail'] = true;
	do_action( 'shutdown' );
	$stamp = em_mailed( $id )['enrollment-registered'] ?? array();
	do_action( 'shutdown' );
	return $refused && 2 === count( $GLOBALS['mails'] ) && array( 'administrator.seven@example.org', 'administrator.seven@example.org' ) === array_column( $GLOBALS['mails'], 'to' ) && 1 === wpcpm_test_calls( 'update_post_meta' ) && 'site' === ( $stamp['by'] ?? '' ) && 'enrollment-registered' === ( $stamp['id'] ?? '' );
} );
em_test( 'registration action retries a held lock only once at shutdown', static function () {
	em_school_fixture(); $id = em_registration();
	$lock = WPCPM_Enrollments::lock_name( 61, '' ); $token = WPCPM_Lock::take( $lock, 30 );
	em_made( 'enrSITE0000000001', 'registered', 'registration' );
	$held = array() === $GLOBALS['mails'] && array() === em_mailed( $id );
	WPCPM_Lock::release( $lock, $token );
	$GLOBALS['accept_mail'] = false; do_action( 'shutdown' );
	$refused = 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
	$GLOBALS['accept_mail'] = true; do_action( 'shutdown' );
	return $held && $refused && 1 === count( $GLOBALS['mails'] ) && array() === em_mailed( $id );
} );
em_test( 'registration with no recipient returns the address refusal without a stamp', static function () {
	em_school_fixture(); $GLOBALS['area_accounts'] = array(); $GLOBALS['manager_accounts'] = array(); $id = em_registration();
	$answer = em_registered();
	return em_error( $answer, 'wpcpm_mail_address', 'No Administrators have an email address, so nothing was sent.' ) && array() === em_mailed( $id ) && array() === $GLOBALS['mails'];
} );
em_test( 'switch import administrator and empty sources stay quiet then frozen registration sends once', static function () {
	em_school_fixture(); $id = em_registration(); em_reads_clear();
	foreach ( array( 'switch', 'import', 'administrator', '' ) as $source ) { em_made( 'enrSITE0000000001', 'registered', $source ); }
	$quiet = array() === $GLOBALS['mails'] && array() === $GLOBALS['queries'] && array() === $GLOBALS['reads'];
	em_frozen();
	return $quiet && true === em_registered() && false === em_registered() && 1 === count( $GLOBALS['mails'] ) && isset( em_mailed( $id )['enrollment-registered'] );
} );
em_test( 'registration moved to enrolled is not owed', static function () {
	em_school_fixture(); $id = em_registration(); update_post_meta( $id, WPCPM_Enrollments::META_STATE, 'enrolled' );
	return false === em_registered() && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'registration holds the person lock and respects a concurrent accepted stamp', static function () {
	em_school_fixture(); $id = em_registration();
	$lock = WPCPM_Enrollments::lock_name( 61, '' ); $token = WPCPM_Lock::take( $lock, 30 );
	$answer = em_registered(); WPCPM_Lock::release( $lock, $token );
	if ( ! is_wp_error( $answer ) || 'wpcpm_person_locked' !== $answer->get_error_code() || array() !== em_mailed( $id ) || array() !== $GLOBALS['mails'] ) { return false; }
	wpcpm_test_new_request( true ); _prime_post_caches( array( $id ), true, true ); $other = null;
	$GLOBALS['wpdb']->take_hook = static function () use ( &$other ) { $other = wpcpm_test_other_request( static function () { return em_registered(); } ); };
	return false === em_registered() && true === $other && 1 === count( $GLOBALS['mails'] );
} );
em_test( 'registration refuses a holder whose address changes before the lock', static function () {
	em_school_fixture(); $id = em_registration( array( 'user_id' => 0, 'email' => 'student-a@example.org' ) );
	wpcpm_test_new_request( true ); WPCPM_Enrollments::get( $id );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { update_post_meta( $id, WPCPM_Enrollments::META_EMAIL, 'student-b@example.org' ); };
	$answer = em_registered();
	return is_wp_error( $answer ) && 'wpcpm_person_locked' === $answer->get_error_code() && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'registration removed before the lock sends nothing and leaves no stamp', static function () {
	em_school_fixture(); $id = em_registration();
	wpcpm_test_new_request( true ); _prime_post_caches( array( $id ), true, true );
	$GLOBALS['wpdb']->take_hook = static function () use ( $id ) { $GLOBALS['posts'][ $id ]->post_status = 'wpcpm_removed'; };
	$answer = em_registered();
	return false === $answer && array() === $GLOBALS['mails'] && array() === em_mailed( $id );
} );
em_test( 'registration reads by enrollment key for a holder without any registration read', static function () {
	em_school_fixture(); $id = em_registration( array( 'user_id' => 0, 'email' => 'student-a@example.org', 'registration' => 901, 'track' => '', 'institution' => '' ) );
	return true === em_registered() && 2 === count( $GLOBALS['mails'] ) && isset( em_mailed( $id )['enrollment-registered'] );
} );
em_test( 'notice subjects contain neither personal names nor addresses', static function () {
	em_school_fixture(); em_registration(); em_made( 'enrSITE0000000001', 'registered', 'registration' );
	if ( 1 !== count( $GLOBALS['mails'] ) ) { return false; }
	foreach ( array( 'Pădure', 'Źdźbło', 'School A', '@' ) as $private ) { if ( false !== strpos( $GLOBALS['mails'][0]['subject'], $private ) ) { return false; } }
	foreach ( array( array( 'dropped_out', 'No participation' ), array( 'not_moving_forward', '' ), array( 'dropped_out', 'Withdrew' ), array( 'graduated', '' ) ) as $pair ) {
		em_reset(); em_school_fixture(); em_close( $pair[0], $pair[1] );
		foreach ( $GLOBALS['mails'] as $mail ) {
			foreach ( array( 'Pădure', 'Źdźbło', 'School A', '@' ) as $private ) { if ( false !== strpos( $mail['subject'], $private ) ) { return false; } }
		}
	}
	return true;
} );


em_test( 'registration reads only its enrollment and writes only the accepted stamp', static function () {
	em_school_fixture(); $id = em_registration();
	wpcpm_test_new_request( true ); em_reads_clear(); $GLOBALS['calls'] = array(); $GLOBALS['wpdb']->statements = array(); $GLOBALS['school_keys'] = array();
	$sent = em_registered();
	return true === $sent && array( $id ) === array_values( array_unique( array_column( $GLOBALS['reads'], 0 ) ) ) && 1 === count( $GLOBALS['queries'] ) && WPCPM_Enrollments::META_KEY === $GLOBALS['queries'][0]['meta_key'] && array( 'wp_insert_post' => 0, 'wp_update_post' => 0, 'update_post_meta' => 1, 'add_post_meta' => 0, 'delete_post_meta' => 0 ) === wpcpm_test_writes() && array() === $GLOBALS['wpdb']->unmodeled;
} );
em_test( 'registration keeps even a damaged existing stamp without another notice', static function () {
	em_school_fixture(); $id = em_registration(); update_post_meta( $id, WPCPM_Enrollments::META_MAILED, array( 'enrollment-registered' => null ) );
	return false === em_registered() && array() === $GLOBALS['mails'];
} );
em_test( 'certificate omits invalid and self mentor addresses', static function () {
	em_school_fixture(); $id = em_seed( array( 'state' => 'graduated' ) ); $record = WPCPM_Enrollments::get( $id );
	$mentor_id = WPCPM_Mentor_Records::find_by_key( 'mntSITE0000000001' );
	$first = WPCPM_Enrollment_Emails::recipients( 'enrollment-certificate', $record );
	update_post_meta( $mentor_id, WPCPM_Mentor_Records::META_EMAIL, ' PADURE@EXAMPLE.ORG ' );
	$self = WPCPM_Enrollment_Emails::recipients( 'enrollment-certificate', $record );
	update_post_meta( $mentor_id, WPCPM_Mentor_Records::META_EMAIL, 'invalid' );
	$invalid = WPCPM_Enrollment_Emails::recipients( 'enrollment-certificate', $record );
	return array( 'zdzblo@example.org' ) === $first['cc'] && array() === $self['cc'] && '' === $self['mentor'] && array() === $invalid['cc'] && '' === $invalid['mentor'];
} );

em_test( 'switch mail entry points have only their intended callers', static function () {
	$callers = array( 'stamp_before' => array(), 'registered' => array() );
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes' ) ) as $file ) {
		if ( 'php' !== $file->getExtension() ) { continue; }
		$source = '';
		foreach ( token_get_all( file_get_contents( $file->getPathname() ) ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) { continue; }
			$source .= is_array( $token ) ? $token[1] : $token;
		}
		foreach ( $callers as $method => $files ) {
			// Since A46's fix the sender's own callback reaches registered() through follow_move( 'registered', ... ).
			if ( preg_match( '/(?:WPCPM_Enrollment_Emails|self)::' . $method . '\s*\(|self::follow_move\(\s*\'' . $method . '\'/', $source ) ) { $callers[ $method ][] = $file->getBasename(); }
		}
	}
	foreach ( $callers as &$files ) { sort( $files ); }
	return array( 'stamp_before' => array( 'class-wpcpm-people-switch.php' ), 'registered' => array( 'class-wpcpm-enrollment-emails.php', 'class-wpcpm-people-switch.php' ) ) === $callers;
} );

printf( "\n%d checks, %d failed\n", $total, $fails );
exit( $fails ? 1 : 0 );
