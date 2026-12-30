<?php
/**
 * The site the suite of one company's page runs on (bin/test-sponsor-record-view.php): the whole plugin, every class as
 * the plugin loads it, over the stand-ins for WordPress the screen suites share, with a post store that keeps content,
 * dates and meta, and invented companies, accounts and offers.
 *
 * Nothing of the plugin is stood in for. A page is drawn as the Administrator Dashboard draws it, a form is read off the
 * drawn page as a browser reads it (`forms()`), and a press runs what is hooked on its `admin-post.php` action (`press()`),
 * so a form that names no handler, forgets a field or comes back to another place fails here. `next_request()` empties
 * what the classes keep for one request, so a page drawn after a press reads what the press stored.
 *
 * Loaded with `require __DIR__ . '/stubs/sponsor-record-world.php';` from the suite's header.
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'KB_IN_BYTES', 1024 );
define( 'MB_IN_BYTES', 1048576 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPCPM_PLUGIN_FILE', WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/plugin/' );
define( 'WPCPM_VERSION', 'test' );

$GLOBALS['posts']     = array();
$GLOBALS['pmeta']     = array();
$GLOBALS['transient'] = array();

/** What a store is handed, as core takes the slashes off it: off strings alone, a number or a yes staying what it is. */
function wpcpm_world_unslashed( $value ) {
	return is_array( $value ) ? array_map( 'wpcpm_world_unslashed', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

/** A post, with what the plugin's own post types keep in the row itself. */
class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'draft', $post_title = '', $post_name = '', $post_author = 0, $post_content = '', $post_excerpt = '', $post_parent = 0, $post_date = '', $post_date_gmt = '', $post_modified = '', $post_modified_gmt = '';
}
function wp_insert_post( $postarr, $wp_error = false ) {
	$postarr  = wpcpm_world_unslashed( $postarr );
	$post     = new WP_Post();
	$post->ID = 1000 + count( $GLOBALS['posts'] );
	foreach ( $postarr as $field => $value ) {
		if ( property_exists( $post, $field ) && 'ID' !== $field ) {
			$post->$field = $value;
		}
	}
	$post->post_date_gmt = '' !== $post->post_date_gmt ? $post->post_date_gmt : gmdate( 'Y-m-d H:i:s' );
	$post->post_date     = '' !== $post->post_date ? $post->post_date : $post->post_date_gmt;
	$post->post_modified = $post->post_date;

	$post->post_modified_gmt         = $post->post_date_gmt;
	$GLOBALS['posts'][ $post->ID ]   = $post;
	$GLOBALS['pmeta'][ $post->ID ]   = array();
	foreach ( isset( $postarr['meta_input'] ) ? $postarr['meta_input'] : array() as $key => $value ) {
		$GLOBALS['pmeta'][ $post->ID ][ $key ] = $value;
	}

	return $post->ID;
}
function wp_update_post( $postarr, $wp_error = false ) {
	$postarr = wpcpm_world_unslashed( is_object( $postarr ) ? get_object_vars( $postarr ) : $postarr );
	$post    = get_post( isset( $postarr['ID'] ) ? $postarr['ID'] : 0 );
	if ( null === $post ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'Invalid post ID.' ) : 0;
	}
	foreach ( $postarr as $field => $value ) {
		if ( property_exists( $post, $field ) && 'ID' !== $field ) {
			$GLOBALS['posts'][ $post->ID ]->$field = $value;
		}
	}
	$GLOBALS['posts'][ $post->ID ]->post_modified_gmt = gmdate( 'Y-m-d H:i:s' );

	return $post->ID;
}
function get_post( $id = null ) {
	$id = is_object( $id ) ? $id->ID : (int) $id;

	return isset( $GLOBALS['posts'][ $id ] ) ? clone $GLOBALS['posts'][ $id ] : null;
}
function get_post_meta( $id, $key = '', $single = false ) {
	$held = isset( $GLOBALS['pmeta'][ (int) $id ] ) ? $GLOBALS['pmeta'][ (int) $id ] : array();
	if ( '' === $key ) {
		return array_map( static function ( $value ) { return array( $value ); }, $held );
	}

	return array_key_exists( $key, $held ) ? ( $single ? $held[ $key ] : array( $held[ $key ] ) ) : ( $single ? '' : array() );
}
function update_post_meta( $id, $key, $value, $prev = '' ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = wpcpm_world_unslashed( $value );

	return true;
}
function add_post_meta( $id, $key, $value, $unique = false ) { return update_post_meta( $id, $key, $value ); }
/** Posts as core's query answers them, as far as the plugin asks: type, status, parent, author, IDs, the meta query, the order and the limit. */
function get_posts( $args = array() ) {
	$meta = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
	if ( isset( $args['meta_key'] ) ) {
		$meta[] = array( 'key' => $args['meta_key'] ) + ( isset( $args['meta_value'] ) ? array( 'value' => $args['meta_value'] ) : array( 'compare' => 'EXISTS' ) );
	}
	$out = array();
	foreach ( $GLOBALS['posts'] as $id => $post ) {
		$status = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );
		if ( ( isset( $args['post_type'] ) && ! in_array( $post->post_type, (array) $args['post_type'], true ) )
			|| ( ! in_array( $post->post_status, $status, true ) && ! ( in_array( 'any', $status, true ) && 'trash' !== $post->post_status ) )
			|| ( ! empty( $args['include'] ) && ! in_array( $id, array_map( 'intval', (array) $args['include'] ), true ) )
			|| ( ! empty( $args['post__in'] ) && ! in_array( $id, array_map( 'intval', (array) $args['post__in'] ), true ) )
			|| ( isset( $args['post_parent'] ) && (int) $args['post_parent'] !== (int) $post->post_parent )
			|| ( isset( $args['author'] ) && (int) $args['author'] !== (int) $post->post_author )
			|| ( isset( $args['name'] ) && (string) $args['name'] !== (string) $post->post_name ) ) {
			continue;
		}
		// The matcher the user queries share reads one store: this post's meta stands in it for the moment of the question.
		$users            = $GLOBALS['umeta'];
		$GLOBALS['umeta'] = array( $id => $GLOBALS['pmeta'][ $id ] );
		$meets            = array() === $meta || wpcpm_stub_meta_matches( $id, $meta );
		$GLOBALS['umeta'] = $users;
		if ( $meets ) {
			$out[] = clone $post;
		}
	}
	$order = isset( $args['orderby'] ) && is_array( $args['orderby'] ) ? $args['orderby'] : array( ( isset( $args['orderby'] ) ? $args['orderby'] : 'date' ) => isset( $args['order'] ) ? $args['order'] : 'DESC' );
	usort(
		$out,
		static function ( $a, $b ) use ( $order ) {
			foreach ( $order as $by => $way ) {
				$is = 'ID' === $by ? $a->ID <=> $b->ID : ( 'title' === $by ? strcmp( $a->post_title, $b->post_title ) : strcmp( $a->post_date_gmt, $b->post_date_gmt ) );
				if ( 0 !== $is ) {
					return 'DESC' === strtoupper( $way ) ? -$is : $is;
				}
			}

			return $a->ID <=> $b->ID;
		}
	);
	$limit = isset( $args['numberposts'] ) ? (int) $args['numberposts'] : ( isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 5 );
	$out   = $limit > 0 ? array_slice( $out, 0, $limit ) : $out;

	return isset( $args['fields'] ) && 'ids' === $args['fields'] ? array_column( $out, 'ID' ) : $out;
}

