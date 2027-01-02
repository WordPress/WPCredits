<?php
/**
 * uninstall.php, run whole and the way WordPress runs it (the deep check of 1.109.1, TRACKS-2
 * with SURFACES-1 and TESTS-DOCS-1, and SURFACES-7).
 *
 * WordPress includes the file from inside `uninstall_plugin()` in wp-admin/includes/plugin.php,
 * and `wp plugin uninstall` calls the same function, so the file's top level is a function's
 * scope and not the global one: a global the file reads has to be declared there. No suite ran
 * the file before this one. bin/test-track-store.php reads it as text, and neither a text check
 * nor an include at a script's own top level can see a missing `global $wpdb;`, which is how the
 * option sweep came to die on a call to `get_col()` on null on every attempt to delete the
 * plugin, with the Track Builder's clean-up and everything after it never run.
 *
 * So the file is included here whole, from inside a function shaped like core's, and every class
 * it requires is the plugin's own, loaded by the file itself: a class the clean-up reaches for and
 * the file forgets to require is a fatal here as it is on a site, which is why nothing below loads
 * a plugin class first and the names the site is seeded with are written out. WordPress is a small
 * site in memory: an options table with its transients, posts with their meta and revisions, users
 * with their meta, roles and capabilities, the cron schedule, the mail sent, and a `$wpdb` global
 * that runs the few statements the clean-up sends against those tables and keeps each one. A
 * statement, or a query argument, that the stand-ins do not model is kept apart and fails a check,
 * so nothing passes by being quietly ignored.
 *
 * The run also covers what the Track Builder keeps outside its posts and options, which the file
 * did not remove: the lock a publish run holds, and the copies of the base's schema and of Learn's
 * courses the track editor reads (SURFACES-7).
 *
 * And the rewrite rules: the file flushes them once, so the sponsor badge's rule leaves the stored
 * rules with the plugin (1.113.0). The flush is recorded, not run: nothing here keeps rules.
 *
 * And the sponsor report's two classes, the store and its numbers, which the file requires itself,
 * so the Sponsors module's clean-up can reach the store without a fatal (1.115.0). A seeded report
 * names a real file under the private files' base, so its own delete_all() is proved to remove the
 * post, every meta row, and the file, which a stand-in for wp_delete_file() records as forgotten,
 * and the lock a request that died drafting a report left behind, found by its prefix.
 * The sponsor event store (1.117.0) is required by the file the same way, and its delete_all(),
 * which the Sponsors module's uninstall calls, is proved to remove every event, a trashed one
 * included, with every meta row it held, the person on it, its call link and the row saying the
 * person is still to be told among them, and the lock a request left behind, while the person's
 * account stays; the drain that tells the people on an event comes off the clock with the rest.
 *
 * Run from the plugin root:  php bin/test-uninstall.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
// Core's: a serialized string comes back as what was stored, anything else as it is.
function maybe_unserialize( $data ) {
	if ( is_string( $data ) && preg_match( '/^(a|s|i|b|d|O|N):/', $data ) ) {
		$value = @unserialize( $data );
		return false === $value && 'b:0;' !== $data ? $data : $value;
	}
	return $data;
}

// WordPress defines these in `wp_initial_constants()`, before any plugin code runs, the uninstall
// request included, and the clean-up reads one of them: the Sponsors module reads each offer on
// the way to deleting it, and the offer reads the settings' defaults. The plugin's own constants
// (WPCPM_VERSION, WPCPM_PLUGIN_DIR and the rest) are left undefined: uninstall.php does not load
// the main plugin file, and neither does core before including it, so a class that reached for
// one on the way out would be a fatal on a site as it would be here.
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'YEAR_IN_SECONDS', 31536000 );

// The sponsor report's file lives in this run's own directory, which goes with everything else it
// wrote when the run ends, however it ends (bin/stubs/temp-dir.php).
require_once __DIR__ . '/stubs/temp-dir.php';

$GLOBALS['opts']      = array(); // The options table: name => value.
$GLOBALS['posts']     = array(); // ID => WP_Post.
$GLOBALS['pmeta']     = array(); // Post ID => key => value. A row may outlive its post.
$GLOBALS['users']     = array(); // User ID => its roles and the capabilities granted to it alone.
$GLOBALS['umeta']     = array(); // User ID => key => value.
$GLOBALS['roles']     = array(); // Slug => WP_Role.
$GLOBALS['cron']      = array(); // Each scheduled event: its hook and its arguments.
$GLOBALS['mail']      = array(); // Each message handed to wp_mail().
$GLOBALS['unmodeled'] = array(); // Anything asked of a stand-in that it does not model.
$GLOBALS['flushes']   = array(); // Each flush of the rewrite rules: whether it was hard.
$GLOBALS['forgotten'] = array(); // Each path WPCPM_Private_Files::forget() asked wp_delete_file() to remove.
$GLOBALS['next_id']   = 100;

class WP_Post {
	public $ID = 0, $post_type = 'post', $post_status = 'publish', $post_title = '', $post_content = '', $post_parent = 0, $post_author = 0;
}
class WP_Role {
	public $name, $capabilities;
	public function __construct( $name, $capabilities ) { $this->name = $name; $this->capabilities = $capabilities; }
	public function remove_cap( $cap ) { unset( $this->capabilities[ $cap ] ); }
}

/** An account, read from and written back to the users table above, as WordPress keeps it in its meta. */
class WP_User {
	public $ID = 0, $roles = array(), $caps = array();
	public function __construct( $id = 0 ) {
		$this->ID = (int) $id;
		if ( isset( $GLOBALS['users'][ $this->ID ] ) ) {
			$this->roles = $GLOBALS['users'][ $this->ID ]['roles'];
			$this->caps  = $GLOBALS['users'][ $this->ID ]['caps'];
		}
	}
	public function exists() { return isset( $GLOBALS['users'][ $this->ID ] ); }
	public function remove_role( $role ) { $this->roles = array_values( array_diff( $this->roles, array( $role ) ) ); $this->save(); }
	public function set_role( $role ) { $this->roles = array( $role ); $this->save(); }
	public function remove_cap( $cap ) { unset( $this->caps[ $cap ] ); $this->save(); }
	private function save() { $GLOBALS['users'][ $this->ID ] = array( 'roles' => $this->roles, 'caps' => $this->caps ); }
}

/**
 * The database, as far as the clean-up reaches it.
 *
 * `esc_like()` escapes as WordPress does and `prepare()` quotes as SQL does, and a statement is
 * read back against the options and posts tables above, a LIKE pattern matching the way MySQL
 * matches one: `\_` is an underscore, `_` any one character and `%` any run, compared without
 * regard to case as the table's collation compares. Every statement is kept in `$queries`, in
 * the order it was sent.
 */
class WPCPM_Test_Wpdb {
	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $posts   = 'wp_posts';
	public $queries = array();

	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$next = 0;

		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( $args, &$next ) {
				$arg = isset( $args[ $next ] ) ? $args[ $next ] : '';
				++$next;

				return '%d' === $m[0] ? (string) (int) $arg : "'" . str_replace( "'", "''", (string) $arg ) . "'";
			},
			$query
		);
	}

	public function get_col( $query ) {
		$this->queries[] = $query;

		// A list may ask for its rows oldest first (the Mentor Status Checker's waiting mentors,
		// 1.122.4), which the order the rows were stored in already is.
		if ( preg_match( '/^SELECT option_name FROM wp_options WHERE (.+?)(?: ORDER BY option_id ASC)?$/s', $query, $m ) ) {
			$patterns = like_patterns( $m[1] );

			if ( null !== $patterns ) {
				return array_values( array_filter( array_map( 'strval', array_keys( $GLOBALS['opts'] ) ), function ( $name ) use ( $patterns ) { return like_any( $patterns, $name ); } ) );
			}
		}

		if ( preg_match( "/^SELECT ID FROM wp_posts WHERE post_type = '([^']*)'$/", $query, $m ) ) {
			$ids = array();

			foreach ( $GLOBALS['posts'] as $post ) {
				if ( $post->post_type === $m[1] ) {
					$ids[] = (string) $post->ID; // As a column comes back from MySQL: strings.
				}
			}

			return $ids;
		}

		$GLOBALS['unmodeled'][] = 'get_col: ' . $query;

		return array();
	}

	/**
	 * The Mentor Status Checker's waiting rows (1.122.5): names and values under a prefix, oldest
	 * first, each value as MySQL hands it back, serialized.
	 *
	 * @param string $query  The statement.
	 * @param string $output Core's output shape.
	 * @return array
	 */
	public function get_results( $query, $output = 'OBJECT' ) {
		$this->queries[] = $query;

		if ( preg_match( '/^SELECT option_name, option_value FROM wp_options WHERE (.+?) ORDER BY option_id ASC$/s', $query, $m ) ) {
			$patterns = like_patterns( $m[1] );

			if ( null !== $patterns ) {
				$rows = array();

				foreach ( $GLOBALS['opts'] as $name => $value ) {
					if ( like_any( $patterns, (string) $name ) ) {
						$rows[] = array( 'option_name' => (string) $name, 'option_value' => is_scalar( $value ) ? (string) $value : serialize( $value ) );
					}
				}

				return $rows;
			}
		}

		$GLOBALS['unmodeled'][] = 'get_results: ' . $query;

		return array();
	}

	public function query( $query ) {
		$this->queries[] = $query;

		if ( preg_match( '/^DELETE FROM wp_options WHERE (.+)$/s', $query, $m ) ) {
			$patterns = like_patterns( $m[1] );

			if ( null !== $patterns ) {
				$gone = 0;

				foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
					if ( like_any( $patterns, (string) $name ) ) {
						unset( $GLOBALS['opts'][ $name ] );
						++$gone;
					}
				}

				return $gone;
			}
		}

		if ( preg_match( '/^DROP TABLE IF EXISTS \w+$/', $query ) ) {
			return true;
		}

		$GLOBALS['unmodeled'][] = 'query: ' . $query;

		return false;
	}
}

/**
 * The patterns of a WHERE clause made of `option_name LIKE '...'` tests joined by OR, the one shape
 * the clean-up sends; null for anything else, which is kept as unmodeled.
 *
 * @param string $where The clause.
 * @return string[]|null
 */
function like_patterns( $where ) {
	if ( ! preg_match_all( "/option_name LIKE '((?:[^']|'')*)'/", $where, $found ) ) {
		return null;
	}

	$rebuilt = implode( ' OR ', array_map( function ( $p ) { return "option_name LIKE '" . $p . "'"; }, $found[1] ) );

	return $rebuilt === $where ? array_map( function ( $p ) { return str_replace( "''", "'", $p ); }, $found[1] ) : null;
}

/**
 * Whether a name matches any of the patterns, as MySQL's LIKE reads one.
 *
 * @param string[] $patterns The patterns.
 * @param string   $name     The option name.
 * @return bool
 */
function like_any( $patterns, $name ) {
	foreach ( $patterns as $pattern ) {
		$regex = '';
		$len   = strlen( $pattern );

		for ( $i = 0; $i < $len; ++$i ) {
			$c = $pattern[ $i ];

			if ( '\\' === $c && $i + 1 < $len ) {
				++$i;
				$regex .= preg_quote( $pattern[ $i ], '/' );
			} elseif ( '%' === $c ) {
				$regex .= '.*';
			} elseif ( '_' === $c ) {
				$regex .= '.';
			} else {
				$regex .= preg_quote( $c, '/' );
			}
		}

		if ( 1 === preg_match( '/^' . $regex . '$/is', $name ) ) {
			return true;
		}
	}

	return false;
}

$wpdb = new WPCPM_Test_Wpdb();

function plugin_dir_path( $file ) { return rtrim( dirname( $file ), '/' ) . '/'; }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function __( $s, $d = null ) { return $s; }
function apply_filters( $tag, $value ) { return $value; }
// A real directory, under this run's own temporary one, so a stored path resolves through
// realpath() the way it does on a live site and WPCPM_Private_Files::forget() is exercised for
// real rather than short-circuited by a base that can never exist.
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => rtrim( wpcpm_test_temp_dir(), '/' ) . '/uploads', 'baseurl' => 'https://example.test/wp-content/uploads' ); }
// WordPress's own delete, recorded before it runs: forget() calls this on the one path it resolves,
// and nothing else in this run's clean-up ever does.
function wp_delete_file( $file ) { $GLOBALS['forgotten'][] = $file; if ( file_exists( $file ) ) { unlink( $file ); } }

function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $default; }
function get_site_option( $name, $default = false ) { return get_option( $name, $default ); } // One site, as WordPress answers there.
function is_multisite() { global $argv; return isset( $argv[1] ) && 'on-a-network' === $argv[1]; }
function delete_option( $name ) {
	if ( ! array_key_exists( $name, $GLOBALS['opts'] ) ) {
		return false; // WordPress answers false for an option that is not there.
	}
	unset( $GLOBALS['opts'][ $name ] );
	return true;
}

// Transients as WordPress keeps them where no object cache is installed: two rows in the options
// table, the value and its timeout.
function set_transient( $name, $value, $expiration = 0 ) {
	if ( $expiration ) {
		$GLOBALS['opts'][ '_transient_timeout_' . $name ] = time() + (int) $expiration;
	}
	$GLOBALS['opts'][ '_transient_' . $name ] = $value;
	return true;
}
function get_transient( $name ) { return get_option( '_transient_' . $name ); }
function delete_transient( $name ) {
	$gone = delete_option( '_transient_' . $name );
	if ( $gone ) {
		delete_option( '_transient_timeout_' . $name );
	}
	return $gone;
}

/** Every status WordPress registers; `any` in a query means all but the ones excluded from search. */
function get_post_stati( $args = array() ) {
	if ( ! empty( $args ) ) {
		$GLOBALS['unmodeled'][] = 'get_post_stati: ' . wp_json( $args );
	}
	$stati = array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit', 'request-pending', 'request-confirmed', 'request-failed', 'request-completed' );
	$stati = array_merge( $stati, array_keys( $GLOBALS['registered_stati'] ?? array() ) );
	return array_combine( $stati, $stati );
}
// A status the request registered, as core keeps it: the uninstall request runs no init, so only what uninstall.php
// itself registers is known to a query (the built-in statuses always are).
function register_post_status( $status, $args = array() ) {
	$GLOBALS['registered_stati'][ $status ] = $args;
}
function wp_json( $value ) { return (string) json_encode( $value ); }
function get_post( $id ) { return isset( $GLOBALS['posts'][ (int) $id ] ) ? $GLOBALS['posts'][ (int) $id ] : null; }
function get_post_meta( $id, $key = '', $single = false ) {
	$row = isset( $GLOBALS['pmeta'][ (int) $id ][ $key ] ) ? $GLOBALS['pmeta'][ (int) $id ][ $key ] : null;
	if ( $single ) {
		return null === $row ? '' : $row;
	}
	return null === $row ? array() : array( $row );
}

/**
 * Posts as `get_posts()` finds them: by type and status, `any` as WordPress reads it (a trashed
 * post and an auto-draft are not "any"), five unless a number is asked for, and the two meta tests
 * the clean-up uses.
 *
 * @param array $args The query.
 * @return array
 */
