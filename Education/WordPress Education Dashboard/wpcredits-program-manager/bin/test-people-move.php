<?php
/**
 * The import's read and plan (Students and mentors off Airtable, release 1, task A21): `wp wpcredits people_import`
 * reads what the fill does not carry, plans it, saves a read outside every repository and outside the site, and
 * plans from a saved read on a rehearsal copy (design 3.6, 7, 7.3, 7.4 and 14.4).
 *
 * What is pinned here and why:
 *
 * - **The public face** is 4.12's for the parts of tasks A21 and A22: `ready()`, `read()`, `read_file()`, `save()`,
 *   `plan()` and `summary()`, `FRESH` and `VERSION` (A21); `may_write()`, `apply()`, `command()` and `META_IMPORTED`
 *   (A22), read by reflection. `archive()`, `LESSONS_TABLE`, `SNAPSHOTS_TABLE` and `PART_BYTES` are task A23's.
 * - **Task A22** (after A21's checks): `may_write()` and `apply()` refuse on a live-like site and write nothing; on a
 *   local copy `apply()` writes each planned application once, at selected, dated by its row, actor 0, its answers
 *   through the application form's cleaner, the record ID in the import's own key and nothing in the activation's;
 *   a second run ends where one run ends, the applications found by the import key, then by the record the
 *   consent evidence names, then by the address, each compared exactly. Three stopped runs are finished by the
 *   next: one stopped after `store()` and before the key (the key refused stands in for it), one stopped after the
 *   key and before `decide()`, and one stopped part way through its rows. A stop inside `store()` itself, before
 *   the evidence is written, is not covered here: the 9 December rehearsal looks for it. Mentor activation on
 *   refuses on a copy too; a link name unread stops a write run. `--since-last` plans the rows
 *   changed since the last write run alone; `--files` counts on a dry run and lists and fetches on a write run;
 *   `command()` stops a write run without `--yes`, pipes `--save=-`, refuses every option release 1 does not have,
 *   and prints counts only. The suite's post and option stand-ins keep what is written, so a second run reads it.
 * - **Task A23** (at the end): `archive()` and `--archive`. Refused inside a git work tree, WordPress, the content
 *   folder, the web root above it and the uploads (a layout like the live host's), at a link, over any file of an
 *   archive already there, and with no fresh schema; every file its owner's alone or the archive stops, the manifest
 *   last. From a stand-in base of three Lessons pages and the other tables, built here from the fixtures' names:
 *   every document's rows; no `HELD` column, no free text of Feedback or Lessons by type, no certificate code, no
 *   password, form link or lookup of held text asked or kept; attachments without bytes or links; the manifest's
 *   counts, repairs, sha256 and sizes matching the files; parts above a small `part_bytes`; `--archive=-` one
 *   document on standard output and no file anywhere; the options refused beside it; counts only; nothing on the site.
 * - **`ready()`** refuses a write run whose last complete fill is 31 minutes old, takes one 29 minutes old, and
 *   takes a saved read of any age on a `local` copy. The fill's runs are the real `WPCPM_People_Fill::runs()`,
 *   read from its option, seeded here as strings, as `get_option()` answers. A dry run asks nothing: `read()`,
 *   `save()`, `read_file()`, `plan()` and `summary()` never read the fill's runs.
 * - **`read()`** reads Students, Students Reports, Feedback and Mentors to the last page, naming the fill's columns
 *   and the Mentors application columns, which this suite pins against the refreshed `mentors-table-fields.json`.
 *   No request names a `HELD` column or a certificate code column, no record comment is read, and a cell the client
 *   gives that was not asked for never reaches the read.
 * - **Item 167:** `save()` makes its file exclusively, as the archive does, and refuses a name already there (a hard
 *   link among them) and a file it cannot make private; on a site that is not a copy (the environment and the
 *   constant WP_ENVIRONMENT_TYPE both local or development; two child runs of this file define no constant, or
 *   another) `--save` and `--archive` take `-` only; an attachment ID strips its item wherever it sits; a lookup or
 *   rollup of a held column is not archived. Since the wave's review: nor one that names no source, a formula over a
 *   held column or with no list of what it reads, a rollup whose formula reads a held column, or anything derived
 *   from those, however long the chain; a short write or a failed close leaves no file; on a copy the refusals of a
 *   file from its path alone come before Airtable is read.
 * - **`save()`** refuses a folder inside a git work tree, inside the plugin's folder and inside WordPress's, with the
 *   institutions' codes, and writes mode 0600; `read_file()` of what it wrote answers the same read, marked saved.
 * - **`plan()`**: three Vetted - positive rows, one whose address has an application, plan two applications and one
 *   `application_exists`; Declined, Needs more information, Dropped out and the row with no status plan four
 *   archived mentors; Active and Inactive rows plan nothing (the fill carries them).
 * - **`summary()`** prints counts only: no name, address or record ID in any line.
 * - **`WPCPM_Institutions_Move::expanded()` and `::in_repository_or_site()`** are public (plan 4.14).
 * - **Nothing leaves and nothing is written:** no email, no Airtable write, no account or role changed, no option,
 *   post or meta written by any of these methods.
 *
 * Every row here is invented: Mentor A to Mentor H, Student A and Student B, addresses at example.org. The saved
 * reads go in this run's own temporary folder, and each file and folder in it is removed by its name at the end.
 *
 * Run from the plugin root:  php bin/test-people-move.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// The child run of the import's second guard (section 11, item 54): this file again, with
// WPCPM_PEOPLE_MOVE_SMUGGLE set, loads the import beside a stand-in fill whose read_fields() answers a held
// column and a certificate code column, which the real one never does, prints what columns_asked() makes of
// it and stops. Nothing else of the suite runs, and nothing is written. Its WP_Error and __() are this file's own,
// declared below, as PHP declares a file's top-level classes and functions before it runs a line.
if ( false !== getenv( 'WPCPM_PEOPLE_MOVE_SMUGGLE' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );

	/** The stand-in: one plain column per table in COLUMNS, one held column per table, the real CODE_PREFIX. */
	class WPCPM_People_Fill {
		const CODE_PREFIX = 'certificate code (';
		const COLUMNS     = array(
			'students' => array( 'name' => 'Column in COLUMNS' ),
			'reports'  => array( 'name' => 'Column in COLUMNS' ),
			'feedback' => array( 'name' => 'Column in COLUMNS' ),
			'mentors'  => array( 'name' => 'Column in COLUMNS' ),
		);
		const HELD        = array(
			'students' => array( 'Held column' ),
			'reports'  => array( 'Held column' ),
			'feedback' => array( 'Held column' ),
			'mentors'  => array( 'Held column' ),
		);

		/** Each table's list with a held column and a code column in it; `held_only` leaves Students those alone. */
		public static function read_fields( $table ) {
			if ( 'held_only' === getenv( 'WPCPM_PEOPLE_MOVE_SMUGGLE' ) && 'students' === $table ) {
				return array( 'Held column', '  Certificate Code (Smuggled Track)' );
			}

			return array( 'Shared column of ' . $table, 'Held column', '  Certificate Code (Smuggled Track)', 'Shared column of ' . $table );
		}
	}

	// No live track, and the real files class: what the import read itself for Students Reports before item 54.
	$GLOBALS['tracks'] = array();
	require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-people-files.php';
	require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-people-move.php';

	$smuggle_asked = new ReflectionMethod( 'WPCPM_People_Move', 'columns_asked' );
	if ( PHP_VERSION_ID < 80100 ) {
		$smuggle_asked->setAccessible( true );
	}
	$smuggle_result = $smuggle_asked->invoke( null, WPCPM_People_Fill::COLUMNS );
	echo 'ASKED ' . json_encode( $smuggle_result instanceof WP_Error ? array( 'error' => $smuggle_result->code ) : $smuggle_result ) . "\n";
	exit( 0 );
}

// This run's folder: WordPress's stand-in folder is inside it, so a save into the site can be tried apart from a
// save into the plugin (the repository) and into another git work tree.
$GLOBALS['tmp'] = rtrim( sys_get_temp_dir(), '/' ) . '/wpcpm-test-people-move-' . getmypid() . '/';

// And a layout like the live host's: the content folder in a web root of its own, apart from core, and the uploads
// in a folder of their own.
foreach ( array( '', 'wp/', 'repo/', 'repo/.git/', 'repo/exports/', 'htdocs/', 'htdocs/wp-content/', 'media/', 'media/uploads/' ) as $folder ) {
	if ( ! is_dir( $GLOBALS['tmp'] . $folder ) ) {
		mkdir( $GLOBALS['tmp'] . $folder, 0700, true );
	}
}

/** Every file and folder this run may leave, each removed by its own name. */
function people_move_cleanup() {
	$tmp = $GLOBALS['tmp'];

	// The links first, each removed as a link and never followed.
	foreach ( array( 'linked', 'link.json' ) as $link ) {
		if ( is_link( $tmp . $link ) ) {
			unlink( $tmp . $link );
		}
	}

	foreach ( array( 'archive-child.json', 'hard.json', 'existing-two.json', 'read.json', 'old.json', 'zero.json', 'other.json', 'elsewhere.json', 'rel.json', 'existing.json', 'wp/read.json', 'repo/exports/read.json', 'repo/exports/linked.json' ) as $file ) {
		if ( is_file( $tmp . $file ) && ! is_link( $tmp . $file ) ) {
			unlink( $tmp . $file );
		}
	}

	// The archive's own folders: only the files the archive writes, each a .json file directly inside them.
	// An archive a refused path must never have taken: removed by name pattern, should a mutation let one through.
	foreach ( array( 'wp/', 'repo/exports/', 'htdocs/', 'htdocs/wp-content/', 'media/uploads/' ) as $folder ) {
		foreach ( is_dir( $tmp . $folder ) ? array_merge( (array) glob( $tmp . $folder . 'archive*.json' ), (array) glob( $tmp . $folder . 'read.json' ) ) : array() as $file ) {
			if ( is_file( $file ) && ! is_link( $file ) ) {
				unlink( $file );
			}
		}
	}

	foreach ( array( 'archive/', 'parts/', 'part2/', 'cli/', 'pipe/', 'exists/', 'chmod/', 'order/', 'tutors/' ) as $folder ) {
		foreach ( is_dir( $tmp . $folder ) ? (array) glob( $tmp . $folder . '*.json' ) : array() as $file ) {
			// A link a check planted is removed as a link, never followed.
			if ( is_link( $file ) || is_file( $file ) ) {
				unlink( $file );
			}
		}
		if ( is_dir( $tmp . $folder ) ) {
			rmdir( $tmp . $folder );
		}
	}

	foreach ( array( 'repo/exports/', 'repo/.git/', 'repo/', 'wp/', 'htdocs/wp-content/', 'htdocs/', 'media/uploads/', 'media/', '' ) as $folder ) {
		if ( is_dir( $tmp . $folder ) ) {
			rmdir( $tmp . $folder );
		}
	}
}
register_shutdown_function( 'people_move_cleanup' );

define( 'ABSPATH', $GLOBALS['tmp'] . 'wp/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WP_CONTENT_DIR', $GLOBALS['tmp'] . 'htdocs/wp-content' );

// A copy is told from the live site by the constant WP_ENVIRONMENT_TYPE itself (item 167): this run defines it as
// `local`, so a check that sets the environment's answer (`$GLOBALS['env']`) to `local` or `development` is on a copy,
// and one that sets `production` is not. A constant cannot be taken back once defined, so the two runs with another
// constant are child runs of this file (WPCPM_PEOPLE_MOVE_CONSTANT: `none` defines none, any other value defines it as
// that value); each answers what the import makes of a site whose environment answers development, and stops.
if ( false === getenv( 'WPCPM_PEOPLE_MOVE_CONSTANT' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', 'local' );
} elseif ( 'none' !== getenv( 'WPCPM_PEOPLE_MOVE_CONSTANT' ) ) {
	define( 'WP_ENVIRONMENT_TYPE', (string) getenv( 'WPCPM_PEOPLE_MOVE_CONSTANT' ) );
}

/** The uploads folder, as core answers it, in a folder of its own; never made here. */
function wp_upload_dir( $time = null, $create_dir = true, $refresh_cache = false ) {
	return array( 'basedir' => $GLOBALS['tmp'] . 'media/uploads', 'error' => false );
}

$GLOBALS['opts']        = array();
$GLOBALS['opts_read']   = array();
$GLOBALS['writes']      = array();
$GLOBALS['posts']       = array();
$GLOBALS['pmeta']       = array();
$GLOBALS['post_asks']   = array();
$GLOBALS['mails']       = array();
$GLOBALS['remote']      = array();
$GLOBALS['env']         = 'production';
$GLOBALS['tables']      = array();
$GLOBALS['fixture_dir'] = __DIR__ . '/fixtures/';
$GLOBALS['transients']  = array();
$GLOBALS['schema_asks'] = array();
$GLOBALS['schema_ok']   = true;
$GLOBALS['pmeta_rows']  = array();
$GLOBALS['autoload']    = array();
$GLOBALS['insert_fails'] = null;
$GLOBALS['meta_refuses'] = '';
$GLOBALS['no_client']    = false;
$GLOBALS['temp_asks']   = 0;
$GLOBALS['cli']         = array();

// Two live tracks and one row with no key, which is no live track. Their questions overlap COLUMNS once, hold a
// screenshot column the files class names too, and one certificate code column that the read must never ask for.
$GLOBALS['tracks']       = array(
	'Track A status' => array( 'key' => '150h' ),
	'Track B status' => array( 'key' => 'dev' ),
	'Draft status'   => array( 'label' => 'No key' ),
);
$GLOBALS['track_fields'] = array(
	'150h'  => array(
		'Question one of track A' => array(),
		'Slack Name'              => array(),
		'Practical: Style Book - Screenshot' => array(),
	),
	'dev'   => array(
		'Question one of track B'        => array(),
		'Question two of track B'        => array(),
		'CERTIFICATE CODE (Track B)'     => array(),
	),
	'draft' => array( 'A question of no live track' => array() ),
);

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = null ) {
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
	public function get_error_data() {
		return $this->data;
	}
}

class WP_Post {
	public $ID;
	public $post_type;
	public $post_status;
	public $post_author = 0;
	public $post_title = '';
	public $post_date = '';
	public function __construct( array $a ) {
		foreach ( $a as $k => $v ) {
			$this->$k = $v;
		}
	}
}

/** An account: a role change is recorded, and none is expected. */
class WP_User {
	public $ID = 0;
	public function set_role( $role ) {
		$GLOBALS['writes'][] = array( 'set_role', $role );
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function __( $text, $domain = null ) {
	return $text;
}
function _n( $single, $plural, $number, $domain = null ) {
	return 1 === (int) $number ? $single : $plural;
}
function number_format_i18n( $number, $decimals = 0 ) {
	return number_format( (float) $number, $decimals );
}
function wp_json_encode( $data, $flags = 0, $depth = 512 ) {
	return json_encode( $data, $flags, $depth );
}
function wp_hash( $data, $scheme = 'auth' ) {
	return hash_hmac( 'md5', (string) $data, 'people-move-suite-salt' );
}
/** The site's environment, as a check sets it: a live-like site unless it says `local`. */
function wp_get_environment_type() {
	return $GLOBALS['env'];
}

// Options: every read is recorded by its name; scalars come back as strings, as get_option() answers them. A write
// is recorded with its autoload and kept, so a later read answers it.
function get_option( $key, $default = false ) {
	$GLOBALS['opts_read'][] = $key;
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['writes'][]       = array( 'update_option', $key );
	$GLOBALS['autoload'][ $key ] = $autoload;
	$GLOBALS['opts'][ $key ]     = $value;
	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) {
	$GLOBALS['writes'][]         = array( 'add_option', $key );
	$GLOBALS['autoload'][ $key ] = $autoload;
	$GLOBALS['opts'][ $key ]     = $value;
	return true;
}
function delete_option( $key ) {
	$GLOBALS['writes'][] = array( 'delete_option', $key );
	return true;
}
// Transients: the client's own schema cache is the one key a read may write; every write is recorded.
function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['writes'][]            = array( 'set_transient', $key );
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}
function get_transient( $key ) {
	return isset( $GLOBALS['transients'][ $key ] ) ? $GLOBALS['transients'][ $key ] : false;
}
function delete_transient( $key ) {
	$GLOBALS['writes'][] = array( 'delete_transient', $key );
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

// Posts and their meta: the reads answer the seeded rows, every write is recorded, and none is expected.
function get_posts( $args = array() ) {
	$GLOBALS['post_asks'][] = $args;
	$out                    = array();

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( isset( $args['post_status'] ) && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) ) {
			$have = isset( $GLOBALS['pmeta'][ $id ][ $args['meta_key'] ] ) ? (string) $GLOBALS['pmeta'][ $id ][ $args['meta_key'] ] : '';
			if ( '' === $have || ! isset( $args['meta_value'] ) || (string) $args['meta_value'] !== $have ) {
				continue;
			}
		}
		$out[] = isset( $args['fields'] ) && 'ids' === $args['fields'] ? $id : $post;
		if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 && count( $out ) >= (int) $args['numberposts'] ) {
			break;
		}
	}

	return $out;
}
// A scalar comes back as a string and an array as itself, as get_post_meta() answers them. A key written with
// add_post_meta() holds several rows, answered as a list when `$single` is false.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( ! $single ) {
		if ( isset( $GLOBALS['pmeta_rows'][ (int) $id ][ $key ] ) ) {
			return $GLOBALS['pmeta_rows'][ (int) $id ][ $key ];
		}
		return isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? array( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) : array();
	}
	if ( ! isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return '';
	}
	$value = $GLOBALS['pmeta'][ (int) $id ][ $key ];
	return is_array( $value ) ? $value : (string) $value;
}
function get_post( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}
// As core's: the characters an address may not hold are taken out of each part, and no "@" leaves nothing.
function sanitize_email( $email ) {
	$email = trim( (string) $email );
	if ( false === strpos( $email, '@' ) ) {
		return '';
	}
	list( $local, $domain ) = explode( '@', $email, 2 );
	$local                  = preg_replace( '/[^a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]/', '', $local );
	$domain                 = preg_replace( '/[^a-z0-9\-\.]/i', '', $domain );
	return '' === $local || '' === $domain ? '' : $local . '@' . $domain;
}
function is_email( $email ) {
	return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}
/** The report form's questions per track, as the compiled tracks give them through the filter. */
function apply_filters( $hook, $value, ...$args ) {
	if ( 'wpcpm_report_form_fields' === $hook ) {
		return isset( $GLOBALS['track_fields'][ $args[0] ] ) ? $GLOBALS['track_fields'][ $args[0] ] : array();
	}
	return $value;
}
// A post written is kept, under the next ID from 100; `insert_fails` refuses the inserts after that many more, as a
// run stopped part way would leave the rest unwritten.
function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = array( 'wp_insert_post' );
	if ( null !== $GLOBALS['insert_fails'] ) {
		if ( $GLOBALS['insert_fails'] <= 0 ) {
			return $wp_error ? new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ) : 0;
		}
		--$GLOBALS['insert_fails'];
	}
	$id                      = max( 99, max( array_merge( array( 0 ), array_keys( $GLOBALS['posts'] ) ) ) ) + 1;
	$GLOBALS['posts'][ $id ] = new WP_Post(
		array(
			'ID'          => $id,
			'post_type'   => $postarr['post_type'],
			'post_status' => $postarr['post_status'],
			'post_author' => $postarr['post_author'],
			'post_title'  => $postarr['post_title'],
			'post_date'   => '2026-11-27 10:00:00',
		)
	);
	return $id;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$GLOBALS['writes'][] = array( 'wp_update_post' );
	return 0;
}
// `meta_refuses` names a key whose write the database refuses: nothing is kept, and false is answered.
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['writes'][] = array( 'update_post_meta', $key );
	if ( $key === $GLOBALS['meta_refuses'] ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $value;
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['writes'][]                         = array( 'add_post_meta', $key );
	$GLOBALS['pmeta_rows'][ (int) $id ][ $key ][] = $value;
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['writes'][] = array( 'delete_post_meta', $key );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['pmeta_rows'][ (int) $id ][ $key ] );
	return true;
}
function wp_slash( $value ) {
	return $value;
}
function wp_unslash( $value ) {
	return $value;
}
function absint( $value ) {
	return abs( (int) $value );
}
function esc_url( $url, $protocols = null ) {
	return (string) $url;
}
function esc_url_raw( $url, $protocols = null ) {
	return (string) $url;
}
function wp_date( $format, $timestamp = null, $timezone = null ) {
	return gmdate( $format, null === $timestamp ? time() : (int) $timestamp );
}
/** The site's temporary folder: each ask is counted, since the files class asks it once per fetch_listed(). */
function get_temp_dir() {
	++$GLOBALS['temp_asks'];
	return $GLOBALS['tmp'];
}
function wp_delete_file( $path ) {
	$GLOBALS['writes'][] = array( 'wp_delete_file' );
}
function wp_delete_post( $id, $force = false ) {
	$GLOBALS['writes'][] = array( 'wp_delete_post' );
	return false;
}
function wp_trash_post( $id ) {
	$GLOBALS['writes'][] = array( 'wp_trash_post' );
	return false;
}

// Accounts and roles: each change is recorded, and none is expected.
function wp_insert_user( $data ) {
	$GLOBALS['writes'][] = array( 'wp_insert_user' );
	return 0;
}
function wp_update_user( $data ) {
	$GLOBALS['writes'][] = array( 'wp_update_user' );
	return 0;
}
function add_role( $role, $name, $caps = array() ) {
	$GLOBALS['writes'][] = array( 'add_role', $role );
	return null;
}
function remove_role( $role ) {
	$GLOBALS['writes'][] = array( 'remove_role', $role );
}
function update_user_meta( $id, $key, $value ) {
	$GLOBALS['writes'][] = array( 'update_user_meta', $key );
	return true;
}
function delete_user_meta( $id, $key, $value = '' ) {
	$GLOBALS['writes'][] = array( 'delete_user_meta', $key );
	return true;
}

// Nothing leaves: the mail capture stays empty, and no outside request is made.
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );
	return true;
}
// The one answer a suite gives: the base's schema, read by the client's real fetch_schema() under its real
// cached_schema(), and recorded apart. Every other request is refused and recorded.
function wp_remote_request( $url, $args = array() ) {
	if ( false !== strpos( (string) $url, '/meta/bases/' ) ) {
		$GLOBALS['schema_asks'][] = $url;
		if ( empty( $GLOBALS['schema_ok'] ) ) {
			return array(
				'response' => array( 'code' => 403 ),
				'body'     => '{"error":{"type":"INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND"}}',
			);
		}
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $GLOBALS['schema_tables'] ),
		);
	}
	$GLOBALS['remote'][] = $url;
	return new WP_Error( 'blocked', 'No request leaves a suite.' );
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
}
function wp_remote_retrieve_header( $response, $header ) {
	return '';
}
function wp_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}
function wp_remote_post( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}
function wp_safe_remote_get( $url, $args = array() ) {
	return wp_remote_request( $url, $args );
}

/**
 * The settings, stood in whole: the four tables' IDs, from the refreshed fixtures, and any other value a check
 * sets beside them (`mentor_activation_enabled`). `get()` is what a new client is made from: a check that must see
 * no client made sets `no_client`, and then `get()` stops the run.
 */
class WPCPM_Settings {
	public static function get_value( $key, $default = null ) {
		return array_key_exists( $key, $GLOBALS['tables'] ) ? $GLOBALS['tables'][ $key ] : $default;
	}
	public static function get() {
		if ( ! empty( $GLOBALS['no_client'] ) ) {
			throw new People_Move_CLI_Stop( 'A client was made.' );
		}
		return array();
	}
}

/** The tracks, stood in whole: the compiled rows below, and live() as the real class reads them (a row with a key). */
class WPCPM_Tracks {
	public static function live() {
		return array_filter(
			$GLOBALS['tracks'],
			static function ( $row ) {
				return is_array( $row ) && isset( $row['key'] );
			}
		);
	}
}

/** The site's countries, stood in whole: record ID => name, as `options()` answers them. */
class WPCPM_Countries {
	public static function options() {
		return array(
			'recCOUNTRYSITE001' => 'Germany',
			'recCOUNTRYSITE002' => 'Poland',
		);
	}
}

/** The site's contribution teams, stood in whole: record ID => name, as `options()` answers them. */
class WPCPM_Contribution_Teams {
	public static function options() {
		return array(
			'recTEAMSITE000001' => 'Core',
			'recTEAMSITE000002' => 'Polyglots',
			'recTEAMSITE000003' => 'Training',
		);
	}
}

/** What stops a command: `WP_CLI::error()` does, as the real one exits. */
class People_Move_CLI_Stop extends Exception {}

/** WP-CLI, stood in: each line is recorded with its kind, and an error stops the command. */
class WP_CLI {
	public static function log( $text ) {
		$GLOBALS['cli'][] = array( 'log', (string) $text );
	}
	public static function success( $text ) {
		$GLOBALS['cli'][] = array( 'success', (string) $text );
	}
	public static function warning( $text ) {
		$GLOBALS['cli'][] = array( 'warning', (string) $text );
	}
	public static function error( $text ) {
		$GLOBALS['cli'][] = array( 'error', (string) $text );
		throw new People_Move_CLI_Stop( (string) $text );
	}
	public static function confirm( $text, $assoc_args = array() ) {
		$GLOBALS['cli'][] = array( 'confirm', (string) $text );
		throw new People_Move_CLI_Stop( 'A confirm question would wait for a person.' );
	}
}

/** Reads one refreshed fixture whole. */
function fixture( $name ) {
	return json_decode( (string) file_get_contents( $GLOBALS['fixture_dir'] . $name ), true );
}

$students_fixture = fixture( 'students-table-fields.json' );
$reports_fixture  = fixture( 'reports-table-fields.json' );
$feedback_fixture = fixture( 'feedback-table-fields.json' );
$mentors_fixture  = fixture( 'mentors-table-fields.json' );

$GLOBALS['tables'] = array(
	'students_table' => $students_fixture['students_table'],
	'reports_table'  => $reports_fixture['table'],
	'feedback_table' => $feedback_fixture['feedback_table'],
	'mentors_table'  => $mentors_fixture['mentors_table'],
);