require __DIR__ . '/accounts-screen.php';
require __DIR__ . '/caps.php';
require __DIR__ . '/screen-helpers.php';
require __DIR__ . '/posts.php';
require __DIR__ . '/class-wp-list-table.php';
require_once __DIR__ . '/options-lock-wpdb.php';

/** The database, as far as the locks and the counts over many posts ask: the locks' statements, and no rows for the rest. */
class Record_World_Wpdb extends WPCPM_Test_Options_Wpdb {
	public $posts = 'wp_posts', $postmeta = 'wp_postmeta', $usermeta = 'wp_usermeta', $users = 'wp_users';
	public function get_results( $sql, $output = '' ) { return array(); }
	public function get_col( $sql ) { return array(); }
	public function get_row( $sql, $output = '' ) { return null; }
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}
$GLOBALS['wpdb'] = new Record_World_Wpdb();

foreach (
	array(
		'get_post_status'       => static function ( $id ) { $post = get_post( $id ); return null === $post ? false : $post->post_status; },
		'get_post_type'         => static function ( $id ) { $post = get_post( $id ); return null === $post ? false : $post->post_type; },
		'get_the_title'         => static function ( $id ) { $post = get_post( $id ); return null === $post ? '' : $post->post_title; },
		'get_permalink'         => static function ( $id = 0 ) { $post = get_post( $id ); return null === $post ? false : 'https://example.test/' . $post->post_name . '/'; },
		'get_post_time'         => static function ( $format, $gmt = false, $post = null ) { return 'U' === $format ? strtotime( get_post( $post )->post_date_gmt . ' UTC' ) : gmdate( $format, strtotime( get_post( $post )->post_date_gmt . ' UTC' ) ); },
		'get_post_timestamp'    => static function ( $post = null, $field = 'date' ) { return strtotime( get_post( $post )->post_date_gmt . ' UTC' ); },
		'home_url'              => static function ( $path = '' ) { return 'https://example.test' . ( '' === $path ? '' : '/' . ltrim( $path, '/' ) ); },
		'site_url'              => static function ( $path = '' ) { return 'https://example.test' . $path; },
		'wp_login_url'          => static function ( $to = '' ) { return 'https://example.test/wp-login.php'; },
		'wp_date'               => static function ( $format, $time = null, $zone = null ) { return gmdate( $format, null === $time ? time() : (int) $time ); },
		'date_i18n'             => static function ( $format, $time = false ) { return gmdate( $format, false === $time ? time() : (int) $time ); },
		'current_time'          => static function ( $type, $gmt = 0 ) { return 'timestamp' === $type || 'U' === $type ? time() : gmdate( 'mysql' === $type ? 'Y-m-d H:i:s' : $type ); },
		'wp_timezone'           => static function () { return new DateTimeZone( 'UTC' ); },
		'wp_timezone_string'    => static function () { return 'UTC'; },
		'is_email'              => static function ( $email ) { return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? (string) $email : false; },
		'sanitize_email'        => static function ( $email ) { return trim( (string) $email ); },
		'sanitize_user'         => static function ( $login, $strict = false ) { return preg_replace( '/[^a-z0-9 _.\-@]/i', '', (string) $login ); },
		'sanitize_html_class'   => static function ( $name, $fallback = '' ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $name ); },
		'username_exists'       => static function ( $login ) { $user = get_user_by( 'login', $login ); return $user ? $user->ID : false; },
		'email_exists'          => static function ( $email ) { $user = get_user_by( 'email', $email ); return $user ? $user->ID : false; },
		'wp_generate_password'  => static function ( $length = 12, $special = true, $extra = false ) { return substr( str_repeat( md5( (string) wp_rand() ), 4 ), 0, $length ); },
		'wp_rand'               => static function ( $min = 0, $max = 4294967295 ) { return mt_rand( $min, min( $max, mt_getrandmax() ) ); },
		'wp_kses'               => static function ( $html, $allowed = array(), $protocols = array() ) { return (string) $html; },
		'wp_kses_post'          => static function ( $html ) { return (string) $html; },
		'esc_textarea'          => static function ( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); },
		'esc_url_raw'           => static function ( $url, $protocols = null ) { return 1 === preg_match( '#^https?://#i', trim( (string) $url ) ) ? trim( (string) $url ) : ''; },
		'esc_attr_e'            => static function ( $text, $domain = '' ) { echo esc_attr( $text ); },
		'esc_attr_x'            => static function ( $text, $context, $domain = '' ) { return esc_attr( $text ); },
		'esc_html_x'            => static function ( $text, $context, $domain = '' ) { return esc_html( $text ); },
		'_x'                    => static function ( $text, $context, $domain = '' ) { return $text; },
		'_e'                    => static function ( $text, $domain = '' ) { echo $text; },
		'selected'              => static function ( $a, $b = true, $show = true ) { $out = (string) $a === (string) $b ? " selected='selected'" : ''; if ( $show ) { echo $out; } return $out; },
		'checked'               => static function ( $a, $b = true, $show = true ) { $out = (string) $a === (string) $b ? " checked='checked'" : ''; if ( $show ) { echo $out; } return $out; },
		'disabled'              => static function ( $a, $b = true, $show = true ) { $out = (string) $a === (string) $b ? " disabled='disabled'" : ''; if ( $show ) { echo $out; } return $out; },
		'wp_parse_url'          => static function ( $url, $part = -1 ) { return parse_url( (string) $url, $part ); },
		'wp_parse_str'          => static function ( $text, &$out ) { parse_str( (string) $text, $out ); },
		'wp_http_validate_url'  => static function ( $url ) { return $url; },
		'wp_json_encode'        => static function ( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); },
		'wp_specialchars_decode' => static function ( $text, $quotes = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $text, $quotes ); },
		'wp_salt'               => static function ( $scheme = 'auth' ) { return 'salt'; },
		'wp_hash'               => static function ( $data, $scheme = 'auth' ) { return md5( 'salt' . $data ); },
		'get_transient'         => static function ( $key ) { return array_key_exists( $key, $GLOBALS['transient'] ) ? $GLOBALS['transient'][ $key ] : false; },
		'set_transient'         => static function ( $key, $value, $for = 0 ) { $GLOBALS['transient'][ $key ] = $value; return true; },
		'delete_transient'      => static function ( $key ) { unset( $GLOBALS['transient'][ $key ] ); return true; },
		'add_option'            => static function ( $key, $value = '', $old = '', $autoload = null ) { if ( array_key_exists( $key, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $key ] = $value; return true; },
		'wp_revisions_enabled'  => static function ( $post ) { return true; },
		'wp_get_post_revisions' => static function ( $post = 0, $args = null ) { return array(); },
		'get_locale'            => static function () { return 'en_US'; },
		'get_user_locale'       => static function ( $user = 0 ) { return 'en_US'; },
		'is_admin'              => static function () { return false; },
		'is_user_logged_in'     => static function () { return $GLOBALS['uid'] > 0; },
		'is_multisite'          => static function () { return false; },
		'has_action'            => static function ( $hook, $what = false ) { return ! empty( $GLOBALS['hooks'][ $hook ] ); },
		'add_shortcode'         => static function ( $tag, $callback ) {},
		'register_post_type'    => static function ( $type, $args = array() ) {},
		'register_post_meta'    => static function ( $type, $key, $args = array() ) {},
		'get_term'              => static function ( $id, $taxonomy = '' ) { return null; },
		'get_terms'             => static function ( $args = array() ) { return array(); },
		'get_page_by_path'      => static function ( $path, $output = 'OBJECT', $type = 'page' ) { $found = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'name' => $path, 'numberposts' => 1 ) ); return array() === $found ? null : $found[0]; },
		'wp_referer_field'      => static function ( $show = true ) { return ''; },
		'wp_list_pluck'         => static function ( $list, $field, $index = null ) { return array_column( array_map( static function ( $one ) { return (array) $one; }, $list ), $field, $index ); },
		'did_action'            => static function ( $hook ) { return 0; },
		'doing_filter'          => static function ( $hook = null ) { return false; },
		'is_feed'               => static function () { return false; },
		'is_page'               => static function ( $page = '' ) { return true; },
		'is_ssl'                => static function () { return true; },
		'is_login'              => static function () { return false; },
		'is_author'             => static function () { return false; },
		'has_term'              => static function ( ...$args ) { return false; },
		'get_term_link'         => static function ( ...$args ) { return ''; },
		'get_queried_object_id' => static function () { return 0; },
		'get_queried_object'    => static function () { return null; },
		'wp_get_environment_type' => static function () { return 'local'; },
		'current_datetime'      => static function () { return new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ); },
		'get_avatar_url'        => static function ( ...$args ) { return ''; },
		'wp_verify_nonce'       => static function ( $nonce, $action = -1 ) { return wp_create_nonce( $action ) === $nonce ? 1 : false; },
		'wp_validate_redirect'  => static function ( $to, $else = '' ) { return 0 === strpos( (string) $to, 'https://example.test/' ) ? $to : $else; },
		'user_trailingslashit'  => static function ( $path, $type = '' ) { return rtrim( $path, '/' ) . '/'; },
		'update_meta_cache'     => static function ( ...$args ) { return true; },
		'_prime_post_caches'    => static function ( ...$args ) {},
		'wp_prime_option_caches' => static function ( ...$args ) {},
		'wp_mkdir_p'            => static function ( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0755, true ); },
		'wp_is_writable'        => static function ( $dir ) { return is_writable( $dir ); },
		'wp_update_user'        => static function ( $data ) { return isset( $data['ID'] ) ? (int) $data['ID'] : 0; },
		'maybe_serialize'       => static function ( $data ) { return is_array( $data ) || is_object( $data ) ? serialize( $data ) : $data; },
		'get_term_by'           => static function ( $field, $value, $taxonomy = '' ) { return false; },
		'get_term_children'     => static function ( $id, $taxonomy = '' ) { return array(); },
		'term_exists'           => static function ( $term, $taxonomy = '' ) { return null; },
		'get_query_var'         => static function ( $name, $else = '' ) { return $else; },
		'is_singular'           => static function ( $types = '' ) { return true; },
		'is_404'                => static function () { return false; },
		'in_the_loop'           => static function () { return true; },
		'is_main_query'         => static function () { return true; },
		'status_header'         => static function ( $code, $words = '' ) {},
		'wp_logout_url'         => static function ( $to = '' ) { return 'https://example.test/wp-login.php?action=logout'; },
		'network_home_url'      => static function ( $path = '' ) { return 'https://example.test' . $path; },
		'determine_locale'      => static function () { return 'en_US'; },
		'is_locale_switched'    => static function () { return false; },
		'switch_to_user_locale' => static function ( $user ) { return false; },
		'restore_previous_locale' => static function () { return false; },
		'_nx'                   => static function ( $one, $many, $count, $context, $domain = '' ) { return 1 === (int) $count ? $one : $many; },
		'get_the_date'          => static function ( $format = '', $post = null ) { return gmdate( '' !== $format ? $format : 'F j, Y', strtotime( get_post( $post )->post_date_gmt . ' UTC' ) ); },
		'get_the_modified_date' => static function ( $format = '', $post = null ) { return gmdate( '' !== $format ? $format : 'F j, Y', strtotime( get_post( $post )->post_modified_gmt . ' UTC' ) ); },
		'get_edit_post_link'    => static function ( $id = 0, $context = 'display' ) { return 'https://example.test/wp-admin/post.php?post=' . $id . '&action=edit'; },
		'get_preview_post_link' => static function ( $post = null ) { return 'https://example.test/?p=1&preview=true'; },
		'wp_get_attachment_image' => static function ( ...$args ) { return ''; },
		'wp_get_attachment_image_src' => static function ( ...$args ) { return false; },
		'clean_post_cache'      => static function ( $post ) {},
		'wp_using_ext_object_cache' => static function ( $using = null ) { return false; },
		'wp_delete_file'        => static function ( $file ) { if ( is_file( $file ) ) { unlink( $file ); } },
		'get_temp_dir'          => static function () { return sys_get_temp_dir() . '/'; },
		'wp_style_is'           => static function ( $handle, $list = 'enqueued' ) { return false; },
		'wp_script_is'          => static function ( $handle, $list = 'enqueued' ) { return false; },
		'wp_register_style'     => static function ( ...$args ) { return true; },
		'wp_register_script'    => static function ( ...$args ) { return true; },
		'wp_localize_script'    => static function ( ...$args ) { return true; },
		'wp_add_inline_style'   => static function ( ...$args ) { return true; },
		'wp_add_inline_script'  => static function ( ...$args ) { return true; },
		'wp_set_script_translations' => static function ( ...$args ) { return true; },
		'wp_enqueue_script'     => static function ( ...$args ) {},
		'wp_enqueue_style'      => static function ( ...$args ) {},
		'wp_unique_id'          => static function ( $prefix = '' ) { static $n = 0; return $prefix . ( ++$n ); },
		'nocache_headers'       => static function () {},
		'wp_doing_ajax'         => static function () { return false; },
		'wp_doing_cron'         => static function () { return false; },
		'wp_max_upload_size'    => static function () { return 10485760; },
		'size_format'           => static function ( $bytes, $decimals = 0 ) { return round( $bytes / 1048576, $decimals ) . ' MB'; },
		'wp_mail'               => static function ( $to, $subject, $body, $headers = '', $files = array() ) { $GLOBALS['posted'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body ); return true; },
		'wp_strip_all_tags'     => static function ( $text, $breaks = false ) { return trim( strip_tags( (string) $text ) ); },
		'wp_trim_words'         => static function ( $text, $n = 55, $more = null ) { return (string) $text; },
		'wptexturize'           => static function ( $text ) { return (string) $text; },
		'wpautop'               => static function ( $text ) { return '<p>' . $text . '</p>'; },
		'make_clickable'        => static function ( $text ) { return (string) $text; },
		'trailingslashit'       => static function ( $text ) { return rtrim( (string) $text, '/' ) . '/'; },
		'untrailingslashit'     => static function ( $text ) { return rtrim( (string) $text, '/' ); },
		'wp_get_upload_dir'     => static function () { return array( 'basedir' => sys_get_temp_dir() . '/wpcpm-record-world', 'baseurl' => 'https://example.test/uploads', 'error' => false ); },
		'wp_upload_dir'         => static function () { return array( 'basedir' => sys_get_temp_dir() . '/wpcpm-record-world', 'baseurl' => 'https://example.test/uploads', 'error' => false ); },
		'wp_set_post_terms'     => static function ( ...$args ) { return array(); },
		'wp_get_attachment_image_url' => static function ( ...$args ) { return false; },
		'wp_untrash_post'       => static function ( $id ) { return get_post( $id ); },
		'get_theme_support'     => static function ( ...$args ) { return false; },
		'sanitize_textarea_field' => static function ( $text ) { return trim( strip_tags( (string) $text ) ); },
		'wp_check_invalid_utf8' => static function ( $text, $strip = false ) { return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : ''; },
		'shortcode_atts'        => static function ( $pairs, $atts, $tag = '' ) { return array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) ); },
		'get_avatar'            => static function ( ...$args ) { return ''; },
	) as $wpcpm_name => $wpcpm_work
) {
	$GLOBALS['wp_functions'][ $wpcpm_name ] = $wpcpm_work;
	if ( ! function_exists( $wpcpm_name ) ) {
		$wpcpm_ref = 'wp_parse_str' === $wpcpm_name ? '$text, &$out' : '...$args';
		$wpcpm_do  = 'wp_parse_str' === $wpcpm_name ? 'parse_str( (string) $text, $out );' : 'return $GLOBALS["wp_functions"]["' . $wpcpm_name . '"]( ...$args );';
		// phpcs:ignore Squiz.PHP.Eval.Discouraged -- The names and the bodies are the list above, in a suite's stand-in.
		eval( 'function ' . $wpcpm_name . '( ' . $wpcpm_ref . ' ) { ' . $wpcpm_do . ' }' );
	}
}

