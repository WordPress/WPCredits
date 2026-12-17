<?php
/**
 * WPCPM_Image_Upload: each rule refuses on its own, and the bytes stored are the editor's.
 *
 * Run: php bin/test-image-upload.php   (needs the GD extension, which the CLI here has)
 *
 * @package WPCreditsProgramManager
 */

define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
	public $code; public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $t ) { return $t; }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#i', (string) $url ) ? $url : ''; }
function wp_http_validate_url( $url ) { return preg_match( '#^https?://[a-z0-9.-]+/#i', (string) $url ) ? $url : false; }
function sanitize_file_name( $n ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $n ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }

require_once __DIR__ . '/stubs/temp-dir.php';

/**
 * This run's own temporary directory, removed with what it holds when the run ends
 * (bin/stubs/temp-dir.php). The handler reserves its copies' names here, and the orphan scan
 * below reads it: in the system temp directory, which every suite running at the same time
 * shares, another run's name reserved a moment ago read as an orphan, and the sponsor suite's
 * sweep deleted this run's copies (the final fix wave, item 1). The fixtures and the uploads
 * folder live in it too, so nothing this suite writes outlives it.
 *
 * @return string With a trailing slash, as core's.
 */
function get_temp_dir() {
	return wpcpm_test_temp_dir();
}
function wp_unique_filename( $dir, $name ) { $i = 0; $try = $name; while ( file_exists( $dir . '/' . $try ) ) { $try = preg_replace( '/(\.[a-z]+)$/', '-' . ( ++$i ) . '$1', $name ); } return $try; }
// Alphanumeric and of the asked-for length, which is all `store()`'s generated name needs; a
// counter rather than randomness so two calls differ and the file names stay readable in a run.
function wp_generate_password( $length = 12, $special = true, $extra = false ) { return substr( str_repeat( 'AbCdEf0123456789', 4 ), 0, (int) $length - 4 ) . sprintf( '%04d', ++$GLOBALS['password'] ); }
function wp_upload_dir() {
	if ( ! empty( $GLOBALS['upload_dir_override'] ) ) {
		return array( 'path' => $GLOBALS['upload_dir_override'], 'url' => 'https://example.test/uploads', 'error' => false );
	}
	$dir = wpcpm_test_temp_dir() . 'uploads';
	if ( ! is_dir( $dir ) ) { mkdir( $dir ); }
	return array( 'path' => $dir, 'url' => 'https://example.test/uploads', 'error' => false );
}
// As core's: the arguments go to `wp_insert_post()`, which unslashes them, so words reach it as a
// slashed copy; the file is kept as it is handed over, the way core's own callers pass it.
function wp_insert_attachment( array $a, $file, $parent = 0, $wp_error = false ) { $GLOBALS['insert_attachment_calls'][] = $file; if ( ! empty( $GLOBALS['insert_fails'] ) ) { return new WP_Error( 'attachment_insert_failed', 'The row could not be written.' ); } $GLOBALS['attachments'][] = array_merge( stripslashes_deep( $a ), array( 'file' => $file ) ); return count( $GLOBALS['attachments'] ) + 100; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_generate_attachment_metadata( $id, $file ) { return array( 'file' => basename( $file ) ); }
function wp_update_attachment_metadata( $id, $data ) { $GLOBALS['meta'][ $id ] = $data; return true; }
function wp_delete_file( $p ) { $GLOBALS['deleted_files'][] = $p; if ( file_exists( $p ) ) { unlink( $p ); } }
class WPCPM_Settings { public static function get_value( $k, $d = null ) { return isset( $GLOBALS['settings'][ $k ] ) ? $GLOBALS['settings'][ $k ] : $d; } }
// The editor: what WordPress does with a real image, in miniature. `save()` writes a copy and
// says so, which is what "the bytes served are bytes WordPress wrote" means here.
class WPCPM_Test_Editor {
	private $path;
	public function __construct( $path ) { $this->path = $path; }
	public function save( $dest, $mime = null ) { copy( $this->path, $dest ); $GLOBALS['editor_calls'][] = array( $this->path, $dest, $mime ); $size = getimagesize( $dest ); return array( 'path' => $dest, 'file' => basename( $dest ), 'width' => $size[0], 'height' => $size[1], 'mime-type' => $size['mime'] ); }
}
function wp_get_image_editor( $path ) { return $GLOBALS['no_editor'] ? new WP_Error( 'image_no_editor', 'No editor' ) : new WPCPM_Test_Editor( $path ); }

require_once __DIR__ . '/../includes/class-wpcpm-image-upload.php';

$fail   = 0;
$checks = 0;
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}
function code( $r ) { return is_wp_error( $r ) ? $r->get_error_code() : 'accepted'; }
function png( $w, $h ) { $p = wpcpm_test_tempnam( 'img', 'png' ); $im = imagecreatetruecolor( $w, $h ); imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 30, 30 ) ); imagepng( $im, $p ); return $p; }
function jpg( $w, $h ) { $p = wpcpm_test_tempnam( 'img', 'jpg' ); $im = imagecreatetruecolor( $w, $h ); imagejpeg( $im, $p, 80 ); return $p; }