// The base's schema as the metadata API answers it: the Mentors table's two link columns, and their tables.
$GLOBALS['schema_tables'] = array(
	'tables' => array(
		array(
			'id'             => $GLOBALS['tables']['mentors_table'],
			'name'           => 'Mentors',
			'primaryFieldId' => 'fldNAME0000000001',
			'fields'         => array(
				array( 'id' => 'fldNAME0000000001', 'name' => 'Full Name', 'type' => 'singleLineText' ),
				array( 'id' => 'fldLANG0000000001', 'name' => 'Languages', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblLANGUAGES00000' ) ),
				array( 'id' => 'fldCTRY0000000001', 'name' => 'Country', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblCOUNTRIES00000' ) ),
			),
		),
		array(
			'id'             => 'tblLANGUAGES00000',
			'name'           => 'Languages',
			'primaryFieldId' => 'fldLNAM0000000001',
			'fields'         => array( array( 'id' => 'fldLNAM0000000001', 'name' => 'Language', 'type' => 'singleLineText' ) ),
		),
		array(
			'id'             => 'tblCOUNTRIES00000',
			'name'           => 'Countries',
			'primaryFieldId' => 'fldCNAM0000000001',
			'fields'         => array( array( 'id' => 'fldCNAM0000000001', 'name' => 'Name', 'type' => 'singleLineText' ) ),
		),
	),
);

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-move.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';
// The application form's own cleaner, through which every imported answer goes (plan item 57), and what it calls.
require_once __DIR__ . '/stubs/cleaners.php';
require_once __DIR__ . '/stubs/specialchars.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php';

if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';
}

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

/** A refusal as its code and sentence, or what came instead. */
function said( $result ) {
	return is_wp_error( $result ) ? array( $result->get_error_code(), $result->get_error_message() ) : $result;
}

// A clock that never waits: the client's pacing and backoff count on it, and nothing sleeps.
WPCPM_Airtable::for_tests(
	static function () {
		return 1764000000.0;
	},
	static function ( $seconds ) {},
	static function () {
		return false;
	}
);

if ( ! class_exists( 'WPCPM_People_Move' ) ) {
	ck( 'the import\'s class exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

/**
 * The client, stood in: it serves each table's rows in pages of two from the base below, through the real
 * `fetch_all()`, and records every ask. It also serves cells nobody asked for (a Notes cell, an accessibility
 * need, a certificate code), as a careless client would, so the read's own filter is tried. A comment read and
 * every write are recorded, and none is expected.
 */
class Move_Client extends WPCPM_Airtable {
	public $asked = array();
	public $other = array();
	public function __construct() {
		parent::__construct( array( 'api_token' => 'patTEST', 'base_id' => 'appTEST' ) );
	}
	public function fetch_page( $table, array $args = array() ) {
		$this->asked[] = array(
			'table'  => $table,
			'fields' => isset( $args['fields'] ) ? $args['fields'] : array(),
			'offset' => isset( $args['offset'] ) ? (string) $args['offset'] : '',
		);
		$rows          = isset( $GLOBALS['base'][ $table ] ) ? $GLOBALS['base'][ $table ] : array();
		$at            = isset( $args['offset'] ) && '' !== (string) $args['offset'] ? (int) substr( (string) $args['offset'], 4 ) : 0;
		$page          = array_slice( $rows, $at, 2 );

		return array(
			'records' => $page,
			'offset'  => $at + 2 < count( $rows ) ? 'page' . ( $at + 2 ) : null,
		);
	}
	public function fetch_comments( $table, $record_id ) {
		$this->other[] = array( 'comments', $table, $record_id );
		return array();
	}
	public function get_record( $table, $record_id ) {
		$this->other[] = array( 'get_record', $table, $record_id );
		return new WP_Error( 'no', 'no' );
	}
	public function create_records( $table, array $records ) {
		$this->other[] = array( 'create', $table );
		return new WP_Error( 'no', 'no' );
	}
	public function update_records( $table, array $records ) {
		$this->other[] = array( 'update', $table );
		return new WP_Error( 'no', 'no' );
	}
	public function delete_records( $table, array $ids ) {
		$this->other[] = array( 'delete', $table );
		return new WP_Error( 'no', 'no' );
	}
}

/** One Airtable record, as the client answers it. */
function record( $id, $created, array $fields ) {
	return array(
		'id'          => $id,
		'createdTime' => $created,
		'fields'      => $fields,
	);
}

$apostrophe = "Anything else you\u{2019}d like us to know?";

// Mentor A's address has an application on the site, typed in another case there.
$mentors = array(
	record( 'recMENT000000000A', '2025-09-01T08:00:00.000Z', array( 'Full Name' => 'Mentor A', 'Email' => 'mentor.a@example.org', 'Status' => 'Vetted - positive', 'Notes' => 'Held: never read.' ) ),
	record(
		'recMENT000000000B',
		'2025-09-02T09:30:00.000Z',
		array(
			'Full Name'                                    => 'Mentor B',
			'Email'                                        => ' Mentor.B@Example.org ',
			'WordPress profile'                            => 'https://profiles.wordpress.org/mentor-two/',
			'Status'                                       => 'Vetted - positive',
			'Country'                                      => array( 'recCTRY00000000PL' ),
			'Languages'                                    => array( 'recLANG00000000EN', 'recLANG00000000PL' ),
			'Contribution Area - Expertise'                => array( 'Core', 'Polyglots' ),
			'Available hours per week'                     => 2.5,
			'Sponsored'                                    => 'No',
			'Wants to be in the looking for sponsors list' => 'Yes',
			'Teacher from a participating institution?'    => 'No',
			$apostrophe                                    => 'A free-text answer, kept with the application.',
			'GPL & Trademark'                              => true,
			'Privacy Policy Compliance'                    => true,
		)
	),
	record( 'recMENT000000000C', '2025-09-03T10:00:00.000Z', array( 'Full Name' => 'Mentor C', 'Email' => 'mentor.c@example.org', 'Status' => 'Vetted - positive', 'Sponsor company' => 'Company A' ) ),
	record( 'recMENT000000000D', '2025-09-04T10:00:00.000Z', array( 'Full Name' => 'Mentor D', 'Email' => 'mentor.d@example.org', 'Status' => 'Declined' ) ),
	record( 'recMENT000000000E', '2025-09-05T10:00:00.000Z', array( 'Full Name' => 'Mentor E', 'Email' => 'mentor.e@example.org', 'Status' => 'Needs more information' ) ),
	record( 'recMENT000000000F', '2025-09-06T10:00:00.000Z', array( 'Full Name' => 'Mentor F', 'Email' => 'mentor.f@example.org', 'Status' => 'Dropped out' ) ),
	record( 'recMENT000000000G', '2025-09-07T10:00:00.000Z', array( 'Full Name' => 'Mentor G', 'Email' => 'mentor.g@example.org', 'Status' => 'Active' ) ),
	record( 'recMENT000000000H', '2025-09-08T10:00:00.000Z', array( 'Full Name' => 'Mentor H', 'Email' => 'mentor.h@example.org', 'Status' => 'Inactive' ) ),
	// The row with no status, and no name either.
	record( 'recMENT00000000NS', '2025-09-09T10:00:00.000Z', array( 'Email' => 'mentor.none@example.org' ) ),
);

$GLOBALS['base'] = array(
	$GLOBALS['tables']['students_table'] => array(
		record( 'recSTUD00000000A1', '2026-02-01T08:00:00.000Z', array( 'Full Name' => 'Student A', 'Email' => 'student.a@example.org', 'Status' => 'Active', 'Accessibility needs' => 'Held: never read.', 'Notes' => 'Held: never read.' ) ),
		record( 'recSTUD00000000B1', '2026-02-02T08:00:00.000Z', array( 'Full Name' => 'Student B', 'Email' => 'student.b@example.org', 'Status' => 'Dropped out', 'Total hours' => 12.5 ) ),
		record( 'recSTUD00000000C1', '2026-02-03T08:00:00.000Z', array( 'Full Name' => 'Student C', 'Email' => 'student.c@example.org' ) ),
	),
	$GLOBALS['tables']['reports_table']  => array(
		record(
			'recREPO00000000A1',
			'2026-02-01T09:00:00.000Z',
			array(
				'Name'                                 => 'Student A',
				'Email'                                => 'student.a@example.org',
				'Hours'                                => 40,
				'Certificate code (Institution track)' => 'never-read',
				'CERTIFICATE CODE (Track B)'           => 'never-read',
				'Question one of track A'              => 'An answer of track A.',
				// A screenshot question of a track: no file column, so only its shape says it is an attachment.
				'Question two of track B'              => array(
					array(
						'id'         => 'attQUESTIONB00001',
						'url'        => 'https://v5.airtableusercontent.example.org/question-b.png',
						'filename'   => 'question-b.png',
						'size'       => 1024,
						'type'       => 'image/png',
						'thumbnails' => array( 'large' => array( 'url' => 'https://v5.airtableusercontent.example.org/large.png' ) ),
					),
				),
				'Practical: Style Book - Screenshot'   => array(
					array(
						'id'         => 'attSTYLEBOOK00001',
						'url'        => 'https://v5.airtableusercontent.example.org/style-book.png',
						'filename'   => 'style-book.png',
						'size'       => 2048,
						'type'       => 'image/png',
						'width'      => 800,
						'thumbnails' => array( 'small' => array( 'url' => 'https://v5.airtableusercontent.example.org/small.png' ) ),
					),
				),
			)
		),
	),
	$GLOBALS['tables']['feedback_table'] => array(
		record(
			'recFEED00000000A1',
			'2026-03-01T09:00:00.000Z',
			array(
				'Email'  => 'student.a@example.org',
				'Review' => 'Held: never read.',
				// An attachment in another table, which no file list names.
				'Course' => array(
					array(
						'id'       => 'attFEEDBACK000001',
						'url'      => 'https://v5.airtableusercontent.example.org/feedback.pdf',
						'filename' => 'feedback.pdf',
						'size'     => 4096,
						'type'     => 'application/pdf',
					),
				),
			)
		),
		record( 'recFEED00000000B1', '2026-03-02T09:00:00.000Z', array( 'Email' => 'student.z@example.org' ) ),
	),
	$GLOBALS['tables']['mentors_table']  => $mentors,
	'tblLANGUAGES00000'                  => array(
		record( 'recLANG00000000EN', '2024-01-01T00:00:00.000Z', array( 'Language' => 'English' ) ),
		record( 'recLANG00000000PL', '2024-01-01T00:00:00.000Z', array( 'Language' => 'Polish', 'Notes' => 'Held: never read.' ) ),
		record( 'recLANG00000000JA', '2024-01-01T00:00:00.000Z', array( 'Language' => '  Japanese ' ) ),
	),
	'tblCOUNTRIES00000'                  => array(
		record( 'recCTRY00000000PL', '2024-01-01T00:00:00.000Z', array( 'Name' => 'Poland' ) ),
	),
);

/** The site's one application: Mentor A's, at the address typed in another case. */
function seed_site() {
	$GLOBALS['posts'] = array(
		41 => new WP_Post(
			array(
				'ID'          => 41,
				'post_type'   => WPCPM_Mentor_Application::POST_TYPE,
				'post_status' => 'private',
			)
		),
	);
	$GLOBALS['pmeta'] = array(
		// The hash a copy with other salts made: it matches nothing here, and the address alone finds the row.
		41 => array(
			WPCPM_Mentor_Application::META_EMAIL  => hash_hmac( 'md5', 'mentor.a@example.org', 'another-site-salt' ),
			WPCPM_Mentor_Application::META_FIELDS => array(
				'name'  => 'Mentor A',
				'email' => 'Mentor.A@Example.org',
			),
		),
	);
}

/** The fill's runs, as its option holds them: every scalar a string, as get_option() answers. */
function seed_fill( $finished_ago ) {
	$GLOBALS['opts'] = array();

	if ( null === $finished_ago ) {
		return;
	}

	$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] = array(
		array(
			'started'   => (string) ( time() - $finished_ago - 120 ),
			'finished'  => (string) ( time() - $finished_ago ),
			'groups'    => array( 'students', 'mentors' ),
			'complete'  => '1',
			'short'     => array(),
			'written'   => '3',
			'unchanged' => '0',
			'error'     => '',
			'skipped'   => '',
		),
	);
}

/** Every column `HELD` lists, in every table. */
function held_columns() {
	$out = array();
	foreach ( WPCPM_People_Fill::HELD as $columns ) {
		$out = array_merge( $out, $columns );
	}
	return $out;
}

/** Whether a column name is a certificate code column, by the fill's own prefix. */
function is_code_column( $name ) {
	return 0 === strpos( strtolower( (string) $name ), WPCPM_People_Fill::CODE_PREFIX );
}

// The child run of a site with another constant (see the top of the file): the environment answers development, as
// WordPress answers a variable of the shell where no constant is defined. It prints what may_write() and the command
// make of it, and stops; nothing is read and nothing is written.
if ( false !== getenv( 'WPCPM_PEOPLE_MOVE_CONSTANT' ) ) {
	$GLOBALS['env']       = 'development';
	$GLOBALS['no_client'] = true;
	$child_may            = WPCPM_People_Move::may_write();
	$child_save     = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), false );
	$child_archive  = run_command( array( 'archive' => $GLOBALS['tmp'] . 'archive-child.json' ), false );
	echo 'CHILD ' . json_encode(
		array(
			'may_write' => $child_may instanceof WP_Error ? $child_may->get_error_code() : $child_may,
			'save'      => $child_save['error'],
			'archive'   => $child_archive['error'],
			'files'     => array( file_exists( $GLOBALS['tmp'] . 'read.json' ), file_exists( $GLOBALS['tmp'] . 'archive-child.json' ) ),
		)
	) . "\n";
	exit( 0 );
}

seed_site();
seed_fill( null );

echo "=== The public face (4.12, the parts of tasks A21 and A22) ===\n";

$class   = new ReflectionClass( 'WPCPM_People_Move' );
$methods = array();
foreach ( $class->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$methods[] = $method->getName();
}
sort( $methods );
ck( 'the class is final', $class->isFinal(), true );
ck( 'its public methods are A21\'s six, A22\'s three and A23\'s archive(), all static', array( $methods, count( array_filter( $class->getMethods( ReflectionMethod::IS_PUBLIC ), static function ( $m ) { return $m->isStatic(); } ) ) ), array( array( 'apply', 'archive', 'command', 'may_write', 'plan', 'read', 'read_file', 'ready', 'save', 'summary' ), 10 ) );

$public = array();
foreach ( $class->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$public[ $constant->getName() ] = $constant->getValue();
	}
}
ck( 'its public constants are 4.12\'s six, as it gives them', $public, array( 'FRESH' => 1800, 'VERSION' => 1, 'META_IMPORTED' => '_wpcpm_mapp_people_import', 'LESSONS_TABLE' => 'tblGYMK0VpwMv3Bsy', 'SNAPSHOTS_TABLE' => 'tblwTv3G4WYIRztTG', 'PART_BYTES' => 209715200 ) );

$signature = static function ( $name ) use ( $class ) {
	$out = array();
	foreach ( $class->getMethod( $name )->getParameters() as $param ) {
		$type  = $param->getType();
		$out[] = ( null !== $type ? $type->getName() . ' ' : '' ) . '$' . $param->getName() . ( $param->isOptional() ? ' = ' . var_export( $param->getDefaultValue(), true ) : '' );
	}
	$return = $class->getMethod( $name )->getReturnType();
	return implode( ', ', $out ) . ( null !== $return ? ': ' . $return->getName() : '' );
};
ck( 'ready( $read_at, $saved = false )', $signature( 'ready' ), '$read_at, $saved = false' );
ck( 'read( WPCPM_Airtable $airtable, array $options = array() )', $signature( 'read' ), "WPCPM_Airtable \$airtable, array \$options = array (\n)" );
ck( 'read_file( $path )', $signature( 'read_file' ), '$path' );
ck( 'save( array $read, $path )', $signature( 'save' ), 'array $read, $path' );
ck( 'plan( array $read ): array', $signature( 'plan' ), 'array $read: array' );
ck( 'summary( array $plan ): array', $signature( 'summary' ), 'array $plan: array' );
ck( 'may_write()', $signature( 'may_write' ), '' );
ck( 'apply( array $plan )', $signature( 'apply' ), 'array $plan' );
ck( 'command( array $args, array $assoc_args, $client = null ): void', $signature( 'command' ), 'array $args, array $assoc_args, $client = NULL: void' );
ck( 'archive( WPCPM_Airtable $airtable, $path, array $options = array() )', $signature( 'archive' ), "WPCPM_Airtable \$airtable, \$path, array \$options = array (\n)" );

echo "\n=== The two helpers of the institutions' import are public (4.14) ===\n";

foreach ( array( 'expanded', 'in_repository_or_site' ) as $helper ) {
	$method = new ReflectionMethod( 'WPCPM_Institutions_Move', $helper );
	ck( "WPCPM_Institutions_Move::{$helper}() is public and static", array( $method->isPublic(), $method->isStatic() ), array( true, true ) );
}

echo "\n=== The Mentors application columns, against the refreshed fixture ===\n";

$constants   = $class->getConstants();
$application = isset( $constants['APPLICATION_COLUMNS'] ) ? $constants['APPLICATION_COLUMNS'] : array();
ck( 'the application columns are a private constant', $class->hasConstant( 'APPLICATION_COLUMNS' ) && $class->getReflectionConstant( 'APPLICATION_COLUMNS' )->isPrivate(), true );
ck(
	'they are the form\'s questions, each by the column that holds it (design 3.5)',
	$application,
	array(
		'name'            => 'Full Name',
		'email'           => 'Email',
		'profile'         => 'WordPress profile',
		'country'         => 'Country',
		'teacher'         => 'Teacher from a participating institution?',
		'languages'       => 'Languages',
		'expertise'       => 'Contribution Area - Expertise',
		'hours'           => 'Available hours per week',
		'sponsored'       => 'Sponsored',
		'sponsor_company' => 'Sponsor company',
		'wants_sponsor'   => 'Wants to be in the looking for sponsors list',
		'gpl'             => 'GPL & Trademark',
		'privacy'         => 'Privacy Policy Compliance',
		'anything'        => $apostrophe,
	)
);
ck( 'every one is a column of the Mentors fixture, byte for byte', array_values( array_diff( $application, $mentors_fixture['fields'] ) ), array() );
ck(
	'with the types the fixture gives them',
	array_map(
		static function ( $column ) use ( $mentors_fixture ) {
			return $mentors_fixture['types'][ $column ];
		},
		array( $application['anything'], $application['gpl'], $application['privacy'], $application['teacher'], $application['hours'] )
	),
	array( 'multilineText', 'checkbox', 'checkbox', 'singleSelect', 'number' )
);
ck( '"Anything else" holds U+2019 and is not held (item 27)', array( false !== strpos( $application['anything'], "\u{2019}" ), in_array( $application['anything'], held_columns(), true ) ), array( true, false ) );
ck( 'no application column is held', array_values( array_intersect( $application, held_columns() ) ), array() );

$statuses = isset( $constants['STATUS_VETTED'], $constants['STATUS_CARRIED'] ) ? array_merge( array( $constants['STATUS_VETTED'] ), $constants['STATUS_CARRIED'] ) : array();
ck( 'the statuses the plan names are Vetted - positive, Active and Inactive', $statuses, array( 'Vetted - positive', 'Active', 'Inactive' ) );
ck( 'each is a choice of the fixture\'s Status', array_values( array_diff( $statuses, $mentors_fixture['choices']['Status'] ) ), array() );
ck( 'and Declined, Needs more information and Dropped out are choices too (they are archived)', array_values( array_diff( array( 'Declined', 'Needs more information', 'Dropped out' ), $mentors_fixture['choices']['Status'] ) ), array() );

echo "\n=== ready(): a write run needs a fill no older than 30 minutes; a saved read on a copy is taken ===\n";

$stale = array( 'wpcpm_people_stale', 'Run wp wpcredits people_fill first: its last complete fill is older than 30 minutes.' );

seed_fill( 31 * 60 );
ck( 'a write run whose last complete fill is 31 minutes old is refused, with its sentence', said( WPCPM_People_Move::ready( time() ) ), $stale );
seed_fill( 29 * 60 );
ck( 'one 29 minutes old is taken', WPCPM_People_Move::ready( time() ), true );
seed_fill( null );
ck( 'with no fill at all, a write run is refused', said( WPCPM_People_Move::ready( time() ) ), $stale );

$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ] = array(
	array(
		'started'  => (string) ( time() - 200 ),
		'finished' => (string) ( time() - 100 ),
		'groups'   => array( 'students' ),
		'complete' => '1',
	),
);
ck( 'a fresh fill of one group alone is not enough: both groups are asked', said( WPCPM_People_Move::ready( time() ) ), $stale );

$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ][0]['groups']   = array( 'students', 'mentors' );
$GLOBALS['opts'][ WPCPM_People_Fill::OPT_RUNS ][0]['complete'] = '';
ck( 'a fresh fill that was not complete is not enough', said( WPCPM_People_Move::ready( time() ) ), $stale );

seed_fill( null );
$GLOBALS['env'] = 'local';
ck( 'on a local copy, a saved read 30 days old is taken, with no fill at all', WPCPM_People_Move::ready( time() - 30 * 86400, true ), true );
ck( 'but a saved read with no time is not', said( WPCPM_People_Move::ready( 0, true ) ), $stale );
ck( 'and a run that is not from a saved read still needs the fill there', said( WPCPM_People_Move::ready( time() ) ), $stale );
$GLOBALS['env'] = 'development';
ck( 'a development copy is a rehearsal copy too', WPCPM_People_Move::ready( time() - 30 * 86400, true ), true );
$GLOBALS['env'] = 'production';
ck( 'on a live-like site, a saved read is held to the fill like any other', said( WPCPM_People_Move::ready( time() - 30 * 86400, true ) ), $stale );
seed_fill( 10 * 60 );
ck( 'and taken there beside a fill within 30 minutes of it', WPCPM_People_Move::ready( time() - 5 * 60, true ), true );
seed_fill( null );

echo "\n=== read(): every page of the four tables, the fill's columns and the application columns, nothing held ===\n";

$GLOBALS['opts_read'] = array();
$GLOBALS['writes']    = array();
$client               = new Move_Client();
$before               = time();
$read                 = WPCPM_People_Move::read( $client );
$schema_key           = WPCPM_Airtable::SCHEMA_TRANSIENT;

ck( 'with no copy of the schema held, the read asks the base for it once', count( $GLOBALS['schema_asks'] ), 1 );
ck( 'and writes the one thing it writes on the site: the client\'s own schema cache', $GLOBALS['writes'], array( array( 'set_transient', $schema_key ) ) );
ck( 'that cache holds column names and types, no row', array( array_keys( $GLOBALS['transients'][ $schema_key ] ), false !== strpos( (string) json_encode( $GLOBALS['transients'][ $schema_key ] ), 'example.org' ) ), array( array( 'read', 'schema' ), false ) );
$GLOBALS['writes'] = array();
$read_again        = WPCPM_People_Move::read( new Move_Client() );
ck( 'with the copy held, a second read asks for no schema and writes nothing at all', array( count( $GLOBALS['schema_asks'] ), $GLOBALS['writes'], $read_again['links'] === $read['links'] ), array( 1, array(), true ) );

ck( 'a read is made with no fill at all on a live-like site: a dry run asks nothing', is_array( $read ), true );
ck( 'its keys', array_keys( $read ), array( 'v', 'read', 'fields', 'links', 'links_unread', 'tables', 'repaired' ) );
ck( 'its shape', array( $read['v'], array_keys( $read['tables'] ), array_keys( $read['fields'] ), $read['read'] >= $before && $read['read'] <= time() ), array( 1, array( 'students', 'reports', 'feedback', 'mentors' ), array( 'students', 'reports', 'feedback', 'mentors' ), true ) );
ck(
	'every row of every table, keyed by its record ID',
	array_map( 'array_keys', $read['tables'] ),
	array(
		'students' => array( 'recSTUD00000000A1', 'recSTUD00000000B1', 'recSTUD00000000C1' ),
		'reports'  => array( 'recREPO00000000A1' ),
		'feedback' => array( 'recFEED00000000A1', 'recFEED00000000B1' ),
		'mentors'  => array( 'recMENT000000000A', 'recMENT000000000B', 'recMENT000000000C', 'recMENT000000000D', 'recMENT000000000E', 'recMENT000000000F', 'recMENT000000000G', 'recMENT000000000H', 'recMENT00000000NS' ),
	)
);

$pages = array();
foreach ( $client->asked as $ask ) {
	$pages[ $ask['table'] ][] = $ask['offset'];
}
ck(
	'each table was read to its last page',
	$pages,
	array(
		$GLOBALS['tables']['students_table'] => array( '', 'page2' ),
		$GLOBALS['tables']['reports_table']  => array( '' ),
		$GLOBALS['tables']['feedback_table'] => array( '' ),
		$GLOBALS['tables']['mentors_table']  => array( '', 'page2', 'page4', 'page6', 'page8' ),
		'tblLANGUAGES00000'                  => array( '', 'page2' ),
		'tblCOUNTRIES00000'                  => array( '' ),
	)
);

$asked_fields = array();
foreach ( $client->asked as $ask ) {
	$asked_fields[ $ask['table'] ] = $ask['fields'];
}
$by_table = array_flip( $GLOBALS['tables'] );
$named    = array();
foreach ( $asked_fields as $table => $fields ) {
	$named[ isset( $by_table[ $table ] ) ? str_replace( '_table', '', $by_table[ $table ] ) : $table ] = $fields;
}
$reports_expected = array_values(
	array_unique(
		array_merge(
			array_values( WPCPM_People_Fill::COLUMNS['reports'] ),
			array( 'Question one of track A', 'Slack Name', 'Practical: Style Book - Screenshot', 'Question one of track B', 'Question two of track B' ),
			WPCPM_People_Files::file_columns()
		)
	)
);
ck( 'the Students read names the fill\'s Students columns', $named['students'], array_values( WPCPM_People_Fill::COLUMNS['students'] ) );
ck( 'the Students Reports read names the fill\'s report columns, every live track\'s questions and the 13 file columns, each once', $named['reports'], $reports_expected );
ck( 'that is 34 columns with these two tracks: 18, then 4 questions, then 12 file columns not named before', count( $named['reports'] ), 34 );
ck( 'a question of a row with no key, which is no live track, is not asked', in_array( 'A question of no live track', $named['reports'], true ), false );
ck( 'a track\'s certificate code question is not asked, in any case', in_array( 'CERTIFICATE CODE (Track B)', $named['reports'], true ), false );
ck( 'the read records the columns it asked, per table', $read['fields'], array( 'students' => $named['students'], 'reports' => $named['reports'], 'feedback' => $named['feedback'], 'mentors' => $named['mentors'] ) );
ck( 'each linked table is asked for its first column alone', array( $named['tblLANGUAGES00000'], $named['tblCOUNTRIES00000'] ), array( array( 'Language' ), array( 'Name' ) ) );
ck(
	'the link names: the Languages and Country rows, record ID => name, trimmed',
	array( $read['links'], $read['links_unread'] ),
	array(
		array(
			'recLANG00000000EN' => 'English',
			'recLANG00000000PL' => 'Polish',
			'recLANG00000000JA' => 'Japanese',
			'recCTRY00000000PL' => 'Poland',
		),
		0,
	)
);
ck( 'a report row keeps its answer and its attachment, with its link, for this run alone', array( $read['tables']['reports']['recREPO00000000A1']['fields']['Question one of track A'], $read['tables']['reports']['recREPO00000000A1']['fields']['Practical: Style Book - Screenshot'][0]['url'] ), array( 'An answer of track A.', 'https://v5.airtableusercontent.example.org/style-book.png' ) );

