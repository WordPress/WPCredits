<?php
/**
 * Smoke-runs every admin-post handler in the plugin.
 *
 * Run from the plugin root:  php bin/test-handlers.php
 *
 * The gap this closes: `php -l` parses, and a static scan can check that a name exists,
 * but neither *executes* a handler. The `WPCPM_Mentor_Calls::ANCHOR` fatal lived in
 * `bounce()` - which every path through booking, canceling and setting a timezone ends
 * at - and survived four releases because nothing here ever called them.
 *
 * A handler "passes" if it reaches a redirect or a `wp_die()`. Both are normal outcomes.
 * A PHP `Error` is not.
 *
 * **What the harness does not prove.** `get_posts()` here answers every query from
 * `$GLOBALS['query_result']`, whatever was asked for, so the clash and Join all checks exercise the
 * real rules and the handlers' control flow but say nothing about the queries themselves - whether
 * a reader asks for the right post type, status or meta. Those are proven in
 * `bin/test-group-sessions.php`, whose post model answers a query the way WordPress would. A check
 * that needs one post type answered apart, as the sponsor events' placement on the two calendars
 * does, lists that type's posts in `$GLOBALS['query_by_type']`, and every other query is answered
 * as before.
 */

if ( 'cli' !== PHP_SAPI ) {
	// This file declares stubs for dozens of WordPress functions. Loaded inside WordPress
	// it would fatal on the first redeclare, so it refuses to run anywhere but the CLI.
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );

class RedirectSignal extends Exception {}
class DieSignal extends Exception {}

$GLOBALS['opts']  = array();
$GLOBALS['umeta'] = array();
$GLOBALS['pmeta'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['users'] = array();
$GLOBALS['cron']  = array();
$GLOBALS['locale_stack'] = array();
$GLOBALS['trans'] = array();
$GLOBALS['mail']  = array();
$GLOBALS['caps']  = true;
$GLOBALS['uid']   = 1;
$GLOBALS['scripts']    = array();
$GLOBALS['styles']     = array();
$GLOBALS['script_src'] = array();
$GLOBALS['style_src']  = array();

/* ---- WP classes ---------------------------------------------------------- */
class WP_Error {
	private $c, $m, $d;
	public function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; }
	public function get_error_message() { return $this->m; }
	public function get_error_code() { return $this->c; }
	public function get_error_data() { return $this->d; }
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $roles = array();
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID = $id; $this->display_name = $name; $this->user_email = $email;
	}
	public function exists() { return $this->ID > 0; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_status = 'publish', $post_content = '', $post_author = 0, $post_title = '';
}
class WP_Locale {
	public function get_weekday( $i ) {
		$d = array( 'Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday' );
		return $d[ $i ];
	}
	public function get_weekday_initial( $n ) { return substr( $n, 0, 1 ); }
}
$GLOBALS['wp_locale'] = new WP_Locale();
$GLOBALS['wp'] = (object) array( 'request' => 'student-dashboard' );

/* ---- WP functions ------------------------------------------------------- */
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $protocols = array() ) { return array() !== (array) $protocols && 1 === preg_match( '/^([a-z][a-z0-9+.-]*):/i', (string) $s, $scheme ) && ! in_array( strtolower( $scheme[1] ), (array) $protocols, true ) ? '' : (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function selected( $a, $b, $e = true ) { return (string) $a === (string) $b ? ' selected' : ''; }
function checked( $a, $b = true, $e = true ) { $r = (string) $a === (string) $b ? " checked='checked'" : ''; if ( $e ) { echo $r; } return $r; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
// Valid UTF-8 comes back as it went in, as core's does; the request reader's column names need it.
function wp_check_invalid_utf8( $s, $strip = false ) { return (string) $s; }
function wp_unslash( $v ) { return $v; }
// Core's own, beside meta and post stand-ins that unslash what they are handed as core's do: the
// flash and every write of words hand them a slashed copy, and it reads back as it was given.
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_kses_post( $s ) { return $s; }
// The two the Settings screen needs as well, drawn whole for the BUILDER-3 check below.
function wp_kses( $s, $allowed = array() ) { return $s; }
function submit_button( $text = null ) { echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html( (string) $text ) . '</button></p>'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
// A JSON answer ends the request as core's does, recorded rather than echoed: what was answered, and
// with which status, for the background move's checks (BUILDER-4).
function wp_send_json_success( $data = null, $status = null ) { $GLOBALS['json_sent'] = array( 'success' => true, 'data' => $data, 'status' => $status ); throw new DieSignal( 'json' ); }
function wp_send_json_error( $data = null, $status = null ) { $GLOBALS['json_sent'] = array( 'success' => false, 'data' => $data, 'status' => $status ); throw new DieSignal( 'json' ); }
// The id each email is built under, as `WPCPM_Mail` hands it to its filter, so a check can say which
// template went out and how many times.
function apply_filters( $t, $v, ...$rest ) {
	if ( 'wpcpm_mail' === $t ) {
		$GLOBALS['mail_ids'][] = (string) ( $rest[0] ?? '' );
	}
	// A site may switch the calls' emails off with this filter.
	if ( 'wpcpm_send_call_mail' === $t && ! empty( $GLOBALS['call_mail_off'] ) ) {
		return false;
	}
	return $v;
}
// No page at the path the program manager guide is published at, so the Settings screen's section
// intros link nothing.
function get_page_by_path( $path, $output = 'OBJECT', $type = 'page' ) { return null; }
function add_action() {}
function add_filter() {}
function do_action() {}
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_bloginfo( $k ) { return 'Test Site'; }
function wp_specialchars_decode( $s, $q = null ) { return $s; }
function number_format_i18n( $n ) { return (string) $n; }
function date_i18n( $f, $t = null ) { return gmdate( $f, $t ? $t : time() ); }
function human_time_diff( $a, $b = null ) { return '2 hours'; }
function wp_timezone_string() { return 'UTC'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $f, $t = null, $tz = null ) {
	$d = new DateTimeImmutable( '@' . ( null === $t ? time() : $t ) );
	return $d->setTimezone( $tz ? $tz : new DateTimeZone( 'UTC' ) )->format( $f );
}
function user_trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( $u ) : parse_url( $u, $c ); }
function wp_parse_str( $s, &$a ) { parse_str( (string) $s, $a ); }
/**
 * Core's two forms: `add_query_arg( $args, $url )` and `add_query_arg( $key, $value, $url )`. This
 * stand-in knew the first alone, so a handler that names its screen the second way was sent to the
 * bare value, "4040" (the fix round of TESTS-DOCS-2). The array form's values are encoded as they
 * always were here; the key and value form inserts its value as core does, unencoded; and nothing
 * to add leaves the address as it was, as core's does, rather than ending it in "&".
 *
 * @param mixed ...$args The arguments, in either form.
 * @return string
 */
function add_query_arg( ...$args ) {
	if ( is_array( $args[0] ) ) {
		$query = $args[0] ? http_build_query( $args[0] ) : '';
		$u     = (string) ( $args[1] ?? '' );
	} else {
		$query = (string) $args[0] . '=' . (string) ( $args[1] ?? '' );
		$u     = (string) ( $args[2] ?? '' );
	}

	if ( '' === $query ) {
		return $u;
	}

	$sep = false === strpos( $u, '?' ) ? '?' : '&';
	return $u . $sep . $query;
}
function remove_query_arg( $k, $u ) { return $u; }
function wp_get_referer() { return $GLOBALS['referer'] ?? false; }
function wp_safe_redirect( $u ) { throw new RedirectSignal( $u ); }
function wp_die( $m = '', $c = 0 ) { throw new DieSignal( is_string( $m ) ? $m : 'died' ); }
// A nonce that fails on demand, dying with WordPress's own sentence, so a press made without the
// right shows whether the handler asked about the right first (the deep check of 1.109.1,
// SESSIONS-14 and SURFACES-4): asked second, the person meets the nonce screen instead.
function check_admin_referer( $a = '', $q = '' ) {
	if ( ! empty( $GLOBALS['nonce_fails'] ) ) {
		throw new DieSignal( 'The link you followed has expired.' );
	}

	return true;
}
// The nonce a request made in the background carries fails on the same switch, and dies as
// WordPress's does there: with -1 (`wp_die( -1, 403 )` under `wp_doing_ajax()`), not the
// sentence, since no page is drawn for a script.
function check_ajax_referer( $a = -1, $q = false, $stop = true ) {
	if ( empty( $GLOBALS['nonce_fails'] ) ) {
		return 1;
	}

	if ( $stop ) {
		throw new DieSignal( '-1' );
	}

	return false;
}
function wp_nonce_field( $a = '', $n = '', $r = true, $e = true ) { echo ''; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function is_admin() { return true; }
function wp_referer_field( $e = true ) { return ''; }
function wp_verify_nonce( $n, $a = '' ) { return 1; }
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return $GLOBALS['uid']; }
function wp_generate_uuid4() { static $n = 0; return 'uuid-' . ++$n; }
function wp_get_current_user() { return $GLOBALS['users'][ $GLOBALS['uid'] ] ?? new WP_User( 0 ); }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/temp-dir.php';
function get_user_by( $f, $v ) { return $GLOBALS['users'][ (int) $v ] ?? false; }
function get_users( $a = array() ) {
	if ( isset( $a['meta_key'] ) ) {
		$out = array();
		foreach ( $GLOBALS['users'] as $id => $u ) {
			if ( ( $GLOBALS['umeta'][ $id ][ $a['meta_key'] ] ?? null ) === $a['meta_value'] ) { $out[] = $u; }
		}
		return $out;
	}
	// Asked for IDs, as the invitations card asks who was never invited: the accounts holding the
	// role asked for, as their IDs; the stamps it asks about are not read here.
	if ( isset( $a['fields'] ) && 'ID' === $a['fields'] ) {
		$out = array();
		foreach ( $GLOBALS['users'] as $id => $u ) {
			if ( ! isset( $a['role'] ) || in_array( $a['role'], (array) $u->roles, true ) ) { $out[] = (int) $id; }
		}
		return $out;
	}
	return array_values( $GLOBALS['users'] );
}
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function delete_metadata() { return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
/**
 * `get_option()`, with a one-shot hook on reading a mentor's booking lock.
 *
 * `$GLOBALS['on_lock_read']` runs once, at the instant a press reads the lock key it is about to
 * take: what another request did just before this one took the lock. That is the interleaving the
 * deep check of 1.109.1 proved its races with (SESSIONS-5, SESSIONS-9), and the only way a suite
 * that runs one request at a time can show that a handler reads under the lock what it decides on.
 *
 * @param string $k Option name.
 * @param mixed  $d Default.
 * @return mixed
 */
function get_option( $k, $d = false ) {
	if ( 0 === strpos( (string) $k, 'wpcpm_call_lock_' ) && isset( $GLOBALS['on_lock_read'] ) ) {
		$hook = $GLOBALS['on_lock_read'];
		unset( $GLOBALS['on_lock_read'] );
		$hook();
	}

	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v; return true;
}
// The table the sponsor events' and the sponsor reports' locks read their held value from, and WPCPM_Lock, which makes one
// track at a time, takes and lets go of its row in.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/options-table.php';
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['trans'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['trans'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); return true; }
function register_post_type( $t, $a = array() ) { return true; }
function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
function get_posts( $a = array() ) {
	$type  = isset( $a['post_type'] ) && is_string( $a['post_type'] ) ? $a['post_type'] : '';
	$found = '' !== $type && isset( $GLOBALS['query_by_type'][ $type ] ) ? $GLOBALS['query_by_type'][ $type ] : ( $GLOBALS['query_result'] ?? array() );
	return ( isset( $a['fields'] ) && 'ids' === $a['fields'] ) ? array_map( function ( $p ) { return $p->ID; }, $found ) : $found;
}
function wp_insert_post( $a, $err = false ) {
	// An ID no post holds: the highest in the store plus one, from 1000, above every fixture keyed
	// by hand (they sit below 1000), so a deleted post's slot is never handed out again and no
	// fixture is overwritten.
	$id = $GLOBALS['posts'] ? max( 1000, max( array_keys( $GLOBALS['posts'] ) ) + 1 ) : 1000;
	$p = new WP_Post();
	$p->ID = $id;
	$p->post_type = $a['post_type'] ?? '';
	$p->post_status = $a['post_status'] ?? 'publish';
	// The words unslashed, as core's insert unslashes them.
	$p->post_content = stripslashes( (string) ( $a['post_content'] ?? '' ) );
	$p->post_author = $a['post_author'] ?? 0;
	$p->post_title = stripslashes( (string) ( $a['post_title'] ?? '' ) );
	$GLOBALS['posts'][ $id ] = $p;
	return $id;
}
// Trashing moves the post out of `private`, as WordPress does, so a reader that asks for the status
// sees the cancellation (the deep check of 1.109.1, SESSIONS-13: a no-op here let every reader pass).
// `$GLOBALS['refuse_trash']` stands for a `pre_trash_post` filter or a failed write: nothing moves,
// and false comes back, as core answers then. `$GLOBALS['trash_deletes']` stands for a site with the
// trash switched off (`EMPTY_TRASH_DAYS` 0): core deletes the post and its meta outright and answers
// the deleted post.
function wp_trash_post( $id ) {
	if ( ! empty( $GLOBALS['refuse_trash'] ) ) { return false; }
	if ( ! empty( $GLOBALS['trash_deletes'] ) ) {
		$gone = $GLOBALS['posts'][ (int) $id ] ?? null;
		unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ], $GLOBALS['pmeta_rows'][ (int) $id ] );
		return $gone ? $gone : false;
	}
	if ( isset( $GLOBALS['posts'][ (int) $id ] ) ) { $GLOBALS['posts'][ (int) $id ]->post_status = 'trash'; }
	return true;
}
function get_post_status( $p = null ) { $post = get_post( is_object( $p ) ? $p->ID : $p ); return $post ? $post->post_status : false; }
// The statuses core registers, which the Track Builder's store asks for when it lists every track.
function get_post_stati() { return array( 'publish' => 'publish', 'future' => 'future', 'draft' => 'draft', 'pending' => 'pending', 'private' => 'private', 'trash' => 'trash', 'auto-draft' => 'auto-draft', 'inherit' => 'inherit' ); }
/**
 * `wp_cache_delete()`, recording what was dropped and which booking locks were held at the time.
 *
 * WordPress answers a post and its meta from the copy it read earlier in the request, so a read
 * under the lock is only a read under the lock once that copy is dropped (SESSIONS-5, SESSIONS-9).
 * The harness keeps no cache; what it can show is that the copy was dropped while the lock was held.
 *
 * @param mixed  $key   Cache key.
 * @param string $group Cache group.
 * @return bool
 */
function wp_cache_delete( $key, $group = '' ) {
	$held = array();

	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
		if ( 0 === strpos( (string) $name, 'wpcpm_call_lock_' ) ) {
			$held[] = $name;
		}
	}

	$GLOBALS['cache_dropped'][] = array( (int) $key, (string) $group, $held );

	return true;
}
function wp_update_post( $a, $err = false ) {
	$id = (int) ( $a['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return 0; }
	foreach ( array( 'post_content', 'post_title', 'post_status' ) as $field ) {
		if ( isset( $a[ $field ] ) ) { $GLOBALS['posts'][ $id ]->$field = stripslashes( (string) $a[ $field ] ); }
	}
	return $id;
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ] ); return true; }
// A read of every row answers a list, as WordPress does: one row written by `update_post_meta()` is a
// list of one, and a key never written an empty list. Answering the bare value made a one-to-one
// call's student no attendee at all, so its cancellation reached the mentor alone (HOTFIX-2).
function get_post_meta( $id, $k, $single = false ) {
	$v    = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? '';
	$rows = ! empty( $GLOBALS['pmeta_rows'][ (int) $id ][ $k ] );

	if ( $single ) {
		return ( $rows && is_array( $v ) ) ? ( $v ? $v[0] : '' ) : $v;
	}

	if ( $rows ) {
		return is_array( $v ) ? $v : array( $v );
	}

	return '' === $v ? array() : array( $v );
}
// As core's: what is written is unslashed first, at any depth.
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
// Repeated rows, as WordPress keeps them: the attendee list of a group session is one row a student.
function add_post_meta( $id, $k, $v, $unique = false ) { $rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array(); $rows = is_array( $rows ) ? $rows : array(); $rows[] = stripslashes_deep( $v ); $GLOBALS['pmeta'][ (int) $id ][ $k ] = $rows; $GLOBALS['pmeta_rows'][ (int) $id ][ $k ] = true; return true; }
// When a call was booked: now, unless a check says otherwise in `$GLOBALS['booked_at']`, as the
// reminder sweep's checks do - a call booked inside the reminder window is not reminded at all.
function get_post_time( $f, $gmt = false, $p = null, $translate = false ) { return ( is_object( $p ) && isset( $GLOBALS['booked_at'][ $p->ID ] ) ) ? $GLOBALS['booked_at'][ $p->ID ] : time(); }
// Run again's migration clears a key from every post when it completes.
function delete_post_meta_by_key( $k ) {
	$found = false;

	foreach ( array_keys( $GLOBALS['pmeta'] ) as $id ) {
		if ( array_key_exists( $k, $GLOBALS['pmeta'][ $id ] ) ) {
			unset( $GLOBALS['pmeta'][ $id ][ $k ], $GLOBALS['pmeta_rows'][ $id ][ $k ] );
			$found = true;
		}
	}

	return $found;
}
// Repeated rows go one at a time, the others staying, as WordPress deletes them: taking one student
// off a session must not take the rest with them.
function delete_post_meta( $id, $k, $v = '' ) {
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? null;

	if ( null === $rows ) {
		return false;
	}

	if ( '' === $v || ! is_array( $rows ) ) {
		if ( '' === $v || (string) $rows === (string) $v ) {
			unset( $GLOBALS['pmeta'][ (int) $id ][ $k ], $GLOBALS['pmeta_rows'][ (int) $id ][ $k ] );
		}

		return true;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $k ] = array_values( array_filter( $rows, function ( $row ) use ( $v ) { return (string) $row !== (string) $v; } ) );

	return true;
}
function wp_mail( $to, $subj, $body, $headers = array(), $attachments = array() ) {
	// What each attachment holds at send time, since the builder removes the file right after.
	$contents = array();
	foreach ( (array) $attachments as $path ) {
		$contents[ $path ] = is_file( $path ) ? (string) file_get_contents( $path ) : '';
	}
	$GLOBALS['mail'][] = compact( 'to', 'subj', 'body', 'headers', 'attachments', 'contents' );

	// Real `wp_mail()` fires one of these, and the plugin's log listens to them rather than
	// to the return value - so a harness that stayed silent here would exercise the send
	// path and never the recording path.
	do_action( 'wp_mail_succeeded', compact( 'to', 'subj', 'body', 'headers', 'attachments' ) );

	return true;
}

/*
 * The mail and calendar path. Booking a call now writes an `.ics` file and hands it to
 * `wp_mail()`, so these are reached by the ordinary booking test rather than by a test
 * about mail - which is how their absence was found.
 *
 * The temporary directory is this run's own, made the first time it is asked for and removed
 * with what it holds when the run ends (bin/stubs/temp-dir.php). `wp_generate_password()` below
 * answers the same characters every time, so every calendar file lands in one directory named
 * after them: in the system temp directory, which every run at the same time shares, a second
 * run of this suite wrote, read and deleted the same files and the calendar checks read the
 * other run's or none (the final fix wave, item 1, found by its proof).
 */
function get_temp_dir() {
	return wpcpm_test_temp_dir();
}
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0777, true ); }
function wp_generate_password( $len = 12, $special = true, $extra = false ) {
	return substr( str_repeat( 'abcdefghijklmnopqrstuvwxyz0123456789', 4 ), 0, (int) $len );
}
function wp_hash( $data, $scheme = 'auth' ) { return md5( 'handlers|' . (string) $data ); }
function sanitize_file_name( $name ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $name ); }
function wp_delete_file( $path ) { if ( file_exists( $path ) ) { unlink( $path ); } }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
function wp_login_url( $redirect = '' ) { return 'https://example.test/wp-login.php'; }
function wp_next_scheduled( $hook ) { return isset( $GLOBALS['cron'][ $hook ] ) ? $GLOBALS['cron'][ $hook ] : false; }
function wp_schedule_single_event( $when, $hook ) { $GLOBALS['cron'][ $hook ] = $when; return true; }

/*
 * Locale switching. Stubbed to *record* rather than to no-op: the whole point of the mail
 * rewrite is that templates are built inside the recipient's locale, and a stub that
 * silently did nothing would let a regression back in unseen.
 */
function switch_to_user_locale( $user_id ) {
	$GLOBALS['locale_stack'][] = (int) $user_id;

	return true;
}
function restore_previous_locale() {
	array_pop( $GLOBALS['locale_stack'] );

	return true;
}
// Real enough for enqueue_assets() to prove itself against (1.113.0): a handle's source is
// recorded whichever call registers it, so a guard asking wp_*_is( $h, 'registered' ) reads
// what actually ran here rather than a hardcoded no, the way every module's own guard expects.
function wp_style_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['style_src'][ $h ] ) : in_array( $h, $GLOBALS['styles'], true ); }
function wp_script_is( $h, $l = 'enqueued' ) { return 'registered' === $l ? isset( $GLOBALS['script_src'][ $h ] ) : in_array( $h, $GLOBALS['scripts'], true ); }
function wp_register_style( $h, $src, $deps = array(), $ver = false, $media = 'all' ) { $GLOBALS['style_src'][ $h ] = $src; }
function wp_register_script( $h, $src, $deps = array(), $ver = false, $footer = false ) { $GLOBALS['script_src'][ $h ] = $src; }
function wp_enqueue_style( $h, $src = '', $deps = array(), $ver = false, $media = 'all' ) { if ( '' !== $src ) { $GLOBALS['style_src'][ $h ] = $src; } $GLOBALS['styles'][] = $h; }
function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $footer = false ) { if ( '' !== $src ) { $GLOBALS['script_src'][ $h ] = $src; } $GLOBALS['scripts'][] = $h; }
function add_shortcode() {} function register_block_type() {}
function shortcode_atts( $d, $a, $s = '' ) { return array_merge( $d, (array) $a ); }
function has_block() { return false; } function has_shortcode() { return false; }
function get_queried_object_id() { return 0; } function is_singular() { return true; }
function timezone_identifiers_list_wp() { return timezone_identifiers_list(); }
function wp_new_user_notification() {}
function wp_clear_scheduled_hook() {}
function wp_schedule_event() {} function wp_unschedule_event() {}
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.test/'; }
function plugin_basename( $f ) { return basename( $f ); }
function load_plugin_textdomain() {}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );
define( 'WPCPM_PLUGIN_FILE', WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );

// Stubs the Institutions module's storage probe reaches. Declared with the others rather
// than at the point of use, so a handler that starts calling one does not fail here first.
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function wp_upload_dir( $t = null, $c = true ) { return array( 'basedir' => get_temp_dir() . 'wpcpm-handlers', 'baseurl' => 'https://example.test/wp-content/uploads' ); }
function wp_is_writable( $p ) { return is_writable( $p ); }
function wp_remote_head( $u, $a = array() ) { return array( 'response' => array( 'code' => 403 ) ); }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? $r['response']['code'] : ''; }

// The plugin's own require list, read from the bootstrap rather than copied. A copy is a
// second list that has to agree with the first, and it did not: adding WPCPM_Flash broke
// every handler here with "Class not found" until this was noticed. Same trap as
// uninstall.php, which also builds its dependencies by hand.
preg_match_all(
	"/require_once WPCPM_PLUGIN_DIR \. '([^']+)';/",
	file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' ),
	$requires
);

if ( empty( $requires[1] ) ) {
	echo "Could not read the plugin's require list.\n";
	exit( 1 );
}

// The accounts tables are in the list too, inside the loader the plugin calls when a screen first
// needs one (`wpcpm_load_accounts_tables()`). They extend core's list table and load core's file
// when the class is missing; there is no wp-admin here to load it from, so the stand-in comes first.
require_once __DIR__ . '/stubs/class-wp-list-table.php';

/**
 * The plugin's lazy loader, which a handler calls before it reads a list's role and stamps: the
 * tables are in the require list read below, so it has nothing left to load here.
 */
function wpcpm_load_accounts_tables() {}

foreach ( $requires[1] as $rel ) {
	// The CLI command class expects WP_CLI to exist; it is not part of any handler path.
	if ( false !== strpos( $rel, 'class-wpcpm-cli.php' ) ) {
		continue;
	}

	require_once WPCPM_PLUGIN_DIR . $rel;
}

/* ---- fixtures ----------------------------------------------------------- */
$GLOBALS['users'][1]  = new WP_User( 1, 'Ada Admin', 'admin@example.test' );
$GLOBALS['users'][20] = new WP_User( 20, 'Mia Mentor', 'mentor@example.test' );
// A second mentor, whose only part is to own the session another mentor's student presses Join
// all on: without an account behind that ID the handler refused because the user did not exist,
// and the comparison that decides whose series it is was never reached (the final review of
// 1.108.0).
$GLOBALS['users'][21] = new WP_User( 21, 'Noa Mentor', 'noa@example.test' );
$GLOBALS['users'][30] = new WP_User( 30, 'Sam Student', 'student@example.test' );
$GLOBALS['users'][20]->roles = array( WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][21]->roles = array( WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][30]->roles = array( WPCPM_Roles::ROLE_STUDENT );

$mentor_rec  = 'recMENTOR12345678';
$student_rec = 'recSTUDENT1234567';

$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_RECORD_ID ] = $mentor_rec;
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]    = array(
	'timezone' => 'UTC', 'duration' => 30, 'lead_hours' => 0, 'horizon' => 14,
	'per_student' => 1, 'blocked' => array(), 'note' => '',
	'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ),
	                   2 => array( array( 'start' => '09:00', 'end' => '12:00' ) ),
	                   3 => array( array( 'start' => '09:00', 'end' => '12:00' ) ),
	                   4 => array( array( 'start' => '09:00', 'end' => '12:00' ) ),
	                   5 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ),
);
$mentor_schedule = $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ];
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ] = array(
	array( 'record_id' => $student_rec, 'name' => 'Sam Student', 'is_past' => false, 'email' => 'student@example.test' ),
);
$GLOBALS['umeta'][30][ WPCPM_Students_Sync::META_RECORD_ID ] = $student_rec;
$GLOBALS['umeta'][30][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => $mentor_rec, 'name' => 'Mia Mentor' );
$GLOBALS['umeta'][30][ WPCPM_Students_Sync::META_PROGRAM ]   = array(
	'status' => 'In Sensei', 'program' => 'In Sensei', 'slack' => '@student-one', 'team' => 'Core',
	'website' => 'sam.blog', 'profile' => 'https://profiles.wordpress.org/student-one/', 'username' => 'student-one',
);

/* ---- runner ------------------------------------------------------------- */
$fail = 0;

// The post store mints IDs that no post already holds, whatever was deleted before: a check that
// trashes a session and plans another must not have the second overwrite a fixture (the re-review
// of 1.109.0's fix wave).
$GLOBALS['posts'][777] = new WP_Post();
$GLOBALS['posts'][777]->ID = 777;
$probe_id = wp_insert_post( array( 'post_type' => 'probe' ) );
check( 'a new post never takes an ID the store already holds, and the fixture it could have replaced is intact',
    array( $probe_id > 777, 'probe' !== ( $GLOBALS['posts'][777]->post_type ?? '' ), isset( $GLOBALS['posts'][ $probe_id ] ) ),
    array( true, true, true ) );
unset( $GLOBALS['posts'][777], $GLOBALS['posts'][ $probe_id ] );
function run( $label, callable $fn ) {
	global $fail;
	$GLOBALS['mail'] = array();
	// What the press died with, for the checks that read it; '' when it did not die. Where it was
	// sent, likewise; '' when it was not.
	$GLOBALS['died_with']     = '';
	$GLOBALS['redirected_to'] = '';
	try {
		$fn();
		echo "FAIL $label - returned without redirecting or dying\n";
		$fail++;
	} catch ( RedirectSignal $e ) {
		$GLOBALS['redirected_to'] = $e->getMessage();
		printf( "ok   %-46s redirect -> %s\n", $label, $e->getMessage() );
	} catch ( DieSignal $e ) {
		$GLOBALS['died_with'] = $e->getMessage();
		printf( "ok   %-46s wp_die: %s\n", $label, substr( $e->getMessage(), 0, 40 ) );
	} catch ( Throwable $t ) {
		printf( "FAIL %-46s %s: %s\n     %s:%d\n", $label, get_class( $t ), $t->getMessage(), $t->getFile(), $t->getLine() );
		$fail++;
	}
}

/**
 * Assert a value, for the few outcomes a handler's flash or a rule's answer has to be read.
 *
 * @param string $label What is being checked.
 * @param mixed  $got   Actual.
 * @param mixed  $want  Expected.
 */
