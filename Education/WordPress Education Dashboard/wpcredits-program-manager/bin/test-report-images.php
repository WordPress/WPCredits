<?php
/**
 * The Designer Track's screenshots: the file control, the Media Library copy, the Airtable write.
 *
 * Design spec of 7 September 2026, section 5. What is worth pinning:
 *
 * - **Every byte goes through `WPCPM_Image_Upload`**, the same rules the sponsor logo uses: the
 *   type is read off the bytes, so an SVG named `.png` is refused, and the file stored is the one
 *   WordPress re-saved.
 * - **Airtable is sent the Media Library's public URL**, not the bytes: the base fetches the file
 *   itself and keeps its own copy, which is what `WPCPM_Sponsor_Logo` does for a logo.
 * - **The card never links an Airtable attachment URL.** Those expire within hours, so the card
 *   shows the site's own copy, and says how many files the base holds when the site has none.
 * - **One screenshot is one lesson's answer.** A file that cannot be used refuses itself and not
 *   the twenty other answers in the same save.
 * - **Twenty uploads a student a day**, through the one ceiling primitive.
 *
 * Real GD images and a real editor stand-in, as bin/test-sponsor-logo.php uses.
 *
 * Run from the plugin root:  php bin/test-report-images.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts']        = array();
$GLOBALS['umeta']       = array();
$GLOBALS['uid']         = 0;
$GLOBALS['manage']      = array();
$GLOBALS['attachments'] = array();
$GLOBALS['next_id']     = 300;
$GLOBALS['deleted']     = array();
$GLOBALS['patched']     = array();
$GLOBALS['ceiling']     = array();
$GLOBALS['nonce']       = array();
$GLOBALS['nonce_fails'] = false;
$GLOBALS['patch_fails'] = false;
// `wp_delete_attachment()` returns false when the row will not go; the handler has to notice.
$GLOBALS['delete_fails'] = false;
$GLOBALS['settings']    = array( 'reports_table' => 'tbljYkkVGbeoaWEtY', 'logo_max_kb' => 1024 );

class WP_Error {
	private $c, $m, $d;
	public function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; }
	public function get_error_code() { return $this->c; }
	public function get_error_message() { return $this->m; }
	public function get_error_data( $c = '' ) { return $this->d; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }

class WP_User {
	public $ID = 0, $roles = array(), $display_name = 'A Student';
	public function __construct( $id = 0 ) { $this->ID = (int) $id; }
	public function exists() { return $this->ID > 0; }
}
class WPCPM_Test_Redirect extends Exception {}

function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $u, $p = null ) { $u = trim( (string) $u ); $s = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) ); if ( null !== $p && ! in_array( $s, (array) $p, true ) ) { return ''; } return $u; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_file_name( $n ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $n ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function absint( $n ) { return abs( (int) $n ); }
function wp_unslash( $v ) { return $v; }
function number_format_i18n( $n, $d = 0 ) { return (string) round( $n, $d ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_password( $len = 12, $special = true, $extra = false ) { return substr( str_repeat( 'abc123', 10 ), 0, (int) $len ); }
// This run's own folder (bin/stubs/temp-dir.php): the image handler's copies land in it, the
// fixtures and the uploads folder too, and all of it goes when the run ends.
function get_temp_dir() { return wpcpm_test_temp_dir(); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function add_action() {} function register_rest_route() {}
function wp_kses_post( $s ) { return $s; }
function checked( $a, $b = true, $e = true ) { $r = ( (string) $a === (string) $b ) ? ' checked="checked"' : ''; if ( $e ) { echo $r; } return $r; }
function selected( $a, $b = true, $e = true ) { $r = ( (string) $a === (string) $b ) ? ' selected="selected"' : ''; if ( $e ) { echo $r; } return $r; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) { $f = sprintf( '<input type="hidden" name="%s" value="%s" />', $n, 'nonce' ); if ( $echo ) { echo $f; } return $f; }
function check_admin_referer( $a = -1 ) {
	$GLOBALS['nonce'][] = $a;

	// A wrong or missing nonce dies before the handler does anything else, the same as the
	// real function; the flag lets a check ask for that on demand, as bin/test-unlinked-link.php
	// already does for its own nonce.
	if ( ! empty( $GLOBALS['nonce_fails'] ) ) {
		wp_die( 'The link has expired. Please try again.' );
	}

	return true;
}
function is_user_logged_in() { return $GLOBALS['uid'] > 0; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function get_user_by( $f, $v ) { return in_array( (int) $v, $GLOBALS['users_gone'] ?? array(), true ) ? false : new WP_User( (int) $v ); }
function get_user_meta( $id, $k, $single = false ) { return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ''; }
// Each write is kept in `$GLOBALS['meta_log']` while it is an array, so a check can compare what an upload or a Remove wrote.
function update_user_meta( $id, $k, $v ) { if ( isset( $GLOBALS['meta_log'] ) && is_array( $GLOBALS['meta_log'] ) ) { $GLOBALS['meta_log'][] = array( (int) $id, $k, $v ); } $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
// The flash slashes what it writes for core's user meta, which unslashes it; this one keeps what it
// is handed, so the slash is the identity here (bin/test-flash.php holds the flash to core's).
function wp_slash( $v ) { return $v; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_transient( $k ) { return isset( $GLOBALS['opts'][ 'T_' . $k ] ) ? $GLOBALS['opts'][ 'T_' . $k ] : false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
function wp_upload_dir( $time = null, $create = true ) { $d = wpcpm_test_temp_dir() . 'uploads'; if ( ! is_dir( $d ) ) { mkdir( $d ); } return array( 'path' => $d, 'url' => 'https://example.test/uploads', 'basedir' => $d, 'baseurl' => 'https://example.test/uploads', 'error' => false ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_is_writable( $d ) { return is_writable( $d ); }
function wp_create_nonce( $a = -1 ) { return substr( md5( 'nonce' . $a . $GLOBALS['uid'] ), 0, 10 ); }
function wp_login_url( $to = '' ) { return 'https://example.test/wp-login.php?redirect_to=' . rawurlencode( $to ); }
function nocache_headers() {}
function add_query_arg( $args, $url = '' ) { $q = array(); foreach ( (array) $args as $k => $v ) { $q[] = $k . '=' . $v; } return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . implode( '&', $q ); }
function wp_unique_filename( $dir, $name ) { $i = 0; $try = $name; while ( file_exists( $dir . '/' . $try ) ) { $try = preg_replace( '/(\.[a-z]+)$/', '-' . ( ++$i ) . '$1', $name ); } return $try; }
// A counter that only climbs, never `count( $GLOBALS['attachments'] )`: real WordPress post IDs
// auto-increment and are never handed out twice, even after the row they named is deleted. A
// Replace that deletes a superseded attachment and then stores a new one in the same request
// would otherwise let the count fall back to a number Remove had already retired, and the new
// row would collide with whichever row still happened to sit at that slot.
function wp_insert_attachment( array $a, $file, $parent = 0, $wp_error = false ) { $id = $GLOBALS['next_id']++; $GLOBALS['attachments'][ $id ] = array_merge( $a, array( 'file' => $file ) ); return $id; }
function wp_generate_attachment_metadata( $id, $file ) { return array( 'file' => basename( $file ) ); }
function wp_update_attachment_metadata( $id, $data ) { return true; }
function wp_delete_attachment( $id, $force = false ) { if ( ! empty( $GLOBALS['delete_fails'] ) ) { return false; } $GLOBALS['deleted'][] = (int) $id; unset( $GLOBALS['attachments'][ (int) $id ] ); return true; }
// `delete_fails`: the disk lets go of nothing of the private store.
function wp_delete_file( $p ) { if ( ! empty( $GLOBALS['delete_fails'] ) && false !== strpos( $p, '.wpcpm-private' ) ) { return; } if ( file_exists( $p ) ) { unlink( $p ); } }
function wp_get_attachment_url( $id ) { return isset( $GLOBALS['attachments'][ $id ] ) ? 'https://example.test/uploads/' . basename( $GLOBALS['attachments'][ $id ]['file'] ) : false; }
function wp_get_attachment_image_url( $id, $size = 'medium' ) { return wp_get_attachment_url( $id ); }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( (string) $u ) : parse_url( (string) $u, $c ); }
function wp_safe_redirect( $u ) { throw new WPCPM_Test_Redirect( $u ); }
function wp_die( $m, $t = '', $a = array() ) { throw new WPCPM_Test_Redirect( 'die:' . $m ); }

// The editor: what WordPress does with a real image, in miniature.
class WPCPM_Test_Editor {
	private $path;
	public function __construct( $path ) { $this->path = $path; }
	private $width = 0;
	public function resize( $w, $h, $crop = false ) { if ( ! empty( $GLOBALS['resize_fails'] ) ) { return new WP_Error( 'image_resize_error', 'No.' ); } $this->width = (int) $w; return true; }
	public function save( $dest, $mime = null ) { if ( $this->width > 0 ) { $s = getimagesize( $this->path ); imagepng( imagescale( imagecreatefrompng( $this->path ), $this->width ), $dest ); } else { copy( $this->path, $dest ); } $s = getimagesize( $dest ); return array( 'path' => $dest, 'file' => basename( $dest ), 'width' => $s[0], 'height' => $s[1], 'mime-type' => $s['mime'] ); }
}
function wp_get_image_editor( $path ) { return new WPCPM_Test_Editor( $path ); }

class WPCPM_Settings {
	const OPT_NAME = 'wpcpm_settings';
	public static function get() { return $GLOBALS['settings']; }
	public static function get_value( $k, $d = null ) { return isset( $GLOBALS['settings'][ $k ] ) ? $GLOBALS['settings'][ $k ] : $d; }
}
class WPCPM_Airtable {
	public function __construct( $settings = array() ) {}
	public function update_records( $table, array $records ) {
		$GLOBALS['patched'][] = array( $table, $records );
		return $GLOBALS['patch_fails'] ? new WP_Error( 'wpcpm_airtable_http', 'Airtable said no.' ) : $records;
	}
	public function get_record( $table, $id ) { return array( 'id' => $id, 'fields' => array() ); }
	public static function flatten( $v, $glue = ', ' ) { return is_scalar( $v ) ? (string) $v : ''; }
}
class WPCPM_Ceiling {
	public static function claim( $key, $limit, $window, $amount = 1 ) {
		$taken = isset( $GLOBALS['ceiling'][ $key ] ) ? (int) $GLOBALS['ceiling'][ $key ] : 0;
		$amount = max( 1, (int) $amount );

		if ( $amount > (int) $limit || $taken + $amount > (int) $limit ) {
			return false;
		}

		$GLOBALS['ceiling'][ $key ] = $taken + $amount;

		return true;
	}
}
class WPCPM_Mentor_Calls {
	public static function student_record( $id ) { return isset( $GLOBALS['record'] ) ? $GLOBALS['record'] : ''; }
}
class WPCPM_Students_Sync {
	const META_PROGRAM = 'wpcpm_student_program';
	const META_RECORD_ID = 'wpcpm_student_record';
	const META_COURSE  = 'wpcpm_student_course';
	public static function get_program( $id ) { $p = get_user_meta( (int) $id, self::META_PROGRAM, true ); return is_array( $p ) ? $p : array(); }
	public static function apply_report( $id, array $cells ) { $GLOBALS['applied'] = $cells; return true; }
	public static function forget_report_file( $id, $column ) {
		$program = self::get_program( $id );

		if ( isset( $program['report_files'][ $column ] ) ) {
			unset( $program['report_files'][ $column ] );
			update_user_meta( (int) $id, self::META_PROGRAM, $program );

			return true;
		}

		return false;
	}
	public static function user_for_record( $r ) { return new WP_User( 7 ); }
}
class WPCPM_Students_Dashboard {
	public static function over( array $program ): bool { return false; }
	public static function page_url() { return 'https://example.test/student-dashboard/'; }
	// The real rule (1.123.99): an Administrator on somebody else's card keeps that student.
	public static function card_url( $student_id ) {
		return ( (int) $student_id > 0 && (int) $student_id !== get_current_user_id() && current_user_can( 'wpcpm_manage_program' ) ) ? self::page_url() . '?wpcpm_student_view=' . (int) $student_id : self::page_url();
	}
	public static function managed_student( $student_id ) {
		return (int) $student_id > 0 && (int) $student_id !== get_current_user_id() && current_user_can( 'wpcpm_manage_program' ) ? (int) $student_id : 0;
	}
	// The real address: the view that holds the card, then the student an Administrator is viewing.
	public static function view_card_url( $card, $student_id = 0, $item = '', $args = array() ) {
		$views = array( 'report-form' => 'report', 'module-forms' => 'report', 'feedback' => 'report', 'module-course' => 'program' );
		$query = isset( $views[ $card ] ) ? '?wpcpm_view=' . $views[ $card ] : '';
		$query .= (int) $student_id > 0 ? ( '' === $query ? '?' : '&' ) . 'wpcpm_student_view=' . (int) $student_id : '';
		return self::page_url() . $query . '#' . ( '' !== $item ? $item : 'wpcpm-' . $card );
	}
}
class WPCPM_Mentors_Sync {
	public static function fields() { return array( 'report_profile' => 'WordPress Profile', 'report_slack' => 'Slack Name', 'report_team' => 'Main Contribution Team', 'report_website' => 'Personal Website URL', 'report_hours' => 'Hours' ); }
	public static function resolve_stored( $v, $kind ) { return $v; }
	public static function wporg_username( $v ) { return ''; }
}
class WPCPM_Contribution_Teams {
	public static function options() { return array( 'recTEAM0000000001' => 'Design' ) + ( empty( $GLOBALS['with_team'] ) ? array() : array( 'recTEAM0000000002' => 'Accessibility' ) ); }
	public static function label_icon( $name ) { return ''; }
}
class WPCPM_Mentors_Dashboard {
	public static function get_mentees( $id ) { return array(); }
}

require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/temp-dir.php';
// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-flash.php';
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/class-wpcpm-field-value.php';
require_once __DIR__ . '/../includes/class-wpcpm-image-upload.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-activity.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-report-pictures.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php';

// The program map and the Designer Track's form are the compiled tracks' (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fail = 0; $checks = 0;

/**
 * One assertion.
 *
 * @param string $label    What is being asserted.
 * @param mixed  $actual   What the code answered.
 * @param mixed  $expected What it should have answered.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

/**
 * A real PNG on disk.
 *
 * @param int $w Width.
 * @param int $h Height.
 * @return string Path.
 */
function png( $w, $h ) {
	$p  = wpcpm_test_tempnam( 'wpcpm-shot-', 'png' );
	$im = imagecreatetruecolor( $w, $h );
	imagefill( $im, 0, 0, imagecolorallocate( $im, 30, 90, 200 ) );
	imagepng( $im, $p );

	return $p;
}

/**
 * A real PNG, padded past a target size while it still reads as one.
 *
 * `getimagesize()` and `finfo` both read a PNG's signature and its header chunk, never the
 * whole file, so bytes appended after a valid image still pass both - which is what lets a
 * fixture this size exist without `imagecreatetruecolor()` spending real memory to earn it.
 *
 * @param int $w     Width.
 * @param int $h     Height.
 * @param int $bytes The file's size once padded, in bytes.
 * @return string Path.
 */
function big_png( $w, $h, $bytes ) {
	$p   = png( $w, $h );
	$pad = $bytes - filesize( $p );

	if ( $pad > 0 ) {
		$fh = fopen( $p, 'ab' );
		fwrite( $fh, str_repeat( "\0", $pad ) );
		fclose( $fh );
		// filesize() above cached the short size; clear it so the checks see the padded file.
		clearstatcache( true, $p );
	}

	return $p;
}

/**
 * A file that claims to be a PNG and is an SVG carrying script.
 *
 * @return string Path.
 */
function fake_svg() {
	$p = wpcpm_test_tempnam( 'wpcpm-shot-', 'png' );
	file_put_contents( $p, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="800" height="600"><script>alert(1)</script></svg>' );

	return $p;
}

/** The Airtable column each screenshot below belongs to. */
$COL_LOCAL = 'Practical: Local WordPress Environment for Design Testing - Screenshot';
$COL_STYLE = 'Practical: Style Book - Screenshot';
$COL_TOOL  = 'Practical: Local WordPress Environment for Design Testing - Tool used';

/**
 * The form key one Airtable column posts under.
 *
 * @param string $column Airtable field name.
 * @return string
 */
function key_of( $column ) {
	return WPCPM_Student_Report_Form::key( $column );
}

/**
 * Put screenshots in `$_FILES`, the way a browser posts `report_image[<key>]`.
 *
 * @param array $files Airtable column name => path, or column => array( path, name ).
 */
function post_images( array $files ) {
	$_FILES = array();

	if ( empty( $files ) ) {
		return;
	}

	$shape = array( 'name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array() );

	foreach ( $files as $column => $file ) {
		$path = is_array( $file ) ? $file[0] : $file;
		$name = is_array( $file ) ? $file[1] : 'screenshot.png';
		$key  = key_of( $column );

		$shape['name'][ $key ]     = $name;
		$shape['type'][ $key ]     = 'image/png';
		$shape['tmp_name'][ $key ] = $path;
		$shape['error'][ $key ]    = UPLOAD_ERR_OK;
		$shape['size'][ $key ]     = (int) filesize( $path );
	}

	$_FILES['report_image'] = $shape;
}

/**
 * Post the form and report the flash the handler left.
 *
 * @param string $method The handler.
 * @return string
 */
function ran( $method ) {
	try {
		call_user_func( array( 'WPCPM_Student_Report_Form', $method ) );
	} catch ( WPCPM_Test_Redirect $e ) {
		$pending = get_user_meta( $GLOBALS['uid'], WPCPM_Flash::META, true );

		return is_array( $pending ) && isset( $pending['report'] ) ? (string) $pending['report'] : 'no flash';
	}

	return 'no redirect';
}

/**
 * The cells one PATCH carried.
 *
 * @param int $which Which PATCH; 0 for the first.
 * @return array
 */
function patched_cells( $which = 0 ) {
	return isset( $GLOBALS['patched'][ $which ][1][0]['fields'] ) ? $GLOBALS['patched'][ $which ][1][0]['fields'] : array();
}

/**
 * The report body, rendered.
 *
 * @param bool   $read_only Force a record rather than a form.
 * @param string $audience  Who is reading.
 * @return string
 */
function body( $read_only = false, $audience = 'own' ) {
	$method = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );

	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	ob_start();
	$method->invoke(
		null,
		new WP_User( 7 ),
		WPCPM_Students_Sync::get_program( 7 ),
		$read_only,
		$audience
	);

	return (string) ob_get_clean();
}

$SID = 7;
$REC = 'recDESIGNER000001';

$GLOBALS['uid']    = $SID;
$GLOBALS['record'] = $REC;

update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN ) );

// Seeded through the cache `values()` reads first, so nothing here reaches Airtable.
set_transient( 'wpcpm_report_' . md5( $REC ), array() );

echo "=== The control before anything is uploaded ===\n";

$blank = body();

ck( 'the form can carry a file at all', false !== strpos( $blank, 'enctype="multipart/form-data"' ), true );
ck( 'the screenshot question is a file input that takes the three types the site accepts',
    preg_match( '/<input type="file" id="wpcpm-report-' . key_of( $COL_LOCAL ) . '" name="report_image\[' . key_of( $COL_LOCAL ) . '\]" accept="image\/png,image\/jpeg,image\/webp"/', $blank ) === 1, true );
ck( 'and says there is nothing on record yet', false !== strpos( $blank, 'No screenshot yet' ), true );
ck( 'with nothing to remove', false !== strpos( $blank, '>Remove</button>' ), false );

// The tool question, the form's one single select.
ck( 'the tool question is a select whose first option chooses nothing',
    preg_match( '/<select id="wpcpm-report-' . key_of( $COL_TOOL ) . '" name="report\[' . key_of( $COL_TOOL ) . '\]"[^>]*>\s*<option value="">Choose one<\/option><option value="WordPress Studio">WordPress Studio<\/option><option value="MAAMP">MAAMP<\/option><option value="DevKinsta">DevKinsta<\/option><\/select>/', $blank ) === 1, true );

// The long course has no screenshot on it, so its form must not become a file upload.
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_150H ) );
ck( 'a track with no screenshots posts no files', false !== strpos( body(), 'enctype="multipart/form-data"' ), false );
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN ) );

echo "\n=== A file that cannot be used ===\n";

$_POST = array( 'student' => $SID );
post_images( array( $COL_LOCAL => fake_svg() ) );
ck( 'an SVG named .png is refused by its content', ran( 'handle_save' ), 'report-image-refused' );
ck( 'and nothing was stored', $GLOBALS['attachments'], array() );
ck( 'and no attachment cell was written', array_key_exists( $COL_LOCAL, patched_cells() ), false );

$GLOBALS['patched'] = array();
post_images( array( $COL_LOCAL => png( 120, 90 ) ) );
ck( 'a picture narrower than the site\'s minimum is refused', ran( 'handle_save' ), 'report-image-refused' );
ck( 'and still nothing was stored', $GLOBALS['attachments'], array() );