$GLOBALS['transients']  = array();
$GLOBALS['schema_ok']   = false;
$GLOBALS['writes']      = array();
$no_schema              = new Move_Client();
$read_no_schema         = WPCPM_People_Move::read( $no_schema );
$GLOBALS['schema_ok']   = true;
ck( 'a schema the base refuses is asked once more, and writes no cache', array( count( $GLOBALS['schema_asks'] ), $GLOBALS['writes'] ), array( 2, array() ) );
$asked_tables      = array_unique( array_column( $no_schema->asked, 'table' ) );
ck( 'with the schema refused, the read goes on without the names and counts both link tables unread', array( is_array( $read_no_schema ), $read_no_schema['links'], $read_no_schema['links_unread'], in_array( 'tblLANGUAGES00000', $asked_tables, true ) ), array( true, array(), 2, false ) );

$columns_asked = new ReflectionMethod( 'WPCPM_People_Move', 'columns_asked' );

// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
if ( PHP_VERSION_ID < 80100 ) {
	$columns_asked->setAccessible( true );
}
$no_columns    = array( 'wpcpm_people_import_columns', 'The import has no columns to ask for in one of its tables, so nothing was read.' );
$missing       = WPCPM_People_Fill::COLUMNS;
unset( $missing['feedback'] );
$emptied             = WPCPM_People_Fill::COLUMNS;
$emptied['students'] = array();
ck( 'a table missing from COLUMNS stops the read before any request', said( $columns_asked->invoke( null, $missing ) ), $no_columns );
ck( 'and so does an empty list, which would ask Airtable for every column', said( $columns_asked->invoke( null, $emptied ) ), $no_columns );
ck( 'the real COLUMNS give every table its list', array_keys( $columns_asked->invoke( null, WPCPM_People_Fill::COLUMNS ) ), array( 'students', 'reports', 'feedback', 'mentors' ) );

