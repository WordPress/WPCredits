<?php
/**
 * The Students view of the Administrator Dashboard: every live enrollment from the site's record, filtered by state,
 * narrowed by track, institution and mentor, found by name, address or WordPress.org username, each row opening the
 * enrollment's card; read only, with its line, until the site keeps the record.
 *
 * What is pinned here and why:
 *
 * - **The public face:** `render()`, `shaped()`, `counts()`, `queue_url()`, `address_from()`, `forget()`, `init()` and
 *   `handle_csv()`, a final class, one hook (the CSV's); its private names; no write, no request, no post form and no
 *   Airtable anywhere in its file. The invitations it shows on request are `WPCPM_Student_Invites`', whose suite is
 *   bin/test-student-invites.php.
 * - **The twin of the Mentors view:** the head, the frame's messages, the muted line, the bar in one GET form that is
 *   the search landmark, the table and its empty line are drawn in the Mentors view's order and markup; the view has no
 *   class of its own, only the shared parts' (until the Mentors view is loaded the markup is pinned here).
 * - **The filter and the lede** count from the list view, on the whole list: Current (Enrolled, Paused and Pending
 *   graduation), Waiting for a decision, Paused, Pending graduation, Graduated, Left (Dropped out, Not continuing, Did not
 *   complete and Spam) and All, which a search and the narrowing never change.
 * - **Find:** a name (accents and letter case aside), an address (letter case aside) or a WordPress.org username as the
 *   list row holds it; never an answer, never a mentor's name: no meta is read for the list.
 * - **Narrow the list:** a track, an institution and a mentor, each compared exactly, in a fold that is open only when a
 *   narrowing is asked; the filter's links keep it and the search.
 * - **The rows:** ordered by name without regard to accents or letter case, then by key; the name the row's one link to
 *   the card; the institution under the name; a waiting enrollment made from a registration says its address is not
 *   confirmed; an empty value is "Not recorded" (or "No mentor") in a muted cell.
 * - **The card:** with an enrollment asked for, only the card's `render()` runs, with the key trimmed and the frame.
 * - **The setting off:** the same drawing and, once, after the head and the messages, the muted line; no form but the
 *   one that gets, no button but Find and Show, nothing written, no request. A viewer who does not manage the program
 *   gets nothing.
 * - **Country, Administrator and Started:** a student's country and Administrator are their institution's (the
 *   index's country; the schools an Administrator's own talks count as theirs, read once and only when asked); the start
 *   days are included, and a day that is none narrows nothing. An unknown country or Administrator finds nobody, with
 *   the fold open.
 * - **Sort:** each of the six columns, both ways; rows the sort holds equal stay in name order both ways, and a row with
 *   nothing to sort by comes last both ways. A sort the list does not have is the list as it opens.
 * - **Paging:** 20 rows at first, 50 or 100 on choice, kept for the reader and this list; a page past the last is the
 *   last. Every link (a state of the filter, a heading, a step, a size) and the file's form keep the state shown, the
 *   search, the narrowing and the sort; the file holds every page.
 * - **Clear all:** in the search, after Find, only while a search, a narrowing or a sort is set.
 * - **Layout:** nine cases the harness draws, on the `administrator/students` surface.
 * - **The CSV:** with the site keeping the record, the foot is one GET form to `admin-post.php` that carries the action,
 *   the view's arguments and the action's nonce (a field with no id), and one quiet "Download as CSV" with its
 *   consequence; with the setting off there is no foot. `handle_csv()` is read in a run of its own (it ends the request):
 *   the nonce (its action, its argument and the value the foot prints), then the capability, then the mode, before any
 *   row is read; the file holds the eight headings (translated) and a row for each student the list shows, each cell
 *   guarded, the BOM first and CRLF after every line, and no address, username, answer, note, accessibility need,
 *   hours or history; the end dates are read in lots of 500 posts, by one prepared query of the end date's own key and
 *   no priming of any post's meta, whatever the list's length, and the file's name is `students-<Y-m-d>.csv`. The
 *   stand-in `$wpdb` answers in the shape each read asks for, as WordPress does.
 *
 * The list view is read from the option that holds it; the parts and the card are the real ones; the institutions'
 * index, the history, the tracks and the account stand-ins are the suite's.
 *
 * Run from the plugin root:  php bin/test-students-view.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']          = array();
$GLOBALS['opt_reads']     = array();
$GLOBALS['opt_writes']    = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['meta_reads']    = array();
$GLOBALS['writes']        = array();
$GLOBALS['fetches']       = array();
$GLOBALS['mails']         = array();
$GLOBALS['hooks']         = array();
$GLOBALS['people_on_site'] = false;
$GLOBALS['audit']         = array();
$GLOBALS['audit_reads']   = array();
$GLOBALS['index_reads']   = 0;
$GLOBALS['combos']        = array();
$GLOBALS['enrollment_reads'] = array();

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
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

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return ! empty( $GLOBALS['translate_on'] ) ? 'T:' . $text : $text;
}

function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}

function esc_html__( $s, $d = null ) {
	return esc_html( $s );
}

function esc_attr( $s ) {
	return esc_html( $s );
}

function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}

function _n( $one, $many, $n, $d = null ) {
	return 1 === (int) $n ? $one : $many;
}

function number_format_i18n( $n, $d = 0 ) {
	return number_format( (float) $n, (int) $d );
}

function sanitize_text_field( $s ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) );
}

function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

function is_admin() {
	return false;
}

function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
}

function date_i18n( $format, $timestamp = null ) {
	return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
}

function get_option( $name, $fallback = false ) {
	$GLOBALS['opt_reads'][ $name ] = ( $GLOBALS['opt_reads'][ $name ] ?? 0 ) + 1;

	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['opt_writes'][] = array( $name, $autoload );

	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	$GLOBALS['opt_writes'][] = array( $name, $autoload );

	return true;
}

function delete_option( $name ) {
	$GLOBALS['writes'][] = 'delete_option ' . $name;

	return true;
}

// Every read of post meta is recorded: the list is read from the list view alone, so nothing here may be asked for.
/** The posts whose meta holds a value, letter case aside as the database compares it: what a find by a record's ID asks. */
function get_posts( $args ) {
	$ids = array();

	foreach ( $GLOBALS['pmeta'] as $id => $meta ) {
		if ( in_array( strtolower( (string) $args['meta_value'] ), array_map( 'strtolower', array_filter( $meta[ $args['meta_key'] ] ?? array(), 'is_string' ) ), true ) ) {
			$ids[] = (int) $id;
		}
	}

	return $ids;
}

/** A post is an enrollment once a check has written its key (`whole()`). */
function get_post( $id ) {
	return isset( $GLOBALS['pmeta'][ (int) $id ]['_wpcpm_enr_key'] ) ? (object) array( 'ID' => (int) $id, 'post_type' => WPCPM_Enrollments::POST_TYPE, 'post_status' => 'private', 'post_author' => '0' ) : null;
}

function _prime_post_caches( $ids, $terms = true, $meta = true ) {
	$GLOBALS['primed'][] = array( $ids, $meta );
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$GLOBALS['meta_reads'][] = array( (int) $id, $key );
	$rows                    = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : array();

	if ( $single ) {
		return empty( $rows ) ? '' : $rows[0];
	}

	return $rows;
}

function update_post_meta( $id, $key, $value ) {
	$GLOBALS['writes'][] = 'update_post_meta';

	return false;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['writes'][] = 'add_post_meta';

	return false;
}

function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['writes'][] = 'delete_post_meta';

	return false;
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_insert_post';

	return 0;
}

function wp_update_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = 'wp_update_post';

	return 0;
}

function update_user_meta( $id, $key, $value ) {
	$GLOBALS['writes'][]                         = 'update_user_meta';
	$GLOBALS['umeta'][ (int) $id ][ (string) $key ] = $value;

	return true;
}

function get_user_meta( $id, $key = '', $single = false ) {
	return isset( $GLOBALS['umeta'][ (int) $id ][ (string) $key ] ) ? $GLOBALS['umeta'][ (int) $id ][ (string) $key ] : '';
}

function get_current_user_id() {
	return (int) $GLOBALS['uid'];
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['writes'][] = 'set_transient';

	return false;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );

	return true;
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['fetches'][] = $url;

	return new WP_Error( 'wpcpm_test_no_network', 'No network in this suite.' );
}

function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

// Every hook added is kept, so a check can read what the view hooked: nothing.
function add_action( $hook = '', $callback = null, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );

	return true;
}

function add_filter( $hook = '', $callback = null, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );

	return true;
}

function register_post_type( $type, $args ) {}

function register_post_status( $status, $args = array() ) {}

// The tracks the Track Builder compiles, as `WPCPM_Program` reads them: their names, and the hours each is worked to
// (Track A to 150 hours, Track B to no target, so its hours read "12 h").
function apply_filters( $hook, $value ) {
	if ( 'wpcpm_program_labels' === $hook ) {
		return array(
			'Track A status' => 'Track A',
			'Track B status' => 'Track B',
		);
	}

	if ( 'wpcpm_program_hours_targets' === $hook ) {
		return array(
			'Track A status' => 150,
			'Track B status' => 0,
		);
	}

	return $value;
}

require_once __DIR__ . '/stubs/add-query-arg.php';

// The letters of the suite's names, taken off as core's own takes them.
function remove_accents( $text, $locale = '' ) {
	return strtr( (string) $text, array( 'ă' => 'a', 'Ă' => 'A', 'â' => 'a', 'Â' => 'A', 'î' => 'i', 'Î' => 'I', 'ș' => 's', 'Ș' => 'S', 'ț' => 't', 'Ț' => 'T', 'ź' => 'z', 'Ź' => 'Z', 'ż' => 'z', 'Ż' => 'Z', 'ł' => 'l', 'Ł' => 'L', 'ą' => 'a', 'Ą' => 'A', 'ę' => 'e', 'Ę' => 'E', 'ó' => 'o', 'Ó' => 'O', 'ś' => 's', 'Ś' => 'S', 'ć' => 'c', 'Ć' => 'C', 'ń' => 'n', 'Ń' => 'N', 'é' => 'e', 'É' => 'E', 'á' => 'a', 'Á' => 'A' ) );
}


// What the CSV's handler asks of the host: the address of admin-post.php, a nonce field, the nonce check (which dies when
// the suite says the nonce is bad), the headers' reset, and the meta cache (every prime is kept).
define( 'OBJECT', 'OBJECT' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'ARRAY_N', 'ARRAY_N' );
$GLOBALS['nonce_ok']   = true;
$GLOBALS['referer']    = array();
$GLOBALS['sent']       = array();
$GLOBALS['meta_cache'] = array();

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}

function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" id="' . $name . '" name="' . $name . '" value="nonce-' . $action . '" />';

	if ( $display ) {
		echo $field;
	}

	return $field;
}

function wp_style_is( $handle, $list = 'enqueued' ) {
	return true;
}

function wp_script_is( $handle, $list = 'enqueued' ) {
	return true;
}

function wp_enqueue_script( $handle ) {
}

function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( __( $text, $domain ) );
}

function cache_users( $ids ) {
}

function get_userdata( $id ) {
	return false;
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}

function wp_parse_str( $text, &$out ) {
	parse_str( (string) $text, $out );
}

function wp_create_nonce( $action = -1 ) {
	return 'nonce-' . $action;
}

// Passes only for the action the foot is made with, in the query argument the foot prints, holding the value it prints.
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
	$GLOBALS['referer'][] = array( $action, $query_arg );

	$printed = 'nonce-wpcpm_students_csv';

	if ( empty( $GLOBALS['nonce_ok'] ) || 'wpcpm_students_csv' !== $action || '_wpnonce' !== $query_arg || ( $_REQUEST[ $query_arg ] ?? null ) !== $printed ) {
		throw new Exception( 'wp_die:403:The link you followed has expired.' );
	}

	return 1;
}

function wp_die( $message = '', $code = 0 ) {
	throw new Exception( 'wp_die:' . $code . ':' . $message );
}

function nocache_headers() {
	$GLOBALS['sent'][] = 'nocache_headers';
}

function update_meta_cache( $type, $ids ) {
	$GLOBALS['meta_cache'][] = array( $type, $ids );

	return array();
}

/** The database as far as the CSV reads it: each query kept, and the end dates answered from the suite's post meta. */
class Suite_Wpdb {
	public $postmeta = 'wp_postmeta';
	public $queries  = array();

