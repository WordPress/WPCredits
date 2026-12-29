<?php
/**
 * The Students Reports files (Students and mentors off Airtable, release 1, task A18): each attachment listed in
 * the tick whose read gave its link, fetched while the link holds, stored privately, keyed by its Airtable
 * attachment ID, and counted; an account's own screenshots copied and left in place (design 7.2, I12).
 *
 * What is pinned here and why:
 *
 * - **The 13 columns** are the `multipleAttachments` entries of `all_types` in the refreshed
 *   `bin/fixtures/reports-table-fields.json`, byte for byte (plan, section 11, item 5): this suite reads the JSON.
 * - **`list_page()` lists each attachment once by its ID.** The same ID again with a new link takes the link and
 *   counts nothing new. Nothing of the row but its record ID, its column and the attachment's own facts (link,
 *   file name, type, size) reaches the option, which is written with autoload off.
 * - **`fetch_listed()` fetches into a temporary file** through the outside-request call, with a timeout and a size
 *   limit, and removes the file on success and on failure. An image goes through `WPCPM_Image_Upload` (private,
 *   generated name, author 0), any other file through `WPCPM_Private_Files::store()`. A refusal is kept with why
 *   and fetched again only after a new listing gives a fresh link; a failed entry keeps no link, only its sha256.
 *   Only Airtable's attachment hosts are asked (`dl.airtable.com`, a host ending with `.airtableusercontent.com`):
 *   any other is refused as `host`, nothing requested (item 167). The request follows no redirect itself; the class
 *   follows three at most, each to those hosts over https, another failing as `host` and never requested, a fourth
 *   as `redirects`. The suite's links name those hosts, as they must
 *   to be asked; no request leaves, since every outside request is stood in. A deadline in the past fetches nothing.
 * - **Nothing is fetched on a rehearsal or development copy** (`may_fetch()` false when the environment is
 *   `local` or `development`): every listed file stays listed, none is stored, and no request is made.
 * - **`for_cells()`** answers the stored entries by column, the unstored left out, and gives an image no account
 *   owns the author it is handed; **`copy_account_images()`** answers the account's own and changes nothing on it.
 * - **`progress()`** counts listed, stored and failed per column.
 * - **Nothing leaves the site but the GETs of the listed links:** no email, no Airtable write.
 *
 * `WPCPM_Image_Upload`, `WPCPM_Student_Report_Form` and `WPCPM_Institutions_Move` are the plugin's own classes,
 * loaded as they are; `WPCPM_Private_Files` and `WPCPM_Settings` are stood in, each whole.
 *
 * Run from the plugin root:  php bin/test-people-files.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require_once __DIR__ . '/stubs/temp-dir.php';

$GLOBALS['options']     = array();
$GLOBALS['calls']       = array();
$GLOBALS['http']        = array();
$GLOBALS['responses']   = array();
$GLOBALS['posts']       = array();
$GLOBALS['umeta']       = array();
$GLOBALS['mails']       = array();
$GLOBALS['private']     = array();
$GLOBALS['env']         = 'production';
$GLOBALS['password']    = 0;
$GLOBALS['settings']    = array();
$GLOBALS['attachments'] = 0;
$GLOBALS['erased_rows'] = array(); // Rows the erasure's class answers as held by an erased or marked enrollment.
$GLOBALS['erased_asks'] = array(); // Each ask of it, the rows it was given.
$GLOBALS['lock_busy']   = array(); // Lock names another request holds, with how many more takes it keeps them for (-1: for good).
$GLOBALS['lock_events'] = array(); // Every take and release, in order: array( 'take'|'release', name, had ).
$GLOBALS['on_take']     = null;    // Run once, at the next take of the files lock, before it answers.
$GLOBALS['on_request']  = null;    // Run once, inside the next outside request, as another request would at that moment.

// Every option write of the run, never reset with the call log.
$GLOBALS['option_writes'] = array();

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

function wpcpm_test_call( $name, $args ) {
	$GLOBALS['calls'][] = array( $name, $args );
}

function wpcpm_test_calls( $name ) {
	return count(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) use ( $name ) {
				return $name === $call[0];
			}
		)
	);
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function wp_get_environment_type() {
	return $GLOBALS['env'];
}

function get_temp_dir() {
	return wpcpm_test_temp_dir();
}

// Options: a scalar comes back as a string, as get_option() answers one read from the database (section 11,
// item 18); an array comes back as stored.
function get_option( $name, $default = false ) {
	if ( ! array_key_exists( $name, $GLOBALS['options'] ) ) {
		return $default;
	}

	$value = $GLOBALS['options'][ $name ];

	return is_scalar( $value ) ? (string) $value : $value;
}

function update_option( $name, $value, $autoload = null ) {
	wpcpm_test_call( 'update_option', array( $name, $autoload ) );
	$GLOBALS['option_writes'][] = array( 'update_option', array( $name, $autoload ) );
	$GLOBALS['options'][ $name ] = $value;

	return true;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	wpcpm_test_call( 'add_option', array( $name, $autoload ) );
	$GLOBALS['option_writes'][] = array( 'add_option', array( $name, $autoload ) );
	$GLOBALS['options'][ $name ] = $value;

	return true;
}

function delete_option( $name ) {
	wpcpm_test_call( 'delete_option', array( $name ) );
	unset( $GLOBALS['options'][ $name ] );

	return true;
}

// User meta: the account's screenshot map, read back as stored; every write is recorded.
function get_user_meta( $user_id, $key = '', $single = false ) {
	$value = isset( $GLOBALS['umeta'][ (int) $user_id ][ $key ] ) ? $GLOBALS['umeta'][ (int) $user_id ][ $key ] : '';

	if ( is_scalar( $value ) ) {
		$value = (string) $value;
	}

	return $single ? $value : ( '' === $value ? array() : array( $value ) );
}

function update_user_meta( $user_id, $key, $value ) {
	wpcpm_test_call( 'update_user_meta', array( $user_id, $key ) );
	$GLOBALS['umeta'][ (int) $user_id ][ $key ] = $value;

	return true;
}

function delete_user_meta( $user_id, $key ) {
	wpcpm_test_call( 'delete_user_meta', array( $user_id, $key ) );
	unset( $GLOBALS['umeta'][ (int) $user_id ][ $key ] );

	return true;
}

function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mails'][] = array( $to, $subject );

	return true;
}

// The outside requests: every one is recorded under its function's name; a streamed GET writes the body into the
// file it is handed, as core does.
function wpcpm_test_request( $function, $url, $args ) {
	$GLOBALS['http'][] = array( $function, $url, $args );

	if ( is_callable( $GLOBALS['on_request'] ) ) {
		$hook                  = $GLOBALS['on_request'];
		$GLOBALS['on_request'] = null;
		$hook();
	}

	$reply = isset( $GLOBALS['responses'][ $url ] ) ? $GLOBALS['responses'][ $url ] : array( 'code' => 404, 'body' => '' );

	if ( $reply instanceof WP_Error ) {
		return $reply;
	}

	if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
		$body = (string) $reply['body'];

		if ( isset( $args['limit_response_size'] ) && strlen( $body ) > (int) $args['limit_response_size'] ) {
			$body = substr( $body, 0, (int) $args['limit_response_size'] );
		}

		file_put_contents( $args['filename'], $body );
	}

	// A redirect's next address, in a Location header, as core hands the response back when it follows none.
	return array(
		'headers'  => isset( $reply['location'] ) ? array( 'location' => $reply['location'] ) : array(),
		'response' => array( 'code' => $reply['code'] ),
		'body'     => empty( $args['stream'] ) ? (string) $reply['body'] : '',
	);
}

function wp_remote_retrieve_header( $response, $header ) {
	return is_array( $response ) && isset( $response['headers'][ strtolower( $header ) ] ) ? $response['headers'][ strtolower( $header ) ] : '';
}

function wp_remote_get( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_remote_get', $url, $args );
}

function wp_safe_remote_get( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_safe_remote_get', $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_remote_post', $url, $args );
}

function wp_safe_remote_post( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_safe_remote_post', $url, $args );
}

function wp_remote_request( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_remote_request', $url, $args );
}

function wp_safe_remote_request( $url, $args = array() ) {
	return wpcpm_test_request( 'wp_safe_remote_request', $url, $args );
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}

// What WPCPM_Image_Upload needs, as bin/test-image-upload.php stands it in.
function esc_url_raw( $url, $protocols = null ) {
	return preg_match( '#^https?://#i', (string) $url ) ? $url : '';
}

function sanitize_file_name( $name ) {
	return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $name );
}

function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function trailingslashit( $text ) {
	return rtrim( $text, '/' ) . '/';
}

function wp_unique_filename( $dir, $name ) {
	$i   = 0;
	$try = $name;

	while ( file_exists( $dir . '/' . $try ) ) {
		$try = preg_replace( '/(\.[a-z]+)$/', '-' . ( ++$i ) . '$1', $name );
	}

	return $try;
}

function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	return substr( str_repeat( 'GeNeRaTeD0123456789', 4 ), 0, (int) $length - 4 ) . sprintf( '%04d', ++$GLOBALS['password'] );
}

function wp_upload_dir() {
	$dir = wpcpm_test_temp_dir() . 'uploads';

	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0700, true );
	}

	return array(
		'path'  => $dir,
		'url'   => 'https://example.org/wp-content/uploads',
		'error' => false,
	);
}

function wp_slash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_slash', $value );
	}

	return is_string( $value ) ? addslashes( $value ) : $value;
}

function stripslashes_deep( $value ) {
	return is_array( $value ) ? array_map( 'stripslashes_deep', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

function wp_insert_attachment( $args, $file, $parent = 0, $wp_error = false ) {
	$args = stripslashes_deep( $args );
	wpcpm_test_call( 'wp_insert_attachment', array( $args, $file ) );

	$id = 500 + ( ++$GLOBALS['attachments'] );

	$post              = new stdClass();
	$post->ID          = $id;
	$post->post_type   = 'attachment';
	$post->post_status = $args['post_status'];
	$post->post_author = (string) (int) $args['post_author'];
	$post->post_title  = $args['post_title'];
	$post->file        = $file;

	$GLOBALS['posts'][ $id ] = $post;

	return $id;
}

function wp_generate_attachment_metadata( $id, $file ) {
	return array( 'file' => basename( $file ) );
}

function wp_update_attachment_metadata( $id, $data ) {
	return true;
}

function wp_delete_file( $path ) {
	if ( file_exists( $path ) ) {
		unlink( $path );
	}
}

function get_post( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null;
}

function wp_update_post( $postarr, $wp_error = false ) {
	wpcpm_test_call( 'wp_update_post', array( $postarr ) );

	if ( isset( $GLOBALS['posts'][ (int) $postarr['ID'] ] ) && isset( $postarr['post_author'] ) ) {
		$GLOBALS['posts'][ (int) $postarr['ID'] ]->post_author = (string) (int) $postarr['post_author'];
	}

	return (int) $postarr['ID'];
}

function wp_delete_attachment( $id, $force = false ) {
	wpcpm_test_call( 'wp_delete_attachment', array( $id, $force ) );
	unset( $GLOBALS['posts'][ (int) $id ] );

	return true;
}

function get_attached_file( $id ) {
	return isset( $GLOBALS['posts'][ (int) $id ]->file ) ? $GLOBALS['posts'][ (int) $id ]->file : false;
}

class WPCPM_Test_Editor {
	private $path;

	public function __construct( $path ) {
		$this->path = $path;
	}

	public function save( $dest, $mime = null ) {
		copy( $this->path, $dest );
		$size = getimagesize( $dest );

		return array(
			'path'      => $dest,
			'file'      => basename( $dest ),
			'width'     => $size[0],
			'height'    => $size[1],
			'mime-type' => $size['mime'],
		);
	}
}

function wp_get_image_editor( $path ) {
	return new WPCPM_Test_Editor( $path );
}

// Stood in whole: the settings, read by the image handler's size ceiling.
class WPCPM_Settings {
	public static function get_value( $key, $default = null ) {
		return isset( $GLOBALS['settings'][ $key ] ) ? $GLOBALS['settings'][ $key ] : $default;
	}
}

// Stood in whole, with the real class's signature and its one-extension rule: the encrypted store.
class WPCPM_Private_Files {
	const EXTENSIONS = array( 'pdf', 'png', 'jpg', 'webp' );

	public static function store( $bytes, $extension = 'pdf' ) {
		wpcpm_test_call( 'private_store', array( strlen( (string) $bytes ), $extension ) );

		if ( '' === (string) $bytes ) {
			return new WP_Error( 'wpcpm_private_empty', 'There was nothing to store.' );
		}

		if ( ! in_array( (string) $extension, self::EXTENSIONS, true ) ) {
			return new WP_Error( 'wpcpm_private_extension', 'That is not a file extension this store accepts.' );
		}

		$relative                       = '2026/' . bin2hex( random_bytes( 16 ) ) . '.' . $extension;
		$GLOBALS['private'][ $relative ] = (string) $bytes;

		return array(
			'path'   => $relative,
			'sha256' => hash( 'sha256', (string) $bytes ),
			'size'   => strlen( (string) $bytes ),
		);
	}

	public static function forget( $relative ) {
		wpcpm_test_call( 'private_forget', array( (string) $relative ) );

		// A path the suite names here answers false, as forget() does for a file it could not remove.
		if ( isset( $GLOBALS['forget_fails'] ) && in_array( (string) $relative, $GLOBALS['forget_fails'], true ) ) {
			return false;
		}

		unset( $GLOBALS['private'][ (string) $relative ] );

		return true;
	}
}

// The object cache stood in, empty: the file list reads its option past it.
function wp_cache_delete( $key, $group = '' ) {
	wpcpm_test_call( 'wp_cache_delete', array( $key, $group ) );

	return true;
}

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	$found = false;

	return false;
}

function wp_cache_set( $key, $data, $group = '', $expire = 0 ) {
	return true;
}

// The lock stood in with the real one's signatures: a row is held by one token; a name in `$GLOBALS['lock_busy']` is held
// by another request, for as many takes as it counts (-1 for good); every take and release is recorded.
class WPCPM_Lock {
	public static $held = array();
	private static $next = 1900000000;

	public static function take( $name, $ttl ) {
		if ( is_callable( $GLOBALS['on_take'] ) ) {
			$hook                = $GLOBALS['on_take'];
			$GLOBALS['on_take'] = null;
			$hook();
		}

		$name = (string) $name;
		$busy = isset( $GLOBALS['lock_busy'][ $name ] ) ? (int) $GLOBALS['lock_busy'][ $name ] : 0;

		if ( 0 !== $busy || isset( self::$held[ $name ] ) ) {
			if ( $busy > 0 ) {
				--$GLOBALS['lock_busy'][ $name ];
			}

			$GLOBALS['lock_events'][] = array( 'take', $name, false );

			return '';
		}

		self::$next += 1000;
		self::$held[ $name ]      = (string) self::$next;
		$GLOBALS['lock_events'][] = array( 'take', $name, true );

		return (string) self::$next;
	}

	// A holder's lease moved on: the row answers a later token, only while it holds the one asked with. A name in
	// `$GLOBALS['lock_taken_over']` was taken over by another request just before: its row holds another token.
	public static function extend( $name, $token, $ttl ) {
		$name = (string) $name;

		if ( isset( $GLOBALS['lock_taken_over'][ $name ] ) ) {
			self::$held[ $name ] = (string) $GLOBALS['lock_taken_over'][ $name ];
			unset( $GLOBALS['lock_taken_over'][ $name ] );
		}

		$had = isset( self::$held[ $name ] ) && self::$held[ $name ] === (string) $token;

		$GLOBALS['lock_events'][] = array( 'extend', $name, $had );

		if ( ! $had ) {
			return '';
		}

		self::$next += 1000;
		self::$held[ $name ] = (string) self::$next;

		return (string) self::$next;
	}

	public static function release( $name, $token ) {
		$name = (string) $name;
		$had  = isset( self::$held[ $name ] ) && self::$held[ $name ] === (string) $token;

		if ( $had ) {
			unset( self::$held[ $name ] );
		}

		$GLOBALS['lock_events'][] = array( 'release', $name, $had );

		return $had;
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-image-upload.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-report-pictures.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-move.php';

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

function png_bytes( $width, $height ) {
	$path  = wpcpm_test_tempnam( 'fixture', 'png' );
	$image = imagecreatetruecolor( $width, $height );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 30, 120, 200 ) );
	imagepng( $image, $path );
	$bytes = (string) file_get_contents( $path );
	unlink( $path );

	return $bytes;
}

// A large canvas as a palette image: one byte a pixel while it is drawn, so the suite stays inside a small memory limit.
function big_png_bytes( $width, $height ) {
	$path  = wpcpm_test_tempnam( 'fixture', 'png' );
	$image = imagecreate( $width, $height );
	imagecolorallocate( $image, 30, 120, 200 );
	imagepng( $image, $path, 9 );
	$bytes = (string) file_get_contents( $path );
	unlink( $path );

	return $bytes;
}

function attachment( $id, $link, $name, $type, $size ) {
	return array(
		'id'       => $id,
		'url'      => $link,
		'filename' => $name,
		'size'     => $size,
		'type'     => $type,
		'width'    => 400,
		'height'   => 300,
	);
}

// The suite's own temporary files: the fetch's reserved names and the image handler's re-saved copies.
function leftovers() {
	$found = array_merge(
		(array) glob( get_temp_dir() . 'wpcpm-people-file-*' ),
		(array) glob( get_temp_dir() . 'wpcpm-image-*' )
	);

	return array_values( array_filter( $found, 'is_file' ) );
}

function http_calls() {
	return count( $GLOBALS['http'] );
}

function option_writes() {
	return array_values(
		array_filter(
			$GLOBALS['calls'],
			static function ( $call ) {
				return in_array( $call[0], array( 'update_option', 'add_option' ), true ) && 'wpcpm_people_files' === $call[1][0];
			}
		)
	);
}

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

$src = (string) file_get_contents( $class_file );

$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/reports-table-fields.json' ), true );
$columns = array();

foreach ( $fixture['all_types'] as $name => $type ) {
	if ( 'multipleAttachments' === $type ) {
		$columns[] = $name;
	}
}

$png   = png_bytes( 400, 300 );
$pdf   = "%PDF-1.4\n% An invented two-line document.\n%%EOF\n";
$col_a = $columns[0];
$col_b = $columns[1];
$col_c = $columns[2];

echo "=== The public face is 4.10's (section 11, item 12) ===\n";

$reflection = new ReflectionClass( 'WPCPM_People_Files' );
$public     = array();

foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$public[] = $method->getName();
}

sort( $public );
$constants = array();

foreach ( $reflection->getReflectionConstants() as $constant ) {
	if ( $constant->isPublic() ) {
		$constants[ $constant->getName() ] = $constant->getValue();
	}
}

ck( 'a final class', $reflection->isFinal(), true );
ck( 'the nine public methods of 4.10, delete_all() for uninstall and images_of() for the Student Report Card, with the file list\'s lock, its one other writer, its fresh read and its lease (holding(), renew()), every one static', array( $public, count( array_filter( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ), static function ( $m ) { return $m->isStatic(); } ) ) ), array( array( 'copy_account_images', 'delete_all', 'fetch_listed', 'file_columns', 'for_cells', 'forget_entries', 'holding', 'images_of', 'list_page', 'listed', 'may_fetch', 'progress', 'renew', 'with_lock' ), 14 ) );
ck( 'two public constants: OPT, the option, and LOCK, the lock every writer of it takes', $constants, array( 'OPT' => 'wpcpm_people_files', 'LOCK' => 'wpcpm_people_files_lock' ) );

echo "\n=== file_columns() is the fixture's 13 attachment columns, byte for byte ===\n";

ck( 'the fixture holds 13 attachment columns under all_types (its types key holds fewer)', array( count( $columns ), count( array_filter( $fixture['types'], static function ( $t ) { return 'multipleAttachments' === $t; } ) ) < 13 ), array( 13, true ) );
ck( 'file_columns() equals them, in the fixture order', WPCPM_People_Files::file_columns(), $columns );
ck( 'and there are 13', count( WPCPM_People_Files::file_columns() ), 13 );

echo "\n=== may_fetch() reads the environment as the rehearsal does ===\n";

foreach ( array( 'production' => true, 'staging' => true, 'local' => false, 'development' => false ) as $env => $may ) {
	$GLOBALS['env'] = $env;
	ck( "environment {$env}: " . ( $may ? 'fetches' : 'never fetches' ), WPCPM_People_Files::may_fetch(), $may );
	ck( "environment {$env}: the same answer as WPCPM_Institutions_Move::rehearsal(), negated", WPCPM_People_Files::may_fetch(), ! WPCPM_Institutions_Move::rehearsal() );
}

$GLOBALS['env'] = 'production';

echo "\n=== list_page() lists each attachment once by its ID ===\n";

$page_one = array(
	array(
		'id'     => 'recAAAAAAAAAAAAA1',
		'fields' => array(
			'Free text answer 1' => 'An invented answer that must not reach the option.',
			$col_a               => array( attachment( 'attAAAAAAAAAAAAA1', 'https://v5.airtableusercontent.com/invented/a1', 'screenshot-a.png', 'image/png', strlen( $png ) ) ),
			$col_b               => array( attachment( 'attAAAAAAAAAAAAA2', 'https://v5.airtableusercontent.com/invented/a2', 'report-a.pdf', 'application/pdf', strlen( $pdf ) ) ),
		),
	),
);

$page_two = array(
	array(
		'id'     => 'recBBBBBBBBBBBBB1',
		'fields' => array(
			$col_a              => array(
				attachment( 'attBBBBBBBBBBBBB1', 'https://v5.airtableusercontent.com/invented/b1', 'screenshot-b.png', 'image/png', strlen( $png ) ),
				attachment( 'attBBBBBBBBBBBBB2', 'https://v5.airtableusercontent.com/invented/b2', 'screenshot-c.png', 'image/png', strlen( $png ) ),
			),
			'Not a file column' => array( attachment( 'attBBBBBBBBBBBBB9', 'https://v5.airtableusercontent.com/invented/b9', 'other.png', 'image/png', 10 ) ),
		),
	),
);

$GLOBALS['calls'] = array();
ck( 'the first page: two new', WPCPM_People_Files::list_page( $page_one ), 2 );
ck( 'the second page: two new, the column that is not a file column left out', WPCPM_People_Files::list_page( $page_two ), 2 );
ck( 'the first page again: nothing new', WPCPM_People_Files::list_page( $page_one ), 0 );

$listed = get_option( 'wpcpm_people_files', array() );
ck( 'four attachments listed, keyed by their IDs', array_keys( $listed ), array( 'attAAAAAAAAAAAAA1', 'attAAAAAAAAAAAAA2', 'attBBBBBBBBBBBBB1', 'attBBBBBBBBBBBBB2' ) );
ck(
	'one listed entry: its row, column, link, file name, type and size',
	$listed['attAAAAAAAAAAAAA1'],
	array(
		'row'    => 'recAAAAAAAAAAAAA1',
		'column' => $col_a,
		'link'   => 'https://v5.airtableusercontent.com/invented/a1',
		'name'   => 'screenshot-a.png',
		'type'   => 'image/png',
		'size'   => strlen( $png ),
	)
);
ck( 'no answer of the row reaches the option', false !== strpos( serialize( $listed ), 'An invented answer' ), false );
ck( 'nothing was fetched while listing', http_calls(), 0 );

$moved                                           = $page_one;
$moved[0]['fields'][ $col_a ][0]['url']          = 'https://v5.airtableusercontent.com/invented/a1-fresh';
ck( 'the same ID with a new link: nothing new', WPCPM_People_Files::list_page( $moved ), 0 );
$listed = get_option( 'wpcpm_people_files', array() );
ck( 'and the link is the new one', $listed['attAAAAAAAAAAAAA1']['link'], 'https://v5.airtableusercontent.com/invented/a1-fresh' );
ck( 'still four listed', count( $listed ), 4 );

$writes = option_writes();
ck( 'the option is written with autoload off, every time', array( count( $writes ) > 0, array_values( array_unique( array_map( static function ( $w ) { return var_export( $w[1][1], true ); }, $writes ) ) ) ), array( true, array( 'false' ) ) );

echo "\n=== Nothing is fetched on a rehearsal or development copy ===\n";

foreach ( array( 'local', 'development' ) as $env ) {
	$GLOBALS['env']  = $env;
	$GLOBALS['http'] = array();
	$answer          = WPCPM_People_Files::fetch_listed( 0 );
	ck( "environment {$env}: nothing fetched, nothing failed, four left", $answer, array( 'fetched' => 0, 'failed' => 0, 'left' => 4 ) );
	ck( "environment {$env}: wp_remote_get() and wp_safe_remote_get() never called", http_calls(), 0 );
	$progress = WPCPM_People_Files::progress();
	ck( "environment {$env}: every listed file counted listed, none stored", array( $progress[ $col_a ]['listed'], $progress[ $col_a ]['stored'], $progress[ $col_b ]['listed'], $progress[ $col_b ]['stored'] ), array( 3, 0, 1, 0 ) );
	ck( "environment {$env}: no temporary file made", leftovers(), array() );
}

$GLOBALS['env'] = 'production';

echo "\n=== Nothing is fetched once the site keeps both records ===\n";

// The two records' own switches, as far as the client asks: declared here, so every check above ran without them.
if ( ! class_exists( 'WPCPM_People' ) && ! class_exists( 'WPCPM_Institutions_Index' ) ) {
	class WPCPM_People {
		public static $on = false;
		public static function on_site() { return self::$on; }
	}
	class WPCPM_Institutions_Index {
		public static $on = false;
		public static function on_site() { return self::$on; }
	}
}

$listed_before                = serialize( get_option( WPCPM_People_Files::OPT ) );
$GLOBALS['http']              = array();
WPCPM_People::$on             = true;
WPCPM_Institutions_Index::$on = true;
ck( 'nothing fetched, nothing failed, four left', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 0, 'failed' => 0, 'left' => 4 ) );
ck( 'no request made, no temporary file, and the list left as it was, no file marked refused', array( http_calls(), leftovers(), serialize( get_option( WPCPM_People_Files::OPT ) ) === $listed_before ), array( 0, array(), true ) );

$download = new ReflectionMethod( 'WPCPM_People_Files', 'download' );
if ( PHP_VERSION_ID < 80100 ) {
	$download->setAccessible( true );
}
ck( 'the download itself refuses too, before its request', array( $download->invoke( null, 'https://v5.airtableusercontent.com/invented/a2', '', 0.0 ), http_calls() ), array( 'closed', 0 ) );
WPCPM_People::$on             = false;
WPCPM_Institutions_Index::$on = false;

echo "\n=== A deadline in the past fetches nothing ===\n";

$GLOBALS['http'] = array();
ck( 'nothing fetched, the four answered left', WPCPM_People_Files::fetch_listed( microtime( true ) - 1 ), array( 'fetched' => 0, 'failed' => 0, 'left' => 4 ) );
ck( 'no request made', http_calls(), 0 );

echo "\n=== fetch_listed() stores an image and a PDF, and keeps a refusal with why ===\n";

$GLOBALS['responses'] = array(
	'https://v5.airtableusercontent.com/invented/a1-fresh' => array( 'code' => 200, 'body' => $png ),
	'https://v5.airtableusercontent.com/invented/a2'       => array( 'code' => 200, 'body' => $pdf ),
	'https://v5.airtableusercontent.com/invented/b1'       => array( 'code' => 403, 'body' => 'Forbidden' ),
	'https://v5.airtableusercontent.com/invented/b2'       => array( 'code' => 200, 'body' => $png ),
);
$GLOBALS['http']  = array();
$GLOBALS['calls'] = array();

ck( 'three fetched, one failed, none left', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 3, 'failed' => 1, 'left' => 0 ) );
ck( 'one GET per listed file, each to its own link', array_column( $GLOBALS['http'], 1 ), array( 'https://v5.airtableusercontent.com/invented/a1-fresh', 'https://v5.airtableusercontent.com/invented/a2', 'https://v5.airtableusercontent.com/invented/b1', 'https://v5.airtableusercontent.com/invented/b2' ) );

$request = $GLOBALS['http'][0];
ck( 'through the safe outside-request call, a GET', array_values( array_unique( array_column( $GLOBALS['http'], 0 ) ) ), array( 'wp_safe_remote_get' ) );
ck(
	'with a timeout, a size limit, and streamed into a temporary file of the site\'s temp directory',
	array(
		isset( $request[2]['timeout'] ) && $request[2]['timeout'] > 0 && $request[2]['timeout'] <= 30,
		isset( $request[2]['limit_response_size'] ) && $request[2]['limit_response_size'] > 0,
		! empty( $request[2]['stream'] ),
		isset( $request[2]['filename'] ) && realpath( dirname( $request[2]['filename'] ) ) === realpath( get_temp_dir() ),
	),
	array( true, true, true, true )
);
ck( 'no temporary file is left behind, on success or on failure', leftovers(), array() );

$inserts = array_values( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_insert_attachment' === $c[0]; } ) );
ck( 'two images went through the image path', count( $inserts ), 2 );
ck(
	'each private, author 0, under a generated name',
	array_map(
		static function ( $c ) {
			return array( $c[1][0]['post_status'], $c[1][0]['post_author'], false !== strpos( basename( $c[1][1] ), 'GeNeRaTeD' ) );
		},
		$inserts
	),
	array( array( 'private', 0, true ), array( 'private', 0, true ) )
);
ck( 'named after the question, never after the file name it came with', array( false !== strpos( basename( $inserts[0][1][1] ), 'screenshot-a' ), $inserts[0][1][0]['post_title'] ), array( false, sanitize_text_field( $col_a ) ) );
ck( 'the PDF went through the private files path, its bytes and the extension pdf', array( wpcpm_test_calls( 'private_store' ), $GLOBALS['calls'][ array_search( 'private_store', array_column( $GLOBALS['calls'], 0 ), true ) ][1] ), array( 1, array( strlen( $pdf ), 'pdf' ) ) );

$listed = get_option( 'wpcpm_people_files', array() );
$image  = $listed['attAAAAAAAAAAAAA1']['stored'];
$file   = $listed['attAAAAAAAAAAAAA2']['stored'];
ck( 'the stored image keeps the Airtable ID, the attachment ID and the name', array( array_keys( $image ), $image['airtable'], $image['attachment'] > 0, $image['name'] ), array( array( 'airtable', 'attachment', 'name' ), 'attAAAAAAAAAAAAA1', true, 'screenshot-a.png' ) );
ck( 'the stored PDF keeps the Airtable ID, path, sha256, size and name', array( array_keys( $file ), $file['airtable'], isset( $GLOBALS['private'][ $file['path'] ] ), $file['sha256'], $file['size'], $file['name'] ), array( array( 'airtable', 'path', 'sha256', 'size', 'name' ), 'attAAAAAAAAAAAAA2', true, hash( 'sha256', $pdf ), strlen( $pdf ), 'report-a.pdf' ) );
ck( 'a stored entry keeps no link', array( isset( $listed['attAAAAAAAAAAAAA1']['link'] ), isset( $listed['attAAAAAAAAAAAAA2']['link'] ) ), array( false, false ) );
ck( 'the 403 is kept failed with its status', $listed['attBBBBBBBBBBBBB1']['failed'], 'http_403' );
ck( 'and a failed entry keeps no link: the signed link is dropped, a later listing gives a fresh one (item 167)', array( isset( $listed['attBBBBBBBBBBBBB1']['link'] ), false !== strpos( serialize( $listed['attBBBBBBBBBBBBB1'] ), 'airtableusercontent' ) ), array( false, false ) );

$progress = WPCPM_People_Files::progress();
ck( 'progress(): the first column, three listed, two stored, the 403 failed with why', $progress[ $col_a ], array( 'listed' => 3, 'stored' => 2, 'failed' => array( 'attBBBBBBBBBBBBB1' => 'http_403' ) ) );
ck( 'progress(): the second column, one listed, one stored', $progress[ $col_b ], array( 'listed' => 1, 'stored' => 1, 'failed' => array() ) );
ck( 'progress(): every file column answers, an empty one with zeros', array( array_keys( $progress ), $progress[ $col_c ] ), array( $columns, array( 'listed' => 0, 'stored' => 0, 'failed' => array() ) ) );

echo "\n=== A file is fetched once; a failure again only after a fresh link ===\n";

$GLOBALS['http'] = array();
ck( 'a second fetch: nothing to do, the failure not tried with its old link', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 0, 'failed' => 0, 'left' => 0 ) );
ck( 'no request made', http_calls(), 0 );

ck( 'the same link listed again: nothing new, and still failed', array( WPCPM_People_Files::list_page( $page_two ), get_option( 'wpcpm_people_files' )['attBBBBBBBBBBBBB1']['failed'] ), array( 0, 'http_403' ) );
ck( 'and still not tried', array( WPCPM_People_Files::fetch_listed( 0 ), http_calls() ), array( array( 'fetched' => 0, 'failed' => 0, 'left' => 0 ), 0 ) );

$fresh                                    = $page_two;
$fresh[0]['fields'][ $col_a ][0]['url']   = 'https://v5.airtableusercontent.com/invented/b1-fresh';
$GLOBALS['responses']['https://v5.airtableusercontent.com/invented/b1-fresh'] = array( 'code' => 200, 'body' => $png );
ck( 'a fresh link listed: nothing new', WPCPM_People_Files::list_page( $fresh ), 0 );
ck( 'and fetched again, once, at the fresh link', array( WPCPM_People_Files::fetch_listed( 0 ), array_column( $GLOBALS['http'], 1 ) ), array( array( 'fetched' => 1, 'failed' => 0, 'left' => 0 ), array( 'https://v5.airtableusercontent.com/invented/b1-fresh' ) ) );
ck( 'stored now, the failure gone', array( isset( get_option( 'wpcpm_people_files' )['attBBBBBBBBBBBBB1']['stored'] ), isset( get_option( 'wpcpm_people_files' )['attBBBBBBBBBBBBB1']['failed'] ) ), array( true, false ) );
ck( 'a stored file listed again with a new link is not fetched again', array( WPCPM_People_Files::list_page( $moved ), WPCPM_People_Files::fetch_listed( 0 )['fetched'] ), array( 0, 0 ) );
ck( 'still no temporary file left', leftovers(), array() );

echo "\n=== Refusals, each kept with why and no file left ===\n";

$odd = array(
	array(
		'id'     => 'recCCCCCCCCCCCCC1',
		'fields' => array(
			$col_c => array(
				attachment( 'attCCCCCCCCCCCCC1', 'https://v5.airtableusercontent.com/invented/c1', 'screenshot-d.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCC2', 'http://v5.airtableusercontent.com/invented/c2', 'screenshot-e.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCC3', 'https://v5.airtableusercontent.com/invented/c3', 'huge.png', 'image/png', 200 * 1024 * 1024 ),
				// Named as a picture and listed as something else: the store takes a PNG, but not from here.
				attachment( 'attCCCCCCCCCCCCC4', 'https://v5.airtableusercontent.com/invented/c4', 'notes.png', 'text/plain', 12 ),
				attachment( 'attCCCCCCCCCCCCC5', 'https://v5.airtableusercontent.com/invented/c5', 'screenshot-f.png', 'image/png', 40 ),
				attachment( 'not-an-attachment-id', 'https://v5.airtableusercontent.com/invented/c6', 'screenshot-g.png', 'image/png', 40 ),
				// Hosts that are not Airtable's attachment hosts (item 167), each a look-alike but the first.
				attachment( 'attCCCCCCCCCCCCC7', 'https://example.org/files/c7', 'screenshot-h.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCC8', 'https://airtableusercontent.com.example.org/c8', 'screenshot-i.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCC9', 'https://otherairtableusercontent.com/c9', 'screenshot-j.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCCA', 'https://dl.airtable.com.example.org/ca', 'screenshot-k.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCCB', 'https://user:pass@example.org/@v5.airtableusercontent.com/cb', 'screenshot-l.png', 'image/png', 40 ),
				// And the two hosts of Airtable's own: dl.airtable.com, and a host under airtableusercontent.com in capitals.
				attachment( 'attCCCCCCCCCCCCCC', 'https://dl.airtable.com/invented/cc', 'screenshot-m.png', 'image/png', 40 ),
				attachment( 'attCCCCCCCCCCCCCD', 'https://V5.AirtableUserContent.com/invented/cd', 'screenshot-n.png', 'image/png', 40 ),
			),
		),
	),
);
$GLOBALS['responses']['https://v5.airtableusercontent.com/invented/c1'] = array( 'code' => 200, 'body' => 'not an image at all' );
$GLOBALS['responses']['https://v5.airtableusercontent.com/invented/c4'] = array( 'code' => 200, 'body' => 'invented text' );
$GLOBALS['responses']['https://v5.airtableusercontent.com/invented/c5'] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
$GLOBALS['responses']['https://dl.airtable.com/invented/cc']            = array( 'code' => 403, 'body' => 'Forbidden' );
$GLOBALS['responses']['https://V5.AirtableUserContent.com/invented/cd'] = array( 'code' => 403, 'body' => 'Forbidden' );
$GLOBALS['http']                                     = array();

ck( 'twelve new; an ID that is not an attachment ID is not listed', WPCPM_People_Files::list_page( $odd ), 12 );
ck( 'none stored, twelve failed', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 0, 'failed' => 12, 'left' => 0 ) );
ck( 'the plain-http link, the file past the size limit, the type no store takes and every host that is not Airtable\'s are never requested', array_column( $GLOBALS['http'], 1 ), array( 'https://v5.airtableusercontent.com/invented/c1', 'https://v5.airtableusercontent.com/invented/c5', 'https://dl.airtable.com/invented/cc', 'https://V5.AirtableUserContent.com/invented/cd' ) );
ck(
	'each kept with why, another host with a code of its own',
	WPCPM_People_Files::progress()[ $col_c ]['failed'],
	array(
		'attCCCCCCCCCCCCC1' => 'wpcpm_image_type',
		'attCCCCCCCCCCCCC2' => 'link',
		'attCCCCCCCCCCCCC3' => 'too_large',
		'attCCCCCCCCCCCCC4' => 'extension',
		'attCCCCCCCCCCCCC5' => 'http_request_failed',
		'attCCCCCCCCCCCCC7' => 'host',
		'attCCCCCCCCCCCCC8' => 'host',
		'attCCCCCCCCCCCCC9' => 'host',
		'attCCCCCCCCCCCCCA' => 'host',
		'attCCCCCCCCCCCCCB' => 'host',
		'attCCCCCCCCCCCCCC' => 'http_403',
		'attCCCCCCCCCCCCCD' => 'http_403',
	)
);
$odd_listed = get_option( 'wpcpm_people_files', array() );
$odd_links  = array();
foreach ( $odd_listed as $odd_id => $odd_entry ) {
	if ( isset( $odd_entry['failed'] ) && isset( $odd_entry['link'] ) ) {
		$odd_links[] = $odd_id;
	}
}
ck( 'no failed entry keeps its link', $odd_links, array() );
ck( 'no temporary file left by a refusal', leftovers(), array() );

echo "\n=== A redirect is held to the same hosts as the first address (section 11, item 167) ===\n";

$col_e     = $columns[4];
$e         = 'https://v5.airtableusercontent.com/invented/';
$redirects = array(
	array(
		'id'     => 'recEEEEEEEEEEEEE1',
		'fields' => array(
			$col_e => array(
				attachment( 'attEEEEEEEEEEEEE1', $e . 'e1', 'screenshot-o.png', 'image/png', strlen( $png ) ),
				attachment( 'attEEEEEEEEEEEEE2', $e . 'e2', 'screenshot-p.png', 'image/png', strlen( $png ) ),
				attachment( 'attEEEEEEEEEEEEE3', $e . 'e3', 'screenshot-q.png', 'image/png', strlen( $png ) ),
				attachment( 'attEEEEEEEEEEEEE4', $e . 'e4', 'screenshot-r.png', 'image/png', strlen( $png ) ),
				attachment( 'attEEEEEEEEEEEEE5', $e . 'e5', 'screenshot-s.png', 'image/png', strlen( $png ) ),
			),
		),
	),
);
$GLOBALS['responses'][ $e . 'e1' ]                         = array( 'code' => 302, 'body' => '', 'location' => 'https://dl.airtable.com/invented/e1-moved' );
$GLOBALS['responses']['https://dl.airtable.com/invented/e1-moved'] = array( 'code' => 200, 'body' => $png );
$GLOBALS['responses'][ $e . 'e2' ]                         = array( 'code' => 302, 'body' => '', 'location' => 'https://example.org/elsewhere/e2' );
$GLOBALS['responses']['https://example.org/elsewhere/e2']  = array( 'code' => 200, 'body' => $png );
$GLOBALS['responses'][ $e . 'e3' ]                         = array( 'code' => 301, 'body' => '', 'location' => $e . 'e3-1' );
$GLOBALS['responses'][ $e . 'e3-1' ]                       = array( 'code' => 302, 'body' => '', 'location' => $e . 'e3-2' );
$GLOBALS['responses'][ $e . 'e3-2' ]                       = array( 'code' => 307, 'body' => '', 'location' => $e . 'e3-3' );
$GLOBALS['responses'][ $e . 'e3-3' ]                       = array( 'code' => 308, 'body' => '', 'location' => $e . 'e3-4' );
$GLOBALS['responses'][ $e . 'e3-4' ]                       = array( 'code' => 200, 'body' => $png );
$GLOBALS['responses'][ $e . 'e4' ]                         = array( 'code' => 302, 'body' => '', 'location' => 'http://v5.airtableusercontent.com/invented/e4' );
$GLOBALS['responses'][ $e . 'e5' ]                         = array( 'code' => 302, 'body' => '', 'location' => $e . 'e5-1' );
$GLOBALS['responses'][ $e . 'e5-1' ]                       = array( 'code' => 303, 'body' => '', 'location' => $e . 'e5-2' );
$GLOBALS['responses'][ $e . 'e5-2' ]                       = array( 'code' => 302, 'body' => '', 'location' => $e . 'e5-3' );
$GLOBALS['responses'][ $e . 'e5-3' ]                       = array( 'code' => 200, 'body' => $png );
$GLOBALS['http']                                           = array();

ck( 'five listed', WPCPM_People_Files::list_page( $redirects ), 5 );
ck( 'two stored, three failed', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 2, 'failed' => 3, 'left' => 0 ) );
ck( 'the requests: a redirect to an allowed host followed, one to another host or to plain http never requested, three followed at most', array_column( $GLOBALS['http'], 1 ), array( $e . 'e1', 'https://dl.airtable.com/invented/e1-moved', $e . 'e2', $e . 'e3', $e . 'e3-1', $e . 'e3-2', $e . 'e3-3', $e . 'e4', $e . 'e5', $e . 'e5-1', $e . 'e5-2', $e . 'e5-3' ) );
ck( 'every request follows no redirect by itself', array_values( array_unique( array_map( static function ( $c ) { return $c[2]['redirection'] ?? 'unset'; }, $GLOBALS['http'] ) ) ), array( 0 ) );
$redirected = WPCPM_People_Files::progress()[ $col_e ];
ck( 'another host and plain http fail as host, a fourth redirect fails as redirects; the others are stored', array( $redirected['stored'], $redirected['failed'] ), array( 2, array( 'attEEEEEEEEEEEEE2' => 'host', 'attEEEEEEEEEEEEE3' => 'redirects', 'attEEEEEEEEEEEEE4' => 'host' ) ) );
ck( 'no temporary file left by a redirect', leftovers(), array() );

echo "\n=== A tall or wide screenshot is kept; a canvas past the limits is refused with why ===\n";

$col_d  = $columns[3];
$shapes = array(
	'attDDDDDDDDDDDDD1' => array( 1440, 6000 ),
	'attDDDDDDDDDDDDD2' => array( 5120, 2880 ),
	'attDDDDDDDDDDDDD3' => array( 9000, 1000 ),
	'attDDDDDDDDDDDDD4' => array( 5000, 5000 ),
);
$cells_d = array();

foreach ( $shapes as $id => $shape ) {
	$bytes                                                    = big_png_bytes( $shape[0], $shape[1] );
	$link                                                     = 'https://v5.airtableusercontent.com/invented/' . strtolower( substr( $id, -1 ) ) . '-shape';
	$GLOBALS['responses'][ $link ]                            = array( 'code' => 200, 'body' => $bytes );
	$cells_d[]                                                = attachment( $id, $link, 'screenshot-' . $shape[0] . 'x' . $shape[1] . '.png', 'image/png', strlen( $bytes ) );
	unset( $bytes );
}

$cells_d[]                                              = attachment( 'attDDDDDDDDDDDDD5', 'https://v5.airtableusercontent.com/invented/d5', 'report-b.pdf', 'application/pdf', strlen( $pdf ) );
$GLOBALS['responses']['https://v5.airtableusercontent.com/invented/d5'] = array( 'code' => 200, 'body' => $pdf );
$GLOBALS['http']                                       = array();

ck( 'five new', WPCPM_People_Files::list_page( array( array( 'id' => 'recDDDDDDDDDDDDD1', 'fields' => array( $col_d => $cells_d ) ) ) ), 5 );
ck( 'three stored, two refused', WPCPM_People_Files::fetch_listed( 0 ), array( 'fetched' => 3, 'failed' => 2, 'left' => 0 ) );
$listed = get_option( 'wpcpm_people_files', array() );
ck( 'a full-page screenshot of 1440 by 6000 is stored', isset( $listed['attDDDDDDDDDDDDD1']['stored']['attachment'] ), true );
ck( 'a 5K capture of 5120 by 2880 is stored', isset( $listed['attDDDDDDDDDDDDD2']['stored']['attachment'] ), true );
ck( '9000 by 1000, a side past 8000, is refused with why', $listed['attDDDDDDDDDDDDD3']['failed'], 'wpcpm_image_dimensions' );
ck( '5000 by 5000, past 16,000,000 pixels, is refused with why', $listed['attDDDDDDDDDDDDD4']['failed'], 'wpcpm_image_pixels' );
ck( 'the class asks the image handler for a side of 8000 and 16,000,000 pixels at most', array( 1 === preg_match( "/'max_side'\s*=>\s*self::MAX_SIDE/", $src ), 1 === preg_match( '/MAX_SIDE\s*=\s*8000\b/', $src ), 1 === preg_match( "/'max_pixels'\s*=>\s*self::MAX_PIXELS/", $src ), 1 === preg_match( '/MAX_PIXELS\s*=\s*16000000\b/', $src ) ), array( true, true, true, true ) );
ck( 'no temporary file left', leftovers(), array() );

echo "\n=== A stale temporary file of the class's own is swept at the start of a fetch ===\n";

$stale = get_temp_dir() . 'wpcpm-people-file-stale';
$fresh = get_temp_dir() . 'wpcpm-people-file-fresh';
$other = get_temp_dir() . 'wpcpm-other-stale';
$moved = wpcpm_test_temp_dir() . 'elsewhere/';
mkdir( $moved, 0700, true );
$away = $moved . 'wpcpm-people-file-away';

foreach ( array( $stale, $fresh, $other, $away ) as $path ) {
	file_put_contents( $path, 'an invented screenshot' );
}

touch( $fresh, time() );
touch( $stale, time() - 2 * 3600 );
touch( $other, time() - 2 * 3600 );
touch( $away, time() - 2 * 3600 );
clearstatcache();

WPCPM_People_Files::fetch_listed( 0 );
clearstatcache();
ck( 'one older than an hour goes', file_exists( $stale ), false );
ck( 'a fresh one stays', file_exists( $fresh ), true );
ck( 'an old file of another prefix stays', file_exists( $other ), true );
ck( 'an old file of the prefix outside the temporary directory stays', file_exists( $away ), true );

$GLOBALS['env'] = 'local';
touch( $fresh, time() - 2 * 3600 );
clearstatcache();
WPCPM_People_Files::fetch_listed( 0 );
clearstatcache();
ck( 'the sweep runs on a copy that never fetches too', file_exists( $fresh ), false );
$GLOBALS['env'] = 'production';

foreach ( array( $other, $away ) as $path ) {
	unlink( $path );
}

rmdir( $moved );

echo "\n=== for_cells() answers the stored entries by column ===\n";

$listed = get_option( 'wpcpm_people_files', array() );
$cells  = array(
	$col_a => array( array( 'id' => 'attAAAAAAAAAAAAA1' ), array( 'id' => 'attBBBBBBBBBBBBB2' ) ),
	$col_b => array( array( 'id' => 'attAAAAAAAAAAAAA2' ) ),
	$col_c => array( array( 'id' => 'attCCCCCCCCCCCCC1' ) ),
	'Free text answer 1' => 'An invented answer.',
);

$GLOBALS['calls'] = array();
$answer           = WPCPM_People_Files::for_cells( $cells );
ck( 'the stored ones by column, the unstored column left out', $answer, array( $col_a => array( $listed['attAAAAAAAAAAAAA1']['stored'], $listed['attBBBBBBBBBBBBB2']['stored'] ), $col_b => array( $listed['attAAAAAAAAAAAAA2']['stored'] ) ) );
ck( 'with no author, no attachment is touched', wpcpm_test_calls( 'wp_update_post' ), 0 );

$owned                                      = (int) $listed['attBBBBBBBBBBBBB2']['stored']['attachment'];
$GLOBALS['posts'][ $owned ]->post_author    = '5';
$answer                                     = WPCPM_People_Files::for_cells( $cells, 7 );
ck( 'with an author above 0: the image no account owns takes that author', get_post( $listed['attAAAAAAAAAAAAA1']['stored']['attachment'] )->post_author, '7' );
ck( 'an image with an author is left alone', get_post( $owned )->post_author, '5' );
ck( 'one write, for the one image, of the author alone', array_column( array_column( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_update_post' === $c[0]; } ), 1 ), 0 ), array( array( 'ID' => (int) $listed['attAAAAAAAAAAAAA1']['stored']['attachment'], 'post_author' => 7 ) ) );
ck( 'the same entries answered', $answer[ $col_a ], array( $listed['attAAAAAAAAAAAAA1']['stored'], $listed['attBBBBBBBBBBBBB2']['stored'] ) );
ck( 'nothing at all for cells with no file column', WPCPM_People_Files::for_cells( array( 'Free text answer 1' => 'x' ), 7 ), array() );

echo "\n=== copy_account_images() answers the account's own and leaves them in place ===\n";

$GLOBALS['posts'][901] = (object) array( 'ID' => 901, 'post_type' => 'attachment', 'post_author' => '7', 'file' => wpcpm_test_temp_dir() . 'uploads/question-one-abc.png' );
$GLOBALS['posts'][902] = (object) array( 'ID' => 902, 'post_type' => 'attachment', 'post_author' => '7', 'file' => wpcpm_test_temp_dir() . 'uploads/question-two-def.png' );
$map                   = array( $col_a => 901, $col_b => '902', $col_c => 0 );
$GLOBALS['umeta'][7][ WPCPM_Student_Report_Form::META_IMAGES ] = $map;
$GLOBALS['calls']      = array();

ck(
	'column => list of one entry each, the empty one left out',
	WPCPM_People_Files::copy_account_images( 7 ),
	array(
		$col_a => array( array( 'airtable' => '', 'attachment' => 901, 'name' => 'question-one-abc.png' ) ),
		$col_b => array( array( 'airtable' => '', 'attachment' => 902, 'name' => 'question-two-def.png' ) ),
	)
);
ck( 'the account\'s map is unchanged after', $GLOBALS['umeta'][7][ WPCPM_Student_Report_Form::META_IMAGES ], $map );
ck( 'no update_user_meta() and no delete_user_meta()', array( wpcpm_test_calls( 'update_user_meta' ), wpcpm_test_calls( 'delete_user_meta' ) ), array( 0, 0 ) );
ck( 'an account with no screenshots answers nothing', WPCPM_People_Files::copy_account_images( 8 ), array() );
ck( 'the class reads the map through the report form\'s own constant', false !== strpos( $src, 'WPCPM_Student_Report_Form::META_IMAGES' ), true );

echo "\n=== images_of() answers one enrollment's screenshots by column ===\n";

$GLOBALS['calls'] = array();
$enr_files        = array(
	$col_a => array(
		array( 'airtable' => 'attAAAAAAAAAAAAA1', 'attachment' => 911, 'name' => 'first.png' ),
		array( 'airtable' => 'attAAAAAAAAAAAAA2', 'attachment' => '912', 'name' => 'second.png' ),
	),
	$col_b => array( array( 'airtable' => 'attBBBBBBBBBBBBB1', 'path' => '2026/12/report.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 10, 'name' => 'report.pdf' ) ),
	$col_c => array(
		array( 'airtable' => '', 'attachment' => 913, 'name' => 'copied.png' ),
		array( 'airtable' => 'attCCCCCCCCCCCCC1', 'path' => '2026/12/later.pdf', 'sha256' => str_repeat( 'b', 64 ), 'size' => 10, 'name' => 'later.pdf' ),
	),
	'Empty column'  => array(),
	'No attachment' => array( array( 'airtable' => '', 'attachment' => 0, 'name' => 'none.png' ), 'not an entry' ),
	'Not a list'    => 'att-text',
);
ck( 'a column with two images answers the last; a stored private file is no image and is left out, alone or after one; an empty column, an attachment of 0 and what is no list answer nothing',
	WPCPM_People_Files::images_of( $enr_files ),
	array( $col_a => 912, $col_c => 913 ) );
ck( 'no files answer nothing', WPCPM_People_Files::images_of( array() ), array() );
$enr_private = array( 'airtable' => '', 'path' => 'screenshots/2026/' . str_repeat( 'd', 32 ) . '.png', 'sha256' => str_repeat( 'c', 64 ), 'size' => 10, 'type' => 'image/png', 'name' => 'shot.png' );
ck( 'a picture in the private store answers its entry, the last of its column whether it follows an attachment or comes before one',
	WPCPM_People_Files::images_of( array( $col_a => array( $enr_files[ $col_a ][0], $enr_private ), $col_b => array( $enr_private, $enr_files[ $col_a ][0] ), $col_c => array( array_merge( $enr_private, array( 'type' => 'application/pdf' ) ) ) ) ),
	array( $col_a => $enr_private, $col_b => 911 ) );
ck( 'it reads what it is handed and writes nothing', array( $GLOBALS['calls'], $enr_files[ $col_a ][1]['attachment'] ), array( array(), '912' ) );

echo "\n=== Nothing leaves the site but the GETs of the listed links ===\n";

ck( 'no email', $GLOBALS['mails'], array() );
ck( 'every request was a GET of a listed link', array_values( array_unique( array_column( $GLOBALS['http'], 0 ) ) ), array( 'wp_safe_remote_get' ) );
ck( 'the class makes no Airtable client, names it only to ask whether the old base is closed, and holds no write call', array( preg_match_all( '/\bWPCPM_Airtable\b(?!::is_closed\(\))/', $src ), 1 === preg_match( '/\b(wp_remote_post|wp_safe_remote_post|wp_remote_request|wp_safe_remote_request|wp_mail)\s*\(/', $src ) ), array( 0, false ) );
ck( 'nothing is deleted while it works: no delete_option() called, no attachment delete; the class deletes an attachment in one place only, the file it has just stored and no longer lists', array( wpcpm_test_calls( 'delete_option' ), wpcpm_test_calls( 'wp_delete_attachment' ), 1 === preg_match( '/\b(wp_delete_post|delete_user_meta|update_user_meta)\s*\(/', $src ), preg_match_all( '/\bwp_delete_attachment\s*\(/', $src ), 1 === preg_match( '/function discard\(.*?wp_delete_attachment\(/s', $src ) ), array( 0, 0, false, 1, true ) );
ck( 'the one delete_option() in the class is of its own option', preg_match_all( '/\bdelete_option\s*\(/', $src ), preg_match_all( '/\bdelete_option\(\s*self::OPT\s*\)/', $src ) );
ck( 'the option is only ever written with autoload off, over the whole run', array( count( $GLOBALS['option_writes'] ) > 5, array_values( array_unique( array_map( static function ( $w ) { return $w[0] . ' ' . $w[1][0] . ' ' . var_export( $w[1][1], true ); }, $GLOBALS['option_writes'] ) ) ) ), array( true, array( 'update_option wpcpm_people_files false' ) ) );
$keys = array_values( array_unique( array_merge( ...array_map( 'array_keys', array_values( get_option( 'wpcpm_people_files' ) ) ) ) ) );
sort( $keys );
ck( 'the option holds only the listed facts, the stored entries, and the hash of a link that failed: at the end every entry is stored or failed, so none holds a link', $keys, array( 'column', 'failed', 'name', 'row', 'size', 'stored', 'tried', 'type' ) );

echo "\n=== delete_all(), for uninstall: the fetched PDFs go, the Media Library stays ===\n";

$listed = get_option( 'wpcpm_people_files', array() );
$paths  = array();
$images = array();

foreach ( $listed as $entry ) {
	if ( isset( $entry['stored']['path'] ) ) {
		$paths[] = $entry['stored']['path'];
	} elseif ( isset( $entry['stored']['attachment'] ) ) {
		$images[] = (int) $entry['stored']['attachment'];
	}
}

ck( 'two stored PDFs and stored images are listed before', array( count( $paths ), count( $images ) > 0 ), array( 2, true ) );

// Two entries this class did not write, whose paths name files of the store that are not students' (a signed
// agreement's, say): one whose stored part has no sha256, one whose airtable is not its own key.
$GLOBALS['private']['2026/agreement-one.pdf'] = 'an invented agreement';
$GLOBALS['private']['2026/agreement-two.pdf'] = 'an invented agreement';
$listed['attEEEEEEEEEEEEE1']                  = array( 'row' => 'recEEEEEEEEEEEEE1', 'column' => $col_a, 'name' => 'x.pdf', 'type' => 'application/pdf', 'size' => 10, 'stored' => array( 'airtable' => 'attEEEEEEEEEEEEE1', 'path' => '2026/agreement-one.pdf', 'size' => 10, 'name' => 'x.pdf' ) );
$listed['attEEEEEEEEEEEEE2']                  = array( 'row' => 'recEEEEEEEEEEEEE1', 'column' => $col_a, 'name' => 'y.pdf', 'type' => 'application/pdf', 'size' => 10, 'stored' => array( 'airtable' => 'attFFFFFFFFFFFFF9', 'path' => '2026/agreement-two.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 10, 'name' => 'y.pdf' ) );
$GLOBALS['options']['wpcpm_people_files']     = $listed;
$GLOBALS['forget_fails']                      = array( $paths[1] );
$GLOBALS['calls']                             = array();

ck( 'delete_all() counts only what forget() really removed', WPCPM_People_Files::delete_all(), 1 );
ck( 'the two PDFs this class stored were passed to the store\'s own forget(), and nothing else', array_column( array_column( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'private_forget' === $c[0]; } ), 1 ), 0 ), $paths );
ck( 'the one forget() removed is gone from the store', isset( $GLOBALS['private'][ $paths[0] ] ), false );
ck( 'an entry with no sha256 and one whose airtable is not its key leave their files alone', array( isset( $GLOBALS['private']['2026/agreement-one.pdf'] ), isset( $GLOBALS['private']['2026/agreement-two.pdf'] ) ), array( true, true ) );
$GLOBALS['forget_fails'] = array();
ck( 'every image attachment still exists, none deleted', array( count( array_filter( $images, static function ( $id ) { return null !== get_post( $id ); } ) ), wpcpm_test_calls( 'wp_delete_attachment' ) ), array( count( $images ), 0 ) );
ck( 'the option is gone', array( array_key_exists( 'wpcpm_people_files', $GLOBALS['options'] ), wpcpm_test_calls( 'delete_option' ) ), array( false, 1 ) );
ck( 'a second delete_all() finds nothing', WPCPM_People_Files::delete_all(), 0 );

$callers = array();
$read    = 0;
$walk    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) );

foreach ( $walk as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	++$read;
	$text = (string) file_get_contents( $file->getPathname() );

	$own = false !== strpos( $text, 'final class WPCPM_People_Files' );

	if ( preg_match( '/WPCPM_People_Files\s*::\s*delete_all\s*\(/', $text ) || ( $own && preg_match( '/(?:self|static)\s*::\s*delete_all\s*\(/', $text ) ) ) {
		$callers[] = substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR ) );
	}
}

ck( 'includes/ was read (more than a hundred files)', $read > 100, true );
ck( 'nothing under includes/ calls delete_all(): it is uninstall.php\'s alone', $callers, array() );

echo "\n=== With the eraser not loaded, nothing is held ===\n";

// The plugin's loader does not always load the eraser: with it absent nothing can have been erased, so the file list
// lists, fetches and stores as it did. The stand-in of the eraser comes after these checks.
$absent_png = 'https://v5.airtableusercontent.com/invented/absent-png';
$GLOBALS['options']       = array();
$GLOBALS['option_writes'] = array();
$GLOBALS['calls']         = array();
$GLOBALS['http']          = array();
$GLOBALS['responses']     = array( $absent_png => array( 'code' => 200, 'body' => $png ) );
$absent_class             = class_exists( 'WPCPM_People_Privacy', false );
$absent_listed            = WPCPM_People_Files::list_page( array( array( 'id' => 'recABSENT00000001', 'fields' => array( $col_a => array( attachment( 'attABSENTABSENT01', $absent_png, 'absent.png', 'image/png', strlen( $png ) ) ) ) ) ) );
$absent_fetched           = WPCPM_People_Files::fetch_listed( 0 );
$absent_entry             = get_option( 'wpcpm_people_files', array() );

ck(
	'with the eraser not loaded the file list is listed, the file fetched and stored, and the option written as before: once to list, once to store, autoload off, no error',
	array( $absent_class, $absent_listed, $absent_fetched, isset( $absent_entry['attABSENTABSENT01']['stored']['attachment'] ), count( option_writes() ), array_values( array_unique( array_map( static function ( $w ) { return var_export( $w[1][1], true ); }, option_writes() ) ) ) ),
	array( false, 1, array( 'fetched' => 1, 'failed' => 0, 'left' => 0 ), true, 2, array( 'false' ) )
);
ck( 'and the class asks the eraser only after it has found the class loaded', 1 === preg_match( '/function held_rows\(.*?class_exists\(\s*\'WPCPM_People_Privacy\'\s*\).*?WPCPM_People_Privacy::erased_rows/s', $src ), true );

// The erasure's class, stood in for the one question the file list asks it: which of these rows an enrollment erased
// whole or marked as being erased holds.
if ( ! class_exists( 'WPCPM_People_Privacy', false ) ) {
	class WPCPM_People_Privacy {
		public static function erased_rows( array $rows ) {
			$GLOBALS['erased_asks'][] = $rows;

			return array_values( array_intersect( $rows, $GLOBALS['erased_rows'] ) );
		}

		public static function erasing( $post_id = 0 ) {
			return false;
		}
	}
}

echo "\n=== The file list has one writer, under its own lock, on a list read afresh ===\n";

/** The file list, its calls and every stand-in's record, as a new request finds them. */
function files_world( array $list = array() ) {
	$GLOBALS['options']       = array();
	$GLOBALS['calls']         = array();
	$GLOBALS['http']          = array();
	$GLOBALS['responses']     = array();
	$GLOBALS['private']       = array();
	$GLOBALS['posts']         = array();
	$GLOBALS['option_writes'] = array();
	$GLOBALS['erased_rows']   = array();
	$GLOBALS['erased_asks']   = array();
	$GLOBALS['lock_busy']     = array();
	$GLOBALS['lock_events']   = array();
	$GLOBALS['on_take']       = null;
	$GLOBALS['on_request']    = null;
	$GLOBALS['env']           = 'production';
	WPCPM_Lock::$held         = array();

	if ( array() !== $list ) {
		$GLOBALS['options']['wpcpm_people_files'] = $list;
	}
}