function get_posts( $args = array() ) {
	// meta_compare joins the known list with WPCPM_Sponsor_Posts::clear_dormant_stamps() (1.112.0):
	// a meta_key with no meta_value already means "must have the key at all" below (the line just
	// past this array), which is EXISTS, the only value this suite's callers ever pass it.
	$known = array( 'post_type', 'post_status', 'numberposts', 'posts_per_page', 'fields', 'orderby', 'order', 'suppress_filters', 'meta_query', 'meta_key', 'meta_value', 'meta_compare' );

	foreach ( array_diff( array_keys( $args ), $known ) as $key ) {
		$GLOBALS['unmodeled'][] = 'get_posts: ' . $key;
	}

	// A meta_compare this stand-in does not read is named rather than silently read as EXISTS:
	// the line below only ever means EXISTS, so a caller asking for
	// anything else deserves to be caught, not quietly answered as if it had.
	if ( isset( $args['meta_compare'] ) && 'EXISTS' !== $args['meta_compare'] ) {
		$GLOBALS['unmodeled'][] = 'get_posts: meta_compare ' . $args['meta_compare'];
	}

	$types    = (array) ( isset( $args['post_type'] ) ? $args['post_type'] : 'post' );
	$statuses = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
	$statuses = 'any' === $statuses ? array_values( array_diff( array_keys( get_post_stati() ), array( 'trash', 'auto-draft', 'request-pending', 'request-confirmed', 'request-failed', 'request-completed' ), array_keys( array_filter( $GLOBALS['registered_stati'] ?? array(), static function ( $a ) { return ! empty( $a['exclude_from_search'] ); } ) ) ) ) : (array) $statuses;
	// As WP_Query reads a list of statuses: it keeps only the ones registered at that moment and drops the rest
	// without a word, so a post at a status nobody registered is found by no list.
	$statuses = array_values( array_intersect( $statuses, array_keys( get_post_stati() ) ) );
	$limit    = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : ( isset( $args['numberposts'] ) ? (int) $args['numberposts'] : 5 );
	$found    = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( ! in_array( $post->post_type, $types, true ) || ! in_array( $post->post_status, $statuses, true ) ) {
			continue;
		}

		$meta = isset( $GLOBALS['pmeta'][ $post->ID ] ) ? $GLOBALS['pmeta'][ $post->ID ] : array();

		if ( isset( $args['meta_key'] ) && ( ! array_key_exists( $args['meta_key'], $meta ) || ( isset( $args['meta_value'] ) && (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) ) {
			continue;
		}

		foreach ( (array) ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() ) as $clause ) {
			if ( ! is_array( $clause ) || ! isset( $clause['key'], $clause['compare'] ) || 'EXISTS' !== $clause['compare'] ) {
				$GLOBALS['unmodeled'][] = 'get_posts: meta_query ' . wp_json( $clause );
				continue;
			}

			if ( ! array_key_exists( $clause['key'], $meta ) ) {
				continue 2;
			}
		}

		$found[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $post->ID : $post;

		if ( $limit > 0 && count( $found ) >= $limit ) {
			break;
		}
	}

	return $found;
}

/**
 * A post goes as WordPress removes one for good: its revisions and its meta with it. An attachment,
 * which WordPress hands to `wp_delete_attachment()`, and a post or page asked for without force,
 * which it only trashes, are not modeled and are kept as such.
 *
 * @param int  $id    The post.
 * @param bool $force Whether to skip the trash.
 * @return WP_Post|false
 */
function wp_delete_post( $id, $force = false ) {
	$post = get_post( $id );

	if ( ! $post instanceof WP_Post ) {
		return false;
	}

	if ( 'attachment' === $post->post_type || ( ! $force && in_array( $post->post_type, array( 'post', 'page' ), true ) ) ) {
		$GLOBALS['unmodeled'][] = 'wp_delete_post: ' . wp_json( array( $post->post_type, $force ) );
		return false;
	}

	foreach ( $GLOBALS['posts'] as $child ) {
		if ( 'revision' === $child->post_type && (int) $child->post_parent === (int) $post->ID ) {
			unset( $GLOBALS['posts'][ $child->ID ], $GLOBALS['pmeta'][ $child->ID ] );
		}
	}

	unset( $GLOBALS['posts'][ $post->ID ], $GLOBALS['pmeta'][ $post->ID ] );

	return $post;
}

/**
 * Metadata as `delete_metadata()` removes it with `$delete_all`: the key from every object of the
 * type, whatever its value, a row whose object is already gone included.
 *
 * @param string $type       'user' or 'post'.
 * @param int    $object_id  Ignored with `$delete_all`, as in WordPress.
 * @param string $key        The key.
 * @param mixed  $value      Only '' is modeled: every value.
 * @param bool   $delete_all Whether to remove the key from every object.
 * @return bool
 */
function delete_metadata( $type, $object_id, $key, $value = '', $delete_all = false ) {
	$store = array( 'user' => 'umeta', 'post' => 'pmeta' );

	if ( ! isset( $store[ $type ] ) || ! $delete_all || '' !== $value ) {
		$GLOBALS['unmodeled'][] = 'delete_metadata: ' . wp_json( array( $type, $object_id, $key, $value, $delete_all ) );
		return false;
	}

	$gone = false;

	foreach ( array_keys( $GLOBALS[ $store[ $type ] ] ) as $id ) {
		if ( array_key_exists( $key, $GLOBALS[ $store[ $type ] ][ $id ] ) ) {
			unset( $GLOBALS[ $store[ $type ] ][ $id ][ $key ] );
			$gone = true;
		}
	}

	return $gone;
}

/**
 * Users as `get_users()` finds them: by role, or by a meta key and value; IDs or accounts, every one
 * unless a number is asked for.
 *
 * @param array $args The query.
 * @return array
 */
function get_users( $args = array() ) {
	foreach ( array_diff( array_keys( $args ), array( 'role', 'fields', 'number', 'meta_key', 'meta_value' ) ) as $key ) {
		$GLOBALS['unmodeled'][] = 'get_users: ' . $key;
	}

	$found = array();

	foreach ( $GLOBALS['users'] as $id => $user ) {
		if ( isset( $args['role'] ) && ! in_array( $args['role'], $user['roles'], true ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) ) {
			$meta = isset( $GLOBALS['umeta'][ $id ] ) ? $GLOBALS['umeta'][ $id ] : array();

			if ( ! array_key_exists( $args['meta_key'], $meta ) || ( isset( $args['meta_value'] ) && (string) $meta[ $args['meta_key'] ] !== (string) $args['meta_value'] ) ) {
				continue;
			}
		}

		$found[] = ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) ? $id : new WP_User( $id );

		if ( isset( $args['number'] ) && (int) $args['number'] > 0 && count( $found ) >= (int) $args['number'] ) {
			break;
		}
	}

	return $found;
}
function get_user_by( $field, $value ) {
	if ( 'id' !== $field ) {
		$GLOBALS['unmodeled'][] = 'get_user_by: ' . $field;
		return false;
	}
	return isset( $GLOBALS['users'][ (int) $value ] ) ? new WP_User( (int) $value ) : false;
}
function get_role( $role ) { return isset( $GLOBALS['roles'][ $role ] ) ? $GLOBALS['roles'][ $role ] : null; }
function remove_role( $role ) { unset( $GLOBALS['roles'][ $role ] ); }

/** Clears the events of a hook that were scheduled with these arguments, as WordPress does. */
function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$cleared = 0;
	foreach ( $GLOBALS['cron'] as $i => $event ) {
		if ( $event['hook'] === $hook && $event['args'] === $args ) {
			unset( $GLOBALS['cron'][ $i ] );
			++$cleared;
		}
	}
	return $cleared;
}
/** Clears every event of a hook, whatever its arguments, as WordPress does. */
function wp_unschedule_hook( $hook ) {
	$cleared = 0;
	foreach ( $GLOBALS['cron'] as $i => $event ) {
		if ( $event['hook'] === $hook ) {
			unset( $GLOBALS['cron'][ $i ] );
			++$cleared;
		}
	}
	return $cleared;
}
/** Records each flush of the stored rewrite rules; nothing here keeps rules to write. */
function flush_rewrite_rules( $hard = true ) {
	$GLOBALS['flushes'][] = (bool) $hard;
}
function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$GLOBALS['mail'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'message' => $message,
	);
	return true;
}

/**
 * A post of the site, returned by ID.
 *
 * @param string $type   Its type.
 * @param string $status Its status.
 * @param array  $meta   Its meta.
 * @param int    $parent Its parent, for a revision.
 * @return int
 */
function a_post( $type, $status = 'private', $meta = array(), $parent = 0 ) {
	$post              = new WP_Post();
	$post->ID          = ++$GLOBALS['next_id'];
	$post->post_type   = $type;
	$post->post_status = $status;
	$post->post_parent = $parent;

	$GLOBALS['posts'][ $post->ID ] = $post;
	$GLOBALS['pmeta'][ $post->ID ] = $meta;

	return $post->ID;
}

/**
 * An account of the site, returned by ID.
 *
 * @param string[] $roles Its roles.
 * @param string[] $caps  Capabilities granted to it alone.
 * @param array    $meta  Its meta.
 * @return int
 */
function a_user( $roles, $caps = array(), $meta = array() ) {
	$id = ++$GLOBALS['next_id'];

	$GLOBALS['users'][ $id ] = array(
		'roles' => $roles,
		'caps'  => array_fill_keys( $caps, true ),
	);
	$GLOBALS['umeta'][ $id ] = $meta;

	return $id;
}

/**
 * The value of a constant once the run has loaded its class, or null.
 *
 * @param string $name `Class::NAME`.
 * @return mixed
 */
function declared( $name ) {
	return defined( $name ) ? constant( $name ) : null;
}

/**
 * Runs uninstall.php as `uninstall_plugin()` runs it: the constant defined, then the file included
 * from inside this function, so that the file's top level is this function's scope and the site's
 * globals reach it only where it declares them. Core's two locals are here, under core's names,
 * and nothing else is.
 *
 * @param string $plugin The plugin's basename, as core is handed it.
 * @return string The message of anything thrown on the way, which is where a call on a null
 *                `$wpdb` lands; empty when the file ran to its end.
 */
function run_uninstall( $plugin ) {
	$file = $plugin;

	define( 'WP_UNINSTALL_PLUGIN', $file );

	try {
		include_once dirname( __DIR__ ) . '/uninstall.php';
	} catch ( Throwable $e ) {
		return sprintf( '%s: %s (%s:%d)', get_class( $e ), $e->getMessage(), basename( $e->getFile() ), $e->getLine() );
	}

	return '';
}

$fails = 0;
$total = 0;

/**
 * One check.
 *
 * @param string $label What is asked.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What should have happened.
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

/*
 * The site the plugin is deleted from. Every name is written out: the classes that declare them are
 * not loaded until uninstall.php loads them, and loading them first would hide a require the file
 * forgot. The last section compares these names with the classes' own once the run has loaded them.
 */

// The six options the old sponsors sync kept, which a site that never made the move onto the
// site still holds; the file removes them by name.
$sync_options = array( 'wpcpm_sponsors_state', 'wpcpm_sponsors_report', 'wpcpm_sponsors_last_sync', 'wpcpm_sponsors_last_error', 'wpcpm_sponsors_lock', 'wpcpm_sponsors_sync_shrink' );

// The options the file names, directly or through a class it calls.
$named_options = array(
	'wpcpm_settings',                      // WPCPM_Settings::OPT_NAME.
	'wpcpm_settings_version',              // WPCPM_Settings::OPT_VERSION.
	'wpcpm_privacy_version',               // WPCPM_Privacy_Guard::OPT_VERSION.
	'wpcpm_guide_page_moved',              // WPCPM_Settings_Screen::OPT_GUIDE_MOVED, the one-time move of the Administrator guide's page (1.123.41).
	'wpcpm_sign_ins_version',              // WPCPM_Sign_Ins::OPT_VERSION.
	'wpcpm_sign_ins_since',                // WPCPM_Sign_Ins::OPT_SINCE.
	'wpcpm_added_languages',               // WPCPM_Spoken_Languages::OPTION.
	'wpcpm_student_flags',                 // WPCPM_Student_Flags::OPT_SNAPSHOT.
	'wpcpm_emails_codes_count',            // WPCPM_Emails_Codes_Card::OPT_COUNT, how many emails and codes Overview says (1.123.148).
	'wpcpm_student_flags_on_since',        // WPCPM_Student_Flags::OPT_ON_SINCE.
	'wpcpm_student_flags_weekly',          // WPCPM_Student_Flags::OPT_WEEKLY.
	'wpcpm_student_flags_lock',            // WPCPM_Student_Flags::LOCK: a run that died holding it.
	'wpcpm_student_flags_list_lock',       // WPCPM_Student_Flags::LIST_LOCK: a request that died changing the stored list.
	'wpcpm_report_pictures_unnamed',       // WPCPM_Report_Pictures::OPT_UNNAMED: the screenshot files no record names.
	'wpcpm_student_checklist_on_since',    // WPCPM_Student_Checklist::OPT_ON_SINCE.
	'wpcpm_mentor_hours_asked',            // WPCPM_Mentor_Hours::OPT_ASKED: the months mentors were asked for their hours.
	'wpcpm_mentor_reminders_sent',         // WPCPM_Mentor_Reminders::OPT_SENT: how many reminders of the mentors' course went on the last day.
	'wpcpm_mentor_reminders_lock',         // WPCPM_Mentor_Reminders::LOCK: a run that died holding it.
	'wpcpm_start_here_page_id',            // WPCPM_Start_Pages::OPT_START.
	'wpcpm_team_matcher_page_id',          // WPCPM_Start_Pages::OPT_MATCHER.
	'wpcpm_airtable_backoff',              // WPCPM_Airtable::BACKOFF_OPTION.
	'wpcpm_outcome_figures',               // WPCPM_Outcome_Figures::OPTION.
	'wpcpm_outcome_figures_run',           // WPCPM_Outcome_Figures::RUN_OPTION.
	'wpcpm_outcome_figures_lock',          // WPCPM_Outcome_Figures::LOCK_OPTION.
	'wpcpm_community_events',              // WPCPM_Community_Events::OPTION.
	'wpcpm_community_groups',              // WPCPM_Community_Groups::OPTION.
	'wpcpm_countries',                     // WPCPM_Countries::OPT_NAME.
	'wpcpm_sponsor_members_caps_repaired', // WPCPM_Sponsor_Members::OPT_CAPS_REPAIRED.
	'wpcpm_roles_version',                 // WPCPM_Roles::OPT_VERSION, through unregister().
	'wpcpm_notices',                       // WPCPM_Notices::OPT_NAME, through delete_all().
	'wpcpm_notices_migrated',              // WPCPM_Notices::OPT_MIGRATED.
	'wpcpm_student_modules',
	'wpcpm_notices_plain',                 // WPCPM_Notices::OPT_PLAIN.
	'wpcpm_tracks',                        // WPCPM_Tracks::OPT_TRACKS, through WPCPM_Track_Store::delete_all().
	'wpcpm_tracks_skipped',                // WPCPM_Track_Store::OPT_SKIPPED.
	'wpcpm_track_invite_courses',          // WPCPM_Track_Invites::OPTION_COURSES.
	'wpcpm_track_ticked_only',             // WPCPM_Track_Choice::OPTION (1.123.162).
	'wpcpm_track_choice_lock',             // WPCPM_Track_Choice::LOCK: a request that died saving one.
	'wpcpm_tracks_seeded',                 // WPCPM_Track_Store::OPT_SEEDED.
	'wpcpm_tracks_upgrade_lock',           // WPCPM_Track_Store::OPT_UPGRADE_LOCK, through delete_all().
	'wpcpm_track_fields_growth',           // The form of the track post below.
	'wpcpm_track_fields_listed',           // The form of a track the index lists and no post holds.
	'wpcpm_sponsors_migrated',             // The report of the sponsors' move onto the site.
	'wpcpm_sponsors_migrate_lock',         // The lock a run of that move died holding.
	'wpcpm_duplicates_state',              // The four options and two locks of finding and deleting duplicates.
	'wpcpm_duplicates_report',
	'wpcpm_duplicates_last_scan',
	'wpcpm_duplicates_last_error',
	'wpcpm_duplicates_lock',
	'wpcpm_duplicates_delete_lock',
	'wpcpm_sponsors_page_id',              // WPCPM_Sponsors_Page::OPT_PAGE, through WPCPM_Sponsors::uninstall().
	'wpcpm_badge_rewrite',                 // WPCPM_Sponsor_Badge::OPT_REWRITE, through WPCPM_Sponsors::uninstall().
	'wpcpm_sevent_reminder_edge',          // WPCPM_Sponsor_Event::OPT_REMINDER_EDGE, through WPCPM_Sponsor_Event::delete_all().
	'wpcpm_mentor_application_log',        // WPCPM_Mentor_Application::OPT_LOG, through delete_all().
	'wpcpm_mentor_application_counts',     // WPCPM_Mentor_Application::OPT_KEPT, through delete_all().
	'wpcpm_mentor_application_page_id',    // WPCPM_Mentor_Application_Form::OPT_PAGE.
	'wpcpm_mentors_unconfirmed',           // WPCPM_Mentor_Provision::OPT_UNCONFIRMED, the matches waiting under Needs confirming (1.123.58).
	'wpcpm_sreg_unconfirmed',              // WPCPM_Student_Registration::OPT_UNCONFIRMED, the marker that unconfirmed registrations are still held (People release 2).
	'wpcpm_mentees_told',                  // WPCPM_Mentor_Assigned::OPT_TOLD, the students each mentor has been told about.
	'wpcpm_student_languages',             // WPCPM_Student_Airtable_Row::LANGUAGES_OPTION, through WPCPM_Students::uninstall().
	'wpcpm_student_interest_page_id',      // WPCPM_Student_Interest_Form::OPT_PAGE (1.123.64), through WPCPM_Students::uninstall().
	'wpcpm_students_pending_from',         // WPCPM_Students_Sync::OPT_PENDING_FROM (1.123.93), through WPCPM_Students::uninstall().
	'wpcpm_certificate_codes',             // WPCPM_Certificate_Codes::OPT, the tracks' certificate codes sealed (People release 2), through delete_all().
	// Three rows a site may still hold from code that is gone (1.123.27), deleted by name: the
	// stored check against the agreement Doc, the import's check log and the report vocabulary's
	// version, through WPCPM_Institutions::uninstall(), WPCPM_Institution_Import::delete_all() and
	// WPCPM_Semester_Report::delete_all().
	'wpcpm_agreement_drift',
	'wpcpm_import_log',
	'wpcpm_report_state_version',
	// The daily job's drafts that nobody was told of yet (1.123.182), through WPCPM_Semester_Report::delete_all().
	'wpcpm_report_drafts_untold',
);
$named_options = array_merge( $named_options, $sync_options );