	public function prepare( $query, ...$args ) {
		if ( isset( $args[0] ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$at = 0;

		return preg_replace_callback(
			'/%[sd]/',
			static function ( $mark ) use ( &$args, &$at ) {
				$value = $args[ $at++ ];

				return '%d' === $mark[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}

	public function get_results( $query, $output = OBJECT ) {
		$this->queries[] = $query;
		$out             = array();

		if ( 1 !== preg_match( "/meta_key = '([^']*)'/", $query, $key ) || 1 !== preg_match( '/post_id IN \( ?([0-9, ]*) ?\)/', $query, $ids ) ) {
			return $out;
		}

		foreach ( array_filter( array_map( 'trim', explode( ',', $ids[1] ) ), 'strlen' ) as $id ) {
			if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key[1] ] ) ) {
				$row = array( 'post_id' => (string) (int) $id, 'meta_value' => $GLOBALS['pmeta'][ (int) $id ][ $key[1] ][0] );

				if ( ARRAY_N === $output ) {
					$row = array_values( $row );
				} elseif ( OBJECT === $output ) {
					$row = (object) $row;
				}

				$out[] = $row;
			}
		}

		return $out;
	}
}

$GLOBALS['wpdb'] = new Suite_Wpdb();

// Accounts 7, 8 and 9 manage the program, account 31 does not (the capability stand-in reads the capability asked).
$GLOBALS['manage'] = array( 7, 8, 9 );
$GLOBALS['uid']    = 7;
// Whose schools the talks count: School A is account 7's, both schools are account 8's, account 9 has none.
$GLOBALS['mine']       = array(
	7 => array( 'recSCHOOLA0000001' ),
	8 => array( 'recSCHOOLA0000001', 'recSCHOOLB0000001' ),
	9 => array(),
);
$GLOBALS['talk_reads'] = 0;
$GLOBALS['umeta']      = array();
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/plain-address.php';

/** The dashboard's address of a view, as the page prints it. */
class WPCPM_Administrators_Dashboard {
	const VIEW_ARG = 'wpcpm_view';

	public static function view_url( $view = 'overview' ) {
		return wpcpm_test_view_address( 'https://example.org/administrator-dashboard/?wpcpm_view=' . $view, (string) $view );
	}
}

/** The freeze of the record, as the release's own class answers it; the view never asks. */
class WPCPM_People_Freeze {
	public static function holds() {
		return ! empty( $GLOBALS['frozen'] );
	}

	public static function holds_fresh() {
		return self::holds();
	}
}

/** The people reader the card asks: the setting, and no enrollment on the record (every ask is kept). */
class WPCPM_People {
	const SOURCE_RECORD = 'record';

	public static function on_site() {
		return ! empty( $GLOBALS['people_on_site'] );
	}

	public static function enrollment( $key, $source = '' ) {
		$GLOBALS['enrollment_reads'][] = array( $key, $source );

		return null;
	}

	public static function mentor( $key, $source = '' ) {
		return null;
	}
}

/** The invitations, as far as the list asks: nobody waits for one and none is on hold. */
class WPCPM_Mail {
	const STAMPS = array();

	public static function queue() {
		return array();
	}

	public static function is_held( $id ) {
		return false;
	}

	public static function invite_progress() {
		return array( 'running' => false );
	}
}

/** The flash the card takes its outcome from: none. */
class WPCPM_Flash {
	public static function take( $channel ) {
		return null;
	}

	public static function peek_kept( $form ) {
		return array( 'values' => array(), 'problems' => array(), 'lasting' => false );
	}
}

/** The institutions' index: School A in Poland, School B in Romania, School C with no country, and a count of how often it was read. */
class WPCPM_Institutions_Index {
	public static function rows() {
		++$GLOBALS['index_reads'];

		return array(
			'recSCHOOLA0000001' => array( 'name' => 'School A ', 'country' => 'recCOUNTRY0000001', 'country_name' => 'Poland' ),
			'recSCHOOLB0000001' => array( 'name' => 'School B', 'country' => ' recCOUNTRY0000002 ', 'country_name' => 'Romania' ),
			'recSCHOOLC0000001' => array( 'name' => 'School C', 'country' => '', 'country_name' => '' ),
		);
	}

	public static function row( $record_id ) {
		$rows = self::rows();

		return isset( $rows[ $record_id ] ) ? $rows[ $record_id ] : null;
	}
}

/** The Partnerships view, as far as the Students view asks it: every school's facts, read and counted, and whose each is. */
class WPCPM_Institution_Talks_View {
	public static function facts() {
		++$GLOBALS['talk_reads'];

		return array(
			'recSCHOOLA0000001' => array( 'key' => 'recSCHOOLA0000001' ),
			'recSCHOOLB0000001' => array( 'key' => 'recSCHOOLB0000001' ),
			'recSCHOOLC0000001' => array( 'key' => 'recSCHOOLC0000001' ),
		);
	}

	public static function looked_after_by( array $facts, $account ) {
		return in_array( $facts['key'], $GLOBALS['mine'][ (int) $account ] ?? array(), true );
	}

	/** Whom a school is assigned to: School B alone to nobody. */
	public static function assignee_of( array $facts ) {
		return 'recSCHOOLB0000001' === $facts['key'] ? 0 : 7;
	}
}

/** The Administrators by account, in name order, as the settings list them. */
class WPCPM_Settings_Choices {
	public static function manager_accounts() {
		return array(
			7 => 'Administrator A',
			8 => 'Administrator B',
			9 => 'Administrator C',
		);
	}
}

/** The history of an enrollment: the rows the suite plants, newest first, and each ask kept. */
class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_TUTOR   = 'tutor';

	/** Of several, read at once: one ask, whatever number of keys it names. */
	public static function entries_for_enrollments( array $keys ) {
		if ( $keys ) {
			$GLOBALS['audit_reads'][] = array_values( $keys );
		}

		return array_combine( $keys, array_map( static function ( $key ) { return $GLOBALS['audit'][ $key ] ?? array(); }, $keys ) );
	}

	public static function entries_for_enrollment( $key, $limit = 50 ) {
		$GLOBALS['audit_reads'][] = array( $key, $limit );

		return isset( $GLOBALS['audit'][ $key ] ) ? array_slice( $GLOBALS['audit'][ $key ], 0, $limit > 0 ? $limit : null ) : array();
	}
}

/** The live tracks, as the Track Builder compiles them. */
class WPCPM_Tracks {
	public static function live() {
		return array(
			'Track A status' => array(
				'key'   => 'track-a',
				'label' => 'Track A',
			),
			'Track B status' => array(
				'key'   => 'track-b',
				'label' => 'Track B',
			),
		);
	}
}

/** The one combobox of the dashboards, as far as the view draws it: a select that says what it was asked. */
class WPCPM_Dashboards {
	public static function render_combo( array $args ) {
		$GLOBALS['combos'][] = $args;
		// The label and the select carry the classes the parts ask for, as the real field prints them: without its class a
		// select is as wide as its longest option, and the layout harness would draw a fold the page never shows.
		$label_class = '' !== (string) ( $args['label_class'] ?? '' ) ? ' class="' . esc_attr( $args['label_class'] ) . '"' : '';
		$box_class   = '' !== (string) ( $args['box_class'] ?? '' ) ? ' class="' . esc_attr( $args['box_class'] ) . '"' : '';
		echo '<label' . $label_class . ' for="' . esc_attr( $args['id'] ) . '">' . esc_html( $args['label'] ) . '</label><select' . $box_class . ' name="' . esc_attr( $args['name'] ) . '" id="' . esc_attr( $args['id'] ) . '">';

		foreach ( $args['options'] as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . ( (string) $value === (string) $args['current'] ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select>';
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
// The field Invitation and what it adds, whose own suite is bin/test-student-invites.php.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-invites.php';
// The boxes and the bar for several, whose own suite is bin/test-students-bulk.php.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk-view.php';

$view_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-view.php';
$view_here = file_exists( $view_file );

if ( $view_here ) {
	require_once $view_file;
}

$loaded_hooks = $GLOBALS['hooks'];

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

// ------------------------------------------------------------------ the record: nine enrollments and two mentors

$m1 = 'mntSITE0000000001';
$m2 = 'mntSITE0000000002';
$sa = 'recSCHOOLA0000001';
$sb = 'recSCHOOLB0000001';

/** One enrollment's row of the list view: its twelve fields. */
function student( $n, $name, $state, array $over = array() ) {
	return array_merge(
		array(
			'key'         => 'enrSITE0000000' . $n,
			'post_id'     => (int) $n,
			'user_id'     => 0,
			'name'        => $name,
			'email'       => 'student.' . $n . '@example.org',
			'username'    => 'student-' . $n,
			'track'       => 'track-a',
			'state'       => $state,
			'institution' => 'recSCHOOLA0000001',
			'mentor'      => '',
			'start'       => '2026-09-01',
			'hours'       => '',
		),
		$over
	);
}

function mentor_row( $key, $name, $state = 'active' ) {
	return array(
		'key'     => $key,
		'post_id' => 900 + (int) substr( $key, -2 ),
		'user_id' => 0,
		'name'    => $name,
		'email'   => strtolower( $key ) . '@example.org',
		'state'   => $state,
		'country' => '',
		'since'   => '0',
	);
}

/** Write a row of the list as the enrollment it stands for, whole, with what its registration answered. */
function whole( array $row, array $answers = array() ) {
	foreach ( array( 'key', 'name', 'email', 'username', 'track', 'state', 'institution', 'mentor', 'start', 'hours' ) as $field ) {
		$GLOBALS['pmeta'][ $row['post_id'] ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( $row[ $field ] );
	}

	$GLOBALS['pmeta'][ $row['post_id'] ][ WPCPM_Enrollments::FIELDS['registration'] ] = array( $answers );
}

/** Put a list of rows into the option the list view is read from, keyed as the view keys them. */
function keep_list( array $students, array $mentors ) {
	$list = array(
		'built'       => 1,
		'enrollments' => array(),
		'mentors'     => array(),
	);

	foreach ( $students as $row ) {
		$list['enrollments'][ $row['key'] ] = $row;
	}

	foreach ( $mentors as $row ) {
		$list['mentors'][ $row['key'] ] = $row;
	}

	$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $list;
}

$base_students = array(
	student( '101', 'Pădure Înaltă', 'enrolled', array( 'username' => 'padure-example', 'email' => 'Padure@Example.org', 'mentor' => $m1, 'hours' => '12' ) ),
	student( '102', 'Student B', 'registered', array( 'start' => '', 'track' => 'track-a', 'institution' => $sa ) ),
	student( '103', 'Student C', 'registered', array( 'track' => 'track-b', 'institution' => $sb, 'start' => '' ) ),
	student( '104', 'Student D', 'paused', array( 'mentor' => $m2, 'hours' => '30.5' ) ),
	student( '105', 'Student E', 'pending', array( 'track' => 'track-b', 'institution' => $sb, 'mentor' => $m1, 'hours' => '8' ) ),
	student( '106', 'Student F', 'graduated', array( 'mentor' => $m1, 'hours' => '150' ) ),
	student( '107', 'Student G', 'dropped_out', array( 'track' => 'track-b', 'institution' => $sb ) ),
	student( '108', 'Student H', 'failed', array( 'track' => '', 'institution' => '', 'start' => '' ) ),
	student( '109', 'Student I', 'spam', array( 'institution' => $sb ) ),
	student( '111', 'Student K', 'not_moving_forward', array( 'institution' => $sa ) ),
);
$base_mentors  = array(
	mentor_row( $m1, 'Źdźbło Łąkowe' ),
	mentor_row( $m2, 'Mentor B', 'inactive' ),
);

keep_list( $base_students, $base_mentors );

// What the history says of the two waiting enrollments: 102 was made from a registration, 103 by an Administrator.
$GLOBALS['audit']['enrSITE0000000102'] = array(
	array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'switch' ) ),
);
$GLOBALS['audit']['enrSITE0000000103'] = array(
	array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'administrator' ) ),
);

// An answer an enrollment holds, which no list may read: its word is in no name, address or username.
$GLOBALS['pmeta'][101]['_wpcpm_enr_answers'] = array( array( 'why' => 'zdzblo' ) );
$GLOBALS['pmeta'][101]['_wpcpm_enr_access']  = array( array( 'need' => 'a quiet room' ) );
$GLOBALS['pmeta'][101]['_wpcpm_enr_end']     = array( '2027-01-31' );
$GLOBALS['pmeta'][104]['_wpcpm_enr_end']     = array( '2027-03-15' );

/** What a recorder holds now, to be compared after a drawing. */
function recorded() {
	return array(
		'writes'  => $GLOBALS['writes'],
		'options' => $GLOBALS['opt_writes'],
		'fetches' => $GLOBALS['fetches'],
		'mails'   => $GLOBALS['mails'],
	);
}

$quiet = recorded();

// The CSV's handler ends the request after it has sent the file, so the suite reads what it sent from a second run of
// itself: the same stubs and the same record, the handler called once with what the first run asks for, and what it
// did printed as one line of JSON.
if ( isset( $argv[1] ) && 'csv-child' === $argv[1] ) {
	$spec = json_decode( (string) ( $argv[2] ?? '{}' ), true );

	$GLOBALS['uid']            = $spec['uid'] ?? 7;
	$GLOBALS['people_on_site'] = $spec['on_site'] ?? true;
	$GLOBALS['nonce_ok']       = $spec['nonce_ok'] ?? true;
	$GLOBALS['translate_on']   = ! empty( $spec['translate'] );
	$_GET                      = $spec['get'] ?? array();
	$_REQUEST                  = array_key_exists( 'request', $spec ) ? $spec['request'] : array( '_wpnonce' => 'nonce-wpcpm_students_csv' );

	if ( isset( $spec['students'] ) ) {
		keep_list( $spec['students'], $base_mentors );
	}

	// A long list: this many enrollments, named so that they sort in the order of their numbers, each with a post of its own.
	if ( isset( $spec['many'] ) ) {
		$long_list = array();

		for ( $i = 1; $i <= (int) $spec['many']; $i++ ) {
			$long_list[] = student( (string) ( 20000 + $i ), sprintf( 'Student %04d', $i ), 'enrolled' );
		}

		keep_list( $long_list, $base_mentors );
	}

	foreach ( $spec['ends'] ?? array() as $post_id => $end ) {
		$GLOBALS['pmeta'][ (int) $post_id ]['_wpcpm_enr_end'] = array( $end );
	}

	$GLOBALS['audit_reads'] = array();
	$GLOBALS['opt_reads'] = array();
	$GLOBALS['meta_reads'] = array();
	$GLOBALS['wpdb']->queries = array();
	$GLOBALS['died'] = '';
	ob_start();
	register_shutdown_function(
		static function () {
			$body = (string) ob_get_clean();

			fwrite(
				STDOUT,
				json_encode(
					array(
						'body'       => base64_encode( $body ),
						'sent'       => $GLOBALS['sent'],
						'died'       => $GLOBALS['died'],
						'referer'    => $GLOBALS['referer'],
						'list_reads' => $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0,
						'meta_reads' => $GLOBALS['meta_reads'],
						'history'    => $GLOBALS['audit_reads'],
						'meta_cache' => $GLOBALS['meta_cache'],
						'queries'    => $GLOBALS['wpdb']->queries,
						'writes'     => $GLOBALS['writes'],
					)
				)
			);
		}
	);

	try {
		WPCPM_Students_View::handle_csv();
	} catch ( Exception $e ) {
		$GLOBALS['died'] = $e->getMessage();
	}

	exit( 0 );
}

/**
 * The view as one request draws it: the viewer, the setting, the arguments of the address; the view's memory is
 * cleared first, as a new request has none.
 */
function draw( array $get = array(), $viewer = 7, $on_site = true, ?array $frame = null ) {
	if ( ! class_exists( 'WPCPM_Students_View' ) ) {
		return '';
	}

	$GLOBALS['uid']            = $viewer;
	$GLOBALS['people_on_site'] = $on_site;
	$_GET                      = $get;
	$frame                     = null === $frame ? array(
		'page_name' => 'Administrator Dashboard',
		'messages'  => static function () {
			echo '<div class="frame-messages">MESSAGES</div>';
		},
	) : $frame;

	WPCPM_Students_View::forget();
	ob_start();
	WPCPM_Students_View::render( $frame );

	return (string) ob_get_clean();
}

/** The rows the list holds for a filter, a find and a narrowing, by name, each as the page draws it. */
function held_rows( $show, $find = '', array $narrow = array() ) {
	$picked = new ReflectionMethod( 'WPCPM_Students_View', 'picked' );
	if ( PHP_VERSION_ID < 80100 ) { $picked->setAccessible( true ); }

	return array_map( static function ( $row ) { return WPCPM_Students_View::shaped( $row ); }, $picked->invoke( null, $show, $find, $narrow ) );
}

function view_rows( $show = 'current', $find = '', array $narrow = array() ) {
	if ( ! class_exists( 'WPCPM_Students_View' ) ) {
		return array( array( 'no class' => 1 ) );
	}

	WPCPM_Students_View::forget();

	return held_rows( $show, $find, $narrow );
}

/** The cells of a table's body rows, as the words a reader reads, a row's box left out. */
function table_rows( $html ) {
	$rows = array();

	if ( ! preg_match( '#<tbody[^>]*>(.*)</tbody>#s', $html, $body ) ) {
		return $rows;
	}

	preg_match_all( '#<tr role="row">(.*?)</tr>#s', $body[1], $trs );

	foreach ( $trs[1] as $tr ) {
		preg_match_all( '#<t[dh] [^>]*>(.*?)</t[dh]>#s', $tr, $tds );
		$rows[] = array_map(
			static function ( $cell ) {
				return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '<wbr>', '', preg_replace( '#<label class="wpcpm-ui-pick">.*?</label>#s', '', $cell ) ) ) ) ) );
			},
			$tds[1]
		);
	}

	return $rows;
}

/** The first line of each row's first cell: the name alone, whatever lines follow it. */
function first_words( $html ) {
	preg_match_all( '#<th scope="row"[^>]*>(?:<div class="wpcpm-ui-pick-cell"><label.*?</label><div class="wpcpm-ui-pick-cell__name">)?<a href="[^"]*">(.*?)</a>#s', $html, $m );

	return array_map(
		static function ( $cell ) {
			return html_entity_decode( strip_tags( str_replace( '<wbr>', '', $cell ) ) );
		},
		$m[1]
	);
}

/** A drawing without its foot, the form that downloads the list: what the view drew before the CSV, and draws with the setting off. */
function without_foot( $html ) {
	return (string) preg_replace( '#<form method="get" action="[^"]*admin-post\.php">.*?</form>#s', '', (string) $html );
}

/** A drawing without what does something with several students: the bar, a row's box and the way back to the bar, whose own suite is bin/test-students-bulk.php. */
function without_several( $html ) {
	$html = (string) preg_replace( '#<form method="post"[^>]*class="wpcpm-ui-pick-bar[^>]*>.*?</form>#s', '', (string) $html );
	$html = (string) preg_replace( '#<div class="wpcpm-ui-pick-jump".*?</a></div></div>#s', '', $html );
	$html = str_replace( WPCPM_UI::picks_open(), '', $html );

	return (string) preg_replace( '#<div class="wpcpm-ui-pick-cell"><label class="wpcpm-ui-pick">.*?</label><div class="wpcpm-ui-pick-cell__name">(.*?)</div></div></th>#s', '$1</th>', $html );
}

function filter_counts( $html ) {
	$out = array();

	if ( preg_match_all( '#data-wpcpm-filter="([^"]*)"><span class="wpcpm-ui-filter__label">([^<]*)</span> <span class="wpcpm-ui-count">([^<]*)</span>#', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $one ) {
			$out[ $one[1] ] = array( $one[2], $one[3] );
		}
	}

	return $out;
}

$line  = 'Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$none  = '<p class="wpcpm-ui-list__empty">No student matches.';
$hint  = 'A name, an email address or a WordPress.org username.';
$lede  = '<p class="wpcpm-head__lede">3 current enrollments; 2 waiting for a decision.</p>';
$base  = 'https://example.org/administrator-dashboard/?wpcpm_view=students';

// ------------------------------------------------------------------ the public face
echo "--- the public face\n";
ck( 'the class is there, and the file hooked nothing when it was loaded', array( $view_here, class_exists( 'WPCPM_Students_View' ), $loaded_hooks ), array( true, true, array() ) );

if ( class_exists( 'WPCPM_Students_View' ) ) {
	$class   = new ReflectionClass( 'WPCPM_Students_View' );
	$methods = array();
	foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$methods[] = $method->getName() . ( $method->isStatic() ? '' : ' (not static)' );
	}
	sort( $methods );
	ck( 'the public methods are render, shaped, keys, counts, queue_url, invited_last, address_from and forget, init and handle_csv', $methods, array( 'address_from', 'counts', 'forget', 'handle_csv', 'init', 'invited_last', 'keys', 'queue_url', 'render', 'shaped' ) );
	$signature = array();
	foreach ( array( 'render', 'counts' ) as $name ) {
		$params = array();
		foreach ( $class->getMethod( $name )->getParameters() as $param ) {
			$params[] = ( $param->getType() ? $param->getType() . ' ' : '' ) . '$' . $param->getName() . ( $param->isDefaultValueAvailable() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
		}
		$signature[ $name ] = array( $params, (string) $class->getMethod( $name )->getReturnType() );
	}
	ck(
		'render( array $frame = array() ): void, counts(): array',
		$signature,
		array(
			'render' => array( array( "array \$frame = array (\n)" ), 'void' ),
			'counts' => array( array(), 'array' ),
		)
	);
	$names = array();
	foreach ( $class->getReflectionConstants() as $constant ) {
		$names[ $constant->getName() ] = $constant->isPrivate() ? 'private' : 'public';
	}
	$constants = $class->getConstants();
	ck( 'every constant is private', array_unique( array_values( $names ) ), array( 'private' ) );
	ck(
		'the view\'s name, the card\'s argument and the two arguments of its own',
		array( $constants['VIEW'] ?? null, $constants['ARG_ENROLLMENT'] ?? null, $constants['ARG_SHOW'] ?? null, $constants['ARG_FIND'] ?? null ),
		array( 'students', 'wpcpm_enrollment', 'wpcpm_students_show', 'wpcpm_students_find' )
	);
	ck(
		'the seven filters, Current the first',
		$constants['SHOW'] ?? null,
		array( 'current', 'registered', 'paused', 'pending', 'graduated', 'left', 'all' )
	);
	ck( 'the class is final', $class->isFinal(), true );
	$source = (string) file_get_contents( $view_file );
	ck(
		'one hook (the CSV\'s), no write, no request, no post form, no Airtable, no style of its own in the file',
		array( 1, 0, 0, 0, 0 ),
		array(
			preg_match_all( '/\b(add_action|add_filter|do_action|apply_filters)\s*\(/', $source ),
			preg_match( '/\b(update_option|add_option|delete_option|update_post_meta|add_post_meta|delete_post_meta|wp_insert_post|wp_update_post|update_user_meta|wp_mail|wp_remote_[a-z]+|set_transient)\s*\(/', $source ),
			preg_match( '/<form[^>]*method="post"|get_post_meta|_wpcpm_enr_answers/i', $source ),
			preg_match( '/new WPCPM_Airtable|WPCPM_Airtable::/', $source ),
			preg_match( '/<style|\.css|class="wpcpm-students/', $source ),
		)
	);
	ck( 'the class says the filter\'s Current is not the store\'s one-current rule', 1 === preg_match( '/Waiting for a decision/i', substr( $source, 0, (int) strpos( $source, 'final class' ) ) ) && false !== strpos( $source, 'current_states()' ), true );
}

// The dashboard's own strings, where it defines them.
ck(
	'the dashboard\'s view and argument names, where it defines them, are the view\'s',
	array(
		defined( 'WPCPM_Administrators_Dashboard::VIEW_STUDENTS' ) ? constant( 'WPCPM_Administrators_Dashboard::VIEW_STUDENTS' ) : 'students',
		defined( 'WPCPM_Administrators_Dashboard::ARG_ENROLLMENT' ) ? constant( 'WPCPM_Administrators_Dashboard::ARG_ENROLLMENT' ) : 'wpcpm_enrollment',
	),
	class_exists( 'WPCPM_Students_View' )
		? array( ( new ReflectionClass( 'WPCPM_Students_View' ) )->getConstant( 'VIEW' ), ( new ReflectionClass( 'WPCPM_Students_View' ) )->getConstant( 'ARG_ENROLLMENT' ) )
		: array( 'no class', 'no class' )
);