/** The account WordPress makes for a company: the next ID, with the role and the address asked for. */
function wp_insert_user( $fields ) {
	$id   = 1 + max( array_keys( $GLOBALS['users'] ) );
	$user = new WP_User( $id, $fields['display_name'], array( $fields['role'] ), $fields['user_login'] );

	$user->user_email = $fields['user_email'];

	$GLOBALS['users'][ $id ] = $user;
	$GLOBALS['umeta'][ $id ] = array();

	return $id;
}

// The whole plugin, in its own order: the command line's class alone is left out, as it is on a page.
preg_match_all( "#require_once WPCPM_PLUGIN_DIR \. '([^']+)'#", (string) file_get_contents( WPCPM_PLUGIN_FILE ), $wpcpm_files );
foreach ( $wpcpm_files[1] as $wpcpm_file ) {
	if ( 'includes/class-wpcpm-cli.php' !== $wpcpm_file ) {
		require_once WPCPM_PLUGIN_DIR . $wpcpm_file;
	}
}

// What every class holds before a request: `next_request()` puts it back, as a new request starts with it.
$GLOBALS['statics'] = array();
foreach ( get_declared_classes() as $wpcpm_class ) {
	if ( 0 !== strpos( $wpcpm_class, 'WPCPM_' ) ) {
		continue;
	}
	foreach ( ( new ReflectionClass( $wpcpm_class ) )->getProperties( ReflectionProperty::IS_STATIC ) as $wpcpm_prop ) {
		if ( $wpcpm_prop->getDeclaringClass()->getName() === $wpcpm_class ) {
			if ( PHP_VERSION_ID < 80100 ) {
				$wpcpm_prop->setAccessible( true );
			}
			$GLOBALS['statics'][] = array( $wpcpm_prop, $wpcpm_prop->getValue() );
		}
	}
}

