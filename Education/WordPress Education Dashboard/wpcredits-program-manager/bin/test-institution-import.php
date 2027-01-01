<?php
/**
 * Reading and cleaning an institution's list of students.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **A file that is not UTF-8 is refused, not repaired.** A Latin-1 export is the common way
 *   this arrives and converting it means guessing the source encoding; guessing wrong writes
 *   "FidÃ©litas" onto a record that is then created, synced and printed on a report. Refusing
 *   costs one re-export.
 * - A byte order mark is stripped, because Excel writes one and a parser that does not strip it
 *   reads the first header as `\xEF\xBB\xBFName` and matches nothing.
 * - Semicolons are read as well as commas: Excel exports them in most of the countries this
 *   program runs in, where the comma is the decimal separator.
 * - A quoted field carrying a newline survives, which is what `fgetcsv()` over a stream buys
 *   over splitting on newlines first.
 * - Headers are matched by spelling, not by schema. `Full Name`, `full_name` and `E-Mail` are
 *   things a registry actually exports, and refusing them would send a person back to hand-edit
 *   a header row. An unknown column is listed back, never a reason to refuse a file.
 * - **A name beginning `=`, `+`, `-` or `@` refuses the row.** It is a formula to every
 *   spreadsheet a program manager will open the export in, and it lands in the subject line of
 *   the welcome automation. No real name starts with those.
 * - Mandatory fields refuse the row; optional fields are dropped and named. A mistyped field of
 *   study costs a school one column, not one student.
 * - **An address at example.test, or under it, refuses the row as `email_sample`.** The sample list
 *   a school downloads is one example student at that domain, and a school that sends the file back
 *   unchanged must create nobody. The suite reads the sample's own body with the import's reader to
 *   hold the two together, and a student of the school's in the same file is created as usual.
 * - **Both halves of an in-file duplicate are blocked.** Creating one of the two would be this
 *   plugin deciding which of a school's lines was the real one.
 * - The ceilings refuse before the work: bytes before parsing, rows during it.
 * - A `start_date` or `program` column may agree with the batch or be empty, and disagreeing
 *   refuses the file naming the lines, because the file then describes a different import from
 *   the one the form describes.
 * - Nothing in this file opens a socket, writes a post or creates a record. The suite asserts
 *   that too, by reading the source.
 *
 * Run from the plugin root:  php bin/test-institution-import.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['filters'] = array();

function apply_filters( $tag, $value ) {
	foreach ( isset( $GLOBALS['filters'][ $tag ] ) ? $GLOBALS['filters'][ $tag ] : array() as $callback ) {
		$value = call_user_func( $callback, $value );
	}

	return $value;
}
function add_filter( $tag, $callback, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = $callback; }
function add_action() {}
function do_action() {}
function __( $text, $domain = null ) { return $text; }
function esc_html__( $text, $domain = null ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_url( $url ) { return $url; }
function esc_url_raw( $url ) { return $url; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_email( $email ) { return filter_var( trim( (string) $email ), FILTER_SANITIZE_EMAIL ); }
function is_email( $email ) { return (bool) filter_var( (string) $email, FILTER_VALIDATE_EMAIL ); }

/**
 * The real one strips tags, then control characters, then percent-encoded octets.
 *
 * Close enough here that the difference cannot hide a bug: what the tests turn on is that tabs
 * and newlines are gone by the time a cleaned value is compared, which is exactly what this
 * does, and that the control-character check runs *before* it, which is a property of the code
 * under test rather than of this stub.
 */
function sanitize_text_field( $str ) {
	$str = wp_strip_all_tags( (string) $str );
	$str = preg_replace( '/[\r\n\t ]+/', ' ', $str );

	return trim( (string) $str );
}
function wp_strip_all_tags( $str ) { return strip_tags( (string) $str ); }
function sanitize_textarea_field( $str ) { return (string) $str; }

require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-import.php';

/**
 * Only the two members the import calls, so the suite stays about the import.
 *
 * `wporg_username()` is the real thing's contract, not a re-implementation of its parser: what
 * the import needs from it is a handle out of any of the spellings a school's file carries, and
 * pinning that here would pin the wrong file's behavior. Its own suite owns the parser.
 */
if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) { return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) ); }
		public static function fields() {
			return array(
				'student_record_name' => 'Full Name',
				'student_email'       => 'Email',
				'student_status'      => 'Status',
				'student_institution' => 'Educational Institutions',
				'student_start'       => 'Start Date',
				'student_profile'     => 'WP Profile',
				'report_name'         => 'Name',
				'report_email'        => 'Email',
				'report_status'       => 'Status',
				'report_instituton'   => 'Educational institution',
				'report_profile'      => 'WordPress Profile',
			);
		}
		public static function wporg_username( $raw ) {
			$value = trim( (string) $raw );
			$value = trim( $value, " \t\n\r\0\x0B<>" );
			$value = ltrim( $value, '@' );
			$value = preg_replace( '#^[a-z][a-z0-9+.\-]*://#i', '', $value );
			$value = preg_split( '/[?#]/', $value )[0];

			if ( false !== strpos( $value, '/' ) ) {
				$parts = array_values( array_filter( explode( '/', $value ), 'strlen' ) );

				if ( ! empty( $parts ) && false !== strpos( $parts[0], '.' ) ) {
					array_shift( $parts );
				}

				$parts = array_values( array_diff( $parts, array( 'profile', 'profiles', 'activity', 'badges', 'notifications', 'messages' ) ) );
				$value = ! empty( $parts ) ? array_pop( $parts ) : '';
			}

			// The plugin's own reader drops what a username cannot hold, so a sentence comes back as one word.
			return strtolower( (string) preg_replace( '/[^A-Za-z0-9._\-]/', '', $value ) );
		}
		/** As the plugin reads what a person typed: the username only when it is one whole. */
		public static function typed_username( $raw ) {
			$typed = is_scalar( $raw ) ? trim( (string) $raw ) : '';
			$login = self::wporg_username( $typed );

			if ( '' === $login || strtolower( ltrim( $typed, '@' ) ) === $login ) {
				return $login;
			}

			return 1 === preg_match( '#(?:^|/)@?' . preg_quote( $login, '#' ) . '(?:[/?\#]|$)#i', $typed ) ? $login : '';
		}
	}
}