// The import's second guard (section 11, item 54): the columns come from the fill's read_fields(), and the
// import's own allowed() still takes out a held column and a certificate code column should that list ever name
// one. The real read_fields() never does, so a child run of this file stands in a fill whose list does (see the
// top of the file).
$smuggle_run = static function ( $scenario ) {
	$out = (string) shell_exec( 'WPCPM_PEOPLE_MOVE_SMUGGLE=' . escapeshellarg( $scenario ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
	return preg_match( '/^ASKED (.*)$/m', $out, $m ) ? json_decode( $m[1], true ) : $out;
};
ck(
	'a held column and a code column in the fill\'s list are still not asked: each table asks its shared column once, and Mentors the application columns after it',
	$smuggle_run( 'smuggled' ),
	array(
		'students' => array( 'Shared column of students' ),
		'reports'  => array( 'Shared column of reports' ),
		'feedback' => array( 'Shared column of feedback' ),
		'mentors'  => array_values( array_unique( array_merge( array( 'Shared column of mentors' ), array_values( $application ) ) ) ),
	)
);
ck( 'and a fill\'s list of a held column and a code column alone leaves the request empty, so the read stops', $smuggle_run( 'held_only' ), array( 'error' => 'wpcpm_people_import_columns' ) );
$read_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' );
ck( 'read() asks for its columns before it makes any request', preg_match( '/function read\(.*?self::columns_asked\(.*?->fetch_all\(/s', $read_source ), 1 );
ck( 'the Feedback read names the fill\'s Feedback columns', $named['feedback'], array_values( WPCPM_People_Fill::COLUMNS['feedback'] ) );
ck( 'the Mentors read names the fill\'s Mentors columns and the application columns, each once', $named['mentors'], array_values( array_unique( array_merge( array_values( WPCPM_People_Fill::COLUMNS['mentors'] ), array_values( $application ) ) ) ) );

// One list of a read's columns (section 11, item 54): each request names the fill's read_fields() of its table,
// exactly, and Mentors the application columns after it.
foreach ( array( 'students', 'reports', 'feedback' ) as $one_table ) {
	ck( "the $one_table read names exactly WPCPM_People_Fill::read_fields( '$one_table' )", $named[ $one_table ], WPCPM_People_Fill::read_fields( $one_table ) );
}
ck( 'the Mentors read names exactly WPCPM_People_Fill::read_fields( \'mentors\' ), then the application columns, each once', $named['mentors'], array_values( array_unique( array_merge( WPCPM_People_Fill::read_fields( 'mentors' ), array_values( $application ) ) ) ) );

$held_asked = array();
$code_asked = array();
foreach ( $client->asked as $ask ) {
	foreach ( $ask['fields'] as $field ) {
		if ( in_array( $field, held_columns(), true ) ) {
			$held_asked[] = $field;
		}
		if ( is_code_column( $field ) ) {
			$code_asked[] = $field;
		}
	}
}
ck( 'every request names its fields', count( array_filter( $client->asked, static function ( $ask ) { return array() === $ask['fields']; } ) ), 0 );
ck( 'no fields[] of any request names a HELD column', $held_asked, array() );
ck( 'no fields[] of any request names a certificate code column', $code_asked, array() );
ck( 'no record comment is read, and nothing is written to Airtable', $client->other, array() );

$cells = array();
foreach ( $read['tables'] as $rows ) {
	foreach ( $rows as $row ) {
		$cells = array_merge( $cells, array_keys( $row['fields'] ) );
	}
}
ck( 'a held cell the client gave anyway never reaches the read', array_values( array_intersect( array_unique( $cells ), held_columns() ) ), array() );
ck( 'nor a certificate code the client gave anyway', array_values( array_filter( array_unique( $cells ), 'is_code_column' ) ), array() );
ck( 'a row keeps its record ID, its created time and the cells asked for', $read['tables']['mentors']['recMENT000000000A'], array( 'id' => 'recMENT000000000A', 'createdTime' => '2025-09-01T08:00:00.000Z', 'fields' => array( 'Full Name' => 'Mentor A', 'Email' => 'mentor.a@example.org', 'Status' => 'Vetted - positive' ) ) );
ck( 'the fill\'s runs were not read', in_array( WPCPM_People_Fill::OPT_RUNS, $GLOBALS['opts_read'], true ), false );

$refusing = new class() extends Move_Client {
	public function fetch_page( $table, array $args = array() ) {
		$this->asked[] = array( 'table' => $table );
		return new WP_Error( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 503).' );
	}
};
ck( 'a page Airtable refuses ends the read with its error, and nothing more is asked', array( said( WPCPM_People_Move::read( $refusing ) ), count( $refusing->asked ) ), array( array( 'wpcpm_airtable_error', 'Airtable request failed (HTTP 503).' ), 1 ) );

$saved_site = array_intersect_key( $GLOBALS, array_flip( array( 'posts', 'pmeta', 'pmeta_rows', 'opts', 'writes', 'insert_fails', 'temp_asks', 'opts_read', 'env' ) ) );
$GLOBALS['env'] = 'local';
echo "\n=== Applications stored before selection, planned again ===\n";

foreach ( array( 'import key', 'consent evidence', 'site form' ) as $ownership ) {
	fresh_site();
	$stored_application = WPCPM_Mentor_Application::store( array( 'email' => 'mentor.b@example.org' ), WPCPM_Mentor_Application::STATE_NEW, array(), array( 'source' => 'site form' === $ownership ? 'site' : 'airtable', 'record' => 'recMENT000000000B' ) );
	if ( 'import key' === $ownership ) {
		update_post_meta( $stored_application, WPCPM_People_Move::META_IMPORTED, 'recMENT000000000B' );
	}
	$replanned = WPCPM_People_Move::plan( $read );
	$belongs = 'site form' !== $ownership;
	ck( $ownership . ': planning includes only the unfinished application belonging to the row', array( isset( $replanned['applications']['recMENT000000000B'] ), isset( $replanned['already']['recMENT000000000B'] ) ), array( $belongs, ! $belongs ) );
	$application_count = count( $GLOBALS['posts'] );
	$recovered = WPCPM_People_Move::apply( $replanned );
	ck( $ownership . ': rerunning selects and counts its unfinished application without a duplicate', array( $recovered['completed'], $recovered['written'], $recovered['failed'], WPCPM_Mentor_Application::state_of( WPCPM_Mentor_Application::application( $stored_application ) ), count( $GLOBALS['posts'] ) - $application_count ), array( $belongs ? 1 : 0, 1, 0, $belongs ? WPCPM_Mentor_Application::STATE_SELECTED : WPCPM_Mentor_Application::STATE_NEW, 1 ) );
}

// The address a row now carries is another application's: the half-made one is left as it is, and nothing is made.
fresh_site();
$half_made   = WPCPM_Mentor_Application::store( array( 'email' => 'mentor.b@example.org' ), WPCPM_Mentor_Application::STATE_NEW, array(), array( 'source' => 'airtable', 'record' => 'recMENT000000000B' ) );
$holder      = WPCPM_Mentor_Application::store( array( 'email' => 'mentor.held@example.org' ), WPCPM_Mentor_Application::STATE_SELECTED, array(), array( 'source' => 'site' ) );
$moved_read  = $read;
$moved_read['tables']['mentors'] = array_intersect_key( $read['tables']['mentors'], array( 'recMENT000000000B' => true ) );
$moved_read['tables']['mentors']['recMENT000000000B']['fields']['Email'] = 'mentor.held@example.org';
$moved_plan  = WPCPM_People_Move::plan( $moved_read );
$moved_count = count( $GLOBALS['posts'] );
ck( 'a row whose address changed to one another application holds: counted already present, not planned', array( isset( $moved_plan['applications']['recMENT000000000B'] ), $moved_plan['already']['recMENT000000000B']['application'] ?? null ), array( false, $holder ) );
$moved_done = WPCPM_People_Move::apply( $moved_plan );
ck( 'rerunning makes no second application and leaves the half-made one as it is', array( $moved_done['completed'], count( $GLOBALS['posts'] ) - $moved_count, WPCPM_Mentor_Application::state_of( WPCPM_Mentor_Application::application( $half_made ) ), isset( $GLOBALS['pmeta'][ $half_made ][ WPCPM_People_Move::META_IMPORTED ] ) ), array( 0, 0, WPCPM_Mentor_Application::STATE_NEW, false ) );

// The address changed to one nobody holds: the row is planned, and the rerun finishes the half-made application.
fresh_site();
$half_made   = WPCPM_Mentor_Application::store( array( 'email' => 'mentor.b@example.org' ), WPCPM_Mentor_Application::STATE_NEW, array(), array( 'source' => 'airtable', 'record' => 'recMENT000000000B' ) );
$moved_read  = $read;
$moved_read['tables']['mentors'] = array_intersect_key( $read['tables']['mentors'], array( 'recMENT000000000B' => true ) );
$moved_read['tables']['mentors']['recMENT000000000B']['fields']['Email'] = 'mentor.nobody@example.org';
$moved_plan  = WPCPM_People_Move::plan( $moved_read );
$moved_count = count( $GLOBALS['posts'] );
$moved_done  = WPCPM_People_Move::apply( $moved_plan );
ck( 'a row whose address changed to one nobody holds: planned, and the rerun finishes the half-made application with no second one', array( isset( $moved_plan['applications']['recMENT000000000B'] ), $moved_done['completed'], $moved_done['written'], count( $GLOBALS['posts'] ) - $moved_count, WPCPM_Mentor_Application::state_of( WPCPM_Mentor_Application::application( $half_made ) ) ), array( true, 1, 0, 0, WPCPM_Mentor_Application::STATE_SELECTED ) );

foreach ( $saved_site as $site_key => $site_value ) {
	$GLOBALS[ $site_key ] = $site_value;
}
unset( $saved_site );

echo "\n=== save() and read_file(): outside every repository and outside the site, for the owner alone ===\n";

$tmp      = $GLOBALS['tmp'];
$place    = array( 'wpcpm_import_save_place', 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.' );
$in_repo  = WPCPM_PLUGIN_DIR . 'bin/fixtures/people-read.json';
$in_site  = $tmp . 'wp/read.json';
$in_other = $tmp . 'repo/exports/read.json';

ck( 'refused inside the plugin\'s folder, and nothing written', array( said( WPCPM_People_Move::save( $read, $in_repo ) ), file_exists( $in_repo ) ), array( $place, false ) );
ck( 'refused inside WordPress\'s folder, and nothing written', array( said( WPCPM_People_Move::save( $read, $in_site ) ), file_exists( $in_site ) ), array( $place, false ) );
ck( 'refused inside any git work tree, and nothing written', array( said( WPCPM_People_Move::save( $read, $in_other ) ), file_exists( $in_other ) ), array( $place, false ) );
ck( 'refused in a folder that does not exist', said( WPCPM_People_Move::save( $read, $tmp . 'nowhere/read.json' ) ), array( 'wpcpm_import_save_folder', 'That folder does not exist. Make it first, for your account alone.' ) );
foreach ( array( 'the web root' => 'htdocs/', 'the content folder' => 'htdocs/wp-content/', 'the uploads folder' => 'media/uploads/' ) as $where => $folder ) {
	ck( "refused in {$where}, and nothing written", array( said( WPCPM_People_Move::save( $read, $tmp . $folder . 'read.json' ) ), file_exists( $tmp . $folder . 'read.json' ) ), array( $place, false ) );
}

$file = $tmp . 'read.json';
ck( 'a read is saved outside them', WPCPM_People_Move::save( $read, $file ), true );
clearstatcache();
ck( 'with mode 0600', substr( sprintf( '%o', fileperms( $file ) ), -4 ), '0600' );

$saved_text = (string) file_get_contents( $file );
ck( 'the file holds no held column and no certificate code', array( false !== strpos( $saved_text, 'Held: never read.' ), false !== strpos( $saved_text, 'never-read' ) ), array( false, false ) );

$saved_json  = json_decode( $saved_text, true );
$attachments = array();
foreach ( $saved_json['tables']['reports'] as $row ) {
	foreach ( WPCPM_People_Files::file_columns() as $column ) {
		if ( isset( $row['fields'][ $column ] ) ) {
			$attachments[] = $row['fields'][ $column ];
		}
	}
}
ck( 'an attachment is saved as its ID, file name, size and type alone', $attachments, array( array( array( 'id' => 'attSTYLEBOOK00001', 'filename' => 'style-book.png', 'size' => 2048, 'type' => 'image/png' ) ) ) );
ck( 'no attachment cell of the file holds "http": no working link to a screenshot', false !== strpos( (string) json_encode( $attachments ), 'http' ), false );
/** Every attachment-shaped cell of a read or a file: a list of arrays that each carry an ID. */
function attachment_cells( array $read ) {
	$out = array();
	foreach ( $read['tables'] as $table => $rows ) {
		foreach ( $rows as $record_id => $row ) {
			foreach ( $row['fields'] as $column => $cell ) {
				if ( is_array( $cell ) && array() !== $cell && count( array_filter( $cell, static function ( $item ) { return is_array( $item ) && isset( $item['id'] ); } ) ) === count( $cell ) ) {
					$out[ $table . ' ' . $column ] = $cell;
				}
			}
		}
	}
	return $out;
}
$saved_cells = attachment_cells( $saved_json );
ck(
	'every attachment in every column of every table is saved as its ID, file name, size and type alone',
	$saved_cells,
	array(
		'reports Question two of track B'            => array( array( 'id' => 'attQUESTIONB00001', 'filename' => 'question-b.png', 'size' => 1024, 'type' => 'image/png' ) ),
		'reports Practical: Style Book - Screenshot' => array( array( 'id' => 'attSTYLEBOOK00001', 'filename' => 'style-book.png', 'size' => 2048, 'type' => 'image/png' ) ),
		'feedback Course'                            => array( array( 'id' => 'attFEEDBACK000001', 'filename' => 'feedback.pdf', 'size' => 4096, 'type' => 'application/pdf' ) ),
	)
);
ck( 'no attachment cell anywhere in the file holds "http"', false !== strpos( (string) json_encode( $saved_cells ), 'http' ), false );
ck( 'and the read in memory keeps its link, for the run that read it', isset( $read['tables']['reports']['recREPO00000000A1']['fields']['Practical: Style Book - Screenshot'][0]['url'] ), true );

$from = WPCPM_People_Move::read_file( $file );
ck( 'read back, it is marked saved', is_array( $from ) && true === $from['saved'], true );
$same = $from;
unset( $same['saved'] );
$expected_read = $read;
$expected_read['tables']['reports']['recREPO00000000A1']['fields']['Practical: Style Book - Screenshot'] = $saved_cells['reports Practical: Style Book - Screenshot'];
$expected_read['tables']['reports']['recREPO00000000A1']['fields']['Question two of track B']            = $saved_cells['reports Question two of track B'];
$expected_read['tables']['feedback']['recFEED00000000A1']['fields']['Course']                            = $saved_cells['feedback Course'];
ck( 'and is the same read, its attachments without their links', $same, $expected_read );
ck( 'its keys, in their order', array_keys( $from ), array( 'v', 'read', 'fields', 'links', 'links_unread', 'tables', 'repaired', 'saved' ) );

$hand                                       = $saved_json;
$hand['extra']                              = 'a key no read has';
$hand['tables']['lessons']                  = array( 'recLESS00000000A1' => record( 'recLESS00000000A1', '', array( 'Review' => 'Held: never read.' ) ) );
$hand['fields']['reports'][]                = 'Question of a retired track';
$hand['fields']['reports'][]                = 'Certificate code (Retired track)';
$hand['fields']['students'][]               = 'Notes';
$hand['links']['not a record ID']           = 'Somewhere';
$hand['links']['recLANG00000000DE']         = array( 'not', 'a', 'name' );
$hand_row                                   = &$hand['tables']['reports']['recREPO00000000A1']['fields'];
$hand_row['Question of a retired track']    = 'Kept: its track is not live any more.';
$hand_row['Certificate code (Retired track)'] = 'never-read';
$hand_row['Practical: Style Book - Screenshot'][0]['url'] = 'https://v5.airtableusercontent.example.org/again.png';
$hand_row['Question two of track B'][0]['url']            = 'https://v5.airtableusercontent.example.org/again-b.png';
unset( $hand_row );
$hand['tables']['feedback']['recFEED00000000A1']['fields']['Course'][0]['url'] = 'https://v5.airtableusercontent.example.org/again.pdf';
$hand['tables']['students']['recSTUD00000000A1']['fields']['Notes'] = 'Held: never read.';
file_put_contents( $tmp . 'zero.json', json_encode( $hand ) );
$hand_back = WPCPM_People_Move::read_file( $tmp . 'zero.json' );
ck( 'read_file() rebuilds from known keys: another top-level key or table a file carries is dropped', array( isset( $hand_back['extra'] ), array_keys( $hand_back['tables'] ) ), array( false, array( 'students', 'reports', 'feedback', 'mentors' ) ) );
ck( 'a column the file says it asked, of a track no longer live, is kept', $hand_back['tables']['reports']['recREPO00000000A1']['fields']['Question of a retired track'], 'Kept: its track is not live any more.' );
ck( 'a held column or a code column the file says it asked is dropped, from the cells and from the list', array( isset( $hand_back['tables']['students']['recSTUD00000000A1']['fields']['Notes'] ), isset( $hand_back['tables']['reports']['recREPO00000000A1']['fields']['Certificate code (Retired track)'] ), in_array( 'Notes', $hand_back['fields']['students'], true ), in_array( 'Certificate code (Retired track)', $hand_back['fields']['reports'], true ) ), array( false, false, false, false ) );
ck( 'an attachment a file carries comes back without its link, in any column of any table', array( isset( $hand_back['tables']['reports']['recREPO00000000A1']['fields']['Practical: Style Book - Screenshot'][0]['url'] ), false !== strpos( (string) json_encode( attachment_cells( $hand_back ) ), 'http' ) ), array( false, false ) );
ck( 'a link name that is not a record ID and a name, by name, is dropped', $hand_back['links'], $read['links'] );

$no_fields = $saved_json;
unset( $no_fields['fields'] );
file_put_contents( $tmp . 'zero.json', json_encode( $no_fields ) );
ck( 'a file with no record of the columns it asked is no saved read', said( WPCPM_People_Move::read_file( $tmp . 'zero.json' ) )[0], 'wpcpm_import_file' );

echo "\n=== save(): links, relative paths and a file written over ===\n";

symlink( rtrim( WPCPM_PLUGIN_DIR, '/' ) . '/bin', $tmp . 'linked' );
ck( 'a folder that is a link into the repository is refused, and nothing written there', array( said( WPCPM_People_Move::save( $read, $tmp . 'linked/people-move-linked.json' ) ), file_exists( WPCPM_PLUGIN_DIR . 'bin/people-move-linked.json' ) ), array( $place, false ) );
symlink( $tmp . 'elsewhere.json', $tmp . 'link.json' );
ck( 'a target file that is a link is refused, and nothing written where it points', array( said( WPCPM_People_Move::save( $read, $tmp . 'link.json' ) ), file_exists( $tmp . 'elsewhere.json' ) ), array( $place, false ) );

$here = getcwd();
chdir( $tmp );
ck( 'a relative path is read from the folder the command runs in', WPCPM_People_Move::save( $read, 'rel.json' ), true );
clearstatcache();
ck( 'and written there, mode 0600', array( is_file( $tmp . 'rel.json' ), substr( sprintf( '%o', fileperms( $tmp . 'rel.json' ) ), -4 ) ), array( true, '0600' ) );
chdir( WPCPM_PLUGIN_DIR );
ck( 'a relative path from inside the repository is refused, and nothing written', array( said( WPCPM_People_Move::save( $read, 'people-move-rel.json' ) ), file_exists( WPCPM_PLUGIN_DIR . 'people-move-rel.json' ) ), array( $place, false ) );
chdir( $here );

// The file is made as the archive makes its own (item 167): an exclusive create under a closed umask, its open
// handle's owner and mode checked before and after the write, and a name already there refused.
$save_exists = array( 'wpcpm_import_save_exists', 'That file is already there. Choose another name, or remove it first.' );
file_put_contents( $tmp . 'existing.json', 'an older file' );
chmod( $tmp . 'existing.json', 0644 );
ck( 'an existing file is refused with its own sentence, and is as it was', array( said( WPCPM_People_Move::save( $read, $tmp . 'existing.json' ) ), (string) file_get_contents( $tmp . 'existing.json' ) ), array( $save_exists, 'an older file' ) );
// The probe of the review: a hard link in an allowed folder to a file of a git work tree.
file_put_contents( $tmp . 'repo/exports/linked.json', "{}\n" );
link( $tmp . 'repo/exports/linked.json', $tmp . 'hard.json' );
ck( 'a hard link in an allowed folder to a file elsewhere is refused, and the other file is as it was', array( said( WPCPM_People_Move::save( $read, $tmp . 'hard.json' ) ), (string) file_get_contents( $tmp . 'repo/exports/linked.json' ) ), array( $save_exists, "{}\n" ) );
unlink( $tmp . 'hard.json' );
$save_chmod = new ReflectionProperty( 'WPCPM_People_Move', 'chmod' );
if ( PHP_VERSION_ID < 80100 ) {
	$save_chmod->setAccessible( true );
}
$save_private = array( 'wpcpm_import_save_private', 'The file could not be made private to your account, so the read was not saved.' );
$save_chmod->setValue(
	null,
	static function ( $target, $mode ) {
		return false;
	}
);
$refused_mode = WPCPM_People_Move::save( $read, $tmp . 'existing-two.json' );
$save_chmod->setValue( null, 'chmod' );
ck( 'a file whose mode cannot be made private stops the save, and the file is removed', array( said( $refused_mode ), file_exists( $tmp . 'existing-two.json' ) ), array( $save_private, false ) );
$save_user = new ReflectionProperty( 'WPCPM_People_Move', 'process_user' );
if ( PHP_VERSION_ID < 80100 ) {
	$save_user->setAccessible( true );
}
$save_me = function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid();
$save_user->setValue(
	null,
	static function () use ( $save_me ) {
		return $save_me + 1;
	}
);
$refused_owner = WPCPM_People_Move::save( $read, $tmp . 'existing-two.json' );
$save_user->setValue( null, null );
ck( 'and so does a file whose owner is not the process\'s user', array( said( $refused_owner ), file_exists( $tmp . 'existing-two.json' ) ), array( $save_private, false ) );
// A write that stops short, or a close that fails, leaves no half-written file: the next run at the name is not refused.
$save_write = array( 'wpcpm_import_save_write', 'The file could not be written.' );
set_seam(
	'fwrite',
	static function ( $handle, $text ) {
		return fwrite( $handle, substr( $text, 0, (int) ( strlen( $text ) / 2 ) ) );
	}
);
$short_save = WPCPM_People_Move::save( $read, $tmp . 'short.json' );
set_seam( 'fwrite', 'fwrite' );
ck( 'a short write stops the save with its sentence, and the half-written file is removed', array( said( $short_save ), file_exists( $tmp . 'short.json' ) ), array( $save_write, false ) );
set_seam(
	'fclose',
	static function ( $handle ) {
		fclose( $handle );
		return false;
	}
);
$unclosed_save = WPCPM_People_Move::save( $read, $tmp . 'unclosed.json' );
set_seam( 'fclose', 'fclose' );
ck( 'a close that fails stops the save the same way, and the file is removed', array( said( $unclosed_save ), file_exists( $tmp . 'unclosed.json' ) ), array( $save_write, false ) );
ck( 'and the next save at either name is written', array( WPCPM_People_Move::save( $read, $tmp . 'short.json' ), WPCPM_People_Move::save( $read, $tmp . 'unclosed.json' ) ), array( true, true ) );
unlink( $tmp . 'short.json' );
unlink( $tmp . 'unclosed.json' );
ck( 'save() writes through write_private(), never file_put_contents()', array( preg_match( '/function save\(.*?self::write_private\(/s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' ) ), preg_match( '/function save\([^{]*\{(?:(?!\n\t}\n).)*file_put_contents/s', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' ) ) ), array( 1, 0 ) );

// The probe of the review: an attachment is known by its ID, whatever its neighbours or its keys (item 167).
$encoded_of = new ReflectionMethod( 'WPCPM_People_Move', 'encoded' );
if ( PHP_VERSION_ID < 80100 ) {
	$encoded_of->setAccessible( true );
}
$probe_att     = array( 'id' => 'attPROBEAAAAAAAA1', 'url' => 'https://v5.airtableusercontent.example.org/signed', 'filename' => 'a.png', 'size' => 1, 'type' => 'image/png', 'thumbnails' => array( 'large' => array( 'url' => 'https://v5.airtableusercontent.example.org/thumb' ) ) );
$probe_pending = array( 'id' => 'attPROBEBBBBBBBB1', 'filename' => 'b.png', 'size' => 1, 'type' => 'image/png', 'thumbnails' => array( 'large' => array( 'url' => 'https://v5.airtableusercontent.example.org/thumb-two' ) ) );
$probe_read    = array(
	'v'      => 1,
	'read'   => 1,
	'fields' => array(),
	'tables' => array(
		'reports' => array(
			'recPROBE00000000A' => array(
				'fields' => array(
					'mixed' => array( $probe_att, $probe_pending ),
					'keyed' => array( 'x' => $probe_att ),
					'other' => array( array( 'id' => 'recNOTANATTACHM1', 'url' => 'https://example.org/kept' ) ),
				),
			),
		),
	),
);
$probe_out     = json_decode( $encoded_of->invoke( null, $probe_read ), true );
$probe_cells   = $probe_out['tables']['reports']['recPROBE00000000A']['fields'];
$probe_plain   = array( 'id' => 'attPROBEAAAAAAAA1', 'filename' => 'a.png', 'size' => 1, 'type' => 'image/png' );
ck(
	'a list in which one attachment has no url, and a cell keyed by name, keep no signed link: each item with an attachment ID keeps its ID, file name, size and type alone',
	array( $probe_cells['mixed'], $probe_cells['keyed'] ),
	array( array( $probe_plain, array( 'id' => 'attPROBEBBBBBBBB1', 'filename' => 'b.png', 'size' => 1, 'type' => 'image/png' ) ), array( 'x' => $probe_plain ) )
);
ck( 'and a list of items that each carry an id and a url is still kept without the links, as before', $probe_cells['other'], array( array( 'id' => 'recNOTANATTACHM1' ) ) );
$holds = array();
if ( method_exists( 'WPCPM_People_Move', 'holds_attachment' ) ) {
	$holds_of = new ReflectionMethod( 'WPCPM_People_Move', 'holds_attachment' );
	if ( PHP_VERSION_ID < 80100 ) {
		$holds_of->setAccessible( true );
	}
	$holds = array( $holds_of->invoke( null, array( $probe_att, $probe_pending ) ), $holds_of->invoke( null, array( 'x' => $probe_att ) ), $holds_of->invoke( null, array( array( 'id' => 'recNOTANATTACHM1', 'url' => 'https://example.org/kept' ) ) ), $holds_of->invoke( null, array( 'a text' ) ), $holds_of->invoke( null, 'attPROBEAAAAAAAA1' ) );
}
ck( 'and a cell holding one such item counts as an attachment cell, as a list of the old shape does; a text does not', $holds, array( true, true, true, false, false ) );

file_put_contents( $tmp . 'other.json', '{"v":1,"read":5}' );
ck( 'a file that is no saved read is refused', said( WPCPM_People_Move::read_file( $tmp . 'other.json' ) ), array( 'wpcpm_import_file', 'That file is not a read the import saved.' ) );
ck( 'a file that is not there is refused the same way', said( WPCPM_People_Move::read_file( $tmp . 'missing.json' ) )[0], 'wpcpm_import_file' );

$tampered                                                             = $read;
$tampered['tables']['students']['recSTUD00000000A1']['fields']['Notes'] = 'Held: never read.';
$tampered['tables']['mentors']['recMENT000000000A']['fields']['Notes']  = 'Held: never read.';
WPCPM_People_Move::save( $tampered, $tmp . 'old.json' );
$tampered_back = WPCPM_People_Move::read_file( $tmp . 'old.json' );
ck( 'a held cell a file carries is left out when it is read back', array( isset( $tampered_back['tables']['students']['recSTUD00000000A1']['fields']['Notes'] ), isset( $tampered_back['tables']['mentors']['recMENT000000000A']['fields']['Notes'] ) ), array( false, false ) );

echo "\n=== plan(): what the fill does not carry ===\n";

$GLOBALS['opts_read'] = array();
$GLOBALS['post_asks'] = array();
$plan                 = WPCPM_People_Move::plan( $read );

ck( 'its keys', array_keys( $plan ), array( 'read', 'saved', 'since', 'since_written', 'applications', 'archived_mentors', 'already', 'same_address', 'counts' ) );
ck( 'two applications, from the Vetted - positive rows whose address has none', array_keys( $plan['applications'] ), array( 'recMENT000000000B', 'recMENT000000000C' ) );
ck(
	'one listed as application_exists, found by its address though its hash was made with other salts',
	$plan['already'],
	array(
		'recMENT000000000A' => array(
			'case'        => WPCPM_People_Fill::CASE_APPLICATION_EXISTS,
			'application' => 41,
		),
	)
);
ck(
	'four archived mentors: Declined, Needs more information, Dropped out and the row with no status',
	$plan['archived_mentors'],
	array(
		'recMENT000000000D' => 'Declined',
		'recMENT000000000E' => 'Needs more information',
		'recMENT000000000F' => 'Dropped out',
		'recMENT00000000NS' => '',
	)
);
ck( 'Active and Inactive rows plan nothing: the fill carries them', array_intersect( array( 'recMENT000000000G', 'recMENT000000000H' ), array_merge( array_keys( $plan['applications'] ), array_keys( $plan['archived_mentors'] ), array_keys( $plan['already'] ) ) ), array() );
ck(
	'an application\'s fields come from the row, by the form\'s questions, nothing held, the Country and Languages links by their names',
	$plan['applications']['recMENT000000000B'],
	array(
		'created' => strtotime( '2025-09-02T09:30:00.000Z' ),
		'actor'   => 0,
		'fields'  => array(
			'name'            => 'Mentor B',
			'email'           => 'Mentor.B@Example.org',
			'profile'         => 'https://profiles.wordpress.org/mentor-two/',
			'country'         => array( 'Poland' ),
			'teacher'         => 'No',
			'languages'       => array( 'English', 'Polish' ),
			'expertise'       => array( 'Core', 'Polyglots' ),
			'hours'           => 2.5,
			'sponsored'       => 'No',
			'sponsor_company' => '',
			'wants_sponsor'   => 'Yes',
			'gpl'             => true,
			'privacy'         => true,
			'anything'        => 'A free-text answer, kept with the application.',
		),
	)
);
ck( 'its selection is dated by the row\'s created time, actor 0', array( $plan['applications']['recMENT000000000C']['created'], $plan['applications']['recMENT000000000C']['actor'] ), array( strtotime( '2025-09-03T10:00:00.000Z' ), 0 ) );
ck( 'an answer the row does not give is empty, a box unticked', array( $plan['applications']['recMENT000000000C']['fields']['anything'], $plan['applications']['recMENT000000000C']['fields']['gpl'], $plan['applications']['recMENT000000000C']['fields']['country'] ), array( '', false, array() ) );
ck(
	'the counts',
	$plan['counts'],
	array(
		'students_rows'    => 3,
		'reports_rows'     => 1,
		'feedback_rows'    => 2,
		'mentors_rows'     => 9,
		'mentors_by_status' => array(
			'Vetted - positive'      => 3,
			'Declined'               => 1,
			'Needs more information' => 1,
			'Dropped out'            => 1,
			'Active'                 => 1,
			'Inactive'               => 1,
			''                       => 1,
		),
		'unchanged'        => 0,
		'applications'     => 2,
		'already'          => 1,
		'same_address'     => 0,
		'archived'         => 4,
		'carried'          => 2,
		'no_address'       => 0,
		'applications_unread' => 0,
		'link_names'       => 4,
		'links_unread'     => 0,
	)
);
ck( 'read from a fresh read, it is not saved', array( $plan['read'], $plan['saved'] ), array( $read['read'], false ) );
ck( 'the fill\'s runs were not read', in_array( WPCPM_People_Fill::OPT_RUNS, $GLOBALS['opts_read'], true ), false );
ck(
	'the applications were read once for the whole plan, at their own status, never at any, by no hash',
	array( count( $GLOBALS['post_asks'] ), $GLOBALS['post_asks'][0]['post_type'], $GLOBALS['post_asks'][0]['post_status'], isset( $GLOBALS['post_asks'][0]['meta_key'] ) ),
	array( 1, WPCPM_Mentor_Application::POST_TYPE, array( 'private' ), false )
);
ck( 'no hash of an address is made by the plan', preg_match( '/email_hash\s*\(|wp_hash\s*\(/', $read_source ), 0 );

$from_plan = WPCPM_People_Move::plan( $from );
ck( 'a saved read plans the same, marked saved', array( $from_plan['saved'], array_diff_key( $from_plan, array( 'saved' => 1 ) ) ), array( true, array_diff_key( $plan, array( 'saved' => 1 ) ) ) );

$GLOBALS['env'] = 'local';
$old_read       = $read;
$old_read['read'] -= 30 * 86400;
unlink( $tmp . 'old.json' ); // A saved read is never written over: the earlier one goes first.
WPCPM_People_Move::save( $old_read, $tmp . 'old.json' );
$old_from = WPCPM_People_Move::read_file( $tmp . 'old.json' );
ck( 'on a local copy, a saved read 30 days old plans, and ready() takes it', array( count( WPCPM_People_Move::plan( $old_from )['applications'] ), WPCPM_People_Move::ready( $old_from['read'], true ) ), array( 2, true ) );
$GLOBALS['env'] = 'production';

// Mentor B's address on a second row, read last but made first: the older row is the application, whatever the order.
$twice                                          = $read;
$twice['tables']['mentors']['recMENT00000000B2'] = record( 'recMENT00000000B2', '2025-08-01T08:00:00.000Z', array( 'Full Name' => 'Mentor B', 'Email' => 'MENTOR.B@example.org', 'Status' => 'Vetted - positive' ) );
$twice['tables']['mentors']['recMENT00000000NA'] = record( 'recMENT00000000NA', '2025-10-02T08:00:00.000Z', array( 'Full Name' => 'Mentor C', 'Status' => 'Vetted - positive' ) );
$twice_plan                                     = WPCPM_People_Move::plan( $twice );
ck( 'the Vetted - positive rows are planned oldest first: the older row of one address is the application', array_keys( $twice_plan['applications'] ), array( 'recMENT00000000B2', 'recMENT000000000C', 'recMENT00000000NA' ) );
ck( 'the later row of that address is listed under same_address, naming the row that takes it, and not as application_exists', array( $twice_plan['same_address'], isset( $twice_plan['already']['recMENT000000000B'] ), $twice_plan['counts']['same_address'], $twice_plan['counts']['already'] ), array( array( 'recMENT000000000B' => 'recMENT00000000B2' ), false, 1, 1 ) );
$reversed                      = $twice;
$reversed['tables']['mentors'] = array_reverse( $twice['tables']['mentors'], true );
$reversed_plan                 = WPCPM_People_Move::plan( $reversed );
ck( 'the read\'s order changes nothing', array( array_keys( $reversed_plan['applications'] ), $reversed_plan['same_address'] ), array( array_keys( $twice_plan['applications'] ), $twice_plan['same_address'] ) );
ck( 'a Vetted - positive row with no address still plans, and is counted', $twice_plan['counts']['no_address'], 1 );

// Addresses as the application stores them: Mentor C's row in quotes, which sanitize_email() takes out, beside an
// application at the plain address; Mentor B's row at no usable address; and an application whose stored address is
// unusable, which no row can match.
$GLOBALS['posts'][42] = new WP_Post( array( 'ID' => 42, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['posts'][43] = new WP_Post( array( 'ID' => 43, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][42] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'mentor.c@example.org' ) );
$GLOBALS['pmeta'][43] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'nobody' ) );
$odd                  = $read;
$odd['tables']['mentors']['recMENT000000000C']['fields']['Email'] = '"mentor.c"@example.org';
$odd['tables']['mentors']['recMENT000000000B']['fields']['Email'] = 'not an address';
$odd_plan = WPCPM_People_Move::plan( $odd );
ck( 'a row whose address sanitize_email() changes beyond case and spaces has none: it never matches the application at the address the cleaner makes of it, and plans with no address (item 103)', array( isset( $odd_plan['already']['recMENT000000000C'] ), isset( $odd_plan['applications']['recMENT000000000C'] ) ? $odd_plan['applications']['recMENT000000000C']['fields']['email'] : null ), array( false, '' ) );
ck( 'such a row and an unusable one each count as having none, and still plan', array( $odd_plan['counts']['no_address'], isset( $odd_plan['applications']['recMENT000000000B'] ) ), array( 2, true ) );
// The reviewer's case: a row whose address holds an accented letter, beside another person's application at the
// address sanitize_email() makes of it by taking that letter out.
$GLOBALS['posts'][44] = new WP_Post( array( 'ID' => 44, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][44] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'mentr.j@example.org' ) );
$accent               = $read;
$accent['tables']['mentors']['recMENT00000000J1'] = record( 'recMENT00000000J1', '2025-09-10T10:00:00.000Z', array( 'Full Name' => 'Mentor J', 'Email' => "Ment\u{00F3}r.J@example.org", 'Status' => 'Vetted - positive' ) );
$accent_plan          = WPCPM_People_Move::plan( $accent );
ck( 'a row whose address holds an accented letter has no address, and is not matched to another person\'s application', array( isset( $accent_plan['already']['recMENT00000000J1'] ), isset( $accent_plan['applications']['recMENT00000000J1'] ) ? $accent_plan['applications']['recMENT00000000J1']['fields']['email'] : null, $accent_plan['counts']['no_address'] ), array( false, '', 1 ) );
ck( 'while an address that differs only by case and surrounding spaces still matches', isset( $accent_plan['already']['recMENT000000000A'] ) ? $accent_plan['already']['recMENT000000000A']['application'] : 0, 41 );
ck( 'an application whose stored address is unusable is skipped and counted', $odd_plan['counts']['applications_unread'], 1 );
ck( 'and the summary says so', false !== strpos( implode( "\n", WPCPM_People_Move::summary( $odd_plan ) ), '1 application on the site has no usable address, so no row can be matched to it.' ), true );
ck( 'with none such, the summary has no such line', false !== strpos( implode( "\n", WPCPM_People_Move::summary( $plan ) ), 'no usable address' ), false );
seed_site();

$empty = WPCPM_People_Move::plan( array() );
ck( 'something that is no read plans nothing', array( $empty['applications'], $empty['archived_mentors'], $empty['already'], $empty['counts']['mentors_rows'] ), array( array(), array(), array(), 0 ) );

echo "\n=== summary(): counts only ===\n";

$lines = WPCPM_People_Move::summary( $plan );
ck( 'it is some lines of text', is_array( $lines ) && count( $lines ) > 3 && count( array_filter( $lines, 'is_string' ) ) === count( $lines ), true );

$text     = implode( "\n", array_merge( $lines, WPCPM_People_Move::summary( $twice_plan ), WPCPM_People_Move::summary( $from_plan ) ) );
$leaked   = array();
$patterns = array( '/Mentor [A-H]\b/', '/Student [A-C]\b/', '/@/', '/example\.org/i', '/rec[A-Za-z0-9]{14}/', '/Company A/' );
foreach ( $patterns as $pattern ) {
	if ( preg_match( $pattern, $text ) ) {
		$leaked[] = $pattern;
	}
}
ck( 'no name, address or record ID in any line', $leaked, array() );
ck( 'it says what was read', false !== strpos( $text, '9 Mentors rows' ) && false !== strpos( $text, '3 Students rows' ), true );
ck( 'and what the plan holds', array( false !== strpos( $text, '2 applications' ), false !== strpos( $text, '1 Mentors row whose address already has an application' ), false !== strpos( $text, '4 Mentors rows' ) ), array( true, true, true ) );
ck( 'a later row of an address already planned has a line of its own', false !== strpos( $text, '1 Vetted - positive row shares its address with an older row of this read, so it makes no second application.' ), true );
ck( 'a read whose link names could not be read says so', false !== strpos( implode( "\n", WPCPM_People_Move::summary( WPCPM_People_Move::plan( $read_no_schema ) ) ), '2 of the two link columns, Languages and Country, could not be named in this read.' ), true );
ck( 'a plan with no read time has no "Read on" line', count( preg_grep( '/^Read on/', WPCPM_People_Move::summary( $empty ) ) ), 0 );
ck( 'one with a time has it', count( preg_grep( '/^Read on /', $lines ) ), 1 );
ck( 'a saved read says so', false !== strpos( implode( "\n", WPCPM_People_Move::summary( $from_plan ) ), 'saved read' ), true );
ck( 'no line has an em dash or an en dash', preg_match( '/\x{2014}|\x{2013}/u', $text ), 0 );
ck( 'no line starts with "Please"', count( preg_grep( '/^Please/', explode( "\n", $text ) ) ), 0 );
ck( 'an empty plan has a summary too', is_array( WPCPM_People_Move::summary( $empty ) ) && array() !== WPCPM_People_Move::summary( $empty ), true );

echo "\n=== Nothing leaves and nothing is written ===\n";

ck( 'no email', $GLOBALS['mails'], array() );
ck( 'no outside request', $GLOBALS['remote'], array() );
ck( 'no Airtable write and no comment read, by any client', array( $client->other, $refusing->other ), array( array(), array() ) );
ck( 'after the schema cache checked above, no option, post, meta, transient, account or role written', $GLOBALS['writes'], array() );

$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php' );
ck( 'the class calls no comment endpoint and no write of the client', preg_match( '/fetch_comments|create_records|update_records|delete_records/', $source ), 0 );
/**
 * The class's code with its comments and the bodies of the named methods taken out, by their own lines
 * (reflection), so a check reads every other method's code whole and no sentence of a docblock.
 */
function source_without( ReflectionClass $class, array $names ) {
	$lines = explode( "\n", (string) file_get_contents( $class->getFileName() ) );
	foreach ( $names as $name ) {
		$method = $class->getMethod( $name );
		for ( $line = $method->getStartLine(); $line <= $method->getEndLine(); ++$line ) {
			$lines[ $line - 1 ] = '';
		}
	}
	$code = '';
	foreach ( token_get_all( implode( "\n", $lines ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		$code .= is_array( $token ) ? $token[1] : $token;
	}
	return $code;
}
$writers = '/\b(update_option|add_option|delete_option|wp_insert_post|wp_update_post|update_post_meta|add_post_meta|delete_post_meta|wp_mail|wp_insert_user|wp_update_user|set_role|add_role|remove_role|set_transient|store|decide|add_event|list_page|fetch_listed)\s*\(/';
// A22's writers are apply() and the command's two helpers that write after it: every other method, A21's among
// them, holds no writer of WordPress and no writer of the application or the files.
ck( 'and no writer of WordPress outside apply() and the two helpers a write run calls after it', preg_match( $writers, source_without( $class, array( 'apply', 'remember_seen', 'files_written' ) ) ), 0 );
$code = source_without( $class, array() );
ck( 'the one writer of the class\'s own option is remember_seen(), and it writes with autoload off', preg_match_all( '/update_option\(\s*self::OPT_SEEN,\s*\$seen,\s*false\s*\)/', $code ), 1 );
ck( 'apply() writes through store() and decide(), and one meta key of its own, the import\'s', array( preg_match_all( '/WPCPM_Mentor_Application::store\(/', $code ), preg_match_all( '/WPCPM_Mentor_Application::decide\(/', $code ), preg_match_all( '/update_post_meta\(/', $code ), preg_match( '/update_post_meta\(\s*\$post_id,\s*self::META_IMPORTED,/', $code ) ), array( 1, 2, 1, 1 ) );
ck( 'and never the activation\'s Airtable key', preg_match( '/META_AIRTABLE|_wpcpm_mapp_airtable/', $code ), 0 );
ck( 'and no em dash or en dash', preg_match( '/\x{2014}|\x{2013}/u', $source ), 0 );

/*
 * Task A22: the import writes the selected applications once, on a rehearsal copy only.
 */

/** The applications this suite's site holds, by the Mentors record ID the import kept on each. */
function imported() {
	$out = array();
	foreach ( $GLOBALS['pmeta'] as $id => $meta ) {
		if ( isset( $meta[ WPCPM_People_Move::META_IMPORTED ] ) ) {
			$out[ (string) $meta[ WPCPM_People_Move::META_IMPORTED ] ] = $id;
		}
	}
	ksort( $out );
	return $out;
}

/** An application's history as event => list of array( at, actor ), in the order written. */
function history( $id ) {
	$out = array();
	foreach ( get_post_meta( $id, WPCPM_Mentor_Application::META_EVENT, false ) as $row ) {
		$out[ $row['event'] ][] = array( $row['at'], $row['actor'] );
	}
	return $out;
}

/** The writes recorded, less the Airtable client's own schema cache, by its name: every other transient stays. */
function site_writes() {
	return array_values(
		array_filter(
			$GLOBALS['writes'],
			static function ( $write ) {
				return ! ( 'set_transient' === $write[0] && WPCPM_Airtable::SCHEMA_TRANSIENT === $write[1] );
			}
		)
	);
}

/** The kinds of write recorded, each once, sorted. */
function write_kinds( array $writes ) {
	$kinds = array_values( array_unique( array_column( $writes, 0 ) ) );
	sort( $kinds );
	return $kinds;
}

/** The options written, by name, sorted, each with the autoload it was written with. */
function options_written( array $writes ) {
	$out = array();
	foreach ( $writes as $write ) {
		if ( in_array( $write[0], array( 'update_option', 'add_option' ), true ) ) {
			$out[ $write[1] ] = array_key_exists( $write[1], $GLOBALS['autoload'] ) ? $GLOBALS['autoload'][ $write[1] ] : 'unknown';
		}
	}
	ksort( $out );
	return $out;
}

/** Every meta key one post holds, across the suite's two meta stores (single values and rows), sorted. */
function meta_keys_of( $id ) {
	$keys = array_merge( array_keys( isset( $GLOBALS['pmeta'][ $id ] ) ? $GLOBALS['pmeta'][ $id ] : array() ), array_keys( isset( $GLOBALS['pmeta_rows'][ $id ] ) ? $GLOBALS['pmeta_rows'][ $id ] : array() ) );
	$keys = array_values( array_unique( $keys ) );
	sort( $keys );
	return $keys;
}

/**
 * Run the command with a stand-in client (false: hand none, as the wrapper does for --from), its two streams
 * caught: what WP-CLI was told, each stream, the error.
 */
function run_command( array $assoc, $client = null ) {
	$GLOBALS['cli'] = array();
	$streams        = array(
		'out' => fopen( 'php://memory', 'w+' ),
		'err' => fopen( 'php://memory', 'w+' ),
	);
	$property       = new ReflectionProperty( 'WPCPM_People_Move', 'streams' );
	if ( PHP_VERSION_ID < 80100 ) {
		$property->setAccessible( true );
	}
	$property->setValue( null, $streams );
	$error = '';
	try {
		WPCPM_People_Move::command( array(), $assoc, false === $client ? null : ( null !== $client ? $client : new Move_Client() ) );
	} catch ( People_Move_CLI_Stop $stop ) {
		$error = $stop->getMessage();
	}
	$property->setValue( null, array() );
	$out = array();
	foreach ( $streams as $name => $stream ) {
		rewind( $stream );
		$out[ $name ] = (string) stream_get_contents( $stream );
		fclose( $stream );
	}
	return array(
		'cli'   => $GLOBALS['cli'],
		'out'   => $out['out'],
		'err'   => $out['err'],
		'error' => $error,
		'text'  => implode( "\n", array_column( $GLOBALS['cli'], 1 ) ) . "\n" . $out['err'],
	);
}

/** A fresh site for a write: Mentor A's application alone, the fill's runs as given, nothing else stored. */
function fresh_site( $fill_ago = null ) {
	seed_site();
	seed_fill( $fill_ago );
	$GLOBALS['pmeta_rows']   = array();
	$GLOBALS['writes']       = array();
	$GLOBALS['insert_fails'] = null;
	$GLOBALS['temp_asks']    = 0;
	$GLOBALS['opts_read']    = array();
}

echo "\n=== may_write() and apply(): in release 1 the import writes only on a rehearsal copy ===\n";

$live = array( 'wpcpm_people_import_live', 'In this release the import writes only on a rehearsal copy. Run it with --dry-run here.' );

foreach ( array( 'production', 'staging' ) as $environment ) {
	fresh_site();
	$GLOBALS['env'] = $environment;
	ck( "with the environment {$environment}, may_write() refuses with its sentence", said( WPCPM_People_Move::may_write() ), $live );
	ck( "and apply() answers that refusal and writes nothing at all", array( said( WPCPM_People_Move::apply( $plan ) ), $GLOBALS['writes'], array_keys( $GLOBALS['posts'] ) ), array( $live, array(), array( 41 ) ) );
}
$GLOBALS['env'] = 'development';
ck( 'a development copy may write', WPCPM_People_Move::may_write(), true );
$GLOBALS['env'] = 'local';
ck( 'and so may a local copy', WPCPM_People_Move::may_write(), true );

// A copy is told by the constant itself (item 167): WordPress answers a variable of the shell, WP_ENVIRONMENT_TYPE,
// where no constant is defined, and the live site defines none. Each child run is this file with another constant.
$constant_run = static function ( $constant ) {
	$out = (string) shell_exec( 'WPCPM_PEOPLE_MOVE_CONSTANT=' . escapeshellarg( $constant ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
	return preg_match( '/^CHILD (.*)$/m', $out, $m ) ? json_decode( $m[1], true ) : $out;
};
$live_file    = array(
	'save'    => 'On the live site the read goes to standard output only: use --save=-.',
	'archive' => 'On the live site the archive goes to standard output only: use --archive=-.',
);
foreach ( array( 'none' => 'with no constant defined', 'production' => 'with the constant defined as production' ) as $constant => $how ) {
	ck(
		"the environment answering development {$how} is no copy: may_write() refuses, and --save and --archive take no file, nothing read and nothing written",
		$constant_run( $constant ),
		array(
			'may_write' => 'wpcpm_people_import_live',
			'save'      => $live_file['save'],
			'archive'   => $live_file['archive'],
			'files'     => array( false, false ),
		)
	);
}
ck( 'the constant defined as development, with the environment answering it, is a copy', $constant_run( 'development' ), array( 'may_write' => true, 'save' => 'A client was made.', 'archive' => 'A client was made.', 'files' => array( false, false ) ) );
ck( 'and this run\'s constant, local, with the environment answering local, is one too', WPCPM_People_Move::may_write(), true );

echo "\n=== apply() on a local copy: two selected applications, each once ===\n";

fresh_site();
$done = WPCPM_People_Move::apply( $plan );
$made = imported();
ck( 'it answers its counts: two written', $done, array( 'written' => 2, 'already' => 0, 'completed' => 0, 'failed' => 0, 'answers_dropped' => 0 ) );
ck( 'two applications, each under its Mentors record ID in the import\'s own key', array_keys( $made ), array( 'recMENT000000000B', 'recMENT000000000C' ) );

$b = $made['recMENT000000000B'];
$c = $made['recMENT000000000C'];
ck( 'each is a private application with no author', array( $GLOBALS['posts'][ $b ]->post_type, $GLOBALS['posts'][ $b ]->post_status, $GLOBALS['posts'][ $b ]->post_author, $GLOBALS['posts'][ $c ]->post_author ), array( WPCPM_Mentor_Application::POST_TYPE, 'private', 0, 0 ) );
ck( 'each at selected', array( $GLOBALS['pmeta'][ $b ][ WPCPM_Mentor_Application::META_STATE ], $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_STATE ] ), array( WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::STATE_SELECTED ) );
$history_b = history( $b );
ck( 'each with one submitted and one selected event', array( array_keys( $history_b ), count( $history_b[ WPCPM_Mentor_Application::EVENT_SUBMITTED ] ), count( $history_b[ WPCPM_Mentor_Application::EVENT_SELECTED ] ), array_keys( history( $c ) ) ), array( array( WPCPM_Mentor_Application::EVENT_SUBMITTED, WPCPM_Mentor_Application::EVENT_SELECTED ), 1, 1, array( WPCPM_Mentor_Application::EVENT_SUBMITTED, WPCPM_Mentor_Application::EVENT_SELECTED ) ) );
ck( 'the selection dated by the row\'s created time, actor 0', array( $history_b[ WPCPM_Mentor_Application::EVENT_SELECTED ][0], history( $c )[ WPCPM_Mentor_Application::EVENT_SELECTED ][0] ), array( array( strtotime( '2025-09-02T09:30:00.000Z' ), 0 ), array( strtotime( '2025-09-03T10:00:00.000Z' ), 0 ) ) );
ck( 'nothing in the activation\'s Airtable key', array( isset( $GLOBALS['pmeta'][ $b ][ WPCPM_Mentor_Application::META_AIRTABLE ] ), isset( $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_AIRTABLE ] ) ), array( false, false ) );
ck(
	'the answers, each through the application form\'s cleaner: the profile as its username, one country, the hours as the form keeps them, no institution',
	$GLOBALS['pmeta'][ $b ][ WPCPM_Mentor_Application::META_FIELDS ],
	array(
		'name'            => 'Mentor B',
		'email'           => 'Mentor.B@Example.org',
		'profile'         => 'mentor-two',
		'country'         => 'Poland',
		'teacher'         => 'No',
		'institution'     => '',
		'languages'       => array( 'English', 'Polish' ),
		'expertise'       => array( 'Core', 'Polyglots' ),
		'hours'           => '2.5',
		'sponsored'       => 'No',
		'sponsor_company' => '',
		'wants_sponsor'   => 'Yes',
		'gpl'             => true,
		'anything'        => 'A free-text answer, kept with the application.',
	)
);
ck( 'the privacy tick is no answer: it is the consent evidence, dated by the row, naming the row', $GLOBALS['pmeta'][ $b ][ WPCPM_Mentor_Application::META_CONSENT ], array( 'sentence' => 'Privacy Policy Compliance', 'url' => '', 'policy' => 0, 'modified' => '', 'at' => strtotime( '2025-09-02T09:30:00.000Z' ), 'ip' => '', 'agent' => '', 'source' => 'airtable', 'record' => 'recMENT000000000B' ) );
ck( 'a row with no tick records no consent, only the row it came from, and is stored all the same', $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_CONSENT ], array( 'source' => 'airtable', 'record' => 'recMENT000000000C' ) );
$imported_keys = array( WPCPM_Mentor_Application::META_CONSENT, WPCPM_Mentor_Application::META_EMAIL, WPCPM_Mentor_Application::META_EVENT, WPCPM_Mentor_Application::META_FIELDS, WPCPM_People_Move::META_IMPORTED, WPCPM_Mentor_Application::META_REFERENCE, WPCPM_Mentor_Application::META_SIGNALS, WPCPM_Mentor_Application::META_STATE );
sort( $imported_keys );
ck( 'each imported application holds exactly these meta keys, across both meta stores: store()\'s, decide()\'s and the import\'s own', array( meta_keys_of( $b ), meta_keys_of( $c ) ), array( $imported_keys, $imported_keys ) );
ck( 'and apply() wrote posts and post meta alone: no option, no transient, no account', write_kinds( site_writes() ), array( 'add_post_meta', 'delete_post_meta', 'update_post_meta', 'wp_insert_post' ) );
ck( 'a company kept beside an unanswered Sponsored is kept, as the form keeps it', array( $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_FIELDS ]['sponsor_company'], $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_FIELDS ]['sponsored'] ), array( 'Company A', '' ) );
ck( 'no signal is raised on an imported application', array( $GLOBALS['pmeta'][ $b ][ WPCPM_Mentor_Application::META_SIGNALS ], $GLOBALS['pmeta'][ $c ][ WPCPM_Mentor_Application::META_SIGNALS ] ), array( array(), array() ) );
ck( 'Mentor A\'s application, found by its address, is left as it is', array( isset( $GLOBALS['pmeta'][41][ WPCPM_People_Move::META_IMPORTED ] ), isset( $GLOBALS['pmeta'][41][ WPCPM_Mentor_Application::META_STATE ] ) ), array( false, false ) );

$GLOBALS['writes'] = array();
$again             = WPCPM_People_Move::apply( $plan );
ck( 'a second apply() of the same plan writes none, and writes nothing at all', array( $again, $GLOBALS['writes'], imported() ), array( array( 'written' => 0, 'already' => 2, 'completed' => 0, 'failed' => 0, 'answers_dropped' => 0 ), array(), $made ) );

// The second run asks the site, never the plan: a plan made before the first run still lists both as to be written.
$by_address = $plan;
fresh_site();
$GLOBALS['posts'][60] = new WP_Post( array( 'ID' => 60, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][60] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'MENTOR.C@EXAMPLE.ORG' ) );
$found                = WPCPM_People_Move::apply( $by_address );
ck( 'an application of the address made since the plan, in another case and with no import key, is found by its address: C left, B written', array( $found['written'], $found['already'], array_keys( imported() ), isset( $GLOBALS['pmeta'][60][ WPCPM_People_Move::META_IMPORTED ] ) ), array( 1, 1, array( 'recMENT000000000B' ), false ) );

fresh_site();
$GLOBALS['posts'][61] = new WP_Post( array( 'ID' => 61, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][61] = array( WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'mentor.c@example.org.example.test' ) );
ck( 'an address that only starts like the row\'s is another address', WPCPM_People_Move::apply( $plan )['written'], 2 );

echo "\n=== A run stopped part way, run again, writes the rest only ===\n";

fresh_site();
$GLOBALS['insert_fails'] = 1;
$first                   = WPCPM_People_Move::apply( $plan );
ck( 'a run whose second insert is refused writes the first and counts the second failed', array( $first['written'], $first['failed'], array_keys( imported() ) ), array( 1, 1, array( 'recMENT000000000B' ) ) );
$GLOBALS['insert_fails'] = null;
$rest                    = WPCPM_People_Move::apply( $plan );
ck( 'run again, it writes the second only', array( $rest['written'], $rest['already'], array_keys( imported() ), count( $GLOBALS['posts'] ) ), array( 1, 1, array( 'recMENT000000000B', 'recMENT000000000C' ), 3 ) );

// A run that died between the insert and the selection left an application at new under its import key.
fresh_site();
$GLOBALS['posts'][70] = new WP_Post( array( 'ID' => 70, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][70] = array(
	WPCPM_Mentor_Application::META_FIELDS => array( 'email' => 'Mentor.B@Example.org' ),
	WPCPM_Mentor_Application::META_STATE  => WPCPM_Mentor_Application::STATE_NEW,
	WPCPM_People_Move::META_IMPORTED      => 'recMENT000000000B',
);
$finished             = WPCPM_People_Move::apply( $plan );
ck( 'an application the import left at new is selected now, dated by its row, and no second one is made', array( $finished['completed'], $finished['written'], $GLOBALS['pmeta'][70][ WPCPM_Mentor_Application::META_STATE ], history( 70 )[ WPCPM_Mentor_Application::EVENT_SELECTED ][0], imported() ), array( 1, 1, WPCPM_Mentor_Application::STATE_SELECTED, array( strtotime( '2025-09-02T09:30:00.000Z' ), 0 ), array( 'recMENT000000000B' => 70, 'recMENT000000000C' => imported()['recMENT000000000C'] ) ) );
$GLOBALS['pmeta'][70][ WPCPM_Mentor_Application::META_STATE ] = WPCPM_Mentor_Application::STATE_DECLINED;
ck( 'one an Administrator decided since is left as it is', array( WPCPM_People_Move::apply( $plan ), $GLOBALS['pmeta'][70][ WPCPM_Mentor_Application::META_STATE ] ), array( array( 'written' => 0, 'already' => 2, 'completed' => 0, 'failed' => 0, 'answers_dropped' => 0 ), WPCPM_Mentor_Application::STATE_DECLINED ) );
$GLOBALS['pmeta'][71] = array( WPCPM_People_Move::META_IMPORTED => 'recMENT000000000c' );
$GLOBALS['posts'][71] = new WP_Post( array( 'ID' => 71, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
unset( $GLOBALS['posts'][ imported()['recMENT000000000C'] ] );
ck( 'an import key one letter case apart is another row\'s: compared exactly, in PHP', WPCPM_People_Move::apply( $plan )['written'], 1 );

echo "\n=== No address, refused answers ===\n";

fresh_site();
$no_address = WPCPM_People_Move::apply( $twice_plan );
$made       = imported();
ck( 'a row with no address is stored without failing', array( $no_address['written'], $no_address['failed'], isset( $made['recMENT00000000NA'] ) ? $GLOBALS['pmeta'][ $made['recMENT00000000NA'] ][ WPCPM_Mentor_Application::META_FIELDS ]['email'] : null ), array( 3, 0, '' ) );
ck( 'and a second run finds it by its import key alone', WPCPM_People_Move::apply( $twice_plan ), array( 'written' => 0, 'already' => 3, 'completed' => 0, 'failed' => 0, 'answers_dropped' => 0 ) );

fresh_site();
$odd_answers                                             = $plan;
$odd_answers['applications']                             = array( 'recMENT000000000C' => $plan['applications']['recMENT000000000C'] );
$odd_answers['applications']['recMENT000000000C']['fields'] = array_merge(
	$plan['applications']['recMENT000000000C']['fields'],
	array(
		'hours'     => 99,
		'country'   => array( 'Atlantis' ),
		'anything'  => 'Uses <b> in a sentence.',
		'languages' => array( 'English', 'Klingon' ),
		'teacher'   => 'Maybe',
		'email'     => 'not an address',
	)
);
$dropped     = WPCPM_People_Move::apply( $odd_answers );
$odd_fields  = $GLOBALS['pmeta'][ imported()['recMENT000000000C'] ][ WPCPM_Mentor_Application::META_FIELDS ];
ck( 'an answer the form would refuse is left out and counted, a list item its own list drops among them, and the application is stored; an address blanked by apply() is not one of them (the plan\'s no_address counts it)', array( $dropped['written'], $dropped['answers_dropped'] ), array( 1, 5 ) );
ck( 'each left empty: the hours, the country, the free text, the answer to a choice, the address', array( $odd_fields['hours'], $odd_fields['country'], $odd_fields['anything'], $odd_fields['teacher'], $odd_fields['email'] ), array( '', '', '', '', '' ) );
ck( 'a list keeps what the form offers and drops the rest, as the form does', $odd_fields['languages'], array( 'English' ) );

// A row whose address plan() blanked is counted once, by the plan's no_address, and never again by apply().
fresh_site();
$blanked_done = WPCPM_People_Move::apply( $odd_plan );
ck( 'an address plan() blanked is counted once: no_address in the plan, nothing in what apply() answers', array( $odd_plan['counts']['no_address'], $blanked_done['written'], $blanked_done['answers_dropped'] ), array( 2, 2, 0 ) );

echo "\n=== The command: a dry run, a write run, --yes, --save=- ===\n";

$GLOBALS['env'] = 'production';
fresh_site();
$client  = new Move_Client();
$dry     = run_command( array( 'dry-run' => true ), $client );
ck( 'a dry run on a live-like site with no fill at all reads, plans and prints, and asks no fill', array( $dry['error'], in_array( WPCPM_People_Fill::OPT_RUNS, $GLOBALS['opts_read'], true ), count( $client->asked ) > 0 ), array( '', false, true ) );
ck( 'it ends with the dry run\'s line', end( $dry['cli'] ), array( 'success', 'Dry run: nothing was written.' ) );
ck( 'it prints the summary, line for line', array_slice( array_column( $dry['cli'], 1 ), 0, -1 ), WPCPM_People_Move::summary( WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client() ) ) ) );
ck( 'and writes nothing on the site', site_writes(), array() );

$GLOBALS['opts_read'] = array();
$live_client          = new Move_Client();
$live_run             = run_command( array( 'yes' => true ), $live_client );
ck( 'a write run on a live-like site stops with the refusal, before any read and before the fill is asked', array( $live_run['error'], $live_client->asked, in_array( WPCPM_People_Fill::OPT_RUNS, $GLOBALS['opts_read'], true ), site_writes() ), array( $live[1], array(), false, array() ) );

$GLOBALS['env'] = 'local';
fresh_site( 45 * 60 );
$stale_client = new Move_Client();
$stale_run    = run_command( array( 'yes' => true ), $stale_client );
ck( 'on a local copy, a write run beside a fill 45 minutes old stops with ready()\'s refusal, before any read', array( $stale_run['error'], $stale_client->asked, site_writes() ), array( $stale[1], array(), array() ) );

fresh_site( 5 * 60 );
$no_yes = run_command( array() );
ck( 'a write run without --yes prints the summary, writes nothing and says so', array( $no_yes['error'], end( $no_yes['cli'] ), site_writes(), imported() ), array( '', array( 'log', 'Nothing was written. Run the command again with --yes to write it.' ), array(), array() ) );
ck( 'it asked no question that would wait for a person', in_array( 'confirm', array_column( $no_yes['cli'], 0 ), true ), false );

fresh_site( 5 * 60 );
$yes = run_command( array( 'yes' => true ) );
ck( 'a write run with --yes beside a fresh fill writes the two applications', array( $yes['error'], array_keys( imported() ) ), array( '', array( 'recMENT000000000B', 'recMENT000000000C' ) ) );
ck( 'and ends with what it wrote', end( $yes['cli'] ), array( 'success', 'Written: 2 applications are made and selected; 0 were on the site already, each left as it is; 0 left half written by an earlier run are finished.' ) );
$yes_again = run_command( array( 'yes' => true ) );
ck( 'run again, its plan finds both by their address (and Mentor A\'s) and it writes none', array( $yes_again['error'], false !== strpos( $yes_again['text'], '3 Mentors rows whose address already has an application, each left as it is.' ), end( $yes_again['cli'] ), count( imported() ) ), array( '', true, array( 'success', 'Written: 0 applications are made and selected; 0 were on the site already, each left as it is; 0 left half written by an earlier run are finished.' ), 2 ) );

fresh_site();
$GLOBALS['env'] = 'production';
$piped          = run_command( array( 'dry-run' => true, 'save' => '-' ) );
$piped_json     = json_decode( $piped['out'], true );
ck( '--dry-run --save=- writes the read to standard output', array( $piped['error'], is_array( $piped_json ), isset( $piped_json['tables']['mentors']['recMENT000000000B'] ) ), array( '', true, true ) );
ck( 'with every attachment without its link', false !== strpos( (string) json_encode( attachment_cells( $piped_json ) ), 'http' ), false );
ck( 'and the summary to standard error, with the dry run\'s line, and nothing through WP-CLI\'s log', array( explode( "\n", trim( $piped['err'] ) ), $piped['cli'] ), array( array_merge( WPCPM_People_Move::summary( WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client() ) ) ), array( 'Dry run: nothing was written.' ) ), array() ) );
ck( 'no file named "-" is written anywhere', array( file_exists( getcwd() . '/-' ), file_exists( $GLOBALS['tmp'] . '-' ) ), array( false, false ) );
ck( 'and nothing on the site', site_writes(), array() );

