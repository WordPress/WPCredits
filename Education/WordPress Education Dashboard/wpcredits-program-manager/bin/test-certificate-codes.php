<?php
/**
 * WPCPM_Certificate_Codes: each track's certificate code, kept sealed, and who may read it.
 *
 * What each block pins, and why:
 *
 * - **Kept sealed.** `set()` trims the code and keeps it sealed by `WPCPM_Secret::seal_for_option()` in one option,
 *   track key => sealed code, autoload off; a key that is no live track's, an empty code and a seal that fails are
 *   refused, each with its sentence, and nothing is written.
 * - **What is missing, and what has no rule.** `missing()` lists the live tracks whose published definition holds a
 *   certificate rule and whose code is not kept; `unruled()` the live tracks with no rule while an enrollment of
 *   theirs holds an imported code of its own, read in one query of the enrollments.
 * - **The rule.** `rule_met()` asks the rule's questions (or the track's required ones) and, on a track with an
 *   hours target only, the rule's hours. A stored rule that asks for nothing is met by no enrollment: written past
 *   the check, it would otherwise give every student the code.
 * - **Who reads a code.** `for_enrollment()` answers it in the clear to the enrollment's own account and to an
 *   Administrator, once the code's day is set; to anybody else, ''. The sealed code and the day are read from the
 *   store, since the reader holds the code back.
 * - **The command.** `certificate_code <track>` reads the code from standard input alone: a code given as an
 *   argument or an option is refused, nothing read; no line it prints holds the code.
 * - **The day a rule is met.** `on_changed()`, hooked to `wpcpm_enrollment_changed`: with the setting off it reads
 *   the settings and nothing else; in site mode a change of the answers, the files or the hours that leaves the
 *   enrollment meeting its track's rule writes the day and the track into its graduation, once, by one patch of the
 *   store's, every other key kept; a day that is set is never moved or taken away; while frozen nothing is read of
 *   the enrollment or written. The graduation's own writer and the listener, in both orders on one enrollment, each
 *   keep what the other wrote.
 * - **The imported codes.** `compare_imported()` answers the enrollments whose own sealed code differs from the code
 *   kept for its track, by two keys, and writes nothing in any mode. `settle_imported()` is the writer the daily run
 *   calls: off it reads the settings alone; in site mode it drops each equal copy and answers three counts. Equal is
 *   equal to the letter. It asks the freeze afresh before each enrollment it would write, also for a freeze another
 *   request began after this one had read "not frozen"; after a frozen answer it writes nothing more, does not ask
 *   again and reads on, so the ones that differ and the ones it cannot judge are counted over the whole record.
 * - **A copy is dropped from a fresh read.** The run reads every enrollment at its start, and a request keeps its
 *   copy of a post's row and of its meta. Another request graduates the student, records the code's day, changes the
 *   code, moves the student to another track, removes the enrollment or gives it its student's account, between the
 *   run's read of an enrollment and its write: the run lets go of both copies, reads and judges again by the track as
 *   it is now, and writes what that read holds, under the lock of whose it is now, so nothing the other request wrote
 *   is lost. Two runs whose loops overlap drop each copy once.
 * - **A run's later steps read afresh.** After its loop, and also when a listener stops it, the run lets go of the
 *   copies it primed, reading nothing, so a later read in the same request sees what another request changed.
 * - **A dropped copy keeps its track.** The drop writes the track the copy was judged equal to when the graduation
 *   names none (no key, null or an empty text), so a student moved to another track later goes on reading the code
 *   they were given.
 * - **No code in the clear.** Every code here is an invented marker, `CODE-MARKER-` and a letter. No option, meta
 *   row, history row, answer or line printed holds one in the clear, a part of one, or a hash of one. A seal is in
 *   its own enrollment's graduation and nowhere else, and after a drop it is nowhere.
 * - **Off.** No file under `includes/` but this class names it, but the guard, which reads `missing()` and
 *   `unruled()` behind `class_exists()`, the command line, the Student Report Card and the daily run, each pinned
 *   to what it calls, so with the setting off nothing reaches a code but the guard and the command.
 *
 * The real `WPCPM_Secret` seals with the site key the stand-in options hold; the real track store, tracks index,
 * enrollments store, states, person's lock, history, people door, freeze, views and graduation read and write the
 * stand-in posts, meta and options table. Several requests are played in this one process: `new_request()` begins
 * each, letting go of what a request keeps, and `other_request()` plays one in the middle of another. A request can
 * keep its own copies of the options and of each post's row and meta, as WordPress does; another request's write is
 * then seen only by a read of the table.
 *
 * Run from the plugin root:  php bin/test-certificate-codes.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// ---- The stand-in site ----------------------------------------------------------------------

$GLOBALS['opts']          = array();
$GLOBALS['autoload']      = array();
$GLOBALS['opt_writes']    = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['pqueries']      = array();
$GLOBALS['primed']        = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['caps']          = array();
$GLOBALS['current_user']  = 0;
$GLOBALS['hooked']        = array();
$GLOBALS['fired']         = array();
$GLOBALS['opt_reads']     = array();
$GLOBALS['post_reads']    = array();
$GLOBALS['meta_reads']    = array();
$GLOBALS['meta_writes']   = array();
$GLOBALS['next_post']     = 90000;
$GLOBALS['seals']         = array();
$GLOBALS['depths']        = array();

// A request's own copies of the options, as WordPress keeps them, for the checks that turn them on: an option once
// read is answered from its copy until this request writes it, so another request's write, made straight into
// `$GLOBALS['opts']`, is seen only by a read of the table itself.
//
// And its own copy of each post's meta, kept the same way while the copies are on: taken whole when the posts are
// primed or at the first read of a post, let go when this request writes or deletes a meta row of that post (as core
// does) or asks for it with wp_cache_delete(), and never told of another request's write, which goes straight into
// `$GLOBALS['pmeta']`. Each time a post's meta is taken from the table its ID is kept in `meta_loads`.
//
// And its own copy of each post's row (its status and its author, which say whether an enrollment was removed and
// whose it is), kept the same way: taken when the posts are primed or at the first read of a post, let go when this
// request writes that post (wp_update_post(), which lets go of its meta too, as core's clean_post_cache() does) or
// asks for it with wp_cache_delete( ..., 'posts' ), and never told of another request's write, which goes straight
// into `$GLOBALS['posts']`. Each time a post's row is taken from the table its ID is kept in `post_loads`.
$GLOBALS['request_copies'] = false;
$GLOBALS['ocopies']        = array();
$GLOBALS['mcopies']        = array();
$GLOBALS['pcopies']        = array();
$GLOBALS['meta_loads']     = array();
$GLOBALS['post_loads']     = array();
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
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'post';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_author  = '0';
	public $post_content = '';
}

class WP_User {
	public $ID = 0;
	public function __construct( $id = 0 ) { $this->ID = (int) $id; }
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function wp_slash( $v ) { return $v; }
function wp_unslash( $v ) { return $v; }
function wp_json_encode( $v, $o = 0 ) { return json_encode( $v, $o ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_date( $format, $timestamp = null, $zone = null ) { return gmdate( $format, null === $timestamp ? time() : (int) $timestamp ); }
function add_action() { $GLOBALS['hooked'][] = func_get_args(); return true; }
function add_filter() { $GLOBALS['hooked'][] = func_get_args(); return true; }
/**
 * An action as core runs it: each callback hooked to it, in the order hooked, handed as many arguments as it asked
 * for. Every action fired is kept, and a check can play another request at that moment (`on_action`).
 */
function do_action( $hook, ...$args ) {
	$GLOBALS['fired'][] = array_merge( array( $hook ), $args );
	if ( isset( $GLOBALS['on_action'] ) && is_callable( $GLOBALS['on_action'] ) ) {
		call_user_func( $GLOBALS['on_action'], $hook, $args );
	}
	foreach ( $GLOBALS['hooked'] as $hooked ) {
		if ( $hook === $hooked[0] ) {
			call_user_func_array( $hooked[1], array_slice( $args, 0, isset( $hooked[3] ) ? (int) $hooked[3] : 1 ) );
		}
	}
}
function apply_filters( $tag, $value ) { return $value; }
function wp_hash( $data, $scheme = 'auth' ) { return hash_hmac( 'md5', $data, 'the salts of this suite' ); }
/** An option, every read kept; from the request's own copy while a check keeps copies. */
function get_option( $key, $fallback = false ) {
	$GLOBALS['opt_reads'][] = $key;
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		if ( ! array_key_exists( $key, $GLOBALS['ocopies'] ) ) {
			$GLOBALS['ocopies'][ $key ] = array_key_exists( $key, $GLOBALS['opts'] ) ? array( $GLOBALS['opts'][ $key ] ) : array();
		}
		return array() === $GLOBALS['ocopies'][ $key ] ? $fallback : $GLOBALS['ocopies'][ $key ][0];
	}
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $fallback;
}
function update_option( $key, $value, $autoload = null ) {
	// A write the database refuses, as core answers it: false, and nothing stored.
	if ( isset( $GLOBALS['refuse_option'] ) && $GLOBALS['refuse_option'] === $key ) {
		return false;
	}
	$GLOBALS['opt_writes'][]     = $key;
	$GLOBALS['opts'][ $key ]     = $value;
	$GLOBALS['ocopies'][ $key ]  = array( $value );
	$GLOBALS['autoload'][ $key ] = $autoload;
	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $key ]     = $value;
	$GLOBALS['ocopies'][ $key ]  = array( $value );
	$GLOBALS['autoload'][ $key ] = $autoload;
	return true;
}
function delete_option( $key ) {
	$GLOBALS['opt_writes'][]    = $key;
	$GLOBALS['ocopies'][ $key ] = array();
	unset( $GLOBALS['opts'][ $key ], $GLOBALS['autoload'][ $key ] );
	return true;
}
function get_current_user_id() { return (int) $GLOBALS['current_user']; }
function user_can( $user, $cap ) {
	$id = $user instanceof WP_User ? $user->ID : (int) $user;
	return isset( $GLOBALS['caps'][ $id ] ) && in_array( $cap, $GLOBALS['caps'][ $id ], true );
}
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) { $GLOBALS['post_statuses'][ $status ] = $args; }
/** A post's meta rows as the table holds them, every scalar a string, as the database gives one back. */
function table_meta( $id, $key ) {
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	return array_map(
		static function ( $value ) {
			return is_array( $value ) ? $value : ( null === $value ? '' : (string) $value );
		},
		$rows
	);
}
/** This request's copy of a post's meta, taken from the table when it holds none. */
function copy_meta( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['mcopies'] ) ) {
		$GLOBALS['meta_loads'][]         = (int) $id;
		$GLOBALS['mcopies'][ (int) $id ] = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	}
}
/** This request's copy of a post's row, taken from the table when it holds none: a copy, so the table's later writes stay out of it. */
function copy_post( $id ) {
	if ( ! array_key_exists( (int) $id, $GLOBALS['pcopies'] ) ) {
		$GLOBALS['post_loads'][]         = (int) $id;
		$GLOBALS['pcopies'][ (int) $id ] = isset( $GLOBALS['posts'][ (int) $id ] ) ? clone $GLOBALS['posts'][ (int) $id ] : null;
	}
}
/** Core's _prime_post_caches(): the posts' rows always, and their meta when asked, into the request's copies. */
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	$GLOBALS['primed'][] = array_values( array_map( 'intval', (array) $ids ) );
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		foreach ( (array) $ids as $id ) {
			copy_post( $id );
			if ( $update_meta_cache ) {
				copy_meta( $id );
			}
		}
	}
}
/** Core's wp_cache_delete(), as far as the copies kept here: a post's row, its meta, or an option. Every call is kept. */
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_deletes'][] = array( $key, $group );
	if ( 'posts' === $group ) {
		unset( $GLOBALS['pcopies'][ (int) $key ] );
	}
	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['mcopies'][ (int) $key ] );
	}
	if ( 'options' === $group ) {
		unset( $GLOBALS['ocopies'][ $key ] );
	}
	return true;
}
/** Core's list of the options known not to be there: `ocopies` holds that for each option itself, so the list is empty. */
function wp_cache_get( $key, $group = '', $force = false ) { return false; }
/** A post's row, every read kept: from the table, or from the request's own copy of it while it keeps copies. */
function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	$GLOBALS['post_reads'][] = (int) $id;
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		copy_post( $id );
		return null === $GLOBALS['pcopies'][ (int) $id ] ? null : clone $GLOBALS['pcopies'][ (int) $id ];
	}
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
function get_post_status( $id ) {
	$post = get_post( $id );
	return $post ? $post->post_status : false;
}
/**
 * Core's wp_update_post(), as far as the store uses it: a post's status or author written to the table, and this
 * request's copies of that post's row and meta let go, as core's clean_post_cache() does.
 */
function wp_update_post( $postarr, $wp_error = false ) {
	$id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return 0;
	}
	$post = clone $GLOBALS['posts'][ $id ];
	// The words too, as the insert keeps them: a history row's are written after its key.
	foreach ( array( 'post_status', 'post_author', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = 'post_author' === $field ? (string) (int) $postarr[ $field ] : $postarr[ $field ];
		}
	}
	$GLOBALS['posts'][ $id ] = $post;
	unset( $GLOBALS['pcopies'][ $id ], $GLOBALS['mcopies'][ $id ] );
	return $id;
}
function get_user_by( $field, $value ) { return false; }
/** A post written, as the history writes a row: the next free ID, its type, status, title, content and author. */
function wp_insert_post( $postarr, $wp_error = false ) {
	$id   = $GLOBALS['next_post']++;
	$post = new WP_Post();
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = $postarr[ $field ];
		}
	}
	$post->ID                = $id;
	$post->post_author       = isset( $postarr['post_author'] ) ? (string) (int) $postarr['post_author'] : '0';
	$GLOBALS['posts'][ $id ] = $post;
	return $id;
}
function get_userdata( $id ) { return 402 === (int) $id ? (object) array( 'ID' => 402, 'user_email' => '' ) : false; }
function get_users( $args = array() ) { return array(); }
function wp_next_scheduled( $hook, $args = array() ) { return false; }
function wp_schedule_single_event( $at, $hook, $args = array(), $wp_error = false ) { return true; }
function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['meta_writes'][] = array( (int) $id, $key );
	$had                      = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcopies'][ (int) $id ] );
	return $had;
}
/** A post's meta, every read kept: from the table, or from the request's own copy of that post while it keeps copies. */
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$GLOBALS['meta_reads'][] = array( (int) $id, $key );
	if ( ! empty( $GLOBALS['request_copies'] ) ) {
		copy_meta( $id );
		$rows = isset( $GLOBALS['mcopies'][ (int) $id ][ $key ] ) ? $GLOBALS['mcopies'][ (int) $id ][ $key ] : array();
		$rows = array_map(
			static function ( $value ) {
				return is_array( $value ) ? $value : ( null === $value ? '' : (string) $value );
			},
			$rows
		);
	} else {
		$rows = table_meta( $id, $key );
	}
	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}
	return $rows;
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['meta_writes'][]              = array( (int) $id, $key );
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	unset( $GLOBALS['mcopies'][ (int) $id ] );
	return true;
}

/**
 * A posts query as core answers the ones this class and the store make: by type, by status (a status nobody
 * registered is dropped from the list), by a meta key holding a value (compared without regard to case), or by a meta
 * key that exists when no value is given, or by the clauses of a meta query (a key holding a value, one of a list of
 * values with IN, or a day on or before the one asked with <=). Every query is recorded. A query reads the table,
 * past the request's own copies, and what it reads there is not counted among the reads of the code under test.
 */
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
		if ( isset( $args['meta_key'] ) ) {
			$have = table_meta( $post->ID, $args['meta_key'] );

			if ( ! array_key_exists( 'meta_value', $args ) ) {
				if ( array() === $have ) {
					continue;
				}
			} else {
				$match = false;
				foreach ( $have as $value ) {
					if ( is_scalar( $value ) && 0 === strcasecmp( (string) $value, (string) $args['meta_value'] ) ) {
						$match = true;
					}
				}
				if ( ! $match ) {
					continue;
				}
			}
		}
		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) {
				continue;
			}
			$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
			$held    = false;
			foreach ( table_meta( $post->ID, $clause['key'] ) as $value ) {
				if ( ! is_scalar( $value ) || '' === (string) $value ) {
					continue;
				}
				if ( 'IN' === $compare ) {
					$held = $held || in_array( (string) $value, array_map( 'strval', (array) $clause['value'] ), true );
				} elseif ( '<=' === $compare ) {
					$held = $held || strcmp( (string) $value, (string) $clause['value'] ) <= 0;
				} else {
					$held = $held || 0 === strcasecmp( (string) $value, (string) $clause['value'] );
				}
			}
			if ( ! $held ) {
				continue 2;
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

// The options table as the person's lock and the freeze's fresh read reach it, past every copy: `$GLOBALS['opts']`.
require_once __DIR__ . '/stubs/read-pipes.php';
require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/**
 * The same table, with two doors for the checks. `$GLOBALS['at_fresh_read']`, called with how many times the freeze's
 * row has been read afresh in this request, in the moment before each such read is answered: the writer asks that
 * read after it has read an enrollment and before it writes it, so the door is where another request is played
 * between the two. And `$GLOBALS['at_person_lock']`, called once, in the moment before the next person's lock is taken:
 * where the store has read the enrollment and is about to read it again under the lock and write it.
 */
class WPCPM_Test_Codes_Wpdb extends WPCPM_Test_Options_Wpdb {
	/** @var callable|null What happens where the lock of the codes is asked for. */
	public $before_code = null;

	public function query( $sql ) {
		if ( null !== $this->before_code && false !== strpos( (string) $sql, "VALUES ('wpcpm_certificate_codes_lock'" ) ) {
			call_user_func( $this->before_code );
		}
		if ( isset( $GLOBALS['at_person_lock'] ) && is_callable( $GLOBALS['at_person_lock'] ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) && false !== strpos( (string) $sql, "VALUES ('wpcpm_person_" ) ) {
			$door = $GLOBALS['at_person_lock'];
			unset( $GLOBALS['at_person_lock'] );
			$door();
		}
		return parent::query( $sql );
	}

	public function get_var( $sql ) {
		if ( false !== strpos( (string) $sql, "'wpcpm_people_freeze'" ) ) {
			$GLOBALS['fresh_asked'] = ( isset( $GLOBALS['fresh_asked'] ) ? (int) $GLOBALS['fresh_asked'] : 0 ) + 1;
			if ( isset( $GLOBALS['at_fresh_read'] ) && is_callable( $GLOBALS['at_fresh_read'] ) ) {
				call_user_func( $GLOBALS['at_fresh_read'], $GLOBALS['fresh_asked'] );
			}
		}
		return parent::get_var( $sql );
	}
}
$GLOBALS['wpdb'] = new WPCPM_Test_Codes_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-palette.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-definition.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-store.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';

WPCPM_Enrollments::register_post_status();

// ---- The tracks: three live ones, each a published track post and a compiled row -----------------

/** The published definitions, as the Track Builder stores them. */
function track_definition( $key, $label, $hours, array $questions, $certificate ) {
	$definition = array(
		'schema_version' => 1,
		'status'         => 'In ' . $label,
		'key'            => $key,
		'label'          => $label,
		'questions'      => $questions,
	);
	if ( null !== $hours ) {
		$definition['hours_target'] = $hours;
	}
	if ( null !== $certificate ) {
		$definition['certificate'] = $certificate;
	}
	return $definition;
}

/**
 * Put a live track on the site: its post, its published copy and its compiled row.
 *
 * @return int The track's post.
 */
function put_track( $post_id, $key, $label, $hours, array $questions, $certificate ) {
	$post                         = new WP_Post();
	$post->ID                     = $post_id;
	$post->post_type              = WPCPM_Track_Store::POST_TYPE;
	$post->post_status            = 'publish';
	$post->post_title             = $label;
	$GLOBALS['posts'][ $post_id ] = $post;
	$definition                   = track_definition( $key, $label, $hours, $questions, $certificate );

	$GLOBALS['pmeta'][ $post_id ][ WPCPM_Track_Store::META_PUBLISHED ]  = array( WPCPM_Track_Definition::encode( $definition ) );
	$GLOBALS['pmeta'][ $post_id ][ WPCPM_Track_Store::META_DEFINITION ] = array( WPCPM_Track_Definition::encode( $definition ) );

	$rows                      = get_option( WPCPM_Tracks::OPT_TRACKS, array() );
	$rows[ 'In ' . $label ]    = WPCPM_Track_Definition::row( $definition, $post_id );
	$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] = $rows;
	WPCPM_Tracks::flush();

	return $post_id;
}