function check( $label, $got, $want ) {
	global $fail;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	$fail++;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

/**
 * The message a bounce left on a channel, read from the pending meta and cleared: `take()`
 * memoizes per request, so a suite that presses twice must read the raw queue.
 *
 * @param int    $user_id The user.
 * @param string $channel The channel.
 * @return mixed The value, or '' when nothing is pending.
 */
function flashed( $user_id, $channel ) {
	$pending = $GLOBALS['umeta'][ (int) $user_id ][ WPCPM_Flash::META ] ?? array();
	$value   = is_array( $pending ) && array_key_exists( $channel, $pending ) ? $pending[ $channel ] : '';
	unset( $GLOBALS['umeta'][ (int) $user_id ][ WPCPM_Flash::META ] );

	return $value;
}

/**
 * The post IDs the store gained since a count of it, in the order they were created.
 *
 * Gathered by creation rather than by topic: the store keys its posts by ID and appends them, so
 * a slice from an earlier count is exactly what the press just made, and a later check reusing
 * the same topic cannot quietly join it (the final review of 1.109.0).
 *
 * @param int $before How many posts the store held before the press.
 * @return int[] The IDs, oldest first.
 */
function created_since( $before ) {
	return array_map(
		function ( $post ) {
			return $post->ID;
		},
		array_slice( $GLOBALS['posts'], (int) $before )
	);
}

/**
 * A calendar file as the plugin writes one around one event, unfolded and without its stamp: what a
 * sent file is compared with line for line (the deep check of 1.109.1, HOTFIX-2).
 *
 * @param string   $method `REQUEST` or `CANCEL`.
 * @param string[] $event  The event's lines between `BEGIN:VEVENT` and `END:VEVENT`, the stamp left out.
 * @return string
 */
function expected_ics( $method, array $event ) {
	$head = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WordPress Credits Program//WPCredits Program Manager//EN', 'CALSCALE:GREGORIAN', 'METHOD:' . $method, 'BEGIN:VEVENT' );

	return implode( "\r\n", array_merge( $head, $event, array( 'END:VEVENT', 'END:VCALENDAR' ) ) ) . "\r\n";
}

/**
 * A sent calendar file unfolded and without its stamp, the one line that changes by the second.
 *
 * @param string $ics The file as it was sent.
 * @return string
 */
function as_sent( $ics ) {
	return (string) preg_replace( '/^DTSTAMP:[0-9]{8}T[0-9]{6}Z\r\n/m', '', str_replace( "\r\n ", '', (string) $ics ) );
}

/**
 * The attendee line a calendar file writes for one person.
 *
 * @param string $name  Their name.
 * @param string $email Their address.
 * @return string
 */
function attendee_line( $name, $email ) {
	return 'ATTENDEE;CN="' . $name . '";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:' . $email;
}

/**
 * A Tuesday some weeks after the first Tuesday more than a week from today, as `Y-m-d`.
 *
 * Every session this suite plans is dated from it, and so is every date a check expects back, so
 * the suite answers the same whatever day it runs: `handle_create()` refuses a start that has
 * passed, and dates written out would turn the suite red as each one went by (the deep check of
 * 1.109.1, TESTS-DOCS-6). More than a week ahead, so the soonest session is days away; a Tuesday,
 * inside the fixture mentor's weekday hours, because the checks keep the shapes they were written
 * with - a series a week apart, a box a day off the rule's weekday. Fixed for the whole run, so a
 * run that crosses midnight cannot move the dates between a press and the check that reads it.
 * The fixture mentor keeps UTC, and so does this.
 *
 * @param int $weeks Weeks after the first Tuesday.
 * @param int $days  Days on top, for a date meant to fall off the weekday.
 * @return string
 */
function weeks_on( $weeks, $days = 0 ) {
	static $first = null;

	if ( null === $first ) {
		$first = ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '+7 days' )->modify( 'next tuesday' );
	}

	return $first->modify( '+' . ( 7 * (int) $weeks + (int) $days ) . ' days' )->format( 'Y-m-d' );
}

/**
 * A date as the session lists print it: WordPress's default date format, which the harness keeps.
 *
 * @param string $ymd The date, `Y-m-d`.
 * @return string
 */
function long_date( $ymd ) {
	return gmdate( 'F j, Y', strtotime( $ymd . ' 00:00:00 UTC' ) );
}

/**
 * The next day summer time begins in a zone, more than a week from today, and a start time the
 * clocks jump over on it.
 *
 * Read from the zone's own transitions rather than written out, for the reason `weeks_on()`
 * gives (TESTS-DOCS-6). More than a week ahead because one check plans a series from a week
 * before that day, and its first date has to be in the future too.
 *
 * @param string $zone_name A zone that keeps summer time.
 * @return string[] The date, `Y-m-d`, and a time half an hour into the hour that does not exist,
 *                  `H:i`; two empty strings when the zone moves no clock forward within the year.
 */
function summer_gap( $zone_name ) {
	$from  = time() + 8 * DAY_IN_SECONDS;
	$prior = null;

	foreach ( ( new DateTimeZone( $zone_name ) )->getTransitions( $from, $from + 400 * DAY_IN_SECONDS ) as $transition ) {
		// Clocks go forward where the offset grows. Up to that instant the wall clock reads the old
		// offset, so the hour that is skipped starts there.
		if ( null !== $prior && $transition['offset'] > $prior['offset'] ) {
			$wall = $transition['ts'] + $prior['offset'];

			return array( gmdate( 'Y-m-d', $wall ), gmdate( 'H:i', $wall + 30 * MINUTE_IN_SECONDS ) );
		}

		$prior = $transition;
	}

	return array( '', '' );
}

// No date the calendar has yet to reach is written into this suite. `handle_create()` refuses a
// start that has passed, so a session planned on a date written out turns the suite red the day
// that date goes by, with nothing wrong in the plugin: the first of them would have done it on
// 5 January 2027 (the deep check of 1.109.1, TESTS-DOCS-6). A date already past stays past, so
// the checks that want one may still write it out.
preg_match_all( '/(?<![0-9])(20[0-9]{2}-[0-9]{2}-[0-9]{2})(?![0-9])/', (string) file_get_contents( __FILE__ ), $written_dates );
check( 'every date still to come is counted from today, none written into this suite',
    array_values( array_unique( array_filter( $written_dates[1], function ( $ymd ) { return $ymd >= gmdate( 'Y-m-d' ); } ) ) ),
    array() );

echo "=== WPCPM_Mentor_Calls ===\n";

// The exact flow from the reported error: an administrator booking on a student's page.
$GLOBALS['uid'] = 1; $GLOBALS['caps'] = true;
$GLOBALS['referer'] = 'https://example.test/student-dashboard/?wpcpm_student_view=30';
$slots = WPCPM_Mentor_Availability::slots( 20 );
$_POST = array( 'student' => 30, 'start' => $slots[0]['start'], 'topic' => 'First call' );
run( 'handle_book (admin, on behalf, valid slot)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );

$_POST = array( 'student' => 30, 'start' => 1, 'topic' => '' );
run( 'handle_book (slot no longer on offer)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );

$_POST = array( 'student' => 999, 'start' => 0 );
run( 'handle_book (student with no mentor)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );

$GLOBALS['posts'][500] = new WP_Post();
$GLOBALS['posts'][500]->ID = 500;
$GLOBALS['posts'][500]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['pmeta'][500] = array(
	WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_STUDENT => 30,
	WPCPM_Mentor_Calls::META_START => time() + 86400, WPCPM_Mentor_Calls::META_END => time() + 88200,
	WPCPM_Mentor_Calls::META_RECORD => $student_rec, WPCPM_Mentor_Calls::META_NAME => 'Sam Student',
	WPCPM_Mentor_Calls::META_ZONE => 'Europe/Riga',
);
// What the page says above Cancel, kept before each press and held against the emails the press sends.
$cancel_said         = array();
$cancel_said['call'] = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][500], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][500] ) );
$_POST = array( 'call' => 500 );
run( 'handle_cancel (existing call)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );

// Read now, and not only after the second press below: left pending, this press's message stood in
// for whatever the second press did, so that check could not fail (the fix round of SESSIONS-5).
check( 'a one-to-one cancellation is flashed as canceled', flashed( 1, 'call' ), 'cancelled' );
check( 'above Cancel of a call an Administrator reads that the mentor and the student get an email, and both do',
    array( $cancel_said['call'], array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'The mentor and the student get an email when you cancel.', array( 'mentor@example.test', 'student@example.test' ) ) );

// HOTFIX-2: a one-to-one cancellation's two files, line for line. Canceled by a program manager, so
// both the mentor and the student are written to, and each file names the two of them.
$one_to_one = array();

foreach ( $GLOBALS['mail'] as $index => $sent ) {
	$one_to_one[ $sent['to'] ] = as_sent( file_of( $index ) );
}

$one_to_one_file = expected_ics(
	'CANCEL',
	array(
		'UID:' . WPCPM_ICS::uid( 500 ),
		'SEQUENCE:1',
		'DTSTART:' . gmdate( 'Ymd\THis\Z', $GLOBALS['pmeta'][500][ WPCPM_Mentor_Calls::META_START ] ),
		'DTEND:' . gmdate( 'Ymd\THis\Z', $GLOBALS['pmeta'][500][ WPCPM_Mentor_Calls::META_END ] ),
		'SUMMARY:Mentor call: Mia Mentor and Sam Student',
		'DESCRIPTION:A mentor call on the WordPress Credits Program with Mia Mentor.',
		'STATUS:CANCELLED',
		'TRANSP:OPAQUE',
		'ORGANIZER;CN="Mia Mentor":mailto:mentor@example.test',
		attendee_line( 'Mia Mentor', 'mentor@example.test' ),
		attendee_line( 'Sam Student', 'student@example.test' ),
	)
);

check( 'a one-to-one cancellation sends the mentor and the student the same file, line for line, naming the two of them',
    $one_to_one,
    array( 'mentor@example.test' => $one_to_one_file, 'student@example.test' => $one_to_one_file ) );

// The same guard as a session's second Cancel (the fix round of SESSIONS-5): the call is in the trash,
// so nobody is written to again, and the one who pressed is told it is canceled.
run( 'handle_cancel (the same call again)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'a second Cancel of a one-to-one call already canceled writes to nobody and says it is canceled',
    array( flashed( 1, 'call' ), count( $GLOBALS['mail'] ) ),
    array( 'cancelled', 0 ) );

// The student cancels their own call: the mentor alone is written to, the student named as having
// canceled, and the closing sentence true for every cancellation (the owner's decisions of 13
// November 2026).
$cancel_uid  = $GLOBALS['uid'];
$cancel_caps = $GLOBALS['caps'] ?? null;
$GLOBALS['posts'][502] = new WP_Post();
$GLOBALS['posts'][502]->ID = 502;
$GLOBALS['posts'][502]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['posts'][502]->post_status = 'private';
$GLOBALS['pmeta'][502] = array(
	WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_STUDENT => 30,
	WPCPM_Mentor_Calls::META_START => time() + 86400, WPCPM_Mentor_Calls::META_END => time() + 88200,
	WPCPM_Mentor_Calls::META_RECORD => $student_rec, WPCPM_Mentor_Calls::META_NAME => 'Sam Student',
	WPCPM_Mentor_Calls::META_ZONE => 'Europe/Riga',
);
$GLOBALS['uid']  = 30;
$GLOBALS['caps'] = false;
$_POST           = array( 'call' => 502 );
$cancel_said['student'] = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][502], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][502] ) );
run( 'handle_cancel (the student cancels their own call)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'above Cancel of their own call the student reads that the mentor gets an email, and the mentor alone does',
    array( $cancel_said['student'], array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'The mentor gets an email when you cancel.', array( 'mentor@example.test' ) ) );
check( 'a student\'s own cancellation writes to the mentor alone, names the student, and says the slot is open for booking',
    array(
        array_column( $GLOBALS['mail'], 'to' ),
        false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', 'was canceled by Sam Student' ),
        false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', 'The slot is free again and open for booking.' ),
        false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', 'another mentor' ),
    ),
    array( array( 'mentor@example.test' ), true, true, false ) );
flashed( 30, 'call' );
// The mentor of the same call: the student alone is written to, and nobody when the student's account is gone.
$GLOBALS['posts'][502]->post_status = 'private';
$GLOBALS['uid']                     = 20;
$cancel_said['mentor']              = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][502], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][502] ) );
run( 'handle_cancel (the mentor cancels a call)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'above Cancel of a call its mentor reads that the student gets an email, and the student alone does',
    array( $cancel_said['mentor'], array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'The student gets an email when you cancel.', array( 'student@example.test' ) ) );
flashed( 20, 'call' );
$GLOBALS['posts'][502]->post_status                            = 'private';
$GLOBALS['pmeta'][502][ WPCPM_Mentor_Calls::META_STUDENT ]     = 4243;
$cancel_said['gone'] = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][502], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][502] ) );
run( 'handle_cancel (the mentor cancels a call whose student has no account any more)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'with the student\'s account gone the mentor reads that nobody gets an email, and nobody does',
    array( $cancel_said['gone'], count( $GLOBALS['mail'] ) ),
    array( 'Nobody gets an email when you cancel.', 0 ) );
flashed( 20, 'call' );
$GLOBALS['uid']  = $cancel_uid;
$GLOBALS['caps'] = $cancel_caps;
unset( $GLOBALS['posts'][502], $GLOBALS['pmeta'][502] );
$GLOBALS['mail'] = array();

$_POST = array( 'call' => 4242 );
run( 'handle_cancel (call that does not exist)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );

// 1.109.2: a group session is the mentor's or a manager's to cancel, never a student's, and a
// cancellation's calendar file names each student alone (the deep check of 1.109.1, SESSIONS-1
// and SESSIONS-2). Sam joined first, Pat second.
$GLOBALS['users'][41]        = new WP_User( 41, 'Pat Student', 'pat@example.test' );
$GLOBALS['users'][41]->roles = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['posts'][600]            = new WP_Post();
$GLOBALS['posts'][600]->ID        = 600;
$GLOBALS['posts'][600]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['pmeta'][600]            = array(
	WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_CAPACITY => 6,
	WPCPM_Mentor_Calls::META_START => time() + 172800, WPCPM_Mentor_Calls::META_END => time() + 176400,
	WPCPM_Mentor_Calls::META_ZONE => 'UTC',
);
WPCPM_Mentor_Calls::add_attendee( 600, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 600, 41, 'recSTUDENT4100000' );

$GLOBALS['caps'] = false;
check( 'a group session may be canceled by its mentor and by nobody who joined it, first or second; a one-to-one call still by its student',
    array(
        WPCPM_Mentor_Calls::user_can_cancel( $GLOBALS['posts'][600], $GLOBALS['users'][30] ),
        WPCPM_Mentor_Calls::user_can_cancel( $GLOBALS['posts'][600], $GLOBALS['users'][41] ),
        WPCPM_Mentor_Calls::user_can_cancel( $GLOBALS['posts'][600], $GLOBALS['users'][20] ),
        WPCPM_Mentor_Calls::user_can_cancel( $GLOBALS['posts'][500], $GLOBALS['users'][30] ),
    ),
    array( false, false, true, true ) );

$GLOBALS['uid']  = 30;
$GLOBALS['mail'] = array();
$_POST           = array( 'call' => 600 );
run( 'handle_cancel (the first student on a group session)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'the first student\'s press is refused and mails nobody',
    array( count( $GLOBALS['mail'] ), get_post_meta( 600, WPCPM_Mentor_Calls::META_CANCELLED_BY, true ) ),
    array( 0, '' ) );

$GLOBALS['uid'] = 20;
$_POST          = array( 'call' => 600 );
$cancel_said['session'] = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][600], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][600] ) );
check( 'a session nobody joined yet says the same, since somebody may join while the page is open',
    WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][600], array( 'attendees' => array() ) + WPCPM_Mentor_Calls::details( $GLOBALS['posts'][600] ) ),
    $cancel_said['session'] );
run( 'handle_cancel (the mentor cancels the group session)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'above Cancel the session its mentor reads that everybody who joined gets an email, and they do',
    array( $cancel_said['session'], array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'Everybody who joined gets an email when you cancel.', array( 'student@example.test', 'pat@example.test' ) ) );
$to_files = array();
foreach ( $GLOBALS['mail'] as $sent ) {
	$to_files[ $sent['to'] ] = reset( $sent['contents'] );
}
check( 'each student\'s cancellation file names that student and the mentor only, and the mentor is not written to about their own press',
    array(
        array_keys( $to_files ),
        false !== strpos( $to_files['pat@example.test'], 'mailto:pat@example.test' ),
        false === strpos( $to_files['pat@example.test'], 'student@example.test' ),
        false === strpos( $to_files['pat@example.test'], 'Sam Student' ),
        false !== strpos( $to_files['student@example.test'], 'mailto:student@example.test' ),
        false === strpos( $to_files['student@example.test'], 'pat@example.test' ),
        false !== strpos( $to_files['pat@example.test'], 'METHOD:CANCEL' ),
    ),
    array( array( 'student@example.test', 'pat@example.test' ), true, true, true, true, true, true ) );
// A session's Cancel is told in the session's words, not the call-and-slot sentence a one-to-one
// call gets, which the session's mail no longer uses either (the fix round 2 of SESSIONS-5).
check( 'a session\'s cancellation is flashed in the session\'s own words', flashed( 20, 'call' ), 'session-cancelled' );
// HOTFIX-2: the press of the second student to join, which the check above never made, and a
// manager's, the one press that writes to the mentor. Sam joined first and Pat second again.
session_fixture( 601, time() + 3 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 601, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 601, 41, 'recSTUDENT4100000' );

$GLOBALS['uid'] = 41;
$_POST          = array( 'call' => 601 );
run( 'handle_cancel (the second student on a group session)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'the second student\'s press is refused as the first student\'s is, and writes to nobody',
    array( $GLOBALS['died_with'], count( $GLOBALS['mail'] ), get_post_status( 601 ) ),
    array( 'You cannot cancel that call.', 0, 'private' ) );

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$cancel_said['manager'] = WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][601], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][601] ) );
run( 'handle_cancel (a manager cancels the group session)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'above Cancel the session an Administrator reads that the mentor and everybody who joined get an email, and they do',
    array( $cancel_said['manager'], array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'The mentor and everybody who joined get an email when you cancel.', array( 'mentor@example.test', 'student@example.test', 'pat@example.test' ) ) );
$by_manager    = array();
$manager_mails = array();

foreach ( $GLOBALS['mail'] as $index => $sent ) {
	$by_manager[ $sent['to'] ]    = as_sent( file_of( $index ) );
	$manager_mails[ $sent['to'] ] = $sent;
}

// The mail around those files was still a one-to-one call's: "The call on ... was canceled", an
// offer to book another time to the mentor and to each student, and the mentor's copy replying to
// the first student (the fix round of SESSIONS-12).
$all_bodies = implode( "\n", array_column( $manager_mails, 'body' ) );
check( 'a session\'s cancellation is worded as the session\'s, offers nobody another booking, and the mentor\'s copy has no one student to reply to',
    array(
        0 === strpos( $manager_mails['pat@example.test']['body'] ?? '', 'The group session on ' ),
        substr_count( $all_bodies, 'was canceled by an Administrator.' ),
        substr_count( $all_bodies, 'The call on ' ),
        substr_count( $all_bodies, 'book another time' ),
        0 === strpos( $manager_mails['mentor@example.test']['subj'] ?? '', '[Test Site] Group session on ' ),
        $manager_mails['mentor@example.test']['headers'] ?? null,
        $manager_mails['pat@example.test']['headers'] ?? null,
    ),
    array( true, 3, 0, 0, true, array(), array( 'Reply-To: Mia Mentor <mentor@example.test>' ) ) );

/**
 * Session 601's cancellation file, naming the mentor and one student.
 *
 * @param string $name  The student it names.
 * @param string $email Their address.
 * @return string
 */
function cancel_601( $name, $email ) {
	return expected_ics(
		'CANCEL',
		array(
			'UID:' . WPCPM_ICS::uid( 601 ),
			'SEQUENCE:' . (int) get_post_meta( 601, WPCPM_Group_Sessions::META_REVISION, true ),
			'DTSTART:' . gmdate( 'Ymd\THis\Z', $GLOBALS['pmeta'][601][ WPCPM_Mentor_Calls::META_START ] ),
			'DTEND:' . gmdate( 'Ymd\THis\Z', $GLOBALS['pmeta'][601][ WPCPM_Mentor_Calls::META_END ] ),
			'SUMMARY:Group session with Mia Mentor',
			'DESCRIPTION:A group session on the WordPress Credits Program with Mia Mentor.',
			'STATUS:CANCELLED',
			'TRANSP:OPAQUE',
			'ORGANIZER;CN="Mia Mentor":mailto:mentor@example.test',
			attendee_line( 'Mia Mentor', 'mentor@example.test' ),
			attendee_line( $name, $email ),
		)
	);
}

check( 'a manager\'s cancellation writes to the mentor and both students: the mentor\'s file names the first student, whom the mentor knows, and each student\'s names that student alone, line for line',
    array( get_post_status( 601 ), $by_manager ),
    array(
        'trash',
        array(
            'mentor@example.test'  => cancel_601( 'Sam Student', 'student@example.test' ),
            'student@example.test' => cancel_601( 'Sam Student', 'student@example.test' ),
            'pat@example.test'     => cancel_601( 'Pat Student', 'pat@example.test' ),
        ),
    ) );

// The session and the second student were this block's alone.
unset( $GLOBALS['posts'][600], $GLOBALS['pmeta'][600], $GLOBALS['pmeta_rows'][600], $GLOBALS['posts'][601], $GLOBALS['pmeta'][601], $GLOBALS['pmeta_rows'][601], $GLOBALS['users'][41] );
$GLOBALS['mail'] = array();
$GLOBALS['caps'] = true;
$GLOBALS['uid']  = 1;

$_POST = array( 'timezone' => 'Europe/Riga' );
run( 'handle_timezone (valid zone)', array( 'WPCPM_Mentor_Calls', 'handle_timezone' ) );

$_POST = array( 'timezone' => 'Not/AZone' );
run( 'handle_timezone (invalid zone)', array( 'WPCPM_Mentor_Calls', 'handle_timezone' ) );

echo "\n=== WPCPM_Mentor_Availability ===\n";
$GLOBALS['uid'] = 20; $GLOBALS['caps'] = false;
$_POST = array(
	'mentor' => 20,
	'availability' => array(
		'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ),
		'timezone' => 'Europe/Riga', 'duration' => 30, 'lead_hours' => 24,
		'horizon' => 28, 'per_student' => 1, 'note' => 'Video link follows.',
	),
);
run( 'handle_save (mentor saves own schedule)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );

$_POST = array( 'mentor' => 20, 'availability' => array( 'note' => array( 'array', 'shaped' ), 'timezone' => array( 'x' ) ) );
run( 'handle_save (array-shaped values)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );

$GLOBALS['uid'] = 30;
$_POST = array( 'mentor' => 20, 'availability' => array() );
run( 'handle_save (student cannot edit a mentor)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );

// A day that would be dropped refuses the whole save (1.123.160): it read "Availability saved" with the day missing.
$GLOBALS['uid'] = 20;
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ), 'timezone' => 'Europe/Riga', 'duration' => 30, 'lead_hours' => 24, 'horizon' => 28, 'per_student' => 1, 'blocked' => array(), 'note' => 'Example note', 'meeting_url' => '' );
WPCPM_Mentor_Availability::set_timezone( 20, 'Europe/Riga' );
$held_hours = array( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ], WPCPM_Mentor_Availability::viewer_timezone( 20 )->getName() );

/**
 * What a posted schedule left behind.
 *
 * @param array $availability The posted fields.
 * @return array Whether what was stored is untouched, what the page is told, and why each box was refused.
 */
function refused_hours( array $availability ) {
	unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
	$_POST = array( 'mentor' => 20, 'availability' => $availability );
	run( 'handle_save (a day that cannot be kept)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
	$pending = $GLOBALS['umeta'][20][ WPCPM_Flash::META ] ?? array();
	return array(
		array( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ], WPCPM_Mentor_Availability::viewer_timezone( 20 )->getName() ) === $GLOBALS['held_hours'],
		'saved' === ( $pending['availability'] ?? '' ),
		kept_hours()['problems'],
	);
}

/** What the refused schedule kept, read from the store: the class remembers a read for the whole request. */
function kept_hours() {
	return $GLOBALS['umeta'][20][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'availability:20' ] ?? array( 'values' => array(), 'problems' => array() );
}
$good_day = array( array( 'start' => '10:00', 'end' => '11:00' ), array( 'start' => '', 'end' => '' ) );
$after    = 'The end time has to be after the start time.';
check( 'an end before its start refuses the save, the good day beside it included',
    refused_hours( array( 'timezone' => 'UTC', 'weekly' => array( 2 => $good_day, 3 => array( array( 'start' => '17:00', 'end' => '09:00' ) ) ), 'note' => 'Typed note' ) ),
    array( true, false, array( 'wpcpm-av-3-0-end' => $after ) ) );
$typed_hours = kept_hours()['values'];
check( 'and everything typed is kept, box by box',
    array_intersect_key( $typed_hours, array_flip( array( 'wpcpm-av-2-0-start', 'wpcpm-av-2-0-end', 'wpcpm-av-3-0-start', 'wpcpm-av-3-0-end', 'timezone', 'note' ) ) ),
    array( 'wpcpm-av-2-0-start' => '10:00', 'wpcpm-av-2-0-end' => '11:00', 'wpcpm-av-3-0-start' => '17:00', 'wpcpm-av-3-0-end' => '09:00', 'timezone' => 'UTC', 'note' => 'Typed note' ) );
check( 'an end at its own start refuses it too', refused_hours( array( 'weekly' => array( 7 => array( array( 'start' => '09:00', 'end' => '09:00' ) ) ) ) ), array( true, false, array( 'wpcpm-av-7-0-end' => $after ) ) );
check( 'one time without the other refuses it, at the empty box',
    refused_hours( array( 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '' ) ), 5 => array( array( 'start' => '09:00', 'end' => '10:00' ), array( 'start' => '', 'end' => '15:00' ) ) ) ) ),
    array( true, false, array( 'wpcpm-av-1-0-end' => 'Add an end time, or empty the start time.', 'wpcpm-av-5-1-start' => 'Add a start time, or empty the end time.' ) ) );
check( 'a time that cannot be read refuses it, at its own box', refused_hours( array( 'weekly' => array( 4 => array( array( 'start' => '9am', 'end' => '12:00' ) ) ) ) ), array( true, false, array( 'wpcpm-av-4-0-start' => 'Write the time as 09:00.' ) ) );
// The link of the calls was dropped without a word too, so students were sent an invitation with no place in it.
check( 'a meeting link the site cannot use refuses it, at its own box, and is kept as typed',
    array( refused_hours( array( 'weekly' => array( 2 => $good_day ), 'meeting_url' => ' skype:example ' ) ), kept_hours()['values']['meeting_url'] ?? null ),
    array( array( true, false, array( 'wpcpm-av-meeting' => 'This link cannot be used. Paste one that starts with https://.' ) ), ' skype:example ' ) );

$_POST = array( 'mentor' => 20, 'availability' => array( 'timezone' => 'UTC', 'weekly' => array( 2 => $good_day, 3 => array( array( 'start' => '', 'end' => '' ) ) ) ) );
// The next press is a request of its own, with nothing read yet.
call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
run( 'handle_save (every day can be kept)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
$saved_hours = $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ];
check( 'a save without such a day works as before, and forgets the refusal',
    array( $saved_hours['weekly'], $saved_hours['blocked'], kept_hours()['problems'], $GLOBALS['umeta'][20][ WPCPM_Flash::META ]['availability'] ?? '' ),
    array( array( 2 => array( array( 'start' => '10:00', 'end' => '11:00' ) ) ), array(), array(), 'saved' ) );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $held_hours[0];
WPCPM_Mentor_Availability::set_timezone( 20, 'Europe/Riga' );
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ] );
$_POST = array();

echo "\n=== WPCPM_Mentor_Days_Away ===\n";
/**
 * One press on the days away, by whoever is signed in, as a request of its own.
 *
 * @param string $what  `add` or `remove`.
 * @param string $first The first day, as posted.
 * @param string $last  The last day, as posted.
 * @return array What is stored under `blocked` after it, the outcome the page is told, and why each box was refused.
 */
function press_days_away( $what, $first, $last ) {
	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );
	call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
	$_POST = array( 'mentor' => 20, 'first_day' => $first, 'last_day' => $last );
	run( 'handle_' . $what . ' (days away ' . json_encode( array( $first, $last ) ) . ')', array( 'WPCPM_Mentor_Days_Away', 'handle_' . $what ) );
	$_POST   = array();
	$pending = $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] ?? array();

	return array(
		$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'] ?? null,
		$pending['days-away'] ?? '',
		$pending[ WPCPM_Flash::KEPT_CHANNEL . 'days-away:20' ]['problems'] ?? array(),
	);
}

/** Every day from one to another, as they are stored. */
function days_between( $first, $last ) {
	$out = array();
	for ( $day = new DateTimeImmutable( $first ); $day->format( 'Y-m-d' ) <= $last; $day = $day->modify( '+1 day' ) ) { $out[] = $day->format( 'Y-m-d' ); }
	return $out;
}
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$away_today      = new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Riga' ) );
$away_on         = static function ( $days ) use ( $away_today ) { return $away_today->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' ); };
$away_hours      = array( 'weekly' => array( 1 => array( array( 'start' => '09:00', 'end' => '12:00' ) ) ), 'timezone' => 'Europe/Riga', 'duration' => 45, 'lead_hours' => 24, 'horizon' => 28, 'per_student' => 2, 'note' => 'Example \\ note', 'meeting_url' => 'https://meet.example.test/room' );

check( 'days that follow each other are one entry, over a month, a year, a leap day and a change of the clocks, whatever order they were typed in',
    array(
        WPCPM_Mentor_Days_Away::ranges( array( '2025-01-01', '2024-12-24', '2024-12-31', '2024-12-25', '2024-12-25' ) ),
        WPCPM_Mentor_Days_Away::ranges( array( '2024-02-28', '2024-02-29', '2024-03-01', '2025-03-29', '2025-03-30', '2025-03-31' ) ),
        WPCPM_Mentor_Days_Away::ranges( array() ),
    ),
    array(
        array( array( 'first' => '2024-12-24', 'last' => '2024-12-25' ), array( 'first' => '2024-12-31', 'last' => '2025-01-01' ) ),
        array( array( 'first' => '2024-02-28', 'last' => '2024-03-01' ), array( 'first' => '2025-03-29', 'last' => '2025-03-31' ) ),
        array(),
    ) );

// The dates typed in the old box: three past ones, one of them yesterday beside today and tomorrow.
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $away_hours + array( 'blocked' => array( $away_on( -40 ), $away_on( -39 ), $away_on( -1 ), $away_on( 0 ), $away_on( 1 ), $away_on( 9 ) ) );
check( 'the list holds what is to come: past days are gone from it, and days that run now keep their first day',
    WPCPM_Mentor_Days_Away::coming( 20 ),
    array( array( 'first' => $away_on( -1 ), 'last' => $away_on( 1 ) ), array( 'first' => $away_on( 9 ), 'last' => $away_on( 9 ) ) ) );

$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $away_hours + array( 'blocked' => array( $away_on( -40 ), $away_on( 12 ) ) );
check( 'a first and a last day are added, whole, beside what was there',
    press_days_away( 'add', $away_on( 20 ), $away_on( 24 ) ),
    array( array_merge( array( $away_on( -40 ), $away_on( 12 ) ), days_between( $away_on( 20 ), $away_on( 24 ) ) ), 'added', array() ) );
check( 'and the press goes back to the list', substr( $GLOBALS['redirected_to'], -16 ), '#wpcpm-days-away' );
check( 'nothing else of the schedule is touched', array_diff_key( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ], array( 'blocked' => 1 ) ), $away_hours );
check( 'one day alone is the last day left empty, or the same day twice',
    array( press_days_away( 'add', $away_on( 40 ), '' )[0], press_days_away( 'add', $away_on( 42 ), $away_on( 42 ) )[0] ),
    array( array_merge( array( $away_on( -40 ), $away_on( 12 ) ), days_between( $away_on( 20 ), $away_on( 24 ) ), array( $away_on( 40 ) ) ), array_merge( array( $away_on( -40 ), $away_on( 12 ) ), days_between( $away_on( 20 ), $away_on( 24 ) ), array( $away_on( 40 ), $away_on( 42 ) ) ) ) );