// On the live site a saved read goes to standard output only (items 125 and 167): a file name is refused before any read.
unlink( $GLOBALS['tmp'] . 'read.json' );
$live_save_client = new Move_Client();
$live_save        = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), $live_save_client );
ck( 'on a live-like site, --dry-run --save=<file> is refused before any read, and no file is written', array( $live_save['error'], $live_save_client->asked, file_exists( $GLOBALS['tmp'] . 'read.json' ) ), array( 'On the live site the read goes to standard output only: use --save=-.', array(), false ) );
$live_write_save = run_command( array( 'yes' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), $live_save_client );
ck( 'and so is a write run with --save=<file>, before any read', array( $live_write_save['error'], $live_save_client->asked, file_exists( $GLOBALS['tmp'] . 'read.json' ) ), array( 'On the live site the read goes to standard output only: use --save=-.', array(), false ) );

$GLOBALS['env'] = 'local';
$saved_run      = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ) );
ck( 'on a copy, --dry-run --save=<file> saves the read and says where', array( $saved_run['error'], is_array( WPCPM_People_Move::read_file( $GLOBALS['tmp'] . 'read.json' ) ), $saved_run['cli'][0] ), array( '', true, array( 'log', 'The read is saved in ' . $GLOBALS['tmp'] . 'read.json, for your account alone.' ) ) );
$again_save_client = new Move_Client();
$saved_again       = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), $again_save_client );
ck( 'and run again at the same name, it is refused and the file is as it was', array( $saved_again['error'], is_array( WPCPM_People_Move::read_file( $GLOBALS['tmp'] . 'read.json' ) ) ), array( 'That file is already there. Choose another name, or remove it first.', true ) );
ck( 'refused before Airtable is read: the name taken asks no request', $again_save_client->asked, array() );
$nowhere_save_client = new Move_Client();
$nowhere_save        = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'nowhere/read.json' ), $nowhere_save_client );
ck( 'a folder that does not exist is refused before Airtable is read too', array( $nowhere_save['error'], $nowhere_save_client->asked ), array( 'That folder does not exist. Make it first, for your account alone.', array() ) );
$repo_save_client = new Move_Client();
$repo_save        = run_command( array( 'dry-run' => true, 'save' => $GLOBALS['tmp'] . 'repo/exports/read.json' ), $repo_save_client );
ck( 'and so is a place in a repository or on the site', array( $repo_save['error'], $repo_save_client->asked, file_exists( $GLOBALS['tmp'] . 'repo/exports/read.json' ) ), array( 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.', array(), false ) );
$repo_write_client = new Move_Client();
$repo_write        = run_command( array( 'yes' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), $repo_write_client );
ck( 'a write run at a name taken is refused before Airtable is read as well', array( $repo_write['error'], $repo_write_client->asked ), array( 'That file is already there. Choose another name, or remove it first.', array() ) );

fresh_site();
$from_client = new Move_Client();
$from_run    = run_command( array( 'from' => $GLOBALS['tmp'] . 'read.json', 'yes' => true ), $from_client );
ck( 'on a local copy, a write run from a saved read needs no fill, reads nothing from Airtable, and writes', array( $from_run['error'], $from_client->asked, array_keys( imported() ) ), array( '', array(), array( 'recMENT000000000B', 'recMENT000000000C' ) ) );

foreach ( array( 'skip-comments', 'comments-only', 'archive-everything' ) as $option ) {
	$refused = run_command( array( 'dry-run' => true, $option => true ) );
	ck( "--{$option} is no option of this release: refused before anything is read", array( $refused['error'], count( $refused['cli'] ) ), array( "The import has no option --{$option}.", 1 ) );
}
ck( 'the class names neither --skip-comments nor --comments-only', preg_match( '/skip-comments|comments-only/', $source ), 0 );
ck( '--save with no file is refused', run_command( array( 'dry-run' => true, 'save' => true ) )['error'], 'Name the file to save the read in, or - for standard output.' );

echo "\n=== --since-last: only the rows changed since the last write run ===\n";

$seen_option = 'wpcpm_people_import_seen';
fresh_site( 5 * 60 );
$GLOBALS['opts_read'] = array();
run_command( array( 'dry-run' => true ) );
ck( 'a dry run writes no record of what it saw', array_key_exists( $seen_option, $GLOBALS['opts'] ), false );
$first_plan = WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client(), array( 'since' => true ) ) );
$first_text = implode( "\n", WPCPM_People_Move::summary( $first_plan ) );
ck( 'with no run written here, --since-last leaves nothing out, and says every row counts as changed', array( $first_plan['since'], $first_plan['since_written'], $first_plan['counts']['unchanged'], $first_plan['counts']['mentors_rows'], false !== strpos( $first_text, 'No run has written here yet, so every row counts as changed.' ) ), array( true, false, 0, 9, true ) );
ck( 'and says nothing of rows left out since a last write run', preg_match( '/left out|since the last write run/', $first_text ), 0 );
run_command( array( 'yes' => true ) );
$seen = isset( $GLOBALS['opts'][ $seen_option ] ) ? $GLOBALS['opts'][ $seen_option ] : array();
ck( 'a write run records each row\'s hash, per table, with autoload off', array( array_map( 'count', $seen ), $GLOBALS['autoload'][ $seen_option ] ?? null ), array( array( 'students' => 3, 'reports' => 1, 'feedback' => 2, 'mentors' => 9 ), false ) );
ck( 'each a hash of 32 characters, under its record ID: no name, no address, no answer', array( count( array_filter( array_merge( ...array_values( array_map( 'array_values', $seen ) ) ), static function ( $hash ) { return 1 === preg_match( '/\A[0-9a-f]{32}\z/', $hash ); } ) ), preg_match( '/example\.org|Mentor [A-H]|Student [A-C]/', (string) json_encode( $seen ) ) ), array( 15, 0 ) );

$unchanged      = WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client(), array( 'since' => true ) ) );
$unchanged_text = implode( "\n", WPCPM_People_Move::summary( $unchanged ) );
ck( 'with no row changed, the plan is empty', array( $unchanged['since'], $unchanged['applications'], $unchanged['already'], $unchanged['archived_mentors'], $unchanged['counts']['mentors_rows'], $unchanged['counts']['students_rows'], $unchanged['counts']['unchanged'] ), array( true, array(), array(), array(), 0, 0, 15 ) );
ck( 'and the summary says so', false !== strpos( $unchanged_text, 'No row has changed since the last write run, so there is nothing to plan.' ), true );

$mentors_table = $GLOBALS['tables']['mentors_table'];
$reports_table = $GLOBALS['tables']['reports_table'];
$kept_base     = $GLOBALS['base'];
$GLOBALS['base'][ $mentors_table ][2]['fields']['Sponsor company'] = 'Company B';
$GLOBALS['base'][ $reports_table ][0]['fields']['Practical: Style Book - Screenshot'][0]['url'] = 'https://v5.airtableusercontent.example.org/a-fresh-link.png';
$changed       = WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client(), array( 'since' => true ) ) );
ck( 'with one row changed, the plan holds that row alone', array( $changed['counts']['mentors_rows'], $changed['counts']['students_rows'] + $changed['counts']['reports_rows'] + $changed['counts']['feedback_rows'], $changed['counts']['unchanged'], array_keys( $changed['already'] ), $changed['applications'] ), array( 1, 0, 14, array( 'recMENT000000000C' ), array() ) );
ck( 'a fresh link to the same file is no change: links are left out of the hash', $changed['counts']['reports_rows'], 0 );
ck( 'its summary says how many rows were left out as unchanged, and not that no run has written', array( false !== strpos( implode( "\n", WPCPM_People_Move::summary( $changed ) ), '14 rows are left out: they have not changed since the last write run.' ), false !== strpos( implode( "\n", WPCPM_People_Move::summary( $changed ) ), 'No run has written here yet' ), $changed['since_written'] ), array( true, false, true ) );
ck( 'a read without --since-last holds every row and no since mark', array( count( WPCPM_People_Move::read( new Move_Client() )['tables']['mentors'] ), WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client() ) )['since'] ), array( 9, false ) );
$since_run = run_command( array( 'since-last' => true, 'yes' => true ) );
ck( 'a write run with --since-last records the rows it read and keeps the others', array( $since_run['error'], array_map( 'count', $GLOBALS['opts'][ $seen_option ] ), $GLOBALS['opts'][ $seen_option ]['mentors']['recMENT000000000C'] !== $seen['mentors']['recMENT000000000C'], $GLOBALS['opts'][ $seen_option ]['mentors']['recMENT000000000B'] === $seen['mentors']['recMENT000000000B'] ), array( '', array( 'students' => 3, 'reports' => 1, 'feedback' => 2, 'mentors' => 9 ), true, true ) );
ck( 'after it, nothing has changed', WPCPM_People_Move::plan( WPCPM_People_Move::read( new Move_Client(), array( 'since' => true ) ) )['counts']['unchanged'], 15 );
$from_since = run_command( array( 'from' => $GLOBALS['tmp'] . 'read.json', 'since-last' => true, 'dry-run' => true ) );
ck( '--since-last applies to a saved read too: the saved read predates the change, so one row is new to it', false !== strpos( $from_since['text'], '14 rows are left out' ), true );
$GLOBALS['base'] = $kept_base;

fresh_site( 5 * 60 );
$GLOBALS['insert_fails'] = 0;
$failed_run              = run_command( array( 'yes' => true ) );
ck( 'a write run where an application failed stops with an error and records nothing it saw', array( $failed_run['error'], array_key_exists( $seen_option, $GLOBALS['opts'] ) ), array( 'Not everything was written: run the command again to write the rest. 2 applications could not be written.', false ) );
$GLOBALS['insert_fails'] = null;

echo "\n=== --files: counted on a dry run, listed and fetched on a write run ===\n";

$files_option = WPCPM_People_Files::OPT;
fresh_site( 5 * 60 );
$dry_files = run_command( array( 'dry-run' => true, 'files' => true ) );
ck( 'a dry run counts the files of the rows read, lists none and fetches none', array( $dry_files['error'], false !== strpos( $dry_files['text'], '1 file in the Students Reports rows read. A write run with --files lists and fetches it.' ), array_key_exists( $files_option, $GLOBALS['opts'] ), $GLOBALS['temp_asks'] ), array( '', true, false, 0 ) );
$GLOBALS['writes'] = array();
$write_files       = run_command( array( 'yes' => true, 'files' => true ) );
$listed            = isset( $GLOBALS['opts'][ $files_option ] ) ? $GLOBALS['opts'][ $files_option ] : array();
ck( 'a write run lists every attachment of the file columns of the rows read', array( $write_files['error'], array_keys( $listed ), isset( $listed['attSTYLEBOOK00001'] ) ? $listed['attSTYLEBOOK00001']['row'] : '' ), array( '', array( 'attSTYLEBOOK00001' ), 'recREPO00000000A1' ) );
ck( 'and calls fetch_listed() once', $GLOBALS['temp_asks'], 1 );
ck( 'it says what it listed in numbers, and that this copy fetches none', array( false !== strpos( $write_files['text'], 'Files: 1 new file is listed, 0 are fetched, 0 failed, 1 is still waiting.' ), false !== strpos( $write_files['text'], 'A rehearsal copy fetches no file: the listed files wait for the live site\'s fill.' ) ), array( true, true ) );
ck( 'no file\'s name is printed', preg_match( '/style-book|question-b|feedback\.pdf/', $write_files['text'] . $dry_files['text'] ), 0 );
fresh_site( 5 * 60 );
$no_files = run_command( array( 'yes' => true ) );
ck( 'without --files, a write run neither lists nor fetches', array( $no_files['error'], array_key_exists( $files_option, $GLOBALS['opts'] ), $GLOBALS['temp_asks'], false !== strpos( $no_files['text'], 'file' ) ), array( '', false, 0, false ) );
fresh_site();
$saved_files = run_command( array( 'from' => $GLOBALS['tmp'] . 'read.json', 'yes' => true, 'files' => true ) );
ck( 'a write run from a saved read counts its files and lists none: a saved read holds no link', array( $saved_files['error'], false !== strpos( $saved_files['text'], '1 file in the Students Reports rows of this saved read, which holds no link to it: nothing is listed or fetched.' ), array_key_exists( $files_option, $GLOBALS['opts'] ), $GLOBALS['temp_asks'] ), array( '', true, false, 0 ) );