/** Take a track out of the compiled index, as an unpublish does: it is no longer live. */
function drop_track( $label ) {
	$rows = get_option( WPCPM_Tracks::OPT_TRACKS, array() );
	unset( $rows[ 'In ' . $label ] );
	$GLOBALS['opts'][ WPCPM_Tracks::OPT_TRACKS ] = $rows;
	WPCPM_Tracks::flush();
}

$q = static function ( $required = false ) {
	return array(
		'type'     => 'text',
		'label'    => 'A question',
		'required' => $required,
	);
};

put_track( 901, 'track-a', 'Track A', 120, array( 'First answer' => $q(), 'Second answer' => $q(), 'Third answer' => $q( true ) ), array( 'questions' => array( 'First answer', 'Second answer' ), 'hours' => 120 ) );
put_track( 902, 'track-b', 'Pădure Înaltă', null, array( 'Only answer' => $q( true ), 'Other answer' => $q() ), array() );
put_track( 903, 'track-c', 'Track C', 40, array( 'C answer' => $q( true ) ), null );

// ---- The enrollments ------------------------------------------------------------------------

/**
 * Put an enrollment straight into the stand-in's tables, as the stores leave one.
 *
 * @return int The post.
 */
function put_enrollment( $post_id, $key, $user_id, $track, array $answers = array(), $hours = '', array $graduation = array(), $status = 'private' ) {
	$post                         = new WP_Post();
	$post->ID                     = $post_id;
	$post->post_type              = WPCPM_Enrollments::POST_TYPE;
	$post->post_status            = $status;
	$post->post_title             = $key;
	$post->post_author            = (string) $user_id;
	$GLOBALS['posts'][ $post_id ] = $post;

	$GLOBALS['pmeta'][ $post_id ] = array(
		WPCPM_Enrollments::META_KEY   => array( $key ),
		WPCPM_Enrollments::META_TRACK => array( $track ),
		WPCPM_Enrollments::META_STATE => array( 'enrolled' ),
	);
	if ( array() !== $answers ) {
		$GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_ANSWERS ] = array( $answers );
	}
	if ( '' !== $hours ) {
		$GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_HOURS ] = array( $hours );
	}
	if ( array() !== $graduation ) {
		$GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_GRADUATION ] = array( $graduation );
	}

	return $post_id;
}

/** Take every enrollment off the site. */
function no_enrollments() {
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( WPCPM_Enrollments::POST_TYPE === $post->post_type ) {
			unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
		}
	}
}

/** An enrollment as the reader answers it: the given fields, and no sealed code. */
function as_read( $post_id ) {
	$record = WPCPM_Enrollments::get( $post_id );
	if ( is_array( $record['graduation'] ) ) {
		unset( $record['graduation']['code'] );
	}
	return $record;
}

/** The enrollment queries recorded since the list was emptied. */
function enrollment_queries() {
	return count(
		array_filter(
			$GLOBALS['pqueries'],
			static function ( $args ) {
				return isset( $args['post_type'] ) && WPCPM_Enrollments::POST_TYPE === $args['post_type'];
			}
		)
	);
}

// ---- The mode, the freeze and what a request did ------------------------------------------------

/** Turn the setting on or off, the one way `WPCPM_People::on_site()` reads it. */
function set_on_site( $on ) {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'people_on_site' => (bool) $on );
}

/** Freeze the record, or lift the freeze, as the row the freeze keeps says it: a write straight into the table. */
function set_frozen( $on ) {
	if ( $on ) {
		$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time() - 600, 'until' => time() + 6600, 'by' => 0, 'moved' => 0 );
		return;
	}
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
}

/** What a request keeps and what is recorded of it: emptied at a new request, set aside while another is played. */
define( 'REQUEST_KEEPS', array( 'fired', 'opt_reads', 'post_reads', 'meta_reads', 'meta_writes', 'opt_writes', 'pqueries', 'primed', 'ocopies', 'mcopies', 'pcopies', 'meta_loads', 'post_loads', 'cache_deletes', 'depths' ) );

/**
 * A new request: nothing read, written or fired yet, no copy of an option or of a post's row or meta kept (kept from
 * here on when `$copies`), no other request waiting to be played, and what the freeze's class keeps for the rest of one
 * request, a freeze it saw afresh, gone.
 */
function new_request( $copies = false ) {
	foreach ( REQUEST_KEEPS as $kept ) {
		$GLOBALS[ $kept ] = array();
	}
	$GLOBALS['request_copies']   = (bool) $copies;
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['fresh_asked']      = 0;
	unset( $GLOBALS['on_action'], $GLOBALS['at_fresh_read'], $GLOBALS['at_person_lock'], $GLOBALS['wpdb_fail_read'] );
	Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();
}

/**
 * Play another request in the middle of this one. It has copies of its own, of the options and of the posts' rows and
 * meta; what it reads, writes and fires is not counted among this request's; no door of this request opens for it;
 * and what the freeze's class kept for this request is given back after it. What it wrote is in the tables.
 *
 * @param callable $work The other request.
 * @return mixed What it answered.
 */
function other_request( callable $work ) {
	$mine = array();
	foreach ( REQUEST_KEEPS as $kept ) {
		$mine[ $kept ] = $GLOBALS[ $kept ];
	}
	$doors      = array( isset( $GLOBALS['on_action'] ) ? $GLOBALS['on_action'] : null, isset( $GLOBALS['at_fresh_read'] ) ? $GLOBALS['at_fresh_read'] : null );
	$statements = $GLOBALS['wpdb']->statements;
	$asked      = $GLOBALS['fresh_asked'];
	$seen       = Closure::bind( static function () { return self::$seen_fresh; }, null, 'WPCPM_People_Freeze' )();

	unset( $GLOBALS['on_action'], $GLOBALS['at_fresh_read'] );
	$GLOBALS['ocopies'] = array();
	$GLOBALS['mcopies'] = array();
	$GLOBALS['pcopies'] = array();
	Closure::bind( static function () { self::$seen_fresh = null; }, null, 'WPCPM_People_Freeze' )();

	try {
		return $work();
	} finally {
		foreach ( $mine as $kept => $value ) {
			$GLOBALS[ $kept ] = $value;
		}
		$GLOBALS['on_action']        = $doors[0];
		$GLOBALS['at_fresh_read']    = $doors[1];
		$GLOBALS['wpdb']->statements = $statements;
		$GLOBALS['fresh_asked']      = $asked;
		Closure::bind( static function () use ( $seen ) { self::$seen_fresh = $seen; }, null, 'WPCPM_People_Freeze' )();
	}
}

/** An enrollment's state, as the table holds it. */
function state_of( $post_id ) {
	return isset( $GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_STATE ][0] ) ? $GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_STATE ][0] : null;
}

/** A code sealed as the fill seals one. Every seal made is kept, so the last checks can say where none of them is. */
function sealed( $code ) {
	$seal               = WPCPM_Secret::seal_for_option( $code );
	$GLOBALS['seals'][] = $seal;
	return $seal;
}

/**
 * Whether one of the given seals is anywhere it must not be: in an option, or in a meta row of any post but the
 * graduation of the enrollment `$own` (0 for no such row at all).
 *
 * @param string[] $seals The seals.
 * @param int      $own   The post whose graduation row may hold them.
 * @return string[] Where one was found, as `option <name>` or `meta <post> <key>`.
 */
function seals_elsewhere( array $seals, $own = 0 ) {
	$found = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		foreach ( $seals as $seal ) {
			if ( false !== strpos( serialize( $value ), $seal ) ) {
				$found[] = 'option ' . $name;
			}
		}
	}
	foreach ( $GLOBALS['pmeta'] as $id => $rows ) {
		foreach ( $rows as $key => $values ) {
			if ( (int) $id === (int) $own && WPCPM_Enrollments::META_GRADUATION === $key ) {
				continue;
			}
			foreach ( $seals as $seal ) {
				if ( false !== strpos( serialize( $values ), $seal ) ) {
					$found[] = 'meta ' . $id . ' ' . $key;
				}
			}
		}
	}
	return array_values( array_unique( $found ) );
}

/**
 * What a request wrote to post meta, apart: the rows of the enrollment `$post_id` by their keys, and for each other
 * post written its type and its keys in the order written.
 */
function meta_written( $post_id ) {
	$own    = array();
	$others = array();
	foreach ( $GLOBALS['meta_writes'] as $write ) {
		if ( (int) $write[0] === (int) $post_id ) {
			$own[] = $write[1];
			continue;
		}
		$type                              = isset( $GLOBALS['posts'][ $write[0] ] ) ? $GLOBALS['posts'][ $write[0] ]->post_type : 'no post';
		$others[ $write[0] ]['type']       = $type;
		$others[ $write[0] ]['keys'][]     = $write[1];
	}
	return array( $own, array_values( $others ) );
}

/** An enrollment's stored graduation, its keys in the order of their names, so a check reads every key it holds. */
function graduation_of( $post_id ) {
	$stored = isset( $GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_GRADUATION ][0] ) ? $GLOBALS['pmeta'][ $post_id ][ WPCPM_Enrollments::META_GRADUATION ][0] : null;
	if ( is_array( $stored ) ) {
		ksort( $stored );
	}
	return $stored;
}

/** Whether an enrollment's stored graduation holds a sealed code of its own. */
function holds_seal( $post_id ) {
	$stored = graduation_of( $post_id );
	return is_array( $stored ) && isset( $stored['code'] ) && '' !== $stored['code'];
}

/** The history rows about an enrollment, oldest first, each as its kind, actor, ground, message and data. */
function history_of( $key ) {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		$meta = isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array();
		if ( WPCPM_Institution_Audit::POST_TYPE !== $post->post_type || ! isset( $meta[ WPCPM_Institution_Audit::META_ENROLLMENT ][0] ) || $key !== $meta[ WPCPM_Institution_Audit::META_ENROLLMENT ][0] ) {
			continue;
		}
		$rows[ $id ] = array(
			$meta[ WPCPM_Institution_Audit::META_KIND ][0],
			(int) $meta[ WPCPM_Institution_Audit::META_ACTOR ][0],
			$meta[ WPCPM_Institution_Audit::META_GROUND ][0],
			$post->post_content,
			$meta[ WPCPM_Institution_Audit::META_DATA ][0],
		);
	}
	ksort( $rows );
	return array_values( $rows );
}

/** How deep in `WPCPM_People_Views::batch()` the code runs now. */
function batch_depth() {
	$depth = new ReflectionProperty( 'WPCPM_People_Views', 'batch_depth' );
	if ( PHP_VERSION_ID < 80100 ) {
		$depth->setAccessible( true );
	}
	return (int) $depth->getValue();
}

/**
 * Put the enrollments that hold an imported code, as the fill leaves them, each with a seal of its own, in place of
 * every enrollment there is. On `track-a`, whose kept code is the marker A: 5001 seals the same code, 5002 an older
 * one, 5003 holds a value that is no seal. On `track-c`, which keeps no code: 5004. With `$more`: 5005 holds no code;
 * 5006 is on `track-b` and its graduation names `track-a`, whose code it seals; 5007 seals an older code and is
 * removed; 5008 seals an older code and is read last.
 */