// ------------------------------------------------------------------ the card, asked for
echo "--- the card\n";
$card      = draw( array( 'wpcpm_enrollment' => 'enrSITE0000000101' ) );
$direct    = '';
if ( class_exists( 'WPCPM_Enrollment_Card' ) ) {
	$GLOBALS['enrollment_reads'] = array();
	$GLOBALS['uid']              = 7;
	ob_start();
	WPCPM_Enrollment_Card::render(
		'enrSITE0000000101',
		array(
			'page_name' => 'Administrator Dashboard',
			'messages'  => static function () {
				echo '<div class="frame-messages">MESSAGES</div>';
			},
		)
	);
	$direct = (string) ob_get_clean();
}
$GLOBALS['enrollment_reads'] = array();
$card                        = draw( array( 'wpcpm_enrollment' => ' enrSITE0000000101 ' ) );
ck( 'with an enrollment asked for (padded): the card\'s render() runs once, with the trimmed key, the record\'s reader asked once', array( $GLOBALS['enrollment_reads'], '' !== $card ), array( array( array( 'enrSITE0000000101', 'record' ) ), true ) );
ck( 'and only the card is drawn: what the card draws with the same frame, and no second head, no bar, no list, no form', array( $card === $direct, substr_count( $card, '<header' ), false === strpos( $card, 'wpcpm-ui-bar' ), false === strpos( $card, '<table' ), false === strpos( $card, '<form' ), substr_count( $card, 'MESSAGES' ) ), array( true, 1, true, true, true, 1 ) );
$unknown_card = draw( array( 'wpcpm_enrollment' => 'enrSITE0000009999' ) );
ck( 'an unknown key is the card\'s own not-found drawing, with the frame\'s name and messages', array( false !== strpos( $unknown_card, 'This enrollment is not on the site&#039;s record.' ), false !== strpos( $unknown_card, 'Administrator Dashboard' ), false !== strpos( $unknown_card, 'MESSAGES' ), false === strpos( $unknown_card, 'wpcpm-ui-bar' ) ), array( true, true, true, true ) );
$blank = draw( array( 'wpcpm_enrollment' => '   ' ) );
ck( 'a blank enrollment argument is no enrollment: the list', false !== strpos( $blank, $lede ), true );
$gone = draw( array( 'wpcpm_enrollment' => 'enrSITE0000000101' ), 31 );
ck( 'a viewer without the capability reaches no card, where the manager does', array( $gone, '' !== $card ), array( '', true ) );

// ------------------------------------------------------------------ site mode, account 7
echo "--- site mode\n";
$site = draw();
ck( 'the lede counts the current enrollments and those waiting for a decision, each as the site writes a number', false !== strpos( $site, $lede ), true );
ck( 'the head: the frame\'s page name and whose students are shown in the head row, the title Students, the lede, in that order', 1 === preg_match( '#^<header class="wpcpm-head"><div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row">Administrator Dashboard<div class="wpcpm-ui-viewing">(?:(?!</div>).)*</div></div><p class="wpcpm-head__title">Students</p>' . preg_quote( $lede, '#' ) . '</div></header>#', $site ), true );
ck( 'the frame\'s messages come right after the head, once, and the bar\'s form right after them', array( substr_count( $site, 'MESSAGES' ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div><form method="get" role="search">#', $site ) ), array( 1, true ) );
ck(
	'the filter: Current 3, Waiting for a decision 2, Paused 1, Pending graduation 1, Graduated 1, Left 4, All 10',
	filter_counts( $site ),
	array(
		'current'    => array( 'Current', '3' ),
		'registered' => array( 'Waiting for a decision', '2' ),
		'paused'     => array( 'Paused', '1' ),
		'pending'    => array( 'Pending graduation', '1' ),
		'graduated'  => array( 'Graduated', '1' ),
		'left'       => array( 'Left', '4' ),
		'all'        => array( 'All', '10' ),
	)
);
ck( 'the filter\'s current choice is Current by default, and only it', array( substr_count( $site, 'aria-current="page"' ), 1 === preg_match( '#aria-current="page" data-wpcpm-filter="current"#', $site ) ), array( 1, true ) );
ck( 'the table: Student, Track, State, Mentor, Started, Hours, each heading one that sorts, captioned Students, six columns, not wide', array( preg_match_all( '#<th scope="col"#', $site ), preg_match_all( '#<th scope="col" role="columnheader" class="[^"]*"[^>]*><a class="wpcpm-ui-sort[^>]*>(?:(?!</th>).)*<span class="wpcpm-ui-sort__plain">([^<]*)</span></th>#', $site, $th ) ? $th[1] : array(), 1 === preg_match( '#<caption class="screen-reader-text">Students</caption>#', $site ), false === strpos( $site, 'wpcpm-ui-table--wide' ) ), array( 6, array( 'Student', 'Track', 'State', 'Mentor', 'Started', 'Hours' ), true, true ) );
ck(
	'the rows of Current: Pădure Înaltă (Enrolled, its mentor, 12 of 150), Student D (Paused, 30.5 of 150), Student E (Pending graduation, no target so 8 h), by name without regard to accents',
	table_rows( $site ),
	array(
		array( 'Pădure Înaltă School A', 'Track A', 'Enrolled', 'Źdźbło Łąkowe', 'September 1, 2026', '12 of 150' ),
		array( 'Student D School A', 'Track A', 'Paused', 'Mentor B', 'September 1, 2026', '30.5 of 150' ),
		array( 'Student E School B', 'Track B', 'Pending graduation', 'Źdźbło Łąkowe', 'September 1, 2026', '8 h' ),
	)
);
ck( 'the first column is the row header, drawn as a body cell, and holds the row\'s box and its one link', array( 3, 3, 3 ), array( preg_match_all( '#<th scope="row" role="rowheader" class="wpcpm-ui-cell--text wpcpm-ui-cell--rowhead"><div class="wpcpm-ui-pick-cell"><label class="wpcpm-ui-pick"><input type="checkbox"[^>]*><span class="screen-reader-text">Select [^<]*</span></label><div class="wpcpm-ui-pick-cell__name"><a #', $site ), preg_match_all( '#<tr role="row"><th scope="row"#', $site ), preg_match_all( '#<a href="[^"]*wpcpm_enrollment=#', $site ) ) );
ck( 'the institution is the name\'s second line, trimmed, and no column of its own', array( 3, false !== strpos( $site, '</a> <span class="wpcpm-ui-cell__sub">School A</span></div></div></th>' ), false === strpos( $site, 'data-label="Institution"' ) ), array( 3, true, true ) );
ck( 'the state column joins the header line when stacked; the start is a date column and the hours a number column', array( 3, 3, 3 ), array( substr_count( $site, 'wpcpm-ui-cell--joins' ), substr_count( $site, '<td class="wpcpm-ui-cell--date' ), substr_count( $site, '<td class="wpcpm-ui-cell--num' ) ) );
$links = array();
if ( preg_match_all( '#<a href="([^"]*)">([^<]*)</a>#', $site, $lm, PREG_SET_ORDER ) ) {
	foreach ( $lm as $one ) {
		if ( false !== strpos( $one[1], 'wpcpm_enrollment=' ) ) {
			$links[ html_entity_decode( $one[2] ) ] = html_entity_decode( $one[1] );
		}
	}
}
ck( 'each name links to the card\'s address, the one the card is drawn at', $links, array( 'Pădure Înaltă' => $base . '&wpcpm_enrollment=enrSITE0000000101', 'Student D' => $base . '&wpcpm_enrollment=enrSITE0000000104', 'Student E' => $base . '&wpcpm_enrollment=enrSITE0000000105' ) );
ck( 'the state is its words in its tone as the states class gives it: Enrolled green, Paused plain, Pending graduation amber', array( substr_count( $site, '<span class="wpcpm-status wpcpm-status--green">Enrolled</span>' ), substr_count( $site, '<span class="wpcpm-status">Paused</span>' ), substr_count( $site, '<span class="wpcpm-status wpcpm-status--amber">Pending graduation</span>' ) ), array( 1, 1, 1 ) );
ck( 'no address, no username and no answer in a drawing that holds the rows', array( true, false, false, false, false ), array( false !== strpos( $site, 'Pădure Înaltă' ), false !== strpos( $site, '@example.org' ), false !== strpos( $site, 'padure-example' ), false !== strpos( $site, 'student-10' ), false !== strpos( $site, 'zdzblo' ) ) );

$waiting = draw( array( 'wpcpm_students_show' => 'registered' ) );
ck(
	'Waiting for a decision: the two waiting students, "Not recorded" for no start, "No mentor" for none, both muted',
	array( first_words( $waiting ), 2 === substr_count( $waiting, '<td class="wpcpm-ui-cell--text wpcpm-ui-cell--empty" role="cell" data-label="Mentor">No mentor</td>' ), 2 === substr_count( $waiting, '<td class="wpcpm-ui-cell--date wpcpm-ui-cell--empty" role="cell" data-label="Started">Not recorded</td>' ), 2 === substr_count( $waiting, '<td class="wpcpm-ui-cell--num wpcpm-ui-cell--empty" role="cell" data-label="Hours">Not recorded</td>' ) ),
	array( array( 'Student B', 'Student C' ), true, true, true )
);
$left = draw( array( 'wpcpm_students_show' => 'left' ) );
ck( 'Left: the dropped out, the not continuing, the did not complete and the spam, and a track kept as none is "Not recorded", muted, with no institution line under Student H', array( first_words( $left ), 1 === preg_match( '#data-label="Track">Not recorded</td>#', $left ), 1 === preg_match( '#>Student H</a></th>#', without_several( $left ) ) ), array( array( 'Student G', 'Student H', 'Student I', 'Student K' ), true, true ) );
$all = draw( array( 'wpcpm_students_show' => 'all' ) );
ck( 'All: the ten, by name', array( count( first_words( $all ) ), first_words( $all )[0] ?? '', first_words( $all )[9] ?? '' ), array( 10, 'Pădure Înaltă', 'Student K' ) );
ck( 'each filter shows its own enrollments', array( first_words( draw( array( 'wpcpm_students_show' => 'paused' ) ) ), first_words( draw( array( 'wpcpm_students_show' => 'pending' ) ) ), first_words( draw( array( 'wpcpm_students_show' => 'graduated' ) ) ) ), array( array( 'Student D' ), array( 'Student E' ), array( 'Student F' ) ) );
$unknown = draw( array( 'wpcpm_students_show' => 'everyone' ) );
ck( 'an unknown show is current', array( first_words( $unknown ), preg_match( '#aria-current="page" data-wpcpm-filter="current"#', $unknown ), 1 === preg_match( '#name="wpcpm_students_show" value="current"#', $unknown ) ), array( array( 'Pădure Înaltă', 'Student D', 'Student E' ), 1, true ) );

// ------------------------------------------------------------------ the rows and counts()
echo "--- rows and counts\n";
$expected_rows = array(
	array( 'key' => 'enrSITE0000000101', 'name' => 'Pădure Înaltă', 'track' => 'Track A', 'state' => 'enrolled', 'institution' => 'School A', 'mentor' => 'Źdźbło Łąkowe', 'start' => '2026-09-01', 'hours' => '12 of 150', 'unconfirmed' => false ),
	array( 'key' => 'enrSITE0000000104', 'name' => 'Student D', 'track' => 'Track A', 'state' => 'paused', 'institution' => 'School A', 'mentor' => 'Mentor B', 'start' => '2026-09-01', 'hours' => '30.5 of 150', 'unconfirmed' => false ),
	array( 'key' => 'enrSITE0000000105', 'name' => 'Student E', 'track' => 'Track B', 'state' => 'pending', 'institution' => 'School B', 'mentor' => 'Źdźbło Łąkowe', 'start' => '2026-09-01', 'hours' => '8 h', 'unconfirmed' => false ),
);
ck( 'shaped() gives each enrollment of the list its key, name, track, state, institution, mentor, start, hours, unconfirmed', view_rows(), $expected_rows );
ck( 'the default is Current, and an unknown show is Current', array( array_column( view_rows(), 'key' ), array_column( view_rows( 'nobody' ), 'key' ) ), array( array( 'enrSITE0000000101', 'enrSITE0000000104', 'enrSITE0000000105' ), array( 'enrSITE0000000101', 'enrSITE0000000104', 'enrSITE0000000105' ) ) );
ck( 'no row carries the address or the username out', array_values( array_unique( array_merge( ...array_map( 'array_keys', view_rows( 'all' ) ) ) ) ), array( 'key', 'name', 'track', 'state', 'institution', 'mentor', 'start', 'hours', 'unconfirmed' ) );
ck( 'the order is by name without regard to accents, then by key', array_column( view_rows( 'all' ), 'name' ), array( 'Pădure Înaltă', 'Student B', 'Student C', 'Student D', 'Student E', 'Student F', 'Student G', 'Student H', 'Student I', 'Student K' ) );
keep_list(
	array(
		student( '201', 'Zoe', 'enrolled' ),
		student( '202', 'adam', 'enrolled' ),
		student( '203', 'Édith', 'enrolled' ),
		student( '204', 'Ámber', 'enrolled' ),
		student( '205', 'Ámber', 'enrolled' ),
	),
	array()
);
WPCPM_Students_View::forget();
ck( 'the order folds accents and letter case: adam, Ámber, Ámber (by key), Édith, Zoe', array_column( view_rows( 'current' ), 'key' ), array( 'enrSITE0000000202', 'enrSITE0000000204', 'enrSITE0000000205', 'enrSITE0000000203', 'enrSITE0000000201' ) );
keep_list( $base_students, $base_mentors );
WPCPM_Students_View::forget();
if ( class_exists( 'WPCPM_Students_View' ) ) {
	WPCPM_Students_View::forget();
}
ck( 'counts(): each filter\'s key and its count', class_exists( 'WPCPM_Students_View' ) ? WPCPM_Students_View::counts() : array(), array( 'current' => 3, 'registered' => 2, 'paused' => 1, 'pending' => 1, 'graduated' => 1, 'left' => 4, 'all' => 10 ) );
ck( 'the lede and the filter\'s counts are the whole list\'s, whatever is shown', array( filter_counts( $left ), false !== strpos( $left, $lede ) ), array( filter_counts( $site ), true ) );

// ------------------------------------------------------------------ Find
echo "--- find\n";
foreach ( array( 'PADURE', 'padure@example', 'padure-example', '@padure-example', ' padure ', 'PADURE@EXAMPLE.ORG', 'https://profiles.wordpress.org/padure-example/' ) as $find ) {
	ck( 'find "' . $find . '" in All finds Pădure Înaltă alone', first_words( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => $find ) ) ), array( 'Pădure Înaltă' ) );
}
ck( 'find "student b" finds Student B, and "STUDENT.102@" its address', array( first_words( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'student b' ) ) ), first_words( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'STUDENT.102@' ) ) ), first_words( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'student-102' ) ) ) ), array( array( 'Student B' ), array( 'Student B' ), array( 'Student B' ) ) );
keep_list(
	array(
		student( '301', 'Pădure Înaltă', 'enrolled' ),
		student( '302', 'Padure Inalta', 'enrolled' ),
		student( '303', 'Student Z', 'enrolled', array( 'user_id' => 4303 ) ),
		student( '304', 'Ana  Maria', 'enrolled' ),
		student( '305', "Ana\xC2\xA0Maria", 'enrolled' ),
		student( '306', 'Ana Maria', 'enrolled' ),
	),
	array()
);
WPCPM_Students_View::forget();
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync { const META_PENDING = 'wpcpm_student_pending_since'; }
}
/** One account: the student signs in with another address than the one on their record. */
function get_user_by( $field, $value ) { return 'email' === $field && 'signs.in@example.org' === strtolower( (string) $value ) ? (object) array( 'ID' => 4303 ) : false; }
ck( 'the address a student signs in with finds them too, where the record holds another; one nobody has finds nobody', array( first_words( draw( array( 'wpcpm_students_find' => 'Signs.In@example.org' ) ) ), first_words( draw( array( 'wpcpm_students_find' => 'nobody@example.org' ) ) ) ), array( array( 'Student Z' ), array() ) );
ck( 'a find typed with accents finds a name stored with them and one stored without them', array( first_words( draw( array( 'wpcpm_students_find' => 'Pădure' ) ) ), first_words( draw( array( 'wpcpm_students_find' => 'înaltă' ) ) ) ), array( array( 'Pădure Înaltă', 'Padure Inalta' ), array( 'Pădure Înaltă', 'Padure Inalta' ) ) );
ck( 'a find sees through a doubled space and a non-breaking space in a stored name', array_column( view_rows( 'current', 'ana maria' ), 'key' ), array( 'enrSITE0000000304', 'enrSITE0000000305', 'enrSITE0000000306' ) );
keep_list( $base_students, $base_mentors );
WPCPM_Students_View::forget();
$GLOBALS['meta_reads'] = array();
$zdzblo                = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'zdzblo' ) );
ck( 'find "zdzblo" finds none: it is an answer\'s word and a mentor\'s name, never a student\'s name, address or username', array( first_words( $zdzblo ), false !== strpos( $zdzblo, $none ), false === strpos( $zdzblo, '<table' ) ), array( array(), true, true ) );
$find_all = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'padure' ) );
ck( 'no post meta is read for a list, a find or a count: no answer is loaded', array( '' !== $zdzblo, $GLOBALS['meta_reads'], array_filter( $GLOBALS['meta_reads'], static function ( $read ) { return '_wpcpm_enr_answers' === $read[1]; } ) ), array( true, array(), array() ) );
$nobody = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'nobody' ) );
ck( 'find "nobody" draws "No student matches." and no table', array( false !== strpos( $nobody, $none ), false === strpos( $nobody, '<table' ) ), array( true, true ) );
$ended = draw( array( 'wpcpm_students_show' => 'current', 'wpcpm_students_find' => 'Student F' ) );
$empty = static function ( array $asked ) { return preg_match( '#<p class="wpcpm-ui-list__empty">(.*?)</p>#s', draw( $asked ), $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
ck( 'a search with no result says where it looked, and links the same search in All; in All there is nothing wider', array(
	preg_replace( '#href="[^"]*#', 'href="', $empty( array( 'wpcpm_students_show' => 'current', 'wpcpm_students_find' => 'Student F' ) ) ),
	false !== strpos( $empty( array( 'wpcpm_students_show' => 'current', 'wpcpm_students_find' => 'Student F' ) ), 'wpcpm_students_show=all&wpcpm_students_find=Student' ),
	$empty( array( 'wpcpm_students_show' => 'current', 'wpcpm_students_find' => 'nobody' ) ),
	$empty( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'nobody' ) ),
), array(
	'No student matches. Searched for "Student F" under Current. <a href="">Show 1 under All</a>',
	true,
	'No student matches. Searched for "nobody" under Current. None under All either.',
	'No student matches. Searched for "nobody" under All.',
) );
ck( 'a find only narrows the filter shown: Student F is graduated, so Current says no student matches', array( false !== strpos( $ended, $none ), first_words( draw( array( 'wpcpm_students_show' => 'graduated', 'wpcpm_students_find' => 'Student F' ) ) ) ), array( true, array( 'Student F' ) ) );
ck( 'a part of a username is not the username, and an account\'s login is nothing', array( first_words( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'padure-exam' ) ) ), '' !== $site ), array( array(), true ) );
// A record's ID, as an answer to an Administrator's question names a student by, is a find too (1.123.140): the wp-admin
// list took one, and no list of names shows it.
$GLOBALS['pmeta'][306] = array( '_wpcpm_enr_key' => array( 'enrSITE0000000306' ), '_wpcpm_enr_airtable' => array( 'students:recEXAMPLE0000006', 'reports:recEXAMPLE0000016' ) );
keep_list( array( student( '304', 'Student Example', 'enrolled' ), student( '306', 'Second Example', 'enrolled' ) ), array() );
ck( 'a find by a student\'s record ID finds that student: by the key the site made, by the ID of either old row, and by no other', array(
	array_column( view_rows( 'all', 'enrSITE0000000306' ), 'key' ),
	array_column( view_rows( 'all', ' recEXAMPLE0000006 ' ), 'key' ),
	array_column( view_rows( 'all', 'recEXAMPLE0000016' ), 'key' ),
	array_column( view_rows( 'all', 'recEXAMPLE0000007' ), 'key' ),
	array_column( view_rows( 'all', strtolower( 'recEXAMPLE0000006' ) ), 'key' ),
), array( array( 'enrSITE0000000306' ), array( 'enrSITE0000000306' ), array( 'enrSITE0000000306' ), array(), array() ) );
unset( $GLOBALS['pmeta'][306] );
keep_list( $base_students, $base_mentors );
WPCPM_Students_View::forget();
ck( 'the counts are the same with a find and without', array( filter_counts( $find_all ), false !== strpos( $find_all, $lede ) ), array( filter_counts( $site ), true ) );
ck( 'the filter\'s links keep the search and say their own show', array(
	1 === preg_match( '#<a class="wpcpm-ui-filter__item" href="' . preg_quote( $base, '#' ) . '&amp;wpcpm_students_show=left&amp;wpcpm_students_find=padure" data-wpcpm-filter="left">#', $find_all ),
	1 === preg_match( '#<a class="wpcpm-ui-filter__item wpcpm-ui-filter__item--current" href="[^"]*wpcpm_students_show=all&amp;wpcpm_students_find=padure" aria-current="page" data-wpcpm-filter="all">#', $find_all ),
), array( true, true ) );
ck( 'with no find, the links carry no find', array( '' !== $site, false === strpos( $site, 'wpcpm_students_find=' ) ), array( true, true ) );