if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	class WPCPM_Airtable {
		public static function flatten( $value, $glue = ', ' ) {
			return is_array( $value ) ? implode( $glue, array_map( 'strval', $value ) ) : (string) $value;
		}
		public static function link_ids( $value ) {
			return array_values( array_filter( (array) $value, 'strlen' ) );
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Student_Form' ) ) {
	class WPCPM_Institution_Student_Form {
		public static function choices( $name ) {
			return 'field_of_study' === $name
				? array(
					'Technology & Engineering',
					'Design & Creative Media',
					'Languages, Communication & Writing',
					'Business, Marketing & Management',
					'Education & Learning',
					'Natural Sciences & Mathematics',
					'Health & Medicine',
					'Arts & Architecture',
					'Humanities & Social Sciences',
				)
				: array();
		}
	}
}

/**
 * The base and the site, as far as the ladder can see them.
 *
 * `$GLOBALS['records']` is one table's rows; the fake client filters them the way Airtable
 * would, so the formulas the module builds are exercised rather than bypassed. `$GLOBALS['site']`
 * is the accounts `get_user_by()` finds.
 */
$GLOBALS['records'] = array();
$GLOBALS['site']    = array();
$GLOBALS['roster']  = array();
$GLOBALS['queries'] = array();

$GLOBALS['posts']  = array();
$GLOBALS['pmeta']  = array();
$GLOBALS['opts']   = array();
$GLOBALS['next_id'] = 500;
$GLOBALS['now']    = 1788400000;

function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $autoload = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function wp_insert_post( $args, $wp_error = false ) {
	$id = ++$GLOBALS['next_id'];
	$GLOBALS['posts'][ $id ] = (object) array_merge( array( 'ID' => $id, 'post_type' => '', 'post_author' => 0, 'post_status' => '' ), $args );
	return $id;
}
function wp_delete_post( $id, $force = false ) { $gone = isset( $GLOBALS['posts'][ (int) $id ] ); unset( $GLOBALS['posts'][ (int) $id ], $GLOBALS['pmeta'][ (int) $id ] ); return $gone; }
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
// As core's: what is written is unslashed first, at any depth, so words reach it as slashed copies.
function update_post_meta( $id, $k, $v ) { $GLOBALS['pmeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ); return true; }
function get_post_meta( $id, $k, $single = false ) { return isset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $k ] : ''; }
function wp_slash( $v ) { if ( is_array( $v ) ) { return array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
/**
 * `$wpdb` far enough to answer the one query `delete_all()` makes.
 *
 * The lock rows are named after institution record IDs, so there is no list left to walk once
 * the institutions are gone: the real method deletes them by prefix in one statement, and this
 * does the same over the fixture's options.
 */
class Fake_Wpdb {
	public $options = 'wp_options';
	public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
	public function prepare( $sql, $arg ) { return str_replace( '%s', $arg, $sql ); }
	public function query( $sql ) {
		if ( ! preg_match( "/LIKE (.+)%$/", trim( $sql ), $m ) ) { return 0; }
		$prefix = stripcslashes( trim( $m[1] ) );
		$gone   = 0;
		foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
			if ( 0 === strpos( $name, $prefix ) ) { unset( $GLOBALS['opts'][ $name ] ); ++$gone; }
		}
		return $gone;
	}
}
$GLOBALS['wpdb'] = new Fake_Wpdb();

if ( ! class_exists( 'WPCPM_Institution_Request' ) ) {
	/**
	 * The request store, as far as the purge asks it: the request about a list, by the list's batch, with its state
	 * (`$GLOBALS['held_requests']`), answered as the real `held_for_batch()` answers (bin/test-institution-request.php).
	 */
	class WPCPM_Institution_Request {
		public static function held_for_batch( $batch, $open_only = false ) {
			$GLOBALS['held_asked_about'][] = (int) $batch;
			$state = isset( $GLOBALS['held_requests'][ (int) $batch ] ) ? $GLOBALS['held_requests'][ (int) $batch ] : '';
			return '' !== $state && ( ! $open_only || 'open' === $state ) ? 1 : 0;
		}
		public static function settle( $batch, $state ) { $GLOBALS['held_requests'][ (int) $batch ] = (string) $state; }
	}
}
$GLOBALS['held_requests'] = array();

function get_post_time( $format, $gmt = false, $id = 0, $translate = false ) {
	return isset( $GLOBALS['post_time'][ (int) $id ] ) ? $GLOBALS['post_time'][ (int) $id ] : time();
}
function get_posts( $args ) {
	// The record's enrollments are rows of their stand-in, found as the database would find them.
	if ( 'wpcpm_enrollment' === $args['post_type'] ) {
		return WPCPM_Enrollments::query( $args );
	}

	$out = array();

	// A registration is read as a post, as `WPCPM_Student_Registration::held_for()` reads it.
	if ( 'wpcpm_stu_reg' === $args['post_type'] ) {
		$GLOBALS['reads'][] = 'registrations';
	}

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( $post->post_type !== $args['post_type'] ) { continue; }
		$ok = true;

		foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
			if ( get_post_meta( $id, $clause['key'], true ) !== $clause['value'] ) { $ok = false; break; }
		}

		if ( $ok ) { $out[] = 'wpcpm_stu_reg' === $args['post_type'] ? $post : $id; }
	}

	return $out;
}
function register_post_type( $type, $args ) { $GLOBALS['registered'][ $type ] = $args; return true; }
/**
 * The accounts query, as far as the check asks it: one account's ID and address by its address, nothing of its meta.
 * Each query is logged whole, its address masked, so two queries can be compared.
 */
function get_users( $args ) {
	$GLOBALS['reads'][]   = 'users';
	$GLOBALS['queried'][] = array_merge( $args, array( 'search' => '{address}' ) );
	$address              = strtolower( (string) $args['search'] );
	return isset( $GLOBALS['accounts'][ $address ] ) ? array( (object) array( 'ID' => $GLOBALS['accounts'][ $address ], 'user_email' => $address ) ) : array();
}
function wp_hash( $v ) { return md5( (string) $v ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }

require_once __DIR__ . '/../includes/class-wpcpm-ceiling.php';

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_message() {
		return $this->message;
	}
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function get_user_by( $by, $value ) {
	$GLOBALS['reads'][] = 'account';

	// An account the record's checks name by its own ID; the ladder's accounts are all the first.
	if ( isset( $GLOBALS['accounts'][ strtolower( (string) $value ) ] ) ) {
		return (object) array( 'ID' => $GLOBALS['accounts'][ strtolower( (string) $value ) ] );
	}

	return isset( $GLOBALS['site'][ strtolower( (string) $value ) ] ) ? (object) array( 'ID' => 1 ) : false;
}

if ( ! class_exists( 'WPCPM_Roster_Index' ) ) {
	class WPCPM_Roster_Index {
		public static function rows( $record_id ) {
			return isset( $GLOBALS['roster'][ $record_id ] ) ? $GLOBALS['roster'][ $record_id ] : array();
		}
	}
}

/**
 * A client that answers the two formulas this module builds, rather than a canned list.
 *
 * Filtering the fixtures with the formula is what makes the query assertions worth anything: a
 * stub that returned every seeded row whatever was asked would pass just as happily with the
 * formula left empty, which is the bug most worth catching here.
 */
class Fake_Airtable {
	public function formula_in( $field, array $values, $lower = false ) {
		$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
		return empty( $values ) ? '' : 'in:' . $field . ':' . implode( ',', array_map( 'strtolower', $values ) );
	}
	public function formula_contains( $field, array $needles, $lower = true ) {
		$needles = array_values( array_filter( array_map( 'strval', $needles ), 'strlen' ) );
		return empty( $needles ) ? '' : 'has:' . $field . ':' . implode( ',', array_map( 'strtolower', $needles ) );
	}
	public function fetch_all( $table, array $args = array() ) {
		$GLOBALS['queries'][] = array( $table, isset( $args['formula'] ) ? $args['formula'] : '' );

		if ( isset( $GLOBALS['fail_table'] ) && $GLOBALS['fail_table'] === $table ) {
			return new WP_Error( 'airtable', 'the base said no' );
		}

		$formula = isset( $args['formula'] ) ? $args['formula'] : '';
		$rows    = isset( $GLOBALS['records'][ $table ] ) ? $GLOBALS['records'][ $table ] : array();

		if ( '' === $formula ) {
			return array();
		}

		list( $kind, $field, $list ) = explode( ':', $formula, 3 );
		$wanted                      = explode( ',', $list );
		$out                         = array();

		foreach ( $rows as $row ) {
			$cell = isset( $row['fields'][ $field ] ) ? (string) $row['fields'][ $field ] : '';

			foreach ( $wanted as $needle ) {
				$hit = 'in' === $kind
					? strtolower( $cell ) === $needle
					: false !== strpos( strtolower( $cell ), $needle );

				if ( $hit ) {
					$out[] = $row;
					break;
				}
			}
		}

		return $out;
	}
}

// The program map is the compiled tracks' (bin/stubs/compiled-seeds.php): a program cell is matched
// against a track's status and its name.
require_once __DIR__ . '/stubs/compiled-seeds.php';
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fails = 0;
$total = 0;

function ck( $label, $actual, $expected ) {
	global $fails, $total;
	++$total;

	if ( $actual === $expected ) {
		printf( "ok   %s\n", $label );
		return;
	}

	++$fails;
	printf( "FAIL %s\n     got:  %s\n     want: %s\n", $label, var_export( $actual, true ), var_export( $expected, true ) );
}

/** The verdicts of a cleaned list, in file order, so a block reads as one line. */
function verdicts( array $rows ) {
	return array_map(
		function ( $row ) {
			return $row['verdict'];
		},
		$rows
	);
}

/** One cleaned row, by the line it came from. */
function at_line( array $rows, $line ) {
	foreach ( $rows as $row ) {
		if ( (int) $row['line'] === (int) $line ) {
			return $row;
		}
	}

	return array();
}

echo "=== A file is read, whatever the registry exported ===\n";

$csv = "Full Name,E-Mail,WordPress.org profile,Field of study,Tutor\n"
	. "Anna Kowalska,Anna@institution-3.example,https://profiles.wordpress.org/student-one/,Technology & Engineering,Dr Nowak\n"
	. "Bartek Zielinski,bartek@institution-3.example,@student-two,design & creative media,\n";

$parsed = WPCPM_Institution_Import::parse( $csv );

ck( 'the file is accepted', $parsed['ok'], true );
ck( 'both students are read', count( $parsed['rows'] ), 2 );
ck( 'and no column was left unrecognised', $parsed['unknown'], array() );
ck( 'the line number is the file\'s own, so a refusal can name it', $parsed['rows'][0]['line'], 2 );

$rows = WPCPM_Institution_Import::clean_rows( $parsed['rows'] );

ck( 'both rows may be created', verdicts( $rows ), array( 'ok', 'ok' ) );
ck( 'the address is kept as typed', $rows[0]['email'], 'Anna@institution-3.example' );
// Airtable holds addresses as they were typed, and two spellings of one mailbox are one person.
ck( 'and lowercased for comparing', $rows[0]['email_key'], 'anna@institution-3.example' );
ck( 'a profile URL becomes a handle', $rows[0]['handle'], 'student-one' );
ck( 'an @handle becomes the same kind of handle', $rows[1]['handle'], 'student-two' );
// The base holds these as URLs and a school's column holds five spellings of one.
ck( 'and both are stored canonically', $rows[1]['profile'], 'https://profiles.wordpress.org/student-two/' );
ck( 'the field of study is matched however it was cased', $rows[1]['field_of_study'], 'Design & Creative Media' );
ck( 'the tutor is carried', $rows[0]['tutor'], 'Dr Nowak' );
ck( 'and an empty one is not invented', $rows[1]['tutor'], '' );

echo "\n=== What a spreadsheet did to the file on the way ===\n";

// Excel writes one, and a parser that does not strip it reads `\xEF\xBB\xBFFull Name`.
$bom = WPCPM_Institution_Import::parse( "\xEF\xBB\xBFFull Name,Email\nAnna Kowalska,anna@institution-3.example\n" );
ck( 'a byte order mark does not hide the first column', $bom['ok'], true );

// The comma is the decimal separator in most of the countries this program runs in.
$semi = WPCPM_Institution_Import::parse( "Full Name;Email;Tutor\nAnna Kowalska;anna@institution-3.example;Dr Nowak\n" );
ck( 'semicolons are read as a delimiter', $semi['ok'], true );
ck( 'and the cells land in the right columns', $semi['rows'][0]['tutor'], 'Dr Nowak' );
ck( 'the delimiter is reported, for the preview to say', $semi['delimiter'], ';' );

$tabbed = WPCPM_Institution_Import::parse( "Full Name\tEmail\nAnna Kowalska\tanna@institution-3.example\n" );
ck( 'a tab-separated export is read too', count( $tabbed['rows'] ), 1 );

// Valid CSV. Splitting on newlines before parsing would tear this row in half and then complain.
$quoted = WPCPM_Institution_Import::parse( "Full Name,Email,Tutor\n\"Kowalska, Anna\",anna@institution-3.example,\"Dr Nowak\nDepartment of Design\"\n" );
ck( 'a quoted newline does not split the row', count( $quoted['rows'] ), 1 );
ck( 'and the comma inside quotes stays in the name', $quoted['rows'][0]['name'], 'Kowalska, Anna' );

$trailing = WPCPM_Institution_Import::parse( "Full Name,Email\nAnna Kowalska,anna@institution-3.example\n\n\n,\n" );
ck( 'empty rows at the end are dropped rather than named', count( $trailing['rows'] ), 1 );

echo "\n=== Headers, as registries actually write them ===\n";

foreach ( array( 'Full Name', 'full_name', 'FULL-NAME', 'Student', 'Name' ) as $spelling ) {
	$try = WPCPM_Institution_Import::parse( $spelling . ",Email\nAnna Kowalska,anna@institution-3.example\n" );
	ck( sprintf( '"%s" is the name column', $spelling ), $try['ok'] && 'Anna Kowalska' === $try['rows'][0]['name'], true );
}

foreach ( array( 'Email', 'E-Mail', 'e_mail', 'Mail', 'Email Address' ) as $spelling ) {
	$try = WPCPM_Institution_Import::parse( "Name,$spelling\nAnna Kowalska,anna@institution-3.example\n" );
	ck( sprintf( '"%s" is the email column', $spelling ), $try['ok'] && 'anna@institution-3.example' === $try['rows'][0]['email'], true );
}

// A registry that always exports a Notes column should not have to strip it first.
$extra = WPCPM_Institution_Import::parse( "Name,Email,Notes,Semester\nAnna Kowalska,anna@institution-3.example,nothing,2\n" );
ck( 'an unknown column does not refuse the file', $extra['ok'], true );
ck( 'it is listed back so the school can see it was ignored', $extra['unknown'], array( 'Notes', 'Semester' ) );

$no_email = WPCPM_Institution_Import::parse( "Name,Tutor\nAnna Kowalska,Dr Nowak\n" );
ck( 'a file with no email column is refused', $no_email['problem'], 'no_columns' );
ck( 'and the refusal names what is missing', $no_email['detail']['missing'], array( 'email' ) );

// The two a record cannot be created without. Everything else this import reads is optional.
$bare = WPCPM_Institution_Import::parse( "Name,Email\nAnna Kowalska,anna@institution-3.example\n" );
ck( 'name and email alone are a valid file', $bare['ok'], true );

echo "\n=== A file that is not UTF-8 is refused, not repaired ===\n";

// "Fidélitas" as Latin-1. Converting means guessing the source encoding, and guessing wrong
// writes the mangled name onto a record that is then created, synced and printed on a report.
$latin1 = WPCPM_Institution_Import::parse( "Name,Email\nFid\xE9litas,a@example.test\n" );
ck( 'a Latin-1 export is refused', $latin1['problem'], 'not_utf8' );
ck( 'and nothing was read out of it', $latin1['rows'], array() );

$utf8 = WPCPM_Institution_Import::parse( "Name,Email\nFidélitas Ana,ana@institution.example\n" );
ck( 'the same file re-exported is accepted', $utf8['ok'], true );
ck( 'with the accent intact', $utf8['rows'][0]['name'], 'Fidélitas Ana' );

echo "\n=== The ceilings refuse before the work ===\n";

$rows_text = "Name,Email\n";

for ( $i = 0; $i < 301; $i++ ) {
	$rows_text .= sprintf( "Student %d,s%d@example.test\n", $i, $i );
}

$too_many = WPCPM_Institution_Import::parse( $rows_text );
ck( 'over three hundred rows is refused', $too_many['problem'], 'too_many_rows' );
ck( 'and the refusal names the ceiling', $too_many['detail']['max'], 300 );

$big = WPCPM_Institution_Import::parse( "Name,Email\n" . str_repeat( 'x', 300000 ) );
ck( 'a file over the byte ceiling is refused before parsing', $big['problem'], 'too_large' );

ck( 'an empty paste is refused', WPCPM_Institution_Import::parse( "   \n " )['problem'], 'empty' );
ck( 'a header with no rows under it is refused', WPCPM_Institution_Import::parse( "Name,Email\n" )['problem'], 'no_rows' );

echo "\n=== Cleaning: mandatory refuses the row, optional is dropped and named ===\n";

// A formula to Excel, Numbers and Sheets alike. Every program manager exports this list, and
// the name lands in the subject line of the welcome automation.
foreach ( array( '=HYPERLINK("http://x")', '+1+1', '-2', '@SUM(A1)' ) as $attack ) {
	$row = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => $attack, 'email' => 'a@institution.example' ) );
	ck( sprintf( 'a name beginning "%s" refuses the row', substr( $attack, 0, 1 ) ), $row['verdict'], 'invalid' );
	ck( 'naming the reason', in_array( 'name_formula', $row['problems'], true ), true );
}

$piped = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => "Anna|Kowalska", 'email' => 'a@institution.example' ) );
ck( 'a pipe in a name refuses the row', $piped['problems'], array( 'name_control' ) );

// The check has to run before sanitize_text_field(), which removes the very characters it looks
// for. A tab inside a name is a row that was torn out of another table.
$tabbed_name = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => "Anna\tKowalska", 'email' => 'a@institution.example' ) );
ck( 'and so does a tab, which the sanitiser would have removed first', $tabbed_name['problems'], array( 'name_control' ) );

$short = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => 'A', 'email' => 'a@institution.example' ) );
ck( 'a one-character name refuses the row', $short['problems'], array( 'name_length' ) );

$long = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => str_repeat( 'a', 201 ), 'email' => 'a@institution.example' ) );
ck( 'and so does a name over two hundred characters', $long['problems'], array( 'name_length' ) );

$spaced = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => "  Anna   Kowalska  ", 'email' => 'a@institution.example' ) );
ck( 'a name pasted out of a PDF has its spacing collapsed', $spaced['name'], 'Anna Kowalska' );

$bad_email = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => 'Anna Kowalska', 'email' => 'anna@' ) );
ck( 'an address that is not one refuses the row', $bad_email['problems'], array( 'email_invalid' ) );

// **The sample list's example row (1.123.41).** The sample is Ana at example.test, so an address there is the
// example and not a student: an unchanged sample must not be able to create anybody. It is refused as a
// required field is, naming its own reason, with `email` and `email_key` left empty as a failed address leaves
// them. The domain is compared in lower case after the cell is trimmed, and a subdomain of it is the same
// example; a domain that merely ends in the same letters is somebody else's.
foreach ( array( 'ana@example.test', 'Ana@EXAMPLE.TEST', ' ana@example.test ', 'ana@school.example.test' ) as $sample_address ) {
	$sample_row = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => 'Ana Example', 'email' => $sample_address ) );

	ck( sprintf( 'the address "%s" is the sample list\'s and refuses the row', trim( $sample_address ) ), array( $sample_row['verdict'], $sample_row['problems'] ), array( 'invalid', array( 'email_sample' ) ) );
	ck( 'leaving the email and the key it is compared on empty', array( $sample_row['email'], $sample_row['email_key'] ), array( '', '' ) );
}

foreach ( array( 'ana@example.com', 'ana@institution.example', 'ana@myexample.test', 'ana@example.test.example' ) as $own_address ) {
	$own_row = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => 'Ana Example', 'email' => $own_address ) );

	ck( sprintf( 'the address "%s" is not the sample list\'s and the row is ok', $own_address ), array( $own_row['verdict'], $own_row['problems'] ), array( 'ok', array() ) );
}

$sample_nameless = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => '', 'email' => 'ana@example.test' ) );
ck( 'a row that is wrong in two ways is told both', $sample_nameless['problems'], array( 'name_missing', 'email_sample' ) );