function put_imported( $more = false ) {
	no_enrollments();
	$given = array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' );
	put_enrollment( 5001, 'enrSITE0000000C01', 91, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 5002, 'enrSITE0000000C02', 92, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
	put_enrollment( 5003, 'enrSITE0000000C03', 93, 'track-a', array(), '', $given + array( 'code' => 'bm90IHNlYWxlZA==' ) );
	put_enrollment( 5004, 'enrSITE0000000C04', 94, 'track-c', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-C' ) ) );
	if ( ! $more ) {
		return;
	}
	put_enrollment( 5005, 'enrSITE0000000C05', 95, 'track-a', array(), '', $given );
	put_enrollment( 5006, 'enrSITE0000000C06', 96, 'track-b', array(), '', array( 'date' => '2026-06-30', 'track' => 'track-a', 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 5007, 'enrSITE0000000C07', 97, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ), WPCPM_People_Keys::STATUS_REMOVED );
	put_enrollment( 5008, 'enrSITE0000000C08', 98, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
}

/**
 * Seven imported enrollments for the checks of the freeze, in place of every enrollment there is, in post order on
 * `track-a`: 7101 differs, 7102 equal, 7103 no seal that opens, 7104 equal, 7105 differs, 7106 equal; and 7107 on
 * `track-c`, which keeps no code. The whole truth: three equal, two that differ, two that cannot be judged.
 */
function put_freeze_scene() {
	no_enrollments();
	$given = array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' );
	put_enrollment( 7101, 'enrSITE0000000Z01', 311, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
	put_enrollment( 7102, 'enrSITE0000000Z02', 312, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 7103, 'enrSITE0000000Z03', 313, 'track-a', array(), '', $given + array( 'code' => 'bm90IHNlYWxlZA==' ) );
	put_enrollment( 7104, 'enrSITE0000000Z04', 314, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 7105, 'enrSITE0000000Z05', 315, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
	put_enrollment( 7106, 'enrSITE0000000Z06', 316, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 7107, 'enrSITE0000000Z07', 317, 'track-c', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-C' ) ) );
}

/** Which of the seven still hold a seal of their own, as seven digits in post order. */
function seals_held() {
	$out = '';
	foreach ( array( 7101, 7102, 7103, 7104, 7105, 7106, 7107 ) as $id ) {
		$out .= holds_seal( $id ) ? '1' : '0';
	}
	return $out;
}

/** What a run lets go of after its loop: the copies of each enrollment it primed, its meta and its row, in post order. */
function let_go_after( array $ids ) {
	$out = array();
	foreach ( $ids as $id ) {
		$out[] = array( $id, 'post_meta' );
		$out[] = array( $id, 'posts' );
	}
	return $out;
}

/**
 * What one drop lets go of, in order: the drop's own let-go before its fresh read, meta then row, and the store's
 * writer's, row then meta, before its first read and again under the person's lock.
 */
function let_go_drop( $id ) {
	return array( array( $id, 'post_meta' ), array( $id, 'posts' ), array( $id, 'posts' ), array( $id, 'post_meta' ), array( $id, 'posts' ), array( $id, 'post_meta' ) );
}

/** The persons' locks this request took, in the order taken, by their names. */
function locks_taken() {
	$names = array();
	foreach ( $GLOBALS['wpdb']->statements as $statement ) {
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('(wpcpm_person_[^']+)'/", $statement, $found ) ) {
			$names[] = $found[1];
		}
	}
	return $names;
}

/** The actions this request fired, each as its hook, its key and the fields it names. */
function fired_by_key() {
	return array_map(
		static function ( $fired ) {
			return array( $fired[0], $fired[1], is_array( $fired[2] ) ? array_keys( $fired[2] ) : $fired[2] );
		},
		$GLOBALS['fired']
	);
}

/** How many times this request read the freeze's row afresh. */
function fresh_reads() {
	return count( array_keys( $GLOBALS['wpdb']->statements, "SELECT option_value FROM wp_options WHERE option_name = 'wpcpm_people_freeze'", true ) );
}

/**
 * Five imported enrollments for the checks of a write made by another request while the run goes, in place of every
 * enrollment there is, all on `track-a` and none graduated: 7201 seals an older code; 7202 seals the track's code,
 * holds a day and meets the rule; 7203 holds no code; 7204 seals the track's code, holds no day and has one of the two
 * columns answered; 7205 seals the track's code and holds no day and no answer. The run reads the freeze's row afresh
 * before it writes 7202 (the first time), 7204 (the second) and 7205 (the third).
 */
function put_race_scene() {
	no_enrollments();
	put_enrollment( 7201, 'enrSITE0000000Y01', 321, 'track-a', array(), '', array( 'date' => '', 'code_date' => '', 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
	put_enrollment( 7202, 'enrSITE0000000Y02', 322, 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '120', array( 'date' => '', 'code_date' => '2026-05-05', 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 7203, 'enrSITE0000000Y03', 323, 'track-a', array(), '', array( 'date' => '', 'code_date' => '' ) );
	put_enrollment( 7204, 'enrSITE0000000Y04', 324, 'track-a', array( 'First answer' => 'Yes' ), '120', array( 'date' => '', 'code_date' => '', 'code' => sealed( 'CODE-MARKER-A' ) ) );
	put_enrollment( 7205, 'enrSITE0000000Y05', 325, 'track-a', array(), '', array( 'date' => '', 'code_date' => '', 'code' => sealed( 'CODE-MARKER-A' ) ) );
}

// ---- The command, in a process of its own ----------------------------------------------------

// `php bin/test-certificate-codes.php child-code <case> [<arg> ...]`, the code piped on standard input, as an operator
// runs it. It prints what the command said, whether it ended in an error, whether it left standard input unread, and
// what the option holds, as JSON: never the code, only whether the kept value is sealed and opens to the marker.
if ( isset( $argv[1] ) && 'child-code' === $argv[1] ) {
	class WP_CLI {
		public static function log( $text ) { $GLOBALS['cli'][] = array( 'log', (string) $text ); }
		public static function success( $text ) { $GLOBALS['cli'][] = array( 'success', (string) $text ); }
		public static function warning( $text ) { $GLOBALS['cli'][] = array( 'warning', (string) $text ); }
		// WP-CLI's `prompt` setting, on in the case `prompt`, as `--prompt` turns it on.
		public static function get_config( $key = null ) { return 'prompt' === $key && 'prompt' === ( $GLOBALS['argv'][2] ?? '' ); }
		public static function error( $text ) {
			$GLOBALS['cli'][] = array( 'error', (string) $text );
			throw new RuntimeException( 'stopped' );
		}
	}

	$GLOBALS['cli'] = array();
	$case           = (string) ( $argv[2] ?? '' );

	if ( 'again' === $case ) {
		WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-Z' );
	}

	$before = isset( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ) ? $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] : null;
	$ended  = 'ok';

	try {
		$positional = array();
		$flags      = array();

		foreach ( array_slice( $argv, 3 ) as $arg ) {
			if ( 0 === strpos( $arg, '--' ) ) {
				$parts              = explode( '=', substr( $arg, 2 ), 2 );
				$flags[ $parts[0] ] = isset( $parts[1] ) ? $parts[1] : true;
			} else {
				$positional[] = $arg;
			}
		}

		WPCPM_Certificate_Codes::command( $positional, $flags );
	} catch ( RuntimeException $stopped ) {
		$ended = 'error';
	}

	$kept = isset( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ) ? $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] : null;
	$left = file_get_contents( 'php://stdin' );

	echo json_encode(
		array(
			'cli'      => $GLOBALS['cli'],
			'ended'    => $ended,
			'unread'   => '' !== $left,
			'changed'  => $kept !== $before,
			'clear'    => false !== strpos( serialize( $GLOBALS['opts'] ), 'CODE-MARKER' ),
			'autoload' => $GLOBALS['autoload'][ WPCPM_Certificate_Codes::OPT ] ?? 'none',
			'opens_to' => null === $kept ? 'nothing' : ( WPCPM_Secret::unseal_from_option( $kept ) === 'CODE-MARKER-A' ? 'the piped marker' : 'another value' ),
		),
		JSON_UNESCAPED_UNICODE
	);

	exit( 'ok' === $ended ? 0 : 1 );
}

/**
 * Run the command in a process of its own, the code piped on its standard input.
 *
 * @param string $case  `fresh`, or `again` for a site whose `track-a` already holds a code.
 * @param string $input What is piped.
 * @param array  $args  The command's arguments, as typed.
 * @return array What the child printed, its exit status and its raw output.
 */
function run_code_command( $case, $input, array $args ) {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-code ' . escapeshellarg( $case );

	foreach ( $args as $arg ) {
		$command .= ' ' . escapeshellarg( $arg );
	}

	$process = proc_open( $command, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	fwrite( $pipes[0], $input );
	fclose( $pipes[0] );
	// Both streams are read as they come (bin/stubs/read-pipes.php): read one to its end first, and a
	// process that fills the other pipe waits for ever.
	list( $out, $err ) = wpcpm_test_read_pipes( $pipes[1], $pipes[2] );
	$status = proc_close( $process );
	$answer = json_decode( (string) $out, true );

	return ( is_array( $answer ) ? $answer : array() ) + array(
		'status' => $status,
		'raw'    => $out . $err,
	);
}

// ---- The checks ---------------------------------------------------------------------------

$fails = 0;
$total = 0;

// Everything the suite prints is kept too, so the last check can search it for a code in the clear.
$GLOBALS['printed'] = '';
ob_start(
	static function ( $text ) {
		$GLOBALS['printed'] .= $text;
		return $text;
	},
	1
);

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

/** A refusal as code and sentence, or what came back. */
function refusal( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

echo "=== The class ===\n";

ck( 'the option is wpcpm_certificate_codes', WPCPM_Certificate_Codes::OPT, 'wpcpm_certificate_codes' );
WPCPM_Certificate_Codes::init();
ck( 'init() adds one action and nothing else: on_changed() on wpcpm_enrollment_changed, with its three arguments', $GLOBALS['hooked'], array( array( 'wpcpm_enrollment_changed', array( 'WPCPM_Certificate_Codes', 'on_changed' ), 10, 3 ) ) );

$public = array();
foreach ( ( new ReflectionClass( 'WPCPM_Certificate_Codes' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$public[] = $method->getName();
}
sort( $public );
ck( 'its public face, every public method: the hook and its listener, a track\'s code kept, taken away, asked and found missing or with no rule, the mark that tells one kept code from the next, how many students read it, who has met the rule and has no day yet and the writer of that day, the rule, the reader of a code, the imported codes\' reader and their writer, the command and the uninstaller\'s', $public,array( 'command', 'compare_imported', 'delete_all', 'for_enrollment', 'has', 'init', 'mark', 'missing', 'on_changed', 'readers', 'remove', 'rule_met', 'set', 'settle_imported', 'show', 'unruled', 'waiting' ) );

echo "=== set() ===\n";

ck( 'nothing kept before any set()', array( WPCPM_Certificate_Codes::has( 'track-a' ), array_key_exists( WPCPM_Certificate_Codes::OPT, $GLOBALS['opts'] ) ), array( false, false ) );
ck( 'set() of track-a, the code padded with spaces, is true', WPCPM_Certificate_Codes::set( 'track-a', '  CODE-MARKER-A ' ), true );
$stored = $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ] ?? null;
ck( 'the option holds track-a alone', is_array( $stored ) ? array_keys( $stored ) : $stored, array( 'track-a' ) );
ck( 'its value is not the code', is_array( $stored ) && is_string( $stored['track-a'] ) && false === strpos( $stored['track-a'], 'CODE-MARKER' ), true );
ck( 'and opens to the code, trimmed', is_array( $stored ) ? WPCPM_Secret::unseal_from_option( $stored['track-a'] ) : null, 'CODE-MARKER-A' );
ck( 'the row is written with autoload off', $GLOBALS['autoload'][ WPCPM_Certificate_Codes::OPT ] ?? 'none', false );
ck( 'has( track-a ) is true, has( track-b ) false', array( WPCPM_Certificate_Codes::has( 'track-a' ), WPCPM_Certificate_Codes::has( 'track-b' ) ), array( true, false ) );

$GLOBALS['opt_writes'] = array();
ck( 'track-x, no live track: wpcpm_code_track', refusal( WPCPM_Certificate_Codes::set( 'track-x', 'CODE-MARKER-X' ) ), array( 'wpcpm_code_track', 'There is no live track with that key.' ) );
ck( 'a key compared exactly: " track-a" is no live track', refusal( WPCPM_Certificate_Codes::set( ' track-a', 'CODE-MARKER-X' ) ), array( 'wpcpm_code_track', 'There is no live track with that key.' ) );
ck( 'track-a with spaces alone: wpcpm_code_empty', refusal( WPCPM_Certificate_Codes::set( 'track-a', '   ' ) ), array( 'wpcpm_code_empty', 'Type the code on standard input: wp wpcredits certificate_code <track> < code.txt.' ) );
ck( 'a key that is no track is refused before the code is looked at', refusal( WPCPM_Certificate_Codes::set( 'track-x', '' ) ), array( 'wpcpm_code_track', 'There is no live track with that key.' ) );

// A site whose key cannot be read: the real seal answers a WP_Error.
$site_key                                   = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ];
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = 'not a key';
ck( 'a seal that fails: wpcpm_code_seal', refusal( WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' ) ), array( 'wpcpm_code_seal', 'The code was not kept: this site cannot seal it.' ) );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = $site_key;
ck( 'no refusal wrote the option', $GLOBALS['opt_writes'], array() );
ck( 'and track-a keeps its code', WPCPM_Secret::unseal_from_option( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ), 'CODE-MARKER-A' );

$first = $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'];
ck( 'a second set() of track-a replaces its code', array( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-Z' ), WPCPM_Secret::unseal_from_option( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ) ), array( true, 'CODE-MARKER-Z' ) );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
ck( 'the same code sealed twice is two values', $first !== $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'], true );

echo "=== missing() ===\n";

WPCPM_Certificate_Codes::delete_all();
ck( 'before any code: track-a and track-b, which hold a rule; not track-c', WPCPM_Certificate_Codes::missing(), array( 'track-a', 'track-b' ) );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
ck( 'after track-a\'s code: track-b', WPCPM_Certificate_Codes::missing(), array( 'track-b' ) );

// A code kept for a track that was live and is no longer.
put_track( 904, 'track-old', 'Track Old', 120, array( 'Old answer' => $q( true ) ), array() );
WPCPM_Certificate_Codes::set( 'track-old', 'CODE-MARKER-O' );
drop_track( 'Track Old' );
ck( 'a code kept for track-old, no longer live, is in no answer', array( WPCPM_Certificate_Codes::missing(), WPCPM_Certificate_Codes::unruled(), WPCPM_Certificate_Codes::has( 'track-old' ) ), array( array( 'track-b' ), array(), true ) );
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );
ck( 'every live track with a rule has its code: nothing missing', WPCPM_Certificate_Codes::missing(), array() );

// A kept code is one that opens: a stored value that is no seal, one sealed under a key the site no longer holds, and
// a blank one are each not kept, so missing() lists the track and the operator types its code again.
$kept_codes = $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ];
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-b'] = 'not a seal';
ck( 'a stored value that is no seal: not kept, and track-b is missing', array( WPCPM_Certificate_Codes::has( 'track-b' ), WPCPM_Certificate_Codes::missing() ), array( false, array( 'track-b' ) ) );
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-b'] = '';
ck( 'a blank one: not kept, and track-b is missing', array( WPCPM_Certificate_Codes::has( 'track-b' ), WPCPM_Certificate_Codes::missing() ), array( false, array( 'track-b' ) ) );
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ] = $kept_codes;
$site_key                                         = $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ];
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ]         = str_repeat( 'ab', 32 );
ck( 'codes sealed under another key: not kept, and both tracks are missing', array( WPCPM_Certificate_Codes::has( 'track-a' ), WPCPM_Certificate_Codes::has( 'track-b' ), WPCPM_Certificate_Codes::missing() ), array( false, false, array( 'track-a', 'track-b' ) ) );
unset( $GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] );
ck( 'with the site\'s key absent: not kept, and asking made no key', array( WPCPM_Certificate_Codes::has( 'track-a' ), WPCPM_Certificate_Codes::missing(), array_key_exists( WPCPM_Secret::OPT_KEY, $GLOBALS['opts'] ) ), array( false, array( 'track-a', 'track-b' ), false ) );
$GLOBALS['opts'][ WPCPM_Secret::OPT_KEY ] = $site_key;
ck( 'the site\'s key back: both kept again, nothing missing', array( WPCPM_Certificate_Codes::has( 'track-a' ), WPCPM_Certificate_Codes::has( 'track-b' ), WPCPM_Certificate_Codes::missing() ), array( true, true, array() ) );

// A write the database refuses is not a code kept: set() asks after its write, and says the code was not kept.
WPCPM_Certificate_Codes::delete_all();
$GLOBALS['refuse_option'] = WPCPM_Certificate_Codes::OPT;
ck( 'set() whose write is refused: wpcpm_code_seal, and nothing kept', array( refusal( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' ) ), WPCPM_Certificate_Codes::has( 'track-a' ) ), array( array( 'wpcpm_code_seal', 'The code was not kept: this site cannot seal it.' ), false ) );
unset( $GLOBALS['refuse_option'] );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
$GLOBALS['refuse_option'] = WPCPM_Certificate_Codes::OPT;
ck( 'and one refused over a kept code: wpcpm_code_seal, the kept code unchanged', array( refusal( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-Z' ) ), WPCPM_Secret::unseal_from_option( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ) ), array( array( 'wpcpm_code_seal', 'The code was not kept: this site cannot seal it.' ), 'CODE-MARKER-A' ) );
unset( $GLOBALS['refuse_option'] );
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );

ck( 'and a set() of track-old, no longer live, is refused', refusal( WPCPM_Certificate_Codes::set( 'track-old', 'CODE-MARKER-O' ) ), array( 'wpcpm_code_track', 'There is no live track with that key.' ) );

echo "=== unruled() ===\n";

$sealed_old = WPCPM_Secret::seal_for_option( 'CODE-MARKER-OLD' );
no_enrollments();
ck( 'no enrollment: nothing unruled', WPCPM_Certificate_Codes::unruled(), array() );

put_enrollment( 1001, 'enrSITE0000000C01', 61, 'track-c', array(), '', array( 'date' => '2026-06-30', 'code' => $sealed_old ) );
ck( 'an enrollment on track-c, which has no rule, holding an imported code: track-c', WPCPM_Certificate_Codes::unruled(), array( 'track-c' ) );
$GLOBALS['posts'][1001]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'that enrollment removed: nothing', WPCPM_Certificate_Codes::unruled(), array() );
no_enrollments();
put_enrollment( 1002, 'enrSITE0000000A01', 62, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code' => $sealed_old ) );
ck( 'an enrollment on track-a, which has a rule, holding one adds nothing', WPCPM_Certificate_Codes::unruled(), array() );
put_enrollment( 1003, 'enrSITE0000000C02', 63, 'track-c', array(), '', array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' ) );
ck( 'an enrollment on track-c with no code adds nothing', WPCPM_Certificate_Codes::unruled(), array() );
put_enrollment( 1004, 'enrSITE0000000C03', 64, 'track-c', array(), '', array( 'date' => '2026-06-30', 'code' => '' ) );
ck( 'nor one whose code is empty', WPCPM_Certificate_Codes::unruled(), array() );
put_enrollment( 1005, 'enrSITE0000000C04', 65, 'track-a', array(), '', array( 'date' => '2026-06-30', 'track' => 'track-c', 'code' => $sealed_old ) );
ck( 'a code of its own is the track\'s its graduation names: track-c', WPCPM_Certificate_Codes::unruled(), array( 'track-c' ) );

foreach ( array( 3, 30 ) as $many ) {
	no_enrollments();
	for ( $i = 0; $i < $many; $i++ ) {
		put_enrollment( 2000 + $i, sprintf( 'enrSITE00000%05d', $i ), 160 + $i, 0 === $i % 2 ? 'track-c' : 'track-a', array(), '', array( 'date' => '2026-06-30', 'code' => $sealed_old ) );
	}
	$GLOBALS['pqueries'] = array();
	$GLOBALS['primed']   = array();
	$answer              = WPCPM_Certificate_Codes::unruled();
	ck( "$many enrollments: one query of the enrollments, by the graduation's meta, and one priming of all of them", array( $answer, enrollment_queries(), $GLOBALS['pqueries'][0]['meta_key'] ?? null, array_key_exists( 'meta_value', $GLOBALS['pqueries'][0] ?? array() ), count( $GLOBALS['primed'] ), count( $GLOBALS['primed'][0] ?? array() ) ), array( array( 'track-c' ), 1, WPCPM_Enrollments::META_GRADUATION, false, 1, $many ) );
}
no_enrollments();

echo "=== rule_met() ===\n";

$enr = static function ( $track, array $answers, $hours ) {
	return array(
		'key'     => 'enrSITE0000000R01',
		'track'   => $track,
		'answers' => $answers,
		'hours'   => $hours,
	);
};

ck( 'track-a, both columns answered, 120 hours: met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '120' ) ), true );
ck( 'track-a, 120 hours exactly: met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '120' ) ), true );
ck( 'track-a, 119 hours: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '119' ) ), false );
ck( 'track-a, no hours: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '' ) ), false );
ck( 'track-a, one column holding spaces: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => '  ' ), '120' ) ), false );
ck( 'track-a, one column absent: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes' ), '120' ) ), false );
ck( 'track-a, the required column that the rule does not ask left out: met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-a', array( 'First answer' => 'Yes', 'Second answer' => 'A link', 'Third answer' => '' ), '120' ) ), true );
ck( 'track-b, its required column answered, 0 hours: met (no hours target, no hours asked)', WPCPM_Certificate_Codes::rule_met( $enr( 'track-b', array( 'Only answer' => 'Pădure Înaltă' ), '0' ) ), true );
ck( 'track-b, its required column empty: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-b', array( 'Other answer' => 'Yes' ), '500' ) ), false );

// A file answers its question: the fill keeps an image question's upload in `files` (column => list of stored entries),
// not in `answers`.
put_track( 910, 'track-i', 'Track I', null, array( 'Shot' => array( 'type' => 'image', 'label' => 'A screenshot', 'required' => true ), 'Words' => $q() ), array() );
$with_files = static function ( array $answers, array $files ) {
	return array(
		'key'     => 'enrSITE0000000R02',
		'track'   => 'track-i',
		'answers' => $answers,
		'files'   => $files,
		'hours'   => '',
	);
};
ck( 'an image question with a file stored and no text: answered, met', WPCPM_Certificate_Codes::rule_met( $with_files( array(), array( 'Shot' => array( array( 'attachment' => 5, 'name' => 'shot.png', 'airtable' => '' ) ) ) ) ), true );
ck( 'with an empty list of files: not met', WPCPM_Certificate_Codes::rule_met( $with_files( array(), array( 'Shot' => array() ) ) ), false );
ck( 'with a file under another column: not met', WPCPM_Certificate_Codes::rule_met( $with_files( array(), array( 'Words' => array( array( 'attachment' => 6, 'name' => 'other.png', 'airtable' => '' ) ) ) ) ), false );
ck( 'a text column is as before: a text answers it, files left out', WPCPM_Certificate_Codes::rule_met( $enr( 'track-b', array( 'Only answer' => 'Yes' ), '' ) ), true );
drop_track( 'Track I' );

ck( 'track-c, no rule: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-c', array( 'C answer' => 'Yes' ), '500' ) ), false );
ck( 'an unknown track: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-x', array( 'First answer' => 'Yes', 'Second answer' => 'A link' ), '120' ) ), false );
ck( 'a track no longer live: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-old', array( 'Old answer' => 'Yes' ), '120' ) ), false );

// A stored rule that asks for nothing, which the definition's check refuses but a site can hold all the same (a rule
// stored before the check, or a definition changed by hand): met by no enrollment, whatever it holds.
put_track( 905, 'track-d', 'Track D', 120, array( 'D answer' => $q() ), array() );
put_track( 906, 'track-e', 'Track E', 120, array( 'E answer' => $q() ), array( 'hours' => 0 ) );
put_track( 907, 'track-f', 'Track F', null, array( 'F answer' => $q() ), array( 'hours' => 40 ) );
put_track( 908, 'track-g', 'Track G', 120, array( 'G answer' => $q() ), array( 'questions' => array() ) );
$all = array( 'D answer' => 'Yes', 'E answer' => 'Yes', 'F answer' => 'Yes', 'G answer' => 'Yes' );
ck(
	'a rule that asks for nothing is met by no enrollment: no question, hours 0, hours on a track with no target, an emptied list',
	array(
		WPCPM_Certificate_Codes::rule_met( $enr( 'track-d', $all, '500' ) ),
		WPCPM_Certificate_Codes::rule_met( $enr( 'track-e', $all, '500' ) ),
		WPCPM_Certificate_Codes::rule_met( $enr( 'track-f', $all, '500' ) ),
		WPCPM_Certificate_Codes::rule_met( $enr( 'track-g', $all, '500' ) ),
	),
	array( false, false, false, false )
);
put_track( 909, 'track-h', 'Track H', 120, array( 'H answer' => $q() ), 'yes' );
ck( 'a rule stored in a shape that cannot be read: not met', WPCPM_Certificate_Codes::rule_met( $enr( 'track-h', array( 'H answer' => 'Yes' ), '500' ) ), false );
foreach ( array( 'Track D', 'Track E', 'Track F', 'Track G', 'Track H' ) as $label ) {
	drop_track( $label );
}

echo "=== for_enrollment() ===\n";

WPCPM_Certificate_Codes::delete_all();
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );
$GLOBALS['caps'][7] = array( WPCPM_Roles::CAP_MANAGE );

put_enrollment( 3001, 'enrSITE0000000F01', 51, 'track-a', array(), '', array( 'date' => '2026-12-20', 'code_date' => '2026-12-20', 'track' => 'track-a' ) );
$read = as_read( 3001 );
ck( 'to its own account, 51: the track\'s code', WPCPM_Certificate_Codes::for_enrollment( $read, 51 ), 'CODE-MARKER-A' );
ck( 'to an Administrator: the code', WPCPM_Certificate_Codes::for_enrollment( $read, 7 ), 'CODE-MARKER-A' );
ck( 'to an Administrator given as an account object: the code', WPCPM_Certificate_Codes::for_enrollment( $read, new WP_User( 7 ) ), 'CODE-MARKER-A' );
ck( 'to account 52, a mentor of the student: nothing', WPCPM_Certificate_Codes::for_enrollment( $read, 52 ), '' );
ck( 'to account 53, a school\'s member: nothing', WPCPM_Certificate_Codes::for_enrollment( $read, 53 ), '' );
ck( 'to nobody signed in: nothing', WPCPM_Certificate_Codes::for_enrollment( $read, 0 ), '' );
$GLOBALS['current_user'] = 51;
ck( 'with no viewer given, the current account: 51 reads it', WPCPM_Certificate_Codes::for_enrollment( $read ), 'CODE-MARKER-A' );
$GLOBALS['current_user'] = 52;
ck( 'and 52 does not', WPCPM_Certificate_Codes::for_enrollment( $read ), '' );
$GLOBALS['current_user'] = 0;
ck( 'the account read from the store, not the array: an array naming 52 its owner gives 52 nothing', WPCPM_Certificate_Codes::for_enrollment( array_merge( $read, array( 'user_id' => 52 ) ), 52 ), '' );

// A graduate with no account, held by their address alone: the enrollment's account is 0, and so is a visitor's who
// is not signed in. Neither reads the code; an Administrator does.
put_enrollment( 3007, 'enrSITE0000000F07', 0, 'track-a', array(), '', array( 'date' => '2026-12-20', 'code_date' => '2026-12-20' ) );
$read                    = as_read( 3007 );
$GLOBALS['current_user'] = 0;
ck( 'held by address: viewer 0 and nobody signed in read nothing; an Administrator reads the code', array( WPCPM_Certificate_Codes::for_enrollment( $read, 0 ), WPCPM_Certificate_Codes::for_enrollment( $read ), WPCPM_Certificate_Codes::for_enrollment( $read, 7 ) ), array( '', '', 'CODE-MARKER-A' ) );

// An erased enrollment keeps its code day and loses its own sealed code, so it answers the track's code. Left so on
// purpose: the student met the rule, and the code is the track's, not theirs.
put_enrollment( 3008, 'enrSITE0000000F08', 51, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' ) );
$GLOBALS['pmeta'][3008][ WPCPM_Enrollments::META_NAME ] = array( 'Erased' );
ck( 'an erased enrollment answers the track\'s code to its own account', WPCPM_Certificate_Codes::for_enrollment( as_read( 3008 ), 51 ), 'CODE-MARKER-A' );

put_enrollment( 3002, 'enrSITE0000000F02', 51, 'track-a', array(), '', array( 'date' => '2026-12-20', 'code_date' => '' ) );
$read = as_read( 3002 );
ck( 'with code_date empty, nothing to anybody', array( WPCPM_Certificate_Codes::for_enrollment( $read, 51 ), WPCPM_Certificate_Codes::for_enrollment( $read, 7 ) ), array( '', '' ) );
ck( 'the day read from the store, not the array: an array holding a day gives nothing', WPCPM_Certificate_Codes::for_enrollment( array_merge( $read, array( 'graduation' => array( 'code_date' => '2026-12-20' ) ) ), 51 ), '' );

put_enrollment( 3003, 'enrSITE0000000F03', 51, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code_date' => '2026-06-30', 'code' => $sealed_old ) );
$read = as_read( 3003 );
ck( 'the array passed holds no code, as the reader answers it', isset( $read['graduation']['code'] ), false );
ck( 'an imported enrollment\'s own sealed code, to account 51', WPCPM_Certificate_Codes::for_enrollment( $read, 51 ), 'CODE-MARKER-OLD' );
ck( 'and to an Administrator; to 52 nothing', array( WPCPM_Certificate_Codes::for_enrollment( $read, 7 ), WPCPM_Certificate_Codes::for_enrollment( $read, 52 ) ), array( 'CODE-MARKER-OLD', '' ) );

put_enrollment( 3004, 'enrSITE0000000F04', 51, 'track-a', array(), '', array( 'date' => '2026-12-20', 'code_date' => '2026-12-20', 'track' => 'track-b' ) );
ck( 'the track the graduation names before the enrollment\'s', WPCPM_Certificate_Codes::for_enrollment( as_read( 3004 ), 51 ), 'CODE-MARKER-B' );
put_enrollment( 3005, 'enrSITE0000000F05', 51, 'track-c', array(), '', array( 'date' => '2026-12-20', 'code_date' => '2026-12-20' ) );
ck( 'a track with no code kept: nothing', WPCPM_Certificate_Codes::for_enrollment( as_read( 3005 ), 51 ), '' );
put_enrollment( 3006, 'enrSITE0000000F06', 51, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code_date' => '2026-06-30', 'code' => 'bm90IHNlYWxlZA==' ) );
ck( 'an own code that does not open: nothing, and not the track\'s either', WPCPM_Certificate_Codes::for_enrollment( as_read( 3006 ), 51 ), '' );
$GLOBALS['posts'][3001]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'a removed enrollment: nothing', WPCPM_Certificate_Codes::for_enrollment( as_read( 3001 ), 51 ), '' );
ck( 'an unknown key, and no key: nothing', array( WPCPM_Certificate_Codes::for_enrollment( array( 'key' => 'enrSITE0000000F99' ), 51 ), WPCPM_Certificate_Codes::for_enrollment( array(), 7 ) ), array( '', '' ) );
no_enrollments();

echo "=== The command ===\n";

$run = run_code_command( 'fresh', "CODE-MARKER-A\n", array( 'track-a' ) );
ck( 'piped with track-a: exit 0', $run['status'], 0 );
ck( 'it says the code of Track A is kept, sealed', $run['cli'] ?? $run['raw'], array( array( 'success', 'The certificate code of Track A is kept, sealed.' ) ) );
ck( 'the option holds the code sealed, autoload off', array( $run['changed'] ?? null, $run['opens_to'] ?? null, $run['clear'] ?? null, $run['autoload'] ?? null ), array( true, 'the piped marker', false, false ) );
ck( 'its output holds no code', false !== strpos( $run['raw'], 'CODE-MARKER' ), false );

$run = run_code_command( 'again', "CODE-MARKER-A\n", array( 'track-a' ) );
ck( 'run again: it says the code was replaced, sealed', array( $run['status'], $run['cli'] ?? $run['raw'], $run['opens_to'] ?? null ), array( 0, array( array( 'success', 'The certificate code of Track A was replaced, sealed.' ) ), 'the piped marker' ) );

$run = run_code_command( 'fresh', "\xEF\xBB\xBFCODE-MARKER-A\r\nA second line\n", array( 'track-a' ) );
ck( 'one line read: a byte order mark and the line break taken off, the second line not kept', array( $run['status'], $run['opens_to'] ?? null ), array( 0, 'the piped marker' ) );

$run = run_code_command( 'fresh', "CODE-MARKER-B\n", array( 'track-b' ) );
ck( 'a track\'s name printed byte for byte', $run['cli'] ?? $run['raw'], array( array( 'success', 'The certificate code of Pădure Înaltă is kept, sealed.' ) ) );

$by_hand = 'The code is read from standard input only, so that it stays out of the shell\'s history. Nothing was kept.';
$run     = run_code_command( 'fresh', "CODE-MARKER-A\n", array( 'track-a', '--code=CODE-MARKER-A' ) );
ck( 'with --code: refused, an error exit', array( $run['status'], $run['ended'] ?? null, $run['cli'] ?? $run['raw'] ), array( 1, 'error', array( array( 'error', $by_hand ) ) ) );
ck( 'nothing read, nothing written, and the output holds no code', array( $run['unread'] ?? null, $run['changed'] ?? null, false !== strpos( $run['raw'], 'CODE-MARKER' ) ), array( true, false, false ) );
$run = run_code_command( 'fresh', "CODE-MARKER-A\n", array( 'track-a', 'CODE-MARKER-A' ) );
ck( 'with the code as a second argument: refused the same, nothing read or written, no code printed', array( $run['status'], $run['cli'] ?? $run['raw'], $run['unread'] ?? null, $run['changed'] ?? null, false !== strpos( $run['raw'], 'CODE-MARKER' ) ), array( 1, array( array( 'error', $by_hand ) ), true, false, false ) );
$run = run_code_command( 'fresh', "CODE-MARKER-A\n", array( 'track-a', '--yes' ) );
ck( 'any option at all: refused the same', array( $run['status'], $run['cli'] ?? $run['raw'], $run['unread'] ?? null ), array( 1, array( array( 'error', $by_hand ) ), true ) );

$run = run_code_command( 'prompt', "CODE-MARKER-A\n", array( 'track-a' ) );
ck( 'with WP-CLI asked to prompt: refused the same, before standard input is read, nothing written, no code printed', array( $run['status'], $run['cli'] ?? $run['raw'], $run['unread'] ?? null, $run['changed'] ?? null, false !== strpos( $run['raw'], 'CODE-MARKER' ) ), array( 1, array( array( 'error', $by_hand ) ), true, false, false ) );

$run = run_code_command( 'fresh', "\n", array( 'track-a' ) );
ck( 'an empty line: the empty code\'s sentence, an error exit, nothing written', array( $run['status'], $run['cli'] ?? $run['raw'], $run['changed'] ?? null ), array( 1, array( array( 'error', 'Type the code on standard input: wp wpcredits certificate_code <track> < code.txt.' ) ), false ) );
$run = run_code_command( 'fresh', '', array( 'track-a' ) );
ck( 'nothing piped: the same', array( $run['status'], $run['cli'] ?? $run['raw'] ), array( 1, array( array( 'error', 'Type the code on standard input: wp wpcredits certificate_code <track> < code.txt.' ) ) ) );
$run = run_code_command( 'fresh', "CODE-MARKER-X\n", array( 'track-x' ) );
ck( 'track-x: no live track, an error exit, and no code printed', array( $run['status'], $run['cli'] ?? $run['raw'], false !== strpos( $run['raw'], 'CODE-MARKER' ) ), array( 1, array( array( 'error', 'There is no live track with that key.' ) ), false ) );

echo "=== delete_all() ===\n";

WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
WPCPM_Certificate_Codes::delete_all();
ck( 'delete_all() removes the option', array( array_key_exists( WPCPM_Certificate_Codes::OPT, $GLOBALS['opts'] ), WPCPM_Certificate_Codes::has( 'track-a' ) ), array( false, false ) );

echo "=== The day a rule is met ===\n";

$today    = gmdate( 'Y-m-d' );
$both     = array( 'First answer' => 'Yes', 'Second answer' => 'A link' );
$one      = array( 'First answer' => 'Yes' );
$a_change = array( 'answers' => array( 'from' => $one, 'to' => $both ) );
$day_set  = array( 'code_date' => $today, 'track' => 'track-a' );

WPCPM_Certificate_Codes::delete_all();
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
no_enrollments();

// What the test of the mode reads, to tell it from every other read below.
new_request();
WPCPM_People::on_site();
$mode_reads = $GLOBALS['opt_reads'];
ck( 'the test of the mode reads the settings, once', $mode_reads, array( WPCPM_Settings::OPT_NAME ) );

// Off. An enrollment that meets its rule and holds no day: the fill's, with a date and a sealed code of its own.
$imported = array( 'date' => '2026-06-30', 'code_date' => '', 'code' => $sealed_old );
ksort( $imported );
put_enrollment( 4001, 'enrSITE0000000001', 71, 'track-a', $both, '120', $imported );
$as_put = serialize( $GLOBALS['pmeta'][4001] );
set_on_site( false );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000001', $a_change, 7 );
ck( 'off: on_changed() for an enrollment that meets its rule reads the settings and nothing else: no post, no meta, no query, no statement',
	array( $GLOBALS['opt_reads'], $GLOBALS['post_reads'], $GLOBALS['meta_reads'], $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements ),
	array( $mode_reads, array(), array(), array(), array() ) );
ck( 'off: and writes nothing: no meta, no option, no history row, no action, the enrollment as it was',
	array( $GLOBALS['meta_writes'], $GLOBALS['opt_writes'], history_of( 'enrSITE0000000001' ), $GLOBALS['fired'], serialize( $GLOBALS['pmeta'][4001] ) === $as_put ),
	array( array(), array(), array(), array(), true ) );
set_frozen( true );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000001', $a_change, 7 );
$off_frozen = array( $GLOBALS['opt_reads'], $GLOBALS['post_reads'], $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements, $GLOBALS['meta_writes'] );
new_request();
$zeros_off    = WPCPM_Certificate_Codes::settle_imported();
$off_frozen[] = array( $zeros_off, $GLOBALS['opt_reads'], $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements );
set_frozen( false );
ck( 'off and frozen: the mode is asked first, so on_changed() and settle_imported() read the settings and not the freeze, and nothing else',
	$off_frozen,
	array( $mode_reads, array(), array(), array(), array(), array( array( 'dropped' => 0, 'differs' => 0, 'left' => 0 ), $mode_reads, array(), array() ) ) );
new_request();
$changed = WPCPM_Enrollments::patch( 4001, array( 'hours' => '130' ), 71, 'student' );
ck( 'off: a change made through the store reaches the listener and is left as the store made it: one action, one history row, the student\'s, and the graduation as it was',
	array( is_array( $changed ) ? array_keys( $changed ) : $changed, count( $GLOBALS['fired'] ), array_column( history_of( 'enrSITE0000000001' ), 1 ), graduation_of( 4001 ) ),
	array( array( 'hours' ), 1, array( 71 ), $imported ) );

// Site mode. One column answered: the rule is not met yet.
set_on_site( true );
put_enrollment( 4002, 'enrSITE0000000002', 72, 'track-a', $one, '120', $imported );
new_request();
WPCPM_Enrollments::patch( 4002, array( 'hours' => '125' ), 72, 'student' );
ck( 'site mode: a change that leaves the rule unmet records no day, and the code is shown to nobody yet',
	array( graduation_of( 4002 ), count( history_of( 'enrSITE0000000002' ) ), WPCPM_Certificate_Codes::for_enrollment( as_read( 4002 ), 72 ) ),
	array( $imported, 1, '' ) );

new_request();
WPCPM_Enrollments::patch( 4002, array( 'answers' => $both ), 72, 'student' );
ck( 'the second column answered: the day is today and the track track-a, the graduation date and the sealed code kept as they were',
	graduation_of( 4002 ), array( 'code' => $sealed_old, 'code_date' => $today, 'date' => '2026-06-30', 'track' => 'track-a' ) );
ck( 'written by one patch of nobody\'s on the system ground, its history row saying only that the graduation changed',
	array_slice( history_of( 'enrSITE0000000002' ), 1 ),
	array(
		array( 'enrollment_changed', 72, 'student', 'Report answers changed.', array( 'answers' => array( 'changed' => true ) ) ),
		array( 'enrollment_changed', 0, 'system', 'Graduation changed.', array( 'graduation' => array( 'changed' => true ) ) ),
	) );
ck( 'two actions: the student\'s change, then the day\'s, which the listener does not answer again',
	array_map( static function ( $fired ) { return array( $fired[0], $fired[1], array_keys( $fired[2] ), $fired[3] ); }, $GLOBALS['fired'] ),
	array( array( 'wpcpm_enrollment_changed', 'enrSITE0000000002', array( 'answers' ), 72 ), array( 'wpcpm_enrollment_changed', 'enrSITE0000000002', array( 'graduation' ), 0 ) ) );
ck( 'and from then the student reads their code on the Student Report Card', WPCPM_Certificate_Codes::for_enrollment( as_read( 4002 ), 72 ), 'CODE-MARKER-OLD' );

// The day never moves. The stored day is made an earlier one, so that a day written again would show.
$GLOBALS['pmeta'][4002][ WPCPM_Enrollments::META_GRADUATION ][0]['code_date'] = '2026-12-01';
$earlier = array( 'code' => $sealed_old, 'code_date' => '2026-12-01', 'date' => '2026-06-30', 'track' => 'track-a' );
new_request();
WPCPM_Enrollments::patch( 4002, array( 'hours' => '140' ), 72, 'student' );
ck( 'a further change that leaves the rule met writes nothing: the day is the one recorded first', array( graduation_of( 4002 ), array_column( array_slice( history_of( 'enrSITE0000000002' ), 3 ), 1 ) ), array( $earlier, array( 72 ) ) );
WPCPM_Enrollments::patch( 4002, array( 'answers' => $one ), 72, 'student' );
ck( 'a change that empties a column leaves the day: it is never taken away', array( graduation_of( 4002 ), array_column( array_slice( history_of( 'enrSITE0000000002' ), 3 ), 1 ) ), array( $earlier, array( 72, 72 ) ) );

// A stored file answers a question: the fill keeps an image question's upload in `files`.
put_track( 910, 'track-i', 'Track I', null, array( 'Shot' => array( 'type' => 'image', 'label' => 'A screenshot', 'required' => true ), 'Words' => $q() ), array() );
put_enrollment( 4003, 'enrSITE0000000003', 73, 'track-i' );
new_request();
WPCPM_Enrollments::patch( 4003, array( 'files' => array( 'Shot' => array( array( 'attachment' => 5, 'name' => 'shot.png', 'airtable' => '' ) ) ) ), 73, 'student' );
ck( 'a column met by a stored file, on a change of files alone: the day and the track are recorded', graduation_of( 4003 ), array( 'code_date' => $today, 'track' => 'track-i' ) );
drop_track( 'Track I' );

// The hours, on a change of hours alone.
put_enrollment( 4004, 'enrSITE0000000004', 74, 'track-a', $both, '40' );
new_request();
WPCPM_Enrollments::patch( 4004, array( 'hours' => '119' ), 74, 'student' );
$at_119 = graduation_of( 4004 );
WPCPM_Enrollments::patch( 4004, array( 'hours' => '120' ), 74, 'student' );
ck( 'hours reaching "119" record nothing; reaching "120" they record the day', array( $at_119, graduation_of( 4004 ) ), array( null, $day_set ) );

// A track with no hours target is never asked for hours, also when a rule stored past the definition's check gives some.
put_enrollment( 4005, 'enrSITE0000000005', 75, 'track-b', array(), '0' );
new_request();
WPCPM_Enrollments::patch( 4005, array( 'answers' => array( 'Only answer' => 'Pădure Înaltă' ) ), 75, 'student' );
ck( 'track-b, which has no hours target, met with hours "0": the day is recorded', graduation_of( 4005 ), array( 'code_date' => $today, 'track' => 'track-b' ) );
put_track( 911, 'track-n', 'Track N', null, array( 'N answer' => $q( true ) ), array( 'questions' => array( 'N answer' ), 'hours' => 40 ) );
put_enrollment( 4006, 'enrSITE0000000006', 76, 'track-n', array(), '0' );
new_request();
WPCPM_Enrollments::patch( 4006, array( 'answers' => array( 'N answer' => 'Yes' ) ), 76, 'student' );
ck( 'a track with no hours target whose stored rule gives hours is not asked for them: met with hours "0", the day is recorded', graduation_of( 4006 ), array( 'code_date' => $today, 'track' => 'track-n' ) );
drop_track( 'Track N' );

// A change that is none of the three.
put_enrollment( 4007, 'enrSITE0000000007', 77, 'track-a', $both, '120' );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000007', array( 'mentor' => array( 'from' => '', 'to' => 'mntSITE0000000001' ) ), 7 );
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000007', array( 'graduation' => array( 'from' => array(), 'to' => array( 'date' => $today ) ) ), 0 );
ck( 'a change of the mentor alone, and one of the graduation alone, for an enrollment that meets its rule: the settings read and nothing else, nothing written',
	array( $GLOBALS['opt_reads'], $GLOBALS['post_reads'], $GLOBALS['meta_reads'], $GLOBALS['pqueries'], $GLOBALS['wpdb']->statements, $GLOBALS['meta_writes'], graduation_of( 4007 ) ),
	array( array_merge( $mode_reads, $mode_reads ), array(), array(), array(), array(), array(), null ) );

new_request();
WPCPM_Certificate_Codes::on_changed( ' enrSITE0000000007 ', array( 'hours' => array( 'from' => '110', 'to' => '120' ) ), 77 );
ck( 'a key padded with spaces is found: the day is recorded', graduation_of( 4007 ), $day_set );

// Frozen: the listener writes, so it does nothing while the record is frozen.
put_enrollment( 4008, 'enrSITE0000000008', 78, 'track-a', $both, '120' );
set_frozen( true );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000008', $a_change, 78 );
ck( 'frozen in site mode: no post read, no query, nothing written, no day',
	array( $GLOBALS['post_reads'], $GLOBALS['meta_reads'], $GLOBALS['pqueries'], $GLOBALS['meta_writes'], $GLOBALS['fired'], graduation_of( 4008 ) ),
	array( array(), array(), array(), array(), array(), null ) );
ck( 'the mode asked first, then the freeze, through its option and not its row', array( $GLOBALS['opt_reads'], $GLOBALS['wpdb']->statements ), array( array_merge( $mode_reads, array( WPCPM_People_Freeze::OPT ) ), array() ) );
set_frozen( false );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000008', $a_change, 78 );
ck( 'the freeze lifted, the next change of the three records the day', graduation_of( 4008 ), $day_set );

// Nothing to write for.
put_enrollment( 4009, 'enrSITE0000000009', 79, 'track-a', $both, '120', array(), WPCPM_People_Keys::STATUS_REMOVED );
put_enrollment( 4010, 'enrSITE0000000010', 80, 'track-c', array( 'C answer' => 'Yes' ), '500' );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000009', $a_change, 79 );
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000010', $a_change, 80 );
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000099', $a_change, 7 );
WPCPM_Certificate_Codes::on_changed( array( 'enrSITE0000000008' ), $a_change, 7 );
WPCPM_Certificate_Codes::on_changed( '', $a_change, 7 );
ck( 'a removed enrollment, one on a track with no rule, a key nobody holds, a key that is no text and an empty key: nothing written',
	array( $GLOBALS['meta_writes'], $GLOBALS['fired'], graduation_of( 4009 ), graduation_of( 4010 ) ),
	array( array(), array(), null, null ) );

// A refusal is not tried again here: the next change of the three asks again.
put_enrollment( 4011, 'enrSITE0000000011', 81, 'track-a', $both, '120' );
new_request();
$held = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 81 ), 30 );
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000011', $a_change, 81 );
$while_held = graduation_of( 4011 );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 81 ), $held );
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000011', $a_change, 81 );
ck( 'the person\'s lock held elsewhere: the patch is refused and nothing is written; the next change of the three records the day', array( '' !== $held, $while_held, graduation_of( 4011 ) ), array( true, null, $day_set ) );

// An imported day is never moved: an enrollment as the fill leaves it, with a day, a sealed code and no track, that
// meets its rule.
$as_filled = array( 'date' => '2026-06-30', 'code_date' => '2026-06-30', 'code' => $sealed_old );
put_enrollment( 4014, 'enrSITE0000000014', 84, 'track-a', $both, '120', $as_filled );
$stored = serialize( $GLOBALS['pmeta'][4014][ WPCPM_Enrollments::META_GRADUATION ] );
new_request();
WPCPM_Enrollments::patch( 4014, array( 'hours' => '130' ), 84, 'student' );
ck( 'a day the fill brought, on a graduation that names no track: a change of hours leaves the graduation byte for byte, and no row by nobody is written',
	array( serialize( $GLOBALS['pmeta'][4014][ WPCPM_Enrollments::META_GRADUATION ] ) === $stored, array_column( history_of( 'enrSITE0000000014' ), 1 ) ),
	array( true, array( 84 ) ) );

// The track the listener writes is the one whose rule it judged, the enrollment's own, whatever the graduation named.
put_enrollment( 4015, 'enrSITE0000000015', 85, 'track-a', $both, '40', array( 'track' => 'track-b' ) );
new_request();
WPCPM_Enrollments::patch( 4015, array( 'hours' => '120' ), 85, 'student' );
ck( 'a graduation with no day that names another track: the day is written with the track whose rule was met', graduation_of( 4015 ), $day_set );

// The seal stays where it is: when the listener writes the day, the enrollment's own seal is in its graduation and
// in no other meta row and no option, and the writes are the graduation and its one history row's.
$own_seal = sealed( 'CODE-MARKER-OLD' );
put_enrollment( 4016, 'enrSITE0000000016', 86, 'track-a', $both, '120', array( 'date' => '2026-06-30', 'code_date' => '', 'code' => $own_seal ) );
new_request();
WPCPM_Certificate_Codes::on_changed( 'enrSITE0000000016', $a_change, 86 );
$day_wrote = meta_written( 4016 );
ck( 'the day written for an enrollment that holds a seal: the seal is in its graduation and nowhere else, and the listener wrote the graduation, its history row\'s seven rows and no option',
	array( graduation_of( 4016 ), seals_elsewhere( array( $own_seal ), 4016 ), $day_wrote[0], count( $day_wrote[1] ), isset( $day_wrote[1][0] ) ? array( $day_wrote[1][0]['type'], count( $day_wrote[1][0]['keys'] ), count( preg_grep( '/^_wpcpm_log_/', $day_wrote[1][0]['keys'] ) ) ) : null, $GLOBALS['opt_writes'] ),
	array( array( 'code' => $own_seal, 'code_date' => $today, 'date' => '2026-06-30', 'track' => 'track-a' ), array(), array( WPCPM_Enrollments::META_GRADUATION ), 1, array( WPCPM_Institution_Audit::POST_TYPE, 7, 7 ), array() ) );

// The graduation's own writer and this listener, in both orders on one enrollment: each keeps what the other wrote.
// Every key of the stored graduation is read after each.
$ahead = gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS );
put_enrollment( 4012, 'enrSITE0000000012', 82, 'track-a', $one, '120', array( 'code' => $sealed_old ) );
new_request();
$graduated  = WPCPM_Student_Graduation::graduate( 'enrSITE0000000012', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
$after_date = graduation_of( 4012 );
WPCPM_Enrollments::patch( 4012, array( 'answers' => $both ), 82, 'student' );
ck( 'graduated today, then the rule met: the graduation date and the sealed code as the graduation left them, the day and the track beside them',
	array( $graduated, $after_date, graduation_of( 4012 ) ),
	array( 'graduated', array( 'code' => $sealed_old, 'date' => $today ), array( 'code' => $sealed_old, 'code_date' => $today, 'date' => $today, 'track' => 'track-a' ) ) );

put_enrollment( 4013, 'enrSITE0000000013', 83, 'track-a', $one, '120', array( 'code' => $sealed_old ) );
new_request();
WPCPM_Enrollments::patch( 4013, array( 'graduates_on' => $ahead ), 7, 'manager' );
WPCPM_Enrollments::patch( 4013, array( 'answers' => $both ), 83, 'student' );
$after_day = graduation_of( 4013 );
$day_ahead = isset( $GLOBALS['pmeta'][4013][ WPCPM_Enrollments::META_GRADUATES_ON ][0] ) ? $GLOBALS['pmeta'][4013][ WPCPM_Enrollments::META_GRADUATES_ON ][0] : null;
$graduated = WPCPM_Student_Graduation::graduate( 'enrSITE0000000013', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
ck( 'the rule met first, a graduation day chosen ahead, then graduated today: the listener leaves the day chosen ahead and the sealed code, and the graduation keeps the day and the track the listener wrote',
	array( $after_day, $day_ahead, $graduated, graduation_of( 4013 ) ),
	array( array( 'code' => $sealed_old, 'code_date' => $today, 'track' => 'track-a' ), $ahead, 'graduated', array( 'code' => $sealed_old, 'code_date' => $today, 'date' => $today, 'track' => 'track-a' ) ) );
ck( 'and of all its changes the listener answered one: neither its own patch of the graduation nor the graduation\'s is acted on',
	count( array_filter( history_of( 'enrSITE0000000013' ), static function ( $row ) { return 0 === $row[1] && 'system' === $row[2]; } ) ), 1 );

echo "=== The imported codes ===\n";

set_frozen( false );
WPCPM_Certificate_Codes::delete_all();
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
$zeros    = array( 'dropped' => 0, 'differs' => 0, 'left' => 0 );
$answered = array(); // Every answer of the two functions, searched for a code at the end.

// compare_imported() only reads, in every mode.
set_on_site( false );
put_imported();
$as_put = serialize( $GLOBALS['pmeta'] );
new_request();
$differs    = WPCPM_Certificate_Codes::compare_imported();
$answered[] = $differs;
ck( 'off: compare_imported() answers the one whose code differs from its track\'s kept code, by its key and its track\'s key', $differs, array( array( 'key' => 'enrSITE0000000C02', 'track' => 'track-a' ) ) );
ck( 'read in one query of the enrollments, by the graduation\'s meta, and one priming of all of them',
	array( enrollment_queries(), isset( $GLOBALS['pqueries'][0]['meta_key'] ) ? $GLOBALS['pqueries'][0]['meta_key'] : null, array_key_exists( 'meta_value', isset( $GLOBALS['pqueries'][0] ) ? $GLOBALS['pqueries'][0] : array() ), $GLOBALS['primed'] ),
	array( 1, WPCPM_Enrollments::META_GRADUATION, false, array( array( 5001, 5002, 5003, 5004 ) ) ) );
ck( 'and it writes nothing: no meta, no option, no statement, no action, every enrollment as it was',
	array( $GLOBALS['meta_writes'], $GLOBALS['opt_writes'], $GLOBALS['wpdb']->statements, $GLOBALS['fired'], serialize( $GLOBALS['pmeta'] ) === $as_put ),
	array( array(), array(), array(), array(), true ) );
set_on_site( true );
new_request();
$answered[] = WPCPM_Certificate_Codes::compare_imported();
ck( 'site mode, not frozen: the same answer, and still nothing written, the equal copy keeping its seal',
	array( end( $answered ), $GLOBALS['meta_writes'], $GLOBALS['wpdb']->statements, $GLOBALS['fired'], serialize( $GLOBALS['pmeta'] ) === $as_put ),
	array( $differs, array(), array(), array(), true ) );

// settle_imported() is the writer: off it reads the mode and nothing else.
set_on_site( false );
new_request();
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'off: settle_imported() answers the three zeros', end( $answered ), $zeros );
ck( 'off: having read the settings and nothing else, written nothing and let go of no copy',
	array( $GLOBALS['opt_reads'], $GLOBALS['post_reads'], $GLOBALS['meta_reads'], $GLOBALS['pqueries'], $GLOBALS['meta_writes'], $GLOBALS['wpdb']->statements, serialize( $GLOBALS['pmeta'] ) === $as_put, $GLOBALS['cache_deletes'] ),
	array( $mode_reads, array(), array(), array(), array(), array(), true, array() ) );

set_on_site( true );
set_frozen( true );
new_request();
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'site mode, frozen: nothing dropped and nothing written, and the one that differs and the two it cannot judge are counted all the same', array( end( $answered ), $GLOBALS['meta_writes'], $GLOBALS['fired'], serialize( $GLOBALS['pmeta'] ) === $as_put ), array( array( 'dropped' => 0, 'differs' => 1, 'left' => 2 ), array(), array(), true ) );
new_request();
$answered[] = WPCPM_Certificate_Codes::compare_imported();
ck( 'site mode, frozen: compare_imported() reads on, the same answer, and writes nothing', array( end( $answered ), $GLOBALS['meta_writes'], $GLOBALS['wpdb']->statements, serialize( $GLOBALS['pmeta'] ) === $as_put ), array( $differs, array(), array(), true ) );
set_frozen( false );