// ------------------------------------------------------------------ Narrow the list
echo "--- narrow the list\n";
ck( 'narrowed to track-a and School A: two rows of Current', array_column( view_rows( 'current', '', array( 'track' => 'track-a', 'institution' => $sa ) ), 'key' ), array( 'enrSITE0000000101', 'enrSITE0000000104' ) );
ck( 'narrowed to a track alone, an institution alone, a mentor alone', array(
	array_column( view_rows( 'all', '', array( 'track' => 'track-b' ) ), 'key' ),
	array_column( view_rows( 'all', '', array( 'institution' => $sb ) ), 'key' ),
	array_column( view_rows( 'all', '', array( 'mentor' => $m1 ) ), 'key' ),
), array(
	array( 'enrSITE0000000103', 'enrSITE0000000105', 'enrSITE0000000107' ),
	array( 'enrSITE0000000103', 'enrSITE0000000105', 'enrSITE0000000107', 'enrSITE0000000109' ),
	array( 'enrSITE0000000101', 'enrSITE0000000105', 'enrSITE0000000106' ),
) );
ck( '"none" narrows to the rows with none: no track, no institution, no mentor', array(
	array_column( view_rows( 'all', '', array( 'track' => 'none' ) ), 'key' ),
	array_column( view_rows( 'all', '', array( 'institution' => 'none' ) ), 'key' ),
	array_column( view_rows( 'all', '', array( 'mentor' => 'none' ) ), 'key' ),
), array(
	array( 'enrSITE0000000108' ),
	array( 'enrSITE0000000108' ),
	array( 'enrSITE0000000102', 'enrSITE0000000103', 'enrSITE0000000107', 'enrSITE0000000108', 'enrSITE0000000109', 'enrSITE0000000111' ),
) );
ck( 'a narrowing is compared trimmed and exactly: a padded key finds, another letter case does not; an empty one narrows nothing', array(
	array_column( view_rows( 'all', '', array( 'mentor' => ' ' . $m1 . ' ' ) ), 'key' ),
	array_column( view_rows( 'all', '', array( 'mentor' => strtoupper( $m1 ) ) ), 'key' ),
	count( view_rows( 'all', '', array( 'mentor' => '', 'track' => '  ', 'institution' => '' ) ) ),
), array( array( 'enrSITE0000000101', 'enrSITE0000000105', 'enrSITE0000000106' ), array(), 10 ) );
ck( 'the narrowing and a find work together, and the counts do not change', array( array_column( view_rows( 'all', 'student', array( 'mentor' => $m1 ) ), 'key' ), class_exists( 'WPCPM_Students_View' ) ? WPCPM_Students_View::counts()['all'] : 0 ), array( array( 'enrSITE0000000105', 'enrSITE0000000106' ), 10 ) );
$narrow = draw( array( 'wpcpm_students_track' => 'track-a', 'wpcpm_students_institution' => $sa, 'wpcpm_students_find' => 'student' ) );
ck( 'the view narrows by the arguments of its own, and the fields stay in view', array( first_words( $narrow ), false !== strpos( $narrow, '<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">' ) ), array( array( 'Student D' ), true ) );
ck( 'the filter\'s links keep the narrowing and the search', 1 === preg_match( '#href="' . preg_quote( $base, '#' ) . '&amp;wpcpm_students_show=left&amp;wpcpm_students_find=student&amp;wpcpm_students_track=track-a&amp;wpcpm_students_institution=' . $sa . '" data-wpcpm-filter="left">#', $narrow ), true );
ck( 'the counts do not change with the narrowing', array( filter_counts( $narrow ), false !== strpos( $narrow, $lede ) ), array( filter_counts( $site ), true ) );
$closed = $site;
ck( 'with no narrowing asked, the fields are in view, in no fold, a group named Narrow the list, with one secondary Show', array(
	false === strpos( $closed, 'wpcpm-ui-fold--inner' ),
	false !== strpos( $closed, '<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">' ),
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-students-track">Track</label><select class="[^"]*" id="wpcpm-students-track" name="wpcpm_students_track">#', $closed ),
	substr_count( $closed, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button>' ),
), array( true, true, true, 1 ) );
ck( 'its fields, the search first and Sort by last, stand in the one grid the lists share, and one Show ends it', 1 === preg_match( '~aria-label="Narrow the list"><div class="wpcpm-ui-field(?:(?!wpcpm-btn).)*id="wpcpm-students-find"(?:(?!wpcpm-btn).)*id="wpcpm-students-track"(?:(?!wpcpm-btn).)*id="wpcpm-students-to"(?:(?!wpcpm-btn).)*<div class="wpcpm-ui-sort-by">(?:(?!wpcpm-btn).)*</div></div><div class="wpcpm-ui-narrow__send"><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></div></div></form>~s', $closed ), true );
ck(
	'the Track select: All, the live tracks by key, and Not recorded for none',
	1 === preg_match( '#<select class="[^"]*" id="wpcpm-students-track" name="wpcpm_students_track"><option value="" selected>All</option><option value="track-a">Track A</option><option value="track-b">Track B</option><option value="none">Not recorded</option></select>#', $closed ),
	true
);
$GLOBALS['combos'] = array();
draw();
$fields = array();
foreach ( $GLOBALS['combos'] as $combo ) {
	$fields[ $combo['id'] ] = array( $combo['name'], $combo['label'], $combo['options'], $combo['current'] );
}
ck(
	'Institution and Mentor are the one combobox: the schools the list holds by record ID (named, sorted), and "No mentor" first, then the mentors the list holds',
	array_slice( $fields, 0, 2 ),
	array(
		'wpcpm-students-institution' => array( 'wpcpm_students_institution', 'Institution', array( '' => 'All', 'none' => 'No institution', $sa => 'School A', $sb => 'School B' ), '' ),
		'wpcpm-students-mentor'      => array( 'wpcpm_students_mentor', 'Mentor', array( '' => 'All', 'none' => 'No mentor', $m2 => 'Mentor B', $m1 => 'Źdźbło Łąkowe' ), '' ),
	)
);
draw( array( 'wpcpm_students_mentor' => 'none', 'wpcpm_students_institution' => $sb ) );
$chosen = array();
foreach ( $GLOBALS['combos'] as $combo ) {
	$chosen[ $combo['id'] ] = $combo['current'];
}
ck( 'the fields hold what was asked', array( $chosen['wpcpm_students_mentor'] ?? null, $chosen['wpcpm-students-institution'] ?? null, $chosen['wpcpm-students-mentor'] ?? null ), array( null, $sb, 'none' ) );

// ------------------------------------------------------------------ the track of one who waits
echo "--- the track of a student who waits\n";
$planted = $GLOBALS['audit'];
$row_of  = static function ( $n, $html ) { foreach ( table_rows( $html ) as $row ) { if ( 0 === strpos( $row[0], $n ) ) { return $row[1]; } } return 'no row'; };
whole( $base_students[1], array( 'Requested track' => 'Track A' ) );
whole( $base_students[2] );
$GLOBALS['audit']['enrSITE0000000102'] = array( array( 'kind' => 'enrollment_changed', 'ground' => 'system', 'data' => array( 'made' => 'registration', 'confirmed' => true ) ) );
$GLOBALS['audit']['enrSITE0000000103'] = array( array( 'kind' => 'enrollment_changed', 'ground' => 'member', 'data' => array( 'track' => array( 'from' => '', 'to' => 'track-b' ) ) ) );
$waiting = draw( array( 'wpcpm_students_show' => 'registered' ) );
ck( 'what the student only asked for says so; a track the school chose is its name, as the column is headed Track', array( $row_of( 'Student B', $waiting ), $row_of( 'Student C', $waiting ) ), array( 'Asked for: Track A', 'Track B' ) );
$GLOBALS['audit']['enrSITE0000000103'] = array();
ck( 'a track nobody is on record for is not said to be chosen', $row_of( 'Student C', draw( array( 'wpcpm_students_show' => 'registered' ) ) ), 'No track yet' );
ck( 'and the students past waiting read as before', array( $row_of( 'Student D', draw( array( 'wpcpm_students_show' => 'all' ) ) ), $row_of( 'Student E', draw( array( 'wpcpm_students_show' => 'all' ) ) ) ), array( 'Track A', 'Track B' ) );
$GLOBALS['audit'] = $planted;

// ------------------------------------------------------------------ the waiting row the switch made
echo "--- address not confirmed\n";
$GLOBALS['audit_reads'] = array();
$GLOBALS['primed']      = array();
$waiting                = draw( array( 'wpcpm_students_show' => 'registered' ) );
$cells                  = table_rows( $waiting );
ck( 'a waiting enrollment the switch made says "Address not confirmed", on a line of its own under the name; one made by an Administrator does not', array( $cells[0][0] ?? null, $cells[1][0] ?? null, false !== strpos( without_several( $waiting ), '</a> <span class="wpcpm-ui-cell__sub">School A</span> <span class="wpcpm-ui-cell__sub">Address not confirmed</span></th>' ) ), array( 'Student B School A Address not confirmed', 'Student C School B', true ) );
ck( 'the history is read for the waiting rows alone, every entry of each, and once for them all, as the records are', array( $GLOBALS['audit_reads'], $GLOBALS['primed'] ), array( array( array( 'enrSITE0000000102', 'enrSITE0000000103' ) ), array( array( array( 102, 103 ), true ) ) ) );
$GLOBALS['audit_reads'] = array();
draw( array( 'wpcpm_students_show' => 'all' ) );
view_rows( 'current' );
ck( 'a drawing of All reads it for the same two, and Current reads none', $GLOBALS['audit_reads'], array( array( 'enrSITE0000000102', 'enrSITE0000000103' ) ) );
ck( 'the rows say which waiting row the switch made', array_column( view_rows( 'registered' ), 'unconfirmed', 'key' ), array( 'enrSITE0000000102' => true, 'enrSITE0000000103' => false ) );
// An address the person confirmed is said by the history, whoever made the enrollment, and the row and the page say nothing.
$GLOBALS['audit']['enrSITE0000000103'] = array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'registration', 'confirmed' => true ) ) );
ck( 'one made from a registration, whose address was confirmed first, does not say it', array( array_column( view_rows( 'registered' ), 'unconfirmed', 'key' ), substr_count( draw( array( 'wpcpm_students_show' => 'registered' ) ), 'Address not confirmed' ) ), array( array( 'enrSITE0000000102' => true, 'enrSITE0000000103' => false ), 1 ) );
foreach ( array( 'registration', 'switch' ) as $made ) {
	foreach ( array( false, true ) as $confirmed ) {
		$GLOBALS['audit']['enrSITE0000000103'] = array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => $made ) + ( $confirmed ? array( 'confirmed' => true ) : array() ) ) );
		ck( "a waiting enrollment made from a registration ({$made}), its address " . ( $confirmed ? '' : 'never ' ) . 'confirmed: said only while nobody confirmed it', array_column( view_rows( 'registered' ), 'unconfirmed', 'key' )['enrSITE0000000103'], ! $confirmed );
	}
}
$GLOBALS['audit']['enrSITE0000000103'] = array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'administrator' ) ) );
$GLOBALS['audit']['enrSITE0000000102'] = array_merge(
	array_fill( 0, 6, array( 'kind' => 'enrollment_changed', 'data' => array( 'field' => 'hours' ) ) ),
	array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'switch' ) ) )
);
ck( 'a waiting enrollment the switch made still says so after six later history rows', array( array_column( view_rows( 'registered' ), 'unconfirmed', 'key' ), false !== strpos( draw( array( 'wpcpm_students_show' => 'registered' ) ), 'Address not confirmed' ) ), array( array( 'enrSITE0000000102' => true, 'enrSITE0000000103' => false ), true ) );
$GLOBALS['audit']['enrSITE0000000102'] = array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'switch' ) ) );
$moved = student( '110', 'Student J', 'enrolled' );
keep_list( array_merge( $base_students, array( $moved ) ), $base_mentors );
$GLOBALS['audit']['enrSITE0000000110'] = array( array( 'kind' => 'enrollment_changed', 'data' => array( 'made' => 'switch' ) ) );
ck( 'an enrollment past waiting never says it, whatever its history holds', array_column( view_rows( 'all' ), 'unconfirmed', 'key' )['enrSITE0000000110'] ?? null, false );
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ the search
echo "--- the search\n";
ck( 'on a site with plain addresses the search brings the dashboard\'s page, or it would open the site\'s home page', wpcpm_test_search_fields( wpcpm_test_on_plain_addresses( static function () { return draw( array( 'wpcpm_students_show' => 'all' ) ); } ) ), array( 'page_id' => '42', 'wpcpm_view' => 'students', 'wpcpm_students_show' => 'all' ) );
ck( 'one form: a GET form, the search landmark, holding the hidden view and show, the bar with the filter, then the fields that narrow', 1 === preg_match( '#<form method="get" role="search"><input type="hidden" name="wpcpm_view" value="students" /><input type="hidden" name="wpcpm_students_show" value="current" /><div class="wpcpm-ui-bar"><div class="wpcpm-ui-filter" role="group" aria-label="Show">(?:(?!wpcpm-ui-narrow).)*</div></div><div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">.*</button></div></div></form>#s', $site ), true );
// What can be done with a student, while the site keeps the record.
$can = '<p class="wpcpm-ui-list-head__note">Current includes Paused and Pending graduation. Press a name to open one student and change their track, mentor or dates.</p>';
ck( 'it is the only form but the file\'s and the bar for several; under it the count and what can be done, then the table', array( substr_count( without_several( without_foot( $site ) ), '<form' ), 1 === preg_match( '#</form><div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">3 enrollments</p>' . $can . '</div><table class="wpcpm-ui-table#', without_several( without_foot( $site ) ) ) ), array( 1, true ) );
// The tabs add up to more than All, since Current holds two of the others: the two lists the sum is read from say so.
$note = static function ( $html ) { return 1 === preg_match( '#<p class="wpcpm-ui-list-head__note">(.*?)</p>#s', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : ''; };
$sum  = 'Current includes Paused and Pending graduation.';
ck( 'why the tabs add up to more than All: said under Current and under All, and under no other', array_map( static function ( $show ) use ( $note, $sum ) { return 0 === strpos( $note( draw( array( 'wpcpm_students_show' => $show ) ) ), $sum ); }, array( 'current', 'all', 'paused', 'pending', 'graduated' ) ), array( true, true, false, false, false ) );
keep_list( array_values( array_filter( $base_students, static function ( $row ) { return ! in_array( $row['state'] ?? '', array( 'paused', 'pending' ), true ); } ) ), $base_mentors );
ck( 'with nobody paused and nobody pending the tabs add up, and nothing is said', array( $note( draw( array( 'wpcpm_students_show' => 'all' ) ) ), array_intersect_key( WPCPM_Students_View::counts(), array( 'paused' => 1, 'pending' => 1 ) ) ), array( 'Press a name to open one student and change their track, mentor or dates.', array( 'paused' => 0, 'pending' => 0 ) ) );
keep_list( $base_students, $base_mentors );
ck( 'the box is labelled "Find a student" and is a search box named wpcpm_students_find', array(
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-students-find">Find a student</label>#', $site ),
	1 === preg_match( '#<input type="search" class="wpcpm-ui-field__control" id="wpcpm-students-find" name="wpcpm_students_find"#', $site ),
), array( true, true ) );
ck( 'the box holds what was typed, and the form keeps the state shown', array( 1 === preg_match( '# value="padure">#', $find_all ), 1 === preg_match( '#name="wpcpm_students_show" value="all"#', $find_all ) ), array( true, true ) );
ck( 'the one button is Show, a submit, for the search and the fields alike', array( substr_count( without_several( without_foot( $site ) ), '<button' ), substr_count( $site, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button>' ) ), array( 1, 1 ) );
ck( 'the bar is the parts\' markup and no class of the view\'s own', array( preg_match_all( '/class="([^"]*)"/', $site, $classes ) ? array_values( array_filter( array_unique( explode( ' ', implode( ' ', $classes[1] ) ) ), static function ( $c ) { return 0 === strpos( $c, 'wpcpm-students' ) || 0 === strpos( $c, 'wpcpm-enrollment' ); } ) ) : array( 'none read' ), 1 === preg_match( '#<div class="wpcpm-ui-bar"><div class="wpcpm-ui-filter"#', $site ) ), array( array(), true ) );

ck( 'the box says what it takes while it is empty, and carries no hint under it, so it stands level with the fields beside it', array( 1 === preg_match( '#id="wpcpm-students-find" name="wpcpm_students_find" placeholder="Name, email or username"#', $site ), false === strpos( $site, 'wpcpm-ui-field__hint' ) ), array( true, true ) );

// ------------------------------------------------------------------ the twin
echo "--- the twin of the Mentors view\n";
if ( class_exists( 'WPCPM_Mentors_View' ) ) {
	echo "     (the Mentors view is loaded: the two drawings are compared)\n";
	$GLOBALS['uid']            = 7;
	$GLOBALS['people_on_site'] = true;
	$_GET                      = array();
	WPCPM_Mentors_View::forget();
	ob_start();
	WPCPM_Mentors_View::render(
		array(
			'page_name' => 'Administrator Dashboard',
			'messages'  => static function () {
				echo '<div class="frame-messages">MESSAGES</div>';
			},
		)
	);
	$mentors_html = (string) ob_get_clean();
	$skeleton     = static function ( $html ) {
		$html = (string) preg_replace( '#<p class="wpcpm-head__title">[^<]*</p><p class="wpcpm-head__lede">[^<]*</p>#', '<p class="wpcpm-head__title">T</p><p class="wpcpm-head__lede">L</p>', $html );
		$html = (string) preg_replace( '#<input type="hidden" name="wpcpm_(students|mentors)_show" value="[a-z]+" />#', '<input type="hidden" name="SHOW" />', $html );
		$html = (string) preg_replace( '#wpcpm-ui-table--pairs-\d#', 'wpcpm-ui-table--pairs-N', $html );

		return array(
			substr( $html, 0, (int) strpos( $html, '<div class="wpcpm-ui-filter"' ) ),
			1 === preg_match( '#<div class="wpcpm-ui-bar">#', $html ),
			(string) ( preg_match( '#<table class="[^"]*" role="table">#', $html, $table ) ? $table[0] : '' ),
		);
	};
	ck( 'the head, the messages, the form\'s opening and the table\'s classes are the Mentors view\'s', $skeleton( $site ), $skeleton( $mentors_html ) );
} else {
	echo "     (the Mentors view is not loaded here: its markup is pinned from its entry)\n";
	ck(
		'the head, the line\'s place, the form\'s attributes and the table\'s classes are the Mentors view\'s, as its entry writes them',
		array(
			1 === preg_match( '#^<header class="wpcpm-head"><div class="wpcpm-head__copy"><div class="wpcpm-ui-head-row">Administrator Dashboard<div class="wpcpm-ui-viewing">(?:(?!</div>).)*</div></div><p class="wpcpm-head__title">Students</p><p class="wpcpm-head__lede">[^<]*</p></div></header><div class="frame-messages">MESSAGES</div><form method="get" role="search"><input type="hidden" name="wpcpm_view" value="students" />#', $site ),
			1 === preg_match( '#</div></div><div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">#', $site ),
			1 === preg_match( '#<table class="wpcpm-ui-table wpcpm-ui-table--pairs-4 wpcpm-ui-table--joins" role="table"><caption class="screen-reader-text">Students</caption><thead role="rowgroup"><tr role="row">#', $site ),
			1 === preg_match( '#<p class="wpcpm-ui-list__empty">No student matches\. Searched for &quot;nobody&quot; under All\.</p>$#', without_foot( $nobody ) ),
		),
		array( true, true, true, true )
	);
}

// ------------------------------------------------------------------ the setting off
echo "--- the setting off\n";
$off    = draw( array(), 7, false );
$line_p = '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">' . $line . '</p>';
ck( 'the muted line is drawn once, right after the head and the messages, before the bar', array( substr_count( $off, $line ), 1 === preg_match( '#</header><div class="frame-messages">MESSAGES</div>' . preg_quote( $line_p, '#' ) . '<form #', $off ) ), array( 1, true ) );
ck( 'with the setting on, no such line and no word of Airtable', array( '' !== $site, false === strpos( $site, 'Read only until' ), false === strpos( $site, 'Airtable' ) ), array( true, true, true ) );
// The field Invitation is there only while the site keeps the record, since what it narrows for is a press.
$invite_field = 1 === preg_match( '#<div class="wpcpm-ui-field[^>]*>(?:(?!<div class="wpcpm-ui-field).)*name="wpcpm_students_invite".*?</select></div>#s', $site, $m ) ? $m[0] : '';
ck( 'with the setting off, the same drawing otherwise, but for the field Invitation and what can be done with a student', array( '' !== $off, '' !== $invite_field, str_replace( $line_p, '', $off ) ), array( true, true, str_replace( array( $invite_field, ' Press a name to open one student and change their track, mentor or dates.' ), '', without_several( without_foot( $site ) ) ) ) );
ck( 'off, the order is the head, the messages, the line, the form with its bar and its fields, the count, the table', 1 === preg_match( '#^<header.*</header><div class="frame-messages">MESSAGES</div><p class="wpcpm-ui-intro wpcpm-ui-intro--muted">.*</p><form method="get" role="search">.*<div class="wpcpm-ui-bar">.*</div><div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">.*</div></form><div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">3 enrollments</p><p class="wpcpm-ui-list-head__note">Current includes Paused and Pending graduation\.</p></div><table #s', $off ), true );
ck( 'off, no form but the one that gets, no export, no button but Show', array( false === strpos( $off, 'method="post"' ), substr_count( $off, '<form' ), substr_count( $off, '<button' ), false === strpos( $off, 'admin-post' ), false === stripos( $off, 'export' ), false === stripos( $off, 'csv' ) ), array( true, 1, 1, true, true, true ) );
ck( 'on, the bar for several is the one post form; beside its buttons no button but Show, and the file\'s form holds the download', array( substr_count( $site, 'method="post"' ), substr_count( without_several( without_foot( $site ) ), '<button' ), substr_count( without_several( $site ), '<button' ) ), array( 1, 1, 2 ) );
$off_find = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'nobody' ), 7, false );
ck( 'off, with no match: the line and "No student matches."', array( substr_count( $off_find, $line ), false !== strpos( $off_find, $none ) ), array( 1, true ) );
ck( 'the view reads from the record in both modes: the same rows off and on', array( count( table_rows( $off ) ), table_rows( $off ), filter_counts( $off ) ), array( 3, table_rows( $site ), filter_counts( $site ) ) );
$GLOBALS['frozen'] = true;
$frozen_off        = draw( array(), 7, false );
$frozen_on         = draw();
unset( $GLOBALS['frozen'] );
ck( 'frozen, the drawing is byte for byte the unfrozen one, off and on', array( '' !== $off, $frozen_off, $frozen_on ), array( true, $off, $site ) );
ck( 'nothing was written by any drawing: no post, no option, no request, no mail', array( '' !== $site, recorded() ), array( true, $quiet ) );
ck( 'account 31 gets \'\' in both modes, and with a find, a narrowing and a card asked', array( draw( array(), 31 ), draw( array(), 31, false ), draw( array( 'wpcpm_students_find' => 'a', 'wpcpm_enrollment' => 'enrSITE0000000101', 'wpcpm_students_track' => 'track-a' ), 31 ), '' !== $site ), array( '', '', '', true ) );
ck( 'a viewer with no id at all gets nothing', array( draw( array(), 0 ), '' !== $site ), array( '', true ) );
$GLOBALS['uid'] = 7;

// ------------------------------------------------------------------ one read a request
echo "--- one read\n";
$GLOBALS['opt_reads']     = array();
$GLOBALS['meta_reads']    = array();
$GLOBALS['index_reads']   = 0;
$GLOBALS['audit_reads']   = array();
if ( class_exists( 'WPCPM_Students_View' ) ) {
	WPCPM_Students_View::forget();
	$_GET           = array();
	$GLOBALS['uid'] = 7;
	ob_start();
	WPCPM_Students_View::render( array() );
	held_rows( 'all' );
	WPCPM_Students_View::counts();
	held_rows( 'left', 'student' );
	ob_end_clean();
}
ck( 'a drawing, two row reads and the counts read the list view once, the institutions\' index once, and no record at a time', array( $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, $GLOBALS['index_reads'], $GLOBALS['meta_reads'] ), array( 1, 1, array() ) );
if ( class_exists( 'WPCPM_Students_View' ) ) {
	WPCPM_Students_View::forget();
	WPCPM_Students_View::counts();
}
ck( 'forget() makes the next read go to the list view again', $GLOBALS['opt_reads'][ WPCPM_People_Views::OPT_LIST ] ?? 0, 2 );

// ------------------------------------------------------------------ singular lede
echo "--- the lede in the singular\n";
keep_list(
	array(
		student( '101', 'Pădure Înaltă', 'enrolled' ),
		student( '102', 'Student B', 'registered' ),
	),
	array()
);
ck( 'one current enrollment and one waiting: "1 current enrollment; 1 waiting for a decision."', false !== strpos( draw(), '<p class="wpcpm-head__lede">1 current enrollment; 1 waiting for a decision.</p>' ), true );
keep_list( array(), array() );
$empty_list = draw();
ck( 'with no enrollment at all: "0 current enrollments; 0 waiting for a decision.", and the one line in place of the table', array( false !== strpos( $empty_list, '<p class="wpcpm-head__lede">0 current enrollments; 0 waiting for a decision.</p>' ), false !== strpos( $empty_list, $none ), false === strpos( $empty_list, '<table' ) ), array( true, true, true ) );
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ a stored list with odd rows
echo "--- a stored list with odd rows\n";
$odd           = $GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ];
$odd['enrollments'][]  = array( 'key' => 'enrODD000000001', 'name' => '<b>Bold</b> Name', 'email' => 'Mixed.Case@Example.ORG', 'username' => ' Mixed-User ', 'state' => 'enrolled', 'track' => ' track-a ', 'institution' => ' ' . $sa . ' ', 'mentor' => ' ' . $m1 . ' ', 'start' => ' 2026-10-02 ', 'hours' => ' 3 ' );
// A row that holds only its key and a state, as a hand-edited option can.
$odd['enrollments'][]  = array( 'key' => 'enrODD000000002', 'state' => 'enrolled' );
$odd['enrollments'][]  = array( 'key' => 'enrODD000000003', 'state' => 'unheard_of' );
$GLOBALS['opts'][ WPCPM_People_Views::OPT_LIST ] = $odd;
$warned = array();
set_error_handler(
	static function ( $no, $text, $file, $line ) use ( &$warned ) {
		$warned[] = $text . ' at ' . basename( $file ) . ':' . $line;

		return true;
	}
);
$odd_current = draw();
$odd_all     = draw( array( 'wpcpm_students_show' => 'all' ) );
$odd_find    = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'mixed-user' ) );
$odd_counts  = array();
if ( class_exists( 'WPCPM_Students_View' ) ) {
	WPCPM_Students_View::forget();
	$odd_counts = WPCPM_Students_View::counts();
}
restore_error_handler();
$odd_rows = array();
foreach ( table_rows( $odd_all ) as $cells ) {
	$odd_rows[ $cells[0] ] = $cells;
}
ck( 'a stored row with only its key and a state raises no warning in a drawing, a find or the counts', array( '' !== $odd_all, $warned ), array( true, array() ) );
ck( 'such a row is drawn by its key, with "Not recorded" and "No mentor", and a state no filter knows is in All alone', array( $odd_rows['enrODD000000002'] ?? null, $odd_counts['all'] ?? null, $odd_counts['current'] ?? null, isset( $odd_rows['enrODD000000003'] ) ), array( array( 'enrODD000000002', 'Not recorded', 'Enrolled', 'No mentor', 'Not recorded', 'Not recorded' ), 13, 5, true ) );
ck( 'markup in a name prints escaped, never as markup', array( false !== strpos( $odd_all, '&lt;b&gt;Bold&lt;/b&gt; Name' ), false === strpos( $odd_all, '<b>Bold' ) ), array( true, true ) );
ck( 'padded values are read trimmed: the track, the institution, the mentor, the start, the hours and the username', array( $odd_rows['<b>Bold</b> Name School A'] ?? null, first_words( $odd_find ) ), array( array( '<b>Bold</b> Name School A', 'Track A', 'Enrolled', 'Źdźbło Łąkowe', 'October 2, 2026', '3 of 150' ), array( '<b>Bold</b> Name' ) ) );
ck( 'a name opens the student\'s page with what is chosen in the list beside the key, for the way back; the link prints through esc_url(): its ampersand is &amp;', array( false !== strpos( $odd_all, '<a href="' . $base . '&amp;wpcpm_students_show=all&amp;wpcpm_enrollment=enrODD000000002">' ), false === strpos( $odd_all, '&wpcpm_enrollment=' ) ), array( true, true ) );
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ the CSV
echo "--- the CSV\n";

