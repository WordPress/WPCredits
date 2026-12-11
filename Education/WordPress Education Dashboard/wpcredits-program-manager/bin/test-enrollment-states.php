<?php
/**
 * An enrollment's states: the nine keys, their one words and tones, the Students table's Status
 * read into a state, and the one table of who may move an enrollment where (design 3.3).
 *
 * The table's part of the class is pure: it calls `__()` alone, and the suite loads the real
 * `WPCPM_Program` only to hold the shared words to the ones the school pages already print.
 *
 * `move()` (task A6) runs on the real enrollment store, the real person's lock and the real audit
 * log, over stand-ins of the posts, their meta, the query (which drops a status not registered,
 * item 32, and gives scalars back as strings, item 18) and the options table. One door more on the
 * options stand-in lets a check change the stored state between the caller's read and the lock.
 *
 * Run from the plugin root:  php bin/test-enrollment-states.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['calls'] = array();

function __( $s, $d = null ) {
	$GLOBALS['calls'][] = array( '__', $d );
	return $s;
}
function apply_filters( $t, $v ) { return $v; }

/*
 * The world move() works in (task A6): the enrollment store, the person's lock and the audit log, each the real
 * class, on stand-ins of the posts, their meta, the query and the options table. The pure part above calls none of
 * them. Every writer is recorded in `$GLOBALS['wp']`, apart from `$GLOBALS['calls']`, which counts the pure part's
 * calls to __() only.
 */
$GLOBALS['wp']            = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['post_statuses'] = array();
$GLOBALS['actions']       = array();
$GLOBALS['fired']         = array();
$GLOBALS['opts']          = array();
$GLOBALS['events']        = array();
$GLOBALS['fail_meta']     = '';
$GLOBALS['fail_type']     = '';
$GLOBALS['fail_meta_then'] = ''; // A meta key refused from the moment the log refuses a row: a put-back that fails.

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data( $code = '' ) {
		return $this->data;
	}
}

class WP_Post {
	public $ID           = 0;
	public $post_type    = 'post';
	public $post_status  = 'draft';
	public $post_title   = '';
	public $post_author  = '0';
	public $post_content = '';
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wpcpm_test_wp( $name, $args = array() ) {
	$GLOBALS['wp'][] = array( $name, $args );
}

/** How many of a writer's calls were made since `$GLOBALS['wp']` was last cleared. */
function wpcpm_test_wp_count( $name ) {
	return count( array_filter( $GLOBALS['wp'], static function ( $call ) use ( $name ) { return $call[0] === $name; } ) );
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {}

function do_action( $hook, ...$args ) {
	wpcpm_test_wp( 'do_action', array( $hook ) );
	$GLOBALS['actions'][] = array_merge( array( $hook ), $args );
	$GLOBALS['fired'][]   = $hook; // Every action of the run, never cleared.
	$GLOBALS['events'][]  = 'action ' . $hook;
}

function register_post_type( $type, $args = array() ) {}

function register_post_status( $status, $args = array() ) {
	$GLOBALS['post_statuses'][ $status ] = $args;
}

function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}

function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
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

function wp_date( $format, $timestamp = null ) {
	return '2026-11-27 10:00';
}

function get_post_time( $format, $gmt = false, $post = null, $translate = false ) {
	return 1764000000 + (int) ( is_object( $post ) ? $post->ID : $post );
}

function update_meta_cache( $type, $ids ) {}

function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}

function wp_insert_post( $postarr, $wp_error = false ) {
	wpcpm_test_wp( 'wp_insert_post', array( $postarr['post_type'] ?? '' ) );

	if ( 'wpcpm_audit_entry' === ( $postarr['post_type'] ?? '' ) ) {
		$GLOBALS['events'][] = 'history row';
	}

	if ( '' !== $GLOBALS['fail_type'] && $GLOBALS['fail_type'] === ( $postarr['post_type'] ?? '' ) ) {
		if ( '' !== $GLOBALS['fail_meta_then'] ) {
			$GLOBALS['fail_meta'] = $GLOBALS['fail_meta_then'];
		}

		return $wp_error ? new WP_Error( 'db_insert_error', 'refused' ) : 0;
	}

	$postarr                  = wp_unslash( $postarr );
	$GLOBALS['posts_next_id'] = isset( $GLOBALS['posts_next_id'] ) ? $GLOBALS['posts_next_id'] : 100;
	$id                       = $GLOBALS['posts_next_id']++;
	$post                     = new WP_Post();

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

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_wp( 'wp_update_post', array( $postarr['ID'] ?? 0 ) );
	return (int) ( $postarr['ID'] ?? 0 );
}

function get_post( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function get_post_status( $id ) {
	$post = get_post( $id );
	return $post ? $post->post_status : false;
}

// A scalar comes back from post meta as a string, as core gives it (section 11, item 18).
function wpcpm_test_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}

	return is_bool( $value ) ? ( $value ? '1' : '' ) : ( null === $value ? '' : (string) $value );
}

function get_post_meta( $id, $key = '', $single = false ) {
	$rows = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();
	return $single ? ( empty( $rows ) ? '' : $rows[0] ) : $rows;
}

// As core's: false for a write the database refuses (`$GLOBALS['fail_meta']` names the key), and for a value held.
function update_post_meta( $id, $key, $value ) {
	wpcpm_test_wp( 'update_post_meta', array( (int) $id, $key ) );

	if ( $GLOBALS['fail_meta'] === $key ) {
		return false;
	}

	$value = wpcpm_test_as_meta( wp_unslash( $value ) );
	$rows  = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( 1 === count( $rows ) && serialize( $rows[0] ) === serialize( $value ) ) {
		return false;
	}

	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	wpcpm_test_wp( 'add_post_meta', array( (int) $id, $key ) );
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = wpcpm_test_as_meta( wp_unslash( $value ) );
	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	wpcpm_test_wp( 'delete_post_meta', array( (int) $id, $key ) );

	if ( $GLOBALS['fail_meta'] === $key ) {
		return false;
	}

	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	return $had;
}

/**
 * The query, stood in: by type, by the statuses named (a status not registered when it runs is dropped, as WP_Query
 * drops it, item 32), by title, author, author__in, one meta pair or a meta_query of key and value clauses, compared
 * without regard to letter case as the database compares; by post ID, or newest first when the date is asked for
 * descending.
 */