/** Start another request: nothing a class kept for the last one is there, what it stored is. */
function next_request() {
	foreach ( $GLOBALS['statics'] as $one ) {
		$one[0]->setValue( null, $one[1] );
	}
}

/** The accounts lists' classes, as the plugin's main file loads them on demand. */
function wpcpm_load_accounts_tables() {
	foreach ( array( 'class-wpcpm-accounts-table.php', 'modules/class-wpcpm-students-table.php', 'modules/class-wpcpm-mentors-table.php', 'modules/class-wpcpm-administrators-table.php', 'modules/class-wpcpm-institutions-table.php', 'modules/class-wpcpm-sponsors-table.php' ) as $file ) {
		require_once WPCPM_PLUGIN_DIR . 'includes/' . $file;
	}
}

/* ---- the invented site ----------------------------------------------------- */

/** A page of the site at a slug. */
function world_page( $slug ) {
	return wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug ) );
}

/** An account of the site. */
function person( $id, $name, array $roles = array(), $email = '' ) {
	$user = new WP_User( $id, $name, $roles );

	$user->user_email        = '' !== $email ? $email : strtolower( str_replace( ' ', '.', $name ) ) . '@example.org';
	$GLOBALS['users'][ $id ] = $user;
	$GLOBALS['umeta'][ $id ] = isset( $GLOBALS['umeta'][ $id ] ) ? $GLOBALS['umeta'][ $id ] : array();

	return $id;
}

