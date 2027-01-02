<?php
/**
 * WordPress's Export Personal Data and Erase Personal Data tools and the students' and mentors' record
 * (`WPCPM_People_Privacy`): by a person's address, their enrollments with the Administrators' notes and the history
 * of each, their mentor record with its own, and their registrations, with the setting `people_on_site` off as on.
 *
 * A person's export is read by that person, so two things are pinned above all: it holds what is theirs and nothing
 * of anybody else's, and it never holds a certificate code. A person's erasure is pinned for the two ways it could
 * fail worst: something of the person left behind where nobody looked, and something of somebody else destroyed.
 *
 * What is pinned here and why:
 *
 * - **The public face**: the three constants, `init()`, `register_exporter()`, `export()`, `register_eraser()`,
 *   `erase()` and `is_erased()`, which the mentors' teller asks too, and nothing more (by reflection). `init()` adds two filters and no action, and writes
 *   `wpcpm_people_tools_since` once, with autoload off: the switch's guard reads that time, so a later `init()` must
 *   never move it. It is written in the admin, in a cron run and under WP-CLI, and a visitor's page neither writes nor
 *   reads an option. Handed something that is no list, `register_exporter()` and `register_eraser()` give it back and
 *   do not throw.
 * - **Every word a person reads**, letter for letter: the five groups, each field's name, the states' words, a
 *   sentence for every kind of history row, and never an empty "What". A row's note is its fourth line, and only a
 *   text under the row's own `note` is one: a list there, a note one level down and a reason are not, and nothing
 *   they hold is exported. The four words that stand for a mentor each carry the sentence they go into, for a
 *   translator.
 * - **Whose record it is.** An enrollment or a mentor record is the person's when their account holds it, or when it
 *   is stored at their address and no account holds it (none ever did, or the one that did is gone). One stored at
 *   their address that another account holds is that account's: the export says the address is stored there and
 *   nothing else of it. Addresses are compared exactly, in lower case: the database finds an address without regard
 *   to letter case or accents, so the suite's query stand-in does too, and a look-alike is found and then dropped,
 *   for a person with an account and for one with none.
 * - **Nobody else is named.** A row about a change of mentor names the mentor by role, never by name or key; a note is
 *   exported without the Administrator who wrote it; the tutor is a name and never an address, anywhere in the
 *   export; a school is its name and never a record ID; a mentor record of somebody else is in no answer. No value
 *   is a record ID, an Airtable one or a key the site minted: one that is the whole value has no line, one in a list
 *   or in the text the fill joins is left out of it; the record's own key is its "Reference" and the "About" of its
 *   notes and history.
 * - **Never exported**: the sealed certificate code, a value under a certificate code column (its name padded or
 *   not) of each of the six lists that keep answers by column (the report's, the registration's, what came after
 *   the program, a feedback form's, the mentor's application's and the mentor's sponsorship's), the emails' stamps,
 *   the Airtable rows a record came from, the fill's stamp, the key a school's import stamped a row with, the
 *   mentor's key, and of a stored file anything but its name (no path on the server, no attachment ID). Of a
 *   registration: its answers and the evidence of its consent, and nothing else it keeps. Of the consent: a value
 *   that is no text and no number, a time of 0 and the older keys (`policy`, `modified`) stay out, a time kept as
 *   text is given as stored, and tags are stripped.
 * - **Paging**: 50 items a call, each item once, `done` on the last page, exactly 50 items one page, and a page no
 *   list can hold answered with nothing and no error. No list is cut short.
 * - **Reading only**: no write, no action, no email, no request; neither the mode nor the freeze is asked, and the
 *   answer is the same with the setting off and on. What one call costs is pinned for six people, with the
 *   arguments of the five lookups that find a person and the one read of the records found; the number of queries
 *   does not grow with the history, and the Students columns' names are read once a call, however many enrollments.
 *
 * - **The eraser**, from the exporter's fixture and what only an erasure reads beside it: every record of the person
 *   "Erased" by its store, keeping what the counts read; their notes, registrations (those from another address
 *   whose outcome names one of their enrollments among them, each under its own address's lock), half-written posts
 *   and stored files deleted for good (the files their enrollments name, the fill's registry entries of their report
 *   rows with the entries, and the private attachments their account authored when it holds one of their
 *   enrollments; never a Media Library one, such as a sponsor's logo), each file once; the reasons and notes in their
 *   history blanked, and older rows of somebody else's enrollment whose data names them as a mentor said again by
 *   keys alone, letter for letter as the store says them; the leftovers their account keeps deleted; the rows that
 *   owe a mentor a telling about them, or owe them one, gone. A record another account holds loses the stored address
 *   and nothing else; a file that is also another person's, a record being changed, a row the log will not change, a
 *   file that will not go and a write refused or still there when read again are each left and said, and the record
 *   they belong to is erased only once nothing else of it is left. A record is erased only when every field its
 *   store blanks is blank: one half erased is finished, found by its name when no address finds it. The freeze is
 *   asked afresh before each record. Then a search of every store for every marker of the person, and of every other
 *   person of the fixture, who must all be there still, whole; the same writes with the setting off and on; a second
 *   call that writes nothing; paging; a request stopped before each of one erasure's writes, and each write refused
 *   once, then the erasure run again until done, with nothing of the person left; what one erasure costs six
 *   people; and that the class writes no post or meta directly.
 *
 * The stand-ins are in the shape of bin/test-enrollments.php: one row per meta value, scalars back as strings, a
 * query that compares a meta value as the database does and keeps only the statuses registered when it runs. The
 * stores, the notes, the registration store, the states and the audit log are the real classes, and so are the
 * ones read for the names they define (the mentors sync, the students' Airtable row, the fill, the flash, the
 * graduation, the accounts, the report form, the feedback forms, the mentor's telling and the fill's files); the
 * tracks, the institutions index, the registration form's questions, the freeze, the views' batch and the private
 * store are stood in. Every name, address and code is invented; the codes are markers.
 *
 * Run from the plugin root:  php bin/test-people-privacy.php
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

$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['filters']       = array(); // Every add_filter(), as hook and callback.
$GLOBALS['hooks']         = array(); // Every add_action(), as hook and callback.
$GLOBALS['calls']         = array(); // Every call of a writer, by name.
$GLOBALS['queries']       = array(); // Every get_posts(), its arguments.
$GLOBALS['lookups']       = array(); // Every lookup of an account.
$GLOBALS['fired']         = array(); // Every do_action().
$GLOBALS['mails']         = array();
$GLOBALS['remote']        = array();
$GLOBALS['opts']          = array(); // The options table.
$GLOBALS['opt_autoload']  = array(); // Option name => the autoload it was added with.
$GLOBALS['users']         = array();
$GLOBALS['clock']         = '2026-12-05 09:30:00';
$GLOBALS['suite_clock']   = time(); // The real clock, taken once: the lists' dates the hold reads come from it.
$GLOBALS['request']       = 'front'; // The kind of request the suite plays: `front`, `admin` or `cron`.
$GLOBALS['option_reads']  = array(); // Every get_option(), by name.
$GLOBALS['contexts']      = array(); // Every _x(): the words => what a translator is told of them.
$GLOBALS['filter_calls']  = array(); // Every apply_filters(), by hook: how often.
$GLOBALS['primes']        = array(); // Every _prime_post_caches(): the IDs and its two switches.
$GLOBALS['primed']        = array(); // The posts whose rows and meta the request holds: post ID => true.
$GLOBALS['unprimed']      = array(); // The posts read one by one while a check watches: "type:ID" => true.
$GLOBALS['watch_reads']   = false;
$GLOBALS['in_query']      = false;
$GLOBALS['umeta']         = array(); // The accounts' meta: account => key => rows.
$GLOBALS['caps']          = array(); // What each account may do: account => capability => true.
$GLOBALS['current_user']  = 9;       // The Administrator who runs WordPress's tools.
$GLOBALS['attachment_fails'] = array(); // Attachments whose delete the suite plants to fail.
$GLOBALS['private_files'] = array(); // The private store's files: path => bytes.
$GLOBALS['in_batch']      = false;   // Whether the views' batch is running, so a write can say it ran inside it.
$GLOBALS['refuse_update'] = array(); // Posts whose update the suite plants to fail.
$GLOBALS['refuse_calls']  = array(); // Writes the suite plants to be refused once each, as "<writer> <first argument>".
$GLOBALS['refuse_now']    = false;   // Whether the write being made is refused.
$GLOBALS['sweep']         = null;    // A sweep: its mode (kill or refuse), the write it acts at, and the writes so far.
$GLOBALS['opt_cache']     = array(); // The request's own copies of options, which get_option() answers before the table.
$GLOBALS['notoptions']    = array(); // The options the request found absent.
$GLOBALS['before_sreg_lock'] = null; // A registration lock's name and another request, played once in the moment before it is taken.
$GLOBALS['before_let_go']    = null; // A lock's name and another request, played once in the moment before it is let go.
$GLOBALS['delete_keeps']  = array(); // Posts whose delete answers the post and leaves it there, once each.
$GLOBALS['meta_copy']     = array(); // The request's own copies of post meta, which get_post_meta() answers before the table.
$GLOBALS['post_copy']     = array(); // The request's own copies of posts, which get_post() answers before the table.
$GLOBALS['opt_ids']       = array(); // Option name => its row ID, given when first seen.
$GLOBALS['qcache_on']     = false;   // Whether a query keeps its answer for the request, as WordPress 6.1 and later does.
$GLOBALS['qcache']        = array(); // Those answers: the query's arguments and the posts' last change => the answer.
$GLOBALS['last_changed']  = 0;       // Moves with every post and post meta write of this request, as `last_changed` does.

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
	public $ID            = 0;
	public $post_type     = 'post';
	public $post_status   = 'draft';
	public $post_title    = '';
	public $post_name     = '';
	public $post_author   = '0';
	public $post_content  = '';
	public $post_date     = '';
	public $post_date_gmt = '';
	public $post_modified_gmt = '';
}

/** A request stopped in the middle of the eraser's work: an Error, which no `catch ( Exception )` takes. */
class WPCPM_Test_Kill extends Error {}

/**
 * Every call a class makes to a writer, by name, so a check can say none was made. Each is also a sweep's point: a
 * sweep counts the writes, and at its own one (by its place, or by the writer and its first one or two arguments, a
 * post's update by its ID) either stops the request there (the `finally` blocks let their locks go, as a lock's time
 * running out would), has that write refused, written nowhere, as a filter or the database can refuse one, or plays
 * another request in the moment before it; a sweep that `skip`s passes that many of its writes by first. A write the
 * suite planted to be refused, named the same way, is refused once.
 */
function wpcpm_test_call( $name, $args ) {
	$GLOBALS['calls'][] = array( $name, $args, ! empty( $GLOBALS['in_batch'] ) );
	$first              = is_array( $args ) && isset( $args[0] ) && is_scalar( $args[0] ) ? (string) $args[0] : '';
	$first              = '' === $first && is_array( $args ) && isset( $args['ID'] ) && is_scalar( $args['ID'] ) ? (string) $args['ID'] : $first;
	$second             = is_array( $args ) && isset( $args[1] ) && is_scalar( $args[1] ) ? (string) $args[1] : '';
	$names              = array( $name . ' ' . $first, $name . ' ' . $first . ' ' . $second );

	foreach ( $names as $named ) {
		$planted = array_search( $named, $GLOBALS['refuse_calls'], true );

		if ( false !== $planted ) {
			unset( $GLOBALS['refuse_calls'][ $planted ] );
			$GLOBALS['refuse_now'] = true;

			break;
		}
	}

	if ( ! is_array( $GLOBALS['sweep'] ) || empty( $GLOBALS['sweep']['armed'] ) ) {
		return;
	}

	$GLOBALS['sweep']['log'][] = $names[1];
	$at                        = $GLOBALS['sweep']['at'];

	if ( is_int( $at ) ? count( $GLOBALS['sweep']['log'] ) !== $at : ! in_array( $at, $names, true ) ) {
		return;
	}

	if ( ! empty( $GLOBALS['sweep']['skip'] ) ) {
		--$GLOBALS['sweep']['skip'];

		return;
	}

	if ( 'kill' === $GLOBALS['sweep']['mode'] ) {
		$GLOBALS['sweep']['armed'] = false;

		throw new WPCPM_Test_Kill( $name );
	}

	if ( 'call' === $GLOBALS['sweep']['mode'] ) {
		$GLOBALS['sweep']['armed'] = false;
		call_user_func( $GLOBALS['sweep']['call'] );

		return;
	}

	$GLOBALS['refuse_now'] = true;
}

/** Whether the write just recorded is refused: once, for that write. */
function wpcpm_test_refused() {
	$refused               = ! empty( $GLOBALS['refuse_now'] );
	$GLOBALS['refuse_now'] = false;

	return $refused;
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

// A word with its context, which is kept, so a check can read what a translator is told of it.
function _x( $text, $context, $domain = null ) {
	$GLOBALS['contexts'][ $text ] = $context;

	return $text;
}

// The Students columns' names pass a filter. The suite renames the tutor's address column there, so the name a
// site's own writers keep that column under is told from the fill's name for it.
function apply_filters( $hook, $value, ...$args ) {
	$GLOBALS['filter_calls'][ $hook ] = ( isset( $GLOBALS['filter_calls'][ $hook ] ) ? $GLOBALS['filter_calls'][ $hook ] : 0 ) + 1;

	if ( 'wpcpm_mentors_fields' === $hook && is_array( $value ) ) {
		$value['student_tutor_email'] = 'Tutor email, renamed';
	}

	return $value;
}

function is_admin() {
	return 'admin' === $GLOBALS['request'];
}

function wp_doing_cron() {
	return 'cron' === $GLOBALS['request'];
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( (string) $text, $quote_style );
}

// As core's: a script or a style goes with what it holds, every other tag alone, and the space around what is left.
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );

	return trim( strip_tags( (string) $text ) );
}

function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['filters'][] = array( $hook, $callback );
}

function do_action( $hook, ...$args ) {
	$GLOBALS['fired'][] = $hook;
}

function register_post_type( $type, $args ) {}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

/** The statuses a query knows: WordPress's own, and those registered so far in this request. */
function wpcpm_test_registered_statuses() {
	return array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
}

// Core reads the meta of a list of posts in one go, and so does its priming of posts with their meta: each is kept
// here as what the request holds from then on, and the priming's own arguments are recorded.
function update_meta_cache( $type, $ids ) {
	foreach ( (array) $ids as $id ) {
		$GLOBALS['primed'][ (int) $id ] = true;
	}
}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {
	$GLOBALS['primes'][] = array( array_map( 'intval', (array) $ids ), $update_term_cache, $update_meta_cache );

	foreach ( (array) $ids as $id ) {
		$GLOBALS['primed'][ (int) $id ] = true;
	}
}

/**
 * A post read by itself: while a check watches, one the request does not hold yet is recorded, since on a site it is
 * a query of its own. What the query stand-in reads to find its posts is the query's, and not counted.
 */
function wpcpm_test_read( $id ) {
	$id = (int) $id;

	if ( empty( $GLOBALS['watch_reads'] ) || ! empty( $GLOBALS['in_query'] ) || isset( $GLOBALS['primed'][ $id ] ) || ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return;
	}

	$GLOBALS['unprimed'][ $GLOBALS['posts'][ $id ]->post_type . ':' . $id ] = true;
}

// The object cache, as far as the options and post meta reach it: an option's own copy, the list of options found
// absent, and a post's copy of its meta.
function wp_cache_delete( $key, $group = '' ) {
	if ( 'options' === $group ) {
		unset( $GLOBALS['opt_cache'][ $key ] );
	}

	if ( 'post_meta' === $group ) {
		unset( $GLOBALS['meta_copy'][ (int) $key ] );
	}

	if ( 'posts' === $group ) {
		unset( $GLOBALS['post_copy'][ (int) $key ] );
	}

	return true;
}

function wp_cache_get( $key, $group = '', $force = false ) {
	if ( 'options' !== $group ) {
		return false;
	}

	if ( 'notoptions' === $key ) {
		return $GLOBALS['notoptions'];
	}

	return array_key_exists( $key, $GLOBALS['opt_cache'] ) ? $GLOBALS['opt_cache'][ $key ] : false;
}

function wp_cache_set( $key, $value, $group = '' ) {
	if ( 'options' === $group && 'notoptions' === $key ) {
		$GLOBALS['notoptions'] = is_array( $value ) ? $value : array();
	} elseif ( 'options' === $group ) {
		$GLOBALS['opt_cache'][ $key ] = $value;
	}

	return true;
}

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
	return '2026-12-05 09:30';
}

function current_time( $type, $gmt = false ) {
	return $GLOBALS['clock'];
}

// The site's zone, two hours ahead, so a check sees a time is read in UTC and not on the site's clock.
function get_date_from_gmt( $date, $format = 'Y-m-d H:i:s' ) {
	return gmdate( $format, strtotime( $date . ' UTC' ) + 2 * 3600 );
}

// A post's time: its own UTC date when it was written with one (a note), else a second per ID after a fixed start,
// so the rows written one after another are in order.
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	$post = is_object( $post ) ? $post : get_post( $post );

	if ( $post && '' !== $post->post_date_gmt ) {
		return strtotime( $post->post_date_gmt . ' UTC' );
	}

	return 1764000000 + (int) ( $post ? $post->ID : 0 );
}

function wp_hash( $data, $scheme = 'auth' ) {
	return hash_hmac( 'md5', (string) $data, 'the-suite-salt' );
}

function is_email( $email ) {
	return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

// A real slash and unslash pair, as core's: core unslashes post meta and a post's fields on the way in.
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

	if ( wpcpm_test_refused() ) {
		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	++$GLOBALS['last_changed'];

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content', 'post_date', 'post_date_gmt' ) as $field ) {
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
	wpcpm_test_call( 'wp_update_post', $postarr );

	if ( wpcpm_test_refused() ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}

	++$GLOBALS['last_changed'];

	$postarr = wp_unslash( $postarr );
	$id      = (int) ( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}

	// A write the database refuses, as the suite plants it for one post.
	if ( in_array( $id, $GLOBALS['refuse_update'], true ) ) {
		return $wp_error ? new WP_Error( 'db_update_error', 'refused' ) : 0;
	}

	foreach ( array( 'post_title', 'post_status', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = $postarr[ $field ];
		}
	}

	if ( isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ $id ]->post_author = (string) (int) $postarr['post_author'];
	}

	return $id;
}

function get_post( $id ) {
	if ( is_object( $id ) ) {
		return $id;
	}

	wpcpm_test_read( $id );

	if ( isset( $GLOBALS['post_copy'][ (int) $id ] ) && isset( $GLOBALS['posts'][ (int) $id ] ) ) {
		return $GLOBALS['post_copy'][ (int) $id ];
	}

	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_status( $id ) {
	$post = get_post( $id );

	return $post ? $post->post_status : false;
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

// One row per value, as the meta table keeps them: single answers the first row, or '' for none. The request's copy
// of a post's meta answers first, but not inside a query, which reads the table.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	wpcpm_test_read( $id );

	if ( empty( $GLOBALS['in_query'] ) && isset( $GLOBALS['meta_copy'][ (int) $id ][ $key ] ) ) {
		$rows = $GLOBALS['meta_copy'][ (int) $id ][ $key ];
	} else {
		$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	}

	if ( $single ) {
		$value = empty( $rows ) ? '' : $rows[0];
		if ( empty( $GLOBALS['in_query'] ) && isset( $GLOBALS['meta_snapshot'] ) && is_callable( $GLOBALS['meta_snapshot'] ) ) {
			call_user_func( $GLOBALS['meta_snapshot'], (int) $id, (string) $key, $value );
		}
		return $value;
	}

	return $rows;
}

function update_post_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_post_meta', array( $id, $key ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	++$GLOBALS['last_changed'];

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( array() === $rows ) {
		$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
		unset( $GLOBALS['meta_copy'][ (int) $id ] );
		return true;
	}

	$set = array_fill( 0, count( $rows ), $value );

	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	unset( $GLOBALS['meta_copy'][ (int) $id ] );

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_call( 'add_post_meta', array( $id, $key ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}

	++$GLOBALS['last_changed'];

	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	unset( $GLOBALS['meta_copy'][ (int) $id ] );

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_post_meta', array( $id, $key ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	if ( ! empty( $GLOBALS['before_meta_delete'] ) && is_callable( $GLOBALS['before_meta_delete'] ) ) {
		call_user_func( $GLOBALS['before_meta_delete'], (int) $id, (string) $key );
	}

	++$GLOBALS['last_changed'];

	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	// The table keeps text: a number given to compare with is compared as the text it is stored as.
	$value = is_int( $value ) || is_float( $value ) ? (string) $value : $value;

	if ( $had && '' !== $value && null !== $value ) {
		$kept = array_values( array_filter( $GLOBALS['pmeta'][ (int) $id ][ $key ], static function ( $row ) use ( $value ) { return $row !== $value; } ) );
		$had  = count( $kept ) < count( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

		if ( array() === $kept ) {
			unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
		} else {
			$GLOBALS['pmeta'][ (int) $id ][ $key ] = $kept;
		}
	} else {
		unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	}

	if ( $had ) {
		unset( $GLOBALS['meta_copy'][ (int) $id ] );
	}

	return $had;
}

function wp_delete_post( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_post', array( $id, $force ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	// A delete that answers the post, as core answers one it deleted, while the post is still there: once.
	if ( isset( $GLOBALS['delete_keeps'][ (int) $id ] ) ) {
		unset( $GLOBALS['delete_keeps'][ (int) $id ] );

		return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
	}

	++$GLOBALS['last_changed'];

	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );
	return true;
}

// The options, as core keeps them: add_option() writes only a name that is not there, and says so. A request answers
// its own copy of an option first (`opt_cache`), and an option it found absent stays absent to it (`notoptions`), until
// its cache lets go of them; its own writes keep its copy as the table holds it.
function get_option( $name, $fallback = false ) {
	$GLOBALS['option_reads'][] = $name;

	if ( array_key_exists( $name, $GLOBALS['opt_cache'] ) ) {
		return $GLOBALS['opt_cache'][ $name ];
	}

	if ( isset( $GLOBALS['notoptions'][ $name ] ) ) {
		return $fallback;
	}

	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

/** The request's copy of an option let go of after its own write: from then it reads the table. */
function wpcpm_test_forget_copy( $name ) {
	unset( $GLOBALS['opt_cache'][ $name ], $GLOBALS['notoptions'][ $name ] );
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	if ( array_key_exists( $name, $GLOBALS['opts'] ) ) {
		return false;
	}

	wpcpm_test_forget_copy( $name );
	$GLOBALS['opts'][ $name ]         = $value;
	$GLOBALS['opt_autoload'][ $name ] = $autoload;

	return true;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_call( 'update_option', array( $name ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	wpcpm_test_forget_copy( $name );
	$GLOBALS['opts'][ $name ] = $value;
	return true;
}

// As core's: true when a row was deleted, false when the option was not there.
function delete_option( $name ) {
	wpcpm_test_call( 'delete_option', array( $name ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	wpcpm_test_forget_copy( $name );
	$had = array_key_exists( $name, $GLOBALS['opts'] );
	unset( $GLOBALS['opts'][ $name ] );
	return $had;
}

// The accounts' own meta, as core keeps it: one row per value, `$single` answering the first row or ''.
function get_user_meta( $id, $key = '', $single = false ) {
	$rows = isset( $GLOBALS['umeta'][ (int) $id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ $key ] : array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

function update_user_meta( $id, $key, $value ) {
	wpcpm_test_call( 'update_user_meta', array( $id, $key ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	$GLOBALS['umeta'][ (int) $id ][ $key ] = array( wpcpm_test_as_meta( wp_unslash( $value ) ) );
	return true;
}

// As core's: true when a row was deleted, false when there was none.
function delete_user_meta( $id, $key, $value = '' ) {
	wpcpm_test_call( 'delete_user_meta', array( $id, $key ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	$had = ! empty( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['umeta'][ (int) $id ][ $key ] );
	return $had;
}

function metadata_exists( $type, $id, $key ) {
	$table = 'user' === $type ? 'umeta' : 'pmeta';

	return ! empty( $GLOBALS[ $table ][ (int) $id ][ $key ] );
}

/** What an account may do, stood in: the suite grants `upload_files` to the Administrator alone. */
function user_can( $user, $capability ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;

	return ! empty( $GLOBALS['caps'][ $id ][ $capability ] );
}

function get_current_user_id() {
	return (int) $GLOBALS['current_user'];
}

/**
 * An attachment deleted for good, stood in: the post and its meta go; one the suite plants to fail stays, and the
 * answer is false, as core's is for a delete the database refuses. Every call is recorded.
 */
function wp_delete_attachment( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_attachment', array( (int) $id, $force ) );

	if ( wpcpm_test_refused() ) {
		return false;
	}

	$post = isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;

	if ( ! $post || 'attachment' !== $post->post_type || in_array( (int) $id, $GLOBALS['attachment_fails'], true ) ) {
		return false;
	}

	unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] );

	return $post;
}

/**
 * An attachment in the Media Library: a post of its own, its author, the file it names, and its status: `private` as
 * the Student Report Card stores a picture, `inherit` as the Media Library and a sponsor's logo card store one.
 */
function wpcpm_test_attachment( $id, $author, $file, $status = 'private' ) {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = 'attachment';
	$post->post_status = $status;
	$post->post_title  = pathinfo( $file, PATHINFO_FILENAME );
	$post->post_author = (string) $author;

	$GLOBALS['posts'][ $id ]                        = $post;
	$GLOBALS['pmeta'][ $id ]['_wp_attached_file'] = array( $file );
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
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

/**
 * A value as the database compares it: without regard to letter case or accents, and with trailing spaces ignored.
 * Enough letters for the addresses of this suite.
 */
function wpcpm_test_loose( $value ) {
	$folded = strtr( (string) $value, array( 'ą' => 'a', 'Ą' => 'a', 'ę' => 'e', 'ł' => 'l', 'Ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z', 'Ź' => 'z', 'ă' => 'a', 'Î' => 'i', 'î' => 'i' ) );

	return rtrim( strtolower( $folded ), ' ' );
}

/**
 * Whether a post holds a meta query: every clause, or with `OR` one of them, a clause being a meta query of its own
 * when it names no key. A `LIKE` finds its value inside the stored one, serialized as the database keeps a list, without
 * regard to letter case; an `IN` holds when the stored value is one of a list; any other clause compares one value. Each
 * is compared as the database compares it.
 *
 * @param int   $post_id    The post.
 * @param array $meta_query The meta query.
 * @return bool
 */
function wpcpm_test_meta_holds( $post_id, array $meta_query ) {
	$any     = isset( $meta_query['relation'] ) && 'OR' === $meta_query['relation'];
	$clauses = 0;
	$held    = 0;

	foreach ( $meta_query as $clause ) {
		if ( ! is_array( $clause ) ) {
			continue;
		}

		++$clauses;

		if ( ! isset( $clause['key'] ) ) {
			$held += wpcpm_test_meta_holds( $post_id, $clause ) ? 1 : 0;

			continue;
		}

		$found   = false;
		$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
		$values  = isset( $clause['value'] ) ? $clause['value'] : '';
		$rows    = get_post_meta( $post_id, $clause['key'], false );

		if ( 'NOT EXISTS' === $compare ) {
			$found = array() === $rows;
		} else {
			foreach ( $rows as $have ) {
				if ( 'EXISTS' === $compare ) {
					$found = true;
				} elseif ( '!=' === $compare ) {
					$found = $found || ( is_scalar( $have ) && wpcpm_test_loose( $have ) !== wpcpm_test_loose( $values ) );
				} elseif ( '<=' === $compare ) {
					$found = $found || ( is_scalar( $have ) && '' !== (string) $have && (string) $have <= (string) $values );
				} elseif ( 'LIKE' === $compare ) {
					$found = $found || false !== stripos( is_array( $have ) ? serialize( $have ) : (string) $have, (string) $values );
				} elseif ( 'IN' === $compare ) {
					$found = $found || ( is_scalar( $have ) && in_array( wpcpm_test_loose( $have ), array_map( 'wpcpm_test_loose', (array) $values ), true ) );
				} elseif ( is_scalar( $have ) && wpcpm_test_loose( $have ) === wpcpm_test_loose( $values ) ) {
					$found = true;
				}
			}
		}

		$held += $found ? 1 : 0;
	}

	return 0 === $clauses || ( $any ? $held > 0 : $held === $clauses );
}

/**
 * The query, stood in: by type, by the statuses named, by author and by one meta pair or a meta query, in post ID
 * order, or newest first when the date is asked for descending. A meta value is compared as the database compares
 * it. It records every call.
 */
function get_posts( $args = array() ) {
	$GLOBALS['queries'][] = $args;

	// A query that is not told to leave its result out of the cache answers the same again while nothing of the posts
	// or their meta was written by this request, whatever another request wrote meanwhile.
	$cache_key = null;

	if ( ! empty( $GLOBALS['qcache_on'] ) && ( ! array_key_exists( 'cache_results', $args ) || false !== $args['cache_results'] ) ) {
		$cache_key = serialize( array( $args, $GLOBALS['last_changed'] ) );

		if ( isset( $GLOBALS['qcache'][ $cache_key ] ) ) {
			return $GLOBALS['qcache'][ $cache_key ];
		}
	}

	$GLOBALS['in_query'] = true;

	if ( ! empty( $GLOBALS['query_hook'] ) ) {
		$query_hook = $GLOBALS['query_hook'];
		$query_hook( $args );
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

		if ( isset( $args['author'] ) && (int) $post->post_author !== (int) $args['author'] ) {
			continue;
		}

		if ( isset( $args['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $args['author__in'] ), true ) ) {
			continue;
		}

		if ( isset( $args['title'] ) && wpcpm_test_loose( $post->post_title ) !== wpcpm_test_loose( $args['title'] ) ) {
			continue;
		}

		if ( isset( $args['date_query'] ) && is_array( $args['date_query'] ) ) {
			$date_ok = true;

			foreach ( $args['date_query'] as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}

				$column = isset( $clause['column'] ) ? (string) $clause['column'] : 'post_date';
				$have   = isset( $post->$column ) ? (string) $post->$column : '';

				if ( isset( $clause['before'] ) ) {
					$before    = (string) $clause['before'];
					$inclusive = ! empty( $clause['inclusive'] );

					if ( '' === $have || '0000-00-00 00:00:00' === $have || ( $inclusive ? $have > $before : $have >= $before ) ) {
						$date_ok = false;
						break;
					}
				}
			}

			if ( ! $date_ok ) {
				continue;
			}
		}

		if ( ! wpcpm_test_meta_holds( $post->ID, isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$want  = (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' );
			$match = false;

			foreach ( get_post_meta( $post->ID, $args['meta_key'], false ) as $have ) {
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

	$newest_first = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && 'DESC' === ( isset( $args['orderby']['date'] ) ? $args['orderby']['date'] : '' );

	usort(
		$out,
		static function ( $a, $b ) use ( $newest_first ) {
			return $newest_first ? $b->ID - $a->ID : $a->ID - $b->ID;
		}
	);

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$out = array_slice( $out, 0, (int) $args['numberposts'] );
	}

	$GLOBALS['in_query'] = false;

	if ( 'ids' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ) {
		$out = array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);

		if ( null !== $cache_key ) {
			$GLOBALS['qcache'][ $cache_key ] = $out;
		}

		return $out;
	}

	// A query for whole posts reads them and their meta in one go, as WP_Query does.
	foreach ( $out as $post ) {
		$GLOBALS['primed'][ $post->ID ] = true;
	}

	if ( null !== $cache_key ) {
		$GLOBALS['qcache'][ $cache_key ] = $out;
	}

	return $out;
}

/** The accounts, stood in: an ID, an address and a name each. An address is found as the database finds it. */
function wpcpm_test_user( $id, $email, $name ) {
	$GLOBALS['users'][ $id ] = (object) array(
		'ID'           => $id,
		'user_email'   => $email,
		'user_login'   => 'account' . $id,
		'display_name' => $name,
	);
}

function get_userdata( $id ) {
	$GLOBALS['lookups'][] = array( 'id', $id );

	return is_numeric( $id ) && isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
}

function get_user_by( $field, $value ) {
	$GLOBALS['lookups'][] = array( $field, $value );

	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && wpcpm_test_loose( $user->user_email ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}

		if ( 'id' === $field && $user->ID === (int) $value ) {
			return $user;
		}

		if ( 'login' === $field && wpcpm_test_loose( $user->user_login ) === wpcpm_test_loose( $value ) ) {
			return $user;
		}
	}

	return false;
}

function get_users( $args = array() ) {
	$out = array();

	foreach ( $GLOBALS['users'] as $user ) {
		if ( isset( $args['meta_key'] ) && ! metadata_exists( 'user', $user->ID, $args['meta_key'] ) ) {
			continue;
		}

		$out[] = 'ID' === ( isset( $args['fields'] ) ? $args['fields'] : '' ) ? $user->ID : $user;
	}

	return $out;
}

function wp_next_scheduled( $hook, $args = array() ) {
	return false;
}

function wp_schedule_single_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	return true;
}

/** The live tracks, stood in: one track, by its status. */
class WPCPM_Tracks {
	public static function live() {
		return array(
			'In Track A' => array(
				'key'   => 'track-a',
				'label' => 'Track A',
			),
		);
	}
}

/** The institutions index, stood in: one school. */
class WPCPM_Institutions_Index {
	public static function row( $record_id ) {
		return 'recSCH00000000001' === $record_id ? array( 'name' => 'School A' ) : null;
	}
}

/** The registration form's questions, stood in: the label of each question the suite's registrations answer but one. */
class WPCPM_Student_Registration_Form {
	public static function fields() {
		return array(
			'name'        => array( 'label' => 'Full Name' ),
			'email'       => array( 'label' => 'Email' ),
			'institution' => array( 'label' => 'Educational Institution' ),
			'study'       => array( 'label' => 'Department / Area of Study' ),
			'tutor'       => array( 'label' => 'Tutor Name' ),
			'tutor_email' => array( 'label' => 'Your tutor\'s email address' ),
			'languages'   => array( 'label' => 'Languages' ),
			'access'      => array( 'label' => 'Accessibility needs' ),
		);
	}
}

/** The mentor application form's questions, stood in: the label of each question the suite's applications answer but one. */
class WPCPM_Mentor_Application_Form {
	public static function fields() {
		return array(
			'name'      => array( 'label' => 'Full name' ),
			'email'     => array( 'label' => 'Email' ),
			'profile'   => array( 'label' => 'WordPress.org profile URL' ),
			'country'   => array( 'label' => 'Country' ),
			'teacher'   => array( 'label' => 'Are you a teacher from a WordPress Credits participating institution?' ),
			'gpl'       => array( 'label' => 'Compliance declaration' ),
			'languages' => array( 'label' => 'Languages' ),
		);
	}
}

/** The mode, stood in: on or off, and how often it was asked. */
class WPCPM_People {
	public static $on    = false;
	public static $asked = 0;

	public static function on_site() {
		++self::$asked;

		return self::$on;
	}
}

/**
 * The freeze, stood in: never frozen to a page that asks `holds()`, and how often it was asked. A loop's fresh read
 * (`holds_fresh()`) answers what the suite planted for it, one answer a read, in turn, and "not frozen" once they run
 * out; it counts its reads apart.
 */
class WPCPM_People_Freeze {
	public static $asked = 0;
	public static $fresh = array();
	public static $fresh_asked = 0;
	public static $on_fresh = array();

	public static function holds() {
		++self::$asked;

		return false;
	}

	public static function holds_fresh() {
		++self::$fresh_asked;

		// Another request, played in the moment of a fresh read: one entry a read, in turn, null for none.
		if ( array() !== self::$on_fresh ) {
			$play = array_shift( self::$on_fresh );

			if ( is_callable( $play ) ) {
				call_user_func( $play );
			}
		}

		return array() !== self::$fresh ? (bool) array_shift( self::$fresh ) : false;
	}

	public static function card_line( $user = null ) {
		return 'The program\'s records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00 UTC.';
	}
}

/** The views, stood in: the batch the eraser's work runs in, counted, and whether a write ran inside it; rebuild_person() recorded. */
class WPCPM_People_Views {
	public static $batches = 0;
	public static $rebuilt = array();

	public static function batch( callable $work ) {
		++self::$batches;
		$GLOBALS['in_batch'] = true;

		try {
			return $work();
		} finally {
			$GLOBALS['in_batch'] = false;
		}
	}

	public static function rebuild_person( $key, array $before = array() ) {
		self::$rebuilt[] = array( $key, $before );

		return true;
	}

	/** An account's keys as far as a call's writers ask them: the key of its first live enrollment, in by_person()'s order. */
	public static function account_keys_for( $user_id, $profiles = true ) {
		foreach ( WPCPM_Enrollments::by_person( $user_id ) as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] ) {
				return array( 'wpcpm_student_record_id' => $record['key'] );
			}
		}

		return array();
	}
}

if ( ! class_exists( 'WPCPM_People_Switch' ) ) {
	/** The switch's time, stood in when the switch class is not loaded. */
	class WPCPM_People_Switch {
		public static $at = 1798423200;

		public static function switched_at(): int {
			return self::$at;
		}
	}
}

/** The private store, stood in: its files by path, and a file it is told to forget goes, or stays when planted to. */
class WPCPM_Private_Files {
	const EXTENSIONS = array( 'pdf', 'png', 'jpg', 'webp' );

	public static $refuse = array();

	public static function store( $bytes, $extension = 'pdf' ) {
		$path                              = 'people/2026/fetched-' . ( count( $GLOBALS['private_files'] ) + 1 ) . '.bin';
		$GLOBALS['private_files'][ $path ] = (string) $bytes;

		return array(
			'path'   => $path,
			'sha256' => hash( 'sha256', (string) $bytes ),
			'size'   => strlen( (string) $bytes ),
		);
	}

	public static function forget( $relative ) {
		wpcpm_test_call( 'forget', array( $relative ) );

		if ( wpcpm_test_refused() ) {
			return false;
		}

		if ( in_array( $relative, self::$refuse, true ) ) {
			return false;
		}

		unset( $GLOBALS['private_files'][ $relative ] );

		return true;
	}
}

require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/stubs/erasure-mark.php';

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

/** An option's row ID, given when the suite first sees its name, so "oldest first" can be read by it. */
function wpcpm_test_opt_id( $name ) {
	if ( ! isset( $GLOBALS['opt_ids'][ $name ] ) ) {
		$GLOBALS['opt_ids'][ $name ] = count( $GLOBALS['opt_ids'] ) + 1;
	}

	return $GLOBALS['opt_ids'][ $name ];
}

/**
 * The wpdb of the lock, and beside it the statements of the mentors' teller that the eraser sends through it: every row
 * that owes a mentor a telling, read in pages by row ID as the teller reads them, and one such row deleted only while it
 * holds the value read (a write, which a sweep counts and can refuse). A check can play another request in the moment
 * before the registration lock of one name is taken (`$GLOBALS['before_sreg_lock']`, run once), or before a lock of one
 * name is let go (`$GLOBALS['before_let_go']`, run once). The one statement the eraser sent of its own before (the
 * history rows of one kind whose words hold a text) is still answered, so a check can say it is sent no more.
 */
class WPCPM_Test_Privacy_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $posts    = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $users    = 'wp_users';
	public $usermeta = 'wp_usermeta';

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function query( $sql ) {
		$q = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( is_array( $GLOBALS['before_sreg_lock'] ) && 0 === strpos( (string) $sql, "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES ('" . $GLOBALS['before_sreg_lock'][0] . "'" ) ) {
			$play                        = $GLOBALS['before_sreg_lock'][1];
			$GLOBALS['before_sreg_lock'] = null;
			$play();
		}

		if ( is_array( $GLOBALS['before_let_go'] ) && 0 === strpos( (string) $sql, "DELETE FROM wp_options WHERE option_name = '" . $GLOBALS['before_let_go'][0] . "'" ) ) {
			$play                     = $GLOBALS['before_let_go'][1];
			$GLOBALS['before_let_go'] = null;
			$play();
		}

		if ( preg_match( '/^DELETE FROM wp_options WHERE option_name = ' . $q . ' AND option_value = ' . $q . '$/', (string) $sql, $m ) && 0 === strpos( stripslashes( $m[1] ), 'wpcpm_people_mentee_owed_' ) ) {
			$this->statements[] = (string) $sql;
			$name               = stripslashes( $m[1] );

			wpcpm_test_call( 'drop_owed', array( $name ) );

			if ( wpcpm_test_refused() || ! array_key_exists( $name, $GLOBALS['opts'] ) || serialize( $GLOBALS['opts'][ $name ] ) !== stripslashes( $m[2] ) ) {
				return 0;
			}

			unset( $GLOBALS['opts'][ $name ] );

			return 1;
		}

		return parent::query( $sql );
	}

	public function get_results( $sql, $output = null ) {
		$q = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( preg_match( '/^SELECT option_id, option_name, option_value FROM wp_options WHERE option_name LIKE ' . $q . ' AND option_id > (\d+) ORDER BY option_id ASC LIMIT (\d+)$/', (string) $sql, $m ) ) {
			$this->statements[] = (string) $sql;

			$prefix = str_replace( array( '\\%', '\\_', '\\\\' ), array( '%', '_', '\\' ), substr( stripslashes( $m[1] ), 0, -1 ) );
			$found  = array();

			foreach ( $GLOBALS['opts'] as $name => $value ) {
				if ( 0 === strpos( (string) $name, $prefix ) && wpcpm_test_opt_id( $name ) > (int) $m[2] ) {
					$found[ wpcpm_test_opt_id( $name ) ] = array(
						'option_id'    => (string) wpcpm_test_opt_id( $name ),
						'option_name'  => (string) $name,
						'option_value' => is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value,
					);
				}
			}

			ksort( $found );

			return array_slice( array_values( $found ), 0, (int) $m[3] );
		}

		$this->unmodeled[] = (string) $sql;

		return array();
	}

	public function get_col( $sql ) {
		$q = "'((?:[^'\\\\]|\\\\.)*)'";

		if ( preg_match( '/^SELECT p\.ID FROM wp_posts AS p INNER JOIN wp_postmeta AS m ON m\.post_id = p\.ID WHERE p\.post_type = ' . $q . ' AND m\.meta_key = ' . $q . ' AND m\.meta_value = ' . $q . ' AND p\.post_content LIKE ' . $q . ' ORDER BY p\.ID ASC$/', (string) $sql, $m ) ) {
			$this->statements[] = (string) $sql;

			$like = stripslashes( $m[4] );
			$text = str_replace( array( '\\%', '\\_', '\\\\' ), array( '%', '_', '\\' ), substr( $like, 1, -1 ) );
			$ids  = array();

			foreach ( $GLOBALS['posts'] as $post ) {
				if ( $post->post_type === stripslashes( $m[1] ) && wpcpm_test_loose( get_post_meta( $post->ID, stripslashes( $m[2] ), true ) ) === wpcpm_test_loose( stripslashes( $m[3] ) ) && false !== mb_stripos( wpcpm_test_loose( $post->post_content ), wpcpm_test_loose( $text ) ) ) {
					$ids[] = (string) $post->ID;
				}
			}

			sort( $ids );

			return $ids;
		}

		$this->unmodeled[] = (string) $sql;

		return array();
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Privacy_Wpdb();

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
// Read for the names they define and nothing else: the Students columns, the answers a registration carries, and the
// fill's columns and its certificate code prefix.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
// Read for the names they define and nothing else: what an account keeps of a person, the fill's registry of the files
// it stored, and the rows that owe a mentor a telling.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-accounts.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';
// A mentor's notes and calls, called through their public methods and constants.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';
// A mentor's applications and a school's import lists, called through their public methods and constants.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
// The creation of a list's students: its stamp of the day a list was confirmed is read by the erasure's rule for a stale list.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-create.php';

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

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

// The removed status is registered at `init` on a site; here by the real call, so a query that names it finds it.
WPCPM_Enrollments::register_post_status();

/** What a fixture's writer answered, or the suite stops: a refused fixture would make every check after it a lie. */
function made( $answer, $what ) {
	if ( $answer instanceof WP_Error ) {
		echo "  FIXTURE REFUSED: {$what}: " . $answer->get_error_code() . ' ' . $answer->get_error_message() . "\n";
		exit( 1 );
	}

	return $answer;
}

/** An enrollment made by the store, with the fields given over the plain ones. */
function enroll( $key, $user_id, $email, $name, array $over = array(), $actor = 0 ) {
	$fields = array_merge(
		array(
			'key'     => $key,
			'user_id' => $user_id,
			'name'    => $name,
			'email'   => $email,
			'track'   => 'track-a',
			'state'   => 'graduated',
		),
		$over
	);

	if ( ! WPCPM_Enrollment_States::is_current( $fields['state'] ) && ! isset( $fields['closed_from'] ) ) {
		$fields['closed_from'] = 'spam' === $fields['state'] ? 'registered' : 'enrolled';
	}

	return made( WPCPM_Enrollments::insert( $fields, $actor, $actor > 0 ? 'manager' : 'system', $actor > 0 ? 'administrator' : '' ), 'the enrollment ' . $key );
}

/** A mentor record made by the store. */
function mentor( $key, $user_id, $email, $name, array $over = array() ) {
	return made(
		WPCPM_Mentor_Records::insert(
			array_merge(
				array(
					'key'     => $key,
					'user_id' => $user_id,
					'state'   => 'active',
					'name'    => $name,
					'email'   => $email,
				),
				$over
			),
			0,
			'system',
			'activation'
		),
		'the mentor record ' . $key
	);
}

/** A history row written through the audit, as a writer of another class writes one. */
function history_row( $key, $kind, $message, array $data = array(), $actor = 0 ) {
	$mentor = 'mentor_rec_changed' === $kind;
	$entry  = array(
		'kind'     => $kind,
		'subject'  => $key,
		'actor'    => $actor,
		'ground'   => $actor > 0 ? 'manager' : 'system',
		'evidence' => 'live',
		'message'  => $message,
		'data'     => $data,
	);

	$entry[ $mentor ? 'mentor_rec' : 'enrollment' ] = $key;

	return made( $mentor ? WPCPM_Institution_Audit::record_mentor_rec( $entry ) : WPCPM_Institution_Audit::record_enrollment( $entry ), 'a history row of ' . $key );
}

/** Every page of a person's export, one call after another, as WordPress asks for them. */
function export_all( $email ) {
	$items = array();
	$pages = 0;

	do {
		++$pages;
		$answer = WPCPM_People_Privacy::export( $email, $pages );
		$items  = array_merge( $items, $answer['data'] );
	} while ( ! $answer['done'] && $pages < 20 );

	return array(
		'items' => $items,
		'pages' => $pages,
	);
}

/** An item's data as "name: value" lines, in order. */
function lines( array $item ) {
	return array_map(
		static function ( $row ) {
			return $row['name'] . ': ' . $row['value'];
		},
		$item['data']
	);
}

/** The items of one group, in order. */
function of_group( array $items, $group ) {
	return array_values(
		array_filter(
			$items,
			static function ( $item ) use ( $group ) {
				return $item['group_id'] === $group;
			}
		)
	);
}

/** One item by its ID, or an empty item. */
function item_of( array $items, $item_id ) {
	foreach ( $items as $item ) {
		if ( $item['item_id'] === $item_id ) {
			return $item;
		}
	}

	return array(
		'group_id'    => '',
		'group_label' => '',
		'item_id'     => '',
		'data'        => array(),
	);
}

/** The "What" of each history item about a key, in order. */
function whats( array $items, $key ) {
	$out = array();

	foreach ( of_group( $items, 'wpcpm-people-history' ) as $item ) {
		$row = array_column( $item['data'], 'value', 'name' );

		if ( isset( $row['About'] ) && $row['About'] === $key ) {
			// As the page shows it: WordPress prints the value, which is escaped for it.
			$out[] = isset( $row['What'] ) ? html_entity_decode( $row['What'], ENT_QUOTES, 'UTF-8' ) : '';
		}
	}

	return $out;
}

/** The "Note" of each history item that has one, in order, as the page shows it. */
function row_notes( array $items ) {
	$out = array();

	foreach ( of_group( $items, 'wpcpm-people-history' ) as $item ) {
		$row = array_column( $item['data'], 'value', 'name' );

		if ( isset( $row['Note'] ) ) {
			$out[] = html_entity_decode( $row['Note'], ENT_QUOTES, 'UTF-8' );
		}
	}

	return $out;
}

/** The history item whose "What" is a sentence, the first of them, or an empty item. */
function item_saying( array $items, $sentence ) {
	foreach ( of_group( $items, 'wpcpm-people-history' ) as $item ) {
		$row = array_column( $item['data'], 'value', 'name' );

		if ( isset( $row['What'] ) && html_entity_decode( $row['What'], ENT_QUOTES, 'UTF-8' ) === $sentence ) {
			return $item;
		}
	}

	return item_of( array(), '' );
}

/** Everything an answer holds, as one text, for a search. */
function all_text( array $items ) {
	return (string) json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/** Which of some texts an answer holds. */
function held( array $items, array $needles ) {
	$text = all_text( $items );

	return array_values(
		array_filter(
			$needles,
			static function ( $needle ) use ( $text ) {
				return false !== strpos( $text, $needle );
			}
		)
	);
}

/** The calls of a writer since the calls were last cleared, by name. */
function writes() {
	return array_values( array_unique( array_column( $GLOBALS['calls'], 0 ) ) );
}

/** Every store the stand-ins keep, as one value: the posts, their meta, the options, the accounts and their meta. */
function wpcpm_test_world() {
	return serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['opts'], $GLOBALS['opt_autoload'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['caps'], $GLOBALS['private_files'], isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100 ) );
}

/**
 * Every store as `wpcpm_test_world()` has it, with the times the code stamps from the clock as it runs set apart: the
 * deletion log's time and the time a registration was queued and settled. Two worlds built a second apart compare by
 * what they hold, not by when they were made.
 */
function wpcpm_test_world_steady() {
	$world = unserialize( wpcpm_test_world() );

	foreach ( $world[2][ WPCPM_Mentor_Application::OPT_LOG ] ?? array() as $index => $entry ) {
		$world[2][ WPCPM_Mentor_Application::OPT_LOG ][ $index ]['at'] = 0;
	}

	foreach ( $world[1] as $post_id => $meta ) {
		foreach ( array( WPCPM_Student_Registration::META_QUEUED, WPCPM_Student_Registration::META_SETTLED ) as $key ) {
			if ( isset( $meta[ $key ] ) ) {
				$world[1][ $post_id ][ $key ] = 0;
			}
		}
	}

	return serialize( $world );
}

/** Every store put back as a world held it, and every recording cleared. */
function wpcpm_test_restore( $world ) {
	list( $GLOBALS['posts'], $GLOBALS['pmeta'], $GLOBALS['opts'], $GLOBALS['opt_autoload'], $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['caps'], $GLOBALS['private_files'], $GLOBALS['posts_next_id'] ) = unserialize( $world );

	$GLOBALS['calls']            = array();
	$GLOBALS['fired']            = array();
	$GLOBALS['queries']          = array();
	$GLOBALS['lookups']          = array();
	$GLOBALS['mails']            = array();
	$GLOBALS['remote']           = array();
	$GLOBALS['attachment_fails'] = array();
	$GLOBALS['qcache_on']        = false;
	$GLOBALS['qcache']           = array();
	$GLOBALS['refuse_update']    = array();
	$GLOBALS['refuse_calls']     = array();
	$GLOBALS['refuse_now']       = false;
	$GLOBALS['sweep']            = null;
	$GLOBALS['opt_cache']        = array();
	$GLOBALS['notoptions']       = array();
	$GLOBALS['before_sreg_lock'] = null;
	$GLOBALS['before_let_go']    = null;
	$GLOBALS['delete_keeps']     = array();
	$GLOBALS['meta_copy']        = array();
	$GLOBALS['wpdb']->statements = array();
	$GLOBALS['wpdb']->unmodeled  = array();
	WPCPM_Private_Files::$refuse = array();
	WPCPM_People_Freeze::$fresh  = array();
	WPCPM_People_Freeze::$fresh_asked = 0;
	WPCPM_People_Views::$batches = 0;
	WPCPM_People_Views::$rebuilt = array();
	WPCPM_People_Switch::$at     = 1798423200;
}

echo "=== The public face ===\n";

$reflection = new ReflectionClass( 'WPCPM_People_Privacy' );
$public     = array();

foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$public[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
}

sort( $public );

ck( 'the class is final', $reflection->isFinal(), true );
ck( 'its public methods are init(), register_exporter(), export(), register_eraser(), erase(), is_erased(), erasing(), erased_rows(), account_erased() and retain(), and for the stores\' erase carries(), each static, and no other', $public, array( 'account_erased', 'carries', 'erase', 'erased_rows', 'erasing', 'export', 'init', 'is_erased', 'register_eraser', 'register_exporter', 'retain' ) );
ck( 'retain() is callable from outside the class', is_callable( array( 'WPCPM_People_Privacy', 'retain' ) ), true );
ck( 'ID, ACCESS_DAYS and SPAM_DAYS are public, with their values', array( WPCPM_People_Privacy::ID, WPCPM_People_Privacy::ACCESS_DAYS, WPCPM_People_Privacy::SPAM_DAYS ), array( 'wpcpm-people', 90, 30 ) );
ck( 'the three are the only public constants', array_values( array_map( static function ( $constant ) { return $constant->getName(); }, array_filter( $reflection->getReflectionConstants(), static function ( $constant ) { return $constant->isPublic(); } ) ) ), array( 'ID', 'ACCESS_DAYS', 'SPAM_DAYS' ) );
ck( 'a call holds 50 items at most', $reflection->getConstant( 'PAGE' ), 50 );
ck( 'export() takes the address and the page, 1 when not given', array_map( static function ( $p ) { return $p->getName() . ( $p->isDefaultValueAvailable() ? '=' . var_export( $p->getDefaultValue(), true ) : '' ); }, ( new ReflectionMethod( 'WPCPM_People_Privacy', 'export' ) )->getParameters() ), array( 'email', 'page=1' ) );
ck( 'and so does erase()', array_map( static function ( $p ) { return $p->getName() . ( $p->isDefaultValueAvailable() ? '=' . var_export( $p->getDefaultValue(), true ) : '' ); }, ( new ReflectionMethod( 'WPCPM_People_Privacy', 'erase' ) )->getParameters() ), array( 'email', 'page=1' ) );

echo "\n=== init(): two filters, no action, and the time the tools first ran ===\n";

// A visitor's page: the filter is added, and the options table is neither read nor written.
$GLOBALS['request'] = 'front';
WPCPM_People_Privacy::init();

ck( 'two filters are added: WordPress\'s exporters, to register_exporter(), and its erasers, to register_eraser()', $GLOBALS['filters'], array( array( 'wp_privacy_personal_data_exporters', array( 'WPCPM_People_Privacy', 'register_exporter' ) ), array( 'wp_privacy_personal_data_erasers', array( 'WPCPM_People_Privacy', 'register_eraser' ) ) ) );
ck( 'and no action', $GLOBALS['hooks'], array() );
ck( 'a visitor\'s page writes no option and reads none, so it does not set the time', array( writes(), $GLOBALS['option_reads'], array_key_exists( 'wpcpm_people_tools_since', $GLOBALS['opts'] ) ), array( array(), array(), false ) );

// The admin, where WordPress's tools and the switch's guard are read: its first request writes the time.
$GLOBALS['request'] = 'admin';
$before_init        = time();
WPCPM_People_Privacy::init();
$after_init = time();
$since      = array_key_exists( 'wpcpm_people_tools_since', $GLOBALS['opts'] ) ? $GLOBALS['opts']['wpcpm_people_tools_since'] : null;

ck( 'an admin request writes wpcpm_people_tools_since: the time of that request, a whole number', is_int( $since ) && $since >= $before_init && $since <= $after_init, true );
ck( 'written with autoload off', isset( $GLOBALS['opt_autoload']['wpcpm_people_tools_since'] ) ? $GLOBALS['opt_autoload']['wpcpm_people_tools_since'] : 'not written', false );
ck( 'by add_option(), and by nothing that could write it again', writes(), array( 'add_option' ) );

// An hour later, as far as the option can tell: the stored time is an hour old when init() runs again.
$GLOBALS['opts']['wpcpm_people_tools_since'] = (int) $since - HOUR_IN_SECONDS;
$GLOBALS['calls']                            = array();
WPCPM_People_Privacy::init();

ck( 'a second admin request an hour later leaves the first time', $GLOBALS['opts']['wpcpm_people_tools_since'], (int) $since - HOUR_IN_SECONDS );
ck( 'and writes no option another way', array_values( array_diff( writes(), array( 'add_option' ) ) ), array() );

// A cron run sets it as well, on a site whose admin nobody has opened since the tools arrived.
unset( $GLOBALS['opts']['wpcpm_people_tools_since'] );
$GLOBALS['request'] = 'cron';
WPCPM_People_Privacy::init();

ck( 'a cron run sets the time too, when no request did before', isset( $GLOBALS['opts']['wpcpm_people_tools_since'] ) && is_int( $GLOBALS['opts']['wpcpm_people_tools_since'] ), true );

$GLOBALS['request']      = 'front';
$GLOBALS['option_reads'] = array();

$listed = WPCPM_People_Privacy::register_exporter(
	array(
		'another' => array(
			'exporter_friendly_name' => 'Another',
			'callback'               => 'another_export',
		),
	)
);

ck( 'register_exporter() keeps the exporters it was handed and adds its own under ID', array_keys( $listed ), array( 'another', 'wpcpm-people' ) );
ck( 'named for a person to read, and answered by export()', $listed['wpcpm-people'], array( 'exporter_friendly_name' => 'Students\' and mentors\' record', 'callback' => array( 'WPCPM_People_Privacy', 'export' ) ) );
ck( 'the callback can be called', is_callable( $listed['wpcpm-people']['callback'] ), true );

$as_came = array();

foreach ( array( 'null' => null, 'a text' => 'broken', 'false' => false, 'a number' => 7 ) as $name => $given ) {
	try {
		$as_came[ $name ] = WPCPM_People_Privacy::register_exporter( $given ) === $given;
	} catch ( \Throwable $fault ) {
		$as_came[ $name ] = get_class( $fault );
	}
}

ck( 'handed something that is no list, as another plugin\'s filter can leave it, register_exporter() gives it back as it came and does not throw', $as_came, array( 'null' => true, 'a text' => true, 'false' => true, 'a number' => true ) );

$GLOBALS['calls'] = array();
$erasers          = WPCPM_People_Privacy::register_eraser(
	array(
		'another' => array(
			'eraser_friendly_name' => 'Another',
			'callback'             => 'another_erase',
		),
	)
);

ck( 'register_eraser() keeps the erasers it was handed and adds its own under ID', array_keys( $erasers ), array( 'another', 'wpcpm-people' ) );
ck( 'named as the exporter is, and answered by erase()', $erasers['wpcpm-people'], array( 'eraser_friendly_name' => 'Students\' and mentors\' record', 'callback' => array( 'WPCPM_People_Privacy', 'erase' ) ) );

$as_came = array();

foreach ( array( 'null' => null, 'a text' => 'broken', 'false' => false, 'a number' => 7 ) as $name => $given ) {
	try {
		$as_came[ $name ] = WPCPM_People_Privacy::register_eraser( $given ) === $given;
	} catch ( \Throwable $fault ) {
		$as_came[ $name ] = get_class( $fault );
	}
}

ck( 'and register_eraser() gives back what is no list as it came, and does not throw', $as_came, array( 'null' => true, 'a text' => true, 'false' => true, 'a number' => true ) );
ck( 'registering reads and writes nothing', array( writes(), $GLOBALS['option_reads'] ), array( array(), array() ) );

echo "\n=== The people of the suite ===\n";

wpcpm_test_user( 9, 'admin.nine@example.org', 'Ana Admin' );
wpcpm_test_user( 51, 'Zdzblo@Example.org', 'Źdźbło Łąkowe' );
wpcpm_test_user( 52, 'student.b@example.org', 'Student B' );
wpcpm_test_user( 56, 'łakowe@example.org', 'Student F' );
wpcpm_test_user( 60, 'mentor.b@example.org', 'Mentor B' );
wpcpm_test_user( 61, 'mentor.e@example.org', 'Mentor E' );

$mentor_b = 'mntSITE0000000002';
$mentor_c = 'mntSITE0000000003';

mentor( $mentor_b, 60, 'mentor.b@example.org', 'Mentor B' );
mentor( $mentor_c, 0, 'mentor.c@example.org', 'Mentor C' );

// The person: account 51, whose own address is the one asked for. Their enrollment is stored at another address of
// theirs, so only the account finds it.
$e1 = 'enrSITE0000000001';
$p1 = enroll(
	$e1,
	51,
	'  Zdzblo.School@Example.org ',
	'Źdźbło Łąkowe',
	array(
		'username'     => 'zdzblo-example',
		'status'       => 'In Track A',
		'state'        => 'enrolled',
		'institution'  => 'recSCH00000000001',
		'mentor'       => $mentor_c,
		'tutor'        => array(
			'name'     => 'Tutor A',
			'email'    => 'tutor.a@example.org',
			'official' => array( 'recCONTACT0000001' ),
		),
		'start'        => '2026-10-01',
		'end'          => '2027-01-31',
		'hours'        => '12.5',
		'answers'      => array(
			'Main Contribution Team'    => 'Odpowiedź',
			'Certificate Code (Track A)' => 'CODE-MARKER-CLEAR',
			'  Certificate code (padded)' => 'CODE-MARKER-PADDED',
			'An answer left empty'      => '',
		),
		'files'        => array(
			'Screenshot of the site' => array(
				array(
					'airtable'   => 'attPICTURE0000001',
					'attachment' => 98765,
					'name'       => 'shot.png',
				),
			),
			'Final report'           => array(
				array(
					'airtable' => 'attREPORT00000001',
					'path'     => 'people/2026/0a1b2c3d.bin',
					'sha256'   => 'SHA-MARKER-0a1b2c3d',
					'size'     => 20480,
					'name'     => 'report.pdf',
				),
			),
		),
		'edited'       => '2026-11-20 08:00:00',
		// With the columns that are no answer of the person's, each under the name its writer keeps it by: the tutor's
		// address as an enrollment made on the site holds it and as the fill names that column, and the key a school's
		// import stamped the row with.
		'registration' => array(
			'Field of study' => 'Informatyka',
			'Languages'      => array( 'Polish', 'English' ),
			WPCPM_Mentors_Sync::fields()[ WPCPM_Student_Airtable_Row::ANSWERS['tutor_email'] ] => 'tutor.a@example.org',
			WPCPM_People_Fill::COLUMNS['students']['tutor_email'] => 'tutor.a@example.org',
			WPCPM_People_Fill::COLUMNS['students']['import_key'] => 'IMPORT-KEY-MARKER',
			'Certificate code (registration)' => 'CODE-MARKER-REGISTRATION',
		),
		'access'       => 'Rampă de acces',
		'graduation'   => array(
			'date'      => '2027-01-20',
			'code_date' => '2027-01-22',
			'code'      => 'CODE-MARKER-SEALED',
			'track'     => 'track-a',
		),
		'graduates_on' => '2027-02-01',
		'alumni'       => array(
			'Permanent email'          => 'zdzblo.home@example.org',
			'CERTIFICATE CODE (after)' => 'CODE-MARKER-ALUMNI',
		),
		'feedback'     => array(
			'form-1' => array(
				'answers' => array(
					'How was the first month?'    => '5',
					'Certificate code (feedback)' => 'CODE-MARKER-FEEDBACK',
				),
				'mentor'  => $mentor_b,
				'time'    => 1764100000,
			),
		),
		'help_desk'    => 'https://example.org/help/1',
		'mailed'       => array(
			'track-welcome' => array(
				'at' => 1764000000,
				'by' => 'MAILED-MARKER',
			),
		),
		'airtable'     => array(
			'students' => 'recSTUDENTS000001',
			'reports'  => 'recREPORTS0000001',
			'feedback' => '',
		),
	),
	9
);

// The history of that enrollment, each row by the writer that writes it: three changes of mentor, a row from before
// the store kept mentors by key, whose stored words name both, and the move to Dropped out.
made(
	WPCPM_Enrollments::patch(
		$p1,
		array(
			'mentor' => $mentor_b,
			'start'  => '2026-10-05',
		),
		9,
		'manager'
	),
	'the change of mentor'
);
made( WPCPM_Enrollments::patch( $p1, array( 'mentor' => '' ), 9, 'manager' ), 'the mentor taken off' );
made( WPCPM_Enrollments::patch( $p1, array( 'mentor' => $mentor_b ), 9, 'manager' ), 'the mentor set' );
history_row(
	$e1,
	'enrollment_changed',
	'Mentor changed from Mentor C to Mentor B.',
	array(
		'mentor' => array(
			'from' => $mentor_c,
			'to'   => $mentor_b,
		),
	),
	9
);
made(
	WPCPM_Enrollment_States::move(
		$e1,
		'dropped_out',
		array(
			'actor'  => 9,
			'ground' => 'manager',
			'reason' => 'Moved away',
			'note'   => 'Told us by email & "by phone"',
		)
	),
	'the move to Dropped out'
);

// The fill's stamp, as the fill keeps one beside the fields: no writer of the site takes it as a field.
update_post_meta( $p1, WPCPM_Enrollments::META_SOURCE, array( 'hash' => 'FILL-STAMP-MARKER', 'at' => 1764000000 ) );

$note_new = made( WPCPM_Person_Notes::add( $e1, 'Called on Monday', 9 ), 'the note' );
$note_old = made(
	WPCPM_Person_Notes::add(
		$e1,
		'Brought over <b>as typed</b> & "kept"',
		0,
		array(
			'author_name' => 'Ana Admin',
			'date'        => '2026-11-01 08:00:00',
			'source'      => 'airtable-notes:recSTUDENTS000001:1',
		)
	),
	'the imported note'
);

// Held by the address alone, and removed: it still holds its values.
$e2 = 'enrSITE0000000002';
$p2 = enroll( $e2, 0, 'ZDZBLO@example.org', 'Pădure Înaltă', array( 'state' => 'spam' ) );
made( WPCPM_Enrollments::remove( $e2, 9 ), 'the removal' );

// Stored at the person's address while another account holds it, as the store can hold one from before the move.
$e5 = 'enrSITE0000000005';
$p5 = enroll( $e5, 52, 'zdzblo@example.org', 'Student B', array( 'answers' => array( 'Main Contribution Team' => 'Sekret-Student-B' ) ) );
made( WPCPM_Person_Notes::add( $e5, 'A note about Student B', 9 ), 'the note about Student B' );

// Stored at the person's address, its account gone: nobody else holds it.
$e6 = 'enrSITE0000000006';
wpcpm_test_user( 77, 'departed@example.org', 'Departed Student' );
$p6 = enroll( $e6, 77, 'zdzblo@example.org', 'الواحة الخضراء' );
unset( $GLOBALS['users'][77] );

// Look-alikes, each another person's: an address the database takes for the person's, two that only look like it,
// another account's own, and one held by an account whose address the database takes for another.
$e7 = 'enrSITE0000000007';
enroll( $e7, 0, 'zdzbło@example.org', 'Student C' );
enroll( 'enrSITE0000000008', 0, 'zdzblo@example.org.example', 'Student D' );
enroll( 'enrSITE0000000009', 0, 'xzdzblo@example.org', 'Student E' );
$e10 = 'enrSITE000000000A';
$p10 = enroll( $e10, 52, 'student.b@example.org', 'Student B', array( 'state' => 'enrolled' ) );
enroll( 'enrSITE000000000B', 56, 'other.address@example.org', 'Student F' );
// And held by nobody at the look-alike of an address no account holds exactly: nobody asking by that address is
// handed them.
enroll( 'enrSITE000000000G', 0, 'łakowe@example.org', 'Student K', array( 'access' => 'Lookalike-needs-K' ) );

// The person's mentor record, at the address, with a state change that kept a note, a field changed and a note.
$m1  = 'mntSITE0000000001';
$pm1 = mentor(
	$m1,
	0,
	' Zdzblo@Example.org ',
	'架空 花子',
	array(
		'profile'     => 'https://profiles.wordpress.org/zdzblo-example/',
		'country'     => 'Poland',
		'languages'   => array( 'Polish', 'English' ),
		'expertise'   => array( 'Polyglots', 'Training' ),
		'sponsorship' => array(
			'Sponsored'                      => 'No',
			'Certificate code (sponsorship)' => 'CODE-MARKER-SPONSORSHIP',
		),
		'hours'       => '3',
		'answers'     => array(
			'Are you a teacher?'       => 'Yes',
			'Certificate code (other)' => 'CODE-MARKER-MENTOR',
		),
		'application' => 4321,
		'help_desk'   => 'https://example.org/help/2',
		'since'       => 1756684800,
		'airtable'    => 'recMENTORS0000001',
	)
);
made(
	WPCPM_Mentor_Records::set_state(
		$m1,
		'inactive',
		array(
			'actor'  => 9,
			'ground' => 'manager',
			'note'   => 'Asked for a break',
		)
	),
	'the mentor made inactive'
);
made( WPCPM_Mentor_Records::patch( $pm1, array( 'country' => 'Romania' ), 9, 'manager' ), 'the country changed' );
update_post_meta( $pm1, WPCPM_Mentor_Records::META_SOURCE, array( 'hash' => 'FILL-STAMP-MARKER', 'at' => 1764000000 ) );
$note_mentor = made( WPCPM_Person_Notes::add( $m1, 'Good with beginners', 9 ), 'the note about the mentor record' );

// Other people's mentor records: one at a look-alike address, one stored at the person's address that another
// account holds.
mentor( 'mntSITE0000000004', 0, 'zdzbło@example.org', 'Mentor D' );
mentor( 'mntSITE0000000007', 0, 'łakowe@example.org', 'Mentor K' );
$m5  = 'mntSITE0000000005';
$pm5 = mentor( $m5, 61, 'zdzblo@example.org', 'Mentor E', array( 'country' => 'Mentor-E-Country' ) );

// The registrations: the person's, written; a second of theirs filed under it, which keeps no answers; and one of a
// look-alike address.
$r1 = WPCPM_Student_Registration::store(
	array(
		'name'        => 'Źdźbło Łąkowe',
		'email'       => 'Zdzblo@Example.org',
		'institution' => 'recSCH00000000001',
		'study'       => 'Informatyka',
		'tutor'       => 'Tutor A',
		'tutor_email' => 'tutor.a@example.org',
		'languages'   => array( 'Polish', 'English' ),
		'access'      => 'Rampă de acces',
		'start'       => '2026-10-01',
		'unanswered'  => '',
	),
	'waiting',
	array( 'SIGNAL-MARKER' ),
	array(
		'sentence' => 'I agree to the Privacy Policy.',
		'url'      => 'https://example.org/privacy/',
		'policy'   => 0,
		'modified' => '',
		'at'       => 1764500000,
		'ip'       => '203.0.113.0',
		'agent'    => 'Suite Browser/1.0 (test)',
	)
);
WPCPM_Student_Registration::set_state( $r1, 'written', array( 'enrollment' => $e1, 'error' => 'OUTCOME-MARKER' ) );
// What a registration keeps beside its answers and its consent: a title and the queue's two times, each a marker.
$GLOBALS['posts'][ $r1 ]->post_title = 'TITLE-MARKER';
update_post_meta( $r1, WPCPM_Student_Registration::META_QUEUED, 1111111111 );
update_post_meta( $r1, WPCPM_Student_Registration::META_SETTLED, 1222222222 );
$r2 = WPCPM_Student_Registration::store( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org' ), 'already', array(), array(), $r1 );
$r3 = WPCPM_Student_Registration::store( array( 'name' => 'Student E', 'email' => 'xzdzblo@example.org' ), 'waiting', array(), array() );

ck( 'the fixture stands: ten enrollments, six mentor records, three registrations', array( count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_enrollment' === $p->post_type; } ) ), count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_mentor_rec' === $p->post_type; } ) ), count( array_filter( array( $r1, $r2, $r3 ) ) ) ), array( 10, 6, 3 ) );
ck( 'the removed enrollment is removed, and the store keeps its name', array( get_post_status( $p2 ), WPCPM_Enrollments::get( $p2 )['name'] ), array( 'wpcpm_removed', 'Pădure Înaltă' ) );
ck( 'the database takes the look-alike address for the person\'s, as the query stand-in does', in_array( WPCPM_Enrollments::find_by_key( $e7 ), get_posts( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => array( 'private' ), 'meta_key' => '_wpcpm_enr_email', 'meta_value' => 'zdzblo@example.org', 'fields' => 'ids' ) ), true ), true );

// The world as the fixture made it, kept for the eraser's checks at the end: each erasure starts from it.
$GLOBALS['fixture_world'] = wpcpm_test_world();

// From here on nothing may be written: every call of a writer, every action, every option is watched.
$GLOBALS['calls']   = array();
$GLOBALS['fired']   = array();
$GLOBALS['queries'] = array();
$GLOBALS['lookups'] = array();
$options_before     = serialize( $GLOBALS['opts'] );
$posts_before       = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );
WPCPM_People::$asked        = 0;
WPCPM_People_Freeze::$asked = 0;

echo "\n=== The person's export, in order ===\n";

$whole = export_all( '  ZDZBLO@example.org ' );
$items = $whole['items'];

$rows_of = static function ( $key, $mentor = false ) {
	$rows = $mentor ? WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ) : WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 );

	return array_reverse( $rows );
};

$expected_ids = array( 'wpcpm-people-enrollments-' . $e1, 'wpcpm-people-notes-' . $note_new, 'wpcpm-people-notes-' . $note_old );

foreach ( $rows_of( $e1 ) as $row ) {
	$expected_ids[] = 'wpcpm-people-history-' . $row['id'];
}

$expected_ids[] = 'wpcpm-people-enrollments-' . $e2;

foreach ( $rows_of( $e2 ) as $row ) {
	$expected_ids[] = 'wpcpm-people-history-' . $row['id'];
}

$expected_ids[] = 'wpcpm-people-enrollments-' . $e6;

foreach ( $rows_of( $e6 ) as $row ) {
	$expected_ids[] = 'wpcpm-people-history-' . $row['id'];
}

$expected_ids[] = 'wpcpm-people-enrollments-' . $p5;
$expected_ids[] = 'wpcpm-people-mentor-' . $m1;
$expected_ids[] = 'wpcpm-people-notes-' . $note_mentor;

foreach ( $rows_of( $m1, true ) as $row ) {
	$expected_ids[] = 'wpcpm-people-history-' . $row['id'];
}

$expected_ids[] = 'wpcpm-people-mentor-' . $pm5;
$expected_ids[] = 'wpcpm-people-registrations-' . $r1;
$expected_ids[] = 'wpcpm-people-registrations-' . $r2;

ck( 'the address is taken trimmed and in any letter case, and the whole fits one call', array( $whole['pages'], count( $items ) ), array( 1, count( $expected_ids ) ) );
ck( 'each enrollment, then its notes, then its history oldest first; then the mentor record, its notes and its history; then each registration', array_column( $items, 'item_id' ), $expected_ids );
ck( 'the history of the first enrollment holds its six rows, so the order above is no empty claim', count( $rows_of( $e1 ) ), 6 );
ck( 'no item twice', count( array_unique( array_column( $items, 'item_id' ) ) ), count( $items ) );
ck( 'the five groups, each by its words', array_values( array_unique( array_map( static function ( $item ) { return $item['group_id'] . ' = ' . $item['group_label']; }, $items ) ) ), array( 'wpcpm-people-enrollments = Enrollments', 'wpcpm-people-notes = Administrators\' notes', 'wpcpm-people-history = History', 'wpcpm-people-mentor = Mentor record', 'wpcpm-people-registrations = Registrations' ) );
ck( 'every item has the four parts WordPress reads, and no other', array_values( array_unique( array_map( static function ( $item ) { return implode( ',', array_keys( $item ) ); }, $items ) ) ), array( 'group_id,group_label,item_id,data' ) );
ck( 'no value is empty, and every one is a text', array_filter( $items, static function ( $item ) { foreach ( $item['data'] as $row ) { if ( array( 'name', 'value' ) !== array_keys( $row ) || ! is_string( $row['value'] ) || '' === $row['value'] || '' === $row['name'] ) { return true; } } return array() === $item['data']; } ), array() );

echo "\n=== An enrollment, word for word ===\n";

ck(
	'the enrollment the account holds: every field by its name, the track and the state and the school by their words, a file by its name alone',
	lines( item_of( $items, 'wpcpm-people-enrollments-' . $e1 ) ),
	array(
		'Reference: enrSITE0000000001',
		'Name: Źdźbło Łąkowe',
		'Email address: zdzblo.school@example.org',
		'WordPress.org username: zdzblo-example',
		'Track: Track A',
		'State: Dropped out',
		'Institution: School A',
		'Start date: 2026-10-05',
		'End date: 2027-01-31',
		'Hours: 12.5',
		'Tutor: Tutor A',
		'Answer: Main Contribution Team: Odpowiedź',
		'File: Screenshot of the site: shot.png',
		'File: Final report: report.pdf',
		'Registration: Field of study: Informatyka',
		'Registration: Languages: Polish, English',
		'After the program: Permanent email: zdzblo.home@example.org',
		'Feedback: How was the first month?: 5',
		'Reason: Moved away',
		'Accessibility needs: Rampă de acces',
		'Help desk link: https://example.org/help/1',
		'Graduation date: 2027-01-20',
		'Graduation day chosen: 2027-02-01',
		'Certificate day: 2027-01-22',
	)
);
ck(
	'the removed enrollment the address holds: its values are still stored, so they are the person\'s; a field never written is left out',
	lines( item_of( $items, 'wpcpm-people-enrollments-' . $e2 ) ),
	array(
		'Reference: enrSITE0000000002',
		'Name: Pădure Înaltă',
		'Email address: zdzblo@example.org',
		'Track: Track A',
		'State: Spam',
	)
);
ck(
	'the enrollment stored at the address whose account is gone: nobody else holds it',
	lines( item_of( $items, 'wpcpm-people-enrollments-' . $e6 ) ),
	array(
		'Reference: enrSITE0000000006',
		'Name: الواحة الخضراء',
		'Email address: zdzblo@example.org',
		'Track: Track A',
		'State: Graduated',
	)
);

// A track that is not live any more is said by its key; a school the index does not hold is not said at all, in the
// enrollment or in the registration: a school is its name, never a record ID.
$p12 = enroll( 'enrSITE000000000C', 0, 'plain.person@example.org', 'Student G', array( 'track' => 'track-gone', 'institution' => 'recSCH00000000002', 'state' => 'registered', 'tutor' => array( 'name' => '', 'email' => 'tutor.b@example.org' ) ) );
$r4    = WPCPM_Student_Registration::store( array( 'name' => 'Student G', 'email' => 'plain.person@example.org', 'institution' => 'recSCH00000000002', 'study' => 'Fizyka' ), 'waiting', array(), array() );
$plain = export_all( 'plain.person@example.org' )['items'];

ck(
	'a track that is not live is its key; a school the index does not hold has no line; a tutor with no name is left out',
	lines( item_of( $plain, 'wpcpm-people-enrollments-enrSITE000000000C' ) ),
	array(
		'Reference: enrSITE000000000C',
		'Name: Student G',
		'Email address: plain.person@example.org',
		'Track: track-gone',
		'State: Waiting for a decision',
	)
);
ck(
	'and that person\'s registration has no line for the school either',
	lines( item_of( $plain, 'wpcpm-people-registrations-' . $r4 ) ),
	array(
		'Sent on: ' . gmdate( 'Y-m-d H:i:s', 1764000000 + $r4 ) . ' UTC',
		'State: Waiting',
		'Full Name: Student G',
		'Email: plain.person@example.org',
		'Department / Area of Study: Fizyka',
	)
);
ck( 'the record ID of that school is nowhere in the export', held( $plain, array( 'recSCH00000000002' ) ), array() );
ck( 'an enrollment made on the site has its one history row, by its sentence', whats( $plain, 'enrSITE000000000C' ), array( 'The enrollment was made on the site.' ) );

echo "\n=== The Administrators' notes ===\n";

ck(
	'a note: whom it is about, when it was written, in UTC, and its words',
	lines( item_of( $items, 'wpcpm-people-notes-' . $note_new ) ),
	array(
		'About: enrSITE0000000001',
		'Written on: 2026-12-05 09:30:00 UTC',
		'Note: Called on Monday',
	)
);
ck(
	'a note brought over from Airtable: its own date, and its words escaped for the page WordPress builds',
	lines( item_of( $items, 'wpcpm-people-notes-' . $note_old ) ),
	array(
		'About: enrSITE0000000001',
		'Written on: 2026-11-01 08:00:00 UTC',
		'Note: Brought over &lt;b&gt;as typed&lt;/b&gt; &amp; &quot;kept&quot;',
	)
);
ck( 'neither names who wrote it: not the Administrator\'s name, not the name a note was signed with, not an address', held( $items, array( 'Ana Admin', 'admin.nine@example.org', 'airtable-notes' ) ), array() );

echo "\n=== The history, a sentence for every row ===\n";

$first_row = $rows_of( $e1 )[0];

ck(
	'a history row: whom it is about, when, in UTC to the minute, and what',
	lines( item_of( $items, 'wpcpm-people-history-' . $first_row['id'] ) ),
	array(
		'About: enrSITE0000000001',
		'When: ' . gmdate( 'Y-m-d H:i', 1764000000 + $first_row['id'] ) . ' UTC',
		'What: The enrollment was made by an Administrator.',
	)
);
ck(
	'the rows of the first enrollment: a mentor is a role, never a name or a key, in the row\'s own words',
	whats( $items, $e1 ),
	array(
		'The enrollment was made by an Administrator.',
		'Mentor changed from one mentor to another. Start date changed.',
		'The mentor was unassigned.',
		'A mentor was assigned.',
		'Mentor changed from one mentor to another.',
		'Moved from Enrolled to Dropped out: Moved away.',
	)
);
ck( 'the store itself draws those rows with the mentors\' names, which is why the export does not ask it as it stands', array( WPCPM_Enrollments::history_sentence( $rows_of( $e1 )[1] ), $rows_of( $e1 )[4]['message'] ), array( 'Mentor changed from Mentor C to Mentor B. Start date changed.', 'Mentor changed from Mentor C to Mentor B.' ) );
ck(
	'a move that kept a note: the note is the row\'s fourth line, under the notes\' own word, escaped once like every value; the reason stays in the sentence',
	lines( item_of( $items, 'wpcpm-people-history-' . $rows_of( $e1 )[5]['id'] ) ),
	array(
		'About: enrSITE0000000001',
		'When: ' . gmdate( 'Y-m-d H:i', 1764000000 + $rows_of( $e1 )[5]['id'] ) . ' UTC',
		'What: Moved from Enrolled to Dropped out: Moved away.',
		'Note: Told us by email &amp; &quot;by phone&quot;',
	)
);
ck(
	'a mentor made inactive with a note: the same line',
	lines( item_of( $items, 'wpcpm-people-history-' . $rows_of( $m1, true )[1]['id'] ) ),
	array(
		'About: mntSITE0000000001',
		'When: ' . gmdate( 'Y-m-d H:i', 1764000000 + $rows_of( $m1, true )[1]['id'] ) . ' UTC',
		'What: Moved from Active to Inactive.',
		'Note: Asked for a break',
	)
);
ck( 'the removed enrollment: made, then removed', whats( $items, $e2 ), array( 'The enrollment was made on the site.', 'Removed from the site\'s record.' ) );
ck( 'the mentor record: made, moved, changed', whats( $items, $m1 ), array( 'The mentor\'s record was made on the site.', 'Moved from Active to Inactive.', 'Country changed.' ) );

// Every other kind of row a class writes about an enrollment or a mentor record, each with the sentence its writer
// stores, read here from the writer's own file so that the list cannot drift from the code.
$kinds = array(
	array( 'enrollment_changed', 'The enrollment was made from a registration.', array( 'made' => 'registration' ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'The enrollment was made by a school\'s import.', array( 'made' => 'import' ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'The enrollment was made at the move, from a registration.', array( 'made' => 'switch' ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'Given the student\'s account.', array( 'account' => true ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'The accessibility needs were deleted.', array( 'access' => array( 'changed' => true ) ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'Erased at the person\'s request.', array( 'erased' => true ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_filled', 'Filled from Airtable.', array( 'fields' => array( 'name', 'email' ) ), 'class-wpcpm-enrollments.php' ),
	array( 'enrollment_changed', 'Feedback form 3 was sent, but the move to Pending graduation was refused. The daily run tries it again.', array( 'form3' => 'not moved' ), 'class-wpcpm-student-graduation.php' ),
	array( 'enrollment_changed', 'The graduation day was confirmed.', array( 'confirmed' => '2027-02-01' ), 'class-wpcpm-student-graduation.php' ),
	array( 'enrollment_changed', 'A note was kept with the graduation day.', array( 'note' => 'Graduates with the winter group' ), 'class-wpcpm-student-graduation.php' ),
	array( 'enrollment_changed', 'The graduation day was dropped: the enrollment was moved after the day was chosen.', array( 'dropped' => '2027-02-01' ), 'class-wpcpm-student-graduation.php' ),
	array( 'enrollment_changed', 'The address belongs to an account that cannot be a student\'s, so no account was given.', array( 'fenced' => true ), 'class-wpcpm-people-accounts.php' ),
	array( 'enrollment_changed', 'The enrollment\'s address is not one an account can be made for, so no account was given.', array( 'address' => false ), 'class-wpcpm-people-accounts.php' ),
	array( 'mentor_rec_changed', 'Erased.', array( 'erased' => true ), 'class-wpcpm-mentor-records.php' ),
	array( 'mentor_rec_changed', 'Filled from Airtable.', array( 'fields' => array( 'name' ) ), 'class-wpcpm-people-fill.php' ),
	array( 'mentor_rec_changed', 'Removed from the site\'s record.', array( 'removed' => true ), 'class-wpcpm-people-fill.php' ),
);

$unwritten = array();
$sentences = array(
	'enrollment' => array(),
	'mentor'     => array(),
);

foreach ( $kinds as $kind ) {
	$mentor = 'mentor_rec_changed' === $kind[0];
	history_row( $mentor ? $m1 : $e6, $kind[0], $kind[1], $kind[2] );

	$sentences[ $mentor ? 'mentor' : 'enrollment' ][] = $kind[1];

	if ( false === strpos( (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/' . $kind[3] ), "'" . str_replace( "'", "\\'", $kind[1] ) . "'" ) ) {
		$unwritten[] = $kind[1];
	}
}

// A row whose stored words are empty, of each kind, and a row about the mentor that names no mentor.
history_row( $e6, 'enrollment_moved', '', array( 'from' => 'enrolled', 'to' => 'paused', 'reason' => '' ) );
history_row( $e6, 'enrollment_changed', '   ', array( 'something' => true ) );
history_row( $e6, 'enrollment_changed', 'Mentor changed from Mentor C to Mentor B.', array( 'mentor' => array( 'changed' => true ) ) );
history_row( $m1, 'mentor_rec_changed', '' );
// A row whose note is blank, with another value in its data: it has no note to export, and its data is not exported.
history_row( $e6, 'enrollment_changed', 'Start date changed.', array( 'note' => '   ', 'start' => array( 'from' => 'DATA-MARKER-FROM', 'to' => 'DATA-MARKER-TO' ) ) );
// Three rows nothing may ride out of under "Note": one whose note is no text but a list that holds another person's
// key, one with a note one level down and none of its own, and one with a reason and no note.
history_row( $e6, 'enrollment_changed', 'Hours changed.', array( 'note' => array( 'note' => 'NOTE-MARKER-IN-A-LIST', 'mentor' => $mentor_b ) ) );
history_row( $e6, 'enrollment_changed', 'End date changed.', array( 'change' => array( 'note' => 'NOTE-MARKER-ONE-LEVEL-DOWN' ) ) );
history_row( $e6, 'enrollment_changed', 'Track changed.', array( 'reason' => 'NOTE-MARKER-A-REASON' ) );

$GLOBALS['calls'] = array();
$GLOBALS['fired'] = array();
$posts_before     = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );
$again            = export_all( 'zdzblo@example.org' )['items'];

ck( 'each sentence of the list is the one its writer stores', $unwritten, array() );

$placed = array();
$store  = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php' );

foreach ( array( 'The mentor' => '%s was unassigned.', 'A mentor' => '%s was assigned.', 'one mentor' => 'Mentor changed from %1$s to %2$s.', 'another' => 'Mentor changed from %1$s to %2$s.' ) as $words => $sentence ) {
	$placed[ $words ] = isset( $GLOBALS['contexts'][ $words ] ) && false !== strpos( $GLOBALS['contexts'][ $words ], $sentence ) && false !== strpos( $store, "'" . $sentence . "'" );
}

ck( 'each of the four words that stand for a mentor tells a translator the sentence of the store it goes into', $placed, array( 'The mentor' => true, 'A mentor' => true, 'one mentor' => true, 'another' => true ) );
ck( 'every kind of row about an enrollment is exported by its sentence, and one with no words by a sentence of its kind', whats( $again, $e6 ), array_merge( array( 'The enrollment was made on the site.' ), $sentences['enrollment'], array( 'The enrollment was moved.', 'The enrollment was changed.', 'Mentor changed from one mentor to another.', 'Start date changed.', 'Hours changed.', 'End date changed.', 'Track changed.' ) ) );
ck( 'and every kind about a mentor record', whats( $again, $m1 ), array_merge( array( 'The mentor\'s record was made on the site.', 'Moved from Active to Inactive.', 'Country changed.' ), $sentences['mentor'], array( 'The mentor record was changed.' ) ) );
ck( 'every history item is About, When and What, and a Note after them when its row kept one', array_values( array_unique( array_map( static function ( $item ) { return implode( ', ', array_column( $item['data'], 'name' ) ); }, of_group( $again, 'wpcpm-people-history' ) ) ) ), array( 'About, When, What', 'About, When, What, Note' ) );
ck(
	'a graduation day\'s note is exported with its row, and nothing else of the row\'s data',
	array_slice( lines( item_saying( $again, 'A note was kept with the graduation day.' ) ), 2 ),
	array( 'What: A note was kept with the graduation day.', 'Note: Graduates with the winter group' )
);
ck( 'the three notes of the history, each once: the move\'s, the graduation day\'s, the mentor\'s', row_notes( $again ), array( 'Told us by email & "by phone"', 'Graduates with the winter group', 'Asked for a break' ) );
ck(
	'nothing rides with a note: a row whose note is a list, one with a note one level down and one with a reason and no note have no "Note" line, and nothing they hold is anywhere, the other person\'s key among it',
	array(
		array_column( item_saying( $again, 'Hours changed.' )['data'], 'name' ),
		array_column( item_saying( $again, 'End date changed.' )['data'], 'name' ),
		array_column( item_saying( $again, 'Track changed.' )['data'], 'name' ),
		held( $again, array( 'NOTE-MARKER', $mentor_b ) ),
	),
	array( array( 'About', 'When', 'What' ), array( 'About', 'When', 'What' ), array( 'About', 'When', 'What' ), array() )
);
ck( 'the fixture holds the three: the list with its marker and the key, the note one level down, the reason', array( $rows_of( $e6 )[ count( $rows_of( $e6 ) ) - 3 ]['data'], $rows_of( $e6 )[ count( $rows_of( $e6 ) ) - 2 ]['data'], $rows_of( $e6 )[ count( $rows_of( $e6 ) ) - 1 ]['data'] ), array( array( 'note' => array( 'note' => 'NOTE-MARKER-IN-A-LIST', 'mentor' => $mentor_b ) ), array( 'change' => array( 'note' => 'NOTE-MARKER-ONE-LEVEL-DOWN' ) ), array( 'reason' => 'NOTE-MARKER-A-REASON' ) ) );
ck( 'a row with a blank note has no such line, and nothing else its data holds is exported: not a value before or after, not a word a writer kept for itself', array( array_column( item_saying( $again, 'Start date changed.' )['data'], 'name' ), held( $again, array( 'DATA-MARKER', 'not moved' ) ) ), array( array( 'About', 'When', 'What' ), array() ) );

echo "\n=== The mentor record and the registrations, word for word ===\n";

ck(
	'the mentor record: its fields by name, the lists joined, the state in its word, since when as a day, the help desk link under the enrollment\'s word for it',
	lines( item_of( $items, 'wpcpm-people-mentor-' . $m1 ) ),
	array(
		'Reference: mntSITE0000000001',
		'Name: 架空 花子',
		'Email address: zdzblo@example.org',
		'WordPress.org profile: https://profiles.wordpress.org/zdzblo-example/',
		'Country: Romania',
		'Languages: Polish, English',
		'Expertise: Polyglots, Training',
		'Hours: 3',
		'State: Inactive',
		'Mentor since: 2025-09-01',
		'Answer: Are you a teacher?: Yes',
		'Sponsorship: Sponsored: No',
		'Help desk link: https://example.org/help/2',
	)
);
ck(
	'a registration: when it was sent, in UTC, where it stands, each answer under its question, or its key where the form no longer asks it, the school by its name, no address of the tutor, and what was agreed to',
	lines( item_of( $items, 'wpcpm-people-registrations-' . $r1 ) ),
	array(
		'Sent on: ' . gmdate( 'Y-m-d H:i:s', 1764000000 + $r1 ) . ' UTC',
		'State: Written',
		'Full Name: Źdźbło Łąkowe',
		'Email: Zdzblo@Example.org',
		'Educational Institution: School A',
		'Department / Area of Study: Informatyka',
		'Tutor Name: Tutor A',
		'Languages: Polish, English',
		'Accessibility needs: Rampă de acces',
		'start: 2026-10-01',
		'Agreed to, about privacy: I agree to the Privacy Policy.',
		'Privacy policy: https://example.org/privacy/',
		'Agreed at: ' . gmdate( 'Y-m-d H:i:s', 1764500000 ) . ' UTC',
		'Sent from the address: 203.0.113.0',
		'Sent from the browser: Suite Browser/1.0 (test)',
	)
);

$interest = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest.php' );

ck( 'the five words of the consent are the Student Interest exporter\'s own, letter for letter', array_values( array_filter( array( 'Agreed to, about privacy', 'Privacy policy', 'Agreed at', 'Sent from the address', 'Sent from the browser' ), static function ( $label ) use ( $interest ) { return false === strpos( $interest, "__( '" . $label . "', 'wpcredits-program-manager' )" ); } ) ), array() );
ck( 'what a registration keeps beside its answers and its consent stays out: what its checks raised, what became of it, its title, the queue\'s times', array( held( $items, array( 'SIGNAL-MARKER', 'OUTCOME-MARKER', 'TITLE-MARKER', '1111111111', '1222222222' ) ), WPCPM_Student_Registration::signals_of( get_post( $r1 ) ), WPCPM_Student_Registration::outcome_of( get_post( $r1 ) )['error'] ), array( array(), array( 'SIGNAL-MARKER' ), 'OUTCOME-MARKER' ) );
ck(
	'a registration filed under an earlier one keeps no answers, and is exported as what is left of it',
	lines( item_of( $items, 'wpcpm-people-registrations-' . $r2 ) ),
	array(
		'Sent on: ' . gmdate( 'Y-m-d H:i:s', 1764000000 + $r2 ) . ' UTC',
		'State: Registered already',
	)
);

// A mentor record that was removed still holds its values, as a removed enrollment does.
$m8 = 'mntSITE0000000008';
mentor( $m8, 0, 'gone.mentor@example.org', 'Mentor L', array( 'country' => 'Poland' ) );
made( WPCPM_Mentor_Records::remove( $m8 ), 'the mentor record removed' );
$gone = export_all( 'gone.mentor@example.org' )['items'];

ck(
	'a removed mentor record is exported with its history: its values are still stored, so they are the person\'s',
	array( get_post_status( WPCPM_Mentor_Records::find_by_key( $m8, true ) ), lines( item_of( $gone, 'wpcpm-people-mentor-' . $m8 ) ), whats( $gone, $m8 ) ),
	array( 'wpcpm_removed', array( 'Reference: mntSITE0000000008', 'Name: Mentor L', 'Email address: gone.mentor@example.org', 'Country: Poland', 'State: Active' ), array( 'The mentor\'s record was made on the site.' ) )
);

$state_words = array();

foreach ( array( 'waiting', 'written', 'account', 'already', 'failed', 'unheard-of' ) as $state ) {
	update_post_meta( $r2, WPCPM_Student_Registration::META_STATE, $state );
	$state_words[ $state ] = array_column( item_of( export_all( 'zdzblo@example.org' )['items'], 'wpcpm-people-registrations-' . $r2 )['data'], 'value', 'name' )['State'] ?? null;
}

update_post_meta( $r2, WPCPM_Student_Registration::META_STATE, 'unconfirmed' );
$unconfirmed_ids = array_column( export_all( 'zdzblo@example.org' )['items'], 'item_id' );
update_post_meta( $r2, WPCPM_Student_Registration::META_STATE, 'spam' );
$spam_ids = array_column( export_all( 'zdzblo@example.org' )['items'], 'item_id' );
update_post_meta( $r2, WPCPM_Student_Registration::META_STATE, 'already' );

// Confirmed days after it was sent, a registration's post is dated when it was confirmed; when it was sent is kept beside.
update_post_meta( $r2, '_wpcpm_sreg_sent_on', 1763000000 );
$sent_on = array_column( item_of( export_all( 'zdzblo@example.org' )['items'], 'wpcpm-people-registrations-' . $r2 )['data'], 'value', 'name' )['Sent on'] ?? null;
delete_post_meta( $r2, '_wpcpm_sreg_sent_on' );

ck( 'the five states of a registration it exports, in their words, and one the site does not know is left out', $state_words, array( 'waiting' => 'Waiting', 'written' => 'Written', 'account' => 'Has an account', 'already' => 'Registered already', 'failed' => 'Could not be written', 'unheard-of' => null ) );
// A registration whose address was never confirmed may hold what a stranger typed: it is nobody's, and not exported.
ck(
	'a registration whose address is not confirmed is left out of the export, and the person\'s other registration is in it',
	array( in_array( 'wpcpm-people-registrations-' . $r2, $unconfirmed_ids, true ), in_array( 'wpcpm-people-registrations-' . $r1, $unconfirmed_ids, true ) ),
	array( false, true )
);
// So may one caught as spam.
ck(
	'a registration caught as spam is left out of the export as well, and the person\'s other registration is in it',
	array( in_array( 'wpcpm-people-registrations-' . $r2, $spam_ids, true ), in_array( 'wpcpm-people-registrations-' . $r1, $spam_ids, true ) ),
	array( false, true )
);
ck( 'a registration confirmed after it was sent is exported as sent when the form was sent, not when it was confirmed', $sent_on, gmdate( 'Y-m-d H:i:s', 1763000000 ) . ' UTC' );

// The fixture's last writes are behind: from here to the paging, nothing may be written and no action may fire.
$GLOBALS['calls'] = array();
$GLOBALS['fired'] = array();
$posts_before     = serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) );

echo "\n=== The names in every script ===\n";

ck( 'the four names come back byte for byte', held( $items, array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子' ) ), array( 'Źdźbło Łąkowe', 'Pădure Înaltă', 'الواحة الخضراء', '架空 花子' ) );
ck( 'and the answer and the needs in theirs', held( $items, array( 'Odpowiedź', 'Rampă de acces' ) ), array( 'Odpowiedź', 'Rampă de acces' ) );

echo "\n=== Never a certificate code, and nothing the entry keeps out ===\n";

ck( 'no certificate code anywhere: not the sealed one, and not a value under a certificate code column of any list of answers, an enrollment\'s or a mentor record\'s', held( $again, array( 'CODE-MARKER' ) ), array() );
ck(
	'the fixture holds all eight: the sealed one, and one under a certificate code column of each list of answers, the report\'s twice (once padded on the left), the registration\'s, what came after the program, a feedback form\'s, the mentor\'s application\'s and the mentor\'s sponsorship\'s',
	array(
		WPCPM_Enrollments::get( $p1 )['graduation']['code'],
		WPCPM_Enrollments::get( $p1 )['answers']['Certificate Code (Track A)'],
		WPCPM_Enrollments::get( $p1 )['answers']['  Certificate code (padded)'],
		WPCPM_Enrollments::get( $p1 )['registration']['Certificate code (registration)'],
		WPCPM_Enrollments::get( $p1 )['alumni']['CERTIFICATE CODE (after)'],
		WPCPM_Enrollments::get( $p1 )['feedback']['form-1']['answers']['Certificate code (feedback)'],
		WPCPM_Mentor_Records::get( $pm1 )['answers']['Certificate code (other)'],
		WPCPM_Mentor_Records::get( $pm1 )['sponsorship']['Certificate code (sponsorship)'],
	),
	array( 'CODE-MARKER-SEALED', 'CODE-MARKER-CLEAR', 'CODE-MARKER-PADDED', 'CODE-MARKER-REGISTRATION', 'CODE-MARKER-ALUMNI', 'CODE-MARKER-FEEDBACK', 'CODE-MARKER-MENTOR', 'CODE-MARKER-SPONSORSHIP' )
);
ck( 'a certificate code column is told by the fill\'s own prefix: the class keeps no copy of it', $reflection->hasConstant( 'CODE_PREFIX' ), false );
ck( 'a stored file is its name alone: no path on the server, no attachment ID, no fingerprint, no Airtable ID of the file', held( $again, array( 'people/2026', '0a1b2c3d', '98765', 'SHA-MARKER', '20480', 'attPICTURE', 'attREPORT' ) ), array() );
ck( 'never the emails\' stamps, the Airtable IDs or the fill\'s stamp, of an enrollment or of a mentor record', held( $again, array( 'MAILED-MARKER', 'recSTUDENTS000001', 'recREPORTS0000001', 'recMENTORS0000001', 'FILL-STAMP-MARKER' ) ), array() );
ck( 'the fixture holds each of them', array( WPCPM_Enrollments::get( $p1 )['mailed']['track-welcome']['by'], WPCPM_Enrollments::get( $p1 )['airtable']['students'], WPCPM_Enrollments::get( $p1 )['source']['hash'], WPCPM_Mentor_Records::get( $pm1 )['airtable'], WPCPM_Mentor_Records::get( $pm1 )['source']['hash'] ), array( 'MAILED-MARKER', 'recSTUDENTS000001', 'FILL-STAMP-MARKER', 'recMENTORS0000001', 'FILL-STAMP-MARKER' ) );
ck( 'the tutor is a name: no address of theirs anywhere in the export, not in the enrollment, its registration answers or the registration, and no contact of the school', held( $again, array( 'tutor.a@example.org', 'recCONTACT0000001' ) ), array() );
ck( 'the key a school\'s import stamped the row with is no answer of the person\'s, and is nowhere', held( $again, array( 'IMPORT-KEY-MARKER' ) ), array() );
ck( 'a school is its name, never a record ID: the school\'s is nowhere, in the enrollment or the registration', held( $again, array( 'recSCH00000000001' ) ), array() );
ck(
	'the class names the tutor\'s address, the school and the import key by the keys of the lists that define them: the answers a registration carries, the form\'s questions and the fill\'s Students columns',
	array(
		isset( WPCPM_Student_Airtable_Row::ANSWERS[ $reflection->getConstant( 'TUTOR_ADDRESS' ) ], WPCPM_People_Fill::COLUMNS['students'][ $reflection->getConstant( 'TUTOR_ADDRESS' ) ] ),
		isset( WPCPM_Student_Airtable_Row::ANSWERS[ $reflection->getConstant( 'SCHOOL' ) ] ),
		isset( WPCPM_People_Fill::COLUMNS['students'][ $reflection->getConstant( 'IMPORT_KEY' ) ] ),
		1 === preg_match( "/^\t\t\t'" . preg_quote( (string) $reflection->getConstant( 'TUTOR_ADDRESS' ), '/' ) . "' +=> array\(/m", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php' ) ),
		1 === preg_match( "/^\t\t\t'" . preg_quote( (string) $reflection->getConstant( 'SCHOOL' ), '/' ) . "' +=> array\(/m", (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php' ) ),
	),
	array( true, true, true, true, true )
);
ck( 'the fixture holds each: the address in the enrollment\'s tutor, in its registration answers under the site\'s name for the column and under the fill\'s, and in the registration; the key; and the record ID in both', array( WPCPM_Enrollments::get( $p1 )['tutor']['email'], WPCPM_Enrollments::get( $p1 )['registration']['Tutor email, renamed'], WPCPM_Enrollments::get( $p1 )['registration']['Tutor email'], WPCPM_Student_Registration::fields_of( get_post( $r1 ) )['tutor_email'], WPCPM_Enrollments::get( $p1 )['registration']['Site import key'], WPCPM_Enrollments::get( $p1 )['institution'], WPCPM_Student_Registration::fields_of( get_post( $r1 ) )['institution'] ), array( 'tutor.a@example.org', 'tutor.a@example.org', 'tutor.a@example.org', 'tutor.a@example.org', 'IMPORT-KEY-MARKER', 'recSCH00000000001', 'recSCH00000000001' ) );

echo "\n=== Nothing of anybody else's ===\n";

ck( 'no enrollment of a look-alike address, of another account or of an account at a look-alike address', held( $again, array( 'Student C', 'Student D', 'Student E', 'Student F', 'enrSITE0000000007', 'enrSITE0000000008', 'enrSITE0000000009', 'enrSITE000000000A', 'enrSITE000000000B', 'xzdzblo', 'example.org.example', 'zdzbło' ) ), array() );
ck( 'no mentor record of anybody else: not the mentor of the person\'s own enrollment, by name, key or address, nor one at a look-alike address', held( $again, array( 'Mentor B', 'Mentor C', 'Mentor D', $mentor_b, $mentor_c, 'mntSITE0000000004', 'mentor.b@example.org', 'mentor.c@example.org' ) ), array() );
ck( 'no registration of another address', held( $again, array( 'wpcpm-people-registrations-' . $r3 ) ), array() );
ck(
	'an enrollment stored at the person\'s address that another account holds is that account\'s: the export says the address is stored, and nothing else of it',
	array( lines( item_of( $again, 'wpcpm-people-enrollments-' . $p5 ) ), held( $again, array( 'Student B', 'Sekret-Student-B', $e5, 'A note about Student B', 'student.b@example.org' ) ) ),
	array( array( 'Email address: zdzblo@example.org' ), array() )
);
ck(
	'and so is a mentor record stored at the address that another account holds',
	array( lines( item_of( $again, 'wpcpm-people-mentor-' . $pm5 ) ), held( $again, array( 'Mentor E', 'Mentor-E-Country', $m5, 'mentor.e@example.org' ) ) ),
	array( array( 'Email address: zdzblo@example.org' ), array() )
);

$holder = export_all( 'student.b@example.org' )['items'];

ck( 'the account that holds it is given it whole, with its notes and its history, beside its own', array( array_column( of_group( $holder, 'wpcpm-people-enrollments' ), 'item_id' ), lines( item_of( $holder, 'wpcpm-people-enrollments-' . $e5 ) ), count( of_group( $holder, 'wpcpm-people-notes' ) ), whats( $holder, $e5 ) ), array( array( 'wpcpm-people-enrollments-' . $e5, 'wpcpm-people-enrollments-' . $e10 ), array( 'Reference: enrSITE0000000005', 'Name: Student B', 'Email address: zdzblo@example.org', 'Track: Track A', 'State: Graduated', 'Answer: Main Contribution Team: Sekret-Student-B' ), 1, array( 'The enrollment was made on the site.' ) ) );
ck( 'and nothing of the person whose address it stores', held( $holder, array( 'Źdźbło', 'Pădure', 'الواحة', '花子', 'Rampă', $e1, $e2, $e6, $m1 ) ), array() );

$lookalike = WPCPM_People_Privacy::export( 'lakowe@example.org' );

ck( 'an address no account holds exactly is handed nothing: not what the account the database finds for it holds, and not the enrollment or the mentor record held by nobody at its look-alike', $lookalike, array( 'data' => array(), 'done' => true ) );
ck( 'though the database did answer that account, and finds both records for the address', array( get_user_by( 'email', 'lakowe@example.org' )->ID, array_map( static function ( $type ) { return count( get_posts( array( 'post_type' => $type[0], 'post_status' => array( 'private' ), 'author__in' => array( 0 ), 'meta_key' => $type[1], 'meta_value' => 'lakowe@example.org', 'fields' => 'ids' ) ) ); }, array( array( 'wpcpm_enrollment', '_wpcpm_enr_email' ), array( 'wpcpm_mentor_rec', '_wpcpm_mrec_email' ) ) ) ), array( 56, array( 1, 1 ) ) );

echo "\n=== person(): what the eraser is handed ===\n";

$person_of = new ReflectionMethod( 'WPCPM_People_Privacy', 'person' );

if ( PHP_VERSION_ID < 80100 ) {
	$person_of->setAccessible( true );
}

$person = $person_of->invoke( null, ' ZDZBLO@example.org ' );

ck( 'the address cleaned, the account, and each list', array_keys( $person ), array( 'email', 'user_id', 'enrollments', 'mentors', 'registrations', 'elsewhere' ) );
ck( 'the address in lower case and the account whose own address it is', array( $person['email'], $person['user_id'] ), array( 'zdzblo@example.org', 51 ) );
ck( 'the enrollments that are the person\'s, as the store reads them, in post ID order, a removed one among them', array( array_column( $person['enrollments'], 'key' ), array_column( $person['enrollments'], 'removed' ), array_column( $person['enrollments'], 'post_id' ) ), array( array( $e1, $e2, $e6 ), array( false, true, false ), array( $p1, $p2, $p6 ) ) );
ck( 'the mentor record', array_column( $person['mentors'], 'key' ), array( $m1 ) );
ck( 'the registrations, as posts, in post ID order', array_map( static function ( $post ) { return $post instanceof WP_Post ? $post->ID : 0; }, $person['registrations'] ), array( $r1, $r2 ) );
ck( 'apart from them, the records stored at the address that another account holds, which are not the person\'s to erase', array( array_keys( $person['elsewhere'] ), array_column( $person['elsewhere']['enrollments'], 'key' ), array_column( $person['elsewhere']['mentors'], 'key' ) ), array( array( 'enrollments', 'mentors' ), array( $e5 ), array( $m5 ) ) );

$nobody = $person_of->invoke( null, 'nobody.here@example.org' );

ck( 'an address the site holds nothing for: no account, empty lists', array( $nobody['email'], $nobody['user_id'], $nobody['enrollments'], $nobody['mentors'], $nobody['registrations'], $nobody['elsewhere'] ), array( 'nobody.here@example.org', 0, array(), array(), array(), array( 'enrollments' => array(), 'mentors' => array() ) ) );

echo "\n=== No address, no reading ===\n";

foreach ( array( "''" => '', 'spaces' => '   ', 'not-an-address' => 'not-an-address', 'a list' => array( 'zdzblo@example.org' ), 'null' => null, 'a key' => $e1 ) as $name => $given ) {
	$GLOBALS['queries'] = array();
	$GLOBALS['lookups'] = array();

	ck( $name . ': nothing exported, done, and nothing read', array( WPCPM_People_Privacy::export( $given ), count( $GLOBALS['queries'] ), count( $GLOBALS['lookups'] ) ), array( array( 'data' => array(), 'done' => true ), 0, 0 ) );
}

echo "\n=== The same with the setting off and on ===\n";

WPCPM_People::$on = false;
$off              = export_all( 'zdzblo@example.org' );
WPCPM_People::$on = true;
$on               = export_all( 'zdzblo@example.org' );
WPCPM_People::$on = false;

// The mode chooses the words of the import's own sentence and nothing else: what is read is the record in both.
$in_words = static function ( $answer ) {
	return json_decode( str_replace( 'Filled from Airtable.', 'Brought over from the old records.', (string) json_encode( $answer ) ), true );
};
ck( 'the export is the same answer with the setting off and on, but for the import\'s own sentence', $in_words( $off ) === json_decode( (string) json_encode( $on ), true ) && count( $off['items'] ) > 20, true );
ck( 'off, that sentence is the stored one; on, it names no Airtable', array( substr_count( (string) json_encode( $off ), 'Filled from Airtable.' ) > 0, substr_count( (string) json_encode( $on ), 'Airtable' ), substr_count( (string) json_encode( $on ), 'Brought over from the old records.' ) === substr_count( (string) json_encode( $off ), 'Filled from Airtable.' ) ), array( true, 0, true ) );
ck( 'the exporter never asks the freeze', WPCPM_People_Freeze::$asked, 0 );

echo "\n=== Reading only ===\n";

ck( 'no post, meta row or option was written by any export, and none deleted', array( writes(), serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) === $posts_before, serialize( $GLOBALS['opts'] ) === $options_before ), array( array(), true, true ) );
ck( 'no action fired, no email sent, nothing asked of another site', array( $GLOBALS['fired'], $GLOBALS['mails'], $GLOBALS['remote'] ), array( array(), array(), array() ) );
ck( 'every query of the people\'s records names its statuses, never any', array_values( array_unique( array_map( static function ( $query ) { return $query['post_type'] . ': ' . implode( '+', (array) ( isset( $query['post_status'] ) ? $query['post_status'] : 'none named' ) ); }, array_filter( $GLOBALS['queries'], static function ( $query ) { return isset( $query['post_type'] ) && in_array( $query['post_type'], array( 'wpcpm_enrollment', 'wpcpm_mentor_rec', 'wpcpm_person_note' ), true ) && ( ! isset( $query['post_status'] ) || 'any' === $query['post_status'] ); } ) ) ) ), array() );

echo "\n=== Paging ===\n";

// Sixty more rows in the history of one enrollment: more than one call can hold.
for ( $i = 1; $i <= 60; $i++ ) {
	history_row( $e6, 'enrollment_changed', 'Start date changed.', array( 'start' => array( 'from' => '2026-10-01', 'to' => '2026-10-02' ) ) );
}

$all_items = WPCPM_People_Privacy::export( 'zdzblo@example.org', 1 );
$page_one  = WPCPM_People_Privacy::export( 'zdzblo@example.org', 1 );
$page_two  = WPCPM_People_Privacy::export( 'zdzblo@example.org', 2 );
$page_six  = WPCPM_People_Privacy::export( 'zdzblo@example.org', 6 );
$long      = export_all( 'zdzblo@example.org' );
$count     = count( $long['items'] );

ck( 'the first call holds 50 items and is not done', array( count( $page_one['data'] ), $page_one['done'] ), array( 50, false ) );
ck( 'the second holds the next 50 and is not done either, with sixty rows more than before', array( count( $page_two['data'] ), $page_two['done'], $count ), array( 50, false, count( $again ) + 60 ) );
ck( 'the last call holds the rest and is done', array( $long['pages'], count( WPCPM_People_Privacy::export( 'zdzblo@example.org', $long['pages'] )['data'] ), WPCPM_People_Privacy::export( 'zdzblo@example.org', $long['pages'] )['done'] ), array( 3, $count - 100, true ) );
ck( 'the pages together are every item once, in the order of one whole read', array( count( array_unique( array_column( $long['items'], 'item_id' ) ) ), array_slice( array_column( $long['items'], 'item_id' ), 0, 50 ) === array_column( $all_items['data'], 'item_id' ), array_column( $long['items'], 'item_id' )[50] === $page_two['data'][0]['item_id'] ), array( $count, true, true ) );
ck( 'a call past the end holds nothing and is done', $page_six, array( 'data' => array(), 'done' => true ) );
ck( 'a page that is no number is the first', array_column( WPCPM_People_Privacy::export( 'zdzblo@example.org', 'x' )['data'], 'item_id' ), array_column( $page_one['data'], 'item_id' ) );

// Exactly one page: an enrollment, the row that made it and 48 rows more.
$fifty = 'enrSITE000000000H';
enroll( $fifty, 0, 'fifty@example.org', 'Student M' );

for ( $i = 1; $i <= 48; $i++ ) {
	history_row( $fifty, 'enrollment_changed', 'Hours changed.' );
}

$fifty_one = WPCPM_People_Privacy::export( 'fifty@example.org', 1 );

ck( 'exactly 50 items are one call, which is done, and a second call holds nothing', array( count( $fifty_one['data'] ), $fifty_one['done'], WPCPM_People_Privacy::export( 'fifty@example.org', 2 ) ), array( 50, true, array( 'data' => array(), 'done' => true ) ) );

// A page no list can hold, as a number, as a number too large to be a whole one, and as text. A warning counts as an
// error here.
$beyond = array();

set_error_handler(
	static function ( $number, $message ) {
		throw new ErrorException( $message, 0, $number );
	}
);

foreach ( array( 'the largest whole number' => PHP_INT_MAX, 'one less' => PHP_INT_MAX - 1, 'past the largest' => 1.0e30, 'no end' => INF, 'its digits as text' => '99999999999999999999999999', 'an exponent as text' => '1e30' ) as $name => $page ) {
	try {
		$beyond[ $name ] = WPCPM_People_Privacy::export( 'zdzblo@example.org', $page );
	} catch ( \Throwable $fault ) {
		$beyond[ $name ] = get_class( $fault ) . ': ' . $fault->getMessage();
	}
}

restore_error_handler();

ck( 'a page no list can hold answers no items and done, with no error and no warning', $beyond, array_fill_keys( array_keys( $beyond ), array( 'data' => array(), 'done' => true ) ) );

// No list is cut short: seven enrollments at one address, and a mentor record with sixty-one rows of history.
for ( $i = 1; $i <= 7; $i++ ) {
	enroll( 'enrSITE0000SEVEN' . $i, 0, 'seven@example.org', 'Student Q' );
}

ck( 'a person with seven enrollments is given all seven: no lookup stops at the five a query answers when it is not told how many', count( of_group( export_all( 'seven@example.org' )['items'], 'wpcpm-people-enrollments' ) ), 7 );

$busy = 'mntSITE000000000B';
mentor( $busy, 0, 'busy.mentor@example.org', 'Mentor P' );

for ( $i = 1; $i <= 60; $i++ ) {
	history_row( $busy, 'mentor_rec_changed', 'Filled from Airtable.' );
}

ck( 'a mentor record with sixty-one rows of history is given all sixty-one', count( whats( export_all( 'busy.mentor@example.org' )['items'], $busy ) ), 61 );

echo "\n=== A consent's odd values ===\n";

// One registration of one address for each way a consent can be kept that the form does not keep it today.
$consents = array(
	'a time kept as text'                   => array(
		'sentence' => 'I agree.',
		'at'       => '2026-11-05 10:00:00',
	),
	'a time of 0'                           => array(
		'sentence' => 'I agree.',
		'at'       => 0,
	),
	'the older keys beside the others'      => array(
		'sentence' => 'I agree.',
		'policy'   => 987654,
		'modified' => 'MODIFIED-MARKER 2026-01-02 03:04:05',
		'at'       => 1764500000,
	),
	'values that are no text and no number' => array(
		'sentence' => array( 'I agree.', 'CONSENT-LIST-MARKER' ),
		'url'      => array( 'https://example.org/CONSENT-LIST-MARKER' ),
		'at'       => array( 1764500000 ),
		'ip'       => array( '203.0.113.0', '198.51.100.0' ),
		'agent'    => true,
	),
	'tags in what is stored'                => array(
		'sentence' => 'I agree to the <a href="https://example.org/privacy/">Privacy Policy</a> & more<script>CONSENT-SCRIPT-MARKER</script>',
		'agent'    => 'Suite Browser/1.0',
	),
);
$kept     = array();

foreach ( $consents as $name => $consent ) {
	$kept[ $name ] = made( WPCPM_Student_Registration::store( array( 'name' => 'Student R', 'email' => 'consent.person@example.org' ), 'waiting', array(), $consent ), 'the registration with ' . $name );
}

$consented = export_all( 'consent.person@example.org' )['items'];
$agreed    = array();
$opened    = array();

foreach ( $kept as $name => $id ) {
	$lines = lines( item_of( $consented, 'wpcpm-people-registrations-' . $id ) );

	// The four lines every one of them has (Sent on, State, the name, the address), and what follows them.
	$opened[ $name ] = count( array_slice( $lines, 0, 4 ) );
	$agreed[ $name ] = array_slice( $lines, 4 );
}

ck( 'the five registrations of those consents are in the export, each with its four lines before the consent, so an empty consent below is the export\'s doing', $opened, array_fill_keys( array_keys( $consents ), 4 ) );

ck(
	'a consent\'s odd values: a time kept as text is given as stored; a time of 0 has no line; the older keys stay out; a value that is no text and no number is left out, never joined into a line; tags are stripped before a value is said',
	$agreed,
	array(
		'a time kept as text'                   => array( 'Agreed to, about privacy: I agree.', 'Agreed at: 2026-11-05 10:00:00' ),
		'a time of 0'                           => array( 'Agreed to, about privacy: I agree.' ),
		'the older keys beside the others'      => array( 'Agreed to, about privacy: I agree.', 'Agreed at: ' . gmdate( 'Y-m-d H:i:s', 1764500000 ) . ' UTC' ),
		'values that are no text and no number' => array(),
		'tags in what is stored'                => array( 'Agreed to, about privacy: I agree to the Privacy Policy &amp; more', 'Sent from the browser: Suite Browser/1.0' ),
	)
);
ck( 'and nothing of them is anywhere: not the policy\'s post or its saved time, not a value from a list, not what a script held, not a tag', held( $consented, array( '987654', 'MODIFIED-MARKER', 'CONSENT-LIST-MARKER', '198.51.100.0', 'CONSENT-SCRIPT-MARKER', 'href', '1970' ) ), array() );

echo "\n=== No record ID in a value ===\n";

// A person whose links the fill could not all resolve: a mentor record with a language, a country and a team kept as
// bare Airtable record IDs, and an enrollment whose registration answers, under the fill's own column names, hold one
// alone and one in the text the fill joins. The enrollment's own key is an Airtable record ID, as a filled one's is;
// two of its report answers are keys the site minted.
$linked_m = 'mntSITE000000000C';
mentor(
	$linked_m,
	0,
	'links.person@example.org',
	'Mentor Q',
	array(
		'country'   => 'recCOUNTRY0000001',
		'languages' => array( 'Polish', 'recLANGUAGE000003' ),
		'expertise' => array( 'recTEAM0000000001', 'Training' ),
	)
);
$linked_e = 'recREPORTS0000009';
enroll(
	$linked_e,
	0,
	'links.person@example.org',
	'Student S',
	array(
		'answers'      => array(
			'An enrollment\'s key as an answer' => 'enrSITE00000000ZZ',
			'A mentor\'s key as an answer'      => 'mntSITE00000000ZZ',
		),
		'registration' => array(
			WPCPM_People_Fill::COLUMNS['students']['preferred_language'] => 'Polish, recLANGUAGE000001',
			WPCPM_People_Fill::COLUMNS['students']['languages']          => 'recLANGUAGE000002',
			WPCPM_People_Fill::COLUMNS['students']['field_of_study']     => 'Informatyka, Fizyka',
		),
	)
);
$linked = export_all( 'links.person@example.org' )['items'];

ck(
	'a mentor record with one language resolved and one a bare record ID says the resolved one alone, and so its teams; a country that is a bare record ID has no line',
	lines( item_of( $linked, 'wpcpm-people-mentor-' . $linked_m ) ),
	array(
		'Reference: mntSITE000000000C',
		'Name: Mentor Q',
		'Email address: links.person@example.org',
		'Languages: Polish',
		'Expertise: Training',
		'State: Active',
	)
);
ck(
	'an enrollment\'s answer that is a record ID has no line, one the fill joined loses that part alone, and a text with a comma and no record ID is as it was; its own key, a record ID, is still its reference',
	lines( item_of( $linked, 'wpcpm-people-enrollments-' . $linked_e ) ),
	array(
		'Reference: recREPORTS0000009',
		'Name: Student S',
		'Email address: links.person@example.org',
		'Track: Track A',
		'State: Graduated',
		'Registration: ' . WPCPM_People_Fill::COLUMNS['students']['preferred_language'] . ': Polish',
		'Registration: ' . WPCPM_People_Fill::COLUMNS['students']['field_of_study'] . ': Informatyka, Fizyka',
	)
);
ck( 'no record ID of any kind is in a value: not an Airtable one, not a key the site minted', held( $linked, array( 'recLANGUAGE', 'recCOUNTRY', 'recTEAM', 'enrSITE00000000ZZ', 'mntSITE00000000ZZ' ) ), array() );
ck( 'and the history of a record whose key is an Airtable record ID is still about that key, as the mentor record\'s is about its own',array_values( array_unique( array_map( static function ( $item ) { return $item['data'][0]['name'] . ': ' . $item['data'][0]['value']; }, of_group( $linked, 'wpcpm-people-history' ) ) ) ), array( 'About: recREPORTS0000009', 'About: mntSITE000000000C' ) );

echo "\n=== What one call costs ===\n";

// A person with three enrollments and a mentor record, counted before and after sixty rows are added to a history.
wpcpm_test_user( 70, 'cost.person@example.org', 'Student H' );
$c1 = 'enrSITE000000000D';
enroll( $c1, 70, 'cost.person@example.org', 'Student H', array( 'state' => 'enrolled' ) );
enroll( 'enrSITE000000000E', 70, 'cost.person@example.org', 'Student H' );
enroll( 'enrSITE000000000F', 70, 'cost.person@example.org', 'Student H' );
mentor( 'mntSITE0000000006', 70, 'cost.person@example.org', 'Student H' );

$cost_of = static function () {
	$GLOBALS['queries'] = array();
	$GLOBALS['lookups'] = array();
	WPCPM_People_Privacy::export( 'cost.person@example.org', 1 );

	return array( count( $GLOBALS['queries'] ), count( $GLOBALS['lookups'] ) );
};

$cost_before = $cost_of();

for ( $i = 1; $i <= 60; $i++ ) {
	history_row( $c1, 'enrollment_changed', 'Hours changed.', array( 'hours' => array( 'from' => (string) $i, 'to' => (string) ( $i + 1 ) ) ) );
}

$cost_after = $cost_of();

ck( 'sixty rows more in a history cost no query more: the rows of a record are one read', $cost_after, $cost_before );
// Five more people, for what one call costs each: one with no account, one the site holds nothing for, one with three
// notes, a mentor of forty students whose key is an Airtable ID, and a mentor with a site key.
enroll( 'enrSITE000000000J', 0, 'no.account@example.org', 'Student N', array( 'state' => 'enrolled' ) );
wpcpm_test_user( 71, 'three.notes@example.org', 'Student P' );
enroll( 'enrSITE000000000K', 71, 'three.notes@example.org', 'Student P', array( 'state' => 'enrolled' ) );

foreach ( array( 1, 2, 3 ) as $i ) {
	made( WPCPM_Person_Notes::add( 'enrSITE000000000K', 'Note ' . $i, 9 ), 'a note' );
}

wpcpm_test_user( 72, 'mentor.forty@example.org', 'Mentor M' );
mentor( 'recMENTORFORTY001', 72, 'mentor.forty@example.org', 'Mentor M' );

for ( $i = 1; $i <= 40; $i++ ) {
	enroll( sprintf( 'enrSITE0000STU%03d', $i ), 0, 'student.' . $i . '@example.org', 'Student of Mentor M', array( 'state' => 'enrolled', 'mentor' => 'recMENTORFORTY001' ) );
}

wpcpm_test_user( 73, 'mentor.site@example.org', 'Mentor N' );
mentor( 'mntSITE000000000A', 73, 'mentor.site@example.org', 'Mentor N' );

$costs = array();

foreach ( array( 'three enrollments, sixty rows, a mentor record' => 'cost.person@example.org', 'no account, one enrollment' => 'no.account@example.org', 'an address the site holds nothing for' => 'nothing.held@example.org', 'an account, one enrollment, three notes' => 'three.notes@example.org', 'a mentor of forty students, by an Airtable key' => 'mentor.forty@example.org', 'a mentor with a site key' => 'mentor.site@example.org' ) as $who => $address ) {
	$GLOBALS['queries'] = array();
	$GLOBALS['lookups'] = array();
	$answer             = WPCPM_People_Privacy::export( $address, 1 );
	$costs[ $who ]      = 'queries ' . count( $GLOBALS['queries'] ) . ', account lookups ' . count( $GLOBALS['lookups'] ) . ', items ' . count( $answer['data'] );
}

// Five queries find a person (the enrollments and the mentor records by address and by account, the registrations by
// hash; four with no account), and each record costs three (its own key looked up by the notes, its notes, its
// history), a mentor record under an Airtable ID three more, since the notes ask the enrollments for that ID first.
// The notes class looks up the account of whoever wrote each note.
ck(
	'what one call costs six people: the queries, the account lookups and the items',
	$costs,
	array(
		'three enrollments, sixty rows, a mentor record' => 'queries 21, account lookups 1, items 50',
		'no account, one enrollment'                     => 'queries 10, account lookups 1, items 2',
		'an address the site holds nothing for'          => 'queries 5, account lookups 1, items 0',
		'an account, one enrollment, three notes'        => 'queries 12, account lookups 4, items 5',
		'a mentor of forty students, by an Airtable key' => 'queries 14, account lookups 1, items 2',
		'a mentor with a site key'                       => 'queries 11, account lookups 1, items 2',
	)
);
// The Students columns' names pass a filter each time they are read: once a call, however many enrollments.
$GLOBALS['filter_calls'] = array();
WPCPM_People_Privacy::export( 'cost.person@example.org', 1 );
$named_for_three = isset( $GLOBALS['filter_calls']['wpcpm_mentors_fields'] ) ? $GLOBALS['filter_calls']['wpcpm_mentors_fields'] : 0;

$GLOBALS['filter_calls'] = array();
WPCPM_People_Privacy::export( 'mentor.site@example.org', 1 );
$named_for_none = isset( $GLOBALS['filter_calls']['wpcpm_mentors_fields'] ) ? $GLOBALS['filter_calls']['wpcpm_mentors_fields'] : 0;

ck( 'the Students columns\' names are read once a call for a person with three enrollments, and not at all for one with none', array( $named_for_three, $named_for_none ), array( 1, 0 ) );
ck( 'a mentor\'s export reads none of their students: no name, key or address of one', held( export_all( 'mentor.forty@example.org' )['items'], array( 'Student of Mentor M', 'enrSITE0000STU', 'student.1@example.org' ) ), array() );

$cost_one = WPCPM_People_Privacy::export( 'cost.person@example.org', 1 );
$cost_two = WPCPM_People_Privacy::export( 'cost.person@example.org', 2 );

ck( 'and the first person\'s export is two calls: 50 items and not done, then the other 18 and done', array( count( $cost_one['data'] ), $cost_one['done'], count( $cost_two['data'] ), $cost_two['done'], export_all( 'cost.person@example.org' )['pages'] ), array( 50, false, 18, true, 2 ) );

// The five lookups that find a person, by their arguments: none may read every record of its kind.
$GLOBALS['queries'] = array();
WPCPM_People_Privacy::export( 'cost.person@example.org', 1 );

$sorted = static function ( array $query ) {
	ksort( $query );

	return $query;
};
$common = array(
	'fields'           => 'ids',
	'numberposts'      => -1,
	'orderby'          => 'ID',
	'order'            => 'ASC',
	'suppress_filters' => true,
);
$both   = array( 'private', 'wpcpm_removed' );

ck(
	'the five lookups that find a person: the enrollments and the mentor records by the stored address and by the account, at both statuses, and the registrations by the hash of the address; every one of them, IDs alone',
	array_map( $sorted, array_slice( $GLOBALS['queries'], 0, 5 ) ),
	array_map(
		$sorted,
		array(
			array_merge( $common, array( 'post_type' => 'wpcpm_enrollment', 'post_status' => $both, 'meta_key' => '_wpcpm_enr_email', 'meta_value' => 'cost.person@example.org' ) ),
			array_merge( $common, array( 'post_type' => 'wpcpm_enrollment', 'post_status' => $both, 'author' => 70 ) ),
			array_merge( $common, array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => $both, 'meta_key' => '_wpcpm_mrec_email', 'meta_value' => 'cost.person@example.org' ) ),
			array_merge( $common, array( 'post_type' => 'wpcpm_mentor_rec', 'post_status' => $both, 'author' => 70 ) ),
			array_merge( $common, array( 'post_type' => 'wpcpm_stu_reg', 'post_status' => 'private', 'meta_key' => '_wpcpm_sreg_email', 'meta_value' => WPCPM_Student_Registration::email_hash( 'cost.person@example.org' ) ) ),
		)
	)
);

// What is found is read in one go, posts with their meta, before any record is read by itself. The stand-in sees
// the priming's call and its arguments, and every post read while the request does not hold it yet; it cannot see
// the database's own queries.
$GLOBALS['primes']      = array();
$GLOBALS['primed']      = array();
$GLOBALS['unprimed']    = array();
$GLOBALS['watch_reads'] = true;
WPCPM_People_Privacy::export( 'zdzblo@example.org', 1 );
$GLOBALS['watch_reads'] = false;

ck(
	'the records a lookup found are read in one go, posts with their meta and no terms: once for the enrollments, once for the mentor records, once for the registrations, a look-alike the database found among them',
	$GLOBALS['primes'],
	array(
		array( array( $p1, $p2, $p5, $p6, WPCPM_Enrollments::find_by_key( $e7 ) ), false, true ),
		array( array( $pm1, WPCPM_Mentor_Records::find_by_key( 'mntSITE0000000004' ), $pm5 ), false, true ),
		array( array( $r1, $r2 ), false, true ),
	)
);
ck( 'and no enrollment, mentor record or registration is read by itself before that', array_values( array_filter( array_keys( $GLOBALS['unprimed'] ), static function ( $read ) { return 1 === preg_match( '/^(wpcpm_enrollment|wpcpm_mentor_rec|wpcpm_stu_reg):/', $read ); } ) ), array() );

echo "\n=== Off: nothing calls into the class ===\n";

$naming = array();
$files  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );

foreach ( $files as $file ) {
	if ( '.php' !== substr( (string) $file, -4 ) || realpath( (string) $file ) === realpath( $class_file ) ) {
		continue;
	}

	// The code alone: a docblock may name the class, as the daily run's does.
	$code = '';

	foreach ( token_get_all( (string) file_get_contents( (string) $file ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
			$code .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
			continue;
		}

		$code .= is_array( $token ) ? $token[1] : $token;
	}

	if ( false !== strpos( $code, 'WPCPM_People_Privacy::' ) ) {
		$naming[] = str_replace( WPCPM_PLUGIN_DIR, '', (string) $file );
	}
}

sort( $naming );

// The person notes' store since fix 6: `add()` reads a record's mark and whether it reads erased itself, past the
// request's copy, behind the same `class_exists()` the others ask.
ck( 'only the mail layer, the enrollments\' store, the mentors\' teller, the mentor card, the mentor records, the files\' sync, People Fill, the people import and the person notes call the privacy class directly outside its own file', $naming, array( 'includes/class-wpcpm-mail.php', 'includes/modules/class-wpcpm-enrollments.php', 'includes/modules/class-wpcpm-mentor-assigned.php', 'includes/modules/class-wpcpm-mentor-card.php', 'includes/modules/class-wpcpm-mentor-records.php', 'includes/modules/class-wpcpm-people-files.php', 'includes/modules/class-wpcpm-people-fill.php', 'includes/modules/class-wpcpm-people-move.php', 'includes/modules/class-wpcpm-person-notes.php' ) );

echo "\n=== The eraser: the people it starts from ===\n";

// The people of the sections above, for what one erasure costs them.
$GLOBALS['late_world'] = wpcpm_test_world();

$changing_sentence = 'A record was being changed at that moment and was left as it is. Run the erasure again.';
$erasing_sentence  = 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.';
$airtable_sentence = 'Until the site keeps the record, erase this person\'s rows in Airtable too, or the next fill brings them back.';
$shared_sentence   = 'A stored file that is also another person\'s was left as it is.';
$failed_sentence   = 'A stored file could not be deleted. Run the erasure again.';
$removed_sentence  = 'The address is also stored on a removed record that another account holds, and was left there.';
$card_line         = WPCPM_People_Freeze::card_line();

/** A post a request killed half way left: its type, its title the key, an author, a few meta rows, and no key. */
function wpcpm_test_half( $type, $key, $author, array $meta ) {
	$id = wp_insert_post(
		array(
			'post_type'     => $type,
			'post_status'   => 'private',
			'post_title'    => $key,
			'post_author'   => $author,
			'post_date_gmt' => '2026-12-05 07:30:00',
		)
	);

	foreach ( $meta as $meta_key => $value ) {
		update_post_meta( $id, $meta_key, $value );
	}

	return $id;
}

/**
 * The fixture of the exporter, as it stood before its checks, and what only an erasure reads beside it: the person's
 * stored files reached the three ways (their enrollment's files, the fill's registry of their report row, what their
 * account authored), what their account keeps, a row that owes a mentor a telling, a feedback form's free text,
 * history rows of somebody else's enrollment that name the person as a mentor, and posts a request left half
 * written. Each of these is given to another person too, whose stay as they were. Site mode, not frozen, the
 * Administrator at the keyboard.
 *
 * @return array The posts made here, by name.
 */
function wpcpm_test_eraser_world() {
	global $p1, $e1, $p10, $e10, $m1, $mentor_b, $mentor_c;

	wpcpm_test_restore( $GLOBALS['fixture_world'] );
	WPCPM_People::$on        = true;
	$GLOBALS['current_user'] = 9;

	// The Administrator may upload files; no student may.
	$GLOBALS['caps'] = array( 9 => array( 'upload_files' => true ) );

	wpcpm_test_attachment( 98765, 51, '2026/12/zdzblo-shot.png' );     // The picture the person's enrollment names.
	wpcpm_test_attachment( 98766, 51, '2026/12/zdzblo-stray.png' );    // A picture of theirs that nothing names.
	wpcpm_test_attachment( 98767, 51, '2026/12/zdzblo-map.png' );      // The picture their account's own map names.
	wpcpm_test_attachment( 98768, 0, '2026/12/zdzblo-taken-off.png' ); // An Airtable copy taken off their enrollment.
	wpcpm_test_attachment( 98770, 9, '2026/12/admin-own-logo.png' );   // The Administrator's own.
	wpcpm_test_attachment( 98771, 52, '2026/12/student-b-shot.png' );  // Another student's, in the registry.
	wpcpm_test_attachment( 98772, 52, '2026/12/student-b-stray.png' ); // Another student's, named by nothing.

	$GLOBALS['private_files'] = array(
		'people/2026/0a1b2c3d.bin'     => 'REPORT-BYTES',
		'people/2026/registry-only.bin' => 'REGISTRY-BYTES',
		'people/2026/student-b.bin'     => 'STUDENT-B-BYTES',
	);

	// The fill's registry: what it listed and stored of the person's report row, and of another person's.
	$GLOBALS['opts']['wpcpm_people_files']         = array(
		'attPICTURE0000001' => array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Screenshot of the site',
			'name'   => 'shot.png',
			'type'   => 'image/png',
			'size'   => 1024,
			'stored' => array(
				'airtable'   => 'attPICTURE0000001',
				'attachment' => 98765,
				'name'       => 'shot.png',
			),
		),
		'attREPORT00000001' => array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Final report',
			'name'   => 'report.pdf',
			'type'   => 'application/pdf',
			'size'   => 20480,
			'stored' => array(
				'airtable' => 'attREPORT00000001',
				'path'     => 'people/2026/0a1b2c3d.bin',
				'sha256'   => 'SHA-MARKER-0a1b2c3d',
				'size'     => 20480,
				'name'     => 'report.pdf',
			),
		),
		'attTAKENOFF000001' => array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Screenshot of the site',
			'name'   => 'zdzblo-taken-off.png',
			'type'   => 'image/png',
			'size'   => 2048,
			'stored' => array(
				'airtable'   => 'attTAKENOFF000001',
				'attachment' => 98768,
				'name'       => 'zdzblo-taken-off.png',
			),
		),
		'attREGPRIVATE0001' => array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Final report',
			'name'   => 'zdzblo-registry.pdf',
			'type'   => 'application/pdf',
			'size'   => 4096,
			'stored' => array(
				'airtable' => 'attREGPRIVATE0001',
				'path'     => 'people/2026/registry-only.bin',
				'sha256'   => 'SHA-MARKER-registry',
				'size'     => 4096,
				'name'     => 'zdzblo-registry.pdf',
			),
		),
		'attFAILED00000001' => array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Screenshot of the site',
			'name'   => 'zdzblo-failed.png',
			'type'   => 'image/png',
			'size'   => 512,
			'failed' => 'http_404',
			'tried'  => 'sha-of-a-link',
		),
		'attSTUDENTB000001' => array(
			'row'    => 'recREPORTSB000001',
			'column' => 'Screenshot of the site',
			'name'   => 'student-b-shot.png',
			'type'   => 'image/png',
			'size'   => 1024,
			'stored' => array(
				'airtable'   => 'attSTUDENTB000001',
				'attachment' => 98771,
				'name'       => 'student-b-shot.png',
			),
		),
	);
	$GLOBALS['opt_autoload']['wpcpm_people_files'] = false;

	// What each account keeps: the person's, and another student's, each by the name its writer keeps it under.
	foreach ( array( 51 => 'ZDZBLO', 52 => 'STUDENT-B' ) as $uid => $tag ) {
		$GLOBALS['umeta'][ $uid ] = array(
			'nickname'                   => array( 51 === $uid ? 'Źdźbło Łąkowe' : 'Student B' ),
			'wpcpm_flash'                => array( array( 'report' => array( 'typed' => 'FLASH-' . $tag . ' typed and not saved', 'until' => 1765000000 ) ) ),
			'wpcpm_student_pending_sent' => array( '1764900000' ),
			'wpcpm_student_pending_owed' => array( array( 'at' => 1764900000, 'reason' => 'OWED-' . $tag . ' refused', 'kind' => 'retry' ) ),
			'wpcpm_people_invite_owed'   => array( '1764800000' ),
			'wpcpm_report_permissions'   => array(
				array(
					'consents' => array( 'quote' => 'yes', 'photo' => 'no' ),
					'wording'  => 'PERMISSIONS-' . $tag . ' wording shown',
					'quote'    => 51 === $uid ? 'Mój cytat do raportu' : 'A quote of Student B',
					'at'       => 1764700000,
				),
			),
			'_wpcpm_report_images'       => array( array( 'Screenshot of the site' => 51 === $uid ? 98767 : 98772 ) ),
			'wpcpm_student_record_id'    => array( 51 === $uid ? $e1 : $e10 ),
			'wpcpm_last_sign_in'         => array( '1764600000' ),
		);
	}

	// Rows that owe a mentor a telling: one of the person's enrollment, one of another person's.
	$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . $e1 ]  = array(
		'mentor' => $mentor_b,
		'token'  => 'token-person',
	);
	$GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . $e10 ] = array(
		'mentor' => $mentor_b,
		'token'  => 'token-student-b',
	);

	// The feedback form's free text, kept on the enrollment as the forms keep it.
	$feedback                                       = WPCPM_Enrollments::get( $p1 )['feedback'];
	$feedback['form-1']['answers']['What would you change?'] = 'Więcej spotkań na żywo';
	made( WPCPM_Enrollments::patch( $p1, array( 'feedback' => $feedback ), 9, 'manager' ), 'the feedback\'s free text' );

	// A removed note of the person's enrollment.
	$note_removed                                   = made( WPCPM_Person_Notes::add( $e1, 'Removed note about the person', 9 ), 'the removed note' );
	$GLOBALS['posts'][ $note_removed ]->post_status = 'wpcpm_removed';

	// Rows of somebody else's enrollment written before the store kept mentors by key: the person, as a mentor, named
	// in the words; one whose data names other keys; one that names a mentor whose name begins with the person's.
	$named_row  = history_row( $e10, 'enrollment_changed', 'Mentor changed from 架空 花子 to Mentor B.', array( 'mentor' => array( 'from' => $m1, 'to' => $mentor_b ) ), 9 );
	$longer_row = history_row( $e10, 'enrollment_changed', 'Mentor changed from 架空 花子 to 架空 花子太郎.', array( 'mentor' => array( 'from' => $m1, 'to' => $mentor_c ) ), 9 );
	$other_row  = history_row( $e10, 'enrollment_changed', 'Mentor changed from 架空 花子 to Mentor B.', array( 'mentor' => array( 'from' => $mentor_c, 'to' => $mentor_b ) ), 9 );

	// Posts a request killed half way left: at the person's address two hours before, by their account, a mentor
	// record at their address; and others' at another address and at a look-alike.
	$half_here      = wpcpm_test_half( 'wpcpm_enrollment', 'enrSITE00000000H1', 0, array( '_wpcpm_enr_name' => 'Źdźbło half written', '_wpcpm_enr_email' => 'zdzblo@example.org' ) );
	$half_account   = wpcpm_test_half( 'wpcpm_enrollment', 'enrSITE00000000H2', 51, array( '_wpcpm_enr_name' => 'Źdźbło half written by the account', '_wpcpm_enr_email' => 'zdzblo.other@example.org' ) );
	$half_mentor    = wpcpm_test_half( 'wpcpm_mentor_rec', 'mntSITE00000000H3', 0, array( '_wpcpm_mrec_state' => 'active', '_wpcpm_mrec_name' => 'Źdźbło half written mentor', '_wpcpm_mrec_email' => 'zdzblo@example.org' ) );
	$half_other     = wpcpm_test_half( 'wpcpm_enrollment', 'enrSITE00000000H4', 0, array( '_wpcpm_enr_name' => 'Student B half written', '_wpcpm_enr_email' => 'student.b@example.org' ) );
	$half_lookalike = wpcpm_test_half( 'wpcpm_enrollment', 'enrSITE00000000H5', 0, array( '_wpcpm_enr_name' => 'Student C half written', '_wpcpm_enr_email' => 'zdzbło@example.org' ) );

	// A row that owes the person, as a mentor, a telling about another student.
	$GLOBALS['opts']['wpcpm_people_mentee_owed_enrSITE000000000B'] = array(
		'mentor' => $m1,
		'token'  => 'token-owes-the-person',
	);

	// Registrations of the person beside the two the fixture sent from the address: one from the address whose link
	// was never followed, and one from each of two other addresses of theirs whose outcome names their enrollment, as
	// the one written and as the one tried. Another person's from another address names that person's enrollment, and
	// one names the person's key one letter case apart: neither is theirs.
	$reg_unconfirmed = WPCPM_Student_Registration::store( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'study' => 'UNCONFIRMED-MARKER' ), WPCPM_Student_Registration::STATE_UNCONFIRMED, array(), array() );
	$reg_other       = WPCPM_Student_Registration::store( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo.uni@example.org', 'study' => 'OTHER-ADDRESS-MARKER' ), 'waiting', array(), array( 'sentence' => 'I agree to the Privacy Policy.', 'at' => 1764400000, 'ip' => '198.51.100.0', 'agent' => 'Other Browser/2.0' ) );
	WPCPM_Student_Registration::set_state( $reg_other, 'written', array( 'enrollment' => $e1 ) );
	$reg_tried = WPCPM_Student_Registration::store( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo.try@example.org', 'study' => 'TRIED-MARKER' ), 'waiting', array(), array() );
	WPCPM_Student_Registration::set_state( $reg_tried, 'failed', array( 'enrollment_try' => $e1 ) );
	$reg_student_b = WPCPM_Student_Registration::store( array( 'name' => 'Student B', 'email' => 'student.b.home@example.org', 'study' => 'STUDENT-B-REGISTRATION' ), 'waiting', array(), array() );
	WPCPM_Student_Registration::set_state( $reg_student_b, 'written', array( 'enrollment' => $e10 ) );
	$reg_cased = WPCPM_Student_Registration::store( array( 'name' => 'Student M', 'email' => 'student.m@example.org', 'study' => 'CASED-KEY-MARKER' ), 'waiting', array(), array() );
	WPCPM_Student_Registration::set_state( $reg_cased, 'written', array( 'enrollment' => strtolower( $e1 ) ) );

	$GLOBALS['calls']            = array();
	$GLOBALS['queries']          = array();
	$GLOBALS['lookups']          = array();
	$GLOBALS['fired']            = array();
	$GLOBALS['wpdb']->statements = array();
	WPCPM_People::$asked         = 0;

	return compact( 'note_removed', 'named_row', 'longer_row', 'other_row', 'half_here', 'half_account', 'half_mentor', 'half_other', 'half_lookalike', 'reg_unconfirmed', 'reg_other', 'reg_tried', 'reg_student_b', 'reg_cased' );
}

/** Where a text stands in every store, as a list of places: the account's own name keys aside, which are WordPress's. */
function wpcpm_test_where( $needle ) {
	$pattern = '/(?<![\p{L}\p{N}._@+\-])' . preg_quote( $needle, '/' ) . '(?![\p{L}\p{N}_@\-]|\.[\p{L}\p{N}])/iu';
	$places  = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		foreach ( array( 'post_title', 'post_content', 'post_name' ) as $field ) {
			if ( preg_match( $pattern, (string) $post->$field ) ) {
				$places[] = 'post ' . $id . ' ' . $field;
			}
		}
	}

	foreach ( $GLOBALS['pmeta'] as $id => $metas ) {
		foreach ( $metas as $key => $rows ) {
			if ( preg_match( $pattern, serialize( $rows ) ) ) {
				$places[] = 'post meta ' . $id . ' ' . $key;
			}
		}
	}

	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( preg_match( $pattern, $name ) || preg_match( $pattern, serialize( $value ) ) ) {
			$places[] = 'option ' . $name;
		}
	}

	foreach ( $GLOBALS['umeta'] as $uid => $metas ) {
		foreach ( $metas as $key => $rows ) {
			if ( ! in_array( $key, array( 'nickname', 'first_name', 'last_name' ), true ) && preg_match( $pattern, serialize( $rows ) ) ) {
				$places[] = 'user meta ' . $uid . ' ' . $key;
			}
		}
	}

	foreach ( $GLOBALS['private_files'] as $path => $bytes ) {
		if ( preg_match( $pattern, $path . ' ' . $bytes ) ) {
			$places[] = 'private file ' . $path;
		}
	}

	return $places;
}

/** Each post and its meta, by ID, as one value each. */
function wpcpm_test_posts_now( array $ids ) {
	$out = array();

	foreach ( $ids as $id ) {
		$out[ $id ] = isset( $GLOBALS['posts'][ $id ] ) ? serialize( array( $GLOBALS['posts'][ $id ], isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array() ) ) : null;
	}

	return $out;
}

/** The IDs of the history rows of some records, as the audit lists them. */
function wpcpm_test_row_ids( array $enrollments, array $mentors ) {
	$ids = array();

	foreach ( $enrollments as $key ) {
		$ids = array_merge( $ids, array_column( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ), 'id' ) );
	}

	foreach ( $mentors as $key ) {
		$ids = array_merge( $ids, array_column( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ), 'id' ) );
	}

	return $ids;
}

/** The lock statements a call sent that write: a take, a hold longer or a let go. */
function wpcpm_test_lock_writes() {
	return count( array_filter( $GLOBALS['wpdb']->statements, static function ( $sql ) { return 1 === preg_match( '/^(INSERT|UPDATE|DELETE)/', $sql ); } ) );
}

/** The attachments deleted and the private files forgotten, in the order asked, each as its ID or path. */
function wpcpm_test_file_deletes() {
	$out = array();

	foreach ( $GLOBALS['calls'] as $call ) {
		if ( 'wp_delete_attachment' === $call[0] ) {
			$out[] = $call[1][0] . ( true === $call[1][1] ? ' for good' : ' trashed' );
		} elseif ( 'forget' === $call[0] ) {
			$out[] = $call[1][0];
		}
	}

	return $out;
}

$w = wpcpm_test_eraser_world();

ck(
	'the fixture: the user meta keys are the classes\' own names',
	array( WPCPM_Flash::META, WPCPM_Student_Graduation::META_SENT, WPCPM_Student_Graduation::META_OWED, WPCPM_People_Accounts::META_INVITE_OWED, WPCPM_Student_Feedback::META_REPORT_PERMISSIONS, WPCPM_Student_Report_Form::META_IMAGES, WPCPM_Mentor_Assigned::OWED_PREFIX, WPCPM_People_Files::OPT ),
	array( 'wpcpm_flash', 'wpcpm_student_pending_sent', 'wpcpm_student_pending_owed', 'wpcpm_people_invite_owed', 'wpcpm_report_permissions', '_wpcpm_report_images', 'wpcpm_people_mentee_owed_', 'wpcpm_people_files' )
);
ck( 'the fixture: the person\'s enrollment holds the feedback\'s free text and the removed note is removed', array( WPCPM_Enrollments::get( $p1 )['feedback']['form-1']['answers']['What would you change?'], get_post_status( $w['note_removed'] ) ), array( 'Więcej spotkań na żywo', 'wpcpm_removed' ) );

echo "\n=== The eraser: a person erased, in site mode ===\n";

$before_e1 = WPCPM_Enrollments::get( $p1 );
$before_e2 = WPCPM_Enrollments::get( $p2 );
$before_e6 = WPCPM_Enrollments::get( $p6 );
$before_m1 = WPCPM_Mentor_Records::get( $pm1 );
$before_e5 = WPCPM_Enrollments::get( $p5 );
$before_m5 = WPCPM_Mentor_Records::get( $pm5 );

$moved_before  = array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) { return 'enrollment_moved' === $row['kind']; } ) )[0];
$state_before  = array_values( array_filter( WPCPM_Institution_Audit::entries_for_mentor_rec( $m1, 0 ), static function ( $row ) { return isset( $row['data']['note'] ); } ) )[0];
$person_posts  = array_merge(
	array( $p1, $p2, $p6, $pm1, $r1, $r2, $w['reg_unconfirmed'], $w['reg_other'], $w['reg_tried'], 98765, 98766, 98767, 98768, $note_new, $note_old, $note_mentor, $w['note_removed'], $w['half_here'], $w['half_account'], $w['half_mentor'] ),
	wpcpm_test_row_ids( array( $e1, $e2, $e6 ), array( $m1 ) )
);
$others_before = wpcpm_test_posts_now( array_values( array_diff( array_keys( $GLOBALS['posts'] ), $person_posts ) ) );
$posts_before  = array_keys( $GLOBALS['posts'] );
$umeta_52_before = $GLOBALS['umeta'][52];

$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the answer: items removed, none retained, no message, done', $answer, array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ) );

// A post deleted where it should have been erased reads as "gone" in every field, so each check below says so.
$after_e1 = WPCPM_Enrollments::get( $p1 );
$after_e1 = is_array( $after_e1 ) ? $after_e1 : array_fill_keys( array_keys( $before_e1 ), 'gone' );
$blanked  = array( 'name', 'email', 'username', 'reason', 'answers', 'files', 'registration', 'access', 'alumni', 'feedback', 'help_desk' );
$kept     = array( 'key', 'track', 'status', 'state', 'current', 'closed_from', 'institution', 'mentor', 'tutor', 'start', 'end', 'hours', 'edited', 'graduates_on', 'mailed', 'airtable', 'source', 'user_id', 'removed' );

ck( 'the enrollment the account holds is "Erased": every personal field blank, the feedback\'s free text among them', array_intersect_key( $after_e1, array_flip( $blanked ) ), array( 'name' => 'Erased', 'email' => '', 'username' => '', 'reason' => '', 'answers' => array(), 'files' => array(), 'registration' => array(), 'access' => '', 'alumni' => array(), 'feedback' => array(), 'help_desk' => '' ) );
// The store keeps the tutor's name for the counts by tutor and blanks the tutor's address and the school's contacts, and
// clears the graduation date beside the sealed code.
$kept_e1             = array_intersect_key( $before_e1, array_flip( $kept ) );
$kept_e1['tutor']    = array_merge( $kept_e1['tutor'], array( 'email' => '', 'official' => array() ) );
$kept_e1['graduates_on'] = '';

ck( 'and it keeps what the counts read, its key, track, state, school, mentor, the tutor\'s name, dates and hours as they were', array_intersect_key( $after_e1, array_flip( $kept ) ), $kept_e1 );
ck( 'its graduation keeps its date, its certificate day and its track, and no code', $after_e1['graduation'], array( 'date' => '2027-01-20', 'code_date' => '2027-01-22', 'track' => 'track-a' ) );
ck(
	'the removed enrollment the address holds and the one whose account is gone are "Erased" too, the first still removed',
	array( WPCPM_Enrollments::get( $p2 )['name'], WPCPM_Enrollments::get( $p2 )['email'], get_post_status( $p2 ), WPCPM_Enrollments::get( $p6 )['name'], WPCPM_Enrollments::get( $p6 )['email'], array_intersect_key( WPCPM_Enrollments::get( $p2 ), array_flip( array( 'state', 'track', 'key' ) ) ) === array_intersect_key( $before_e2, array_flip( array( 'state', 'track', 'key' ) ) ), array_intersect_key( WPCPM_Enrollments::get( $p6 ), array_flip( array( 'state', 'track', 'key' ) ) ) === array_intersect_key( $before_e6, array_flip( array( 'state', 'track', 'key' ) ) ) ),
	array( 'Erased', '', 'wpcpm_removed', 'Erased', '', true, true )
);

$after_m1 = WPCPM_Mentor_Records::get( $pm1 );
$m_kept   = array( 'key', 'state', 'country', 'languages', 'expertise', 'hours', 'application', 'since', 'airtable', 'source', 'user_id', 'removed' );

ck( 'the mentor record is "Erased": its name, address, profile, sponsorship, answers and help desk link', array_intersect_key( $after_m1, array_flip( array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' ) ) ), array( 'name' => 'Erased', 'email' => '', 'profile' => '', 'sponsorship' => array(), 'answers' => array(), 'help_desk' => '' ) );
ck( 'and it keeps its key, state, country, languages, expertise, hours, application and since', array_intersect_key( $after_m1, array_flip( $m_kept ) ), array_intersect_key( $before_m1, array_flip( $m_kept ) ) );

$moved_after = array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) use ( $moved_before ) { return $row['id'] === $moved_before['id']; } ) )[0];
$state_after = array_values( array_filter( WPCPM_Institution_Audit::entries_for_mentor_rec( $m1, 0 ), static function ( $row ) use ( $state_before ) { return $row['id'] === $state_before['id']; } ) )[0];

ck( 'the fixture: the move to Dropped out kept its reason in its words and its data, and a note', array( $moved_before['message'], $moved_before['data']['reason'], $moved_before['data']['note'] ), array( 'Moved from Enrolled to Dropped out: Moved away.', 'Moved away', 'Told us by email & "by phone"' ) );
ck( 'the move\'s row now reads "Moved from Enrolled to Dropped out.", its reason and its note blank', array( $moved_after['message'], $moved_after['data'] ), array( 'Moved from Enrolled to Dropped out.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => '', 'note' => '' ) ) );
ck( 'and keeps its kind, ground, actor, subject, evidence and time', array_diff_key( $moved_after, array_flip( array( 'message', 'data' ) ) ), array_diff_key( $moved_before, array_flip( array( 'message', 'data' ) ) ) );
ck( 'the mentor record\'s row of its Make inactive keeps its words and loses its note alone', array( $state_after['message'], $state_after['data'], array_diff_key( $state_after, array_flip( array( 'data' ) ) ) === array_diff_key( $state_before, array_flip( array( 'data' ) ) ) ), array( $state_before['message'], array_merge( $state_before['data'], array( 'note' => '' ) ), true ) );

ck( 'the notes about the person are gone for good, the removed one too, and none of their meta is left', array( get_post( $note_new ), get_post( $note_old ), get_post( $w['note_removed'] ), get_post( $note_mentor ), isset( $GLOBALS['pmeta'][ $note_new ] ) || isset( $GLOBALS['pmeta'][ $w['note_removed'] ] ) || isset( $GLOBALS['pmeta'][ $note_mentor ] ) ), array( null, null, null, null, false ) );
ck( 'the registrations of the address are gone for good, with their consent and signals; another address\'s stays', array( get_post( $r1 ), get_post( $r2 ), isset( $GLOBALS['pmeta'][ $r1 ] ), isset( $GLOBALS['pmeta'][ $r2 ] ), null !== get_post( $r3 ) ), array( null, null, false, false, true ) );
ck( 'so is the one whose address was never confirmed', array( get_post( $w['reg_unconfirmed'] ), isset( $GLOBALS['pmeta'][ $w['reg_unconfirmed'] ] ) ), array( null, false ) );
ck( 'and those sent from other addresses whose outcome names the person\'s enrollment, as written or as tried; another person\'s from another address, and one naming a key one letter case apart, stay', array( get_post( $w['reg_other'] ), get_post( $w['reg_tried'] ), isset( $GLOBALS['pmeta'][ $w['reg_other'] ] ), null !== get_post( $w['reg_student_b'] ), null !== get_post( $w['reg_cased'] ) ), array( null, null, false, true, true ) );

ck(
	'every stored file is deleted once: the picture and the private file the enrollment names, the registry\'s copy taken off it and its file the registry alone names, the account\'s own picture and the picture it authored that nothing names',
	wpcpm_test_file_deletes(),
	array( '98765 for good', 'people/2026/0a1b2c3d.bin', '98768 for good', 'people/2026/registry-only.bin', '98767 for good', '98766 for good' )
);
ck( 'they are gone; the Administrator\'s own media and another student\'s pictures and file stay', array( get_post( 98765 ), get_post( 98766 ), get_post( 98767 ), get_post( 98768 ), array_keys( $GLOBALS['private_files'] ), null !== get_post( 98770 ), null !== get_post( 98771 ), null !== get_post( 98772 ) ), array( null, null, null, null, array( 'people/2026/student-b.bin' ), true, true, true ) );
ck( 'the registry forgets every entry of the person\'s report row, one never stored among them, and keeps another person\'s', array_keys( $GLOBALS['opts']['wpcpm_people_files'] ), array( 'attSTUDENTB000001' ) );

ck( 'the account keeps no typing, no Feedback form 3 stamp, no owed move or invitation, no consent stamp and no map of pictures', array_keys( $GLOBALS['umeta'][51] ), array( 'nickname', 'wpcpm_student_record_id', 'wpcpm_last_sign_in' ) );
ck( 'its name in WordPress\'s own nickname stays, as the account and its address do', array( get_user_meta( 51, 'nickname', true ), $GLOBALS['users'][51]->user_email ), array( 'Źdźbło Łąkowe', 'Zdzblo@Example.org' ) );
ck( 'another student\'s account keeps all it held', $GLOBALS['umeta'][52], $umeta_52_before );

ck( 'the row that owed a mentor a telling about the person is gone, and so is the row that owed the person, as a mentor, a telling about another student; another person\'s stays', array( array_key_exists( 'wpcpm_people_mentee_owed_' . $e1, $GLOBALS['opts'] ), array_key_exists( 'wpcpm_people_mentee_owed_enrSITE000000000B', $GLOBALS['opts'] ), $GLOBALS['opts'][ 'wpcpm_people_mentee_owed_' . $e10 ] ), array( false, false, array( 'mentor' => $mentor_b, 'token' => 'token-student-b' ) ) );

ck(
	'an older row of another person\'s enrollment whose data names the record as a mentor says it again as the store writes it, by keys only; one whose data names other keys is left',
	array( get_post( $w['named_row'] )->post_content, get_post( $w['longer_row'] )->post_content, get_post( $w['other_row'] )->post_content ),
	array( 'Mentor changed from mntSITE0000000001 to mntSITE0000000002.', 'Mentor changed from mntSITE0000000001 to mntSITE0000000003.', 'Mentor changed from 架空 花子 to Mentor B.' )
);
ck(
	'and each is drawn with the record\'s name, "Erased", and the other mentor\'s name as their records hold them',
	array_map( static function ( $id ) { return WPCPM_Enrollments::history_sentence( array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $GLOBALS['e10'], 0 ), static function ( $row ) use ( $id ) { return $row['id'] === $id; } ) )[0] ); }, array( $w['named_row'], $w['longer_row'] ) ),
	array( 'Mentor changed from Erased to Mentor B.', 'Mentor changed from Erased to Mentor C.' )
);

ck( 'the posts left half written at the address, by the account and as a mentor record at the address are gone; another address\'s and a look-alike\'s stay', array( get_post( $w['half_here'] ), get_post( $w['half_account'] ), get_post( $w['half_mentor'] ), null !== get_post( $w['half_other'] ), null !== get_post( $w['half_lookalike'] ) ), array( null, null, null, true, true ) );

$after_e5 = WPCPM_Enrollments::get( $p5 );
$after_m5 = WPCPM_Mentor_Records::get( $pm5 );

ck( 'an enrollment stored at the address that another account holds loses the address and nothing else', array( $after_e5['email'], array_diff_key( $after_e5, array( 'email' => true ) ) === array_diff_key( $before_e5, array( 'email' => true ) ) ), array( '', true ) );
ck( 'and so does such a mentor record', array( $after_m5['email'], array_diff_key( $after_m5, array( 'email' => true ) ) === array_diff_key( $before_m5, array( 'email' => true ) ) ), array( '', true ) );
ck( 'each keeps its notes, and its history gains the store\'s one row', array( count( WPCPM_Person_Notes::for_key( $e5 ) ), WPCPM_Institution_Audit::entries_for_enrollment( $e5, 1 )[0]['message'], WPCPM_Institution_Audit::entries_for_mentor_rec( $m5, 1 )[0]['message'] ), array( 1, 'Email address changed.', 'Email address changed.' ) );

$others_after = wpcpm_test_posts_now( array_keys( $others_before ) );
$changed      = array();

foreach ( $others_before as $id => $was ) {
	if ( $others_after[ $id ] !== $was ) {
		$changed[] = $id;
	}
}

sort( $changed );
$expected_changed = array( $p5, $pm5, $w['named_row'], $w['longer_row'] );
sort( $expected_changed );

ck( 'every other post is as it was, byte for byte, but the address taken off the two records another account holds and the two rows that named the person: nothing of anybody else is gone', array( $changed, array_keys( array_filter( $others_after, 'is_null' ) ) ), array( $expected_changed, array() ) );
ck(
	'and of those, only the address and the words changed',
	array(
		array_keys( array_diff_assoc( array_map( 'serialize', unserialize( $others_before[ $p5 ] )[1] ), array_map( 'serialize', $GLOBALS['pmeta'][ $p5 ] ) ) ),
		array_keys( array_diff_assoc( array_map( 'serialize', unserialize( $others_before[ $pm5 ] )[1] ), array_map( 'serialize', $GLOBALS['pmeta'][ $pm5 ] ) ) ),
		unserialize( $others_before[ $w['named_row'] ] )[1] === $GLOBALS['pmeta'][ $w['named_row'] ],
		unserialize( $others_before[ $w['longer_row'] ] )[1] === $GLOBALS['pmeta'][ $w['longer_row'] ],
	),
	array( array( '_wpcpm_enr_email' ), array( '_wpcpm_mrec_email' ), true, true )
);

$new_rows = array_values( array_diff( array_keys( $GLOBALS['posts'] ), $posts_before ) );

ck(
	'the eraser writes no history row of its own: the stores write theirs, one for each record erased and each address taken off',
	array_map( static function ( $id ) { return $GLOBALS['posts'][ $id ]->post_type . ': ' . $GLOBALS['posts'][ $id ]->post_content; }, $new_rows ),
	array( 'wpcpm_audit_entry: Erased at the person\'s request.', 'wpcpm_audit_entry: Erased at the person\'s request.', 'wpcpm_audit_entry: Erased at the person\'s request.', 'wpcpm_audit_entry: Erased.', 'wpcpm_audit_entry: Email address changed.', 'wpcpm_audit_entry: Email address changed.' )
);
ck( 'the whole erasure ran in one batch of the views, every write inside it', array( WPCPM_People_Views::$batches, array_values( array_filter( $GLOBALS['calls'], static function ( $call ) { return ! $call[2]; } ) ) ), array( 1, array() ) );
ck( 'no lock is left held and no statement went unmodeled', array( array_values( preg_grep( '/^wpcpm_(person_|mrec_|sreg_lock_)/', array_keys( $GLOBALS['opts'] ) ) ), $GLOBALS['wpdb']->unmodeled ), array( array(), array() ) );
ck( 'no email was sent and nothing asked of another site', array( $GLOBALS['mails'], $GLOBALS['remote'] ), array( array(), array() ) );

echo "\n=== The eraser: the search ===\n";

$person_markers = array(
	'Źdźbło',
	'Pădure Înaltă',
	'الواحة الخضراء',
	'架空 花子',
	'zdzblo@example.org',
	'zdzblo.school@example.org',
	'zdzblo.home@example.org',
	'zdzblo.other@example.org',
	'zdzblo-example',
	'Odpowiedź',
	'Informatyka',
	'Rampă de acces',
	'Moved away',
	'Told us by email',
	'Asked for a break',
	'Called on Monday',
	'Brought over',
	'Good with beginners',
	'Removed note about the person',
	'Więcej spotkań na żywo',
	'Are you a teacher?',
	'shot.png',
	'report.pdf',
	'zdzblo-shot.png',
	'zdzblo-stray.png',
	'zdzblo-map.png',
	'zdzblo-taken-off.png',
	'zdzblo-registry.pdf',
	'zdzblo-failed.png',
	'REPORT-BYTES',
	'REGISTRY-BYTES',
	'https://example.org/help/1',
	'https://example.org/help/2',
	'tutor.a@example.org',
	'203.0.113.0',
	'Suite Browser/1.0 (test)',
	'I agree to the Privacy Policy.',
	'SIGNAL-MARKER',
	'OUTCOME-MARKER',
	'TITLE-MARKER',
	'IMPORT-KEY-MARKER',
	'CODE-MARKER-SEALED',
	'CODE-MARKER-CLEAR',
	'CODE-MARKER-PADDED',
	'CODE-MARKER-REGISTRATION',
	'CODE-MARKER-ALUMNI',
	'CODE-MARKER-FEEDBACK',
	'CODE-MARKER-MENTOR',
	'CODE-MARKER-SPONSORSHIP',
	'FLASH-ZDZBLO',
	'OWED-ZDZBLO',
	'PERMISSIONS-ZDZBLO',
	'Mój cytat do raportu',
	'UNCONFIRMED-MARKER',
	'OTHER-ADDRESS-MARKER',
	'TRIED-MARKER',
	'198.51.100.0',
	'Other Browser/2.0',
	'token-owes-the-person',
	WPCPM_Student_Registration::email_hash( 'zdzblo.uni@example.org' ),
	WPCPM_Student_Registration::email_hash( 'zdzblo.try@example.org' ),
	WPCPM_Student_Registration::email_hash( 'zdzblo@example.org' ),
	substr( WPCPM_Student_Registration::email_hash( 'zdzblo@example.org' ), 0, 32 ),
	wp_hash( 'zdzblo.school@example.org' ),
);
$left = array();

foreach ( $person_markers as $marker ) {
	$places = wpcpm_test_where( $marker );

	if ( array() !== $places ) {
		$left[ $marker ] = $places;
	}
}

ck(
	'after one erasure no store holds anything of the person, the tutor\'s address on their erased enrollment included, but the person\'s name in a row whose data names other mentors',
	$left,
	array(
		'架空 花子' => array( 'post ' . $w['other_row'] . ' post_content' ),
	)
);

$others_markers = array( 'Student B', 'Sekret-Student-B', 'A note about Student B', 'student.b@example.org', 'Mentor E', 'Mentor-E-Country', 'Student C', 'Student D', 'Student E', 'Student F', 'Student K', 'Lookalike-needs-K', 'Mentor B', 'Mentor C', 'Mentor D', 'Mentor K', 'zdzbło@example.org', 'łakowe@example.org', 'xzdzblo@example.org', 'zdzblo@example.org.example', 'other.address@example.org', 'student-b-shot.png', 'student-b-stray.png', 'STUDENT-B-BYTES', 'admin-own-logo.png', 'FLASH-STUDENT-B', 'OWED-STUDENT-B', 'PERMISSIONS-STUDENT-B', 'A quote of Student B', 'token-student-b', 'Student B half written', 'Student C half written', 'Tutor A', 'STUDENT-B-REGISTRATION', 'CASED-KEY-MARKER', 'Student M' );
$gone           = array();

foreach ( $others_markers as $marker ) {
	if ( array() === wpcpm_test_where( $marker ) ) {
		$gone[] = $marker;
	}
}

ck( 'and every other person of the fixture is still there: each of their markers is found', $gone, array() );

$world_on = wpcpm_test_world();
$steady_on = wpcpm_test_world_steady();

echo "\n=== The eraser: the same with the setting off ===\n";

wpcpm_test_eraser_world();
WPCPM_People::$on = false;
$off_answer       = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
WPCPM_People::$on = true;

ck( 'with the setting off the eraser makes the same writes', wpcpm_test_world_steady() === $steady_on, true );
ck( 'and its answer says the rows in Airtable must be erased too, letter for letter', $off_answer, array( 'items_removed' => true, 'items_retained' => false, 'messages' => array( $airtable_sentence ), 'done' => true ) );
ck( 'the mode is asked once, for that sentence, and decides nothing else', WPCPM_People::$asked, 1 );

echo "\n=== The eraser: a second call ===\n";

wpcpm_test_restore( $world_on );
$second = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a second erase() finds nothing left: nothing removed or retained, no message, done', $second, array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
ck( 'and writes nothing: no writer called, no lock taken, every store as the first call left it', array( writes(), wpcpm_test_lock_writes(), wpcpm_test_world_steady() === $steady_on ), array( array(), 0, true ) );

echo "\n=== The eraser: a record being changed ===\n";

$w            = wpcpm_test_eraser_world();
$token_person = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 51 ), 30 );
$token_mentor = WPCPM_Lock::take( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, 30 );
$held_ids     = array_merge( array( $p1, $pm1, $note_new, $note_old, $w['note_removed'], $note_mentor, 98765, 98768 ), wpcpm_test_row_ids( array( $e1 ), array( $m1 ) ) );
$held_before  = wpcpm_test_posts_now( $held_ids );
$registry_was = $GLOBALS['opts']['wpcpm_people_files'];
$GLOBALS['wpdb']->statements = array();
$held         = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the person\'s lock and the mentor\'s held elsewhere: the others erased, those two retained with one sentence, done', $held, array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true ) );
ck( 'that enrollment and that mentor record are untouched, with their notes, their files and their history', wpcpm_test_posts_now( $held_ids ) === $held_before, true );
ck( 'and so are their row that owes a mentor a telling, their file in the private store and their registry entries', array( array_key_exists( 'wpcpm_people_mentee_owed_' . $e1, $GLOBALS['opts'] ), isset( $GLOBALS['private_files']['people/2026/0a1b2c3d.bin'] ), $GLOBALS['opts']['wpcpm_people_files'] === $registry_was ), array( true, true, true ) );
ck( 'while the other enrollments are erased in the same call', array( WPCPM_Enrollments::get( $p2 )['name'], WPCPM_Enrollments::get( $p6 )['name'] ), array( 'Erased', 'Erased' ) );

WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 51 ), $token_person );
WPCPM_Lock::release( WPCPM_Mentor_Records::LOCK_PREFIX . $m1, $token_mentor );
$released = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'once the locks are let go, the next call erases them', array( $released, WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Mentor_Records::get( $pm1 )['name'], get_post( 98765 ), array_key_exists( 'wpcpm_people_mentee_owed_' . $e1, $GLOBALS['opts'] ) ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), 'Erased', 'Erased', null, false ) );

echo "\n=== The eraser: the lock held while the notes go ===\n";

$w         = wpcpm_test_eraser_world();
$held_at   = array();
$held_lock = array(
	$e1 => WPCPM_Enrollments::lock_name( 51 ),
	$m1 => WPCPM_Mentor_Records::LOCK_PREFIX . $m1,
);

$GLOBALS['query_hook'] = static function ( $args ) use ( &$held_at, $held_lock ) {
	foreach ( $held_lock as $key => $lock ) {
		if ( WPCPM_Person_Notes::POST_TYPE === ( $args['post_type'] ?? '' ) && ( ( $args['meta_value'] ?? null ) === $key || ( $args['title'] ?? null ) === $key ) ) {
			$held_at[ $key ][] = WPCPM_Lock::until( $lock ) > time();
		}
	}
};
$whole                 = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['query_hook'] = null;

ck( 'every look for an enrollment\'s and a mentor record\'s notes is made with that record\'s lock held', array_map( 'array_unique', $held_at ), array( $e1 => array( true ), $m1 => array( true ) ) );
ck( 'the erasure nobody holds up finishes whole, and lets both locks go', array( $whole['done'], WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Mentor_Records::get( $pm1 )['name'], array_map( 'WPCPM_Lock::until', array_values( $held_lock ) ) ), array( true, 'Erased', 'Erased', array( 0, 0 ) ) );

echo "\n=== The eraser: a history row that cannot be changed ===\n";

$w            = wpcpm_test_eraser_world();
$refused_row  = array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) { return 'enrollment_moved' === $row['kind']; } ) )[0];
$GLOBALS['refuse_update'] = array( $refused_row['id'] );
$row_refused  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$row_now      = array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) use ( $refused_row ) { return $row['id'] === $refused_row['id']; } ) )[0];

ck( 'a row the log will not change is retained, with the sentence, and the call is done', $row_refused, array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true ) );
ck( 'the row is as it was, and its enrollment is left unerased so the next call finds it again', array( $row_now === $refused_row, WPCPM_Enrollments::get( $p1 )['name'] ), array( true, 'Źdźbło Łąkowe' ) );

$GLOBALS['refuse_update'] = array();
$row_again                = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call blanks the row and erases the enrollment', array( $row_again['items_retained'], WPCPM_Enrollments::get( $p1 )['name'], array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) use ( $refused_row ) { return $row['id'] === $refused_row['id']; } ) )[0]['data']['reason'] ), array( false, 'Erased', '' ) );

echo "\n=== The eraser: a file that cannot be deleted ===\n";

$w                           = wpcpm_test_eraser_world();
$GLOBALS['attachment_fails'] = array( 98765 );
$stuck                       = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a stored file whose delete fails is retained, with its sentence, and the call is done', $stuck, array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $failed_sentence ), 'done' => true ) );
ck( 'its enrollment is left unerased and its registry entry kept, so the next call finds the file again', array( WPCPM_Enrollments::get( $p1 )['name'], isset( $GLOBALS['opts']['wpcpm_people_files']['attPICTURE0000001'] ), null !== get_post( 98765 ) ), array( 'Źdźbło Łąkowe', true, true ) );

$GLOBALS['attachment_fails'] = array();
$unstuck                     = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call deletes it and erases the enrollment', array( $unstuck['items_retained'], get_post( 98765 ), WPCPM_Enrollments::get( $p1 )['name'], array_keys( $GLOBALS['opts']['wpcpm_people_files'] ) ), array( false, null, 'Erased', array( 'attSTUDENTB000001' ) ) );

echo "\n=== The eraser: a file that is also another person's ===\n";

$w = wpcpm_test_eraser_world();
wpcpm_test_attachment( 98780, 0, '2026/12/shared-copy.png' );
wpcpm_test_attachment( 98781, 52, '2026/12/student-b-named-by-the-person.png' );
$shared_files                             = WPCPM_Enrollments::get( $p1 )['files'];
$shared_files['Screenshot of the site'][] = array( 'airtable' => 'attSHAREDCOPY0001', 'attachment' => 98780, 'name' => 'shared-copy.png' );
$shared_files['Screenshot of the site'][] = array( 'airtable' => '', 'attachment' => 98781, 'name' => 'student-b-named-by-the-person.png' );
made( WPCPM_Enrollments::patch( $p1, array( 'files' => $shared_files ), 9, 'manager' ), 'the files the person shares' );
made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Screenshot of the site' => array( array( 'airtable' => 'attSHAREDCOPY0001', 'attachment' => 98780, 'name' => 'shared-copy.png' ) ) ) ), 9, 'manager' ), 'the file another person names' );
$GLOBALS['calls']                         = array();
$shared                                   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a file another person\'s enrollment also names, and a picture another account authored, are retained, with one sentence', $shared, array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $shared_sentence ), 'done' => true ) );
ck( 'neither is deleted; the other person\'s enrollment still names the first; the person\'s enrollment is erased and names neither', array( in_array( '98780 for good', wpcpm_test_file_deletes(), true ), in_array( '98781 for good', wpcpm_test_file_deletes(), true ), null !== get_post( 98780 ), null !== get_post( 98781 ), WPCPM_Enrollments::get( $p10 )['files']['Screenshot of the site'][0]['attachment'], WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Enrollments::get( $p1 )['files'] ), array( false, false, true, true, 98780, 'Erased', array() ) );

echo "\n=== The eraser: an Administrator's own media ===\n";

$w                                = wpcpm_test_eraser_world();
$GLOBALS['umeta'][9]['wpcpm_flash'] = array( array( 'settings' => array( 'typed' => 'ADMIN-FLASH' ) ) );
$admin                            = WPCPM_People_Privacy::erase( 'admin.nine@example.org' );

ck( 'an Administrator\'s address erased: their typing kept for a form goes, and nothing of their media', array( $admin, array_key_exists( 'wpcpm_flash', $GLOBALS['umeta'][9] ), null !== get_post( 98770 ), wpcpm_test_file_deletes() ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), false, true, array() ) );
ck( 'an account that holds no enrollment has no attachment looked up by author', count( array_filter( $GLOBALS['queries'], static function ( $query ) { return isset( $query['post_type'] ) && 'attachment' === $query['post_type']; } ) ), 0 );

echo "\n=== The eraser: a registration being worked on ===\n";

$w         = wpcpm_test_eraser_world();
$reg_lock  = WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' );
$reg_token = WPCPM_Lock::take( $reg_lock, WPCPM_Student_Registration::LOCK_TTL );
$reg_held  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the address\'s lock held: its registrations are retained, with the sentence, and the call is done', array( $reg_held, null !== get_post( $r1 ), null !== get_post( $r2 ) ), array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true ), true, true ) );

WPCPM_Lock::release( $reg_lock, $reg_token );
$reg_free = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'once it is let go, the next call deletes them and lets its own lock go', array( $reg_free['items_retained'], get_post( $r1 ), get_post( $r2 ), array_key_exists( $reg_lock, $GLOBALS['opts'] ) ), array( false, null, null, false ) );

echo "\n=== The eraser: a removed record another account holds ===\n";

$w = wpcpm_test_eraser_world();
made( WPCPM_Enrollments::remove( $e5, 9 ), 'the removal of the record another account holds' );
$e5_was          = wpcpm_test_posts_now( array( $p5 ) );
$removed_holder  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a removed record another account holds keeps the address no writer can take off it, retained with its sentence', array( $removed_holder, wpcpm_test_posts_now( array( $p5 ) ) === $e5_was ), array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $removed_sentence ), 'done' => true ), true ) );

echo "\n=== The eraser: a half-written post while its person's lock is held ===\n";

$w         = wpcpm_test_eraser_world();
$half_only = wpcpm_test_half( 'wpcpm_enrollment', 'enrSITE00000000H6', 0, array( '_wpcpm_enr_name' => 'Student L half written', '_wpcpm_enr_email' => 'half.only@example.org' ) );
$half_lock = WPCPM_Enrollments::lock_name( 0, 'half.only@example.org' );
$half_tok  = WPCPM_Lock::take( $half_lock, 30 );
$half_held = WPCPM_People_Privacy::erase( 'half.only@example.org' );

ck( 'a post half written at an address whose lock is held now, as a request writing it holds it: left, retained with the sentence', array( $half_held, null !== get_post( $half_only ) ), array( array( 'items_removed' => false, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true ), true ) );

WPCPM_Lock::release( $half_lock, $half_tok );

ck( 'once it is let go, the next call deletes it', array( WPCPM_People_Privacy::erase( 'half.only@example.org' ), get_post( $half_only ) ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), null ) );

echo "\n=== The eraser: frozen ===\n";

$w                          = wpcpm_test_eraser_world();
$frozen_world               = wpcpm_test_world();
WPCPM_People_Freeze::$fresh = array( true );
$frozen                     = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'frozen: nothing removed, retained, the freeze\'s card line, done', $frozen, array( 'items_removed' => false, 'items_retained' => true, 'messages' => array( $card_line ), 'done' => true ) );
ck( 'nothing read past the freeze\'s own row, and nothing written', array( WPCPM_People_Freeze::$fresh_asked, count( $GLOBALS['queries'] ), count( $GLOBALS['lookups'] ), writes(), wpcpm_test_world() === $frozen_world ), array( 1, 0, 0, array(), true ) );

$w                          = wpcpm_test_eraser_world();
$later_ids                  = array_merge( array( $p2, $p6, $pm1, $p5, $pm5, $r2, 98766, 98767, $w['half_here'] ), wpcpm_test_row_ids( array( $e2, $e6 ), array( $m1 ) ) );
$later_before               = wpcpm_test_posts_now( $later_ids );
$umeta_before               = $GLOBALS['umeta'][51];
WPCPM_People_Freeze::$fresh = array( false, false, true );
$frozen_later               = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the freeze begun before the second record: the first erased, then a stop, retained, the card line once, done', array( $frozen_later, WPCPM_Enrollments::get( $p1 )['name'] ), array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $card_line ), 'done' => true ), 'Erased' ) );
ck( 'nothing more is written: every later record, the registration that names none of them, the account\'s files and keys and the half-written post are as they were; the registration whose outcome names the first went with it', array( wpcpm_test_posts_now( $later_ids ) === $later_before, $GLOBALS['umeta'][51] === $umeta_before, get_post( $r1 ) ), array( true, true, null ) );
ck( 'the freeze was asked afresh before each record: at the start, before the first, before the second', WPCPM_People_Freeze::$fresh_asked, 3 );

echo "\n=== The eraser: no address ===\n";

foreach ( array( "''" => '', 'spaces' => '   ', 'not-an-address' => 'not-an-address', 'a list' => array( 'zdzblo@example.org' ), 'null' => null ) as $name => $given ) {
	$GLOBALS['queries']                = array();
	$GLOBALS['lookups']                = array();
	WPCPM_People_Freeze::$fresh_asked = 0;

	ck( $name . ': nothing erased, done, and nothing read, the freeze not even asked', array( WPCPM_People_Privacy::erase( $given ), count( $GLOBALS['queries'] ), count( $GLOBALS['lookups'] ), WPCPM_People_Freeze::$fresh_asked ), array( array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ), 0, 0, 0 ) );
}

echo "\n=== The eraser: paging ===\n";

$w = wpcpm_test_eraser_world();

for ( $i = 1; $i <= 55; $i++ ) {
	enroll( sprintf( 'enrSITE0000MANY%02d', $i ), 0, 'many@example.org', 'Student Z' );
}

$page_one   = WPCPM_People_Privacy::erase( 'many@example.org', 1 );
$erased_one = count( array_filter( get_posts( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => array( 'private' ), 'meta_key' => '_wpcpm_enr_name', 'meta_value' => 'Erased', 'fields' => 'ids' ) ) ) );
$page_two   = WPCPM_People_Privacy::erase( 'many@example.org', 2 );
$erased_two = count( array_filter( get_posts( array( 'post_type' => 'wpcpm_enrollment', 'post_status' => array( 'private' ), 'meta_key' => '_wpcpm_enr_name', 'meta_value' => 'Erased', 'fields' => 'ids' ) ) ) );

ck( 'fifty-five enrollments: the first call erases fifty and is not done', array( $page_one, $erased_one ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => false ), 50 ) );
ck( 'the second erases the other five and is done', array( $page_two, $erased_two ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), 55 ) );

echo "\n=== The hours a mentor gave (1.123.164) ===\n";

$given_months = array(
	'2026-12' => array( 'hours' => 0.0, 'areas' => array(), 'at' => 1798801200 ),
	'2026-11' => array( 'hours' => 12.5, 'areas' => array( 'Polyglots', 'Training' ), 'at' => 1796126400 ),
);
$given_id     = mentor( 'mntSITE00000GIVEN', 0, 'giver@example.org', 'Example Giver', array( 'given' => $given_months ) );
$given_lines  = lines( item_of( export_all( 'giver@example.org' )['items'], 'wpcpm-people-mentor-mntSITE00000GIVEN' ) );
ck(
	'the export says each month a mentor answered: the hours, a 0 among them, the areas and when it was saved',
	array_values( array_filter( $given_lines, static function ( $line ) { return false !== strpos( $line, '2026-1' ); } ) ),
	array(
		'Hours given in 2026-12: 0',
		'Hours given in 2026-12, saved on: 2027-01-01 11:00 UTC',
		'Hours given in 2026-11: 12.5',
		'Areas of the hours given in 2026-11: Polyglots, Training',
		'Hours given in 2026-11, saved on: 2026-12-01 12:00 UTC',
	)
);
WPCPM_People_Privacy::erase( 'giver@example.org', 1 );
ck( 'the eraser takes them, and nothing of them is left on the post', array( WPCPM_Mentor_Records::get( $given_id )['given'], false === strpos( serialize( $GLOBALS['pmeta'][ $given_id ] ), 'Polyglots' ) ), array( '', true ) );
// A record erased by a version that kept no hours has no row of them: it stays erased.
unset( $GLOBALS['pmeta'][ $given_id ]['_wpcpm_mrec_given'] );
ck( 'a record erased before the hours were kept still reads as erased', WPCPM_People_Privacy::is_erased( WPCPM_Mentor_Records::get( $given_id ), true ), true );

echo "\n=== How many students a mentor can take (1.123.183) ===\n";

$places_line = static function ( $value ) {
	mentor( 'mntSITE0000PLACES', 0, 'places@example.org', 'Example Places', '' === $value ? array() : array( 'places' => $value ) );
	return array_values( array_filter( lines( item_of( export_all( 'places@example.org' )['items'], 'wpcpm-people-mentor-mntSITE0000PLACES' ) ), static function ( $line ) { return false !== strpos( $line, 'Students the mentor can take' ); } ) );
};
ck( 'the export names nothing for a mentor who has not said', $places_line( '' ), array() );
$places_id = WPCPM_Mentor_Records::find_by_key( 'mntSITE0000PLACES' );
update_post_meta( $places_id, '_wpcpm_mrec_places', 0 );
ck( 'the export holds the number the mentor gave, a 0 as well', array_values( array_filter( lines( item_of( export_all( 'places@example.org' )['items'], 'wpcpm-people-mentor-mntSITE0000PLACES' ) ), static function ( $line ) { return false !== strpos( $line, 'Students the mentor can take' ); } ) ), array( 'Students the mentor can take: 0' ) );
WPCPM_People_Privacy::erase( 'places@example.org', 1 );
ck( 'the eraser takes it, and the record reads as erased', array( WPCPM_Mentor_Records::get( $places_id )['places'], WPCPM_People_Privacy::is_erased( WPCPM_Mentor_Records::get( $places_id ), true ) ), array( '', true ) );
update_post_meta( $places_id, '_wpcpm_mrec_places', 0 );
ck( 'a record that still holds a number, a 0 too, does not read as erased', WPCPM_People_Privacy::is_erased( WPCPM_Mentor_Records::get( $places_id ), true ), false );
unset( $GLOBALS['pmeta'][ $places_id ]['_wpcpm_mrec_places'] );
ck( 'a record erased before the number was kept still reads as erased', WPCPM_People_Privacy::is_erased( WPCPM_Mentor_Records::get( $places_id ), true ), true );

echo "\n=== The eraser: what \"erased\" means ===\n";

ck( 'is_erased() takes a record and whether it is a mentor record, an enrollment when not given', array_map( static function ( $p ) { return $p->getName() . ( $p->isDefaultValueAvailable() ? '=' . var_export( $p->getDefaultValue(), true ) : '' ); }, ( new ReflectionMethod( 'WPCPM_People_Privacy', 'is_erased' ) )->getParameters() ), array( 'record', 'mentor=false' ) );
ck(
	'the eraser\'s lists of what each store blanks are the stores\' own, field for field and value for value',
	array( $reflection->hasConstant( 'ERASED_ENROLLMENT' ) ? $reflection->getConstant( 'ERASED_ENROLLMENT' ) : null, $reflection->hasConstant( 'ERASED_MENTOR' ) ? $reflection->getConstant( 'ERASED_MENTOR' ) : null ),
	array( ( new ReflectionClass( 'WPCPM_Enrollments' ) )->getConstant( 'ERASED' ), ( new ReflectionClass( 'WPCPM_Mentor_Records' ) )->getConstant( 'ERASED' ) )
);

wpcpm_test_restore( $GLOBALS['fixture_world'] );

/** The quiet students' list, as far as the eraser touches it: whose row it was asked to drop. */
class WPCPM_Student_Flags {
	public static function forget_student( $user_id ) { $GLOBALS['quiet_forgotten'][] = (int) $user_id; }
}

/** is_erased() as a caller outside the class asks it, or what stands in the way. */
function wpcpm_test_is_erased( array $record, $mentor = false ) {
	return is_callable( array( 'WPCPM_People_Privacy', 'is_erased' ) ) ? WPCPM_People_Privacy::is_erased( $record, $mentor ) : 'not callable';
}

$erased_enrollment = $reflection->hasConstant( 'ERASED_ENROLLMENT' ) ? $reflection->getConstant( 'ERASED_ENROLLMENT' ) : array();
$erased_mentor     = $reflection->hasConstant( 'ERASED_MENTOR' ) ? $reflection->getConstant( 'ERASED_MENTOR' ) : array();
$enr_erased        = array_merge( WPCPM_Enrollments::get( $p10 ), $erased_enrollment, array( 'graduation' => array( 'date' => '2027-01-20' ) ) );
$mrec_erased       = array_merge( WPCPM_Mentor_Records::get( $pm5 ), $erased_mentor );
$enr_one_left  = array();
$mrec_one_left = array();

foreach ( $erased_enrollment as $field => $blank ) {
	$enr_one_left[ $field ] = wpcpm_test_is_erased( array_merge( $enr_erased, array( $field => is_array( $blank ) ? array( 'Main Contribution Team' => 'Left' ) : ( 'name' === $field ? 'Erased by hand' : 'left' ) ) ) );
}

foreach ( $erased_mentor as $field => $blank ) {
	$mrec_one_left[ $field ] = wpcpm_test_is_erased( array_merge( $mrec_erased, array( $field => is_array( $blank ) ? array( 'Are you a teacher?' => 'Left' ) : ( 'name' === $field ? 'Erased by hand' : 'left' ) ) ), true );
}

ck(
	'an enrollment is erased only when every field its store blanks reads blank, its name "Erased", and its graduation keeps no code: one field left, or a code, and it is not',
	array( wpcpm_test_is_erased( $enr_erased ), $enr_one_left, wpcpm_test_is_erased( array_merge( $enr_erased, array( 'graduation' => array( 'date' => '2027-01-20', 'code' => 'CODE-LEFT' ) ) ) ), wpcpm_test_is_erased( array_merge( $enr_erased, array( 'graduation' => array() ) ) ) ),
	array( true, array_fill_keys( array_keys( $enr_one_left ), false ), false, true )
);
ck(
	'and only when its tutor reads as its store\'s erase leaves one, the tutor\'s name kept and everything beside it blank, by the same test the eraser reads an erase begun by',
	array( wpcpm_test_is_erased( array_merge( $enr_erased, array( 'tutor' => array( 'name' => 'Tutor Kept', 'email' => 'tutor.left@example.org' ) ) ) ), wpcpm_test_is_erased( array_merge( $enr_erased, array( 'tutor' => array( 'name' => 'Tutor Kept', 'email' => '' ) ) ) ), wpcpm_test_is_erased( array_merge( $enr_erased, array( 'tutor' => array( 'name' => 'Tutor Kept', 'email' => '', 'official' => array( 'Dean' => 'dean.left@example.org' ) ) ) ) ), wpcpm_test_is_erased( array_merge( $enr_erased, array( 'tutor' => array() ) ) ) ),
	array( false, true, false, true )
);
ck(
	'and a mentor record only when every field its store blanks reads blank, its name "Erased"',
	array( wpcpm_test_is_erased( $mrec_erased, true ), $mrec_one_left ),
	array( true, array_fill_keys( array_keys( $mrec_one_left ), false ) )
);

echo "\n=== The eraser: a record half erased ===\n";

$mark_key = '_wpcpm_erasing';

ck( 'the fixture: the eraser\'s mark is post meta of the class\'s own name', $reflection->hasConstant( 'META_ERASING' ) ? $reflection->getConstant( 'META_ERASING' ) : null, $mark_key );
ck( 'the mark is all the eraser writes of a record itself: no meta of its own beside it', array_values( array_filter( array_keys( $reflection->getConstants() ), static function ( $name ) { return 0 === strpos( $name, 'META_' ); } ) ), array( 'META_ERASING' ) );

/** The marks a post carries, as the meta table holds them: one row each. */
function wpcpm_test_marks( $id ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ]['_wpcpm_erasing'] ) ? $GLOBALS['pmeta'][ (int) $id ]['_wpcpm_erasing'] : array();
}

/** The posts that carry a mark, by ID. */
function wpcpm_test_marked_posts() {
	$ids = array();

	foreach ( $GLOBALS['pmeta'] as $id => $metas ) {
		if ( isset( $metas['_wpcpm_erasing'] ) ) {
			$ids[] = $id;
		}
	}

	return $ids;
}

/** One erasure stopped before one write, named or counted, the first `$skip` of that name passed: whether it was stopped. */
function wpcpm_test_kill_at( $email, $at, $skip = 0 ) {
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'kill',
		'at'    => $at,
		'log'   => array(),
		'skip'  => $skip,
	);
	$killed           = false;

	try {
		WPCPM_People_Privacy::erase( $email );
	} catch ( WPCPM_Test_Kill $kill ) {
		$killed = true;
	}

	$GLOBALS['sweep'] = null;

	return $killed;
}

/**
 * One erasure whose store, past the last field it writes (the address, or the name of a record stored with no
 * address), has its history row refused and then the write back of that field: the store answers the refusal with
 * every other field back and that one as it erased it. The answer, and whether both refusals were met.
 */
function wpcpm_test_refuse_row( $email, $id, $last_key ) {
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'update_post_meta ' . $id . ' ' . $last_key,
		'log'   => array(),
		'call'  => static function () use ( $id, $last_key ) {
			$GLOBALS['refuse_calls'] = array( 'wp_insert_post ', 'update_post_meta ' . $id . ' ' . $last_key );
		},
	);
	$answer                  = WPCPM_People_Privacy::erase( $email );
	$met                     = array() === $GLOBALS['refuse_calls'];
	$GLOBALS['sweep']        = null;
	$GLOBALS['refuse_calls'] = array();

	return array( $answer, $met );
}

/** An address erased again until a call is done with nothing retained, at most eight times: the answers. */
function wpcpm_test_erase_until_done( $email ) {
	$answers = array();

	for ( $i = 0; $i < 8; $i++ ) {
		$answers[] = WPCPM_People_Privacy::erase( $email );

		if ( end( $answers )['done'] && ! end( $answers )['items_retained'] ) {
			break;
		}
	}

	return $answers;
}

$done_clean = array(
	'items_removed'  => true,
	'items_retained' => false,
	'messages'       => array(),
	'done'           => true,
);
$held_none  = array(
	'items_removed'  => false,
	'items_retained' => false,
	'messages'       => array(),
	'done'           => true,
);
$left_changing = array(
	'items_removed'  => false,
	'items_retained' => true,
	'messages'       => array( $changing_sentence ),
	'done'           => true,
);

// A request stopped inside the enrollment store's erase, before it blanked the address: the enrollment carries the
// eraser's mark of the address being erased.
$w         = wpcpm_test_eraser_world();
$half_enr  = enroll( 'enrSITE00000000HE', 0, 'half.erased@example.org', 'Student Q', array( 'answers' => array( 'Main Contribution Team' => 'HALF-ERASED-ANSWER' ), 'help_desk' => 'https://example.org/help/9' ) );
$half_mrec = mentor( 'mntSITE00000000HM', 0, 'half.mentor@example.org', 'Mentor Q', array( 'profile' => 'https://profiles.wordpress.org/half-mentor-example/', 'answers' => array( 'Are you a teacher?' => 'HALF-MENTOR-ANSWER' ) ) );

wpcpm_test_kill_at( 'half.erased@example.org', 'update_post_meta ' . $half_enr . ' ' . WPCPM_Enrollments::FIELDS['email'] );

$half_was = WPCPM_Enrollments::get( $half_enr );

ck( 'the fixture: stopped before its address was blanked, the enrollment reads "Erased", keeps its address, and carries one mark, the hash of the address being erased', array( $half_was['name'], $half_was['email'], wpcpm_test_marks( $half_enr ) ), array( 'Erased', 'half.erased@example.org', array( wp_hash( 'half.erased@example.org' ) ) ) );

$half_again = WPCPM_People_Privacy::erase( 'half.erased@example.org' );
$half_now   = WPCPM_Enrollments::get( $half_enr );

ck( 'the erasure run again finishes it, every field blank, and deletes its mark', array( $half_again, $half_now['answers'], $half_now['help_desk'], wpcpm_test_where( 'HALF-ERASED-ANSWER' ), wpcpm_test_marks( $half_enr ) ), array( $done_clean, array(), '', array(), array() ) );

wpcpm_test_kill_at( 'half.mentor@example.org', 'update_post_meta ' . $half_mrec . ' ' . WPCPM_Mentor_Records::FIELDS['email'] );

$half_mrec_was   = WPCPM_Mentor_Records::get( $half_mrec );
$half_mrec_marks = wpcpm_test_marks( $half_mrec );
$half_mrec_again = WPCPM_People_Privacy::erase( 'half.mentor@example.org' );
$half_mrec_now   = WPCPM_Mentor_Records::get( $half_mrec );

ck(
	'so is a mentor record stopped the same way: "Erased", its address kept and the mark of the address on it, then finished by the next call, its mark deleted',
	array( $half_mrec_was['name'], $half_mrec_was['email'], $half_mrec_marks, $half_mrec_again, $half_mrec_now['profile'], $half_mrec_now['answers'], wpcpm_test_where( 'HALF-MENTOR-ANSWER' ), wpcpm_test_marks( $half_mrec ) ),
	array( 'Erased', 'half.mentor@example.org', array( wp_hash( 'half.mentor@example.org' ) ), $done_clean, '', array(), array(), array() )
);

// The account an erasure leaves behind, asked about before an email goes to it.
wpcpm_test_eraser_world();
wpcpm_test_user( 9101, 'both.records@example.org', 'Student R' );
enroll( 'enrSITE0000ACCNT1', 9101, 'both.records@example.org', 'Student R Account' );
mentor( 'mntSITE0000ACCNT2', 9101, 'both.records@example.org', 'Mentor R Account' );
$acc_ask    = static function () { return array( WPCPM_People_Privacy::account_erased( 9101, 'student' ), WPCPM_People_Privacy::account_erased( 9101, 'mentor' ), WPCPM_People_Privacy::account_erased( 9101 ) ); };
$acc_before = $acc_ask();
$GLOBALS['quiet_forgotten'] = array();
$acc_done   = wpcpm_test_erase_until_done( 'both.records@example.org' );
$acc_after  = $acc_ask();
WPCPM_People::$on = false;
$acc_off    = $acc_ask();
WPCPM_People::$on = true;
enroll( 'enrSITE0000ACCNT3', 9101, 'both.records@example.org', 'Student R Again' );
ck(
	'account_erased(): no before the erasure, yes after it as a student, as a mentor and as either, no while the setting is off, and no as a student once they registered again',
	array( $acc_before, end( $acc_done )['done'], $acc_after, $acc_off, $acc_ask(), WPCPM_People_Privacy::account_erased( 0 ), WPCPM_People_Privacy::account_erased( 987654 ) ),
	array( array( false, false, false ), true, array( true, true, true ), array( false, false, false ), array( false, true, false ), false, false )
);
ck( 'and the erasure takes the account off the stored list of quiet students, which holds their name', array_values( array_unique( $GLOBALS['quiet_forgotten'] ) ), array( 9101 ) );

// Asked in a long run, whose own copy of the lookup and of the posts is older than what another request wrote since.
$acc_with_copies = static function ( callable $since ) {
	$GLOBALS['qcache_on'] = true;
	$GLOBALS['qcache']    = array();
	WPCPM_Enrollments::by_person( 9201 );
	WPCPM_Mentor_Records::for_user( 9201 );
	$mine    = $GLOBALS['qcache'];
	$changed = $GLOBALS['last_changed'];
	$since();
	$GLOBALS['qcache']       = $mine;
	$GLOBALS['last_changed'] = $changed;
	$said                    = array( WPCPM_People_Privacy::account_erased( 9201, 'student' ), WPCPM_People_Privacy::account_erased( 9201, 'mentor' ) );
	$GLOBALS['qcache_on']    = false;
	return $said;
};
$acc_erased_9201 = static function () {
	wpcpm_test_eraser_world();
	wpcpm_test_user( 9201, 'long.run@example.org', 'Student L' );
	$made = array( enroll( 'enrSITE0000ACCNT4', 9201, 'long.run@example.org', 'Student L Account' ), mentor( 'mntSITE0000ACCNT5', 9201, 'long.run@example.org', 'Mentor L Account' ) );
	wpcpm_test_erase_until_done( 'long.run@example.org' );
	return $made;
};
$acc_erased_9201();
$acc_same = $acc_with_copies( static function () {} );
$acc_new  = $acc_with_copies( static function () { enroll( 'enrSITE0000ACCNT6', 9201, 'long.run@example.org', 'Student L Again' ); } );
$acc_made = $acc_erased_9201();
$acc_gone = $acc_with_copies( static function () use ( $acc_made ) {
	foreach ( $acc_made as $acc_id ) {
		$GLOBALS['post_copy'][ $acc_id ]          = clone $GLOBALS['posts'][ $acc_id ];
		$GLOBALS['posts'][ $acc_id ]->post_author = '9202';
	}
} );
ck( 'account_erased() reads the lookup itself afresh: a student who registered again in another request is written to, and an erased record that is another account\'s by now says nothing about this one', array( $acc_same, $acc_new, $acc_gone ), array( array( true, true ), array( false, true ), array( false, false ) ) );
$GLOBALS['post_copy'] = array();

// A person with no account, a WordPress.org username and a mentor record: the erasure stopped before each write of
// either store's erase, then the same address erased again until a call is done with nothing retained. Stopped after
// the address was blanked, a record is found by no address and by no account: by its mark alone.
$noacc_stopped = array();
$noacc_left    = array();

foreach ( array( 'enrollment' => array_keys( $erased_enrollment ), 'mentor record' => array_keys( $erased_mentor ) ) as $store => $fields ) {
	foreach ( $fields as $field ) {
		$w         = wpcpm_test_eraser_world();
		$noacc_enr = enroll( 'enrSITE0000NOACC1', 0, 'no.account.q@example.org', 'Student Q Noaccount', array( 'username' => 'noaccount-q-example', 'answers' => array( 'Main Contribution Team' => 'NOACC-ANSWER' ), 'help_desk' => 'https://example.org/help/noacc', 'state' => 'enrolled' ) );
		$noacc_mrc = mentor( 'mntSITE0000NOACC2', 0, 'no.account.q@example.org', 'Mentor Q Noaccount', array( 'profile' => 'https://profiles.wordpress.org/noaccount-mentor-example/', 'answers' => array( 'Are you a teacher?' => 'NOACC-MENTOR-ANSWER' ) ) );
		$at        = 'enrollment' === $store ? 'update_post_meta ' . $noacc_enr . ' ' . WPCPM_Enrollments::FIELDS[ $field ] : 'update_post_meta ' . $noacc_mrc . ' ' . WPCPM_Mentor_Records::FIELDS[ $field ];

		if ( wpcpm_test_kill_at( 'no.account.q@example.org', $at ) ) {
			$noacc_stopped[] = $store . ' ' . $field;
		}

		$answers = wpcpm_test_erase_until_done( 'no.account.q@example.org' );
		$left    = array();

		foreach ( array( 'Noaccount', 'noaccount-q-example', 'NOACC-ANSWER', 'help/noacc', 'noaccount-mentor-example', 'NOACC-MENTOR-ANSWER', 'no.account.q@example.org' ) as $marker ) {
			if ( array() !== wpcpm_test_where( $marker ) ) {
				$left[] = $marker;
			}
		}

		if ( array() !== wpcpm_test_marked_posts() ) {
			$left[] = 'a mark';
		}

		if ( ! end( $answers )['done'] || end( $answers )['items_retained'] || true !== wpcpm_test_is_erased( WPCPM_Enrollments::get( $noacc_enr ) ) || true !== wpcpm_test_is_erased( WPCPM_Mentor_Records::get( $noacc_mrc ), true ) ) {
			$left[] = 'not erased';
		}

		if ( array() !== $left ) {
			$noacc_left[ $store . ' ' . $field ] = $left;
		}
	}
}

ck( 'the fixture: a person with no account is stopped before each write of the enrollment\'s erase and of the mentor record\'s that has something to blank', $noacc_stopped, array( 'enrollment name', 'enrollment email', 'enrollment username', 'enrollment answers', 'enrollment help_desk', 'mentor record name', 'mentor record email', 'mentor record profile', 'mentor record sponsorship', 'mentor record answers' ) );
ck( 'stopped before any of them, the erasure run again finishes both records, the ones its address no longer finds among them: nothing of the person and no mark left', $noacc_left, array() );

// The same person, each of those writes refused once instead: the call that met the refusal keeps the mark on the
// record its store left half erased, so the calls after it find the record by the mark and finish it.
$noacc_refused = array();
$noacc_after   = array();

foreach ( array( 'enrollment' => array_keys( $erased_enrollment ), 'mentor record' => array_keys( $erased_mentor ) ) as $store => $fields ) {
	foreach ( $fields as $field ) {
		$w         = wpcpm_test_eraser_world();
		$noacc_enr = enroll( 'enrSITE0000NOACC1', 0, 'no.account.q@example.org', 'Student Q Noaccount', array( 'username' => 'noaccount-q-example', 'answers' => array( 'Main Contribution Team' => 'NOACC-ANSWER' ), 'help_desk' => 'https://example.org/help/noacc', 'state' => 'enrolled' ) );
		$noacc_mrc = mentor( 'mntSITE0000NOACC2', 0, 'no.account.q@example.org', 'Mentor Q Noaccount', array( 'profile' => 'https://profiles.wordpress.org/noaccount-mentor-example/', 'answers' => array( 'Are you a teacher?' => 'NOACC-MENTOR-ANSWER' ) ) );

		$GLOBALS['refuse_calls'] = array( 'enrollment' === $store ? 'update_post_meta ' . $noacc_enr . ' ' . WPCPM_Enrollments::FIELDS[ $field ] : 'update_post_meta ' . $noacc_mrc . ' ' . WPCPM_Mentor_Records::FIELDS[ $field ] );
		$answers                 = wpcpm_test_erase_until_done( 'no.account.q@example.org' );

		if ( array() === $GLOBALS['refuse_calls'] ) {
			$noacc_refused[] = $store . ' ' . $field;
		}

		$left = array();

		foreach ( array( 'Noaccount', 'noaccount-q-example', 'NOACC-ANSWER', 'help/noacc', 'noaccount-mentor-example', 'NOACC-MENTOR-ANSWER', 'no.account.q@example.org' ) as $marker ) {
			if ( array() !== wpcpm_test_where( $marker ) ) {
				$left[] = $marker;
			}
		}

		if ( array() !== wpcpm_test_marked_posts() ) {
			$left[] = 'a mark';
		}

		if ( ! end( $answers )['done'] || end( $answers )['items_retained'] || true !== wpcpm_test_is_erased( WPCPM_Enrollments::get( $noacc_enr ) ) || true !== wpcpm_test_is_erased( WPCPM_Mentor_Records::get( $noacc_mrc ), true ) ) {
			$left[] = 'not erased';
		}

		if ( array() !== $left ) {
			$noacc_after[ $store . ' ' . $field ] = $left;
		}
	}
}

ck( 'the fixture: each of those writes is refused once', $noacc_refused, $noacc_stopped );
ck( 'refused at any of them, the calls after it finish both records: nothing of the person and no mark left', $noacc_after, array() );

// A store that cannot put its record back: its history row refused, then the address's write back refused too, so the
// store answers the refusal with the record named again but with no address, which no address and no account finds.
// The mark stays on it, and the next call finishes it.
$putback = array();

foreach ( array( 'enrollment' => WPCPM_Enrollments::FIELDS['email'], 'mentor record' => WPCPM_Mentor_Records::FIELDS['email'] ) as $store => $address_key ) {
	$w                       = wpcpm_test_eraser_world();
	$noacc_enr               = enroll( 'enrSITE0000NOACC1', 0, 'no.account.q@example.org', 'Student Q Noaccount', array( 'username' => 'noaccount-q-example', 'state' => 'enrolled' ) );
	$noacc_mrc               = mentor( 'mntSITE0000NOACC2', 0, 'no.account.q@example.org', 'Mentor Q Noaccount', array( 'profile' => 'https://profiles.wordpress.org/noaccount-mentor-example/' ) );
	$id                      = 'enrollment' === $store ? $noacc_enr : $noacc_mrc;
	list( $first, $refused ) = wpcpm_test_refuse_row( 'no.account.q@example.org', $id, $address_key );
	$record                  = 'enrollment' === $store ? WPCPM_Enrollments::get( $id ) : WPCPM_Mentor_Records::get( $id );
	$then                    = array( $refused, $record['name'], $record['email'], wpcpm_test_marks( $id ) );
	$second                  = WPCPM_People_Privacy::erase( 'no.account.q@example.org' );
	$record                  = 'enrollment' === $store ? WPCPM_Enrollments::get( $id ) : WPCPM_Mentor_Records::get( $id );

	$putback[ $store ] = array( $first['items_retained'], $then, $second, wpcpm_test_is_erased( $record, 'mentor record' === $store ), wpcpm_test_marks( $id ) );
}

ck(
	'a record its store could not put back after a refused write, left with no address, keeps the mark, and the next call finishes it',
	$putback,
	array(
		'enrollment'    => array( true, array( true, 'Student Q Noaccount', '', array( wp_hash( 'no.account.q@example.org' ) ) ), $done_clean, true, array() ),
		'mentor record' => array( true, array( true, 'Mentor Q Noaccount', '', array( wp_hash( 'no.account.q@example.org' ) ) ), $done_clean, true, array() ),
	)
);

// Records named "Erased" by hand, which no erasure began: an enrollment an account holds, stored with no address (the
// fill writes '' for a Students row with no Email, and the roster reads the address from the account), with a username,
// files, a note and the account's picture; a mentor record with no holder and no address; and an enrollment named
// "Erased" that keeps its address. An erasure of an address the site holds nothing for touches none of them.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 61, 'kept.student@example.org', 'Kept Student' );
wpcpm_test_attachment( 98790, 61, '2026/12/kept-shot.png' );
$GLOBALS['private_files']['people/2026/kept.bin'] = 'KEPT-BYTES';
$kept_enr = enroll(
	'enrSITE00000KEPT1',
	61,
	'',
	'Erased',
	array(
		'username'  => 'kept-student-example',
		'answers'   => array( 'What did you build?' => 'KEPT-ANSWER a theme' ),
		'files'     => array(
			'Final report'           => array( array( 'path' => 'people/2026/kept.bin', 'name' => 'kept.pdf' ) ),
			'Screenshot of the site' => array( array( 'attachment' => 98790, 'name' => 'kept-shot.png' ) ),
		),
		'help_desk' => 'https://help.example.org/kept-ticket',
		'state'     => 'enrolled',
	)
);
made( WPCPM_Person_Notes::add( 'enrSITE00000KEPT1', 'KEPT-NOTE called the student', 9 ), 'the kept note' );
$kept_mrec  = mentor( 'mntSITE00000KEPT2', 0, '', 'Erased', array( 'profile' => 'https://profiles.wordpress.org/kept-mentor-example/', 'answers' => array( 'Why mentor?' => 'KEPT-MENTOR-ANSWER' ) ) );
$by_address = enroll( 'enrSITE00000ERADR', 0, 'erased.address@example.org', 'Erased', array( 'username' => 'erased-address-example', 'answers' => array( 'Main Contribution Team' => 'ERASED-ADDRESS-ANSWER' ), 'state' => 'enrolled' ) );

// The fill's registry names the enrollment's key too, with a file only the registry names, so the mend would find it
// by its name and could delete that file.
$GLOBALS['private_files']['people/2026/kept-registry.bin']  = 'KEPT-REGISTRY-BYTES';
$GLOBALS['opts']['wpcpm_people_files']['attKEPT0000000001'] = array(
	'row'    => 'enrSITE00000KEPT1',
	'column' => 'Final report',
	'name'   => 'kept-registry.pdf',
	'type'   => 'application/pdf',
	'size'   => 10,
	'stored' => array(
		'airtable' => 'attKEPT0000000001',
		'path'     => 'people/2026/kept-registry.bin',
		'name'     => 'kept-registry.pdf',
	),
);

// An entry without a stored target belongs to the live enrollment too and must not be forgotten by the mend.
$GLOBALS['opts']['wpcpm_people_files']['attKEPTEMPTY00001'] = array(
	'row'    => 'enrSITE00000KEPT1',
	'column' => 'Final report',
	'stored' => null,
);

ck( 'the fixture: the enrollment and the mentor record read "Erased" with no address and are not erased', array( WPCPM_Enrollments::get( $kept_enr )['name'], WPCPM_Enrollments::get( $kept_enr )['email'], wpcpm_test_is_erased( WPCPM_Enrollments::get( $kept_enr ) ), WPCPM_Mentor_Records::get( $kept_mrec )['name'], WPCPM_Mentor_Records::get( $kept_mrec )['email'], wpcpm_test_is_erased( WPCPM_Mentor_Records::get( $kept_mrec ), true ) ), array( 'Erased', '', false, 'Erased', '', false ) );

$kept_world       = wpcpm_test_world();
$GLOBALS['calls'] = array();
$kept_answer      = WPCPM_People_Privacy::erase( 'nobody.here@example.org' );

ck(
	'an erasure of an address the site holds nothing for leaves an enrollment named "Erased" with no address, held by an account and with a username, and a mentor record named "Erased" with no address and no holder, whole: nothing written, every field, file, registry entry, note, row and attachment as it was, answered as nothing held',
	array( $kept_answer, writes(), wpcpm_test_world() === $kept_world, null !== get_post( 98790 ), isset( $GLOBALS['private_files']['people/2026/kept.bin'] ) ? $GLOBALS['private_files']['people/2026/kept.bin'] : null ),
	array( $held_none, array(), true, true, 'KEPT-BYTES' )
);
ck( 'and an enrollment named "Erased" that keeps an address is no erasure begun either: left whole, with no mark', array( WPCPM_Enrollments::get( $by_address )['username'], WPCPM_Enrollments::get( $by_address )['answers'], wpcpm_test_marks( $by_address ) ), array( 'erased-address-example', array( 'Main Contribution Team' => 'ERASED-ADDRESS-ANSWER' ), array() ) );

// Somebody else's record that an Administrator named "ERASED", in another letter case, with no address: no erasure
// stopped half way, so nothing of it is touched.
$w       = wpcpm_test_eraser_world();
$by_hand = enroll( 'enrSITE00000UPPER', 51, '', 'ERASED', array( 'answers' => array( 'Main Contribution Team' => 'UPPER-CASE-ANSWER' ) ) );

WPCPM_People_Privacy::erase( 'student.b@example.org' );

ck( 'a record named "ERASED" in another letter case with no address is no erasure stopped half way: left whole', array( WPCPM_Enrollments::get( $by_hand )['name'], WPCPM_Enrollments::get( $by_hand )['answers'] ), array( 'ERASED', array( 'Main Contribution Team' => 'UPPER-CASE-ANSWER' ) ) );

// Two erasures, each refused its store's history row and then the address's write back, so each record is named
// again with its username and no address: each is found by its mark alone. The call for one address finishes its own
// and leaves the other address's as it is, mark and all; and a record carrying the address's mark in another letter
// case, which the database would find by it, carries no mark of the address.
$w       = wpcpm_test_eraser_world();
$other_x = enroll( 'enrSITE00000OTHRX', 0, 'other.x@example.org', 'Student X', array( 'username' => 'student-x-example', 'answers' => array( 'Main Contribution Team' => 'OTHER-X-ANSWER' ), 'state' => 'enrolled' ) );
$own_z   = enroll( 'enrSITE00000OWNZZ', 0, 'own.z@example.org', 'Student Z', array( 'username' => 'student-z-example', 'answers' => array( 'Main Contribution Team' => 'OWN-Z-ANSWER' ), 'state' => 'enrolled' ) );
$cased_y = enroll( 'enrSITE00000CASEY', 0, '', 'Erased', array( 'username' => 'student-y-example', 'answers' => array( 'Main Contribution Team' => 'CASED-Y-ANSWER' ), 'state' => 'enrolled' ) );
update_post_meta( $cased_y, $mark_key, strtoupper( wp_hash( 'own.z@example.org' ) ) );

$x_stopped = wpcpm_test_refuse_row( 'other.x@example.org', $other_x, WPCPM_Enrollments::FIELDS['email'] )[1];
$z_stopped = wpcpm_test_refuse_row( 'own.z@example.org', $own_z, WPCPM_Enrollments::FIELDS['email'] )[1];
$x_record  = WPCPM_Enrollments::get( $other_x );
$z_record  = WPCPM_Enrollments::get( $own_z );

ck(
	'the fixture: both stores could not put the address back: each record named again, with no address, its username kept, and its own address\'s mark on it',
	array( $x_stopped, $z_stopped, $x_record['name'], $x_record['email'], $x_record['username'], wpcpm_test_marks( $other_x ), $z_record['name'], $z_record['email'], $z_record['username'], wpcpm_test_marks( $own_z ) ),
	array( true, true, 'Student X', '', 'student-x-example', array( wp_hash( 'other.x@example.org' ) ), 'Student Z', '', 'student-z-example', array( wp_hash( 'own.z@example.org' ) ) )
);

$others_were = wpcpm_test_posts_now( array( $other_x, $cased_y ) );
$z_answer    = WPCPM_People_Privacy::erase( 'own.z@example.org' );
$z_now       = WPCPM_Enrollments::get( $own_z );

ck(
	'the call for one address finishes the record its mark names and deletes the mark; another address\'s marked record, and the one marked in another letter case, stay as they were',
	array( $z_answer, $z_now['username'], $z_now['answers'], wpcpm_test_marks( $own_z ), wpcpm_test_posts_now( array( $other_x, $cased_y ) ) === $others_were ),
	array( $done_clean, '', array(), array(), true )
);

$x_answer = WPCPM_People_Privacy::erase( 'other.x@example.org' );

ck( 'and the call for the other address finishes its own', array( $x_answer, WPCPM_Enrollments::get( $other_x )['username'], wpcpm_test_where( 'OTHER-X-ANSWER' ), wpcpm_test_marks( $other_x ), WPCPM_Enrollments::get( $cased_y )['username'] ), array( $done_clean, '', array(), array(), 'student-y-example' ) );

// One erasure's writes in their order: the mark goes on each record before anything of it is touched, so a stop or a
// refusal after it leaves the mark, which the next erasure finds; it comes off after the store's history row, once the
// record reads back erased.
$w            = wpcpm_test_eraser_world();
$life_answer  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$life_written = array();

foreach ( $GLOBALS['calls'] as $call ) {
	$life_written[] = $call[0] . ' ' . ( isset( $call[1][0] ) && is_scalar( $call[1][0] ) ? $call[1][0] : '' ) . ' ' . ( isset( $call[1][1] ) && is_scalar( $call[1][1] ) ? $call[1][1] : '' );
}

$life_order = array();

foreach ( array( 'enrollment' => array( $p1, WPCPM_Enrollments::get( $p1 )['key'] ), 'mentor record' => array( $pm1, WPCPM_Mentor_Records::get( $pm1 )['key'] ) ) as $store => $record ) {
	$rows  = 'enrollment' === $store ? WPCPM_Institution_Audit::entries_for_enrollment( $record[1], 0 ) : WPCPM_Institution_Audit::entries_for_mentor_rec( $record[1], 0 );
	$rows  = array_values( array_filter( $rows, static function ( $row ) { return isset( $row['data']['erased'] ) && true === $row['data']['erased']; } ) );
	$steps = array();

	foreach ( $life_written as $i => $written ) {
		if ( 'update_post_meta ' . $record[0] . ' ' . $mark_key === $written ) {
			$steps[ $i ] = 'mark';
		} elseif ( 'delete_post_meta ' . $record[0] . ' ' . $mark_key === $written ) {
			$steps[ $i ] = 'mark off';
		} elseif ( 0 === strpos( $written, 'update_post_meta ' . $record[0] . ' ' ) && ! isset( $first_field ) ) {
			$steps[ $i ] = 'the store';
			$first_field = true;
		} elseif ( isset( $rows[0]['id'] ) && 0 === strpos( $written, 'update_post_meta ' . $rows[0]['id'] . ' ' ) ) {
			$steps[ $i ] = 'its row';
		}
	}

	unset( $first_field );
	$life_order[ $store ] = implode( ', ', array_unique( $steps ) );
}

ck(
	'the mark goes on each record before its store\'s first write and comes off after the store\'s history row; no post carries one afterwards',
	array( $life_answer, $life_order, wpcpm_test_marked_posts() ),
	array( $done_clean, array( 'enrollment' => 'mark, the store, its row, mark off', 'mentor record' => 'mark, the store, its row, mark off' ), array() )
);

// This request holds a copy of the enrollment's meta that says it carries the mark, while its row holds none: the mark
// is read past the copy, so it is written before the store's erase and deleted after it.
$w = wpcpm_test_eraser_world();
$GLOBALS['meta_copy'][ $p1 ][ $mark_key ] = array( wp_hash( 'zdzblo@example.org' ) );
$copy_answer                              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$copy_marks                               = array();

foreach ( $GLOBALS['calls'] as $call ) {
	if ( in_array( $call[0], array( 'update_post_meta', 'delete_post_meta' ), true ) && (int) $p1 === (int) $call[1][0] && $mark_key === $call[1][1] ) {
		$copy_marks[] = $call[0];
	}
}

ck( 'a copy this request holds of a record\'s meta is read past: the mark is written and deleted as the table holds it', array( $copy_answer, $copy_marks, wpcpm_test_marks( $p1 ) ), array( $done_clean, array( 'update_post_meta', 'delete_post_meta' ), array() ) );

// erasing() answers from the table too: a copy that says no mark while the row holds one, and a copy that says one
// while the row holds none.
$w                                        = wpcpm_test_eraser_world();
$GLOBALS['pmeta'][ $p1 ][ $mark_key ]     = array( wp_hash( 'zdzblo@example.org' ) );
$GLOBALS['meta_copy'][ $p1 ][ $mark_key ] = array();
$erasing_read                             = array( WPCPM_People_Privacy::erasing( $p1 ) );
unset( $GLOBALS['pmeta'][ $p1 ][ $mark_key ] );
$GLOBALS['meta_copy'][ $p1 ][ $mark_key ] = array( wp_hash( 'zdzblo@example.org' ) );
$erasing_read[]                           = WPCPM_People_Privacy::erasing( $p1 );

ck( 'erasing() reads the mark past this request\'s copy of the meta: true for a mark only the table holds, false for one only the copy holds', $erasing_read, array( true, false ) );

// A record whose account is linked, or let go, between this request's read of it and its lock: under the lock it took,
// the eraser reads the record held by another lock, so it marks nothing and leaves the record whole, for the next
// erasure. A note writer under the record's new lock finds it whole and unmarked and writes its note; the next call
// erases the record with the note.
$late_note = array();

foreach ( array( 'linked', 'let go' ) as $how ) {
	$w = wpcpm_test_eraser_world();
	wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );
	$late_id  = enroll( 'enrSITE00LATENOTE', 'let go' === $how ? 81 : 0, 'late.note@example.org', 'Late Note Person', array( 'username' => 'late-note-example', 'state' => 'enrolled' ) );
	$late_key = WPCPM_Enrollments::get( $late_id )['key'];
	$read     = 'linked' === $how ? WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' ) : WPCPM_Enrollments::lock_name( 81 );
	$now      = 'linked' === $how ? WPCPM_Enrollments::lock_name( 81 ) : WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' );
	$writer   = array(
		'token'  => '',
		'looked' => null,
	);

	if ( 'linked' === $how ) {
		unset( $GLOBALS['users'][81] );
	}

	$GLOBALS['before_sreg_lock'] = array(
		$read,
		static function () use ( $how, $late_id, $now, &$writer ) {
			if ( 'linked' === $how ) {
				wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );
			}

			$GLOBALS['posts'][ $late_id ]->post_author = 'linked' === $how ? 81 : 0;
			$writer['token']                           = WPCPM_Lock::take( $now, WPCPM_Enrollments::LOCK_TTL );
			$record                                    = WPCPM_Enrollments::get( $late_id );
			$writer['looked']                          = array( '' !== $writer['token'], WPCPM_Enrollments::lock_name( $record['user_id'], $record['email'] ) === $now, WPCPM_Enrollments::is_erased( $record ), WPCPM_People_Privacy::erasing( $late_id ) );
		},
	);
	$GLOBALS['before_let_go']    = array(
		$read,
		static function () use ( $late_key, $now, &$writer ) {
			if ( array( true, true, false, false ) === $writer['looked'] ) {
				WPCPM_Person_Notes::add( $late_key, 'LATE-NOTE about the person', 9 );
			}

			WPCPM_Lock::release( $now, $writer['token'] );
		},
	);

	$late_answer       = WPCPM_People_Privacy::erase( 'late.note@example.org' );
	$late_note[ $how ] = array( $writer['looked'], $late_answer, wpcpm_test_is_erased( WPCPM_Enrollments::get( $late_id ) ), WPCPM_Person_Notes::count_for( $late_key ), wpcpm_test_marks( $late_id ), WPCPM_People_Privacy::erase( 'late.note@example.org' ), wpcpm_test_is_erased( WPCPM_Enrollments::get( $late_id ) ), wpcpm_test_where( 'LATE-NOTE' ), wpcpm_test_marks( $late_id ) );
}

ck(
	'an enrollment held by another lock by the time this request holds the one it read is left unmarked and whole, said as being changed; the note written under its new lock goes with the record to the next call',
	$late_note,
	array(
		'linked' => array( array( true, true, false, false ), $left_changing, false, 1, array(), $done_clean, true, array(), array() ),
		'let go' => array( array( true, true, false, false ), $left_changing, false, 1, array(), $done_clean, true, array(), array() ),
	)
);

// The same, the writer still holding the new lock through the call: the record is left unmarked and whole, and once
// the lock is free the next call erases the record with the note.
$late_held = array();

foreach ( array( 'linked', 'let go' ) as $how ) {
	$w = wpcpm_test_eraser_world();
	wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );
	$late_id  = enroll( 'enrSITE00LATENOTE', 'let go' === $how ? 81 : 0, 'late.note@example.org', 'Late Note Person', array( 'username' => 'late-note-example', 'state' => 'enrolled' ) );
	$late_key = WPCPM_Enrollments::get( $late_id )['key'];
	$read     = 'linked' === $how ? WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' ) : WPCPM_Enrollments::lock_name( 81 );
	$now      = 'linked' === $how ? WPCPM_Enrollments::lock_name( 81 ) : WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' );
	$writer   = array(
		'token'  => '',
		'looked' => null,
	);

	if ( 'linked' === $how ) {
		unset( $GLOBALS['users'][81] );
	}

	$GLOBALS['before_sreg_lock'] = array(
		$read,
		static function () use ( $how, $late_id, $now, &$writer ) {
			if ( 'linked' === $how ) {
				wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );
			}

			$GLOBALS['posts'][ $late_id ]->post_author = 'linked' === $how ? 81 : 0;
			$writer['token']                           = WPCPM_Lock::take( $now, WPCPM_Enrollments::LOCK_TTL );
		},
	);
	$GLOBALS['before_let_go']    = array(
		$read,
		static function () use ( $late_key ) {
			WPCPM_Person_Notes::add( $late_key, 'LATE-NOTE about the person', 9 );
		},
	);

	$late_first = WPCPM_People_Privacy::erase( 'late.note@example.org' );
	$late_then  = array( '' !== $writer['token'], $late_first['items_retained'], wpcpm_test_is_erased( WPCPM_Enrollments::get( $late_id ) ), WPCPM_Person_Notes::count_for( $late_key ), wpcpm_test_marks( $late_id ) );
	WPCPM_Lock::release( $now, $writer['token'] );
	$late_next          = WPCPM_People_Privacy::erase( 'late.note@example.org' );
	$late_held[ $how ] = array( $late_then, $late_next, wpcpm_test_is_erased( WPCPM_Enrollments::get( $late_id ) ), WPCPM_Person_Notes::count_for( $late_key ), wpcpm_test_marks( $late_id ) );
}

ck(
	'and one whose writer still holds that lock through the call is left unmarked and whole too, and the next call erases the record with the note',
	$late_held,
	array(
		'linked' => array( array( true, true, false, 1, array() ), $done_clean, true, 0, array() ),
		'let go' => array( array( true, true, false, 1, array() ), $done_clean, true, 0, array() ),
	)
);

// An enrollment no account holds; an account comes to hold it in the moment the mark is written, so it is held under
// that account's lock from then on, and a writer under that lock that looked at it before the mark, whole and
// unmarked, adds a note past every writer's refusal once the first notes are gone. The read back after the store's
// erase finds the note: the mark stays, the call says the record was being changed, and the next call deletes the
// note and takes the mark off.
$w        = wpcpm_test_eraser_world();
wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );
$late_id  = enroll( 'enrSITE00LATENOTE', 0, 'late.note@example.org', 'Late Note Person', array( 'username' => 'late-note-example', 'state' => 'enrolled' ) );
$late_key = WPCPM_Enrollments::get( $late_id )['key'];
$read     = WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' );
$now      = WPCPM_Enrollments::lock_name( 81 );
$writer   = array(
	'token'  => '',
	'looked' => null,
);

unset( $GLOBALS['users'][81] );

$GLOBALS['sweep']         = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'update_post_meta ' . $late_id . ' ' . $mark_key,
	'log'   => array(),
	'call'  => static function () use ( $late_id, $now, &$writer ) {
		wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );

		$GLOBALS['posts'][ $late_id ]->post_author = 81;
		$writer['token']                           = WPCPM_Lock::take( $now, WPCPM_Enrollments::LOCK_TTL );
		$record                                    = WPCPM_Enrollments::get( $late_id );
		$writer['looked']                          = array( '' !== $writer['token'], WPCPM_Enrollments::lock_name( $record['user_id'], $record['email'] ) === $now, WPCPM_Enrollments::is_erased( $record ), WPCPM_People_Privacy::erasing( $late_id ) );
	},
);
$GLOBALS['before_let_go'] = array(
	$read,
	static function () use ( $late_key, $now, &$writer ) {
		if ( array( true, true, false, false ) === $writer['looked'] ) {
			wpcpm_test_note_past_refusals( $late_key, 'LATE-NOTE about the person' );
		}

		WPCPM_Lock::release( $now, $writer['token'] );
	},
);

$late_answer      = WPCPM_People_Privacy::erase( 'late.note@example.org' );
$GLOBALS['sweep'] = null;

ck(
	'a note added to a marked enrollment past every writer\'s refusal is found by the read back: the record keeps its mark and is said as being changed, and the next call deletes the note and takes the mark off',
	array( $writer['looked'], $late_answer, wpcpm_test_is_erased( WPCPM_Enrollments::get( $late_id ) ), WPCPM_Person_Notes::count_for( $late_key ), wpcpm_test_marks( $late_id ), WPCPM_People_Privacy::erase( 'late.note@example.org' ), WPCPM_Person_Notes::count_for( $late_key ), wpcpm_test_where( 'LATE-NOTE' ), wpcpm_test_marks( $late_id ) ),
	array( array( true, true, false, false ), array_merge( $left_changing, array( 'items_removed' => true ) ), true, 1, array( wp_hash( 'late.note@example.org' ) ), $done_clean, 0, array(), array() )
);


/**
 * A note written for a key past every writer's refusal, `WPCPM_Person_Notes::add()`'s own included (it reads the
 * record afresh and refuses a marked one since fix 6): its post and its meta as `add()` writes them, the key last.
 */
function wpcpm_test_note_past_refusals( $key, $text ) {
	$id = wp_insert_post(
		array(
			'post_type'     => WPCPM_Person_Notes::POST_TYPE,
			'post_status'   => 'private',
			'post_title'    => $key,
			'post_author'   => 0,
			'post_date_gmt' => $GLOBALS['clock'],
			'post_date'     => $GLOBALS['clock'],
		)
	);

	add_post_meta( $id, WPCPM_Person_Notes::META_TEXT, $text, true );
	add_post_meta( $id, WPCPM_Person_Notes::META_AUTHOR, 9, true );
	add_post_meta( $id, WPCPM_Person_Notes::META_FOR, $key, true );

	return $id;
}
/**
 * An enrollment no account holds, erased whole with a note left on it and its mark kept: an account comes to hold it
 * in the moment the mark is written, and a writer under that account's lock adds a note past every writer's refusal
 * once the first notes are gone, so the read back after the store's erase finds it. What was left: whether the writer
 * looked at the record whole and unmarked, the first call's answer, the record's post and its note's key.
 */
function wpcpm_test_note_left() {
	wpcpm_test_eraser_world();
	wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );

	$id     = enroll( 'enrSITE00LATENOTE', 0, 'late.note@example.org', 'Late Note Person', array( 'username' => 'late-note-example', 'state' => 'enrolled' ) );
	$key    = WPCPM_Enrollments::get( $id )['key'];
	$read   = WPCPM_Enrollments::lock_name( 0, 'late.note@example.org' );
	$now    = WPCPM_Enrollments::lock_name( 81 );
	$writer = array(
		'token'  => '',
		'looked' => null,
	);

	unset( $GLOBALS['users'][81] );

	$GLOBALS['sweep']         = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'update_post_meta ' . $id . ' _wpcpm_erasing',
		'log'   => array(),
		'call'  => static function () use ( $id, $now, &$writer ) {
			wpcpm_test_user( 81, 'late.note@example.org', 'Late Note Person' );

			$GLOBALS['posts'][ $id ]->post_author = 81;
			$writer['token']                      = WPCPM_Lock::take( $now, WPCPM_Enrollments::LOCK_TTL );
			$record                               = WPCPM_Enrollments::get( $id );
			$writer['looked']                     = array( '' !== $writer['token'], WPCPM_Enrollments::lock_name( $record['user_id'], $record['email'] ) === $now, WPCPM_Enrollments::is_erased( $record ), WPCPM_People_Privacy::erasing( $id ) );
		},
	);
	$GLOBALS['before_let_go'] = array(
		$read,
		static function () use ( $key, $now, &$writer ) {
			if ( array( true, true, false, false ) === $writer['looked'] ) {
				wpcpm_test_note_past_refusals( $key, 'LATE-NOTE about the person' );
			}

			WPCPM_Lock::release( $now, $writer['token'] );
		},
	);

	$first = WPCPM_People_Privacy::erase( 'late.note@example.org' );

	$GLOBALS['sweep']         = null;
	$GLOBALS['before_let_go'] = null;

	return array( $writer['looked'], $first, $id, $key );
}

// So left, the account is given another address, or deleted and its posts given to another account, before the next
// erasure: the record carries this address's mark, so it is this erasure's whoever holds it now. The next erasure of
// the address deletes its note under the lock it is held by now and takes the mark off; the call after finds nothing.
$note_left          = array();
$note_left_expected = array();

foreach ( array( 'another address', 'given to another account' ) as $how ) {
	list( $looked, $first, $id, $key ) = wpcpm_test_note_left();

	$then = array( $looked, $first, wpcpm_test_is_erased( WPCPM_Enrollments::get( $id ) ), WPCPM_Person_Notes::count_for( $key ), wpcpm_test_marks( $id ) );

	if ( 'another address' === $how ) {
		$GLOBALS['users'][81]->user_email = 'late.new@example.org';
	} else {
		wpcpm_test_delete_account( 81, 9 );
	}

	$calls   = array( WPCPM_People_Privacy::erase( 'late.note@example.org' ) );
	$left    = array( WPCPM_Person_Notes::count_for( $key ), wpcpm_test_where( 'LATE-NOTE' ), wpcpm_test_is_erased( WPCPM_Enrollments::get( $id ) ), wpcpm_test_marked_posts() );
	$calls[] = WPCPM_People_Privacy::erase( 'late.note@example.org' );

	$note_left[ $how ]          = array( $then, $calls, $left );
	$note_left_expected[ $how ] = array( array( array( true, true, false, false ), array_merge( $left_changing, array( 'items_removed' => true ) ), true, 1, array( wp_hash( 'late.note@example.org' ) ) ), array( $done_clean, $held_none ), array( 0, array(), true, array() ) );
}

ck( 'an enrollment erased whole with a note and its mark left, whose account then has another address or whose posts go to another account, loses the note and then the mark to the next erasure of the address', $note_left, $note_left_expected );

// The same, the lock it is held by taken by another request when that erasure comes: the note and the mark stay, with
// the sentence for a record being changed, and the erasure after, once the lock is free, finishes them.
list( $looked, $first, $id, $key ) = wpcpm_test_note_left();

$GLOBALS['users'][81]->user_email = 'late.new@example.org';
$other_lock                       = WPCPM_Enrollments::lock_name( 81 );
$GLOBALS['opts'][ $other_lock ]   = (string) ( time() + 60 );
$held_answer                      = WPCPM_People_Privacy::erase( 'late.note@example.org' );
$held_then                        = array( WPCPM_Person_Notes::count_for( $key ), wpcpm_test_marks( $id ) );

unset( $GLOBALS['opts'][ $other_lock ] );

ck(
	'and one whose lock another request holds at that erasure keeps the note and the mark, with the sentence for a record being changed, and the erasure after finishes them',
	array( $held_answer, $held_then, WPCPM_People_Privacy::erase( 'late.note@example.org' ), WPCPM_Person_Notes::count_for( $key ), wpcpm_test_marked_posts() ),
	array( $left_changing, array( 1, array( wp_hash( 'late.note@example.org' ) ) ), $done_clean, 0, array() )
);

// A mark left on a whole record (its store refused its first write, its answers, and put the record back, or the
// request stopped between the mark and that write): an Administrator's correction of its address to another person's
// is refused, the record unchanged, and the next erasure of the first address finishes it; the erasure of the other
// address finds nothing.
$moved = array();

foreach ( array( 'refused' => 'refuse', 'stopped' => 'kill' ) as $how => $mode ) {
	$w                = wpcpm_test_eraser_world();
	$moved_id         = enroll( 'enrSITE00000MOVE1', 0, 'zdzblo@example.org', 'Typed Under The Wrong Address', array( 'username' => 'real-owner-example', 'answers' => array( 'Main Contribution Team' => 'REAL-OWNER-ANSWER' ), 'state' => 'enrolled' ) );
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => $mode,
		'at'    => 'update_post_meta ' . $moved_id . ' ' . WPCPM_Enrollments::FIELDS['answers'],
		'log'   => array(),
	);

	try {
		WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	} catch ( WPCPM_Test_Kill $kill ) {
		unset( $kill );
	}

	$GLOBALS['sweep'] = null;
	$begun            = array( WPCPM_Enrollments::get( $moved_id )['username'], wpcpm_test_marks( $moved_id ) );

	$corrected = WPCPM_Enrollments::patch( $moved_id, array( 'email' => 'real.owner@example.org', 'name' => 'Real Owner' ), 9, 'manager' );
	$kept      = WPCPM_Enrollments::get( $moved_id )['email'];
	$next      = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	$record = WPCPM_Enrollments::get( $moved_id );
	$then   = array( $record['name'], $record['email'], $record['username'], $record['answers'] );
	$own    = WPCPM_People_Privacy::erase( 'real.owner@example.org' );

	$moved[ $how ] = array( $begun, is_wp_error( $corrected ) ? $corrected->get_error_code() : $corrected, $kept, $next, $then, $own, wpcpm_test_is_erased( WPCPM_Enrollments::get( $moved_id ) ), wpcpm_test_marks( $moved_id ) );
}

ck(
	'an address correction on a record whose erasure was begun is refused and the record kept as it is; the next erasure of the first address finishes it and leaves no mark, and the other address\'s erasure finds nothing',
	$moved,
	array_fill_keys(
		array( 'refused', 'stopped' ),
		array(
			array( 'real-owner-example', array( wp_hash( 'zdzblo@example.org' ) ) ),
			'wpcpm_enr_erasing',
			'zdzblo@example.org',
			$done_clean,
			array( 'Erased', '', '', array() ),
			$held_none,
			true,
			array(),
		)
	)
);

// A record held by an account that is gone, whose store could not put the address back: the mark is all that holds
// it, so the next erasure finishes it.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 77, 'gone.holder@example.org', 'Gone Holder' );
$gone_id = enroll( 'enrSITE00000GONE1', 77, 'gone.holder@example.org', 'Held By A Gone Account', array( 'username' => 'gone-holder-example', 'state' => 'enrolled' ) );
unset( $GLOBALS['users'][77] );

$gone_stopped = wpcpm_test_refuse_row( 'gone.holder@example.org', $gone_id, WPCPM_Enrollments::FIELDS['email'] )[1];
$record       = WPCPM_Enrollments::get( $gone_id );
$gone_then    = array( $record['user_id'], $record['email'], $record['username'], wpcpm_test_marks( $gone_id ) );
$gone_answer  = WPCPM_People_Privacy::erase( 'gone.holder@example.org' );

ck(
	'a record held by an account that is gone, left with no address, is finished by the next erasure of the address',
	array( $gone_stopped, $gone_then, $gone_answer, wpcpm_test_is_erased( WPCPM_Enrollments::get( $gone_id ) ), wpcpm_test_marks( $gone_id ) ),
	array( true, array( 77, '', 'gone-holder-example', array( wp_hash( 'gone.holder@example.org' ) ) ), $done_clean, true, array() )
);

// The same start, the address kept, and the record then held by another person's account, as a writer that links an
// account sets its holder (`assign_account()` stays open on a marked record): the record carries the address's mark,
// so it is that erasure's whoever holds it now, and the next erasure of the address finishes it; the one after and
// that account's own erasure find nothing of it.
$w         = wpcpm_test_eraser_world();
$linked_id = enroll( 'enrSITE00000LINK1', 0, 'zdzblo@example.org', 'Linked Later', array( 'username' => 'linked-later-example', 'answers' => array( 'Main Contribution Team' => 'LINKED-ANSWER' ), 'state' => 'enrolled' ) );

$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'refuse',
	'at'    => 'update_post_meta ' . $linked_id . ' ' . WPCPM_Enrollments::FIELDS['name'],
	'log'   => array(),
);
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['sweep'] = null;

$linked_begun                                = array( WPCPM_Enrollments::get( $linked_id )['username'], wpcpm_test_marks( $linked_id ) );
$GLOBALS['posts'][ $linked_id ]->post_author = 52;
$linked_reads                                = array();

foreach ( array( 'next', 'after' ) as $call ) {
	WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	$record                = WPCPM_Enrollments::get( $linked_id );
	$linked_reads[ $call ] = array( $record['user_id'], $record['name'], $record['email'], $record['username'], $record['answers'] );
}

$linked_b = WPCPM_People_Privacy::erase( 'student.b@example.org' );

ck(
	'a record whose erasure was begun and that another person\'s account then holds is finished by the next erasure of the address, which marked it; the one after and that account\'s erasure find nothing of it, and no mark is left',
	array( $linked_begun, $linked_reads, $linked_b['items_retained'], wpcpm_test_is_erased( WPCPM_Enrollments::get( $linked_id ) ), wpcpm_test_marks( $linked_id ) ),
	array(
		array( 'linked-later-example', array( wp_hash( 'zdzblo@example.org' ) ) ),
		array_fill_keys( array( 'next', 'after' ), array( 52, 'Erased', '', '', array() ) ),
		false,
		true,
		array(),
	)
);

/** Which of the texts given a post, or its meta, still holds: the tutor kept on an enrollment aside. */
function wpcpm_test_held_by( $id, array $needles ) {
	$held = array();

	foreach ( $needles as $needle ) {
		foreach ( wpcpm_test_where( $needle ) as $place ) {
			$on = 0 === strpos( $place, 'post ' . $id . ' ' ) || 0 === strpos( $place, 'post meta ' . $id . ' ' );

			if ( $on && 'post meta ' . $id . ' ' . WPCPM_Enrollments::FIELDS['tutor'] !== $place ) {
				$held[] = $needle;
				break;
			}
		}
	}

	return $held;
}

/** An account deleted as WordPress deletes one it is told to give the posts of to another: its posts, then its keys. */
function wpcpm_test_delete_account( $id, $to ) {
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( (int) $id === (int) $post->post_author ) {
			$post->post_author = $to;
		}
	}

	unset( $GLOBALS['users'][ $id ], $GLOBALS['umeta'][ $id ] );
}

// The person's own enrollment, their erasure stopped inside its store's erase (its other fields and its name blanked,
// its username and address not yet), and then its account changes before the erasure runs again: deleted and its
// posts given to the Administrator, or given another address. The record is the one the person's erasure began,
// whoever holds it now: the next erasure of the address finishes it.
$begun_held = array();

foreach ( array( 'given to another account', 'its account given another address' ) as $how ) {
	$w       = wpcpm_test_eraser_world();
	$stopped = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $p1 . ' ' . WPCPM_Enrollments::FIELDS['username'] );
	$record  = WPCPM_Enrollments::get( $p1 );
	$then    = array( $stopped, $record['user_id'], $record['name'], $record['email'], $record['username'], wpcpm_test_marks( $p1 ) );

	if ( 'given to another account' === $how ) {
		wpcpm_test_delete_account( 51, 9 );
	} else {
		$GLOBALS['users'][51]->user_email = 'zdzblo.new@example.org';
	}

	$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$record = WPCPM_Enrollments::get( $p1 );

	$begun_held[ $how ] = array( $then, $answer, $record['user_id'], wpcpm_test_is_erased( $record ), wpcpm_test_marked_posts(), wpcpm_test_held_by( $p1, $person_markers ) );
}

ck(
	'an enrollment the person\'s erasure began and did not finish is finished by the next erasure of the address, its account deleted and its posts given to another, or given another address',
	$begun_held,
	array(
		'given to another account'          => array( array( true, 51, 'Erased', 'zdzblo.school@example.org', 'zdzblo-example', array( wp_hash( 'zdzblo@example.org' ) ) ), $done_clean, 9, true, array(), array() ),
		'its account given another address' => array( array( true, 51, 'Erased', 'zdzblo.school@example.org', 'zdzblo-example', array( wp_hash( 'zdzblo@example.org' ) ) ), $done_clean, 51, true, array(), array() ),
	)
);

// The same for a mentor record of the person's that their account holds: stopped after its store blanked its other
// fields and its name, before its address; the account then deleted and its posts given to the Administrator.
$w         = wpcpm_test_eraser_world();
$half_mrec = mentor( 'mntSITE00000HALF1', 51, 'zdzblo@example.org', 'Half Mentor', array( 'profile' => 'https://profiles.wordpress.org/half-mentor-example/', 'answers' => array( 'Why' => 'HALF-MENTOR-ANSWER' ) ) );
$stopped   = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $half_mrec . ' ' . WPCPM_Mentor_Records::FIELDS['email'] );
$record    = WPCPM_Mentor_Records::get( $half_mrec );
$then      = array( $stopped, $record['name'], $record['email'], $record['profile'], wpcpm_test_marks( $half_mrec ) );

wpcpm_test_delete_account( 51, 9 );

$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$record = WPCPM_Mentor_Records::get( $half_mrec );

ck(
	'a mentor record the person\'s erasure began and did not finish is finished by the next erasure of the address, its account deleted and its posts given to another',
	array( $then, $answer, $record['user_id'], wpcpm_test_is_erased( $record, true ), wpcpm_test_marked_posts(), wpcpm_test_held_by( $half_mrec, array( 'half-mentor-example', 'HALF-MENTOR-ANSWER', 'Half Mentor' ) ) ),
	array( array( true, 'Erased', 'zdzblo@example.org', '', array( wp_hash( 'zdzblo@example.org' ) ) ), $done_clean, 9, true, array(), array() )
);

// An enrollment at the address that the person's account holds, stopped after its store blanked its name and before
// its username and address; the account then deleted and its posts given to the Administrator. The address finds it as
// another account's and the mark as the person's: the next erasure finishes it once, and is done.
$w       = wpcpm_test_eraser_world();
$both_id = enroll( 'enrSITE00000BOTH1', 51, 'zdzblo@example.org', 'Found Both Ways', array( 'username' => 'both-ways-example', 'answers' => array( 'Main Contribution Team' => 'BOTH-WAYS-ANSWER' ), 'state' => 'enrolled' ) );
$stopped = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $both_id . ' ' . WPCPM_Enrollments::FIELDS['username'] );
$record  = WPCPM_Enrollments::get( $both_id );
$then    = array( $stopped, $record['name'], $record['email'], $record['username'], wpcpm_test_marks( $both_id ) );

wpcpm_test_delete_account( 51, 9 );

$both_calls = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ), WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );
$record     = WPCPM_Enrollments::get( $both_id );

ck(
	'an enrollment the person\'s erasure began that still holds the address, its account deleted and its posts given to another, is finished by the next erasure and left alone by the one after',
	array( $then, $both_calls, $record['user_id'], wpcpm_test_is_erased( $record ), wpcpm_test_marked_posts(), wpcpm_test_held_by( $both_id, array( 'both-ways-example', 'BOTH-WAYS-ANSWER', 'Found Both Ways' ) ) ),
	array( array( true, 'Erased', 'zdzblo@example.org', 'both-ways-example', array( wp_hash( 'zdzblo@example.org' ) ) ), array( $done_clean, $held_none ), 9, true, array(), array() )
);

// The person's enrollment at another address of theirs, which only their account finds, stopped after its store
// blanked its name and before its username and address; then the account deleted and its posts given to the
// Administrator, or given another address. The record carries the mark of the person's erasure, which began it: the
// next erasure of the address finishes it, and leaves no mark.
$other_held = array();

foreach ( array( 'given to another account', 'its account given another address' ) as $how ) {
	$w       = wpcpm_test_eraser_world();
	$stopped = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $p1 . ' ' . WPCPM_Enrollments::FIELDS['username'] );
	$record  = WPCPM_Enrollments::get( $p1 );
	$then    = array( $stopped, $record['name'], $record['email'], $record['username'], wpcpm_test_marks( $p1 ) );

	if ( 'given to another account' === $how ) {
		wpcpm_test_delete_account( 51, 9 );
	} else {
		$GLOBALS['users'][51]->user_email = 'zdzblo.new@example.org';
	}

	$calls   = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );
	$record  = WPCPM_Enrollments::get( $p1 );
	$after   = array( $record['email'], $record['username'], $record['answers'], wpcpm_test_is_erased( $record ), wpcpm_test_marked_posts(), wpcpm_test_held_by( $p1, $person_markers ) );
	$calls[] = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	$other_held[ $how ] = array( $then, $calls, $after );
}

ck(
	'an enrollment at another address of the person\'s, stopped before its store blanked that address, is finished by the next erasure of the address once its account is deleted and its posts given to another, or given another address: no mark stays, and the call after has nothing to do',
	$other_held,
	array_fill_keys(
		array( 'given to another account', 'its account given another address' ),
		array(
			array( true, 'Erased', 'zdzblo.school@example.org', 'zdzblo-example', array( wp_hash( 'zdzblo@example.org' ) ) ),
			array( $done_clean, $held_none ),
			array( '', '', array(), true, array(), array() ),
		)
	)
);

// The same for a mentor record of the person's at another address of theirs, which their account holds: its store
// blanks the name right before the address, so its other fields are blank by then.
$other_mentor = array();

foreach ( array( 'given to another account', 'its account given another address' ) as $how ) {
	$w        = wpcpm_test_eraser_world();
	$other_id = mentor( 'mntSITE00000OTHR1', 51, 'zdzblo.mentoring@example.org', 'Other Address Mentor', array( 'profile' => 'https://profiles.wordpress.org/other-address-example/', 'answers' => array( 'Why' => 'OTHER-MENTOR-ANSWER' ) ) );
	$stopped  = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $other_id . ' ' . WPCPM_Mentor_Records::FIELDS['email'] );
	$record   = WPCPM_Mentor_Records::get( $other_id );
	$then     = array( $stopped, $record['name'], $record['email'], $record['profile'], wpcpm_test_marks( $other_id ) );

	if ( 'given to another account' === $how ) {
		wpcpm_test_delete_account( 51, 9 );
	} else {
		$GLOBALS['users'][51]->user_email = 'zdzblo.new@example.org';
	}

	$calls   = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );
	$record  = WPCPM_Mentor_Records::get( $other_id );
	$after   = array( $record['email'], $record['profile'], $record['answers'], wpcpm_test_is_erased( $record, true ), wpcpm_test_marked_posts(), wpcpm_test_held_by( $other_id, array( 'Other Address Mentor', 'zdzblo.mentoring@example.org', 'other-address-example', 'OTHER-MENTOR-ANSWER', wp_hash( 'zdzblo.mentoring@example.org' ) ) ) );
	$calls[] = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	$other_mentor[ $how ] = array( $then, $calls, $after );
}

ck(
	'a mentor record at another address of the person\'s, stopped before its store blanked that address, is finished alike',
	$other_mentor,
	array_fill_keys(
		array( 'given to another account', 'its account given another address' ),
		array(
			array( true, 'Erased', 'zdzblo.mentoring@example.org', '', array( wp_hash( 'zdzblo@example.org' ) ) ),
			array( $done_clean, $held_none ),
			array( '', '', array(), true, array(), array() ),
		)
	)
);

// A record whose store began its erase and did not finish: an Administrator's correction of its address to another
// person's is refused, the record unchanged, so the next erasure of the first address finishes it, and the erasure of
// the other address finds nothing.
$w        = wpcpm_test_eraser_world();
$half_id  = enroll( 'enrSITE00000HALF1', 0, 'zdzblo@example.org', 'Half Done', array( 'username' => 'half-done-example', 'answers' => array( 'Main Contribution Team' => 'HALF-ANSWER' ), 'state' => 'enrolled' ) );
$stopped  = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $half_id . ' ' . WPCPM_Enrollments::FIELDS['username'] );
$record   = WPCPM_Enrollments::get( $half_id );
$then     = array( $stopped, $record['name'], $record['email'], $record['username'], wpcpm_test_marks( $half_id ) );

$corrected = WPCPM_Enrollments::patch( $half_id, array( 'email' => 'real.owner@example.org' ), 9, 'manager' );
$corrected = array( is_wp_error( $corrected ) ? $corrected->get_error_code() : $corrected, WPCPM_Enrollments::get( $half_id )['email'] );
$first     = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$record = WPCPM_Enrollments::get( $half_id );
$left   = array( $record['name'], $record['email'], $record['username'], $record['answers'], wpcpm_test_marks( $half_id ) );
$own    = WPCPM_People_Privacy::erase( 'real.owner@example.org' );

ck(
	'an address correction on a record half erased is refused and the record kept as it is; the next erasure of the first address finishes it and leaves no mark, and the other address\'s erasure finds nothing',
	array( $then, $corrected, $first, $left, $own, wpcpm_test_is_erased( WPCPM_Enrollments::get( $half_id ) ), wpcpm_test_marks( $half_id ) ),
	array(
		array( true, 'Erased', 'zdzblo@example.org', 'half-done-example', array( wp_hash( 'zdzblo@example.org' ) ) ),
		array( 'wpcpm_enr_erasing', 'zdzblo@example.org' ),
		$done_clean,
		array( 'Erased', '', '', array(), array() ),
		$held_none,
		true,
		array(),
	)
);

/** A world with one more person and one record of theirs, an enrollment or a mentor record, at the address given. */
function wpcpm_test_handed_world( $mentor, $email ) {
	wpcpm_test_eraser_world();
	wpcpm_test_user( 81, 'handed@example.org', 'Handed Person' );

	if ( $mentor ) {
		return mentor( 'mntSITE00000HAND1', 81, $email, 'Handed Person', array( 'profile' => 'https://profiles.wordpress.org/handed-example/', 'sponsorship' => array( 'Company' => 'HANDED-SPONSOR' ), 'answers' => array( 'Why' => 'HANDED-ANSWER' ), 'help_desk' => 'https://example.org/help/handed' ) );
	}

	return enroll( 'enrSITE00000HAND1', 81, $email, 'Handed Person', array( 'username' => 'handed-user', 'tutor' => array( 'name' => 'Handed Tutor', 'email' => 'handed.tutor@example.org' ), 'answers' => array( 'Main Contribution Team' => 'HANDED-ANSWER' ), 'graduation' => array( 'code' => 'HANDED-CODE' ), 'help_desk' => 'https://example.org/help/handed', 'state' => 'enrolled' ) );
}

/** That person's account changed between two erasures: deleted, its posts given to another account or let go, or given another address. */
function wpcpm_test_handed_change( $how ) {
	if ( 'given to another account' === $how ) {
		wpcpm_test_delete_account( 81, 9 );
	} elseif ( 'let go' === $how ) {
		wpcpm_test_delete_account( 81, 0 );
	} else {
		$GLOBALS['users'][81]->user_email = 'handed.new@example.org';
	}
}

$handed_kinds    = array(
	'an enrollment at the address'       => array( false, 'handed@example.org' ),
	'an enrollment at another address'   => array( false, 'handed.school@example.org' ),
	'a mentor record at the address'     => array( true, 'handed@example.org' ),
	'a mentor record at another address' => array( true, 'handed.mentoring@example.org' ),
);
$handed_changes  = array( 'given to another account', 'let go', 'another address' );
$handed_markers  = array( 'Handed Person', 'handed-user', 'HANDED-ANSWER', 'HANDED-SPONSOR', 'HANDED-CODE', 'help/handed', 'handed-example', 'handed@example.org', 'handed.school@example.org', 'handed.mentoring@example.org' );
$handed_mark     = array( wp_hash( 'handed@example.org' ) );
$handed_stops    = array(
	0 => array( 'help_desk', 'name' ),
	1 => array( 'sponsorship', 'answers', 'help_desk', 'name' ),
);
$handed_writes   = array(
	0 => array( 'tutor', 'answers', 'graduation', 'help_desk', 'name', 'username', 'email' ),
	1 => array( 'profile', 'sponsorship', 'answers', 'help_desk', 'name', 'email' ),
);
$handed_stopped  = array();
$handed_expected = array();

// A record whose store's erase stops after its first write and before its name, so the name tells nothing; its account
// then changes before the erasure runs again. The record carries the mark of the erasure that began it, so the next
// erasure finishes it, whatever its account did since: done with nothing retained only once nothing of the person and
// no mark is left on it, and the call after has nothing to do.
foreach ( $handed_kinds as $kind => $made ) {
	$fields = $made[0] ? WPCPM_Mentor_Records::FIELDS : WPCPM_Enrollments::FIELDS;

	foreach ( $handed_stops[ (int) $made[0] ] as $stop ) {
		foreach ( $handed_changes as $how ) {
			$id      = wpcpm_test_handed_world( $made[0], $made[1] );
			$stopped = wpcpm_test_kill_at( 'handed@example.org', 'update_post_meta ' . $id . ' ' . $fields[ $stop ] );
			$record  = $made[0] ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id );
			$then    = array( $stopped, $record['name'], $record['email'], wpcpm_test_marks( $id ) );

			wpcpm_test_handed_change( $how );

			$calls  = array( WPCPM_People_Privacy::erase( 'handed@example.org' ) );
			$record = $made[0] ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id );
			$after  = array( wpcpm_test_is_erased( $record, $made[0] ), wpcpm_test_held_by( $id, $handed_markers ), wpcpm_test_marked_posts() );

			$calls[] = WPCPM_People_Privacy::erase( 'handed@example.org' );

			$handed_stopped[ $kind . ', stopped at its ' . $stop . ', ' . $how ]  = array( $then, $calls, $after );
			$handed_expected[ $kind . ', stopped at its ' . $stop . ', ' . $how ] = array( array( true, 'Handed Person', $made[1], $handed_mark ), array( $done_clean, $held_none ), array( true, array(), array() ) );
		}
	}
}

ck( 'a record whose store stopped after its first write and before its name, its account then deleted and its posts given to another or let go, or given another address, is finished by the next erasure of the address: no name, username or address of the person and no mark stay, and only that call answers done with nothing retained', $handed_stopped, $handed_expected );

// Each of the store's writes, and its history row, refused once: the store puts the record back whole and the mark
// stays. The account then changes: the record is still the erasure's that marked it, so the next erasure finishes it
// whoever holds it now, and leaves nothing of the person and no mark.
$handed_refused  = array();
$handed_expected = array();

foreach ( $handed_kinds as $kind => $made ) {
	$fields = $made[0] ? WPCPM_Mentor_Records::FIELDS : WPCPM_Enrollments::FIELDS;
	$at     = array();

	foreach ( $handed_writes[ (int) $made[0] ] as $field ) {
		$at[ 'its ' . $field ] = $fields[ $field ];
	}

	$at['its history row'] = '';

	foreach ( $at as $what => $meta_key ) {
		foreach ( $handed_changes as $how ) {
			$id                      = wpcpm_test_handed_world( $made[0], $made[1] );
			$whole                   = $made[0] ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id );
			$GLOBALS['refuse_calls'] = array( '' === $meta_key ? 'wp_insert_post ' : 'update_post_meta ' . $id . ' ' . $meta_key );
			$first                   = WPCPM_People_Privacy::erase( 'handed@example.org' );
			$then                    = array( array() === $GLOBALS['refuse_calls'], $first['items_retained'], $first['done'], ( $made[0] ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id ) ) === $whole, wpcpm_test_marks( $id ) );
			$GLOBALS['refuse_calls'] = array();

			wpcpm_test_handed_change( $how );

			$answer = WPCPM_People_Privacy::erase( 'handed@example.org' );
			$record = $made[0] ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id );

			$handed_refused[ $kind . ', ' . $what . ' refused, ' . $how ]  = array( $then, $answer, wpcpm_test_is_erased( $record, $made[0] ), wpcpm_test_held_by( $id, $handed_markers ), wpcpm_test_marked_posts() );
			$handed_expected[ $kind . ', ' . $what . ' refused, ' . $how ] = array( array( true, true, true, true, $handed_mark ), $done_clean, true, array(), array() );
		}
	}
}

ck( 'a store\'s write or its history row refused puts the record back whole and the mark stays; once the account has changed, the next erasure still finishes the record its erasure marked, leaving nothing of the person and no mark', $handed_refused, $handed_expected );

echo "\n=== The eraser: the store's own order, and its cleanup under the record's lock ===\n";

// Each store's erase, on a record of it whose every field it erases holds a value: the order its writes of those
// fields come in, the address last. The eraser finds a record its erasure began by its mark alone, never from that
// order, so it keeps no order of its own.
wpcpm_test_eraser_world();

$order_values  = array(
	0 => array(
		'reason'       => 'ORDER-REASON',
		'tutor'        => array(
			'name'  => 'Order Tutor',
			'email' => 'order.tutor@example.org',
		),
		'answers'      => array( 'Main Contribution Team' => 'ORDER-ANSWER' ),
		'files'        => array( 'ORDER-FILE' ),
		'registration' => array( 'Why' => 'ORDER-REGISTRATION' ),
		'access'       => 'ORDER-ACCESS',
		'graduation'   => array(
			'code' => 'ORDER-CODE',
			'date' => '2027-01-20',
		),
		'graduates_on' => '2027-06-30',
		'alumni'       => array( 'story' => 'ORDER-ALUMNI' ),
		'feedback'     => array( 'form' => 'ORDER-FEEDBACK' ),
		'help_desk'    => 'https://example.org/help/order',
		'username'     => 'order-user',
	),
	1 => array(
		'profile'     => 'https://profiles.wordpress.org/order-example/',
		'sponsorship' => array( 'Company' => 'ORDER-SPONSOR' ),
		'answers'     => array( 'Why' => 'ORDER-ANSWER' ),
		'help_desk'   => 'https://example.org/help/order',
	),
);
$order_written = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	$store  = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	$id     = $is_mentor ? mentor( 'mntSITE00000ORDR1', 0, 'order@example.org', 'Order Person' ) : enroll( 'enrSITE00000ORDR1', 0, 'order@example.org', 'Order Person', array( 'state' => 'enrolled' ) );
	$erased = array_merge( array_keys( ( new ReflectionClass( $store ) )->getConstant( 'ERASED' ) ), $is_mentor ? array() : array( 'tutor', 'graduation' ) );
	$by_key = array_flip( $store::FIELDS );

	foreach ( $order_values[ (int) $is_mentor ] as $field => $value ) {
		update_post_meta( $id, $store::FIELDS[ $field ], $value );
	}

	wp_cache_delete( $id, 'post_meta' );

	$GLOBALS['pmeta'][ $id ]['_wpcpm_erasing'] = array( wp_hash( 'order@example.org' ) );
	$GLOBALS['calls']                          = array();

	made( $store::erase( $id, 7, wp_hash( 'order@example.org' ) ), 'the erase of a record holding every field its store erases' );

	unset( $GLOBALS['pmeta'][ $id ]['_wpcpm_erasing'] );

	$written = array();

	foreach ( $GLOBALS['calls'] as $call ) {
		$field = isset( $call[1][1] ) && is_string( $call[1][1] ) && isset( $by_key[ $call[1][1] ] ) ? $by_key[ $call[1][1] ] : '';

		if ( in_array( $call[0], array( 'update_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) && (int) $call[1][0] === $id && in_array( $field, $erased, true ) && ! in_array( $field, $written, true ) ) {
			$written[] = $field;
		}
	}

	$order_written[ $kind ] = array( $written, $reflection->hasConstant( 'ENROLLMENT_ORDER' ) || $reflection->hasConstant( 'MENTOR_ORDER' ) );
}

ck(
	'each store\'s erase writes the fields it erases in one order, every other field in the order of its fields and then the name, the username and the address last, and the eraser keeps no order of its own',
	$order_written,
	array(
		'an enrollment'   => array( array( 'reason', 'tutor', 'answers', 'files', 'registration', 'access', 'graduation', 'graduates_on', 'alumni', 'feedback', 'help_desk', 'name', 'username', 'email' ), false ),
		'a mentor record' => array( array( 'profile', 'sponsorship', 'answers', 'help_desk', 'name', 'email' ), false ),
	)
);

// An enrollment with a tutor's address: its store's history row refused, and then the write back of its address, its
// username and its name, so only its tutor is put back, address and all; its account is then deleted and its posts
// given to another. Every field of it its store erases reads blank but the tutor, so it is not erased whole and keeps
// its mark: the next erasure of the address finishes it, the tutor's address with the rest, and the call after finds
// nothing.
wpcpm_test_eraser_world();
wpcpm_test_user( 83, 'tutor.case@example.org', 'Tutor Case' );

$tutor_id         = enroll( 'enrSITE00000TUTR1', 83, 'tutor.case@example.org', 'Tutor Case', array( 'username' => 'tutor-case-user', 'tutor' => array( 'name' => 'Case Tutor', 'email' => 'tutor.private@example.org' ), 'state' => 'enrolled' ) );
$tutor_meta       = WPCPM_Enrollments::FIELDS;
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'update_post_meta ' . $tutor_id . ' ' . $tutor_meta['email'],
	'log'   => array(),
	'call'  => static function () use ( $tutor_id, $tutor_meta ) {
		$GLOBALS['refuse_calls'] = array( 'wp_insert_post ', 'update_post_meta ' . $tutor_id . ' ' . $tutor_meta['email'], 'update_post_meta ' . $tutor_id . ' ' . $tutor_meta['username'], 'update_post_meta ' . $tutor_id . ' ' . $tutor_meta['name'] );
	},
);

WPCPM_People_Privacy::erase( 'tutor.case@example.org' );

$tutor_record            = WPCPM_Enrollments::get( $tutor_id );
$tutor_then              = array( array() === $GLOBALS['refuse_calls'], $tutor_record['name'], $tutor_record['username'], $tutor_record['email'], $tutor_record['tutor']['email'], wpcpm_test_is_erased( $tutor_record ), wpcpm_test_marks( $tutor_id ) );
$GLOBALS['sweep']        = null;
$GLOBALS['refuse_calls'] = array();

wpcpm_test_delete_account( 83, 9 );

$tutor_calls   = array( WPCPM_People_Privacy::erase( 'tutor.case@example.org' ) );
$tutor_after   = array( WPCPM_Enrollments::get( $tutor_id )['tutor']['email'], wpcpm_test_where( 'tutor.private@example.org' ), wpcpm_test_marked_posts() );
$tutor_calls[] = WPCPM_People_Privacy::erase( 'tutor.case@example.org' );

ck(
	'an enrollment whose store put back only its tutor after a refused history row, its name, username and address left erased, is not erased whole: once its posts go to another account the next erasure takes the tutor\'s address off with the rest, and the call after finds nothing',
	array( $tutor_then, $tutor_calls, $tutor_after ),
	array( array( true, 'Erased', '', '', 'tutor.private@example.org', false, array( wp_hash( 'tutor.case@example.org' ) ) ), array( $done_clean, $held_none ), array( '', array(), array() ) )
);

/**
 * One erasure of an address, and whether one lock was held when the mark came off one record.
 */
function wpcpm_test_mark_off_held( $email, $id, $lock ) {
	$seen = array();

	$GLOBALS['before_meta_delete'] = static function ( $post, $key ) use ( $id, $lock, &$seen ) {
		if ( (int) $id === $post && '_wpcpm_erasing' === $key ) {
			$seen[] = isset( $GLOBALS['opts'][ $lock ] ) && (int) $GLOBALS['opts'][ $lock ] > time() ? 'held' : 'free';
		}
	};

	$answer = WPCPM_People_Privacy::erase( $email );

	$GLOBALS['before_meta_delete'] = null;

	return array( $answer, $seen );
}

// The mark comes off only under the lock the record is held by at that moment: a record its store erased whole, a
// record whose store stopped part way that another account holds by the next erasure, in both stores, and a record
// erased whole that another account holds whose notes and mark go.
$cleanup        = array();
$cleanup_wanted = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	$id   = wpcpm_test_handed_world( $is_mentor, 'handed@example.org' );
	$lock = $is_mentor ? WPCPM_Mentor_Records::LOCK_PREFIX . 'mntSITE00000HAND1' : WPCPM_Enrollments::lock_name( 81 );

	$cleanup[ $kind . ' its store erased' ]        = wpcpm_test_mark_off_held( 'handed@example.org', $id, $lock );
	$cleanup_wanted[ $kind . ' its store erased' ] = array( $done_clean, array( 'held' ) );

	$id   = wpcpm_test_handed_world( $is_mentor, 'handed@example.org' );
	$lock = $is_mentor ? WPCPM_Mentor_Records::LOCK_PREFIX . 'mntSITE00000HAND1' : WPCPM_Enrollments::lock_name( 9 );

	wpcpm_test_kill_at( 'handed@example.org', 'update_post_meta ' . $id . ' ' . ( $is_mentor ? WPCPM_Mentor_Records::FIELDS['sponsorship'] : WPCPM_Enrollments::FIELDS['answers'] ) );
	wpcpm_test_delete_account( 81, 9 );

	$cleanup[ $kind . ' stopped part way, another account holding it' ]        = wpcpm_test_mark_off_held( 'handed@example.org', $id, $lock );
	$cleanup_wanted[ $kind . ' stopped part way, another account holding it' ] = array( $done_clean, array( 'held' ) );
}

list( $looked, $stopped, $id, $key ) = wpcpm_test_note_left();

wpcpm_test_delete_account( 81, 9 );

$cleanup['an enrollment erased whole that another account holds']        = wpcpm_test_mark_off_held( 'late.note@example.org', $id, WPCPM_Enrollments::lock_name( 9 ) );
$cleanup_wanted['an enrollment erased whole that another account holds'] = array( $done_clean, array( 'held' ) );

ck( 'the mark comes off only under the lock the record is held by at that moment, in both stores', $cleanup, $cleanup_wanted );

// An enrollment erased whole with a note and its mark left, its posts then given to another account; in the moment
// before the next erasure takes that account's lock, the record is given to a third account whose lock another request
// holds. Read again under the lock it took, the record is held by another lock: nothing of it is touched, the note and
// the mark stay and the sentence for a record being changed is said; once that lock is free the next erasure deletes
// the note and takes the mark off under it.
list( $looked, $stopped, $id, $key ) = wpcpm_test_note_left();

wpcpm_test_delete_account( 81, 9 );
wpcpm_test_user( 86, 'later.holder@example.org', 'Later Holder' );

$later_lock                  = WPCPM_Enrollments::lock_name( 86 );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 9 ),
	static function () use ( $id, $later_lock ) {
		$GLOBALS['posts'][ $id ]->post_author = '86';
		$GLOBALS['opts'][ $later_lock ]       = (string) ( time() + 60 );
	},
);
$moved_answer                = WPCPM_People_Privacy::erase( 'late.note@example.org' );
$moved_then                  = array( null === $GLOBALS['before_sreg_lock'], WPCPM_Person_Notes::count_for( $key ), wpcpm_test_marks( $id ) );
$GLOBALS['before_sreg_lock'] = null;

unset( $GLOBALS['opts'][ $later_lock ] );

ck(
	'an enrollment erased whole that carries the mark and a note, given to another account in the moment before the next erasure takes its lock, while that account\'s lock is held: the note and the mark stay, with the sentence for a record being changed, and the erasure after, once the lock is free, finishes them',
	array( $moved_answer, $moved_then, WPCPM_People_Privacy::erase( 'late.note@example.org' ), WPCPM_Person_Notes::count_for( $key ), wpcpm_test_marked_posts() ),
	array(
		array(
			'items_removed'  => false,
			'items_retained' => true,
			'messages'       => array( $changing_sentence ),
			'done'           => true,
		),
		array( true, 1, array( wp_hash( 'late.note@example.org' ) ) ),
		$done_clean,
		0,
		array(),
	)
);

// An enrollment another account holds at the person's address, marked by a stopped erasure or never marked; an
// Administrator corrects its address to its holder's own in the moment the eraser takes the record's lock. The marked
// record is the erasure's that marked it: the correction is refused, the record kept as it is, and the erasure finishes
// it. The record never marked is the holder's: the correction is written, the store asked to take the person's address
// off changes nothing, and the call says to run the erasure again; the erasure after finds nothing of the person.
$corrected        = array();
$corrected_wanted = array();

foreach ( array( 'marked', 'never marked' ) as $kind ) {
	if ( 'marked' === $kind ) {
		$id = wpcpm_test_handed_world( false, 'handed@example.org' );

		wpcpm_test_kill_at( 'handed@example.org', 'update_post_meta ' . $id . ' ' . WPCPM_Enrollments::FIELDS['help_desk'] );
		wpcpm_test_delete_account( 81, 9 );
	} else {
		wpcpm_test_eraser_world();

		$id = enroll( 'enrSITE00000PLAN1', 9, 'handed@example.org', 'Plain Holder', array( 'state' => 'enrolled' ) );
	}

	$correction                  = null;
	$GLOBALS['before_sreg_lock'] = array(
		WPCPM_Enrollments::lock_name( 9 ),
		static function () use ( $id, &$correction ) {
			$correction = WPCPM_Enrollments::patch( $id, array( 'email' => 'holder.own@example.org' ), 9, 'manager' );
			$correction = is_wp_error( $correction ) ? $correction->get_error_code() : 'written';
		},
	);
	$answer                      = WPCPM_People_Privacy::erase( 'handed@example.org' );
	$then                        = array( null === $GLOBALS['before_sreg_lock'], $correction, $answer, WPCPM_Enrollments::get( $id )['email'], wpcpm_test_marks( $id ) );
	$GLOBALS['before_sreg_lock'] = null;
	$next                        = WPCPM_People_Privacy::erase( 'handed@example.org' );

	$corrected[ $kind ]        = array( $then, $next, WPCPM_Enrollments::get( $id )['email'], wpcpm_test_marked_posts() );
	$corrected_wanted[ $kind ] = 'marked' === $kind
		? array( array( true, 'wpcpm_enr_erasing', $done_clean, '', array() ), $held_none, '', array() )
		: array( array( true, 'written', $left_changing, 'holder.own@example.org', array() ), $held_none, 'holder.own@example.org', array() );
}

ck( 'an enrollment another account holds, its address corrected to its holder\'s own in the moment the eraser takes its lock: marked by a stopped erasure, the correction is refused and the erasure finishes the record; never marked, the correction is kept and the call says to run the erasure again, and the erasure after finds nothing', $corrected, $corrected_wanted );

// A begun record whose address an Administrator corrects while the original account still holds it: the correction
// is refused in both stores and the record kept as it is, so the next erasure of the first address finishes it, and
// the corrected address's erasure finds nothing.
foreach ( array( 'enrollment', 'mentor record' ) as $kind ) {
	$w          = wpcpm_test_eraser_world();
	$is_mentor  = 'mentor record' === $kind;
	$store      = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	$id         = $is_mentor ? mentor( 'mntSITE00000CORR1', 51, 'zdzblo.mentoring@example.org', 'Corrected Mentor', array( 'profile' => 'https://example.org/corrected-mentor/', 'answers' => array( 'Why' => 'CORRECTED-MENTOR-ANSWER' ) ) ) : $p1;
	$field      = $is_mentor ? WPCPM_Mentor_Records::FIELDS['email'] : WPCPM_Enrollments::FIELDS['username'];
	$before     = $store::get( $id );
	$stopped    = wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $id . ' ' . $field );
	$begun      = $store::get( $id );
	$correction = $store::patch( $id, array( 'email' => 'real.owner@example.org' ), 9, 'manager' );
	$then       = array( is_wp_error( $correction ) ? array( $correction->get_error_code(), $correction->get_error_message() ) : $correction, $store::get( $id ) === $begun );
	$calls      = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ), WPCPM_People_Privacy::erase( 'zdzblo@example.org' ), WPCPM_People_Privacy::erase( 'real.owner@example.org' ) );

	ck(
		'a begun account-held ' . $kind . ' refuses an Administrator\'s correction of its address and is kept as it is; the next erasure of the first address finishes it, and the corrected address\'s erasure finds nothing',
		array( $stopped, $begun['name'], $begun['email'] === $before['email'], $then, $calls, wpcpm_test_is_erased( $store::get( $id ), $is_mentor ), wpcpm_test_marks( $id ) ),
		array( true, 'Erased', true, array( array( $is_mentor ? 'wpcpm_mrec_erased' : 'wpcpm_enr_erasing', $erasing_sentence ), true ), array( $done_clean, $held_none, $held_none ), true, array() )
	);
}

// An empty address is kept as a present empty hash. A later address cannot prove that this record left the person
// whose account still holds it, so that account's erasure finishes the whole record and its dependent posts.
foreach ( array( 'enrollment', 'mentor record' ) as $kind ) {
	$w         = wpcpm_test_eraser_world();
	$is_mentor = 'mentor record' === $kind;
	$store     = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	$id        = $is_mentor ? mentor( 'mntSITE00000EMPTY', 51, '', 'Empty Address Mentor', array( 'profile' => 'https://example.org/empty-address/', 'answers' => array( 'Why' => 'EMPTY-ADDRESS-ANSWER' ) ) ) : enroll( 'enrSITE00000EMPTY', 51, '', 'Empty Address Student', array( 'username' => 'empty-address-student', 'answers' => array( 'Why' => 'EMPTY-ADDRESS-ANSWER' ), 'graduation' => array( 'code' => 'EMPTY-ADDRESS-CODE' ), 'state' => 'enrolled' ) );
	// The mentor record's store writes its name last when there is no address to blank, so it is left named "Erased"
	// with its other fields by a refused history row whose write back of the name is refused too.
	$stopped   = $is_mentor ? wpcpm_test_refuse_row( 'zdzblo@example.org', $id, WPCPM_Mentor_Records::FIELDS['name'] )[1] : wpcpm_test_kill_at( 'zdzblo@example.org', 'update_post_meta ' . $id . ' ' . WPCPM_Enrollments::FIELDS['username'] );
	$begun     = $store::get( $id );
	$refused   = $store::patch( $id, array( 'email' => 'corrected.owner@example.org' ), 9, 'manager' );
	$refused   = array( is_wp_error( $refused ) ? $refused->get_error_code() : $refused, $store::get( $id )['email'] );

	// Written past every writer's refusal: the record carries the stopped erasure's mark, which `add()` refuses.
	$note         = wpcpm_test_note_past_refusals( $begun['key'], 'EMPTY-ADDRESS-NOTE' );
	$row          = history_row( $begun['key'], $is_mentor ? 'mentor_rec_changed' : 'enrollment_changed', 'Formerly empty address history.', array( 'note' => 'EMPTY-ADDRESS-HISTORY' ), 9 );
	$owner_calls  = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ), WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );

	ck(
		'an account-held ' . $kind . ' begun with an empty address refuses a correction of its address, and the next erasure finishes it with its notes and history and leaves no mark',
		array( $stopped, $begun['name'], $begun['email'], $begun['user_id'], '' !== $begun[ $is_mentor ? 'profile' : 'username' ], $refused, $owner_calls, wpcpm_test_is_erased( $store::get( $id ), $is_mentor ), wpcpm_test_marks( $id ), get_post( $note ), wpcpm_test_where( 'EMPTY-ADDRESS-HISTORY' ) ),
		array( true, 'Erased', '', 51, true, array( $is_mentor ? 'wpcpm_mrec_erased' : 'wpcpm_enr_erasing', '' ), array( $done_clean, $held_none ), true, array(), null, array() )
	);
}

// A record marked and refused at its store's first write, so the store put it back whole, then held by another person's
// account: it is still the erasure's that marked it, so the next erasure erases it whole and takes the mark off. The
// account being deleted afterward brings no erasure of it; the next calls find nothing of it.
$w         = wpcpm_test_eraser_world();
$linked_id = enroll( 'enrSITE00000LINK1', 0, 'zdzblo@example.org', 'Linked Later', array( 'username' => 'linked-later-example', 'answers' => array( 'Main Contribution Team' => 'LINKED-ANSWER' ), 'state' => 'enrolled' ) );

$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'refuse',
	'at'    => 'update_post_meta ' . $linked_id . ' ' . WPCPM_Enrollments::FIELDS['name'],
	'log'   => array(),
);
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['sweep'] = null;

$GLOBALS['posts'][ $linked_id ]->post_author = 52;
$gone_calls                                  = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );
$record                                      = WPCPM_Enrollments::get( $linked_id );
$gone_then                                   = array( $record['name'], $record['email'], $record['username'], wpcpm_test_marks( $linked_id ) );

unset( $GLOBALS['users'][52] );

$gone_calls[] = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$gone_calls[] = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'a record marked and put back whole by its store, then held by another person\'s account, is still the erasure\'s that marked it: the next erasure erases it whole and takes the mark off, and once that account is deleted the next erasures find nothing of it',
	array( $gone_then, $gone_calls, wpcpm_test_is_erased( WPCPM_Enrollments::get( $linked_id ) ), wpcpm_test_marks( $linked_id ) ),
	array(
		array( 'Erased', '', '', array() ),
		array( $done_clean, $held_none, $held_none ),
		true,
		array(),
	)
);

/** A PHP file's code without its comments. */
function wpcpm_test_code_of( $path ) {
	$code = '';

	foreach ( token_get_all( (string) file_get_contents( $path ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}

		$code .= is_array( $token ) ? $token[1] : $token;
	}

	return $code;
}

/** One method of a class's code, from its name to its closing brace, or ''. */
function wpcpm_test_method_of( $code, $name ) {
	if ( ! preg_match( '/\n\t(?:public |private |protected )?(?:static )?function ' . preg_quote( $name, '/' ) . '\s*\(.*?\n\t\}\n/s', $code, $m ) ) {
		return '';
	}

	return $m[0];
}

/** Whether each text comes in a method after the one before it. */
function wpcpm_test_in_order( $method, array $texts ) {
	$at = 0;

	foreach ( $texts as $text ) {
		$found = '' === $method ? false : strpos( $method, $text, $at );

		if ( false === $found ) {
			return false;
		}

		$at = $found + strlen( $text );
	}

	return true;
}

// No writer adds a note to an erased record, so a note on one is the person's: the notes' store is asked for a note by
// three writers alone, and each reads the record again under the lock it is held by and refuses one that is erased
// whole, as this class reads one, before it adds. The enrollments' store calls an enrollment erased by its name, its
// username and its address, three of the fields this class reads, with the same blanks.
$note_writers = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$adds = substr_count( wpcpm_test_code_of( $file->getPathname() ), 'WPCPM_Person_Notes::add(' );

		if ( $adds > 0 ) {
			$note_writers[ basename( $file->getPathname() ) ] = $adds;
		}
	}
}

ksort( $note_writers );

$card_code   = wpcpm_test_code_of( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-card.php' );
$mentor_code = wpcpm_test_code_of( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-card.php' );
$move_code   = wpcpm_test_code_of( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' );
$move_brings = wpcpm_test_method_of( $move_code, 'bring' );

$erased_fields = array_intersect_key( $erased_enrollment, array_flip( array( 'name', 'email', 'username' ) ) );

ck(
	'no writer adds a note to an erased record: the notes\' store is asked for one by the enrollment card, the mentor card and the switch\'s note import alone, and each reads the record again under its lock and refuses one erased whole before it adds',
	array(
		$note_writers,
		wpcpm_test_in_order( wpcpm_test_method_of( $card_code, 'note_under_lock' ), array( '$now  = self::fresh(', 'self::takes_no_note( $now )', 'WPCPM_Person_Notes::add(' ) ),
		wpcpm_test_in_order( wpcpm_test_method_of( $card_code, 'takes_no_note' ), array( 'WPCPM_Enrollments::is_erased( $record )', 'return true;' ) ),
		array_intersect_key( ( new ReflectionClass( 'WPCPM_Enrollments' ) )->getConstant( 'ERASED' ), $erased_fields ) === $erased_fields && 3 === count( $erased_fields ),
		wpcpm_test_in_order( wpcpm_test_method_of( $mentor_code, 'handle_note' ), array( 'WPCPM_Mentor_Records::with_lock(', '$now = WPCPM_Mentor_Records::get( $post );', 'self::taken( $now )', 'WPCPM_Person_Notes::add(' ) ),
		wpcpm_test_in_order( wpcpm_test_method_of( $mentor_code, 'taken' ), array( 'WPCPM_People_Privacy::is_erased( $record, true )' ) ),
		array( substr_count( $move_code, 'self::bring_notes(' ), substr_count( wpcpm_test_method_of( $move_code, 'bring_notes' ), 'WPCPM_Person_Notes::add(' ) ),
		wpcpm_test_in_order( $move_brings, array( '$fresh = $mentor ? WPCPM_Mentor_Records::get( $subject[\'post_id\'] ) : WPCPM_Enrollments::get( $subject[\'post_id\'] );', 'WPCPM_People_Privacy::is_erased( $fresh, $mentor )', 'return true;', 'self::bring_notes(', 'WPCPM_Mentor_Records::with_lock( $subject[\'key\'], $work ) : WPCPM_Enrollments::with_lock(' ) ),
	),
	array(
		array(
			'class-wpcpm-enrollment-card.php' => 1,
			'class-wpcpm-mentor-card.php'     => 1,
			'class-wpcpm-people-move.php'     => 1,
		),
		true,
		true,
		true,
		true,
		true,
		array( 1, 1 ),
		true,
	)
);

// A record erased whole whose request stopped before the mark's delete, then held by another person's account, and a
// note on it, put there by the notes' store itself: no writer adds a note to an erased record (the check above says
// so), so a note on one is the person's. The next erasure of the first address deletes its notes and then the mark,
// and neither that account's own erasure nor the next one of the first address finds anything more of it. An
// enrollment, and a mentor record.
$note_kept = array();

foreach ( array( 'enrollment', 'mentor record' ) as $kind ) {
	$w        = wpcpm_test_eraser_world();
	$note_key = 'enrollment' === $kind ? 'enrSITE00000NOTEA' : 'mntSITE00000NOTEA';
	$note_id  = 'enrollment' === $kind ? enroll( $note_key, 0, 'zdzblo@example.org', 'Note A Person', array( 'username' => 'note-a-example', 'state' => 'enrolled' ) ) : mentor( $note_key, 0, 'zdzblo@example.org', 'Note A Mentor', array( 'profile' => 'https://profiles.wordpress.org/note-a-example/' ) );
	$stopped  = wpcpm_test_kill_at( 'zdzblo@example.org', 'delete_post_meta ' . $note_id . ' ' . $mark_key );
	$record   = 'enrollment' === $kind ? WPCPM_Enrollments::get( $note_id ) : WPCPM_Mentor_Records::get( $note_id );
	$then     = array( $stopped, wpcpm_test_is_erased( $record, 'enrollment' !== $kind ), wpcpm_test_marks( $note_id ) );

	$GLOBALS['posts'][ $note_id ]->post_author = 52;
	// Written past every writer's refusal: the record carries the stopped erasure's mark, which `add()` refuses.
	wpcpm_test_note_past_refusals( $note_key, 'NOTE-WHILE-B called Student B about it' );

	$note_calls = array();

	foreach ( array( 'zdzblo@example.org', 'student.b@example.org', 'zdzblo@example.org' ) as $address ) {
		$note_calls[] = array( WPCPM_People_Privacy::erase( $address ), wpcpm_test_marks( $note_id ), array() !== wpcpm_test_where( 'NOTE-WHILE-B' ) );
	}

	$note_kept[ $kind ] = array( $then, $note_calls );
}

ck(
	'a record erased whole that keeps a mark and that another person\'s account then holds loses its notes and then the mark at the next erasure of the address, and nothing more of it is taken up after',
	$note_kept,
	array_fill_keys(
		array( 'enrollment', 'mentor record' ),
		array(
			array( true, true, array( wp_hash( 'zdzblo@example.org' ) ) ),
			array(
				array( $done_clean, array(), false ),
				array( $done_clean, array(), false ),
				array( $held_none, array(), false ),
			),
		)
	)
);

// The person's own record erased whole, its request stopped at the mark's delete. Before the next erasure the
// person's account is given another address, or deleted and its posts given to another account. The record is erased
// and still marked, so it is not dropped as that account's: the next erasure of the address takes the mark off, and the
// call after finds nothing more.
$unmark_stopped = array();
$unmark_wanted  = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	foreach ( array( 'the mark' => $mark_key ) as $what => $meta_key ) {
		foreach ( array( 'another address', 'given to another account' ) as $how ) {
			$id      = wpcpm_test_handed_world( $is_mentor, 'handed@example.org' );
			$stopped = wpcpm_test_kill_at( 'handed@example.org', 'delete_post_meta ' . $id . ' ' . $meta_key );
			$then    = array( $stopped, wpcpm_test_is_erased( $is_mentor ? WPCPM_Mentor_Records::get( $id ) : WPCPM_Enrollments::get( $id ), $is_mentor ), wpcpm_test_marks( $id ) );

			wpcpm_test_handed_change( $how );

			$calls   = array( WPCPM_People_Privacy::erase( 'handed@example.org' ) );
			$left    = array( wpcpm_test_marks( $id ), WPCPM_People_Privacy::erasing( $id ) );
			$calls[] = WPCPM_People_Privacy::erase( 'handed@example.org' );

			$unmark_stopped[ $kind . ', stopped at ' . $what . ', ' . $how ] = array( $then, $calls, $left );
			$unmark_wanted[ $kind . ', stopped at ' . $what . ', ' . $how ]  = array( array( true, true, $handed_mark ), array( $done_clean, $held_none ), array( array(), false ) );
		}
	}
}

ck( 'a record erased whole whose request stopped while its mark came off, whose account then has another address or whose posts go to another account, has the mark taken off by the next erasure of the address', $unmark_stopped, $unmark_wanted );

// A request stopped between the move row's data, its reason blanked, and its words.
$w         = wpcpm_test_eraser_world();
$moved_row = array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e1, 0 ), static function ( $row ) { return 'enrollment_moved' === $row['kind']; } ) )[0];
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'kill',
	'at'    => 'wp_update_post ' . $moved_row['id'],
	'log'   => array(),
);

try {
	WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
} catch ( WPCPM_Test_Kill $kill ) {
	unset( $kill );
}

$GLOBALS['sweep'] = null;
$moved_was        = get_post( $moved_row['id'] )->post_content;
$moved_data_was   = get_post_meta( $moved_row['id'], '_wpcpm_log_data', true );

WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'a move to Dropped out whose reason was blanked in its data but not yet in its words is written again by the next call',
	array( $moved_was, $moved_data_was['reason'], get_post( $moved_row['id'] )->post_content ),
	array( 'Moved from Enrolled to Dropped out: Moved away.', '', 'Moved from Enrolled to Dropped out.' )
);

echo "\n=== The eraser: a write refused ===\n";

/**
 * One erasure with a write planted to be refused once, then the next call: the first answer, what the first call
 * left, whether the write was asked for, the second answer, and what is left after it.
 */
function wpcpm_test_refused_once( callable $planted, callable $left ) {
	$w                       = wpcpm_test_eraser_world();
	$GLOBALS['refuse_calls'] = array( $planted( $w ) );
	$first                   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$was                     = $left( $w );
	$asked                   = array() === $GLOBALS['refuse_calls'];
	$second                  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	return array( $first, $was, $asked, $second, $left( $w ) );
}

$retained_answer = array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true );
$clean_answer    = array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true );
$refusals        = array(
	'a note\'s delete: the enrollment waits with it'                    => array(
		static function () use ( $note_new ) { return 'wp_delete_post ' . $note_new; },
		static function () use ( $p1, $note_new ) { return array( WPCPM_Enrollments::get( $p1 )['name'], null !== get_post( $note_new ) ); },
		array( 'Źdźbło Łąkowe', true ),
		array( 'Erased', false ),
	),
	'the registry\'s write: the enrollment waits with its entries'      => array(
		static function () { return 'update_option wpcpm_people_files'; },
		static function () use ( $p1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], isset( $GLOBALS['opts']['wpcpm_people_files']['attPICTURE0000001'] ) ); },
		array( 'Źdźbło Łąkowe', true ),
		array( 'Erased', false ),
	),
	'the row owing the enrollment\'s mentor a telling'                  => array(
		static function () use ( $e1 ) { return 'delete_option wpcpm_people_mentee_owed_' . $e1; },
		static function () use ( $p1, $e1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], array_key_exists( 'wpcpm_people_mentee_owed_' . $e1, $GLOBALS['opts'] ) ); },
		array( 'Źdźbło Łąkowe', true ),
		array( 'Erased', false ),
	),
	'a row owing the person, as a mentor, a telling'                    => array(
		static function () { return 'drop_owed wpcpm_people_mentee_owed_enrSITE000000000B'; },
		static function () use ( $pm1 ) { return array( WPCPM_Mentor_Records::get( $pm1 )['name'], array_key_exists( 'wpcpm_people_mentee_owed_enrSITE000000000B', $GLOBALS['opts'] ) ); },
		array( '架空 花子', true ),
		array( 'Erased', false ),
	),
	'an older row named by the mentor record\'s key'                    => array(
		static function ( $w ) { return 'wp_update_post ' . $w['named_row']; },
		static function ( $w ) use ( $pm1 ) { return array( WPCPM_Mentor_Records::get( $pm1 )['name'], get_post( $w['named_row'] )->post_content ); },
		array( '架空 花子', 'Mentor changed from 架空 花子 to Mentor B.' ),
		array( 'Erased', 'Mentor changed from mntSITE0000000001 to mntSITE0000000002.' ),
	),
	'the enrollment store\'s own write'                                  => array(
		static function () use ( $p1 ) { return 'update_post_meta ' . $p1 . ' ' . WPCPM_Enrollments::FIELDS['answers']; },
		static function () use ( $p1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], array() !== WPCPM_Enrollments::get( $p1 )['answers'] ); },
		array( 'Źdźbło Łąkowe', true ),
		array( 'Erased', false ),
	),
	'the mentor store\'s own write'                                      => array(
		static function () use ( $pm1 ) { return 'update_post_meta ' . $pm1 . ' ' . WPCPM_Mentor_Records::FIELDS['profile']; },
		static function () use ( $pm1 ) { return array( WPCPM_Mentor_Records::get( $pm1 )['name'], WPCPM_Mentor_Records::get( $pm1 )['profile'] ); },
		array( '架空 花子', 'https://profiles.wordpress.org/zdzblo-example/' ),
		array( 'Erased', '' ),
	),
	'the eraser\'s mark on the enrollment: its store\'s erase is not begun' => array(
		static function () use ( $p1, $mark_key ) { return 'update_post_meta ' . $p1 . ' ' . $mark_key; },
		static function () use ( $p1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Enrollments::get( $p1 )['answers'] !== array(), wpcpm_test_marks( $p1 ) ); },
		array( 'Źdźbło Łąkowe', true, array() ),
		array( 'Erased', false, array() ),
	),
	'the eraser\'s mark on the mentor record: its store\'s erase is not begun' => array(
		static function () use ( $pm1, $mark_key ) { return 'update_post_meta ' . $pm1 . ' ' . $mark_key; },
		static function () use ( $pm1 ) { return array( WPCPM_Mentor_Records::get( $pm1 )['name'], wpcpm_test_marks( $pm1 ) ); },
		array( '架空 花子', array() ),
		array( 'Erased', array() ),
	),
	'the mark\'s delete once the enrollment is erased: the mark waits for the next call' => array(
		static function () use ( $p1, $mark_key ) { return 'delete_post_meta ' . $p1 . ' ' . $mark_key; },
		static function () use ( $p1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Enrollments::get( $p1 )['email'], wpcpm_test_marks( $p1 ) ); },
		array( 'Erased', '', array( wp_hash( 'zdzblo@example.org' ) ) ),
		array( 'Erased', '', array() ),
	),
	'the address taken off a record another account holds'              => array(
		static function () use ( $p5 ) { return 'update_post_meta ' . $p5 . ' ' . WPCPM_Enrollments::FIELDS['email']; },
		static function () use ( $p5 ) { return WPCPM_Enrollments::get( $p5 )['email']; },
		'zdzblo@example.org',
		'',
	),
	'a key the account keeps'                                           => array(
		static function () { return 'delete_user_meta 51 wpcpm_flash'; },
		static function () { return array_key_exists( 'wpcpm_flash', $GLOBALS['umeta'][51] ); },
		true,
		false,
	),
	'the account\'s map of pictures'                                    => array(
		static function () { return 'delete_user_meta 51 _wpcpm_report_images'; },
		static function () { return array_key_exists( '_wpcpm_report_images', $GLOBALS['umeta'][51] ); },
		true,
		false,
	),
	'a registration of the address'                                     => array(
		static function () use ( $r1 ) { return 'wp_delete_post ' . $r1; },
		static function () use ( $r1 ) { return null !== get_post( $r1 ); },
		true,
		false,
	),
	'a registration from another address: the enrollment it names waits' => array(
		static function ( $w ) { return 'wp_delete_post ' . $w['reg_other']; },
		static function ( $w ) use ( $p1 ) { return array( WPCPM_Enrollments::get( $p1 )['name'], null !== get_post( $w['reg_other'] ) ); },
		array( 'Źdźbło Łąkowe', true ),
		array( 'Erased', false ),
	),
	'a post left half written'                                          => array(
		static function ( $w ) { return 'wp_delete_post ' . $w['half_here']; },
		static function ( $w ) { return null !== get_post( $w['half_here'] ); },
		true,
		false,
	),
);

foreach ( $refusals as $what => $case ) {
	ck( 'refused once, ' . $what . ': retained with the sentence and done; the next call finishes it', wpcpm_test_refused_once( $case[0], $case[1] ), array( $retained_answer, $case[2], true, $clean_answer, $case[3] ) );
}

// A record whose note, stored file or row owing a telling is left for the next erasure: an enrollment carries the mark
// from the moment it is begun, before any of its files is touched, and so does a mentor record.
$unbegun = array();

foreach (
	array(
		'a note\'s delete'                => array( 'wp_delete_post ' . $note_new, $p1, false ),
		'a stored file\'s delete'         => array( 'forget people/2026/0a1b2c3d.bin', $p1, false ),
		'a row owing the mentor a telling' => array( 'drop_owed wpcpm_people_mentee_owed_enrSITE000000000B', $pm1, true ),
	) as $what => $case
) {
	$w                       = wpcpm_test_eraser_world();
	$GLOBALS['refuse_calls'] = array( $case[0] );
	$unbegun_answer          = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$record                  = $case[2] ? WPCPM_Mentor_Records::get( $case[1] ) : WPCPM_Enrollments::get( $case[1] );

	$unbegun[ $what ] = array( $unbegun_answer['items_retained'], array() === $GLOBALS['refuse_calls'], $record['name'], wpcpm_test_marks( $case[1] ) );
}

ck(
	'a record left for the next erasure by its note, its stored file or a row owing its mentor a telling: an enrollment and a mentor record already carry the address\'s mark',
	$unbegun,
	array(
		'a note\'s delete'                => array( true, true, 'Źdźbło Łąkowe', array( wp_hash( 'zdzblo@example.org' ) ) ),
		'a stored file\'s delete'         => array( true, true, 'Źdźbło Łąkowe', array( wp_hash( 'zdzblo@example.org' ) ) ),
		'a row owing the mentor a telling' => array( true, true, '架空 花子', array( wp_hash( 'zdzblo@example.org' ) ) ),
	)
);

// A mentor record whose erasure stops after its mark (a note's delete or a history row refused), or at its mark: the
// first leaves the record marked and erasing() true, the second deletes nothing, and the next call finishes either.
$mentor_stop = array();

foreach (
	array(
		'a note\'s delete'    => array( 'wp_delete_post ' . $note_mentor, null, true ),
		'a history row'       => array( 'row', null, true ),
		'the mark itself'     => array( 'update_post_meta ' . $pm1 . ' ' . $mark_key, null, false ),
	) as $what => $case
) {
	$w                        = wpcpm_test_eraser_world();
	$mentor_rows              = array_values( array_filter( WPCPM_Institution_Audit::entries_for_mentor_rec( $m1, 0 ), static function ( $row ) { return ! empty( $row['data']['note'] ); } ) );
	$GLOBALS['refuse_calls']  = array( 'row' === $case[0] ? 'update_post_meta ' . $mentor_rows[0]['id'] . ' ' . WPCPM_Institution_Audit::META_DATA : $case[0] );
	$GLOBALS['refuse_update'] = array();
	$stop_answer              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$stop_record              = WPCPM_Mentor_Records::get( $pm1 );
	$stop_state               = array( $stop_answer['items_retained'], array() === $GLOBALS['refuse_calls'], $stop_record['name'], wpcpm_test_marks( $pm1 ), WPCPM_People_Privacy::erasing( $pm1 ), WPCPM_Person_Notes::count_for( $m1 ) > 0 );
	$next_answer              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	$mentor_stop[ $what ] = array( $stop_state, $next_answer['items_retained'], WPCPM_Mentor_Records::get( $pm1 )['name'], wpcpm_test_marks( $pm1 ), WPCPM_People_Privacy::erasing( $pm1 ), WPCPM_Person_Notes::count_for( $m1 ) );
}

$mark_kept = array( wp_hash( 'zdzblo@example.org' ) );

ck(
	'a mentor record whose erasure stopped after its mark stays marked, so erasing() answers true; one whose mark was refused is left whole with its notes; the next call finishes either and lifts the mark as an enrollment\'s does',
	$mentor_stop,
	array(
		'a note\'s delete' => array( array( true, true, '架空 花子', $mark_kept, true, true ), false, 'Erased', array(), false, 0 ),
		'a history row'    => array( array( true, true, '架空 花子', $mark_kept, true, false ), false, 'Erased', array(), false, 0 ),
		'the mark itself'  => array( array( true, true, '架空 花子', array(), false, true ), false, 'Erased', array(), false, 0 ),
	)
);

// A delete that answers the post, as core answers one it deleted, while the post is still there: read again, it is
// one that did not go.
$w                       = wpcpm_test_eraser_world();
$GLOBALS['delete_keeps'] = array( $r1 => true );
$kept_first              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$kept_was                = null !== get_post( $r1 );
$kept_asked              = array() === $GLOBALS['delete_keeps'];
$kept_second             = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a registration whose delete answers it while it is still there is read again: retained with the sentence and done; the next call deletes it', array( $kept_first, $kept_was, $kept_asked, $kept_second, get_post( $r1 ) ), array( $retained_answer, true, true, $clean_answer, null ) );

echo "\n=== The eraser: the fill's registry ===\n";

$entry_b2 = array(
	'row'    => 'recREPORTSB000001',
	'column' => 'Final report',
	'name'   => 'student-b-new.pdf',
	'type'   => 'application/pdf',
	'size'   => 2048,
	'stored' => array(
		'airtable' => 'attSTUDENTB000002',
		'path'     => 'people/2026/student-b-new.bin',
		'name'     => 'student-b-new.pdf',
	),
);

// The request holds a copy of the registry older than the table: a sync stored another person's file meanwhile.
$w                                                          = wpcpm_test_eraser_world();
$GLOBALS['opt_cache']['wpcpm_people_files']                 = $GLOBALS['opts']['wpcpm_people_files'];
$GLOBALS['opts']['wpcpm_people_files']['attSTUDENTB000002'] = $entry_b2;
$stale_copy                                                 = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a request\'s older copy of the registry: read afresh from the table, the person\'s entries go and the entry a sync stored meanwhile stays', array( $stale_copy, array_keys( $GLOBALS['opts']['wpcpm_people_files'] ) ), array( $clean_answer, array( 'attSTUDENTB000001', 'attSTUDENTB000002' ) ) );

// A sync stores another person's file while the eraser deletes the person's first one.
$w                = wpcpm_test_eraser_world();
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 1,
	'log'   => array(),
	'call'  => static function () use ( $entry_b2 ) {
		$GLOBALS['opts']['wpcpm_people_files']['attSTUDENTB000002'] = $entry_b2;
	},
);
$meanwhile        = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['sweep'] = null;

ck( 'a sync\'s entry written between the eraser\'s first read and its write stays: the registry is read again right before each write', array( $meanwhile, array_keys( $GLOBALS['opts']['wpcpm_people_files'] ) ), array( $clean_answer, array( 'attSTUDENTB000001', 'attSTUDENTB000002' ) ) );

// A sync that read the registry before the erasure saves its copy after it; and an entry of an enrollment no
// account holds, which no address finds once it is erased.
$w = wpcpm_test_eraser_world();
$GLOBALS['opts']['wpcpm_people_files']['attHELDBYNONE0001'] = array(
	'row'    => $e6,
	'column' => 'Final report',
	'name'   => 'zdzblo-held-by-none.pdf',
	'stored' => array(
		'airtable' => 'attHELDBYNONE0001',
		'path'     => 'people/2026/held-by-none.bin',
		'name'     => 'zdzblo-held-by-none.pdf',
	),
);
$GLOBALS['private_files']['people/2026/held-by-none.bin'] = 'HELD-BY-NONE-BYTES';
$registry_then = $GLOBALS['opts']['wpcpm_people_files'];
$first_erase   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$after_first   = array_keys( $GLOBALS['opts']['wpcpm_people_files'] );

$GLOBALS['opts']['wpcpm_people_files'] = $registry_then;
$mended                                = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the erasure forgets the entry of an enrollment no account holds, and deletes its file', array( $first_erase, $after_first, isset( $GLOBALS['private_files']['people/2026/held-by-none.bin'] ) ), array( $clean_answer, array( 'attSTUDENTB000001' ), false ) );
ck( 'an older copy that brought the person\'s entries back: the next call takes up what the person\'s own erased records still name, and the entry of an enrollment no account holds, which no address finds once it is erased, stays as it is', array( $mended, array_keys( $GLOBALS['opts']['wpcpm_people_files'] ), wpcpm_test_where( 'zdzblo-' ) ), array( array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ), array( 'attSTUDENTB000001', 'attHELDBYNONE0001' ), array() ) );
$GLOBALS['calls']            = array();
$GLOBALS['wpdb']->statements = array();
$third                       = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'and a call after that writes nothing and takes no lock', array( $third, writes(), wpcpm_test_lock_writes() ), array( array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ), array(), 0 ) );

// The same older copy brought back, and the next erasure is of somebody else: it reads and writes nothing of the
// person's records, and answers nothing held.
$w             = wpcpm_test_eraser_world();
$registry_then = $GLOBALS['opts']['wpcpm_people_files'];
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['opts']['wpcpm_people_files'] = $registry_then;
$mended_by_other                       = WPCPM_People_Privacy::erase( 'nobody.here@example.org' );

ck( 'an older copy brought back is left as it is by an erasure of another address, which answers nothing held', array( $mended_by_other, $GLOBALS['opts']['wpcpm_people_files'] === $registry_then ), array( $held_none, true ) );

/** The queries a call made that ask for records by their name: each one's type and what it asked. */
function wpcpm_test_name_queries() {
	$asks    = array();
	$by_name = static function ( $meta_query ) use ( &$by_name ) {
		foreach ( (array) $meta_query as $clause ) {
			if ( is_array( $clause ) && ( isset( $clause['key'] ) ? in_array( $clause['key'], array( WPCPM_Enrollments::META_NAME, WPCPM_Mentor_Records::META_NAME ), true ) : $by_name( $clause ) ) ) {
				return true;
			}
		}

		return false;
	};

	foreach ( $GLOBALS['queries'] as $query ) {
		if ( ( isset( $query['meta_key'] ) && in_array( $query['meta_key'], array( WPCPM_Enrollments::META_NAME, WPCPM_Mentor_Records::META_NAME ), true ) ) || ( isset( $query['meta_query'] ) && $by_name( $query['meta_query'] ) ) ) {
			$asks[] = array( $query['post_type'], isset( $query['meta_query'] ) ? $query['meta_query'] : array( $query['meta_key'], $query['meta_value'] ) );
		}
	}

	return $asks;
}

// Which rows an erased or marked enrollment holds: one query for the rows asked, the enrollments named "Erased" or
// carrying a mark whose key or Students Reports row is one of them, and nothing at all for no rows. An erasure of an
// address the site holds nothing for asks nothing by a name or a mark: it reads nothing of another person's records.
$w = wpcpm_test_eraser_world();
$GLOBALS['queries'] = array();
$rows_none          = WPCPM_People_Privacy::erased_rows( array() );
$asked_none         = wpcpm_test_name_queries();
$rows_live          = WPCPM_People_Privacy::erased_rows( array( 'recREPORTS0000001', 'recREPORTSB000001' ) );
$asked_rows         = wpcpm_test_name_queries();

$GLOBALS['queries'] = array();
WPCPM_People_Privacy::erase( 'nobody.here@example.org' );

ck(
	'erased_rows() reads nothing for no rows, asks the enrollments named "Erased" or carrying a mark whose key or Students Reports row is one of the rows in one query, answers none for live records, and an erasure of an address the site holds nothing for asks nothing by a name',
	array( $rows_none, $asked_none, $rows_live, $asked_rows, wpcpm_test_name_queries() ),
	array(
		array(),
		array(),
		array(),
		array(
			array(
				'wpcpm_enrollment',
				array(
					'relation' => 'AND',
					array(
						'relation' => 'OR',
						array(
							'key'     => '_wpcpm_enr_key',
							'value'   => array( 'recREPORTS0000001', 'recREPORTSB000001' ),
							'compare' => 'IN',
						),
						array(
							'key'     => '_wpcpm_enr_airtable',
							'value'   => array( 'reports:recREPORTS0000001', 'reports:recREPORTSB000001' ),
							'compare' => 'IN',
						),
					),
					array(
						'relation' => 'OR',
						array(
							'key'   => '_wpcpm_enr_name',
							'value' => 'Erased',
						),
						array(
							'key'     => '_wpcpm_erasing',
							'compare' => 'EXISTS',
						),
					),
				),
			),
		),
		array(),
	)
);

// The person's report row has a registry entry whose stored file another person's enrollment names too: the person's
// erasure keeps the shared file and says so, and forgets the erased enrollment's own registry entry so nothing is left
// to retry on later erasures. If an older sync copy brings that entry back, another address's erasure forgets it
// without reporting a retained item and keeps the shared file intact.
function wpcpm_test_shared_entry_world( $with_entry ) {
	global $p10;

	$w = wpcpm_test_eraser_world();
	wpcpm_test_attachment( 98780, 0, '2026/12/shared-by-two.png' );
	made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Screenshot of the site' => array( array( 'airtable' => 'attSHAREDREG00001', 'attachment' => 98780, 'name' => 'shared-by-two.png' ) ) ) ), 9, 'manager' ), 'the file another person names' );

	if ( $with_entry ) {
		$GLOBALS['opts']['wpcpm_people_files']['attSHAREDREG00001'] = array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Screenshot of the site',
			'name'   => 'shared-by-two.png',
			'type'   => 'image/png',
			'size'   => 1024,
			'stored' => array(
				'airtable'   => 'attSHAREDREG00001',
				'attachment' => 98780,
				'name'       => 'shared-by-two.png',
			),
		);
	}

	return $w;
}

$shared_runs = array();

foreach ( array( 'with the entry' => true, 'without it' => false ) as $how => $with_entry ) {
	$w     = wpcpm_test_shared_entry_world( $with_entry );
	$first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$later = array();

	foreach ( array( 'nobody.here@example.org', 'admin.nine@example.org', 'no.account@example.org' ) as $address ) {
		$later[ $address ] = WPCPM_People_Privacy::erase( $address );
	}

	$recheck = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$restored_mend = $held_none;
	if ( $with_entry ) {
		$GLOBALS['opts']['wpcpm_people_files']['attSHAREDREG00001'] = array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Screenshot of the site',
			'name'   => 'shared-by-two.png',
			'type'   => 'image/png',
			'size'   => 1024,
			'stored' => array(
				'airtable'   => 'attSHAREDREG00001',
				'attachment' => 98780,
				'name'       => 'shared-by-two.png',
			),
		);
		$restored_mend = WPCPM_People_Privacy::erase( 'nobody.here@example.org' );
	}

	$shared_runs[ $how ] = array( $first, $later, $recheck, $restored_mend, isset( $GLOBALS['opts']['wpcpm_people_files']['attSHAREDREG00001'] ), null !== get_post( 98780 ) );
}

ck(
	'a shared file entry of the person\'s erased row is forgotten once the row is erased while the file stays; other addresses answer without retaining anything, and leave an entry an older sync copy restores as it is',
	array( $shared_runs['with the entry'][0]['messages'], $shared_runs['with the entry'][1], $shared_runs['with the entry'][2], $shared_runs['with the entry'][3], $shared_runs['with the entry'][4], $shared_runs['with the entry'][5] ),
	array( array( $shared_sentence ), $shared_runs['without it'][1], $held_none, $held_none, true, true )
);

// The person erased whole; then an older copy of the registry brings back an entry of their report row whose stored
// file will not be deleted. Another person's erasure finishes, the account's keys with it, as it would without that
// entry; the person's own next erasure says the file, and the one after it can be deleted deletes it.
$stuck_runs = array();

foreach ( array( 'without it' => false, 'with the entry' => true ) as $how => $with_entry ) {
	$w = wpcpm_test_eraser_world();
	WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	if ( $with_entry ) {
		$GLOBALS['private_files']['people/2026/stuck.bin']          = 'STUCK-BYTES';
		$GLOBALS['opts']['wpcpm_people_files']['attSTUCK000000001'] = array(
			'row'    => 'recREPORTS0000001',
			'column' => 'Final report',
			'name'   => 'stuck.pdf',
			'type'   => 'application/pdf',
			'size'   => 10,
			'stored' => array(
				'airtable' => 'attSTUCK000000001',
				'path'     => 'people/2026/stuck.bin',
				'name'     => 'stuck.pdf',
			),
		);
		WPCPM_Private_Files::$refuse = array( 'people/2026/stuck.bin' );
	}

	$none = WPCPM_People_Privacy::erase( 'nobody.here@example.org' );
	$b    = WPCPM_People_Privacy::erase( 'student.b@example.org' );

	$stuck_runs[ $how ] = array( $none, $b, isset( $GLOBALS['umeta'][52] ) ? array_keys( $GLOBALS['umeta'][52] ) : array() );
}

$stuck_own                   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
WPCPM_Private_Files::$refuse = array();
$stuck_freed                 = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'an erased person\'s file that will not be deleted holds back no other erasure: they answer, and the account\'s keys go, as without it',
	$stuck_runs['with the entry'],
	$stuck_runs['without it']
);
ck(
	'and it is said on the person\'s own next erasure, which deletes it once it can be deleted',
	array( $stuck_own, $stuck_freed, isset( $GLOBALS['private_files']['people/2026/stuck.bin'] ), isset( $GLOBALS['opts']['wpcpm_people_files']['attSTUCK000000001'] ) ),
	array( array( 'items_removed' => false, 'items_retained' => true, 'messages' => array( $failed_sentence ), 'done' => true ), $clean_answer, false, false )
);

// An enrollment erased whole that kept this address's mark and is now held by another live account establishes no file
// ownership: across the record, account map, account private attachment and registry-only routes, for both a local key
// and a Students Reports row, the requester's file and the stale registry entry go with no retained item.
foreach ( array( 'record', 'account-map', 'account-private', 'registry-only' ) as $route ) {
	foreach ( array( 'key', 'report' ) as $by ) {
		wpcpm_test_eraser_world();
		$erased_id = enroll(
			'enrSITE0000MRKED1',
			0,
			'zdzblo@example.org',
			'Erased Marked',
			array(
				'username' => 'erased-marked',
				'state'    => 'enrolled',
				'airtable' => array( 'reports' => 'recREPORTSMRKED01' ),
			)
		);
		$stopped                                      = wpcpm_test_kill_at( 'zdzblo@example.org', 'delete_post_meta ' . $erased_id . ' ' . $mark_key );
		$GLOBALS['posts'][ $erased_id ]->post_author = 52;
		$erased_whole                                 = wpcpm_test_is_erased( WPCPM_Enrollments::get( $erased_id ) );

		$att_id = 98963;
		wpcpm_test_attachment( $att_id, 51, '2026/12/stale-excluded.png' );
		$entry = array(
			'attachment' => $att_id,
			'name'       => 'stale-excluded.png',
		);

		$registry                     = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
		$registry['attSTALEEXCL0001'] = array(
			'row'    => 'key' === $by ? 'enrSITE0000MRKED1' : 'recREPORTSMRKED01',
			'column' => 'Final report',
			'stored' => $entry,
		);
		update_option( WPCPM_People_Files::OPT, $registry, false );

		if ( 'record' === $route ) {
			$own_live = enroll( 'enrSITE0000LIVEZ1', 51, 'zdzblo@example.org', 'Live Z', array( 'username' => 'live-z', 'state' => 'enrolled' ) );
			made( WPCPM_Enrollments::patch( $own_live, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'own live file' );
		} elseif ( 'account-map' === $route ) {
			update_user_meta( 51, WPCPM_Student_Report_Form::META_IMAGES, array( 'shot' => $att_id ) );
		} elseif ( 'account-private' === $route ) {
			enroll( 'enrSITE0000LIVEZ2', 51, 'zdzblo@example.org', 'Live Z2', array( 'username' => 'live-z2', 'state' => 'enrolled' ) );
		} else {
			$GLOBALS['posts'][ $att_id ]->post_author = 0;
		}

		$excluded_ans = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

		ck(
			'an erased marked enrollment held by another account does not protect a file on the ' . $route . ' route through ' . $by,
			array( $stopped, $erased_whole, null === get_post( $att_id ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEEXCL0001'] ), $excluded_ans ),
			array( true, true, true, false, $clean_answer )
		);
	}
}

// An erasure reads and writes nothing of another person's records: a locked live enrollment keeps its attachment or
// private file and its own registry entry, and the stale entry of another person's erased record stays as it was.
foreach ( array( 'attachment', 'path' ) as $kind ) {
	wpcpm_test_eraser_world();
	enroll( 'enrSITE0000ERASDA', 0, 'erased.a@example.org', 'Erased A', array( 'username' => 'erased-a', 'state' => 'enrolled' ) );
	WPCPM_People_Privacy::erase( 'erased.a@example.org' );

	$att_id = 98970;
	$path   = 'people/2026/locked-b.bin';
	if ( 'attachment' === $kind ) {
		wpcpm_test_attachment( $att_id, 52, '2026/12/locked-b.png' );
		$entry = array( 'attachment' => $att_id, 'name' => 'locked-b.png' );
	} else {
		$GLOBALS['private_files'][ $path ] = 'LOCKED-B-BYTES';
		$entry                             = array( 'path' => $path, 'name' => 'locked-b.bin' );
	}

	made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'locked live file' );
	$registry                     = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
	$registry['attSTALEFORA00001'] = array( 'row' => 'enrSITE0000ERASDA', 'column' => 'Final report', 'stored' => $entry );
	$registry['attLIVEFORB000001'] = array( 'row' => WPCPM_Enrollments::get( $p10 )['key'], 'column' => 'Final report', 'stored' => $entry );
	update_option( WPCPM_People_Files::OPT, $registry, false );

	$b_lock      = WPCPM_Enrollments::lock_name( 52, 'student.b@example.org' );
	$b_token     = WPCPM_Lock::take( $b_lock, 30 );
	$locked_ans  = WPCPM_People_Privacy::erase( 'student.b@example.org' );
	WPCPM_Lock::release( $b_lock, $b_token );

	$file_live = 'attachment' === $kind ? null !== get_post( $att_id ) : ( isset( $GLOBALS['private_files'][ $path ] ) && 'LOCKED-B-BYTES' === $GLOBALS['private_files'][ $path ] );

	ck(
		'an erasure of a locked live enrollment leaves its ' . $kind . ' and registry entry, and the stale entry of another person\'s erased record, as they were',
		array( ! wpcpm_test_is_erased( WPCPM_Enrollments::get( $p10 ) ), $file_live, isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attLIVEFORB000001'] ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEFORA00001'] ), $locked_ans ),
		array_merge( array( true, true, true, true ), array( array_merge( $retained_answer, array( 'items_removed' => false ) ) ) )
	);
}

// A 51st live enrollment left for the next page keeps its file and registry entry on page 1, and another person's
// erased record's stale entry stays as it was on both pages.
wpcpm_test_eraser_world();
enroll( 'enrSITE0000ERPAGE', 0, 'erased.page@example.org', 'Erased Page', array( 'username' => 'erased-page', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'erased.page@example.org' );

wpcpm_test_user( 888, 'paged.student@example.org', 'Paged Student' );
$last_id = 0;
for ( $i = 1; $i <= 51; $i++ ) {
	$last_id = enroll( sprintf( 'enrSITE000PG%05d', $i ), 888, 'paged.student@example.org', 'Paged Student', array( 'username' => 'paged-' . $i, 'state' => 'graduated' ) );
}

$att_id = 98979;
wpcpm_test_attachment( $att_id, 888, '2026/12/paged-51.png' );
$entry = array( 'attachment' => $att_id, 'name' => 'paged-51.png' );
made( WPCPM_Enrollments::patch( $last_id, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'enrollment 51 file' );
$registry                      = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
$registry['attSTALEPAGE00001'] = array( 'row' => 'enrSITE0000ERPAGE', 'column' => 'Final report', 'stored' => $entry );
$registry['attLIVEPAGE510001'] = array( 'row' => WPCPM_Enrollments::get( $last_id )['key'], 'column' => 'Final report', 'stored' => $entry );
update_option( WPCPM_People_Files::OPT, $registry, false );

$page1      = WPCPM_People_Privacy::erase( 'paged.student@example.org' );
$after_p1   = array( ! wpcpm_test_is_erased( WPCPM_Enrollments::get( $last_id ) ), null !== get_post( $att_id ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attLIVEPAGE510001'] ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEPAGE00001'] ) );
$page2      = WPCPM_People_Privacy::erase( 'paged.student@example.org' );
$after_p2   = array( wpcpm_test_is_erased( WPCPM_Enrollments::get( $last_id ) ), null === get_post( $att_id ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attLIVEPAGE510001'] ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEPAGE00001'] ) );

ck(
	'page 1 preserves a 51st live enrollment\'s file and registry entry and leaves another person\'s erased record\'s stale entry as it was; page 2 finishes it, and that entry, which names the file just deleted, goes with it',
	array( $page1, $after_p1, $page2, $after_p2 ),
	array(
		array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => false ),
		array( true, true, true, true ),
		$clean_answer,
		array( true, true, false, false ),
	)
);

// A Media Library (inherit) attachment authored by the requester and named only by another person's erased record
// survives the requester's erasure, and the erased record's stale entry stays as it was.
wpcpm_test_eraser_world();
enroll( 'enrSITE0000ERASDB', 0, 'erased.b@example.org', 'Erased B', array( 'username' => 'erased-b', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'erased.b@example.org' );

wpcpm_test_attachment( 98971, 52, '2026/12/sponsor-logo.png', 'inherit' );
$registry                      = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
$registry['attSTALELOGO00001'] = array(
	'row'    => 'enrSITE0000ERASDB',
	'column' => 'Final report',
	'stored' => array( 'attachment' => 98971, 'name' => 'sponsor-logo.png' ),
);
update_option( WPCPM_People_Files::OPT, $registry, false );

$logo_ans = WPCPM_People_Privacy::erase( 'student.b@example.org' );

ck(
	'an erasure leaves the requester\'s Media Library attachment intact and another person\'s erased record\'s stale entry as it was',
	array( null !== get_post( 98971 ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALELOGO00001'] ), $logo_ans ),
	array( true, true, $clean_answer )
);

// A private attachment authored by the requester and named only by another person's erased record's stale entry is not
// deleted while the account waits on a lock, and the account route deletes it when it runs; the stale entry stays as
// it was.
wpcpm_test_eraser_world();
enroll( 'enrSITE0000ERASDC', 0, 'erased.c@example.org', 'Erased C', array( 'username' => 'erased-c', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'erased.c@example.org' );

wpcpm_test_attachment( 98972, 52, '2026/12/private-student-b.png', 'private' );
$priv_entry                    = array(
	'row'    => 'enrSITE0000ERASDC',
	'column' => 'Final report',
	'stored' => array( 'attachment' => 98972, 'name' => 'private-student-b.png' ),
);
$registry                      = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
$registry['attSTALEPRIV00001'] = $priv_entry;
update_option( WPCPM_People_Files::OPT, $registry, false );

$b_lock       = WPCPM_Enrollments::lock_name( 52, 'student.b@example.org' );
$b_token      = WPCPM_Lock::take( $b_lock, 30 );
$priv_locked  = WPCPM_People_Privacy::erase( 'student.b@example.org' );
WPCPM_Lock::release( $b_lock, $b_token );
$priv_mid     = array( null !== get_post( 98972 ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEPRIV00001'] ) );
$priv_final   = WPCPM_People_Privacy::erase( 'student.b@example.org' );

ck(
	'a file only another person\'s erased record\'s stale entry names waits while the requester\'s account waits, and the account route deletes the requester\'s own private attachment; the stale entry stays as it was',
	array( $priv_locked, $priv_mid, $priv_final, null === get_post( 98972 ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEPRIV00001'] ) ),
	array( array_merge( $retained_answer, array( 'items_removed' => false ) ), array( true, true ), $clean_answer, true, true )
);

// File ownership lookups prime the post caches of matched other enrollments before reading them.
wpcpm_test_eraser_world();
wpcpm_test_attachment( 98981, 0, '2026/12/primed-shared.png' );
$primed_entry = array( 'attachment' => 98981, 'name' => 'primed-shared.png' );
made( WPCPM_Enrollments::patch( $p1, array( 'files' => array( 'Final report' => array( $primed_entry ) ) ), 9, 'manager' ), 'primed shared file on p1' );
made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Final report' => array( $primed_entry ) ) ), 9, 'manager' ), 'primed shared file on p10' );
$GLOBALS['primes']      = array();
$GLOBALS['primed']      = array();
$GLOBALS['unprimed']    = array();
$GLOBALS['watch_reads'] = true;
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['watch_reads'] = false;

$primed_p10 = false;
foreach ( $GLOBALS['primes'] as $prime ) {
	if ( in_array( (int) $p10, $prime[0], true ) && false === $prime[1] && true === $prime[2] ) {
		$primed_p10 = true;
	}
}

ck(
	'the ownership lookup primes the post caches of matched other enrollments before reading them',
	array( $primed_p10, isset( $GLOBALS['unprimed'][ 'wpcpm_enrollment:' . $p10 ] ) ),
	array( true, false )
);


// An account with no enrollments of its own whose image map names an attachment owned by another live enrollment only
// through the registry still protects that attachment and its registry entry, and an erased enrollment of another
// person naming the same file stays as it was.
wpcpm_test_eraser_world();
enroll( 'enrSITE0000ERMAP1', 0, 'erased.map@example.org', 'Erased Map', array( 'username' => 'erased-map', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'erased.map@example.org' );
wpcpm_test_user( 54, 'no.enrollments.map@example.org', 'Map Only Account' );
wpcpm_test_attachment( 98965, 54, '2026/12/map-only-reg-owned.png' );
update_user_meta( 54, WPCPM_Student_Report_Form::META_IMAGES, array( 'shot' => 98965 ) );
$registry                       = $GLOBALS['opts'][ WPCPM_People_Files::OPT ];
$registry['attREGONLYOWN00001'] = array(
	'row'    => WPCPM_Enrollments::get( $p10 )['key'],
	'column' => 'Final report',
	'stored' => array( 'attachment' => 98965, 'name' => 'map-only-reg-owned.png' ),
);
$registry['attSTALEMAP000001'] = array(
	'row'    => 'enrSITE0000ERMAP1',
	'column' => 'Final report',
	'stored' => array( 'attachment' => 98965, 'name' => 'map-only-reg-owned.png' ),
);
update_option( WPCPM_People_Files::OPT, $registry, false );
$map_only_ans = WPCPM_People_Privacy::erase( 'no.enrollments.map@example.org' );

ck(
	'an account with no enrollments keeps an image-map attachment and its live registry owner, and leaves another person\'s erased record\'s stale entry as it was',
	array( null !== get_post( 98965 ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attREGONLYOWN00001'] ), isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attSTALEMAP000001'] ), metadata_exists( 'user', 54, WPCPM_Student_Report_Form::META_IMAGES ), $map_only_ans ),
	array( true, true, true, false, array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $shared_sentence ), 'done' => true ) )
);

echo "\n=== The eraser: the registry, record by record, under the files lock ===\n";

/** The registry's entries by their IDs, as the table holds them. */
function wpcpm_test_registry() {
	return isset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ) && is_array( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ) ? $GLOBALS['opts'][ WPCPM_People_Files::OPT ] : array();
}

/** Whether a stored file is still there: an attachment by its post, a private file by its path. */
function wpcpm_test_file_live( $kind, $ref ) {
	return 'attachment' === $kind ? null !== get_post( $ref ) : isset( $GLOBALS['private_files'][ $ref ] );
}

/**
 * Other people's records erased whole, each with a stale entry of the registry that names a file of its own: the
 * records first, the entries after, as an older copy of the list brings them back. Their entries' IDs.
 *
 * @param int    $count  How many.
 * @param string $prefix Two capitals the keys and IDs carry.
 * @param string $kind   'attachment' or 'path'.
 * @param bool   $stuck  Whether the store refuses to delete a private file.
 * @return string[] The entries' IDs, in the records' order.
 */
function wpcpm_test_older_erased( $count, $prefix, $kind = 'attachment', $stuck = false ) {
	$keys = array();

	for ( $i = 1; $i <= $count; $i++ ) {
		$key = sprintf( 'enrSITE000%s%05d', $prefix, $i );
		enroll( $key, 0, strtolower( $prefix ) . '.' . $i . '@example.org', 'Erased ' . $prefix . ' ' . $i, array( 'username' => 'er-' . strtolower( $prefix ) . '-' . $i, 'state' => 'enrolled' ) );
		WPCPM_People_Privacy::erase( strtolower( $prefix ) . '.' . $i . '@example.org' );
		$keys[] = $key;
	}

	$registry = wpcpm_test_registry();
	$ids      = array();

	foreach ( $keys as $at => $key ) {
		$n  = $at + 1;
		$id = sprintf( 'attOLD%s%07d', $prefix, $n );

		if ( 'path' === $kind ) {
			$path                              = 'people/2026/old-' . strtolower( $prefix ) . '-' . $n . '.bin';
			$GLOBALS['private_files'][ $path ] = 'OLD-BYTES-' . $n;
			$stored                            = array( 'path' => $path, 'name' => 'old-' . $n . '.bin' );

			if ( $stuck ) {
				WPCPM_Private_Files::$refuse[] = $path;
			}
		} else {
			$attachment = 510000 + $n + ( crc32( $prefix ) % 10000 );
			wpcpm_test_attachment( $attachment, 0, '2026/12/old-' . strtolower( $prefix ) . '-' . $n . '.png' );
			$stored = array( 'attachment' => $attachment, 'name' => 'old-' . $n . '.png' );
		}

		$registry[ $id ] = array( 'row' => $key, 'column' => 'Final report', 'stored' => $stored );
		$ids[]           = $id;
	}

	update_option( WPCPM_People_Files::OPT, $registry, false );

	return $ids;
}

/** One erasure after another, until one says it is done: the answers. */
function wpcpm_test_erase_through( $email ) {
	$answers = array();

	do {
		$answers[] = WPCPM_People_Privacy::erase( $email );
	} while ( ! end( $answers )['done'] && count( $answers ) < 8 );

	return $answers;
}

// The requester's own erased record, with a file the registry still names, comes after 50 and after 100 of other
// people's erased records that hold entries too: the first call deletes the requester's own file and forgets its
// entry whatever stands before it, and the others' entries, which are not the requester's, stay as they were.
foreach ( array( 50, 100 ) as $older ) {
	foreach ( array( 'attachment', 'path' ) as $kind ) {
		wpcpm_test_eraser_world();
		$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
		$old_ids                                    = wpcpm_test_older_erased( $older, 'PA', $kind );

		wpcpm_test_user( 901, 'own.past@example.org', 'Own Past' );
		enroll( 'enrSITE00OWNPAST1', 901, 'own.past@example.org', 'Own Past', array( 'username' => 'own-past', 'state' => 'enrolled' ) );
		WPCPM_People_Privacy::erase( 'own.past@example.org' );

		$ref   = 'attachment' === $kind ? 99001 : 'people/2026/own-past.bin';
		$entry = 'attachment' === $kind ? array( 'attachment' => 99001, 'name' => 'own-past.png' ) : array( 'path' => $ref, 'name' => 'own-past.bin' );

		if ( 'attachment' === $kind ) {
			wpcpm_test_attachment( 99001, 901, '2026/12/own-past.png', 'inherit' );
		} else {
			$GLOBALS['private_files'][ $ref ] = 'OWN-PAST-BYTES';
		}

		$registry                    = wpcpm_test_registry();
		$registry['attOWNPAST000001'] = array( 'row' => 'enrSITE00OWNPAST1', 'column' => 'Final report', 'stored' => $entry );
		update_option( WPCPM_People_Files::OPT, $registry, false );

		$first  = WPCPM_People_Privacy::erase( 'own.past@example.org' );
		$after1 = array( wpcpm_test_file_live( $kind, $ref ), isset( wpcpm_test_registry()['attOWNPAST000001'] ), count( array_intersect( $old_ids, array_keys( wpcpm_test_registry() ) ) ) );
		$second = WPCPM_People_Privacy::erase( 'own.past@example.org' );

		ck(
			'the requester\'s own erased record\'s ' . $kind . ' goes with its entry in the first call after ' . $older . ' other erased records, whose entries stay: the second call has nothing to do',
			array( $first, $after1, $second ),
			array( $clean_answer, array( false, false, $older ), $held_none )
		);
	}
}

// Fifty stuck records of other people stand in front of the requester's own erased record: they are not the
// requester's, so nothing of them is tried, and the requester's own file goes in the first call.
wpcpm_test_eraser_world();
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
WPCPM_Private_Files::$refuse                = array();
wpcpm_test_older_erased( 50, 'ST', 'path', true );
wpcpm_test_user( 902, 'starved.own@example.org', 'Starved Own' );
enroll( 'enrSITE00STARVED1', 902, 'starved.own@example.org', 'Starved Own', array( 'username' => 'starved', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'starved.own@example.org' );
$GLOBALS['private_files']['people/2026/starved-own.bin'] = 'STARVED-OWN-BYTES';
$registry                         = wpcpm_test_registry();
$registry['attSTARVEDOWN001']      = array( 'row' => 'enrSITE00STARVED1', 'column' => 'Final report', 'stored' => array( 'path' => 'people/2026/starved-own.bin', 'name' => 'starved.bin' ) );
update_option( WPCPM_People_Files::OPT, $registry, false );
$starved = wpcpm_test_erase_through( 'starved.own@example.org' );

ck(
	'fifty stuck files of other people in front of the requester\'s own record hold nothing back: one call deletes the requester\'s file and forgets its entry, answers clean, and the stuck ones are as they were',
	array( $starved, isset( $GLOBALS['private_files']['people/2026/starved-own.bin'] ), isset( wpcpm_test_registry()['attSTARVEDOWN001'] ), count( array_filter( array_keys( wpcpm_test_registry() ), static function ( $id ) { return 0 === strpos( $id, 'attOLDST' ); } ) ), isset( $GLOBALS['private_files']['people/2026/old-st-1.bin'] ) ),
	array( array( $clean_answer ), false, false, 50, true )
);
WPCPM_Private_Files::$refuse = array();

// The requester has 51 and 101 erased records of their own, each naming a file: PAGE of them a call, the answer
// not done until the last, every file and entry gone at the end.
foreach ( array( 51, 101 ) as $own_count ) {
	wpcpm_test_eraser_world();
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
	wpcpm_test_user( 903, 'many.own@example.org', 'Many Own' );

	for ( $i = 1; $i <= $own_count; $i++ ) {
		enroll( sprintf( 'enrSITE00MO%06d', $i ), 903, 'many.own@example.org', 'Many Own', array( 'username' => 'mo-' . $i, 'state' => 'graduated' ) );
	}

	wpcpm_test_erase_through( 'many.own@example.org' );
	$registry = array();

	for ( $i = 1; $i <= $own_count; $i++ ) {
		$path                              = 'people/2026/many-own-' . $i . '.bin';
		$GLOBALS['private_files'][ $path ] = 'MANY-OWN-' . $i;
		$registry[ sprintf( 'attMANYOWN%06d', $i ) ] = array( 'row' => sprintf( 'enrSITE00MO%06d', $i ), 'column' => 'Final report', 'stored' => array( 'path' => $path, 'name' => 'mo.bin' ) );
	}

	update_option( WPCPM_People_Files::OPT, $registry, false );
	$answers = wpcpm_test_erase_through( 'many.own@example.org' );

	ck(
		$own_count . ' erased records of the requester\'s own, each with a file: ' . (int) ceil( $own_count / 50 ) . ' calls, each not done until the last, and no file or entry left',
		array( array_column( $answers, 'done' ), count( array_filter( array_keys( $GLOBALS['private_files'] ), static function ( $path ) { return 0 === strpos( $path, 'people/2026/many-own-' ); } ) ), count( wpcpm_test_registry() ), array_values( array_unique( array_column( $answers, 'items_retained' ) ) ) ),
		array( 51 === $own_count ? array( false, true ) : array( false, false, true ), 0, 0, array( false ) )
	);
}

// A live record of the requester that shares a file with a live record of another person stands after 49, 50 and 100
// erased records of others: its entry goes in the same call that erases it whole, the file stays for the other person
// and is said once, and no later call says it again.
foreach ( array( 49, 50, 100 ) as $older ) {
	wpcpm_test_eraser_world();
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
	wpcpm_test_older_erased( $older, 'SH' );

	wpcpm_test_user( 904, 'live.past@example.org', 'Live Past' );
	$live_pid = enroll( 'enrSITE00LIVEP001', 904, 'live.past@example.org', 'Live Past', array( 'username' => 'live-past', 'state' => 'enrolled' ) );
	wpcpm_test_attachment( 99050, 0, '2026/12/live-past-shared.png' );
	$entry = array( 'attachment' => 99050, 'name' => 'live-past-shared.png' );
	made( WPCPM_Enrollments::patch( $live_pid, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'live past file' );
	made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'the other person\'s file' );
	$registry                     = wpcpm_test_registry();
	$registry['attLIVEPAST00001'] = array( 'row' => 'enrSITE00LIVEP001', 'column' => 'Final report', 'stored' => $entry );
	update_option( WPCPM_People_Files::OPT, $registry, false );

	$answers = array();
	$rows    = array();

	for ( $c = 1; $c <= 3; $c++ ) {
		$answers[] = WPCPM_People_Privacy::erase( 'live.past@example.org' );
		$rows[]    = isset( wpcpm_test_registry()['attLIVEPAST00001'] );
	}

	ck(
		'a live record sharing a file, after ' . $older . ' erased records of others: erased whole and its entry forgotten in the first call, the shared file left and said once, the next calls clean',
		array( $answers, $rows, null !== get_post( 99050 ) ),
		array(
			array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $shared_sentence ), 'done' => true ), $held_none, $held_none ),
			array( false, false, false ),
			true,
		)
	);
}

// A live record's own entry of a file another live record names stays while a later step of its erasure stops, and
// goes only once it is erased whole: the entry is the only thing that still tells the next erasure what to delete.
foreach ( array( 'stopped before the record is erased', 'refused' ) as $how ) {
	wpcpm_test_eraser_world();
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
	wpcpm_test_user( 906, 'half.shared@example.org', 'Half Shared' );
	$half_pid = enroll( 'enrSITE00HALFSH01', 906, 'half.shared@example.org', 'Half Shared', array( 'username' => 'half-shared', 'state' => 'enrolled' ) );
	wpcpm_test_attachment( 99060, 0, '2026/12/half-shared.png' );
	$entry = array( 'attachment' => 99060, 'name' => 'half-shared.png' );
	made( WPCPM_Enrollments::patch( $half_pid, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'half shared file' );
	made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'the other person\'s file' );
	$registry                     = wpcpm_test_registry();
	$registry['attHALFSHARED0001'] = array( 'row' => 'enrSITE00HALFSH01', 'column' => 'Final report', 'stored' => $entry );
	$registry['attHALFOTHER00001'] = array( 'row' => WPCPM_Enrollments::get( $p10 )['key'], 'column' => 'Final report', 'stored' => $entry );
	update_option( WPCPM_People_Files::OPT, $registry, false );

	if ( 'refused' === $how ) {
		$GLOBALS['refuse_calls'] = array( 'update_post_meta ' . $half_pid . ' ' . WPCPM_Enrollments::FIELDS['email'] );
		$stopped                 = true;
		$first                   = WPCPM_People_Privacy::erase( 'half.shared@example.org' );
	} else {
		$stopped = wpcpm_test_kill_at( 'half.shared@example.org', 'update_post_meta ' . $half_pid . ' ' . WPCPM_Enrollments::FIELDS['email'] );
		$first   = null;
	}

	$mid    = array( ! wpcpm_test_is_erased( WPCPM_Enrollments::get( $half_pid ) ), isset( wpcpm_test_registry()['attHALFSHARED0001'] ), isset( wpcpm_test_registry()['attHALFOTHER00001'] ), null !== get_post( 99060 ) );
	$second = WPCPM_People_Privacy::erase( 'half.shared@example.org' );
	$end    = array( wpcpm_test_is_erased( WPCPM_Enrollments::get( $half_pid ) ), isset( wpcpm_test_registry()['attHALFSHARED0001'] ), isset( wpcpm_test_registry()['attHALFOTHER00001'] ), null !== get_post( 99060 ) );

	ck(
		'a live record\'s own entry of a shared file stays while a later step of its erasure is ' . $how . ', and goes when it is erased whole; the other record\'s entry and the file stay',
		array( $stopped, $mid, $end, $second['items_retained'] ),
		array( true, array( true, true, true, true ), array( true, false, true, true ), true )
	);
}
$GLOBALS['refuse_calls'] = array();

// Another person's file named by an erased record's entry is none of the requester's erasure: the requester's own
// erasure marks and writes nothing of it, whatever author the file has, so a file a live record of the requester
// holds as its own stays to be deleted by the one erasure that owns it.
foreach ( array( 'private', 'inherit' ) as $status ) {
	wpcpm_test_eraser_world();
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
	wpcpm_test_user( 912, 'owner.a@example.org', 'Owner A' );
	wpcpm_test_user( 913, 'owner.b@example.org', 'Owner B' );
	$a_pid = enroll( 'enrSITE00OWNERA01', 912, 'owner.a@example.org', 'Owner A', array( 'username' => 'owner-a', 'state' => 'enrolled' ) );
	WPCPM_People_Privacy::erase( 'owner.a@example.org' );
	$b_pid = enroll( 'enrSITE00OWNERB01', 913, 'owner.b@example.org', 'Owner B', array( 'username' => 'owner-b', 'state' => 'enrolled' ) );
	wpcpm_test_attachment( 99102, 912, '2026/12/owner-a-' . $status . '.png', $status );
	$entry = array( 'attachment' => 99102, 'name' => 'owner-a.png' );
	made( WPCPM_Enrollments::patch( $b_pid, array( 'files' => array( 'Final report' => array( $entry ) ) ), 9, 'manager' ), 'the file B names' );
	$registry                     = wpcpm_test_registry();
	$registry['attOWNERASTALE01'] = array( 'row' => 'enrSITE00OWNERA01', 'column' => 'Final report', 'stored' => $entry );
	update_option( WPCPM_People_Files::OPT, $registry, false );

	$b_ans   = WPCPM_People_Privacy::erase( 'owner.b@example.org' );
	$between = array( null !== get_post( 99102 ), isset( wpcpm_test_registry()['attOWNERASTALE01'] ) );
	$a_ans   = WPCPM_People_Privacy::erase( 'owner.a@example.org' );

	ck(
		'an attachment the first owner holds as ' . $status . ', named by the second owner\'s record, which the second owner\'s erasure keeps and says: the first owner\'s stale entry is not touched by it, and the first owner\'s own erasure deletes the file and forgets the entry',
		array( $b_ans, $between, $a_ans, null === get_post( 99102 ), isset( wpcpm_test_registry()['attOWNERASTALE01'] ) ),
		array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $shared_sentence ), 'done' => true ), array( true, true ), $clean_answer, true, false )
	);
}

// A record of the requester without an account that stops right before its mark is taken off keeps its entry, the
// author's file and the mark through an unrelated person's erasure; the requester's retry deletes the file.
foreach ( array( 'private', 'inherit' ) as $status ) {
	wpcpm_test_eraser_world();
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
	wpcpm_test_user( 911, 'unlinked.a@example.org', 'Unlinked A' );
	$u_pid   = enroll( 'enrSITE00UNLINK01', 0, 'unlinked.a@example.org', 'Unlinked A', array( 'username' => 'unlinked-a', 'state' => 'enrolled' ) );
	$stopped = wpcpm_test_kill_at( 'unlinked.a@example.org', 'delete_post_meta ' . $u_pid . ' ' . $mark_key );
	wpcpm_test_attachment( 99101, 911, '2026/12/unlinked-' . $status . '.png', $status );
	$registry                     = wpcpm_test_registry();
	$registry['attUNLINKSTALE01'] = array( 'row' => 'enrSITE00UNLINK01', 'column' => 'Final report', 'stored' => array( 'attachment' => 99101, 'name' => 'unlinked.png' ) );
	update_option( WPCPM_People_Files::OPT, $registry, false );

	$other = WPCPM_People_Privacy::erase( 'nothing.held@example.org' );
	$mid   = array( null !== get_post( 99101 ), isset( wpcpm_test_registry()['attUNLINKSTALE01'] ) );
	$retry = WPCPM_People_Privacy::erase( 'unlinked.a@example.org' );

	ck(
		'an unlinked record stopped before its mark came off, with an attachment its author holds as ' . $status . ': an unrelated erasure touches neither the entry nor the file, and its own retry deletes the file and forgets the entry',
		array( $stopped, $other, $mid, $retry, null === get_post( 99101 ), isset( wpcpm_test_registry()['attUNLINKSTALE01'] ), '' === (string) get_post_meta( $u_pid, $mark_key, true ) ),
		array( true, $held_none, array( true, true ), $clean_answer, true, false, true )
	);
}

echo "\n=== The eraser: the files' sync played at each point of an erasure ===\n";

/** A page of the Students Reports table: one row, the attachments by ID => link. */
function wpcpm_test_sync_page( $row, array $links ) {
	$cells = array();

	foreach ( $links as $id => $link ) {
		$cells[] = array(
			'id'       => $id,
			'url'      => $link,
			'filename' => 'synced.png',
			'size'     => 100,
			'type'     => 'image/png',
		);
	}

	$columns = WPCPM_People_Files::file_columns();

	return array( array( 'id' => $row, 'fields' => array( $columns[0] => $cells ) ) );
}

$sync_link   = 'https://v5.airtableusercontent.com/invented/sync-new';
$sync_fresh  = 'https://v5.airtableusercontent.com/invented/sync-fresh';
$sync_page   = wpcpm_test_sync_page( 'recREPORTS0000001', array( 'attSYNCNEW0000001' => $sync_link, 'attREPORT00000001' => $sync_fresh ) );
$sync_b_page = wpcpm_test_sync_page( 'recREPORTSB000001', array( 'attSYNCNEWB000001' => $sync_link ) );

// The sync, read before the erasure and saved after it, lists nothing of the erased row; another person's row, in the
// same page, is listed as ever. With nothing erased the same page is listed.
$w            = wpcpm_test_eraser_world();
$control      = WPCPM_People_Files::list_page( array_merge( $sync_page, $sync_b_page ) );
$control_keys = array_keys( wpcpm_test_registry() );

$w = wpcpm_test_eraser_world();
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$rows_after = WPCPM_People_Privacy::erased_rows( array( 'recREPORTS0000001', 'recREPORTSB000001', 'enrNOTARECORD0001' ) );
$saved      = WPCPM_People_Files::list_page( array_merge( $sync_page, $sync_b_page ) );
$saved_keys = array_keys( wpcpm_test_registry() );

ck(
	'a page the sync read before the erasure and saves after it lists nothing of the erased row and takes nothing of it for a fresher link; another row of the page is listed; with nothing erased the page lists both',
	array( $control, in_array( 'attSYNCNEW0000001', $control_keys, true ), in_array( 'attSYNCNEWB000001', $control_keys, true ), $rows_after, $saved, in_array( 'attSYNCNEW0000001', $saved_keys, true ), in_array( 'attSYNCNEWB000001', $saved_keys, true ), isset( wpcpm_test_registry()['attREPORT00000001'] ) ),
	array( 2, true, true, array( 'recREPORTS0000001' ), 1, false, true, false )
);

// The sync read after the mark was written, the erasure stopped there: the marked record's row takes nothing either.
$w       = wpcpm_test_eraser_world();
$stopped = wpcpm_test_kill_at( 'zdzblo@example.org', 'wp_delete_attachment 98765' );
$marked  = array( wpcpm_test_marks( $p1 ) !== array(), WPCPM_People_Privacy::erased_rows( array( 'recREPORTS0000001' ) ) );
$before  = wpcpm_test_registry();
$listed  = WPCPM_People_Files::list_page( $sync_page );

ck(
	'a record carrying the mark of its erasure, stopped before its first file went: the sync lists nothing of its row and refreshes no link, writes nothing of the list',
	array( $stopped, $marked, $listed, wpcpm_test_registry() === $before ),
	array( true, array( true, array( 'recREPORTS0000001' ) ), 0, true )
);

$finished = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'and the next erasure finishes it: the person\'s entries and the entry no sync added are gone, whatever the list held',
	array( $finished, array_keys( wpcpm_test_registry() ) ),
	array( $clean_answer, array( 'attSTUDENTB000001' ) )
);

// The sync playing as another request while the eraser holds the files lock, at the moment its first file is deleted:
// it waits, gives up and writes nothing; the erasure goes on and ends as without it.
$w                  = wpcpm_test_eraser_world();
$sync_during        = array();
$sync_reflection    = new ReflectionProperty( 'WPCPM_People_Files', 'depth' );
if ( PHP_VERSION_ID < 80100 ) {
	$sync_reflection->setAccessible( true );
}
$GLOBALS['sweep']   = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_delete_attachment 98765',
	'log'   => array(),
	'call'  => static function () use ( &$sync_during, $sync_page, $sync_reflection ) {
		$depth = $sync_reflection->getValue();
		$sync_reflection->setValue( null, 0 );
		$start         = microtime( true );
		$sync_during[] = WPCPM_People_Files::list_page( $sync_page );
		$sync_during[] = microtime( true ) - $start >= 1.5;
		$sync_reflection->setValue( null, $depth );
	},
);
$during_answer      = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['sweep']   = null;

ck(
	'a sync meeting the eraser inside the files lock waits, lists nothing and writes nothing; the erasure ends clean, with no entry of the erased row and none the sync would have added',
	array( $sync_during, $during_answer, array_keys( wpcpm_test_registry() ), WPCPM_Lock::until( WPCPM_People_Files::LOCK ) ),
	array( array( false, true ), $clean_answer, array( 'attSTUDENTB000001' ), 0 )
);

// A request whose object cache holds an older copy of the list: the sync's writer reads the table, so an entry the table
// holds that the copy lacks is still there after its write.
$w = wpcpm_test_eraser_world();
$GLOBALS['opt_cache'][ WPCPM_People_Files::OPT ] = array();
$cached_listed = WPCPM_People_Files::list_page( wpcpm_test_sync_page( 'recREPORTSB000001', array( 'attSYNCNEWB000001' => $sync_link ) ) );

ck(
	'the sync\'s writer reads the list from the table, not from a copy this request holds: the entries already there stay beside the new one',
	array( $cached_listed, isset( wpcpm_test_registry()['attSTUDENTB000001'] ), isset( wpcpm_test_registry()['attSYNCNEWB000001'] ) ),
	array( 1, true, true )
);

echo "\n=== The eraser: a writer meeting a busy files lock ===\n";

// Another request holds the files lock for the whole erasure: nothing of the person's records is erased, the call says
// so and is done, the files and the registry are as they were; once the lock is let go the next call finishes.
$w          = wpcpm_test_eraser_world();
$lock_token = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );
$registry0  = wpcpm_test_registry();
$busy_start = microtime( true );
$busy_ans   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$busy_secs  = microtime( true ) - $busy_start;
$busy_state = array( wpcpm_test_is_erased( WPCPM_Enrollments::get( $p1 ) ), null !== get_post( 98765 ), isset( $GLOBALS['private_files']['people/2026/0a1b2c3d.bin'] ), wpcpm_test_registry() === $registry0 );
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $lock_token );
$free_ans   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$free_state = array( wpcpm_test_is_erased( WPCPM_Enrollments::get( $p1 ) ), null === get_post( 98765 ), isset( $GLOBALS['private_files']['people/2026/0a1b2c3d.bin'] ) );

ck(
	'the files lock held by another request through the whole erasure: no record is erased, no file deleted, no entry forgotten, and the call says a record was being changed',
	array( $busy_ans['items_retained'], $busy_ans['messages'], $busy_ans['done'], $busy_state, $busy_secs > 1.5 ),
	array( true, array( $changing_sentence ), true, array( false, true, true, true ), true )
);
ck(
	'and once the lock is let go the next call finishes it: erased whole, the file gone, the answer clean',
	array( $free_ans, $free_state ),
	array( $clean_answer, array( true, true, false ) )
);

// The same for the requester's own erased record with an entry the registry still names (the registry task).
$w = wpcpm_test_eraser_world();
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array();
wpcpm_test_user( 921, 'busy.own@example.org', 'Busy Own' );
enroll( 'enrSITE00BUSYOWN1', 921, 'busy.own@example.org', 'Busy Own', array( 'username' => 'busy-own', 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'busy.own@example.org' );
$GLOBALS['private_files']['people/2026/busy-own.bin'] = 'BUSY-OWN-BYTES';
$GLOBALS['opts'][ WPCPM_People_Files::OPT ]['attBUSYOWN0000001'] = array( 'row' => 'enrSITE00BUSYOWN1', 'column' => 'Final report', 'stored' => array( 'path' => 'people/2026/busy-own.bin', 'name' => 'busy.bin' ) );
$lock_token = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );
$busy_reg   = WPCPM_People_Privacy::erase( 'busy.own@example.org' );
$busy_after = array( isset( $GLOBALS['private_files']['people/2026/busy-own.bin'] ), isset( wpcpm_test_registry()['attBUSYOWN0000001'] ) );
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $lock_token );
$free_reg   = WPCPM_People_Privacy::erase( 'busy.own@example.org' );

ck(
	'an erased record of the requester\'s own with an entry, the files lock held by another request: the file and the entry stay and a record being changed is said; the next call, the lock free, deletes both',
	array( $busy_reg['items_retained'], $busy_reg['messages'], $busy_after, $free_reg, isset( $GLOBALS['private_files']['people/2026/busy-own.bin'] ), isset( wpcpm_test_registry()['attBUSYOWN0000001'] ) ),
	array( true, array( $changing_sentence ), array( true, true ), $clean_answer, false, false )
);

// The lock an erasure takes is let go on every way out, and no other lock is taken while it is held: the people's and
// the mentors' locks the erasure takes first stay outside it.
$w = wpcpm_test_eraser_world();
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

$free_until = WPCPM_Lock::until( WPCPM_People_Files::LOCK );
$free_token = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 5 );

ck(
	'after an erasure the files lock is free: no row is left, and a new request takes it',
	array( $free_until, '' !== $free_token ),
	array( 0, true )
);
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $free_token );

echo "\n=== The eraser: the mark comes before any file ===\n";

$w = wpcpm_test_eraser_world();
$GLOBALS['calls'] = array();
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$order = array();

foreach ( $GLOBALS['calls'] as $at => $call ) {
	if ( 'update_post_meta' === $call[0] && (int) $p1 === (int) $call[1][0] && $mark_key === $call[1][1] && ! isset( $order['mark'] ) ) {
		$order['mark'] = $at;
	}

	if ( in_array( $call[0], array( 'wp_delete_attachment', 'forget' ), true ) && ! isset( $order['file'] ) ) {
		$order['file'] = $at;
	}

	if ( 'update_option' === $call[0] && WPCPM_People_Files::OPT === $call[1][0] && ! isset( $order['entry'] ) ) {
		$order['entry'] = $at;
	}
}

ck(
	'the enrollment is marked before its first file is deleted and before the list of files is first written',
	array( isset( $order['mark'], $order['file'], $order['entry'] ), $order['mark'] < $order['file'], $order['mark'] < $order['entry'] ),
	array( true, true, true )
);

// The registry pass of a record, from the read of the list through the files' deletion and the entries' forgetting, is one
// take of the files lock and one let go: nothing of it is written outside the lock, and no pass nests in another.
$w                           = wpcpm_test_eraser_world();
$GLOBALS['wpdb']->statements = array();
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$lock_statements = array_values(
	array_map(
		static function ( $sql ) {
			return 0 === strpos( $sql, 'INSERT' ) ? 'take' : ( 0 === strpos( $sql, 'DELETE' ) ? 'release' : 'other' );
		},
		array_filter(
			$GLOBALS['wpdb']->statements,
			static function ( $sql ) {
				return false !== strpos( $sql, WPCPM_People_Files::LOCK ) && 0 !== strpos( $sql, 'UPDATE' );
			}
		)
	)
);

ck(
	'the erasure takes the files lock once for each registry pass and lets it go before the next: each take is followed by its release, and a pass forgets its entries inside, taking no second lock',
	array( $lock_statements, count( $lock_statements ) > 0 && array_values( array_unique( array_slice( $lock_statements, 0, 1 ) ) ) === array( 'take' ) ),
	array( array( 'take', 'release', 'take', 'release', 'take', 'release' ), true )
);

echo "\n=== The eraser: media by author ===\n";

foreach ( array( 'a sponsor\'s member' => false, 'a sponsor\'s member who is also a mentor' => true ) as $who => $as_mentor ) {
	$w = wpcpm_test_eraser_world();
	wpcpm_test_user( 53, 'member@example.org', 'Sponsor Member' );
	// The logo card and the sponsor's post store their pictures as the Media Library does, the member their author.
	wpcpm_test_attachment( 98795, 53, '2026/12/company-logo-color.png', 'inherit' );
	wpcpm_test_attachment( 98796, 53, '2026/12/company-post-image.png', 'inherit' );
	$GLOBALS['opts']['wpcpm_sponsor_logo_recSPONSOR000001'] = array(
		'source'      => 'site',
		'airtable_id' => '',
		'colour'      => 98795,
		'white'       => 0,
	);

	if ( $as_mentor ) {
		mentor( 'mntSITE00000LG001', 53, 'member@example.org', 'Sponsor Member' );
	}

	$GLOBALS['calls']   = array();
	$GLOBALS['queries'] = array();
	$sponsor            = WPCPM_People_Privacy::erase( 'member@example.org' );

	ck(
		$who . ': the company\'s logo and its post\'s picture stay, the logo\'s row still names it, and no attachment is looked up by author',
		array( null !== get_post( 98795 ), null !== get_post( 98796 ), $GLOBALS['opts']['wpcpm_sponsor_logo_recSPONSOR000001']['colour'], wpcpm_test_file_deletes(), count( array_filter( $GLOBALS['queries'], static function ( $query ) { return isset( $query['post_type'] ) && 'attachment' === $query['post_type']; } ) ) ),
		array( true, true, 98795, array(), 0 )
	);
}

$w = wpcpm_test_eraser_world();
wpcpm_test_attachment( 98769, 51, '2026/12/zdzblo-in-the-media-library.png', 'inherit' );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a student\'s picture in the Media Library stays, while the private one their form stored and nothing names goes', array( null !== get_post( 98769 ), get_post( 98766 ) ), array( true, null ) );

echo "\n=== The eraser: a registration from another address ===\n";

$w           = wpcpm_test_eraser_world();
$other_lock  = WPCPM_Student_Registration::lock_name( 'zdzblo.uni@example.org' );
$other_token = WPCPM_Lock::take( $other_lock, WPCPM_Student_Registration::LOCK_TTL );
$other_held  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the lock of its own address held: it is retained with the sentence, and the enrollment its outcome names waits; the one tried from a third address goes', array( $other_held, null !== get_post( $w['reg_other'] ), WPCPM_Enrollments::get( $p1 )['name'], get_post( $w['reg_tried'] ) ), array( $retained_answer, true, 'Źdźbło Łąkowe', null ) );

WPCPM_Lock::release( $other_lock, $other_token );
$GLOBALS['wpdb']->statements = array();
$other_free                  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'once it is let go, the next call deletes it under that lock, built from the hash it stores, lets the lock go and erases the enrollment',
	array( $other_free, get_post( $w['reg_other'] ), count( preg_grep( '/^INSERT IGNORE INTO wp_options \(option_name, option_value, autoload\) VALUES \(\'' . preg_quote( $other_lock, '/' ) . '\'/', $GLOBALS['wpdb']->statements ) ), array_key_exists( $other_lock, $GLOBALS['opts'] ), WPCPM_Enrollments::get( $p1 )['name'] ),
	array( $clean_answer, null, 1, false, 'Erased' )
);

// Another request changes the registration between the eraser's find and its lock: its address to another person's,
// while it still names the person's enrollment, so the lock taken is no longer its address's (this request still
// holds the copy of its meta it read before the lock); then its address and its outcome both to another person's.
$w = wpcpm_test_eraser_world();
$GLOBALS['before_sreg_lock'] = array(
	$other_lock,
	static function () use ( $w ) {
		$was = get_post_meta( $w['reg_other'], WPCPM_Student_Registration::META_EMAIL, false );

		update_post_meta( $w['reg_other'], WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'someone.else@example.org' ) );
		$GLOBALS['meta_copy'][ $w['reg_other'] ][ WPCPM_Student_Registration::META_EMAIL ] = $was;
	},
);
$moved_first  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$moved_was    = array( null !== get_post( $w['reg_other'] ), WPCPM_Enrollments::get( $p1 )['name'] );
$moved_second = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck(
	'a registration whose address another request changes between the find and the lock is read again under it and left whole: retained with the sentence, the enrollment it names waits; the next call deletes it under its new address\'s lock',
	array( $moved_first, $moved_was, $moved_second, get_post( $w['reg_other'] ), WPCPM_Enrollments::get( $p1 )['name'] ),
	array( $retained_answer, array( true, 'Źdźbło Łąkowe' ), $clean_answer, null, 'Erased' )
);

$w = wpcpm_test_eraser_world();
$GLOBALS['before_sreg_lock'] = array(
	$other_lock,
	static function () use ( $w, $e10 ) {
		update_post_meta( $w['reg_other'], WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'student.b.home@example.org' ) );
		WPCPM_Student_Registration::set_state( $w['reg_other'], 'written', array( 'enrollment' => $e10 ) );
	},
);
$gone_to_b = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'and one whose address and outcome become another person\'s meanwhile is that person\'s: left whole, nothing said of it', array( $gone_to_b, null !== get_post( $w['reg_other'] ), WPCPM_Enrollments::get( $p1 )['name'] ), array( $clean_answer, true, 'Erased' ) );

$w    = wpcpm_test_eraser_world();
$late = 0;
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Student_Registration::lock_name( 'zdzblo@example.org' ),
	static function () use ( &$late ) {
		$late = WPCPM_Student_Registration::store( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org', 'study' => 'LATE-MARKER' ), 'waiting', array(), array() );
	},
);
$late_answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a registration sent from the address while the eraser waits for its lock goes too: they are read again under the lock', array( $late_answer, $late > 0, get_post( $late ), wpcpm_test_where( 'LATE-MARKER' ) ), array( $clean_answer, true, null, array() ) );

echo "\n=== The eraser: a mentor's name in older rows, by the rows' data ===\n";

// Each erased mentor's name in the words of older rows of another person's enrollment, in six shapes: inside a longer
// name, before a hyphen, in another letter case, an older name of the record, in a script with no spaces, and a name
// that is a word of the sentence. The rows to say again are found by the record's key in their data alone.
$shapes = array(
	'Maria Pop' => array(
		array( 'Mentor changed from Maria Pop Ionescu to Maria Pop.', 'from', 'Maria Pop Ionescu' ),
		array( 'Mentor changed from Maria Pop to Ana Maria Pop.', 'to', 'Ana Maria Pop' ),
		array( 'Mentor changed from Maria Pop to Maria Pop-Lungu.', 'to', 'Maria Pop-Lungu' ),
		array( 'Mentor changed from maria pop to Mentor B.', 'b', '' ),
		array( 'Mentor changed from Maria Popescu to Mentor B.', 'b', '' ),
	),
	'山田花子'   => array(
		array( 'メンターが山田花子から田中太郎に変わりました。', 'b', '' ),
		array( 'Mentor changed from 山田花子 to Mentor B.', 'b', '' ),
	),
	'Mentor'    => array(
		array( 'Mentor changed from Mentor to Mentor B.', 'b', '' ),
	),
);
$case_no = 0;

foreach ( $shapes as $name => $rows ) {
	$w = wpcpm_test_eraser_world();
	++$case_no;
	$erased_key = sprintf( 'mntSITE00000ZZ%03d', $case_no );
	$address    = 'shape' . $case_no . '@example.org';
	mentor( $erased_key, 0, $address, $name );
	$ids      = array();
	$expected = array();
	$others   = array();

	foreach ( $rows as $i => $row ) {
		$other = $mentor_b;

		if ( '' !== $row[2] ) {
			$other            = sprintf( 'mntSITE00000OT%d%02d', $case_no, $i );
			$others[ $other ] = $row[2];
			mentor( $other, 0, 'other' . $case_no . $i . '@example.org', $row[2] );
		}

		$pair       = 'from' === $row[1] ? array( 'from' => $other, 'to' => $erased_key ) : array( 'from' => $erased_key, 'to' => $other );
		$ids[]      = history_row( $e10, 'enrollment_changed', $row[0], array( 'mentor' => $pair ), 9 );
		$expected[] = 'Mentor changed from ' . $pair['from'] . ' to ' . $pair['to'] . '.';
	}

	if ( 1 === $case_no ) {
		// The other two of the store's mentor sentences, and a field beside the mentor; and a row whose words name
		// the mentor while its data names others.
		$ids[]      = history_row( $e10, 'enrollment_changed', 'Maria Pop was assigned. Start date changed.', array( 'mentor' => array( 'from' => '', 'to' => $erased_key ), 'start' => array( 'from' => '2026-10-01', 'to' => '2026-10-05' ) ), 9 );
		$expected[] = $erased_key . ' was assigned. Start date changed.';
		$ids[]      = history_row( $e10, 'enrollment_changed', 'Maria Pop was unassigned.', array( 'mentor' => array( 'from' => $erased_key, 'to' => '' ) ), 9 );
		$expected[] = $erased_key . ' was unassigned.';
		$ids[]      = history_row( $e10, 'enrollment_changed', 'Mentor changed from Maria Pop to Mentor B.', array( 'mentor' => array( 'from' => $mentor_c, 'to' => $mentor_b ) ), 9 );
		$expected[] = 'Mentor changed from Maria Pop to Mentor B.';
		// A row whose data names the key in another letter case, which the database finds too: no record's key.
		$ids[]      = history_row( $e10, 'enrollment_changed', 'Mentor changed from Someone Else to Mentor B.', array( 'mentor' => array( 'from' => strtolower( $erased_key ), 'to' => $mentor_b ) ), 9 );
		$expected[] = 'Mentor changed from Someone Else to Mentor B.';
	}

	$GLOBALS['queries'] = array();
	$shape_answer       = WPCPM_People_Privacy::erase( $address );
	$by_kind            = array_values(
		array_filter(
			$GLOBALS['queries'],
			static function ( $query ) {
				return isset( $query['meta_query'] ) && in_array( WPCPM_Institution_Audit::META_KIND, array_column( array_filter( $query['meta_query'], 'is_array' ), 'key' ), true );
			}
		)
	);

	ck( '"' . $name . '" erased: the log is asked once, for its rows of the kind whose data holds the key', array_column( $by_kind, 'meta_query' ), array( array( array( 'key' => WPCPM_Institution_Audit::META_KIND, 'value' => WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED ), array( 'key' => WPCPM_Institution_Audit::META_DATA, 'value' => '"' . $erased_key . '"', 'compare' => 'LIKE' ) ) ) );
	$now          = array_map( static function ( $id ) { return get_post( $id )->post_content; }, $ids );
	$other_names  = array();

	foreach ( array_keys( $others ) as $other ) {
		$other_names[] = WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( $other ) )['name'];
	}

	ck( '"' . $name . '" erased: each row whose data names the record says it again as the store writes it, by keys only; the row whose data names other keys is left', array( $shape_answer, $now ), array( $clean_answer, $expected ) );
	ck( '"' . $name . '" erased: the other mentors\' names stay on their records, and each row is drawn with "Erased" and their names', array( $other_names, WPCPM_Enrollments::history_sentence( array_values( array_filter( WPCPM_Institution_Audit::entries_for_enrollment( $e10, 0 ), static function ( $row ) use ( $ids ) { return $row['id'] === $ids[0]; } ) )[0] ) ), array( array_values( $others ), 1 === $case_no ? 'Mentor changed from Maria Pop Ionescu to Erased.' : 'Mentor changed from Erased to Mentor B.' ) );
}

echo "\n=== The eraser: the store's sentences, letter for letter ===\n";

/**
 * The translatable words of some methods of a class file, in order, each with the translator comment before it: the
 * msgid as written, and the comment or ''.
 */
function wpcpm_test_msgids( $file, array $methods ) {
	$tokens = token_get_all( (string) file_get_contents( $file ) );
	$found  = array();
	$inside = '';
	$depth  = 0;
	$opened = false;
	$note   = '';

	foreach ( $tokens as $i => $token ) {
		if ( '' === $inside ) {
			if ( is_array( $token ) && T_FUNCTION === $token[0] ) {
				for ( $j = $i + 1; isset( $tokens[ $j ] ) && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0]; $j++ ) {
					continue;
				}

				if ( isset( $tokens[ $j ] ) && is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][1], $methods, true ) ) {
					$inside = $tokens[ $j ][1];
					$depth  = 0;
					$opened = false;
				}
			}

			continue;
		}

		if ( '{' === $token || ( is_array( $token ) && in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
			++$depth;
			$opened = true;
		} elseif ( '}' === $token ) {
			--$depth;

			if ( $opened && 0 === $depth ) {
				$inside = '';
			}
		} elseif ( is_array( $token ) && T_COMMENT === $token[0] && 0 === strpos( $token[1], '/* translators:' ) ) {
			$note = $token[1];
		} elseif ( is_array( $token ) && T_STRING === $token[0] && '__' === $token[1] ) {
			for ( $j = $i + 1; isset( $tokens[ $j ] ) && ( '(' === $tokens[ $j ] || ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) ); $j++ ) {
				continue;
			}

			$found[] = array( $tokens[ $j ][1], $note );
			$note    = '';
		}
	}

	return $found;
}

$store_words  = wpcpm_test_msgids( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php', array( 'history_message', 'field_words' ) );
$eraser_words = wpcpm_test_msgids( $class_file, array( 'history_words', 'history_field_words' ) );

ck( 'the eraser\'s copy of the store\'s history sentences and field words holds the same msgids, letter for letter, in the same order, each with the same translator comment', $eraser_words, $store_words );
ck( 'the fixture: they are the three mentor sentences, "%s changed." and the twenty-one field words', count( $store_words ), 25 );

$store_message  = new ReflectionMethod( 'WPCPM_Enrollments', 'history_message' );
$eraser_message = method_exists( 'WPCPM_People_Privacy', 'history_words' ) ? new ReflectionMethod( 'WPCPM_People_Privacy', 'history_words' ) : null;

// Before PHP 8.1 a private method is invoked only once it is made accessible.
if ( PHP_VERSION_ID < 80100 ) {
	$store_message->setAccessible( true );

	if ( null !== $eraser_message ) {
		$eraser_message->setAccessible( true );
	}
}

$message_shapes = array(
	array( 'mentor' => array( 'from' => 'mntSITE0000000001', 'to' => 'mntSITE0000000002' ) ),
	array( 'mentor' => array( 'from' => '', 'to' => 'mntSITE0000000001' ), 'start' => array( 'from' => '2026-10-01', 'to' => '2026-10-05' ) ),
	array( 'mentor' => array( 'from' => 'mntSITE0000000001', 'to' => '' ), 'hours' => array( 'from' => '1', 'to' => '2' ), 'unknown_field' => true ),
	array( 'mentor' => array( 'from' => array( 'a list' ), 'to' => 7 ) ),
	array( 'track' => array( 'from' => 'a', 'to' => 'b' ) ),
	array(),
);
$same = array();

foreach ( $message_shapes as $shape ) {
	$same[] = null !== $eraser_message && $eraser_message->invoke( null, $shape ) === $store_message->invoke( null, $shape, false );
}

ck( 'and for six shapes of a row\'s data it writes what the store writes, by keys', $same, array_fill( 0, count( $message_shapes ), true ) );

echo "\n=== The eraser: pages left while a record is being changed ===\n";

$w = wpcpm_test_eraser_world();

for ( $i = 1; $i <= 55; $i++ ) {
	enroll( sprintf( 'enrSITE0000MANY%02d', $i ), 0, 'many@example.org', 'Student Z' );
}

$many_lock  = WPCPM_Enrollments::lock_name( 0, 'many@example.org' );
$many_token = WPCPM_Lock::take( $many_lock, 30 );
$many_held  = WPCPM_People_Privacy::erase( 'many@example.org', 1 );
WPCPM_Lock::release( $many_lock, $many_token );

ck( 'fifty-five enrollments whose lock is held: the call that left fifty of them is done all the same, so the Administrator reads why at once', $many_held, array( 'items_removed' => false, 'items_retained' => true, 'messages' => array( $changing_sentence ), 'done' => true ) );

echo "\n=== The eraser: a file another person names by its ID as text ===\n";

$w = wpcpm_test_eraser_world();
wpcpm_test_attachment( 98782, 0, '2026/12/shared-as-text.png' );
$text_files                             = WPCPM_Enrollments::get( $p1 )['files'];
$text_files['Screenshot of the site'][] = array( 'airtable' => 'attSHAREDTEXT0001', 'attachment' => 98782, 'name' => 'shared-as-text.png' );
made( WPCPM_Enrollments::patch( $p1, array( 'files' => $text_files ), 9, 'manager' ), 'the file the person shares' );
made( WPCPM_Enrollments::patch( $p10, array( 'files' => array( 'Screenshot of the site' => array( array( 'airtable' => 'attSHAREDTEXT0001', 'attachment' => '98782', 'name' => 'shared-as-text.png' ) ) ) ), 9, 'manager' ), 'the file another person names as text' );
$GLOBALS['calls'] = array();
$text_shared      = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the fixture: the other enrollment keeps the attachment\'s ID as text', WPCPM_Enrollments::get( $p10 )['files']['Screenshot of the site'][0]['attachment'], '98782' );
ck( 'a file another enrollment names by its ID kept as text is found too: retained with its sentence, and not deleted', array( $text_shared, in_array( '98782 for good', wpcpm_test_file_deletes(), true ), null !== get_post( 98782 ) ), array( array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( $shared_sentence ), 'done' => true ), false, true ) );

echo "\n=== The eraser: stopped before each write, and each write refused ===\n";

/** What of the person is left beside what the search allows, and which of the other people's markers are gone. */
function wpcpm_test_left_of_person( array $w ) {
	$allowed = array( 'post ' . $w['other_row'] . ' post_content', 'post meta ' . $GLOBALS['p1'] . ' _wpcpm_enr_tutor' );
	$left    = array();

	foreach ( $GLOBALS['person_markers'] as $marker ) {
		$places = array_values( array_diff( wpcpm_test_where( $marker ), $allowed ) );

		if ( array() !== $places ) {
			$left[ $marker ] = $places;
		}
	}

	foreach ( $GLOBALS['others_markers'] as $marker ) {
		if ( array() === wpcpm_test_where( $marker ) ) {
			$left[ 'gone: ' . $marker ] = true;
		}
	}

	return $left;
}

/** The erasure called again until a call is done with nothing retained, at most eight times: whether one was. */
function wpcpm_test_until_done() {
	for ( $i = 0; $i < 8; $i++ ) {
		$again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

		if ( $again['done'] && ! $again['items_retained'] ) {
			return true;
		}
	}

	return false;
}

/**
 * What the stores hold after an erasure, each post, meta key, option, account key and file by its name: the history
 * rows the erasure wrote are left out, since the log's own writer, stopped or refused inside a row, can leave one
 * missing or partial, and a row is no personal data.
 *
 * @param int[] $before The IDs of the posts before the erasure.
 * @return array
 */
function wpcpm_test_end_state( array $before ) {
	$state = array();
	$new   = static function ( $id ) use ( $before ) {
		return ! in_array( $id, $before, true ) && isset( $GLOBALS['posts'][ $id ] ) && WPCPM_Institution_Audit::POST_TYPE === $GLOBALS['posts'][ $id ]->post_type;
	};

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( ! $new( $id ) ) {
			$state[ 'post ' . $id ] = serialize( $post );
		}
	}

	foreach ( $GLOBALS['pmeta'] as $id => $metas ) {
		foreach ( $new( $id ) ? array() : $metas as $key => $rows ) {
			$state[ 'post meta ' . $id . ' ' . $key ] = serialize( $rows );
		}
	}

	foreach ( $GLOBALS['opts'] as $name => $value ) {
		$state[ 'option ' . $name ] = serialize( $value );
	}

	foreach ( $GLOBALS['umeta'] as $uid => $metas ) {
		foreach ( $metas as $key => $rows ) {
			$state[ 'user meta ' . $uid . ' ' . $key ] = serialize( $rows );
		}
	}

	foreach ( $GLOBALS['private_files'] as $path => $bytes ) {
		$state[ 'private file ' . $path ] = $bytes;
	}

	return $state;
}

/**
 * Where two ends differ: the names of what one holds and the other does not, or holds otherwise. Each build of the world
 * writes the times its registrations were queued and settled anew, so what differs between two builds before any
 * erasure is taken from what differs after it.
 */
function wpcpm_test_end_differs( array $clean, array $now ) {
	$differ = array();

	foreach ( $clean + $now as $name => $value ) {
		if ( ! array_key_exists( $name, $clean ) || ! array_key_exists( $name, $now ) || $clean[ $name ] !== $now[ $name ] ) {
			$differ[] = $name;
		}
	}

	return $differ;
}

$w                = wpcpm_test_eraser_world();
$sweep_before     = array_keys( $GLOBALS['posts'] );
$clean_start      = wpcpm_test_end_state( $sweep_before );
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'count',
	'at'    => -1,
	'log'   => array(),
);
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$points           = $GLOBALS['sweep']['log'];
$GLOBALS['sweep'] = null;
$clean_end        = wpcpm_test_end_state( $sweep_before );
$kill_left        = array();
$kill_apart       = array();

foreach ( $points as $n => $point ) {
	$w                = wpcpm_test_eraser_world();
	$noise            = wpcpm_test_end_differs( $clean_start, wpcpm_test_end_state( $sweep_before ) );
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'kill',
		'at'    => $n + 1,
		'log'   => array(),
	);

	try {
		WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	} catch ( WPCPM_Test_Kill $kill ) {
		unset( $kill );
	}

	$GLOBALS['sweep'] = null;
	$finished         = wpcpm_test_until_done();
	$left             = wpcpm_test_left_of_person( $w );
	$apart            = array_values( array_diff( wpcpm_test_end_differs( $clean_end, wpcpm_test_end_state( $sweep_before ) ), $noise ) );

	if ( ! $finished || array() !== $left ) {
		$kill_left[ ( $n + 1 ) . ' ' . $point ] = $finished ? $left : 'never done';
	}

	if ( array() !== $apart ) {
		$kill_apart[ ( $n + 1 ) . ' ' . $point ] = $apart;
	}
}

printf( "  kill sweep: %d points, with personal data left %d, ending apart from one clean erasure %d\n", count( $points ), count( $kill_left ), count( $kill_apart ) );
ck( 'stopped before each of the erasure\'s writes, then run again until a call is done with nothing retained: no point ends with anything of the person left, or anything of anybody else gone', $kill_left, array() );
ck( 'and every point ends as one clean erasure ends, the history rows it wrote aside: no mark left, nothing else written or kept otherwise', $kill_apart, array() );

$refuse_left  = array();
$refuse_apart = array();

foreach ( $points as $n => $point ) {
	$w                = wpcpm_test_eraser_world();
	$noise            = wpcpm_test_end_differs( $clean_start, wpcpm_test_end_state( $sweep_before ) );
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'refuse',
		'at'    => $n + 1,
		'log'   => array(),
	);
	$first            = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$GLOBALS['sweep'] = null;
	$early            = $first['done'] && ! $first['items_retained'] ? wpcpm_test_left_of_person( $w ) : array();
	$finished         = wpcpm_test_until_done();
	$left             = wpcpm_test_left_of_person( $w );
	$apart            = array_values( array_diff( wpcpm_test_end_differs( $clean_end, wpcpm_test_end_state( $sweep_before ) ), $noise ) );

	if ( array() !== $early || ! $finished || array() !== $left ) {
		$refuse_left[ ( $n + 1 ) . ' ' . $point ] = array( $early, $finished ? $left : 'never done' );
	}

	if ( array() !== $apart ) {
		$refuse_apart[ ( $n + 1 ) . ' ' . $point ] = $apart;
	}
}

printf( "  refusal sweep: %d points, with personal data left %d, ending apart from one clean erasure %d\n", count( $points ), count( $refuse_left ), count( $refuse_apart ) );
ck( 'each of the erasure\'s writes refused once: no call that answers done with nothing retained leaves anything of the person, and the calls after it finish', $refuse_left, array() );
ck( 'and every point ends as one clean erasure ends, the history rows it wrote aside', $refuse_apart, array() );
ck( 'the fixture: the eraser\'s mark is written and deleted among the points, on each record its store erases', count( preg_grep( '/^(update|delete)_post_meta \d+ _wpcpm_erasing$/', $points ) ), 2 * count( preg_grep( '/^update_post_meta \d+ _wpcpm_(enr|mrec)_name$/', $points ) ) );
ck( 'the fixture: the sweeps stop and refuse at every write of one erasure, the stores\' and the eraser\'s alike', count( $points ) > 60, true );

echo "\n=== The eraser: a record being erased is its erasure's alone ===\n";

/**
 * Account 81's record at another address of theirs, an enrollment or a mentor record, its erasure (the address
 * handed@example.org's) stopped inside its store's erase: its first field blanked, its second not, its mark on it.
 * Whether the erasure was stopped, and the record's post ID.
 */
function wpcpm_test_frozen_world( $mentor ) {
	$id = wpcpm_test_handed_world( $mentor, 'handed.alias@example.org' );

	if ( ! $mentor ) {
		update_post_meta( $id, WPCPM_Enrollments::FIELDS['access'], 'Example access needs' );
		update_post_meta( $id, WPCPM_Enrollments::FIELDS['feedback'], array( 'f1' => array( 'comment' => 'HANDED-FEEDBACK' ) ) );
	}

	$stopped = wpcpm_test_kill_at( 'handed@example.org', 'update_post_meta ' . $id . ' ' . ( $mentor ? WPCPM_Mentor_Records::FIELDS['sponsorship'] : WPCPM_Enrollments::FIELDS['answers'] ) );

	return array( $stopped, $id );
}

/** What a writer answered: its error's code and words, or its answer. */
function wpcpm_test_said( $answer ) {
	return is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
}

/** The writes a call made to one post: its meta, and any history row or post written. */
function wpcpm_test_writes_to( $id, array $calls ) {
	$writes = array();

	foreach ( $calls as $call ) {
		if ( in_array( $call[0], array( 'update_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) && (int) $call[1][0] === (int) $id ) {
			$writes[] = $call[0] . ' ' . $call[1][1];
		} elseif ( in_array( $call[0], array( 'wp_insert_post', 'wp_update_post' ), true ) ) {
			$writes[] = $call[0];
		}
	}

	return $writes;
}

$frozen_markers = array_merge( $handed_markers, array( 'handed.alias@example.org', 'Example access needs', 'HANDED-FEEDBACK', 'Handed Tutor', 'handed.tutor@example.org' ) );
$frozen_said    = array( 'wpcpm_enr_erasing', $erasing_sentence );
$frozen_msaid   = array( 'wpcpm_mrec_erased', $erasing_sentence );

// Every writer of a record's fields but the store's erase refuses a record being erased, under the lock it writes
// under and before its first write: the record reads as it did and nothing is written of it, its history included. The
// record's account is given to another before the writers come, as when its holder changes. The next erasure of the
// address finishes it whole: nothing of the person stays, and no mark.
$frozen_writers = array(
	'an enrollment' => array(
		'patch() of its answers'           => static function ( $id ) {
			return WPCPM_Enrollments::patch( $id, array( 'answers' => array( 'Main Contribution Team' => 'NEXT-HOLDER-ANSWER' ) ), 9, 'manager' );
		},
		'patch() of its address'           => static function ( $id ) {
			return WPCPM_Enrollments::patch( $id, array( 'email' => 'next.holder@example.org' ), 9, 'manager' );
		},
		'patch_entries() of its graduation' => static function ( $id ) {
			return WPCPM_Enrollments::patch_entries( $id, 'graduation', array( 'date' => '2026-07-01' ), array(), 9, 'manager' );
		},
		'patch_entries() of its feedback'  => static function ( $id ) {
			return WPCPM_Enrollments::patch_entries( $id, 'feedback', array( 'f2' => array( 'comment' => 'NEXT-HOLDER-FEEDBACK' ) ), array(), 9, 'manager' );
		},
		'fill() of its help desk link'     => static function ( $id ) {
			return WPCPM_Enrollments::fill( array( 'key' => 'enrSITE00000HAND1', 'help_desk' => 'https://example.org/help/next-holder' ), 'hash-next-holder', $id );
		},
		'clear_access()'                   => static function ( $id ) {
			return WPCPM_Enrollments::clear_access( $id, 9 );
		},
		'a move to Dropped out'            => static function () {
			return WPCPM_Enrollment_States::move( 'enrSITE00000HAND1', 'dropped_out', array( 'actor' => 9, 'ground' => 'manager', 'reason' => 'NEXT-HOLDER-REASON' ) );
		},
	),
	'a mentor record' => array(
		'patch() of its help desk link'    => static function ( $id ) {
			return WPCPM_Mentor_Records::patch( $id, array( 'help_desk' => 'https://example.org/help/next-holder' ), 9, 'manager' );
		},
		'patch() of its address'           => static function ( $id ) {
			return WPCPM_Mentor_Records::patch( $id, array( 'email' => 'next.holder@example.org' ), 9, 'manager' );
		},
		'fill() of its help desk link'     => static function ( $id ) {
			return WPCPM_Mentor_Records::fill( array( 'key' => 'mntSITE00000HAND1', 'help_desk' => 'https://example.org/help/next-holder' ), 'hash-next-holder', $id );
		},
		'set_state()'                      => static function () {
			return WPCPM_Mentor_Records::set_state( 'mntSITE00000HAND1', 'inactive', array( 'actor' => 9, 'ground' => 'manager' ) );
		},
		'blank_address()'                  => static function ( $id ) {
			return WPCPM_Mentor_Records::blank_address( $id, 'handed.alias@example.org', 9, 'manager' );
		},
	),
);
$frozen_got     = array();
$frozen_wanted  = array();

foreach ( $frozen_writers as $kind => $writers ) {
	$is_mentor = 'a mentor record' === $kind;
	$store     = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';

	foreach ( $writers as $what => $write ) {
		list( $stopped, $id ) = wpcpm_test_frozen_world( $is_mentor );

		wpcpm_test_delete_account( 81, 9 );

		$before           = $store::get( $id );
		$GLOBALS['calls'] = array();
		$said             = wpcpm_test_said( $write( $id ) );
		$writes           = wpcpm_test_writes_to( $id, $GLOBALS['calls'] );
		$kept             = $store::get( $id ) === $before;
		$next             = WPCPM_People_Privacy::erase( 'handed@example.org' );

		$frozen_got[ $kind . ', ' . $what ]    = array( $stopped, $before['name'], $said, $writes, $kept, $next, wpcpm_test_is_erased( $store::get( $id ), $is_mentor ), wpcpm_test_held_by( $id, $frozen_markers ), wpcpm_test_marked_posts() );
		$filled                                = $is_mentor ? array( 'post_id' => $id, 'written' => false ) : array( 'post_id' => $id, 'written' => false, 'dropped' => 0 );
		$frozen_wanted[ $kind . ', ' . $what ] = array( true, 'Handed Person', 0 === strpos( $what, 'fill()' ) ? $filled : ( $is_mentor ? $frozen_msaid : $frozen_said ), array(), true, $done_clean, true, array(), array() );
	}
}

ck( 'every writer of a record but its store\'s erase refuses a record being erased before its first write, the record as it was and nothing written; the next erasure of the address finishes it, nothing of the person and no mark left', $frozen_got, $frozen_wanted );

// A record being erased whose account is given another address: another erasure, of that address, leaves the record
// as it is and says the record is being erased, and nothing of the record is written; the erasure that marked it
// finishes it, and the other address's next erasure finds nothing.
$frozen_got    = array();
$frozen_wanted = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	$store                = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	list( $stopped, $id ) = wpcpm_test_frozen_world( $is_mentor );

	$GLOBALS['users'][81]->user_email = 'new.owner@example.org';

	$before           = $store::get( $id );
	$GLOBALS['calls'] = array();
	$other            = WPCPM_People_Privacy::erase( 'new.owner@example.org' );
	$writes           = wpcpm_test_writes_to( $id, $GLOBALS['calls'] );
	$then             = array( $other, $writes, $store::get( $id ) === $before, wpcpm_test_marks( $id ) );
	$own              = WPCPM_People_Privacy::erase( 'handed@example.org' );

	$frozen_got[ $kind ]    = array( $stopped, $then, $own, wpcpm_test_is_erased( $store::get( $id ), $is_mentor ), wpcpm_test_held_by( $id, $frozen_markers ), wpcpm_test_marks( $id ), WPCPM_People_Privacy::erase( 'new.owner@example.org' ) );
	$frozen_wanted[ $kind ] = array(
		true,
		array(
			array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $erasing_sentence ),
				'done'           => true,
			),
			array(),
			true,
			$handed_mark,
		),
		$done_clean,
		true,
		array(),
		array(),
		$held_none,
	);
}

ck( 'another erasure that meets a record being erased leaves it as it is, writes nothing of it and says it is being erased; the erasure that marked it finishes it, and the other address\'s next erasure finds nothing', $frozen_got, $frozen_wanted );

// Two erasures at one record: the second comes in the moment the first, which marked the record and let its lock go,
// hands it to its store. The second leaves the record as it is and says so, and the first one's store erases it under
// that first mark.
$frozen_got    = array();
$frozen_wanted = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	$store  = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	$id     = wpcpm_test_handed_world( $is_mentor, 'handed.alias@example.org' );
	$lock   = $is_mentor ? WPCPM_Mentor_Records::LOCK_PREFIX . 'mntSITE00000HAND1' : WPCPM_Enrollments::lock_name( 81 );
	$second = array();

	$GLOBALS['before_sreg_lock'] = array(
		$lock,
		static function () use ( $lock, $id, $store, &$second ) {
			// The eraser's own take of the lock; its store's take comes next.
			$GLOBALS['before_sreg_lock'] = array(
				$lock,
				static function () use ( $id, $store, &$second ) {
					$GLOBALS['users'][81]->user_email = 'new.owner@example.org';

					$second = array( wpcpm_test_marks( $id ), WPCPM_People_Privacy::erase( 'new.owner@example.org' ), $store::get( $id )['name'], wpcpm_test_marks( $id ) );
				},
			);
		},
	);
	$first                       = WPCPM_People_Privacy::erase( 'handed@example.org' );
	$GLOBALS['before_sreg_lock'] = null;

	$frozen_got[ $kind ]    = array( $second, $first, wpcpm_test_is_erased( $store::get( $id ), $is_mentor ), wpcpm_test_held_by( $id, $frozen_markers ), wpcpm_test_marks( $id ) );
	$frozen_wanted[ $kind ] = array(
		array(
			$handed_mark,
			array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $erasing_sentence ),
				'done'           => true,
			),
			'Handed Person',
			$handed_mark,
		),
		$done_clean,
		true,
		array(),
		array(),
	);
}

ck( 'an erasure that comes in the moment another hands a record it marked to its store leaves the record as it is; the store erases it under the first erasure\'s mark, and that erasure answers done with nothing left', $frozen_got, $frozen_wanted );

// A store's erase late for its record: in the moment the eraser hands the record to its store, another erasure of the
// address finishes it and takes the mark off, and the record then holds another person's values, written past every
// writer. The late store finds no mark of its erasure on the record and erases nothing of it.
$frozen_got    = array();
$frozen_wanted = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	$store  = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
	$id     = wpcpm_test_handed_world( $is_mentor, 'handed.alias@example.org' );
	$lock   = $is_mentor ? WPCPM_Mentor_Records::LOCK_PREFIX . 'mntSITE00000HAND1' : WPCPM_Enrollments::lock_name( 81 );
	$second = array();
	$late   = array();

	$GLOBALS['before_sreg_lock'] = array(
		$lock,
		static function () use ( $lock, $id, $store, &$second, &$late ) {
			$GLOBALS['before_sreg_lock'] = array(
				$lock,
				static function () use ( $id, $store, &$second, &$late ) {
					$second = WPCPM_People_Privacy::erase( 'handed@example.org' );

					update_post_meta( $id, $store::FIELDS['name'], 'Other Example Person' );
					update_post_meta( $id, $store::FIELDS['help_desk'], 'https://example.org/help/other' );

					$late             = $store::get( $id );
					$GLOBALS['calls'] = array();
				},
			);
		},
	);
	$first                       = WPCPM_People_Privacy::erase( 'handed@example.org' );
	$GLOBALS['before_sreg_lock'] = null;

	$frozen_got[ $kind ]    = array( $second, $first['items_retained'], wpcpm_test_writes_to( $id, $GLOBALS['calls'] ), $store::get( $id ) === $late, $late['name'], wpcpm_test_marks( $id ) );
	$frozen_wanted[ $kind ] = array( $done_clean, true, array(), true, 'Other Example Person', array() );
}

ck( 'a store\'s erase that comes after another erasure finished the record and took the mark off finds no mark of its erasure and erases nothing: the values written since stay', $frozen_got, $frozen_wanted );

// Each store erases a record only under the mark the record carries: handed another mark, or a record that carries
// none, it refuses with nothing written.
$frozen_got    = array();
$frozen_wanted = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $kind => $is_mentor ) {
	foreach ( array( 'carrying another erasure\'s mark' => wp_hash( 'another.example@example.org' ), 'carrying no mark' => '' ) as $how => $carried ) {
		$store = $is_mentor ? 'WPCPM_Mentor_Records' : 'WPCPM_Enrollments';
		$id    = wpcpm_test_handed_world( $is_mentor, 'handed.alias@example.org' );

		if ( '' !== $carried ) {
			update_post_meta( $id, '_wpcpm_erasing', $carried );
		}

		$before           = $store::get( $id );
		$GLOBALS['calls'] = array();
		$said             = wpcpm_test_said( $store::erase( $id, 9, wp_hash( 'handed@example.org' ) ) );

		$frozen_got[ $kind . ', ' . $how ]    = array( $said, wpcpm_test_writes_to( $id, $GLOBALS['calls'] ), $store::get( $id ) === $before, wpcpm_test_marks( $id ) );
		$frozen_wanted[ $kind . ', ' . $how ] = array( $is_mentor ? $frozen_msaid : $frozen_said, array(), true, '' === $carried ? array() : array( $carried ) );
	}
}

ck( 'each store\'s erase refuses a record that does not carry the mark it is handed, another erasure\'s or none, and writes nothing of it', $frozen_got, $frozen_wanted );

// A mentor record whose erasure stopped before its sponsorship, its account then given to another: the next holder's
// fill is refused, and the next erasure finishes the record and leaves no mark, so the record reads erased and not as
// being erased.
list( $stopped, $id ) = wpcpm_test_frozen_world( true );
wpcpm_test_delete_account( 81, 9 );
$frozen_fill  = WPCPM_Mentor_Records::fill( array( 'key' => 'mntSITE00000HAND1', 'help_desk' => 'https://example.org/help/next-holder' ), 'hash-next-holder', $id );
$frozen_next  = WPCPM_People_Privacy::erase( 'handed@example.org' );
$frozen_patch = wpcpm_test_said( WPCPM_Mentor_Records::patch( $id, array( 'hours' => 5 ), 9, 'manager' ) );

ck(
	'a mentor record whose erasure stopped part way refuses the next holder\'s fill, and the next erasure finishes it with no mark left: it reads erased, not being erased',
	array( $stopped, $frozen_fill, $frozen_next, wpcpm_test_held_by( $id, $frozen_markers ), wpcpm_test_marks( $id ), WPCPM_People_Privacy::erasing( $id ), $frozen_patch ),
	array( true, array( 'post_id' => $id, 'written' => false ), $done_clean, array(), array(), false, array( 'wpcpm_mrec_erased', 'The mentor record is erased.' ) )
);

// The copy a fill cut short kept on a mentor record (`_wpcpm_mrec_before`) holds the mentor as they were: the store's
// erase deletes it under the mentor's lock. One written again past the store before the eraser reads the record back
// keeps the mark, and the next erasure finishes it.
$w        = wpcpm_test_eraser_world();
$copy_old = array(
	'author' => 51,
	'meta'   => array( WPCPM_Mentor_Records::FIELDS['name'] => array( 'Źdźbło Łąkowe' ), WPCPM_Mentor_Records::FIELDS['email'] => array( 'zdzblo@example.org' ) ),
);
update_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, $copy_old );
$copy_first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$copy_gone  = array( get_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, false ), wpcpm_test_marks( $pm1 ), wpcpm_test_is_erased( WPCPM_Mentor_Records::get( $pm1 ), true ) );

$w                       = wpcpm_test_eraser_world();
$copy_mark               = wp_hash( 'zdzblo@example.org' );
update_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, $copy_old );
$copy_lock                = WPCPM_Mentor_Records::LOCK_PREFIX . WPCPM_Mentor_Records::get( $pm1 )['key'];
$copy_again               = static function () use ( $pm1, $copy_old, $copy_lock, &$copy_again ) {
	// The eraser's lock let go before its store's erase, then the store's after it: once the copy is gone, it is
	// written again in the moment before the read back.
	if ( array() === get_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, false ) ) {
		update_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, $copy_old );
	} else {
		$GLOBALS['before_let_go'] = array( $copy_lock, $copy_again );
	}
};
$GLOBALS['before_let_go'] = array( $copy_lock, $copy_again );
$copy_back                = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['before_let_go'] = null;
$copy_kept                = array( get_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, false ) !== array(), wpcpm_test_marks( $pm1 ) );
$copy_next                = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck(
	'a mentor record carrying the copy a fill cut short kept is erased with the copy; a copy written again before the eraser reads the record back keeps the mark and the call says to run the erasure again, and the next erasure deletes it',
	array( $copy_first['done'] && ! $copy_first['items_retained'], $copy_gone, $copy_back['items_retained'], in_array( $changing_sentence, $copy_back['messages'], true ), $copy_kept, end( $copy_next )['items_retained'], get_post_meta( $pm1, WPCPM_Mentor_Records::META_BEFORE, false ), wpcpm_test_marks( $pm1 ) ),
	array( true, array( array(), array(), true ), true, true, array( true, array( $copy_mark ) ), false, array(), array() )
);

echo "\n=== The eraser: what one erasure costs ===\n";

$costs = array();

foreach ( array( 'three enrollments, sixty rows, a mentor record' => 'cost.person@example.org', 'no account, one enrollment' => 'no.account@example.org', 'an address the site holds nothing for' => 'nothing.held@example.org', 'an account, one enrollment, three notes' => 'three.notes@example.org', 'a mentor of forty students, by an Airtable key' => 'mentor.forty@example.org', 'a mentor with a site key' => 'mentor.site@example.org' ) as $who => $address ) {
	wpcpm_test_restore( $GLOBALS['late_world'] );
	WPCPM_People::$on = true;
	$cost_answer      = WPCPM_People_Privacy::erase( $address );
	$costs[ $who ]    = 'queries ' . count( $GLOBALS['queries'] ) . ', statements ' . count( $GLOBALS['wpdb']->statements ) . ', freeze reads ' . WPCPM_People_Freeze::$fresh_asked . ', writes ' . count( $GLOBALS['calls'] ) . ', account lookups ' . count( $GLOBALS['lookups'] ) . ', done ' . var_export( $cost_answer['done'], true );
}

// Five queries find a person (four with no account), two find the records that carry the address's mark, and four find
// what a request left half written (two with no account); each record costs four (its notes by key and by title, the
// key itself looked up by the notes, its history) and four more when it is read back after its store's erase (its
// notes by key and by title, the key looked up by the notes, and its history again, since fix 6), an enrollment one
// more (the registrations that name it) and two more read back (its mentors' notes and its calls again, since fix 6),
// a mentor record one more (the older rows whose data names it), a mentor key that is an Airtable record ID six
// more, since the notes ask the enrollments for it first each time; an account that holds one of the person's enrollments one more, for the
// private attachments it authored. The statements are the locks' (looked at, taken, let go), among them the lock each
// erased record's mark comes off under (taken, let go), and the one read of the rows owing a mentor a telling, and the
// files lock of each enrollment (taken, let go); the freeze is read at the start, before each record and before each of
// the three steps after them. A person with an enrollment to erase costs one query more: the schools' lists are asked
// for once, before the first enrollment goes, for the names that are taken out of the other rows. Since fix 7 each
// history row with words costs one write more: its words are written after the key that lists it.
ck(
	'what one erasure costs six people: the queries, the database statements, the freeze\'s reads, the writes and the account lookups',
	$costs,
	array(
		'three enrollments, sixty rows, a mentor record' => 'queries 64, statements 31, freeze reads 10, writes 54, account lookups 1, done true',
		'no account, one enrollment'                     => 'queries 23, statements 8, freeze reads 7, writes 13, account lookups 1, done true',
		'an address the site holds nothing for'          => 'queries 9, statements 0, freeze reads 6, writes 0, account lookups 1, done true',
		'an account, one enrollment, three notes'        => 'queries 29, statements 8, freeze reads 7, writes 16, account lookups 1, done true',
		'a mentor of forty students, by an Airtable key' => 'queries 29, statements 7, freeze reads 7, writes 15, account lookups 1, done true',
		'a mentor with a site key'                       => 'queries 23, statements 7, freeze reads 7, writes 15, account lookups 1, done true',
	)
);

echo "\n=== The eraser: off ===\n";

$source = (string) file_get_contents( $class_file );
$code   = '';

foreach ( token_get_all( $source ) as $token ) {
	if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		continue;
	}

	$code .= is_array( $token ) ? $token[1] : $token;
}

preg_match_all( '/\b(update_post_meta|add_post_meta|delete_post_meta|wp_update_post|wp_insert_post|update_user_meta|add_user_meta|delete_user_meta|wp_delete_post|wp_delete_attachment|update_option|add_option|delete_option)\s*\(/', $code, $writers );
$writers = array_values( array_unique( $writers[1] ) );
sort( $writers );

preg_match_all( '/\b(?:update_post_meta|add_post_meta|delete_post_meta)\s*\(/', $code, $post_meta_writes );
preg_match_all( '/\b(?:update_post_meta|delete_post_meta)\s*\(\s*\$post_id\s*,\s*self::META_ERASING\s*,\s*\$mark\s*\)/', $code, $mark_writes );

ck( 'the class writes a record, a note and a history row only through its store: no post written directly and no post meta but its own mark, but registrations and half-written posts deleted, attachments deleted, the account\'s keys and the rows the stores keep in options; the fill\'s registry is written by its own class alone', $writers, array( 'add_option', 'delete_option', 'delete_post_meta', 'delete_user_meta', 'update_post_meta', 'update_user_meta', 'wp_delete_attachment', 'wp_delete_post' ) );
ck( 'and each post meta it writes or deletes is the mark, a group note\'s row of the person or a list\'s rows, once each', array( count( $post_meta_writes[0] ), count( $mark_writes[0] ) ), array( 4, 2 ) );
ck( 'the class never writes or deletes META_ACCESS directly', preg_match( '/\b(?:update_post_meta|add_post_meta|delete_post_meta)\s*\([^;]*META_ACCESS/', $code ), 0 );

echo "\n=== Pending publication: excluded from export, found by eraser ===\n";

$privacy_lock   = WPCPM_Student_Registration::lock_name( 'unverified@example.org' );
$privacy_held   = WPCPM_Lock::take( $privacy_lock, WPCPM_Student_Registration::LOCK_TTL );
$privacy_id     = WPCPM_Student_Registration::store(
	array(
		'name'  => 'Unverified stranger',
		'email' => 'unverified@example.org',
		'study' => 'Unverified private answers',
	),
	WPCPM_Student_Registration::STATE_UNCONFIRMED,
	array(),
	array()
);
$privacy_export = export_all( 'unverified@example.org' )['items'];
ck(
	'a held-lock submission left in publishing state is excluded from the personal-data export',
	array(
		WPCPM_Student_Registration::state_of( get_post( $privacy_id ) ),
		in_array( 'wpcpm-people-registrations-' . $privacy_id, array_column( $privacy_export, 'item_id' ), true ),
	),
	array( WPCPM_Student_Registration::STATE_PUBLISHING, false )
);
WPCPM_Lock::release( $privacy_lock, $privacy_held );
$privacy_erased = WPCPM_People_Privacy::erase( 'unverified@example.org' );
ck(
	'the personal-data eraser still finds and removes a publishing registration once its lock is free',
	array( $privacy_erased['items_removed'], $privacy_erased['items_retained'], get_post( $privacy_id ) ),
	array( true, false, null )
);

// Only confirmed states are exported: an incomplete row with an address and no state, and every unverified or spam state, are left out.
$empty_state_id = wp_insert_post(
	array(
		'post_type'   => WPCPM_Student_Registration::POST_TYPE,
		'post_status' => 'private',
		'post_title'  => 'Mid-store student',
	)
);
update_post_meta(
	$empty_state_id,
	WPCPM_Student_Registration::META_FIELDS,
	array(
		'name'  => 'Mid-store student',
		'email' => 'empty-state@example.org',
		'study' => 'Unverified mid-store answers',
	)
);
update_post_meta( $empty_state_id, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( 'empty-state@example.org' ) );
$empty_state_export = export_all( 'empty-state@example.org' )['items'];
ck(
	'a registration with an address and no state is not exported',
	array(
		WPCPM_Student_Registration::state_of( get_post( $empty_state_id ) ),
		in_array( 'wpcpm-people-registrations-' . $empty_state_id, array_column( $empty_state_export, 'item_id' ), true ),
	),
	array( '', false )
);
$empty_state_erased = WPCPM_People_Privacy::erase( 'empty-state@example.org' );
ck(
	'the personal-data eraser still finds and removes a registration with an address and no state',
	array( $empty_state_erased['items_removed'], $empty_state_erased['items_retained'], get_post( $empty_state_id ) ),
	array( true, false, null )
);

$state_email     = 'export-allowlist@example.org';
$state_ids       = array();
$confirmed_list  = array(
	WPCPM_Student_Registration::STATE_WAITING,
	WPCPM_Student_Registration::STATE_WRITTEN,
	WPCPM_Student_Registration::STATE_ACCOUNT,
	WPCPM_Student_Registration::STATE_ALREADY,
	WPCPM_Student_Registration::STATE_FAILED,
);
$excluded_states = array(
	WPCPM_Student_Registration::STATE_UNCONFIRMED,
	WPCPM_Student_Registration::STATE_PUBLISHING,
	WPCPM_Student_Registration::STATE_SPAM,
	'',
	'unexpected',
);
foreach ( array_merge( $confirmed_list, $excluded_states ) as $st ) {
	$sid = wp_insert_post(
		array(
			'post_type'   => WPCPM_Student_Registration::POST_TYPE,
			'post_status' => 'private',
			'post_title'  => 'State ' . ( '' === $st ? 'empty' : $st ),
		)
	);
	update_post_meta(
		$sid,
		WPCPM_Student_Registration::META_FIELDS,
		array(
			'name'  => 'State ' . ( '' === $st ? 'empty' : $st ),
			'email' => $state_email,
			'study' => 'Answers for ' . ( '' === $st ? 'empty' : $st ),
		)
	);
	update_post_meta( $sid, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( $state_email ) );
	if ( '' !== $st ) {
		update_post_meta( $sid, WPCPM_Student_Registration::META_STATE, $st );
	}
	$state_ids[ $st ] = $sid;
}
$allowlist_exported_ids = array_column( export_all( $state_email )['items'], 'item_id' );
$confirmed_exported     = array();
foreach ( $confirmed_list as $st ) {
	$confirmed_exported[ $st ] = in_array( 'wpcpm-people-registrations-' . $state_ids[ $st ], $allowlist_exported_ids, true );
}
ck(
	'all five confirmed registration states are exported',
	$confirmed_exported,
	array_fill_keys( $confirmed_list, true )
);
foreach ( $excluded_states as $st ) {
	$label = '' === $st ? 'empty' : $st;
	ck(
		'a registration in state ' . $label . ' is left out of the personal-data export',
		in_array( 'wpcpm-people-registrations-' . $state_ids[ $st ], $allowlist_exported_ids, true ),
		false
	);
}
WPCPM_People_Privacy::erase( $state_email );

echo "\n=== Retention ===\n";

/** Clear every store for a self-contained retention check. */
function wpcpm_test_retention_reset( $on_site = true ) {
	$GLOBALS['posts']                 = array();
	$GLOBALS['pmeta']                 = array();
	$GLOBALS['opts']                  = array();
	$GLOBALS['opt_autoload']          = array();
	$GLOBALS['users']                 = array();
	$GLOBALS['umeta']                 = array();
	$GLOBALS['caps']                  = array();
	$GLOBALS['private_files']         = array();
	$GLOBALS['posts_next_id']         = 1000;
	$GLOBALS['calls']                 = array();
	$GLOBALS['queries']               = array();
	$GLOBALS['lookups']               = array();
	$GLOBALS['fired']                 = array();
	$GLOBALS['mails']                 = array();
	$GLOBALS['remote']                = array();
	$GLOBALS['attachment_fails']      = array();
	$GLOBALS['refuse_update']         = array();
	$GLOBALS['refuse_calls']          = array();
	$GLOBALS['refuse_now']            = false;
	$GLOBALS['sweep']                 = null;
	$GLOBALS['opt_cache']             = array();
	$GLOBALS['notoptions']            = array();
	$GLOBALS['before_sreg_lock']      = null;
	$GLOBALS['before_let_go']         = null;
	$GLOBALS['delete_keeps']          = array();
	$GLOBALS['meta_copy']             = array();
	$GLOBALS['post_copy']             = array();
	$GLOBALS['primed']                = array();
	$GLOBALS['unprimed']              = array();
	$GLOBALS['watch_reads']           = false;
	$GLOBALS['wpdb']->statements      = array();
	$GLOBALS['wpdb']->unmodeled       = array();
	WPCPM_Private_Files::$refuse      = array();
	WPCPM_People::$on                 = (bool) $on_site;
	WPCPM_People::$asked              = 0;
	WPCPM_People_Freeze::$asked       = 0;
	WPCPM_People_Freeze::$fresh       = array();
	WPCPM_People_Freeze::$on_fresh    = array();
	WPCPM_People_Freeze::$fresh_asked = 0;
	WPCPM_People_Views::$batches      = 0;
	WPCPM_People_Views::$rebuilt      = array();
	WPCPM_People_Switch::$at          = 1798423200;
}

/** Set a post's UTC creation time for a retention check. */
function wpcpm_test_set_time( $post_id, $unix ) {
	$gmt                                      = gmdate( 'Y-m-d H:i:s', (int) $unix );
	$GLOBALS['posts'][ $post_id ]->post_date_gmt = $gmt;
	$GLOBALS['posts'][ $post_id ]->post_date     = get_date_from_gmt( $gmt );
}

/** Give a post the UTC time it was made: a day before the switch unless told otherwise. */
function wpcpm_test_made_before_switch( $post_id, $unix = 0 ) {
	wpcpm_test_set_time( $post_id, $unix > 0 ? $unix : 1798423200 - DAY_IN_SECONDS );
}

/** Insert a half-written enrollment post (no META_KEY) dated at a given UTC time. */
function wpcpm_test_half_written_post( $unix, $name, $email = '', $author = 0, $status = 'private' ) {
	$gmt     = gmdate( 'Y-m-d H:i:s', (int) $unix );
	$post_id = wp_insert_post(
		array(
			'post_type'     => WPCPM_Enrollments::POST_TYPE,
			'post_status'   => $status,
			'post_title'    => 'enrHALF' . str_pad( (string) $unix, 10, '0', STR_PAD_LEFT ),
			'post_author'   => (int) $author,
			'post_date_gmt' => $gmt,
			'post_date'     => get_date_from_gmt( $gmt ),
		),
		true
	);
	update_post_meta( $post_id, WPCPM_Enrollments::META_NAME, $name );

	if ( '' !== $email ) {
		update_post_meta( $post_id, WPCPM_Enrollments::META_EMAIL, $email );
	}

	return $post_id;
}

/** Call WPCPM_People_Privacy::retain() when public; null when not callable so each check fails cleanly first. */
function wpcpm_test_retain( $now = 0 ) {
	if ( ! is_callable( array( 'WPCPM_People_Privacy', 'retain' ) ) ) {
		return null;
	}

	return WPCPM_People_Privacy::retain( $now );
}

$ret_zeros = array(
	'access_cleared' => 0,
	'spam_deleted'   => 0,
	'half_deleted'   => 0,
);

// --- Off and frozen ---
wpcpm_test_retention_reset( false );
$off_access = enroll( 'enrRET00000000001', 0, 'off.access@example.org', 'Pădure Înaltă', array( 'state' => 'dropped_out', 'access' => 'Rampă de acces', 'reason' => 'Personal' ) );
$off_move   = history_row( 'enrRET00000000001', 'enrollment_moved', 'Moved from Enrolled to Dropped out: Personal.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Personal' ), 9 );
wpcpm_test_set_time( $off_move, 1799107200 );
$off_spam   = enroll( 'enrRET00000000002', 0, 'off.spam@example.org', 'Student Spam', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$off_smove  = history_row( 'enrRET00000000002', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $off_smove, 1799107200 );
$off_half   = wpcpm_test_half_written_post( 1806883200 - 25 * HOUR_IN_SECONDS, 'Half Off', 'half.off@example.org' );

$GLOBALS['queries'] = array();
$GLOBALS['calls']   = array();
$off_answer         = wpcpm_test_retain( 1806883200 );

ck( 'retention with the setting off answers zeros and records no query and no write', array( $off_answer, count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ) ), array( $ret_zeros, 0, 0 ) );
ck( 'retention with the setting off leaves accessibility needs, spam and half-written posts untouched', array( WPCPM_Enrollments::get( $off_access )['access'], null !== get_post( $off_spam ), null !== get_post( $off_half ) ), array( 'Rampă de acces', true, true ) );

WPCPM_People::$on            = true;
WPCPM_People_Freeze::$fresh  = array( true );
$GLOBALS['queries']          = array();
$GLOBALS['calls']            = array();
$frozen_ret_answer           = wpcpm_test_retain( 1806883200 );

ck( 'retention while frozen in site mode answers zeros and records no query and no write', array( $frozen_ret_answer, count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ) ), array( $ret_zeros, 0, 0 ) );
ck( 'retention while frozen leaves accessibility needs, spam and half-written posts untouched', array( WPCPM_Enrollments::get( $off_access )['access'], null !== get_post( $off_spam ), null !== get_post( $off_half ) ), array( 'Rampă de acces', true, true ) );

// --- Accessibility needs: moved to dropped_out, 89 vs 90 days, idempotency ---
wpcpm_test_retention_reset( true );
$acc_post = enroll( 'enrRET00000000010', 0, 'access.one@example.org', 'Pădure Înaltă', array( 'state' => 'dropped_out', 'access' => 'Rampă de acces', 'reason' => 'Schedule' ) );
$acc_move = history_row( 'enrRET00000000010', 'enrollment_moved', 'Moved from Enrolled to Dropped out: Schedule.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Schedule' ), 9 );
wpcpm_test_set_time( $acc_move, 1799107200 );

$at_89 = wpcpm_test_retain( 1806796800 );
ck( 'accessibility needs at 89 days after closing: nothing cleared and needs kept', array( $at_89, WPCPM_Enrollments::get( $acc_post )['access'] ), array( $ret_zeros, 'Rampă de acces' ) );

$at_90_minus_1 = wpcpm_test_retain( 1806883199 );
ck( 'accessibility needs one second before 90 days: nothing cleared', array( $at_90_minus_1, WPCPM_Enrollments::get( $acc_post )['access'] ), array( $ret_zeros, 'Rampă de acces' ) );

$at_90      = wpcpm_test_retain( 1806883200 );
$acc_rows   = WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000010', 0 );
$acc_msgs   = array_column( $acc_rows, 'message' );
ck( 'accessibility needs at 90 days: cleared through store, meta gone, history row written, access_cleared 1', array( $at_90, WPCPM_Enrollments::get( $acc_post )['access'], in_array( 'The accessibility needs were deleted.', $acc_msgs, true ) ), array( array( 'access_cleared' => 1, 'spam_deleted' => 0, 'half_deleted' => 0 ), '', true ) );

$GLOBALS['calls'] = array();
$at_90_again      = wpcpm_test_retain( 1806883200 );
ck( 'accessibility needs run a second time: answers zeros and writes nothing', array( $at_90_again, count( $GLOBALS['calls'] ), count( WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000010', 0 ) ) ), array( $ret_zeros, 0, count( $acc_rows ) ) );

// --- Accessibility needs: reopened and closed again later ---
wpcpm_test_retention_reset( true );
$reopen_post = enroll( 'enrRET00000000011', 0, 'reopen@example.org', 'Źdźbło Łąkowe', array( 'state' => 'graduated', 'access' => 'Screen reader' ) );
$m1          = history_row( 'enrRET00000000011', 'enrollment_moved', 'Moved from Enrolled to Dropped out: Break.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Break' ), 9 );
wpcpm_test_set_time( $m1, 1799107200 );
$m2 = history_row( 'enrRET00000000011', 'enrollment_moved', 'Moved from Dropped out to Enrolled.', array( 'from' => 'dropped_out', 'to' => 'enrolled', 'reason' => '' ), 9 );
wpcpm_test_set_time( $m2, 1800000000 );
$m3 = history_row( 'enrRET00000000011', 'enrollment_moved', 'Moved from Enrolled to Graduated.', array( 'from' => 'enrolled', 'to' => 'graduated', 'reason' => '' ), 9 );
wpcpm_test_set_time( $m3, 1801000000 );

ck( 'reopened and closed again: at 90 days from the first close, needs stay', array( wpcpm_test_retain( 1806883200 ), WPCPM_Enrollments::get( $reopen_post )['access'] ), array( $ret_zeros, 'Screen reader' ) );
ck( 'reopened and closed again: one second before 90 days from the later close, needs stay', array( wpcpm_test_retain( 1801000000 + 90 * DAY_IN_SECONDS - 1 ), WPCPM_Enrollments::get( $reopen_post )['access'] ), array( $ret_zeros, 'Screen reader' ) );
ck( 'reopened and closed again: at 90 days from the later close, needs cleared', array( wpcpm_test_retain( 1801000000 + 90 * DAY_IN_SECONDS ), WPCPM_Enrollments::get( $reopen_post )['access'] ), array( array( 'access_cleared' => 1, 'spam_deleted' => 0, 'half_deleted' => 0 ), '' ) );

// --- Accessibility needs: imported closed with no move, switched_at 0 vs set, removed status, enrolled untouched ---
wpcpm_test_retention_reset( true );
$imp_closed = enroll( 'enrRET00000000012', 0, 'imported.closed@example.org', 'الواحة الخضراء', array( 'state' => 'graduated', 'access' => 'Captioning' ) );
$enr_live   = enroll( 'enrRET00000000013', 0, 'still.enrolled@example.org', '架空 花子', array( 'state' => 'enrolled', 'access' => 'Extra time' ) );
$rem_closed = enroll( 'enrRET00000000014', 0, 'removed.closed@example.org', 'Student Removed', array( 'state' => 'failed', 'access' => 'Audio notes' ) );
made( WPCPM_Enrollments::remove( 'enrRET00000000014', 9 ), 'removed closed enrollment' );
wpcpm_test_made_before_switch( $imp_closed );
wpcpm_test_made_before_switch( $rem_closed );

WPCPM_People_Switch::$at = 0;
ck( 'imported closed with switched_at 0: passed over', array( wpcpm_test_retain( 1798423200 + 90 * DAY_IN_SECONDS ), WPCPM_Enrollments::get( $imp_closed )['access'] ), array( $ret_zeros, 'Captioning' ) );

WPCPM_People_Switch::$at = 1798423200;
ck( 'imported closed with no move: one second before switched_at + 90 days, kept', array( wpcpm_test_retain( 1798423200 + 90 * DAY_IN_SECONDS - 1 ), WPCPM_Enrollments::get( $imp_closed )['access'], WPCPM_Enrollments::get( $rem_closed )['access'] ), array( $ret_zeros, 'Captioning', 'Audio notes' ) );
ck( 'imported closed with no move (both live and removed): cleared at switched_at + 90 days; enrolled enrollment never cleared', array( wpcpm_test_retain( 1798423200 + 90 * DAY_IN_SECONDS ), WPCPM_Enrollments::get( $imp_closed )['access'], WPCPM_Enrollments::get( $rem_closed )['access'], WPCPM_Enrollments::get( $enr_live )['access'] ), array( array( 'access_cleared' => 2, 'spam_deleted' => 0, 'half_deleted' => 0 ), '', '', 'Extra time' ) );
ck( 'an enrolled enrollment keeps its accessibility needs even 200 days later', array( wpcpm_test_retain( 1798423200 + 200 * DAY_IN_SECONDS ), WPCPM_Enrollments::get( $enr_live )['access'] ), array( $ret_zeros, 'Extra time' ) );

// --- Accessibility needs: clear_access() meets held person lock ---
wpcpm_test_retention_reset( true );
$lock_post  = enroll( 'enrRET00000000015', 0, 'locked.access@example.org', 'Student Locked', array( 'state' => 'dropped_out', 'access' => 'Transcript', 'reason' => 'Work' ) );
$lock_move  = history_row( 'enrRET00000000015', 'enrollment_moved', 'Moved from Enrolled to Dropped out: Work.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Work' ), 9 );
wpcpm_test_set_time( $lock_move, 1799107200 );
$acc_lock   = WPCPM_Enrollments::lock_name( 0, 'locked.access@example.org' );
$acc_token  = WPCPM_Lock::take( $acc_lock, 30 );
$locked_res = wpcpm_test_retain( 1806883200 );
WPCPM_Lock::release( $acc_lock, $acc_token );

ck( 'when the person lock is held (clear_access answers wpcpm_person_locked): 0 cleared and needs kept', array( $locked_res, WPCPM_Enrollments::get( $lock_post )['access'] ), array( $ret_zeros, 'Transcript' ) );
ck( 'once the lock is released, the next run clears the needs', array( wpcpm_test_retain( 1806883200 ), WPCPM_Enrollments::get( $lock_post )['access'] ), array( array( 'access_cleared' => 1, 'spam_deleted' => 0, 'half_deleted' => 0 ), '' ) );

// --- Spam: registered -> spam, 29 vs 30 days, with note, two history rows, file, rebuild_person() ---
wpcpm_test_retention_reset( true );
wpcpm_test_user( 9, 'admin@example.org', 'Admin One' );
$GLOBALS['private_files']['2026/12/spam-file.pdf']   = 'spam-bytes';
$GLOBALS['private_files']['2026/12/shared-file.pdf'] = 'shared-bytes';
$neighbor_post = enroll(
	'enrRET00000000019',
	0,
	'neighbor@example.org',
	'Student Neighbor',
	array(
		'state' => 'enrolled',
		'files' => array(
			'Screenshot' => array(
				array(
					'path' => '2026/12/shared-file.pdf',
					'name' => 'shared-file.pdf',
				),
			),
		),
	),
	9
);
$neighbor_note = made( WPCPM_Person_Notes::add( 'enrRET00000000019', 'Keep this neighbor note.', 9 ), 'neighbor note' );
$spam_post     = enroll(
	'enrRET00000000020',
	0,
	'spam.one@example.org',
	'Spam One',
	array(
		'state'       => 'spam',
		'closed_from' => 'registered',
		'institution' => 'recSCH00000000001',
		'mentor'      => 'mntSITE0000000001',
		'files'       => array(
			'Screenshot' => array(
				array(
					'path' => '2026/12/spam-file.pdf',
					'name' => 'spam-file.pdf',
				),
				array(
					'path' => '2026/12/shared-file.pdf',
					'name' => 'shared-file.pdf',
				),
			),
		),
	),
	9
);
$spam_note = made( WPCPM_Person_Notes::add( 'enrRET00000000020', 'Looks like automated spam.', 9 ), 'spam note' );
$spam_move = history_row( 'enrRET00000000020', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $spam_move, 1799107200 );

ck( 'fixture: spam enrollment has two history rows and one note and one file', array( count( WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000020', 0 ) ), WPCPM_Person_Notes::count_for( 'enrRET00000000020' ), isset( $GLOBALS['private_files']['2026/12/spam-file.pdf'] ) ), array( 2, 1, true ) );

$spam_29 = wpcpm_test_retain( 1799107200 + 29 * DAY_IN_SECONDS );
ck( 'spam at 29 days: kept with post, note, history and file, and rebuild_person not called', array( $spam_29, null !== get_post( $spam_post ), null !== get_post( $spam_note ), count( WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000020', 0 ) ), isset( $GLOBALS['private_files']['2026/12/spam-file.pdf'] ), WPCPM_People_Views::$rebuilt ), array( $ret_zeros, true, true, 2, true, array() ) );

$spam_30 = wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS );
ck( 'spam at 30 days: deleted for good with its note, both history rows and its file', array( $spam_30, get_post( $spam_post ), isset( $GLOBALS['pmeta'][ $spam_post ] ), get_post( $spam_note ), WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000020', 0 ), isset( $GLOBALS['private_files']['2026/12/spam-file.pdf'] ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 1, 'half_deleted' => 0 ), null, false, null, array(), false ) );
ck( 'spam deleted: neighbor enrollment, its note, its history and the shared file stay untouched', array( null !== get_post( $neighbor_post ), null !== get_post( $neighbor_note ), count( WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET00000000019', 0 ) ), isset( $GLOBALS['private_files']['2026/12/shared-file.pdf'] ) ), array( true, true, 1, true ) );
ck( 'spam deleted: no views scan for the one record, the daily run\'s own rebuild covers it', WPCPM_People_Views::$rebuilt, array() );

$GLOBALS['calls']            = array();
WPCPM_People_Views::$rebuilt = array();
ck( 'spam run a second time: answers zeros, writes nothing, does not rebuild again', array( wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS ), count( $GLOBALS['calls'] ), WPCPM_People_Views::$rebuilt ), array( $ret_zeros, 0, array() ) );

// --- Spam: reopened and moved back to spam (newest move to spam counts, not older move or reopen) ---
wpcpm_test_retention_reset( true );
$spam_re = enroll( 'enrRET00000000021', 0, 'spam.reopen@example.org', 'Spam Reopen', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$sm1     = history_row( 'enrRET00000000021', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $sm1, 1799107200 );
$sm2 = history_row( 'enrRET00000000021', 'enrollment_moved', 'Moved from Spam to Waiting for a decision.', array( 'from' => 'spam', 'to' => 'registered', 'reason' => '' ), 9 );
wpcpm_test_set_time( $sm2, 1799200000 );
$sm3 = history_row( 'enrRET00000000021', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $sm3, 1799500000 );

ck( 'spam reopened and marked spam again: kept at 30 days from first spam move', array( wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS ), null !== get_post( $spam_re ) ), array( $ret_zeros, true ) );
ck( 'spam reopened and marked spam again: kept at 30 days from reopen move', array( wpcpm_test_retain( 1799200000 + 30 * DAY_IN_SECONDS ), null !== get_post( $spam_re ) ), array( $ret_zeros, true ) );
ck( 'spam reopened and marked spam again: kept a second before 30 days from newest spam move', array( wpcpm_test_retain( 1799500000 + 30 * DAY_IN_SECONDS - 1 ), null !== get_post( $spam_re ) ), array( $ret_zeros, true ) );
ck( 'spam reopened and marked spam again: deleted at 30 days from newest spam move', array( wpcpm_test_retain( 1799500000 + 30 * DAY_IN_SECONDS ), get_post( $spam_re ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 1, 'half_deleted' => 0 ), null ) );

// --- Spam: a move row its writer did not finish (eraser fix 7b): its kind written, its data not. It is no move, so it
// does not hold the registration back; it goes with the registration's other rows. ---
wpcpm_test_retention_reset( true );
$spam_cut      = enroll( 'enrRET00000000025', 0, 'spam.cut@example.org', 'Spam Cut', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$spam_cut_move = history_row( 'enrRET00000000025', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $spam_cut_move, 1799107200 );
$spam_cut_row = history_row( 'enrRET00000000025', 'enrollment_moved', '', array(), 9 );
unset( $GLOBALS['pmeta'][ $spam_cut_row ][ WPCPM_Institution_Audit::META_DATA ] );
wpcpm_test_set_time( $spam_cut_row, 1799200000 );
ck( 'spam with a finished move to Spam and a later move row with no data: deleted at 30 days from the finished move, the unfinished row deleted with it',
	array( wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS ), get_post( $spam_cut ), get_post( $spam_cut_move ), get_post( $spam_cut_row ) ),
	array( array( 'access_cleared' => 0, 'spam_deleted' => 1, 'half_deleted' => 0 ), null, null, null ) );

// --- Spam: once enrolled (never deleted) and imported at Spam (30 days from switched_at) ---
wpcpm_test_retention_reset( true );
$spam_enrolled = enroll( 'enrRET00000000022', 0, 'once.enrolled@example.org', 'Once Enrolled', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$se1           = history_row( 'enrRET00000000022', 'enrollment_moved', 'Moved from Waiting for a decision to Enrolled.', array( 'from' => 'registered', 'to' => 'enrolled', 'reason' => '' ), 9 );
wpcpm_test_set_time( $se1, 1799000000 );
$se2 = history_row( 'enrRET00000000022', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $se2, 1799107200 );

$spam_imported = enroll( 'enrRET00000000023', 0, 'imported.spam@example.org', 'Imported Spam', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
wpcpm_test_made_before_switch( $spam_imported );

WPCPM_People_Switch::$at = 0;
ck( 'imported spam with switched_at 0: passed over', array( wpcpm_test_retain( 1798423200 + 30 * DAY_IN_SECONDS ), null !== get_post( $spam_imported ) ), array( $ret_zeros, true ) );

WPCPM_People_Switch::$at = 1798423200;
ck( 'imported spam one second before switched_at + 30 days: kept; once-enrolled spam also kept', array( wpcpm_test_retain( 1798423200 + 30 * DAY_IN_SECONDS - 1 ), null !== get_post( $spam_imported ), null !== get_post( $spam_enrolled ) ), array( $ret_zeros, true, true ) );
ck( 'imported spam at switched_at + 30 days: deleted; once-enrolled spam stays', array( wpcpm_test_retain( 1798423200 + 30 * DAY_IN_SECONDS ), get_post( $spam_imported ), null !== get_post( $spam_enrolled ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 1, 'half_deleted' => 0 ), null, true ) );
ck( 'once-enrolled spam is never deleted even 200 days later', array( wpcpm_test_retain( 1799107200 + 200 * DAY_IN_SECONDS ), null !== get_post( $spam_enrolled ) ), array( $ret_zeros, true ) );

// --- Spam: held person lock defers deletion ---
wpcpm_test_retention_reset( true );
$spam_locked = enroll( 'enrRET00000000024', 0, 'spam.locked@example.org', 'Spam Locked', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$sl_move     = history_row( 'enrRET00000000024', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $sl_move, 1799107200 );
$sl_lock  = WPCPM_Enrollments::lock_name( 0, 'spam.locked@example.org' );
$sl_token = WPCPM_Lock::take( $sl_lock, 30 );
$sl_res   = wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS );
WPCPM_Lock::release( $sl_lock, $sl_token );

ck( 'spam enrollment whose person lock is held: kept', array( $sl_res, null !== get_post( $spam_locked ) ), array( $ret_zeros, true ) );
ck( 'spam enrollment deleted on next run after lock is released', array( wpcpm_test_retain( 1799107200 + 30 * DAY_IN_SECONDS ), get_post( $spam_locked ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 1, 'half_deleted' => 0 ), null ) );

// --- Half-written enrollments: 25h, 24h+1s, 24h exact, 23h, and a post with a key ---
wpcpm_test_retention_reset( true );
$half_now      = 1806883200;
$half_25h      = wpcpm_test_half_written_post( $half_now - 25 * HOUR_IN_SECONDS, 'Half 25h', 'half25@example.org', 0, 'private' );
$half_24h_1s   = wpcpm_test_half_written_post( $half_now - DAY_IN_SECONDS - 1, 'Half 24h1s', 'half241@example.org', 0, WPCPM_People_Keys::STATUS_REMOVED );
$half_24h      = wpcpm_test_half_written_post( $half_now - DAY_IN_SECONDS, 'Half 24h', 'half24@example.org', 0, 'private' );
$half_23h      = wpcpm_test_half_written_post( $half_now - 23 * HOUR_IN_SECONDS, 'Half 23h', 'half23@example.org', 0, 'private' );
$whole_25h     = enroll( 'enrRET00000000030', 0, 'whole25@example.org', 'Whole 25h', array( 'state' => 'registered' ) );
wpcpm_test_set_time( $whole_25h, $half_now - 25 * HOUR_IN_SECONDS );

$half_res = wpcpm_test_retain( $half_now );
ck( 'half-written posts older than a day (25h private and 24h+1s removed) deleted with meta; 24h exact, 23h and keyed post kept', array( $half_res, get_post( $half_25h ), isset( $GLOBALS['pmeta'][ $half_25h ] ), get_post( $half_24h_1s ), null !== get_post( $half_24h ), null !== get_post( $half_23h ), null !== get_post( $whole_25h ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 0, 'half_deleted' => 2 ), null, false, null, true, true, true ) );

$GLOBALS['calls'] = array();
ck( 'half-written run a second time: answers zeros and writes nothing', array( wpcpm_test_retain( $half_now ), count( $GLOBALS['calls'] ) ), array( $ret_zeros, 0 ) );

// --- Default $now = 0 uses time() ---
wpcpm_test_retention_reset( true );
$default_old = wpcpm_test_half_written_post( time() - 25 * HOUR_IN_SECONDS, 'Default Old', 'default.old@example.org' );
$default_new = wpcpm_test_half_written_post( time() - 23 * HOUR_IN_SECONDS, 'Default New', 'default.new@example.org' );
ck( 'retain() with no argument uses time()', array( wpcpm_test_retain(), get_post( $default_old ), null !== get_post( $default_new ) ), array( array( 'access_cleared' => 0, 'spam_deleted' => 0, 'half_deleted' => 1 ), null, true ) );

// --- Daily run integration: WPCPM_Student_Graduation::daily() receives retain()'s answer ---
wpcpm_test_retention_reset( true );
$d_now    = 1806883200;
$d_access = enroll( 'enrRET00000000040', 0, 'daily.acc@example.org', 'Daily Access', array( 'state' => 'dropped_out', 'access' => 'Large print', 'reason' => 'Done' ) );
$d_amove  = history_row( 'enrRET00000000040', 'enrollment_moved', 'Moved from Enrolled to Dropped out: Done.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Done' ), 9 );
wpcpm_test_set_time( $d_amove, 1799107200 );
$d_spam   = enroll( 'enrRET00000000041', 0, 'daily.spam@example.org', 'Daily Spam', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$d_smove  = history_row( 'enrRET00000000041', 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $d_smove, 1799107200 );
$d_half   = wpcpm_test_half_written_post( $d_now - 25 * HOUR_IN_SECONDS, 'Daily Half', 'daily.half@example.org' );

$daily_ans = WPCPM_Student_Graduation::daily( $d_now );
ck( 'the daily run\'s retained step receives retain()\'s answer in site mode', $daily_ans['retained'], array( 'access_cleared' => 1, 'spam_deleted' => 1, 'half_deleted' => 1 ) );

// --- Guards on a deletion for good ---
$due_spam   = 1799107200 + 30 * DAY_IN_SECONDS;
$due_access = 1806883200;

/** A Spam enrollment moved there at 1799107200, with its move row: array( post ID, key ). */
function wpcpm_test_due_spam( $n, $email, array $over = array() ) {
	$key  = 'enrRET2' . sprintf( '%010d', $n );
	$post = enroll( $key, 0, $email, 'Spam ' . $n, array_merge( array( 'state' => 'spam', 'closed_from' => 'registered' ), $over ) );
	$move = history_row( $key, 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
	wpcpm_test_set_time( $move, 1799107200 );

	return array( $post, $key );
}

/** A closed enrollment with accessibility needs, moved there at 1799107200, with its move row: array( post ID, key ). */
function wpcpm_test_due_access( $n, $email ) {
	$key  = 'enrRET3' . sprintf( '%010d', $n );
	$post = enroll( $key, 0, $email, 'Closed ' . $n, array( 'state' => 'dropped_out', 'access' => 'Rampă de acces', 'reason' => 'Schedule' ) );
	$move = history_row( $key, 'enrollment_moved', 'Moved from Enrolled to Dropped out: Schedule.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Schedule' ), 9 );
	wpcpm_test_set_time( $move, 1799107200 );

	return array( $post, $key );
}

// With the setting off the freeze is not read at all.
wpcpm_test_retention_reset( false );
$off_first = wpcpm_test_retain( $due_access );
ck( 'retention with the setting off asks the mode and never reads the freeze', array( $off_first, WPCPM_People_Freeze::$fresh_asked, WPCPM_People::$asked ), array( $ret_zeros, 0, 1 ) );

// Five due Spam enrollments in one run: all go, and no views scan runs for them.
wpcpm_test_retention_reset( true );
$five = array();
for ( $i = 1; $i <= 5; $i++ ) {
	$five[] = wpcpm_test_due_spam( $i, 'five' . $i . '@example.org' )[0];
}
$five_answer = wpcpm_test_retain( $due_spam );
ck( 'five due Spam enrollments in one run: all five deleted and no views scan runs', array( $five_answer['spam_deleted'], array_filter( array_map( 'get_post', $five ) ), WPCPM_People_Views::$rebuilt ), array( 5, array(), array() ) );

// Another request un-spams the enrollment in the moment before the run takes the person's lock; the run's request still
// holds the copy of the meta it read first.
wpcpm_test_retention_reset( true );
wpcpm_test_user( 9, 'admin@example.org', 'Admin One' );
$GLOBALS['private_files']['2026/12/unspam.pdf'] = 'bytes';
list( $us_post, $us_key ) = wpcpm_test_due_spam(
	10,
	'unspam@example.org',
	array(
		'files' => array(
			'Screenshot' => array(
				array(
					'path' => '2026/12/unspam.pdf',
					'name' => 'unspam.pdf',
				),
			),
		),
	)
);
$us_note                  = made( WPCPM_Person_Notes::add( $us_key, 'Kept with its record.', 9 ), 'note' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'unspam@example.org' ),
	static function () use ( $us_post, $us_key ) {
		$copy = $GLOBALS['pmeta'][ $us_post ];
		WPCPM_Enrollment_States::move( $us_key, 'registered', array( 'actor' => 9, 'ground' => 'manager' ) );
		$GLOBALS['meta_copy'][ $us_post ] = $copy;
	},
);
$us_answer = wpcpm_test_retain( $due_spam );
ck( 'a Spam enrollment moved back to Waiting for a decision just before the lock is kept whole', array( $us_answer, get_post_meta( $us_post, WPCPM_Enrollments::META_STATE, true ), null !== get_post( $us_note ), isset( $GLOBALS['private_files']['2026/12/unspam.pdf'] ) ), array( $ret_zeros, 'registered', true, true ) );

// The address changed in the moment before the lock: the lock taken is no longer the person's.
wpcpm_test_retention_reset( true );
list( $ad_post ) = wpcpm_test_due_spam( 11, 'before.move@example.org' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'before.move@example.org' ),
	static function () use ( $ad_post ) {
		$copy = $GLOBALS['pmeta'][ $ad_post ];
		update_post_meta( $ad_post, WPCPM_Enrollments::META_EMAIL, 'after.move@example.org' );
		$GLOBALS['meta_copy'][ $ad_post ] = $copy;
	},
);
ck( 'a Spam enrollment whose address changed before the lock is kept', array( wpcpm_test_retain( $due_spam ), null !== get_post( $ad_post ) ), array( $ret_zeros, true ) );

// The account changed in the moment before the lock, the post read from a stale copy.
wpcpm_test_retention_reset( true );
list( $ac_post ) = wpcpm_test_due_spam( 12, 'account.move@example.org' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'account.move@example.org' ),
	static function () use ( $ac_post ) {
		$GLOBALS['post_copy'][ $ac_post ]          = clone $GLOBALS['posts'][ $ac_post ];
		$GLOBALS['posts'][ $ac_post ]->post_author = '7';
	},
);
ck( 'a Spam enrollment whose account changed before the lock is kept', array( wpcpm_test_retain( $due_spam ), null !== get_post( $ac_post ) ), array( $ret_zeros, true ) );

// A Reopen before the run's fresh read of the record, the list having been read from a stale copy.
wpcpm_test_retention_reset( true );
list( $ro_post, $ro_key ) = wpcpm_test_due_access( 13, 'reopen.access@example.org' );
WPCPM_People_Freeze::$on_fresh = array(
	null,
	static function () use ( $ro_post, $ro_key ) {
		$copy = $GLOBALS['pmeta'][ $ro_post ];
		WPCPM_Enrollment_States::move( $ro_key, 'enrolled', array( 'actor' => 9, 'ground' => 'manager' ) );
		$GLOBALS['meta_copy'][ $ro_post ] = $copy;
	},
);
$ro_answer = wpcpm_test_retain( $due_access );
$ro_record = WPCPM_Enrollments::get( $ro_post );
ck( 'an enrollment reopened before the run reads it afresh keeps its accessibility needs', array( $ro_answer, $ro_record['state'], $ro_record['access'] ), array( $ret_zeros, 'enrolled', 'Rampă de acces' ) );

// A freeze, or the setting turned off, in the moment before each deletion or clearing: nothing is written.
wpcpm_test_retention_reset( true );
list( $fz_spam ) = wpcpm_test_due_spam( 14, 'freeze.spam@example.org' );
WPCPM_People_Freeze::$fresh = array( false, true );
$GLOBALS['calls']           = array();
$fz_spam_answer             = wpcpm_test_retain( $due_spam );
ck( 'frozen for the second fresh read: no Spam enrollment is deleted and nothing is written', array( $fz_spam_answer, count( $GLOBALS['calls'] ), null !== get_post( $fz_spam ) ), array( $ret_zeros, 0, true ) );

wpcpm_test_retention_reset( true );
list( $fo_spam ) = wpcpm_test_due_spam( 15, 'off.mid.spam@example.org' );
WPCPM_People_Freeze::$on_fresh = array(
	null,
	static function () {
		WPCPM_People::$on = false;
	},
);
$GLOBALS['calls'] = array();
$fo_spam_answer   = wpcpm_test_retain( $due_spam );
ck( 'the setting turned off before the second check: no Spam enrollment is deleted and nothing is written', array( $fo_spam_answer, count( $GLOBALS['calls'] ), null !== get_post( $fo_spam ) ), array( $ret_zeros, 0, true ) );

wpcpm_test_retention_reset( true );
list( $fz_acc ) = wpcpm_test_due_access( 16, 'freeze.access@example.org' );
WPCPM_People_Freeze::$fresh = array( false, true );
$GLOBALS['calls']           = array();
$fz_acc_answer              = wpcpm_test_retain( $due_access );
ck( 'frozen for the second fresh read: no accessibility needs are cleared and nothing is written', array( $fz_acc_answer, count( $GLOBALS['calls'] ), WPCPM_Enrollments::get( $fz_acc )['access'] ), array( $ret_zeros, 0, 'Rampă de acces' ) );

wpcpm_test_retention_reset( true );
list( $fo_acc ) = wpcpm_test_due_access( 17, 'off.mid.access@example.org' );
WPCPM_People_Freeze::$on_fresh = array(
	null,
	static function () {
		WPCPM_People::$on = false;
	},
);
$GLOBALS['calls'] = array();
$fo_acc_answer    = wpcpm_test_retain( $due_access );
ck( 'the setting turned off before the second check: no accessibility needs are cleared and nothing is written', array( $fo_acc_answer, count( $GLOBALS['calls'] ), WPCPM_Enrollments::get( $fo_acc )['access'] ), array( $ret_zeros, 0, 'Rampă de acces' ) );

wpcpm_test_retention_reset( true );
$fh_post = wpcpm_test_half_written_post( $due_access - 25 * HOUR_IN_SECONDS, 'Half Freeze', 'half.freeze@example.org' );
WPCPM_People_Freeze::$fresh = array( false, true );
$GLOBALS['calls']           = array();
$fh_answer                  = wpcpm_test_retain( $due_access );
ck( 'frozen for the second fresh read: no half-written post is deleted, nothing is written and its lock is let go', array( $fh_answer, count( $GLOBALS['calls'] ), null !== get_post( $fh_post ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'half.freeze@example.org' ) ) ), array( $ret_zeros, 0, true, 0 ) );

// A stored file that will not go holds the whole enrollment back, until it goes.
wpcpm_test_retention_reset( true );
$GLOBALS['private_files']['2026/12/stuck.pdf'] = 'bytes';
list( $fi_post, $fi_key ) = wpcpm_test_due_spam(
	18,
	'stuck.file@example.org',
	array(
		'files' => array(
			'Screenshot' => array(
				array(
					'path' => '2026/12/stuck.pdf',
					'name' => 'stuck.pdf',
				),
			),
		),
	)
);
WPCPM_Private_Files::$refuse = array( '2026/12/stuck.pdf' );
$fi_rows                     = count( WPCPM_Institution_Audit::entries_for_enrollment( $fi_key, 0 ) );
$fi_first                    = wpcpm_test_retain( $due_spam );
ck( 'a stored file that will not delete keeps the enrollment, its file and its history', array( $fi_first, null !== get_post( $fi_post ), isset( $GLOBALS['private_files']['2026/12/stuck.pdf'] ), count( WPCPM_Institution_Audit::entries_for_enrollment( $fi_key, 0 ) ) ), array( $ret_zeros, true, true, $fi_rows ) );
WPCPM_Private_Files::$refuse = array();
$fi_second                   = wpcpm_test_retain( $due_spam );
ck( 'once the file goes, the next run deletes the enrollment and the file', array( $fi_second['spam_deleted'], get_post( $fi_post ), isset( $GLOBALS['private_files']['2026/12/stuck.pdf'] ) ), array( 1, null, false ) );

// A note that will not delete holds the enrollment back, until it goes.
wpcpm_test_retention_reset( true );
wpcpm_test_user( 9, 'admin@example.org', 'Admin One' );
list( $nr_post, $nr_key ) = wpcpm_test_due_spam( 19, 'stuck.note@example.org' );
$nr_note                  = made( WPCPM_Person_Notes::add( $nr_key, 'A note that will not go at first.', 9 ), 'note' );
$GLOBALS['refuse_calls'][] = 'wp_delete_post ' . $nr_note;
$nr_first                  = wpcpm_test_retain( $due_spam );
ck( 'a note that will not delete keeps the enrollment and its history', array( $nr_first, null !== get_post( $nr_post ), count( WPCPM_Institution_Audit::entries_for_enrollment( $nr_key, 0 ) ) ), array( $ret_zeros, true, 2 ) );
$nr_second = wpcpm_test_retain( $due_spam );
ck( 'once the note goes, the next run deletes the enrollment', array( $nr_second['spam_deleted'], get_post( $nr_post ), get_post( $nr_note ) ), array( 1, null, null ) );

// A note added while the run deletes the enrollment goes too.
wpcpm_test_retention_reset( true );
wpcpm_test_user( 9, 'admin@example.org', 'Admin One' );
list( $nw_post, $nw_key ) = wpcpm_test_due_spam( 20, 'late.note@example.org' );
$GLOBALS['sweep']         = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_delete_post ' . $nw_post,
	'log'   => array(),
	'call'  => static function () use ( $nw_key ) {
		WPCPM_Person_Notes::add( $nw_key, 'Written while the run deletes.', 9 );
	},
);
$nw_answer        = wpcpm_test_retain( $due_spam );
$GLOBALS['sweep'] = null;
ck( 'a note added while the enrollment is being deleted is deleted with it', array( $nw_answer['spam_deleted'], get_post( $nw_post ), WPCPM_Person_Notes::count_for( $nw_key ) ), array( 1, null, 0 ) );

// With no move row the switch's day stands in only for a record made at or before the switch.
wpcpm_test_retention_reset( true );
$sw_key  = 'enrRET40000000001';
$sw_post = enroll( $sw_key, 0, 'made.after@example.org', 'Made After', array( 'state' => 'registered' ) );
wpcpm_test_made_before_switch( $sw_post, 1798423200 + 60 * DAY_IN_SECONDS );
update_post_meta( $sw_post, WPCPM_Enrollments::META_CLOSED_FROM, 'registered' );
delete_post_meta( $sw_post, WPCPM_Enrollments::META_CURRENT );
update_post_meta( $sw_post, WPCPM_Enrollments::META_STATE, 'spam' );
ck( 'a registration made after the switch, at Spam with its move row lost, is kept', array( wpcpm_test_retain( 1798423200 + 62 * DAY_IN_SECONDS ), null !== get_post( $sw_post ) ), array( $ret_zeros, true ) );

wpcpm_test_retention_reset( true );
$sw_on    = enroll( 'enrRET40000000002', 0, 'at.switch@example.org', 'At Switch', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$sw_after = enroll( 'enrRET40000000003', 0, 'one.after@example.org', 'One After', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
wpcpm_test_made_before_switch( $sw_on, 1798423200 );
wpcpm_test_made_before_switch( $sw_after, 1798423200 + 1 );
ck( 'at Spam with no move row: a record made exactly at the switch goes at 30 days, one made a second after stays', array( wpcpm_test_retain( 1798423200 + 30 * DAY_IN_SECONDS )['spam_deleted'], get_post( $sw_on ), null !== get_post( $sw_after ) ), array( 1, null, true ) );

wpcpm_test_retention_reset( true );
$sa_post = enroll( 'enrRET40000000004', 0, 'closed.after@example.org', 'Closed After', array( 'state' => 'dropped_out', 'access' => 'Captioning', 'reason' => 'Work' ) );
wpcpm_test_made_before_switch( $sa_post, 1798423200 + 60 * DAY_IN_SECONDS );
ck( 'a closed enrollment made after the switch with no move row keeps its accessibility needs', array( wpcpm_test_retain( 1798423200 + 200 * DAY_IN_SECONDS ), WPCPM_Enrollments::get( $sa_post )['access'] ), array( $ret_zeros, 'Captioning' ) );

wpcpm_test_retention_reset( true );
$sb_on    = enroll( 'enrRET40000000005', 0, 'closed.on@example.org', 'Closed On', array( 'state' => 'dropped_out', 'access' => 'Captioning', 'reason' => 'Work' ) );
$sb_after = enroll( 'enrRET40000000006', 0, 'closed.later@example.org', 'Closed Later', array( 'state' => 'dropped_out', 'access' => 'Captioning', 'reason' => 'Work' ) );
wpcpm_test_made_before_switch( $sb_on, 1798423200 );
wpcpm_test_made_before_switch( $sb_after, 1798423200 + 1 );
ck( 'closed with no move row: a record made exactly at the switch is cleared at 90 days, one made a second after is kept', array( wpcpm_test_retain( 1798423200 + 90 * DAY_IN_SECONDS )['access_cleared'], WPCPM_Enrollments::get( $sb_on )['access'], WPCPM_Enrollments::get( $sb_after )['access'] ), array( 1, '', 'Captioning' ) );

wpcpm_test_retention_reset( true );
$ud_spam = enroll( 'enrRET40000000007', 0, 'undated.spam@example.org', 'Undated Spam', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
$ud_acc  = enroll( 'enrRET40000000008', 0, 'undated.closed@example.org', 'Undated Closed', array( 'state' => 'dropped_out', 'access' => 'Captioning', 'reason' => 'Work' ) );
ck( 'with no move row and no date on the post, nothing is deleted and nothing is cleared', array( wpcpm_test_retain( 1798423200 + 200 * DAY_IN_SECONDS ), null !== get_post( $ud_spam ), WPCPM_Enrollments::get( $ud_acc )['access'] ), array( $ret_zeros, true, 'Captioning' ) );

// The same record made long before the run, still holding its history: marked Spam only a day ago, it is not due.
wpcpm_test_retention_reset( true );
$sy_post = enroll( 'enrRET40000000009', 0, 'made.early@example.org', 'Made Early', array( 'state' => 'registered' ) );
wpcpm_test_set_time( $sy_post, 1798423200 + 10 * DAY_IN_SECONDS );
update_post_meta( $sy_post, WPCPM_Enrollments::META_CLOSED_FROM, 'registered' );
delete_post_meta( $sy_post, WPCPM_Enrollments::META_CURRENT );
update_post_meta( $sy_post, WPCPM_Enrollments::META_STATE, 'spam' );
ck( 'a registration made after the switch that still has its history, at Spam with its move row lost, is kept however long ago it was made', array( wpcpm_test_retain( 1798423200 + 60 * DAY_IN_SECONDS ), null !== get_post( $sy_post ), count( WPCPM_Institution_Audit::entries_for_enrollment( 'enrRET40000000009', 0 ) ) > 0 ), array( $ret_zeros, true, true ) );

// A half-written post is deleted under the locks it checks, and the locks are let go.
wpcpm_test_retention_reset( true );
$hl_now  = 1806883200;
$hl_post = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Held', 'half.held@example.org', 7 );
$hl_addr = WPCPM_Enrollments::lock_name( 0, 'half.held@example.org' );
$hl_acct = WPCPM_Enrollments::lock_name( 7 );
$hl_seen = array();
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_delete_post ' . $hl_post,
	'log'   => array(),
	'call'  => static function () use ( $hl_addr, $hl_acct, &$hl_seen ) {
		$hl_seen = array( WPCPM_Lock::until( $hl_addr ) > time(), WPCPM_Lock::until( $hl_acct ) > time() );
	},
);
$hl_answer        = wpcpm_test_retain( $hl_now );
$GLOBALS['sweep'] = null;
ck( 'a half-written post is deleted while the address lock and the account lock are held, and both are let go after', array( $hl_answer['half_deleted'], get_post( $hl_post ), $hl_seen, WPCPM_Lock::until( $hl_addr ), WPCPM_Lock::until( $hl_acct ) ), array( 1, null, array( true, true ), 0, 0 ) );

wpcpm_test_retention_reset( true );
$hk_post = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Killed', 'half.killed@example.org', 7 );
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'kill',
	'at'    => 'wp_delete_post ' . $hk_post,
	'log'   => array(),
);
$hk_killed = false;
try {
	wpcpm_test_retain( $hl_now );
} catch ( WPCPM_Test_Kill $kill ) {
	$hk_killed = true;
}
$GLOBALS['sweep'] = null;
ck( 'a request stopped inside a half-written delete lets both locks go', array( $hk_killed, WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'half.killed@example.org' ) ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 7 ) ) ), array( true, 0, 0 ) );

wpcpm_test_retention_reset( true );
$hm_post  = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Addr Lock', 'half.addr@example.org' );
$hm_lock  = WPCPM_Enrollments::lock_name( 0, 'half.addr@example.org' );
$hm_token = WPCPM_Lock::take( $hm_lock, 30 );
$hm_first = wpcpm_test_retain( $hl_now );
WPCPM_Lock::release( $hm_lock, $hm_token );
ck( 'a half-written post whose address lock is held is kept, and deleted on a later run', array( $hm_first, null !== get_post( $hm_post ), wpcpm_test_retain( $hl_now )['half_deleted'], get_post( $hm_post ) ), array( $ret_zeros, true, 1, null ) );

wpcpm_test_retention_reset( true );
$hn_post  = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Acct Lock', 'half.acct@example.org', 7 );
$hn_lock  = WPCPM_Enrollments::lock_name( 7 );
$hn_token = WPCPM_Lock::take( $hn_lock, 30 );
$hn_first = wpcpm_test_retain( $hl_now );
WPCPM_Lock::release( $hn_lock, $hn_token );
ck( 'a half-written post whose account lock is held is kept, its address lock let go, and deleted on a later run', array( $hn_first, null !== get_post( $hn_post ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'half.acct@example.org' ) ), wpcpm_test_retain( $hl_now )['half_deleted'] ), array( $ret_zeros, true, 0, 1 ) );

// Another request finishes the half-written enrollment in the moment before the locks are taken: it is kept.
wpcpm_test_retention_reset( true );
$hu_post = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Taken Up', 'half.taken@example.org' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'half.taken@example.org' ),
	static function () use ( $hu_post ) {
		$copy                                   = $GLOBALS['pmeta'][ $hu_post ];
		$copy[ WPCPM_Enrollments::META_KEY ]   = array( '' );
		update_post_meta( $hu_post, WPCPM_Enrollments::META_KEY, 'enrRET50000000001' );
		$GLOBALS['meta_copy'][ $hu_post ] = $copy;
	},
);
ck( 'a half-written post another request has just given a key is kept', array( wpcpm_test_retain( $hl_now ), null !== get_post( $hu_post ) ), array( $ret_zeros, true ) );

// A Spam deletion cut short is finished on a later run: its history rows may be gone with the post still there.
wpcpm_test_retention_reset( true );
$cs_switch = 1798423200;
$cs_a_key  = 'enrRET60000000001';
$cs_a_post = enroll( $cs_a_key, 0, 'cut.refused@example.org', 'Cut Refused', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
wpcpm_test_set_time( $cs_a_post, $cs_switch + 10 * DAY_IN_SECONDS );
$cs_a_move = history_row( $cs_a_key, 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $cs_a_move, $cs_switch + 11 * DAY_IN_SECONDS );
$GLOBALS['refuse_calls'][] = 'wp_delete_post ' . $cs_a_post;
$cs_a_first = wpcpm_test_retain( $cs_switch + 41 * DAY_IN_SECONDS );
$cs_a_rows  = count( WPCPM_Institution_Audit::entries_for_enrollment( $cs_a_key, 0 ) );
$cs_a_next  = wpcpm_test_retain( $cs_switch + 42 * DAY_IN_SECONDS );
ck( 'a Spam registration made after the switch, whose post delete is refused once after its history went, is deleted on the next run', array( $cs_a_first, $cs_a_rows, $cs_a_next['spam_deleted'], get_post( $cs_a_post ) ), array( $ret_zeros, 0, 1, null ) );

wpcpm_test_retention_reset( true );
$cs_b_key  = 'enrRET60000000002';
$cs_b_post = enroll( $cs_b_key, 0, 'cut.killed@example.org', 'Cut Killed', array( 'state' => 'spam', 'closed_from' => 'registered' ) );
wpcpm_test_set_time( $cs_b_post, $cs_switch + 10 * DAY_IN_SECONDS );
foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $cs_b_key, 0 ) as $cs_b_row ) {
	wpcpm_test_set_time( $cs_b_row['id'], $cs_switch + 10 * DAY_IN_SECONDS );
}
$cs_b_move = history_row( $cs_b_key, 'enrollment_moved', 'Moved from Waiting for a decision to Spam.', array( 'from' => 'registered', 'to' => 'spam', 'reason' => '' ), 9 );
wpcpm_test_set_time( $cs_b_move, $cs_switch + 11 * DAY_IN_SECONDS );
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'kill',
	'at'    => 'wp_delete_post ' . $cs_b_post,
	'log'   => array(),
);
$cs_b_killed = false;
try {
	wpcpm_test_retain( $cs_switch + 41 * DAY_IN_SECONDS );
} catch ( WPCPM_Test_Kill $kill ) {
	$cs_b_killed = true;
}
$GLOBALS['sweep'] = null;
$cs_b_rows        = count( WPCPM_Institution_Audit::entries_for_enrollment( $cs_b_key, 0 ) );
$cs_b_there       = null !== get_post( $cs_b_post );
$cs_b_next        = wpcpm_test_retain( $cs_switch + 42 * DAY_IN_SECONDS );
ck( 'a Spam registration made after the switch, whose run stopped after its history went and before its post did, is deleted on the next run', array( $cs_b_killed, $cs_b_rows, $cs_b_there, $cs_b_next['spam_deleted'], get_post( $cs_b_post ) ), array( true, 0, true, 1, null ) );

// The half-written post's owner is read again under the locks and must be the one the locks were taken for.
wpcpm_test_retention_reset( true );
$ho_post = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Author Moved', 'half.author@example.org' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'half.author@example.org' ),
	static function () use ( $ho_post ) {
		$GLOBALS['posts'][ $ho_post ]->post_author = '8';
	},
);
ck( 'a half-written post whose author changed before the locks were taken is kept', array( wpcpm_test_retain( $hl_now ), null !== get_post( $ho_post ) ), array( $ret_zeros, true ) );

wpcpm_test_retention_reset( true );
$hp_post = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Address Moved', 'half.before@example.org' );
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Enrollments::lock_name( 0, 'half.before@example.org' ),
	static function () use ( $hp_post ) {
		update_post_meta( $hp_post, WPCPM_Enrollments::META_EMAIL, 'half.after@example.org' );
	},
);
ck( 'a half-written post whose address changed before the locks were taken is kept', array( wpcpm_test_retain( $hl_now ), null !== get_post( $hp_post ) ), array( $ret_zeros, true ) );

// A half-written post that names nobody is kept: no lock could cover it.
wpcpm_test_retention_reset( true );
$hq_post = wp_insert_post( array( 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_title' => 'enrHALFNOBODY0001', 'post_author' => 0 ), true );
wpcpm_test_set_time( $hq_post, $hl_now - 25 * HOUR_IN_SECONDS );
ck( 'a half-written post with no author and no stored address is kept', array( wpcpm_test_retain( $hl_now ), null !== get_post( $hq_post ) ), array( $ret_zeros, true ) );

// A retry of the insert takes a half-written post up and, for a moment, the post names nobody.
wpcpm_test_retention_reset( true );
$hr_post = wp_insert_post( array( 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_title' => 'enrHALFTAKE000001', 'post_author' => 0 ), true );
wpcpm_test_set_time( $hr_post, $hl_now - 25 * HOUR_IN_SECONDS );
update_post_meta( $hr_post, WPCPM_Enrollments::META_NAME, 'Half Take Up' );
update_post_meta( $hr_post, WPCPM_Enrollments::META_EMAIL, 'half.takeup@example.org' );
$hr_run           = null;
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'delete_post_meta ' . $hr_post . ' ' . WPCPM_Enrollments::META_USERNAME,
	'log'   => array(),
	'call'  => static function () use ( &$hr_run, $hl_now ) {
		$hr_run = wpcpm_test_retain( $hl_now );
	},
);
$hr_insert        = WPCPM_Enrollments::insert( array( 'key' => 'enrHALFTAKE000001', 'user_id' => 0, 'name' => 'Half Take Up', 'email' => 'half.takeup@example.org', 'track' => 'track-a', 'state' => 'registered' ), 0, 'system', 'registration' );
$GLOBALS['sweep'] = null;
ck( 'a half-written post a retry of its insert is taking up while it names nobody is kept, and the insert finds it by its key', array( $hr_run, $hr_insert, null !== get_post( $hr_post ), WPCPM_Enrollments::find_by_key( 'enrHALFTAKE000001' ) ), array( $ret_zeros, $hr_post, true, $hr_post ) );

// A delete that answers success and leaves the post is not counted, and both locks are let go.
wpcpm_test_retention_reset( true );
$hs_post                         = wpcpm_test_half_written_post( $hl_now - 25 * HOUR_IN_SECONDS, 'Half Kept', 'half.kept@example.org', 7 );
$GLOBALS['delete_keeps'][ $hs_post ] = true;
$hs_answer                       = wpcpm_test_retain( $hl_now );
ck( 'a half-written delete that answers success and leaves the post is not counted, and both locks are let go', array( $hs_answer, null !== get_post( $hs_post ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'half.kept@example.org' ) ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 7 ) ) ), array( $ret_zeros, true, 0, 0 ) );

// --- Cost on 100 closed enrollments ---
wpcpm_test_retention_reset( true );
for ( $i = 1; $i <= 100; $i++ ) {
	$k  = sprintf( 'enrRET10000000%03d', $i );
	enroll( $k, 0, 'closed' . $i . '@example.org', 'Student ' . $i, array( 'state' => 'dropped_out', 'access' => 'Needs ' . $i, 'reason' => 'Done' ) );
	$mv = history_row( $k, 'enrollment_moved', 'Moved from Enrolled to Dropped out: Done.', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Done' ), 9 );
	wpcpm_test_set_time( $mv, 1799107200 );
}

$GLOBALS['queries']               = array();
$GLOBALS['calls']                 = array();
$GLOBALS['wpdb']->statements      = array();
$GLOBALS['primed']                = array();
$GLOBALS['unprimed']              = array();
$GLOBALS['watch_reads']           = true;
WPCPM_People_Freeze::$fresh_asked = 0;
$cost_young                       = wpcpm_test_retain( 1806796800 );
$GLOBALS['watch_reads']           = false;
printf( "  100 closed (89d, not due): queries %d, writes %d, statements %d, freeze reads %d, unprimed %d\n", count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ), count( $GLOBALS['wpdb']->statements ), WPCPM_People_Freeze::$fresh_asked, count( $GLOBALS['unprimed'] ) );
ck( '100 closed enrollments not yet due: 4 queries, 0 writes, 0 unprimed reads', array( $cost_young, count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ), count( $GLOBALS['unprimed'] ) ), array( $ret_zeros, 4, 0, 0 ) );

$GLOBALS['queries']               = array();
$GLOBALS['calls']                 = array();
$GLOBALS['wpdb']->statements      = array();
$GLOBALS['primed']                = array();
$GLOBALS['unprimed']              = array();
$GLOBALS['watch_reads']           = true;
WPCPM_People_Freeze::$fresh_asked = 0;
$cost_due                         = wpcpm_test_retain( 1806883200 );
$GLOBALS['watch_reads']           = false;
printf( "  100 closed (90d, cleared): queries %d, writes %d, statements %d, freeze reads %d, unprimed %d\n", count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ), count( $GLOBALS['wpdb']->statements ), WPCPM_People_Freeze::$fresh_asked, count( $GLOBALS['unprimed'] ) );
ck( '100 closed enrollments due at 90 days: all 100 cleared in 4 queries with 0 unprimed reads', array( $cost_due, count( $GLOBALS['queries'] ), count( $GLOBALS['unprimed'] ) ), array( array( 'access_cleared' => 100, 'spam_deleted' => 0, 'half_deleted' => 0 ), 4, 0 ) );

$GLOBALS['queries']               = array();
$GLOBALS['calls']                 = array();
$GLOBALS['wpdb']->statements      = array();
WPCPM_People_Freeze::$fresh_asked = 0;
$cost_clean                       = wpcpm_test_retain( 1806883200 );
printf( "  100 closed (already cleared): queries %d, writes %d, statements %d, freeze reads %d\n", count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ), count( $GLOBALS['wpdb']->statements ), WPCPM_People_Freeze::$fresh_asked );
ck( '100 closed enrollments already cleared: 3 queries and 0 writes', array( $cost_clean, count( $GLOBALS['queries'] ), count( $GLOBALS['calls'] ) ), array( $ret_zeros, 3, 0 ) );

// Enable the confirmation branch for Restore's reads before publication takes the address lock.
if ( ! class_exists( 'WPCPM_Student_Registration_Process' ) ) {
	class WPCPM_Student_Registration_Process {
		public static function confirms() { return true; }
	}
}

foreach ( array( WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::META_SENT_ON ) as $erase_at ) {
	$email = 'restore-erasure@example.org';
	$id = wp_insert_post( array( 'post_type' => WPCPM_Student_Registration::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Robin Vale' ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_FIELDS, array( 'name' => 'Robin Vale', 'email' => $email ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( $email ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_STATE, WPCPM_Student_Registration::STATE_SPAM );
	$inner = null;
	$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( $id, $email, $erase_at, &$inner ) {
		if ( $id === $read_id && $erase_at === $key && WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $id ) ) > 0 ) {
			unset( $GLOBALS['meta_snapshot'] );
			$inner = WPCPM_People_Privacy::erase( $email );
		}
	};
	$restored = WPCPM_Student_Registration::requeue( $id );
	unset( $GLOBALS['meta_snapshot'] );
	ck( 'erasure during Restore at ' . $erase_at . ' keeps the whole form and asks WordPress to retry',
		array( $inner['items_removed'] ?? null, $inner['items_retained'] ?? null, $inner['done'] ?? null, $restored, null !== get_post( $id ), get_post_meta( $id, WPCPM_Student_Registration::META_EMAIL, true ), WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $id ) ) ),
		array( false, true, false, true, true, WPCPM_Student_Registration::email_hash( $email ), 0 ) );
	$next = WPCPM_People_Privacy::erase( $email );
	ck( 'erasure after Restore at ' . $erase_at . ' removes the whole form and metadata and releases its locks',
		array( $next['items_removed'], $next['items_retained'], $next['done'], get_post( $id ), $GLOBALS['pmeta'][ $id ] ?? array(), WPCPM_Lock::until( WPCPM_Student_Registration::restore_lock_name( $id ) ), WPCPM_Lock::until( WPCPM_Student_Registration::lock_name( $email ) ) ),
		array( true, false, true, null, array(), 0, 0 ) );
}

echo "\n=== The eraser: copies, leases, pages, marks given up and busy pages ===\n";

require_once __DIR__ . '/stubs/temp-dir.php';

if ( ! function_exists( 'get_temp_dir' ) ) {
	function get_temp_dir() {
		return wpcpm_test_temp_dir();
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $path ) {
		if ( file_exists( $path ) ) {
			unlink( $path );
		}
	}
}

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	// A fetch that always succeeds: the bytes of a small PDF, written where the files class asked for them.
	function wp_safe_remote_get( $url, $args = array() ) {
		file_put_contents( $args['filename'], '%PDF-1.4 invented bytes' );

		return array( 'code' => 200 );
	}

	function wp_remote_retrieve_response_code( $response ) {
		return $response['code'];
	}

	function wp_remote_retrieve_header( $response, $name ) {
		return '';
	}
}

// Whether this is a rehearsal copy is the import's answer: no environment is told here, so it is not one.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';

/** A page of the Students Reports table with one PDF attachment on one row. */
function wpcpm_test_pdf_page( $row, $attachment ) {
	$columns = WPCPM_People_Files::file_columns();

	return array(
		array(
			'id'     => $row,
			'fields' => array(
				$columns[0] => array(
					array(
						'id'       => $attachment,
						'url'      => 'https://v5.airtableusercontent.com/invented/' . $attachment,
						'filename' => 'report.pdf',
						'size'     => 100,
						'type'     => 'application/pdf',
					),
				),
			),
		),
	);
}

$files_depth = new ReflectionProperty( 'WPCPM_People_Files', 'depth' );
$files_token = new ReflectionProperty( 'WPCPM_People_Files', 'token' );

if ( PHP_VERSION_ID < 80100 ) {
	$files_depth->setAccessible( true );
	$files_token->setAccessible( true );
}

// A request that read an enrollment before its erasure still holds its copies of the post and its meta: the rows the
// sync must not list are read from the table, and the query that finds them is not answered from cached results.
$w         = wpcpm_test_eraser_world();
$stale_key = 'enrSTALE000000001';
$stale_pid = enroll( $stale_key, 0, 'stale.copy@example.org', 'Stale Copy', array( 'state' => 'enrolled' ) );
$stale_was = array( $GLOBALS['pmeta'][ $stale_pid ], clone $GLOBALS['posts'][ $stale_pid ] );
$stale_erased = WPCPM_People_Privacy::erase( 'stale.copy@example.org' );

$stale_copies = static function () use ( $stale_pid, $stale_was ) {
	$GLOBALS['meta_copy'][ $stale_pid ] = $stale_was[0];
	$GLOBALS['post_copy'][ $stale_pid ] = clone $stale_was[1];
};

$stale_copies();
$queries_from = count( $GLOBALS['queries'] );
$stale_held   = WPCPM_People_Privacy::erased_rows( array( $stale_key ) );
$stale_asked  = array_slice( $GLOBALS['queries'], $queries_from );

$stale_copies();
$stale_listed = WPCPM_People_Files::list_page( wpcpm_test_pdf_page( $stale_key, 'attSTALE000000001' ) );
$stale_after  = array_keys( wpcpm_test_registry() );

// An entry an older copy of the list brought back, fetched by a request that holds the older record.
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array(
	'attSTALE000000002' => array(
		'row'    => $stale_key,
		'column' => WPCPM_People_Files::file_columns()[0],
		'link'   => 'https://v5.airtableusercontent.com/invented/attSTALE000000002',
		'name'   => 'report.pdf',
		'type'   => 'application/pdf',
		'size'   => 100,
	),
);
$stale_files = $GLOBALS['private_files'];
$stale_copies();
$stale_fetch = WPCPM_People_Files::fetch_listed( 0 );

ck(
	'an enrollment erased whole is held by its row though this request holds its record and meta from before the erasure: the row is answered, the query takes no cached result, and listing adds nothing',
	array( $stale_erased['done'], $stale_held, array_column( $stale_asked, 'cache_results' ), $stale_listed, in_array( 'attSTALE000000001', $stale_after, true ) ),
	array( true, array( $stale_key ), array( false ), 0, false )
);
ck(
	'and a fetch with the older record stores nothing: the file it fetched is deleted and the entry takes no stored file',
	array( $stale_fetch['fetched'], $GLOBALS['private_files'] === $stale_files, isset( wpcpm_test_registry()['attSTALE000000002']['stored'] ) ),
	array( 0, true, false )
);

// The query that finds a person's marked records is not answered from cached results either.
$w            = wpcpm_test_eraser_world();
enroll( 'enrMARKQ00000000A', 0, 'markq@example.org', 'Mark Query', array( 'state' => 'enrolled' ) );
$marked_from  = count( $GLOBALS['queries'] );
WPCPM_People_Privacy::erase( 'markq@example.org' );
$marked_asked = array_filter(
	array_slice( $GLOBALS['queries'], $marked_from ),
	static function ( $query ) use ( $mark_key ) {
		return isset( $query['meta_key'] ) && $mark_key === $query['meta_key'];
	}
);
ck(
	'every query for the records an erasure marked takes no cached result',
	array( array() !== $marked_asked, array_unique( array_column( $marked_asked, 'cache_results' ) ) ),
	array( true, array( false ) )
);

// The lease of the files lock runs out in the middle of an erasure and another request takes the lock: the old holder
// writes nothing more, whatever that request wrote stays, and its own retry finishes.
$w       = wpcpm_test_eraser_world();
$lease_a = enroll( 'enrLEASE0000000A1', 0, 'lease.a@example.org', 'Lease A', array( 'state' => 'enrolled' ) );
$lease_b = enroll( 'enrLEASE0000000B1', 0, 'lease.b@example.org', 'Lease B', array( 'state' => 'enrolled' ) );
$lease_c = enroll( 'enrLEASE0000000C1', 0, 'lease.c@example.org', 'Lease C', array( 'state' => 'enrolled' ) );
wpcpm_test_attachment( 98901, 0, '2026/12/lease-a-one.png' );
wpcpm_test_attachment( 98902, 0, '2026/12/lease-a-two.png' );
wpcpm_test_attachment( 98903, 0, '2026/12/lease-b-one.png' );

$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array(
	'attLEASEA00000001' => array( 'row' => 'enrLEASE0000000A1', 'column' => 'Final report', 'stored' => array( 'airtable' => 'attLEASEA00000001', 'attachment' => 98901, 'name' => 'a1.png' ) ),
	'attLEASEA00000002' => array( 'row' => 'enrLEASE0000000A1', 'column' => 'Final report', 'stored' => array( 'airtable' => 'attLEASEA00000002', 'attachment' => 98902, 'name' => 'a2.png' ) ),
	'attLEASEB00000001' => array( 'row' => 'enrLEASE0000000B1', 'column' => 'Final report', 'stored' => array( 'airtable' => 'attLEASEB00000001', 'attachment' => 98903, 'name' => 'b1.png' ) ),
);

$lease_other = array();
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_delete_attachment 98901',
	'log'   => array(),
	'call'  => static function () use ( $files_depth, $files_token, &$lease_other ) {
		// The first request's lease ran out and a second request took the lock over: its own depth and token.
		$GLOBALS['opts'][ WPCPM_People_Files::LOCK ] = (string) ( time() - 1 );
		$kept                                      = array( $files_depth->getValue(), $files_token->getValue() );
		$files_depth->setValue( null, 0 );
		$files_token->setValue( null, '' );
		$lease_other['b_erase'] = WPCPM_People_Privacy::erase( 'lease.b@example.org' );
		$lease_other['c_list']  = WPCPM_People_Files::list_page( wpcpm_test_pdf_page( 'enrLEASE0000000C1', 'attLEASEC00000001' ) );
		$files_depth->setValue( null, $kept[0] );
		$files_token->setValue( null, $kept[1] );
	},
);
$lease_first      = WPCPM_People_Privacy::erase( 'lease.a@example.org' );
$GLOBALS['sweep'] = null;
$lease_mid        = array_keys( wpcpm_test_registry() );
$lease_files      = array( null === get_post( 98901 ), null !== get_post( 98902 ), null === get_post( 98903 ), wpcpm_test_is_erased( WPCPM_Enrollments::get( $lease_a ) ) );
sort( $lease_mid );
$lease_retry = WPCPM_People_Privacy::erase( 'lease.a@example.org' );

ck(
	'an erasure whose files lock was taken over after its first file deletes no second file and writes nothing more: the other erasure\'s forgetting and the entry another request listed stay, and the first one\'s own entries and second file wait',
	array( $lease_first['items_retained'], $lease_first['messages'], $lease_other['b_erase']['done'], $lease_other['c_list'], $lease_mid, $lease_files ),
	array( true, array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ), true, 1, array( 'attLEASEA00000001', 'attLEASEA00000002', 'attLEASEC00000001' ), array( true, true, true, false ) )
);
ck(
	'and the erasure run again finishes: its entries go and the other request\'s entry stays; the lock is let go',
	array( $lease_retry['done'], $lease_retry['items_retained'], array_keys( wpcpm_test_registry() ), WPCPM_Lock::until( WPCPM_People_Files::LOCK ) ),
	array( true, false, array( 'attLEASEC00000001' ), 0 )
);

// The lease is lost before the first file is deleted: no file goes, the record is not blanked while its files stay
// registered, and the call says a record was being changed.
if ( ! class_exists( 'WPCPM_Test_Stolen_Wpdb', false ) ) {
	class WPCPM_Test_Stolen_Wpdb extends WPCPM_Test_Options_Wpdb {
		public $steal = false;

		public function query( $sql ) {
			if ( $this->steal && 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, WPCPM_People_Files::LOCK ) && false === strpos( $sql, 'CAST' ) ) {
				$this->steal                                 = false;
				$GLOBALS['opts'][ WPCPM_People_Files::LOCK ] = (string) ( time() - 1 );
			}

			return parent::query( $sql );
		}
	}
}

$w = wpcpm_test_eraser_world();
$stolen_wpdb = new WPCPM_Test_Stolen_Wpdb();
$kept_wpdb   = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = $stolen_wpdb;
$first_pid = enroll( 'enrFIRST0000000A1', 0, 'first.lost@example.org', 'First Lost', array( 'state' => 'enrolled' ) );
wpcpm_test_attachment( 98911, 0, '2026/12/first-lost.png' );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array(
	'attFIRSTLOST00001' => array( 'row' => 'enrFIRST0000000A1', 'column' => 'Final report', 'stored' => array( 'airtable' => 'attFIRSTLOST00001', 'attachment' => 98911, 'name' => 'f.png' ) ),
);
$stolen_wpdb->steal = true;
$first_lost         = WPCPM_People_Privacy::erase( 'first.lost@example.org' );
$GLOBALS['wpdb']    = $kept_wpdb;
$GLOBALS['opts'][ WPCPM_People_Files::LOCK ] = '0';

ck(
	'an erasure whose files lock is taken over before its first file deletes nothing and does not blank the record: the file, its entry and the record stay, and the call says a record was being changed',
	array( $first_lost['items_retained'], $first_lost['messages'], null !== get_post( 98911 ), array_keys( wpcpm_test_registry() ), wpcpm_test_is_erased( WPCPM_Enrollments::get( $first_pid ) ) ),
	array( true, array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ), true, array( 'attFIRSTLOST00001' ), false )
);

// The lease renewed between two deletions: with the lock still the request's, each file deleted moves it on.
$w       = wpcpm_test_eraser_world();
$GLOBALS['wpdb']->statements = array();
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$lease_moves = count(
	array_filter(
		$GLOBALS['wpdb']->statements,
		static function ( $sql ) {
			return 0 === strpos( $sql, 'UPDATE' ) && false !== strpos( $sql, WPCPM_People_Files::LOCK ) && false === strpos( $sql, 'CAST' );
		}
	)
);
ck( 'the eraser moves the files lock on before each file it deletes and before each write of the list: more than one move for a person with several files', $lease_moves > 4, true );

// A kept shared file adds its sentence and does not end the paging: 51 erased enrollments the person's, the first file
// shared with another person's live enrollment, the other 50 exclusive.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 900, 'paged.owner@example.org', 'Paged Owner' );
$paged_registry = array();

for ( $i = 1; $i <= 51; ++$i ) {
	$paged_key = sprintf( 'enrPAGED%09d', $i );
	$paged_pid = enroll( $paged_key, 900, 'paged.owner@example.org', 'Paged Owner', array( 'state' => 'graduated' ) );
	wpcpm_test_erase_marked( 'WPCPM_Enrollments', $paged_pid, 9 );
	$paged_path                                    = 'people/2026/paged-' . $i . '.bin';
	$GLOBALS['private_files'][ $paged_path ]       = 'invented bytes ' . $i;
	$paged_registry[ sprintf( 'attPAGED%09d', $i ) ] = array( 'row' => $paged_key, 'stored' => array( 'path' => $paged_path, 'name' => 'file.bin' ) );
}

enroll( 'enrPAGEDOTHER0001', 0, 'other.owner@example.org', 'Other Owner', array( 'state' => 'enrolled', 'files' => array( 'Final report' => array( array( 'path' => 'people/2026/paged-1.bin', 'name' => 'shared.bin' ) ) ) ) );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = $paged_registry;

$paged_first  = WPCPM_People_Privacy::erase( 'paged.owner@example.org' );
$paged_mid    = array( array_keys( wpcpm_test_registry() ), isset( $GLOBALS['private_files']['people/2026/paged-51.bin'] ) );
$paged_second = WPCPM_People_Privacy::erase( 'paged.owner@example.org' );

ck(
	'a shared file kept in the first of two pages adds its sentence and the call is not done: the second page finishes the exclusive files, and the shared file stays',
	array( $paged_first, $paged_mid, $paged_second, isset( $GLOBALS['private_files']['people/2026/paged-51.bin'] ), isset( $GLOBALS['private_files']['people/2026/paged-1.bin'] ) ),
	array(
		array( 'items_removed' => true, 'items_retained' => true, 'messages' => array( 'A stored file that is also another person\'s was left as it is.' ), 'done' => false ),
		array( array( 'attPAGED000000051' ), true ),
		$done_clean,
		false,
		true,
	)
);

// A live enrollment this erasure marked and left (its files lock held) stays the erasure's: an Administrator's
// correction of its address is refused and the record kept as it is, and an account that comes to hold it at the
// erased address changes nothing of that. The old address's next erasure finishes it with its file, and a new file of
// its row is neither listed nor fetched.
foreach ( array( 'address', 'account' ) as $retire_move ) {
	$w          = wpcpm_test_eraser_world();
	$retire_key = 'enrRETIRE0000000A';
	$retire_pid = enroll( $retire_key, 0, 'retire.old@example.org', 'Retire Old', array( 'state' => 'enrolled' ) );
	wpcpm_test_attachment( 98951, 0, '2026/12/retire-old.png' );
	$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array(
		'attRETIRE0000001A' => array( 'row' => $retire_key, 'column' => 'Final report', 'stored' => array( 'airtable' => 'attRETIRE0000001A', 'attachment' => 98951, 'name' => 'old.png' ) ),
	);

	$retire_lock  = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );
	$retire_first = WPCPM_People_Privacy::erase( 'retire.old@example.org' );
	WPCPM_Lock::release( WPCPM_People_Files::LOCK, $retire_lock );
	$retire_moved = array( wpcpm_test_marks( $retire_pid ), WPCPM_Enrollments::get( $retire_pid )['name'] );

	if ( 'address' === $retire_move ) {
		$retire_patch   = WPCPM_Enrollments::patch( $retire_pid, array( 'email' => 'retire.new@example.org' ), 9, 'manager' );
		$retire_moved[] = is_wp_error( $retire_patch ) ? $retire_patch->get_error_code() : $retire_patch;
	} else {
		wpcpm_test_user( 22, 'retire.new@example.org', 'Retire New' );
		$GLOBALS['posts'][ $retire_pid ]->post_author = '22';
		$retire_moved[]                               = 'wpcpm_enr_erasing';
	}

	$retire_moved[] = WPCPM_Enrollments::get( $retire_pid )['email'];
	$retire_retry   = WPCPM_People_Privacy::erase( 'retire.old@example.org' );
	$retire_held    = WPCPM_People_Privacy::erased_rows( array( $retire_key ) );
	$retire_listed  = WPCPM_People_Files::list_page( wpcpm_test_pdf_page( $retire_key, 'attRETIRE0000002B' ) );
	$retire_fetch   = WPCPM_People_Files::fetch_listed( 0 );
	$retire_entry   = isset( wpcpm_test_registry()['attRETIRE0000002B']['stored']['path'] );

	ck(
		'address' === $retire_move
			? 'a live enrollment the first erasure marked and left (its files lock held) refuses a correction of its address, and the old address\'s next erasure finishes it with its file; a new file of its row is neither listed nor fetched'
			: 'a live enrollment the first erasure marked and left (its files lock held), then held by another account at the erased address, is still finished by the old address\'s next erasure with its file; a new file of its row is neither listed nor fetched',
		array( $retire_moved, $retire_first['items_retained'], $retire_retry, wpcpm_test_is_erased( WPCPM_Enrollments::get( $retire_pid ) ), null !== get_post( 98951 ), wpcpm_test_marks( $retire_pid ), $retire_held, $retire_listed, $retire_fetch['fetched'], $retire_entry ),
		array( array( array( wp_hash( 'retire.old@example.org' ) ), 'Retire Old', 'wpcpm_enr_erasing', 'retire.old@example.org' ), true, $done_clean, true, false, array(), array( $retire_key ), 0, 0, false )
	);
}

// The same for a mentor record: its erasure stopped after its mark (its note's delete refused). A correction of its
// address is refused, and an account that comes to hold it at the erased address changes nothing of that: the old
// address's next erasure finishes it with its note and its application, and the record takes no edit or change of
// state after.
foreach ( array( 'address', 'account' ) as $retire_move ) {
	$w           = wpcpm_test_eraser_world();
	$mretire_key = 'mntRETIRE0000000A';
	$mretire_pid = mentor( $mretire_key, 0, 'mretire.old@example.org', 'Mretire Old' );
	$mretire_nid = made( WPCPM_Person_Notes::add( $mretire_key, 'Kept by the mentor', 9 ), 'the note about the stopped mentor' );
	wpcpm_test_application( 905, 'declined', array( 'name' => 'Mretire Old', 'email' => 'mretire.old@example.org', 'profile' => 'mretire-example', 'country' => 'Poland' ), '2026-11-28 09:15:00', array( array( 'event' => 'submitted', 'at' => 1764321300, 'actor' => 0, 'note' => '' ) ), 'MAPP-2026-0905' );

	$GLOBALS['refuse_calls'] = array( 'wp_delete_post ' . $mretire_nid );
	$mretire_first           = WPCPM_People_Privacy::erase( 'mretire.old@example.org' );
	$GLOBALS['refuse_calls'] = array();
	$mretire_marked          = array( wpcpm_test_marks( $mretire_pid ), WPCPM_People_Privacy::erasing( $mretire_pid ) );

	if ( 'address' === $retire_move ) {
		$mretire_patch    = WPCPM_Mentor_Records::patch( $mretire_pid, array( 'email' => 'mretire.new@example.org' ), 9, 'manager' );
		$mretire_marked[] = is_wp_error( $mretire_patch ) ? array( $mretire_patch->get_error_code(), $mretire_patch->get_error_message() ) : $mretire_patch;
	} else {
		wpcpm_test_user( 23, 'mretire.new@example.org', 'Mretire New' );
		$GLOBALS['posts'][ $mretire_pid ]->post_author = '23';
		$mretire_marked[]                              = array( 'wpcpm_mrec_erased', $erasing_sentence );
	}

	$mretire_retry = WPCPM_People_Privacy::erase( 'mretire.old@example.org' );
	$mretire_rec   = WPCPM_Mentor_Records::get( $mretire_pid );
	$mretire_after = array( WPCPM_Mentor_Records::patch( $mretire_pid, array( 'hours' => 5 ), 7, 'manager' ), WPCPM_Mentor_Records::set_state( $mretire_key, 'inactive', array( 'actor' => 7, 'ground' => 'manager' ) ) );

	ck(
		'address' === $retire_move
			? 'a mentor record the first erasure marked and left refuses a correction of its address, and the old address\'s next erasure finishes it with its note and its application; it takes no edit or change of state after'
			: 'a mentor record the first erasure marked and left, then held by another account at the erased address, is still finished by the old address\'s next erasure with its note and its application; it takes no edit or change of state after',
		array( $mretire_marked, $mretire_first['items_retained'], $mretire_retry, $mretire_rec['name'], $mretire_rec['email'], WPCPM_Person_Notes::count_for( $mretire_key ), wpcpm_test_marks( $mretire_pid ), WPCPM_People_Privacy::erasing( $mretire_pid ), isset( $GLOBALS['posts'][905] ), array_map( static function ( $refused ) { return is_wp_error( $refused ) ? $refused->get_error_code() : 'ok'; }, $mretire_after ) ),
		array( array( array( wp_hash( 'mretire.old@example.org' ) ), true, array( 'wpcpm_mrec_erased', $erasing_sentence ) ), true, $done_clean, 'Erased', '', 0, array(), false, false, array( 'wpcpm_mrec_erased', 'wpcpm_mrec_erased' ) )
	);
}

// A mentor record another account's stopped erasure marked, stored at this person's address: the record is that
// erasure's, so this person's erasure leaves it whole, the other mark and note with it, says so with the one sentence,
// and goes on to the rest of the person. The other erasure's next call finishes the record, address and all, and this
// person's next erasure finds nothing of it.
$w     = wpcpm_test_eraser_world();
wpcpm_test_user( 24, 'holder.x@example.org', 'Holder X' );
$x_pid = mentor( 'mntHOLDERX000000A', 24, 'shared.p@example.org', 'Holder X' );
$x_nid = made( WPCPM_Person_Notes::add( 'mntHOLDERX000000A', 'A note about X', 9 ), 'the note about X' );
wpcpm_test_application( 906, 'declined', array( 'name' => 'Person P', 'email' => 'shared.p@example.org', 'profile' => 'person-p-example', 'country' => 'Poland' ), '2026-11-28 09:15:00', array( array( 'event' => 'submitted', 'at' => 1764321300, 'actor' => 0, 'note' => '' ) ), 'MAPP-2026-0906' );
$GLOBALS['refuse_calls'] = array( 'wp_delete_post ' . $x_nid );
$x_first                 = WPCPM_People_Privacy::erase( 'holder.x@example.org' );
$GLOBALS['refuse_calls'] = array();
$x_marked                = wpcpm_test_marks( $x_pid );
$p_first                 = WPCPM_People_Privacy::erase( 'shared.p@example.org' );
$x_rec                   = WPCPM_Mentor_Records::get( $x_pid );
$x_then                  = array( $x_rec['email'], $x_rec['name'], wpcpm_test_marks( $x_pid ), WPCPM_Person_Notes::count_for( 'mntHOLDERX000000A' ), isset( $GLOBALS['posts'][906] ) );
$x_next                  = WPCPM_People_Privacy::erase( 'holder.x@example.org' );
$x_rec                   = WPCPM_Mentor_Records::get( $x_pid );

ck(
	'a mentor record another account\'s stopped erasure marked, stored at this person\'s address, is left whole by this person\'s erasure, which says the record is being erased and goes on: the application of the address is erased, and the other person\'s mark and note stay; that erasure\'s next call finishes the record, address and all, and this person\'s next erasure finds nothing',
	array( $x_first['items_retained'], $x_marked, $p_first, $x_then, $x_next, $x_rec['name'], $x_rec['email'], wpcpm_test_marks( $x_pid ), WPCPM_People_Privacy::erase( 'shared.p@example.org' ) ),
	array(
		true,
		array( wp_hash( 'holder.x@example.org' ) ),
		array(
			'items_removed'  => true,
			'items_retained' => true,
			'messages'       => array( $erasing_sentence ),
			'done'           => true,
		),
		array( 'shared.p@example.org', 'Holder X', array( wp_hash( 'holder.x@example.org' ) ), 1, false ),
		$done_clean,
		'Erased',
		'',
		array(),
		$held_none,
	)
);

echo "\n=== The eraser: an address on a mentor record another account holds ===\n";

/** An application at the address a mistyped record holds, for the erasure to find and erase after the record. */
function wpcpm_test_typo_application( $id ) {
	wpcpm_test_application( $id, 'declined', array( 'name' => 'Person P', 'email' => 'p.typo@example.org', 'profile' => 'person-p-example', 'country' => 'Poland' ), '2026-11-28 09:15:00', array( array( 'event' => 'submitted', 'at' => 1764321300, 'actor' => 0, 'note' => '' ) ), 'MAPP-2026-' . $id );
}

$typo_changing = 'A record was being changed at that moment and was left as it is. Run the erasure again.';
$typo_removed  = 'The address is also stored on a removed record that another account holds, and was left there.';

// A record held by another account, stored at the person's address by mistake, that an Administrator corrects to the
// holder's own address in the moment before the eraser takes the record's lock: the corrected address stays.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 30, 'q.holder@example.org', 'Q Holder' );
$q_pid = mentor( 'mntQHOLDER000000A', 30, 'p.typo@example.org', 'Q Holder' );
wpcpm_test_typo_application( 907 );
$GLOBALS['q_fix']            = null;
$GLOBALS['fired']            = array();
$GLOBALS['before_sreg_lock'] = array(
	WPCPM_Mentor_Records::LOCK_PREFIX . 'mntQHOLDER000000A',
	static function () use ( $q_pid ) {
		$GLOBALS['q_fix'] = WPCPM_Mentor_Records::patch( $q_pid, array( 'email' => 'q.holder@example.org' ), 7, 'manager' );
	},
);
$q_call                      = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$GLOBALS['before_sreg_lock'] = null;

ck(
	'a mentor record another account holds, corrected to that account\'s own address in the moment before the eraser takes its lock, keeps the corrected address: nothing is taken off it, nothing is announced but the correction, nothing is said, and the person\'s application is erased',
	array( $GLOBALS['q_fix'], WPCPM_Mentor_Records::get( $q_pid )['email'], count( array_filter( $GLOBALS['fired'], static function ( $hook ) { return 'wpcpm_mentor_rec_changed' === $hook; } ) ), $q_call['messages'], isset( $GLOBALS['posts'][907] ) ),
	array( array( 'email' => array( 'from' => 'p.typo@example.org', 'to' => 'q.holder@example.org' ) ), 'q.holder@example.org', 1, array(), false )
);

// Removed in that moment: the removed sentence, the address left, retained and done.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 32, 's.holder@example.org', 'S Holder' );
$s_pid                       = mentor( 'mntSHOLDER000000A', 32, 'p.typo@example.org', 'S Holder' );
$GLOBALS['before_sreg_lock'] = array( WPCPM_Mentor_Records::LOCK_PREFIX . 'mntSHOLDER000000A', static function () { WPCPM_Mentor_Records::remove( 'mntSHOLDER000000A' ); } );
$s_call                      = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$GLOBALS['before_sreg_lock'] = null;

ck( 'a mentor record another account holds that is removed in the moment before the eraser takes its lock keeps its address, and the call says so, retained and done', array( $s_call['messages'], $s_call['items_retained'], $s_call['done'], WPCPM_Mentor_Records::get( $s_pid )['email'] ), array( array( $typo_removed ), true, true, 'p.typo@example.org' ) );

// The record's lock held by another request: retained, the call again, and the application of the address waits.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 33, 't.holder@example.org', 'T Holder' );
$t_pid = mentor( 'mntTHOLDER000000A', 33, 'p.typo@example.org', 'T Holder' );
wpcpm_test_typo_application( 908 );
$t_lock  = WPCPM_Mentor_Records::LOCK_PREFIX . 'mntTHOLDER000000A';
$t_token = WPCPM_Lock::take( $t_lock, 30 );
$t_first = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$t_held  = array( WPCPM_Mentor_Records::get( $t_pid )['email'], isset( $GLOBALS['posts'][908] ), wpcpm_test_marks( $t_pid ) );
WPCPM_Lock::release( $t_lock, $t_token );
$t_next = WPCPM_People_Privacy::erase( 'p.typo@example.org' );

ck(
	'a mentor record another account holds whose lock is held: the address stays, the being-changed sentence is said and the application waits; once the lock is let go the next call takes the address off and erases the application',
	array( $t_first['messages'], $t_first['items_retained'], $t_held, $t_next['items_removed'], $t_next['items_retained'], WPCPM_Mentor_Records::get( $t_pid )['email'], isset( $GLOBALS['posts'][908] ), wpcpm_test_marks( $t_pid ) ),
	array( array( $typo_changing ), true, array( 'p.typo@example.org', true, array() ), true, false, '', false, array() )
);

// The history row refused, the address write refused, and the row and the put-back of the address both refused.
foreach ( array( 'row' => 'the history row refused', 'write' => 'the address write refused', 'both' => 'the history row and the put-back of the address refused' ) as $how => $what ) {
	$w = wpcpm_test_eraser_world();
	wpcpm_test_user( 34, 'u.holder@example.org', 'U Holder' );
	$u_pid = mentor( 'mntUHOLDER000000A', 34, 'p.typo@example.org', 'U Holder' );
	wpcpm_test_typo_application( 909 );
	$GLOBALS['fired'] = array();

	if ( 'write' === $how ) {
		$GLOBALS['refuse_calls'] = array( 'update_post_meta ' . $u_pid . ' ' . WPCPM_Mentor_Records::META_EMAIL );
	} else {
		$GLOBALS['sweep'] = array(
			'armed' => true,
			'mode'  => 'call',
			'at'    => 'wp_insert_post ',
			'log'   => array(),
			'call'  => static function () use ( $how, $u_pid ) {
				if ( 'both' === $how ) {
					$GLOBALS['refuse_calls'] = array( 'update_post_meta ' . $u_pid . ' ' . WPCPM_Mentor_Records::META_EMAIL );
				}

				$GLOBALS['refuse_now'] = true;
			},
		);
	}

	$u_call                  = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
	$GLOBALS['sweep']        = null;
	$GLOBALS['refuse_calls'] = array();
	$u_fired                 = count( array_filter( $GLOBALS['fired'], static function ( $hook ) { return 'wpcpm_mentor_rec_changed' === $hook; } ) );

	ck(
		'a mentor record another account holds, ' . $what . ': the being-changed sentence, the application of the address waits, the address is as the database holds it, and the change is announced only when it stayed',
		array( $u_call['messages'], isset( $GLOBALS['posts'][909] ), WPCPM_Mentor_Records::get( $u_pid )['email'], $u_fired ),
		array( array( $typo_changing ), true, 'both' === $how ? '' : 'p.typo@example.org', 'both' === $how ? 1 : 0 )
	);
}

// A record another account holds that carries this erasure's mark is the erasure's to erase whole: its store's history
// row and the put-back of its address both refused, the mark stays and the call says to run it again.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 37, 'y.holder@example.org', 'Y Holder' );
$y_pid = mentor( 'mntYHOLDER000000A', 37, 'p.typo@example.org', 'Y Holder' );
wpcpm_test_typo_application( 910 );
$GLOBALS['pmeta'][ $y_pid ]['_wpcpm_erasing'] = array( wp_hash( 'p.typo@example.org' ) );
$GLOBALS['sweep']                             = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_insert_post ',
	'log'   => array(),
	'call'  => static function () use ( $y_pid ) {
		$GLOBALS['refuse_calls'] = array( 'update_post_meta ' . $y_pid . ' ' . WPCPM_Mentor_Records::META_EMAIL );
		$GLOBALS['refuse_now']   = true;
	},
);
$y_call                  = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$GLOBALS['sweep']        = null;
$GLOBALS['refuse_calls'] = array();

ck(
	'a mentor record another account holds that carries this erasure\'s mark, its store\'s history row and the put-back of its address refused, keeps the mark, and the call says to run the erasure again',
	array( $y_call['messages'], $y_call['items_retained'], wpcpm_test_marks( $y_pid ), isset( $GLOBALS['posts'][910] ) ),
	array( array( $typo_changing ), true, array( wp_hash( 'p.typo@example.org' ) ), true )
);

// The address blanked by another request in the moment before the eraser takes the record's lock: nothing to take off,
// nothing removed, nothing retained.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 35, 'v.holder@example.org', 'V Holder' );
$v_pid                       = mentor( 'mntVHOLDER000000A', 35, 'p.typo@example.org', 'V Holder' );
$GLOBALS['before_sreg_lock'] = array( WPCPM_Mentor_Records::LOCK_PREFIX . 'mntVHOLDER000000A', static function () use ( $v_pid ) { update_post_meta( $v_pid, WPCPM_Mentor_Records::META_EMAIL, '' ); } );
$v_call                      = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$GLOBALS['before_sreg_lock'] = null;

ck( 'a mentor record another account holds whose address was blanked by another request in that moment: nothing removed and nothing retained', array( $v_call['items_removed'], $v_call['items_retained'] ), array( false, false ) );

// The same, the record carrying this erasure's mark from the call before: it is the erasure's, so it is erased whole
// whatever its address reads, and the mark goes in that call.
$w = wpcpm_test_eraser_world();
wpcpm_test_user( 36, 'w.holder@example.org', 'W Holder' );
$w_pid = mentor( 'mntWHOLDER000000A', 36, 'p.typo@example.org', 'W Holder' );
$GLOBALS['pmeta'][ $w_pid ]['_wpcpm_erasing'] = array( wp_hash( 'p.typo@example.org' ) );
$GLOBALS['before_sreg_lock']                  = array( WPCPM_Mentor_Records::LOCK_PREFIX . 'mntWHOLDER000000A', static function () use ( $w_pid ) { update_post_meta( $w_pid, WPCPM_Mentor_Records::META_EMAIL, '' ); } );
$w_call                                       = WPCPM_People_Privacy::erase( 'p.typo@example.org' );
$GLOBALS['before_sreg_lock']                  = null;

ck(
	'a mentor record another account holds that carries this erasure\'s mark and whose address was blanked by another request in that moment is still erased whole, and loses the mark in that call: nothing retained',
	array( $w_call['items_removed'], $w_call['items_retained'], $w_call['done'], WPCPM_Mentor_Records::get( $w_pid )['name'], wpcpm_test_marks( $w_pid ), WPCPM_People_Privacy::erasing( $w_pid ) ),
	array( true, false, true, 'Erased', array(), false )
);

// An enrollment the person's own account holds, stored at another address of theirs, keeps its mark when the first
// erasure met a held files lock and the next met the person's lock held: its row's new file is not listed meanwhile.
$w       = wpcpm_test_eraser_world();
$own_key = 'enrOWNOTHER00000A';
wpcpm_test_user( 31, 'own.a@example.org', 'Own A' );
$own_pid = enroll( $own_key, 31, 'own.a.old@example.org', 'Own A', array( 'state' => 'enrolled' ) );
wpcpm_test_attachment( 98931, 0, '2026/12/own-a.png' );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array(
	'attOWNOTHER0000001' => array( 'row' => $own_key, 'column' => 'Final report', 'stored' => array( 'airtable' => 'attOWNOTHER0000001', 'attachment' => 98931, 'name' => 'own.png' ) ),
);

$own_files  = WPCPM_Lock::take( WPCPM_People_Files::LOCK, 120 );
$own_first  = WPCPM_People_Privacy::erase( 'own.a@example.org' );
WPCPM_Lock::release( WPCPM_People_Files::LOCK, $own_files );
$own_marked = wpcpm_test_marks( $own_pid ) !== array();

$own_person = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 31 ), 120 );
$own_second = WPCPM_People_Privacy::erase( 'own.a@example.org' );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 31 ), $own_person );
$own_kept   = wpcpm_test_marks( $own_pid ) !== array();
$own_held   = WPCPM_People_Privacy::erased_rows( array( $own_key ) );
$own_listed = WPCPM_People_Files::list_page( wpcpm_test_pdf_page( $own_key, 'attOWNOTHER0000002' ) );
$own_third  = WPCPM_People_Privacy::erase( 'own.a@example.org' );

ck(
	'an enrollment of the person\'s own account, stored at another address of theirs, keeps its mark through an erasure that meets the person\'s lock held: its row stays held and a new file of it is not listed; a free erasure finishes it',
	array( $own_first['items_retained'], $own_marked, $own_kept, $own_held, $own_listed, WPCPM_People_Privacy::is_erased( WPCPM_Enrollments::get( $own_pid ) ), wpcpm_test_marks( $own_pid ), null !== get_post( 98931 ), $own_third['done'] ),
	array( true, true, true, array( $own_key ), 0, true, array(), false, true )
);

// A record whose store began its erase, its address changed meanwhile past every writer: it is still the erasure's,
// so the next erasure finishes it and takes the mark off.
$w          = wpcpm_test_eraser_world();
$begun_pid  = enroll( 'enrBEGUN00000000A', 0, 'begun.old@example.org', 'Begun Old', array( 'state' => 'enrolled' ) );
$begun_stop = wpcpm_test_kill_at( 'begun.old@example.org', 'update_post_meta ' . $begun_pid . ' ' . WPCPM_Enrollments::FIELDS['email'] );
$begun_was  = WPCPM_Enrollments::get( $begun_pid )['name'];
$GLOBALS['pmeta'][ $begun_pid ][ WPCPM_Enrollments::FIELDS['email'] ] = array( 'begun.new@example.org' );
unset( $GLOBALS['meta_copy'][ $begun_pid ] );
$begun_call = WPCPM_People_Privacy::erase( 'begun.old@example.org' );

ck(
	'a record whose store began to erase it and whose address is changed meanwhile past every writer is finished by the next erasure, which takes the mark off',
	array( $begun_stop, $begun_was, $begun_call, wpcpm_test_is_erased( WPCPM_Enrollments::get( $begun_pid ) ), WPCPM_Enrollments::get( $begun_pid )['email'], wpcpm_test_marks( $begun_pid ) ),
	array( true, 'Erased', $done_clean, true, '', array() )
);

echo "\n=== A mentor's notes and calls about a student ===\n";

/** A post of the notes' or the calls' store, made as the stores make one: its fields and its meta rows, a row each. */
/** The nth item of a list, or an empty item. */
function wpcpm_test_nth( array $items, $n ) {
	return isset( $items[ $n ] ) ? $items[ $n ] : item_of( array(), '' );
}

function wpcpm_test_trace_post( $id, $type, $status, $author, $title, $content, $date_gmt, array $meta ) {
	$post                 = new WP_Post();
	$post->ID             = $id;
	$post->post_type      = $type;
	$post->post_status    = $status;
	$post->post_author    = (string) $author;
	$post->post_title     = $title;
	$post->post_content   = $content;
	$post->post_date_gmt  = $date_gmt;
	$post->post_date      = $date_gmt;
	$GLOBALS['posts'][ $id ] = $post;

	foreach ( $meta as $key => $rows ) {
		$GLOBALS['pmeta'][ $id ][ $key ] = array_map( 'wpcpm_test_as_meta', (array) $rows );
	}
}

/**
 * The eraser's world with the mentoring of the person added: three notes (one about the person alone, one a group
 * session's about them and another student, one Need help? note of their account), a call of their account, a
 * session of mentor 61 with two attendees and a cancelled call of the enrollment held by the address alone.
 */
function wpcpm_test_traces_world() {
	global $e1, $e2;

	wpcpm_test_eraser_world();

	$other = 'enrSITE0000000003';
	$note  = WPCPM_Mentor_Notes::class;
	$call  = WPCPM_Mentor_Calls::class;
	$day   = static function ( $text ) {
		return (string) strtotime( $text . ' UTC' );
	};

	wpcpm_test_trace_post( 801, $note::POST_TYPE, 'private', 61, 'Note on Źdźbło Łąkowe - 2026-12-01 08:00', 'Spoke about the first patch', '2026-12-01 08:00:00', array( $note::META_STUDENT => $e1, $note::META_STUDENT_NAME => 'Źdźbło Łąkowe', $note::META_AUDIENCE => $note::AUDIENCE_MENTOR ) );
	wpcpm_test_trace_post( 802, $note::POST_TYPE, 'private', 61, 'Group session note, 2 students - 2026-12-02 09:00', 'The group worked through the editor together', '2026-12-02 09:00:00', array( $note::META_STUDENT => array( $e1, $other ), $note::META_SESSION => 702, $note::META_AUDIENCE => $note::AUDIENCE_MENTOR ) );
	wpcpm_test_trace_post( 803, $note::POST_TYPE, 'private', 51, 'Need help? - 2026-12-03 10:00', 'Stuck on the Query Loop block', '2026-12-03 10:00:00', array( $note::META_STUDENT => $e1, $note::META_SOURCE => $note::SOURCE_NEED_HELP, $note::META_AUDIENCE => $note::AUDIENCE_MENTOR ) );
	wpcpm_test_trace_post( 701, $call::POST_TYPE, 'private', 51, 'Call with Źdźbło Łąkowe - 2026-12-05 10:00', 'Pytanie o blok', '2026-12-04 12:00:00', array( $call::META_START => $day( '2026-12-05 10:00:00' ), $call::META_END => $day( '2026-12-05 10:30:00' ), $call::META_MENTOR => 61, $call::META_STUDENT => 51, $call::META_RECORD => $e1, $call::META_NAME => 'Źdźbło Łąkowe', $call::META_ZONE => 'Europe/Warsaw' ) );
	wpcpm_test_trace_post( 702, $call::POST_TYPE, 'private', 61, 'Group session - 2026-12-09 16:00', 'Open questions about patterns', '2026-12-06 12:00:00', array( $call::META_START => $day( '2026-12-09 16:00:00' ), $call::META_END => $day( '2026-12-09 17:00:00' ), $call::META_MENTOR => 61, $call::META_STUDENT => array( 51, 53 ), $call::META_RECORD => array( $e1, $other ), $call::META_CAPACITY => 4, $call::META_ZONE => 'Europe/Warsaw' ) );
	wpcpm_test_trace_post( 703, $call::POST_TYPE, 'trash', 0, 'Call with Pădure Înaltă - 2026-12-11 11:00', 'Anulowane spotkanie', '2026-12-07 12:00:00', array( $call::META_START => $day( '2026-12-11 11:00:00' ), $call::META_END => $day( '2026-12-11 11:30:00' ), $call::META_MENTOR => 61, $call::META_RECORD => $e2, $call::META_NAME => 'Pădure Înaltă', $call::META_ZONE => 'Europe/Bucharest' ) );

	$GLOBALS['calls']   = array();
	$GLOBALS['queries'] = array();
	$GLOBALS['lookups'] = array();
	$GLOBALS['fired']   = array();
}

/** What the three notes and the three calls hold now: each post's own meta rows, or null for one that is gone. */
function wpcpm_test_traces_now() {
	$out = array();

	foreach ( array( 801, 802, 803, 701, 702, 703 ) as $id ) {
		$out[ $id ] = isset( $GLOBALS['posts'][ $id ] ) ? serialize( array( $GLOBALS['posts'][ $id ], isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array() ) ) : null;
	}

	return $out;
}

$other_key = 'enrSITE0000000003';
$notes_all = 'wpcpm-people-mentor-notes';
$calls_all = 'wpcpm-people-calls';

// With the setting off the class hooks the same two filters, and the record is reached as with it on.
wpcpm_test_traces_world();
$GLOBALS['filters'] = array();
$GLOBALS['hooks']   = array();
WPCPM_People::$on   = false;
WPCPM_People_Privacy::init();

ck( 'the setting off: init() hooks the same two filters and nothing more', array( $GLOBALS['filters'], $GLOBALS['hooks'] ), array( array( array( 'wp_privacy_personal_data_exporters', array( 'WPCPM_People_Privacy', 'register_exporter' ) ), array( 'wp_privacy_personal_data_erasers', array( 'WPCPM_People_Privacy', 'register_eraser' ) ) ), array() ) );

$off_export = export_all( ' zdzblo@example.org ' )['items'];
WPCPM_People::$on = true;
$on_export  = export_all( ' zdzblo@example.org ' )['items'];

ck( 'the setting off: the export is the same as with it on, and holds the mentoring', array( $off_export === $on_export, count( of_group( $on_export, $notes_all ) ), count( of_group( $on_export, $calls_all ) ) ), array( true, 2, 3 ) );

echo "\n--- the export ---\n";

wpcpm_test_traces_world();
$items = export_all( ' zdzblo@example.org ' )['items'];
$ids   = array_column( $items, 'item_id' );
$notes = of_group( $items, $notes_all );
$calls = of_group( $items, $calls_all );
$tail  = array_slice( $items, -5 );

ck( 'after the registrations, the notes and then the calls, in that order, each item once', array( array_column( $tail, 'item_id' ), count( array_unique( $ids ) ) === count( $ids ) ), array( array( $notes_all . '-801', $notes_all . '-802', $calls_all . '-701', $calls_all . '-702', $calls_all . '-703' ), true ) );
ck( 'the groups are called by their words', array( wpcpm_test_nth( $notes, 0 )['group_label'], wpcpm_test_nth( $calls, 0 )['group_label'] ), array( 'Mentors\' notes', 'Calls with a mentor' ) );
ck( 'the notes: 801 and 802 and not the Need help? note 803, each about the enrollment, oldest first', array_column( $notes, 'item_id' ), array( 'wpcpm-people-mentor-notes-801', 'wpcpm-people-mentor-notes-802' ) );
ck( 'a note is its enrollment, the day it was written (UTC) and its words, without its author', lines( wpcpm_test_nth( $notes, 0 ) ), array( 'About: enrSITE0000000001', 'Written on: 2026-12-01 08:00 UTC', 'Note: Spoke about the first patch' ) );
ck( 'a group session\'s note says the person\'s key alone, never the other student\'s', lines( wpcpm_test_nth( $notes, 1 ) ), array( 'About: enrSITE0000000001', 'Written on: 2026-12-02 09:00 UTC', 'Note: The group worked through the editor together' ) );
ck( 'the calls: 701, 702 and 703, soonest first', array_column( $calls, 'item_id' ), array( 'wpcpm-people-calls-701', 'wpcpm-people-calls-702', 'wpcpm-people-calls-703' ) );
ck( 'a call: its kind, its time (UTC), the zone and the topic of the student who booked it, booked', lines( wpcpm_test_nth( $calls, 0 ) ), array( 'Kind: Call', 'Starts: 2026-12-05 10:00 UTC', 'Ends: 2026-12-05 10:30 UTC', 'Time zone: Europe/Warsaw', 'Topic: Pytanie o blok', 'State: Booked' ) );
ck( 'a group session: its kind and its time, no zone and no topic, which are its mentor\'s and the others\'', lines( wpcpm_test_nth( $calls, 1 ) ), array( 'Kind: Group session', 'Starts: 2026-12-09 16:00 UTC', 'Ends: 2026-12-09 17:00 UTC', 'State: Booked' ) );
ck( 'a call in the trash is canceled', lines( wpcpm_test_nth( $calls, 2 ) ), array( 'Kind: Call', 'Starts: 2026-12-11 11:00 UTC', 'Ends: 2026-12-11 11:30 UTC', 'Time zone: Europe/Bucharest', 'Topic: Anulowane spotkanie', 'State: Canceled' ) );
ck( 'nobody else is in the answer: no other student\'s key, no account, no mentor, no name of anybody', array( held( array_merge( $notes, $calls ), array( $other_key, 'enrSITE0000000003', 'Źdźbło', 'Pădure', 'Need help', 'Query Loop', 'Student Three', 'mentor.e@example.org', 'Mentor E' ) ) ), array( array() ) );
ck( 'every value of them is escaped for the page', array_filter( array_merge( $notes, $calls ), static function ( $item ) { foreach ( $item['data'] as $row ) { if ( esc_html( $row['value'] ) !== $row['value'] ) { return true; } } return false; } ), array() );

// A value the page would read as a tag is escaped, and an empty one has no line.
$GLOBALS['posts'][801]->post_content = 'Said "hello" & <b>left</b>';
$escaped                             = lines( wpcpm_test_nth( of_group( export_all( 'zdzblo@example.org' )['items'], $notes_all ), 0 ) );

ck( 'a note\'s words are stored as WordPress stores them and given as typed, escaped once', isset( $escaped[2] ) ? $escaped[2] : null, 'Note: Said &quot;hello&quot; &amp; &lt;b&gt;left&lt;/b&gt;' );

wpcpm_test_traces_world();
$GLOBALS['pmeta'][701][ WPCPM_Mentor_Calls::META_ZONE ] = array( '' );
$empty = lines( wpcpm_test_nth( of_group( export_all( 'zdzblo@example.org' )['items'], $calls_all ), 0 ) );

ck( 'an empty value is left out', $empty, array( 'Kind: Call', 'Starts: 2026-12-05 10:00 UTC', 'Ends: 2026-12-05 10:30 UTC', 'Topic: Pytanie o blok', 'State: Booked' ) );

// A look-alike key of another student is not the person's, whatever the database finds.
wpcpm_test_traces_world();
wpcpm_test_trace_post( 811, WPCPM_Mentor_Notes::POST_TYPE, 'private', 61, 'Note on Student C', 'About a look-alike key', '2026-12-04 08:00:00', array( WPCPM_Mentor_Notes::META_STUDENT => strtoupper( $e1 ) ) );
wpcpm_test_trace_post( 812, WPCPM_Mentor_Notes::POST_TYPE, 'private', 61, 'Note on the person, with a space', 'Held with a space in its key', '2026-12-04 09:00:00', array( WPCPM_Mentor_Notes::META_STUDENT => $e1 . '  ' ) );
wpcpm_test_trace_post( 813, WPCPM_Mentor_Notes::POST_TYPE, 'draft', 61, 'A draft', 'Not at private', '2026-12-04 10:00:00', array( WPCPM_Mentor_Notes::META_STUDENT => $e1 ) );
$exact = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $notes_all ), 'item_id' );

ck( 'a key is compared exactly after trim(): one in another letter case is not theirs, one with spaces at its end is, one at no private status is not', $exact, array( $notes_all . '-801', $notes_all . '-802', $notes_all . '-812' ) );

// The export reads and writes nothing.
wpcpm_test_traces_world();
$world_before = wpcpm_test_world();
export_all( 'zdzblo@example.org' );

ck( 'the export writes nothing and fires nothing', array( wpcpm_test_world() === $world_before, writes(), $GLOBALS['fired'] ), array( true, array(), array() ) );

// A person with no enrollment and no account reads no notes and no calls.
$GLOBALS['queries'] = array();
export_all( 'nobody.at.all@example.org' );
$mentoring_reads = array_filter( $GLOBALS['queries'], static function ( $args ) { return in_array( isset( $args['post_type'] ) ? $args['post_type'] : '', array( WPCPM_Mentor_Notes::POST_TYPE, WPCPM_Mentor_Calls::POST_TYPE ), true ); } );

ck( 'an address the site holds nothing for reads neither store', count( $mentoring_reads ), 0 );

// The mentoring is paged in with the rest.
wpcpm_test_traces_world();

for ( $i = 0; $i < 52; ++$i ) {
	wpcpm_test_trace_post( 900 + $i, WPCPM_Mentor_Notes::POST_TYPE, 'private', 61, 'Note ' . $i, 'Paged ' . $i, '2026-11-' . sprintf( '%02d', 1 + ( $i % 28 ) ) . ' 08:00:00', array( WPCPM_Mentor_Notes::META_STUDENT => $e1 ) );
}

$paged = array();
$more  = true;

for ( $page = 1; $more && $page < 10; ++$page ) {
	$answer = WPCPM_People_Privacy::export( 'zdzblo@example.org', $page );
	$paged  = array_merge( $paged, array_column( $answer['data'], 'item_id' ) );
	$more   = ! $answer['done'];
}

ck( 'fifty-four notes and three calls are paged with the rest, each item once and none left out', array( count( array_unique( $paged ) ), count( array_filter( $paged, static function ( $id ) { return 0 === strpos( $id, 'wpcpm-people-mentor-notes-' ); } ) ), count( array_filter( $paged, static function ( $id ) { return 0 === strpos( $id, 'wpcpm-people-calls-' ); } ) ) ), array( count( $paged ), 54, 3 ) );

echo "\n--- the erasure, in site mode ---\n";

wpcpm_test_traces_world();
$kept_802_before = array( serialize( $GLOBALS['posts'][802] ), $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_SESSION ] );
$answer          = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the answer: items removed, none retained, no message, done', $answer, array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
ck( 'the notes about the person alone are deleted for good, the Need help? note too, with their meta', array( isset( $GLOBALS['posts'][801] ), isset( $GLOBALS['pmeta'][801] ), isset( $GLOBALS['posts'][803] ), isset( $GLOBALS['pmeta'][803] ) ), array( false, false, false, false ) );
ck( 'a group session\'s note is kept, with its words, and about the other student alone', array( isset( $GLOBALS['posts'][802] ), $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_STUDENT ], $GLOBALS['posts'][802]->post_content, serialize( $GLOBALS['posts'][802] ) === $kept_802_before[0], $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_SESSION ] === $kept_802_before[1] ), array( true, array( $other_key ), 'The group worked through the editor together', true, true ) );
ck( 'the call of the account and the cancelled one are deleted for good, with their meta', array( isset( $GLOBALS['posts'][701] ), isset( $GLOBALS['pmeta'][701] ), isset( $GLOBALS['posts'][703] ), isset( $GLOBALS['pmeta'][703] ) ), array( false, false, false, false ) );
ck( 'the session is kept for the other attendee: his account and his key, and nobody else\'s', array( isset( $GLOBALS['posts'][702] ), WPCPM_Mentor_Calls::attendees( 702 ), WPCPM_Mentor_Calls::attendee_records( 702 ), WPCPM_Mentor_Calls::capacity( 702 ), $GLOBALS['posts'][702]->post_content ), array( true, array( 53 ), array( $other_key ), 4, 'Open questions about patterns' ) );

$left = array();

foreach ( array( 'Źdźbło', 'Pytanie o blok', 'Spoke about the first patch', 'Stuck on the Query Loop block', 'Anulowane spotkanie', 'Pădure Înaltă' ) as $marker ) {
	$places = wpcpm_test_where( $marker );

	if ( array() !== $places ) {
		$left[ $marker ] = $places;
	}
}

ck( 'no post and no meta row of any store holds what the person said or was called', array_keys( $left ), array() );

$mentoring_world = wpcpm_test_world();
$GLOBALS['calls'] = array();
$second          = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a second call finds nothing: nothing removed, retained or said, done', $second, array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
ck( 'and writes nothing, so every store is as the first call left it', array( writes(), wpcpm_test_world() === $mentoring_world ), array( array(), true ) );

echo "\n--- the same with the setting off ---\n";

wpcpm_test_traces_world();
$on_state  = null;
WPCPM_People::$on = true;
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$on_state  = wpcpm_test_traces_now();
wpcpm_test_traces_world();
WPCPM_People::$on = false;
$off_erase = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
WPCPM_People::$on = true;

ck( 'with the setting off the notes and calls go the same way', wpcpm_test_traces_now() === $on_state, true );
ck( 'and the answer adds its one sentence about Airtable and nothing about the mentoring', array( $off_erase['items_removed'], count( $off_erase['messages'] ) ), array( true, 1 ) );

echo "\n--- a booking lock held ---\n";

wpcpm_test_traces_world();
$lock_ok = WPCPM_Mentor_Calls::lock_for( 61 );
$before  = wpcpm_test_traces_now();
$enr_was = serialize( array( $GLOBALS['posts'][ $p1 ], $GLOBALS['pmeta'][ $p1 ] ) );
$held    = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the mentor\'s booking lock was taken for the test', $lock_ok, true );
ck( 'the lock held: the enrollment is retained with the one sentence that a record was being changed, done', array( $held['items_retained'], $held['messages'], $held['done'] ), array( true, array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ), true ) );
ck( 'its notes and its calls are untouched, the session whole, the enrollment not erased', array( wpcpm_test_traces_now() === $before, WPCPM_Enrollments::get( $p1 )['name'] ), array( true, 'Źdźbło Łąkowe' ) );

WPCPM_Mentor_Calls::unlock_for( 61 );
$after = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call, the lock let go, erases them: the notes and calls of the person, the enrollment itself', array( $after['items_retained'], isset( $GLOBALS['posts'][801] ), isset( $GLOBALS['posts'][701] ), isset( $GLOBALS['posts'][703] ), $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_STUDENT ], WPCPM_Mentor_Calls::attendees( 702 ), WPCPM_Enrollments::get( $p1 )['name'] ), array( false, false, false, false, array( $other_key ), array( 53 ), 'Erased' ) );
ck( 'and the booking lock is let go again', get_option( 'wpcpm_call_lock_61', 'none' ), 'none' );

echo "\n--- the locks of the erasure ---\n";

wpcpm_test_traces_world();
$taken = array();
$GLOBALS['query_hook'] = static function ( $args ) use ( &$taken ) {
	if ( WPCPM_Mentor_Notes::POST_TYPE === ( $args['post_type'] ?? '' ) || WPCPM_Mentor_Calls::POST_TYPE === ( $args['post_type'] ?? '' ) ) {
		$taken[] = false !== get_option( 'wpcpm_call_lock_61' );
	}
};
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['query_hook'] = null;

ck( 'the erasure takes the mentor\'s lock before it reads the notes to delete, and lets it go after every delete', array( in_array( true, $taken, true ), get_option( 'wpcpm_call_lock_61', 'none' ) ), array( true, 'none' ) );

// A call another request changed after the first read is read again under the lock, past this request's copy.
wpcpm_test_traces_world();
$changed = false;
$GLOBALS['query_hook'] = static function ( $args ) use ( &$changed ) {
	if ( ! $changed && WPCPM_Mentor_Notes::POST_TYPE === ( $args['post_type'] ?? '' ) ) {
		$changed                      = true;
		$GLOBALS['post_copy'][701]    = clone $GLOBALS['posts'][701];
		$GLOBALS['posts'][701]->post_status = 'draft';
	}
};
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['query_hook'] = null;
$GLOBALS['post_copy']  = array();

ck( 'a call another request took out of the statuses meanwhile is read again under the lock and left alone, the rest erased', array( isset( $GLOBALS['posts'][701] ), isset( $GLOBALS['posts'][703] ), WPCPM_Enrollments::get( $p1 )['name'] ), array( true, false, 'Erased' ) );

echo "\n--- a delete WordPress refuses ---\n";

wpcpm_test_traces_world();
$GLOBALS['refuse_calls'] = array( 'wp_delete_post 701 1' );
$refused                 = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a call WordPress will not delete leaves the enrollment for the next call, said once, and the lock is let go', array( $refused['items_retained'], $refused['messages'], WPCPM_Enrollments::get( $p1 )['name'], isset( $GLOBALS['posts'][701] ), get_option( 'wpcpm_call_lock_61', 'none' ) ), array( true, array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ), 'Źdźbło Łąkowe', true, 'none' ) );

$again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call finishes it', array( $again['items_retained'], isset( $GLOBALS['posts'][701] ), WPCPM_Enrollments::get( $p1 )['name'] ), array( false, false, 'Erased' ) );

echo "\n--- the account's own calls, booked under a key the person no longer holds ---\n";

wpcpm_test_traces_world();
wpcpm_test_trace_post( 721, WPCPM_Mentor_Calls::POST_TYPE, 'private', 51, 'Call with a former key', 'Booked under an older key', '2026-12-04 12:00:00', array( WPCPM_Mentor_Calls::META_START => (string) strtotime( '2026-12-12 10:00:00 UTC' ), WPCPM_Mentor_Calls::META_END => (string) strtotime( '2026-12-12 10:30:00 UTC' ), WPCPM_Mentor_Calls::META_MENTOR => 61, WPCPM_Mentor_Calls::META_STUDENT => 51, WPCPM_Mentor_Calls::META_RECORD => 'enrSITE00000FORMER' ) );
wpcpm_test_trace_post( 722, WPCPM_Mentor_Calls::POST_TYPE, 'private', 61, 'Group session - 2026-12-13 16:00', 'Another session', '2026-12-06 12:00:00', array( WPCPM_Mentor_Calls::META_START => (string) strtotime( '2026-12-13 16:00:00 UTC' ), WPCPM_Mentor_Calls::META_END => (string) strtotime( '2026-12-13 17:00:00 UTC' ), WPCPM_Mentor_Calls::META_MENTOR => 61, WPCPM_Mentor_Calls::META_STUDENT => array( 51, 53 ), WPCPM_Mentor_Calls::META_RECORD => array( 'enrSITE00000FORMER', $other_key ), WPCPM_Mentor_Calls::META_CAPACITY => 3 ) );
$exported = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $calls_all ), 'item_id' );

ck( 'the export holds a call the account is on though no key of the person is', array( in_array( $calls_all . '-721', $exported, true ), in_array( $calls_all . '-722', $exported, true ) ), array( true, true ) );

WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the erasure deletes the call and takes the account off the session, whose other attendee stays', array( isset( $GLOBALS['posts'][721] ), isset( $GLOBALS['posts'][722] ), WPCPM_Mentor_Calls::attendees( 722 ), WPCPM_Mentor_Calls::attendee_records( 722 ) ), array( false, true, array( 53 ), array( 'enrSITE00000FORMER', $other_key ) ) );

wpcpm_test_traces_world();
wpcpm_test_trace_post( 721, WPCPM_Mentor_Calls::POST_TYPE, 'private', 51, 'Call with a former key', 'Booked under an older key', '2026-12-04 12:00:00', array( WPCPM_Mentor_Calls::META_START => (string) strtotime( '2026-12-12 10:00:00 UTC' ), WPCPM_Mentor_Calls::META_END => (string) strtotime( '2026-12-12 10:30:00 UTC' ), WPCPM_Mentor_Calls::META_MENTOR => 62, WPCPM_Mentor_Calls::META_STUDENT => 51, WPCPM_Mentor_Calls::META_RECORD => 'enrSITE00000FORMER' ) );
WPCPM_Mentor_Calls::lock_for( 62 );
$held_account = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
WPCPM_Mentor_Calls::unlock_for( 62 );

ck( 'the lock of the account\'s call held: it is left, said once, and everything else of the person is erased', array( $held_account['items_retained'], $held_account['messages'], isset( $GLOBALS['posts'][721] ), isset( $GLOBALS['posts'][701] ), WPCPM_Enrollments::get( $p1 )['name'] ), array( true, array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ), true, false, 'Erased' ) );

$finish = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call deletes it', array( $finish['items_retained'], isset( $GLOBALS['posts'][721] ) ), array( false, false ) );

echo "\n--- a call booked or a session joined between the read and the lock ---\n";

$CT = WPCPM_Mentor_Calls::class;

// WordPress keeps a query's answer for the request: another request's write is not seen by a second read of the same
// query, so the read under the locks must leave its result out of that cache.
foreach ( array( false, true ) as $cached ) {
	wpcpm_test_traces_world();
	$GLOBALS['qcache']    = array();
	$GLOBALS['qcache_on'] = $cached;
	$GLOBALS['sweep']     = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'add_option wpcpm_call_lock_61',
		'log'   => array(),
		'call'  => static function () use ( $CT, $e1, $other_key ) {
			wpcpm_test_trace_post( 706, $CT::POST_TYPE, 'private', 61, 'Group session - 2026-12-21 16:00', 'A late session', '2026-12-08 12:00:00', array( $CT::META_START => '1797300000', $CT::META_END => '1797303600', $CT::META_MENTOR => 61, $CT::META_STUDENT => array( 53, 51 ), $CT::META_RECORD => array( $other_key, $e1 ), $CT::META_CAPACITY => 4 ) );
		},
	);
	$joined               = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$GLOBALS['sweep']     = null;
	$GLOBALS['qcache_on'] = false;

	ck( 'a session the person joined after the first read, with the query cache ' . ( $cached ? 'on' : 'off' ) . ': the person leaves it, its other attendee stays, nothing is left behind a done answer', array( $joined['done'], $joined['items_retained'], WPCPM_Enrollments::get( $p1 )['name'], WPCPM_Mentor_Calls::attendees( 706 ), WPCPM_Mentor_Calls::attendee_records( 706 ) ), array( true, false, 'Erased', array( 53 ), array( $other_key ) ) );
}

foreach ( array( false, true ) as $cached ) {
	wpcpm_test_traces_world();
	wpcpm_test_trace_post( 722, $CT::POST_TYPE, 'private', 61, 'Group session', 'Another session', '2026-12-06 12:00:00', array( $CT::META_START => '1797200000', $CT::META_END => '1797203600', $CT::META_MENTOR => 61, $CT::META_STUDENT => array( 51, 53 ), $CT::META_RECORD => array( 'enrSITE00000FORMER', $other_key ), $CT::META_CAPACITY => 3 ) );
	$GLOBALS['qcache']    = array();
	$GLOBALS['qcache_on'] = $cached;
	$locks_of_61          = 0;
	$GLOBALS['sweep']     = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'add_option wpcpm_call_lock_61',
		'log'   => array(),
		'call'  => static function () use ( $CT, &$locks_of_61 ) {
			// The third lock of this mentor is the account step's: another request books a call for the account then.
			if ( ++$locks_of_61 < 3 ) {
				$GLOBALS['sweep']['armed'] = true;

				return;
			}

			wpcpm_test_trace_post( 707, $CT::POST_TYPE, 'private', 51, 'Call with Źdźbło Łąkowe - 2026-12-22 10:00', 'A late question', '2026-12-08 12:00:00', array( $CT::META_START => '1797400000', $CT::META_END => '1797401800', $CT::META_MENTOR => 61, $CT::META_STUDENT => 51, $CT::META_NAME => 'Źdźbło Łąkowe' ) );
		},
	);
	$booked               = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$GLOBALS['sweep']     = null;
	$GLOBALS['qcache_on'] = false;

	ck( 'a call booked for the account after the account step\'s first read, with the query cache ' . ( $cached ? 'on' : 'off' ) . ': deleted for good, and nothing of the person is left behind a done answer', array( $locks_of_61, $booked['done'], $booked['items_retained'], isset( $GLOBALS['posts'][707] ), WPCPM_Mentor_Calls::attendees( 722 ) ), array( 3, true, false, false, array( 53 ) ) );
}

echo "\n--- a row WordPress will not delete from a session or a note ---\n";

foreach (
	array(
		'a session\'s record row'  => array( 'delete_post_meta 702 ' . $CT::META_RECORD, 702 ),
		'a session\'s account row' => array( 'delete_post_meta 702 ' . $CT::META_STUDENT, 702 ),
		'a group note\'s row'      => array( 'delete_post_meta 802 ' . WPCPM_Mentor_Notes::META_STUDENT, 802 ),
	) as $what => $case
) {
	wpcpm_test_traces_world();
	$GLOBALS['refuse_calls'] = array( $case[0] );
	$first                   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	$left_after_first        = array( WPCPM_Enrollments::get( $p1 )['name'], 702 === $case[1] ? array( WPCPM_Mentor_Calls::attendee_records( 702 ), WPCPM_Mentor_Calls::attendees( 702 ) ) : $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_STUDENT ], array() === $GLOBALS['refuse_calls'] );
	$next                    = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

	ck(
		'refused once, ' . $what . ': retained with the one sentence and done, the enrollment left whole; the next call finishes it',
		array( $first['items_retained'], $first['messages'], $first['done'], $left_after_first, $next['items_retained'], WPCPM_Enrollments::get( $p1 )['name'], 702 === $case[1] ? array( WPCPM_Mentor_Calls::attendee_records( 702 ), WPCPM_Mentor_Calls::attendees( 702 ) ) : $GLOBALS['pmeta'][802][ WPCPM_Mentor_Notes::META_STUDENT ] ),
		array(
			true,
			array( 'A record was being changed at that moment and was left as it is. Run the erasure again.' ),
			true,
			array(
				'Źdźbło Łąkowe',
				'a session\'s record row' === $what ? array( array( $e1, $other_key ), array( 53 ) ) : ( 'a session\'s account row' === $what ? array( array( $other_key ), array( 51, 53 ) ) : array( $e1, $other_key ) ),
				true,
			),
			false,
			'Erased',
			702 === $case[1] ? array( array( $other_key ), array( 53 ) ) : array( $other_key ),
		)
	);
}

// A call and a session of another account, whose key is the person's in capitals, are not the person's: the database finds
// them by the key, so only the exact one counts.
wpcpm_test_traces_world();
wpcpm_test_trace_post( 731, $CT::POST_TYPE, 'private', 54, 'Call with Student D', 'Topic of student D', '2026-12-04 12:00:00', array( $CT::META_START => '1796000000', $CT::META_END => '1796001800', $CT::META_MENTOR => 61, $CT::META_STUDENT => 54, $CT::META_RECORD => strtoupper( $e1 ), $CT::META_NAME => 'Student D' ) );
wpcpm_test_trace_post( 732, $CT::POST_TYPE, 'private', 61, 'Group session', 'Session topic', '2026-12-04 12:00:00', array( $CT::META_START => '1796100000', $CT::META_END => '1796103600', $CT::META_MENTOR => 61, $CT::META_STUDENT => array( 54, 53 ), $CT::META_RECORD => array( strtoupper( $e1 ), $other_key ), $CT::META_CAPACITY => 4 ) );
$look_ids    = array_column( export_all( 'zdzblo@example.org' )['items'], 'item_id' );
$look_before = array( wpcpm_test_post_now( 731 ), wpcpm_test_post_now( 732 ) );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a call and a session whose key is the person\'s in capitals are not in the export, and the erasure leaves them as they were', array( in_array( $calls_all . '-731', $look_ids, true ), in_array( $calls_all . '-732', $look_ids, true ), array( wpcpm_test_post_now( 731 ), wpcpm_test_post_now( 732 ) ) === $look_before, WPCPM_Enrollments::get( $p1 )['name'] ), array( false, false, true, 'Erased' ) );

echo "\n--- frozen ---\n";

wpcpm_test_traces_world();
$frozen_before              = wpcpm_test_world();
WPCPM_People_Freeze::$fresh = array( true );
$frozen_answer              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$read_mentoring             = array_filter( $GLOBALS['queries'], static function ( $args ) { return in_array( isset( $args['post_type'] ) ? $args['post_type'] : '', array( WPCPM_Mentor_Notes::POST_TYPE, WPCPM_Mentor_Calls::POST_TYPE ), true ); } );

ck( 'frozen: nothing removed, retained with the card line, done', array( $frozen_answer['items_removed'], $frozen_answer['items_retained'], $frozen_answer['done'], count( $frozen_answer['messages'] ) ), array( false, true, true, 1 ) );
ck( 'and neither store was read or written', array( count( $read_mentoring ), writes(), wpcpm_test_world() === $frozen_before ), array( 0, array(), true ) );

echo "\n=== A mentor's applications and a person's rows in a school's lists ===\n";

/** One mentor application, made the way its store keeps one: its answers, state, reference, address hash and history. */
function wpcpm_test_application( $id, $state, array $fields, $date, array $events, $reference = '', $hash = null ) {
	wpcpm_test_trace_post(
		$id,
		WPCPM_Mentor_Application::POST_TYPE,
		'private',
		0,
		(string) $fields['name'],
		'',
		$date,
		array(
			WPCPM_Mentor_Application::META_FIELDS    => array( $fields ),
			WPCPM_Mentor_Application::META_STATE     => $state,
			WPCPM_Mentor_Application::META_REFERENCE => $reference,
			WPCPM_Mentor_Application::META_EMAIL     => null === $hash ? WPCPM_Mentor_Application::email_hash( $fields['email'] ) : $hash,
			WPCPM_Mentor_Application::META_EVENT     => $events,
		)
	);
}

/** One row of a school's list, with every key the import and the creation keep, the plain ones over. */
function wpcpm_test_list_row( $line, $name, $email, array $over = array() ) {
	return array_merge(
		array(
			'line'           => $line,
			'name'           => $name,
			'email'          => $email,
			'email_key'      => strtolower( trim( $email ) ),
			'profile'        => 'https://profiles.wordpress.org/' . $line . '-row-example/',
			'handle'         => $line . '-row-example',
			'field_of_study' => 'Informatyka',
			'tutor'          => 'Tutor Nowak',
			'verdict'        => 'ok',
			'detail'         => array(),
			'manager_reason' => '',
			'state'          => 'created',
			'error'          => '',
			'refusal'        => '',
			'record_id'      => 'recLISTROW000000' . $line,
		),
		$over
	);
}

/** One import batch, made the way the import keeps one. */
function wpcpm_test_batch( $id, $state, array $rows, $institution = 'recSCH00000000001', $date = '2026-11-30 10:00:00', $changed_days_ago = null ) {
	wpcpm_test_trace_post(
		$id,
		WPCPM_Institution_Import::POST_TYPE,
		'private',
		9,
		'Import ' . $institution,
		'',
		$date,
		array(
			WPCPM_Institution_Import::META_INSTITUTION => $institution,
			WPCPM_Institution_Import::META_STATE       => $state,
			WPCPM_Institution_Import::META_ROWS        => array( $rows ),
			WPCPM_Institution_Import::META_VALUES      => array( array( 'status' => 'In Track A' ) ),
			WPCPM_Institution_Import::META_UNKNOWN     => array( array() ),
		)
	);

	// The list's last change: as production keeps it, the day it was made (nothing moves it), unless the call says how
	// long before the suite's clock it was.
	$GLOBALS['posts'][ $id ]->post_modified_gmt = null === $changed_days_ago ? $date : gmdate( 'Y-m-d H:i:s', $GLOBALS['suite_clock'] - (int) round( $changed_days_ago * DAY_IN_SECONDS ) );
}

/** A time the given days before the suite's clock, as a list's date is kept: "2026-12-02 11:00:00" (UTC). */
function wpcpm_test_ago( $days ) {
	return gmdate( 'Y-m-d H:i:00', $GLOBALS['suite_clock'] - (int) round( $days * DAY_IN_SECONDS ) );
}

/** The day of that time, as a sentence says it: "2026-12-02". */
function wpcpm_test_ago_day( $days ) {
	return substr( wpcpm_test_ago( $days ), 0, 10 );
}

/**
 * The eraser's world with the person's applications and the schools' lists added: application 901 of the address
 * (declined, with a note in its history), application 902 that the mentor record names (activated, sent from another
 * address), application 903 of somebody else, batch 42 done (the person's line 2, a resembling name on line 3),
 * batch 43 staged (the person's line 1, the address in capitals), and batch 44 blocked (the person's line 1 with no
 * address key).
 */
function wpcpm_test_lists_world() {
	global $pm1;

	wpcpm_test_eraser_world();

	$GLOBALS['pmeta'][ $pm1 ][ WPCPM_Mentor_Records::META_APPLICATION ] = array( '902' );

	$at = static function ( $text ) {
		return (int) strtotime( $text . ' UTC' );
	};

	wpcpm_test_application(
		901,
		'declined',
		array(
			'name'       => 'Źdźbło Łąkowe',
			'email'      => 'zdzblo@example.org',
			'profile'    => 'zdzblo-example',
			'country'    => 'Poland',
			'teacher'    => 'Yes',
			'gpl'        => true,
			'languages'  => array( 'Polish', 'English' ),
			'extra_note' => 'Tom & <b>Jerry</b>',
		),
		'2026-11-28 09:15:00',
		array(
			array( 'event' => 'submitted', 'at' => $at( '2026-11-28 09:15:00' ), 'actor' => 0, 'note' => '' ),
			array( 'event' => 'declined', 'at' => $at( '2026-11-29 10:30:00' ), 'actor' => 9, 'note' => 'Asked for a second look' ),
		),
		'MAPP-2026-0901'
	);
	wpcpm_test_application(
		902,
		'active',
		array(
			'name'      => 'Źdźbło Łąkowe',
			'email'     => 'zdzblo.mentor@example.org',
			'profile'   => 'zdzblo-mentor-example',
			'languages' => array( 'Polish' ),
		),
		'2026-09-02 08:00:00',
		array(
			array( 'event' => 'submitted', 'at' => $at( '2026-09-02 08:00:00' ), 'actor' => 0, 'note' => '' ),
			array( 'event' => 'activated', 'at' => $at( '2026-09-20 12:00:00' ), 'actor' => 9, 'note' => '' ),
		)
	);
	wpcpm_test_application(
		903,
		'new',
		array(
			'name'    => 'Lena Wolna',
			'email'   => 'lena.wolna@example.org',
			'profile' => 'lena-wolna-example',
			'country' => 'Poland',
		),
		'2026-12-01 07:00:00',
		array( array( 'event' => 'submitted', 'at' => $at( '2026-12-01 07:00:00' ), 'actor' => 0, 'note' => '' ) ),
		'MAPP-2026-0903'
	);

	wpcpm_test_batch(
		42,
		'done',
		array(
			wpcpm_test_list_row( 1, 'Mircea Vlad', 'mircea@example.org' ),
			wpcpm_test_list_row( 2, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'verdict' => 'near-name', 'state' => 'held', 'manager_reason' => 'mentor record', 'detail' => array( 'near' => 'Zdzisław Łąka' ), 'error' => 'Some error', 'refusal' => 'Some refusal', 'record_id' => '' ) ),
			wpcpm_test_list_row( 3, 'Pădure Înaltă', 'padure@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ),
			wpcpm_test_list_row( 4, 'Unrelated Student', 'unrelated@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdzbło Łąkowa' ) ) ),
		)
	);
	wpcpm_test_batch( 43, 'staged', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'ZDZBLO@example.org', array( 'email_key' => 'zdzblo@example.org', 'state' => 'pending' ) ) ), 'recSCH00000000001', wpcpm_test_ago( 5 ) );
	wpcpm_test_batch( 44, 'blocked', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', '  Zdzblo@Example.org ', array( 'email_key' => '', 'state' => 'blocked', 'refusal' => 'Blocked by the site' ) ), wpcpm_test_list_row( 2, 'Radu Pop', 'radu@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000009', '2026-12-03 12:00:00' );

	$GLOBALS['calls']   = array();
	$GLOBALS['queries'] = array();
	$GLOBALS['lookups'] = array();
	$GLOBALS['fired']   = array();
}

/** A post and its meta, as one value, or null for one that is gone. */
function wpcpm_test_post_now( $id ) {
	return isset( $GLOBALS['posts'][ $id ] ) ? serialize( array( $GLOBALS['posts'][ $id ], isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array() ) ) : null;
}

/** A batch's rows, as the import reads them. */
function wpcpm_test_rows_of( $id ) {
	return WPCPM_Institution_Import::batch( $id )['rows'];
}

$apps_all  = 'wpcpm-people-applications';
$hist_all  = 'wpcpm-people-application-history';
$lists_all = 'wpcpm-people-lists';
$wait_line = 'A record was being changed at that moment and was left as it is. Run the erasure again.';
$list_line = 'A school\'s list that holds this address has not finished importing, so it was left as it is. Run the erasure again once it has finished.';

/** The sentence for an enrollment a list still being made names: the enrollment's school and the day the list was made. */
function wpcpm_test_hold_line( $school, $made ) {
	return sprintf( 'This student\'s enrollment at %1$s was kept because a list of students made on %2$s still names it. Finish or remove that list, then erase this person\'s data again.', $school, $made );
}

/** The sentence for a list that has not changed for more than seven days: its school and the day it was made. */
function wpcpm_test_stale_line( $school, $made ) {
	return sprintf( 'A list of students for %1$s made on %2$s has not changed for more than seven days. Names in it were not erased. Finish or remove that list.', $school, $made );
}

echo "\n--- the setting off ---\n";

wpcpm_test_lists_world();
$GLOBALS['filters'] = array();
$GLOBALS['hooks']   = array();
WPCPM_People::$on   = false;
WPCPM_People_Privacy::init();

ck( 'the setting off: init() hooks the same two filters and nothing more', array( $GLOBALS['filters'], $GLOBALS['hooks'] ), array( array( array( 'wp_privacy_personal_data_exporters', array( 'WPCPM_People_Privacy', 'register_exporter' ) ), array( 'wp_privacy_personal_data_erasers', array( 'WPCPM_People_Privacy', 'register_eraser' ) ) ), array() ) );

$off_export = export_all( ' zdzblo@example.org ' )['items'];
WPCPM_People::$on = true;
$on_export  = export_all( ' zdzblo@example.org ' )['items'];

ck( 'the setting off: the export is the same as with it on, and holds the applications and the lists', array( $off_export === $on_export, count( of_group( $on_export, $apps_all ) ), count( of_group( $on_export, $hist_all ) ), count( of_group( $on_export, $lists_all ) ) ), array( true, 2, 4, 3 ) );

echo "\n--- the export ---\n";

wpcpm_test_lists_world();
$items = export_all( ' zdzblo@example.org ' )['items'];
$ids   = array_column( $items, 'item_id' );
$apps  = of_group( $items, $apps_all );
$hist  = of_group( $items, $hist_all );
$lists = of_group( $items, $lists_all );
$tail  = array_slice( $ids, -9 );

ck( 'after the rest, the applications, then their history, then the lists, each item once', array( $tail, count( array_unique( $ids ) ) === count( $ids ) ), array( array( $apps_all . '-901', $apps_all . '-902', $hist_all . '-901-1', $hist_all . '-901-2', $hist_all . '-902-1', $hist_all . '-902-2', $lists_all . '-42-2', $lists_all . '-43-1', $lists_all . '-44-1' ), true ) );
ck( 'the three groups are called by their words', array( wpcpm_test_nth( $apps, 0 )['group_label'], wpcpm_test_nth( $hist, 0 )['group_label'], wpcpm_test_nth( $lists, 0 )['group_label'] ), array( 'Mentor applications', 'Mentor application history', 'Schools\' lists' ) );
ck( 'an application: its reference, the day it was sent (UTC), its state, then each answer under its question\'s words, a tick as Yes, a list joined, and an answer with no question under its key, escaped', lines( wpcpm_test_nth( $apps, 0 ) ), array(
	'Reference: MAPP-2026-0901',
	'Sent on: 2026-11-28 09:15 UTC',
	'State: Declined',
	'Full name: Źdźbło Łąkowe',
	'Email: zdzblo@example.org',
	'WordPress.org profile URL: zdzblo-example',
	'Country: Poland',
	'Are you a teacher from a WordPress Credits participating institution?: Yes',
	'Compliance declaration: Yes',
	'Languages: Polish, English',
	'extra_note: Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;',
) );
ck( 'the application a mentor record names, sent from another address: its derived reference, Activated', array_slice( lines( wpcpm_test_nth( $apps, 1 ) ), 0, 4 ), array( 'Reference: MAPP-2026-0902', 'Sent on: 2026-09-02 08:00 UTC', 'State: Activated', 'Full name: Źdźbło Łąkowe' ) );
ck( 'the history: one item for each event, with its reference, its time (UTC), the event as stored and its note', array( lines( wpcpm_test_nth( $hist, 0 ) ), lines( wpcpm_test_nth( $hist, 1 ) ), lines( wpcpm_test_nth( $hist, 3 ) ) ), array(
	array( 'Reference: MAPP-2026-0901', 'When: 2026-11-28 09:15 UTC', 'What: submitted' ),
	array( 'Reference: MAPP-2026-0901', 'When: 2026-11-29 10:30 UTC', 'What: declined', 'Note: Asked for a second look' ),
	array( 'Reference: MAPP-2026-0902', 'When: 2026-09-20 12:00 UTC', 'What: activated' ),
) );
ck( 'the lists: the person\'s rows of batch 42, 43 and 44 at any state, never line 3 of 42 nor line 4', array_column( $lists, 'item_id' ), array( $lists_all . '-42-2', $lists_all . '-43-1', $lists_all . '-44-1' ) );
ck( 'a row: its school by name, the day the list was sent (UTC), its line and what the person gave', lines( wpcpm_test_nth( $lists, 0 ) ), array( 'School: School A', 'Sent on: 2026-11-30 10:00 UTC', 'Line: 2', 'Name: Źdźbło Łąkowe', 'Email address: zdzblo@example.org', 'WordPress.org profile: https://profiles.wordpress.org/2-row-example/', 'Field of study: Informatyka' ) );
ck( 'a row in a list still staged, its address in capitals, is the person\'s by its key', lines( wpcpm_test_nth( $lists, 1 ) ), array( 'School: School A', 'Sent on: ' . substr( wpcpm_test_ago( 5 ), 0, 16 ) . ' UTC', 'Line: 1', 'Name: Źdźbło Łąkowe', 'Email address: ZDZBLO@example.org', 'WordPress.org profile: https://profiles.wordpress.org/1-row-example/', 'Field of study: Informatyka' ) );
ck( 'a row with no key is the person\'s by its address trimmed and lower-cased, and a school the index has no name for is said by its ID', array( lines( wpcpm_test_nth( $lists, 2 ) )[0], lines( wpcpm_test_nth( $lists, 2 ) )[4] ), array( 'School: recSCH00000000009', 'Email address: Zdzblo@Example.org' ) );
ck( 'never the tutor, a reason, a verdict, a record ID, nor another student\'s row or name', held( array_merge( $apps, $hist, $lists ), array( 'Tutor Nowak', 'mentor record', 'near-name', 'Blocked by the site', 'recSTUDENTS', 'Pădure', 'padure@example.org', 'Mircea', 'Unrelated', 'Lena Wolna', 'Radu Pop', 'Zdzisław' ) ), array() );
ck( 'every value of them is escaped for the page, so a tag in an answer is not one', array( array_filter( array_merge( $apps, $hist, $lists ), static function ( $item ) { foreach ( $item['data'] as $row ) { if ( false !== strpos( $row['value'], '<' ) || false !== strpos( $row['value'], '"' ) ) { return true; } } return false; } ) ), array( array() ) );

// An application with the address's look-alike hash is not theirs, and nor is another's.
wpcpm_test_lists_world();
wpcpm_test_application( 904, 'new', array( 'name' => 'Look Alike', 'email' => 'zdzblo@example.org' ), '2026-12-02 07:00:00', array(), '', strtoupper( WPCPM_Mentor_Application::email_hash( 'zdzblo@example.org' ) ) );
$exact = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $apps_all ), 'item_id' );

ck( 'an application whose stored hash is one the database finds but is not the address\'s own hash is not the person\'s', $exact, array( $apps_all . '-901', $apps_all . '-902' ) );

// An application whose days ran out is closed, in its state and in its history, whatever the store calls it.
wpcpm_test_lists_world();
wpcpm_test_application( 905, 'lapsed', array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org' ), '2026-12-02 07:00:00', array( array( 'event' => 'lapsed', 'at' => (int) strtotime( '2026-12-20 07:00:00 UTC' ), 'actor' => 0, 'note' => '' ) ), 'MAPP-2026-0905' );
$shut = export_all( 'zdzblo@example.org' )['items'];
ck( 'an application whose days ran out says Closed for its state and closed in its history', array( lines( item_of( $shut, $apps_all . '-905' ) )[2] ?? '', lines( item_of( $shut, $hist_all . '-905-1' ) ) ), array( 'State: Closed', array( 'Reference: MAPP-2026-0905', 'When: 2026-12-20 07:00 UTC', 'What: closed' ) ) );

// The three events about the mentor's record, stored in the words of the old base, are said in the review queue's words.
wpcpm_test_lists_world();
$whats_of = static function ( $state ) use ( $hist_all ) {
	$events = array();

	foreach ( array( 'Airtable row written', 'Airtable row refused', 'Airtable row settled' ) as $event ) {
		$events[] = array( 'event' => $event, 'at' => (int) strtotime( '2026-10-05 09:00:00 UTC' ), 'actor' => 0, 'note' => '' );
	}

	wpcpm_test_application( 905, 'active', array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.org' ), '2026-10-01 07:00:00', $events );
	$GLOBALS['pmeta'][905][ WPCPM_Mentor_Application::META_AIRTABLE ] = array( array( 'state' => $state ) );

	$whats = array();

	foreach ( of_group( export_all( 'zdzblo@example.org' )['items'], $hist_all ) as $item ) {
		if ( 0 === strpos( $item['item_id'], $hist_all . '-905-' ) ) {
			$whats[] = lines( $item )[2];
		}
	}

	return $whats;
};

ck( 'an event about the mentor\'s record is said in the review queue\'s words, never by the name it is stored under', $whats_of( 'found' ), array( 'What: wrote the mentor&#039;s record', 'What: the mentor&#039;s record could not be written', 'What: the mentor&#039;s record was linked by the mentors sync or by hand' ) );
ck( 'and one settled because the account is gone says that', wpcpm_test_nth( $whats_of( 'gone' ), 2 ), 'What: the account is gone, so nothing more is written for it' );

// An address nothing holds, and the export of one of the three others.
$none = export_all( 'nobody.at.all@example.org' )['items'];

ck( 'an address nothing holds has none of the three groups', array( count( of_group( $none, $apps_all ) ), count( of_group( $none, $hist_all ) ), count( of_group( $none, $lists_all ) ) ), array( 0, 0, 0 ) );

wpcpm_test_lists_world();
$world_before = wpcpm_test_world();
export_all( 'zdzblo@example.org' );

ck( 'the export writes nothing and fires nothing', array( wpcpm_test_world() === $world_before, writes(), $GLOBALS['fired'] ), array( true, array(), array() ) );

// The lists are paged with the rest.
wpcpm_test_lists_world();
wpcpm_test_batch( 45, 'done', array_map( static function ( $line ) { return wpcpm_test_list_row( $line, 'Źdźbło Łąkowe', 'zdzblo@example.org' ); }, range( 1, 55 ) ) );
$paged = array();
$more  = true;

for ( $page = 1; $more && $page < 10; ++$page ) {
	$answer = WPCPM_People_Privacy::export( 'zdzblo@example.org', $page );
	$paged  = array_merge( $paged, array_column( $answer['data'], 'item_id' ) );
	$more   = ! $answer['done'];
}

ck( 'fifty-five rows of one list are paged with the rest, each item once and none left out', array( count( array_unique( $paged ) ), count( array_filter( $paged, static function ( $id ) use ( $lists_all ) { return 0 === strpos( $id, $lists_all . '-45-' ); } ) ) ), array( count( $paged ), 55 ) );

echo "\n--- the erasure, in site mode ---\n";

$others_before = array();

foreach ( array( 'mircea@example.org', 'padure@example.org', 'lena.wolna@example.org' ) as $address ) {
	wpcpm_test_lists_world();
	$others_before[ $address ] = serialize( export_all( $address )['items'] );
}

wpcpm_test_lists_world();
$state_42 = wpcpm_test_rows_of( 42 );
$expected = array();

foreach ( array( 901, 902 ) as $app_id ) {
	foreach ( WPCPM_Mentor_Application::month_counts_of( get_post( $app_id ) ) as $month => $row ) {
		foreach ( $row as $key => $count ) {
			$expected[ $month ][ $key ] = ( isset( $expected[ $month ][ $key ] ) ? $expected[ $month ][ $key ] : 0 ) + $count;
		}
	}
}

ksort( $expected );

$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$after  = wpcpm_test_rows_of( 42 );
$erased = array( 'name' => 'Erased', 'email' => '', 'email_key' => '', 'profile' => '', 'handle' => '', 'field_of_study' => '' );

ck( 'the answer: items removed, none retained, no message, done', $answer, array( 'items_removed' => true, 'items_retained' => false, 'messages' => array(), 'done' => true ) );
ck( 'the applications of the address and the one the mentor record names are gone, with their meta, and another\'s is whole', array( isset( $GLOBALS['posts'][901] ), isset( $GLOBALS['pmeta'][901] ), isset( $GLOBALS['posts'][902] ), isset( $GLOBALS['pmeta'][902] ), isset( $GLOBALS['posts'][903] ) ), array( false, false, false, false, true ) );
ck( 'the feed\'s kept counts grew by what the two counted, and the log has two lines that hold no name', array( WPCPM_Mentor_Application::kept_counts(), array_column( WPCPM_Mentor_Application::deletion_log(), 'id' ), array() !== held( array( WPCPM_Mentor_Application::deletion_log() ), array( 'Źdźbło', 'zdzblo' ) ) ), array( $expected, array( 902, 901 ), false ) );
ck( 'line 2 of the done list is "Erased" with every field the person gave blank, and its state, line, reasons, verdict and record kept', array( array_intersect_key( $after[1], $erased ), $after[1]['detail'], array_diff_key( $after[1], $erased + array( 'detail' => 1 ) ) ), array( $erased, array(), array_diff_key( $state_42[1], $erased + array( 'detail' => 1 ) ) ) );
ck( 'the tutor of that row is kept as it was, so the request\'s drawing stays whole', $after[1]['tutor'], 'Tutor Nowak' );
ck( 'line 3, whose resembling name was the erased one, has it blank, and its own name and address byte for byte', array( $after[2]['detail'], array_diff_key( $after[2], array( 'detail' => 1 ) ) === array_diff_key( $state_42[2], array( 'detail' => 1 ) ) ), array( array( 'near' => '' ), true ) );
ck( 'a row that resembles a name that is not the erased one is as it was, and so is line 1', array( $after[3] === $state_42[3], $after[0] === $state_42[0] ), array( true, true ) );
ck( 'the lists are not deleted, and batch 44, blocked, has its row erased and the resembling name in it blank', array( isset( $GLOBALS['posts'][42] ), isset( $GLOBALS['posts'][44] ), wpcpm_test_rows_of( 44 )[0]['name'], wpcpm_test_rows_of( 44 )[0]['email'], wpcpm_test_rows_of( 44 )[0]['refusal'], wpcpm_test_rows_of( 44 )[1]['detail'], wpcpm_test_rows_of( 44 )[1]['name'] ), array( true, true, 'Erased', '', 'Blocked by the site', array( 'near' => '' ), 'Radu Pop' ) );
ck( 'batch 43, finished first, has its row erased too', array( wpcpm_test_rows_of( 43 )[0]['name'], wpcpm_test_rows_of( 43 )[0]['email'], wpcpm_test_rows_of( 43 )[0]['email_key'] ), array( 'Erased', '', '' ) );

$left = array();

foreach ( array( 'Źdźbło', 'zdzblo@example.org', 'zdzblo.mentor@example.org', 'Asked for a second look' ) as $marker ) {
	$places = wpcpm_test_where( $marker );

	if ( array() !== $places ) {
		$left[ $marker ] = $places;
	}
}

ck( 'no post, meta row, option or answer of any store holds the person\'s name or address', $left, array() );

$lists_world = wpcpm_test_world();
$GLOBALS['calls'] = array();
$second = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a second call finds nothing: nothing removed, retained or said, done, and writes nothing', array( $second, writes(), wpcpm_test_world() === $lists_world ), array( array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true ), array(), true ) );

$same = array();

foreach ( array( 'mircea@example.org', 'padure@example.org', 'lena.wolna@example.org' ) as $address ) {
	$same[ $address ] = serialize( export_all( $address )['items'] ) === $others_before[ $address ];
}

ck( 'the other three names come back byte for byte from the export of their own addresses', $same, array( 'mircea@example.org' => true, 'padure@example.org' => true, 'lena.wolna@example.org' => true ) );

echo "\n--- the same with the setting off ---\n";

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
WPCPM_People::$on = true;
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$on_world = wpcpm_test_world_steady();

// The second ticks between the two worlds, so what the code stamps from the clock differs and the comparison must not.
$second = time();
while ( time() === $second ) {
	usleep( 2000 );
}

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
WPCPM_People::$on = false;
$off_erase = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
WPCPM_People::$on = true;

ck( 'with the setting off the applications and the lists go the same way, and the answer adds its one sentence about Airtable', array( wpcpm_test_world_steady() === $on_world, $off_erase['items_removed'], count( $off_erase['messages'] ) ), array( true, true, 1 ) );

echo "\n--- a list still importing ---\n";

wpcpm_test_lists_world();
$staged_before = wpcpm_test_post_now( 43 );
$answer         = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'with batch 43 staged: it is unchanged, the list sentence is said once, items retained, done', array( wpcpm_test_post_now( 43 ) === $staged_before, $answer['messages'], $answer['items_retained'], $answer['done'], $answer['items_removed'] ), array( true, array( $list_line ), true, true, true ) );
ck( 'and the rest is erased as above: the applications, the done list\'s row and its resembling name', array( isset( $GLOBALS['posts'][901] ), isset( $GLOBALS['posts'][902] ), wpcpm_test_rows_of( 42 )[1]['name'], wpcpm_test_rows_of( 42 )[2]['detail'], wpcpm_test_rows_of( 44 )[0]['name'] ), array( false, false, 'Erased', array( 'near' => '' ), 'Erased' ) );

$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'run again with the list still staged: nothing more is removed, the sentence once', array( $answer['items_removed'], $answer['messages'], $answer['items_retained'], wpcpm_test_post_now( 43 ) === $staged_before ), array( false, array( $list_line ), true, true ) );

$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'creating' );
$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list being created is left the same way', array( $answer['messages'], $answer['items_retained'], wpcpm_test_rows_of( 43 )[0]['name'] ), array( array( $list_line ), true, 'Źdźbło Łąkowe' ) );

$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'once it has finished the next call erases its row', array( $answer['items_removed'], $answer['items_retained'], $answer['messages'], wpcpm_test_rows_of( 43 )[0]['name'], wpcpm_test_rows_of( 43 )[0]['email_key'] ), array( true, false, array(), 'Erased', '' ) );

// A staged list that holds nobody of the address is not said.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_ROWS ] = array( array( wpcpm_test_list_row( 1, 'Mircea Vlad', 'mircea@example.org' ) ) );
$answer = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a staged list that holds another address only is not said and not read for the person', array( $answer['items_retained'], $answer['messages'] ), array( false, array() ) );

// A row whose key is another address but whose own address is the person's is theirs too: nothing of the address is left.
wpcpm_test_lists_world();
wpcpm_test_batch( 46, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'email_key' => 'other.key@example.org' ) ), wpcpm_test_list_row( 2, 'Lena Wolna', 'lena.wolna@example.org' ) ) );
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );

ck( 'a row whose key differs but whose address is the person\'s is in the export', in_array( $lists_all . '-46-1', array_column( export_all( 'zdzblo@example.org' )['items'], 'item_id' ), true ), true );

WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'and it is erased with the rest, while the other row of that list is whole', array( wpcpm_test_rows_of( 46 )[0]['name'], wpcpm_test_rows_of( 46 )[0]['email'], wpcpm_test_rows_of( 46 )[1]['name'], wpcpm_test_rows_of( 46 )[1]['email'] ), array( 'Erased', '', 'Lena Wolna', 'lena.wolna@example.org' ) );

echo "\n--- an application's lock held ---\n";

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$token         = WPCPM_Lock::take( WPCPM_Mentor_Application::lock_name( 901 ), WPCPM_Mentor_Application::LOCK_TTL );
$before_901    = wpcpm_test_post_now( 901 );
$held_answer   = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the lock taken for the test', '' !== $token, true );
ck( 'application 901 is kept whole and the sentence is said once, retained, done; 902 and the lists are erased', array( wpcpm_test_post_now( 901 ) === $before_901, $held_answer['messages'], $held_answer['items_retained'], $held_answer['done'], isset( $GLOBALS['posts'][902] ), wpcpm_test_rows_of( 42 )[1]['name'] ), array( true, array( $wait_line ), true, true, false, 'Erased' ) );

WPCPM_Lock::release( WPCPM_Mentor_Application::lock_name( 901 ), $token );
$after_lock = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a call after the lock is let go deletes it, and the lock is let go again', array( isset( $GLOBALS['posts'][901] ), $after_lock['items_retained'], $after_lock['items_removed'], get_option( WPCPM_Mentor_Application::lock_name( 901 ), 'none' ) ), array( false, false, true, 'none' ) );

// Every application's lock is let go after its delete.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the lock of every application is let go after its delete', array( get_option( WPCPM_Mentor_Application::lock_name( 901 ), 'none' ), get_option( WPCPM_Mentor_Application::lock_name( 902 ), 'none' ) ), array( 'none', 'none' ) );

// An application another request changed after the first read is read again under the lock.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$GLOBALS['query_hook'] = static function ( $args ) {
	if ( WPCPM_Mentor_Application::POST_TYPE === ( $args['post_type'] ?? '' ) ) {
		$GLOBALS['query_hook'] = null;
	}
};
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['query_hook'] = null;

ck( 'the lock of every application is let go after its delete', array( get_option( WPCPM_Mentor_Application::lock_name( 901 ), 'none' ), get_option( WPCPM_Mentor_Application::lock_name( 902 ), 'none' ) ), array( 'none', 'none' ) );

echo "\n--- a delete WordPress refuses ---\n";

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$GLOBALS['refuse_calls'] = array( 'wp_delete_post 901 1' );
$refused = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'an application WordPress will not delete is left, the sentence once, retained, and its lock is let go', array( isset( $GLOBALS['posts'][901] ), $refused['messages'], $refused['items_retained'], get_option( WPCPM_Mentor_Application::lock_name( 901 ), 'none' ), WPCPM_Mentor_Application::deletion_log() ), array( true, array( $wait_line ), true, 'none', array( array( 'at' => WPCPM_Mentor_Application::deletion_log()[0]['at'], 'id' => 902, 'reference' => 'MAPP-2026-0902', 'state' => 'active', 'days' => 0, 'actor' => 9 ) ) ) );

$again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call finishes it', array( isset( $GLOBALS['posts'][901] ), $again['items_retained'] ), array( false, false ) );

echo "\n--- the application a mentor record names, its lock held ---\n";

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$named_token  = WPCPM_Lock::take( WPCPM_Mentor_Application::lock_name( 902 ), WPCPM_Mentor_Application::LOCK_TTL );
$before_902   = wpcpm_test_post_now( 902 );
$named_first  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$named_record = WPCPM_Mentor_Records::get( $pm1 );

ck( 'the lock taken for the test', '' !== $named_token, true );
ck( 'application 902 is kept whole and said once, retained, done; the mentor record is not erased and keeps its address and its mark, so the next call finds the application', array( wpcpm_test_post_now( 902 ) === $before_902, $named_first['messages'], $named_first['items_retained'], $named_first['done'], $named_record['name'], $named_record['email'], wpcpm_test_marks( $pm1 ), WPCPM_People_Privacy::erasing( $pm1 ) ), array( true, array( $wait_line ), true, true, '架空 花子', 'zdzblo@example.org', array( wp_hash( 'zdzblo@example.org' ) ), true ) );
ck( 'the rest of the erasure waits for it: the application of the address and the lists are as they were', array( isset( $GLOBALS['posts'][901] ), wpcpm_test_rows_of( 42 )[1]['name'] ), array( true, 'Źdźbło Łąkowe' ) );

WPCPM_Lock::release( WPCPM_Mentor_Application::lock_name( 902 ), $named_token );
$named_second = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$named_after  = WPCPM_Mentor_Records::get( $pm1 );

ck( 'a second call, the lock let go, deletes the application and erases the record, and the lock is let go again', array( isset( $GLOBALS['posts'][902] ), $named_after['name'], $named_after['email'], wpcpm_test_marks( $pm1 ), $named_second['items_retained'], get_option( WPCPM_Mentor_Application::lock_name( 902 ), 'none' ) ), array( false, 'Erased', '', array(), false, 'none' ) );

$named_third = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a third call finishes the application of the address and the lists, and a fourth finds nothing', array( isset( $GLOBALS['posts'][901] ), wpcpm_test_rows_of( 42 )[1]['name'], $named_third['items_retained'], $named_third['done'], WPCPM_People_Privacy::erase( 'zdzblo@example.org' )['items_removed'] ), array( false, 'Erased', false, true, false ) );

echo "\n--- the person's enrollment names in the other rows of the lists ---\n";

// A list that holds no row at the person's address: one row resembles the name of their enrollment, one names their
// enrollment by its record, at the address the enrollment is stored at (the row a school's later list keeps for a
// student already on the roster), and one resembles somebody else.
function wpcpm_test_names_world() {
	global $e1;

	wpcpm_test_lists_world();
	$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
	wpcpm_test_batch(
		47,
		'done',
		array(
			wpcpm_test_list_row( 1, 'Kazimiera Nowa', 'kazimiera@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ),
			wpcpm_test_list_row( 2, 'Zdzibor Inny', 'zdzblo.school@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'status' => 'Enrolled', 'start' => '2026-09-01', 'record' => $e1 ) ) ),
			wpcpm_test_list_row( 3, 'Roman Obcy', 'obcy@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdzbło Łąkowa' ) ) ),
		),
		'recSCH00000000001',
		wpcpm_test_ago( 4 )
	);
}

wpcpm_test_names_world();
$names_before = wpcpm_test_rows_of( 47 );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$names_after = wpcpm_test_rows_of( 47 );

ck( 'a list with no row at the person\'s address: the resembling name of their enrollment is blank, the row that names their enrollment by its record is the person\'s own and is blanked whole, and nothing else changed', array( $names_after[0]['detail'], array_intersect_key( $names_after[1], $erased ), $names_after[1]['detail'], array_diff_key( $names_after[1], $erased + array( 'detail' => 1 ) ) === array_diff_key( $names_before[1], $erased + array( 'detail' => 1 ) ), array_diff_key( $names_after[0], array( 'detail' => 1 ) ) === array_diff_key( $names_before[0], array( 'detail' => 1 ) ), $names_after[2] === $names_before[2] ), array( array( 'near' => '' ), $erased, array(), true, true, true ) );

$names_left = array();

foreach ( array( 'Źdźbło', 'enrSITE0000000001', 'zdzblo.school@example.org' ) as $marker ) {
	$places = array_filter( wpcpm_test_where( $marker ), static function ( $place ) { return 0 === strpos( (string) $place, 'post meta 47 ' ); } );

	if ( array() !== $places ) {
		$names_left[ $marker ] = $places;
	}
}

ck( 'and that list holds neither the name, the key nor the address of the enrollment any more', $names_left, array() );

// The names go before the enrollment does: a list WordPress will not write leaves the enrollment whole for the next call.
wpcpm_test_names_world();
$GLOBALS['refuse_calls'] = array( 'update_post_meta 47 ' . WPCPM_Institution_Import::META_ROWS );
$names_refused           = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$names_enrollment        = WPCPM_Enrollments::get( $p1 )['name'];
$names_still             = wpcpm_test_rows_of( 47 )[0]['detail'];
$names_next              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list WordPress will not write: said once, retained, done, the enrollment not erased yet and its name still in the list; the next call blanks it and erases the enrollment', array( $names_refused['messages'], $names_refused['items_retained'], $names_refused['done'], $names_enrollment, $names_still, $names_next['items_retained'], WPCPM_Enrollments::get( $p1 )['name'], wpcpm_test_rows_of( 47 )[0]['detail'] ), array( array( $wait_line ), true, true, 'Źdźbło Łąkowe', array( 'near' => 'Źdźbło Łąkowe' ), false, 'Erased', array( 'near' => '' ) ) );

// A name the person gave in a list under another spelling than their enrollment's is taken out of the other rows too.
wpcpm_test_names_world();
wpcpm_test_batch( 48, 'done', array( wpcpm_test_list_row( 1, 'Zdzisia Listowa', 'zdzblo@example.org' ), wpcpm_test_list_row( 2, 'Jan Obcy', 'jan.obcy@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Zdzisia Listowa' ) ) ) ), 'recSCH00000000009', '2026-12-05 08:00:00' );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the name a row of the person was given in a list is blank in the other rows that resemble it, and the row itself is erased', array( wpcpm_test_rows_of( 48 )[1]['detail'], wpcpm_test_rows_of( 48 )[0]['name'] ), array( array( 'near' => '' ), 'Erased' ) );

// A list still importing is not written to.
wpcpm_test_names_world();
$GLOBALS['pmeta'][47][ WPCPM_Institution_Import::META_STATE ] = array( 'staged' );
$staged_47 = wpcpm_test_post_now( 47 );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list that is staged is left as it was, though a row of it resembles the name', wpcpm_test_post_now( 47 ) === $staged_47, true );

echo "\n--- a list's row WordPress will not write ---\n";

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$GLOBALS['refuse_calls'] = array( 'update_post_meta 42 ' . WPCPM_Institution_Import::META_ROWS );
$write_refused = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list WordPress will not write is left, the sentence once, retained', array( wpcpm_test_rows_of( 42 )[1]['name'], $write_refused['messages'], $write_refused['items_retained'] ), array( 'Źdźbło Łąkowe', array( $wait_line ), true ) );

$write_again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the next call writes it', array( wpcpm_test_rows_of( 42 )[1]['name'], $write_again['items_retained'] ), array( 'Erased', false ) );

echo "\n--- frozen ---\n";

wpcpm_test_lists_world();
$frozen_before              = wpcpm_test_world();
WPCPM_People_Freeze::$fresh = array( true );
$frozen_answer              = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$read_both                  = array_filter( $GLOBALS['queries'], static function ( $args ) { return in_array( isset( $args['post_type'] ) ? $args['post_type'] : '', array( WPCPM_Mentor_Application::POST_TYPE, WPCPM_Institution_Import::POST_TYPE ), true ); } );

ck( 'frozen: nothing removed, retained with the card line, done', array( $frozen_answer['items_removed'], $frozen_answer['items_retained'], $frozen_answer['done'], $frozen_answer['messages'] ), array( false, true, true, array( WPCPM_People_Freeze::card_line() ) ) );
ck( 'and neither store was read or written', array( count( $read_both ), writes(), wpcpm_test_world() === $frozen_before ), array( 0, array(), true ) );

echo "\n--- the person's rows found by the record they made ---\n";

/** The places any of the markers is still found in, by marker. */
function wpcpm_test_left( array $markers ) {
	$left = array();

	foreach ( $markers as $marker ) {
		$places = wpcpm_test_where( $marker );

		if ( array() !== $places ) {
			$left[ $marker ] = $places;
		}
	}

	return $left;
}

$record_markers = array( 'Źdźbło', 'zdzblo@example.org', 'zdzblo.mentor@example.org', 'zdzblo.school@example.org', 'Asked for a second look' );

// A school's list made the person's enrollment, at the address the enrollment is stored at (row 1 names its record),
// and a list sent later holds a row for the same student at that address (row 1 names the record in its detail).
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch(
	49,
	'done',
	array(
		wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.school@example.org', array( 'record_id' => $e1, 'state' => 'created' ) ),
		wpcpm_test_list_row( 2, 'Lena Wolna', 'lena.wolna@example.org' ),
	),
	'recSCH00000000001',
	'2026-10-01 10:00:00'
);
wpcpm_test_batch(
	50,
	'done',
	array(
		wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.school@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'status' => 'Enrolled', 'start' => '2026-09-01', 'record' => $e1 ) ) ),
	),
	'recSCH00000000001',
	'2026-11-15 10:00:00'
);
$by_record_other = wpcpm_test_rows_of( 49 )[1];
$by_record_ids   = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
$by_record       = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$by_record_49    = wpcpm_test_rows_of( 49 );
$by_record_50    = wpcpm_test_rows_of( 50 );

ck( 'the export lists the row that made the person\'s enrollment and the row that names it in its detail, each at the enrollment\'s address', array_values( array_intersect( $by_record_ids, array( $lists_all . '-49-1', $lists_all . '-49-2', $lists_all . '-50-1' ) ) ), array( $lists_all . '-49-1', $lists_all . '-50-1' ) );
ck( 'the erasure blanks both whole, as it blanks a row found by the address, and leaves another student\'s row of the same list as it was', array( array_intersect_key( $by_record_49[0], $erased ), $by_record_49[0]['record_id'], array_intersect_key( $by_record_50[0], $erased ), $by_record_50[0]['detail'], $by_record_49[1] === $by_record_other ), array( $erased, $e1, $erased, array(), true ) );
ck( 'and the answer is done with nothing retained only then: the name, the address and the key are nowhere but the key the enrollment keeps', array( $by_record['done'] && ! $by_record['items_retained'], wpcpm_test_left( $record_markers ) ), array( true, array() ) );

// The same by the key in the row's own record alone, with the row at an address that is nobody's in the site.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 49, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.school@example.org', array( 'record_id' => $e1, 'state' => 'created' ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
$by_record_id_only = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a row whose record is the enrollment\'s key and whose detail names nothing is exported and blanked too', array( in_array( $lists_all . '-49-1', $by_record_id_only, true ), wpcpm_test_rows_of( 49 )[0]['name'], wpcpm_test_rows_of( 49 )[0]['email'] ), array( true, 'Erased', '' ) );

echo "\n--- a list still importing that names an enrollment ---\n";

// A staged list holds a row of the person and, in other rows, the name and the key of their enrollment.
wpcpm_test_names_world();
$GLOBALS['pmeta'][47][ WPCPM_Institution_Import::META_STATE ] = array( 'staged' );
$GLOBALS['pmeta'][47][ WPCPM_Institution_Import::META_ROWS ][0][] = wpcpm_test_list_row( 4, 'Zdzisia Listowa', 'zdzblo@example.org', array( 'state' => 'pending' ) );
$staged_names_before = wpcpm_test_post_now( 47 );
$staged_first        = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the enrollment the list names is not erased: retained, the hold sentence once, done, and the list is as it was', array( WPCPM_Enrollments::get( $p1 )['name'], $staged_first['items_retained'], $staged_first['messages'], $staged_first['done'], wpcpm_test_post_now( 47 ) === $staged_names_before ), array( 'Źdźbło Łąkowe', true, array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 4 ) ) ), true, true ) );
ck( 'an enrollment kept by a list holds back nothing else: the application of the address is erased in the same call', isset( $GLOBALS['posts'][901] ), false );

$staged_again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'run again with the list still staged: the enrollment is still kept, the hold sentence is said once, and nothing is written to the list', array( WPCPM_Enrollments::get( $p1 )['name'], $staged_again['items_retained'], $staged_again['messages'], wpcpm_test_post_now( 47 ) === $staged_names_before ), array( 'Źdźbło Łąkowe', true, array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 4 ) ) ), true ) );

$GLOBALS['pmeta'][47][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$staged_done = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$staged_rows = wpcpm_test_rows_of( 47 );

ck( 'once the list has finished the next call blanks the resembling name, the row that names the enrollment and the person\'s own row, then erases the enrollment, and answers done with nothing retained', array( $staged_rows[0]['detail'], array_intersect_key( $staged_rows[1], $erased ), $staged_rows[1]['detail'], $staged_rows[3]['name'], WPCPM_Enrollments::get( $p1 )['name'], $staged_done['done'] && ! $staged_done['items_retained'] && array() === $staged_done['messages'], array_keys( wpcpm_test_left( array( 'Źdźbło', 'Zdzisia', $e1 ) ) ) ), array( array( 'near' => '' ), $erased, array(), 'Erased', 'Erased', true, array( $e1 ) ) );

// A list being created that names the enrollment by the record it made, with no row of the person's address.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 51, 'creating', array( wpcpm_test_list_row( 1, 'Zdzibor Inny', 'zdzibor.inny@example.org', array( 'record_id' => $e1, 'state' => 'creating' ) ) ), 'recSCH00000000009', wpcpm_test_ago( 3 ) );
$creating_before = wpcpm_test_post_now( 51 );
$creating_first  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list being created that names the enrollment by the record it made keeps the enrollment too, and is left as it was', array( WPCPM_Enrollments::get( $p1 )['name'], $creating_first['items_retained'], $creating_first['messages'], wpcpm_test_post_now( 51 ) === $creating_before ), array( 'Źdźbło Łąkowe', true, array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 3 ) ) ), true ) );

// The same list, with no row of the person in it and no name of the enrollment: nothing is kept.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 51, 'staged', array( wpcpm_test_list_row( 1, 'Zdzibor Inny', 'zdzibor.inny@example.org', array( 'state' => 'pending' ) ) ), 'recSCH00000000001', wpcpm_test_ago( 3 ) );
$unrelated = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a staged list that names nothing of the person does not hold the enrollment back', array( WPCPM_Enrollments::get( $p1 )['name'], $unrelated['items_retained'], $unrelated['messages'] ), array( 'Erased', false, array() ) );

// A staged list that holds only a resembling name of the enrollment: it keeps the enrollment when the list is the
// school's, and not when it is another school's.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 51, 'staged', array( wpcpm_test_list_row( 1, 'Zdzblo Lakowe Drugi', 'drugi.namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'pending', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000001', wpcpm_test_ago( 3 ) );
$near_here = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 51, 'staged', array( wpcpm_test_list_row( 1, 'Zdzblo Lakowe Drugi', 'drugi.namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'pending', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000005', wpcpm_test_ago( 3 ) );
$near_there = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a staged list of the enrollment\'s school that holds a resembling name of it keeps the enrollment, and one of another school does not', array( $near_here['items_retained'], $near_here['messages'], $near_there['items_retained'], WPCPM_Enrollments::get( $p1 )['name'] ), array( true, array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 3 ) ) ), false, 'Erased' ) );

// An enrollment this erasure already erased, whose mark a stopped call left, is not held for a list that names it.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$stopped = wpcpm_test_kill_at( 'zdzblo@example.org', 'delete_post_meta ' . $p1 . ' _wpcpm_erasing' );
wpcpm_test_batch( 51, 'staged', array( wpcpm_test_list_row( 1, 'Zdzibor Inny', 'zdzibor.inny@example.org', array( 'record_id' => $e1, 'state' => 'pending' ) ) ), 'recSCH00000000009', wpcpm_test_ago( 3 ) );
$marked_before = wpcpm_test_marks( $p1 );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a call stopped after the store erased the enrollment, then a list that names it: the next call takes the mark off it all the same', array( $stopped, array() !== $marked_before, wpcpm_test_marks( $p1 ), WPCPM_Enrollments::get( $p1 )['name'] ), array( true, true, array(), 'Erased' ) );

// A row that names the enrollment comes into a finished list while the erasure is on it: the lists' step finds it by
// the keys of the enrollments, which are erased by then.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 54, 'done', array( wpcpm_test_list_row( 1, 'Lena Wolna', 'lena.wolna@example.org' ) ), 'recSCH00000000001', '2026-12-07 08:00:00' );
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'update_post_meta ' . $p1 . ' _wpcpm_erasing',
	'log'   => array(),
	'call'  => static function () use ( $e1 ) {
		$GLOBALS['pmeta'][54][ WPCPM_Institution_Import::META_ROWS ][0][] = wpcpm_test_list_row( 2, 'Źdźbło Łąkowe', 'zdzblo.school@example.org', array( 'record_id' => $e1, 'state' => 'created' ) );
	},
);
$arrived          = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$arrived_fired    = ! $GLOBALS['sweep']['armed'];
$GLOBALS['sweep'] = null;

ck( 'that row is blanked whole, the other row of the list is as it was, and the answer is done with nothing retained', array( $arrived_fired, wpcpm_test_rows_of( 54 )[1]['name'], wpcpm_test_rows_of( 54 )[1]['email'], wpcpm_test_rows_of( 54 )[0]['name'], $arrived['done'] && ! $arrived['items_retained'] ), array( true, 'Erased', '', 'Lena Wolna', true ) );

echo "\n--- the resembling names of another school ---\n";

wpcpm_test_eraser_world();
wpcpm_test_batch( 52, 'done', array( wpcpm_test_list_row( 1, 'Zdzblo Lakowe Inny', 'inny.namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'held', 'manager_reason' => 'enrollment elsewhere', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000005', '2026-12-04 08:00:00' );
wpcpm_test_batch( 53, 'done', array( wpcpm_test_list_row( 1, 'Zdzblo Lakowe Drugi', 'drugi.namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'held', 'manager_reason' => 'enrollment elsewhere', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000001', '2026-12-04 09:00:00' );
$other_school = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a resembling name in a list of the school the enrollment is at is blank, and the same name in another school\'s list is kept', array( wpcpm_test_rows_of( 53 )[0]['detail'], wpcpm_test_rows_of( 52 )[0]['detail'], $other_school['done'] ), array( array( 'near' => '' ), array( 'near' => 'Źdźbło Łąkowe' ), true ) );

echo "\n--- a refused write that takes a name out of the other rows ---\n";

// The person's own row and a row that resembles its name are in one list: the write that takes the name out is
// refused once.
wpcpm_test_names_world();
wpcpm_test_batch( 48, 'done', array( wpcpm_test_list_row( 1, 'Zdzisia Listowa', 'zdzblo@example.org' ), wpcpm_test_list_row( 2, 'Jan Obcy', 'jan.obcy@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Zdzisia Listowa' ) ) ) ), 'recSCH00000000009', '2026-12-05 08:00:00' );
$GLOBALS['refuse_calls'] = array( 'update_post_meta 48 ' . WPCPM_Institution_Import::META_ROWS );
$name_refused            = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$name_still              = array( wpcpm_test_rows_of( 48 )[0]['name'], wpcpm_test_rows_of( 48 )[1]['detail'], wpcpm_test_rows_of( 42 )[1]['name'], wpcpm_test_rows_of( 47 )[1]['name'] );
$name_next               = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a refused write stops the pass before any own row is blanked: said once, retained, and the own rows and the name still there; the row that names the enrollment was blanked before the enrollment was erased', array( $name_refused['messages'], $name_refused['items_retained'], $name_still ), array( array( $wait_line ), true, array( 'Zdzisia Listowa', array( 'near' => 'Zdzisia Listowa' ), 'Źdźbło Łąkowe', 'Erased' ) ) );
ck( 'the next call still finds the name: it is blank in the other row, and every own row is erased', array( wpcpm_test_rows_of( 48 )[1]['detail'], wpcpm_test_rows_of( 48 )[0]['name'], wpcpm_test_rows_of( 42 )[1]['name'], $name_next['items_retained'] ), array( array( 'near' => '' ), 'Erased', 'Erased', false ) );

echo "\n--- a mentor record whose lock is held ---\n";

$mrec_key = WPCPM_Mentor_Records::get( $pm1 )['key'];

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$mrec_lock  = WPCPM_Mentor_Records::LOCK_PREFIX . $mrec_key;
$mrec_token = WPCPM_Lock::take( $mrec_lock, WPCPM_Enrollments::LOCK_TTL );
$mrec_held  = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the lock taken for the test', '' !== $mrec_token, true );
ck( 'the record is left whole and said once, and the steps after the records wait: the application of the address and the lists are as they were', array( $mrec_held['messages'], $mrec_held['items_retained'], $mrec_held['done'], WPCPM_Mentor_Records::get( $pm1 )['name'], isset( $GLOBALS['posts'][901] ), isset( $GLOBALS['posts'][902] ), wpcpm_test_rows_of( 42 )[1]['name'] ), array( array( $wait_line ), true, true, '架空 花子', true, true, 'Źdźbło Łąkowe' ) );

WPCPM_Lock::release( $mrec_lock, $mrec_token );
$mrec_next = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$mrec_more = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'the lock let go, the calls after it finish everything', array( WPCPM_Mentor_Records::get( $pm1 )['name'], isset( $GLOBALS['posts'][901] ), isset( $GLOBALS['posts'][902] ), wpcpm_test_rows_of( 42 )[1]['name'], $mrec_more['items_retained'], array() === wpcpm_test_left( array( 'Źdźbło', 'zdzblo@example.org' ) ) ), array( 'Erased', false, false, 'Erased', false, true ) );

echo "\n--- an application another request changed ---\n";

// The application is sent to another address by another request after this one read it: read again under its lock, past
// this request's copy, it is not the person's and is not touched.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$swapped   = false;
$own_hash  = WPCPM_Mentor_Application::email_hash( 'zdzblo@example.org' );
$other_hash = WPCPM_Mentor_Application::email_hash( 'lena.wolna@example.org' );
$GLOBALS['meta_snapshot'] = static function ( $read_id, $key ) use ( &$swapped, $own_hash, $other_hash ) {
	if ( $swapped || 901 !== $read_id || WPCPM_Mentor_Application::META_EMAIL !== $key ) {
		return;
	}

	$swapped = true;
	$GLOBALS['meta_copy'][901][ WPCPM_Mentor_Application::META_EMAIL ] = array( $own_hash );
	$GLOBALS['pmeta'][901][ WPCPM_Mentor_Application::META_EMAIL ]     = array( $other_hash );
};
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
unset( $GLOBALS['meta_snapshot'] );

ck( 'an application that is no longer the person\'s by the stored hash is left whole, though this request\'s copy of its meta says it is', array( $swapped, isset( $GLOBALS['posts'][901] ), isset( $GLOBALS['posts'][902] ) ), array( true, true, false ) );

echo "\n--- a mentor record that was activated while the eraser was at work ---\n";

// The record is inactive. While the eraser is on the enrollments an Administrator activates a newer application sent
// from another address of the person: the record is set active and names it, as it may while it carries no mark.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ]  = array( 'done' );
$GLOBALS['pmeta'][ $pm1 ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::INACTIVE );
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'update_post_meta ' . $p1 . ' _wpcpm_erasing',
	'log'   => array(),
	'call'  => static function () use ( $pm1, $mrec_key ) {
		wpcpm_test_application(
			904,
			'selected',
			array(
				'name'    => 'Źdźbło Łąkowe',
				'email'   => 'zdzblo.again@example.org',
				'profile' => 'zdzblo-mentor-example',
				'country' => 'Poland',
			),
			'2026-12-10 09:00:00',
			array( array( 'event' => 'submitted', 'at' => 1797000000, 'actor' => 0, 'note' => '' ) ),
			'MAPP-2026-0904'
		);
		WPCPM_Mentor_Records::set_state( $mrec_key, WPCPM_Mentor_Records::ACTIVE, array( 'actor' => 9, 'ground' => 'manager' ) );
		WPCPM_Mentor_Records::patch( $pm1, array( 'application' => 904 ), 9, 'manager' );
	},
);
$activated       = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$activated_fired = ! $GLOBALS['sweep']['armed'];
$GLOBALS['sweep'] = null;

for ( $again_n = 0; $again_n < 4 && ! ( $activated['done'] && ! $activated['items_retained'] ); $again_n++ ) {
	$activated = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
}

ck( 'the application the record came to name is read from the record under its lock and erased before the answer is done with nothing retained', array( $activated_fired, $activated['done'] && ! $activated['items_retained'], isset( $GLOBALS['posts'][904] ), array() === wpcpm_test_left( array( 'zdzblo.again@example.org' ) ) ), array( true, true, false, true ) );

echo "\n=== A person's rows by every record of theirs ===\n";

// An enrollment keyed by its Reports record, first seen by its Students record: a list made before the switch named
// the student by the Students record, and a later list found the student on the roster by it.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$by_students = enroll(
	'recREPORTSZ000001',
	51,
	'zdzblo.uni2@example.org',
	'Źdźbło Łąkowe',
	array(
		'state'       => 'graduated',
		'institution' => 'recSCH00000000001',
		'airtable'    => array( 'students' => 'recSTUDENTSZ00001', 'reports' => 'recREPORTSZ000001', 'feedback' => '' ),
	)
);
wpcpm_test_batch( 61, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.uni2@example.org', array( 'record_id' => 'recSTUDENTSZ00001', 'state' => 'created' ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
wpcpm_test_batch( 62, 'done', array( wpcpm_test_list_row( 1, 'Zdzblo Lakowe', 'zdzblo.uni2@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'status' => 'Enrolled', 'start' => '2026-09-01', 'record' => 'recSTUDENTSZ00001' ) ) ) ), 'recSCH00000000001', '2026-11-01 10:00:00' );
wpcpm_test_batch( 63, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.uni2@example.org', array( 'record_id' => 'recREPORTSZ000001', 'state' => 'created' ) ) ), 'recSCH00000000001', '2026-11-02 10:00:00' );
$students_ids = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
$students_run = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'an enrollment keyed by its Reports record: the export lists the rows that name it by its own key and by its Students record', array( in_array( $lists_all . '-61-1', $students_ids, true ), in_array( $lists_all . '-62-1', $students_ids, true ), in_array( $lists_all . '-63-1', $students_ids, true ) ), array( true, true, true ) );
ck( 'and the answer is done with nothing retained only when all three rows are blanked whole', array( end( $students_run )['done'] && ! end( $students_run )['items_retained'], wpcpm_test_rows_of( 61 )[0]['name'], wpcpm_test_rows_of( 62 )[0]['name'], wpcpm_test_rows_of( 63 )[0]['name'], wpcpm_test_where( 'zdzblo.uni2@example.org' ) ), array( true, 'Erased', 'Erased', 'Erased', array() ) );

// An enrollment keyed on the site, whose Reports record and Students record rows of a list name.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$by_both = enroll(
	'enrSITE000000008X',
	51,
	'zdzblo.uni3@example.org',
	'Źdźbło Łąkowe',
	array(
		'state'       => 'graduated',
		'institution' => 'recSCH00000000001',
		'airtable'    => array( 'students' => 'recSTUDENTSY00001', 'reports' => 'recREPORTSY000001', 'feedback' => '' ),
	)
);
wpcpm_test_batch( 64, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.uni3@example.org', array( 'record_id' => 'recREPORTSY000001', 'state' => 'created' ) ), wpcpm_test_list_row( 2, 'Zdzblo Lakowe', 'zdzblo.uni3@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'record' => 'recSTUDENTSY00001' ) ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
$both_ids = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
$both_run = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'an enrollment keyed on the site: a row naming its Reports record and one naming its Students record are exported and blanked', array( in_array( $lists_all . '-64-1', $both_ids, true ), in_array( $lists_all . '-64-2', $both_ids, true ), wpcpm_test_rows_of( 64 )[0]['name'], wpcpm_test_rows_of( 64 )[1]['name'], end( $both_run )['done'] && ! end( $both_run )['items_retained'] ), array( true, true, 'Erased', 'Erased', true ) );

// An enrollment erased by an earlier call: its row by record, still in a finished list, is blanked by the next one.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
wpcpm_test_batch( 65, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.school@example.org', array( 'record_id' => $e1, 'state' => 'created' ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
$earlier = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'an enrollment erased by an earlier call: its row by record is blanked by the next one', array( WPCPM_Enrollments::get( $p1 )['name'], wpcpm_test_rows_of( 65 )[0]['name'], wpcpm_test_rows_of( 65 )[0]['email'], end( $earlier )['done'] && ! end( $earlier )['items_retained'] ), array( 'Erased', 'Erased', '', true ) );

// An enrollment erased by an earlier call, keyed by its Reports record: a row that names its Students record, added to a
// finished list since, is blanked by the next call.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
enroll( 'recREPORTSZ000003', 51, 'zdzblo.uni5@example.org', 'Źdźbło Łąkowe', array( 'state' => 'graduated', 'institution' => 'recSCH00000000001', 'airtable' => array( 'students' => 'recSTUDENTSZ00003', 'reports' => 'recREPORTSZ000003', 'feedback' => '' ) ) );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
wpcpm_test_batch( 66, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.uni5@example.org', array( 'record_id' => 'recSTUDENTSZ00003' ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
$earlier_students = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'an enrollment erased by an earlier call and keyed by its Reports record: a row naming its Students record is blanked by the next call', array( wpcpm_test_rows_of( 66 )[0]['name'], end( $earlier_students )['done'] && ! end( $earlier_students )['items_retained'] ), array( 'Erased', true ) );

// A call that cannot finish an enrollment (a note that will not delete) has blanked the rows that name it by its
// Students record already, before it left the enrollment for the next call.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$stuck_id   = enroll( 'recREPORTSZ000004', 51, 'zdzblo.uni6@example.org', 'Źdźbło Łąkowe', array( 'state' => 'graduated', 'institution' => 'recSCH00000000001', 'airtable' => array( 'students' => 'recSTUDENTSZ00004', 'reports' => 'recREPORTSZ000004', 'feedback' => '' ) ) );
$stuck_note = made( WPCPM_Person_Notes::add( 'recREPORTSZ000004', 'A note that will not delete', 9 ), 'the note of the stuck enrollment' );
wpcpm_test_batch( 66, 'done', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo.uni6@example.org', array( 'record_id' => 'recSTUDENTSZ00004' ) ) ), 'recSCH00000000001', '2026-10-01 10:00:00' );
$GLOBALS['refuse_calls'] = array( 'wp_delete_post ' . $stuck_note );
$stuck_first             = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$GLOBALS['refuse_calls'] = array();

ck( 'a call that leaves an enrollment for the next one has blanked the rows that name it by its Students record', array( $stuck_first['items_retained'], WPCPM_Enrollments::get( $stuck_id )['name'], wpcpm_test_rows_of( 66 )[0]['name'] ), array( true, 'Źdźbło Łąkowe', 'Erased' ) );

// Rows of other people whose record only resembles the key: in a finished list and in a staged one, left byte for byte.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$like = array(
	'case'   => strtolower( $e1 ),
	'upper'  => strtoupper( $e1 ),
	'prefix' => substr( $e1, 0, -1 ),
	'suffix' => $e1 . '0',
	'pre-x'  => 'x' . $e1,
	'inner'  => 'students:' . $e1,
);
$like_rows = array();
$like_line = 1;

foreach ( $like as $what => $value ) {
	$like_rows[] = wpcpm_test_list_row( $like_line++, 'Other ' . $what, 'other.' . $what . '@example.org', array( 'record_id' => $value ) );
	$like_rows[] = wpcpm_test_list_row( $like_line++, 'Other detail ' . $what, 'other.d.' . $what . '@example.org', array( 'verdict' => 'exists-here', 'record_id' => '', 'detail' => array( 'name' => 'Other', 'record' => $value ) ) );
}

wpcpm_test_batch( 66, 'done', $like_rows, 'recSCH00000000001', '2026-11-03 10:00:00' );
wpcpm_test_batch( 67, 'staged', $like_rows, 'recSCH00000000001', wpcpm_test_ago( 2 ) );
$like_before_66 = wpcpm_test_post_now( 66 );
$like_before_67 = wpcpm_test_post_now( 67 );
$like_ids       = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
$like_run       = wpcpm_test_erase_until_done( 'zdzblo@example.org' );
$like_theirs    = array_values( array_filter( $like_ids, static function ( $id ) { return false !== strpos( $id, '-66-' ) || false !== strpos( $id, '-67-' ); } ) );

ck( 'rows whose record only resembles the key (case, prefix, suffix, a key inside a longer value): not exported, not written, and a staged list of them holds nothing back', array( $like_theirs, wpcpm_test_post_now( 66 ) === $like_before_66, wpcpm_test_post_now( 67 ) === $like_before_67, end( $like_run )['done'] && ! end( $like_run )['items_retained'], WPCPM_Enrollments::get( $p1 )['name'] ), array( array(), true, true, true, 'Erased' ) );

// An enrollment another account holds, stored at the person's address: its rows by record are not the person's.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch(
	72,
	'done',
	array(
		wpcpm_test_list_row( 1, 'Student B', 'student.b@example.org', array( 'record_id' => $e5 ) ),
		wpcpm_test_list_row( 2, 'Student B again', 'student.b2@example.org', array( 'verdict' => 'exists-here', 'record_id' => '', 'detail' => array( 'name' => 'Student B', 'record' => $e5 ) ) ),
	),
	'recSCH00000000001',
	'2026-11-05 10:00:00'
);
$other_before = wpcpm_test_post_now( 72 );
$other_ids    = array_column( of_group( export_all( 'zdzblo@example.org' )['items'], $lists_all ), 'item_id' );
$other_run    = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'another account\'s enrollment at the address: its rows by record are not exported and not written', array( array_values( array_filter( $other_ids, static function ( $id ) { return false !== strpos( $id, '-72-' ); } ) ), wpcpm_test_post_now( 72 ) === $other_before, end( $other_run )['done'] ), array( array(), true, true ) );

echo "\n=== The names of an erased enrollment, by school ===\n";

// The person holds enrollments at two schools under two spellings; finished lists of three schools warn of both names.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
enroll( 'enrSITE000000009X', 51, 'zdzblo.other.school@example.org', 'Zdzisia Łąkowa', array( 'state' => 'graduated', 'institution' => 'recSCH00000000005' ) );
$warn = static function ( $school, $id ) {
	wpcpm_test_batch(
		$id,
		'done',
		array(
			wpcpm_test_list_row( 1, 'Near One ' . $id, 'near.one.' . $id . '@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ),
			wpcpm_test_list_row( 2, 'Near Two ' . $id, 'near.two.' . $id . '@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Zdzisia Łąkowa' ) ) ),
		),
		$school,
		'2026-12-01 08:00:00'
	);
};
$warn( 'recSCH00000000001', 81 );
$warn( 'recSCH00000000005', 82 );
$warn( 'recSCH00000000007', 83 );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
$nears = array();

foreach ( array( 81, 82, 83 ) as $near_batch ) {
	$nears[ $near_batch ] = array_map( static function ( $r ) { return $r['detail']['near']; }, wpcpm_test_rows_of( $near_batch ) );
}

ck( 'each name is blank in the lists of its own school only', $nears, array( 81 => array( '', 'Zdzisia Łąkowa' ), 82 => array( 'Źdźbło Łąkowe', '' ), 83 => array( 'Źdźbło Łąkowe', 'Zdzisia Łąkowa' ) ) );

// A name only the person's own row carries, under a spelling no enrollment has: blank as a near name in its own school only.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 69, 'done', array( wpcpm_test_list_row( 1, 'Zdzisław Ł.', 'zdzblo@example.org' ) ), 'recSCH00000000001', '2026-11-02 10:00:00' );
wpcpm_test_batch( 70, 'done', array( wpcpm_test_list_row( 1, 'Other Five', 'other.five@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Zdzisław Ł.' ) ) ) ), 'recSCH00000000005', '2026-11-03 10:00:00' );
wpcpm_test_batch( 71, 'done', array( wpcpm_test_list_row( 1, 'Other One', 'other.one@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Zdzisław Ł.' ) ) ) ), 'recSCH00000000001', '2026-11-04 10:00:00' );
$spelling = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'the spelling of the person\'s own row is blanked as a near name in its own school only', array( wpcpm_test_rows_of( 69 )[0]['name'], wpcpm_test_rows_of( 71 )[0]['detail']['near'], wpcpm_test_rows_of( 70 )[0]['detail']['near'], end( $spelling )['done'] && ! end( $spelling )['items_retained'] ), array( 'Erased', '', 'Zdzisław Ł.', true ) );

echo "\n=== A list still being made keeps only the enrollment ===\n";

// A list being created whose only mention of the person is another student's resembling-name warning.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 70, 'creating', array( wpcpm_test_list_row( 1, 'Zdzbło Łąkowski', 'namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'held', 'held' => true, 'manager_reason' => 'account on this site', 'record_id' => '', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ), wpcpm_test_list_row( 2, 'Ola Nowa', 'ola@example.org', array( 'state' => 'pending', 'record_id' => '' ) ) ), 'recSCH00000000001', wpcpm_test_ago( 2 ) );
$keeps_first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
$keeps_after = array( 'enrollment' => WPCPM_Enrollments::get( $p1 )['name'], 'application' => isset( $GLOBALS['posts'][901] ), 'own row' => wpcpm_test_rows_of( 42 )[1]['name'], 'account' => isset( $GLOBALS['umeta'][51]['wpcpm_flash'] ), 'list' => wpcpm_test_rows_of( 70 )[0]['detail']['near'] );

ck( 'the first call erases everything of the person but the enrollment and the list\'s own mention of it', array( $keeps_after, $keeps_first['items_removed'] ), array( array( 'enrollment' => 'Źdźbło Łąkowe', 'application' => false, 'own row' => 'Erased', 'account' => false, 'list' => 'Źdźbło Łąkowe' ), true ) );
ck( 'and says the enrollment was kept, by its school and the day the list was made, retained and done', array( $keeps_first['messages'], $keeps_first['items_retained'], $keeps_first['done'] ), array( array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 2 ) ) ), true, true ) );

$keeps_again = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a second call with the list still being created keeps the enrollment again, says the same and writes nothing more', array( WPCPM_Enrollments::get( $p1 )['name'], $keeps_again['messages'], $keeps_again['items_removed'], $keeps_again['items_retained'] ), array( 'Źdźbło Łąkowe', array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 2 ) ) ), false, true ) );

$GLOBALS['pmeta'][70][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$keeps_last = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'once the list is done a later call erases the enrollment and blanks the list\'s mention, with nothing retained', array( WPCPM_Enrollments::get( $p1 )['name'], wpcpm_test_rows_of( 70 )[0]['detail']['near'], end( $keeps_last )['done'] && ! end( $keeps_last )['items_retained'] ), array( 'Erased', '', true ) );

// Two enrollments, each named by a list of its own school: each is said, once.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
enroll( 'enrSITE000000009X', 51, 'zdzblo.other.school@example.org', 'Źdźbło Ł.', array( 'state' => 'graduated', 'institution' => 'recSCH00000000005' ) );
wpcpm_test_batch( 72, 'staged', array( wpcpm_test_list_row( 1, 'Zdzbło Łąkowski', 'namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'pending', 'record_id' => '', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) ) ), 'recSCH00000000001', wpcpm_test_ago( 2 ) );
wpcpm_test_batch( 73, 'creating', array( wpcpm_test_list_row( 1, 'Someone', 'someone@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Ł.', 'record' => 'enrSITE000000009X' ) ) ) ), 'recSCH00000000005', wpcpm_test_ago( 2 ) );
$keeps_two = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'two enrollments kept by two lists: each sentence once, with its own school', $keeps_two['messages'], array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 2 ) ), wpcpm_test_hold_line( 'a school', wpcpm_test_ago_day( 2 ) ) ) );

// A list staged for the enrollment by the record its detail names, at another address.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 68, 'staged', array( wpcpm_test_list_row( 1, 'Z. Lakowe', 'zl.other@example.org', array( 'verdict' => 'exists-here', 'record_id' => '', 'state' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'status' => 'Active', 'start' => '2026-10-01', 'record' => $e1 ) ) ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
$detail_first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a staged list naming the enrollment only by the record its detail holds keeps it, and says why', array( WPCPM_Enrollments::get( $p1 )['name'] !== 'Erased', (bool) $detail_first['items_retained'], $detail_first['messages'] ), array( true, true, array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 1 ) ) ) ) );

$GLOBALS['pmeta'][68][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$detail_rest = wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'once it is done the next call erases the enrollment and blanks that row', array( WPCPM_Enrollments::get( $p1 )['name'], wpcpm_test_rows_of( 68 )[0]['name'], wpcpm_test_rows_of( 68 )[0]['email'], end( $detail_rest )['done'] && ! end( $detail_rest )['items_retained'] ), array( 'Erased', 'Erased', '', true ) );

// An enrollment keyed by its Reports record is kept by a list that names it by its Students record.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$kept_students = enroll( 'recREPORTSZ000002', 51, 'zdzblo.uni4@example.org', 'Zdzisia Listowa', array( 'state' => 'graduated', 'institution' => 'recSCH00000000001', 'airtable' => array( 'students' => 'recSTUDENTSZ00002', 'reports' => 'recREPORTSZ000002', 'feedback' => '' ) ) );
wpcpm_test_batch( 66, 'staged', array( wpcpm_test_list_row( 1, 'Kto Inny', 'kto.inny@example.org', array( 'record_id' => 'recSTUDENTSZ00002', 'state' => 'pending' ) ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
$kept_first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'an enrollment keyed by its Reports record is kept by a list that names it by its Students record, and the other enrollment is erased', array( WPCPM_Enrollments::get( $kept_students )['name'], WPCPM_Enrollments::get( $p1 )['name'], $kept_first['messages'] ), array( 'Zdzisia Listowa', 'Erased', array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 1 ) ) ) ) );

$GLOBALS['pmeta'][66][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );

ck( 'once that list is done the next call erases the enrollment and blanks the row that named its Students record', array( WPCPM_Enrollments::get( $kept_students )['name'], wpcpm_test_rows_of( 66 )[0]['name'] ), array( 'Erased', 'Erased' ) );

echo "\n=== A list that has not changed for more than seven days holds nothing ===\n";

$old_made   = gmdate( 'Y-m-d H:i:s', $GLOBALS['suite_clock'] - 9 * DAY_IN_SECONDS );
$old_day    = substr( $old_made, 0, 10 );
$by_key     = wpcpm_test_list_row( 1, 'Zdzibor Inny', 'zdzibor.inny@example.org', array( 'record_id' => $e1, 'state' => 'creating' ) );
$by_address = wpcpm_test_list_row( 2, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'state' => 'pending', 'record_id' => '' ) );
$by_near    = wpcpm_test_list_row( 1, 'Zdzbło Łąkowski', 'namesake@example.org', array( 'verdict' => 'near-name', 'state' => 'pending', 'record_id' => '', 'detail' => array( 'near' => 'Źdźbło Łąkowe' ) ) );
$stale_rows = array( $by_key, $by_address );

// What names the person in the list decides which step says it: the enrollment's key, the address, or both.
foreach ( array( array( 'creating', array( $by_key ), 'by the key of the enrollment' ), array( 'staged', array( $by_key ), 'by the key of the enrollment' ), array( 'creating', array( $by_address ), 'by the address' ), array( 'staged', $stale_rows, 'by the key and the address' ), array( 'creating', array( $by_near ), 'by a resembling name' ) ) as $stale_case ) {
	list( $stale_state, $stale_in, $stale_by ) = $stale_case;
	wpcpm_test_lists_world();
	$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
	wpcpm_test_batch( 75, $stale_state, $stale_in, 'recSCH00000000001', $old_made, 8 );
	$stale_before = wpcpm_test_post_now( 75 );
	$stale_run    = wpcpm_test_erase_until_done( 'zdzblo@example.org' );
	$stale_first  = reset( $stale_run );

	ck( 'a list ' . $stale_state . ' for 8 days that names the person ' . $stale_by . ' holds nothing: the enrollment and the rest are erased, the list is left as it is', array( WPCPM_Enrollments::get( $p1 )['name'], isset( $GLOBALS['posts'][901] ), wpcpm_test_post_now( 75 ) === $stale_before, $stale_first['done'] ), array( 'Erased', false, true, true ) );
	ck( 'and the first call says once that its names were not erased, with the school and the day the list was made', array( $stale_first['messages'], $stale_first['items_retained'] ), array( array( wpcpm_test_stale_line( 'School A', $old_day ) ), true ) );
}

wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$six_made = wpcpm_test_ago( 6 );
wpcpm_test_batch( 75, 'creating', $stale_rows, 'recSCH00000000001', $six_made );
$fresh_run = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list creating for 6 days still holds the enrollment, and says the hold', array( WPCPM_Enrollments::get( $p1 )['name'], $fresh_run['messages'] ), array( 'Źdźbło Łąkowe', array( wpcpm_test_hold_line( 'School A', substr( $six_made, 0, 10 ) ) ) ) );

// Defensive: production never moves a list's modified time past its date today. Were something to, a list made nine days
// ago and changed 6 days ago would still hold, and the check keeps that term of the rule.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 75, 'creating', $stale_rows, 'recSCH00000000001', $old_made, 6 );
$changed_run = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'defensive, for a modified time production does not write today: a list made 9 days ago and changed 6 days ago still holds the enrollment, and says the hold', array( WPCPM_Enrollments::get( $p1 )['name'], $changed_run['messages'] ), array( 'Źdźbło Łąkowe', array( wpcpm_test_hold_line( 'School A', $old_day ) ) ) );

// The same one the call before it settled: the stamp of the day it was confirmed counts as a change.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 75, 'creating', $stale_rows, 'recSCH00000000001', $old_made, 8 );
$GLOBALS['pmeta'][75][ WPCPM_Institution_Import::META_SETTLED_AT ] = array( (string) ( $GLOBALS['suite_clock'] - DAY_IN_SECONDS ) );
$settled_run = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list whose last stamp is a day old holds the enrollment, whatever its own date', array( WPCPM_Enrollments::get( $p1 )['name'], $settled_run['messages'] ), array( 'Źdźbło Łąkowe', array( wpcpm_test_hold_line( 'School A', $old_day ) ) ) );

echo "\n=== What a list that has not finished says, and to whom ===\n";

/** The sentence for a list that has not finished importing and names the person only by a record: its school and the day it was made. */
function wpcpm_test_names_line( $school, $made ) {
	return sprintf( 'A list of students for %1$s made on %2$s still names this person and has not finished importing. Finish or remove that list, then erase this person\'s data again.', $school, $made );
}

/** Every sentence of several answers, each once, as WordPress shows them. */
function wpcpm_test_all_messages( array $answers ) {
	$all = array();
	foreach ( $answers as $answer ) {
		$all = array_merge( $all, $answer['messages'] );
	}
	return array_values( array_unique( $all ) );
}

/** A row of a list that names an enrollment only by its key, at another student's address. */
function wpcpm_test_row_naming( $key ) {
	return wpcpm_test_list_row( 1, 'Someone Else', 'someone.else@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'X', 'record' => $key ) ) );
}

// A list that names the person only by a record, and holds no row at their address, does not say it holds the address.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$names_d1 = enroll( 'recREPORTSD000001', 51, 'zdzblo.d1@example.org', 'Źdźbło Łąkowe', array( 'state' => 'graduated', 'institution' => 'recSCH00000000001', 'airtable' => array( 'students' => 'recSTUDENTSD00001', 'reports' => 'recREPORTSD000001', 'feedback' => '' ) ) );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
wpcpm_test_batch( 101, 'staged', array( wpcpm_test_list_row( 1, 'Someone Else', 'someone.else@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'record' => 'recSTUDENTSD00001' ) ) ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
$names_first = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a fresh list that names an enrollment erased already only by its Students record, with no row at the address, says it still names the person, with its school and its day, and is not the address sentence', array( $names_first['messages'], $names_first['items_retained'], $names_first['done'], WPCPM_Enrollments::get( $names_d1 )['name'] ), array( array( wpcpm_test_names_line( 'School A', wpcpm_test_ago_day( 1 ) ) ), true, true, 'Erased' ) );
ck( 'and says it once more on the next call, with nothing written to the list', array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' )['messages'] ), array( array( wpcpm_test_names_line( 'School A', wpcpm_test_ago_day( 1 ) ) ) ) );

// One fresh list with a row at the address and, after it, a row that names the erased enrollment by its key: the sentence
// for a list that holds the address, whichever row comes first.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
wpcpm_test_batch( 121, 'staged', array( wpcpm_test_list_row( 2, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'state' => 'pending', 'record_id' => '' ) ), wpcpm_test_row_naming( $e1 ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
ck( 'one fresh list with a row at the address first and a row naming the erased enrollment by its key after it says the sentence for a list that holds the address, and only that', WPCPM_People_Privacy::erase( 'zdzblo@example.org' )['messages'], array( $list_line ) );

// The same list at a school the index holds no name for: "a school", never the school's record.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$names_e = enroll( 'recREPORTSD000002', 51, 'zdzblo.d2@example.org', 'Źdźbło Łąkowe', array( 'state' => 'graduated', 'institution' => 'recSCH00000000005', 'airtable' => array( 'students' => 'recSTUDENTSD00002', 'reports' => 'recREPORTSD000002', 'feedback' => '' ) ) );
wpcpm_test_erase_until_done( 'zdzblo@example.org' );
wpcpm_test_batch( 102, 'staged', array( wpcpm_test_list_row( 1, 'Someone Else', 'someone.else@example.org', array( 'verdict' => 'exists-here', 'state' => 'blocked', 'record_id' => '', 'detail' => array( 'name' => 'Źdźbło Łąkowe', 'record' => 'recSTUDENTSD00002' ) ) ) ), 'recSCH00000000005', wpcpm_test_ago( 1 ) );

ck( 'a list at a school the index holds no name for is said as "a school" in the sentence for a list that names the person by a record', WPCPM_People_Privacy::erase( 'zdzblo@example.org' )['messages'], array( wpcpm_test_names_line( 'a school', wpcpm_test_ago_day( 1 ) ) ) );

// The stale sentence, for a school with no name.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 103, 'creating', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'state' => 'pending', 'record_id' => '' ) ) ), 'recSCH00000000005', wpcpm_test_ago( 9 ) );
ck( 'a list at a school the index holds no name for, unchanged for nine days, is said as "a school" in the stale sentence', wpcpm_test_all_messages( wpcpm_test_erase_until_done( 'zdzblo@example.org' ) ), array( wpcpm_test_stale_line( 'a school', wpcpm_test_ago_day( 9 ) ) ) );

// A fresh list that holds the person's address still says it holds the address.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 104, 'creating', array( wpcpm_test_list_row( 1, 'Źdźbło Łąkowe', 'zdzblo@example.org', array( 'state' => 'pending', 'record_id' => '' ) ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
ck( 'a fresh list that holds the address says so, and the sentence for a record is not said beside it', wpcpm_test_all_messages( array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) ) ), array( $list_line ) );

// A list unchanged for more than seven days that names nobody of the person is not said.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 105, 'staged', array( wpcpm_test_list_row( 1, 'Other Person', 'other.person@example.org' ) ), 'recSCH00000000007', wpcpm_test_ago( 9 ) );
ck( 'a stale list that holds nobody of the person is not said', wpcpm_test_all_messages( wpcpm_test_erase_until_done( 'zdzblo@example.org' ) ), array() );

// Two fresh lists of the enrollment's school name it by its key: it is kept, said once, and neither list's sentence for an address or a record is said.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 106, 'staged', array( wpcpm_test_row_naming( $e1 ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
wpcpm_test_batch( 107, 'creating', array( wpcpm_test_row_naming( $e1 ) ), 'recSCH00000000001', wpcpm_test_ago( 2 ) );
$two_fresh = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'two fresh lists that keep the enrollment: it is kept, and the answer is the hold sentence for the first of them and nothing else', array( $two_fresh['messages'], WPCPM_Enrollments::get( $p1 )['name'] ), array( array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 1 ) ) ), 'Źdźbło Łąkowe' ) );

// An enrollment with no school is kept by a list of a school, and said with that list's school.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
$no_school = enroll( 'recREPORTSE000003', 51, 'zdzblo.e3@example.org', 'Źdźbło E', array( 'state' => 'graduated', 'institution' => '' ) );
wpcpm_test_batch( 108, 'creating', array( wpcpm_test_row_naming( 'recREPORTSE000003' ) ), 'recSCH00000000001', wpcpm_test_ago( 1 ) );
$no_school_run = WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'an enrollment with no school is said with the school of the list that keeps it', array( in_array( wpcpm_test_hold_line( 'School A', wpcpm_test_ago_day( 1 ) ), $no_school_run['messages'], true ), WPCPM_Enrollments::get( $no_school )['name'] ), array( true, 'Źdźbło E' ) );

// A list being created, made nine days ago and confirmed an hour ago (the stamp the site writes when it is confirmed), holds.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 109, 'creating', array( wpcpm_test_row_naming( $e1 ) ), 'recSCH00000000001', wpcpm_test_ago( 9 ) );
$GLOBALS['pmeta'][109][ WPCPM_Institution_Create::META_CONFIRMED_AT ] = array( (string) ( $GLOBALS['suite_clock'] - 3600 ) );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list made nine days ago and confirmed an hour ago keeps the enrollment', WPCPM_Enrollments::get( $p1 )['name'], 'Źdźbło Łąkowe' );

// A list whose newest time is exactly seven days ago is not stale yet. The call reads the clock itself, so the second
// is the one the stamp is written in.
wpcpm_test_lists_world();
$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );
wpcpm_test_batch( 110, 'staged', array( wpcpm_test_row_naming( $e1 ) ), 'recSCH00000000001', wpcpm_test_ago( 20 ) );
$second = time();
while ( time() === $second ) {
	usleep( 2000 );
}
$GLOBALS['pmeta'][110][ WPCPM_Institution_Import::META_SETTLED_AT ] = array( (string) ( time() - 7 * DAY_IN_SECONDS ) );
WPCPM_People_Privacy::erase( 'zdzblo@example.org' );

ck( 'a list whose newest time is exactly seven days ago still keeps the enrollment', WPCPM_Enrollments::get( $p1 )['name'], 'Źdźbło Łąkowe' );

echo "\n=== An application the mentor record comes to name during the call ===\n";

// The record is made active and names a new application while the call is on it; the request's own copy of the record's
// meta is the one the first read left, with the query cache off and on. The application is erased all the same.
$mentor_key = WPCPM_Mentor_Records::get( $pm1 )['key'];

foreach ( array( false, true ) as $cache_on ) {
	wpcpm_test_lists_world();
	$GLOBALS['qcache_on'] = $cache_on;
	$GLOBALS['qcache']    = array();
	$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ]  = array( 'done' );
	$GLOBALS['pmeta'][ $pm1 ][ WPCPM_Mentor_Records::META_STATE ] = array( WPCPM_Mentor_Records::INACTIVE );
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'update_post_meta ' . $p1 . ' _wpcpm_erasing',
		'log'   => array(),
		'call'  => static function () use ( $pm1, $mentor_key ) {
			$copy = $GLOBALS['pmeta'][ $pm1 ];
			wpcpm_test_application( 904, 'selected', array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo.again@example.org', 'profile' => 'zdzblo-mentor-example' ), '2026-12-10 09:00:00', array( array( 'event' => 'submitted', 'at' => 1797000000, 'actor' => 0, 'note' => '' ) ), 'MAPP-2026-0904' );
			WPCPM_Mentor_Records::set_state( $mentor_key, WPCPM_Mentor_Records::ACTIVE, array( 'actor' => 9, 'ground' => 'manager' ) );
			WPCPM_Mentor_Records::patch( $pm1, array( 'application' => 904 ), 9, 'manager' );
			$GLOBALS['meta_copy'][ $pm1 ] = $copy;
		},
	);
	$cache_calls = array( WPCPM_People_Privacy::erase( 'zdzblo@example.org' ) );
	$cache_fired = ! $GLOBALS['sweep']['armed'];
	$GLOBALS['sweep'] = null;
	$cache_calls      = array_merge( $cache_calls, wpcpm_test_erase_until_done( 'zdzblo@example.org' ) );

	ck( 'with the query cache ' . ( $cache_on ? 'on' : 'off' ) . ' and a stale copy of the record\'s meta: the application the record came to name is erased', array( $cache_fired, isset( $GLOBALS['posts'][904] ), end( $cache_calls )['done'] && ! end( $cache_calls )['items_retained'] ), array( true, false, true ) );
	$GLOBALS['qcache_on'] = false;
	$GLOBALS['qcache']    = array();
}

echo "\n=== What a call reads of the lists ===\n";

// One call of the suite's person with no other list, and with fifty more finished lists of twenty rows each at another
// school: a finished list's rows are read four times and no oftener, and the queries do not grow with the lists.
$list_cost = array();

foreach ( array( 0, 50 ) as $more_lists ) {
	wpcpm_test_lists_world();
	$GLOBALS['pmeta'][43][ WPCPM_Institution_Import::META_STATE ] = array( 'done' );

	for ( $more = 0; $more < $more_lists; $more++ ) {
		$more_rows = array();

		for ( $more_line = 1; $more_line <= 20; $more_line++ ) {
			$more_rows[] = wpcpm_test_list_row( $more_line, 'Student ' . $more . '-' . $more_line, 's' . $more . '-' . $more_line . '@example.org' );
		}

		wpcpm_test_batch( 1000 + $more, 'done', $more_rows, 'recSCH00000000007', '2026-11-20 10:00:00' );
	}

	$GLOBALS['queries'] = array();
	$row_reads          = 0;
	$GLOBALS['meta_snapshot'] = static function ( $id, $key ) use ( &$row_reads ) {
		if ( WPCPM_Institution_Import::META_ROWS === $key ) {
			++$row_reads;
		}
	};
	WPCPM_People_Privacy::erase( 'zdzblo@example.org' );
	unset( $GLOBALS['meta_snapshot'] );
	$list_cost[] = array( $row_reads, count( $GLOBALS['queries'] ) );
}

// 67 queries since fix 6: the read-back of each of the three enrollments asks for its mentors' notes, its calls and
// its history again, and the mentor record's for its history again.
ck( 'a call reads the rows of a finished list four times: 17 reads with the suite\'s own lists, 217 with fifty more, and the same 67 queries', $list_cost, array( array( 17, 67 ), array( 217, 67 ) ) );

echo "\n=== The writers outside the stores: under the record's lock, a record being erased or erased refused ===\n";

// The doubles the writers of a mentor's notes ask for past what this suite loads, each only where the suite has none:
// an account as WordPress hands one, the plugin's roles, the mentors' lists, a handler's nonce, the page it goes back
// to and its stop, and the Need help? note's gate and day's limit.
if ( ! class_exists( 'WP_User', false ) ) {
	class WP_User {
		public $ID           = 0;
		public $display_name = '';
		public $user_email   = '';

		public function __construct( $id = 0, $name = '' ) {
			$this->ID           = (int) $id;
			$this->display_name = (string) $name;
		}

		public function exists() {
			return $this->ID > 0;
		}
	}
}

if ( ! class_exists( 'WPCPM_Roles', false ) ) {
	class WPCPM_Roles {
		const CAP_MANAGE   = 'wpcpm_manage_program';
		const ROLE_MENTOR  = 'wpcpm_mentor';
		const ROLE_STUDENT = 'wpcpm_student';

		public static function resolve_user( $user = null ) {
			if ( $user instanceof WP_User ) {
				return $user;
			}

			$found = isset( $GLOBALS['users'][ null === $user ? get_current_user_id() : (int) $user ] ) ? $GLOBALS['users'][ null === $user ? get_current_user_id() : (int) $user ] : null;

			return null === $found ? null : new WP_User( $found->ID, $found->display_name );
		}

		public static function user_has_role( $user, $role ) {
			return $user instanceof WP_User && isset( $GLOBALS['fix6_roles'][ $user->ID ] ) && in_array( $role, $GLOBALS['fix6_roles'][ $user->ID ], true );
		}
	}
}

if ( ! class_exists( 'WPCPM_Mentors_Dashboard', false ) ) {
	class WPCPM_Mentors_Dashboard {
		public static function get_mentees( $mentor_id ) {
			return isset( $GLOBALS['fix6_mentees'][ (int) $mentor_id ] ) ? $GLOBALS['fix6_mentees'][ (int) $mentor_id ] : array();
		}

		public static function page_url() {
			return '';
		}

		// The Report Cards frame sends a save back through the view's own address; the stand-in has none, so the
		// caller falls back to the page address.
		public static function view_card_url( string $card, int $mentor_id = 0, string $item = '', array $args = array() ): string {
			return '';
		}
	}
}

if ( ! class_exists( 'WPCPM_Student_Questions', false ) ) {
	class WPCPM_Student_Questions {
		public static function mentor_of( $student_user_id ) {
			return isset( $GLOBALS['fix6_mentor_of'][ (int) $student_user_id ] ) ? $GLOBALS['fix6_mentor_of'][ (int) $student_user_id ] : new WP_Error( 'wpcpm_no_record', 'This account is not linked to a student record yet.' );
		}
	}
}

if ( ! class_exists( 'WPCPM_Ceiling', false ) ) {
	class WPCPM_Ceiling {
		public static $held = array();

		public static function key( $name ) {
			return 'wpcpm_ceiling_' . $name;
		}

		public static function claim( $key, $max, $ttl ) {
			self::$held[ $key ] = ( isset( self::$held[ $key ] ) ? self::$held[ $key ] : 0 ) + 1;

			return true;
		}

		public static function release( $key, $ttl ) {
			--self::$held[ $key ];
		}
	}
}

/** A handler's stop: a redirect (its address) or a page that dies (its words and its status). */
class WPCPM_Test_Fix6_Left extends Exception {}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
		return 1;
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ) {
		throw new WPCPM_Test_Fix6_Left( 'died ' . ( is_int( $title ) ? $title : 0 ) . ': ' . $message );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302 ) {
		throw new WPCPM_Test_Fix6_Left( 'redirect: ' . $location );
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://education.example.org' . $path;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url ) {
		return $url . '?' . http_build_query( $args );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return user_can( get_current_user_id(), $capability );
	}
}

if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $text ) {
		return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $text );
	}
}

/** A handler run as a request runs it: how it stopped. */
function wpcpm_fix6_press( array $post, callable $handler ) {
	$_POST = $post;

	try {
		$handler();
	} catch ( WPCPM_Test_Fix6_Left $left ) {
		return $left->getMessage();
	} finally {
		$_POST = array();
	}

	return 'went on';
}

/** An address erased again until done, as `wpcpm_test_erase_until_done()` erases it: the last answer. */
function wpcpm_fix6_erased( $email ) {
	$answers = wpcpm_test_erase_until_done( $email );

	return end( $answers );
}

/** The posts of a type, by ID. */
function wpcpm_fix6_posts( $type ) {
	$ids = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post->post_type === $type ) {
			$ids[] = (int) $id;
		}
	}

	return $ids;
}

/** Another request played once in the moment before the nth take of a lock of one name. */
function wpcpm_fix6_at_take( $lock, $nth, callable $play ) {
	$GLOBALS['before_sreg_lock'] = array(
		$lock,
		static function () use ( $lock, $nth, $play ) {
			if ( $nth > 1 ) {
				wpcpm_fix6_at_take( $lock, $nth - 1, $play );

				return;
			}

			$play();
		},
	);
}

/** Another request that holds a lock of one name in the moment before the nth take of it: its token. */
function wpcpm_fix6_hold_at_take( $lock, $nth, &$token ) {
	wpcpm_fix6_at_take(
		$lock,
		$nth,
		static function () use ( $lock, &$token ) {
			$token = WPCPM_Lock::take( $lock, 30 );
		}
	);
}

/** The history rows of a key that still hold a reason or a note. */
function wpcpm_fix6_words( $key ) {
	$left = array();

	foreach ( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) as $row ) {
		foreach ( array( 'reason', 'note' ) as $word ) {
			if ( isset( $row['data'][ $word ] ) && '' !== $row['data'][ $word ] ) {
				$left[] = $row['data'][ $word ];
			}
		}
	}

	return $left;
}

$fix6_erasing = 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.';
$fix6_other   = 'mark-of-another-erasure';
$fix6_day     = gmdate( 'Y-m-d', time() + 10 * DAY_IN_SECONDS );

/**
 * A person of this section with one enrollment of their own and no account, Enrolled: the post, its key, the lock its
 * person is held by, as the eraser's `mark()` checks it.
 */
function wpcpm_fix6_person( $n, $email, array $over = array() ) {
	$key = sprintf( 'recFIXSIX%08d', $n );
	$id  = enroll( $key, 0, $email, 'Fix Six Person ' . $n, array_merge( array( 'state' => 'enrolled' ), $over ) );

	return array( $id, $key, WPCPM_Enrollments::lock_name( 0, $email ) );
}

// The graduation note (point 1). A later day with a note: the store's patch writes the day under the person's lock
// and lets it go; the note's row is written under a lock of its own, the person's taken again, from a fresh read.

$graduate_note = static function ( $key ) use ( $fix6_day ) {
	return WPCPM_Student_Graduation::graduate( $key, $fix6_day, array( 'actor' => 9, 'ground' => 'manager', 'note' => 'FIX6-GRADUATION-NOTE' ) );
};

wpcpm_test_eraser_world();
list( $g_id, $g_key, $g_lock ) = wpcpm_fix6_person( 1, 'fix6.grad.marked@example.org' );
// Another erasure marks the record in the moment between the day's write and the note.
wpcpm_fix6_at_take(
	$g_lock,
	2,
	static function () use ( $g_id, $fix6_other ) {
		update_post_meta( $g_id, '_wpcpm_erasing', $fix6_other );
	}
);
$g_answer = $graduate_note( $g_key );
$GLOBALS['before_sreg_lock'] = null;
ck(
	'graduate(), a later day with a note, the record marked by an erasure between the day and the note: the note is refused with the one sentence before its row, the day stays, the mark kept, the lock let go',
	array( is_wp_error( $g_answer ) ? array( $g_answer->get_error_code(), $g_answer->get_error_message() ) : $g_answer, wpcpm_fix6_words( $g_key ), WPCPM_Enrollments::get( $g_id )['graduates_on'], wpcpm_test_marks( $g_id ), WPCPM_Lock::until( $g_lock ) ),
	array( array( 'wpcpm_enr_erasing', $fix6_erasing ), array(), $fix6_day, array( $fix6_other ), 0 )
);

wpcpm_test_eraser_world();
list( $g_id, $g_key, $g_lock ) = wpcpm_fix6_person( 2, 'fix6.grad.erased@example.org' );
$g_erasure = null;
// The person's erasure runs whole in the moment between the day's write and the note.
wpcpm_fix6_at_take(
	$g_lock,
	2,
	static function () use ( &$g_erasure ) {
		$g_erasure = WPCPM_People_Privacy::erase( 'fix6.grad.erased@example.org' );
	}
);
$g_answer = $graduate_note( $g_key );
$GLOBALS['before_sreg_lock'] = null;
ck(
	'graduate(), the person erased whole between the day and the note: the erasure done with nothing retained, the note refused as an erased enrollment before its row, the record erased with no mark, the lock let go',
	array( $g_erasure, is_wp_error( $g_answer ) ? $g_answer->get_error_code() : $g_answer, wpcpm_fix6_words( $g_key ), WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( $g_id ) ), wpcpm_test_marks( $g_id ), WPCPM_Lock::until( $g_lock ) ),
	array( $done_clean, 'wpcpm_enr_erased', array(), true, array(), 0 )
);

wpcpm_test_eraser_world();
list( $g_id, $g_key, $g_lock ) = wpcpm_fix6_person( 3, 'fix6.grad.held@example.org' );
$g_token = '';
wpcpm_fix6_hold_at_take( $g_lock, 2, $g_token );
$g_answer = $graduate_note( $g_key );
$GLOBALS['before_sreg_lock'] = null;
$g_held  = WPCPM_Lock::until( $g_lock ) > 0;
WPCPM_Lock::release( $g_lock, $g_token );
ck(
	'graduate(), the person\'s lock held by another request when the note comes: the note is refused as a person being changed, no row, and the lock is the other request\'s alone',
	array( is_wp_error( $g_answer ) ? $g_answer->get_error_code() : $g_answer, wpcpm_fix6_words( $g_key ), $g_held, WPCPM_Lock::until( $g_lock ) ),
	array( 'wpcpm_person_locked', array(), true, 0 )
);

wpcpm_test_eraser_world();
list( $g_id, $g_key, $g_lock ) = wpcpm_fix6_person( 4, 'fix6.grad.clean@example.org' );
$g_under = null;
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_insert_post ',
	'skip'  => 1,
	'log'   => array(),
	'call'  => static function () use ( $g_lock, &$g_under ) {
		$g_under = WPCPM_Lock::until( $g_lock ) > 0;
	},
);
$g_answer = $graduate_note( $g_key );
$GLOBALS['sweep'] = null;
ck(
	'graduate(), a record that carries no mark: the note\'s row is written as before, while the person\'s lock is held, and the lock let go after it',
	array( $g_answer, wpcpm_fix6_words( $g_key ), $g_under, WPCPM_Lock::until( $g_lock ) ),
	array( 'scheduled', array( 'FIX6-GRADUATION-NOTE' ), true, 0 )
);

// A mentor's group note (point 2): a record being erased, or erased, is left out with nothing said about it; the note
// is written for the rest, each record's row under that record's lock; with nobody left it is refused as before.

/** A group session of mentor 61 with the given attendees: the post. */
function wpcpm_fix6_session( array $records ) {
	$call = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Group session' ) );

	update_post_meta( $call, WPCPM_Mentor_Calls::META_MENTOR, 61 );
	update_post_meta( $call, WPCPM_Mentor_Calls::META_CAPACITY, 5 );

	foreach ( $records as $user => $record ) {
		add_post_meta( $call, WPCPM_Mentor_Calls::META_STUDENT, $user );
		add_post_meta( $call, WPCPM_Mentor_Calls::META_RECORD, $record );
	}

	return $call;
}

/** The students a mentor's note is about, and its title. */
function wpcpm_fix6_note_of( $note ) {
	return is_int( $note ) && isset( $GLOBALS['posts'][ $note ] ) ? array( get_post_meta( $note, WPCPM_Mentor_Notes::META_STUDENT, false ), preg_replace( '/ - .*$/', '', $GLOBALS['posts'][ $note ]->post_title ) ) : $note;
}

$group_world = static function () {
	wpcpm_test_eraser_world();
	$GLOBALS['caps'][9][ WPCPM_Roles::CAP_MANAGE ] = true;

	if ( ! isset( $GLOBALS['users'][9] ) ) {
		wpcpm_test_user( 9, 'administrator@example.org', 'Administrator' );
	}
};

$group_world();
list( $ga_id, $ga_key ) = wpcpm_fix6_person( 11, 'fix6.group.a@example.org' );
list( $gb_id, $gb_key, $gb_lock ) = wpcpm_fix6_person( 12, 'fix6.group.b@example.org' );
update_post_meta( $ga_id, '_wpcpm_erasing', $fix6_other );
$ga_call  = wpcpm_fix6_session( array( 1101 => $ga_key, 1102 => $gb_key ) );
$ga_under = null;
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'call',
	'at'    => 'wp_insert_post ',
	'log'   => array(),
	'call'  => static function () use ( $gb_lock, &$ga_under ) {
		$ga_under = WPCPM_Lock::until( $gb_lock ) > 0;
	},
);
$ga_note = WPCPM_Mentor_Notes::add_for_records( $ga_call, 'FIX6-GROUP-NOTE', array( $ga_key, $gb_key ) );
$GLOBALS['sweep'] = null;
ck(
	'add_for_records(), one record on the session being erased: the note is written for the other alone, its title counting one, the post made while that record\'s lock is held, nothing said of the one left out, every lock let go',
	array( wpcpm_fix6_note_of( $ga_note ), $ga_under, WPCPM_Lock::until( $gb_lock ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'fix6.group.a@example.org' ) ) ),
	array( array( array( $gb_key ), 'Group session note, 1 students' ), true, 0, 0 )
);

$group_world();
list( $ga_id, $ga_key ) = wpcpm_fix6_person( 18, 'fix6.group.first@example.org' );
list( $gb_id, $gb_key ) = wpcpm_fix6_person( 19, 'fix6.group.later@example.org' );
update_post_meta( $gb_id, '_wpcpm_erasing', $fix6_other );
$ga_call = wpcpm_fix6_session( array( 1801 => $ga_key, 1802 => $gb_key ) );
$ga_note = WPCPM_Mentor_Notes::add_for_records( $ga_call, 'FIX6-GROUP-NOTE', array( $ga_key, $gb_key ) );
ck(
	'add_for_records(), the record being erased comes after the note was made for the first: it is left out, and the title counts the one student the note is written for',
	wpcpm_fix6_note_of( $ga_note ),
	array( array( $ga_key ), 'Group session note, 1 students' )
);

$group_world();
list( $ga_id, $ga_key ) = wpcpm_fix6_person( 13, 'fix6.group.erased@example.org' );
list( $gb_id, $gb_key ) = wpcpm_fix6_person( 14, 'fix6.group.kept@example.org' );
$ga_done = wpcpm_fix6_erased( 'fix6.group.erased@example.org' );
$ga_call = wpcpm_fix6_session( array( 1301 => $ga_key, 1302 => $gb_key ) );
$ga_note = WPCPM_Mentor_Notes::add_for_records( $ga_call, 'FIX6-GROUP-NOTE', array( $ga_key, $gb_key ) );
ck(
	'add_for_records(), one record on the session erased: the note is written for the other alone, nothing said of the erased one',
	array( $ga_done, wpcpm_fix6_note_of( $ga_note ) ),
	array( $done_clean, array( array( $gb_key ), 'Group session note, 1 students' ) )
);

$group_world();
list( $ga_id, $ga_key, $ga_lock ) = wpcpm_fix6_person( 15, 'fix6.group.alone@example.org' );
update_post_meta( $ga_id, '_wpcpm_erasing', $fix6_other );
$ga_call  = wpcpm_fix6_session( array( 1501 => $ga_key ) );
$ga_notes = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
$ga_note  = WPCPM_Mentor_Notes::add_for_records( $ga_call, 'FIX6-GROUP-NOTE', array( $ga_key ) );
ck(
	'add_for_records(), the one record on the session being erased: nobody is left, refused with its own refusal for that, and no note post was written at all, the lock let go',
	array( is_wp_error( $ga_note ) ? $ga_note->get_error_code() : $ga_note, wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ) === $ga_notes, WPCPM_Lock::until( $ga_lock ) ),
	array( 'wpcpm_note_nobody', true, 0 )
);

$group_world();
list( $ga_id, $ga_key ) = wpcpm_fix6_person( 16, 'fix6.group.held.a@example.org' );
list( $gb_id, $gb_key, $gb_lock ) = wpcpm_fix6_person( 17, 'fix6.group.held.b@example.org' );
$ga_call  = wpcpm_fix6_session( array( 1601 => $ga_key, 1602 => $gb_key ) );
$ga_notes = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
$gb_token = WPCPM_Lock::take( $gb_lock, 30 );
$ga_note  = WPCPM_Mentor_Notes::add_for_records( $ga_call, 'FIX6-GROUP-NOTE', array( $ga_key, $gb_key ) );
WPCPM_Lock::release( $gb_lock, $gb_token );
ck(
	'add_for_records(), a record\'s lock held by another request: the whole note is refused as a person being changed, and no note post is left',
	array( is_wp_error( $ga_note ) ? $ga_note->get_error_code() : $ga_note, wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ) === $ga_notes, WPCPM_Lock::until( WPCPM_Enrollments::lock_name( 0, 'fix6.group.held.a@example.org' ) ) ),
	array( 'wpcpm_person_locked', true, 0 )
);

// Fix 6b: an attendee's erasure run whole between that attendee's lock and the next one. The post was made with that
// attendee's row alone, so the erasure deletes it; under the next lock the post is read again and made again, and the
// note reaches the students still on it. No row is written to a deleted post, and the title counts the rows it holds.

/** The words of the mentor's notes a key's card shows. */
function wpcpm_fix6b_card( $key ) {
	return array_map(
		static function ( $note ) {
			return $note->post_content;
		},
		WPCPM_Mentor_Notes::get_notes( $key, WPCPM_Mentor_Notes::AUDIENCE_MENTOR )
	);
}

/** The meta left on post IDs from one on that hold no post: each ID's keys. */
function wpcpm_fix6b_orphans( $since ) {
	$left = array();

	foreach ( $GLOBALS['pmeta'] as $id => $rows ) {
		$rows = array_filter( (array) $rows );

		if ( (int) $id >= (int) $since && ! isset( $GLOBALS['posts'][ $id ] ) && array() !== $rows ) {
			$left[ (int) $id ] = array_keys( $rows );
		}
	}

	return $left;
}

/** The posts from one ID on whose title was written since a place in the writes' record. */
function wpcpm_fix6b_titled( $from, $since ) {
	$ids = array();

	foreach ( array_slice( $GLOBALS['calls'], $from ) as $call ) {
		if ( 'wp_update_post' === $call[0] && isset( $call[1]['post_title'], $call[1]['ID'] ) && (int) $call[1]['ID'] >= (int) $since ) {
			$ids[] = (int) $call[1]['ID'];
		}
	}

	return $ids;
}

/** A group note's session and audience, as its post holds them. */
function wpcpm_fix6b_note_meta( $note ) {
	return is_int( $note ) ? array( (int) get_post_meta( $note, WPCPM_Mentor_Notes::META_SESSION, true ), get_post_meta( $note, WPCPM_Mentor_Notes::META_AUDIENCE, true ) ) : $note;
}

$group_world();
list( $gr_a_id, $gr_a_key, $gr_a_lock ) = wpcpm_fix6_person( 90, 'fix6b.group.a@example.org' );
list( $gr_b_id, $gr_b_key, $gr_b_lock ) = wpcpm_fix6_person( 91, 'fix6b.group.b@example.org' );
$gr_call    = wpcpm_fix6_session( array( 9001 => $gr_a_key, 9002 => $gr_b_key ) );
$gr_since   = $GLOBALS['posts_next_id'];
$gr_erasure = null;
// A's erasure runs whole in the moment before B's lock is first taken: the post holds A's row alone by then.
wpcpm_fix6_at_take(
	$gr_b_lock,
	1,
	static function () use ( &$gr_erasure ) {
		$gr_erasure = WPCPM_People_Privacy::erase( 'fix6b.group.a@example.org' );
	}
);
$gr_note = WPCPM_Mentor_Notes::add_for_records( $gr_call, 'FIX6B-GROUP-NOTE', array( $gr_a_key, $gr_b_key ) );
$GLOBALS['before_sreg_lock'] = null;
ck(
	'add_for_records(), an attendee erased whole between its lock and the next one, the post made with its row deleted with it: the note is made again under the next lock and is on the card of the student still on it, with its session and audience, its title counting one, nothing on the erased one\'s card, no meta left on the deleted post, every lock let go',
	array( $gr_erasure, WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( $gr_a_id ) ), is_int( $gr_note ) && isset( $GLOBALS['posts'][ $gr_note ] ), wpcpm_fix6_note_of( $gr_note ), wpcpm_fix6b_note_meta( $gr_note ), wpcpm_fix6b_card( $gr_b_key ), wpcpm_fix6b_card( $gr_a_key ), wpcpm_fix6b_orphans( $gr_since ), WPCPM_Lock::until( $gr_a_lock ), WPCPM_Lock::until( $gr_b_lock ) ),
	array( $done_clean, true, true, array( array( $gr_b_key ), 'Group session note, 1 students' ), array( $gr_call, WPCPM_Mentor_Notes::AUDIENCE_MENTOR ), array( 'FIX6B-GROUP-NOTE' ), array(), array(), 0, 0 )
);

$group_world();
list( $gr_a_id, $gr_a_key, $gr_a_lock ) = wpcpm_fix6_person( 92, 'fix6b.group.first@example.org' );
list( $gr_b_id, $gr_b_key, $gr_b_lock ) = wpcpm_fix6_person( 93, 'fix6b.group.middle@example.org' );
list( $gr_c_id, $gr_c_key, $gr_c_lock ) = wpcpm_fix6_person( 94, 'fix6b.group.last@example.org' );
$gr_call    = wpcpm_fix6_session( array( 9201 => $gr_a_key, 9202 => $gr_b_key, 9203 => $gr_c_key ) );
$gr_since   = $GLOBALS['posts_next_id'];
$gr_erasure = null;
// The middle attendee's erasure runs whole in the moment before its own lock is first taken: it is not on the note
// yet, so the note is kept, and the middle one is left out under its lock.
wpcpm_fix6_at_take(
	$gr_b_lock,
	1,
	static function () use ( &$gr_erasure ) {
		$gr_erasure = WPCPM_People_Privacy::erase( 'fix6b.group.middle@example.org' );
	}
);
$gr_note = WPCPM_Mentor_Notes::add_for_records( $gr_call, 'FIX6B-GROUP-NOTE', array( $gr_a_key, $gr_b_key, $gr_c_key ) );
$GLOBALS['before_sreg_lock'] = null;
ck(
	'add_for_records(), three attendees, the middle one erased whole at its own lock: the note is on the first and the last one\'s cards, its title counting the two rows it holds, nothing on the erased one\'s card, no meta left on a deleted post, every lock let go',
	array( $gr_erasure, wpcpm_fix6_note_of( $gr_note ), wpcpm_fix6b_note_meta( $gr_note ), wpcpm_fix6b_card( $gr_a_key ), wpcpm_fix6b_card( $gr_b_key ), wpcpm_fix6b_card( $gr_c_key ), wpcpm_fix6b_orphans( $gr_since ), WPCPM_Lock::until( $gr_a_lock ), WPCPM_Lock::until( $gr_b_lock ), WPCPM_Lock::until( $gr_c_lock ) ),
	array( $done_clean, array( array( $gr_a_key, $gr_c_key ), 'Group session note, 2 students' ), array( $gr_call, WPCPM_Mentor_Notes::AUDIENCE_MENTOR ), array( 'FIX6B-GROUP-NOTE' ), array(), array( 'FIX6B-GROUP-NOTE' ), array(), 0, 0, 0 )
);

$group_world();
list( $gr_a_id, $gr_a_key, $gr_a_lock ) = wpcpm_fix6_person( 95, 'fix6b.group.only@example.org' );
list( $gr_b_id, $gr_b_key, $gr_b_lock ) = wpcpm_fix6_person( 96, 'fix6b.group.marked@example.org' );
update_post_meta( $gr_b_id, '_wpcpm_erasing', $fix6_other );
$gr_call    = wpcpm_fix6_session( array( 9501 => $gr_a_key, 9502 => $gr_b_key ) );
$gr_since   = $GLOBALS['posts_next_id'];
$gr_notes   = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
$gr_from    = count( $GLOBALS['calls'] );
$gr_erasure = null;
// The one student the note was made for is erased whole before the other's lock, and the other is being erased: the
// post is gone by the end of the loop, with nobody on it. That is the accepted residual: nothing is written after it.
wpcpm_fix6_at_take(
	$gr_b_lock,
	1,
	static function () use ( &$gr_erasure ) {
		$gr_erasure = WPCPM_People_Privacy::erase( 'fix6b.group.only@example.org' );
	}
);
$gr_note = WPCPM_Mentor_Notes::add_for_records( $gr_call, 'FIX6B-GROUP-NOTE', array( $gr_a_key, $gr_b_key ) );
$GLOBALS['before_sreg_lock'] = null;
ck(
	'add_for_records(), the post deleted with the one student it was made for while the other is being erased: no note post is left, no meta and no title written to the deleted post, the other\'s mark kept, every lock let go',
	array( $gr_erasure, wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ) === $gr_notes, wpcpm_fix6b_orphans( $gr_since ), wpcpm_fix6b_titled( $gr_from, $gr_since ), wpcpm_fix6b_card( $gr_a_key ), wpcpm_fix6b_card( $gr_b_key ), wpcpm_test_marks( $gr_b_id ), WPCPM_Lock::until( $gr_a_lock ), WPCPM_Lock::until( $gr_b_lock ) ),
	array( $done_clean, true, array(), array(), array(), array(), array( $fix6_other ), 0, 0 )
);

// A mentor's note on one student (point 2), as the mentor's page saves it.

$note_world = static function ( $key ) {
	wpcpm_test_user( 6101, 'fix6.mentor@example.org', 'Fix Six Mentor' );
	$GLOBALS['current_user']        = 6101;
	$GLOBALS['fix6_roles']          = array( 6101 => array( WPCPM_Roles::ROLE_MENTOR ) );
	$GLOBALS['fix6_mentees']        = array( 6101 => array( array( 'record_id' => $key, 'name' => 'Fix Six Student', 'is_past' => false ) ) );
	$GLOBALS['caps'][6101]          = array();
};

$press_note = static function ( $key ) {
	return wpcpm_fix6_press(
		array(
			'student'      => $key,
			'mentor'       => '6101',
			'note'         => 'FIX6-MENTOR-NOTE',
			'student_name' => 'Fix Six Student',
		),
		array( 'WPCPM_Mentor_Notes', 'handle_add' )
	);
};

foreach ( array( 'marked', 'erased', 'held', 'clean' ) as $n_case ) {
	$n_email = 'fix6.note.' . $n_case . '@example.org';
	wpcpm_test_eraser_world();
	list( $n_id, $n_key, $n_lock ) = wpcpm_fix6_person( 20, $n_email );
	$n_done = 'erased' === $n_case ? wpcpm_fix6_erased( $n_email ) : null;
	$note_world( $n_key );

	if ( 'marked' === $n_case ) {
		update_post_meta( $n_id, '_wpcpm_erasing', $fix6_other );
	}

	$n_token = 'held' === $n_case ? WPCPM_Lock::take( $n_lock, 30 ) : '';
	$n_under = null;
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'wp_insert_post ',
		'log'   => array(),
		'call'  => static function () use ( $n_lock, &$n_under ) {
			$n_under = WPCPM_Lock::until( $n_lock ) > 0;
		},
	);
	$n_notes = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
	$n_said  = $press_note( $n_key );
	$GLOBALS['sweep'] = null;
	WPCPM_Lock::release( $n_lock, $n_token );
	$n_written = array_values( array_diff( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ), $n_notes ) );
	$n_flash   = get_user_meta( 6101, WPCPM_Flash::META, true );
	$n_flash   = is_array( $n_flash ) && isset( $n_flash['note'] ) ? $n_flash['note'] : '';
	$GLOBALS['current_user'] = 9;

	if ( 'marked' === $n_case ) {
		ck( 'handle_add(), a record being erased: the mentor sees the one sentence (as the page shows it) and nothing is written, the lock let go', array( html_entity_decode( $n_said, ENT_QUOTES ), $n_written, WPCPM_Lock::until( $n_lock ) ), array( 'died 403: ' . $fix6_erasing, array(), 0 ) );
	} elseif ( 'erased' === $n_case ) {
		ck( 'handle_add(), an erased record: refused as a student the mentor may not note, nothing written, the lock let go', array( $n_done, $n_said, $n_written, WPCPM_Lock::until( $n_lock ) ), array( $done_clean, 'died 403: You cannot add notes for that student.', array(), 0 ) );
	} elseif ( 'held' === $n_case ) {
		ck( 'handle_add(), the person\'s lock held by another request: back to the page with the note not saved, nothing written', array( 0 === strpos( $n_said, 'redirect: ' ), $n_flash, $n_written ), array( true, 'error', array() ) );
	} else {
		ck( 'handle_add(), a record that carries no mark: the note is saved as before, written while the person\'s lock is held, the lock let go', array( 0 === strpos( $n_said, 'redirect: ' ), $n_flash, count( $n_written ), get_post_meta( $n_written[0] ?? 0, WPCPM_Mentor_Notes::META_STUDENT, true ), $n_under, WPCPM_Lock::until( $n_lock ) ), array( true, 'saved', 1, $n_key, true, 0 ) );
	}
}

// A Need help? note (point 2), written for the signed-in student's mentor.

foreach ( array( 'marked', 'erased', 'held', 'clean' ) as $h_case ) {
	$h_email = 'fix6.help.' . $h_case . '@example.org';
	wpcpm_test_eraser_world();
	list( $h_id, $h_key, $h_lock ) = wpcpm_fix6_person( 30, $h_email );
	$h_done = 'erased' === $h_case ? wpcpm_fix6_erased( $h_email ) : null;
	wpcpm_test_user( 3001, $h_email, 'Fix Six Helped' );
	$GLOBALS['fix6_mentor_of'] = array(
		3001 => array(
			'student'        => new WP_User( 3001, 'Fix Six Helped' ),
			'mentor'         => new WP_User( 61, 'Mentor' ),
			'student_record' => $h_key,
			'mentor_record'  => '',
			'row'            => array( 'record_id' => $h_key ),
		),
	);
	WPCPM_Ceiling::$held = array();

	if ( 'marked' === $h_case ) {
		update_post_meta( $h_id, '_wpcpm_erasing', $fix6_other );
	}

	$h_token = 'held' === $h_case ? WPCPM_Lock::take( $h_lock, 30 ) : '';
	$h_under = null;
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'wp_insert_post ',
		'log'   => array(),
		'call'  => static function () use ( $h_lock, &$h_under ) {
			$h_under = WPCPM_Lock::until( $h_lock ) > 0;
		},
	);
	$h_notes  = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
	$h_answer = WPCPM_Mentor_Notes::add_need_help_note( 3001, 'FIX6-NEED-HELP' );
	$GLOBALS['sweep'] = null;
	WPCPM_Lock::release( $h_lock, $h_token );
	$h_written = array_values( array_diff( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ), $h_notes ) );
	$h_said    = is_wp_error( $h_answer ) ? array( $h_answer->get_error_code(), $h_answer->get_error_message() ) : $h_answer['state'];
	$h_claimed = array_sum( WPCPM_Ceiling::$held );

	if ( 'marked' === $h_case ) {
		ck( 'add_need_help_note(), a record being erased: refused with the one sentence, nothing written, the day\'s place given back, the lock let go', array( $h_said, $h_written, $h_claimed, WPCPM_Lock::until( $h_lock ) ), array( array( 'wpcpm_enr_erasing', $fix6_erasing ), array(), 0, 0 ) );
	} elseif ( 'erased' === $h_case ) {
		ck( 'add_need_help_note(), an erased record: refused with the store\'s refusal for an erased enrollment (the writer has none of its own), nothing written, the day\'s place given back', array( $h_done, $h_said[0] ?? $h_said, $h_written, $h_claimed, WPCPM_Lock::until( $h_lock ) ), array( $done_clean, 'wpcpm_enr_erased', array(), 0, 0 ) );
	} elseif ( 'held' === $h_case ) {
		ck( 'add_need_help_note(), the person\'s lock held by another request: refused as a person being changed, nothing written, the day\'s place given back', array( $h_said[0] ?? $h_said, $h_written, $h_claimed ), array( 'wpcpm_person_locked', array(), 0 ) );
	} else {
		ck( 'add_need_help_note(), a record that carries no mark: written as before, while the person\'s lock is held, the lock let go', array( $h_said, count( $h_written ), get_post_meta( $h_written[0] ?? 0, WPCPM_Mentor_Notes::META_STUDENT, true ), $h_under, WPCPM_Lock::until( $h_lock ) ), array( 'written', 1, $h_key, true, 0 ) );
	}
}

// Eraser fix 7b: a Need help? note is found before it holds anything. It is made with no words, under a title that
// names nobody; its source and the student's row are written next, each checked; only then the words, then the rest.
// A request stopped at any write leaves a note that holds no words, or one an erasure finds; a row or the words
// refused is a note not written, the post deleted and the day's place given back.

/** A student who may write a Need help? note, on an enrollment of their own address: the address, the key, the account. */
$nh_student = static function ( $n ) {
	wpcpm_test_eraser_world();
	WPCPM_Ceiling::$held = array();
	$email               = 'fix7.help.' . $n . '@example.org';
	list( , $key )       = wpcpm_fix6_person( 70 + $n, $email );
	$account             = 7001 + $n;
	wpcpm_test_user( $account, $email, 'Fix Seven Helped' );
	$GLOBALS['fix6_mentor_of'] = array(
		$account => array(
			'student'        => new WP_User( $account, 'Fix Seven Helped' ),
			'mentor'         => new WP_User( 61, 'Mentor' ),
			'student_record' => $key,
			'mentor_record'  => '',
			'row'            => array( 'record_id' => $key ),
		),
	);

	return array( $email, $key, $account );
};

/** The request stopped at the `$at`-th write after the note's post is made (1: the first write after it). */
$nh_stop_after_insert = static function ( $at ) {
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'wp_insert_post ',
		'log'   => array(),
		'call'  => static function () use ( $at ) {
			$GLOBALS['sweep'] = array( 'armed' => true, 'mode' => 'kill', 'at' => $at, 'log' => array() );
		},
	);
};

/** Whether the words are anywhere on the site. */
$nh_words_left = static function () {
	return false !== strpos( serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ), 'FIX7-NEED-HELP' );
};

list( $nh_email, $nh_key, $nh_account ) = $nh_student( 0 );
$nh_notes                               = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
$nh_stop_after_insert( 1 );
try {
	WPCPM_Mentor_Notes::add_need_help_note( $nh_account, 'FIX7-NEED-HELP of ' . $nh_email );
	$nh_stopped = false;
} catch ( WPCPM_Test_Kill $e ) {
	$nh_stopped = true;
}
$GLOBALS['sweep'] = null;
$nh_left          = array_values( array_diff( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ), $nh_notes ) );
$nh_post          = isset( $nh_left[0] ) ? get_post( $nh_left[0] ) : null;
$nh_cut           = $nh_post ? array( $nh_post->post_content, 0 === strpos( $nh_post->post_title, 'Need help? note - ' ), (int) $nh_post->post_author, $GLOBALS['pmeta'][ $nh_post->ID ] ?? array() ) : null;
$nh_erased        = WPCPM_People_Privacy::erase( $nh_email );
ck( 'add_need_help_note(), stopped right after the note is made: a post with no words under a title that names nobody, the student its author and no row yet; the erasure is done and the words are nowhere',
	array( $nh_stopped, $nh_cut, $nh_erased['done'], $nh_words_left() ),
	array( true, array( '', true, $nh_account, array() ), true, false ) );

$nh_cuts = array();

for ( $nh_n = 1; $nh_n <= 6; $nh_n++ ) {
	list( $nh_email, $nh_key, $nh_account ) = $nh_student( $nh_n );
	$nh_notes                               = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
	$nh_stop_after_insert( $nh_n );
	try {
		WPCPM_Mentor_Notes::add_need_help_note( $nh_account, 'FIX7-NEED-HELP of ' . $nh_email );
	} catch ( WPCPM_Test_Kill $e ) {
		unset( $e );
	}
	$GLOBALS['sweep'] = null;

	foreach ( array_diff( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ), $nh_notes ) as $nh_id ) {
		$nh_found         = array( $nh_key ) === get_post_meta( $nh_id, WPCPM_Mentor_Notes::META_STUDENT, false ) && WPCPM_Mentor_Notes::SOURCE_NEED_HELP === get_post_meta( $nh_id, WPCPM_Mentor_Notes::META_SOURCE, true );
		$nh_cuts[ $nh_n ] = '' === get_post( $nh_id )->post_content || $nh_found;
	}
}

ck( 'add_need_help_note(), stopped at each of its writes in turn: what is left holds no words, or it holds the student\'s row and the source an erasure finds it by',
	$nh_cuts, array_fill( 1, 6, true ) );

$nh_refused = array();

foreach ( array( 'the source' => WPCPM_Mentor_Notes::META_SOURCE, 'the student\'s row' => WPCPM_Mentor_Notes::META_STUDENT, 'the words' => '' ) as $nh_what => $nh_meta ) {
	list( $nh_email, $nh_key, $nh_account ) = $nh_student( 10 + count( $nh_refused ) );
	$nh_notes                               = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
	$nh_post_id                             = $GLOBALS['posts_next_id'];
	$GLOBALS['refuse_calls']                = array( '' === $nh_meta ? 'wp_update_post ' . $nh_post_id : 'update_post_meta ' . $nh_post_id . ' ' . $nh_meta );
	$nh_answer                              = WPCPM_Mentor_Notes::add_need_help_note( $nh_account, 'FIX7-NEED-HELP of ' . $nh_email );
	$nh_planted                             = array() === $GLOBALS['refuse_calls'];
	$GLOBALS['refuse_calls']                = array();
	$nh_refused[ $nh_what ]                 = array(
		is_wp_error( $nh_answer ) ? $nh_answer->get_error_code() : ( is_array( $nh_answer ) ? $nh_answer['state'] : $nh_answer ),
		$nh_planted,
		array_values( array_diff( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ), $nh_notes ) ),
		array_sum( WPCPM_Ceiling::$held ),
		$nh_words_left(),
	);
}

$nh_unsaved = array( 'wpcpm_note_unsaved', true, array(), 0, false );
ck( 'add_need_help_note(), the source, the student\'s row or the words refused: not written (wpcpm_note_unsaved, never "written"), the post deleted, the day\'s place given back, the words nowhere',
	$nh_refused, array( 'the source' => $nh_unsaved, 'the student\'s row' => $nh_unsaved, 'the words' => $nh_unsaved ) );

// Eraser fix 7b: a history row with no kind or no data is unfinished, and the readers pass it over; the erasure still
// finds every row by its key and blanks what one holds, and reads every row before it takes its mark off. A row that
// holds a note and no kind is put here by hand, as no writer leaves one (the kind is written before the data).
$uf_cut  = static function ( $key, $mentor, $note ) {
	$row = history_row( $key, $mentor ? 'mentor_rec_changed' : 'enrollment_changed', 'A note was kept.', array( 'note' => $note ), 9 );
	unset( $GLOBALS['pmeta'][ $row ][ WPCPM_Institution_Audit::META_KIND ] );

	return $row;
};
$uf_left = static function ( $needle ) {
	return false !== strpos( serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ), $needle );
};
$uf_seen = array();

foreach ( array( 'an enrollment' => false, 'a mentor record' => true ) as $uf_what => $uf_mentor ) {
	wpcpm_test_eraser_world();
	$uf_email = $uf_mentor ? 'fix7.unfinished.mentor@example.org' : 'fix7.unfinished@example.org';

	if ( $uf_mentor ) {
		$uf_id  = mentor( 'mntFIXSEVEN000001', 0, $uf_email, 'Fix Seven Mentor' );
		$uf_key = WPCPM_Mentor_Records::get( $uf_id )['key'];
	} else {
		list( $uf_id, $uf_key ) = wpcpm_fix6_person( 90, $uf_email );
	}

	// Before the erasure: the history passes the row over, and the erasure blanks its note.
	$uf_row    = $uf_cut( $uf_key, $uf_mentor, 'FIX7-UNFINISHED-NOTE' );
	$uf_listed = $uf_mentor ? WPCPM_Institution_Audit::entries_for_mentor_rec( $uf_key, 0 ) : WPCPM_Institution_Audit::entries_for_enrollment( $uf_key, 0 );
	$uf_first  = WPCPM_People_Privacy::erase( $uf_email );
	$uf_data   = get_post_meta( $uf_row, WPCPM_Institution_Audit::META_DATA, true );
	$uf_before = array( in_array( $uf_row, array_column( $uf_listed, 'id' ), true ), null !== get_post( $uf_row ), is_array( $uf_data ) ? $uf_data : null, $uf_first['done'], $uf_left( 'FIX7-UNFINISHED-NOTE' ) );

	// During the erasure, once the history is blanked: a row of that shape put in keeps the mark, and the next erasure
	// blanks it and takes the mark off.
	wpcpm_test_eraser_world();

	if ( $uf_mentor ) {
		$uf_id  = mentor( 'mntFIXSEVEN000001', 0, $uf_email, 'Fix Seven Mentor' );
		$uf_key = WPCPM_Mentor_Records::get( $uf_id )['key'];
	} else {
		list( $uf_id, $uf_key ) = wpcpm_fix6_person( 90, $uf_email );
	}

	$uf_late          = 0;
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'update_post_meta ' . $uf_id . ' ' . ( $uf_mentor ? '_wpcpm_mrec_sponsorship' : '_wpcpm_enr_name' ),
		'log'   => array(),
		'call'  => static function () use ( &$uf_late, $uf_cut, $uf_key, $uf_mentor ) {
			$uf_late = $uf_cut( $uf_key, $uf_mentor, 'FIX7-LATE-NOTE' );
		},
	);
	$uf_during        = WPCPM_People_Privacy::erase( $uf_email );
	$GLOBALS['sweep'] = null;
	$uf_during        = array( $uf_late > 0, $uf_during['items_retained'], array() !== wpcpm_test_marks( $uf_id ) );
	$uf_again         = WPCPM_People_Privacy::erase( $uf_email );
	$uf_seen[ $uf_what ] = array( $uf_before, $uf_during, array( $uf_again['done'], array() === wpcpm_test_marks( $uf_id ), $uf_left( 'FIX7-LATE-NOTE' ) ) );
}

$uf_want = array( array( false, true, array( 'note' => '' ), true, false ), array( true, true, true ), array( true, true, false ) );
ck( 'a history row with a note and no kind, of an enrollment and of a mentor record: not listed by the history; the erasure still finds it by its key and blanks the note, done; one put in once the history is blanked is said kept and keeps the mark, and the next erasure blanks it and takes the mark off',
	$uf_seen, array( 'an enrollment' => $uf_want, 'a mentor record' => $uf_want ) );

// A student added to a call (point 2): the attendance rows written under the record's lock, or nothing, and why.

foreach ( array( 'marked', 'erased', 'held', 'clean' ) as $a_case ) {
	$a_email = 'fix6.join.' . $a_case . '@example.org';
	wpcpm_test_eraser_world();
	list( $a_id, $a_key, $a_lock ) = wpcpm_fix6_person( 40, $a_email );
	$a_done = 'erased' === $a_case ? wpcpm_fix6_erased( $a_email ) : null;
	$a_call = wpcpm_fix6_session( array() );

	if ( 'marked' === $a_case ) {
		update_post_meta( $a_id, '_wpcpm_erasing', $fix6_other );
	}

	$a_token = 'held' === $a_case ? WPCPM_Lock::take( $a_lock, 30 ) : '';
	$a_under = null;
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'add_post_meta ' . $a_call . ' ' . WPCPM_Mentor_Calls::META_STUDENT,
		'log'   => array(),
		'call'  => static function () use ( $a_lock, &$a_under ) {
			$a_under = WPCPM_Lock::until( $a_lock ) > 0;
		},
	);
	$a_why   = 'unset';
	$a_added = WPCPM_Mentor_Calls::add_attendee( $a_call, 4001, $a_key, $a_why );
	$GLOBALS['sweep'] = null;
	WPCPM_Lock::release( $a_lock, $a_token );
	$a_rows = array( WPCPM_Mentor_Calls::attendees( $a_call ), WPCPM_Mentor_Calls::attendee_records( $a_call ) );

	if ( 'marked' === $a_case ) {
		ck( 'add_attendee(), a record being erased: not added, why "erasing" (the flag whose words are the one sentence), no attendance row, the lock let go', array( $a_added, $a_why, WPCPM_Mentor_Calls::message( $a_why ), $a_rows, WPCPM_Lock::until( $a_lock ) ), array( false, 'erasing', array( 'error', $fix6_erasing ), array( array(), array() ), 0 ) );
	} elseif ( 'erased' === $a_case ) {
		ck( 'add_attendee(), an erased record: not added, its refusal for a student it may not add (false), the join told "blocked", no attendance row', array( $a_done, $a_added, $a_why, $a_rows, WPCPM_Lock::until( $a_lock ) ), array( $done_clean, false, 'blocked', array( array(), array() ), 0 ) );
	} elseif ( 'held' === $a_case ) {
		ck( 'add_attendee(), the person\'s lock held by another request: not added, why "busy", no attendance row', array( $a_added, $a_why, $a_rows ), array( false, 'busy', array( array(), array() ) ) );
	} else {
		ck( 'add_attendee(), a record that carries no mark: added as before, its rows written while the person\'s lock is held, the lock let go, why empty', array( $a_added, $a_why, $a_rows, $a_under, WPCPM_Lock::until( $a_lock ) ), array( true, '', array( array( 4001 ), array( $a_key ) ), true, 0 ) );
	}
}

// A note about a person, as the cards and People Move keep one (point 6): add() itself refuses a record being erased
// or erased, read afresh, past this request's copy; its callers hold the record's lock and take none of their own.

wpcpm_test_eraser_world();
list( $p_id, $p_key, $p_lock ) = wpcpm_fix6_person( 50, 'fix6.pnote.marked@example.org' );
update_post_meta( $p_id, '_wpcpm_erasing', $fix6_other );
// The request's copy of the record's meta, read before the mark was written, holds no mark.
$GLOBALS['meta_copy'][ $p_id ]['_wpcpm_erasing'] = array();
$p_notes = wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE );
$p_token = WPCPM_Lock::take( $p_lock, 30 );
$p_added = WPCPM_Person_Notes::add( $p_key, 'FIX6-PERSON-NOTE', 9 );
WPCPM_Lock::release( $p_lock, $p_token );
ck(
	'Person_Notes::add() of an enrollment being erased, under its lock as its callers hold it, the request\'s copy holding no mark: refused with the one sentence, no note written',
	array( is_wp_error( $p_added ) ? array( $p_added->get_error_code(), $p_added->get_error_message() ) : $p_added, wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE ) === $p_notes ),
	array( array( 'wpcpm_pnote_erasing', $fix6_erasing ), true )
);

wpcpm_test_eraser_world();
list( $p_id, $p_key, $p_lock ) = wpcpm_fix6_person( 51, 'fix6.pnote.erased@example.org' );
$p_copy = $GLOBALS['pmeta'][ $p_id ];
$p_done = wpcpm_fix6_erased( 'fix6.pnote.erased@example.org' );
// The request's copy of the record's meta, read before the erasure, holds the person's name and address.
$GLOBALS['meta_copy'][ $p_id ] = $p_copy;
$p_notes = wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE );
$p_token = WPCPM_Lock::take( $p_lock, 30 );
$p_added = WPCPM_Person_Notes::add( $p_key, 'FIX6-PERSON-NOTE', 9 );
WPCPM_Lock::release( $p_lock, $p_token );
ck(
	'Person_Notes::add() of an erased enrollment, the request\'s copy read before its erasure: refused with the store\'s words for an erased enrollment, no note written',
	array( $p_done, is_wp_error( $p_added ) ? array( $p_added->get_error_code(), $p_added->get_error_message() ) : $p_added, wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE ) === $p_notes ),
	array( $done_clean, array( 'wpcpm_pnote_erased', 'This enrollment was erased at the person\'s request: what was erased is not written again.' ), true )
);

wpcpm_test_eraser_world();
$pm_id = mentor( 'mntFIXSIX00000051', 0, 'fix6.pnote.mentor@example.org', 'Fix Six Mentor Noted' );
update_post_meta( $pm_id, '_wpcpm_erasing', $fix6_other );
$p_notes   = wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE );
$pm_marked = WPCPM_Person_Notes::add( 'mntFIXSIX00000051', 'FIX6-PERSON-NOTE', 9 );
delete_post_meta( $pm_id, '_wpcpm_erasing' );
$pm_done   = wpcpm_fix6_erased( 'fix6.pnote.mentor@example.org' );
$pm_erased = WPCPM_Person_Notes::add( 'mntFIXSIX00000051', 'FIX6-PERSON-NOTE', 9 );
ck(
	'Person_Notes::add() of a mentor record being erased, then erased: refused with the one sentence, then with the mentor store\'s words for an erased record, no note written',
	array( is_wp_error( $pm_marked ) ? array( $pm_marked->get_error_code(), $pm_marked->get_error_message() ) : $pm_marked, $pm_done, is_wp_error( $pm_erased ) ? array( $pm_erased->get_error_code(), $pm_erased->get_error_message() ) : $pm_erased, wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE ) === $p_notes ),
	array( array( 'wpcpm_pnote_erasing', $fix6_erasing ), $done_clean, array( 'wpcpm_pnote_erased', 'The mentor record is erased.' ), true )
);

wpcpm_test_eraser_world();
list( $p_id, $p_key ) = wpcpm_fix6_person( 52, 'fix6.pnote.clean@example.org' );
$p_added = WPCPM_Person_Notes::add( $p_key, 'FIX6-PERSON-NOTE', 9 );
ck( 'Person_Notes::add() of a record that carries no mark: written as before', array( is_int( $p_added ), WPCPM_Person_Notes::held_for( $p_key ) ), array( true, true ) );

// Fix 6b, NIT 3: add() reads the record past this request's copies of its post and meta. Both copies are primed while
// the record carries no mark, and another erasure marks it in the table behind them.
wpcpm_test_eraser_world();
list( $p_id, $p_key, $p_lock ) = wpcpm_fix6_person( 53, 'fix6b.pnote.stale@example.org' );
$GLOBALS['post_copy'][ $p_id ] = clone $GLOBALS['posts'][ $p_id ];
$GLOBALS['meta_copy'][ $p_id ] = array_merge( $GLOBALS['pmeta'][ $p_id ], array( '_wpcpm_erasing' => array() ) );
$GLOBALS['pmeta'][ $p_id ]['_wpcpm_erasing'] = array( $fix6_other );
$p_primed = array( isset( $GLOBALS['post_copy'][ $p_id ] ), isset( $GLOBALS['meta_copy'][ $p_id ] ), '' === get_post_meta( $p_id, '_wpcpm_erasing', true ) );
$p_notes  = wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE );
$p_token  = WPCPM_Lock::take( $p_lock, 30 );
$p_added  = WPCPM_Person_Notes::add( $p_key, 'FIX6B-PERSON-NOTE', 9 );
WPCPM_Lock::release( $p_lock, $p_token );
ck(
	'Person_Notes::add() of an enrollment marked behind the request\'s primed copies of its post and meta: refused with the one sentence, no note written, and both copies let go of, so the record was read from the table',
	array( $p_primed, is_wp_error( $p_added ) ? array( $p_added->get_error_code(), $p_added->get_error_message() ) : $p_added, wpcpm_fix6_posts( WPCPM_Person_Notes::POST_TYPE ) === $p_notes, isset( $GLOBALS['post_copy'][ $p_id ] ), isset( $GLOBALS['meta_copy'][ $p_id ] ), wpcpm_test_marks( $p_id ) ),
	array( array( true, true, true ), array( 'wpcpm_pnote_erasing', $fix6_erasing ), true, false, false, array( $fix6_other ) )
);

// The read-back (point 3): a mentor's note, a call's attendance or a history row's note written for the key after the
// erasure removed them and before it read the record back keeps the mark on, said once; the next erasure finishes it.

foreach (
	array(
		'a mentor\'s note'           => static function ( $key ) {
			$note = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Notes::POST_TYPE, 'post_status' => 'private', 'post_author' => 61, 'post_content' => 'FIX6-LEFT-NOTE', 'post_title' => 'Note' ) );
			add_post_meta( $note, WPCPM_Mentor_Notes::META_STUDENT, $key );
			update_post_meta( $note, WPCPM_Mentor_Notes::META_AUDIENCE, WPCPM_Mentor_Notes::AUDIENCE_MENTOR );
		},
		'a call\'s attendance'        => static function ( $key ) {
			$call = wpcpm_fix6_session( array() );
			add_post_meta( $call, WPCPM_Mentor_Calls::META_STUDENT, 6001 );
			add_post_meta( $call, WPCPM_Mentor_Calls::META_RECORD, $key );
		},
		'a history row\'s note'       => static function ( $key ) {
			history_row( $key, 'enrollment_changed', 'A note was kept with the graduation day.', array( 'note' => 'FIX6-LEFT-ROW-NOTE' ), 9 );
		},
	) as $r_kind => $r_write
) {
	wpcpm_test_eraser_world();
	$r_email = 'fix6.readback.' . strtok( $r_kind, ' ' ) . substr( md5( $r_kind ), 0, 6 ) . '@example.org';
	list( $r_id, $r_key, $r_lock ) = wpcpm_fix6_person( 60, $r_email );
	// Written in the moment before the eraser lets the person's lock go, after it removed what the key had.
	$GLOBALS['before_let_go'] = array(
		$r_lock,
		static function () use ( $r_write, $r_key ) {
			$r_write( $r_key );
		},
	);
	$r_first = WPCPM_People_Privacy::erase( $r_email );
	$GLOBALS['before_let_go'] = null;
	$r_mark  = wpcpm_test_marks( $r_id );
	$r_rest  = wpcpm_fix6_erased( $r_email );
	$r_notes = 0;

	foreach ( wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ) as $r_note ) {
		$r_notes += in_array( $r_key, get_post_meta( $r_note, WPCPM_Mentor_Notes::META_STUDENT, false ), true ) ? 1 : 0;
	}

	$r_calls = 0;

	foreach ( wpcpm_fix6_posts( WPCPM_Mentor_Calls::POST_TYPE ) as $r_call ) {
		$r_calls += in_array( $r_key, WPCPM_Mentor_Calls::attendee_records( $r_call ), true ) ? 1 : 0;
	}

	ck(
		'the read-back: ' . $r_kind . ' written for the key before the record is read back keeps the mark on, answered retained with one message; the next erasure finishes it with nothing left',
		array( $r_first['items_retained'], $r_first['messages'], $r_mark, $r_rest, wpcpm_test_marks( $r_id ), $r_notes, $r_calls, wpcpm_fix6_words( $r_key ) ),
		array( true, array( $changing_sentence ), array( wp_hash( $r_email ) ), $done_clean, array(), 0, 0, array() )
	);
}

// Fix 6b, NIT 2: the same read-back for a mentor record. A row of its history holding a note, written for its key in
// the moment before the eraser lets the mentor's lock go, keeps the mark on; the next erasure finishes it.

/** The rows of a mentor record's history that still hold a reason or a note. */
function wpcpm_fix6b_mentor_words( $key ) {
	$left = array();

	foreach ( WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 0 ) as $row ) {
		foreach ( array( 'reason', 'note' ) as $word ) {
			if ( isset( $row['data'][ $word ] ) && '' !== $row['data'][ $word ] ) {
				$left[] = $row['data'][ $word ];
			}
		}
	}

	return $left;
}

wpcpm_test_eraser_world();
$rm_key = 'mntFIXSIXB0000001';
$rm_id  = mentor( $rm_key, 0, 'fix6b.readback.mentor@example.org', 'Fix Six B Mentor' );
$GLOBALS['before_let_go'] = array(
	WPCPM_Mentor_Records::LOCK_PREFIX . $rm_key,
	static function () use ( $rm_key ) {
		history_row( $rm_key, 'mentor_rec_changed', 'A note was kept with the change.', array( 'note' => 'FIX6B-LEFT-MENTOR-ROW-NOTE' ), 9 );
	},
);
$rm_first = WPCPM_People_Privacy::erase( 'fix6b.readback.mentor@example.org' );
$GLOBALS['before_let_go'] = null;
$rm_mark  = wpcpm_test_marks( $rm_id );
$rm_words = wpcpm_fix6b_mentor_words( $rm_key );
$rm_rest  = wpcpm_fix6_erased( 'fix6b.readback.mentor@example.org' );
ck(
	'the read-back: a mentor record\'s history row holding a note, written for its key before the record is read back, keeps the mark on, answered retained with one message; the next erasure finishes it with nothing left',
	array( $rm_first['items_retained'], $rm_first['messages'], $rm_mark, $rm_words, $rm_rest, wpcpm_test_marks( $rm_id ), WPCPM_People_Privacy::is_erased( WPCPM_Mentor_Records::get( $rm_id ), true ), wpcpm_fix6b_mentor_words( $rm_key ) ),
	array( true, array( $changing_sentence ), array( wp_hash( 'fix6b.readback.mentor@example.org' ) ), array( 'FIX6B-LEFT-MENTOR-ROW-NOTE' ), $done_clean, array(), true, array() )
);

// The nit (point 4): an erasure takes as its own only the records that carry no other erasure's mark. A record of the
// person's that another erasure marked keeps its name on the schools' lists, its rows there, and the file it names.

wpcpm_test_eraser_world();
wpcpm_test_attachment( 99601, 0, '2026/12/fix6-shared.png' );
$own_file = array( 'Screenshot of the site' => array( array( 'airtable' => 'attFIXSIX00000001', 'attachment' => 99601, 'name' => 'fix6-shared.png' ) ) );
list( $own_id, $own_key ) = wpcpm_fix6_person( 70, 'fix6.own@example.org', array( 'institution' => 'recSCHFIXSIX00001', 'files' => $own_file ) );
$other_id  = enroll( 'recFIXSIX00000071', 0, 'fix6.own@example.org', 'Fix Six Theirs', array( 'state' => 'graduated', 'closed_from' => 'enrolled', 'institution' => 'recSCHFIXSIX00001', 'files' => $own_file ) );
$other_key = WPCPM_Enrollments::get( $other_id )['key'];
update_post_meta( $other_id, '_wpcpm_erasing', $fix6_other );
wpcpm_test_batch(
	45,
	'done',
	array(
		wpcpm_test_list_row( 1, 'Fix Six Near Theirs', 'near.theirs@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Fix Six Theirs' ) ) ),
		wpcpm_test_list_row( 2, 'Fix Six Theirs', 'fix6.former@example.org', array( 'record_id' => $other_key ) ),
		wpcpm_test_list_row( 3, 'Fix Six Near Own', 'near.own@example.org', array( 'verdict' => 'near-name', 'detail' => array( 'near' => 'Fix Six Person 70' ) ) ),
	),
	'recSCHFIXSIX00001'
);
$own_answer = WPCPM_People_Privacy::erase( 'fix6.own@example.org' );
$own_rows   = wpcpm_test_rows_of( 45 );
ck(
	'an erasure leaves a record that carries another erasure\'s mark out of its own lists: its resembling name and its row stay on the school\'s list, the file it names stays as another person\'s, while the erasure\'s own record is erased and its name taken off',
	array( $own_rows[0]['detail'], $own_rows[1]['name'], $own_rows[2]['detail'], isset( $GLOBALS['posts'][99601] ), wpcpm_test_marks( $other_id ), WPCPM_Enrollments::is_erased( WPCPM_Enrollments::get( $own_id ) ), in_array( $erasing_sentence, $own_answer['messages'], true ), in_array( $shared_sentence, $own_answer['messages'], true ) ),
	array( array( 'near' => 'Fix Six Theirs' ), 'Fix Six Theirs', array( 'near' => '' ), true, array( $fix6_other ), true, true, true )
);

// What the writers lean on: the store's run under the record's lock lets it go on every path, an exception included.
wpcpm_test_eraser_world();
list( $k_id, $k_key, $k_lock ) = wpcpm_fix6_person( 80, 'fix6.key@example.org' );
$k_inside = null;
$k_thrown = '';

try {
	WPCPM_Enrollments::with_key(
		$k_key,
		static function ( $record ) use ( $k_lock, &$k_inside ) {
			$k_inside = array( $record['key'], WPCPM_Lock::until( $k_lock ) > 0 );
			throw new RuntimeException( 'work failed' );
		}
	);
} catch ( RuntimeException $k_error ) {
	$k_thrown = $k_error->getMessage();
}

ck(
	'with_key(): the work runs with the record read under its person\'s lock, and an exception it throws lets the lock go and goes on to the caller; a key no enrollment holds runs the work with no lock and null',
	array( $k_inside, $k_thrown, WPCPM_Lock::until( $k_lock ), WPCPM_Enrollments::with_key( 'recNOBODYFIXSIX01', static function ( $record ) { return null === $record ? 'no record' : 'a record'; } ) ),
	array( array( $k_key, true ), 'work failed', 0, 'no record' )
);

$GLOBALS['current_user'] = 9;
$_POST                   = array();

echo "\n=== Fix 7: nothing of a person before the key, writers that read afresh, the account's record ===\n";

// C1. A mentor's note is made with no words and a title that names nobody, its student's row written next, and only
// then the words and the name: a request stopped in between leaves an empty post, and a refused row is a failure.

wpcpm_test_eraser_world();
list( $c1_id, $c1_key, $c1_lock ) = wpcpm_fix6_person( 100, 'fix7.single.stopped@example.org' );
$note_world( $c1_key );
$c1_post          = $GLOBALS['posts_next_id'];
$GLOBALS['sweep'] = array(
	'armed' => true,
	'mode'  => 'kill',
	'at'    => 'update_post_meta ' . $c1_post . ' ' . WPCPM_Mentor_Notes::META_STUDENT,
	'log'   => array(),
);

try {
	$c1_said = wpcpm_fix6_press(
		array(
			'student'      => $c1_key,
			'mentor'       => '6101',
			'note'         => 'FIX7-SINGLE-WORDS of fix7.single.stopped@example.org',
			'student_name' => 'Fix Seven Student',
		),
		array( 'WPCPM_Mentor_Notes', 'handle_add' )
	);
} catch ( WPCPM_Test_Kill $c1_kill ) {
	$c1_said = 'stopped';
}

$GLOBALS['sweep']        = null;
$GLOBALS['current_user'] = 9;
$c1_left                 = isset( $GLOBALS['posts'][ $c1_post ] ) ? array( $GLOBALS['posts'][ $c1_post ]->post_content, $GLOBALS['posts'][ $c1_post ]->post_title ) : null;
ck(
	'handle_add(), the request stopped after the post and before the student\'s row: the post left holds no words and a title that names nobody, so the erasure that answers done leaves nothing of the person, the lock let go',
	array( $c1_said, $c1_left, WPCPM_People_Privacy::erase( 'fix7.single.stopped@example.org' ), WPCPM_Lock::until( $c1_lock ) ),
	array( 'stopped', array( '', '' ), $done_clean, 0 )
);

wpcpm_test_eraser_world();
list( $c1_id, $c1_key, $c1_lock ) = wpcpm_fix6_person( 101, 'fix7.single.refused@example.org' );
$note_world( $c1_key );
unset( $GLOBALS['umeta'][6101][ WPCPM_Flash::META ] );
$c1_post                 = $GLOBALS['posts_next_id'];
$GLOBALS['refuse_calls'] = array( 'update_post_meta ' . $c1_post . ' ' . WPCPM_Mentor_Notes::META_STUDENT );
$c1_said                 = $press_note( $c1_key );
$GLOBALS['refuse_calls'] = array();
$c1_flash                = get_user_meta( 6101, WPCPM_Flash::META, true );
$GLOBALS['current_user'] = 9;
ck(
	'handle_add(), the student\'s row refused: the post is deleted and the mentor is sent back with the note not saved, never told it was saved, the lock let go',
	array( 0 === strpos( $c1_said, 'redirect: ' ), is_array( $c1_flash ) && isset( $c1_flash['note'] ) ? $c1_flash['note'] : '', isset( $GLOBALS['posts'][ $c1_post ] ), WPCPM_Lock::until( $c1_lock ) ),
	array( true, 'error', false, 0 )
);

$c1_groups = array();

foreach ( array( 'refused', 'stopped' ) as $c1_n => $c1_case ) {
	$group_world();
	$c1_email = 'fix7.group.' . $c1_case . '@example.org';
	list( $c1_id, $c1_key, $c1_lock ) = wpcpm_fix6_person( 102 + $c1_n, $c1_email );
	$c1_call = wpcpm_fix6_session( array( 10201 + $c1_n => $c1_key ) );
	$c1_post = $GLOBALS['posts_next_id'];

	if ( 'refused' === $c1_case ) {
		$GLOBALS['refuse_calls'] = array( 'add_post_meta ' . $c1_post . ' ' . WPCPM_Mentor_Notes::META_STUDENT );
	} else {
		$GLOBALS['sweep'] = array(
			'armed' => true,
			'mode'  => 'kill',
			'at'    => 'update_post_meta ' . $c1_post . ' ' . WPCPM_Mentor_Notes::META_SESSION,
			'log'   => array(),
		);
	}

	try {
		$c1_note = WPCPM_Mentor_Notes::add_for_records( $c1_call, 'FIX7-GROUP-WORDS of ' . $c1_email, array( $c1_key ) );
		$c1_note = is_wp_error( $c1_note ) ? $c1_note->get_error_code() : $c1_note;
	} catch ( WPCPM_Test_Kill $c1_kill ) {
		$c1_note = 'stopped';
	}

	$GLOBALS['sweep']        = null;
	$GLOBALS['refuse_calls'] = array();
	$c1_groups[ $c1_case ]   = array( $c1_note, isset( $GLOBALS['posts'][ $c1_post ] ) ? $GLOBALS['posts'][ $c1_post ]->post_content : null, WPCPM_People_Privacy::erase( $c1_email ), WPCPM_Lock::until( $c1_lock ) );
}

ck(
	'add_for_records(), the first student\'s row refused, or the request stopped before the session is written: the refused note is answered a failure with its post deleted, the stopped one leaves a post with no words, and the erasure that answers done leaves nothing of the person',
	$c1_groups,
	array(
		'refused' => array( 'wpcpm_note_unsaved', null, $done_clean, 0 ),
		'stopped' => array( 'stopped', '', $done_clean, 0 ),
	)
);

// C1 too: the words written after the row, refused, are a failure as well, the post deleted; and in a group note a
// later student's row refused fails the note as the first one's does.
wpcpm_test_eraser_world();
list( $c1_id, $c1_key, $c1_lock ) = wpcpm_fix6_person( 104, 'fix7.single.words@example.org' );
$note_world( $c1_key );
unset( $GLOBALS['umeta'][6101][ WPCPM_Flash::META ] );
$c1_post                  = $GLOBALS['posts_next_id'];
$GLOBALS['refuse_update'] = array( $c1_post );
$c1_said                  = $press_note( $c1_key );
$GLOBALS['refuse_update'] = array();
$c1_flash                 = get_user_meta( 6101, WPCPM_Flash::META, true );
$GLOBALS['current_user']  = 9;
$c1_words                 = array( 0 === strpos( $c1_said, 'redirect: ' ), is_array( $c1_flash ) && isset( $c1_flash['note'] ) ? $c1_flash['note'] : '', isset( $GLOBALS['posts'][ $c1_post ] ), WPCPM_Lock::until( $c1_lock ) );
$c1_more                  = array();

foreach ( array( 'words', 'second row' ) as $c1_n => $c1_case ) {
	$group_world();
	$c1_email = 'fix7.group.more.' . $c1_n . '@example.org';
	list( $c1_id, $c1_key, $c1_lock ) = wpcpm_fix6_person( 105 + $c1_n, $c1_email );
	list( $c1_id2, $c1_key2, $c1_lock2 ) = wpcpm_fix6_person( 107 + $c1_n, 'fix7.group.other.' . $c1_n . '@example.org' );
	$c1_call = wpcpm_fix6_session( array( 10501 + $c1_n => $c1_key, 10701 + $c1_n => $c1_key2 ) );
	$c1_post = $GLOBALS['posts_next_id'];

	if ( 'words' === $c1_case ) {
		$GLOBALS['refuse_update'] = array( $c1_post );
	} else {
		$GLOBALS['sweep'] = array(
			'armed' => true,
			'mode'  => 'refuse',
			'at'    => 'add_post_meta ' . $c1_post . ' ' . WPCPM_Mentor_Notes::META_STUDENT,
			'skip'  => 1,
			'log'   => array(),
		);
	}

	$c1_note                  = WPCPM_Mentor_Notes::add_for_records( $c1_call, 'FIX7-GROUP-MORE of ' . $c1_email, array( $c1_key, $c1_key2 ) );
	$GLOBALS['refuse_update'] = array();
	$GLOBALS['sweep']         = null;
	$c1_more[ $c1_case ]      = array( is_wp_error( $c1_note ) ? $c1_note->get_error_code() : $c1_note, isset( $GLOBALS['posts'][ $c1_post ] ), WPCPM_Lock::until( $c1_lock ), WPCPM_Lock::until( $c1_lock2 ) );
}

ck(
	'the words of a note refused after its student\'s row: handle_add() deletes the post and sends the mentor back with the note not saved, the lock let go; add_for_records() answers it a failure with the post deleted, and so does a later student\'s row refused',
	array( $c1_words, $c1_more ),
	array(
		array( true, 'error', false, 0 ),
		array(
			'words'      => array( 'wpcpm_note_unsaved', false, 0, 0 ),
			'second row' => array( 'wpcpm_note_unsaved', false, 0, 0 ),
		),
	)
);

// C2. A history row's listing key is written right after its post, before its data and its words: a refused key is
// a failure, and the graduation note's caller passes it on.

$c2_rows = array();

foreach ( array( 'refused', 'stopped' ) as $c2_n => $c2_case ) {
	wpcpm_test_eraser_world();
	$c2_email = 'fix7.history.' . $c2_case . '@example.org';
	list( $c2_id, $c2_key, $c2_lock ) = wpcpm_fix6_person( 110 + $c2_n, $c2_email );
	// The day's patch writes one history row, the note the next.
	$c2_row = $GLOBALS['posts_next_id'] + 1;
	$c2_at  = 'update_post_meta ' . $c2_row . ' ' . WPCPM_Institution_Audit::META_ENROLLMENT;

	if ( 'refused' === $c2_case ) {
		$GLOBALS['refuse_calls'] = array( $c2_at );
	} else {
		$GLOBALS['sweep'] = array(
			'armed' => true,
			'mode'  => 'kill',
			'at'    => $c2_at,
			'log'   => array(),
		);
	}

	try {
		$c2_answer = WPCPM_Student_Graduation::graduate( $c2_key, $fix6_day, array( 'actor' => 9, 'ground' => 'manager', 'note' => 'FIX7-GRADUATION-WORDS of ' . $c2_email ) );
		$c2_answer = is_wp_error( $c2_answer ) ? $c2_answer->get_error_code() : $c2_answer;
	} catch ( WPCPM_Test_Kill $c2_kill ) {
		$c2_answer = 'stopped';
	}

	$GLOBALS['sweep']        = null;
	$GLOBALS['refuse_calls'] = array();
	$c2_left                 = isset( $GLOBALS['posts'][ $c2_row ] ) ? array( $GLOBALS['posts'][ $c2_row ]->post_content, get_post_meta( $c2_row, WPCPM_Institution_Audit::META_DATA, true ) ) : null;
	$c2_rows[ $c2_case ]     = array( $c2_answer, $c2_left, WPCPM_People_Privacy::erase( $c2_email ), WPCPM_Lock::until( $c2_lock ) );
}

ck(
	'graduate(), a later day with a note, the note\'s history key refused, or the request stopped before it: the refused row is answered a failure with its post deleted, never scheduled; the stopped one leaves a row with no words and no data; the erasure that answers done leaves nothing of the person',
	$c2_rows,
	array(
		'refused' => array( 'wpcpm_audit_write', null, $done_clean, 0 ),
		'stopped' => array( 'stopped', array( '', '' ), $done_clean, 0 ),
	)
);

// A1. The mentor store's writers read the record past this request's copies of its post and meta, under its lock.

wpcpm_test_eraser_world();
$a1_id   = mentor( 'mntFIXSEVEN000011', 0, 'fix7.stale.patch@example.org', 'Fix Seven Patched' );
$a1_copy = array( clone $GLOBALS['posts'][ $a1_id ], $GLOBALS['pmeta'][ $a1_id ] );
$a1_done = WPCPM_People_Privacy::erase( 'fix7.stale.patch@example.org' );
// This request read the record before another request erased it whole.
list( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] ) = $a1_copy;
$a1_patch = WPCPM_Mentor_Records::patch( $a1_id, array( 'name' => 'Fix Seven Written Back', 'help_desk' => 'https://example.org/fix7-help' ), 9, 'manager' );
unset( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] );
$a1_after = WPCPM_Mentor_Records::get( $a1_id );
ck(
	'patch() of a mentor record erased whole by another request, this request\'s copies of its post and meta read before: refused as erased under the lock, nothing written back',
	array( $a1_done, is_wp_error( $a1_patch ) ? array( $a1_patch->get_error_code(), $a1_patch->get_error_message() ) : $a1_patch, $a1_after['name'], $a1_after['help_desk'], WPCPM_People_Privacy::is_erased( $a1_after, true ) ),
	array( $done_clean, array( 'wpcpm_mrec_erased', 'The mentor record is erased.' ), 'Erased', '', true )
);

wpcpm_test_eraser_world();
$a1_id   = mentor( 'mntFIXSEVEN000012', 0, 'fix7.stale.state@example.org', 'Fix Seven Stated' );
$a1_copy = array( clone $GLOBALS['posts'][ $a1_id ], $GLOBALS['pmeta'][ $a1_id ] );
$a1_done = WPCPM_People_Privacy::erase( 'fix7.stale.state@example.org' );
list( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] ) = $a1_copy;
$a1_state = WPCPM_Mentor_Records::set_state( 'mntFIXSEVEN000012', WPCPM_Mentor_Records::INACTIVE, array( 'actor' => 9, 'ground' => 'manager', 'note' => 'FIX7-STALE-STATE-NOTE' ) );
unset( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] );
ck(
	'set_state() with a note, of a mentor record erased whole by another request, this request\'s copies read before: refused as erased under the lock, no note in its history, the state as the erasure left it',
	array( $a1_done, is_wp_error( $a1_state ) ? $a1_state->get_error_code() : $a1_state, wpcpm_fix6b_mentor_words( 'mntFIXSEVEN000012' ), WPCPM_Mentor_Records::get( $a1_id )['state'] ),
	array( $done_clean, 'wpcpm_mrec_erased', array(), 'active' )
);

wpcpm_test_eraser_world();
wpcpm_test_user( 7301, 'fix7.holder@example.org', 'Fix Seven Holder' );
$a1_id   = mentor( 'mntFIXSEVEN000013', 7301, 'fix7.old.address@example.org', 'Fix Seven Holder' );
$a1_copy = array( clone $GLOBALS['posts'][ $a1_id ], $GLOBALS['pmeta'][ $a1_id ] );
$a1_new  = WPCPM_Mentor_Records::patch( $a1_id, array( 'email' => 'fix7.new.address@example.org' ), 9, 'manager' );
list( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] ) = $a1_copy;
$a1_blank = WPCPM_Mentor_Records::blank_address( $a1_id, 'fix7.old.address@example.org', 9, 'manager' );
unset( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] );
ck(
	'blank_address() of the old address, after another request corrected it, this request\'s copies read before: nothing blanked, the corrected address kept',
	array( is_wp_error( $a1_new ) ? $a1_new->get_error_code() : array_keys( $a1_new ), is_wp_error( $a1_blank ) ? $a1_blank->get_error_code() : $a1_blank, WPCPM_Mentor_Records::get( $a1_id )['email'] ),
	array( array( 'email' ), array(), 'fix7.new.address@example.org' )
);

wpcpm_test_eraser_world();
$a1_id   = mentor( 'mntFIXSEVEN000014', 0, 'fix7.stale.erase@example.org', 'Fix Seven Erased', array( 'help_desk' => 'https://example.org/fix7-desk' ) );
$a1_lock = WPCPM_Mentor_Records::LOCK_PREFIX . 'mntFIXSEVEN000014';
// The store's erase takes the record's lock again: this request's copies by then are of a time it had no help desk.
wpcpm_fix6_at_take(
	$a1_lock,
	2,
	static function () use ( $a1_id ) {
		$GLOBALS['post_copy'][ $a1_id ] = clone $GLOBALS['posts'][ $a1_id ];
		$GLOBALS['meta_copy'][ $a1_id ] = array_merge( $GLOBALS['pmeta'][ $a1_id ], array( WPCPM_Mentor_Records::FIELDS['help_desk'] => array( '' ) ) );
	}
);
$a1_done = WPCPM_People_Privacy::erase( 'fix7.stale.erase@example.org' );
$GLOBALS['before_sreg_lock'] = null;
unset( $GLOBALS['post_copy'][ $a1_id ], $GLOBALS['meta_copy'][ $a1_id ] );
$a1_after = WPCPM_Mentor_Records::get( $a1_id );
ck(
	'erase() of a mentor record, this request\'s copies stale when the store takes the lock again: the record is read afresh and erased whole the first time, its help desk too, the mark taken off',
	array( $a1_done, $a1_after['help_desk'], WPCPM_People_Privacy::is_erased( $a1_after, true ), wpcpm_test_marks( $a1_id ), WPCPM_Lock::until( $a1_lock ) ),
	array( $done_clean, '', true, array(), 0 )
);

// A2. The read-back reads a shared call's and a shared note's rows past this request's copies of their meta, and
// asks for the notes past the query's kept answer.

wpcpm_test_eraser_world();
list( $a2_a_id, $a2_a_key, $a2_a_lock ) = wpcpm_fix6_person( 121, 'fix7.shared.call.a@example.org' );
list( $a2_b_id, $a2_b_key )             = wpcpm_fix6_person( 122, 'fix7.shared.call.b@example.org' );
$a2_call                  = wpcpm_fix6_session( array( 12101 => $a2_a_key, 12201 => $a2_b_key ) );
$GLOBALS['before_let_go'] = array(
	$a2_a_lock,
	static function () use ( $a2_call, $a2_a_key ) {
		// This request read the call's rows once A's were deleted; another request then wrote them back in the table.
		$GLOBALS['meta_copy'][ $a2_call ]                                = $GLOBALS['pmeta'][ $a2_call ];
		$GLOBALS['pmeta'][ $a2_call ][ WPCPM_Mentor_Calls::META_RECORD ][]  = $a2_a_key;
		$GLOBALS['pmeta'][ $a2_call ][ WPCPM_Mentor_Calls::META_STUDENT ][] = 12101;
	},
);
$a2_first = WPCPM_People_Privacy::erase( 'fix7.shared.call.a@example.org' );
$GLOBALS['before_let_go'] = null;
unset( $GLOBALS['meta_copy'][ $a2_call ] );
$a2_mark = wpcpm_test_marks( $a2_a_id );
$a2_rest = wpcpm_fix6_erased( 'fix7.shared.call.a@example.org' );
ck(
	'the read-back of a shared session, this request\'s copy of its meta read before the student\'s rows came back: the rows are seen, the mark kept, answered retained with one message; the next erasure takes them out and finishes it',
	array( $a2_first['items_retained'], $a2_first['messages'], $a2_mark, $a2_rest, wpcpm_test_marks( $a2_a_id ), WPCPM_Mentor_Calls::attendee_records( $a2_call ) ),
	array( true, array( $changing_sentence ), array( wp_hash( 'fix7.shared.call.a@example.org' ) ), $done_clean, array(), array( $a2_b_key ) )
);

wpcpm_test_eraser_world();
list( $a2_a_id, $a2_a_key, $a2_a_lock ) = wpcpm_fix6_person( 123, 'fix7.shared.note.a@example.org' );
list( $a2_b_id, $a2_b_key )             = wpcpm_fix6_person( 124, 'fix7.shared.note.b@example.org' );
$a2_note = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Notes::POST_TYPE, 'post_status' => 'private', 'post_author' => 61, 'post_content' => 'FIX7-SHARED-NOTE', 'post_title' => 'Group session note, 2 students' ) );
add_post_meta( $a2_note, WPCPM_Mentor_Notes::META_STUDENT, $a2_a_key );
add_post_meta( $a2_note, WPCPM_Mentor_Notes::META_STUDENT, $a2_b_key );
update_post_meta( $a2_note, WPCPM_Mentor_Notes::META_AUDIENCE, WPCPM_Mentor_Notes::AUDIENCE_MENTOR );
$GLOBALS['before_let_go'] = array(
	$a2_a_lock,
	static function () use ( $a2_note, $a2_a_key ) {
		$GLOBALS['meta_copy'][ $a2_note ]                                 = $GLOBALS['pmeta'][ $a2_note ];
		$GLOBALS['pmeta'][ $a2_note ][ WPCPM_Mentor_Notes::META_STUDENT ][] = $a2_a_key;
	},
);
$a2_first = WPCPM_People_Privacy::erase( 'fix7.shared.note.a@example.org' );
$GLOBALS['before_let_go'] = null;
unset( $GLOBALS['meta_copy'][ $a2_note ] );
$a2_mark = wpcpm_test_marks( $a2_a_id );
$a2_rest = wpcpm_fix6_erased( 'fix7.shared.note.a@example.org' );
ck(
	'the read-back of a shared note, this request\'s copy of its meta read before the student\'s row came back: the row is seen, the mark kept, answered retained with one message; the next erasure takes it out and finishes it',
	array( $a2_first['items_retained'], $a2_first['messages'], $a2_mark, $a2_rest, wpcpm_test_marks( $a2_a_id ), get_post_meta( $a2_note, WPCPM_Mentor_Notes::META_STUDENT, false ) ),
	array( true, array( $changing_sentence ), array( wp_hash( 'fix7.shared.note.a@example.org' ) ), $done_clean, array(), array( $a2_b_key ) )
);

wpcpm_test_eraser_world();
wpcpm_test_user( 12501, 'fix7.cached.note@example.org', 'Fix Seven Cached' );
$a2_id    = enroll( 'recFIXSEVEN000125', 12501, 'fix7.cached.note@example.org', 'Fix Seven Cached', array( 'state' => 'enrolled' ) );
$a2_key   = WPCPM_Enrollments::get( $a2_id )['key'];
$a2_notes = new ReflectionMethod( 'WPCPM_People_Privacy', 'notes_of' );

if ( PHP_VERSION_ID < 80100 ) {
	$a2_notes->setAccessible( true );
}

// In the moment before the read-back takes the person's lock, this request asks for the notes (the query cache keeps
// the answer), and another request writes a note for the key in the table.
wpcpm_fix6_at_take(
	WPCPM_Enrollments::lock_name( 12501, '' ),
	3,
	static function () use ( $a2_notes, $a2_key ) {
		$GLOBALS['qcache_on'] = true;
		$a2_notes->invoke( null, array( $a2_key ) );

		$note               = new WP_Post();
		$note->ID           = 99725;
		$note->post_type    = WPCPM_Mentor_Notes::POST_TYPE;
		$note->post_status  = 'private';
		$note->post_author  = '61';
		$note->post_title   = 'Note';
		$note->post_content = 'FIX7-CACHED-NOTE';

		$GLOBALS['posts'][99725]                                   = $note;
		$GLOBALS['pmeta'][99725][ WPCPM_Mentor_Notes::META_STUDENT ] = array( $a2_key );
	}
);
$a2_first = WPCPM_People_Privacy::erase( 'fix7.cached.note@example.org' );
$GLOBALS['before_sreg_lock'] = null;
$GLOBALS['qcache_on']        = false;
$GLOBALS['qcache']           = array();
$a2_mark = wpcpm_test_marks( $a2_id );
$a2_rest = wpcpm_fix6_erased( 'fix7.cached.note@example.org' );
ck(
	'the read-back asks for the notes past the query\'s kept answer: a note written for the key after this request asked keeps the mark on, answered retained with one message; the next erasure deletes it and finishes',
	array( $a2_first['items_retained'], $a2_first['messages'], $a2_mark, $a2_rest, wpcpm_test_marks( $a2_id ), isset( $GLOBALS['posts'][99725] ) ),
	array( true, array( $changing_sentence ), array( wp_hash( 'fix7.cached.note@example.org' ) ), $done_clean, array(), false )
);

// A3. A call's writers lock the account's own enrollment when its stored link is empty or names no enrollment.

if ( ! class_exists( 'WPCPM_Students_Sync', false ) ) {
	/** The students sync, as far as the calls ask it: the user meta key of an account's stored record link. */
	class WPCPM_Students_Sync {
		const META_RECORD_ID = 'wpcpm_student_record_id';
	}
}

$a3_seen = array();

foreach ( array( 'empty', 'stale' ) as $a3_n => $a3_case ) {
	wpcpm_test_eraser_world();
	$a3_user  = 13001 + $a3_n;
	$a3_email = 'fix7.call.' . $a3_case . '@example.org';
	wpcpm_test_user( $a3_user, $a3_email, 'Fix Seven Caller' );
	$a3_id  = enroll( sprintf( 'recFIXSEVEN%06d', $a3_user ), $a3_user, $a3_email, 'Fix Seven Caller', array( 'state' => 'enrolled' ) );
	$a3_key = WPCPM_Enrollments::get( $a3_id )['key'];

	if ( 'stale' === $a3_case ) {
		$GLOBALS['umeta'][ $a3_user ][ WPCPM_Students_Sync::META_RECORD_ID ] = array( 'recNOENROLLMENT01' );
	} else {
		unset( $GLOBALS['umeta'][ $a3_user ][ WPCPM_Students_Sync::META_RECORD_ID ] );
	}

	$a3_call = wpcpm_fix6_session( array() );
	$a3_link = WPCPM_Mentor_Calls::student_record( $a3_user );
	$a3_lock = WPCPM_Enrollments::lock_name( $a3_user, '' );
	$a3_held = null;
	$GLOBALS['sweep'] = array(
		'armed' => true,
		'mode'  => 'call',
		'at'    => 'add_post_meta ' . $a3_call . ' ' . WPCPM_Mentor_Calls::META_STUDENT,
		'log'   => array(),
		'call'  => static function () use ( $a3_lock, &$a3_held ) {
			$a3_held = WPCPM_Lock::until( $a3_lock ) > 0;
		},
	);
	$a3_why   = 'unset';
	$a3_clean = array( WPCPM_Mentor_Calls::add_attendee( $a3_call, $a3_user, $a3_link, $a3_why ), $a3_why, WPCPM_Mentor_Calls::attendee_records( $a3_call ), $a3_held );
	$GLOBALS['sweep'] = null;
	WPCPM_Mentor_Calls::remove_attendee( $a3_call, $a3_user, $a3_key );
	update_post_meta( $a3_id, '_wpcpm_erasing', $fix6_other );
	$a3_why    = 'unset';
	$a3_marked = array( WPCPM_Mentor_Calls::add_attendee( $a3_call, $a3_user, WPCPM_Mentor_Calls::student_record( $a3_user ), $a3_why ), $a3_why );
	$a3_why    = 'unset';
	$a3_given  = array( WPCPM_Mentor_Calls::add_attendee( $a3_call, $a3_user, '', $a3_why ), $a3_why );
	delete_post_meta( $a3_id, '_wpcpm_erasing' );
	$a3_done   = wpcpm_fix6_erased( $a3_email );
	$a3_why    = 'unset';
	$a3_erased = array( WPCPM_Mentor_Calls::add_attendee( $a3_call, $a3_user, WPCPM_Mentor_Calls::student_record( $a3_user ), $a3_why ), $a3_why );

	$a3_seen[ $a3_case ] = array( $a3_link === $a3_key, $a3_clean, $a3_marked, $a3_given, $a3_done, $a3_erased, WPCPM_Mentor_Calls::attendees( $a3_call ), WPCPM_Lock::until( $a3_lock ) );
}

$a3_expected = static function ( $case ) use ( $done_clean ) {
	return array( true, array( true, '', array( sprintf( 'recFIXSEVEN%06d', 'empty' === $case ? 13001 : 13002 ) ), true ), array( false, 'erasing' ), array( false, 'erasing' ), $done_clean, array( false, 'blocked' ), array(), 0 );
};
ck(
	'student_record() of an account whose stored link is empty, or names no enrollment: the account\'s own enrollment, as its mentor card finds it, so add_attendee() writes under its lock, refuses it while it is being erased ("erasing"), the empty record given included, and once it is erased ("blocked")',
	$a3_seen,
	array(
		'empty' => $a3_expected( 'empty' ),
		'stale' => $a3_expected( 'stale' ),
	)
);

wpcpm_test_eraser_world();
wpcpm_test_user( 13010, 'fix7.call.none@example.org', 'Fix Seven Nobody' );
$GLOBALS['umeta'][13010][ WPCPM_Students_Sync::META_RECORD_ID ] = array( 'recNOENROLLMENT02' );
wpcpm_test_user( 13011, 'fix7.call.blank@example.org', 'Fix Seven Blank' );
ck(
	'student_record() of an account that holds no enrollment at all: its stored link as before, an empty one empty',
	array( WPCPM_Mentor_Calls::student_record( 13010 ), WPCPM_Mentor_Calls::student_record( 13011 ) ),
	array( 'recNOENROLLMENT02', '' )
);

wpcpm_test_eraser_world();
wpcpm_test_user( 13012, 'fix7.call.copies@example.org', 'Fix Seven Copies' );
enroll( 'recFIXSEVEN013012', 13012, 'fix7.call.copies@example.org', 'Fix Seven Copies', array( 'state' => 'enrolled' ) );
$GLOBALS['umeta'][13012][ WPCPM_Students_Sync::META_RECORD_ID ] = array( 'recNOENROLLMENT03' );
wpcpm_test_user( 13013, 'fix7.call.copies.blank@example.org', 'Fix Seven Copies Blank' );
enroll( 'recFIXSEVEN013013', 13013, 'fix7.call.copies.blank@example.org', 'Fix Seven Copies Blank', array( 'state' => 'enrolled' ) );
unset( $GLOBALS['umeta'][13013][ WPCPM_Students_Sync::META_RECORD_ID ] );
WPCPM_People::$on = false;
ck(
	'student_record() before the switch, of an account with an enrollment and a stored link that is stale or empty: the stored link as before, the copies being what its mentor card reads then',
	array( WPCPM_Mentor_Calls::student_record( 13012 ), WPCPM_Mentor_Calls::student_record( 13013 ) ),
	array( 'recNOENROLLMENT03', '' )
);
WPCPM_People::$on = true;

// Point 6, C3. An accountless mentor record corrected under its key in the moment before the erasure takes its lock:
// mark() reads it afresh, finds it no longer the person's, and leaves it as corrected.

wpcpm_test_eraser_world();
$m2_id    = mentor( 'mntFIXSEVEN000031', 0, 'fix7.mentor.before@example.org', 'Fix Seven Original Mentor' );
$m2_lock  = WPCPM_Mentor_Records::LOCK_PREFIX . 'mntFIXSEVEN000031';
$m2_write = null;
wpcpm_fix6_at_take(
	$m2_lock,
	1,
	static function () use ( $m2_id, &$m2_write ) {
		$m2_write = WPCPM_Mentor_Records::patch( $m2_id, array( 'email' => 'fix7.mentor.corrected@example.org', 'name' => 'Fix Seven Corrected Mentor' ), 9, 'manager' );
	}
);
WPCPM_People_Privacy::erase( 'fix7.mentor.before@example.org' );
$GLOBALS['before_sreg_lock'] = null;
$m2_after = WPCPM_Mentor_Records::get( $m2_id );
ck(
	'mark(): an accountless mentor record corrected under its key in the moment before the erasure takes its lock is read afresh and left unmarked, its corrected name and address kept, the lock let go',
	array( is_wp_error( $m2_write ) ? $m2_write->get_error_code() : array_keys( $m2_write ), $m2_after['name'], $m2_after['email'], wpcpm_test_marks( $m2_id ), WPCPM_Lock::until( $m2_lock ) ),
	array( array( 'name', 'email' ), 'Fix Seven Corrected Mentor', 'fix7.mentor.corrected@example.org', array(), 0 )
);

// Point 6, C3. A removed enrollment that an erasure marked, met by a real note writer: with_key() finds it, removed as it
// is, and refuses it under its lock.

$group_world();
list( $m4_id, $m4_key, $m4_lock ) = wpcpm_fix6_person( 132, 'fix7.removed.marked@example.org' );
WPCPM_Enrollments::remove( $m4_key, 9 );
update_post_meta( $m4_id, '_wpcpm_erasing', wp_hash( 'fix7.removed.marked@example.org' ) );
$m4_notes = wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE );
$m4_note  = WPCPM_Mentor_Notes::add_for_records( 0, 'FIX7-REMOVED-RECORD-NOTE', array( $m4_key ) );
ck(
	'add_for_records() of a removed enrollment an erasure marked: with_key() finds it, removed as it is, and leaves it out, so the note is refused for nobody left and no post is made, the lock let go',
	array( is_wp_error( $m4_note ) ? $m4_note->get_error_code() : $m4_note, wpcpm_fix6_posts( WPCPM_Mentor_Notes::POST_TYPE ) === $m4_notes, WPCPM_Lock::until( $m4_lock ) ),
	array( 'wpcpm_note_nobody', true, 0 )
);

// Point 6, A4. The read-back of an enrollment: a registry entry of it written in the moment before its lock is taken
// keeps the mark on.

wpcpm_test_eraser_world();
wpcpm_test_user( 14001, 'fix7.registry@example.org', 'Fix Seven Registry' );
$l2_id  = enroll( 'recFIXSEVEN014001', 14001, 'fix7.registry@example.org', 'Fix Seven Registry', array( 'state' => 'enrolled' ) );
$l2_key = WPCPM_Enrollments::get( $l2_id )['key'];
wpcpm_test_attachment( 99730, 14001, '2026/12/fix7-registry.png' );
wpcpm_fix6_at_take(
	WPCPM_Enrollments::lock_name( 14001, '' ),
	3,
	static function () use ( $l2_key ) {
		$registry                      = wpcpm_test_registry();
		$registry['attFIXSEVEN014001'] = array(
			'row'    => $l2_key,
			'column' => 'Final report',
			'stored' => array(
				'attachment' => 99730,
				'name'       => 'fix7-registry.png',
			),
		);
		update_option( WPCPM_People_Files::OPT, $registry, false );
	}
);
$l2_first = WPCPM_People_Privacy::erase( 'fix7.registry@example.org' );
$GLOBALS['before_sreg_lock'] = null;
$l2_mark = wpcpm_test_marks( $l2_id );
$l2_rest = wpcpm_fix6_erased( 'fix7.registry@example.org' );
ck(
	'finish(): a registry entry of the enrollment written in the moment before its read-back takes the lock keeps the mark on, answered retained with one message; the next erasure takes the entry and its file out and finishes it',
	array( $l2_first['items_retained'], $l2_first['messages'], $l2_mark, $l2_rest, wpcpm_test_marks( $l2_id ), isset( wpcpm_test_registry()['attFIXSEVEN014001'] ), isset( $GLOBALS['posts'][99730] ) ),
	array( true, array( $changing_sentence ), array( wp_hash( 'fix7.registry@example.org' ) ), $done_clean, array(), false, false )
);

// Point 6, A4. The read-back of an enrollment whose mark another request replaced, or took off, in the moment before its
// lock is taken: the record is not this erasure's any more, and nothing of it is said, though a note keyed to it waits.

$l3_seen = array();

foreach ( array( 'replaced', 'removed' ) as $l3_n => $l3_case ) {
	wpcpm_test_eraser_world();
	$l3_user  = 14101 + $l3_n;
	$l3_email = 'fix7.mark.' . $l3_case . '@example.org';
	wpcpm_test_user( $l3_user, $l3_email, 'Fix Seven Marked' );
	$l3_id  = enroll( sprintf( 'recFIXSEVEN%06d', $l3_user ), $l3_user, $l3_email, 'Fix Seven Marked', array( 'state' => 'enrolled' ) );
	$l3_key = WPCPM_Enrollments::get( $l3_id )['key'];
	wpcpm_fix6_at_take(
		WPCPM_Enrollments::lock_name( $l3_user, '' ),
		3,
		static function () use ( $l3_case, $l3_id, $l3_key, $fix6_other ) {
			if ( 'replaced' === $l3_case ) {
				$GLOBALS['pmeta'][ $l3_id ]['_wpcpm_erasing'] = array( $fix6_other );
			} else {
				unset( $GLOBALS['pmeta'][ $l3_id ]['_wpcpm_erasing'] );
			}

			$note = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Notes::POST_TYPE, 'post_status' => 'private', 'post_author' => 61, 'post_content' => 'FIX7-AFTER-MARK-NOTE', 'post_title' => 'Note' ) );
			add_post_meta( $note, WPCPM_Mentor_Notes::META_STUDENT, $l3_key );
		}
	);
	$l3_answer = WPCPM_People_Privacy::erase( $l3_email );
	$GLOBALS['before_sreg_lock'] = null;
	$l3_seen[ $l3_case ] = array( $l3_answer, wpcpm_test_marks( $l3_id ), WPCPM_Lock::until( WPCPM_Enrollments::lock_name( $l3_user, '' ) ) );
}

ck(
	'finish(): an enrollment whose mark another request replaced with its own, or took off, before the read-back takes the lock is not read back by this erasure: nothing said of it though a note waits for its key, the mark as that request left it, the lock let go',
	$l3_seen,
	array(
		'replaced' => array( $done_clean, array( $fix6_other ), 0 ),
		'removed'  => array( $done_clean, array(), 0 ),
	)
);

$GLOBALS['current_user'] = 9;
$_POST                   = array();

echo "\n=== Under WP-CLI ===\n";

// Last, since a constant cannot be taken back: a command sets the time, as an admin request and a cron run do.
unset( $GLOBALS['opts']['wpcpm_people_tools_since'] );
$GLOBALS['request'] = 'front';
define( 'WP_CLI', true );
WPCPM_People_Privacy::init();

ck( 'a WP-CLI command sets the time too, when no request did before', isset( $GLOBALS['opts']['wpcpm_people_tools_since'] ) && is_int( $GLOBALS['opts']['wpcpm_people_tools_since'] ), true );

// Fix 8: saved parity report (F2) and record-keyed redraw notes in other accounts (F5).
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity.php';
WPCPM_People::$on = true;
wpcpm_test_user( 151, 'fix8.student@example.org', 'Invented Student' );
wpcpm_test_user( 199, 'fix8.admin@example.org', 'Invented Administrator' );
wpcpm_test_user( 200, 'fix8.second.admin@example.org', 'Another Invented Administrator' );
$GLOBALS['current_user'] = 199;
$f8_key                  = 'enrFIXEIGHT000001';
// The roster pair below is the student's own row: the record's side of a pair comes from the enrollment that keeps its Students ID.
$f8_id                   = enroll( $f8_key, 151, 'fix8.student@example.org', 'Invented Student', array( 'username' => 'current-profile', 'airtable' => array( 'students' => 'recSTUD0000000001', 'reports' => '', 'feedback' => '' ) ) );

$f8_work   = array(
	'diffs'  => array(),
	'rows'   => array(),
	'counts' => array(
		'username_differs' => 0,
		'name_differs'     => 0,
		'email_differs'    => 0,
		'dates_differ'     => 0,
	),
);
$f8_pair   = new ReflectionMethod( 'WPCPM_People_Parity', 'pair_diffs' );
$f8_finish = new ReflectionMethod( 'WPCPM_People_Parity', 'finish' );
if ( PHP_VERSION_ID < 80100 ) {
	$f8_pair->setAccessible( true );
	$f8_finish->setAccessible( true );
}
$f8_copy   = array(
	'school' => 'recSCH00000000001',
	'row'    => array(
		'username'  => 'PRIOR-FIX8-PROFILE',
		'name'      => 'PRIOR-FIX8-NAME',
		'email_key' => 'prior.fix8@example.org',
		'start'     => '2026-01-01',
	),
);
$f8_record = array(
	'school' => 'recSCH00000000001',
	'row'    => array(
		'username'  => 'current-profile',
		'name'      => 'CURRENT-FIX8-NAME',
		'email_key' => 'current.fix8@example.org',
		'start'     => '2026-02-01',
	),
);
$f8_args   = array( &$f8_work, $f8_copy, $f8_record, 'recSTUD0000000001', false, array(), 'recSCH00000000001', array( 'recSCH00000000001', 'recSTUD0000000001' ) );
$f8_pair->invokeArgs( null, $f8_args );
$f8_part              = $f8_finish->invoke( null, $f8_work, array(), time(), true, 'students' );
$f8_part['answers'][] = array(
	'subject'    => 'student:151',
	'field'      => 'name',
	'copies'     => 'OLD-PROG-NAME',
	'record'     => 'Invented Student',
	'first_seen' => time(),
);
$f8_part['problems'][] = array(
	'case'    => 'cannot_pair',
	'blocks'  => true,
	'who'     => 'fix8.student@example.org',
	'records' => array( $f8_key ),
	'note'    => 'These rows cannot be told apart.',
);
$f8_part['problems'][] = array(
	'case'    => 'same_person',
	'blocks'  => false,
	'who'     => 'fix8.student@example.org, other.fix8@example.org',
	'records' => array( $f8_key, 'enrOTHER000000001' ),
	'note'    => 'Two accounts look like one person.',
);
$f8_part['problems'][] = array(
	'case'    => 'cannot_pair',
	'blocks'  => true,
	'who'     => 'other.fix8@example.org',
	'records' => array( 'enrOTHER000000001' ),
	'note'    => 'OTHER-FIX8-PROBLEM',
);
WPCPM_People_Parity::save( array( 'built' => time(), 'parts' => array( 'students' => $f8_part ) ) );

WPCPM_Flash::keep( 'enrollment-note:' . $f8_key, array( 'note' => 'PRIVATE-FIX8-KEPT' ) );
WPCPM_Flash::keep( 'enrollment-move:' . $f8_key, array( 'decision' => 'not_continuing', 'note' => 'PRIVATE-FIX8-MOVE' ) );
WPCPM_Flash::set( 'unrelated', 'KEEP-FIX8-CHANNEL', 199 );

$f8_export = WPCPM_People_Privacy::export( 'fix8.student@example.org' );
ck(
	'F2 parity exporter gives old and current username, name, address and own problem address without leaking other people',
	array(
		held( $f8_export['data'], array( 'PRIOR-FIX8-PROFILE', 'current-profile', 'PRIOR-FIX8-NAME', 'CURRENT-FIX8-NAME', 'prior.fix8@example.org', 'current.fix8@example.org', 'OLD-PROG-NAME', 'fix8.student@example.org' ) ),
		strpos( json_encode( $f8_export ), 'other.fix8@example.org' ),
	),
	array(
		array( 'PRIOR-FIX8-PROFILE', 'current-profile', 'PRIOR-FIX8-NAME', 'CURRENT-FIX8-NAME', 'prior.fix8@example.org', 'current.fix8@example.org', 'OLD-PROG-NAME', 'fix8.student@example.org' ),
		false,
	)
);
ck(
	'F5 exporter gives the subject unsaved enrollment note text from another account without naming the holder',
	array(
		held( $f8_export['data'], array( 'PRIVATE-FIX8-KEPT', 'PRIVATE-FIX8-MOVE' ) ),
		strpos( json_encode( $f8_export ), 'fix8.admin@example.org' ),
	),
	array(
		array( 'PRIVATE-FIX8-KEPT', 'PRIVATE-FIX8-MOVE' ),
		false,
	)
);

$f8_blocks     = count( WPCPM_People_Parity::blocking() );
$f8_busy_token = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$f8_busy       = WPCPM_People_Privacy::erase( 'fix8.student@example.org' );
ck( 'F2 busy fill lock retains the saved parity report and person for retry', array( $f8_busy['items_retained'], WPCPM_Enrollments::get( $f8_id )['name'], false !== strpos( json_encode( WPCPM_People_Parity::read() ), 'PRIOR-FIX8-PROFILE' ) ), array( true, 'Invented Student', true ) );
WPCPM_Lock::release( 'wpcpm_people_fill', $f8_busy_token );

$GLOBALS['refuse_calls'] = array( 'update_option wpcpm_people_parity' );
$f8_refused              = WPCPM_People_Privacy::erase( 'fix8.student@example.org' );
ck( 'F2 refused parity save retains identifiers for retry and releases switch and fill locks', array( $f8_refused['items_retained'], WPCPM_Enrollments::get( $f8_id )['name'], WPCPM_Lock::until( 'wpcpm_people_switch' ), WPCPM_Lock::until( 'wpcpm_people_fill' ) ), array( true, 'Invented Student', 0, 0 ) );
$GLOBALS['refuse_calls'] = array();

$GLOBALS['opts']['wpcpm_people_switch_steps'] = array( 'started' => time() );
$f8_erased                                    = WPCPM_People_Privacy::erase( 'fix8.student@example.org' );
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'] );
$f8_stored = json_encode( WPCPM_People_Parity::read() );
ck(
	'F2 parity erasure removes personal values while keeping blocking guard, non-personal diffs, switch message and other people',
	array(
		strpos( $f8_stored, 'PRIOR-FIX8-PROFILE' ),
		strpos( $f8_stored, 'current-profile' ),
		strpos( $f8_stored, 'PRIOR-FIX8-NAME' ),
		strpos( $f8_stored, 'CURRENT-FIX8-NAME' ),
		strpos( $f8_stored, 'OLD-PROG-NAME' ),
		strpos( $f8_stored, 'prior.fix8@example.org' ),
		strpos( $f8_stored, 'current.fix8@example.org' ),
		strpos( $f8_stored, 'fix8.student@example.org' ),
		count( WPCPM_People_Parity::blocking() ),
		false !== strpos( $f8_stored, '2026-01-01' ),
		false !== strpos( $f8_stored, 'other.fix8@example.org' ),
		false !== strpos( $f8_stored, 'OTHER-FIX8-PROBLEM' ),
		! empty( $f8_erased['messages'] ),
	),
	array( false, false, false, false, false, false, false, false, $f8_blocks, true, true, true, true )
);
ck(
	'F5 eraser sweeps enrollment kept notes from other accounts while preserving unrelated flash channels',
	array(
		strpos( json_encode( get_user_meta( 199, WPCPM_Flash::META, true ) ), 'PRIVATE-FIX8-KEPT' ),
		strpos( json_encode( get_user_meta( 199, WPCPM_Flash::META, true ) ), 'PRIVATE-FIX8-MOVE' ),
		get_user_meta( 199, WPCPM_Flash::META, true )['unrelated'] ?? '',
	),
	array( false, false, 'KEEP-FIX8-CHANNEL' )
);
$f8_repeat = WPCPM_People_Privacy::erase( 'fix8.student@example.org' );
ck( 'F2 F5 repeat erasure is idempotent with nothing retained', array( $f8_repeat['items_removed'], $f8_repeat['items_retained'] ), array( false, false ) );

wpcpm_test_user( 152, 'fix8.mentor@example.org', 'Invented Mentor' );
$f8_mkey = 'mntFIXEIGHT000001';
$f8_mid  = mentor( $f8_mkey, 152, 'fix8.mentor@example.org', 'Invented Mentor' );
foreach ( array( 152, 199, 200 ) as $f8_holder ) {
	$GLOBALS['current_user'] = $f8_holder;
	WPCPM_Flash::keep( 'mentor-note:' . $f8_mkey, array( 'note' => 'PRIVATE-FIX8-MENTOR-' . $f8_holder ) );
	WPCPM_Flash::keep( 'mentor-state:' . $f8_mkey, array( 'note' => 'PRIVATE-FIX8-STATE-' . $f8_holder ) );
	WPCPM_Flash::set( 'untouched', 'FIX8-PATH C:\\kept', $f8_holder );
}
$f8_mexport = WPCPM_People_Privacy::export( 'fix8.mentor@example.org' );
ck( 'F5 exporter gives a mentor their unsaved mentor card notes from every holder without holder addresses', array( count( of_group( $f8_mexport['data'], 'wpcpm-people-kept-notes' ) ), strpos( json_encode( $f8_mexport ), 'fix8.second.admin@example.org' ) ), array( 6, false ) );
$GLOBALS['refuse_calls'] = array( 'update_user_meta 200 wpcpm_flash' );
$f8_mrefused             = WPCPM_People_Privacy::erase( 'fix8.mentor@example.org' );
ck( 'F5 refused redraw flash cleanup retains the mentor record for retry', array( $f8_mrefused['items_retained'], WPCPM_Mentor_Records::get( $f8_mid )['email'] ), array( true, 'fix8.mentor@example.org' ) );
$GLOBALS['refuse_calls'] = array();
$f8_mclean               = WPCPM_People_Privacy::erase( 'fix8.mentor@example.org' );
$f8_mleft                = array();
foreach ( array( 199, 200 ) as $f8_holder ) {
	$f8_pending = get_user_meta( $f8_holder, WPCPM_Flash::META, true );
	$f8_mleft[] = array( strpos( json_encode( $f8_pending ), 'PRIVATE-FIX8-' ), $f8_pending['untouched'] ?? '' );
}
ck(
	'F5 eraser sweeps mentor note and state typing in every account with unrelated flash channels and backslashes intact',
	array( $f8_mclean['items_retained'], $f8_mleft, get_user_meta( 152, WPCPM_Flash::META, true ) ),
	array( false, array_fill( 0, 2, array( false, 'FIX8-PATH C:\\kept' ) ), '' )
);

// Fix 9: the Opus whole-branch review's findings 1 to 5 (8 and 9 are the snapshots', in bin/test-grad-snapshots.php).
$GLOBALS['current_user'] = 199;

/**
 * A students part from roster pairs, as the fill's comparison builds one: Students ID => array( today's row, the
 * record's row ), and from fix 11 on a third entry, the keys the fill read for the pair: `copies` (today's row's
 * mentor key), `record` (the paired enrollment's mentor key) and `enrollment` (that enrollment's key).
 */
function wpcpm_fix9_part( array $pairs, array $answers = array(), array $problems = array() ) {
	$work   = array(
		'diffs'  => array(),
		'rows'   => array(),
		'counts' => array(
			'username_differs'    => 0,
			'name_differs'        => 0,
			'email_differs'       => 0,
			'mentor_name_differs' => 0,
			'dates_differ'        => 0,
		),
	);
	$pair   = new ReflectionMethod( 'WPCPM_People_Parity', 'pair_diffs' );
	$finish = new ReflectionMethod( 'WPCPM_People_Parity', 'finish' );
	if ( PHP_VERSION_ID < 80100 ) {
		$pair->setAccessible( true );
		$finish->setAccessible( true );
	}
	foreach ( $pairs as $rid => $sides ) {
		$copy = array(
			'school' => 'recSCH00000000001',
			'row'    => $sides[0],
		);
		$rec  = array(
			'school' => 'recSCH00000000001',
			'row'    => $sides[1],
		);
		if ( isset( $sides[2] ) ) {
			$copy['mentor'] = $sides[2]['copies'];
			$rec['mentor']  = $sides[2]['record'];
			$rec['key']     = $sides[2]['enrollment'];
		}
		$args = array( &$work, $copy, $rec, (string) $rid, false, array(), 'recSCH00000000001', array( 'recSCH00000000001', (string) $rid ) );
		$pair->invokeArgs( null, $args );
	}
	$part = $finish->invoke( null, $work, array(), time(), true, 'students' );
	foreach ( $answers as $answer ) {
		$part['answers'][] = $answer + array( 'first_seen' => time() );
	}
	foreach ( $problems as $problem ) {
		$part['problems'][] = $problem;
	}
	WPCPM_People_Parity::save( array( 'built' => time(), 'parts' => array( 'students' => $part ) ) );
}

/** The keys a fill from fix 11 on keeps on each mentor answer of a card: the card's two mentor record IDs. */
function wpcpm_fix9_card_keys( $copies, $record ) {
	return array(
		'keys' => array(
			'copies' => $copies,
			'record' => $record,
		),
	);
}

/** Which of some texts the stored comparison holds. */
function wpcpm_fix9_stored( array $needles ) {
	$text = (string) json_encode( get_option( 'wpcpm_people_parity' ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

	return array_values(
		array_filter(
			$needles,
			static function ( $needle ) use ( $text ) {
				return false !== strpos( $text, $needle );
			}
		)
	);
}

// Finding 1, the review's alias probe: Bea's Students row, whose Airtable copy carries Alice's username and address.
wpcpm_test_user( 161, 'fix9.alice@example.org', 'Invented Alice' );
wpcpm_test_user( 162, 'fix9.bea@example.org', 'Invented Bea' );
enroll( 'enrFIXNINEALICE01', 161, 'fix9.alice@example.org', 'Invented Alice', array( 'username' => 'fix9-alice-profile', 'airtable' => array( 'students' => 'recFIXNINEALICE01', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFIXNINEBEAST01', 162, 'fix9.bea@example.org', 'Invented Bea', array( 'username' => 'fix9-bea-profile', 'airtable' => array( 'students' => 'recFIXNINEBEAST01', 'reports' => '', 'feedback' => '' ) ) );
wpcpm_fix9_part(
	array(
		'recFIXNINEBEAST01' => array(
			array( 'username' => 'fix9-alice-profile', 'email_key' => 'fix9.alice@example.org', 'name' => 'FIX9-BEA-OLD-NAME' ),
			array( 'username' => 'fix9-bea-profile', 'email_key' => 'fix9.bea@example.org', 'name' => 'FIX9-BEA-NAME' ),
		),
	)
);
$f9_people = array( 'fix9-alice-profile', 'fix9.alice@example.org', 'fix9-bea-profile', 'fix9.bea@example.org', 'FIX9-BEA-OLD-NAME', 'FIX9-BEA-NAME' );
ck(
	'F9 finding 1: another person\'s row that holds Alice\'s username and address gives Alice those two values alone, none of Bea\'s',
	held( of_group( WPCPM_People_Privacy::export( 'fix9.alice@example.org' )['data'], 'wpcpm-people-parity' ), $f9_people ),
	array( 'fix9-alice-profile', 'fix9.alice@example.org' )
);
$f9_alice_erased = WPCPM_People_Privacy::erase( 'fix9.alice@example.org' );
ck(
	'F9 finding 1: Alice\'s erasure blanks her two values on Bea\'s row and keeps Bea\'s username, address and names',
	array( $f9_alice_erased['items_retained'], wpcpm_fix9_stored( $f9_people ) ),
	array( false, array( 'fix9-bea-profile', 'fix9.bea@example.org', 'FIX9-BEA-OLD-NAME', 'FIX9-BEA-NAME' ) )
);

// Finding 2, the review's who probe: a link_disagrees row about Bea's Students row whose link names Carl's report row.
wpcpm_test_user( 168, 'fix9.carl@example.org', 'Invented Carl' );
enroll( 'enrFIXNINECARL001', 168, 'fix9.carl@example.org', 'Invented Carl', array( 'username' => 'fix9-carl-profile', 'airtable' => array( 'students' => 'recFIXNINECARL001', 'reports' => 'recFIXNINECARLRP1', 'feedback' => '' ) ) );
wpcpm_fix9_part(
	array(),
	array(),
	array(
		array(
			'case'    => 'link_disagrees',
			'blocks'  => true,
			'who'     => 'fix9.bea@example.org',
			'records' => array( 'recFIXNINEBEAST01', 'recFIXNINECARLRP1' ),
			'note'    => 'FIX9-LINK-NOTE',
		),
	)
);
ck(
	'F9 finding 2: a row whose only address is Bea\'s is not Carl\'s, though its records name Carl\'s report row',
	held( WPCPM_People_Privacy::export( 'fix9.carl@example.org' )['data'], array( 'fix9.bea@example.org' ) ),
	array()
);
$f9_carl_erased = WPCPM_People_Privacy::erase( 'fix9.carl@example.org' );
ck(
	'F9 finding 2: Carl\'s erasure leaves the blocking row\'s who alone, so the Administrator still sees whom to fix',
	array( $f9_carl_erased['items_retained'], wpcpm_fix9_stored( array( 'fix9.bea@example.org', 'FIX9-LINK-NOTE' ) ), count( WPCPM_People_Parity::blocking() ) ),
	array( false, array( 'fix9.bea@example.org', 'FIX9-LINK-NOTE' ), 1 )
);

// Finding 3, the review's mentor-name probe: the mentor's name on the roster and on the card, where only the name differs.
wpcpm_test_user( 163, 'fix9.mentor@example.org', 'Invented Mentor' );
wpcpm_test_user( 164, 'fix9.other.mentor@example.org', 'Invented Other Mentor' );
mentor( 'recFIXNINEMNTR001', 163, 'fix9.mentor@example.org', 'FIX9-MENTOR-NAME' );
mentor( 'recFIXNINEMNTR002', 164, 'fix9.other.mentor@example.org', 'FIX9-OTHER-MENTOR-NAME' );
foreach ( array( 165 => array( '001', 'recFIXNINEMNTR001' ), 166 => array( '002', 'recFIXNINEMNTR002' ), 167 => array( '003', 'recFIXNINEMNTR002' ), 0 => array( '004', 'recFIXNINEMNTR001' ) ) as $f9_uid => $f9_of ) {
	$f9_email = 'fix9.mentee.' . $f9_of[0] . '@example.org';
	if ( $f9_uid > 0 ) {
		wpcpm_test_user( $f9_uid, $f9_email, 'Invented Mentee ' . $f9_of[0] );
	}
	enroll( 'enrFIXNINESTUD' . $f9_of[0], $f9_uid, $f9_email, 'Invented Mentee ' . $f9_of[0], array( 'state' => 'enrolled', 'mentor' => $f9_of[1], 'airtable' => array( 'students' => 'recFIXNINESTUD' . $f9_of[0], 'reports' => '', 'feedback' => '' ) ) );
}
// The copies' cards, as the students sync writes them: the first two follow their mentors; the third still names the first mentor.
update_user_meta( 165, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXNINEMNTR001', 'name' => 'FIX9-MENTOR-OLD-SPELLING' ) );
update_user_meta( 166, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXNINEMNTR002', 'name' => 'FIX9-OTHER-OLD-SPELLING' ) );
update_user_meta( 167, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXNINEMNTR001', 'name' => 'FIX9-M1-ON-S3' ) );
// Fix 10: today's side of a row is tied only by today's keys. The student with no account holds no card, so the
// first mentor's list (`wpcpm_mentees`, which the site writes by enrollment key) is what names them today. Fix 11:
// the fill keeps the keys it read with each answer (each pair's third entry, each card answer's `keys`), and the
// privacy tools read those alone.
update_user_meta( 163, 'wpcpm_mentees', array( array( 'record_id' => 'enrFIXNINESTUD004', 'name' => 'Invented Mentee 004', 'is_past' => false ) ) );
wpcpm_fix9_part(
	array(
		'recFIXNINESTUD001' => array( array( 'mentor_name' => 'FIX9-MENTOR-OLD-SPELLING' ), array( 'mentor_name' => 'FIX9-MENTOR-NAME' ), array( 'copies' => 'recFIXNINEMNTR001', 'record' => 'recFIXNINEMNTR001', 'enrollment' => 'enrFIXNINESTUD001' ) ),
		'recFIXNINESTUD002' => array( array( 'mentor_name' => 'FIX9-OTHER-OLD-SPELLING' ), array( 'mentor_name' => 'FIX9-OTHER-MENTOR-NAME' ), array( 'copies' => 'recFIXNINEMNTR002', 'record' => 'recFIXNINEMNTR002', 'enrollment' => 'enrFIXNINESTUD002' ) ),
		// A student with no account: no card of the copies names a key; the first mentor's list did at the fill.
		'recFIXNINESTUD004' => array( array( 'mentor_name' => 'FIX9-NO-ACCOUNT-SPELLING' ), array( 'mentor_name' => 'FIX9-MENTOR-NAME' ), array( 'copies' => 'recFIXNINEMNTR001', 'record' => 'recFIXNINEMNTR001', 'enrollment' => 'enrFIXNINESTUD004' ) ),
	),
	array(
		array( 'subject' => 'student:165', 'field' => 'mentor.name', 'copies' => 'FIX9-MENTOR-OLD-SPELLING', 'record' => 'FIX9-MENTOR-NAME' ) + wpcpm_fix9_card_keys( 'recFIXNINEMNTR001', 'recFIXNINEMNTR001' ),
		array( 'subject' => 'student:166', 'field' => 'mentor.name', 'copies' => 'FIX9-OTHER-OLD-SPELLING', 'record' => 'FIX9-OTHER-MENTOR-NAME' ) + wpcpm_fix9_card_keys( 'recFIXNINEMNTR002', 'recFIXNINEMNTR002' ),
		// The card moved from the first mentor to the other: each side is its own mentor's.
		array( 'subject' => 'student:167', 'field' => 'mentor.record_id', 'copies' => 'recFIXNINEMNTR001', 'record' => 'recFIXNINEMNTR002' ) + wpcpm_fix9_card_keys( 'recFIXNINEMNTR001', 'recFIXNINEMNTR002' ),
		array( 'subject' => 'student:167', 'field' => 'mentor.name', 'copies' => 'FIX9-M1-ON-S3', 'record' => 'FIX9-M2-ON-S3' ) + wpcpm_fix9_card_keys( 'recFIXNINEMNTR001', 'recFIXNINEMNTR002' ),
		array( 'subject' => 'student:167', 'field' => 'mentor.email', 'copies' => 'fix9.mentor@example.org', 'record' => 'fix9.other.mentor@example.org' ) + wpcpm_fix9_card_keys( 'recFIXNINEMNTR001', 'recFIXNINEMNTR002' ),
	)
);
$f9_mine   = array( 'FIX9-MENTOR-OLD-SPELLING', 'FIX9-MENTOR-NAME', 'FIX9-NO-ACCOUNT-SPELLING', 'FIX9-M1-ON-S3' );
$f9_theirs = array( 'FIX9-OTHER-OLD-SPELLING', 'FIX9-OTHER-MENTOR-NAME', 'FIX9-M2-ON-S3', 'fix9.other.mentor@example.org' );
ck(
	'F9 finding 3: the mentor\'s export gives their name on the roster and the cards, by the mentor keys, and not the other mentor\'s',
	held( of_group( WPCPM_People_Privacy::export( 'fix9.mentor@example.org' )['data'], 'wpcpm-people-parity' ), array_merge( $f9_mine, $f9_theirs ) ),
	$f9_mine
);
$f9_mentor_erased = WPCPM_People_Privacy::erase( 'fix9.mentor@example.org' );
ck(
	'F9 finding 3: the mentor\'s erasure blanks their name on the roster and the cards and keeps the other mentor\'s',
	array( $f9_mentor_erased['items_retained'], wpcpm_fix9_stored( array_merge( $f9_mine, $f9_theirs ) ) ),
	array( false, $f9_theirs )
);

// Finding 4: the details forms' kept typing, of an enrollment and of a mentor, in another account.
wpcpm_test_user( 170, 'fix9.details@example.org', 'Invented Details Student' );
wpcpm_test_user( 171, 'fix9.details.mentor@example.org', 'Invented Details Mentor' );
enroll( 'enrFIXNINEDETAIL1', 170, 'fix9.details@example.org', 'Invented Details Student' );
mentor( 'mntFIXNINEDETAIL1', 171, 'fix9.details.mentor@example.org', 'Invented Details Mentor' );
$GLOBALS['current_user'] = 200;
WPCPM_Flash::keep( 'enrollment-details:enrFIXNINEDETAIL1', array( 'track' => 'FIX9-KEPT-TRACK', 'tutor' => 'FIX9-KEPT-TUTOR' ) );
WPCPM_Flash::keep( 'mentor-details:mntFIXNINEDETAIL1', array( 'country' => 'FIX9-KEPT-COUNTRY' ) );
WPCPM_Flash::set( 'fix9-unrelated', 'KEEP-FIX9-CHANNEL', 200 );
$GLOBALS['current_user'] = 199;
$f9_details = array( WPCPM_People_Privacy::erase( 'fix9.details@example.org' )['items_retained'], WPCPM_People_Privacy::erase( 'fix9.details.mentor@example.org' )['items_retained'] );
$f9_flash   = get_user_meta( 200, WPCPM_Flash::META, true );
ck(
	'F9 finding 4: the eraser sweeps the enrollment and mentor details typing from another account, other channels kept',
	array( $f9_details, strpos( (string) json_encode( $f9_flash ), 'FIX9-KEPT-' ), is_array( $f9_flash ) ? ( $f9_flash['fix9-unrelated'] ?? '' ) : '' ),
	array( array( false, false ), false, 'KEEP-FIX9-CHANNEL' )
);

// Finding 5: a fill holds its lock, and the saved comparison holds nothing of the person.
wpcpm_test_user( 172, 'fix9.nobody@example.org', 'Invented Nobody' );
$f9_nobody      = enroll( 'enrFIXNINENOBODY1', 172, 'fix9.nobody@example.org', 'Invented Nobody' );
$f9_fill_token  = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$f9_report_was  = get_option( 'wpcpm_people_parity' );
$f9_nobody_done = WPCPM_People_Privacy::erase( 'fix9.nobody@example.org' );
WPCPM_Lock::release( 'wpcpm_people_fill', $f9_fill_token );
ck(
	'F9 finding 5: a person the saved comparison does not hold is erased while a fill holds its lock, the comparison untouched',
	array( $f9_nobody_done['items_retained'], $f9_nobody_done['items_removed'], WPCPM_People_Privacy::is_erased( WPCPM_Enrollments::get( $f9_nobody ) ), get_option( 'wpcpm_people_parity' ) === $f9_report_was ),
	array( false, true, true, true )
);

// Fix 10: the second look at fix 9, new findings 1 to 5 (6 is the snapshots', in bin/test-grad-snapshots.php). One
// rule: a value is the person's only when it is proven theirs, and an export never carries a value the site holds
// as another person's.
$GLOBALS['current_user'] = 199;

/** Each problem row's `who`, by its note. */
function wpcpm_fix10_who( array $notes ) {
	$out = array();

	foreach ( get_option( 'wpcpm_people_parity' )['parts']['students']['problems'] as $row ) {
		if ( in_array( $row['note'], $notes, true ) ) {
			$out[ $row['note'] ] = $row['who'];
		}
	}

	return $out;
}

/** Which of some texts a person's export of the saved comparison holds. */
function wpcpm_fix10_export( $email, array $needles ) {
	return held( of_group( WPCPM_People_Privacy::export( $email )['data'], 'wpcpm-people-parity' ), $needles );
}

// New finding 1: Bea's own Students row, whose Airtable copy carries Alice's username and address.
wpcpm_test_user( 1001, 'fix10.alice@example.org', 'Invented Fix10 Alice' );
wpcpm_test_user( 1002, 'fix10.bea@example.org', 'Invented Fix10 Bea' );
enroll( 'enrFIXTENALICE001', 1001, 'fix10.alice@example.org', 'Invented Fix10 Alice', array( 'username' => 'fix10-alice', 'airtable' => array( 'students' => 'recFIXTENALICE001', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFIXTENBEA00001', 1002, 'fix10.bea@example.org', 'Invented Fix10 Bea', array( 'username' => 'fix10-bea', 'airtable' => array( 'students' => 'recFIXTENBEA00001', 'reports' => '', 'feedback' => '' ) ) );
wpcpm_fix9_part(
	array(
		'recFIXTENBEA00001' => array(
			array( 'username' => 'fix10-alice', 'email_key' => 'fix10.alice@example.org', 'name' => 'FIX10-BEA-OLD' ),
			array( 'username' => 'fix10-bea', 'email_key' => 'fix10.bea@example.org', 'name' => 'FIX10-BEA' ),
		),
	)
);
$f10_p1 = array( 'fix10-alice', 'fix10.alice@example.org', 'fix10-bea', 'fix10.bea@example.org', 'FIX10-BEA-OLD', 'FIX10-BEA' );
ck(
	'F10 new finding 1: Bea\'s own row gives Bea her values and not the username and address of Alice\'s it carries; Alice gets those two',
	array( wpcpm_fix10_export( 'fix10.bea@example.org', $f10_p1 ), wpcpm_fix10_export( 'fix10.alice@example.org', $f10_p1 ) ),
	array( array( 'fix10-bea', 'fix10.bea@example.org', 'FIX10-BEA-OLD', 'FIX10-BEA' ), array( 'fix10-alice', 'fix10.alice@example.org' ) )
);
$f10_bea_erased = WPCPM_People_Privacy::erase( 'fix10.bea@example.org' );
ck(
	'F10 new finding 1: Bea\'s erasure blanks her values on her own row and keeps Alice\'s username and address there',
	array( $f10_bea_erased['items_retained'], wpcpm_fix9_stored( $f10_p1 ) ),
	array( false, array( 'fix10-alice', 'fix10.alice@example.org' ) )
);

// New finding 4: Olga's old address in the who of rows about her own records alone.
wpcpm_test_user( 1003, 'fix10.olga.new@example.org', 'Invented Fix10 Olga' );
enroll( 'enrFIXTENOLGA0001', 1003, 'fix10.olga.new@example.org', 'Invented Fix10 Olga', array( 'airtable' => array( 'students' => 'recFIXTENOLGA0001', 'reports' => 'recFIXTENOLGARP01', 'feedback' => '' ) ) );
wpcpm_fix9_part(
	array(),
	array(),
	array(
		array( 'case' => 'pending_not_shown', 'blocks' => false, 'who' => 'fix10.olga.old@example.org', 'records' => array( 'recFIXTENOLGA0001', 'recFIXTENOLGARP01' ), 'note' => 'FIX10-OLGA-OWN' ),
		array( 'case' => 'answers_differ', 'blocks' => true, 'who' => 'fix10.olga.old@example.org', 'records' => array( 'recFIXTENOLGA0001' ), 'note' => 'FIX10-OLGA-BLOCKING' ),
		// Two addresses on her own row: which is hers is not proven, so neither is.
		array( 'case' => 'same_person', 'blocks' => false, 'who' => 'fix10.olga.old@example.org, fix10.someone@example.org', 'records' => array( 'recFIXTENOLGA0001' ), 'note' => 'FIX10-OLGA-TWO' ),
		// A row that names another person's row too: the address is not proven hers.
		array( 'case' => 'link_disagrees', 'blocks' => true, 'who' => 'fix10.olga.old@example.org', 'records' => array( 'recFIXTENOLGA0001', 'recFIXTENBEA00001' ), 'note' => 'FIX10-OLGA-LINK' ),
	)
);
$f10_olga_blocks = count( WPCPM_People_Parity::blocking() );
ck(
	'F10 new finding 4: Olga\'s export gives her old address from the rows about her own records alone, and not the other address',
	wpcpm_fix10_export( 'fix10.olga.new@example.org', array( 'fix10.olga.old@example.org', 'fix10.someone@example.org' ) ),
	array( 'fix10.olga.old@example.org' )
);
$f10_olga_erased = WPCPM_People_Privacy::erase( 'fix10.olga.new@example.org' );
ck(
	'F10 new finding 4: Olga\'s erasure blanks her old address on those rows and leaves the two rows it is not proven hers on, the guard kept',
	array( $f10_olga_erased['items_retained'], wpcpm_fix10_who( array( 'FIX10-OLGA-OWN', 'FIX10-OLGA-BLOCKING', 'FIX10-OLGA-TWO', 'FIX10-OLGA-LINK' ) ), count( WPCPM_People_Parity::blocking() ) ),
	array(
		false,
		array(
			'FIX10-OLGA-OWN'      => '',
			'FIX10-OLGA-BLOCKING' => '',
			'FIX10-OLGA-TWO'      => 'fix10.olga.old@example.org, fix10.someone@example.org',
			'FIX10-OLGA-LINK'     => 'fix10.olga.old@example.org',
		),
		$f10_olga_blocks,
	)
);

// New finding 5: Sam's enrollment stores his mentor Maria's address, which is her account's.
wpcpm_test_user( 1004, 'fix10.shared@example.org', 'Invented Fix10 Mentor Maria' );
wpcpm_test_user( 1005, 'fix10.sam@example.org', 'Invented Fix10 Student Sam' );
mentor( 'recFIXTENMARIA001', 1004, 'fix10.shared@example.org', 'FIX10-MARIA-NAME' );
enroll( 'enrFIXTENSAM00001', 1005, 'fix10.shared@example.org', 'Invented Fix10 Sam', array( 'username' => 'fix10-sam', 'state' => 'enrolled', 'mentor' => 'recFIXTENMARIA001', 'airtable' => array( 'students' => 'recFIXTENSAM00001', 'reports' => '', 'feedback' => '' ) ) );
wpcpm_fix9_part(
	array(
		'recFIXTENSAM00001' => array(
			array( 'name' => 'FIX10-SAM-OLD', 'email_key' => 'fix10.sam@example.org' ),
			array( 'name' => 'FIX10-SAM', 'email_key' => 'fix10.shared@example.org' ),
		),
	),
	array(),
	array(
		array( 'case' => 'answers_differ', 'blocks' => true, 'who' => 'fix10.shared@example.org', 'records' => array( 'recFIXTENMARIA001' ), 'note' => 'FIX10-MARIA-ROW' ),
	)
);
$f10_p3        = array( 'FIX10-SAM-OLD', 'FIX10-SAM', 'fix10.sam@example.org', 'fix10.shared@example.org' );
$f10_p3_blocks = count( WPCPM_People_Parity::blocking() );
ck(
	'F10 new finding 5: Sam\'s export gives his own values and not Maria\'s address his enrollment stores; Maria\'s gives her address',
	array( wpcpm_fix10_export( 'fix10.sam@example.org', $f10_p3 ), wpcpm_fix10_export( 'fix10.shared@example.org', $f10_p3 ) ),
	array( array( 'FIX10-SAM-OLD', 'FIX10-SAM', 'fix10.sam@example.org' ), array( 'fix10.shared@example.org' ) )
);
$f10_sam_erased = WPCPM_People_Privacy::erase( 'fix10.sam@example.org' );
ck(
	'F10 new finding 5: Sam\'s erasure leaves Maria\'s address in her blocking row\'s who and on his row, and blanks his own values',
	array( $f10_sam_erased['items_retained'], wpcpm_fix10_who( array( 'FIX10-MARIA-ROW' ) ), wpcpm_fix9_stored( $f10_p3 ), count( WPCPM_People_Parity::blocking() ) ),
	array( false, array( 'FIX10-MARIA-ROW' => 'fix10.shared@example.org' ), array( 'fix10.shared@example.org' ), $f10_p3_blocks )
);

// New finding 2, a keyed card: today's card names mentor X by key but carries mentor M's address.
wpcpm_test_user( 1006, 'fix10.p5.m@example.org', 'Invented Fix10 Mentor M' );
wpcpm_test_user( 1007, 'fix10.p5.x@example.org', 'Invented Fix10 Mentor X' );
wpcpm_test_user( 1008, 'fix10.p5.student@example.org', 'Invented Fix10 P5 Student' );
mentor( 'recFIXTENP5MNTRM1', 1006, 'fix10.p5.m2@example.org', 'FIX10-P5-M-NAME' );
mentor( 'recFIXTENP5MNTRX1', 1007, 'fix10.p5.x@example.org', 'FIX10-P5-X-NAME' );
enroll( 'enrFIXTENP5STUD01', 1008, 'fix10.p5.student@example.org', 'Invented Fix10 P5 Student', array( 'state' => 'enrolled', 'mentor' => 'recFIXTENP5MNTRM1', 'airtable' => array( 'students' => 'recFIXTENP5STUD01', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1008, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXTENP5MNTRX1', 'name' => 'FIX10-P5-X-NAME', 'email' => 'fix10.p5.m@example.org', 'username' => 'fix10-p5-x-user' ) );
wpcpm_fix9_part(
	array(),
	array(
		array( 'subject' => 'student:1008', 'field' => 'mentor.record_id', 'copies' => 'recFIXTENP5MNTRX1', 'record' => 'recFIXTENP5MNTRM1' ) + wpcpm_fix9_card_keys( 'recFIXTENP5MNTRX1', 'recFIXTENP5MNTRM1' ),
		array( 'subject' => 'student:1008', 'field' => 'mentor.name', 'copies' => 'FIX10-P5-X-NAME', 'record' => 'FIX10-P5-M-NAME' ) + wpcpm_fix9_card_keys( 'recFIXTENP5MNTRX1', 'recFIXTENP5MNTRM1' ),
		array( 'subject' => 'student:1008', 'field' => 'mentor.email', 'copies' => 'fix10.p5.m@example.org', 'record' => 'fix10.p5.m2@example.org' ) + wpcpm_fix9_card_keys( 'recFIXTENP5MNTRX1', 'recFIXTENP5MNTRM1' ),
		array( 'subject' => 'student:1008', 'field' => 'mentor.username', 'copies' => 'fix10-p5-x-user', 'record' => 'fix10-p5-m-user' ) + wpcpm_fix9_card_keys( 'recFIXTENP5MNTRX1', 'recFIXTENP5MNTRM1' ),
	)
);
$f10_p5 = array( 'FIX10-P5-X-NAME', 'fix10-p5-x-user', 'FIX10-P5-M-NAME', 'fix10.p5.m@example.org', 'fix10.p5.m2@example.org', 'fix10-p5-m-user' );
ck(
	'F10 new finding 2: on a keyed card each side is its key\'s mentor\'s; M gets her side and her address on X\'s, X gets his side less M\'s address',
	array( wpcpm_fix10_export( 'fix10.p5.m@example.org', $f10_p5 ), wpcpm_fix10_export( 'fix10.p5.x@example.org', $f10_p5 ) ),
	array( array( 'FIX10-P5-M-NAME', 'fix10.p5.m@example.org', 'fix10.p5.m2@example.org', 'fix10-p5-m-user' ), array( 'FIX10-P5-X-NAME', 'fix10-p5-x-user' ) )
);

// New finding 2, a card with no key answer: both sides name mentor K by key; one side carries mentor M's address.
wpcpm_test_user( 1009, 'fix10.p6.m@example.org', 'Invented Fix10 Mentor P6 M' );
wpcpm_test_user( 1010, 'fix10.p6.k@example.org', 'Invented Fix10 Mentor P6 K' );
wpcpm_test_user( 1011, 'fix10.p6.student@example.org', 'Invented Fix10 P6 Student' );
mentor( 'recFIXTENP6MNTRM1', 1009, 'fix10.p6.m@example.org', 'FIX10-P6-M-NAME' );
mentor( 'recFIXTENP6MNTRK1', 1010, 'fix10.p6.k@example.org', 'FIX10-P6-K-NEW' );
enroll( 'enrFIXTENP6STUD01', 1011, 'fix10.p6.student@example.org', 'Invented Fix10 P6 Student', array( 'state' => 'enrolled', 'mentor' => 'recFIXTENP6MNTRK1', 'airtable' => array( 'students' => 'recFIXTENP6STUD01', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1011, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXTENP6MNTRK1', 'name' => 'FIX10-P6-K-OLD', 'email' => 'fix10.p6.m@example.org' ) );
wpcpm_fix9_part(
	array(),
	array(
		array( 'subject' => 'student:1011', 'field' => 'mentor.name', 'copies' => 'FIX10-P6-K-OLD', 'record' => 'FIX10-P6-K-NEW' ) + wpcpm_fix9_card_keys( 'recFIXTENP6MNTRK1', 'recFIXTENP6MNTRK1' ),
		array( 'subject' => 'student:1011', 'field' => 'mentor.email', 'copies' => 'fix10.p6.m@example.org', 'record' => 'fix10.p6.k@example.org' ) + wpcpm_fix9_card_keys( 'recFIXTENP6MNTRK1', 'recFIXTENP6MNTRK1' ),
	)
);
$f10_p6 = array( 'FIX10-P6-K-OLD', 'FIX10-P6-K-NEW', 'fix10.p6.m@example.org', 'fix10.p6.k@example.org' );
ck(
	'F10 new finding 2: a card with no key answer is its own key\'s mentor\'s; M gets only her address, K gets the card less M\'s address',
	array( wpcpm_fix10_export( 'fix10.p6.m@example.org', $f10_p6 ), wpcpm_fix10_export( 'fix10.p6.k@example.org', $f10_p6 ) ),
	array( array( 'fix10.p6.m@example.org' ), array( 'FIX10-P6-K-OLD', 'FIX10-P6-K-NEW', 'fix10.p6.k@example.org' ) )
);
$f10_p6_erased = WPCPM_People_Privacy::erase( 'fix10.p6.m@example.org' );
ck(
	'F10 new finding 2: M\'s erasure blanks only her address on K\'s card',
	array( $f10_p6_erased['items_retained'], wpcpm_fix9_stored( $f10_p6 ) ),
	array( false, array( 'FIX10-P6-K-OLD', 'FIX10-P6-K-NEW', 'fix10.p6.k@example.org' ) )
);

// New finding 3, two enrollments of one Students row, of two mentors; the record's roster row is the second's.
wpcpm_test_user( 1012, 'fix10.p9.m1@example.org', 'Invented Fix10 P9 Mentor One' );
wpcpm_test_user( 1013, 'fix10.p9.m2@example.org', 'Invented Fix10 P9 Mentor Two' );
wpcpm_test_user( 1014, 'fix10.p9.w@example.org', 'Invented Fix10 P9 W' );
mentor( 'recFIXTENP9MNTR01', 1012, 'fix10.p9.m1@example.org', 'FIX10-P9-M1-NAME' );
mentor( 'recFIXTENP9MNTR02', 1013, 'fix10.p9.m2@example.org', 'FIX10-P9-M2-NAME' );
enroll( 'enrFIXTENWONE0001', 1014, 'fix10.p9.w@example.org', 'Invented Fix10 P9 W', array( 'state' => 'graduated', 'mentor' => 'recFIXTENP9MNTR01', 'airtable' => array( 'students' => 'recFIXTENW0000001', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFIXTENWTWO0001', 1014, 'fix10.p9.w@example.org', 'Invented Fix10 P9 W', array( 'state' => 'enrolled', 'track' => 'track-b', 'mentor' => 'recFIXTENP9MNTR02', 'airtable' => array( 'students' => 'recFIXTENW0000001', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1014, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXTENP9MNTR02', 'name' => 'FIX10-P9-M2-OLD' ) );
wpcpm_fix9_part( array( 'recFIXTENW0000001' => array( array( 'mentor_name' => 'FIX10-P9-M2-OLD' ), array( 'mentor_name' => 'FIX10-P9-M2-NAME' ), array( 'copies' => 'recFIXTENP9MNTR02', 'record' => 'recFIXTENP9MNTR02', 'enrollment' => 'enrFIXTENWTWO0001' ) ) ) );
$f10_p9 = array( 'FIX10-P9-M2-OLD', 'FIX10-P9-M2-NAME' );
ck(
	'F10 new finding 3: the record\'s side of a roster row is the mentor of the enrollment it was paired with; the first mentor gets none of the second\'s',
	array( wpcpm_fix10_export( 'fix10.p9.m1@example.org', $f10_p9 ), wpcpm_fix10_export( 'fix10.p9.m2@example.org', $f10_p9 ) ),
	array( array(), $f10_p9 )
);

// New finding 3, today's side: the record names M1 for three students; today's keys name M2 for two of them, one by
// the student's card and one by M2's list; the third has no account and is on no list, so no key ties today's side.
// From fix 11 those are the keys the fill read and stored with each answer.
wpcpm_test_user( 1015, 'fix10.p7.m1@example.org', 'Invented Fix10 P7 Mentor One' );
wpcpm_test_user( 1016, 'fix10.p7.m2@example.org', 'Invented Fix10 P7 Mentor Two' );
wpcpm_test_user( 1017, 'fix10.p8.u@example.org', 'Invented Fix10 P8 U' );
mentor( 'recFIXTENP7MNTR01', 1015, 'fix10.p7.m1@example.org', 'FIX10-P7-M1-NAME' );
mentor( 'recFIXTENP7MNTR02', 1016, 'fix10.p7.m2@example.org', 'FIX10-P7-M2-NAME' );
enroll( 'enrFIXTENTSTUD001', 0, 'fix10.p7.t@example.org', 'Invented Fix10 P7 T', array( 'state' => 'enrolled', 'mentor' => 'recFIXTENP7MNTR01', 'airtable' => array( 'students' => 'recFIXTENT0000001', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFIXTENUSTUD001', 1017, 'fix10.p8.u@example.org', 'Invented Fix10 P8 U', array( 'state' => 'enrolled', 'mentor' => 'recFIXTENP7MNTR01', 'airtable' => array( 'students' => 'recFIXTENU0000001', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFIXTENVSTUD001', 0, 'fix10.p8.v@example.org', 'Invented Fix10 P8 V', array( 'state' => 'enrolled', 'mentor' => 'recFIXTENP7MNTR01', 'airtable' => array( 'students' => 'recFIXTENV0000001', 'reports' => 'recFIXTENVRP00001', 'feedback' => '' ) ) );
update_user_meta( 1017, 'wpcpm_student_mentor', array( 'record_id' => 'recFIXTENP7MNTR02', 'name' => 'FIX10-P8-M2-ON-U' ) );
// The mentors sync's list on M2's account names V's Students Reports row.
update_user_meta( 1016, 'wpcpm_mentees', array( array( 'record_id' => 'recFIXTENVRP00001', 'name' => 'Invented Fix10 P8 V', 'is_past' => false ) ) );
wpcpm_fix9_part(
	array(
		'recFIXTENT0000001' => array( array( 'mentor_name' => 'FIX10-P7-M2-ON-T' ), array( 'mentor_name' => 'FIX10-P7-M1-NAME' ), array( 'copies' => '', 'record' => 'recFIXTENP7MNTR01', 'enrollment' => 'enrFIXTENTSTUD001' ) ),
		'recFIXTENU0000001' => array( array( 'mentor_name' => 'FIX10-P8-M2-ON-U' ), array( 'mentor_name' => 'FIX10-P7-M1-NAME' ), array( 'copies' => 'recFIXTENP7MNTR02', 'record' => 'recFIXTENP7MNTR01', 'enrollment' => 'enrFIXTENUSTUD001' ) ),
		'recFIXTENV0000001' => array( array( 'mentor_name' => 'FIX10-P8-M2-ON-V' ), array( 'mentor_name' => 'FIX10-P7-M1-NAME' ), array( 'copies' => 'recFIXTENP7MNTR02', 'record' => 'recFIXTENP7MNTR01', 'enrollment' => 'enrFIXTENVSTUD001' ) ),
	)
);
$f10_p7 = array( 'FIX10-P7-M2-ON-T', 'FIX10-P8-M2-ON-U', 'FIX10-P8-M2-ON-V', 'FIX10-P7-M1-NAME' );
ck(
	'F10 new finding 3: today\'s side of a roster row is the mentor today\'s keys name, by the card or the list; with no key it is nobody\'s',
	array( wpcpm_fix10_export( 'fix10.p7.m1@example.org', $f10_p7 ), wpcpm_fix10_export( 'fix10.p7.m2@example.org', $f10_p7 ) ),
	array( array( 'FIX10-P7-M1-NAME' ), array( 'FIX10-P8-M2-ON-U', 'FIX10-P8-M2-ON-V' ) )
);
$f10_p7_erased = WPCPM_People_Privacy::erase( 'fix10.p7.m2@example.org' );
ck(
	'F10 new finding 3: M2\'s erasure blanks her name where today\'s keys name her, and leaves the first mentor\'s and the unkeyed one',
	array( $f10_p7_erased['items_retained'], wpcpm_fix9_stored( $f10_p7 ) ),
	array( false, array( 'FIX10-P7-M2-ON-T', 'FIX10-P7-M1-NAME' ) )
);

// Fix 11: the third look at fix 10. A mentor's sides are the keys the fill stored with each answer, read as the fill
// read them; today's cards and lists, which move on after the fill, decide nothing.
$GLOBALS['current_user'] = 199;

/** What an export and an erasure do, with every warning an error. */
function wpcpm_fix11_strict( callable $run ) {
	set_error_handler(
		static function ( $number, $message ) {
			throw new ErrorException( $message, 0, $number );
		}
	);
	try {
		return $run();
	} catch ( \Throwable $fault ) {
		return get_class( $fault ) . ': ' . $fault->getMessage();
	} finally {
		restore_error_handler();
	}
}

// Third look finding 1, a card: both sides named K at the fill (so no `mentor.record_id` answer), then the card names X.
wpcpm_test_user( 1101, 'f11.k@example.org', 'Invented F11 Mentor K' );
wpcpm_test_user( 1102, 'f11.x@example.org', 'Invented F11 Mentor X' );
wpcpm_test_user( 1103, 'f11.q5.s@example.org', 'Invented F11 Q5 Student' );
mentor( 'recFELEVENKMNTR01', 1101, 'f11.k@example.org', 'F11-K-NEW' );
mentor( 'recFELEVENXMNTR01', 1102, 'f11.x@example.org', 'F11-X-NAME' );
enroll( 'enrFELEVENQ5STUD1', 1103, 'f11.q5.s@example.org', 'Invented F11 Q5 Student', array( 'state' => 'enrolled', 'mentor' => 'recFELEVENKMNTR01', 'airtable' => array( 'students' => 'recFELEVENQ5STUD1', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1103, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENKMNTR01', 'name' => 'F11-K-OLD', 'email' => 'f11.k.old@example.org' ) );
wpcpm_fix9_part(
	array(),
	array(
		array( 'subject' => 'student:1103', 'field' => 'mentor.name', 'copies' => 'F11-K-OLD', 'record' => 'F11-K-NEW' ) + wpcpm_fix9_card_keys( 'recFELEVENKMNTR01', 'recFELEVENKMNTR01' ),
		array( 'subject' => 'student:1103', 'field' => 'mentor.email', 'copies' => 'f11.k.old@example.org', 'record' => 'f11.k@example.org' ) + wpcpm_fix9_card_keys( 'recFELEVENKMNTR01', 'recFELEVENKMNTR01' ),
	)
);
update_user_meta( 1103, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENXMNTR01', 'name' => 'F11-X-NAME' ) );
$f11_q5 = array( 'F11-K-OLD', 'F11-K-NEW', 'f11.k.old@example.org', 'f11.k@example.org' );
ck(
	'F11 ruling 1: a card that named K on both sides at the fill stays K\'s after the card moves to X; X gets none of it',
	array( wpcpm_fix10_export( 'f11.k@example.org', $f11_q5 ), wpcpm_fix10_export( 'f11.x@example.org', $f11_q5 ) ),
	array( $f11_q5, array() )
);
$f11_x_erased = WPCPM_People_Privacy::erase( 'f11.x@example.org' );
ck(
	'F11 ruling 1: X\'s erasure keeps K\'s card values',
	array( $f11_x_erased['items_retained'], wpcpm_fix9_stored( $f11_q5 ) ),
	array( false, $f11_q5 )
);

// Third look finding 1, a roster row and a keyed card: a mid-term swap (M1 today, M2 in the record), then the card
// names M3.
wpcpm_test_user( 1104, 'f11.q4.m1@example.org', 'Invented F11 Q4 Mentor One' );
wpcpm_test_user( 1105, 'f11.q4.m2@example.org', 'Invented F11 Q4 Mentor Two' );
wpcpm_test_user( 1106, 'f11.q4.m3@example.org', 'Invented F11 Q4 Mentor Three' );
wpcpm_test_user( 1107, 'f11.q4.s@example.org', 'Invented F11 Q4 Student' );
mentor( 'recFELEVENQ4MNTR1', 1104, 'f11.q4.m1@example.org', 'F11-Q4-M1-NAME' );
mentor( 'recFELEVENQ4MNTR2', 1105, 'f11.q4.m2@example.org', 'F11-Q4-M2-NAME' );
mentor( 'recFELEVENQ4MNTR3', 1106, 'f11.q4.m3@example.org', 'F11-Q4-M3-NAME' );
enroll( 'enrFELEVENQ4STUD1', 1107, 'f11.q4.s@example.org', 'Invented F11 Q4 Student', array( 'state' => 'enrolled', 'mentor' => 'recFELEVENQ4MNTR2', 'airtable' => array( 'students' => 'recFELEVENQ4STUD1', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1107, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENQ4MNTR1', 'name' => 'F11-Q4-M1-ON-AIRTABLE', 'email' => 'f11.q4.m1.old@example.org' ) );
wpcpm_fix9_part(
	array( 'recFELEVENQ4STUD1' => array( array( 'mentor_name' => 'F11-Q4-M1-ON-AIRTABLE' ), array( 'mentor_name' => 'F11-Q4-M2-NAME' ), array( 'copies' => 'recFELEVENQ4MNTR1', 'record' => 'recFELEVENQ4MNTR2', 'enrollment' => 'enrFELEVENQ4STUD1' ) ) ),
	array(
		array( 'subject' => 'student:1107', 'field' => 'mentor.record_id', 'copies' => 'recFELEVENQ4MNTR1', 'record' => 'recFELEVENQ4MNTR2' ) + wpcpm_fix9_card_keys( 'recFELEVENQ4MNTR1', 'recFELEVENQ4MNTR2' ),
		array( 'subject' => 'student:1107', 'field' => 'mentor.name', 'copies' => 'F11-Q4-M1-ON-AIRTABLE', 'record' => 'F11-Q4-M2-NAME' ) + wpcpm_fix9_card_keys( 'recFELEVENQ4MNTR1', 'recFELEVENQ4MNTR2' ),
		array( 'subject' => 'student:1107', 'field' => 'mentor.email', 'copies' => 'f11.q4.m1.old@example.org', 'record' => 'f11.q4.m2@example.org' ) + wpcpm_fix9_card_keys( 'recFELEVENQ4MNTR1', 'recFELEVENQ4MNTR2' ),
	)
);
update_user_meta( 1107, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENQ4MNTR3', 'name' => 'F11-Q4-M3-NAME' ) );
$f11_q4 = array( 'F11-Q4-M1-ON-AIRTABLE', 'f11.q4.m1.old@example.org', 'F11-Q4-M2-NAME', 'f11.q4.m2@example.org', 'F11-Q4-M3-NAME' );
ck(
	'F11 ruling 1: after the card moves to M3, the roster row and the card stay as the fill keyed them: M1 today\'s side, M2 the record\'s, M3 nothing',
	array( wpcpm_fix10_export( 'f11.q4.m1@example.org', $f11_q4 ), wpcpm_fix10_export( 'f11.q4.m2@example.org', $f11_q4 ), wpcpm_fix10_export( 'f11.q4.m3@example.org', $f11_q4 ) ),
	array( array( 'F11-Q4-M1-ON-AIRTABLE', 'f11.q4.m1.old@example.org' ), array( 'F11-Q4-M2-NAME', 'f11.q4.m2@example.org' ), array() )
);

// Third look finding 1, a roster row of a student with no account: Airtable named M2 at the fill, and the list the
// site writes after the switch names M1, the record's mentor.
wpcpm_test_user( 1108, 'f11.l2.m1@example.org', 'Invented F11 L2 Mentor One' );
wpcpm_test_user( 1109, 'f11.l2.m2@example.org', 'Invented F11 L2 Mentor Two' );
mentor( 'recFELEVENL2MNTR1', 1108, 'f11.l2.m1@example.org', 'F11-L2-M1-NAME' );
mentor( 'recFELEVENL2MNTR2', 1109, 'f11.l2.m2@example.org', 'F11-L2-M2-NAME' );
enroll( 'enrFELEVENL2STUD1', 0, 'f11.l2.t@example.org', 'Invented F11 L2 T', array( 'state' => 'enrolled', 'mentor' => 'recFELEVENL2MNTR1', 'airtable' => array( 'students' => 'recFELEVENL2STUD1', 'reports' => '', 'feedback' => '' ) ) );
wpcpm_fix9_part( array( 'recFELEVENL2STUD1' => array( array( 'mentor_name' => 'F11-L2-M2-ON-AIRTABLE' ), array( 'mentor_name' => 'F11-L2-M1-NAME' ), array( 'copies' => 'recFELEVENL2MNTR2', 'record' => 'recFELEVENL2MNTR1', 'enrollment' => 'enrFELEVENL2STUD1' ) ) ) );
update_user_meta( 1108, 'wpcpm_mentees', array( array( 'record_id' => 'enrFELEVENL2STUD1', 'name' => 'Invented F11 L2 T', 'is_past' => false ) ) );
$f11_l2 = array( 'F11-L2-M2-ON-AIRTABLE', 'F11-L2-M1-NAME' );
ck(
	'F11 ruling 1: a roster row of a student with no account stays as the fill keyed it when M1\'s list names the student later',
	array( wpcpm_fix10_export( 'f11.l2.m1@example.org', $f11_l2 ), wpcpm_fix10_export( 'f11.l2.m2@example.org', $f11_l2 ) ),
	array( array( 'F11-L2-M1-NAME' ), array( 'F11-L2-M2-ON-AIRTABLE' ) )
);
$f11_l2_erased = WPCPM_People_Privacy::erase( 'f11.l2.m1@example.org' );
ck(
	'F11 ruling 1: M1\'s erasure blanks only the record\'s side',
	array( $f11_l2_erased['items_retained'], wpcpm_fix9_stored( $f11_l2 ) ),
	array( false, array( 'F11-L2-M2-ON-AIRTABLE' ) )
);

// Third look finding 2: a student with no account, graduated with M1 and now enrolled with M2 under one Students row;
// each mentor's list names their own Students Reports row. The fill keeps no key for today's side.
wpcpm_test_user( 1110, 'f11.q3.m1@example.org', 'Invented F11 Q3 Mentor One' );
wpcpm_test_user( 1111, 'f11.q3.m2@example.org', 'Invented F11 Q3 Mentor Two' );
mentor( 'recFELEVENQ3MNTR1', 1110, 'f11.q3.m1@example.org', 'F11-Q3-M1-NAME' );
mentor( 'recFELEVENQ3MNTR2', 1111, 'f11.q3.m2@example.org', 'F11-Q3-M2-NAME' );
enroll( 'enrFELEVENQ3TONE1', 0, 'f11.q3.t@example.org', 'Invented F11 Q3 T', array( 'state' => 'graduated', 'mentor' => 'recFELEVENQ3MNTR1', 'airtable' => array( 'students' => 'recFELEVENQ3STUD1', 'reports' => 'recFELEVENQ3REP01', 'feedback' => '' ) ) );
enroll( 'enrFELEVENQ3TTWO1', 0, 'f11.q3.t@example.org', 'Invented F11 Q3 T', array( 'state' => 'enrolled', 'track' => 'track-b', 'mentor' => 'recFELEVENQ3MNTR2', 'airtable' => array( 'students' => 'recFELEVENQ3STUD1', 'reports' => 'recFELEVENQ3REP02', 'feedback' => '' ) ) );
update_user_meta( 1110, 'wpcpm_mentees', array( array( 'record_id' => 'recFELEVENQ3REP01', 'is_past' => true ) ) );
update_user_meta( 1111, 'wpcpm_mentees', array( array( 'record_id' => 'recFELEVENQ3REP02', 'is_past' => false ) ) );
wpcpm_fix9_part( array( 'recFELEVENQ3STUD1' => array( array( 'mentor_name' => 'F11-Q3-M2-ON-AIRTABLE' ), array( 'mentor_name' => 'F11-Q3-M2-NAME' ), array( 'copies' => '', 'record' => 'recFELEVENQ3MNTR2', 'enrollment' => 'enrFELEVENQ3TTWO1' ) ) ) );
$f11_q3 = array( 'F11-Q3-M2-ON-AIRTABLE', 'F11-Q3-M2-NAME' );
ck(
	'F11 ruling 2: no mentors list ties today\'s side of a Students row whose enrollments name two mentors: M1 gets nothing, M2 the record\'s side',
	array( wpcpm_fix10_export( 'f11.q3.m1@example.org', $f11_q3 ), wpcpm_fix10_export( 'f11.q3.m2@example.org', $f11_q3 ) ),
	array( array(), array( 'F11-Q3-M2-NAME' ) )
);
$f11_q3_erased = WPCPM_People_Privacy::erase( 'f11.q3.m1@example.org' );
ck(
	'F11 ruling 2: M1\'s erasure keeps both sides',
	array( $f11_q3_erased['items_retained'], wpcpm_fix9_stored( $f11_q3 ) ),
	array( false, $f11_q3 )
);

// Third look finding 6: two mentors who share one name; the record's side of the row is the second's enrollment.
wpcpm_test_user( 1112, 'f11.q7.m1@example.org', 'Invented F11 Q7 Mentor One' );
wpcpm_test_user( 1113, 'f11.q7.m2@example.org', 'Invented F11 Q7 Mentor Two' );
wpcpm_test_user( 1114, 'f11.q7.w@example.org', 'Invented F11 Q7 W' );
mentor( 'recFELEVENQ7MNTR1', 1112, 'f11.q7.m1@example.org', 'F11-Q7-SAME-NAME' );
mentor( 'recFELEVENQ7MNTR2', 1113, 'f11.q7.m2@example.org', 'F11-Q7-SAME-NAME' );
enroll( 'enrFELEVENQ7WONE1', 1114, 'f11.q7.w@example.org', 'Invented F11 Q7 W', array( 'state' => 'graduated', 'mentor' => 'recFELEVENQ7MNTR1', 'airtable' => array( 'students' => 'recFELEVENQ7STUD1', 'reports' => '', 'feedback' => '' ) ) );
enroll( 'enrFELEVENQ7WTWO1', 1114, 'f11.q7.w@example.org', 'Invented F11 Q7 W', array( 'state' => 'enrolled', 'track' => 'track-b', 'mentor' => 'recFELEVENQ7MNTR2', 'airtable' => array( 'students' => 'recFELEVENQ7STUD1', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1114, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENQ7MNTR2', 'name' => 'F11-Q7-M2-OLD' ) );
wpcpm_fix9_part( array( 'recFELEVENQ7STUD1' => array( array( 'mentor_name' => 'F11-Q7-M2-OLD' ), array( 'mentor_name' => 'F11-Q7-SAME-NAME' ), array( 'copies' => 'recFELEVENQ7MNTR2', 'record' => 'recFELEVENQ7MNTR2', 'enrollment' => 'enrFELEVENQ7WTWO1' ) ) ) );
$f11_q7 = array( 'F11-Q7-M2-OLD', 'F11-Q7-SAME-NAME' );
ck(
	'F11 ruling 4: the record\'s side is the paired enrollment\'s mentor\'s, not every mentor of that name: M1 gets nothing, M2 both sides',
	array( wpcpm_fix10_export( 'f11.q7.m1@example.org', $f11_q7 ), wpcpm_fix10_export( 'f11.q7.m2@example.org', $f11_q7 ) ),
	array( array(), $f11_q7 )
);
$f11_q7_erased = WPCPM_People_Privacy::erase( 'f11.q7.m1@example.org' );
ck(
	'F11 ruling 4: M1\'s erasure keeps M2\'s values',
	array( $f11_q7_erased['items_retained'], wpcpm_fix9_stored( $f11_q7 ) ),
	array( false, $f11_q7 )
);

// A report saved by e24a7c4d: no answer carries keys. Its mentor values are missed, read without an error or a warning.
wpcpm_test_user( 1115, 'f11.old.m@example.org', 'Invented F11 Old Report Mentor' );
wpcpm_test_user( 1116, 'f11.old.s@example.org', 'Invented F11 Old Report Student' );
mentor( 'recFELEVENOLDMNT1', 1115, 'f11.old.m@example.org', 'F11-OLD-M-NAME' );
enroll( 'enrFELEVENOLDSTD1', 1116, 'f11.old.s@example.org', 'Invented F11 Old Report Student', array( 'state' => 'enrolled', 'mentor' => 'recFELEVENOLDMNT1', 'airtable' => array( 'students' => 'recFELEVENOLDSTD1', 'reports' => '', 'feedback' => '' ) ) );
update_user_meta( 1116, 'wpcpm_student_mentor', array( 'record_id' => 'recFELEVENOLDMNT1', 'name' => 'F11-OLD-M-AIRTABLE', 'email' => 'f11.old.m@example.org' ) );
WPCPM_People_Parity::save(
	array(
		'built' => time(),
		'parts' => array(
			'students' => array(
				'answers'  => array(
					array( 'subject' => 'student:1116', 'field' => 'mentor.name', 'copies' => 'F11-OLD-M-AIRTABLE', 'record' => 'F11-OLD-M-NAME', 'first_seen' => time() ),
					array( 'subject' => 'student:1116', 'field' => 'mentor.email', 'copies' => 'f11.old.m@example.org', 'record' => 'f11.old.m.new@example.org', 'first_seen' => time() ),
					array( 'subject' => 'institution:recSCH00000000001', 'field' => 'mentor_name:recFELEVENOLDSTD1', 'copies' => 'F11-OLD-ROSTER-AIRTABLE', 'record' => 'F11-OLD-M-NAME', 'first_seen' => time() ),
				),
				'rows'     => array(),
				'problems' => array(),
			),
		),
	)
);
$f11_old = array( 'F11-OLD-M-AIRTABLE', 'F11-OLD-M-NAME', 'f11.old.m@example.org', 'f11.old.m.new@example.org', 'F11-OLD-ROSTER-AIRTABLE' );
ck(
	'F11 an e24a7c4d report: the mentor\'s export holds her own address and none of the names, with no error or warning',
	wpcpm_fix11_strict(
		static function () use ( $f11_old ) {
			return wpcpm_fix10_export( 'f11.old.m@example.org', $f11_old );
		}
	),
	array( 'f11.old.m@example.org' )
);
ck(
	'F11 an e24a7c4d report: the mentor\'s erasure blanks her own address and keeps the names, with no error or warning',
	wpcpm_fix11_strict(
		static function () use ( $f11_old ) {
			return array( WPCPM_People_Privacy::erase( 'f11.old.m@example.org' )['items_retained'], wpcpm_fix9_stored( $f11_old ) );
		}
	),
	array( false, array( 'F11-OLD-M-AIRTABLE', 'F11-OLD-M-NAME', 'f11.old.m.new@example.org', 'F11-OLD-ROSTER-AIRTABLE' ) )
);

// Third look finding 5: a short profile matches many enrollments' usernames by LIKE; their meta is read in one go.
wpcpm_test_user( 1117, 'f11.short@example.org', 'Invented F11 Short Profile Mentor' );
mentor( 'recFELEVENSHORTM1', 1117, 'f11.short@example.org', 'F11-SHORT-NAME', array( 'profile' => 'https://profiles.wordpress.org/short-one/' ) );
$f11_hits = array();
for ( $f11_i = 1; $f11_i <= 3; $f11_i++ ) {
	$f11_hits[] = (int) enroll( 'enrFELEVENANNA00' . $f11_i, 0, 'f11.anna.' . $f11_i . '@example.org', 'Invented F11 Anna ' . $f11_i, array( 'username' => 'short-one-' . $f11_i, 'airtable' => array( 'students' => 'recFELEVENANNA00' . $f11_i, 'reports' => '', 'feedback' => '' ) ) );
}
wpcpm_fix9_part( array( 'recFELEVENANNA001' => array( array( 'name' => 'F11-ANNA-OLD' ), array( 'name' => 'F11-ANNA' ) ) ) );
$GLOBALS['primed']      = array();
$GLOBALS['unprimed']    = array();
$GLOBALS['watch_reads'] = true;
WPCPM_People_Privacy::export( 'f11.short@example.org' );
$GLOBALS['watch_reads'] = false;
ck(
	'F11 ruling 3: the enrollments a short profile\'s LIKE finds are read in one go, none by itself',
	array_values(
		array_filter(
			$f11_hits,
			static function ( $id ) {
				return isset( $GLOBALS['unprimed'][ 'wpcpm_enrollment:' . $id ] );
			}
		)
	),
	array()
);

// A screenshot in the private store is two files, the picture and its small copy, and both go; one another person's
// enrollment also names stays, whole.
$w = wpcpm_test_eraser_world();
foreach ( array( 'own.png', 'own-small.png', 'shared.png', 'shared-small.png' ) as $pic_file ) {
	$GLOBALS['private_files'][ '2026/' . $pic_file ] = 'BYTES';
}
$pic_entry = static function ( $name ) {
	return array( 'airtable' => '', 'path' => "2026/{$name}.png", 'sha256' => str_repeat( 'a', 64 ), 'size' => 5, 'type' => 'image/png', 'name' => 'screenshot.png', 'small' => array( 'path' => "2026/{$name}-small.png", 'sha256' => str_repeat( 'b', 64 ), 'size' => 5 ) );
};
$pic_enr = enroll( 'enrSITE00000PICT1', 0, 'picture.owner@example.org', 'Student P', array( 'files' => array( 'Screenshot of the site' => array( $pic_entry( 'own' ) ), 'Second screenshot' => array( $pic_entry( 'shared' ) ) ), 'state' => 'enrolled' ) );
$pic_oth = enroll( 'enrSITE00000PICT2', 0, 'picture.other@example.org', 'Student Q', array( 'files' => array( 'Screenshot of the site' => array( $pic_entry( 'shared' ) ) ), 'state' => 'enrolled' ) );
WPCPM_People_Privacy::erase( 'picture.owner@example.org' );
ck(
	'an erased student\'s private screenshot goes with its small copy; one another enrollment names keeps both its files, and that enrollment is as it was',
	array(
		isset( $GLOBALS['private_files']['2026/own.png'] ),
		isset( $GLOBALS['private_files']['2026/own-small.png'] ),
		isset( $GLOBALS['private_files']['2026/shared.png'] ),
		isset( $GLOBALS['private_files']['2026/shared-small.png'] ),
		WPCPM_Enrollments::get( $pic_enr )['email'],
		WPCPM_Enrollments::get( $pic_oth )['files'],
	),
	array( false, false, true, true, '', array( 'Screenshot of the site' => array( $pic_entry( 'shared' ) ) ) )
);

// The saved comparison deleted 30 days after the switch (owner, 16 Dec 2026): its option gone, the switch's record holding
// the deletion and the counts. The export and the erasure work as with no comparison, every warning an error. The
// deletion's class is loaded when it is there, so `save()` asks it, as on the site.
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php';
}
wpcpm_test_user( 1201, 'retention.student@example.org', 'Invented Retention Student' );
enroll( 'enrRETENTION00001', 1201, 'retention.student@example.org', 'Invented Retention Student', array( 'airtable' => array( 'students' => 'recRETENTION00001', 'reports' => '', 'feedback' => '' ) ) );
unset( $GLOBALS['opts']['wpcpm_people_parity'] );
$ret_steps = array();
foreach ( range( 1, 8 ) as $ret_n ) {
	$ret_steps[ $ret_n ] = array( 'at' => time() - 31 * DAY_IN_SECONDS + $ret_n * 60, 'by' => 199, 'facts' => array() );
}
$ret_steps['parity']                          = array( 'deleted' => time() - DAY_IN_SECONDS, 'built' => time() - 40 * DAY_IN_SECONDS, 'counts' => array( 'persons' => 3 ) );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = $ret_steps;
$ret_export                                   = wpcpm_fix11_strict( static function () { return WPCPM_People_Privacy::export( 'retention.student@example.org' ); } );
$ret_erase                                    = wpcpm_fix11_strict( static function () { return WPCPM_People_Privacy::erase( 'retention.student@example.org' ); } );
ck(
	'item 5: the comparison deleted after the switch, the export works with no warning: the person\'s record, and no part of a comparison',
	array( is_array( $ret_export ) ? of_group( $ret_export['data'], 'wpcpm-people-parity' ) : $ret_export, is_array( $ret_export ) && array() !== $ret_export['data'] ),
	array( array(), true )
);
ck(
	'item 5: and the erasure works with no warning, says nothing of a comparison, and puts none back; the switch\'s record as it was',
	array( is_array( $ret_erase ) ? array_values( preg_grep( '/comparison/i', (array) $ret_erase['messages'] ) ) : $ret_erase, is_array( $ret_erase ) ? $ret_erase['items_removed'] : null, array_key_exists( 'wpcpm_people_parity', $GLOBALS['opts'] ), $GLOBALS['opts']['wpcpm_people_switch_steps'] ?? null ),
	array( array(), true, false, $ret_steps )
);
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'] );

// Fix 4 of the look: the window between the deletion's two writes. The switch's record holds the deletion and the
// comparison is still stored (a deletion run killed between its counts and its delete, or a delete refused). The export
// lists nothing from it; the erasure deletes it whole under its locks and counts it erased, so it goes on to the
// person's other data. Invented people only.
/** A comparison naming the person in a good to know row, saved as a fill saves one, built at the time given. */
function wpcpm_fix4_comparison( $email, $key, $built ) {
	return WPCPM_People_Parity::save( array( 'built' => $built, 'parts' => array( 'students' => array( 'compared' => $built, 'started' => $built, 'problems' => array( array( 'case' => 'same_person', 'blocks' => false, 'who' => $email, 'records' => array( $key ), 'note' => 'Two accounts look like one person.' ) ), 'rows' => array(), 'answers' => array(), 'counts' => array(), 'flags' => array() ) ) ) );
}
/** The switch's record of a site that switched 31 days ago, its deletion recorded with the built time given. */
function wpcpm_fix4_record( $built ) {
	$steps = array();
	foreach ( range( 1, 8 ) as $n ) {
		$steps[ $n ] = array( 'at' => time() - 31 * DAY_IN_SECONDS + $n * 60, 'by' => 199, 'facts' => array() );
	}
	$steps['parity'] = array( 'deleted' => time() - 60, 'built' => $built, 'counts' => array( 'persons' => 1 ) );
	return $steps;
}
WPCPM_People::$on = true;
$f4_built         = time() - 40 * DAY_IN_SECONDS;
wpcpm_test_user( 1401, 'fix4.window@example.org', 'Invented Fix Four Window' );
$f4_id = enroll( 'enrFIXFOURWINDOW1', 1401, 'fix4.window@example.org', 'Invented Fix Four Window', array( 'airtable' => array( 'students' => 'recFIXFOURWINDOW1', 'reports' => '', 'feedback' => '' ) ) );
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'], $GLOBALS['opts']['wpcpm_people_parity'] );
$f4_saved                                     = wpcpm_fix4_comparison( 'fix4.window@example.org', 'enrFIXFOURWINDOW1', $f4_built );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = wpcpm_fix4_record( $f4_built );
$f4_busy_token                                = WPCPM_Lock::take( 'wpcpm_people_fill', 120 );
$f4_busy                                      = WPCPM_People_Privacy::erase( 'fix4.window@example.org' );
WPCPM_Lock::release( 'wpcpm_people_fill', $f4_busy_token );
ck(
	'fix 4: in the window, with the fill\'s lock held, the erasure deletes nothing: the comparison waits for both locks, and the person is kept for a retry',
	array( $f4_busy['items_retained'], in_array( 'The saved comparison is being changed. Run the erasure again.', (array) $f4_busy['messages'], true ), array_key_exists( 'wpcpm_people_parity', $GLOBALS['opts'] ), WPCPM_People_Privacy::is_erased( WPCPM_Enrollments::get( $f4_id ) ) ),
	array( true, true, true, false )
);
$f4_export                                    = wpcpm_fix11_strict( static function () { return WPCPM_People_Privacy::export( 'fix4.window@example.org' ); } );
$f4_erase                                     = wpcpm_fix11_strict( static function () { return WPCPM_People_Privacy::erase( 'fix4.window@example.org' ); } );
ck(
	'fix 4: in the window, the export lists what the comparison still stores for the person, with no warning: it is on the site until the erasure or the next daily run deletes it',
	array( $f4_saved, is_array( $f4_export ) ? count( of_group( $f4_export['data'], 'wpcpm-people-parity' ) ) > 0 : $f4_export ),
	array( true, true )
);
ck(
	'fix 4: and with both locks free the erasure deletes the comparison whole, counts it erased and goes on to the person\'s other data; no lock left held',
	array( is_array( $f4_erase ) ? array( $f4_erase['items_removed'], $f4_erase['items_retained'], array_values( preg_grep( '/comparison/i', (array) $f4_erase['messages'] ) ) ) : $f4_erase, array_key_exists( 'wpcpm_people_parity', $GLOBALS['opts'] ), WPCPM_People_Privacy::is_erased( WPCPM_Enrollments::get( $f4_id ) ), WPCPM_Lock::until( 'wpcpm_people_switch' ), WPCPM_Lock::until( 'wpcpm_people_fill' ), $GLOBALS['opts']['wpcpm_people_switch_steps'] === wpcpm_fix4_record( $f4_built ) ),
	array( array( true, false, array() ), false, true, 0, 0, true )
);

// The delete refused in the window: the erasure keeps the person and says so, and the comparison is still there.
wpcpm_test_user( 1402, 'fix4.refused@example.org', 'Invented Fix Four Refused' );
$f4_refused_id = enroll( 'enrFIXFOURREFUSE1', 1402, 'fix4.refused@example.org', 'Invented Fix Four Refused', array( 'airtable' => array( 'students' => 'recFIXFOURREFUSE1', 'reports' => '', 'feedback' => '' ) ) );
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'], $GLOBALS['opts']['wpcpm_people_parity'] );
wpcpm_fix4_comparison( 'fix4.refused@example.org', 'enrFIXFOURREFUSE1', $f4_built );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = wpcpm_fix4_record( $f4_built );
$GLOBALS['refuse_calls']                      = array( 'delete_option wpcpm_people_parity' );
$f4_refused                                   = WPCPM_People_Privacy::erase( 'fix4.refused@example.org' );
$GLOBALS['refuse_calls']                      = array();
ck(
	'fix 4: the comparison\'s delete refused: the person is kept for a retry, the erasure says so, the comparison is still there, and both locks are let go',
	array( $f4_refused['items_retained'], in_array( 'The saved comparison could not be erased. Run the erasure again.', (array) $f4_refused['messages'], true ), array_key_exists( 'wpcpm_people_parity', $GLOBALS['opts'] ), WPCPM_People_Privacy::is_erased( WPCPM_Enrollments::get( $f4_refused_id ) ), WPCPM_Lock::until( 'wpcpm_people_switch' ), WPCPM_Lock::until( 'wpcpm_people_fill' ) ),
	array( true, true, true, false, 0, 0 )
);

// A comparison saved again after the deletion, with the setting off (fix 3): it is not the one whose deletion is
// recorded, so the export lists it and the erasure blanks the person in it as before.
WPCPM_People::$on = false;
wpcpm_test_user( 1403, 'fix4.again@example.org', 'Invented Fix Four Again' );
enroll( 'enrFIXFOURAGAIN01', 1403, 'fix4.again@example.org', 'Invented Fix Four Again', array( 'airtable' => array( 'students' => 'recFIXFOURAGAIN01', 'reports' => '', 'feedback' => '' ) ) );
unset( $GLOBALS['opts']['wpcpm_people_parity'] );
$GLOBALS['opts']['wpcpm_people_switch_steps'] = wpcpm_fix4_record( $f4_built );
$f4_again_saved                               = wpcpm_fix4_comparison( 'fix4.again@example.org', 'enrFIXFOURAGAIN01', time() - DAY_IN_SECONDS );
$f4_again_export                              = WPCPM_People_Privacy::export( 'fix4.again@example.org' );
$f4_again_erase                               = WPCPM_People_Privacy::erase( 'fix4.again@example.org' );
ck(
	'fix 4: a comparison saved again with the setting off after the deletion: the export lists the person in it, the erasure blanks them in it and keeps the rest',
	array( $f4_again_saved, array() !== of_group( $f4_again_export['data'], 'wpcpm-people-parity' ), $f4_again_erase['items_retained'], false !== strpos( (string) json_encode( $GLOBALS['opts']['wpcpm_people_parity'] ?? null ), 'fix4.again@example.org' ), array_key_exists( 'wpcpm_people_parity', $GLOBALS['opts'] ) ),
	array( true, true, false, false, true )
);
unset( $GLOBALS['opts']['wpcpm_people_switch_steps'], $GLOBALS['opts']['wpcpm_people_parity'] );
WPCPM_People::$on = true;
printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