function get_posts( $args = array() ) {
	$known = array_merge( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ), array_keys( $GLOBALS['post_statuses'] ) );
	$out   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		if ( ! in_array( $post->post_status, array_intersect( (array) ( $args['post_status'] ?? 'publish' ), $known ), true ) ) {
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

		$pairs = isset( $args['meta_key'] ) ? array( array( 'key' => $args['meta_key'], 'value' => $args['meta_value'] ?? '' ) ) : array();

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( is_array( $clause ) && isset( $clause['key'] ) ) {
				$pairs[] = $clause;
			}
		}

		$holds = true;

		foreach ( $pairs as $pair ) {
			$found = false;

			foreach ( get_post_meta( $post->ID, $pair['key'], false ) as $have ) {
				if ( is_scalar( $have ) && '' !== (string) $have && 0 === strcasecmp( (string) $have, (string) ( $pair['value'] ?? '' ) ) ) {
					$found = true;
				}
			}

			$holds = $holds && $found;
		}

		if ( $holds ) {
			$out[] = $post;
		}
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

	return 'ids' === ( $args['fields'] ?? '' ) ? array_map( static function ( $post ) { return $post->ID; }, $out ) : $out;
}

require_once __DIR__ . '/../includes/class-wpcpm-program.php';

$fails = 0;
$total = 0;

function ck( $label, $got, $want ) {
	global $fails, $total;

	++$total;

	if ( $got === $want ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $got, true ), var_export( $want, true ) );
}

$file = __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
ck( 'the class file exists', is_file( $file ), true );

if ( ! is_file( $file ) ) {
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $file;

$s = 'WPCPM_Enrollment_States';

// The nine states, in design 3.3's order, with its words, tones, current flags and Airtable words.
$want = array(
	'registered'         => array( 'words' => 'Waiting for a decision', 'tone' => 'amber', 'current' => true, 'airtable' => '' ),
	'enrolled'           => array( 'words' => 'Enrolled', 'tone' => 'green', 'current' => true, 'airtable' => '' ),
	'paused'             => array( 'words' => 'Paused', 'tone' => '', 'current' => true, 'airtable' => 'Paused' ),
	'pending'            => array( 'words' => 'Pending graduation', 'tone' => 'amber', 'current' => true, 'airtable' => 'Pending graduation' ),
	'graduated'          => array( 'words' => 'Graduated', 'tone' => '', 'current' => false, 'airtable' => 'Graduate' ),
	'dropped_out'        => array( 'words' => 'Dropped out', 'tone' => '', 'current' => false, 'airtable' => 'Dropped out' ),
	'not_moving_forward' => array( 'words' => 'Not continuing', 'tone' => '', 'current' => false, 'airtable' => 'Not moving forward' ),
	'failed'             => array( 'words' => 'Did not complete', 'tone' => '', 'current' => false, 'airtable' => 'Fail' ),
	'spam'               => array( 'words' => 'Spam', 'tone' => 'red', 'current' => false, 'airtable' => 'SPAM' ),
);

ck( 'states() is the nine states in design 3.3\'s order, each with its words, tone, current flag and Airtable words', $s::states(), $want );
ck( 'the constants name the nine keys',
	array( $s::REGISTERED, $s::ENROLLED, $s::PAUSED, $s::PENDING, $s::GRADUATED, $s::DROPPED_OUT, $s::NOT_MOVING_FORWARD, $s::FAILED, $s::SPAM ),
	array_keys( $want ) );
ck( 'Duplicated reads as archived, which is no state', array( $s::ARCHIVED, isset( $s::states()[ $s::ARCHIVED ] ) ), array( 'archived', false ) );

$words = array();
$tones = array();
$curr  = array();
foreach ( array_keys( $want ) as $key ) {
	$words[ $key ] = $s::words( $key );
	$tones[ $key ] = $s::tone( $key );
	$curr[ $key ]  = $s::is_current( $key );
}
ck( 'words() gives each state its one words', $words, array_combine( array_keys( $want ), array_column( $want, 'words' ) ) );
ck( 'tone() gives each state its tone, neutral as \'\'', $tones, array_combine( array_keys( $want ), array_column( $want, 'tone' ) ) );
ck( 'is_current() says which four are current', $curr, array_combine( array_keys( $want ), array_column( $want, 'current' ) ) );
ck( 'an unknown state has no words, no tone and is not current', array( $s::words( 'nowhere' ), $s::tone( 'nowhere' ), $s::is_current( 'nowhere' ), $s::words( 'archived' ), $s::words( array() ) ), array( '', '', false, '', '' ) );

ck( 'current_states() is registered, enrolled, paused, pending', $s::current_states(), array( 'registered', 'enrolled', 'paused', 'pending' ) );
ck( 'closed_states() is graduated, dropped_out, not_moving_forward, failed, spam', $s::closed_states(), array( 'graduated', 'dropped_out', 'not_moving_forward', 'failed', 'spam' ) );
ck( 'the two lists partition the nine states', array( array_merge( $s::current_states(), $s::closed_states() ), array_intersect( $s::current_states(), $s::closed_states() ) ), array( array_keys( $want ), array() ) );

// The words a person reads are translatable with the plugin's text domain.
$domains = array_unique( array_column( $GLOBALS['calls'], 1 ) );
ck( 'every word is translated with the plugin\'s text domain', array_values( $domains ), array( 'wpcredits-program-manager' ) );

// The words the school pages already print for three statuses are the states' words.
ck( 'graduated reads as WPCPM_Program::status_words( "Graduate" )', $s::words( 'graduated' ), WPCPM_Program::status_words( 'Graduate' ) );
ck( 'not_moving_forward reads as WPCPM_Program::status_words( "Not moving forward" )', $s::words( 'not_moving_forward' ), WPCPM_Program::status_words( 'Not moving forward' ) );
ck( 'failed reads as WPCPM_Program::status_words( "Fail" )', $s::words( 'failed' ), WPCPM_Program::status_words( 'Fail' ) );

// from_airtable(): the track statuses are the caller's (the keys of WPCPM_Tracks::live()); this
// list is a stand-in. "Institution track" is the fixtures' neutral label for one school's track.
$tracks = array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Foundations Track', 'Intro to Contribution', 'Translator Track', 'Institution track', 'Social Impact' );

$got = array();
foreach ( $tracks as $track ) {
	$got[ $track ] = $s::from_airtable( $track, $tracks );
}
ck( 'each track status is enrolled', $got, array_fill_keys( $tracks, 'enrolled' ) );
ck( 'a track status the caller does not pass is not a state', $s::from_airtable( 'Social Impact', array( 'In Sensei' ) ), '' );
ck( 'the empty status and Interested are registered', array( $s::from_airtable( '', $tracks ), $s::from_airtable( 'Interested', $tracks ), $s::from_airtable( null, $tracks ) ), array( 'registered', 'registered', 'registered' ) );
ck( 'In Sensei Self-onboarding is enrolled', $s::from_airtable( 'In Sensei Self-onboarding', $tracks ), 'enrolled' );
ck( 'and so is it with no track passed', $s::from_airtable( 'In Sensei Self-onboarding', array() ), 'enrolled' );

$fixed = array(
	'Paused'             => 'paused',
	'Pending graduation' => 'pending',
	'Graduate'           => 'graduated',
	'Dropped out'        => 'dropped_out',
	'Not moving forward' => 'not_moving_forward',
	'Fail'               => 'failed',
	'SPAM'               => 'spam',
);
$got = array();
foreach ( array_keys( $fixed ) as $status ) {
	$got[ $status ] = $s::from_airtable( $status, $tracks );
}
ck( 'the seven fixed statuses map to their states', $got, $fixed );
ck( 'Duplicated is archived', $s::from_airtable( 'Duplicated', $tracks ), 'archived' );
ck( 'a cohort\'s name and any other word hold no state', array( $s::from_airtable( 'Institution 84', $tracks ), $s::from_airtable( 'Somewhere', $tracks ) ), array( '', '' ) );
ck( 'a status is read trimmed', array( $s::from_airtable( ' Paused ', $tracks ), $s::from_airtable( ' Developer Track ', $tracks ) ), array( 'paused', 'enrolled' ) );
ck( 'and case-sensitive, as the base sends it', array( $s::from_airtable( 'paused', $tracks ), $s::from_airtable( 'spam', $tracks ), $s::from_airtable( 'developer track', $tracks ) ), array( '', '', '' ) );
ck( 'a value that is not text holds no state', $s::from_airtable( array( 'Paused' ), $tracks ), '' );

// The refreshed fixture's every Status choice is a state, archived, or the one cohort name.
$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/students-table-fields.json' ), true );
$choices = isset( $fixture['choices']['Status'] ) ? $fixture['choices']['Status'] : array();
$left    = array();
foreach ( $choices as $choice ) {
	if ( '' === $s::from_airtable( $choice, $tracks ) ) {
		$left[] = $choice;
	}
}
ck( 'the fixture offers 20 Status choices', count( $choices ), 20 );
ck( 'every one but the cohort\'s name holds a state or is archived', $left, array( 'Institution 84' ) );

// airtable_words().
ck( 'enrolled is the track\'s own status', $s::airtable_words( 'enrolled', 'Developer Track' ), 'Developer Track' );
ck( 'enrolled with no track status is \'\'', $s::airtable_words( 'enrolled' ), '' );
$got = array();
foreach ( $s::closed_states() as $state ) {
	$got[ $state ] = $s::airtable_words( $state, 'Developer Track' );
}
ck( 'each closed state is its fixed words, whatever the track', $got, array( 'graduated' => 'Graduate', 'dropped_out' => 'Dropped out', 'not_moving_forward' => 'Not moving forward', 'failed' => 'Fail', 'spam' => 'SPAM' ) );
ck( 'paused and pending are theirs', array( $s::airtable_words( 'paused', 'Developer Track' ), $s::airtable_words( 'pending', 'Developer Track' ) ), array( 'Paused', 'Pending graduation' ) );
ck( 'registered is \'\'', $s::airtable_words( 'registered', 'Developer Track' ), '' );
ck( 'an unknown state is \'\'', $s::airtable_words( 'nowhere', 'Developer Track' ), '' );
ck( 'each state\'s Airtable words read back as the state', array( $s::from_airtable( $s::airtable_words( 'enrolled', 'Developer Track' ), $tracks ), $s::from_airtable( $s::airtable_words( 'failed' ), $tracks ), $s::from_airtable( $s::airtable_words( 'registered' ), $tracks ) ), array( 'enrolled', 'failed', 'registered' ) );

// allowed(): design 3.3's table.
$table = array(
	'registered' => array( 'enrolled', 'not_moving_forward', 'spam' ),
	'enrolled'   => array( 'paused', 'pending', 'graduated', 'dropped_out', 'not_moving_forward', 'failed' ),
	'paused'     => array( 'enrolled', 'dropped_out', 'not_moving_forward' ),
	'pending'    => array( 'graduated', 'enrolled' ),
);
$all     = array_keys( $want );
$grounds = array( 'manager', 'system', 'student', 'member', 'tutor', 'nobody', '' );

$wrong = array();
foreach ( $table as $from => $tos ) {
	foreach ( $tos as $to ) {
		foreach ( array( 'manager', 'system' ) as $ground ) {
			if ( true !== $s::allowed( $from, $to, $ground ) ) {
				$wrong[] = "$from > $to on $ground";
			}
		}
	}
}
ck( 'every move of the table is allowed on manager and system', $wrong, array() );

$wrong = array();
foreach ( array( 'tutor', 'nobody', '' ) as $ground ) {
	foreach ( $all as $from ) {
		foreach ( $all as $to ) {
			if ( false !== $s::allowed( $from, $to, $ground ) ) {
				$wrong[] = "$from > $to on '$ground'";
			}
		}
		if ( array() !== $s::moves_from( $from, $ground ) ) {
			$wrong[] = "moves_from( $from ) on '$ground'";
		}
	}
}
ck( 'on tutor, an unknown ground and the empty ground every pair is refused, the table\'s own moves included, and moves_from() is empty', $wrong, array() );

$public = array();
foreach ( ( new ReflectionClass( $s ) )->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$public[] = $constant->getName();
	}
}
ck( 'the class\'s public constants are 4.3\'s ten and no more', $public, array( 'REGISTERED', 'ENROLLED', 'PAUSED', 'PENDING', 'GRADUATED', 'DROPPED_OUT', 'NOT_MOVING_FORWARD', 'FAILED', 'SPAM', 'ARCHIVED' ) );