/** The list as the option holds it. */
function files_list() {
	return isset( $GLOBALS['options']['wpcpm_people_files'] ) ? $GLOBALS['options']['wpcpm_people_files'] : array();
}

/** A listed entry that waits for a fetch. */
function files_entry( $row, $link, $column = null ) {
	global $col_a;

	return array(
		'row'    => $row,
		'column' => null === $column ? $col_a : $column,
		'link'   => $link,
		'name'   => 'listed.png',
		'type'   => 'image/png',
		'size'   => 100,
	);
}

/** A page of one record's attachments, by ID => link. */
function files_page( $row, array $links, $column = null ) {
	global $col_a;

	$cells = array();

	foreach ( $links as $id => $link ) {
		$cells[] = attachment( $id, $link, 'listed.png', 'image/png', 100 );
	}

	return array( array( 'id' => $row, 'fields' => array( ( null === $column ? $col_a : $column ) => $cells ) ) );
}

/** The seconds a call takes, and what it answered. */
function files_timed( callable $call ) {
	$start  = microtime( true );
	$answer = $call();

	return array( $answer, microtime( true ) - $start );
}

/** The lock's events as names only: 'take' or 'release', and whether it was had; its lease moved on is not among them. */
function files_events() {
	return array_map(
		static function ( $e ) {
			return $e[0] . ( $e[2] ? '' : ' refused' );
		},
		array_values(
			array_filter(
				$GLOBALS['lock_events'],
				static function ( $e ) {
					return WPCPM_People_Files::LOCK === $e[1] && 'extend' !== $e[0];
				}
			)
		)
	);
}