// A sponsor's logo is held to a wider floor than this, and only where the logo upload asks for
// it. A screenshot is not a logo: the same handler takes it at the base minimum, so a 250 pixel
// wide export still saves, and the form must not ask the handler for the logo floor.
$GLOBALS['patched'] = array();
post_images( array( $COL_LOCAL => png( 250, 150 ) ) );
ck( 'a screenshot 250 pixels wide is saved: the logo floor is not the screenshot\'s', ran( 'handle_save' ), 'report-saved' );
ck( 'and it is stored', count( $GLOBALS['attachments'] ), 1 );
ck( 'the form asks the handler for no floor of its own', false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' ), 'min_width' ), false );

// Back to a clean student for the checks that follow, the file this one wrote included: the next
// upload is named by the free name in the folder.
foreach ( $GLOBALS['attachments'] as $attachment ) {
	wp_delete_file( $attachment['file'] );
}
$GLOBALS['attachments'] = array();
$GLOBALS['patched']     = array();
$GLOBALS['ceiling']     = array();
delete_user_meta( $SID, WPCPM_Student_Report_Form::META_IMAGES );

echo "\n=== One screenshot, saved ===\n";

$GLOBALS['patched'] = array();
post_images( array( $COL_LOCAL => png( 900, 600 ) ) );

ck( 'the save goes through', ran( 'handle_save' ), 'report-saved' );
ck( 'one attachment was stored, authored by the student and titled by the question',
    array(
        count( $GLOBALS['attachments'] ),
        current( $GLOBALS['attachments'] )['post_author'],
        current( $GLOBALS['attachments'] )['post_title'],
    ),
    array( 1, $SID, 'A screenshot of your local site' ) );

// The record, not only the file. An `inherit` attachment with no parent reads as published, so
// the unauthenticated `wp/v2/media` listing hands out every screenshot with the student's user
// ID and the lesson's name on it, and the attachment page prints their display name beside the
// picture. `private` drops the record from the listing and 404s the page; the file's own address
// under `/wp-content/uploads/` is served whatever the status says, which is what Airtable fetches.
ck( 'the attachment is private, so a stranger cannot list it',
    current( $GLOBALS['attachments'] )['post_status'], 'private' );

$stored_id = (int) key( $GLOBALS['attachments'] );

// The site keeps the map, so the card can show its own copy without asking Airtable.
ck( 'the site remembers which attachment answers which question',
    get_user_meta( $SID, WPCPM_Student_Report_Form::META_IMAGES, true ),
    array( $COL_LOCAL => $stored_id ) );

// Airtable is sent a URL and a filename, because the base fetches the file itself. Sending the
// bytes is not a thing the attachment API does. The name carries the label plus twenty-four
// generated characters (`wp_generate_password()`'s stub is deterministic, so the suite can
// pin the whole string) rather than the label alone - see the next check for why.
ck( 'Airtable is sent the public URL and the filename, as one attachment',
    patched_cells(),
    array( $COL_LOCAL => array( array( 'url' => 'https://example.test/uploads/A-screenshot-of-your-local-site-abc123abc123abc123abc123.png', 'filename' => 'A-screenshot-of-your-local-site-abc123abc123abc123abc123.png' ) ) ) );

// A logged-out stranger who can fetch this address at all must not be able to guess the next
// one by counting: the stored name is not the label alone, the way a sponsor's logo is.
ck( 'the stored file is not named after the label alone',
    basename( current( $GLOBALS['attachments'] )['file'] ) === 'A-screenshot-of-your-local-site.png', false );

// A question nobody uploaded to must not be emptied by somebody else's upload.
ck( 'a question with no new file is not written at all', array_key_exists( $COL_STYLE, patched_cells() ), false );

echo "\n=== The card shows the site's copy, never Airtable's ===\n";

$saved = body();

ck( 'the thumbnail is the site\'s own file, linked to the full picture',
    preg_match( '#<a class="wpcpm-report__image-link" href="https://example\.test/uploads/[^"]+"[^>]*><img class="wpcpm-report__image-thumb" src="https://example\.test/uploads/#', $saved ) === 1, true );
ck( 'and it offers Replace and Remove',
    array( false !== strpos( $saved, 'Replace it by choosing a new file.' ), false !== strpos( $saved, '>Remove</button>' ) ),
    array( true, true ) );
// The button lives inside the report form, so its own form is a sibling it points at by id: a
// nested `<form>` is not markup a browser keeps.
ck( 'the Remove button belongs to a form of its own, outside the report form',
    array(
        preg_match( '/<button type="submit"[^>]*form="wpcpm-report-remove-7" name="field" value="' . key_of( $COL_LOCAL ) . '">Remove<\/button>/', $saved ) === 1,
        strpos( $saved, '<form class="wpcpm-report__remove" id="wpcpm-report-remove-7"' ) > strpos( $saved, '</form>' ),
        // Guarded like every other form on the page. Remove is a delete, and a second press
        // while the first is in flight sends a second PATCH of a cell that is already empty.
        false !== strpos( $saved, 'id="wpcpm-report-remove-7" method="post" action="https://example.test/wp-admin/admin-post.php" data-wpcpm-once data-wpcpm-busy="Removing"' ),
    ),
    array( true, true, true ) );

// Remove deletes the file from the Media Library and empties the program records' cell, so it asks
// first (forms.js reads the mark). The question is on the form every Remove posts through, which holds
// hidden fields and nothing else, and not on a button: a button that names its form in a `form`
// attribute is still a descendant of the report form in the markup, and forms.js looks for a marked
// submit control among a form's descendants when it cannot tell what was pressed, so a question on the
// button could be the one a Save was asked.
$remove_asks = 'Remove this screenshot? It goes from this site and from the program records. You can upload another one afterward.';
$remove_form = (string) substr( $saved, (int) strpos( $saved, '<form class="wpcpm-report__remove" id="wpcpm-report-remove-7"' ) );
$remove_form = substr( $remove_form, 0, (int) strpos( $remove_form, '</form>' ) );

ck( 'Remove asks before it deletes: the form it posts through carries the question, escaped as an attribute',
    false !== strpos( $remove_form, ' data-wpcpm-confirm="' . esc_attr( $remove_asks ) . '">' ), true );
ck( 'and it is the only question on the card: the Remove button and the report form carry none',
    array( substr_count( $saved, 'data-wpcpm-confirm' ), substr_count( $remove_form, 'data-wpcpm-confirm' ) ),
    array( 1, 1 ) );

echo "\n=== A file only the program records hold ===\n";

// Uploaded in Airtable by hand: the sync counts it, and the card says so rather than linking an
// address that stops working within hours.
update_user_meta(
	$SID,
	WPCPM_Students_Sync::META_PROGRAM,
	array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN, 'report_files' => array( $COL_STYLE => 1, $COL_LOCAL => 1 ) )
);

$on_record = body();

ck( 'the count is said in words, and nothing links out to Airtable',
    array( false !== strpos( $on_record, '1 file on record in Airtable' ), false !== strpos( $on_record, 'airtable.com' ) ),
    array( true, false ) );

update_user_meta(
	$SID,
	WPCPM_Students_Sync::META_PROGRAM,
	array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN, 'report_files' => array( $COL_STYLE => 3 ) )
);

ck( 'and it is pluralized', false !== strpos( body(), '3 files on record in Airtable' ), true );

// The site's own copy wins: the base holds one for this question too, and the card shows the
// picture rather than the sentence.
ck( 'a question the site has a copy of shows the picture, not the count',
    substr_count( body(), 'file on record in Airtable' ) + substr_count( body(), 'files on record in Airtable' ), 1 );

echo "\n=== Remove ===\n";

$GLOBALS['patched'] = array();
$_POST = array( 'student' => $SID, 'field' => key_of( $COL_LOCAL ) );

ck( 'the screenshot is removed', ran( 'handle_image_remove' ), 'report-image-removed' );
ck( 'the site\'s file is deleted', $GLOBALS['deleted'], array( $stored_id ) );
ck( 'the map no longer names it', get_user_meta( $SID, WPCPM_Student_Report_Form::META_IMAGES, true ), array() );
ck( 'and the cell is emptied in the program records', patched_cells(), array( $COL_LOCAL => array() ) );
// Without this the card would say "1 file on record in Airtable" for a cell that is now empty,
// until the next sync happened to run.
ck( 'the count the sync left is forgotten too',
    isset( WPCPM_Students_Sync::get_program( $SID )['report_files'][ $COL_LOCAL ] ), false );
ck( 'and the card says there is nothing there', false !== strpos( body(), 'No screenshot yet' ), true );

$GLOBALS['patched'] = array();
ck( 'removing what is not there says so, and writes nothing', ran( 'handle_image_remove' ), 'report-image-none' );
ck( 'nothing was patched', $GLOBALS['patched'], array() );

echo "\n=== The daily ceiling ===\n";

$GLOBALS['ceiling']  = array();
$GLOBALS['patched']  = array();
$GLOBALS['deleted']  = array();
$_POST = array( 'student' => $SID );

for ( $i = 0; $i < 20; $i++ ) {
	post_images( array( $COL_LOCAL => png( 400, 300 ) ) );
	ran( 'handle_save' );
}

// Twenty Replaces to the same column, not twenty different questions: a survivor count no
// longer proves how many were accepted, because Replace now deletes the one it supersedes
// (nineteen of these twenty did). The deleted list is what twenty accepted uploads leaves
// behind, and only a stored file's own id is ever added to it.
ck( 'twenty uploads in a day are accepted', count( $GLOBALS['deleted'] ), 19 );
ck( 'and only the twentieth attachment survives on the column', count( $GLOBALS['attachments'] ), 1 );

post_images( array( $COL_LOCAL => png( 400, 300 ) ) );
ck( 'the twenty-first is refused, and the message names the limit', ran( 'handle_save' ), 'report-images-busy' );
ck( 'and it says the number out loud',
    false !== strpos( WPCPM_Student_Report_Form::message( 'report-images-busy' )[1], '20' ), true );
ck( 'nothing more was stored', count( $GLOBALS['attachments'] ), 1 );

echo "\n=== Replace deletes the file it supersedes ===\n";

// A minimal, isolated version of what the ceiling loop just proved at scale: two uploads to one
// question, checked one at a time rather than by counting. A third, unrelated attachment stands
// in for "a file the map never named" - Replace must leave it alone.
$GLOBALS['ceiling'] = array();
$GLOBALS['patched'] = array();
$GLOBALS['deleted'] = array();
$_POST = array( 'student' => $SID );

$untouched = (int) WPCPM_Image_Upload::store( WPCPM_Image_Upload::accept( png( 900, 600 ) ), 'not this form', 0, 'Not this form\'s attachment' );

post_images( array( $COL_STYLE => png( 900, 600 ) ) );
ran( 'handle_save' );
$first = (int) WPCPM_Student_Report_Form::images( $SID )[ $COL_STYLE ];

post_images( array( $COL_STYLE => png( 900, 600 ) ) );
ran( 'handle_save' );
$second = (int) WPCPM_Student_Report_Form::images( $SID )[ $COL_STYLE ];

ck( 'the two uploads produced two different attachments', $first === $second, false );
ck( 'the first attachment is gone', in_array( $first, $GLOBALS['deleted'], true ), true );
ck( 'the map names the second, not the first',
    WPCPM_Student_Report_Form::images( $SID )[ $COL_STYLE ], $second );
ck( 'and an attachment the map never named is untouched',
    array( isset( $GLOBALS['attachments'][ $untouched ] ), in_array( $untouched, $GLOBALS['deleted'], true ) ),
    array( true, false ) );

echo "\n=== The Remove handler's own gate ===\n";

// A missing or wrong nonce refuses the request before anything else runs, the same promise
// check_admin_referer() makes for every other admin-post handler in this plugin.
delete_user_meta( $SID, WPCPM_Flash::META );
$GLOBALS['nonce']       = array();
$GLOBALS['deleted']     = array();
$GLOBALS['patched']     = array();
$GLOBALS['nonce_fails'] = true;
$_POST = array( 'student' => $SID, 'field' => key_of( $COL_LOCAL ) );

ck( 'a missing or wrong nonce is refused before anything is touched', ran( 'handle_image_remove' ), 'no flash' );
ck( 'and it checked the action keyed to this student\'s own card',
    end( $GLOBALS['nonce'] ), WPCPM_Student_Report_Form::ACTION_REMOVE_IMAGE . '_' . $SID );
ck( 'nothing was deleted', $GLOBALS['deleted'], array() );
ck( 'and nothing was written to the program records', $GLOBALS['patched'], array() );

$GLOBALS['nonce_fails'] = false;

// A stranger, signed in as neither the card's own student nor a program manager.
delete_user_meta( $SID, WPCPM_Flash::META );
$GLOBALS['uid']     = 404;
$GLOBALS['manage']  = array();
$GLOBALS['deleted'] = array();
$GLOBALS['patched'] = array();

ck( 'a signed-in stranger, not this student and not a manager, is refused', ran( 'handle_image_remove' ), 'no flash' );
ck( 'nothing was deleted', $GLOBALS['deleted'], array() );
ck( 'and nothing was written to the program records', $GLOBALS['patched'], array() );

$GLOBALS['uid'] = $SID;

echo "\n=== The screenshot's own size ceiling ===\n";

// The rule the report path passes is its own, not the sponsor logo's fallback default: a
// full-page site screenshot passes the 1024 KB `logo_max_kb` default more often than it fails
// it, and that setting is named, and sized, for a logo (design spec of 7 September 2026,
// section 5, and the product owner's ruling on the first round's Concern 1).
$GLOBALS['ceiling'] = array();
$GLOBALS['patched'] = array();
$_POST = array( 'student' => $SID );

post_images( array( $COL_STYLE => big_png( 900, 600, 3 * 1024 * 1024 ) ) );
ck( 'a picture over the sponsor logo\'s 1024 KB default is accepted, on the report\'s own ceiling', ran( 'handle_save' ), 'report-saved' );

ck( 'and the sponsor logo\'s own default would have refused that same size',
    is_wp_error( WPCPM_Image_Upload::accept( big_png( 900, 600, 3 * 1024 * 1024 ), array( 'name' => 'shot.png' ) ) ), true );

$GLOBALS['patched'] = array();
post_images( array( $COL_STYLE => big_png( 900, 600, 5 * 1024 * 1024 ) ) );
ck( 'and one past the report\'s own ceiling is refused', ran( 'handle_save' ), 'report-image-refused' );
ck( 'with the ceiling named in the message',
    false !== strpos( WPCPM_Student_Report_Form::message( 'report-image-refused' )[1], (string) WPCPM_Student_Report_Form::IMAGE_MAX_KB ), true );

echo "\n=== Remove, when the delete does not happen ===\n";

// Two halves of the same promise: the button is offered over a file, and pressing it either
// removes the file or says it did not. Neither is true if the map is trusted on its own - a
// manager can delete an attachment in wp-admin, and `wp_delete_attachment()` can refuse.
$GLOBALS['ceiling'] = array();
$GLOBALS['patched'] = array();
$GLOBALS['deleted'] = array();
$_POST = array( 'student' => $SID );

post_images( array( $COL_LOCAL => png( 900, 600 ) ) );
ran( 'handle_save' );

$orphan = (int) WPCPM_Student_Report_Form::images( $SID )[ $COL_LOCAL ];

// The attachment goes the way a manager deleting it in wp-admin makes it go: the row is gone and
// the map still names it. The card must read the file, not the map.
unset( $GLOBALS['attachments'][ $orphan ] );

$gone = body();

ck( 'a map entry with no file behind it offers nothing to remove',
    array(
        substr_count( $gone, 'wpcpm-report__image-thumb' ),
        false !== strpos( $gone, 'value="' . key_of( $COL_LOCAL ) . '">Remove</button>' ),
        false !== strpos( $gone, 'value="' . key_of( $COL_STYLE ) . '">Remove</button>' ),
    ),
    array( 1, false, true ) );

// Put it back and refuse the delete instead: the base's cell is emptied first, so a map entry
// dropped here as well would leave the file in the uploads directory with nothing naming it.
$GLOBALS['attachments'][ $orphan ] = array( 'post_title' => 'A screenshot of your local site', 'file' => 'restored.png' );

$GLOBALS['patched']      = array();
$GLOBALS['deleted']      = array();
$GLOBALS['delete_fails'] = true;
$_POST = array( 'student' => $SID, 'field' => key_of( $COL_LOCAL ) );

ck( 'a delete that does not happen is said out loud', ran( 'handle_image_remove' ), 'report-image-partly' );
ck( 'and the map still names the file, so pressing Remove again can finish it',
    WPCPM_Student_Report_Form::images( $SID )[ $COL_LOCAL ], $orphan );

$GLOBALS['delete_fails'] = false;

ck( 'pressing it again finishes it',
    array( ran( 'handle_image_remove' ), isset( WPCPM_Student_Report_Form::images( $SID )[ $COL_LOCAL ] ) ),
    array( 'report-image-removed', false ) );

$_POST = array( 'student' => $SID );
post_images( array() );

echo "\n=== A grade and a screenshot refused in the same save ===\n";

// The `$rejected` pair exists so that an answer nobody could read is named rather than dropped in
// silence. A screenshot the student can see is missing from their own card; a grade typed as
// "eighty" looks saved unless the page says otherwise, so the grade is the one that has to be
// said out loud when both go wrong in one save.
$GLOBALS['ceiling'] = array();
$GLOBALS['patched'] = array();

$_POST = array(
	'student' => $SID,
	'report'  => array(
		key_of( 'Hours' )   => 'eighty',
		key_of( $COL_TOOL ) => 'WordPress Studio',
	),
);
post_images( array( $COL_LOCAL => fake_svg() ) );

ck( 'a rejected grade and a refused screenshot in one save names the grade', ran( 'handle_save' ), 'report-partly' );
ck( 'and the readable answer beside them was still written', patched_cells(), array( $COL_TOOL => 'WordPress Studio' ) );

// The same choice where nothing at all could be read: "nothing was saved" is the truer half of
// the two, because a refused screenshot stored no file either.
$GLOBALS['ceiling'] = array();
$GLOBALS['patched'] = array();

$_POST = array( 'student' => $SID, 'report' => array( key_of( 'Hours' ) => 'eighty' ) );
post_images( array( $COL_LOCAL => fake_svg() ) );

ck( 'and with nothing readable at all it still names the grade', ran( 'handle_save' ), 'report-rejected' );

$_POST = array( 'student' => $SID );
post_images( array() );

echo "\n=== A reader of somebody else's card ===\n";

$GLOBALS['uid']    = 99;
$GLOBALS['manage'] = array( 99 );

$read = body( true, 'manager' );

ck( 'a reader sees the picture', false !== strpos( $read, 'wpcpm-report__image-thumb' ), true );
ck( 'and no way to change it',
    array( false !== strpos( $read, 'type="file"' ), false !== strpos( $read, '>Remove</button>' ) ),
    array( false, false ) );
// The report route draws this view into the Mentor Report Card and the Institution's student page
// after they load, so nothing in it can post, or ask.
ck( 'and no question to ask: the Remove that asks is drawn for an editor only',
    substr_count( $read, 'data-wpcpm-confirm' ), 0 );

echo "\n=== A student on no track saves hours (TRACKS-5) ===\n";

// Paused, Pending graduation and the finished states are on no track, and since TRACKS-5 the
// Student Report Card draws them the 150-hour form's hours box: the box posts the Hours column,
// the save writes it through the same fields() read, and the box reads it back. Checked here
// rather than in bin/test-student-modules.php, whose report form is a stand-in: this is the suite
// that saves a report through the real handler and reads what reached Airtable.
$GLOBALS['uid']     = $SID;
$GLOBALS['manage']  = array();
$GLOBALS['patched'] = array();
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => 'Paused' ) );
set_transient( 'wpcpm_report_' . md5( $REC ), array() );

$hours_box = function () use ( $SID ) {
	ob_start();
	WPCPM_Student_Report_Form::render_hours( new WP_User( $SID ), WPCPM_Students_Sync::get_program( $SID ) );

	return (string) ob_get_clean();
};

ck( 'a student on no track is drawn the hours box, posting the Hours column, empty',
    1 === preg_match( '/<input type="number" id="wpcpm-report-' . key_of( 'Hours' ) . '" name="report\[' . key_of( 'Hours' ) . '\]" value=""/', $hours_box() ), true );

post_images( array() );
$_POST = array( 'student' => $SID, 'report' => array( key_of( 'Hours' ) => '42' ) );

ck( 'the save writes Hours to their record and nothing else, and clears the copy it saved over',
    array( ran( 'handle_save' ), patched_cells(), get_transient( 'wpcpm_report_' . md5( $REC ) ) ),
    array( 'report-saved', array( 'Hours' => 42 ), false ) );

// What the base holds now, put where values() reads first.
set_transient( 'wpcpm_report_' . md5( $REC ), array( 'Hours' => 42 ) );

ck( 'and the box reads the saved value back',
    1 === preg_match( '/name="report\[' . key_of( 'Hours' ) . '\]" value="42"/', $hours_box() ), true );

echo "\n=== A student waiting to graduate keeps their own track's form ===\n";

// Pending graduation is on no track, so read off the status alone the form fell back to the 150-hour
// track's questions the day a student finished the work, and the answers they gave under their own
// track's columns went out of sight. The account remembers the track the students sync last saw
// (`WPCPM_Students_Sync::META_COURSE`), and the form, the save and the hours box all read it.

/**
 * Whether a rendered form draws a question: by the id its control carries, or for the team tiles,
 * which are a group of checkboxes with no one control to give an id to, by the name they post under.
 *
 * @param string $html The form.
 * @param string $name Airtable field name.
 * @return bool
 */
function asks( $html, $name ) {
	return false !== strpos( $html, 'id="wpcpm-report-' . key_of( $name ) . '"' )
		|| false !== strpos( $html, 'name="report[' . key_of( $name ) . '][]"' );
}

$GLOBALS['uid']     = $SID;
$GLOBALS['manage']  = array();
$GLOBALS['patched'] = array();
$PATCH              = 'Patch Testing: Trac ticket comments';
$FINAL              = 'Final Contribution Project Report';
$dev_only           = array_values( array_diff( array_keys( WPCPM_Student_Report_Form::fields( 'dev' ) ), array_keys( WPCPM_Student_Report_Form::fields( '150h' ) ) ) );
$long_only          = array_values( array_diff( array_keys( WPCPM_Student_Report_Form::fields( '150h' ) ), array_keys( WPCPM_Student_Report_Form::fields( '50h' ) ) ) );

// A Developer Track student, moved to Pending graduation, with an answer only their track asks.
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_PENDING ) );
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, WPCPM_Program::STATUS_DEV );
set_transient( 'wpcpm_report_' . md5( $REC ), array( $PATCH => 'Tested a patch on ticket 12345.', 'Hours' => 30 ) );
post_images( array() );

$dev_form = body();

ck( 'a pending Developer Track student is asked every question their track asks',
    count( array_filter( $dev_only, static function ( $name ) use ( $dev_form ) { return asks( $dev_form, $name ); } ) ), count( $dev_only ) );
ck( 'with the answer they saved under it still in the box', false !== strpos( $dev_form, 'Tested a patch on ticket 12345.' ), true );

$_POST = array( 'student' => $SID, 'report' => array( key_of( $PATCH ) => 'Tested two patches.' ) );