$seals   = array( graduation_of( 5002 )['code'], graduation_of( 5003 )['code'], graduation_of( 5004 )['code'] );
$dropped = graduation_of( 5001 )['code'];
new_request();
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'site mode, not frozen: the equal copy dropped, one that differs, two it cannot judge (a seal that does not open, a track with no kept code)', end( $answered ), array( 'dropped' => 1, 'differs' => 1, 'left' => 2 ) );
ck( 'the equal one\'s graduation lost its code, kept its date and its day, and names the track the copy was judged equal to; the other three keep their seals byte for byte',
	array( graduation_of( 5001 ), array( graduation_of( 5002 )['code'], graduation_of( 5003 )['code'], graduation_of( 5004 )['code'] ) === $seals ),
	array( array( 'code_date' => '2026-06-30', 'date' => '2026-06-30', 'track' => 'track-a' ), true ) );
$drop_wrote = meta_written( 5001 );
ck( 'the dropped seal is nowhere any more: in no meta row of any post and in no option; the drop wrote the graduation and its one history row\'s seven rows, and no option',
	array( seals_elsewhere( array( $dropped ) ), $drop_wrote[0], count( $drop_wrote[1] ), isset( $drop_wrote[1][0] ) ? array( $drop_wrote[1][0]['type'], count( $drop_wrote[1][0]['keys'] ), count( preg_grep( '/^_wpcpm_log_/', $drop_wrote[1][0]['keys'] ) ) ) : null, $GLOBALS['opt_writes'] ),
	array( array(), array( WPCPM_Enrollments::META_GRADUATION ), 1, array( WPCPM_Institution_Audit::POST_TYPE, 7, 7 ), array() ) );