/** The lock's lease moved on, in order: whether the row still held this request's token each time. */
function files_extends() {
	return array_values(
		array_map(
			static function ( $e ) {
				return $e[2];
			},
			array_filter(
				$GLOBALS['lock_events'],
				static function ( $e ) {
					return WPCPM_People_Files::LOCK === $e[1] && 'extend' === $e[0];
				}
			)
		)
	);
}

$busy_wait_ok = static function ( $seconds ) {
	return $seconds >= 1.5 && $seconds < 4.0;
};

// Pinned by the class file: one writer of the option, one lock call, no lock but this one, and no write from a copy.
ck(
	'the option is written in one place, inside modify(), and the class takes no lock but its own, once, in take(), moves its lease on in renew() and lets it go by the token it holds',
	array(
		preg_match_all( '/\bupdate_option\s*\(/', $src ),
		1 === preg_match( '/function modify\(.*?update_option\(\s*self::OPT,\s*\$all,\s*false\s*\)/s', $src ),
		preg_match_all( '/\bWPCPM_Lock::\w+\s*\(/', $src ),
		1 === preg_match( '/function take\(.*?WPCPM_Lock::take\(\s*self::LOCK,\s*self::LOCK_TTL\s*\)/s', $src ),
		1 === preg_match( '/WPCPM_Lock::release\(\s*self::LOCK,\s*self::\$token\s*\)/', $src ),
		1 === preg_match( '/\bfinally\s*\{[^}]*WPCPM_Lock::release/s', $src ),
		preg_match_all( '/\badd_option\s*\(/', $src ),
		false !== strpos( $src, 'function save(' ),
	),
	array( 1, true, 3, true, true, true, 0, false )
);