/** Run the handler in a run of its own and say what it did. */
function csv_run( array $spec = array() ) {
	global $csv_printed;

	// The request carries what the foot prints, unless the case says otherwise.
	if ( ! array_key_exists( 'request', $spec ) ) {
		$spec['request'] = array( '_wpnonce' => $csv_printed );
	}

	$line = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' csv-child ' . escapeshellarg( (string) json_encode( $spec ) ) . ' 2>/dev/null' );
	$out  = json_decode( (string) $line, true );

	if ( ! is_array( $out ) ) {
		return array(
			'body' => '', 'sent' => array(), 'died' => 'no answer', 'referer' => array(), 'list_reads' => -1,
			'history' => array(), 'meta_reads' => array(), 'meta_cache' => array(), 'queries' => array(), 'writes' => array(),
		);
	}

	$out['body'] = (string) base64_decode( (string) $out['body'] );

	return $out;
}

/** A file's lines, each as the cells a spreadsheet reads. */
function csv_cells( $body ) {
	$text  = 0 === strpos( $body, "\xEF\xBB\xBF" ) ? substr( $body, 3 ) : $body;
	$lines = '' === $text ? array() : explode( "\r\n", rtrim( $text, "\r\n" ) );

	return array_map(
		static function ( $one ) {
			return str_getcsv( $one, ',', '"', '' );
		},
		$lines
	);
}

$csv_class = class_exists( 'WPCPM_Students_View' ) ? new ReflectionClass( 'WPCPM_Students_View' ) : null;
$csv_refuse = 'wp_die:403:Read only: the site does not keep the record now. Change students and mentors in Airtable.';
$csv_heads  = array( 'Reference', 'Student', 'Track', 'State', 'Institution', 'Mentor', 'Start date', 'End date' );
$csv_current = array(
	array( 'enrSITE0000000101', 'Pădure Înaltă', 'Track A', WPCPM_Enrollment_States::words( 'enrolled' ), 'School A', 'Źdźbło Łąkowe', '2026-09-01', '2027-01-31' ),
	array( 'enrSITE0000000104', 'Student D', 'Track A', WPCPM_Enrollment_States::words( 'paused' ), 'School A', 'Mentor B', '2026-09-01', '2027-03-15' ),
	array( 'enrSITE0000000105', 'Student E', 'Track B', WPCPM_Enrollment_States::words( 'pending' ), 'School B', 'Źdźbło Łąkowe', '2026-09-01', '' ),
);

// The hooks: one, on the admin-post action, and nothing else.
ck(
	'init() hooks admin_post_wpcpm_students_csv to handle_csv() and nothing else',
	class_exists( 'WPCPM_Students_View' ) && is_callable( array( 'WPCPM_Students_View', 'init' ) ) ? ( function () {
		$GLOBALS['hooks'] = array();
		WPCPM_Students_View::init();

		return $GLOBALS['hooks'];
	} )() : 'no init',
	array( array( 'admin_post_wpcpm_students_csv', array( 'WPCPM_Students_View', 'handle_csv' ) ) )
);

// The foot, in site mode only.
$foot_site = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'padure', 'wpcpm_students_track' => 'track-a', 'wpcpm_students_institution' => $sa, 'wpcpm_students_mentor' => $m1 ) );
$foot_off  = draw( array(), 7, false );
$foot_pat  = '#<form method="get" action="https://example\.test/wp-admin/admin-post\.php">(.*?)</form>#s';
ck( 'with the setting off there is no file: no admin-post form, no button of its own, no word of CSV or download', array( 0, false === stripos( $foot_off, 'csv' ), false === stripos( $foot_off, 'download' ), 1 ), array( preg_match( $foot_pat, $foot_off ), true, true, substr_count( $foot_off, '<button' ) ) );
$foot = preg_match( $foot_pat, $foot_site, $foot_parts ) ? $foot_parts[1] : '';
$csv_printed = preg_match( '#<input[^>]* name="_wpnonce" value="([^"]*)"#', $foot, $foot_nonce ) ? $foot_nonce[1] : '';
ck( 'in site mode the file is one GET form to admin-post.php, at the end of the line over the list, outside the list\'s own form', array( 1 === preg_match( $foot_pat, $foot_site ), 1 === preg_match( '#</form>(?:(?!<form).)*<div class="wpcpm-ui-list-head"><p class="wpcpm-ui-list-head__count">[^<]*</p>' . $can . '<form method="get" action="https://example\.test/wp-admin/admin-post\.php">.*?</form></div><table #s', without_several( $foot_site ) ), 2 === substr_count( without_several( $foot_site ), '<form' ) ), array( true, true, true ) );
ck(
	'the foot carries the action, the view\'s current arguments as hidden fields and the nonce of the action',
	array(
		1 === preg_match( '#name="action" value="wpcpm_students_csv"#', $foot ),
		1 === preg_match( '#name="wpcpm_students_show" value="all"#', $foot ),
		1 === preg_match( '#name="wpcpm_students_find" value="padure"#', $foot ),
		1 === preg_match( '#name="wpcpm_students_track" value="track-a"#', $foot ),
		1 === preg_match( '#name="wpcpm_students_institution" value="' . $sa . '"#', $foot ),
		1 === preg_match( '#name="wpcpm_students_mentor" value="' . $m1 . '"#', $foot ),
		1 === preg_match( '#<input type="hidden" name="_wpnonce" value="nonce-wpcpm_students_csv">#', $foot ),
		false === strpos( $foot, 'id="_wpnonce"' ),
	),
	array( true, true, true, true, true, true, true, true )
);
ck(
	'one quiet submit button "Download as CSV" ends it',
	array( substr_count( $foot, '<button' ), 1 === preg_match( '#<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Download as CSV</button>$#', $foot ) ),
	array( 1, true )
);

// A hand-made request with the setting off.
$csv_off = csv_run( array( 'on_site' => false ) );
ck( 'with the setting off a hand-made request with a good nonce is answered with the read-only line, nothing sent, no list read', array( $csv_off['died'], $csv_off['body'], $csv_off['list_reads'], $csv_off['queries'], $csv_off['meta_reads'] ), array( $csv_refuse, '', 0, array(), array() ) );