foreach ( $named_options as $name ) {
	$GLOBALS['opts'][ $name ] = array( 'seeded' => true );
}

$GLOBALS['opts']['wpcpm_tracks'] = array( array( 'key' => 'growth' ), array( 'key' => 'listed' ) );

// The tracks' certificate codes as the site keeps them: track key => a sealed code. An invented value of the sealed
// form, no code in the clear.
$GLOBALS['opts']['wpcpm_certificate_codes'] = array( 'track-a' => 'AUlOVkVOVEVELVNFQUxFRC1WQUxVRQ==' );

// What the prefix loop sweeps: two institutions' module orders and two sponsors' (Institutions release
// 3), a form neither a post nor the index knows of, written by a compile that never finished, and two
// accounts' invitation locks, left by requests that died while they were sending (1.122.32). And one option of each
// of the People release 1 prefixes: the list view, a fill's staging page, a person's lock and the fill's lock. And a
// mentor record's lock, which the fill takes from People release 2, and the freeze of the record for the move. And a
// pair of a mentor and a student still to be told, a row of its own named after the enrollment (People release 2).
// The Institution Dashboard's saved module order is swept by its literal prefix: the constant that named it went in
// Task 25, fix round 1, B4, with the only code that read it.
$swept_options = array( 'wpcpm_institution_modules_recSEED0000000001', 'wpcpm_institution_modules_recSEED0000000002', 'wpcpm_sponsor_modules_recSEED0000000003', 'wpcpm_sponsor_modules_spoSEED0000000004', 'wpcpm_track_fields_orphan', 'wpcpm_invite_lock_7', 'wpcpm_invite_lock_8', 'wpcpm_people_list', 'wpcpm_people_stage_reports_1', 'wpcpm_person_12', 'wpcpm_account_delete_12', 'wpcpm_people_fill', 'wpcpm_mrec_recMNTa000000000A', 'wpcpm_people_freeze', 'wpcpm_people_views', 'wpcpm_people_mentee_owed_enrSITE0000000001' );

foreach ( $swept_options as $name ) {
	$GLOBALS['opts'][ $name ] = array( 'seeded' => true );
}

// The lock an application holds while it is made a mentor (1.122.33), which a request that dies
// inside the activation leaves behind, one row per application: the time it runs to, as a lock
// writes it.
$GLOBALS['opts']['wpcpm_mapp_lock_501'] = (string) ( time() + 600 );

// The lock a student's registration is worked on under, one row per address, left by a request that died.
$GLOBALS['opts']['wpcpm_sreg_lock_x']           = (string) ( time() + 300 );
$GLOBALS['opts']['wpcpm_sreg_lock_run']         = (string) ( time() + 900 );
$GLOBALS['opts']['wpcpm_sreg_lock_restore_501'] = (string) ( time() + 300 );

// The lock a company's interest in a mentor is filed under (1.123.58), one row per sponsor and mentor,
// left by a request that died holding it.
$GLOBALS['opts']['wpcpm_interest_lock_recSEED0000000003_recSEED0000000004'] = (string) ( time() + 30 );

// The locks a details request is decided under, and a school's request is raised under (Institutions
// release 2), which a request that dies holding one leaves behind: a row per request and a row per
// school, the time each runs to.
$GLOBALS['opts']['wpcpm_req_lock_810']                     = (string) ( time() + 300 );
$GLOBALS['opts']['wpcpm_req_lock_details_recSEED0000000001'] = (string) ( time() + 300 );
$GLOBALS['opts']['wpcpm_req_lock_talks_note_recSEED0000000001'] = (string) ( time() + 10 );
$GLOBALS['opts']['wpcpm_req_lock_talks_note_lead-41']           = (string) ( time() + 10 );
// And the lock a patch of the institutions index holds while it rewrites the index, the same way.
$GLOBALS['opts']['wpcpm_institutions_index_lock'] = (string) ( time() + 10 );
// And the list of test institutions the institutions sync remembers beside the index (1.123.55).
$GLOBALS['opts']['wpcpm_test_institutions'] = array( 'recSEED0000000001' );
// And the copies Airtable has not taken yet (Institutions release 2), with the lock their list is written
// under and a school's lock while its copy is written, each left by a request that died holding it.
$GLOBALS['opts']['wpcpm_institution_copy_pending']                    = array( 'recSEED0000000001' => array( 'keys' => array( 'stage' ), 'since' => 1792000000, 'error' => 'timed out', 'tries' => 1 ) );
$GLOBALS['opts']['wpcpm_institution_copy_lock']                       = (string) ( time() + 5 );
// The Monday email of follow-ups due (Institutions release 2): the week it last went and a run's lock.
$GLOBALS['opts']['wpcpm_institution_talks_week']                      = '2026-48';
$GLOBALS['opts']['wpcpm_institution_talks_lock']                      = (string) ( time() + 600 );
// The Monday email of applications that wait too long (1.123.169): the week that is done and a run's lock.
$GLOBALS['opts']['wpcpm_applications_week']                           = '2027-01-04';
$GLOBALS['opts']['wpcpm_applications_weekly_lock']                    = (string) ( time() + 600 );
$GLOBALS['opts']['wpcpm_institution_copy_lock_recSEED0000000001']     = (string) ( time() + 120 );
// The lock a lead is promoted under (Institutions release 2), left by a request that died holding it.
$GLOBALS['opts']['wpcpm_lead_lock_41']                                 = (string) ( time() + 60 );
$GLOBALS['opts']['wpcpm_lead_lock_add']                                = (string) ( time() + 60 );
// The locks a change for several students, mentors, applicants or sponsors is taken under, each left the same way.
$bulk_locks = array( 'wpcpm_students_bulk_lock_7', 'wpcpm_mentors_bulk_lock_7', 'wpcpm_mapp_bulk_lock_7', 'wpcpm_sponsors_bulk_lock_7' );
foreach ( $bulk_locks as $bulk_lock ) { $GLOBALS['opts'][ $bulk_lock ] = (string) ( time() + 60 ); }
// And the index changes the agreement path owes (Institutions release 2, Task 13), with the lock their list is
// written under, left by a request that died holding it.
$GLOBALS['opts']['wpcpm_agreement_index_owed']      = array( 'recSEED0000000001' => array( 'block' => array( 'status' => 'Accepted' ), 'confirm' => '2026-11-19', 'ground' => 'manager', 'actor' => 7 ) );
$GLOBALS['opts']['wpcpm_agreement_index_owed_lock'] = (string) ( time() + 5 );

// Two mentors the Mentor Status Checker promoted and has not announced on Slack yet (1.122.4), a row
// each, which the tool's own uninstall forgets.
$GLOBALS['opts']['wpcpm_checker_slack_pending_recSEED0000000003'] = array( 'record_id' => 'recSEED0000000003' );
$GLOBALS['opts']['wpcpm_checker_slack_pending_recSEED0000000004'] = array( 'record_id' => 'recSEED0000000004' );
$GLOBALS['opts']['wpcpm_checker_slack_last']                     = array( 'time' => 1, 'ok' => true, 'count' => 1, 'error' => '' );
$GLOBALS['opts']['wpcpm_checker_daily']                          = array( 'since' => 1, 'ok' => 2, 'failed' => 3, 'why' => 'profiles' );

// What the Track Builder keeps outside its posts (SURFACES-7): the lock a publish run holds while
// it creates columns, which a run killed halfway leaves behind for good; the claim a request holds
// while it upgrades the seeding, which a request killed inside the upgrade leaves behind; the copy of
// the base's schema the track editor reads, fifteen minutes; and the copies of a Learn course and of
// a course's structure, a day each, named after the course.
$GLOBALS['opts']['wpcpm_track_publish_lock']  = time() - DAY_IN_SECONDS;
$GLOBALS['opts']['wpcpm_certificate_codes_lock'] = (string) ( time() + 10 ); // Held while a track's certificate code is kept or taken away.
$GLOBALS['opts']['wpcpm_tracks_live_lock']    = (string) ( time() - DAY_IN_SECONDS ); // Held while what is live changes.
$GLOBALS['opts']['wpcpm_track_turn_4711']     = (string) ( time() - DAY_IN_SECONDS ); // One per track, held while its draft is written.
// Somebody added to a sponsor: the lock on the address, and what the press came to, as the two rows a transient is.
$GLOBALS['opts']['wpcpm_sponsor_person_lock_0123456789abcdef0123456789abcdef'] = (string) ( time() - DAY_IN_SECONDS );
$GLOBALS['opts']['_transient_wpcpm_sponsor_person_0123456789abcdef0123456789abcdef'] = array( 'status' => 'person-added', 'detail' => array( 'who' => 'Robin Example' ) );
$GLOBALS['opts']['_transient_timeout_wpcpm_sponsor_person_0123456789abcdef0123456789abcdef'] = time() - DAY_IN_SECONDS;
$GLOBALS['opts']['wpcpm_tracks_upgrade_lock'] = time() - HOUR_IN_SECONDS;
set_transient( 'wpcpm_airtable_schema', array( 'read' => time() ), 15 * MINUTE_IN_SECONDS );
set_transient( 'wpcpm_learn_course_example-course', array( 'id' => 1 ), DAY_IN_SECONDS );
set_transient( 'wpcpm_learn_structure_1', array(), DAY_IN_SECONDS );
// The mentor application feed's answer, kept fifteen minutes (1.122.31).
set_transient( 'wpcpm_mentor_applications_feed', array( 'months' => array() ), 15 * MINUTE_IN_SECONDS );
// The names of the tables a Mentors row links to, kept a day by the table (1.122.33).
set_transient( 'wpcpm_mapp_link_names', array( 'tblCOUNTRIES00001' => array( 'read' => time(), 'names' => array( 'poland' => 'recCOUNTRYPL00001' ) ) ), DAY_IN_SECONDS );

// The stats page's figures, kept an hour.
set_transient( 'wpcpm_program_stats', array( 'source' => 'record' ), HOUR_IN_SECONDS );
set_transient( 'wpcpm_program_stats_2', array( 'source' => 'record' ), HOUR_IN_SECONDS );

// The mentor impact figures, kept an hour.
set_transient( 'wpcpm_mentor_impact', array( 'source' => 'record' ), HOUR_IN_SECONDS );

// The partner places feed's answer, kept fifteen minutes.
set_transient( 'wpcpm_partner_places_feed', array( 'places' => array() ), 15 * MINUTE_IN_SECONDS );

// The minute the sponsors' move waited between runs while a row kept failing: a
// plugin removed inside that minute leaves the transient and its timeout behind.
set_transient( 'wpcpm_sponsors_migrating', time(), MINUTE_IN_SECONDS );

// The mail log holds the addresses mail went to; the queue, the people still waiting for one; the
// run, the counts and times of the last bulk invite (the final fix wave, item 6).
$GLOBALS['opts']['wpcpm_mail_log']     = array( array( 'to' => 'student-one@example.test' ) );
// The email log's schema version and the time of its last cleanup (1.122.18); its table is dropped.
$GLOBALS['opts']['wpcpm_mail_log_version'] = 1;
$GLOBALS['opts']['wpcpm_mail_log_purged']  = time();
// Need help?'s index (AI Mentor R1): the schema version, the state, the handbook's state and the lock a
// request that dies holding it leaves; its two tables are dropped.
$GLOBALS['opts']['wpcpm_guide_index_version']  = 1;
$GLOBALS['opts']['wpcpm_guide_index_state']    = array( 'sources' => array( 'page:1' => array( 'kind' => 'guide' ) ), 'built_for' => '1.123.101' );
$GLOBALS['opts']['wpcpm_guide_handbook_state'] = array( 'synced_at' => time(), 'ok' => true, 'error' => '', 'pages' => 12 );
$GLOBALS['opts']['wpcpm_guide_index_lock']     = (string) ( time() + 300 );
// The tutor transcript's schema version (AI Mentor R3); its table is dropped.
$GLOBALS['opts']['wpcpm_tutor_store_version'] = 1;
// The tutor learner memory's schema version, fingerprint key, run lock, and a per-account lock; its table is dropped.
$GLOBALS['opts']['wpcpm_tutor_memory_version'] = 1;
$GLOBALS['opts']['wpcpm_tutor_memory_key']     = str_repeat( 'a', 64 );
$GLOBALS['opts']['wpcpm_tutor_memory_lock']    = (string) ( time() + 600 );
$GLOBALS['opts']['wpcpm_tutor_memory_lock_7']  = (string) ( time() + 15 );
// The Administrators' edits of the emails and the footer (1.122.19), with who saved each.
$GLOBALS['opts']['wpcpm_tutor_persona'] = 'Speak like a coach.'; // WPCPM_Tutor::OPT_PERSONA.
$GLOBALS['opts']['wpcpm_tutor_counts']  = array( '2026-12-03' => array( 'answered' => 2 ) ); // WPCPM_Tutor::OPT_COUNTS.
$GLOBALS['opts']['wpcpm_mail_templates'] = array( 'templates' => array( 'invite-student' => array( 'subject' => 'Hi', 'body' => '{set_password_link}', 'by' => 1, 'at' => time(), 'shipped' => 'x' ) ), 'footer' => null );
// The time each email was last saved in Emails, whatever its words (rehearsal 1 of the students' move).
$GLOBALS['opts']['wpcpm_mail_saved'] = array( 'enrollment-certificate' => time() - DAY_IN_SECONDS );
// The lock the two are written under, left by a request that died holding it.
$GLOBALS['opts']['wpcpm_mail_templates_lock'] = (string) ( time() + 15 );
$GLOBALS['opts']['wpcpm_invite_queue'] = array( 7 );
$GLOBALS['opts']['wpcpm_invite_run']   = array( 'total' => 241, 'started' => time() - HOUR_IN_SECONDS, 'finished' => 0 );
// The lock the queue is written under (1.123.58), left by a request that died holding it.
$GLOBALS['opts']['wpcpm_invite_queue_lock'] = (string) ( time() + 30 );