/** A company on the site; its key. */
function company( $name, array $more = array() ) {
	$key = isset( $more['record_id'] ) ? $more['record_id'] : WPCPM_Sponsors_Index::mint_key();
	WPCPM_Sponsors_Index::insert( array_merge( WPCPM_Sponsors_Index::empty_row(), array( 'record_id' => $key, 'name' => $name, 'status' => 'Approved' ), $more ) );
	WPCPM_Sponsors_Index::forget();

	return $key;
}

/** The site at rest: two pages, the three switches a company's page reads, one Administrator, no company. */
function empty_site() {
	next_request();
	foreach ( array( 'posts', 'pmeta', 'transient', 'opts', 'umeta', 'users', 'mails', 'sent', 'scheduled', 'posted' ) as $name ) {
		$GLOBALS[ $name ] = array();
	}
	$GLOBALS['uid']  = 1;
	$GLOBALS['caps'] = array( 1 => true, 2 => true ); // The two Administrators, and nobody else.
	person( 1, 'Olga Example', array( WPCPM_Roles::ROLE_ADMIN ), 'olga@example.org' );
	person( 2, 'Piotr Example', array( WPCPM_Roles::ROLE_ADMIN ), 'piotr@example.org' );
	$GLOBALS['opts'] = array(
		WPCPM_Administrators_Dashboard::OPT_PAGE => world_page( 'administrator-dashboard' ),
		WPCPM_Sponsors_Dashboard::OPT_PAGE       => world_page( 'sponsor-dashboard' ),
		WPCPM_Sponsors_Migration::OPT_REPORT     => array( 'complete' => true, 'at' => time() ),
	);
}