ck( 'the drop is one patch of nobody\'s on the system ground, its history row saying only that the graduation changed',
	history_of( 'enrSITE0000000C01' ), array( array( 'enrollment_changed', 0, 'system', 'Graduation changed.', array( 'graduation' => array( 'changed' => true ) ) ) ) );
ck( 'the student goes on reading the code, now the track\'s kept one', WPCPM_Certificate_Codes::for_enrollment( as_read( 5001 ), 91 ), 'CODE-MARKER-A' );
new_request();
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'run again it drops nothing more and writes nothing', array( end( $answered ), $GLOBALS['meta_writes'], $GLOBALS['fired'] ), array( array( 'dropped' => 0, 'differs' => 1, 'left' => 2 ), array(), array() ) );
$every_meta = serialize( $GLOBALS['pmeta'] );
ck( 'and no meta row holds a code in the clear, or a 64-character hex string a hash of one would be', array( false !== strpos( $every_meta, 'CODE-MARKER' ), preg_match( '/[0-9a-f]{64}/i', $every_meta ) ), array( false, 0 ) );

// The code's track, the enrollments passed over, and the batch the drops are made in.
put_imported( true );
new_request();
$GLOBALS['on_action'] = static function () {
	$GLOBALS['depths'][] = batch_depth();
};
$answered[] = WPCPM_Certificate_Codes::compare_imported();
ck( 'compare_imported() lists each that differs, in post order; an enrollment with no code and a removed one are in no row',
	end( $answered ), array( array( 'key' => 'enrSITE0000000C02', 'track' => 'track-a' ), array( 'key' => 'enrSITE0000000C08', 'track' => 'track-a' ) ) );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'a code is the track\'s its graduation names: an enrollment on track-b whose graduation names track-a is judged by track-a\'s code and its equal copy dropped',
	array( end( $answered ), graduation_of( 5006 ), holds_seal( 5007 ) ),
	array( array( 'dropped' => 2, 'differs' => 2, 'left' => 2 ), array( 'date' => '2026-06-30', 'track' => 'track-a' ), true ) );
ck( 'each drop is made inside one batch of the views, so the people it changed are rebuilt once', $GLOBALS['depths'], array( 1, 1 ) );

// The freeze. A loop that writes record after record asks the freeze afresh before each enrollment it would write.
// After a frozen answer it writes nothing more and does not ask again, and it reads on: the ones that differ and the
// ones it cannot judge are counted over the whole record whenever the freeze came. Seven enrollments: three equal
// (7102, 7104, 7106), two that differ, two it cannot judge.
$whole = array( 'differs' => 2, 'left' => 2 );

put_freeze_scene();
set_frozen( true );
new_request( true );
$as_put     = serialize( $GLOBALS['pmeta'] );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'frozen from the start: nothing dropped or written, the freeze\'s row read once, at the first equal copy, and the whole record counted',
	array( end( $answered ), seals_held(), fresh_reads(), $GLOBALS['meta_writes'], $GLOBALS['fired'], serialize( $GLOBALS['pmeta'] ) === $as_put ),
	array( array( 'dropped' => 0 ) + $whole, '1111111', 1, array(), array(), true ) );

// The request read "not frozen" and keeps its copy; another request begins the freeze right after the first copy is
// dropped, by a write straight into the table.
put_freeze_scene();
set_frozen( false );
new_request( true );
$not_yet              = WPCPM_People_Freeze::holds();
$GLOBALS['on_action'] = static function ( $hook ) {
	if ( 'wpcpm_enrollment_changed' === $hook ) {
		set_frozen( true );
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'the freeze begun behind the request\'s back after the first dropped copy: the second and the third are not dropped, and the run reads on to the end',
	array( $not_yet, end( $answered ), seals_held() ),
	array( false, array( 'dropped' => 1 ) + $whole, '1011111' ) );
ck( 'the freeze\'s row read before the first and the second equal copy and not again after the frozen answer; the request\'s own copy still says "not frozen", and the request believes the freeze it saw',
	array( fresh_reads(), get_option( WPCPM_People_Freeze::OPT, 'none' ), WPCPM_People_Freeze::holds() ),
	array( 2, 'none', true ) );
set_frozen( false );
new_request( true );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'a later request, the freeze lifted: the two copies left are dropped', array( end( $answered ), seals_held() ), array( array( 'dropped' => 2 ) + $whole, '1010101' ) );

// A fresh read that fails answers "frozen". Failing at the first ask; and failing at the second ask only, where a
// third ask would have answered "not frozen": nothing is written after the frozen answer all the same.
put_freeze_scene();
new_request( true );
$GLOBALS['wpdb_fail_read'] = WPCPM_People_Freeze::OPT;
$answered[]                = WPCPM_Certificate_Codes::settle_imported();
ck( 'the fresh read failing at its first ask: nothing dropped, one read of the row, the whole record counted', array( end( $answered ), seals_held(), fresh_reads() ), array( array( 'dropped' => 0 ) + $whole, '1111111', 1 ) );

put_freeze_scene();
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 2 === $nth ) {
		$GLOBALS['wpdb_fail_read'] = WPCPM_People_Freeze::OPT;
	} else {
		unset( $GLOBALS['wpdb_fail_read'] );
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'the fresh read failing at its second ask only: the first copy dropped, the second and the third not, and the row not asked a third time',
	array( end( $answered ), seals_held(), fresh_reads() ),
	array( array( 'dropped' => 1 ) + $whole, '1011111', 2 ) );