ck( 'and saving it writes their own track\'s column', array( ran( 'handle_save' ), patched_cells() ), array( 'report-saved', array( $PATCH => 'Tested two patches.' ) ) );

set_transient( 'wpcpm_report_' . md5( $REC ), array( $PATCH => 'Tested two patches.', 'Hours' => 30 ) );

ck( 'and their hours box still reads the hours they logged',
    1 === preg_match( '/name="report\[' . key_of( 'Hours' ) . '\]" value="30"/', $hours_box() ), true );

// A 50-hour student, the same: their eleven questions, the final project report among them, and none
// of the questions only the 150-hour course asks.
$GLOBALS['patched'] = array();
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, WPCPM_Program::STATUS_50H );
set_transient( 'wpcpm_report_' . md5( $REC ), array( $FINAL => "My project.\nIt shipped." ) );

$fifty_form = body();
$fifty      = array_diff( array_keys( WPCPM_Student_Report_Form::fields( '50h' ) ), array( 'Hours' ) );

ck( 'the 50-hour form has eleven questions, one of them the hours the box above it asks', count( WPCPM_Student_Report_Form::fields( '50h' ) ), 11 );
ck( 'a pending 50-hour student is asked the other ten, the final project report among them',
    array( count( array_filter( $fifty, static function ( $name ) use ( $fifty_form ) { return asks( $fifty_form, $name ); } ) ), asks( $fifty_form, $FINAL ) ),
    array( 10, true ) );
ck( 'and none of the questions only the 150-hour course asks',
    count( array_filter( $long_only, static function ( $name ) use ( $fifty_form ) { return asks( $fifty_form, $name ); } ) ), 0 );
ck( 'with the final project report they saved in its box', false !== strpos( $fifty_form, 'My project.' ), true );

$_POST = array( 'student' => $SID, 'report' => array( key_of( $FINAL ) => 'My project, finished.' ) );

ck( 'and saving it writes the final project report', array( ran( 'handle_save' ), patched_cells() ), array( 'report-saved', array( $FINAL => 'My project, finished.' ) ) );

// A pending student the site knows no course for reads what every student on no track reads: the
// 150-hour form. So does a paused one, whatever their account remembers.
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, '' );
set_transient( 'wpcpm_report_' . md5( $REC ), array() );

$unknown = body();

ck( 'a pending student with no known course is drawn the 150-hour form, as before',
    array( asks( $unknown, $long_only[0] ), asks( $unknown, $FINAL ) ), array( true, false ) );

update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => 'Paused' ) );
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, WPCPM_Program::STATUS_DEV );

ck( 'and a paused student is drawn it too, whatever their account remembers', asks( body(), $dev_only[0] ), false );

echo "\n=== A question filled in by the program is never written by the card (1.123.46) ===\n";

// The certificate code of three live tracks is a line of text an Airtable automation fills in, and
// the card drew it as a box like any other. A save posts every box on the form, so a page drawn
// before the code arrived, or inside the five-minute cache after it did, sent the code cell empty
// and wiped it; a typed or cleared box was saved as it was; and a hand-made request could set it
// to anything (the test of 28 October 2026, cases a to g). A question flagged `read_only` is drawn
// as a row the student reads and copies, with no control and so nothing posted, and the save skips
// it before it looks at what was posted. Asked here, through the real save, of a form shaped like
// those tracks', compiled from a definition the way a publish compiles one.

/**
 * What a browser sends when the report form in this markup is submitted.
 *
 * Every named control that is not disabled, in document order: a box's value, a text area's text,
 * a select's chosen option, a checkbox or radio only when ticked, and no file input or button.
 * Built into a query string and parsed the way PHP parses a post, so a name sent twice keeps the
 * last value and `report[key][]` arrives as a list, as on the live site.
 *
 * @param string $html The rendered card.
 * @return array What `$_POST` would hold.
 */
function submitted( $html ) {
	$doc = new DOMDocument();

	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();

	$xpath = new DOMXPath( $doc );
	$form  = $xpath->query( '//form[contains(concat(" ", normalize-space(@class), " "), " wpcpm-report ")]' )->item( 0 );
	$pairs = array();

	if ( ! $form instanceof DOMElement ) {
		return array();
	}

	foreach ( $xpath->query( './/input|.//textarea|.//select', $form ) as $control ) {
		$name = $control->getAttribute( 'name' );

		if ( '' === $name || $control->hasAttribute( 'disabled' ) ) {
			continue;
		}

		$tag = strtolower( $control->nodeName );

		if ( 'input' === $tag ) {
			$type = strtolower( '' !== $control->getAttribute( 'type' ) ? $control->getAttribute( 'type' ) : 'text' );

			if ( in_array( $type, array( 'file', 'submit', 'button', 'reset', 'image' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $control->hasAttribute( 'checked' ) ) ) {
				continue;
			}

			$value = $control->getAttribute( 'value' );
		} elseif ( 'textarea' === $tag ) {
			$value = $control->textContent;
		} else {
			$value = '';

			foreach ( $xpath->query( './/option', $control ) as $index => $option ) {
				if ( 0 === $index || $option->hasAttribute( 'selected' ) ) {
					$value = $option->getAttribute( 'value' );
				}
			}
		}

		$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
	}

	parse_str( implode( '&', $pairs ), $post );

	return $post;
}

/**
 * What the record holds after the save's PATCH: the cells it named merged over what was there, an
 * empty value clearing its cell, as Airtable merges a PATCH.
 *
 * @param array $before The record's cells before the save.
 * @return array
 */
function record_after( array $before ) {
	foreach ( patched_cells() as $column => $value ) {
		if ( null === $value || '' === $value || array() === $value ) {
			unset( $before[ $column ] );
		} else {
			$before[ $column ] = $value;
		}
	}

	return $before;
}

$CODE      = 'Certificate code (Foundations Track)';
$CODE_KEY  = key_of( $CODE );
$CLOSING   = 'Closing post URL';
$code_spec = array( 'label' => 'When visible, copy and paste this number in the course Final Lesson Quiz', 'type' => 'text', 'group' => 'wrapup', 'help' => 'Please, do not modify this field by yourself.', 'airtable_type' => 'singleLineText' );

/**
 * Plant the 150-hour track's compiled form as a Foundations-shaped track of six questions, the code
 * question flagged or not, the way publishing writes a form: normalized, then compiled.
 *
 * @param bool $flagged Whether the code question carries `read_only`.
 */
function plant_code_track( $flagged ) {
	global $CODE, $CLOSING, $code_spec;

	$definition = WPCPM_Track_Definition::normalize(
		array(
			'schema_version' => 1,
			'status'         => WPCPM_Program::STATUS_150H,
			'key'            => '150h',
			'label'          => 'Foundations Track',
			'hue'            => 'blue',
			'questions'      => array(
				'Hours'                        => array( 'label' => 'Hours contributed', 'type' => 'number', 'step' => '1', 'min' => 0, 'max' => 10000, 'group' => 'hours', 'airtable_type' => 'number' ),
				'Slack Name'                   => array( 'label' => 'Your Slack name', 'type' => 'text', 'group' => 'onboarding', 'maxlength' => 100, 'airtable_type' => 'singleLineText' ),
				'WordPress Profile'            => array( 'label' => 'Your WordPress.org profile', 'type' => 'url', 'group' => 'onboarding', 'airtable_type' => 'url' ),
				'Contribution Project Summary' => array( 'label' => 'What you worked on', 'type' => 'textarea', 'group' => 'project', 'airtable_type' => 'multilineText' ),
				'Personal Website URL'         => array( 'label' => 'Your website', 'type' => 'url', 'group' => 'wrapup', 'airtable_type' => 'url' ),
				$CLOSING                       => array( 'label' => 'Your closing post', 'type' => 'url', 'group' => 'wrapup', 'airtable_type' => 'url' ),
				$CODE                          => $code_spec + array( 'read_only' => (bool) $flagged ),
			),
		)
	);

	$GLOBALS['opts'][ WPCPM_Tracks::OPT_FIELDS_PREFIX . '150h' ] = WPCPM_Track_Definition::compile_fields( $definition );
	WPCPM_Tracks::flush();
}

$GLOBALS['uid']     = $SID;
$GLOBALS['manage']  = array();
$GLOBALS['patched'] = array();
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_150H ) );
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, '' );
post_images( array() );

$answers = array( 'Slack Name' => 'student-one', 'WordPress Profile' => 'https://profiles.wordpress.org/student-one/', 'Contribution Project Summary' => 'Triaged tickets.', 'Personal Website URL' => 'https://example.org/', $CLOSING => 'https://example.org/closing/' );

echo "\n--- the control: the same form, the code question not flagged ---\n";

// What the test of 28 October 2026 found, reproduced through the real save, so the checks below
// are seen to fail for the reason the fix removes and not for one of the harness's own.
plant_code_track( false );
set_transient( 'wpcpm_report_' . md5( $REC ), $answers );
$stale_unflagged = body();
$GLOBALS['patched'] = array();
$_POST              = submitted( $stale_unflagged );
$_POST['student']   = $SID;

ck( 'unflagged, the code is a box like any other, and a page drawn before the code arrived sends its cell empty, so the save wipes the code',
    array( false !== strpos( $stale_unflagged, 'name="report[' . $CODE_KEY . ']"' ), ran( 'handle_save' ), array_key_exists( $CODE, patched_cells() ) ? patched_cells()[ $CODE ] : 'not sent', record_after( $answers + array( $CODE => '7421' ) ) ),
    array( true, 'report-saved', '', $answers ) );

echo "\n--- the card ---\n";

plant_code_track( true );
set_transient( 'wpcpm_report_' . md5( $REC ), $answers );
$stale = body();

// The row is the plugin's read-only drawing, a reader's label and value, with the help under it.
ck( 'a page drawn before the code arrived shows the question\'s words and its help, and no box at all: no control carries its id or its name',
    array(
        false !== strpos( $stale, '<p class="wpcpm-field wpcpm-field--read wpcpm-field--by-program wpcpm-field--text" id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__hint">Please, do not modify this field by yourself.</span></p>' ),
        substr_count( $stale, 'report[' . $CODE_KEY . ']' ),
        1 === preg_match( '/<(input|textarea|select)[^>]*id="wpcpm-report-' . $CODE_KEY . '"/', $stale ),
        array_key_exists( $CODE_KEY, isset( submitted( $stale )['report'] ) ? submitted( $stale )['report'] : array() ),
    ),
    array( true, 0, false, false ) );
ck( 'and nothing standing in for an answer: no "Not filled in", which would read as something the student left undone',
    false !== strpos( $stale, 'Not filled in' ), false );
ck( 'while every other question is the box it was, still posted',
    array_keys( submitted( $stale )['report'] ),
    array( key_of( 'Slack Name' ), key_of( 'WordPress Profile' ), key_of( 'Contribution Project Summary' ), key_of( 'Personal Website URL' ), key_of( $CLOSING ) ) );

set_transient( 'wpcpm_report_' . md5( $REC ), $answers + array( $CODE => '7421' ) );
$arrived = body();

ck( 'once the code is on record it is shown as text the student can select and copy, between the words and the help',
    false !== strpos( $arrived, '<span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value">7421</span><span class="wpcpm-field__hint">Please, do not modify this field by yourself.</span></p>' ), true );
ck( 'and still with nothing that posts it', substr_count( $arrived, 'report[' . $CODE_KEY . ']' ), 0 );

echo "\n--- the save: the cases of 28 October 2026 ---\n";

/**
 * Save a page as a browser would, with these changes to what it posts, and report the flash, the
 * cells the PATCH named, and the record after it.
 *
 * @param string $html    The page as it was drawn.
 * @param array  $changes Form key => what the student sent instead; null removes the key.
 * @param array  $before  What the record held when the save arrived.
 * @return array
 */
function save_page( $html, array $changes, array $before ) {
	global $SID;

	$GLOBALS['patched'] = array();
	$_POST              = submitted( $html );
	$_POST['student']   = $SID;

	foreach ( $changes as $key => $value ) {
		if ( null === $value ) {
			unset( $_POST['report'][ $key ] );
		} else {
			$_POST['report'][ $key ] = $value;
		}
	}

	$flash = ran( 'handle_save' );

	return array( $flash, array_keys( patched_cells() ), array() === $GLOBALS['patched'] ? $before : record_after( $before ) );
}

$every   = array( 'Slack Name', 'WordPress Profile', 'Contribution Project Summary', 'Personal Website URL', $CLOSING );
$on_base = $answers + array( $CODE => '7421' );

ck( 'c: the stale page, the code arrived since and the student changed another answer: the other answers are saved and the code is not sent, so it stays',
    save_page( $stale, array( key_of( $CLOSING ) => 'https://example.org/closing-2/' ), $on_base ),
    array( 'report-saved', $every, array_merge( $on_base, array( $CLOSING => 'https://example.org/closing-2/' ) ) ) );
ck( 'c2: a fresh page drawn from the cache before it knew the code is the same page, and the same save',
    save_page( body(), array(), $on_base )[1], $every );

set_transient( 'wpcpm_report_' . md5( $REC ), $answers );
ck( 'a: a code typed into a hand-made copy of the form is not saved, and every other answer is',
    save_page( $stale, array( $CODE_KEY => '1234-typed' ), $on_base ),
    array( 'report-saved', $every, $on_base ) );
ck( 'b: a cleared code is not saved either: the empty string never reaches the cell',
    save_page( $arrived, array( $CODE_KEY => '' ), $on_base ),
    array( 'report-saved', $every, $on_base ) );

set_transient( 'wpcpm_report_' . md5( $REC ), $answers + array( $CODE => '1111' ) );
$old_page = body();
ck( 'd: a page holding an old code, saved after the code changed, leaves the new one: the old one is not posted, and posted by hand it is not sent',
    array( save_page( $old_page, array(), $answers + array( $CODE => '2222' ) ), save_page( $old_page, array( $CODE_KEY => '1111' ), $answers + array( $CODE => '2222' ) ) ),
    array( array( 'report-saved', $every, $answers + array( $CODE => '2222' ) ), array( 'report-saved', $every, $answers + array( $CODE => '2222' ) ) ) );

$GLOBALS['patched'] = array();
$_POST              = array( 'student' => $SID, 'report' => array( $CODE_KEY => 'anything-at-all' ) );
ck( 'g: a hand-made request naming the code alone is ignored: nothing to save, and no request to Airtable at all',
    array( ran( 'handle_save' ), $GLOBALS['patched'] ), array( 'report-nothing', array() ) );

echo "\n--- an Administrator on the student's card, and a reader ---\n";

// An Administrator may fill in a student's report from the student's own card (`user_can_edit()`):
// the same page, the same save, and so the same five-minute cache and the same stale tab. The flag
// holds for them too; the program's own writer of the code is the Airtable automation.
$GLOBALS['uid']    = 99;
$GLOBALS['manage'] = array( 99 );
set_transient( 'wpcpm_report_' . md5( $REC ), $answers );
$on_behalf = body();

ck( 'an Administrator on the student\'s card is drawn the same row, with nothing that posts it, and a code they send is not saved',
    array( substr_count( $on_behalf, 'report[' . $CODE_KEY . ']' ), false !== strpos( $on_behalf, 'wpcpm-field--by-program' ), save_page( $on_behalf, array( $CODE_KEY => '9999' ), $on_base )[1] ),
    array( 0, true, $every ) );

set_transient( 'wpcpm_report_' . md5( $REC ), $answers + array( $CODE => '7421' ) );
$reading = body( true, 'manager' );
set_transient( 'wpcpm_report_' . md5( $REC ), $answers );
$reading_empty = body( true, 'manager' );

ck( 'a reader of the card, an Administrator from a mentor\'s page or the student\'s mentor, reads it as every other answer, as before',
    array(
        false !== strpos( $reading, '<p class="wpcpm-field wpcpm-field--read wpcpm-field--text" id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value">7421</span></p>' ),
        false !== strpos( $reading_empty, 'id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value wpcpm-field__value--empty">Not filled in</span></p>' ),
    ),
    array( true, true ) );

$GLOBALS['uid']    = $SID;
$GLOBALS['manage'] = array();

// The four original tracks' forms back, for whatever follows.
wpcpm_seed_compiled_options( $GLOBALS['opts'] );
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => 'Paused' ) );
update_user_meta( $SID, WPCPM_Students_Sync::META_COURSE, WPCPM_Program::STATUS_DEV );
set_transient( 'wpcpm_report_' . md5( $REC ), array() );
$_POST = array();

echo "\n=== The decisions are written down where they were made ===\n";

$source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php' );

// Two decisions a later reader would otherwise undo: the file is public because that is the only
// way Airtable can fetch it, and the base's own URLs are never linked because they expire.
ck( 'the public URL is explained where it is written',
    array(
        false !== stripos( $source, 'Airtable fetches' ),
        false !== stripos( $source, 'expire' ),
    ),
    array( true, true ) );

// The question is translatable and escaped for an attribute; the suite's esc_attr__() cannot tell the
// two escapers apart, so the source is read.
ck( 'the Remove question is read through esc_attr__() in the plugin\'s text domain, with no placeholder to explain',
    false !== strpos( $source, "esc_attr__( 'Remove this screenshot? It goes from this site and from the program records. You can upload another one afterward.', 'wpcredits-program-manager' )" ), true );

// The user meta has to go when the plugin does; a stray row per student otherwise outlives it.
ck( 'the screenshot map is removed on uninstall',
    false !== strpos( (string) file_get_contents( __DIR__ . '/../uninstall.php' ), 'WPCPM_Student_Report_Form::META_IMAGES' ), true );

echo "\n=== Remove while the record is frozen for the move (People R2) ===\n";

require_once __DIR__ . '/../includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once __DIR__ . '/../includes/modules/class-wpcpm-people-freeze.php';
}

// A student on the design track with one screenshot the site stored, as the Remove checks above have one.
update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN ) );
$frozen_file                            = 9001;
$GLOBALS['attachments'][ $frozen_file ] = array( 'post_title' => 'A screenshot of your local site', 'file' => 'frozen.png' );
update_user_meta( $SID, WPCPM_Student_Report_Form::META_IMAGES, array( $COL_LOCAL => $frozen_file ) );

$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$GLOBALS['patched']                     = array();
$GLOBALS['deleted']                     = array();
$_POST                                  = array( 'student' => $SID, 'field' => key_of( $COL_LOCAL ) );
ck( 'frozen, Remove lands on report-image-frozen, asks Airtable nothing, deletes no file, and the map still names it',
    array( ran( 'handle_image_remove' ), $GLOBALS['patched'], $GLOBALS['deleted'], WPCPM_Student_Report_Form::images( $SID )[ $COL_LOCAL ] ?? null ),
    array( 'report-image-frozen', array(), array(), $frozen_file ) );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'not frozen again, Remove takes it off as before', ran( 'handle_image_remove' ), 'report-image-removed' );
$_POST = array( 'student' => $SID );

echo "\n=== With the record's setting off, an upload and a Remove write the account's map as before (People R2) ===\n";

/**
 * A new request: what the flash read in the last one is forgotten, as it is between two pages.
 */
function img_new_request() {
	$memo = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$memo->setAccessible( true );
	}
	$memo->setValue( null, array() );
}

/**
 * A value with every time of this run read as `T`, so two recordings of one run compare.
 *
 * @param mixed $value A value.
 * @return mixed
 */
function img_timeless( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'img_timeless', $value );
	}

	return is_int( $value ) && $value > 1700000000 && $value <= time() + 5 ? 'T' : $value;
}

/**
 * One upload and one Remove on the card of student 7, from a clean slate whose attachment IDs and file names are the
 * same at every call: every user meta write, every PATCH sent to Airtable, every attachment deleted, and each flash.
 *
 * @return array
 */
function img_off_recording() {
	global $SID, $REC, $COL_LOCAL;

	foreach ( (array) glob( wp_upload_dir()['path'] . '/*' ) as $file ) {
		if ( is_string( $file ) && is_file( $file ) ) {
			unlink( $file );
		}
	}

	img_new_request();
	$GLOBALS['attachments'] = array();
	$GLOBALS['next_id']     = 7000;
	$GLOBALS['ceiling']     = array();
	$GLOBALS['patched']     = array();
	$GLOBALS['deleted']     = array();
	$GLOBALS['uid']         = $SID;
	$GLOBALS['manage']      = array();
	$GLOBALS['record']      = $REC;
	delete_user_meta( $SID, WPCPM_Student_Report_Form::META_IMAGES );
	delete_user_meta( $SID, WPCPM_Flash::META );
	update_user_meta( $SID, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_DESIGN, 'report_files' => array( $COL_LOCAL => 1 ) ) );

	$GLOBALS['meta_log'] = array();
	$_POST               = array( 'student' => $SID );
	post_images( array( $COL_LOCAL => png( 900, 600 ) ) );
	$saved = ran( 'handle_save' );

	post_images( array() );
	$_POST   = array( 'student' => $SID, 'field' => key_of( $COL_LOCAL ) );
	$removed = ran( 'handle_image_remove' );

	$out = array( $saved, $removed, img_timeless( $GLOBALS['meta_log'] ), $GLOBALS['patched'], $GLOBALS['deleted'] );

	unset( $GLOBALS['meta_log'] );
	$_POST = array( 'student' => $SID );

	return $out;
}

$img_off = img_off_recording();
ck( 'off: an upload is one PATCH and the account\'s map, a Remove one PATCH emptying the cell, the file deleted, the map emptied and the count forgotten',
	array( $img_off[0], $img_off[1], array_column( $img_off[2], 1 ), count( $img_off[3] ), $img_off[4], $img_off[2][0][2] ?? null, $img_off[2][5][2] ?? null ),
	array( 'report-saved', 'report-image-removed', array( '_wpcpm_report_images', 'wpcpm_last_report_save', 'wpcpm_flash', 'wpcpm_flash', 'wpcpm_student_program', '_wpcpm_report_images', 'wpcpm_flash', 'wpcpm_flash' ), 2, array( 7000 ), array( $COL_LOCAL => 7000 ), array() ) );
// Taken on the card as it stood before the site kept the record, and pinned: write for write and request for request.
ck( 'off: the recording of an upload and a Remove is the one taken before the record could be kept on the site',
	sha1( serialize( $img_off ) ), '308fa240160b36a9d4cdcb8a3ebc5b9fe112363b' );