$no_name = WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => '', 'email' => 'a@institution.example' ) );
ck( 'a missing name refuses the row', $no_name['problems'], array( 'name_missing' ) );

// Optional from here down: the school loses a column, never the student.
$bad_study = WPCPM_Institution_Import::clean_row(
	array( 'line' => 2, 'name' => 'Anna Kowalska', 'email' => 'a@institution.example', 'field_of_study' => 'Rocket Surgery' )
);
ck( 'an unknown field of study does not refuse the row', $bad_study['verdict'], 'ok' );
// create_records() sends no typecast, so a value spelled any other way is a 422 for the record.
ck( 'the field is dropped rather than sent', $bad_study['field_of_study'], '' );
ck( 'and the school is told which column went', $bad_study['warnings'], array( 'field_of_study_unknown' ) );

$bad_profile = WPCPM_Institution_Import::clean_row(
	array( 'line' => 2, 'name' => 'Anna Kowalska', 'email' => 'a@institution.example', 'profile' => 'not a profile at all' )
);
ck( 'an unreadable profile does not refuse the row', $bad_profile['verdict'], 'ok' );
ck( 'but is named, or a column of them would go unnoticed', $bad_profile['warnings'], array( 'profile_unreadable' ) );

$bad_tutor = WPCPM_Institution_Import::clean_row(
	array( 'line' => 2, 'name' => 'Anna Kowalska', 'email' => 'a@institution.example', 'tutor' => '=cmd()' )
);
ck( 'a formula in the tutor column is dropped, not refused', $bad_tutor['verdict'], 'ok' );
ck( 'and named', $bad_tutor['warnings'], array( 'tutor_rejected' ) );

$long_tutor = WPCPM_Institution_Import::clean_row(
	array( 'line' => 2, 'name' => 'Anna Kowalska', 'email' => 'a@institution.example', 'tutor' => str_repeat( 'a', 121 ) )
);
ck( 'a paragraph in the tutor column is dropped too', $long_tutor['tutor'], '' );
ck( 'and named', $long_tutor['warnings'], array( 'tutor_too_long' ) );

// 1.123.160: what was typed is kept beside the reason, so the check can say it; the codes stay as they were.
$typed_row = static function ( array $cells ) {
	return WPCPM_Institution_Import::clean_row( array( 'line' => 2, 'name' => 'Ana Example', 'email' => 'ana@institution.example' ) + $cells );
};
ck( 'a row with nothing left out keeps nothing', $typed_row( array( 'field_of_study' => 'health & medicine', 'tutor' => 'Tutor Example', 'profile' => '@anaexample' ) )['left_out'], array() );
$three = $typed_row( array( 'field_of_study' => ' Law  and ships ', 'tutor' => '=Tutor <b>Example</b>', 'profile' => 'https://profiles.wordpress.org/' ) );
ck( 'each detail left out is kept as it was typed, by its reason', $three['left_out'], array( 'profile_unreadable' => 'https://profiles.wordpress.org/', 'field_of_study_unknown' => 'Law and ships', 'tutor_formula' => '=Tutor <b>Example</b>' ) );
ck( 'and the row is still ready to create', array( $three['verdict'], $three['problems'], count( $three['warnings'] ) ), array( 'ok', array(), 3 ) );
ck( 'a tutor with a line break in it has a reason of its own, and is kept on one line', $typed_row( array( 'tutor' => "Tutor\nExample" ) )['left_out'], array( 'tutor_control' => 'Tutor Example' ) );
// The reader of a profile on record drops what a username cannot hold, so words, or another site's address, came back as
// somebody's username and were saved as the student's profile.
foreach ( array( 'Ana Example', 'none yet', 'https://www.linkedin.com/in/ana-example', 'ana.example.com/about', 'profiles.wordpress.org' ) as $no_profile ) {
	$refused_profile = $typed_row( array( 'profile' => $no_profile ) );
	ck( 'not a WordPress.org profile, so it is left out and said, and no username is made of it: ' . $no_profile, array( $refused_profile['profile'], $refused_profile['handle'] ?? '', $refused_profile['left_out'] ), array( '', '', array( 'profile_unreadable' => $no_profile ) ) );
}
foreach ( array( 'anaexample', '@AnaExample', 'profiles.wordpress.org/anaexample', 'https://profiles.wordpress.org/anaexample/', '<http://profiles.wordpress.org/AnaExample/profile/>' ) as $a_profile ) {
	$kept_profile = $typed_row( array( 'profile' => $a_profile ) );
	ck( 'a WordPress.org username or profile address is kept as one address: ' . $a_profile, array( $kept_profile['profile'], $kept_profile['left_out'] ), array( 'https://profiles.wordpress.org/anaexample/', array() ) );
}
$paragraph = $typed_row( array( 'tutor' => str_repeat( 'a', 121 ) ) )['left_out'];
ck( 'a text too long to be a tutor is kept by its first 120 characters', $paragraph, array( 'tutor_too_long' => str_repeat( 'a', 120 ) . '...' ) );

echo "\n=== A person listed twice blocks both lines ===\n";

$dupes = WPCPM_Institution_Import::clean_rows(
	WPCPM_Institution_Import::parse(
		"Name,Email,Profile\n"
		. "Anna Kowalska,anna@institution-3.example,\n"
		. "Bartek Zielinski,bartek@institution-3.example,\n"
		. "Anna Kowalska,ANNA@institution-3.example,\n"
	)['rows']
);

// Creating one of the two would be this plugin deciding which of a school's lines was real.
ck( 'both halves of a repeated address are blocked', verdicts( $dupes ), array( 'duplicate-file', 'ok', 'duplicate-file' ) );
ck( 'the first names the line of the second', at_line( $dupes, 2 )['duplicate_of'], 4 );
ck( 'and the second names the first', at_line( $dupes, 4 )['duplicate_of'], 2 );

// Two addresses, one person: a handle is as much an identity here as a mailbox is.
$handles = WPCPM_Institution_Import::clean_rows(
	WPCPM_Institution_Import::parse(
		"Name,Email,Profile\n"
		. "Anna Kowalska,anna@institution-3.example,https://profiles.wordpress.org/student-one/\n"
		. "Anna Kowalska,a.kowalska@institution-3.example,@student-one\n"
	)['rows']
);
ck( 'one handle under two addresses blocks both', verdicts( $handles ), array( 'duplicate-file', 'duplicate-file' ) );

// A row refused for its own reasons is not also called somebody's duplicate: the second label
// would bury the reason it was actually refused.
$mixed = WPCPM_Institution_Import::clean_rows(
	WPCPM_Institution_Import::parse(
		"Name,Email\n"
		. "=cmd(),anna@institution-3.example\n"
		. "Anna Kowalska,anna@institution-3.example\n"
	)['rows']
);
ck( 'an invalid row keeps its own verdict', verdicts( $mixed ), array( 'invalid', 'ok' ) );

echo "\n=== The file must describe the import the form describes ===\n";

$batch = array( 'status' => 'In Sensei', 'start' => '2026-09-07' );

$agrees = WPCPM_Institution_Import::parse(
	"Name,Email,Start date,Program\n"
	. "Anna Kowalska,anna@institution-3.example,2026-09-07,In Sensei\n",
	$batch
);
ck( 'a file repeating the batch values is accepted', $agrees['ok'], true );
// They are properties of the batch, chosen on the form; a row never carries its own.
ck( 'and neither column reaches the row', isset( $agrees['rows'][0]['program'] ) || isset( $agrees['rows'][0]['start_date'] ), false );

$by_label = WPCPM_Institution_Import::parse(
	"Name,Email,Program\nAnna Kowalska,anna@institution-3.example,WordPress Credits Program 150h\n",
	$batch
);
ck( 'the program may be named as the program calls it', $by_label['ok'], true );

$blank_cols = WPCPM_Institution_Import::parse(
	"Name,Email,Start date,Program\nAnna Kowalska,anna@institution-3.example,,\n",
	$batch
);
ck( 'empty agrees with anything, so an always-exported column is harmless', $blank_cols['ok'], true );

$disagrees = WPCPM_Institution_Import::parse(
	"Name,Email,Start date\n"
	. "Anna Kowalska,anna@institution-3.example,2026-09-07\n"
	. "Bartek Zielinski,bartek@institution-3.example,2027-02-01\n",
	$batch
);
// Not a row-level problem to be cleaned away: one of the two descriptions is wrong, and only
// the person who wrote them can say which.
ck( 'a row disagreeing refuses the file', $disagrees['problem'], 'batch_mismatch' );
ck( 'naming the line', $disagrees['detail']['lines'], array( 3 ) );

$no_batch = WPCPM_Institution_Import::parse( "Name,Email,Start date\nAnna Kowalska,anna@institution-3.example,2027-02-01\n" );
ck( 'with no batch to check against, the column is simply ignored', $no_batch['ok'], true );

echo "\n=== The spellings are a filter, because registries differ ===\n";

add_filter(
	'wpcpm_import_aliases',
	function ( $aliases ) {
		$aliases['name'][] = 'apellidos_y_nombre';
		return $aliases;
	}
);

$filtered = WPCPM_Institution_Import::parse( "Apellidos y Nombre,Email\nAnna Kowalska,anna@institution-3.example\n" );
ck( 'a site can teach it a registry\'s own header', $filtered['ok'], true );
$GLOBALS['filters']['wpcpm_import_aliases'] = array();

echo "\n=== The ladder: what the base and this site already know ===\n";

$HERE      = 'recHERE000000001';
$ELSEWHERE = 'recELSE000000001';
$SETTINGS  = array( 'students_table' => 'tblStudents', 'reports_table' => 'tblReports' );

/** Seed the base, the site and this institution's roster, then run one file through the ladder. */
function ladder( $csv, $students = array(), $reports = array(), $site = array(), $roster = array() ) {
	global $HERE, $SETTINGS;

	$GLOBALS['records'] = array( 'tblStudents' => $students, 'tblReports' => $reports );
	$GLOBALS['site']    = array_flip( array_map( 'strtolower', $site ) );
	$GLOBALS['roster']  = array( $HERE => $roster );
	$GLOBALS['queries'] = array();
	unset( $GLOBALS['fail_table'] );

	$rows = WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $csv )['rows'] );

	return WPCPM_Institution_Import::check_against_base( $rows, $HERE, new Fake_Airtable(), $SETTINGS );
}

/** One Airtable record, in the shape the client returns. */
function rec( $id, array $fields ) {
	return array( 'id' => $id, 'fields' => $fields );
}

$one = "Name,Email\nAnna Kowalska,anna@institution-3.example\n";

// Their own list, so they are told about it in full: this is the school's own roster and
// nothing about it is a fact about anybody else.
$here = ladder(
	$one,
	array( rec( 'recS1', array( 'Full Name' => 'Anna Kowalska', 'Email' => 'Anna@institution-3.example', 'Status' => 'In Sensei', 'Start Date' => '2026-02-01', 'Educational Institutions' => array( $HERE ) ) ) )
);

ck( 'a student already on this roster is named as such', $here[0]['verdict'], 'exists-here' );
ck( 'with the name the base holds', $here[0]['detail']['name'], 'Anna Kowalska' );
ck( 'their status', $here[0]['detail']['status'], 'In Sensei' );
ck( 'and when they started', $here[0]['detail']['start'], '2026-02-01' );
// The address is matched as a mailbox, not as a spelling: the base holds it as it was typed.
ck( 'the address matched despite its casing', $here[0]['detail']['record'], 'recS1' );

// Half a record: a reports row on this institution with no Students row behind it. The school
// is not being kept from anything, so the blank refusal would be untrue as well as unhelpful.
$half = ladder(
	$one,
	array(),
	array( rec( 'recR1', array( 'Name' => 'Anna Kowalska', 'Email' => 'anna@institution-3.example', 'Status' => 'In Sensei', 'Educational institution' => array( $HERE ) ) ) )
);
ck( 'a reports row on this institution is also "already here"', $half[0]['verdict'], 'exists-here' );
ck( 'flagged as the half-made record it is', $half[0]['detail']['reports_only'], true );

echo "\n=== Everything else gets one answer, and one only ===\n";

// The four ways a row can hit something outside this school. The institution must not be able
// to tell them apart: three hundred addresses pasted in would otherwise answer three hundred
// questions about who is in the program.
$causes = array(
	'another institution' => ladder( $one, array( rec( 'recS2', array( 'Full Name' => 'Anna Kowalska', 'Email' => 'anna@institution-3.example', 'Status' => 'In Sensei', 'Educational Institutions' => array( $ELSEWHERE ) ) ) ) ),
	'no institution'      => ladder( $one, array( rec( 'recS3', array( 'Full Name' => 'Anna Kowalska', 'Email' => 'anna@institution-3.example', 'Status' => 'Interested', 'Educational Institutions' => array() ) ) ) ),
	'a reports row'       => ladder( $one, array(), array( rec( 'recR2', array( 'Name' => 'Anna K', 'Email' => 'anna@institution-3.example', 'Educational institution' => array( $ELSEWHERE ) ) ) ) ),
	'an account here'     => ladder( $one, array(), array(), array( 'anna@institution-3.example' ) ),
);

foreach ( $causes as $what => $result ) {
	ck( sprintf( 'a hit at %s blocks the row', $what ), $result[0]['verdict'], 'blocked' );
	// The whole point: nothing about where the hit was reaches the row the school will read.
	ck( sprintf( 'and tells the school nothing about it (%s)', $what ), $result[0]['detail'], array() );
}