// A writer applies its change to the list as the table holds it once the lock is its own: another request's write
// made while it waited is in what it writes.
files_world( array( 'attOLDOLDOLDOLD01' => files_entry( 'recOLD000000000A', 'https://v5.airtableusercontent.com/invented/old' ) ) );
$GLOBALS['on_take'] = static function () {
	$GLOBALS['options']['wpcpm_people_files']['attOTHEROTHEROT01'] = files_entry( 'recOTHER0000000A', 'https://v5.airtableusercontent.com/invented/other' );
};
$new_after_wait = WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) );
ck(
	'list_page() adds to the list as another request left it while it waited for the lock: the older entry, the other request\'s and the new one are all there, written once, the lock let go',
	array( $new_after_wait, array_keys( files_list() ), count( option_writes() ), files_events(), WPCPM_Lock::$held ),
	array( 1, array( 'attOLDOLDOLDOLD01', 'attOTHEROTHEROT01', 'attNEWNEWNEWNEW01' ), 1, array( 'take', 'release' ), array() )
);

files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ), 'attGOGOGOGOGOGO01' => files_entry( 'recGO0000000000A', 'https://v5.airtableusercontent.com/invented/go' ) ) );
$GLOBALS['on_take'] = static function () {
	$GLOBALS['options']['wpcpm_people_files']['attLATELATELATE01'] = files_entry( 'recLATE00000000A', 'https://v5.airtableusercontent.com/invented/late' );
};
$forgot = WPCPM_People_Files::forget_entries( array( 'attGOGOGOGOGOGO01' ) );
ck(
	'forget_entries() forgets only the entries named, from the list as it stands under the lock: another request\'s late entry stays, and it answers true, the lock let go',
	array( $forgot, array_keys( files_list() ), files_events(), WPCPM_Lock::$held ),
	array( true, array( 'attKEEPKEEPKEEP01', 'attLATELATELATE01' ), array( 'take', 'release' ), array() )
);