echo "\n=== The site's own record: the stores and the reader, loaded (People R2) ===\n";

/*
 * From here the enrollments' store, the keys, the reader, the history and the certificate codes are the real classes,
 * on the post stand-ins below, the person's lock the real `WPCPM_Lock` on the options table. The Airtable client is the
 * recording stand-in above: in site mode a check expects it asked nothing.
 */

class WP_Post {
	public $ID           = 0;
	public $post_type    = '';
	public $post_status  = 'publish';
	public $post_title   = '';
	public $post_name    = '';
	public $post_content = '';
	public $post_author  = '0';
}

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

/** A scalar as post meta gives it back: a string, false and null empty; an array as it is. */
function img_as_meta( $value ) {
	if ( is_array( $value ) ) {
		return $value;
	}
	if ( is_bool( $value ) ) {
		return $value ? '1' : '';
	}
	return null === $value ? '' : (string) $value;
}

// A post, or an attachment of the stand-in Media Library as a post: its type, status and author.
function get_post( $id = null ) {
	if ( is_object( $id ) ) {
		return $id;
	}
	if ( isset( $GLOBALS['posts'][ (int) $id ] ) ) {
		return $GLOBALS['posts'][ (int) $id ];
	}
	if ( ! isset( $GLOBALS['attachments'][ (int) $id ] ) ) {
		return null;
	}
	$attachment              = $GLOBALS['attachments'][ (int) $id ];
	$post                    = new WP_Post();
	$post->ID                = (int) $id;
	$post->post_type         = 'attachment';
	$post->post_status       = (string) ( $attachment['post_status'] ?? 'inherit' );
	$post->post_author       = (string) (int) ( $attachment['post_author'] ?? 0 );
	return $post;
}
function get_post_meta( $id, $k = '', $single = false ) { if ( '' === $k ) { return wpcpm_test_all_meta( $id ); } $rows = $GLOBALS['pmeta'][ (int) $id ][ $k ] ?? array(); return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows; }
/**
 * The query, as far as the record's readers ask it: by type, status, author or `author__in`, and one meta pair or a
 * meta key that exists, in post ID order, IDs when asked.
 */
function get_posts( $a = array() ) {
	$out = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $a['post_type'] ) && ! in_array( $post->post_type, (array) $a['post_type'], true ) ) {
			continue;
		}
		if ( isset( $a['post_status'] ) && 'any' !== $a['post_status'] && ! in_array( $post->post_status, (array) $a['post_status'], true ) ) {
			continue;
		}
		if ( isset( $a['author'] ) && (int) $post->post_author !== (int) $a['author'] ) {
			continue;
		}
		if ( isset( $a['author__in'] ) && ! in_array( (int) $post->post_author, array_map( 'intval', (array) $a['author__in'] ), true ) ) {
			continue;
		}
		if ( isset( $a['meta_key'] ) ) {
			$rows = $GLOBALS['pmeta'][ $post->ID ][ $a['meta_key'] ] ?? array();
			if ( array() === $rows || ( isset( $a['meta_value'] ) && ! in_array( strtolower( (string) $a['meta_value'] ), array_map( static function ( $r ) { return is_scalar( $r ) ? strtolower( (string) $r ) : ''; }, $rows ), true ) ) ) {
				continue;
			}
		}
		$out[] = $post;
	}
	usort( $out, static function ( $x, $y ) { return $x->ID - $y->ID; } );
	return 'ids' === ( $a['fields'] ?? '' ) ? array_map( static function ( $p ) { return $p->ID; }, $out ) : $out;
}
function do_action( $hook, ...$args ) { $GLOBALS['fired'][] = $hook; }
function register_post_type( $type, $args = array() ) {}
function register_post_status( $status, $args = array() ) {}
function update_meta_cache( $type, $ids ) {}
function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
function wp_cache_get_last_changed( $group ) { return '0.1'; }
function wp_cache_supports( $feature ) { return false; }
// The request's copy of an option: a mode another request turned off shows once the copy is let go.
function wp_cache_delete( $key, $group = '' ) { if ( WPCPM_Settings::OPT_NAME === $key && isset( $GLOBALS['settings_now'] ) ) { $GLOBALS['settings'] = $GLOBALS['settings_now'] + $GLOBALS['settings']; } return true; }
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) { return false; }
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { return true; }
function wp_cache_flush_runtime() { return false; }
function add_option( $k, $v = '', $d = '', $a = 'yes' ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 800 ) + 1;
	$post                     = new WP_Post();
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_name', 'post_content' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$post->$field = (string) $postarr[ $field ];
		}
	}
	$post->ID          = $GLOBALS['posts_next_id'];
	$post->post_author = (string) (int) ( $postarr['post_author'] ?? 0 );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$id = (int) ( $postarr['ID'] ?? 0 );
	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'no post' ) : 0;
	}
	foreach ( array( 'post_title', 'post_status', 'post_name', 'post_author' ) as $field ) {
		if ( isset( $postarr[ $field ] ) ) {
			$GLOBALS['posts'][ $id ]->$field = (string) $postarr[ $field ];
		}
	}
	return $id;
}
function update_post_meta( $id, $key, $value ) {
	// A write the database refuses, for the key a check names.
	if ( ( $GLOBALS['meta_refuses'] ?? '' ) === $key ) {
		return false;
	}
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	$set  = array_fill( 0, max( 1, count( $rows ) ), img_as_meta( $value ) );
	if ( serialize( $rows ) === serialize( $set ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = $set;
	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	if ( $unique && ! empty( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
		return false;
	}
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = img_as_meta( $value );
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) {
	$had = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );
	return $had;
}
function get_post_time( $format, $gmt = false, $post = null, $translate = false ) { return time(); }
function get_userdata( $id ) { return (int) $id > 0 ? new WP_User( (int) $id ) : false; }
function get_users( $a = array() ) { return array(); }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function sanitize_html_class( $class ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class ); }
// The path WordPress keeps for an attachment's file: the fill names a copied screenshot by its base name.
function get_attached_file( $id ) { return isset( $GLOBALS['attachments'][ (int) $id ] ) ? (string) $GLOBALS['attachments'][ (int) $id ]['file'] : false; }

require_once __DIR__ . '/stubs/options-lock-wpdb.php';
/**
 * The lock's wpdb, and the one question the screenshots ask the database: the stored `files` of every enrollment that
 * hold a text. `$files_fail` makes it fail, as a lost connection does.
 */
class Img_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $postmeta   = 'wp_postmeta';
	public $files_fail = false;
	/** @var bool Whether the rows counted do not come back, as a drop-in that answers badly can leave it. */
	public $files_short = false;
	/** @var callable|null Another request, played once right after the next answer. */
	public $after_files = null;
	private $column     = array();

	/** @var callable|null Another request, played once in the moment before the next lock is taken. */
	public $before_lock = null;
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
	public function query( $sql ) {
		if ( 1 !== preg_match( "/^SELECT meta_value FROM wp_postmeta WHERE meta_key = '([a-z_]+)' AND LOWER\( meta_value \) LIKE '%([a-z]+\/)%'$/", (string) $sql, $m ) ) {
			if ( null !== $this->before_lock && 0 === strpos( (string) $sql, 'INSERT IGNORE' ) ) {
				$run               = $this->before_lock;
				$this->before_lock = null;
				$run();
			}
			return parent::query( $sql );
		}
		if ( $this->files_fail ) {
			return false;
		}
		$this->column = array();
		foreach ( $GLOBALS['pmeta'] as $meta ) {
			foreach ( $meta[ $m[1] ] ?? array() as $value ) {
				if ( false !== stripos( serialize( $value ), $m[2] ) ) {
					$this->column[] = serialize( $value );
				}
			}
		}
		$count = count( $this->column );
		if ( $this->files_short ) {
			$this->column = array();
		}
		if ( null !== $this->after_files ) {
			$run               = $this->after_files;
			$this->after_files = null;
			$run();
		}
		return $count;
	}
	public function get_col( $sql = null ) { return $this->column; }
}
$GLOBALS['wpdb'] = new Img_Wpdb();
foreach ( array( 'includes/class-wpcpm-language.php', 'includes/class-wpcpm-lock.php', 'includes/class-wpcpm-secret.php', 'includes/class-wpcpm-private-files.php', 'includes/class-wpcpm-dashboard-card.php', 'includes/modules/class-wpcpm-people-keys.php', 'includes/modules/class-wpcpm-enrollment-states.php', 'includes/modules/class-wpcpm-enrollments.php', 'includes/modules/class-wpcpm-mentor-records.php', 'includes/modules/class-wpcpm-institution-audit.php', 'includes/modules/class-wpcpm-people-fill.php', 'includes/modules/class-wpcpm-people.php', 'includes/modules/class-wpcpm-people-files.php', 'includes/modules/class-wpcpm-certificate-codes.php' ) as $img_file ) {
	require_once __DIR__ . '/../' . $img_file;
}

/**
 * An enrollment as the fill leaves it: its fields by name.
 *
 * @param string $key    The key, also the post's title.
 * @param int    $author The account, 0 for none.
 * @param array  $fields Field names of `WPCPM_Enrollments::FIELDS`.
 * @return int The post ID.
 */
function img_enrollment( $key, $author, array $fields ) {
	$GLOBALS['posts_next_id'] = ( $GLOBALS['posts_next_id'] ?? 800 ) + 1;
	$post                     = new WP_Post();
	$post->ID                 = $GLOBALS['posts_next_id'];
	$post->post_type          = WPCPM_Enrollments::POST_TYPE;
	$post->post_status        = 'private';
	$post->post_title         = $key;
	$post->post_author        = (string) (int) $author;
	$GLOBALS['posts'][ $post->ID ] = $post;
	foreach ( array_merge( array( 'key' => $key ), $fields ) as $field => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ WPCPM_Enrollments::FIELDS[ $field ] ] = array( img_as_meta( $value ) );
	}
	return $post->ID;
}

/** The setting that puts the site's record in charge, on or off. */
function img_on_site( $on ) {
	$GLOBALS['settings']['people_on_site'] = (bool) $on;
}

/** An attachment the site holds, by ID: a private screenshot authored by the account. */
function img_attachment( $id, $author, $file ) {
	$GLOBALS['attachments'][ (int) $id ] = array( 'post_title' => 'A screenshot', 'post_status' => 'private', 'post_author' => (int) $author, 'file' => wp_upload_dir()['path'] . '/' . $file );
}

/** One stored screenshot entry, as the fill keeps one in an enrollment's `files`. */
function img_entry( $id, $name, $airtable = '' ) {
	return array( 'airtable' => $airtable, 'attachment' => (int) $id, 'name' => $name );
}

/** The files the private store holds, by their path in it, in order: what is on the disk, whatever a record says. */
function img_stored() {
	$found = array();
	foreach ( array_merge( glob( WPCPM_Private_Files::base() . '2*/*' ), glob( WPCPM_Private_Files::base() . '*/2*/*' ) ) as $file ) {
		$found[] = substr( $file, strlen( WPCPM_Private_Files::base() ) );
	}
	sort( $found );
	return $found;
}

/** The two paths of a private picture's entry, in order, as `img_stored()` lists them. */
function img_paths( $entry ) {
	$paths = WPCPM_Report_Pictures::paths_of( $entry );
	sort( $paths );
	return $paths;
}

/** An enrollment's `files`, as the store reads them. */
function img_files_of( $post_id ) {
	$enrollment = WPCPM_Enrollments::get( $post_id );
	return null === $enrollment ? null : $enrollment['files'];
}

/** Every post meta row of one post, serialized: a post compared byte for byte. */
function img_post_bytes( $post_id ) {
	return serialize( $GLOBALS['pmeta'][ (int) $post_id ] ?? array() ) . serialize( $GLOBALS['posts'][ (int) $post_id ] ?? null );
}

/** The history rows about one enrollment: kind, ground, actor and data, oldest first. */
function img_rows( $key ) {
	$rows = array();
	foreach ( $GLOBALS['posts'] as $post ) {
		$meta = $GLOBALS['pmeta'][ $post->ID ] ?? array();
		if ( WPCPM_Institution_Audit::POST_TYPE !== $post->post_type || ( $meta[ WPCPM_Institution_Audit::META_ENROLLMENT ][0] ?? '' ) !== $key ) {
			continue;
		}
		$rows[] = array(
			'kind'    => $meta[ WPCPM_Institution_Audit::META_KIND ][0] ?? '',
			'ground'  => $meta[ WPCPM_Institution_Audit::META_GROUND ][0] ?? '',
			'actor'   => (int) ( $meta[ WPCPM_Institution_Audit::META_ACTOR ][0] ?? -1 ),
			'data'    => $meta[ WPCPM_Institution_Audit::META_DATA ][0] ?? array(),
			'message' => $post->post_content,
		);
	}
	return $rows;
}

/**
 * Post the card's form or its Remove as an account, on a new request, and report the flash it left.
 *
 * @param string $method `handle_save` or `handle_image_remove`.
 * @param int    $sid    The student whose card it is.
 * @param array  $post   What is posted beside the student.
 * @param array  $files  Screenshots, column => path.
 * @param int    $as     Who posts it: the student when 0.
 * @return string
 */
function img_post( $method, $sid, array $post, array $files = array(), $as = 0 ) {
	img_new_request();
	$GLOBALS['uid']     = $as ? $as : $sid;
	$GLOBALS['patched'] = array();
	$GLOBALS['deleted'] = array();
	delete_user_meta( $GLOBALS['uid'], WPCPM_Flash::META );
	$_POST = array_merge( $post, array( 'student' => $sid ) );
	post_images( $files );
	$flash = ran( $method );
	post_images( array() );
	$_POST = array();
	return $flash;
}

/**
 * A student's report form as a new request draws it, in full (the disclosure and its message), for an account.
 *
 * @param int    $sid       The student.
 * @param int    $as        Who reads it.
 * @param bool   $read_only Drawn as a record rather than a form.
 * @param string $audience  Who is reading.
 * @return string
 */
function img_card( $sid, $as, $read_only = false, $audience = 'own' ) {
	img_new_request();
	$GLOBALS['uid'] = $as;
	$method         = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'render_body' );
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}
	ob_start();
	if ( $read_only ) {
		$method->invoke( null, new WP_User( $sid ), WPCPM_Students_Sync::get_program( $sid ), true, $audience );
	} else {
		WPCPM_Student_Report_Form::render( new WP_User( $sid ), WPCPM_Students_Sync::get_program( $sid ) );
	}
	return (string) ob_get_clean();
}

/** The image control of one question, as drawn. */
function img_control( $html, $column ) {
	$at = strpos( $html, 'id="wpcpm-report-' . key_of( $column ) . '"' );
	if ( false === $at ) {
		return '';
	}
	$start = strrpos( substr( $html, 0, $at ), '<span class="wpcpm-report__image">' );
	$rest  = substr( $html, false === $start ? $at : $start );
	return substr( $rest, 0, (int) strpos( $rest, '</div>' ) );
}

$PA      = 61;
$PA_KEY  = 'enrABCDEFGHIJKLMN';
$PA_OLD  = 'enrOLDERTRACK0001';
$PB      = 64;
$PB_KEY  = 'enrOTHERACCOUNT01';
$ADMIN   = 99;
$MENTOR  = 70;
$PA_NAME = "P\u{0103}dure \u{00CE}nalt\u{0103}";

// Student A of a school on the Designer Track: an earlier enrollment left, holding a copy of an Airtable file, and the
// one the card draws, holding a picture the card stored, each for the same question. A second account holds one of its
// own.
$PA_OLD_POST = img_enrollment( $PA_OLD, $PA, array( 'name' => $PA_NAME, 'email' => 'padure.inalta@example.edu', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'dropped_out', 'current' => '', 'start' => '2026-02-01', 'files' => array( $COL_LOCAL => array( img_entry( 501, 'older-local-shot.png', 'attOLDERLOCAL0001' ) ) ) ) );
$PA_POST     = img_enrollment( $PA_KEY, $PA, array( 'name' => $PA_NAME, 'email' => 'padure.inalta@example.edu', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'hours' => '12', 'files' => array( $COL_LOCAL => array( img_entry( 502, 'drawn-local-shot.png' ) ) ) ) );
$PB_POST     = img_enrollment( $PB_KEY, $PB, array( 'name' => 'Student B', 'email' => 'student.b@example.org', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'files' => array( $COL_LOCAL => array( img_entry( 504, 'other-account-shot.png' ) ) ) ) );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );
update_user_meta( $PB, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PB_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );

img_on_site( false );
ck( 'off, with the record and the reader loaded: images() of a key is the account\'s map, as before', array( WPCPM_Student_Report_Form::images( $PA, $PA_KEY ), WPCPM_Student_Report_Form::images( $PA ) ), array( array(), array() ) );
ck( 'off, with the record and the reader loaded: an upload and a Remove record what they recorded before, write for write',
	sha1( serialize( img_off_recording() ) ), '308fa240160b36a9d4cdcb8a3ebc5b9fe112363b' );

echo "\n=== In site mode the card's screenshots are the drawn enrollment's (People R2) ===\n";

// The recording above starts from a clean slate of attachments and Administrators: the three pictures of the record
// are stored after it, and account 99 is an Administrator from here.
$GLOBALS['manage'] = array( $ADMIN );
img_attachment( 501, $PA, 'older-local-shot.png' );
img_attachment( 502, $PA, 'drawn-local-shot.png' );
img_attachment( 504, $PB, 'other-account-shot.png' );

img_on_site( true );
ck( 'images() of the drawn enrollment, of the account\'s earlier one, of no key (the account\'s map) and of another account\'s enrollment',
	array( WPCPM_Student_Report_Form::images( $PA, $PA_KEY ), WPCPM_Student_Report_Form::images( $PA, ' ' . $PA_OLD . ' ' ), WPCPM_Student_Report_Form::images( $PA ), WPCPM_Student_Report_Form::images( $PA, $PB_KEY ), WPCPM_Student_Report_Form::images( $PA, 'recNOTAKEY' ) ),
	array( array( $COL_LOCAL => 502 ), array( $COL_LOCAL => 501 ), array(), array(), array() ) );

$img_card = img_card( $PA, $PA );
ck( 'the card draws the drawn enrollment\'s picture with Replace and Remove, and nothing of the earlier one\'s',
	array(
		false !== strpos( img_control( $img_card, $COL_LOCAL ), 'src="https://example.test/uploads/drawn-local-shot.png"' ),
		false !== strpos( img_control( $img_card, $COL_LOCAL ), 'value="' . key_of( $COL_LOCAL ) . '">Remove</button>' ),
		false !== strpos( $img_card, 'older-local-shot.png' ),
		false !== strpos( img_control( $img_card, $COL_STYLE ), 'No screenshot yet' ),
	),
	array( true, true, false, true ) );

echo "\n=== An upload goes to the drawn enrollment's files, with its history row and no Airtable request (People R2) ===\n";

$img_map_before = serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) );
$img_old_before = img_post_bytes( $PA_OLD_POST );
$img_rows       = count( img_rows( $PA_KEY ) );
$GLOBALS['meta_log'] = array();
$img_went       = img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
$img_meta       = $GLOBALS['meta_log'];
unset( $GLOBALS['meta_log'] );
$img_files      = img_files_of( $PA_POST );
$img_up         = $img_files[ $COL_STYLE ][0] ?? array();
$img_up_name    = $img_up['name'] ?? 'no name';
$img_new_rows   = array_slice( img_rows( $PA_KEY ), $img_rows );
ck( 'the save lands on report-saved; the picture is the column\'s one entry in the drawn enrollment\'s files, the other column as it was; the Media Library gets nothing',
	array( $img_went, array_keys( $img_files ), $img_files[ $COL_LOCAL ], count( $img_files[ $COL_STYLE ] ), array_keys( $GLOBALS['attachments'] ) ),
	array( 'report-saved', array( $COL_LOCAL, $COL_STYLE ), array( img_entry( 502, 'drawn-local-shot.png' ) ), 1, array( 501, 502, 504 ) ) );
ck( 'the entry names the picture and its small copy in the private store, its type and a name made of the question; the store holds those two files and no other',
	array( array_keys( $img_up ), $img_up['airtable'], $img_up['type'], 0 === strpos( $img_up_name, 'Practical' ) || false !== strpos( $img_up_name, 'screenshot' ), array_keys( $img_up['small'] ), img_stored() === img_paths( $img_up ), count( img_stored() ) ),
	array( array( 'airtable', 'path', 'sha256', 'size', 'type', 'name', 'small' ), '', 'image/png', true, array( 'path', 'sha256', 'size' ), true, 2 ) );
$img_whole = getimagesizefromstring( (string) WPCPM_Private_Files::read( $img_up['path'] ) );
$img_small = getimagesizefromstring( (string) WPCPM_Private_Files::read( $img_up['small']['path'] ) );
ck( 'read back, the picture is 900 by 600 and its copy 600 by 400; on the disk neither is a picture',
	array( array_slice( (array) $img_whole, 0, 2 ), array_slice( (array) $img_small, 0, 2 ), @getimagesize( WPCPM_Private_Files::path( $img_up['path'] ) ), @getimagesize( WPCPM_Private_Files::path( $img_up['small']['path'] ) ) ),
	array( array( 900, 600 ), array( 600, 400 ), false, false ) );
ck( 'the account\'s map is byte for byte as before and never written; the earlier enrollment is byte for byte as before; Airtable is asked nothing; nothing is deleted',
	array( serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) ) === $img_map_before, in_array( WPCPM_Student_Report_Form::META_IMAGES, array_column( $img_meta, 1 ), true ), img_post_bytes( $PA_OLD_POST ) === $img_old_before, $GLOBALS['patched'], $GLOBALS['deleted'] ),
	array( true, false, true, array(), array() ) );
ck( 'one history row, enrollment_changed on the student\'s ground, naming the files and holding no file name',
	array( count( $img_new_rows ), $img_new_rows[0]['kind'] ?? '', $img_new_rows[0]['ground'] ?? '', $img_new_rows[0]['actor'] ?? 0, false !== strpos( serialize( $img_new_rows ), '"files"' ), false !== strpos( serialize( $img_new_rows ), $img_up_name ) ),
	array( 1, 'enrollment_changed', 'student', $PA, true, false ) );