echo "\n=== A run stopped after store() and before the import key is finished by the next (item 105) ===\n";

fresh_site();
$GLOBALS['meta_refuses'] = WPCPM_People_Move::META_IMPORTED;
$unkeyed                 = WPCPM_People_Move::apply( $plan );
$GLOBALS['meta_refuses'] = '';
$stored_ids              = array_values( array_diff( array_keys( $GLOBALS['posts'] ), array( 41 ) ) );
ck( 'with the import key refused, both applications are stored at new, unkeyed, and counted failed', array( $unkeyed['failed'], $unkeyed['written'], count( $stored_ids ), imported(), array_map( static function ( $id ) { return $GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_STATE ]; }, $stored_ids ) ), array( 2, 0, 2, array(), array( WPCPM_Mentor_Application::STATE_NEW, WPCPM_Mentor_Application::STATE_NEW ) ) );
ck( 'each carries its row in the consent evidence, written by store() itself', array_map( static function ( $id ) { return $GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Application::META_CONSENT ]['record']; }, $stored_ids ), array( 'recMENT000000000B', 'recMENT000000000C' ) );
$finish = WPCPM_People_Move::apply( $plan );
ck( 'the next run finds each by its evidence\'s record, before its address: the key written, then selected, counted completed, none made again', array( $finish, count( $GLOBALS['posts'] ), imported() ), array( array( 'written' => 0, 'already' => 0, 'completed' => 2, 'failed' => 0, 'answers_dropped' => 0 ), 3, array( 'recMENT000000000B' => $stored_ids[0], 'recMENT000000000C' => $stored_ids[1] ) ) );
ck( 'each now at selected, dated by its row, actor 0', array( $GLOBALS['pmeta'][ $stored_ids[0] ][ WPCPM_Mentor_Application::META_STATE ], history( $stored_ids[0] )[ WPCPM_Mentor_Application::EVENT_SELECTED ][0] ), array( WPCPM_Mentor_Application::STATE_SELECTED, array( strtotime( '2025-09-02T09:30:00.000Z' ), 0 ) ) );
ck( 'a third run writes nothing', array( WPCPM_People_Move::apply( $plan )['already'], count( $GLOBALS['posts'] ) ), array( 2, 3 ) );

// With no address there is nothing else to find it by: the evidence's record alone.
fresh_site();
$GLOBALS['meta_refuses'] = WPCPM_People_Move::META_IMPORTED;
WPCPM_People_Move::apply( $twice_plan );
$GLOBALS['meta_refuses'] = '';
$no_address_finish       = WPCPM_People_Move::apply( $twice_plan );
ck( 'a row with no address stopped the same way is finished, never stored twice', array( $no_address_finish['completed'], $no_address_finish['written'], count( $GLOBALS['posts'] ), isset( imported()['recMENT00000000NA'] ) ), array( 3, 0, 4, true ) );

fresh_site();
$GLOBALS['meta_refuses'] = WPCPM_People_Move::META_IMPORTED;
WPCPM_People_Move::apply( $plan );
$GLOBALS['meta_refuses'] = '';
$decided_id              = max( array_keys( $GLOBALS['posts'] ) );
$GLOBALS['pmeta'][ $decided_id ][ WPCPM_Mentor_Application::META_STATE ] = WPCPM_Mentor_Application::STATE_DECLINED;
$decided                 = WPCPM_People_Move::apply( $plan );
ck( 'one an Administrator decided since is left as it is, unkeyed; the other is finished', array( $decided['completed'], $decided['already'], $GLOBALS['pmeta'][ $decided_id ][ WPCPM_Mentor_Application::META_STATE ], isset( $GLOBALS['pmeta'][ $decided_id ][ WPCPM_People_Move::META_IMPORTED ] ) ), array( 1, 1, WPCPM_Mentor_Application::STATE_DECLINED, false ) );

fresh_site();
foreach ( array( 80 => array( 'source' => 'airtable', 'record' => 'recMENT000000000b' ), 81 => array( 'record' => 'recMENT000000000C' ) ) as $id => $evidence ) {
	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
	$GLOBALS['pmeta'][ $id ] = array( WPCPM_Mentor_Application::META_STATE => WPCPM_Mentor_Application::STATE_NEW, WPCPM_Mentor_Application::META_CONSENT => $evidence );
}
$exact = WPCPM_People_Move::apply( $plan );
ck( 'an evidence record one letter case apart, or with no source of the import\'s, finds nothing: compared exactly', array( $exact['written'], $exact['completed'], $GLOBALS['pmeta'][80][ WPCPM_Mentor_Application::META_STATE ], $GLOBALS['pmeta'][81][ WPCPM_Mentor_Application::META_STATE ] ), array( 2, 0, WPCPM_Mentor_Application::STATE_NEW, WPCPM_Mentor_Application::STATE_NEW ) );

fresh_site();
$GLOBALS['posts'][82] = new WP_Post( array( 'ID' => 82, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][82] = array( WPCPM_Mentor_Application::META_STATE => WPCPM_Mentor_Application::STATE_NEW, WPCPM_Mentor_Application::META_CONSENT => array( 'source' => 'site', 'record' => 'recMENT000000000C' ) );
$other_source         = WPCPM_People_Move::apply( $plan );
ck( 'evidence whose source is not the import\'s (the site\'s own form), carrying a record, is never matched', array( $other_source['written'], $other_source['completed'], $GLOBALS['pmeta'][82][ WPCPM_Mentor_Application::META_STATE ], isset( $GLOBALS['pmeta'][82][ WPCPM_People_Move::META_IMPORTED ] ) ), array( 2, 0, WPCPM_Mentor_Application::STATE_NEW, false ) );

// Two applications carry one row's record in their evidence: the older one an Administrator declined, the newer
// one half written (at new, never selected, no import key). The half-written one is finished, whatever their IDs.
fresh_site();
$GLOBALS['posts'][83] = new WP_Post( array( 'ID' => 83, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['posts'][84] = new WP_Post( array( 'ID' => 84, 'post_type' => WPCPM_Mentor_Application::POST_TYPE, 'post_status' => 'private' ) );
$GLOBALS['pmeta'][83] = array( WPCPM_Mentor_Application::META_STATE => WPCPM_Mentor_Application::STATE_DECLINED, WPCPM_Mentor_Application::META_CONSENT => array( 'source' => 'airtable', 'record' => 'recMENT000000000B' ) );
$GLOBALS['pmeta'][84] = array( WPCPM_Mentor_Application::META_STATE => WPCPM_Mentor_Application::STATE_NEW, WPCPM_Mentor_Application::META_CONSENT => array( 'source' => 'airtable', 'record' => 'recMENT000000000B' ) );
$two_evidence         = WPCPM_People_Move::apply( $plan );
ck( 'of two applications naming one row in their evidence, the half-written one is finished, not the lower ID', array( $two_evidence['completed'], $two_evidence['written'], $GLOBALS['pmeta'][84][ WPCPM_Mentor_Application::META_STATE ], imported()['recMENT000000000B'] ?? 0 ), array( 1, 1, WPCPM_Mentor_Application::STATE_SELECTED, 84 ) );
ck( 'and the other is left as it is, unkeyed', array( $GLOBALS['pmeta'][83][ WPCPM_Mentor_Application::META_STATE ], isset( $GLOBALS['pmeta'][83][ WPCPM_People_Move::META_IMPORTED ] ) ), array( WPCPM_Mentor_Application::STATE_DECLINED, false ) );
ck( 'a second run finds the finished one by its key and writes nothing', array( WPCPM_People_Move::apply( $plan ), count( $GLOBALS['posts'] ) ), array( array( 'written' => 0, 'already' => 2, 'completed' => 0, 'failed' => 0, 'answers_dropped' => 0 ), 4 ) );

echo "\n=== Mentor activation on: the import refuses on a rehearsal copy too (item 104) ===\n";

$activation = array( 'wpcpm_people_import_activation', 'Turn off mentor activation on this copy first: with it on, the Mentor Status Checker would act on the applications the import writes.' );
fresh_site( 5 * 60 );
$GLOBALS['env'] = 'local';
foreach ( array( true, '1', 1 ) as $on ) {
	$GLOBALS['tables']['mentor_activation_enabled'] = $on;
	ck( 'with mentor activation on (' . var_export( $on, true ) . '), may_write() refuses on a local copy', said( WPCPM_People_Move::may_write() ), $activation );
}
ck( 'and apply() answers it and writes nothing', array( said( WPCPM_People_Move::apply( $plan ) ), $GLOBALS['writes'] ), array( $activation, array() ) );
$activation_client = new Move_Client();
$activation_run    = run_command( array( 'yes' => true ), $activation_client );
ck( 'a write run stops with it before any read', array( $activation_run['error'], $activation_client->asked, site_writes() ), array( $activation[1], array(), array() ) );
ck( 'a dry run goes on', run_command( array( 'dry-run' => true ) )['error'], '' );
$GLOBALS['env'] = 'production';
ck( 'on a live-like site the live refusal comes first', said( WPCPM_People_Move::may_write() ), $live );
$GLOBALS['env'] = 'local';
foreach ( array( false, '', '0', 0 ) as $off ) {
	$GLOBALS['tables']['mentor_activation_enabled'] = $off;
	ck( 'with it off (' . var_export( $off, true ) . '), a local copy may write', WPCPM_People_Move::may_write(), true );
}
unset( $GLOBALS['tables']['mentor_activation_enabled'] );
ck( 'and with the setting never saved', WPCPM_People_Move::may_write(), true );

echo "\n=== A link name unread stops a write run before apply() (item 105) ===\n";

$links_refusal = array( 'wpcpm_people_import_links', 'Some linked names could not be read from Airtable, so nothing was written. Run the command again.' );
fresh_site( 5 * 60 );
$GLOBALS['transients'] = array();
$GLOBALS['schema_ok']  = false;
$links_run             = run_command( array( 'yes' => true ) );
ck( 'a write run whose read named no link stops with the refusal and writes nothing', array( $links_run['error'], imported(), site_writes() ), array( $links_refusal[1], array(), array() ) );
fresh_site( 5 * 60 );
$GLOBALS['transients'] = array();
$links_no_yes          = run_command( array() );
ck( 'without --yes too, a write run with a link name unread prints the links refusal, not the --yes line', array( $links_no_yes['error'], false !== strpos( $links_no_yes['text'], 'Run the command again with --yes' ), imported(), site_writes() ), array( $links_refusal[1], false, array(), array() ) );
$links_dry = run_command( array( 'dry-run' => true ) );
ck( 'a dry run goes on, and says how many link columns were unread', array( $links_dry['error'], false !== strpos( $links_dry['text'], '2 of the two link columns, Languages and Country, could not be named in this read.' ) ), array( '', true ) );
$GLOBALS['schema_ok'] = true;
ck( 'apply() refuses a plan with an unread link too, and writes nothing', array( said( WPCPM_People_Move::apply( WPCPM_People_Move::plan( $read_no_schema ) ) ), imported() ), array( $links_refusal, array() ) );

echo "\n=== The options release 1 refuses together (item 105) ===\n";

fresh_site( 5 * 60 );
$together_client = new Move_Client();
$together        = run_command( array( 'dry-run' => true, 'since-last' => true, 'save' => $GLOBALS['tmp'] . 'read.json' ), $together_client );
ck( '--save with --since-last is refused before any read', array( $together['error'], $together_client->asked ), array( 'A saved read is always whole. Run --save without --since-last.', array() ) );
ck( 'and --save=- with it too', run_command( array( 'dry-run' => true, 'since-last' => true, 'save' => '-' ) )['error'], 'A saved read is always whole. Run --save without --since-last.' );
$pipe_client = new Move_Client();
$pipe_write  = run_command( array( 'save' => '-', 'yes' => true ), $pipe_client );
ck( '--save=- without --dry-run is refused before any read', array( $pipe_write['error'], $pipe_client->asked, $pipe_write['out'] ), array( '--save=- is for a dry run. Add --dry-run.', array(), '' ) );
foreach ( array( false, '', '0', 'no' ) as $value ) {
	$present = run_command( array( 'dry-run' => $value, 'yes' => true ) );
	ck( '--dry-run is read by its presence: given as ' . var_export( $value, true ) . ', nothing is written', array( $present['error'], end( $present['cli'] ), imported() ), array( '', array( 'success', 'Dry run: nothing was written.' ), array() ) );
}

echo "\n=== --from takes no client (the wrapper hands none) ===\n";

$GLOBALS['no_client'] = true;
$no_client_run        = run_command( array( 'from' => $GLOBALS['tmp'] . 'read.json', 'dry-run' => true ), false );
ck( 'a --from run with no client makes none', $no_client_run['error'], '' );
$no_client_write = run_command( array( 'from' => $GLOBALS['tmp'] . 'read.json', 'yes' => true ), false );
ck( 'nor does a --from write run, and it writes', array( $no_client_write['error'], count( imported() ) ), array( '', 2 ) );
ck( 'the stand-in does stop a run that makes one: a read of Airtable with no client handed', run_command( array( 'dry-run' => true ), false )['error'], 'A client was made.' );
$GLOBALS['no_client'] = false;

echo "\n=== What a write run writes, exactly ===\n";

fresh_site( 5 * 60 );
run_command( array( 'yes' => true ) );
ck( 'a write run writes one option, the seen record, with autoload off', options_written( site_writes() ), array( $seen_option => false ) );
ck( 'and otherwise posts and post meta alone', write_kinds( site_writes() ), array( 'add_post_meta', 'delete_post_meta', 'update_option', 'update_post_meta', 'wp_insert_post' ) );
fresh_site( 5 * 60 );
run_command( array( 'yes' => true, 'files' => true ) );
$expected_options = array( WPCPM_People_Files::OPT => false, $seen_option => false );
ksort( $expected_options );
ck( 'with --files, the files class\'s own option too, each with autoload off, and nothing else', options_written( site_writes() ), $expected_options );

echo "\n=== The command prints counts only, and nothing leaves ===\n";

$every    = implode( "\n", array( $dry['text'], $no_yes['text'], $yes['text'], $yes_again['text'], $piped['text'], $from_run['text'], $since_run['text'], $from_since['text'], $failed_run['text'], $dry_files['text'], $write_files['text'], $saved_files['text'] ) );
$leaked   = array();
foreach ( array( '/Mentor [A-H]\b/', '/Student [A-C]\b/', '/@/', '/example\.org/i', '/rec[A-Za-z0-9]{14}/', '/att[A-Za-z0-9]{14}/', '/Company [AB]/' ) as $pattern ) {
	if ( preg_match( $pattern, $every ) ) {
		$leaked[] = $pattern;
	}
}
ck( 'no name, address, record ID or attachment ID in any line the command printed', $leaked, array() );
ck( 'no line it printed has an em dash or an en dash, or starts with "Please"', array( preg_match( '/\x{2014}|\x{2013}/u', $every ), count( preg_grep( '/^Please/', explode( "\n", $every ) ) ) ), array( 0, 0 ) );
ck( 'no email', $GLOBALS['mails'], array() );
ck( 'no outside request', $GLOBALS['remote'], array() );
$account_writes = array_filter(
	$GLOBALS['writes'],
	static function ( $write ) {
		return in_array( $write[0], array( 'wp_insert_user', 'wp_update_user', 'set_role', 'add_role', 'remove_role', 'update_user_meta', 'delete_user_meta', 'wp_delete_post', 'wp_trash_post', 'delete_option' ), true );
	}
);
ck( 'no account, role or account key written, and nothing deleted', array_values( $account_writes ), array() );
ck( 'no Airtable write and no comment read by any client of the command', array( $client->other, $live_client->other, $stale_client->other, $from_client->other ), array( array(), array(), array(), array() ) );
$held_named = array();
foreach ( $client->asked as $ask ) {
	$held_named = array_merge( $held_named, array_intersect( $ask['fields'], held_columns() ) );
}
ck( 'no request of a command run names a HELD column', $held_named, array() );

/*
 * Task A23: the private archive of the Lessons and of the columns that do not come over (design 7.4). Every row is
 * invented; the archive is written only inside this run's own temporary folder.
 */

echo "\n=== The archive's tables and named columns, against the refreshed fixtures ===\n";

$lessons_fixture = fixture( 'lessons-table-fields.json' );
$archive_fixture = fixture( 'archive-tables-fields.json' );
ck( 'LESSONS_TABLE and SNAPSHOTS_TABLE are the fixtures\' tables', array( WPCPM_People_Move::LESSONS_TABLE, WPCPM_People_Move::SNAPSHOTS_TABLE ), array( $lessons_fixture['lessons_table'], $archive_fixture['snapshots_table'] ) );
ck( 'the Tutors table is a private constant, the fixture\'s', array( $class->getReflectionConstant( 'TUTORS_TABLE' )->isPrivate(), $constants['TUTORS_TABLE'] ), array( true, $archive_fixture['tutors_table'] ) );
$gone_in_fixture = array_values(
	array_filter(
		array_keys( $reports_fixture['all_types'] ),
		static function ( $name ) {
			return '(DELETED)' === substr( $name, -9 ) || '- final grade' === substr( $name, -13 );
		}
	)
);
ck( 'the DELETED and grade columns are 13, each a Students Reports column of the fixture', array( count( $constants['REPORTS_GONE'] ), array_values( array_diff( $constants['REPORTS_GONE'], array_keys( $reports_fixture['all_types'] ) ) ) ), array( 13, array() ) );
ck( 'and no other column of the fixture ends in "(DELETED)" or "- final grade", so a new one is noticed', $gone_in_fixture, $constants['REPORTS_GONE'] );
$type_of = static function ( array $types, array $names ) {
	return array_map(
		static function ( $name ) use ( $types ) {
			return isset( $types[ $name ] ) ? $types[ $name ] : 'missing';
		},
		$names
	);
};
ck( 'three of the mentors\' feedback lookups are archived, each a lookup column of the Mentors fixture', array( count( $constants['MENTORS_FEEDBACK'] ), $type_of( $mentors_fixture['types'], $constants['MENTORS_FEEDBACK'] ) ), array( 3, array_fill( 0, 3, 'multipleLookupValues' ) ) );
ck( 'the fourth, the lookup of Feedback\'s held free text, is a lookup column of the fixture and is never archived', array( $type_of( $mentors_fixture['types'], array( $constants['HELD_LOOKUP'] ) ), in_array( $constants['HELD_LOOKUP'], $constants['MENTORS_FEEDBACK'], true ) ), array( array( 'multipleLookupValues' ), false ) );
ck( 'the Mentors link to a shared Airtable view is a url column of the Mentors fixture, and is never archived', $type_of( $mentors_fixture['types'], array( (string) ( $constants['VIEW_LINK'] ?? 'missing' ) ) ), array( 'url' ) );
ck( 'the three form links are formula columns of the Students Reports fixture', $type_of( $reports_fixture['all_types'], $constants['FORM_LINKS'] ), array( 'formula', 'formula', 'formula' ) );
$password_columns = array();
foreach ( array( $students_fixture['types'], $reports_fixture['all_types'], $feedback_fixture['types'], $mentors_fixture['types'], $lessons_fixture['types'], $archive_fixture['tutors_types'], $archive_fixture['snapshots_types'] ) as $types ) {
	$password_columns = array_merge( $password_columns, array_values( preg_grep( '/password/i', array_keys( $types ) ) ) );
}
ck( 'the one password column the fixtures hold is the Mentors\' one, which the word "password" catches', array( $password_columns, $constants['PASSWORD_WORD'] ), array( array( 'Password for Student Report personal table' ), 'password' ) );
ck( 'Feedback\'s and Lessons\' free text is held by type: multilineText and richText', $constants['HELD_BY_TYPE'], array( 'feedback' => array( 'multilineText', 'richText' ), 'lessons' => array( 'multilineText', 'richText' ) ) );
ck( 'the Tutors\' two phone columns are the fixture\'s phone columns', array_keys( array_filter( $archive_fixture['tutors_types'], static function ( $type ) { return 'phoneNumber' === $type; } ) ), $constants['TUTORS_PHONES'] );
ck( 'no named column of the archive is held or a certificate code column', array( array_values( array_intersect( array_merge( $constants['REPORTS_GONE'], $constants['MENTORS_FEEDBACK'], $constants['TUTORS_PHONES'] ), held_columns() ) ), count( array_filter( array_merge( $constants['REPORTS_GONE'], $constants['MENTORS_FEEDBACK'] ), 'is_code_column' ) ) ), array( array(), 0 ) );
ck( 'the fixture holds no attachment column in Lessons, so the archive fetches no file (the ruling of 27 November)', array_keys( array_filter( $lessons_fixture['types'], static function ( $type ) { return 'multipleAttachments' === $type; } ) ), array() );

// The base's schema, every column of the seven tables from the refreshed fixtures, and the stand-in base's rows.
/** One table of the metadata API's answer, from a fixture's names and types. */
function schema_table( $id, array $types ) {
	$fields = array();
	$n      = 0;
	foreach ( $types as $name => $type ) {
		$fields[] = array( 'id' => sprintf( 'fld%014d', ++$n ), 'name' => $name, 'type' => (string) $type );
	}
	return array( 'id' => $id, 'name' => $id, 'primaryFieldId' => 'fld00000000000001', 'fields' => $fields );
}
$tutors_table              = $archive_fixture['tutors_table'];
$GLOBALS['schema_tables']  = array(
	'tables' => array(
		schema_table( WPCPM_People_Move::LESSONS_TABLE, $lessons_fixture['types'] ),
		schema_table( $GLOBALS['tables']['students_table'], $students_fixture['types'] ),
		schema_table( $GLOBALS['tables']['reports_table'], $reports_fixture['all_types'] ),
		schema_table( $GLOBALS['tables']['feedback_table'], $feedback_fixture['types'] + array( 'F9 - A question added since the fixture' => 'multilineText' ) ),
		schema_table( $GLOBALS['tables']['mentors_table'], $mentors_fixture['types'] ),
		schema_table( $tutors_table, $archive_fixture['tutors_types'] ),
		schema_table( WPCPM_People_Move::SNAPSHOTS_TABLE, $archive_fixture['snapshots_types'] ),
	),
);

/**
 * The options the base's schema gives its links, lookups and formulas, which the fixtures (names and types only) do
 * not carry: a link names the table it links to; a lookup names the link it follows and its source field there; a
 * formula names the fields it reads. Each is worked out from the column's name and the tables the fixtures hold (a
 * lookup "X (from Y)" reads X through the link Y); a source in a table the archive does not read is named by an ID of
 * that table's own. The archive holds a derived column with no such option (item 167's follow-up), so the fixtures
 * carry them rather than the rule bending.
 */
function schema_with_options( array $schema, array $links, array $derived ) {
	$ids = array();
	foreach ( $schema['tables'] as $table ) {
		foreach ( $table['fields'] as $field ) {
			$ids[ $table['id'] ][ $field['name'] ] = $field['id'];
		}
	}
	$id_of = static function ( $table_id, $name ) use ( $ids ) {
		return isset( $ids[ $table_id ][ $name ] ) ? $ids[ $table_id ][ $name ] : $name;
	};
	foreach ( $schema['tables'] as $at => $table ) {
		foreach ( $table['fields'] as $n => $field ) {
			$name = $field['name'];
			if ( isset( $links[ $table['id'] ][ $name ] ) ) {
				$schema['tables'][ $at ]['fields'][ $n ]['options'] = array( 'linkedTableId' => $links[ $table['id'] ][ $name ] );
			}
			if ( ! isset( $derived[ $table['id'] ][ $name ] ) ) {
				continue;
			}
			$spec = $derived[ $table['id'] ][ $name ];
			if ( isset( $spec['refs'] ) ) {
				$options = array(
					'referencedFieldIds' => array_map(
						static function ( $ref ) use ( $id_of, $table ) {
							return $id_of( $table['id'], $ref );
						},
						$spec['refs']
					),
				);
			} else {
				$options = array(
					'record' . 'LinkFieldId' => $id_of( $table['id'], $spec['link'] ),
					'fieldIdInLinkedTable'   => $id_of( $links[ $table['id'] ][ $spec['link'] ], $spec['source'] ),
				);
			}
			$schema['tables'][ $at ]['fields'][ $n ]['options'] = $options;
		}
	}
	return $schema;
}
$institutions_table       = 'tbl4V0FEbzRP7I2w2';
$GLOBALS['schema_tables'] = schema_with_options(
	$GLOBALS['schema_tables'],
	array(
		WPCPM_People_Move::LESSONS_TABLE      => array( 'Students' => $GLOBALS['tables']['students_table'] ),
		$GLOBALS['tables']['students_table']  => array(
			'Mentor'                   => $GLOBALS['tables']['mentors_table'],
			'Educational Institutions' => $institutions_table,
		),
		$GLOBALS['tables']['reports_table']   => array( 'Mentor' => $GLOBALS['tables']['mentors_table'] ),
		$GLOBALS['tables']['mentors_table']   => array( 'Feedback 1' => $GLOBALS['tables']['feedback_table'] ),
	),
	array(
		WPCPM_People_Move::LESSONS_TABLE      => array(
			'Full Name (from Students)'                => array( 'link' => 'Students', 'source' => 'Full Name' ),
			'Educational Institutions (from Students)' => array( 'link' => 'Students', 'source' => 'Educational Institutions' ),
		),
		$GLOBALS['tables']['students_table']  => array(
			'Contact Email (from Educational Institutions)' => array( 'link' => 'Educational Institutions', 'source' => 'fldINSTCONTACT001' ),
			'Mentor email'                                  => array( 'link' => 'Mentor', 'source' => 'Email' ),
			'Permanent contact email'                       => array( 'link' => 'Educational Institutions', 'source' => 'fldINSTPERMANENT1' ),
			'Program Manager'                               => array( 'link' => 'Educational Institutions', 'source' => 'fldINSTMANAGER001' ),
			'Program Manager email'                         => array( 'link' => 'Educational Institutions', 'source' => 'fldINSTMANAGERML1' ),
		),
		$GLOBALS['tables']['reports_table']   => array(
			"Mentor's email"              => array( 'link' => 'Mentor', 'source' => 'Email' ),
			'Personal link'               => array( 'refs' => array( 'Email' ) ),
			'50h personal link'           => array( 'refs' => array( 'Email' ) ),
			'Dev Track ONLY personal link' => array( 'refs' => array( 'Email' ) ),
		),
		$GLOBALS['tables']['mentors_table']   => array(
			'Interaction post-website' => array( 'link' => 'Feedback 1', 'source' => 'Interaction with mentor post-website' ),
			'Interaction pre-website'  => array( 'link' => 'Feedback 1', 'source' => 'Interaction with mentor pre-website' ),
			'Rating'                   => array( 'link' => 'Feedback 1', 'source' => "Rate your mentor\u{2019}s support" ),
			"Most helpful and room to improve from mentor's support" => array( 'link' => 'Feedback 1', 'source' => 'Mentor support - What was most helpful  and what could be improved' ),
		),
	)
);
$GLOBALS['schema_ok']      = true;
$lesson_attachment         = array(
	array(
		'id'         => 'attLESSON00000001',
		'url'        => 'https://v5.airtableusercontent.example.org/lesson.pdf',
		'filename'   => 'lesson-notes.pdf',
		'size'       => 2097152,
		'type'       => 'application/pdf',
		'thumbnails' => array( 'large' => array( 'url' => 'https://v5.airtableusercontent.example.org/lesson-large.png' ) ),
	),
);
$GLOBALS['base'][ WPCPM_People_Move::LESSONS_TABLE ] = array();
foreach ( array( 'A', 'B', 'C', 'D', 'E' ) as $at => $letter ) {
	$GLOBALS['base'][ WPCPM_People_Move::LESSONS_TABLE ][] = record(
		'recLESSON0000000' . $letter,
		'2024-0' . ( $at + 1 ) . '-01T08:00:00.000Z',
		array_merge(
			array(
				'Name'                     => 'Student ' . $letter,
				'Hours'                    => 10 + $at,
				'Review'                   => 'Held: never read.',
				'1 example of a contribution' => 'Held: never read.',
				'Post 1 URL'               => 'https://example.org/post-' . $letter,
			),
			'C' === $letter ? array( 'Students Reports copy' => $lesson_attachment ) : array(),
			'D' === $letter ? array( 'Institutions Onboarding' => "School \xC3\x28 typed badly" ) : array()
		)
	);
}
$GLOBALS['base'][ $GLOBALS['tables']['students_table'] ][] = record( 'recSTUD00000000D1', '2026-02-04T08:00:00.000Z', array( 'Full Name' => 'Student D', 'Email' => 'student.d@example.org', 'Status' => ' Duplicated ', 'Notes' => 'Held: never read.', 'Accessibility needs' => 'Held: never read.' ) );
$GLOBALS['base'][ $GLOBALS['tables']['reports_table'] ][0]['fields']['Advance WordPress User - final grade'] = 9;
$GLOBALS['base'][ $GLOBALS['tables']['reports_table'] ][] = record(
	'recREPO00000000D1',
	'2026-02-04T09:00:00.000Z',
	array(
		'Name'                                 => 'Student R',
		'Email'                                => 'student.r@example.org',
		'Status'                               => 'Duplicated',
		'Post 5 (DELETED)'                     => array( 'recPOST0000000005' ),
		'Certificate code (Institution track)' => 'never-read',
		'Personal link'                        => 'https://airtable.example.org/never-read',
		'Dev Track ONLY personal link'         => 'https://airtable.example.org/never-read',
		'Practical: Style Book - Screenshot'   => array( array( 'id' => 'attSTYLEBOOK00002', 'url' => 'https://v5.airtableusercontent.example.org/style-two.png', 'filename' => 'style-two.png', 'size' => 512, 'type' => 'image/png' ) ),
	)
);
// Student R's own report row, beside the Duplicated one: the address a Feedback row below is matched to.
$GLOBALS['base'][ $GLOBALS['tables']['reports_table'] ][] = record( 'recREPO00000000E1', '2026-02-05T09:00:00.000Z', array( 'Name' => 'Student R', 'Email' => 'student.r@example.org', 'Status' => 'Graduate' ) );
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][1]['fields']['Review'] = 'Held: never read.';
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][1]['fields']['F9 - A question added since the fixture'] = 'Held: never read.';
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][1]['fields']['F3 - What would make you keep contributing?'] = 'Held: never read.';
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][] = record( 'recFEED00000000C1', '2026-03-03T09:00:00.000Z', array( 'Email' => ' Student.R@Example.org ' ) );
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][] = record( 'recFEED00000000D1', '2026-03-04T09:00:00.000Z', array( 'Course' => array( 'recCOURSE00000001' ) ) );
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][6]['fields']['Rating'] = array( 5 );
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][6]['fields']["Most helpful and room to improve from mentor's support"] = array( 'Held: never read.' );
// Mentor D is archived whole: a held Notes cell, a password and the lookup of held text, none of which may come.
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][3]['fields']['Notes']                                     = 'Held: never read.';
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][3]['fields']['Password for Student Report personal table'] = 'never-read';
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][3]['fields']['Student Report personal table']              = 'https://airtable.example.org/never-read';
$GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][3]['fields']["Most helpful and room to improve from mentor's support"] = array( 'Held: never read.' );
// A Feedback row whose one matching student row is Duplicated: the fill places no such row, so it is archived.
$GLOBALS['base'][ $GLOBALS['tables']['feedback_table'] ][] = record( 'recFEED00000000E1', '2026-03-05T09:00:00.000Z', array( 'Email' => 'student.d@example.org' ) );
$GLOBALS['base'][ $tutors_table ] = array(
	record( 'recTUTOR00000000A', '2025-01-01T08:00:00.000Z', array( 'Name' => 'Tutor A', 'Email' => 'tutor.a@example.org', 'Phone 1' => '000-0001', 'Phone 2' => '000-0002' ) ),
	record( 'recTUTOR00000000B', '2025-01-02T08:00:00.000Z', array( 'Name' => 'Tutor B' ) ),
);
$GLOBALS['base'][ WPCPM_People_Move::SNAPSHOTS_TABLE ] = array(
	record( 'recSNAP000000000A', '2026-05-01T08:00:00.000Z', array( 'WP Username' => 'student-a', 'Recent 30d' => 3 ) ),
	record( 'recSNAP000000000B', '2026-06-01T08:00:00.000Z', array( 'WP Username' => 'student-a', 'Recent 30d' => 1 ) ),
	record( 'recSNAP000000000C', '2026-06-01T08:00:00.000Z', array( 'WP Username' => 'student-b', 'Recent 30d' => 0 ) ),
);
foreach ( array( 'archive/', 'parts/', 'part2/', 'cli/', 'pipe/', 'exists/', 'chmod/', 'order/', 'tutors/' ) as $folder ) {
	if ( ! is_dir( $tmp . $folder ) ) {
		mkdir( $tmp . $folder, 0700 );
	}
}
/** The .json files directly in one of this run's folders, by name. */
function json_files( $folder ) {
	$out = array_map( 'basename', (array) glob( $GLOBALS['tmp'] . $folder . '*.json' ) );
	sort( $out );
	return $out;
}
/** A fresh read of the schema and a fresh record of what is written. */
function fresh_archive() {
	fresh_site();
	$GLOBALS['transients'] = array();
	$GLOBALS['mails']      = array();
}
$expected_tables = array( 'lessons', 'reports_columns', 'mentors_feedback', 'tutors_phones', 'mentors_archived', 'students_duplicated', 'reports_duplicated', 'feedback_unmatched', 'snapshots' );