// What is not the plugin's, and the key the signed agreements are encrypted with, which the file
// keeps on purpose.
$GLOBALS['opts']['blogname']          = 'Example';
$GLOBALS['opts']['admin_email']       = 'admin@example.test';
$GLOBALS['opts']['wpcpm_private_key'] = 'kept';
set_transient( 'feed_example', 'kept', HOUR_IN_SECONDS );

// One post of every type the clean-up removes, private as the modules keep them; an offer is found
// through its sponsor, and every offer has one.
$plugin_types = array( 'wpcpm_notice', 'wpcpm_dup_copy', 'wpcpm_track', 'wpcpm_inst_report', 'wpcpm_inst_request', 'wpcpm_inst_app', 'wpcpm_agreement', 'wpcpm_sponsor_app', 'wpcpm_audit_entry', 'wpcpm_import_batch', 'wpcpm_offer', 'wpcpm_mentor_call', 'wpcpm_mentor_note', 'wpcpm_question', 'wpcpm_inst_invite', 'wpcpm_sponsor_agr', 'wpcpm_sponsor_co', 'wpcpm_handbook', 'wpcpm_sponsor_report', 'wpcpm_sponsor_event', 'wpcpm_ment_app', 'wpcpm_inst_record', 'wpcpm_inst_note', 'wpcpm_inst_lead', 'wpcpm_stu_reg', 'wpcpm_student_int', 'wpcpm_mentor_rec', 'wpcpm_person_note', 'wpcpm_enrollment' );

foreach ( $plugin_types as $type ) {
	a_post( $type, 'private', 'wpcpm_offer' === $type ? array( '_wpcpm_offer_sponsor' => 'recSEED0000000003' ) : array() );
}

// An agreement that names a signed file, which puts it in the inventory mailed on the way out; a
// trashed report and a trashed track, which go like the rest.
a_post( 'wpcpm_agreement', 'private', array( '_wpcpm_agr_file' => array( 'path' => '/srv/example/wp-content/uploads/.wpcpm-private/agreement-one.pdf.enc', 'sha256' => str_repeat( 'a', 64 ) ), '_wpcpm_agr_institution' => 'recSEED0000000001' ) );
a_post( 'wpcpm_inst_report', 'trash' );
a_post( 'wpcpm_track', 'trash' );

// An institution's record on the site (1.123.29), with the answers it holds, and a second one a command
// line trashed: the record is outside the application's purge on purpose, so the clean-up is the only
// thing that ever removes it, and it must take the trashed one with it.
$institution_record = a_post( 'wpcpm_inst_record', 'private', array( '_wpcpm_inst_record' => 'recSEED0000000001', '_wpcpm_inst_answers' => array( 'contact_role' => 'Registrar', 'student_languages' => array( 'English' ) ) ) );
$trashed_record     = a_post( 'wpcpm_inst_record', 'trash', array( '_wpcpm_inst_record' => 'recSEED0000000002', '_wpcpm_inst_answers' => array( 'contact_role' => 'Director' ) ) );

// A partnership note (Institutions release 2) with the key, author and source it holds, and one a command line
// trashed: nothing else ever removes a note, so the clean-up must take the trashed one with it.
$talks_note    = a_post( 'wpcpm_inst_note', 'private', array( '_wpcpm_inote_for' => 'recSEED0000000001', '_wpcpm_inote_author' => 1, '_wpcpm_inote_source' => 'airtable-notes:recSEED0000000001', '_wpcpm_inote_text' => 'Sent the deck.' ) );
$trashed_note  = a_post( 'wpcpm_inst_note', 'trash', array( '_wpcpm_inote_for' => 'lead-5', '_wpcpm_inote_author_name' => 'An imported name', '_wpcpm_inote_text' => 'Met at an event.' ) );

// A lead (Institutions release 2), which names a contact person and an address, with its source, and one a command
// line trashed: nothing else ever removes a lead.
$lead_post    = a_post( 'wpcpm_inst_lead', 'private', array( '_wpcpm_lead_fields' => array( 'name' => 'Example Polytechnic', 'contact_person' => 'Example Contact', 'contact_email' => 'contact@polytechnic.example' ), '_wpcpm_lead_source' => 'outreach:recSEED0000000009' ) );
$trashed_lead = a_post( 'wpcpm_inst_lead', 'trash', array( '_wpcpm_lead_fields' => array( 'name' => 'Example Lyceum' ) ) );
// A change to several schools (1.123.138), which names each and who changed them, past its 30 days or not, and one trashed.
$bulk_post    = a_post( 'wpcpm_bulk_change', 'private', array( '_wpcpm_bulk_change' => array( 'to' => array( 'assigned' => 12 ), 'rows' => array( 'recSEED0000000001' => array( 'name' => 'Example Polytechnic', 'from' => array( 'assigned' => 0 ), 'to' => array( 'assigned' => 12 ) ) ) ) ) );
$trashed_bulk = a_post( 'wpcpm_bulk_change', 'trash' );

// A mentor record and a person note (People release 1), each with the meta it holds, and one of each an
// Administrator removed (the status wpcpm_removed, which nothing in this file registers): each class's
// delete_all() names both statuses, so the clean-up must take the removed one with it.
$mentor_rec         = a_post( 'wpcpm_mentor_rec', 'private', array( '_wpcpm_mrec_key' => 'mntSEED0000000001', '_wpcpm_mrec_name' => 'Mentor A', '_wpcpm_mrec_email' => 'mentor-a@example.test', '_wpcpm_mrec_given' => array( '2026-11' => array( 'hours' => 3.5, 'areas' => array(), 'at' => 1 ) ), '_wpcpm_mrec_places' => 4, '_wpcpm_mrec_before' => array( 'author' => 0, 'meta' => array() ) ) );
$removed_mentor_rec = a_post( 'wpcpm_mentor_rec', 'wpcpm_removed', array( '_wpcpm_mrec_key' => 'mntSEED0000000002', '_wpcpm_mrec_name' => 'Mentor B' ) );
$person_note        = a_post( 'wpcpm_person_note', 'private', array( '_wpcpm_pnote_for' => 'enrSEED0000000001', '_wpcpm_pnote_author' => 1, '_wpcpm_pnote_text' => 'Asked about the next session.' ) );
$removed_note       = a_post( 'wpcpm_person_note', 'wpcpm_removed', array( '_wpcpm_pnote_for' => 'mntSEED0000000002', '_wpcpm_pnote_author_name' => 'An imported name', '_wpcpm_pnote_text' => 'Moved to another track.' ) );

// Two enrollments (People release 1), with the meta they hold, and one of them an Administrator removed: the class's
// delete_all() names both statuses, so the clean-up must take the removed one with it.
$enrollment         = a_post( 'wpcpm_enrollment', 'private', array( '_wpcpm_enr_key' => 'enrSEED0000000001', '_wpcpm_enr_name' => 'Student A', '_wpcpm_enr_email' => 'student-a@example.test', '_wpcpm_enr_answers' => array( 'Main Contribution Team' => 'Polyglots' ) ) );
$removed_enrollment = a_post( 'wpcpm_enrollment', 'wpcpm_removed', array( '_wpcpm_enr_key' => 'recSEED0000000005', '_wpcpm_enr_name' => 'Student B' ) );

// A sponsor's annual report, with a real file under the private files' own base, at a path in the
// shape WPCPM_Private_Files::store() returns: WPCPM_Sponsor_Report::delete_all() reads this path
// before the post goes and forgets it through WPCPM_Private_Files::forget(), and a real file is
// what makes that call resolve rather than return true for a base that can never exist.
$report_base     = trailingslashit( wp_upload_dir()['basedir'] ) . '.wpcpm-private/';
$report_relative = '2026/deadbeefdeadbeefdeadbeefdeadbeef.pdf';
mkdir( $report_base . '2026', 0700, true );
file_put_contents( $report_base . $report_relative, "%PDF-1.7\nsponsor report fixture\n" );
$report_absolute = realpath( $report_base . $report_relative );

$report = a_post(
	'wpcpm_sponsor_report',
	'private',
	array(
		'_wpcpm_sreport_sponsor'  => 'recSEED0000000004',
		'_wpcpm_sreport_until'    => '2026-08-31',
		'_wpcpm_sreport_data'     => array( 'v' => 1, 'from' => '2025-09-01', 'until' => '2026-08-31' ),
		'_wpcpm_sreport_sections' => array( 'program' => 'Placeholder narrative for the uninstall check.' ),
		'_wpcpm_sreport_state'    => 'draft',
		'_wpcpm_sreport_file'     => array( 'path' => $report_relative, 'sha256' => str_repeat( 'b', 64 ), 'size' => 24 ),
	)
);

// The lock a request took to draft a report of that sponsor and died holding.
$GLOBALS['opts']['wpcpm_sreport_lock_recSEED0000000004'] = time() - HOUR_IN_SECONDS;

// A canceled call: canceling trashes the call (wp_trash_post()), and `any` leaves the trash out,
// so a call somebody canceled outlived the plugin (the final fix wave, item 5).
$canceled_call = a_post( 'wpcpm_mentor_call', 'trash' );

// A published track and its two revisions, each holding a definition.
$growth = a_post( 'wpcpm_track', 'publish', array( '_wpcpm_track_definition' => '{"key":"growth","status":"Growth Track"}' ) );
a_post( 'revision', 'inherit', array( '_wpcpm_track_definition' => '{"key":"growth"}' ), $growth );
a_post( 'revision', 'inherit', array( '_wpcpm_track_definition' => '{"key":"growth"}' ), $growth );

// A page of the site's own, with an access level on it and a row of core's; and the rows the
// notices and the calls left behind for posts somebody deleted by hand.
$page = a_post( 'page', 'publish', array( '_wpcpm_access_level' => 'students', '_edit_last' => '1' ) );
$GLOBALS['pmeta'][ 99999 ] = array( '_wpcpm_notice_audience' => 'students', '_wpcpm_call_reminded' => '1' );

// The roles: Administrator with the program's capabilities beside its own, the four program roles.
$program_caps = array( 'wpcpm_view_student_content', 'wpcpm_view_mentor_content', 'wpcpm_view_institution_content', 'wpcpm_view_sponsor_content', 'wpcpm_manage_program' );

$GLOBALS['roles']['administrator'] = new WP_Role( 'administrator', array_fill_keys( array_merge( array( 'manage_options', 'edit_posts' ), $program_caps ), true ) );
$GLOBALS['roles']['editor']        = new WP_Role( 'editor', array( 'edit_posts' => true ) );
$GLOBALS['roles']['subscriber']    = new WP_Role( 'subscriber', array( 'read' => true ) );

foreach ( array( 'wpcpm_student', 'wpcpm_mentor', 'wpcpm_institution', 'wpcpm_sponsor' ) as $i => $role ) {
	$GLOBALS['roles'][ $role ] = new WP_Role( $role, array( 'read' => true, $program_caps[ $i ] => true ) );
}

// An Administrator with a booking link on their profile (1.111.0), which a sponsor's contact block
// prints, who also chose how many Student, Mentor, Institution, Sponsor and Administrator accounts a
// page shows and how many mentors the Engagement tab shows, each choice a row of user meta core
// keeps: the plugin's rows, on an account that is not the plugin's, beside the account's own
// nickname.
$admin   = a_user(
	array( 'administrator' ),
	array(),
	array(
		'wpcpm_booking_url'                => 'https://calendly.example/manager',
		'wpcpm_students_per_page'          => 50,  // WPCPM_Students::PER_PAGE_OPTION.
		'wpcpm_mentors_per_page'           => 100, // WPCPM_Mentors::PER_PAGE_OPTION.
		'wpcpm_mentor_engagement_per_page' => 60,  // WPCPM_Mentors::ENGAGEMENT_PER_PAGE_OPTION.
		'wpcpm_institutions_per_page'      => 30,  // WPCPM_Institutions::PER_PAGE_OPTION.
		'wpcpm_sponsors_per_page'          => 40,  // WPCPM_Sponsors::PER_PAGE_OPTION.
		'wpcpm_administrators_per_page'    => 20,  // WPCPM_Administrators::PER_PAGE_OPTION.
		'_wpcpm_talks_bulk_draft'          => array( 'id' => 'example' ), // WPCPM_Institution_Talks_Bulk::META_DRAFT.
		'nickname'                         => 'manager-one',
	)
);
$student = a_user(
	array( 'wpcpm_student' ),
	array(),
	array(
		'wpcpm_student_institution' => 'recSEED0000000001', // WPCPM_Students_Sync::META_INSTITUTION.
		'wpcpm_student_course'      => 'In Sensei 50h',     // WPCPM_Students_Sync::META_COURSE.
		'wpcpm_student_pending_since' => array( 'at' => 1792000000, 'before' => true ), // WPCPM_Students_Sync::META_PENDING.
		'wpcpm_student_pending_set'   => array( 'at' => 1792000000, 'by' => 7, 'as' => 'student' ), // WPCPM_Student_Graduation::META_SET.
		'wpcpm_student_pending_owed'  => array( 'at' => 1792000000, 'by' => 7, 'as' => 'student' ), // WPCPM_Student_Graduation::META_OWED.
		'wpcpm_student_pending_sent'  => 1792000000, // WPCPM_Student_Graduation::META_SENT.
		'wpcpm_flash'               => array( 'Saved.' ),   // WPCPM_Flash::META.
		'wpcpm_student_modules'     => array( 'hours' ),
		'_wpcpm_report_images'      => array( 12 ),         // WPCPM_Student_Report_Form::META_IMAGES.
		'wpcpm_last_sign_in'        => 1792000000,          // WPCPM_Sign_Ins::META_SIGN_IN.
		'wpcpm_last_visit'          => 1792000000,          // WPCPM_Sign_Ins::META_VISIT.
		'wpcpm_impact_shown'        => 1792000000,          // WPCPM_Impact_Consent::META.
		'wpcpm_impact_before'       => 'adaexample',        // WPCPM_Impact_Consent::META_BEFORE.
		'wpcpm_student_reminded'    => array( 'for' => 1792000000, 'at' => 1792100000 ), // WPCPM_Student_Flags::META_REMINDED.
		'wpcpm_people_kept'         => 1798420500,          // WPCPM_People_Switch::META_KEPT.
		'wpcpm_people_invite_owed'  => 1,                   // The accounts' class keeps the name to itself: an invitation still owed.
		'nickname'                  => 'student-one',
	)
);
// A mentor an activation made (1.122.33): the three keys it leaves on the account go, and the
// account's own stay.
$mentor  = a_user(
	array( 'editor', 'wpcpm_mentor' ),
	array(),
	array(
		'wpcpm_mentor_row_pending'  => 1,          // WPCPM_Mentor_Provision::USER_ROW_PENDING.
		'wpcpm_mentor_activated_at' => 1792000000, // WPCPM_Mentor_Provision::USER_ACTIVATED_AT.
		'wpcpm_mentor_invite_held'  => 'login',    // WPCPM_Mentor_Provision::USER_INVITE_HELD.
		'nickname'                  => 'mentor-one',
	)
);
$sponsor = a_user( array( 'wpcpm_sponsor' ), array( 'edit_posts', 'delete_posts', 'upload_files' ), array( 'wpcpm_sponsor_active' => 1 ) );
// A school's tutor (1.123.84): every stamp a membership leaves on an account, the level among them.
$school_tutor = a_user(
	array( 'wpcpm_institution' ),
	array(),
	array(
		'wpcpm_institution_record_id'     => 'recSEED0000000001',          // WPCPM_Institution_Members::META_RECORD_ID.
		'wpcpm_institution_active'        => 1,                            // WPCPM_Institution_Members::META_ACTIVE.
		'wpcpm_institution_record_id_was' => 'recSEED0000000002',          // WPCPM_Institution_Members::META_RECORD_ID_WAS.
		'wpcpm_institution_membership'    => array( 'how' => 'invited' ), // WPCPM_Institution_Members::META_MEMBERSHIP.
		'wpcpm_institution_level'         => 'tutor',                      // WPCPM_Institution_Members::META_LEVEL.
		'wpcpm_inst_invited'              => 1792000000,                   // WPCPM_Institution_Members::META_INVITED.
		'wpcpm_institution_profile'       => array( 'role' => 'Lecturer' ), // WPCPM_Institution_Members::META_PROFILE.
		'nickname'                        => 'tutor-one',
	)
);