ck( 'the save is the student\'s activity, as a report save is',
	array( isset( $GLOBALS['umeta'][ $PA ]['wpcpm_last_report_save'] ), isset( $GLOBALS['umeta'][ $PA ][ WPCPM_Student_Activity::META_EDITED ] ) ),
	array( true, true ) );
$img_drawn = img_control( img_card( $PA, $PA ), $COL_STYLE );
ck( 'the card draws the new picture through its handler, the small copy as the thumbnail and the whole one as the link, with Replace and Remove; its path is nowhere on the card',
	array(
		false !== strpos( $img_drawn, 'src="' . esc_url( WPCPM_Report_Pictures::address( $PA_KEY, key_of( $COL_STYLE ), true ) ) . '"' ),
		false !== strpos( $img_drawn, 'href="' . esc_url( WPCPM_Report_Pictures::address( $PA_KEY, key_of( $COL_STYLE ) ) ) . '"' ),
		false !== strpos( $img_drawn, 'Replace it by choosing a new file.' ),
		false !== strpos( $img_drawn, '>Remove</button>' ),
		false !== strpos( img_card( $PA, $PA ), basename( $img_up['path'] ) ),
		false !== strpos( img_card( $PA, $PA ), '/uploads/20' ),
	),
	array( true, true, true, true, false, false ) );

echo "\n=== Remove takes the picture off the drawn enrollment only (People R2) ===\n";

$img_old_before = img_post_bytes( $PA_OLD_POST );
$img_pb_before  = img_post_bytes( $PB_POST );
$img_rows       = count( img_rows( $PA_KEY ) );
$img_went       = img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) );
$img_new_rows   = array_slice( img_rows( $PA_KEY ), $img_rows );
ck( 'Remove on the card: report-image-removed, 502 off the drawn enrollment and deleted, 501 and the earlier enrollment untouched, Airtable asked nothing',
	array( $img_went, img_files_of( $PA_POST ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][501] ), img_post_bytes( $PA_OLD_POST ) === $img_old_before, img_post_bytes( $PB_POST ) === $img_pb_before, $GLOBALS['patched'] ),
	array( 'report-image-removed', array( $COL_STYLE => array( $img_up ) ), array( 502 ), true, true, true, array() ) );
ck( 'one history row on the student\'s ground; the account\'s map not written',
	array( count( $img_new_rows ), $img_new_rows[0]['ground'] ?? '', serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) ) === $img_map_before ),
	array( 1, 'student', true ) );
ck( 'Remove again: nothing there, report-image-none, nothing written or deleted',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) ), count( img_rows( $PA_KEY ) ) - $img_rows, $GLOBALS['deleted'] ),
	array( 'report-image-none', 1, array() ) );
ck( 'a field naming no screenshot question of the track: report-image-none',
	img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_TOOL ) ) ), 'report-image-none' );

echo "\n=== A picture something else still names is never deleted (People R2) ===\n";

// The fill copied the account's own screenshot into the enrollment: the account's map names it, for the way back.
img_attachment( 503, $PA, 'account-copy-shot.png' );
update_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, array( $COL_LOCAL => 503 ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 503, 'account-copy-shot.png' ) ), $COL_STYLE => array( $img_up ) ) ), 0, 'system' );
$img_map_before = serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) );
ck( 'an image the account\'s map also names: Remove drops it from the files and keeps the attachment and the map',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) ), array_keys( img_files_of( $PA_POST ) ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][503] ), serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) ) === $img_map_before ),
	array( 'report-image-removed', array( $COL_STYLE ), array(), true, true ) );

// The earlier enrollment's picture, named by the drawn one too.
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 501, 'older-local-shot.png', 'attOLDERLOCAL0001' ) ), $COL_STYLE => array( $img_up ) ) ), 0, 'system' );
$img_old_before = img_post_bytes( $PA_OLD_POST );
ck( 'an image another enrollment of the account names: Remove drops it from the drawn one and keeps the attachment and the other enrollment',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) ), array_keys( img_files_of( $PA_POST ) ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][501] ), img_post_bytes( $PA_OLD_POST ) === $img_old_before ),
	array( 'report-image-removed', array( $COL_STYLE ), array(), true, true ) );

// Replace: the picture of each column replaced; the one nothing names any more is deleted once the patch is taken.
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 501, 'older-local-shot.png', 'attOLDERLOCAL0001' ) ), $COL_STYLE => array( $img_up ) ) ), 0, 'system' );
$img_went  = img_post( 'handle_save', $PA, array(), array( $COL_LOCAL => png( 900, 600 ), $COL_STYLE => png( 900, 600 ) ) );
$img_files = img_files_of( $PA_POST );
ck( 'Replace of two columns: each column holds the new picture alone; the one only this enrollment named is deleted, the earlier enrollment\'s is kept',
	array( $img_went, array_keys( $img_files ), count( $img_files[ $COL_LOCAL ] ), count( $img_files[ $COL_STYLE ] ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][501] ), img_post_bytes( $PA_OLD_POST ) === $img_old_before ),
	array( 'report-saved', array( $COL_LOCAL, $COL_STYLE ), 1, 1, array(), true, true ) );
$img_both = array_merge( img_paths( $img_files[ $COL_LOCAL ][0] ), img_paths( $img_files[ $COL_STYLE ][0] ) );
sort( $img_both );
ck( 'and the store holds the two new pictures with their copies: the replaced one is gone from it, both its files', array( img_stored() === $img_both, array_intersect( img_paths( $img_up ), img_stored() ) ), array( true, array() ) );

// A picture from before, in the Media Library, that the account's map names for the way back.
$img_up = 505;
img_attachment( $img_up, $PA, 'map-style-shot.png' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => $img_files[ $COL_LOCAL ], $COL_STYLE => array( img_entry( $img_up, 'map-style-shot.png' ) ) ) ), 0, 'system' );
WPCPM_Report_Pictures::forget_unnamed( WPCPM_Report_Pictures::paths_of( $img_files[ $COL_STYLE ][0] ) );
update_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, array( $COL_STYLE => $img_up ) );
ck( 'Replace of a picture the account\'s map names: the new one is the column\'s, the old one kept',
	array( img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][ $img_up ] ), WPCPM_Report_Pictures::is_held( img_files_of( $PA_POST )[ $COL_STYLE ][0] ) ),
	array( 'report-saved', array(), true, true ) );
update_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, array() );
$img_map_before = serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) );

echo "\n=== A save or a Remove the record does not take (People R2) ===\n";

$img_lock      = WPCPM_Enrollments::lock_name( $PA );
$img_token     = WPCPM_Lock::take( $img_lock, 30 );
$img_before    = img_post_bytes( $PA_POST );
$img_held      = array_keys( $GLOBALS['attachments'] );
$img_store     = img_stored();
$img_rows      = count( img_rows( $PA_KEY ) );
$img_went      = img_post( 'handle_save', $PA, array( 'report' => array( key_of( $COL_TOOL ) => 'DevKinsta' ) ), array( $COL_STYLE => png( 900, 600 ) ) );
ck( 'the person\'s lock held, an upload: report-site-refused; the enrollment byte for byte; no row; the picture just stored is deleted, since nothing names it; every other picture kept, in the store and in the Media Library',
	array( $img_went, img_post_bytes( $PA_POST ) === $img_before, count( img_rows( $PA_KEY ) ) - $img_rows, $GLOBALS['deleted'], array_keys( $GLOBALS['attachments'] ) === $img_held, img_stored() === $img_store ),
	array( 'report-site-refused', true, 0, array(), true, true ) );
$img_style = img_files_of( $PA_POST )[ $COL_STYLE ][0];
ck( 'the person\'s lock held, a Remove: report-image-kept; the enrollment byte for byte; nothing deleted',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_STYLE ) ) ), img_post_bytes( $PA_POST ) === $img_before, $GLOBALS['deleted'], WPCPM_Report_Pictures::is_held( $img_style ) ),
	array( 'report-image-kept', true, array(), true ) );
WPCPM_Lock::release( $img_lock, $img_token );

echo "\n=== An Administrator on the student's card (People R2) ===\n";

$img_rows = count( img_rows( $PA_KEY ) );
ck( 'an Administrator\'s Remove: the row on the manager\'s ground, the Administrator its actor',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_STYLE ) ), array(), $ADMIN ), array_column( array_slice( img_rows( $PA_KEY ), $img_rows ), 'ground' ), array_column( array_slice( img_rows( $PA_KEY ), $img_rows ), 'actor' ), $GLOBALS['deleted'], array_intersect( img_paths( $img_style ), img_stored() ) ),
	array( 'report-image-removed', array( 'manager' ), array( $ADMIN ), array(), array() ) );
ck( 'and the account\'s map was never written in site mode', serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) ) === $img_map_before, true );

echo "\n=== Frozen, an upload and a Remove each say what is true of them (People R2) ===\n";

$img_typed = array( key_of( $COL_TOOL ) => 'MAAMP' );
$img_style = 506;
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( img_entry( $img_style, 'style.png' ) ) ) ), 0, 'system' );
$GLOBALS['attachments'][ $img_style ] = array( 'post_title' => 'A screenshot', 'post_status' => 'private', 'post_author' => $PA, 'file' => wp_upload_dir()['path'] . '/style.png' );
$GLOBALS['opts']['wpcpm_people_freeze'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$img_sentence  = WPCPM_People_Freeze::sentence( $PA );
$img_card_line = WPCPM_People_Freeze::card_line( $PA );

/**
 * A frozen upload and a frozen Remove on student A's card, with what each leaves and what the form draws after it.
 *
 * @return array
 */
function img_frozen_pair() {
	global $PA, $PA_POST, $COL_STYLE, $img_typed;

	$before   = img_post_bytes( $PA_POST );
	$map      = serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) );
	$held     = array_keys( $GLOBALS['attachments'] );
	$ceiling  = $GLOBALS['ceiling'];
	$card     = img_card( $PA, $PA );
	$upload   = img_post( 'handle_save', $PA, array( 'report' => $img_typed ), array( $COL_STYLE => png( 900, 600 ) ) );
	$kept     = WPCPM_Flash::peek_kept( WPCPM_Student_Report_Form::KEPT_FORM . WPCPM_Student_Report_Form::enrollment_key( $PA ) );
	$kept_off = WPCPM_Flash::peek_kept( WPCPM_Student_Report_Form::KEPT_FORM . 'recDESIGNER000001' );
	$after_up = img_card( $PA, $PA );
	$remove   = img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_STYLE ) ) );
	$after_rm = img_card( $PA, $PA );

	return array(
		'upload'     => $upload,
		'remove'     => $remove,
		'unchanged'  => array( img_post_bytes( $PA_POST ) === $before, serialize( get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ) ) === $map, array_keys( $GLOBALS['attachments'] ) === $held, $GLOBALS['ceiling'] === $ceiling, $GLOBALS['patched'], $GLOBALS['deleted'] ),
		'kept'       => array() !== $kept['values'] ? $kept['values'] : $kept_off['values'],
		'after_up'   => $after_up,
		'after_rm'   => $after_rm,
		'card'       => array( substr_count( $card, 'type="file"' ), substr_count( $card, 'wpcpm-report__remove' ), substr_count( $card, '>Remove</button>' ), substr_count( $card, 'Replace it by choosing a new file.' ), substr_count( $card, 'wpcpm-report__image-thumb' ), substr_count( $card, '<textarea' ) > 0 || substr_count( $card, '<select' ) > 0 ),
	);
}

$img_frozen_on = img_frozen_pair();
ck( 'frozen with the setting on: an upload lands on report-frozen and a Remove on report-image-frozen; nothing stored, written, deleted or claimed of the day\'s uploads; the typing kept, and no file among it',
	array( $img_frozen_on['upload'], $img_frozen_on['remove'], $img_frozen_on['unchanged'], $img_frozen_on['kept'] ),
	array( 'report-frozen', 'report-image-frozen', array( true, true, true, true, array(), array() ), $img_typed ) );
ck( 'after the upload the form says the freeze\'s sentence, which promises the typing and names no picture; after a Remove from a page opened before the freeze the form says nothing of its own: the dashboard\'s standing line is the answer, once',
	array(
		substr_count( $img_frozen_on['after_up'], esc_html( $img_sentence ) ),
		substr_count( $img_frozen_on['after_rm'], esc_html( $img_card_line ) ),
		substr_count( $img_frozen_on['after_rm'], esc_html( $img_sentence ) ),
		false !== strpos( $img_frozen_on['after_rm'], '<details class="wpcpm-report__disclosure" open>' ),
		false !== stripos( $img_sentence . $img_card_line, 'screenshot' ),
		WPCPM_Student_Report_Form::message( 'report-image-frozen' ),
	),
	array( 1, 0, 0, false, false, array() ) );
ck( 'frozen with the setting on, the card draws each screenshot question read-only: the picture, and no file input, no Replace, no Remove and no Remove form; the typing boxes as they are',
	$img_frozen_on['card'], array( 0, 0, 0, 0, 1, true ) );

img_on_site( false );
$GLOBALS['record'] = 'recDESIGNER000001';
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => 'recDESIGNER000001', 'program' => WPCPM_Program::STATUS_DESIGN ) );
update_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, array( $COL_STYLE => $img_style ) );
set_transient( 'wpcpm_report_' . md5( 'recDESIGNER000001' ), array() );
$img_frozen_off = img_frozen_pair();
ck( 'frozen with the setting off: the same, the account\'s map and Airtable untouched',
	array( $img_frozen_off['upload'], $img_frozen_off['remove'], $img_frozen_off['unchanged'], $img_frozen_off['kept'], substr_count( $img_frozen_off['after_up'], esc_html( $img_sentence ) ), substr_count( $img_frozen_off['after_rm'], esc_html( $img_card_line ) ), $img_frozen_off['card'] ),
	array( 'report-frozen', 'report-image-frozen', array( true, true, true, true, array(), array() ), $img_typed, 1, 0, array( 0, 0, 0, 0, 1, true ) ) );

unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
ck( 'the freeze lifted: the Remove line says nothing, so nothing stale is drawn', WPCPM_Student_Report_Form::message( 'report-image-frozen' ), array() );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );
delete_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES );
delete_user_meta( $PA, WPCPM_Flash::META );

echo "\n=== The certificate code, read-only, once its day is recorded (People R2) ===\n";

// A Foundations-shaped track whose code question is filled in by the program, and its code kept sealed in the store.
plant_code_track( true );
$PC      = 62;
$PC_KEY  = 'enrQRSTUVWXYZABCD';
$CODE_IS = "CODE-\u{0179}D\u{0179}B\u{0141}O-1";
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ] = array( '150h' => WPCPM_Secret::seal_for_option( $CODE_IS ) );
$PC_POST = img_enrollment( $PC_KEY, $PC, array( 'name' => "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe", 'email' => 'zdzblo.lakowe@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'graduated', 'current' => '', 'start' => '2026-09-01', 'answers' => array( 'Slack Name' => 'zdzblo' ), 'graduation' => array( 'code_date' => '2026-12-30', 'track' => '150h' ) ) );
update_user_meta( $PC, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PC_KEY, 'program' => WPCPM_Program::STATUS_150H ) );
img_on_site( true );

/**
 * Whether a text sits in any store the suite can see: an option or transient, an account's meta (the flash and the
 * kept typing among it), a post or its meta.
 *
 * @param string $text The text.
 * @return bool
 */
function img_stored_anywhere( $text ) {
	return false !== strpos( serialize( array( $GLOBALS['opts'], $GLOBALS['umeta'], $GLOBALS['posts'], $GLOBALS['pmeta'] ) ), $text );
}

$img_row = static function ( $value ) use ( $CODE_KEY ) {
	return '<p class="wpcpm-field wpcpm-field--read wpcpm-field--by-program wpcpm-field--text" id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span>' . ( '' === $value ? '' : '<span class="wpcpm-field__value">' . esc_html( $value ) . '</span>' ) . '<span class="wpcpm-field__hint">Please, do not modify this field by yourself.</span></p>';
};

$img_own   = img_card( $PC, $PC );
$img_leak1 = img_stored_anywhere( $CODE_IS );
$img_adm   = img_card( $PC, $ADMIN );
$img_leak2 = img_stored_anywhere( $CODE_IS );
$img_read  = img_card( $PC, $ADMIN, true, 'manager' );
ck( 'the student\'s own card and an Administrator\'s on it draw the code in its row, as text, with nothing that posts it',
	array( substr_count( $img_own, $img_row( $CODE_IS ) ), substr_count( $img_adm, $img_row( $CODE_IS ) ), substr_count( $img_own . $img_adm, 'report[' . $CODE_KEY . ']' ) ),
	array( 1, 1, 0 ) );
ck( 'an Administrator reading the record draws it as every answer is read',
	false !== strpos( $img_read, 'id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value">' . esc_html( $CODE_IS ) . '</span></p>' ), true );
ck( 'the code is in no option, transient, flash, kept typing, post or meta after either drawing, and not in values()',
	array( $img_leak1, $img_leak2, img_stored_anywhere( $CODE_IS ), false !== strpos( serialize( WPCPM_Student_Report_Form::values( $PC_KEY ) ), $CODE_IS ) ),
	array( false, false, false, false ) );

$GLOBALS['manage'] = array( $ADMIN );
$img_mentor        = img_card( $PC, $MENTOR, true, 'mentor' );
ck( 'over the route as the student\'s mentor: the row reads as unanswered, and the code is nowhere in it or in any store',
	array( false !== strpos( $img_mentor, 'id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value wpcpm-field__value--empty">Not filled in</span></p>' ), false !== strpos( $img_mentor, $CODE_IS ), img_stored_anywhere( $CODE_IS ) ),
	array( true, false, false ) );
ck( 'as a member of the student\'s school: the same', false !== strpos( img_card( $PC, 71, true, 'institution' ), $CODE_IS ), false );

WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '', 'track' => '150h' ) ), 0, 'system' );
ck( 'with no day recorded, the student\'s card draws the row as an unanswered question the program fills in, and no code',
	array( substr_count( img_card( $PC, $PC ), $img_row( '' ) ), false !== strpos( img_card( $PC, $PC ) . img_card( $PC, $ADMIN ), $CODE_IS ) ),
	array( 1, false ) );
WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '2026-12-30', 'track' => '150h' ) ), 0, 'system' );

// The row of the code follows what it draws: done for the reader who sees the code there, not done while it is empty. Its
// own row only, and never the count: the student cannot fill it in (1 January 2027).
$img_state = static function () use ( $CODE_KEY, $PC ) {
	img_new_request();
	$GLOBALS['uid'] = $PC;
	ob_start();
	WPCPM_Student_Report_Form::render( new WP_User( $PC ), WPCPM_Students_Sync::get_program( $PC ), '', true );
	$html = (string) ob_get_clean();
	$row  = '';
	foreach ( explode( '<details class="wpcpm-proof ', $html ) as $part ) {
		$row = false !== strpos( $part, 'id="wpcpm-report-' . $CODE_KEY . '"' ) ? $part : $row;
	}

	return array( (string) strtok( $row, ' "' ), preg_match( '/(\d+) of (\d+) done/', $html, $m ) ? (int) $m[1] : -1 );
};
$img_with = $img_state();
WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '', 'track' => '150h' ) ), 0, 'system' );
$img_none = $img_state();
WPCPM_Enrollments::patch( $PC_POST, array( 'answers' => array( 'Slack Name' => 'zdzblo', $CODE => 'TYPED-1234' ) ), 0, 'system' );
$img_old = $img_state();
WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '2026-12-30', 'track' => '150h' ) ), 0, 'system' );
ck( 'the row of the code reads done once the student sees the code, not done before, and not over an old answer nobody sees; the count is the student\'s rows alone',
	array( $img_with[0], $img_none[0], $img_old[0], $img_with[1] - $img_none[1] ),
	array( 'wpcpm-proof--done', 'wpcpm-proof--todo', 'wpcpm-proof--todo', 0 ) );

// The help a track made here gives the question says why the row is empty. Once the code stands there that sentence is no
// longer true, so it is left out, and what is left of the help stays (1.123.160).
$img_help = static function ( $fields ) use ( $CODE ) {
	if ( isset( $GLOBALS['img_code_help'], $fields[ $CODE ] ) ) {
		$fields[ $CODE ]['help'] = $GLOBALS['img_code_help'];
	}
	return $fields;
};
add_filter( 'wpcpm_report_form_fields', $img_help, 99 );
require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-columns.php';
require_once __DIR__ . '/../includes/tools/class-wpcpm-track-certificate.php';
$GLOBALS['img_code_help'] = WPCPM_Track_Certificate::place_question( array( 'label' => 'Example' ) )[1]['help'];
$img_hint = static function () use ( $PC, $CODE_KEY ) {
	return preg_match( '/id="wpcpm-report-' . $CODE_KEY . '">.*?<\/p>/', img_card( $PC, $PC ), $m ) ? trim( preg_replace( '/^.*<span class="wpcpm-field__hint">|<\/span><\/p>$|^id=.*$/', '', $m[0] ) ) : 'no row';
};
$img_shown = $img_hint();
$GLOBALS['img_code_help'] = 'The code appears here once you have done everything the certificate asks.';
$img_alone = $img_hint();
$GLOBALS['img_code_help'] = WPCPM_Track_Certificate::place_question( array( 'label' => 'Example' ) )[1]['help'];
WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '', 'track' => '150h' ) ), 0, 'system' );
$img_empty = $img_hint();
WPCPM_Enrollments::patch( $PC_POST, array( 'graduation' => array( 'code_date' => '2026-12-30', 'track' => '150h' ) ), 0, 'system' );
unset( $GLOBALS['img_code_help'] );
ck( 'under a code that is shown, the sentence that says when it appears is gone and the rest of the help stays; with nothing else in the help, no hint; before the code, the whole help',
	array( $img_shown, $img_alone, $img_empty ),
	array( 'You do not type anything here.', '', 'The code appears here once you have done everything the certificate asks. You do not type anything here.' ) );

