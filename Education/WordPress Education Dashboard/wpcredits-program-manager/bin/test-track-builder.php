<?php
/**
 * The Track Builder screen (phase T2b): the rows it shows, and the markup it draws them in.
 *
 * The list is the first thing a Program Administrator sees of the Track Builder, and every answer
 * on it comes from somewhere else: the store says what state a track is in and what the last
 * compile left out, the students sync says how many people are on it, and the four original
 * tracks' pairs say which tracks are kept. So the collaborators are stood in for here and the
 * screen is held to what it does with their answers.
 *
 * A track's partners' narrative is a box of many lines under the partners: drawn with the track's
 * text, escaped, and saved with the track; an emptied box removes it and a form with no box leaves
 * it; a refused Save draws it again as it was left; a copy starts without it; and History names a
 * change to it.
 *
 * Run from the plugin root:  php bin/test-track-builder.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function wp_specialchars_decode( $s, $q = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $s, $q ); }
function esc_url_raw( $s ) { return (string) $s; }

// Learn, as the real client reads it (T3c): a table of HTTP answers by address, and transients.
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_remote_get( $url, $args = array() ) { return array_key_exists( $url, $GLOBALS['http'] ) ? $GLOBALS['http'][ $url ] : new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' ); }
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? ( $r['response']['code'] ?? 200 ) : 0; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? ( $r['body'] ?? '' ) : ''; }

/**
 * Let Learn answer a course by its slug.
 *
 * @param string $slug  The course's slug.
 * @param int    $id    Its post ID on Learn.
 * @param string $title Its title, as Learn renders it.
 */
function course_answer( $slug, $id, $title ) {
	$GLOBALS['http'][ 'https://learn.wordpress.org/wp-json/wp/v2/courses?slug=' . $slug . '&_fields=id,slug,status,link,title' ] = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( array( 'id' => $id, 'slug' => $slug, 'title' => array( 'rendered' => $title ) ) ) ) );
}

/**
 * Let Learn answer a course's structure: modules with lessons, as Learn lists them.
 *
 * @param int   $course_id The course's post ID on Learn.
 * @param array $modules   Module title => list of [ id, title ] lessons.
 */
function structure_answer( $course_id, array $modules ) {
	$entries = array();
	$n       = 0;

	foreach ( $modules as $title => $lessons ) {
		$entries[] = array(
			'type'    => 'module',
			'id'      => 100 + ++$n,
			'title'   => $title,
			'lessons' => array_map( function ( $l ) { return array( 'type' => 'lesson', 'id' => $l[0], 'title' => $l[1], 'draft' => false ); }, $lessons ),
		);
	}

	$GLOBALS['http'][ 'https://learn.wordpress.org/wp-json/sensei-internal/v1/course-structure/' . (int) $course_id ] = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $entries ) );
}
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n ) { return (string) $n; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
// Faithful to core in the one way that matters here: a value is inserted as it is handed and
// never encoded (core says the caller encodes), so a handler that forgets to encode a column
// name fails the check with & and + below rather than passing against a stand-in that encoded
// for it. Both forms core accepts.
function add_query_arg( $key, $value = null, $url = null ) {
	if ( is_array( $key ) ) { $args = $key; $url = (string) $value; } else { $args = array( $key => $value ); $url = (string) $url; }
	foreach ( $args as $k => $v ) { $url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
	return $url;
}
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( $action ) . '" />'; }
// The shared stand-in, which looks at the capability: `$GLOBALS['can_manage']` makes the person the
// program's manager and grants `wpcpm_manage_program` alone. This suite's own answered every
// capability from that flag, so a handler asking for `read` instead passed every check here (the
// deep check of 1.109.1, BUILDER-8).
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/settings-link.php';
function check_admin_referer( $action ) { if ( ( $GLOBALS['nonce'] ?? '' ) !== $action ) { throw new DieSignal( 'the nonce was refused' ); } return true; }
function wp_safe_redirect( $url ) { throw new RedirectSignal( (string) $url ); }
function wp_send_json_success( $data ) { $GLOBALS['json_status'] = null; throw new JsonSignal( json_encode( array( 'success' => true, 'data' => $data ) ) ); }
// As core's: the answer, and the status it is sent with, kept for the checks (BUILDER-4).
function wp_send_json_error( $data = null, $status = null ) { $GLOBALS['json_status'] = $status; throw new JsonSignal( json_encode( array( 'success' => false, 'data' => $data ) ) ); }
function wp_die( $message = '', $title = '', $args = array() ) { throw new DieSignal( is_string( $message ) ? $message : '' ); }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['hooks'][] = $hook; return true; }
function get_current_user_id() { return 5; }
function get_userdata( $id ) { return isset( $GLOBALS['users'][ (int) $id ] ) ? (object) array( 'display_name' => $GLOBALS['users'][ (int) $id ] ) : false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
// As core's: false for a value that is already stored, and false when the database refuses the write.
function update_option( $k, $v, $autoload = null ) { if ( ! empty( $GLOBALS['write_fails'] ) || ( array_key_exists( $k, $GLOBALS['opts'] ) && $GLOBALS['opts'][ $k ] === $v ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { if ( ! empty( $GLOBALS['write_fails'] ) || ! array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_cache_get( $key, $group = '' ) { return false; }
function wp_cache_set( $key, $value, $group = '' ) { return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
/** The lock: refused while a check holds it. */
class WPCPM_Lock {
	public static function take( $name, $ttl ) { return empty( $GLOBALS['lock_held'] ) ? 'token' : ''; }
	public static function release( $name, $token ) { return true; }
}
function wp_enqueue_style( $handle, $src = '', $deps = array() ) { $GLOBALS['enqueued'][] = array( 'style', $handle, $deps ); }
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) { $GLOBALS['enqueued'][] = array( 'script', $handle, $deps, $footer ); }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }

class RedirectSignal extends Exception {}
class DieSignal extends Exception {}
class JsonSignal extends Exception {}

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WPCPM_Request {
	public static function posted_id( $key ) { return (int) ( $_POST[ $key ] ?? 0 ); }
	public static function id( $key ) { return (int) ( $_GET[ $key ] ?? 0 ); }
	public static function text( $key ) { return isset( $_GET[ $key ] ) ? trim( (string) $_GET[ $key ] ) : ''; }
	// As the real one: the one-line cleaner removes every "%" followed by two hexadecimal digits,
	// again until none is left, and folds the spaces that leaves, as core's does, so a link read
	// with it loses its octets, and only posted_verbatim() keeps them.
	public static function posted_text( $key, $fallback = '' ) {
		if ( ! isset( $_POST[ $key ] ) ) {
			return $fallback;
		}

		$text  = trim( (string) $_POST[ $key ] );
		$found = false;

		while ( preg_match( '/%[a-f0-9]{2}/i', $text, $match ) ) {
			$text  = str_replace( $match[0], '', $text );
			$found = true;
		}

		return $found ? trim( preg_replace( '/ +/', ' ', $text ) ) : $text;
	}
	public static function posted_key( $key ) { return isset( $_POST[ $key ] ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $_POST[ $key ] ) ) : ''; }
	// Faithful to the real class: posted_verbatim() trims, and only posted_exact() keeps a trailing
	// space, which is what a column name needs. A handler reading a column through the wrong one
	// fails the `Company ` checks below (bin/test-request.php holds the real readers to this).
	// And, as the real one, the fallback for a field the post does not hold or holds as a list.
	public static function posted_verbatim( $key, $fallback = '' ) { return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? trim( (string) $_POST[ $key ] ) : $fallback; }
	public static function posted_exact( $key ) { return isset( $_POST[ $key ] ) ? (string) $_POST[ $key ] : ''; }
	// As the real one: letter for letter, not even trimmed, and the fallback for what is no text.
	public static function posted_raw( $key, $fallback = '' ) { return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) $_POST[ $key ] : $fallback; }
	public static function exact( $key ) { return isset( $_GET[ $key ] ) ? (string) $_GET[ $key ] : ''; }
	public static function posted_verbatim_lines( $key ) { return isset( $_POST[ $key ] ) ? implode( "\n", array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $_POST[ $key ] ) ), 'strlen' ) ) : ''; }
	// As the real one: tags stripped, the text trimmed and its line breaks kept, and the fallback for
	// a field the form did not send, which is how a form that drew no box is told from an emptied one.
	public static function posted_lines( $key, $fallback = '' ) { return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? trim( strip_tags( (string) $_POST[ $key ] ) ) : $fallback; }
	// As the real one: a value is kept only when the whole of it matches, each once, in the order posted.
	public static function posted_list( $key, $pattern ) {
		$kept = array();

		foreach ( isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? $_POST[ $key ] : array() as $value ) {
			if ( is_string( $value ) && 1 === preg_match( $pattern, $value ) ) {
				$kept[ $value ] = true;
			}
		}

		return array_map( 'strval', array_keys( $kept ) );
	}
}

$GLOBALS['can_manage'] = true;
$GLOBALS['nonce']      = '';
$GLOBALS['hooks']      = array();
// The person pressing is user 5, as `get_current_user_id()` says above, and holds `read`, as every
// account on the site does: a handler that asked for `read` rather than the program's own
// capability lets them through whatever `can_manage` says, and the refusal checks see it
// (BUILDER-8).
$GLOBALS['uid']    = 5;
$GLOBALS['grants'] = array( 5 => array( 'read' ) );
$GLOBALS['opts']     = array();
$GLOBALS['users']    = array( 7 => 'A Manager' );
$GLOBALS['enqueued'] = array();

/** The store, as the screen uses it: definitions, states, logs, equivalence and the seeds. */
/** Publishing, stood in: what the preflight says, what the checklist holds, and what was pressed. */
class WPCPM_Track_Publish {
	public static $flight    = array();
	public static $checklist = array();
	public static $ran       = array();
	public static $ticked    = array();
	public static $down      = array();
	public static $verified  = array();
	public static $answer    = null;

	/** How many times a handler asked for the preflight, which reads the base: never before the guard (PUBLISH-LEARN-3's fix round). */
	public static $preflights = 0;

	/**
	 * What another request does once the preflight has read the draft, run once: a second tab
	 * saving it before the handler reads anything else (the final wave, item 15).
	 *
	 * @var callable|null
	 */
	public static $meanwhile = null;

	/** What each run() was handed as its preflight: the array, or null when it was handed none (the final wave, item 3). */
	public static $handed = array();

	/**
	 * What a run() handed no preflight finds when it reads the base itself: a second reading, which
	 * may answer where the handler's did not (the final wave, item 14a). Null reads as the first did.
	 */
	public static $second = null;

	public static function preflight( $post_id ) {
		++self::$preflights;

		$flight = self::$flight;

		if ( is_callable( self::$meanwhile ) ) {
			$happens         = self::$meanwhile;
			self::$meanwhile = null;
			$happens();
		}

		return $flight;
	}
	public static function checklist( $post_id ) { return self::$checklist; }

	// As the real one: handed no preflight it reads the base itself, and a reading that is not ready
	// creates nothing and says why.
	public static function run( $post_id, $user_id = 0, $flight = null ) {
		self::$ran[]    = array( (int) $post_id, (int) $user_id );
		self::$handed[] = $flight;

		if ( null !== self::$answer ) {
			return self::$answer;
		}

		$judged = is_array( $flight ) ? $flight : ( null === self::$second ? self::$flight : self::$second );

		if ( empty( $judged['ready'] ) ) {
			return new WP_Error( 'wpcpm_track_preflight', $judged['refusals'][0]['message'] ?? '' );
		}

		return array( 'created' => array( 'Brand new' ), 'published' => true );
	}

	public static function students( array $definition ): array {
		return array( 'now' => WPCPM_Students_Sync::count_on_status( $definition['status'] ), 'past' => 0, 'waiting' => 0 );
	}

	public static function take_down( $post_id, $user_id = 0 ) {
		self::$down[] = array( (int) $post_id, (int) $user_id );
		return null === self::$answer ? (int) $post_id : self::$answer;
	}

	public static function verify( $post_id ) {
		self::$verified[] = (int) $post_id;
		return null === self::$answer ? array( 'columns' => array( 'missing' => array(), 'wrong' => array() ), 'choices' => array( 'reports' => 'ok', 'students' => 'ok' ) ) : self::$answer;
	}

	public static function tick( $post_id, $item, $user_id = 0 ) {
		self::$ticked[] = array( 'tick', (int) $post_id, (string) $item );
		return null === self::$answer ? true : self::$answer;
	}

	public static function untick( $post_id, $item, $user_id = 0 ) {
		self::$ticked[] = array( 'untick', (int) $post_id, (string) $item );
		return null === self::$answer ? true : self::$answer;
	}
}

/** The settings, stood in for the two questions the screen asks them. */
class WPCPM_Settings {
	public static $schema = true;
	public static $values = array( 'reports_table' => 'tblReports' );
	public static function has_schema_token() { return self::$schema; }
	public static function get() { return self::$values; }
	/** The reader's one setting, `people_on_site`, among the values: off unless a check turns it on. */
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, self::$values ) ? self::$values[ $key ] : $fallback; }
}

/** The client, stood in for the one call the editor makes: the cached reading, or no base. */
class WPCPM_Airtable {
	public static $cached = null;
	public static $asked  = 0;

	/** How many clients were made: the editor in site mode makes none. */
	public static $made = 0;

	public function __construct() {
		++self::$made;
	}

	public function cached_schema() {
		++self::$asked;

		return null === self::$cached ? new WP_Error( 'wpcpm_airtable_error', 'The base could not be read.' ) : self::$cached;
	}
}

class WPCPM_Track_Store {
	const OPT_SKIPPED = 'wpcpm_tracks_skipped';

	public static $tracks = array();

	public static function all_ids() {
		return array_keys( self::$tracks );
	}

	public static function get( $post_id ) {
		return self::$tracks[ $post_id ]['definition'] ?? null;
	}

	public static function state( $post_id ) {
		return self::$tracks[ $post_id ]['state'] ?? '';
	}

	/** The save stamp's value: written by a save alone, empty until one, as the real store's is. */
	public static function revision( $post_id ) {
		return isset( self::$tracks[ $post_id ] ) ? (string) ( self::$tracks[ $post_id ]['stamp']['id'] ?? '' ) : '';
	}

	/** Who the stamp says saved the track: nobody until a save in this run says. */
	public static function saved_by( $post_id ) {
		return (int) ( self::$tracks[ $post_id ]['stamp']['by'] ?? 0 );
	}

	/** When the stamp says the track was saved. */
	public static function saved_at( $post_id ) {
		return (int) ( self::$tracks[ $post_id ]['stamp']['at'] ?? 0 );
	}

	/** The stand-in's clock for the stamp. */
	public static $clock = 1793000000;

	public static function log_entries( $post_id ) {
		return self::$tracks[ $post_id ]['log'] ?? array();
	}

	// As the real one: newest first, and one more than asked for when there is one (decision 28).
	public static function revisions( $post_id, $limit = 20 ) {
		return array_slice( self::$tracks[ $post_id ]['revisions'] ?? array(), 0, max( 1, (int) $limit ) + 1 );
	}

	// What `wp_revisions_to_keep()` answers for the track: -1 unless a check sets a cap (T3b).
	public static function revisions_cap( $post_id ) {
		return self::$tracks[ $post_id ]['cap'] ?? -1;
	}

	// As the real one: the record of the switch a track made to its definition before the
	// hand-written forms were removed. The screen asks it nothing, which a switched fixture shows.
	public static function switched( $post_id ) {
		return ! empty( self::$tracks[ $post_id ]['switched'] );
	}

	/** No question of these tracks left a published copy. */
	public static function once_published( $post_id ) {
		return array_map( static function ( $spec ) { return (string) ( $spec['type'] ?? '' ); }, self::published( $post_id )['questions'] ?? array() );
	}

	/** Nor were institutions kept from one: bin/test-track-once-live.php has those that were. */
	public static function once_hidden( $post_id, $column ) {
		return false;
	}

	public static function published( $post_id ) {
		return self::$tracks[ $post_id ]['published'] ?? null;
	}

	public static function others( $post_id ) {
		$others = array();

		foreach ( self::$tracks as $id => $track ) {
			if ( (int) $id === (int) $post_id ) {
				continue;
			}

			$others[] = array(
				'label'     => $track['definition']['label'] ?? '',
				'published' => in_array( $track['state'] ?? '', array( 'published', 'changed' ), true ),
				'columns'   => array_map( 'strval', array_keys( $track['definition']['questions'] ?? array() ) ),
			);
		}

		return $others;
	}

	public static function ever_published( $post_id ) {
		foreach ( self::$tracks[ $post_id ]['log'] ?? array() as $entry ) {
			if ( 'publish' === ( $entry['did'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	public static $deleted = array();

	public static function delete( $post_id ) {
		if ( ! isset( self::$tracks[ $post_id ] ) ) {
			return new WP_Error( 'wpcpm_track_missing', 'That track does not exist.' );
		}

		if ( self::ever_published( $post_id ) ) {
			return new WP_Error( 'wpcpm_track_was_published', 'This track has been published, so it is kept.' );
		}

		self::$deleted[] = (int) $post_id;
		unset( self::$tracks[ $post_id ] );

		return (int) $post_id;
	}

	public static $duplicated = array();
	public static $saved      = array();

	public static $created = array();

	/** A WP_Error that create() and duplicate() answer instead of a post, when a check sets one. */
	public static $refuse = null;

	public static function create( array $definition ) {
		if ( self::$refuse instanceof WP_Error ) {
			return self::$refuse;
		}

		self::$created[]      = $definition;
		$new                  = 98;
		self::$tracks[ $new ] = array( 'definition' => $definition, 'state' => 'draft', 'log' => array(), 'published' => null );

		return $new;
	}

	public static function duplicate( $from_id, array $definition ) {
		if ( self::$refuse instanceof WP_Error ) {
			return self::$refuse;
		}

		self::$duplicated[] = array( (int) $from_id, $definition );
		$new                = 99;
		self::$tracks[ $new ] = array( 'definition' => $definition, 'state' => 'draft', 'log' => array(), 'published' => null );

		return $new;
	}
	public static $errors    = array();

	/**
	 * Whether `check()` also asks the real course-link rule (`WPCPM_Track_Definition::validate()`),
	 * as the real store does, for the checks that hold a handler to handing the rule the link.
	 *
	 * @var bool
	 */
	public static $course_rule = false;

	public static function check( $post_id, array $definition ) {
		if ( ! self::$course_rule ) {
			return self::$errors;
		}

		$course = array_filter(
			WPCPM_Track_Definition::validate( $definition ),
			static function ( $error ) {
				return 'course_url' === $error['code'];
			}
		);

		return array_merge( self::$errors, array_values( $course ) );
	}

	/**
	 * As the real one: nothing is refused but what a check sets, which is how a check makes the
	 * store refuse a save, as the real one does when WordPress refuses the write.
	 *
	 * @var WP_Error|null
	 */
	public static $refuse_save = null;

	public static function save( $post_id, array $definition ) {
		if ( self::$refuse_save instanceof WP_Error ) {
			return self::$refuse_save;
		}

		self::$saved[ (int) $post_id ] = $definition;
		self::$tracks[ $post_id ]['definition'] = $definition;
		self::$tracks[ $post_id ]['stamp']      = array( 'id' => 'stamp-' . ( ++self::$clock ), 'at' => self::$clock, 'by' => (int) ( $GLOBALS['saver'] ?? 5 ) );

		return (int) $post_id;
	}
}

/** The runtime stores, for what the last compile left out, and which tracks run from their definitions. */
class WPCPM_Tracks {
	const OPT_TRACKS = 'wpcpm_tracks';

	/** Status => compiled row, as the real `live()` answers; none unless a check sets some. */
	public static $live = array();

	public static function live() {
		return self::$live;
	}

	/**
	 * The four original tracks' pairs, which `validate()` reads, taken from the seed files the real
	 * map is held to (bin/test-tracks.php), so the two cannot drift apart.
	 */
	public static function reserved_key( $status ) {
		static $pairs = null;

		if ( null === $pairs ) {
			$pairs = array();

			foreach ( glob( __DIR__ . '/../includes/tracks/seeds/*.json' ) as $file ) {
				$seed                     = json_decode( (string) file_get_contents( $file ), true );
				$pairs[ $seed['status'] ] = $seed['key'];
			}
		}

		return $pairs[ trim( (string) $status ) ] ?? '';
	}

	public static function is_reserved( $status ) {
		return '' !== self::reserved_key( $status );
	}
}

/** The calendar module, which owns the sheet that dresses the Student Report Card. */
class WPCPM_Call_Calendar {
	const STYLE = 'wpcpm-call-calendar';

	public static $registered = 0;

	public static function register_assets() { ++self::$registered; }
}

/** The report form, stood in: what the preview handed it, the course and the partnership line too, and a marker where it drew. */
class WPCPM_Student_Report_Form {
	public static $previewed = array();
	public static $courses   = array();
	public static $partners  = array();

	public static function render_preview( array $fields, $course = '', $partners = '' ) {
		self::$previewed[] = array_keys( $fields );
		self::$courses[]   = $course;
		self::$partners[]  = $partners;
		echo '<div class="wpcpm-report__body wpcpm-report__body--preview">' . count( $fields ) . ' fields' . $partners . '</div>';
	}
}

/**
 * The partners, stood in: the real class resolves them from the sponsors store and the tier ladder,
 * which this suite does not load; bin/test-track-partners.php holds the real one to both. Four
 * globals answer here: the sponsors a track may name today, the other sponsors the store knows,
 * whether the tiers' switch is on, and the partners each published track names. The line names the
 * keys it draws, so a check can see whose partners were drawn.
 */
class WPCPM_Track_Partners {
	const FIELD = 'wpcpm_sponsors';

	/** Every render_line() call: the track's key, and the keys it was handed, null for none. */
	public static $asked = array();

	public static function eligible( $today = '' ) {
		return $GLOBALS['partners_eligible'];
	}

	// As the real one: the eligible sponsors, then every stored key they lack, each with its note.
	public static function choices( array $stored, $today = '' ) {
		$choices = array();

		foreach ( self::eligible() as $record => $name ) {
			$choices[ $record ] = array( 'label' => $name, 'note' => '' );
		}

		foreach ( $stored as $record ) {
			$record = (string) $record;

			if ( isset( $choices[ $record ] ) ) {
				continue;
			}

			$known              = isset( $GLOBALS['partners_known'][ $record ] );
			$choices[ $record ] = array(
				'label' => $known ? $GLOBALS['partners_known'][ $record ] : $record,
				'note'  => $known ? 'no longer a Partner' : 'unknown sponsor',
			);
		}

		return $choices;
	}

	// As the real one: nothing while the tiers' switch is off, else the keys it is handed, or the
	// published track's when it is handed none.
	public static function render_line( $key, $today = '', $keys = null ) {
		self::$asked[] = array( (string) $key, $keys );

		if ( empty( $GLOBALS['partners_live'] ) ) {
			return '';
		}

		$keys = null === $keys ? ( $GLOBALS['partners_published'][ (string) $key ] ?? array() ) : $keys;

		return array() === $keys ? '' : '<div class="wpcpm-student__partners">' . implode( ' ', $keys ) . '</div>';
	}
}

$GLOBALS['partners_eligible']  = array();
$GLOBALS['partners_known']     = array();
$GLOBALS['partners_live']      = false;
$GLOBALS['partners_published'] = array();

/** The students sync, for how many people are on a track now. */
class WPCPM_Students_Sync {
	public static $counts = array();

	public static function count_on_status( $status ) {
		return (int) ( self::$counts[ $status ] ?? 0 );
	}
}

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage_program';
}

/** The Emails pages: where an email's own page is. */
class WPCPM_Emails_View {
	public static function shown() {
		return true;
	}

	public static function url( $page = '', $id = '' ) {
		return 'https://example.test/administrator-dashboard/?wpcpm_view=emails&wpcpm_emails_one=' . $id;
	}
}

/** The registry of emails: the text of one as it is sent now; null for none. Empty unless a check plants a text. */
class WPCPM_Mail_Templates {
	public static function text_of( $id ) {
		return $GLOBALS['mail_text'][ $id ] ?? null;
	}
}

class WPCPM_Flash {
	public static $set = array();

	/** How many times a page took its notice, so a refused page can be seen to take none (BUILDER-8). */
	public static $taken = 0;

	public static function set( $key, $value ) {
		self::$set[ $key ] = $value;
	}

	public static function take( $key ) {
		++self::$taken;

		return $GLOBALS['flash'] ?? array();
	}
}

// The real rules, not a stand-in: a stand-in for WPCPM_Track_Questions would let a handler pass
// against a rule the real class does not hold (T2c's stub-drift findings).
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-learn.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-palette.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-definition.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-diff.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-columns.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-questions.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-invites.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-tool.php';
require_once __DIR__ . '/stubs/cleaners.php';
require_once __DIR__ . '/../includes/class-wpcpm-typed-text.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-drawn.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-live.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-turn.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-names.php';
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-place.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-editor.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-certificate.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-certificate-press.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-editor-screen.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-builder-screen.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-history-screen.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-builder.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-tracks-view.php';
// The reader the editor's line asks whether the site keeps the record: the setting off in every block but its own.
// Run again by its own check with the reader not loaded: the screen then draws the setting's off words, whatever the
// setting holds, and that run prints the drawing and nothing else.
if ( in_array( 'without-people', array_slice( $argv, 1 ), true ) ) {
	list( $wp_flight, $wp_checklist )         = ps_fixture();
	$GLOBALS['users']                         = array( 7 => 'Ada Lovelace' );
	WPCPM_Settings::$values['people_on_site'] = true;
	WPCPM_Track_Builder_Screen::render_publish( array( 'track' => 12, 'label' => 'Marketing Track', 'state' => 'draft', 'preflight' => $wp_flight, 'checklist' => $wp_checklist, 'can_make' => true, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array(), 'key' => 'marketing' ) );
	exit( 0 );
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-people.php';

$fail  = 0;
$total = 0;

/**
 * One check.
 *
 * @param string $label    What is being checked.
 * @param mixed  $actual   What the code answered.
 * @param mixed  $expected What it should answer.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $total;
	++$total;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
		echo "FAIL $label\n  got:  " . str_replace( "\n", ' ', var_export( $actual, true ) ) . "\n  want: " . str_replace( "\n", ' ', var_export( $expected, true ) ) . "\n";
		return;
	}
	echo "ok $label\n";
}

echo "=== The tool itself ===\n";

$tool = new WPCPM_Track_Builder();
ck( 'it is a tool, so the Tools menu lists it', $tool instanceof WPCPM_Tool, true );
ck( 'with its own id and page', array( $tool->id(), $tool->page_slug() ), array( 'track-builder', 'wpcpm-tool-track-builder' ) );
ck( 'and it does not need Airtable to draw its list', $tool->is_ready(), true );

echo "\n=== The rows the list shows ===\n";

WPCPM_Track_Store::$tracks = array(
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => 'WordPress Credits Program 150h', 'course_url' => 'https://learn.wordpress.org/course/wordpress-credits/' ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => '150h' ),
	),
	12 => array(
		'definition' => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track', 'course_url' => '', 'questions' => array( 'B' => 2 ) ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	13 => array(
		'definition' => array( 'key' => 'marketing', 'status' => 'Marketing Track', 'label' => 'Marketing Track', 'course_url' => '', 'questions' => array( 'A' => 1 ) ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788100000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => 'marketing' ),
	),
);
WPCPM_Students_Sync::$counts = array( 'In Sensei' => 411, 'Marketing Track' => 0 );
$GLOBALS['opts']['wpcpm_tracks_skipped'] = array( 13 => array( 'column_reserved' ) );

$rows = WPCPM_Track_Builder::rows();

ck( 'one row per track, in post order', array_column( $rows, 'id' ), array( 11, 12, 13 ) );
ck( 'each carrying what the list prints',
    array( $rows[0]['label'], $rows[0]['status'], $rows[0]['key'], $rows[0]['state'], $rows[0]['students'] ),
    array( 'WordPress Credits Program 150h', 'In Sensei', '150h', 'published', 411 ) );
ck( 'who published it last, and when', array( $rows[0]['published_by'], $rows[0]['published_at'] ), array( 7, 1788000000 ) );
ck( 'a track the last compile left out says why', array( $rows[2]['skipped'], $rows[0]['skipped'] ), array( array( 'column_reserved' ), array() ) );

echo "\n=== The markup ===\n";

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => $rows, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$html = ob_get_clean();

ck( 'a row per track, and every name on the page', array( substr_count( $html, '<tr class="wpcpm-tracks__row' ), false !== strpos( $html, 'WordPress Credits Program 150h' ), false !== strpos( $html, 'Marketing Track' ) ), array( 3, true, true ) );
ck( 'the students on each track are shown', false !== strpos( $html, '411' ), true );
ck( 'a skipped track is shown as needing action, not left out quietly', false !== strpos( $html, 'wpcpm-tracks__skipped' ), true );
ck( 'Edit is offered on every row that has a URL, the four original tracks\' included', substr_count( $html, '>Edit</a>' ), 3 );
ck( 'and Duplicate on every row too', substr_count( $html, '>Duplicate</a>' ), 3 );

// One whole cell, counted rather than searched for piece by piece: the four links in the order the
// loop names them, each with its own query arg and one space between them. Checking them one at a
// time cannot see a link that lost its place or a separator that went missing (the final review
// of T3c).
ck( 'the four links of a row are drawn in the order the loop prints them, each carrying its own argument',
    substr_count( $html, '>Edit</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_duplicate=13">Duplicate</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_preview=13">Preview</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_history=13">History</a> ' ),
    1 );

// The screen prints values a Program Administrator typed into a track's own
// name, so a label is exactly where stored markup would surface if `esc_html()` were ever
// dropped. A row built by hand, not through `WPCPM_Track_Builder::rows()` or the three tracks
// above, so this proves what the screen does with a label and nothing about the earlier checks.
$escaped_row = array(
	'id'           => 21,
	'label'        => 'Marketing <b>Track</b>',
	'status'       => 'Marketing Track',
	'key'          => 'marketing',
	'course'       => '',
	'state'        => 'draft',
	'students'     => 0,
	'published_by' => 0,
	'published_at' => 0,
	'skipped'      => array(),
	'reserved'     => false,
);

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => array( $escaped_row ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$escaped_html = ob_get_clean();

ck( 'a label with markup in it reaches the page encoded, not raw',
    array( false !== strpos( $escaped_html, 'Marketing &lt;b&gt;Track&lt;/b&gt;' ), false !== strpos( $escaped_html, '<b>Track</b>' ) ),
    array( true, false ) );

echo "\n=== The tool's hooks and assets ===\n";

/**
 * Run a handler and say how it ended: a redirect, or the message it died with.
 *
 * A redirect's target is also kept, in `$GLOBALS['last_redirect']`, for a check that cares where
 * it landed rather than only that it happened.
 */
function outcome( callable $handler ) {
	try {
		$handler();
	} catch ( RedirectSignal $e ) {
		$GLOBALS['last_redirect'] = $e->getMessage();
		return 'redirect';
	} catch ( DieSignal $e ) {
		return 'die: ' . $e->getMessage();
	}

	return 'no outcome';
}

$tool = new WPCPM_Track_Builder();

$tool->boot();
ck( 'the handlers are on admin-post, Publish among them', in_array( 'admin_post_' . WPCPM_Track_Builder::ACTION_PUBLISH, $GLOBALS['hooks'], true ), true );
ck( 'and the assets are hooked to admin_enqueue_scripts', in_array( 'admin_enqueue_scripts', $GLOBALS['hooks'], true ), true );

$tool->enqueue_assets( 'wpcredits-program_page_wpcpm-tool-track-builder' );
ck( 'its stylesheet builds on the plugin\'s admin sheet, on its own screen, and the question list\'s script rides in the footer (T3a)', $GLOBALS['enqueued'], array( array( 'style', 'wpcpm-track-builder', array( 'wpcpm-admin' ) ), array( 'script', 'wpcpm-track-editor', array(), true ) ) );
$GLOBALS['enqueued'] = array();
$tool->enqueue_assets( 'wpcredits-program_page_wpcpm-settings' );
ck( 'and on no other', $GLOBALS['enqueued'], array() );

echo "\n=== The properties form ===\n";

// The properties edit what a track is; since T3a the form also carries what it asks, and every
// other track's columns for the sharing index, so the list under the properties is drawn from one
// read. Every track is edited here, the four original tracks included.
ck( 'the form offers the track properties, then its questions and every other track\'s columns',
    array_keys( WPCPM_Track_Builder::form( 13 ) ),
    array( 'id', 'revision', 'label', 'status', 'key', 'course_url', 'learn_course_id', 'hours_target', 'hue', 'sponsors', 'partner_choices', 'partners_narrative', 'questions', 'others', 'schema', 'locked', 'course', 'lessons', 'other_lessons', 'learn' ) );
ck( 'filled from the definition', array( WPCPM_Track_Builder::form( 13 )['label'], WPCPM_Track_Builder::form( 13 )['status'] ), array( 'Marketing Track', 'Marketing Track' ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$form = ob_get_clean();
ck( 'the form posts to the save action with a field per property',
    // By id, since T3a: each add form under the list has a `wpcpm_label` of its own, for the question's words.
    array( substr_count( $form, 'name="action" value="wpcpm_track_save"' ), substr_count( $form, 'id="wpcpm_label" name="wpcpm_label"' ), substr_count( $form, 'name="wpcpm_status"' ), substr_count( $form, 'name="wpcpm_key"' ), substr_count( $form, 'name="wpcpm_hours_target"' ) ),
    array( 1, 1, 1, 1, 1 ) );

// A refusal flashes what was typed, and the form has to prefer it over the stored value - the
// whole point of carrying `values` at all. The typed label carries a quote and a
// tag so this also proves the win is not shown raw.
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array( 'values' => array( 'label' => 'Renamed "Marketing" <b>Track</b>' ) ) ) );
$flashed = ob_get_clean();
ck( 'a flash value wins over the stored one, and reaches the page encoded',
    array( false !== strpos( $flashed, 'id="wpcpm_label" name="wpcpm_label" value="Renamed &quot;Marketing&quot; &lt;b&gt;Track&lt;/b&gt;"' ), false !== strpos( $flashed, '<b>Track</b>' ) ),
    array( true, false ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 11 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$original_page = ob_get_clean();

// What a person following Edit on one of the four original tracks sees: the properties form, each
// property in a box of its own, as on every track's page. The store keeps its status and key.
ck( 'one of the four original tracks is edited like any track, every property in a box of its own',
    array( substr_count( $original_page, 'name="action" value="wpcpm_track_save"' ), substr_count( $original_page, 'id="wpcpm_label" name="wpcpm_label"' ), substr_count( $original_page, 'name="wpcpm_hours_target"' ), false !== strpos( $original_page, 'form-table' ) ),
    array( 1, 1, 1, true ) );

// Track 13's definition carries no `hours_target` and an empty `course_url`. Posting the form's
// own output back unchanged must not invent the one or keep the other as a stored empty string: a
// blank field means the property is absent, not a value of zero or '' (an
// untouched Save was flipping a published track to "Unpublished changes" for a value nobody
// typed).
$form_before = WPCPM_Track_Builder::form( 13 );

$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$saved  = array();
WPCPM_Track_Store::$errors = array();
$_POST                     = array(
	'track'                 => 13,
	'wpcpm_label'           => $form_before['label'],
	'wpcpm_status'          => $form_before['status'],
	'wpcpm_key'             => $form_before['key'],
	'wpcpm_course_url'   => $form_before['course_url'],
	'wpcpm_hours_target' => $form_before['hours_target'],
	'wpcpm_hue'          => $form_before['hue'],
);

ck( 'an untouched save does not turn no target at all into a target of zero, or no course into an empty one',
    array( outcome( array( $tool, 'handle_save' ) ), array_key_exists( 'hours_target', WPCPM_Track_Store::$saved[13] ), array_key_exists( 'course_url', WPCPM_Track_Store::$saved[13] ) ),
    array( 'redirect', false, false ) );

$GLOBALS['nonce']           = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$saved   = array();
WPCPM_Track_Store::$errors  = array();
$_POST                      = array(
	'track'             => 13,
	'wpcpm_label'       => 'Marketing Track, renamed',
	'wpcpm_status'      => 'Marketing Track',
	'wpcpm_key'         => 'marketing',
	'wpcpm_course_url'  => 'https://learn.wordpress.org/course/marketing/',
	'wpcpm_hours_target' => '120',
	'wpcpm_hue'         => 'blue',
);

ck( 'a save writes the properties and leaves the questions alone',
    array( outcome( array( $tool, 'handle_save' ) ), WPCPM_Track_Store::$saved[13]['label'], WPCPM_Track_Store::$saved[13]['hours_target'], WPCPM_Track_Store::$saved[13]['key'], WPCPM_Track_Store::$saved[13]['questions'] ),
    array( 'redirect', 'Marketing Track, renamed', 120, 'marketing', array( 'A' => 1 ) ) );

WPCPM_Track_Store::$saved  = array();
WPCPM_Track_Store::$errors = array( array( 'code' => 'status_taken', 'message' => 'Another track already has this status.' ) );
ck( 'a definition the rules refuse is not stored, and the screen says what publishing would have said',
    array( outcome( array( $tool, 'handle_save' ) ), WPCPM_Track_Store::$saved, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ),
    array( 'redirect', array(), 'Another track already has this status.' ) );
ck( 'and what the person typed comes back with the refusal', WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['values']['label'], 'Marketing Track, renamed' );

WPCPM_Track_Store::$errors      = array();
WPCPM_Track_Store::$refuse_save = new WP_Error( 'db_update_error', 'Could not update post in the database.' );
$_POST['track']                 = 11;
ck( 'the store has the last word, whatever the screen offered: a save it refuses comes back in its own words, and nothing is stored',
    array( outcome( array( $tool, 'handle_save' ) ), WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], WPCPM_Track_Store::$saved ),
    array( 'redirect', 'error', 'Could not update post in the database.', array() ) );

WPCPM_Track_Store::$refuse_save = null;
$_POST                          = array();

echo "\n=== Duplicating a track ===\n";

// The three things a copy cannot share are what the form asks for; everything else, the questions
// above all, travels with it.
ck( 'the duplicate form names what the copy needs of its own, and what it is copying',
    WPCPM_Track_Builder::duplicate_form( 11 ),
    array( 'id' => 11, 'from' => 'WordPress Credits Program 150h', 'label' => 'WordPress Credits Program 150h copy', 'status' => '', 'key' => '' ) );

ob_start();
WPCPM_Track_Builder_Screen::render_duplicate( array( 'form' => WPCPM_Track_Builder::duplicate_form( 11 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$duplicate = ob_get_clean();
ck( 'and the form posts the three of them',
    array( substr_count( $duplicate, 'name="action" value="wpcpm_track_duplicate"' ), substr_count( $duplicate, 'name="wpcpm_label"' ), substr_count( $duplicate, 'name="wpcpm_status"' ), substr_count( $duplicate, 'name="wpcpm_key"' ) ),
    array( 1, 1, 1, 1 ) );
// The handler checks the status and the key, then creates, with no lock between, so two presses
// that overlap could both pass and make two copies: the form locks at its first press.
ck( 'and it locks at its first press, saying Copying while the copy is made',
    substr_count( $duplicate, '<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Copying">' ),
    1 );

$GLOBALS['nonce']             = WPCPM_Track_Builder::ACTION_DUPLICATE;
WPCPM_Track_Store::$duplicated = array();
WPCPM_Track_Store::$errors     = array( array( 'code' => 'status_taken', 'message' => 'Another track already has this status.' ) );
$_POST                         = array( 'track' => 11, 'wpcpm_label' => 'A Copy', 'wpcpm_status' => 'In Sensei', 'wpcpm_key' => 'copy' );

ck( 'a copy claiming a status another track holds is refused before anything is created',
    array( outcome( array( $tool, 'handle_duplicate' ) ), WPCPM_Track_Store::$duplicated, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ),
    array( 'redirect', array(), 'Another track already has this status.' ) );

WPCPM_Track_Store::$errors = array();
$_POST['wpcpm_status']     = 'Copied Track';
ck( 'and a copy with three of its own is created from the original, questions and all',
    array( outcome( array( $tool, 'handle_duplicate' ) ), WPCPM_Track_Store::$duplicated[0][0], WPCPM_Track_Store::$duplicated[0][1]['status'], WPCPM_Track_Store::$duplicated[0][1]['label'], WPCPM_Track_Store::$duplicated[0][1]['key'] ),
    array( 'redirect', 11, 'Copied Track', 'A Copy', 'copy' ) );

WPCPM_Track_Store::$duplicated = array();
$_POST                         = array( 'track' => 999 );

// A post that is not a track - somebody else's, or none at all - is the one guard between a
// request and a copy of a post it named but never held, so this is pinned on its own.
ck( 'a track id naming no track is refused before anything is created',
    array( outcome( array( $tool, 'handle_duplicate' ) ), WPCPM_Track_Store::$duplicated, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ),
    array( 'redirect', array(), array( 'status' => 'error', 'message' => 'That track does not exist.' ) ) );

$_POST = array();

echo "\n=== The publish screen ===\n";

WPCPM_Track_Publish::$flight = array(
	'refusals'    => array(),
	'warnings'    => array( array( 'code' => 'course_unreachable', 'column' => '', 'message' => 'The Learn course did not answer.' ) ),
	'columns'     => array( 'create' => array( 'Brand new' ), 'ready' => array( 'What you did' ) ),
	'choices'     => array( 'reports' => 'ok', 'students' => 'missing' ),
	'fields'      => array( 'now' => 120, 'after' => 121 ),
	'adds_status' => true,
	'ready'       => true,
	// The draft the preflight judged, as the real one hands it back: its name is the one a publish
	// that creates columns asks for (the final wave, item 15).
	'definition'  => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track, left behind', 'course_url' => '', 'questions' => array( 'B' => 2 ) ),
);
WPCPM_Track_Publish::$checklist = array(
	'automation' => array( 'label' => 'Add the status to the reports automation', 'detail' => 'Add "Marketing Track" to the condition.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
	'welcome'    => array( 'label' => 'Create the welcome email automation', 'detail' => 'Copy an existing one.', 'ticked' => true, 'by' => 7, 'at' => 1788000000 ),
	'choices'    => array( 'label' => 'Add the two Status choices', 'detail' => 'On both tables.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
);
$GLOBALS['users'] = array( 7 => 'Ada Lovelace' );

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'draft',
		'preflight' => WPCPM_Track_Publish::$flight,
		'checklist' => WPCPM_Track_Publish::$checklist,
		'can_make'  => true,
		'url'       => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder',
		'flash'     => array(),
	)
);
$screen = ob_get_clean();

ck( 'it names the track it is about', false !== strpos( $screen, 'Publishing Marketing Track' ), true );

ck( 'a warning is drawn as a warning, not as a refusal',
    array( false !== strpos( $screen, 'notice-warning' ), false !== strpos( $screen, 'notice-error' ) ), array( true, false ) );

ck( 'the column to create is named, so somebody could make it by hand',
    false !== strpos( $screen, '<code>Brand new</code>' ), true );

ck( 'and what the table would come to is said',
    false !== strpos( $screen, 'The table would hold 121 columns afterward.' ), true );

ck( 'every checklist item is drawn, with the one that is done marked',
    array( substr_count( $screen, 'wpcpm-tracks__item' ), substr_count( $screen, 'wpcpm-tracks__item--done' ) ), array( 4, 1 ) );

ck( 'a ticked item says who ticked it', false !== strpos( $screen, 'Ticked by Ada Lovelace' ), true );

// The site ticks the four original tracks' items itself, in nobody's name, when it publishes them.
$site_ticked                  = WPCPM_Track_Publish::$checklist;
$site_ticked['welcome']['by'] = 0;

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'draft',
		'preflight' => WPCPM_Track_Publish::$flight,
		'checklist' => $site_ticked,
		'can_make'  => true,
		'url'       => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder',
		'flash'     => array(),
	)
);
$site_screen = ob_get_clean();

ck( 'and a tick in nobody\'s name says the site itself ticked it, as History says of the site\'s own publish, not somebody',
    array( false !== strpos( $site_screen, 'Ticked by the site itself on ' ), false !== strpos( $site_screen, 'Ticked by somebody' ) ),
    array( true, false ) );

ck( 'an unticked one offers the tick and a ticked one offers the undo',
    array( substr_count( $screen, 'I have done this' ), substr_count( $screen, '>Undo</button>' ) ), array( 2, 1 ) );

ck( 'the tick carries the item as well as the track',
    false !== strpos( $screen, 'name="item" value="automation"' ), true );

ck( 'a draft that passes its preflight offers Publish, and neither of the live-track buttons',
    array(
        false !== strpos( $screen, 'Publish this track' ),
        false !== strpos( $screen, 'Check it against Airtable' ),
        false !== strpos( $screen, 'Take it off the live site' ),
    ),
    array( true, false, false ) );

// Finding 4 (final review): the preflight works out the Status choice's state on both tables
// and the screen showed only the near warning. The fixture above has reports => ok, students
// => missing, so both states must read differently, not the same "checklist item 3" line.
ck( 'the Status choice\'s state is shown for the table that has it and the one that does not',
    array(
        false !== strpos( $screen, 'Students Reports already has this choice.' ),
        false !== strpos( $screen, 'Students does not have this choice yet.' ),
    ),
    array( true, true ) );

// Finding 5 (final review): adds_status is computed and tested and nothing showed it. The
// fixture above has adds_status => true, for a track of somebody's own. Matched against the
// escaped form - esc_html() turns the apostrophe into &#039; and the quotes into &quot;, same
// as bin/test-institutions-screen.php already does for a string in this shape.
ck( 'publishing a track of one\'s own says it will add the status to the settings',
    false !== strpos( $screen, 'Publishing adds this track&#039;s status to &quot;Currently mentoring&quot; in Settings.' ), true );

$near_choices_flight            = WPCPM_Track_Publish::$flight;
$near_choices_flight['choices'] = array( 'reports' => 'near', 'students' => 'ok' );

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'draft',
		'preflight' => $near_choices_flight,
		'checklist' => WPCPM_Track_Publish::$checklist,
		'can_make'  => true,
		'url'       => '',
		'flash'     => array(),
	)
);
$near_screen = ob_get_clean();

ck( 'a choice that is nearly there reads as nearly there, not as either "has it" or "does not"',
    false !== strpos( $near_screen, 'Students Reports has a choice close to this one, but not an exact match.' ), true );

// A label with markup in it reaches the page encoded: the track's name is typed by a person.
ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing <b>Track</b>',
		'state'     => 'draft',
		'preflight' => WPCPM_Track_Publish::$flight,
		'checklist' => array(),
		'can_make'  => true,
		'url'       => '',
		'flash'     => array(),
	)
);
$escaped_screen = ob_get_clean();

ck( 'and a name with markup in it is encoded on the way out',
    array( false !== strpos( $escaped_screen, 'Marketing &lt;b&gt;Track&lt;/b&gt;' ), false !== strpos( $escaped_screen, '<b>Track</b>' ) ),
    array( true, false ) );

$refused_flight            = WPCPM_Track_Publish::$flight;
$refused_flight['ready']   = false;
$refused_flight['refusals'] = array( array( 'code' => 'column_computed', 'column' => 'Personal link', 'message' => 'Airtable works this column out for itself.' ) );

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'draft',
		'preflight' => $refused_flight,
		'checklist' => array(),
		'can_make'  => true,
		'url'       => '',
		'flash'     => array(),
	)
);
$refused_screen = ob_get_clean();

ck( 'a refused preflight says so and offers no Publish button at all',
    array( false !== strpos( $refused_screen, 'notice-error' ), false !== strpos( $refused_screen, '<code>Personal link</code>' ), false !== strpos( $refused_screen, 'Publish this track' ) ),
    array( true, true, false ) );

// The final wave, item 2: a refusal that stops the preflight before any column is judged (no
// definition, a trashed track, a base it could not read, a Students Reports table setting the
// schema does not name) answers `definition` null and no columns, as the real preflight's
// answer() writes it, and the screen went on to say "Every column this track writes to is already
// in the base." under the refusal. No column verdict is drawn then. A flight that judged its
// columns and found none to create keeps the verdict, and so does one without the key at all.
$early_screens = array();

foreach ( array( 'no_definition', 'track_trashed', 'schema_unreadable', 'reports_table_unknown' ) as $code ) {
	$early_flight = array(
		'refusals'    => array( array( 'code' => $code, 'column' => '', 'message' => 'Stopped at ' . $code . '.' ) ),
		'warnings'    => array(),
		'columns'     => array( 'create' => array(), 'ready' => array(), 'detail' => array() ),
		'choices'     => array( 'reports' => 'missing', 'students' => 'missing' ),
		'fields'      => array( 'now' => 0, 'after' => 0 ),
		'adds_status' => true,
		'ready'       => false,
		'definition'  => null,
	);

	ob_start();
	WPCPM_Track_Builder_Screen::render_publish( array( 'track' => 12, 'label' => 'Marketing Track', 'state' => 'draft', 'preflight' => $early_flight, 'checklist' => array(), 'can_make' => true, 'url' => '', 'flash' => array() ) );
	$early_html = ob_get_clean();

	$early_screens[ $code ] = array( false !== strpos( $early_html, 'Stopped at ' . $code . '.' ), false !== strpos( $early_html, 'Every column this track writes to is already in the base.' ), false !== strpos( $early_html, '<h3>Columns</h3>' ) );
}

ck( 'a refusal that stopped the preflight before any column was judged is drawn with no column verdict and no Columns heading under it',
    $early_screens,
    array_fill_keys( array( 'no_definition', 'track_trashed', 'schema_unreadable', 'reports_table_unknown' ), array( true, false, false ) ) );

$judged_none               = WPCPM_Track_Publish::$flight;
$judged_none['columns']    = array( 'create' => array(), 'ready' => array( 'What you did' ), 'detail' => array() );
$keyless_none              = $judged_none;
unset( $keyless_none['definition'] );
$verdicts                  = array();

foreach ( array( 'judged, nothing to create' => $judged_none, 'no definition key, as a stand-in' => $keyless_none ) as $case => $none_flight ) {
	ob_start();
	WPCPM_Track_Builder_Screen::render_publish( array( 'track' => 12, 'label' => 'Marketing Track', 'state' => 'draft', 'preflight' => $none_flight, 'checklist' => array(), 'can_make' => true, 'url' => '', 'flash' => array() ) );
	$verdicts[ $case ] = false !== strpos( ob_get_clean(), '<h3>Columns</h3><p>Every column this track writes to is already in the base.</p>' );
}

ck( 'while a preflight that judged its columns and found none to create still says so, as does one without the key',
    $verdicts, array( 'judged, nothing to create' => true, 'no definition key, as a stand-in' => true ) );

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'published',
		'preflight' => WPCPM_Track_Publish::$flight,
		'checklist' => array(),
		'can_make'  => false,
		'url'       => '',
		'flash'     => array(),
	)
);
$live_screen = ob_get_clean();

ck( 'a live track offers the check and the way off the live site, and not Publish',
    array(
        false !== strpos( $live_screen, 'Check it against Airtable' ),
        false !== strpos( $live_screen, 'Take it off the live site' ),
        false !== strpos( $live_screen, 'Publish this track' ),
    ),
    array( true, true, false ) );

ck( 'and with no schema token the columns are a list to make by hand',
    false !== strpos( $live_screen, 'no schema token is configured' ), true );

// A draft whose preflight is ready but has columns pending, on a site
// with no schema token, must not be handed a Publish button - `run()` can only refuse it with
// `wpcpm_track_columns_by_hand` - and the by-hand list it is offered instead has to carry enough
// (name, type, and a select's choices) that nobody has to guess.
$by_hand_flight            = WPCPM_Track_Publish::$flight;
$by_hand_flight['columns'] = array(
	'create' => array( 'Brand new', 'Favorite color' ),
	'ready'  => array( 'What you did' ),
	'detail' => array(
		'Brand new'      => array( 'type' => 'singleLineText' ),
		'Favorite color' => array(
			'type'    => 'singleSelect',
			'options' => array( 'choices' => array( array( 'name' => 'Red' ), array( 'name' => 'Green' ) ) ),
		),
	),
);

ob_start();
WPCPM_Track_Builder_Screen::render_publish(
	array(
		'track'     => 12,
		'label'     => 'Marketing Track',
		'state'     => 'draft',
		'preflight' => $by_hand_flight,
		'checklist' => array(),
		'can_make'  => false,
		'url'       => '',
		'flash'     => array(),
	)
);
$by_hand_screen = ob_get_clean();

ck( 'a draft with columns pending and no schema token is not offered Publish, which could only fail',
    array( false !== strpos( $by_hand_screen, 'Publish this track' ), false !== strpos( $by_hand_screen, 'no schema token is configured' ) ),
    array( false, true ) );

ck( 'the by-hand list gives the type beside the name',
    false !== strpos( $by_hand_screen, '<code>Brand new</code> - singleLineText' ), true );

ck( 'and a select column\'s choices too',
    false !== strpos( $by_hand_screen, '<code>Favorite color</code> - singleSelect (choices: Red, Green)' ), true );

echo "\n=== The publish handlers, and their guards ===\n";

$tool = new WPCPM_Track_Builder();

$GLOBALS['can_manage']        = false;
$GLOBALS['nonce']             = 'another-action';
WPCPM_Track_Publish::$ran      = array();
WPCPM_Track_Publish::$down     = array();
WPCPM_Track_Publish::$ticked   = array();
WPCPM_Track_Publish::$verified = array();
WPCPM_Track_Publish::$preflights = 0;
// The preflight above has a column to create, so Publish waits for the track's name, typed
// (PUBLISH-LEARN-3); the other four handlers ignore the field.
$_POST                         = array( 'track' => 12, 'item' => 'automation', 'wpcpm_confirm' => 'Designer Track, left behind', 'wpcpm_confirm_columns' => array( 'Brand new' ) );

// Decision 3.9: the capability is checked before the nonce. The nonce here is the wrong one, so
// a handler that read it first would die saying so instead.
foreach ( array( 'handle_publish', 'handle_unpublish', 'handle_verify', 'handle_tick', 'handle_untick' ) as $handler ) {
	ck( sprintf( '%s dies on the capability before it reads the nonce', $handler ),
	    outcome( array( $tool, $handler ) ), 'die: You do not have permission to manage the program.' );
}

// $verified belongs in this list too, or a handle_verify() that read before
// its guard would still pass every check here. So does the preflight Publish reads for the typed
// name: these presses carry the right name, so a handle_publish() that read the base before its
// guard would otherwise pass (PUBLISH-LEARN-3's fix round).
ck( 'and none of them did anything, the preflight not read either',
    array( WPCPM_Track_Publish::$ran, WPCPM_Track_Publish::$down, WPCPM_Track_Publish::$ticked, WPCPM_Track_Publish::$verified, WPCPM_Track_Publish::$preflights ),
    array( array(), array(), array(), array(), 0 ) );

$GLOBALS['can_manage'] = true;
$GLOBALS['nonce']      = WPCPM_Track_Builder::ACTION_PUBLISH;
WPCPM_Track_Publish::$answer = null;

ck( 'with both guards passed, Publish runs for the track that was posted',
    array( outcome( array( $tool, 'handle_publish' ) ), WPCPM_Track_Publish::$ran ), array( 'redirect', array( array( 12, 5 ) ) ) );

ck( 'and the flash says how many columns were created',
    false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], '1 column was created' ), true );

// The redirect target itself, not only that a redirect happened - four
// handlers deliberately carry `wpcpm_publish` so the notice lands back on this same screen.
ck( 'and lands back on the publish screen it was pressed from',
    false !== strpos( $GLOBALS['last_redirect'], 'wpcpm_publish=12' ), true );

// handle_publish()'s error path.
WPCPM_Track_Publish::$answer = new WP_Error( 'wpcpm_track_columns_by_hand', 'This track needs columns the base does not have, and no schema token is configured.' );

ck( 'a publish the store refuses comes back as the error it is',
    array( outcome( array( $tool, 'handle_publish' ) ), WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ),
    array( 'redirect', array( 'status' => 'error', 'message' => 'This track needs columns the base does not have, and no schema token is configured.' ) ) );

// The "nothing had to be created" case, the 0 === $made branch.
WPCPM_Track_Publish::$answer = array( 'created' => array(), 'published' => true );

ck( 'and a run with nothing pending says so, not a count of columns it did not make',
    array( outcome( array( $tool, 'handle_publish' ) ), WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ),
    array( 'redirect', 'The track is live. Nothing had to be created in Airtable: every column was already there.' ) );

$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_UNPUBLISH;
WPCPM_Track_Publish::$answer = new WP_Error( 'wpcpm_track_in_use', '3 students are on this track in Airtable.' );
// A track of somebody's own, which take_down() keeps while students hold its status.
$_POST['track'] = 13;

ck( 'a refused unpublish comes back as the error it is, in the store\'s own words',
    array( outcome( array( $tool, 'handle_unpublish' ) ), WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ),
    array( 'redirect', array( 'status' => 'error', 'message' => '3 students are on this track in Airtable.' ) ) );

$_POST['track'] = 12;

$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_TICK;
WPCPM_Track_Publish::$answer = null;
WPCPM_Track_Publish::$ticked = array();

ck( 'a tick names the item it was pressed for',
    array( outcome( array( $tool, 'handle_tick' ) ), WPCPM_Track_Publish::$ticked ), array( 'redirect', array( array( 'tick', 12, 'automation' ) ) ) );

ck( 'and it too lands back on the publish screen',
    false !== strpos( $GLOBALS['last_redirect'], 'wpcpm_publish=12' ), true );

// handle_untick()'s effect, beyond its capability guard.
$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_UNTICK;
WPCPM_Track_Publish::$answer = null;
WPCPM_Track_Publish::$ticked = array();

ck( 'and untick names the item it was pressed for too',
    array( outcome( array( $tool, 'handle_untick' ) ), WPCPM_Track_Publish::$ticked ), array( 'redirect', array( array( 'untick', 12, 'automation' ) ) ) );

ck( 'landing back on the publish screen as well',
    false !== strpos( $GLOBALS['last_redirect'], 'wpcpm_publish=12' ), true );

$GLOBALS['nonce']              = WPCPM_Track_Builder::ACTION_VERIFY;
WPCPM_Track_Publish::$answer   = array( 'columns' => array( 'missing' => array( 'Brand new' ), 'wrong' => array() ), 'choices' => array( 'reports' => 'ok', 'students' => 'ok' ) );

WPCPM_Flash::$set = array();
$verify_outcome   = outcome( array( $tool, 'handle_verify' ) );

// A column renamed in the base takes its answers with it, and the form keeps writing into a name
// nothing reads, so the one thing this notice must do is name the column (7.4).
ck( 'a verify that finds a column gone names it, as an error',
    array( $verify_outcome, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'], false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'Brand new' ) ),
    array( 'redirect', 'error', true ) );

ck( 'and lands back on the publish screen',
    false !== strpos( $GLOBALS['last_redirect'], 'wpcpm_publish=12' ), true );

// verified()'s choices branch: the notice it returns now
// names the checklist item ("Add the two Status choices") rather than a number the screen, which
// draws an unordered list, never shows.
WPCPM_Flash::$set            = array();
WPCPM_Track_Publish::$answer = array( 'columns' => array( 'missing' => array(), 'wrong' => array() ), 'choices' => array( 'reports' => 'near', 'students' => 'ok' ) );
outcome( array( $tool, 'handle_verify' ) );

ck( 'and one where the columns are clean but the status choice is not names the checklist item, not a number the screen never shows',
    array( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ),
    array( 'error', 'The track\'s status is not a choice on both tables, so students on it are not synced. "Add the two Status choices" is the checklist item to do.' ) );

WPCPM_Flash::$set            = array();
WPCPM_Track_Publish::$answer = array( 'columns' => array( 'missing' => array(), 'wrong' => array() ), 'choices' => array( 'reports' => 'ok', 'students' => 'ok' ) );
outcome( array( $tool, 'handle_verify' ) );

ck( 'and one that finds everything in place says so',
    WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'], 'success' );

WPCPM_Track_Publish::$answer = null;
$_POST                       = array();



echo "\n=== The question editor: its handlers ===\n";

$editor = new WPCPM_Track_Editor();
$GLOBALS['hooks'] = array();
$editor->boot();

ck( 'the editor hooks its five handlers',
    $GLOBALS['hooks'],
    array( 'admin_post_wpcpm_question_add', 'admin_post_wpcpm_question_save', 'admin_post_wpcpm_question_move', 'admin_post_wpcpm_question_remove', 'admin_post_wpcpm_track_delete' ) );

/**
 * Press one of the editor's handlers and report what came of it.
 *
 * @param string $method The handler.
 * @param array  $post   What the form posted.
 * @return array `redirect`, `die` or `json`, and the detail.
 */
function press_editor( $method, array $post ) {
	global $editor;
	$_POST = $post;
	WPCPM_Flash::$set = array();

	try {
		$editor->$method();
	} catch ( RedirectSignal $e ) {
		return array( 'redirect', $e->getMessage(), WPCPM_Flash::$set['track-builder'] ?? array() );
	} catch ( DieSignal $e ) {
		return array( 'die', $e->getMessage() );
	} catch ( JsonSignal $e ) {
		return array( 'json', json_decode( $e->getMessage(), true ) );
	}

	return array( 'fell through' );
}

/** A track of three questions across two groups, a draft of somebody's own. */
function editable_track() {
	return array(
		'definition' => array(
			'schema_version' => 1,
			'key'            => 'marketing',
			'status'         => 'Marketing Track',
			'label'          => 'Marketing Track',
			'questions'      => array(
				'Hours'      => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'min' => 0, 'max' => 1000, 'step' => 1, 'airtable_type' => 'number' ),
				'Slack name' => array( 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding', 'airtable_type' => 'singleLineText' ),
				'Your blog'  => array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding', 'airtable_type' => 'url', 'learn_lesson_id' => 4242 ),
			),
		),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	);
}

WPCPM_Track_Store::$tracks = array(
	13 => editable_track(),
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number' ), 'Slack name' => array( 'type' => 'text' ) ) ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => '150h' ),
	),
);
WPCPM_Track_Store::$errors = array();
WPCPM_Track_Store::$saved  = array();

echo "\n--- capability first, then the nonce, on every handler ---\n";

foreach ( array( 'handle_add', 'handle_save', 'handle_move', 'handle_remove', 'handle_delete' ) as $handler ) {
	$GLOBALS['can_manage'] = false;
	$GLOBALS['nonce']      = '';
	$refused = press_editor( $handler, array( 'track' => 13 ) );
	$GLOBALS['can_manage'] = true;
	$nonce_refused = press_editor( $handler, array( 'track' => 13 ) );

	ck( "$handler refuses somebody without the capability before it looks at the nonce, and then a bad nonce",
	    array( $refused[0], $refused[1], $nonce_refused[0], $nonce_refused[1] ),
	    array( 'die', 'You do not have permission to manage the program.', 'die', 'the nonce was refused' ) );
}

echo "\n--- adding ---\n";

$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_ADD;
$added = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Company ', 'wpcpm_label' => 'Where you work', 'wpcpm_type' => 'text', 'wpcpm_group' => 'onboarding' ) );

ck( 'a new question lands after the last of its group, with its control, its words, its group and the Airtable type its control implies',
    array( array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), WPCPM_Track_Store::$saved[13]['questions']['Company '] ),
    array(
        array( 'Hours', 'Slack name', 'Your blog', 'Company ' ),
        array( 'type' => 'text', 'label' => 'Where you work', 'group' => 'onboarding', 'airtable_type' => 'singleLineText' ),
    ) );

ck( 'and the person is taken to the new question, its column name verbatim',
    array( $added[0], $added[1], $added[2]['status'] ),
    array( 'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13&wpcpm_question=Company%20', 'success' ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
$ampersand = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Practical: Duplicate & Explore + more', 'wpcpm_label' => 'Two things', 'wpcpm_type' => 'text', 'wpcpm_group' => 'project' ) );

ck( 'a column holding & and + reaches the redirect encoded, so it comes back as the same column',
    array( $ampersand[2]['status'], substr( $ampersand[1], -strlen( '&wpcpm_question=Practical%3A%20Duplicate%20%26%20Explore%20%2B%20more' ) ) ),
    array( 'success', '&wpcpm_question=Practical%3A%20Duplicate%20%26%20Explore%20%2B%20more' ) );

WPCPM_Track_Store::$saved = array();
$dup = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Hours', 'wpcpm_label' => 'Again', 'wpcpm_type' => 'number', 'wpcpm_group' => 'hours' ) );

// Under `question_values`, not `values`: `values` is what the track's own properties are drawn
// from, and a question's label arriving there renamed the track (the whole-branch review).
ck( 'a column the track already asks is refused, nothing saved, and what was typed comes back',
    array( $dup[2]['status'], $dup[2]['question_values']['column'], array_key_exists( 'values', $dup[2] ), WPCPM_Track_Store::$saved ),
    array( 'error', 'Hours', false, array() ) );

WPCPM_Track_Store::$errors = array( array( 'code' => 'column_reserved', 'message' => 'This column belongs to the syncs.' ) );
$reserved = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Status', 'wpcpm_label' => 'Your status', 'wpcpm_type' => 'text', 'wpcpm_group' => 'project' ) );
WPCPM_Track_Store::$errors = array();

ck( 'the store\'s own rules refuse through the same call the publish screen makes',
    array( $reserved[2]['status'], $reserved[2]['message'], WPCPM_Track_Store::$saved ),
    array( 'error', 'This column belongs to the syncs.', array() ) );

// The whole definition is checked, so the first refusal may name another question entirely. The
// key is `where`, the one `WPCPM_Track_Definition::validate()` writes and the one
// `WPCPM_Track_Publish::preflight()` reads; a refusal carrying `column` names nothing, because
// nothing writes that key (the final review of T3b).
WPCPM_Track_Store::$errors = array( array( 'code' => 'label_empty', 'where' => 'Slack name', 'message' => 'The question needs the words a student reads.' ) );
$named = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Status', 'wpcpm_label' => 'Your status', 'wpcpm_type' => 'text', 'wpcpm_group' => 'project' ) );

WPCPM_Track_Store::$errors = array( array( 'code' => 'label_empty', 'column' => 'Slack name', 'message' => 'The question needs the words a student reads.' ) );
$named_column = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Status', 'wpcpm_label' => 'Your status', 'wpcpm_type' => 'text', 'wpcpm_group' => 'project' ) );
WPCPM_Track_Store::$errors = array();

ck( 'a refusal names its column through `where`, so a rule another question tripped is not read as this one\'s, and `column` names nothing because nothing writes it',
    array( $named[2]['message'], $named_column[2]['message'] ),
    array( 'Slack name: The question needs the words a student reads.', 'The question needs the words a student reads.' ) );

$team = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Main Contribution Team', 'wpcpm_label' => 'Your team', 'wpcpm_type' => 'team', 'wpcpm_group' => 'project' ) );

ck( 'a team question takes the link type, which no other control may',
    array( $team[2]['status'], WPCPM_Track_Store::$saved[13]['questions']['Main Contribution Team']['airtable_type'] ?? 'not saved' ),
    array( 'success', 'multipleRecordLinks' ) );

// The Add form asks for the column, the words, the control and the group, and nothing else, so a
// question added from it must pass the real rule as it stands, for every control the form offers.
// A Number was refused for its missing limits and a select for its missing choices, every press,
// because the store stood in here answered nothing and the real one refused. Asked of the real
// `WPCPM_Track_Definition::validate()`, for every control `controls()` names, so an eleventh is
// checked the day it is added.
$about_own = array();

foreach ( array_keys( WPCPM_Track_Editor_Screen::controls() ) as $control ) {
	WPCPM_Track_Store::$tracks[13] = editable_track();
	WPCPM_Track_Store::$saved      = array();
	$own_column                    = 'team' === $control ? WPCPM_Track_Definition::TEAM_COLUMN : 'New ' . $control;

	$pressed = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => $own_column, 'wpcpm_label' => 'Words', 'wpcpm_type' => $control, 'wpcpm_group' => 'project' ) );
	$codes   = array();

	foreach ( WPCPM_Track_Definition::validate( WPCPM_Track_Store::$saved[13] ?? array( 'questions' => array() ) ) as $error ) {
		if ( ( $error['where'] ?? '' ) === $own_column ) {
			$codes[] = $error['code'];
		}
	}

	$about_own[ $control ] = array( $pressed[2]['status'] ?? 'no flash', isset( WPCPM_Track_Store::$saved[13]['questions'][ $own_column ] ), $codes );
}

ck( 'every control the Add form offers stores a question the real rule accepts, with no error about its column',
    $about_own,
    array_fill_keys( array_keys( WPCPM_Track_Editor_Screen::controls() ), array( 'success', true, array() ) ) );

$start_number  = defined( 'WPCPM_Track_Editor::START_NUMBER' ) ? constant( 'WPCPM_Track_Editor::START_NUMBER' ) : null;
$start_choices = defined( 'WPCPM_Track_Editor::START_CHOICES' ) ? constant( 'WPCPM_Track_Editor::START_CHOICES' ) : null;

ck( 'the starting values are the editor\'s two constants: a Number from 0 to 100 in steps of 1, whole numbers, and one choice, Choice 1',
    array( $start_number, $start_choices ),
    array( array( 'min' => 0, 'max' => 100, 'step' => 1 ), array( 'Choice 1' ) ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$number = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Pages read', 'wpcpm_label' => 'How many pages you read', 'wpcpm_type' => 'number', 'wpcpm_group' => 'project' ) );

ck( 'a Number added from the form is saved with exactly the starting limits, and the person is taken to it with a sentence saying what was put there',
    array( $number[0], $number[1], $number[2]['status'], $number[2]['message'], WPCPM_Track_Store::$saved[13]['questions']['Pages read'] ?? 'not saved' ),
    array(
        'redirect',
        'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13&wpcpm_question=Pages%20read',
        'success',
        'The question was added. It starts with a lowest value of 0, a highest value of 100 and a step of 1: set its limits, fill in what else it asks, then save it.',
        array( 'type' => 'number', 'label' => 'How many pages you read', 'group' => 'project', 'airtable_type' => 'number', 'min' => 0, 'max' => 100, 'step' => 1 ),
    ) );

ck( 'and the sentence is built from the constant, so it says what the question was given',
    is_array( $start_number ) ? $number[2]['message'] : 'no constant',
    is_array( $start_number ) ? sprintf( 'The question was added. It starts with a lowest value of %1$s, a highest value of %2$s and a step of %3$s: set its limits, fill in what else it asks, then save it.', $start_number['min'], $start_number['max'], $start_number['step'] ) : 'a constant' );

$number_page = question_screen( WPCPM_Track_Builder::question_form( 13, 'Pages read' ) );

ck( 'the just-added Number\'s own page shows the three starting values in its three boxes',
    array(
        substr_count( $number_page, 'id="wpcpm_min" name="wpcpm_min" value="0"' ),
        substr_count( $number_page, 'id="wpcpm_max" name="wpcpm_max" value="100"' ),
        substr_count( $number_page, 'id="wpcpm_step" name="wpcpm_step" value="1"' ),
    ),
    array( 1, 1, 1 ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$select = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Favourite block', 'wpcpm_label' => 'Your favourite block', 'wpcpm_type' => 'select', 'wpcpm_group' => 'project' ) );

ck( 'a choice question added from the form is saved with its one starting choice, and the sentence names it',
    array( $select[0], $select[1], $select[2]['status'], $select[2]['message'], WPCPM_Track_Store::$saved[13]['questions']['Favourite block'] ?? 'not saved' ),
    array(
        'redirect',
        'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13&wpcpm_question=Favourite%20block',
        'success',
        'The question was added. It starts with one choice, "Choice 1": write its choices, one a line, fill in what else it asks, then save it.',
        array( 'type' => 'select', 'label' => 'Your favourite block', 'group' => 'project', 'airtable_type' => 'singleSelect', 'options' => array( 'Choice 1' ) ),
    ) );

ck( 'and that sentence is built from the constant too',
    is_array( $start_choices ) ? $select[2]['message'] : 'no constant',
    is_array( $start_choices ) ? sprintf( 'The question was added. It starts with one choice, "%s": write its choices, one a line, fill in what else it asks, then save it.', $start_choices[0] ) : 'a constant' );

$select_page = question_screen( WPCPM_Track_Builder::question_form( 13, 'Favourite block' ) );

ck( 'the just-added choice question\'s own page shows Choice 1 in its choices box',
    substr_count( $select_page, 'name="wpcpm_options" rows="6" class="large-text code">Choice 1</textarea>' ),
    1 );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$plain_text = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Company', 'wpcpm_label' => 'Where you work', 'wpcpm_type' => 'text', 'wpcpm_group' => 'onboarding' ) );
$text_saved = WPCPM_Track_Store::$saved[13]['questions']['Company'] ?? array();

ck( 'a text question takes none of the starting values, and keeps today\'s sentence byte for byte',
    array( $plain_text[2]['status'], array_intersect_key( $text_saved, array_flip( array( 'min', 'max', 'step', 'options' ) ) ), $plain_text[2]['message'] ),
    array( 'success', array(), 'The question was added. Fill in what it asks, then save it.' ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();

echo "\n--- saving one question ---\n";

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_SAVE;

$saved = press_editor( 'handle_save', array(
	'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Your blog',
	'wpcpm_type' => 'url', 'wpcpm_label' => 'Your blog, if you have one', 'wpcpm_group' => 'onboarding',
	'wpcpm_help' => 'The address', 'wpcpm_lead' => 'About you', 'wpcpm_required' => '1', 'wpcpm_hide_from_institution' => '1',
	'wpcpm_row' => 'links', 'wpcpm_stack' => '1', 'wpcpm_one_answer' => '1', 'wpcpm_why' => 'Kept short',
	// The lesson is a box of the screen's own since T3c, posted like any other property (decision 32).
	'wpcpm_learn_lesson_id' => '4242',
) );

ck( 'every property the control owns is read, the flags only when ticked, and the lesson id from its box',
    WPCPM_Track_Store::$saved[13]['questions']['Your blog'],
    array( 'type' => 'url', 'label' => 'Your blog, if you have one', 'group' => 'onboarding', 'help' => 'The address', 'lead' => 'About you', 'why' => 'Kept short', 'row' => 'links', 'stack' => true, 'one_answer' => true, 'required' => true, 'hide_from_institution' => true, 'airtable_type' => 'url', 'learn_lesson_id' => 4242 ) );

ck( 'and the question keeps its place',
    array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), array( 'Hours', 'Slack name', 'Your blog' ) );

ck( 'a save returns to the track',
    array( $saved[0], $saved[1], $saved[2]['status'] ),
    array( 'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13', 'success' ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Hours', 'wpcpm_column' => 'Hours', 'wpcpm_type' => 'number', 'wpcpm_label' => 'Hours', 'wpcpm_group' => 'hours', 'wpcpm_min' => '0', 'wpcpm_max' => '100', 'wpcpm_step' => '0.5' ) );

ck( 'a number reads its bounds as numbers, a step with a point as a float',
    array( WPCPM_Track_Store::$saved[13]['questions']['Hours']['min'], WPCPM_Track_Store::$saved[13]['questions']['Hours']['max'], WPCPM_Track_Store::$saved[13]['questions']['Hours']['step'] ),
    array( 0, 100, 0.5 ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'text', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding', 'wpcpm_maxlength' => '100' ) );

ck( 'text reads its length limit as a whole number',
    WPCPM_Track_Store::$saved[13]['questions']['Slack name']['maxlength'], 100 );

WPCPM_Track_Store::$tracks[13] = editable_track();
press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Your blog', 'wpcpm_type' => 'select', 'wpcpm_label' => 'Your blog', 'wpcpm_group' => 'onboarding', 'wpcpm_options' => " Yes \r\n\r\nNo\n" ) );

ck( 'a select reads its choices one a line, trimmed, blank lines dropped, and the control change moves the Airtable type with it',
    array( WPCPM_Track_Store::$saved[13]['questions']['Your blog']['options'], WPCPM_Track_Store::$saved[13]['questions']['Your blog']['airtable_type'] ),
    array( array( 'Yes', 'No' ), 'singleSelect' ) );

echo "\n--- renaming a column ---\n";

WPCPM_Track_Store::$tracks[13] = editable_track();
$renamed = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Your website', 'wpcpm_type' => 'url', 'wpcpm_label' => 'Your blog', 'wpcpm_group' => 'onboarding' ) );

ck( 'a question never published may take another column, and keeps its place',
    array( $renamed[2]['status'], array_keys( WPCPM_Track_Store::$saved[13]['questions'] ) ),
    array( 'success', array( 'Hours', 'Slack name', 'Your website' ) ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$onto = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Hours', 'wpcpm_type' => 'url', 'wpcpm_label' => 'Your blog', 'wpcpm_group' => 'onboarding' ) );

ck( 'renaming onto another question is refused, back on the question with what was typed',
    array( $onto[2]['status'], $onto[1], WPCPM_Track_Store::$saved ),
    array( 'error', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13&wpcpm_question=Your%20blog', array() ) );

echo "\n--- forking a shared column ---\n";

// Slack name is shared with the 150-hour Track: rewording keeps it, a control change forks it.
WPCPM_Track_Store::$tracks[13] = editable_track();
$reworded = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'text', 'wpcpm_label' => 'Your name in Slack', 'wpcpm_group' => 'onboarding' ) );

ck( 'rewording a shared question keeps its column',
    array( $reworded[2]['status'], array_keys( WPCPM_Track_Store::$saved[13]['questions'] ) ),
    array( 'success', array( 'Hours', 'Slack name', 'Your blog' ) ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
$forked = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'textarea', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding' ) );

ck( 'changing the control of a shared question gives it a column of its own, named after the track, in the same place',
    array( array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), WPCPM_Track_Store::$saved[13]['questions']['Slack name - marketing']['airtable_type'] ),
    array( array( 'Hours', 'Slack name - marketing', 'Your blog' ), 'multilineText' ) );

ck( 'and the message says so, naming the new column',
    array( $forked[2]['status'], false !== strpos( $forked[2]['message'], 'Slack name - marketing' ) ),
    array( 'success', true ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name - marketing'] = array( 'type' => 'text', 'label' => 'Taken', 'group' => 'onboarding' );
WPCPM_Track_Store::$saved = array();
$collision = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'textarea', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding' ) );

ck( 'a fork whose name the track already uses is refused rather than overwriting it',
    array( $collision[2]['status'], WPCPM_Track_Store::$saved ), array( 'error', array() ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
$alone = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Your blog', 'wpcpm_type' => 'textarea', 'wpcpm_label' => 'Your blog', 'wpcpm_group' => 'onboarding' ) );

ck( 'a question no other track shares just changes its control',
    array( $alone[2]['status'], array_keys( WPCPM_Track_Store::$saved[13]['questions'] ) ),
    array( 'success', array( 'Hours', 'Slack name', 'Your blog' ) ) );

echo "\n--- a published question is fixed ---\n";

WPCPM_Track_Store::$tracks[13]              = editable_track();
WPCPM_Track_Store::$tracks[13]['state']     = 'published';
WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Hours' => array(), 'Slack name' => array() ) );
WPCPM_Track_Store::$saved = array();

$locked_rename = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack handle', 'wpcpm_type' => 'text', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding' ) );
$locked_fork   = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'textarea', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding' ) );

ck( 'a published question can neither take another column nor fork, and is told to remove and re-add instead',
    array( $locked_rename[2]['status'], $locked_fork[2]['status'], false !== strpos( $locked_fork[2]['message'], 'remove it and add a new question' ), WPCPM_Track_Store::$saved ),
    array( 'error', 'error', true, array() ) );

$locked_reword = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'text', 'wpcpm_label' => 'Your name in Slack', 'wpcpm_group' => 'onboarding' ) );

ck( 'but its wording may still change',
    array( $locked_reword[2]['status'], WPCPM_Track_Store::$saved[13]['questions']['Slack name']['label'] ),
    array( 'success', 'Your name in Slack' ) );

$unpublished_one = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_column' => 'Your site', 'wpcpm_type' => 'url', 'wpcpm_label' => 'Your blog', 'wpcpm_group' => 'onboarding' ) );

ck( 'and a question added since the last publish is still free to move column',
    array( $unpublished_one[2]['status'], array_key_exists( 'Your site', WPCPM_Track_Store::$saved[13]['questions'] ) ),
    array( 'success', true ) );

echo "\n--- moving ---\n";

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_MOVE;

$moved = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_direction' => 'up' ) );

ck( 'a move swaps within the group, saves, and comes back to the track',
    array( array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), $moved[0], $moved[2]['status'] ),
    array( array( 'Hours', 'Your blog', 'Slack name' ), 'redirect', 'success' ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$edge = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' ) );

ck( 'at the edge nothing is saved, and the page that asked in the background gets the order the store holds',
    array( WPCPM_Track_Store::$saved, $edge[0], $edge[1]['data']['order'] ),
    array( array(), 'json', array( 'Hours', 'Slack name', 'Your blog' ) ) );

$async = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' ) );

ck( 'a background move answers with the new order',
    $async[1]['data']['order'], array( 'Hours', 'Your blog', 'Slack name' ) );

// Without the script the flash is all a person reads, so it cannot say a row moved when the map
// came back unchanged (the whole-branch review).
WPCPM_Track_Store::$tracks[13] = editable_track();
WPCPM_Track_Store::$saved      = array();
$edge_page = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_direction' => 'up' ) );

ck( 'at the edge without the script the message says nothing moved, and still comes back as a success',
    array( $edge_page[0], $edge_page[2]['status'], $edge_page[2]['message'], WPCPM_Track_Store::$saved ),
    array( 'redirect', 'success', 'That question is already at the edge of its group, so nothing moved.', array() ) );

WPCPM_Track_Store::$tracks[13] = editable_track();
$moved_page = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_direction' => 'up' ) );

ck( 'and a move that did happen still says so',
    $moved_page[2]['message'], 'The question was moved.' );

echo "\n--- removing ---\n";

WPCPM_Track_Store::$tracks[13] = editable_track();
$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_REMOVE;
$removed = press_editor( 'handle_remove', array( 'track' => 13, 'wpcpm_question' => 'Slack name' ) );

ck( 'a removed question leaves the track, and the message says the column and its answers stay in Airtable',
    array( array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), false !== strpos( $removed[2]['message'], 'stay in Airtable' ) ),
    array( array( 'Hours', 'Your blog' ), true ) );

WPCPM_Track_Store::$saved = array();
$gone = press_editor( 'handle_remove', array( 'track' => 13, 'wpcpm_question' => 'Nothing here' ) );

ck( 'a question that is not on the track is refused and nothing is saved',
    array( $gone[2]['status'], WPCPM_Track_Store::$saved ), array( 'error', array() ) );

echo "\n--- deleting a track ---\n";

$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_DELETE;
WPCPM_Track_Store::$deleted = array();
$kept = press_editor( 'handle_delete', array( 'track' => 11 ) );

ck( 'a track that was ever published is refused by the store and kept',
    array( $kept[2]['status'], WPCPM_Track_Store::$deleted, isset( WPCPM_Track_Store::$tracks[11] ) ),
    array( 'error', array(), true ) );

$deleted = press_editor( 'handle_delete', array( 'track' => 13 ) );

ck( 'a draft never published is deleted, and the list says which one went',
    array( $deleted[2]['status'], WPCPM_Track_Store::$deleted, $deleted[1], false !== strpos( $deleted[2]['message'], 'Marketing Track was deleted' ) ),
    array( 'success', array( 13 ), 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', true ) );


echo "\n=== The question list under a track's properties ===\n";

WPCPM_Track_Store::$tracks = array(
	13 => editable_track(),
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ), 'Slack name' => array( 'type' => 'text', 'label' => 'Slack', 'group' => 'onboarding' ) ) ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => '150h' ),
	),
);
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name - marketing'] = array( 'type' => 'textarea', 'label' => 'Your Slack name, at length', 'group' => 'onboarding' );

$form = WPCPM_Track_Builder::form( 13 );

ck( 'form() carries the questions in order and every other track\'s columns',
    array( array_keys( $form['questions'] ), array_column( $form['others'], 'label' ) ),
    array( array( 'Hours', 'Slack name', 'Your blog', 'Slack name - marketing' ), array( '150-hour Track' ) ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$list = ob_get_clean();

ck( 'the four groups are drawn in the order the Student Report Card uses, each with its heading',
    array_map( function ( $m ) { return $m; }, preg_match_all( '/<h3>([^<]+)<\/h3>/', $list, $m ) ? $m[1] : array() ),
    array( 'Total hours', 'Onboarding', 'Project', 'Wrap-up' ) );

ck( 'a group with nothing in it says so, and still offers Add',
    array( substr_count( $list, 'No questions in this group.' ), substr_count( $list, 'name="wpcpm_group" value="wrapup"' ) ),
    array( 2, 1 ) );

preg_match_all( '/<tr class="wpcpm-question" id="wpcpm-question-[a-f0-9]{32}" data-wpcpm-column="([^"]*)" data-wpcpm-group="([^"]*)">/', $list, $rows_found );

ck( 'each row carries its column verbatim and its group, in page order',
    array( $rows_found[1], $rows_found[2] ),
    array( array( 'Hours', 'Slack name', 'Your blog', 'Slack name - marketing' ), array( 'hours', 'onboarding', 'onboarding', 'onboarding' ) ) );

ck( 'the words, the column as code, and the control by its name',
    array(
        false !== strpos( $list, '<strong>Your Slack name</strong><code class="wpcpm-question__column">Slack name</code>' ),
        substr_count( $list, '<td>Text, one line</td>' ),
        substr_count( $list, '<td>Web address</td>' ),
    ),
    array( true, 1, 1 ) );

ck( 'a column another track writes says so, naming it, and a fork says what it came from',
    array(
        substr_count( $list, 'Shared with 150-hour Track. Rewording keeps the column' ),
        false !== strpos( $list, 'A column of this track&#039;s own, forked from Slack name.' ),
        false === strpos( $list, 'Shared with' . ' ' . 'Marketing' ),
    ),
    array( 2, true, true ) );

ck( 'each row offers Edit by column name, two arrows in a background-ready form, and Remove behind a confirmation that says what stays in Airtable',
    array(
        substr_count( $list, 'wpcpm_question=Slack%20name%20-%20marketing">Edit</a>' ),
        substr_count( $list, 'class="wpcpm-question__mover" data-wpcpm-refused="The move was not saved. The question is back where it was."' ),
        substr_count( $list, 'name="wpcpm_direction" value="up"' ),
        substr_count( $list, 'name="wpcpm_direction" value="down"' ),
        substr_count( $list, 'data-wpcpm-confirm="Remove this question from the track? Its column, and whatever students wrote in it, stay in Airtable."' ),
    ),
    array( 1, 4, 4, 4, 4 ) );

// Three add forms, not four: this track holds the Hours question, and Total hours holds it alone,
// so that group's Add form is not drawn (TRACKS-3, follow-up; its own section below).
ck( 'every form carries its own nonce and action',
    array(
        substr_count( $list, 'name="_wpnonce" value="wpcpm_question_move"' ),
        substr_count( $list, 'name="_wpnonce" value="wpcpm_question_remove"' ),
        substr_count( $list, 'name="_wpnonce" value="wpcpm_question_add"' ),
        substr_count( $list, 'name="action" value="wpcpm_question_add"' ),
    ),
    array( 4, 4, 3, 3 ) );

ck( 'the add form asks for the column, the words and one of the ten controls, and knows its group',
    array(
        substr_count( $list, 'name="wpcpm_column"' ),
        substr_count( $list, 'id="wpcpm_add_label_' ),
        substr_count( $list, '<select id="wpcpm_add_type_project" name="wpcpm_type">' ),
        substr_count( $list, '<option value="team">Contribution team</option>' ),
    ),
    array( 3, 3, 1, 3 ) );

ck( 'the list sits after the properties form, not inside it',
    strpos( $list, '<div class="wpcpm-questions">' ) > strpos( $list, 'Save the track' ), true );

// A refused Add lands here, on the track's own screen. What it carries belongs to the add form and
// to nothing else: a question's label in the track's Name box was renaming the track on the next
// press (the whole-branch review).
ob_start();
WPCPM_Track_Builder_Screen::render_form( array(
	'form'  => $form,
	'url'   => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder',
	'flash' => array( 'status' => 'error', 'message' => 'This column belongs to the syncs.', 'question_values' => array( 'column' => 'Status', 'label' => 'Your "status"', 'type' => 'select', 'group' => 'project' ) ),
) );
$refused_add = ob_get_clean();

ck( 'a refused Add leaves the track\'s name alone, fills its own group\'s boxes again encoded, and leaves the other groups\' empty',
    array(
        false !== strpos( $refused_add, 'id="wpcpm_label" name="wpcpm_label" value="Marketing Track"' ),
        false !== strpos( $refused_add, 'id="wpcpm_add_column_project" name="wpcpm_column" value="Status"' ),
        false !== strpos( $refused_add, 'id="wpcpm_add_label_project" name="wpcpm_label" value="Your &quot;status&quot;"' ),
        substr_count( $refused_add, '<option value="select" selected="selected">One choice of several</option>' ),
        false !== strpos( $refused_add, 'id="wpcpm_add_column_wrapup" name="wpcpm_column" value=""' ),
        substr_count( $refused_add, 'selected="selected"' ),
    ),
    array( true, true, true, 1, true, 1 ) );

// The lock reaches the row as well: a published question cannot fork, so its notice stops at who
// shares the column (the whole-branch review, against decision 23).
WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Slack name' => array() ) );
$locked_form = WPCPM_Track_Builder::form( 13 );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $locked_form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$locked_list = ob_get_clean();
WPCPM_Track_Store::$tracks[13]['published'] = null;

ck( 'form() carries the published copy\'s columns, and a published question\'s row says who shares it and stops, while an unpublished one still offers the fork',
    array(
        $locked_form['locked'],
        substr_count( $locked_list, 'Shared with 150-hour Track.' ),
        substr_count( $locked_list, 'Shared with 150-hour Track. Rewording keeps the column' ),
        substr_count( $list, 'Shared with 150-hour Track. Rewording keeps the column' ),
    ),
    array( array( 'Slack name' ), 2, 1, 2 ) );

ck( 'and a track never published locks nothing',
    WPCPM_Track_Builder::form( 13 )['locked'], array() );

$original_form = WPCPM_Track_Builder::form( 11 );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $original_form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$original_list = ob_get_clean();

ck( 'one of the four original tracks lists its questions as every track does: Edit and the arrows on each, and Add under every group but Total hours, which holds Hours',
    array(
        substr_count( $original_list, 'class="wpcpm-question"' ),
        substr_count( $original_list, 'Edit</a>' ),
        substr_count( $original_list, 'wpcpm-question__mover' ),
        substr_count( $original_list, 'wpcpm-questions__add' ),
        false !== strpos( $original_list, 'cannot be edited here' ),
    ),
    array( 2, 2, 2, 3, false ) );

$GLOBALS['enqueued'] = array();
$tool->enqueue_assets( 'wpcredits-program_page_wpcpm-tool-track-builder' );

ck( 'the screen enqueues its stylesheet and the editor script, the script in the footer',
    $GLOBALS['enqueued'],
    array( array( 'style', 'wpcpm-track-builder', array( 'wpcpm-admin' ) ), array( 'script', 'wpcpm-track-editor', array(), true ) ) );


echo "\n=== One question on a screen of its own ===\n";

WPCPM_Track_Store::$tracks = array(
	13 => editable_track(),
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ), 'Slack name' => array( 'type' => 'text', 'label' => 'Slack', 'group' => 'onboarding' ) ) ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => '150h' ),
	),
);
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name - marketing'] = array( 'type' => 'textarea', 'label' => 'At length', 'group' => 'onboarding', 'mono' => true );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Company ']               = array( 'type' => 'text', 'label' => 'Where you work', 'group' => 'onboarding' );

$one = WPCPM_Track_Builder::question_form( 13, 'Slack name' );

ck( 'question_form() gathers the question, who else writes its column, and that nothing locks it',
    array( $one['track'], $one['label'], $one['key'], $one['column'], $one['question']['label'], array_column( $one['owners'], 'label' ), $one['forked_from'], $one['locked'] ),
    array( 13, 'Marketing Track', 'marketing', 'Slack name', 'Your Slack name', array( '150-hour Track' ), '', false ) );

ck( 'a fork names what it came from, and is shared with nobody',
    array( WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' )['forked_from'], WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' )['owners'] ),
    array( 'Slack name', array() ) );

ck( 'a column with a trailing space is found exactly, and the trimmed name is not',
    array( is_array( WPCPM_Track_Builder::question_form( 13, 'Company ' ) ), WPCPM_Track_Builder::question_form( 13, 'Company' ) ),
    array( true, null ) );

ck( 'a question that is not on the track, or a track that does not exist, is null',
    array( WPCPM_Track_Builder::question_form( 13, 'Nothing' ), WPCPM_Track_Builder::question_form( 404, 'Hours' ) ),
    array( null, null ) );

WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Slack name' => array() ) );

ck( 'a question in the published copy is locked, one added since is not',
    array( WPCPM_Track_Builder::question_form( 13, 'Slack name' )['locked'], WPCPM_Track_Builder::question_form( 13, 'Your blog' )['locked'] ),
    array( true, false ) );

WPCPM_Track_Store::$tracks[13]['published'] = null;

$_GET = array( 'wpcpm_track' => 13, 'wpcpm_question' => 'Slack name' );
ob_start();
$tool->render_admin_page();
$routed = ob_get_clean();
$_GET = array( 'wpcpm_track' => 13, 'wpcpm_question' => 'Nothing' );
ob_start();
$tool->render_admin_page();
$fallen = ob_get_clean();
$_GET = array();

ck( 'the screen routes to the question the URL names, and falls back to the track when it names none it has',
    array(
        false !== strpos( $routed, 'class="wpcpm-question-form"' ), false === strpos( $routed, 'Save the track' ),
        false === strpos( $fallen, 'class="wpcpm-question-form"' ), false !== strpos( $fallen, 'Save the track' ),
    ),
    array( true, true, true, true ) );

/**
 * Draw one question's screen.
 *
 * @param array $form  From `question_form()`.
 * @param array $flash What the last press left.
 * @return string
 */
function question_screen( $form, array $flash = array() ) {
	ob_start();
	WPCPM_Track_Editor_Screen::render_question( array( 'form' => $form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $flash ) );

	return ob_get_clean();
}

$screen = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );

ck( 'the way back names the track, and the form posts the save action for this question',
    array(
        false !== strpos( $screen, 'wpcpm_track=13">Back to Marketing Track</a>' ),
        substr_count( $screen, 'name="_wpnonce" value="wpcpm_question_save"' ),
        substr_count( $screen, 'name="action" value="wpcpm_question_save"' ),
        substr_count( $screen, '<input type="hidden" name="track" value="13" />' ),
        substr_count( $screen, '<input type="hidden" name="wpcpm_question" value="Slack name" />' ),
    ),
    array( true, 1, 1, 1, 1 ) );

ck( 'the column is a box and the control a select with the current one chosen, and the sharing notice sits beside them',
    array(
        false !== strpos( $screen, 'id="wpcpm_column" name="wpcpm_column" value="Slack name"' ),
        false !== strpos( $screen, '<option value="text" selected="selected">Text, one line</option>' ),
        substr_count( $screen, 'selected="selected"' ),
        false !== strpos( $screen, 'This column is shared with 150-hour Track.' ),
    ),
    array( true, true, 2, true ) );

ck( 'every property a question has is a row: words, group with its own chosen, help, lead, subheading, note, row, five flags and the developer note',
    array(
        false !== strpos( $screen, 'id="wpcpm_label" name="wpcpm_label" value="Your Slack name"' ),
        false !== strpos( $screen, '<option value="onboarding" selected="selected">Onboarding</option>' ),
        substr_count( $screen, 'name="wpcpm_help"' ) + substr_count( $screen, 'name="wpcpm_lead"' ) + substr_count( $screen, 'name="wpcpm_subgroup"' ) + substr_count( $screen, 'name="wpcpm_note"' ) + substr_count( $screen, 'name="wpcpm_row"' ) + substr_count( $screen, 'name="wpcpm_why"' ),
        substr_count( $screen, 'type="checkbox" id="wpcpm_stack"' ) + substr_count( $screen, 'type="checkbox" id="wpcpm_required"' ) + substr_count( $screen, 'type="checkbox" id="wpcpm_hide_from_institution"' ) + substr_count( $screen, 'type="checkbox" id="wpcpm_optional"' ) + substr_count( $screen, 'type="checkbox" id="wpcpm_one_answer"' ),
        substr_count( $screen, 'checked="checked"' ),
    ),
    array( true, true, 6, 5, 0 ) );

ck( 'the two that say what the student owes read as a sentence, and the one about a heading stands with the headings',
    array(
        false !== strpos( $screen, 'The student may leave it empty' ),
        false !== strpos( $screen, 'One answer is enough for the questions under this heading' ),
        strpos( $screen, 'name="wpcpm_subgroup"' ) < strpos( $screen, 'id="wpcpm_one_answer"' ) && strpos( $screen, 'id="wpcpm_one_answer"' ) < strpos( $screen, 'name="wpcpm_note"' ),
    ),
    array( true, true, true ) );

ck( 'a single-line text box offers its length limit and nothing another control owns',
    array( substr_count( $screen, 'name="wpcpm_maxlength"' ), substr_count( $screen, 'name="wpcpm_min"' ), substr_count( $screen, 'name="wpcpm_options"' ), substr_count( $screen, 'id="wpcpm_mono"' ), false !== strpos( $screen, 'Save the question' ) ),
    array( 1, 0, 0, 0, true ) );

$number = question_screen( WPCPM_Track_Builder::question_form( 13, 'Hours' ) );

ck( 'a number offers its bounds, filled from the question, and no length limit',
    array(
        false !== strpos( $number, 'id="wpcpm_min" name="wpcpm_min" value="0"' ),
        false !== strpos( $number, 'id="wpcpm_max" name="wpcpm_max" value="1000"' ),
        false !== strpos( $number, 'id="wpcpm_step" name="wpcpm_step" value="1"' ),
        substr_count( $number, 'name="wpcpm_maxlength"' ),
    ),
    array( true, true, true, 0 ) );

/**
 * The groups a question screen's Group select offers, in order.
 *
 * @param string $html The screen.
 * @return string[]
 */
function offered_groups( $html ) {
	if ( 1 !== preg_match( '#<select id="wpcpm_group" name="wpcpm_group">(.*?)</select>#s', $html, $select ) ) {
		return array();
	}

	preg_match_all( '#<option value="([^"]*)"#', $select[1], $options );

	return $options[1];
}

// TRACKS-3: the Student Report Card draws Total hours as the hours box, which holds Hours and
// nothing else, so the editor offers that group to the Hours question alone and nothing else to
// it; check() refuses the rest. What was typed decides, so a column renamed to or from Hours is
// offered the right groups on the screen its refusal brings back.
ck( 'the Hours question is offered Total hours alone, and every other question the three other groups',
    array( offered_groups( $number ), offered_groups( $screen ) ),
    array( array( 'hours' ), array( 'onboarding', 'project', 'wrapup' ) ) );

ck( 'and a column typed as Hours on a refused save is offered Total hours, as a column typed away from it is offered the rest',
    array(
        offered_groups( question_screen( WPCPM_Track_Builder::question_form( 13, 'Your blog' ), array( 'status' => 'error', 'message' => 'Refused.', 'question_values' => array( 'column' => 'Hours', 'type' => 'number', 'label' => 'Hours', 'group' => 'onboarding' ) ) ) ),
        offered_groups( question_screen( WPCPM_Track_Builder::question_form( 13, 'Hours' ), array( 'status' => 'error', 'message' => 'Refused.', 'question_values' => array( 'column' => 'Lab hours', 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ) ) ) ),
    ),
    array( array( 'hours' ), array( 'onboarding', 'project', 'wrapup' ) ) );

$mono = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' ) );

ck( 'a text area offers monospace, ticked when set, and says what it forked from',
    array( false !== strpos( $mono, 'type="checkbox" id="wpcpm_mono" name="wpcpm_mono" value="1" checked="checked"' ), false !== strpos( $mono, 'forked from Slack name.' ) ),
    array( true, true ) );

$typed = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Your blog' ),
	array( 'status' => 'error', 'message' => 'A select needs its choices.', 'question_values' => array( 'column' => 'Your blog', 'type' => 'select', 'label' => 'Your blog', 'group' => 'wrapup', 'options' => array( 'Yes', 'No & maybe' ) ) )
);

ck( 'after a refusal what was typed wins, box by box: the new control\'s rows are drawn, its choices one a line and encoded, the group as typed, and the refusal is shown',
    array(
        false !== strpos( $typed, '<option value="select" selected="selected">One choice of several</option>' ),
        false !== strpos( $typed, "<textarea id=\"wpcpm_options\" name=\"wpcpm_options\" rows=\"6\" class=\"large-text code\">Yes\nNo &amp; maybe</textarea>" ),
        false !== strpos( $typed, '<option value="wrapup" selected="selected">Wrap-up</option>' ),
        false !== strpos( $typed, '<div class="notice notice-error is-dismissible"><p>A select needs its choices.</p></div>' ),
    ),
    array( true, true, true, true ) );

WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['help']     = 'The address';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['required'] = true;

$cleared = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Your blog' ),
	array( 'status' => 'error', 'message' => 'A web address is not shaped like that.', 'question_values' => array( 'column' => 'Your blog', 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding' ) )
);

ck( 'a refusal redraws a cleared box empty and an unticked flag unticked, rather than restoring what was stored',
    array(
        false !== strpos( $cleared, 'id="wpcpm_help" name="wpcpm_help" value=""' ),
        substr_count( $cleared, 'id="wpcpm_required" name="wpcpm_required" value="1" checked="checked"' ),
    ),
    array( true, 0 ) );

unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['help'] );
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['required'] );

WPCPM_Track_Store::$tracks[13]['definition']['questions']['Personal email'] = array( 'type' => 'email', 'label' => 'An address of your own', 'group' => 'wrapup' );
$email = question_screen( WPCPM_Track_Builder::question_form( 13, 'Personal email' ) );

ck( 'an email question is always kept off the institution, so that box comes ticked',
    false !== strpos( $email, 'id="wpcpm_hide_from_institution" name="wpcpm_hide_from_institution" value="1" checked="checked"' ), true );

WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Slack name' => array() ) );
$locked = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );
WPCPM_Track_Store::$tracks[13]['published'] = null;

ck( 'a published question shows its column and control as text, posts them hidden, and says why they are fixed',
    array(
        substr_count( $locked, 'id="wpcpm_column"' ),
        substr_count( $locked, '<select id="wpcpm_type"' ),
        false !== strpos( $locked, '<input type="hidden" name="wpcpm_column" value="Slack name" />' ),
        false !== strpos( $locked, '<input type="hidden" name="wpcpm_type" value="text" />' ),
        false !== strpos( $locked, '<code>Slack name</code>' ),
        false !== strpos( $locked, 'remove it and add a new question with a column of its own' ),
        false !== strpos( $locked, 'id="wpcpm_label" name="wpcpm_label" value="Your Slack name"' ),
    ),
    array( 0, 0, true, true, true, true, true ) );

// The notices take the lock's side: `handle_save()` refuses the fork this one used to offer
// (decision 23, the whole-branch review), and the sentence at the top names the choices too.
ck( 'a published shared question names the tracks that share its column and promises no fork, and its locked sentence names the choices',
    array(
        false !== strpos( $locked, 'its column, its control and its choices are fixed' ),
        false !== strpos( $locked, 'This column is shared with 150-hour Track.' ),
        false !== strpos( $locked, 'Changing the control or the choices gives this track a column of its own' ),
    ),
    array( true, true, false ) );

ck( 'while an unpublished shared question still offers it',
    array(
        false !== strpos( $screen, 'Changing the control or the choices gives this track a column of its own' ),
        false !== strpos( $screen, 'its column, its control and its choices are fixed' ),
    ),
    array( true, false ) );

// A lock can be taken while this screen is open: publish the track in another tab, then save a
// control change. What comes back is the control the question has.
WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Slack name' => array() ) );
$raced = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Slack name' ),
	array( 'status' => 'error', 'message' => 'This question has been published, so its control and its choices are fixed.', 'question_values' => array( 'column' => 'Slack name', 'type' => 'textarea', 'label' => 'Your Slack name', 'group' => 'onboarding' ) )
);
WPCPM_Track_Store::$tracks[13]['published'] = null;

ck( 'a locked question posts and shows the control it has, not the one a refused press typed',
    array(
        false !== strpos( $raced, '<input type="hidden" name="wpcpm_type" value="text" />' ),
        false !== strpos( $raced, '<strong>Control</strong> Text, one line</p>' ),
        false !== strpos( $raced, 'Text, many lines' ),
    ),
    array( true, true, false ) );

// The choices of a published select are fixed too, so the box is posted but not editable: an empty
// list would be refused for having no choices, which is not what happened (the whole-branch review).
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Tool used'] = array( 'type' => 'select', 'label' => 'Which tool', 'group' => 'project', 'options' => array( 'MAAMP', 'Studio' ) );
WPCPM_Track_Store::$tracks[13]['published']                           = array( 'questions' => array( 'Tool used' => array() ) );
$locked_select = question_screen( WPCPM_Track_Builder::question_form( 13, 'Tool used' ) );
WPCPM_Track_Store::$tracks[13]['published'] = null;
$open_select = question_screen( WPCPM_Track_Builder::question_form( 13, 'Tool used' ) );
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Tool used'] );

ck( 'a published select still posts its choices, in a box that cannot be edited, and says why; an unpublished one is editable',
    array(
        false !== strpos( $locked_select, "<textarea id=\"wpcpm_options\" name=\"wpcpm_options\" rows=\"6\" class=\"large-text code\" readonly=\"readonly\">MAAMP\nStudio</textarea>" ),
        false !== strpos( $locked_select, 'The choices are fixed: this question has been published.' ),
        false !== strpos( $open_select, "<textarea id=\"wpcpm_options\" name=\"wpcpm_options\" rows=\"6\" class=\"large-text code\">MAAMP\nStudio</textarea>" ),
        false !== strpos( $open_select, 'A column that already exists in Airtable must offer every one of these' ),
    ),
    array( true, true, true, true ) );

$original_question = question_screen( WPCPM_Track_Builder::question_form( 11, 'Hours' ) );

ck( 'a question of one of the four original tracks is edited on a form of its own, as every track\'s is',
    array( substr_count( $original_question, 'name="action" value="wpcpm_question_save"' ), false !== strpos( $original_question, 'Duplicate the track to start one of your own' ) ),
    array( 1, false ) );


echo "\n=== Delete, on the list, for a track that was never published ===\n";

WPCPM_Track_Store::$tracks = array(
	21 => array(
		// An apostrophe as well as the quotes: esc_attr() encodes both, and a label with only
		// quotes would let a raw apostrophe pass for the right escape.
		'definition' => array( 'key' => 'never', 'status' => 'Never Track', 'label' => 'Sam\'s "Never" Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	22 => array(
		'definition' => array( 'key' => 'once', 'status' => 'Once Track', 'label' => 'Once Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'draft',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ), array( 'at' => 1788100000, 'by' => 7, 'did' => 'unpublish' ) ),
		'published'  => null,
	),
	23 => array(
		'definition' => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	// In publish status with no publish line in its log: published by hand, or a log that lost the
	// line. The store refuses to delete it all the same (TRACKS-1).
	24 => array(
		'definition' => array( 'key' => 'by-hand', 'status' => 'By Hand Track', 'label' => 'By Hand Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'published',
		'log'        => array(),
		'published'  => array( 'key' => 'by-hand' ),
	),
);
WPCPM_Students_Sync::$counts = array();
$GLOBALS['opts']['wpcpm_tracks_skipped'] = array();

$delete_rows = WPCPM_Track_Builder::rows();

ck( 'each row says whether the track was ever published, from its log rather than its state',
    array_column( $delete_rows, 'ever_published' ), array( false, true, false, false ) );

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => $delete_rows, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$delete_list = ob_get_clean();

// Where the store's `delete()` deletes, and nowhere else: a draft on one of the four original tracks'
// statuses that was never published is deleted like any draft, and beside a published original it is
// a stray that holds up that track's Save and Publish (TRACKS-1).
ck( 'Delete is drawn for every track never published, a draft on one of the four original tracks\' statuses included, and not for the one unpublished since',
    array(
        substr_count( $delete_list, 'class="wpcpm-tracks__delete"' ),
        substr_count( $delete_list, 'name="action" value="wpcpm_track_delete"' ),
        substr_count( $delete_list, 'name="_wpnonce" value="wpcpm_track_delete"' ),
        substr_count( $delete_list, '<input type="hidden" name="track" value="21" />' ),
        substr_count( $delete_list, '<input type="hidden" name="track" value="23" />' ),
        substr_count( $delete_list, '<input type="hidden" name="track" value="22" />' ),
    ),
    array( 2, 2, 2, 1, 1, 0 ) );

ck( 'nor for a track in publish status whose log has no publish line, which the store refuses all the same',
    substr_count( $delete_list, '<input type="hidden" name="track" value="24" />' ), 0 );

ck( 'its confirmation names the track, escaped for the attribute it sits in, and says what deleting means',
    false !== strpos( $delete_list, 'data-wpcpm-confirm="Delete Sam&#039;s &quot;Never&quot; Track? It was never published, so nothing in Airtable or on the live site refers to it. This cannot be undone."' ),
    true );


echo "\n=== The line above the list: what publishing would create, off the cached reading ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track(), 11 => array(
	'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ) ) ),
	'state'      => 'published',
	'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
	'published'  => array( 'key' => '150h' ),
) );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Main Contribution Team'] = array( 'type' => 'team', 'label' => 'Your team', 'group' => 'project' );

/** The base as the cached reading holds it: two of the track's columns exist, one of the right type. */
function cached_base( $age ) {
	return array(
		'age'    => $age,
		'schema' => array(
			'tblReports' => array(
				'name'    => 'Students Reports',
				'columns' => array(
					'Hours'      => array( 'type' => 'number', 'options' => array() ),
					'Slack name' => array( 'type' => 'singleLineText', 'options' => array() ),
				),
			),
		),
	);
}

WPCPM_Airtable::$cached = cached_base( 300 );
WPCPM_Airtable::$asked  = 0;
$line = WPCPM_Track_Builder::schema_line( WPCPM_Track_Store::$tracks[13]['definition'] );

ck( 'the columns the base lacks are the ones publishing would create, judged by the class the preflight uses, and the reading\'s age travels with them',
    $line, array( 'create' => array( 'Your blog' ), 'age' => 300 ) );

ck( 'a column no control can create is not counted: the preflight refuses it rather than creating it',
    in_array( 'Main Contribution Team', $line['create'], true ), false );

ck( 'form() carries the reading for a track of somebody\'s own, and asks the client once',
    array( WPCPM_Track_Builder::form( 13 )['schema'], WPCPM_Airtable::$asked ), array( $line, 2 ) );

WPCPM_Airtable::$asked = 0;

ck( 'and asks it for one of the four original tracks as for any track, once: here every column it writes is in the base',
    array( WPCPM_Track_Builder::form( 11 )['schema'], WPCPM_Airtable::$asked ), array( array( 'create' => array(), 'age' => 300 ), 1 ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$aged = ob_get_clean();

ck( 'the line says how many columns, how old the reading is, and that the publish screen reads afresh',
    false !== strpos( $aged, '<p class="wpcpm-questions__schema">Publishing will create 1 column in Airtable. <span class="wpcpm-questions__age">Read from Airtable 5 minutes ago; the publish screen reads it afresh.</span></p>' ),
    true );

ck( 'and the row of that column says so, once, on the right row',
    array( substr_count( $aged, 'Publishing will create this column in Airtable.' ), preg_match( '/data-wpcpm-column="Your blog"[^\n]*?Publishing will create this column/', $aged ) ),
    array( 1, 1 ) );

WPCPM_Airtable::$cached = cached_base( 12 );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$fresh_line = ob_get_clean();

ck( 'a reading under a minute old was read just now',
    false !== strpos( $fresh_line, 'Read from Airtable just now.' ), true );

unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog'], WPCPM_Track_Store::$tracks[13]['definition']['questions']['Main Contribution Team'] );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$nothing_new = ob_get_clean();

ck( 'a track whose columns all exist needs no new columns, and no row says otherwise',
    array( false !== strpos( $nothing_new, 'This track needs no new Airtable columns.' ), substr_count( $nothing_new, 'Publishing will create this column' ) ),
    array( true, 0 ) );

WPCPM_Airtable::$cached = null;
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$unread = ob_get_clean();

ck( 'when the base cannot be read the line is left off rather than guessed, and the list is still drawn',
    array( substr_count( $unread, 'wpcpm-questions__schema' ), substr_count( $unread, 'class="wpcpm-question"' ) ),
    array( 0, 2 ) );

// Once the site keeps the record a question needs no column: the editor makes no client and draws no line.
WPCPM_Airtable::$cached = cached_base( 12 );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog'] = array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding' );
WPCPM_Settings::$values['people_on_site'] = true;
WPCPM_Airtable::$made  = 0;
WPCPM_Airtable::$asked = 0;
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$site_editor = ob_get_clean();
unset( WPCPM_Settings::$values['people_on_site'] );
$GLOBALS['site_pictures']['track-editor'] = $site_editor;

ck( 'in site mode the editor makes no client and asks nothing, and neither "Publishing will create" nor "Read from Airtable" is drawn',
    array( WPCPM_Airtable::$made, WPCPM_Airtable::$asked, substr_count( $site_editor, 'wpcpm-questions__schema' ), substr_count( $site_editor, 'Publishing will create' ), substr_count( $site_editor, 'Read from Airtable' ), substr_count( $site_editor, 'class="wpcpm-question"' ) > 0 ),
    array( 0, 0, 0, 0, 0, true ) );

WPCPM_Settings::$values['people_on_site'] = true;
$site_line_answer                         = WPCPM_Track_Builder::schema_line( WPCPM_Track_Store::$tracks[13]['definition'] );
unset( WPCPM_Settings::$values['people_on_site'] );
ck( 'schema_line() in site mode answers nothing', $site_line_answer, array() );

WPCPM_Airtable::$made  = 0;
WPCPM_Airtable::$asked = 0;
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$off_editor = ob_get_clean();
ck( 'with the setting off the line is as before: one client, one reading, the count and the age',
    array( WPCPM_Airtable::$made, WPCPM_Airtable::$asked, false !== strpos( $off_editor, 'Publishing will create 1 column in Airtable. <span class="wpcpm-questions__age">Read from Airtable just now.</span>' ) ),
    array( 1, 1, true ) );
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog'] );


echo "\n=== Unpublishing returns to the publish screen ===\n";

WPCPM_Track_Store::$tracks   = array( 13 => editable_track() );
WPCPM_Track_Publish::$answer = null;
WPCPM_Track_Publish::$down   = array();
$GLOBALS['can_manage']       = true;
$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_UNPUBLISH;
$_POST                       = array( 'track' => 13 );
WPCPM_Flash::$set            = array();
$went = '';

try {
	$tool->handle_unpublish();
} catch ( RedirectSignal $e ) {
	$went = $e->getMessage();
}

ck( 'a track taken down comes back to its own publish screen, where the press came from, not to the list',
    array( $went, WPCPM_Track_Publish::$down, WPCPM_Flash::$set['track-builder']['status'] ?? '' ),
    array( 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_publish=13', array( array( 13, 5 ) ), 'success' ) );

WPCPM_Track_Publish::$answer = new WP_Error( 'wpcpm_track_in_use', 'Three students hold this status.' );
$went = '';

try {
	$tool->handle_unpublish();
} catch ( RedirectSignal $e ) {
	$went = $e->getMessage();
}

WPCPM_Track_Publish::$answer = null;

ck( 'and so does a refusal, with the reason',
    array( $went, WPCPM_Flash::$set['track-builder']['message'] ?? '' ),
    array( 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_publish=13', 'Three students hold this status.' ) );


echo "\n=== New track: a status, a key and a label, and an empty form (1.106.0) ===\n";

$GLOBALS['hooks'] = array();
$tool->boot();

ck( 'the handler is on admin-post', in_array( 'admin_post_' . WPCPM_Track_Builder::ACTION_NEW, $GLOBALS['hooks'], true ), true );

/**
 * Press the builder's New track handler.
 *
 * @param array $post What the form posted.
 * @return array `redirect` or `die`, the detail, and the flash.
 */
function press_new( array $post ) {
	global $tool;
	$_POST = $post;
	WPCPM_Flash::$set = array();

	try {
		$tool->handle_new();
	} catch ( RedirectSignal $e ) {
		return array( 'redirect', $e->getMessage(), WPCPM_Flash::$set['track-builder'] ?? array() );
	} catch ( DieSignal $e ) {
		return array( 'die', $e->getMessage() );
	}

	return array( 'fell through' );
}

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['hue'] = 'pink';
WPCPM_Track_Store::$errors  = array();
WPCPM_Track_Store::$created = array();

$GLOBALS['can_manage'] = false;
$GLOBALS['nonce']      = '';
$refused = press_new( array( 'wpcpm_label' => 'Blank Track' ) );
$GLOBALS['can_manage'] = true;
$nonce_refused = press_new( array( 'wpcpm_label' => 'Blank Track' ) );

ck( 'the capability is checked before the nonce, and then the nonce',
    array( $refused[0], $refused[1], $nonce_refused[0], $nonce_refused[1] ),
    array( 'die', 'You do not have permission to manage the program.', 'die', 'the nonce was refused' ) );

$GLOBALS['nonce'] = WPCPM_Track_Builder::ACTION_NEW;
$made = press_new( array( 'wpcpm_label' => ' Blank Track ', 'wpcpm_status' => 'Blank Track', 'wpcpm_key' => 'blank' ) );

ck( 'a new track is created from the three things it needs, with an empty form and the first hue no track holds',
    WPCPM_Track_Store::$created,
    array( array( 'schema_version' => 1, 'status' => 'Blank Track', 'key' => 'blank', 'label' => 'Blank Track', 'hue' => 'blue', 'questions' => array() ) ) );

ck( 'and the person lands on the new track\'s page, told there are no questions yet',
    array( $made[0], $made[1], $made[2]['status'], false !== strpos( $made[2]['message'], 'no questions yet' ) ),
    array( 'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=98', 'success', true ) );

WPCPM_Track_Store::$created = array();
WPCPM_Track_Store::$errors  = array( array( 'code' => 'status_taken', 'message' => 'Another track already claims that status.' ) );
$taken = press_new( array( 'wpcpm_label' => 'Blank Track', 'wpcpm_status' => 'Marketing Track', 'wpcpm_key' => 'blank' ) );
WPCPM_Track_Store::$errors = array();

ck( 'a status another track holds is refused through check(), nothing is created, and the form comes back with what was typed',
    array( $taken[2]['status'], $taken[2]['message'], $taken[1], $taken[2]['values']['status'], WPCPM_Track_Store::$created ),
    array( 'error', 'Another track already claims that status.', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_new=1', 'Marketing Track', array() ) );

// Every hue the palette has, across seven tracks: the eighth gets the palette's first.
$holding = array_keys( WPCPM_Track_Palette::HUES );
foreach ( $holding as $i => $hue ) {
	WPCPM_Track_Store::$tracks[ 200 + $i ] = array( 'definition' => array( 'hue' => $hue, 'questions' => array() ), 'state' => 'draft', 'log' => array(), 'published' => null );
}
WPCPM_Track_Store::$created = array();
press_new( array( 'wpcpm_label' => 'Eighth', 'wpcpm_status' => 'Eighth', 'wpcpm_key' => 'eighth' ) );

ck( 'with every hue taken, the first one, since a chip must have some color',
    array( count( $holding ), WPCPM_Track_Store::$created[0]['hue'] ), array( 7, 'blue' ) );

foreach ( $holding as $i => $hue ) {
	unset( WPCPM_Track_Store::$tracks[ 200 + $i ] );
}

ob_start();
WPCPM_Track_Builder_Screen::render_new( array( 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array( 'status' => 'error', 'message' => 'Another track already claims that status.', 'values' => array( 'label' => 'Blank "Track"', 'status' => 'Marketing Track', 'key' => 'blank' ) ) ) );
$new_form = ob_get_clean();

ck( 'the form asks for the three things, posts the new action with its nonce, and redraws what was typed, encoded',
    array(
        substr_count( $new_form, 'name="action" value="wpcpm_track_new"' ),
        substr_count( $new_form, 'name="_wpnonce" value="wpcpm_track_new"' ),
        false !== strpos( $new_form, 'id="wpcpm_label" name="wpcpm_label" value="Blank &quot;Track&quot;"' ),
        false !== strpos( $new_form, 'id="wpcpm_status" name="wpcpm_status" value="Marketing Track"' ),
        false !== strpos( $new_form, 'id="wpcpm_key" name="wpcpm_key" value="blank"' ),
        false !== strpos( $new_form, 'Create the track' ),
        false !== strpos( $new_form, 'Another track already claims that status.' ),
        substr_count( $new_form, 'name="track"' ),
    ),
    array( 1, 1, true, true, true, true, true, 0 ) );
// As with a copy: the status and the key are checked, then the track created, with no lock between,
// and a course link sends a request to Learn first, which widens the window two presses fall in.
ck( 'and it locks at its first press, saying Creating while the track is made',
    substr_count( $new_form, '<form method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Creating">' ),
    1 );

$_GET = array( 'wpcpm_new' => 1 );
ob_start();
$tool->render_admin_page();
$new_page = ob_get_clean();
$_GET = array();

ck( 'the screen routes to the form, before any track is looked up',
    array( false !== strpos( $new_page, 'name="action" value="wpcpm_track_new"' ), false === strpos( $new_page, '<table class="widefat striped wpcpm-tracks">' ) ),
    array( true, true ) );

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => array(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$empty_list = ob_get_clean();

ck( 'New track is offered above the list, even with no tracks at all',
    array( substr_count( $empty_list, 'wpcpm_new=1">New track</a>' ), false !== strpos( $empty_list, 'No tracks yet' ) ),
    array( 1, true ) );


echo "\n=== Preview: the draft through the report form's own renderer (1.106.0) ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[11] = array(
	'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'airtable_type' => 'number' ) ) ),
	'state'      => 'published',
	'log'        => array(),
	'published'  => array( 'key' => '150h' ),
);

ck( 'the builder hands the view the draft compiled as the live site compiles it: the authoring properties gone, the rest as stored',
    WPCPM_Track_Builder::preview( 13 ),
    array(
        'track'    => 13,
        'label'    => 'Marketing Track',
        'fields'   => array(
            'Hours'      => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'min' => 0, 'max' => 1000, 'step' => 1 ),
            'Slack name' => array( 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding' ),
            'Your blog'  => array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding' ),
        ),
        'state'    => 'draft',
        'course'   => '',
        'partners' => '',
    ) );

// TRACKS-3: the student's page draws the hours box beside the course button, or in a section of
// its own for a track with no course, so the preview is handed the course to draw the same.
WPCPM_Track_Store::$tracks[13]['definition']['course_url'] = 'https://learn.wordpress.org/course/wordpress-credits-marketing-track/';
WPCPM_Student_Report_Form::$courses                         = array();
$_GET = array( 'wpcpm_preview' => 13 );
ob_start();
$tool->render_admin_page();
ob_end_clean();
$_GET = array();
ck( 'the builder hands the view the draft\'s course, and the view hands it to the renderer',
    array( WPCPM_Track_Builder::preview( 13 )['course'], WPCPM_Student_Report_Form::$courses ),
    array( 'https://learn.wordpress.org/course/wordpress-credits-marketing-track/', array( 'https://learn.wordpress.org/course/wordpress-credits-marketing-track/' ) ) );
WPCPM_Track_Store::$tracks[13] = editable_track();

$GLOBALS['enqueued'] = array();
WPCPM_Call_Calendar::$registered = 0;
$_GET = array( 'wpcpm_preview' => 13 );
$tool->enqueue_assets( 'wpcredits-program_page_wpcpm-tool-track-builder' );

ck( 'on the preview route the screen also enqueues the sheet that dresses the Student Report Card, registered first',
    array( $GLOBALS['enqueued'][2] ?? null, count( $GLOBALS['enqueued'] ), WPCPM_Call_Calendar::$registered ),
    array( array( 'style', 'wpcpm-call-calendar', array() ), 3, 1 ) );

WPCPM_Student_Report_Form::$previewed = array();
ob_start();
$tool->render_admin_page();
$preview_page = ob_get_clean();

ck( 'the route draws the heading, the two ways back, the sentence that nothing is kept, the state, and the renderer\'s output inside the tokened wrapper',
    array(
        false !== strpos( $preview_page, '<h2>Previewing Marketing Track</h2>' ),
        substr_count( $preview_page, 'wpcpm_track=13">Back to the track</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder">Back to every track</a>' ),
        false !== strpos( $preview_page, 'Nothing typed here is kept: there is no Save button and no form behind the controls. Nothing reaches students until the track is published.' ),
        substr_count( $preview_page, '<div class="wpcpm-dashboard wpcpm-tracks__preview"><div class="wpcpm-report__body wpcpm-report__body--preview">3 fields</div></div>' ),
        WPCPM_Student_Report_Form::$previewed,
        substr_count( $preview_page, '<form' ),
        substr_count( $preview_page, '_wpnonce' ),
        false !== strpos( $preview_page, '<table class="widefat striped wpcpm-tracks">' ),
    ),
    array( true, 1, true, 1, array( array( 'Hours', 'Slack name', 'Your blog' ) ), 0, 0, false ) );

$_GET = array( 'wpcpm_preview' => 11 );
ob_start();
$tool->render_admin_page();
$original_preview = ob_get_clean();

ck( 'one of the four original tracks previews as every track does, the sentence saying what a published track\'s says',
    array(
        false !== strpos( $original_preview, '<h2>Previewing 150-hour Track</h2>' ),
        false !== strpos( $original_preview, 'The published copy is the same as this draft, so this is the form students on the track have.' ),
        substr_count( $original_preview, '1 fields</div>' ),
    ),
    array( true, true, 1 ) );

foreach ( array( 'published' => 'so this is the form students on the track have', 'changed' => 'this draft has changes they do not see yet', 'trash' => 'This track is in the trash.' ) as $state => $said ) {
	WPCPM_Track_Store::$tracks[13]['state'] = $state;
	$_GET = array( 'wpcpm_preview' => 13 );
	ob_start();
	$tool->render_admin_page();
	$states[ $state ] = false !== strpos( ob_get_clean(), $said );
}
WPCPM_Track_Store::$tracks[13]['state'] = 'draft';

ck( 'and a published, a changed and a trashed track each say what students have against what is drawn',
    $states, array( 'published' => true, 'changed' => true, 'trash' => true ) );

WPCPM_Track_Store::$tracks[13]['definition']['questions'] = array();
WPCPM_Student_Report_Form::$previewed = array();
ob_start();
$tool->render_admin_page();
$empty_preview = ob_get_clean();
WPCPM_Track_Store::$tracks[13] = editable_track();

ck( 'a track with no questions yet says so instead of drawing an empty form',
    array( false !== strpos( $empty_preview, 'This track has no questions yet, so there is nothing to draw.' ), WPCPM_Student_Report_Form::$previewed, substr_count( $empty_preview, 'wpcpm-tracks__preview"' ) ),
    array( true, array(), 0 ) );

$_GET = array( 'wpcpm_preview' => 999 );
ob_start();
$tool->render_admin_page();
$no_such = ob_get_clean();
$_GET = array();

ck( 'a track that does not exist falls through to the list', false !== strpos( $no_such, '<table class="widefat striped wpcpm-tracks">' ), true );

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$rows_html = ob_get_clean();
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$track_page = ob_get_clean();

ck( 'Preview is offered on every row, the four original tracks\' included, and beside the way back on the track\'s page',
    array( substr_count( $rows_html, '>Preview</a>' ), substr_count( $rows_html, 'wpcpm_preview=11">Preview</a>' ), substr_count( $track_page, 'Back to every track</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_preview=13">Preview</a>' ) ),
    array( 2, 1, 1 ) );


echo "\n=== History: what publishing would change, every save against the one before, the log (1.106.0) ===\n";

ck( 'the question screen names every property the definition allows, and the track form every property the diff compares',
    array(
        array_values( array_diff( WPCPM_Track_Definition::QUESTION_PROPERTIES, array_keys( WPCPM_Track_Editor_Screen::property_labels() ) ) ),
        array_values( array_diff( WPCPM_Track_Diff::TRACK, array_keys( WPCPM_Track_Builder_Screen::track_labels() ) ) ),
        WPCPM_Track_Editor_Screen::property_labels()['help'],
    ),
    array( array(), array(), 'Help under the box' ) );

$question_page = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );

ck( 'and the question screen still draws its rows in those words',
    array( substr_count( $question_page, '>What the student reads</label>' ), substr_count( $question_page, '>Help under the box</label>' ), substr_count( $question_page, '>Control</label>' ) ),
    array( 1, 1, 1 ) );

$first  = array( 'schema_version' => 1, 'key' => 'marketing', 'status' => 'Marketing Track', 'label' => 'Marketing Track', 'hours_target' => 100, 'hue' => 'pink', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ) ) );
$second = $first;
$second['questions']['Slack name'] = array( 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding' );
$third  = $second;
$third['hours_target'] = 120;
$third['questions']['Slack name']['help'] = 'Without the @.';
$third['questions']['Your blog'] = array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding' );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition'] = $third;
WPCPM_Track_Store::$tracks[13]['state']      = 'changed';
WPCPM_Track_Store::$tracks[13]['published']  = $second;
WPCPM_Track_Store::$tracks[13]['revisions']  = array(
	array( 'id' => 103, 'at' => 1788200000, 'by' => 7, 'definition' => $third ),
	array( 'id' => 102, 'at' => 1788100000, 'by' => 7, 'definition' => $second ),
	array( 'id' => 101, 'at' => 1788000000, 'by' => 9, 'definition' => $first ),
);
WPCPM_Track_Store::$tracks[13]['log'] = array(
	array( 'at' => 1788050000, 'by' => 7, 'did' => 'publish' ),
	array( 'at' => 1788060000, 'by' => 7, 'did' => 'columns', 'detail' => array( 'columns' => array( 'Slack name' ) ) ),
	array( 'at' => 1788070000, 'by' => 7, 'did' => 'tick-welcome' ),
	array( 'at' => 1788080000, 'by' => 7, 'did' => 'untick-nothing' ),
);
$GLOBALS['users'] = array( 7 => 'A Manager' );

$history = WPCPM_Track_Builder::history( 13 );

ck( 'the builder hands the view the published copy against the draft, each save against the one before, "created" on the first, and the log newest first with the checklist labels for its ticks',
    array(
        $history['track'],
        $history['label'],
        array( $history['pending']['track'], $history['pending']['added'], $history['pending']['changed'], $history['pending']['same'] ),
        array( $history['revisions'][0]['at'], $history['revisions'][0]['by'], $history['revisions'][0]['diff']['track'], $history['revisions'][0]['diff']['added'], $history['revisions'][0]['diff']['changed'], $history['revisions'][0]['created'] ),
        array( $history['revisions'][1]['diff']['added'], $history['revisions'][1]['diff']['changed'], $history['revisions'][1]['created'] ),
        array( $history['revisions'][2]['by'], $history['revisions'][2]['diff'], $history['revisions'][2]['created'] ),
        $history['more'],
        array_column( $history['log'], 'did' ),
        $history['items']['welcome'],
    ),
    array(
        13,
        'Marketing Track',
        array( array( 'hours_target' ), array( 'Your blog' ), array( 'Slack name' => array( 'help' ) ), false ),
        array( 1788200000, 7, array( 'hours_target' ), array( 'Your blog' ), array( 'Slack name' => array( 'help' ) ), null ),
        array( array( 'Slack name' ), array(), null ),
        array( 9, null, 1 ),
        false,
        array( 'untick-nothing', 'tick-welcome', 'columns', 'publish' ),
        'Create the welcome email automation',
    ) );

$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$history_page = ob_get_clean();
$_GET = array();

ck( 'the route draws the three parts in order, the diffs in the screens\' own words, the columns as code, and who did what when',
    array(
        false !== strpos( $history_page, '<h2>History of Marketing Track</h2>' ),
        substr_count( $history_page, 'wpcpm_track=13">Back to the track</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder">Back to every track</a>' ),
        strpos( $history_page, '<h3>What publishing would change</h3>' ) < strpos( $history_page, '<h3>Saves</h3>' ) && strpos( $history_page, '<h3>Saves</h3>' ) < strpos( $history_page, '<h3>Publish log</h3>' ),
        substr_count( $history_page, '<li>Track: Hours target</li>' ),
        substr_count( $history_page, '<li>Added: <code>Your blog</code></li>' ),
        substr_count( $history_page, '<li><code>Slack name</code>: Help under the box</li>' ),
        substr_count( $history_page, '<li>Added: <code>Slack name</code></li>' ),
        substr_count( $history_page, '<p class="wpcpm-history__meta">' . gmdate( 'Y-m-d H:i', 1788000000 ) . ' by somebody since removed</p><p>Created, with 1 question.</p>' ),
        substr_count( $history_page, '<p class="wpcpm-history__meta">' . gmdate( 'Y-m-d H:i', 1788200000 ) . ' by A Manager</p>' ),
        substr_count( $history_page, '<li>Published, ' . gmdate( 'Y-m-d H:i', 1788050000 ) . ' by A Manager</li>' ),
        substr_count( $history_page, '<li>Created in Airtable: Slack name, ' ),
        substr_count( $history_page, '<li>Ticked &quot;Create the welcome email automation&quot;, ' ),
        substr_count( $history_page, '<li>Unticked &quot;nothing&quot;, ' ),
        strpos( $history_page, 'Unticked' ) < strpos( $history_page, '<li>Published, ' ),
        false !== strpos( $history_page, 'Older saves exist' ),
        substr_count( $history_page, '<form' ),
    ),
    array( true, 1, true, 2, 2, 2, 1, 1, 1, 1, 1, 1, 1, true, false, 0 ) );

WPCPM_Track_Store::$tracks[13]['published'] = null;
WPCPM_Track_Store::$tracks[13]['log']       = array();
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$never = ob_get_clean();
WPCPM_Track_Store::$tracks[13]['published'] = $third;
ob_start();
$tool->render_admin_page();
$same = ob_get_clean();
$_GET = array();

ck( 'a track never published says so in place of the top diff, and so does one whose published copy is the draft; an empty log says when it starts',
    array(
        false !== strpos( $never, 'This track has never been published, so there is no published copy to compare the draft with.' ),
        false !== strpos( $never, 'Nothing yet: the log starts when the track is first published.' ),
        false !== strpos( $same, 'The published copy is the same as the draft: publishing would change nothing.' ),
        substr_count( $same, '<li>Track: Hours target</li>' ),
    ),
    array( true, true, true, 1 ) );

$many = array();
for ( $i = 21; $i >= 1; $i-- ) {
	$copy = $first;
	$copy['hours_target'] = $i;
	$many[] = array( 'id' => 200 + $i, 'at' => 1788000000 + $i, 'by' => 7, 'definition' => $copy );
}
WPCPM_Track_Store::$tracks[13]['revisions'] = $many;
$capped = WPCPM_Track_Builder::history( 13 );
WPCPM_Track_Store::$tracks[13]['revisions'] = array_slice( $many, 0, 20 );
$exact = WPCPM_Track_Builder::history( 13 );
WPCPM_Track_Store::$tracks[13]['revisions'] = array();
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$no_saves = ob_get_clean();
$_GET = array();

ck( 'twenty saves are shown of more, the oldest shown against the one before it rather than as "created"; exactly twenty are shown whole; none at all says why',
    array(
        count( $capped['revisions'] ), $capped['more'], $capped['revisions'][19]['diff']['track'], $capped['revisions'][19]['created'],
        count( $exact['revisions'] ), $exact['more'], $exact['revisions'][19]['diff'], $exact['revisions'][19]['created'],
        false !== strpos( $no_saves, 'No saves have been kept for this track. WordPress keeps a copy of each save only while revisions are on.' ),
    ),
    array( 20, true, array( 'hours_target' ), null, 20, false, null, 1, true ) );

// WordPress prunes a track's revisions to the site's cap at every save, so a list standing at the
// cap has no way of knowing that its oldest entry is the creation (the final review of T3b).
WPCPM_Track_Store::$tracks[13]['cap']       = 3;
WPCPM_Track_Store::$tracks[13]['revisions'] = array_slice( $many, 0, 3 );
$at_cap = WPCPM_Track_Builder::history( 13 );
$_GET   = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$at_cap_page = ob_get_clean();
$_GET = array();

ck( 'a list standing at the site\'s cap is marked pruned, its oldest entry with it, and that entry still counts the questions it held',
    array( $at_cap['pruned'], $at_cap['cap'], count( $at_cap['revisions'] ), $at_cap['revisions'][2]['pruned'], $at_cap['revisions'][2]['created'], $at_cap['revisions'][0]['pruned'] ),
    array( true, 3, 3, true, 1, false ) );

ck( 'and the page calls that save the oldest kept rather than the creation, and says what the site discarded',
    array(
        substr_count( $at_cap_page, '<p>The oldest save kept, with 1 question. The saves before it were not kept.</p>' ),
        substr_count( $at_cap_page, '<p>This site keeps the last 3 saves of a track; earlier ones were discarded.</p>' ),
        false !== strpos( $at_cap_page, 'Created, with' ),
        false !== strpos( $at_cap_page, 'Older saves exist' ),
    ),
    array( 1, 1, false, false ) );

WPCPM_Track_Store::$tracks[13]['revisions'] = array_slice( $many, 0, 2 );
$under_cap = WPCPM_Track_Builder::history( 13 );
$_GET      = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$under_cap_page = ob_get_clean();
$_GET = array();

ck( 'fewer saves kept than the cap means nothing was pruned away beneath them, so the oldest is the creation again',
    array( $under_cap['pruned'], $under_cap['revisions'][1]['pruned'], substr_count( $under_cap_page, '<p>Created, with 1 question.</p>' ), false !== strpos( $under_cap_page, 'This site keeps the last' ) ),
    array( false, false, 1, false ) );

unset( WPCPM_Track_Store::$tracks[13]['cap'] );
WPCPM_Track_Store::$tracks[13]['revisions'] = array_slice( $many, 0, 3 );
$no_cap = WPCPM_Track_Builder::history( 13 );
$_GET   = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$no_cap_page = ob_get_clean();
$_GET = array();

ck( 'and a site that caps nothing reads as it did before the cap was asked for',
    array( $no_cap['cap'], $no_cap['pruned'], $no_cap['revisions'][2]['pruned'], substr_count( $no_cap_page, '<p>Created, with 1 question.</p>' ), false !== strpos( $no_cap_page, 'This site keeps the last' ) ),
    array( -1, false, false, 1, false ) );

WPCPM_Track_Store::$tracks[13]['revisions'] = array(
	array( 'id' => 103, 'at' => 1788200000, 'by' => 7, 'definition' => $third ),
	array( 'id' => 102, 'at' => 1788100000, 'by' => 7, 'definition' => null ),
);
$gap = WPCPM_Track_Builder::history( 13 );

ck( 'a save that kept no definition is handed over with neither a diff nor a count, and the one after it is compared with nothing',
    array( $gap['revisions'][1]['diff'], $gap['revisions'][1]['created'], $gap['revisions'][0]['diff']['added'] ),
    array( null, null, array( 'Hours', 'Slack name', 'Your blog' ) ) );

// Two rows, one of them one of the four original tracks: History is a link on each.
WPCPM_Track_Store::$tracks = array(
	12 => array(
		'definition' => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	13 => editable_track(),
);

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$rows_html = ob_get_clean();
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$track_page = ob_get_clean();

ck( 'History is offered on every row, the four original tracks\' included, and beside Preview on the track\'s page',
    array( substr_count( $rows_html, '>History</a>' ), substr_count( $rows_html, 'wpcpm_history=12">History</a>' ), substr_count( $track_page, 'wpcpm_preview=13">Preview</a> <a href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_history=13">History</a>' ) ),
    array( 2, 1, 1 ) );


echo "\n=== The words on an original track's row and on its publish screen ===\n";

// Decision 29 had a track still running from its PHP read live and offer "Publish definition"; with
// the hand-written forms gone, one of the four original tracks reads and publishes as any track
// does, and what stays its own is the Unpublish it is never offered (the design's decision 38).
WPCPM_Track_Store::$tracks = array(
	12 => array(
		'definition' => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track', 'course_url' => '', 'questions' => array( 'B' => array( 'type' => 'text', 'label' => 'B', 'group' => 'project' ) ) ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	13 => editable_track(),
);
WPCPM_Students_Sync::$counts             = array( 'Designer Track' => 458, 'Marketing Track' => 0 );
$GLOBALS['opts']['wpcpm_tracks_skipped'] = array();

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$words = ob_get_clean();

ck( 'one of the four original tracks, a draft, reads Draft and offers Publish, as a draft of somebody\'s own does, with the students on its status counted',
    array(
        substr_count( $words, '<td>Draft' ),
        substr_count( $words, '>Publish</a>' ),
        substr_count( $words, '<td>458</td>' ),
        false !== strpos( $words, 'hand-written' ),
    ),
    array( 2, 2, 1, false ) );

WPCPM_Track_Publish::$flight    = array( 'refusals' => array(), 'warnings' => array(), 'columns' => array( 'create' => array(), 'ready' => array( 'B' ) ), 'choices' => array( 'reports' => 'ok', 'students' => 'ok' ), 'fields' => array( 'now' => 120, 'after' => 120 ), 'adds_status' => true, 'ready' => true );
WPCPM_Track_Publish::$checklist = array();

$_GET = array( 'wpcpm_publish' => 12 );
ob_start();
$tool->render_admin_page();
$original_publish = ob_get_clean();
WPCPM_Track_Store::$tracks[12]['state'] = 'published';
ob_start();
$tool->render_admin_page();
$original_live = ob_get_clean();
$_GET = array( 'wpcpm_publish' => 13 );
ob_start();
$tool->render_admin_page();
$own_publish = ob_get_clean();
$_GET = array();

ck( 'its publish screen is headed and worded as any track\'s, and once it is live offers no Unpublish and says why; a track of somebody\'s own keeps its words',
    array(
        false !== strpos( $original_publish, '<h2>Publishing Designer Track</h2>' ),
        substr_count( $original_publish, 'Publish this track' ),
        substr_count( $original_live, 'name="action" value="wpcpm_track_unpublish"' ),
        substr_count( $original_live, '<p class="wpcpm-tracks__count">The program&#039;s original tracks always run: edit the track and publish the change instead.</p>' ),
        substr_count( $original_live, 'Check it against Airtable' ),
        false !== strpos( $original_publish . $original_live, 'hand-written' ),
        false !== strpos( $own_publish, '<h2>Publishing Marketing Track</h2>' ),
        substr_count( $own_publish, 'Publish this track' ),
    ),
    array( true, 1, 0, 1, 1, false, true, 1 ) );


echo "\n=== The editor's fold-ins: a locked question's rows and its notice, and every control through the real validator (decision 29) ===\n";

WPCPM_Track_Store::$tracks = array(
	13 => editable_track(),
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Slack name' => array( 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding' ) ) ),
		'state'      => 'published',
		'log'        => array(),
		'published'  => array( 'key' => '150h' ),
	),
);
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name'] );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name - marketing'] = array( 'type' => 'textarea', 'label' => 'Your Slack name', 'group' => 'onboarding', 'mono' => true );
WPCPM_Track_Store::$tracks[13]['state']     = 'published';
WPCPM_Track_Store::$tracks[13]['published'] = WPCPM_Track_Store::$tracks[13]['definition'];

$raced = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Hours' ),
	array( 'status' => 'error', 'message' => 'This question has been published, so its control and its choices are fixed.', 'question_values' => array( 'column' => 'Hours', 'type' => 'text', 'label' => 'Hours', 'group' => 'hours', 'maxlength' => '5' ) )
);

ck( 'a locked question\'s rows follow its stored control after a lock race: the number\'s bounds, not the typed text box\'s length limit, with the stored control posted back',
    array( substr_count( $raced, 'name="wpcpm_min"' ), substr_count( $raced, 'name="wpcpm_maxlength"' ), substr_count( $raced, 'name="wpcpm_type" value="number"' ), false !== strpos( $raced, 'its control and its choices are fixed' ) ),
    array( 1, 0, 1, true ) );

ck( 'and those rows carry the stored control\'s own bounds, not blanks: the typed press could not have carried a number\'s properties',
    array(
        false !== strpos( $raced, 'id="wpcpm_min" name="wpcpm_min" value="0"' ),
        false !== strpos( $raced, 'id="wpcpm_max" name="wpcpm_max" value="1000"' ),
        false !== strpos( $raced, 'id="wpcpm_step" name="wpcpm_step" value="1"' ),
    ),
    array( true, true, true ) );

$raced_mono = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' ),
	array( 'status' => 'error', 'message' => 'This question has been published, so its control and its choices are fixed.', 'question_values' => array( 'column' => 'Slack name - marketing', 'type' => 'number', 'label' => 'Your Slack name', 'group' => 'onboarding', 'min' => '1', 'max' => '2', 'step' => '1' ) )
);

ck( 'the mirror case: a stored text area raced by a typed number draws its stored mono tick and no bounds, with the stored control posted back',
    array(
        false !== strpos( $raced_mono, 'type="checkbox" id="wpcpm_mono" name="wpcpm_mono" value="1" checked="checked"' ),
        substr_count( $raced_mono, 'name="wpcpm_min"' ),
        false !== strpos( $raced_mono, 'name="wpcpm_type" value="textarea"' ),
    ),
    array( true, 0, true ) );

// The setting filled in by the program (1.123.46) is dropped by posted_question() for a control
// that cannot carry it, as mono is, so a stored question raced by a typed screenshot came back
// unticked, and a second save would have cleared it without a word.
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Certificate code'] = array( 'type' => 'text', 'label' => 'When visible, copy and paste this number in the course Final Lesson Quiz', 'group' => 'wrapup', 'read_only' => true );
WPCPM_Track_Store::$tracks[13]['published']['questions']['Certificate code']  = WPCPM_Track_Store::$tracks[13]['definition']['questions']['Certificate code'];

$raced_read_only = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Certificate code' ),
	array( 'status' => 'error', 'message' => 'This question has been published, so its control and its choices are fixed.', 'question_values' => array( 'column' => 'Certificate code', 'type' => 'image', 'label' => 'When visible, copy and paste this number in the course Final Lesson Quiz', 'group' => 'wrapup' ) )
);

unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Certificate code'], WPCPM_Track_Store::$tracks[13]['published']['questions']['Certificate code'] );

ck( 'and a stored question filled in by the program, raced by a typed screenshot, draws its stored tick, with the stored control posted back',
    array(
        false !== strpos( $raced_read_only, 'type="checkbox" id="wpcpm_read_only" name="wpcpm_read_only" value="1" checked="checked"' ),
        false !== strpos( $raced_read_only, 'name="wpcpm_type" value="text"' ),
    ),
    array( true, true ) );

$forked_locked = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' ) );
WPCPM_Track_Store::$tracks[13]['state']     = 'draft';
WPCPM_Track_Store::$tracks[13]['published'] = null;
$forked_free = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name - marketing' ) );

ck( 'the forked-from notice on a locked question no longer promises a rename, and on a draft still does',
    array(
        false !== strpos( $forked_locked, 'forked from Slack name.</p>' ),
        false !== strpos( $forked_locked, 'can still be changed' ),
        false !== strpos( $forked_free, 'forked from Slack name. Its name can still be changed until the track is published.</p>' ),
    ),
    array( true, false, true ) );

$posts = array(
	'text'     => array( 'wpcpm_maxlength' => '80' ),
	'textarea' => array( 'wpcpm_mono' => '1' ),
	'richtext' => array(),
	'url'      => array(),
	'email'    => array(),
	'number'   => array( 'wpcpm_min' => '0', 'wpcpm_max' => '10', 'wpcpm_step' => '0.5' ),
	'checkbox' => array(),
	'select'   => array( 'wpcpm_options' => "Yes\nNo" ),
	'image'    => array(),
	'team'     => array(),
);
$verdicts = array();

foreach ( $posts as $control => $extra ) {
	$_POST    = array_merge( array( 'wpcpm_type' => $control, 'wpcpm_label' => 'Words', 'wpcpm_group' => 'project', 'wpcpm_help' => 'Help', 'wpcpm_row' => 'pair', 'wpcpm_stack' => '1', 'wpcpm_required' => '1' ), $extra );
	$column   = 'team' === $control ? WPCPM_Track_Definition::TEAM_COLUMN : 'Column ' . $control;
	$question = WPCPM_Track_Editor::posted_question( array() );
	$errors   = WPCPM_Track_Definition::validate( array( 'schema_version' => 1, 'status' => 'Marketing Track', 'key' => 'marketing', 'label' => 'Marketing Track', 'hue' => 'blue', 'questions' => array( $column => $question ) ) );

	$verdicts[ $control ] = array( array_column( $errors, 'code' ), isset( $question['airtable_type'] ) );
}

$_POST = array();

ck( 'what posted_question() builds for each of the ten controls is a question the real validator accepts, each carrying its Airtable type',
    $verdicts, array_fill_keys( array_keys( $posts ), array( array(), true ) ) );


echo "\n=== The Learn course, resolved on save (T3c) ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
$GLOBALS['transients']     = array();
$GLOBALS['http']           = array();

ck( 'a track with no course link has no course to show', WPCPM_Track_Builder::form( 13 )['course'], array( 'id' => 0, 'title' => '', 'error' => '' ) );

WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
course_answer( 'marketing', 500001, 'Marketing &amp; Sales' );

ck( 'the form carries what Learn says about the course, its title as words',
    array( WPCPM_Track_Builder::form( 13 )['course'], array_key_exists( 'wpcpm_learn_course_marketing', $GLOBALS['transients'] ) ),
    array( array( 'id' => 500001, 'title' => 'Marketing & Sales', 'error' => '' ), true ) );

$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();

ck( 'and when Learn does not answer, the reason and the last resolved id',
    array( WPCPM_Track_Builder::form( 13 )['course']['id'], WPCPM_Track_Builder::form( 13 )['course']['title'], false !== strpos( WPCPM_Track_Builder::form( 13 )['course']['error'], 'did not answer' ) ),
    array( 500001, '', true ) );

course_answer( 'marketing', 500001, 'Marketing &amp; Sales' );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$with_course = ob_get_clean();

ck( 'the properties form has no box for the course id: the link is what a person gives, and the course it resolves to is shown beside it, with a press to read it again',
    array(
        substr_count( $with_course, 'name="wpcpm_learn_course_id"' ),
        substr_count( $with_course, 'name="wpcpm_course_url"' ),
        false !== strpos( $with_course, '<th scope="row">Learn course</th><td>Marketing &amp; Sales (course 500001)</td>' ),
        substr_count( $with_course, 'name="action" value="wpcpm_track_course"' ),
        substr_count( $with_course, 'Read the course again' ),
        // Its own form, so its wrapper is flow content: a <p> would be closed by the <form>
        // inside it and the markup would not be what it reads as (the final review of T3c).
        substr_count( $with_course, '<div class="wpcpm-tracks__course-press">' ),
        substr_count( $with_course, '<p class="wpcpm-tracks__course-press">' ),
    ),
    array( 0, 1, true, 1, 1, 1, 0 ) );

$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$unresolved = ob_get_clean();
unset( WPCPM_Track_Store::$tracks[13]['definition']['course_url'], WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$no_course = ob_get_clean();

ck( 'an unresolved link says why, keeping the course it last resolved to; no link, no course row and no press',
    array(
        false !== strpos( $unresolved, 'Learn WordPress did not answer' ),
        false !== strpos( $unresolved, 'course 500001' ),
        substr_count( $no_course, '<th scope="row">Learn course</th>' ),
        substr_count( $no_course, 'Read the course again' ),
    ),
    array( true, true, 0, 0 ) );

$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$saved  = array();
WPCPM_Track_Store::$errors = array();
WPCPM_Flash::$set          = array();
course_answer( 'marketing', 500001, 'Marketing &amp; Sales' );
// The track holds no course by now, and the fixture's lesson on Your blog came from one, so it
// is dropped here: giving a courseless track a course is a course change like any other, and a
// question still pointing at a lesson would hold that change back until Learn answers with the
// new course's lessons (the final review of T3c). That path is checked in the re-match section.
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['learn_lesson_id'] );
$_POST = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track', 'wpcpm_status' => 'Marketing Track', 'wpcpm_key' => 'marketing', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/marketing/', 'wpcpm_hours_target' => '', 'wpcpm_hue' => 'blue' );

ck( 'a save resolves the link and stores the course id Learn answers, not one a person typed',
    array( outcome( array( $tool, 'handle_save' ) ), WPCPM_Track_Store::$saved[13]['learn_course_id'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'] ),
    array( 'redirect', 500001, 'success' ) );

WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$saved = array();
$GLOBALS['transients']    = array();
$GLOBALS['http']          = array();

ck( 'the same link while Learn is down keeps the last resolved id, and the notice carries the warning',
    array( outcome( array( $tool, 'handle_save' ) ), WPCPM_Track_Store::$saved[13]['learn_course_id'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'], false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'The course page could not be read' ) ),
    array( 'redirect', 500001, 'warning', true ) );

// The deep check of 1.109.1, BUILDER-5: a link to another course while Learn does not answer was
// stored without a course id, and the old course's lesson ids stayed on the questions, where the
// guide says a link to a different course is not taken until Learn answers. It is held back now,
// as a course change whose lessons cannot be read already is (decision 33).
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/another/';
WPCPM_Track_Store::$saved  = array();
WPCPM_Flash::$set          = array();
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['learn_lesson_id'] = 4242;

ck( 'a new link while Learn does not answer is not taken: the track keeps its link, its course id and its lessons, and the notice says so',
    array(
        outcome( array( $tool, 'handle_save' ) ),
        WPCPM_Track_Store::$saved[13]['course_url'],
        WPCPM_Track_Store::$saved[13]['learn_course_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Your blog']['learn_lesson_id'],
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'],
    ),
    array(
        'redirect',
        'https://learn.wordpress.org/course/marketing/',
        500001,
        4242,
        'warning',
        'The track was saved. The new course page was not taken: Learn WordPress did not answer (cURL error 28: Connection timed out). It is taken once Learn answers for it, so save it again then. Nothing reaches students until it is published.',
    ) );

unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['learn_lesson_id'] );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$saved = array();
// Learn answers, with no course at that address: the link is kept as typed, with the warning (4.2).
$GLOBALS['http']['https://learn.wordpress.org/wp-json/wp/v2/courses?slug=another&_fields=id,slug,status,link,title'] = array( 'response' => array( 'code' => 200 ), 'body' => '[]' );

ck( 'a new link Learn answers has no course saves with no course id, since the last one was another course\'s',
    array( outcome( array( $tool, 'handle_save' ) ), array_key_exists( 'learn_course_id', WPCPM_Track_Store::$saved[13] ), WPCPM_Track_Store::$saved[13]['course_url'], false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'The course page could not be read: Learn has no course at that address.' ) ),
    array( 'redirect', false, 'https://learn.wordpress.org/course/another/', true ) );

$GLOBALS['http'] = array();

$_POST['wpcpm_course_url'] = '';
WPCPM_Track_Store::$saved  = array();

ck( 'clearing the link clears the course id with it',
    array( outcome( array( $tool, 'handle_save' ) ), array_key_exists( 'learn_course_id', WPCPM_Track_Store::$saved[13] ), array_key_exists( 'course_url', WPCPM_Track_Store::$saved[13] ) ),
    array( 'redirect', false, false ) );

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ) );
$emptied_notice = ob_get_clean();
ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array( 'status' => 'warning', 'message' => 'The track was saved.' ) ) );
$warning_notice = ob_get_clean();

// Every save that carries a warning is drawn as one: taking a course off a track is not one of
// them, so a person who did what they meant to is not told something went wrong, and a save that
// did carry a warning is not dressed as a success (the final review of T3c).
ck( 'a save that only emptied the link is a success, and a warning is drawn in the class the screen gives a warning',
    array(
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        substr_count( $emptied_notice, '<div class="notice notice-success is-dismissible">' ),
        substr_count( $warning_notice, '<div class="notice notice-warning is-dismissible"><p>The track was saved.</p></div>' ),
    ),
    array( 'success', 1, 1 ) );

// The saves above went through the stand-in, which keeps what was saved; the press below needs a
// track that holds a course, so the fixture is set again.
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
$GLOBALS['hooks'] = array();
$tool->boot();
$GLOBALS['transients'] = array( 'wpcpm_learn_course_marketing' => array( 'id' => 500001 ), 'wpcpm_learn_structure_500001' => array(), 'wpcpm_airtable_schema' => array( 'kept' => 1 ) );
$GLOBALS['can_manage'] = false;
$GLOBALS['nonce']      = '';
$_POST                 = array( 'track' => 13 );
$refused               = outcome( array( $tool, 'handle_course' ) );
$GLOBALS['can_manage'] = true;
$nonce_refused         = outcome( array( $tool, 'handle_course' ) );
$GLOBALS['nonce']      = WPCPM_Track_Builder::ACTION_COURSE;
$read_again            = outcome( array( $tool, 'handle_course' ) );

ck( 'Read the course again is on admin-post, checks the capability and then the nonce, forgets what Learn said about the course and nothing else, and returns to the track',
    array(
        in_array( 'admin_post_' . WPCPM_Track_Builder::ACTION_COURSE, $GLOBALS['hooks'], true ),
        $refused, $nonce_refused, $read_again,
        array_keys( $GLOBALS['transients'] ),
        $GLOBALS['last_redirect'],
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        // The press forgets; the page it returns to is what reads Learn again, so the notice is
        // in the present and not a report of something already done (the final review of T3c).
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'],
    ),
    array( true, 'die: You do not have permission to manage the program.', 'die: the nonce was refused', 'redirect', array( 'wpcpm_airtable_schema' ), 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13', 'success', 'The course is read again from Learn on this page.' ) );

$_POST = array();
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );


echo "\n=== The course's lessons under each group, and Add under a lesson (T3c) ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
course_answer( 'marketing', 500001, 'Marketing' );
structure_answer( 500001, array( 'Onboarding' => array( array( 4001, 'Join global Slack' ), array( 4002, 'Share your WordPress profile' ) ), 'Project' => array( array( 4011, 'Write your first post' ) ), 'Wrap-up' => array(), 'Extras' => array( array( 4099, 'Not a group' ) ) ) );

$form = WPCPM_Track_Builder::form( 13 );

ck( 'the form carries the course\'s lessons by the form\'s group, a module that is no group left out, and no complaint',
    array( array_keys( $form['lessons'] ), $form['lessons']['onboarding'], $form['lessons']['project'], $form['learn'] ),
    array( array( 'onboarding', 'project', 'wrapup' ), array( array( 'id' => 4001, 'title' => 'Join global Slack' ), array( 'id' => 4002, 'title' => 'Share your WordPress profile' ) ), array( array( 'id' => 4011, 'title' => 'Write your first post' ) ), '' ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$page = ob_get_clean();

ck( 'under a group, each lesson is listed with the questions that report on it, or a way to add one under it, and the count says how many have questions',
    array(
        false !== strpos( $page, '<span class="wpcpm-lesson__title">Join global Slack</span> <span class="wpcpm-lesson__asked">Asked by: Your Slack name</span>' ),
        false !== strpos( $page, '<span class="wpcpm-lesson__title">Share your WordPress profile</span> <a class="wpcpm-lesson__add" href="https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_track=13&wpcpm_lesson=4002#wpcpm-questions-add-onboarding">Add a question under this lesson</a>' ),
        false !== strpos( $page, 'Lessons on Learn: 1 of 2 have questions.' ),
        false !== strpos( $page, 'Lessons on Learn: 0 of 1 have questions.' ),
        substr_count( $page, 'class="wpcpm-lessons"' ),
        false !== strpos( $page, 'Not a group' ),
    ),
    array( true, true, true, true, 2, false ) );

ck( 'the add form of a group with lessons offers them under "Under lesson", None first, and carries its anchor',
    array(
        substr_count( $page, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-questions__add" id="wpcpm-questions-add-onboarding">' ),
        false !== strpos( $page, '<label for="wpcpm_add_lesson_onboarding">Under lesson</label> <select id="wpcpm_add_lesson_onboarding" name="wpcpm_lesson"><option value="0">None</option><option value="4001">Join global Slack</option><option value="4002">Share your WordPress profile</option></select>' ),
        substr_count( $page, 'name="wpcpm_lesson"' ),
    ),
    array( 1, true, 2 ) );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array(), 'lesson' => 4002 ) );
$linked = ob_get_clean();
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array( 'status' => 'error', 'message' => 'One column, one question.', 'question_values' => array( 'group' => 'onboarding', 'column' => 'Hours', 'label' => 'Again', 'type' => 'text', 'lesson' => 4001 ) ) ) );
$refused_lesson = ob_get_clean();

ck( 'the lesson the link names is chosen in its group\'s add form, and so is the one a refused add carried',
    array( substr_count( $linked, '<option value="4002" selected="selected">' ), substr_count( $linked, 'selected="selected">Join' ), substr_count( $refused_lesson, '<option value="4001" selected="selected">' ) ),
    array( 1, 0, 1 ) );

// The whole way, not the last step: "Add a question under this lesson" is a link, so the lesson
// has to travel from the address through the route to the select (the final review of T3c).
$_GET = array( 'wpcpm_track' => 13, 'wpcpm_lesson' => 4002 );
ob_start();
$tool->render_admin_page();
$routed = ob_get_clean();
$_GET   = array();

ck( 'and the lesson reaches that form from the address itself, through the route',
    array( substr_count( $routed, '<option value="4002" selected="selected">Share your WordPress profile</option>' ), substr_count( $routed, 'selected="selected">Join' ) ),
    array( 1, 0 ) );

$GLOBALS['transients'] = array();
unset( $GLOBALS['http'][ 'https://learn.wordpress.org/wp-json/sensei-internal/v1/course-structure/500001' ] );
$unread = WPCPM_Track_Builder::form( 13 );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $unread, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$unread_page = ob_get_clean();

ck( 'when Learn cannot be read the lessons are left off and one sentence says so; with no course at all nothing is said',
    array(
        $unread['lessons'], false !== strpos( $unread['learn'], 'did not answer' ),
        substr_count( $unread_page, 'class="wpcpm-lessons"' ), false !== strpos( $unread_page, 'The lessons of the course could not be read from Learn' ),
        WPCPM_Track_Builder::form( 11 )['lessons'], WPCPM_Track_Builder::form( 11 )['learn'],
    ),
    array( array(), true, 0, true, array(), '' ) );

structure_answer( 500001, array( 'Onboarding' => array( array( 4001, 'Join global Slack' ), array( 4002, 'Share your WordPress profile' ) ), 'Project' => array( array( 4011, 'Write your first post' ) ) ) );
$GLOBALS['nonce']         = WPCPM_Track_Editor::ACTION_ADD;
WPCPM_Track_Store::$saved = array();
$under = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Profile link', 'wpcpm_label' => 'Your profile', 'wpcpm_type' => 'url', 'wpcpm_group' => 'onboarding', 'wpcpm_lesson' => 4002 ) );

ck( 'a question added under a lesson with no question yet carries the lesson and takes its title as the heading, after the last of its group',
    array( $under[0], array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), WPCPM_Track_Store::$saved[13]['questions']['Profile link'] ),
    array( 'redirect', array( 'Hours', 'Slack name', 'Your blog', 'Profile link' ), array( 'type' => 'url', 'label' => 'Your profile', 'group' => 'onboarding', 'airtable_type' => 'url', 'learn_lesson_id' => 4002, 'lead' => 'Share your WordPress profile' ) ) );

WPCPM_Track_Store::$saved = array();
$second = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Slack handle', 'wpcpm_label' => 'Your handle', 'wpcpm_type' => 'text', 'wpcpm_group' => 'onboarding', 'wpcpm_lesson' => 4001 ) );

ck( 'a second question under a lesson that has one takes no heading and lands right after that lesson\'s last question',
    array( $second[0], array_keys( WPCPM_Track_Store::$saved[13]['questions'] ), array_key_exists( 'lead', WPCPM_Track_Store::$saved[13]['questions']['Slack handle'] ), WPCPM_Track_Store::$saved[13]['questions']['Slack handle']['learn_lesson_id'] ),
    array( 'redirect', array( 'Hours', 'Slack name', 'Slack handle', 'Your blog', 'Profile link' ), false, 4001 ) );

WPCPM_Track_Store::$saved = array();
$plain = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Plain', 'wpcpm_label' => 'Plain', 'wpcpm_type' => 'text', 'wpcpm_group' => 'onboarding', 'wpcpm_lesson' => 0 ) );

WPCPM_Track_Store::$saved = array();
$lesson_number = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Posts written', 'wpcpm_label' => 'How many posts you wrote', 'wpcpm_type' => 'number', 'wpcpm_group' => 'project', 'wpcpm_lesson' => 4011 ) );

ck( 'a Number added under a lesson carries the lesson and its heading as any question does, and the starting limits as well',
    array( $lesson_number[0], $lesson_number[2]['status'] ?? 'no flash', WPCPM_Track_Store::$saved[13]['questions']['Posts written'] ?? 'not saved' ),
    array( 'redirect', 'success', array( 'type' => 'number', 'label' => 'How many posts you wrote', 'group' => 'project', 'airtable_type' => 'number', 'min' => 0, 'max' => 100, 'step' => 1, 'learn_lesson_id' => 4011, 'lead' => 'Write your first post' ) ) );

ck( 'None is no lesson: the question is added as before',array( $plain[0], array_key_exists( 'learn_lesson_id', WPCPM_Track_Store::$saved[13]['questions']['Plain'] ) ), array( 'redirect', false ) );

WPCPM_Track_Store::$saved = array();
$dup = press_editor( 'handle_add', array( 'track' => 13, 'wpcpm_column' => 'Hours', 'wpcpm_label' => 'Again', 'wpcpm_type' => 'text', 'wpcpm_group' => 'onboarding', 'wpcpm_lesson' => 4001 ) );

ck( 'a refused add carries the lesson back with what was typed', array( $dup[0], $dup[2]['question_values']['lesson'] ), array( 'redirect', 4001 ) );

// Learn renders a title with its entities in it. The client decodes them once, into the words a
// person reads, and the screen escapes them once on the way out: a title drawn raw would be
// markup from another site, and one escaped twice would read `&amp;` to everybody (the final
// review of T3c).
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
$GLOBALS['transients'] = array();
structure_answer( 500001, array( 'Onboarding' => array( array( 4003, 'Design &amp; Build &#8217;26' ) ) ) );
ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$entities = ob_get_clean();

ck( 'a lesson title Learn renders with entities is listed as its characters, escaped once and no more',
    array(
        substr_count( $entities, "<span class=\"wpcpm-lesson__title\">Design &amp; Build \u{2019}26</span>" ),
        substr_count( $entities, '&amp;amp;' ),
        substr_count( $entities, '&#8217;' ),
    ),
    array( 1, 0, 0 ) );

$_POST = array();
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );


echo "\n=== A question's Learn lesson (T3c) ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
course_answer( 'marketing', 500001, 'Marketing' );
structure_answer( 500001, array( 'Onboarding' => array( array( 4001, 'Join global Slack' ), array( 4002, 'Share your WordPress profile' ) ), 'Project' => array( array( 4011, 'Write your first post' ) ) ) );

$lessoned = WPCPM_Track_Builder::question_form( 13, 'Slack name' );

ck( 'the question\'s form carries the course\'s modules with their lessons, and whether the track has a course at all',
    array( array_column( $lessoned['lessons'], 'title' ), count( $lessoned['lessons'][0]['lessons'] ), $lessoned['learn'], $lessoned['course'] ),
    array( array( 'Onboarding', 'Project' ), 2, '', true ) );

$screen = question_screen( $lessoned );

ck( 'the screen offers the course\'s lessons in their modules after the heading row, None first, the stored one chosen',
    array(
        false !== strpos( $screen, '<tr><th scope="row"><label for="wpcpm_learn_lesson_id">Learn lesson</label></th><td><select id="wpcpm_learn_lesson_id" name="wpcpm_learn_lesson_id"><option value="0">None</option><optgroup label="Onboarding"><option value="4001" selected="selected">Join global Slack</option><option value="4002">Share your WordPress profile</option></optgroup><optgroup label="Project"><option value="4011">Write your first post</option></optgroup></select></td></tr>' ),
        strpos( $screen, 'name="wpcpm_lead"' ) < strpos( $screen, 'name="wpcpm_learn_lesson_id"' ),
        strpos( $screen, 'name="wpcpm_learn_lesson_id"' ) < strpos( $screen, 'name="wpcpm_subgroup"' ),
    ),
    array( true, true, true ) );

WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4999;
$gone = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );

ck( 'a stored lesson the course no longer has is shown as such, chosen, so it can be seen and cleared',
    array( substr_count( $gone, '<option value="0">None</option><option value="4999" selected="selected">Lesson 4999, not in this course</option>' ), preg_match( '#<select id="wpcpm_learn_lesson_id".*?</select>#s', $gone, $lesson_select ) ? substr_count( $lesson_select[0], 'selected="selected"' ) : -1 ),
    array( 1, 1 ) );

$GLOBALS['transients'] = array();
unset( $GLOBALS['http']['https://learn.wordpress.org/wp-json/sensei-internal/v1/course-structure/500001'] );
$unread = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );

ck( 'when Learn cannot be read the row is the stored id as a number box, and says why',
    array( false !== strpos( $unread, '<input type="number" class="small-text" id="wpcpm_learn_lesson_id" name="wpcpm_learn_lesson_id" value="4999" />' ), false !== strpos( $unread, 'The lessons of the course could not be read from Learn' ), substr_count( $unread, '<select id="wpcpm_learn_lesson_id"' ) ),
    array( true, true, 0 ) );

unset( WPCPM_Track_Store::$tracks[13]['definition']['course_url'], WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] );
$no_course = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );

ck( 'with no course there is no row, and the stored lesson rides hidden so a save keeps it',
    array( substr_count( $no_course, 'Learn lesson' ), substr_count( $no_course, '<input type="hidden" name="wpcpm_learn_lesson_id" value="4999" />' ) ),
    array( 0, 1 ) );

$_POST  = array( 'wpcpm_type' => 'text', 'wpcpm_label' => 'Words', 'wpcpm_group' => 'onboarding', 'wpcpm_learn_lesson_id' => '4002' );
$chosen = WPCPM_Track_Editor::posted_question( array( 'type' => 'text', 'learn_lesson_id' => 4001 ) );
$_POST['wpcpm_learn_lesson_id'] = '0';
$none = WPCPM_Track_Editor::posted_question( array( 'type' => 'text', 'learn_lesson_id' => 4001 ) );
$_POST = array();

ck( 'posted_question() takes the lesson from its box, and None clears the one that was stored',
    array( $chosen['learn_lesson_id'], array_key_exists( 'learn_lesson_id', $none ) ), array( 4002, false ) );

// Publishing fixes a question's column, control and choices, because Airtable holds what students
// wrote in that shape. Which lesson it reports on is none of those, so the row stays a select on a
// published question, and a refused save redraws the lesson that was typed (the final review of T3c).
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$tracks[13]['state']     = 'published';
WPCPM_Track_Store::$tracks[13]['published'] = WPCPM_Track_Store::$tracks[13]['definition'];
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
course_answer( 'marketing', 500001, 'Marketing' );
structure_answer( 500001, array( 'Onboarding' => array( array( 4001, 'Join global Slack' ), array( 4002, 'Share your WordPress profile' ) ) ) );

$locked_lesson = question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) );
$locked_typed  = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Slack name' ),
	array( 'status' => 'error', 'message' => 'One column, one question.', 'question_values' => array( 'column' => 'Slack name', 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding', 'learn_lesson_id' => 4002 ) )
);

ck( 'a published question\'s lesson is still a select with the stored one chosen, and a refused save redraws the lesson that was typed',
    array(
        WPCPM_Track_Builder::question_form( 13, 'Slack name' )['locked'],
        substr_count( $locked_lesson, '<select id="wpcpm_learn_lesson_id" name="wpcpm_learn_lesson_id">' ),
        substr_count( $locked_lesson, '<option value="4001" selected="selected">Join global Slack</option>' ),
        substr_count( $locked_typed, '<option value="4002" selected="selected">Share your WordPress profile</option>' ),
        substr_count( $locked_typed, 'selected="selected">Join global Slack' ),
    ),
    array( true, 1, 1, 1, 0 ) );

$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );


echo "\n=== New track from a Learn course link (T3c) ===\n";

WPCPM_Track_Store::$tracks  = array( 13 => editable_track() );
WPCPM_Track_Store::$created = array();
WPCPM_Track_Store::$errors  = array();
$GLOBALS['transients']      = array();
$GLOBALS['http']            = array();
$GLOBALS['nonce']           = WPCPM_Track_Builder::ACTION_NEW;
course_answer( 'wordpress-credits-designer', 403425, 'WordPress Credits &#8211; Designer Track' );

$from_link = press_new( array( 'wpcpm_label' => '', 'wpcpm_status' => 'Designer Track 2', 'wpcpm_key' => 'design-2', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/wordpress-credits-designer/' ) );

ck( 'a link that resolves fills the course and, with the name left empty, the name from the course\'s title',
    array( $from_link[0], $from_link[2]['status'], WPCPM_Track_Store::$created[0] ),
    array( 'redirect', 'success', array( 'schema_version' => 1, 'status' => 'Designer Track 2', 'key' => 'design-2', 'label' => "WordPress Credits \u{2013} Designer Track", 'hue' => 'blue', 'questions' => array(), 'course_url' => 'https://learn.wordpress.org/course/wordpress-credits-designer/', 'learn_course_id' => 403425 ) ) );

WPCPM_Track_Store::$created = array();
$named = press_new( array( 'wpcpm_label' => 'My own name', 'wpcpm_status' => 'Designer Track 2', 'wpcpm_key' => 'design-2', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/wordpress-credits-designer/' ) );

ck( 'a name that was typed is kept over the course\'s title', WPCPM_Track_Store::$created[0]['label'], 'My own name' );

WPCPM_Track_Store::$created = array();
$GLOBALS['transients']      = array();
$GLOBALS['http']            = array();
$unresolved = press_new( array( 'wpcpm_label' => 'Blank Track', 'wpcpm_status' => 'Blank Track', 'wpcpm_key' => 'blank', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/nowhere/' ) );

ck( 'a link that does not resolve is kept, with no course id, and the notice says so',
    array( $unresolved[0], $unresolved[2]['status'], false !== strpos( $unresolved[2]['message'], 'The course page could not be read' ), WPCPM_Track_Store::$created[0]['course_url'], array_key_exists( 'learn_course_id', WPCPM_Track_Store::$created[0] ) ),
    array( 'redirect', 'warning', true, 'https://learn.wordpress.org/course/nowhere/', false ) );

WPCPM_Track_Store::$created = array();
// The real check() runs validate(), which refuses an empty name; the stand-in refuses what it is told.
WPCPM_Track_Store::$errors  = array( array( 'code' => 'label_empty', 'message' => 'The track needs a name.' ) );
$nameless = press_new( array( 'wpcpm_label' => '', 'wpcpm_status' => 'Blank Track', 'wpcpm_key' => 'blank', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/nowhere/' ) );
WPCPM_Track_Store::$errors  = array();

ck( 'with no name and a link that does not resolve, the store\'s own refusal comes back with what was typed, the link included',
    array( $nameless[0], $nameless[2]['status'], $nameless[2]['values']['course_url'], WPCPM_Track_Store::$created ),
    array( 'redirect', 'error', 'https://learn.wordpress.org/course/nowhere/', array() ) );

ob_start();
WPCPM_Track_Builder_Screen::render_new( array( 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array( 'status' => 'error', 'message' => 'The track needs a name.', 'values' => array( 'label' => '', 'status' => 'Blank Track', 'key' => 'blank', 'course_url' => 'https://learn.wordpress.org/course/nowhere/' ) ) ) );
$new_form = ob_get_clean();

ck( 'the New track form offers the course link after the key and redraws what was typed',
    array(
        false !== strpos( $new_form, '<label for="wpcpm_course_url">Learn course</label>' ),
        false !== strpos( $new_form, 'id="wpcpm_course_url" name="wpcpm_course_url" value="https://learn.wordpress.org/course/nowhere/"' ),
        strpos( $new_form, 'name="wpcpm_key"' ) < strpos( $new_form, 'name="wpcpm_course_url"' ),
        false !== strpos( $new_form, 'the name is taken from the course' ),
    ),
    array( true, true, true, true ) );

$_POST = array();
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();


echo "\n=== Lessons matched again when the course changes (T3c) ===\n";

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
course_answer( 'marketing', 500001, 'Marketing' );
course_answer( 'marketing-2', 500002, 'Marketing, second edition' );
structure_answer( 500002, array( 'Onboarding' => array( array( 5001, "Join Global Slack" ), array( 5002, 'Something else' ) ) ) );
$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$saved  = array();
WPCPM_Track_Store::$errors = array();
$_POST = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track', 'wpcpm_status' => 'Marketing Track', 'wpcpm_key' => 'marketing', 'wpcpm_course_url' => 'https://learn.wordpress.org/course/marketing-2/', 'wpcpm_hours_target' => '', 'wpcpm_hue' => 'blue' );

$changed = outcome( array( $tool, 'handle_save' ) );

ck( 'a save that resolves the link to another course matches each lessoned question by heading, clears the rest, and says which',
    array(
        $changed,
        WPCPM_Track_Store::$saved[13]['learn_course_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'],
        array_key_exists( 'learn_lesson_id', WPCPM_Track_Store::$saved[13]['questions']['Your blog'] ),
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], "The course changed. Matched to the new course's lessons by heading: Your Slack name. No longer pointing at a lesson: Your blog." ),
    ),
    array( 'redirect', 500002, 5001, false, 'warning', true ) );

// The notice above names both halves because this change had both. A change where every question
// found its lesson must not go on to say that some lost theirs, and one where none did must not
// say that some were matched: a sentence about an empty list reads as a fact about the track (the
// final review of T3c).
course_answer( 'marketing-4', 500004, 'Marketing, fourth edition' );
structure_answer( 500004, array( 'Onboarding' => array( array( 7001, 'Join global Slack' ), array( 7002, 'Your own blog' ) ) ) );
WPCPM_Track_Store::$tracks[13]['definition'] = editable_track()['definition'];
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['lead']             = 'Your own blog';
WPCPM_Track_Store::$saved  = array();
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/marketing-4/';
$every = outcome( array( $tool, 'handle_save' ) );

ck( 'a change where every lessoned question finds its lesson says only that, and nothing about questions losing one',
    array(
        $every,
        WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Your blog']['learn_lesson_id'],
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], "The course changed. Matched to the new course's lessons by heading: Your Slack name, Your blog." ),
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'No longer pointing at a lesson' ),
    ),
    array( 'redirect', 7001, 7002, 'success', true, false ) );

course_answer( 'marketing-5', 500005, 'Marketing, fifth edition' );
structure_answer( 500005, array( 'Onboarding' => array( array( 9001, 'A course of another shape entirely' ) ) ) );
WPCPM_Track_Store::$tracks[13]['definition'] = editable_track()['definition'];
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['lead']             = 'Your own blog';
WPCPM_Track_Store::$saved  = array();
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/marketing-5/';
$nothing = outcome( array( $tool, 'handle_save' ) );

ck( 'and one where none of them does names them all as losing their lesson, and says nothing about matches',
    array(
        $nothing,
        array_key_exists( 'learn_lesson_id', WPCPM_Track_Store::$saved[13]['questions']['Slack name'] ),
        array_key_exists( 'learn_lesson_id', WPCPM_Track_Store::$saved[13]['questions']['Your blog'] ),
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'The course changed. No longer pointing at a lesson: Your Slack name, Your blog.' ),
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'Matched to' ),
    ),
    array( 'redirect', false, false, 'warning', true, false ) );

// The stand-in keeps what a save stored, as the real store does, so each scenario starts from the
// same track again.
WPCPM_Track_Store::$tracks[13]['definition'] = editable_track()['definition'];
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$saved  = array();
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/marketing/';
$same = outcome( array( $tool, 'handle_save' ) );

ck( 'the same course again leaves every lesson as it was',
    array( $same, WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'], WPCPM_Track_Store::$saved[13]['questions']['Your blog']['learn_lesson_id'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'] ),
    array( 'redirect', 4001, 4242, 'success' ) );

course_answer( 'marketing-3', 500003, 'Marketing, third edition' );
WPCPM_Track_Store::$tracks[13]['definition'] = editable_track()['definition'];
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$saved  = array();
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/marketing-3/';
$unread = outcome( array( $tool, 'handle_save' ) );

// The course change is held back, not half made: were the new course stored while the questions
// kept the old course's lessons, the next save would see the same course on both sides and never
// re-match, and every lessoned question would read "not in this course" for good (the final
// review of T3c).
ck( 'a new course whose lessons cannot be read is not stored at all: the link, the course and every lesson stay as they were, and the notice says to try again',
    array(
        $unread,
        WPCPM_Track_Store::$saved[13]['course_url'],
        WPCPM_Track_Store::$saved[13]['learn_course_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Your blog']['learn_lesson_id'],
        WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'],
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], 'The course was not changed: the lessons of the new course could not be read from Learn, so the questions could not be matched to it. Try again once Learn answers.' ),
    ),
    array( 'redirect', 'https://learn.wordpress.org/course/marketing/', 500001, 4001, 4242, 'warning', true ) );

structure_answer( 500003, array( 'Onboarding' => array( array( 6001, 'Join Global Slack' ), array( 6002, 'Something newer' ) ) ) );
WPCPM_Track_Store::$saved = array();
$answered                 = outcome( array( $tool, 'handle_save' ) );

ck( 'and the same save once Learn answers makes the change and matches the lessons then',
    array(
        $answered,
        WPCPM_Track_Store::$saved[13]['course_url'],
        WPCPM_Track_Store::$saved[13]['learn_course_id'],
        WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'],
        array_key_exists( 'learn_lesson_id', WPCPM_Track_Store::$saved[13]['questions']['Your blog'] ),
        false !== strpos( WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'], "The course changed. Matched to the new course's lessons by heading: Your Slack name. No longer pointing at a lesson: Your blog." ),
    ),
    array( 'redirect', 'https://learn.wordpress.org/course/marketing-3/', 500003, 6001, false, true ) );

WPCPM_Track_Store::$tracks[13]['definition'] = editable_track()['definition'];
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['lead']            = 'Join global Slack';
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Slack name']['learn_lesson_id'] = 4001;
WPCPM_Track_Store::$saved  = array();
$_POST['wpcpm_course_url'] = '';
$cleared = outcome( array( $tool, 'handle_save' ) );

ck( 'clearing the course leaves the lessons alone', array( $cleared, WPCPM_Track_Store::$saved[13]['questions']['Slack name']['learn_lesson_id'], array_key_exists( 'learn_course_id', WPCPM_Track_Store::$saved[13] ) ), array( 'redirect', 4001, false ) );

$_POST = array();
$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );

echo "\n=== T3b's leftovers: one date helper (T3c) ===\n";

$GLOBALS['users'] = array( 7 => 'A Manager' );

ck( 'one helper says when and who for the list, History and the log: a person, somebody since removed, and the site itself for a save with nobody signed in',
    array( WPCPM_Track_Builder_Screen::when_and_who( 1788000000, 7 ), WPCPM_Track_Builder_Screen::when_and_who( 1788000000, 999 ), WPCPM_Track_Builder_Screen::when_and_who( 1788000000, 0 ) ),
    array( gmdate( 'Y-m-d H:i', 1788000000 ) . ' by A Manager', gmdate( 'Y-m-d H:i', 1788000000 ) . ' by somebody since removed', gmdate( 'Y-m-d H:i', 1788000000 ) . ' by the site itself' ) );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['revisions'] = array( array( 'id' => 101, 'at' => 1788000000, 'by' => 0, 'definition' => WPCPM_Track_Store::$tracks[13]['definition'] ) );
WPCPM_Track_Store::$tracks[13]['log']       = array( array( 'at' => 1788050000, 'by' => 0, 'did' => 'publish' ) );
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$by_site = ob_get_clean();
$_GET = array();

ck( 'History says so for a save and a publish by the site itself',
    array( substr_count( $by_site, ' by the site itself</p>' ), substr_count( $by_site, '<li>Published, ' . gmdate( 'Y-m-d H:i', 1788050000 ) . ' by the site itself</li>' ) ), array( 1, 1 ) );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );


echo "\n=== T3b's leftovers: History's other words, and a store that refuses to create a post (T3c) ===\n";

$GLOBALS['users'] = array( 7 => 'A Manager' );

$c = array( 'schema_version' => 1, 'key' => 'marketing', 'status' => 'Marketing Track', 'label' => 'Marketing Track', 'hue' => 'pink', 'questions' => array(
	'Hours'      => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours', 'min' => 0, 'max' => 1000, 'step' => 1 ),
	'Slack name' => array( 'type' => 'text', 'label' => 'Your Slack name', 'group' => 'onboarding' ),
	'Your blog'  => array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding' ),
) );
$b = $c;
unset( $b['questions']['Slack name'] );
$b['questions'] = array_reverse( $b['questions'], true );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition'] = $b;
WPCPM_Track_Store::$tracks[13]['revisions']  = array(
	array( 'id' => 103, 'at' => 1788200000, 'by' => 7, 'definition' => $b ),
	array( 'id' => 102, 'at' => 1788100000, 'by' => 7, 'definition' => $b ),
	array( 'id' => 101, 'at' => 1788000000, 'by' => 7, 'definition' => $c ),
);
WPCPM_Track_Store::$tracks[13]['log'] = array(
	array( 'at' => 1788050000, 'by' => 7, 'did' => 'publish' ),
	array( 'at' => 1788060000, 'by' => 7, 'did' => 'unpublish' ),
	array( 'at' => 1788070000, 'by' => 7, 'did' => 'switch_definition' ),
	array( 'at' => 1788080000, 'by' => 7, 'did' => 'switch_builtin' ),
	array( 'at' => 1788090000, 'by' => 7, 'did' => 'archive' ),
);
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$words_page = ob_get_clean();
$_GET = array();

ck( 'History names an unpublish and both switches, prints a word it has no words for as it is, and says when a save changed nothing, removed a column or moved one',
    array(
        substr_count( $words_page, '<li>Unpublished, ' ),
        substr_count( $words_page, '<li>Switched to run from its definition, ' ),
        substr_count( $words_page, '<li>Switched back to its hand-written form, ' ),
        substr_count( $words_page, '<li>archive, ' ),
        substr_count( $words_page, 'Nothing in the definition changed.' ),
        substr_count( $words_page, '<li>Removed: <code>Slack name</code></li>' ),
        substr_count( $words_page, '<li>Moved: <code>' ),
    ),
    array( 1, 1, 1, 1, 1, 1, 1 ) );

$GLOBALS['nonce']           = WPCPM_Track_Builder::ACTION_NEW;
$GLOBALS['can_manage']      = true;
WPCPM_Track_Store::$tracks  = array( 13 => editable_track() );
WPCPM_Track_Store::$errors  = array();
WPCPM_Track_Store::$created = array();
WPCPM_Track_Store::$refuse  = new WP_Error( 'wpcpm_track_insert', 'The post could not be created.' );
$refused_new = press_new( array( 'wpcpm_label' => 'Blank Track', 'wpcpm_status' => 'Blank Track', 'wpcpm_key' => 'blank' ) );

$GLOBALS['nonce']              = WPCPM_Track_Builder::ACTION_DUPLICATE;
WPCPM_Track_Store::$duplicated = array();
$_POST                         = array( 'track' => 13, 'wpcpm_label' => 'A Copy', 'wpcpm_status' => 'Copied Track', 'wpcpm_key' => 'copy' );
$refused_copy                  = array( outcome( array( $tool, 'handle_duplicate' ) ), $GLOBALS['last_redirect'], WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] );
$_POST                         = array();
WPCPM_Track_Store::$refuse     = null;

ck( 'a store that refuses to create the post, on New track and on Duplicate, sends the form back with its reason and what was typed',
    array(
        $refused_new[0], $refused_new[1], $refused_new[2]['status'], $refused_new[2]['message'], $refused_new[2]['values']['key'], WPCPM_Track_Store::$created,
        $refused_copy[0], $refused_copy[1], $refused_copy[2]['status'], $refused_copy[2]['message'], $refused_copy[2]['values']['label'], WPCPM_Track_Store::$duplicated,
    ),
    array(
        'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_new=1', 'error', 'The post could not be created.', 'blank', array(),
        'redirect', 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_duplicate=13', 'error', 'The post could not be created.', 'A Copy', array(),
    ) );

echo "\n=== A copy starts with no Learn course and no hours target (BUILDER-9) ===\n";

// The deep check of 1.109.1, BUILDER-9: Duplicate replaced the name, the status, the key and the hue
// and kept everything else, so a copy pointed at its original's Learn course and hours target, where
// the design's section 5 says the course starts empty and the duplicate form asks for neither.
// Every question still comes, its lesson included: a lesson of no course is what the question's
// screen already shows (the design's section 5).
WPCPM_Track_Store::$tracks     = array(
	11 => array(
		'definition' => array(
			'schema_version'  => 1,
			'key'             => '150h',
			'status'          => 'In Sensei',
			'label'           => 'WordPress Credits Program 150h',
			'course_url'      => 'https://learn.wordpress.org/course/wordpress-credits/',
			'learn_course_id' => 297853,
			'hours_target'    => 150,
			'hue'             => 'blue',
			'questions'       => array( 'Your blog' => array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding', 'learn_lesson_id' => 4242 ) ),
		),
		'state'      => 'published',
		'log'        => array(),
		'published'  => array( 'key' => '150h' ),
	),
);
WPCPM_Track_Store::$errors     = array();
WPCPM_Track_Store::$refuse     = null;
WPCPM_Track_Store::$duplicated = array();
$GLOBALS['can_manage']         = true;
$GLOBALS['nonce']              = WPCPM_Track_Builder::ACTION_DUPLICATE;
$_POST                         = array( 'track' => 11, 'wpcpm_label' => 'Spanish Track', 'wpcpm_status' => 'Spanish Track', 'wpcpm_key' => 'spanish' );
$copied                        = outcome( array( $tool, 'handle_duplicate' ) );
$copy                          = WPCPM_Track_Store::$duplicated[0][1] ?? array();

ob_start();
WPCPM_Track_Builder_Screen::render_duplicate( array( 'form' => WPCPM_Track_Builder::duplicate_form( 11 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$copying = ob_get_clean();

ck( 'the copy has its three of its own, every question with its lesson, and no course link, course id or hours target; the form says so',
    array(
        $copied,
        array( $copy['label'] ?? '', $copy['status'] ?? '', $copy['key'] ?? '' ),
        $copy['questions'] ?? array(),
        array_key_exists( 'course_url', $copy ),
        array_key_exists( 'learn_course_id', $copy ),
        array_key_exists( 'hours_target', $copy ),
        substr_count( $copying, '<p>Copying WordPress Credits Program 150h. Its questions come with the copy. A name, a status and a key of its own are asked for below; the copy starts with no Learn course, no hours target, no partners and no partners&#039; narrative, which are set on its page.</p>' ),
    ),
    array(
        'redirect',
        array( 'Spanish Track', 'Spanish Track', 'spanish' ),
        array( 'Your blog' => array( 'type' => 'url', 'label' => 'Your blog', 'group' => 'onboarding', 'learn_lesson_id' => 4242 ) ),
        false,
        false,
        false,
        1,
    ) );

$GLOBALS['nonce'] = '';
$_POST            = array();

echo "\n=== A refused Save keeps what the person emptied, empty (BUILDER-6) ===\n";

// The deep check of 1.109.1, BUILDER-6: a refused Save flashed the definition built from the post,
// which has no course link and no hours target once their boxes are emptied, so the form drew
// both boxes from the stored track again, and the Save that followed the refusal put them back.
WPCPM_Track_Store::$tracks                                      = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$tracks[13]['definition']['hours_target']    = 150;
WPCPM_Track_Store::$errors                                      = array( array( 'code' => 'status_taken', 'message' => 'Another track already has this status.' ) );
WPCPM_Track_Store::$saved                                       = array();
WPCPM_Flash::$set                                               = array();
$GLOBALS['can_manage']                                          = true;
$GLOBALS['nonce']                                               = WPCPM_Track_Builder::ACTION_SAVE;
$_POST                                                          = array(
	'track'              => 13,
	'wpcpm_label'        => 'Marketing Track',
	'wpcpm_status'       => 'In Sensei',
	'wpcpm_key'          => 'marketing',
	'wpcpm_course_url'   => '',
	'wpcpm_hours_target' => '',
	'wpcpm_hue'          => 'blue',
);
$refused_save  = outcome( array( $tool, 'handle_save' ) );
$refused_flash = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $refused_flash ) );
$refused_form = ob_get_clean();

// The person corrects the status and presses Save on the form as it came back.
WPCPM_Track_Store::$errors = array();
$_POST['wpcpm_status']     = 'Marketing Track';
$_POST['wpcpm_course_url'] = preg_match( '/id="wpcpm_course_url" name="wpcpm_course_url" value="([^"]*)"/', $refused_form, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : 'not drawn';
$_POST['wpcpm_hours_target'] = preg_match( '/id="wpcpm_hours_target" name="wpcpm_hours_target" value="([^"]*)"/', $refused_form, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : 'not drawn';
$saved_after = outcome( array( $tool, 'handle_save' ) );

ck( 'the form comes back with the course link and the hours target as the person emptied them, and the Save that follows stores neither',
    array(
        $refused_save,
        array_key_exists( 'course_url', $refused_flash['values'] ?? array() ) ? $refused_flash['values']['course_url'] : 'absent',
        array_key_exists( 'hours_target', $refused_flash['values'] ?? array() ) ? $refused_flash['values']['hours_target'] : 'absent',
        substr_count( $refused_form, 'id="wpcpm_status" name="wpcpm_status" value="In Sensei"' ),
        $_POST['wpcpm_course_url'],
        $_POST['wpcpm_hours_target'],
        $saved_after,
        array_key_exists( 'course_url', WPCPM_Track_Store::$saved[13] ?? array() ),
        array_key_exists( 'learn_course_id', WPCPM_Track_Store::$saved[13] ?? array() ),
        array_key_exists( 'hours_target', WPCPM_Track_Store::$saved[13] ?? array() ),
    ),
    array( 'redirect', '', '', 1, '', '', 'redirect', false, false, false ) );

$GLOBALS['nonce'] = '';
$_POST            = array();

echo "\n=== A move the page asked for in the background is answered, refusal and all (BUILDER-4) ===\n";

// The deep check of 1.109.1, BUILDER-4: a background move the store refused, or one on a track gone
// since the page was drawn, went through redirect_back(). The script followed the redirect, read the
// Track Builder's page where it wanted JSON and kept the row where it had moved it, and the page it
// followed took the refusal's notice, so nobody read it. Here the store refuses the save, as the
// real one does when the definition holds a value it cannot write back (bin/test-handlers.php runs
// that refusal through the real store).
$GLOBALS['can_manage']          = true;
$GLOBALS['nonce']               = WPCPM_Track_Editor::ACTION_MOVE;
WPCPM_Track_Store::$tracks      = array( 13 => editable_track() );
WPCPM_Track_Store::$refuse_save = new WP_Error( 'wpcpm_track_unencodable', 'The track was not saved: one of its values cannot be stored.' );
WPCPM_Track_Store::$saved       = array();
$background_moves               = array();

foreach ( array( 'refused by the store' => 13, 'on a track since deleted' => 404 ) as $case => $moved_id ) {
	$GLOBALS['json_status']      = 'none';
	$answer                      = press_editor( 'handle_move', array( 'track' => $moved_id, 'wpcpm_question' => 'Your blog', 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' ) );
	$background_moves[ $case ] = array( $answer, $GLOBALS['json_status'], WPCPM_Flash::$set );
}

ck( 'each is answered as a refusal, with its reason and a status the script reads as one, and no notice is set for a page nobody sees',
    array( $background_moves, WPCPM_Track_Store::$saved ),
    array(
        array(
            'refused by the store'     => array( array( 'json', array( 'success' => false, 'data' => array( 'message' => 'The track was not saved: one of its values cannot be stored.' ) ) ), 409, array() ),
            'on a track since deleted' => array( array( 'json', array( 'success' => false, 'data' => array( 'message' => 'That track does not exist.' ) ) ), 404, array() ),
        ),
        array(),
    ) );

WPCPM_Track_Store::$refuse_save = null;

$script = (string) file_get_contents( __DIR__ . '/../assets/js/track-editor.js' );

// The script's half, read from its source, since no suite here runs JavaScript: an answer that is
// not the order the store kept puts the row back, and the refusal is shown on the page, in words
// set as text; not only spoken to a screen reader (the probe that proved BUILDER-4 ran the script
// under node, and the fix was run against it the same way).
ck( 'and the script shows the refusal on the page, as text, for any answer that is not the kept order',
    array(
        false !== strpos( $script, "notice.className = 'notice notice-error inline wpcpm-questions__refused';" ),
        false !== strpos( $script, 'message.textContent = ' ),
        false !== strpos( $script, 'innerHTML' ),
        false !== strpos( $script, 'response.redirected' ),
    ),
    array( true, true, false, true ) );

$GLOBALS['nonce'] = '';
$_POST            = array();

echo "\n=== Publishing that creates columns waits for the track's name, typed (PUBLISH-LEARN-3) ===\n";

// The deep check of 1.109.1, PUBLISH-LEARN-3, and the product owner, 23 September 2026: one press of
// a link-styled button created the preflight's whole list of columns in the live base, which the
// site can never remove, where the design's section 6 asks for the track's name typed to confirm
// whenever anything will be created. With nothing to create, Publish stays one press.
$confirm_flight = array(
	'refusals'    => array(),
	'warnings'    => array(),
	'columns'     => array( 'create' => array( 'Brand new', 'Second new' ), 'ready' => array( 'Hours' ), 'detail' => array() ),
	'choices'     => array( 'reports' => 'ok', 'students' => 'ok' ),
	'fields'      => array( 'now' => 120, 'after' => 122 ),
	'adds_status' => true,
	'ready'       => true,
	'definition'  => editable_track()['definition'],
);
$nothing_flight                      = $confirm_flight;
$nothing_flight['columns']['create'] = array();

/**
 * The publish screen of a draft of somebody's own, as it is drawn for a preflight.
 *
 * @param array  $flight   What the preflight answered.
 * @param bool   $can_make Whether a schema token is configured.
 * @param string $label    The track's name.
 * @return string
 */
function publish_screen( array $flight, $can_make, $label = 'Marketing Track' ) {
	ob_start();
	WPCPM_Track_Builder_Screen::render_publish(
		array(
			'track'     => 13,
			'label'     => $label,
			'state'     => 'draft',
			'preflight' => $flight,
			'checklist' => array(),
			'can_make'  => $can_make,
			'url'       => '',
			'flash'     => array(),
		)
	);

	return ob_get_clean();
}

$asks      = publish_screen( $confirm_flight, true );
$one_press = publish_screen( $nothing_flight, true );
$marked    = publish_screen( $confirm_flight, true, 'Marketing <b>Track</b>' );

// The box takes the name as typed: no browser's capitalizing, correcting or checking of it, since
// the handler compares it exactly (the fix round of PUBLISH-LEARN-3).
ck( 'with columns to create, Publish comes with a box for the track\'s name, labeled with the count and the name; with none, it is one press as before',
    array(
        substr_count( $asks, 'name="wpcpm_confirm"' ),
        false !== strpos( $asks, '<label for="wpcpm-confirm-13">Publishing creates 2 columns in Airtable, and the site can never remove them. To go ahead, type the name of the track, Marketing Track:</label> <input type="text" class="regular-text" id="wpcpm-confirm-13" name="wpcpm_confirm" value="" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" required /> <button type="submit" class="button button-primary">Publish this track</button>' ),
        substr_count( $asks, 'name="action" value="wpcpm_track_publish"' ),
        substr_count( $one_press, 'name="wpcpm_confirm"' ),
        substr_count( $one_press, 'name="action" value="wpcpm_track_publish"' ),
        substr_count( $one_press, 'Publish this track' ),
        false !== strpos( $marked, 'type the name of the track, Marketing &lt;b&gt;Track&lt;/b&gt;:' ),
        substr_count( $marked, '<b>' ),
    ),
    array( 1, true, 1, 0, 1, 1, true, 0 ) );

$confirm_tool                = new WPCPM_Track_Builder();
WPCPM_Track_Store::$tracks   = array( 13 => editable_track() );
WPCPM_Track_Publish::$flight = $confirm_flight;
WPCPM_Track_Publish::$answer = null;
WPCPM_Settings::$schema      = true;
$GLOBALS['can_manage']       = true;
$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_PUBLISH;
$typed_presses               = array();

foreach ( array(
	'nothing typed'            => null,
	'another name'             => 'Marketing',
	'the name in another case' => 'marketing track',
	'the name'                 => ' Marketing Track ',
) as $case => $typed ) {
	WPCPM_Track_Publish::$ran = array();
	WPCPM_Flash::$set         = array();
	$_POST                    = null === $typed ? array( 'track' => 13 ) : array( 'track' => 13, 'wpcpm_confirm' => $typed, 'wpcpm_confirm_columns' => array( 'Brand new', 'Second new' ) );
	$typed_presses[ $case ]   = array( outcome( array( $confirm_tool, 'handle_publish' ) ), count( WPCPM_Track_Publish::$ran ), WPCPM_Flash::$set['track-builder']['status'] ?? '', $GLOBALS['last_redirect'] );
}

$back_here = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_publish=13';

ck( 'a press whose text is not the track\'s name creates nothing and comes back to the publish screen; the name itself publishes',
    $typed_presses,
    array(
        'nothing typed'            => array( 'redirect', 0, 'error', $back_here ),
        'another name'             => array( 'redirect', 0, 'error', $back_here ),
        'the name in another case' => array( 'redirect', 0, 'error', $back_here ),
        'the name'                 => array( 'redirect', 1, 'success', $back_here ),
    ) );

// The fix round of PUBLISH-LEARN-3: the name consented to "some columns", not the ones listed. The
// page carries the columns it listed, and a press is refused when they are not what the preflight
// would create now, in any order, so a column added since the page was drawn is never made on a
// consent given for another list. Compared only, never stored.
$listed_screen = publish_screen( $confirm_flight, true, 'Marketing Track' );
$quoted_flight = $confirm_flight;
$quoted_flight['columns']['create'] = array( 'Say "hi" <b>' );
$quoted_screen = publish_screen( $quoted_flight, true );

ck( 'the box\'s form carries the columns the screen lists, one hidden field each, escaped',
    array(
        substr_count( $listed_screen, '<input type="hidden" name="wpcpm_confirm_columns[]" value="Brand new" />' ),
        substr_count( $listed_screen, '<input type="hidden" name="wpcpm_confirm_columns[]" value="Second new" />' ),
        substr_count( $listed_screen, 'name="wpcpm_confirm_columns[]"' ),
        substr_count( $quoted_screen, '<input type="hidden" name="wpcpm_confirm_columns[]" value="Say &quot;hi&quot; &lt;b&gt;" />' ),
        substr_count( $quoted_screen, '<b>' ),
    ),
    array( 1, 1, 2, 1, 0 ) );

$listed_presses = array();

foreach ( array(
	'the same columns in another order'     => array( 'Second new', 'Brand new' ),
	'one column added and one taken away'   => array( 'Brand new', 'Third new' ),
	'no columns listed, as an older page'   => null,
) as $case => $listed ) {
	WPCPM_Track_Publish::$flight = $confirm_flight;
	WPCPM_Track_Publish::$ran    = array();
	WPCPM_Flash::$set            = array();
	$_POST                       = null === $listed ? array( 'track' => 13, 'wpcpm_confirm' => 'Marketing Track' ) : array( 'track' => 13, 'wpcpm_confirm' => 'Marketing Track', 'wpcpm_confirm_columns' => $listed );
	$listed_presses[ $case ]     = array( outcome( array( $confirm_tool, 'handle_publish' ) ), count( WPCPM_Track_Publish::$ran ), WPCPM_Flash::$set['track-builder']['message'] ?? '', $GLOBALS['last_redirect'] );
}

$changed = 'Nothing was published: the columns publishing would create are not the ones this page listed. Read the list again, then type the name of the track to publish it.';

ck( 'the same columns in another order publish; a list with one column added and one taken away, or none at all, publishes nothing and comes back to the publish screen to be read again',
    $listed_presses,
    array(
        'the same columns in another order'   => array( 'redirect', 1, 'The track is live, and 1 column was created in Airtable.', $back_here ),
        'one column added and one taken away' => array( 'redirect', 0, $changed, $back_here ),
        'no columns listed, as an older page' => array( 'redirect', 0, $changed, $back_here ),
    ) );

// The final wave, item 9: a column name may hold a tab, which the listed columns' pattern dropped,
// so a track with such a column could never be published; and `$` let a trailing newline through
// a pattern meant to take one line. The real pattern, through the reader as the real one reads.
$tabbed_flight                      = $confirm_flight;
$tabbed_flight['columns']['create'] = array( "Tab\tcolumn", 'Brand new' );
WPCPM_Track_Publish::$flight        = $tabbed_flight;
WPCPM_Track_Publish::$ran           = array();
WPCPM_Flash::$set                   = array();
$_POST                              = array( 'track' => 13, 'wpcpm_confirm' => 'Marketing Track', 'wpcpm_confirm_columns' => array( 'Brand new', "Tab\tcolumn" ) );

ck( 'a column whose name holds a tab is listed back whole, so the press that confirms it publishes',
    array( outcome( array( $confirm_tool, 'handle_publish' ) ), count( WPCPM_Track_Publish::$ran ), WPCPM_Flash::$set['track-builder']['status'] ?? '' ),
    array( 'redirect', 1, 'success' ) );

$_POST = array( 'wpcpm_confirm_columns' => array( "Brand new\n", "Tab\tcolumn", 'Brand new', "Two\nlines", "Carriage\rreturn", "Nul\0byte", str_repeat( 'x', 256 ) ) );

ck( 'and the pattern keeps one line of at most 255 characters, a tab in it allowed: a trailing newline, a line break inside, another control character or a longer name is dropped',
    WPCPM_Request::posted_list( WPCPM_Track_Builder::FIELD_CONFIRM_COLUMNS, WPCPM_Track_Builder::CONFIRM_COLUMN_PATTERN ),
    array( "Tab\tcolumn", 'Brand new' ) );

WPCPM_Track_Publish::$flight = $confirm_flight;
WPCPM_Track_Publish::$ran    = array();
$_POST                       = array( 'track' => 13 );
outcome( array( $confirm_tool, 'handle_publish' ) );
$refusal = WPCPM_Flash::$set['track-builder']['message'] ?? '';

ck( 'and the refusal says why, naming what to type',
    array( $refusal, WPCPM_Track_Publish::$ran ),
    array( 'Nothing was published. Publishing creates columns in Airtable that the site can never remove, so it waits for the name of the track, typed exactly as it is written: Marketing Track.', array() ) );

$one_press_runs = array();

// A preflight that refuses is not one of these: it ends the press in the handler, and run() is not
// asked at all (the final wave, item 14a, below).
foreach ( array(
	'nothing to create'          => array( $nothing_flight, true, null ),
	'no schema token to make any' => array( $confirm_flight, false, new WP_Error( 'wpcpm_track_columns_by_hand', 'This track needs columns the base does not have, and no schema token is configured.' ) ),
) as $case => $setup ) {
	WPCPM_Track_Publish::$flight = $setup[0];
	WPCPM_Settings::$schema      = $setup[1];
	WPCPM_Track_Publish::$answer = $setup[2];
	WPCPM_Track_Publish::$ran    = array();
	WPCPM_Flash::$set            = array();
	$_POST                       = array( 'track' => 13 );
	$one_press_runs[ $case ]     = array( outcome( array( $confirm_tool, 'handle_publish' ) ), count( WPCPM_Track_Publish::$ran ), WPCPM_Flash::$set['track-builder']['message'] ?? '' );
}

ck( 'with nothing the site would create it stays one press, and run() answers for itself',
    $one_press_runs,
    array(
        'nothing to create'           => array( 'redirect', 1, 'The track is live, and 1 column was created in Airtable.' ),
        'no schema token to make any' => array( 'redirect', 1, 'This track needs columns the base does not have, and no schema token is configured.' ),
    ) );

echo "\n=== One reading of the base a press: run() is handed the preflight the press was judged on (the final wave, items 3, 14a and 15) ===\n";

/**
 * Everything a publish press of track 13 reads and records, put back to a draft of its own named
 * Marketing Track, a schema token configured and the preflight given.
 *
 * @param array $flight What the handler's preflight reads.
 * @param array $post   What the press posts.
 */
function fresh_press( array $flight, array $post ) {
	WPCPM_Track_Store::$tracks       = array( 13 => editable_track() );
	WPCPM_Track_Publish::$flight     = $flight;
	WPCPM_Track_Publish::$answer     = null;
	WPCPM_Track_Publish::$second     = null;
	WPCPM_Track_Publish::$meanwhile  = null;
	WPCPM_Track_Publish::$ran        = array();
	WPCPM_Track_Publish::$handed     = array();
	WPCPM_Track_Publish::$preflights = 0;
	WPCPM_Settings::$schema          = true;
	WPCPM_Flash::$set                = array();
	$GLOBALS['can_manage']           = true;
	$GLOBALS['nonce']                = WPCPM_Track_Builder::ACTION_PUBLISH;
	$_POST                           = $post;
}

// Item 3: the columns the person confirmed are the columns created, because run() creates from the
// preflight the typed name and the listed columns were judged against, rather than reading its own.
fresh_press( $confirm_flight, array( 'track' => 13, 'wpcpm_confirm' => 'Marketing Track', 'wpcpm_confirm_columns' => array( 'Second new', 'Brand new' ) ) );

ck( 'a press that publishes hands run() the preflight its name and its columns were judged against, and the base is read once',
    array( outcome( array( $confirm_tool, 'handle_publish' ) ), WPCPM_Track_Publish::$handed, WPCPM_Track_Publish::$preflights ),
    array( 'redirect', array( $confirm_flight ), 1 ) );

// The press's own reading of the base failed, so the page asked for no
// name and the handler for none, and run(), handed nothing, read the base again: a second reading
// that answered created columns nobody confirmed. Shaped as the real preflight answers a base it
// could not read, while the second reading would find two columns to create.
$unreadable_flight = array(
	'refusals'    => array( array( 'code' => 'schema_unreadable', 'column' => '', 'message' => 'Airtable request failed (HTTP 503)' ) ),
	'warnings'    => array(),
	'columns'     => array( 'create' => array(), 'ready' => array(), 'detail' => array() ),
	'choices'     => array( 'reports' => 'missing', 'students' => 'missing' ),
	'fields'      => array( 'now' => 0, 'after' => 0 ),
	'adds_status' => true,
	'ready'       => false,
	'definition'  => null,
);

fresh_press( $unreadable_flight, array( 'track' => 13 ) );
WPCPM_Track_Publish::$second = $confirm_flight;

ck( 'a preflight that could not read the base ends the press with its refusal on the publish screen, and run() is not asked, though a second reading would answer',
    array( outcome( array( $confirm_tool, 'handle_publish' ) ), WPCPM_Track_Publish::$ran, WPCPM_Flash::$set['track-builder'] ?? array(), $GLOBALS['last_redirect'] ),
    array( 'redirect', array(), array( 'status' => 'error', 'message' => 'Airtable request failed (HTTP 503)' ), $back_here ) );

// Item 15 (the whole-branch review): the typed name was compared with a second read of the draft
// and not with the draft the preflight judged, which is the one that goes live, so a name saved
// in another tab between the two reads consented to a draft it never named.
$renamed_presses = array();

foreach ( array(
	'the name saved since the preflight' => 'Marketing Track, renamed',
	'the name the preflight judged'      => 'Marketing Track',
) as $case => $typed ) {
	fresh_press( $confirm_flight, array( 'track' => 13, 'wpcpm_confirm' => $typed, 'wpcpm_confirm_columns' => array( 'Brand new', 'Second new' ) ) );
	WPCPM_Track_Publish::$meanwhile = function () {
		WPCPM_Track_Store::$tracks[13]['definition']['label'] = 'Marketing Track, renamed';
	};

	$renamed_presses[ $case ] = array( outcome( array( $confirm_tool, 'handle_publish' ) ), count( WPCPM_Track_Publish::$ran ), WPCPM_Flash::$set['track-builder']['message'] ?? '' );
}

ck( 'the typed name is judged against the draft the preflight read, the one that goes live: a name saved in another tab since is refused, and the judged one publishes',
    $renamed_presses,
    array(
        'the name saved since the preflight' => array( 'redirect', 0, 'Nothing was published. Publishing creates columns in Airtable that the site can never remove, so it waits for the name of the track, typed exactly as it is written: Marketing Track.' ),
        'the name the preflight judged'      => array( 'redirect', 1, 'The track is live, and 1 column was created in Airtable.' ),
    ) );

WPCPM_Track_Publish::$flight    = array();
WPCPM_Track_Publish::$answer    = null;
WPCPM_Track_Publish::$second    = null;
WPCPM_Track_Publish::$meanwhile = null;
WPCPM_Settings::$schema         = true;
$GLOBALS['nonce']            = '';
$_POST                       = array();

echo "\n=== A live track whose status left Currently mentoring says so on its row (BUILDER-3) ===\n";

// The deep check of 1.109.1, BUILDER-3: a Settings page saved stale took a published track's status
// out of "Currently mentoring" while the Track Builder went on calling the track published, and the
// next students sync treated everybody on it as gone. The Settings save now keeps the status, and
// the list says so of any live track whose status is missing all the same, however it went.
$published_own               = editable_track();
$published_own['state']      = 'changed';
$published_own['published']  = $published_own['definition'];
// Its draft has a new status, not yet published: it still runs, and syncs, under the old one.
$published_own['definition']['status'] = 'Marketing Track, renamed';
$listed_own                  = $published_own;
$listed_own['definition']    = array_merge( $listed_own['definition'], array( 'key' => 'writing', 'status' => 'Writing Track', 'label' => 'Writing Track' ) );
$listed_own['published']     = $listed_own['definition'];
WPCPM_Track_Store::$tracks   = array(
	13 => $published_own,
	14 => $listed_own,
	11 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track' ),
		'state'      => 'published',
		'log'        => array(),
		'published'  => array( 'key' => '150h' ),
	),
);
WPCPM_Tracks::$live                         = array(
	'Marketing Track' => array( 'key' => 'marketing', 'label' => 'Marketing Track', 'post' => 13 ),
	'Writing Track'   => array( 'key' => 'writing', 'label' => 'Writing Track', 'post' => 14 ),
);
WPCPM_Settings::$values['student_statuses'] = array( 'Writing Track', 'Paused' );
$GLOBALS['opts']['wpcpm_tracks_skipped']    = array();

$unlisted_rows = WPCPM_Track_Builder::rows();

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => $unlisted_rows, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$unlisted_list = ob_get_clean();

WPCPM_Tracks::$live = array();
unset( WPCPM_Settings::$values['student_statuses'] );

ck( 'the live track whose status is missing is flagged, row and all, by the status it runs under rather than its draft\'s; the one listed is not, nor a published track the compiled index does not hold',
    array(
        array_column( $unlisted_rows, 'unlisted', 'id' ),
        substr_count( $unlisted_list, '<tr class="wpcpm-tracks__row wpcpm-tracks__row--unlisted">' ),
        substr_count( $unlisted_list, '<br /><span class="wpcpm-tracks__unlisted">Its status, &quot;Marketing Track&quot;, is not in &quot;Currently mentoring&quot; in Settings, so the next students sync treats everybody on this track as having left the program. Add it back there. <a href="https://example.test/administrator-dashboard/?view=settings#students-on-program">Open Students on the program</a></span>' ),
        substr_count( $unlisted_list, 'wpcpm-tracks__unlisted' ),
    ),
    array( array( 13 => 'Marketing Track', 14 => '', 11 => '' ), 1, 1, 1 ) );

echo "\n=== A new link held back comes back in its box (BUILDER-5, fix round) ===\n";

// The fix round of BUILDER-5: a new course link held back while Learn could not answer saved with no
// values flashed, so the box drew the old link again while the notice said to save the new one
// again then, and the next Save kept the old course. The typed link comes back in its box now.
WPCPM_Track_Store::$tracks                                      = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
unset( WPCPM_Track_Store::$tracks[13]['definition']['questions']['Your blog']['learn_lesson_id'] );
WPCPM_Track_Store::$errors = array();
WPCPM_Track_Store::$saved  = array();
WPCPM_Flash::$set          = array();
$GLOBALS['transients']     = array();
$GLOBALS['http']           = array();
$GLOBALS['can_manage']     = true;
$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
$_POST                     = array(
	'track'              => 13,
	'wpcpm_label'        => 'Marketing Track',
	'wpcpm_status'       => 'Marketing Track',
	'wpcpm_key'          => 'marketing',
	'wpcpm_course_url'   => 'https://learn.wordpress.org/course/another/',
	'wpcpm_hours_target' => '',
	'wpcpm_hue'          => 'blue',
);
$held_save   = outcome( array( $tool, 'handle_save' ) );
$held_flash  = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
$held_stored = WPCPM_Track_Store::$tracks[13]['definition']['course_url'];

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $held_flash ) );
$held_form = ob_get_clean();

// Learn answers now, and the person presses Save on the form as it came back.
course_answer( 'another', 600002, 'Another Course' );
$_POST['wpcpm_course_url'] = preg_match( '/id="wpcpm_course_url" name="wpcpm_course_url" value="([^"]*)"/', $held_form, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : 'not drawn';
WPCPM_Track_Store::$saved  = array();
$taken_save                = outcome( array( $tool, 'handle_save' ) );

ck( 'the held-back link comes back in its box, and the Save the notice asks for takes the new course once Learn answers',
    array(
        $held_save,
        $held_stored,
        $held_flash['status'] ?? '',
        $held_flash['values'] ?? 'no values',
        $_POST['wpcpm_course_url'],
        $taken_save,
        WPCPM_Track_Store::$saved[13]['course_url'] ?? '',
        WPCPM_Track_Store::$saved[13]['learn_course_id'] ?? 0,
    ),
    array(
        'redirect',
        'https://learn.wordpress.org/course/marketing/',
        'warning',
        array( 'course_url' => 'https://learn.wordpress.org/course/another/' ),
        'https://learn.wordpress.org/course/another/',
        'redirect',
        'https://learn.wordpress.org/course/another/',
        600002,
    ) );

// Its sibling (the final fix wave, item 14d): the new link resolves, but the new course's lessons
// cannot be read, so rematch_lessons() holds the change back to keep the questions' lessons in one
// course. The notice says to try again once Learn answers, and the box drew the old link again, so
// the Save it asks for kept the old course. A question under a lesson is what makes the re-match run.
course_answer( 'marketing-4', 500004, 'Marketing, fourth edition' );
WPCPM_Track_Store::$tracks                                      = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['course_url']      = 'https://learn.wordpress.org/course/marketing/';
WPCPM_Track_Store::$tracks[13]['definition']['learn_course_id'] = 500001;
WPCPM_Track_Store::$saved  = array();
WPCPM_Flash::$set          = array();
$_POST['wpcpm_course_url'] = 'https://learn.wordpress.org/course/marketing-4/';
$lessons_save              = outcome( array( $tool, 'handle_save' ) );
$lessons_flash             = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
$lessons_stored            = WPCPM_Track_Store::$tracks[13]['definition']['course_url'];

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $lessons_flash ) );
$lessons_form = ob_get_clean();

// Learn answers for the lessons now, and the person presses Save on the form as it came back.
structure_answer( 500004, array( 'Onboarding' => array( array( 4242, 'Your blog' ) ) ) );
$_POST['wpcpm_course_url'] = preg_match( '/id="wpcpm_course_url" name="wpcpm_course_url" value="([^"]*)"/', $lessons_form, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : 'not drawn';
WPCPM_Track_Store::$saved  = array();
$lessons_taken             = outcome( array( $tool, 'handle_save' ) );

ck( 'a new link whose course resolves but whose lessons cannot be read comes back in its box too, and the Save the notice asks for takes it once Learn answers',
    array(
        $lessons_save,
        $lessons_stored,
        $lessons_flash['status'] ?? '',
        false !== strpos( $lessons_flash['message'] ?? '', 'The course was not changed: the lessons of the new course could not be read from Learn' ),
        $lessons_flash['values'] ?? 'no values',
        $_POST['wpcpm_course_url'],
        $lessons_taken,
        WPCPM_Track_Store::$saved[13]['course_url'] ?? '',
        WPCPM_Track_Store::$saved[13]['learn_course_id'] ?? 0,
    ),
    array(
        'redirect',
        'https://learn.wordpress.org/course/marketing/',
        'warning',
        true,
        array( 'course_url' => 'https://learn.wordpress.org/course/marketing-4/' ),
        'https://learn.wordpress.org/course/marketing-4/',
        'redirect',
        'https://learn.wordpress.org/course/marketing-4/',
        500004,
    ) );

$GLOBALS['transients'] = array();
$GLOBALS['http']       = array();
$GLOBALS['nonce']      = '';
$_POST                 = array();

echo "\n=== One caption gray and one caption size on the Track Builder's screens (TESTS-DOCS-14) ===\n";

// The deep check of 1.109.1, TESTS-DOCS-14: the sheet painted its quiet lines in two grays and at two
// sizes while its comments said they matched, and cited two sheets as holding a rule neither holds.
// Read from the sheet itself: every color it gives text, but the warning red, and every size.
$sheet = (string) file_get_contents( __DIR__ . '/../assets/css/track-builder.css' );

preg_match_all( '/(?<![-\w])color:\s*(#[0-9a-fA-F]{3,6})\s*;/', $sheet, $text_colors );
preg_match_all( '/font-size:\s*([^;]+);/', $sheet, $text_sizes );

ck( 'every caption is one gray at one size, and no comment cites a sheet for a rule it does not hold',
    array(
        array_values( array_unique( array_diff( array_map( 'strtolower', $text_colors[1] ), array( '#b32d2e' ) ) ) ),
        array_values( array_unique( array_map( 'trim', $text_sizes[1] ) ) ),
        false !== strpos( $sheet, 'institution.css' ),
        false !== strpos( $sheet, 'sponsor.css' ),
    ),
    array( array( '#646970' ), array( '13px' ), false, false ) );

echo "\n=== The Total hours Add form, only while the track has no Hours question (TRACKS-3, follow-up) ===\n";

// Since TRACKS-3 the Total hours group holds the Hours question alone, so its Add form could only
// be refused once the track held Hours: it is drawn while Hours is missing, the one question a
// person may add there, and not after. The other groups keep theirs.
$hours_questions   = editable_track()['definition']['questions'];
$no_hours_questions = $hours_questions;
unset( $no_hours_questions['Hours'] );

/**
 * A track's question list, as its page draws it under the properties.
 *
 * @param array $questions Column => spec.
 * @return string
 */
function question_list( array $questions ) {
	ob_start();
	WPCPM_Track_Editor_Screen::render_questions(
		array(
			'track'     => 13,
			'key'       => 'marketing',
			'questions' => $questions,
			'url'       => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder',
		)
	);

	return ob_get_clean();
}

$with_hours    = question_list( $hours_questions );
$without_hours = question_list( $no_hours_questions );

ck( 'the Total hours group offers its Add form only to a track without the Hours question, and every other group offers its own either way',
    array(
        substr_count( $with_hours, 'id="wpcpm-questions-add-hours"' ),
        substr_count( $without_hours, 'id="wpcpm-questions-add-hours"' ),
        substr_count( $with_hours, 'class="wpcpm-questions__add"' ),
        substr_count( $without_hours, 'class="wpcpm-questions__add"' ),
    ),
    array( 0, 1, 3, 4 ) );

echo "\n=== Every handler, and the screen, refuse somebody without the capability (BUILDER-8) ===\n";

// The deep check of 1.109.1, BUILDER-8: four of the builder's handlers and its screen were never
// pressed without the capability, and the suite's stand-in answered every capability from one
// flag, so a handler that checked the nonce alone, or asked for `read`, passed every check. Every
// `handle_*` method of both classes is pressed here, found by name so that a handler added later is
// pressed too, by somebody who holds `read` and not the program's capability, with a nonce that
// would fail as well: each must die on the capability, and do and flash nothing.
$caps_tool   = new WPCPM_Track_Builder();
$caps_editor = new WPCPM_Track_Editor();

$GLOBALS['hooks'] = array();
$caps_tool->boot();
$hooked = count( preg_grep( '/^admin_post_/', $GLOBALS['hooks'] ) );

WPCPM_Track_Store::$tracks     = array( 13 => editable_track() );
WPCPM_Track_Store::$errors     = array();
WPCPM_Track_Store::$refuse     = null;
WPCPM_Track_Store::$saved      = array();
WPCPM_Track_Store::$duplicated = array();
WPCPM_Track_Store::$created    = array();
WPCPM_Track_Store::$deleted    = array();
WPCPM_Track_Publish::$answer   = null;
WPCPM_Track_Publish::$ran      = array();
WPCPM_Track_Publish::$down     = array();
WPCPM_Track_Publish::$ticked   = array();
WPCPM_Track_Publish::$verified = array();
WPCPM_Track_Publish::$preflights = 0;
WPCPM_Flash::$set              = array();
$GLOBALS['can_manage']         = false;
$GLOBALS['nonce']              = 'another-action';
$_POST                         = array(
	'track'           => 13,
	'item'            => 'automation',
	'wpcpm_label'     => 'Renamed',
	'wpcpm_status'    => 'Renamed Track',
	'wpcpm_key'       => 'renamed',
	'wpcpm_column'    => 'Brand new',
	'wpcpm_type'      => 'text',
	'wpcpm_group'     => 'project',
	'wpcpm_question'  => 'Slack name',
	'wpcpm_direction' => 'down',
	'wpcpm_confirm'   => 'Marketing Track',
);

$pressed = array();

foreach ( array( $caps_tool, $caps_editor, new WPCPM_Track_Certificate_Press() ) as $owner ) {
	foreach ( get_class_methods( $owner ) as $method ) {
		if ( 0 === strpos( $method, 'handle_' ) ) {
			$pressed[ get_class( $owner ) . '::' . $method ] = outcome( array( $owner, $method ) );
		}
	}
}

ck( 'every handler of the three classes, as many as are hooked on admin-post, dies on the capability for somebody who holds only read, before the nonce',
    array( count( $pressed ), $hooked, array_unique( array_values( $pressed ) ) ),
    array( 22, 22, array( 'die: You do not have permission to manage the program.' ) ) );

ck( 'and not one of them saved, created, copied, deleted, published, ticked, checked, read the base or flashed anything',
    array(
        WPCPM_Track_Store::$saved, WPCPM_Track_Store::$duplicated, WPCPM_Track_Store::$created, WPCPM_Track_Store::$deleted,
        WPCPM_Track_Publish::$ran, WPCPM_Track_Publish::$down, WPCPM_Track_Publish::$ticked, WPCPM_Track_Publish::$verified, WPCPM_Track_Publish::$preflights,
        WPCPM_Flash::$set,
    ),
    array( array(), array(), array(), array(), array(), array(), array(), array(), 0, array() ) );

$taken_before = WPCPM_Flash::$taken;
$screens      = array();

foreach ( array( array(), array( 'wpcpm_track' => 13 ), array( 'wpcpm_publish' => 13 ), array( 'wpcpm_new' => 1 ) ) as $query ) {
	$_GET = $query;
	ob_start();
	$screens[] = array( outcome( array( $caps_tool, 'render_admin_page' ) ), ob_get_clean() );
}

$_GET = array();

ck( 'the screen too, whichever of its views is asked for, dies on the capability with nothing printed and the notice left for its owner',
    array( $screens, WPCPM_Flash::$taken - $taken_before ),
    array( array_fill( 0, 4, array( 'die: You do not have permission to manage the program.', '' ) ), 0 ) );

$GLOBALS['can_manage'] = true;
$GLOBALS['nonce']      = '';
$_POST                 = array();

echo "\n=== A track's partners: the picker, the save, the row, the history, the preview (1.114.0) ===\n";

// A track names the sponsors partnering on it. The picker offers the ones that may be named today
// and keeps each one the track names already, noted when it no longer qualifies; a save keeps what
// is ticked of those and nothing else; the list and History name them; the preview draws the line
// the student's page draws. What qualifies is the partners class's to say: it is stood in above,
// and bin/test-track-partners.php holds the real one to the sponsors store.
$acme    = 'spoCCCC0000000001';
$birch   = 'spoCCCC0000000002';
$lapsed  = 'spoCCCC0000000005';
$cedar   = 'spoCCCC0000000007';
$unknown = 'spoZZZZ0000000009';

$GLOBALS['partners_eligible']  = array( $acme => 'Acme Tools', $birch => 'Birch Labs' );
$GLOBALS['partners_known']     = array( $lapsed => 'Lapsed Co', $cedar => 'Cedar Hosting' );
$GLOBALS['partners_live']      = false;
$GLOBALS['partners_published'] = array();

$partner_track                           = editable_track();
$partner_track['definition']['hue']      = 'blue';
$partner_track['definition']['sponsors'] = array( $lapsed, $unknown );
WPCPM_Track_Store::$tracks               = array( 13 => $partner_track );
WPCPM_Track_Store::$errors               = array();
WPCPM_Track_Store::$saved                = array();

$partner_form = WPCPM_Track_Builder::form( 13 );

ck( 'the form hands the view the partners the track names and what the picker offers: today\'s eligible sponsors, then each one named that is not among them, with its note',
    array( $partner_form['sponsors'], $partner_form['partner_choices'] ),
    array(
        array( $lapsed, $unknown ),
        array(
            $acme    => array( 'label' => 'Acme Tools', 'note' => '' ),
            $birch   => array( 'label' => 'Birch Labs', 'note' => '' ),
            $lapsed  => array( 'label' => 'Lapsed Co', 'note' => 'no longer a Partner' ),
            $unknown => array( 'label' => $unknown, 'note' => 'unknown sponsor' ),
        ),
    ) );

/**
 * The partner boxes a page draws ticked, in the order it draws them.
 *
 * @param string $html The page.
 * @return string[] Their values.
 */
function ticked_partners( $html ) {
	preg_match_all( '/<input type="checkbox" name="wpcpm_sponsors\[\]" value="([^"]*)" checked \/>/', $html, $m );

	return $m[1];
}

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $partner_form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$partner_page = ob_get_clean();

ck( 'the picker is the row after the key chip color\'s, inside the save form: a group named for screen readers, the hidden empty value first, a box a choice with the note after the name, the two the track names ticked, and no box to type in',
    array(
        substr_count( $partner_page, 'name="wpcpm_hue" value="blue" /></td></tr><tr><th scope="row">Partners</th><td><fieldset id="wpcpm-sponsors-group"><legend class="screen-reader-text">Partners</legend><input type="hidden" name="wpcpm_sponsors[]" value="" /><label>' ),
        substr_count( $partner_page, '<label><input type="checkbox" name="wpcpm_sponsors[]" value="spoCCCC0000000001" /> Acme Tools</label><br />' ),
        substr_count( $partner_page, '<label><input type="checkbox" name="wpcpm_sponsors[]" value="spoCCCC0000000002" /> Birch Labs</label><br />' ),
        substr_count( $partner_page, '<label><input type="checkbox" name="wpcpm_sponsors[]" value="spoCCCC0000000005" checked /> Lapsed Co (no longer a Partner)</label><br />' ),
        substr_count( $partner_page, '<label><input type="checkbox" name="wpcpm_sponsors[]" value="spoZZZZ0000000009" checked /> spoZZZZ0000000009 (unknown sponsor)</label><br />' ),
        substr_count( $partner_page, 'type="checkbox" name="wpcpm_sponsors[]"' ),
        ticked_partners( $partner_page ),
        substr_count( $partner_page, 'Cedar Hosting' ),
        substr_count( $partner_page, '<br /></fieldset><p class="description">The sponsors that co-brand this track. Only Approved sponsors at the Partner tier are offered; a sponsor whose term ended, or that is paused, stays ticked here until you untick it and stops showing on the site by itself.</p></td></tr>' ),
        substr_count( $partner_page, 'name="wpcpm_sponsors"' ) + substr_count( $partner_page, 'id="wpcpm_sponsors"' ),
        strpos( $partner_page, 'name="wpcpm_sponsors[]"' ) < strpos( $partner_page, 'Save the track' ),
    ),
    array( 1, 1, 1, 1, 1, 4, array( $lapsed, $unknown ), 0, 1, 0, true ) );

// With no sponsor to offer and none named, the row says so, as the Sponsors screen's mentor picker
// does, and draws no hidden value either: a form with no box to tick leaves the partners as they are.
$GLOBALS['partners_eligible'] = array();
WPCPM_Track_Store::$tracks    = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['hue'] = 'blue';

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$empty_picker = ob_get_clean();

$GLOBALS['partners_eligible'] = array( $acme => 'Acme Tools', $birch => 'Birch Labs' );

ck( 'with no sponsor to offer and none named, the row says there is none yet, and posts nothing',
    array(
        substr_count( $empty_picker, 'name="wpcpm_hue" value="blue" /></td></tr><tr><th scope="row">Partners</th><td><p class="description">No sponsor is at the Partner tier yet.</p></td></tr>' ),
        substr_count( $empty_picker, 'wpcpm_sponsors' ),
    ),
    array( 1, 0 ) );

/**
 * Save track 13's properties with its partners as the form would post them, and say what was stored.
 *
 * The whole saved definition is kept in `$GLOBALS['partners_saved']` for a check that reads more.
 *
 * @param array      $stored The partners the track names before the save.
 * @param array|null $ticked The boxes ticked, posted after the picker's hidden empty value; null
 *                           for a form that drew no picker at all.
 * @param string     $label  The name the form posts.
 * @return array|string The partners stored, `none` when the saved definition names none, or how
 *                      the press ended when nothing was saved.
 */
function save_partners( array $stored, $ticked, $label = 'Marketing Track' ) {
	global $tool;

	$track                      = editable_track();
	$track['definition']['hue'] = 'blue';

	if ( array() !== $stored ) {
		$track['definition']['sponsors'] = $stored;
	}

	WPCPM_Track_Store::$tracks  = array( 13 => $track );
	WPCPM_Track_Store::$errors  = array();
	WPCPM_Track_Store::$saved   = array();
	$GLOBALS['partners_before'] = $track['definition'];
	$GLOBALS['partners_saved']  = null;
	$GLOBALS['nonce']           = WPCPM_Track_Builder::ACTION_SAVE;
	$_POST                      = array(
		'track'        => 13,
		'wpcpm_label'  => $label,
		'wpcpm_status' => 'Marketing Track',
		'wpcpm_key'    => 'marketing',
		'wpcpm_hue'    => 'blue',
	);

	if ( null !== $ticked ) {
		$_POST['wpcpm_sponsors'] = array_merge( array( '' ), $ticked );
	}

	$result = outcome( array( $tool, 'handle_save' ) );

	if ( 'redirect' !== $result || ! isset( WPCPM_Track_Store::$saved[13] ) ) {
		return $result;
	}

	$GLOBALS['partners_saved'] = WPCPM_Track_Store::$saved[13];

	return array_key_exists( 'sponsors', WPCPM_Track_Store::$saved[13] ) ? WPCPM_Track_Store::$saved[13]['sponsors'] : 'none';
}

ck( 'a save with two of today\'s partners ticked names them, in the order ticked',
    save_partners( array(), array( $acme, $birch ) ),
    array( $acme, $birch ) );
ck( 'a save with nothing ticked, the hidden value alone, names none',
    save_partners( array( $acme ), array() ),
    'none' );
ck( 'a save that posts a sponsor the picker did not offer drops it, and a value that is no key at all',
    save_partners( array(), array( $cedar, $acme, 'not-a-key', $unknown ) ),
    array( $acme ) );
ck( 'a save that posts a partner the track names already keeps it, though it no longer qualifies, and an unknown one the same',
    save_partners( array( $lapsed, $unknown ), array( $lapsed, $unknown ) ),
    array( $lapsed, $unknown ) );
ck( 'a save that unticks a partner that no longer qualifies, or one the store does not know, drops it, and keeps the one still ticked',
    save_partners( array( $lapsed, $unknown, $birch ), array( $birch ) ),
    array( $birch ) );
ck( 'a form that drew no picker leaves the partners as they are',
    save_partners( array( $lapsed ), null ),
    array( $lapsed ) );

// The picker lists today's partners by name and the rest after them, so the boxes post in that
// order whatever order the track keeps: a save that leaves them ticked must leave their order too,
// or History and the publish screen would name a change nobody made.
ck( 'a save that leaves the partners ticked leaves them in the track\'s own order, and one newly ticked joins after them',
    array(
        save_partners( array( $birch, $acme ), array( $acme, $birch ) ),
        save_partners( array( $lapsed, $birch ), array( $birch, $lapsed ) ),
        save_partners( array( $birch ), array( $acme, $birch ) ),
    ),
    array( array( $birch, $acme ), array( $lapsed, $birch ), array( $birch, $acme ) ) );

save_partners( array( $lapsed, $birch ), array( $birch, $lapsed ), 'Marketing Track, renamed' );
ck( 'so a rename of a track whose partner has lapsed changes its name alone',
    WPCPM_Track_Diff::between( $GLOBALS['partners_before'], $GLOBALS['partners_saved'] )['track'],
    array( 'label' ) );

/**
 * Refuse a save of the track the picker was drawn for, then draw the form the refusal comes back to.
 *
 * @param array|null $ticked The boxes ticked, after the hidden empty value; null for no picker.
 * @return array What the refusal carried back for the picker (`absent` for nothing), and the boxes
 *               the form then draws ticked.
 */
function refused_partners( $ticked ) {
	global $tool, $partner_track;

	WPCPM_Track_Store::$tracks = array( 13 => $partner_track );
	WPCPM_Track_Store::$errors = array( array( 'code' => 'status_taken', 'message' => 'Another track already has this status.' ) );
	WPCPM_Track_Store::$saved  = array();
	WPCPM_Flash::$set          = array();
	$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
	$_POST                     = array(
		'track'        => 13,
		'wpcpm_label'  => 'Marketing Track',
		'wpcpm_status' => 'In Sensei',
		'wpcpm_key'    => 'marketing',
		'wpcpm_hue'    => 'blue',
	);

	if ( null !== $ticked ) {
		$_POST['wpcpm_sponsors'] = array_merge( array( '' ), $ticked );
	}

	outcome( array( $tool, 'handle_save' ) );

	$flash  = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
	$values = isset( $flash['values'] ) && is_array( $flash['values'] ) ? $flash['values'] : array();

	ob_start();
	WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $flash ) );
	$page = ob_get_clean();

	WPCPM_Track_Store::$errors = array();

	return array( array_key_exists( 'sponsors', $values ) ? $values['sponsors'] : 'absent', ticked_partners( $page ), WPCPM_Track_Store::$saved );
}

ck( 'a refused save comes back with the boxes as they were left: the one ticked, and not the two the track names',
    refused_partners( array( $birch ) ),
    array( array( $birch ), array( $birch ), array() ) );
ck( 'with every box cleared, it comes back with none ticked rather than the track\'s own',
    refused_partners( array() ),
    array( array(), array(), array() ) );
ck( 'and from a form that drew no picker, the track\'s own are ticked',
    refused_partners( null ),
    array( 'absent', array( $lapsed, $unknown ), array() ) );

/**
 * Refuse a save that ticks eleven eligible partners, one more than a track may name. Unlike
 * refused_partners(), the error WPCPM_Track_Store::check() answers is not a stand-in: it is
 * WPCPM_Track_Definition::validate()'s own answer, run for real on the definition
 * posted_definition() would build from the same ticks, so the proof moves with
 * WPCPM_Track_Definition::MAX_SPONSORS rather than staying pinned at eleven by hand.
 *
 * @param array $eleven Eleven distinct, eligible sponsor keys.
 * @return array The flash's status and message, and the boxes the redrawn form ticks.
 */
function refused_by_sponsor_count( array $eleven ) {
	global $tool;

	$track                      = editable_track();
	$track['definition']['hue'] = 'blue';

	WPCPM_Track_Store::$tracks = array( 13 => $track );
	WPCPM_Track_Store::$errors = WPCPM_Track_Definition::validate( array_merge( $track['definition'], array( 'sponsors' => $eleven ) ) );
	WPCPM_Track_Store::$saved  = array();
	WPCPM_Flash::$set          = array();
	$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
	$_POST                     = array(
		'track'          => 13,
		'wpcpm_label'    => 'Marketing Track',
		'wpcpm_status'   => 'Marketing Track',
		'wpcpm_key'      => 'marketing',
		'wpcpm_hue'      => 'blue',
		'wpcpm_sponsors' => array_merge( array( '' ), $eleven ),
	);

	outcome( array( $tool, 'handle_save' ) );

	$flash = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();

	ob_start();
	WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $flash ) );
	$page = ob_get_clean();

	WPCPM_Track_Store::$errors = array();

	return array( $flash['status'] ?? '', $flash['message'] ?? '', ticked_partners( $page ) );
}

$eleven                       = array_map( static function ( $n ) { return sprintf( 'spoEEEE%010d', $n ); }, range( 1, 11 ) );
$GLOBALS['partners_eligible'] = array_combine( $eleven, array_map( static function ( $n ) { return 'Eligible ' . $n; }, range( 1, 11 ) ) );

ck( 'a save that ticks eleven eligible partners is refused by the real cap, one more than a track may name, and comes back with all eleven still ticked',
    refused_by_sponsor_count( $eleven ),
    array( 'error', 'A track names at most 10 partners.', $eleven ) );

$GLOBALS['partners_eligible'] = array( $acme => 'Acme Tools', $birch => 'Birch Labs' );

// A copy starts with no partners, as it starts with no course and no hours target (BUILDER-9): a
// partner co-brands the track it chose, not every copy made of it.
$copied_track                           = editable_track();
$copied_track['definition']['sponsors'] = array( $acme, $lapsed );
WPCPM_Track_Store::$tracks              = array( 13 => $copied_track );
WPCPM_Track_Store::$errors              = array();
WPCPM_Track_Store::$refuse              = null;
WPCPM_Track_Store::$duplicated          = array();
$GLOBALS['nonce']                       = WPCPM_Track_Builder::ACTION_DUPLICATE;
$_POST                                  = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track copy', 'wpcpm_status' => 'Marketing Copy', 'wpcpm_key' => 'marketing-copy' );

ck( 'duplicating a track with partners makes a copy that names none, and leaves the original\'s as they were',
    array( outcome( array( $tool, 'handle_duplicate' ) ), array_key_exists( 'sponsors', WPCPM_Track_Store::$duplicated[0][1] ?? array( 'sponsors' => 'not copied at all' ) ), WPCPM_Track_Store::$tracks[13]['definition']['sponsors'] ),
    array( 'redirect', false, array( $acme, $lapsed ) ) );

$GLOBALS['nonce'] = '';
$_POST            = array();

$row_track                                = editable_track();
$row_track['definition']['course_url']    = 'https://learn.wordpress.org/course/marketing/';
$row_track['definition']['sponsors']      = array( $acme, $lapsed );
$plain_track                              = editable_track();
$plain_track['definition']['key']         = 'growth';
$plain_track['definition']['status']      = 'Growth Track';
$plain_track['definition']['label']       = 'Growth Track';
WPCPM_Track_Store::$tracks                = array( 13 => $row_track, 14 => $plain_track );
$partner_rows                             = WPCPM_Track_Builder::rows();

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => $partner_rows, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$partner_list = ob_get_clean();

ck( 'a row carries the partners its track names, in the track\'s order, each with the note the picker gives it, and a track that names none carries none',
    array( $partner_rows[0]['partners'], $partner_rows[1]['partners'] ),
    array( array( array( 'label' => 'Acme Tools', 'note' => '' ), array( 'label' => 'Lapsed Co', 'note' => 'no longer a Partner' ) ), array() ) );
ck( 'the list names them under the track\'s name, after its Learn course, and prints no line for the track that names none',
    array(
        substr_count( $partner_list, '<td><strong>Marketing Track</strong><br /><a class="wpcpm-tracks__course" href="https://learn.wordpress.org/course/marketing/">Learn course</a><br /><span class="wpcpm-tracks__partners">Partners: Acme Tools, Lapsed Co (no longer a Partner)</span></td>' ),
        substr_count( $partner_list, '<td><strong>Growth Track</strong></td>' ),
        substr_count( $partner_list, 'wpcpm-tracks__partners' ),
    ),
    array( 1, 1, 1 ) );

$partner_sheet = (string) file_get_contents( __DIR__ . '/../assets/css/track-builder.css' );
ck( 'the line is one of the captions under a row\'s headline, in their one gray at their one size',
    preg_match( '/\.wpcpm-tracks__partners,[^{}]*\{\s*color:\s*#646970;\s*font-size:\s*13px;\s*\}/', $partner_sheet ),
    1 );

$no_partners               = editable_track()['definition'];
$with_partner              = $no_partners;
$with_partner['sponsors']  = array( $acme );
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition'] = $with_partner;
WPCPM_Track_Store::$tracks[13]['revisions']  = array(
	array( 'id' => 302, 'at' => 1788300000, 'by' => 7, 'definition' => $with_partner ),
	array( 'id' => 301, 'at' => 1788200000, 'by' => 7, 'definition' => $no_partners ),
);
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$partner_history = ob_get_clean();
$_GET = array();

ck( 'History names a save that changed the partners in the track form\'s own word', substr_count( $partner_history, '<li>Track: Partners</li>' ), 1 );

// The preview draws the draft's partners, as they would render once published: the line is drawn
// from the keys the draft names, never from the published track's.
$acme_line                              = '<div class="wpcpm-student__partners">spoCCCC0000000001</div>';
$draft_track                            = editable_track();
$draft_track['definition']['sponsors']  = array( $acme );
WPCPM_Track_Store::$tracks              = array( 13 => $draft_track );
$GLOBALS['partners_live']               = true;
$GLOBALS['partners_published']          = array();
WPCPM_Track_Partners::$asked            = array();
WPCPM_Student_Report_Form::$partners    = array();
$_GET                                   = array( 'wpcpm_preview' => 13 );
ob_start();
$tool->render_admin_page();
$partner_preview = ob_get_clean();

ck( 'with the switch on, a draft naming a partner it has never published previews the line, drawn from the draft\'s partners and handed to the renderer, which draws it where the student\'s page does',
    array( WPCPM_Track_Partners::$asked, WPCPM_Student_Report_Form::$partners, substr_count( $partner_preview, '<div class="wpcpm-dashboard wpcpm-tracks__preview"><div class="wpcpm-report__body wpcpm-report__body--preview">3 fields' . $acme_line . '</div></div>' ) ),
    array( array( array( 'marketing', array( $acme ) ) ), array( $acme_line ), 1 ) );

$GLOBALS['partners_published']              = array( 'marketing' => array( $birch ) );
WPCPM_Track_Store::$tracks[13]['state']     = 'changed';
WPCPM_Track_Store::$tracks[13]['published'] = array( 'key' => 'marketing', 'sponsors' => array( $birch ) );
$changed_line                               = WPCPM_Track_Builder::preview( 13 )['partners'];
unset( WPCPM_Track_Store::$tracks[13]['definition']['sponsors'] );
$dropped_line                               = WPCPM_Track_Builder::preview( 13 )['partners'];

ck( 'a published track previews the draft\'s partners rather than the published copy\'s, and a draft that names none previews no line',
    array( $changed_line, $dropped_line ),
    array( $acme_line, '' ) );

WPCPM_Track_Store::$tracks           = array( 13 => $draft_track );
$GLOBALS['partners_live']            = false;
WPCPM_Student_Report_Form::$partners = array();
ob_start();
$tool->render_admin_page();
$plain_preview = ob_get_clean();
$_GET          = array();

ck( 'and with the switch off there is no line to draw',
    array( WPCPM_Track_Builder::preview( 13 )['partners'], WPCPM_Student_Report_Form::$partners, substr_count( $plain_preview, 'wpcpm-student__partners' ) ),
    array( '', array( '' ), 0 ) );

$GLOBALS['partners_eligible']  = array();
$GLOBALS['partners_known']     = array();
$GLOBALS['partners_published'] = array();
$GLOBALS['nonce']             = '';
$_POST                        = array();

echo "\n=== A track's partners' narrative: the box, the save, the copy, History ===\n";

// One text for all of a track's partners, which each partner's annual report starts its block for
// the track with when it is drafted: a box of many lines under the partners, saved with the track.
// The help says by when: the site drafts a partner's report the day after that partner's term ends.
$narrative_help = 'One text for all of this track&#039;s partners; rewrite it each term. When a partner&#039;s annual report is drafted, which the site does the day after that partner&#039;s term ends, its block for this track starts with this text as the track was last published: after rewriting it, publish the track before the next partner&#039;s term ends. Each report keeps its own copy, edited on the report.';

$GLOBALS['partners_eligible']                                      = array( $acme => 'Acme Tools' );
WPCPM_Track_Store::$tracks                                         = array( 13 => editable_track(), 14 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['hue']                = 'blue';
WPCPM_Track_Store::$tracks[13]['definition']['partners_narrative'] = "Twelve students joined this year.\nTheir </textarea><script>alert(1)</script> & \"mentors\" met weekly.";

$narrative_form = WPCPM_Track_Builder::form( 13 );

ck( 'the form hands the view the track\'s narrative, and none for a track that holds none',
    array( $narrative_form['partners_narrative'] ?? 'absent', WPCPM_Track_Builder::form( 14 )['partners_narrative'] ?? 'absent' ),
    array( "Twelve students joined this year.\nTheir </textarea><script>alert(1)</script> & \"mentors\" met weekly.", '' ) );
ck( 'and the track form calls it Partners\' narrative, the word History uses too', WPCPM_Track_Builder_Screen::track_labels()['partners_narrative'] ?? 'absent', 'Partners\' narrative' );

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => $narrative_form, 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$narrative_page = ob_get_clean();

ck( 'the box is the row after the partners\', inside the save form: labeled, as long as the save allows, the text in it encoded, the help under it, and no one-line box for it',
    array(
        substr_count( $narrative_page, 'stops showing on the site by itself.</p></td></tr><tr><th scope="row"><label for="wpcpm_partners_narrative">Partners&#039; narrative</label></th><td><textarea id="wpcpm_partners_narrative" name="wpcpm_partners_narrative" rows="8" class="large-text" maxlength="5000">Twelve students joined this year.' . "\n" . 'Their &lt;/textarea&gt;&lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;mentors&quot; met weekly.</textarea><p class="description">' . $narrative_help . '</p></td></tr>' ),
        substr_count( $narrative_page, '<script>' ),
        substr_count( $narrative_page, 'name="wpcpm_partners_narrative"' ),
        substr_count( $narrative_page, '<input type="text" class="regular-text" id="wpcpm_partners_narrative"' ),
        strpos( $narrative_page, 'name="wpcpm_partners_narrative"' ) < strpos( $narrative_page, 'Save the track' ),
    ),
    array( 1, 0, 1, 0, true ) );

// The box is the track's, not a partner's: drawn whatever the picker offers, so a text written ahead
// of the first partner's term is there when it starts.
$GLOBALS['partners_eligible']                       = array();
WPCPM_Track_Store::$tracks                          = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['hue'] = 'blue';

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
$narrative_alone = ob_get_clean();

ck( 'with no sponsor to offer and none named, the box still follows the partners\' row, empty',
    substr_count( $narrative_alone, '<p class="description">No sponsor is at the Partner tier yet.</p></td></tr><tr><th scope="row"><label for="wpcpm_partners_narrative">Partners&#039; narrative</label></th><td><textarea id="wpcpm_partners_narrative" name="wpcpm_partners_narrative" rows="8" class="large-text" maxlength="5000"></textarea>' ),
    1 );

$GLOBALS['partners_eligible'] = array( $acme => 'Acme Tools', $birch => 'Birch Labs' );

/**
 * Save track 13's properties with its narrative box as the form would post it, and say what was stored.
 *
 * @param string|null $stored The narrative the track holds before the save; null for none.
 * @param string|null $posted What the box posts; null for a form that drew no box.
 * @return string The narrative stored, `none` when the saved definition holds none, or how the press
 *                ended when nothing was saved.
 */
function save_narrative( $stored, $posted ) {
	global $tool;

	$track                      = editable_track();
	$track['definition']['hue'] = 'blue';

	if ( null !== $stored ) {
		$track['definition']['partners_narrative'] = $stored;
	}

	WPCPM_Track_Store::$tracks = array( 13 => $track );
	WPCPM_Track_Store::$errors = array();
	WPCPM_Track_Store::$saved  = array();
	$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
	$_POST                     = array(
		'track'        => 13,
		'wpcpm_label'  => 'Marketing Track',
		'wpcpm_status' => 'Marketing Track',
		'wpcpm_key'    => 'marketing',
		'wpcpm_hue'    => 'blue',
	);

	if ( null !== $posted ) {
		$_POST['wpcpm_partners_narrative'] = $posted;
	}

	$result = outcome( array( $tool, 'handle_save' ) );

	if ( 'redirect' !== $result || ! isset( WPCPM_Track_Store::$saved[13] ) ) {
		return $result;
	}

	return array_key_exists( 'partners_narrative', WPCPM_Track_Store::$saved[13] ) ? WPCPM_Track_Store::$saved[13]['partners_narrative'] : 'none';
}

ck( 'a save stores the box\'s words, line breaks kept; words WordPress would take a part of are refused; an emptied box takes the narrative away; a form that drew no box leaves it as it was',
    array(
        save_narrative( null, "  Twelve students joined this year.\n\nTheir mentors met weekly.  " ),
        save_narrative( null, 'Their mentors met <b>weekly</b>.' ),
        save_narrative( 'The words the track held.', "Fourteen students joined.\nMore next term." ),
        save_narrative( 'The words the track held.', '' ),
        save_narrative( 'The words the track held.', null ),
    ),
    array( "Twelve students joined this year.\n\nTheir mentors met weekly.", 'redirect', "Fourteen students joined.\nMore next term.", 'none', 'The words the track held.' ) );

// Refused, the box comes back as the person left it, never the track's own words, so nothing typed
// is lost.
WPCPM_Track_Store::$tracks                                         = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['partners_narrative'] = 'The words the track held.';
WPCPM_Track_Store::$errors                                         = array( array( 'code' => 'narrative_shape', 'where' => '', 'message' => 'The partners\' narrative must be text of at most 5000 characters.' ) );
WPCPM_Track_Store::$saved                                          = array();
WPCPM_Flash::$set                                                  = array();
$GLOBALS['nonce']                                                  = WPCPM_Track_Builder::ACTION_SAVE;
$_POST                                                             = array(
	'track'                    => 13,
	'wpcpm_label'              => 'Marketing Track',
	'wpcpm_status'             => 'Marketing Track',
	'wpcpm_key'                => 'marketing',
	'wpcpm_hue'                => 'blue',
	'wpcpm_partners_narrative' => "Words typed\nand refused.",
);
$narrative_refused = outcome( array( $tool, 'handle_save' ) );
$narrative_flash   = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();

ob_start();
WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $narrative_flash ) );
$narrative_again = ob_get_clean();

ck( 'a refused save comes back with the box as it was left, the refusal saying why, and nothing stored',
    array( $narrative_refused, $narrative_flash['values']['partners_narrative'] ?? 'absent', substr_count( $narrative_again, 'maxlength="5000" aria-invalid="true" aria-describedby="wpcpm_partners_narrative-problem">Words typed' . "\n" . 'and refused.</textarea>' ), substr_count( $narrative_again, 'The words the track held.' ), $narrative_flash['message'] ?? '', WPCPM_Track_Store::$saved ),
    array( 'redirect', "Words typed\nand refused.", 1, 0, 'The partners\' narrative must be text of at most 5000 characters.', array() ) );

WPCPM_Track_Store::$errors = array();

// A copy starts with no partners, and so with no narrative written to them.
$narrated_track                                     = editable_track();
$narrated_track['definition']['sponsors']           = array( $acme );
$narrated_track['definition']['partners_narrative'] = 'Written to Acme Tools.';
WPCPM_Track_Store::$tracks                          = array( 13 => $narrated_track );
WPCPM_Track_Store::$refuse                          = null;
WPCPM_Track_Store::$duplicated                      = array();
$GLOBALS['nonce']                                   = WPCPM_Track_Builder::ACTION_DUPLICATE;
$_POST                                              = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track copy', 'wpcpm_status' => 'Marketing Copy', 'wpcpm_key' => 'marketing-copy' );

ck( 'duplicating a track with a partners\' narrative makes a copy that holds none, as it names no partners, and leaves the original\'s as it was',
    array( outcome( array( $tool, 'handle_duplicate' ) ), array_key_exists( 'partners_narrative', WPCPM_Track_Store::$duplicated[0][1] ?? array( 'partners_narrative' => 'not copied at all' ) ), WPCPM_Track_Store::$tracks[13]['definition']['partners_narrative'] ),
    array( 'redirect', false, 'Written to Acme Tools.' ) );

$GLOBALS['nonce'] = '';
$_POST            = array();

// History names the change, in the save that made it and in what publishing would change: each
// partner's report reads the text the track was last published with.
$unnarrated                                  = editable_track()['definition'];
$renarrated                                  = $unnarrated;
$renarrated['partners_narrative']            = 'Twelve students joined this year.';
WPCPM_Track_Store::$tracks                   = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition'] = $renarrated;
WPCPM_Track_Store::$tracks[13]['state']      = 'changed';
WPCPM_Track_Store::$tracks[13]['published']  = $unnarrated;
WPCPM_Track_Store::$tracks[13]['revisions']  = array(
	array( 'id' => 312, 'at' => 1788400000, 'by' => 7, 'definition' => $renarrated ),
	array( 'id' => 311, 'at' => 1788300000, 'by' => 7, 'definition' => $unnarrated ),
);
$_GET = array( 'wpcpm_history' => 13 );
ob_start();
$tool->render_admin_page();
$narrative_history = ob_get_clean();
$_GET = array();

ck( 'History names a save that changed the narrative in the track form\'s own words, and so does what publishing would change',
    array( substr_count( $narrative_history, '<li>Track: Partners&#039; narrative</li>' ), substr_count( $narrative_history, '<h3>What publishing would change</h3><ul class="wpcpm-history__diff"><li>Track: Partners&#039; narrative</li></ul>' ) ),
    array( 2, 1 ) );

$GLOBALS['partners_eligible'] = array();

echo "\n=== Every track runs from its definition: no switch, no refresh, no read-only page, and the four original tracks kept ===\n";

// The hand-written forms are gone, and with them the switch between a track's form and its
// definition, the refresh of a seeded draft from the plugin and the read-only page of a track its PHP
// ran. Every track is edited, previewed and published the same way; what stays the four original
// tracks' own is that Unpublish is never drawn for them, nor Delete once they are published (the
// design's decision 38). The fixtures are the tracks a site can hold today: one of the four switched
// on 22 September 2026, which the store's record of the switch says (`switched()`, which the screen
// never asks), one published on a site that never switched, two never published, as a seed stays
// when the request seeding it died before publishing it or when WordPress refused its publishing at
// the upgrade, and two of somebody's own.
$today_url     = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder';
$today_builder = new WPCPM_Track_Builder();

$gone_members = array(
	'handle_switch_definition' => method_exists( 'WPCPM_Track_Builder', 'handle_switch_definition' ),
	'handle_switch_builtin'    => method_exists( 'WPCPM_Track_Builder', 'handle_switch_builtin' ),
	'handle_refresh'           => method_exists( 'WPCPM_Track_Builder', 'handle_refresh' ),
	'stale'                    => method_exists( 'WPCPM_Track_Builder', 'stale' ),
	'ACTION_SWITCH_DEFINITION' => defined( 'WPCPM_Track_Builder::ACTION_SWITCH_DEFINITION' ),
	'ACTION_SWITCH_BUILTIN'    => defined( 'WPCPM_Track_Builder::ACTION_SWITCH_BUILTIN' ),
	'ACTION_REFRESH'           => defined( 'WPCPM_Track_Builder::ACTION_REFRESH' ),
	'render_equivalence'       => method_exists( 'WPCPM_Track_Builder_Screen', 'render_equivalence' ),
);

ck( 'the three presses, their handlers, the stale test and the line comparing a track with its hand-written form are removed', $gone_members, array_fill_keys( array_keys( $gone_members ), false ) );

$GLOBALS['hooks'] = array();
$today_builder->boot();

ck( 'and nothing is hooked on admin-post for them',
	array_values( array_intersect( array( 'admin_post_wpcpm_track_switch_definition', 'admin_post_wpcpm_track_switch_builtin', 'admin_post_wpcpm_track_refresh' ), $GLOBALS['hooks'] ) ),
	array() );

WPCPM_Track_Store::$tracks = array(
	41 => array(
		'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => 'WordPress Credits Program 150h', 'course_url' => '', 'questions' => array( 'Hours' => array( 'type' => 'number', 'label' => 'Hours', 'group' => 'hours' ) ) ),
		'state'      => 'published',
		'switched'   => true,
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ), array( 'at' => 1788000100, 'by' => 7, 'did' => 'switch_definition' ) ),
		'published'  => array( 'key' => '150h' ),
	),
	42 => array(
		'definition' => array( 'key' => '50h', 'status' => 'In Sensei 50h', 'label' => 'WordPress Credits Program 50h', 'course_url' => '', 'questions' => array() ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	43 => array(
		'definition' => array( 'key' => 'design', 'status' => 'Designer Track', 'label' => 'Designer Track', 'course_url' => '', 'questions' => array( 'B' => array( 'type' => 'text', 'label' => 'B', 'group' => 'project' ) ) ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => 'design' ),
	),
	46 => array(
		'definition' => array( 'key' => 'dev', 'status' => 'Developer Track', 'label' => 'Developer Track', 'course_url' => '', 'questions' => array( 'C' => array( 'type' => 'text', 'label' => 'C', 'group' => 'project' ) ) ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
	44 => editable_track(),
	45 => array(
		'definition' => array( 'key' => 'writing', 'status' => 'Writing Track', 'label' => 'Writing Track', 'course_url' => '', 'questions' => array() ),
		'state'      => 'published',
		'log'        => array( array( 'at' => 1788200000, 'by' => 7, 'did' => 'publish' ) ),
		'published'  => array( 'key' => 'writing' ),
	),
);
WPCPM_Students_Sync::$counts             = array();
$GLOBALS['opts']['wpcpm_tracks_skipped'] = array();

$today_rows = WPCPM_Track_Builder::rows();
$today_keys = array();

foreach ( $today_rows as $today_row ) {
	$today_keys[ $today_row['id'] ] = array_values( array_intersect( array( 'source', 'equivalence', 'stale', 'switched' ), array_keys( $today_row ) ) );
}

ck( 'a row says nothing of a source, a switch, a comparison or a seed left behind',
	$today_keys,
	array_fill_keys( array( 41, 42, 43, 46, 44, 45 ), array() ) );

ob_start();
WPCPM_Track_Builder_Screen::render_list( array( 'rows' => $today_rows, 'url' => $today_url, 'flash' => array() ) );
$today_list = ob_get_clean();

ck( 'the list draws no Runs from column, no switch either way and no refresh, says nothing of a hand-written form, and offers Publish on every draft and Publishing on every published track',
	array(
		false !== strpos( $today_list, '>Runs from</th>' ),
		substr_count( $today_list, 'wpcpm_track_switch_definition' ) + substr_count( $today_list, 'wpcpm_track_switch_builtin' ) + substr_count( $today_list, 'wpcpm_track_refresh' ),
		false !== strpos( $today_list, 'hand-written' ),
		substr_count( $today_list, 'wpcpm-tracks__equivalence' ) + substr_count( $today_list, 'wpcpm-tracks__readonly' ),
		substr_count( $today_list, '>Publish definition</a>' ),
		substr_count( $today_list, '>Publish</a>' ),
		substr_count( $today_list, '>Publishing</a>' ),
		substr_count( $today_list, '<td>Draft' ),
	),
	array( false, 0, false, 0, 0, 3, 3, 3 ) );

$delete_forms = array();

foreach ( array( 41, 42, 43, 46, 44, 45 ) as $delete_id ) {
	$delete_forms[ $delete_id ] = substr_count( $today_list, 'name="action" value="wpcpm_track_delete" /><input type="hidden" name="track" value="' . $delete_id . '" />' );
}

ck( 'Delete is drawn for every track never published, the two original seeds and a draft of somebody\'s own, and for no published track, one of the four original tracks or not',
	array( substr_count( $today_list, 'name="action" value="wpcpm_track_delete"' ), $delete_forms ),
	array( 3, array( 41 => 0, 42 => 1, 43 => 0, 46 => 1, 44 => 1, 45 => 0 ) ) );

$_GET = array( 'wpcpm_track' => 43 );
ob_start();
$today_builder->render_admin_page();
$kept_track_page = ob_get_clean();
$_GET = array();

ck( 'an original track\'s page is its properties form and its questions, with Edit on each, as every track\'s is',
	array( array_key_exists( 'read_only', WPCPM_Track_Builder::form( 43 ) ), substr_count( $kept_track_page, 'name="action" value="wpcpm_track_save"' ), substr_count( $kept_track_page, 'wpcpm_question=B">Edit</a>' ), false !== strpos( $kept_track_page, 'hand-written' ) ),
	array( false, 1, 1, false ) );

$kept_question = WPCPM_Track_Builder::question_form( 43, 'B' );
ob_start();
WPCPM_Track_Editor_Screen::render_question( array( 'form' => $kept_question, 'url' => $today_url, 'flash' => array() ) );
$kept_question_page = ob_get_clean();

ck( 'and each of its questions is edited on a form of its own',
	array( array_key_exists( 'read_only', $kept_question ), substr_count( $kept_question_page, 'name="action" value="wpcpm_question_save"' ), false !== strpos( $kept_question_page, 'hand-written' ) ),
	array( false, 1, false ) );

$_GET = array( 'wpcpm_preview' => 46 );
ob_start();
$today_builder->render_admin_page();
$seed_preview_page = ob_get_clean();
$_GET = array();

ck( 'a preview says what every draft\'s preview says, and carries no source and no seed left behind',
	array( array_values( array_intersect( array( 'source', 'stale' ), array_keys( WPCPM_Track_Builder::preview( 46 ) ) ) ), false !== strpos( $seed_preview_page, 'Nothing reaches students until the track is published.' ), false !== strpos( $seed_preview_page, 'hand-written' ) ),
	array( array(), true, false ) );

WPCPM_Track_Publish::$flight    = array( 'refusals' => array(), 'warnings' => array(), 'columns' => array( 'create' => array(), 'ready' => array( 'Hours' ) ), 'choices' => array( 'reports' => 'ok', 'students' => 'ok' ), 'fields' => array( 'now' => 120, 'after' => 120 ), 'adds_status' => true, 'ready' => true );
WPCPM_Track_Publish::$checklist = array();
$publish_pages                  = array();

foreach ( array( 41, 43, 46, 45 ) as $publish_id ) {
	$_GET = array( 'wpcpm_publish' => $publish_id );
	ob_start();
	$today_builder->render_admin_page();
	$publish_pages[ $publish_id ] = ob_get_clean();
}

$_GET = array();

$always_run = 'The program&#039;s original tracks always run: edit the track and publish the change instead.';

ck( 'the publish screen is headed and worded alike for every track, and offers no Unpublish on one of the four original tracks, saying why, while a track of somebody\'s own keeps its Unpublish',
	array(
		false !== strpos( $publish_pages[41], '<h2>Publishing WordPress Credits Program 150h</h2>' ),
		substr_count( $publish_pages[41], 'Take it off the live site' ),
		substr_count( $publish_pages[41], 'Check it against Airtable' ),
		substr_count( $publish_pages[41], $always_run ),
		false !== strpos( $publish_pages[43], '<h2>Publishing Designer Track</h2>' ),
		substr_count( $publish_pages[43], 'Take it off the live site' ),
		substr_count( $publish_pages[46], 'Publish this track' ),
		substr_count( $publish_pages[46], $always_run ),
		substr_count( $publish_pages[45], 'Take it off the live site' ),
		substr_count( $publish_pages[45], $always_run ),
		false !== strpos( implode( '', $publish_pages ), 'hand-written' ),
		false !== strpos( implode( '', $publish_pages ), 'the definition of' ),
	),
	array( true, 0, 1, 1, true, 0, 1, 0, 1, 0, false, false ) );

// Between a Save and its Publish an original track is `changed`: it is live, so it is kept on as
// when it is published, and what it offers is the change to publish.
WPCPM_Track_Store::$tracks[43]['state'] = 'changed';
$_GET                                   = array( 'wpcpm_publish' => 43 );
ob_start();
$today_builder->render_admin_page();
$changed_original                       = ob_get_clean();
$_GET                                   = array();
WPCPM_Track_Store::$tracks[43]['state'] = 'published';

ck( 'and one of them with unpublished changes offers the changes to publish, no Unpublish, and the same line why',
	array(
		substr_count( $changed_original, 'Publish the changes' ),
		substr_count( $changed_original, 'name="action" value="wpcpm_track_unpublish"' ),
		substr_count( $changed_original, $always_run ),
		substr_count( $changed_original, 'Check it against Airtable' ),
	),
	array( 1, 0, 1, 1 ) );

// A press from a page drawn before, or a crafted one, goes to take_down(), which keeps each of the
// four and says why in its own words (the design's decision 38).
WPCPM_Track_Publish::$answer = new WP_Error( 'wpcpm_track_reserved', 'The program\'s original tracks always run: edit the track and publish the change instead.' );
WPCPM_Track_Publish::$down   = array();
WPCPM_Flash::$set            = array();
$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_UNPUBLISH;
$_POST                       = array( 'track' => 43 );

ck( 'a press of Unpublish on one of them is answered by take_down(), on the publish screen',
	array( outcome( array( $today_builder, 'handle_unpublish' ) ), WPCPM_Track_Publish::$down, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array(), $GLOBALS['last_redirect'] ),
	array( 'redirect', array( array( 43, 5 ) ), array( 'status' => 'error', 'message' => 'The program\'s original tracks always run: edit the track and publish the change instead.' ), $today_url . '&wpcpm_publish=43' ) );

WPCPM_Track_Publish::$answer = null;
WPCPM_Track_Publish::$down   = array();
$GLOBALS['nonce']            = '';
$_POST                       = array();

$_GET = array( 'wpcpm_history' => 41 );
ob_start();
$today_builder->render_admin_page();
$switched_history = ob_get_clean();
$_GET = array();

ck( 'History still names the switch a track made on its way to its definition, from the log the site holds',
	substr_count( $switched_history, '<li>Switched to run from its definition, ' ), 1 );

echo "\n=== The Learn course link keeps every percent octet ===\n";

// A link is a code, not prose: the one-line cleaner removes every "%" followed by two hexadecimal
// digits, again until none is left, which takes "%20" out of a query and "%C3%B3" out of an address
// written in another alphabet, and can leave a different course's slug behind. The stand-in for
// posted_text() does as core's cleaner does.
$_POST = array( 'wpcpm_label' => 'Track %%4141 one' );
ck( 'the stand-in for posted_text() takes the octets out as core does, again until none is left, so "Track %%4141 one" is read as "Track one"', WPCPM_Request::posted_text( 'wpcpm_label' ), 'Track one' );
$_POST = array();

// The course-link rule takes a Learn course's address and nothing else: https://learn.wordpress.org/
// course/ and a name of small letters, digits and hyphens, with no query. So it takes no link that
// holds an octet, and each link below is one it refuses. What can be held to it is that the link
// reaches the rule as typed, and comes back to its box whole when refused: with its octets taken
// out, the "%C3%B3" link would name another course, which the rule takes.
$octet_links     = array(
	'%20'    => 'https://learn.wordpress.org/course/marketing/?utm_source=wordpress%20education',
	'%C3%B3' => 'https://learn.wordpress.org/course/programaci%C3%B3n/',
);
$course_codes    = static function ( $link ) {
	return array_values( array_filter( array_column( WPCPM_Track_Definition::validate( array( 'course_url' => $link ) ), 'code' ), static function ( $code ) { return 'course_url' === $code; } ) );
};
$course_sentence = 'The course link must be the address of a Learn WordPress course: https://learn.wordpress.org/course/ and its name.';
ck( 'the course-link rule refuses both links as typed, and takes the "%C3%B3" one once its octets are taken out',
	array( $course_codes( $octet_links['%20'] ), $course_codes( $octet_links['%C3%B3'] ), $course_codes( 'https://learn.wordpress.org/course/programacin/' ) ),
	array( array( 'course_url' ), array( 'course_url' ), array() ) );

// The store is stood in for with that rule, the real one, for the checks below.
WPCPM_Track_Store::$course_rule = true;

foreach ( $octet_links as $octet => $link ) {
	$GLOBALS['transients']     = array();
	$GLOBALS['http']           = array();
	$GLOBALS['can_manage']     = true;
	$GLOBALS['nonce']          = WPCPM_Track_Builder::ACTION_SAVE;
	WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
	WPCPM_Track_Store::$errors = array();
	WPCPM_Track_Store::$saved  = array();
	WPCPM_Flash::$set          = array();
	$_POST                     = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track', 'wpcpm_status' => 'Marketing Track', 'wpcpm_key' => 'marketing', 'wpcpm_course_url' => $link, 'wpcpm_hours_target' => '', 'wpcpm_hue' => 'blue' );

	$typed_save = outcome( array( $tool, 'handle_save' ) );
	ck( 'a course link with ' . $octet . ' typed into the properties reaches the rule as typed: refused with its sentence, nothing saved, and the box gets the link back whole',
		array( $typed_save, WPCPM_Track_Store::$saved, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'] ?? null, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ?? null, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['values']['course_url'] ?? null ),
		array( 'redirect', array(), 'error', $course_sentence, $link ) );

	// A link stored with one, drawn into its box and posted back untouched.
	WPCPM_Track_Store::$tracks[13]['definition']['course_url'] = $link;
	WPCPM_Track_Store::$saved                                  = array();
	WPCPM_Flash::$set                                          = array();
	ob_start();
	WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );
	$octet_form                = ob_get_clean();
	$drawn_link                = preg_match( '/id="wpcpm_course_url" name="wpcpm_course_url" value="([^"]*)"/', $octet_form, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : 'not drawn';
	$_POST['wpcpm_course_url'] = $drawn_link;

	$back_save = outcome( array( $tool, 'handle_save' ) );
	ck( 'a stored link with ' . $octet . ' is drawn as stored, and posted back untouched it reaches the rule as stored, refused with nothing saved, and comes back to its box whole',
		array( $drawn_link, $back_save, WPCPM_Track_Store::$saved, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['message'] ?? null, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['values']['course_url'] ?? null ),
		array( $link, 'redirect', array(), $course_sentence, $link ) );

	// A new track started from the link.
	$GLOBALS['nonce']           = WPCPM_Track_Builder::ACTION_NEW;
	WPCPM_Track_Store::$created = array();
	$started                    = press_new( array( 'wpcpm_label' => 'Link Track', 'wpcpm_status' => 'Link Track', 'wpcpm_key' => 'link', 'wpcpm_course_url' => $link ) );
	ck( 'a new track started from the link with ' . $octet . ' is refused by the rule, nothing created, and its form gets the link back whole',
		array( $started[0], WPCPM_Track_Store::$created, $started[2]['status'] ?? null, $started[2]['message'] ?? null, $started[2]['values']['course_url'] ?? null ),
		array( 'redirect', array(), 'error', $course_sentence, $link ) );

	// A Save refused for another reason gives the box back whole, so the Save that follows it
	// does not send a different link.
	$GLOBALS['nonce']                                          = WPCPM_Track_Builder::ACTION_SAVE;
	WPCPM_Track_Store::$tracks                                 = array( 13 => editable_track() );
	WPCPM_Track_Store::$errors                                 = array( array( 'code' => 'status_taken', 'message' => 'Another track already has this status.' ) );
	WPCPM_Track_Store::$saved                                  = array();
	WPCPM_Flash::$set                                          = array();
	$_POST                                                     = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track', 'wpcpm_status' => 'In Sensei', 'wpcpm_key' => 'marketing', 'wpcpm_course_url' => $link, 'wpcpm_hours_target' => '', 'wpcpm_hue' => 'blue' );
	$refused_link_save                                         = outcome( array( $tool, 'handle_save' ) );
	ck( 'a Save refused for another reason gives the link with ' . $octet . ' back as typed',
		array( $refused_link_save, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['values']['course_url'] ?? null, WPCPM_Track_Store::$saved ),
		array( 'redirect', $link, array() ) );
}

WPCPM_Track_Store::$course_rule = false;
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$errors = array();
WPCPM_Track_Store::$saved  = array();
$GLOBALS['nonce']          = '';
$_POST                     = array();

echo "\n=== A question filled in by the program: the setting, saved and drawn (1.123.46) ===\n";

// The certificate code question of three live tracks is written by an Airtable automation, and the
// Student Report Card sent it back with every save, an empty box included (the test of 28 October
// 2026). The setting is a checkbox on the question's page, like the other flags: ticked, the
// question carries `read_only`, and the card draws it as a row with nothing posted.
$program_words = 'Filled in by the program: students see it but cannot change it';
$code_words    = 'When visible, copy and paste this number in the course Final Lesson Quiz';
$code_help     = 'Please, do not modify this field by yourself.';
$code_post     = array( 'track' => 13, 'wpcpm_question' => 'Certificate code', 'wpcpm_column' => 'Certificate code', 'wpcpm_type' => 'text', 'wpcpm_label' => $code_words, 'wpcpm_group' => 'wrapup', 'wpcpm_help' => $code_help );

ck( 'the setting has its words, the ones the question\'s page and History name it by',
    WPCPM_Track_Editor_Screen::property_labels()['read_only'] ?? null, $program_words );

$_POST   = $code_post + array( 'wpcpm_read_only' => '1' );
$ticked  = WPCPM_Track_Editor::posted_question( array() );
$_POST   = $code_post;
$plain   = WPCPM_Track_Editor::posted_question( array() );
$dropped = array();

foreach ( array( 'image', 'team' ) as $control ) {
	$_POST     = array( 'wpcpm_type' => $control, 'wpcpm_label' => 'Words', 'wpcpm_group' => 'project', 'wpcpm_read_only' => '1' );
	$dropped[] = array_key_exists( 'read_only', WPCPM_Track_Editor::posted_question( array() ) );
}

$_POST = array();

ck( 'ticked, the posted question carries read_only; unticked, it carries nothing, as before',
    array( $ticked['read_only'] ?? 'absent', array_key_exists( 'read_only', $plain ), array_diff_key( $ticked, array( 'read_only' => true ) ) === $plain ),
    array( true, false, true ) );
ck( 'a screenshot or the contribution team never carries it, whatever was posted: each is a control of its own on the card',
    $dropped, array( false, false ) );
ck( 'and the ticked question is one the real validator accepts',
    array_column( WPCPM_Track_Definition::validate( array( 'schema_version' => 1, 'status' => 'Marketing Track', 'key' => 'marketing', 'label' => 'Marketing Track', 'hue' => 'blue', 'questions' => array( 'Certificate code' => $ticked ) ) ), 'code' ),
    array() );

WPCPM_Track_Store::$tracks                                                    = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Certificate code'] = array( 'type' => 'text', 'label' => $code_words, 'group' => 'wrapup', 'help' => $code_help, 'airtable_type' => 'singleLineText' );
WPCPM_Track_Store::$saved                                                     = array();
$GLOBALS['nonce']                                                             = WPCPM_Track_Editor::ACTION_SAVE;

$before_tick = question_screen( WPCPM_Track_Builder::question_form( 13, 'Certificate code' ) );
$tick        = press_editor( 'handle_save', $code_post + array( 'wpcpm_read_only' => '1' ) );
$tick_saved  = WPCPM_Track_Store::$saved[13]['questions']['Certificate code'] ?? array();
$after_tick  = question_screen( WPCPM_Track_Builder::question_form( 13, 'Certificate code' ) );
$untick      = press_editor( 'handle_save', $code_post );
$untick_save = WPCPM_Track_Store::$saved[13]['questions']['Certificate code'] ?? array();
$after_untick = question_screen( WPCPM_Track_Builder::question_form( 13, 'Certificate code' ) );

ck( 'the setting round-trips: drawn unticked, saved ticked, drawn ticked, saved unticked, drawn unticked',
    array(
        false !== strpos( $before_tick, '<tr><th scope="row">' . $program_words . '</th><td><label for="wpcpm_read_only"><input type="checkbox" id="wpcpm_read_only" name="wpcpm_read_only" value="1" /> ' . $program_words . '</label></td></tr>' ),
        array( $tick[2]['status'] ?? '', $tick_saved ),
        false !== strpos( $after_tick, 'id="wpcpm_read_only" name="wpcpm_read_only" value="1" checked="checked" />' ),
        array( $untick[2]['status'] ?? '', array_key_exists( 'read_only', $untick_save ) ),
        false !== strpos( $after_untick, 'id="wpcpm_read_only" name="wpcpm_read_only" value="1" />' ),
    ),
    array(
        true,
        array( 'success', array( 'type' => 'text', 'label' => $code_words, 'group' => 'wrapup', 'help' => $code_help, 'read_only' => true, 'airtable_type' => 'singleLineText' ) ),
        true,
        array( 'success', false ),
        true,
    ) );

$refused_tick = question_screen(
	WPCPM_Track_Builder::question_form( 13, 'Certificate code' ),
	array( 'status' => 'error', 'message' => 'Refused.', 'question_values' => array( 'column' => 'Certificate code', 'type' => 'text', 'label' => $code_words, 'group' => 'wrapup', 'read_only' => true ) )
);

ck( 'a refused save draws the setting as it was typed', false !== strpos( $refused_tick, 'id="wpcpm_read_only" name="wpcpm_read_only" value="1" checked="checked" />' ), true );

// After the release an Administrator ticks it on the code question of three published tracks and
// publishes each again: the setting changes no column and no control, so it is no fork.
WPCPM_Track_Store::$tracks[13]['state']     = 'published';
WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Hours' => array(), 'Slack name' => array(), 'Certificate code' => array() ) );
WPCPM_Track_Store::$saved                   = array();
$locked_tick                                = press_editor( 'handle_save', $code_post + array( 'wpcpm_read_only' => '1' ) );

ck( 'a published question may still be ticked: the setting changes no column and no control',
    array( $locked_tick[2]['status'] ?? '', WPCPM_Track_Store::$saved[13]['questions']['Certificate code']['read_only'] ?? 'not saved' ),
    array( 'success', true ) );

WPCPM_Track_Store::$tracks                                                     = array( 13 => editable_track() );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['A screenshot']      = array( 'type' => 'image', 'label' => 'A screenshot', 'group' => 'project' );
WPCPM_Track_Store::$tracks[13]['definition']['questions']['Main Contribution Team'] = array( 'type' => 'team', 'label' => 'Your team', 'group' => 'project' );

ck( 'the setting is not offered on the Hours question, a screenshot or the contribution team, while every other control has it',
    array(
        substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'Hours' ) ), 'id="wpcpm_read_only"' ),
        substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'A screenshot' ) ), 'id="wpcpm_read_only"' ),
        substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'Main Contribution Team' ) ), 'id="wpcpm_read_only"' ),
        substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) ), 'id="wpcpm_read_only"' ),
        substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'Your blog' ) ), 'id="wpcpm_read_only"' ),
    ),
    array( 0, 0, 0, 1, 1 ) );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$saved  = array();
$GLOBALS['nonce']          = '';
$_POST                     = array();

echo "\n=== Every problem at its field, a stale save, and a press that runs once (1.123.58) ===\n";

/** The property form for track 13 as it is drawn now, with what a refusal flashed. */
function property_page( array $flash = array() ) {
	ob_start();
	WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $flash ) );

	return ob_get_clean();
}

/** The revision the drawn form carries in its hidden field. */
function drawn_revision( $html ) {
	return 1 === preg_match( '#<input type="hidden" id="wpcpm-track-revision" name="wpcpm_track_revision" value="([^"]*)" />#', $html, $m ) ? $m[1] : null;
}

/** What the property form posts for track 13, with these fields changed. */
function property_post( array $change = array() ) {
	return $change + array(
		'track'        => 13,
		'wpcpm_label'  => 'Marketing Track',
		'wpcpm_status' => 'Marketing Track',
		'wpcpm_key'    => 'marketing',
		'wpcpm_hue'    => 'blue',
	);
}

$GLOBALS['users'][9] = 'Ida Admin';
$GLOBALS['nonce']    = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$tracks       = array( 13 => editable_track() );
WPCPM_Track_Store::$refuse_save  = null;
WPCPM_Track_Store::$saved        = array();
WPCPM_Flash::$set                = array();
WPCPM_Track_Store::$errors       = array(
	array( 'code' => 'label_taken', 'where' => '', 'message' => 'Another track already goes by this name.' ),
	array( 'code' => 'status_taken', 'where' => '', 'message' => 'Another track already has this status.' ),
	array( 'code' => 'key_taken', 'where' => '', 'message' => 'Another track already has this key.' ),
);
$_POST   = property_post( array( 'wpcpm_label' => 'Typed name' ) );
$three   = outcome( array( $tool, 'handle_save' ) );
$flashed = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
$marked  = property_page( $flashed );

ck( 'a track with three problems names all three in the summary, each linked, and each field is marked: the flash holds three problems keyed by field',
    array( $three, $flashed['problems'] ?? null, WPCPM_Track_Store::$saved ),
    array( 'redirect', array( 'label' => 'Another track already goes by this name.', 'status' => 'Another track already has this status.', 'key' => 'Another track already has this key.' ), array() ) );
ck( 'and the drawn screen holds the summary, in a notice, linking the three fields, and three marked fields',
    array(
        substr_count( $marked, 'Three answers need a change' ),
        substr_count( $marked, 'class="wpcpm-errors notice notice-error inline"' ),
        substr_count( $marked, '<a href="#wpcpm_label">Name</a>' ) + substr_count( $marked, '<a href="#wpcpm_status">Airtable status</a>' ) + substr_count( $marked, '<a href="#wpcpm_key">Key</a>' ),
        substr_count( $marked, 'aria-invalid="true"' ),
        substr_count( $marked, 'id="wpcpm_label-problem">Another track already goes by this name.</p>' ),
        false !== strpos( $marked, 'id="wpcpm_label" name="wpcpm_label" value="Typed name" aria-invalid="true" aria-describedby="wpcpm_label-problem"' ),
        substr_count( $marked, 'class="notice notice-error is-dismissible"' ),
    ),
    array( 1, 1, 3, 3, 1, true, 0 ) );

// A rule of a question, or of the track as a whole, has no box on this form: it is listed, unlinked,
// and two rules about one box share the box's problem.
$mixed = WPCPM_Track_Builder::problems_of( array(
	array( 'code' => 'status_taken', 'where' => '', 'message' => 'Taken.' ),
	array( 'code' => 'status_named', 'where' => '', 'message' => 'Named.' ),
	array( 'code' => 'type_unknown', 'where' => 'Hours', 'message' => 'Needs a control.' ),
	array( 'code' => 'label_empty', 'where' => 'Hours', 'message' => 'Needs words.' ),
	array( 'code' => 'team_twice', 'where' => '', 'message' => 'Once.' ),
) );
ck( 'two rules about one box share its sentence, and a question\'s rule or a whole-track rule is a problem of no box', $mixed, array( 'status' => 'Taken. Named.', 'other-1' => 'Needs a control.', 'other-2' => 'Needs words.', 'other-3' => 'Once.' ) );

WPCPM_Track_Store::$errors = array();
WPCPM_Flash::$set          = array();

// A stale track: the form is drawn, somebody else saves the track, and the first form is posted.
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
$first_page    = property_page();
$first_form    = drawn_revision( $first_page );
$GLOBALS['saver'] = 9;
WPCPM_Track_Store::save( 13, WPCPM_Track_Store::get( 13 ) );
unset( $GLOBALS['saver'] );
$other_revision = WPCPM_Track_Store::revision( 13 );
WPCPM_Track_Store::$saved = array();
$_POST   = property_post( array( 'wpcpm_track_revision' => $first_form, 'wpcpm_label' => 'Typed over a stale page', 'wpcpm_hours_target' => '90' ) );
$stale   = outcome( array( $tool, 'handle_save' ) );
$flashed = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
$sentence = 'Nothing was saved: Ida Admin saved this track at ' . gmdate( 'F j, Y g:i a', WPCPM_Track_Store::saved_at( 13 ) ) . ', after you opened it. Your changes are still in the form: check them against the track\'s History and save again.';

ck( 'a stale track save is refused with the typing kept and who saved it named: nothing written, outcome track-stale',
    array( $first_form !== $other_revision, $stale, WPCPM_Track_Store::$saved, $flashed['outcome'] ?? '', $flashed['message'] ?? '', $flashed['problems'] ?? null ),
    array( true, 'redirect', array(), 'track-stale', $sentence, array() ) );
ck( 'and the kept values equal the posted ones',
    $flashed['values'] ?? null,
    array( 'label' => 'Typed over a stale page', 'status' => 'Marketing Track', 'key' => 'marketing', 'course_url' => '', 'hours_target' => '90', 'hue' => 'blue' ) );

$stale_page = property_page( $flashed );
ck( 'the refused page says it in a notice, without a summary, and holds the typing',
    array( substr_count( $stale_page, 'class="notice notice-error is-dismissible"><p>' . htmlspecialchars( $sentence, ENT_QUOTES ) ), substr_count( $stale_page, 'wpcpm-errors' ), false !== strpos( $stale_page, 'id="wpcpm_label" name="wpcpm_label" value="Typed over a stale page"' ), drawn_revision( $stale_page ) ),
    array( 1, 0, true, $other_revision ) );

// The page's next Save carries the revision it was just drawn with, so it is not stale.
$_POST   = property_post( array( 'wpcpm_track_revision' => drawn_revision( $stale_page ), 'wpcpm_label' => 'Typed over a stale page' ) );
$again   = outcome( array( $tool, 'handle_save' ) );
ck( 'saving again from the page the refusal drew writes it', array( $again, WPCPM_Track_Store::$saved[13]['label'] ?? null ), array( 'redirect', 'Typed over a stale page' ) );

// A person's own question move is not a change made elsewhere.
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$saved  = array();
$drawn     = drawn_revision( property_page() );
$GLOBALS['nonce'] = WPCPM_Track_Editor::ACTION_MOVE;
$mover     = press_editor( 'handle_move', array( 'track' => 13, 'wpcpm_question' => 'Your blog', 'wpcpm_direction' => 'up', 'wpcpm_async' => '1' ) );
$moved_at  = WPCPM_Track_Store::revision( 13 );
$GLOBALS['nonce'] = WPCPM_Track_Builder::ACTION_SAVE;
WPCPM_Track_Store::$saved = array();
WPCPM_Flash::$set         = array();
$_POST     = property_post( array( 'wpcpm_track_revision' => $mover[1]['data']['revision'] ?? '', 'wpcpm_label' => 'Renamed after a move' ) );
$after     = outcome( array( $tool, 'handle_save' ) );
$landed    = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
ck( 'a move then a Save on the same page is not stale: the move\'s answer carries the new revision, and the property is written',
    array( $drawn !== ( $mover[1]['data']['revision'] ?? null ), $mover[1]['data']['revision'] ?? null, $after, WPCPM_Track_Store::$saved[13]['label'] ?? null, $landed['status'] ?? '', $landed['outcome'] ?? 'none' ),
    array( true, $moved_at, 'redirect', 'Renamed after a move', 'success', 'none' ) );

// The same Save with the revision the page was drawn with, before the move, is stale.
WPCPM_Track_Store::$saved = array();
$_POST  = property_post( array( 'wpcpm_track_revision' => $drawn, 'wpcpm_label' => 'Renamed before the move' ) );
outcome( array( $tool, 'handle_save' ) );
ck( 'while a form drawn before a move on another page is refused', array( WPCPM_Track_Store::$saved, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['outcome'] ?? '' ), array( array(), 'track-stale' ) );

// A fresh save writes as before, and a form that posts no revision checks nothing.
WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$saved  = array();
WPCPM_Flash::$set          = array();
$_POST = property_post( array( 'wpcpm_track_revision' => drawn_revision( property_page() ), 'wpcpm_label' => 'Fresh name' ) );
$fresh = outcome( array( $tool, 'handle_save' ) );
ck( 'a fresh save writes as before', array( $fresh, WPCPM_Track_Store::$saved[13]['label'] ?? null, WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ]['status'] ?? '' ), array( 'redirect', 'Fresh name', 'success' ) );

WPCPM_Track_Store::$saved = array();
$_POST = property_post( array( 'wpcpm_label' => 'Name from an old form' ) );
outcome( array( $tool, 'handle_save' ) );
ck( 'and a form drawn before the field existed posts none, and is not refused for it', WPCPM_Track_Store::$saved[13]['label'] ?? null, 'Name from an old form' );

// A Publish or a Take off from elsewhere moves the post's modified date and saves nothing: an open
// property form is still current, and its Save leaves the track as published as it found it.
foreach ( array( 'Publish' => array( 'draft', 'published' ), 'Take off' => array( 'published', 'draft' ) ) as $press => $states ) {
	WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
	WPCPM_Track_Store::save( 13, WPCPM_Track_Store::get( 13 ) );
	WPCPM_Track_Store::$tracks[13]['state'] = $states[0];
	$open_form = drawn_revision( property_page() );
	WPCPM_Track_Store::$tracks[13]['state'] = $states[1]; // Another Administrator pressed it; the stamp is not theirs to move.
	WPCPM_Track_Store::$saved = array();
	WPCPM_Flash::$set         = array();
	$GLOBALS['nonce']         = WPCPM_Track_Builder::ACTION_SAVE;
	$_POST   = property_post( array( 'wpcpm_track_revision' => $open_form, 'wpcpm_label' => 'Saved after a ' . $press ) );
	$landed  = outcome( array( $tool, 'handle_save' ) );
	$flash   = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
	ck( 'Publish' === $press
		? 'a Publish from elsewhere does not make an open property form stale, and the Save leaves the track published'
		: 'a Take off from elsewhere does not make an open property form stale',
	    array( '' !== $open_form, $landed, WPCPM_Track_Store::$saved[13]['label'] ?? null, $flash['status'] ?? '', $flash['outcome'] ?? 'none', WPCPM_Track_Store::state( 13 ) ),
	    array( true, 'redirect', 'Saved after a ' . $press, 'success', 'none', $states[1] ) );
}

// Both learn-course rules belong to the Learn course box.
ck( 'a Learn course rule that is about the ID is listed at the Learn course box too',
    array_keys( WPCPM_Track_Builder::problems_of( array( array( 'code' => 'course_id', 'where' => '', 'message' => 'The Learn course ID must be a whole number.' ) ) ) ),
    array( 'course_url' ) );

// New track and Copy carry every problem too.
WPCPM_Track_Store::$errors = array(
	array( 'code' => 'status_taken', 'where' => '', 'message' => 'Another track already has this status.' ),
	array( 'code' => 'key_taken', 'where' => '', 'message' => 'Another track already has this key.' ),
);
$GLOBALS['nonce'] = WPCPM_Track_Builder::ACTION_NEW;
$_POST = array( 'wpcpm_label' => 'A new track', 'wpcpm_status' => 'Taken', 'wpcpm_key' => 'taken' );
outcome( array( $tool, 'handle_new' ) );
$new_flash = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
ob_start();
WPCPM_Track_Builder_Screen::render_new( array( 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $new_flash ) );
$new_page = ob_get_clean();
ck( 'a refused New track carries both problems, and its form marks both fields',
    array( array_keys( $new_flash['problems'] ?? array() ), substr_count( $new_page, 'Two answers need a change' ), substr_count( $new_page, 'aria-invalid="true"' ), false !== strpos( $new_page, 'name="wpcpm_label" value="A new track"' ) ),
    array( array( 'status', 'key' ), 1, 2, true ) );

$GLOBALS['nonce'] = WPCPM_Track_Builder::ACTION_DUPLICATE;
$_POST = array( 'track' => 13, 'wpcpm_label' => 'A copy', 'wpcpm_status' => 'Taken', 'wpcpm_key' => 'taken' );
outcome( array( $tool, 'handle_duplicate' ) );
$copy_flash = WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? array();
ob_start();
WPCPM_Track_Builder_Screen::render_duplicate( array( 'form' => WPCPM_Track_Builder::duplicate_form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => $copy_flash ) );
$copy_page = ob_get_clean();
ck( 'and so does a refused Copy',
    array( array_keys( $copy_flash['problems'] ?? array() ), substr_count( $copy_page, 'Two answers need a change' ), substr_count( $copy_page, 'aria-invalid="true"' ) ),
    array( array( 'status', 'key' ), 1, 2 ) );
WPCPM_Track_Store::$errors = array();

// Publish, Check and Take off run once.
$live_flight = $nothing_flight;
ob_start();
WPCPM_Track_Builder_Screen::render_publish( array( 'track' => 13, 'label' => 'Marketing Track', 'state' => 'changed', 'preflight' => $live_flight, 'checklist' => array(), 'can_make' => true, 'url' => '', 'flash' => array() ) );
$live_page = ob_get_clean();
$guarded   = function ( $action, $busy ) use ( $live_page ) {
	return 1 === preg_match( '#<form method="post" action="[^"]*" data-wpcpm-once data-wpcpm-busy="' . preg_quote( $busy, '#' ) . '">(?:(?!</form>).)*name="action" value="' . $action . '"#s', $live_page );
};
ck( 'Publish, Check and Take off are guarded with their busy words',
    array( $guarded( 'wpcpm_track_publish', 'Publishing' ), $guarded( 'wpcpm_track_verify', 'Checking' ), $guarded( 'wpcpm_track_unpublish', 'Taking it off' ) ),
    array( true, true, true ) );
ck( 'and so is the Publish that asks for the track\'s name first',
    substr_count( $asks, 'class="wpcpm-tracks__confirm" data-wpcpm-once data-wpcpm-busy="Publishing"' ),
    1 );
ck( 'and the mover tells the script what to say when its request cannot be sent',
    substr_count( question_screen( WPCPM_Track_Builder::question_form( 13, 'Slack name' ) ) . property_page(), 'data-wpcpm-unsent="The move could not be sent. The questions are back in the order last saved."' ) > 0,
    true );

echo "\n=== The question list's script, run by node ===\n";
$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip the script was not run: node is not on the path\n";
} else {
	$process = proc_open(
		escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/track-editor-move.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/track-editor.js' ) . ' 2>&1',
		array( 1 => array( 'pipe', 'w' ) ),
		$pipes
	);

	$out = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );

	fclose( $pipes[1] );

	$status = proc_close( $process );

	// As bin/test-student-modules.php reads its harness: each scenario line is counted here, the
	// summary is checked against the lines shown, and anything else is shown as it came.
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

// A certificate rule written into a live track by `wp wpcredits track_certificate` goes into the
// saved definition and the published copy alike, and the Track Builder shows nothing of it in this
// release: the track's page is drawn byte for byte as before.
echo "\n=== A certificate rule changes nothing on the track's page ===\n";

$live_track              = editable_track();
$live_track['state']     = 'published';
$live_track['published'] = $live_track['definition'];
$live_track['log']       = array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) );
WPCPM_Track_Store::$tracks = array( 13 => $live_track );
$_GET                      = array( 'wpcpm_track' => 13 );
ob_start();
$tool->render_admin_page();
$page_before = ob_get_clean();

$rule                                                   = array( 'questions' => array( 'Slack name' ), 'hours' => 40 );
WPCPM_Track_Store::$tracks[13]['definition']['certificate'] = $rule;
WPCPM_Track_Store::$tracks[13]['published']['certificate']  = $rule;
ob_start();
$tool->render_admin_page();
$page_after = ob_get_clean();
$_GET       = array();

ck( 'the track\'s page is drawn the same, byte for byte, once both copies carry a rule', array( '' !== $page_before, $page_after === $page_before ), array( true, true ) );

// A copy starts with no certificate rule, as it starts with no hours target: the rule's hours would
// be refused on a copy with no target, so a ruled track could not be copied at all, and a rule with
// no hours would hand the copy a rule for a code it does not have.
$copies = array();

foreach ( array( 'ruled' => array( 'questions' => array( 'Slack name' ), 'hours' => 40 ), 'unruled' => null ) as $case => $copy_rule ) {
	$ruled_track                               = editable_track();
	$ruled_track['definition']['hours_target'] = 40;

	if ( null !== $copy_rule ) {
		$ruled_track['definition']['certificate'] = $copy_rule;
	}

	WPCPM_Track_Store::$tracks     = array( 13 => $ruled_track );
	WPCPM_Track_Store::$errors     = array();
	WPCPM_Track_Store::$refuse     = null;
	WPCPM_Track_Store::$duplicated = array();
	$GLOBALS['nonce']              = WPCPM_Track_Builder::ACTION_DUPLICATE;
	$_POST                         = array( 'track' => 13, 'wpcpm_label' => 'Marketing Track copy', 'wpcpm_status' => 'Marketing Copy', 'wpcpm_key' => 'marketing-copy' );
	$copies[ $case ]               = array( outcome( array( $tool, 'handle_duplicate' ) ), WPCPM_Track_Store::$duplicated[0][1] ?? null );
}

$GLOBALS['nonce'] = '';
$_POST            = array();
$copy_errors      = is_array( $copies['ruled'][1] ) ? array_column( WPCPM_Track_Definition::validate( $copies['ruled'][1] ), 'code' ) : array( 'no copy' );

ck( 'a ruled track with hours duplicates, and the copy holds no certificate rule, so the rules find nothing to refuse in it',
	array( $copies['ruled'][0], array_key_exists( 'certificate', (array) $copies['ruled'][1] ), array_values( preg_grep( '/^certificate/', $copy_errors ) ) ),
	array( 'redirect', false, array() ) );
ck( 'and with no rule anywhere the copy is the same, byte for byte', array( $copies['unruled'][0], $copies['unruled'][1] === $copies['ruled'][1] ), array( 'redirect', true ) );

WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
WPCPM_Track_Store::$saved  = array();
$GLOBALS['nonce']          = '';
$_POST                     = array();


echo "\n=== Once the site keeps the record: the publish screen, its flashes and what a new track still needs ===\n";

// With the setting off the publish screen and both flashes are what they were: a draft with two columns to create
// and its checklist, and a live track with the check against Airtable, each pinned as a digest of the drawing.
/**
 * The publish screen's fixture with the setting off: a draft with two columns to create, and its checklist. A function,
 * so the run without the people class (at the top of this file) draws the same screen.
 *
 * @return array The preflight and the checklist.
 */
function ps_fixture() {
	$ps_flight    = array(
		'refusals'    => array(),
		'warnings'    => array(),
		'columns'     => array(
			'create' => array( 'Brand new', 'Favorite color' ),
			'ready'  => array( 'What you did' ),
			'detail' => array(
				'Brand new'      => array( 'type' => 'singleLineText' ),
				'Favorite color' => array( 'type' => 'singleSelect', 'options' => array( 'choices' => array( array( 'name' => 'Red' ), array( 'name' => 'Green' ) ) ) ),
			),
		),
		'choices'     => array( 'reports' => 'ok', 'students' => 'missing' ),
		'fields'      => array( 'now' => 120, 'after' => 122 ),
		'adds_status' => true,
		'ready'       => true,
		'definition'  => array( 'key' => 'marketing', 'status' => 'Marketing Track', 'label' => 'Marketing Track', 'course_url' => '', 'questions' => array( 'Brand new' => 1, 'Favorite color' => 2 ) ),
	);
	$ps_checklist = array(
		'automation' => array( 'label' => 'Add the status to the reports automation', 'detail' => 'Add "Marketing Track" to the condition.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
		'welcome'    => array( 'label' => 'Create the welcome email automation', 'detail' => 'Copy an existing one.', 'ticked' => true, 'by' => 7, 'at' => 1788000000 ),
		'choices'    => array( 'label' => 'Add the two Status choices', 'detail' => 'On both tables.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
	);

	return array( $ps_flight, $ps_checklist );
}
list( $ps_flight, $ps_checklist ) = ps_fixture();
$GLOBALS['users']    = array( 7 => 'Ada Lovelace' );
$ps_draw             = static function ( array $flight, array $checklist, $state, $label, $key = null ) {
	$args = array(
		'track'     => 12,
		'label'     => $label,
		'state'     => $state,
		'preflight' => $flight,
		'checklist' => $checklist,
		'can_make'  => true,
		'url'       => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder',
		'flash'     => array(),
	);

	if ( null !== $key ) {
		$args['key'] = $key;
	}

	ob_start();
	WPCPM_Track_Builder_Screen::render_publish( $args );

	return ob_get_clean();
};
$ps_off_draft = $ps_draw( $ps_flight, $ps_checklist, 'draft', 'Marketing Track' );
$ps_off_live  = $ps_draw( $ps_flight, $ps_checklist, 'published', 'Marketing Track' );
$ps_off_keyed = $ps_draw( $ps_flight, $ps_checklist, 'draft', 'Marketing Track', 'marketing' );

ck( 'off: the publish screen of a draft with two columns to create and its checklist, and of the live track, are today\'s drawings, byte for byte, with or without the track\'s key handed to it',
	array( md5( $ps_off_draft ), md5( $ps_off_live ), $ps_off_keyed === $ps_off_draft, substr_count( $ps_off_draft, 'I have done this' ), substr_count( $ps_off_live, 'Check it against Airtable' ) ),
	array( 'e4489984d39d37d7b2ce581041650969', 'f8030c42415bd89a206344703b9a8f54', true, 2, 1 ) );

// The page itself hands the screen the saved definition's key, and with the setting off draws what it drew.
WPCPM_Track_Store::$tracks       = array(
	21 => array(
		'definition' => array( 'key' => 'traducteurs', 'status' => 'Traducteurs Track', 'label' => 'Traducteurs Track', 'course_url' => '', 'questions' => array( 'What you translated' => array( 'type' => 'text', 'label' => 'What you translated', 'group' => 'onboarding' ) ) ),
		'state'      => 'draft',
		'log'        => array(),
		'published'  => null,
	),
);
$ps_site_flight                  = array(
	'refusals'    => array(),
	'warnings'    => array(),
	'columns'     => array( 'create' => array(), 'ready' => array( 'What you translated' ), 'detail' => array() ),
	'choices'     => array( 'reports' => 'ok', 'students' => 'ok' ),
	'fields'      => array( 'now' => 0, 'after' => 0 ),
	'adds_status' => true,
	'ready'       => true,
	'definition'  => WPCPM_Track_Store::$tracks[21]['definition'],
);
WPCPM_Track_Publish::$flight     = $ps_site_flight;
WPCPM_Track_Publish::$checklist  = array(
	'automation' => array( 'label' => 'Add the status to the reports automation', 'detail' => 'Add "Traducteurs Track" to the condition.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
	'welcome'    => array( 'label' => 'Create the welcome email automation', 'detail' => 'Copy an existing one.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
	'choices'    => array( 'label' => 'Add the two Status choices', 'detail' => 'On both tables.', 'ticked' => false, 'by' => 0, 'at' => 0 ),
);
$GLOBALS['flash']                = array();
$ps_page                         = static function ( $track ) use ( $tool ) {
	$_GET = array( 'wpcpm_publish' => $track );
	ob_start();
	$tool->render_admin_page();
	$_GET = array();

	return ob_get_clean();
};
$ps_off_page = $ps_page( 21 );

ck( 'off: the page draws the checklist with its ticks, the columns\' verdict in Airtable\'s words, and none of what a new track needs on the site',
	array( md5( $ps_off_page ), substr_count( $ps_off_page, 'What the site cannot do' ), substr_count( $ps_off_page, 'Every column this track writes to is already in the base.' ), substr_count( $ps_off_page, 'What a new track still needs on the site' ), substr_count( $ps_off_page, 'kept on the site' ) ),
	array( 'e6c46fb6095dc76f69d8ec4b0664a8ce', 1, 1, 0, 0 ) );

$ps_welcome  = 'Its welcome email: once the track is live, open Emails on the Administrator Dashboard, read &quot;Track welcome: Traducteurs Track, to the student&quot; and save it.';
$ps_command  = 'Its certificate, when it gives one: once the track is live, its rule and its code are set from the command line, with <code>wp wpcredits track_certificate traducteurs</code> and <code>wp wpcredits certificate_code traducteurs</code>. Each command says what it needs.';
$ps_columns  = '<h3>Columns</h3><p>There are no columns to create: a track&#039;s answers are kept on the site.</p>';
$ps_needs    = '<h3>What a new track still needs on the site</h3><ul class="wpcpm-tracks__checklist"><li class="wpcpm-tracks__item">' . $ps_welcome . '</li><li class="wpcpm-tracks__item">' . $ps_command . '</li></ul>';
$ps_absent   = static function ( $html ) {
	return array(
		substr_count( $html, 'already in the base' ),
		substr_count( $html, 'What the site cannot do' ),
		substr_count( $html, 'Add the status to the reports automation' ),
		substr_count( $html, 'I have done this' ),
		substr_count( $html, 'Check it against Airtable' ),
		preg_match( '#<form[^>]*>(?:(?!</form>).)*value="' . preg_quote( WPCPM_Track_Builder::ACTION_TICK, '#' ) . '"#s', $html ),
	);
};

WPCPM_Settings::$values['people_on_site'] = true;
$ps_site_page = $ps_page( 21 );
WPCPM_Track_Store::$tracks[21]['state'] = 'published';
$ps_site_live = $ps_page( 21 );
WPCPM_Track_Store::$tracks[21]['state'] = 'draft';
unset( WPCPM_Settings::$values['people_on_site'] );
$GLOBALS['site_pictures']['track-publish']      = $ps_site_page;
$GLOBALS['site_pictures']['track-publish-live'] = $ps_site_live;

ck( 'site mode: the publish screen of a draft says the answers are kept on the site under Columns, then what a new track still needs on the site, two items with no tick, the welcome named and the commands taking the track\'s key, letter for letter',
	array( substr_count( $ps_site_page, $ps_columns ), substr_count( $ps_site_page, $ps_needs ), substr_count( $ps_site_page, 'Publishing adds this track&#039;s status to &quot;Currently mentoring&quot; in Settings.' ), substr_count( $ps_site_page, 'Publish this track' ) ),
	array( 1, 1, 1, 1 ) );
ck( 'and no "Airtable" anywhere on it', substr_count( $ps_site_page . $ps_site_live, 'Airtable' ), 0 );
ck( 'and none of what is true of Airtable alone: no "already in the base", no "What the site cannot do", no checklist item, no tick, no check against Airtable, no form posting a tick',
	$ps_absent( $ps_site_page ), array( 0, 0, 0, 0, 0, 0 ) );
ck( 'site mode, the live track: no check against Airtable, the way off the live site still offered, and the same two items',
	array( $ps_absent( $ps_site_live ), substr_count( $ps_site_live, 'Take it off the live site' ), substr_count( $ps_site_live, $ps_needs ) ),
	array( array( 0, 0, 0, 0, 0, 0 ), 1, 1 ) );
ck( 'the site-mode drawing, pinned', md5( $ps_site_page ), '7ae0d60a6257101a6e423cad7f305559' );
ck( 'and with the setting off again the page is today\'s, byte for byte', $ps_page( 21 ), $ps_off_page );

// A name and a key that are not plain text reach the page encoded.
WPCPM_Settings::$values['people_on_site'] = true;
$ps_odd = $ps_draw( $ps_site_flight, array(), 'draft', 'Pădure <b>Înaltă</b>', 'padure"x' );
unset( WPCPM_Settings::$values['people_on_site'] );
ck( 'site mode: a name with markup and a key with a quote in them are encoded on the way out, the key inside each command\'s <code>',
	array( substr_count( $ps_odd, 'Track welcome: Pădure &lt;b&gt;Înaltă&lt;/b&gt;, to the student' ), substr_count( $ps_odd, 'with <code>wp wpcredits track_certificate padure&quot;x</code> and <code>wp wpcredits certificate_code padure&quot;x</code>.' ), substr_count( $ps_odd, '<b>' ) ),
	array( 1, 1, 0 ) );

// The flashes: off as they were, in site mode the track is live and nothing of Airtable.
$tool                        = new WPCPM_Track_Builder();
$GLOBALS['can_manage']       = true;
$_POST                       = array( 'track' => 21 );
$ps_flashes                  = array();
foreach ( array( false, true ) as $ps_on ) {
	if ( $ps_on ) {
		WPCPM_Settings::$values['people_on_site'] = true;
	}

	$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_PUBLISH;
	WPCPM_Track_Publish::$answer = array( 'created' => array(), 'published' => true );
	WPCPM_Flash::$set            = array();
	$ps_out                      = outcome( array( $tool, 'handle_publish' ) );
	$ps_flashes[]                = array( $ps_out, WPCPM_Flash::$set['track-builder'] ?? null );
	$GLOBALS['nonce']            = WPCPM_Track_Builder::ACTION_UNPUBLISH;
	WPCPM_Track_Publish::$answer = null;
	WPCPM_Flash::$set            = array();
	$ps_out                      = outcome( array( $tool, 'handle_unpublish' ) );
	$ps_flashes[]                = array( $ps_out, WPCPM_Flash::$set['track-builder'] ?? null );

	unset( WPCPM_Settings::$values['people_on_site'] );
}
$GLOBALS['nonce']            = '';
$_POST                       = array();
WPCPM_Track_Publish::$answer = null;

ck( 'off: the publish flash and the unpublish flash are today\'s, letter for letter',
	array( $ps_flashes[0], $ps_flashes[1] ),
	array(
		array( 'redirect', array( 'status' => 'success', 'message' => 'The track is live. Nothing had to be created in Airtable: every column was already there.' ) ),
		array( 'redirect', array( 'status' => 'success', 'message' => 'The track is a draft again. Nothing was changed in Airtable, and its status is still in "Currently mentoring".' ) ),
	) );
ck( 'site mode: the publish flash is "The track is live." and the unpublish flash keeps the status, neither naming Airtable',
	array( $ps_flashes[2], $ps_flashes[3], substr_count( $ps_flashes[2][1]['message'] . $ps_flashes[3][1]['message'], 'Airtable' ) ),
	array(
		array( 'redirect', array( 'status' => 'success', 'message' => 'The track is live.' ) ),
		array( 'redirect', array( 'status' => 'success', 'message' => 'The track is a draft again, and its status is still in "Currently mentoring".' ) ),
		0,
	) );

// The screen asks whether the reader is loaded before it asks the reader: run without it, with the setting on, the
// suite draws today's screen, the setting's off words.
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' without-people 2>&1', $ps_bare_out, $ps_bare_status );
$ps_bare = implode( "\n", $ps_bare_out );
ck( 'with the people class not loaded and the setting on, the publish screen is today\'s drawing, byte for byte',
	array( $ps_bare_status, md5( $ps_bare ), $ps_bare === $ps_off_keyed ),
	array( 0, 'e4489984d39d37d7b2ce581041650969', true ) );

// A tick or its Undo pressed on a page drawn before the switch: refused before anything is written, the check's
// write never asked (the stand-in's tick() and untick() stand for the meta, the history row and the recompile).
$ps_ticks = array();
foreach ( array( false, true ) as $ps_on ) {
	foreach ( array( 'handle_tick' => WPCPM_Track_Builder::ACTION_TICK, 'handle_untick' => WPCPM_Track_Builder::ACTION_UNTICK ) as $ps_handler => $ps_action ) {
		if ( $ps_on ) {
			WPCPM_Settings::$values['people_on_site'] = true;
		}

		$GLOBALS['nonce']             = $ps_action;
		$_POST                        = array( 'track' => 21, 'item' => 'automation' );
		WPCPM_Track_Publish::$answer  = null;
		WPCPM_Track_Publish::$ticked  = array();
		WPCPM_Flash::$set             = array();
		$GLOBALS['last_redirect']     = '';
		$ps_ticks[ ( $ps_on ? 'site ' : 'off ' ) . $ps_handler ] = array( outcome( array( $tool, $ps_handler ) ), WPCPM_Flash::$set['track-builder'] ?? null, WPCPM_Track_Publish::$ticked, $GLOBALS['last_redirect'] );

		unset( WPCPM_Settings::$values['people_on_site'] );
	}
}
$GLOBALS['nonce'] = '';
$_POST            = array();
$ps_back          = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder&wpcpm_publish=21';
$ps_refused       = array( 'status' => 'error', 'message' => 'The site keeps the students\' and mentors\' record now, so this list is no longer used. Nothing was changed.' );
ck( 'off: a tick and an Undo are taken as before, each written once and said as before',
	array( $ps_ticks['off handle_tick'], $ps_ticks['off handle_untick'] ),
	array(
		array( 'redirect', array( 'status' => 'success', 'message' => 'Ticked, and recorded against your name.' ), array( array( 'tick', 21, 'automation' ) ), $ps_back ),
		array( 'redirect', array( 'status' => 'success', 'message' => 'The tick is taken back.' ), array( array( 'untick', 21, 'automation' ) ), $ps_back ),
	) );
ck( 'site mode: a tick and an Undo from an older page are refused before anything is written, with the one sentence, letter for letter, back on the publish screen',
	array( $ps_ticks['site handle_tick'], $ps_ticks['site handle_untick'] ),
	array( array( 'redirect', $ps_refused, array(), $ps_back ), array( 'redirect', $ps_refused, array(), $ps_back ) ) );

// The mode is asked of the reader, never of the setting by its name, in every file this part of the release changed.
$ps_by_name = array();
foreach ( array( 'includes/tools/class-wpcpm-track-builder-screen.php', 'includes/tools/class-wpcpm-track-builder.php', 'includes/tools/class-wpcpm-duplicate-finder-screen.php', 'includes/modules/class-wpcpm-administrators-cards.php', 'includes/modules/class-wpcpm-institutions.php' ) as $ps_file ) {
	$ps_by_name[ $ps_file ] = substr_count( (string) file_get_contents( __DIR__ . '/../' . $ps_file ), 'people_on_site' );
}
ck( 'none of the five files reads the setting by its name: each asks WPCPM_People::on_site()', array_sum( $ps_by_name ), 0 );

// The editor, the list, New track and the copy's form, drawn with the setting off and on.
echo "\n=== The editor and the list once the site keeps the record ===\n";

$ea_url = 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder';

/**
 * Every drawing this part of the Track Builder makes, one string each, on the same four tracks.
 *
 * @param string $url The screen's address.
 * @return string[] Name => the drawn HTML.
 */
function ea_pictures( $url ) {
	$tracks = array(
		13 => editable_track(),
		11 => array(
			'definition' => array( 'key' => '150h', 'status' => 'In Sensei', 'label' => '150-hour Track', 'questions' => array( 'Hours' => array( 'type' => 'number' ), 'Slack name' => array( 'type' => 'text' ) ) ),
			'state'      => 'published',
			'log'        => array( array( 'at' => 1788000000, 'by' => 7, 'did' => 'publish' ) ),
			'published'  => array( 'key' => '150h' ),
		),
		14 => array(
			'definition' => array( 'key' => 'writing', 'status' => 'Writing Track', 'label' => 'Writing Track', 'course_url' => '', 'questions' => array() ),
			'state'      => 'published',
			'log'        => array( array( 'at' => 1788200000, 'by' => 7, 'did' => 'publish' ) ),
			'published'  => array( 'key' => 'writing' ),
		),
		15 => array(
			'definition' => array( 'key' => 'dev', 'status' => 'Developer Track', 'label' => 'Developer Track', 'course_url' => '', 'questions' => array() ),
			'state'      => 'draft',
			'log'        => array(),
			'published'  => null,
		),
	);

	$tracks[13]['definition']['questions']['Focus'] = array( 'type' => 'select', 'label' => 'Your focus', 'group' => 'onboarding', 'options' => array( 'Design', 'Code' ) );
	$tracks[13]['definition']['questions']['Grade'] = array( 'type' => 'number', 'label' => 'Your grade', 'group' => 'wrapup', 'min' => 0, 'max' => 10, 'step' => 0.01 );
	$tracks[13]['published']                        = array( 'questions' => array( 'Slack name' => array() ) );

	WPCPM_Track_Store::$tracks                  = $tracks;
	WPCPM_Students_Sync::$counts                = array();
	WPCPM_Tracks::$live                         = array(
		'Marketing Track' => array( 'key' => 'marketing', 'label' => 'Marketing Track', 'post' => 13 ),
		'Writing Track'   => array( 'key' => 'writing', 'label' => 'Writing Track', 'post' => 14 ),
	);
	WPCPM_Settings::$values['student_statuses'] = array( 'Writing Track', 'Paused' );
	$GLOBALS['opts']['wpcpm_tracks_skipped']    = array();

	$out = array();
	$one = static function ( callable $draw ) {
		ob_start();
		$draw();

		return ob_get_clean();
	};

	$out['list']      = $one( static function () use ( $url ) { WPCPM_Track_Builder_Screen::render_list( array( 'rows' => WPCPM_Track_Builder::rows(), 'url' => $url, 'flash' => array() ) ); } );
	$out['track']     = $one( static function () use ( $url ) { WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => $url, 'flash' => array() ) ); } );
	$out['published'] = $one( static function () use ( $url ) { WPCPM_Track_Editor_Screen::render_question( array( 'form' => WPCPM_Track_Builder::question_form( 13, 'Slack name' ), 'url' => $url, 'flash' => array() ) ); } );
	$out['select']    = $one( static function () use ( $url ) { WPCPM_Track_Editor_Screen::render_question( array( 'form' => WPCPM_Track_Builder::question_form( 13, 'Focus' ), 'url' => $url, 'flash' => array() ) ); } );
	$out['number']    = $one( static function () use ( $url ) { WPCPM_Track_Editor_Screen::render_question( array( 'form' => WPCPM_Track_Builder::question_form( 13, 'Grade' ), 'url' => $url, 'flash' => array() ) ); } );
	$out['new']       = $one( static function () use ( $url ) { WPCPM_Track_Builder_Screen::render_new( array( 'url' => $url, 'flash' => array() ) ); } );
	$out['duplicate'] = $one( static function () use ( $url ) { WPCPM_Track_Builder_Screen::render_duplicate( array( 'form' => WPCPM_Track_Builder::duplicate_form( 11 ), 'url' => $url, 'flash' => array() ) ); } );

	WPCPM_Tracks::$live = array();
	unset( WPCPM_Settings::$values['student_statuses'] );

	return $out;
}

$ea_off = ea_pictures( $ea_url );

WPCPM_Settings::$values['people_on_site'] = true;
$ea_site = ea_pictures( $ea_url );
unset( WPCPM_Settings::$values['people_on_site'] );

$ea_labels_off                            = WPCPM_Track_Builder_Screen::track_labels();
WPCPM_Settings::$values['people_on_site'] = true;
$ea_labels_site                           = WPCPM_Track_Builder_Screen::track_labels();
unset( WPCPM_Settings::$values['people_on_site'] );

foreach ( $ea_site as $ea_name => $ea_html ) {
	$GLOBALS['site_pictures']['track-builder-' . $ea_name] = $ea_html;
}

// Recorded before the editor asked whether a question may stay empty (1.123.146): without those two rows each is the one it was.
$ea_md5 = static function ( array $pictures ) {
	return array_map(
		static function ( $html ) {
			return md5( preg_replace( '#<tr><th scope="row">[^<]*</th><td><label for="wpcpm_(?:one_answer|optional)">.*?</td></tr>#s', '', $html ) );
		},
		$pictures
	);
};

ck( 'off: the list of four tracks, the track\'s page, a published question, a select, a number with a step, New track and the copy\'s form are today\'s drawings, byte for byte',
	$ea_md5( $ea_off ),
	array(
		'list'      => '271864bcdb69e1833b0e29ed2c64bb3d',
		// The track's page gained the Course invitation link's form, under the course (WordPress/WPCredits#315, #298),
		// whose box is drawn empty whatever is saved: the form posts that it was.
		'track'     => 'ba0ce1014b9a30227fef0e5be60cb9a5',
		'published' => 'fc440b70e2e822d5081eaff64436fe5e',
		'select'    => '4c3fae232f2661e5b1bf0d6053d5fc21',
		'number'    => '877b1094b436dc40e96fe998b9104454',
		'new'       => '3409cf885997367038a75c7d564ef125',
		'duplicate' => '536e111d220ce64c42f5b3e4fcc67001',
	) );
ck( 'and with the setting off again they are the same drawings', $ea_md5( ea_pictures( $ea_url ) ), $ea_md5( $ea_off ) );

$ea_editor = $ea_site['published'] . $ea_site['select'] . $ea_site['number'] . $ea_site['track'];

ck( 'off, the editor says "Airtable column" on the published question, on each unlocked question and on every Add form, and names its Airtable status on the track\'s page',
	array(
		substr_count( $ea_off['published'], '<strong>Airtable column</strong>' ),
		substr_count( $ea_off['select'], '>Airtable column</label>' ),
		substr_count( $ea_off['number'], '>Airtable column</label>' ),
		substr_count( $ea_off['track'], '>Airtable column</label>' ),
		substr_count( $ea_off['track'], '>Airtable status</label>' ),
	),
	array( 1, 1, 1, 3, 1 ) );
ck( 'site mode: no drawing of the editor holds "Airtable column", and each of its labels reads "Saved under"',
	array(
		substr_count( $ea_editor, 'Airtable column' ),
		substr_count( $ea_site['published'], '<strong>Saved under</strong> <code>Slack name</code>' ),
		substr_count( $ea_site['select'], '<label for="wpcpm_column">Saved under</label>' ),
		substr_count( $ea_site['number'], '<label for="wpcpm_column">Saved under</label>' ),
		substr_count( $ea_site['track'], '>Saved under</label>' ),
	),
	array( 0, 1, 1, 1, 3 ) );
ck( 'site mode: the published question\'s notice, an unlocked select\'s help, the step\'s help and Remove\'s confirmation, letter for letter',
	array(
		substr_count( $ea_site['published'], '<p class="wpcpm-question__locked">You can change the words at any time. Its kind of answer, its choices and the name it is saved under are fixed, because students&#039; answers are kept that way. To change those, remove the question and add a new one.</p>' ),
		substr_count( $ea_site['select'], '<p class="description">Students choose one of these.</p>' ),
		substr_count( $ea_site['number'], 'The step also sets how many decimal places an answer keeps: 1 for whole numbers, 0.01 for a grade.' ),
		substr_count( $ea_site['track'], 'data-wpcpm-confirm="Remove this question from the track? What students wrote in it stays on their enrollments."' ),
	),
	array( 1, 1, 1, 5 ) );
ck( 'and none of those four, nor a word of a base, is drawn in the editor with the setting off',
	array(
		substr_count( $ea_off['published'], 'You can change the words at any time' ),
		substr_count( $ea_off['select'], 'Students choose one of these.' ),
		substr_count( $ea_off['number'], 'an answer keeps' ),
		substr_count( $ea_off['track'], 'stays on their enrollments' ),
		substr_count( $ea_off['select'], 'A column that already exists in Airtable must offer every one of these; a new column is created with them.' ),
	),
	array( 0, 0, 0, 0, 1 ) );

$ea_type_label                            = array( WPCPM_Track_Editor_Screen::property_labels()['airtable_type'] );
WPCPM_Settings::$values['people_on_site'] = true;
$ea_type_label[]                          = WPCPM_Track_Editor_Screen::property_labels()['airtable_type'];
unset( WPCPM_Settings::$values['people_on_site'] );
ck( 'the History\'s name for a column\'s type: "Airtable column type" with the setting off, "Column type" in site mode',
	$ea_type_label, array( 'Airtable column type', 'Column type' ) );

// What the editor's presses answer, and the publish log's line of columns made, in both modes.
$ea_answers = array();
$ea_what    = new ReflectionMethod( 'WPCPM_Track_History_Screen', 'what' );
// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
if ( PHP_VERSION_ID < 80100 ) {
	$ea_what->setAccessible( true );
}
foreach ( array( 'off', 'site' ) as $ea_mode ) {
	if ( 'site' === $ea_mode ) {
		WPCPM_Settings::$values['people_on_site'] = true;
	}

	$GLOBALS['can_manage']                      = true;
	WPCPM_Track_Store::$tracks                  = array( 13 => editable_track() );
	WPCPM_Track_Store::$tracks[13]['published'] = array( 'questions' => array( 'Slack name' => array() ) );
	$GLOBALS['nonce']                           = WPCPM_Track_Editor::ACTION_SAVE;
	$ea_locked                                  = press_editor( 'handle_save', array( 'track' => 13, 'wpcpm_question' => 'Slack name', 'wpcpm_column' => 'Slack name', 'wpcpm_type' => 'textarea', 'wpcpm_label' => 'Your Slack name', 'wpcpm_group' => 'onboarding' ) );
	$GLOBALS['nonce']                           = WPCPM_Track_Editor::ACTION_REMOVE;
	$ea_removed                                 = press_editor( 'handle_remove', array( 'track' => 13, 'wpcpm_question' => 'Slack name' ) );
	WPCPM_Track_Store::$tracks                  = array( 13 => editable_track() );
	$GLOBALS['nonce']                           = WPCPM_Track_Editor::ACTION_DELETE;
	$ea_deleted                                 = press_editor( 'handle_delete', array( 'track' => 13 ) );
	$ea_answers[ $ea_mode ]                     = array( $ea_locked[2]['message'], $ea_removed[2]['message'], $ea_deleted[2]['message'], $ea_what->invoke( null, array( 'did' => 'columns', 'detail' => array( 'columns' => array( 'Slack name', 'Hours' ) ) ), array() ) );

	unset( WPCPM_Settings::$values['people_on_site'] );
}
$GLOBALS['nonce'] = '';
$_POST            = array();

ck( 'off: a published question\'s control changed, a question removed, a track deleted and the columns a publish made are said as today, letter for letter',
	$ea_answers['off'],
	array(
		'This question has been published, so its control and its choices are fixed: the column in Airtable has that shape. To ask it differently, remove it and add a new question with a column of its own.',
		'The question was removed from the track. Its column, and whatever students wrote in it, stay in Airtable.',
		'Marketing Track was deleted. It was never published, so nothing in Airtable or on the live site referred to it.',
		'Created in Airtable: Slack name, Hours',
	) );
ck( 'site mode: the same four in the site\'s words, letter for letter, and no "Airtable" in any',
	array( $ea_answers['site'], substr_count( implode( ' ', $ea_answers['site'] ), 'Airtable' ) ),
	array(
		array(
			'This question has been published, so its kind of answer and its choices are fixed: students\' answers are kept that way. To change those, remove the question and add a new one.',
			'The question was removed from the track. What students wrote in it stays on their enrollments.',
			'Marketing Track was deleted. It was never published, so nothing on the live site referred to it.',
			'Created the columns: Slack name, Hours',
		),
		0,
	) );

$ea_new_site = 'A track from nothing: its name, its status and its key, and the link of the Learn course it follows, when it follows one. With a link, the course&#039;s lessons are listed beside the questions, and the name is taken from the course when it is left empty. Everything else about the track, and every question, is edited on the page that opens next.';
$ea_new_off  = 'A track from nothing: its name, its Airtable status and its key, and the link of the Learn course it follows, when it follows one. With a link, the course&#039;s lessons are listed beside the questions, and the name is taken from the course when it is left empty. Everything else about the track, and every question, is edited on the page that opens next.';

ck( 'off: New track and the copy\'s form say "Airtable status", and New track says it in its sentence',
	array( substr_count( $ea_off['new'], '>Airtable status</label>' ), substr_count( $ea_off['duplicate'], '>Airtable status</label>' ), substr_count( $ea_off['new'], '<p>' . $ea_new_off . '</p>' ) ),
	array( 1, 1, 1 ) );
ck( 'site mode: New track and the copy\'s form say "Student status" and never "Airtable status", and New track\'s sentence is the site\'s, letter for letter',
	array(
		substr_count( $ea_site['new'], '<label for="wpcpm_status">Student status</label>' ),
		substr_count( $ea_site['duplicate'], '<label for="wpcpm_status">Student status</label>' ),
		substr_count( $ea_site['new'] . $ea_site['duplicate'], 'Airtable' ) + substr_count( $ea_site['track'], 'Airtable status' ),
		substr_count( $ea_site['new'], '<p>' . $ea_new_site . '</p>' ),
		$ea_labels_site['status'],
		$ea_labels_off['status'],
	),
	array( 1, 1, 0, 1, 'Student status', 'Airtable status' ) );

$ea_unlisted_off  = '<br /><span class="wpcpm-tracks__unlisted">Its status, &quot;Marketing Track&quot;, is not in &quot;Currently mentoring&quot; in Settings, so the next students sync treats everybody on this track as having left the program. Add it back there. <a href="https://example.test/administrator-dashboard/?view=settings#students-on-program">Open Students on the program</a></span>';
$ea_unlisted_site = '<br /><span class="wpcpm-tracks__unlisted">Its status, &quot;Marketing Track&quot;, is not in &quot;Currently mentoring&quot; in Settings, so the site treats everybody on this track as not current: they are on no mentor\'s list. Add it back there. <a href="https://example.test/administrator-dashboard/?view=settings#students-on-program">Open Students on the program</a></span>';

ck( 'off: the list\'s unlisted track names the next students sync',
	array( substr_count( $ea_off['list'], $ea_unlisted_off ), substr_count( $ea_off['list'], 'wpcpm-tracks__unlisted' ), substr_count( $ea_off['list'], 'the site treats everybody' ) ),
	array( 1, 1, 0 ) );
ck( 'site mode: the list\'s unlisted track says the site treats everybody on it as not current, and never the next students sync',
	array( substr_count( $ea_site['list'], str_replace( "mentor's", 'mentor&#039;s', $ea_unlisted_site ) ), substr_count( $ea_site['list'], 'wpcpm-tracks__unlisted' ), substr_count( $ea_site['list'], 'students sync' ) ),
	array( 1, 1, 0 ) );
ck( 'off: Delete\'s confirmation names Airtable; in site mode it is the site\'s sentence, letter for letter, and holds no "Airtable"',
	array(
		substr_count( $ea_off['list'], 'data-wpcpm-confirm="Delete Developer Track? It was never published, so nothing in Airtable or on the live site refers to it. This cannot be undone."' ),
		substr_count( $ea_site['list'], 'data-wpcpm-confirm="Delete Developer Track? It was never published, so nothing on the live site refers to it. This cannot be undone."' ),
		substr_count( $ea_site['list'], 'Airtable' ),
	),
	array( 1, 1, 0 ) );

$ea_by_name = array();
foreach ( array( 'includes/tools/class-wpcpm-track-builder-screen.php', 'includes/tools/class-wpcpm-track-editor-screen.php' ) as $ea_file ) {
	$ea_by_name[ $ea_file ] = substr_count( (string) file_get_contents( __DIR__ . '/../' . $ea_file ), 'people_on_site' );
}
ck( 'neither screen reads the setting by its name: each asks WPCPM_People::on_site()', array_sum( $ea_by_name ), 0 );

WPCPM_Track_Store::$tracks      = array( 13 => editable_track() );
WPCPM_Track_Publish::$flight    = array();
WPCPM_Track_Publish::$checklist = array();

echo "\n=== the course invitation link's form ===\n";

// The outside review of the departments build: a post that did not hold the box, or held it as a list, was read as an emptied box
// and removed the link; and a save the database refused was reported as done.
$invite_link  = 'https://learn.wordpress.org/?invite=own';
$invite_flash = static function () { return WPCPM_Flash::$set[ WPCPM_Track_Builder::FLASH ] ?? null; };
$invite_kept  = static function () { return get_option( WPCPM_Track_Invites::OPTION, 'no option' ); };
unset( $GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ] );

$GLOBALS['can_manage'] = false;
$GLOBALS['nonce']      = '';
$_POST                 = array( 'track' => 13, WPCPM_Track_Invites::FIELD => $invite_link );
ck( 'handle_invite dies on the capability before it reads the nonce, and saves nothing', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept() ), array( 'die: You do not have permission to manage the program.', 'no option' ) );

$GLOBALS['can_manage'] = true;
$GLOBALS['nonce']      = WPCPM_Track_Builder::ACTION_INVITE;
ck( 'a link typed for a track is saved, and the page says so', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', array( 13 => $invite_link ), array( 'status' => 'success', 'message' => 'The course invitation link is saved. New students on this track get it in their welcome email.' ) ) );
ck( 'and the press lands back on the track', false !== strpos( $GLOBALS['last_redirect'], 'wpcpm_track=13' ), true );

$_POST = array( 'track' => 13 );
ck( 'a post that does not hold the box removes nothing and says the link was not saved', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', array( 13 => $invite_link ), array( 'status' => 'error', 'message' => 'The course invitation link was not saved. Try again.' ) ) );

$_POST = array( 'track' => 13, WPCPM_Track_Invites::FIELD => array( '' ) );
ck( 'nor does a post that holds the box as a list', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash()['status'] ?? null ), array( 'redirect', array( 13 => $invite_link ), 'error' ) );

$_POST                  = array( 'track' => 13, WPCPM_Track_Invites::FIELD => '' );
$GLOBALS['write_fails'] = true;
ck( 'a removal the database refused is not reported as done', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', array( 13 => $invite_link ), array( 'status' => 'error', 'message' => 'The course invitation link was not saved. Try again.' ) ) );
$GLOBALS['write_fails'] = false;

$GLOBALS['lock_held'] = true;
ck( 'while another Administrator\'s save is running, this one is told to try again', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', array( 13 => $invite_link ), array( 'status' => 'error', 'message' => 'Another Administrator is saving a course invitation link right now. Try again in a moment.' ) ) );
$GLOBALS['lock_held'] = false;

ck( 'the box emptied removes the link, and the page says so', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', 'no option', array( 'status' => 'success', 'message' => 'The course invitation link is removed. New students on this track get no join link in their welcome.' ) ) );

// The live site's read of 29 December 2026: eight of ten welcomes were sent as an Administrator's edit, saved before the
// placeholder existed. The link is then never printed in that email, so the page must not promise it: the press says
// which email does not carry the link, and the form says so until the text holds the placeholder.
$GLOBALS['mail_text'] = array( 'enrollment-welcome-marketing' => array( 'subject' => 's', 'body' => 'A welcome as an Administrator rewrote it.' ) );
$_POST                = array( 'track' => 13, WPCPM_Track_Invites::FIELD => $invite_link );
ck( 'a link saved for a track whose welcome is sent as edited without the placeholder: saved, and the page says the welcome does not print it', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', array( 13 => $invite_link ), array( 'status' => 'success', 'message' => 'The course invitation link is saved. This track\'s welcome email is sent with an edited text that does not hold {course_invite_link}, so it does not print the link.' ) ) );

$invite_page = static function () {
	WPCPM_Track_Store::$tracks = array( 13 => editable_track() );
	ob_start();
	WPCPM_Track_Builder_Screen::render_form( array( 'form' => WPCPM_Track_Builder::form( 13 ), 'url' => 'https://example.test/wp-admin/admin.php?page=wpcpm-tool-track-builder', 'flash' => array() ) );

	return ob_get_clean();
};
$invite_note = 'This track\'s welcome email is sent with an edited text that does not hold {course_invite_link}, so it does not print the link. Add {course_invite_link} to the text where the link should stand, or restore the original.';
$invite_drawn = $invite_page();
ck( 'the track\'s page says so under Course invitation link, with the way to the email\'s text', array( false !== strpos( $invite_drawn, esc_html( $invite_note ) ), 1 === preg_match( '/<a href="[^"]*wpcpm_emails_one=enrollment-welcome-marketing">Open the email&#039;s text<\/a>/', $invite_drawn ) ), array( true, true ) );

// The outside review of this change: above its own warning the page still said the welcome prints the link.
ck( 'beside the warning the page no longer says the welcome prints the link, and still says where the link is kept', array( false === strpos( $invite_drawn, 'The student welcome prints it' ), false !== strpos( $invite_drawn, 'It is kept on this site only, never in the track&#039;s History.' ) ), array( true, true ) );

// And a welcome into which an Administrator typed the saved address itself carries the link: no warning, and the
// press may promise it.
$GLOBALS['mail_text']['enrollment-welcome-marketing']['body'] = 'A welcome with the address typed in: ' . $invite_link;
ck( 'a welcome that holds the saved address itself is not warned about, and the press promises it', array( false === strpos( $invite_page(), 'does not print the link' ), outcome( array( $tool, 'handle_invite' ) ), $invite_flash()['message'] ?? null ), array( true, 'redirect', 'The course invitation link is saved. New students on this track get it in their welcome email.' ) );
$GLOBALS['mail_text']['enrollment-welcome-marketing']['body'] = 'A welcome as an Administrator rewrote it.';

$GLOBALS['mail_text']['invite-student'] = array( 'subject' => 's', 'body' => 'An invitation as an Administrator rewrote it.' );
ck( 'and names the invitation too when its edited text does not hold the placeholder', array( false !== strpos( $invite_page(), 'The student invitation is sent with an edited text that does not hold {course_invite_link}, so it does not print the link.' ), 1 === preg_match( '/wpcpm_emails_one=invite-student">Open the email&#039;s text/', $invite_page() ) ), array( true, true ) );

$GLOBALS['mail_text'] = array( 'enrollment-welcome-marketing' => array( 'subject' => 's', 'body' => "Welcome\n{course_invite_link}\n" ), 'invite-student' => array( 'subject' => 's', 'body' => "Hi\n{course_invite_link}\n" ) );
ck( 'once both texts hold the placeholder the page says nothing of it, and the press promises the welcome again', array( false === strpos( $invite_page(), 'does not print the link' ), outcome( array( $tool, 'handle_invite' ) ), $invite_flash()['message'] ?? null ), array( true, 'redirect', 'The course invitation link is saved. New students on this track get it in their welcome email.' ) );
$GLOBALS['mail_text'] = array();
unset( $GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ] );

$_POST = array( 'track' => 999, WPCPM_Track_Invites::FIELD => $invite_link );
ck( 'a track that does not exist is refused, and nothing is saved', array( outcome( array( $tool, 'handle_invite' ) ), $invite_kept(), $invite_flash() ), array( 'redirect', 'no option', array( 'status' => 'error', 'message' => 'That track does not exist.' ) ) );
$_POST = array();

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILURE(S)', $fail ) : 'ALL PASS', $total );
exit( $fail ? 1 : 0 );