/* ---- a page and a press ----------------------------------------------------- */

/** The query of an address, as PHP reads it. */
function query_of( $url ) {
	parse_str( (string) parse_url( (string) $url, PHP_URL_QUERY ), $query );

	return $query;
}

/** The Sponsors view as the Administrator Dashboard draws it for an address or a query, on a request of its own. */
function page( $query ) {
	next_request();
	request( is_array( $query ) ? $query + array( 'wpcpm_view' => 'sponsors' ) : query_of( $query ) );

	return run(
		static function () {
			$frame = new ReflectionMethod( 'WPCPM_Administrators_Dashboard', 'people_frame' );
			if ( PHP_VERSION_ID < 80100 ) {
				$frame->setAccessible( true );
			}
			ob_start();
			WPCPM_UI::enter( 'administrator' );
			try {
				WPCPM_Sponsors_View::render( $frame->invoke( null ) );
			} finally {
				WPCPM_UI::leave();
				$html = (string) ob_get_clean();
			}

			return $html;
		}
	);
}

/** What page() drew, or what stopped it. */
function drawn( $query ) {
	$out = page( $query );

	return '' !== $out['error'] ? 'threw ' . $out['error'] : ( '' !== $out['died'] ? 'died ' . $out['died'] : (string) $out['value'] );
}