// Where the code is used is the owner's sentence: one method, empty until it is written, printed with the help.
$img_use  = method_exists( 'WPCPM_Student_Report_Form', 'certificate_code_use' ) ? WPCPM_Student_Report_Form::certificate_code_use() : null;
$img_both = method_exists( 'WPCPM_Student_Report_Form', 'shown_code_help' ) ? WPCPM_Student_Report_Form::shown_code_help( 'You do not type anything here.', 'An example of where it is used.' ) : null;
ck( 'the sentence that says where the code is used is empty until the owner writes it, and stands first once it is written', array( $img_use, $img_both ), array( '', 'An example of where it is used. You do not type anything here.' ) );

// Where Overview's row leads: the id this row is drawn under.
ck( 'the place Overview opens for the code is this row', array( method_exists( 'WPCPM_Student_Report_Form', 'code_row' ) ? WPCPM_Student_Report_Form::code_row( $PC ) : null, substr_count( img_card( $PC, $PC ), 'id="wpcpm-report-' . $CODE_KEY . '"' ) ), array( array( 'item' => 'wpcpm-report-' . $CODE_KEY, 'args' => array() ), 1 ) );

// A stored answer under the code's column, which the fill never writes, is not drawn in its place.
WPCPM_Enrollments::patch( $PC_POST, array( 'answers' => array( 'Slack Name' => 'zdzblo', $CODE => 'TYPED-1234' ) ), 0, 'system' );
ck( 'an answer stored under the code\'s column is never drawn: the row is the code\'s, or empty',
	array( false !== strpos( img_card( $PC, $PC ), 'TYPED-1234' ), substr_count( img_card( $PC, $PC ), $img_row( $CODE_IS ) ), false !== strpos( img_card( $PC, $MENTOR, true, 'mentor' ), 'TYPED-1234' ) ),
	array( false, 1, false ) );

img_on_site( false );
set_transient( 'wpcpm_report_' . md5( $REC ), $answers + array( $CODE => '7421' ) );
update_user_meta( $PC, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $REC, 'program' => WPCPM_Program::STATUS_150H ) );
$GLOBALS['record'] = $REC;
ck( 'off: the row is read from Airtable\'s cell, as before, and the code kept on the site is not drawn',
	array( substr_count( img_card( $PC, $PC ), $img_row( '7421' ) ), false !== strpos( img_card( $PC, $PC ), $CODE_IS ) ),
	array( 1, false ) );

wpcpm_seed_compiled_options( $GLOBALS['opts'] );
WPCPM_Tracks::flush();

echo "\n=== With no freeze, the card's screenshots are drawn as before, in both modes (People R2) ===\n";

/**
 * The Designer Track's card of student A as the student draws it, from a state set here in full: in site mode from
 * the enrollment's files, with the setting off from the account's map and with one column the program records count
 * files for, each with one picture.
 *
 * @param bool $site Whether the site keeps the record.
 * @return string
 */
function img_unfrozen_card( $site ) {
	global $PA, $PA_KEY, $PA_POST, $COL_LOCAL, $COL_STYLE;

	unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
	delete_user_meta( $PA, WPCPM_Flash::META );
	img_attachment( 951, $PA, 'pinned-local-shot.png' );
	img_on_site( $site );
	if ( $site ) {
		WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 951, 'pinned-local-shot.png' ) ) ) ), 0, 'system' );
		update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );
		delete_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES );
	} else {
		$GLOBALS['record'] = 'recDESIGNER000001';
		update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => 'recDESIGNER000001', 'program' => WPCPM_Program::STATUS_DESIGN, 'report_files' => array( $COL_STYLE => 2 ) ) );
		update_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, array( $COL_LOCAL => 951 ) );
		set_transient( 'wpcpm_report_' . md5( 'recDESIGNER000001' ), array() );
	}
	$html = img_card( $PA, $PA );
	img_on_site( true );
	update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );
	delete_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES );
	return $html;
}

ck( 'with no freeze, the card drawn in site mode and with the setting off is byte for byte the drawing taken before the card knew the freeze, but for what the form says it showed',
	array( sha1( preg_replace( '/<input type="hidden" name="wpcpm_drawn" value="[0-9a-f: ]+" \/>/', '', img_unfrozen_card( true ), 1 ) ), sha1( img_unfrozen_card( false ) ) ),
	array( 'f5547a6927fe68b3f35ec4b47a6a38b5c2353303', '181541969b7580cc51f6dedb20d568996e61328c' ) );


echo "\n=== The card deletes only a picture it stored itself and nothing else names (People R2) ===\n";

img_on_site( true );
unset( $GLOBALS['opts']['wpcpm_people_freeze'] );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );
delete_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES );

/**
 * Put one entry in the drawn enrollment's column, and Remove it as the student.
 *
 * @param array $entry The entry, as `img_entry()` makes it.
 * @return array The outcome, the drawn enrollment's columns after, and what was deleted.
 */
function img_remove_entry( array $entry ) {
	global $PA, $PA_POST, $COL_LOCAL;

	WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( $entry ) ) ), 0, 'system' );
	$went = img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) );

	return array( $went, array_keys( (array) img_files_of( $PA_POST ) ), $GLOBALS['deleted'] );
}

// An enrollment held by the student's address alone, from an earlier year, naming the same copy of an Airtable file.
img_attachment( 9101, $PA, 'held-by-address.png' );
$ADDR_POST = img_enrollment( 'enrADDRESSONLY001', 0, array( 'name' => $PA_NAME, 'email' => 'padure.inalta@example.edu', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'dropped_out', 'current' => '', 'start' => '2025-02-01', 'files' => array( $COL_LOCAL => array( img_entry( 9101, 'held-by-address.png', 'attSHAREDSHARED01' ) ) ) ) );
$img_addr = img_post_bytes( $ADDR_POST );
ck( 'a copy of an Airtable file an enrollment held by the address also names: taken off the files, nothing deleted, and that enrollment still holds and shows it',
	array( img_remove_entry( img_entry( 9101, 'held-by-address.png', 'attSHAREDSHARED01' ) ), isset( $GLOBALS['attachments'][9101] ), img_post_bytes( $ADDR_POST ) === $img_addr, WPCPM_People_Files::images_of( img_files_of( $ADDR_POST ) ) ),
	array( array( 'report-image-removed', array(), array() ), true, true, array( $COL_LOCAL => 9101 ) ) );

// Another account's enrollment naming the same copy.
img_attachment( 9102, $PA, 'held-by-another.png' );
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 9102, 'held-by-another.png', 'attSHAREDSHARED02' ) ) ) ), 0, 'system' );
ck( 'a copy another account\'s enrollment names: taken off, nothing deleted, and the other student\'s card still draws it',
	array( img_remove_entry( img_entry( 9102, 'held-by-another.png', 'attSHAREDSHARED02' ) ), isset( $GLOBALS['attachments'][9102] ), false !== strpos( img_control( img_card( $PB, $PB ), $COL_LOCAL ), 'src="https://example.test/uploads/held-by-another.png"' ) ),
	array( array( 'report-image-removed', array(), array() ), true, true ) );

// A copy the fill's registry keeps as the stored file of an Airtable attachment, handed to every row that holds it.
img_attachment( 9103, $PA, 'fetched-copy.png' );
$GLOBALS['opts'][ WPCPM_People_Files::OPT ] = array( 'attFETCHEDFETCH01' => array( 'row' => 'recSTUDENTREPORT1', 'column' => $COL_LOCAL, 'stored' => img_entry( 9103, 'fetched-copy.png', 'attFETCHEDFETCH01' ) ) );
$img_registry = serialize( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] );
ck( 'a copy the fill\'s registry keeps: taken off, nothing deleted, and the registry still names it for the way back',
	array( img_remove_entry( img_entry( 9103, 'fetched-copy.png', 'attFETCHEDFETCH01' ) ), isset( $GLOBALS['attachments'][9103] ), serialize( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] ) === $img_registry ),
	array( array( 'report-image-removed', array(), array() ), true, true ) );
unset( $GLOBALS['opts'][ WPCPM_People_Files::OPT ] );

// A picture the card stored itself, its author the student, named by nothing else.
img_attachment( 9104, $PA, 'card-stored.png' );
ck( 'a picture the card stored itself and nothing else names: deleted, as before',
	array( img_remove_entry( img_entry( 9104, 'card-stored.png' ) ), isset( $GLOBALS['attachments'][9104] ) ),
	array( array( 'report-image-removed', array(), array( 9104 ) ), false ) );

// A removed enrollment of the same account names it.
img_attachment( 9105, $PA, 'named-by-removed.png' );
$REM_POST = img_enrollment( 'enrREMOVEDENROL01', $PA, array( 'name' => $PA_NAME, 'email' => 'padure.inalta@example.edu', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'dropped_out', 'current' => '', 'start' => '2025-09-01', 'files' => array( $COL_LOCAL => array( img_entry( 9105, 'named-by-removed.png' ) ) ) ) );
$GLOBALS['posts'][ $REM_POST ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'a picture a removed enrollment of the same account names: taken off, kept',
	array( img_remove_entry( img_entry( 9105, 'named-by-removed.png' ) ), isset( $GLOBALS['attachments'][9105] ), WPCPM_Enrollments::get( $REM_POST )['removed'] ),
	array( array( 'report-image-removed', array(), array() ), true, true ) );

// A picture another account stored, named with an empty airtable.
img_attachment( 9106, $PB, 'stored-by-another.png' );
ck( 'an attachment whose author is another account, named with an empty airtable: taken off, kept',
	array( img_remove_entry( img_entry( 9106, 'stored-by-another.png' ) ), isset( $GLOBALS['attachments'][9106] ) ),
	array( array( 'report-image-removed', array(), array() ), true ) );

// A Replace of a copy of an Airtable file keeps the copy too.
img_attachment( 9107, $PA, 'replaced-copy.png' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 9107, 'replaced-copy.png', 'attREPLACEDFILE01' ) ) ) ), 0, 'system' );
$GLOBALS['ceiling'] = array();
ck( 'a Replace of a copy of an Airtable file: the new picture is the column\'s, the copy kept',
	array( img_post( 'handle_save', $PA, array(), array( $COL_LOCAL => png( 900, 600 ) ) ), $GLOBALS['deleted'], isset( $GLOBALS['attachments'][9107] ), WPCPM_Report_Pictures::is_held( img_files_of( $PA_POST )[ $COL_LOCAL ][0] ) ),
	array( 'report-saved', array(), true, true ) );
$GLOBALS['ceiling'] = array();

echo "\n=== What the card says of a file it cannot draw, and what a Remove leaves of a column (People R2) ===\n";

img_on_site( true );
$img_path_entry = array( 'airtable' => 'attPATHPATHPATH01', 'path' => '2026/12/report.pdf', 'sha256' => str_repeat( 'a', 64 ), 'size' => 3, 'name' => 'report.pdf' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $img_path_entry ) ) ), 0, 'system' );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN, 'report_files' => array( $COL_STYLE => 1, $COL_LOCAL => 2 ) ) );
$img_note = img_card( $PA, $PA );
ck( 'in site mode a column holding only a stored private file says how many files are on record, and names no Airtable',
	array( false !== strpos( img_control( $img_note, $COL_STYLE ), '>1 file on record<' ), false !== strpos( img_control( $img_note, $COL_LOCAL ), '>2 files on record<' ), false !== strpos( $img_note, 'Airtable' ) ),
	array( true, true, false ) );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );

// A Replace and a Remove keep the column's stored private file.
img_attachment( 9201, $PA, 'beside-a-file.png' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( $img_path_entry, img_entry( 9201, 'beside-a-file.png' ) ) ) ), 0, 'system' );
$GLOBALS['ceiling'] = array();
$img_went  = img_post( 'handle_save', $PA, array(), array( $COL_LOCAL => png( 900, 600 ) ) );
$img_local = img_files_of( $PA_POST )[ $COL_LOCAL ];
ck( 'a Replace keeps the column\'s stored private file first and the new picture after it, and deletes the picture it replaced',
	array( $img_went, count( $img_local ), $img_local[0], WPCPM_Report_Pictures::is_held( $img_local[1] ), $GLOBALS['deleted'] ),
	array( 'report-saved', 2, $img_path_entry, true, array( 9201 ) ) );
$img_new = $img_local[1];
ck( 'a Remove keeps it too, and takes the picture off',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) ), img_files_of( $PA_POST )[ $COL_LOCAL ] ?? null, $GLOBALS['deleted'], array_intersect( img_paths( $img_new ), img_stored() ) ),
	array( 'report-image-removed', array( $img_path_entry ), array(), array() ) );

// A Remove takes every picture of the column off.
img_attachment( 9211, $PA, 'first-of-two.png' );
img_attachment( 9212, $PA, 'second-of-two.png' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 9211, 'first-of-two.png' ), img_entry( 9212, 'second-of-two.png' ) ) ) ), 0, 'system' );
ck( 'a Remove of a column of two pictures takes both off and deletes both, so none is left that the card cannot draw',
	array( img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) ), array_key_exists( $COL_LOCAL, (array) img_files_of( $PA_POST ) ), $GLOBALS['deleted'] ),
	array( 'report-image-removed', false, array( 9211, 9212 ) ) );

// A Remove whose files were not written.
img_attachment( 9221, $PA, 'not-taken-off.png' );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_LOCAL => array( img_entry( 9221, 'not-taken-off.png' ) ) ) ), 0, 'system' );
$img_before                = img_post_bytes( $PA_POST );
$GLOBALS['meta_refuses']   = WPCPM_Enrollments::META_FILES;
$img_went                  = img_post( 'handle_image_remove', $PA, array( 'field' => key_of( $COL_LOCAL ) ) );
unset( $GLOBALS['meta_refuses'] );
ck( 'a Remove whose files the database did not write: report-image-kept, the enrollment byte for byte, nothing deleted',
	array( $img_went, img_post_bytes( $PA_POST ) === $img_before, $GLOBALS['deleted'], isset( $GLOBALS['attachments'][9221] ) ),
	array( 'report-image-kept', true, array(), true ) );

echo "\n=== A refused picture, an Administrator's upload and a code question not flagged (People R2) ===\n";

$GLOBALS['ceiling'] = array();
$img_before         = img_post_bytes( $PA_POST );
$img_rows           = count( img_rows( $PA_KEY ) );
$img_held           = array_keys( $GLOBALS['attachments'] );
ck( 'in site mode a picture that cannot be used, alone in the save, answers the refusal and writes nothing',
	array( img_post( 'handle_save', $PA, array(), array( $COL_STYLE => fake_svg() ) ), img_post_bytes( $PA_POST ) === $img_before, count( img_rows( $PA_KEY ) ) - $img_rows, array_keys( $GLOBALS['attachments'] ) === $img_held ),
	array( 'report-image-refused', true, 0, true ) );

$img_rows = count( img_rows( $PA_KEY ) );
$img_went = img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ), $ADMIN );
$img_new_rows = array_slice( img_rows( $PA_KEY ), $img_rows );
ck( 'in site mode an Administrator\'s upload on the student\'s card: in the private store, the row on the manager\'s ground with the Administrator its actor, and neither account\'s map written',
	array( $img_went, WPCPM_Report_Pictures::is_held( img_files_of( $PA_POST )[ $COL_STYLE ][0] ), array_column( $img_new_rows, 'ground' ), array_column( $img_new_rows, 'actor' ), get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ), get_user_meta( $ADMIN, WPCPM_Student_Report_Form::META_IMAGES, true ) ),
	array( 'report-saved', true, array( 'manager' ), array( $ADMIN ), '', '' ) );

img_on_site( false );
$GLOBALS['record'] = 'recDESIGNER000001';
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => 'recDESIGNER000001', 'program' => WPCPM_Program::STATUS_DESIGN ) );
$GLOBALS['ceiling'] = array();
$img_went = img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ), $ADMIN );
$img_up   = (int) $GLOBALS['next_id'] - 1;
ck( 'with the setting off an Administrator\'s upload on the student\'s card: stored private with the student its author, in the student\'s map and not the Administrator\'s',
	array( $img_went, $GLOBALS['attachments'][ $img_up ]['post_author'] ?? 0, $GLOBALS['attachments'][ $img_up ]['post_status'] ?? '', get_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES, true ), get_user_meta( $ADMIN, WPCPM_Student_Report_Form::META_IMAGES, true ) ),
	array( 'report-saved', $PA, 'private', array( $COL_STYLE => $img_up ), '' ) );
delete_user_meta( $PA, WPCPM_Student_Report_Form::META_IMAGES );
update_user_meta( $PA, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PA_KEY, 'program' => WPCPM_Program::STATUS_DESIGN ) );

// A track whose code question is not flagged read-only: an ordinary question, drawn from its stored answer.
img_on_site( true );
plant_code_track( false );
WPCPM_Enrollments::patch( $PC_POST, array( 'answers' => array( 'Slack Name' => 'zdzblo', $CODE => 'STORED-ANSWER-1' ), 'graduation' => array( 'code_date' => '2026-12-30', 'track' => '150h' ) ), 0, 'system' );
update_user_meta( $PC, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PC_KEY, 'program' => WPCPM_Program::STATUS_150H ) );
$img_plain = img_card( $PC, $PC );
ck( 'in site mode a code question not flagged read-only is the ordinary box it is, holding its stored answer, and the sealed code is nowhere in the page',
	array( 1 === preg_match( '/<input type="text" id="wpcpm-report-' . $CODE_KEY . '" name="report\[' . $CODE_KEY . '\]" value="STORED-ANSWER-1"/', $img_plain ), false !== strpos( $img_plain, $CODE_IS ) ),
	array( true, false ) );
wpcpm_seed_compiled_options( $GLOBALS['opts'] );
WPCPM_Tracks::flush();

$img_is_code = new ReflectionMethod( 'WPCPM_Student_Report_Form', 'is_code_column' );
if ( PHP_VERSION_ID < 80100 ) {
	$img_is_code->setAccessible( true );
}
ck( 'a code question is known by its name, spaces before it trimmed, in any letter case, and by nothing else',
	array( $img_is_code->invoke( null, '  Certificate code (Foundations Track)' ), $img_is_code->invoke( null, 'CERTIFICATE CODE (x)' ), $img_is_code->invoke( null, 'My certificate code (x)' ), $img_is_code->invoke( null, 'Certificate codes (x)' ) ),
	array( true, true, false, false ) );

echo "\n=== An earlier track opened on the card: its own pictures and code, and no file control; no handler reads the asked key (People R2) ===\n";

// Student E (account 66) on the Designer Track now, holding a picture (611); an earlier Designer Track enrollment
// dropped out, holding another (612) for the same question; and a graduated Foundations-shaped one whose code's day is
// recorded.
plant_code_track( true );
$PE      = 66;
$PE_CUR  = 'enrSHOWNDRAWN0066';
$PE_OLD  = 'enrSHOWNEARLY0066';
$PE_GRD  = 'enrSHOWNGRADS0066';
$GLOBALS['opts'][ WPCPM_Certificate_Codes::OPT ] = array( '150h' => WPCPM_Secret::seal_for_option( $CODE_IS ) );
$PE_CUR_POST = img_enrollment( $PE_CUR, $PE, array( 'name' => 'Student E', 'email' => 'student.e@example.org', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'enrolled', 'current' => '1', 'start' => '2026-09-01', 'files' => array( $COL_LOCAL => array( img_entry( 611, 'e-drawn-shot.png' ) ) ) ) );
$PE_OLD_POST = img_enrollment( $PE_OLD, $PE, array( 'name' => 'Student E', 'email' => 'student.e@example.org', 'track' => 'design', 'status' => 'Designer Track', 'state' => 'dropped_out', 'current' => '', 'start' => '2026-02-01', 'end' => '2026-04-30', 'files' => array( $COL_LOCAL => array( img_entry( 612, 'e-earlier-shot.png' ) ) ) ) );
$PE_GRD_POST = img_enrollment( $PE_GRD, $PE, array( 'name' => 'Student E', 'email' => 'student.e@example.org', 'track' => '150h', 'status' => WPCPM_Program::STATUS_150H, 'state' => 'graduated', 'current' => '', 'start' => '2025-09-01', 'end' => '2026-01-31', 'graduation' => array( 'code_date' => '2026-01-31', 'track' => '150h' ) ) );
img_attachment( 611, $PE, 'e-drawn-shot.png' );
img_attachment( 612, $PE, 'e-earlier-shot.png' );
update_user_meta( $PE, WPCPM_Students_Sync::META_PROGRAM, array( 'record_id' => $PE_CUR, 'program' => WPCPM_Program::STATUS_DESIGN ) );
img_on_site( true );

/** The card as a new request draws it with a key asked in the address. */
$img_opened = static function ( $asked, $as ) use ( $PE ) {
	$_GET = array( 'wpcpm_enrollment' => $asked );
	$html = img_card( $PE, $as );
	$_GET = array();
	return $html;
};
$img_cur_card = img_card( $PE, $PE );
ck( 'nothing asked: the current enrollment\'s picture, with its file controls',
	array( false !== strpos( $img_cur_card, 'e-drawn-shot.png' ), false !== strpos( $img_cur_card, 'type="file"' ), false !== strpos( $img_cur_card, 'wpcpm-report__remove' ) ),
	array( true, true, true ) );
foreach ( array( 'the student' => $PE, 'an Administrator' => $ADMIN ) as $img_who => $img_as ) {
	$img_old_card = $img_opened( $PE_OLD, $img_as );
	ck( "the earlier one opened by {$img_who}: its own picture, drawn as the frozen card draws one, with no file input, no Replace, no Remove and no form",
		array( false !== strpos( $img_old_card, '<a class="wpcpm-report__image-link" href="https://example.test/uploads/e-earlier-shot.png"' ), strpos( $img_old_card, 'e-drawn-shot.png' ), strpos( $img_old_card, 'type="file"' ), strpos( $img_old_card, 'Replace' ), strpos( $img_old_card, '>Remove</button>' ), strpos( $img_old_card, 'wpcpm-report__remove' ), strpos( $img_old_card, '<form' ) ),
		array( true, false, false, false, false, false, false ) );
	ck( "the graduated one opened by {$img_who}: its own code, in its row, drawn as every answer of a record is read",
		substr_count( $img_opened( $PE_GRD, $img_as ), 'id="wpcpm-report-' . $CODE_KEY . '"><span class="wpcpm-field__label">When visible, copy and paste this number in the course Final Lesson Quiz</span><span class="wpcpm-field__value">' . esc_html( $CODE_IS ) . '</span></p>' ), 1 );
}
ck( 'the current card draws no code: its track asks none, and the graduated one\'s is not drawn there', strpos( img_card( $PE, $PE ), $CODE_IS ), false );