// A sponsor's event (1.117.0), private as the store keeps it: its facts, its call link, the student
// on it, the row that says the student is still to be told of its last change and the mark the day
// before's reminders left on it, each a meta row of its own; another that somebody put in the trash
// by hand; and the lock of a request that died holding it. The student's account is the site's, and
// stays.
$event         = a_post(
	'wpcpm_sponsor_event',
	'private',
	array(
		'_wpcpm_sevent_sponsor'  => 'spoAAAA0000000001',
		'_wpcpm_sevent_state'    => 'approved',
		'_wpcpm_sevent_start'    => 1790000000,
		'_wpcpm_sevent_link'     => 'https://call.example/room',
		'_wpcpm_sevent_person'   => $student,
		'_wpcpm_sevent_pending'  => $student . ':3',
		'_wpcpm_sevent_reminded' => 3,
	)
);
$trashed_event = a_post( 'wpcpm_sponsor_event', 'trash', array( '_wpcpm_sevent_sponsor' => 'spoAAAA0000000001', '_wpcpm_sevent_state' => 'cancelled' ) );
// An event of the program's own, with no sponsor, and the one lock the program's events take, left
// behind by a request that died holding it.
$program_event = a_post( 'wpcpm_sponsor_event', 'private', array( '_wpcpm_sevent_kind' => 'program', '_wpcpm_sevent_state' => 'approved', '_wpcpm_sevent_start' => 1790000000, '_wpcpm_sevent_link' => 'https://call.example/partners', '_wpcpm_sevent_person' => $student ) );

$GLOBALS['opts']['wpcpm_sevent_lock_spoAAAA0000000001'] = time() - HOUR_IN_SECONDS;
$GLOBALS['opts']['wpcpm_sevent_lock_program']           = time() - HOUR_IN_SECONDS;

// The cron schedule: the nineteen hooks the file clears itself, the Claude access log's daily sweep
// among them (1.123.30), the Airtable copy's hourly retry and the Monday email of follow-ups due (Institutions release 2), every hook the modules and the tools clear, and one of core's.
$file_hooks  = array( 'wpcpm_mentors_daily', 'wpcpm_mentors_sync_tick', 'wpcpm_students_daily', 'wpcpm_students_sync_tick', 'wpcpm_send_call_reminders', 'wpcpm_drain_invite_queue', 'wpcpm_institutions_sync_daily', 'wpcpm_institutions_sync_tick', 'wpcpm_handbook_sync_daily', 'wpcpm_handbook_sync_tick', 'wpcpm_outcome_figures_weekly', 'wpcpm_outcome_figures_retry', 'wpcpm_mcp_log_sweep', 'wpcpm_institution_copy_hourly', 'wpcpm_institution_talks_daily', 'wpcpm_applications_weekly', 'wpcpm_enrollments_daily', 'wpcpm_enrollments_rebuild', 'wpcpm_community_events_read' );
// The old sponsors sync's two hooks stay on the list: a site that never made the move onto the
// site still holds them, and the file clears them by name.
$sync_hooks  = array( 'wpcpm_sponsors_daily', 'wpcpm_sponsors_sync_tick' );
$other_hooks = array_merge( array( 'wpcpm_ceiling_sweep', 'wpcpm_purge_applications', 'wpcpm_agreement_discard', 'wpcpm_agreement_reminders', 'wpcpm_invite_expire', 'wpcpm_report_ask_queue', 'wpcpm_report_autodraft', 'wpcpm_sponsor_agreement_discard', 'wpcpm_purge_sponsor_applications', 'wpcpm_sponsor_tiers_daily', 'wpcpm_sevent_drain', 'wpcpm_sevent_remind_retry', 'wpcpm_checker_weekly_check', 'wpcpm_checker_slack_retry', 'wpcpm_duplicates_scan', 'wpcpm_duplicates_tick', 'wpcpm_duplicates_purge', 'wpcpm_mail_log_purge', 'wpcpm_mentor_applications_daily', 'wpcpm_student_registrations_hourly', 'wpcpm_student_interests_daily', 'wpcpm_student_flags_daily', 'wpcpm_guide_daily', 'wpcpm_guide_rebuild', 'wpcpm_tutor_purge', 'wpcpm_tutor_memory_consolidate' ), $sync_hooks );

foreach ( array_merge( $file_hooks, $other_hooks, array( 'wp_version_check' ) ) as $hook ) {
	$GLOBALS['cron'][] = array(
		'hook' => $hook,
		'args' => array(),
	);
}
// The one extra run a patch of the institutions index asks for while a sync reads (Institutions release 2): the
// sync's run hook with arguments of its own, which a clear that names none would leave.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_institutions_sync_daily',
	'args' => array( 'again' ),
);
// The rebuild of the live tracks that waited for its lock.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_tracks_rebuild',
	'args' => array(),
);

// The two single events scheduled with an ID: a semester report's ask queue, named after the
// report, and an import's next slice, named after its batch.
$single_hooks = array( 'wpcpm_report_ask_queue', 'wpcpm_import_tick' );

$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_report_ask_queue',
	'args' => array( 42 ),
);
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_import_tick',
	'args' => array( 7 ),
);
// One person's views tried again a minute on (People release 2): a single event per key, named after the key.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_people_views_catchup',
	'args' => array( 'enrABCDEFGHIJKLMN' ),
);
// One person's account tried again a minute after a refusal (People release 2): a single event per key too.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_people_account_retry',
	'args' => array( 'enrABCDEFGHIJKLMN' ),
);
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_people_address_retry',
	'args' => array( 7, str_repeat( 'a', 64 ) ),
);
// The mentors set on a student on the site, told a minute on (People release 2): one single event, with no key.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_people_mentees_tell',
	'args' => array(),
);
// The daily event that deletes the saved comparison 30 days after the switch (owner, 16 Dec 2026): no arguments.
$GLOBALS['cron'][] = array(
	'hook' => 'wpcpm_people_parity_delete',
	'args' => array(),
);

/** The hooks still scheduled. */
function scheduled() {
	return array_values( array_map( function ( $event ) { return $event['hook']; }, $GLOBALS['cron'] ) );
}

/**
 * The posts still there of the given types, each as its ID, type and status.
 *
 * @param string[] $types The types.
 * @return string[]
 */
function left_of( $types ) {
	$left = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( in_array( $post->post_type, $types, true ) ) {
			$left[] = sprintf( '%d %s %s', $post->ID, $post->post_type, $post->post_status );
		}
	}

	return $left;
}

echo "=== It runs to its end, from inside a function, as WordPress includes it ===\n";

// The must-use file that limits Presence API to Administrators, copied into place at a release, beside one of
// somebody else's. The suite runs itself again with Presence API active, because a function cannot be taken back, and
// as one site of a network, where the file is every site's.
$with_presence_api = isset( $argv[1] ) && 'with-presence-api' === $argv[1];
if ( $with_presence_api ) {
	function wp_presence_recording_enabled() { return true; }
}
define( 'WPMU_PLUGIN_DIR', wpcpm_test_temp_dir() . 'mu-plugins' );
mkdir( WPMU_PLUGIN_DIR );
copy( dirname( __DIR__ ) . '/mu/wpcpm-presence-check.php', WPMU_PLUGIN_DIR . '/wpcpm-presence-check.php' );
file_put_contents( WPMU_PLUGIN_DIR . '/somebody-elses.php', '<?php' );

$raised = array();

set_error_handler(
	function ( $level, $message, $where, $line ) use ( &$raised ) {
		$names    = array( E_WARNING => 'Warning', E_NOTICE => 'Notice', E_DEPRECATED => 'Deprecated', E_USER_WARNING => 'Warning', E_USER_NOTICE => 'Notice', E_USER_DEPRECATED => 'Deprecated' );
		$raised[] = sprintf( '%s: %s (%s:%d)', isset( $names[ $level ] ) ? $names[ $level ] : 'Error ' . $level, $message, basename( $where ), $line );

		return true;
	}
);

$thrown = run_uninstall( 'wpcredits-program-manager/wpcredits-program-manager.php' );

restore_error_handler();

ck( 'uninstall.php runs to its end, included from inside a function as uninstall_plugin() includes it', $thrown, '' );
ck( 'and raises no warning or notice on the way', $raised, array() );
ck( 'every statement it sent the database, and everything it asked of a stand-in, is modeled here', $GLOBALS['unmodeled'], array() );

echo "\n=== The sponsor report's classes ===\n";

// Loaded by the file and by nothing here, as every other class is: a store the module's clean-up
// reaches for and the file forgot to require would be a fatal in the middle of it.
ck( 'the sponsor report\'s store and its numbers are loaded by the file itself', array( class_exists( 'WPCPM_Sponsor_Report', false ), class_exists( 'WPCPM_Sponsor_Report_Numbers', false ) ), array( true, true ) );

// The sponsor event store (1.117.0), for the same reason: its delete_all() is the Sponsors module's
// to call on the way out, and a class the file forgot to require is a fatal in the middle of it.
ck( 'and so is the sponsor event store', class_exists( 'WPCPM_Sponsor_Event', false ), true );

// WPCPM_Sponsors::uninstall() calls WPCPM_Sponsor_Report::delete_all(), which removes the seeded
// report post, every meta row it held, and forgets the real file its file meta named; a page, a
// post of another type, is untouched.
ck(
	'the report post, every meta row and the file it named are gone, and a post of another type stays',
	array(
		get_post( $report ),
		get_post_meta( $report, '_wpcpm_sreport_sponsor', true ),
		get_post_meta( $report, '_wpcpm_sreport_until', true ),
		get_post_meta( $report, '_wpcpm_sreport_data', true ),
		get_post_meta( $report, '_wpcpm_sreport_sections', true ),
		get_post_meta( $report, '_wpcpm_sreport_state', true ),
		get_post_meta( $report, '_wpcpm_sreport_file', true ),
		array_values( array_diff( $GLOBALS['forgotten'], array( WPMU_PLUGIN_DIR . '/wpcpm-presence-check.php' ) ) ),
		file_exists( $report_absolute ),
		null !== get_post( $page ),
	),
	array( null, '', '', '', '', '', '', array( $report_absolute ), false, true )
);

// While Presence API is active the file stays: without it that plugin's own check lets in anybody who may edit a kind of
// post, and with it and this plugin gone nobody holds the right it asks for. On a network another site may have it active.
$file_stays = $with_presence_api || is_multisite();
ck(
	$file_stays ? 'the must-use file that limits Presence API stays while that plugin is active, and on a network' : 'the must-use file that limits Presence API to Administrators goes, and nobody else\'s must-use file does',
	array_map( 'basename', glob( WPMU_PLUGIN_DIR . '/*' ) ),
	$file_stays ? array( 'somebody-elses.php', 'wpcpm-presence-check.php' ) : array( 'somebody-elses.php' )
);
ck( 'the lock a request that died drafting a report left behind goes too', get_option( 'wpcpm_sreport_lock_recSEED0000000004', 'gone' ), 'gone' );
ck(
	'found by its prefix, escaped for LIKE, through the site\'s own database object',
	array_values( array_intersect( $wpdb->queries, array( "SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_sreport\\_lock\\_%'" ) ) ),
	array( "SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_sreport\\_lock\\_%'" )
);

echo "\n=== The sponsor events ===\n";

// WPCPM_Sponsors::uninstall() calls WPCPM_Sponsor_Event::delete_all(), which deletes every event for
// good in every status the sponsors store walks, the trash included, and every meta row with it;
// then every lock, found by its prefix, since a lock is named after a sponsor the store may already
// have forgotten.
ck(
	'the sponsor events go, a trashed one included, with every meta row they held: the student on one, its call link, the row that said the student was still to be told, and the mark of its reminders',
	array( get_post( $event ), get_post( $trashed_event ), isset( $GLOBALS['pmeta'][ $event ] ), isset( $GLOBALS['pmeta'][ $trashed_event ] ), get_post_meta( $event, '_wpcpm_sevent_person', true ), get_post_meta( $event, '_wpcpm_sevent_link', true ), get_post_meta( $event, '_wpcpm_sevent_pending', true ), get_post_meta( $event, '_wpcpm_sevent_reminded', true ) ),
	array( null, null, false, false, '', '', '', '' )
);
ck( 'while the student keeps the account: the row that named them goes, they do not', isset( $GLOBALS['users'][ $student ] ), true );
ck( 'the lock a request that died holding it left behind goes too', get_option( 'wpcpm_sevent_lock_spoAAAA0000000001', 'gone' ), 'gone' );
ck( 'and so do the program\'s own events, with their meta, and the program\'s lock', array( get_post( $program_event ), isset( $GLOBALS['pmeta'][ $program_event ] ), get_option( 'wpcpm_sevent_lock_program', 'gone' ) ), array( null, false, 'gone' ) );
ck(
	'found by its prefix, escaped for LIKE, through the site\'s own database object',
	array_values( array_intersect( $wpdb->queries, array( "SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_sevent\\_lock\\_%'" ) ) ),
	array( "SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_sevent\\_lock\\_%'" )
);

echo "\n=== The rewrite rules ===\n";

// The badge's rule stays in the stored rules until something writes them without it, and with the
// plugin gone its query var is no longer public, so `/sponsor-badge/<name>` would answer the home
// page. The uninstall request never ran the plugin's init, so the rule is not in memory, and one
// flush writes the rules without it.
ck( 'the rewrite rules are flushed once, so the badge\'s rule leaves the stored rules with the plugin', count( $GLOBALS['flushes'] ), 1 );

echo "\n=== The options ===\n";

ck( 'uninstall deletes wpcpm_mentors_unconfirmed', array_key_exists( 'wpcpm_mentors_unconfirmed', $GLOBALS['opts'] ), false );
ck( 'every option the file names goes, the Track Builder\'s included', array_values( array_intersect( $named_options, array_keys( $GLOBALS['opts'] ) ) ), array() );
ck( 'the sweep takes every institution\'s module order and every sponsor\'s, every Track Builder form, one nothing else knew of included, and every invitation lock', array_values( array_intersect( $swept_options, array_keys( $GLOBALS['opts'] ) ) ), array() );

// The sweeps as the statements they sent: one a prefix, each escaped for LIKE, so that an
// underscore in a prefix is an underscore and not any character. The two before the last are the
// rows of the Learn copies (SURFACES-7), and the last the invitation locks.
$sweep = array(
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_institution\\_modules\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_sponsor\\_modules\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_track\\_fields\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE '\\_transient\\_wpcpm\\_learn\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE '\\_transient\\_timeout\\_wpcpm\\_learn\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_invite\\_lock\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_people\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_person\\_%'",
	"SELECT option_name FROM wp_options WHERE option_name LIKE 'wpcpm\\_mrec\\_%'",
);

ck( 'it asks the options table once a prefix, through the site\'s own database object', array_values( array_intersect( $wpdb->queries, $sweep ) ), $sweep );
ck( 'the stats page\'s figures are gone, in both their shapes', array( get_transient( 'wpcpm_program_stats' ), get_transient( 'wpcpm_program_stats_2' ) ), array( false, false ) );
ck( 'the mentor impact figures are gone', get_transient( 'wpcpm_mentor_impact' ), false );
ck( 'what is not the plugin\'s stays, and so does the key the kept agreements are encrypted with', array( get_option( 'blogname' ), get_option( 'admin_email' ), get_transient( 'feed_example' ), get_option( 'wpcpm_private_key' ) ), array( 'Example', 'admin@example.test', 'kept', 'kept' ) );
ck( 'no option of the plugin\'s is left but that key', array_values( preg_grep( '/^(_transient_(timeout_)?)?wpcpm_/', array_map( 'strval', array_keys( $GLOBALS['opts'] ) ) ) ), array( 'wpcpm_private_key' ) );