$reasons = array_map(
	function ( $result ) {
		return $result[0]['manager_reason'];
	},
	$causes
);
// A program manager does get the difference, on the batch and not on the school's screen.
ck( 'a program manager is told which it was, and the four differ', count( array_unique( $reasons ) ), 4 );

// The profile is an identity too. A student enrolled elsewhere under another address is found
// by their handle, and the row is blocked exactly as if the address had matched.
$by_handle = ladder(
	"Name,Email,Profile\nAnna Kowalska,new.address@institution-3.example,@student-one\n",
	array( rec( 'recS4', array( 'Full Name' => 'Anna Kowalska', 'Email' => 'other@example.test', 'WP Profile' => 'https://profiles.wordpress.org/student-one/', 'Educational Institutions' => array( $ELSEWHERE ) ) ) )
);
ck( 'a handle already on a record blocks the row', $by_handle[0]['verdict'], 'blocked' );
ck( 'saying no more than the others do', $by_handle[0]['detail'], array() );

// FIND() is a substring test, so the base answers with candidates. `student-three` inside
// `other-student-three` is exactly the false positive that would block an innocent row, and PHP
// is what throws it out.
$substring = ladder(
	"Name,Email,Profile\nAnn Nowak,ann@institution-3.example,@student-three\n",
	array( rec( 'recS5', array( 'Full Name' => 'Joanna Lis', 'Email' => 'joanna@example.test', 'WP Profile' => 'https://profiles.wordpress.org/other-student-three/', 'Educational Institutions' => array( $ELSEWHERE ) ) ) )
);
ck( 'a handle inside a longer one is not a match', $substring[0]['verdict'], 'ok' );

// The same person, written three ways. None of the spellings can defeat the comparison,
// because both sides go through the normalizer the file went through.
foreach ( array( 'profiles.wordpress.org/student-one', 'https://profiles.wordpress.org/Student-One/', 'student-one' ) as $spelling ) {
	$variant = ladder(
		"Name,Email,Profile\nAnna Kowalska,fresh@institution-3.example,@student-one\n",
		array( rec( 'recS6', array( 'Full Name' => 'Anna Kowalska', 'Email' => 'other@example.test', 'WP Profile' => $spelling, 'Educational Institutions' => array( $ELSEWHERE ) ) ) )
	);
	ck( sprintf( 'the URL written as "%s" still matches', $spelling ), $variant[0]['verdict'], 'blocked' );
}

// Two characters is most of the base. Asking is a request spent to throw every row away again.
$short = ladder( "Name,Email,Profile\nAnna Kowalska,anna@institution-3.example,@an\n" );
$asked = array_filter( $GLOBALS['queries'], function ( $q ) { return 0 === strpos( $q[1], 'has:' ); } );
ck( 'a handle under three characters is not searched for', $asked, array() );

echo "\n=== A resemblance warns; it does not refuse ===\n";

$near = ladder(
	"Name,Email\nanna  kowalska,fresh@institution-3.example\n",
	array(), array(), array(),
	array( array( 'name' => 'Anna Kowalska', 'email_key' => 'anna@institution-3.example' ) )
);
// Two people at one university do share a name, and refusing on a resemblance would make the
// school argue with a robot about it.
ck( 'a name already on the roster is a warning, not a block', $near[0]['verdict'], 'near-name' );
ck( 'and names who it resembles', $near[0]['detail']['near'], 'Anna Kowalska' );

$unlike = ladder(
	"Name,Email\nAnna Kowalska-Nowak,fresh@institution-3.example\n",
	array(), array(), array(),
	array( array( 'name' => 'Anna Kowalska', 'email_key' => 'anna@institution-3.example' ) )
);
ck( 'a different name is not a resemblance', $unlike[0]['verdict'], 'ok' );

echo "\n=== What the ladder does not do ===\n";

// Rows the cleaner already refused are not looked up: they are not going to be created, and
// asking about them spends requests to change nothing.
$skipped = ladder( "Name,Email\n=cmd(),anna@institution-3.example\n" );
ck( 'an invalid row keeps its verdict', $skipped[0]['verdict'], 'invalid' );
ck( 'and nothing was asked about it', $GLOBALS['queries'], array() );

$clean = ladder( $one );
ck( 'a row nothing knows about is ready to create', $clean[0]['verdict'], 'ok' );

// One request per table per chunk, and the address list is in the formula: a stub that ignored
// the formula would pass every assertion above with the query left empty.
ck( 'two tables were asked, students and reports, by address', count( $GLOBALS['queries'] ), 2 );
ck( 'and the address was in the query', $GLOBALS['queries'][0][1], 'in:Email:anna@institution-3.example' );

// The first error stops the ladder rather than a verdict being guessed from half an answer.
$GLOBALS['fail_table'] = 'tblReports';
$rows                  = WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $one )['rows'] );
$errored               = WPCPM_Institution_Import::check_against_base( $rows, $HERE, new Fake_Airtable(), $SETTINGS );
ck( 'an error from the base is returned, not swallowed', is_wp_error( $errored ), true );
unset( $GLOBALS['fail_table'] );

echo "\n=== The batch: staged, read, cancelled ===\n";

$GLOBALS['posts'] = array();
$GLOBALS['pmeta'] = array();

$staged = WPCPM_Institution_Import::stage(
	$HERE,
	7,
	array( 'status' => 'In Sensei', 'start' => '2026-09-07', 'end' => '', 'confirmed' => true ),
	WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $one )['rows'] ),
	array( 'Notes' )
);

ck( 'staging answers with a post ID', $staged > 0, true );

$read = WPCPM_Institution_Import::batch( $staged );

ck( 'the batch knows its institution', $read['institution'], $HERE );
ck( 'and starts staged', $read['state'], 'staged' );
ck( 'the member who ran it is the author', $read['author'], 7 );
ck( 'the batch-wide answers are kept', $read['values']['start'], '2026-09-07' );
ck( 'so are the rows', count( $read['rows'] ), 1 );
ck( 'and the columns nobody read', $read['unknown'], array( 'Notes' ) );

// A post title is the one field of a private post that tends to escape into an admin list or
// a search result, and this one is read by nobody: the screen renders the rows.
ck( 'no student name is in the post title', false !== strpos( $GLOBALS['posts'][ $staged ]->post_title, 'Anna' ), false );
ck( 'and the post is private', $GLOBALS['posts'][ $staged ]->post_status, 'private' );

// One at a time, so a school cannot stage six lists and confirm them in an order nobody meant.
ck( 'the institution has one in hand', WPCPM_Institution_Import::active_for( $HERE ), $staged );
ck( 'and another institution has none', WPCPM_Institution_Import::active_for( $ELSEWHERE ), 0 );
ck( 'staged_for() is gone: active_for() is the one question the screen and the check ask', method_exists( 'WPCPM_Institution_Import', 'staged_for' ), false );

ck( 'a staged batch can be cancelled', WPCPM_Institution_Import::cancel( $staged ), true );
ck( 'and is gone afterwards', WPCPM_Institution_Import::batch( $staged ), null );

// Post meta unslashes what it is handed, as core's does, and the file's rows and headers reach
// it unslashed: a name or a header keeps a backslash only when the batch is written slashed.
$typed_name   = 'Anna C:\drafts, two \\\\ in a row, "Kowalska"';
$typed_header = 'Notes C:\drafts, two \\\\ in a row, "extra"';
$typed_batch  = WPCPM_Institution_Import::stage(
	$HERE,
	7,
	array( 'status' => 'In Sensei', 'start' => '2026-09-07', 'end' => '', 'confirmed' => true ),
	WPCPM_Institution_Import::clean_rows( array( array( 'line' => 2, 'name' => $typed_name, 'email' => 'anna@institution-3.example' ) ) ),
	array( $typed_header )
);
$typed_read   = WPCPM_Institution_Import::batch( $typed_batch );
ck( 'a staged row keeps the name exactly as the file holds it', $typed_read['rows'][0]['name'] ?? null, $typed_name );
ck( 'and the columns nobody read keep theirs', $typed_read['unknown'] ?? null, array( $typed_header ) );
WPCPM_Institution_Import::cancel( $typed_batch );

// A batch being created has records in Airtable behind it. Deleting the post would leave them
// with nothing on this site that remembers why they exist, and their Site import key pointing
// at a batch that is gone.
$creating = WPCPM_Institution_Import::stage( $HERE, 7, array(), array(), array() );
update_post_meta( $creating, WPCPM_Institution_Import::META_STATE, 'creating' );
ck( 'a batch being created cannot be cancelled', WPCPM_Institution_Import::cancel( $creating ), false );
ck( 'and is still there', WPCPM_Institution_Import::batch( $creating )['state'], 'creating' );

// Eighteen characters. register_post_type() refuses a name over twenty and returns a WP_Error
// nothing reads, so an over-long name is a type that silently does not exist.
ck( 'the post type name fits inside the twenty WordPress allows', strlen( WPCPM_Institution_Import::POST_TYPE ) <= 20, true );

echo "\n=== The ceilings refuse before the work ===\n";

$GLOBALS['opts'] = array();

// A person correcting a file and trying again does it two or three times.
$checks = array();
for ( $i = 0; $i < 6; $i++ ) {
	$checks[] = WPCPM_Institution_Import::may_check( $HERE )['ok'];
}
ck( 'five checks an hour are allowed and the sixth is not', $checks, array( true, true, true, true, true, false ) );
ck( 'and the refusal is named', WPCPM_Institution_Import::may_check( $HERE )['problem'], 'too_often' );
// One school running out says nothing about another.
ck( 'another institution is unaffected', WPCPM_Institution_Import::may_check( $ELSEWHERE )['ok'], true );

$GLOBALS['opts'] = array();
ck( 'a file of two hundred rows fits the day', WPCPM_Institution_Import::claim_rows( $HERE, 200 )['ok'], true );
ck( 'and so does a second', WPCPM_Institution_Import::claim_rows( $HERE, 200 )['ok'], true );
// All of them or none: a batch that would cross the line is refused whole, rather than let
// part way in and stopped in the middle with half a school's term created.
ck( 'a third that would cross the line is refused whole, in the words that say to send fewer, since rows are left', array( WPCPM_Institution_Import::claim_rows( $HERE, 300 )['ok'], WPCPM_Institution_Import::claim_rows( $HERE, 300 )['problem'] ), array( false, 'rows_today' ) );
ck( 'the day is untouched by that refusal', WPCPM_Institution_Import::rows_used( $HERE ), 400 );
ck( 'and what does fit is still allowed', WPCPM_Institution_Import::claim_rows( $HERE, 200 )['ok'], true );

// Once the day is full, a check is refused before a byte is parsed rather than after.
ck( 'a full day refuses the next check up front, in the words that do not say to send fewer', WPCPM_Institution_Import::may_check( $HERE )['problem'], 'rows_full' );
ck( 'and so does a list counted on a full day', WPCPM_Institution_Import::claim_rows( $HERE, 1 )['problem'], 'rows_full' );

echo "\n=== Each account has ceilings of its own, beside the school's ===\n";

ck( 'one account has the school\'s numbers, defined from them: five checks an hour and six hundred rows a day', array( WPCPM_Institution_Import::MEMBER_CHECKS_PER_HOUR, WPCPM_Institution_Import::MEMBER_ROWS_PER_DAY, WPCPM_Institution_Import::MEMBER_CHECKS_PER_HOUR === WPCPM_Institution_Import::CHECKS_PER_HOUR, WPCPM_Institution_Import::MEMBER_ROWS_PER_DAY === WPCPM_Institution_Import::ROWS_PER_DAY ), array( 5, 600, true, true ) );
$source_now = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-import.php' );
ck( 'and they are the school\'s constants, so they cannot drift', array( false !== strpos( $source_now, 'const MEMBER_CHECKS_PER_HOUR = self::CHECKS_PER_HOUR;' ), false !== strpos( $source_now, 'const MEMBER_ROWS_PER_DAY = self::ROWS_PER_DAY;' ) ), array( true, true ) );

$THIRD = 'recTHIRD00000001';

// What the account's ceiling still does: one account checking for two schools is held to five in all.
$GLOBALS['opts'] = array();
$by_one          = array();
foreach ( array( $HERE, $HERE, $HERE, $ELSEWHERE, $ELSEWHERE, $THIRD ) as $school ) {
	$by_one[] = WPCPM_Institution_Import::may_check( $school, 21 )['ok'];
}
ck( 'an account that checks for two schools is held to five checks an hour in all, and its sixth, at a third school, is refused', array( $by_one, WPCPM_Institution_Import::may_check( $THIRD, 21 )['problem'] ), array( array( true, true, true, true, true, false ), 'member_too_often' ) );
ck( 'while another member of the first school still passes, to the school\'s five', array( WPCPM_Institution_Import::may_check( $HERE, 22 )['ok'], WPCPM_Institution_Import::may_check( $HERE, 22 )['ok'] ), array( true, true ) );
ck( 'the school\'s sixth is refused for a third member, whose own place is given back', array( WPCPM_Institution_Import::may_check( $HERE, 23 )['problem'], WPCPM_Ceiling::count( WPCPM_Institution_Import::member_key( 'import-check', 23 ), HOUR_IN_SECONDS ) ), array( 'too_often', 0 ) );

// The school's own ceilings, as they were: five checks an hour whoever asks.
$GLOBALS['opts'] = array();
$by_five         = array();
for ( $i = 1; $i <= 6; $i++ ) {
	$by_five[] = WPCPM_Institution_Import::may_check( $HERE, 30 + $i )['ok'];
}
ck( 'five checks an hour from five members are the school\'s five, and a sixth member is refused', $by_five, array( true, true, true, true, true, false ) );