// A Remove and an upload as the student, the earlier key in the address and in the posted fields.
$img_old_before = img_post_bytes( $PE_OLD_POST );
$img_grd_before = img_post_bytes( $PE_GRD_POST );
$_GET           = array( 'wpcpm_enrollment' => $PE_OLD );
$img_went       = img_post( 'handle_image_remove', $PE, array( 'field' => key_of( $COL_LOCAL ), 'wpcpm_enrollment' => $PE_OLD ) );
$img_deleted    = $GLOBALS['deleted'];
$_GET           = array( 'wpcpm_enrollment' => $PE_OLD );
$img_up_went    = img_post( 'handle_save', $PE, array( 'wpcpm_enrollment' => $PE_OLD ), array( $COL_STYLE => png( 900, 600 ) ) );
$_GET           = array();
ck( 'Remove and an upload, the earlier key asked: each acts on the current enrollment, and the earlier two are byte for byte as they were, 612 kept',
	array( $img_went, $img_deleted, array_keys( img_files_of( $PE_CUR_POST ) ), WPCPM_Report_Pictures::is_held( img_files_of( $PE_CUR_POST )[ $COL_STYLE ][0] ?? null ), $img_up_went, img_post_bytes( $PE_OLD_POST ) === $img_old_before, img_post_bytes( $PE_GRD_POST ) === $img_grd_before, isset( $GLOBALS['attachments'][612] ) ),
	array( 'report-image-removed', array( 611 ), array( $COL_STYLE ), true, 'report-saved', true, true, true ) );
img_on_site( false );
wpcpm_seed_compiled_options( $GLOBALS['opts'] );
WPCPM_Tracks::flush();

echo "\n=== A private screenshot is handed to whoever reads it in the student's report, and to nobody else ===\n";

// The handler ends the process once it has sent a picture. Below it is only ever asked for what it must refuse, so a
// run that ends before the last line has handed one over: that is a failure, not a pass.
$GLOBALS['pic_finished'] = false;
register_shutdown_function(
	static function () {
		if ( ! $GLOBALS['pic_finished'] ) {
			echo "\nFAIL the run ended early: the handler sent a picture it should have refused\n";
			exit( 1 );
		}
	}
);

img_on_site( true );
$GLOBALS['ceiling'] = array();
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array() ), 0, 'system' );
img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
$pic = img_files_of( $PA_POST )[ $COL_STYLE ][0];

/**
 * What one account is answered for a picture, on a new request: the picture's size in pixels, or the refusal's code.
 *
 * @param int    $as    The account, 0 for nobody.
 * @param string $key   The enrollment's key.
 * @param string $field The question's form key.
 * @param bool   $small The small copy.
 * @return string
 */
function pic_answer( $as, $key, $field, $small = false ) {
	img_new_request();
	$GLOBALS['uid'] = $as;
	$answer         = WPCPM_Report_Pictures::answer( $key, $field, $small );
	if ( is_wp_error( $answer ) ) {
		return $answer->get_error_code();
	}
	$size = getimagesizefromstring( $answer['bytes'] );
	return $answer['type'] . ' ' . $size[0] . 'x' . $size[1];
}

$pic_field = key_of( $COL_STYLE );
ck( 'its student gets the whole picture and the small copy, and so does an Administrator',
	array( pic_answer( $PA, $PA_KEY, $pic_field ), pic_answer( $PA, $PA_KEY, $pic_field, true ), pic_answer( $ADMIN, $PA_KEY, $pic_field ), pic_answer( $ADMIN, $PA_KEY, $pic_field, true ) ),
	array( 'image/png 900x600', 'image/png 600x400', 'image/png 900x600', 'image/png 600x400' ) );

// The enrollment's own mentor and a member of its institution, whom the report's route draws the picture for.
WPCPM_Mentor_Records::insert( array( 'key' => 'mntPICTURES000001', 'user_id' => 72, 'state' => 'active', 'name' => 'Mentor One', 'email' => 'mentor.one@example.org' ) );
WPCPM_Mentor_Records::insert( array( 'key' => 'mntPICTURES000002', 'user_id' => 73, 'state' => 'active', 'name' => 'Mentor Two', 'email' => 'mentor.two@example.org' ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'mentor' => 'mntPICTURES000001', 'institution' => 'recPICTURESCHOOL1' ), 0, 'system' );
/** The school's side as the report asks it: whose member an account is, and the claim, which counts what it refuses. */
class WPCPM_Institution_Members {
	public static function institution_of( $user ) { return array( 74 => 'recPICTURESCHOOL1', 75 => 'recPICTURESCHOOL2' )[ (int) $user ] ?? ''; }
}
class WPCPM_Institution_Policy {
	const ACT_VIEW_REPORT = 'view_report';
}
class WPCPM_Institution_Roster {
	public static $refused = array();
	public static $open    = true;
	public static function claim( $record, $action, $type ) {
		$enrollment = WPCPM_People::enrollment( $record, WPCPM_People::SOURCE_RECORD );
		if ( self::$open && 'report' === $type && null !== $enrollment && WPCPM_Institution_Members::institution_of( $GLOBALS['uid'] ) === $enrollment['institution'] ) {
			return array( 'record' => array() );
		}
		self::$refused[] = $GLOBALS['uid'];
		return new WP_Error( 'refused', 'No.' );
	}
	public static function allows( $record, $action, $type ) {
		$counted       = self::$refused;
		$said          = ! is_wp_error( self::claim( $record, $action, $type ) );
		self::$refused = $counted;
		return $said;
	}
}
ck( 'the enrollment\'s own mentor and a member of its institution get it too, whole and small',
	array( pic_answer( 72, $PA_KEY, $pic_field ), pic_answer( 72, $PA_KEY, $pic_field, true ), pic_answer( 74, $PA_KEY, $pic_field ), pic_answer( 74, $PA_KEY, $pic_field, true ) ),
	array( 'image/png 900x600', 'image/png 600x400', 'image/png 900x600', 'image/png 600x400' ) );
$pic_drawn = array();
foreach ( array( 'mentor' => 72, 'institution' => 74 ) as $pic_as => $pic_reader ) {
	$pic_row              = img_card( $PA, $pic_reader, true, $pic_as );
	$pic_drawn[ $pic_as ] = array( false !== strpos( $pic_row, 'src="' . esc_url( WPCPM_Report_Pictures::address( $PA_KEY, $pic_field, true ) ) . '"' ), false !== strpos( $pic_row, 'type="file"' ) );
}
ck( 'and that is what the report they read draws: the picture, and nothing to change it with', $pic_drawn, array( 'mentor' => array( true, false ), 'institution' => array( true, false ) ) );
ck( 'another mentor, a member of another institution, and a member once their institution\'s claim is refused: refused',
	array( pic_answer( 73, $PA_KEY, $pic_field ), pic_answer( 75, $PA_KEY, $pic_field ), ( static function () use ( $PA_KEY, $pic_field ) { WPCPM_Institution_Roster::$open = false; $said = pic_answer( 74, $PA_KEY, $pic_field ); WPCPM_Institution_Roster::$open = true; return $said; } )() ),
	array_fill( 0, 3, 'wpcpm_picture_none' ) );
add_filter( 'wpcpm_report_form_fields', static function ( $fields ) use ( $COL_STYLE ) {
	if ( ! empty( $GLOBALS['hide_from_schools'] ) && isset( $fields[ $COL_STYLE ] ) ) {
		$fields[ $COL_STYLE ]['hide_from_institution'] = true;
	}
	unset( $fields[ $GLOBALS['retired_question'] ?? '' ] );
	if ( ! empty( $GLOBALS['with_team'] ) ) {
		$fields['Main Contribution Team'] = array( 'label' => 'Your team', 'type' => 'team', 'group' => 'project' );
	}
	return $fields;
}, 99 );
$GLOBALS['hide_from_schools'] = true;
ck( 'a question an institution is not shown keeps its picture from them, and not from the mentor', array( pic_answer( 74, $PA_KEY, $pic_field ), pic_answer( 72, $PA_KEY, $pic_field ) ), array( 'wpcpm_picture_none', 'image/png 900x600' ) );
unset( $GLOBALS['hide_from_schools'] );
WPCPM_Institution_Roster::$refused = array();
ck( 'another student, a mentor with no record, an account with no part in it and nobody at all are refused, the same way for both sizes',
	array( pic_answer( $PB, $PA_KEY, $pic_field ), pic_answer( $MENTOR, $PA_KEY, $pic_field ), pic_answer( 4040, $PA_KEY, $pic_field ), pic_answer( 0, $PA_KEY, $pic_field ), pic_answer( $PB, $PA_KEY, $pic_field, true ) ),
	array_fill( 0, 5, 'wpcpm_picture_none' ) );
WPCPM_Institution_Roster::$open = false;
pic_answer( 74, $PA_KEY, $pic_field );
WPCPM_Institution_Roster::$open = true;
ck( 'and none of them is counted as a refused claim of an institution, nor is a member\'s own student\'s once the agreement lapsed: a page asks for its pictures by itself', WPCPM_Institution_Roster::$refused, array() );
$GLOBALS['users_gone'] = array( $PA );
ck( 'a student whose account was deleted: the report is drawn for nobody, and neither is the picture handed to anybody', array( pic_answer( 72, $PA_KEY, $pic_field ), pic_answer( 74, $PA_KEY, $pic_field ), pic_answer( $ADMIN, $PA_KEY, $pic_field, true ) ), array_fill( 0, 3, 'wpcpm_picture_none' ) );
unset( $GLOBALS['users_gone'] );
$GLOBALS['retired_question'] = $COL_STYLE;
ck( 'a question the track no longer asks: its picture is on no page, and is handed to nobody', array( pic_answer( $PA, $PA_KEY, $pic_field ), pic_answer( 72, $PA_KEY, $pic_field ), pic_answer( $ADMIN, $PA_KEY, $pic_field ) ), array_fill( 0, 3, 'wpcpm_picture_none' ) );
unset( $GLOBALS['retired_question'] );
ck( 'what is not there is refused with the same words: an enrollment nobody holds, a key of another shape, a question with no picture, a question of no form, and the other student\'s own key with this question',
	array( pic_answer( $PA, 'enrNOBODYHOLDSIT1', $pic_field ), pic_answer( $PA, 'recSTUDENTREPORT1', $pic_field ), pic_answer( $PA, $PA_KEY, key_of( $COL_LOCAL ) ), pic_answer( $PA, $PA_KEY, 'f000000000000' ), pic_answer( $PB, $PB_KEY, $pic_field ) ),
	array_fill( 0, 5, 'wpcpm_picture_none' ) );
img_on_site( false );
ck( 'with the record back at Airtable the handler hands over nothing', pic_answer( $PA, $PA_KEY, $pic_field ), 'wpcpm_picture_none' );
img_on_site( true );
$GLOBALS['posts'][ $PA_POST ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
ck( 'nor for an enrollment that was removed', pic_answer( $PA, $PA_KEY, $pic_field ), 'wpcpm_picture_none' );
$GLOBALS['posts'][ $PA_POST ]->post_status = 'private';

// A stored file that is no picture, and an entry whose type is not one of the three.
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $img_path_entry ), $COL_LOCAL => array( array_merge( $pic, array( 'type' => 'image/svg+xml' ) ) ) ) ), 0, 'system' );
ck( 'a stored file that is no picture is never handed over as one, whatever type it claims', array( pic_answer( $PA, $PA_KEY, $pic_field ), pic_answer( $PA, $PA_KEY, key_of( $COL_LOCAL ) ) ), array( 'wpcpm_picture_none', 'wpcpm_picture_none' ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $pic ) ) ), 0, 'system' );

// The bytes changed on the disk: authenticated encryption refuses them.
$pic_disk = WPCPM_Private_Files::path( $pic['path'] );
$pic_kept = file_get_contents( $pic_disk );
file_put_contents( $pic_disk, substr( $pic_kept, 0, -1 ) . chr( ord( substr( $pic_kept, -1 ) ) ^ 1 ) );
ck( 'a picture changed on the disk is not handed over; its small copy, untouched, is', array( pic_answer( $PA, $PA_KEY, $pic_field ), pic_answer( $PA, $PA_KEY, $pic_field, true ) ), array( 'wpcpm_picture_unread', 'image/png 600x400' ) );
file_put_contents( $pic_disk, $pic_kept );

// What the store gives back is not the file the entry records.
$pic_doc = WPCPM_Private_Files::store( '%PDF-1.7 an agreement', 'pdf' );
$pic_as  = static function ( array $entry, $small = false ) use ( $PA, $PA_KEY, $PA_POST, $COL_STYLE, $pic_field ) {
	WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $entry ) ) ), 0, 'system' );
	return pic_answer( $PA, $PA_KEY, $pic_field, $small );
};
$pic_other = WPCPM_Private_Files::store( png( 700, 500 ), 'png', 'screenshots' );
ck( 'a document of the store called a picture, whole or as the small copy, is never handed over: none, and the whole picture in place of the copy',
	array( $pic_as( array( 'type' => 'image/png' ) + $pic_doc ), $pic_as( array( 'small' => $pic_doc ) + $pic, true ) ),
	array( 'wpcpm_picture_none', 'image/png 900x600' ) );
ck( 'a picture under another type\'s name, or one whose recorded size or digest is another\'s, is not handed over',
	array( $pic_as( array( 'type' => 'image/jpeg' ) + $pic ), $pic_as( array( 'size' => $pic['size'] + 1 ) + $pic ), $pic_as( array( 'sha256' => str_repeat( '0', 64 ) ) + $pic ), $pic_as( array( 'path' => $pic_other['path'] ) + $pic ), $pic_as( array( 'small' => array( 'path' => $pic_other['path'] ) + $pic['small'] ) + $pic, true ) ),
	array_fill( 0, 5, 'wpcpm_picture_unread' ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $pic ) ) ), 0, 'system' );
WPCPM_Private_Files::forget( $pic_doc['path'] );
WPCPM_Private_Files::forget( $pic_other['path'] );

echo "\n=== No screenshot is lost, and none is left behind ===\n";

$GLOBALS['ceiling'] = array();
$pic_on_disk        = static function ( $entry ) { return array_map( static function ( $path ) { return false !== WPCPM_Private_Files::path( $path ); }, WPCPM_Report_Pictures::paths_of( $entry ) ); };
// Student B's enrollment names the whole picture, and an enrollment held by an address alone only the small copy.
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( array_diff_key( $pic, array( 'small' => 1 ) ) ) ) ), 0, 'system' );
$pic_said = img_post( 'handle_image_remove', $PA, array( 'field' => $pic_field ) );
$pic_one  = $pic_on_disk( $pic );
ck( 'Remove of a picture another student\'s enrollment names: its file stays, and the copy nobody names goes', array( $pic_said, $pic_one ), array( 'report-image-removed', array( true, false ) ) );
img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
$pic = img_files_of( $PA_POST )[ $COL_STYLE ][0];
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array() ), 0, 'system' );
WPCPM_Enrollments::patch( $ADDR_POST, array( 'files' => array( $COL_LOCAL => array( array( 'type' => 'image/png', 'airtable' => '' ) + $pic['small'] ) ) ), 0, 'system' );
$pic_said = img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
ck( 'Replace of one whose copy an enrollment held by an address alone names: the copy stays, the whole picture goes', array( $pic_said, $pic_on_disk( $pic ) ), array( 'report-saved', array( false, true ) ) );
WPCPM_Enrollments::patch( $ADDR_POST, array( 'files' => array() ), 0, 'system' );

// Two saves at once, each of its own question: the second made after the first read the enrollment.
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array() ), 0, 'system' );
$GLOBALS['wpdb']->before_lock = static function () use ( $PA, $COL_LOCAL ) {
	$was = array( $_POST, $_FILES );
	img_post( 'handle_save', $PA, array(), array( $COL_LOCAL => png( 800, 500 ) ) );
	list( $_POST, $_FILES ) = $was;
};
$pic_said = img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
$pic_both = img_files_of( $PA_POST );
ck( 'two saves at the same moment, each with a picture for its own question: both are on the record and in the store', array( $pic_said, array_map( static function ( $list ) use ( $pic_on_disk ) { return $pic_on_disk( $list[0] ); }, array( $pic_both[ $COL_STYLE ] ?? array( null ), $pic_both[ $COL_LOCAL ] ?? array( null ) ) ) ), array( 'report-saved', array( array( true, true ), array( true, true ) ) ) );
// And typed answers with them: the form posts every question, so each save carries the other's question as it was read.
$pic_answers = static function () use ( $PA_POST ) { return array_intersect_key( WPCPM_Enrollments::get( $PA_POST )['answers'], array( 'Slack Name' => 1, 'Personal Website URL' => 1 ) ); };
$pic_was     = WPCPM_Enrollments::get( $PA_POST )['answers'];
$pic_typed   = static function ( $slack, $site ) { return array( 'report' => array( key_of( 'Slack Name' ) => $slack, key_of( 'Personal Website URL' ) => $site ) ); };
WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'as read' ) + array_diff_key( $pic_was, array( 'Personal Website URL' => 1 ) ) ), 0, 'system' );
$pic_pairs = array();
foreach ( array( 'with a picture' => array( $COL_STYLE => png( 900, 600 ) ), 'typed alone' => array() ) as $pic_case => $pic_with ) {
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array_diff_key( array( 'Slack Name' => 'as read' ) + WPCPM_Enrollments::get( $PA_POST )['answers'], array( 'Personal Website URL' => 1 ) ) ), 0, 'system' );
	$GLOBALS['wpdb']->before_lock = static function () use ( $PA, $COL_LOCAL, $pic_typed, $pic_with ) {
		$was = array( $_POST, $_FILES );
		img_post( 'handle_save', $PA, $pic_typed( 'as read', 'https://example.org/new' ), array() === $pic_with ? array() : array( $COL_LOCAL => png( 800, 500 ) ) );
		list( $_POST, $_FILES ) = $was;
	};
	$pic_pairs[ $pic_case ] = array( img_post( 'handle_save', $PA, $pic_typed( 'typed now', '' ), $pic_with ), $pic_answers() );
}
ck( 'two saves at the same moment, each of its own typed answer, with a picture or without: both answers are kept', array_map( static function ( $pair ) { ksort( $pair[1] ); return $pair; }, $pic_pairs ), array_fill_keys( array( 'with a picture', 'typed alone' ), array( 'report-saved', array( 'Personal Website URL' => 'https://example.org/new', 'Slack Name' => 'typed now' ) ) ) );
// A form opened before somebody else's save, and saved after it, however much later: only what its writer changed is taken.
$pic_form = static function () use ( $PA ) {
	preg_match( '/<input type="hidden" name="wpcpm_drawn" value="([^"]*)"/', img_card( $PA, $PA ), $found );
	return array( 'wpcpm_drawn' => $found[1] ?? '' );
};
$pic_team  = 'Main Contribution Team';
$pic_late  = array();
$GLOBALS['with_team'] = true;
foreach ( array( 'changed elsewhere' => 'typed later', 'cleared elsewhere' => 'typed again later' ) as $pic_case => $pic_text ) {
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'as drawn', 'Personal Website URL' => 'https://example.org/old', $pic_team => 'Design, Accessibility' ) ), 0, 'system' );
	$pic_drawn_form = $pic_form();
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'as drawn' ) + ( 'changed elsewhere' === $pic_case ? array( 'Personal Website URL' => 'https://example.org/new', $pic_team => 'Docs' ) : array() ) ), 0, 'system' );
	$pic_sent = $pic_typed( $pic_text, 'https://example.org/old' );
	$pic_sent['report'][ key_of( $pic_team ) ] = array( '', 'recTEAM0000000001', 'recTEAM0000000002' );
	$pic_late[ $pic_case ] = array( img_post( 'handle_save', $PA, $pic_drawn_form + $pic_sent ), WPCPM_Enrollments::get( $PA_POST )['answers'] );
	ksort( $pic_late[ $pic_case ][1] );
}
ck( 'a page drawn before somebody else changed two answers, or cleared them, puts neither back when it is saved', $pic_late, array(
	'changed elsewhere' => array( 'report-saved', array( $pic_team => 'Docs', 'Personal Website URL' => 'https://example.org/new', 'Slack Name' => 'typed later' ) ),
	'cleared elsewhere' => array( 'report-saved', array( 'Slack Name' => 'typed again later' ) ),
) );
$pic_drawn_form = $pic_form();
$pic_said       = img_post( 'handle_save', $PA, $pic_drawn_form + $pic_typed( 'typed again later', '' ) );
ck( 'one saved with nothing changed says it is saved, and changes nothing', array( $pic_said, $pic_answers() ), array( 'report-saved', array( 'Slack Name' => 'typed again later' ) ) );
img_on_site( false );
$pic_off = $pic_form();
img_on_site( true );
unset( $GLOBALS['with_team'] );
ck( 'before the move the form says nothing of what it showed', $pic_off, array( 'wpcpm_drawn' => '' ) );