// The daily run, the freeze begun during its codes step: the step answers its counts, and the run stops after it.
put_freeze_scene();
new_request( true );
$GLOBALS['on_action'] = static function ( $hook ) {
	if ( 'wpcpm_enrollment_changed' === $hook ) {
		set_frozen( true );
	}
};
$day        = WPCPM_Student_Graduation::daily();
$answered[] = $day['codes'];
ck( 'the daily run, the freeze begun during its codes step: codes holds the counts of the whole record, and the rebuild is not booked', array( $day['codes'], $day['views'], seals_held() ), array( array( 'dropped' => 1 ) + $whole, 'wpcpm_people_frozen', '1011111' ) );
set_frozen( false );

// A copy is dropped from a fresh read. Another request writes the enrollment, through the store, between the run's
// first read of it and its write; this request keeps its copies of the posts' meta, as core does, so only a read
// past its copy sees what the other wrote.
put_race_scene();
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( $today ) {
	if ( 1 === $nth ) {
		$GLOBALS['other'] = other_request(
			static function () use ( $today ) {
				return WPCPM_Student_Graduation::graduate( 'enrSITE0000000Y02', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'graduated today by another request between the read and the write: the graduation date is kept, and the copy, still equal, is dropped',
	array( $GLOBALS['other'], end( $answered ), state_of( 7202 ), graduation_of( 7202 ) ),
	array( 'graduated', array( 'dropped' => 3, 'differs' => 1, 'left' => 0 ), 'graduated', array( 'code_date' => '2026-05-05', 'date' => $today, 'track' => 'track-a' ) ) );
ck( 'in the loop, the request\'s copies of the post row and of the meta are let go for each enrollment it would write and for no other: once by the drop, before its fresh read, and twice by the store\'s writer, before its first read and under the lock; each is read from the table three times more, row and meta',
	array( array_slice( $GLOBALS['cache_deletes'], 0, 18 ), array_count_values( $GLOBALS['meta_loads'] ), array_count_values( $GLOBALS['post_loads'] ) ),
	array( array_merge( let_go_drop( 7202 ), let_go_drop( 7204 ), let_go_drop( 7205 ) ), array( 7201 => 1, 7202 => 4, 7203 => 1, 7204 => 4, 7205 => 4 ), array( 7201 => 1, 7202 => 4, 7203 => 1, 7204 => 4, 7205 => 4 ) ) );
ck( 'after the loop, the copies of every enrollment the run primed are let go, meta and row, and nothing more is read: five rows and five metas at the priming, three of each for each of the three drops',
	array( array_slice( $GLOBALS['cache_deletes'], 18 ), count( $GLOBALS['meta_loads'] ), count( $GLOBALS['post_loads'] ) ),
	array( let_go_after( array( 7201, 7202, 7203, 7204, 7205 ) ), 14, 14 ) );

put_race_scene();
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( $both ) {
	if ( 2 === $nth ) {
		other_request(
			static function () use ( $both ) {
				return WPCPM_Enrollments::patch( 7204, array( 'answers' => $both ), 324, 'student' );
			}
		);
		$GLOBALS['other'] = graduation_of( 7204 );
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'the code\'s day recorded by the listener in another request between the read and the write: the day and the track are kept, the copy dropped, and the student reads the code',
	array( isset( $GLOBALS['other']['code_date'] ) ? $GLOBALS['other']['code_date'] : null, graduation_of( 7204 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 7204 ), 324 ) ),
	array( $today, array( 'code_date' => $today, 'date' => '', 'track' => 'track-a' ), 'CODE-MARKER-A' ) );

put_race_scene();
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( $both, $today ) {
	if ( 3 === $nth ) {
		$GLOBALS['other'] = other_request(
			static function () use ( $both, $today ) {
				WPCPM_Enrollments::patch( 7205, array( 'answers' => $both, 'hours' => '120' ), 325, 'student' );
				return WPCPM_Student_Graduation::graduate( 'enrSITE0000000Y05', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'both by another request, the day recorded and graduated today: the day, the track and the graduation date are kept, the copy dropped',
	array( $GLOBALS['other'], state_of( 7205 ), graduation_of( 7205 ) ),
	array( 'graduated', 'graduated', array( 'code_date' => $today, 'date' => $today, 'track' => 'track-a' ) ) );

put_race_scene();
$another = sealed( 'CODE-MARKER-OLD' );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( $another ) {
	if ( 1 === $nth ) {
		other_request(
			static function () use ( $another ) {
				return WPCPM_Enrollments::patch( 7202, array( 'graduation' => array( 'date' => '', 'code_date' => '2026-05-05', 'code' => $another ) ), 7, 'manager' );
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'made unequal by another request between the read and the write, its code changed: not dropped, the other request\'s seal kept byte for byte, and counted among those that differ',
	array( end( $answered ), graduation_of( 7202 ) ),
	array( array( 'dropped' => 2, 'differs' => 2, 'left' => 0 ), array( 'code' => $another, 'code_date' => '2026-05-05', 'date' => '' ) ) );

// The post row's copy is let go with the meta's. Another request removes two enrollments, gives a third, held by an
// address, its student's account, and moves a fourth to track-b, which keeps another code, then removes it, between
// the run's first read of the first and its write; this request keeps its copies of the posts' rows as of their meta,
// so only a read past them sees that an enrollment was removed, or whose it is now.
$filled = array( 'date' => '', 'code_date' => '2026-06-30' );
no_enrollments();
put_enrollment( 7301, 'enrSITE0000000P01', 331, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7302, 'enrSITE0000000P02', 0, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
$GLOBALS['pmeta'][7302][ WPCPM_Enrollments::META_EMAIL ] = array( 'student-p02@example.org' );
put_enrollment( 7303, 'enrSITE0000000P03', 333, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7304, 'enrSITE0000000P04', 334, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
$as_put = array( serialize( graduation_of( 7301 ) ), serialize( graduation_of( 7303 ) ), serialize( graduation_of( 7304 ) ) );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 1 === $nth ) {
		$GLOBALS['other'] = other_request(
			static function () {
				return array(
					WPCPM_Enrollments::remove( 'enrSITE0000000P01', 7 ),
					WPCPM_Enrollments::assign_account( 7302, 402, 7, 'manager' ),
					WPCPM_Enrollments::remove( 'enrSITE0000000P03', 7 ),
					array_keys( WPCPM_Enrollments::patch( 7304, array( 'track' => 'track-b' ), 7, 'manager' ) ),
					WPCPM_Enrollments::remove( 'enrSITE0000000P04', 7 ),
				);
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'enrollments removed by another request during the run, one before its first read is judged again, one before the run reaches it and one moved to a track with another code first: none dropped, every seal byte for byte, no row of this run about any, and none in a count',
	array( $GLOBALS['other'], end( $answered ), array( serialize( graduation_of( 7301 ) ), serialize( graduation_of( 7303 ) ), serialize( graduation_of( 7304 ) ) ) === $as_put, array_column( history_of( 'enrSITE0000000P01' ), 3 ), array_column( history_of( 'enrSITE0000000P03' ), 3 ), array_column( history_of( 'enrSITE0000000P04' ), 3 ) ),
	array( array( true, true, true, array( 'track' ), true ), array( 'dropped' => 1, 'differs' => 0, 'left' => 0 ), true, array( 'Removed from the site\'s record.' ), array( 'Removed from the site\'s record.' ), array( 'Track changed.', 'Removed from the site\'s record.' ) ) );
ck( 'one held by an address and given its student\'s account by another request during the run: its copy dropped under the account\'s lock, the one person\'s lock this run took, and the one action this run fired is that drop',
	array( $GLOBALS['posts'][7302]->post_author, holds_seal( 7302 ), array_diff_key( graduation_of( 7302 ), array( 'code' => true ) ), array_column( history_of( 'enrSITE0000000P02' ), 3 ), locks_taken(), fired_by_key() ),
	array( '402', false, array( 'code_date' => '2026-06-30', 'date' => '', 'track' => 'track-a' ), array( 'Given the student\'s account.', 'Graduation changed.' ), array( WPCPM_Enrollments::lock_name( 402 ) ), array( array( 'wpcpm_enrollment_changed', 'enrSITE0000000P02', array( 'graduation' ) ) ) ) );

// A run's later steps read afresh what the codes step primed. Five enrollments: one whose code differs, two equal
// copies, one whose seal does not open and one holding a graduation and no code. Another request changes the hours of
// all five while the run goes; a later read in the same request, as the daily run's later steps read, sees them.
$filled = array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' );
no_enrollments();
put_enrollment( 7401, 'enrSITE0000000L01', 341, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
put_enrollment( 7402, 'enrSITE0000000L02', 342, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7403, 'enrSITE0000000L03', 343, 'track-a', array(), '', $filled + array( 'code' => 'bm90IHNlYWxlZA==' ) );
put_enrollment( 7404, 'enrSITE0000000L04', 344, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7405, 'enrSITE0000000L05', 345, 'track-a', array(), '', array( 'date' => '2026-06-30' ) );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 1 === $nth ) {
		other_request(
			static function () {
				foreach ( array( 7401 => 341, 7402 => 342, 7403 => 343, 7404 => 344, 7405 => 345 ) as $id => $user ) {
					WPCPM_Enrollments::patch( $id, array( 'hours' => '77' ), $user, 'student' );
				}
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
$later      = array();
foreach ( array( 7401, 7402, 7403, 7404, 7405 ) as $id ) {
	$record       = WPCPM_Enrollments::get( $id );
	$later[ $id ] = $record['hours'];
}
ck( 'another request changes the hours of five while the run goes: a later read in the same request sees its hours for all five, the three the run did not write among them',
	array( end( $answered ), $later ),
	array( array( 'dropped' => 2, 'differs' => 1, 'left' => 1 ), array( 7401 => '77', 7402 => '77', 7403 => '77', 7404 => '77', 7405 => '77' ) ) );

no_enrollments();
new_request( true );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'no enrollment holding a graduation: nothing primed, and nothing let go', array( end( $answered ), $GLOBALS['primed'], $GLOBALS['cache_deletes'] ), array( $zeros, array(), array() ) );

// A listener of the store's action that throws stops the run at its first drop; the daily run goes on to its later
// steps after a step that throws, so what the run primed is let go all the same.
put_freeze_scene();
new_request( true );
$GLOBALS['on_action'] = static function ( $hook ) {
	if ( 'wpcpm_enrollment_changed' === $hook ) {
		throw new RuntimeException( 'A listener failed.' );
	}
};
$thrown = '';
try {
	WPCPM_Certificate_Codes::settle_imported();
} catch ( RuntimeException $fault ) {
	$thrown = $fault->getMessage();
}
unset( $GLOBALS['on_action'] );
ck( 'a listener that throws at the first drop: the run stops there, and the copies of every enrollment it primed are let go all the same, meta and row',
	array( $thrown, seals_held(), array_slice( $GLOBALS['cache_deletes'], 6 ) ),
	array( 'A listener failed.', '1011111', let_go_after( array( 7101, 7102, 7103, 7104, 7105, 7106, 7107 ) ) ) );

// Two runs at once, their loops on the same enrollments: the other run drops both equal copies while this one is
// between its first read of the first and its fresh read of it. Each copy is dropped once, and this run counts what
// its fresh reads judge: a copy already dropped holds no code, and is in no count.
$filled = array( 'date' => '2026-06-30', 'code_date' => '2026-06-30' );
no_enrollments();
put_enrollment( 7501, 'enrSITE0000000V01', 351, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7502, 'enrSITE0000000V02', 352, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 7503, 'enrSITE0000000V03', 353, 'track-a', array(), '', $filled + array( 'code' => sealed( 'CODE-MARKER-OLD' ) ) );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 1 === $nth ) {
		$GLOBALS['other'] = other_request(
			static function () {
				return WPCPM_Certificate_Codes::settle_imported();
			}
		);
	}
};
$mine       = WPCPM_Certificate_Codes::settle_imported();
$answered[] = $mine;
$answered[] = $GLOBALS['other'];
ck( 'two runs whose loops overlap on the same enrollments: the other drops both equal copies, this one drops none, writes nothing and counts what its fresh reads judge, and each copy has one history row, the other run\'s',
	array( $GLOBALS['other'], $mine, holds_seal( 7501 ), holds_seal( 7502 ), array_column( history_of( 'enrSITE0000000V01' ), 3 ), array_column( history_of( 'enrSITE0000000V02' ), 3 ), $GLOBALS['meta_writes'] ),
	array( array( 'dropped' => 2, 'differs' => 1, 'left' => 0 ), array( 'dropped' => 0, 'differs' => 1, 'left' => 0 ), false, false, array( 'Graduation changed.' ), array( 'Graduation changed.' ), array() ) );

// A dropped copy keeps its track. Three students given track-a's code, each then moved to track-b, which keeps a
// code of its own, by an Administrator: one whose copy is still there, one whose copy was dropped, one whose day the
// site recorded. Each goes on reading the code they were given.
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );
no_enrollments();
$given = array( 'date' => '', 'code_date' => '2026-06-30' );
put_enrollment( 8101, 'enrSITE0000000T01', 401, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 8102, 'enrSITE0000000T02', 402, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 8103, 'enrSITE0000000T03', 403, 'track-a', $both, '119' );
new_request( true );
WPCPM_Enrollments::patch( 8103, array( 'hours' => '120' ), 403, 'student' );
new_request( true );
$held       = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 401 ), 30 );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 401 ), $held );
$reads = static function () {
	return array( WPCPM_Certificate_Codes::for_enrollment( as_read( 8101 ), 401 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 8102 ), 402 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 8103 ), 403 ) );
};
ck( 'three students given track-a\'s code: one copy kept (its person busy), one dropped, one day recorded on the site; each reads track-a\'s code',
	array( end( $answered ), holds_seal( 8101 ), graduation_of( 8102 ), $reads() ),
	array( array( 'dropped' => 1, 'differs' => 0, 'left' => 0 ), true, array( 'code_date' => '2026-06-30', 'date' => '', 'track' => 'track-a' ), array( 'CODE-MARKER-A', 'CODE-MARKER-A', 'CODE-MARKER-A' ) ) );
$moved = array();
foreach ( array( 8101, 8102, 8103 ) as $id ) {
	new_request( true );
	$changed = WPCPM_Enrollments::patch( $id, array( 'track' => 'track-b' ), 7, 'manager' );
	$moved[] = is_array( $changed ) ? array_keys( $changed ) : $changed;
}
new_request( true );
ck( 'each moved to track-b by an Administrator: all three go on reading track-a\'s code, the one whose copy was dropped too',
	array( $moved, $reads() ),
	array( array( array( 'track' ), array( 'track' ), array( 'track' ) ), array( 'CODE-MARKER-A', 'CODE-MARKER-A', 'CODE-MARKER-A' ) ) );
WPCPM_Enrollments::patch( 8102, array( 'track' => 'track-c' ), 7, 'manager' );
new_request( true );
ck( 'and moved on to track-c, which keeps no code, the one whose copy was dropped still reads track-a\'s', WPCPM_Certificate_Codes::for_enrollment( as_read( 8102 ), 402 ), 'CODE-MARKER-A' );

// The track written is the one the copy was judged equal to, at the fresh read. Another request moves the student to
// a track that keeps the same code between the run's two reads: the fresh read judges the copy by that track.
put_track( 912, 'track-s', 'Track S', 120, array( 'S answer' => $q( true ) ), array() );
new_request( true );
$kept_s = WPCPM_Certificate_Codes::set( 'track-s', 'CODE-MARKER-A' );
no_enrollments();
put_enrollment( 8104, 'enrSITE0000000T04', 404, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 8105, 'enrSITE0000000T05', 405, 'track-a', array(), '', $given + array( 'track' => '', 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 8106, 'enrSITE0000000T06', 406, 'track-a', array(), '', $given + array( 'track' => array( 'track-a' ), 'code' => sealed( 'CODE-MARKER-A' ) ) );
$as_put = serialize( $GLOBALS['pmeta'][8106] );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 1 === $nth ) {
		other_request(
			static function () {
				return WPCPM_Enrollments::patch( 8104, array( 'track' => 'track-s' ), 7, 'manager' );
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'moved by another request, between the two reads, to a track that keeps the same code: the track written is the one the fresh read judged the copy by',
	array( $kept_s, graduation_of( 8104 ) ), array( true, array( 'code_date' => '2026-06-30', 'date' => '', 'track' => 'track-s' ) ) );
ck( 'a graduation that names its track by an empty text names none, and is given the track; one whose track is no text is left as it is, seal and all, and counted among those it cannot judge',
	array( end( $answered ), graduation_of( 8105 ), serialize( $GLOBALS['pmeta'][8106] ) === $as_put ),
	array( array( 'dropped' => 2, 'differs' => 0, 'left' => 1 ), array( 'code_date' => '2026-06-30', 'date' => '', 'track' => 'track-a' ), true ) );
drop_track( 'Track S' );

// The fresh read judges by the student's track as it is now. Another request moves one student to track-b, which keeps
// another code, and one to track-c, which keeps none, between the run's two reads of them: judged by their tracks as
// they are now, neither copy is dropped, and both students go on reading the code they hold, track-a's.
no_enrollments();
put_enrollment( 8107, 'enrSITE0000000T07', 407, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
put_enrollment( 8108, 'enrSITE0000000T08', 408, 'track-a', array(), '', $given + array( 'code' => sealed( 'CODE-MARKER-A' ) ) );
$as_put = array( serialize( graduation_of( 8107 ) ), serialize( graduation_of( 8108 ) ) );
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 1 === $nth ) {
		$GLOBALS['other'] = other_request(
			static function () {
				return array(
					array_keys( WPCPM_Enrollments::patch( 8107, array( 'track' => 'track-b' ), 7, 'manager' ) ),
					array_keys( WPCPM_Enrollments::patch( 8108, array( 'track' => 'track-c' ), 7, 'manager' ) ),
				);
			}
		);
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
new_request( true );
ck( 'moved by another request, between the two reads, to a track that keeps another code and to one that keeps none: neither dropped, one differs and one cannot be judged, both seals byte for byte, and both students read track-a\'s code',
	array( $GLOBALS['other'], end( $answered ), array( serialize( graduation_of( 8107 ) ), serialize( graduation_of( 8108 ) ) ) === $as_put, WPCPM_Certificate_Codes::for_enrollment( as_read( 8107 ), 407 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 8108 ), 408 ) ),
	array( array( array( 'track' ), array( 'track' ) ), array( 'dropped' => 0, 'differs' => 1, 'left' => 1 ), true, 'CODE-MARKER-A', 'CODE-MARKER-A' ) );

// A graduation whose track is null names none, as a missing key or an empty text: the drop gives it the judged track.
no_enrollments();
put_enrollment( 8109, 'enrSITE0000000T09', 409, 'track-a', array(), '', $given + array( 'track' => null, 'code' => sealed( 'CODE-MARKER-A' ) ) );
new_request( true );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'a graduation whose track is null names no track: the copy is dropped and given the track it was judged equal to',
	array( end( $answered ), holds_seal( 8109 ), array_diff_key( graduation_of( 8109 ), array( 'code' => true ) ) ),
	array( array( 'dropped' => 1, 'differs' => 0, 'left' => 0 ), false, array( 'code_date' => '2026-06-30', 'date' => '', 'track' => 'track-a' ) ) );

// Equal means equal: a code that differs from its track's by letter case alone, and one that begins with the track's
// whole code, both differ.
put_imported();
put_enrollment( 5010, 'enrSITE0000000C10', 99, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code' => sealed( strtolower( 'CODE-MARKER-A' ) ) ) );
put_enrollment( 5011, 'enrSITE0000000C11', 110, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code' => sealed( 'CODE-MARKER-A' . '-MORE' ) ) );
new_request( true );
$answered[] = WPCPM_Certificate_Codes::compare_imported();
$rows       = end( $answered );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'a code in another letter case, and one that begins with the track\'s whole code: both differ, both are listed, neither is dropped',
	array( array_column( $rows, 'key' ), end( $answered ), holds_seal( 5010 ), holds_seal( 5011 ) ),
	array( array( 'enrSITE0000000C02', 'enrSITE0000000C10', 'enrSITE0000000C11' ), array( 'dropped' => 1, 'differs' => 3, 'left' => 2 ), true, true ) );

put_imported();
new_request();
$GLOBALS['wpdb_fail_read'] = WPCPM_People_Freeze::OPT;
$answered[]                = WPCPM_Certificate_Codes::settle_imported();
ck( 'a fresh read of the freeze that fails is a freeze: nothing dropped, the rest counted', array( end( $answered ), holds_seal( 5001 ) ), array( array( 'dropped' => 0, 'differs' => 1, 'left' => 2 ), true ) );

// An equal copy the store refuses to patch is left for the next run.
new_request();
$held       = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 91 ), 30 );
$answered[] = WPCPM_Certificate_Codes::settle_imported();
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 91 ), $held );
ck( 'an equal copy whose person is being changed elsewhere stays, in no count, and the run goes on to the others', array( '' !== $held, end( $answered ), holds_seal( 5001 ) ), array( true, array( 'dropped' => 0, 'differs' => 1, 'left' => 2 ), true ) );

// The enrollments' daily run names the writer by is_callable() and call_user_func(), and keeps its answer under `codes`.
new_request();
$day        = WPCPM_Student_Graduation::daily();
$answered[] = $day['codes'];
ck( 'the daily run reaches settle_imported(), and its codes key holds the three counts', array( is_callable( array( 'WPCPM_Certificate_Codes', 'settle_imported' ) ), $day['codes'], holds_seal( 5001 ) ), array( true, array( 'dropped' => 1, 'differs' => 1, 'left' => 2 ), false ) );
set_on_site( false );
new_request();
$day = WPCPM_Student_Graduation::daily();
ck( 'with the setting off the daily run asks it nothing: codes is null', $day['codes'], null );
set_on_site( true );

// Many enrollments: the two functions read them as unruled() does.
foreach ( array( 3, 30 ) as $many ) {
	no_enrollments();
	for ( $i = 0; $i < $many; $i++ ) {
		put_enrollment( 6000 + $i, sprintf( 'enrSITE00000%05d', $i ), 200 + $i, 'track-a', array(), '', array( 'date' => '2026-06-30', 'code' => $sealed_old ) );
	}
	new_request();
	$rows       = WPCPM_Certificate_Codes::compare_imported();
	$answered[] = $rows;
	$reads      = array( enrollment_queries(), count( $GLOBALS['primed'] ), count( isset( $GLOBALS['primed'][0] ) ? $GLOBALS['primed'][0] : array() ) );
	new_request();
	$counts     = WPCPM_Certificate_Codes::settle_imported();
	$answered[] = $counts;
	ck( "$many enrollments whose codes differ: each function makes one query of the enrollments and one priming of all of them, and settle_imported() writes nothing",
		array( count( $rows ), $reads, $counts, enrollment_queries(), count( $GLOBALS['primed'] ), $GLOBALS['meta_writes'] ),
		array( $many, array( 1, 1, $many ), array( 'dropped' => 0, 'differs' => $many, 'left' => 0 ), 1, 1, array() ) );
}
no_enrollments();
set_on_site( false );

echo "=== Each writer of a graduation writes its own keys, from a fresh read under the person's lock ===\n";

set_on_site( true );
WPCPM_Certificate_Codes::delete_all();
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );

/** Every seal made so far that one of this request's actions holds. */
function seals_fired() {
	$fired = serialize( $GLOBALS['fired'] );
	return array_values( array_filter( $GLOBALS['seals'], static function ( $seal ) use ( $fired ) { return false !== strpos( $fired, $seal ); } ) );
}

// The listener: another request graduates the student in the moment the listener takes the person's lock, after the
// listener read the enrollment and judged its rule met.
no_enrollments();
$own_seal = sealed( 'CODE-MARKER-OLD' );
put_enrollment( 4017, 'enrSITE0000000017', 87, 'track-a', $one, '120', array( 'code' => $own_seal ) );
new_request( true );
$GLOBALS['on_action'] = static function ( $hook ) use ( $today ) {
	if ( 'wpcpm_enrollment_changed' !== $hook ) {
		return;
	}
	unset( $GLOBALS['on_action'] );
	$GLOBALS['at_person_lock'] = static function () use ( $today ) {
		$GLOBALS['other'] = other_request(
			static function () use ( $today ) {
				return WPCPM_Student_Graduation::graduate( 'enrSITE0000000017', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
			}
		);
	};
};
WPCPM_Enrollments::patch( 4017, array( 'answers' => $both ), 87, 'student' );
ck( 'the listener: a graduation another request made between the listener\'s read and its write is kept, with the day and the track written beside it and the seal as it was',
	array( $GLOBALS['other'], state_of( 4017 ), graduation_of( 4017 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 4017 ), 87 ) ),
	array( 'graduated', 'graduated', array( 'code' => $own_seal, 'code_date' => $today, 'date' => $today, 'track' => 'track-a' ), 'CODE-MARKER-OLD' ) );
ck( 'and the listener\'s action hands over the word sealed where the code is, and no action of this request holds a seal',
	array( isset( $GLOBALS['fired'][1][2]['graduation'] ) ? array( $GLOBALS['fired'][1][2]['graduation']['from']['code'] ?? null, $GLOBALS['fired'][1][2]['graduation']['to']['code'] ?? null ) : null, seals_fired() ),
	array( array( 'sealed', 'sealed' ), array() ) );

// The drop: another request graduates the student in the moment the drop takes the person's lock, after the drop's
// own fresh read judged the copy equal.
put_race_scene();
new_request( true );
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( $today ) {
	if ( 1 === $nth ) {
		$GLOBALS['at_person_lock'] = static function () use ( $today ) {
			$GLOBALS['other'] = other_request(
				static function () use ( $today ) {
					return WPCPM_Student_Graduation::graduate( 'enrSITE0000000Y02', $today, array( 'actor' => 7, 'ground' => 'manager' ) );
				}
			);
		};
	}
};
$answered[] = WPCPM_Certificate_Codes::settle_imported();
ck( 'the drop: a graduation another request made between the drop\'s fresh read and its write is kept, the code taken out and the track written beside it',
	array( $GLOBALS['other'], end( $answered ), state_of( 7202 ), graduation_of( 7202 ), WPCPM_Certificate_Codes::for_enrollment( as_read( 7202 ), 322 ) ),
	array( 'graduated', array( 'dropped' => 3, 'differs' => 1, 'left' => 0 ), 'graduated', array( 'code_date' => '2026-05-05', 'date' => $today, 'track' => 'track-a' ), 'CODE-MARKER-A' ) );
ck( 'and each drop\'s action hands over the word sealed where the code was, none where it is gone, and no action of this request holds a seal',
	array( array_map( static function ( $fired ) { return array( $fired[1], $fired[2]['graduation']['from']['code'] ?? null, array_key_exists( 'code', $fired[2]['graduation']['to'] ) ); }, $GLOBALS['fired'] ), seals_fired() ),
	array( array( array( 'enrSITE0000000Y02', 'sealed', false ), array( 'enrSITE0000000Y04', 'sealed', false ), array( 'enrSITE0000000Y05', 'sealed', false ) ), array() ) );
no_enrollments();
set_on_site( false );

echo "=== What a track's page of the Track Builder asks and writes ===\n";

$codes_before = $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ];
$code_a       = static function () { return WPCPM_Secret::unseal_from_option( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-a'] ?? '' ); };
WPCPM_Certificate_Codes::delete_all();
$none = WPCPM_Certificate_Codes::mark( 'track-a' );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );
$one = WPCPM_Certificate_Codes::mark( 'track-a' );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
$two = WPCPM_Certificate_Codes::mark( 'track-a' );
ck( 'the mark of a track\'s code is another one after every set(), the same code again among them, and stays while nobody sets one', array( count( array_unique( array( $none, $one, $two, WPCPM_Certificate_Codes::mark( 'track-b' ) ) ) ), WPCPM_Certificate_Codes::mark( 'track-a' ) === $two ), array( 4, true ) );

new_request();
ck( 'set() from a page drawn before the code was changed is refused, and writes nothing', array( refusal( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-N', $one ) ), $GLOBALS['opt_writes'], $code_a() ), array( array( 'wpcpm_code_changed', 'The code was changed or removed in the meantime.' ), array(), 'CODE-MARKER-A' ) );
ck( 'and remove() the same', array( refusal( WPCPM_Certificate_Codes::remove( 'track-a', $one ) ), $GLOBALS['opt_writes'], $code_a() ), array( array( 'wpcpm_code_changed', 'The code was changed or removed in the meantime.' ), array(), 'CODE-MARKER-A' ) );
ck( 'set() from a page drawn from this code keeps the new one', array( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-N', $two ), $code_a() ), array( true, 'CODE-MARKER-N' ) );

// Each write is made to what the option holds inside the lock, not to what this request read before.
new_request( true );
WPCPM_Certificate_Codes::has( 'track-a' );
other_request( static function () { WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-O' ); } );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
ck( 'a code another request kept for another track since this one read the option is not lost', array( $code_a(), WPCPM_Secret::unseal_from_option( $GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ]['track-b'] ) ), array( 'CODE-MARKER-A', 'CODE-MARKER-O' ) );
ck( 'and the lock is given back', array_key_exists( 'wpcpm_certificate_codes_lock', $GLOBALS['opts'] ), false );

new_request();
$GLOBALS['opts']['wpcpm_certificate_codes_lock'] = ( time() + 600 ) . ' somebody';
ck( 'while somebody else is saving a code, set() and remove() write nothing and say so', array( refusal( WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-N' ) ), refusal( WPCPM_Certificate_Codes::remove( 'track-a' ) ), $GLOBALS['opt_writes'] ), array( array( 'wpcpm_code_busy', 'Nothing was changed: another code is being saved right now. Try again in a moment.' ), array( 'wpcpm_code_busy', 'Nothing was changed: another code is being saved right now. Try again in a moment.' ), array() ) );
unset( $GLOBALS['opts']['wpcpm_certificate_codes_lock'] );

ck( 'remove() takes away the code of that track alone', array( WPCPM_Certificate_Codes::remove( 'track-a', WPCPM_Certificate_Codes::mark( 'track-a' ) ), WPCPM_Certificate_Codes::has( 'track-a' ), WPCPM_Certificate_Codes::has( 'track-b' ), $GLOBALS['autoload'][ WPCPM_Certificate_Codes::OPT ] ), array( true, false, true, false ) );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
$GLOBALS['refuse_option'] = WPCPM_Certificate_Codes::OPT;
ck( 'a removal the database refuses says so, and the code stays', array( refusal( WPCPM_Certificate_Codes::remove( 'track-b' ) ), WPCPM_Certificate_Codes::has( 'track-b' ) ), array( array( 'wpcpm_code_removal', 'The code was not removed: the site could not write it down.' ), true ) );
unset( $GLOBALS['refuse_option'] );
WPCPM_Certificate_Codes::remove( 'track-a' );
WPCPM_Certificate_Codes::remove( 'track-b' );
ck( 'the last code taken away takes the option with it', array_key_exists( WPCPM_Certificate_Codes::OPT, $GLOBALS['opts'] ), false );
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
WPCPM_Certificate_Codes::set( 'track-b', 'CODE-MARKER-B' );

// A fault on the way out of set() names no code: PHP writes the arguments of every call into the trace it logs.
$args_kept = ini_set( 'zend.exception_ignore_args', '0' );
// A server set up for production cuts every text in a trace to nothing (php.ini-production), which would hide the call as well as a code.
$text_kept = ini_set( 'zend.exception_string_param_max_len', '15' );
$GLOBALS['wpdb']->before_code = static function () { throw new RuntimeException( 'the database went away' ); };
$trace = 'nothing was thrown';
try { WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-T' ); } catch ( RuntimeException $fault ) { $trace = $fault->getTraceAsString() . serialize( array_map( static function ( $call ) { return array( $call['function'], array_filter( $call['args'] ?? array(), 'is_scalar' ) ); }, $fault->getTrace() ) ); }
$GLOBALS['wpdb']->before_code = null;
ini_set( 'zend.exception_ignore_args', (string) $args_kept );
ini_set( 'zend.exception_string_param_max_len', (string) $text_kept );
ck( 'a fault in the middle of set() leaves a trace that names the call and not the code', array( false !== strpos( $trace, "'track-a'" ), false !== strpos( $trace, 'CODE-MARKER' ) ), array( true, false ) );

// Who reads the kept code of track-a: judged beside the reader itself, for every enrollment.
set_on_site( true );
new_request();
$day = array( 'code_date' => '2026-06-01' );
put_enrollment( 7301, 'enrSITE0000000Z01', 331, 'track-a', array(), '', $day );
put_enrollment( 7302, 'enrSITE0000000Z02', 332, 'track-b', array(), '', $day + array( 'track' => 'track-a' ) );
put_enrollment( 7303, 'enrSITE0000000Z03', 333, 'track-a', array(), '', $day + array( 'track' => 'track-b' ) );
put_enrollment( 7304, 'enrSITE0000000Z04', 334, 'track-a', array(), '', $day + array( 'code' => sealed( 'CODE-MARKER-E' ) ) );
put_enrollment( 7305, 'enrSITE0000000Z05', 335, 'track-a', array(), '', array( 'date' => '2026-06-01' ) );
put_enrollment( 7306, 'enrSITE0000000Z06', 0, 'track-a', array(), '', $day );
put_enrollment( 7307, 'enrSITE0000000Z07', 337, 'track-a', array(), '', $day, WPCPM_People_Keys::STATUS_REMOVED );
put_enrollment( 7308, 'enrSITE0000000Z08', 338, 'track-a' );
$reads = static function () {
	$read = array();
	foreach ( range( 7301, 7308 ) as $id ) { $read[ $id ] = WPCPM_Certificate_Codes::for_enrollment( WPCPM_Enrollments::get( $id ), (int) $GLOBALS['posts'][ $id ]->post_author ); }
	return $read;
};
$old = $reads();
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-N' );
$new = $reads();
new_request();
$count = WPCPM_Certificate_Codes::readers( 'track-a' );
ck( 'readers() is as many as read another code once it is replaced: not one with a code of their own, of another track, with no day, no account or an enrollment that was removed', array( array_keys( array_diff_assoc( $new, $old ) ), $count, WPCPM_Certificate_Codes::readers( 'track-b' ) ), array( array( 7301, 7302 ), 2, 1 ) );
ck( 'counted in one query of the enrollments, with nothing written', array( enrollment_queries(), $GLOBALS['opt_writes'], $GLOBALS['meta_writes'] ), array( 2, array(), array() ) );
WPCPM_Certificate_Codes::remove( 'track-a' );
ck( 'with no code kept it is as many as read one as soon as it is set', WPCPM_Certificate_Codes::readers( 'track-a' ), 2 );
set_on_site( false );
new_request();
ck( 'with the setting off no student reads a code on the site, and no enrollment is read', array( WPCPM_Certificate_Codes::readers( 'track-a' ), enrollment_queries() ), array( 0, 0 ) );
no_enrollments();

// Who has met the rule of track-a and has no code day: the students a rule saved after their last change finds.
$put_waiting = static function () use ( $both, $day ) {
	no_enrollments();
	put_enrollment( 7401, 'enrSITE0000000W01', 341, 'track-a', $both, '120' );
	put_enrollment( 7402, 'enrSITE0000000W02', 342, 'track-a', $both, '120', $day );
	put_enrollment( 7403, 'enrSITE0000000W03', 343, 'track-a', array( 'First answer' => 'Yes' ), '120' );
	put_enrollment( 7404, 'enrSITE0000000W04', 344, 'track-a', $both, '119' );
	put_enrollment( 7405, 'enrSITE0000000W05', 345, 'track-a', $both, '120', array(), WPCPM_People_Keys::STATUS_REMOVED );
	put_enrollment( 7406, 'enrSITE0000000W06', 346, 'track-a', $both, '130', array( 'date' => '2026-06-30' ) );
	put_enrollment( 7407, 'enrSITE0000000W07', 347, 'track-b', array( 'Only answer' => 'Yes' ), '' );
	put_enrollment( 7408, 'enrSITE0000000W08', 348, 'track-a', $both, '120' );
	new_request( true );
	$GLOBALS['fired'] = array();
};
WPCPM_Certificate_Codes::set( 'track-a', 'CODE-MARKER-A' );
$days = static function () { return array_map( static function ( $id ) { return graduation_of( $id )['code_date'] ?? ''; }, array( 7401, 7402, 7406, 7408 ) ); };
set_on_site( true );
$put_waiting();
ck( 'waiting() names the students of the track who have met its rule and have no code day, in one query, with nothing written', array( WPCPM_Certificate_Codes::waiting( 'track-a' ), enrollment_queries(), $GLOBALS['meta_writes'], $GLOBALS['opt_writes'] ), array( array( 7401, 7406, 7408 ), 1, array(), array() ) );
ck( 'and none of a track with no rule, or of no track', array( WPCPM_Certificate_Codes::waiting( 'track-c' ), WPCPM_Certificate_Codes::waiting( 'nowhere' ), WPCPM_Certificate_Codes::waiting( '' ) ), array( array(), array(), array() ) );
$depths = array();
$put_waiting();
$GLOBALS['on_action'] = static function ( $hook ) use ( &$depths ) { if ( 'wpcpm_enrollment_changed' === $hook ) { $depths[] = batch_depth(); } };
$shown                = WPCPM_Certificate_Codes::show( 'track-a', 7 );
$GLOBALS['on_action'] = null;
ck( 'show() records the day of each of them, one by one, in one batch of the views, and leaves the day that was there', array( $shown, $days(), $depths ), array( array( 'shown' => 3, 'left' => 0 ), array( $today, '2026-06-01', $today, $today ), array( 1, 1, 1 ) ) );
ck( 'beside what the graduation held, with the track, as a change of an answer does', array( graduation_of( 7401 ), graduation_of( 7406 ) ), array( $day_set, array( 'code_date' => $today, 'date' => '2026-06-30', 'track' => 'track-a' ) ) );
ck( 'the student\'s own history says who did it, and on what ground', array_map( static function ( $row ) { return array( $row[1], $row[2] ); }, history_of( 'enrSITE0000000W01' ) ), array( array( 7, 'manager' ) ) );
ck( 'then they read the code, and nobody waits', array( WPCPM_Certificate_Codes::for_enrollment( as_read( 7401 ), 341 ) === $code_a(), '' !== $code_a(), WPCPM_Certificate_Codes::waiting( 'track-a' ), WPCPM_Certificate_Codes::show( 'track-a', 7 ) ), array( true, true, array(), array( 'shown' => 0, 'left' => 0 ) ) );

// Who has met the rule and is left out all the same: nobody reads a code there.
$put_states = static function () use ( $both ) {
	no_enrollments();
	foreach ( array( 'enrolled', 'paused', 'pending', 'graduated', 'registered', 'dropped_out', 'not_moving_forward', 'failed', 'spam', 'archived', '' ) as $n => $state ) {
		put_enrollment( 7421 + $n, 'enrSITE00000000S' . $n, 361 + $n, 'track-a', $both, '120' );
		$GLOBALS['pmeta'][ 7421 + $n ][ WPCPM_Enrollments::META_STATE ] = array( $state );
		$GLOBALS['pmeta'][ 7421 + $n ][ WPCPM_Enrollments::META_EMAIL ] = array( 'student' . $n . '@example.org' );
	}
	put_enrollment( 7441, 'enrSITE0000000N0A', 0, 'track-a', $both, '120' );
	put_enrollment( 7442, 'enrSITE0000000E0A', 382, 'track-a', $both, '120' );
	$GLOBALS['pmeta'][7442][ WPCPM_Enrollments::META_NAME ] = array( 'Erased' );
	new_request( true );
};
$dated = static function () { return array_values( array_filter( array_merge( range( 7421, 7431 ), array( 7441, 7442 ) ), static function ( $id ) { return '' !== ( graduation_of( $id )['code_date'] ?? '' ); } ) ); };
$put_states();
ck( 'the erased one of these is one the store knows as erased', array( WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( 7442 ) ), WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( 7421 ) ) ), array( true, false ) );
ck( 'waiting() names those on the track, paused, waiting for graduation and graduated; not one that ended without graduating, one with no account or an erased one', WPCPM_Certificate_Codes::waiting( 'track-a' ), array( 7421, 7422, 7423, 7424 ) );
ck( 'and show() records no day for the others', array( WPCPM_Certificate_Codes::show( 'track-a', 7 ), $dated() ), array( array( 'shown' => 4, 'left' => 0 ), array( 7421, 7422, 7423, 7424 ) ) );
$put_states();
$moved                    = null;
$GLOBALS['at_fresh_read'] = static function ( $nth ) use ( &$moved ) {
	if ( 3 === $nth ) {
		other_request( static function () use ( &$moved ) { $moved = WPCPM_Enrollment_States::move( 'enrSITE00000000S1', 'dropped_out', array( 'ground' => 'system', 'reason' => 'Withdrew' ) ); } );
	}
};
$shown                    = WPCPM_Certificate_Codes::show( 'track-a', 7 );
$GLOBALS['at_fresh_read'] = null;
new_request();
ck( 'nor for one who drops out while it runs', array( $moved, $shown, $dated() ), array( true, array( 'shown' => 3, 'left' => 0 ), array( 7421, 7423, 7424 ) ) );

$put_waiting();
set_frozen( true );
ck( 'show() while the record is frozen writes nothing and says so', array( refusal( WPCPM_Certificate_Codes::show( 'track-a', 7 ) ), $GLOBALS['meta_writes'], $days() ), array( array( 'wpcpm_code_frozen', 'Nothing was changed: the students\' records cannot be changed right now.' ), array(), array( '', '2026-06-01', '', '' ) ) );
set_frozen( false );

$put_waiting();
$GLOBALS['at_fresh_read'] = static function ( $nth ) { if ( 3 === $nth ) { set_frozen( true ); } };
$shown                    = WPCPM_Certificate_Codes::show( 'track-a', 7 );
$GLOBALS['at_fresh_read'] = null;
set_frozen( false );
ck( 'a freeze that begins on the way stops it there: one is shown the code, and two are left', array( $shown, $days() ), array( array( 'shown' => 1, 'left' => 2 ), array( $today, '2026-06-01', '', '' ) ) );
new_request( true );
ck( 'and pressed again it does the rest', array( WPCPM_Certificate_Codes::show( 'track-a', 7 ), $days() ), array( array( 'shown' => 2, 'left' => 0 ), array( $today, '2026-06-01', $today, $today ) ) );

$put_waiting();
$GLOBALS['opts'][ WPCPM_Enrollments::LOCK_PREFIX . '346' ] = ( time() + 600 ) . ' somebody';
$shown = WPCPM_Certificate_Codes::show( 'track-a', 7 );
unset( $GLOBALS['opts'][ WPCPM_Enrollments::LOCK_PREFIX . '346' ] );
ck( 'a student whose record somebody else is saving is left, and the others are not', array( $shown, $days() ), array( array( 'shown' => 2, 'left' => 1 ), array( $today, '2026-06-01', '', $today ) ) );

// Another request, between this run's first read of a student and its write.
$put_waiting();
$GLOBALS['at_fresh_read'] = static function ( $nth ) {
	if ( 3 === $nth ) {
		other_request( static function () {
			WPCPM_Enrollments::patch_entries( 7406, 'graduation', array( 'code_date' => '2026-05-05', 'track' => 'track-a' ), array(), 0, 'system' );
			WPCPM_Enrollments::patch( 7408, array( 'answers' => array( 'First answer' => 'Yes' ) ), 348, 'student' );
		} );
	}
};
$shown                    = WPCPM_Certificate_Codes::show( 'track-a', 7 );
$GLOBALS['at_fresh_read'] = null;
new_request();
ck( 'a day recorded by another request in the meantime stays, and a student who no longer meets the rule gets none', array( $shown, $days() ), array( array( 'shown' => 1, 'left' => 0 ), array( $today, '2026-06-01', '2026-05-05', '' ) ) );

$put_waiting();
set_on_site( false );
new_request();
ck( 'with the setting off nobody waits, nothing is written and no enrollment is read', array( WPCPM_Certificate_Codes::waiting( 'track-a' ), WPCPM_Certificate_Codes::show( 'track-a', 7 ), enrollment_queries(), $GLOBALS['meta_writes'] ), array( array(), array( 'shown' => 0, 'left' => 0 ), 0, array() ) );
no_enrollments();
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ] = $codes_before;

echo "=== No code in the clear ===\n";

// Read off the source with its comments removed: the class hands a code to no line it prints, logs or throws.
$source = '';
foreach ( token_get_all( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php' ) ) as $token ) {
	if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
		$source .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
		continue;
	}
	$source .= is_array( $token ) ? $token[1] : $token;
}
$cli_lines = preg_match_all( '/WP_CLI::\w+\(([^;]*);/', $source, $found ) ? $found[1] : array();
ck( 'no line the command prints names the code typed, its length or a part of it', array_values( array_filter( $cli_lines, static function ( $line ) { return 1 === preg_match( '/\$typed|\$code|strlen|substr|mb_/', $line ); } ) ), array() );
ck( 'the class logs nothing, throws nothing and writes no history', preg_match( '/error_log|trigger_error|\bthrow\b|var_dump|print_r|var_export|\becho\b|\bprint\b|WPCPM_Institution_Audit|do_action/', $source ), 0 );

$every_option = serialize( $GLOBALS['opts'] );
$every_meta   = serialize( $GLOBALS['pmeta'] );
ck( 'no option and no meta row holds a code in the clear', array( false !== strpos( $every_option, 'CODE-MARKER' ), false !== strpos( $every_meta, 'CODE-MARKER' ) ), array( false, false ) );
ck( 'the class hashes one thing, the seal a mark is made of, which is another one every time, and never a code',
	preg_match_all( '/wp_hash\s*\(([^;]*);/', $source, $hashed ) ? $hashed[1] : array(), array( " 'wpcpm-certificate-code|' . \$track_key . '|' . ( is_string( \$sealed ) ? \$sealed : '' ) )" ) );
ck( 'beside that it hashes nothing and measures nothing: two codes are compared by hash_equals(), once, and nowhere else',
	array( preg_match( '/\b(?:md5|sha1|crc32|hash|hash_hmac|fingerprint|strlen|mb_strlen|similar_text|levenshtein|soundex|metaphone)\s*\(/', $source ), substr_count( $source, 'hash_equals(' ) ),
	array( 0, 1 ) );

// What the two functions answered, and every history row written above: none holds a code, a part of one, a seal, or
// a hash of one.
$GLOBALS['seals'][] = $sealed_old;
$holds_a_seal       = static function ( $text ) {
	foreach ( $GLOBALS['seals'] as $sealed ) {
		if ( false !== strpos( $text, $sealed ) ) {
			return true;
		}
	}
	return false;
};
$every_answer = serialize( $answered );
ck( 'no answer of compare_imported() or settle_imported() holds a code, a part of one, a seal or a 64-character hex string',
	array( false !== strpos( $every_answer, 'MARKER' ), $holds_a_seal( $every_answer ), preg_match( '/[0-9a-f]{64}/i', $every_answer ) ),
	array( false, false, 0 ) );
$shapes = array();
foreach ( $answered as $answer ) {
	if ( is_array( $answer ) && array_key_exists( 'dropped', $answer ) ) {
		$shape                         = array( 'counts', array_keys( $answer ), array_map( 'is_int', array_values( $answer ) ) );
		$shapes[ serialize( $shape ) ] = $shape;
		continue;
	}
	foreach ( (array) $answer as $row ) {
		$shape                         = array( 'row', array_keys( $row ), array_map( 'is_string', array_values( $row ) ) );
		$shapes[ serialize( $shape ) ] = $shape;
	}
}
ck( 'a row of compare_imported() is an enrollment\'s key and a track\'s key and nothing else; an answer of settle_imported() is three whole numbers and nothing else',
	array_values( $shapes ),
	array( array( 'row', array( 'key', 'track' ), array( true, true ) ), array( 'counts', array( 'dropped', 'differs', 'left' ), array( true, true, true ) ) ) );
$history    = '';
$graduation = array();
foreach ( $GLOBALS['posts'] as $id => $post ) {
	if ( WPCPM_Institution_Audit::POST_TYPE !== $post->post_type ) {
		continue;
	}
	$history .= serialize( $post ) . serialize( $GLOBALS['pmeta'][ $id ] );
	$data     = $GLOBALS['pmeta'][ $id ][ WPCPM_Institution_Audit::META_DATA ][0];
	if ( is_array( $data ) && array_key_exists( 'graduation', $data ) ) {
		$graduation[ serialize( $data['graduation'] ) ] = $data['graduation'];
	}
}
ck( 'no history row holds a code, a part of one, a seal or a 64-character hex string, and a row about a graduation says only that it changed',
	array( false !== strpos( $history, 'MARKER' ), $holds_a_seal( $history ), preg_match( '/[0-9a-f]{64}/i', $history ), array_values( $graduation ) ),
	array( false, false, 0, array( array( 'changed' => true ) ) ) );
ck( 'no line this suite printed holds a code in the clear', false !== strpos( $GLOBALS['printed'], 'CODE-MARKER' ), false );

echo "=== Off ===\n";

// No page, cron or hook reaches the class with the setting off: no file under includes/ names it but itself, the
// move's guard, which asks missing() and unruled() alone, behind class_exists(), and the command line, whose
// certificate_code wrapper calls command() alone, the Student Report Card, which calls for_enrollment() alone, in
// site mode, and the daily run of the enrollments, which calls settle_imported() alone, behind is_callable(), in site
// mode only, and the card Emails and codes to check, which calls compare_imported() alone, behind is_callable(), in site mode once the
// record is filled, and the certificate on a track's own page, in three files: what it says, there and on Publish, asks has(),
// readers() and waiting(), whether a code is set, how many students read it and how many wait for it; its presses keep a code with
// set(), take one away with remove() and record the day of those who wait with show(), and tell one code from the next with mark(),
// as its forms do. None of them asks for the code. The listener that writes the code's day is the class's own, hooked by its init(), and returns at
// once with the setting off. The enrollment card adds itself here, by name, with what it calls, when it comes.
$named = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$text = (string) file_get_contents( $file->getPathname() );
	if ( false !== strpos( $text, 'WPCPM_Certificate_Codes' ) ) {
		$named[] = substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) );
	}
}
sort( $named );
ck( 'no file under includes/ names WPCPM_Certificate_Codes but the class, the guard, the command line, the daily run, the card Emails and codes to check, the Student Report Card, the certificate email that names the card only when it shows a code, and the certificate on a track\'s own page', $named, array( 'includes/class-wpcpm-cli.php', 'includes/modules/class-wpcpm-certificate-codes.php', 'includes/modules/class-wpcpm-emails-codes-card.php', 'includes/modules/class-wpcpm-enrollment-emails.php', 'includes/modules/class-wpcpm-people-guard.php', 'includes/modules/class-wpcpm-student-graduation.php', 'includes/modules/class-wpcpm-student-report-form.php', 'includes/modules/class-wpcpm-track-certificate-view.php', 'includes/tools/class-wpcpm-track-certificate-press.php', 'includes/tools/class-wpcpm-track-certificate.php' ) );
$card_file = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php' );
preg_match_all( "/WPCPM_Certificate_Codes(?:::(\\w+)|')/", $card_file, $card_calls );
ck( 'the Student Report Card asks whether the class is loaded, then for_enrollment() for the account drawing it, and nothing else',
	array( array_values( array_unique( $card_calls[1] ) ), substr_count( $card_file, 'WPCPM_Certificate_Codes::for_enrollment( $enrollment, get_current_user_id() )' ) ),
	array( array( 'for_enrollment', '' ), 1 ) );
$cli_file = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php' );
preg_match_all( '/WPCPM_Certificate_Codes\W[^;]*;/', $cli_file, $cli_calls );
ck( 'the command line names it once, to call command() with what WP-CLI handed it', $cli_calls[0], array( 'WPCPM_Certificate_Codes::command( $args, $assoc_args );' ) );
$guard = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-guard.php' );
preg_match_all( "/'WPCPM_Certificate_Codes'(?:\s*,\s*'(\w+)')?/", $guard, $calls );
ck( 'the guard asks whether the class is loaded, then missing() and unruled(), and nothing else', $calls[1], array( '', 'missing', 'unruled' ) );
ck( 'and the guard makes no WPCPM_Certificate_Codes:: call of its own', 0 === preg_match( '/WPCPM_Certificate_Codes::/', $guard ), true );
$daily = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php' );
preg_match_all( "/'WPCPM_Certificate_Codes'(?:\s*,\s*'(\w+)')?/", $daily, $daily_calls );
ck( 'the daily run names it only to ask whether settle_imported() is callable, then to call it', $daily_calls[1], array( 'settle_imported', 'settle_imported' ) );
ck( 'through is_callable() and call_user_func(), and never by a WPCPM_Certificate_Codes:: call of its own', array( substr_count( $daily, "is_callable( array( 'WPCPM_Certificate_Codes', 'settle_imported' ) )" ), substr_count( $daily, "call_user_func( array( 'WPCPM_Certificate_Codes', 'settle_imported' ) )" ), preg_match( '/WPCPM_Certificate_Codes::/', $daily ) ), array( 1, 1, 0 ) );

$publish = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-publish-view.php' );
ck( 'a track\'s page Publish does not name it: it asks the certificate of the track\'s own page, whose has() is told yes or no', array( substr_count( $publish, 'Certificate_Codes' ), substr_count( $publish, 'WPCPM_Track_Certificate::of( $track )' ), (string) ( new ReflectionMethod( 'WPCPM_Certificate_Codes', 'has' ) )->getReturnType() ), array( 0, 1, 'bool' ) );

// Their comments removed, which name the class to say whose rule they follow.
$page_calls = array();
foreach ( array( 'includes/tools/class-wpcpm-track-certificate.php', 'includes/tools/class-wpcpm-track-certificate-press.php', 'includes/modules/class-wpcpm-track-certificate-view.php' ) as $file ) {
	$code = '';
	foreach ( token_get_all( (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) ) as $token ) {
		$code .= is_array( $token ) ? ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : $token[1] ) : $token;
	}
	preg_match_all( "/WPCPM_Certificate_Codes(?:::(\\w+)|')/", $code, $called );
	sort( $called[1] );
	$page_calls[] = array_values( array_unique( $called[1] ) );
}
ck( 'the certificate on a track\'s own page asks whether there is a code, how many read it and who waits for it, its presses set, remove and show one, and its forms hold the mark: none names the reader of a code, in no other way either',
	$page_calls, array( array( 'has', 'readers', 'waiting' ), array( 'mark', 'remove', 'set', 'show' ), array( 'mark' ) ) );

$checked = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-emails-codes-card.php' );
preg_match_all( "/WPCPM_Certificate_Codes(?:::(\\w+)|'\\s*,\\s*'(\\w+)')/", $checked, $checked_calls );
ck( 'the card Emails and codes to check names it only to ask whether compare_imported() is callable, to call it once, and to hear that the kept codes changed',
	array( array_values( array_filter( array_merge( $checked_calls[1], $checked_calls[2] ) ) ), substr_count( $checked, "is_callable( array( 'WPCPM_Certificate_Codes', 'compare_imported' ) )" ), substr_count( $checked, 'WPCPM_Certificate_Codes::compare_imported()' ) ),
	array( array( 'OPT', 'compare_imported', 'compare_imported' ), 1, 1 ) );
ck( 'and the change is heard without the codes: the listener is handed nothing', substr_count( $checked, "add_action( \$hook . WPCPM_Certificate_Codes::OPT, array( __CLASS__, 'on_codes' ), 10, 0 );" ), 1 );

echo "=== The number Overview keeps of the codes that differ ===\n";

// An erasure takes the sealed code with the rest, and the store's action never names a code: the count hears the name, and
// the address and the username for an enrollment whose name reads "Erased" already.
if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
	class WPCPM_People_Privacy {
		public static function carries( $post_id, $mark ) { return 'mark' === $mark; }
		public static function erasing( $post_id ) { return ''; }
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-emails-codes-card.php';
WPCPM_Emails_Codes_Card::init();
set_on_site( true );
set_frozen( false );
put_imported( true );
update_option( WPCPM_People_Views::OPT_LIST, array( 'enrollments' => array(), 'mentors' => array() ), false ); // The names, of which this check needs none.
new_request();
$kept_codes            = array( WPCPM_Emails_Codes_Card::counts()['codes'] );
$GLOBALS['opt_writes'] = array();
$erased                = WPCPM_Enrollments::erase( 5008, 7, 'mark' );
$told                  = count( array_keys( $GLOBALS['opt_writes'], WPCPM_Emails_Codes_Card::OPT_COUNT, true ) );
new_request();
$kept_codes[] = WPCPM_Emails_Codes_Card::counts()['codes'];
ck( 'a student whose code differs is erased: the code goes, the count is told once, and Overview says one less at once', array( is_array( $erased ) && in_array( 'graduation', $erased, true ), $told, $kept_codes ), array( true, 1, array( 2, 1 ) ) );

$GLOBALS['pmeta'][5002][ WPCPM_Enrollments::META_NAME ]  = array( 'Erased' );
$GLOBALS['pmeta'][5002][ WPCPM_Enrollments::META_EMAIL ] = array( 'codes@example.org' );
new_request();
$kept_codes = array( WPCPM_Emails_Codes_Card::counts()['codes'] );
$erased     = WPCPM_Enrollments::erase( 5002, 7, 'mark' );
new_request();
$kept_codes[] = WPCPM_Emails_Codes_Card::counts()['codes'];
ck( 'the same when the name was erased before and an address came back: the address alone is told, and Overview says one less at once', array( $erased, $kept_codes ), array( array( 'email', 'graduation' ), array( 1, 0 ) ) );

ob_end_flush();
echo "\n$total checks, " . ( $total - $fails ) . " passed, $fails failed.\n";
exit( $fails ? 1 : 0 );