// The file: Current, nine of ten rows narrowed to three.
$csv_ok = csv_run( array() );
$cells  = csv_cells( $csv_ok['body'] );
ck( 'the file is the head and the three current students, four lines, the mark first and CRLF between the lines', array( 0 === strpos( $csv_ok['body'], "\xEF\xBB\xBF" ), count( $cells ), substr_count( $csv_ok['body'], "\r\n" ), substr_count( $csv_ok['body'], "\n" ), '' === $csv_ok['died'] ), array( true, 4, 4, 4, true ) );
ck( 'the eight headings, in order', $cells[0] ?? array(), $csv_heads );
ck( 'the rows: reference, name, track\'s name, state\'s words, institution\'s name, mentor\'s name, start and end as stored', array_slice( $cells, 1 ), $csv_current );
ck( 'no address, username, answer, hours or note anywhere in the file', array( false === stripos( $csv_ok['body'], '@example.org' ), false === stripos( $csv_ok['body'], 'padure-example' ), false === stripos( $csv_ok['body'], 'student-10' ), false === stripos( $csv_ok['body'], 'zdzblo' ), false === stripos( $csv_ok['body'], 'quiet room' ), false === stripos( $csv_ok['body'], 'hours' ), false === stripos( $csv_ok['body'], 'email' ), false === stripos( $csv_ok['body'], 'username' ), false === stripos( $csv_ok['body'], 'address' ) ), array( true, true, true, true, true, true, true, true, true ) );
ck( 'the order the handler keeps: the nonce first, with the action\'s name and the field the foot prints', $csv_ok['referer'], array( array( 'wpcpm_students_csv', '_wpnonce' ) ) );
ck( 'nothing was written by the request', $csv_ok['writes'], array() );