echo "\n=== archive(): refused inside a repository or the site, before anything is read ===\n";

fresh_archive();
$GLOBALS['env'] = 'production';
foreach ( array( 'inside WordPress\'s folder' => $tmp . 'wp/archive.json', 'inside a git work tree' => $tmp . 'repo/exports/archive.json' ) as $where => $refused_path ) {
	$refused_client = new Move_Client();
	ck( "refused {$where}, with the institutions' code, nothing read and nothing written", array( said( WPCPM_People_Move::archive( $refused_client, $refused_path ) ), $refused_client->asked, glob( dirname( $refused_path ) . '/archive*' ) ), array( $place, array(), array() ) );
}
foreach ( array( 'the web root' => 'htdocs/', 'the content folder' => 'htdocs/wp-content/', 'the uploads folder' => 'media/uploads/' ) as $where => $folder ) {
	$refused_client = new Move_Client();
	ck( "refused in {$where}, nothing read and nothing written", array( said( WPCPM_People_Move::archive( $refused_client, $tmp . $folder . 'archive.json' ) ), $refused_client->asked, glob( $tmp . $folder . 'archive*' ) ), array( $place, array(), array() ) );
}
$refused_client = new Move_Client();
ck( 'refused in a folder that does not exist', array( said( WPCPM_People_Move::archive( $refused_client, $tmp . 'nowhere/archive.json' ) )[0], $refused_client->asked ), array( 'wpcpm_import_save_folder', array() ) );
symlink( $tmp . 'elsewhere.json', $tmp . 'archive/linked.json' );
ck( 'refused at a link, and nothing written where it points', array( said( WPCPM_People_Move::archive( new Move_Client(), $tmp . 'archive/linked.json' ) ), file_exists( $tmp . 'elsewhere.json' ) ), array( $place, false ) );
unlink( $tmp . 'archive/linked.json' );
ck( '"-" is the command\'s, never a file named "-"', said( WPCPM_People_Move::archive( new Move_Client(), '-' ) )[0], 'wpcpm_people_archive_pipe' );
$GLOBALS['schema_ok']  = false;
$no_schema_client      = new Move_Client();
ck( 'with no schema, the archive is refused and nothing is read: a request with no fields would give every column', array( said( WPCPM_People_Move::archive( $no_schema_client, $tmp . 'archive/manifest.json' ) ), $no_schema_client->asked, json_files( 'archive/' ) ), array( array( 'wpcpm_people_archive_columns', 'The base\'s columns could not be read for every table of the archive, so nothing was read or written. Run the command again.' ), array(), array() ) );
$GLOBALS['schema_ok']  = true;

echo "\n=== archive(): what it holds, on a live-like site with no fill ===\n";

fresh_archive();
umask( 0022 ); // A loose umask, as a shell may have: the archive closes its files itself, never by the umask.
$GLOBALS['transients'][ WPCPM_Airtable::SCHEMA_TRANSIENT ] = array( 'read' => time(), 'schema' => array() );
$schema_asks_before = count( $GLOBALS['schema_asks'] );
$archive_client     = new Move_Client();
$began_before       = time();
$manifest           = WPCPM_People_Move::archive( $archive_client, $tmp . 'archive/manifest.json' );
ck( 'the archive is written, its files closed to others by the archive itself under a loose umask', is_array( $manifest ) ? true : said( $manifest ), true );
if ( ! is_array( $manifest ) ) {
	// Every later check reads this archive: stop here, and say so, rather than fail on what is not there.
	printf( "\n%d FAILED (%d checks): the archive was refused, so the checks that read it cannot run\n", $fails, $total );
	exit( 1 );
}
ck( 'the archive reads a fresh schema, never the client\'s cached copy (one is held here, of no table)', array( is_array( $manifest ), count( $GLOBALS['schema_asks'] ) - $schema_asks_before ), array( true, 1 ) );
ck( 'the manifest\'s read is the time the reading began', is_array( $manifest ) && $manifest['read'] >= $began_before && $manifest['read'] <= time(), true );
clearstatcache();
$names          = array( 'manifest.json' );
foreach ( $expected_tables as $table ) {
	$names[] = 'manifest.json.' . $table . '.json';
}
sort( $names );
ck( 'it is written on a live-like site with no fill: it asks neither ready() nor may_write()', array( is_array( $manifest ), in_array( WPCPM_People_Fill::OPT_RUNS, $GLOBALS['opts_read'], true ) ), array( true, false ) );
ck( 'the manifest and one document per table, beside it', json_files( 'archive/' ), $names );
$modes = array();
foreach ( $names as $name ) {
	$modes[ $name ] = substr( sprintf( '%o', fileperms( $tmp . 'archive/' . $name ) ), -4 );
}
ck( 'every file has mode 0600', array_values( array_unique( $modes ) ), array( '0600' ) );
$manifest_file = json_decode( (string) file_get_contents( $tmp . 'archive/manifest.json' ), true );
ck( 'the manifest file is what archive() answered', $manifest_file, $manifest );
ck( 'its keys, and the held line', array( array_keys( $manifest ), $manifest['held'], array_keys( $manifest['tables'] ) ), array( array( 'v', 'read', 'held', 'tables' ), 'Held columns are not in this archive; they come with release 2.', $expected_tables ) );
ck( 'each table\'s facts are counts, a checksum, a size and its files', array_keys( $manifest['tables']['lessons'] ), array( 'rows', 'attachments', 'columns', 'repaired', 'sha256', 'bytes', 'files' ) );
ck( 'a text that is not valid UTF-8 is replaced and counted, and the document stays valid JSON', array( $manifest['tables']['lessons']['repaired'], $manifest['tables']['snapshots']['repaired'], json_decode( (string) file_get_contents( $tmp . 'archive/manifest.json.lessons.json' ), true )['recLESSON0000000D']['fields']['Institutions Onboarding'] ), array( 1, 0, "School \u{FFFD}( typed badly" ) );
$rows_by_table = array();
$docs          = array();
$sums_agree    = true;
foreach ( $expected_tables as $table ) {
	$text                    = (string) file_get_contents( $tmp . 'archive/manifest.json.' . $table . '.json' );
	$docs[ $table ]          = json_decode( $text, true );
	$rows_by_table[ $table ] = $manifest['tables'][ $table ]['rows'];
	$file                    = $manifest['tables'][ $table ]['files'];
	$sums_agree              = $sums_agree && array( array( 'name' => 'manifest.json.' . $table . '.json', 'sha256' => hash( 'sha256', $text ), 'bytes' => strlen( $text ) ) ) === $file && hash( 'sha256', $text ) === $manifest['tables'][ $table ]['sha256'] && strlen( $text ) === $manifest['tables'][ $table ]['bytes'] && count( $docs[ $table ] ) === $manifest['tables'][ $table ]['rows'];
}
ck( 'each file\'s sha256, size and rows are the manifest\'s', $sums_agree, true );
ck(
	'the rows of each table',
	$rows_by_table,
	array(
		'lessons'             => 5,
		'reports_columns'     => 2,
		'mentors_feedback'    => 1,
		'tutors_phones'       => 1,
		'mentors_archived'    => 4,
		'students_duplicated' => 1,
		'reports_duplicated'  => 1,
		'feedback_unmatched'  => 3,
		'snapshots'           => 3,
	)
);
$lesson_pages = array_values( array_filter( $archive_client->asked, static function ( $ask ) { return WPCPM_People_Move::LESSONS_TABLE === $ask['table']; } ) );
ck( 'the Lessons are read to the last of their three pages, and every row of every page is in the document', array( count( $lesson_pages ), array_keys( $docs['lessons'] ) ), array( 3, array( 'recLESSON0000000A', 'recLESSON0000000B', 'recLESSON0000000C', 'recLESSON0000000D', 'recLESSON0000000E' ) ) );
ck( 'the Lessons read names every column of the fixture but the held ones', $lesson_pages[0]['fields'], array_values( array_diff( $lessons_fixture['fields'], WPCPM_People_Fill::HELD['lessons'] ) ) );
$held_in_lessons = array();
foreach ( $docs['lessons'] as $row ) {
	$held_in_lessons = array_merge( $held_in_lessons, array_intersect( array_keys( $row['fields'] ), WPCPM_People_Fill::HELD['lessons'] ) );
}
ck( 'no Lessons row holds a held column', $held_in_lessons, array() );
ck( 'a Lessons row keeps its other cells', array( $docs['lessons']['recLESSON0000000B']['fields']['Name'], $docs['lessons']['recLESSON0000000B']['fields']['Hours'], $docs['lessons']['recLESSON0000000B']['createdTime'] ), array( 'Student B', 11, '2024-02-01T08:00:00.000Z' ) );
ck( 'an attachment cell is kept as its ID, file name, size and type, with no bytes and no link (the ruling)', $docs['lessons']['recLESSON0000000C']['fields']['Students Reports copy'], array( array( 'id' => 'attLESSON00000001', 'filename' => 'lesson-notes.pdf', 'size' => 2097152, 'type' => 'application/pdf' ) ) );
ck( 'and counted per table in the manifest', array( $manifest['tables']['lessons']['attachments'], $manifest['tables']['reports_duplicated']['attachments'], $manifest['tables']['snapshots']['attachments'] ), array( 1, 1, 0 ) );
$all_text = '';
foreach ( $names as $name ) {
	$all_text .= (string) file_get_contents( $tmp . 'archive/' . $name );
}
ck( 'no file of the archive holds a held cell, a certificate code or an attachment link', array( false !== strpos( $all_text, 'Held: never read.' ), false !== strpos( $all_text, 'never-read' ), false !== strpos( $all_text, 'airtableusercontent' ) ), array( false, false, false ) );
ck( 'the DELETED and grade columns of every report row that holds one, and nothing else of the row', array( $docs['reports_columns']['recREPO00000000A1']['fields'], $docs['reports_columns']['recREPO00000000D1']['fields'] ), array( array( 'Advance WordPress User - final grade' => 9 ), array( 'Post 5 (DELETED)' => array( 'recPOST0000000005' ) ) ) );
ck( 'the mentors\' feedback lookups of the row that holds one', $docs['mentors_feedback'], array( 'recMENT000000000G' => array( 'id' => 'recMENT000000000G', 'createdTime' => '2025-09-07T10:00:00.000Z', 'fields' => array( 'Rating' => array( 5 ) ) ) ) );
ck( 'the Tutors\' two phone columns of the row that holds them, and no name or address', $docs['tutors_phones'], array( 'recTUTOR00000000A' => array( 'id' => 'recTUTOR00000000A', 'createdTime' => '2025-01-01T08:00:00.000Z', 'fields' => array( 'Phone 1' => '000-0001', 'Phone 2' => '000-0002' ) ) ) );
ck( 'the archived Mentors rows are exactly the plan\'s archived_mentors', array_keys( $docs['mentors_archived'] ), array_keys( $plan['archived_mentors'] ) );
ck( 'each whole, but its held Notes, its password and the lookup of held text, which the stand-in client served', array( $docs['mentors_archived']['recMENT000000000D']['fields']['Full Name'], array_intersect( array( 'Notes', 'Password for Student Report personal table', "Most helpful and room to improve from mentor's support" ), array_keys( $docs['mentors_archived']['recMENT000000000D']['fields'] ) ), array_key_exists( 'Notes', $GLOBALS['base'][ $GLOBALS['tables']['mentors_table'] ][3]['fields'] ) ), array( 'Mentor D', array(), true ) );
ck( 'the Duplicated rows of Students and of Students Reports, whole but their held and code columns', array( array_keys( $docs['students_duplicated'] ), array_keys( $docs['reports_duplicated'] ), array_keys( $docs['students_duplicated']['recSTUD00000000D1']['fields'] ), isset( $docs['reports_duplicated']['recREPO00000000D1']['fields']['Certificate code (Institution track)'] ) ), array( array( 'recSTUD00000000D1' ), array( 'recREPO00000000D1' ), array( 'Full Name', 'Email', 'Status' ), false ) );
ck( 'a Feedback row whose address no student row has is archived, without its free text answers, an unlisted free text column among them; one with none too', array( array_keys( $docs['feedback_unmatched'] ), array_keys( $docs['feedback_unmatched']['recFEED00000000B1']['fields'] ) ), array( array( 'recFEED00000000B1', 'recFEED00000000D1', 'recFEED00000000E1' ), array( 'Email' ) ) );
ck( 'one whose only matching student row is Duplicated is archived too: the fill places no such row', isset( $docs['feedback_unmatched']['recFEED00000000E1'] ), true );
ck( 'one whose address a Students row has is not, nor one a Students Reports row has, case and spaces aside', array( isset( $docs['feedback_unmatched']['recFEED00000000A1'] ), isset( $docs['feedback_unmatched']['recFEED00000000C1'] ) ), array( false, false ) );
ck( 'every Post-Grad Snapshots row', array_keys( $docs['snapshots'] ), array( 'recSNAP000000000A', 'recSNAP000000000B', 'recSNAP000000000C' ) );
$held_asked = array();
$code_asked = array();
$no_fields  = 0;
$held_of    = array(
	WPCPM_People_Move::LESSONS_TABLE      => WPCPM_People_Fill::HELD['lessons'],
	$GLOBALS['tables']['students_table'] => WPCPM_People_Fill::HELD['students'],
	$GLOBALS['tables']['reports_table']  => WPCPM_People_Fill::HELD['reports'],
	$GLOBALS['tables']['feedback_table'] => WPCPM_People_Fill::HELD['feedback'],
	$GLOBALS['tables']['mentors_table']  => WPCPM_People_Fill::HELD['mentors'],
);
foreach ( $archive_client->asked as $ask ) {
	// Each table's own held columns: a Students Reports column of the same name as a held Lessons one is not held.
	$held_asked = array_merge( $held_asked, array_intersect( $ask['fields'], isset( $held_of[ $ask['table'] ] ) ? $held_of[ $ask['table'] ] : array() ) );
	$code_asked = array_merge( $code_asked, array_filter( $ask['fields'], 'is_code_column' ) );
	$no_fields += array() === $ask['fields'] ? 1 : 0;
}
ck( 'no request names a HELD column or a certificate code column, and every request names its fields', array( $held_asked, $code_asked, $no_fields ), array( array(), array(), 0 ) );
$never = array( 'F9 - A question added since the fixture', "Most helpful and room to improve from mentor's support", 'Password for Student Report personal table', 'Student Report personal table', 'Personal link', '50h personal link', 'Dev Track ONLY personal link' );
$never_asked = array();
foreach ( $archive_client->asked as $ask ) {
	$never_asked = array_merge( $never_asked, array_intersect( $ask['fields'], $never ), preg_grep( '/password/i', $ask['fields'] ) );
}
$never_kept = array();
foreach ( $docs as $doc ) {
	foreach ( $doc as $row ) {
		$never_kept = array_merge( $never_kept, array_intersect( array_keys( $row['fields'] ), $never ) );
	}
}
ck( 'no request names, and no document keeps, an unlisted free text column, the lookup of held text, a password or a form link', array( array_values( array_unique( $never_asked ) ), array_values( array_unique( $never_kept ) ) ), array( array(), array() ) );
ck( 'the mentors\' feedback document holds the three lookups alone', array_values( array_unique( array_merge( ...array_map( static function ( $row ) { return array_keys( $row['fields'] ); }, array_values( $docs['mentors_feedback'] ) ) ) ) ), array( 'Rating' ) );
ck( 'no comment endpoint and no Airtable write', $archive_client->other, array() );
ck( 'nothing written on the site but the client\'s own schema cache: no option, post, meta or transient', site_writes(), array() );
ck( 'no email, no outside request', array( $GLOBALS['mails'], $GLOBALS['remote'] ), array( array(), array() ) );