echo "\n=== The posts ===\n";

ck( 'a canceled call goes, though canceling put it in the trash', null === get_post( $canceled_call ), true );
ck( 'every post of the plugin\'s goes, a trashed track, a trashed report, a trashed institution record, a canceled call and a legacy Handbook page included', left_of( $plugin_types ), array() );
ck( 'the institution records go with their answers, whatever their status', array( null === get_post( $institution_record ), null === get_post( $trashed_record ), isset( $GLOBALS['pmeta'][ $institution_record ] ), isset( $GLOBALS['pmeta'][ $trashed_record ] ) ), array( true, true, false, false ) );
ck( 'the leads go with their meta, whatever their status, and so does the lock a promotion left', array( null === get_post( $lead_post ), null === get_post( $trashed_lead ), isset( $GLOBALS['pmeta'][ $lead_post ] ), isset( $GLOBALS['pmeta'][ $trashed_lead ] ), get_option( 'wpcpm_lead_lock_41', 'gone' ), get_option( 'wpcpm_lead_lock_add', 'gone' ) ), array( true, true, false, false, 'gone', 'gone' ) );
ck( 'the changes to several schools go with their meta, whatever their status', array( null === get_post( $bulk_post ), null === get_post( $trashed_bulk ), isset( $GLOBALS['pmeta'][ $bulk_post ] ) ), array( true, true, false ) );
ck( 'the partnership notes go with their meta, whatever their status', array( null === get_post( $talks_note ), null === get_post( $trashed_note ), isset( $GLOBALS['pmeta'][ $talks_note ] ), isset( $GLOBALS['pmeta'][ $trashed_note ] ) ), array( true, true, false, false ) );
ck( 'the mentor records and the person notes go with their meta, a removed one of each included (People release 1)', array( null === get_post( $mentor_rec ), null === get_post( $removed_mentor_rec ), null === get_post( $person_note ), null === get_post( $removed_note ), isset( $GLOBALS['pmeta'][ $mentor_rec ] ), isset( $GLOBALS['pmeta'][ $removed_mentor_rec ] ), isset( $GLOBALS['pmeta'][ $person_note ] ), isset( $GLOBALS['pmeta'][ $removed_note ] ) ), array( true, true, true, true, false, false, false, false ) );
ck( 'the enrollments go with their meta, a removed one included (People release 1)', array( null === get_post( $enrollment ), null === get_post( $removed_enrollment ), isset( $GLOBALS['pmeta'][ $enrollment ] ), isset( $GLOBALS['pmeta'][ $removed_enrollment ] ) ), array( true, true, false, false ) );
ck( 'and so do the list view, a fill\'s staging page, a person\'s lock and the fill\'s lock (People release 1)', array( get_option( 'wpcpm_people_list', 'gone' ), get_option( 'wpcpm_people_stage_reports_1', 'gone' ), get_option( 'wpcpm_person_12', 'gone' ), get_option( 'wpcpm_people_fill', 'gone' ) ), array( 'gone', 'gone', 'gone', 'gone' ) );
ck( 'so do the locks of a change for several people, by the names the lists give them', array( array_intersect( $bulk_locks, array_keys( $GLOBALS['opts'] ) ), array( WPCPM_Students_Bulk::LOCK, WPCPM_Mentors_Bulk::LOCK, WPCPM_Mentor_Applications_Bulk::LOCK, WPCPM_Sponsors_Bulk::LOCK ) ), array( array(), array( 'wpcpm_students_bulk_lock_', 'wpcpm_mentors_bulk_lock_', 'wpcpm_mapp_bulk_lock_', 'wpcpm_sponsors_bulk_lock_' ) ) );
ck( 'an abandoned account deletion guard is swept', get_option( 'wpcpm_account_delete_12', 'gone' ), 'gone' );
ck( 'and a mentor record\'s lock (People release 2)', get_option( 'wpcpm_mrec_recMNTa000000000A', 'gone' ), 'gone' );
ck( 'and the freeze of the record for the move (People release 2)', get_option( 'wpcpm_people_freeze', 'gone' ), 'gone' );
ck( 'and a pair of a mentor and a student still to be told (People release 2)', get_option( 'wpcpm_people_mentee_owed_enrSITE0000000001', 'gone' ), 'gone' );
ck( 'and the tracks\' certificate codes, sealed (People release 2)', get_option( 'wpcpm_certificate_codes', 'gone' ), 'gone' );
ck( 'and the lock of the shared views, left by a request that died holding it (People release 2)', get_option( 'wpcpm_people_views', 'gone' ), 'gone' );
ck( 'with the revisions of each track', left_of( array( 'revision' ) ), array() );
ck( 'and a page of the site\'s own stays', null !== get_post( $page ), true );

echo "\n=== The roles ===\n";

ck( 'the four program roles are gone and the site\'s own stay', array_keys( $GLOBALS['roles'] ), array( 'administrator', 'editor', 'subscriber' ) );
ck( 'Administrator gives back the program\'s capabilities and keeps its own', array_keys( $GLOBALS['roles']['administrator']->capabilities ), array( 'manage_options', 'edit_posts' ) );
ck( 'an account that held a program role alone is a Subscriber now, and one that held another role besides keeps that one', array( $GLOBALS['users'][ $admin ]['roles'], $GLOBALS['users'][ $student ]['roles'], $GLOBALS['users'][ $mentor ]['roles'] ), array( array( 'administrator' ), array( 'subscriber' ), array( 'editor' ) ) );
ck( 'a sponsor account gives back the posting capabilities its membership granted', $GLOBALS['users'][ $sponsor ], array( 'roles' => array( 'subscriber' ), 'caps' => array() ) );

echo "\n=== The cron hooks ===\n";

ck( 'the nineteen hooks the file clears itself are cleared, the outcome figures\' weekly event and its retry, the Claude access log\'s daily sweep, the Airtable copy\'s hourly retry, the Monday email of follow-ups due and the enrollments\' daily run with the rebuild it books among them', array_values( array_intersect( $file_hooks, scheduled() ) ), array() );
ck( 'and so is every hook the modules and the tools clear', array_values( array_intersect( $other_hooks, scheduled() ) ), array() );
ck( 'and so are the two single events scheduled with an ID, whatever it is', array_values( array_intersect( $single_hooks, scheduled() ) ), array() );
ck( 'and so is the catch-up event of one person\'s views, whatever key it carries (People release 2)', in_array( 'wpcpm_people_views_catchup', scheduled(), true ), false );
ck( 'and the event that tries one person\'s account again, whatever key it carries (People release 2)', in_array( 'wpcpm_people_account_retry', scheduled(), true ), false );
ck( 'and the one that has a record follow a changed address again', in_array( 'wpcpm_people_address_retry', scheduled(), true ), false );
ck( 'and the event that tells the mentors set on the site a minute on (People release 2)', in_array( 'wpcpm_people_mentees_tell', scheduled(), true ), false );
ck( 'and the daily event that deletes the saved comparison 30 days after the switch', in_array( 'wpcpm_people_parity_delete', scheduled(), true ), false );
ck( 'and the rebuild of the live tracks that waited for its lock', in_array( 'wpcpm_tracks_rebuild', scheduled(), true ), false );
ck( 'a hook of core\'s is left alone', scheduled(), array( 'wp_version_check' ) );

echo "\n=== The meta ===\n";

ck( 'the user meta the file names goes, and an account\'s own stays', $GLOBALS['umeta'][ $student ], array( 'nickname' => 'student-one' ) );
ck( 'the three keys an activation leaves on a mentor\'s account go, the held invitation among them, and the account\'s own stays', $GLOBALS['umeta'][ $mentor ], array( 'nickname' => 'mentor-one' ) );
ck( 'every stamp a school\'s membership leaves on an account goes, the tutor\'s level among them, and the account\'s own stays', $GLOBALS['umeta'][ $school_tutor ], array( 'nickname' => 'tutor-one' ) );
ck( 'the locks a details request left behind, one per request and one per school, go with the rest', array( get_option( 'wpcpm_req_lock_810', 'gone' ), get_option( 'wpcpm_req_lock_details_recSEED0000000001', 'gone' ) ), array( 'gone', 'gone' ) );
ck( 'and the lock a partnership note was added under, a school\'s and a lead\'s (Task 15)', array( get_option( 'wpcpm_req_lock_talks_note_recSEED0000000001', 'gone' ), get_option( 'wpcpm_req_lock_talks_note_lead-41', 'gone' ) ), array( 'gone', 'gone' ) );
ck( 'so does the lock a patch of the institutions index left behind, and the extra sync run a patch asked for', array( get_option( 'wpcpm_institutions_index_lock', 'gone' ), in_array( array( 'hook' => 'wpcpm_institutions_sync_daily', 'args' => array( 'again' ) ), $GLOBALS['cron'], true ) ), array( 'gone', false ) );
ck( 'and so does the list of test institutions the sync remembers beside the index', get_option( 'wpcpm_test_institutions', 'gone' ), 'gone' );
ck( 'and the list of copies Airtable has not taken, with the copy\'s locks', array( get_option( 'wpcpm_institution_copy_pending', 'gone' ), get_option( 'wpcpm_institution_copy_lock', 'gone' ), get_option( 'wpcpm_institution_copy_lock_recSEED0000000001', 'gone' ) ), array( 'gone', 'gone', 'gone' ) );
ck( 'and the Monday email\'s week and the lock a run left', array( get_option( 'wpcpm_institution_talks_week', 'gone' ), get_option( 'wpcpm_institution_talks_lock', 'gone' ) ), array( 'gone', 'gone' ) );
ck( 'and the record of the daily mentor check', get_option( 'wpcpm_checker_daily', 'gone' ), 'gone' );
ck( 'and the Monday email of applications\' week and lock', array( get_option( 'wpcpm_applications_week', 'gone' ), get_option( 'wpcpm_applications_weekly_lock', 'gone' ) ), array( 'gone', 'gone' ) );
ck( 'and the index changes the agreement path owes, with their list\'s lock', array( get_option( 'wpcpm_agreement_index_owed', 'gone' ), get_option( 'wpcpm_agreement_index_owed_lock', 'gone' ) ), array( 'gone', 'gone' ) );
ck( 'a lock an application left behind goes with the rest, and the two account keys of an activation', array( get_option( 'wpcpm_mapp_lock_501', 'gone' ), array_intersect_key( $GLOBALS['umeta'][ $mentor ], array_flip( array( 'wpcpm_mentor_row_pending', 'wpcpm_mentor_activated_at' ) ) ) ), array( 'gone', array() ) );
ck( 'a lock a student registration left behind goes with the rest, and so does the hourly run\'s', array( get_option( 'wpcpm_sreg_lock_x', 'gone' ), get_option( 'wpcpm_sreg_lock_run', 'gone' ), get_option( 'wpcpm_sreg_lock_restore_501', 'gone' ) ), array( 'gone', 'gone', 'gone' ) );
ck( 'a lock an interest in a mentor left behind goes with the rest', get_option( 'wpcpm_interest_lock_recSEED0000000003_recSEED0000000004', 'gone' ), 'gone' );
ck( 'an Administrator\'s booking link and rows-per-page choices for the Student, Mentor, Institution, Sponsor and Administrator accounts and for the Mentor engagement list go too, and the account\'s own row stays', $GLOBALS['umeta'][ $admin ], array( 'nickname' => 'manager-one' ) );
ck( 'the access level goes from the site\'s own page, and core\'s row stays', $GLOBALS['pmeta'][ $page ], array( '_edit_last' => '1' ) );
ck( 'the audience and reminder rows of posts deleted by hand go too', $GLOBALS['pmeta'][ 99999 ], array() );

echo "\n=== The mail log and the queue ===\n";

ck( 'the mail log goes, with the addresses in it', get_option( 'wpcpm_mail_log', 'gone' ), 'gone' );
ck( 'and so do the email log\'s table, its schema version and the time of its last cleanup', array( in_array( 'DROP TABLE IF EXISTS wp_wpcpm_mail_log', $wpdb->queries, true ), get_option( 'wpcpm_mail_log_version', 'gone' ), get_option( 'wpcpm_mail_log_purged', 'gone' ) ), array( true, 'gone', 'gone' ) );
ck( 'and so do Need help?\'s two tables', array( in_array( 'DROP TABLE IF EXISTS wp_wpcpm_guide_terms', $wpdb->queries, true ), in_array( 'DROP TABLE IF EXISTS wp_wpcpm_guide_chunks', $wpdb->queries, true ) ), array( true, true ) );
ck( 'and its three options and the lock a request that died holding it left', array( get_option( 'wpcpm_guide_index_version', 'gone' ), get_option( 'wpcpm_guide_index_state', 'gone' ), get_option( 'wpcpm_guide_handbook_state', 'gone' ), get_option( 'wpcpm_guide_index_lock', 'gone' ) ), array( 'gone', 'gone', 'gone', 'gone' ) );
ck( 'and so do the tutor transcript\'s table and its schema version (AI Mentor R3)', array( in_array( 'DROP TABLE IF EXISTS wp_wpcpm_tutor_turns', $wpdb->queries, true ), get_option( 'wpcpm_tutor_store_version', 'gone' ) ), array( true, 'gone' ) );
ck( 'and so do the tutor memory\'s table, schema version, fingerprint key, run lock, and per-account locks', array( in_array( 'DROP TABLE IF EXISTS wp_wpcpm_tutor_memory', $wpdb->queries, true ), get_option( 'wpcpm_tutor_memory_version', 'gone' ), get_option( 'wpcpm_tutor_memory_key', 'gone' ), get_option( 'wpcpm_tutor_memory_lock', 'gone' ), get_option( 'wpcpm_tutor_memory_lock_7', 'gone' ) ), array( true, 'gone', 'gone', 'gone', 'gone' ) );
ck( 'and the AI Mentor\'s persona (AI Mentor R3)', get_option( 'wpcpm_tutor_persona', 'gone' ), 'gone' );
ck( 'and the AI Mentor\'s daily counts of how its messages ended', get_option( 'wpcpm_tutor_counts', 'gone' ), 'gone' );
ck( 'and so do the Administrators\' edits of the emails and the footer', get_option( 'wpcpm_mail_templates', 'gone' ), 'gone' );
ck( 'and the time each email was last saved in Emails', get_option( 'wpcpm_mail_saved', 'gone' ), 'gone' );
ck( 'and the lock a save of an email runs under', get_option( 'wpcpm_mail_templates_lock', 'gone' ), 'gone' );
ck( 'and so does everybody still waiting for an invitation', get_option( 'wpcpm_invite_queue', 'gone' ), 'gone' );
ck( 'and the counts and times of the last bulk invite', get_option( 'wpcpm_invite_run', 'gone' ), 'gone' );
ck( 'and the lock the queue is written under, left by a request that died holding it', get_option( 'wpcpm_invite_queue_lock', 'gone' ), 'gone' );

echo "\n=== What the Track Builder keeps outside its posts (SURFACES-7) ===\n";