files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ) ) );
ck(
	'forget_entries() of nothing, or of entries not listed, takes the lock for nothing and writes nothing; an empty list of IDs does not even take it',
	array( WPCPM_People_Files::forget_entries( array() ), files_events(), WPCPM_People_Files::forget_entries( array( 'attNOTLISTED00001' ) ), files_events(), $GLOBALS['option_writes'] ),
	array( true, array(), true, array( 'take', 'release' ), array() )
);

// The erasure's mark: a row held by an enrollment erased whole or marked is neither added nor refreshed, one ask a page.
files_world( array( 'attHELDHELDHELD01' => files_entry( 'recHELD00000000A', 'https://v5.airtableusercontent.com/invented/held-old' ) ) );
$GLOBALS['erased_rows'] = array( 'recHELD00000000A' );
$page                   = array_merge(
	files_page( 'recHELD00000000A', array( 'attHELDHELDHELD01' => 'https://v5.airtableusercontent.com/invented/held-new', 'attHELDNEWHELD001' => 'https://v5.airtableusercontent.com/invented/held-added' ) ),
	files_page( 'recLIVE00000000A', array( 'attLIVELIVELIVE01' => 'https://v5.airtableusercontent.com/invented/live' ) ),
	files_page( 'recLIVE00000000B', array( 'attLIVELIVELIVE02' => 'https://v5.airtableusercontent.com/invented/live-two' ) )
);
$held_new = WPCPM_People_Files::list_page( $page );
ck(
	'list_page() adds and refreshes nothing for a row an erased or marked enrollment holds, lists the others, and asks the erasure once for the page, with each row once',
	array( $held_new, array_keys( files_list() ), files_list()['attHELDHELDHELD01']['link'], $GLOBALS['erased_asks'] ),
	array( 2, array( 'attHELDHELDHELD01', 'attLIVELIVELIVE01', 'attLIVELIVELIVE02' ), 'https://v5.airtableusercontent.com/invented/held-old', array( array( 'recHELD00000000A', 'recLIVE00000000A', 'recLIVE00000000B' ) ) )
);