// One coordinator, one school: a list of three hundred checked, corrected and checked again fits the day.
$GLOBALS['opts'] = array();
ck( 'one account at one school checks three hundred rows and the same three hundred again', array( WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 )['ok'], WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 )['ok'] ), array( true, true ) );

$GLOBALS['opts'] = array();
ck( 'an account that checks for two schools is held to six hundred rows a day in all', array( WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 )['ok'], WPCPM_Institution_Import::claim_rows( $ELSEWHERE, 300, 21 )['ok'], WPCPM_Institution_Import::claim_rows( $THIRD, 1, 21 )['problem'] ), array( true, true, 'member_rows_full' ) );
ck( 'its next check is refused up front, under the same code for a full day', WPCPM_Institution_Import::may_check( $THIRD, 21 )['problem'], 'member_rows_full' );
ck( 'and the refused row took nothing of the third school\'s day', WPCPM_Institution_Import::rows_used( $THIRD ), 0 );
ck( 'an account with rows left is refused a list larger than them, and a list that fits passes', array( WPCPM_Institution_Import::claim_rows( $ELSEWHERE, 250, 24 )['ok'], WPCPM_Institution_Import::claim_rows( $THIRD, 300, 24 )['ok'], WPCPM_Institution_Import::claim_rows( $THIRD, 100, 24 )['problem'], WPCPM_Institution_Import::claim_rows( $THIRD, 50, 24 )['ok'] ), array( true, true, 'member_rows_today', true ) );
ck( 'the school\'s six hundred still hold over its members, and a list refused by them gives the member\'s rows back', array( WPCPM_Institution_Import::claim_rows( $HERE, 300, 22 )['ok'], WPCPM_Institution_Import::claim_rows( $HERE, 1, 23 )['problem'], WPCPM_Ceiling::count( WPCPM_Institution_Import::member_key( 'import-rows', 23 ), DAY_IN_SECONDS ), WPCPM_Institution_Import::rows_used( $HERE ) ), array( true, 'rows_full', 0, 600 ) );
ck( 'with no account named the school\'s ceilings are the only ones, as before', WPCPM_Institution_Import::claim_rows( 'recFOURTH0000001', 400 )['ok'], true );

echo "\n=== A day of many rows that could not be imported is noted in the school's history ===\n";

if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
	class WPCPM_Institution_Audit {
		const GROUND_MANAGER = 'manager';
		const GROUND_MEMBER  = 'member';
		const EVIDENCE_LIVE  = 'live';
		public static function record( array $entry ) { $GLOBALS['audit'][] = $entry; return count( $GLOBALS['audit'] ); }
	}
}

/** Checked rows: `$blocked` that could not be imported among `$fine` that could, each with a name and an address. */
function checked_rows( $blocked, $fine = 0 ) {
	static $n = 0;
	$rows = array();
	for ( $i = 0; $i < $blocked + $fine; $i++ ) {
		++$n;
		$rows[] = array(
			'line'           => $i + 2,
			'name'           => 'Invented Person ' . $n,
			'email'          => 'person' . $n . '@example.edu',
			'email_key'      => 'person' . $n . '@example.edu',
			'verdict'        => $i < $blocked ? WPCPM_Institution_Import::BLOCKED : WPCPM_Institution_Import::OK,
			'manager_reason' => $i < $blocked ? 'account on this site' : '',
		);
	}
	return $rows;
}

$GLOBALS['opts']  = array();
$GLOBALS['audit'] = array();
WPCPM_Institution_Import::note_unimportable( $HERE, 21, checked_rows( 15, 40 ), 'member' );
WPCPM_Institution_Import::note_unimportable( $HERE, 22, checked_rows( 5 ), 'member' );
ck( 'twenty rows in a day that could not be imported write nothing; rows that could are not counted', array( WPCPM_Institution_Import::unimportable_today( $HERE ), $GLOBALS['audit'] ), array( 20, array() ) );
WPCPM_Institution_Import::note_unimportable( $HERE, 22, checked_rows( 1, 3 ), 'member' );
$noted = $GLOBALS['audit'][0] ?? array();
ck( 'the twenty-first writes one row to the school\'s history, naming the account whose list passed twenty', array( count( $GLOBALS['audit'] ), $noted['kind'] ?? null, $noted['institution'] ?? null, $noted['actor'] ?? null, $noted['subject'] ?? null, $noted['ground'] ?? null, $noted['data'] ?? null ), array( 1, WPCPM_Institution_Import::LOG_UNIMPORTABLE, $HERE, 22, '22', 'member', array( 'rows' => 21, 'user' => 22 ) ) );
ck( 'saying how many in the history\'s words', $noted['message'] ?? null, '21 rows of that day\'s lists could not be imported by the time of this check.' );
$row_text = serialize( $noted );
ck( 'the row holds no student\'s address and no name', array( strpos( $row_text, '@' ), stripos( $row_text, 'Invented' ), stripos( $row_text, 'example.edu' ) ), array( false, false, false ) );
WPCPM_Institution_Import::note_unimportable( $HERE, 21, checked_rows( 30 ), 'member' );
ck( 'a second list the same day writes no second row, though it is counted', array( count( $GLOBALS['audit'] ), WPCPM_Institution_Import::unimportable_today( $HERE ) ), array( 1, 51 ) );
WPCPM_Institution_Import::note_unimportable( $ELSEWHERE, 9, checked_rows( 21 ), 'manager' );
ck( 'another school counts its own, and its row says the Administrator\'s ground it was checked on', array( count( $GLOBALS['audit'] ), $GLOBALS['audit'][1]['institution'] ?? null, $GLOBALS['audit'][1]['ground'] ?? null, $GLOBALS['audit'][1]['data'] ?? null ), array( 2, $ELSEWHERE, 'manager', array( 'rows' => 21, 'user' => 9 ) ) );
WPCPM_Ceiling::for_tests( static function () { return time() + DAY_IN_SECONDS; } );
WPCPM_Institution_Import::note_unimportable( $HERE, 21, checked_rows( 20 ), 'member' );
$next_day = count( $GLOBALS['audit'] );
WPCPM_Institution_Import::note_unimportable( $HERE, 21, checked_rows( 1 ), 'member' );
ck( 'the next day counts afresh, and writes its own row once it passes twenty', array( $next_day, count( $GLOBALS['audit'] ), $GLOBALS['audit'][2]['data']['rows'] ?? null ), array( 2, 3, 21 ) );
WPCPM_Ceiling::for_tests( null );
$GLOBALS['opts']  = array();
$GLOBALS['audit'] = array();
WPCPM_Institution_Import::note_unimportable( $THIRD, 21, checked_rows( 40 ), 'member' );
ck( 'a single list of forty writes the one row at forty, in the same words', array( count( $GLOBALS['audit'] ), $GLOBALS['audit'][0]['data']['rows'] ?? null, $GLOBALS['audit'][0]['message'] ?? null ), array( 1, 40, '40 rows of that day\'s lists could not be imported by the time of this check.' ) );
$GLOBALS['opts'] = array();
ck( 'a list with none that could not be imported counts nothing and writes nothing', array( WPCPM_Institution_Import::note_unimportable( $HERE, 21, checked_rows( 0, 25 ), 'member' ), WPCPM_Institution_Import::unimportable_today( $HERE ) ), array( false, 0 ) );

echo "\n=== A list of names is not kept forever ===\n";

/**
 * Until this rule existed nothing ever removed a batch post, and each one holds a school's
 * list of names and email addresses. A check run once left those names on the site
 * indefinitely, which is the kind of thing nobody notices because it looks like nothing.
 */
$GLOBALS['posts']     = array();
$GLOBALS['pmeta']     = array();
$GLOBALS['post_time'] = array();

/** A batch in one state, settled however many days ago. */
function aged_batch( $institution, $state, $days_ago, $stamped = true ) {
	$id = WPCPM_Institution_Import::stage( $institution, 7, array(), array(), array() );
	update_post_meta( $id, WPCPM_Institution_Import::META_STATE, $state );
	$when = time() - ( $days_ago * DAY_IN_SECONDS );

	if ( $stamped ) {
		update_post_meta( $id, WPCPM_Institution_Import::META_SETTLED_AT, $when );
	}

	$GLOBALS['post_time'][ $id ] = $when;

	return $id;
}

$old_done    = aged_batch( $HERE, WPCPM_Institution_Import::STATE_DONE, 31 );
$new_done    = aged_batch( $HERE, WPCPM_Institution_Import::STATE_DONE, 29 );
$old_staged  = aged_batch( $HERE, WPCPM_Institution_Import::STATE_STAGED, 8 );
$new_staged  = aged_batch( $ELSEWHERE, WPCPM_Institution_Import::STATE_STAGED, 6 );
$old_blocked = aged_batch( $ELSEWHERE, WPCPM_Institution_Import::STATE_BLOCKED, 31 );
// A batch created before the stamp existed: its clock falls back to when it was staged, which
// is older than the truth, so it is thrown away sooner rather than kept longer.
$unstamped   = aged_batch( $HERE, WPCPM_Institution_Import::STATE_DONE, 40, false );

ck( 'six batches to consider', count( $GLOBALS['posts'] ), 6 );
ck( 'four of them are past their window', WPCPM_Institution_Import::purge_batches(), 4 );

ck( 'a finished batch over a month old is gone', WPCPM_Institution_Import::batch( $old_done ), null );
ck( 'a blocked one over a month old goes too', WPCPM_Institution_Import::batch( $old_blocked ), null );
// Shorter, and for a reason: nothing was created from it, so it is a list of names to no end.
ck( 'a staged batch over a week old is gone', WPCPM_Institution_Import::batch( $old_staged ), null );
ck( 'and one from before the stamp existed', WPCPM_Institution_Import::batch( $unstamped ), null );

ck( 'a finished batch inside the month stays', WPCPM_Institution_Import::batch( $new_done )['state'], WPCPM_Institution_Import::STATE_DONE );
ck( 'and a staged one inside the week', WPCPM_Institution_Import::batch( $new_staged )['state'], WPCPM_Institution_Import::STATE_STAGED );

// A batch still being created is never swept: rows of it may be in flight.
$creating = aged_batch( $HERE, WPCPM_Institution_Import::STATE_CREATING, 90 );
WPCPM_Institution_Import::purge_batches();
ck( 'a batch still creating is never swept, however old', WPCPM_Institution_Import::batch( $creating )['state'], WPCPM_Institution_Import::STATE_CREATING );

// A list that held or failed rows is kept while its request for Administrators is open, whatever its age: its rows are
// the only place the names and addresses an Administrator writes to the school about are kept. Once the request is
// closed the list goes by its own clock.
$held_list = aged_batch( $HERE, WPCPM_Institution_Import::STATE_DONE, 31 );
$GLOBALS['held_requests'][ $held_list ] = 'open';
$GLOBALS['held_asked_about'] = array();
$gone_now = WPCPM_Institution_Import::purge_batches();
ck( 'the purge asks the request store about the list it would delete and about no younger one', $GLOBALS['held_asked_about'], array( $held_list ) );
ck( 'a done list settled 31 days ago whose request is open is kept', array( $gone_now, null !== WPCPM_Institution_Import::batch( $held_list ) ), array( 0, true ) );
WPCPM_Institution_Request::settle( $held_list, 'done' );
ck( 'once its request is closed as handled, the next purge deletes it', array( WPCPM_Institution_Import::purge_batches(), WPCPM_Institution_Import::batch( $held_list ) ), array( 1, null ) );

echo "\n=== And nothing of it outlives the plugin ===\n";

// The log of checks a version before this one wrote: nothing reads it, and a site may still hold it.
$GLOBALS['opts']['wpcpm_import_log']            = array( array( 'institution' => $HERE, 'member' => 7, 'rows' => 3, 'blocked' => 0, 'when' => time() ) );
$GLOBALS['opts']['wpcpm_import_lock_' . $HERE ] = time();

$removed = WPCPM_Institution_Import::delete_all();

// The plugin would otherwise be gone and the people still there.
ck( 'every remaining batch is deleted', $removed > 0 && empty( $GLOBALS['posts'] ), true );
ck( 'the check log a site may still hold goes with them, by name', array_key_exists( 'wpcpm_import_log', $GLOBALS['opts'] ), false );
ck( 'and so does a lock a dead request left behind', isset( $GLOBALS['opts']['wpcpm_import_lock_' . $HERE ] ), false );

echo "\n=== No log of checks is kept ===\n";

// The log was written on every check for a manager card that was never drawn, and nothing read it.
ck( 'no method of the check log is left', array_values( array_filter( array( 'log_check', 'log', 'suspicious' ), function ( $name ) {
	return method_exists( 'WPCPM_Institution_Import', $name );
} ) ), array() );
ck( 'and no constant of it', array( defined( 'WPCPM_Institution_Import::OPT_LOG' ), defined( 'WPCPM_Institution_Import::LOG_MAX' ) ), array( false, false ) );

echo "\n=== The sample list is a file the import reads whole, and refuses its own example ===\n";

// Institutions release 2: the import form offers "Download a sample list". The list is made by the export
// class on request and is never a file in the repository (the public mirror refuses an address in a tracked
// .csv), so the only way to know how the import treats it is to give its body to the import's own reader.
// Since 1.123.41 the example student is at example.test, which the import refuses as the sample's, so a
// school that sends the file back unchanged creates nobody.
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-export.php';