ck( 'so does the lock of the tracks\' certificate codes', get_option( 'wpcpm_certificate_codes_lock', 'gone' ), 'gone' );
ck( 'the publish lock a killed run left behind goes', get_option( 'wpcpm_track_publish_lock', 'gone' ), 'gone' );
ck( 'and the lock of what is live, the same way', get_option( 'wpcpm_tracks_live_lock', 'gone' ), 'gone' );
ck( 'and the turn of a track that a killed press left behind', get_option( 'wpcpm_track_turn_4711', 'gone' ), 'gone' );
ck( 'and what adding a person to a sponsor left: the lock on the address and the answer with the name in it', array_values( preg_grep( '/wpcpm_sponsor_person_/', array_map( 'strval', array_keys( $GLOBALS['opts'] ) ) ) ), array() );
ck( 'and so does the claim on the upgrade of the seeding a killed request left behind', get_option( 'wpcpm_tracks_upgrade_lock', 'gone' ), 'gone' );
ck( 'the copy of the base\'s schema goes, with its timeout', array_values( preg_grep( '/wpcpm_airtable_schema/', array_map( 'strval', array_keys( $GLOBALS['opts'] ) ) ) ), array() );
ck( 'the linked names the Mentors row was written with go, with their timeout', array_values( preg_grep( '/wpcpm_mapp_link_names/', array_map( 'strval', array_keys( $GLOBALS['opts'] ) ) ) ), array() );
ck( 'every copy of a Learn course and of a course\'s structure goes, with its timeout', array_values( preg_grep( '/wpcpm_learn_/', array_map( 'strval', array_keys( $GLOBALS['opts'] ) ) ) ), array() );
ck( 'while a transient that is not the plugin\'s stays, with its timeout', array( get_transient( 'feed_example' ), isset( $GLOBALS['opts']['_transient_timeout_feed_example'] ) ), array( 'kept', true ) );

echo "\n=== What the file keeps on purpose ===\n";

ck( 'the inventory of the signed agreements it leaves is mailed to the site\'s admin address, naming the file', array( count( $GLOBALS['mail'] ), isset( $GLOBALS['mail'][0] ) ? $GLOBALS['mail'][0]['to'] : '', isset( $GLOBALS['mail'][0] ) && false !== strpos( $GLOBALS['mail'][0]['message'], 'agreement-one.pdf.enc' ) ), array( 1, 'admin@example.test', true ) );

echo "\n=== The names this suite seeds ===\n";

// Written out above so that no class is loaded before the file loads it; compared here with the
// classes' own, so a renamed constant fails this check instead of leaving a check that passes on
// a name nothing uses any more.
$names = array(
	'WPCPM_Settings::OPT_NAME'                      => 'wpcpm_settings',
	'WPCPM_Settings::OPT_VERSION'                   => 'wpcpm_settings_version',
	'WPCPM_Privacy_Guard::OPT_VERSION'              => 'wpcpm_privacy_version',
	'WPCPM_Settings_Screen::OPT_GUIDE_MOVED'        => 'wpcpm_guide_page_moved',
	'WPCPM_Sign_Ins::OPT_VERSION'                   => 'wpcpm_sign_ins_version',
	'WPCPM_Sign_Ins::OPT_SINCE'                     => 'wpcpm_sign_ins_since',
	'WPCPM_Spoken_Languages::OPTION'                => 'wpcpm_added_languages',
	'WPCPM_Airtable::BACKOFF_OPTION'                => 'wpcpm_airtable_backoff',
	'WPCPM_Outcome_Figures::OPTION'                 => 'wpcpm_outcome_figures',
	'WPCPM_Outcome_Figures::RUN_OPTION'             => 'wpcpm_outcome_figures_run',
	'WPCPM_Outcome_Figures::LOCK_OPTION'            => 'wpcpm_outcome_figures_lock',
	'WPCPM_Outcome_Figures::HOOK'                   => 'wpcpm_outcome_figures_weekly',
	'WPCPM_Outcome_Figures::RETRY_HOOK'             => 'wpcpm_outcome_figures_retry',
	'WPCPM_Community_Events::OPTION'                => 'wpcpm_community_events',
	'WPCPM_Community_Events::HOOK'                  => 'wpcpm_community_events_read',
	'WPCPM_Community_Groups::OPTION'                => 'wpcpm_community_groups',
	'WPCPM_Countries::OPT_NAME'                     => 'wpcpm_countries',
	'WPCPM_Sponsor_Members::OPT_CAPS_REPAIRED'      => 'wpcpm_sponsor_members_caps_repaired',
	'WPCPM_Roles::OPT_VERSION'                      => 'wpcpm_roles_version',
	'WPCPM_Notices::OPT_NAME'                       => 'wpcpm_notices',
	'WPCPM_Notices::OPT_MIGRATED'                   => 'wpcpm_notices_migrated',
	'WPCPM_Notices::OPT_PLAIN'                      => 'wpcpm_notices_plain',
	'WPCPM_Tracks::OPT_TRACKS'                      => 'wpcpm_tracks',
	'WPCPM_Tracks::OPT_FIELDS_PREFIX'               => 'wpcpm_track_fields_',
	'WPCPM_Track_Store::OPT_SKIPPED'                => 'wpcpm_tracks_skipped',
	'WPCPM_Track_Store::OPT_SEEDED'                 => 'wpcpm_tracks_seeded',
	'WPCPM_Track_Store::OPT_UPGRADE_LOCK'           => 'wpcpm_tracks_upgrade_lock',
	'WPCPM_Track_Store::META_DEFINITION'            => '_wpcpm_track_definition',
	'WPCPM_Sponsors_Dashboard::OPT_MODULES_PREFIX' => 'wpcpm_sponsor_modules_',
	'WPCPM_Mail::QUEUE_OPTION'                      => 'wpcpm_invite_queue',
	'WPCPM_Mail::RUN_OPTION'                        => 'wpcpm_invite_run',
	'WPCPM_Mail::QUEUE_LOCK'                        => 'wpcpm_invite_queue_lock',
	'WPCPM_Mail::INVITE_LOCK'                       => 'wpcpm_invite_lock_',
	'WPCPM_Mail_Log::OLD_OPTION'                    => 'wpcpm_mail_log',
	'WPCPM_Mail_Log::OPT_VERSION'                   => 'wpcpm_mail_log_version',
	'WPCPM_Mail_Log::OPT_PURGED'                    => 'wpcpm_mail_log_purged',
	'WPCPM_Mail_Log::PURGE_HOOK'                    => 'wpcpm_mail_log_purge',
	'WPCPM_Tutor_Store::OPT_VERSION'                => 'wpcpm_tutor_store_version',
	'WPCPM_Tutor_Store::PURGE_HOOK'                 => 'wpcpm_tutor_purge',
	'WPCPM_Tutor_Memory::OPT_VERSION'               => 'wpcpm_tutor_memory_version',
	'WPCPM_Tutor_Memory::OPT_KEY'                   => 'wpcpm_tutor_memory_key',
	'WPCPM_Tutor_Memory::LOCK'                      => 'wpcpm_tutor_memory_lock',
	'WPCPM_Tutor_Memory::ACCOUNT_LOCK_PREFIX'       => 'wpcpm_tutor_memory_lock_',
	'WPCPM_Tutor_Memory::CONSOLIDATE_HOOK'          => 'wpcpm_tutor_memory_consolidate',
	'WPCPM_Tutor::OPT_PERSONA'                      => 'wpcpm_tutor_persona',
	'WPCPM_Tutor::OPT_COUNTS'                       => 'wpcpm_tutor_counts',
	'WPCPM_Guide_Index::OPT_VERSION'                => 'wpcpm_guide_index_version',
	'WPCPM_Guide_Index::OPT_STATE'                  => 'wpcpm_guide_index_state',
	'WPCPM_Guide_Sources::OPT_HANDBOOK'             => 'wpcpm_guide_handbook_state',
	'WPCPM_Guide_Sources::LOCK'                     => 'wpcpm_guide_index_lock',
	'WPCPM_Guide_Sources::CRON_DAILY'               => 'wpcpm_guide_daily',
	'WPCPM_Guide_Sources::CRON_REBUILD'             => 'wpcpm_guide_rebuild',
	'WPCPM_Mail_Templates::OPTION'                  => 'wpcpm_mail_templates',
	'WPCPM_Mail_Templates::OPT_SAVED'               => 'wpcpm_mail_saved',
	'WPCPM_Mail_Templates::LOCK'                    => 'wpcpm_mail_templates_lock',
	'WPCPM_Private_Files::OPT_KEY'                  => 'wpcpm_private_key',
	'WPCPM_Track_Publish::OPT_LOCK'                 => 'wpcpm_track_publish_lock',
	'WPCPM_Track_Live::LOCK'                        => 'wpcpm_tracks_live_lock',
	'WPCPM_Certificate_Codes::LOCK'                 => 'wpcpm_certificate_codes_lock',
	'WPCPM_Track_Live::REBUILD'                     => 'wpcpm_tracks_rebuild',
	'WPCPM_Track_Turn::PREFIX'                      => 'wpcpm_track_turn_',
	'WPCPM_Sponsor_Person::LOCK'                    => 'wpcpm_sponsor_person_lock_',
	'WPCPM_Sponsor_Person::ANSWER'                  => 'wpcpm_sponsor_person_',
	'WPCPM_Airtable::SCHEMA_TRANSIENT'              => 'wpcpm_airtable_schema',
	'WPCPM_Notices::POST_TYPE'                      => 'wpcpm_notice',
	'WPCPM_Duplicate_Vault::POST_TYPE'              => 'wpcpm_dup_copy',
	'WPCPM_Track_Store::POST_TYPE'                  => 'wpcpm_track',
	'WPCPM_Semester_Report::POST_TYPE'              => 'wpcpm_inst_report',
	'WPCPM_Institution_Request::POST_TYPE'          => 'wpcpm_inst_request',
	'WPCPM_Institution_Request::LOCK_PREFIX'        => 'wpcpm_req_lock_',
	'WPCPM_Institution_Record::POST_TYPE'           => 'wpcpm_inst_record',
	'WPCPM_Institution_Record::META_RECORD'         => '_wpcpm_inst_record',
	'WPCPM_Institution_Record::META_ANSWERS'        => '_wpcpm_inst_answers',
	'WPCPM_Institution_Talk_Notes::POST_TYPE'       => 'wpcpm_inst_note',
	'WPCPM_Institution_Talk_Notes::META_FOR'        => '_wpcpm_inote_for',
	'WPCPM_Institution_Talk_Notes::META_AUTHOR'     => '_wpcpm_inote_author',
	'WPCPM_Institution_Talk_Notes::META_SOURCE'     => '_wpcpm_inote_source',
	'WPCPM_Institution_Leads::POST_TYPE'            => 'wpcpm_inst_lead',
	'WPCPM_Mentor_Records::POST_TYPE'               => 'wpcpm_mentor_rec',
	'WPCPM_Person_Notes::POST_TYPE'                 => 'wpcpm_person_note',
	'WPCPM_People_Keys::STATUS_REMOVED'             => 'wpcpm_removed',
	'WPCPM_Enrollments::POST_TYPE'                  => 'wpcpm_enrollment',
	'WPCPM_Enrollments::LOCK_PREFIX'                => 'wpcpm_person_',
	'WPCPM_Enrollments::META_KEY'                   => '_wpcpm_enr_key',
	'WPCPM_Institution_Leads::META_FIELDS'          => '_wpcpm_lead_fields',
	'WPCPM_Institution_Leads::META_SOURCE'          => '_wpcpm_lead_source',
	'WPCPM_Institution_Leads::META_PROMOTED'        => '_wpcpm_lead_promoted',
	'WPCPM_Institution_Leads::META_PROMOTED_STAGE'  => '_wpcpm_lead_promoted_stage',
	'WPCPM_Institution_Leads::LOCK_ADD'             => 'wpcpm_lead_lock_add',
	'WPCPM_Institution_Leads::LOCK_PREFIX'          => 'wpcpm_lead_lock_',
	'WPCPM_Institution_Application::POST_TYPE'      => 'wpcpm_inst_app',
	'WPCPM_Institution_Agreement::POST_TYPE'        => 'wpcpm_agreement',
	'WPCPM_Sponsor_Application::POST_TYPE'          => 'wpcpm_sponsor_app',
	'WPCPM_Institution_Audit::POST_TYPE'            => 'wpcpm_audit_entry',
	'WPCPM_Institution_Import::POST_TYPE'           => 'wpcpm_import_batch',
	'WPCPM_Sponsor_Offers::POST_TYPE'               => 'wpcpm_offer',
	'WPCPM_Mentor_Calls::POST_TYPE'                 => 'wpcpm_mentor_call',
	'WPCPM_Mentor_Notes::POST_TYPE'                 => 'wpcpm_mentor_note',
	'WPCPM_Student_Questions::POST_TYPE'            => 'wpcpm_question',
	'WPCPM_Institution_Invite::POST_TYPE'           => 'wpcpm_inst_invite',
	'WPCPM_Sponsor_Agreement::POST_TYPE'            => 'wpcpm_sponsor_agr',
	'WPCPM_Sponsor_Offers::META_SPONSOR'            => '_wpcpm_offer_sponsor',
	'WPCPM_Institution_Agreement::META_FILE'        => '_wpcpm_agr_file',
	'WPCPM_Institution_Agreement::META_INSTITUTION' => '_wpcpm_agr_institution',
	'WPCPM_Content_Access::META_KEY'                => '_wpcpm_access_level',
	'WPCPM_Notices::META_AUDIENCE'                  => '_wpcpm_notice_audience',
	'WPCPM_Mentor_Calls::META_REMINDED'             => '_wpcpm_call_reminded',
	'WPCPM_Institution_Members::META_LEVEL'         => 'wpcpm_institution_level',
	'WPCPM_Students_Sync::META_INSTITUTION'         => 'wpcpm_student_institution',
	'WPCPM_Students_Sync::META_COURSE'              => 'wpcpm_student_course',
	'WPCPM_Students_Sync::META_PENDING'             => 'wpcpm_student_pending_since',
	'WPCPM_Student_Graduation::META_SET'            => 'wpcpm_student_pending_set',
	'WPCPM_Student_Graduation::META_OWED'           => 'wpcpm_student_pending_owed',
	'WPCPM_Student_Graduation::META_SENT'           => 'wpcpm_student_pending_sent',
	'WPCPM_Students_Sync::OPT_PENDING_FROM'         => 'wpcpm_students_pending_from',
	'WPCPM_Students::PER_PAGE_OPTION'               => 'wpcpm_students_per_page',
	'WPCPM_Mentors::PER_PAGE_OPTION'                => 'wpcpm_mentors_per_page',
	'WPCPM_Mentors::ENGAGEMENT_PER_PAGE_OPTION'     => 'wpcpm_mentor_engagement_per_page',
	'WPCPM_Institutions::PER_PAGE_OPTION'           => 'wpcpm_institutions_per_page',
	'WPCPM_Sponsors::PER_PAGE_OPTION'               => 'wpcpm_sponsors_per_page',
	'WPCPM_Administrators::PER_PAGE_OPTION'         => 'wpcpm_administrators_per_page',
	'WPCPM_Flash::META'                             => 'wpcpm_flash',
	'WPCPM_Student_Report_Form::META_IMAGES'        => '_wpcpm_report_images',
	'WPCPM_Sign_Ins::META_SIGN_IN'                  => 'wpcpm_last_sign_in',
	'WPCPM_Sign_Ins::META_VISIT'                    => 'wpcpm_last_visit',
	'WPCPM_Sponsor_Members::META_ACTIVE'            => 'wpcpm_sponsor_active',
	'WPCPM_Roles::ROLE_STUDENT'                     => 'wpcpm_student',
	'WPCPM_Roles::ROLE_MENTOR'                      => 'wpcpm_mentor',
	'WPCPM_Roles::ROLE_INSTITUTION'                 => 'wpcpm_institution',
	'WPCPM_Roles::ROLE_SPONSOR'                     => 'wpcpm_sponsor',
	'WPCPM_Roles::CAP_VIEW_STUDENT'                 => 'wpcpm_view_student_content',
	'WPCPM_Roles::CAP_VIEW_MENTOR'                  => 'wpcpm_view_mentor_content',
	'WPCPM_Roles::CAP_VIEW_INSTITUTION'             => 'wpcpm_view_institution_content',
	'WPCPM_Roles::CAP_VIEW_SPONSOR'                 => 'wpcpm_view_sponsor_content',
	'WPCPM_Roles::CAP_MANAGE'                       => 'wpcpm_manage_program',
	'WPCPM_Mentors_Sync::CRON_DAILY'                => 'wpcpm_mentors_daily',
	'WPCPM_Student_Graduation::CRON_DAILY'          => 'wpcpm_enrollments_daily',
	'WPCPM_Student_Graduation::CRON_REBUILD'        => 'wpcpm_enrollments_rebuild',
	'WPCPM_Mentors_Sync::CRON_TICK'                 => 'wpcpm_mentors_sync_tick',
	'WPCPM_Students_Sync::CRON_AUTO'                => 'wpcpm_students_daily',
	'WPCPM_Students_Sync::CRON_TICK'                => 'wpcpm_students_sync_tick',
	'WPCPM_Mentor_Calls::CRON_REMINDERS'            => 'wpcpm_send_call_reminders',
	'WPCPM_Mail::CRON_QUEUE'                        => 'wpcpm_drain_invite_queue',
	'WPCPM_Institutions_Sync::CRON_DAILY'           => 'wpcpm_institutions_sync_daily',
	'WPCPM_Institutions_Sync::CRON_TICK'            => 'wpcpm_institutions_sync_tick',
	'WPCPM_Institutions_Sync::AGAIN_ARGS'           => array( 'again' ),
	'WPCPM_Institutions_Index::OPT_LOCK'            => 'wpcpm_institutions_index_lock',
	'WPCPM_Test_Institutions::OPTION'              => 'wpcpm_test_institutions',
	'WPCPM_Institution_Talks_Weekly::CRON_DAILY'   => 'wpcpm_institution_talks_daily',
	'WPCPM_Institution_Talks_Weekly::OPT_WEEK'     => 'wpcpm_institution_talks_week',
	'WPCPM_Institution_Talks_Weekly::LOCK'         => 'wpcpm_institution_talks_lock',
	'WPCPM_Applications_Weekly::CRON'               => 'wpcpm_applications_weekly',
	'WPCPM_Applications_Weekly::OPT_WEEK'           => 'wpcpm_applications_week',
	'WPCPM_Applications_Weekly::LOCK'               => 'wpcpm_applications_weekly_lock',
	'WPCPM_Ceiling::CRON_SWEEP'                     => 'wpcpm_ceiling_sweep',
	'WPCPM_MCP::CRON_SWEEP'                         => 'wpcpm_mcp_log_sweep',
	'WPCPM_Institutions::CRON_PURGE'                => 'wpcpm_purge_applications',
	'WPCPM_Institution_Agreement::CRON_DISCARD'     => 'wpcpm_agreement_discard',
	'WPCPM_Institution_Agreement::OPT_INDEX_OWED'   => 'wpcpm_agreement_index_owed',
	'WPCPM_Institution_Agreement::INDEX_OWED_LOCK'  => 'wpcpm_agreement_index_owed_lock',
	'WPCPM_Institution_Agreement::CRON_REMINDERS'   => 'wpcpm_agreement_reminders',
	'WPCPM_Institution_Invite::CRON_EXPIRE'         => 'wpcpm_invite_expire',
	'WPCPM_Semester_Report_Screen::CRON_ASK'        => 'wpcpm_report_ask_queue',
	'WPCPM_Institution_Import::CRON_TICK'           => 'wpcpm_import_tick',
	'WPCPM_Semester_Report_Screen::CRON_AUTODRAFT'  => 'wpcpm_report_autodraft',
	'WPCPM_Sponsor_Agreement::CRON_DISCARD'         => 'wpcpm_sponsor_agreement_discard',
	'WPCPM_Sponsor_Application::CRON_PURGE'         => 'wpcpm_purge_sponsor_applications',
	'WPCPM_Sponsor_Tiers_Run::CRON_HOOK'            => 'wpcpm_sponsor_tiers_daily',
	'WPCPM_Sponsors_Index::POST_TYPE'               => 'wpcpm_sponsor_co',
	'WPCPM_Sponsor_Report::LOCK_PREFIX'             => 'wpcpm_sreport_lock_',
	'WPCPM_Sponsor_Event::POST_TYPE'                => 'wpcpm_sponsor_event',
	'WPCPM_Sponsor_Event::META_SPONSOR'             => '_wpcpm_sevent_sponsor',
	'WPCPM_Sponsor_Event::META_STATE'               => '_wpcpm_sevent_state',
	'WPCPM_Sponsor_Event::META_START'               => '_wpcpm_sevent_start',
	'WPCPM_Sponsor_Event::META_LINK'                => '_wpcpm_sevent_link',
	'WPCPM_Sponsor_Event::META_PERSON'              => '_wpcpm_sevent_person',
	'WPCPM_Sponsor_Event::META_PENDING'             => '_wpcpm_sevent_pending',
	'WPCPM_Sponsor_Event::META_REMINDED'            => '_wpcpm_sevent_reminded',
	'WPCPM_Sponsor_Event::CRON_DRAIN'               => 'wpcpm_sevent_drain',
	'WPCPM_Sponsor_Event::CRON_RETRY'               => 'wpcpm_sevent_remind_retry',
	'WPCPM_Sponsor_Event::OPT_REMINDER_EDGE'        => 'wpcpm_sevent_reminder_edge',
	'WPCPM_Sponsor_Event::LOCK_PREFIX'              => 'wpcpm_sevent_lock_',
	'WPCPM_Sponsor_Event::PROGRAM_LOCK'             => 'program',
	'WPCPM_Sponsor_Event::KIND_PROGRAM'             => 'program',
	'WPCPM_Sponsors_Page::OPT_PAGE'                 => 'wpcpm_sponsors_page_id',
	'WPCPM_Sponsor_Badge::OPT_REWRITE'              => 'wpcpm_badge_rewrite',
	'WPCPM_Manager_Booking::META'                   => 'wpcpm_booking_url',
	'WPCPM_Mentor_Checker_Runner::CRON_HOOK'        => 'wpcpm_checker_weekly_check',
	'WPCPM_Mentor_Checker_Runner::AGAIN_HOOK'       => 'wpcpm_checker_daily_again',
	'WPCPM_Mentor_Checker_Runner::DAILY_KEY'        => 'wpcpm_checker_daily',
	'WPCPM_Mentor_Checker_Slack::RETRY_HOOK'        => 'wpcpm_checker_slack_retry',
	'WPCPM_Duplicate_Vault::CRON_PURGE'             => 'wpcpm_duplicates_purge',
	'WPCPM_Mentor_Application::POST_TYPE'           => 'wpcpm_ment_app',
	'WPCPM_Mentor_Application::OPT_LOG'             => 'wpcpm_mentor_application_log',
	'WPCPM_Mentor_Application::OPT_KEPT'            => 'wpcpm_mentor_application_counts',
	'WPCPM_Mentor_Application::CRON_DAILY'          => 'wpcpm_mentor_applications_daily',
	'WPCPM_Mentor_Application_Form::OPT_PAGE'       => 'wpcpm_mentor_application_page_id',
	'WPCPM_Mentor_Application_Feed::TRANSIENT'      => 'wpcpm_mentor_applications_feed',
	'WPCPM_Partner_Places_Feed::TRANSIENT'          => 'wpcpm_partner_places_feed',
	'WPCPM_Mentor_Provision::USER_ROW_PENDING'      => 'wpcpm_mentor_row_pending',
	'WPCPM_Mentor_Provision::USER_ACTIVATED_AT'     => 'wpcpm_mentor_activated_at',
	'WPCPM_Mentor_Provision::USER_INVITE_HELD'      => 'wpcpm_mentor_invite_held',
	'WPCPM_Mentor_Provision::OPT_UNCONFIRMED'       => 'wpcpm_mentors_unconfirmed',
	'WPCPM_Mentor_Airtable_Row::LINKS_TRANSIENT'    => 'wpcpm_mapp_link_names',
	'WPCPM_Mentor_Application::LOCK_PREFIX'         => 'wpcpm_mapp_lock_',
	'WPCPM_Student_Airtable_Row::LANGUAGES_OPTION'  => 'wpcpm_student_languages',
	'WPCPM_Student_Registration::POST_TYPE'         => 'wpcpm_stu_reg',
	'WPCPM_Student_Registration::LOCK_PREFIX'       => 'wpcpm_sreg_lock_',
	'WPCPM_Student_Registration::OPT_UNCONFIRMED'   => 'wpcpm_sreg_unconfirmed',
	'WPCPM_Sponsor_Mentors::INTEREST_LOCK'          => 'wpcpm_interest_lock_',
	'WPCPM_Student_Registration_Process::CRON_HOURLY' => 'wpcpm_student_registrations_hourly',
	'WPCPM_Student_Interest::POST_TYPE'             => 'wpcpm_student_int',
	'WPCPM_Student_Interest::CRON_DAILY'            => 'wpcpm_student_interests_daily',
	'WPCPM_Student_Interest_Form::OPT_PAGE'         => 'wpcpm_student_interest_page_id',
	'WPCPM_Student_Flags::CRON_DAILY'               => 'wpcpm_student_flags_daily',
	'WPCPM_Student_Flags::OPT_SNAPSHOT'             => 'wpcpm_student_flags',
	'WPCPM_Student_Flags::OPT_ON_SINCE'             => 'wpcpm_student_flags_on_since',
	'WPCPM_Student_Flags::OPT_WEEKLY'               => 'wpcpm_student_flags_weekly',
	'WPCPM_Student_Flags::LOCK'                     => 'wpcpm_student_flags_lock',
	'WPCPM_Student_Flags::LIST_LOCK'                => 'wpcpm_student_flags_list_lock',
	'WPCPM_Report_Pictures::OPT_UNNAMED'            => 'wpcpm_report_pictures_unnamed',
	'WPCPM_Student_Checklist::OPT_ON_SINCE'         => 'wpcpm_student_checklist_on_since',
	'WPCPM_Mentor_Hours::OPT_ASKED'                 => 'wpcpm_mentor_hours_asked',
	'WPCPM_Mentor_Reminders::OPT_SENT'              => 'wpcpm_mentor_reminders_sent',
	'WPCPM_Mentor_Reminders::LOCK'                  => 'wpcpm_mentor_reminders_lock',
	'WPCPM_Start_Pages::OPT_START'                  => 'wpcpm_start_here_page_id',
	'WPCPM_Start_Pages::OPT_MATCHER'                => 'wpcpm_team_matcher_page_id',
	'WPCPM_Student_Flags::META_REMINDED'            => 'wpcpm_student_reminded',
	'WPCPM_Student_Activity::META_REPORT'           => 'wpcpm_last_report_save',
	'WPCPM_Student_Activity::META_EDITED'           => 'wpcpm_report_edited',
	'WPCPM_Student_Activity::META_TALKED'           => 'wpcpm_student_talked',
	'WPCPM_Impact_Consent::META'                    => 'wpcpm_impact_shown',
	'WPCPM_Impact_Consent::META_BEFORE'             => 'wpcpm_impact_before',
);