// A lookup or a rollup of a held column (item 167): its source field, named through the schema by the link the lookup
// follows, is a held column of the table it links to, so it is left out as the one named lookup is.
$lookup_schema = $GLOBALS['schema_tables'];
$field_id_of   = static function ( $table_id, $name ) use ( $lookup_schema ) {
	foreach ( $lookup_schema['tables'] as $table ) {
		if ( $table_id === $table['id'] ) {
			foreach ( $table['fields'] as $field ) {
				if ( $name === $field['name'] ) {
					return $field['id'];
				}
			}
		}
	}
	return '';
};
// The lookup's option naming its link, in two halves: as one word it reads as an Airtable record ID to test-fixtures.php.
$link_option     = 'record' . 'LinkFieldId';
$students_notes  = $field_id_of( $GLOBALS['tables']['students_table'], 'Notes' );
$students_name   = $field_id_of( $GLOBALS['tables']['students_table'], 'Full Name' );
$feedback_review = $field_id_of( $GLOBALS['tables']['feedback_table'], 'Review' );
$feedback_name   = $field_id_of( $GLOBALS['tables']['feedback_table'], 'Name' );
$mentors_notes   = $field_id_of( $GLOBALS['tables']['mentors_table'], 'Notes' );
$mentors_name    = $field_id_of( $GLOBALS['tables']['mentors_table'], 'Full Name' );
foreach ( $lookup_schema['tables'] as $at => $table ) {
	if ( $GLOBALS['tables']['mentors_table'] === $table['id'] ) {
		$lookup_schema['tables'][ $at ]['fields'] = array_merge(
			$table['fields'],
			array(
				array( 'id' => 'fldTESTLINKSTUD01', 'name' => 'Students of the mentor', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => $GLOBALS['tables']['students_table'] ) ),
				array( 'id' => 'fldTESTLINKFEED01', 'name' => 'Feedback of the mentor', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => $GLOBALS['tables']['feedback_table'] ) ),
				// Before the lookup it reads, so one pass over the columns cannot see it: held spreads until a pass adds nothing.
				array( 'id' => 'fldTESTFORMNOTE01', 'name' => 'Formula over the notes of the students', 'type' => 'formula', 'options' => array( 'referencedFieldIds' => array( 'fldTESTLOOKNOTE01' ) ) ),
				array( 'id' => 'fldTESTLOOKNOTE01', 'name' => 'Notes of the students', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKSTUD01', 'fieldIdInLinkedTable' => $students_notes ) ),
				array( 'id' => 'fldTESTROLLREVI01', 'name' => 'Reviews of the mentor', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKFEED01', 'fieldIdInLinkedTable' => $feedback_review ) ),
				array( 'id' => 'fldTESTLOOKNAME01', 'name' => 'Names of the students', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKSTUD01', 'fieldIdInLinkedTable' => $students_name ) ),
				array( 'id' => 'fldTESTLOOKNONE01', 'name' => 'Lookup with no source', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKSTUD01' ) ),
				array( 'id' => 'fldTESTROLLNONE01', 'name' => 'Rollup with no source', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKFEED01' ) ),
				array( 'id' => 'fldTESTFORMHELD01', 'name' => 'Formula over the notes', 'type' => 'formula', 'options' => array( 'referencedFieldIds' => array( $mentors_name, $mentors_notes ) ) ),
				array( 'id' => 'fldTESTFORMNOLI01', 'name' => 'Formula with no list', 'type' => 'formula', 'options' => array( 'formula' => 'NOW()' ) ),
				array( 'id' => 'fldTESTFORMNOOP01', 'name' => 'Formula with no options', 'type' => 'formula' ),
				array( 'id' => 'fldTESTFORMEMPT01', 'name' => 'Formula over no column', 'type' => 'formula', 'options' => array( 'referencedFieldIds' => array() ) ),
				array( 'id' => 'fldTESTFORMNAME01', 'name' => 'Formula over the name', 'type' => 'formula', 'options' => array( 'referencedFieldIds' => array( $mentors_name ) ) ),
				array( 'id' => 'fldTESTLINKOUTS01', 'name' => 'Rows of the other table', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblOUTSIDE0000001' ) ),
				array( 'id' => 'fldTESTLOOKOUTS01', 'name' => 'Notes through the other table', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKOUTS01', 'fieldIdInLinkedTable' => 'fldOUTSLOOK000001' ) ),
				array( 'id' => 'fldTESTLOOKOUTN01', 'name' => 'Names through the other table', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKOUTS01', 'fieldIdInLinkedTable' => 'fldOUTSLOOKNAME01' ) ),
				array( 'id' => 'fldTESTBUTTON0001', 'name' => 'Open the notes', 'type' => 'button' ),
				array( 'id' => 'fldTESTAITXHELD01', 'name' => 'Summary over the notes', 'type' => 'aiText', 'options' => array( 'referencedFieldIds' => array( $mentors_notes ) ) ),
				array( 'id' => 'fldTESTAITXNOLI01', 'name' => 'Summary with no list', 'type' => 'aiText', 'options' => array() ),
				array( 'id' => 'fldTESTAITXNAME01', 'name' => 'Summary over the name', 'type' => 'aiText', 'options' => array( 'referencedFieldIds' => array( $mentors_name ) ) ),
				array( 'id' => 'fldTESTROLLREFS01', 'name' => 'Rollup reading the reviews', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKFEED01', 'fieldIdInLinkedTable' => $feedback_name, 'referencedFieldIds' => array( $feedback_review ) ) ),
				array( 'id' => 'fldTESTROLLNAME01', 'name' => 'Rollup of the names', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKFEED01', 'fieldIdInLinkedTable' => $feedback_name, 'referencedFieldIds' => array( $feedback_name ) ) ),
			)
		);
	}
	// The Students table is read before the Mentors table, so its lookups of the Mentors' derived columns are seen held only on a later pass.
	if ( $GLOBALS['tables']['students_table'] === $table['id'] ) {
		$lookup_schema['tables'][ $at ]['fields'] = array_merge(
			$table['fields'],
			array(
				array( 'id' => 'fldTESTLINKMENT01', 'name' => 'Mentors of the student', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => $GLOBALS['tables']['mentors_table'] ) ),
				array( 'id' => 'fldTESTLINKELSE01', 'name' => 'Rows elsewhere', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => 'tblNOTREAD0000001' ) ),
				array( 'id' => 'fldTESTLOOKLOOK01', 'name' => 'Notes of the mentors\' students', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => 'fldTESTLOOKNOTE01' ) ),
				array( 'id' => 'fldTESTLOOKFORM01', 'name' => 'Formulas of the mentors', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => 'fldTESTFORMNOTE01' ) ),
				array( 'id' => 'fldTESTROLLFORM01', 'name' => 'Rollup of the mentors\' formulas', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => 'fldTESTFORMNOTE01' ) ),
				array( 'id' => 'fldTESTROLLLOOK01', 'name' => 'Rollup of the mentors\' lookups', 'type' => 'rollup', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => 'fldTESTLOOKNOTE01' ) ),
				array( 'id' => 'fldTESTLOOKMNAM01', 'name' => 'Names of the mentors', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => $mentors_name ) ),
				array( 'id' => 'fldTESTLOOKLNAM01', 'name' => 'Names of the mentors\' students', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKMENT01', 'fieldIdInLinkedTable' => 'fldTESTLOOKNAME01' ) ),
				array( 'id' => 'fldTESTLOOKELSE01', 'name' => 'Lookup outside the archive', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldTESTLINKELSE01', 'fieldIdInLinkedTable' => 'fldNOTREAD0000001' ) ),
			)
		);
	}
}
// A table of the base the archive does not read: it looks up the Students' held Notes, and the Mentors look that up.
$lookup_schema['tables'][] = array(
	'id'     => 'tblOUTSIDE0000001',
	'name'   => 'A table the archive does not read',
	'fields' => array(
		array( 'id' => 'fldOUTSNAME000001', 'name' => 'Name', 'type' => 'singleLineText' ),
		array( 'id' => 'fldOUTSLINK000001', 'name' => 'Students there', 'type' => 'multipleRecordLinks', 'options' => array( 'linkedTableId' => $GLOBALS['tables']['students_table'] ) ),
		array( 'id' => 'fldOUTSLOOK000001', 'name' => 'Notes of the students there', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldOUTSLINK000001', 'fieldIdInLinkedTable' => $students_notes ) ),
		array( 'id' => 'fldOUTSLOOKNAME01', 'name' => 'Names of the students there', 'type' => 'multipleLookupValues', 'options' => array( $link_option => 'fldOUTSLINK000001', 'fieldIdInLinkedTable' => $students_name ) ),
	),
);
fresh_archive();
$schema_before            = $GLOBALS['schema_tables'];
$GLOBALS['schema_tables'] = $lookup_schema;
$lookup_build             = new ReflectionMethod( 'WPCPM_People_Move', 'archive_build' );
if ( PHP_VERSION_ID < 80100 ) {
	$lookup_build->setAccessible( true );
}
$lookup_client = new Move_Client();
$lookup_built  = $lookup_build->invoke( null, $lookup_client );
$GLOBALS['schema_tables'] = $schema_before;
$lookup_asked  = array();
$derived_asked = array();
$asked_counts  = array();
$derived_names = array( 'Formula over the notes of the students', 'Lookup with no source', 'Rollup with no source', 'Formula over the notes', 'Formula with no list', 'Formula with no options', 'Formula over no column', 'Formula over the name', 'Rollup reading the reviews', 'Rollup of the names', 'Notes of the mentors\' students', 'Formulas of the mentors', 'Rollup of the mentors\' formulas', 'Rollup of the mentors\' lookups', 'Names of the mentors', 'Names of the mentors\' students', 'Lookup outside the archive' );
foreach ( $lookup_client->asked as $ask ) {
	if ( $GLOBALS['tables']['mentors_table'] === $ask['table'] ) {
		$lookup_asked = array_values( array_intersect( array( 'Notes of the students', 'Reviews of the mentor', 'Names of the students' ), $ask['fields'] ) );
	}
	if ( '' === $ask['offset'] ) {
		$derived_asked             = array_merge( $derived_asked, array_values( array_intersect( $derived_names, $ask['fields'] ) ) );
		$asked_counts[ $ask['table'] ] = count( $ask['fields'] );
	}
}
sort( $derived_asked );
ck( 'a lookup of the Students\' held Notes and a rollup of Feedback\'s held Review are not asked; a lookup of a name is', array( is_array( $lookup_built ), $lookup_asked ), array( true, array( 'Names of the students' ) ) );
$ai_asked = array();
foreach ( $lookup_client->asked as $ask ) {
	if ( '' === $ask['offset'] ) {
		$ai_asked = array_merge( $ai_asked, array_values( array_intersect( array( 'Summary over the notes', 'Summary with no list', 'Summary over the name' ), $ask['fields'] ) ) );
	}
}
ck( 'a text written by Airtable\'s AI over a held column is not asked, nor one with no list of the columns it reads; one over a name is', $ai_asked, array( 'Summary over the name' ) );
$outside_asked = array();
foreach ( $lookup_client->asked as $ask ) {
	if ( '' === $ask['offset'] ) {
		$outside_asked = array_merge( $outside_asked, array_values( array_intersect( array( 'Notes through the other table', 'Names through the other table', 'Open the notes' ), $ask['fields'] ) ) );
	}
}
ck( 'held spreads through a table the archive does not read: a lookup of that table\'s lookup of the held Notes is not asked; one of its lookup of a name is', array_values( array_intersect( array( 'Notes through the other table', 'Names through the other table' ), $outside_asked ) ), array( 'Names through the other table' ) );
ck( 'a button is not asked: its link is worked out from other columns, and the schema does not say which', in_array( 'Open the notes', $outside_asked, true ), false );
ck( 'a lookup and a rollup that name no source are not asked', array_values( array_intersect( array( 'Lookup with no source', 'Rollup with no source' ), $derived_asked ) ), array() );
ck( 'a formula over a held column of its table is not asked, nor one with no list of the columns it reads; one over no column is', array_values( array_intersect( array( 'Formula over the notes', 'Formula with no list', 'Formula with no options', 'Formula over no column' ), $derived_asked ) ), array( 'Formula over no column' ) );
ck( 'a rollup whose formula reads a held column of the linked table is not asked, whatever its source', array_values( array_intersect( array( 'Rollup reading the reviews', 'Rollup of the names' ), $derived_asked ) ), array( 'Rollup of the names' ) );
ck( 'held spreads: a lookup of a lookup, a formula over a lookup, a lookup of that formula and a rollup over either are not asked', array_values( array_intersect( array( 'Formula over the notes of the students', 'Notes of the mentors\' students', 'Formulas of the mentors', 'Rollup of the mentors\' formulas', 'Rollup of the mentors\' lookups' ), $derived_asked ) ), array() );
ck( 'a column not held and derived from none is still asked: a formula over a name, a lookup of a name or of a lookup of one, a lookup outside the archive', $derived_asked, array( 'Formula over no column', 'Formula over the name', 'Lookup outside the archive', 'Names of the mentors', 'Names of the mentors\' students', 'Rollup of the names' ) );
ck( 'the manifest counts the columns asked, what was dropped left out', array( $lookup_built['manifest']['tables']['students_duplicated']['columns'], $lookup_built['manifest']['tables']['mentors_archived']['columns'] ), array( $asked_counts[ $GLOBALS['tables']['students_table'] ], $asked_counts[ $GLOBALS['tables']['mentors_table'] ] ) );

echo "\n=== archive(): nothing written over, every file its owner's or none, the manifest last ===\n";

$exists = array( 'wpcpm_people_archive_exists', 'Files of an archive already sit at this path. Name a new file.' );
fresh_archive();
$again_client = new Move_Client();
$archive_was  = (string) file_get_contents( $tmp . 'archive/manifest.json' );
ck( 'an archive is never written over: a second run at its path is refused before anything is read', array( said( WPCPM_People_Move::archive( $again_client, $tmp . 'archive/manifest.json' ) ), $again_client->asked, (string) file_get_contents( $tmp . 'archive/manifest.json' ) === $archive_was ), array( $exists, array(), true ) );
file_put_contents( $tmp . 'exists/new.json.lessons.2.json', '{}' );
$stale_client = new Move_Client();
ck( 'a stale part of an earlier archive beside a new manifest\'s name is refused the same way, nothing read or written', array( said( WPCPM_People_Move::archive( $stale_client, $tmp . 'exists/new.json' ) ), $stale_client->asked, json_files( 'exists/' ) ), array( $exists, array(), array( 'new.json.lessons.2.json' ) ) );
unlink( $tmp . 'exists/new.json.lessons.2.json' );
file_put_contents( $tmp . 'exists/other.json.lessons.json', '{}' );
ck( 'while a file of another name is no part of it, and the archive is written', is_array( WPCPM_People_Move::archive( new Move_Client(), $tmp . 'exists/new.json' ) ), true );
symlink( $tmp . 'elsewhere.json', $tmp . 'order/linked.json.lessons.json' );
$link_client = new Move_Client();
ck( 'a link planted at a document\'s path is refused before anything is read, and nothing written there or where it points', array( said( WPCPM_People_Move::archive( $link_client, $tmp . 'order/linked.json' ) ), $link_client->asked, json_files( 'order/' ), file_exists( $tmp . 'elsewhere.json' ) ), array( $place, array(), array( 'linked.json.lessons.json' ), false ) );
unlink( $tmp . 'order/linked.json.lessons.json' );

$chmod_seam = new ReflectionProperty( 'WPCPM_People_Move', 'chmod' );
if ( PHP_VERSION_ID < 80100 ) {
	$chmod_seam->setAccessible( true );
}
$private_refusal = array( 'wpcpm_people_archive_private', 'The archive\'s file refused.json.lessons.json could not be made private to your account, so the archive stopped.' );
foreach ( array(
	'chmod refuses' => static function ( $target, $mode ) {
		return false;
	},
) as $how => $stand_in ) {
	fresh_archive();
	$chmod_seam->setValue( null, $stand_in );
	$refused = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'chmod/refused.json' );
	$chmod_seam->setValue( null, 'chmod' );
	ck( "a file that cannot be made private stops the archive ({$how}), naming the archive's own file; nothing is left", array( said( $refused ), json_files( 'chmod/' ) ), array( $private_refusal, array() ) );
}

/** Set one of the class's private seams, when the class has it (so a check fails, never the suite, before it does). */
function set_seam( $name, $value ) {
	if ( ! property_exists( 'WPCPM_People_Move', $name ) ) {
		return;
	}
	$seam = new ReflectionProperty( 'WPCPM_People_Move', $name );
	if ( PHP_VERSION_ID < 80100 ) {
		$seam->setAccessible( true );
	}
	$seam->setValue( null, $value );
}
/** Each archive file's mode as it was made, before the archive closes it, read from the hook that runs then. */
$GLOBALS['made_modes'] = array();

// A loose umask and a chmod that does nothing: the file is still made with no bit for group or others, since the
// archive makes it under a closed umask; the chmod is the second guard.
fresh_archive();
$chmod_seam->setValue(
	null,
	static function ( $target, $mode ) {
		return true;
	}
);
set_seam(
	'hook',
	static function ( $stage, $target ) {
		if ( 'created' === $stage ) {
			clearstatcache( true, $target );
			$GLOBALS['made_modes'][ basename( $target ) ] = fileperms( $target ) & 0777;
		}
	}
);
$umask_made = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'chmod/umask.json' );
$chmod_seam->setValue( null, 'chmod' );
set_seam( 'hook', null );
$umask_modes = array();
foreach ( json_files( 'chmod/' ) as $made ) {
	$umask_modes[] = substr( sprintf( '%o', fileperms( $tmp . 'chmod/' . $made ) ), -4 );
}
ck( 'under a loose umask, with chmod doing nothing, each file is made with no bit for group or others from its first instant', array( is_array( $umask_made ), count( $GLOBALS['made_modes'] ), array_values( array_unique( $GLOBALS['made_modes'] ) ), array_values( array_unique( $umask_modes ) ) ), array( true, 10, array( 0600 ), array( '0600' ) ) );
ck( 'and the umask the run had is given back', umask(), 0022 );

$owner_refusal = array( 'wpcpm_people_archive_private', 'The archive\'s file owner.json.lessons.json could not be made private to your account, so the archive stopped.' );
fresh_archive();
$me = function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid();
set_seam(
	'process_user',
	static function () use ( $me ) {
		return $me + 1;
	}
);
$not_mine = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'chmod/owner.json' );
set_seam( 'process_user', null );
ck( 'a file whose owner is not the process\'s user is refused, and nothing is left', array( said( $not_mine ), json_files( 'chmod/' ) ), array( $owner_refusal, array( 'umask.json', 'umask.json.feedback_unmatched.json', 'umask.json.lessons.json', 'umask.json.mentors_archived.json', 'umask.json.mentors_feedback.json', 'umask.json.reports_columns.json', 'umask.json.reports_duplicated.json', 'umask.json.snapshots.json', 'umask.json.students_duplicated.json', 'umask.json.tutors_phones.json' ) ) );
fresh_archive();
set_seam(
	'process_user',
	static function () {
		return null;
	}
);
$unknown_owner = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'order/unknown.json' );
set_seam( 'process_user', null );
ck( 'where the process\'s user cannot be read, the mode alone decides: a file closed to others is written', is_array( $unknown_owner ), true );

fresh_archive();
set_seam(
	'hook',
	static function ( $stage, $target ) {
		if ( 'write' === $stage ) {
			chmod( $target, 0644 );
		}
	}
);
$opened = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'chmod/opened.json' );
set_seam( 'hook', null );
ck( 'a file opened to others between the first check and the write is caught by the check after the write, and removed', array( said( $opened ), file_exists( $tmp . 'chmod/opened.json.lessons.json' ) ), array( array( 'wpcpm_people_archive_private', 'The archive\'s file opened.json.lessons.json could not be made private to your account, so the archive stopped.' ), false ) );

foreach ( array(
	'a short write'      => array(
		'fwrite',
		static function ( $handle, $text ) {
			return fwrite( $handle, substr( $text, 0, (int) ( strlen( $text ) / 2 ) ) );
		},
	),
	'a close that fails' => array(
		'fclose',
		static function ( $handle ) {
			fclose( $handle );
			return false;
		},
	),
) as $how => $stand_in ) {
	fresh_archive();
	set_seam( $stand_in[0], $stand_in[1] );
	$half = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'chmod/half.json' );
	set_seam( $stand_in[0], $stand_in[0] );
	ck( "{$how} stops the archive with its sentence, and the half-written file is removed", array( said( $half ), glob( $tmp . 'chmod/half.json*' ) ), array( array( 'wpcpm_import_save_write', 'The file could not be written.' ), array() ) );
}

fresh_archive();
set_seam(
	'hook',
	static function ( $stage, $target ) {
		if ( 'create' === $stage && 'raced.json.lessons.json' === basename( $target ) ) {
			file_put_contents( $target, 'planted' );
		}
	}
);
$raced = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'exists/raced.json' );
set_seam( 'hook', null );
ck( 'a file that appears at the name after the check and before the create makes the exclusive create fail, and is left as it was', array( said( $raced ), (string) file_get_contents( $tmp . 'exists/raced.json.lessons.json' ) ), array( $exists, 'planted' ) );
unlink( $tmp . 'exists/raced.json.lessons.json' );
$private_code = source_without( $class, array() );
ck( 'the private check reads the open handle, not the path', array( preg_match( '/function is_private\(\s*\$handle\s*\)/', $private_code ), preg_match( '/fstat\(\s*\$handle\s*\)/', $private_code ), preg_match( '/is_private\(\s*\$target\s*\)/', $private_code ) ), array( 1, 1, 0 ) );

fresh_archive();
$GLOBALS['written_order'] = array();
$chmod_seam->setValue(
	null,
	static function ( $target, $mode ) {
		$GLOBALS['written_order'][] = basename( $target );
		return chmod( $target, $mode );
	}
);
WPCPM_People_Move::archive( new Move_Client(), $tmp . 'order/order.json' );
$chmod_seam->setValue( null, 'chmod' );
ck( 'the manifest is the last file written, after every document', array( end( $GLOBALS['written_order'] ), count( $GLOBALS['written_order'] ) ), array( 'order.json', 10 ) );

fresh_archive();
$phoneless = $GLOBALS['schema_tables'];
foreach ( $phoneless['tables'] as $at => $table ) {
	if ( $tutors_table === $table['id'] ) {
		$phoneless['tables'][ $at ]['fields'] = array_values( array_filter( $table['fields'], static function ( $field ) { return 0 !== strpos( $field['name'], 'Phone' ); } ) );
	}
}
$schema_kept              = $GLOBALS['schema_tables'];
$GLOBALS['schema_tables'] = $phoneless;
$phoneless_client         = new Move_Client();
$phoneless_manifest       = WPCPM_People_Move::archive( $phoneless_client, $tmp . 'tutors/manifest.json' );
$GLOBALS['schema_tables'] = $schema_kept;
ck( 'with no phone column in the base, the Tutors are not asked at all: a request with no fields would give every column', array( in_array( $tutors_table, array_column( $phoneless_client->asked, 'table' ), true ), $phoneless_manifest['tables']['tutors_phones']['rows'], $phoneless_manifest['tables']['tutors_phones']['columns'] ), array( false, 0, 0 ) );
umask( 0077 );

echo "\n=== archive(): a document above part_bytes is split into parts, each checked by the manifest ===\n";

fresh_archive();
$parted   = WPCPM_People_Move::archive( new Move_Client(), $tmp . 'parts/manifest.json', array( 'part_bytes' => 400 ) );
$lessons_files = array_column( $parted['tables']['lessons']['files'], 'name' );
ck( 'the Lessons document is split, each part named <path>.<table>.<n>.json', array( count( $lessons_files ) > 1, $lessons_files[0], end( $lessons_files ) ), array( true, 'manifest.json.lessons.1.json', 'manifest.json.lessons.' . count( $lessons_files ) . '.json' ) );
$joined    = array();
$parts_ok  = true;
foreach ( $parted['tables']['lessons']['files'] as $entry ) {
	$text     = (string) file_get_contents( $tmp . 'parts/' . $entry['name'] );
	$joined   = array_merge( $joined, json_decode( $text, true ) );
	$parts_ok = $parts_ok && hash( 'sha256', $text ) === $entry['sha256'] && strlen( $text ) === $entry['bytes'] && ( strlen( $text ) <= 400 || 1 === count( json_decode( $text, true ) ) );
}
ck( 'each part is whole JSON within part_bytes (a row larger is a part alone), with its own sha256 and size', $parts_ok, true );
ck( 'the parts hold every row once, in order, and the whole document\'s checksum is the same as unsplit', array( array_keys( $joined ), $parted['tables']['lessons']['sha256'] ), array( array_keys( $docs['lessons'] ), $manifest['tables']['lessons']['sha256'] ) );
echo "\n=== The command: --archive=<file>, --archive=-, and the options refused beside them ===\n";

$archive_refusals = array(
	'from'       => 'An archive is read from Airtable itself. Run --archive without --from.',
	'save'       => 'An archive is not a saved read. Run --archive without --save.',
	'since-last' => 'An archive is always whole. Run --archive without --since-last.',
	'files'      => 'An archive fetches no file. Run --archive without --files.',
	'yes'        => 'An archive writes nothing on the site, so it asks for no --yes. Run --archive without it.',
	'dry-run'    => 'An archive writes nothing on the site, so it has no dry run. Run --archive without --dry-run.',
);
foreach ( $archive_refusals as $option => $sentence ) {
	fresh_archive();
	$refusing_client = new Move_Client();
	$refused_run     = run_command( array( 'archive' => $tmp . 'cli/manifest.json', $option => 'from' === $option || 'save' === $option ? $tmp . 'read.json' : true ), $refusing_client );
	ck( "--{$option} beside --archive is refused with its sentence, before anything is read", array( $refused_run['error'], $refusing_client->asked, json_files( 'cli/' ) ), array( $sentence, array(), array() ) );
}
ck( '--part is no option any more, with --archive or without', array( run_command( array( 'archive' => $tmp . 'cli/manifest.json', 'part' => '1' ) )['error'], run_command( array( 'part' => '1' ) )['error'], json_files( 'cli/' ) ), array( 'The import has no option --part.', 'The import has no option --part.', array() ) );
ck( '--archive with no file is refused', run_command( array( 'archive' => true ) )['error'], 'Name the file for the archive\'s manifest, or - for standard output.' );

fresh_archive();
$GLOBALS['env']    = 'production';
$live_cli_client   = new Move_Client();
$live_cli_run      = run_command( array( 'archive' => $tmp . 'cli/manifest.json' ), $live_cli_client );
ck( 'on a live-like site --archive=<file> is refused before any read, and no file is written (items 125 and 167)', array( $live_cli_run['error'], $live_cli_client->asked, json_files( 'cli/' ) ), array( 'On the live site the archive goes to standard output only: use --archive=-.', array(), array() ) );
$GLOBALS['env'] = 'local';
$cli_run        = run_command( array( 'archive' => $tmp . 'cli/manifest.json' ) );
$GLOBALS['env'] = 'production';
ck( '--archive=<file> writes the manifest and its documents on a copy, with no fill', array( $cli_run['error'], count( json_files( 'cli/' ) ), end( $cli_run['cli'] ) ), array( '', 10, array( 'success', 'The manifest and 9 files beside it are written, each for your account alone.' ) ) );
$GLOBALS['env']    = 'local';
$cli_again_client  = new Move_Client();
$cli_again         = run_command( array( 'archive' => $tmp . 'cli/manifest.json' ), $cli_again_client );
$cli_nowhere       = new Move_Client();
$cli_nowhere_run   = run_command( array( 'archive' => $tmp . 'nowhere/manifest.json' ), $cli_nowhere );
$cli_repo          = new Move_Client();
$cli_repo_run      = run_command( array( 'archive' => $tmp . 'repo/exports/manifest.json' ), $cli_repo );
$GLOBALS['env']    = 'production';
ck( 'on a copy, --archive=<file> at a name taken, in a folder that is not there or in a repository is refused before Airtable is read', array( $cli_again['error'], $cli_again_client->asked, $cli_nowhere_run['error'], $cli_nowhere->asked, $cli_repo_run['error'], $cli_repo->asked ), array( 'Files of an archive already sit at this path. Name a new file.', array(), 'That folder does not exist. Make it first, for your account alone.', array(), 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.', array() ) );
ck( 'and prints the rows and attachment cells of each document, and the held line', array( false !== strpos( $cli_run['text'], 'lessons: 5 rows, 1 attachment cell, kept without its file.' ), false !== strpos( $cli_run['text'], 'Held columns are not in this archive; they come with release 2.' ) ), array( true, true ) );
fresh_archive();
$files_before = array_map( 'json_files', array( '', 'archive/', 'parts/', 'part2/', 'cli/', 'pipe/' ) );
$here         = getcwd();
chdir( $tmp . 'pipe/' );
$piped_archive = run_command( array( 'archive' => '-' ) );
chdir( $here );
$pipe_json = json_decode( trim( $piped_archive['out'] ), true );
ck( '--archive=- writes one JSON document to standard output: the manifest and every table', array( $piped_archive['error'], is_array( $pipe_json ) ? array_keys( $pipe_json ) : null, is_array( $pipe_json ) ? array_keys( $pipe_json['tables'] ) : null ), array( '', array( 'manifest', 'tables' ), $expected_tables ) );
ck( 'its manifest is the file form\'s but the files, and its tables are the documents', array( $pipe_json['manifest']['tables']['lessons'] === array_diff_key( $manifest['tables']['lessons'], array( 'files' => 0 ) ), isset( $pipe_json['manifest']['tables']['lessons']['files'] ), $pipe_json['tables']['lessons'] ), array( true, false, $docs['lessons'] ) );
// The manifest comes first and names the tables too: the documents start after its last "tables" key.
$tables_at     = strrpos( $piped_archive['out'], '"tables":{"lessons":' ) + strlen( '"tables":{"lessons":' );
$lessons_bytes = substr( $piped_archive['out'], $tables_at, strpos( $piped_archive['out'], ',"reports_columns":', $tables_at ) - $tables_at );
ck( 'each table on standard output is byte for byte the document the manifest hashed', hash( 'sha256', $lessons_bytes ), $pipe_json['manifest']['tables']['lessons']['sha256'] );
ck( 'nothing is written to any file, in the folder it runs in or any other', array_map( 'json_files', array( '', 'archive/', 'parts/', 'part2/', 'cli/', 'pipe/' ) ), $files_before );
ck( 'the lines go to standard error, and say where the archive went', array( $piped_archive['cli'], false !== strpos( $piped_archive['err'], 'The archive is written to standard output: nothing was written to any file.' ), false !== strpos( $piped_archive['err'], 'lessons: 5 rows' ) ), array( array(), true, true ) );
ck( 'and nothing on the site', site_writes(), array() );

$archive_text = implode( "\n", array( $cli_run['text'], $piped_archive['err'] ) );
$leaked       = array();
foreach ( array( '/Mentor [A-H]\b/', '/Student [A-Z]\b/', '/Tutor [AB]/', '/@/', '/example\.org/i', '/rec[A-Za-z0-9]{14}/', '/att[A-Za-z0-9]{14}/', '/lesson-notes|style-two|\.pdf|\.png/', '/000-000/' ) as $pattern ) {
	if ( preg_match( $pattern, $archive_text ) ) {
		$leaked[] = $pattern;
	}
}
ck( 'the lines are counts only: no name, address, record ID, attachment ID, file name or phone', $leaked, array() );
ck( 'no line has an em dash or an en dash, or starts with "Please"', array( preg_match( '/\x{2014}|\x{2013}/u', $archive_text ), count( preg_grep( '/^Please/', explode( "\n", $archive_text ) ) ) ), array( 0, 0 ) );
ck( 'the archive\'s code holds no writer of WordPress: its only writes are its own files', preg_match( $writers, source_without( $class, array( 'apply', 'remember_seen', 'files_written' ) ) ), 0 );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