$sample = WPCPM_Institution_Export::sample_csv();
$lines  = preg_split( '/\r\n/', substr( $sample, 3 ) );

ck( 'it opens with the byte order mark Excel needs, and its lines end the way the exports\' do', array( substr( $sample, 0, 3 ), count( $lines ), end( $lines ) ), array( "\xEF\xBB\xBF", 3, '' ) );
ck( 'its header is the four columns, in the order the import reads them', $lines[0], 'name,email,field_of_study,tutor' );
ck( 'and its one row is an example student at example.test, in a field of study the program offers', $lines[1], 'Ana Example,ana@example.test,Technology & Engineering,Tutor Example' );

$sample_read = WPCPM_Institution_Import::parse( $sample );
ck( 'the import\'s reader takes it', array( $sample_read['ok'], count( $sample_read['rows'] ), $sample_read['unknown'] ), array( true, 1, array() ) );

$sample_rows = WPCPM_Institution_Import::clean_rows( $sample_read['rows'] );
ck( 'and cleaning gives one row, and its verdict is invalid', verdicts( $sample_rows ), array( 'invalid' ) );
ck( 'refused for the example address and for nothing else', array( $sample_rows[0]['problems'], $sample_rows[0]['warnings'] ), array( array( 'email_sample' ), array() ) );
ck( 'with no address kept to create from', array( $sample_rows[0]['email'], $sample_rows[0]['email_key'] ), array( '', '' ) );
ck( 'the other columns arrived as the example says', array(
	$sample_rows[0]['name'], $sample_rows[0]['field_of_study'], $sample_rows[0]['tutor'],
), array( 'Ana Example', 'Technology & Engineering', 'Tutor Example' ) );
ck( 'the field of study is one of the nine the import accepts', in_array( $sample_rows[0]['field_of_study'], WPCPM_Institution_Student_Form::choices( 'field_of_study' ), true ), true );

// What a school does with it: replace the example with a student of theirs. The rest of the file is read as it
// always was, and the other rows import as usual beside the refused one.
$replaced      = str_replace( 'ana@example.test', 'ana@institution.example', $sample );
$replaced_rows = WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $replaced )['rows'] );
ck( 'the same file with the example replaced by a student of the school\'s imports whole', array( verdicts( $replaced_rows ), $replaced_rows[0]['problems'], $replaced_rows[0]['warnings'], $replaced_rows[0]['email'] ), array( array( 'ok' ), array(), array(), 'ana@institution.example' ) );

$beside      = $sample . "Bo Example,bo@institution.example,Technology & Engineering,Tutor Example\r\n";
$beside_rows = WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $beside )['rows'] );
ck( 'and a student added under the unchanged example is created while the example is not', verdicts( $beside_rows ), array( 'invalid', 'ok' ) );

ck( 'it is valid UTF-8, which the import refuses to repair when it is not', mb_check_encoding( $sample, 'UTF-8' ), true );

echo "\n=== This file touches nothing ===\n";

$source = file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-import.php' );

/**
 * The file with its comments removed.
 *
 * Scanned instead of the raw source, because the comments explain *why* the module does not
 * call these things and name them to do it. Reading the raw text made "no create_records
 * anywhere in it" fail on a sentence saying create_records() sends no typecast, which is the
 * assertion punishing the documentation for being specific.
 */
$code = '';

foreach ( token_get_all( $source ) as $token ) {
	if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
		// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
		$code .= "\n" === substr( $token[1], -1 ) ? "\n" : '';
		continue;
	}

	$code .= is_array( $token ) ? $token[1] : $token;
}

// The staging, the ladder against the base, the ceilings on how often and the creation loop are
// separate pieces. Keeping them out is what lets a school's file be read, and tested, with none
// of that in the way - and what makes it true that a preview cannot create or leak anything.
// `wp_insert_post` and `update_post_meta` were on this list until the batch store landed in
// the same file, and they are off it now because staging a checked list is exactly what that
// store does. What the list still means, and what is worth asserting, is unchanged: this file
// creates nothing in Airtable, sends no mail, and reads no superglobal - every value it works
// on was handed to it by a caller that had already decided who was asking.
foreach ( array( 'wp_remote_', 'create_records', 'update_records', 'wp_mail', '$_POST', '$_FILES', '$_GET' ) as $forbidden ) {
	ck( sprintf( 'no %s anywhere in it', $forbidden ), false !== strpos( $code, $forbidden ), false );
}

echo "\n=== The tutors the picker offers are the school's own list, read from the site ===\n";

// Institutions release 1: each school keeps its tutor list on the site (`WPCPM_Institution_Tutors`), and the import's
// picker reads that and nothing else. It used to read the base's Tutors table, one request and a cache of half a day.
// The client here fails every request and records each: it must be asked nothing.
class WPCPM_Institution_Record {
	public static function get( $record_id ) { return isset( $GLOBALS['kept'][ $record_id ] ) ? $GLOBALS['kept'][ $record_id ] : array(); }
}
require_once __DIR__ . '/../includes/modules/class-wpcpm-institution-tutors.php';

$GLOBALS['kept']      = array( 'recTUTORS00000001' => array( 'tutors' => array(
	array( 'name' => 'Zofia Zielinska', 'email' => 'zofia@example.test' ),
	array( 'name' => 'Adam Adamski', 'email' => 'adam@example.test' ),
	array( 'name' => 'Adam Adamski', 'email' => 'adam.two@example.test' ),
) ) );
$GLOBALS['fail_table']  = 'tblTutors';
$GLOBALS['queries']     = array();

ck( 'the school\'s tutors are offered by name, sorted, each once', WPCPM_Institution_Import::tutors( 'recTUTORS00000001' ), array( 'Adam Adamski', 'Zofia Zielinska' ) );
ck( 'a school with none listed is offered none', WPCPM_Institution_Import::tutors( 'recTUTORS00000002' ), array() );
ck( 'and a value that is no record ID is offered none', WPCPM_Institution_Import::tutors( 'tutors' ), array() );
ck( 'the base was asked nothing, whatever it would have answered', $GLOBALS['queries'], array() );
$tutors_body = '';
if ( preg_match( '/public static function tutors\(([^)]*)\)\s*\{(.*?)\n\t\}\n/s', $source, $m ) ) {
	$tutors_body = $m[1] . $m[2];
}
ck( 'and the method holds no client, no table, no cache', array(
	'' !== $tutors_body,
	false !== stripos( $tutors_body, 'airtable' ),
	false !== stripos( $tutors_body, 'tutors_table' ),
	false !== stripos( $tutors_body, 'transient' ),
	false !== strpos( $tutors_body, 'fetch_all' ),
	false !== strpos( $tutors_body, 'WPCPM_Institution_Tutors::names(' ),
), array( true, false, false, false, false, true ) );
ck( 'the cache the read used to keep is gone from the file', false !== strpos( $source, 'wpcpm_tutors_' ), false );

echo "\n=== With the setting off, the ceilings an account claims are what they were ===\n";

/**
 * The record and its readers, stood in whole while the suite loads none of them: the enrollments and the mentor
 * records as rows in memory, found by the queries the check makes; the reader's roster computed from those rows. The
 * state's words and the registrations' rule are the real classes. Every read is logged in `$GLOBALS['reads']`, so a
 * check's reads can be compared row for row.
 */
if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID          = 0;
		public $post_type   = '';
		public $post_status = '';
		public $post_author = 0;
		public $post_title  = '';
		public function __construct( array $fields = array() ) {
			foreach ( $fields as $name => $value ) {
				$this->$name = $value;
			}
		}
	}
}

if ( ! class_exists( 'WPCPM_People' ) ) {
	class WPCPM_People {
		const SOURCE_RECORD = 'record';
		public static $site = false;
		public static function on_site(): bool { return self::$site; }
		public static function roster_rows( $institution, $source = '' ): array {
			$GLOBALS['reads'][] = 'roster';
			$rows               = array();
			foreach ( WPCPM_Enrollments::$records as $record ) {
				// What the real `roster_row()` leaves out: a removed enrollment, one shown to no school (Spam, and
				// Duplicated, whose state is archived).
				if ( ! empty( $record['removed'] ) || $record['institution'] !== $institution || 'spam' === $record['state'] || 'archived' === $record['state'] ) {
					continue;
				}
				$id          = $record['key'];
				$rows[ $id ] = array(
					'record_id'   => $id,
					'name'        => $record['name'],
					'email'       => $record['email'],
					'email_key'   => strtolower( $record['email'] ),
					'status'      => $record['status'],
					'institution' => $record['institution'],
					'start'       => $record['start'],
				);
			}
			return $rows;
		}
	}
}

if ( ! class_exists( 'WPCPM_Enrollments' ) ) {
	class WPCPM_Enrollments {
		const POST_TYPE        = 'wpcpm_enrollment';
		const META_EMAIL       = '_wpcpm_enr_email';
		const META_USERNAME    = '_wpcpm_enr_username';
		const META_STATE       = '_wpcpm_enr_state';
		const META_REASON      = '_wpcpm_enr_reason';
		const META_CURRENT     = '_wpcpm_enr_current';
		const META_CLOSED_FROM = '_wpcpm_enr_closed_from';
		const READ_STATUSES    = array( 'private' );
		public static $records = array();
		public static function get( $post_id ) { return isset( self::$records[ (int) $post_id ] ) ? self::$records[ (int) $post_id ] : null; }
		public static function find_by_key( $key ) {
			foreach ( self::$records as $id => $record ) {
				if ( $record['key'] === $key && empty( $record['removed'] ) ) {
					return $id;
				}
			}
			return 0;
		}
		public static function current_of( $user_id, $email = '' ) {
			foreach ( self::$records as $id => $record ) {
				if ( (int) $user_id > 0 && (int) $record['user_id'] === (int) $user_id && empty( $record['removed'] ) && WPCPM_Enrollment_States::is_current( $record['state'] ) ) {
					return $id;
				}
			}
			return 0;
		}
		/** The posts a query finds, as the database would: values compared without regard to letter case. */
		public static function query( array $args ) {
			$GLOBALS['reads'][] = 'enrollments';
			$found              = array();
			foreach ( self::$records as $id => $record ) {
				if ( ! empty( $record['removed'] ) ) {
					continue;
				}
				if ( isset( $args['post__in'] ) && ! in_array( $id, array_map( 'intval', $args['post__in'] ), true ) ) {
					continue;
				}
				if ( isset( $args['author__in'] ) && ! in_array( (int) $record['user_id'], array_map( 'intval', $args['author__in'] ), true ) ) {
					continue;
				}
				if ( isset( $args['meta_query'] ) && ! self::meets( $record, $args['meta_query'] ) ) {
					continue;
				}
				$found[] = $id;
			}
			sort( $found );
			return $found;
		}
		private static function meets( array $record, array $query ) {
			$any     = isset( $query['relation'] ) && 'OR' === $query['relation'];
			$columns = array( self::META_EMAIL => 'email', self::META_USERNAME => 'username' );
			foreach ( $query as $name => $clause ) {
				if ( 'relation' === $name ) {
					continue;
				}
				$have = strtolower( (string) $record[ $columns[ $clause['key'] ] ] );
				$hit  = in_array( $have, array_map( 'strtolower', (array) $clause['value'] ), true );
				if ( $hit && $any ) {
					return true;
				}
				if ( ! $hit && ! $any ) {
					return false;
				}
			}
			return ! $any;
		}
	}
}

if ( ! class_exists( 'WPCPM_Mentor_Records' ) ) {
	class WPCPM_Mentor_Records {
		public static $rows = array();
		public static function all( $state = '' ): array {
			$GLOBALS['reads'][] = 'mentors';
			return self::$rows;
		}
	}
}

if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $terms = true, $meta = true ) {}
}

require_once __DIR__ . '/../includes/modules/class-wpcpm-enrollment-states.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-registration.php';

$GLOBALS['reads']    = array();
$GLOBALS['accounts'] = array();

/** Every ceiling row the options hold, by name, with its count. */
function ceiling_rows() {
	$rows = array();
	foreach ( $GLOBALS['opts'] as $name => $value ) {
		if ( 0 === strpos( (string) $name, WPCPM_Ceiling::PREFIX ) ) {
			$rows[ $name ] = is_array( $value ) && isset( $value['count'] ) ? (int) $value['count'] : null;
		}
	}
	ksort( $rows );
	return $rows;
}

/** One account's checks and lists at two schools, and every ceiling row they leave, on a clock that does not move. */
function two_school_recording() {
	global $HERE, $ELSEWHERE;

	WPCPM_Ceiling::for_tests( static function () { return 1788400000; } );
	$GLOBALS['opts'] = array();
	$answers         = array();

	foreach ( array( $HERE, $ELSEWHERE, $HERE, $ELSEWHERE, $HERE, $ELSEWHERE ) as $school ) {
		$answers[] = WPCPM_Institution_Import::may_check( $school, 21 );
	}

	$answers[] = WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 );
	$answers[] = WPCPM_Institution_Import::claim_rows( $ELSEWHERE, 300, 21 );
	$answers[] = WPCPM_Institution_Import::claim_rows( $ELSEWHERE, 1, 21 );
	$answers[] = WPCPM_Institution_Import::claim_rows( $HERE, 1, 0 );
	$answers[] = WPCPM_Institution_Import::may_check( $ELSEWHERE, 21 );
	$answers[] = WPCPM_Institution_Import::may_check( $ELSEWHERE, 0 );

	$recording = array( $answers, ceiling_rows() );
	WPCPM_Ceiling::for_tests( null );

	return $recording;
}