ck( 'the names seeded above are the ones the classes declare', array_map( 'declared', array_keys( $names ) ), array_values( $names ) );

echo "\n=== The Students module's own clean-up (Release B, the release review's 5) ===\n";

// `WPCPM_Students::uninstall()` runs whenever the module's data is cleared, not only as part of the
// file above, which removes these keys itself; so the module's own list is pinned apart. A student
// with every key the student automation keeps, then the module's clean-up alone.
$GLOBALS['umeta'][ $student ] = array(
	'wpcpm_last_report_save' => 1792000000,                                         // WPCPM_Student_Activity::META_REPORT.
	'wpcpm_report_edited'    => 1792000000,                                         // WPCPM_Student_Activity::META_EDITED.
	'wpcpm_student_talked'   => array( 'at' => 1792000000, 'by' => $admin ),       // WPCPM_Student_Activity::META_TALKED.
	'wpcpm_student_reminded' => array( 'for' => 1792000000, 'at' => 1792100000 ), // WPCPM_Student_Flags::META_REMINDED.
	'nickname'               => 'student-one',
);
$GLOBALS['umeta'][ $student ]['wpcpm_checklist_ticks'] = array( 'welcome' => 1792000000 ); // WPCPM_Student_Checklist::META_TICKS.
$GLOBALS['umeta'][ $student ]['wpcpm_impact_shown']    = 1792000000;                         // WPCPM_Impact_Consent::META.
$GLOBALS['umeta'][ $student ]['wpcpm_impact_before']   = 'adaexample';                       // WPCPM_Impact_Consent::META_BEFORE.
$GLOBALS['opts']['wpcpm_student_checklist_on_since'] = 1792000000;                         // WPCPM_Student_Checklist::OPT_ON_SINCE.
$GLOBALS['opts']['wpcpm_start_here_page_id']         = 41;                                 // WPCPM_Start_Pages::OPT_START.
$GLOBALS['opts']['wpcpm_team_matcher_page_id']       = 42;                                 // WPCPM_Start_Pages::OPT_MATCHER.
$GLOBALS['opts']['wpcpm_student_flags_lock']         = '1792000030';                       // WPCPM_Student_Flags::LOCK.
$GLOBALS['opts']['wpcpm_student_flags_list_lock']    = '1792000030';                       // WPCPM_Student_Flags::LIST_LOCK.
( new WPCPM_Students() )->uninstall();
ck( 'and both locks of the quiet students\' list, which a request that died leaves', array( isset( $GLOBALS['opts']['wpcpm_student_flags_lock'] ), isset( $GLOBALS['opts']['wpcpm_student_flags_list_lock'] ) ), array( false, false ) );
ck( 'module_uninstall_removes_checklist_data: the module\'s clean-up removes the checklist switch time, both start page IDs and each student\'s ticks', array(
	isset( $GLOBALS['opts']['wpcpm_student_checklist_on_since'] ),
	isset( $GLOBALS['opts']['wpcpm_start_here_page_id'] ),
	isset( $GLOBALS['opts']['wpcpm_team_matcher_page_id'] ),
	isset( $GLOBALS['umeta'][ $student ]['wpcpm_checklist_ticks'] ),
), array( false, false, false, false ) );
ck( 'module_uninstall_removes_activity_records: the module\'s clean-up removes the report save, the Airtable edit, the talked stamp with who pressed it, and the reminder, with a graduate\'s yes to the Student Impact page, and the account\'s own row stays', $GLOBALS['umeta'][ $student ], array( 'nickname' => 'student-one' ) );

// The Mentors module's own clean-up takes what the reminders of the mentors' course keep.
$GLOBALS['opts']['wpcpm_mentor_reminders_sent'] = array( 'day' => '2026-12-17', 'sent' => 3 ); // WPCPM_Mentor_Reminders::OPT_SENT.
$GLOBALS['opts']['wpcpm_mentor_reminders_lock'] = '1792000030';                                 // WPCPM_Mentor_Reminders::LOCK.
( new WPCPM_Mentors() )->uninstall();
ck( 'the Mentors module\'s clean-up removes the count and the lock of the reminders', array( isset( $GLOBALS['opts']['wpcpm_mentor_reminders_sent'] ), isset( $GLOBALS['opts']['wpcpm_mentor_reminders_lock'] ) ), array( false, false ) );

// The Learn copies have no constant: the class builds each name where it reads and writes it.
$learn = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-wpcpm-learn.php' );

ck( 'and the Learn class still names its copies with the prefix the sweep reads', array( false !== strpos( $learn, "'wpcpm_learn_course_' . \$slug" ), false !== strpos( $learn, "'wpcpm_learn_structure_' . \$course_id" ) ), array( true, true ) );

if ( ! isset( $argv[1] ) ) {
	foreach ( array( 'with-presence-api' => 'with Presence API active', 'on-a-network' => 'on a site of a network' ) as $run => $said ) {
		$out    = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $run ) . ' 2>&1', $out, $status );
		$differs = preg_grep( '/FAIL|Fatal/', $out );
		echo implode( "\n", $differs ) . ( $differs ? "\n" : '' );
		ck( 'nothing else differs ' . $said, array( $status, 1 === preg_match( '/^ALL PASS/', (string) end( $out ) ) ), array( 0, true ) );
	}
}

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );

exit( $fails ? 1 : 0 );