// The filter, the find and the narrowing travel: the file holds what the list shows.
$csv_left = csv_cells( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'left' ) ) )['body'] );
ck( 'the filter Left: the four students who left, by name', array_column( array_slice( $csv_left, 1 ), 1 ), array( 'Student G', 'Student H', 'Student I', 'Student K' ) );
$csv_find = csv_cells( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'PADURE@example.org' ) ) )['body'] );
ck( 'a find by address: the one student, and still no address in the file', array( array_column( array_slice( $csv_find, 1 ), 0 ), false === stripos( implode( '', array_map( 'implode', $csv_find ) ), '@' ) ), array( array( 'enrSITE0000000101' ), true ) );
$csv_narrow = csv_cells( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_track' => 'track-b', 'wpcpm_students_mentor' => $m1 ) ) )['body'] );
ck( 'a narrowing by track and mentor: Student E alone', array_column( array_slice( $csv_narrow, 1 ), 0 ), array( 'enrSITE0000000105' ) );
$csv_none = csv_cells( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'nobody' ) ) )['body'] );
ck( 'a list with nobody in it: the head alone', $csv_none, array( $csv_heads ) );
$csv_same = array_map( static function ( $row ) { return $row['key']; }, view_rows( 'all', '', array( 'institution' => $sb ) ) );
$csv_inst = csv_cells( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_institution' => $sb ) ) )['body'] );
ck( 'the file and the list agree: the same references, in the same order', array_column( array_slice( $csv_inst, 1 ), 0 ), $csv_same );

// A name that starts a formula (the at sign is built, so no file of the suite reads as a WordPress.org handle).
$at = chr( 64 );
$csv_formula = csv_cells(
	csv_run(
		array(
			'students' => array_merge(
				$base_students,
				array(
					student( '112', '=SUM(A1)', 'enrolled' ),
					student( '113', ' ' . $at . 'cmd', 'enrolled' ),
					student( '114', '+1+1', 'paused', array( 'mentor' => $m1 ) ),
				)
			),
		)
	)['body']
);
$formula_names = array_column( array_slice( $csv_formula, 1 ), 1 );
ck( 'a name that starts with an equals sign and one that starts, after a space, with an at sign are written with the leading apostrophe, the rest as they are', array( in_array( "'=SUM(A1)", $formula_names, true ), in_array( "'" . $at . 'cmd', $formula_names, true ), in_array( "'+1+1", $formula_names, true ), in_array( '=SUM(A1)', $formula_names, true ), in_array( $at . 'cmd', $formula_names, true ) ), array( true, true, true, false, false ) );

// What the request reads: one query of the end date, and no meta of any post.
ck( 'the request reads the list view once, no post meta at all and primes none', array( $csv_ok['list_reads'], $csv_ok['meta_reads'], $csv_ok['meta_cache'] ), array( 1, array(), array() ) );
ck( 'the end dates come from one prepared query of the end date alone, for the three posts', array( count( $csv_ok['queries'] ), 1 === preg_match( "/meta_key = '_wpcpm_enr_end'/", (string) ( $csv_ok['queries'][0] ?? '' ) ), 1 === preg_match( '/post_id IN \( ?101, 104, 105 ?\)/', (string) ( $csv_ok['queries'][0] ?? '' ) ), 1 === preg_match( '/_wpcpm_enr_(answers|access|note|feedback)/', implode( ' ', $csv_ok['queries'] ) ) ), array( 1, true, true, false ) );

// A long list: the end dates are asked for in lots of 500, and a date held by a post of the last lot is written.
$csv_long = csv_run( array( 'many' => 1251, 'ends' => array( 20001 => '2027-01-01', 20600 => '2027-02-02', 21251 => '2027-03-03' ) ) );
$csv_long_cells = csv_cells( $csv_long['body'] );
$csv_long_lots  = array_map(
	static function ( $query ) {
		return preg_match( '/post_id IN \( ?([0-9, ]*) ?\)/', (string) $query, $in ) ? count( explode( ',', $in[1] ) ) : -1;
	},
	$csv_long['queries']
);
ck( 'a list of 1,251 rows: all written, the end dates of the first, second and third lot where they belong, none elsewhere', array( count( $csv_long_cells ), $csv_long_cells[1][7] ?? null, $csv_long_cells[600][7] ?? null, $csv_long_cells[1251][7] ?? null, $csv_long_cells[2][7] ?? null, $csv_long_cells[1250][7] ?? null ), array( 1252, '2027-01-01', '2027-02-02', '2027-03-03', '', '' ) );
ck( 'and read in three queries, of 500, 500 and 251 posts', array( count( $csv_long['queries'] ), $csv_long_lots ), array( 3, array( 500, 500, 251 ) ) );
$csv_edge = csv_run( array( 'many' => 1000 ) );
ck( 'a list of 1,000 rows is read in two queries of 500', array( count( $csv_edge['queries'] ) ), array( 2 ) );

// The file holds neither the address note nor the hours, so no history is read for it.
$csv_waiting = csv_run( array( 'get' => array( 'wpcpm_students_show' => 'registered' ) ) );
ck( 'a download of Waiting for a decision reads no history, and still holds its two rows', array( $csv_waiting['history'], array_column( array_slice( csv_cells( $csv_waiting['body'] ), 1 ), 0 ) ), array( array(), array( 'enrSITE0000000102', 'enrSITE0000000103' ) ) );
$csv_all = csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all' ) ) );
ck( 'and a download of All reads none either', $csv_all['history'], array() );

// The eight headings go through the translation functions.
$csv_t = csv_cells( csv_run( array( 'translate' => true ) )['body'] );
ck( 'each of the eight headings is translated, the English kept as it is', $csv_t[0] ?? array(), array_map( static function ( $heading ) { return 'T:' . $heading; }, $csv_heads ) );

// A bad nonce, a viewer who may not.
$csv_bad = csv_run( array( 'nonce_ok' => false ) );
ck( 'a bad nonce: refused, nothing sent, no list read, no query', array( $csv_bad['died'], $csv_bad['body'], $csv_bad['list_reads'], $csv_bad['queries'] ), array( 'wp_die:403:The link you followed has expired.', '', 0, array() ) );
$csv_cap = csv_run( array( 'uid' => 31 ) );
ck( 'an account without the capability: refused, nothing sent, no list read, no query', array( 0 === strpos( $csv_cap['died'], 'wp_die:403:' ), $csv_cap['body'], $csv_cap['list_reads'], $csv_cap['queries'], $csv_cap['sent'] ), array( true, '', 0, array(), array() ) );
$csv_cap_off = csv_run( array( 'uid' => 31, 'on_site' => false ) );
ck( 'and the same account with the setting off is refused as for the capability, not told about the mode', 0 === strpos( $csv_cap_off['died'], 'wp_die:403:' ) && false === strpos( $csv_cap_off['died'], 'Read only' ), true );

// The file's name, the headers, and what the source holds.
$csv_src  = class_exists( 'WPCPM_Students_View' ) ? (string) file_get_contents( $view_file ) : '';
$csv_body = preg_match( '/public static function handle_csv\(\): void\s*\{(.*?)\n\t\}\n/s', $csv_src, $csv_m ) ? $csv_m[1] : '';
$csv_name = '';

if ( class_exists( 'WPCPM_Students_View' ) ) {
	$csv_method = new ReflectionMethod( 'WPCPM_Students_View', 'filename' );

	if ( PHP_VERSION_ID < 80100 ) {
		$csv_method->setAccessible( true );
	}

	$csv_name = $csv_method->invoke( null );
}

ck( 'the file is named students-<Y-m-d>.csv, and the handler sends that name', array( $csv_name, false !== strpos( $csv_body, 'self::filename()' ) ), array( 'students-' . gmdate( 'Y-m-d' ) . '.csv', true ) );
ck(
	'it is sent with the export\'s headers: no cache, text/csv in UTF-8, an attachment, nosniff, private and no-store, its length',
	array_map(
		static function ( $needle ) use ( $csv_src ) {
			return false !== strpos( $csv_src, $needle );
		},
		array( 'nocache_headers();', "header( 'Content-Type: text/csv; charset=utf-8' );", "header( 'Content-Disposition: attachment; filename=\"' ", "header( 'X-Content-Type-Options: nosniff' );", "header( 'Cache-Control: private, no-store' );", "header( 'Content-Length: ' . strlen(" )
	),
	array( true, true, true, true, true, true )
);
ck( 'the file is the export\'s csv(), which guards each cell, and nothing is written to disk', array( 1 === preg_match( '/WPCPM_Institution_Export::csv\(/', $csv_src ), 0, 0 ), array( true, preg_match( '/\b(fopen|file_put_contents|tempnam|tmpfile|fwrite|WP_Filesystem)\b/', $csv_src ), preg_match( '/php:\/\/(temp|memory)/', $csv_src ) ) );
ck( 'the handler\'s order: the nonce, the capability, the mode, then the rows', 1 === preg_match( '/check_admin_referer\(.*current_user_can\( WPCPM_Roles::CAP_MANAGE \).*on_site\(\).*self::picked\(/s', $csv_body ), true );
ck( 'the end date is read through the end date\'s own key, never by priming the posts\' meta', array( false !== strpos( $csv_src, 'WPCPM_Enrollments::META_END' ), 0, 0 ), array( true, preg_match( '/update_meta_cache|update_postmeta_cache|_prime_post_caches|get_post_custom|get_post_meta/', $csv_src ), preg_match( '/_wpcpm_enr_(answers|access|note)|META_ANSWERS|META_ACCESS/', $csv_src ) ) );
ck( 'the ids are asked for in lots of 500', array( 1 === preg_match( '/END_LOT = 500;/', $csv_src ), 1 === preg_match( '/array_chunk\( \$ids, self::END_LOT \)/', $csv_src ) ), array( true, true ) );

// ------------------------------------------------------------------ country, Administrator, Started
echo "--- country, Administrator and Started\n";
$pl = 'recCOUNTRY0000001';
$ro = 'recCOUNTRY0000002';
$sc = 'recSCHOOLC0000001';
keep_list( $base_students, $base_mentors );
$keys_of = static function ( $show, $find, array $narrow ) {
	return array_map(
		static function ( $key ) {
			return substr( $key, -3 );
		},
		array_column( view_rows( $show, $find, $narrow ), 'key' )
	);
};
$in_view = static function ( $html ) {
	return 1 === preg_match( '#<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list"><div class="wpcpm-ui-field#', $html ) && false === strpos( $html, 'wpcpm-ui-fold--inner' );
};
ck( 'narrowed to a country: the students of the institutions in it, the country compared trimmed', array( $keys_of( 'all', '', array( 'country' => $pl ) ), $keys_of( 'all', '', array( 'country' => ' ' . $ro . ' ' ) ) ), array( array( '101', '102', '104', '106', '111' ), array( '103', '105', '107', '109' ) ) );
ck( '"none" narrows to the students with no institution', $keys_of( 'all', '', array( 'country' => 'none' ) ), array( '108' ) );
ck( 'a country no institution is in: nobody', $keys_of( 'all', '', array( 'country' => 'recCOUNTRY0000009' ) ), array() );
$GLOBALS['talk_reads'] = 0;
ck( 'narrowed to an Administrator: the students of the schools they look after', array( $keys_of( 'all', '', array( 'admin' => '7' ) ), count( $keys_of( 'all', '', array( 'admin' => ' 8 ' ) ) ) ), array( array( '101', '102', '104', '106', '111' ), 9 ) );
ck( 'Not assigned holds a student with no institution too, as the Overview\'s queues do', in_array( '108', $keys_of( 'all', '', array( 'admin' => 'none' ) ), true ), true );
ck( 'an Administrator with no school, an account that does not manage the program, a word: nobody', array( $keys_of( 'all', '', array( 'admin' => '9' ) ), $keys_of( 'all', '', array( 'admin' => '31' ) ), $keys_of( 'all', '', array( 'admin' => 'nobody' ) ), $keys_of( 'all', '', array( 'admin' => '7.5' ) ) ), array( array(), array(), array(), array() ) );
$GLOBALS['talk_reads'] = 0;
draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_admin' => '8' ) );
$asked_reads = $GLOBALS['talk_reads'];
$GLOBALS['talk_reads'] = 0;
draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_country' => $pl ) );
ck( 'the talks are read once when an Administrator is asked, and not at all otherwise', array( $asked_reads, $GLOBALS['talk_reads'] ), array( 1, 0 ) );
ck( 'a country and an Administrator with a track, a mentor and a find', $keys_of( 'all', 'student', array( 'country' => $pl, 'admin' => '7', 'track' => 'track-a', 'mentor' => $m1 ) ), array( '106' ) );
ck( 'a country and an Administrator that do not meet: nobody', $keys_of( 'all', '', array( 'country' => $ro, 'admin' => '7' ) ), array() );

$sorted_students = array(
	student( '301', 'Student A', 'enrolled', array( 'track' => 'track-b', 'mentor' => $m2, 'start' => '2026-03-10', 'hours' => '40', 'institution' => $sa ) ),
	student( '302', 'Student B', 'paused', array( 'track' => 'track-a', 'mentor' => $m1, 'start' => '2026-01-05', 'hours' => '7.5', 'institution' => $sb ) ),
	student( '303', 'Student C', 'enrolled', array( 'track' => '', 'mentor' => '', 'start' => '', 'hours' => '', 'institution' => $sc ) ),
	student( '304', 'Student D', 'pending', array( 'track' => 'track-a', 'mentor' => $m1, 'start' => '2026-03-10 00:00:00', 'hours' => '100', 'institution' => '' ) ),
	student( '305', 'Student E', 'enrolled', array( 'track' => 'track-b', 'mentor' => $m2, 'start' => '2025-11-20', 'hours' => '40', 'institution' => $sa ) ),
);
keep_list( $sorted_students, $base_mentors );
ck( '"none" for a country: no institution, or an institution with no country', $keys_of( 'current', '', array( 'country' => 'none' ) ), array( '303', '304' ) );
ck( 'started on or after a day, on or before a day, between two, the days included', array(
	$keys_of( 'current', '', array( 'from' => '2026-01-05' ) ),
	$keys_of( 'current', '', array( 'to' => '2026-01-05' ) ),
	$keys_of( 'current', '', array( 'from' => '2026-01-06', 'to' => '2026-03-10' ) ),
), array( array( '301', '302', '304' ), array( '302', '305' ), array( '301', '304' ) ) );
ck( 'while a day is asked, a student with no start day is left out; a from after the to finds nobody', array( in_array( '303', $keys_of( 'current', '', array( 'to' => '2030-01-01' ) ), true ), $keys_of( 'current', '', array( 'from' => '2026-03-11', 'to' => '2026-01-01' ) ) ), array( false, array() ) );
ck( 'a day that is none (a word, the 31st of February, a year alone) narrows nothing', array( count( $keys_of( 'current', '', array( 'from' => 'yesterday' ) ) ), count( $keys_of( 'current', '', array( 'to' => '2026-02-31' ) ) ), count( $keys_of( 'current', '', array( 'from' => '2026' ) ) ) ), array( 5, 5, 5 ) );
keep_list( $base_students, $base_mentors );

$by_country = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_country' => $ro ) );
ck( 'the view narrows by wpcpm_students_country, and the fields stay in view', array( first_words( $by_country ), $in_view( $by_country ) ), array( array( 'Student C', 'Student E', 'Student G', 'Student I' ), true ) );
$no_country = draw( array( 'wpcpm_students_country' => 'recCOUNTRY0000009' ) );
ck( 'an unknown country: the line that says none matches, the fields in view', array( false !== strpos( $no_country, $none ), $in_view( $no_country ) ), array( true, true ) );
$by_admin = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_admin' => '7' ) );
ck( 'the view narrows by wpcpm_students_admin, and the fields stay in view', array( first_words( $by_admin ), $in_view( $by_admin ) ), array( array( 'Pădure Înaltă', 'Student B', 'Student D', 'Student F', 'Student K' ), true ) );
$no_admin = draw( array( 'wpcpm_students_admin' => '31' ) );
ck( 'an unknown Administrator: the line that says none matches, the fields in view', array( false !== strpos( $no_admin, $none ), $in_view( $no_admin ) ), array( true, true ) );
$by_day = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_from' => '2026-09-01', 'wpcpm_students_to' => '2026-09-01' ) );
ck( 'the view narrows by wpcpm_students_from and wpcpm_students_to, and the fields stay in view', array( count( first_words( $by_day ) ), $in_view( $by_day ) ), array( 7, true ) );
$bad_day = draw( array( 'wpcpm_students_from' => 'yesterday' ) );
ck( 'a day that is none leaves the list as it opens: the fields in view, the box empty', array( first_words( $bad_day ) === first_words( $site ), $in_view( $bad_day ), 1 === preg_match( '#<input type="date"[^>]* id="wpcpm-students-from" name="wpcpm_students_from"[^>]*value="[^"]#', $bad_day ) ), array( true, true, false ) );

$GLOBALS['combos'] = array();
$fields_html         = draw( array( 'wpcpm_students_country' => $pl, 'wpcpm_students_admin' => '8', 'wpcpm_students_from' => '2026-01-05', 'wpcpm_students_to' => '2026-12-31' ) );
$fields            = array();
foreach ( $GLOBALS['combos'] as $combo ) {
	$fields[ $combo['id'] ] = array( $combo['name'], $combo['label'], $combo['options'], $combo['current'] );
}
ck( 'Country is the one combobox, after Mentor: All, the countries of the institutions that have students, by name, then Not recorded', array( array_keys( $fields ), $fields['wpcpm-students-country'] ?? null ), array( array( 'wpcpm-students-institution', 'wpcpm-students-mentor', 'wpcpm-students-country' ), array( 'wpcpm_students_country', 'Country', array( '' => 'All', $pl => 'Poland', $ro => 'Romania', 'none' => 'Not recorded' ), $pl ) ) );
ck( 'Administrator is a select: All, You, the other Administrators by name, then Not assigned; it holds what was asked', 1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-students-admin">Administrator</label><select class="[^"]*" id="wpcpm-students-admin" name="wpcpm_students_admin"><option value="">All</option><option value="7">You</option><option value="8" selected>Administrator B</option><option value="9">Administrator C</option><option value="none">Not assigned</option></select>#', $fields_html ), true );
ck( 'two day boxes, each with what was asked', array(
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-students-from">Started on or after</label><input type="date" class="[^"]*" id="wpcpm-students-from" name="wpcpm_students_from" value="2026-01-05">#', $fields_html ),
	1 === preg_match( '#<label class="wpcpm-ui-field__label" for="wpcpm-students-to">Started on or before</label><input type="date" class="[^"]*" id="wpcpm-students-to" name="wpcpm_students_to" value="2026-12-31">#', $fields_html ),
), array( true, true ) );
ck( 'the fields stand in this order, the search first, before the one Show', 1 === preg_match( '#<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">.*id="wpcpm-students-find".*id="wpcpm-students-track".*id="wpcpm-students-institution".*id="wpcpm-students-mentor".*id="wpcpm-students-country".*id="wpcpm-students-admin".*id="wpcpm-students-from".*id="wpcpm-students-to".*<div class="wpcpm-ui-sort-by">.*</div>.*>Show</button></div></div></form>#s', $fields_html ), true );
$as_other = draw( array(), 8 );
ck( 'another Administrator reads their own name as You, first', 1 === preg_match( '#name="wpcpm_students_admin"><option value="" selected>All</option><option value="8">You</option><option value="7">Administrator A</option><option value="9">Administrator C</option><option value="none">Not assigned</option></select>#', $as_other ), true );

// ------------------------------------------------------------------ sort
echo "--- sort\n";
keep_list( $sorted_students, $base_mentors );
$letters = static function ( array $get = array() ) {
	return implode(
		'',
		array_map(
			static function ( $name ) {
				return substr( $name, -1 );
			},
			first_words( draw( $get ) )
		)
	);
};
ck( 'by student, as the list opens, and reversed', array( $letters(), $letters( array( 'wpcpm_students_dir' => 'desc' ) ), $letters( array( 'wpcpm_students_sort' => 'student', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'ABCDE', 'EDCBA', 'EDCBA' ) );
ck( 'by track: its name, a student with no track last both ways, equal tracks in name order both ways', array( $letters( array( 'wpcpm_students_sort' => 'track' ) ), $letters( array( 'wpcpm_students_sort' => 'track', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'BDAEC', 'AEBDC' ) );
ck( 'by state: its words (Enrolled, Paused, Pending graduation)', array( $letters( array( 'wpcpm_students_sort' => 'state' ) ), $letters( array( 'wpcpm_students_sort' => 'state', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'ACEBD', 'DBACE' ) );
ck( 'by mentor: their name without regard to accents, no mentor last both ways', array( $letters( array( 'wpcpm_students_sort' => 'mentor' ) ), $letters( array( 'wpcpm_students_sort' => 'mentor', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'AEBDC', 'BDAEC' ) );
ck( 'by the start day: a day with a time is its day, no day last both ways', array( $letters( array( 'wpcpm_students_sort' => 'started' ) ), $letters( array( 'wpcpm_students_sort' => 'started', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'EBADC', 'ADBEC' ) );
ck( 'by hours, as numbers (7.5, 40, 40, 100), no hours last both ways', array( $letters( array( 'wpcpm_students_sort' => 'hours' ) ), $letters( array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc' ) ) ), array( 'BAEDC', 'DAEBC' ) );
ck( 'a sort the list does not have, a direction that is none, an array: the list as it opens, or the sort ascending', array( $letters( array( 'wpcpm_students_sort' => 'email' ) ), $letters( array( 'wpcpm_students_sort' => 'track', 'wpcpm_students_dir' => 'sideways' ) ), $letters( array( 'wpcpm_students_sort' => array( 'track' ), 'wpcpm_students_dir' => array( 'desc' ) ) ) ), array( 'ABCDE', 'BDAEC', 'ABCDE' ) );
ck( 'the rows the list holds are not sorted by the address: by name, as before', array_column( view_rows( 'current' ), 'name' ), array( 'Student A', 'Student B', 'Student C', 'Student D', 'Student E' ) );

/** Each heading that sorts: its name => its address, its classes and the cell's aria-sort. */
function headings_of( $html ) {
	$out = array();

	if ( preg_match_all( '#<th scope="col" role="columnheader" class="[^"]*"( aria-sort="([a-z]*)")?><a class="([^"]*)" href="([^"]*)" aria-label="([^"]*)"><span class="wpcpm-ui-sort__label">([^<]*)</span>#', $html, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $one ) {
			$out[ $one[6] ] = array( $one[4], $one[3], $one[2], $one[5] );
		}
	}

	return $out;
}

$opens = headings_of( draw() );
ck( 'every column\'s heading sorts: Student, Track, State, Mentor, Started, Hours', array_keys( $opens ), array( 'Student', 'Track', 'State', 'Mentor', 'Started', 'Hours' ) );
ck( 'as the list opens, Student is the sorted column, ascending, and a press reverses it', $opens['Student'] ?? null, array( $base . '&amp;wpcpm_students_dir=desc', 'wpcpm-ui-sort wpcpm-ui-sort--asc', 'ascending', 'Student, sort descending' ) );
ck( 'another column\'s press sorts by it, ascending; its address leaves the direction out', $opens['Started'] ?? null, array( $base . '&amp;wpcpm_students_sort=started', 'wpcpm-ui-sort', '', 'Started, sort ascending' ) );
$by_started = headings_of( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'student', 'wpcpm_students_sort' => 'started', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_page' => '1' ) ) );
ck( 'sorted by Started, newest first: its heading says so, and a press sorts it ascending', $by_started['Started'] ?? null, array( $base . '&amp;wpcpm_students_show=all&amp;wpcpm_students_find=student&amp;wpcpm_students_sort=started', 'wpcpm-ui-sort wpcpm-ui-sort--desc', 'descending', 'Started, sort ascending' ) );
ck( 'the other headings keep the state shown and the search, and Student\'s goes back to the list as it opens', array( $by_started['Student'] ?? null, $by_started['Hours'][0] ?? null ), array( array( $base . '&amp;wpcpm_students_show=all&amp;wpcpm_students_find=student', 'wpcpm-ui-sort', '', 'Student, sort ascending' ), $base . '&amp;wpcpm_students_show=all&amp;wpcpm_students_find=student&amp;wpcpm_students_sort=hours' ) );
$sort_fields = draw( array( 'wpcpm_students_sort' => 'started', 'wpcpm_students_dir' => 'desc' ) );
ck( 'the fields hold Sort by, with what the list is sorted by, each column both ways', array(
	1 === preg_match( '#<div class="wpcpm-ui-sort-by"><div class="wpcpm-ui-field"><label class="wpcpm-ui-field__label" for="wpcpm-students-sort">Sort by</label><select class="[^"]*" id="wpcpm-students-sort" name="wpcpm_students_sort"><option value="student-asc">Student, A to Z</option><option value="student-desc">Student, Z to A</option><option value="track-asc">Track, A to Z</option><option value="track-desc">Track, Z to A</option><option value="state-asc">State, A to Z</option><option value="state-desc">State, Z to A</option><option value="mentor-asc">Mentor, A to Z</option><option value="mentor-desc">Mentor, Z to A</option><option value="started-asc">Started, oldest first</option><option value="started-desc" selected>Started, newest first</option><option value="hours-asc">Hours, fewest first</option><option value="hours-desc">Hours, most first</option></select></div></div>#', $sort_fields ),
	draw( array( 'wpcpm_students_sort' => 'started-desc' ) ) === $sort_fields,
	$in_view( $sort_fields ),
), array( true, true, true ) );
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ paging
echo "--- paging\n";
$long_list = array();
for ( $i = 1; $i <= 120; $i++ ) {
	$long_list[] = student( (string) ( 30000 + $i ), sprintf( 'Student %04d', $i ), 'enrolled', array( 'track' => 0 === $i % 2 ? 'track-a' : 'track-b', 'hours' => (string) $i ) );
}
keep_list( $long_list, $base_mentors );
$GLOBALS['umeta'] = array();
$writes_before    = $GLOBALS['writes'];

/** The paging line of a drawing: its words, each step's address (null for one that is off), the page said, each size's address and the current size. */
function paging_of( $html ) {
	if ( ! preg_match( '#<nav class="wpcpm-ui-paging" aria-label="([^"]*)">(.*?)</nav>#s', $html, $nav ) ) {
		return null;
	}

	$steps = array();
	preg_match_all( '#<(a|span) class="wpcpm-ui-paging__step[^"]*"(?: href="([^"]*)")?[^>]*>([^<]*)</(?:a|span)>#', $nav[2], $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$steps[ $one[3] ] = 'a' === $one[1] ? $one[2] : null;
	}

	$sizes   = array();
	$current = null;
	preg_match_all( '#<a class="wpcpm-ui-paging__size( wpcpm-ui-paging__size--current)?" href="([^"]*)"[^>]*>([^<]*)</a>#', $nav[2], $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$sizes[ $one[3] ] = $one[2];
		$current          = '' !== $one[1] ? $one[3] : $current;
	}

	return array(
		'label'   => $nav[1],
		'line'    => preg_match( '#<p class="wpcpm-ui-paging__line">([^<]*)</p>#', $nav[2], $line ) ? $line[1] : null,
		'now'     => preg_match( '#<span class="wpcpm-ui-paging__now">([^<]*)</span>#', $nav[2], $now ) ? $now[1] : null,
		'steps'   => $steps,
		'sizes'   => $sizes,
		'current' => $current,
	);
}

$p1 = draw();
ck( '120 students: the page holds the first 20, in the list\'s order', array( count( first_words( $p1 ) ), first_words( $p1 )[0] ?? null, first_words( $p1 )[19] ?? null ), array( 20, 'Student 0001', 'Student 0020' ) );
ck( 'the paging line stands after the table and ends the view', 1 === preg_match( '#</table><nav class="wpcpm-ui-paging" aria-label="Students, pages">(?:(?!</nav>).)*</nav>$#s', without_several( $p1 ) ), true );
ck( 'over the list, how many rows it holds, whatever page is shown: the choices\' 120, not the page\'s 20; one is one', array( false !== strpos( $p1, '<p class="wpcpm-ui-list-head__count">120 enrollments</p>' ), false !== strpos( draw( array( 'wpcpm_students_find' => 'Student 0001' ) ), '<p class="wpcpm-ui-list-head__count">1 enrollment</p>' ) ), array( true, true ) );
ck( 'page 1 of 6: its words, First and Previous off, Next and Last with the page and the rows', paging_of( $p1 ), array(
	'label'   => 'Students, pages',
	'line'    => '1 to 20 of 120',
	'now'     => 'Page 1 of 6',
	'steps'   => array( 'First' => null, 'Previous' => null, 'Next' => $base . '&amp;wpcpm_students_page=2&amp;wpcpm_students_rows=20', 'Last' => $base . '&amp;wpcpm_students_page=6&amp;wpcpm_students_rows=20' ),
	'sizes'   => array( '20' => $base . '&amp;wpcpm_students_rows=20', '50' => $base . '&amp;wpcpm_students_rows=50', '100' => $base . '&amp;wpcpm_students_rows=100' ),
	'current' => '20',
) );
$p3   = draw( array( 'wpcpm_students_page' => '6' ) );
$p3_p = paging_of( $p3 );
ck( 'page 6: the 20 left, Next and Last off, First the list\'s own address', array( count( first_words( $p3 ) ), first_words( $p3 )[0] ?? null, $p3_p['line'] ?? null, $p3_p['now'] ?? null, $p3_p['steps'] ?? null ), array( 20, 'Student 0101', '101 to 120 of 120', 'Page 6 of 6', array( 'First' => $base, 'Previous' => $base . '&amp;wpcpm_students_page=5&amp;wpcpm_students_rows=20', 'Next' => null, 'Last' => null ) ) );
ck( 'a page past the last is the last; page 0, a word and an array are the first', array( first_words( draw( array( 'wpcpm_students_page' => '9' ) ) ) === first_words( $p3 ), first_words( draw( array( 'wpcpm_students_page' => '0' ) ) ) === first_words( $p1 ), first_words( draw( array( 'wpcpm_students_page' => 'two' ) ) ) === first_words( $p1 ), first_words( draw( array( 'wpcpm_students_page' => array( '2' ) ) ) ) === first_words( $p1 ) ), array( true, true, true, true ) );
ck( 'reading the pages wrote nothing', $GLOBALS['writes'], $writes_before );
ck( 'with more pages than one the file\'s button says it holds them all', array( false !== strpos( $p1, '>Download all 120 as CSV</button>' ), false !== strpos( $p1, '>Download as CSV</button>' ) ), array( true, false ) );
$r50   = draw( array( 'wpcpm_students_rows' => '50' ) );
$r50_p = paging_of( $r50 );
ck( '50 rows a page: 50 rows, three pages, 50 the current size', array( count( first_words( $r50 ) ), $r50_p['line'] ?? null, $r50_p['now'] ?? null, $r50_p['current'] ?? null ), array( 50, '1 to 50 of 120', 'Page 1 of 3', '50' ) );
ck( 'the choice is kept for the reader and this list, in one user meta, and nothing else is written', array( $GLOBALS['umeta'], array_slice( $GLOBALS['writes'], count( $writes_before ) ) ), array( array( 7 => array( 'wpcpm_list_rows' => array( 'wpcpm_students' => 50 ) ) ), array( 'update_user_meta' ) ) );
ck( 'so the list opens at 50 rows the next time, and for nobody else', array( count( first_words( draw() ) ), count( first_words( draw( array(), 8 ) ) ) ), array( 50, 20 ) );
ck( 'a size that is not offered is the kept one', count( first_words( draw( array( 'wpcpm_students_rows' => '30' ) ) ) ), 50 );
ck( 'with a kept size that is not 20, every link says the rows', array( paging_of( draw() )['steps']['Next'] ?? null, headings_of( draw() )['Track'][0] ?? null ), array( $base . '&amp;wpcpm_students_page=2&amp;wpcpm_students_rows=50', $base . '&amp;wpcpm_students_sort=track&amp;wpcpm_students_rows=50' ) );
$GLOBALS['umeta']  = array();
$GLOBALS['writes'] = $writes_before;

$tail  = '&amp;wpcpm_students_show=all&amp;wpcpm_students_find=student&amp;wpcpm_students_track=track-a&amp;wpcpm_students_country=' . $pl . '&amp;wpcpm_students_admin=7&amp;wpcpm_students_from=2026-01-01&amp;wpcpm_students_to=2026-12-31';
$carry = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'student', 'wpcpm_students_track' => 'track-a', 'wpcpm_students_country' => $pl, 'wpcpm_students_admin' => '7', 'wpcpm_students_from' => '2026-01-01', 'wpcpm_students_to' => '2026-12-31', 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_rows' => '20', 'wpcpm_students_page' => '2' ) );
$carry_p = paging_of( $carry );
ck( 'narrowed, found, sorted and paged together: 60 students, the second 20, most hours first', array( $carry_p['line'] ?? null, first_words( $carry )[0] ?? null ), array( '21 to 40 of 60', 'Student 0080' ) );
ck( 'every step keeps the state shown, the search, the narrowing and the sort', $carry_p['steps'] ?? null, array(
	'First'    => $base . $tail . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc',
	'Previous' => $base . $tail . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc',
	'Next'     => $base . $tail . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc&amp;wpcpm_students_page=3&amp;wpcpm_students_rows=20',
	'Last'     => $base . $tail . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc&amp;wpcpm_students_page=3&amp;wpcpm_students_rows=20',
) );
ck( 'a size goes back to the first page and keeps the rest', $carry_p['sizes']['100'] ?? null, $base . $tail . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc&amp;wpcpm_students_rows=100' );
ck( 'a heading goes back to the first page and keeps the rest', headings_of( $carry )['Track'][0] ?? null, $base . $tail . '&amp;wpcpm_students_sort=track' );
ck( 'a state of the filter goes back to the first page and keeps the rest', 1 === preg_match( '#href="' . preg_quote( $base . str_replace( 'show=all', 'show=left', $tail ) . '&amp;wpcpm_students_sort=hours&amp;wpcpm_students_dir=desc', '#' ) . '" data-wpcpm-filter="left">#', $carry ), true );
ck( 'and the filter\'s counts are still the whole list\'s', filter_counts( $carry )['all'] ?? null, array( 'All', '120' ) );
$carry_foot = preg_match( $foot_pat, $carry, $carry_parts ) ? $carry_parts[1] : '';
$hidden     = array();
preg_match_all( '#<input type="hidden" name="(wpcpm_students_[a-z]+)" value="([^"]*)" />#', $carry_foot, $m, PREG_SET_ORDER );
foreach ( $m as $one ) {
	$hidden[ $one[1] ] = $one[2];
}
ck( 'the file\'s form carries the state shown, the search, the narrowing and the sort, and neither the page nor the rows', $hidden, array(
	'wpcpm_students_show'        => 'all',
	'wpcpm_students_find'        => 'student',
	'wpcpm_students_track'       => 'track-a',
	'wpcpm_students_institution' => '',
	'wpcpm_students_mentor'      => '',
	'wpcpm_students_country'     => $pl,
	'wpcpm_students_admin'       => '7',
	'wpcpm_students_invite'      => '',
	'wpcpm_students_from'        => '2026-01-01',
	'wpcpm_students_to'          => '2026-12-31',
	'wpcpm_students_sort'        => 'hours',
	'wpcpm_students_dir'         => 'desc',
) );
$GLOBALS['umeta']  = array();
$GLOBALS['writes'] = $writes_before;
$few = draw( array( 'wpcpm_students_find' => 'Student 000' ) );
ck( 'nine students: one line, no steps, no sizes', array( paging_of( $few )['line'] ?? null, paging_of( $few )['steps'] ?? null, paging_of( $few )['sizes'] ?? null ), array( '1 to 9 of 9', array(), array() ) );
ck( 'nobody: no paging line at all', paging_of( draw( array( 'wpcpm_students_find' => 'nobody at all' ) ) ), null );
ck( 'with the setting off the list is paged and sorted the same, and has no foot', array( paging_of( without_foot( draw( array(), 7, false ) ) )['line'] ?? null, 0 === preg_match( $foot_pat, draw( array(), 7, false ) ) ), array( '1 to 20 of 120', true ) );
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ what is chosen
echo "--- what is chosen\n";
/** What the view says is chosen: the words of each choice => the address without it, then Clear all's. */
function chosen_of( $html ) {
	$out  = array();
	$part = preg_match( '#<div class="wpcpm-ui-chosen">.*?</ul>.*?</div>#s', (string) $html, $m ) ? $m[0] : '';
	preg_match_all( '#<a class="(?:wpcpm-ui-chosen__item|wpcpm-btn wpcpm-btn--quiet)" href="([^"]*)"[^>]*>(?:<span class="wpcpm-ui-chosen__words">([^<]*)</span>|(Clear all))#', $part, $m, PREG_SET_ORDER );
	foreach ( $m as $one ) {
		$out[ html_entity_decode( '' !== $one[2] ? $one[2] : $one[3], ENT_QUOTES ) ] = html_entity_decode( $one[1], ENT_QUOTES );
	}
	return $out;
}
$bare = html_entity_decode( $base, ENT_QUOTES );
ck( 'as the list opens, on another state of the filter, on another page and at another size, and with a sort alone: nothing is said to be chosen, no Clear all', array_map( static function ( $get ) { return array( chosen_of( draw( $get ) ), substr_count( draw( $get ), 'Clear all' ) ); }, array( array(), array( 'wpcpm_students_show' => 'left' ), array( 'wpcpm_students_show' => 'all', 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '100' ), array( 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc' ) ) ), array_fill( 0, 4, array( array(), 0 ) ) );
$GLOBALS['umeta']  = array();
$GLOBALS['writes'] = $writes_before;
$says = array();
foreach ( array(
	array( 'wpcpm_students_find' => 'student' ),
	array( 'wpcpm_students_track' => 'track-a' ),
	array( 'wpcpm_students_mentor' => 'none' ),
	array( 'wpcpm_students_admin' => '7' ),
	array( 'wpcpm_students_from' => '2026-01-01' ),
	array( 'wpcpm_students_to' => '2026-01-31' ),
) as $get ) {
	$says[] = chosen_of( draw( $get ) );
}
$tracks_of = preg_match( '#id="wpcpm-students-track"[^>]*>.*?<option value="track-a"[^>]*>([^<]*)<#s', draw(), $m ) ? $m[1] : '';
ck( 'each choice is said by its field and its words, with the address that takes it off, and Clear all', $says, array(
	array( 'Find a student: student' => $bare, 'Clear all' => $bare ),
	array( 'Track: ' . $tracks_of => $bare, 'Clear all' => $bare ),
	array( 'Mentor: No mentor' => $bare, 'Clear all' => $bare ),
	array( 'Administrator: You' => $bare, 'Clear all' => $bare ),
	array( 'Started on or after: ' . WPCPM_Dates::day( '2026-01-01' ) => $bare, 'Clear all' => $bare ),
	array( 'Started on or before: ' . WPCPM_Dates::day( '2026-01-31' ) => $bare, 'Clear all' => $bare ),
) );
ck( 'one of several taken off, and all of them: the state shown and the sort stay, the page goes back to the first', chosen_of( draw( array( 'wpcpm_students_show' => 'left', 'wpcpm_students_find' => 'x', 'wpcpm_students_mentor' => 'none', 'wpcpm_students_sort' => 'state', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_page' => '3' ) ) ), array(
	'Find a student: x' => $bare . '&wpcpm_students_show=left&wpcpm_students_mentor=none&wpcpm_students_sort=state&wpcpm_students_dir=desc',
	'Mentor: No mentor' => $bare . '&wpcpm_students_show=left&wpcpm_students_find=x&wpcpm_students_sort=state&wpcpm_students_dir=desc',
	'Clear all'         => $bare . '&wpcpm_students_show=left&wpcpm_students_sort=state&wpcpm_students_dir=desc',
) );
ck( 'it stands right under the form, over the count', 1 === preg_match( '#</form><div class="wpcpm-ui-chosen">(?:(?!<form).)*</div><div class="wpcpm-ui-list-head">#s', draw( array( 'wpcpm_students_find' => 'student' ) ) ), true );
ck( 'with nobody left it still stands, so the way back is in view, and there is no count and no file', array( count( chosen_of( draw( array( 'wpcpm_students_find' => 'nobody at all' ) ) ) ), substr_count( draw( array( 'wpcpm_students_find' => 'nobody at all' ) ), 'wpcpm-ui-list-head' ), substr_count( draw( array( 'wpcpm_students_find' => 'nobody at all' ) ), 'admin-post' ) ), array( 2, 0, 0 ) );
ck( 'a day that is none sets nothing', chosen_of( draw( array( 'wpcpm_students_from' => 'yesterday' ) ) ), array() );

// ------------------------------------------------------------------ whose students
echo "--- whose students\n";
/** The head's control: its words, its link's words and address. */
function whose_of( $html ) {
	return preg_match( '#<div class="wpcpm-ui-viewing"><span class="wpcpm-ui-viewing__label">([^<]*)</span><a class="wpcpm-btn wpcpm-btn--quiet" href="([^"]*)">([^<]*)</a></div>#', (string) $html, $m ) ? array( html_entity_decode( $m[1], ENT_QUOTES ), $m[3], html_entity_decode( $m[2], ENT_QUOTES ) ) : null;
}
ck( 'as the list opens: everybody\'s, and one press to the students of the reader\'s own schools', whose_of( draw() ), array( 'Showing the students of all schools', 'Show your schools', $bare . '&wpcpm_students_admin=7' ) );
ck( 'the reader\'s own: said so, and one press back, the state, the search and the sort kept', whose_of( draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_admin' => '7', 'wpcpm_students_find' => 'student', 'wpcpm_students_sort' => 'hours', 'wpcpm_students_page' => '2' ) ) ), array( 'Showing the students of your schools', 'Show all schools', $bare . '&wpcpm_students_show=all&wpcpm_students_find=student&wpcpm_students_sort=hours' ) );
ck( 'another Administrator\'s, by name', whose_of( draw( array( 'wpcpm_students_admin' => '8' ) ) )[0] ?? null, 'Showing the students of the schools of ' . ( WPCPM_Settings_Choices::manager_accounts()[8] ?? '?' ) );
ck( 'an account that manages nothing is not named', whose_of( draw( array( 'wpcpm_students_admin' => '31' ) ) )[0] ?? null, 'Showing no student' );

// ------------------------------------------------------------------ the file, narrowed and sorted
echo "--- the file, narrowed and sorted\n";
$csv_keys = static function ( array $run ) {
	return array_map(
		static function ( $cells ) {
			return substr( (string) $cells[0], -3 );
		},
		array_slice( csv_cells( $run['body'] ), 1 )
	);
};
ck( 'the file holds the students of a country, in the order asked', $csv_keys( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_country' => $ro, 'wpcpm_students_dir' => 'desc' ) ) ) ), array( '109', '107', '105', '103' ) );
ck( 'of an Administrator, started in a span of days, by hours', $csv_keys( csv_run( array( 'get' => array( 'wpcpm_students_show' => 'all', 'wpcpm_students_admin' => '7', 'wpcpm_students_from' => '2026-09-01', 'wpcpm_students_to' => '2026-09-30', 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc' ) ) ) ), array( '106', '104', '101', '111' ) );
$csv_paged = csv_run( array( 'many' => 120, 'get' => array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '20' ) ) );
ck( 'the file holds every page: 120 students whatever page and size the address names, and the size is not kept by it', array( count( csv_cells( $csv_paged['body'] ) ), $csv_paged['writes'] ), array( 121, array() ) );

// ------------------------------------------------------------------ layout cases
echo "--- layout cases\n";
$cases = array(
	'Current'                        => draw(),
	'Left'                           => draw( array( 'wpcpm_students_show' => 'left' ) ),
	'a find with no match'           => draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_find' => 'nobody' ) ),
	'the setting off, with its line' => draw( array(), 7, false ),
	'Narrow the list, with a find' => draw( array( 'wpcpm_students_track' => 'track-a', 'wpcpm_students_institution' => $sa, 'wpcpm_students_find' => 'student' ) ),
);
$long = str_repeat( 'Abcdefghij', 10 );
// The long name is made up, and nobody's: a fixture may not be built on a real person's name. The check prints no name.
ck( 'the long name is a hundred made-up letters with no break, the alphabet\'s first ten written ten times', array( strlen( $long ), 1 === preg_match( '/^(?:Abcdefghij){10}$/', $long ) ), array( 100, true ) );
keep_list( array_merge( $base_students, array( student( '111', $long, 'enrolled', array( 'mentor' => $m1 ) ) ) ), $base_mentors );
$cases['a long unbroken name'] = draw();
// The list sorted, paged and narrowed with everything, for the harness: the arrow, the paging line, what is chosen.
$long_page = array();
for ( $i = 1; $i <= 120; $i++ ) {
	$long_page[] = student( (string) ( 40000 + $i ), sprintf( 'Student %04d', $i ), 'enrolled', array( 'mentor' => 0 === $i % 3 ? $m1 : '', 'hours' => (string) ( $i % 150 ) ) );
}
keep_list( $long_page, $base_mentors );
$cases['sorted by Started, newest first']                    = draw( array( 'wpcpm_students_sort' => 'started', 'wpcpm_students_dir' => 'desc' ) );
$cases['page 2 of 6, at 20 rows']                            = draw( array( 'wpcpm_students_page' => '2', 'wpcpm_students_rows' => '20' ) );
$cases['narrowed by country, Administrator and day, a find'] = draw( array( 'wpcpm_students_country' => 'recCOUNTRY0000001', 'wpcpm_students_admin' => '7', 'wpcpm_students_from' => '2026-01-01', 'wpcpm_students_find' => 'student 00' ) );
$GLOBALS['umeta'] = array();
keep_list( $base_students, $base_mentors );
ck( 'nine cases, the long name broken at the parts\' break points and never cut, and the fields in view in its case', array( count( $cases ), 1 === preg_match( '#<wbr>#', $cases['a long unbroken name'] ), false !== strpos( str_replace( '<wbr>', '', $cases['a long unbroken name'] ), '>' . $long . '</a>' ), false !== strpos( $cases['Narrow the list, with a find'], '<div class="wpcpm-ui-narrow" role="group" aria-label="Narrow the list">' ) ), array( 9, true, true, true ) );
// 25 Dec 2026: a mentor's name is one a person typed too. A student whose mentor had the hundred-letter name made the
// page scroll sideways by 171px at 1440px: the Mentor cell printed the name with no break points, so the column could
// not be narrower than the name. The case is kept for the layout harness, which draws it as a table and stacked.
$m3 = 'mntSITE0000000003';
keep_list( array_merge( $base_students, array( student( '112', 'Student L', 'enrolled', array( 'mentor' => $m3 ) ) ) ), array_merge( $base_mentors, array( mentor_row( $m3, $long ) ) ) );
$cases['a long unbroken mentor name'] = draw();
preg_match_all( '#<td [^>]*data-label="Mentor">(.*?)</td>#s', $cases['a long unbroken mentor name'], $mentor_cells );
ck(
	'the Mentor cell prints a hundred-letter mentor name whole and with the parts\' break points, as the student\'s own name is printed',
	array_values(
		array_filter(
			$mentor_cells[1],
			static function ( $cell ) use ( $long ) {
				return str_replace( '<wbr>', '', $cell ) === $long;
			}
		)
	),
	array( class_exists( 'WPCPM_UI' ) ? WPCPM_UI::breakable( $long ) : '' )
);
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	foreach ( $cases as $name => $html ) {
		wpcpm_layout_keep( 'Students view: ' . $name, $html, 'administrator/students' );
	}
}
keep_list( $base_students, $base_mentors );

// ------------------------------------------------------------------ the time a long list takes
echo "--- 1,250 rows\n";
$many = array();
for ( $i = 1; $i <= 1250; $i++ ) {
	$state  = array( 'enrolled', 'registered', 'paused', 'graduated', 'dropped_out' )[ $i % 5 ];
	$many[] = student( (string) ( 10000 + $i ), 'Student ' . $i . ' Pădure', $state, array( 'mentor' => 0 === $i % 3 ? $m1 : '', 'track' => 0 === $i % 2 ? 'track-a' : 'track-b', 'hours' => (string) ( $i % 150 ), 'institution' => 0 === $i % 4 ? $sa : $sb ) );
}
keep_list( $many, $base_mentors );
$began   = microtime( true );
$heavy   = draw( array( 'wpcpm_students_show' => 'all' ) );
$elapsed = microtime( true ) - $began;
ck( 'of the 1,250 rows the page draws the first 20, and its line says so', array( count( first_words( $heavy ) ), 1 === preg_match( '#<p class="wpcpm-ui-paging__line">1 to 20 of 1,250</p>#', $heavy ), 1 === preg_match( '#<span class="wpcpm-ui-paging__now">Page 1 of 63</span>#', $heavy ) ), array( 20, true, true ) );
$limit = 0.25;
echo '     (1,250 rows read, one page drawn, in ' . round( $elapsed, 3 ) . " seconds; the pin is {$limit})\n";
ck( 'and in under ' . $limit . ' seconds, the filter\'s counts and the sort folded once for the lot', array( count( first_words( $heavy ) ) > 0, $elapsed < $limit ), array( true, true ) );
$began   = microtime( true );
$heavy   = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_sort' => 'hours', 'wpcpm_students_dir' => 'desc', 'wpcpm_students_rows' => '100', 'wpcpm_students_page' => '13' ) );
$elapsed = microtime( true ) - $began;
echo '     (1,250 rows sorted by hours, the last page of 100 drawn, in ' . round( $elapsed, 3 ) . " seconds; the pin is {$limit})\n";
ck( 'sorted by another column and paged at 100, the last page holds the 50 left, in under ' . $limit . ' seconds', array( count( first_words( $heavy ) ), 1 === preg_match( '#<p class="wpcpm-ui-paging__line">1,201 to 1,250 of 1,250</p>#', $heavy ), $elapsed < $limit ), array( 50, true, true ) );
$GLOBALS['umeta'] = array();
keep_list( $base_students, $base_mentors );

echo "\n=== The way here from the Overview's cards (1.123.137) ===\n";
$from_card = WPCPM_Students_View::queue_url( 'pending', array( 'admin' => '7', 'country' => 'Romania' ), 'waiting' );
parse_str( (string) parse_url( $from_card, PHP_URL_QUERY ), $asked );
ck( 'the address holds the filter, the Administrator, the country as this list names it, and the sort', array( $asked['wpcpm_students_show'] ?? '', $asked['wpcpm_students_admin'] ?? '', $asked['wpcpm_students_country'] ?? '', $asked['wpcpm_students_sort'] ?? '' ), array( 'pending', '7', 'recCOUNTRY0000002', 'waiting' ) );
parse_str( (string) parse_url( WPCPM_Students_View::queue_url( 'registered', array( 'admin' => '', 'country' => '' ) ), PHP_URL_QUERY ), $asked );
ck( 'with nothing chosen only the filter', array_diff_key( $asked, array( 'wpcpm_view' => 1 ) ), array( 'wpcpm_students_show' => 'registered' ) );
parse_str( (string) parse_url( WPCPM_Students_View::queue_url( 'pending', array( 'admin' => 'none', 'country' => 'none' ) ), PHP_URL_QUERY ), $asked );
ck( 'nobody assigned, and no country, are said the same way', array( $asked['wpcpm_students_admin'] ?? '', $asked['wpcpm_students_country'] ?? '' ), array( 'none', 'none' ) );
$nobody = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_admin' => 'none' ) );
$held   = array();
foreach ( WPCPM_Institution_Talks_View::facts() as $school => $facts ) {
	if ( 0 === WPCPM_Institution_Talks_View::assignee_of( $facts ) ) { $held[] = $school; }
}
$expect = array();
foreach ( $base_students as $one ) {
	if ( '' === trim( $one['institution'] ) || in_array( trim( $one['institution'] ), $held, true ) ) { $expect[] = $one['key']; }
}
sort( $expect );
$got = array_column( held_rows( 'all', '', array( 'admin' => 'none' ) ), 'key' );
sort( $got );
ck( 'Not assigned holds the students of the schools nobody is assigned to, and those of no school, and is a choice of the field', array( $got, count( $expect ) > 0, 1 === preg_match( '#<option value="none"[^>]*selected[^>]*>Not assigned</option>#', $nobody ) ), array( $expect, true, true ) );

echo "\n=== Waiting since, at Pending graduation (1.123.137) ===\n";
if ( ! class_exists( 'WPCPM_Students_Sync' ) ) {
	class WPCPM_Students_Sync { const META_PENDING = 'wpcpm_student_pending_since'; }
}
$GLOBALS['umeta'] = array(
	41 => array( WPCPM_Students_Sync::META_PENDING => array( 'at' => strtotime( '2026-12-10 09:00:00 UTC' ), 'before' => false ) ),
	42 => array( WPCPM_Students_Sync::META_PENDING => array( 'at' => strtotime( '2026-11-14 09:00:00 UTC' ), 'before' => true ) ),
);
keep_list(
	array(
		student( 41, 'Student Ada', 'pending', array( 'user_id' => 41 ) ),
		student( 42, 'Student Bob', 'pending', array( 'user_id' => 42 ) ),
		student( 43, 'Student Cid', 'pending', array( 'user_id' => 43 ) ),
		student( 44, 'Student Dan', 'active' ),
	),
	$base_mentors
);
$plain  = draw( array( 'wpcpm_students_show' => 'pending' ) );
$oldest = draw( array( 'wpcpm_students_show' => 'pending', 'wpcpm_students_sort' => 'waiting', 'wpcpm_students_dir' => 'asc' ) );
$newest = draw( array( 'wpcpm_students_show' => 'pending', 'wpcpm_students_sort' => 'waiting', 'wpcpm_students_dir' => 'desc' ) );
$all    = draw( array( 'wpcpm_students_show' => 'all', 'wpcpm_students_sort' => 'waiting' ) );
ck( 'the column is there at Pending graduation, a heading that sorts, and in Sort by; at no other filter', array( isset( headings_of( $plain )['Waiting since'] ), ( false !== strpos( $plain, 'value="waiting' ) ), isset( headings_of( $all )['Waiting since'] ), ( false !== strpos( $all, 'value="waiting' ) ) ), array( true, true, false, false ) );
ck( 'the day each has waited since; Before the day of the first look for one already waiting then; Not recorded for none', array( ( false !== strpos( $oldest, 'Before' ) ) && ( false !== strpos( $oldest, '14' ) ), 1 === preg_match( '#Student Cid.*?Not recorded.*?</tr>#s', $oldest ) ), array( true, true ) );
ck( 'the longest waiting first, or last; one with no day comes last both ways', array( first_words( $oldest ), first_words( $newest ) ), array( array( 'Student Bob', 'Student Ada', 'Student Cid' ), array( 'Student Ada', 'Student Bob', 'Student Cid' ) ) );
ck( 'at another filter that sort is none: the list is as it opens, by name', first_words( $all ), array( 'Student Ada', 'Student Bob', 'Student Cid', 'Student Dan' ) );
$GLOBALS['umeta'] = array();
keep_list( $base_students, $base_mentors );

echo "\n" . ( $fail ? "$fail of $total checks FAILED" : "all $total checks passed" ) . "\n";
exit( $fail ? 1 : 0 );