press_days_away( 'add', $away_on( 25 ), $away_on( 26 ) );
press_days_away( 'add', $away_on( 22 ), $away_on( 28 ) );
press_days_away( 'add', $away_on( 41 ), '' );
check( 'days that touch or overlap become one entry',
    WPCPM_Mentor_Days_Away::coming( 20 ),
    array( array( 'first' => $away_on( 12 ), 'last' => $away_on( 12 ) ), array( 'first' => $away_on( 20 ), 'last' => $away_on( 28 ) ), array( 'first' => $away_on( 40 ), 'last' => $away_on( 42 ) ) ) );
check( 'days that are all in the list already say so', press_days_away( 'add', $away_on( 21 ), $away_on( 23 ) )[1], 'there' );

$held_days = $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'];
$year_on   = static function ( $first ) { return ( new DateTimeImmutable( $first ) )->modify( '+1 year' )->modify( '-1 day' ); };
$refusals  = array(
	'a last day before the first'  => array( $away_on( 5 ), $away_on( 4 ), 'wpcpm-da-last', 'The last day cannot be before the first day.' ),
	'a first day that is past'     => array( $away_on( -1 ), $away_on( 4 ), 'wpcpm-da-first', 'This day is past. Choose today or a later day.' ),
	'days longer than a year'      => array( $away_on( 60 ), $year_on( $away_on( 60 ) )->modify( '+1 day' )->format( 'Y-m-d' ), 'wpcpm-da-last', 'That is longer than a year. Choose ' . $year_on( $away_on( 60 ) )->format( 'F j, Y' ) . ' or an earlier day.' ),
	'no first day'                 => array( '', $away_on( 4 ), 'wpcpm-da-first', 'Choose the first day.' ),
	'a first day that is no date'  => array( '24 December', '', 'wpcpm-da-first', 'This cannot be read as a date. Write it as 2026-12-24.' ),
	'a last day no calendar holds' => array( $away_on( 5 ), '2025-02-31', 'wpcpm-da-last', 'This cannot be read as a date. Write it as 2026-12-24.' ),
);
$GLOBALS['opts']['date_format'] = 'F j, Y';
foreach ( $refusals as $what => $one ) {
	$got  = press_days_away( 'add', $one[0], $one[1] );
	$kept = $GLOBALS['umeta'][20][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'days-away:20' ]['values'] ?? array();
	check( $what . ' is refused at its field, with what was typed kept and nothing written', array( $got, $kept ), array( array( $held_days, '', array( $one[2] => $one[3] ) ), array( 'first' => $one[0], 'last' => $one[1] ) ) );
}
check( 'a year to the day is taken', press_days_away( 'add', $away_on( 60 ), $year_on( $away_on( 60 ) )->format( 'Y-m-d' ) )[1], 'added' );
check( 'today is no past day, on the mentor\'s own calendar', press_days_away( 'add', $away_on( 0 ), '' )[1], 'added' );
press_days_away( 'remove', $away_on( 0 ), $away_on( 0 ) );

check( 'Remove takes that entry and leaves the others', press_days_away( 'remove', $away_on( 60 ), $year_on( $away_on( 60 ) )->format( 'Y-m-d' ) ), array( $held_days, 'removed', array() ) );
check( 'a second Remove of the same entry changes nothing and says so', press_days_away( 'remove', $away_on( 60 ), $away_on( 61 ) ), array( $held_days, 'gone', array() ) );
check( 'a Remove whose days cannot be read changes nothing', press_days_away( 'remove', 'x', array( 'y' ) ), array( $held_days, 'gone', array() ) );

// What a press was refused with is over with the next one, whichever it is: a request of its own, with nothing read yet.
foreach ( array( 'add' => array( $away_on( 50 ), '' ), 'remove' => array( $away_on( 50 ), $away_on( 50 ) ) ) as $what => $days ) {
	press_days_away( 'add', $away_on( 5 ), $away_on( 4 ) );
	$refused_days = isset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'days-away:20' ] );
	call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
	$_POST = array( 'mentor' => 20, 'first_day' => $days[0], 'last_day' => $days[1] );
	run( 'handle_' . $what . ' (after days that were refused)', array( 'WPCPM_Mentor_Days_Away', 'handle_' . $what ) );
	check( 'a later press forgets the refused days, ' . $what, array( $refused_days, isset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ][ WPCPM_Flash::KEPT_CHANNEL . 'days-away:20' ] ), $GLOBALS['umeta'][20][ WPCPM_Flash::META ]['days-away'] ?? '' ), array( true, false, 'add' === $what ? 'added' : 'removed' ) );
}

// Today is the mentor's own. At every hour one of these two places has another date than the site, which keeps UTC.
$site_today = gmdate( 'Y-m-d' );
$far_dates  = array();
foreach ( array( 'Pacific/Kiritimati', 'Pacific/Pago_Pago' ) as $far ) {
	$far_today   = new DateTimeImmutable( 'today', new DateTimeZone( $far ) );
	$far_dates[] = $far_today->format( 'Y-m-d' );
	$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = array( 'timezone' => $far, 'blocked' => array() ) + $away_hours;
	check( 'the day before today on the mentor\'s clock is past and today is not, in ' . $far,
	    array( press_days_away( 'add', $far_today->modify( '-1 day' )->format( 'Y-m-d' ), '' )[2], press_days_away( 'add', $far_today->format( 'Y-m-d' ), '' )[1] ),
	    array( array( 'wpcpm-da-first' => 'This day is past. Choose today or a later day.' ), 'added' ) );
}
check( 'and one of them has another date than the site', array() !== array_diff( $far_dates, array( $site_today ) ), true );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $away_hours + array( 'blocked' => $held_days );