$wrong = array();
foreach ( $s::current_states() as $from ) {
	foreach ( $all as $to ) {
		if ( in_array( $to, $table[ $from ], true ) ) {
			continue;
		}
		foreach ( $grounds as $ground ) {
			if ( false !== $s::allowed( $from, $to, $ground ) ) {
				$wrong[] = "$from > $to on $ground";
			}
		}
	}
}
ck( 'every pair from a current state not in the table is refused on every ground', $wrong, array() );

$wrong = array();
foreach ( $s::closed_states() as $from ) {
	foreach ( $s::current_states() as $to ) {
		foreach ( $grounds as $ground ) {
			$expect = in_array( $ground, array( 'manager', 'system' ), true );
			if ( $expect !== $s::allowed( $from, $to, $ground ) ) {
				$wrong[] = "$from > $to on $ground";
			}
		}
	}
	foreach ( $s::closed_states() as $to ) {
		foreach ( $grounds as $ground ) {
			if ( false !== $s::allowed( $from, $to, $ground ) ) {
				$wrong[] = "$from > $to on $ground";
			}
		}
	}
}
ck( 'from each closed state every current state is allowed on manager and system only (Reopen), and no closed state on any ground', $wrong, array() );

$on = array();
foreach ( array( 'student', 'member', 'tutor' ) as $ground ) {
	$on[ $ground ] = array();
	foreach ( $all as $from ) {
		foreach ( $all as $to ) {
			if ( $s::allowed( $from, $to, $ground ) ) {
				$on[ $ground ][] = "$from > $to";
			}
		}
	}
}
ck( 'student makes only enrolled to pending', $on['student'], array( 'enrolled > pending' ) );
ck( 'member makes only enrolled to graduated and enrolled to dropped_out', $on['member'], array( 'enrolled > graduated', 'enrolled > dropped_out' ) );
ck( 'the tutor ground makes no move', $on['tutor'], array() );
ck( 'an unknown state moves nowhere and is reached from nowhere', array( $s::allowed( 'nowhere', 'enrolled', 'manager' ), $s::allowed( 'enrolled', 'nowhere', 'manager' ), $s::allowed( 'enrolled', 'archived', 'manager' ), $s::allowed( 'archived', 'enrolled', 'manager' ) ), array( false, false, false, false ) );

