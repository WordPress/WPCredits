<?php
/**
 * The semester report: what a university is handed, and what it is never handed.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The snapshot carries nothing the institution could not print.** A walk over the whole
 *   stored array asserts no key is `email`, `email_key`, `status`, `accessibility`, `hours` or
 *   `grade`, and that no string value passes `is_email()`. The fixture deliberately hands the
 *   generator rows carrying every one of those, so the assertion is about what the generator
 *   leaves behind rather than about a fixture that never held it.
 * - **Consent is the student's, and it is read twice.** Once at generation, and again on every
 *   render through `consent_check()`, so a student who changes their answer to `No` leaves a
 *   document that was generated weeks ago without anybody regenerating it. Both halves are
 *   asserted, including that the stored snapshot is *not* rewritten by a render.
 * - **A candidate quote is not a quote.** A student who wrote something in the "proud of" box
 *   and never answered the permission question contributes nothing at all: the school does not
 *   get to see a quote in order to decide whether to ask for it.
 * - **The two consent questions are separate questions.** The fixture has a student who declines
 *   to be listed and releases a quote without her name. She is in the withheld count and in the
 *   quotes, which is what her two answers said.
 * - **The institution link decides which rows are this school's.** Empty keeps, "contains this
 *   institution" keeps, "names another" drops - on the Students Reports row and on the Feedback
 *   row alike. The fixture has a student whose Feedback row says "yes, with my name" on another
 *   school's record, and she is not listed here.
 * - **Several reports rows for one student are not merged.** Fields are never unioned; when no
 *   row's name matches, that student gets no links and one `ambiguous` in the withheld line.
 * - **Every read is by email, in chunks, through `formula_in( 'Email', ..., true )`.** Never by
 *   an institution-name formula: Airtable's `LOWER()` folds `Ł` and PHP's does not, so the name
 *   formula returns nothing for Uniwersytet Łexample with every line looking correct. The fixture
 *   institution is called that on purpose, and no formula may contain its name.
 * - **A `WP_Error` from any read aborts the whole generation**, message verbatim, and writes no
 *   post: a report with Participation and no Student Projects looks finished.
 * - **The print document is a document, not a page.** No theme part, and every anchor shows its
 *   href as visible text, because the thing this produces is printed and a paper link that says
 *   "here" is a dead link.
 * - **Another institution's post ID and a post ID that does not exist read identically.** A
 *   refusal that only appears for a real post is a lookup service for which reports exist.
 * - **A manager may not answer a permission question for a student.** The one write this module
 *   must never make: nothing reaches Airtable and nothing is stamped.
 *
 * The handlers are reached the way a browser reaches them: `init()` is called, the callbacks it
 * registers are recorded, and the forms and links the screen draws are scraped for their field
 * names. Nothing here knows what the handler methods are called or what the hidden inputs are
 * named, which is the point - this suite was written against the contract and the spec while the
 * two classes were being written, and it is only useful if it does not quietly encode them.
 *
 * Run from the plugin root:  php bin/test-semester-report.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcredits-program-manager/' );
define( 'WPCPM_VERSION', 'test' );

// The two a site always has. `wp_date()` is handed whatever `get_option( 'date_format' )`
// returns, and a stub answering false would print every date as an empty string.
$GLOBALS['opts']       = array(
	'date_format' => 'Y-m-d',
	'time_format' => 'H:i',
);
$GLOBALS['transients'] = array();
$GLOBALS['umeta']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['posts']      = array();
$GLOBALS['next_id']    = 500;
$GLOBALS['modified']   = 1757000000;
$GLOBALS['flash']      = array();
$GLOBALS['hooks']      = array();
$GLOBALS['redirect']   = '';
$GLOBALS['died']       = '';
$GLOBALS['uid']        = 7;
$GLOBALS['manage']     = false;
$GLOBALS['acting']     = '';
$GLOBALS['index']      = array();
$GLOBALS['fetches']    = array();
$GLOBALS['updated']    = array();
$GLOBALS['created']    = array();
$GLOBALS['fail_table'] = '';
$GLOBALS['mail']       = array();
$GLOBALS['rows']       = array();
$GLOBALS['audit']      = array();
$GLOBALS['decisions']  = array();
$GLOBALS['referer']    = array();
$GLOBALS['post_types'] = array();
$GLOBALS['post_meta']  = array();

/* ---- WordPress, stubbed to the parts this code touches ------------------- */

class WP_Error {
	private $code;
	private $message;
	public function __construct( $c = '', $m = '' ) {
		$this->code    = $c;
		$this->message = $m;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '';
	public function __construct( $id = 0, $name = '', $email = '' ) {
		$this->ID           = (int) $id;
		$this->display_name = $name;
		$this->user_email   = $email;
		$this->user_login   = $name;
	}
	public function exists() { return $this->ID > 0; }
}

class WP_Post {
	public $ID = 0, $post_type = '', $post_status = '', $post_title = '', $post_content = '';
	public $post_author = 0, $post_parent = 0, $post_modified_gmt = '', $post_date_gmt = '';
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
// A translation where a check sets one, the string itself otherwise.
function __( $s, $d = null ) { return isset( $GLOBALS['translations'][ $s ] ) ? $GLOBALS['translations'][ $s ] : $s; }
function _x( $s, $c = '', $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_html_e( $s, $d = null ) { echo esc_html( $s ); }
/*
 * Close enough to WordPress to be worth having: a scheme-less value gets `http://` in front of it
 * (which is how a typed email address becomes a URL with a userinfo part), and a scheme outside the
 * allowed list comes back empty. An identity stub here would let no URL ever fail, and two of the
 * assertions below exist because a URL has to be able to.
 */
function esc_url_raw( $u, $p = null ) {
	$u = trim( (string) $u );
	if ( '' === $u ) { return ''; }
	$allowed = null === $p ? array( 'http', 'https', 'mailto' ) : (array) $p;
	$scheme  = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );
	if ( '' === $scheme ) { return 'http://' . $u; }
	return in_array( $scheme, $allowed, true ) ? $u : '';
}
function esc_url( $u, $p = null, $c = 'display' ) { return esc_url_raw( $u, $p ); }
function wp_kses_post( $s ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( str_replace( array( "\r\n", "\r" ), "\n", strip_tags( (string) $s ) ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function is_email( $e ) { return is_string( $e ) && (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function absint( $v ) { return abs( (int) $v ); }
function wp_unslash( $v ) { return $v; }
// Core's own: what is posted here arrives unslashed, and user meta below unslashes what it is
// handed as core does, so a value written to it is slashed first, as the report's stash is.
function wp_slash( $v ) { if ( is_array( $v ) ) { $v = array_map( 'wp_slash', $v ); } return is_string( $v ) ? addslashes( $v ) : $v; }
// Core's own, for the strings, arrays and scalars written here.
function stripslashes_deep( $v ) { return is_array( $v ) ? array_map( 'stripslashes_deep', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_hash( $v, $scheme = 'auth' ) { return md5( (string) $v ); }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( (string) $u ) : parse_url( (string) $u, $c ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
function number_format_i18n( $n, $d = 0 ) { return (string) round( (float) $n, (int) $d ); }
function human_time_diff( $a, $b = 0 ) { return '2 hours'; }
function wp_date( $f, $t = null, $z = null ) { return gmdate( (string) $f, null === $t ? time() : (int) $t ); }
function current_time( $type = 'timestamp', $gmt = 0 ) { return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time(); }
function do_action() {}
function plugins_url( $path = '', $plugin = '' ) { return WPCPM_PLUGIN_URL . ltrim( (string) $path, '/' ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function get_bloginfo( $what = '', $filter = '' ) { return 'charset' === $what ? 'UTF-8' : 'WordPress Credits'; }
function get_locale() { return 'en_US'; }
function is_rtl() { return false; }
function wp_enqueue_style() {}
// The script the Draft now picker's one field registers and enqueues (`WPCPM_Dashboards::render_combo()`),
// recorded.
$GLOBALS['registered_scripts'] = array();
$GLOBALS['enqueued_scripts']   = array();
function wp_register_script( $h, $src = '', $deps = array(), $ver = false, $footer = false ) { $GLOBALS['registered_scripts'][ $h ] = $src; }
function wp_script_is( $h, $list = 'enqueued' ) { return 'registered' === $list ? isset( $GLOBALS['registered_scripts'][ $h ] ) : in_array( $h, $GLOBALS['enqueued_scripts'], true ); }
function wp_enqueue_script( $h = '' ) { $GLOBALS['enqueued_scripts'][] = $h; }
function wp_add_inline_style() {}
function wp_localize_script() {}

/** Every hook the classes register, so a handler can be reached without knowing its name. */
function add_action( $hook, $callback = null, $priority = 10, $args = 1 ) {
	if ( null !== $callback ) {
		$GLOBALS['hooks'][ (string) $hook ][] = $callback;
	}
}

/* Theme parts. The print document must contain none of these, so each leaves a mark. */
function get_header() { echo '<!--WPCPM-THEME-PART:header-->'; }
function get_footer() { echo '<!--WPCPM-THEME-PART:footer-->'; }
function wp_head() { echo '<!--WPCPM-THEME-PART:wp_head-->'; }
function wp_footer() { echo '<!--WPCPM-THEME-PART:wp_footer-->'; }
function get_template_part() { echo '<!--WPCPM-THEME-PART:template-->'; }
function body_class() { echo '<!--WPCPM-THEME-PART:body_class-->'; }
function language_attributes() { echo 'lang="en"'; }

function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
// What a colleague's request does between this one's first look at a report and its second, once (`$GLOBALS['meanwhile']`).
function clean_post_cache( $post ) {
	$do = $GLOBALS['meanwhile'] ?? null;
	unset( $GLOBALS['meanwhile'] );
	if ( $do ) { $do( (int) $post ); }
}
function wp_cache_delete( $key, $group = '' ) { return true; }
function delete_option( $k ) {
	if ( ! array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	unset( $GLOBALS['opts'][ $k ] );
	return true;
}

/**
 * Just enough `$wpdb` for the uninstall sweep's one query, with real LIKE semantics.
 *
 * The lock and the queue are options named after a report, so neither has a name uninstall
 * could carry a list of and the sweep has to go by prefix. `esc_like()` escapes `_`, which
 * matters here more than it looks: both prefixes end in one, and unescaped `wpcpm_report_ask_%`
 * also matches anything spelled with any character in those positions. The decoys in the
 * assertion exist to catch exactly that.
 */
class WPCPM_Fake_WPDB {
	public $options = 'wp_options';
	public function esc_like( $s ) { return addcslashes( (string) $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { return array( 'sql' => $sql, 'args' => $args ); }
	public $rows = null;
	public function query( $query ) {
		$this->rows = $this->rows ? $this->rows : new WPCPM_Test_Options_Wpdb();
		return $this->rows->query( $this->rows->prepare( $query['sql'], ...$query['args'] ) );
	}
	public function get_col( $query ) {
		$found = array();

		foreach ( (array) ( $query['args'] ?? array() ) as $pattern ) {
			$regex = '';

			for ( $i = 0, $n = strlen( (string) $pattern ); $i < $n; $i++ ) {
				$c = $pattern[ $i ];

				if ( '\\' === $c && $i + 1 < $n ) {
					$regex .= preg_quote( $pattern[ ++$i ], '/' );
				} elseif ( '%' === $c ) {
					$regex .= '.*';
				} elseif ( '_' === $c ) {
					$regex .= '.';
				} else {
					$regex .= preg_quote( $c, '/' );
				}
			}

			foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
				if ( preg_match( '/^' . $regex . '$/', (string) $name ) ) { $found[ $name ] = true; }
			}
		}

		return array_keys( $found );
	}
}
$GLOBALS['wpdb'] = new WPCPM_Fake_WPDB();
// The lock a save holds (1.123.145) is WPCPM_Lock's: its statements go to the stand-in every suite of that lock uses.
require_once __DIR__ . '/stubs/options-lock-wpdb.php';
require_once __DIR__ . '/../includes/class-wpcpm-lock.php';
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }

function get_user_meta( $id, $k = '', $single = false ) {
	if ( '' === $k ) { return isset( $GLOBALS['umeta'][ (int) $id ] ) ? $GLOBALS['umeta'][ (int) $id ] : array(); }
	return isset( $GLOBALS['umeta'][ (int) $id ][ $k ] ) ? $GLOBALS['umeta'][ (int) $id ][ $k ] : ( $single ? '' : array() );
}
// As core writes it: `update_metadata()` unslashes every string it is handed, at any depth.
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function is_user_logged_in() { return (int) $GLOBALS['uid'] > 0; }
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/parts-inventory.php';
// The template registry reads every value back as a person reads it (`wp_specialchars_decode()`).
require_once __DIR__ . '/stubs/specialchars.php';
function wp_get_current_user() { return new WP_User( (int) $GLOBALS['uid'], 'Member One', 'member@example.test' ); }
function get_user_by( $by, $value ) {
	if ( 'id' === $by ) {
		$id = (int) $value;
		// A name a check sets for one account (Task 18's hostile words), else the name every other check reads.
		$name = isset( $GLOBALS['user_names'][ $id ] ) ? (string) $GLOBALS['user_names'][ $id ] : 'Person ' . $id;
		return $id > 0 ? new WP_User( $id, $name, 'person' . $id . '@example.test' ) : false;
	}
	return false;
}
function get_users( $args = array() ) { return array(); }

// As core writes a post: `wp_insert_post()` unslashes the fields it is handed (and
// `wp_update_post()` hands it what it was handed), so a field written as given loses a backslash.
function wp_insert_post( $args, $error = false ) {
	// The server ends the request while the night's job writes a draft.
	if ( ! empty( $GLOBALS['drafting_stops'] ) ) { throw new Run_Cut_Short( 'drafting' ); }
	$id   = ++$GLOBALS['next_id'];
	$post = new WP_Post();

	foreach ( (array) $args as $key => $value ) {
		if ( property_exists( $post, $key ) ) { $post->$key = stripslashes_deep( $value ); }
	}

	$post->ID                = $id;
	$post->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $GLOBALS['modified']++ );
	$post->post_date_gmt     = $post->post_modified_gmt;
	$GLOBALS['posts'][ $id ] = $post;

	if ( isset( $args['meta_input'] ) && is_array( $args['meta_input'] ) ) {
		foreach ( $args['meta_input'] as $key => $value ) { update_post_meta( $id, $key, $value ); }
	}

	return $id;
}

function wp_update_post( $args, $error = false ) {
	$id = isset( $args['ID'] ) ? (int) $args['ID'] : 0;

	if ( ! isset( $GLOBALS['posts'][ $id ] ) ) { return 0; }

	foreach ( (array) $args as $key => $value ) {
		if ( 'ID' !== $key && property_exists( $GLOBALS['posts'][ $id ], $key ) ) {
			$GLOBALS['posts'][ $id ]->$key = stripslashes_deep( $value );
		}
	}

	// Every save moves the clock forward by a second, which is what makes a second member's
	// copy of the form stale rather than merely equal.
	$GLOBALS['posts'][ $id ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $GLOBALS['modified']++ );

	// Only where a check asks for it, so no other block's post IDs move: a revision filed as core
	// files one from inside this call, holding the fields as they now stand and each meta key
	// registered with `revisions_enabled`, copied the way `_wp_copy_post_meta()` copies it.
	if ( ! empty( $GLOBALS['file_revisions'] ) && 'revision' !== $GLOBALS['posts'][ $id ]->post_type ) {
		$revision = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'revision',
					'post_status'  => 'inherit',
					'post_parent'  => $id,
					'post_title'   => $GLOBALS['posts'][ $id ]->post_title,
					'post_content' => $GLOBALS['posts'][ $id ]->post_content,
				)
			)
		);

		foreach ( revisioned_keys( $GLOBALS['posts'][ $id ]->post_type ) as $key ) {
			if ( isset( $GLOBALS['pmeta'][ $id ][ $key ] ) ) {
				add_post_meta( $revision, $key, wp_slash( get_post_meta( $id, $key, true ) ) );
			}
		}
	}

	return $id;
}

/** The meta keys a post type registered with `revisions_enabled`, as core lists them. */
function revisioned_keys( $type ) {
	$keys = array();

	foreach ( isset( $GLOBALS['post_meta'][ $type ] ) ? (array) $GLOBALS['post_meta'][ $type ] : array() as $key => $args ) {
		if ( ! empty( $args['revisions_enabled'] ) ) { $keys[] = $key; }
	}

	return $keys;
}

function get_post( $id = null ) {
	$id = $id instanceof WP_Post ? $id->ID : (int) $id;
	return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ] : null;
}
function get_post_status( $id ) { $p = get_post( $id ); return $p ? $p->post_status : false; }
function get_post_modified_time( $format = 'U', $gmt = false, $post = null, $translate = false ) {
	$p = get_post( $post );

	if ( ! $p ) { return false; }

	$stamp = strtotime( $p->post_modified_gmt . ' UTC' );

	return 'U' === $format || 'G' === $format ? (int) $stamp : gmdate( (string) $format, (int) $stamp );
}
function get_post_time( $format = 'U', $gmt = false, $post = null, $translate = false ) {
	return get_post_modified_time( $format, $gmt, $post, $translate );
}
function get_post_field( $field, $post = null, $context = 'display' ) {
	$p = get_post( $post );
	return $p && property_exists( $p, $field ) ? $p->$field : '';
}
// As WordPress's: a private post's title is put through `private_title_format` ("Private: %s"), then `the_title`.
function get_the_title( $post = null ) {
	$p = get_post( $post );
	if ( ! $p ) {
		return '';
	}
	$t = (string) $p->post_title;
	if ( 'private' === $p->post_status ) {
		$t = sprintf( apply_filters( 'private_title_format', 'Private: %s', $p ), $t );
	}
	return apply_filters( 'the_title', $t, $p->ID );
}
function mysql2date( $format, $date, $translate = true ) { return gmdate( (string) $format, (int) strtotime( (string) $date . ' UTC' ) ); }
function get_gmt_from_date( $date, $format = 'Y-m-d H:i:s' ) { return gmdate( $format, (int) strtotime( (string) $date . ' UTC' ) ); }
function date_i18n( $format, $stamp = false, $gmt = false ) { return gmdate( (string) $format, false === $stamp ? time() : (int) $stamp ); }
function wp_list_pluck( $list, $field ) { return array_column( (array) $list, $field ); }
function get_permalink( $id = 0 ) { return 'https://example.test/?p=' . (int) $id; }
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int) $id ] ); return true; }
// As core writes it, the same as user meta above: every string unslashed, at any depth.
function update_post_meta( $id, $k, $v ) { if ( isset( $GLOBALS['on_meta'] ) ) { $GLOBALS['on_meta']( $k ); } $GLOBALS['pmeta'][ (int) $id ][ $k ] = stripslashes_deep( $v ); return true; }
function add_post_meta( $id, $k, $v, $unique = false ) { return update_post_meta( $id, $k, $v ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ); return true; }
function get_post_meta( $id, $k = '', $single = false ) {
	if ( '' === $k ) { return isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array(); }
	if ( ! isset( $GLOBALS['pmeta'][ (int) $id ][ $k ] ) ) { return $single ? '' : array(); }
	return $single ? $GLOBALS['pmeta'][ (int) $id ][ $k ] : array( $GLOBALS['pmeta'][ (int) $id ][ $k ] );
}

/** Enough of `get_posts()` for a post type plus meta equality, which is all these queries do. */
// Another value whenever a post or a field of one is another, as WordPress moves it at every write.
function wp_cache_get_last_changed( $group ) { return md5( serialize( array( $GLOBALS['posts'], $GLOBALS['pmeta'] ) ) ); }
function get_posts( $args = array() ) {
	$GLOBALS['posts_asked'] = ( $GLOBALS['posts_asked'] ?? 0 ) + 1;
	$type   = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
	$fields = isset( $args['fields'] ) ? (string) $args['fields'] : '';
	$out    = array();

	// `any` means every status not excluded from search, and `trash` is excluded from search: the
	// same rule WordPress applies, so a query that says `any` misses trashed rows here too.
	$status = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	$status = 'any' === $status ? array( 'publish', 'private', 'draft', 'pending', 'future', 'inherit' ) : (array) $status;

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( ! in_array( $post->post_type, $type, true ) ) { continue; }
		if ( '' !== (string) $post->post_status && ! in_array( $post->post_status, $status, true ) ) { continue; }

		$ok = true;

		foreach ( isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array() as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
			if ( get_post_meta( $id, $clause['key'], true ) !== $clause['value'] ) { $ok = false; break; }
		}

		if ( isset( $args['meta_key'] ) && isset( $args['meta_value'] )
			&& get_post_meta( $id, $args['meta_key'], true ) !== $args['meta_value'] ) {
			$ok = false;
		}

		if ( $ok ) { $out[] = 'ids' === $fields ? $id : $post; }
	}

	return $out;
}

function register_post_type( $type, $args = array() ) { $GLOBALS['post_types'][ $type ] = $args; return true; }
function register_post_meta( $type, $key, $args = array() ) { $GLOBALS['post_meta'][ $type ][ $key ] = $args; return true; }
function wp_get_post_revisions( $id, $args = array() ) { return isset( $GLOBALS['revisions_of'][ (int) $id ] ) ? $GLOBALS['revisions_of'][ (int) $id ] : array(); }
function get_userdata( $id ) { return get_user_by( 'id', (int) $id ); }
function wp_get_post_revision( $id ) { $p = get_post( $id ); return ( $p && 'revision' === $p->post_type ) ? $p : null; }
/**
 * Core's restore, as far as it writes: the revision's fields go back through `wp_update_post()`
 * slashed ("since data is from DB"), and each revisioned meta key is cleared and copied back with
 * `wp_slash()`. So a restore brings back exactly what the revision holds.
 */
function wp_restore_post_revision( $id ) {
	$GLOBALS['restored'][] = (int) $id;
	$p = get_post( $id );

	if ( ! $p ) { return false; }

	$parent = (int) $p->post_parent;

	if ( 'revision' === $p->post_type && isset( $GLOBALS['posts'][ $parent ] ) ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $parent,
					'post_title'   => $p->post_title,
					'post_content' => $p->post_content,
				)
			)
		);

		foreach ( revisioned_keys( $GLOBALS['posts'][ $parent ]->post_type ) as $key ) {
			delete_post_meta( $parent, $key );

			if ( isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ) {
				add_post_meta( $parent, $key, wp_slash( get_post_meta( $id, $key, true ) ) );
			}
		}
	}

	return $parent;
}

function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$html = '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce-' . esc_attr( $action ) . '" />';
	// Core's own shape (an id equal to the name, then the referer field), where a check asks for it: the Semester
	// reports view's checks (Institution Dashboard, Task 18) compare what a form posts, the referer included, and that
	// the parts' nonce repeats no id. Off, the field is what every earlier check of this suite pinned.
	if ( ! empty( $GLOBALS['core_nonce'] ) ) {
		$html = '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="nonce-' . esc_attr( $action ) . '" />' . ( $referer ? wp_referer_field( false ) : '' );
	}
	if ( $display ) { echo $html; }
	return $html;
}
function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
function wp_verify_nonce( $nonce, $action = -1 ) { return 1; }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) { $GLOBALS['referer'][] = $action; return true; }
function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) { return 1; }
function wp_nonce_url( $url, $action = -1, $name = '_wpnonce' ) {
	return add_query_arg( array( $name => 'nonce-' . $action ), $url );
}
function add_query_arg( $key, $value = null, $url = '' ) {
	if ( is_array( $key ) ) { $url = (string) $value; $pairs = $key; } else { $pairs = array( $key => $value ); }
	// Like core, the fragment stays at the end of the address.
	$hash = strpos( $url, '#' );
	$tail = false === $hash ? '' : substr( $url, $hash );
	$url  = false === $hash ? $url : substr( $url, 0, $hash );
	$join = false === strpos( $url, '?' ) ? '?' : '&';
	$bits = array();
	foreach ( $pairs as $k => $v ) { $bits[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v ); }
	return $url . $join . implode( '&', $bits ) . $tail;
}
function remove_query_arg( $key, $url = '' ) { return $url; }
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['redirect'] = (string) $url; return true; }
function wp_redirect( $url, $status = 302 ) { return wp_safe_redirect( $url, $status ); }
function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['died'] = is_wp_error( $message ) ? $message->get_error_message() : (string) $message;
	echo $GLOBALS['died'];
	wpcpm_test_exit();
}
function wp_get_referer() { return 'https://example.test/institution-dashboard/'; }
function wp_nonce_ays( $action ) { wp_die( 'ays ' . $action ); }
function status_header( $code ) {}
function nocache_headers() {}
function checked( $a, $b = true, $echo = true ) { $out = ( (string) $a === (string) $b ) ? ' checked' : ''; if ( $echo ) { echo $out; } return $out; }
function selected( $a, $b = true, $echo = true ) { $out = ( (string) $a === (string) $b ) ? ' selected' : ''; if ( $echo ) { echo $out; } return $out; }
function disabled( $a, $b = true, $echo = true ) { $out = ( (string) $a === (string) $b ) ? ' disabled' : ''; if ( $echo ) { echo $out; } return $out; }
function wp_next_scheduled( $hook, $args = array() ) { return false; }
function wp_schedule_single_event( $when, $hook, $args = array() ) { return true; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { return true; }

/** The handlers end in `exit`; here they end in an exception the runner can catch. */
class Left extends Exception {}
function wpcpm_test_exit() { throw new Left( (string) $GLOBALS['redirect'] ); }

/* ---- the collaborators, stubbed to their contracts ----------------------- */

class WPCPM_Roles {
	const CAP_MANAGE = 'wpcpm_manage_program';
	const ROLE_INSTITUTION = 'wpcpm_institution';
	public static function resolve_user( $user = null ) {
		if ( $user instanceof WP_User ) { return $user; }
		return wp_get_current_user();
	}
}

class WPCPM_Mentors_Sync {
	const RECORD_ID_PATTERN = '/^rec[A-Za-z0-9]{14}$/';
	public static function is_record_id( $value ) {
		return is_scalar( $value ) && (bool) preg_match( self::RECORD_ID_PATTERN, trim( (string) $value ) );
	}
	public static function tracked_statuses( $settings = null ) {
		return array(
			'active' => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation' ),
			'past'   => array( 'Graduate', 'Dropped out' ),
			'all'    => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Paused', 'Pending graduation', 'Graduate', 'Dropped out' ),
		);
	}

	/** Record ID to name, as the sync's lookup phase writes it. */
	public static function lookups() {
		return array(
			'institutions' => array(
				'recINSTA000000001' => 'Uniwersytet Łexample',
				'recINSTB000000002' => 'Universidad Beta',
				'recINSTC000000003' => 'Instituto Chunk',
				'recINSTD000000004' => 'Universidad Delta',
			),
			'teams'        => array(),
		);
	}

	/** The real one's behavior: record IDs become names, everything else is passed through. */
	public static function resolve( $value, $type ) {
		$value = trim( (string) $value );

		if ( '' === $value || false === strpos( $value, 'rec' ) ) { return $value; }

		$lookups = self::lookups();
		$map     = isset( $lookups[ $type ] ) ? $lookups[ $type ] : array();
		$out     = array();

		foreach ( explode( ',', $value ) as $part ) {
			$part = trim( $part );

			if ( '' === $part ) { continue; }

			if ( ! self::is_record_id( $part ) ) { $out[] = $part; continue; }

			if ( isset( $map[ $part ] ) ) { $out[] = $map[ $part ]; }
		}

		return implode( ', ', $out );
	}
}

class WPCPM_Students_Sync {
	const META_PROGRAM     = 'wpcpm_student_program';
	const META_MENTOR      = 'wpcpm_student_mentor';
	const META_INSTITUTION = 'wpcpm_student_institution';
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	public static function get_program( $user_id ) {
		$stored = get_user_meta( (int) $user_id, self::META_PROGRAM, true );
		return is_array( $stored ) ? $stored : array();
	}
	public static function get_mentor( $user_id ) { return array(); }
}

class WPCPM_Students_Dashboard {
	public static function page_url() { return 'https://example.test/student-dashboard/'; }
	// The real rule (1.123.99): an Administrator on somebody else's card keeps that student.
	public static function card_url( $student_id ) {
		return ( (int) $student_id > 0 && (int) $student_id !== get_current_user_id() && current_user_can( 'wpcpm_manage_program' ) ) ? add_query_arg( 'wpcpm_student_view', (int) $student_id, self::page_url() ) : self::page_url();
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

class WPCPM_Settings {
	public static function get() {
		return array_merge(
			array(
				'students_table'            => 'tblStudents',
				'reports_table'             => 'tblReports',
				'feedback_table'            => 'tblFeedback',
				'institution_active_stages' => array( 'Confirmed', 'Student' ),
				'past_statuses'             => array( 'Graduate', 'Dropped out' ),
			),
			isset( $GLOBALS['settings_extra'] ) && is_array( $GLOBALS['settings_extra'] ) ? $GLOBALS['settings_extra'] : array()
		);
	}
	public static function get_value( $key, $fallback = false ) {
		$settings = self::get();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}
	public static function is_connected() { return true; }
}

/**
 * Airtable, recording every read so the formulas can be inspected.
 *
 * `formula_in()` is the real one's behavior rather than a marker, because two of the
 * assertions in this suite are about what the formula says: that it compares `LOWER({Email})`
 * against a lowercased address, and that it never contains the institution's name.
 */
class WPCPM_Airtable {
	public function __construct( $settings = null ) {}

	public function formula_in( $field, array $values, $lower = false ) {
		$values = array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );

		if ( empty( $values ) ) { return ''; }

		$tests = array();

		foreach ( $values as $value ) {
			$tests[] = $lower
				? sprintf( "LOWER({%s}) = '%s'", $field, strtolower( $value ) )
				: sprintf( "{%s} = '%s'", $field, $value );
		}

		return 1 === count( $tests ) ? $tests[0] : 'OR(' . implode( ',', $tests ) . ')';
	}

	public function formula_contains( $field, array $values, $lower = true ) {
		return empty( $values ) ? '' : 'FIND()';
	}

	public function fetch_all( $table, array $args = array() ) {
		$formula = isset( $args['formula'] ) ? (string) $args['formula'] : '';

		$GLOBALS['fetches'][] = array(
			'table'   => (string) $table,
			'formula' => $formula,
		);

		if ( (string) $table === $GLOBALS['fail_table'] ) {
			return new WP_Error( 'wpcpm_airtable_http', 'Airtable said 503 and the read was abandoned.' );
		}

		$wanted = array();

		if ( preg_match_all( "/'([^']*)'/", $formula, $found ) ) {
			foreach ( $found[1] as $value ) { $wanted[ strtolower( $value ) ] = true; }
		}

		$out = array();

		foreach ( isset( $GLOBALS['rows'][ (string) $table ] ) ? $GLOBALS['rows'][ (string) $table ] : array() as $record ) {
			$email = strtolower( trim( (string) ( isset( $record['fields']['Email'] ) ? $record['fields']['Email'] : '' ) ) );

			if ( isset( $wanted[ $email ] ) ) { $out[] = $record; }
		}

		return $out;
	}

	public function fetch_page( $table, array $args = array() ) {
		$records = $this->fetch_all( $table, $args );
		return is_wp_error( $records ) ? $records : array( 'records' => $records, 'offset' => null );
	}

	public function get_record( $table, $record_id ) {
		foreach ( isset( $GLOBALS['rows'][ (string) $table ] ) ? $GLOBALS['rows'][ (string) $table ] : array() as $record ) {
			if ( (string) $record['id'] === (string) $record_id ) { return $record; }
		}
		return new WP_Error( 'wpcpm_airtable_missing', 'No such record.' );
	}

	public function update_records( $table, array $records ) {
		foreach ( $records as $record ) { $GLOBALS['updated'][] = $record; }
		return array_column( $records, 'id' );
	}

	public function create_records( $table, array $records ) {
		$ids = array();
		foreach ( $records as $record ) {
			$GLOBALS['created'][] = $record['fields'];
			$ids[]                = sprintf( 'recNEW%011d', count( $GLOBALS['created'] ) );
		}
		return $ids;
	}

	/** The real one, byte for byte: three shapes come back from the API and all three flatten. */
	public static function flatten( $value, $glue = ', ' ) {
		if ( is_array( $value ) ) {
			if ( isset( $value['name'] ) && is_scalar( $value['name'] ) ) { return (string) $value['name']; }

			$parts = array();

			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) { $parts[] = (string) $item; } elseif ( is_array( $item ) && isset( $item['name'] ) && is_scalar( $item['name'] ) ) { $parts[] = (string) $item['name']; }
			}

			return implode( $glue, array_filter( $parts, 'strlen' ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/** Also the real one: a link cell is an array, and anything else holds no link at all. */
	public static function link_ids( $value ) {
		if ( ! is_array( $value ) ) { return array(); }

		$ids = array();

		foreach ( $value as $item ) {
			if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) {
				$ids[] = $item;
			} elseif ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$ids[] = (string) $item['id'];
			}
		}

		return $ids;
	}
}

/** The roster index, stubbed to its contract: an envelope with a read time and rows. */
class WPCPM_Roster_Index {
	const NEVER_SHOWN = array( 'SPAM', 'Duplicated' );

	public static function read( $record_id ) {
		$store = isset( $GLOBALS['index'][ (string) $record_id ] )
			? $GLOBALS['index'][ (string) $record_id ]
			: array( 'read' => 0, 'rows' => array() );

		return array( 'v' => 4, 'read' => (int) $store['read'], 'rows' => $store['rows'] );
	}

	public static function rows( $record_id ) { return self::read( $record_id )['rows']; }

	public static function prime( array $record_ids ): void { $GLOBALS['primed'][] = $record_ids; }

	public static function groups( $record_id, $cohort = '' ) {
		$groups  = array( 'current' => array(), 'waiting' => array(), 'finished' => array(), 'not_started' => array() );
		$tracked = WPCPM_Mentors_Sync::tracked_statuses();
		$narrow  = WPCPM_Cohort::is_key( $cohort );

		foreach ( self::rows( $record_id ) as $key => $row ) {
			$status = trim( (string) ( isset( $row['status'] ) ? $row['status'] : '' ) );
			if ( in_array( $status, self::NEVER_SHOWN, true ) ) { continue; }
			if ( $narrow && WPCPM_Cohort::key( isset( $row['start'] ) ? $row['start'] : '' ) !== $cohort ) { continue; }
			if ( in_array( $status, $tracked['active'], true ) ) {
				$groups[ empty( $row['reports'] ) ? 'waiting' : 'current' ][ $key ] = $row;
				continue;
			}
			if ( in_array( $status, $tracked['past'], true ) ) { $groups['finished'][ $key ] = $row; continue; }
			$groups['not_started'][ $key ] = $row;
		}

		return $groups;
	}
}

class WPCPM_Institutions_Index {
	public static function row( $record_id ) {
		$names = array(
			'recINSTA000000001' => 'Uniwersytet Łexample',
			'recINSTB000000002' => 'Universidad Beta',
			'recINSTC000000003' => 'Instituto Chunk',
			'recINSTD000000004' => 'Universidad Delta',
		);

		// $GLOBALS['inst_rows'] is read first, because it is what a test just set up for this
		// run; the map above is only the shared default the older fixtures rely on and never
		// disagrees with it where the two overlap (A, B, C). The job's own fixtures (a dozen
		// "Job University" rows, made up per run) exist only in $GLOBALS['inst_rows'].
		$live = isset( $GLOBALS['inst_rows'][ (string) $record_id ]['name'] ) ? trim( (string) $GLOBALS['inst_rows'][ (string) $record_id ]['name'] ) : '';
		$name = '' !== $live ? $live : ( isset( $names[ (string) $record_id ] ) ? $names[ (string) $record_id ] : '' );

		return array(
			'record_id' => (string) $record_id,
			'name'      => $name,
			'stage'     => 'Confirmed',
			'country'   => 'PL',
		);
	}
	public static function rows() { return isset( $GLOBALS['inst_rows'] ) && is_array( $GLOBALS['inst_rows'] ) ? $GLOBALS['inst_rows'] : array(); }
	public static function has( $record_id ) { return '' !== self::row( $record_id )['name']; }
}

class WPCPM_Institution_Agreement {
	public static function is_settled( $record_id ) { return true; }
}

class WPCPM_Institution_Members {
	const META_RECORD  = 'wpcpm_institution_record_id';
	const META_PROFILE = 'wpcpm_institution_profile';
	public static function institution_of( $user = null ) { return (string) $GLOBALS['acting']; }
	public static function memberships_of( $user = null ) {
		return '' === (string) $GLOBALS['acting'] ? array() : array( (string) $GLOBALS['acting'] );
	}
	public static function is_member( $user = null ) { return '' !== (string) $GLOBALS['acting']; }
	public static function members_of( $record_id ) {
		return isset( $GLOBALS['members'][ (string) $record_id ] ) ? $GLOBALS['members'][ (string) $record_id ] : array();
	}
}

class WPCPM_Institution_Roster {
	const TYPE_REPORT = 'report';
	// The switcher argument. Copied, and checked against the real class below: a manager's
	// redirect after asking carries it, and without it they land on whichever institution is
	// their own fallback and read another school's report as the answer.
	const ARG_VIEW = 'wpcpm_institution_view';
	public static function resolve_institution( $viewer = null, $can_manage = false ) { return (string) $GLOBALS['acting']; }
	public static function switcher_options() { return array(); }
	public static function claim( $record, $action, $type = 'student', $user = null ) {
		return WPCPM_Institution_Policy::refusal();
	}
}

require_once __DIR__ . '/stubs/institution-card-url.php';
class WPCPM_Institutions_Dashboard {
	const VIEW_REPORTS = 'reports';
	const PAGE_ARG = 'wpcpm_page';
	const PAGE_WRITE   = 'write';
	const PAGE_PRINTS  = 'prints';
	// The page of the view asked for, and its row of links, as the real class answers (bin/test-institutions-dashboard.php).
	public static function page_shown( $view, array $pages ) { $asked = isset( $_GET['wpcpm_page'] ) && is_scalar( $_GET['wpcpm_page'] ) ? (string) $_GET['wpcpm_page'] : ''; return isset( $pages[ $asked ] ) ? $asked : (string) key( $pages ); }
	public static function pages_row( $view, $title, array $pages, $shown, $managed, array $args = array() ) {
		$items = array();
		foreach ( $pages as $page => $words ) { $items[] = $words + array( 'href' => self::view_url( $view, $managed, array( 'wpcpm_page' => $page ) + $args ), 'current' => $page === $shown, 'anchors' => array() ); }
		return WPCPM_UI::pages( array( 'label' => $title, 'items' => $items ) );
	}
	public static function page_url() { return 'https://example.test/institution-dashboard/'; }
	// The page's addresses, as the real class builds them (bin/stubs/institution-card-url.php, checked against it
	// in bin/test-institution-ways-back.php).
	public static function view_url( $view = 'overview', $record = '', array $args = array() ) { return wpcpm_test_institution_view_url( self::page_url(), $view, $record, $args ); }
	public static function view_of( $card ) { return wpcpm_test_institution_view_of( $card ); }
	public static function card_url( $card, $record = '', $item = '', array $args = array() ) { return wpcpm_test_institution_card_url( self::page_url(), $card, $record, $item, $args ); }
	public static function requested_record() { return wpcpm_test_institution_requested_record(); }
	public static function way_back( $card ) { return wpcpm_test_institution_way_back( self::page_url(), $card ); }
}

class WPCPM_Administrators_Dashboard {
	public static function card_url( $card, $item = '' ) { require_once __DIR__ . '/stubs/card-url.php'; return wpcpm_test_card_url( self::page_url(), $card, $item ); }
	public static function page_url() { return 'https://example.test/administrator-dashboard/'; }
}

class WPCPM_Institution_Audit {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_SYSTEM  = 'system';
	const EVIDENCE_CACHE = 'cache';
	const EVIDENCE_LIVE  = 'live';
	public static function record( array $entry ) { $GLOBALS['audit'][] = $entry; return 1; }
}

class WPCPM_Flash {
	const META     = 'wpcpm_flash';
	const KEPT_MAX = 60000;
	public static function set( $channel, $value, $user = 0 ) { $GLOBALS['flash'][ $channel ] = $value; }
	public static function take( $channel, $user = 0 ) {
		$value = isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : null;
		unset( $GLOBALS['flash'][ $channel ] );
		return $value;
	}
	// A refused form's kept answers, in the same bag (1.123.58): what the feedback handler keeps.
	public static function keep( $form, array $values, array $problems = array() ) { $GLOBALS['flash'][ 'kept:' . $form ] = array( 'values' => $values, 'problems' => $problems ); }
	public static function kept( $form ) { $entry = self::take( 'kept:' . $form ); return is_array( $entry ) ? $entry : array( 'values' => array(), 'problems' => array() ); }
	public static function forget( $form ) { self::take( 'kept:' . $form ); }
	public static function peek( $channel, $user = 0 ) {
		return isset( $GLOBALS['flash'][ $channel ] ) ? $GLOBALS['flash'][ $channel ] : null;
	}
}

class WPCPM_Mail {
	/** The site's name as WordPress stores it, which every email's `{site_name}` is handed. */
	public static function site_name() {
		return (string) get_bloginfo( 'name' );
	}
	/** Records who, under which id, and the subject and body the builder hands the mail layer. */
	public static function send( $recipient, $context, $build ) {
		$user = $recipient instanceof WP_User ? $recipient : get_user_by( 'id', (int) $recipient );

		if ( ! $user instanceof WP_User || ! $user->exists() ) { return false; }

		$message           = is_callable( $build ) ? call_user_func( $build, $user ) : array();
		$GLOBALS['mail'][] = array( 'to' => $user->ID, 'context' => (string) $context, 'subject' => isset( $message['subject'] ) ? $message['subject'] : '', 'body' => isset( $message['body'] ) ? $message['body'] : '' );

		return true;
	}
	public static function send_to( $email, $context, $build, $locale = '' ) {
		$GLOBALS['mail'][] = array( 'to' => (string) $email, 'context' => (string) $context );
		return true;
	}
}

class WPCPM_Ceiling {
	public static function claim( $key, $limit, $window, $amount = 1 ) {
		$GLOBALS['ceiling'][ $key ] = ( isset( $GLOBALS['ceiling'][ $key ] ) ? $GLOBALS['ceiling'][ $key ] : 0 ) + max( 1, (int) $amount );
		return $GLOBALS['ceiling'][ $key ] <= (int) $limit;
	}
}

/** A run that the server ended: nothing of the job is asked after it. */
class Run_Cut_Short extends Error {}

/**
 * The module, reduced to the one thing the job asks of it: telling the managers. What is
 * recorded is the context and which setting named the recipients, which is the whole of the
 * contract the report has with it.
 */
class WPCPM_Institutions {
	public static function notify_managers( $context, $build, $setting_key = 'agreement_notify' ) {
		// What another run does while the email is sent.
		if ( ! empty( $GLOBALS['mail_meets'] ) ) {
			$meets                 = $GLOBALS['mail_meets'];
			$GLOBALS['mail_meets'] = null;
			$meets();
		}
		if ( ! empty( $GLOBALS['mail_refused'] ) ) {
			return 0;
		}
		// The server ends the request in the middle of the email: no answer, and nothing after it runs.
		if ( ! empty( $GLOBALS['mail_stops'] ) ) {
			throw new Run_Cut_Short( 'email' );
		}
		$message = is_callable( $build ) ? call_user_func( $build, new WP_User( 99, 'Manager', 'administrator@example.test' ) ) : array();
		$GLOBALS['mail'][] = array( 'to' => 'managers:' . $setting_key, 'context' => (string) $context, 'subject' => isset( $message['subject'] ) ? $message['subject'] : '', 'body' => isset( $message['body'] ) ? $message['body'] : '' );
		return 1;
	}
}

class WPCPM_Contribution_Teams {
	public static function names() { return array( 'Documentation', 'Training', 'Polyglots', 'Marketing', 'Design' ); }
	public static function all() { return self::names(); }
}

/**
 * The fence, as a faithful miniature.
 *
 * Allowed for a manager, and for a member whose own institution is among the subject's. That
 * is enough for this suite because what is being tested is which institution the subject names,
 * not how the real policy decides: `subject_post()` reads the institution off the post's own
 * meta and never off the form, which is what makes another school's post ID a refusal.
 */
class WPCPM_Institution_Policy {
	const GROUND_MANAGER = 'manager';
	const GROUND_MEMBER  = 'member';
	const GROUND_TUTOR   = 'tutor';

	const ACT_VIEW_ROSTER          = 'view_roster';
	const ACT_VIEW_SEMESTER_REPORT = 'view_semester_report';
	const ACT_EDIT_SEMESTER_REPORT = 'edit_semester_report';
	const ACT_EXPORT               = 'export';

	const REFUSAL_CODE = 'wpcpm_inst_unknown';

	public static function subject_institution( $record_id ) {
		return array(
			'type'            => 'institution',
			'id'              => (string) $record_id,
			'institution_ids' => array( (string) $record_id ),
			'evidence'        => 'index',
		);
	}

	public static function subject_post( WP_Post $post, $meta_key ) {
		$record = trim( (string) get_post_meta( $post->ID, $meta_key, true ) );

		return array(
			'type'            => 'semester_report',
			'id'              => (int) $post->ID,
			'institution_ids' => '' === $record ? array() : array( $record ),
			'evidence'        => 'cache',
		);
	}

	public static function decide( $action, array $subject, $user = null ) {
		$ids = array_values( array_filter( (array) $subject['institution_ids'], array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) );

		$GLOBALS['decisions'][] = array( 'action' => (string) $action, 'ids' => $ids );

		if ( $GLOBALS['manage'] ) {
			return array(
				'allowed'     => true,
				'ground'      => self::GROUND_MANAGER,
				'institution' => isset( $ids[0] ) ? $ids[0] : '',
				'fields'      => null,
				'why'         => '',
			);
		}

		// A school whose agreement is not settled (Task 18's per-reader checks): the real policy refuses its people
		// every action but the ungated ones, and this card asks none of those.
		if ( ! empty( $GLOBALS['policy_locked'] ) ) {
			return array( 'allowed' => false, 'ground' => '', 'institution' => '', 'fields' => array(), 'why' => 'locked' );
		}

		// The real map's row for this action holds only GROUND_MANAGER: the approval design
		// of 4 September 2026, decision 1, gives the write to the program and not to a member.
		if ( self::ACT_EDIT_SEMESTER_REPORT === $action ) {
			return array( 'allowed' => false, 'ground' => '', 'institution' => '', 'fields' => array(), 'why' => 'no-ground' );
		}

		if ( '' !== (string) $GLOBALS['acting'] && in_array( (string) $GLOBALS['acting'], $ids, true ) ) {
			return array(
				'allowed'     => true,
				// A tutor's ground where a check names it (Task 18), else a representative's.
				'ground'      => ! empty( $GLOBALS['policy_ground'] ) ? (string) $GLOBALS['policy_ground'] : self::GROUND_MEMBER,
				'institution' => (string) $GLOBALS['acting'],
				'fields'      => null,
				'why'         => '',
			);
		}

		return array( 'allowed' => false, 'ground' => '', 'institution' => '', 'fields' => array(), 'why' => 'no-ground' );
	}

	public static function refusal() {
		return new WP_Error( self::REFUSAL_CODE, 'That record is not on your roster.' );
	}

	public static function scope( array $decision, array $keyed ) {
		if ( empty( $decision['allowed'] ) || ! array_key_exists( 'fields', $decision ) ) { return array(); }
		if ( null === $decision['fields'] ) { return $keyed; }
		$permitted = array();
		foreach ( (array) $decision['fields'] as $key ) { $permitted[ (string) $key ] = true; }
		return array_intersect_key( $keyed, $permitted );
	}
}

/* ---- the real pieces ----------------------------------------------------- */

// Declares add_filter() and apply_filters(), which run what is hooked: the program map is made of filters.
require_once __DIR__ . '/stubs/compiled-seeds.php';
require_once __DIR__ . '/stubs/view-faults.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
// The real class, not a stand-in: WPCPM_Return::url() is what a refused Draft now (final
// review, Important 2) has to resolve through, and a stub could quietly disagree with it.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
// The real one field for a long list, which the Draft now picker draws its institution with.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
// WPCPM_Ceiling is stubbed above, so a test can pre-fill $GLOBALS['ceiling'] to make a claim
// land full; the real option-backed class is not loaded here, and nothing this suite exercises
// (class-wpcpm-student-report-form.php's fields() included) calls the real one.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
// The template registry, which words the screen's three emails since 1.122.21, and the catalog that
// names them.
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
// The shared parts, which the card draws on wherever it is drawn since Task 23 (the Institution Dashboard is its one
// caller, always on the parts): loaded here, before the first drawing, with the referer field the parts' nonce prints.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
function wp_referer_field( $display = true ) {
	$field = '<input type="hidden" name="_wp_http_referer" value="/administrator-dashboard/" />';
	if ( $display ) {
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A constant.
	}
	return $field;
}

// The program map and the report forms are the compiled tracks' (bin/stubs/compiled-seeds.php).
WPCPM_Tracks::init();
wpcpm_seed_compiled_options( $GLOBALS['opts'] );

$fails = 0;
$total = 0;

/**
 * Assert and report.
 *
 * @param string $label What is being checked, as a sentence.
 * @param mixed  $got   What the code returned.
 * @param mixed  $want  What it should have returned.
 */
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

function has( $haystack, $needle ) { return false !== strpos( (string) $haystack, (string) $needle ); }

/**
 * Run whatever was registered on one hook.
 *
 * Nothing here is WordPress, so a post type registered on `init` is registered nowhere until
 * something calls the callback. The alternative is asserting that `init()` registers a hook and
 * never looking at what the hook does, which is how a post type ships public.
 *
 * @param string $hook Hook name.
 */
function fire( $hook ) {
	foreach ( isset( $GLOBALS['hooks'][ $hook ] ) ? $GLOBALS['hooks'][ $hook ] : array() as $callback ) {
		call_user_func( $callback );
	}
}

/*
 * The classes under test, plus the feedback form the consent is written on.
 *
 * Loaded through a rewrite rather than `require`, because every one of them ends a handler in
 * `exit` and the runner has to survive them. ABSPATH is defined above, so the guard at the top
 * of each file is dead code and rewriting the `exit;` inside it costs nothing.
 */
$missing = array();

foreach ( array(
	'includes/modules/class-wpcpm-student-feedback.php',
	'includes/modules/class-wpcpm-semester-report.php',
	'includes/modules/class-wpcpm-semester-report-screen.php',
) as $relative ) {
	$path = WPCPM_PLUGIN_DIR . $relative;

	if ( ! is_readable( $path ) ) {
		$missing[] = $relative;
		continue;
	}

	$source = (string) file_get_contents( $path );
	$source = preg_replace( '/^<\?php/', '', $source, 1 );
	$source = str_replace( "defined( 'ABSPATH' ) || exit;", '', $source );
	// Evaluated code has no directory of its own to load from.
	$source = str_replace( "require_once dirname( __DIR__ ) . '/class-wpcpm-read-once.php';", "require_once '" . dirname( __DIR__ ) . "/includes/class-wpcpm-read-once.php';", $source );
	$source = preg_replace( '/^\s*exit;\s*$/m', "\t\twpcpm_test_exit();", $source );

	eval( $source );
}

if ( ! empty( $missing ) ) {
	printf( "MISSING  %s\n", implode( "\n         ", $missing ) );
	echo "\nThe semester report classes are not on disk yet, so nothing below can run.\n";
	exit( 1 );
}

// The real rule for a test name and the one helper that asks it (Ruling 21): neither ends in `exit`
// past the guard, so a plain require does.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';

/* ---- the fixture --------------------------------------------------------- */

// Named with a Polish diacritic on purpose: the reads are by email precisely because a formula
// built from this name would fetch nothing, and one assertion below is that no formula holds it.
$A = 'recINSTA000000001';
$B = 'recINSTB000000002';
$C = 'recINSTC000000003';
$D = 'recINSTD000000004';

$COHORT = '2026-H1';
$PREV   = '2025-H2';

$LIST_FIELD  = 'F3 - Report: my institution may list me in its semester report';
$QUOTE_FIELD = 'F3 - Report: my institution may quote my feedback in its semester report';
$QUOTE_TEXT  = 'F3 - One example of a contribution you are proud of';

/**
 * One roster index row, in the shape the students sync writes.
 *
 * @param string $record Students record ID.
 * @param string $name   Full name.
 * @param string $status Airtable status.
 * @param string $start  Start date.
 * @param array  $extra  Overrides.
 * @return array
 */
function row( $record, $name, $status, $start, array $extra = array() ) {
	$email = strtolower( str_replace( ' ', '.', $name ) ) . '@example.test';

	return $extra + array(
		'record_id'      => $record,
		'name'           => $name,
		'email'          => $email,
		'email_key'      => $email,
		'status'         => $status,
		'institution'    => 'recINSTA000000001',
		'start'          => $start,
		'end'            => '',
		'has_mentor'     => true,
		'username'       => '',
		'field_of_study' => '',
		'tutor'          => '',
		'mentor_name'    => 'Marta Mentor',
		'team'           => '',
		'website'        => '',
		// On the row and never in the document: a school is told how many students it sent and
		// how they are getting on, not how many hours each of them has logged.
		'hours'          => '87.5',
		// The disclosure the index's own cleaner drops. Here so the walk below is asserting
		// what the generator leaves out rather than what the fixture never held.
		'accessibility'  => 'Uses a screen reader',
		'import_key'     => '',
		'reports'        => array(),
		'user_id'        => 0,
	);
}

$GLOBALS['index'][ $A ] = array(
	'read' => 1756900000,
	'rows' => array(
		'recSTUA0000000001' => row( 'recSTUA0000000001', 'Ana Example', 'In Sensei', '2026-02-10', array( 'user_id' => 11 ) ),
		'recSTUA0000000002' => row( 'recSTUA0000000002', 'Bruno Kowalski', 'In Sensei', '2026-02-11', array( 'user_id' => 12 ) ),
		'recSTUA0000000003' => row( 'recSTUA0000000003', 'Carla Nowak', 'Graduate', '2026-03-01', array( 'user_id' => 13 ) ),
		'recSTUA0000000004' => row( 'recSTUA0000000004', 'Dana Ortiz', 'In Sensei', '2026-02-12', array( 'user_id' => 14 ) ),
		'recSTUA0000000005' => row( 'recSTUA0000000005', 'Eva Zielinska', 'In Sensei', '2026-02-13', array( 'user_id' => 15 ) ),
		'recSTUA0000000006' => row( 'recSTUA0000000006', 'Felipe Silva', 'Developer Track', '2026-04-01', array( 'user_id' => 16 ) ),
		'recSTUA0000000007' => row( 'recSTUA0000000007', 'Gustavo Lima', 'Not moving forward', '2026-05-01' ),
		'recSTUA0000000008' => row( 'recSTUA0000000008', 'Hanna Weiss', 'Dropped out', '2026-02-14' ),
		'recSTUA0000000009' => row( 'recSTUA0000000009', 'Iker Ambiguo', 'In Sensei', '2026-02-15', array( 'user_id' => 19 ) ),
		'recSTUA0000000010' => row( 'recSTUA0000000010', 'Jonas Pending', 'Pending graduation', '2026-06-01' ),
		'recSTUA0000000011' => row( 'recSTUA0000000011', 'Spam Bot', 'SPAM', '2026-02-10' ),
		'recSTUA0000000012' => row( 'recSTUA0000000012', 'Twice Over', 'Duplicated', '2026-02-10' ),
		// The semester before, for the two-number comparison and nothing else.
		'recSTUA0000000013' => row( 'recSTUA0000000013', 'Jana Reyes', 'Graduate', '2025-09-01' ),
		'recSTUA0000000014' => row( 'recSTUA0000000014', 'Karol Bak', 'Dropped out', '2025-10-01' ),
	),
);

$GLOBALS['index'][ $B ] = array(
	'read' => 1756900001,
	'rows' => array(
		'recSTUB0000000001' => array( 'record_id' => 'recSTUB0000000001', 'name' => 'Beta Student', 'email' => 'beta@example.test', 'email_key' => 'beta@example.test', 'status' => 'In Sensei', 'start' => '2026-02-01', 'institution' => 'recINSTB000000002', 'reports' => array(), 'user_id' => 0 ),
	),
);

$GLOBALS['index'][ $D ] = array(
	'read' => 1756900002,
	'rows' => array(
		'recSTUD0000000001' => array( 'record_id' => 'recSTUD0000000001', 'name' => 'Delta Student', 'email' => 'delta@example.test', 'email_key' => 'delta@example.test', 'status' => 'In Sensei', 'start' => '2026-02-01', 'institution' => 'recINSTD000000004', 'reports' => array(), 'user_id' => 0 ),
	),
);

// A hundred and twenty students in one cohort, for the chunk arithmetic and nothing else.
$chunk_rows = array();

for ( $n = 1; $n <= 120; $n++ ) {
	$id                = sprintf( 'recSTUC%010d', $n );
	$chunk_rows[ $id ] = array(
		'record_id'   => $id,
		'name'        => 'Chunk Student ' . $n,
		'email'       => 'chunk' . $n . '@example.test',
		'email_key'   => 'chunk' . $n . '@example.test',
		'status'      => 'In Sensei',
		'start'       => '2026-02-01',
		'institution' => $C,
		'reports'     => array(),
		'user_id'     => 0,
	);
}

$GLOBALS['index'][ $C ] = array( 'read' => 1756900003, 'rows' => $chunk_rows );

/**
 * One Students Reports row.
 *
 * @param string $id     Airtable record ID.
 * @param string $email  Email address.
 * @param string $name   Name as the reports row spells it.
 * @param array  $links  Institution link value.
 * @param array  $fields The rest of the cells.
 * @return array
 */
function report_row( $id, $email, $name, array $links, array $fields = array() ) {
	return array(
		'id'     => $id,
		'fields' => $fields + array(
			'Email'                   => $email,
			'Name'                    => $name,
			'Educational institution' => $links,
			// Never generated, each for its own reason. Present so the assertions below are
			// about the generator's restraint rather than about an empty fixture.
			'Hours'                   => '112',
			'Contribution Project Summary' => 'A project summary the school is not sent.',
			'Mentor'                  => array( 'recMENTOR000000001' ),
		),
	);
}

$GLOBALS['rows']['tblReports'] = array(
	report_row(
		'recREPA0000000001',
		'ana.example@example.test',
		'Ana Example',
		array( $A ),
		array(
			'Main Contribution Team'                          => 'Documentation',
			'Personal Website URL'                            => 'https://ana.example.test/',
			'Post Reflection: Building Your Personal Website' => 'https://ana.example.test/hello-website/',
			'Closing post URL'                                => 'https://ana.example.test/closing/',
			'WP event participation URL'                      => 'https://europe.wordcamp.org/2026/',
		)
	),
	// No institution link at all, which is the common case in the base and is kept.
	report_row(
		'recREPA0000000002',
		'bruno.kowalski@example.test',
		'Bruno Kowalski',
		array(),
		array(
			'Main Contribution Team'            => 'Documentation',
			'Personal Website URL'              => 'https://www.bruno.example.test/blog',
			'Post Reflection: Halfway Check-In' => 'https://www.bruno.example.test/blog/halfway/',
			'WP event participation URL'        => 'https://europe.wordcamp.org/2026/',
		)
	),
	report_row( 'recREPA0000000003', 'carla.nowak@example.test', 'Carla Nowak', array( $A ), array( 'Main Contribution Team' => 'Training' ) ),
	// Named to another institution: dropped whole, so Dana has no links, no team and no event.
	report_row(
		'recREPA0000000004',
		'dana.ortiz@example.test',
		'Dana Ortiz',
		array( $B ),
		array(
			'Main Contribution Team'     => 'Design',
			'Personal Website URL'       => 'https://dana.example.test/',
			'WP event participation URL' => 'https://example.test/dana-event/',
		)
	),
	// Consented by her blog address and has no blog address: withheld rather than named.
	report_row( 'recREPA0000000005', 'eva.zielinska@example.test', 'Eva Zielinska', array( $A ), array( 'Main Contribution Team' => 'Training' ) ),
	// Two links, one of which is this institution: kept.
	report_row(
		'recREPA0000000006',
		'felipe.silva@example.test',
		'Felipe Silva',
		array( $B, $A ),
		array(
			'Main Contribution Team'     => 'Polyglots',
			'Personal Website URL'       => 'https://felipe.example.test/',
			'Closing post URL'           => 'https://felipe.example.test/closing/',
			'WP event participation URL' => 'https://wordcamp.org/central-america-2026/',
		)
	),
	// In the cohort and on this school's roster, but she released nothing: her team counts and
	// her event does not, because an event is printed per consenting student.
	report_row(
		'recREPA0000000007',
		'hanna.weiss@example.test',
		'Hanna Weiss',
		array( $A ),
		array(
			'Main Contribution Team'     => 'Documentation',
			'WP event participation URL' => 'https://example.test/hanna-event/',
		)
	),
	// Two rows for one student, neither spelling her name as the roster does.
	report_row( 'recREPA0000000008', 'iker.ambiguo@example.test', 'Iker A. Ambiguo', array( $A ), array( 'Main Contribution Team' => 'Marketing', 'Closing post URL' => 'https://iker.example.test/one/' ) ),
	report_row( 'recREPA0000000009', 'iker.ambiguo@example.test', 'I. Ambiguo', array( $A ), array( 'Main Contribution Team' => 'Marketing', 'Closing post URL' => 'https://iker.example.test/two/' ) ),
);

/**
 * One Feedback row.
 *
 * @param string $id      Airtable record ID.
 * @param string $email   Email address.
 * @param string $name    Name.
 * @param array  $links   Institution link value.
 * @param string $listing The listing permission answer.
 * @param string $quoting The quoting permission answer.
 * @param string $text    The quote itself.
 * @return array
 */
function feedback_row( $id, $email, $name, array $links, $listing, $quoting, $text ) {
	return array(
		'id'     => $id,
		'fields' => array(
			'Email'                                                => $email,
			'Name'                                                 => $name,
			'Institution'                                          => $links,
			'F3 - Report: my institution may list me in its semester report' => $listing,
			'F3 - Report: my institution may quote my feedback in its semester report' => $quoting,
			'F3 - One example of a contribution you are proud of' => $text,
			// A rating, and an aggregate over ten people is a disclosure about ten people.
			'F3 - Overall experience so far'                       => '5',
		),
	);
}

$GLOBALS['rows']['tblFeedback'] = array(
	feedback_row( 'recFDBA0000000001', 'ana.example@example.test', 'Ana Example', array( $A ), 'Yes, with my name', 'Yes, with my name', 'Contributing to Documentation changed how I read code.' ),
	feedback_row( 'recFDBA0000000002', 'bruno.kowalski@example.test', 'Bruno Kowalski', array( $A ), 'Yes, by my blog address only', 'Yes, without my name', 'The mentor calls were the best part of the term.' ),
	// Declines to be listed and releases a quote without her name: two questions, two answers.
	feedback_row( 'recFDBA0000000003', 'carla.nowak@example.test', 'Carla Nowak', array( $A ), 'No', 'Yes, without my name', 'I would tell any student on my course to try it.' ),
	// Wrote something in the box and answered neither question: contributes nothing at all.
	feedback_row( 'recFDBA0000000004', 'dana.ortiz@example.test', 'Dana Ortiz', array( $A ), '', '', 'A quote nobody has released.' ),
	// Gave permission and wrote nothing: a permission with nothing to quote is not a quote.
	feedback_row( 'recFDBA0000000005', 'eva.zielinska@example.test', 'Eva Zielinska', array( $A ), 'Yes, by my blog address only', 'Yes, with my name', '' ),
	feedback_row( 'recFDBA0000000006', 'felipe.silva@example.test', 'Felipe Silva', array( $A ), 'Yes, with my name', 'Yes, without my name', 'I shipped my first patch in week three.' ),
	feedback_row( 'recFDBA0000000007', 'iker.ambiguo@example.test', 'Iker Ambiguo', array( $A ), 'Yes, with my name', '', '' ),
	// Her consent is recorded against another institution's record, so this one never sees it.
	feedback_row( 'recFDBA0000000008', 'hanna.weiss@example.test', 'Hanna Weiss', array( $B ), 'Yes, with my name', 'Yes, with my name', 'A quote released to a different school.' ),
);

/** The snapshot id of one address: stable, and not the address. */
function report_id_of( $email_key ) { return substr( wp_hash( strtolower( trim( (string) $email_key ) ) ), 0, 12 ); }

/** One entry of a snapshot list, by its id. */
function entry_by_id( array $list, $id ) {
	foreach ( $list as $entry ) {
		if ( isset( $entry['id'] ) && (string) $entry['id'] === (string) $id ) { return $entry; }
	}
	return null;
}

/** A student's links as a label => url map, so the order of the list is not pinned here. */
function links_map( $entry ) {
	$out = array();

	foreach ( isset( $entry['links'] ) ? (array) $entry['links'] : array() as $link ) {
		$out[ (string) $link['label'] ] = (string) $link['url'];
	}

	return $out;
}

/** Every string in a nested array, with the key it sat under. */
function walk_pairs( $value, $key = '', array &$out = array() ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $child_key => $child ) { walk_pairs( $child, $child_key, $out ); }
		return $out;
	}

	$out[] = array( 'key' => (string) $key, 'value' => $value );

	return $out;
}

echo "\n=== The contract: the post type, the meta and the eight sections ===\n";

ck( 'the post type is the spec\'s', WPCPM_Semester_Report::POST_TYPE, 'wpcpm_inst_report' );
ck( 'the institution meta key is the policy\'s input', WPCPM_Semester_Report::META_INSTITUTION, '_wpcpm_report_institution' );
ck( 'the cohort key', WPCPM_Semester_Report::META_COHORT, '_wpcpm_report_cohort' );
ck( 'the snapshot key', WPCPM_Semester_Report::META_DATA, '_wpcpm_report_data' );
ck( 'the sections key', WPCPM_Semester_Report::META_SECTIONS, '_wpcpm_report_sections' );
ck( 'the choices key', WPCPM_Semester_Report::META_CHOICES, '_wpcpm_report_choices' );
ck( 'the state key', WPCPM_Semester_Report::META_STATE, '_wpcpm_report_state' );

// Fifty is the number of addresses one Airtable formula is asked to hold, and it is asserted
// separately below by counting reads. Named here so the two cannot drift apart silently.
ck( 'addresses are read fifty at a time', WPCPM_Semester_Report::CHUNK, 50 );
ck( 'each read is cached five minutes', WPCPM_Semester_Report::CACHE_TTL, 300 );
ck( 'a narrative is capped at five thousand characters', WPCPM_Semester_Report::MAX_TEXT, 5000 );

$sections = WPCPM_Semester_Report::sections();

ck(
	'the eight sections are the spec\'s, in its order',
	array_keys( $sections ),
	array( 'overview', 'participation', 'teams', 'projects', 'recognition', 'continuing', 'feedback', 'ahead' )
);

$generated_sections = array();
$defaulted_sections = array();

foreach ( $sections as $key => $spec ) {
	if ( ! empty( $spec['generated'] ) ) { $generated_sections[] = $key; }
	if ( '' !== trim( (string) ( isset( $spec['default'] ) ? $spec['default'] : '' ) ) ) { $defaulted_sections[] = $key; }
}

ck( 'five sections carry generated content', $generated_sections, array( 'participation', 'teams', 'projects', 'recognition', 'feedback' ) );
ck( 'four arrive with a narrative already written', $defaulted_sections, array( 'overview', 'projects', 'feedback', 'ahead' ) );

// 1.123.160: a student may have no mentor, so no standard text speaks of one for every student.
ck( 'no section\'s title or standard text speaks of a mentor', array_keys( array_filter( $sections, static function ( $spec ) { return false !== stripos( $spec['title'] . ' ' . $spec['default'], 'mentor' ); } ) ), array() );
ck( 'the standard opening says what every student does', $sections['overview']['default'], 'The WordPress Credits Program places students inside the WordPress open source project for a full semester. Students work through the Learn WordPress course, then choose a contribution team and a project. The work is done in public, alongside volunteers from around the world, and what our students produce stays in the project after the term ends. This report describes one semester of that work.' );
ck( 'and the standard closing reads on without the mentors', $sections['ahead']['default'], 'We intend to run the program again next semester. Students who have finished are welcome to carry on contributing on their own. Colleagues who would like to send students, host a contribution session, or simply hear how the term went are very welcome to ask.' );

WPCPM_Semester_Report::init();
fire( 'init' );

$type_args = isset( $GLOBALS['post_types'][ WPCPM_Semester_Report::POST_TYPE ] ) ? $GLOBALS['post_types'][ WPCPM_Semester_Report::POST_TYPE ] : array();

// Section 9: every post type this module keeps is private, has no wp-admin screen and is not in
// REST. A report holds a school's students by name; the one place it is read is the dashboard.
ck( 'the post type is private', isset( $type_args['public'] ) ? (bool) $type_args['public'] : true, false );
ck( 'it has no wp-admin screen', isset( $type_args['show_ui'] ) ? (bool) $type_args['show_ui'] : true, false );
ck( 'and it is not in REST', isset( $type_args['show_in_rest'] ) ? (bool) $type_args['show_in_rest'] : true, false );
ck( 'it supports revisions, which is how a restore brings a narrative back', in_array( 'revisions', isset( $type_args['supports'] ) ? (array) $type_args['supports'] : array(), true ), true );

$meta_args = isset( $GLOBALS['post_meta'][ WPCPM_Semester_Report::POST_TYPE ] ) ? $GLOBALS['post_meta'][ WPCPM_Semester_Report::POST_TYPE ] : array();

// Without this a restore brings back the title and leaves the narrative on the newer version,
// which is the half-restored state nobody can see and everybody has to unpick by hand.
ck(
	'the sections travel with a revision',
	! empty( $meta_args[ WPCPM_Semester_Report::META_SECTIONS ]['revisions_enabled'] ),
	true
);
ck(
	'and so do the quote choices',
	! empty( $meta_args[ WPCPM_Semester_Report::META_CHOICES ]['revisions_enabled'] ),
	true
);

echo "\n=== Generating: the numbers come from the index ===\n";

ck( 'nothing is found before anything is generated', WPCPM_Semester_Report::find( $A, $COHORT ), null );

$post_id = WPCPM_Semester_Report::generate( $A, $COHORT );

ck( 'generating returns a post ID', is_int( $post_id ) && $post_id > 0, true );

// The five-minute cache holds what the report may use, not Airtable's raw rows: a quote nobody
// has released is held nowhere on this site, while the released ones are cached as read.
$cache_json = wp_json_encode( $GLOBALS['transients'] );
ck( 'the read cache holds no unreleased words', has( $cache_json, 'A quote nobody has released' ), false );
ck( 'but does hold a released quote, as read', has( $cache_json, 'changed how I read code' ), true );
ck( 'and no raw Airtable record shape', has( $cache_json, '"fields"' ), false );
ck( 'while the student who wrote and did not answer is still somebody to ask', in_array( 14, (array) WPCPM_Semester_Report::consent_candidates( get_post( $post_id ) ), true ), true );

$report = get_post( $post_id );
$snap   = WPCPM_Semester_Report::snapshot( $report );

ck( 'the snapshot is at version one', isset( $snap['v'] ) ? (int) $snap['v'] : 0, 1 );
ck( 'it names its cohort', isset( $snap['cohort'] ) ? $snap['cohort'] : '', $COHORT );
ck( 'and it records when it was generated', isset( $snap['generated'] ) && (int) $snap['generated'] > 0, true );

// The read time is the index's, not "now". A school reading a report has to be able to tell how
// old the roster behind it is, and a generation timestamp answers a different question.
ck( 'it carries the index read time', isset( $snap['read'] ) ? (int) $snap['read'] : 0, 1756900000 );
ck( 'which is the roster index\'s own', (int) $snap['read'], (int) WPCPM_Roster_Index::read( $A )['read'] );

ck(
	'participation is the fixture\'s numbers',
	$snap['participation'],
	array(
		'signed_up'   => 10,
		'graduated'   => 1,
		'pending'     => 1,
		'active'      => 6,
		'withdrawn'   => 1,
		'not_started' => 1,
		'other'       => 0,
	)
);

// The same function the roster screen counts with, so a report and a screen never disagree
// about how many students a school sent. SPAM and Duplicated are outside both.
ck(
	'and they are the cohort helper\'s, not a second count',
	$snap['participation'],
	WPCPM_Cohort::participation( WPCPM_Roster_Index::rows( $A ), $COHORT )
);

ck(
	'the previous semester is two numbers and a flag',
	$snap['previous'],
	array(
		'key'       => $PREV,
		'signed_up' => 2,
		'graduated' => 1,
		'has_rows'  => true,
	)
);

ck( 'the previous key is the cohort helper\'s', $snap['previous']['key'], WPCPM_Cohort::previous( $COHORT ) );

echo "\n=== Contribution teams: counted across the cohort's own rows ===\n";

// Counted per student and not per row: Iker has two rows and is one person, and the row that
// would have decided which of them to read is the one the join could not pick.
ck(
	'teams are counted, most first and then by name',
	$snap['teams'],
	array(
		array( 'team' => 'Documentation', 'count' => 3 ),
		array( 'team' => 'Training', 'count' => 2 ),
		array( 'team' => 'Polyglots', 'count' => 1 ),
	)
);

// Her row names another institution, so it is not this school's row to read at all.
ck( 'a row linked to another institution contributes no team', has( wp_json_encode( $snap ), 'Design' ), false );
ck( 'and the ambiguous student contributes none either', has( wp_json_encode( $snap['teams'] ), 'Marketing' ), false );

echo "\n=== Student Projects: exactly the students who said yes ===\n";

$ana    = report_id_of( 'ana.example@example.test' );
$bruno  = report_id_of( 'bruno.kowalski@example.test' );
$carla  = report_id_of( 'carla.nowak@example.test' );
$felipe = report_id_of( 'felipe.silva@example.test' );
$iker   = report_id_of( 'iker.ambiguo@example.test' );

$displays = array_column( $snap['students'], 'display' );
sort( $displays );

ck(
	'four students are listed, and they are the four who released their names',
	$displays,
	array( 'Ana Example', 'Felipe Silva', 'Iker Ambiguo', 'bruno.example.test' )
);

$ana_entry   = entry_by_id( $snap['students'], $ana );
$bruno_entry = entry_by_id( $snap['students'], $bruno );
$iker_entry  = entry_by_id( $snap['students'], $iker );

ck( 'a student is keyed by a hash of their address and never by the address', $ana_entry['id'], $ana );
ck( 'the name goes in only for "Yes, with my name"', $ana_entry['display'], 'Ana Example' );
ck( 'and that answer is what marks them as named', $ana_entry['named'], true );

// The label the student's own answer chose. Not the name, not a truncation of the URL: the host,
// which is the thing a reader can type back in.
ck( '"Yes, by my blog address only" prints the blog host', $bruno_entry['display'], 'bruno.example.test' );
ck( 'with the leading www dropped', has( $bruno_entry['display'], 'www.' ), false );
ck( 'and that student is not named', $bruno_entry['named'], false );

ck( 'the personal website is carried whole', $ana_entry['website'], 'https://ana.example.test/' );
ck( 'and for the blog-only student it is still their own URL', $bruno_entry['website'], 'https://www.bruno.example.test/blog' );

$labels = WPCPM_Student_Report_Form::fields( '150h' );

ck(
	'each link is labelled from the report form, so a rename there renames it here',
	links_map( $ana_entry ),
	array(
		$labels['Post Reflection: Building Your Personal Website']['label'] => 'https://ana.example.test/hello-website/',
		$labels['Closing post URL']['label'] => 'https://ana.example.test/closing/',
	)
);

ck(
	'and an empty column is not a link with no address',
	links_map( $bruno_entry ),
	array( $labels['Post Reflection: Halfway Check-In']['label'] => 'https://www.bruno.example.test/blog/halfway/' )
);

ck( 'a student whose Feedback row names another school is not listed here', null, entry_by_id( $snap['students'], report_id_of( 'hanna.weiss@example.test' ) ) );
ck( 'nor is a student who declined', null, entry_by_id( $snap['students'], $carla ) );
ck( 'nor one who never answered', null, entry_by_id( $snap['students'], report_id_of( 'dana.ortiz@example.test' ) ) );
ck( 'nor one whose blog-only answer has no blog', null, entry_by_id( $snap['students'], report_id_of( 'eva.zielinska@example.test' ) ) );

echo "\n=== Several rows for one student are not merged ===\n";

// Two rows, neither spelling her name as the roster does, so no row wins. Both hold a closing
// post and neither is printed: a document that guessed would be printing the wrong student's work.
ck( 'the ambiguous student is still listed, because her consent was not ambiguous', $iker_entry['display'], 'Iker Ambiguo' );
ck( 'but she gets no links at all', links_map( $iker_entry ), array() );
ck( 'and nothing is unioned across her two rows', has( wp_json_encode( $snap ), 'iker.example.test' ), false );
ck( 'one ambiguity is counted', $snap['withheld']['ambiguous'], 1 );

echo "\n=== Recognition: events, grouped, and only for consenting students ===\n";

$events = array();

foreach ( $snap['events'] as $event ) { $events[ (string) $event['url'] ] = (int) $event['count']; }

ck(
	'identical URLs are one line with a count',
	$events,
	array(
		'https://europe.wordcamp.org/2026/'           => 2,
		'https://wordcamp.org/central-america-2026/'  => 1,
	)
);

ck( 'a student who released nothing contributes no event', has( wp_json_encode( $snap ), 'hanna-event' ), false );
ck( 'and neither does a row linked to another school', has( wp_json_encode( $snap ), 'dana-event' ), false );

echo "\n=== Quotes: the student's own words, and only once released ===\n";

$quotes = $snap['quotes'];

ck( 'four quotes were released', count( $quotes ), 4 );

$ana_quote   = entry_by_id( $quotes, $ana );
$bruno_quote = entry_by_id( $quotes, $bruno );
$carla_quote = entry_by_id( $quotes, $carla );

// The same id function, so a quote can be matched back to the student it belongs to without
// the document holding an address to match on.
ck( 'a quote carries the same id as its student', $ana_quote['id'], $ana_entry['id'] );
ck( 'the text is the student\'s own', $ana_quote['text'], 'Contributing to Documentation changed how I read code.' );
ck( '"Yes, with my name" names them', $ana_quote['named'], true );
ck( 'and the name is on the quote', $ana_quote['name'], 'Ana Example' );

ck( '"Yes, without my name" is still a quote', is_array( $bruno_quote ), true );
ck( 'without the name', $bruno_quote['named'], false );
ck( 'and with nothing in its name field', $bruno_quote['name'], '' );

// The two questions are separate questions. She declined to be listed and released a quote.
ck( 'a student who declined to be listed can still release a quote', is_array( $carla_quote ), true );
ck( 'and she is counted as declined all the same', $snap['withheld']['declined'], 1 );

// The rule the whole design turns on: a school never sees a candidate quote in order to decide
// whether to ask for it.
ck( 'a quote with no permission answer is in the snapshot nowhere', has( wp_json_encode( $snap ), 'A quote nobody has released' ), false );
ck( 'a permission with nothing written is not an empty quote', null, entry_by_id( $quotes, report_id_of( 'eva.zielinska@example.test' ) ) );
ck( 'and a quote released to another school does not arrive here', has( wp_json_encode( $snap ), 'released to a different school' ), false );

/*
 * Five, exactly, and each for a different reason: Dana answered neither question; Eva said
 * "by my blog address" and has no blog; Hanna's only Feedback row belongs to another school,
 * so this report may not read it; and Gustavo and Jonas never filled the form in at all. The contract
 * does not say whether the last three belong here, and they do, on the reading that protects
 * the student: nobody has said yes for them, and a school shown four names out of ten with no
 * number beside them would read the term as having had four students in it.
 */
ck( 'the students who are not listed are counted, and every reason counts', $snap['withheld']['no_answer'], 5 );

echo "\n=== What is never generated ===\n";

ck( 'no project summary reaches the document', has( wp_json_encode( $snap ), 'A project summary the school is not sent' ), false );
ck( 'no mentor is named', has( wp_json_encode( $snap ), 'recMENTOR000000001' ), false );
ck( 'and no feedback rating, not even one', has( wp_json_encode( $snap ), 'Overall experience' ), false );

echo "\n=== The walk: nothing the institution could not print ===\n";

$bad_keys  = array();
$addresses = array();

foreach ( walk_pairs( $snap ) as $pair ) {
	if ( in_array( strtolower( $pair['key'] ), array( 'email', 'email_key', 'status', 'accessibility', 'hours', 'grade' ), true ) ) {
		$bad_keys[] = $pair['key'];
	}

	if ( is_string( $pair['value'] ) && is_email( $pair['value'] ) ) { $addresses[] = $pair['value']; }
}

ck( 'no key in the snapshot is one of the six', $bad_keys, array() );
ck( 'and no string in it is an email address', $addresses, array() );

// Belt and braces on the two the fixture is loudest about: the disclosure is on every index row
// this generation read, and the hours are on every reports row.
ck( 'the accessibility disclosure is nowhere in the snapshot', has( wp_json_encode( $snap ), 'screen reader' ), false );
ck( 'and neither is anybody\'s hours figure', has( wp_json_encode( $snap ), '87.5' ), false );

echo "\n=== The reads: by email, in chunks, never by name ===\n";

$formulas = array_column( $GLOBALS['fetches'], 'formula' );

$names_in_formula = 0;

foreach ( $formulas as $formula ) {
	// The reason the reads are by email at all. A formula built from this name matches nothing,
	// because Airtable's LOWER() folds the diacritic and PHP's strtolower() does not.
	if ( has( $formula, 'Łexample' ) || has( $formula, 'Uniwersytet' ) || has( $formula, 'Educational institution' ) ) {
		++$names_in_formula;
	}
}

ck( 'no read is filtered by the institution\'s name', $names_in_formula, 0 );
ck( 'every read compares LOWER({Email})', count( array_filter( $formulas, function ( $f ) { return has( $f, 'LOWER({Email})' ); } ) ), count( $formulas ) );
ck( 'and the address is lowercased on this side too', has( $formulas[0], 'ana.example@example.test' ), true );

$before = count( $GLOBALS['fetches'] );
$again  = WPCPM_Semester_Report::generate( $A, $COHORT );

ck( 'regenerating writes the same post rather than a second one', $again, $post_id );
ck( 'and reads nothing again inside the cache window', count( $GLOBALS['fetches'] ), $before );

// One post per institution and cohort, so a school never has two reports of one semester with
// different narratives in them.
ck( 'the report is found by its institution and cohort', WPCPM_Semester_Report::find( $A, $COHORT )->ID, $post_id );
ck( 'and another institution\'s report is not found under this one', WPCPM_Semester_Report::find( $B, $COHORT ), null );

$GLOBALS['fetches'] = array();

WPCPM_Semester_Report::generate( $C, $COHORT );

$reports_reads  = 0;
$feedback_reads = 0;

foreach ( $GLOBALS['fetches'] as $fetch ) {
	if ( 'tblReports' === $fetch['table'] ) { ++$reports_reads; }
	if ( 'tblFeedback' === $fetch['table'] ) { ++$feedback_reads; }
}

// A hundred and twenty addresses in one formula is a URL no server will accept; fifty is the
// number the rest of this plugin uses and the number the contract fixes.
ck( 'a hundred and twenty students are read in three requests per table', $reports_reads, 3 );
ck( 'the Feedback table the same way', $feedback_reads, 3 );

echo "\n=== A refused read is a refused report ===\n";

$GLOBALS['fail_table'] = 'tblReports';
$GLOBALS['fetches']    = array();

$refused = WPCPM_Semester_Report::generate( $D, $COHORT );

ck( 'a WP_Error from the reports read aborts the generation', is_wp_error( $refused ), true );
ck( 'and its message is passed through unchanged', is_wp_error( $refused ) ? $refused->get_error_message() : '', 'Airtable said 503 and the read was abandoned.' );
ck( 'nothing was written for that institution', WPCPM_Semester_Report::find( $D, $COHORT ), null );

$GLOBALS['fail_table'] = 'tblFeedback';

$refused = WPCPM_Semester_Report::generate( $D, $COHORT );

// A report with Participation and no Student Projects reads as a report about a semester where
// nobody did anything, which is worse than no report at all.
ck( 'a WP_Error from the feedback read aborts it too', is_wp_error( $refused ), true );
ck( 'and still writes nothing', WPCPM_Semester_Report::find( $D, $COHORT ), null );

$GLOBALS['fail_table'] = '';

echo "\n=== The handlers the screen registers ===\n";

WPCPM_Semester_Report_Screen::init();

$actions = array(
	'generate'        => WPCPM_Semester_Report_Screen::ACTION_GENERATE,
	'save'            => WPCPM_Semester_Report_Screen::ACTION_SAVE,
	'refresh consent' => WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT,
	'draft'           => WPCPM_Semester_Report_Screen::ACTION_DRAFT,
	'approve'         => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
	'reopen'          => WPCPM_Semester_Report_Screen::ACTION_REOPEN,
	'restore'         => WPCPM_Semester_Report_Screen::ACTION_RESTORE,
	'ask'             => WPCPM_Semester_Report_Screen::ACTION_ASK,
	'print'           => WPCPM_Semester_Report_Screen::ACTION_PRINT,
);

$unregistered = array();
$public_hooks = array();

foreach ( $actions as $what => $action ) {
	if ( empty( $GLOBALS['hooks'][ 'admin_post_' . $action ] ) ) { $unregistered[] = $what; }
	// Every one of these needs an account. A `nopriv` twin would be a logged-out route into a
	// document naming a school's students.
	if ( ! empty( $GLOBALS['hooks'][ 'admin_post_nopriv_' . $action ] ) ) { $public_hooks[] = $what; }
}

ck( 'every action has a handler', $unregistered, array() );
ck( 'and none of them is reachable logged out', $public_hooks, array() );

ck( 'the cohort argument is a cohort key', WPCPM_Semester_Report_Screen::ARG, 'wpcpm_report' );
ck( 'and the key the fixture uses is one', WPCPM_Cohort::is_key( $COHORT ), true );

/**
 * Call a registered handler and return whatever it echoed before it left.
 *
 * @param string $action The `admin_post_` action name.
 * @return string
 */
function run_handler( $action ) {
	$GLOBALS['redirect'] = '';
	$GLOBALS['died']     = '';

	ob_start();

	try {
		call_user_func( $GLOBALS['hooks'][ 'admin_post_' . $action ][0] );
	} catch ( Left $left ) {
		// The handler ended where it meant to.
	}

	return (string) ob_get_clean();
}


/** Run a handler with a posted body and return what it printed; `$GLOBALS['died']` holds a page it stopped on. */
function run_handler_with( $action, array $post ) {
	$GLOBALS['flash'] = array();
	$_POST            = $post;
	$_GET             = array();

	return run_handler( $action );
}

/* ---- the screen, and the forms it draws ---------------------------------- */

/**
 * The editing screen, drawn the way the dashboard draws a card.
 *
 * @param string $record Institutions record ID.
 * @param string $cohort Cohort key for the `?wpcpm_report=` argument.
 * @param string $page   The page of a draft being written (1.123.145), or ''.
 * @param bool   $titled Whether the page's own head says which report is open, as the dashboard tells the card.
 * @return string
 */
function page_html( $record, $cohort, $page = '', $titled = false ) {
	$_GET  = array( WPCPM_Semester_Report_Screen::ARG => $cohort ) + ( '' !== $page ? array( 'wpcpm_page' => $page ) : array() );
	$_POST = array();

	ob_start();

	WPCPM_Semester_Report_Screen::render(
		$record,
		array(
			'can_manage' => (bool) $GLOBALS['manage'],
			'cohort'     => '',
			'filters'    => array(),
			'read'       => (int) WPCPM_Roster_Index::read( $record )['read'],
		) + ( $titled ? array( 'module_titled' => true ) : array() )
	);

	return (string) ob_get_clean();
}

/**
 * All an address of a report leads to, in one piece: a draft's two pages put back on one (`t18_one_page()`), since the
 * checks written before the split ask what the screen holds and not on which page. Any other drawing as it is.
 *
 * @param string $record Institutions record ID.
 * @param string $cohort Cohort key.
 * @return string
 */
function screen_html( $record, $cohort ) {
	$write = page_html( $record, $cohort );

	return t18_one_page( $write, has( $write, '<nav class="wpcpm-ui-pages"' ) ? page_html( $record, $cohort, 'prints' ) : '' );
}

/** The chunk of markup holding the form that posts one action. */
function form_for( $html, $action ) {
	foreach ( explode( '<form', (string) $html ) as $chunk ) {
		if ( has( $chunk, 'value="' . $action . '"' ) ) { return $chunk; }
	}

	return '';
}

/** Turn `sections[overview][text]` into the nested value a browser would post. */
function set_posted( array &$fields, $name, $value ) {
	if ( ! preg_match( '/^([^\[]+)((?:\[[^\]]*\])*)$/', (string) $name, $parts ) ) { return; }

	$path = array( $parts[1] );

	if ( '' !== $parts[2] && preg_match_all( '/\[([^\]]*)\]/', $parts[2], $keys ) ) {
		foreach ( $keys[1] as $key ) { $path[] = $key; }
	}

	$cursor = &$fields;

	foreach ( $path as $step ) {
		if ( '' === $step ) { $cursor[] = array(); $step = array_key_last( $cursor ); }
		if ( ! isset( $cursor[ $step ] ) || ! is_array( $cursor[ $step ] ) ) { $cursor[ $step ] = array(); }
		$cursor = &$cursor[ $step ];
	}

	$cursor = $value;
}

/**
 * Every field a browser would send from one form, and the textareas separately.
 *
 * Scraped rather than named, because this suite is not supposed to know what the hidden inputs
 * are called: a form that stops carrying `post_modified_gmt` should fail the stale-save test,
 * not quietly pass it because the test posted the field the handler wanted.
 *
 * @param string $html   The form's markup.
 * @return array{fields: array, textareas: array}
 */
function form_fields( $html ) {
	$fields    = array();
	$textareas = array();

	if ( preg_match_all( '/<input\b[^>]*>/i', $html, $inputs ) ) {
		foreach ( $inputs[0] as $input ) {
			if ( ! preg_match( '/name=["\']([^"\']+)["\']/i', $input, $name ) ) { continue; }

			$type = preg_match( '/type=["\']([^"\']+)["\']/i', $input, $found ) ? strtolower( $found[1] ) : 'text';

			if ( in_array( $type, array( 'submit', 'button', 'file' ), true ) ) { continue; }
			if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! preg_match( '/\schecked\b/i', $input ) ) { continue; }

			$value = preg_match( '/value=["\']([^"\']*)["\']/i', $input, $found ) ? html_entity_decode( $found[1], ENT_QUOTES ) : '1';

			set_posted( $fields, $name[1], $value );
		}
	}

	if ( preg_match_all( '/<textarea\b[^>]*name=["\']([^"\']+)["\'][^>]*>(.*?)<\/textarea>/is', $html, $areas, PREG_SET_ORDER ) ) {
		foreach ( $areas as $area ) {
			// A browser drops the one newline that may follow the opening tag, as the parts' text area prints it.
			$value = html_entity_decode( (string) preg_replace( '/^\r?\n/', '', $area[2] ), ENT_QUOTES );
			set_posted( $fields, $area[1], $value );
			$textareas[ $area[1] ] = $value;
		}
	}

	if ( preg_match_all( '/<select\b[^>]*name=["\']([^"\']+)["\'][^>]*>(.*?)<\/select>/is', $html, $selects, PREG_SET_ORDER ) ) {
		foreach ( $selects as $select ) {
			$value = preg_match( '/<option[^>]*value=["\']([^"\']*)["\'][^>]*\sselected/i', $select[2], $found ) ? $found[1] : '';
			set_posted( $fields, $select[1], $value );
		}
	}

	return array( 'fields' => $fields, 'textareas' => $textareas );
}

echo "\n=== The screen a program manager sees ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".
$GLOBALS['acting'] = $A;
$prev_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$GLOBALS['uid']    = 7;

$screen = screen_html( $A, $COHORT );

ck( 'the screen names the institution\'s students who consented', has( $screen, 'Ana Example' ), true );
ck( 'and the blog host for the student who chose that', has( $screen, 'bruno.example.test' ), true );
ck( 'a student who declined is not on it', has( $screen, 'Carla Nowak' ), false );
ck( 'nor is the disclosure from her index row', has( $screen, 'screen reader' ), false );
ck( 'and no address is printed anywhere on it', has( $screen, 'ana.example@example.test' ), false );
ck( 'the read date of the roster behind it is shown', has( $screen, wp_date( 'Y-m-d', 1756900000 ) ), true );
// The bucket the table counts as not started is `Not moving forward` alone, which the roster prints
// "Not continuing": a student may have started before stopping, so the row does not say they did not.
ck( 'the participation table names that bucket Not continuing, with the fixture\'s one student',
	array( has( $screen, '<th scope="row">Not continuing</th><td><span class="wpcpm-report-doc__number">1</span>' ), has( $screen, 'Did not start' ) ), array( true, false ) );

$save_form = form_for( $screen, WPCPM_Semester_Report_Screen::ACTION_SAVE );

ck( 'the screen offers one save form', '' !== $save_form, true );

$scraped = form_fields( $save_form );

// Decision 13 puts several equal people on one institution, so the form has to carry the
// version the reader opened or two of them will overwrite each other in silence. Asserted on
// the value and not on the field's name: what the input is called is the screen's business.
ck( 'the form carries the version the reader opened', has( $save_form, esc_attr( get_post( $post_id )->post_modified_gmt ) ), true );
ck( 'and a narrative box to type into', count( $scraped['textareas'] ) > 0, true );

echo "\n=== Two people, one institution, one form ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".
$area_names = array_keys( $scraped['textareas'] );
$first_area = $area_names[0];

$member_one = $scraped['fields'];
set_posted( $member_one, $first_area, 'The narrative the first member wrote.' );

$_POST = $member_one;
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

$stored = wp_json_encode( get_post_meta( $post_id, WPCPM_Semester_Report::META_SECTIONS, true ) );

ck( 'the first member\'s narrative is saved', has( $stored, 'The narrative the first member wrote.' ), true );

// The second member opened the page before the first one saved, so their copy of the form
// carries the older version.
$member_two = $scraped['fields'];
set_posted( $member_two, $first_area, 'The narrative the second member wrote.' );

$_POST = $member_two;
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

$stored = wp_json_encode( get_post_meta( $post_id, WPCPM_Semester_Report::META_SECTIONS, true ) );

ck( 'a stale save does not land', has( $stored, 'The narrative the second member wrote.' ), false );
ck( 'and the first member\'s words are still there', has( $stored, 'The narrative the first member wrote.' ), true );

// Refusing a save and dropping what somebody typed are two different things, and the second one
// is how a person loses an afternoon.
$stash = wp_json_encode( array( $GLOBALS['flash'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['transients'] ) );

ck( 'the text they typed is stashed rather than lost', has( $stash, 'The narrative the second member wrote.' ), true );

$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report-screen.php' );

ck( 'and they are told what happened in words', has( $screen_source, 'saved this report after you opened it' ), true );

// What a refused save hands back is what was typed, backslashes and all: user meta unslashes what it
// is handed, as core's does, so the words come back whole only if the stash was written slashed.
$typed_back   = 'A path, C:\drafts\semester, and a doubled \\\\ backslash.';
$member_three = $scraped['fields'];
set_posted( $member_three, $first_area, $typed_back );

$_POST = $member_three;
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

$handed_back = form_fields( form_for( screen_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) );

ck( 'the words a refused save hands back keep their backslashes', isset( $handed_back['textareas'][ $first_area ] ) ? $handed_back['textareas'][ $first_area ] : null, $typed_back );

echo "\n=== A withdrawal reaches a stored document ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".
$GLOBALS['flash'] = array();

// The student opens her own Finishing-up form and changes her mind. Nothing regenerates.
$GLOBALS['rows']['tblFeedback'][0]['fields'][ $LIST_FIELD ]  = 'No';
$GLOBALS['rows']['tblFeedback'][0]['fields'][ $QUOTE_FIELD ] = 'No';

// The live read is cached for five minutes, and the student's own save is what clears it. Here
// the cache is emptied by hand, because what is being tested is the re-check and not the save.
$GLOBALS['transients'] = array();

$live = WPCPM_Semester_Report::consent_check( get_post( $post_id ) );

ck( 'the live view no longer holds her', null, entry_by_id( $live['students'], $ana ) );
ck( 'nor her quote', null, entry_by_id( $live['quotes'], $ana ) );
ck( 'and the three students who did not change their minds are still there', count( $live['students'] ), 3 );
ck( 'one withdrawal is counted', $live['dropped'] >= 1, true );

$screen = screen_html( $A, $COHORT );

ck( 'she is gone from the next render, with nothing regenerated', has( $screen, 'Ana Example' ), false );
ck( 'and so is what she wrote', has( $screen, 'changed how I read code' ), false );
ck( 'the page says a withdrawal happened', has( $screen, 'since this draft was generated' ), true );

// The stored snapshot is the document that was generated. A render must not rewrite it, or the
// next reader cannot tell what the report said when it was made.
$still = WPCPM_Semester_Report::snapshot( get_post( $post_id ) );

ck( 'the stored snapshot is untouched by a render', count( $still['students'] ), 4 );
ck( 'and still holds the quote the render dropped', count( $still['quotes'] ), 4 );

/*
 * Section 5 is "per consenting student" in the same sense section 4 is. Ana and Bruno both put
 * down the same WordCamp, so the generated document counts it twice; once she has withdrawn it
 * is Bruno's alone. A grouped count cannot have one person taken out of it, so the section has
 * to be rebuilt from whoever is left rather than read off the snapshot - and a report that
 * dropped her name from Student Projects while still counting her here would be a withdrawal
 * that had not been honored.
 */
$drawn = array();

if ( preg_match_all( '#<li class="wpcpm-report-doc__event">(.*?)</li>#s', $screen, $rows_drawn ) ) {
	foreach ( $rows_drawn[1] as $row_html ) {
		if ( ! preg_match( '#<a href="([^"]+)"#', $row_html, $found ) ) { continue; }

		$drawn[ html_entity_decode( $found[1], ENT_QUOTES ) ] = preg_match( '#__count">(\d+)#', $row_html, $count ) ? (int) $count[1] : 1;
	}
}

ck( 'the events section is regrouped from who consents now', $drawn['https://europe.wordcamp.org/2026/'] ?? 0, 1 );
ck( 'and the stored snapshot still says what it said when it was generated', $events['https://europe.wordcamp.org/2026/'], 2 );

echo "\n=== The print document ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".
$print_link = '';

if ( preg_match_all( '/href=["\']([^"\']+)["\']/i', $screen, $hrefs ) ) {
	foreach ( $hrefs[1] as $href ) {
		if ( has( $href, WPCPM_Semester_Report_Screen::ACTION_PRINT ) ) { $print_link = html_entity_decode( $href, ENT_QUOTES ); break; }
	}
}

ck( 'the screen offers a print link', '' !== $print_link, true );

/** The query string of the print link, as `$_GET`. */
function print_query( $url ) {
	$query = (string) parse_url( $url, PHP_URL_QUERY );
	$out   = array();

	parse_str( $query, $out );

	return $out;
}

$print_get = print_query( $print_link );

$_GET  = $print_get;
$_POST = array();

$document = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );

ck( 'it is a whole document', has( strtolower( $document ), '<html' ), true );
// Nothing read the day a report was last printed, so the print route writes nothing at all.
ck( 'and printing it writes no export stamp', array_key_exists( '_wpcpm_report_exported', isset( $GLOBALS['pmeta'][ $post_id ] ) ? $GLOBALS['pmeta'][ $post_id ] : array() ), false );
ck( 'with the report\'s own title', has( $document, esc_html( get_post( $post_id )->post_title ) ), true );

// No theme part at all. A print stylesheet fighting a theme's is how a document comes out of a
// printer with a navigation menu across the top of page one.
$parts = array();

foreach ( array( 'header', 'footer', 'wp_head', 'wp_footer', 'template', 'body_class' ) as $part ) {
	if ( has( $document, '<!--WPCPM-THEME-PART:' . $part . '-->' ) ) { $parts[] = $part; }
}

ck( 'and no theme part in it', $parts, array() );

ck( 'the print stylesheet is inlined rather than linked', has( $document, '<style' ), true );
ck( 'no stylesheet is fetched over the network', preg_match( '/<link[^>]+stylesheet/i', $document ), 0 );
ck( 'the page margin is set', has( $document, '@page' ) && has( $document, '18mm' ), true );
ck( 'a quote and a student row are kept off a page boundary', has( $document, 'page-break-inside' ), true );
ck( 'and Student Feedback starts on its own page', has( $document, 'page-break-before' ), true );
ck( 'the document asks the browser to print itself', has( $document, 'report-print.js' ) || has( $document, 'window.print' ), true );

// The rule the reference report follows, and the reason this is a printed document rather than a
// page: a link on paper that says "here" is a link nobody can follow.
$silent = array();

if ( preg_match_all( '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $document, $anchors, PREG_SET_ORDER ) ) {
	foreach ( $anchors as $anchor ) {
		$href = html_entity_decode( $anchor[1], ENT_QUOTES );
		$text = html_entity_decode( strip_tags( $anchor[2] ), ENT_QUOTES );

		if ( ! has( $text, $href ) ) { $silent[] = $href; }
	}
}

ck( 'every anchor in the document shows its href as text', $silent, array() );
ck( 'and there is at least one to have checked', count( isset( $anchors ) ? $anchors : array() ) > 0, true );

// The withdrawal reaches the exported document too, and by the same route.
ck( 'the student who withdrew is not in the printed copy either', has( $document, 'Ana Example' ), false );

// Restores the viewer this suite had before "The screen a program manager sees" switched it:
// the sections from here on test a member's own boundaries again, not a manager's editor.
$GLOBALS['manage'] = $prev_manage;

echo "\n=== Another institution's report is not a report ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".

// A second institution with a report of its own, so there is a real post ID to point at.
$GLOBALS['acting'] = $B;
$b_post            = WPCPM_Semester_Report::generate( $B, $COHORT );
$GLOBALS['acting'] = $A;

ck( 'the other institution has a report', is_int( $b_post ) && $b_post > 0, true );

/** The print link with whichever argument carries the post ID swapped for another. */
function print_query_for( array $query, $was, $now ) {
	foreach ( $query as $key => $value ) {
		if ( (string) $value === (string) $was ) { $query[ $key ] = (string) $now; }
	}

	return $query;
}

$_GET                  = print_query_for( $print_get, $post_id, $b_post );
$GLOBALS['decisions']  = array();
$stranger              = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );

$asked_about = array();

foreach ( $GLOBALS['decisions'] as $decision ) {
	foreach ( $decision['ids'] as $id ) { $asked_about[ $id ] = true; }
}

// The subject's institution comes off the post's own meta and never off the request, so a
// member of A posting B's post ID is decided against B, is not a member of B, and is refused.
ck( 'the decision was made about the institution the post names', isset( $asked_about[ $B ] ), true );
ck( 'and never about the one the reader belongs to', isset( $asked_about[ $A ] ), false );

$_GET  = print_query_for( $print_get, $post_id, 999999 );
$ghost = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );

ck( 'another institution\'s report is not printed', has( $stranger, 'Universidad Beta' ), false );
ck( 'and no student of theirs is named', has( $stranger, 'Beta Student' ), false );

// The whole of the rule. A refusal that only appears for a post that exists is a way to find out
// which reports exist, one ID at a time.
ck( 'a post belonging to another school reads exactly like a post that does not exist', $stranger, $ghost );

echo "\n=== A snapshot from a version this code does not know ===\n";

update_post_meta( $b_post, WPCPM_Semester_Report::META_DATA, array( 'v' => 99, 'students' => array( array( 'display' => 'From the future' ) ) ) );

// Better an empty report than a report drawn from a shape this code is guessing at.
ck( 'is read as nothing at all', WPCPM_Semester_Report::snapshot( get_post( $b_post ) ), array() );

echo "\n=== A manager may not answer for a student ===\n";

$forms = WPCPM_Student_Feedback::forms();
$f3    = isset( $forms['f3']['fields'] ) ? $forms['f3']['fields'] : array();

ck( 'the listing question is on the Finishing up form', isset( $f3[ $LIST_FIELD ] ), true );
ck( 'and the quoting question with it', isset( $f3[ $QUOTE_FIELD ] ), true );
ck( 'both are in the permissions box', isset( $f3[ $LIST_FIELD ]['group'] ) ? $f3[ $LIST_FIELD ]['group'] : '', 'permissions' );
ck( 'and so is the quoting one', isset( $f3[ $QUOTE_FIELD ]['group'] ) ? $f3[ $QUOTE_FIELD ]['group'] : '', 'permissions' );

// Pinned byte for byte: `update_records()` sends no typecast, so a choice spelled any other way
// is a 422 for the whole PATCH and the student's answer never lands.
ck(
	'the listing choices are the base\'s, byte for byte',
	isset( $f3[ $LIST_FIELD ]['choices'] ) ? $f3[ $LIST_FIELD ]['choices'] : array(),
	array( 'Yes, with my name', 'Yes, by my blog address only', 'No' )
);
ck(
	'and so are the quoting choices',
	isset( $f3[ $QUOTE_FIELD ]['choices'] ) ? $f3[ $QUOTE_FIELD ]['choices'] : array(),
	array( 'Yes, with my name', 'Yes, without my name', 'No' )
);

$student_id = 11;

$GLOBALS['umeta'][ $student_id ] = array(
	WPCPM_Students_Sync::META_PROGRAM => array(
		'name'    => 'Ana Example',
		'email'   => 'ana.example@example.test',
		'program' => 'In Sensei',
	),
	WPCPM_Student_Feedback::META_RECORD => 'recFDBA0000000001',
);

/**
 * Post the Finishing-up permissions as somebody.
 *
 * @param int $actor The signed-in account.
 * @param bool $manager Whether they hold CAP_MANAGE.
 * @return void
 */
function post_permissions( $actor, $manager ) {
	global $LIST_FIELD, $QUOTE_FIELD, $student_id;

	$GLOBALS['uid']     = (int) $actor;
	$GLOBALS['manage']  = (bool) $manager;
	$GLOBALS['updated'] = array();

	$_POST = array(
		'student'  => $student_id,
		'form'     => 'f3',
		'feedback' => array(
			WPCPM_Student_Feedback::key( $LIST_FIELD )  => 'Yes, with my name',
			WPCPM_Student_Feedback::key( $QUOTE_FIELD ) => 'Yes, with my name',
		),
	);

	try {
		WPCPM_Student_Feedback::handle_save();
	} catch ( Left $left ) {
		// The handler redirected, which is how it ends.
	}
}

// A program manager, acting with every capability the site has, on a student's behalf.
delete_user_meta( $student_id, 'wpcpm_report_permissions' );
post_permissions( 99, true );

$written = wp_json_encode( $GLOBALS['updated'] );

ck( 'a manager\'s answer never reaches Airtable', has( $written, 'F3 - Report:' ), false );
ck( 'and nothing is stamped on the student', get_user_meta( $student_id, 'wpcpm_report_permissions', true ), '' );

// The student themselves, which is the only path that writes either cell.
post_permissions( $student_id, false );

$written = wp_json_encode( $GLOBALS['updated'] );

ck( 'the student\'s own answer is written', has( $written, $LIST_FIELD ), true );
ck( 'both of them', has( $written, $QUOTE_FIELD ), true );

$stamp = get_user_meta( $student_id, 'wpcpm_report_permissions', true );

ck( 'and their own save is stamped', is_array( $stamp ) && ! empty( $stamp ), true );

$GLOBALS['uid']    = 7;
$GLOBALS['manage'] = false;

echo "\n=== Asking the students who have not answered ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".

/*
 * Open question 2, decided: **program managers only**. The institution is the party that
 * gains from a yes, so it is the wrong party to send the request; the addresses belong to the
 * program rather than to the school. Two halves are asserted here and both matter:
 *
 * - the institution's own card never draws the control at all; for a draft, it says only
 *   that the report is being prepared by the program team. The reassurance that a program
 *   manager can send the request is drawn on the manager's editor, so nobody on the
 *   institution's side presses a button that will refuse them;
 * - a member posting the action by hand sends nothing **and stamps nothing**. The stamp is
 *   the thirty-day clock: a refusal that still stamped would spend a student's one message a
 *   month on a request that never left.
 */
$GLOBALS['acting'] = $A;
$GLOBALS['mail']   = array();

$member_screen = screen_html( $A, $COHORT );

ck( 'the institution is not offered the ask control', form_for( $member_screen, WPCPM_Semester_Report_Screen::ACTION_ASK ), '' );

// The reassurance that a program manager can send the request is drawn on the manager's own
// editor now (design of 4 September 2026, decision 1): a member reading a draft's cohort never
// reaches the report at all, so the sentence has nowhere left to stand on their card.
$prev_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$manager_screen    = screen_html( $A, $COHORT );
$GLOBALS['manage'] = $prev_manage;

// Since 1.123.139 the button is on the editor too: the count of who has not answered is there, and the editor is an
// Administrator's alone. It is the manager screen's own form, on the parts.
$ask_here = form_for( $manager_screen, WPCPM_Semester_Report_Screen::ACTION_ASK );
ck( 'an Administrator reading the report can ask from it, first, then check the answers, both before the boxes and Approve', array( has( $ask_here, 'Ask the students' ), has( $ask_here, 'name="report" value="' . $post_id . '"' ), strpos( $manager_screen, '>Ask the students<' ) < strpos( $manager_screen, '>Check the students' ), strpos( $manager_screen, '>Check the students' ) < strpos( $manager_screen, 'name="wpcpm_approve_nonce"' ) ), array( true, true, true, true ) );
ck( 'and is told what a press sends, to whom and how often', has( html_entity_decode( $manager_screen, ENT_QUOTES ), 'Ask the students sends one email to each student who wrote feedback and has not said whether the report may use it. Nobody is asked twice in thirty days. Once they have answered, check the students\' answers again to bring the new ones in. Do both before you approve the report.' ), true );

// Who still has to answer stands over the two buttons, and in the question before Approve: a report read again days
// after the asking says by itself whether there is anything to wait for (UI review of 30 December).
$ask_meta = get_user_meta( 14, WPCPM_Semester_Report_Screen::META_ASKED, true );
$ask_see  = static function () use ( $A, $COHORT ) {
	$prev              = $GLOBALS['manage'];
	$GLOBALS['manage'] = true;
	$html              = screen_html( $A, $COHORT );
	$GLOBALS['manage'] = $prev;
	preg_match( '#The students&\#039; answers</h3><p class="[^"]*">([^<]*)</p><div class="wpcpm-ui-actions">#', $html, $line );
	preg_match( '#data-wpcpm-confirm="(Approve the report for [^"]*)"#', $html, $asks );
	return array( html_entity_decode( $line[1] ?? '', ENT_QUOTES ), html_entity_decode( $asks[1] ?? '', ENT_QUOTES ) );
};
delete_user_meta( 14, WPCPM_Semester_Report_Screen::META_ASKED );
$ask_now = $ask_see();
ck( 'the report says how many still have to answer, and that nobody was asked lately', $ask_now[0], '1 student who wrote feedback has not answered yet. Nobody was asked in the last thirty days.' );
ck( 'and the question before Approve says what happens to their words', has( $ask_now[1], ' 1 student has not said whether the report may quote them: what they wrote is left out.' ), true );
update_user_meta( 14, WPCPM_Semester_Report_Screen::META_ASKED, time() );
ck( 'once they were asked, it says so', $ask_see()[0], '1 student who wrote feedback has not answered yet. 1 was asked in the last thirty days.' );
if ( '' === $ask_meta ) { delete_user_meta( 14, WPCPM_Semester_Report_Screen::META_ASKED ); } else { update_user_meta( 14, WPCPM_Semester_Report_Screen::META_ASKED, $ask_meta ); }

// The form as the manager screen draws it, scraped rather than named, so this suite still does
// not know what the handler's inputs are called.
ob_start();
WPCPM_Semester_Report_Screen::render_ask_form( $post_id );
$ask_form = (string) ob_get_clean();

ck( 'the manager screen has a form for it', has( $ask_form, 'value="' . WPCPM_Semester_Report_Screen::ACTION_ASK . '"' ), true );

// The stub above stands in for the roster's switcher argument, so it has to be the real one.
ck(
	'and the switcher argument this suite stubs is the roster\'s own',
	has(
		(string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php' ),
		"const ARG_VIEW = '" . WPCPM_Institution_Roster::ARG_VIEW . "';"
	),
	true
);

$dana = 14;

delete_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED );

$_POST = form_fields( $ask_form )['fields'];
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_ASK );

ck( 'a member pressing it sends nothing', $GLOBALS['mail'], array() );
ck( 'and stamps nobody, so their one message a month is still theirs', get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ), '' );

// The same press, by somebody holding the management capability, with scripts off (Scan release 2, INS-16): the server
// asks first, with the count of students only the handler's read knows, and nothing is sent.
$GLOBALS['manage'] = true;
$GLOBALS['mail']   = array();

run_handler_with( WPCPM_Semester_Report_Screen::ACTION_ASK, form_fields( $ask_form )['fields'] );
ck( 'a manager pressing it with scripts off is asked first, with the count, the institution and the semester, and nothing is sent', array(
	has( $GLOBALS['died'], '<p>Ask 1 student of ' . esc_html( WPCPM_Institutions_Index::row( $A )['name'] ) . ' to answer for the ' . esc_html( WPCPM_Cohort::label( $COHORT ) ) . ' report? Each is sent one email, and nobody is asked again for 30 days.</p>' ),
	has( $GLOBALS['died'], '>Ask the students</button>' ),
	$GLOBALS['mail'],
	get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ),
), array( true, true, array(), '' ) );

// The final review's fix pass: a second yes while the first is still asking (its lock held) sends nothing. Two
// requests would each build their list before either stamped a student, and each would write to all of them.
$ask_lock                     = WPCPM_Semester_Report_Screen::LOCK_PREFIX . md5( $A . '|ask|' . $COHORT );
$GLOBALS['opts'][ $ask_lock ] = time();
$GLOBALS['mail']              = array();
$ask_busy                     = flash_status_after( WPCPM_Semester_Report_Screen::ACTION_ASK, form_fields( $ask_form )['fields'] + array( WPCPM_Request::CONFIRMED => '1' ) );
ck( 'a second yes while the first is still asking sends nothing, stamps nobody, and says the students are being asked', array( $ask_busy, $GLOBALS['mail'], get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ) ), array( 'ask-busy', array(), '' ) );
ck( 'in words of its own, in the quiet tone', array( WPCPM_Semester_Report_Screen::messages()['ask-busy'] ?? null, WPCPM_Semester_Report_Screen::message_for( array( 'status' => 'ask-busy' ) ) ), array( 'These students are being asked right now. Nothing more was sent.', array( 'ask-busy', 'These students are being asked right now. Nothing more was sent.' ) ) );
unset( $GLOBALS['opts'][ $ask_lock ] );

// And with the yes the question page posts, or the script's.
$GLOBALS['mail'] = array();
$_POST = form_fields( $ask_form )['fields'] + array( WPCPM_Request::CONFIRMED => '1' );
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_ASK );

$asked = count( $GLOBALS['mail'] );

ck( 'a manager pressing it does send', $asked > 0, true );
ck( 'and the asking lets its lock go, so a later press is not told the students are being asked', isset( $GLOBALS['opts'][ $ask_lock ] ), false );
ck( 'and the message is the report-consent one', isset( $GLOBALS['mail'][0]['context'] ) ? $GLOBALS['mail'][0]['context'] : '', 'report-consent' );
ck( 'in a subject that opens with the site\'s name in brackets', array_unique( array_column( $GLOBALS['mail'], 'subject' ) ), array( '[WordPress Credits] May your institution mention you in its semester report?' ) );

/*
 * Who it went to. The spec's set is "a candidate answer and no permission answer", so it is
 * the one student who wrote something nobody has released: Dana Ortiz, whose Feedback row
 * carries a quote and neither permission. Not Iker, who answered the listing question; not
 * Eva, who answered both; and not the students who wrote nothing at all, who have nothing to
 * release and would be receiving mail about a blank.
 */
$written = array();

foreach ( $GLOBALS['mail'] as $sent ) { $written[] = (int) $sent['to']; }

ck( 'to the student with a quote nobody has released, and to nobody else', $written, array( $dana ) );
ck( 'and they are stamped with the date', get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ) > 0, true );

$GLOBALS['mail'] = array();

$_POST = form_fields( $ask_form )['fields'];
$_GET  = array();

run_handler( WPCPM_Semester_Report_Screen::ACTION_ASK );

// Thirty days. A manager pressing a button twice must not send a student the same request twice.
ck( 'and nobody is asked twice in the same month', $GLOBALS['mail'], array() );

$GLOBALS['manage'] = false;

echo "\n=== What uninstall has to take with it ===\n";

/*
 * The generate lock and the ask queue are options named after a report, so there is no name
 * `uninstall.php` could carry a list of and the sweep goes by prefix. Two decoys stand beside
 * them: an option belonging to the data half, which is not this class's to delete, and one
 * spelled with a hyphen where the prefix has an underscore, which an unescaped LIKE would take
 * with it because `_` is a one-character wildcard in SQL.
 */
$GLOBALS['opts'][ WPCPM_Semester_Report_Screen::LOCK_PREFIX . 'recINSTA000000001_2026-H1' ] = time();
$GLOBALS['opts'][ WPCPM_Semester_Report_Screen::QUEUE_PREFIX . '4242' ]                     = array( 'actor' => 1, 'ids' => array( 5 ) );
$GLOBALS['opts']['wpcpm_report_epoch']                                                      = array();
$GLOBALS['opts']['wpcpm-report-ask-4242']                                                   = 'a neighbour';

$swept = WPCPM_Semester_Report_Screen::delete_all();

ck( 'the sweep takes both of its own', $swept, 2 );
ck( 'the lock is gone', isset( $GLOBALS['opts'][ WPCPM_Semester_Report_Screen::LOCK_PREFIX . 'recINSTA000000001_2026-H1' ] ), false );
ck( 'and the queue with it', isset( $GLOBALS['opts'][ WPCPM_Semester_Report_Screen::QUEUE_PREFIX . '4242' ] ), false );
ck( 'the data half\'s own option is left for the data half', isset( $GLOBALS['opts']['wpcpm_report_epoch'] ), true );
ck( 'and the underscore is escaped, so a neighbour survives', isset( $GLOBALS['opts']['wpcpm-report-ask-4242'] ), true );


echo "\n=== The findings the reviewers proved, held in place ===\n";

// The approval design of 4 September 2026, decision 1, made the editor a manager's; the
// member's own card is asserted in the section below, "What the institution sees".

/*
 * Fourteen mutation-proved findings came out of Phase 6's review and the suite caught none of them.
 * Every assertion in this section fails against the code as it was before the fix it names. They
 * run against an institution of their own, seeded here, so nothing above can move them and they
 * move nothing above.
 */
$E = 'recINSTE000000005';

$GLOBALS['index'][ $E ] = array(
	'read' => 1756900005,
	'rows' => array(
		'recSTUE0000000001' => row( 'recSTUE0000000001', 'Ewa Named', 'In Sensei', '2026-02-01', array( 'institution' => $E, 'user_id' => 51 ) ),
		// The website box holding an email address, which the student form stores as a URL.
		'recSTUE0000000002' => row( 'recSTUE0000000002', 'Filip Blog', 'In Sensei', '2026-02-02', array( 'institution' => $E, 'user_id' => 52, 'website' => 'https://filip.blog@example.test' ) ),
		'recSTUE0000000003' => row( 'recSTUE0000000003', 'Greta Script', 'In Sensei', '2026-02-03', array( 'institution' => $E, 'user_id' => 53, 'website' => 'javascript:alert(1)' ) ),
		// No Students Reports row at all: nothing to attach, and nothing unmatched.
		'recSTUE0000000004' => row( 'recSTUE0000000004', 'Hugo Norow', 'In Sensei', '2026-02-04', array( 'institution' => $E, 'user_id' => 54 ) ),
		// Two Students Reports rows, neither name matching: the one case that is ambiguous.
		'recSTUE0000000005' => row( 'recSTUE0000000005', 'Ivo Tworows', 'In Sensei', '2026-02-05', array( 'institution' => $E, 'user_id' => 55 ) ),
		// A lead who never enrolled, with every consent given: participation() does not count her.
		'recSTUE0000000006' => row( 'recSTUE0000000006', 'Lena Lead', 'Interested', '2026-02-06', array( 'institution' => $E, 'user_id' => 56 ) ),
		// Wrote into the column whose label mentions quoting, which is empty on every real row.
		'recSTUE0000000007' => row( 'recSTUE0000000007', 'Mila Old', 'In Sensei', '2026-02-07', array( 'institution' => $E, 'user_id' => 57 ) ),
		// The semester before holds one spam row and nothing else.
		'recSTUE0000000008' => row( 'recSTUE0000000008', 'Spam Prev', 'SPAM', '2025-09-01', array( 'institution' => $E ) ),
	),
);

$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000001', 'ewa.named@example.test', 'Ewa Named', array( $E ), array( 'WP event participation URL' => 'https://Europe.WordCamp.org/2026/' ) );
$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000002', 'filip.blog@example.test', 'Filip Blog', array( $E ) );
$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000003', 'greta.script@example.test', 'Greta Script', array( $E ), array( 'WP event participation URL' => 'https://europe.wordcamp.org/2026/' ) );
$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000005', 'ivo.tworows@example.test', 'Someone Else', array( $E ) );
$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000006', 'ivo.tworows@example.test', 'Another Person', array( $E ) );
$GLOBALS['rows']['tblReports'][] = report_row( 'recREPE0000000007', 'lena.lead@example.test', 'Lena Lead', array( $E ) );

$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000001', 'ewa.named@example.test', 'Ewa Named', array( $E ), 'Yes, with my name', 'Yes, with my name', 'Ewa on what she built.' );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000002', 'filip.blog@example.test', 'Filip Blog', array( $E ), 'Yes, by my blog address only', 'No', '' );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000003', 'greta.script@example.test', 'Greta Script', array( $E ), 'Yes, with my name', 'No', '' );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000004', 'hugo.norow@example.test', 'Hugo Norow', array( $E ), 'Yes, with my name', 'No', '' );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000005', 'ivo.tworows@example.test', 'Ivo Tworows', array( $E ), 'Yes, with my name', 'No', '' );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBE0000000006', 'lena.lead@example.test', 'Lena Lead', array( $E ), 'Yes, with my name', 'Yes, with my name', 'A lead with a quote.' );
$GLOBALS['rows']['tblFeedback'][] = array(
	'id'     => 'recFDBE0000000007',
	'fields' => array(
		'Email'       => 'mila.old@example.test',
		'Name'        => 'Mila Old',
		'Institution' => array( $E ),
		$LIST_FIELD   => 'Yes, with my name',
		$QUOTE_FIELD  => 'Yes, with my name',
		'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below' => 'Words in the column nobody fills in.',
	),
);

$GLOBALS['acting']     = $E;
$GLOBALS['manage']     = false;
$GLOBALS['uid']        = 7;
$GLOBALS['transients'] = array();

$e_post = WPCPM_Semester_Report::generate( $E, $COHORT );
ck( 'the fixture institution generates', is_int( $e_post ) && $e_post > 0, true );
$e_snap = WPCPM_Semester_Report::snapshot( get_post( $e_post ) );
$e_json = wp_json_encode( $e_snap );

// The quote column (the contract had the wrong one).
$data_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php' );
ck( 'the quotes come from the "proud of" answer, which the reference report quoted', WPCPM_Semester_Report::FIELD_QUOTE, 'F3 - One example of a contribution you are proud of' );
ck( 'and the column whose label mentions quoting, empty on all 834 rows, is never read', has( $data_source, 'May we share a quote' ), false );
ck( 'so words written only there are not a quote, whatever the permission says', has( $e_json, 'Words in the column nobody fills in' ), false );
ck( 'while Ewa\'s answer in the right column is', has( $e_json, 'Ewa on what she built.' ), true );

// A URL with a userinfo part carries an address the no-PII walk cannot see.
ck( 'an email address typed into the website box does not reach the snapshot as a URL', has( $e_json, 'filip.blog@' ), false );
ck( 'so a student who chose "blog address only" and has no usable address is withheld', null, entry_by_id( $e_snap['students'], report_id_of( 'filip.blog@example.test' ) ) );
$greta = entry_by_id( $e_snap['students'], report_id_of( 'greta.script@example.test' ) );
ck( 'a javascript: website is dropped', is_array( $greta ) ? $greta['website'] : 'missing', '' );
ck( 'and the student is still listed by name, as she asked', is_array( $greta ) ? $greta['display'] : '', 'Greta Script' );

// Only several rows is ambiguous.
ck( 'a student with no Students Reports row is listed', is_array( entry_by_id( $e_snap['students'], report_id_of( 'hugo.norow@example.test' ) ) ), true );
ck( 'and is not counted as unmatched: one student, two rows, is the only ambiguity here', $e_snap['withheld']['ambiguous'], 1 );
ck( 'the withheld numbers add up to the students not listed, plus the one listed without links',
	$e_snap['withheld']['no_answer'] + $e_snap['withheld']['declined'], 1 );

// The report and participation() count the same people.
ck( 'a lead who never enrolled is not counted: six enrolled, one lead, one spam row last year', $e_snap['participation']['signed_up'], 6 );
ck( 'and is not listed, however many consents she gave', has( $e_json, 'Lena Lead' ), false );
ck( 'nor quoted', has( $e_json, 'A lead with a quote' ), false );
ck( 'a previous semester holding only a spam row is a semester that did not happen', $e_snap['previous']['has_rows'], false );

// Identical events are grouped whatever the case of their host.
$grouped = WPCPM_Semester_Report::group_events( $e_snap['students'] );
ck( 'two students at one WordCamp are one event with a count of two, however the host is capitalised', $grouped, array( array( 'url' => 'https://Europe.WordCamp.org/2026/', 'count' => 2 ) ) );
ck( 'the first spelling seen is the one printed', $grouped[0]['url'], 'https://Europe.WordCamp.org/2026/' );
ck( 'a trailing slash still tells two URLs apart, as the spec\'s "identical" says',
	count( WPCPM_Semester_Report::group_events( array( array( 'events' => array( 'https://x.test/a' ) ), array( 'events' => array( 'https://x.test/a/' ) ) ) ) ), 2 );

// The sentence about unmatched records is its own, and the old clause is gone.
$screen_source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report-screen.php' );
ck( 'the unmatched count is a sentence of its own', has( $screen_source, 'could not be matched to a single row, so no project links are shown' ), true );
ck( 'and no longer an item in "not listed above"', has( $screen_source, 'could not be matched to a single record' ), false );
// Ivo's records, and the sentence about them, are drawn in the editor; a draft is a manager's
// to read in full (design of 4 September 2026, decision 1).
$prev_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$e_screen          = screen_html( $E, $COHORT );
$GLOBALS['manage'] = $prev_manage;
ck( 'on the page, Ivo is named', has( $e_screen, 'Ivo Tworows' ), true );
ck( 'and the sentence about his records does not say he is not listed', has( $e_screen, 'Students not listed above: 1 could not' ), false );

// A save that could not see the quotes must not un-tick them.
$ewa_quote = report_id_of( 'ewa.named@example.test' );
WPCPM_Semester_Report::save( get_post( $e_post ), WPCPM_Semester_Report::narratives( get_post( $e_post ) ), array(
	$ewa_quote => array( 'include' => true, 'translation' => 'Ewa o tym, co zbudowala.', 'show_name' => true ),
) );

// The form the school would see on a bad read is a manager's editor too (design of 4
// September 2026, decision 1): drawn with $GLOBALS['manage'] false, the card has no <form>
// at all and the three checks below would pass on zero fields scraped from nothing.
$prev = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$GLOBALS['fail_table'] = 'tblFeedback';
$GLOBALS['transients'] = array();
$blind = form_fields( form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) );
$GLOBALS['fail_table'] = '';

ck( 'the blind form is a form, not an empty string', count( $blind['fields'] ) > 0, true );
ck( 'a form drawn while the answers could not be read carries no quote controls', has( wp_json_encode( $blind['fields'] ), 'quote_include_' ), false );

$_POST = $blind['fields'];
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );
$GLOBALS['manage'] = $prev;
$kept = WPCPM_Semester_Report::choices( get_post( $e_post ) );

ck( 'saving it keeps the quote included', ! empty( $kept[ $ewa_quote ]['include'] ), true );
ck( 'and keeps the translation the school typed', isset( $kept[ $ewa_quote ]['translation'] ) ? $kept[ $ewa_quote ]['translation'] : '', 'Ewa o tym, co zbudowala.' );

// The same form drawn with the quotes in view, and the box unticked on purpose. Drawing the
// quote picker and saving against it are both a manager's editor now (design of 4 September
// 2026, decision 1).
$GLOBALS['transients'] = array();
$prev_manage           = $GLOBALS['manage'];
$GLOBALS['manage']     = true;
$seen_form = form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE );
$seen      = form_fields( $seen_form );
ck( 'a form that drew the quote says so', has( $seen_form, 'quote_offered_' ), true );
unset( $seen['fields'][ 'quote_include_' . sanitize_key( $ewa_quote ) ] );
$_POST = $seen['fields'];
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );
$GLOBALS['manage'] = $prev_manage;
$kept = WPCPM_Semester_Report::choices( get_post( $e_post ) );
ck( 'and an unticked box on a form that drew the quote does exclude it', empty( $kept[ $ewa_quote ]['include'] ), true );

echo "\n=== What was typed is what is kept, backslashes and all ===\n";

/**
 * An Approve that is not the editor's comes from As it prints, whose form says which saving of the report was read
 * (1.123.145). A press that names one, or that is the editor's (`modified`), is left as it is.
 *
 * @param string $action The action.
 * @param array  $post   What is posted.
 * @return array
 */
function as_read( $action, array $post ) {
	$report = WPCPM_Semester_Report_Screen::ACTION_APPROVE === $action && ! isset( $post['read'] ) && ! isset( $post['modified'] ) ? get_post( (int) ( $post['report'] ?? 0 ) ) : null;
	return $report ? array( 'read' => (string) $report->post_modified_gmt ) + $post : $post;
}

/**
 * The newest revision of a post, or 0.
 *
 * @param int $parent Post ID.
 * @return int
 */
function latest_revision( $parent ) {
	$found = 0;

	foreach ( $GLOBALS['posts'] as $id => $post ) {
		if ( 'revision' === $post->post_type && (int) $parent === (int) $post->post_parent ) { $found = max( $found, (int) $id ); }
	}

	return $found;
}

// Post meta and `wp_update_post()` unslash what they are handed, as core's do (the stand-ins above),
// and what the form posts arrives unslashed: so a paragraph, a translation and the plain-text body
// keep a backslash only if the save hands core a slashed copy. A refused save hands back the words
// from the stash, and a restore puts back what the revision holds, which is what the save stored.
$typed         = 'Kept in C:\drafts\semester, two in a row \\\\ here, and a "quoted" word.';
$typed_refused = 'Refused from C:\drafts\later, two more \\\\ of them, and "another" quote.';
$prev_manage   = $GLOBALS['manage'];
$prev_acting   = $GLOBALS['acting'];

$GLOBALS['manage']         = true;
$GLOBALS['transients']     = array();
$GLOBALS['file_revisions'] = true;

$typed_form  = form_fields( form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) );
$typed_areas = array_keys( $typed_form['textareas'] );
$typed_area  = $typed_areas[0];
$typed_box   = 'quote_translation_' . sanitize_key( $ewa_quote );

ck( 'the form has a translation box for the quote, so the check below is about one', isset( $typed_form['textareas'][ $typed_box ] ), true );

$typed_post = $typed_form['fields'];
set_posted( $typed_post, $typed_area, $typed );
set_posted( $typed_post, $typed_box, $typed );
set_posted( $typed_post, 'quote_include_' . sanitize_key( $ewa_quote ), '1' );

$_POST = $typed_post;
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

$typed_revision = latest_revision( $e_post );
$kept_sections  = array_column( WPCPM_Semester_Report::narratives( get_post( $e_post ) ), 'text' );
$kept_choices   = WPCPM_Semester_Report::choices( get_post( $e_post ) );

ck( 'an ordinary save keeps the paragraph exactly as typed', in_array( $typed, $kept_sections, true ), true );
ck( 'and the translation', isset( $kept_choices[ $ewa_quote ]['translation'] ) ? $kept_choices[ $ewa_quote ]['translation'] : null, $typed );
ck( 'and the plain-text body the revision screen compares', has( get_post( $e_post )->post_content, $typed ), true );
ck( 'and the form drawn next hands the paragraph back whole', form_fields( form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['textareas'][ $typed_area ], $typed );

// The same copy of the form again, now stale: refused, and the words come back from the stash.
set_posted( $typed_post, $typed_area, $typed_refused );
$_POST = $typed_post;
run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

ck( 'a refused save hands back exactly what was typed', form_fields( form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['textareas'][ $typed_area ], $typed_refused );
ck( 'and stores none of it', in_array( $typed, array_column( WPCPM_Semester_Report::narratives( get_post( $e_post ) ), 'text' ), true ), true );

// A later version with no backslash in it, then the earlier one restored.
$later_post = form_fields( form_for( screen_html( $E, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
set_posted( $later_post, $typed_area, 'A later version.' );
set_posted( $later_post, $typed_box, 'A later translation.' );
set_posted( $later_post, 'quote_include_' . sanitize_key( $ewa_quote ), '1' );
$_POST = $later_post;
run_handler( WPCPM_Semester_Report_Screen::ACTION_SAVE );

ck( 'the later version is the one stored', in_array( 'A later version.', array_column( WPCPM_Semester_Report::narratives( get_post( $e_post ) ), 'text' ), true ), true );
ck( 'the earlier version was filed as a revision', $typed_revision > 0 && $typed_revision !== latest_revision( $e_post ), true );
ck( 'restoring it is allowed', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $typed_revision ) ), 'restored' );

$kept_choices = WPCPM_Semester_Report::choices( get_post( $e_post ) );

ck( 'a restore brings the paragraph back exactly as typed', in_array( $typed, array_column( WPCPM_Semester_Report::narratives( get_post( $e_post ) ), 'text' ), true ), true );
ck( 'and the translation', isset( $kept_choices[ $ewa_quote ]['translation'] ) ? $kept_choices[ $ewa_quote ]['translation'] : null, $typed );
ck( 'and the plain-text body', has( get_post( $e_post )->post_content, $typed ), true );

$GLOBALS['file_revisions'] = false;
$GLOBALS['manage']         = $prev_manage;
$GLOBALS['acting']         = $prev_acting;

// One answer for "not yours" and "not here", on every POST handler, not only print.
function flash_status_after( $action, array $post ) {
	$post             = as_read( $action, $post );
	$GLOBALS['flash'] = array();
	// A press with the script on: a question it asked was answered yes (Scan release 2). The server's own question,
	// asked when the script did not run, is `run_handler_with()`'s to show.
	$_POST            = $post + array( WPCPM_Request::CONFIRMED => '1' );
	$_GET             = array();
	run_handler( $action );
	$got = isset( $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] ) ? $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] : '';
	return is_array( $got ) && isset( $got['status'] ) ? (string) $got['status'] : wp_json_encode( $got );
}

$plain_post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Not a report' ) );
$GLOBALS['acting'] = $E;
$GLOBALS['manage'] = false;

foreach ( array(
	'save'    => WPCPM_Semester_Report_Screen::ACTION_SAVE,
	'approve' => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
	'reopen'  => WPCPM_Semester_Report_Screen::ACTION_REOPEN,
	'refresh' => WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT,
	'ask'     => WPCPM_Semester_Report_Screen::ACTION_ASK,
) as $what => $action ) {
	$theirs = flash_status_after( $action, array( 'report' => $post_id ) );
	$ghost  = flash_status_after( $action, array( 'report' => 999999 ) );
	$other  = flash_status_after( $action, array( 'report' => $plain_post ) );
	ck( $what . ': another school\'s report, a ghost and a post of another type read the same', $theirs === $ghost && $ghost === $other, true );
	ck( $what . ': and none of them is a refusal that names a report', in_array( $theirs, array( 'refused', 'ask-refused' ), true ), true );
}

// The restore handler, executed: the parent is the revision's, never the form's.
$rev_own = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $e_post ) );
$rev_a   = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $post_id ) );
$GLOBALS['restored'] = array();

// Restoring a revision is an edit, and item 6's policy row gives that ground to a manager
// only: a member is refused this school's own report exactly as it is refused another's.
ck( 'restoring a revision, even of this school\'s own report, is refused to a member', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $rev_own ) ), 'refused' );
ck( 'and nothing was restored', $GLOBALS['restored'], array() );
$GLOBALS['restored'] = array();
ck( 'a revision of another school\'s report is refused', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $rev_a ) ), 'refused' );
ck( 'posting this school\'s report ID beside it changes nothing: the parent comes off the revision', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $rev_a, 'report' => $e_post ) ), 'refused' );
ck( 'a revision that does not exist reads the same as one that is not yours', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => 999999 ) ), 'refused' );
ck( 'and nothing was restored by any of the three', $GLOBALS['restored'], array() );

// A read that was never made is not a confirmed consent.
$e_rows = $GLOBALS['index'][ $E ]['rows'];
$GLOBALS['index'][ $E ]['rows'] = array();
$GLOBALS['transients']          = array();
$unread = WPCPM_Semester_Report::consent_check( get_post( $e_post ) );
ck( 'an empty index under a snapshot that names people is an error, not a withdrawal', is_wp_error( $unread ) ? $unread->get_error_code() : 'no error', 'wpcpm_report_no_index' );
// The failed-read message is on the document itself, which only a manager's editor draws for
// a draft (design of 4 September 2026, decision 1); the blanking is unconditional either way.
$prev_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$e_screen          = screen_html( $E, $COHORT );
$GLOBALS['manage'] = $prev_manage;
ck( 'and the page says the answers could not be read', has( $e_screen, 'could not be read' ), true );
ck( 'rather than that anybody withdrew', has( $e_screen, 'since this draft was generated' ), false );
ck( 'and prints no student', has( $e_screen, 'Ewa Named' ), false );
$GLOBALS['index'][ $E ]['rows'] = $e_rows;

// Ctrl-P on the dashboard hides the withdrawal line the print handler leaves off the paper.
$print_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/report-print.css' );
$media     = strstr( $print_css, '@media print' );
ck( 'the print sheet has a print block', false !== $media, true );
ck( 'and it hides the withdrawal line', preg_match( '/\.wpcpm-report-doc__withdrawn\s*\{[^}]*display:\s*none/s', preg_replace( '#/\*.*?\*/#s', '', (string) $media ) ) === 1
	|| preg_match( '/\.wpcpm-report-doc__withdrawn[^{]*\{[^}]*display:\s*none/s', preg_replace( '#/\*.*?\*/#s', '', (string) $media ) ) === 1, true );

// Uninstall takes a trashed report with it.
$trashed = wp_insert_post( array( 'post_type' => WPCPM_Semester_Report::POST_TYPE, 'post_status' => 'trash', 'post_title' => 'Binned report' ) );
ck( 'a query for "any" status does not see a trashed post here either', in_array( $trashed, get_posts( array( 'post_type' => WPCPM_Semester_Report::POST_TYPE, 'post_status' => 'any', 'fields' => 'ids' ) ), true ), false );
WPCPM_Semester_Report::delete_all();
ck( 'yet uninstall removes it, with the students\' names and words in it', get_post( $trashed ), null );
ck( 'along with the live ones', get_post( $e_post ), null );

echo "\n=== Airtable's own words reach a manager, not a member ===\n";

// The edit action became a manager's ground in item 6, so a member cannot reach the read at
// all: ACTION_GENERATE refuses before Airtable is asked anything, and the only viewer who can
// see Airtable's own words in the client's error is the one who can act on them.
$GLOBALS['acting']     = $E;
$GLOBALS['manage']     = false;
$GLOBALS['uid']        = 7;
$GLOBALS['transients'] = array();
$GLOBALS['fail_table'] = 'tblReports';
$GLOBALS['flash']      = array();
$_POST = array( 'cohort' => $COHORT, 'institution' => $E, 'report' => 0 );
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_GENERATE );
$member_flash = wp_json_encode( $GLOBALS['flash'] );
ck( 'a member is refused before any read is attempted', has( $member_flash, 'refused' ), true );
ck( 'carrying nothing of the read that never happened', has( $member_flash, 'generate-failed' ) || has( $member_flash, 'HTTP' ) || has( $member_flash, 'token' ), false );

$GLOBALS['manage'] = true;
$GLOBALS['flash']  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_GENERATE );
$manager_flash = wp_json_encode( $GLOBALS['flash'] );
ck( 'a manager is told the read failed', has( $manager_flash, 'generate-failed' ), true );
ck( 'and is shown the client\'s message, because a manager can act on it', has( $manager_flash, 'the read was abandoned' ), true );
$GLOBALS['fail_table'] = '';
$GLOBALS['manage']     = false;

echo "\n=== Two states: draft and approved ===\n";

// Everything the earlier blocks generated was removed by delete_all() above, so this block
// stands its own reports up. A manager, acting for nobody in particular.
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['uid']        = 3;
$GLOBALS['transients'] = array();
$GLOBALS['fail_table'] = '';
$GLOBALS['flash']      = array();
$GLOBALS['mail']       = array();

$s_post_id = WPCPM_Semester_Report::generate( $A, $COHORT );
ck( 'a fresh report is a draft', WPCPM_Semester_Report::state( get_post( $s_post_id ) ), 'draft' );
ck( 'and its origin is a manager, the default', WPCPM_Semester_Report::origin_of( get_post( $s_post_id ) ), 'manager' );
ck( 'the vocabulary is draft and approved', array( WPCPM_Semester_Report::STATE_DRAFT, WPCPM_Semester_Report::STATE_APPROVED ), array( 'draft', 'approved' ) );
ck( 'final is not a state any more', WPCPM_Semester_Report::set_state( get_post( $s_post_id ), 'final' ), false );
ck( 'nothing on the class still names it', defined( 'WPCPM_Semester_Report::STATE_FINAL' ), false );

// The words an Administrator reads for a report's state, in one place: the Institutions screen's
// list, the report editor and the Administrator Dashboard's Programs running cell all print them.
// `none` is what that cell holds for an institution with no report yet.
ck( 'state_label() words none, draft and approved', array( WPCPM_Semester_Report::state_label( 'none' ), WPCPM_Semester_Report::state_label( WPCPM_Semester_Report::STATE_DRAFT ), WPCPM_Semester_Report::state_label( WPCPM_Semester_Report::STATE_APPROVED ) ), array( 'Not drafted', 'Draft', 'Approved' ) );
ck( 'and a value no state names, a final from before 1.91.0 among them, reads as a draft, as every comparison against approved already does', array( WPCPM_Semester_Report::state_label( 'final' ), WPCPM_Semester_Report::state_label( '' ) ), array( 'Draft', 'Draft' ) );

ck( 'approve writes the state and the stamp', WPCPM_Semester_Report::approve( get_post( $s_post_id ), 3 ), true );
$stamp = WPCPM_Semester_Report::approved_at( get_post( $s_post_id ) );
ck( 'the stamp names the manager', isset( $stamp['by'] ) ? $stamp['by'] : null, 3 );
ck( 'and a time', ! empty( $stamp['at'] ), true );
ck( 'the state reads approved', WPCPM_Semester_Report::state( get_post( $s_post_id ) ), 'approved' );

$again = WPCPM_Semester_Report::generate( $A, $COHORT );
ck( 'generating an approved report is refused', is_wp_error( $again ) ? $again->get_error_code() : 'no error', 'wpcpm_report_approved' );

ck( 'reopen makes it a draft', WPCPM_Semester_Report::reopen( get_post( $s_post_id ) ), true );
ck( 'and the state says so', WPCPM_Semester_Report::state( get_post( $s_post_id ) ), 'draft' );
ck( 'and the stamp is gone', WPCPM_Semester_Report::approved_at( get_post( $s_post_id ) ), array() );

$auto_id = WPCPM_Semester_Report::generate( $B, $COHORT, WPCPM_Semester_Report::ORIGIN_AUTO );
ck( 'the job\'s origin is recorded', WPCPM_Semester_Report::origin_of( get_post( $auto_id ) ), 'auto' );
WPCPM_Semester_Report::generate( $B, $COHORT, WPCPM_Semester_Report::ORIGIN_MANAGER );
ck( 'and a regeneration by hand does not rewrite it: the origin is how the report came to exist', WPCPM_Semester_Report::origin_of( get_post( $auto_id ) ), 'auto' );

echo "\n=== The final vocabulary is gone, and nothing upgrades on init ===\n";

// The flip of final reports to approved shipped in 1.91.0 and was asked again on every request
// after it. The drafting day it also stored is stored where the drafting job is put on the clock
// (WPCPM_Institutions::schedule_cron(), in bin/test-institutions-screen.php).
$on_init = array();
foreach ( isset( $GLOBALS['hooks']['init'] ) ? $GLOBALS['hooks']['init'] : array() as $callback ) {
	$on_init[] = is_array( $callback ) ? ( is_string( $callback[0] ) ? $callback[0] : get_class( $callback[0] ) ) . '::' . $callback[1] : (string) $callback;
}
ck( 'nothing hooks an upgrade of the report on init', array( in_array( 'WPCPM_Semester_Report::maybe_upgrade', $on_init, true ), method_exists( 'WPCPM_Semester_Report', 'maybe_upgrade' ) ), array( false, false ) );
ck( 'and the vocabulary\'s version has no constant left', array( defined( 'WPCPM_Semester_Report::OPT_STATE_VERSION' ), defined( 'WPCPM_Semester_Report::STATE_VERSION' ) ), array( false, false ) );
ck( 'final is still refused', WPCPM_Semester_Report::set_state( get_post( $s_post_id ), 'final' ), false );

// A report the 1.91.0 flip approved is approved by nobody: nobody pressed Approve on it.
$legacy = wp_insert_post( array( 'post_type' => WPCPM_Semester_Report::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Legacy final' ) );
update_post_meta( $legacy, WPCPM_Semester_Report::META_INSTITUTION, $C );
update_post_meta( $legacy, WPCPM_Semester_Report::META_COHORT, '2025-H2' );
update_post_meta( $legacy, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_APPROVED );
update_post_meta( $legacy, WPCPM_Semester_Report::META_APPROVED, array( 'at' => 1756000000, 'by' => 0 ) );

// The header prints "Approved on <date>." with no " by " clause when by is 0: rendered here
// as a manager, because a member never sees a draft's editor and this stamp is drawn there.
$prev_manage       = $GLOBALS['manage'];
$GLOBALS['manage'] = true;
$legacy_screen     = screen_html( $C, '2025-H2' );
$GLOBALS['manage'] = $prev_manage;
ck( 'a report approved by nobody says when it was approved and names nobody', has( $legacy_screen, 'Approved on' ) && ! preg_match( '/Approved on [^<]* by /', $legacy_screen ), true );
ck( 'the draft was left alone', WPCPM_Semester_Report::state( get_post( $s_post_id ) ), 'draft' );

echo "\n=== The log ===\n";

$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_LOG ] = array();
WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFTED, $A, $COHORT, 0, array( 'in_progress' => 2, 'email' => 'anna@example.test' ) );
WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_APPROVED, $A, $COHORT, 3 );
$entries = WPCPM_Semester_Report::log_entries();
ck( 'newest first', array( $entries[0]['event'], $entries[1]['event'] ), array( 'approved', 'drafted' ) );
ck( 'the job is actor 0', $entries[1]['actor'], 0 );
ck( 'the in-progress count travels', $entries[1]['in_progress'], 2 );
ck( 'and nothing else does: an address handed to the log is not kept', array_key_exists( 'email', $entries[1] ), false );
for ( $i = 0; $i < WPCPM_Semester_Report::LOG_MAX + 5; $i++ ) {
	WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_REOPENED, $A, $COHORT, 3 );
}
ck( 'the log is capped', count( WPCPM_Semester_Report::log_entries() ), WPCPM_Semester_Report::LOG_MAX );
WPCPM_Semester_Report::log( WPCPM_Semester_Report::LOG_DRAFT_FAILED, $A, $COHORT, 0, array( 'why' => str_repeat( 'x', 500 ) ) );
ck( 'a reason is cut short', strlen( WPCPM_Semester_Report::log_entries()[0]['why'] ), 200 );

// The vocabulary's version is written no more, and a site that ran 1.91.0 holds it: deleted by name.
$GLOBALS['opts']['wpcpm_report_state_version']                = 2;
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
WPCPM_Semester_Report::delete_all();
ck( 'uninstall takes the log, the version a site may still hold and the since-date', array(
	get_option( WPCPM_Semester_Report::OPT_LOG, 'gone' ),
	get_option( 'wpcpm_report_state_version', 'gone' ),
	get_option( WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE, 'gone' ),
), array( 'gone', 'gone', 'gone' ) );

echo "\n=== When a cohort is due ===\n";

// The five conditions of design section 5.1, each flipped on its own.
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$today             = '2026-09-04';
// The fixture's own rosters come back at the end of the job block: the approval block below
// needs an institution whose snapshot names released students, which only the fixture has.
$saved_index       = $GLOBALS['index'];
// `email_key` alongside `email`: `cohort_rows()` reads the roster index by `email_key`
// (never `email`), and the daily job's tests below need these rows to carry a real address there so
// `generate()` makes its live Students Reports and Feedback reads instead of finding no
// email and returning early - which is the only way a $GLOBALS['fail_table'] can be proven
// to stop a draft.
$finished          = array(
	array( 'record_id' => 'recS0000000000001', 'email' => 'a@example.test', 'email_key' => 'a@example.test', 'status' => 'Graduate', 'start' => '2026-02-10', 'end' => '2026-06-20' ),
	array( 'record_id' => 'recS0000000000002', 'email' => 'b@example.test', 'email_key' => 'b@example.test', 'status' => 'In Sensei', 'start' => '2026-03-01', 'end' => '2026-06-30' ),
);
$GLOBALS['inst_rows'] = array(
	$A => array( 'record_id' => $A, 'name' => 'Uniwersytet Łexample', 'stage' => 'Confirmed' ),
	$B => array( 'record_id' => $B, 'name' => 'Universidad Beta', 'stage' => 'Confirmed' ),
	$C => array( 'record_id' => $C, 'name' => 'Instituto Chunk', 'stage' => 'Interested' ),
);
$GLOBALS['index'] = array(
	$A => array( 'read' => 1756000000, 'rows' => $finished ),
	$B => array( 'read' => 1756000000, 'rows' => $finished ),
	$C => array( 'read' => 1756000000, 'rows' => $finished ),
);
WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';

$due = WPCPM_Semester_Report::due( $today );
ck( 'two active institutions with a finished January-to-June cohort are due', array_map( static function ( $d ) { return $d['institution'] . ' ' . $d['cohort']; }, $due ), array( $A . ' 2026-H1', $B . ' 2026-H1' ) );
ck( 'with nobody in progress and the window end named', array( $due[0]['in_progress'], $due[0]['window_end'] ), array( 0, '2026-06-30' ) );
ck( 'an institution outside the active stages is not due', in_array( $C, array_column( $due, 'institution' ), true ), false );

$GLOBALS['index'][ $A ]['rows'] = array();
ck( 'an empty roster is not due', in_array( $A, array_column( WPCPM_Semester_Report::due( $today ), 'institution' ), true ), false );
$GLOBALS['index'][ $A ]['rows'] = array( array( 'record_id' => 'recS0000000000003', 'email' => 'c@example.test', 'status' => 'In Sensei', 'start' => '', 'end' => '' ) );
ck( 'rows with no start date are not a cohort', in_array( $A, array_column( WPCPM_Semester_Report::due( $today ), 'institution' ), true ), false );
$GLOBALS['index'][ $A ]['rows'] = array( array( 'record_id' => 'recS0000000000004', 'email' => 'd@example.test', 'status' => 'Graduate', 'start' => '2026-08-01', 'end' => '2026-09-01' ) );
ck( 'a window that has not closed is not due, however finished its rows', in_array( $A, array_column( WPCPM_Semester_Report::due( $today ), 'institution' ), true ), false );
$GLOBALS['index'][ $A ]['rows'] = $finished;

$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-07-15';
ck( 'a window that closed before the since-date is history, not a draft', WPCPM_Semester_Report::due( $today ), array() );
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';

WPCPM_Semester_Report::generate( $B, '2026-H1' );
ck( 'a cohort with a report is not due again', array_column( WPCPM_Semester_Report::due( $today ), 'institution' ), array( $A ) );

// What is due is asked on every page of the Administrator Dashboard (1.123.186): one query, whatever the number of institutions.
$kept_counters = array( $GLOBALS['next_id'], $GLOBALS['modified'] );
WPCPM_Semester_Report::generate( $B, '2025-H2' );
WPCPM_Semester_Report::generate( $A, '2025-H2' );
$GLOBALS['posts_asked'] = 0;
$GLOBALS['primed']      = array();
WPCPM_Semester_Report::due( $today );
ck( 'what is due reads the reports in one query for all the institutions, and has their rosters fetched together', array( $GLOBALS['posts_asked'], $GLOBALS['primed'] ), array( 1, array( array( $A, $B, $C ) ) ) );
$by_institution = WPCPM_Semester_Report::reports_by_institution();
ck( 'the reports of every institution at once are each institution\'s own, in the same order', array( $by_institution[ $A ], $by_institution[ $B ], isset( $by_institution[ $C ] ), array_keys( $by_institution[ $B ] ) ), array( WPCPM_Semester_Report::reports_of( $A ), WPCPM_Semester_Report::reports_of( $B ), false, array( '2026-H1', '2025-H2' ) ) );
$late_post = WPCPM_Semester_Report::generate( $A, '2026-H1' );
ck( 'a report made in the same request is seen: its semester is not due any more', array( is_int( $late_post ) || $late_post instanceof WP_Post, WPCPM_Semester_Report::due( $today ) ), array( true, array() ) );
wp_delete_post( WPCPM_Semester_Report::find( $A, '2026-H1' )->ID, true );
ck( 'and one deleted in the same request is seen too: it is due again', array_column( WPCPM_Semester_Report::due( $today ), 'institution' ), array( $A ) );
foreach ( array( $A, $B ) as $one ) { wp_delete_post( WPCPM_Semester_Report::find( $one, '2025-H2' )->ID, true ); }
list( $GLOBALS['next_id'], $GLOBALS['modified'] ) = $kept_counters;

$late = $finished;
$late[] = array( 'record_id' => 'recS0000000000005', 'email' => 'e@example.test', 'status' => 'In Sensei', 'start' => '2026-03-15', 'end' => '' );
$GLOBALS['index'][ $A ]['rows'] = $late;
ck( 'a row still in progress holds the cohort back inside the grace', WPCPM_Semester_Report::due( '2026-07-20' ), array() );
$grace_due = WPCPM_Semester_Report::due( '2026-08-20' );
ck( 'and the cohort is drafted anyway once the grace has run out', array_column( $grace_due, 'institution' ), array( $A ) );
ck( 'saying how many rows were still in progress', $grace_due[0]['in_progress'], 1 );
$GLOBALS['settings_extra'] = array( 'report_autodraft_grace_days' => 10 );
ck( 'the grace is the setting', array_column( WPCPM_Semester_Report::due( '2026-07-20' ), 'institution' ), array( $A ) );
$GLOBALS['settings_extra'] = array();
$GLOBALS['index'][ $A ]['rows'] = $finished;

$spam = $finished;
$spam[] = array( 'record_id' => 'recS0000000000006', 'email' => 'f@example.test', 'status' => 'SPAM', 'start' => '2026-03-15', 'end' => '' );
$GLOBALS['index'][ $A ]['rows'] = $spam;
ck( 'a SPAM row is nobody in progress', WPCPM_Semester_Report::due( '2026-07-20' )[0]['in_progress'], 0 );
$GLOBALS['index'][ $A ]['rows'] = $finished;

$timed = $finished;
$timed[] = array( 'record_id' => 'recS0000000000008', 'email' => 'h@example.test', 'status' => 'In Sensei', 'start' => '2026-03-15', 'end' => '2026-08-20 10:00:00' );
$GLOBALS['index'][ $A ]['rows'] = $timed;
ck( 'an end date carrying a time is finished on its own day', WPCPM_Semester_Report::due( '2026-08-20' )[0]['in_progress'], 0 );
$timed[2]['end'] = 'not a date';
$GLOBALS['index'][ $A ]['rows'] = $timed;
ck( 'and an end that is not a date is unknown, which is in progress', WPCPM_Semester_Report::due( '2026-08-20' )[0]['in_progress'], 1 );
$GLOBALS['index'][ $A ]['rows'] = $finished;

ck( 'a malformed today is nothing due', WPCPM_Semester_Report::due( 'yesterday' ), array() );
ck( 'and so is an impossible one', WPCPM_Semester_Report::due( '2026-13-45' ), array() );

echo "\n=== The queue and the approved list ===\n";

$q_draft = WPCPM_Semester_Report::generate( $A, '2026-H1', WPCPM_Semester_Report::ORIGIN_AUTO );
update_post_meta( $q_draft, WPCPM_Semester_Report::META_IN_PROGRESS, 1 );
$queue = WPCPM_Semester_Report::queue();
ck( 'the queue lists the drafts, oldest first', array_column( $queue, 'post_id' ), array( WPCPM_Semester_Report::find( $B, '2026-H1' )->ID, $q_draft ) );
ck( 'with institution, cohort, origin and the in-progress count', array( $queue[1]['institution'], $queue[1]['cohort'], $queue[1]['origin'], $queue[1]['in_progress'] ), array( $A, '2026-H1', 'auto', 1 ) );
ck( 'and no approval stamp on a draft', array( $queue[1]['approved_at'], $queue[1]['approved_by'] ), array( 0, 0 ) );
ck( 'nothing approved yet', WPCPM_Semester_Report::approved_since( 0 ), array() );
WPCPM_Semester_Report::approve( get_post( $q_draft ), 3 );
ck( 'the queue shrinks', array_column( WPCPM_Semester_Report::queue(), 'post_id' ), array( WPCPM_Semester_Report::find( $B, '2026-H1' )->ID ) );
$approved = WPCPM_Semester_Report::approved_since( time() - 60 );
ck( 'and the approved list has it, with the stamp', array( count( $approved ), $approved[0]['approved_by'] ), array( 1, 3 ) );
ck( 'a later cut-off leaves it out', WPCPM_Semester_Report::approved_since( time() + 60 ), array() );
$walk = wp_json_encode( array_merge( $queue, $approved, $due, WPCPM_Semester_Report::log_entries() ) );
ck( 'none of the three, nor the log, carries an address', preg_match( '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/', $walk ), 0 );

echo "\n=== Draft now ===\n";

$GLOBALS['manage']  = true;
$GLOBALS['acting']  = '';
$GLOBALS['uid']     = 3;
$GLOBALS['ceiling'] = array();
$GLOBALS['flash']   = array();
$GLOBALS['mail']    = array();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_LOG ] = array();
WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['index'][ $B ]['rows'] = $finished;

ck( 'drafting writes the report and says so', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $B, 'cohort' => '2026-H1' ) ), 'drafted' );
$b_post = WPCPM_Semester_Report::find( $B, '2026-H1' );
ck( 'as a manager\'s draft', $b_post instanceof WP_Post ? WPCPM_Semester_Report::origin_of( $b_post ) : 'no post', 'manager' );
ck( 'the manager lands on it, as that institution', has( $GLOBALS['redirect'], 'wpcpm_report=2026-H1' ) && has( $GLOBALS['redirect'], WPCPM_Institution_Roster::ARG_VIEW . '=' . $B ), true );
ck( 'and it is logged to the account that pressed', array( WPCPM_Semester_Report::log_entries()[0]['event'], WPCPM_Semester_Report::log_entries()[0]['actor'] ), array( 'drafted', 3 ) );
ck( 'nobody is mailed for a press', $GLOBALS['mail'], array() );
ck( 'a second press finds the report', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $B, 'cohort' => '2026-H1' ) ), 'draft-exists' );

// A refusal posted with the dashboard's return fields comes back to the Administrator Dashboard, at the anchor
// render_draft_form() prints (final review, Important 2), never to the wp-admin default. A semester that has a report
// already is none: its words are "It is open below", so the report opens, wherever the press was made (1.123.139).
$GLOBALS['flash'] = array();
$_POST = array( 'institution' => $B, 'cohort' => '2026-H1', 'wpcpm_return' => WPCPM_Return::DASHBOARD, 'wpcpm_return_to' => 'reports' );
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_DRAFT );
ck( 'a Draft now on the dashboard for a semester that has a report opens that report, as its words say', array( has( $GLOBALS['redirect'], 'institution-dashboard' ), has( $GLOBALS['redirect'], 'wpcpm_report=2026-H1' ), has( $GLOBALS['redirect'], WPCPM_Institution_Roster::ARG_VIEW . '=' . $B ), said_last() ), array( true, true, true, 'draft-exists' ) );
$GLOBALS['flash'] = array();
$_POST = array( 'institution' => $B, 'cohort' => 'none', 'wpcpm_return' => WPCPM_Return::DASHBOARD, 'wpcpm_return_to' => 'reports' );
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_DRAFT );
ck( 'a refused Draft now with the dashboard field returns to the Administrator Dashboard', has( $GLOBALS['redirect'], 'https://example.test/administrator-dashboard/' ) && has( $GLOBALS['redirect'], 'wpcpm-reports' ), true );

// Without the field, the same refusal still comes back to the Institution Dashboard, as it
// always did: bounce() falls through to leave() when the form said nothing about a dashboard.
ck( 'and without it, the refusal still finds the report', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $B, 'cohort' => '2026-H1' ) ), 'draft-exists' );
ck( 'landing on the Institution Dashboard, not the Administrator Dashboard', has( $GLOBALS['redirect'], 'institution-dashboard' ) && ! has( $GLOBALS['redirect'], 'administrator-dashboard' ), true );

ck( 'no start date is not a semester', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $B, 'cohort' => 'none' ) ), 'bad-cohort' );
ck( 'a malformed record is refused', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => 'not-a-record', 'cohort' => '2025-H2' ) ), 'refused' );

$GLOBALS['ceiling'] = array( 'report-draft:3' => WPCPM_Semester_Report_Screen::DRAFTS_PER_DAY );
ck( 'the twenty-first press in a day is refused', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $A, 'cohort' => '2026-H1' ) ), 'draft-refused' );
ck( 'and writes nothing', WPCPM_Semester_Report::find( $A, '2026-H1' ), null );
$GLOBALS['ceiling'] = array();

// leave() (the success path) is unchanged by decision 2's ruling: even with the dashboard
// return posted, a successful Draft now still opens the new draft in the editor, because that
// is where the manager reads it.
$GLOBALS['flash'] = array();
$_POST = array( 'institution' => $A, 'cohort' => '2026-H1', 'wpcpm_return' => WPCPM_Return::DASHBOARD, 'wpcpm_return_to' => 'reports' );
$_GET  = array();
run_handler( WPCPM_Semester_Report_Screen::ACTION_DRAFT );
ck( 'a successful draft ignores the dashboard field and still opens the editor', has( $GLOBALS['redirect'], 'wpcpm_report=2026-H1' ) && has( $GLOBALS['redirect'], WPCPM_Institution_Roster::ARG_VIEW . '=' . $A ) && ! has( $GLOBALS['redirect'], 'administrator-dashboard' ), true );

$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $A;
$GLOBALS['decisions'] = array();
ck( 'a member is refused before the policy is asked', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $A, 'cohort' => '2026-H1' ) ), 'refused' );
ck( 'the capability is the first gate, so the policy never saw the press', $GLOBALS['decisions'], array() );
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';

echo "\n=== The daily job ===\n";

WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['mail']      = array();
$GLOBALS['inst_rows'] = array();
$GLOBALS['index']     = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$rec = sprintf( 'recJOB%011d', $i );
	$GLOBALS['inst_rows'][ $rec ] = array( 'record_id' => $rec, 'name' => 'Job University ' . $i, 'stage' => 'Confirmed' );
	$GLOBALS['index'][ $rec ]     = array( 'read' => 1756000000, 'rows' => $finished );
}
$GLOBALS['transients'] = array();

// The first pair is being generated by somebody this minute.
$first_pair = WPCPM_Semester_Report::due( gmdate( 'Y-m-d' ) )[0];
// The job skips the locked first pair, so the first mail sent belongs to the second: capture
// it now, before the lock changes what due() would return.
$second_pair = WPCPM_Semester_Report::due( gmdate( 'Y-m-d' ) )[1];
$GLOBALS['opts'][ 'wpcpm_report_gen_' . md5( $first_pair['institution'] . '|' . $first_pair['cohort'] ) ] = time();

ck( 'one run drafts the cap, skipping the locked pair', WPCPM_Semester_Report_Screen::autodraft_tick(), WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN );
// The owner, 1 January 2027: ten drafts of one night were ten emails. Now one email lists them.
$listing = $GLOBALS['mail'][0] ?? array( 'body' => '', 'subject' => '', 'context' => '', 'to' => '' );
$listed  = preg_grep( '/^Job University \d+, /', explode( "\n", $listing['body'] ) );
ck( 'and mails the managers once for all of them, through the report setting', array( count( $GLOBALS['mail'] ), $listing['context'], $listing['to'] ), array( 1, 'reports-drafted', 'managers:report_notify' ) );
ck( 'its subject opens with the site\'s name in brackets and says how many; it names no institution', $listing['subject'], '[WordPress Credits] Semester reports drafted: ' . WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN );
ck( 'the body has a line for each: the institution, the semester and the draft\'s own address, opened as that institution', array( count( $listed ), array_values( $listed )[0] ?? '', substr_count( $listing['body'], WPCPM_Institution_Roster::ARG_VIEW . '=' ) ), array( WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN, 'Job University ' . (int) substr( $second_pair['institution'], -3 ) . ', January to June 2026: ' . add_query_arg( WPCPM_Institution_Roster::ARG_VIEW, $second_pair['institution'], WPCPM_Semester_Report_Screen::mail_url( $second_pair['cohort'] ) ), WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN ) );
ck( 'and nothing is left to tell', get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ), 'gone' );
ck( 'each draft is the job\'s', WPCPM_Semester_Report::queue()[0]['origin'], 'auto' );
ck( 'and logged to actor 0', WPCPM_Semester_Report::log_entries()[0]['actor'], 0 );
unset( $GLOBALS['opts'][ 'wpcpm_report_gen_' . md5( $first_pair['institution'] . '|' . $first_pair['cohort'] ) ] );
$GLOBALS['mail'] = array();
ck( 'the next run drafts the rest', WPCPM_Semester_Report_Screen::autodraft_tick(), 2 );
ck( 'and tells of its own two alone', array( count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['subject'] ?? '' ), array( 1, '[WordPress Credits] Semester reports drafted: 2' ) );
$GLOBALS['mail'] = array();
ck( 'and then there is nothing due', WPCPM_Semester_Report_Screen::autodraft_tick(), 0 );
ck( 'and nobody is written to', $GLOBALS['mail'], array() );

// A run that was cut short, as by the server's time limit, had drafted and told nobody: the next one tells of those too.
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( array( 'institution' => $first_pair['institution'], 'cohort' => $first_pair['cohort'], 'in_progress' => 3 ), array( 'institution' => $second_pair['institution'], 'cohort' => $second_pair['cohort'], 'in_progress' => 0 ), array( 'institution' => $second_pair['institution'], 'cohort' => '2019-H1', 'in_progress' => 0 ), 'junk' ), false );
ck( 'a run with nothing due tells of the drafts a run before it did not get to tell', array( WPCPM_Semester_Report_Screen::autodraft_tick(), count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['subject'] ?? '' ), array( 0, 1, '[WordPress Credits] Semester reports drafted: 2' ) );
ck( 'with how many students were still in progress, on that line alone', array( substr_count( $GLOBALS['mail'][0]['body'] ?? '', 'still in progress' ), has( $GLOBALS['mail'][0]['body'] ?? '', 'January to June 2026, 3 students still in progress: http' ) ), array( 1, true ) );
ck( 'once: the list is empty after it', array( get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ), WPCPM_Semester_Report_Screen::autodraft_tick(), count( $GLOBALS['mail'] ) ), array( 'gone', 0, 1 ) );

// The mail server refuses the email: the drafts stay on the list, and the next run tells of them.
$of = static function ( $pair, $left = 0 ) { return array( 'institution' => $pair['institution'], 'cohort' => $pair['cohort'], 'in_progress' => $left ); };
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ), $of( $second_pair ), $of( $second_pair ) ), false );
$GLOBALS['mail']         = array();
$GLOBALS['mail_refused'] = true;
WPCPM_Semester_Report_Screen::autodraft_tick();
$GLOBALS['mail_refused'] = false;
ck( 'an email that could not be sent leaves the drafts on the list', count( (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() ) ), 3 );
WPCPM_Semester_Report_Screen::autodraft_tick();
ck( 'the next run tells of them, each once though it stood there twice, and empties the list', array( count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['subject'] ?? '', get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ) ), array( 1, '[WordPress Credits] Semester reports drafted: 2', 'gone' ) );

// A run that the server cuts short every night would never come to its end: what is left is told of first.
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ) ), false );
$GLOBALS['mail'] = array();
wp_delete_post( WPCPM_Semester_Report::find( $second_pair['institution'], $second_pair['cohort'] )->ID, true );
$kept = array( $GLOBALS['next_id'], $GLOBALS['modified'] );
WPCPM_Semester_Report_Screen::autodraft_tick();
// The recordings further down hold the numbers and the times of their own reports; all of these are deleted before them.
list( $GLOBALS['next_id'], $GLOBALS['modified'] ) = $kept;
ck( 'a draft left from a run before is told of first, by itself, and tonight\'s after it', array_map( static function ( $m ) { return $m['subject']; }, $GLOBALS['mail'] ), array_map( static function ( $pair ) { return '[WordPress Credits] Semester report drafted: Job University ' . (int) substr( $pair['institution'], -3 ); }, array( $first_pair, $second_pair ) ) );

// An email that stops every run (1.123.184): the drafting goes on, and everybody is told once an email goes again.
$third_pair = array_values( array_filter( WPCPM_Semester_Report::queue(), static function ( $one ) use ( $first_pair, $second_pair ) { return ! in_array( $one['institution'], array( $first_pair['institution'], $second_pair['institution'] ), true ); } ) )[0];
$no_draft   = static function ( $pair ) { wp_delete_post( WPCPM_Semester_Report::find( $pair['institution'], $pair['cohort'] )->ID, true ); };
$a_night    = static function () {
	// A day is longer than the hold of a run that was ended lasts.
	foreach ( array_keys( $GLOBALS['opts'] ) as $name ) { if ( 0 === strpos( $name, 'wpcpm_report_gen_' ) ) { unset( $GLOBALS['opts'][ $name ] ); } }
	try { return WPCPM_Semester_Report_Screen::autodraft_tick(); } catch ( Run_Cut_Short $cut ) { return 'cut short in the ' . $cut->getMessage(); }
};
$drafts_now = static function () use ( $second_pair, $third_pair ) { return array( null !== WPCPM_Semester_Report::find( $second_pair['institution'], $second_pair['cohort'] ), null !== WPCPM_Semester_Report::find( $third_pair['institution'], $third_pair['cohort'] ) ); };
$clean      = static function () use ( $kept ) {
	$GLOBALS['mail'] = array();
	list( $GLOBALS['next_id'], $GLOBALS['modified'] ) = $kept;
};
$clean();
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ) ), false );
$no_draft( $second_pair );
$GLOBALS['mail_stops'] = true;
$nights                = array( array( $a_night(), $drafts_now() ), array( $a_night(), $drafts_now() ) );
$no_draft( $third_pair );
$nights[] = array( $a_night(), $drafts_now() );
ck( 'an email that stops every run costs one night of drafting, and the nights after it draft as they should', $nights, array( array( 'cut short in the email', array( false, true ) ), array( 'cut short in the email', array( true, true ) ), array( 'cut short in the email', array( true, true ) ) ) );
$GLOBALS['mail_stops'] = false;
ck( 'once an email goes again, one tells of all of them, and the list is empty', array( $a_night(), count( $GLOBALS['mail'] ), $GLOBALS['mail'][0]['subject'] ?? '', get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ) ), array( 0, 1, '[WordPress Credits] Semester reports drafted: 3', 'gone' ) );

// The email stops one run, and from then on the server ends each one while it drafts: the list is still told of.
$clean();
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ) ), false );
$no_draft( $second_pair );
$GLOBALS['mail_stops'] = true;
$a_night();
$GLOBALS['mail_stops']     = false;
$GLOBALS['drafting_stops'] = true;
$nights                    = array( array( $a_night(), count( $GLOBALS['mail'] ) ), array( $a_night(), count( $GLOBALS['mail'] ) ) );
$GLOBALS['drafting_stops'] = false;
ck( 'a run that drafts first leaves the next one to tell first, so a server that ends them all while they draft keeps nobody waiting', $nights, array( array( 'cut short in the drafting', 0 ), array( 'cut short in the drafting', 1 ) ) );
$clean();
$a_night();
$clean();

// Two runs meet: a draft that the other one adds to the list while this one sends its email is told of too.
foreach ( array( 'sent' => false, 'refused' => true ) as $word => $refused ) {
	$clean();
	update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ) ), false );
	$GLOBALS['mail_refused'] = $refused;
	$GLOBALS['mail_meets']   = static function () use ( $of, $second_pair ) {
		$list   = (array) get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array() );
		$list[] = $of( $second_pair );
		update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, $list, false );
	};
	$a_night();
	$GLOBALS['mail_refused'] = false;
	$a_night();
	$met[ $word ] = array( array_map( static function ( $m ) { return $m['subject']; }, $GLOBALS['mail'] ), get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ) );
}
$one_of = static function ( $pair ) { return '[WordPress Credits] Semester report drafted: Job University ' . (int) substr( $pair['institution'], -3 ); };
ck( 'a draft that another run adds while the email is sent is told of too', $met, array( 'sent' => array( array( $one_of( $first_pair ), $one_of( $second_pair ) ), 'gone' ), 'refused' => array( array( '[WordPress Credits] Semester reports drafted: 2' ), 'gone' ) ) );
$clean();

// A name that holds a line break stays on its line.
$kept_name = $GLOBALS['inst_rows'][ $first_pair['institution'] ]['name'];
$GLOBALS['inst_rows'][ $first_pair['institution'] ]['name'] = "Job\r\nUniversity  Example";
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( $of( $first_pair ), $of( $second_pair ) ), false );
$GLOBALS['mail'] = array();
WPCPM_Semester_Report_Screen::autodraft_tick();
ck( 'an institution\'s name takes one line in the list', has( $GLOBALS['mail'][0]['body'] ?? '', "\nJob University Example, January to June 2026: http" ), true );
$GLOBALS['inst_rows'][ $first_pair['institution'] ]['name'] = $kept_name;

// A draft that was approved before anybody was told of it needs no check any more.
$told_post = WPCPM_Semester_Report::find( $first_pair['institution'], $first_pair['cohort'] );
update_post_meta( $told_post->ID, WPCPM_Semester_Report::META_STATE, 'approved' );
update_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, array( array( 'institution' => $first_pair['institution'], 'cohort' => $first_pair['cohort'], 'in_progress' => 0 ) ), false );
$GLOBALS['mail'] = array();
ck( 'a report approved in the meantime is not told of, and leaves the list', array( WPCPM_Semester_Report_Screen::autodraft_tick(), $GLOBALS['mail'], get_option( WPCPM_Semester_Report::OPT_DRAFTS_UNTOLD, 'gone' ) ), array( 0, array(), 'gone' ) );
update_post_meta( $told_post->ID, WPCPM_Semester_Report::META_STATE, 'draft' );

WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['fail_table'] = 'tblReports';
$GLOBALS['transients'] = array();
$GLOBALS['mail']       = array();
ck( 'a read that fails drafts nothing and stops nothing', WPCPM_Semester_Report_Screen::autodraft_tick(), 0 );
ck( 'each failure is a log line with the reason', array( WPCPM_Semester_Report::log_entries()[0]['event'], has( WPCPM_Semester_Report::log_entries()[0]['why'], 'tblReports' ) || '' !== WPCPM_Semester_Report::log_entries()[0]['why'] ), array( 'draft_failed', true ) );
// Twelve institutions were due, the cap attempted ten, and every one of the ten failed: this
// counts the whole log rather than entry 0 alone, which only a loop that kept going after the
// first failure could produce.
ck( 'and every attempted pair failed on its own, not the loop', count( array_filter( WPCPM_Semester_Report::log_entries(), static function ( $e ) { return 'draft_failed' === $e['event']; } ) ), WPCPM_Semester_Report_Screen::AUTODRAFT_PER_RUN );
ck( 'and no mail', $GLOBALS['mail'], array() );
$GLOBALS['fail_table'] = '';

$GLOBALS['settings_extra'] = array( 'report_autodraft' => false );
ck( 'switched off, the job does nothing', WPCPM_Semester_Report_Screen::autodraft_tick(), 0 );
$GLOBALS['settings_extra'] = array();

// Everything else works for a test institution (1.123.55): the job drafts its pair, mails the managers
// naming it, and the queue lists the draft; only the numbers the dashboards print leave it out.
WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['transients'] = array();
$GLOBALS['mail']       = array();
$GLOBALS['inst_rows']  = array( 'recTESTJOBUNIV001' => array( 'record_id' => 'recTESTJOBUNIV001', 'name' => 'TEST - Job University', 'stage' => 'Confirmed' ) );
$GLOBALS['index']      = array( 'recTESTJOBUNIV001' => array( 'read' => 1756000000, 'rows' => $finished ) );
$test_due              = array_values( array_filter( WPCPM_Semester_Report::due( gmdate( 'Y-m-d' ) ), static function ( $pair ) { return 'recTESTJOBUNIV001' === $pair['institution']; } ) );
ck( 'a test institution at Confirmed with finished students is due its semester report', count( $test_due ) >= 1, true );
ck( 'the job drafts it', WPCPM_Semester_Report_Screen::autodraft_tick(), 1 );
ck( 'the draft exists', WPCPM_Semester_Report::find( 'recTESTJOBUNIV001', $test_due[0]['cohort'] ) instanceof WP_Post, true );
$test_mails = array_values( array_filter( $GLOBALS['mail'], static function ( $m ) { return 'report-drafted' === $m['context'] && 'managers:report_notify' === $m['to']; } ) );
ck( 'one report-drafted mail goes to the managers, its subject naming the institution', array( count( $test_mails ), isset( $test_mails[0] ) && has( $test_mails[0]['subject'], 'TEST - Job University' ) ), array( 1, true ) );
ck( 'its body has the semester it was drafted for, and the draft\'s own address', array( has( $test_mails[0]['body'] ?? '', WPCPM_Cohort::label( $test_due[0]['cohort'] ) ), has( $test_mails[0]['body'] ?? '', 'wpcpm_report=' . $test_due[0]['cohort'] ) ), array( true, true ) );
ck( 'and the queue lists the draft', array_column( WPCPM_Semester_Report::queue(), 'institution' ), array( 'recTESTJOBUNIV001' ) );
WPCPM_Semester_Report::delete_all();
$GLOBALS['mail'] = array();

$GLOBALS['inst_rows']      = array( $A => array( 'record_id' => $A, 'name' => 'Uniwersytet Łexample', 'stage' => 'Confirmed' ), $B => array( 'record_id' => $B, 'name' => 'Universidad Beta', 'stage' => 'Confirmed' ) );
$GLOBALS['index']          = $saved_index;

echo "\n=== Approve and reopen ===\n";

WPCPM_Semester_Report::delete_all();
$GLOBALS['transients'] = array();
$GLOBALS['mail']       = array();
$GLOBALS['members']    = array( $E => array( new WP_User( 21, 'Rep One', 'administrator@example.test' ), new WP_User( 22, 'Rep Two', 'administrator@example.test' ) ) );
// E's fixture snapshot names released students, so approval has to spend a consent read
// and a Feedback read that fails is a refusal; an institution with nobody released would
// pass without reading, which is the early return consent_check() makes on purpose.
$ap_post = WPCPM_Semester_Report::generate( $E, $COHORT );

$GLOBALS['fail_table'] = 'tblFeedback';
$GLOBALS['transients'] = array();
ck( 'approval is refused while the students\' answers cannot be read', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $ap_post ) ), 'approve-failed' );
ck( 'and the report stays a draft', WPCPM_Semester_Report::state( get_post( $ap_post ) ), 'draft' );
ck( 'with nobody told', $GLOBALS['mail'], array() );
$GLOBALS['fail_table'] = '';
$GLOBALS['transients'] = array();

ck( 'approval approves', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $ap_post ) ), 'approved' );
ck( 'stamped with the manager', WPCPM_Semester_Report::approved_at( get_post( $ap_post ) )['by'], 3 );
ck( 'the institution\'s two accounts are told', array_map( static function ( $m ) { return $m['to'] . ':' . $m['context']; }, $GLOBALS['mail'] ), array( '21:report-approved', '22:report-approved' ) );
ck( 'in a subject that opens with the site\'s name in brackets', array_unique( array_column( $GLOBALS['mail'], 'subject' ) ), array( '[WordPress Credits] Your semester report is ready' ) );
ck( 'and the flash carries the count', $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ]['detail']['notified'], 2 );
ck( 'logged', WPCPM_Semester_Report::log_entries()[0]['event'], 'approved' );
ck( 'approving again is a refusal that names the state', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $ap_post ) ), 'is-approved' );

$GLOBALS['mail']    = array();
$GLOBALS['members'] = array();
ck( 'reopen reopens', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_REOPEN, array( 'report' => $ap_post ) ), 'reopened' );
ck( 'the stamp is gone', WPCPM_Semester_Report::approved_at( get_post( $ap_post ) ), array() );
ck( 'and nobody is mailed for a reopen', $GLOBALS['mail'], array() );
// Reopening a draft is nothing to do, and used to be a second `reopened` line in a log capped
// at LOG_MAX that is the only record of who did what to a report: `set_state()` refuses only a
// value that is neither draft nor approved, so on a draft it returned true and the entry was
// written anyway. A stale editor page or a double submit is all it takes, and the sibling
// button has refused its own second press since it shipped (deep check FADMN-4).
$log_before = count( WPCPM_Semester_Report::log_entries() );
ck( 'reopening a draft is a refusal that names the state', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_REOPEN, array( 'report' => $ap_post ) ), 'not-approved' );
ck( 'and writes no second line into the log', count( WPCPM_Semester_Report::log_entries() ), $log_before );
ck( 'the refusal has words of its own', isset( WPCPM_Semester_Report_Screen::messages()['not-approved'] ), true );
ck( 'approving with no institution account says so in the count', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $ap_post ) ) . ':' . $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ]['detail']['notified'], 'approved:0' );
$ap_screen = screen_html( $E, $COHORT );
ck( 'and the page tells the manager to send the PDF by hand', has( $ap_screen, 'by hand' ), true );

echo "\n=== What the institution sees ===\n";

// B with a roster of its own: one finished semester to approve, one older one left a draft.
WPCPM_Semester_Report::delete_all();
$GLOBALS['transients'] = array();
$GLOBALS['flash']      = array();
$GLOBALS['index'][ $B ]['rows'] = array_merge( $finished, array(
	array( 'record_id' => 'recS0000000000007', 'email' => 'g@example.test', 'status' => 'Graduate', 'start' => '2025-09-10', 'end' => '2025-12-20' ),
) );
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$m_approved = WPCPM_Semester_Report::generate( $B, '2026-H1' );
$m_draft    = WPCPM_Semester_Report::generate( $B, '2025-H2' );
WPCPM_Semester_Report::approve( get_post( $m_approved ), 3 );

$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $B;
$GLOBALS['uid']    = 21;
$member_card = screen_html( $B, '' );
ck( 'the approved semester is listed', has( $member_card, 'January to June 2026' ), true );
ck( 'with a View link and a PDF link', has( $member_card, '>View<' ) && has( $member_card, '>Download PDF<' ), true );
ck( 'the draft is a sentence, not a report', has( $member_card, 'July to December 2025 is being prepared' ), true );
ck( 'no form at all for a member', has( $member_card, '<form' ), false );
foreach ( array( 'ACTION_GENERATE', 'ACTION_SAVE', 'ACTION_APPROVE', 'ACTION_REOPEN', 'ACTION_DRAFT', 'ACTION_REFRESH_CONSENT' ) as $constant ) {
	ck( 'and no ' . $constant . ' field', has( $member_card, constant( 'WPCPM_Semester_Report_Screen::' . $constant ) ), false );
}
ck( 'no textarea either', has( $member_card, '<textarea' ), false );

$member_reading = screen_html( $B, '2026-H1' );
ck( 'the approved report opens read-only', has( $member_reading, 'Participation' ) && ! has( $member_reading, '<form' ), true );
ck( 'with the PDF button and no editor', has( $member_reading, '>Download PDF<' ) && ! has( $member_reading, '<textarea' ), true );
$member_asks_draft = screen_html( $B, '2025-H2' );
ck( 'asking for the draft by address lands on the list', has( $member_asks_draft, 'is being prepared' ) && ! has( $member_asks_draft, 'Participation' ), true );

$GLOBALS['acting'] = $A;
$other_card = screen_html( $A, '' );
ck( 'another institution sees its own empty card', has( $other_card, 'No semester report has been published' ), true );
ck( 'and nothing of B', has( $other_card, 'January to June 2026' ), false );

echo "\n=== What the manager sees ===\n";

$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;
$draft_editor = screen_html( $B, '2025-H2' );
ck( 'a draft offers Approve and not Reopen', has( $draft_editor, 'value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '"' ) && ! has( $draft_editor, 'value="' . WPCPM_Semester_Report_Screen::ACTION_REOPEN . '"' ), true );
ck( 'and the editing form', has( $draft_editor, '<textarea' ), true );
ck( 'and says who drafted it', has( $draft_editor, 'Drafted by an Administrator' ), true );
ck( 'the state word of a draft is Draft', has( $draft_editor, '<span class="wpcpm-status">Draft</span>' ), true );
$approved_editor = screen_html( $B, '2026-H1' );
ck( 'an approved report offers Reopen and not Approve', has( $approved_editor, 'value="' . WPCPM_Semester_Report_Screen::ACTION_REOPEN . '"' ) && ! has( $approved_editor, 'value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '"' ), true );
ck( 'and no editing form', has( $approved_editor, '<textarea' ), false );
ck( 'and says who approved it', has( $approved_editor, 'Approved on' ) && has( $approved_editor, 'Person 3' ), true );
ck( 'the state word is Approved', has( $approved_editor, '>Approved<' ), true );
ob_start();
WPCPM_Semester_Report_Screen::render_draft_form( $B, '2024-H2' );
$draft_form = ob_get_clean();
ck( 'the Draft now form posts the action with the two IDs', has( $draft_form, 'value="' . WPCPM_Semester_Report_Screen::ACTION_DRAFT . '"' ) && has( $draft_form, 'name="institution" value="' . $B . '"' ) && has( $draft_form, 'name="cohort" value="2024-H2"' ), true );
ck( 'guarded against a double press', has( $draft_form, 'data-wpcpm-once' ), true );
ck( 'without a fourth argument it carries no return field', has( $draft_form, 'wpcpm_return' ), false );

// Drawn with the dashboard return (final review, Important 2): a refusal has to come back to
// the Administrator Dashboard, which needs both hidden fields WPCPM_Return::field() prints.
ob_start();
WPCPM_Semester_Report_Screen::render_draft_form( $B, '2026-H1', '', WPCPM_Return::DASHBOARD );
$draft_form_dashboard = ob_get_clean();
ck( 'given the dashboard return, Draft now carries both of WPCPM_Return\'s hidden fields', has( $draft_form_dashboard, 'name="wpcpm_return" value="dashboard"' ) && has( $draft_form_dashboard, 'name="wpcpm_return_to" value="reports"' ), true );

// UI shared parts, Task 14: drawn for the Administrator Dashboard while its switch is on, Draft now is the Semester
// reports card's quiet row action (design 2.1, 2.7): the same form, posting the same fields to the same address,
// with no class of today's on it, its nonce through the parts' helper (no id, so two due rows repeat none), and
// its one button the quiet button, naming the institution and the semester for a screen reader, since every due
// row's button says Draft now. Off, with the switch on but no surface named, on a wp-admin tab, and wherever it is
// drawn without the dashboard return, today's form, byte for byte.
if ( ! class_exists( 'WPCPM_UI', false ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
}
$df_draw = static function ( $return ) use ( $B ) {
	ob_start();
	WPCPM_Semester_Report_Screen::render_draft_form( $B, '2026-H1', '', $return );
	return (string) ob_get_clean();
};
$df_off       = $df_draw( WPCPM_Return::DASHBOARD );
$df_off_wpadm = $df_draw( '' );
WPCPM_UI::set_live( array( 'administrator' ) );
$df_unnamed = $df_draw( WPCPM_Return::DASHBOARD );
WPCPM_UI::enter( 'wpcpm-institutions/reports' );
$df_tab       = $df_draw( WPCPM_Return::DASHBOARD );
$df_tab_wpadm = $df_draw( '' );
WPCPM_UI::leave();
WPCPM_UI::enter( 'administrator' );
$df_on       = $df_draw( WPCPM_Return::DASHBOARD );
parts_inventory_add( $df_on );
$df_on_wpadm = $df_draw( '' );
WPCPM_UI::leave();
WPCPM_UI::set_live( null );
// The digests are of the form as it was drawn at 4425185d, before Task 14: these same calls run on that commit's code.
ck( 'off, with the switch on but no surface named, on a wp-admin tab, and without the dashboard return, the Draft now form is the one drawn before Task 14, byte for byte', array(
	$df_unnamed === $df_off,
	$df_tab === $df_off,
	$df_tab_wpadm === $df_off_wpadm,
	$df_on_wpadm === $df_off_wpadm,
	md5( $df_off ),
	md5( $df_off_wpadm ),
), array( true, true, true, true, '9d8aee71dc843f2d8f84061cd438225a', '6f34c4bc78f3ded151d3de6e28b7da03' ) );
// What a form posts: its address, its method, its guards, and its hidden fields in order. The suite's
// wp_nonce_field() prints no referer, which WordPress's does by default: the parts' nonce prints it, as core would.
$df_posted = static function ( $html ) {
	preg_match( '#<form ([^>]*)>#', $html, $form );
	preg_match_all( '#<input type="hidden" name="([^"]*)" value="([^"]*)"#', $html, $hidden, PREG_SET_ORDER );
	$pairs = array();
	foreach ( $hidden as $h ) {
		if ( '_wp_http_referer' !== $h[1] ) {
			$pairs[] = $h[1] . '=' . $h[2];
		}
	}
	preg_match( '#method="([^"]*)" action="([^"]*)"#', $form[1] ?? '', $where );
	return array( $where[1] ?? '', $where[2] ?? '', false !== strpos( $form[1] ?? '', 'data-wpcpm-once' ), preg_match( '#data-wpcpm-busy="([^"]*)"#', $form[1] ?? '', $busy ) ? $busy[1] : '', $pairs );
};
ck( 'on, Draft now posts exactly what today\'s form posts: the same address and method, the double-press guard and its busy words, the hidden fields in order, the nonce keyed as today and the way back to the card', array(
	$df_posted( $df_on ),
	$df_posted( $df_off )[4],
), array(
	$df_posted( $df_off ),
	array( '_wpnonce=nonce-' . WPCPM_Semester_Report_Screen::ACTION_DRAFT, 'action=' . WPCPM_Semester_Report_Screen::ACTION_DRAFT, 'institution=' . $B, 'cohort=2026-H1', 'wpcpm_return=dashboard', 'wpcpm_return_to=reports' ),
) );
ck( 'on, its one button is the quiet row action "Draft now", naming the institution and the semester for a screen reader; the form carries no class of today\'s, the nonce no id, and nothing of today\'s button is left', array(
	has( $df_on, '<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Draft now<span class="screen-reader-text"> Universidad Beta, ' . WPCPM_Cohort::label( '2026-H1' ) . '</span></button></form>' ),
	1 === preg_match( '#^<form method="post" action="[^"]*" data-wpcpm-once data-wpcpm-busy="[^"]*">#', $df_on ),
	strpos( $df_on, 'wpcpm-report-card__generate' ),
	strpos( $df_on, 'id=' ),
	strpos( $df_on, 'class="button' ),
	substr_count( $df_on, '<button' ),
	substr_count( $df_on, '_wp_http_referer' ),
), array( true, true, false, false, false, 1, 1 ) );

echo "\n=== Printing ===\n";

$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $B;
$_POST = array();
$_GET  = array( 'report' => $m_draft );
$draft_print = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );
$_GET  = array( 'report' => 999999 );
$ghost_print = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );
ck( 'a member printing a draft reads exactly as a ghost', $draft_print === $ghost_print && '' !== $draft_print, true );
$_GET = array( 'report' => $m_approved );
$approved_print = run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT );
ck( 'and prints the approved one', has( $approved_print, '<!DOCTYPE html>' ) || has( $approved_print, '<html' ), true );
// Task 28, closing item: a report is stored private, and WordPress puts "Private: " before such a post's title; the
// report a school reads, prints and downloads carries its own title alone, on the page and in the printed <title>.
$t28_report = get_post( $m_approved );
ck( 'the stand-in titles a private report as WordPress does, "Private: " first', array( $t28_report->post_status, 0 === strpos( get_the_title( $t28_report ), 'Private: ' ) ), array( 'private', true ) );
ck( 'the printed report\'s <title> and its heading, and the document on the page, are the report\'s own title', array(
	has( $approved_print, '<title>' . esc_html( $t28_report->post_title ) . '</title>' ),
	has( $approved_print, 'Private:' ),
	has( WPCPM_Semester_Report_Screen::render_document( $t28_report, false, 'h2' ), '<h2 class="wpcpm-report-doc__title">' . esc_html( $t28_report->post_title ) . '</h2>' ),
	has( WPCPM_Semester_Report_Screen::render_document( $t28_report, false ), 'Private:' ),
), array( true, false, true, false ) );
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$_GET = array( 'report' => $m_draft );
ck( 'a manager prints a draft', has( run_handler( WPCPM_Semester_Report_Screen::ACTION_PRINT ), '<html' ), true );
$_GET = array();

echo "\n=== The Draft now picker ===\n";

$GLOBALS['manage']    = true;
$GLOBALS['acting']    = '';
$GLOBALS['inst_rows'] = array(
	$A => array( 'record_id' => $A, 'name' => 'Uniwersytet Łexample', 'stage' => 'Confirmed' ),
	$B => array( 'record_id' => $B, 'name' => 'Universidad Beta', 'stage' => 'Confirmed' ),
	$C => array( 'record_id' => $C, 'name' => 'Instituto Chunk', 'stage' => 'Interested' ),
);
$GLOBALS['index'][ $A ]['rows'] = $finished;
$GLOBALS['index'][ $B ]['rows'] = $finished;
$GLOBALS['index'][ $C ]['rows'] = $finished;

ob_start();
WPCPM_Semester_Report_Screen::render_draft_picker();
$picker = ob_get_clean();

ck( 'the picker posts Draft now', has( $picker, 'value="' . WPCPM_Semester_Report_Screen::ACTION_DRAFT . '"' ), true );
ck( 'the institution options list the two active institutions with a roster', has( $picker, 'value="' . $A . '"' ) && has( $picker, 'value="' . $B . '"' ), true );
ck( 'and not the one outside the active stages', has( $picker, 'value="' . $C . '"' ), false );
ck( 'the cohort options include the finished semester, the current one and the one before', has( $picker, 'value="2026-H1"' ) && has( $picker, 'value="' . WPCPM_Cohort::current() . '"' ) && has( $picker, 'value="' . WPCPM_Cohort::previous( WPCPM_Cohort::current() ) . '"' ), true );

// The institution is the one field for a long list, as the Email log's filter by email is: labeled,
// taking typing and narrowing, the plain select still what the form sends without the script.
preg_match( '#<select name="institution" id="wpcpm-draft-institution" autocomplete="off">(.*?)</select>#s', $picker, $institution_select );
ck( 'the institution is chosen in one labeled field that takes typing, wrapped for the wp-admin field rules, the script enqueued', array(
	has( $picker, '<div class="wpcpm-admin-combo"><label for="wpcpm-draft-institution" id="wpcpm-draft-institution-label">Institution</label> <select name="institution" id="wpcpm-draft-institution" autocomplete="off">' ),
	has( $picker, '<input type="text" id="wpcpm-draft-institution-input" class="wpcpm-dashboard__switcher-input" role="combobox"' ),
	has( $picker, '<ul id="wpcpm-draft-institution-list" class="wpcpm-dashboard__switcher-list" role="listbox" aria-labelledby="wpcpm-draft-institution-label" hidden></ul>' ),
	in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['enqueued_scripts'], true ),
), array( true, true, true, true ) );
ck( 'over the same options as before: the two active institutions with a roster, by name, nothing chosen', $institution_select[1] ?? null, '<option value="' . $B . '">Universidad Beta</option><option value="' . $A . '">Uniwersytet Łexample</option>' );
// The trial (Scan release 2): the label sits above its select as Institution sits above its field, in the same
// wrapper. Left a flex item of its own, it hung beside the select at the bottom of the row.
ck( 'and the semester, under its label (Scan release 2, INS-04) in a wrapper like the institution\'s, and Draft now follow it in the same form', has( $picker, '</div> </div><div class="wpcpm-admin-combo"><label for="wpcpm-draft-cohort">Semester</label> <select id="wpcpm-draft-cohort" name="cohort">' ) && 1 === preg_match( '#</select></div><button type="submit" class="button">Draft now</button></form>#', $picker ), true );

// A test institution is offered where a real one is, its entry reading "(Test)" after its name, in the
// same place by name (Task 3): the picker takes text only.
$T = 'recTESTINSTITUT01';
$GLOBALS['inst_rows'][ $T ]     = array( 'record_id' => $T, 'name' => 'TEST - Example Institution', 'stage' => 'Confirmed' );
$GLOBALS['index'][ $T ]         = array( 'read' => 0, 'rows' => $finished );
ob_start();
WPCPM_Semester_Report_Screen::render_draft_picker();
$picker_test = ob_get_clean();
preg_match( '#<select name="institution" id="wpcpm-draft-institution" autocomplete="off">(.*?)</select>#s', $picker_test, $test_select );
ck( 'Draft any semester: the test institution reads "(Test)" in its place by name, the real ones as before', $test_select[1] ?? null, '<option value="' . $T . '">TEST - Example Institution (Test)</option><option value="' . $B . '">Universidad Beta</option><option value="' . $A . '">Uniwersytet Łexample</option>' );
unset( $GLOBALS['inst_rows'][ $T ], $GLOBALS['index'][ $T ] );

$GLOBALS['index'][ $B ]['rows'] = array();
ob_start();
WPCPM_Semester_Report_Screen::render_draft_picker();
$picker_empty_b = ob_get_clean();
ck( 'an institution with no roster rows drops out of the picker', has( $picker_empty_b, 'value="' . $B . '"' ), false );
$GLOBALS['index'][ $B ]['rows'] = $finished;

ck( 'a semester with none of the institution\'s rows is refused with no-rows', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $A, 'cohort' => '2024-H2' ) ), 'no-rows' );
ck( 'and creates no post', WPCPM_Semester_Report::find( $A, '2024-H2' ), null );

$GLOBALS['decisions'] = array();
ck( 'a well-formed record the index never held is refused', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => 'recZZZZZZZZZZZZZZ', 'cohort' => '2026-H1' ) ), 'refused' );
ck( 'and the policy was never asked about it', $GLOBALS['decisions'], array() );

$GLOBALS['index'] = $saved_index;

echo "\n=== handle_generate() drafts, logs and meters like Draft now ===\n";

// Decision 1's second drafting route: the dashboard button a manager already had, now held to
// the same account as Draft now (final review, Important 3).
WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_LOG ]             = array();
$GLOBALS['transients']          = array();
$GLOBALS['manage']              = true;
$GLOBALS['acting']              = $A;
$GLOBALS['uid']                 = 3;
$GLOBALS['ceiling']             = array();
$GLOBALS['index'][ $A ]['rows'] = $finished;

ck( 'the dashboard button generates', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => '2026-H1' ) ), 'generated' );
ck( 'and is logged as a draft, to the manager who pressed it', array( WPCPM_Semester_Report::log_entries()[0]['event'], WPCPM_Semester_Report::log_entries()[0]['actor'] ), array( 'drafted', 3 ) );

$GLOBALS['ceiling'] = array( 'report-draft:3' => WPCPM_Semester_Report_Screen::DRAFTS_PER_DAY );
ck( 'and the same daily ceiling as Draft now refuses it too', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => '2025-H2' ) ), 'draft-refused' );
ck( 'writing nothing', WPCPM_Semester_Report::find( $A, '2025-H2' ), null );
$GLOBALS['ceiling'] = array();

echo "\n=== A report outlives its roster rows ===\n";

// A sync can re-date or remove a roster row long after a report was drafted and mailed to
// the institution: the report is a document, not a live view of the roster, and neither the
// manager's index nor the institution's own card may lose it because the row that produced
// it moved (final review, item 4).
WPCPM_Semester_Report::delete_all();
$GLOBALS['transients'] = array();
$GLOBALS['flash']      = array();
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['index'][ $B ]['rows'] = $finished;
$outlives_post = WPCPM_Semester_Report::generate( $B, '2026-H1' );
WPCPM_Semester_Report::approve( get_post( $outlives_post ), 3 );

// The roster now knows only a semester the report was never about.
$GLOBALS['index'][ $B ]['rows'] = array(
	array( 'record_id' => 'recS0000000000007', 'email' => 'g@example.test', 'status' => 'Graduate', 'start' => '2025-09-10', 'end' => '2025-12-20' ),
);

ck( 'reports_of() still has the cohort a re-dated roster no longer offers', array_key_exists( '2026-H1', WPCPM_Semester_Report::reports_of( $B ) ), true );

$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $B;
$member_outlives   = screen_html( $B, '' );
ck( 'a member still sees the semester the roster no longer lists', has( $member_outlives, 'January to June 2026' ), true );
ck( 'with its Download PDF link', has( $member_outlives, '>Download PDF<' ), true );

$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$manager_outlives  = screen_html( $B, '' );
ck( 'a manager still sees it too', has( $manager_outlives, 'January to June 2026' ), true );
ck( 'with an Open link', has( $manager_outlives, '>Open<' ), true );

ck( 'a malformed institution has no reports to lose', WPCPM_Semester_Report::reports_of( 'not-a-record' ), array() );

// The same re-dated roster still has a 2025-H2 row, which doubles as the fixture item 7
// needs: a draft in a semester a member can reach by address.
$draft_post = WPCPM_Semester_Report::generate( $B, '2025-H2' );

$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $B;
// The card is the Semester reports view's block on the parts and folds no more (Task 23): what the address asks for is
// what the view shows, the list for a draft a member may not read.
$asked_card        = screen_html( $B, '2025-H2' );
ck( 'a member asking for a draft by address is shown the list, the draft a sentence on it', array( has( $asked_card, 'is being prepared' ), has( $asked_card, '<textarea' ) ), array( true, false ) );

$GLOBALS['index'] = $saved_index;

echo "\n=== The project link labels, merged across every track ===\n";

// A project link is printed under the label the student's own form gave the field, looked up in
// one flat map that `link_labels()` builds by merging every track's form. A track left out of
// that merge takes its track-only fields with it, and their links print under the raw Airtable
// column name instead of under the question that was asked - a quiet failure, which is what the
// method's own docblock says about it. Nothing in bin/ referenced `link_labels()` at all until
// this check, which is how the list of tracks inside it stayed a literal long enough to go stale.
//
// Asserted as a set relation against `WPCPM_Program`, the shape the Administrator Dashboard's
// track tiles use: the next track fails here rather than going missing in silence.
$want_labels = array();
foreach ( array_keys( WPCPM_Program::labels() ) as $status ) {
	foreach ( WPCPM_Student_Report_Form::fields( WPCPM_Program::track( $status ) ) as $field => $spec ) {
		if ( isset( $spec['label'] ) && '' !== $spec['label'] ) {
			$want_labels[ $field ] = (string) $spec['label'];
		}
	}
}

$have_labels = WPCPM_Semester_Report::link_labels();

ck( 'every track the program map can answer contributes its labels', array_values( array_diff( array_keys( $want_labels ), array_keys( $have_labels ) ) ), array() );

// The fields one track's form carries and no other's, named from the forms rather than written
// down here: they are the evidence the merge visited a track past the first, and the reason a
// missing track is worth failing over at all. A track whose form adds no question of its own
// to the 150-hour set adds nothing here, and that is not a fault of the merge.
$track_only = array();
foreach ( array_keys( WPCPM_Program::labels() ) as $status ) {
	$track = WPCPM_Program::track( $status );
	$other = array();
	foreach ( array_keys( WPCPM_Program::labels() ) as $peer ) {
		if ( WPCPM_Program::track( $peer ) !== $track ) {
			$other = array_merge( $other, array_keys( WPCPM_Student_Report_Form::fields( WPCPM_Program::track( $peer ) ) ) );
		}
	}
	$track_only = array_merge( $track_only, array_diff( array_keys( WPCPM_Student_Report_Form::fields( $track ) ), $other ) );
}

ck( 'at least one field belongs to a single track, or the check above proves nothing', count( $track_only ) > 0, true );
ck( 'and every one of those is in the merge', array_values( array_diff( $track_only, array_keys( $have_labels ) ) ), array() );

echo "\n=== What the base holds is what the report keeps ===\n";

// The snapshot is the base's words byte for byte, and the title carries the institution's name:
// both go through post meta and `wp_insert_post()`, which unslash what they are handed, so a
// backslash the base holds survives only a slashed write. So does a translation, through the
// model's own save, a regeneration over the stored report and a consent re-read, and a
// regeneration drops a translation whose quote reads back changed.
$F       = 'recINSTF000000006';
$f_name  = 'Instituto "Norte" C:\campus, two \\\\ in a row';
$f_says  = 'Built in C:\drafts\wp, two in a row \\\\ again, and a "quoted" line.';
$f_typed = 'Translated in C:\drafts\es, two more \\\\ of them, and "comillas".';

$GLOBALS['manage']          = true;
$GLOBALS['acting']          = '';
$GLOBALS['uid']             = 3;
$GLOBALS['transients']      = array();
$GLOBALS['fail_table']      = '';
$GLOBALS['inst_rows'][ $F ] = array( 'record_id' => $F, 'name' => $f_name, 'stage' => 'Confirmed' );
$GLOBALS['index'][ $F ]     = array(
	'read' => 1756900006,
	'rows' => array(
		'recSTUF0000000001' => row( 'recSTUF0000000001', 'Zofia Slash', 'In Sensei', '2026-02-01', array( 'institution' => $F, 'user_id' => 61 ) ),
	),
);
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBF0000000001', 'zofia.slash@example.test', 'Zofia Slash', array( $F ), 'Yes, with my name', 'Yes, with my name', $f_says );

$f_post  = WPCPM_Semester_Report::generate( $F, $COHORT );
$f_quote = report_id_of( 'zofia.slash@example.test' );

/** The fixture student's quote as the stored snapshot holds it, or null. */
function f_said( $post_id, $quote ) {
	$entry = entry_by_id( WPCPM_Semester_Report::snapshot( get_post( $post_id ) )['quotes'], $quote );
	return is_array( $entry ) ? $entry['text'] : null;
}

/** The fixture quote's stored translation, or null. */
function f_translated( $post_id, $quote ) {
	$choices = WPCPM_Semester_Report::choices( get_post( $post_id ) );
	return isset( $choices[ $quote ]['translation'] ) ? $choices[ $quote ]['translation'] : null;
}

ck( 'a new report is written', is_int( $f_post ) && $f_post > 0, true );
ck( 'it keeps the student\'s words exactly as the base holds them', f_said( $f_post, $f_quote ), $f_says );
ck( 'and is titled with the institution\'s name exactly', has( get_post( $f_post )->post_title, $f_name ), true );

WPCPM_Semester_Report::save(
	get_post( $f_post ),
	array( 'overview' => array( 'text' => $f_typed ) ),
	array( $f_quote => array( 'include' => true, 'translation' => $f_typed, 'show_name' => true ) )
);

ck( 'the model\'s own save keeps a narrative exactly', WPCPM_Semester_Report::narratives( get_post( $f_post ) )['overview']['text'], $f_typed );
ck( 'and a translation', f_translated( $f_post, $f_quote ), $f_typed );
ck( 'and the plain-text body', has( get_post( $f_post )->post_content, $f_typed ), true );

$GLOBALS['transients'] = array();
WPCPM_Semester_Report::generate( $F, $COHORT );

ck( 'a regeneration over it keeps the student\'s words', f_said( $f_post, $f_quote ), $f_says );
ck( 'and the translation of words that did not change', f_translated( $f_post, $f_quote ), $f_typed );
ck( 'and the title', has( get_post( $f_post )->post_title, $f_name ), true );

$GLOBALS['transients'] = array();
WPCPM_Semester_Report::refresh_consent( get_post( $f_post ) );

ck( 'a consent re-read keeps the student\'s words', f_said( $f_post, $f_quote ), $f_says );
ck( 'and the translation', f_translated( $f_post, $f_quote ), $f_typed );

// A new report's sections hold the default narratives, and a translation of one may hold a
// backslash: the sections keep it as the plain-text body beside them does.
$G                          = 'recINSTG000000007';
$g_default                  = WPCPM_Semester_Report::sections()['overview']['default'];
$g_translated               = 'Programa C:\drafts, two \\\\ in a row, "traducido".';
$GLOBALS['translations']    = array( $g_default => $g_translated );
$GLOBALS['transients']      = array();
$GLOBALS['inst_rows'][ $G ] = array( 'record_id' => $G, 'name' => 'Instituto Gamma', 'stage' => 'Confirmed' );
$GLOBALS['index'][ $G ]     = array(
	'read' => 1756900007,
	'rows' => array(
		'recSTUG0000000001' => row( 'recSTUG0000000001', 'Gil Gamma', 'In Sensei', '2026-02-01', array( 'institution' => $G, 'user_id' => 71 ) ),
	),
);
$g_post                  = WPCPM_Semester_Report::generate( $G, $COHORT );
$GLOBALS['translations'] = array();

ck( 'a new report\'s default narrative keeps a translation\'s backslashes', is_int( $g_post ) ? WPCPM_Semester_Report::narratives( get_post( $g_post ) )['overview']['text'] : null, $g_translated );
ck( 'as its plain-text body does', is_int( $g_post ) && has( get_post( $g_post )->post_content, $g_translated ), true );

echo "\n=== An administrator's press returns to the institution they were viewing ===\n";

// The switcher is what puts an administrator on an institution's page, and the page they are
// sent back to after a press has to carry it again: without it `resolve_institution()` falls
// through to the first institution with a member, and the next press lands on a school nobody
// chose. The institution is the one the press acted on - the report's own, or the one the
// handler resolved - and never the posted switcher, which these presses post as another school.

/**
 * Where a press left to, after posting `$post` with `$get` on the query string.
 *
 * @param string $action The `admin_post_` action name.
 * @param array  $post   What the form posts.
 * @param array  $get    What the address carries.
 * @return string The redirect, or '' when the handler did not leave.
 */
function leaves_to( $action, array $post, array $get = array() ) {
	$post             = as_read( $action, $post );
	$GLOBALS['flash'] = array();
	// A press with the script on, as `flash_status_after()` makes it.
	$_POST            = $post + array( WPCPM_Request::CONFIRMED => '1' );
	$_GET             = $get;

	run_handler( $action );

	return (string) $GLOBALS['redirect'];
}

/** Whether an address sends the reader to this institution through the switcher. */
function views( $url, $record ) {
	return has( $url, WPCPM_Institution_Roster::ARG_VIEW . '=' . $record );
}

/**
 * The address a press leaves to when it is to open a semester's report, or, with no semester,
 * the report card on the dashboard; with the institution when the reader is to come back to one.
 *
 * @param string $cohort Cohort key the address opens, or ''.
 * @param string $record Institutions record ID the address names, or ''.
 * @return string
 */
function report_address( $cohort = '', $record = '' ) {
	// The Semester reports view, which holds the card (Task 9).
	$url = 'https://example.test/institution-dashboard/?wpcpm_view=reports';

	if ( '' !== $cohort ) {
		$url .= '&' . WPCPM_Semester_Report_Screen::ARG . '=' . $cohort;
	}

	if ( '' !== $record ) {
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . WPCPM_Institution_Roster::ARG_VIEW . '=' . $record;
	}

	return $url . '#wpcpm-report';
}


/** The status the last press flashed. */
function said_last() {
	$got = isset( $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] ) ? $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] : array();

	return is_array( $got ) && isset( $got['status'] ) ? (string) $got['status'] : '';
}

WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_LOG ]             = array();
$GLOBALS['transients']      = array();
$GLOBALS['ceiling']         = array();
$GLOBALS['mail']            = array();
$GLOBALS['restored']        = array();
$GLOBALS['manage']          = true;
$GLOBALS['uid']             = 3;
$GLOBALS['index'][ $A ]     = array( 'read' => 1756000000, 'rows' => $finished );
$GLOBALS['index'][ $B ]     = array( 'read' => 1756000000, 'rows' => $finished );

// The dashboard's own generate button. Its handler resolves the institution the way the page
// did (the stand-in answers with `$GLOBALS['acting']`), and the posted switcher says another.
$GLOBALS['acting'] = $A;
$other_view        = array( WPCPM_Institution_Roster::ARG_VIEW => $B );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => $COHORT ) + $other_view, $other_view );
ck( 'generating: the report is written for the institution the handler resolved', WPCPM_Semester_Report::find( $A, $COHORT ) instanceof WP_Post, true );
ck( 'an administrator comes back to that institution', views( $went, $A ), true );
ck( 'and never to the one the posted switcher named', has( $went, $B ), false );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => $COHORT ) + $other_view, $other_view );
ck( 'generating again says the report is there', said_last(), 'already-generated' );
ck( 'and still comes back to that institution', views( $went, $A ) && ! has( $went, $B ), true );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => 'none' ) + $other_view, $other_view );
ck( 'a refusal of the semester says so', said_last(), 'bad-cohort' );
ck( 'and comes back to that institution as well', views( $went, $A ) && ! has( $went, $B ), true );

// Two reports, A's and B's, and an administrator pressing on A's with B's switcher posted along.
$GLOBALS['acting'] = '';
$a_post            = WPCPM_Semester_Report::find( $A, $COHORT );
$b_post            = get_post( WPCPM_Semester_Report::generate( $B, $COHORT ) );

ck( 'the two reports are two posts', $a_post instanceof WP_Post && $b_post instanceof WP_Post && $a_post->ID !== $b_post->ID, true );

$editor = screen_html( $A, $COHORT );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'] + $other_view, $other_view );
ck( 'saving says it saved', said_last(), 'saved' );
ck( 'and an administrator comes back to the report\'s own institution', views( $went, $A ), true );
ck( 'never to the one the posted switcher named', has( $went, $B ), false );
ck( 'on the semester they were reading', has( $went, 'wpcpm_report=' . $COHORT ), true );

// The same copy of the form again is stale: the refusal comes back to the same place.
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'] + $other_view, $other_view );
ck( 'a stale save is refused', said_last(), 'stale' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );

$editor = screen_html( $A, $COHORT );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT ) )['fields'] + $other_view, $other_view );
ck( 'checking the students\' answers again says so', said_last(), 'consent-refreshed' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );

// The Approve form as the old branch drew it (`t18_as_task_18()`): these presses are about where a press leaves to, and
// the editor's own Approve, which saves first, is held in the section "Scan release 2" at the end.
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( t18_as_task_18( $editor ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
ck( 'approving says so', said_last(), 'approved' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( t18_as_task_18( $editor ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
ck( 'approving twice is refused', said_last(), 'is-approved' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );

$editor = screen_html( $A, $COHORT );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_REOPEN, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_REOPEN ) )['fields'] + $other_view, $other_view );
ck( 'reopening says the report is a draft again', said_last(), 'reopened' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ), true );
ck( 'never to the one the posted switcher named', has( $went, $B ), false );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_REOPEN, array( 'report' => $a_post->ID ) + $other_view, $other_view );
ck( 'reopening a draft is refused', said_last(), 'not-approved' );
ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );

// A restore names a revision; the report, and so the institution, is the revision's parent.
$rev_of_a = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $a_post->ID ) );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $rev_of_a ) + $other_view, $other_view );
ck( 'putting a version back says so', said_last(), 'restored' );
ck( 'and comes back to the institution the revision\'s report belongs to', views( $went, $A ), true );
ck( 'never to the one the posted switcher named', has( $went, $B ), false );

// The two presses that already carried the argument, held to the same account.
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_ASK, array( 'report' => $a_post->ID ) + $other_view, $other_view );
ck( 'asking the students leaves a message', '' !== said_last(), true );
ck( 'and comes back to the report\'s own institution, as it always did', views( $went, $A ) && ! has( $went, $B ), true );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $A, 'cohort' => $COHORT ) + $other_view, $other_view );
ck( 'drafting an existing semester says the report is there', said_last(), 'draft-exists' );
ck( 'and comes back to the institution the form named', views( $went, $A ) && ! has( $went, $B ), true );

// Somebody the policy lets in who does not hold the capability gets the address as it was: no
// argument, so nothing about where they go depends on a value they posted. Compared whole, so a
// change to where a reader lands cannot pass for "no switcher". (The policy stand-in reads any
// non-empty `manage` as a manager's ground; the capability stand-in reads the list.)
$GLOBALS['manage'] = array( 99 );
$GLOBALS['acting'] = $A;
$GLOBALS['uid']    = 7;

ck( 'the account is not a manager', current_user_can( WPCPM_Roles::CAP_MANAGE ), false );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => '2025-H2' ) + $other_view, $other_view );
ck( 'generating, without the capability, goes to the semester and nowhere else', $went, report_address( '2025-H2' ) );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => 'none' ) + $other_view, $other_view );
ck( 'and its refusal goes to the dashboard card', $went, report_address() );

foreach ( array(
	'save'    => WPCPM_Semester_Report_Screen::ACTION_SAVE,
	'refresh' => WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT,
	'approve' => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
	'reopen'  => WPCPM_Semester_Report_Screen::ACTION_REOPEN,
) as $what => $action ) {
	// Approve with `modified` is the editor's press, which saves first (Scan release 2); here it is the plain press.
	$went = leaves_to( $action, array( 'report' => $a_post->ID ) + ( 'approve' === $what ? array() : array( 'modified' => (string) get_post( $a_post->ID )->post_modified_gmt ) ) + $other_view, $other_view );
	ck( $what . ': without the capability the address is the report\'s semester and nothing more', $went, report_address( $COHORT ) );
}

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_RESTORE, array( 'revision' => $rev_of_a ) + $other_view, $other_view );
ck( 'restore: without the capability the address is the report\'s semester and nothing more', $went, report_address( $COHORT ) );

$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;
$_POST             = array();
$_GET              = array();

echo "\n=== A press that acted on nothing comes back to the institution they were viewing ===\n";

// A report removed meanwhile, a revision gone, a school nobody resolves: no institution is the one
// the press acted on, so the address is navigation, and an administrator is sent back to the one
// the form says they were looking at. `resolve_institution()` checks it again on the next load, so
// the value only has to be well formed, held by the index, and posted by someone who holds the
// capability. A press that did act keeps the rule above: the report's own institution, always.
$GHOST = 'recGHOST000000009';
$GONE  = 999999;

ck( 'the institution the form says they were viewing is held by the index', WPCPM_Institutions_Index::has( $B ), true );
ck( 'and the other is not', WPCPM_Institutions_Index::has( $GHOST ), false );

// The forms of B's report, drawn while the report is there. A press is made of what a browser
// sends: the form's fields, and the query string of the address the form posts to. The page they
// are drawn on is B's, and a post to `admin-post.php` carries nothing of that page's address, so
// each form has to name B on its own action address, for an administrator and for nobody else.
$POSTS_TO = 'https://example.test/wp-admin/admin-post.php';

/** The address a form posts to. */
function action_of( $chunk ) {
	return preg_match( '/\baction="([^"]*)"/', (string) $chunk, $found ) ? html_entity_decode( $found[1], ENT_QUOTES ) : '';
}

/** What a browser puts in the query string when this form is pressed: the query of its action address. */
function query_of( $chunk ) {
	parse_str( (string) parse_url( action_of( $chunk ), PHP_URL_QUERY ), $query );

	return $query;
}

/**
 * B's report as the editor draws it, and the ask control the manager screens draw beside it.
 *
 * @param bool    $administrator Whether the reader holds the capability. When not, the policy stand-in
 *                               still lets them in (any non-empty `manage` is a manager's ground there).
 * @param WP_Post $post          The report.
 * @param string  $record        Institutions record ID.
 * @param string  $cohort        Cohort key.
 * @return string[] The editor, then the ask control.
 */
function draw_report_as( $administrator, WP_Post $post, $record, $cohort ) {
	$GLOBALS['manage'] = $administrator ? true : array( 99 );
	$GLOBALS['uid']    = $administrator ? 3 : 7;

	$html = screen_html( $record, $cohort );

	ob_start();
	WPCPM_Semester_Report_Screen::render_ask_form( $post->ID );
	$ask = (string) ob_get_clean();

	$GLOBALS['manage'] = true;
	$GLOBALS['uid']    = 3;

	return array( $html, $ask );
}

$rev_of_b = wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $b_post->ID, 'post_author' => 3, 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s' ) ) );
$GLOBALS['revisions_of'][ $b_post->ID ] = array( get_post( $rev_of_b ) );

ck( 'B\'s report is a draft', WPCPM_Semester_Report::state( $b_post ), WPCPM_Semester_Report::STATE_DRAFT );

// What each reader is drawn, with the report a draft and then approved: save, refresh, approve,
// then refresh and reopen; the earlier versions and the ask control on both.
$drawn = array();

foreach ( array( 'an administrator' => true, 'a reader without the capability' => false ) as $who => $administrator ) {
	$drawn[ $who ]['draft'] = draw_report_as( $administrator, $b_post, $B, $COHORT );
}

WPCPM_Semester_Report::approve( $b_post, 3 );

foreach ( array( 'an administrator' => true, 'a reader without the capability' => false ) as $who => $administrator ) {
	$drawn[ $who ]['approved'] = draw_report_as( $administrator, $b_post, $B, $COHORT );
}

$forms        = array();
$member_forms = array();

foreach ( $drawn as $who => $states ) {
	$administrator = 'an administrator' === $who;
	$posts_to      = $administrator ? $POSTS_TO . '?' . WPCPM_Institution_Roster::ARG_VIEW . '=' . $B : $POSTS_TO;

	foreach ( array(
		'draft'    => array( 'save' => WPCPM_Semester_Report_Screen::ACTION_SAVE, 'refresh' => WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT, 'approve' => WPCPM_Semester_Report_Screen::ACTION_APPROVE, 'restore' => WPCPM_Semester_Report_Screen::ACTION_RESTORE, 'ask' => WPCPM_Semester_Report_Screen::ACTION_ASK ),
		'approved' => array( 'refresh' => WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT, 'reopen' => WPCPM_Semester_Report_Screen::ACTION_REOPEN ),
	) as $state => $actions ) {
		foreach ( $actions as $what => $action ) {
			$chunk = form_for( $states[ $state ][0] . $states[ $state ][1], $action );
			$key   = $what . ( 'approved' === $state ? ' (approved)' : '' );

			ck( $who . ': there is a ' . $key . ' form to press', '' !== $chunk, true );
			ck( $who . ': the ' . $key . ' form posts to ' . ( $administrator ? 'the institution they are viewing' : 'admin-post.php as it did' ), action_of( $chunk ), $posts_to );

			if ( $administrator ) {
				$forms[ $key ] = array( $action, form_fields( $chunk )['fields'], query_of( $chunk ) );
			} else {
				$member_forms[ $key ] = array( $action, form_fields( $chunk )['fields'], query_of( $chunk ) );
			}
		}
	}
}

// A report that holds no institution gives the ask control nothing to name.
$unstamped = wp_insert_post( array( 'post_type' => WPCPM_Semester_Report::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'No institution' ) );
ob_start();
WPCPM_Semester_Report_Screen::render_ask_form( $unstamped );
$ask_unstamped = (string) ob_get_clean();
ck( 'the ask control of a report with no institution posts to admin-post.php as it did', action_of( form_for( $ask_unstamped, WPCPM_Semester_Report_Screen::ACTION_ASK ) ), $POSTS_TO );
wp_delete_post( $unstamped, true );

wp_delete_post( $b_post->ID, true );

ck( 'the report was removed meanwhile', get_post( $b_post->ID ), null );

$from_b = array( WPCPM_Institution_Roster::ARG_VIEW => $B );

// Each press is made of nothing but what its form carried.
foreach ( $forms as $what => $form ) {
	$went = leaves_to( $form[0], $form[1], $form[2] );
	ck( $what . ': a report that is gone is refused', said_last(), 'refused' );
	ck( $what . ': and an administrator comes back to the institution they were viewing', $went, report_address( '', $B ) );
}

foreach ( $member_forms as $what => $form ) {
	$GLOBALS['manage'] = array( 99 );
	$GLOBALS['uid']    = 7;
	$went              = leaves_to( $form[0], $form[1], $form[2] );
	$GLOBALS['manage'] = true;
	$GLOBALS['uid']    = 3;
	ck( $what . ': a reader without the capability who pressed on a report that is gone', said_last(), WPCPM_Semester_Report_Screen::ACTION_ASK === $form[0] ? 'ask-refused' : 'refused' );
	ck( $what . ': goes to the dashboard card and nowhere else', $went, report_address() );
}

// The switcher on the address alone, and in the form alone: either places the administrator.
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, array( 'report' => $GONE ), $from_b );
ck( 'read from the address alone', $went, report_address( '', $B ) );
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, array( 'report' => $GONE ) + $from_b );
ck( 'read from the form alone', $went, report_address( '', $B ) );

// Nothing resolves for the generate button, or the posted target is no school: refused first.
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => $COHORT ) + $from_b, $from_b );
ck( 'generating for no school at all is refused', said_last(), 'refused' );
ck( 'and an administrator comes back to the institution they were viewing', $went, report_address( '', $B ) );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => $GHOST, 'cohort' => $COHORT ) + $from_b, $from_b );
ck( 'drafting for a school the index does not hold is refused', said_last(), 'refused' );
ck( 'and an administrator comes back to the institution they were viewing', $went, report_address( '', $B ) );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_DRAFT, array( 'institution' => 'nobody', 'cohort' => $COHORT ) + $from_b, $from_b );
ck( 'drafting for something that is not a record ID is refused', said_last(), 'refused' );
ck( 'and an administrator comes back to the institution they were viewing', $went, report_address( '', $B ) );

// What the switcher may not be.
$gone_save = array( 'report' => $GONE );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $gone_save );
ck( 'with no switcher at all, nothing is added', $went, report_address() );

$ghost_view = array( WPCPM_Institution_Roster::ARG_VIEW => $GHOST );
$went       = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $gone_save + $ghost_view, $ghost_view );
ck( 'a well formed institution the index does not hold adds nothing', $went, report_address() );

// The index holds this one, and it is no record ID: only the shape of the value can refuse it.
$GLOBALS['inst_rows']['recno'] = array( 'record_id' => 'recno', 'name' => 'Not a record', 'stage' => 'Confirmed' );
ck( 'the index holds a key that is no record ID', WPCPM_Institutions_Index::has( 'recno' ), true );
$bad_view = array( WPCPM_Institution_Roster::ARG_VIEW => 'recno' );
$went     = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $gone_save + $bad_view, $bad_view );
ck( 'and so a value that is not a record ID adds nothing, whatever the index holds', $went, report_address() );
unset( $GLOBALS['inst_rows']['recno'] );

// Both places at once: the address is read before the form, the order `resolve_institution()` reads
// them in, so a request that carries two schools comes back to the one in its address.
ck( 'the index holds the second school as well', WPCPM_Institutions_Index::has( $G ), true );
$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $gone_save + array( WPCPM_Institution_Roster::ARG_VIEW => $G ), $from_b );
ck( 'a request with one school in its address and another in its form comes back to the address\'s', $went, report_address( '', $B ) );

// A press that acted on something with no usable institution, here a generate button whose handler
// resolved a value that is no record ID, adds nothing: the switcher the form carried is not asked
// in its place.
$resolved_was      = $GLOBALS['acting'];
$GLOBALS['acting'] = 'recno';
$went              = leaves_to( WPCPM_Semester_Report_Screen::ACTION_GENERATE, array( 'cohort' => 'none' ) + $from_b, $from_b );
ck( 'a press that acted on a value that is no record ID is refused for its semester', said_last(), 'bad-cohort' );
ck( 'and an administrator comes back to the dashboard card, not to the institution the switcher named', $went, report_address() );
$GLOBALS['acting'] = $resolved_was;

// Somebody without the capability goes where they always did, whatever they post.
$GLOBALS['manage'] = array( 99 );
$GLOBALS['uid']    = 7;
$GLOBALS['acting'] = $A;

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $gone_save + $from_b, $from_b );
ck( 'a reader without the capability who pressed on a report that is gone', said_last(), 'refused' );
ck( 'goes to the dashboard card and nowhere else', $went, report_address() );

$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_ASK, array( 'report' => $GONE ) + $from_b, $from_b );
ck( 'and so does the one who is refused the reminder', said_last(), 'ask-refused' );
ck( 'with the same address', $went, report_address() );

$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;
$_POST             = array();
$_GET              = array();

echo "\n=== An administrator's Open links keep the institution they are viewing ===\n";

// The presses above come back to the institution an administrator was viewing; so does the Open
// link the card draws for them. `resolve_institution()` reads the switcher on the manager's
// branch alone, so an Open without it lands an administrator on the first institution with a
// member: the report they opened is not the one they get. A member's links are what they always
// were, since their own membership places them. (The way back is the view's side menu.)

/**
 * The address of every anchor in some markup whose text is `$text`, as a browser reads it.
 *
 * @param string $html Markup.
 * @param string $text The anchor's visible text.
 * @return string[]
 */
function hrefs_of( $html, $text ) {
	$found = array();

	if ( preg_match_all( '/<a\b[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', (string) $html, $anchors, PREG_SET_ORDER ) ) {
		foreach ( $anchors as $anchor ) {
			// The link's words as they read on the screen: what only a screen reader hears (the parts' button names its
			// semester for one) set aside.
			if ( $text === trim( strip_tags( (string) preg_replace( '#<span class="screen-reader-text">.*?</span>#s', '', $anchor[2] ) ) ) ) {
				$found[] = html_entity_decode( $anchor[1], ENT_QUOTES );
			}
		}
	}

	return $found;
}

/** Whether an address ends at the report card, where a link to this screen must land. */
function ends_at_the_card( $url ) {
	return '#wpcpm-report' === substr( (string) $url, -strlen( '#wpcpm-report' ) );
}

$saved_inst_rows = isset( $GLOBALS['inst_rows'] ) ? $GLOBALS['inst_rows'] : array();
$saved_index     = $GLOBALS['index'];

// The mail a draft sends the Administrators: the job drafts one report for one institution, and the
// link in the mail opens it as that institution. The address is built from the institution's own
// ID, so it names the switcher once; a second copy would be two schools in one address.
$V = 'recVIEW0000000001';

WPCPM_Semester_Report::delete_all();
$GLOBALS['opts'][ WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE ] = '2026-05-01';
$GLOBALS['transients'] = array();
$GLOBALS['mail']       = array();
$GLOBALS['inst_rows']  = array( $V => array( 'record_id' => $V, 'name' => 'View University', 'stage' => 'Confirmed' ) );
$GLOBALS['index']      = array( $V => array( 'read' => 1756000000, 'rows' => $finished ) );
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['uid']        = 3;

ck( 'the job drafts the one semester that is due', WPCPM_Semester_Report_Screen::autodraft_tick(), 1 );

$drafted = array_values( array_filter( $GLOBALS['mail'], static function ( $m ) { return 'report-drafted' === $m['context']; } ) );

ck( 'and tells the Administrators once', count( $drafted ), 1 );
ck( 'the drafted mail\'s review link names the institution it was drafted for', isset( $drafted[0] ) && has( $drafted[0]['body'], WPCPM_Institution_Roster::ARG_VIEW . '=' . $V ), true );
ck( 'once, not twice', isset( $drafted[0] ) ? substr_count( $drafted[0]['body'], WPCPM_Institution_Roster::ARG_VIEW . '=' ) : -1, 1 );

// B with two semesters on its card: one approved, one still a draft.
WPCPM_Semester_Report::delete_all();
$GLOBALS['transients']  = array();
$GLOBALS['flash']       = array();
$GLOBALS['mail']        = array();
$GLOBALS['members']     = array();
$GLOBALS['inst_rows']   = $saved_inst_rows;
$GLOBALS['index']       = $saved_index;
$GLOBALS['index'][ $B ] = array(
	'read' => 1756000000,
	'rows' => array_merge( $finished, array(
		array( 'record_id' => 'recS0000000000007', 'email' => 'g@example.test', 'status' => 'Graduate', 'start' => '2025-09-10', 'end' => '2025-12-20' ),
	) ),
);
$v_approved = WPCPM_Semester_Report::generate( $B, $COHORT );
$v_draft    = WPCPM_Semester_Report::generate( $B, $PREV );
WPCPM_Semester_Report::approve( get_post( $v_approved ), 3 );

ck( 'B has an approved report and a draft', array( WPCPM_Semester_Report::state( get_post( $v_approved ) ), WPCPM_Semester_Report::state( get_post( $v_draft ) ) ), array( WPCPM_Semester_Report::STATE_APPROVED, WPCPM_Semester_Report::STATE_DRAFT ) );

// An administrator viewing B, who is not B's member: the list.
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;

$opens = hrefs_of( screen_html( $B, '' ), 'Open' );
sort( $opens );

ck( 'the list draws one Open link for each semester that has a report', count( $opens ), 2 );

foreach ( array( $PREV, $COHORT ) as $n => $cohort ) {
	$open = isset( $opens[ $n ] ) ? $opens[ $n ] : '';

	ck( 'Open ' . $cohort . ': names the semester', has( $open, 'wpcpm_report=' . $cohort ), true );
	ck( 'Open ' . $cohort . ': names the institution being viewed', views( $open, $B ), true );
	ck( 'Open ' . $cohort . ': ends at the report card', ends_at_the_card( $open ), true );
	ck( 'Open ' . $cohort . ': is that address and nothing else', $open, report_address( $cohort, $B ) );
}

// The editor, of the approved report and of the draft: the side menu's Semester reports item leads back to the list,
// so neither draws a way back of its own (Task 9; the card's old branch, which did, was deleted in Task 23).
WPCPM_UI::enter( 'institution' );
ck( 'the editor of an approved report and of a draft draws no Back to the other semesters', array( hrefs_of( screen_html( $B, $COHORT ), 'Back to the other semesters' ), hrefs_of( screen_html( $B, $PREV ), 'Back to the other semesters' ) ), array( array(), array() ) );
WPCPM_UI::leave();

// A member of B: their own membership places them, so their links carry no switcher, and are the
// addresses they were before.
$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $B;
$GLOBALS['uid']    = 21;

$views = hrefs_of( screen_html( $B, '' ), 'View' );

ck( 'a member\'s list draws one View link, for the approved semester', $views, array( report_address( $COHORT ) ) );
ck( 'the View link names no switcher', isset( $views[0] ) && has( $views[0], WPCPM_Institution_Roster::ARG_VIEW ), false );

// Task 9: on the Institution Dashboard, the card's one caller, the side menu leads back to the list (the Semester
// reports item), and an address with only the card's anchor would open the Overview, so the reading view draws no
// Back link (the old branch that drew one elsewhere was reached by no other surface, and was deleted in Task 23).
WPCPM_UI::enter( 'institution' );
$dashboard_reading = screen_html( $B, $COHORT );
WPCPM_UI::leave();
ck( 'drawn on the Institution Dashboard, the reading view has no Back to the other semesters, and is still the report', array( hrefs_of( $dashboard_reading, 'Back to the other semesters' ), has( $dashboard_reading, 'Participation' ) ), array( array(), true ) );

// Somebody the policy lets in as a manager who does not hold the capability: the capability
// decides whether the switcher travels, and the ground does not. (The policy stand-in reads any
// non-empty `manage` as a manager's ground; the capability stand-in reads the list.)
$GLOBALS['manage'] = array( 99 );
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 7;

ck( 'the reader is not a manager', current_user_can( WPCPM_Roles::CAP_MANAGE ), false );

$opens = hrefs_of( screen_html( $B, '' ), 'Open' );
sort( $opens );

ck( 'without the capability, the Open links name no switcher', $opens, array( report_address( $PREV ), report_address( $COHORT ) ) );

// The mail the institution's accounts get when a report is approved: it goes to members, who need no
// switcher, so it names none.
$GLOBALS['manage']  = true;
$GLOBALS['acting']  = '';
$GLOBALS['uid']     = 3;
$GLOBALS['members'] = array( $B => array( new WP_User( 21, 'Rep One', 'administrator@example.test' ), new WP_User( 22, 'Rep Two', 'administrator@example.test' ) ) );

ck( 'approving the draft approves it', flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $v_draft ) ), 'approved' );

$approved_mails = array_values( array_filter( $GLOBALS['mail'], static function ( $m ) { return 'report-approved' === $m['context']; } ) );

ck( 'both of the institution\'s accounts are told', count( $approved_mails ), 2 );
ck( 'the approved mail links to the semester\'s report', isset( $approved_mails[0] ) && has( $approved_mails[0]['body'], 'wpcpm_report=' . $PREV ), true );
ck( 'and names no switcher', isset( $approved_mails[0] ) && has( $approved_mails[0]['body'], WPCPM_Institution_Roster::ARG_VIEW ), false );

WPCPM_Semester_Report::delete_all();
$GLOBALS['transients'] = array();
$GLOBALS['flash']      = array();
$GLOBALS['mail']       = array();
$GLOBALS['members']    = array();
$GLOBALS['inst_rows']  = $saved_inst_rows;
$GLOBALS['index']      = $saved_index;
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['uid']        = 3;
$_POST                 = array();
$_GET                  = array();

echo "\n=== Institution Dashboard, Task 18: the Semester reports view on the parts ===\n";

// The Semester reports view of the Institution Dashboard (design 6.3) draws this card on the shared parts while
// that page's switch is on, and only there: the card's renderers are shared with surfaces that stay off (a wp-admin
// tab names itself `wpcpm-institutions/reports`), and the Administrator Dashboard, live on the parts, draws this
// class's Draft now form. Every other surface prints today's markup byte for byte; the parts' branch says the same
// facts, offers the same actions and posts the same fields.
if ( ! class_exists( 'WPCPM_Form_Errors', false ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
}
if ( ! class_exists( 'WPCPM_Icons', false ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
}

WPCPM_Semester_Report::delete_all();
$GLOBALS['transients']    = array();
$GLOBALS['flash']         = array();
$GLOBALS['mail']          = array();
$GLOBALS['fail_table']    = '';
$_POST                    = array();
$_GET                     = array();
$t18_saved_index          = $GLOBALS['index'];
$t18_saved_inst           = $GLOBALS['inst_rows'];
$t18_saved_feedback       = $GLOBALS['rows']['tblFeedback'];
$t18_saved_revisions      = isset( $GLOBALS['revisions_of'] ) ? $GLOBALS['revisions_of'] : array();
$GLOBALS['core_nonce']    = true;
$GLOBALS['policy_locked'] = false;
$GLOBALS['policy_ground'] = '';

// A school of eight semesters, the long school name of the plan's fixture, six of them with a report: four
// approved (the oldest with no approval stamp left, so it says Approved and no day), two drafts.
$R18 = 'recINSTR000000005';
$GLOBALS['inst_rows'][ $R18 ] = array( 'record_id' => $R18, 'name' => 'Exampleinstituteforappliedwebengineerings', 'stage' => 'Confirmed' );
$t18_rows = array();
$t18_n    = 0;
foreach ( array( '2022-H2' => '2022-09-10', '2023-H1' => '2023-02-10', '2023-H2' => '2023-09-10', '2024-H1' => '2024-02-10', '2024-H2' => '2024-09-10', '2025-H1' => '2025-02-10', '2025-H2' => '2025-09-10', '2026-H1' => '2026-02-10' ) as $t18_start ) {
	++$t18_n;
	$t18_id              = sprintf( 'recSTUR%010d', $t18_n );
	$t18_rows[ $t18_id ] = array( 'record_id' => $t18_id, 'name' => 'Example Student ' . $t18_n, 'email' => 'r' . $t18_n . '@example.test', 'email_key' => 'r' . $t18_n . '@example.test', 'status' => 'Graduate', 'start' => $t18_start, 'institution' => $R18, 'reports' => array(), 'user_id' => 0 );
}
$GLOBALS['index'][ $R18 ] = array( 'read' => 1756900005, 'rows' => $t18_rows );

$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;
$t18_reports       = array();
foreach ( array( '2023-H2', '2024-H1', '2024-H2', '2025-H1', '2025-H2', '2026-H1' ) as $t18_cohort ) {
	$t18_reports[ $t18_cohort ] = (int) WPCPM_Semester_Report::generate( $R18, $t18_cohort );
}
foreach ( array( '2023-H2', '2024-H2', '2025-H1', '2026-H1' ) as $t18_cohort ) {
	WPCPM_Semester_Report::approve( get_post( $t18_reports[ $t18_cohort ] ), 3 );
}
delete_post_meta( $t18_reports['2023-H2'], WPCPM_Semester_Report::META_APPROVED );

// A semester being edited, on the school with quotes (A): a student whose name is one 40-character word and whose
// released answer holds a 48-character word, a section of the school's own words with one too, and a translation.
$t18_long_name = 'Lena Exampleunbrokenstudentnamewithfortychars';
$t18_long_word = 'Averyveryveryverylongunbrokenwordinastudentsansw';
$GLOBALS['index'][ $A ]['rows']['recSTUA0000000020'] = row( 'recSTUA0000000020', $t18_long_name, 'In Sensei', '2026-02-16', array( 'user_id' => 20 ) );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBA0000000020', strtolower( str_replace( ' ', '.', $t18_long_name ) ) . '@example.test', $t18_long_name, array( $A ), 'Yes, with my name', 'Yes, with my name', $t18_long_word . ' is how the first patch felt.' );
$t18_editing = (int) WPCPM_Semester_Report::generate( $A, $COHORT );
update_post_meta(
	$t18_editing,
	WPCPM_Semester_Report::META_SECTIONS,
	array(
		'overview'   => array( 'text' => 'Our own words, with ' . $t18_long_word . ' in them.', 'hidden' => false ),
		'continuing' => array( 'text' => '', 'hidden' => true ),
	)
);
update_post_meta( $t18_editing, WPCPM_Semester_Report::META_CHOICES, array( report_id_of( strtolower( str_replace( ' ', '.', $t18_long_name ) ) . '@example.test' ) => array( 'include' => true, 'show_name' => true, 'translation' => 'Our translation, with ' . $t18_long_word . ' in it.' ) ) );
// Three earlier versions: two by Administrators, one by an account since removed.
$GLOBALS['revisions_of'][ $t18_editing ] = array();
foreach ( array( 3, 5, 0 ) as $t18_author ) {
	$GLOBALS['revisions_of'][ $t18_editing ][] = get_post( wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $t18_editing, 'post_author' => $t18_author ) ) );
}

/** Mask what the clock writes, so a digest is the markup's and not the hour's. */
function t18_mask( $html ) {
	return (string) preg_replace( '/\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?/', '{date}', (string) $html );
}

/**
 * A drawing with the two standard sentences 1.123.160 took the mentors out of put back, so the pins taken before it still
 * hold every other byte. The new sentences themselves are pinned beside the sections.
 *
 * @param string $html A drawing.
 * @return string
 */
function t18_old_standard_text( $html ) {
	return str_replace(
		array(
			'Students work through the Learn WordPress course, then choose a contribution team and a project.',
			'carry on contributing on their own. Colleagues',
		),
		array(
			'Each student is paired with an experienced contributor who mentors them week by week, works through the Learn WordPress course with them, and helps them settle on a contribution team and a project.',
			'carry on contributing on their own, and their mentors stay in touch with those who want to. Colleagues',
		),
		(string) $html
	);
}

/**
 * A drawing put back as Task 18 drew it (Scan release 2, INS-03): a draft's Approve was a Decide row of its own after the
 * asking sentence, and is now a button of the editor's form with the approve nonce beside it. Each of the three is undone
 * here, the Decide row drawn by the very call render_actions() made at 982486be, so the old branch's pins still hold
 * every other byte of the card; the move itself is pinned in the section "Scan release 2" below. Since 1.123.139 a
 * report has Ask the students beside the check of the answers, and the sentence under the two says what it sends: both are
 * undone first, on a draft and on an approved report. On a draft the two and their sentence stand before the boxes, under
 * a heading of their own, and go back beside Print this report here. A drawing with none of these is returned as it is.
 *
 * @param string $html A drawing.
 * @return string
 */
function t18_as_task_18( $html ) {
	$html = t18_old_standard_text( $html );
	$html = (string) preg_replace( '#<form method="post" action="[^"]*" data-wpcpm-once data-wpcpm-busy="Sending">(?:(?!</form>).)*>Ask the students</button></form>#s', '', (string) $html );
	if ( preg_match( '#<h3 class="wpcpm-ui-h">The students&\#039; answers</h3>(?:<p [^>]*>[^<]*</p>)?<div class="wpcpm-ui-actions">(.*?)</div>(<p [^>]*>)(Ask the students sends .*? bring the new ones in\.)(?: Do (?:both|that) before you approve the report\.)?</p>#s', $html, $asked ) ) {
		$html = str_replace( $asked[0], '', $html );
		$html = (string) preg_replace_callback(
			'#(<div class="wpcpm-ui-actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="[^"]*">Print this report</a>)</div>#',
			static function ( $row ) use ( $asked ) {
				return $row[1] . $asked[1] . '</div>' . $asked[2] . $asked[3] . '</p>';
			},
			$html,
			1
		);
	}

	$html = str_replace(
		'Ask the students sends one email to each student who wrote feedback and has not said whether the report may use it. Nobody is asked twice in thirty days. Once they have answered, check the students&#039; answers again to bring the new ones in.',
		'Students who have not answered yet can be sent a request to answer. An Administrator sends it, and nobody is asked twice in thirty days; once they have answered, check the students&#039; answers again to bring the new ones in.',
		$html
	);

	if ( ! preg_match( '#<input type="hidden" name="wpcpm_approve_nonce" value="[^"]*" />#', $html, $nonce ) ) {
		return $html;
	}

	preg_match( '#<form method="post" action="([^"]*)" data-wpcpm-once data-wpcpm-busy="Saving">#', $html, $form );
	preg_match( '#<input type="hidden" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_SAVE . '" /><input type="hidden" name="report" value="(\d+)" />#', $html, $report );

	$id     = (int) $report[1];
	$action = html_entity_decode( $form[1], ENT_QUOTES );
	$hidden = WPCPM_UI::nonce( WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $id )
		. '<input type="hidden" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" />'
		. sprintf( '<input type="hidden" name="report" value="%d" />', $id );
	$decide = WPCPM_UI::decide(
		array(
			'id'        => 'wpcpm-decide-report-' . $id,
			'level'     => 'h3',
			'side'      => 'front',
			'decisions' => array(
				array(
					'key'        => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
					'label'      => 'Approve this report',
					'kind'       => 'primary',
					'form_attrs' => array(
						'method'          => 'post',
						'action'          => $action,
						'data-wpcpm-once' => true,
						'data-wpcpm-busy' => 'Approving',
					),
					'hidden'     => static function () use ( $hidden ) {
						echo $hidden;
					},
				),
			),
		)
	);

	$html = str_replace( $nonce[0], '', $html );
	$html = (string) preg_replace( '#<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" data-wpcpm-confirm="[^"]*">Approve this report</button>#', '', $html, 1 );

	return (string) preg_replace( '#(<p class="wpcpm-ui-intro wpcpm-ui-intro--muted wpcpm-report-hint">Students who have not answered yet[^<]*</p>)#', '$1' . str_replace( '$', '\\$', $decide ), $html, 1 );
}

/**
 * A drawing with the words over its buttons put back under them, muted, as until 1 January 2027: what Ask the students and
 * the check do, and what Approve does on As it prints; and the Decide row of Reopen for editing without its line. That
 * they stand over them is pinned in "What a press does is said over it" below.
 *
 * @param string $html A drawing.
 * @return string
 */
function t18_words_under( $html ) {
	$html = (string) preg_replace( '#<p class="wpcpm-ui-intro wpcpm-report-hint">((?:Ask the students sends|Check the (?:students&\#039; )?answers again|Approving lets the institution)[^<]*)</p>(<div class="wpcpm-ui-actions">.*?</div>)#s', '$2<p class="wpcpm-ui-intro wpcpm-ui-intro--muted wpcpm-report-hint">$1</p>', (string) $html );
	return str_replace( '<p class="wpcpm-ui-intro">Reopening takes the report from the institution until you approve it again. Nobody is emailed.</p>', '', $html );
}

/**
 * Write put back as it was before its numbered steps (1.123.145): the students' answers under their heading, the form with
 * Approve beside Save, no line that says what a step or a records part is, and the sentences of today's card where new ones
 * stand for them. What the steps hold is pinned in "The steps of Write" below.
 *
 * @param string $html A drawing.
 * @return string
 */
function t18_without_steps( $html ) {
	$html   = t18_words_under( $html );
	$asking = 'Ask the students sends one email to each student who wrote feedback and has not said whether the report may use it. Nobody is asked twice in thirty days. Once they have answered, check the students&#039; answers again to bring the new ones in.';
	$html   = strtr(
		(string) $html,
		array(
			'Someone else saved this report after you opened it.' => 'Someone at your institution saved this report after you opened it.',
			'Check the students&#039; answers again brings in what they changed since, in this report and in its PDF.' => $asking,
			'Check the answers again before you approve the report. An answer given after the draft was made comes in only then.' => $asking . ' Do that before you approve the report.',
			'<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">The quotes you keep in the next section are printed under your words.</p>' => '',
			' id="' . WPCPM_Semester_Report_Screen::WRITE_FORM . '"' => '',
		)
	);
	$html   = (string) preg_replace( '#<div class="wpcpm-report-part">.*?</div>#s', '', $html );
	if ( ! has( $html, '<ol class="wpcpm-ui-steps">' ) ) {
		return $html;
	}
	$step = '(?:</div></li>)?(?:<ol class="wpcpm-ui-steps">)?<li class="wpcpm-ui-steps__item"><span class="wpcpm-ui-steps__mark" aria-hidden="true">\d</span><div class="wpcpm-ui-steps__open">';
	$last = preg_match( '#' . $step . '<h3 class="wpcpm-ui-h">Approve the report</h3><p [^>]*>[^<]*</p><div class="wpcpm-ui-actions">(<button [^>]*>Approve this report</button>)(?:<a [^>]*>Read it as it prints</a>)?</div></div></li></ol>#s', $html, $m ) ? $m : array( '', '' );
	$html = str_replace( $last[0], '', $html );
	$html = (string) preg_replace( array( '#' . $step . '<h3 class="wpcpm-ui-h">Write the report</h3><p [^>]*>[^<]*</p>#', '#' . $step . '#' ), '', $html );
	return str_replace( '>Save the report</button></div></form>', '>Save the report</button>' . str_replace( ' form="' . WPCPM_Semester_Report_Screen::WRITE_FORM . '"', '', $last[1] ) . '</div></form>', $html );
}

/**
 * A report's page without the orange notice round Approve this report (1.123.175): the words and the button stand alone
 * again, and on As it prints the button goes back beside Print this report.
 */
function before_report_waits( $html ) {
	$tag  = '<div class="wpcpm-ui-decide wpcpm-ui-decide--waits"><div class="wpcpm-ui-decide__head"><span class="wpcpm-status[^"]*--amber[^"]*">(?:(?!</div>).)*Needs you</span></div>';
	$row  = '<div class="wpcpm-ui-actions">';
	$html = (string) preg_replace( '#' . $tag . '(<p [^>]*>(?:(?!</p>).)*</p>)' . $row . '((?:(?!</div>).)*)</div></div>' . $row . '(<a [^>]*>Print this report</a>)</div>#s', '$1' . $row . '$3$2</div>', $html );

	return (string) preg_replace( '#' . $tag . '(<p [^>]*>(?:(?!</p>).)*</p>' . $row . '(?:(?!</div>).)*</div>)</div>#s', '$1', $html );
}

/**
 * A draft being written, put back on one page as it was until 1.123.145: the document, its heading and Print this report
 * after the form, each section and the quotes under a heading of its own in place of a fold, and the two sentences that
 * said "above" and "below". So every check older than the split still holds the two pages to what the one page held, no part
 * lost and none twice; the split itself is pinned in "Write, and As it prints" below. A drawing with no row of pages is
 * returned as it is, but for those sentences.
 *
 * @param string $write  The drawing of Write.
 * @param string $prints The drawing of As it prints.
 * @return string
 */
function t18_one_page( $write, $prints ) {
	$write  = t18_without_steps( before_report_waits( $write ) );
	$prints = before_report_waits( $prints );
	$write = str_replace(
		array( 'Read what they wrote on As it prints, then save again to keep yours.', 'your words are in the boxes on Write, and the version that was saved is on As it prints.' ),
		array( 'Read what they wrote, above, then save again to keep yours.', 'your words are in the boxes below, above the version that was saved.' ),
		$write
	);
	if ( ! has( $write, '<nav class="wpcpm-ui-pages"' ) ) {
		return $write;
	}
	$html = (string) preg_replace( array( '#<nav class="wpcpm-ui-pages".*?</nav>#s', '# data-wpcpm-(?:leave|unsaved-now)="[^"]*"#' ), '', $write );
	$html = (string) preg_replace_callback(
		'#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"(?: open)? id="(wpcpm-report-(?:field-[a-z]+|quotes))"[^>]*><summary.*?<span class="wpcpm-ui-fold__title">(.*?)</span>.*?</summary><div class="wpcpm-ui-fold__body">(.*?)</div></details>#s',
		static function ( $m ) { return '<h3 class="wpcpm-ui-h"' . ( 'wpcpm-report-quotes' === $m[1] ? '' : ' id="' . $m[1] . '"' ) . '>' . $m[2] . '</h3>' . $m[3]; },
		$html
	);
	// Approve beside it on As it prints is new in 1.123.145, and pinned with the steps.
	$print = preg_match( '#<div class="wpcpm-ui-actions"><a [^>]*>Print this report</a>#', $prints, $m ) ? $m[0] . '</div>' : '';
	$doc   = preg_match( '#<div class="wpcpm-ui-doc">.*$#s', $prints, $m ) ? $m[0] : '</section>';
	$html  = (string) preg_replace( '#</form>(?=(?:<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">.*?</details>)?</section>$)#s', '</form>' . str_replace( '$', '\\$', $print ), $html, 1 );
	return (string) preg_replace( '#</section>$#', '', $html ) . '<h3 class="wpcpm-ui-h">The report as it prints</h3>' . $doc;
}

/**
 * Draw the card as the dashboard draws it, under a surface, with a list of surfaces on.
 *
 * @param array       $state  What the reader is: manage, acting, uid, record, cohort, flash, stash, locked, ground,
 *                            fail.
 * @param string|null $surface The surface drawing it, null for none.
 * @param array|null  $live    The surfaces on, null for the constant.
 * @param bool        $titled  Whether the page's own head says which report is open.
 * @return array{html: string, decisions: array, pages: string[], head: array} `html` a draft's two pages put back on one
 *                (`t18_one_page()`), `pages` each as it is drawn, `head` what the card gives that head.
 */
function t18_draw( array $state, $surface, $live, $titled = false ) {
	$GLOBALS['manage']        = $state['manage'];
	$GLOBALS['acting']        = $state['acting'];
	$GLOBALS['uid']           = $state['uid'];
	$GLOBALS['flash']         = isset( $state['flash'] ) ? array( WPCPM_Semester_Report_Screen::FLASH => $state['flash'] ) : array();
	$GLOBALS['policy_locked'] = ! empty( $state['locked'] );
	$GLOBALS['policy_ground'] = isset( $state['ground'] ) ? $state['ground'] : '';
	$GLOBALS['fail_table']    = isset( $state['fail'] ) ? $state['fail'] : '';
	$GLOBALS['transients']    = array();
	$GLOBALS['decisions']     = array();
	unset( $GLOBALS['umeta'][ (int) $state['uid'] ][ WPCPM_Semester_Report_Screen::META_STASH ] );
	if ( isset( $state['stash'] ) ) {
		update_user_meta( (int) $state['uid'], WPCPM_Semester_Report_Screen::META_STASH, $state['stash'] );
	}

	WPCPM_UI::set_live( $live );
	if ( null !== $surface ) {
		WPCPM_UI::enter( $surface );
	}
	$html      = page_html( $state['record'], $state['cohort'], '', $titled );
	$decisions = $GLOBALS['decisions'];
	$prints    = '';
	$head      = $titled ? WPCPM_Semester_Report_Screen::head( $state['record'] ) : array();
	if ( has( $html, '<nav class="wpcpm-ui-pages"' ) ) {
		$GLOBALS['decisions'] = array();
		$prints               = page_html( $state['record'], $state['cohort'], 'prints', $titled );
		// The one page asked last, for its row of buttons, whether the reader may change the report: As it prints does.
		$decisions[] = end( $GLOBALS['decisions'] );
	}
	if ( null !== $surface ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );

	$out = array( 'html' => t18_one_page( $html, $prints ), 'decisions' => $decisions, 'pages' => array_filter( array( 'write' => $html, 'prints' => $prints ) ), 'head' => $head );

	$GLOBALS['flash']         = array();
	$GLOBALS['policy_locked'] = false;
	$GLOBALS['policy_ground'] = '';
	$GLOBALS['fail_table']    = '';
	$GLOBALS['manage']        = true;
	$GLOBALS['acting']        = '';
	$GLOBALS['uid']           = 3;

	return $out;
}

$t18_admin  = array( 'manage' => true, 'acting' => '', 'uid' => 3 );
$t18_rep    = array( 'manage' => false, 'acting' => $R18, 'uid' => 21 );
$t18_tutor  = array( 'manage' => false, 'acting' => $R18, 'uid' => 23, 'ground' => 'tutor' );
$t18_stash  = array(
	'report'   => $t18_editing,
	'at'       => 1,
	'sections' => array( 'ahead' => array( 'text' => 'Words a colleague\'s save refused, with ' . $t18_long_word . ' in them.', 'hidden' => false ) ),
	'choices'  => array(),
);
$t18_states = array(
	'Administrator, the index, eight semesters'          => $t18_admin + array( 'record' => $R18, 'cohort' => '' ),
	'Administrator, a semester with no report asked for' => $t18_admin + array( 'record' => $R18, 'cohort' => '2023-H1' ),
	'Administrator, a school with one semester'           => $t18_admin + array( 'record' => $D, 'cohort' => '' ),
	'Administrator, a draft in the editor, every fold'   => $t18_admin + array( 'record' => $A, 'cohort' => $COHORT ),
	'Administrator, a refused save kept'                 => $t18_admin + array( 'record' => $A, 'cohort' => $COHORT, 'stash' => $t18_stash, 'flash' => array( 'status' => 'stale' ) ),
	'Administrator, the answers could not be read'       => $t18_admin + array( 'record' => $A, 'cohort' => $COHORT, 'fail' => 'tblFeedback' ),
	'Administrator, an approved report'                  => $t18_admin + array( 'record' => $R18, 'cohort' => '2026-H1' ),
	'Representative, the index, six semesters'           => $t18_rep + array( 'record' => $R18, 'cohort' => '' ),
	'Representative, reading an approved report'         => $t18_rep + array( 'record' => $R18, 'cohort' => '2026-H1' ),
	'Representative, a draft asked for by address'       => $t18_rep + array( 'record' => $R18, 'cohort' => '2025-H2' ),
	'Representative, nothing published yet'              => array( 'manage' => false, 'acting' => $B, 'uid' => 21, 'record' => $B, 'cohort' => '' ),
	'Tutor, the index'                                   => $t18_tutor + array( 'record' => $R18, 'cohort' => '' ),
	'Tutor, reading an approved report'                  => $t18_tutor + array( 'record' => $R18, 'cohort' => '2025-H1' ),
	'Locked school, the representative'                  => $t18_rep + array( 'record' => $R18, 'cohort' => '', 'locked' => true ),
	'Locked school, a report asked for by address'       => $t18_rep + array( 'record' => $R18, 'cohort' => '2026-H1', 'locked' => true ),
);
// Each outcome the card's messages map holds, on the index, as an Administrator meets it.
foreach ( array_keys( WPCPM_Semester_Report_Screen::messages() ) as $t18_key ) {
	$t18_states[ 'message ' . $t18_key ] = $t18_admin + array( 'record' => $R18, 'cohort' => '', 'flash' => array( 'status' => $t18_key ) );
}

// The card on the Institution Dashboard, its one caller (`WPCPM_Institutions_Dashboard::card()`, always under the
// surface `institution`, live): every state. Its old branch was deleted in Task 23; what that branch posted, offered,
// asked and said in every state was read from the class at 982486be, the last commit that held it, before it went:
// `bin/fixtures/semester-report-old-branch-982486be.json`, per state, md5 of `t18_forms()` and of `t18_offers()` of
// the old drawing less its way back, both masked with `t18_mask()`, md5 of the policy calls, its words (`t18_words()`)
// and its run-together text (`t18_flat()`), masked, and its referer and form counts. To reproduce: this suite, run
// against `git archive 982486be`, each value computed as named from `t18_draw( $state, null, null )` with the
// paragraph `wpcpm-report-card__back` taken out.
$t18_on   = array( 'administrator', 'institution' );
$t18_new  = array();
foreach ( $t18_states as $t18_name => $t18_state ) {
	$t18_new[ $t18_name ] = t18_draw( $t18_state, 'institution', $t18_on );
}
$t18_pins = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/semester-report-old-branch-982486be.json' ), true );
// The outcomes the old branch never drew, so it has no pin to hold them to: Approve pressed in the editor saving and
// then not approving, and a second yes to Ask the students while the first is still asking (Scan release 2). Their
// words and tones are held by the checks of those sections and of the outcomes.
// Since 1.123.145 also an Approve pressed over a report that changed since it was read.
$t18_after = array( 'message saved-not-approved', 'message ask-busy', 'message read-again' );
ck( 'Task 23: the old branch\'s pins cover every state this section draws, and nothing else', array_keys( (array) $t18_pins ), array_values( array_diff( array_keys( $t18_states ), $t18_after ) ) );
// The whole view on the real card (Task 23, fix round 1): every state of every reader, each fold open, under the
// Semester reports view's own head (`bin/stubs/view-faults.php`).
$t18_views = array();
foreach ( $t18_new as $t18_name => $t18_drawn ) {
	foreach ( $t18_drawn['pages'] as $t18_page => $t18_html ) {
		$t18_views[ $t18_name . ( 'write' === $t18_page ? '' : ', ' . $t18_page ) ] = (string) preg_replace( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"(?! open)#', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open', $t18_html );
	}
}
ck( 'the whole Semester reports view on the real card, every state: one H1, the headings in order, no id twice, the lede once, no title again', array( wpcpm_view_faults_of( 'Semester reports', $t18_views ), count( array_filter( array_map( 'trim', $t18_views ) ) ) >= 5 ), array( array(), true ) );

// As the dashboard draws it (1 January 2027): the view's head says which report is open, with what `head()` gives it, and
// the card, told so, prints no name of its own and is the same otherwise. A list, a draft asked for by a school and a
// locked school name no report.
$t18_heads = array();
$t18_named = array();
foreach ( $t18_states as $t18_name => $t18_state ) {
	$t18_titled = t18_draw( $t18_state, 'institution', $t18_on, true );
	$t18_own    = $t18_titled['head'] ? WPCPM_UI::item_header( array( 'name_html' => WPCPM_UI::whole( $t18_titled['head']['name'] ), 'level' => 'h2', 'tag' => $t18_titled['head']['tag'], 'facts' => $t18_titled['head']['facts'] ) ) : '';
	$t18_same   = array();
	foreach ( $t18_new[ $t18_name ]['pages'] as $t18_page => $t18_html ) {
		$t18_same[] = t18_mask( '' !== $t18_own ? str_replace( $t18_own, '', $t18_html, $t18_found ) : $t18_html ) === t18_mask( (string) ( $t18_titled['pages'][ $t18_page ] ?? '' ) ) && ( '' === $t18_own || 1 === $t18_found );
	}
	if ( in_array( false, $t18_same, true ) || array_keys( $t18_new[ $t18_name ]['pages'] ) !== array_keys( $t18_titled['pages'] ) ) {
		$t18_heads[] = $t18_name;
	}
	if ( $t18_titled['head'] ) {
		$t18_named[ $t18_name ] = array( $t18_titled['head']['name'], $t18_titled['head']['tag']['words'] );
	}
}
ck( 'under a head that names the report the card names it nowhere and is the same otherwise, and the head says what the card\'s own header says, in every state', $t18_heads, array() );
ck( 'the head names a report where one is open to this reader, and only there', $t18_named, array(
	'Administrator, a draft in the editor, every fold' => array( WPCPM_Cohort::label( $COHORT ), 'Draft' ),
	'Administrator, a refused save kept'               => array( WPCPM_Cohort::label( $COHORT ), 'Draft' ),
	'Administrator, the answers could not be read'     => array( WPCPM_Cohort::label( $COHORT ), 'Draft' ),
	'Administrator, an approved report'                => array( 'January to June 2026', 'Approved' ),
	'Representative, reading an approved report'       => array( 'January to June 2026', 'Approved' ),
	'Tutor, reading an approved report'                => array( 'January to June 2025', 'Approved' ),
) );
ck( 'an address that goes to the card, as the mails\' links do, leaves the head over it in view', 1 === preg_match( '#\.wpcpm-head:has\( \.wpcpm-ui-back \) ~ \#wpcpm-report \{\s*scroll-margin-top: 360px;#', (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/institution.css' ) ), true );

/* ---- the old branch's other callers, and the print document ---- */

// The wp-admin Semester reports tab draws three of this class's renderers (the ask form on each report's row, Draft
// now on each due row, the Draft now picker); the Administrator Dashboard draws Draft now with its return. Each is
// today's under every surface that stays off, the tab's own name among them, with the Institution Dashboard on.
$GLOBALS['inst_rows'][ $A ] = array( 'record_id' => $A, 'name' => 'Uniwersytet Łexample', 'stage' => 'Confirmed' );
$t18_tab_draw = static function () use ( $t18_editing, $R18 ) {
	ob_start();
	WPCPM_Semester_Report_Screen::render_ask_form( $t18_editing );
	WPCPM_Semester_Report_Screen::render_draft_form( $R18, '2023-H1' );
	WPCPM_Semester_Report_Screen::render_draft_picker();
	// The picker offers the current semester and the one before beside those on a roster, the newest of which is 2026-H1.
	// The digest was taken in 2026-H2: the semesters after 2026-H1, one or two by the day, are put back as that one.
	return (string) preg_replace_callback(
		'#(?:<option value="\d{4}-H\d">[^<]*</option>)+#',
		static function ( $list ) {
			preg_match_all( '#<option value="(\d{4}-H\d)">[^<]*</option>#', $list[0], $options, PREG_SET_ORDER );
			$kept = '';
			foreach ( $options as $option ) {
				$kept .= strcmp( $option[1], '2026-H1' ) > 0 ? '' : $option[0];
			}
			return '<option value="2026-H2">' . WPCPM_Cohort::label( '2026-H2' ) . '</option>' . $kept;
		},
		t18_mask( (string) ob_get_clean() )
	);
};
$t18_tab_base = $t18_tab_draw();
$t18_tab_each = array();
foreach ( array( 'institution', 'wpcpm-institutions/reports', '', 'report-cards', 'sponsor', 'wpcpm-institutions/accounts', 'administrator' ) as $t18_surface ) {
	WPCPM_UI::set_live( $t18_on );
	if ( '' !== $t18_surface ) {
		WPCPM_UI::enter( $t18_surface );
	}
	$t18_tab_each[ $t18_surface ] = $t18_tab_draw() === $t18_tab_base;
	if ( '' !== $t18_surface ) {
		WPCPM_UI::leave();
	}
	WPCPM_UI::set_live( null );
}
// Retaken in Scan release 2 (T18_PRINT=1), on purpose: the ask form's button is core's (BRW-03, INS-18) and the picker's
// semester select has its label (INS-04), both pinned in their own checks; every surface still draws the same bytes.
// Retaken once more after the trial: the label and its select sit in a wrapper like the institution's, pinned above.
ck( 'Task 18: the wp-admin tab\'s three renderers print today\'s markup under every surface, the Institution Dashboard on (digest)', array( md5( $t18_tab_base ), array_keys( array_filter( $t18_tab_each, static function ( $same ) { return ! $same; } ) ) ), array( '344b48e53198fd69df15badf9243f5fe', array() ) );

// The print document is untouched: the standalone document the PDF and the browser's print draw, and the copy the
// screen draws under the editor.
$t18_doc = array( t18_mask( WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), true ) ), t18_mask( WPCPM_Semester_Report_Screen::render_document( get_post( $t18_reports['2026-H1'] ), true ) ) );
// Retaken for 1.123.145, on purpose: the semester is not repeated under the title, participation opens with its total and its
// parts and the teams carry a bar, and each section's words stand in a body of their own (pinned with the steps below).
ck( 'Task 18: render_document( $post, true ) is today\'s, byte for byte (digests)', array( md5( t18_old_standard_text( $t18_doc[0] ) ), md5( t18_old_standard_text( $t18_doc[1] ) ) ), array( 'd74e8f689eb661bf9be3bfd0c151e0bb', '3d4d164ec6e473d923df5cf7c8d9e321' ) );
// Fix round 1: on the parts the document's title is an h2 (the view's H1 is the page's one name); every other caller,
// the print route and the PDF among them, names no tag and prints today's h1. The two differ by that tag alone.
$t18_h2_doc = static function ( $id ) {
	return (string) preg_replace( '#^<article class="wpcpm-report-doc"><h1 class="wpcpm-report-doc__title">(.*?)</h1>#', '<article class="wpcpm-report-doc"><h2 class="wpcpm-report-doc__title">$1</h2>', WPCPM_Semester_Report_Screen::render_document( get_post( $id ), false ), 1 );
};
ck(
	'Task 18: the parts\' editor and reading view draw the screen\'s document as today\'s card draws it, its title an h2; render_document() with no tag named is today\'s',
	array(
		has( $t18_new['Administrator, a draft in the editor, every fold']['html'], '<div class="wpcpm-ui-doc">' . $t18_h2_doc( $t18_editing ) . '</div>' ),
		has( $t18_new['Representative, reading an approved report']['html'], '<div class="wpcpm-ui-doc">' . $t18_h2_doc( $t18_reports['2026-H1'] ) . '</div>' ),
		WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), false, 'h2' ) === $t18_h2_doc( $t18_editing ),
		WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), true, 'h1' ) === WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), true ),
		WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), true, 'h3' ) === WPCPM_Semester_Report_Screen::render_document( get_post( $t18_editing ), true ),
	),
	array( true, true, true, true, true )
);
$t18_h1 = array();
foreach ( array( 'Representative, reading an approved report', 'Tutor, reading an approved report', 'Administrator, a draft in the editor, every fold', 'Administrator, a refused save kept', 'Administrator, an approved report', 'Administrator, the answers could not be read' ) as $t18_name ) {
	$t18_h1[ $t18_name ] = substr_count( $t18_new[ $t18_name ]['html'], '<h1' );
}
ck( 'Task 18: one name per page: on the parts a report read or edited prints no h1 of its own, so the view\'s H1 is the page\'s one', $t18_h1, array_fill_keys( array_keys( $t18_h1 ), 0 ) );

/* ---- what each form posts, old branch against new ---- */

/**
 * Every form of a drawing, as a browser sends it: the method, the address, the encoding, the lock and its busy words,
 * the browser question, and each control that posts (a checkbox only when ticked, a text area by its words less the
 * leading line break a browser drops, a submit's own name and value), sorted.
 *
 * @param string $html A drawing.
 * @return array[]
 */
function t18_forms( $html ) {
	$out = array();
	preg_match_all( '#<form\b([^>]*)>(.*?)</form>#s', (string) $html, $forms, PREG_SET_ORDER );
	foreach ( $forms as $form ) {
		$one = array();
		foreach ( array( 'method', 'action', 'enctype', 'data-wpcpm-busy', 'data-wpcpm-confirm' ) as $attr ) {
			$one[ $attr ] = preg_match( '#\s' . $attr . '="([^"]*)"#', $form[1], $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : null;
		}
		$one['once'] = (bool) preg_match( '#\sdata-wpcpm-once(?:[\s>=]|$)#', $form[1] . ' ' );
		// A question on the submit button counts as the form's (the parts may carry it there).
		$one['asks'] = preg_match_all( '#data-wpcpm-confirm="([^"]*)"#', $form[0], $asks ) ? array_map( 'html_entity_decode', $asks[1] ) : array();
		$fields      = array();
		preg_match_all( '#<input\b[^>]*>#', $form[2], $inputs );
		foreach ( $inputs[0] as $input ) {
			if ( ! preg_match( '#\sname="([^"]*)"#', $input, $name ) ) {
				continue;
			}
			$type = preg_match( '#\stype="([^"]*)"#', $input, $t ) ? $t[1] : 'text';
			if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! preg_match( '#\schecked\b#', $input ) ) {
				continue;
			}
			$fields[] = $name[1] . '=' . ( preg_match( '#\svalue="([^"]*)"#', $input, $v ) ? html_entity_decode( $v[1], ENT_QUOTES ) : 'on' );
		}
		preg_match_all( '#<textarea\b[^>]*\sname="([^"]*)"[^>]*>(.*?)</textarea>#s', $form[2], $areas, PREG_SET_ORDER );
		foreach ( $areas as $area ) {
			$words    = html_entity_decode( $area[2], ENT_QUOTES );
			$fields[] = $area[1] . '=' . ( 0 === strpos( $words, "\n" ) ? substr( $words, 1 ) : $words );
		}
		preg_match_all( '#<button\b[^>]*\sname="([^"]*)"[^>]*\svalue="([^"]*)"#', $form[2], $buttons, PREG_SET_ORDER );
		foreach ( $buttons as $button ) {
			$fields[] = 'submit:' . $button[1] . '=' . $button[2];
		}
		sort( $fields );
		$one['fields'] = $fields;
		$out[]         = $one;
	}
	return $out;
}

$t18_posted = array();
foreach ( $t18_states as $t18_name => $t18_state ) {
	if ( in_array( $t18_name, $t18_after, true ) ) {
		continue;
	}
	if ( md5( serialize( t18_forms( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) ) ) ) !== $t18_pins[ $t18_name ]['forms'] ) {
		$t18_posted[] = $t18_name;
	}
}
ck( 'Task 18: in every state, every form on the parts posts what the old branch\'s form posted (pinned at 982486be): method, address, lock, busy words, question, every field and its value, the nonce and the referer', $t18_posted, array() );
$t18_actions = array();
foreach ( array_merge( t18_forms( $t18_new['Administrator, a draft in the editor, every fold']['html'] ), t18_forms( $t18_new['Administrator, the index, eight semesters']['html'] ), t18_forms( $t18_new['Administrator, an approved report']['html'] ) ) as $t18_form ) {
	foreach ( $t18_form['fields'] as $t18_field ) {
		if ( 0 === strpos( $t18_field, 'action=' ) ) {
			$t18_actions[ substr( $t18_field, 7 ) ] = true;
		}
		// Approve is the editor's own submit since Scan release 2: its name and value are what the press posts.
		if ( 0 === strpos( $t18_field, 'submit:action=' ) ) {
			$t18_actions[ substr( $t18_field, 14 ) ] = true;
		}
	}
}
ksort( $t18_actions );
// Draft now (wpcpm_report_draft) is the Administrator Dashboard's and the tab's, asserted above and in its own section;
// the ask form is on a report since 1.123.139, and since 1.123.145 only while somebody is left to ask, which nobody is in
// these states: it is held with the steps below. The six others the view draws are here.
ck( 'Task 18: the checks cover the six other forms the view draws: generate, save, refresh consent, approve, reopen, restore', array_keys( $t18_actions ), array( 'wpcpm_report_approve', 'wpcpm_report_generate', 'wpcpm_report_refresh_consent', 'wpcpm_report_reopen', 'wpcpm_report_restore', 'wpcpm_semester_report_save' ) );
ck( 'Task 18: no form asks a question today, and none does on the parts: Approve and Reopen act at once; since Scan release 2 Approve asks, on its button (INS-16)', array( array_values( array_unique( array_merge( array_column( t18_forms( t18_as_task_18( $t18_new['Administrator, a draft in the editor, every fold']['html'] ) ), 'data-wpcpm-confirm' ), array_merge( ...array_column( t18_forms( $t18_new['Administrator, an approved report']['html'] ), 'asks' ) ) ) ) ), count( array_merge( ...array_column( t18_forms( $t18_new['Administrator, a draft in the editor, every fold']['html'] ), 'asks' ) ) ) ), array( array( null ), 1 ) );
$t18_ed_new = $t18_new['Administrator, a draft in the editor, every fold']['html'];
ck(
	'Task 18: the referer is drawn in each form, as the old branch drew it in each (pinned), and the parts\' nonce carries no id',
	array(
		substr_count( t18_as_task_18( $t18_ed_new ), 'name="_wp_http_referer"' ) === $t18_pins['Administrator, a draft in the editor, every fold']['referers'][0],
		substr_count( $t18_ed_new, 'name="_wp_http_referer"' ) === substr_count( $t18_ed_new, '<form' ),
		substr_count( $t18_ed_new, '<form' ) > 4,
		substr_count( $t18_ed_new, 'id="_wpnonce"' ),
	),
	array( true, true, true, 0 )
);

/* ---- who sees what: the same facts, the same actions, the same policy calls ---- */

/** The words a drawing says, tag by tag, with what only a screen reader hears and the document left out. */
function t18_words( $html ) {
	$words = array();
	foreach ( preg_split( '#<[^>]*>#', t18_card( $html ) ) as $chunk ) {
		$chunk = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( $chunk, ENT_QUOTES ) ) );
		if ( '' !== $chunk ) {
			$words[] = $chunk;
		}
	}
	return $words;
}

/** The card's markup less the document, the text areas' words and what only a screen reader hears. */
function t18_card( $html ) {
	$html = (string) preg_replace( '#<article class="wpcpm-report-doc.*$#s', '', (string) $html );
	$html = (string) preg_replace( '#<span class="screen-reader-text">.*?</span>#s', '', str_replace( '<wbr>', '', $html ) );
	return (string) preg_replace( '#<textarea\b[^>]*>.*?</textarea>#s', '', $html );
}

/** A drawing's words run together with no space and no tag, so a sentence split by a part's span still reads whole. */
function t18_flat( $html ) {
	return (string) preg_replace( '/\s+/', '', html_entity_decode( strip_tags( t18_card( $html ) ), ENT_QUOTES ) );
}

/** Every way a drawing offers onward: each link's words and address, each form's action. */
function t18_offers( $html ) {
	$html   = (string) preg_replace( '#<span class="screen-reader-text">.*?</span>#s', '', (string) $html );
	$offers = array();
	preg_match_all( '#<a\b[^>]*\shref="([^"]*)"[^>]*>(.*?)</a>#s', $html, $links, PREG_SET_ORDER );
	foreach ( $links as $link ) {
		$offers[] = 'link ' . trim( html_entity_decode( strip_tags( $link[2] ), ENT_QUOTES ) ) . ' ' . html_entity_decode( $link[1], ENT_QUOTES );
	}
	foreach ( t18_forms( $html ) as $form ) {
		$offers[] = 'form ' . implode( ' ', array_filter( $form['fields'], static function ( $f ) { return 0 === strpos( $f, 'action=' ) || 0 === strpos( $f, 'report=' ) || 0 === strpos( $f, 'revision=' ) || 0 === strpos( $f, 'cohort=' ); } ) );
	}
	sort( $offers );
	return $offers;
}

// The words today's card says that the parts no longer print, each by design: the card's own head (M22: the view's H1
// "Semester reports" names the page). The words the parts add, each by design: the Decide row's heading.
// Since 1.123.145 a section shows what the records add to it, in place of a sentence that said they do (and that it is
// printed over the words, which it is not) and of how many entries there are.
$t18_dropped = array( 'Semester report', 'This section is read from the program records. What you write below is printed underneath it.' );
$t18_added   = array( 'Decide' );
$t18_lost    = array();
$t18_gained  = array();
$t18_offered = array();
$t18_asked   = array();
foreach ( $t18_states as $t18_name => $t18_state ) {
	if ( in_array( $t18_name, $t18_after, true ) ) {
		continue;
	}
	$t18_was     = $t18_pins[ $t18_name ]['words'];
	$t18_is      = t18_words( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) );
	$t18_was_all = $t18_pins[ $t18_name ]['flat'];
	$t18_is_all  = t18_flat( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) );
	foreach ( $t18_was as $t18_w ) {
		if ( ! in_array( $t18_w, $t18_dropped, true ) && ! preg_match( '/^\d+ entr(?:y is|ies are) generated here\.$/', $t18_w ) && ! has( $t18_is_all, preg_replace( '/\s+/', '', $t18_w ) ) ) {
			$t18_lost[] = $t18_name . ': ' . $t18_w;
		}
	}
	foreach ( $t18_is as $t18_w ) {
		if ( ! in_array( $t18_w, $t18_added, true ) && ! has( $t18_was_all, preg_replace( '/\s+/', '', $t18_w ) ) ) {
			$t18_gained[] = $t18_name . ': ' . $t18_w;
		}
	}
	if ( md5( serialize( t18_offers( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) ) ) ) !== $t18_pins[ $t18_name ]['offers'] ) {
		$t18_offered[] = $t18_name;
	}
	if ( md5( serialize( $t18_new[ $t18_name ]['decisions'] ) ) !== $t18_pins[ $t18_name ]['decisions'] ) {
		$t18_asked[] = $t18_name;
	}
}
ck( 'Task 18: per reader (an Administrator, a representative, a tutor, a locked school), the parts say every fact the old branch said (pinned)', $t18_lost, array() );
ck( 'Task 18: and no fact it did not', $t18_gained, array() );
ck( 'Task 18: and offer the links and the forms it offered (pinned)', $t18_offered, array() );
ck( 'Task 18: after the policy calls it made, with the same arguments, in the same order (pinned)', $t18_asked, array() );
ck(
	'Task 18: only an Administrator is drawn a form: a representative and a tutor read, a locked school is drawn nothing on either branch',
	array(
		has( $t18_new['Representative, the index, six semesters']['html'], '<form' ),
		has( $t18_new['Tutor, reading an approved report']['html'], '<form' ),
		has( $t18_new['Representative, a draft asked for by address']['html'], '<textarea' ),
		$t18_new['Locked school, the representative']['html'],
		$t18_new['Locked school, a report asked for by address']['html'],
		has( $t18_new['Administrator, the index, eight semesters']['html'], '<form' ),
	),
	array( false, false, false, '', '', true )
);

/* ---- the parts' branch ---- */

$t18_ix = $t18_new['Administrator, the index, eight semesters']['html'];
$t18_mx = $t18_new['Representative, the index, six semesters']['html'];
$t18_rd = $t18_new['Representative, reading an approved report']['html'];
$t18_ap = $t18_new['Administrator, an approved report']['html'];
$t18_st = $t18_new['Administrator, a refused save kept']['html'];

ck(
	'Task 18: on the parts the view\'s card is a block with no head of its own (M22) and keeps its anchor, and nothing of today\'s card box',
	array(
		0 === strpos( $t18_ix, '<section class="wpcpm-ui-block" id="wpcpm-report">' ),
		has( $t18_ix, '<details' ),
		has( $t18_ix, 'Semester report<' ),
		has( $t18_ix, 'wpcpm-institution__card' ),
		has( $t18_ix, 'wpcpm-group' ),
		'</section>' === substr( $t18_ix, -10 ),
	),
	array( true, false, false, false, false, true )
);
$t18_lede = 'A semester report is a snapshot of one term: how many students took part, what they worked on, and what they said about it. It names a student only if that student said it may.';
ck(
	'Task 18: an Administrator\'s index: the lede, then a list of rows, each semester named whole, its state a tag (Approved green, Draft neutral), Open a quiet link, Write the first draft a quiet button in its form',
	array(
		has( $t18_ix, '<p class="wpcpm-ui-intro">' . $t18_lede . '</p><ul class="wpcpm-ui-list">' ),
		substr_count( $t18_ix, '<li class="wpcpm-ui-list__row"' ),
		has( $t18_ix, '<span class="wpcpm-ui-list__name"><span class="wpcpm-ui-whole">January to June 2026</span></span><span class="wpcpm-status wpcpm-status--green">Approved</span>' ),
		has( $t18_ix, '<span class="wpcpm-ui-list__name"><span class="wpcpm-ui-whole">July to December 2025</span></span><span class="wpcpm-status">Draft</span>' ),
		has( $t18_ix, '<a class="wpcpm-btn wpcpm-btn--quiet" href="' . esc_url( report_address( '2026-H1', $R18 ) ) . '">Open<span class="screen-reader-text"> January to June 2026</span></a>' ),
		substr_count( $t18_ix, '<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Write the first draft<span class="screen-reader-text"> ' ),
		substr_count( $t18_ix, 'wpcpm-report-card__' ),
	),
	array( true, 8, true, true, true, 2, 0 )
);
ck(
	'Task 18: a school\'s index: one row per report, Approved green with "Approved on" and the day whole as its fact (no day where none is stamped), View and Download PDF quiet links, then each semester being prepared a row of today\'s sentence and no action',
	array(
		substr_count( $t18_mx, '<li class="wpcpm-ui-list__row"' ),
		1 === preg_match( '#<span class="wpcpm-ui-list__name"><span class="wpcpm-ui-whole">January to June 2026</span></span><span class="wpcpm-status wpcpm-status--green">Approved</span><span class="wpcpm-ui-list__facts"><span class="wpcpm-ui-item__fact">Approved on <span class="wpcpm-ui-whole">\{date\}</span></span></span><div class="wpcpm-ui-list__act"><a class="wpcpm-btn wpcpm-btn--quiet" href="[^"]*">View<span class="screen-reader-text"> January to June 2026</span></a><a class="wpcpm-btn wpcpm-btn--quiet" href="[^"]*">Download PDF<span class="screen-reader-text"> January to June 2026</span></a></div>#', t18_mask( $t18_mx ) ),
		has( $t18_mx, '<span class="wpcpm-ui-whole">July to December 2023</span></span><span class="wpcpm-status wpcpm-status--green">Approved</span><span class="wpcpm-ui-list__facts"></span>' ),
		// Fix round 1: named by its semester like every row; today's sentence its muted fact; no tag, no action.
		has( $t18_mx, '<li class="wpcpm-ui-list__row"><div class="wpcpm-ui-list__line"><span class="wpcpm-ui-list__name"><span class="wpcpm-ui-whole">July to December 2025</span></span><span class="wpcpm-ui-list__facts"><span class="wpcpm-ui-item__fact">Your semester report for July to December 2025 is being prepared by the program team.</span></span></div></li>' ),
		substr_count( $t18_mx, 'is being prepared by the program team.' ),
		has( $t18_new['Representative, nothing published yet']['html'], '<p class="wpcpm-ui-list__empty">No semester report has been published for your institution yet.</p>' ),
		has( $t18_mx, 'wpcpm-ui-intro' ),
	),
	array( 6, true, true, true, 2, true, false )
);
ck(
	'Task 18: a report read by the school: named by its item header (an h2 under the view\'s H1, its tag, its facts), Download PDF a secondary button, then the document',
	array(
		1 === preg_match( '#^<section class="wpcpm-ui-block" id="wpcpm-report"><h2 class="wpcpm-ui-item__title"><span class="wpcpm-ui-whole">January to June 2026</span></h2><p class="wpcpm-ui-item__facts"><span class="wpcpm-status wpcpm-status--green">Approved</span><span class="wpcpm-ui-item__run">#', $t18_rd ),
		has( t18_mask( $t18_rd ), '<span class="wpcpm-ui-item__fact">Approved on <span class="wpcpm-ui-whole">{date}</span> by Person 3.</span>' ),
		has( $t18_rd, '<div class="wpcpm-ui-actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="' ),
		has( $t18_rd, '">Download PDF</a></div><div class="wpcpm-ui-doc"><article class="wpcpm-report-doc">' ) && '</article></div></section>' === substr( $t18_rd, -26 ),
		substr_count( strstr( $t18_rd, '<article class="wpcpm-report-doc">', true ), '<h1' ),
		has( $t18_rd, 'Back to the other semesters' ),
	),
	array( true, true, true, true, 0, false )
);
ck(
	'Task 18: the editor: the item header, each section an in-card heading (no legend) with today\'s anchor, each box a text area of the parts with its label, the hide toggle a checkbox alone, Save the report the primary of its form',
	array(
		1 === preg_match( '#^<section class="wpcpm-ui-block" id="wpcpm-report"><h2 class="wpcpm-ui-item__title"><span class="wpcpm-ui-whole">January to June 2026</span></h2><p class="wpcpm-ui-item__facts"><span class="wpcpm-status">Draft</span>#', $t18_ed_new ),
		has( $t18_ed_new, '<legend' ),
		has( $t18_ed_new, '<h3 class="wpcpm-ui-h" id="wpcpm-report-field-overview">Program Overview</h3>' ),
		has( $t18_ed_new, '<label class="wpcpm-ui-field__label" for="wpcpm-report-text-overview">What you want to say here</label><textarea class="wpcpm-ui-field__control wpcpm-ui-field__control--textarea" id="wpcpm-report-text-overview" name="section_text_overview" maxlength="5000" rows="5">' ),
		has( $t18_ed_new, '<input type="checkbox" class="wpcpm-ui-choice__input" id="wpcpm-report-hide-continuing" name="section_hidden_continuing" value="1" checked>' ),
		// Since Scan release 2 (INS-03) Approve follows Save in the form's own row.
		1 === preg_match( '#<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn">Save the report</button><button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="wpcpm_report_approve" data-wpcpm-confirm="[^"]*">Approve this report</button></div></form>#', $t18_ed_new ),
		has( $t18_ed_new, 'wpcpm-report-card__text' ),
		// The document as it prints, last, under an in-card heading, in a block that lets a long word break.
		has( $t18_ed_new, '<h3 class="wpcpm-ui-h">The report as it prints</h3><div class="wpcpm-ui-doc"><article class="wpcpm-report-doc">' ) && '</article></div></section>' === substr( $t18_ed_new, -26 ),
		// No class of today's card on the parts but the outcome's own (none here).
		substr_count( strstr( $t18_ed_new, '<article class="wpcpm-report-doc">', true ), 'wpcpm-report-card__' ),
	),
	array( true, false, true, true, true, true, false, true, 0 )
);
ck(
	'Task 18: the quote picker: the student\'s words a note (never a box), their name, the two questions as checkboxes, the translation a text area with today\'s hint',
	array(
		has( $t18_ed_new, '<h3 class="wpcpm-ui-h">The quotes your students released</h3>' ),
		// Fix round 2: a quotation, as today's card marks it, in the note's look.
		has( $t18_ed_new, '<blockquote class="wpcpm-ui-note">' . $t18_long_word . ' is how the first patch felt.</blockquote>' ),
		has( $t18_ed_new, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted">Lena Exampleunbrokenstudentnamewithfortychars</p>' ) && ! has( $t18_ed_new, '<wbr>' ),
		has( $t18_ed_new, 'name="quote_include_' ) && has( $t18_ed_new, 'name="quote_name_' ),
		has( $t18_ed_new, '<p class="wpcpm-ui-field__hint" id="wpcpm-report-translation-' ),
		substr_count( strstr( $t18_ed_new, '<article class="wpcpm-report-doc">', true ), '<blockquote' ),
	),
	array( true, true, true, true, true, 1 )
);
ck(
	'Task 18: the students\' answers first, before the boxes (since 1.123.139): with nobody left to ask, Check the students\' answers again alone; under the form Print this report alone, then the Decide row: Approve this report (primary), at once; since Scan release 2 a draft has no Decide row, its Approve being the editor\'s',
	array(
		1 === preg_match( '~<h3 class="wpcpm-ui-h">The students&#039; answers</h3><p class="wpcpm-ui-intro wpcpm-report-hint">[^<]*</p><div class="wpcpm-ui-actions"><form [^>]*data-wpcpm-busy="Checking with the program records">.*?<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Check the students&#039; answers again</button></form></div><p [^>]*>.*?</p><form [^>]*data-wpcpm-busy="Saving">.*?</form><div class="wpcpm-ui-actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="[^"]*">Print this report</a></div>~s', $t18_ed_new ),
		1 === preg_match( '#<div class="wpcpm-ui-decide" id="wpcpm-decide-report-\d+"><h3 class="wpcpm-ui-h">Decide</h3><div class="wpcpm-ui-actions"><form [^>]*>.*?<button type="submit" class="wpcpm-btn">Approve this report</button></form></div></div>#s', t18_as_task_18( $t18_ed_new ) ) && ! has( $t18_ed_new, 'wpcpm-ui-decide' ),
		1 === preg_match( '#<h3 class="wpcpm-ui-h">Decide</h3><div class="wpcpm-ui-actions"><form [^>]*>.*?<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Reopen for editing</button></form></div></div>#s', $t18_ap ),
		has( $t18_ap, 'Approve this report' ),
		has( $t18_ap, '<textarea' ),
	),
	array( true, true, true, false, false )
);
ck(
	'Task 18: the earlier versions an inner fold: each a row, its day whole, its author, Put this version back its quiet action',
	array(
		has( $t18_ed_new, '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"><summary class="wpcpm-ui-fold__head"><span class="wpcpm-ui-fold__lead"><span class="wpcpm-ui-fold__title">Earlier versions of this report</span></span>' ),
		substr_count( $t18_ed_new, '>Put this version back<' ),
		has( t18_mask( $t18_ed_new ), '<span class="wpcpm-ui-list__name"><span class="wpcpm-ui-whole">{date}</span> by Person 5</span>' ),
		has( $t18_ed_new, ' by somebody who has left</span>' ),
		has( $t18_ed_new, '<button type="submit" class="wpcpm-btn wpcpm-btn--quiet">Put this version back' ),
	),
	array( true, 3, true, true, true )
);
ck(
	'Task 18: a refused save: the outcome by the shared renderer, then the stash sentence, then the kept words in their box',
	array(
		has( $t18_st, '<p class="wpcpm-report-card__message wpcpm-report-card__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>Someone at your institution saved this report after you opened it.' ),
		has( $t18_st, '<p class="wpcpm-ui-intro wpcpm-report-hint">The words below are the ones you last sent, which were not saved because a colleague had saved this report in the meantime. Read what they wrote, above, then save again to keep yours.</p>' ),
		has( $t18_st, 'Words a colleague&#039;s save refused, with ' . $t18_long_word . ' in them.</textarea>' ),
	),
	array( true, true, true )
);
ck(
	'Task 18: the answers could not be read: today\'s sentence in words, no quote drawn',
	array(
		has( $t18_new['Administrator, the answers could not be read']['html'], '<p class="wpcpm-ui-intro">The students&#039; answers could not be read just now, so nothing is shown here. Nothing has been changed. Try again shortly.</p>' ),
		has( $t18_new['Administrator, the answers could not be read']['html'], 'name="quote_include_' ),
	),
	array( true, false )
);
$t18_messages = array();
foreach ( array_keys( WPCPM_Semester_Report_Screen::messages() ) as $t18_key ) {
	$t18_html = $t18_new[ 'message ' . $t18_key ]['html'];
	$t18_tone = WPCPM_Semester_Report_Screen::tone_for( $t18_key );
	if ( ! has( $t18_html, '<section class="wpcpm-ui-block" id="wpcpm-report"><p class="wpcpm-report-card__message wpcpm-report-card__message--' . $t18_tone . ' is-' . $t18_tone . '" role="' . ( 'error' === $t18_tone ? 'alert' : 'status' ) . '" tabindex="-1" data-wpcpm-card-message>' ) ) {
		$t18_messages[] = $t18_key;
	}
}
ck( 'Task 18: every outcome is printed first in the block by the shared renderer, in the tone the class\'s map gives it', $t18_messages, array() );

/* ---- hostile words ---- */

// Every value a person can type that the card prints: a student's name and their released words (the snapshot keeps
// both), the school's own words in a section and a translation, and the name of an Administrator who saved a version.
$F18     = 'recINSTF000000006';
$t18_bad = 'Eve <script>alert(1)</script> "Q" & Co';
$GLOBALS['inst_rows'][ $F18 ]    = array( 'record_id' => $F18, 'name' => 'Example "F" & <b>Co</b>', 'stage' => 'Confirmed' );
$GLOBALS['index'][ $F18 ]        = array( 'read' => 1756900006, 'rows' => array( 'recSTUF0000000001' => row( 'recSTUF0000000001', $t18_bad, 'In Sensei', '2026-02-16', array( 'email' => 'eve@example.test', 'email_key' => 'eve@example.test', 'institution' => $F18 ) ) ) );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBF0000000001', 'eve@example.test', $t18_bad, array( $F18 ), 'Yes, with my name', 'Yes, with my name', 'I said <script>alert(2)</script> "loud" & <i>clear</i>.' );
$GLOBALS['transients']           = array();
$t18_hostile                     = (int) WPCPM_Semester_Report::generate( $F18, $COHORT );
update_post_meta( $t18_hostile, WPCPM_Semester_Report::META_SECTIONS, array( 'overview' => array( 'text' => 'Ours <script>alert(3)</script> "x" & <b>y</b>', 'hidden' => false ) ) );
update_post_meta( $t18_hostile, WPCPM_Semester_Report::META_CHOICES, array( report_id_of( 'eve@example.test' ) => array( 'include' => true, 'show_name' => true, 'translation' => 'Ours <script>alert(4)</script> "t" & <i>u</i>' ) ) );
$GLOBALS['user_names'][66] = 'Admin <script>alert(5)</script> "A" & <b>B</b>';
$GLOBALS['revisions_of'][ $t18_hostile ] = array( get_post( wp_insert_post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $t18_hostile, 'post_author' => 66 ) ) ) );
$t18_hs    = $t18_admin + array( 'record' => $F18, 'cohort' => $COHORT );
$t18_h_new = t18_draw( $t18_hs, 'institution', $t18_on )['html'];

// Fix round 2: the header's "Approved on ... by" path, with a hostile Administrator's name, drawn for the Administrator
// (the editor of an approved report) and for the school (reading it). Approved after the draft's drawings above, so
// their digests stand.
WPCPM_Semester_Report::approve( get_post( $t18_hostile ), 66 );
$t18_ha     = $t18_admin + array( 'record' => $F18, 'cohort' => $COHORT );
$t18_hr     = array( 'manage' => false, 'acting' => $F18, 'uid' => 21, 'record' => $F18, 'cohort' => $COHORT );
$t18_ha_new = t18_draw( $t18_ha, 'institution', $t18_on )['html'];
$t18_hr_new = t18_draw( $t18_hr, 'institution', $t18_on )['html'];
// What the old branch posted and offered in these three drawings, read from the class at 982486be (the last commit
// that held it) before it was deleted (Task 23): md5 of `t18_forms()` and of `t18_offers()` of the drawing with no
// surface named, its way back (`wpcpm-report-card__back`) taken out, masked with `t18_mask()`. To reproduce: this
// suite against `git archive 982486be`, the draft's taken before it is approved.
$t18_hostile_pins = array(
	'a draft, the Administrator'      => array( 'a24bd9e6907113f6e7c1febad288ff6d', 'ded1ecc8f58e7367832a1fb6e25c5964' ),
	'approved, the Administrator'     => array( '52a50d3c1bf62a5a55e5b930a3bba2b0', '78e1b48858503f5198b4d584bbd4278c' ),
	'approved, the school reading it' => array( '40cd750bba9870f18aada2478b24840a', 'a58dd0ff421d43f8f16227fc7f0274f3' ),
);

/**
 * What escaping gone wrong would leave, value by value: each value the card prints (outside the document) must be there
 * escaped once; no tag of theirs anywhere on the drawing, the document included; no attribute broken; nothing escaped
 * twice.
 *
 * @param string   $html   A drawing.
 * @param string[] $values The hostile values the card prints, by what they are.
 * @return array
 */
function t18_escaping( $html, array $values ) {
	$all  = str_replace( '<wbr>', '', (string) $html );
	$card = (string) preg_replace( '#<article class="wpcpm-report-doc.*$#s', '', $all );
	preg_match_all( '#<(/?)([a-zA-Z][a-zA-Z0-9-]*)\b([^>]*)>#', $all, $tags, PREG_SET_ORDER );
	$theirs = array();
	$broken = 0;
	foreach ( $tags as $tag ) {
		if ( in_array( strtolower( $tag[2] ), array( 'script', 'b', 'i' ), true ) ) {
			$theirs[] = $tag[2];
		}
		if ( 0 !== substr_count( $tag[3], '"' ) % 2 ) {
			++$broken;
		}
	}
	$printed = array();
	foreach ( $values as $what => $value ) {
		$printed[ $what ] = has( $card, htmlspecialchars( $value, ENT_QUOTES ) );
	}
	return array(
		'printed' => $printed,
		'theirs'  => array_values( array_unique( $theirs ) ),
		'broken'  => $broken,
		'twice'   => (bool) preg_match( '#&amp;(?:amp|lt|gt|quot|\#0?39);#', $all ),
	);
}
$t18_want = static function ( array $values ) {
	return array( 'printed' => array_fill_keys( array_keys( $values ), true ), 'theirs' => array(), 'broken' => 0, 'twice' => false );
};
$t18_v_draft    = array(
	'the student\'s name'     => $t18_bad,
	'their released words'    => 'I said <script>alert(2)</script> "loud" & <i>clear</i>.',
	'the school\'s own words' => 'Ours <script>alert(3)</script> "x" & <b>y</b>',
	'the translation'         => 'Ours <script>alert(4)</script> "t" & <i>u</i>',
	'who saved a version'     => $GLOBALS['user_names'][66],
);
$t18_v_approved = array(
	'who approved it'     => $GLOBALS['user_names'][66],
	'who saved a version' => $GLOBALS['user_names'][66],
);
$t18_v_reading  = array( 'who approved it' => $GLOBALS['user_names'][66] );
ck( 'Task 18: hostile words, a draft in the editor: each value printed escaped once, no tag of theirs, no attribute broken', t18_escaping( $t18_h_new, $t18_v_draft ), $t18_want( $t18_v_draft ) );
ck( 'Task 18: hostile words, approved by a hostile name, the Administrator\'s editor: the same', t18_escaping( $t18_ha_new, $t18_v_approved ), $t18_want( $t18_v_approved ) );
ck( 'Task 18: hostile words, approved by a hostile name, the school reading it: the same', t18_escaping( $t18_hr_new, $t18_v_reading ), $t18_want( $t18_v_reading ) );
ck( 'Task 18: hostile words, the parts post what the old branch posted and offer what it offered (pinned at 982486be), a draft and an approved report, for an Administrator and for the school', array(
	'a draft, the Administrator'      => array( md5( serialize( t18_forms( t18_mask( t18_as_task_18( $t18_h_new ) ) ) ) ), md5( serialize( t18_offers( t18_mask( t18_as_task_18( $t18_h_new ) ) ) ) ) ),
	'approved, the Administrator'     => array( md5( serialize( t18_forms( t18_mask( t18_as_task_18( $t18_ha_new ) ) ) ) ), md5( serialize( t18_offers( t18_mask( t18_as_task_18( $t18_ha_new ) ) ) ) ) ),
	'approved, the school reading it' => array( md5( serialize( t18_forms( t18_mask( $t18_hr_new ) ) ) ), md5( serialize( t18_offers( t18_mask( $t18_hr_new ) ) ) ) ),
), $t18_hostile_pins );

// T18_PRINT=1 prints the digests this section pins of the surfaces that keep their old markup (the wp-admin tab's three
// renderers and the printed document), to retake them from a base on purpose. The card's own pins are the old branch's,
// read at 982486be into `bin/fixtures/semester-report-old-branch-982486be.json` and `$t18_hostile_pins`, and are not
// retaken from this tree.
if ( getenv( 'T18_PRINT' ) ) {
	var_export( array( 'tab' => md5( $t18_tab_base ), 'doc' => array( md5( $t18_doc[0] ), md5( $t18_doc[1] ) ) ) );
	echo "\n";
}

/* ---- the document's title on the parts ---- */

// Fix rounds 2 and 3: the theme's global styles dress h1 and h2 apart (theme.json: letter spacing -0.02em and -0.01em;
// size, weight and line height too, which the title's own class sets). On the parts the title is an h2, so the title,
// named by its class inside the parts' wrapper, keeps the h1's letter spacing: it reads as today's. The rule lives with
// the title's own rules in report-print.css, after its last line and outside any media block; parts.css holds none.
$t18_print_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/report-print.css' );
$t18_parts_css = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/parts.css' );
$t18_spacing   = ".wpcpm-ui-doc .wpcpm-report-doc__title {\n\tletter-spacing: -0.02em;\n}\n";
ck(
	'Task 18: the document\'s title, named, keeps the theme\'s h1 letter spacing in the parts\' wrapper; the rule ends report-print.css, outside any media block; parts.css finds nothing by position',
	array(
		$t18_spacing === substr( $t18_print_css, -strlen( $t18_spacing ) ),
		has( $t18_parts_css, 'letter-spacing: -0.02em' ),
		has( $t18_parts_css, '.wpcpm-ui-doc > * > :first-child' ),
	),
	array( true, false, false )
);

/* ---- printing the page ---- */

// Fix round 2: on the parts the lines that are a control's hint (the stash sentence, the sentence about asking) carry
// `wpcpm-report-hint`, which the print sheet hides; the lines today's print keeps (the index's lede, "There is no report
// for %s yet.", the note on an approved report) carry none.
$t18_ap_html = $t18_new['Administrator, an approved report']['html'];
ck(
	'Task 18: the hint lines carry the print sheet\'s class, the lines today\'s print keeps do not',
	array(
		has( $t18_new['Administrator, a refused save kept']['html'], '<p class="wpcpm-ui-intro wpcpm-report-hint">The words below are the ones you last sent' ),
		has( $t18_ed_new, '<p class="wpcpm-ui-intro wpcpm-ui-intro--muted wpcpm-report-hint">Ask the students sends one email' ),
		has( $t18_new['Administrator, a semester with no report asked for']['html'], '<p class="wpcpm-ui-intro">A semester report is a snapshot of one term' ),
		has( $t18_new['Administrator, a semester with no report asked for']['html'], '<p class="wpcpm-ui-intro">There is no report for January to June 2023 yet.</p>' ),
		has( $t18_ap_html, '<p class="wpcpm-ui-intro">This report is approved and the institution can read it. Reopen it to change anything.</p>' ),
		substr_count( $t18_ix . $t18_mx . $t18_rd, 'wpcpm-report-hint' ),
	),
	array( true, true, true, true, true, 0 )
);

// Fix round 1: Ctrl-P on the dashboard prints the document, as today's sheet makes it do for today's card by its old
// classes: the parts' controls this view draws are hidden for print too, by rules scoped to the view's block and added
// after the sheet's own. The old card's own rules went with its old branch (Task 23, fix round 1); the document's own
// rules, which the printed page and the sponsors' report files read too (`STYLE_FILE`), are the ones the sheet held at
// 982486be, rule for rule (`t23_doc_rules()`: every rule naming `wpcpm-report-doc` or `wpcpm-report-print`, in order,
// with its media block; the digest is that function run on the sheet at 982486be).
/**
 * The document's own rules of a sheet, comments out and whitespace collapsed, in order, each with its media block.
 *
 * @param string $css The sheet.
 * @return string[]
 */
function t23_doc_rules( $css ) {
	return t23_rules_naming( $css, array( 'wpcpm-report-doc', 'wpcpm-report-print' ) );
}

/**
 * The rules of a sheet that name one of some class stems, comments out and whitespace collapsed, in order, each with
 * its media block; a selector list keeps only its selectors that name one.
 *
 * @param string   $css   The sheet.
 * @param string[] $stems The class stems.
 * @return string[]
 */
function t23_rules_naming( $css, array $stems ) {
	$names = static function ( $sel ) use ( $stems ) {
		foreach ( $stems as $stem ) {
			if ( false !== strpos( $sel, $stem ) ) {
				return true;
			}
		}
		return false;
	};
	$css   = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
	$css   = (string) preg_replace( '/\s+/', ' ', $css );
	$out   = array();
	$media = '';
	$depth = 0;
	$buf   = '';
	$len   = strlen( $css );
	for ( $i = 0; $i < $len; $i++ ) {
		$c = $css[ $i ];
		if ( '{' === $c ) {
			$sel = trim( $buf );
			$buf = '';
			if ( 0 === strpos( $sel, '@' . 'media' ) ) { $media = $sel; $depth++; continue; } // Split: the fixtures suite reads a quoted @word as a handle.
			$end = strpos( $css, '}', $i );
			$decl = trim( substr( $css, $i + 1, $end - $i - 1 ) );
			if ( $names( $sel ) ) {
				$keep = implode( ', ', array_filter( array_map( 'trim', explode( ',', $sel ) ), $names ) );
				$out[] = ( $depth ? $media . ' ' : '' ) . $keep . ' {' . $decl . '}';
			}
			$i = $end;
			continue;
		}
		if ( '}' === $c ) { $depth = max( 0, $depth - 1 ); $media = ''; $buf = ''; continue; }
		$buf .= $c;
	}
	return $out;
}
$t18_sheet  = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'assets/css/report-print.css' );
$t18_marker = '/* The Institution Dashboard\'s Semester reports view on the shared parts';
$t18_at     = strpos( $t18_sheet, $t18_marker );
$t18_added  = false === $t18_at ? '' : substr( $t18_sheet, $t18_at );
preg_match_all( '#([^{}]+)\{\s*display:\s*none;\s*\}#', (string) preg_replace( '#/\*.*?\*/#s', '', $t18_added ), $t18_rules );
$t18_hidden = array();
foreach ( $t18_rules[1] as $t18_list ) {
	foreach ( explode( ',', $t18_list ) as $t18_sel ) {
		$t18_sel = trim( (string) preg_replace( '#^@media print\s*\{#', '', trim( $t18_sel ) ) );
		if ( '' !== $t18_sel ) {
			$t18_hidden[] = $t18_sel;
		}
	}
}
ck(
	'Task 18: the print sheet\'s document rules are the ones pinned, rule for rule, the old card\'s two kept rules are too, and the additions hide the parts\' controls of this view alone and, with a report open, the frame and the view\'s head around it (Task 28, W8)',
	array(
		md5( serialize( t23_doc_rules( $t18_sheet ) ) ),
		t23_rules_naming( $t18_sheet, array( 'wpcpm-report-card' ) ),
		$t18_hidden,
		0 === strpos( trim( (string) preg_replace( '#/\*.*?\*/#s', '', $t18_added ) ), '@media print {' ),
	),
	array(
		// Retaken for 1.123.145, on purpose: the total, the bars, a section's name beside its words, the names in columns.
		'9c160a0e49d508900750481dbb7dfb77',
		// The old card's rules the sheet keeps, as the sheet held them at 982486be: the outcome's shape on the screen, and
		// the outcome hidden when the page is printed (Ctrl-P prints the report, not the message about it). The two the
		// sheet also held there for wp-admin's forms (`__action`, `__generate`) dressed a page that never loads it, and
		// went in Task 23, fix round 2.
		array(
			// Since 1.123.177 its look is every outcome's (bin/test-card-message.php); the sheet keeps the space under it.
			'.wpcpm-report-card__message {margin: 0 0 1.5em;}',
			'@media print .wpcpm-report-card__message {display: none;}',
		),
		array(
			'#wpcpm-report.wpcpm-ui-block form',
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-actions',
			// 1.123.145: and the three steps of a report being written.
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-steps',
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-decide',
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-fold',
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-report-hint',
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-h',
			// 1.123.145: and the row of links to a draft's two pages.
			'#wpcpm-report.wpcpm-ui-block > .wpcpm-ui-pages',
			// Task 28, W8: and with the report's document on the page, the page around it: the frame's bar, its menu and
			// the view's head (bin/test-ui-layout.php draws it in print media).
			'.wpcpm-frame:has( #wpcpm-report.wpcpm-ui-block .wpcpm-ui-doc ) > .wpcpm-frame__bar',
			'.wpcpm-frame:has( #wpcpm-report.wpcpm-ui-block .wpcpm-ui-doc ) > .wpcpm-frame__body > .wpcpm-frame__menu',
			'.wpcpm-frame:has( #wpcpm-report.wpcpm-ui-block .wpcpm-ui-doc ) .wpcpm-institution > .wpcpm-head',
			// Task 28 fix round 2, X4: and the account prompt the root draws above the head.
			'.wpcpm-frame:has( #wpcpm-report.wpcpm-ui-block .wpcpm-ui-doc ) .wpcpm-institution > .wpcpm-2fa',
		),
		true,
	)
);

/* ==== Write, and As it prints: a draft being written, on two pages (1.123.145) ==== */

echo "\n=== Write, and As it prints (1.123.145) ===\n";

$GLOBALS['members']    = array();
$GLOBALS['fail_table'] = '';
$GLOBALS['transients'] = array();
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['uid']        = 3;
$sp_uid  = 3;
$sp_post = $t18_editing;
$sp_url  = 'https://example.test/institution-dashboard/?wpcpm_view=reports&wpcpm_page=';
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
/** The row of links: each one's words, whether it is the page shown, its address. */
$sp_row = static function ( $html ) {
	return preg_match( '#<nav class="wpcpm-ui-pages" aria-label="([^"]*)">(.*?)</nav>#s', $html, $nav ) && preg_match_all( '#<a href="([^"]*)"( aria-current="page")?[^>]*>([^<]*)#', $nav[2], $l, PREG_SET_ORDER )
		? array( $nav[1], array_map( static function ( $a ) { return array( $a[3], '' !== $a[2], html_entity_decode( $a[1], ENT_QUOTES ) ); }, $l ) ) : array();
};
/** The parts a page holds: the students' answers, the save form, Print this report, the earlier versions, the document, the report's name. */
$sp_parts = static function ( $html ) {
	return array_map( static function ( $needle ) use ( $html ) { return substr_count( $html, $needle ); }, array( 'answers</h3>', '>Save the report</button>', '>Print this report</a>', '>Earlier versions of this report<', '<article class="wpcpm-report-doc">', '<h2 class="wpcpm-ui-item__title">' ) );
};
/** The folds of Write: id to its title, the closed line's words, its tag when it shows one, whether it is open. */
$sp_folds = static function ( $html ) {
	preg_match_all( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"( open)? id="wpcpm-report-([a-z-]+)"[^>]*><summary[^>]*>(.*?)</summary>#s', $html, $m, PREG_SET_ORDER );
	$out = array();
	foreach ( $m as $f ) {
		$out[ $f[2] ] = array(
			preg_match( '#<span class="wpcpm-ui-fold__title">(.*?)</span>#s', $f[3], $t ) ? html_entity_decode( $t[1], ENT_QUOTES ) : '',
			preg_match( '#<span class="wpcpm-ui-fold__second">(.*?)</span>#s', $f[3], $s ) ? html_entity_decode( $s[1], ENT_QUOTES ) : '',
			(bool) preg_match( '#<span class="wpcpm-report-left-out">#', $f[3] ),
			'' !== $f[1],
		);
	}
	return $out;
};
$sp_write  = page_html( $A, $COHORT );
$sp_prints = page_html( $A, $COHORT, 'prints' );
$sp_links  = static function ( $shown ) use ( $sp_url, $COHORT, $A ) {
	return array( array( 'Write', 'write' === $shown, $sp_url . 'write&wpcpm_report=' . $COHORT . '&wpcpm_institution_view=' . $A ), array( 'As it prints', 'prints' === $shown, $sp_url . 'prints&wpcpm_report=' . $COHORT . '&wpcpm_institution_view=' . $A ) );
};
ck( 'a draft an Administrator writes has a row of two links, named for the report, each with the semester and the school; Write is shown when the address names no page', array( $sp_row( $sp_write ), $sp_row( $sp_prints ) ), array( array( 'January to June 2026', $sp_links( 'write' ) ), array( 'January to June 2026', $sp_links( 'prints' ) ) ) );
ck( 'a page that does not exist is Write', array( page_html( $A, $COHORT, 'nonsense' ) === $sp_write, page_html( $A, $COHORT, 'write' ) === $sp_write ), array( true, true ) );
ck( 'the row stands under the report\'s name and state, on both', array( preg_match( '#^<section class="wpcpm-ui-block" id="wpcpm-report"><h2 .*?</h2><p class="wpcpm-ui-item__facts">.*?</p><nav class="wpcpm-ui-pages"#s', $sp_write ), preg_match( '#^<section class="wpcpm-ui-block" id="wpcpm-report"><h2 .*?</h2><p class="wpcpm-ui-item__facts">.*?</p><nav class="wpcpm-ui-pages"#s', $sp_prints ) ), array( 1, 1 ) );
ck( 'Write holds the students\' answers, the form and the earlier versions; As it prints the document and Print this report', array( $sp_parts( $sp_write ), $sp_parts( $sp_prints ) ), array( array( 1, 1, 0, 1, 0, 1 ), array( 0, 0, 1, 0, 1, 1 ) ) );
ck( 'As it prints says that it is what was saved, in a line the paper leaves out, and draws the document the print link draws', array(
	has( $sp_prints, '<p class="wpcpm-ui-intro wpcpm-report-hint">This is the report as it was last saved. What you type on Write and have not saved is not in it.</p>' ),
	has( $sp_prints, $t18_h2_doc( $sp_post ) ),
	has( $sp_write, 'as it was last saved' ),
), array( true, true, false ) );

// Who has one page: an approved report's readers, all of them, whatever the address asks.
$sp_one = array();
foreach ( array( '', 'write', 'prints' ) as $sp_page ) {
	$sp_html  = page_html( $R18, '2026-H1', $sp_page );
	$sp_one[] = array( $sp_row( $sp_html ), $sp_parts( $sp_html )[4] );
}
ck( 'an approved report is one page, with the document on it', $sp_one, array_fill( 0, 3, array( array(), 1 ) ) );
$GLOBALS['manage'] = false;
$GLOBALS['acting'] = $A;
$GLOBALS['uid']    = 21;
$sp_school = array( page_html( $A, $COHORT ), page_html( $A, $COHORT, 'write' ), page_html( $A, $COHORT, 'prints' ) );
$GLOBALS['manage'] = true;
$GLOBALS['acting'] = '';
$GLOBALS['uid']    = 3;
ck( 'a representative who asks for either page of a draft is drawn neither, nor told that there are two', array( array_filter( array_map( $sp_row, $sp_school ) ), array_filter( $sp_school, static function ( $h ) { return has( $h, '<textarea' ) || has( $h, 'wpcpm-report-doc' ); } ), count( array_unique( $sp_school ) ) ), array( array(), array(), 1 ) );

// Each section a fold, with its first words on the closed line.
$sp_sections = get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true );
$sp_long     = "  Zażółć   gęślą\njaźń, " . str_repeat( 'example ', 20 ) . 'end.';
update_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, array(
	'overview'      => array( 'text' => $sp_long, 'hidden' => false ),
	'participation' => array( 'text' => 'Ten students <b>took part</b>.', 'hidden' => true ),
	'continuing'    => array( 'text' => '', 'hidden' => false ),
	'ahead'         => array( 'text' => str_repeat( 'x', 200 ), 'hidden' => false ),
	'feedback'      => array( 'text' => str_repeat( 'example ', 9 ) . 'end. Another sentence after it.', 'hidden' => false ),
) );
$sp_html  = page_html( $A, $COHORT );
$sp_drawn = $sp_folds( $sp_html );
$sp_want  = array();
foreach ( WPCPM_Semester_Report::sections() as $sp_key => $sp_section ) {
	$sp_want[] = 'field-' . $sp_key;
	if ( 'feedback' === $sp_key ) {
		$sp_want[] = 'quotes';
	}
}
ck( 'every section is a fold of its own at its old anchor, in the report\'s order, the quotes after the feedback, none open', array( array_keys( $sp_drawn ), array_filter( array_column( $sp_drawn, 3 ) ), array_column( $sp_drawn, 0 ) ), array( $sp_want, array(), array( 'Program Overview', 'Participation', 'Contribution Teams', 'Student Projects and Blogs', 'Recognition and Events', 'Continuing Engagement', 'Student Feedback', 'The quotes your students released', 'Looking Ahead' ) ) );
ck( 'the closed line: the first words, in whole words, on one line, cut in no letter; a word longer than the line is cut; a sentence that ends at the cut has one mark after it, not two; nothing written is said; a section left out says it', array( $sp_drawn['field-overview'], $sp_drawn['field-participation'], $sp_drawn['field-continuing'], $sp_drawn['field-ahead'], $sp_drawn['field-feedback'] ), array(
	array( 'Program Overview', 'Zażółć gęślą jaźń, example example example example example example example…', false, false ),
	array( 'Participation', 'Ten students <b>took part</b>.', true, false ),
	array( 'Continuing Engagement', 'Empty, so it stays out of the report', false, false ),
	array( 'Looking Ahead', str_repeat( 'x', 80 ) . '…', false, false ),
	array( 'Student Feedback', str_repeat( 'example ', 9 ) . 'end…', false, false ),
) );
ck( 'a section nobody has saved shows the words its box opens with', $sp_drawn['field-projects'][1] ?? $sp_drawn, 'Every student listed below asked to appear here. The links go to work they…' );
ck( 'the quotes\' closed line says how many there are', $sp_drawn['quotes'][1], '1 quote' );
ck( 'the words and the tag hold what the script changes them to', array( substr_count( $sp_html, 'data-wpcpm-nothing="Filled from the program records. You can add to it"' ) + substr_count( $sp_html, 'data-wpcpm-nothing="Empty, so it stays out of the report"' ), substr_count( $sp_html, '<span class="wpcpm-report-left-out" hidden>' ), substr_count( $sp_html, '<span class="wpcpm-report-left-out">' ) ), array( 8, 7, 1 ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, $sp_sections );

// A refused save: what was typed is in the box, and its fold is open. The others stay closed.
$sp_fields                          = form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
$sp_fields['section_text_ahead']    = 'Typed while a colleague saved.';
$sp_fields['section_hidden_recognition'] = '1';
$sp_stale             = $sp_fields;
$sp_stale['modified'] = '2001-01-01 00:00:00';
$sp_to = static function ( $action, array $fields ) { $GLOBALS['flash'] = array(); $_POST = $fields; $_GET = array(); $GLOBALS['redirect'] = null; run_handler( $action ); return array( $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ]['status'] ?? null, (string) ( $GLOBALS['redirect'] ?? $GLOBALS['redirected'] ?? '' ) ); };
$sp_home  = 'https://example.test/institution-dashboard/?wpcpm_view=reports&wpcpm_report=' . $COHORT . '&wpcpm_institution_view=' . $A . '#wpcpm-report';
$sp_went  = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $sp_stale );
ck( 'a save a colleague\'s overtook comes back to the report, which opens on Write', $sp_went, array( 'stale', $sp_home ) );
$sp_html = page_html( $A, $COHORT );
$sp_open = array_keys( array_filter( $sp_folds( $sp_html ), static function ( $f ) { return $f[3]; } ) );
ck( 'the error is over the boxes, and says where to read what the colleague wrote', array( has( $sp_html, 'your words are in the boxes on Write, and the version that was saved is on As it prints.' ), has( $sp_html, 'Read what they wrote on As it prints, then save again to keep yours.' ), strpos( $sp_html, 'your words are in the boxes' ) < strpos( $sp_html, 'id="wpcpm-report-field-overview"' ) ), array( true, true, true ) );
ck( 'the folds that hold what was typed or ticked are open, the others closed', array( $sp_open, has( $sp_html, 'Typed while a colleague saved.</textarea>' ) ), array( array( 'field-recognition', 'field-ahead' ), true ) );
ck( 'the closed line of one reads as its box does', array( $sp_folds( $sp_html )['field-ahead'][1], $sp_folds( $sp_html )['field-recognition'][2] ), array( 'Typed while a colleague saved.', true ) );
$sp_html = page_html( $A, $COHORT, 'prints' );
ck( 'As it prints, read before saving again, shows what the colleague saved, and the words still wait on Write', array( has( $sp_html, 'Typed while a colleague saved.' ), has( page_html( $A, $COHORT ), 'Typed while a colleague saved.</textarea>' ) ), array( false, true ) );
$GLOBALS['flash'] = array( WPCPM_Semester_Report_Screen::FLASH => array( 'status' => 'stale' ) );
ck( 'and the refusal is not lost when As it prints is the page opened next', has( page_html( $A, $COHORT, 'prints' ), 'Nothing you sent was lost' ), true );
$GLOBALS['flash'] = array();
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );

// Every press of the two pages comes back to Write: its address names no page.
$sp_saved = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'] );
ck( 'a save comes back to Write, which says so', array( $sp_saved, has( page_html( $A, $COHORT ), 'Saved.' ) ), array( array( 'saved', $sp_home ), true ) );
$GLOBALS['flash'] = array();

// What the script asks with: the question, on the form that holds the typing; typing handed back once counts as unsaved.
$sp_form = static function ( $html ) { return preg_match( '#<form [^>]*data-wpcpm-busy="Saving"[^>]*>#', $html, $m ) ? $m[0] : ''; };
$sp_ask  = 'data-wpcpm-leave="You have words here that are not saved. Leave without saving them?"';
ck( 'the save form carries the question asked on leaving with unsaved words, and no other form does', array( has( $sp_form( $sp_write ), $sp_ask ), substr_count( $sp_write, 'data-wpcpm-leave=' ), has( $sp_form( $sp_write ), 'data-wpcpm-unsaved-now' ), has( $sp_prints, 'data-wpcpm-leave' ) ), array( true, 1, false, false ) );
update_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH, array( 'report' => $sp_post, 'at' => time(), 'why' => 'asked', 'modified' => '', 'sections' => array( 'ahead' => array( 'text' => 'Typed before the question.', 'hidden' => false ) ), 'choices' => array() ) );
$sp_html  = page_html( $A, $COHORT, 'prints' );
$sp_kept  = get_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH, true )['why'] ?? null;
$sp_html2 = page_html( $A, $COHORT );
ck( 'typing kept for the question page\'s link back is not spent by As it prints; Write takes it, in an open fold, and counts it as unsaved', array( has( $sp_html, 'Typed before the question.' ), $sp_kept, has( $sp_html2, 'Typed before the question.</textarea>' ), $sp_folds( $sp_html2 )['field-ahead'][3], has( $sp_form( $sp_html2 ), 'data-wpcpm-unsaved-now' ) ), array( false, 'asked', true, true, true ) );
$GLOBALS['enqueued_scripts'] = array();
page_html( $A, $COHORT, 'prints' );
$sp_quiet = $GLOBALS['enqueued_scripts'];
page_html( $A, $COHORT );
ck( 'the script is on Write alone, from its file', array( $sp_quiet, $GLOBALS['enqueued_scripts'], substr( (string) ( $GLOBALS['registered_scripts']['wpcpm-report-editor'] ?? '' ), -27 ), is_readable( WPCPM_PLUGIN_DIR . 'assets/js/report-editor.js' ) ), array( array(), array( 'wpcpm-report-editor' ), '/assets/js/report-editor.js', true ) );

// The quotes' fold: open when a kept choice is not the saved one.
$sp_quote = array_key_first( (array) get_post_meta( $sp_post, WPCPM_Semester_Report::META_CHOICES, true ) );
ck( 'a kept choice about a quote opens the quotes', array( is_string( $sp_quote ) && '' !== $sp_quote, ( static function () use ( $sp_uid, $sp_post, $sp_quote, $A, $COHORT, $sp_folds ) {
	update_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH, array( 'report' => $sp_post, 'at' => 1, 'why' => '', 'sections' => array(), 'choices' => array( $sp_quote => array( 'include' => false, 'translation' => '', 'show_name' => false ) ) ) );
	$open = array_keys( array_filter( $sp_folds( page_html( $A, $COHORT ) ), static function ( $f ) { return $f[3]; } ) );
	delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
	return $open;
} )() ), array( true, array( 'quotes' ) ) );

/* ==== Writing a report in numbered steps, and the report with its shares drawn (1.123.145) ==== */

echo "\n=== The steps of Write, and the report as it reads (1.123.145) ===\n";

/** The steps of Write: each one's title, the words of its buttons, the forms standing in it. */
$st_steps = static function ( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$x   = new DOMXPath( $doc );
	$out = array();
	foreach ( $x->query( '//ol[@class="wpcpm-ui-steps"]/li' ) as $li ) {
		$title  = $x->query( './/h3[1]', $li )->item( 0 );
		$button = array();
		foreach ( $x->query( './/button[@type="submit"]', $li ) as $node ) {
			$button[] = trim( $node->textContent );
		}
		$out[] = array( $title ? trim( $title->textContent ) : '', $button, $x->query( './/form', $li )->length );
	}
	return $out;
};
$st_ask   = array( array( 'The students\' answers', array( 'Ask the students', 'Check the students\' answers again' ), 2 ), array( 'Write the report', array( 'Save the report' ), 1 ), array( 'Approve the report', array( 'Approve this report' ), 0 ) );
// A student who wrote and has not said whether they may be quoted, and two teams in the draft.
$st_rows = array( $GLOBALS['index'][ $A ]['rows'], $GLOBALS['rows']['tblFeedback'], get_post_meta( $sp_post, WPCPM_Semester_Report::META_DATA, true ) );
$GLOBALS['index'][ $A ]['rows']['recSTUA0000000031'] = row( 'recSTUA0000000031', 'Silent Example', 'In Sensei', '2026-02-16', array( 'user_id' => 31 ) );
$GLOBALS['rows']['tblFeedback'][] = feedback_row( 'recFDBA0000000031', 'silent.example@example.test', 'Silent Example', array( $A ), '', '', 'Words nobody was told about.' );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_DATA, array( 'teams' => array( array( 'team' => 'Polyglots', 'count' => 2 ), array( 'team' => 'Core', 'count' => 1 ) ) ) + $st_rows[2] );
$GLOBALS['transients'] = array();
$st_write = page_html( $A, $COHORT );
ck( 'Write is three steps: the students\' answers, the report, its approval', $st_steps( $st_write ), $st_ask );
ck( 'Approve stands in its own step and is the save form\'s button still: it names that form, whose nonce for it is inside', array(
	1 === preg_match( '#<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" form="wpcpm-report-write" data-wpcpm-confirm="[^"]+">Approve this report</button>#', $st_write ),
	1 === preg_match( '#<form [^>]*data-wpcpm-busy="Saving" id="wpcpm-report-write"#', $st_write ),
	has( form_for( $st_write, WPCPM_Semester_Report_Screen::ACTION_SAVE ), 'name="wpcpm_approve_nonce"' ),
), array( true, true, true ) );
ck( 'what a press does is said over it: the students are asked, the check, and an approved report reopened', array(
	1 === preg_match( '#<p class="wpcpm-ui-intro wpcpm-report-hint">Ask the students sends [^<]*</p><div class="wpcpm-ui-actions"><form [^>]*data-wpcpm-busy="Sending">#', $st_write ),
	1 === preg_match( '#<p class="wpcpm-ui-intro wpcpm-report-hint">(?:Ask the students sends|Check the students&\#039; answers again brings) [^<]*</p><div class="wpcpm-ui-actions"><a [^>]*>Print this report</a>#', implode( '', $t18_new['Administrator, an approved report']['pages'] ) ),
	1 === preg_match( '#<h3 class="wpcpm-ui-h">Decide</h3><p class="wpcpm-ui-intro">Reopening takes the report from the institution until you approve it again\. Nobody is emailed\.</p><div class="wpcpm-ui-actions"><form [^>]*data-wpcpm-busy="Reopening">#', implode( '', $t18_new['Administrator, an approved report']['pages'] ) ),
), array( true, true, true ) );
ck( 'the step says what approving does, and leads to the page the report is read on first', array(
	has( $st_write, 'Approving saves what you wrote. The institution can then read and download the report.' ),
	1 === preg_match( '#<a [^>]*href="[^"]*wpcpm_page=prints[^"]*"[^>]*>Read it as it prints</a>#', $st_write ),
), array( true, true ) );

// Nobody left to ask: no button that would send nothing.
$st_feedback = $GLOBALS['rows']['tblFeedback'] ?? array();
$GLOBALS['rows']['tblFeedback'] = array();
$GLOBALS['transients']          = array();
$st_none = page_html( $A, $COHORT );
$GLOBALS['rows']['tblFeedback'] = $st_feedback;
$GLOBALS['transients']          = array();
ck( 'with nobody left to ask, only the check is offered, and why it is due', array( $st_steps( $st_none )[0][1] ?? null, has( html_entity_decode( $st_none, ENT_QUOTES ), 'Check the answers again before you approve the report. An answer given after the draft was made comes in only then.' ), has( $st_none, 'sends one email to each student' ) ), array( array( 'Check the students\' answers again' ), true, false ) );

// A section's closed line says what the report will hold, written or not; opened, it shows what the records add.
$st_sections = get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, array(
	'participation' => array( 'text' => '', 'hidden' => false ),
	'teams'         => array( 'text' => '', 'hidden' => false ),
	'continuing'    => array( 'text' => '', 'hidden' => false ),
	'ahead'         => array( 'text' => 'Written.', 'hidden' => false ),
) );
$st_html  = page_html( $A, $COHORT );
$st_folds = $sp_folds( $st_html );
$st_empty = 'Empty, so it stays out of the report';
$st_filled = 'Filled from the program records. You can add to it';
ck( 'the closed line of a section with no words: filled from the records, or empty and left out', array( $st_folds['field-participation'][1], $st_folds['field-teams'][1], $st_folds['field-continuing'][1], $st_folds['field-ahead'][1] ), array( $st_filled, $st_filled, $st_empty, 'Written.' ) );
ck( 'and the feedback section is given what its line says once a quote is ticked', array( preg_match_all( '#data-wpcpm-quoted="Filled from the program records. You can add to it"#', $st_write ), preg_match( '#id="wpcpm-report-field-feedback"[^>]*data-wpcpm-quoted=#', $st_write ) ), array( 1, 1 ) );
ck( 'and the script is given the same words for each', array( preg_match( '#id="wpcpm-report-field-participation"[^>]*data-wpcpm-nothing="Filled from the program records. You can add to it"#', $st_html ), preg_match( '#id="wpcpm-report-field-ahead"[^>]*data-wpcpm-nothing="' . $st_empty . '"#', $st_html ) ), array( 1, 1 ) );
$st_in = static function ( $key ) use ( $st_html ) {
	return preg_match( '#<details [^>]*id="wpcpm-report-field-' . $key . '"[^>]*>.*?</details>#s', $st_html, $m ) ? $m[0] : '';
};
ck( 'opened, a section filled from the records shows them under the box, as the report prints them; one of words alone shows nothing more', array(
	strpos( $st_in( 'participation' ), '<textarea' ) < strpos( $st_in( 'participation' ), 'wpcpm-report-doc__table' ),
	has( $st_in( 'participation' ), 'From the program records. The report prints this under your words.' ),
	has( $st_in( 'teams' ), 'wpcpm-report-doc__table' ),
	has( $st_in( 'continuing' ), 'From the program records' ),
	has( $st_html, 'entries are generated here' ) || has( $st_html, 'is printed underneath it' ),
), array( true, true, true, false, false ) );
ck( 'the quotes are not drawn twice: the feedback section names the fold they are chosen in', array( has( $st_in( 'feedback' ), 'wpcpm-report-doc__quote' ), has( $st_in( 'feedback' ), 'The quotes you keep in the next section are printed under your words.' ) ), array( false, true ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, $st_sections );

// The report itself: the semester said once, the total, then its parts with their share drawn.
$st_snap = WPCPM_Semester_Report::snapshot( get_post( $sp_post ) );
$st_all  = (int) $st_snap['participation']['signed_up'];
$st_live = (int) $st_snap['participation']['active'];
$st_doc  = WPCPM_Semester_Report_Screen::render_document( get_post( $sp_post ), true );
$st_part = static function ( $words, $count, $all, $said = '' ) {
	return '<tr><th scope="row">' . $words . '</th><td><span class="wpcpm-report-doc__number">' . ( '' !== $said ? $said : $count ) . '</span><span class="wpcpm-report-doc__bar" aria-hidden="true"><span style="width: ' . (int) round( 100 * $count / max( 1, $all ) ) . '%"></span></span></td></tr>';
};
ck( 'the semester is in the title and is not repeated under it', array( has( $st_doc, 'January to June 2026</h1>' ), has( $st_doc, 'wpcpm-report-doc__cohort' ) ), array( true, false ) );
ck( 'participation opens with the number of students, then its parts, each a number and its share of them', array( $st_all > 0, has( $st_doc, '<p class="wpcpm-report-doc__total"><span class="wpcpm-report-doc__total-number">' . $st_all . '</span> Students on the program</p><table class="wpcpm-report-doc__table wpcpm-report-doc__table--shares"><tbody>' . $st_part( 'Taking part now', $st_live, $st_all ) ) ), array( true, true ) );
$st_team = $st_snap['teams'][0] ?? array( 'team' => '', 'count' => 0 );
ck( 'a team says how many students, with its share of them drawn', has( $st_doc, $st_part( esc_html( $st_team['team'] ), $st_team['count'], $st_all, $st_team['count'] . ( 1 === $st_team['count'] ? ' student' : ' students' ) ) ), true );
ck( 'each section holds its name and, beside it, everything under it', array( preg_match_all( '#<section class="wpcpm-report-doc__section wpcpm-report-doc__section--beside wpcpm-report-doc__section--[a-z]+"><h2 class="wpcpm-report-doc__heading">[^<]*</h2><div class="wpcpm-report-doc__body">#', $st_doc ), substr_count( $st_doc, '<section ' ) ), array( substr_count( $st_doc, '<section ' ), substr_count( $st_doc, '<section ' ) ) );

// As it prints: whoever has read it can approve it there, what was saved and nothing typed.
$st_prints = page_html( $A, $COHORT, 'prints' );
$st_form   = form_for( $st_prints, WPCPM_Semester_Report_Screen::ACTION_APPROVE );
$st_fields = form_fields( $st_form )['fields'];
ck( 'As it prints offers Approve too, a form of its own with the same question and no field of the editor', array( has( $st_form, '>Approve this report</button>' ), has( $st_form, 'data-wpcpm-confirm="Approve the report for ' ), has( $st_form, '<textarea' ), isset( $st_fields['modified'] ), $st_fields['read'] ?? null ), array( true, true, false, false, (string) get_post( $sp_post )->post_modified_gmt ) );
ck( 'and says over the button what it does and who is emailed, as Write does', array( has( $st_prints, 'Needs you</span></div><p class="wpcpm-ui-intro wpcpm-report-hint">Approving lets the institution read and download the report. ' . ( preg_match( '#Its [\d,]+ accounts? (?:is|are) emailed\.|It has no account to email, so send the PDF by hand\.#', $st_write, $st_who ) ? $st_who[0] : 'NOBODY' ) . '</p><div class="wpcpm-ui-actions"><form ' ), has( $st_prints, 'Approving saves what you wrote.' ) ), array( true, false ) );
ck( 'Write holds its Approve in the same notice, once, under the boxes', array( substr_count( $st_write, 'wpcpm-ui-decide--waits' ), 1 === preg_match( '#wpcpm-ui-decide--waits">(?:(?!</section>).)*>Approve this report</button>#s', $st_write ) ), array( 1, true ) );
$st_text  = get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true );
$st_yes   = array( WPCPM_Request::CONFIRMED => '1' ) + $st_fields;
$st_older = array( 'read' => '2001-01-01 00:00:00' ) + $st_yes;
ck( 'a report a colleague saved since it was read there is not approved: it is read again first', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_older )[0], WPCPM_Semester_Report::state( get_post( $sp_post ) ), WPCPM_Semester_Report_Screen::tone_for( 'read-again' ), WPCPM_Semester_Report_Screen::messages()['read-again'] ?? null ), array( 'read-again', 'draft', 'error', 'The report was not approved: it changed after you opened it. Read it again, then approve it.' ) );
ck( 'and approving there approves what was saved, word for word', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_yes )[0], WPCPM_Semester_Report::state( get_post( $sp_post ) ), get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true ) === $st_text ), array( 'approved', 'approved', true ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_DRAFT );
$GLOBALS['flash'] = array();

// Two saves of one report at the same moment (Codex, 30 Dec 2026): both read the same time the report was last saved, so
// the comparison let both through and the second wrote over the first. One of them writes at a time now.
$st_fields = form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
$st_fields['section_text_ahead'] = 'Typed at the same moment.';
$st_lock = WPCPM_Semester_Report_Screen::LOCK_PREFIX . md5( 'save|' . $sp_post );
$GLOBALS['opts'][ $st_lock ] = (string) ( time() + 20 );
$st_went = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $st_fields )[0];
$st_kept = get_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH, true );
ck( 'a save that arrives while another is being written is refused, writes nothing and keeps the words', array( $st_went, get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true ) === $st_text, $st_kept['sections']['ahead']['text'] ?? null, isset( $GLOBALS['opts'][ $st_lock ] ) ), array( 'stale', true, 'Typed at the same moment.', true ) );
unset( $GLOBALS['opts'][ $st_lock ] );
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
$st_went = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $st_fields )[0];
ck( 'the next one is saved, and lets the lock go', array( $st_went, get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true )['ahead']['text'], isset( $GLOBALS['opts'][ $st_lock ] ) ), array( 'saved', 'Typed at the same moment.', false ) );
$st_went = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, array( 'modified' => '2001-01-01 00:00:00' ) + $st_fields )[0];
ck( 'and so does a save refused because a colleague saved', array( $st_went, isset( $GLOBALS['opts'][ $st_lock ] ) ), array( 'stale', false ) );
$GLOBALS['opts'][ $st_lock ] = (string) ( time() - 1 );
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
$st_fields = form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
ck( 'a save that died is not in the way after half a minute', $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, $st_fields )[0], 'saved' );
// A colleague's press that lands between the first look at the report and the write.
$st_approves = static function ( $id ) { update_post_meta( $id, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_APPROVED ); };
$st_saves    = static function ( $id ) { get_post( $id )->post_modified_gmt = '2026-12-30 10:00:01'; };
$st_state    = static function () use ( $sp_post, $st_lock ) { return array( WPCPM_Semester_Report::state( get_post( $sp_post ) ), isset( $GLOBALS['opts'][ $st_lock ] ) ); };
$st_fields   = form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
$st_text     = get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true );
$GLOBALS['meanwhile'] = $st_approves;
$st_went = $sp_to( WPCPM_Semester_Report_Screen::ACTION_SAVE, array( 'section_text_ahead' => 'Typed while a colleague approved.' ) + $st_fields )[0];
$st_kept = get_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH, true );
ck( 'a save does not write into a report a colleague approved in the meantime, and keeps the words', array( $st_went, get_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, true ) === $st_text, $st_kept['sections']['ahead']['text'] ?? null, $st_state() ), array( 'is-approved', true, 'Typed while a colleague approved.', array( 'approved', false ) ) );
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_DRAFT );
$st_yes = array( WPCPM_Request::CONFIRMED => '1' ) + form_fields( form_for( page_html( $A, $COHORT, 'prints' ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'];
$GLOBALS['meanwhile'] = $st_saves;
ck( 'a report a colleague saves while it is being approved is not approved', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_yes )[0], $st_state() ), array( 'read-again', array( 'draft', false ) ) );
$st_yes = array( WPCPM_Request::CONFIRMED => '1' ) + form_fields( form_for( page_html( $A, $COHORT, 'prints' ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'];
$st_log = count( (array) WPCPM_Semester_Report::log_entries() );
$GLOBALS['meanwhile'] = $st_approves;
ck( 'two presses of Approve at once approve it once: the second changes nothing and emails nobody', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_yes )[0], $st_state(), count( (array) WPCPM_Semester_Report::log_entries() ) - $st_log ), array( 'is-approved', array( 'approved', false ), 0 ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_DRAFT );
$GLOBALS['opts'][ $st_lock ] = (string) ( time() + 20 );
ck( 'and a report being saved at that moment is not approved', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_yes )[0], WPCPM_Semester_Report::state( get_post( $sp_post ) ) ), array( 'read-again', 'draft' ) );
unset( $GLOBALS['opts'][ $st_lock ], $GLOBALS['meanwhile'] );
// An approval so slow that its half minute ran out, and somebody else holds the report by now.
$GLOBALS['meanwhile'] = static function () use ( $st_lock ) { $GLOBALS['opts'][ $st_lock ] = '9999999999'; };
ck( 'an approval that lost its hold approves nothing, and leaves the other one its own', array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $st_yes )[0], WPCPM_Semester_Report::state( get_post( $sp_post ) ), $GLOBALS['opts'][ $st_lock ] ?? null ), array( 'read-again', 'draft', '9999999999' ) );
unset( $GLOBALS['opts'][ $st_lock ], $GLOBALS['meanwhile'] );
// Write's Approve holds the report from its save to its approval: nothing can be saved in between.
$st_held   = array();
$st_fields = array( WPCPM_Request::CONFIRMED => '1' ) + form_fields( form_for( page_html( $A, $COHORT ), WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
$GLOBALS['on_meta'] = static function ( $key ) use ( $st_lock, &$st_held ) { $st_held[ $key ] = isset( $GLOBALS['opts'][ $st_lock ] ); };
$GLOBALS['wpdb']->rows->statements = array();
$st_went = $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'action' => WPCPM_Semester_Report_Screen::ACTION_APPROVE ) + $st_fields )[0];
unset( $GLOBALS['on_meta'] );
ck( 'Approve on Write holds the report while it saves and while it approves, taking it once', array( $st_went, $st_held[ WPCPM_Semester_Report::META_SECTIONS ] ?? null, $st_held[ WPCPM_Semester_Report::META_STATE ] ?? null, count( preg_grep( '/INSERT IGNORE/', $GLOBALS['wpdb']->rows->statements ) ), $st_state() ), array( 'approved', true, true, 1, array( 'approved', false ) ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_DRAFT );
ck( 'an Approve that does not say what was read approves nothing', array_map( static function ( $read ) use ( $sp_to, $sp_post ) { return array( $sp_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $sp_post, WPCPM_Request::CONFIRMED => '1' ) + $read )[0], WPCPM_Semester_Report::state( get_post( $sp_post ) ) ); }, array( array( 'read' => '' ), array( 'read' => array( 'x' ) ) ) ), array( array( 'read-again', 'draft' ), array( 'read-again', 'draft' ) ) );
update_post_meta( $sp_post, WPCPM_Semester_Report::META_SECTIONS, $st_sections );
delete_user_meta( $sp_uid, WPCPM_Semester_Report_Screen::META_STASH );
$GLOBALS['flash'] = array();
if ( function_exists( 'wpcpm_layout_keep' ) ) {
	// As a reader meets them: Write with its sections closed and with every one open, and the report read on its page.
	$st_html = page_html( $A, $COHORT );
	wpcpm_layout_keep( 'Semester reports: Write, somebody left to ask', $st_html );
	wpcpm_layout_keep( 'Semester reports: Write, somebody left to ask, every fold open', (string) preg_replace( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"(?! open)#', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open', $st_html ) );
	wpcpm_layout_keep( 'Semester reports: As it prints, two teams', page_html( $A, $COHORT, 'prints' ) );
}
list( $GLOBALS['index'][ $A ]['rows'], $GLOBALS['rows']['tblFeedback'], $st_snap ) = $st_rows;
update_post_meta( $sp_post, WPCPM_Semester_Report::META_DATA, $st_snap );
$GLOBALS['transients'] = array();

/* ---- the layout harness ---- */

if ( function_exists( 'wpcpm_layout_keep' ) ) {
	// Under the head that names the report, as the Institution Dashboard draws it.
	foreach ( array( 'Representative, reading an approved report', 'Administrator, a draft in the editor, every fold' ) as $t18_name ) {
		$t18_titled = t18_draw( $t18_states[ $t18_name ], 'institution', $t18_on, true );
		wpcpm_layout_keep(
			'Semester reports, under the head that names the report: ' . $t18_name,
			'<header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__eyebrow">Institution Dashboard</h1>' . WPCPM_UI::way_back( 'Semester reports', 'https://example.test/institution-dashboard/?wpcpm_view=reports' )
				. '<h2 class="wpcpm-head__title">' . WPCPM_UI::breakable( $t18_titled['head']['name'] ) . '</h2>' . WPCPM_UI::facts_line( $t18_titled['head']['facts'], 'wpcpm-head__facts', $t18_titled['head']['tag'] ) . '</div></header>' . $t18_titled['pages']['write']
		);
	}
	foreach ( array(
		'Administrator, the index, eight semesters',
		'Administrator, a semester with no report asked for',
		'Administrator, a school with one semester',
		'Representative, the index, six semesters',
		'Representative, nothing published yet',
		'Representative, reading an approved report',
		'Administrator, a draft in the editor, every fold',
		'Administrator, a refused save kept',
		'Administrator, an approved report',
	) as $t18_name ) {
		// Every fold open: the earlier versions too.
		foreach ( $t18_new[ $t18_name ]['pages'] as $t18_page => $t18_html ) {
			wpcpm_layout_keep( 'Semester reports: ' . $t18_name . ( 'write' === $t18_page ? '' : ', as it prints' ), (string) preg_replace( '#<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"(?! open)#', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open', $t18_html ) );
		}
	}
}

// Put back what the section changed.
$GLOBALS['index']                = $t18_saved_index;
$GLOBALS['inst_rows']            = $t18_saved_inst;
$GLOBALS['rows']['tblFeedback']  = $t18_saved_feedback;
$GLOBALS['revisions_of']         = $t18_saved_revisions;
$GLOBALS['core_nonce']           = false;
$GLOBALS['user_names']           = array();
$GLOBALS['transients']           = array();
$GLOBALS['flash']                = array();
$GLOBALS['manage']               = true;
$GLOBALS['acting']               = '';
$GLOBALS['uid']                  = 3;
unset( $GLOBALS['umeta'][3][ WPCPM_Semester_Report_Screen::META_STASH ] );
WPCPM_Semester_Report::delete_all();
$_POST = array();
$_GET  = array();


echo "\n=== House rules ===\n";

$dashes = array();

foreach ( array(
	'includes/modules/class-wpcpm-semester-report.php',
	'includes/modules/class-wpcpm-semester-report-screen.php',
	'bin/test-semester-report.php',
) as $relative ) {
	if ( preg_match( '/\x{2013}|\x{2014}/u', (string) file_get_contents( WPCPM_PLUGIN_DIR . $relative ) ) ) {
		$dashes[] = $relative;
	}
}

ck( 'no dash but the plain hyphen in any of the three files', $dashes, array() );

// The promise in the students' handbook is that an institution never sees the feedback forms.
// These two questions are the exception to it, and a promise with an unnamed exception is not a
// promise. Changed in the same release, which is what this asserts.
$handbook = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'docs/sections/10-student-jobs.md' );

ck( 'the Student guide names the exception beside the promise', has( $handbook, 'Your institution does not see your answers. Under **Permissions**, you choose if it may name you or quote you.' ), true );

// 1.123.58, IDB-09: the screen's outcome is printed in its own class, toned, heard and focusable.
$GLOBALS['flash'] = array( WPCPM_Semester_Report_Screen::FLASH => array( 'status' => 'refused' ) );
$refused_html     = screen_html( $B, '' );
$GLOBALS['flash'] = array( WPCPM_Semester_Report_Screen::FLASH => array( 'status' => 'saved' ) );
$saved_html       = screen_html( $B, '' );
$GLOBALS['flash'] = array();
ck(
	'an upload refused is an error in its tone, as an alert, focusable; one accepted is a success, as a status',
	array(
		has( $refused_html, '<p class="wpcpm-report-card__message wpcpm-report-card__message--error is-error" role="alert" tabindex="-1" data-wpcpm-card-message>That is not something you can do here.</p>' ),
		has( $saved_html, '<p class="wpcpm-report-card__message wpcpm-report-card__message--success is-success" role="status" tabindex="-1" data-wpcpm-card-message>Saved.</p>' ),
		WPCPM_Semester_Report_Screen::tone_for( 'draft-exists' ),
	),
	array( true, true, 'info' )
);

// The inventory (UI shared parts, Task 17b; bin/stubs/parts-inventory.php): every old class this suite's drawings on
// the Administrator Dashboard's parts print inside the switch's root is one the inventory names, and no other.
ck( 'the inventory: the old classes printed inside the parts are exactly the ones named in bin/stubs/parts-inventory.php', parts_inventory_found(), parts_inventory_pinned( 'semester-report' ) );

// Gate B round 2, F2: a refused save is said at the save form, after the report's header and the form's own intro
// ("The words below ..."), directly over the form; once.
$f2_st = $t18_new['Administrator, a refused save kept']['html'];
ck( 'a refused save: its outcome after the header and the form\'s intro, directly over the save form, once', array(
	1 === preg_match( '#<p class="wpcpm-ui-intro wpcpm-report-hint">The words below[^<]*</p><p class="wpcpm-report-card__message wpcpm-report-card__message--error[^>]*>[^<]*</p><form #', $f2_st ),
	substr_count( $f2_st, 'data-wpcpm-card-message' ),
), array( true, 1 ) );

// 1.123.98: the Institution Dashboard's Overview counts a cohort's teams as this report counts its Contribution Teams,
// from the roster's rows: a student once by address, for each team the row names, most first, ties by name; another
// cohort, a lead and a row with no address are not counted.
$t98_row = static function ( $email, $team, $start = '2026-02-16', $status = 'In Sensei' ) {
	return array( 'email_key' => $email, 'team' => $team, 'start' => $start, 'status' => $status, 'name' => 'Student' );
};
ck( 'team_counts() on roster rows: once a student, each team, most first, ties by name', method_exists( 'WPCPM_Semester_Report', 'team_counts' ) ? WPCPM_Semester_Report::team_counts( array(
	$t98_row( 'a@example.org', 'Polyglots, Core' ),
	$t98_row( 'A@example.org', 'Polyglots, Core' ),
	$t98_row( 'b@example.org', 'Polyglots' ),
	$t98_row( 'c@example.org', 'Training' ),
	$t98_row( 'd@example.org', 'Core', '2025-09-01' ),
	$t98_row( 'e@example.org', 'Core', '2026-02-16', 'Interested' ),
	$t98_row( '', 'Core' ),
	$t98_row( 'f@example.org', '' ),
), '2026-H1' ) : 'no team_counts()', array(
	array( 'team' => 'Polyglots', 'count' => 2 ),
	array( 'team' => 'Core', 'count' => 1 ),
	array( 'team' => 'Training', 'count' => 1 ),
) );

echo "\n=== Scan release 2: Approve publishes what the editor holds, and it and Ask the students ask first ===\n";

// INS-03: Approve was a form of its own beside the editor, so a press dropped every word typed since the last Save.
// It is a button of the editor's own form now, named `action`, so with scripts off too the press posts the editor's
// fields to the approve handler, which saves them by the save's own rules and then approves. INS-16: it asks first, in
// words naming the institution, the semester and how many accounts are emailed, and so does Ask the students, whose
// count only the handler knows. The question is the browser's when the script runs and the server's page when not.
WPCPM_Semester_Report::delete_all();
$GLOBALS['transients'] = array();
$GLOBALS['mail']       = array();
$GLOBALS['flash']      = array();
$GLOBALS['fail_table'] = '';
$GLOBALS['members']    = array( $E => array( new WP_User( 21, 'Rep One', 'administrator@example.test' ), new WP_User( 22, 'Rep Two', 'administrator@example.test' ) ) );
$GLOBALS['manage']     = true;
$GLOBALS['acting']     = '';
$GLOBALS['uid']        = 3;

$s2_name     = '' !== WPCPM_Institutions_Index::row( $E )['name'] ? WPCPM_Institutions_Index::row( $E )['name'] : $E;
$s2_semester = WPCPM_Cohort::label( $COHORT );
$s2_post     = WPCPM_Semester_Report::generate( $E, $COHORT );
$s2_editor   = screen_html( $E, $COHORT );
$s2_form     = form_for( $s2_editor, WPCPM_Semester_Report_Screen::ACTION_SAVE );
$s2_question = 'Approve the report for ' . $s2_name . ', ' . $s2_semester . '? The institution can then read and download it, and 2 of its accounts are emailed.';

ck( 'with nobody left to ask, that is said, and only the check is asked for: an answer given since the draft was made comes in with it', array( has( html_entity_decode( $s2_editor, ENT_QUOTES ), 'There is nobody to ask: every student who wrote feedback has answered.' ), has( $s2_editor, 'Do both before you approve the report.' ), has( html_entity_decode( $s2_editor, ENT_QUOTES ), 'Do that before you approve the report.' ) ), array( true, false, true ) );
ck( 'Approve is a button of the editor\'s own form, posting the approve action, with its question', array(
	has( $s2_form, '<textarea' ),
	has( $s2_form, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" data-wpcpm-confirm="' . esc_attr( $s2_question ) . '">Approve this report</button>' ),
	has( $s2_form, 'name="wpcpm_approve_nonce" value="nonce-' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $s2_post . '"' ),
), array( true, true, true ) );
ck( 'and the Decide row of a draft has no second Approve', array( has( $s2_editor, 'id="wpcpm-decide-report-' ), substr_count( $s2_editor, '>Approve this report<' ) ), array( false, 1 ) );

// What a browser posts when Approve is pressed: the editor's fields, the action the button names, typing never saved.
$s2_fields = form_fields( $s2_form )['fields'];
$s2_field  = array_values( array_filter( array_keys( $s2_fields ), static function ( $name ) { return 0 === strpos( (string) $name, 'section_text_' ); } ) )[0];
$s2_key    = substr( $s2_field, strlen( 'section_text_' ) );
$s2_fields[ $s2_field ] = 'Typed and never saved.';
$s2_fields['action'] = WPCPM_Semester_Report_Screen::ACTION_APPROVE;
$s2_saved = static function () use ( $s2_post, $s2_key ) {
	$sections = get_post_meta( $s2_post, WPCPM_Semester_Report::META_SECTIONS, true );
	return is_array( $sections ) && isset( $sections[ $s2_key ]['text'] ) ? (string) $sections[ $s2_key ]['text'] : '';
};
$s2_before = $s2_saved();

$s2_page = run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
ck( 'with scripts off the press saves nothing and approves nothing: the server asks first, in the same words', array( WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved(), has( $GLOBALS['died'], '<p>' . esc_html( $s2_question ) . '</p>' ), $GLOBALS['mail'] ), array( 'draft', $s2_before, true, array() ) );
ck( 'and its one button posts the typing again, with the mark', array( has( $GLOBALS['died'], 'value="Typed and never saved."' ), has( $GLOBALS['died'], 'name="wpcpm_confirmed" value="1"' ), has( $GLOBALS['died'], '>Approve this report</button>' ) ), array( true, true, true ) );

// The final review's fix pass: the page's link back is a fresh load of the editor, so the typing is kept before the
// page is drawn, and offered back in words of its own (nobody saved in the meantime; it is simply not saved yet).
$s2_back = screen_html( $E, $COHORT );
ck( 'the link back finds the typing: the editor holds the words again and says they are not saved yet', array(
	has( $s2_back, 'Typed and never saved.' ),
	has( $s2_back, 'The words below are the ones you typed before you were asked about approving. They are not saved yet: save the report, or approve it, to keep them.' ),
	has( $s2_back, 'a colleague had saved this report in the meantime' ),
	$s2_saved(),
), array( true, true, false, $s2_before ) );

// The trial (Scan release 2): typing kept for the link back was never refused, so it is handed back once, to the
// page the link leads to, and only while the plugin keeps any typing (ten minutes). Left to wait, it would fill the
// editor on a later visit, over words a colleague saved since, and a Save from that page would replace theirs.
$s2_again = screen_html( $E, $COHORT );
ck( 'and it is handed back once: the editor drawn again shows what is stored, and nothing waits', array(
	has( $s2_again, 'Typed and never saved.' ),
	has( $s2_again, 'you typed before you were asked about approving' ),
	get_user_meta( get_current_user_id(), WPCPM_Semester_Report_Screen::META_STASH, true ),
), array( false, false, '' ) );
run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
$s2_old       = get_user_meta( get_current_user_id(), WPCPM_Semester_Report_Screen::META_STASH, true );
$s2_old['at'] = time() - WPCPM_Semester_Report_Screen::ASKED_FOR - 1;
update_user_meta( get_current_user_id(), WPCPM_Semester_Report_Screen::META_STASH, $s2_old );
$s2_late = screen_html( $E, $COHORT );
ck( 'typing kept for a question left open longer than ten minutes is not offered, and does not wait either', array(
	isset( $s2_old['why'] ) ? $s2_old['why'] : null,
	WPCPM_Semester_Report_Screen::ASKED_FOR,
	has( $s2_late, 'Typed and never saved.' ),
	has( $s2_late, 'you typed before you were asked about approving' ),
	get_user_meta( get_current_user_id(), WPCPM_Semester_Report_Screen::META_STASH, true ),
), array( 'asked', 600, false, false, '' ) );

// The scoped review of the trial's fixes. The typing was made on a page drawn at one moment. When a colleague saves
// after that, the editor that hands the typing back must not read as drawn now: its form says the earlier moment,
// so a Save from it meets the stale-save fence and is refused with the words kept, as any save from an old page is.
$s2_uid = get_current_user_id();
$s2_m0  = (string) $s2_fields['modified'];
run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
$GLOBALS['posts'][ $s2_post ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s', $GLOBALS['modified']++ );
$s2_m1          = (string) get_post( $s2_post )->post_modified_gmt;
$s2_handed      = screen_html( $E, $COHORT );
$s2_handed_form = form_fields( form_for( $s2_handed, WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
ck( 'typing handed back after a colleague saved keeps the moment its page was drawn, in the form\'s own field', array(
	$s2_m0 !== $s2_m1,
	has( $s2_handed, 'Typed and never saved.' ),
	$s2_handed_form['modified'] ?? null,
), array( true, true, $s2_m0 ) );
$s2_handed_form[ $s2_field ] = 'Typed and never saved.';
ck( 'so a save from that page is refused as stale, nothing stored, the words kept as a refused save keeps them', array(
	flash_status_after( WPCPM_Semester_Report_Screen::ACTION_SAVE, $s2_handed_form ),
	$s2_saved(),
	get_user_meta( $s2_uid, WPCPM_Semester_Report_Screen::META_STASH, true )['why'] ?? null,
), array( 'stale', $s2_before, '' ) );

// Words a refused save is holding wait until they are saved. Asked about approving from the page that shows them
// (scripts off), they must not become typing that is handed back once: they stay the refused save's.
run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
$s2_held = get_user_meta( $s2_uid, WPCPM_Semester_Report_Screen::META_STASH, true );
$s2_one  = screen_html( $E, $COHORT );
$s2_two  = screen_html( $E, $COHORT );
ck( 'a question asked over a refused save\'s words leaves them the refused save\'s: still waiting, under the colleague sentence', array(
	$s2_held['why'] ?? null,
	has( $s2_one, 'Typed and never saved.' ) && has( $s2_two, 'Typed and never saved.' ),
	has( $s2_two, 'a colleague had saved this report in the meantime' ),
	has( $s2_two, 'you typed before you were asked about approving' ),
), array( '', true, true, false ) );

// A report a colleague approved while the question was open has no boxes: the sentence about the words below is
// not printed over nothing, and the kept typing is not spent on a page that cannot show it.
delete_user_meta( $s2_uid, WPCPM_Semester_Report_Screen::META_STASH );
$GLOBALS['posts'][ $s2_post ]->post_modified_gmt = $s2_m0;
run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
update_post_meta( $s2_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_APPROVED );
$s2_closed = screen_html( $E, $COHORT );
update_post_meta( $s2_post, WPCPM_Semester_Report::META_STATE, WPCPM_Semester_Report::STATE_DRAFT );
ck( 'on a report approved in the meantime the sentence about the words below is not printed, and the typing is not spent', array(
	has( $s2_closed, 'The words below are' ),
	has( $s2_closed, 'This report is approved and the institution can read it.' ),
	get_user_meta( $s2_uid, WPCPM_Semester_Report_Screen::META_STASH, true )['why'] ?? null,
), array( false, true, 'asked' ) );
delete_user_meta( $s2_uid, WPCPM_Semester_Report_Screen::META_STASH );

$s2_stale = $s2_fields + array();
$s2_stale['modified'] = '2001-01-01 00:00:00';
$s2_stale[ WPCPM_Request::CONFIRMED ] = '1';
ck( 'a yes on a page a colleague saved since is the save\'s own refusal: the typing kept, nothing approved', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_stale ), WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved(), $GLOBALS['mail'] ), array( 'stale', 'draft', $s2_before, array() ) );

$s2_yes = $s2_fields;
$s2_yes[ WPCPM_Request::CONFIRMED ] = '1';
$GLOBALS['fail_table'] = 'tblFeedback';
$GLOBALS['transients'] = array();
ck( 'a yes while the students\' answers cannot be read saves the typing and says it was not approved', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_yes ), WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved() ), array( 'saved-not-approved', 'draft', 'Typed and never saved.' ) );
ck( 'in words of their own', WPCPM_Semester_Report_Screen::messages()['saved-not-approved'] ?? null, 'Your changes were saved, but the report was not approved, because the students\' answers could not be read just now. Try again shortly.' );
ck( 'and an Administrator, who is given the read\'s reason, still reads that the changes were saved, then the reason once, with the advice the reason itself gives', WPCPM_Semester_Report_Screen::message_for( array( 'status' => 'saved-not-approved', 'detail' => array( 'why' => 'The list of students could not be read. Try again after the next sync.' ) ) ), array( 'saved-not-approved', 'Your changes were saved, but the report was not approved: The list of students could not be read. Try again after the next sync.' ) );
ck( 'and the typing kept for the question is gone once it is saved', get_user_meta( get_current_user_id(), WPCPM_Semester_Report_Screen::META_STASH, true ), '' );
$GLOBALS['fail_table'] = '';
$GLOBALS['transients'] = array();

$s2_editor = screen_html( $E, $COHORT );
$s2_yes    = form_fields( form_for( $s2_editor, WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
$s2_yes[ $s2_field ] = 'Typed, then approved.';
$s2_yes['action'] = WPCPM_Semester_Report_Screen::ACTION_APPROVE;
$s2_yes[ WPCPM_Request::CONFIRMED ] = '1';
ck( 'a yes saves what the editor held at the press, then approves it, and tells the two accounts', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_yes ), $s2_saved(), WPCPM_Semester_Report::state( get_post( $s2_post ) ), count( $GLOBALS['mail'] ) ), array( 'approved', 'Typed, then approved.', 'approved', 2 ) );

// An Approve from a page drawn before this release posts no editor: it still asks first.
flash_status_after( WPCPM_Semester_Report_Screen::ACTION_REOPEN, array( 'report' => $s2_post ) );
$GLOBALS['mail'] = array();
run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $s2_post, 'read' => (string) get_post( $s2_post )->post_modified_gmt, '_wpnonce' => 'nonce-' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $s2_post ) );
ck( 'an Approve from As it prints asks first too', array( has( $GLOBALS['died'], '<p>' . esc_html( $s2_question ) . '</p>' ), WPCPM_Semester_Report::state( get_post( $s2_post ) ) ), array( true, 'draft' ) );

$GLOBALS['members'] = array();
ck( 'with no account to email, the question says so', has( screen_html( $E, $COHORT ), esc_attr( 'Approve the report for ' . $s2_name . ', ' . $s2_semester . '? The institution can then read and download it. It has no account to email, so send the PDF by hand.' ) ), true );

// Ask the students: the button in wp-admin is core's, it carries no question of its own (the count is the handler's to
// read), and the server asks with the count.
ob_start();
WPCPM_Semester_Report_Screen::render_ask_form( $s2_post );
$s2_ask = (string) ob_get_clean();
ck( 'Ask the students prints core\'s button in wp-admin, and no browser question', array( has( $s2_ask, '<button type="submit" class="button">Ask the students</button>' ), has( $s2_ask, 'wpcpm-button' ), has( $s2_ask, 'data-wpcpm-confirm' ) ), array( true, false, false ) );

// INS-04: the Draft any semester picker's semester select is labeled.
$GLOBALS['inst_rows'] = array( $E => array( 'record_id' => $E, 'name' => $s2_name, 'stage' => 'Confirmed' ) );
ob_start();
WPCPM_Semester_Report_Screen::render_draft_picker();
$s2_picker = (string) ob_get_clean();
ck( 'the Draft any semester picker\'s semester select has a label bound to it', array( has( $s2_picker, '<label for="wpcpm-draft-cohort">Semester</label>' ), has( $s2_picker, '<select id="wpcpm-draft-cohort" name="cohort">' ) ), array( true, true ) );
unset( $GLOBALS['inst_rows'] );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