files_world();
$GLOBALS['erased_rows'] = array( 'recHELD00000000A' );
$all_held               = WPCPM_People_Files::list_page( files_page( 'recHELD00000000A', array( 'attHELDNEWHELD001' => 'https://v5.airtableusercontent.com/invented/held-added' ) ) );
ck(
	'a page whose every row is held writes nothing and answers 0',
	array( $all_held, $GLOBALS['option_writes'], array_key_exists( 'wpcpm_people_files', $GLOBALS['options'] ) ),
	array( 0, array(), false )
);

files_world();
ck(
	'a page with no file of its own asks nobody and takes no lock',
	array( WPCPM_People_Files::list_page( array( array( 'id' => 'recNOFILES000000A', 'fields' => array( 'Free text answer 1' => 'x' ) ) ) ), $GLOBALS['erased_asks'], $GLOBALS['lock_events'] ),
	array( 0, array(), array() )
);

// A lock another request keeps: each writer waits a bounded time, writes nothing and says so.
files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ) ) );
$GLOBALS['lock_busy'][ WPCPM_People_Files::LOCK ] = -1;
list( $busy_listed, $busy_listed_secs ) = files_timed(
	static function () {
		return WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) );
	}
);
ck(
	'list_page() meeting a busy lock waits a bounded time, writes nothing, asks the erasure nothing and lists nothing; the next run lists the page',
	array( $busy_listed, $busy_wait_ok( $busy_listed_secs ), $GLOBALS['option_writes'], array_keys( files_list() ), $GLOBALS['erased_asks'], count( array_filter( files_events(), static function ( $e ) { return 'take refused' !== $e; } ) ) ),
	array( false, true, array(), array( 'attKEEPKEEPKEEP01' ), array(), 0 )
);
$GLOBALS['lock_busy'] = array();
ck(
	'and the same page is listed once the lock is free',
	array( WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) ), array_keys( files_list() ) ),
	array( 1, array( 'attKEEPKEEPKEEP01', 'attNEWNEWNEWNEW01' ) )
);