$GLOBALS['attachments'] = array();
$GLOBALS['password'] = 0;
$GLOBALS['editor_calls'] = array();
$GLOBALS['no_editor'] = false;
$GLOBALS['settings'] = array();
$GLOBALS['insert_fails'] = false;
$GLOBALS['insert_attachment_calls'] = array();
$GLOBALS['deleted_files'] = array();

echo "=== Each rule refuses on its own ===\n";
ck( 'a missing file', code( WPCPM_Image_Upload::accept( '/nowhere/logo.png' ) ), 'wpcpm_image_missing' );
$svg = wpcpm_test_tempnam( 'img', 'png' );
file_put_contents( $svg, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="300" height="100"><script>alert(1)</script></svg>' );
ck( 'SVG is refused by its content, whatever the name says', code( WPCPM_Image_Upload::accept( $svg ) ), 'wpcpm_image_type' );
$txt = wpcpm_test_tempnam( 'img', 'png' );
file_put_contents( $txt, 'not an image at all' );
ck( 'and so is text', code( WPCPM_Image_Upload::accept( $txt ) ), 'wpcpm_image_type' );
// FSUIT-8: the second reader of the bytes had nothing pinning it, and the whole battery stayed
// green with it deleted. The two fixtures above are refused by the allowlist before it, and
// every accepted fixture is a real image, so neither reader could be told from the other. This
// one can only be refused by the pair disagreeing: `finfo` reads the header and answers PNG,
// and getimagesize() cannot find an image in what follows.
$stump = wpcpm_test_tempnam( 'img', 'png' );
file_put_contents( $stump, substr( (string) file_get_contents( png( 300, 100 ) ), 0, 24 ) );
$reader = new finfo( FILEINFO_MIME_TYPE );
ck( 'the fixture is one the two readers of the bytes disagree about', array( $reader->file( $stump ), @getimagesize( $stump ) ), array( 'image/png', false ) );
ck( 'a header that says PNG over bytes that are not an image is refused', code( WPCPM_Image_Upload::accept( $stump, array( 'name' => 'logo.png' ) ) ), 'wpcpm_image_type' );
ck( 'a PNG under a .jpg name is refused: the name and the bytes disagree', code( WPCPM_Image_Upload::accept( png( 300, 100 ), array( 'name' => 'logo.jpg' ) ) ), 'wpcpm_image_name' );
ck( 'narrower than 200px', code( WPCPM_Image_Upload::accept( png( 199, 100 ) ) ), 'wpcpm_image_dimensions' );
// A logo is held to a wider floor than any other image, and only when the caller says it is
// one: the sponsor logo upload and the public sponsor application ask for it, while the
// screenshots a student attaches and the logos the sponsors sync copies in keep the base floor.
ck( 'a logo floor of 300 is a constant the callers can name', defined( 'WPCPM_Image_Upload::LOGO_MIN_WIDTH' ) ? WPCPM_Image_Upload::LOGO_MIN_WIDTH : 'undefined', 300 );
ck( 'asked for 300, a 299px image is refused', code( WPCPM_Image_Upload::accept( png( 299, 100 ), array( 'min_width' => 300 ) ) ), 'wpcpm_image_dimensions' );
$narrow = WPCPM_Image_Upload::accept( png( 250, 100 ), array( 'min_width' => 300 ) );
ck( 'the refusal names the width the caller asked for, not the base floor', is_wp_error( $narrow ) ? array( false !== strpos( $narrow->get_error_message(), '300 pixels' ), false !== strpos( $narrow->get_error_message(), '200 pixels' ) ) : $narrow, array( true, false ) );
ck( 'a floor below the base one cannot widen what is accepted', code( WPCPM_Image_Upload::accept( png( 150, 100 ), array( 'min_width' => 100 ) ) ), 'wpcpm_image_dimensions' );
ck( 'a side past 4000px', code( WPCPM_Image_Upload::accept( png( 4001, 100 ) ) ), 'wpcpm_image_dimensions' );
// Two optional rules for an archive copy (Students and mentors off Airtable, A18's follow-up): a longer side
// (`max_side`) and a ceiling on the pixels in all (`max_pixels`). Neither is asked for by any live upload, so
// each caller before them keeps MAX_SIDE and no pixel ceiling.
ck( 'a student\'s live upload of 4001px, with the report form\'s own rules, is still refused', code( WPCPM_Image_Upload::accept( png( 4001, 300 ), array( 'name' => 'shot.png', 'max_kb' => 4096 ) ) ), 'wpcpm_image_dimensions' );
ck( 'a tall side of 4001px is refused too, by default', code( WPCPM_Image_Upload::accept( png( 300, 4001 ) ) ), 'wpcpm_image_dimensions' );
ck( 'asked for a longer side of 8000, a 1440 by 6000 page is accepted', code( WPCPM_Image_Upload::accept( png( 1440, 6000 ), array( 'max_side' => 8000, 'max_kb' => 10240 ) ) ), 'accepted' );
ck( 'and a side past it is refused as before', code( WPCPM_Image_Upload::accept( png( 8001, 300 ), array( 'max_side' => 8000, 'max_kb' => 10240 ) ) ), 'wpcpm_image_dimensions' );
$long = WPCPM_Image_Upload::accept( png( 8001, 300 ), array( 'max_side' => 8000, 'max_kb' => 10240 ) );
ck( 'the refusal names the longest side the caller asked for', is_wp_error( $long ) && false !== strpos( $long->get_error_message(), '8000 pixels' ), true );
$wpcpm_saves = count( $GLOBALS['editor_calls'] );
ck( 'a ceiling on the pixels refuses a picture past it, before any re-save', array( code( WPCPM_Image_Upload::accept( png( 2000, 2000 ), array( 'max_pixels' => 3999999, 'max_kb' => 10240 ) ) ), count( $GLOBALS['editor_calls'] ) - $wpcpm_saves ), array( 'wpcpm_image_pixels', 0 ) );
ck( 'one at the ceiling is accepted', code( WPCPM_Image_Upload::accept( png( 2000, 2000 ), array( 'max_pixels' => 4000000, 'max_kb' => 10240 ) ) ), 'accepted' );
ck( 'with no ceiling asked for, none applies', code( WPCPM_Image_Upload::accept( png( 3000, 3000 ), array( 'max_kb' => 10240 ) ) ), 'accepted' );
// The copies the accepted ones left are this block's to remove, and the editor's log starts again for the checks below.
foreach ( (array) glob( get_temp_dir() . 'wpcpm-image-*' ) as $wpcpm_copy ) {
	if ( is_file( $wpcpm_copy ) ) {
		unlink( $wpcpm_copy );
	}
}
$GLOBALS['editor_calls'] = array();
ck( 'over the size ceiling', code( WPCPM_Image_Upload::accept( png( 1500, 1500 ), array( 'max_kb' => 1 ) ) ), 'wpcpm_image_size' );
$GLOBALS['no_editor'] = true;
ck( 'no editor on the host is a refusal, never a raw copy', code( WPCPM_Image_Upload::accept( png( 300, 100 ) ) ), 'wpcpm_image_editor' );
$GLOBALS['no_editor'] = false;

echo "\n=== Accepting ===\n";
$source   = png( 300, 100 );
$accepted = WPCPM_Image_Upload::accept( $source, array( 'name' => 'Weglot Logo Light-1.png' ) );
ck( 'a PNG the right size is accepted with its facts', is_array( $accepted ) ? array( $accepted['mime'], $accepted['ext'], $accepted['width'], $accepted['height'] ) : $accepted, array( 'image/png', 'png', 300, 100 ) );
ck( 'the bytes are the editor\'s: a re-saved copy, not the upload', is_array( $accepted ) && $accepted['path'] !== $source && file_exists( $accepted['path'] ), true );
ck( 'the editor was asked once, for this file', count( $GLOBALS['editor_calls'] ) === 1 && $GLOBALS['editor_calls'][0][0] === $source, true );
$orphans = array_filter( (array) glob( get_temp_dir() . 'wpcpm-image-*' ), static function ( $f ) { return is_file( $f ) && 0 === filesize( $f ); } );
ck( 'the name reserved by tempnam() leaves no zero-byte file behind', array_values( $orphans ), array() );
$jpeg = WPCPM_Image_Upload::accept( jpg( 640, 480 ), array( 'name' => 'photo.jpeg' ) );
ck( 'a JPEG is accepted, .jpeg and .jpg both naming it', is_array( $jpeg ) ? array( $jpeg['mime'], $jpeg['ext'] ) : $jpeg, array( 'image/jpeg', 'jpg' ) );
ck( 'the default ceiling is the setting, a megabyte', WPCPM_Image_Upload::max_bytes( array() ), 1024 * 1024 );
$GLOBALS['settings']['logo_max_kb'] = 2048;
ck( 'and follows the setting', WPCPM_Image_Upload::max_bytes( array() ), 2048 * 1024 );

echo "\n=== The floor a caller asks for ===\n";
ck( 'asked for 300, a 300px image is accepted', code( WPCPM_Image_Upload::accept( png( 300, 100 ), array( 'min_width' => 300 ) ) ), 'accepted' );
ck( 'with no width asked for, a 250px image is still accepted: the base floor is unchanged', code( WPCPM_Image_Upload::accept( png( 250, 100 ) ) ), 'accepted' );

echo "\n=== Storing ===\n";
$id = WPCPM_Image_Upload::store( $accepted, 'Weglot logo', 7, 'Weglot logo (colour)' );
ck( 'store() inserts an attachment', $id, 101 );
$att = $GLOBALS['attachments'][0];
ck( 'with the type, the title, the author and inherit status', array( $att['post_mime_type'], $att['post_title'], $att['post_author'], $att['post_status'] ), array( 'image/png', 'Weglot logo (colour)', 7, 'inherit' ) );
ck( 'the file lives in the upload directory under a clean name', dirname( $att['file'] ) === wp_upload_dir()['path'] && 'Weglot-logo.png' === basename( $att['file'] ), true );
ck( 'and the re-saved temporary copy is gone', file_exists( $accepted['path'] ), false );
ck( 'metadata was generated', isset( $GLOBALS['meta'][101]['file'] ), true );
$broken           = WPCPM_Image_Upload::accept( png( 300, 100 ), array( 'name' => 'Weglot Logo Light-1.png' ) );
$GLOBALS['upload_dir_override'] = wpcpm_test_temp_dir() . 'missing-dir';
// copy() to a directory that does not exist is the refusal under test here, not a bug in
// this suite: the warning it raises is expected and swallowed for the one call.
set_error_handler( function () { return true; } );
$store_result = WPCPM_Image_Upload::store( $broken, 'Weglot logo', 7, 'Weglot logo (colour)' );
restore_error_handler();
unset( $GLOBALS['upload_dir_override'] );
ck( 'store() refuses when copy() fails', code( $store_result ), 'wpcpm_image_store' );
ck( 'and the re-saved temporary file is cleaned up rather than left behind', file_exists( $broken['path'] ), false );

// The row is refused after the copy already landed in the uploads directory: the orphan
// this would leave behind, with nothing pointing at it, is deleted since 1.98.1.
$leftover = WPCPM_Image_Upload::accept( png( 300, 100 ), array( 'name' => 'Weglot Logo Light-1.png' ) );
$GLOBALS['insert_fails'] = true;
$orphan_result = WPCPM_Image_Upload::store( $leftover, 'Weglot logo', 7, 'Weglot logo (colour)' );
$GLOBALS['insert_fails'] = false;
ck( 'store() refuses when the attachment row cannot be written', code( $orphan_result ), 'attachment_insert_failed' );
ck( 'and the copy nothing points at is deleted, not left behind', in_array( end( $GLOBALS['insert_attachment_calls'] ), $GLOBALS['deleted_files'], true ), true );

echo "\n=== Private, under a name nobody can guess (S5 fix wave) ===\n";
// The two options the review added for a file a stranger uploaded through a public form. Both
// are off unless asked for, which is what keeps every caller before them exactly where it was:
// the checks above pin the default `inherit` status and the clean, readable file name.
$guarded = WPCPM_Image_Upload::accept( png( 400, 120 ), array( 'name' => 'logo.png' ) );
WPCPM_Image_Upload::store( $guarded, 'sapp', 0, 'Gadgetry Inc logo (color)', array( 'private' => true, 'generated_name' => true ) );
$att = end( $GLOBALS['attachments'] );
ck( 'asked for them, store() writes a private attachment under a generated name', array(
	$att['post_status'],
	1 === preg_match( '/^sapp-[A-Za-z0-9]{24}\.png$/', basename( (string) $att['file'] ) ),
	$att['post_title'],
), array( 'private', true, 'Gadgetry Inc logo (color)' ) );

echo "\n=== A title keeps its backslashes, and the file its path ===\n";
// The title carries the company's name, from the base or a form; core unslashes the arguments,
// so the title keeps a backslash only as a slashed copy. The file is handed over as it is: a
// folder named with a quote stays the folder it is.
$typed_title                    = 'Gadgets C:\drafts, two \\\\ in a row, "Quoted" logo (color)';
$quoted_dir                     = wpcpm_test_temp_dir() . "it's";
if ( ! is_dir( $quoted_dir ) ) { mkdir( $quoted_dir ); }
$GLOBALS['upload_dir_override'] = $quoted_dir;
WPCPM_Image_Upload::store( WPCPM_Image_Upload::accept( png( 300, 100 ), array( 'name' => 'logo.png' ) ), 'gadgets', 0, $typed_title );
unset( $GLOBALS['upload_dir_override'] );
$att = end( $GLOBALS['attachments'] );
ck( 'an attachment\'s title keeps the company\'s name exactly', $att['post_title'], $typed_title );
ck( 'and its file is handed over unslashed, in the folder it was written to', dirname( (string) $att['file'] ), $quoted_dir );

echo "\n=== House rules ===\n";
$src = file_get_contents( __DIR__ . '/../includes/class-wpcpm-image-upload.php' );
ck( 'no em or en dash', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
ck( 'wp_handle_upload() is never trusted here', strpos( $src, 'wp_handle_upload' ), false );
ck( 'SVG is named nowhere as a type it takes', strpos( $src, "'image/svg+xml' =>" ), false );

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