// moves_from().
ck( 'moves_from( registered, manager ) is enrolled, not_moving_forward, spam', $s::moves_from( 'registered', 'manager' ), array( 'enrolled', 'not_moving_forward', 'spam' ) );
ck( 'moves_from( enrolled, manager ) is the table\'s row in its order', $s::moves_from( 'enrolled', 'manager' ), $table['enrolled'] );
ck( 'moves_from( paused, system ) is the table\'s row', $s::moves_from( 'paused', 'system' ), $table['paused'] );
ck( 'moves_from( pending, manager ) is graduated, enrolled', $s::moves_from( 'pending', 'manager' ), array( 'graduated', 'enrolled' ) );
ck( 'moves_from( graduated, manager ) is the four current states', $s::moves_from( 'graduated', 'manager' ), $s::current_states() );
ck( 'moves_from( spam, system ) is the four current states', $s::moves_from( 'spam', 'system' ), $s::current_states() );
ck( 'moves_from( graduated, member ) is empty', $s::moves_from( 'graduated', 'member' ), array() );
ck( 'moves_from( enrolled, student ) is pending', $s::moves_from( 'enrolled', 'student' ), array( 'pending' ) );
ck( 'moves_from( enrolled, member ) is graduated, dropped_out', $s::moves_from( 'enrolled', 'member' ), array( 'graduated', 'dropped_out' ) );
ck( 'moves_from( registered, member ) and from an unknown state are empty', array( $s::moves_from( 'registered', 'member' ), $s::moves_from( 'nowhere', 'manager' ), $s::moves_from( 'enrolled', 'nobody' ) ), array( array(), array(), array() ) );

$agree = array();
foreach ( $all as $from ) {
	foreach ( $grounds as $ground ) {
		$listed = array();
		foreach ( $all as $to ) {
			if ( $s::allowed( $from, $to, $ground ) ) {
				$listed[] = $to;
			}
		}
		sort( $listed );
		$moves = $s::moves_from( $from, $ground );
		sort( $moves );
		if ( $listed !== $moves ) {
			$agree[] = "$from on $ground";
		}
	}
}
ck( 'moves_from() and allowed() agree on every state and ground', $agree, array() );

// The table's part is pure: no WordPress call but __(). Only move() (A6) reads and writes, and only these.
$src = (string) file_get_contents( $file );
$GLOBALS['calls'] = array();
$GLOBALS['wp']    = array();
$s::states();
$s::from_airtable( 'Paused', $tracks );
$s::moves_from( 'enrolled', 'manager' );
$s::allowed( 'enrolled', 'paused', 'manager' );
ck( 'the table\'s part calls nothing but __()', array( array_values( array_unique( array_column( $GLOBALS['calls'], 0 ) ) ), $GLOBALS['wp'] ), array( array( '__' ), array() ) );

// ---------------------------------------------------------------------------------------------------------------
// move() (task A6): one function, under the person's lock, that reads the state there, checks the move against it,
// writes it, writes one history row and announces it once the lock is let go (design 3.3, 3.7; plan 4.3).
// ---------------------------------------------------------------------------------------------------------------

echo "\n=== move() (task A6) ===\n";

require_once __DIR__ . '/stubs/options-lock-wpdb.php';

/**
 * The options table of the lock, with one more door: a check can play another request once, just before the next
 * lock is taken, so the stored record changes between the caller's read and the lock (`$take_hook`).
 */
class WPCPM_Test_Move_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $take_hook = null;

	public function query( $sql ) {
		if ( is_callable( $this->take_hook ) && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
			$hook            = $this->take_hook;
			$this->take_hook = null;
			$hook();
		}

		return parent::query( $sql );
	}
}

$GLOBALS['wpdb'] = new WPCPM_Test_Move_Wpdb();

require_once __DIR__ . '/../includes/class-wpcpm-lock.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollments.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-audit.php';

WPCPM_Enrollments::register_post_status();

$has_move = method_exists( $s, 'move' );
$move     = static function ( $key, $to, array $args = array() ) use ( $s, $has_move ) {
	return $has_move ? $s::move( $key, $to, $args ) : new WP_Error( 'no_move', 'move() is not there' );
};
$said     = static function ( $answer ) {
	return $answer instanceof WP_Error ? array( $answer->get_error_code(), $answer->get_error_message() ) : $answer;
};
$next_key = static function () {
	static $n = 0;
	++$n;
	return 'enrMOVE' . str_pad( (string) $n, 10, '0', STR_PAD_LEFT );
};

/** An enrollment of one person, at a state, made through the real insert(). */
$make = static function ( $user_id, $state, $closed_from = '', array $over = array() ) use ( $next_key ) {
	$key = $next_key();
	$id  = WPCPM_Enrollments::insert( array_merge( array( 'user_id' => $user_id, 'key' => $key, 'state' => $state, 'closed_from' => $closed_from, 'name' => 'Student A' ), $over ) );
	return array( $key, is_int( $id ) ? $id : 0 );
};

/** What a move left on the record: the state, the current flag, closed-from and the reason, as stored. */
$stored = static function ( $id ) {
	return array(
		'state'       => get_post_meta( $id, '_wpcpm_enr_state', true ),
		'current'     => get_post_meta( $id, '_wpcpm_enr_current', false ),
		'closed_from' => get_post_meta( $id, '_wpcpm_enr_closed_from', false ),
		'reason'      => get_post_meta( $id, '_wpcpm_enr_reason', true ),
	);
};

$history = static function ( $key ) {
	return method_exists( 'WPCPM_Institution_Audit', 'entries_for_enrollment' ) ? array_reverse( WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 ) ) : array();
};
$audit_rows = static function () {
	return count( array_filter( $GLOBALS['posts'], static function ( $p ) { return 'wpcpm_audit_entry' === $p->post_type; } ) );
};
$lock_rows = static function () {
	return array_values( array_filter( array_keys( $GLOBALS['opts'] ), static function ( $name ) { return 0 === strpos( $name, 'wpcpm_person_' ); } ) );
};