/** Markup as a document. */
function dom( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
	libxml_clear_errors();

	return new DOMXPath( $dom );
}

/** The markup of the one element with an id, '' when no element or two hold it. */
function part( $html, $id ) {
	$x     = dom( $html );
	$found = $x->query( '//*[@id="' . $id . '"]' );

	return 1 === $found->length ? (string) $found->item( 0 )->ownerDocument->saveHTML( $found->item( 0 ) ) : '';
}

/** The words of some markup, in one line. */
function words( $html ) {
	return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( strip_tags( str_replace( '<', ' <', (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * Every form a page holds, as a browser would post it: `to` (its address), `method`, `fields` (what it posts untouched), `buttons`
 * (its buttons' words) and `asks` (what it asks before it posts).
 */
function forms( $html, $action = '' ) {
	$x     = dom( $html );
	$forms = array();

	foreach ( $x->query( '//form' ) as $form ) {
		$pairs   = array();
		$buttons = array();
		$id      = $form->getAttribute( 'id' );
		$own     = './/input|.//select|.//textarea|.//button' . ( '' !== $id ? '|//button[@form="' . $id . '"]|//input[@form="' . $id . '"]' : '' );
		foreach ( $x->query( $own, $form ) as $box ) {
			$name = $box->getAttribute( 'name' );
			$type = strtolower( $box->getAttribute( 'type' ) );
			if ( 'button' === $box->nodeName ) {
				$buttons[] = trim( preg_replace( '/\s+/u', ' ', $box->textContent ) );
			} elseif ( '' === $name || $box->hasAttribute( 'disabled' ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $box->hasAttribute( 'checked' ) ) ) {
				continue;
			} elseif ( 'select' === $box->nodeName ) {
				$picked = $x->query( './/option[@selected]', $box );
				$picked = $picked->length ? $picked : $x->query( './/option', $box );
				foreach ( $box->hasAttribute( 'multiple' ) ? $picked : array( $picked->item( 0 ) ) as $option ) {
					$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : $option->textContent );
				}
			} else {
				$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( 'textarea' === $box->nodeName ? preg_replace( '/^\n/', '', $box->textContent ) : $box->getAttribute( 'value' ) );
			}
		}
		parse_str( implode( '&', $pairs ), $fields );
		if ( '' === $action || ( isset( $fields['action'] ) && $action === $fields['action'] ) ) {
			$forms[] = array( 'to' => $form->getAttribute( 'action' ), 'method' => strtolower( $form->getAttribute( 'method' ) ), 'fields' => $fields, 'buttons' => $buttons, 'asks' => $form->getAttribute( 'data-wpcpm-confirm' ) );
		}
	}

	return $forms;
}

/**
 * Press a drawn form, with what was typed in it, and yes to what it asks: what is hooked on its action runs, as
 * admin-post.php runs it.
 *
 * @param array|null $form  One of forms(), or null when the page does not draw it.
 * @param array      $typed Field => value, over what the form posts untouched.
 * @return string Where it went, or what stopped it.
 */
function press( $form, array $typed = array() ) {
	if ( ! is_array( $form ) ) {
		return 'no such form';
	}

	next_request();
	$fields = array_merge( $form['fields'], $typed, array( 'wpcpm_confirmed' => '1' ) );
	$hook   = 'admin_post_' . ( isset( $fields['action'] ) ? $fields['action'] : '' );
	request( query_of( $form['to'] ), wpcpm_world_slashed( $fields ) );

	if ( 'post' !== $form['method'] || false === strpos( $form['to'], 'admin-post.php' ) || empty( $GLOBALS['hooks'][ $hook ] ) ) {
		return 'nothing takes ' . $hook;
	}

	$out = run( static function () use ( $hook ) { do_action( $hook ); return 'the handler ended'; } );

	return '' !== $out['redirect'] ? $out['redirect'] : ( '' !== $out['died'] ? 'died ' . $out['died'] : ( '' !== $out['error'] ? 'threw ' . $out['error'] : (string) $out['value'] ) );
}

/** Posted fields as WordPress hands them to a handler: slashed. */
function wpcpm_world_slashed( $value ) {
	return is_array( $value ) ? array_map( 'wpcpm_world_slashed', $value ) : addslashes( (string) $value );
}

( new WPCPM_Sponsors() )->boot();