// Taken on the code before the check against the record was written: the answers and every ceiling row they claimed.
$off_recording = two_school_recording();
ck( 'with the setting off, an account of two schools claims what it claimed before, row for row', md5( serialize( $off_recording ) ), '453d7941078976846f25931f7ff57c25' );
ck( 'and reads, refusal by refusal, as before', array( array_map( static function ( $a ) { return $a['problem']; }, $off_recording[0] ), array_values( $off_recording[1] ) ), array( array( '', '', '', '', '', 'member_too_often', '', '', 'member_rows_full', '', 'member_rows_full', '' ), array( 300, 5, 600, 301, 3, 3 ) ) );

echo "\n=== Once the site keeps the record, a list is checked against it ===\n";

/** One enrollment of the record, held by its account or, with `user_id` 0, by its address. */
function enr( array $fields ) {
	static $n = 0;
	++$n;
	$id = 7000 + $n;

	WPCPM_Enrollments::$records[ $id ] = array_merge(
		array(
			'key'         => sprintf( 'enrTEST%010d', $n ),
			'post_id'     => $id,
			'user_id'     => 0,
			'name'        => 'Invented Person ' . $n,
			'email'       => '',
			'username'    => '',
			'state'       => 'enrolled',
			'status'      => '',
			'institution' => '',
			'start'       => '2026-09-07',
			'airtable'    => array( 'students' => '', 'reports' => '' ),
			'removed'     => false,
		),
		$fields
	);

	return WPCPM_Enrollments::$records[ $id ];
}

/** One registration of an address, in a state, queued `$hours_ago`, with the outcome given. */
function reg( $email, $state, $hours_ago = 0, array $outcome = array() ) {
	$id = ++$GLOBALS['next_id'];

	$GLOBALS['posts'][ $id ] = new WP_Post( array( 'ID' => $id, 'post_type' => WPCPM_Student_Registration::POST_TYPE, 'post_status' => 'private' ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_EMAIL, WPCPM_Student_Registration::email_hash( $email ) );
	update_post_meta( $id, WPCPM_Student_Registration::META_STATE, $state );
	update_post_meta( $id, WPCPM_Student_Registration::META_QUEUED, time() - $hours_ago * HOUR_IN_SECONDS );
	update_post_meta( $id, WPCPM_Student_Registration::META_OUTCOME, $outcome );

	return $id;
}

/** A record with nobody in it, the setting on, the ceilings and the reads unspent. */
function record_world() {
	WPCPM_Enrollments::$records  = array();
	WPCPM_Mentor_Records::$rows  = array();
	WPCPM_People::$site          = true;
	$GLOBALS['accounts']         = array();
	$GLOBALS['site']             = array();
	$GLOBALS['posts']            = array();
	$GLOBALS['pmeta']            = array();
	$GLOBALS['opts']             = array();
	$GLOBALS['reads']            = array();
	$GLOBALS['queries']          = array();
	$GLOBALS['audit']            = array();
}

/** A list checked against the record, for a school. */
function on_record( $csv, $school = '' ) {
	global $HERE, $SETTINGS;

	$rows = WPCPM_Institution_Import::clean_rows( WPCPM_Institution_Import::parse( $csv )['rows'] );

	return WPCPM_Institution_Import::check_against_record( $rows, '' !== $school ? $school : $HERE, $SETTINGS );
}

/** What a row is: its verdict, what the school is told, the mark and the reason. */
function judged( array $row ) {
	return array( $row['verdict'], $row['detail'], isset( $row['held'] ) ? $row['held'] : null, $row['manager_reason'] );
}

record_world();
enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'zdzblo@example.edu', 'institution' => $HERE, 'status' => 'In Sensei', 'start' => '2026-02-01' ) );
$here_row = on_record( "Name,Email\nŹdźbło Łąkowe,  Zdzblo@Example.EDU \n" );
ck( 'a row on this school\'s roster, its address typed in another case and with spaces, is already here, with the state\'s one word and the enrollment\'s key', judged( $here_row[0] ), array( 'exists-here', array( 'name' => 'Źdźbło Łąkowe', 'status' => 'Enrolled', 'start' => '2026-02-01', 'record' => 'enrTEST0000000001' ), false, '' ) );
ck( 'and nothing was asked of Airtable', $GLOBALS['queries'], array() );

record_world();
enr( array( 'name' => 'Pădure Înaltă', 'email' => 'padure@example.edu', 'institution' => $HERE, 'state' => 'dropped_out', 'status' => 'Dropped out' ) );
$closed_row = on_record( "Name,Email\nPădure Înaltă,padure@example.edu\n" );
ck( 'a student whose enrollment here is closed is already here, with that state\'s word', array( $closed_row[0]['verdict'], $closed_row[0]['detail']['status'] ), array( 'exists-here', 'Dropped out' ) );

record_world();
enr( array( 'name' => 'الواحة الخضراء', 'email' => 'oasis@example.edu', 'institution' => $HERE ) );
$near_row = on_record( "Name,Email\nالواحة  الخضراء,fresh@example.edu\n" );
ck( 'a name on this roster under another address is a resemblance, as today', judged( $near_row[0] ), array( 'near-name', array( 'near' => 'الواحة الخضراء' ), false, '' ) );

// Each way the site can know a person from outside this school, and a row nobody knows.
$ELSE_SCHOOL = 'recELSE000000001';
record_world();
enr( array( 'email' => 'at-another@example.edu', 'institution' => $ELSE_SCHOOL ) );
enr( array( 'email' => 'at-none@example.edu', 'state' => 'registered' ) );
enr( array( 'email' => 'someone@example.org', 'username' => 'padure-example', 'institution' => $ELSE_SCHOOL ) );
reg( 'waiting@example.edu', WPCPM_Student_Registration::STATE_WAITING, 2 );
WPCPM_Mentor_Records::$rows[] = array( 'key' => 'mntTEST0000000001', 'email' => 'Mentor@Example.org', 'state' => 'inactive' );
$GLOBALS['accounts']['subscriber@example.edu'] = 41;

$causes = on_record(
	"Name,Email,Profile\n"
	. "Invented One,at-another@example.edu,\n"
	. "Invented Two,at-none@example.edu,\n"
	. 'Invented Three,pad@example.org,' . chr( 64 ) . "Padure-Example\n"
	. "Invented Four,waiting@example.edu,\n"
	. "Invented Five,mentor@example.org,\n"
	. "Invented Six,subscriber@example.edu,\n"
	. "Invented Seven,nobody@example.edu,\n"
);
ck( 'every row known elsewhere keeps the verdict of a row nobody knows and tells the school nothing, and only its mark and its reason differ', array_map( 'judged', $causes ), array(
	array( 'ok', array(), true, 'enrollment elsewhere' ),
	array( 'ok', array(), true, 'enrollment elsewhere' ),
	array( 'ok', array(), true, 'username on a record' ),
	array( 'ok', array(), true, 'registration' ),
	array( 'ok', array(), true, 'mentor record' ),
	array( 'ok', array(), true, 'account on this site' ),
	array( 'ok', array(), false, '' ),
) );
ck( 'and none of it asked Airtable', $GLOBALS['queries'], array() );

// The same person found by the account that has the address, and by the address an account's enrollment stores.
record_world();
$GLOBALS['accounts']['moved@example.edu'] = 51;
enr( array( 'user_id' => 51, 'email' => 'old-address@example.edu', 'institution' => $ELSE_SCHOOL ) );
enr( array( 'user_id' => 52, 'email' => 'given@example.edu', 'institution' => $ELSE_SCHOOL ) );
$accounts = on_record( "Name,Email\nInvented Moved,moved@example.edu\nInvented Given,given@example.edu\n" );
ck( 'an account\'s enrollment is found by the account that has the address, and an enrollment given to an account of another address by the address it stores', array( judged( $accounts[0] ), judged( $accounts[1] ) ), array( array( 'ok', array(), true, 'enrollment elsewhere' ), array( 'ok', array(), true, 'enrollment elsewhere' ) ) );

// A username, however a school writes it.
record_world();
enr( array( 'email' => 'someone@example.org', 'username' => 'padure-example' ) );
$spellings = array();
foreach ( array( chr( 64 ) . 'padure-example', 'https://profiles.wordpress.org/PADURE-EXAMPLE/', 'Padure-Example' ) as $spelling ) {
	$spellings[] = judged( on_record( "Name,Email,Profile\nInvented One,one@example.edu," . $spelling . "\n" )[0] );
}
ck( 'a username given with an at-sign, as a profile link or in another case is the same username', $spellings, array_fill( 0, 3, array( 'ok', array(), true, 'username on a record' ) ) );

// One person twice in the list: both lines are the list's own duplicate, and the record is not asked about them.
record_world();
$twice = on_record( "Name,Email\nInvented One,twice@example.edu\nInvented Two,TWICE@example.edu\n" );
ck( 'one person twice in a list is a duplicate on both lines, as today, and the record is asked nothing', array( $twice[0]['verdict'], $twice[1]['verdict'], $GLOBALS['reads'] ), array( 'duplicate-file', 'duplicate-file', array() ) );

// On this roster and known elsewhere too: this school's verdict wins.
record_world();
enr( array( 'name' => '架空 花子', 'email' => 'both@example.edu', 'institution' => $ELSE_SCHOOL ) );
enr( array( 'name' => '架空 花子', 'email' => 'both@example.edu', 'institution' => $HERE, 'state' => 'graduated' ) );
$GLOBALS['accounts']['both@example.edu'] = 61;
$both = on_record( "Name,Email\n架空 花子,both@example.edu\n" );
ck( 'a row on this roster that is also known elsewhere is told it is here, and carries no mark', array( $both[0]['verdict'], $both[0]['detail']['status'], $both[0]['held'], $both[0]['manager_reason'] ), array( 'exists-here', 'Graduated', false, '' ) );

// An erased enrollment keeps no address and no username: it holds nobody.
record_world();
enr( array( 'name' => 'Erased', 'email' => '', 'username' => '', 'institution' => $ELSE_SCHOOL, 'state' => 'dropped_out' ) );
$erased = on_record( "Name,Email,Profile\nInvented Erased,erased@example.edu,padure-example\n" );
ck( 'a row whose only trace is an erased enrollment reads as unknown', judged( $erased[0] ), array( 'ok', array(), false, '' ) );

// A member of two schools checking one address at both.
record_world();
enr( array( 'name' => 'Pădure Înaltă', 'email' => 'shared@example.edu', 'institution' => $HERE ) );
$at_here  = on_record( "Name,Email\nPădure Înaltă,shared@example.edu\n", $HERE );
$at_there = on_record( "Name,Email\nPădure Înaltă,shared@example.edu\n", $ELSE_SCHOOL );
ck( 'one address checked by a member of two schools is on the roster at one and held, unseen, at the other', array( $at_here[0]['verdict'], judged( $at_there[0] ) ), array( 'exists-here', array( 'ok', array(), true, 'enrollment elsewhere' ) ) );

// A registration holds the address only while it holds it by its own rule.
record_world();
$named = enr( array( 'user_id' => 71, 'email' => 'account-address@example.edu', 'state' => 'enrolled' ) );
$ended = enr( array( 'email' => 'ended-address@example.edu', 'state' => 'graduated' ) );
reg( 'fresh@example.edu', WPCPM_Student_Registration::STATE_WAITING, 2 );
reg( 'stale@example.edu', WPCPM_Student_Registration::STATE_WAITING, 73 );
reg( 'written@example.edu', WPCPM_Student_Registration::STATE_WRITTEN, 100, array( 'enrollment' => $named['key'] ) );
reg( 'closed@example.edu', WPCPM_Student_Registration::STATE_WRITTEN, 100, array( 'enrollment' => $ended['key'] ) );
reg( 'already@example.edu', WPCPM_Student_Registration::STATE_ALREADY, 1 );
reg( 'spam@example.edu', WPCPM_Student_Registration::STATE_SPAM, 1 );
reg( 'failed@example.edu', WPCPM_Student_Registration::STATE_FAILED, 1 );
reg( 'account@example.edu', WPCPM_Student_Registration::STATE_ACCOUNT, 1 );
$by_registration = on_record( "Name,Email\nA One,fresh@example.edu\nA Two,stale@example.edu\nA Three,written@example.edu\nA Four,closed@example.edu\nA Five,already@example.edu\nA Six,spam@example.edu\nA Seven,failed@example.edu\nA Eight,account@example.edu\n" );
ck( 'a waiting registration holds for 72 hours, a written one while the person it names is current, and one filed as registered already, as spam, failed or settled by an account holds nothing', array_map( static function ( $row ) { return $row['held']; }, $by_registration ), array( true, false, true, false, false, false, false, false ) );

// A held row whose name resembles a name on this roster is warned of it, exactly as an unknown row of that name is.
record_world();
enr( array( 'name' => 'Pădure Înaltă', 'email' => 'padure-here@example.edu', 'institution' => $HERE ) );
enr( array( 'email' => 'known@example.edu', 'institution' => $ELSE_SCHOOL ) );
$resembling = on_record( "Name,Email\nPădure Înaltă,known@example.edu\nPădure Înaltă,unknown@example.edu\n" );
ck( 'a held row and an unknown row of the same resembling name get the same verdict and the same detail, and differ only by the mark', array( array_slice( judged( $resembling[0] ), 0, 2 ), array_slice( judged( $resembling[1] ), 0, 2 ), $resembling[0]['held'], $resembling[1]['held'] ), array( array( 'near-name', array( 'near' => 'Pădure Înaltă' ) ), array( 'near-name', array( 'near' => 'Pădure Înaltă' ) ), true, false ) );