// The other save is still being written when this one comes: it waits a moment and is made after it.
WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'as read' ) ), 0, 'system' );
$pic_held = '';
$pic_hold = static function ( $then ) use ( $PA, &$pic_held ) {
	return static function () use ( $PA, &$pic_held, $then ) {
		$pic_held                     = WPCPM_Lock::take( WPCPM_Enrollments::lock_name( $PA ), 60 );
		$GLOBALS['wpdb']->before_lock = $then;
	};
};
$pic_let  = static function () use ( $PA, &$pic_held ) { WPCPM_Lock::release( WPCPM_Enrollments::lock_name( $PA ), $pic_held ); };
$GLOBALS['wpdb']->before_lock = $pic_hold( $pic_let );
$pic_said = img_post( 'handle_save', $PA, $pic_typed( 'after a moment', '' ), array( $COL_STYLE => png( 900, 600 ) ) );
ck( 'a save that comes while another is being written waits for it, and is made', array( $pic_said, $pic_answers(), $pic_on_disk( img_files_of( $PA_POST )[ $COL_STYLE ][0] ) ), array( 'report-saved', array( 'Slack Name' => 'after a moment' ), array( true, true ) ) );
// Still held after that: refused, and the form keeps this save's own answers alone. The other's, saved meanwhile, is drawn as stored.
$pic_form = img_files_of( $PA_POST );
$GLOBALS['wpdb']->before_lock = $pic_hold( null );
$pic_said = img_post( 'handle_save', $PA, $pic_typed( 'typed again', '' ) );
$pic_let();
$pic_kept_in = array_values( array_filter( get_user_meta( $PA, WPCPM_Flash::META, true ), static function ( $entry ) { return is_array( $entry ) && isset( $entry['values'] ); } ) );
ck( 'one refused at the end keeps what its writer changed and nothing they left as it was, so a second press undoes nobody\'s answer', array( $pic_said, array_map( static function ( $entry ) { return $entry['values']; }, $pic_kept_in ), $pic_answers() ), array( 'report-site-refused', array( array( key_of( 'Slack Name' ) => 'typed again' ) ), array( 'Slack Name' => 'after a moment' ) ) );
// The form drawn with that typing, and the typing changed back to what was stored: an answer of its writer like any other.
$pic_again = array();
foreach ( array( 'typed again', 'after a moment' ) as $pic_text ) {
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'after a moment' ) ), 0, 'system' );
	delete_user_meta( $PA, WPCPM_Flash::META );
	$GLOBALS['wpdb']->before_lock = $pic_hold( null );
	img_post( 'handle_save', $PA, $pic_typed( 'typed again', '' ) );
	$pic_let();
	$pic_page = img_card( $PA, $PA );
	preg_match( '/<input type="hidden" name="wpcpm_drawn" value="([^"]*)"/', $pic_page, $pic_found );
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'by another', 'Personal Website URL' => 'https://example.org/another' ) ), 0, 'system' );
	$pic_again[] = array( false !== strpos( $pic_page, 'value="typed again"' ), img_post( 'handle_save', $PA, array( 'wpcpm_drawn' => $pic_found[1] ?? '' ) + $pic_typed( $pic_text, '' ) ), $pic_answers() );
}
$pic_other = array( 'Personal Website URL' => 'https://example.org/another' );
ck( 'typing kept by a refusal, saved as it is or changed back to what was stored, is saved either way, and the rest of the form puts nothing back', $pic_again, array( array( true, 'report-saved', array( 'Slack Name' => 'typed again' ) + $pic_other ), array( true, 'report-saved', array( 'Slack Name' => 'after a moment' ) + $pic_other ) ) );
delete_user_meta( $PA, WPCPM_Flash::META );
// Two ways typing is kept beside answers that are as stored: a save that refused one answer and saved the other, and one met by
// a freeze. Somebody else changes the stored one while the form is open again, and the next press does not touch it.
$pic_partly = array();
foreach ( array( 'one answer refused' => 'report-partly', 'the record frozen' => 'report-frozen' ) as $pic_case => $pic_want ) {
	$pic_frozen = 'report-frozen' === $pic_want;
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => $pic_frozen ? 'saved first' : 'as read' ) ), 0, 'system' );
	if ( $pic_frozen ) {
		$GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time(), 'until' => time() + 600, 'reason' => 'a move' );
	}
	$pic_said = img_post( 'handle_save', $PA, $pic_typed( 'saved first', $pic_frozen ? 'https://example.org/typed' : 'no address' ) );
	unset( $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
	$pic_kept_in = array_values( array_filter( get_user_meta( $PA, WPCPM_Flash::META, true ), static function ( $entry ) { return is_array( $entry ) && isset( $entry['values'] ); } ) );
	$pic_page    = img_card( $PA, $PA );
	preg_match( '/<input type="hidden" name="wpcpm_drawn" value="([^"]*)"/', $pic_page, $pic_found );
	WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'by another' ) ), 0, 'system' );
	$pic_partly[ $pic_case ] = array( $pic_said, false !== strpos( $pic_page, $pic_frozen ? 'value="https://example.org/typed"' : 'value="no address"' ), img_post( 'handle_save', $PA, array( 'wpcpm_drawn' => $pic_found[1] ?? '' ) + $pic_typed( 'saved first', 'https://example.org/right' ) ), $pic_answers(), array_map( static function ( $entry ) { return count( $entry['values'] ); }, $pic_kept_in ) );
	delete_user_meta( $PA, WPCPM_Flash::META );
}
$pic_both = array( 'Slack Name' => 'by another', 'Personal Website URL' => 'https://example.org/right' );
ck( 'an answer kept beside the typing, as stored already, is not its writer\'s: what somebody else saved for it since stays; of a save made in part, the refused answer alone is kept', $pic_partly, array( 'one answer refused' => array( 'report-partly', true, 'report-saved', $pic_both, array( 1 ) ), 'the record frozen' => array( 'report-frozen', true, 'report-saved', $pic_both, array( 2 ) ) ) );
// The student moved to another track while the save was on its way: the answers and the picture are not that track's.
WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => array( 'Slack Name' => 'as read' ) ), 0, 'system' );
$pic_form  = img_files_of( $PA_POST );
$pic_track = WPCPM_Enrollments::get( $PA_POST )['track'];
$pic_disk  = count( img_stored() );
$GLOBALS['wpdb']->before_lock = static function () use ( $PA_POST ) { WPCPM_Enrollments::patch( $PA_POST, array( 'track' => '150h' ), 0, 'system' ); };
$pic_said = img_post( 'handle_save', $PA, $pic_typed( 'for the old track', '' ), array( $COL_STYLE => png( 900, 600 ) ) );
ck( 'a save that meets a change of the track alone is refused: neither its answer nor its picture is stored', array( $pic_said, WPCPM_Enrollments::get( $PA_POST )['track'], $pic_answers(), img_files_of( $PA_POST ) === $pic_form, count( img_stored() ) - $pic_disk ), array( 'report-site-refused', '150h', array( 'Slack Name' => 'as read' ), true, 0 ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'track' => $pic_track ), 0, 'system' );
delete_user_meta( $PA, WPCPM_Flash::META );
WPCPM_Enrollments::patch( $PA_POST, array( 'answers' => $pic_was ), 0, 'system' );
$pic_both = img_files_of( $PA_POST );
$GLOBALS['wpdb']->before_lock = static function () use ( $PA, $COL_STYLE ) {
	$was = array( $_POST, $_FILES );
	img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 700, 500 ) ) );
	list( $_POST, $_FILES ) = $was;
};
$pic_said = img_post( 'handle_image_remove', $PA, array( 'field' => $pic_field ) );
$pic_new  = img_files_of( $PA_POST )[ $COL_STYLE ][0] ?? null;
ck( 'a Remove pressed while a new picture was saved: the new one is not taken, and the student is told it was kept', array( $pic_said, $pic_on_disk( $pic_new ), $pic_on_disk( $pic_both[ $COL_STYLE ][0] ) ), array( 'report-image-kept', array( true, true ), array( false, false ) ) );

// A file the disk would not let go of, then the daily run.
$GLOBALS['delete_fails'] = true;
$pic_said                = img_post( 'handle_image_remove', $PA, array( 'field' => $pic_field ) );
unset( $GLOBALS['delete_fails'] );
$pic_left  = $pic_on_disk( $pic_new );
$pic_today = WPCPM_Report_Pictures::sweep( time() );
$pic_still = $pic_on_disk( $pic_new );
$pic_local = img_files_of( $PA_POST )[ $COL_LOCAL ][0];
WPCPM_Enrollments::patch( $REM_POST, array( 'files' => array() ), 0, 'system' );
$pic_kept  = img_files_of( $PA_POST );
$GLOBALS['wpdb']->files_fail = true;
$pic_blind = array( WPCPM_Report_Pictures::sweep( time() + 2 * DAY_IN_SECONDS ), $pic_on_disk( $pic_new ), $pic_on_disk( $pic_local ) );
$GLOBALS['wpdb']->files_fail = false;
$GLOBALS['posts'][ $PA_POST ]->post_status = WPCPM_People_Keys::STATUS_REMOVED;
$pic_doc   = WPCPM_Private_Files::store( '%PDF-1.7 an agreement', 'pdf' );
img_on_site( false );
$pic_back  = WPCPM_Report_Pictures::sweep( time() + 2 * DAY_IN_SECONDS );
img_on_site( true );
$pic_swept = WPCPM_Report_Pictures::sweep( time() + 2 * DAY_IN_SECONDS );
$GLOBALS['posts'][ $PA_POST ]->post_status = 'private';
ck( 'a Remove whose files the disk kept: off the record at once, still there the same day', array( $pic_said, $pic_left, $pic_today, $pic_still ), array( 'report-image-removed', array( true, true ), 0, array( true, true ) ) );
ck( 'when the database will not say what is named, or the record is back at Airtable, the daily run deletes nothing', array( $pic_blind, $pic_back ), array( array( 0, array( true, true ), array( true, true ) ), 0 ) );
ck( 'a day on it deletes what no enrollment names, and keeps what one names, a removed one too, and every document', array( $pic_swept >= 2, $pic_on_disk( $pic_new ), $pic_on_disk( $pic_local ), false !== WPCPM_Private_Files::path( $pic_doc['path'] ), array_filter( img_stored(), static function ( $path ) { return 0 === strpos( $path, 'screenshots/' ) && ! img_stored_anywhere( $path ); } ) ), array( true, array( false, false ), array( true, true ), true, array() ) );
WPCPM_Private_Files::forget( $pic_doc['path'] );

// The day a file has counts from the daily run that first found it unnamed, whatever the file's own age or the clock.
delete_option( WPCPM_Report_Pictures::OPT_UNNAMED );
$pic_noted = static function () { return get_option( WPCPM_Report_Pictures::OPT_UNNAMED, array() ); };
$pic_loose = WPCPM_Private_Files::store( png( 40, 40 ), 'png', 'screenshots' )['path'];
$pic_is    = static function ( $path ) { return false !== WPCPM_Private_Files::path( $path ); };
$pic_day   = time() + 30 * DAY_IN_SECONDS;
touch( WPCPM_Private_Files::path( $pic_loose ), time() - 90 * DAY_IN_SECONDS );
$pic_runs = array( array( WPCPM_Report_Pictures::sweep( $pic_day ), $pic_noted() ) );
foreach ( array( 'the same day' => 3 * HOUR_IN_SECONDS, 'the clock set back' => -5 * DAY_IN_SECONDS, 'that day' => -5 * DAY_IN_SECONDS + 19 * HOUR_IN_SECONDS ) as $pic_after ) {
	$pic_runs[] = array( WPCPM_Report_Pictures::sweep( $pic_day + $pic_after ), $pic_is( $pic_loose ) );
}
$pic_runs[] = array( WPCPM_Report_Pictures::sweep( $pic_day - 5 * DAY_IN_SECONDS + 23 * HOUR_IN_SECONDS ), $pic_is( $pic_loose ), array_key_exists( WPCPM_Report_Pictures::OPT_UNNAMED, $GLOBALS['opts'] ) );
ck( 'the first daily run that finds a file unnamed only notes it, however old it is, and the next day\'s deletes it, no list left', $pic_runs, array( array( 0, array( $pic_loose => $pic_day ) ), array( 0, true ), array( 0, true ), array( 0, true ), array( 1, false, false ) ) );
// A time in the list that is none: the file is taken as found today.
$pic_runs = array();
foreach ( array( 'damaged', 0, -5, '12', null, array() ) as $pic_time ) {
	$pic_loose = WPCPM_Private_Files::store( png( 40, 40 ), 'png', 'screenshots' )['path'];
	$GLOBALS['opts'][ WPCPM_Report_Pictures::OPT_UNNAMED ] = array( $pic_loose => $pic_time );
	$pic_runs[] = array( WPCPM_Report_Pictures::sweep( $pic_day ), $pic_noted() === array( $pic_loose => $pic_day ), WPCPM_Report_Pictures::sweep( $pic_day + DAY_IN_SECONDS ) );
}
ck( 'a file noted at a time that is none is noted anew and kept that day', $pic_runs, array_fill( 0, 6, array( 0, true, 1 ) ) );
// Noted, then named again: off the list, and its day starts anew once it is unnamed again.
$pic_loose = WPCPM_Private_Files::store( png( 40, 40 ), 'png', 'screenshots' );
WPCPM_Report_Pictures::sweep( $pic_day );
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( array( 'type' => 'image/png', 'airtable' => '' ) + $pic_loose ) ) ), 0, 'system' );
$pic_runs = array( WPCPM_Report_Pictures::sweep( $pic_day + DAY_IN_SECONDS ), $pic_noted() );
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array() ), 0, 'system' );
$pic_runs[] = WPCPM_Report_Pictures::sweep( $pic_day + 2 * DAY_IN_SECONDS );
$pic_runs[] = $pic_is( $pic_loose['path'] );
ck( 'a file named again meanwhile is off the list', $pic_runs, array( 0, array(), 0, true ) );
// What another request does between the run's look and the deletion: the record is asked again right before each file.
$pic_turns = array(
	'named'      => static function () use ( $PB_POST, $COL_LOCAL, $pic_loose ) { WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( array( 'type' => 'image/png', 'airtable' => '' ) + $pic_loose ) ) ), 0, 'system' ); },
	'way back'   => static function () { $GLOBALS['settings_now'] = array( 'people_on_site' => false ); },
	'frozen'     => static function () { $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] = array( 'since' => time(), 'reason' => 'a move' ); },
	'short read' => static function () { $GLOBALS['wpdb']->files_short = true; },
);
$pic_runs = array();
foreach ( $pic_turns as $pic_case => $pic_turn ) {
	$GLOBALS['wpdb']->after_files = $pic_turn;
	$pic_runs[ $pic_case ]        = array( WPCPM_Report_Pictures::sweep( $pic_day + 4 * DAY_IN_SECONDS ), $pic_is( $pic_loose['path'] ) );
	unset( $GLOBALS['settings_now'], $GLOBALS['opts'][ WPCPM_People_Freeze::OPT ] );
	$GLOBALS['wpdb']->files_short = false;
	img_on_site( true );
	WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array() ), 0, 'system' );
	$GLOBALS['opts'][ WPCPM_Report_Pictures::OPT_UNNAMED ] = array( $pic_loose['path'] => $pic_day );
}
ck( 'named, back at Airtable, frozen or answered badly right after the run looked: nothing is deleted', $pic_runs, array_fill_keys( array_keys( $pic_turns ), array( 0, true ) ) );
// A spelling the disk may take for the same file, and a link that leads out of the folder.
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( array( 'path' => strtoupper( $pic_loose['path'] ) ) ) ) ), 0, 'system' );
$pic_runs = array( WPCPM_Report_Pictures::forget_unnamed( array( $pic_loose['path'] ) ), $pic_is( $pic_loose['path'] ) );
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array() ), 0, 'system' );
$pic_doc  = WPCPM_Private_Files::store( '%PDF-1.7 an agreement', 'pdf' );
$pic_link = dirname( $pic_loose['path'] ) . '/' . str_repeat( 'a', 32 ) . '.png';
symlink( WPCPM_Private_Files::path( $pic_doc['path'] ), WPCPM_Private_Files::base() . $pic_link );
$pic_runs[] = WPCPM_Report_Pictures::forget_unnamed( array( $pic_link, $pic_loose['path'] ) );
ck( 'a file a record names in capitals stays; a link in the folder goes itself, and the agreement it leads to stays', array( $pic_runs, is_link( WPCPM_Private_Files::base() . $pic_link ), $pic_is( $pic_loose['path'] ), $pic_is( $pic_doc['path'] ) ), array( array( 0, true, 2 ), false, false, true ) );
symlink( WPCPM_Private_Files::path( $pic_doc['path'] ), WPCPM_Private_Files::base() . $pic_link );
$GLOBALS['pic_linked'] = array( $pic_link, $pic_doc['path'] );
delete_option( WPCPM_Report_Pictures::OPT_UNNAMED );
$GLOBALS['ceiling'] = array();
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array() ), 0, 'system' );
img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
$pic = img_files_of( $PA_POST )[ $COL_STYLE ][0];

/**
 * Ask the handler itself as an account, and report how it refused or where it sent the reader.
 *
 * @param int   $as  The account, 0 for nobody.
 * @param array $get The address's fields.
 * @return string
 */
function pic_ask( $as, array $get ) {
	img_new_request();
	$GLOBALS['uid']   = $as;
	$GLOBALS['nonce'] = array();
	$_GET             = $get;
	try {
		WPCPM_Report_Pictures::handle();
	} catch ( WPCPM_Test_Redirect $e ) {
		$_GET = array();
		return $e->getMessage();
	}
	$_GET = array();
	return 'no answer';
}

$pic_get = array( 'enrollment' => $PA_KEY, 'field' => $pic_field );
ck( 'nobody signed in: sent to sign in and to the card, before anything is read', array( pic_ask( 0, $pic_get ), $GLOBALS['nonce'] ), array( wp_login_url( WPCPM_Students_Dashboard::card_url( 0 ) ), array() ) );
$GLOBALS['nonce_fails'] = true;
ck( 'a nonce that fails: refused, whoever asks', pic_ask( $PA, $pic_get ), 'die:The link has expired. Please try again.' );
$GLOBALS['nonce_fails'] = false;
ck( 'another student, with a nonce that passes: refused in words that say nothing of the picture; the nonce asked for is this question\'s of this enrollment',
	array( pic_ask( $PB, $pic_get ), $GLOBALS['nonce'] ), array( 'die:That screenshot is not one you can open.', array( 'wpcpm_report_picture_' . $PA_KEY . '_' . $pic_field ) ) );
ck( 'an address with nothing in it, or with lists where words belong: refused the same way', array( pic_ask( $PA, array() ), pic_ask( $PA, array( 'enrollment' => array( $PA_KEY ), 'field' => array( $pic_field ), 'size' => array( 'small' ) ) ) ), array_fill( 0, 2, 'die:That screenshot is not one you can open.' ) );

// PHP under CLI discards response headers and a success ends the process, so the headers are read off the source.
$pic_source = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-report-pictures.php' );
foreach ( array( "header( 'Content-Type: ' . \$answer['type'] );", "header( 'X-Content-Type-Options: nosniff' );", "default-src 'none'; style-src 'unsafe-inline'; sandbox", "header( 'Cache-Control: private, no-store' );", 'nocache_headers();' ) as $pic_line ) {
	ck( 'the response carries ' . $pic_line, false !== strpos( $pic_source, $pic_line ), true );
}
ck( 'the name a picture is saved under holds nothing that could end the header', array( WPCPM_Report_Pictures::answer( '', '' ) instanceof WP_Error, ( static function () use ( $PA, $PA_KEY, $PA_POST, $COL_STYLE, $pic, $pic_field ) {
	WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( array_merge( $pic, array( 'name' => "a\"b\r\nX: y.png" ) ) ) ) ), 0, 'system' );
	img_new_request();
	$GLOBALS['uid'] = $PA;
	return WPCPM_Report_Pictures::answer( $PA_KEY, $pic_field )['name'];
} )() ), array( true, 'abXy.png' ) );
WPCPM_Enrollments::patch( $PA_POST, array( 'files' => array( $COL_STYLE => array( $pic ) ) ), 0, 'system' );

echo "\n=== A narrow picture, a copy that cannot be made, a file that is gone, and the uninstall ===\n";

$GLOBALS['ceiling'] = array();
img_post( 'handle_save', $PA, array(), array( $COL_LOCAL => png( 500, 300 ) ) );
$pic_narrow = img_files_of( $PA_POST )[ $COL_LOCAL ][0];
$GLOBALS['resize_fails'] = true;
img_post( 'handle_save', $PA, array(), array( $COL_STYLE => png( 900, 600 ) ) );
unset( $GLOBALS['resize_fails'] );
$pic_plain = img_files_of( $PA_POST )[ $COL_STYLE ][0];
ck( 'a picture no wider than the copy, or one whose copy could not be made, has no copy, and the small size answers the whole picture',
	array( isset( $pic_narrow['small'] ), isset( $pic_plain['small'] ), pic_answer( $PA, $PA_KEY, key_of( $COL_LOCAL ), true ), pic_answer( $PA, $PA_KEY, $pic_field, true ) ),
	array( false, false, 'image/png 500x300', 'image/png 900x600' ) );
ck( 'and no temporary file is left behind', glob( get_temp_dir() . 'wpcpm-image-*' ), array() );

WPCPM_Private_Files::forget( $pic_plain['path'] );
$pic_gone = img_control( img_card( $PA, $PA ), $COL_STYLE );
ck( 'a picture whose file is gone is not drawn, and not offered for Remove', array( strpos( $pic_gone, 'wpcpm_report_picture' ), strpos( $pic_gone, '>Remove</button>' ) ), array( false, false ) );

// An uninstall takes the screenshots' folder: what an enrollment names, what none does, and what an entry miscalls.
$pic_agreement = WPCPM_Private_Files::store( '%PDF-1.7 an agreement', 'pdf' );
$pic_orphan    = WPCPM_Private_Files::store( png( 40, 40 ), 'png', 'screenshots' );
WPCPM_Enrollments::patch( $PB_POST, array( 'files' => array( $COL_LOCAL => array( array( 'type' => 'image/png' ) + $pic_agreement, array( 'type' => 'application/pdf' ) + $pic ) ) ), 0, 'system' );
$pic_before = array_values( array_filter( img_stored(), static function ( $path ) { return 0 === strpos( $path, 'screenshots/' ); } ) );
$pic_others = array_values( array_diff( img_stored(), $pic_before ) );
$pic_went   = WPCPM_Report_Pictures::delete_all();
ck( 'the uninstall deletes every screenshot, whatever names it or miscalls it, and leaves every document', array( in_array( $pic_orphan['path'], $pic_before, true ), $pic_went, img_stored() ), array( true, count( $pic_before ), $pic_others ) );
ck( 'the agreement among them, and one a link in the folder led to, the link itself gone', array( in_array( $pic_agreement['path'], $pic_others, true ), in_array( $GLOBALS['pic_linked'][1], img_stored(), true ), is_link( WPCPM_Private_Files::base() . $GLOBALS['pic_linked'][0] ) ), array( true, true, false ) );
img_on_site( false );
$GLOBALS['pic_finished'] = true;

printf( "\n%s (%d checks)\n", $fail ? sprintf( '%d FAILED', $fail ) : 'ALL PASS', $checks );

exit( $fail ? 1 : 0 );