ck( 'move() is there, with 4.3\'s parameters', $has_move ? array_map( static function ( $p ) { return '$' . $p->getName() . ( $p->isDefaultValueAvailable() ? ' = ' . var_export( $p->getDefaultValue(), true ) : '' ); }, ( new ReflectionMethod( $s, 'move' ) )->getParameters() ) : 'no move()', array( '$key', '$to', '$args = array (' . "\n" . ')' ) );

$methods = array();
foreach ( ( new ReflectionClass( $s ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
}
sort( $methods );
ck( 'the public methods are 4.3\'s eleven, every one static', $methods, array( 'airtable_words', 'allowed', 'closed_states', 'current_states', 'from_airtable', 'is_current', 'move', 'moves_from', 'states', 'tone', 'words' ) );
ck( 'the grounds the table names are the audit\'s strings, student among them (item 11)', array( defined( 'WPCPM_Institution_Audit::GROUND_STUDENT' ) ? WPCPM_Institution_Audit::GROUND_STUDENT : null, $s::allowed( 'enrolled', 'pending', defined( 'WPCPM_Institution_Audit::GROUND_STUDENT' ) ? WPCPM_Institution_Audit::GROUND_STUDENT : 'student' ), $s::allowed( 'enrolled', 'dropped_out', WPCPM_Institution_Audit::GROUND_MEMBER ), $s::allowed( 'registered', 'enrolled', WPCPM_Institution_Audit::GROUND_MANAGER ), $s::allowed( 'registered', 'enrolled', WPCPM_Institution_Audit::GROUND_SYSTEM ), array_values( array_diff( array( 'manager', 'member', 'student', 'system' ), WPCPM_Institution_Audit::grounds() ) ) ), array( 'student', true, true, true, true, array() ) );

// Each allowed move from each state, on manager: the table's moves, and Reopen from each closed state to each current
// state it may have been closed from.
$person = 300;
$wrong  = array();
$moves  = 0;
foreach ( $s::current_states() as $from ) {
	foreach ( $s::moves_from( $from, 'manager' ) as $to ) {
		++$person;
		++$moves;
		list( $key, $id ) = $make( $person, $from );
		$GLOBALS['actions'] = array();
		$left   = $stored( $id )['closed_from'];
		$answer = $move( $key, $to, array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'dropped_out' === $to ? 'Moved abroad.' : '' ) );
		$want   = array(
			'state'       => $to,
			'current'     => $s::is_current( $to ) ? array( '1' ) : array(),
			// A move between two current states leaves closed-from as it was (insert() wrote it empty).
			'closed_from' => $s::is_current( $to ) ? $left : array( $from ),
			'reason'      => 'dropped_out' === $to ? 'Moved abroad.' : '',
		);
		if ( true !== $answer || $stored( $id ) !== $want || array( array( 'wpcpm_enrollment_moved', $key, $from, $to, 3 ) ) !== $GLOBALS['actions'] || 1 !== count( $history( $key ) ) ) {
			$wrong[] = "$from > $to: " . json_encode( array( $said( $answer ), $stored( $id ), $GLOBALS['actions'] ) );
		}
	}
}
foreach ( $s::closed_states() as $from ) {
	foreach ( $s::current_states() as $to ) {
		++$person;
		++$moves;
		list( $key, $id ) = $make( $person, $from, $to, 'dropped_out' === $from ? array( 'reason' => 'Moved abroad.' ) : array() );
		$GLOBALS['actions'] = array();
		$answer = $move( $key, $to, array( 'actor' => 3, 'ground' => 'manager' ) );
		$want   = array(
			'state'       => $to,
			'current'     => array( '1' ),
			'closed_from' => array(),
			'reason'      => 'dropped_out' === $from ? 'Moved abroad.' : '',
		);
		if ( true !== $answer || $stored( $id ) !== $want || array( array( 'wpcpm_enrollment_moved', $key, $from, $to, 3 ) ) !== $GLOBALS['actions'] || 1 !== count( $history( $key ) ) ) {
			$wrong[] = "reopen $from > $to: " . json_encode( array( $said( $answer ), $stored( $id ), $GLOBALS['actions'] ) );
		}
	}
}
ck( 'each allowed move from each state writes the state, the current flag and closed-from (the state left, on closing; deleted on Reopen), one row and one action: 14 moves and 20 reopens', array( $wrong, $moves ), array( array(), 34 ) );
ck( 'and every lock is let go', $lock_rows(), array() );

// Reopen goes back to closed-from only, and not while the person holds another current enrollment.
$refused = static function ( $from, $to ) use ( $s ) {
	return array( 'wpcpm_move_refused', sprintf( 'This enrollment cannot move from %1$s to %2$s.', $s::words( $from ), $s::words( $to ) ) );
};
$rows_before    = $audit_rows();
$GLOBALS['actions'] = array();
list( $g_key, $g_id ) = $make( 401, 'graduated', 'pending' );
$g_before       = $stored( $g_id );
ck( 'a Reopen to a current state that is not closed-from is refused with wpcpm_move_refused, the states\' words in it', array( $said( $move( $g_key, 'enrolled', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( $g_key, 'registered', array( 'actor' => 3, 'ground' => 'system' ) ) ) ), array( $refused( 'graduated', 'enrolled' ), $refused( 'graduated', 'registered' ) ) );
list( $e_key, $e_id ) = $make( 402, 'failed', '' );
ck( 'an enrollment closed with an empty closed-from cannot be reopened: wpcpm_move_refused, to any current state (item 35)', array_map( static function ( $to ) use ( $move, $said, $e_key ) { return $said( $move( $e_key, $to, array( 'actor' => 3, 'ground' => 'manager' ) ) ); }, $s::current_states() ), array_map( static function ( $to ) use ( $refused ) { return $refused( 'failed', $to ); }, $s::current_states() ) );
$make( 401, 'enrolled' );
ck( 'Reopen while the person holds another current enrollment is refused with wpcpm_move_reopen and the design\'s sentence', $said( $move( $g_key, 'pending', array( 'actor' => 3, 'ground' => 'manager' ) ) ), array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' ) );
list( $pa_key, $pa_id ) = $make( 0, 'dropped_out', 'enrolled', array( 'email' => 'student.r@example.test', 'reason' => 'Moved abroad.' ) );
$make( 0, 'registered', '', array( 'email' => ' Student.R@Example.test' ) );
ck( 'and the same for a person held by address, whatever its letter case', $said( $move( $pa_key, 'enrolled', array( 'actor' => 3, 'ground' => 'manager' ) ) ), array( 'wpcpm_move_reopen', 'This student already has a current enrollment. Close it first, or change its track.' ) );
ck( 'none of them wrote anything, wrote a row or fired anything', array( $stored( $g_id ) === $g_before, $stored( $e_id ), $audit_rows() - $rows_before, $GLOBALS['actions'] ), array( true, array( 'state' => 'failed', 'current' => array(), 'closed_from' => array( '' ), 'reason' => '' ), 0, array() ) );

// The state is read again under the lock: a caller that read Enrolled moves what the record holds there.
list( $r_key, $r_id ) = $make( 403, 'enrolled' );
$GLOBALS['wpdb']->take_hook = static function () use ( $r_id ) {
	$GLOBALS['pmeta'][ $r_id ]['_wpcpm_enr_state'] = array( 'paused' );
};
$GLOBALS['wp']      = array();
$GLOBALS['actions'] = array();
$rows_before        = $audit_rows();
ck( 'a move the state read under the lock does not allow is refused: the stand-in moved the record to Paused between the caller\'s read and the lock', $said( $move( $r_key, 'pending', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $refused( 'paused', 'pending' ) );
ck( 'and it writes nothing, no row, no action, and lets the lock go', array( wpcpm_test_wp_count( 'update_post_meta' ), wpcpm_test_wp_count( 'delete_post_meta' ), $audit_rows() - $rows_before, $GLOBALS['actions'], $lock_rows(), $stored( $r_id )['state'] ), array( 0, 0, 0, array(), array(), 'paused' ) );

// The other refusals.
list( $d_key, $d_id ) = $make( 404, 'enrolled' );
list( $x_key, $x_id ) = $make( 405, 'enrolled' );
$GLOBALS['posts'][ $x_id ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
$d_before           = $stored( $d_id );
$GLOBALS['wp']      = array();
$GLOBALS['actions'] = array();
$rows_before        = $audit_rows();
foreach ( array( 'no reason' => array(), 'an empty reason' => array( 'reason' => '' ), 'a blank reason' => array( 'reason' => "  \n" ), 'a reason that is no string' => array( 'reason' => array( 'Moved abroad.' ) ) ) as $why => $extra ) {
	ck( 'a move to Dropped out with ' . $why . ' is refused with wpcpm_move_reason', $said( $move( $d_key, 'dropped_out', array_merge( array( 'actor' => 3, 'ground' => 'manager' ), $extra ) ) ), array( 'wpcpm_move_reason', 'Choose a reason.' ) );
}
$ground_refused = array( 'wpcpm_move_ground', 'That change is not yours to make.' );
foreach (
	array(
		'a member, Enrolled to Paused'              => array( $d_key, 'paused', 'member' ),
		'a student, Enrolled to Graduated'          => array( $d_key, 'graduated', 'student' ),
		'the tutor ground'                          => array( $d_key, 'pending', 'tutor' ),
		'an unknown ground'                         => array( $d_key, 'pending', 'nobody' ),
		'no ground'                                 => array( $d_key, 'pending', null ),
		'a ground in other letter case'             => array( $d_key, 'pending', 'Manager' ),
		'a member, a Reopen'                        => array( $g_key, 'pending', 'member' ),
	) as $why => $one
) {
	$args = array( 'actor' => 3 );
	if ( null !== $one[2] ) {
		$args['ground'] = $one[2];
	}
	ck( 'a ground the table does not allow is refused with wpcpm_move_ground: ' . $why, $said( $move( $one[0], $one[1], $args ) ), $ground_refused );
}
ck( 'a move the table has on no ground is wpcpm_move_refused, whatever the ground', array( $said( $move( $d_key, 'registered', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( $d_key, 'enrolled', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( $d_key, 'registered', array( 'actor' => 3, 'ground' => 'member' ) ) ) ), array( $refused( 'enrolled', 'registered' ), $refused( 'enrolled', 'enrolled' ), $refused( 'enrolled', 'registered' ) ) );
ck( 'a state that is none, archived among them, is wpcpm_enr_state', array( $said( $move( $d_key, 'withdrawn', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( $d_key, 'archived', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( $d_key, array( 'paused' ), array( 'actor' => 3, 'ground' => 'manager' ) ) ) ), array_fill( 0, 3, array( 'wpcpm_enr_state', 'That is not a state of an enrollment.' ) ) );
$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 404 ), 30 );
ck( 'a held lock answers wpcpm_person_locked', $said( $move( $d_key, 'paused', array( 'actor' => 3, 'ground' => 'manager' ) ) ), array( 'wpcpm_person_locked', 'Somebody else is changing this student\'s record. Try again in a minute.' ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 404 ), $token );
$token = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( 0, 'student.r@example.test' ), 30 );
ck( 'and for a person held by address, the address\'s lock', $said( $move( $pa_key, 'enrolled', array( 'actor' => 3, 'ground' => 'manager' ) ) ), array( 'wpcpm_person_locked', 'Somebody else is changing this student\'s record. Try again in a minute.' ) );
WPCPM_Lock::release( WPCPM_Enrollments::lock_name( 0, 'student.r@example.test' ), $token );
$unknown = array( 'wpcpm_enr_unknown', 'The enrollment was not found.' );
ck( 'a removed enrollment cannot be moved: wpcpm_enr_unknown, as a key nobody holds and a malformed key (item 14)', array( $said( $move( $x_key, 'paused', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( 'enrNOBODY00000001', 'paused', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( 'not a key', 'paused', array( 'actor' => 3, 'ground' => 'manager' ) ) ), $said( $move( null, 'paused', array( 'actor' => 3, 'ground' => 'manager' ) ) ) ), array( $unknown, $unknown, $unknown, $unknown ) );
ck( 'a refused move writes nothing, no row, fires nothing, and leaves no lock', array( $stored( $d_id ) === $d_before, wpcpm_test_wp_count( 'update_post_meta' ), wpcpm_test_wp_count( 'delete_post_meta' ), $audit_rows() - $rows_before, $GLOBALS['actions'], $lock_rows() ), array( true, 0, 0, 0, array(), array() ) );

// The row and the action of a move.
list( $h_key, $h_id ) = $make( 406, 'enrolled', '', array( 'airtable' => array( 'students' => 'recSTUDENTS0000H1' ) ) );
$GLOBALS['actions'] = array();
$GLOBALS['events']  = array();
$GLOBALS['wp']      = array();
ck( 'a move by an old Students ID moves the enrollment it belongs to', $move( 'recSTUDENTS0000H1', 'paused', array( 'actor' => '4', 'ground' => 'manager', 'note' => 'Asked for a break over exams.' ) ), true );
$rows = $history( $h_key );
$keys_on = static function ( $row_id ) {
	return array_values( array_filter( array( '_wpcpm_log_institution', '_wpcpm_log_sponsor', '_wpcpm_log_program', '_wpcpm_log_mcp', '_wpcpm_log_lead', '_wpcpm_log_tutor', '_wpcpm_log_enrollment', '_wpcpm_log_mentor_rec' ), static function ( $key ) use ( $row_id ) { return isset( $GLOBALS['pmeta'][ $row_id ][ $key ] ); } ) );
};
ck(
	'a move writes one row: kind enrollment_moved, about the enrollment\'s own key, the actor, the ground, evidence live, the message in the states\' words, and data from, to, reason (and the note given)',
	isset( $rows[0] ) ? array( count( $rows ), $rows[0]['kind'], $rows[0]['subject'], $rows[0]['actor'], $rows[0]['ground'], $rows[0]['evidence'], $rows[0]['message'], $rows[0]['data'] ) : 'no row',
	array( 1, 'enrollment_moved', $h_key, 4, 'manager', 'live', 'Moved from Enrolled to Paused.', array( 'from' => 'enrolled', 'to' => 'paused', 'reason' => '', 'note' => 'Asked for a break over exams.' ) )
);
ck( 'filed under _wpcpm_log_enrollment alone: no institution, sponsor, lead or tutor key', isset( $rows[0] ) ? $keys_on( $rows[0]['id'] ) : 'no row', array( '_wpcpm_log_enrollment' ) );
ck( 'and fires wpcpm_enrollment_moved once, with the key, from, to and the actor as an integer', $GLOBALS['actions'], array( array( 'wpcpm_enrollment_moved', $h_key, 'enrolled', 'paused', 4 ) ) );
ck( 'the row is written under the lock, and the action fired after it is let go', $GLOBALS['events'], array( 'lock insert', 'history row', 'lock delete', 'action wpcpm_enrollment_moved' ) );
ck( 'the lock is the account\'s', 1 === preg_match( "/VALUES \('wpcpm_person_406'/", implode( "\n", $GLOBALS['wpdb']->statements ) ), true );

$GLOBALS['actions'] = array();
ck( 'a move to Dropped out keeps the reason, trimmed', $move( $h_key, 'enrolled', array( 'actor' => 0, 'ground' => 'system' ) ) === true ? $move( $h_key, 'dropped_out', array( 'actor' => 5, 'ground' => 'member', 'reason' => '  Took a job. ' ) ) : 'the first move failed', true );
$rows = $history( $h_key );
ck( 'and its row reads "Moved from Enrolled to Dropped out: " and the reason, with the reason in its data', isset( $rows[2] ) ? array( $rows[1]['message'], $rows[1]['ground'], $rows[1]['actor'], $rows[2]['message'], $rows[2]['ground'], $rows[2]['data'], $stored( $h_id ) ) : 'no rows', array( 'Moved from Paused to Enrolled.', 'system', 0, 'Moved from Enrolled to Dropped out: Took a job.', 'member', array( 'from' => 'enrolled', 'to' => 'dropped_out', 'reason' => 'Took a job.' ), array( 'state' => 'dropped_out', 'current' => array(), 'closed_from' => array( 'enrolled' ), 'reason' => 'Took a job.' ) ) );
ck( 'the sentence ends in one period, whether the reason given ends in one, in two or none; a reason ending in ? or ! gets none added; the data keeps the reason as given', ( static function () use ( $make, $move, $history ) {
	$read = array();
	foreach ( array( 'Moved abroad', 'Moved abroad..', 'Is the track right for me?', 'Found a job!' ) as $n => $reason ) {
		list( $key, $id ) = $make( 410 + 10 * $n, 'paused' );
		$move( $key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => $reason ) );
		$rows   = $history( $key );
		$read[] = isset( $rows[0] ) ? array( $rows[0]['message'], $rows[0]['data']['reason'] ) : 'no row';
	}
	return $read;
} )(), array( array( 'Moved from Paused to Dropped out: Moved abroad.', 'Moved abroad' ), array( 'Moved from Paused to Dropped out: Moved abroad.', 'Moved abroad..' ), array( 'Moved from Paused to Dropped out: Is the track right for me?', 'Is the track right for me?' ), array( 'Moved from Paused to Dropped out: Found a job!', 'Found a job!' ) ) );

// An actor that is not a whole number of zero or more would be read as 0, the system's: refused before the lock.
list( $a_key, $a_id ) = $make( 411, 'enrolled' );
$GLOBALS['wp']        = array();
$GLOBALS['actions']   = array();
$GLOBALS['events']    = array();
$a_answers            = array();
foreach ( array( 'a negative number' => -3, 'a word' => 'Administrator', 'a fraction' => 2.5, 'digits with a sign' => '+3', 'digits with a leading zero' => '03', 'an array' => array( 3 ), 'true' => true ) as $why => $actor ) {
	$a_answers[ $why ] = $said( $move( $a_key, 'paused', array( 'actor' => $actor, 'ground' => 'manager' ) ) );
}
ck( 'an actor that is not a whole number of zero or more is refused with wpcpm_move_ground, before the lock', array( $a_answers, $GLOBALS['events'], wpcpm_test_wp_count( 'update_post_meta' ), $GLOBALS['actions'] ), array( array_fill_keys( array_keys( $a_answers ), array( 'wpcpm_move_ground', 'That change is not yours to make.' ) ), array(), 0, array() ) );
ck( 'an actor given as digits, or left out (the system), is taken', array( $move( $a_key, 'paused', array( 'actor' => '12', 'ground' => 'manager' ) ), $GLOBALS['actions'][0][4] ?? null, $move( $a_key, 'enrolled', array( 'ground' => 'system' ) ), $GLOBALS['actions'][1][4] ?? null ), array( true, 12, true, 0 ) );
ck( 'and a student moves Enrolled to Pending graduation on their own ground', ( static function () use ( $make, $move, $history ) {
	list( $key, $id ) = $make( 407, 'enrolled' );
	$answer = $move( $key, 'pending', array( 'actor' => 407, 'ground' => 'student' ) );
	$rows   = $history( $key );
	return array( $answer, isset( $rows[0] ) ? array( $rows[0]['ground'], $rows[0]['message'] ) : 'no row' );
} )(), array( true, array( 'student', 'Moved from Enrolled to Pending graduation.' ) ) );

// The history row is part of the move (design 3.7): a move the log cannot record did not happen. It is put back,
// nothing is announced, and the same move made again is taken.
list( $f_key, $f_id ) = $make( 408, 'enrolled' );
$f_before             = $stored( $f_id );
$GLOBALS['actions']   = array();
$GLOBALS['fail_type'] = 'wpcpm_audit_entry';
$f_answer             = $move( $f_key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'Moved abroad.' ) );
$GLOBALS['fail_type'] = '';
ck( 'a history row the log refuses: wpcpm_enr_write, the record put back as it was, no row, no action, no lock', array( $said( $f_answer ), $stored( $f_id ) === $f_before, $GLOBALS['actions'], $history( $f_key ), $lock_rows() ), array( array( 'wpcpm_enr_write', 'The enrollment could not be written. Try again in a while.' ), true, array(), array(), array() ) );
ck( 'and the same move made again is taken, with its row and its action', array( $move( $f_key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'Moved abroad.' ) ), $stored( $f_id )['state'], count( $history( $f_key ) ), $GLOBALS['actions'] ), array( true, 'dropped_out', 1, array( array( 'wpcpm_enrollment_moved', $f_key, 'enrolled', 'dropped_out', 3 ) ) ) );

// A write the database refuses: what was written is put back, so a refused move leaves the record as it was.
foreach ( array( '_wpcpm_enr_state', '_wpcpm_enr_current', '_wpcpm_enr_closed_from', '_wpcpm_enr_reason' ) as $failing ) {
	list( $w_key, $w_id ) = $make( 409, 'enrolled' );
	$w_before             = $stored( $w_id );
	$GLOBALS['actions']   = array();
	$rows_before          = $audit_rows();
	$GLOBALS['fail_meta'] = $failing;
	$w_answer             = $move( $w_key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'Moved abroad.' ) );
	$GLOBALS['fail_meta'] = '';
	ck( 'a refused write of ' . $failing . ': wpcpm_enr_write, the record put back as it was, no row, no action, no lock', array( $said( $w_answer ), $stored( $w_id ) === $w_before, $audit_rows() - $rows_before, $GLOBALS['actions'], $lock_rows() ), array( array( 'wpcpm_enr_write', 'The enrollment could not be written. Try again in a while.' ), true, 0, array(), array() ) );
	$GLOBALS['posts'][ $w_id ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
}

// A put-back the database refuses. When the state goes back, the move did not happen, whatever else stayed: the
// refusal alone, nothing announced. When the state itself stays moved, the record is moved with no row: whatever
// follows the state is told (the action), and the refusal says so with its data, as patch() does for a put-back
// that fails.
list( $p_key, $p_id )      = $make( 470, 'enrolled' );
$GLOBALS['actions']        = array();
$GLOBALS['fail_type']      = 'wpcpm_audit_entry';
$GLOBALS['fail_meta_then'] = '_wpcpm_enr_current';
$p_answer                  = $move( $p_key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'Moved abroad.' ) );
$GLOBALS['fail_type']      = '';
$GLOBALS['fail_meta_then'] = '';
$GLOBALS['fail_meta']      = '';
ck( 'a put-back refused for the current flag, the state put back: wpcpm_enr_write with no data, the state as it was, no row, no action, no lock', array( $said( $p_answer ), $p_answer instanceof WP_Error ? $p_answer->get_error_data() : 'no error', $stored( $p_id )['state'], $history( $p_key ), $GLOBALS['actions'], $lock_rows() ), array( array( 'wpcpm_enr_write', 'The enrollment could not be written. Try again in a while.' ), '', 'enrolled', array(), array(), array() ) );
$GLOBALS['posts'][ $p_id ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;

list( $q_key, $q_id )      = $make( 471, 'enrolled' );
$GLOBALS['actions']        = array();
$GLOBALS['fail_type']      = 'wpcpm_audit_entry';
$GLOBALS['fail_meta_then'] = '_wpcpm_enr_state';
$q_answer                  = $move( $q_key, 'dropped_out', array( 'actor' => 3, 'ground' => 'manager', 'reason' => 'Moved abroad.' ) );
$GLOBALS['fail_type']      = '';
$GLOBALS['fail_meta_then'] = '';
$GLOBALS['fail_meta']      = '';
ck( 'a put-back refused for the state: wpcpm_enr_write carrying moved true, the record left moved with no row, the action fired once, no lock', array( $said( $q_answer ), $q_answer instanceof WP_Error ? $q_answer->get_error_data() : 'no error', $stored( $q_id )['state'], $history( $q_key ), $GLOBALS['actions'], $lock_rows() ), array( array( 'wpcpm_enr_write', 'The enrollment could not be written. Try again in a while.' ), array( 'moved' => true ), 'dropped_out', array(), array( array( 'wpcpm_enrollment_moved', $q_key, 'enrolled', 'dropped_out', 3 ) ), array() ) );
ck( 'and the record left moved agrees with itself: the current flag, closed-from and the reason keep the move\'s values', $stored( $q_id ), array( 'state' => 'dropped_out', 'current' => array(), 'closed_from' => array( 'enrolled' ), 'reason' => 'Moved abroad.' ) );
$GLOBALS['posts'][ $q_id ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;

// Eleven moves made by the checks above outside the counted loops, and the one left moved by a refused put-back.
ck( 'the actions fired by every move are wpcpm_enrollment_moved alone, once per move made', array( array_values( array_unique( $GLOBALS['fired'] ) ), count( $GLOBALS['fired'] ) ), array( array( 'wpcpm_enrollment_moved' ), $moves + 12 ) );
ck( 'no option was written but the lock\'s rows, and none is left', $lock_rows(), array() );

$code = preg_replace( '#/\*.*?\*/|//[^\n]*#s', '', $src );
preg_match_all( '/\b(get_[a-z_]+|update_[a-z_]+|add_[a-z_]+|delete_[a-z_]+|wp_[a-z_]+|apply_filters|do_action|esc_[a-z_]+|_n|_x)\s*\(/', $code, $called );
$called = array_values( array_unique( $called[1] ) );
sort( $called );
ck( 'its source calls no WordPress function but __() and the meta, slash and action calls of move()', $called, array( 'delete_post_meta', 'do_action', 'get_post_meta', 'update_post_meta', 'wp_slash' ) );
ck( 'no move answers that it was made with no history: the code wpcpm_move_history is gone', false !== strpos( $code, 'wpcpm_move_history' ), false );
ck( 'do_action() is called once, for 4.1\'s wpcpm_enrollment_moved; the lock is taken through with_lock() alone', array( substr_count( $code, 'do_action(' ), preg_match_all( "/do_action\(\s*'wpcpm_enrollment_moved',/", $code ), substr_count( $code, 'WPCPM_Enrollments::with_lock(' ), substr_count( $code, 'WPCPM_Lock::' ), substr_count( $code, 'WPCPM_Institution_Audit::record_enrollment(' ) ), array( 1, 1, 1, 0, 1 ) );
ck( 'and holds no dash a copy rule refuses', (bool) preg_match( '/\x{2014}|\x{2013}/u', $src ), false );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