// The weekly hours saved on their own: the days stay.
$_POST = array( 'mentor' => 20, 'availability' => array( 'timezone' => 'UTC', 'weekly' => array( 2 => $good_day ) ) );
call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
run( 'handle_save (the weekly hours alone)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
check( 'saving the weekly hours leaves the days away as they were', array( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['weekly'], $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'] ), array( array( 2 => array( array( 'start' => '10:00', 'end' => '11:00' ) ) ), $held_days ) );

// A page opened before the update still posts its box of dates: they are kept, beside what the card holds by now.
$_POST = array( 'mentor' => 20, 'availability' => array( 'timezone' => 'UTC', 'weekly' => array( 2 => $good_day ), 'blocked' => $held_days[0] . "\r\n" . $away_on( 70 ) . ', ' . $away_on( 45 ) . "\n31 February\n" ) );
call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
run( 'handle_save (a page from before the update)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
$with_typed = array_merge( $held_days, array( $away_on( 45 ), $away_on( 70 ) ) );
sort( $with_typed );
check( 'dates posted by the older page\'s box are kept', $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'], $with_typed );
$_POST['availability']['blocked'] = array( array( 'x' ) );
call_user_func( Closure::bind( static function () { self::$taken = array(); }, null, 'WPCPM_Flash' ) );
run( 'handle_save (a box that is no text)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
check( 'and a box that is no text changes no day', $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'], $with_typed );

// A mentor who never saved any hours has days away of their own all the same.
unset( $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] );
press_days_away( 'add', $away_on( 3 ), '' );
check( 'with no hours saved the days alone are stored', $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ], array( 'blocked' => array( $away_on( 3 ) ) ) );

// Somebody else's days are not a student's to change; an Administrator comes back to the same mentor.
$GLOBALS['uid'] = 30;
check( 'a student cannot add days to a mentor, nor take them away',
    array( press_days_away( 'add', $away_on( 5 ), '' )[0], $GLOBALS['died_with'], press_days_away( 'remove', $away_on( 3 ), $away_on( 3 ) )[0], $GLOBALS['died_with'] ),
    array( array( $away_on( 3 ) ), 'You cannot change that mentor&#039;s availability.', array( $away_on( 3 ) ), 'You cannot change that mentor&#039;s availability.' ) );
$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
check( 'an Administrator adds them for the mentor',
    array( press_days_away( 'add', $away_on( 4 ), '' )[0], substr( $GLOBALS['redirected_to'], -16 ) ),
    array( array( $away_on( 3 ), $away_on( 4 ) ), '#wpcpm-days-away' ) );
$GLOBALS['nonce_fails'] = true;
check( 'a press with no good nonce changes nothing',
    array( press_days_away( 'add', $away_on( 8 ), '' )[0], $GLOBALS['died_with'], press_days_away( 'remove', $away_on( 3 ), $away_on( 4 ) )[0], $GLOBALS['died_with'] ),
    array( array( $away_on( 3 ), $away_on( 4 ) ), 'The link you followed has expired.', array( $away_on( 3 ), $away_on( 4 ) ), 'The link you followed has expired.' ) );
unset( $GLOBALS['nonce_fails'] );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $held_hours[0];
WPCPM_Mentor_Availability::set_timezone( 20, 'Europe/Riga' );
// Booked calls and days away. A student whose page was open while the mentor added the day is not told that somebody
// else booked the time; a call canceled on such a day does not say that its slot is free again.
$away_slots  = WPCPM_Mentor_Availability::slots( 20 );
$away_slot   = $away_slots[ count( $away_slots ) - 1 ]['start'];
$away_before = count( $GLOBALS['posts'] );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'] = array( wp_date( 'Y-m-d', $away_slot, WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( 20 )['timezone'] ) ) );
$_POST = array( 'student' => 30, 'start' => $away_slot, 'topic' => '' );
run( 'handle_book (the mentor is away that day)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
$away_told = flashed( 1, 'call' );
check( 'a time on a day just added to the days away is not booked, and the student reads that the mentor is away',
    array( $away_told, WPCPM_Mentor_Calls::message( $away_told ), count( $GLOBALS['posts'] ) ),
    array( 'away', array( 'error', 'The mentor is away at that time. Pick another one.' ), $away_before ) );
$away_cancel = static function ( $id, $capacity ) use ( $away_slot, $student_rec ) {
	$GLOBALS['posts'][ $id ]            = new WP_Post();
	$GLOBALS['posts'][ $id ]->ID        = $id;
	$GLOBALS['posts'][ $id ]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
	$GLOBALS['pmeta'][ $id ]            = array( WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_STUDENT => 30, WPCPM_Mentor_Calls::META_START => $away_slot, WPCPM_Mentor_Calls::META_END => $away_slot + 1800, WPCPM_Mentor_Calls::META_RECORD => $student_rec, WPCPM_Mentor_Calls::META_NAME => 'Sam Student', WPCPM_Mentor_Calls::META_ZONE => 'UTC', WPCPM_Mentor_Calls::META_CAPACITY => $capacity );
	$told                               = array();
	foreach ( array( 'once', 'twice' ) as $press ) {
		$_POST = array( 'call' => $id );
		run( 'handle_cancel (on a day away, ' . $press . ')', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
		$told[] = flashed( 1, 'call' );
	}
	unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
	return $told;
};
check( 'a call canceled on a day away says it is canceled, and never that its slot is free again, at the second press too',
    array( $away_cancel( 980, 1 ), WPCPM_Mentor_Calls::message( 'cancelled-away' ) ),
    array( array( 'cancelled-away', 'cancelled-away' ), array( 'success', 'That call is canceled.' ) ) );
$GLOBALS['mail_ids'] = array();
$away_cancel( 980, 1 );
check( 'and the mentor is written to in the version of the email that does not say it either', $GLOBALS['mail_ids'], array( 'call-cancelled-mentor-away', 'call-cancelled-student' ) );
check( 'a session canceled on a day away keeps its own words', $away_cancel( 981, 5 )[0], 'session-cancelled' );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]['blocked'] = array();
check( 'and off those days the slot is free again, as today', $away_cancel( 982, 1 ), array( 'cancelled', 'cancelled' ) );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $held_hours[0];
WPCPM_Mentor_Availability::set_timezone( 20, 'Europe/Riga' );
unset( $GLOBALS['umeta'][20][ WPCPM_Flash::META ], $GLOBALS['umeta'][1][ WPCPM_Flash::META ], $GLOBALS['umeta'][30][ WPCPM_Flash::META ] );
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$_POST = array();

echo "\n=== WPCPM_Student_Report_Form ===\n";$GLOBALS['uid'] = 30; $GLOBALS['caps'] = false;
$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'api_token' => '', 'base_id' => '' );

$_POST = array( 'student' => 30, 'report' => array() );
run( 'handle_save (nothing submitted)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

$_POST = array( 'student' => 20, 'report' => array( 'x' => '1' ) );
run( 'handle_save (not your report)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

// A grade that cannot be read must bounce rather than fatal, and must not be sent as zero.
$_POST = array( 'student' => 30, 'report' => array( WPCPM_Student_Report_Form::key( 'Hours' ) => 'lots' ) );
run( 'handle_save (unreadable number)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

$_POST = array( 'student' => 30, 'report' => array( WPCPM_Student_Report_Form::key( 'Hours' ) => '120' ) );
run( 'handle_save (a readable number, no credentials)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

// Teams post as an array, including the empty value the form always carries so that unchecking
// everything still reaches the handler. A version that read every field through `is_scalar()`
// turned this into '' and saved nothing - the bug this shape is here to keep out.
$team = WPCPM_Student_Report_Form::key( 'Main Contribution Team' );

$_POST = array( 'student' => 30, 'report' => array( $team => array( 'recTEAM0000000001', '' ) ) );
run( 'handle_save (several teams, as an array)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

$_POST = array( 'student' => 30, 'report' => array( $team => array( '' ) ) );
run( 'handle_save (every team unchecked)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

// A hostile shape: nested arrays and objects must not reach Airtable or trip a type error.
$_POST = array( 'student' => 30, 'report' => array( $team => array( array( 'nope' ), 'recUNKNOWN0000001' ) ) );
run( 'handle_save (junk in the team array)', array( 'WPCPM_Student_Report_Form', 'handle_save' ) );

echo "\n=== WPCPM_Group_Sessions ===\n";
$GLOBALS['uid'] = 20; $GLOBALS['caps'] = false;

// Every rejection path, because each one is a `bounce()` or a `wp_die()` and a typo in any of them
// is a fatal on a form a mentor uses.
$_POST = array( 'mentor' => 20, 'date' => '', 'time' => '', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (no date)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$_POST = array( 'mentor' => 20, 'date' => weeks_on( 0 ), 'time' => '10:00', 'minutes' => 0, 'capacity' => 6 );
run( 'handle_create (no length)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$_POST = array( 'mentor' => 20, 'date' => weeks_on( 0 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 1 );
run( 'handle_create (capacity of one is a 1:1 call)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$_POST = array( 'mentor' => 20, 'date' => '2020-01-05', 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (in the past)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$_POST = array( 'mentor' => 20, 'date' => weeks_on( 0 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (valid)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$_POST = array( 'mentor' => 30, 'date' => weeks_on( 0 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (not your diary)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$GLOBALS['uid'] = 30;
$_POST          = array( 'session' => 0 );
run( 'handle_join (no such session)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );

$_POST = array( 'session' => 999999 );
run( 'handle_leave (not on it)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );

// 1.107.1, a mentor's request: a student may join every session that has a place. The limit of one
// upcoming call (`per_student` above) counts one-to-one calls alone, so a joined session is neither
// refused by it nor counted against a private booking.
$GLOBALS['uid'] = 20;
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $mentor_schedule;
$_POST          = array( 'mentor' => 20, 'date' => weeks_on( 1 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (a second session)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );

$sessions = array();
foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Mentor_Calls::POST_TYPE === $post->post_type && WPCPM_Mentor_Calls::capacity( $post->ID ) > 1 ) {
		$sessions[] = $post;
	}
}
check( 'two sessions stand', count( $sessions ), 2 );

$GLOBALS['uid'] = 30;
$_POST          = array( 'session' => $sessions[0]->ID );
run( 'handle_join (first session)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'the first join lands', flashed( 30, 'call' ), 'session-joined' );

// The student now holds that session as an upcoming call, as the query would answer.
$GLOBALS['query_result'] = array( $sessions[0] );
$_POST                   = array( 'session' => $sessions[1]->ID );
run( 'handle_join (second session, at the limit of one)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'a joined session does not count against the limit, so the second join lands too', flashed( 30, 'call' ), 'session-joined' );
check( 'and a private call can still be booked beside the sessions', WPCPM_Mentor_Calls::why_not_bookable( 30 ), '' );

$GLOBALS['posts'][501]            = new WP_Post();
$GLOBALS['posts'][501]->ID        = 501;
$GLOBALS['posts'][501]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['pmeta'][501]            = array(
	WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_STUDENT => 30,
	WPCPM_Mentor_Calls::META_START => time() + 172800, WPCPM_Mentor_Calls::META_END => time() + 174600,
);
$GLOBALS['query_result'] = array( $GLOBALS['posts'][501] );
check( 'while a one-to-one call still counts', '' !== WPCPM_Mentor_Calls::why_not_bookable( 30 ), true );
$GLOBALS['query_result'] = array();

// 1.108.0: a series is planned from the first date and the more dates, all or nothing.
$GLOBALS['uid'] = 20;
$posts_before   = count( $GLOBALS['posts'] );
$_POST          = array( 'mentor' => 20, 'date' => weeks_on( 4 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'Release cycle', 'more_dates' => array( weeks_on( 5 ), '', weeks_on( 6 ) ) );
run( 'handle_create (a series of three)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'the series is planned and the notice says how many', flashed( 20, 'call' ), array( 'series-planned', 3 ) );

$series = array();
foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Group_Sessions::series_of( $post->ID ) > 0 ) {
		$series[] = $post->ID;
	}
}
check( 'three sessions carry the first as their series, a week apart, the empty box ignored',
    array( count( $series ), count( $GLOBALS['posts'] ) - $posts_before, array_unique( array_map( 'WPCPM_Group_Sessions::series_of', $series ) ), array_map( function ( $id ) { return gmdate( 'Y-m-d H:i', (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_START, true ) ); }, $series ) ),
    array( 3, 3, array( $series[0] ), array( weeks_on( 4 ) . ' 10:00', weeks_on( 5 ) . ' 10:00', weeks_on( 6 ) . ' 10:00' ) ) );

$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 8 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( weeks_on( 9 ), weeks_on( 9 ) ) );
run( 'handle_create (a date given twice)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$twice = flashed( 20, 'call' );
$_POST = array( 'mentor' => 20, 'date' => weeks_on( 8 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( '2020-03-09' ) );
run( 'handle_create (a date that has passed)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$past = flashed( 20, 'call' );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][ $series[2] ] );
$_POST                   = array( 'mentor' => 20, 'date' => weeks_on( 8 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( weeks_on( 6 ) ) );
run( 'handle_create (a date the mentor already holds)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$clash                   = flashed( 20, 'call' );
$GLOBALS['query_result'] = array();
check( 'a date given twice, a date that has passed and a clash each refuse the whole list naming the date, and nothing is created',
    array( $twice, $past, $clash, count( $GLOBALS['posts'] ) - $posts_before ),
    array( array( 'series-twice', weeks_on( 9 ) ), array( 'series-past', '2020-03-09' ), array( 'series-clash', weeks_on( 6 ) ), 0 ) );

// The diary is read and the sessions are written under the booking lock, so a booking on the same
// mentor cannot take one of the starts in between (the final review of 1.108.0).
$before_lock = count( $GLOBALS['posts'] );
WPCPM_Mentor_Calls::lock_for( 20 );
$_POST = array( 'mentor' => 20, 'date' => weeks_on( 13 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( weeks_on( 14 ) ) );
run( 'handle_create (the mentor\'s lock is held)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'a held lock refuses the planning and creates nothing',
    array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $before_lock ),
    array( 'busy', 0 ) );
WPCPM_Mentor_Calls::unlock_for( 20 );

run( 'handle_create (the same press once the lock is free)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'the same press plans the series once the lock is free, and leaves the lock released',
    array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $before_lock, get_option( 'wpcpm_call_lock_20', false ) ),
    array( array( 'series-planned', 2 ), 2, false ) );

// A box holding something that is not a date is a series thing, since a box is only filled for a
// series: it is refused naming what the box held, not with the lone session's "needs a date and a
// start time" (the re-review of 1.109.0's fix wave).
$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 17 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( 'not-a-date' ) );
run( 'handle_create (a box that is not a date)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'a box holding something that is not a date refuses the list naming what it held, and creates nothing',
    array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $posts_before ),
    array( array( 'series-date', 'not-a-date' ), 0 ) );

// A crafted entry that is not text at all (`more_dates[0][]=x`) can only come from a tampered form:
// it is passed over without a warning, and the boxes that are text are read as before.
$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 17 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'more_dates' => array( array( 'x' ), weeks_on( 18 ) ) );
run( 'handle_create (a crafted box that is not text)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'a crafted box that is not text is passed over and the readable box beside it is planned',
    array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $posts_before ),
    array( array( 'series-planned', 2 ), 2 ) );

// 1.108.0: the lists group a series under one heading, the lone sessions on their own.
$lone_sessions = array();
foreach ( $GLOBALS['posts'] as $post ) {
	if ( WPCPM_Mentor_Calls::POST_TYPE === $post->post_type && WPCPM_Mentor_Calls::capacity( $post->ID ) > 1 && 0 === WPCPM_Group_Sessions::series_of( $post->ID ) ) {
		$lone_sessions[] = $post;
	}
}
$GLOBALS['query_result'] = array_merge( array( $lone_sessions[0] ), array_map( 'get_post', $series ) );

$GLOBALS['uid'] = 30;
ob_start();
WPCPM_Group_Sessions::render_student_list( $GLOBALS['users'][30], true );
$student_list = ob_get_clean();

check( 'the student\'s list draws the series under its heading with its three rows, the topic once, and the lone session as a row of its own, with Join on each row not yet joined and Leave on the one joined',
    array(
        substr_count( $student_list, 'class="wpcpm-sessions__series"' ),
        false !== strpos( $student_list, '<p class="wpcpm-sessions__series-heading"><strong>Release cycle</strong> <span class="wpcpm-sessions__series-span">3 sessions, ' . long_date( weeks_on( 4 ) ) . ' to ' . long_date( weeks_on( 6 ) ) . '</span></p>' ),
        substr_count( substr( $student_list, strpos( $student_list, 'wpcpm-sessions__list--series' ) ), '<li class="wpcpm-sessions__item">' ),
        substr_count( $student_list, 'wpcpm-call__topic">Release cycle' ),
        substr_count( $student_list, '<li class="wpcpm-sessions__item">' ),
        substr_count( $student_list, 'name="action" value="wpcpm_join_session"' ),
        substr_count( $student_list, 'name="action" value="wpcpm_leave_session"' ),
    ),
    array( 1, true, 3, 0, 4, 3, 1 ) );

$GLOBALS['uid'] = 20;
ob_start();
WPCPM_Group_Sessions::render_mentor_panel( $GLOBALS['users'][20] );
$mentor_panel = ob_get_clean();

check( 'the mentor\'s panel groups the same series and keeps Change and Cancel on every row',
    array(
        substr_count( $mentor_panel, 'class="wpcpm-sessions__series"' ),
        false !== strpos( $mentor_panel, '3 sessions, ' . long_date( weeks_on( 4 ) ) . ' to ' . long_date( weeks_on( 6 ) ) ),
        substr_count( $mentor_panel, 'name="action" value="' . WPCPM_Mentor_Calls::ACTION_CANCEL . '"' ),
    ),
    array( 1, true, 4 ) );

// The eight More dates boxes carry no label of their own beyond "Date 5", so the sentence that
// says an empty box is fine has to be attached to them (the final review of 1.108.0).
ob_start();
WPCPM_Group_Sessions::render_mentor_planner( $GLOBALS['users'][20] );
$planner = ob_get_clean();

check( 'every More dates box points at the hint that explains them, and the hint carries that id once',
    array(
        substr_count( $planner, 'name="more_dates[]"' ),
        substr_count( $planner, 'aria-describedby="wpcpm-sessions-more-hint"' ),
        substr_count( $planner, 'id="wpcpm-sessions-more-hint"' ),
    ),
    array( 8, 8, 1 ) );

// A mentor may change one session's topic, and that edit used to be invisible under a series
// heading, which carries the topic for all of them (the final review of 1.108.0).
$GLOBALS['posts'][ $series[1] ]->post_content = 'Just this one: the release party';

$GLOBALS['uid'] = 30;
ob_start();
WPCPM_Group_Sessions::render_student_list( $GLOBALS['users'][30], true );
$changed_list = ob_get_clean();

check( 'the row whose topic differs from the heading\'s prints its own, and the rows that match print none',
    array(
        substr_count( $changed_list, 'wpcpm-call__topic">Just this one: the release party' ),
        substr_count( $changed_list, 'wpcpm-call__topic">Release cycle' ),
        substr_count( $changed_list, 'class="wpcpm-call__topic"' ),
        false !== strpos( $changed_list, '<strong>Release cycle</strong>' ),
    ),
    array( 1, 0, 1, true ) );

$GLOBALS['posts'][ $series[1] ]->post_content = 'Release cycle';

// 1.108.0: Join all takes every session of the series with a place, under the booking lock.
check( 'the series offers Join all while there is something to take',
    array( substr_count( $student_list, 'name="action" value="wpcpm_join_series"' ), substr_count( $student_list, '>Join all</button>' ) ),
    array( 1, 1 ) );

// What the presses below run against: the series as the query would answer it, the student pressing.
$GLOBALS['query_result'] = array_map( 'get_post', $series );
$GLOBALS['uid']          = 30;

$_POST = array( 'series' => 0 );
run( 'handle_join_series (no such series)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
check( 'no such series is gone', flashed( 30, 'call' ), 'session-gone' );

$GLOBALS['posts'][900]            = new WP_Post();
$GLOBALS['posts'][900]->ID        = 900;
$GLOBALS['posts'][900]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['pmeta'][900]            = array(
	WPCPM_Mentor_Calls::META_MENTOR => 21, WPCPM_Mentor_Calls::META_CAPACITY => 6,
	WPCPM_Mentor_Calls::META_START => time() + 864000, WPCPM_Mentor_Calls::META_END => time() + 867600,
	WPCPM_Group_Sessions::META_SERIES => 900,
);
$GLOBALS['query_result'] = array( $GLOBALS['posts'][900] );
$_POST                   = array( 'series' => 900 );
run( 'handle_join_series (another mentor\'s series)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
check( 'another mentor\'s series is not theirs', flashed( 30, 'call' ), 'session-not-yours' );

// Somebody else's booking holds the lock at the moment of the press. Pressed here, while every
// session still has a place and the student is on none, so a `busy` answer can only be the lock
// (the final review of 1.108.0: the release assertion below named a key that never exists, so
// neither the taking nor the releasing of the lock was being read).
$GLOBALS['query_result'] = array_map( 'get_post', $series );
WPCPM_Mentor_Calls::lock_for( 20 );
$_POST = array( 'series' => $series[0] );
run( 'handle_join_series (the mentor\'s lock is held)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
check( 'a held lock refuses the press and puts nobody on anything',
    array(
        flashed( 30, 'call' ),
        WPCPM_Group_Sessions::has_joined( $series[0], 30 ),
        WPCPM_Group_Sessions::has_joined( $series[1], 30 ),
        WPCPM_Group_Sessions::has_joined( $series[2], 30 ),
    ),
    array( 'busy', false, false, false ) );
WPCPM_Mentor_Calls::unlock_for( 20 );

// The middle session fills up before the student presses.
foreach ( array( 41, 42, 43, 44, 45, 46 ) as $other ) {
	WPCPM_Mentor_Calls::add_attendee( $series[1], $other, 'recSTUDENT' . $other . '000000' );
}
$GLOBALS['query_result'] = array_map( 'get_post', $series );
$_POST                   = array( 'series' => $series[0] );
run( 'handle_join_series (two of three, one full)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
$outcome = flashed( 30, 'call' );

check( 'the student is put on the two sessions with a place, the full one is skipped and counted, and one message each goes to the student and the mentor with the file',
    array(
        $outcome,
        WPCPM_Group_Sessions::has_joined( $series[0], 30 ),
        WPCPM_Group_Sessions::has_joined( $series[1], 30 ),
        WPCPM_Group_Sessions::has_joined( $series[2], 30 ),
        count( $GLOBALS['mail'] ),
        false !== strpos( $GLOBALS['mail'][1]['subj'], 'Group sessions with Mia Mentor: 2 dates' ),
        basename( reset( $GLOBALS['mail'][1]['attachments'] ) ),
        get_option( 'wpcpm_call_lock_20', false ),
    ),
    array( array( 'series-joined-some', 2, 3, 1 ), true, false, true, 2, true, 'mentor-sessions.ics', false ) );

$_POST = array( 'series' => $series[0] );
run( 'handle_join_series (nothing left to take)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
check( 'a second press finds nothing to join', flashed( 30, 'call' ), 'series-nothing' );

ob_start();
WPCPM_Group_Sessions::render_student_list( $GLOBALS['users'][30], true );
$after_list = ob_get_clean();
check( 'and the series no longer offers Join all', substr_count( $after_list, 'name="action" value="wpcpm_join_series"' ), 0 );

// The press as it usually goes: a fresh series, a place on every session, the student on none.
// A second series rather than the first, whose middle session is full and whose other two are
// taken (the final review of 1.108.0: nothing pressed the outcome the student normally sees).
$GLOBALS['uid']          = 20;
$GLOBALS['query_result'] = array();
$before_second           = array_keys( $GLOBALS['posts'] );
$_POST                   = array( 'mentor' => 20, 'date' => weeks_on( 17 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'Patch review', 'more_dates' => array( weeks_on( 18 ), weeks_on( 19 ) ) );
run( 'handle_create (a second series of three)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'the second series is planned', flashed( 20, 'call' ), array( 'series-planned', 3 ) );

// Created in date order, so the new IDs climb with the dates and the first of them is the series.
$second_series = array_values( array_diff( array_keys( $GLOBALS['posts'] ), $before_second ) );
sort( $second_series );

$GLOBALS['uid']          = 30;
$GLOBALS['query_result'] = array_map( 'get_post', $second_series );
$_POST                   = array( 'series' => $second_series[0] );
run( 'handle_join_series (every session has a place)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );

check( 'the student is put on all three, the message says all three, and one message each goes to the student and the mentor',
    array(
        flashed( 30, 'call' ),
        WPCPM_Group_Sessions::has_joined( $second_series[0], 30 ),
        WPCPM_Group_Sessions::has_joined( $second_series[1], 30 ),
        WPCPM_Group_Sessions::has_joined( $second_series[2], 30 ),
        count( $GLOBALS['mail'] ),
        false !== strpos( $GLOBALS['mail'][1]['subj'], 'Group sessions with Mia Mentor: 3 dates' ),
    ),
    array( array( 'series-joined', 3 ), true, true, true, 2, true ) );

// 1.108.1: a session that has started draws neither Join nor Leave (the handlers refuse both through
// `session()`), says it has started, and its relative time reads "started ... ago", not "in ...".
foreach ( array( 910 => time() - 1200, 911 => time() - 1200, 912 => time() + DAY_IN_SECONDS ) as $started_id => $started_at ) {
	$GLOBALS['posts'][ $started_id ]            = new WP_Post();
	$GLOBALS['posts'][ $started_id ]->ID        = $started_id;
	$GLOBALS['posts'][ $started_id ]->post_type = WPCPM_Mentor_Calls::POST_TYPE;
	$GLOBALS['pmeta'][ $started_id ]            = array(
		WPCPM_Mentor_Calls::META_MENTOR => 20, WPCPM_Mentor_Calls::META_CAPACITY => 6,
		WPCPM_Mentor_Calls::META_START => $started_at, WPCPM_Mentor_Calls::META_END => $started_at + 3600,
	);
}
WPCPM_Mentor_Calls::add_attendee( 911, 30, $student_rec );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][910], $GLOBALS['posts'][911], $GLOBALS['posts'][912] );
$GLOBALS['uid']          = 30;
ob_start();
WPCPM_Group_Sessions::render_student_list( $GLOBALS['users'][30], true );
$started_list = ob_get_clean();
check( 'a session that has started offers neither Join nor Leave and says so, its time reads "started ... ago", and a future one still offers Join',
    array(
        substr_count( $started_list, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_JOIN . '"' ),
        substr_count( $started_list, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_LEAVE . '"' ),
        substr_count( $started_list, 'This session has started.' ),
        substr_count( $started_list, '>started 2 hours ago<' ),
        substr_count( $started_list, '>in 2 hours<' ),
    ),
    array( 1, 0, 2, 2, 1 ) );

// 1.109.0: a repeat rule fills the dates after the first (the design's section 12).
$GLOBALS['uid']          = 20;
$GLOBALS['query_result'] = array();
$posts_before            = count( $GLOBALS['posts'] );
$_POST                   = array( 'mentor' => 20, 'date' => weeks_on( 21 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'Office hours', 'repeat' => 'week', 'repeat_count' => '8' );
run( 'handle_create (every week, eight sessions)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$weekly_ids = created_since( $posts_before );
// The dates are read on the mentor's own calendar, which is what a planned session means and what
// the rule stepped through, rather than on UTC (the final review of 1.109.0).
$mentor_zone = WPCPM_Mentor_Availability::timezone( WPCPM_Mentor_Availability::get( 20 )['timezone'] );
check( 'a rule of eight weeks plans eight sessions in one series, a week apart on the mentor\'s calendar, the notice counting them',
    array(
        flashed( 20, 'call' ),
        count( $GLOBALS['posts'] ) - $posts_before,
        count( array_unique( array_map( 'WPCPM_Group_Sessions::series_of', $weekly_ids ) ) ),
        array_map( function ( $id ) use ( $mentor_zone ) { return wp_date( 'Y-m-d', (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_START, true ), $mentor_zone ); }, $weekly_ids ),
    ),
    array( array( 'series-planned', 8 ), 8, 1, array_map( 'weeks_on', range( 21, 28 ) ) ) );

$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 30 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => '', 'repeat_count' => '5' );
run( 'handle_create (does not repeat, a stray count)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$stray = array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $posts_before );

$posts_before = count( $GLOBALS['posts'] );
$outcomes     = array();
foreach ( array( 'missing' => null, 'low' => '1', 'high' => '17', 'text' => 'ten' ) as $label => $bad ) {
	$_POST = array( 'mentor' => 20, 'date' => weeks_on( 35 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => '2weeks' );
	if ( null !== $bad ) {
		$_POST['repeat_count'] = $bad;
	}
	run( 'handle_create (a rule with a ' . $label . ' count)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
	$outcomes[ $label ] = flashed( 20, 'call' );
}
$_POST = array( 'mentor' => 20, 'date' => weeks_on( 35 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => 'week', 'repeat_count' => '16', 'more_dates' => array( weeks_on( 52 ) ) );
run( 'handle_create (sixteen by rule and one box)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$outcomes['many'] = flashed( 20, 'call' );
$_POST            = array( 'mentor' => 20, 'date' => weeks_on( 35 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => 'daily', 'repeat_count' => '3' );
run( 'handle_create (a rule the form does not offer)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$outcomes['unknown'] = flashed( 20, 'call' );

check( '"Does not repeat" ignores a stray count and plans one; a rule with a missing, low, high or non-numeric count, sixteen by rule plus a box, and a rule the form does not offer each refuse the form and create nothing',
    array( $stray, $outcomes, count( $GLOBALS['posts'] ) - $posts_before ),
    array(
        array( 'session-created', 1 ),
        array( 'missing' => array( 'series-count', 16 ), 'low' => array( 'series-count', 16 ), 'high' => array( 'series-count', 16 ), 'text' => array( 'series-count', 16 ), 'many' => array( 'series-many', 16 ), 'unknown' => 'error' ),
        0,
    ) );

// The cap admits what it names: seventeen is refused above, and a rule that reaches sixteen on its
// own still plans every one of them (the final review of 1.109.0).
$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 61 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => 'week', 'repeat_count' => '16' );
run( 'handle_create (every week, sixteen sessions)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$sixteen = created_since( $posts_before );
check( 'a rule of sixteen with no boxes plans sixteen sessions in one series, the last of them fifteen weeks on',
    array(
        flashed( 20, 'call' ),
        count( $sixteen ),
        array_unique( array_map( 'WPCPM_Group_Sessions::series_of', $sixteen ) ),
        wp_date( 'Y-m-d', (int) get_post_meta( $sixteen[15], WPCPM_Mentor_Calls::META_START, true ), $mentor_zone ),
    ),
    array( array( 'series-planned', 16 ), 16, array( $sixteen[0] ), weeks_on( 76 ) ) );

// A rule and a box in one press: the box's date joins the rule's dates, and a box that repeats one
// of them is the same "given twice" refusal a list of boxes gets (the final review of 1.109.0).
$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 87 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => 'week', 'repeat_count' => '3', 'more_dates' => array( weeks_on( 90, 1 ) ) );
run( 'handle_create (a rule of three and one odd box)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$mixed      = created_since( $posts_before );
$mixed_flag = flashed( 20, 'call' );

$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => weeks_on( 91 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'repeat' => 'week', 'repeat_count' => '3', 'more_dates' => array( weeks_on( 92 ) ) );
run( 'handle_create (a box repeating one of the rule\'s dates)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'a rule of three and an odd box plan one series of four, and a box repeating a rule\'s date is refused as a date given twice with nothing created',
    array(
        $mixed_flag,
        count( $mixed ),
        array_unique( array_map( 'WPCPM_Group_Sessions::series_of', $mixed ) ),
        array_map( function ( $id ) use ( $mentor_zone ) { return wp_date( 'Y-m-d', (int) get_post_meta( $id, WPCPM_Mentor_Calls::META_START, true ), $mentor_zone ); }, $mixed ),
        flashed( 20, 'call' ),
        count( $GLOBALS['posts'] ) - $posts_before,
    ),
    array(
        array( 'series-planned', 4 ),
        4,
        array( $mixed[0] ),
        array( weeks_on( 87 ), weeks_on( 88 ), weeks_on( 89 ), weeks_on( 90, 1 ) ),
        array( 'series-twice', weeks_on( 92 ) ),
        0,
    ) );

// A start time the clocks jump over is the only `when` `plan_dates()` can still answer by the time
// the handler calls it, since every date has passed `date_string()` first: it has to say so, and
// name the date when the press carried a list (the final review of 1.109.0). The fixture mentor
// keeps UTC, which has no such hour, so the zone is borrowed for these two presses and given back.
$mentor_settings          = $GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ];
$gap_settings             = $mentor_settings;
$gap_settings['timezone'] = 'Europe/Riga';

$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $gap_settings;

list( $gap_date, $gap_time ) = summer_gap( 'Europe/Riga' );
$gap_week_before            = ( new DateTimeImmutable( $gap_date, new DateTimeZone( 'UTC' ) ) )->modify( '-7 days' )->format( 'Y-m-d' );
check( 'the zone the gap checks borrow moves its clocks forward within the year, so they have a day to plan on', '' !== $gap_date, true );

$posts_before = count( $GLOBALS['posts'] );
$_POST        = array( 'mentor' => 20, 'date' => $gap_date, 'time' => $gap_time, 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (one date, at an hour the clocks jump over)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$gap_alone = flashed( 20, 'call' );

// Four weeks from a week before: the second date is the day summer time begins in that zone.
$_POST = array( 'mentor' => 20, 'date' => $gap_week_before, 'time' => $gap_time, 'minutes' => 60, 'capacity' => 6, 'repeat' => 'week', 'repeat_count' => '4' );
run( 'handle_create (a rule whose second date has no such hour)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$gap_series = flashed( 20, 'call' );

$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $mentor_settings;

check( 'an hour the clocks jump over is refused for what it is, named by date in a series, with nothing created and the mentor\'s zone as it was',
    array( $gap_alone, $gap_series, count( $GLOBALS['posts'] ) - $posts_before, WPCPM_Mentor_Availability::get( 20 )['timezone'] ),
    array( 'session-gap', array( 'series-when', $gap_date ), 0, 'UTC' ) );

// 1.109.1: a change to one session takes the same two rules as planning one. A start the clocks
// jump over is refused rather than saved an hour late, and the diary is read and the session moved
// under the mentor's booking lock, as planning is since 1.108.0 (the re-review of 1.109.0's wave).
$moved                   = $series[2];
$moved_meta              = $GLOBALS['pmeta'][ $moved ];
$GLOBALS['query_result'] = array();
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $gap_settings;

$_POST = array( 'session' => $moved, 'date' => $gap_date, 'time' => $gap_time, 'minutes' => 60, 'capacity' => 6, 'topic' => 'Release cycle' );
run( 'handle_edit (onto an hour the clocks jump over)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$edit_gap = array( flashed( 20, 'call' ), (int) get_post_meta( $moved, WPCPM_Mentor_Calls::META_START, true ) === (int) $moved_meta[ WPCPM_Mentor_Calls::META_START ] );

$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $mentor_settings;

WPCPM_Mentor_Calls::lock_for( 20 );
$_POST = array( 'session' => $moved, 'date' => weeks_on( 15 ), 'time' => '11:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'Release cycle' );
run( 'handle_edit (the mentor\'s lock is held)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$edit_busy = array( flashed( 20, 'call' ), (int) get_post_meta( $moved, WPCPM_Mentor_Calls::META_START, true ) === (int) $moved_meta[ WPCPM_Mentor_Calls::META_START ] );
WPCPM_Mentor_Calls::unlock_for( 20 );

run( 'handle_edit (the same change once the lock is free)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$edit_done = array( flashed( 20, 'call' ), wp_date( 'Y-m-d H:i', (int) get_post_meta( $moved, WPCPM_Mentor_Calls::META_START, true ), $mentor_zone ), get_option( 'wpcpm_call_lock_20', false ) );

$GLOBALS['pmeta'][ $moved ] = $moved_meta;

check( 'a change onto an hour the clocks jump over is refused and the session stays; a held lock refuses the change; the same change lands once the lock is free and leaves it released',
    array( $edit_gap, $edit_busy, $edit_done ),
    array( array( 'session-gap', true ), array( 'busy', true ), array( 'session-updated', weeks_on( 15 ) . ' 11:00', false ) ) );

// Planning or moving a session onto a day the mentor is away is allowed, and the answer says it after its usual words: "you"
// to the mentor, "the mentor" to an Administrator, and for a series how many of its sessions are on such days.
$away_hours = array( 'blocked' => array( weeks_on( 200 ), weeks_on( 201 ) ) ) + $mentor_settings;
$away_plan  = static function ( $uid, $handler, array $post ) use ( $away_hours ) {
	$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $away_hours;
	$GLOBALS['uid']  = $uid;
	$GLOBALS['caps'] = 1 === $uid;
	$before          = count( $GLOBALS['posts'] );
	$_POST           = $post + array( 'mentor' => 20, 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'Release cycle' );
	run( $handler . ' (beside days away, by account ' . $uid . ')', array( 'WPCPM_Group_Sessions', $handler ) );
	$told = (array) flashed( $uid, 'call' );
	$made = created_since( $before );
	foreach ( $made as $id ) {
		unset( $GLOBALS['posts'][ $id ], $GLOBALS['pmeta'][ $id ] );
	}
	return array( count( $made ), WPCPM_Mentor_Calls::message( $told[0], array_map( 'strval', array_slice( $told, 1 ) ) ) );
};
$tell_them = 'The site does not email your students. Tell them.';
$one_told  = 'Your group session is created. Your students can see it and join. ' . $tell_them;
$some_told = 'Your 3 sessions are planned. Your students can see the series and join it. ' . $tell_them;
check( 'a session planned onto a day the mentor is away is created, and the answer says so, in the words of who pressed; on any other day it says nothing',
    array(
        $away_plan( 20, 'handle_create', array( 'date' => weeks_on( 200 ) ) ),
        $away_plan( 1, 'handle_create', array( 'date' => weeks_on( 200 ) ) ),
        $away_plan( 20, 'handle_create', array( 'date' => weeks_on( 202 ) ) ),
    ),
    array(
        array( 1, array( 'success', $one_told . ' You are away on that day.' ) ),
        array( 1, array( 'success', $one_told . ' The mentor is away on that day.' ) ),
        array( 1, array( 'success', $one_told ) ),
    ) );
check( 'a series says how many of its sessions are on days away, one and several, in the words of who pressed, and nothing when none is',
    array(
        $away_plan( 20, 'handle_create', array( 'date' => weeks_on( 199 ), 'more_dates' => array( weeks_on( 200 ), weeks_on( 201 ) ) ) ),
        $away_plan( 1, 'handle_create', array( 'date' => weeks_on( 199 ), 'more_dates' => array( weeks_on( 200 ), weeks_on( 201 ) ) ) ),
        $away_plan( 20, 'handle_create', array( 'date' => weeks_on( 201 ), 'more_dates' => array( weeks_on( 202 ), weeks_on( 203 ) ) ) ),
        $away_plan( 1, 'handle_create', array( 'date' => weeks_on( 201 ), 'more_dates' => array( weeks_on( 202 ), weeks_on( 203 ) ) ) ),
        $away_plan( 20, 'handle_create', array( 'date' => weeks_on( 202 ), 'more_dates' => array( weeks_on( 203 ), weeks_on( 204 ) ) ) ),
    ),
    array(
        array( 3, array( 'success', $some_told . ' 2 of the sessions are on days you are away.' ) ),
        array( 3, array( 'success', $some_told . ' 2 of the sessions are on days the mentor is away.' ) ),
        array( 3, array( 'success', $some_told . ' 1 of the sessions is on a day you are away.' ) ),
        array( 3, array( 'success', $some_told . ' 1 of the sessions is on a day the mentor is away.' ) ),
        array( 3, array( 'success', $some_told ) ),
    ) );
$edit_told = 'Your group session is updated. If the time changed, everybody on it has been emailed a new invitation.';
check( 'a session moved onto a day away moves, and the answer says so, in the words of who pressed; a new topic alone, and a move off those days, say nothing of it',
    array(
        $away_plan( 20, 'handle_edit', array( 'session' => $moved, 'date' => weeks_on( 200 ) ) ),
        wp_date( 'Y-m-d', (int) get_post_meta( $moved, WPCPM_Mentor_Calls::META_START, true ), $mentor_zone ),
        $away_plan( 20, 'handle_edit', array( 'session' => $moved, 'date' => weeks_on( 200 ), 'topic' => 'A new topic' ) ),
        $away_plan( 1, 'handle_edit', array( 'session' => $moved, 'date' => weeks_on( 201 ) ) ),
        $away_plan( 20, 'handle_edit', array( 'session' => $moved, 'date' => weeks_on( 202 ) ) ),
    ),
    array(
        array( 0, array( 'success', $edit_told . ' You are away on that day.' ) ),
        weeks_on( 200 ),
        array( 0, array( 'success', $edit_told ) ),
        array( 0, array( 'success', $edit_told . ' The mentor is away on that day.' ) ),
        array( 0, array( 'success', $edit_told ) ),
    ) );
$GLOBALS['pmeta'][ $moved ] = $moved_meta;
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $mentor_settings;
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;

ob_start();
WPCPM_Group_Sessions::render_mentor_planner( $GLOBALS['users'][20] );
$planner = ob_get_clean();
check( 'the form offers the five repeat rules and a count box from 2 to 16, described by its hint',
    array(
        substr_count( $planner, '<select id="wpcpm-session-repeat" name="repeat">' ),
        false !== strpos( $planner, '<option value="">Does not repeat</option>' ),
        false !== strpos( $planner, '<option value="week">Every week</option>' ),
        false !== strpos( $planner, '<option value="2weeks">Every two weeks</option>' ),
        false !== strpos( $planner, '<option value="4weeks">Every four weeks</option>' ),
        false !== strpos( $planner, '<option value="month">Every month</option>' ),
        substr_count( $planner, 'name="repeat_count" min="2" max="16" step="1" aria-describedby="wpcpm-sessions-repeat-hint" data-wpcpm-needs="repeat"' ),
        substr_count( $planner, 'id="wpcpm-sessions-repeat-hint"' ),
        false !== strpos( $planner, 'Counting the first date. Up to 16. The box opens once a rule is picked.' ),
    ),
    array( 1, true, true, true, true, true, 1, 1, true ) );

$GLOBALS['query_result'] = array();

$GLOBALS['uid'] = 20;
$_POST          = array( 'session' => 0, 'note' => 'Covered the release cycle.' );
run( 'handle_note (no such session)', array( 'WPCPM_Group_Sessions', 'handle_note' ) );

/**
 * A group session of the fixture mentor's, written as `create_sessions()` writes one.
 *
 * Keyed by hand below 1000, so the post store never mints the same ID for something else.
 *
 * @param int $id       Post ID.
 * @param int $start    Start, a timestamp.
 * @param int $capacity Places.
 * @param int $minutes  Length.
 */
function session_fixture( $id, $start, $capacity = 6, $minutes = 60 ) {
	$GLOBALS['posts'][ $id ]              = new WP_Post();
	$GLOBALS['posts'][ $id ]->ID          = $id;
	$GLOBALS['posts'][ $id ]->post_type   = WPCPM_Mentor_Calls::POST_TYPE;
	$GLOBALS['posts'][ $id ]->post_status = 'private';
	$GLOBALS['pmeta'][ $id ]              = array(
		WPCPM_Mentor_Calls::META_MENTOR   => 20,
		WPCPM_Mentor_Calls::META_CAPACITY => $capacity,
		WPCPM_Mentor_Calls::META_START    => $start,
		WPCPM_Mentor_Calls::META_END      => $start + $minutes * MINUTE_IN_SECONDS,
		WPCPM_Mentor_Calls::META_ZONE     => 'UTC',
	);
	unset( $GLOBALS['pmeta_rows'][ $id ] );
}

/**
 * The calendar file one sent mail carried, or '' when there is no such mail or file.
 *
 * @param int $index Which mail of the last press, from 0.
 * @return string
 */
function file_of( $index ) {
	$contents = $GLOBALS['mail'][ $index ]['contents'] ?? array();

	return $contents ? (string) reset( $contents ) : '';
}

/**
 * The UIDs a calendar file names, in the order its events come.
 *
 * @param string $ics The file.
 * @return string[]
 */
function uids_in( $ics ) {
	preg_match_all( '/^UID:(\S+)\r$/m', (string) $ics, $found );

	return $found[1];
}

/**
 * Whether the last press dropped its copies of a post, the post and its meta, with exactly these
 * booking locks held as it did: a read under the lock comes from the table only once the copy made
 * before the lock is gone (SESSIONS-5, SESSIONS-9).
 *
 * @param int      $post_id The post.
 * @param string[] $held    The lock options held at the drop; none for the reminder sweep, which
 *                          takes no lock.
 * @return bool[] Whether the post's copy was dropped, and whether its meta's was.
 */
function dropped( $post_id, array $held ) {
	return array(
		in_array( array( (int) $post_id, 'posts', $held ), $GLOBALS['cache_dropped'], true ),
		in_array( array( (int) $post_id, 'post_meta', $held ), $GLOBALS['cache_dropped'], true ),
	);
}

echo "\n=== What a press decides on is read under the lock (SESSIONS-5, SESSIONS-9) ===\n";

// The deep check of 1.109.1, SESSIONS-5: a cancellation landing between the page and the lock put
// the student on the canceled session with an invitation and no cancellation, and the reminder
// sweep reminded everybody of it. SESSIONS-9: a join landing between the page and a change of the
// places left more students than places. Each press below meets the other request at the instant
// it reads the lock key, through `on_lock_read`.
$GLOBALS['uid']          = 30;
$GLOBALS['caps']         = false;
$GLOBALS['query_result'] = array();
$locked_at               = strtotime( weeks_on( 2 ) . ' 14:00:00 UTC' );

session_fixture( 700, $locked_at );
$GLOBALS['cache_dropped'] = array();
$GLOBALS['on_lock_read']  = function () {
	wp_trash_post( 700 );
};
$_POST = array( 'session' => 700 );
run( 'handle_join (canceled as the join takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'a join whose session is canceled as it takes the lock puts nobody on it, sends no invitation, says the session is gone and leaves the lock released',
    array( flashed( 30, 'call' ), WPCPM_Group_Sessions::has_joined( 700, 30 ), count( $GLOBALS['mail'] ), get_option( 'wpcpm_call_lock_20', false ) ),
    array( 'session-gone', false, 0, false ) );
check( 'the join dropped its copy of the session while it held the lock, so what it read under the lock came from the table',
    array(
        in_array( array( 700, 'posts', array( 'wpcpm_call_lock_20' ) ), $GLOBALS['cache_dropped'], true ),
        in_array( array( 700, 'post_meta', array( 'wpcpm_call_lock_20' ) ), $GLOBALS['cache_dropped'], true ),
    ),
    array( true, true ) );

// Join all: the middle session of three is canceled as the press takes the lock. The list was read
// before it, as `series_members()` read it, so the canceled one is still in it.
foreach ( array( 701, 702, 703 ) as $week => $member ) {
	session_fixture( $member, strtotime( weeks_on( 3 + $week ) . ' 14:00:00 UTC' ) );
	$GLOBALS['pmeta'][ $member ][ WPCPM_Group_Sessions::META_SERIES ] = 701;
}
$GLOBALS['query_result'] = array( $GLOBALS['posts'][701], $GLOBALS['posts'][702], $GLOBALS['posts'][703] );
$GLOBALS['on_lock_read'] = function () {
	wp_trash_post( 702 );
};
$_POST                    = array( 'series' => 701 );
$GLOBALS['cache_dropped'] = array();
run( 'handle_join_series (a member canceled as it takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
$series_file = file_of( 1 );
check( 'Join all passes over a session canceled as it takes the lock: the student is put on the two that stand, the message counts those, the file names only them, and every session was read again from the table under the lock',
    array(
        flashed( 30, 'call' ),
        WPCPM_Group_Sessions::has_joined( 701, 30 ),
        WPCPM_Group_Sessions::has_joined( 702, 30 ),
        WPCPM_Group_Sessions::has_joined( 703, 30 ),
        uids_in( $series_file ),
        dropped( 701, array( 'wpcpm_call_lock_20' ) ),
        dropped( 702, array( 'wpcpm_call_lock_20' ) ),
        dropped( 703, array( 'wpcpm_call_lock_20' ) ),
    ),
    array( array( 'series-joined', 2 ), true, false, true, array( WPCPM_ICS::uid( 701 ), WPCPM_ICS::uid( 703 ) ), array( true, true ), array( true, true ), array( true, true ) ) );
$GLOBALS['query_result'] = array();

// Leaving and canceling take the mentor's lock as joining does: each changes who is on a session
// that a join, a change or the other of them may be reading at that moment.
session_fixture( 704, $locked_at + DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 704, 30, $student_rec );
WPCPM_Mentor_Calls::lock_for( 20 );
$_POST = array( 'session' => 704, 'student' => 30 );
run( 'handle_leave (the mentor\'s lock is held)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );
$leave_busy = array( flashed( 30, 'call' ), WPCPM_Group_Sessions::has_joined( 704, 30 ), count( $GLOBALS['mail'] ) );
WPCPM_Mentor_Calls::unlock_for( 20 );
$GLOBALS['cache_dropped'] = array();
run( 'handle_leave (the lock is free)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );
check( 'a held lock refuses a leave and keeps the student on; once it is free the session is read again from the table under the lock, the student taken off, sent the file that removes it, and the lock released',
    array( $leave_busy, flashed( 30, 'call' ), WPCPM_Group_Sessions::has_joined( 704, 30 ), count( $GLOBALS['mail'] ), false !== strpos( file_of( 0 ), 'METHOD:CANCEL' ), get_option( 'wpcpm_call_lock_20', false ), dropped( 704, array( 'wpcpm_call_lock_20' ) ) ),
    array( array( 'busy', true, 0 ), 'session-left', false, 1, true, false, array( true, true ) ) );

session_fixture( 705, $locked_at + 2 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 705, 30, $student_rec );
$GLOBALS['uid'] = 20;
WPCPM_Mentor_Calls::lock_for( 20 );
$_POST = array( 'call' => 705 );
run( 'handle_cancel (the mentor\'s lock is held)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
$cancel_busy = array( flashed( 20, 'call' ), get_post_status( 705 ), count( $GLOBALS['mail'] ) );
WPCPM_Mentor_Calls::unlock_for( 20 );
$GLOBALS['cache_dropped'] = array();
run( 'handle_cancel (the lock is free)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'a held lock refuses a cancellation and trashes nothing; once it is free the session is read again from the table under the lock, canceled, its student told, and the lock released',
    array( $cancel_busy, flashed( 20, 'call' ), get_post_status( 705 ), array_column( $GLOBALS['mail'], 'to' ), get_option( 'wpcpm_call_lock_20', false ), dropped( 705, array( 'wpcpm_call_lock_20' ) ) ),
    array( array( 'busy', 'private', 0 ), 'session-cancelled', 'trash', array( 'student@example.test' ), false, array( true, true ) ) );

// A second press of Cancel finds the session in the trash under the lock, and tells nobody again: it
// wrote to everybody a second time and raised the version once more (the fix round of SESSIONS-5).
$revision_705 = (int) get_post_meta( 705, WPCPM_Group_Sessions::META_REVISION, true );
run( 'handle_cancel (the same session again)', array( 'WPCPM_Mentor_Calls', 'handle_cancel' ) );
check( 'a second Cancel of a session already canceled writes to nobody, raises no version, says the session is gone and releases the lock',
    array( flashed( 20, 'call' ), count( $GLOBALS['mail'] ), (int) get_post_meta( 705, WPCPM_Group_Sessions::META_REVISION, true ), get_option( 'wpcpm_call_lock_20', false ) ),
    array( 'session-gone', 0, $revision_705, false ) );

// The reminder sweep reads its list once and then sends for as long as the mail host takes. The
// second session here was canceled after the list was read, so it is still in it.
session_fixture( 706, time() + 20 * HOUR_IN_SECONDS );
session_fixture( 707, time() + 21 * HOUR_IN_SECONDS );
foreach ( array( 706, 707 ) as $reminded ) {
	WPCPM_Mentor_Calls::add_attendee( $reminded, 30, $student_rec );
	$GLOBALS['booked_at'][ $reminded ] = time() - 3 * DAY_IN_SECONDS;
}
wp_trash_post( 707 );
$GLOBALS['query_result']  = array( $GLOBALS['posts'][706], $GLOBALS['posts'][707] );
$GLOBALS['mail']          = array();
$GLOBALS['cache_dropped'] = array();
WPCPM_Mentor_Calls::send_reminders();
check( 'the reminder sweep reads each session again from the table, holding no lock, and passes over one canceled after it read its list: the standing one is reminded to its mentor and student, the canceled one to nobody and left unmarked',
    array( array_column( $GLOBALS['mail'], 'to' ), '' !== get_post_meta( 706, WPCPM_Mentor_Calls::META_REMINDED, true ), get_post_meta( 707, WPCPM_Mentor_Calls::META_REMINDED, true ), dropped( 706, array() ), dropped( 707, array() ) ),
    array( array( 'mentor@example.test', 'student@example.test' ), true, '', array( true, true ), array( true, true ) ) );
$GLOBALS['query_result'] = array();

// SESSIONS-9: five places, three students, and the mentor lowers the places to three while a
// fourth student joins in between.
session_fixture( 708, $locked_at + 3 * DAY_IN_SECONDS, 5 );
foreach ( array( 30, 51, 52 ) as $on ) {
	WPCPM_Mentor_Calls::add_attendee( 708, $on, 'recSTUDENT' . $on . '000000' );
}
$GLOBALS['on_lock_read'] = function () {
	WPCPM_Mentor_Calls::add_attendee( 708, 53, 'recSTUDENT53000000' );
};
$_POST                    = array( 'session' => 708, 'date' => wp_date( 'Y-m-d', $locked_at + 3 * DAY_IN_SECONDS ), 'time' => '14:00', 'minutes' => 60, 'capacity' => 3, 'topic' => '' );
$GLOBALS['cache_dropped'] = array();
run( 'handle_edit (a join lands as the change takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
check( 'the places are compared with the students on the session read again from the table under the lock, so a join landing in between refuses the change and the places stay',
    array( flashed( 20, 'call' ), (int) get_post_meta( 708, WPCPM_Mentor_Calls::META_CAPACITY, true ), count( WPCPM_Mentor_Calls::attendees( 708 ) ), get_option( 'wpcpm_call_lock_20', false ), dropped( 708, array( 'wpcpm_call_lock_20' ) ) ),
    array( 'session-shrink', 5, 4, false, array( true, true ) ) );

// And a change read before a cancellation must not move the canceled session: its invitation would
// put the session back in every student's calendar.
session_fixture( 709, $locked_at + 4 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 709, 30, $student_rec );
$GLOBALS['on_lock_read'] = function () {
	wp_trash_post( 709 );
};
$_POST                    = array( 'session' => 709, 'date' => wp_date( 'Y-m-d', $locked_at + 5 * DAY_IN_SECONDS ), 'time' => '15:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
$GLOBALS['cache_dropped'] = array();
run( 'handle_edit (canceled as the change takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
check( 'a change whose session is canceled as it takes the lock reads it again from the table under the lock, moves nothing and sends nobody an invitation',
    array( flashed( 20, 'call' ), (int) get_post_meta( 709, WPCPM_Mentor_Calls::META_START, true ), count( $GLOBALS['mail'] ), get_option( 'wpcpm_call_lock_20', false ), dropped( 709, array( 'wpcpm_call_lock_20' ) ) ),
    array( 'session-gone', $locked_at + 4 * DAY_IN_SECONDS, 0, false, array( true, true ) ) );

foreach ( range( 700, 709 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['mail'] = array();

echo "\n=== Every calendar file outranks the one before it (SESSIONS-3) ===\n";

/**
 * Note what each calendar file the last press sent says of its events, by recipient.
 *
 * @param array $ledger Recipient to a list of `array( METHOD, SEQUENCE )`, filled by reference.
 */
function note_sequences( array &$ledger ) {
	foreach ( $GLOBALS['mail'] as $sent ) {
		foreach ( $sent['contents'] as $ics ) {
			if ( ! preg_match( '/^METHOD:(\w+)\r$/m', (string) $ics, $method ) || ! preg_match_all( '/^SEQUENCE:(\d+)\r$/m', (string) $ics, $sequences ) ) {
				continue;
			}

			foreach ( $sequences[1] as $sequence ) {
				$ledger[ $sent['to'] ][] = array( $method[1], (int) $sequence );
			}
		}
	}
}

/**
 * Whether every sequence in a recipient's list is higher than the one before it.
 *
 * @param array $sent `array( METHOD, SEQUENCE )` pairs, in the order they were sent.
 * @return bool
 */
function rising( array $sent ) {
	$last = -1;

	foreach ( $sent as $one ) {
		if ( $one[1] <= $last ) {
			return false;
		}

		$last = $one[1];
	}

	return true;
}

// The deep check of 1.109.1, SESSIONS-3: only a move carried the session's revision, so after two
// moves a leave and a cancellation went out below the version the calendars held, and a student who
// left and joined again was sent a first version after their own cancellation. A compliant calendar
// ignores a file that does not outrank what it holds, so the session stayed in it, or never came back.
$GLOBALS['users'][32]        = new WP_User( 32, 'Kim Student', 'kim@example.test' );
$GLOBALS['users'][32]->roles = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['umeta'][32]        = array(
	WPCPM_Students_Sync::META_RECORD_ID => 'recSTUDENT3200000',
	WPCPM_Students_Sync::META_MENTOR    => array( 'record_id' => $mentor_rec, 'name' => 'Mia Mentor' ),
);
$GLOBALS['query_result']     = array();
$GLOBALS['caps']             = false;
$versioned_at                = strtotime( weeks_on( 6 ) . ' 16:00:00 UTC' );

session_fixture( 720, $versioned_at );

$ledger = array();
$presses = array(
	array( 30, 'WPCPM_Group_Sessions', 'handle_join', array( 'session' => 720 ) ),
	array( 32, 'WPCPM_Group_Sessions', 'handle_join', array( 'session' => 720 ) ),
	array( 20, 'WPCPM_Group_Sessions', 'handle_edit', array( 'session' => 720, 'date' => weeks_on( 6 ), 'time' => '17:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' ) ),
	array( 20, 'WPCPM_Group_Sessions', 'handle_edit', array( 'session' => 720, 'date' => weeks_on( 6 ), 'time' => '18:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' ) ),
	array( 32, 'WPCPM_Group_Sessions', 'handle_leave', array( 'session' => 720 ) ),
	array( 32, 'WPCPM_Group_Sessions', 'handle_join', array( 'session' => 720 ) ),
	array( 20, 'WPCPM_Mentor_Calls', 'handle_cancel', array( 'call' => 720 ) ),
);

foreach ( $presses as $press ) {
	$GLOBALS['uid'] = $press[0];
	$_POST          = $press[3];
	run( $press[2] . ' (session 720, as user ' . $press[0] . ')', array( $press[1], $press[2] ) );
	flashed( $press[0], 'call' );
	note_sequences( $ledger );
}

check( 'after two moves, a leave, a join again and a cancellation, every file each person was sent outranks the one before it',
    array(
        array_column( $ledger['student@example.test'] ?? array(), 0 ),
        rising( $ledger['student@example.test'] ?? array() ),
        array_column( $ledger['kim@example.test'] ?? array(), 0 ),
        rising( $ledger['kim@example.test'] ?? array() ),
        array_column( $ledger['mentor@example.test'] ?? array(), 0 ),
        rising( $ledger['mentor@example.test'] ?? array() ),
    ),
    array(
        array( 'REQUEST', 'REQUEST', 'REQUEST', 'CANCEL' ), true,
        array( 'REQUEST', 'REQUEST', 'REQUEST', 'CANCEL', 'REQUEST', 'CANCEL' ), true,
        array( 'REQUEST', 'REQUEST', 'REQUEST' ), true,
    ) );

// With no move at all: the student's own cancellation and the invitation after it.
session_fixture( 721, $versioned_at + DAY_IN_SECONDS );

$ledger = array();

foreach ( array( 'handle_join', 'handle_leave', 'handle_join' ) as $step ) {
	$GLOBALS['uid'] = 30;
	$_POST          = array( 'session' => 721 );
	run( $step . ' (session 721)', array( 'WPCPM_Group_Sessions', $step ) );
	flashed( 30, 'call' );
	note_sequences( $ledger );
}

check( 'a student who leaves and joins again with nothing moved is sent a join, a cancellation and a join, each outranking the last, and so is the mentor',
    array(
        array_column( $ledger['student@example.test'] ?? array(), 0 ),
        rising( $ledger['student@example.test'] ?? array() ),
        rising( $ledger['mentor@example.test'] ?? array() ),
    ),
    array( array( 'REQUEST', 'CANCEL', 'REQUEST' ), true, true ) );

// Join all puts each session's own version on its event: the second session here was moved twice.
foreach ( array( 722, 723 ) as $week => $member ) {
	session_fixture( $member, $versioned_at + ( 7 + 7 * $week ) * DAY_IN_SECONDS );
	$GLOBALS['pmeta'][ $member ][ WPCPM_Group_Sessions::META_SERIES ] = 722;
}
$GLOBALS['pmeta'][723][ WPCPM_Group_Sessions::META_REVISION ] = 2;
$GLOBALS['query_result'] = array( $GLOBALS['posts'][722], $GLOBALS['posts'][723] );
$GLOBALS['uid']          = 30;
$_POST                   = array( 'series' => 722 );
run( 'handle_join_series (722 and 723)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
flashed( 30, 'call' );
preg_match_all( '/^SEQUENCE:(\d+)\r$/m', file_of( 1 ), $series_versions );
check( 'Join all\'s file carries each session\'s own version, raised by the join, on that session\'s event',
    array( uids_in( file_of( 1 ) ), $series_versions[1], (int) get_post_meta( 722, WPCPM_Group_Sessions::META_REVISION, true ), (int) get_post_meta( 723, WPCPM_Group_Sessions::META_REVISION, true ) ),
    array( array( WPCPM_ICS::uid( 722 ), WPCPM_ICS::uid( 723 ) ), array( '1', '3' ), 1, 3 ) );

// A second press of the same Join, landing after the first took the place, raises nothing and
// sends no second invitation: only a join that puts somebody on the session is a new version.
session_fixture( 724, $versioned_at + 21 * DAY_IN_SECONDS );
$GLOBALS['on_lock_read'] = function () use ( $student_rec ) {
	WPCPM_Mentor_Calls::add_attendee( 724, 30, $student_rec );
};
$GLOBALS['uid'] = 30;
$_POST          = array( 'session' => 724 );
run( 'handle_join (the same press twice)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'a join that finds the student already on under the lock says so, raises no version and sends nothing',
    array( flashed( 30, 'call' ), (int) get_post_meta( 724, WPCPM_Group_Sessions::META_REVISION, true ), count( $GLOBALS['mail'] ), count( WPCPM_Mentor_Calls::attendees( 724 ) ) ),
    array( 'session-already', 0, 0, 1 ) );

// And when the first press took the last place: the second is told the student is on it, not that
// the session is full (the fix round of SESSIONS-3: the room was read before the student was).
session_fixture( 725, $versioned_at + 28 * DAY_IN_SECONDS, 2 );
WPCPM_Mentor_Calls::add_attendee( 725, 51, 'recSTUDENT51000000' );
$GLOBALS['on_lock_read'] = function () use ( $student_rec ) {
	WPCPM_Mentor_Calls::add_attendee( 725, 30, $student_rec );
};
$_POST = array( 'session' => 725 );
run( 'handle_join (the same press twice, the first taking the last place)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'a join that finds the student already on the session\'s last place says they are on it, not that it is full',
    array( flashed( 30, 'call' ), count( $GLOBALS['mail'] ), WPCPM_Mentor_Calls::attendees( 725 ) ),
    array( 'session-already', 0, array( 51, 30 ) ) );

foreach ( range( 720, 725 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['query_result'] = array();
$GLOBALS['mail']         = array();
$GLOBALS['uid']          = 20;

echo "\n=== A session blocks its whole length, not its start (SESSIONS-4) ===\n";

// The deep check of 1.109.1, SESSIONS-4: the diary answered instants, so a sixty-minute session at
// 10:00 over thirty-minute slots left 10:30 bookable, a session at 10:15 blocked nothing at all,
// and a session planned over a booked call at another minute was accepted. The fixture mentor
// offers 09:00 to 12:00 UTC in thirty-minute slots, and `weeks_on( 0 )` is inside their horizon.
$GLOBALS['uid']  = 30;
$GLOBALS['caps'] = false;
$span_day        = weeks_on( 0 );
$at              = function ( $hm ) use ( $span_day ) {
	return strtotime( $span_day . ' ' . $hm . ':00 UTC' );
};
$offered_on_day  = function () use ( $span_day ) {
	$times = array();

	foreach ( WPCPM_Mentor_Availability::slots( 20 ) as $slot ) {
		if ( gmdate( 'Y-m-d', $slot['start'] ) === $span_day ) {
			$times[] = gmdate( 'H:i', $slot['start'] );
		}
	}

	return $times;
};

session_fixture( 730, $at( '10:00' ) );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][730] );
$on_the_hour             = $offered_on_day();

session_fixture( 731, $at( '10:15' ) );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][731] );
$off_the_grid            = $offered_on_day();

check( 'a slot that starts inside a session is not offered, whether the session starts on the slot grid or between its slots',
    array( $on_the_hour, $off_the_grid ),
    array( array( '09:00', '09:30', '11:00', '11:30' ), array( '09:00', '09:30', '11:30' ) ) );

// And a booking for such a slot is refused under the lock, as a slot somebody else took is.
$GLOBALS['query_result'] = array( $GLOBALS['posts'][730] );
$posts_before            = count( $GLOBALS['posts'] );
$_POST                   = array( 'start' => $at( '10:30' ), 'topic' => '' );
run( 'handle_book (a slot inside a session)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
check( 'booking a slot that starts inside a session is refused and books nothing',
    array( flashed( 30, 'call' ), count( $GLOBALS['posts'] ) - $posts_before ),
    array( 'taken', 0 ) );

// A one-to-one call from 10:15 to 10:45 stands, and the mentor plans a session from 10:00 to 11:00.
$GLOBALS['posts'][732]              = new WP_Post();
$GLOBALS['posts'][732]->ID          = 732;
$GLOBALS['posts'][732]->post_type   = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['posts'][732]->post_status = 'private';
$GLOBALS['pmeta'][732]              = array(
	WPCPM_Mentor_Calls::META_MENTOR  => 20,
	WPCPM_Mentor_Calls::META_STUDENT => 30,
	WPCPM_Mentor_Calls::META_START   => $at( '10:15' ),
	WPCPM_Mentor_Calls::META_END     => $at( '10:45' ),
);
$GLOBALS['query_result'] = array( $GLOBALS['posts'][732] );
$GLOBALS['uid']          = 20;
$posts_before            = count( $GLOBALS['posts'] );
$_POST                   = array( 'mentor' => 20, 'date' => $span_day, 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (over a booked call at another minute)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
check( 'a session planned over a booked call that starts at another minute is refused, and nothing is created',
    array( flashed( 20, 'call' ), count( $GLOBALS['posts'] ) - $posts_before ),
    array( 'session-clash', 0 ) );

// And a session moved onto a time another of the mentor's calls runs through is refused, while one
// moved to start as that call ends lands: the harness answers every query with the same list, so it
// is the second press that shows the change is judged by the spans and not by the list's being there.
$GLOBALS['query_result'] = array( $GLOBALS['posts'][732] );
$_POST                   = array( 'session' => 730, 'date' => $span_day, 'time' => '10:30', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
run( 'handle_edit (onto a time a call runs through)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$over_a_call = array( flashed( 20, 'call' ), (int) get_post_meta( 730, WPCPM_Mentor_Calls::META_START, true ) );
$_POST       = array( 'session' => 730, 'date' => $span_day, 'time' => '10:45', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
run( 'handle_edit (to start as a call ends)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
check( 'a session moved onto a time another call of the mentor\'s runs through is refused and stays, and moved to start as that call ends it lands',
    array( $over_a_call, flashed( 20, 'call' ), (int) get_post_meta( 730, WPCPM_Mentor_Calls::META_START, true ) ),
    array( array( 'session-clash', $at( '10:00' ) ), 'session-updated', $at( '10:45' ) ) );

// Only a change of the time is tested for overlap: a session that already overlaps a call, as one
// planned before the span rule may, is still the mentor's to retitle or to give more places (the
// fix round of SESSIONS-4). A call from 10:30 to 11:00 stands beside the session from 10:00 to 11:00.
session_fixture( 733, $at( '10:00' ) );
$GLOBALS['posts'][734]              = new WP_Post();
$GLOBALS['posts'][734]->ID          = 734;
$GLOBALS['posts'][734]->post_type   = WPCPM_Mentor_Calls::POST_TYPE;
$GLOBALS['posts'][734]->post_status = 'private';
$GLOBALS['pmeta'][734]              = array(
	WPCPM_Mentor_Calls::META_MENTOR  => 20,
	WPCPM_Mentor_Calls::META_STUDENT => 30,
	WPCPM_Mentor_Calls::META_START   => $at( '10:30' ),
	WPCPM_Mentor_Calls::META_END     => $at( '11:00' ),
);
$GLOBALS['query_result'] = array( $GLOBALS['posts'][734] );
$_POST                   = array( 'session' => 733, 'date' => $span_day, 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'A better title' );
run( 'handle_edit (the topic alone, beside an overlap from before)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$retitled = array( flashed( 20, 'call' ), $GLOBALS['posts'][733]->post_content );
$_POST    = array( 'session' => 733, 'date' => $span_day, 'time' => '10:00', 'minutes' => 60, 'capacity' => 9, 'topic' => 'A better title' );
run( 'handle_edit (the places alone, beside an overlap from before)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
check( 'a change of the topic or of the places alone is saved beside an overlap the session already had, and the time stays',
    array( $retitled, flashed( 20, 'call' ), (int) get_post_meta( 733, WPCPM_Mentor_Calls::META_CAPACITY, true ), (int) get_post_meta( 733, WPCPM_Mentor_Calls::META_START, true ) ),
    array( array( 'session-updated', 'A better title' ), 'session-updated', 9, $at( '10:00' ) ) );

foreach ( range( 730, 734 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['query_result'] = array();
$GLOBALS['mail']         = array();

echo "\n=== A student moved to another mentor (SESSIONS-7) ===\n";

// The deep check of 1.109.1, SESSIONS-7: nothing took a re-paired student off the old mentor's
// sessions, their page drew no way off them, and the old mentor's note on any of them was refused
// for everybody. Lee (33) was Mia's (20) and is now Noa's (21): his card names Noa, and Noa's list
// holds him while Mia's does not, so the two syncs agree.
$noa_rec = 'recMENTORNOAONEXX';
$lee_rec = 'recSTUDENT3300000';

$GLOBALS['users'][33]        = new WP_User( 33, 'Lee Student', 'lee@example.test' );
$GLOBALS['users'][33]->roles = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_RECORD_ID ] = $noa_rec;
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ]   = array( array( 'record_id' => $lee_rec, 'name' => 'Lee Student', 'is_past' => false ) );
$GLOBALS['umeta'][21][ WPCPM_Mentor_Availability::META ]    = $mentor_schedule;
$GLOBALS['umeta'][33]                                       = array(
	WPCPM_Students_Sync::META_RECORD_ID => $lee_rec,
	WPCPM_Students_Sync::META_MENTOR    => array( 'record_id' => $noa_rec, 'name' => 'Noa Mentor' ),
);
$repaired_at = strtotime( weeks_on( 7 ) . ' 16:00:00 UTC' );

session_fixture( 740, $repaired_at );
WPCPM_Mentor_Calls::add_attendee( 740, 33, $lee_rec );

/**
 * Hand the re-paired student to the sync's step, as it runs once the card is written.
 *
 * @param WP_Post[] $on The upcoming calls the student's query answers.
 * @return int How many sessions they were taken off.
 */
function leave_former_of( array $on ) {
	$GLOBALS['query_result'] = $on;
	$GLOBALS['mail']         = array();
	$GLOBALS['mail_ids']     = array();
	$left                    = WPCPM_Group_Sessions::leave_former( 33 );
	$GLOBALS['query_result'] = array();

	return $left;
}

// Not settled: Noa's list does not hold Lee yet, since the mentors sync has not run since his card
// was rewritten. Then settled on the new side, but Mia's list still holds him.
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ] = array();
$unsettled_new = array( leave_former_of( array( $GLOBALS['posts'][740] ) ), WPCPM_Group_Sessions::has_joined( 740, 33 ), count( $GLOBALS['mail'] ) );
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => $lee_rec, 'name' => 'Lee Student', 'is_past' => false ) );
$mia_mentees = $GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ];
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ][] = array( 'record_id' => $lee_rec, 'name' => 'Lee Student', 'is_past' => false );
$unsettled_old = array( leave_former_of( array( $GLOBALS['posts'][740] ) ), WPCPM_Group_Sessions::has_joined( 740, 33 ), count( $GLOBALS['mail'] ) );
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ] = $mia_mentees;

check( 'while either side of the pairing still disagrees, the sync leaves the student on the old mentor\'s session and writes to nobody',
    array( $unsettled_new, $unsettled_old ),
    array( array( 0, true, 0 ), array( 0, true, 0 ) ) );

// Settled: the sync takes him off, with the file that takes it out of his calendar.
$settled = leave_former_of( array( $GLOBALS['posts'][740] ) );
check( 'once the pairing has settled, the sync takes the student off the old mentor\'s upcoming session, tells him why, and sends the cancellation for his calendar',
    array(
        $settled,
        WPCPM_Group_Sessions::has_joined( 740, 33 ),
        array_column( $GLOBALS['mail'], 'to' ),
        false !== strpos( $GLOBALS['mail'][0]['subj'] ?? '', 'is released' ),
        false !== strpos( $GLOBALS['mail'][0]['body'] ?? '', 'You have a new mentor' ),
        uids_in( file_of( 0 ) ),
        false !== strpos( file_of( 0 ), 'METHOD:CANCEL' ),
        get_option( 'wpcpm_call_lock_20', false ),
    ),
    array( 1, false, array( 'lee@example.test' ), true, true, array( WPCPM_ICS::uid( 740 ) ), true, false ) );

// A session under way is left alone, as a Leave is refused on one.
session_fixture( 741, time() - 600 );
WPCPM_Mentor_Calls::add_attendee( 741, 33, $lee_rec );
check( 'a session of the old mentor\'s that has already started is left as it is',
    array( leave_former_of( array( $GLOBALS['posts'][741] ) ), WPCPM_Group_Sessions::has_joined( 741, 33 ), count( $GLOBALS['mail'] ) ),
    array( 0, true, 0 ) );

// Until the sync runs, his page has to offer the way off: Leave on the old mentor's session, saying
// whose it is, and no Join on one of hers he is not on.
session_fixture( 742, $repaired_at + DAY_IN_SECONDS );
$GLOBALS['pmeta'][742][ WPCPM_Mentor_Calls::META_MENTOR ] = 21;
session_fixture( 743, $repaired_at + 2 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 740, 33, $lee_rec );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][740], $GLOBALS['posts'][742], $GLOBALS['posts'][743] );
$GLOBALS['uid']          = 33;
ob_start();
WPCPM_Group_Sessions::render_student_list( $GLOBALS['users'][33], true );
$repaired_list = ob_get_clean();
check( 'the re-paired student\'s list offers Leave on the old mentor\'s session he is on and says whose it is, Join on his new mentor\'s, and no Join on the old mentor\'s he is not on',
    array(
        substr_count( $repaired_list, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_LEAVE . '"' ),
        substr_count( $repaired_list, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_JOIN . '"' ),
        substr_count( $repaired_list, '<input type="hidden" name="session" value="742" />' ),
        substr_count( $repaired_list, 'With Mia Mentor' ),
        false !== strpos( $repaired_list, 'Group sessions with your mentor' ),
    ),
    array( 1, 1, 1, 2, false ) );

$_POST = array( 'session' => 740 );
run( 'handle_leave (the re-paired student leaves the old mentor\'s session)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );
check( 'and his Leave there takes him off it', array( flashed( 33, 'call' ), WPCPM_Group_Sessions::has_joined( 740, 33 ) ), array( 'session-left', false ) );

// The old mentor notes the session afterwards: Sam is still hers, Lee no longer is.
session_fixture( 744, $repaired_at + 3 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 744, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 744, 33, $lee_rec );
$GLOBALS['uid']          = 20;
$GLOBALS['caps']         = false;
$GLOBALS['query_result'] = array();
$_POST                   = array( 'session' => 744, 'note' => 'Went through the release.' );
run( 'handle_note (the old mentor, a re-paired student on the session)', array( 'WPCPM_Group_Sessions', 'handle_note' ) );
$old_mentor_note = flashed( 20, 'call' );

// A record on a session that nobody may note, which only a broken row can be, is refused in the
// words the refusal carries rather than the one flash every failure shared.
session_fixture( 745, $repaired_at + 4 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 745, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 745, 46, 'not-a-record' );
$_POST = array( 'session' => 745, 'note' => 'Went through the release.' );
run( 'handle_note (a record nobody may note)', array( 'WPCPM_Group_Sessions', 'handle_note' ) );
check( 'the old mentor\'s note on a session with a re-paired student is saved, and a note refused for somebody on the session says so in its own words',
    array( $old_mentor_note, flashed( 20, 'call' ), WPCPM_Mentor_Calls::message( 'session-note-denied' ) ),
    array( 'session-noted', 'session-note-denied', array( 'error', 'You cannot add notes for everybody on that session.' ) ) );

// The owner's decision of 13 November 2026: once the pairing has settled, the sync also cancels the
// moved student's upcoming one-to-one calls with the old mentor, and writes to both of them in the
// "Call canceled" email, saying the site did it and why. Lee's calls with Mia: 746 tomorrow, 747
// under way, 748 with Noa, his new mentor.
/**
 * A one-to-one call booked by Lee.
 *
 * @param int $id     Post ID.
 * @param int $start  Start, a timestamp.
 * @param int $mentor Mentor user ID.
 */
function moved_call_fixture( $id, $start, $mentor = 20 ) {
	$GLOBALS['posts'][ $id ]              = new WP_Post();
	$GLOBALS['posts'][ $id ]->ID          = $id;
	$GLOBALS['posts'][ $id ]->post_type   = WPCPM_Mentor_Calls::POST_TYPE;
	$GLOBALS['posts'][ $id ]->post_status = 'private';
	$GLOBALS['pmeta'][ $id ]              = array(
		WPCPM_Mentor_Calls::META_MENTOR  => $mentor,
		WPCPM_Mentor_Calls::META_STUDENT => 33,
		WPCPM_Mentor_Calls::META_RECORD  => 'recSTUDENT3300000',
		WPCPM_Mentor_Calls::META_NAME    => 'Lee Student',
		WPCPM_Mentor_Calls::META_START   => $start,
		WPCPM_Mentor_Calls::META_END     => $start + 1800,
		WPCPM_Mentor_Calls::META_ZONE    => 'UTC',
	);
	unset( $GLOBALS['pmeta_rows'][ $id ] );
}

/**
 * What the last sync step's mail said, by recipient: the template, whether its file cancels, and
 * the words that name who canceled.
 *
 * @return array
 */
function moved_mail() {
	$out = array();

	foreach ( $GLOBALS['mail'] as $index => $sent ) {
		$out[ $sent['to'] ] = array(
			false !== strpos( file_of( $index ), 'METHOD:CANCEL' ),
			false !== strpos( $sent['body'], 'the site, because this student now has another mentor' ),
			false !== strpos( $sent['body'], 'the site, because you now have another mentor' ),
			false !== strpos( $sent['body'], 'an Administrator' ),
			false !== strpos( $sent['subj'], 'canceled' ),
			false !== strpos( $sent['body'], 'The slot is free again and open for booking.' ),
			false !== strpos( $sent['body'], 'You can book another time on your Student Report Card.' ),
		);
	}

	ksort( $out );

	$ids = $GLOBALS['mail_ids'] ?? array();
	sort( $ids );

	return array( count( $GLOBALS['mail'] ), $ids, $out );
}

$moved_want = array(
	2,
	array( 'call-cancelled-mentor', 'call-cancelled-student' ),
	array(
		'lee@example.test'    => array( true, false, true, false, true, false, true ),
		'mentor@example.test' => array( true, true, false, false, true, true, false ),
	),
);

foreach ( array( 'the sync' => 0, 'the old mentor' => 20, 'an Administrator' => 1 ) as $moved_by => $moved_uid ) {
	$GLOBALS['uid'] = $moved_uid;
	$GLOBALS['caps'] = 1 === $moved_uid;
	moved_call_fixture( 746, time() + DAY_IN_SECONDS );
	$moved_left = leave_former_of( array( $GLOBALS['posts'][746] ) );
	check( 'once the pairing has settled, the sync cancels the student\'s upcoming one-to-one call with the old mentor and writes to both, saying the site did it and why (run by ' . $moved_by . ')',
	    array(
	        $moved_left,
	        $GLOBALS['posts'][746]->post_status,
	        get_post_meta( 746, WPCPM_Mentor_Calls::META_CANCELLED_BY, true ),
	        moved_mail(),
	        get_option( 'wpcpm_call_lock_20', false ),
	    ),
	    array( 1, 'trash', 0, $moved_want, false ) );
}
$GLOBALS['uid']  = 0;
$GLOBALS['caps'] = false;

// A second run over what the first left: the query asks for live calls only, so it finds none; and
// handed the trashed call anyway, the run still cancels nothing and writes to nobody.
$moved_live = array_values( array_filter( array( $GLOBALS['posts'][746] ), function ( $p ) { return 'private' === $p->post_status; } ) );
check( 'a second run of the sync after the cancellation writes to nobody, whether the call in the trash is left out of its query or handed to it',
    array( leave_former_of( $moved_live ), count( $GLOBALS['mail'] ), leave_former_of( array( $GLOBALS['posts'][746] ) ), count( $GLOBALS['mail'] ), $GLOBALS['posts'][746]->post_status ),
    array( 0, 0, 0, 0, 'trash' ) );
check( 'and the call handed to it again in the trash is not canceled twice',
    array( WPCPM_Mentor_Calls::cancel_moved( 746 ), count( $GLOBALS['mail'] ) ),
    array( 'gone', 0 ) );

// Under way: left as it is.
moved_call_fixture( 747, time() - 600 );
check( 'a one-to-one call with the old mentor that has already started is left as it is',
    array( leave_former_of( array( $GLOBALS['posts'][747] ) ), $GLOBALS['posts'][747]->post_status, count( $GLOBALS['mail'] ), WPCPM_Mentor_Calls::cancel_moved( 747 ) ),
    array( 0, 'private', 0, 'started' ) );

// Not settled, then two mentors, then the new mentor's own call.
moved_call_fixture( 746, time() + DAY_IN_SECONDS );
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ] = array();
$moved_unsettled = array( leave_former_of( array( $GLOBALS['posts'][746] ) ), $GLOBALS['posts'][746]->post_status, count( $GLOBALS['mail'] ) );
$GLOBALS['umeta'][21][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'record_id' => $lee_rec, 'name' => 'Lee Student', 'is_past' => false ) );
$mia_mentees = $GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ];
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ][] = array( 'record_id' => $lee_rec, 'name' => 'Lee Student', 'is_past' => false );
$moved_two = array( leave_former_of( array( $GLOBALS['posts'][746] ) ), $GLOBALS['posts'][746]->post_status, count( $GLOBALS['mail'] ) );
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ] = $mia_mentees;
moved_call_fixture( 748, time() + DAY_IN_SECONDS, 21 );
$moved_new = array( leave_former_of( array( $GLOBALS['posts'][748] ) ), $GLOBALS['posts'][748]->post_status, count( $GLOBALS['mail'] ) );
check( 'nothing is canceled while the new pairing has not settled, while the old mentor\'s list still holds the student, or for a call with the new mentor',
    array( $moved_unsettled, $moved_two, $moved_new ),
    array( array( 0, 'private', 0 ), array( 0, 'private', 0 ), array( 0, 'private', 0 ) ) );

// The old mentor's booking lock held by another request: the call stays, and a later run cancels it.
$GLOBALS['opts']['wpcpm_call_lock_20'] = time();
$moved_busy = array( leave_former_of( array( $GLOBALS['posts'][746] ) ), $GLOBALS['posts'][746]->post_status, count( $GLOBALS['mail'] ) );
unset( $GLOBALS['opts']['wpcpm_call_lock_20'] );
$moved_later = array( leave_former_of( array( $GLOBALS['posts'][746] ) ), $GLOBALS['posts'][746]->post_status, count( $GLOBALS['mail'] ) );
check( 'with the old mentor\'s booking lock held the call stays booked and nobody is written to, and the next run cancels it',
    array( $moved_busy, $moved_later ),
    array( array( 0, 'private', 0 ), array( 1, 'trash', 2 ) ) );

// A student on no session, with one call and a session of the old mentor's on the same run: both go,
// and the answer counts both.
moved_call_fixture( 746, time() + DAY_IN_SECONDS );
session_fixture( 749, time() + 2 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 749, 33, $lee_rec );
check( 'a call and a session of the old mentor\'s on one run are both taken, and the answer counts both',
    array( leave_former_of( array( $GLOBALS['posts'][746], $GLOBALS['posts'][749] ) ), $GLOBALS['posts'][746]->post_status, WPCPM_Group_Sessions::has_joined( 749, 33 ) ),
    array( 2, 'trash', false ) );

// The trash refused (a `pre_trash_post` filter, a failed write): the call is still live, so nobody is
// told it is canceled, and the next run tries again.
moved_call_fixture( 746, time() + DAY_IN_SECONDS );
$GLOBALS['refuse_trash'] = true;
$moved_refused_left      = leave_former_of( array( $GLOBALS['posts'][746] ) );
$moved_refused           = array( $moved_refused_left, count( $GLOBALS['mail'] ), WPCPM_Mentor_Calls::cancel_moved( 746 ), count( $GLOBALS['mail'] ), $GLOBALS['posts'][746]->post_status, get_post_meta( 746, WPCPM_Mentor_Calls::META_CANCELLED_BY, true ), get_option( 'wpcpm_call_lock_20', false ) );
unset( $GLOBALS['refuse_trash'] );
check( 'a call the trash refuses is answered gone, mails nobody, is not counted, and stays live and unmarked with the lock released',
    $moved_refused,
    array( 0, 0, 'gone', 0, 'private', '', false ) );

// The trash switched off (`EMPTY_TRASH_DAYS` 0): core deletes the call instead of trashing it. The
// call is gone, so it was canceled: both people are told, with the details read before it went, and
// the answer counts it.
moved_call_fixture( 746, time() + DAY_IN_SECONDS );
$GLOBALS['mail']          = array();
$GLOBALS['mail_ids']      = array();
$GLOBALS['trash_deletes'] = true;
$moved_deleted            = array( WPCPM_Mentor_Calls::cancel_moved( 746 ), isset( $GLOBALS['posts'][746] ), moved_mail(), get_option( 'wpcpm_call_lock_20', false ) );
unset( $GLOBALS['trash_deletes'] );
check( 'where the trash is switched off and the call is deleted outright, it counts as canceled: both people are told and the lock is released',
    $moved_deleted,
    array( '', false, $moved_want, false ) );
$GLOBALS['mail']     = array();
$GLOBALS['mail_ids'] = array();

// `cancel_moved()` is for one-to-one calls only.
session_fixture( 749, time() + 2 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 749, 33, $lee_rec );
$GLOBALS['mail'] = array();
check( 'cancel_moved() on a group session answers gone and changes nothing',
    array( WPCPM_Mentor_Calls::cancel_moved( 749 ), $GLOBALS['posts'][749]->post_status, WPCPM_Group_Sessions::has_joined( 749, 33 ), count( $GLOBALS['mail'] ), WPCPM_Mentor_Calls::cancel_moved( 4242 ) ),
    array( 'gone', 'private', true, 0, 'gone' ) );

foreach ( array( 746, 747, 748, 749 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}

foreach ( range( 740, 745 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['query_result'] = array();
$GLOBALS['mail']         = array();

echo "\n=== A moved session is reminded again (SESSIONS-10) ===\n";

// The deep check of 1.109.1, SESSIONS-10: the sweep marks a session it reminded and never looks at
// it again, and a move left the mark, so a session pushed a week on after its reminder went out was
// never reminded before the new time. A change of the topic alone moves nothing and keeps the mark.
$GLOBALS['uid']          = 20;
$GLOBALS['caps']         = false;
$GLOBALS['query_result'] = array();
$reminded_at             = strtotime( weeks_on( 8 ) . ' 16:00:00 UTC' );

session_fixture( 750, $reminded_at );
WPCPM_Mentor_Calls::add_attendee( 750, 30, $student_rec );
$GLOBALS['pmeta'][750][ WPCPM_Mentor_Calls::META_REMINDED ] = time() - HOUR_IN_SECONDS;

$_POST = array( 'session' => 750, 'date' => weeks_on( 8 ), 'time' => '16:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'A new topic' );
run( 'handle_edit (the topic alone)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
$topic_only = array( flashed( 20, 'call' ), '' !== get_post_meta( 750, WPCPM_Mentor_Calls::META_REMINDED, true ) );

$_POST = array( 'session' => 750, 'date' => weeks_on( 9 ), 'time' => '16:00', 'minutes' => 60, 'capacity' => 6, 'topic' => 'A new topic' );
run( 'handle_edit (a week on)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
check( 'a change of the topic keeps the reminder mark, and a move clears it, so the sweep reminds the session again before its new time',
    array( $topic_only, flashed( 20, 'call' ), get_post_meta( 750, WPCPM_Mentor_Calls::META_REMINDED, true ) ),
    array( array( 'session-updated', true ), 'session-updated', '' ) );

// And a session moved out of the window while the sweep is sending: the list was read when it was
// twenty hours away, and by the time the loop reaches it the mentor has moved it nine days on. Reminded
// then and marked, it lost the reminder before its new time (the fix round of SESSIONS-10).
session_fixture( 751, time() + 9 * DAY_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 751, 30, $student_rec );
$GLOBALS['booked_at'][751] = time() - 3 * DAY_IN_SECONDS;
$GLOBALS['query_result']   = array( $GLOBALS['posts'][751] );
$GLOBALS['mail']           = array();
WPCPM_Mentor_Calls::send_reminders();
check( 'the sweep passes over a session moved out of its window after it read its list: nobody is reminded early, and it is left unmarked for the reminder before its new time',
    array( array_column( $GLOBALS['mail'], 'to' ), get_post_meta( 751, WPCPM_Mentor_Calls::META_REMINDED, true ) ),
    array( array(), '' ) );
$GLOBALS['query_result'] = array();

unset( $GLOBALS['posts'][750], $GLOBALS['pmeta'][750], $GLOBALS['pmeta_rows'][750], $GLOBALS['posts'][751], $GLOBALS['pmeta'][751], $GLOBALS['pmeta_rows'][751] );
$GLOBALS['mail'] = array();

echo "\n=== A manager's move is told to the mentor (SESSIONS-11) ===\n";

// The deep check of 1.109.1, SESSIONS-11: the move notice went to the students alone, on the premise
// that the mentor is the one who moved it, so a session a program manager moved for a mentor kept its
// old time in the mentor's calendar. The mentor moving it themselves is still told nothing.
$GLOBALS['query_result'] = array();
$moved_at                = strtotime( weeks_on( 10 ) . ' 16:00:00 UTC' );

session_fixture( 760, $moved_at );
WPCPM_Mentor_Calls::add_attendee( 760, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 760, 32, 'recSTUDENT3200000' );

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST           = array( 'session' => 760, 'date' => weeks_on( 10 ), 'time' => '17:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
run( 'handle_edit (a program manager moves a mentor\'s session)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
flashed( 1, 'call' );
$manager_move = array();

foreach ( $GLOBALS['mail'] as $index => $sent ) {
	$manager_move[ $sent['to'] ] = file_of( $index );
}

$revision_760 = (int) get_post_meta( 760, WPCPM_Group_Sessions::META_REVISION, true );

$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$_POST           = array( 'session' => 760, 'date' => weeks_on( 10 ), 'time' => '18:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
run( 'handle_edit (the mentor moves it again)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
flashed( 20, 'call' );

check( 'a program manager\'s move is sent to the mentor as well as the students, with the invitation that moves it in the mentor\'s calendar; the mentor\'s own move is sent to the students alone',
    array(
        array_keys( $manager_move ),
        false !== strpos( $manager_move['mentor@example.test'] ?? '', 'METHOD:REQUEST' ),
        false !== strpos( $manager_move['mentor@example.test'] ?? '', 'SEQUENCE:' . $revision_760 . "\r\n" ),
        false !== strpos( $manager_move['mentor@example.test'] ?? '', 'DTSTART:' . gmdate( 'Ymd\THis\Z', $moved_at + HOUR_IN_SECONDS ) ),
        array_column( $GLOBALS['mail'], 'to' ),
    ),
    array( array( 'student@example.test', 'kim@example.test', 'mentor@example.test' ), true, true, true, array( 'student@example.test', 'kim@example.test' ) ) );

unset( $GLOBALS['posts'][760], $GLOBALS['pmeta'][760], $GLOBALS['pmeta_rows'][760] );
$GLOBALS['mail'] = array();

echo "\n=== A session in its own words, and a manager's Leave for a student (SESSIONS-12, HOTFIX-1) ===\n";

// The deep check of 1.109.1, SESSIONS-12: a session passed through the one-to-one call list, so the
// mentor's diary listed each as "Unnamed student" and the student's booked column drew it with the
// call's Cancel. HOTFIX-1: a manager reading a student's page got that Cancel, worded for one
// student's call, which canceled the session for everybody, and no Leave for the student.
$GLOBALS['query_result'] = array();
$worded_at               = strtotime( weeks_on( 11 ) . ' 16:00:00 UTC' );
$_GET                    = array();

session_fixture( 770, $worded_at );
WPCPM_Mentor_Calls::add_attendee( 770, 30, $student_rec );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][770] );

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
ob_start();
WPCPM_Call_Calendar::render_student( $GLOBALS['users'][30], true );
$managed_page = ob_get_clean();
$booked_col   = (string) strstr( $managed_page, 'wpcpm-calls__col--pick', true );
// What the Student Report Card hands the section to say first, the quiet notice (Release B, the trial's
// F1): printed inside the section under its heading, so it has the section's inset and the module's
// arrows, which sit on the heading's line, are not over it.
ob_start();
WPCPM_Call_Calendar::render_student( $GLOBALS['users'][30], true, '<div class="wpcpm-quiet__notice">LEAD</div>' );
$with_lead = (string) ob_get_clean();
check( 'calls_section_prints_lead_under_heading: the lead is inside the calls section, right under its heading and before the columns',
	array( substr_count( $with_lead, 'LEAD' ), 1 === preg_match( '#^<section class="wpcpm-student__section wpcpm-calls" id="wpcpm-calls"><h3 class="wpcpm-student__heading">My mentor call</h3><div class="wpcpm-quiet__notice">LEAD</div>#', $with_lead ), strpos( $with_lead, 'LEAD' ) < strpos( $with_lead, 'wpcpm-calls__cols' ) ),
	array( 1, true, true ) );
$sessions_col = (string) strstr( $managed_page, 'wpcpm-sessions--student' );

check( 'on a student\'s page a manager sees no session in the booked column, and Leave for the student in the sessions list',
    array(
        substr_count( $booked_col, 'name="call" value="770"' ),
        substr_count( $sessions_col, 'name="action" value="' . WPCPM_Group_Sessions::ACTION_LEAVE . '"' ),
        substr_count( $sessions_col, '<input type="hidden" name="student" value="30" />' ),
        substr_count( $sessions_col, 'Take them off the session' ),
    ),
    array( 0, 1, 1, 1 ) );

$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
ob_start();
WPCPM_Call_Calendar::render_mentor_calls( $GLOBALS['users'][20] );
$mentor_page = ob_get_clean();
$diary       = (string) strstr( $mentor_page, 'wpcpm-calls__col--planner', true );

check( 'the mentor\'s Calls view names a session a group session with its places, never "Unnamed student", and its Cancel asks about the session',
    array(
        substr_count( $diary, 'Unnamed student' ),
        substr_count( $diary, '<p class="wpcpm-agenda__title">Group session</p>' ),
        substr_count( $diary, '1 of 6 places taken' ),
        substr_count( $diary, 'data-wpcpm-confirm="' . esc_attr( 'Cancel this session for everybody on it?' ) . '"' ),
        substr_count( $diary, 'Cancel this call? The slot goes back on the calendar.' ),
    ),
    array( 0, 1, 1, 1, 0 ) );
check( 'the whole mentor calendar is gone, and with it the two sentences that named the editor beside the diary',
    array(
        method_exists( 'WPCPM_Call_Calendar', 'render_mentor' ),
        substr_count( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-call-calendar.php' ), 'beside this' ),
    ),
    array( false, 0 ) );

// Who gets an email when an Administrator takes a student off a session that another student stays on.
session_fixture( 769, $worded_at + WEEK_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 769, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 769, 32, 'recSTUDENT3200000' );
$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$off_said        = array( WPCPM_Mentor_Calls::leave_line( $GLOBALS['posts'][769], false ) );
$_POST           = array( 'session' => 769, 'student' => 30 );
run( 'handle_leave (an Administrator takes one of two students off)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );
$off_mailed = array_column( $GLOBALS['mail'], 'to' );
flashed( 1, 'call' );
$GLOBALS['call_mail_off'] = true;
$off_said[]               = WPCPM_Mentor_Calls::leave_line( $GLOBALS['posts'][769], false );
unset( $GLOBALS['call_mail_off'], $GLOBALS['posts'][769], $GLOBALS['pmeta'][769], $GLOBALS['pmeta_rows'][769] );
check( 'above Take them off the session the Administrator reads that only the student gets an email, and neither the mentor nor the other student does; where the site sends no email about calls, that nobody does',
    array( $off_said, $off_mailed ),
    array( array( 'Only the student gets an email when you take them off.', 'Nobody gets an email when you take them off.' ), array( 'student@example.test' ) ) );
$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$_POST           = array();

// The reminder of a session says so, and the mentor's copy replies to nobody in particular rather
// than to whoever joined first.
session_fixture( 771, time() + 20 * HOUR_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 771, 30, $student_rec );
$GLOBALS['posts'][771]->post_content = 'Release cycle';
$GLOBALS['booked_at'][771]           = time() - 3 * DAY_IN_SECONDS;
$GLOBALS['query_result']             = array( $GLOBALS['posts'][771] );
$GLOBALS['mail']                     = array();
WPCPM_Mentor_Calls::send_reminders();
$reminders = array();

foreach ( $GLOBALS['mail'] as $sent ) {
	$reminders[ $sent['to'] ] = $sent;
}

check( 'a session\'s reminder calls it a group session in the subject and the first line, labels the topic as the session\'s, and the mentor\'s copy has no student to reply to',
    array(
        $reminders['mentor@example.test']['subj'] ?? '',
        $reminders['student@example.test']['subj'] ?? '',
        0 === strpos( $reminders['student@example.test']['body'] ?? '', 'Your group session with Mia Mentor is ' ),
        false !== strpos( $reminders['student@example.test']['body'] ?? '', "What the session is about:\nRelease cycle" ),
        $reminders['mentor@example.test']['headers'] ?? null,
    ),
    array( '[Test Site] Reminder: your group session with 1 student', '[Test Site] Reminder: your group session with Mia Mentor', true, true, array() ) );

foreach ( array( 770, 771 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['query_result'] = array();
$GLOBALS['mail']         = array();

echo "\n=== The right is asked about before the nonce (SESSIONS-14, SURFACES-4) ===\n";

// The deep check of 1.109.1, SESSIONS-14 and SURFACES-4: the session handlers checked the nonce
// first, so somebody without the right, or a student whose login had lapsed while the page sat
// open, met WordPress's "The link you followed has expired" rather than the handler's own answer.
// Each press here fails its nonce as well, and must be answered about the right first.
session_fixture( 780, strtotime( weeks_on( 12 ) . ' 16:00:00 UTC' ) );
WPCPM_Mentor_Calls::add_attendee( 780, 30, $student_rec );
$GLOBALS['query_result'] = array( $GLOBALS['posts'][780] );
$GLOBALS['nonce_fails']  = true;
$GLOBALS['caps']         = false;
$answers                 = array();

$GLOBALS['uid'] = 30;
foreach ( array(
	'handle_create' => array( 'WPCPM_Group_Sessions', array( 'mentor' => 20, 'date' => weeks_on( 12 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 ) ),
	'handle_edit'   => array( 'WPCPM_Group_Sessions', array( 'session' => 780, 'date' => weeks_on( 12 ), 'time' => '17:00', 'minutes' => 60, 'capacity' => 6 ) ),
	'handle_note'   => array( 'WPCPM_Group_Sessions', array( 'session' => 780, 'note' => 'Mine now.' ) ),
	'handle_cancel' => array( 'WPCPM_Mentor_Calls', array( 'call' => 780 ) ),
) as $handler => $press ) {
	$_POST = $press[1];
	run( $handler . ' (a student, and the nonce fails too)', array( $press[0], $handler ) );
	$answers[ $handler ] = $GLOBALS['died_with'];
}

$GLOBALS['uid'] = 0;
foreach ( array(
	'handle_join'        => array( 'session' => 780 ),
	'handle_join_series' => array( 'series' => 780 ),
	'handle_leave'       => array( 'session' => 780 ),
) as $handler => $press ) {
	$_POST = $press;
	run( $handler . ' (logged out, and the nonce fails too)', array( 'WPCPM_Group_Sessions', $handler ) );
	$answers[ $handler ] = $GLOBALS['died_with'];
}

// And the nonce is still checked for somebody who has the right.
$GLOBALS['uid'] = 20;
$_POST          = array( 'mentor' => 20, 'date' => weeks_on( 12 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6 );
run( 'handle_create (the mentor, and the nonce fails)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$answers['the mentor'] = $GLOBALS['died_with'];

$GLOBALS['nonce_fails'] = false;

check( 'every session handler answers the question of who may press it before it checks the nonce, and still checks the nonce for somebody who may',
    $answers,
    array(
        'handle_create'      => 'You cannot create a session for that mentor.',
        'handle_edit'        => 'You cannot change that session.',
        'handle_note'        => 'You cannot add notes for that session.',
        'handle_cancel'      => 'You cannot cancel that call.',
        'handle_join'        => 'Log in to join a session.',
        'handle_join_series' => 'Log in to join a session.',
        'handle_leave'       => 'Log in to leave a session.',
        'the mentor'         => 'The link you followed has expired.',
    ) );

unset( $GLOBALS['posts'][780], $GLOBALS['pmeta'][780], $GLOBALS['pmeta_rows'][780] );
$GLOBALS['query_result'] = array();
$GLOBALS['mail']         = array();
$GLOBALS['uid']          = 20;

echo "\n=== Book and the timezone save are hooked for a lapsed login too (1.116.1) ===\n";

// Source-level: `add_action()` is a no-op in this harness, so registering for a hook cannot be
// observed by calling init() and pressing a button - only by reading what init() itself wires.
// Without the nopriv arm, admin-post.php dies with its own blank wp_die( '', 400 ) before any of
// this class runs, for a request whose login lapsed while the page sat open.
$calls_hooks = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php' );
$calls_hooks = substr( $calls_hooks, strpos( $calls_hooks, 'public static function init()' ) );
$calls_hooks = substr( $calls_hooks, 0, strpos( $calls_hooks, "\n\t}\n" ) );

foreach ( array( 'ACTION_BOOK', 'ACTION_ZONE' ) as $wpcpm_action ) {
	check( "$wpcpm_action is also hooked to admin_post_nopriv_, or a lapsed login meets core's blank page instead of the sentence",
	    false !== strpos( $calls_hooks, "admin_post_nopriv_' . self::" . $wpcpm_action ), true );
}

check( 'and Cancel stays members-only: no nopriv arm for the one action with no login sentence',
    substr_count( $calls_hooks, 'admin_post_nopriv_' ), 2 );

// Dynamic, in the idiom the SESSIONS-14 block above uses: the nonce is made to fail too, so a
// press that reached the sentence anyway did so by asking about the login first, not because the
// nonce happened to pass (1.116.1, mirroring SURFACES-4 - Book and the timezone save used to
// check the nonce first, so this failed against that order before the checks were reordered).
$GLOBALS['nonce_fails'] = true;
$GLOBALS['uid']         = 0;
$call_answers           = array();

foreach ( array(
	'handle_book'     => array(),
	'handle_timezone' => array(),
) as $handler => $press ) {
	$_POST = $press;
	run( $handler . ' (logged out, and the nonce fails too)', array( 'WPCPM_Mentor_Calls', $handler ) );
	$call_answers[ $handler ] = $GLOBALS['died_with'];
}

$GLOBALS['nonce_fails'] = false;
$_POST                  = array();
$GLOBALS['uid']         = 20;

check( 'Book and the timezone save answer the question of who is logged in before they check the nonce',
    $call_answers,
    array(
        'handle_book'     => 'Log in to book a call.',
        'handle_timezone' => 'Log in first.',
    ) );

echo "\n=== The room is read under the lock, and two students' files name each alone (SESSIONS-13) ===\n";

// The deep check of 1.109.1, SESSIONS-13: the suites proved the lock is taken, not that the room is
// read under it (reading Join all's plan before the lock passed every suite), and no suite sent a
// move or a leave of a session with two students on it.
$GLOBALS['uid']          = 30;
$GLOBALS['caps']         = false;
$GLOBALS['query_result'] = array();
$roomy_at                = strtotime( weeks_on( 13 ) . ' 16:00:00 UTC' );

// Two places and one taken; the last is taken as this join takes the lock.
session_fixture( 790, $roomy_at, 2 );
WPCPM_Mentor_Calls::add_attendee( 790, 51, 'recSTUDENT51000000' );
$GLOBALS['on_lock_read'] = function () {
	WPCPM_Mentor_Calls::add_attendee( 790, 52, 'recSTUDENT52000000' );
};
$_POST = array( 'session' => 790 );
run( 'handle_join (the last place goes as it takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_join' ) );
check( 'a join reads the room under the lock: the place taken as it took the lock is seen, and nobody is put over the places',
    array( flashed( 30, 'call' ), WPCPM_Mentor_Calls::attendees( 790 ), count( $GLOBALS['mail'] ) ),
    array( 'session-full', array( 51, 52 ), 0 ) );

// Join all: the second session of two fills up as the press takes the lock.
foreach ( array( 791, 792 ) as $week => $member ) {
	session_fixture( $member, $roomy_at + ( 1 + $week ) * WEEK_IN_SECONDS, 2 );
	$GLOBALS['pmeta'][ $member ][ WPCPM_Group_Sessions::META_SERIES ] = 791;
}
$GLOBALS['query_result'] = array( $GLOBALS['posts'][791], $GLOBALS['posts'][792] );
$GLOBALS['on_lock_read'] = function () {
	WPCPM_Mentor_Calls::add_attendee( 792, 51, 'recSTUDENT51000000' );
	WPCPM_Mentor_Calls::add_attendee( 792, 52, 'recSTUDENT52000000' );
};
$_POST = array( 'series' => 791 );
run( 'handle_join_series (a session fills as it takes the lock)', array( 'WPCPM_Group_Sessions', 'handle_join_series' ) );
check( 'Join all reads each session\'s room under the lock: the one that filled as it took the lock is skipped and counted full, the other taken',
    array( flashed( 30, 'call' ), WPCPM_Group_Sessions::has_joined( 791, 30 ), WPCPM_Mentor_Calls::attendees( 792 ) ),
    array( array( 'series-joined-some', 1, 2, 1 ), true, array( 51, 52 ) ) );
$GLOBALS['query_result'] = array();

// Two students on one session: the mentor moves it, then Kim leaves. Each student's file names that
// student and the mentor, and nobody else on the session.
session_fixture( 793, $roomy_at + 3 * WEEK_IN_SECONDS );
WPCPM_Mentor_Calls::add_attendee( 793, 30, $student_rec );
WPCPM_Mentor_Calls::add_attendee( 793, 32, 'recSTUDENT3200000' );
$GLOBALS['uid'] = 20;
$_POST          = array( 'session' => 793, 'date' => wp_date( 'Y-m-d', $roomy_at + 3 * WEEK_IN_SECONDS ), 'time' => '17:00', 'minutes' => 60, 'capacity' => 6, 'topic' => '' );
run( 'handle_edit (a session with two students on it)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );
flashed( 20, 'call' );
$moved_files = array();

foreach ( $GLOBALS['mail'] as $index => $sent ) {
	$moved_files[ $sent['to'] ] = as_sent( file_of( $index ) );
}

$GLOBALS['uid'] = 32;
$_POST          = array( 'session' => 793 );
$leave_said     = WPCPM_Mentor_Calls::leave_line( $GLOBALS['posts'][793] );
run( 'handle_leave (the second of two students)', array( 'WPCPM_Group_Sessions', 'handle_leave' ) );
check( 'above Leave the session the student reads that they alone get an email, and neither the mentor nor the other student does',
    array( $leave_said, array_column( $GLOBALS['mail'], 'to' ) ),
    array( 'Only you get an email when you leave.', array( 'kim@example.test' ) ) );
$GLOBALS['call_mail_off'] = true;
check( 'where the site sends no email about calls, neither line promises one',
    array( WPCPM_Mentor_Calls::leave_line( $GLOBALS['posts'][793] ), WPCPM_Mentor_Calls::cancel_line( $GLOBALS['posts'][793], WPCPM_Mentor_Calls::details( $GLOBALS['posts'][793] ) ) ),
    array( 'Nobody gets an email when you leave.', 'Nobody gets an email when you cancel.' ) );
unset( $GLOBALS['call_mail_off'] );
flashed( 32, 'call' );
$left_file = as_sent( file_of( 0 ) );

/**
 * The people a calendar file names, as the addresses on its organizer and attendee lines.
 *
 * @param string $ics The file, unfolded.
 * @return string[]
 */
function named_in( $ics ) {
	preg_match_all( '/^(?:ORGANIZER|ATTENDEE)[^\r\n]*:mailto:(\S+)\r$/m', (string) $ics, $found );

	return $found[1];
}

check( 'a move sends each of two students a file naming them and the mentor only, and the one who leaves is sent a file naming them and the mentor only',
    array(
        array_keys( $moved_files ),
        named_in( $moved_files['student@example.test'] ?? '' ),
        named_in( $moved_files['kim@example.test'] ?? '' ),
        array_column( $GLOBALS['mail'], 'to' ),
        named_in( $left_file ),
    ),
    array(
        array( 'student@example.test', 'kim@example.test' ),
        array( 'mentor@example.test', 'mentor@example.test', 'student@example.test' ),
        array( 'mentor@example.test', 'mentor@example.test', 'kim@example.test' ),
        array( 'kim@example.test' ),
        array( 'mentor@example.test', 'mentor@example.test', 'kim@example.test' ),
    ) );

foreach ( range( 790, 793 ) as $fixture ) {
	unset( $GLOBALS['posts'][ $fixture ], $GLOBALS['pmeta'][ $fixture ], $GLOBALS['pmeta_rows'][ $fixture ] );
}
$GLOBALS['mail'] = array();
$GLOBALS['uid']  = 20;

echo "\n=== WPCPM_Mentor_Notes ===\n";
$GLOBALS['uid'] = 20; $GLOBALS['caps'] = false;
$_POST = array( 'student' => $student_rec, 'mentor' => 20, 'note' => 'Spoke about the project.', 'student_name' => 'Sam Student' );
run( 'handle_add (mentor adds a note)', array( 'WPCPM_Mentor_Notes', 'handle_add' ) );

$_POST = array( 'student' => $student_rec, 'mentor' => 20, 'note' => '   ' );
run( 'handle_add (empty note)', array( 'WPCPM_Mentor_Notes', 'handle_add' ) );

$_POST = array( 'note_id' => 4242 );
run( 'handle_delete (note that does not exist)', array( 'WPCPM_Mentor_Notes', 'handle_delete' ) );

echo "\n=== WPCPM_Institutions ===\n";

$institutions = new WPCPM_Institutions();

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST           = array();

run( 'handle_sync (manager)', array( $institutions, 'handle_sync' ) );
run( 'handle_cancel (manager)', array( $institutions, 'handle_cancel' ) );
run( 'handle_probe (manager)', array( $institutions, 'handle_probe' ) );

// Capability before nonce: somebody without it meets wp_die(), not a nonce screen.
$GLOBALS['caps'] = false;

run( 'handle_sync (no capability)', array( $institutions, 'handle_sync' ) );
run( 'handle_cancel (no capability)', array( $institutions, 'handle_cancel' ) );
run( 'handle_probe (no capability)', array( $institutions, 'handle_probe' ) );

$GLOBALS['caps'] = true;

echo "\n=== WPCPM_Sponsors ===\n";

$sponsors = new WPCPM_Sponsors();

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
// Each press posts the tab its form on the screen names, as the screen's forms do, so where it lands
// is read too: back on that tab, whatever the outcome. Create account comes back to the Accounts
// tab's list, which is where it is pressed, from a row's link or a form that posts the sponsor.
$_POST = array( 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_tab' => 'accounts' );

run( 'handle_provision (manager, sponsor not yet indexed)', array( $sponsors, 'handle_provision' ) );
check( 'handle_provision, posted, comes back to the Accounts tab', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts' );

// A row's Create account is a link: the sponsor arrives in the query string, beside where the list
// stood, and nothing is posted.
$_POST = array();
$_GET  = array( 'action' => 'wpcpm_sponsor_provision', 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_tab' => 'accounts', 'wpcpm_view' => 'no-account' );

run( 'handle_provision (manager, from a row\'s link)', array( $sponsors, 'handle_provision' ) );
check( 'handle_provision, from a row\'s link, comes back to the list as it stood', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts&wpcpm_view=no-account' );

// A row's invitation is a link too, naming the account; the invitations card's button posts its tab.
$_GET = array( 'action' => 'wpcpm_sponsors_invite', 'user' => 999, 'wpcpm_tab' => 'accounts' );

run( 'handle_invite (manager, no such account)', array( $sponsors, 'handle_invite' ) );
check( 'handle_invite comes back to the Accounts tab', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts' );

$_GET  = array();
$_POST = array( 'wpcpm_tab' => 'accounts' );

run( 'handle_bulk_invite (manager, nobody to invite)', array( $sponsors, 'handle_bulk_invite' ) );
check( 'handle_bulk_invite comes back to the Accounts tab', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts' );

// Remove and Attach account are pressed on one sponsor's accounts, and post its record beside the
// Accounts tab: the press comes back to that sponsor's accounts, whatever the outcome. One that
// names the tab and no sponsor comes back to the tab itself.
$_POST = array( 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_op' => 'eat', 'wpcpm_tab' => 'accounts' );

run( 'handle_members (manager, an op that is not one)', array( $sponsors, 'handle_members' ) );
check( 'handle_members comes back to the accounts of the sponsor its form names, on the Accounts tab', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts&wpcpm_sponsor=recSPONSOR0000001' );

$_POST = array( 'wpcpm_op' => 'eat', 'wpcpm_tab' => 'accounts' );

run( 'handle_members (manager, no sponsor named)', array( $sponsors, 'handle_members' ) );
check( 'handle_members naming no sponsor comes back to the Accounts tab itself', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=accounts' );

// 1.111.0: Add with no name, Edit of a sponsor the store does not hold, and Run again with
// nothing held to move: the shortest path to each redirect.
$_POST = array( 'wpcpm_name' => '' );

run( 'handle_add (manager, no name)', array( $sponsors, 'handle_add' ) );

$_POST = array( 'wpcpm_sponsor' => 'recSPONSOR0000001' );

run( 'handle_edit (manager, sponsor not in the store)', array( $sponsors, 'handle_edit' ) );

$_POST = array();

run( 'handle_migrate (manager, nothing held)', array( $sponsors, 'handle_migrate' ) );

// Capability before nonce, and the nonce before anything else, on every handler of the screen.
// Each is found by name, so a handler added later is pressed too and has to be named below with
// the two answers it gives. Each is pressed twice, the nonce failing both times: by a student, who
// holds `read` and not the program's capability, who must meet the capability's sentence and not
// the nonce's; and by a manager, who must meet WordPress's own sentence for a failed nonce, which
// a handler that lost its nonce check, or did its work before it, could not give. The stand-in
// fails a nonce whatever its action, so the handlers whose nonce is keyed to a posted sponsor, an
// offer and a person, or a linked account need none of those fields to meet it.
$sponsor_handlers = array();

foreach ( get_class_methods( $sponsors ) as $method ) {
	if ( 0 === strpos( $method, 'handle_' ) ) {
		$sponsor_handlers[ $method ] = array( $sponsors, $method );
	}
}

ksort( $sponsor_handlers );

$no_right = 'You do not have permission to manage the program.';
$expired  = 'The link you followed has expired.';

// The progress bar's tick is the one handler asked in the background, by the screen's own script,
// and it answers as a background request is answered: the capability's sentence in a JSON error
// with a 403, for the script to show, and a failed nonce with check_ajax_referer()'s -1.
$sponsor_refusals = array(
	// Run anyway (1.123.58), which the Sponsors module inherits with the sync's other handlers and
	// hooks nothing to, as it hooks none of them.
	'handle_accept'      => array( $no_right, $expired ),
	'handle_add'         => array( $no_right, $expired ),
	'handle_bulk_invite' => array( $no_right, $expired ),
	'handle_cancel'      => array( $no_right, $expired ),
	'handle_claim_void'  => array( $no_right, $expired ),
	'handle_edit'        => array( $no_right, $expired ),
	'handle_invite'      => array( $no_right, $expired ),
	'handle_members'     => array( $no_right, $expired ),
	'handle_migrate'     => array( $no_right, $expired ),
	'handle_provision'   => array( $no_right, $expired ),
	'handle_seed'        => array( $no_right, $expired ),
	'handle_sync'        => array( $no_right, $expired ),
	'handle_tick'        => array( array( 'success' => false, 'data' => array( 'message' => $no_right ), 'status' => 403 ), '-1' ),
);

check( 'the screen\'s handlers, each found by name, are the thirteen named here with their refusals', array_keys( $sponsor_handlers ), array_keys( $sponsor_refusals ) );

$GLOBALS['nonce_fails'] = true;
$GLOBALS['grants'][30]  = array( 'read' );

flashed( 1, WPCPM_Sponsors::FLASH );

foreach ( $sponsor_handlers as $method => $handler ) {
	$GLOBALS['uid']       = 30;
	$GLOBALS['caps']      = false;
	$GLOBALS['json_sent'] = null;

	run( $method . ' (a student, and the nonce fails too)', $handler );

	$student_answer       = 'json' === $GLOBALS['died_with'] ? $GLOBALS['json_sent'] : $GLOBALS['died_with'];
	$GLOBALS['uid']       = 1;
	$GLOBALS['caps']      = true;
	$GLOBALS['json_sent'] = null;

	run( $method . ' (manager, a nonce that fails)', $handler );

	$manager_answer = 'json' === $GLOBALS['died_with'] ? $GLOBALS['json_sent'] : $GLOBALS['died_with'];

	check( $method . ' refuses the student on the capability before the nonce, and the manager on the nonce before anything else',
	    array( $student_answer, $manager_answer ),
	    $sponsor_refusals[ $method ] ?? null );
}

check( 'and none of those presses queued a notice for the student or the manager',
    array( flashed( 30, WPCPM_Sponsors::FLASH ), flashed( 1, WPCPM_Sponsors::FLASH ) ),
    array( '', '' ) );

unset( $GLOBALS['grants'][30] );
$GLOBALS['nonce_fails'] = false;
$GLOBALS['caps']        = true;
$GLOBALS['uid']         = 1;

echo "\n=== The Sponsors module's offers, codes, claims and usage (Phase S2) ===\n";

// None of the nine was in this net. They all end at a refusal here, because the sponsors index
// is empty in this fixture: what is being proved is that each one *reaches* its redirect or its
// wp_die() rather than fatally on the way (queued item E).
$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST           = array( 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_offer' => 0, 'wpcpm_title' => 'An offer' );

run( 'handle_save (sponsor not yet indexed)', array( 'WPCPM_Sponsor_Offers', 'handle_save' ) );
run( 'handle_state (sponsor not yet indexed)', array( 'WPCPM_Sponsor_Offers', 'handle_state' ) );
run( 'handle_codes_add (sponsor not yet indexed)', array( 'WPCPM_Sponsor_Offers', 'handle_codes_add' ) );
run( 'handle_codes_void (sponsor not yet indexed)', array( 'WPCPM_Sponsor_Offers', 'handle_codes_void' ) );
run( 'handle_export (sponsor not yet indexed)', array( 'WPCPM_Sponsor_Usage', 'handle_export' ) );

$_POST = array( 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_tab' => 'offers' );

run( 'handle_seed (sponsor not yet indexed)', array( $sponsors, 'handle_seed' ) );
check( 'handle_seed comes back to the Offers and codes tab its form names', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers' );

$_POST = array( 'wpcpm_offer' => 0, 'wpcpm_user' => 30, 'wpcpm_tab' => 'offers' );

run( 'handle_claim_void (no such offer)', array( $sponsors, 'handle_claim_void' ) );
check( 'handle_claim_void comes back to the Offers and codes tab its form names', $GLOBALS['redirected_to'], 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=offers' );

$GLOBALS['uid']  = 30;
$GLOBALS['caps'] = false;
$_POST           = array( 'wpcpm_offer' => 0 );

run( 'handle_claim (student, no such offer)', array( 'WPCPM_Sponsor_Tools', 'handle_claim' ) );
run( 'handle_problem (student, no such offer)', array( 'WPCPM_Sponsor_Tools', 'handle_problem' ) );

$GLOBALS['caps'] = true;

echo "\n=== WPCPM_Sponsor_Event_Planner (1.117.0) ===\n";

// The Events card's three presses, each to its shortest end. This fixture's sponsors index is empty,
// so a manager naming a sponsor is refused by the claim and sent back to the Sponsor Dashboard's
// Events card with the one refusal; with a stale nonce each is stopped on the nonce screen before the
// claim is asked, and flashes nothing. Plan it now, the button the planner replaced, is gone.
$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$sevent_results          = $GLOBALS['query_result'] ?? array();
$GLOBALS['query_result'] = array();
$_POST                   = array( 'wpcpm_sponsor' => 'recSPONSOR0000001', 'wpcpm_sevent_id' => 0 );
$sevent_left             = array();
$sevent_died             = array();

// The presses above left their own refusal pending on the channel; a page load would have taken it.
flashed( 1, 'sponsor_dashboard' );

foreach ( array( 'handle_plan', 'handle_change', 'handle_cancel' ) as $sevent_press ) {
	// A closure, not the array callable: run() takes a callable, and a class that is not there
	// would end the run there instead of failing this press inside run()'s own guard.
	run( $sevent_press . ' (manager, sponsor not yet indexed)', function () use ( $sevent_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Planner', $sevent_press ) ); } );
	$sevent_left[ $sevent_press ] = array( flashed( 1, 'sponsor_dashboard' ), (string) strstr( $GLOBALS['redirected_to'], '#' ) );
}

$GLOBALS['nonce_fails'] = true;

foreach ( array( 'handle_plan', 'handle_change', 'handle_cancel' ) as $sevent_press ) {
	run( $sevent_press . ' (a stale nonce)', function () use ( $sevent_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Planner', $sevent_press ) ); } );
	$sevent_died[ $sevent_press ] = array( $GLOBALS['died_with'], flashed( 1, 'sponsor_dashboard' ) );
}

$GLOBALS['nonce_fails']  = false;
$GLOBALS['query_result'] = $sevent_results;
$sevent_refused          = array( array( 'status' => 'refused', 'card' => 'events', 'detail' => '' ), '#wpcpm-sponsor-events' );
$sevent_stale            = array( 'The link you followed has expired.', '' );

check( 'each press is refused by the claim and lands on the Events card with the one refusal', $sevent_left, array( 'handle_plan' => $sevent_refused, 'handle_change' => $sevent_refused, 'handle_cancel' => $sevent_refused ) );
check( 'with a stale nonce each dies on the nonce screen first, and flashes nothing', $sevent_died, array( 'handle_plan' => $sevent_stale, 'handle_change' => $sevent_stale, 'handle_cancel' => $sevent_stale ) );
check( 'Plan it now, the button the planner replaced, is gone: no handler and no action', array( method_exists( 'WPCPM_Sponsor_Tier_Card', 'handle_plan' ), defined( 'WPCPM_Sponsor_Tier_Card::ACTION_PLAN' ) ), array( false, false ) );

echo "\n=== WPCPM_Sponsor_Event_Queue (1.117.0) ===\n";

// The Events card's three decisions on the Administrator Dashboard, each to its shortest end.
// With Sponsor tiers off, as this fixture's settings leave it, a manager's press goes back with the
// switch's own sentence; switched on, an ID the site holds no event under is said as gone. With a
// stale nonce each is stopped on the nonce screen before the capability is asked, and flashes nothing;
// with the nonce and without the capability each meets the program's refusal. Each outcome is one the
// Administrator Dashboard has words for, on its channel.
$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$queue_results           = $GLOBALS['query_result'] ?? array();
$GLOBALS['query_result'] = array();
$queue_settings          = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? null;
$_POST                   = array( 'wpcpm_sevent_id' => 0, 'wpcpm_sevent_note' => 'A note.', 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'sponsor-events' );
$queue_presses           = array( 'handle_approve', 'handle_return', 'handle_cancel' );
$queue_left              = array();

// Whatever the presses above left pending on the channel; a page load would have taken it.
flashed( 1, WPCPM_Institutions::FLASH );

foreach ( $queue_presses as $queue_press ) {
	// A closure, not the array callable: run() takes a callable, and a class that is not there would
	// end the run there instead of failing this press inside run()'s own guard.
	run( $queue_press . ' (manager, Sponsor tiers off)', function () use ( $queue_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $queue_press ) ); } );
	$queue_left['off'][ $queue_press ] = array( flashed( 1, WPCPM_Institutions::FLASH ), $GLOBALS['redirected_to'] );
}

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge( is_array( $queue_settings ) ? $queue_settings : array(), array( 'sponsor_tiers_live' => true ) );

foreach ( $queue_presses as $queue_press ) {
	run( $queue_press . ' (manager, no such event)', function () use ( $queue_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $queue_press ) ); } );
	$queue_left['gone'][ $queue_press ] = array( flashed( 1, WPCPM_Institutions::FLASH ), $GLOBALS['redirected_to'] );
}

$GLOBALS['caps']        = false;
$GLOBALS['nonce_fails'] = true;

foreach ( $queue_presses as $queue_press ) {
	run( $queue_press . ' (no capability, a stale nonce)', function () use ( $queue_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $queue_press ) ); } );
	$queue_left['stale'][ $queue_press ] = array( $GLOBALS['died_with'], flashed( 1, WPCPM_Institutions::FLASH ) );
}

$GLOBALS['nonce_fails'] = false;

foreach ( $queue_presses as $queue_press ) {
	run( $queue_press . ' (no capability)', function () use ( $queue_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $queue_press ) ); } );
	$queue_left['refused'][ $queue_press ] = array( $GLOBALS['died_with'], flashed( 1, WPCPM_Institutions::FLASH ) );
}

$GLOBALS['caps'] = true;

if ( null === $queue_settings ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $queue_settings;
}

$GLOBALS['query_result'] = $queue_results;
$_POST                   = array();
$queue_words             = class_exists( 'WPCPM_Sponsor_Event_Queue' ) ? WPCPM_Sponsor_Event_Queue::messages() : array();

check( 'with Sponsor tiers off each decision goes back with the switch\'s sentence, and switched on an ID that is no event is said as gone, each in words the Administrator Dashboard has', array( $queue_left['off'] ?? null, $queue_left['gone'] ?? null, isset( $queue_words['sevent-off'], $queue_words['sevent-gone'] ) ), array(
	array( 'handle_approve' => array( 'sevent-off', 'https://example.test/' ), 'handle_return' => array( 'sevent-off', 'https://example.test/' ), 'handle_cancel' => array( 'sevent-off', 'https://example.test/' ) ),
	array( 'handle_approve' => array( 'sevent-gone', 'https://example.test/' ), 'handle_return' => array( 'sevent-gone', 'https://example.test/' ), 'handle_cancel' => array( 'sevent-gone', 'https://example.test/' ) ),
	true,
) );
check( 'a stale nonce stops each on the nonce screen before the capability is asked, and flashes nothing', $queue_left['stale'] ?? null, array( 'handle_approve' => array( 'The link you followed has expired.', '' ), 'handle_return' => array( 'The link you followed has expired.', '' ), 'handle_cancel' => array( 'The link you followed has expired.', '' ) ) );
check( 'with the nonce and without the capability each meets the program\'s refusal, and flashes nothing', $queue_left['refused'] ?? null, array( 'handle_approve' => array( 'You do not have permission to manage the program.', '' ), 'handle_return' => array( 'You do not have permission to manage the program.', '' ), 'handle_cancel' => array( 'You do not have permission to manage the program.', '' ) ) );

// The program's own three presses on the same card, the plan, the change and the cancel of an event
// of its own, each to its shortest end: with Sponsor tiers off each goes back with the switch's
// sentence; switched on, a plan with nothing typed is refused on its fields, and a change or a cancel
// naming no event is said as gone. With a stale nonce each is stopped on the nonce screen before the
// capability is asked, and flashes nothing; with the nonce and without the capability each meets the
// program's refusal. Each outcome is one the Administrator Dashboard has words for, on its channel.
$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$program_results         = $GLOBALS['query_result'] ?? array();
$GLOBALS['query_result'] = array();
$program_settings        = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? null;
$_POST                   = array( 'wpcpm_sevent_id' => 0, 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'sponsor-events' );
$program_presses         = array( 'handle_program_plan', 'handle_program_change', 'handle_program_cancel' );
$program_left            = array();

flashed( 1, WPCPM_Institutions::FLASH );

foreach ( $program_presses as $program_press ) {
	run( $program_press . ' (manager, Sponsor tiers off)', function () use ( $program_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $program_press ) ); } );
	$program_left['off'][ $program_press ] = array( flashed( 1, WPCPM_Institutions::FLASH ), $GLOBALS['redirected_to'] );
}

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge( is_array( $program_settings ) ? $program_settings : array(), array( 'sponsor_tiers_live' => true ) );

foreach ( $program_presses as $program_press ) {
	run( $program_press . ' (manager, nothing typed, no such event)', function () use ( $program_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $program_press ) ); } );
	$program_left['on'][ $program_press ] = array( flashed( 1, WPCPM_Institutions::FLASH ), $GLOBALS['redirected_to'] );
}

$GLOBALS['caps']        = false;
$GLOBALS['nonce_fails'] = true;

foreach ( $program_presses as $program_press ) {
	run( $program_press . ' (no capability, a stale nonce)', function () use ( $program_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $program_press ) ); } );
	$program_left['stale'][ $program_press ] = array( $GLOBALS['died_with'], flashed( 1, WPCPM_Institutions::FLASH ) );
}

$GLOBALS['nonce_fails'] = false;

foreach ( $program_presses as $program_press ) {
	run( $program_press . ' (no capability)', function () use ( $program_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_Queue', $program_press ) ); } );
	$program_left['refused'][ $program_press ] = array( $GLOBALS['died_with'], flashed( 1, WPCPM_Institutions::FLASH ) );
}

$GLOBALS['caps'] = true;

if ( null === $program_settings ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $program_settings;
}

$GLOBALS['query_result'] = $program_results;
$_POST                   = array();
$program_words           = class_exists( 'WPCPM_Sponsor_Event_Queue' ) ? WPCPM_Sponsor_Event_Queue::messages() : array();

check( 'the program\'s own presses: with Sponsor tiers off each goes back with the switch\'s sentence; switched on, a plan with nothing typed is refused on its fields and a change or a cancel naming no event is said as gone, each in words the Administrator Dashboard has', array( $program_left['off'] ?? null, $program_left['on'] ?? null, isset( $program_words['sevent-off'], $program_words['sevent-program-fields'], $program_words['sevent-gone'] ) ), array(
	array( 'handle_program_plan' => array( 'sevent-off', 'https://example.test/' ), 'handle_program_change' => array( 'sevent-off', 'https://example.test/' ), 'handle_program_cancel' => array( 'sevent-off', 'https://example.test/' ) ),
	array( 'handle_program_plan' => array( 'sevent-program-fields', 'https://example.test/' ), 'handle_program_change' => array( 'sevent-gone', 'https://example.test/' ), 'handle_program_cancel' => array( 'sevent-gone', 'https://example.test/' ) ),
	true,
) );
check( 'a stale nonce stops each of them on the nonce screen before the capability is asked, and flashes nothing', $program_left['stale'] ?? null, array( 'handle_program_plan' => array( 'The link you followed has expired.', '' ), 'handle_program_change' => array( 'The link you followed has expired.', '' ), 'handle_program_cancel' => array( 'The link you followed has expired.', '' ) ) );
check( 'with the nonce and without the capability each meets the program\'s refusal, and flashes nothing', $program_left['refused'] ?? null, array( 'handle_program_plan' => array( 'You do not have permission to manage the program.', '' ), 'handle_program_change' => array( 'You do not have permission to manage the program.', '' ), 'handle_program_cancel' => array( 'You do not have permission to manage the program.', '' ) ) );

echo "\n=== WPCPM_Sponsor_Event_List (1.117.0) ===\n";

// The two presses of the list the Student Report Card, the Mentor Report Card and the Institution
// Dashboard draw, each to its shortest end: a lapsed login is told to log in before the nonce is
// asked; a stale nonce stops each on the nonce screen and flashes nothing; with Sponsor tiers off,
// as this fixture's settings leave it, each is answered with the program's 403 and flashes nothing;
// switched on, an ID that is no event is said as gone. The Student Report Card is not published
// here, so the way back is the front page.
$list_presses  = array( 'handle_join', 'handle_leave' );
$list_left     = array();
$list_settings = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? null;
$_POST         = array( 'wpcpm_sevent_id' => 0, 'wpcpm_sevent_back' => 'student' );

foreach ( $list_presses as $list_press ) {
	$GLOBALS['uid'] = 0;
	run( $list_press . ' (logged out)', function () use ( $list_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_List', $list_press ) ); } );
	$list_left['out'][ $list_press ] = $GLOBALS['died_with'];

	$GLOBALS['uid']         = 30;
	$GLOBALS['nonce_fails'] = true;
	run( $list_press . ' (a stale nonce)', function () use ( $list_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_List', $list_press ) ); } );
	$GLOBALS['nonce_fails']            = false;
	$list_left['stale'][ $list_press ] = array( $GLOBALS['died_with'], flashed( 30, 'sevent-list' ) );

	run( $list_press . ' (student, Sponsor tiers off)', function () use ( $list_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_List', $list_press ) ); } );
	$list_left['off'][ $list_press ] = array( $GLOBALS['died_with'], flashed( 30, 'sevent-list' ), $GLOBALS['redirected_to'] );
}

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array_merge( is_array( $list_settings ) ? $list_settings : array(), array( 'sponsor_tiers_live' => true ) );

foreach ( $list_presses as $list_press ) {
	run( $list_press . ' (student, no such event)', function () use ( $list_press ) { call_user_func( array( 'WPCPM_Sponsor_Event_List', $list_press ) ); } );
	$list_left['gone'][ $list_press ] = array( flashed( 30, 'sevent-list' ), $GLOBALS['redirected_to'] );
}

$list_words = class_exists( 'WPCPM_Sponsor_Event_List' ) ? WPCPM_Sponsor_Event_List::messages() : array();

check( 'a lapsed login is told to log in to join or to leave, before the nonce', $list_left['out'] ?? null, array( 'handle_join' => 'Log in to join an event.', 'handle_leave' => 'Log in to leave an event.' ) );
check( 'a stale nonce stops each on the nonce screen, and flashes nothing', $list_left['stale'] ?? null, array( 'handle_join' => array( 'The link you followed has expired.', '' ), 'handle_leave' => array( 'The link you followed has expired.', '' ) ) );
check( 'with Sponsor tiers off each is answered with the program\'s 403 and flashes nothing, and switched on an ID that is no event is said as gone, in words the list has', array( $list_left['off'] ?? null, $list_left['gone'] ?? null, isset( $list_words['gone'] ) ), array(
	array( 'handle_join' => array( 'This is not available.', '', '' ), 'handle_leave' => array( 'This is not available.', '', '' ) ),
	array( 'handle_join' => array( 'gone', 'https://example.test/' ), 'handle_leave' => array( 'gone', 'https://example.test/' ) ),
	true,
) );

// Where the calendar draws the list: an approved event of an Approved Champion's, a month away on
// the real clock, which the store reads here, is the one post each of the two types is answered
// with; the calendar's own queries find nothing, as before. The list is drawn for the student and
// the mentor on their own pages, and not for a program manager reading either page.
$list_results            = $GLOBALS['query_result'] ?? array();
$GLOBALS['query_result'] = array();
$list_sponsor            = new WP_Post();
$list_sponsor->ID        = 790;
$list_sponsor->post_type = WPCPM_Sponsors_Index::POST_TYPE;
$list_sponsor->post_status = 'private';
$list_event              = new WP_Post();
$list_event->ID          = 791;
$list_event->post_type   = WPCPM_Sponsor_Event::POST_TYPE;
$list_event->post_status = 'private';
$list_event->post_title  = 'Champion webinar';
$list_event->post_content = 'What the webinar covers.';
$list_start              = time() + 30 * DAY_IN_SECONDS;
$GLOBALS['posts'][790]   = $list_sponsor;
$GLOBALS['posts'][791]   = $list_event;
$GLOBALS['pmeta'][790]   = array(
	WPCPM_Sponsors_Index::META_KEY => 'spoAAAA0000000001',
	WPCPM_Sponsors_Index::META_ROW => array( 'record_id' => 'spoAAAA0000000001', 'name' => 'Champion Example', 'status' => 'Approved', 'tier' => 'champion', 'tier_until' => '' ),
);
$GLOBALS['pmeta'][791]   = array(
	WPCPM_Sponsor_Event::META_SPONSOR  => 'spoAAAA0000000001',
	WPCPM_Sponsor_Event::META_START    => $list_start,
	WPCPM_Sponsor_Event::META_END      => $list_start + HOUR_IN_SECONDS,
	WPCPM_Sponsor_Event::META_ZONE     => 'UTC',
	WPCPM_Sponsor_Event::META_MINUTES  => 60,
	WPCPM_Sponsor_Event::META_PLACES   => 0,
	WPCPM_Sponsor_Event::META_KIND     => 'co_hosted',
	WPCPM_Sponsor_Event::META_LINK     => 'https://call.example/champion',
	WPCPM_Sponsor_Event::META_STATE    => 'approved',
	WPCPM_Sponsor_Event::META_REVISION => 1,
);
$GLOBALS['query_by_type'] = array(
	WPCPM_Sponsors_Index::POST_TYPE => array( $list_sponsor ),
	WPCPM_Sponsor_Event::POST_TYPE  => array( $list_event ),
);
WPCPM_Sponsors_Index::forget();
$_GET = array();

/**
 * One of the two calendars, drawn for one person signed in.
 *
 * @param string  $which  `render_student` or `render_mentor_calls`.
 * @param WP_User $person Whose page it is.
 * @param int     $uid    Who is signed in.
 * @return string
 */
function list_calendar( $which, WP_User $person, $uid ) {
	$GLOBALS['uid']  = (int) $uid;
	$GLOBALS['caps'] = 1 === (int) $uid;
	ob_start();
	if ( 'render_student' === $which ) {
		WPCPM_Call_Calendar::render_student( $person, 1 === (int) $uid );
	} else {
		WPCPM_Call_Calendar::render_mentor_calls( $person );
	}
	return (string) ob_get_clean();
}

$list_own_student     = list_calendar( 'render_student', $GLOBALS['users'][30], 30 );
$list_managed_student = list_calendar( 'render_student', $GLOBALS['users'][30], 1 );
$list_own_mentor      = list_calendar( 'render_mentor_calls', $GLOBALS['users'][20], 20 );
$list_managed_mentor  = list_calendar( 'render_mentor_calls', $GLOBALS['users'][20], 1 );

check( 'the student on their own page gets the list once, inside the column pair after the picking column, closing the call section', array(
	substr_count( $list_own_student, '<section class="wpcpm-sevents" id="wpcpm-sevents">' ),
	strpos( $list_own_student, 'wpcpm-calls__col--pick' ) < strpos( $list_own_student, '<section class="wpcpm-sevents"' ),
	'</ul></section></div></section>' === substr( $list_own_student, -31 ),
	substr_count( $list_own_student, 'name="wpcpm_sevent_id" value="791"' ),
), array( 1, true, true, 1 ) );
check( 'a program manager reading the student\'s page gets no list: a Join there would be their own', strpos( $list_managed_student, 'wpcpm-sevents' ), false );
check( 'the mentor\'s own Calls view draws no list: the list is the Events view\'s', strpos( $list_own_mentor, 'wpcpm-sevents' ), false );
check( 'a program manager viewing the mentor\'s Calls view gets no list either', strpos( $list_managed_mentor, 'wpcpm-sevents' ), false );

unset( $GLOBALS['posts'][790], $GLOBALS['posts'][791], $GLOBALS['pmeta'][790], $GLOBALS['pmeta'][791], $GLOBALS['query_by_type'] );
WPCPM_Sponsors_Index::forget();
$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$GLOBALS['query_result'] = $list_results;
$_POST                   = array();

if ( null === $list_settings ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $list_settings;
}

echo "\n=== WPCPM_Sponsor_Application (Phase S5) ===\n";

// The public submit as a stranger, with the form switched off (the fixture's settings hold no
// switch), which is the shortest path to its redirect; then the six decisions with no such
// application, and one without the capability. Each has to reach a redirect or a wp_die().
$GLOBALS['uid']  = 0;
$GLOBALS['caps'] = false;
$_POST           = array();

run( 'handle_submit (stranger, form switched off)', array( 'WPCPM_Sponsor_Application', 'handle_submit' ) );

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$_POST           = array( WPCPM_Sponsor_Application::FIELD_APPLICATION => 0 );

foreach ( array( 'handle_approve', 'handle_info', 'handle_reject', 'handle_spam', 'handle_reopen', 'handle_purge' ) as $decision ) {
	run( $decision . ' (manager, no such application)', array( 'WPCPM_Sponsor_Application', $decision ) );
}

// Capability before nonce: somebody without it meets wp_die(), not a nonce screen.
$GLOBALS['caps'] = false;

run( 'handle_approve (no capability)', array( 'WPCPM_Sponsor_Application', 'handle_approve' ) );

$GLOBALS['caps'] = true;

echo "\n=== WPCPM_Sponsor_Report_Files (1.115.0) ===\n";

// A sponsor report's four routes, each to its shortest end, the way the application's are stood in
// above: the two links for a signed-out visitor, who meets the login form; the four for a manager
// naming a report the site does not hold; and the two forms without the capability, which meet
// wp_die() before their nonce. The two forms' outcome has to be one the Sponsors screen has words
// for, or the manager who pressed is told nothing.
$GLOBALS['uid']  = 0;
$GLOBALS['caps'] = false;
$_GET            = array( WPCPM_Sponsor_Report_Files::ARG_REPORT => 0 );
$_POST           = array();

foreach ( array( 'handle_download', 'handle_print' ) as $route ) {
	run( $route . ' (signed out)', array( 'WPCPM_Sponsor_Report_Files', $route ) );
	check( $route . ' sends a signed-out visitor to the login form', $GLOBALS['redirected_to'], 'https://example.test/wp-login.php' );
}

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;

foreach ( array( 'handle_download', 'handle_print' ) as $route ) {
	run( $route . ' (manager, no such report)', array( 'WPCPM_Sponsor_Report_Files', $route ) );
	check( $route . ' answers a report the site does not hold with the 404', $GLOBALS['died_with'], 'That report is not one this site holds.' );
}

// The nonce first, before the report is looked up: a request without the link's nonce meets the
// expired-link page whatever the id names, never a 404 that would tell a report from none.
$GLOBALS['nonce_fails'] = true;

foreach ( array( 'handle_download', 'handle_print' ) as $route ) {
	run( $route . ' (manager, no such report, a nonce that fails)', array( 'WPCPM_Sponsor_Report_Files', $route ) );
	check( $route . ' asks for the nonce before it looks the report up', $GLOBALS['died_with'], 'The link you followed has expired.' );
}

$GLOBALS['nonce_fails'] = false;

$_POST = array( WPCPM_Sponsor_Report_Files::FIELD_POST => 0 );

foreach ( array( 'handle_upload', 'handle_remove' ) as $form ) {
	run( $form . ' (manager, no such report)', array( 'WPCPM_Sponsor_Report_Files', $form ) );

	$status = flashed( 1, WPCPM_Sponsors::FLASH );

	check( $form . ' goes back to the Sponsors screen, and says so in words the screen has', array( $GLOBALS['redirected_to'], $status, isset( WPCPM_Sponsors::messages()[ $status ] ) ), array( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=reports', 'sreport-pdf-gone', true ) );
}

$GLOBALS['caps'] = false;

run( 'handle_upload (no capability)', array( 'WPCPM_Sponsor_Report_Files', 'handle_upload' ) );
run( 'handle_remove (no capability)', array( 'WPCPM_Sponsor_Report_Files', 'handle_remove' ) );

$GLOBALS['caps'] = true;
$_GET            = array();
$_POST           = array();

echo "\n=== WPCPM_Sponsor_Report_Screen (1.115.0) ===\n";

// The Reports card's draft, the editor's four forms and the Tier box's Not a renewal, each to its
// shortest end: a sponsor the store does not hold, or a report the site does not hold. Each
// outcome has to be one the Sponsors screen has words for, or the manager who pressed is told
// nothing. Then the six without the capability and with a nonce that fails, which must meet the
// capability's refusal: asked second, the person would meet the nonce screen instead.
WPCPM_Sponsors_Index::forget();
$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$GLOBALS['query_result'] = array();
$_POST                   = array( WPCPM_Sponsor_Report_Screen::FIELD_RECORD => 'spoZZZZ0000000099', WPCPM_Sponsor_Report_Screen::FIELD_UNTIL => '2025-09-30' );

foreach ( array( 'handle_draft' => array( '&tab=reports', 'sreport-no-sponsor' ), 'handle_not_renewal' => array( '&tab=sponsors', 'sreport-owed-gone' ) ) as $form => $end ) {
	run( $form . ' (manager, sponsor not in the store)', array( 'WPCPM_Sponsor_Report_Screen', $form ) );

	$status = flashed( 1, WPCPM_Sponsors::FLASH );

	check( $form . ' goes back to the Sponsors screen, and says so in words the screen has', array( $GLOBALS['redirected_to'], $status, isset( WPCPM_Sponsors::messages()[ $status ] ) ), array( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors' . $end[0], $end[1], true ) );
}

$_POST = array( WPCPM_Sponsor_Report_Files::FIELD_POST => 0 );

foreach ( array( 'handle_save', 'handle_final', 'handle_reopen', 'handle_regenerate' ) as $form ) {
	run( $form . ' (manager, no such report)', array( 'WPCPM_Sponsor_Report_Screen', $form ) );

	$status = flashed( 1, WPCPM_Sponsors::FLASH );

	check( $form . ' goes back to the Sponsors screen, and says so in words the screen has', array( $GLOBALS['redirected_to'], $status, isset( WPCPM_Sponsors::messages()[ $status ] ) ), array( 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=reports', 'sreport-gone', true ) );
}

$GLOBALS['caps']        = false;
$GLOBALS['nonce_fails'] = true;

foreach ( array( 'handle_draft', 'handle_save', 'handle_final', 'handle_reopen', 'handle_regenerate', 'handle_not_renewal' ) as $form ) {
	run( $form . ' (no capability)', array( 'WPCPM_Sponsor_Report_Screen', $form ) );
	check( $form . ' asks about the capability before the nonce', $GLOBALS['died_with'], 'You do not have permission to manage the program.' );
}

$GLOBALS['caps']        = true;
$GLOBALS['nonce_fails'] = false;
$_POST                  = array();

echo "\n=== WPCPM_Duplicate_Finder (1.102.0) ===\n";

// Scan now with Airtable not connected (the fixture's settings hold no token), Cancel with no scan
// running, and Delete with nothing ticked while deleting is switched off: the shortest path to
// each redirect. Then Delete without the capability, which meets wp_die() before its nonce.
$finder = new WPCPM_Duplicate_Finder();
$_POST  = array();

run( 'handle_scan (Airtable not connected)', array( $finder, 'handle_scan' ) );
run( 'handle_cancel (no scan running)', array( $finder, 'handle_cancel' ) );
run( 'handle_delete (nothing ticked, switched off)', array( $finder, 'handle_delete' ) );

$GLOBALS['caps'] = false;

run( 'handle_delete (no capability)', array( $finder, 'handle_delete' ) );

$GLOBALS['caps'] = true;

echo "\n=== The Settings screen's button that reads the Airtable lists again ===\n";

// By a manager: back to the Connection tab with the notice. Without the capability: refused by the
// handler's own sentence. With a nonce that fails: WordPress's nonce screen, before anything else.
$_POST = array( 'action' => WPCPM_Settings_Screen::REFRESH_ACTION );

run( 'handle_refresh_lists', array( new WPCPM_Settings_Screen(), 'handle_refresh_lists' ) );
check( 'and the notice it queues says the lists were read again', flashed( 1, 'settings' ), 'lists-read' );

$GLOBALS['caps'] = false;

run( 'handle_refresh_lists (no capability)', array( new WPCPM_Settings_Screen(), 'handle_refresh_lists' ) );

$GLOBALS['caps']        = true;
$GLOBALS['nonce_fails'] = true;

run( 'handle_refresh_lists (a nonce that fails)', array( new WPCPM_Settings_Screen(), 'handle_refresh_lists' ) );
check( 'and a failed nonce is the first thing it answers', $GLOBALS['died_with'], 'The link you followed has expired.' );

$GLOBALS['nonce_fails'] = false;
$_POST                  = array();

echo "\n=== The Settings screen's save checks the nonce before the right ===\n";

// The screen's handlers answer in one order: the nonce first, then whether the person may manage the
// program (the button that reads the lists again is pressed above; the Mail tab's sample buttons went
// in 1.122.19). The settings save still asks first whether a settings form was posted at all, since it
// runs on every admin request, and a request without the settings nonce's field is not its to answer.
$GLOBALS['caps']        = false;
$GLOBALS['nonce_fails'] = true;
$first_answers          = array();

$_POST = array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'x', WPCPM_Settings_Screen::SETTINGS_TAB_FIELD => 'sponsor-accounts' );
run( 'handle_settings_save (no capability, and the nonce fails too)', array( new WPCPM_Settings_Screen(), 'handle_settings_save' ) );
$first_answers['handle_settings_save'] = $GLOBALS['died_with'];

$GLOBALS['nonce_fails'] = false;

$_POST = array( WPCPM_Settings_Screen::SETTINGS_NONCE => 'x', WPCPM_Settings_Screen::SETTINGS_TAB_FIELD => 'sponsor-accounts' );
run( 'handle_settings_save (no capability)', array( new WPCPM_Settings_Screen(), 'handle_settings_save' ) );
$first_answers['handle_settings_save, the nonce good'] = $GLOBALS['died_with'];

// And with no settings form posted, the save does nothing at all, whatever the nonce or the right.
$GLOBALS['nonce_fails'] = true;
$_POST                  = array( 'something_else' => '1' );
$ignored                = 'returned';

try {
	( new WPCPM_Settings_Screen() )->handle_settings_save();
} catch ( Throwable $t ) {
	$ignored = get_class( $t ) . ': ' . $t->getMessage();
}

$GLOBALS['nonce_fails'] = false;
$GLOBALS['caps']        = true;
$_POST                  = array();

check( 'the settings save answers a failed nonce before the right, and a missing right once the nonce holds, and leaves a request with no settings form alone',
    array( $first_answers, $ignored ),
    array(
        array(
            'handle_settings_save'                 => 'The link you followed has expired.',
            'handle_settings_save, the nonce good' => 'You do not have permission to manage the program.',
        ),
        'returned',
    ) );

// A card posts to admin-post.php, where a form that lost its nonce field would end on an empty page.
$_POST = array( 'action' => 'wpcpm_save_settings' );
$_SERVER['REQUEST_METHOD'] = 'POST';
run( 'handle_card_save (no settings form in the post)', array( new WPCPM_Settings_Screen(), 'handle_card_save' ) );
unset( $_SERVER['REQUEST_METHOD'] );
check( 'a card posted without its nonce field writes nothing, goes back to the settings and says the change was refused', flashed( 1, 'settings' ), 'refused' );
$_POST = array();

echo "\n=== The card Students on the program carries Currently mentoring as it drew it, and says why a save was refused (BUILDER-3) ===\n";

// The deep check of 1.109.1, BUILDER-3: the save now tells a list somebody changed from one the
// page only carried back, which it can do only if the page carries the list it drew, one hidden
// field a status on the form; and a save refused for taking a live track's status out
// comes back to the card that holds both lists, which has to say why. The save here tripped the twin
// rule for "Past students" as well, so both messages are drawn: one page, since a flash is read once a
// request.
$settings_before = $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] ?? null;

$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = array( 'student_statuses' => array( 'In Sensei', 'Mentor "Track" <b>' ) );
$GLOBALS['uid']                              = 1;
$GLOBALS['caps']                             = true;
update_user_meta(
	1,
	WPCPM_Flash::META,
	array(
		'settings-refused'      => array( 'Mentor "Track" <b>' => 'Mentor <Track>' ),
		'settings-past-refused' => array( 'In Sensei 50h' => 'WordPress Credits Program 50h', 'Writing "Track" <i>' => 'Writing <Track>' ),
	)
);

ob_start();
WPCPM_Settings_Cards::render( 'students-on-program' );
$settings_page = ob_get_clean();
$left_queued   = $GLOBALS['umeta'][1][ WPCPM_Flash::META ] ?? array();

check( 'the page carries the list it drew on its form, each status escaped, and says, once and escaped, that the rest was saved and which track kept the list as it was (the fix round\'s ruling)',
    array(
        substr_count( $settings_page, '<input type="hidden" name="student_statuses_drawn[]" value="In Sensei">' ),
        substr_count( $settings_page, '<input type="hidden" name="student_statuses_drawn[]" value="Mentor &quot;Track&quot; &lt;b&gt;">' ),
        substr_count( $settings_page, 'name="student_statuses_drawn[]"' ),
        substr_count( $settings_page, 'Everything else was saved. &quot;Currently mentoring&quot; was left as it was, because Mentor &lt;Track&gt; runs on &quot;Mentor &quot;Track&quot; &lt;b&gt;&quot;: taking a status out while its track is live would make the next students sync treat everybody on the track as having left the program. Take the track off the live site in the Track Builder first, then remove its status here.</a></p>' ),
        substr_count( $settings_page, 'Mentor &lt;Track&gt; runs on' ),
        substr_count( $settings_page, '<b>' ),
        flashed( 1, 'settings-refused' ),
    ),
    array( 1, 1, 2, 1, 1, 0, '' ) );

check( 'and says, once and escaped, which live tracks kept "Past students" as it was, one of the four original tracks among them, both notices read off the queue',
    array(
        substr_count( $settings_page, 'Everything else was saved. &quot;Past students&quot; was left as it was, because WordPress Credits Program 50h runs on &quot;In Sensei 50h&quot;; Writing &lt;Track&gt; runs on &quot;Writing &quot;Track&quot; &lt;i&gt;&quot;: no track runs on a past status, so saving the list would have taken the track off the live site, and its students would have lost its form. Take the track off the live site in the Track Builder first, then add its status here. The program&#039;s four original tracks always run, so their statuses are never past statuses.</a></p>' ),
        substr_count( $settings_page, '<i>' ),
        $left_queued,
    ),
    array( 1, 0, array() ) );

if ( null === $settings_before ) {
	unset( $GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] );
} else {
	$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ] = $settings_before;
}

echo "\n=== The Track Builder's handlers (BUILDER-8, TESTS-DOCS-2) ===\n";

// This file says it smoke-runs every admin-post handler in the plugin, and until the deep check of
// 1.109.1 it pressed none of the Track Builder's (BUILDER-8, TESTS-DOCS-2). Each is found by name,
// so a handler added later is pressed too, and pressed twice: by the manager, on a track that does
// not exist, the shortest path to its redirect, with the refusal read from the raw flash meta the
// real WPCPM_Flash writes; and by a student, who holds `read` and not the program's capability,
// with the nonce failing too, who must meet the capability sentence and not the nonce's.
$track_builder  = new WPCPM_Track_Builder();
$track_editor   = new WPCPM_Track_Editor();
$certificate    = new WPCPM_Track_Certificate_Press();
$track_handlers = array();

foreach ( array( $track_builder, $track_editor, $certificate ) as $owner ) {
	foreach ( get_class_methods( $owner ) as $method ) {
		if ( 0 === strpos( $method, 'handle_' ) ) {
			$track_handlers[ get_class( $owner ) . '::' . $method ] = array( $owner, $method );
		}
	}
}

$GLOBALS['uid']          = 1;
$GLOBALS['caps']         = true;
$GLOBALS['query_result'] = array();
$_POST                   = array( 'track' => 4040, 'wpcpm_question' => 'Hours', 'wpcpm_direction' => 'up', 'item' => 'automation' );
$track_flashes           = array();

$track_targets          = array();

foreach ( $track_handlers as $name => $handler ) {
	run( $name . ' (manager, no such track)', $handler );

	$flash                  = flashed( 1, WPCPM_Track_Builder::FLASH );
	$track_flashes[ $name ] = is_array( $flash ) && isset( $flash['status'] ) ? $flash['status'] : '';
	$track_targets[ $name ] = $GLOBALS['redirected_to'];
}

check( 'each reaches its redirect with an error queued in the raw flash meta, the real WPCPM_Flash\'s',
    array( count( $track_handlers ), array_unique( array_values( $track_flashes ) ) ),
    array( 22, array( 'error' ) ) );

// Where each is sent, read right (the fix round of TESTS-DOCS-2): the builder's handlers name their
// screen with add_query_arg( key, value, url ), which this harness's stand-in did not know, so the
// section printed "redirect -> 4040", and the editor's add nothing to the list's address.
$list_screen    = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder';
$publish_screen = $list_screen . '&wpcpm_publish=4040';

check( 'and each is sent to the screen it names: the list, the new track form, or the track\'s publish screen',
    $track_targets,
    array(
        'WPCPM_Track_Builder::handle_save'      => $list_screen,
        'WPCPM_Track_Builder::handle_duplicate' => $list_screen,
        'WPCPM_Track_Builder::handle_new'       => $list_screen . '&wpcpm_new=1',
        'WPCPM_Track_Builder::handle_course'    => $list_screen,
        'WPCPM_Track_Builder::handle_invite'    => $list_screen,
        'WPCPM_Track_Builder::handle_choice'    => $list_screen,
        'WPCPM_Track_Builder::handle_publish'   => $publish_screen,
        'WPCPM_Track_Builder::handle_unpublish' => $publish_screen,
        'WPCPM_Track_Builder::handle_verify'    => $publish_screen,
        'WPCPM_Track_Builder::handle_tick'      => $publish_screen,
        'WPCPM_Track_Builder::handle_untick'    => $publish_screen,
        'WPCPM_Track_Editor::handle_add'        => $list_screen,
        'WPCPM_Track_Editor::handle_save'       => $list_screen,
        'WPCPM_Track_Editor::handle_move'       => $list_screen,
        'WPCPM_Track_Editor::handle_remove'     => $list_screen,
        'WPCPM_Track_Editor::handle_delete'     => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_rule' => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_remove' => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_code' => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_code_remove' => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_place' => $list_screen,
        'WPCPM_Track_Certificate_Press::handle_show' => $list_screen,
    ) );

$GLOBALS['uid']         = 30;
$GLOBALS['caps']        = false;
$GLOBALS['grants'][30]  = array( 'read' );
$GLOBALS['nonce_fails'] = true;
$track_answers          = array();

foreach ( $track_handlers as $name => $handler ) {
	run( $name . ' (a student, and the nonce fails too)', $handler );

	$track_answers[ $name ] = $GLOBALS['died_with'];
}

check( 'and every one refuses a student, who holds read, on the capability before the nonce, with nothing queued for them',
    array( array_unique( array_values( $track_answers ) ), flashed( 30, WPCPM_Track_Builder::FLASH ) ),
    array( array( 'You do not have permission to manage the program.' ), '' ) );

unset( $GLOBALS['grants'][30] );
$GLOBALS['nonce_fails'] = false;
$GLOBALS['caps']        = true;
$GLOBALS['uid']         = 1;
$_POST                  = array();

echo "\n=== A move the page asked for in the background is answered, refusal and all (BUILDER-4) ===\n";

// The deep check of 1.109.1, BUILDER-4: a background move the store refused, or one on a track gone
// since the page was drawn, was answered with a redirect. The script followed it to the Track
// Builder's page, read HTML where it wanted JSON and kept the row where it had moved it, and the
// page it followed took the refusal's notice, so nobody ever read it. Through the real store and
// the real WPCPM_Flash. A move asks no rule (the whole-branch review), so the store's refusal here
// is the one `save()` gives before it writes anything: the track holds a definition written by
// hand, whose bound JSON reads as infinite, which the store cannot write back.
$moved_track = WPCPM_Track_Store::create(
	array(
		'schema_version' => 1,
		'key'            => 'moving',
		'status'         => 'Moving Track',
		'label'          => 'Moving Track',
		'questions'      => array(
			'First'  => array( 'type' => 'text', 'label' => 'First question', 'group' => 'onboarding' ),
			'Second' => array( 'type' => 'text', 'label' => 'Second question', 'group' => 'onboarding' ),
		),
	)
);
update_post_meta( $moved_track, WPCPM_Track_Store::META_DEFINITION, '{"schema_version":1,"key":"moving","status":"Moving Track","label":"Moving Track","questions":{"First":{"type":"number","label":"First question","group":"onboarding","max":1e400},"Second":{"type":"text","label":"Second question","group":"onboarding"}}}' );

$background = array();

foreach ( array( 'refused by the store' => $moved_track, 'on a track since deleted' => 4041 ) as $case => $moved_id ) {
	$GLOBALS['json_sent'] = null;
	$_POST                = array( 'track' => $moved_id, 'wpcpm_question' => 'Second', 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' );
	run( 'handle_move (in the background, ' . $case . ')', array( $track_editor, 'handle_move' ) );
	$background[ $case ] = array( $GLOBALS['json_sent'], flashed( 1, WPCPM_Track_Builder::FLASH ) );
}

check( 'each is answered as a refusal with its reason and a status the script reads as one, and leaves no notice for a page nobody sees',
    array( $background, array_keys( WPCPM_Track_Store::get( $moved_track )['questions'] ) ),
    array(
        array(
            'refused by the store'     => array( array( 'success' => false, 'data' => array( 'message' => 'The track was not saved: one of its values cannot be stored.' ), 'status' => 409 ), '' ),
            'on a track since deleted' => array( array( 'success' => false, 'data' => array( 'message' => 'That track does not exist.' ), 'status' => 404 ), '' ),
        ),
        array( 'First', 'Second' ),
    ) );

$_POST = array( 'track' => $moved_track, 'wpcpm_question' => 'Second', 'wpcpm_direction' => 'up' );
run( 'handle_move (without the script, refused by the store)', array( $track_editor, 'handle_move' ) );
$without_script = flashed( 1, WPCPM_Track_Builder::FLASH );

check( 'and the same press without the script still comes back with the refusal in the notice, since that is all the person reads',
    array( is_array( $without_script ) ? $without_script['status'] : '', is_array( $without_script ) ? $without_script['message'] : '' ),
    array( 'error', 'The track was not saved: one of its values cannot be stored.' ) );

unset( $GLOBALS['posts'][ $moved_track ], $GLOBALS['pmeta'][ $moved_track ] );
$GLOBALS['json_sent'] = null;
$_POST                = array();

echo "\n=== A draft holding both hours errors is put right one question at a time (the final fix wave, item 16) ===\n";

// The hours rule became a refusal in 1.110.0 (TRACKS-3), and a draft saved before it may hold both
// of its errors: Hours outside Total hours, and another question inside it. The editor refused a
// press on the first error of the whole definition, and each of the two presses that would put the
// draft right left the other question's error standing, so every press was refused. Through the
// real editor, the real store and the real WPCPM_Flash; the draft is planted through create(),
// which checks nothing, as a draft written before the rule was.
$hours_repair = array(
	'schema_version' => 1,
	'key'            => 'repair',
	'status'         => 'Repair Track',
	'label'          => 'Repair Track',
	'hue'            => 'teal',
	'questions'      => array(
		'Hours'    => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'onboarding', 'min' => 0, 'max' => 1000, 'step' => 1, 'airtable_type' => 'number' ),
		'Intruder' => array( 'type' => 'text', 'label' => 'A question in Total hours', 'group' => 'hours', 'airtable_type' => 'singleLineText' ),
	),
);

/**
 * What the store's check() refuses a track's stored draft with, one `code where` line an error.
 *
 * @param int $track_id The track.
 * @return string[]
 */
function planted_errors( $track_id ) {
	return array_map(
		function ( $error ) {
			return $error['code'] . ' ' . $error['where'];
		},
		WPCPM_Track_Store::check( $track_id, (array) WPCPM_Track_Store::get( $track_id ) )
	);
}

$repair_saved   = WPCPM_Track_Store::create( $hours_repair );
$repair_removed = WPCPM_Track_Store::create( $hours_repair );

check( 'planted, each draft holds both hours errors and nothing else',
    array( planted_errors( $repair_saved ), planted_errors( $repair_removed ) ),
    array( array( 'hours_group Hours', 'hours_only Intruder' ), array( 'hours_group Hours', 'hours_only Intruder' ) ) );

$hours_back = array( 'track' => $repair_saved, 'wpcpm_question' => 'Hours', 'wpcpm_column' => 'Hours', 'wpcpm_type' => 'number', 'wpcpm_label' => 'Hours', 'wpcpm_group' => 'hours', 'wpcpm_min' => '0', 'wpcpm_max' => '1000', 'wpcpm_step' => '1' );
$_POST      = $hours_back;
run( 'handle_save (Hours back into Total hours)', array( $track_editor, 'handle_save' ) );
$saved_flash = flashed( 1, WPCPM_Track_Builder::FLASH );

$_POST = array( 'track' => $repair_removed, 'wpcpm_question' => 'Intruder' );
run( 'handle_remove (the question in Total hours)', array( $track_editor, 'handle_remove' ) );
$removed_flash = flashed( 1, WPCPM_Track_Builder::FLASH );

check( 'saving Hours back into Total hours lands, and so does removing the other question, each leaving the other question\'s error alone for Publish to refuse',
    array(
        is_array( $saved_flash ) ? $saved_flash['status'] : '',
        WPCPM_Track_Store::get( $repair_saved )['questions']['Hours']['group'] ?? '',
        planted_errors( $repair_saved ),
        is_array( $removed_flash ) ? $removed_flash['status'] : '',
        array_keys( WPCPM_Track_Store::get( $repair_removed )['questions'] ?? array() ),
        planted_errors( $repair_removed ),
    ),
    array( 'success', 'hours', array( 'hours_only Intruder' ), 'success', array( 'Hours' ), array( 'hours_group Hours' ) ) );

// The question a press is about is still held to the rule: the other question, saved where it
// stands in Total hours, is refused on its own error; saved into Project, the draft is whole.
$intruder_press = array( 'track' => $repair_saved, 'wpcpm_question' => 'Intruder', 'wpcpm_column' => 'Intruder', 'wpcpm_type' => 'text', 'wpcpm_label' => 'A question in Total hours', 'wpcpm_group' => 'hours' );
$_POST          = $intruder_press;
run( 'handle_save (the other question, left in Total hours)', array( $track_editor, 'handle_save' ) );
$kept_flash = flashed( 1, WPCPM_Track_Builder::FLASH );

$_POST = array_merge( $intruder_press, array( 'wpcpm_group' => 'project' ) );
run( 'handle_save (the other question, into Project)', array( $track_editor, 'handle_save' ) );
$moved_flash = flashed( 1, WPCPM_Track_Builder::FLASH );

check( 'while the question pressed is still refused on its own hours error, and once it is moved too the draft is whole',
    array( is_array( $kept_flash ) ? $kept_flash['status'] : '', is_array( $kept_flash ) ? $kept_flash['message'] : '', is_array( $moved_flash ) ? $moved_flash['status'] : '', planted_errors( $repair_saved ) ),
    array( 'error', 'Intruder: Total hours holds the Hours question alone. The Student Report Card draws that group as the hours box, which shows nothing else, so this question would reach no student. Put it in Onboarding, Project or Wrap-up.', 'success', array() ) );

unset( $GLOBALS['posts'][ $repair_saved ], $GLOBALS['pmeta'][ $repair_saved ], $GLOBALS['posts'][ $repair_removed ], $GLOBALS['pmeta'][ $repair_removed ] );
$_POST = array();

echo "\n=== WPCPM_Admin::enqueue_assets() registers the Copy button's script beside the plugin's own (1.113.0) ===\n";

// Every plugin screen already gets wpcpm-admin; the handbook box's Copy button needs
// assets/js/copy.js too, registered once and enqueued on every plugin screen, since nothing
// here says in advance which screen holds a Copy button (today, only the Sponsors screen does).
$admin_assets = new WPCPM_Admin();

$GLOBALS['scripts']    = array();
$GLOBALS['script_src'] = array();
$admin_assets->enqueue_assets( 'wpcredits-program_page_wpcpm-sponsors' );

check( 'both scripts are enqueued on a plugin screen, wpcpm-copy registered from assets/js/copy.js at the plugin version',
	array(
		in_array( 'wpcpm-admin', $GLOBALS['scripts'], true ),
		in_array( 'wpcpm-copy', $GLOBALS['scripts'], true ),
		isset( $GLOBALS['script_src']['wpcpm-copy'] ) ? $GLOBALS['script_src']['wpcpm-copy'] : '',
	),
	array( true, true, WPCPM_PLUGIN_URL . 'assets/js/copy.js' ) );

$GLOBALS['scripts']    = array();
$GLOBALS['script_src'] = array( 'wpcpm-copy' => 'https://example.test/registered-first/copy.js' );
$admin_assets->enqueue_assets( 'wpcredits-program_page_wpcpm-sponsors' );

check( 'a Copy script something else registered first is enqueued as it is, and not registered again',
	array( in_array( 'wpcpm-copy', $GLOBALS['scripts'], true ), $GLOBALS['script_src']['wpcpm-copy'] ),
	array( true, 'https://example.test/registered-first/copy.js' ) );

$GLOBALS['scripts']    = array();
$GLOBALS['script_src'] = array();
$admin_assets->enqueue_assets( 'edit.php' );

check( 'a screen outside the plugin gets neither script', $GLOBALS['scripts'], array() );

echo "\n=== Words keep their backslashes ===\n";

// Post meta, `wp_insert_post()` and `wp_update_post()` unslash what they are handed, as core's do
// (the stand-ins above), and a topic, a note or a student's name reaches them unslashed: each keeps
// a backslash only when it is written as a slashed copy. A student of their own, so the one call
// each student may hold is not taken from the fixtures above.
$typed      = 'Bring C:\drafts\plan.txt, two \\\\ in a row, and the "first" patch';
$typed_edit = 'Moved to C:\drafts\later, two more \\\\ of them, and "office hours"';
$typed_name = 'Zoe C:\drafts, two \\\\ in a row, "Slash"';

/**
 * The newest post of one type, or null.
 *
 * @param string $type Post type.
 * @return WP_Post|null
 */
function newest_of( $type ) {
	$found = null;

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( $type === $post->post_type && ( null === $found || $post->ID > $found->ID ) ) { $found = $post; }
	}

	return $found;
}

$GLOBALS['query_result'] = array();
$GLOBALS['users'][32]    = new WP_User( 32, 'Zoe Slash', 'zoe@example.test' );
$GLOBALS['users'][32]->roles = array( WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['umeta'][32][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recSTUDENT7654321';
$GLOBALS['umeta'][32][ WPCPM_Students_Sync::META_MENTOR ]    = array( 'record_id' => $mentor_rec, 'name' => 'Mia Mentor' );
$GLOBALS['umeta'][20][ WPCPM_Mentors_Sync::META_MENTEES ][]  = array( 'record_id' => 'recSTUDENT7654321', 'name' => $typed_name, 'is_past' => false, 'email' => 'zoe@example.test' );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ]     = $mentor_schedule;

$GLOBALS['uid']  = 1;
$GLOBALS['caps'] = true;
$typed_slots     = WPCPM_Mentor_Availability::slots( 20 );
$_POST           = array( 'student' => 32, 'start' => $typed_slots[0]['start'], 'topic' => $typed );
run( 'handle_book (a topic and a name holding backslashes)', array( 'WPCPM_Mentor_Calls', 'handle_book' ) );
$typed_call = newest_of( WPCPM_Mentor_Calls::POST_TYPE );

check( 'a booked call keeps the topic exactly as typed', $typed_call ? $typed_call->post_content : null, $typed );
check( 'and the student\'s name, on the call and in its title',
    array( $typed_call ? get_post_meta( $typed_call->ID, WPCPM_Mentor_Calls::META_NAME, true ) : null, $typed_call && false !== strpos( $typed_call->post_title, $typed_name ) ),
    array( $typed_name, true ) );

$GLOBALS['uid']  = 20;
$GLOBALS['caps'] = false;
$_POST           = array( 'mentor' => 20, 'date' => weeks_on( 31 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => $typed );
run( 'handle_create (a topic holding backslashes)', array( 'WPCPM_Group_Sessions', 'handle_create' ) );
$typed_session = newest_of( WPCPM_Mentor_Calls::POST_TYPE );

check( 'a planned session keeps the topic exactly as typed', $typed_session ? $typed_session->post_content : null, $typed );

$_POST = array( 'session' => $typed_session ? $typed_session->ID : 0, 'date' => weeks_on( 31 ), 'time' => '10:00', 'minutes' => 60, 'capacity' => 6, 'topic' => $typed_edit );
run( 'handle_edit (a topic holding backslashes)', array( 'WPCPM_Group_Sessions', 'handle_edit' ) );

check( 'and an edited one the new topic', $typed_session ? get_post( $typed_session->ID )->post_content : null, $typed_edit );

$_POST = array( 'student' => $student_rec, 'mentor' => 20, 'note' => $typed, 'student_name' => $typed_name );
run( 'handle_add (a note and a name holding backslashes)', array( 'WPCPM_Mentor_Notes', 'handle_add' ) );
$typed_note = newest_of( WPCPM_Mentor_Notes::POST_TYPE );

check( 'a mentor\'s note is kept exactly as typed', $typed_note ? $typed_note->post_content : null, $typed );
check( 'and the student\'s name beside it, and in its title',
    array( $typed_note ? get_post_meta( $typed_note->ID, WPCPM_Mentor_Notes::META_STUDENT_NAME, true ) : null, $typed_note && false !== strpos( $typed_note->post_title, $typed_name ) ),
    array( $typed_name, true ) );

$_POST = array( 'mentor' => 20, 'availability' => array( 'timezone' => 'UTC', 'note' => $typed ) );
run( 'handle_save (a schedule note holding backslashes)', array( 'WPCPM_Mentor_Availability', 'handle_save' ) );
$typed_schedule = get_user_meta( 20, WPCPM_Mentor_Availability::META, true );

check( 'a mentor\'s schedule note is kept exactly as typed', is_array( $typed_schedule ) ? $typed_schedule['note'] : null, $typed );
$GLOBALS['umeta'][20][ WPCPM_Mentor_Availability::META ] = $mentor_schedule;
$_POST = array();

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL HANDLERS REACHED A NORMAL OUTCOME\n" );
exit( $fail ? 1 : 0 );