// A student twice at this school: the current enrollment's state, else the last one's.
record_world();
enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'dropped_out' ) );
$current_here = enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'enrolled' ) );
$first_closed = on_record( "Name,Email\nŹdźbło Łąkowe,twice-here@example.edu\n" );
record_world();
$current_first = enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'paused' ) );
enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'dropped_out' ) );
$current_older = on_record( "Name,Email\nŹdźbło Łąkowe,twice-here@example.edu\n" );
record_world();
enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'dropped_out' ) );
$last_closed = enr( array( 'name' => 'Źdźbło Łąkowe', 'email' => 'twice-here@example.edu', 'institution' => $HERE, 'state' => 'graduated' ) );
$both_closed = on_record( "Name,Email\nŹdźbło Łąkowe,twice-here@example.edu\n" );
ck( 'a student twice at this school is told the state of the current enrollment, whichever came first, and of the last when both are closed', array(
	array( $first_closed[0]['detail']['status'], $first_closed[0]['detail']['record'] ),
	array( $current_older[0]['detail']['status'], $current_older[0]['detail']['record'] ),
	array( $both_closed[0]['detail']['status'], $both_closed[0]['detail']['record'] ),
), array( array( 'Enrolled', $current_here['key'] ), array( 'Paused', $current_first['key'] ), array( 'Graduated', $last_closed['key'] ) ) );

// An enrollment of another school under the same Students row and address is not this roster line's enrollment.
record_world();
$here_line = enr( array( 'name' => '架空 花子', 'email' => 'one-row@example.edu', 'institution' => $HERE, 'state' => 'dropped_out', 'airtable' => array( 'students' => 'recSTUDENTROW0001', 'reports' => '' ) ) );
enr( array( 'name' => '架空 花子', 'email' => 'one-row@example.edu', 'institution' => $ELSE_SCHOOL, 'state' => 'enrolled', 'airtable' => array( 'students' => 'recSTUDENTROW0001', 'reports' => '' ) ) );
$one_row = on_record( "Name,Email\n架空 花子,one-row@example.edu\n" );
ck( 'a roster line is read from this school\'s enrollment, not from another school\'s of the same Students row', array( $one_row[0]['detail']['status'], $one_row[0]['detail']['record'] ), array( 'Dropped out', $here_line['key'] ) );

// An enrollment of this school that no roster shows is held under a reason of its own.
record_world();
enr( array( 'email' => 'spam-here@example.edu', 'institution' => $HERE, 'state' => 'spam' ) );
enr( array( 'email' => 'both-places@example.edu', 'institution' => $ELSE_SCHOOL ) );
enr( array( 'email' => 'both-places@example.edu', 'institution' => $HERE, 'state' => 'spam' ) );
$GLOBALS['accounts']['account-here@example.edu'] = 81;
enr( array( 'user_id' => 81, 'email' => 'stored-other@example.edu', 'institution' => $HERE, 'state' => 'spam' ) );
$not_shown = on_record( "Name,Email\nInvented Two,spam-here@example.edu\nInvented Three,both-places@example.edu\nInvented Four,account-here@example.edu\n" );
ck( 'an enrollment here that the roster leaves out (Spam), by its address or its account\'s, is held as here and not on the roster, and tells the school nothing', array_map( 'judged', $not_shown ), array_fill( 0, 3, array( 'ok', array(), true, 'enrollment here, not on the roster' ) ) );

// One the old base knew from a report alone is on the roster of its school, so it is already here as any other.
record_world();
enr( array( 'key' => 'recREPORTSONLY01', 'email' => 'reports-only@example.edu', 'institution' => $HERE, 'airtable' => array( 'students' => '', 'reports' => 'recREPORTSONLY01' ) ) );
$report_only = on_record( "Name,Email\nInvented One,reports-only@example.edu\n" );
ck( 'an enrollment that came from a report alone is already here, and holds no mark', array( $report_only[0]['verdict'], $report_only[0]['detail']['record'], $report_only[0]['held'] ), array( 'exists-here', 'recREPORTSONLY01', false ) );

echo "\n=== Every row costs the same reads, known or not ===\n";

// The account is looked up by its address for its ID and address alone: one query each, found or not.
record_world();
$GLOBALS['accounts']['has-account@example.edu'] = 91;
$GLOBALS['queried'] = array();
on_record( "Name,Email\nInvented One,has-account@example.edu\n" );
$with_account       = $GLOBALS['queried'];
$GLOBALS['queried'] = array();
on_record( "Name,Email\nInvented One,no-account@example.edu\n" );
ck( 'an address with an account and one without make the same accounts query, one each, for the ID and the address alone', array( $with_account, count( $with_account ) ), array( $GLOBALS['queried'], 1 ) );
ck( 'and the query asks every site\'s accounts, for the ID and the address, with no count', array( $with_account[0]['fields'] ?? null, $with_account[0]['blog_id'] ?? null, $with_account[0]['search_columns'] ?? null, $with_account[0]['count_total'] ?? null ), array( array( 'ID', 'user_email' ), 0, array( 'user_email' ), false ) );

record_world();
enr( array( 'email' => 'at-another@example.edu', 'institution' => $ELSE_SCHOOL ) );
reg( 'waiting@example.edu', WPCPM_Student_Registration::STATE_WAITING, 2 );
WPCPM_Mentor_Records::$rows[] = array( 'key' => 'mntTEST0000000001', 'email' => 'mentor@example.org', 'state' => 'active' );
$GLOBALS['accounts']['subscriber@example.edu'] = 41;
on_record( "Name,Email\nKnown One,at-another@example.edu\nKnown Two,waiting@example.edu\nKnown Three,mentor@example.org\nKnown Four,subscriber@example.edu\n" );
$known_reads      = $GLOBALS['reads'];
$GLOBALS['reads'] = array();
on_record( "Name,Email\nUnknown One,one@example.edu\nUnknown Two,two@example.edu\nUnknown Three,three@example.edu\nUnknown Four,four@example.edu\n" );
ck( 'a list of four rows known elsewhere makes the very reads a list of four unknown rows makes, in the same order', $known_reads, $GLOBALS['reads'] );
ck( 'the roster once, an accounts query and a registration for each address, two queries of the enrollments and the mentor records once', array_count_values( $known_reads ), array( 'roster' => 1, 'users' => 4, 'registrations' => 4, 'enrollments' => 2, 'mentors' => 1 ) );
$GLOBALS['reads'] = array();
on_record( "Name,Email\nKnown One,at-another@example.edu\n" );
$one_known        = $GLOBALS['reads'];
$GLOBALS['reads'] = array();
on_record( "Name,Email\nUnknown One,one@example.edu\n" );
ck( 'and so does a list of one, as the one-student form sends it', $one_known, $GLOBALS['reads'] );

echo "\n=== The limits once the site keeps the record ===\n";

ck( 'a member\'s confirmed lists may hold ten rows known elsewhere in a day', WPCPM_Institution_Import::HELD_PER_DAY, 10 );

record_world();
WPCPM_Institution_Import::claim_held( 9, 11 );
$held_refusal = WPCPM_Institution_Import::may_check( $HERE, 9 );
$held_row     = isset( $GLOBALS['audit'][0] ) ? $GLOBALS['audit'][0] : array();
ck( 'past ten, the member\'s next check is refused in the words of the hour\'s, with the school\'s own detail', array( $held_refusal['ok'], $held_refusal['problem'], $held_refusal['detail'] ), array( false, 'too_often', array( 'max' => 5 ) ) );
ck( 'and the school\'s history holds one row of it for Administrators, the member as actor, with no student in it', array( count( $GLOBALS['audit'] ), $held_row['kind'] ?? null, $held_row['institution'] ?? null, $held_row['actor'] ?? null, $held_row['subject'] ?? null, $held_row['ground'] ?? null, $held_row['data'] ?? null, $held_row['message'] ?? null ), array( 1, 'import_refused', $HERE, 9, '9', 'member', array( 'held' => 11 ), 'A list check was refused: this member\'s lists held more than 10 students known elsewhere today.' ) );
ck( 'the kind is the import\'s own constant', WPCPM_Institution_Import::LOG_REFUSED, 'import_refused' );
ck( 'the refusal claimed nothing of the hour, the member\'s or the school\'s', array( WPCPM_Ceiling::count( WPCPM_Institution_Import::member_key( 'import-check', 9 ), HOUR_IN_SECONDS ), WPCPM_Ceiling::count( WPCPM_Ceiling::key( 'import-check', $HERE ), HOUR_IN_SECONDS ) ), array( 0, 0 ) );
$again = WPCPM_Institution_Import::may_check( $HERE, 9 );
ck( 'a second refusal the same day at the same school is refused and writes no second row', array( $again['problem'], count( $GLOBALS['audit'] ) ), array( 'too_often', 1 ) );
$there = WPCPM_Institution_Import::may_check( $ELSE_SCHOOL, 9 );
ck( 'at the member\'s other school it is refused too, and that school\'s history gets its one row', array( $there['problem'], count( $GLOBALS['audit'] ), $GLOBALS['audit'][1]['institution'] ?? null ), array( 'too_often', 2, $ELSE_SCHOOL ) );
ck( 'another member, and an Administrator, still check', array( WPCPM_Institution_Import::may_check( $HERE, 10 )['ok'], WPCPM_Institution_Import::may_check( $HERE, 0 )['ok'] ), array( true, true ) );

// Two held members at one school: each has a row of their own.
record_world();
WPCPM_Institution_Import::claim_held( 9, 11 );
WPCPM_Institution_Import::claim_held( 10, 12 );
WPCPM_Institution_Import::may_check( $HERE, 9 );
WPCPM_Institution_Import::may_check( $HERE, 10 );
WPCPM_Institution_Import::may_check( $HERE, 9 );
ck( 'two held members at one school each get one row of the school\'s history', array_map( static function ( $row ) { return array( $row['actor'], $row['data'] ); }, $GLOBALS['audit'] ), array( array( 9, array( 'held' => 11 ) ), array( 10, array( 'held' => 12 ) ) ) );

record_world();
WPCPM_Institution_Import::claim_held( 9, 10 );
ck( 'ten held rows in a day still let the member check, and write nothing', array( WPCPM_Institution_Import::held_used_by( 9 ), WPCPM_Institution_Import::may_check( $HERE, 9 )['ok'], $GLOBALS['audit'] ), array( 10, true, array() ) );
ck( 'nothing is counted for no row or no account', array( WPCPM_Institution_Import::claim_held( 9, 0 ), WPCPM_Institution_Import::claim_held( 0, 3 ), WPCPM_Institution_Import::held_used_by( 9 ), WPCPM_Institution_Import::held_used_by( 0 ) ), array( false, false, 10, 0 ) );
WPCPM_Ceiling::for_tests( static function () { return time() + DAY_IN_SECONDS; } );
WPCPM_Institution_Import::claim_held( 9, 11 );
WPCPM_Ceiling::for_tests( null );
ck( 'and a count of another day is that day\'s', WPCPM_Institution_Import::held_used_by( 9 ), 10 );

record_world();
WPCPM_People::$site = false;
WPCPM_Institution_Import::claim_held( 9, 11 );
ck( 'with the setting off the held count refuses nothing and writes nothing', array( WPCPM_Institution_Import::may_check( $HERE, 9 )['ok'], $GLOBALS['audit'] ), array( true, array() ) );

// A member of two schools, in site mode: one allowance of checks and one of rows.
record_world();
$by_member = array();
foreach ( array( $HERE, $HERE, $HERE, $HERE, $HERE, $ELSE_SCHOOL ) as $school ) {
	$by_member[] = WPCPM_Institution_Import::may_check( $school, 21 )['problem'];
}
ck( 'five checks at one school and the sixth at the other: the sixth is refused under the member\'s hour', $by_member, array( '', '', '', '', '', 'member_too_often' ) );
record_world();
$rows_member = array( WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 )['ok'], WPCPM_Institution_Import::claim_rows( $HERE, 300, 21 )['ok'], WPCPM_Institution_Import::claim_rows( $ELSE_SCHOOL, 1, 21 )['problem'] );
ck( 'six hundred rows at one school, then one at the other: refused under the member\'s full day, and the other school\'s day untouched', array( $rows_member, WPCPM_Institution_Import::rows_used( $ELSE_SCHOOL ), WPCPM_Institution_Import::rows_used_by( 21 ) ), array( array( true, true, 'member_rows_full' ), 0, 600 ) );
ck( 'its next check is refused up front: at the other school for the member\'s full day, at the first for that school\'s own', array( WPCPM_Institution_Import::may_check( $ELSE_SCHOOL, 21 )['problem'], WPCPM_Institution_Import::may_check( $HERE, 21 )['problem'] ), array( 'member_rows_full', 'rows_full' ) );

WPCPM_People::$site = false;
ck( 'and with the setting off again, the recording of an account of two schools is as it was', md5( serialize( two_school_recording() ) ), '453d7941078976846f25931f7ff57c25' );

// Never in this project, chat, code or comment alike.
foreach ( array( 'import' => $source, 'suite' => file_get_contents( __FILE__ ) ) as $what => $text ) {
	ck( sprintf( 'no dash but the plain hyphen in the %s', $what ), preg_match( '/[\x{2013}\x{2014}]/u', $text ), 0 );
}

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