files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ) ) );
$GLOBALS['lock_busy'][ WPCPM_People_Files::LOCK ] = -1;
list( $busy_forgot, $busy_forgot_secs ) = files_timed(
	static function () {
		return WPCPM_People_Files::forget_entries( array( 'attKEEPKEEPKEEP01' ) );
	}
);
ck(
	'forget_entries() meeting a busy lock waits a bounded time, answers false and writes nothing: the entry stays listed',
	array( $busy_forgot, $busy_wait_ok( $busy_forgot_secs ), $GLOBALS['option_writes'], array_keys( files_list() ) ),
	array( false, true, array(), array( 'attKEEPKEEPKEEP01' ) )
);

files_world();
$ran = 0;
list( $busy_work, $busy_work_secs ) = (function () use ( &$ran ) {
	$GLOBALS['lock_busy'][ WPCPM_People_Files::LOCK ] = -1;

	return files_timed(
		static function () use ( &$ran ) {
			return WPCPM_People_Files::with_lock(
				static function () use ( &$ran ) {
					++$ran;

					return 'ran';
				}
			);
		}
	);
})();
ck(
	'with_lock() meeting a busy lock waits a bounded time, runs nothing and answers held false',
	array( $busy_work, $busy_wait_ok( $busy_work_secs ), $ran ),
	array( array( 'held' => false, 'value' => null ), true, 0 )
);

// A lock another request lets go within the wait is taken then.
files_world();
$GLOBALS['lock_busy'][ WPCPM_People_Files::LOCK ] = 3;
$late = WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) );
ck(
	'a lock another request lets go within the wait is taken after it: the page is listed, the lock let go',
	array( $late, array_keys( files_list() ), files_events(), WPCPM_Lock::$held ),
	array( 1, array( 'attNEWNEWNEWNEW01' ), array( 'take refused', 'take refused', 'take refused', 'take', 'release' ), array() )
);

// with_lock() itself: the lock held while the work runs, taken once for work inside work, let go on a throw.
files_world();
$inside = array();
$answer = WPCPM_People_Files::with_lock(
	static function () use ( &$inside ) {
		$inside['held']  = isset( WPCPM_Lock::$held[ WPCPM_People_Files::LOCK ] );
		$inside['inner'] = WPCPM_People_Files::with_lock(
			static function () {
				return 'inner';
			}
		);

		return 'outer';
	}
);
ck(
	'with_lock() holds the lock while the work runs, takes it once for work inside work, and lets it go after',
	array( $answer, $inside, files_events(), WPCPM_Lock::$held ),
	array( array( 'held' => true, 'value' => 'outer' ), array( 'held' => true, 'inner' => array( 'held' => true, 'value' => 'inner' ) ), array( 'take', 'release' ), array() )
);

files_world();
$thrown = '';

try {
	WPCPM_People_Files::with_lock(
		static function () {
			throw new RuntimeException( 'The work died.' );
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}

ck(
	'a throw inside the work lets the lock go, and the throw goes on; the next writer takes the lock',
	array( $thrown, files_events(), WPCPM_Lock::$held, WPCPM_People_Files::forget_entries( array( 'attNOTLISTED00001' ) ) ),
	array( 'The work died.', array( 'take', 'release' ), array(), true )
);

// The lease: kept while the work runs, and a write is made only while the row still holds this request's token.
files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ) ) );
$GLOBALS['lock_taken_over'] = array();
$renewed = array( WPCPM_People_Files::renew(), WPCPM_People_Files::holding() );
$inside_lease = WPCPM_People_Files::with_lock(
	static function () {
		return array( WPCPM_People_Files::holding(), WPCPM_People_Files::renew(), WPCPM_People_Files::renew() );
	}
);
ck(
	'renew() is false outside with_lock(); inside it the lease is moved on each time it is asked, and the lock is let go after',
	array( $renewed, $inside_lease, files_extends(), WPCPM_People_Files::holding(), WPCPM_Lock::$held ),
	array( array( false, false ), array( 'held' => true, 'value' => array( true, true, true ) ), array( true, true ), false, array() )
);

files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ) ) );
$GLOBALS['lock_taken_over'] = array( WPCPM_People_Files::LOCK => 1900999999 );
$lost_listed = WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) );
ck(
	'a list_page() whose lock was taken over before its write writes nothing and answers false, as for a lock held by another; the other request\'s lock is not let go',
	array( $lost_listed, array_keys( files_list() ), $GLOBALS['option_writes'], files_extends(), isset( WPCPM_Lock::$held[ WPCPM_People_Files::LOCK ] ) ),
	array( false, array( 'attKEEPKEEPKEEP01' ), array(), array( false ), true )
);

files_world( array( 'attKEEPKEEPKEEP01' => files_entry( 'recKEEP00000000A', 'https://v5.airtableusercontent.com/invented/keep' ), 'attDROPDROPDROP01' => files_entry( 'recDROP00000000A', 'https://v5.airtableusercontent.com/invented/drop' ) ) );
$GLOBALS['lock_taken_over'] = array();
$nested_lost = array();
$outer_lost  = WPCPM_People_Files::with_lock(
	static function () use ( &$nested_lost ) {
		// Another request takes the lock over while this one works; the depth of calls inside is not the lock.
		$GLOBALS['lock_taken_over'][ WPCPM_People_Files::LOCK ] = 1900999999;
		$nested_lost['forget'] = WPCPM_People_Files::forget_entries( array( 'attDROPDROPDROP01' ) );
		$nested_lost['list']   = WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) );
		$nested_lost['work']   = WPCPM_People_Files::with_lock(
			static function () {
				return 'ran';
			}
		);

		return 'outer done';
	}
);
ck(
	'inside with_lock(), once the lock was taken over, a forget, a listing and further work are refused as for a lock held by another and write nothing: the entries are as they were',
	array( $outer_lost, $nested_lost, array_keys( files_list() ), $GLOBALS['option_writes'], isset( WPCPM_Lock::$held[ WPCPM_People_Files::LOCK ] ) ),
	array( array( 'held' => true, 'value' => 'outer done' ), array( 'forget' => false, 'list' => false, 'work' => array( 'held' => false, 'value' => null ) ), array( 'attKEEPKEEPKEEP01', 'attDROPDROPDROP01' ), array(), true )
);
$GLOBALS['lock_taken_over'] = array();
WPCPM_Lock::$held           = array();

files_world();
$thrown = '';

try {
	WPCPM_People_Files::with_lock(
		static function () {
			WPCPM_People_Files::with_lock(
				static function () {
					throw new RuntimeException( 'The inner work died.' );
				}
			);
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}

ck(
	'a throw inside work inside work still lets the one lock go, once, and a later writer is not shut out by a depth left behind',
	array( $thrown, files_events(), WPCPM_Lock::$held, WPCPM_People_Files::list_page( files_page( 'recNEW0000000000A', array( 'attNEWNEWNEWNEW01' => 'https://v5.airtableusercontent.com/invented/new' ) ) ), array_slice( files_events(), 2 ) ),
	array( 'The inner work died.', array( 'take', 'release' ), array(), 1, array( 'take', 'release' ) )
);

echo "\n=== A fetch is applied to the list read afresh, and a file it should not have stored is deleted ===\n";

$png_link = 'https://v5.airtableusercontent.com/invented/fetch-png';
$pdf_link = 'https://v5.airtableusercontent.com/invented/fetch-pdf';

/** A list of one waiting image and one waiting PDF, both of one row, and the replies that serve them. */
function fetch_world( $row = 'recFETCH0000000A' ) {
	global $png, $pdf, $col_a, $col_b, $png_link, $pdf_link;

	files_world(
		array(
			'attFETCHPNG00001' => files_entry( $row, $png_link, $col_a ),
			'attFETCHPDF00001' => array_merge( files_entry( $row, $pdf_link, $col_b ), array( 'type' => 'application/pdf', 'name' => 'listed.pdf' ) ),
		)
	);
	$GLOBALS['responses'] = array(
		$png_link => array( 'code' => 200, 'body' => $png ),
		$pdf_link => array( 'code' => 200, 'body' => $pdf ),
	);
}

fetch_world();
$plain = WPCPM_People_Files::fetch_listed( 0 );
ck(
	'with nothing held, both files are fetched and stored, each written once, the lock taken and let go for each',
	array( $plain, count( option_writes() ), files_events(), isset( files_list()['attFETCHPNG00001']['stored']['attachment'] ), isset( files_list()['attFETCHPDF00001']['stored']['path'] ), wpcpm_test_calls( 'wp_delete_attachment' ), wpcpm_test_calls( 'private_forget' ) ),
	array( array( 'fetched' => 2, 'failed' => 0, 'left' => 0 ), 2, array( 'take', 'release', 'take', 'release' ), true, true, 0, 0 )
);

// A fetch in flight across a whole erasure: the row is marked while the first file is on its way.
fetch_world();
$GLOBALS['on_request'] = static function () {
	$GLOBALS['erased_rows'] = array( 'recFETCH0000000A' );
};
$across = WPCPM_People_Files::fetch_listed( 0 );
ck(
	'a row marked while its file is on the way: the file stored is deleted, the entry takes nothing and stays as listed, and no write is made',
	array( $across, $GLOBALS['option_writes'], isset( files_list()['attFETCHPNG00001']['stored'] ), isset( files_list()['attFETCHPDF00001']['stored'] ), array_filter( $GLOBALS['posts'], static function ( $p ) { return 'attachment' === $p->post_type; } ), $GLOBALS['private'], wpcpm_test_calls( 'wp_delete_attachment' ) ),
	array( array( 'fetched' => 0, 'failed' => 0, 'left' => 2 ), array(), false, false, array(), array(), 1 )
);
$delete_args = array_values( array_filter( $GLOBALS['calls'], static function ( $c ) { return 'wp_delete_attachment' === $c[0]; } ) );
ck( 'the image was deleted for good (the second argument true), and the PDF, its turn after, was stored and forgotten through the store\'s own forget() too', array( $delete_args[0][1][1], wpcpm_test_calls( 'private_forget' ) ), array( true, 1 ) );

// The same with the row held already before the fetch began: every waiting file of it is fetched and dropped, none kept.
fetch_world();
$GLOBALS['erased_rows'] = array( 'recFETCH0000000A' );
$before_held = WPCPM_People_Files::fetch_listed( 0 );
ck(
	'a row held before the fetch began: nothing is kept for it, no file is left behind, nothing is written',
	array( $before_held, $GLOBALS['option_writes'], array_filter( $GLOBALS['posts'], static function ( $p ) { return 'attachment' === $p->post_type; } ), $GLOBALS['private'] ),
	array( array( 'fetched' => 0, 'failed' => 0, 'left' => 2 ), array(), array(), array() )
);

// The entry forgotten while its file was on the way (the erasure ended and forgot it).
fetch_world();
$GLOBALS['on_request'] = static function () {
	unset( $GLOBALS['options']['wpcpm_people_files']['attFETCHPNG00001'] );
};
$gone = WPCPM_People_Files::fetch_listed( 0 );
ck(
	'an entry forgotten while its file was on the way: the file stored is deleted and the entry is not brought back; the other file is stored',
	array( $gone, array_keys( files_list() ), isset( files_list()['attFETCHPDF00001']['stored'] ), array_filter( $GLOBALS['posts'], static function ( $p ) { return 'attachment' === $p->post_type; } ), wpcpm_test_calls( 'wp_delete_attachment' ) ),
	array( array( 'fetched' => 1, 'failed' => 0, 'left' => 0 ), array( 'attFETCHPDF00001' ), true, array(), 1 )
);

// The entry stored by another run meanwhile keeps the file that run stored.
fetch_world();
$GLOBALS['on_request'] = static function () {
	$GLOBALS['options']['wpcpm_people_files']['attFETCHPNG00001'] = array(
		'row'    => 'recFETCH0000000A',
		'column' => 'x',
		'name'   => 'other.png',
		'type'   => 'image/png',
		'size'   => 1,
		'stored' => array( 'airtable' => 'attFETCHPNG00001', 'attachment' => 9999, 'name' => 'other.png' ),
	);
};
$GLOBALS['posts'][9999] = (object) array( 'ID' => 9999, 'post_type' => 'attachment', 'post_status' => 'private', 'post_author' => '0', 'post_title' => 'other' );
WPCPM_People_Files::fetch_listed( 0 );
ck(
	'an entry another run stored while this fetch was on the way keeps that run\'s file; the file this fetch stored is the one deleted',
	array( files_list()['attFETCHPNG00001']['stored']['attachment'], null !== get_post( 9999 ), wpcpm_test_calls( 'wp_delete_attachment' ) ),
	array( 9999, true, 1 )
);

// The lock another request keeps once the fetch is done: the file stored is deleted and the call stops.
fetch_world();
$GLOBALS['on_request'] = static function () {
	$GLOBALS['lock_busy'][ WPCPM_People_Files::LOCK ] = -1;
};
list( $busy_fetch, $busy_fetch_secs ) = files_timed(
	static function () {
		return WPCPM_People_Files::fetch_listed( 0 );
	}
);
ck(
	'fetch_listed() meeting a busy lock after a fetch: the file stored is deleted, nothing is written, the call stops at that file (one request made) and both files stay waiting',
	array( $busy_fetch, $busy_wait_ok( $busy_fetch_secs ), $GLOBALS['option_writes'], count( $GLOBALS['http'] ), array_filter( $GLOBALS['posts'], static function ( $p ) { return 'attachment' === $p->post_type; } ), $GLOBALS['private'] ),
	array( array( 'fetched' => 0, 'failed' => 0, 'left' => 2 ), true, array(), 1, array(), array() )
);

// A refusal is applied to the entry that still holds the link it was refused at, as before, now under the lock.
fetch_world();
$GLOBALS['responses'][ $png_link ] = array( 'code' => 403, 'body' => 'Forbidden' );
$refused = WPCPM_People_Files::fetch_listed( 0 );
ck(
	'a refusal is kept on the entry, under the lock, with the link dropped; the other file is stored',
	array( $refused, files_list()['attFETCHPNG00001']['failed'], isset( files_list()['attFETCHPNG00001']['link'] ), WPCPM_Lock::$held ),
	array( array( 'fetched' => 1, 'failed' => 1, 'left' => 0 ), 'http_403', false, array() )
);

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
