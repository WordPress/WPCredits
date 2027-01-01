<?php
/**
 * Approval: the one path from an application to a record, a row and an account.
 *
 * What each block pins, and why it is worth pinning:
 *
 * - **The three halves happen in one order, and every one of them is stamped the moment it
 *   lands.** The suite kills a run between the record and the account (`wp_insert_user()`
 *   throws once, which is what a fatal in the middle of a request looks like from here),
 *   ages the lock the dead request left behind, and presses Approve again. Afterwards there
 *   is one Airtable record, one index row, one account and one invitation. A handler that
 *   started over, or one that stamped at the end of a successful run, fails this.
 * - **The account half is three things, and a resume finishes whichever is missing.** The
 *   account, its membership and its invitation. `attach()` is made to refuse once and the
 *   button is pressed again: there must then be one record, one account, one membership and
 *   one invitation, and the queue must have called the approval half done in between. A
 *   handler that reads its own account stamp as proof of all three fails this, and the
 *   institution it left has one account that belongs to nobody and can see nothing. The two
 *   halves that are not ours to stamp answer for themselves: `attach()` says "already a
 *   member of this institution", which is a success, and says "acts for another institution",
 *   which is not; `queue_invites()` drops anybody already queued or already mailed.
 * - **An adopted record is finished from the record, never from the application.** A resume
 *   whose earlier press adopted has no search answer left to build a row from, so it reads
 *   the record live; a read that fails refuses the approval rather than describing a
 *   Confirmed institution out of an applicant's typing, and a resume that finds the row and
 *   the option already there reads nothing at all.
 * - **Found by email is a conflict, not a match.** Any account at all holding the contact
 *   address refuses the whole approval, and nothing is created. The single exception is the
 *   account this approval itself made on an earlier press, which the application names.
 * - **`array_merge()` and not `+`.** The stored answers are seeded here with a `Country`, a
 *   `Current Stage` and a consent value of their own, which the real form never stores, and
 *   the cells that reach Airtable must still be the server's four: a link array, the stage
 *   from the settings, a PHP boolean and `Not started`. Under `+` every one of them would be
 *   the applicant's, and the checkbox column would 422 the whole record.
 * - **The duplicate search adopts and never merges.** A hit creates nothing, and the index
 *   row and the agreement option it writes are read off the record the program already has,
 *   not off the application: an applicant's stage over a Confirmed institution, or
 *   `Not started` over an agreement on file, would lock out the members it has.
 * - **The lock.** Taken before the first refusal that could write anything, released on
 *   every exit after it, and never touched by a refusal that comes before it, because a lock
 *   this call did not take belongs to another request.
 * - **The base's spelling is the fixture's.** `create_records()` sends no `typecast`, so
 *   every column name and both choice values are checked against
 *   `bin/fixtures/institutions-table-fields.json`.
 * - **The institution's record on the site (1.123.29).** The five answers Airtable has no
 *   column for are handed to `WPCPM_Institution_Record::fill_empty()` once the account half has
 *   landed and before the application is called approved, on the path that creates the Airtable
 *   record and on the one that joins a record the program already has. The cells that reach
 *   Airtable are the same fifteen as before, byte for byte. An application filed before the
 *   five were asked has none, approves exactly as it always did and leaves no record. A second
 *   press of Approve is refused and changes none. The record is read back after the fill: when
 *   an answer the application gave is not on it, the approval is refused before the state moves
 *   (no approved event, no audit row, the lock given back, the Airtable record and the account
 *   kept), and the next press finishes it without a second create or account. Non-empty is the
 *   test, not equal, so a joined record that already holds every answer is approved.
 *
 * The other pieces are stood in for exactly at their contracts: the application form's post
 * type and meta keys, the agreement option, the membership stamp, the mail queue, the sync's
 * field map, the Airtable client, the audit log. The pipeline index and the countries map are
 * the real files, because the row this writes has to be one they will hand back.
 *
 * Run from the plugin root:  php bin/test-institution-approval.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']          = array();
$GLOBALS['opts_autoload'] = array();
$GLOBALS['posts']         = array();
$GLOBALS['pmeta']         = array();
$GLOBALS['users']         = array();
$GLOBALS['umeta']         = array();
$GLOBALS['next_id']       = 300;
$GLOBALS['next_user']     = 40;
$GLOBALS['journal']       = array();
$GLOBALS['audit']         = array();
$GLOBALS['created']       = array();
$GLOBALS['searched']      = array();
$GLOBALS['fetched']       = array();
$GLOBALS['attached']      = array();
$GLOBALS['invited']       = array();
$GLOBALS['rebuilt']       = array();
$GLOBALS['members']       = array();
$GLOBALS['former']        = array();
$GLOBALS['mail_queue']    = array();
$GLOBALS['site_filled']   = array();
$GLOBALS['site_records']  = array();
$GLOBALS['site_fails']    = false;
$GLOBALS['site_read']     = 0;
$GLOBALS['search_answer'] = array();
$GLOBALS['create_answer'] = null;
$GLOBALS['record_answer'] = null;
$GLOBALS['insert_dies']   = false;
$GLOBALS['attach_fails']  = 0;
$GLOBALS['manager_can']   = true;

class WP_Error {
	public $code = '';
	public $message = '';
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WP_Post {
	public $ID = 0, $post_type = '', $post_status = '', $post_author = 0, $post_title = '', $post_date = '';
}
class WP_User {
	public $ID = 0, $display_name = '', $user_email = '', $user_login = '';
	public function __construct( $id = 0, $email = '', $login = '' ) { $this->ID = $id; $this->user_email = $email; $this->user_login = $login; }
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) filter_var( (string) $s, FILTER_VALIDATE_EMAIL ); }
function sanitize_user( $s, $strict = false ) { return preg_replace( '/[^a-z0-9._\-]/', '', strtolower( (string) $s ) ); }
function wp_generate_password( $n = 12, $s = true, $x = false ) { return str_repeat( 'x', (int) $n ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, null === $t ? time() : (int) $t ); }
function wp_json_encode( $v ) { return json_encode( $v ); }

function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) {
	// A write the database does not keep (`option_dropped`): answered false, nothing stored.
	if ( in_array( $k, (array) ( $GLOBALS['option_dropped'] ?? array() ), true ) ) { return false; }
	$GLOBALS['opts'][ $k ]          = $v;
	$GLOBALS['opts_autoload'][ $k ] = $a;
	return true;
}
function add_option( $k, $v, $x = '', $a = null ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; }
	$GLOBALS['opts'][ $k ]          = $v;
	$GLOBALS['opts_autoload'][ $k ] = $a;
	return true;
}
function delete_post_meta( $id, $key, $value = '' ) { unset( $GLOBALS['pmeta'][ (int) $id ][ $key ], $GLOBALS['mcache'][ (int) $id ][ $key ] ); return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ], $GLOBALS['opts_autoload'][ $k ] ); return true; }
function remove_accents( $s ) { return (string) $s; }

function get_post( $id ) { return $GLOBALS['posts'][ (int) $id ] ?? null; }
// This request's copy of a post's meta while `$GLOBALS['meta_cache']` is on (the second review, F), as WordPress keeps
// one: meta read once is read from the copy until the cache is told to drop it, and this request's own writes land in
// it. Another request's write is one to `$GLOBALS['pmeta']` alone, which the copy never sees. Off, as every check
// before runs, each read is the table's.
function get_post_meta( $id, $key = '', $single = false ) {
	if ( ! empty( $GLOBALS['meta_cache'] ) ) {
		if ( ! isset( $GLOBALS['mcache'][ (int) $id ] ) ) { $GLOBALS['mcache'][ (int) $id ] = $GLOBALS['pmeta'][ (int) $id ] ?? array(); }
		$rows = $GLOBALS['mcache'][ (int) $id ][ $key ] ?? array();
	} else {
		$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();
	}
	if ( $single ) { return $rows ? $rows[0] : ''; }
	return $rows;
}
function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = $value;
	if ( isset( $GLOBALS['mcache'][ (int) $id ] ) ) { $GLOBALS['mcache'][ (int) $id ][ $key ][] = $value; }
	return true;
}
function update_post_meta( $id, $key, $value ) {
	// A stamp the database does not keep (`meta_refused`): answered false, nothing stored.
	if ( in_array( $key, (array) ( $GLOBALS['meta_refused'] ?? array() ), true ) ) { return false; }
	if ( isset( $GLOBALS['mcache'][ (int) $id ] ) ) { $GLOBALS['mcache'][ (int) $id ][ $key ] = array( $value ); }
	// A stamp the database drops without saying (`meta_dropped`): answered true, this request's copy changed, the
	// table not.
	if ( in_array( $key, (array) ( $GLOBALS['meta_dropped'] ?? array() ), true ) ) { return true; }
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );
	return true;
}
function wp_insert_post( $a, $error = false ) {
	$post                          = new WP_Post();
	$post->ID                      = $GLOBALS['next_id']++;
	$post->post_type               = $a['post_type'] ?? 'post';
	$post->post_status             = $a['post_status'] ?? 'publish';
	$post->post_author             = (int) ( $a['post_author'] ?? 0 );
	$post->post_title              = $a['post_title'] ?? '';
	$post->post_date               = gmdate( 'Y-m-d H:i:s' );
	$GLOBALS['posts'][ $post->ID ] = $post;
	return $post->ID;
}

/** The slice of `$wpdb` the lock sweep touches: one LIKE over option names. */
class WPCPM_Test_Wpdb {
	public $options = 'wp_options';
	private $args = array();
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { $this->args = $args; return $sql; }
	public function get_col( $sql ) {
		// The pattern arrives escaped for LIKE, and every option name here is full of the
		// underscores `esc_like()` protects, so it is unescaped again before matching.
		$prefix = str_replace( array( '\\_', '\\%' ), array( '_', '%' ), rtrim( (string) ( $this->args[0] ?? '' ), '%' ) );
		$out    = array();
		foreach ( array_keys( $GLOBALS['opts'] ) as $name ) {
			if ( 0 === strpos( $name, $prefix ) ) { $out[] = $name; }
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new WPCPM_Test_Wpdb();

function get_userdata( $id ) { return $GLOBALS['users'][ (int) $id ] ?? false; }
function get_user_by( $by, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $by && strtolower( $user->user_email ) === strtolower( (string) $value ) ) { return $user; }
		if ( 'login' === $by && $user->user_login === (string) $value ) { return $user; }
	}
	return false;
}
function username_exists( $login ) { return false !== get_user_by( 'login', $login ); }
require_once __DIR__ . '/stubs/caps.php';
function get_user_meta( $id, $k = '', $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ( $single ? '' : array() ); }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }

/**
 * `wp_insert_user()`, with a way to die in the middle of a run.
 *
 * The throw is what a fatal between the record half and the account half looks like from
 * here: the handler does not return, so nothing after it runs and the lock it took is left
 * behind. That is the state the resume block then starts from.
 *
 * @param array $a User fields.
 * @return int|WP_Error
 */
function add_filter() { return true; }
function remove_filter() { return true; }
// The account's fields here are kept as they are handed over, so the slash is the identity
// (bin/test-insert-user.php holds the helper's slashed copy to core's, which unslashes it).
function wp_slash( $v ) { return $v; }
function wp_insert_user( $a ) {
	if ( $GLOBALS['insert_dies'] ) {
		$GLOBALS['insert_dies'] = false;
		// The options as they stood when the request died, and whether each autoloads: its lock is among them.
		$GLOBALS['opts_at_death'] = array( $GLOBALS['opts'], $GLOBALS['opts_autoload'] );
		throw new Exception( 'the request died before the account was made' );
	}
	if ( get_user_by( 'email', $a['user_email'] ?? '' ) ) {
		return new WP_Error( 'existing_user_email', 'That address already has an account.' );
	}
	$GLOBALS['journal'][] = 'user';
	$id                   = $GLOBALS['next_user']++;
	$user                 = new WP_User( $id, (string) ( $a['user_email'] ?? '' ), (string) ( $a['user_login'] ?? '' ) );
	$user->display_name   = (string) ( $a['display_name'] ?? '' );
	$GLOBALS['users'][ $id ] = $user;
	$GLOBALS['umeta'][ $id ] = array( 'role' => $a['role'] ?? '' );
	return $id;
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';

/* ---- the other pieces, stubbed to their contracts ----------------------- */

if ( ! class_exists( 'WPCPM_Mentors_Sync' ) ) {
	class WPCPM_Mentors_Sync {
		public static function is_record_id( $value ) {
			return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Application' ) ) {
	/** The public form, at its contract: the post type, the states and the meta keys. */
	class WPCPM_Institution_Application {
		const POST_TYPE          = 'wpcpm_inst_app';
		const STATE_NEW          = 'new';
		const STATE_HELD         = 'held';
		const STATE_SPAM         = 'spam';
		const STATE_INFO         = 'info';
		const STATE_APPROVED     = 'approved';
		const STATE_REJECTED     = 'rejected';
		const META_FIELDS        = '_wpcpm_app_fields';
		const META_SITE          = '_wpcpm_app_site';
		const META_STATE         = '_wpcpm_app_state';
		const META_REFERENCE     = '_wpcpm_app_reference';
		const META_COUNTRY       = '_wpcpm_app_country';
		const META_COUNTRY_NAME  = '_wpcpm_app_country_name';
		const META_MANAGER       = '_wpcpm_app_manager';
		const META_ASSIGNED      = '_wpcpm_app_assigned';
		const META_CONSENT       = '_wpcpm_app_consent';
		const META_SIGNALS       = '_wpcpm_app_signals';
		const META_EMAIL         = '_wpcpm_app_email';
		const META_VERIFIED      = '_wpcpm_app_verified';
		const META_RECORD        = '_wpcpm_app_record';
		const META_USER          = '_wpcpm_app_user';
		const META_EVENT         = '_wpcpm_app_event';

		/** The answers kept on the site, as the real one reads them: a list, or none. */
		public static function site_answers( $application_id ) {
			$answers = get_post_meta( (int) $application_id, self::META_SITE, true );
			return is_array( $answers ) ? $answers : array();
		}
	}
}

if ( ! class_exists( 'WPCPM_Institutions_Sync' ) ) {
	/** Only the field map. Checked against the fixture at the foot of this file. */
	class WPCPM_Institutions_Sync {
		public static function fields() {
			return array(
				'name'             => 'Name',
				'stage'            => 'Current Stage',
				'country'          => 'Country',
				'city'             => 'City',
				'website'          => 'Website',
				'contact_person'   => 'Contact Person',
				'contact_email'    => 'Contact Email',
				'confirmed_on'     => 'Confirmed on',
				'consent'          => 'Privacy Policy Compliance',
				'agr_status'       => 'Agreement Status',
				'agr_kind'         => 'Agreement Kind',
				'agr_accepted_on'  => 'Agreement Accepted On',
				'agr_signed_on'    => 'Agreement Signed On',
				'agr_accepted_by'  => 'Agreement Accepted By',
				'agr_document'     => 'Agreement Document',
				'agr_submitted_on' => 'Agreement Submitted On',
				'agr_template'     => 'Agreement Template Version',
			);
		}
	}
}

if ( ! class_exists( 'WPCPM_Settings' ) ) {
	/** The table the writes name and the stage a new record starts at. */
	class WPCPM_Settings {
		public static function get() {
			return array_merge(
				array(
					'institutions_table'    => 'tbl4V0FEbzRP7I2w2',
					'institution_new_stage' => 'First Contact Made',
				),
				isset( $GLOBALS['extra_settings'] ) ? $GLOBALS['extra_settings'] : array()
			);
		}
		public static function get_value( $key, $fallback = null ) {
			$settings = self::get();
			return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
		}
	}
}

if ( ! class_exists( 'WPCPM_Airtable' ) ) {
	/**
	 * The three calls approval makes, journaled so their order can be asserted.
	 *
	 * `create_records()` answers with a list of record IDs and `fetch_page()` with records
	 * and an offset, which is what the real client returns; the tests drive both through
	 * globals so a failed read and an empty answer can each be made to happen.
	 */
	class WPCPM_Airtable {
		public function __construct( $settings = null ) {}
		public function fetch_page( $table, array $args = array() ) {
			$GLOBALS['journal'][]  = 'search';
			$GLOBALS['searched'][] = array( $table, $args );
			if ( $GLOBALS['search_answer'] instanceof WP_Error ) { return $GLOBALS['search_answer']; }
			return array(
				'records' => (array) $GLOBALS['search_answer'],
				'offset'  => null,
			);
		}
		public function get_record( $table, $record_id ) {
			$GLOBALS['journal'][] = 'read';
			$GLOBALS['fetched'][] = array( $table, $record_id );
			if ( $GLOBALS['record_answer'] instanceof WP_Error ) { return $GLOBALS['record_answer']; }
			return array(
				'id'     => $record_id,
				'fields' => (array) $GLOBALS['record_answer'],
			);
		}
		public function create_records( $table, array $records ) {
			$GLOBALS['journal'][] = 'create';
			$GLOBALS['created'][] = array(
				'table'   => $table,
				'records' => $records,
			);
			if ( $GLOBALS['create_answer'] instanceof WP_Error ) { return $GLOBALS['create_answer']; }
			if ( is_array( $GLOBALS['create_answer'] ) ) { return $GLOBALS['create_answer']; }
			return array( $GLOBALS['create_answer'] );
		}
		public static function flatten( $value, $glue = ', ' ) {
			if ( is_array( $value ) ) {
				$parts = array();
				foreach ( $value as $item ) {
					$parts[] = is_array( $item ) && isset( $item['name'] ) ? (string) $item['name'] : (string) ( is_array( $item ) ? ( $item['id'] ?? '' ) : $item );
				}
				return implode( $glue, array_filter( $parts, 'strlen' ) );
			}
			return is_scalar( $value ) ? (string) $value : '';
		}
		public static function link_ids( $value ) {
			if ( ! is_array( $value ) ) { return array(); }
			$ids = array();
			foreach ( $value as $item ) {
				if ( is_string( $item ) && 0 === strpos( $item, 'rec' ) ) { $ids[] = $item; }
				elseif ( is_array( $item ) && ! empty( $item['id'] ) ) { $ids[] = (string) $item['id']; }
			}
			return $ids;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Agreement' ) ) {
	/**
	 * The gate's option, at its contract.
	 *
	 * `rebuild()` writes the same non-autoloaded option the real one writes and keeps the
	 * block it was handed, which is what the adoption block reads to prove that an
	 * institution the program already had does not have `Not started` written over it.
	 * `settled` is the Airtable half alone here: no agreement posts exist in this suite, so
	 * the site half would refuse everything and prove nothing.
	 */
	class WPCPM_Institution_Agreement {
		const OPT_PREFIX   = 'wpcpm_agreement_';
		const POST_TYPE       = 'wpcpm_agreement';
		const SUMMARY_NONE    = 'none';
		const STAGE_ORDER     = array( 'First Contact Made', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Call Scheduled', 'Agreement Sent', 'Confirmed', 'Student' );
		const TERMINAL_STAGES = array( 'Not Moving Forward', 'SPAM', 'Revisit Later' );
		const AIRTABLE_SETTLED = array( 'Accepted', 'On file' );
		const STAGE_CONFIRMED  = 'Confirmed';
		const RECORD_DOCUMENT  = 'agreement_document';
		/** The real one's rule: a status, trimmed, that settles an agreement. */
		public static function status_settles( $status ) {
			return is_scalar( $status ) && in_array( trim( (string) $status ), self::AIRTABLE_SETTLED, true );
		}
		/** The Drive link the institution's record keeps, at the real one's contract: trimmed, '' for none. */
		public static function record_document( $record_id ) {
			$kept = $GLOBALS['site_records'][ $record_id ] ?? array();
			return isset( $kept[ self::RECORD_DOCUMENT ] ) && is_scalar( $kept[ self::RECORD_DOCUMENT ] ) ? trim( (string) $kept[ self::RECORD_DOCUMENT ] ) : '';
		}
		public static function option_name( $record_id ) {
			return self::OPT_PREFIX . trim( (string) $record_id );
		}
		public static function option( $record_id ) {
			$row = get_option( self::option_name( $record_id ) );
			return is_array( $row ) ? $row : null;
		}
		public static function is_settled( $record_id ) {
			$row = self::option( $record_id );
			return null !== $row && true === $row['settled'];
		}
		public static function rebuild( $record_id, array $airtable ) {
			$GLOBALS['journal'][] = 'agreement';
			$GLOBALS['rebuilt'][] = array( $record_id, $airtable );
			// What a check makes happen meanwhile: another press's member arriving between the search and the account.
			if ( isset( $GLOBALS['on_rebuild'] ) && is_callable( $GLOBALS['on_rebuild'] ) ) {
				( $GLOBALS['on_rebuild'] )();
			}
			$option               = array(
				'v'               => 1,
				'settled'         => false,
				'site_state'      => '',
				'airtable_status' => (string) ( $airtable['status'] ?? '' ),
				'updated'         => time(),
			);
			update_option( self::option_name( $record_id ), $option, false );
			return $option;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Record' ) ) {
	/**
	 * The institution's record on the site, at its contract.
	 *
	 * `fill_empty()` journals the call, keeps the arguments it was given in `site_filled`, and
	 * does what the real one promises: nothing for answers that are all blank, otherwise one
	 * post per institution whose answers are the first ones given, a later call filling only the
	 * keys still empty, and `true` only when it changed something. `get()` answers with what the
	 * record holds, an empty list for an institution with none, and counts its asks in
	 * `site_read`. A write WordPress refuses is `site_fails`: the call is journaled and false is
	 * answered, and nothing is kept. The real class's behavior is `bin/test-institution-record.php`'s;
	 * here it is what lets "leaves no record" mean something.
	 */
	class WPCPM_Institution_Record {
		const POST_TYPE = 'wpcpm_inst_record';
		public static function get( $record_id ) {
			++$GLOBALS['site_read'];
			return $GLOBALS['site_records'][ $record_id ] ?? array();
		}
		/** Keeps what it is given over what the record holds, and says whether the record changed. */
		public static function set( $record_id, array $answers ) {
			$held                                  = $GLOBALS['site_records'][ $record_id ] ?? array();
			$kept                                  = array_merge( $held, $answers );
			if ( $kept === $held ) {
				return false;
			}
			$GLOBALS['site_records'][ $record_id ] = $kept;
			return true;
		}
		public static function fill_empty( $record_id, array $answers ) {
			$GLOBALS['journal'][]     = 'site';
			$GLOBALS['site_filled'][] = array( $record_id, $answers );
			if ( $GLOBALS['site_fails'] ) {
				return false;
			}
			$kept                     = array_filter(
				$answers,
				static function ( $value ) {
					return '' !== trim( is_array( $value ) ? implode( '', $value ) : (string) $value );
				}
			);
			if ( empty( $kept ) ) {
				return false;
			}
			if ( ! isset( $GLOBALS['site_records'][ $record_id ] ) ) {
				wp_insert_post(
					array(
						'post_type'   => self::POST_TYPE,
						'post_status' => 'private',
						'post_title'  => $record_id,
					)
				);
				$GLOBALS['site_records'][ $record_id ] = array();
			}
			$before                                = $GLOBALS['site_records'][ $record_id ];
			$GLOBALS['site_records'][ $record_id ] = $before + $kept;
			return $GLOBALS['site_records'][ $record_id ] !== $before;
		}
	}
}

if ( ! class_exists( 'WPCPM_Institution_Members' ) ) {
	/**
	 * The membership stamp, at its contract, refusals included.
	 *
	 * It refuses a record the index does not hold, exactly as the real one does, which is
	 * what makes "the index row before the account" an assertion rather than a hope. It also
	 * keeps the live membership it writes, because the approval reads two of its refusals as
	 * answers: an account already attached to this institution is a half already done, and
	 * one attached to another is a person's problem and not a step to repeat.
	 */
	class WPCPM_Institution_Members {
		const HOW_PROVISIONED = 'provisioned';
		const HOW_APPROVED    = 'approved';
		const HOW_MANAGER     = 'manager';
		const HOW_INVITED     = 'invited';
		const HOW_LEGACY      = 'legacy';
		/** The accounts that act for the institution now: the live memberships kept below, of accounts that exist. */
		public static function members_of( $record_id ) {
			$out = array();
			foreach ( $GLOBALS['members'] as $user_id => $held ) {
				if ( 0 === strcmp( (string) $held, trim( (string) $record_id ) ) && get_userdata( $user_id ) ) {
					$out[] = get_userdata( $user_id );
				}
			}
			return $out;
		}
		/** The school an account acts for now, from the live memberships kept below; '' for none. */
		public static function institution_of( $user = null ) {
			$id = $user instanceof WP_User ? (int) $user->ID : (int) $user;
			return isset( $GLOBALS['members'][ $id ] ) ? (string) $GLOBALS['members'][ $id ] : '';
		}
		/** The accounts whose membership of the institution has ended, as a check seeds them. */
		public static function former_members_of( $record_id ) {
			return $GLOBALS['former'][ trim( (string) $record_id ) ] ?? array();
		}
		public static function attach( $user_id, $record_id, $how, $actor_id, $invite_id = 0 ) {
			if ( ! WPCPM_Institutions_Index::has( $record_id ) ) {
				return new WP_Error( 'wpcpm_member_not_indexed', 'That institution is not in the pipeline index yet.' );
			}
			if ( ! get_userdata( $user_id ) ) {
				return new WP_Error( 'wpcpm_member_no_account', 'There is no account with that ID.' );
			}
			// A membership that will not land, for as many calls as the test asked for. Any
			// of this method's refusals looks the same from the approval's side; a sync that
			// rewrote the index between the row insert and this call is the plausible one,
			// and what matters is what the next press does about it.
			if ( $GLOBALS['attach_fails'] > 0 ) {
				--$GLOBALS['attach_fails'];
				return new WP_Error( 'wpcpm_member_not_indexed', 'That institution is not in the pipeline index yet.' );
			}
			$live = isset( $GLOBALS['members'][ (int) $user_id ] ) ? $GLOBALS['members'][ (int) $user_id ] : '';
			if ( '' !== $live ) {
				return 0 === strcmp( $live, (string) $record_id )
					? new WP_Error( 'wpcpm_member_already', 'That account is already a member of this institution.' )
					: new WP_Error( 'wpcpm_member_elsewhere', 'That account already acts for another institution.' );
			}
			$GLOBALS['members'][ (int) $user_id ] = (string) $record_id;
			$GLOBALS['journal'][]                 = 'attach';
			$GLOBALS['attached'][]                = array(
				'user'   => (int) $user_id,
				'record' => (string) $record_id,
				'how'    => (string) $how,
				'actor'  => (int) $actor_id,
			);
			return true;
		}
	}
}

if ( ! class_exists( 'WPCPM_Mail' ) ) {
	/**
	 * The invitation queue, counted, and idempotent the way the real one is.
	 *
	 * `queue_invites()` drops an account already waiting in the queue and one already stamped
	 * invited, so the invitation is what remembers that it was sent and the approval may ask
	 * again on every press. Both halves of that test are here, because "one invitation" on a
	 * resume is an assertion about this behavior and not about the caller counting presses.
	 * `welcome_email()`'s wording is `bin/test-mail.php`'s.
	 */
	class WPCPM_Mail {
		public static function queue_invites( array $user_ids ) {
			$fresh = array();
			foreach ( array_values( array_unique( array_map( 'intval', $user_ids ) ) ) as $id ) {
				if ( in_array( $id, $GLOBALS['mail_queue'], true ) || get_user_meta( $id, 'wpcpm_inst_invited', true ) ) {
					continue;
				}
				$GLOBALS['mail_queue'][] = $id;
				$fresh[]                 = $id;
			}
			if ( empty( $fresh ) ) {
				return 0;
			}
			$GLOBALS['journal'][] = 'invite';
			$GLOBALS['invited'][] = $fresh;
			return count( $fresh );
		}
	}
}

if ( ! class_exists( 'WPCPM_Manager_Booking' ) ) {
	/** The booking link `contact_for()` reads with the account (1.123.84): nobody here has one. */
	class WPCPM_Manager_Booking {
		public static function url_for( $user_id ) { return ''; }
	}
}

if ( ! class_exists( 'WPCPM_Institution_Audit' ) ) {
	/** The log, at its contract: it refuses the four rows the real one refuses. */
	class WPCPM_Institution_Audit {
		const EVIDENCE_INDEX = 'index';
		const EVIDENCE_CACHE = 'cache';
		const EVIDENCE_LIVE  = 'live';
		const GROUND_MANAGER = 'manager';
		const GROUND_MEMBER  = 'member';
		const GROUND_SYSTEM  = 'system';
		public static function grounds() {
			return array( self::GROUND_MANAGER, self::GROUND_MEMBER, self::GROUND_SYSTEM );
		}
		public static function evidence_levels() {
			return array( self::EVIDENCE_INDEX, self::EVIDENCE_CACHE, self::EVIDENCE_LIVE );
		}
		public static function record( array $entry ) {
			if ( '' === sanitize_key( (string) ( $entry['kind'] ?? '' ) )
				|| ! WPCPM_Mentors_Sync::is_record_id( (string) ( $entry['institution'] ?? '' ) )
				|| ! in_array( (string) ( $entry['ground'] ?? '' ), self::grounds(), true )
				|| ! in_array( (string) ( $entry['evidence'] ?? '' ), self::evidence_levels(), true ) ) {
				return new WP_Error( 'wpcpm_audit', 'refused' );
			}
			$GLOBALS['journal'][] = 'audit';
			$GLOBALS['audit'][]   = $entry;
			return 900 + count( $GLOBALS['audit'] );
		}
	}
}

/** The lock the index is written under (release 2): free, unless a check holds it for good. */
$GLOBALS['index_lock_held'] = false;
if ( ! function_exists( 'wp_cache_delete' ) ) {
	/** The one cache here is this request's copy of a post's meta (`meta_cache`), which this drops. */
	function wp_cache_delete( $key, $group = '' ) {
		if ( 'post_meta' === $group ) { unset( $GLOBALS['mcache'][ (int) $key ] ); }
		return true;
	}
}
// The two lists WordPress asks before an option's own copy, which this suite keeps none of: the drop of an option reads them.
function wp_cache_get( $key, $group = '' ) { return false; }
function wp_cache_set( $key, $value, $group = '' ) { return true; }
/**
 * The index's lock as before; every other lock is a row holding the time it runs to, as the real class writes it:
 * taken while no row stands or its time has passed, given back only by the token that took it.
 */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		if ( WPCPM_Institutions_Index::OPT_LOCK === $name ) { return $GLOBALS['index_lock_held'] ? '' : 'token'; }
		// What another request did between this one's first read and its lock (`before_lock`), run once.
		if ( isset( $GLOBALS['before_lock'] ) ) { $then = $GLOBALS['before_lock']; unset( $GLOBALS['before_lock'] ); $then(); }
		$now = time();
		if ( isset( $GLOBALS['opts'][ $name ] ) && (int) $GLOBALS['opts'][ $name ] > $now ) { return ''; }
		$GLOBALS['opts'][ $name ]          = (string) ( $now + max( 1, (int) $ttl ) );
		$GLOBALS['opts_autoload'][ $name ] = false;
		return $GLOBALS['opts'][ $name ];
	}
	public static function release( $name, $token ) {
		if ( WPCPM_Institutions_Index::OPT_LOCK !== $name && isset( $GLOBALS['opts'][ $name ] ) && (string) $GLOBALS['opts'][ $name ] === (string) $token ) {
			unset( $GLOBALS['opts'][ $name ], $GLOBALS['opts_autoload'][ $name ] );
		}
		return true;
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-areas.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-spoken-languages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-approval.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * A well-formed Airtable record ID from a readable stem.
 *
 * @param string $stem Up to 14 characters.
 * @return string
 */
function rid( $stem ) {
	return 'rec' . str_pad( substr( $stem, 0, 14 ), 14, '0' );
}

$institution = rid( 'INST' );
$country     = rid( 'COUNTRY' );
$other       = rid( 'OTHER' );

/**
 * Forget every option, post, account and journal entry, and seed the countries map.
 *
 * The country is seeded on every reset because approval re-reads it: a block that meant to
 * test something else must not pass or fail on a country that a previous block left behind.
 */
function reset_world() {
	$GLOBALS['opts']          = array();
	$GLOBALS['opts_autoload'] = array();
	$GLOBALS['posts']         = array();
	$GLOBALS['pmeta']         = array();
	$GLOBALS['users']         = array();
	$GLOBALS['umeta']         = array();
	$GLOBALS['journal']       = array();
	$GLOBALS['audit']         = array();
	$GLOBALS['created']       = array();
	$GLOBALS['searched']      = array();
	$GLOBALS['fetched']       = array();
	$GLOBALS['attached']      = array();
	$GLOBALS['invited']       = array();
	$GLOBALS['rebuilt']       = array();
	$GLOBALS['members']       = array();
	$GLOBALS['former']        = array();
	$GLOBALS['mail_queue']    = array();
	$GLOBALS['site_filled']   = array();
	$GLOBALS['site_records']  = array();
	$GLOBALS['site_fails']    = false;
	$GLOBALS['site_read']     = 0;
	$GLOBALS['search_answer'] = array();
	$GLOBALS['create_answer'] = null;
	$GLOBALS['record_answer'] = null;
	$GLOBALS['insert_dies']   = false;
	$GLOBALS['opts_at_death'] = array( array(), array() );
	$GLOBALS['meta_cache']    = false;
	$GLOBALS['mcache']        = array();
	$GLOBALS['meta_dropped']  = array();
	$GLOBALS['attach_fails']  = 0;
	$GLOBALS['manager_can']   = true;
	$GLOBALS['next_id']       = 300;
	$GLOBALS['next_user']     = 40;

	update_option(
		WPCPM_Countries::OPT_NAME,
		array(
			'v'    => WPCPM_Countries::VERSION,
			'read' => time(),
			'rows' => array(
				$GLOBALS['country_id'] => array(
					'name'     => 'Poland',
					'manager'  => '',
					'email'    => 'pm@example.org',
					'calendly' => 'https://calendly.com/pm',
				),
			),
		),
		false
	);
}

/**
 * The thirteen answers as the form stores them, with three it never stores.
 *
 * `Country`, `Current Stage` and `Privacy Policy Compliance` are server-held and the real
 * `_wpcpm_app_fields` never contains them. They are here to prove the merge direction: under
 * `+` these three would be what reached Airtable.
 *
 * @return array
 */
function seeded_answers() {
	return array(
		'Name'                                                        => 'Universidad Example',
		'City'                                                        => 'Krakow',
		'Website'                                                     => 'example.edu',
		'Contact Person'                                              => 'Ada Example',
		'Contact Email'                                               => 'contact@example.edu',
		'Department'                                                  => 'Computer Science',
		'How do your internships or practices typically work?'        => array( ' Based on required hours (e.g. 150 hours)' ),
		'Comments'                                                    => '',
		'Estimated number of students who may be interested'          => 25,
		'Why are you interested in offering WordPress Credits to your students?' => 'Our students want real contributions.',
		'Anything else you’d like us to know?'                        => '',
		'Country'                                                     => 'not-a-record',
		'Current Stage'                                               => 'Confirmed',
		'Privacy Policy Compliance'                                   => 'yes',
	);
}

/**
 * Stand up one application post in the state a manager finds it in.
 *
 * @param string $state   One of the application states.
 * @param array  $meta    Extra meta rows, keyed by meta key.
 * @param array  $answers The stored answers; the seeded thirteen when empty.
 * @return int The post ID.
 */
function seed_application( $state = 'new', array $meta = array(), array $answers = array() ) {
	$id = wp_insert_post(
		array(
			'post_type'   => WPCPM_Institution_Application::POST_TYPE,
			'post_status' => 'private',
			'post_author' => 0,
			'post_title'  => 'Universidad Example',
		)
	);

	update_post_meta( $id, WPCPM_Institution_Application::META_FIELDS, $answers ? $answers : seeded_answers() );
	update_post_meta( $id, WPCPM_Institution_Application::META_STATE, $state );
	update_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY, $GLOBALS['country_id'] );
	update_post_meta( $id, WPCPM_Institution_Application::META_COUNTRY_NAME, 'Poland' );
	update_post_meta( $id, WPCPM_Institution_Application::META_VERIFIED, time() );
	update_post_meta( $id, WPCPM_Institution_Application::META_REFERENCE, 'APP-2026-0007' );

	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}

	return $id;
}

/**
 * An application whose record and account halves both landed on an earlier press.
 *
 * What a run that died after `wp_insert_user()` leaves behind: the record stamped, its index
 * row in place, the account made and named on the application. What it deliberately does not
 * do is attach or invite, because that is the part each block below says for itself.
 *
 * @param string $record The institution the earlier press settled on.
 * @return array `array( $application_id, $user_id )`.
 */
function seed_stamped_account( $record ) {
	$application_id = seed_application(
		'new',
		array(
			WPCPM_Institution_Application::META_RECORD => $record,
		)
	);
	$user_id        = wp_insert_user(
		array(
			'user_login' => 'contact',
			'user_email' => 'contact@example.edu',
			'role'       => WPCPM_Roles::ROLE_INSTITUTION,
		)
	);

	update_post_meta( $application_id, WPCPM_Institution_Application::META_USER, $user_id );
	WPCPM_Institutions_Index::insert(
		array_merge(
			WPCPM_Institutions_Index::empty_row(),
			array(
				'record_id' => $record,
				'name'      => 'Universidad Example',
			)
		)
	);

	return array( $application_id, (int) $user_id );
}

/**
 * Say that an earlier press adopted this record, the way the handler says it.
 *
 * The event list is how a second press learns whether the record was created or joined, and
 * the stamp alone does not say. Written here as `event()` writes it, through the same
 * constant, so a renamed event is a failure here rather than a resume that quietly rebuilds
 * an adopted institution's row out of the application.
 *
 * @param int    $application_id The application post.
 * @param string $record         The record that was adopted.
 */
function adopted_on_an_earlier_press( $application_id, $record ) {
	add_post_meta(
		$application_id,
		WPCPM_Institution_Application::META_EVENT,
		array(
			'event' => WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED,
			'at'    => time() - 120,
			'actor' => 7,
			'note'  => $record,
		)
	);
}

/** The application's stored answers reach `seed_application()` through this. */
$GLOBALS['country_id'] = $country;

/**
 * The cells an adopted record answers with: an institution the program already works with, whose contact
 * address is the application's in another case, so an approval with no member on the site joins it.
 *
 * @return array
 */
function adopted_cells() {
	return array(
		'Name'                      => 'Universidad Example ',
		'Current Stage'             => 'Confirmed',
		'Country'                   => array( $GLOBALS['country_id'] ),
		'City'                      => 'Krakow',
		'Website'                   => 'https://example.edu',
		'Contact Person'            => 'Someone Else',
		'Contact Email'             => 'Contact@Example.edu',
		'Confirmed on'              => '2024-05-06',
		'Privacy Policy Compliance' => true,
		'Agreement Status'          => 'On file',
		'Agreement Kind'            => 'Legacy',
		'Agreement Accepted On'     => '2024-05-07',
		'Agreement Document'        => 'https://drive.google.com/file/d/abc/view',
	);
}

echo "\n-- the happy path: a record, a row, an option, an account, an invitation --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application();
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'approve() answers with the record, the account and how it got there', is_array( $result ) ? array_keys( $result ) : $result, array( 'record', 'user_id', 'adopted' ) );
ck( 'the record is the one Airtable made', $result['record'], $institution );
ck( 'nothing was adopted', $result['adopted'], false );
ck( 'one account was made', count( $GLOBALS['users'] ), 1 );
ck( 'and it is the one that came back', $result['user_id'], 40 );

$sent = $GLOBALS['created'][0]['records'][0]['fields'];

ck( 'one record was created', count( $GLOBALS['created'] ), 1 );
ck( 'in the Institutions table', $GLOBALS['created'][0]['table'], 'tbl4V0FEbzRP7I2w2' );
ck( 'Country is the link array and not the applicant string', $sent['Country'], array( $country ) );
ck( 'Current Stage is the settings one and not the applicant string', $sent['Current Stage'], 'First Contact Made' );
ck( 'Privacy Policy Compliance is a PHP boolean and not "yes"', $sent['Privacy Policy Compliance'], true );
ck( 'Agreement Status starts at Not started', $sent['Agreement Status'], 'Not started' );
ck( 'the applicant answers are carried over whole', array( $sent['Name'], $sent['City'], $sent['Department'] ), array( 'Universidad Example', 'Krakow', 'Computer Science' ) );
ck( 'the multi-select keeps the leading space of the first choice', $sent['How do your internships or practices typically work?'], array( ' Based on required hours (e.g. 150 hours)' ) );

ck( 'the record is stamped on the application', get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), $institution );
ck( 'the account is stamped on the application', (int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ), 40 );
ck( 'the application is approved afterwards', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'approved' );

$row = WPCPM_Institutions_Index::row( $institution );

ck( 'the pipeline index holds the institution', is_array( $row ), true );
ck( 'with the name, city and stage the record was created at', array( $row['name'], $row['city'], $row['stage'] ), array( 'Universidad Example', 'Krakow', 'First Contact Made' ) );
ck( 'the country and its name', array( $row['country'], $row['country_name'] ), array( $country, 'Poland' ) );
ck( 'the contact address, lower-cased the way the sync stores it', $row['contact_email'], 'contact@example.edu' );
ck( 'consent recorded true, because the form refuses without it', $row['consent'], true );
ck( 'and the row says the agreement has not started', $row['agreement']['status'], 'Not started' );

ck( 'the agreement option was rebuilt once', count( $GLOBALS['rebuilt'] ), 1 );
ck( 'from an empty block at Not started', $GLOBALS['rebuilt'][0][1], array(
	'status'           => 'Not started',
	'kind'             => '',
	'accepted_on'      => '',
	'signed_on'        => '',
	'accepted_by'      => '',
	'document'         => '',
	'submitted_on'     => '',
	'template_version' => '',
) );
ck( 'the option exists and is locked, which is what a new institution sees', WPCPM_Institution_Agreement::is_settled( $institution ), false );

ck( 'the account was attached as approved, by the manager', $GLOBALS['attached'], array(
	array(
		'user'   => 40,
		'record' => $institution,
		'how'    => 'approved',
		'actor'  => 7,
	),
) );
ck( 'one invitation was queued, for that account', $GLOBALS['invited'], array( array( 40 ) ) );

ck( 'the halves happen in the one order', $GLOBALS['journal'], array( 'search', 'create', 'agreement', 'user', 'attach', 'invite', 'audit' ) );
ck( 'one audit row, naming the manager ground and the live read', array( count( $GLOBALS['audit'] ), $GLOBALS['audit'][0]['ground'], $GLOBALS['audit'][0]['evidence'] ), array( 1, 'manager', 'live' ) );
ck( 'the row is about the institution and names the actor', array( $GLOBALS['audit'][0]['institution'], $GLOBALS['audit'][0]['actor'] ), array( $institution, 7 ) );
ck( 'the lock is released', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

$events = array();
foreach ( get_post_meta( $app, WPCPM_Institution_Application::META_EVENT, false ) as $event ) {
	$events[] = $event['event'];
}
ck( 'the application says what was done to it', $events, array( 'record created', 'account created', 'approved' ) );

echo "\n-- the index's lock held for good: the approval still has its row --\n";

reset_world();
$GLOBALS['create_answer']   = $institution;
$GLOBALS['index_lock_held'] = true;
$app                        = seed_application();
$log_file                   = tempnam( sys_get_temp_dir(), 'wpcpm-approval-log-' );
$was_log                    = ini_set( 'error_log', $log_file );
$result                     = WPCPM_Institution_Approval::approve( $app, 7 );
ini_set( 'error_log', (string) $was_log );
$logged                     = (string) file_get_contents( $log_file );
unlink( $log_file );
$GLOBALS['index_lock_held'] = false;
ck( 'approval_keeps_its_row_with_the_index_lock_held: approved as before, the row written without the lock, and the record ID logged', array( is_array( $result ) ? $result['record'] : $result, WPCPM_Institutions_Index::row( $institution )['name'] ?? null, false !== strpos( $logged, $institution ) ), array( $institution, 'Universidad Example', true ) );

echo "\n-- the duplicate search: the formula, and what a hit does --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application();
WPCPM_Institution_Approval::approve( $app, 7 );

$formula = $GLOBALS['searched'][0][1]['formula'];

ck( 'the search compares the trimmed lower-cased name and the lower-cased address', $formula, "OR( TRIM(LOWER({Name})) = 'universidad example', LOWER({Contact Email}) = 'contact@example.edu' )" );
ck( 'and asks for the columns an index row is made of, and no prose', $GLOBALS['searched'][0][1]['fields'], array_values( WPCPM_Institutions_Sync::fields() ) );

reset_world();
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$app    = seed_application();
$result = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a hit adopts the record the program already has', $result['record'], $other );
ck( 'and says so', $result['adopted'], true );
ck( 'nothing was created', count( $GLOBALS['created'] ), 0 );
ck( 'the record is stamped all the same', get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), $other );

$row = WPCPM_Institutions_Index::row( $other );

ck( 'the index row is read off the record, not off the application', array( $row['stage'], $row['contact_person'] ), array( 'Confirmed', 'Someone Else' ) );
ck( 'the name keeps the trailing space the base holds', $row['name'], 'Universidad Example ' );
ck( 'the confirmed date comes across as a date', $row['confirmed_on'], '2024-05-06' );
ck( 'the agreement block is the base\'s and not Not started', $GLOBALS['rebuilt'][0][1]['status'], 'On file' );
ck( 'the Drive link never enters the index row', array_key_exists( 'document', $row['agreement'] ), false );
ck( 'the row says a document exists', $row['agreement']['has_document'], true );
ck( 'the account still attaches to the adopted record', $GLOBALS['attached'][0]['record'], $other );
ck( 'the audit row calls it an adoption', false !== strpos( $GLOBALS['audit'][0]['message'], 'already had' ), true );

reset_world();
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$app = seed_application();
WPCPM_Institutions_Index::write(
	array(
		$other => array_merge(
			WPCPM_Institutions_Index::empty_row(),
			array(
				'record_id' => $other,
				'name'      => 'Universidad Example ',
				'stage'     => 'Confirmed',
			)
		),
	),
	time() - 100
);
WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an adopted record already in the index keeps the sync\'s row', WPCPM_Institutions_Index::row( $other )['contact_person'], '' );

echo "\n-- the run that died between the halves, finished by pressing Approve again --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['insert_dies']   = true;
$app                      = seed_application();
$died                     = '';

try {
	WPCPM_Institution_Approval::approve( $app, 7 );
} catch ( Exception $e ) {
	$died = $e->getMessage();
}

ck( 'the run died where the account is made', $died, 'the request died before the account was made' );
// The second review of 28 Dec 2026 (F): the lock as it stood while the approval ran, read where the request died.
ck( 'F: while the approval ran its lock stood, running to LOCK_TIMEOUT seconds from when it was taken (within 2 s), in a row that never autoloads',
	array( abs( (int) ( $GLOBALS['opts_at_death'][0][ WPCPM_Institution_Approval::lock_name( $app ) ] ?? 0 ) - time() - WPCPM_Institution_Approval::LOCK_TIMEOUT ) <= 2, $GLOBALS['opts_at_death'][1][ WPCPM_Institution_Approval::lock_name( $app ) ] ?? null ),
	array( true, false ) );
ck( 'the record half had already landed and is stamped', get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), $institution );
ck( 'the index row had already landed', WPCPM_Institutions_Index::has( $institution ), true );
ck( 'no account exists', count( $GLOBALS['users'] ), 0 );
ck( 'the application is still undecided', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'new' );
// The second review of 28 Dec 2026 (A): what is done under the lock runs inside try and the lock is let go in finally,
// as the lock's own contract asks, so a press that threw does not make the next one wait out the minute.
ck( 'A: an exception gives the lock back, so no row is left for the next press to wait on', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );
ck( 'and the queue can see the approval is half done', WPCPM_Institution_Approval::is_half_done( $app ), true );

// A request that ended without reaching its finally (a fatal error, a killed process) is the one that leaves its row.
// Seeded by hand, as the lock writes it: the time it runs to, in a row that never autoloads.
$GLOBALS['opts'][ WPCPM_Institution_Approval::lock_name( $app ) ]          = (string) ( time() + WPCPM_Institution_Approval::LOCK_TIMEOUT );
$GLOBALS['opts_autoload'][ WPCPM_Institution_Approval::lock_name( $app ) ] = false;

$second = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a second press inside the minute is refused rather than served twice', is_wp_error( $second ) ? $second->get_error_code() : $second, 'wpcpm_app_busy' );
ck( 'and the dead request\'s lock is left where it is', false !== get_option( WPCPM_Institution_Approval::lock_name( $app ) ), true );

// What waiting out `LOCK_TIMEOUT` looks like from here: the row a dead request left is
// aged rather than deleted, so the stale clear is what lets the next press through.
$GLOBALS['opts'][ WPCPM_Institution_Approval::lock_name( $app ) ] = time() - ( WPCPM_Institution_Approval::LOCK_TIMEOUT + 1 );

$GLOBALS['journal'] = array();
$result             = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the second press finishes the job', is_array( $result ), true );
ck( 'one Airtable record', count( $GLOBALS['created'] ), 1 );
ck( 'one index row', count( WPCPM_Institutions_Index::rows() ), 1 );
ck( 'one account', count( $GLOBALS['users'] ), 1 );
ck( 'one membership', count( $GLOBALS['attached'] ), 1 );
ck( 'one agreement option, written on the first press and not again', count( $GLOBALS['rebuilt'] ), 1 );
ck( 'one invitation', $GLOBALS['invited'], array( array( 40 ) ) );
ck( 'the record it answers with is the one already stamped', $result['record'], $institution );
ck( 'the halves already done are skipped whole, down to the option', $GLOBALS['journal'], array( 'user', 'attach', 'invite', 'audit' ) );
ck( 'the application is approved', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'approved' );
ck( 'and the lock is released', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );
ck( 'the approval is no longer half done', WPCPM_Institution_Approval::is_half_done( $app ), false );

echo "\n-- a run that died after the whole account half, finished the same way --\n";

reset_world();
list( $app, $user ) = seed_stamped_account( $institution );

// Everything the account half does, done: the account, its membership and its invitation.
// The press that follows asks all three again, because two of them are not the
// application's to stamp, and each has to answer that it is already done.
WPCPM_Institution_Members::attach( $user, $institution, WPCPM_Institution_Members::HOW_APPROVED, 7 );
WPCPM_Mail::queue_invites( array( $user ) );

$GLOBALS['journal']  = array();
$GLOBALS['attached'] = array();
$GLOBALS['invited']  = array();
$result              = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the account this approval made is not the conflict the email test refuses', is_array( $result ), true );
ck( 'it is the account the application already names', is_array( $result ) ? $result['user_id'] : $result, (int) $user );
ck( 'no second account, no second invitation', array( count( $GLOBALS['users'] ), count( $GLOBALS['invited'] ) ), array( 1, 0 ) );
ck( 'the membership it already holds is not written a second time', count( $GLOBALS['attached'] ), 0 );
ck( '"already a member of this institution" is an answer and not a refusal', is_wp_error( $result ), false );
ck( 'and nothing was created in Airtable', count( $GLOBALS['created'] ), 0 );

// The narrow reading of that answer: only the account's own institution counts as done. An
// account a manager has since moved elsewhere is a thing a person has to look at, and the
// approval must stop rather than credit this institution with a membership it has not got.
reset_world();
list( $app, $user ) = seed_stamped_account( $institution );
$GLOBALS['members'][ (int) $user ] = $other;

$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an account that now acts for another institution refuses the approval', is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_member_elsewhere' );
ck( 'no invitation goes out on the back of it', count( $GLOBALS['invited'] ), 0 );
ck( 'the application is left undecided for a person to look at', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'new' );
ck( 'and the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

echo "\n-- a membership that would not attach, made on the next press --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['attach_fails']  = 1;
$app                      = seed_application();
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an attachment that failed refuses the whole approval', is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_member_not_indexed' );
ck( 'the record half had landed and is stamped', get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), $institution );
ck( 'so had the account, which is left standing rather than deleted', array( count( $GLOBALS['users'] ), (int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ) ), array( 1, 40 ) );
ck( 'no membership and no invitation', array( count( $GLOBALS['attached'] ), count( $GLOBALS['invited'] ) ), array( 0, 0 ) );
ck( 'the application is still undecided', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'new' );

// The half-done banner is what tells a manager to press again, and this is the state it
// would have missed: an account exists, so "no account yet" would read as finished while the
// institution's only account belongs to nobody and can see nothing.
ck( 'and the queue can still see the approval is half done', WPCPM_Institution_Approval::is_half_done( $app ), true );
ck( 'the lock is given back, so the next press is not made to wait', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

$GLOBALS['journal'] = array();
$result             = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the second press finishes the account half', is_array( $result ), true );
ck( 'one Airtable record', count( $GLOBALS['created'] ), 1 );
ck( 'one index row', count( WPCPM_Institutions_Index::rows() ), 1 );
ck( 'one account, the one the first press made', array( count( $GLOBALS['users'] ), is_array( $result ) ? $result['user_id'] : $result ), array( 1, 40 ) );
ck( 'one membership, for that account and this institution', $GLOBALS['attached'], array(
	array(
		'user'   => 40,
		'record' => $institution,
		'how'    => 'approved',
		'actor'  => 7,
	),
) );
ck( 'one invitation', $GLOBALS['invited'], array( array( 40 ) ) );
ck( 'only the halves that were missing were done', $GLOBALS['journal'], array( 'attach', 'invite', 'audit' ) );
ck( 'the application is approved', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'approved' );
ck( 'the account it answers with is the one already stamped', (int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ), 40 );
ck( 'and the approval is no longer half done', WPCPM_Institution_Approval::is_half_done( $app ), false );

echo "\n-- an adopted record whose row and option never landed --\n";

reset_world();
$app = seed_application(
	'new',
	array(
		WPCPM_Institution_Application::META_RECORD => $other,
	)
);
adopted_on_an_earlier_press( $app, $other );
$GLOBALS['record_answer'] = adopted_cells();
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the record it already adopted is the one it finishes', $result['record'], $other );
ck( 'and it is still an adoption on this press', $result['adopted'], true );
ck( 'nothing is searched for and nothing is created', array( count( $GLOBALS['searched'] ), count( $GLOBALS['created'] ) ), array( 0, 0 ) );

// The one live read this handler makes: the search that adopted the record ran on a press
// whose answer is gone, and describing the institution from the application instead would
// write an applicant's stage over a Confirmed institution and lock out the members it has.
ck( 'it reads the adopted record itself, from the Institutions table', $GLOBALS['fetched'], array( array( 'tbl4V0FEbzRP7I2w2', $other ) ) );

$row = WPCPM_Institutions_Index::row( $other );

ck( 'the row it writes is the record\'s and not the application\'s', array( $row['stage'], $row['contact_person'] ), array( 'Confirmed', 'Someone Else' ) );
ck( 'down to the trailing space the base holds', $row['name'], 'Universidad Example ' );
ck( 'the agreement option is the base\'s and not Not started', $GLOBALS['rebuilt'][0][1]['status'], 'On file' );
ck( 'the account attaches to the adopted record', $GLOBALS['attached'][0]['record'], $other );
ck( 'and the halves left over happen in the one order', $GLOBALS['journal'], array( 'read', 'agreement', 'user', 'attach', 'invite', 'audit' ) );

reset_world();
$app = seed_application(
	'new',
	array(
		WPCPM_Institution_Application::META_RECORD => $other,
	)
);
adopted_on_an_earlier_press( $app, $other );
$GLOBALS['record_answer'] = new WP_Error( 'wpcpm_airtable_http', 'the base did not answer' );
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a live read that failed refuses the approval', is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_app_airtable' );
ck( 'rather than describing the institution from what the applicant typed', count( WPCPM_Institutions_Index::rows() ), 0 );
ck( 'no agreement option is written over the one the record may have', count( $GLOBALS['rebuilt'] ), 0 );
ck( 'and no account is opened on the back of it', count( $GLOBALS['users'] ), 0 );
ck( 'the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

reset_world();
$app = seed_application(
	'new',
	array(
		WPCPM_Institution_Application::META_RECORD => $other,
	)
);
adopted_on_an_earlier_press( $app, $other );
WPCPM_Institutions_Index::insert(
	array_merge(
		WPCPM_Institutions_Index::empty_row(),
		array(
			'record_id'     => $other,
			'name'          => 'Universidad Example ',
			'stage'         => 'Confirmed',
			'contact_email' => 'contact@example.edu',
		)
	)
);
WPCPM_Institution_Agreement::rebuild( $other, array( 'status' => 'On file' ) );

$GLOBALS['journal'] = array();
$GLOBALS['rebuilt'] = array();
$result             = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an adopted record whose row and option both stand is read no further', count( $GLOBALS['fetched'] ), 0 );
ck( 'and its agreement option is not written again', count( $GLOBALS['rebuilt'] ), 0 );
ck( 'the sync\'s row stands untouched', WPCPM_Institutions_Index::row( $other )['stage'], 'Confirmed' );
ck( 'and the account half is all that is left to do', $GLOBALS['journal'], array( 'user', 'attach', 'invite', 'audit' ) );

echo "\n-- the institution's record on the site: the five answers Airtable has no column for --\n";

/**
 * The posts of the record type the stand-in has made.
 *
 * @return int How many.
 */
function record_posts() {
	$count = 0;

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( WPCPM_Institution_Record::POST_TYPE === $post->post_type ) {
			++$count;
		}
	}

	return $count;
}

$site = array(
	'contact_role'      => 'Head of the international office',
	'student_languages' => array( 'English', 'Spanish' ),
	'signer_name'       => 'First Signer',
	'signer_title'      => 'Dean of Engineering',
	'credits_page'      => 'https://example.test/credits',
);

// The fifteen cells the base is sent on a created record: the eleven answers the form stores, the
// three the seeded answers carry that the real form never stores, and the server's four over them.
// Written out by name and then compared whole, so a sixteenth cell, a renamed one or a changed
// value fails here whichever it is.
$fifteen = array(
	'Name',
	'City',
	'Website',
	'Contact Person',
	'Contact Email',
	'Department',
	'How do your internships or practices typically work?',
	'Comments',
	'Estimated number of students who may be interested',
	'Why are you interested in offering WordPress Credits to your students?',
	'Anything else you’d like us to know?',
	'Country',
	'Current Stage',
	'Privacy Policy Compliance',
	'Agreement Status',
);

reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );
$sent                     = $GLOBALS['created'][0]['records'][0]['fields'];

ck( 'an application with site answers is approved as ever', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $institution, false ) );
ck( 'the record on the site was filled once', count( $GLOBALS['site_filled'] ), 1 );
ck( 'for the institution the Airtable record made, with exactly the five answers the application kept', $GLOBALS['site_filled'][0] ?? null, array( $institution, $site ) );
ck( 'and one record exists', record_posts(), 1 );
ck( 'the fill comes after the account half and before the audit row', $GLOBALS['journal'], array( 'search', 'create', 'agreement', 'user', 'attach', 'invite', 'site', 'audit' ) );
ck( 'the cells sent to Airtable are the fifteen of today', array_keys( $sent ), $fifteen );
ck( 'and have the values of today, none of them one of the five', $sent, array_merge(
	seeded_answers(),
	array(
		'Country'                   => array( $country ),
		'Current Stage'             => 'First Contact Made',
		'Privacy Policy Compliance' => true,
		'Agreement Status'          => 'Not started',
	)
) );
ck( 'one create, one table', array( count( $GLOBALS['created'] ), $GLOBALS['created'][0]['table'], count( $GLOBALS['created'][0]['records'] ) ), array( 1, 'tbl4V0FEbzRP7I2w2', 1 ) );
ck( 'the audit row names no answer', array_keys( $GLOBALS['audit'][0]['data'] ), array( 'application', 'user', 'adopted' ) );
ck( 'the application is approved', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'approved' );
ck( 'and still holds the five, for the purge to take later', WPCPM_Institution_Application::site_answers( $app ), $site );

// A second press is the state check's refusal, as ever, and the record is not touched.
$GLOBALS['journal'] = array();
$again              = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a second press of Approve is refused as before', is_wp_error( $again ) ? $again->get_error_code() : $again, 'wpcpm_app_state' );
ck( 'it fills nothing', count( $GLOBALS['site_filled'] ), 1 );
ck( 'it writes nothing at all', $GLOBALS['journal'], array() );
ck( 'the record is as the first press left it', array( record_posts(), $GLOBALS['site_records'] ), array( 1, array( $institution => $site ) ) );
ck( 'and no second Airtable record or account was made', array( count( $GLOBALS['created'] ), count( $GLOBALS['users'] ) ), array( 1, 1 ) );

// A language the school typed under Another language goes to the record with the ones of the list.
reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => array_merge( $site, array( 'student_languages' => array( 'English', "K'iche'" ) ) ) ) );
WPCPM_Institution_Approval::approve( $app, 7 );
ck( 'a language the school typed goes to the record with the ones of the list', $GLOBALS['site_records'][ $institution ]['student_languages'] ?? null, array( 'English', "K'iche'" ) );
reset_world();
WPCPM_Spoken_Languages::add( 'Icelandic' );
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => array_merge( $site, array( 'student_languages' => array( 'English', 'ICELANDIC', 'FAROESE' ) ) ) ) );
WPCPM_Institution_Approval::approve( $app, 7 );
ck( 'one that is on the list by now goes there as the list spells it, one that is not as it was typed, and the application keeps both', array( $GLOBALS['site_records'][ $institution ]['student_languages'] ?? null, WPCPM_Institution_Application::site_answers( $app )['student_languages'] ), array( array( 'English', 'Icelandic', 'FAROESE' ), array( 'English', 'ICELANDIC', 'FAROESE' ) ) );
WPCPM_Spoken_Languages::remove( 'Icelandic' );

echo "\n-- the same on a record the program already had --\n";

reset_world();
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$app    = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$result = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the application joins the record the program has', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $other, true ) );
ck( 'the record on the site is filled once, for that record', $GLOBALS['site_filled'], array( array( $other, $site ) ) );
ck( 'and exists once', record_posts(), 1 );
ck( 'nothing the applicant typed is written to Airtable', count( $GLOBALS['created'] ), 0 );
ck( 'the fill is in the same place in the order', $GLOBALS['journal'], array( 'search', 'agreement', 'user', 'attach', 'invite', 'site', 'audit' ) );
ck( 'the index row is still the base\'s own', WPCPM_Institutions_Index::row( $other )['contact_person'], 'Someone Else' );

// What a pressing of Approve on a joined record that already has its answers does: the first
// answers stand, which is the record's rule, and the application is approved all the same.
reset_world();
$GLOBALS['search_answer']                = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$GLOBALS['site_records'][ $other ]       = array( 'contact_role' => 'Registrar' );
$app                                     = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$result                                  = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a joined record that already holds an answer is still approved', is_array( $result ), true );
ck( 'and was offered the application\'s five, to fill what it lacks', $GLOBALS['site_filled'], array( array( $other, $site ) ) );
ck( 'the answer it held stands and the empty ones are filled', $GLOBALS['site_records'][ $other ], array_merge( $site, array( 'contact_role' => 'Registrar' ) ) );

echo "\n-- an application filed before the five were asked --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application();
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'it has no site answers', WPCPM_Institution_Application::site_answers( $app ), array() );
ck( 'and is approved exactly as it was', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $institution, false ) );
ck( 'the record on the site is not asked for anything', $GLOBALS['site_filled'], array() );
ck( 'no record exists', array( record_posts(), $GLOBALS['site_records'] ), array( 0, array() ) );
ck( 'the halves happen in the order they always did', $GLOBALS['journal'], array( 'search', 'create', 'agreement', 'user', 'attach', 'invite', 'audit' ) );
ck( 'the cells sent to Airtable are the same fifteen', array_keys( $GLOBALS['created'][0]['records'][0]['fields'] ), $fifteen );
ck( 'the application is approved', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'approved' );

reset_world();
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$app    = seed_application();
$result = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'one filed before that joins a record the program has is approved the same way', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $other, true ) );
ck( 'and leaves no record either', array( $GLOBALS['site_filled'], record_posts() ), array( array(), 0 ) );
ck( 'with the journal it always had', $GLOBALS['journal'], array( 'search', 'agreement', 'user', 'attach', 'invite', 'audit' ) );

// Whatever the meta holds that is not a list of answers is none: an empty list, a string a
// hand-made post carries, a row some earlier code wrote as false.
foreach ( array( 'an empty list' => array(), 'a string' => 'garbled', 'false' => false ) as $why => $held ) {
	reset_world();
	$GLOBALS['create_answer'] = $institution;
	$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $held ) );
	$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

	ck( sprintf( 'site meta that is %s is no answers: approved, nothing filled, no record', $why ), array( is_array( $result ), $GLOBALS['site_filled'], record_posts() ), array( true, array(), 0 ) );
}

echo "\n-- the assigned Administrator comes across with the application --\n";

// Account 11 is an Administrator (the stand-in grants the capability to every account while the
// suite says a manager can). The assignment is made without an email: the application's own
// message told them when it landed. Made after `reset_world()`, which empties the accounts: since
// 1.123.84 the approval asks whether the account is an Administrator's now (`contact_for()`), and an
// account that is not there is nobody's.
reset_world();
$GLOBALS['users'][11]               = new WP_User( 11, 'ana.admin@example.test', 'ana' );
$GLOBALS['users'][11]->display_name = 'Ana Admin';
$GLOBALS['create_answer']           = $institution;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_ASSIGNED => 11 ) );
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application assigned to account 11 is approved', is_array( $result ), true );
ck( 'and the institution is assigned to 11', WPCPM_Institution_Assignment::stored_of( $institution ), 11 );
ck( 'by the Administrator who approved it, without an email', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['actor'], $GLOBALS['audit'][0]['data'] ), array( 'assignment_changed', 7, array( 'from' => 0, 'to' => 11 ) ) );

reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application();
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application assigned to nobody leaves the institution unassigned and writes no assignment row', array( WPCPM_Institution_Assignment::stored_of( $institution ), count( array_filter( $GLOBALS['audit'], static function ( $row ) { return 'assignment_changed' === $row['kind']; } ) ) ), array( 0, 0 ) );

// A record the program already had keeps the Administrator it has.
reset_world();
$GLOBALS['search_answer']          = array( array( 'id' => $other, 'fields' => adopted_cells() ) );
$GLOBALS['site_records'][ $other ] = array( 'assigned' => 12 );
$GLOBALS['users'][12]              = new WP_User( 12, 'bo.boss@example.test', 'bo' );
$app                               = seed_application( 'new', array( WPCPM_Institution_Application::META_ASSIGNED => 11 ) );
$result                            = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an adopted record that already has an assignee keeps it', array( is_array( $result ), WPCPM_Institution_Assignment::stored_of( $other ) ), array( true, 12 ) );
ck( 'and no assignment row is written', count( array_filter( $GLOBALS['audit'], static function ( $row ) { return 'assignment_changed' === $row['kind']; } ) ), 0 );

// A record the program already had, set to Nobody, stays Nobody (Codex finding 3).
reset_world();
$GLOBALS['search_answer']          = array( array( 'id' => $other, 'fields' => adopted_cells() ) );
$GLOBALS['site_records'][ $other ] = array( 'assigned' => 0 );
$GLOBALS['users'][11]              = new WP_User( 11, 'ana.admin@example.test', 'ana' );
$app                               = seed_application( 'new', array( WPCPM_Institution_Application::META_ASSIGNED => 11 ) );
$result                            = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an adopted record set to Nobody stays Nobody', array( is_array( $result ), WPCPM_Institution_Assignment::stored_of( $other ), WPCPM_Institution_Assignment::has_choice( $other ) ), array( true, 0, true ) );
ck( 'and no assignment row is written', count( array_filter( $GLOBALS['audit'], static function ( $row ) { return 'assignment_changed' === $row['kind']; } ) ), 0 );

// An application from a country an Administrator added, and took off the forms before it was decided.
reset_world();
$GLOBALS['create_answer'] = $institution;
$off                      = 'recSITE0000000001';
update_option( 'wpcpm_countries_added', array( $off => array( 'name' => 'Exampleland', 'region' => 'europe', 'off' => true ) ), false );
$result = WPCPM_Institution_Approval::approve( seed_application( 'new', array( WPCPM_Institution_Application::META_COUNTRY => $off, WPCPM_Institution_Application::META_COUNTRY_NAME => 'Exampleland' ) ), 7 );
ck( 'an application from a country taken off the forms since is approved, and the school keeps it', array( is_wp_error( $result ) ? $result->get_error_code() : 'approved', WPCPM_Institutions_Index::row( $institution )['country_name'] ?? null ), array( 'approved', 'Exampleland' ) );
delete_option( 'wpcpm_countries_added' );

// An application filed with nobody assigned, approved after an area exists for its country.
reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['extra_settings'] = array( 'institution_areas' => array( 'countries' => array( $GLOBALS['country_id'] => 11 ), 'regions' => array() ) );
$app                       = seed_application();
$sent_before               = count( $GLOBALS['mail_queue'] );
$result                    = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application with no assignee, approved once an area holds its country, gives the institution that Administrator', array( is_array( $result ), WPCPM_Institution_Assignment::stored_of( $institution ) ), array( true, 11 ) );
ck( 'by the approving Administrator, with no assignment email', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['actor'], $GLOBALS['audit'][0]['data'] ), array( 'assignment_changed', 7, array( 'from' => 0, 'to' => 11 ) ) );

// An application given to an account that is no Administrator now (here, one that is gone) is treated as one
// given to nobody (1.123.84): the area's Administrator at approval, with no email, as when it had none.
reset_world();
$GLOBALS['create_answer'] = $institution;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_ASSIGNED => 99 ) );
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application whose Administrator is no Administrator now takes the area\'s Administrator at approval', array( is_array( $result ), WPCPM_Institution_Assignment::stored_of( $institution ) ), array( true, 11 ) );
// No email: this suite's mail stand-in has no `send()`, so an assignment email would end the run here.
ck( 'by the approving Administrator, and the only mail is the new account\'s invitation', array( $GLOBALS['audit'][0]['kind'], $GLOBALS['audit'][0]['actor'], $GLOBALS['audit'][0]['data'], $GLOBALS['invited'] ), array( 'assignment_changed', 7, array( 'from' => 0, 'to' => 11 ), array( array( $result['user_id'] ) ) ) );
unset( $GLOBALS['extra_settings'] );

echo "\n-- the record waits for the account, and a resume makes it once --\n";

reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['insert_dies']   = true;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );

try {
	WPCPM_Institution_Approval::approve( $app, 7 );
} catch ( Exception $e ) {
	$died = $e->getMessage();
}

ck( 'a press that died before the account was made had asked for no record', array( $GLOBALS['site_filled'], record_posts() ), array( array(), 0 ) );

$GLOBALS['opts'][ WPCPM_Institution_Approval::lock_name( $app ) ] = time() - ( WPCPM_Institution_Approval::LOCK_TIMEOUT + 1 );
$result = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the press that finishes it fills the record, once, for the record the first press made', is_array( $result ) ? array( $GLOBALS['site_filled'], record_posts() ) : $result, array( array( array( $institution, $site ) ), 1 ) );
ck( 'and still sent Airtable the one create', count( $GLOBALS['created'] ), 1 );

reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['attach_fails']  = 1;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an account half that stopped is refused', is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_member_not_indexed' );
ck( 'and no record was asked for on the back of it', array( $GLOBALS['site_filled'], record_posts() ), array( array(), 0 ) );
ck( 'the application is still undecided', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'new' );

$result = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the next press finishes the approval and fills the record once', is_array( $result ) ? array( $GLOBALS['site_filled'], record_posts() ) : $result, array( array( array( $institution, $site ) ), 1 ) );
ck( 'the record holds the five', $GLOBALS['site_records'], array( $institution => $site ) );

// A press that died after the fill but before the state was set asks again on its resume, and
// the record's own rule makes the second ask change nothing.
reset_world();
list( $app, $user ) = seed_stamped_account( $institution );
update_post_meta( $app, WPCPM_Institution_Application::META_SITE, $site );
WPCPM_Institution_Members::attach( $user, $institution, WPCPM_Institution_Members::HOW_APPROVED, 7 );
WPCPM_Mail::queue_invites( array( $user ) );
WPCPM_Institution_Record::fill_empty( $institution, $site );

$GLOBALS['site_filled'] = array();
$result                 = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a resume after a press that had already filled the record is approved', is_array( $result ), true );
ck( 'it asks again, and the record is as it was', array( $GLOBALS['site_filled'], $GLOBALS['site_records'], record_posts() ), array( array( array( $institution, $site ) ), array( $institution => $site ), 1 ) );

echo "\n-- a record the site could not keep: the approval stops, and the next press finishes it --\n";

/**
 * The kinds of the events an application has been given, in order.
 *
 * @param int $application_id The application post.
 * @return string[]
 */
function event_kinds( $application_id ) {
	$kinds = array();

	foreach ( get_post_meta( $application_id, WPCPM_Institution_Application::META_EVENT, false ) as $row ) {
		$kinds[] = $row['event'];
	}

	return $kinds;
}

/**
 * The kinds of the audit rows written so far.
 *
 * @return string[]
 */
function audit_kinds() {
	return array_column( $GLOBALS['audit'], 'kind' );
}

$unkept = 'The answers this application gave could not be kept on the site, so it is not approved yet. Approve it again: the record and the account already made are kept.';

reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['site_fails']    = true;
$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a record write that keeps nothing refuses', is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_app_answers' );
ck( 'with the sentence that says what happened and what to press', is_wp_error( $out ) ? $out->get_error_message() : $out, $unkept );
ck( 'the record was asked to keep the five, and the site was asked what it holds', array( $GLOBALS['site_filled'], $GLOBALS['site_read'] ), array( array( array( $institution, $site ) ), 1 ) );
ck( 'the application is still as it was', get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), 'new' );
ck( 'no approved event was written, and the two halves that landed are on record', event_kinds( $app ), array( WPCPM_Institution_Approval::EVENT_RECORD_CREATED, WPCPM_Institution_Approval::EVENT_ACCOUNT_CREATED ) );
ck( 'no application_approved audit row was written', audit_kinds(), array() );
ck( 'the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );
ck( 'the Airtable record and the account are stamped on the application', array(
	get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ),
	(int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ) > 0,
), array( $institution, true ) );
ck( 'the queue calls it half done, so the next press is the one it offers', WPCPM_Institution_Approval::is_half_done( $app ), true );
ck( 'one Airtable create, one account, no record on the site', array( count( $GLOBALS['created'] ), count( $GLOBALS['users'] ), record_posts() ), array( 1, 1, 0 ) );

// The next press, with a record that works.
$GLOBALS['site_fails'] = false;
$GLOBALS['journal']    = array();
$result                = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'the next press approves', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $institution, false ) );
ck( 'it sends no second Airtable create and makes no second account', array( count( $GLOBALS['created'] ), count( $GLOBALS['users'] ) ), array( 1, 1 ) );
ck( 'the record on the site now holds the five', array( $GLOBALS['site_records'], record_posts() ), array( array( $institution => $site ), 1 ) );
ck( 'the application is approved, with one approved event and one audit row', array(
	get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ),
	event_kinds( $app ),
	audit_kinds(),
), array( 'approved', array( WPCPM_Institution_Approval::EVENT_RECORD_CREATED, WPCPM_Institution_Approval::EVENT_ACCOUNT_CREATED, WPCPM_Institution_Approval::EVENT_APPROVED ), array( WPCPM_Institution_Approval::LOG_APPROVED ) ) );
ck( 'and the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

// A record that kept only some of the answers is the same refusal: every one that was given has
// to be there.
reset_world();
$GLOBALS['create_answer']          = $institution;
$GLOBALS['site_fails']             = true;
$GLOBALS['site_records'][ $institution ] = array( 'contact_role' => 'Registrar' );
$app                               = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$out                               = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a record that kept only some of the answers refuses the same way', array( is_wp_error( $out ) ? $out->get_error_code() : $out, get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ), audit_kinds() ), array( 'wpcpm_app_answers', 'new', array() ) );

// Not equal but non-empty: a joined record keeps its first answers, and an answer it holds that
// differs from the application's is no loss.
reset_world();
$held                     = array(
	'contact_role'      => 'Registrar',
	'student_languages' => array( 'French' ),
	'signer_name'       => 'Earlier Signer',
	'signer_title'      => 'Rector',
	'credits_page'      => 'https://example.test/earlier',
);
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$GLOBALS['site_records'][ $other ] = $held;
$app                               = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$result                            = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a joined record that already held every answer is approved', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $other, true ) );
ck( 'its first answers stand, and the fill changed nothing', $GLOBALS['site_records'][ $other ], $held );
ck( 'with one approved event and one audit row', array( in_array( WPCPM_Institution_Approval::EVENT_APPROVED, event_kinds( $app ), true ), audit_kinds() ), array( true, array( WPCPM_Institution_Approval::LOG_APPROVED ) ) );

// The same when the write itself would fail: the site holds every answer, so nothing is wrong.
reset_world();
$GLOBALS['search_answer'] = array(
	array(
		'id'     => $other,
		'fields' => adopted_cells(),
	),
);
$GLOBALS['site_fails']             = true;
$GLOBALS['site_records'][ $other ] = $held;
$app                               = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) );
$result                            = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'it is the answers held that count, not what the write answered', is_array( $result ), true );

// Answers that say nothing have nothing to keep: a blank string, a list of nothing, only space.
foreach ( array(
	'every answer blank' => array(
		'contact_role'      => '',
		'student_languages' => array(),
		'signer_name'       => '   ',
		'signer_title'      => '',
		'credits_page'      => '',
	),
	'a list holding only a blank' => array(
		'student_languages' => array( '' ),
	),
) as $why => $blank ) {
	reset_world();
	$GLOBALS['create_answer'] = $institution;
	$GLOBALS['site_fails']    = true;
	$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $blank ) );
	$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

	ck( sprintf( 'site answers that are %s need nothing kept: approved, with no record made', $why ), array( is_array( $result ), record_posts(), get_post_meta( $app, WPCPM_Institution_Application::META_STATE, true ) ), array( true, 0, 'approved' ) );
}

// An application with no site answers is approved as it was, its journal and cells unchanged, and
// the site's record is neither written nor read.
reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['site_fails']    = true;
$app                      = seed_application();
$result                   = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application filed before the five were asked is approved though the record would refuse a write', is_array( $result ) ? array( $result['record'], $result['adopted'] ) : $result, array( $institution, false ) );
ck( 'the journal it always had', $GLOBALS['journal'], array( 'search', 'create', 'agreement', 'user', 'attach', 'invite', 'audit' ) );
ck( 'and the record on the site was not asked for, nor read', array( $GLOBALS['site_filled'], $GLOBALS['site_read'] ), array( array(), 0 ) );

echo "\n-- every refusal, and what it leaves behind --\n";

reset_world();
$app = seed_application( 'new', array( WPCPM_Institution_Application::META_VERIFIED => '' ) );
$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an unconfirmed address refuses', $out->get_error_code(), 'wpcpm_app_unverified' );
ck( 'and nothing at all was written', array( count( $GLOBALS['created'] ), count( $GLOBALS['users'] ), count( $GLOBALS['journal'] ) ), array( 0, 0, 0 ) );

reset_world();
$app = seed_application();
wp_insert_user(
	array(
		'user_login' => 'ada',
		'user_email' => 'contact@example.edu',
		'role'       => WPCPM_Roles::ROLE_STUDENT,
	)
);
$GLOBALS['journal'] = array();
$out                = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an address that already has any account refuses', $out->get_error_code(), 'wpcpm_app_email' );
ck( 'and creates no record, whoever that account belongs to', count( $GLOBALS['created'] ), 0 );
ck( 'the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

reset_world();
$app = seed_application( 'new', array( WPCPM_Institution_Application::META_COUNTRY => rid( 'GONE' ) ) );
$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a country that stopped resolving refuses', $out->get_error_code(), 'wpcpm_app_country' );
ck( 'before any read of the base', count( $GLOBALS['searched'] ), 0 );
ck( 'and gives the lock back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

// The Institutions check (words only): the refusal names the run to try and the tab that holds it, the institutions sync
// on Sync and storage while Airtable keeps the institutions' record, the Institutions check on Checks and storage once
// the site does.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$out_site                  = WPCPM_Institution_Approval::approve( seed_application( 'new', array( WPCPM_Institution_Application::META_COUNTRY => rid( 'GONE' ) ) ), 7 );
unset( $GLOBALS['extra_settings'] );

ck( 'and names the run to try and its tab in each state\'s words', array( $out->get_error_message(), is_wp_error( $out_site ) ? $out_site->get_error_message() : $out_site ), array(
	'The country this application named no longer resolves. Run the institutions sync on the Institutions screen\'s Sync and storage tab, then try again.',
	'The country this application named no longer resolves. Run the Institutions check, under Scheduled tasks and health on the Administrator Dashboard, then try again.',
) );

foreach ( array( 'approved', 'rejected', 'spam' ) as $state ) {
	reset_world();
	$app = seed_application( $state );
	$out = WPCPM_Institution_Approval::approve( $app, 7 );

	ck( sprintf( 'an application at %s is refused, not approved twice', $state ), $out->get_error_code(), 'wpcpm_app_state' );
}

reset_world();
$app                      = seed_application();
$GLOBALS['search_answer'] = new WP_Error( 'wpcpm_airtable_http', 'the base did not answer' );
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a search that could not be made is not "no duplicate"', $out->get_error_code(), 'wpcpm_app_search' );
ck( 'so nothing is created on a failed read', count( $GLOBALS['created'] ), 0 );
ck( 'and the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

reset_world();
$app                      = seed_application();
$GLOBALS['create_answer'] = array();
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a create that answered with nothing is a refusal', $out->get_error_code(), 'wpcpm_app_airtable' );
ck( 'no account was made on the back of it', count( $GLOBALS['users'] ), 0 );
ck( 'nothing was stamped', get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), '' );
ck( 'and the lock is given back', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

reset_world();
$app                    = seed_application();
$GLOBALS['manager_can'] = false;
$out                    = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an actor who cannot manage the program refuses', $out->get_error_code(), 'wpcpm_app_actor' );

reset_world();
$out = WPCPM_Institution_Approval::approve( 999999, 7 );

ck( 'a post that is not an application refuses', $out->get_error_code(), 'wpcpm_app_unknown' );

reset_world();
$app = seed_application( 'new', array(), array( 'Contact Email' => 'contact@example.edu' ) );
$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application with no institution name refuses rather than matching every nameless record', $out->get_error_code(), 'wpcpm_app_name' );
ck( 'before the search runs', count( $GLOBALS['searched'] ), 0 );

reset_world();
$app = seed_application( 'new', array(), array( 'Name' => 'Universidad Example' ) );
$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'an application with no usable address refuses', $out->get_error_code(), 'wpcpm_app_no_email' );

echo "\n-- the lock a refusal must not touch --\n";

reset_world();
$app = seed_application( 'new', array( WPCPM_Institution_Application::META_VERIFIED => '' ) );
add_option( WPCPM_Institution_Approval::lock_name( $app ), time(), '', false );
$out = WPCPM_Institution_Approval::approve( $app, 7 );

ck( 'a refusal before the lock is taken refuses', $out->get_error_code(), 'wpcpm_app_unverified' );
ck( 'and leaves the lock another request is holding alone', false !== get_option( WPCPM_Institution_Approval::lock_name( $app ) ), true );

// The lock a crashed request leaves behind is the one row nothing else would ever remove:
// the application it names is deleted with everything else on the way out.
ck( 'uninstall sweeps the locks', WPCPM_Institution_Approval::delete_all(), 1 );
ck( 'and leaves nothing under the prefix', get_option( WPCPM_Institution_Approval::lock_name( $app ) ), false );

echo "\n-- the source, and the base's spelling --\n";

$src     = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-approval.php' );
$mine    = file_get_contents( __FILE__ );
$members = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php' );
$fixed   = json_decode( file_get_contents( WPCPM_PLUGIN_DIR . 'bin/fixtures/institutions-table-fields.json' ), true );

// The one refusal this class reads as an answer belongs to another file, and the stub above
// only promises what this suite says it does. Checked against the real source, because a
// renamed code would turn every resume into "the membership could not be made" without a
// single test noticing.
ck( 'the members class still refuses an account it has already attached with that code', preg_match( "/'" . WPCPM_Institution_Approval::MEMBER_ALREADY . "'/", $members ), 1 );

// The stand-in above only promises what this suite says it does, so the real class is read for
// the three things the stand-in relies on: the type's name, the one method's signature, and the
// application's own reader of the answers that method is handed.
$record_src = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-record.php' );
$app_src    = file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-application.php' );

ck( 'the real record class still has the type the stand-in names', false !== strpos( $record_src, "const POST_TYPE = '" . WPCPM_Institution_Record::POST_TYPE . "';" ), true );
ck( 'and fill_empty( $record_id, array $answers )', false !== strpos( $record_src, 'public static function fill_empty( $record_id, array $answers )' ), true );
ck( 'and get( $record_id ), which answers with a list', false !== strpos( $record_src, 'public static function get( $record_id )' ), true );
ck( 'the application class still keeps the five under the key the stand-in reads', false !== strpos( $app_src, "const META_SITE = '" . WPCPM_Institution_Application::META_SITE . "';" ), true );

foreach ( WPCPM_Institutions_Sync::fields() as $key => $column ) {
	ck( sprintf( 'the base has a column called %s', $column ), in_array( $column, $fixed['fields'], true ), true );
}
ck( 'First Contact Made is a stage the base offers', in_array( WPCPM_Institution_Approval::NEW_STAGE, $fixed['choices']['Current Stage'], true ), true );
ck( 'Not started is an Agreement Status the base offers', in_array( WPCPM_Institution_Approval::AGREEMENT_NOT_STARTED, $fixed['choices']['Agreement Status'], true ), true );
ck( 'and the setting the stage is read from agrees with the fixture', in_array( (string) WPCPM_Settings::get_value( 'institution_new_stage', '' ), $fixed['choices']['Current Stage'], true ), true );

/**
 * One method's body out of a source file, from its signature to its closing brace.
 *
 * @param string $src  The file.
 * @param string $name The method name.
 * @return string
 */
function method_body( $src, $name ) {
	$body = substr( $src, (int) strpos( $src, 'function ' . $name . '(' ) );

	return substr( $body, 0, (int) strpos( $body, "\n\t}\n" ) );
}

// The approval is two methods: the checks and the lock, then everything done while the lock is held.
$outer   = method_body( $src, 'approve' );
$approve = $outer . method_body( $src, 'approve_held' );
$create  = method_body( $src, 'create' );

$offsets = array(
	'actor'    => strpos( $approve, 'user_can(' ),
	'state'    => strpos( $approve, 'self::approvable()' ),
	'verified' => strpos( $approve, 'META_VERIFIED' ),
	'lock'     => strpos( $approve, 'self::lock(' ),
	'email'    => strpos( $approve, "get_user_by( 'email'" ),
	'country'  => strpos( $approve, 'WPCPM_Countries::name_of( $country_id )' ),
	'airtable' => strpos( $approve, 'self::search(' ),
	'index'    => strpos( $approve, 'self::index(' ),
	'account'  => strpos( $approve, 'self::account(' ),
	'site'     => strpos( $approve, 'WPCPM_Institution_Record::fill_empty(' ),
	'kept'     => strpos( $approve, 'WPCPM_Institution_Record::get(' ),
	'state_on' => strpos( $approve, 'STATE_APPROVED' ),
	'audit'    => strpos( $approve, 'WPCPM_Institution_Audit::record(' ),
	'unlock'   => strrpos( $approve, 'self::unlock(' ),
);
$sorted  = $offsets;
asort( $sorted );

ck( 'approve() reads in the order the design fixes', array_keys( $sorted ), array_keys( $offsets ) );
ck( 'the record on the site is asked for once in approve(), and nowhere else in the class', array( substr_count( $approve, 'WPCPM_Institution_Record::fill_empty(' ), substr_count( $src, 'WPCPM_Institution_Record::fill_empty(' ) ), array( 1, 1 ) );
ck( 'and only when the application kept some answers', 1 === preg_match( '/if \( ! empty\( \$site \) \) \{\s+WPCPM_Institution_Record::fill_empty\(/', $approve ), true );
ck( 'and what it holds is read once, between the fill and the state, and only there', array( substr_count( $approve, 'WPCPM_Institution_Record::get(' ), substr_count( $src, 'WPCPM_Institution_Record::get(' ) ), array( 1, 1 ) );
ck( 'the record half is stamped before the index half is even called', strpos( $approve, 'META_RECORD, $record' ) < $offsets['index'], true );
ck( 'the create merges rather than adds, so the server values win', array( substr_count( $create, 'array_merge(' ), substr_count( $create, '$stored +' ) ), array( 1, 0 ) );

// Every exit from the lock onwards goes through `refuse()`, which is the only place the lock
// is given back on a refusal. Counted rather than read: the one that goes missing is the one
// nobody notices until an application cannot be approved for the rest of the minute.
$after = substr( $approve, (int) strpos( $approve, 'wpcpm_app_busy' ) );

ck( 'every refusal from the lock onwards hands it back', substr_count( $after, 'return new WP_Error(' ), 0 );
ck( 'and there is one for every way the halves can stop', substr_count( $after, 'return self::refuse(' ), 17 );
ck( 'the audit row is written before the lock is released', strpos( $approve, 'WPCPM_Institution_Audit::record(' ) < strrpos( $approve, 'self::unlock(' ), true );
ck( 'A: everything from the lock onwards is one call inside try, and the finally lets the lock go',
	array(
		preg_match( '/self::lock\( \$application_id \) \) \{\s+return new WP_Error\( \'wpcpm_app_busy\'[^\n]+\n\t\t\}\s+(?:\/\/[^\n]*\s+)*try \{\s+return self::approve_held\( \$application_id, \$manager_id \);\s+\} finally \{\s+self::unlock\( \$application_id \);\s+\}\s*$/', $outer ),
		substr_count( $src, 'self::approve_held(' ),
	),
	array( 1, 1 ) );

ck( 'the lock is the shared one, whose rows never autoload, and the class writes no option of its own',
	array( substr_count( $src, 'WPCPM_Lock::take( self::lock_name(' ), substr_count( $src, 'WPCPM_Lock::release( self::lock_name(' ), preg_match( '/\b(add|update)_option\(/', $src ) ),
	array( 1, 1, 0 ) );
ck( 'it is not a form handler and checks no nonce of its own', strpos( $src, 'check_admin_referer' ), false );
ck( 'it prints nothing', strpos( $src, 'echo ' ), false );
ck( 'it never names accessibility', strpos( $src, 'accessibility' ), false );
ck( 'no em dash or en dash in the class', preg_match( '/[\x{2013}\x{2014}]/u', $src ), 0 );
ck( 'nor in this suite', preg_match( '/[\x{2013}\x{2014}]/u', $mine ), 0 );

// The one comparison rule the module keeps breaking: an institution ID is compared inside
// the policy and nowhere else. Approval looks its records up in the index and hands them to
// `attach()`; it never asks whether two of them are the same.
ck( 'no institution ID is compared in this class', preg_match( '/\$record\s*(===|!==)/', $src ), 0 );

echo "\n-- site mode (R2): approval reads nothing of Institutions; a new school is one create, an adopted one no request --\n";

/** The maker of a school's ID, told what to answer; its own suite is bin/test-people-keys.php. */
class WPCPM_People_Keys {
	public static function is_country( $value ) { return 1 === preg_match( '/^rec[A-Za-z0-9]{14}\z/', (string) $value ); }
	public static function mint_institution() {
		$GLOBALS['journal'][] = 'made';
		return (string) $GLOBALS['create_answer'];
	}
}

/** The Airtable calls the journal holds, in order. */
function airtable_calls() {
	return array_values( array_intersect( $GLOBALS['journal'], array( 'search', 'read', 'create' ) ) );
}

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => rid( 'ELSEWHERE' ), 'name' => 'Another School', 'contact_email' => 'someone@example.test' ) ) );
$GLOBALS['search_answer'] = array( array( 'id' => $other, 'fields' => adopted_cells() ) );
$GLOBALS['create_answer'] = $institution;
$site_new                 = WPCPM_Institution_Approval::approve( seed_application(), 7 );

ck( 'Review Focus 2: a new institution\'s approval makes no Airtable request at all: the site makes its ID, once',
	array( airtable_calls(), count( array_keys( $GLOBALS['journal'], 'made', true ) ), is_array( $site_new ) ? array( $site_new['record'], $site_new['adopted'] ) : $site_new ),
	array( array(), 1, array( $institution, false ) ) );
ck( 'and the new institution is in the index, as approval puts it there today, the audit row naming the index as its evidence',
	array( WPCPM_Institutions_Index::has( $institution ), end( $GLOBALS['audit'] )['evidence'] ?? null ),
	array( true, 'index' ) );
ck( 'in site mode the record\'s estimated students is filled from the application\'s answer, as whole students (R2, Task 13)',
	$GLOBALS['site_filled'],
	array( array( $institution, array( 'estimated_students' => '25' ) ) ) );

// Adopted: the index already holds the school, matched by its address in another case and under a
// name typed otherwise; its record keeps the Drive link. No request at all, and the gate is rebuilt
// from the row the index holds and the record's link.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$held_row                  = array_merge(
	WPCPM_Institutions_Index::empty_row(),
	array(
		'record_id'     => $other,
		'name'          => 'Universidad Example Sede',
		'stage'         => 'Confirmed',
		'country'       => $country,
		'contact_email' => 'contact@example.edu',
		'agreement'     => array( 'status' => 'On file', 'kind' => 'Legacy', 'accepted_on' => '2024-05-07', 'has_document' => true ),
	)
);
WPCPM_Institutions_Index::insert( $held_row );
$GLOBALS['site_records'][ $other ] = array( 'agreement_document' => 'https://drive.google.com/file/d/SITEDOC0002/view' );
$held_index                        = serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) );
$adopt_app                         = seed_application( 'new', array(), array_merge( seeded_answers(), array( 'Name' => 'Universidad Example Main', 'Contact Email' => 'CONTACT@example.edu' ) ) );
$site_adopted                      = WPCPM_Institution_Approval::approve( $adopt_app, 7 );

ck( 'Review Focus 2: an adopted institution\'s approval makes no Airtable request at all',
	array( airtable_calls(), is_array( $site_adopted ) ? array( $site_adopted['record'], $site_adopted['adopted'] ) : $site_adopted ),
	array( array(), array( $other, true ) ) );
ck( 'the adopted record is the index row already held, left as it was, and its gate is rebuilt from that row and the record\'s link',
	array( serialize( get_option( WPCPM_Institutions_Index::OPT_NAME ) ) === $held_index, $GLOBALS['rebuilt'] ),
	array( true, array( array( $other, array( 'status' => 'On file', 'kind' => 'Legacy', 'accepted_on' => '2024-05-07', 'signed_on' => '', 'accepted_by' => '', 'document' => 'https://drive.google.com/file/d/SITEDOC0002/view', 'submitted_on' => '', 'template_version' => '' ) ) ) ) );
ck( 'an adopted record is offered the estimate only to fill what it lacks, as every answer of an application is',
	$GLOBALS['site_filled'],
	array( array( $other, array( 'estimated_students' => '25' ) ) ) );

// A second application of the same school, matched by its trimmed name alone, from an address that is not the
// school's contact: the school's agreement is on file, so the approval joins nothing, makes no request, rebuilds
// nothing and stamps nothing.
$GLOBALS['rebuilt'] = array();
$GLOBALS['journal'] = array();
$GLOBALS['users']   = array();
$second_app         = seed_application( 'new', array(), array_merge( seeded_answers(), array( 'Contact Email' => 'second@example.edu', 'Name' => 'universidad example sede ' ) ) );
$second             = WPCPM_Institution_Approval::approve( $second_app, 7 );
ck( 'one matched by its trimmed name alone, whose agreement is on file, is refused as a name-only match, with no request, no rebuild and no stamp',
	array( airtable_calls(), $GLOBALS['rebuilt'], is_wp_error( $second ) ? $second->get_error_code() : $second, get_post_meta( $second_app, WPCPM_Institution_Application::META_RECORD, true ), count( $GLOBALS['users'] ) ),
	array( array(), array(), 'wpcpm_app_name_only', '', 0 ) );

// The outside review of 28 Dec 2026 (F1, F2, F4): the site keeps the record, so a write it did not keep is repaired
// from nowhere else. Each stops the approval before the account, and the next press finishes it with one school.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['meta_refused']   = array( WPCPM_Institution_Application::META_RECORD );
$unstamped                 = seed_application();
$first                     = WPCPM_Institution_Approval::approve( $unstamped, 7 );
ck( 'F1: a record ID the application did not keep stops the approval: no row, no account, the application open, the lock given back',
	array( is_wp_error( $first ) ? $first->get_error_code() : $first, WPCPM_Institutions_Index::has( $institution ), count( $GLOBALS['users'] ), get_post_meta( $unstamped, WPCPM_Institution_Application::META_STATE, true ), get_option( WPCPM_Institution_Approval::lock_name( $unstamped ) ) ),
	array( 'wpcpm_app_not_saved', false, 0, 'new', false ) );
$GLOBALS['meta_refused'] = array();
$again                   = WPCPM_Institution_Approval::approve( $unstamped, 7 );
ck( 'and the next press finishes it: one school, one account, the application linked to it',
	array( is_array( $again ) ? $again['record'] : $again, count( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ), get_post_meta( $unstamped, WPCPM_Institution_Application::META_RECORD, true ) ),
	array( $institution, 1, 1, $institution ) );

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['option_dropped'] = array( WPCPM_Institutions_Index::OPT_NAME );
$unlisted                  = seed_application();
$first                     = WPCPM_Institution_Approval::approve( $unlisted, 7 );
ck( 'F4: a row the list of institutions did not keep stops the approval: the ID stamped, no account, no membership, the lock given back',
	array( is_wp_error( $first ) ? $first->get_error_code() : $first, get_post_meta( $unlisted, WPCPM_Institution_Application::META_RECORD, true ), count( $GLOBALS['users'] ), count( $GLOBALS['attached'] ), get_option( WPCPM_Institution_Approval::lock_name( $unlisted ) ) ),
	array( 'wpcpm_app_not_saved', $institution, 0, 0, false ) );
$GLOBALS['option_dropped'] = array();
$GLOBALS['create_answer']  = rid( 'NEVERMADE' );
$again                     = WPCPM_Institution_Approval::approve( $unlisted, 7 );
ck( 'and the next press goes on from the stamp: the same ID, made once, one school, one account',
	array( is_array( $again ) ? $again['record'] : $again, array_keys( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ) ),
	array( $institution, array( $institution ), 1 ) );

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$raced                     = seed_application();
$GLOBALS['before_lock']    = static function () use ( $raced ) {
	$GLOBALS['pmeta'][ $raced ][ WPCPM_Institution_Application::META_STATE ] = array( 'approved' );
};
$late                      = WPCPM_Institution_Approval::approve( $raced, 7 );
ck( 'F2: a press that took the lock after another had finished reads the application again: decided, nothing made, the lock given back',
	array( is_wp_error( $late ) ? $late->get_error_code() : $late, count( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ), get_option( WPCPM_Institution_Approval::lock_name( $raced ) ) ),
	array( 'wpcpm_app_state', 0, 0, false ) );

// The second review of 28 Dec 2026 (F): the same two with this request's copy of the application's meta kept, as
// WordPress keeps one. Only a read that drops the copy first is the table's.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['meta_cache']     = true;
$raced                     = seed_application();
$GLOBALS['before_lock']    = static function () use ( $raced ) {
	$GLOBALS['pmeta'][ $raced ][ WPCPM_Institution_Application::META_STATE ] = array( 'approved' );
};
$late                      = WPCPM_Institution_Approval::approve( $raced, 7 );
ck( 'F: a press that took the lock after another had finished, still holding its own copy of the application from before, drops the copy and reads the table: decided, nothing made, the lock given back',
	array( is_wp_error( $late ) ? $late->get_error_code() : $late, count( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ), get_option( WPCPM_Institution_Approval::lock_name( $raced ) ) ),
	array( 'wpcpm_app_state', 0, 0, false ) );

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['meta_cache']     = true;
$GLOBALS['meta_dropped']   = array( WPCPM_Institution_Application::META_RECORD );
$dropped                   = seed_application();
$first                     = WPCPM_Institution_Approval::approve( $dropped, 7 );
ck( 'F: a record ID the database dropped without saying (answered true, this request\'s copy changed, the table not) stops the approval: no row, no account, no ID in the table, the lock given back',
	array( is_wp_error( $first ) ? $first->get_error_code() : $first, WPCPM_Institutions_Index::has( $institution ), count( $GLOBALS['users'] ), $GLOBALS['pmeta'][ $dropped ][ WPCPM_Institution_Application::META_RECORD ] ?? null, get_option( WPCPM_Institution_Approval::lock_name( $dropped ) ) ),
	array( 'wpcpm_app_not_saved', false, 0, null, false ) );
$GLOBALS['meta_dropped'] = array();
$again                   = WPCPM_Institution_Approval::approve( $dropped, 7 );
ck( 'F: and with the copy kept a healthy press finishes it: one school, one account, the application linked to it in the table',
	array( is_array( $again ) ? $again['record'] : $again, count( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ), $GLOBALS['pmeta'][ $dropped ][ WPCPM_Institution_Application::META_RECORD ] ?? null ),
	array( $institution, 1, 1, array( $institution ) ) );

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$busy                      = seed_application();
$GLOBALS['opts'][ WPCPM_Institution_Approval::lock_name( $busy ) ] = (string) ( time() + 30 );
$second                    = WPCPM_Institution_Approval::approve( $busy, 7 );
ck( 'F2: while another request holds the lock a press is told so, makes nothing, and leaves that lock where it is',
	array( is_wp_error( $second ) ? $second->get_error_code() : $second, count( WPCPM_Institutions_Index::rows() ), false !== get_option( WPCPM_Institution_Approval::lock_name( $busy ) ) ),
	array( 'wpcpm_app_busy', 0, true ) );

// The owner's wave, round 2, L2: the index's matching folds a name as the leads' search does, so a moved lead's row,
// two spaces in its name, is the institution an application typed with one is adopted into.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => 'Universidad  Example   Movida', 'stage' => 'First Contact Made', 'country' => $country ) ) );
$moved = WPCPM_Institution_Approval::approve( seed_application( 'new', array(), array_merge( seeded_answers(), array( 'Contact Email' => 'movida@example.edu', 'Name' => 'Universidad Example Movida' ) ) ), 7 );
ck( 'L2: a moved lead\'s row, two spaces in its name, is adopted by an application typed with one, no request',
	array( airtable_calls(), is_array( $moved ) ? array( $moved['record'], $moved['adopted'] ) : $moved ),
	array( array(), array( $other, true ) ) );

// A resume of an approval that adopted a school the index no longer holds: no live read; refused.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$resume                    = seed_application( 'new', array( WPCPM_Institution_Application::META_RECORD => $other ) );
adopted_on_an_earlier_press( $resume, $other );
$refused = WPCPM_Institution_Approval::approve( $resume, 7 );
ck( 'a resumed adoption of a school the index no longer holds reads nothing, writes no row and is refused',
	array( airtable_calls(), WPCPM_Institutions_Index::has( $other ), is_wp_error( $refused ) ? $refused->get_error_code() : $refused ),
	array( array(), false, 'wpcpm_app_record' ) );

// An application with no estimate (one filed before the question was asked) fills nothing.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$no_estimate               = seeded_answers();
unset( $no_estimate['Estimated number of students who may be interested'] );
WPCPM_Institution_Approval::approve( seed_application( 'new', array(), $no_estimate ), 7 );
ck( 'an application with no estimate fills no estimated students', $GLOBALS['site_filled'], array() );

// M6 (fix round 1): the estimate alone never makes an approval refuse. An older application (no five answers) with an
// estimate, and a record that cannot be written: approved as at e496cd8b, the miss said in the site's error log.
$log = sys_get_temp_dir() . '/wpcpm-approval-' . getmypid() . '.log';
@unlink( $log );
$was_log = ini_set( 'error_log', $log );
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['site_fails']     = true;
$older                     = seed_application();
$older_out                 = WPCPM_Institution_Approval::approve( $older, 7 );
ini_set( 'error_log', (string) $was_log );
$logged = (string) @file_get_contents( $log );
@unlink( $log );
ck( 'M6: an older application with an estimate is approved when the record cannot be written, as before, and the miss is logged',
	array( is_array( $older_out ) ? array( $older_out['record'], $older_out['adopted'] ) : $older_out, get_post_meta( $older, WPCPM_Institution_Application::META_STATE, true ), audit_kinds(), false !== strpos( $logged, $institution ) ),
	array( array( $institution, false ), 'approved', array( 'application_approved' ), true ) );

// With the five answers present, a record that cannot be written refuses as it did.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
$GLOBALS['create_answer']  = $institution;
$GLOBALS['site_fails']     = true;
$five_out                  = WPCPM_Institution_Approval::approve( seed_application( 'new', array( WPCPM_Institution_Application::META_SITE => $site ) ), 7 );
ck( 'M6: with the five answers present, a record that cannot be written refuses as before', is_wp_error( $five_out ) ? $five_out->get_error_code() : $five_out, 'wpcpm_app_answers' );
unset( $GLOBALS['extra_settings'] );

echo "\n-- a school already on the site: an approval joins it only while nobody works there yet, in both modes --\n";

/**
 * Put one school the program already has where the mode's search finds it: the base's answer with the setting off,
 * the index with it on. Its members and former members are the stand-in's, as a check seeds them.
 *
 * @param bool  $on     Whether the site keeps the record (`institutions_on_site`).
 * @param array $school `name`, `stage`, `status`, `contact`, `members` (account IDs), `former` (account IDs).
 */
function seed_school( $on, array $school ) {
	$school = array_merge(
		array(
			'name'    => 'Universidad Example',
			'stage'   => 'Confirmed',
			'status'  => 'On file',
			'contact' => 'outreach@example.edu',
			'members' => array(),
			'former'  => array(),
		),
		$school
	);
	$other  = $GLOBALS['other_id'];

	if ( $on ) {
		$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
		WPCPM_Institutions_Index::insert(
			array_merge(
				WPCPM_Institutions_Index::empty_row(),
				array(
					'record_id'     => $other,
					'name'          => $school['name'],
					'stage'         => $school['stage'],
					'country'       => $GLOBALS['country_id'],
					'contact_email' => $school['contact'],
					'agreement'     => array( 'status' => $school['status'] ),
				)
			)
		);
	} else {
		unset( $GLOBALS['extra_settings'] );
		$GLOBALS['search_answer'] = array(
			array(
				'id'     => $other,
				'fields' => array_merge(
					adopted_cells(),
					array(
						'Name'             => $school['name'],
						'Current Stage'    => $school['stage'],
						'Contact Email'    => $school['contact'],
						'Agreement Status' => $school['status'],
					)
				),
			),
		);
	}

	foreach ( $school['members'] as $user_id ) {
		$GLOBALS['users'][ $user_id ] = new WP_User( $user_id, 'member' . $user_id . '@example.edu', 'member' . $user_id );
		$GLOBALS['members'][ $user_id ] = $other;
	}

	foreach ( $school['former'] as $user_id ) {
		$GLOBALS['users'][ $user_id ]      = new WP_User( $user_id, 'former' . $user_id . '@example.edu', 'former' . $user_id );
		$GLOBALS['former'][ $other ][]     = $GLOBALS['users'][ $user_id ];
	}
}

/**
 * What a refused press left: its code, the stamp, the accounts it made, the mail, the adoption's rows, the lock.
 *
 * @param mixed $out      What approve() answered.
 * @param int   $app      The application.
 * @param int   $accounts How many accounts the world held before the press.
 * @return array
 */
function refused_press( $out, $app, $accounts ) {
	return array(
		is_wp_error( $out ) ? $out->get_error_code() : $out,
		get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ),
		count( $GLOBALS['users'] ) - $accounts,
		array( $GLOBALS['mail_queue'], $GLOBALS['invited'] ),
		array( event_kinds( $app ), audit_kinds() ),
		get_option( WPCPM_Institution_Approval::lock_name( $app ) ),
	);
}

$GLOBALS['other_id'] = $other;
$name_only_app       = static function () {
	return seed_application();
};
$by_address_app      = static function () {
	return seed_application( 'new', array(), array_merge( seeded_answers(), array( 'Name' => 'Another Faculty of the School' ) ) );
};

foreach ( array( false => 'setting off', true => 'setting on' ) as $on => $mode ) {
	// Rule 1: a member on the site refuses whichever key matched.
	reset_world();
	seed_school( $on, array( 'members' => array( 90 ) ) );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a name-only match on a settled school with a member is refused, and leaves no stamp, no account, no mail, no adoption row and the lock free",
		refused_press( $out, $app, 1 ),
		array( 'wpcpm_app_has_member', '', 0, array( array(), array() ), array( array(), array() ), false ) );
	ck( "$mode: and its message is the sentence the card gives",
		is_wp_error( $out ) ? $out->get_error_message() : $out,
		'This school already has members on the site, so an application cannot join it. Ask the applicant a question or reject the application; a member of the school, or an Administrator, can invite this person.' );

	reset_world();
	seed_school( $on, array( 'name' => 'A Differently Named School', 'contact' => 'contact@example.edu', 'members' => array( 90 ) ) );
	$app = $by_address_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a match by the contact address on a school with a member is refused the same way",
		refused_press( $out, $app, 1 ),
		array( 'wpcpm_app_has_member', '', 0, array( array(), array() ), array( array(), array() ), false ) );

	// Rule 2: settled, no member, and the address is not the school's contact.
	reset_world();
	seed_school( $on, array() );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a name-only match on a settled school with no members is refused as a name-only match",
		refused_press( $out, $app, 0 ),
		array( 'wpcpm_app_name_only', '', 0, array( array(), array() ), array( array(), array() ), false ) );
	ck( "$mode: with the card's sentence",
		is_wp_error( $out ) ? $out->get_error_message() : $out,
		'A school of this name is already a partner on the site, and this address is not its contact email. Ask the applicant a question or reject the application; a member of the school, or an Administrator, can invite this person.' );

	foreach ( array( 'a Confirmed stage alone' => array( 'status' => 'Not started' ), 'a settled agreement alone' => array( 'stage' => 'Under Review' ) ) as $why => $school ) {
		reset_world();
		seed_school( $on, $school );
		$app = $name_only_app();
		$out = WPCPM_Institution_Approval::approve( $app, 7 );
		ck( "$mode: $why refuses a name-only match", is_wp_error( $out ) ? $out->get_error_code() : $out, 'wpcpm_app_name_only' );
	}

	reset_world();
	seed_school( $on, array( 'contact' => ' Contact@Example.EDU ' ) );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: the same settled school matched by its contact address, trimmed and in another case, is adopted as today",
		is_array( $out ) ? array( $out['record'], $out['adopted'], count( $GLOBALS['attached'] ), count( $GLOBALS['invited'] ) ) : $out->get_error_code(),
		array( $other, true, 1, 1 ) );

	// Rule 3: a school from outreach, nobody on the site and nothing settled, is joined by its name alone.
	reset_world();
	seed_school( $on, array( 'stage' => 'First Contact Made', 'status' => '' ) );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a name-only match on a school with no members and no settled agreement is adopted as today",
		is_array( $out ) ? array( $out['record'], $out['adopted'], get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ) ) : $out->get_error_code(),
		array( $other, true, $other ) );

	reset_world();
	seed_school( $on, array( 'stage' => 'First Contact Made', 'status' => '', 'former' => array( 91 ) ) );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a school with a former member and no present one, matched by its name only, is refused as a name-only match",
		refused_press( $out, $app, 1 ),
		array( 'wpcpm_app_name_only', '', 0, array( array(), array() ), array( array(), array() ), false ) );

	reset_world();
	seed_school( $on, array( 'contact' => '' ) );
	$app = $name_only_app();
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a settled school with no contact address never matches the address, and is refused",
		is_wp_error( $out ) ? $out->get_error_code() : $out,
		'wpcpm_app_name_only' );

	// A resume: the account this approval attached on an earlier press is not a member that refuses it.
	reset_world();
	seed_school( $on, array( 'contact' => 'contact@example.edu' ) );
	unset( $GLOBALS['search_answer'] );
	$GLOBALS['search_answer'] = array();
	list( $app, $user )       = seed_stamped_account( $other );
	adopted_on_an_earlier_press( $app, $other );
	if ( ! $on ) {
		WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => 'Universidad Example', 'stage' => 'Confirmed', 'contact_email' => 'contact@example.edu', 'agreement' => array( 'status' => 'On file' ) ) ) );
		WPCPM_Institution_Agreement::rebuild( $other, array( 'status' => 'On file' ) );
	} else {
		WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => 'Universidad Example', 'stage' => 'Confirmed', 'contact_email' => 'contact@example.edu', 'agreement' => array( 'status' => 'On file' ) ) ) );
	}
	WPCPM_Institution_Members::attach( $user, $other, WPCPM_Institution_Members::HOW_APPROVED, 7 );
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resumed approval whose own attach already happened is not refused by its own member",
		is_array( $out ) ? array( $out['record'], $out['adopted'], $out['user_id'] ) : $out->get_error_code(),
		array( $other, true, $user ) );

	// And a resume is asked again: a member some other way since the earlier press refuses it, before the account step.
	reset_world();
	seed_school( $on, array( 'contact' => 'contact@example.edu', 'members' => array( 90 ) ) );
	$GLOBALS['search_answer'] = array();
	$app                      = seed_application( 'new', array( WPCPM_Institution_Application::META_RECORD => $other ) );
	adopted_on_an_earlier_press( $app, $other );
	if ( ! $on ) {
		WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => 'Universidad Example', 'stage' => 'Confirmed', 'contact_email' => 'contact@example.edu', 'agreement' => array( 'status' => 'On file' ) ) ) );
		WPCPM_Institution_Agreement::rebuild( $other, array( 'status' => 'On file' ) );
	}
	$GLOBALS['journal'] = array();
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resumed adoption of a school that has a member now is refused before the account step, the lock given back",
		array( is_wp_error( $out ) ? $out->get_error_code() : $out, array_values( array_intersect( $GLOBALS['journal'], array( 'user', 'attach', 'invite', 'audit' ) ) ), count( $GLOBALS['users'] ), get_option( WPCPM_Institution_Approval::lock_name( $app ) ) ),
		array( 'wpcpm_app_undone_member', array(), 1, false ) );
}

echo "\n-- a resumed approval that can no longer join its school is undone, and the application is open again --\n";

/**
 * An application whose earlier press adopted the school `seed_school()` put in place, and stopped: the record
 * stamped, the adoption written, the school's row and agreement option standing in both modes.
 *
 * @param int  $on          Whether the site keeps the record.
 * @param bool $with_account Whether the earlier press had made the applicant's account too.
 * @return array `array( $application_id, $user_id )`, the user 0 for none.
 */
function seed_resume( $on, $with_account ) {
	$other = $GLOBALS['other_id'];
	$row   = WPCPM_Institutions_Index::row( $other );
	if ( $with_account ) {
		list( $app, $user ) = seed_stamped_account( $other );
	} else {
		$app  = seed_application( 'new', array( WPCPM_Institution_Application::META_RECORD => $other ) );
		$user = 0;
	}
	adopted_on_an_earlier_press( $app, $other );
	if ( ! $on ) {
		$cells = $GLOBALS['search_answer'][0]['fields'];
		$row   = array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => $cells['Name'], 'stage' => $cells['Current Stage'], 'contact_email' => strtolower( $cells['Contact Email'] ), 'agreement' => array( 'status' => $cells['Agreement Status'] ) ) );
		WPCPM_Institution_Agreement::rebuild( $other, array( 'status' => $cells['Agreement Status'] ) );
	}
	WPCPM_Institutions_Index::insert( $row );
	$GLOBALS['journal'] = array();
	$GLOBALS['rebuilt'] = array();
	return array( $app, (int) $user );
}

/** What the world holds of the school and of the accounts, to compare before and after a press. */
function school_and_accounts() {
	return serialize( array( WPCPM_Institutions_Index::row( $GLOBALS['other_id'] ), WPCPM_Institution_Agreement::option( $GLOBALS['other_id'] ), $GLOBALS['members'], $GLOBALS['former'], $GLOBALS['users'], $GLOBALS['umeta'] ) );
}

foreach ( array( false => 'setting off', true => 'setting on' ) as $on => $mode ) {
	foreach ( array( 'no account yet' => false, 'an account made by the earlier press' => true ) as $why => $with_account ) {
		reset_world();
		seed_school( $on, array( 'contact' => 'contact@example.edu', 'members' => array( 90 ) ) );
		list( $app, $user ) = seed_resume( $on, $with_account );
		$before             = school_and_accounts();
		$out                = WPCPM_Institution_Approval::approve( $app, 7 );
		ck( "$mode, $why: a resumed adoption whose school gained a member is undone: its own code, the stamp gone, the event written, the school and the accounts as they were, no mail, no adoption row, the lock free, no longer half done",
			array(
				is_wp_error( $out ) ? $out->get_error_code() : $out,
				get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ),
				event_kinds( $app ),
				end( $GLOBALS['pmeta'][ $app ][ WPCPM_Institution_Application::META_EVENT ] )['note'] ?? null,
				school_and_accounts() === $before,
				array( $GLOBALS['mail_queue'], $GLOBALS['invited'], audit_kinds(), $GLOBALS['attached'] ),
				get_option( WPCPM_Institution_Approval::lock_name( $app ) ),
				WPCPM_Institution_Approval::is_half_done( $app ),
				(int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ),
			),
			array(
				$with_account ? 'wpcpm_app_undone_member_account' : 'wpcpm_app_undone_member',
				'',
				array( WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED, WPCPM_Institution_Approval::EVENT_JOIN_UNDONE ),
				$other,
				true,
				array( array(), array(), array(), array() ),
				false,
				false,
				$user,
			) );

		// A second press: the application is an ordinary one now, and the fresh hit refuses it, stamping nothing.
		$again = WPCPM_Institution_Approval::approve( $app, 7 );
		ck( "$mode, $why: a second press after it is refused as a fresh hit and stamps nothing",
			array( is_wp_error( $again ) ? $again->get_error_code() : $again, get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), school_and_accounts() === $before ),
			array( 'wpcpm_app_has_member', '', true ) );
	}

	reset_world();
	seed_school( $on, array() );
	list( $app, $user ) = seed_resume( $on, false );
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resumed adoption refused as name-only is undone the same way",
		array( is_wp_error( $out ) ? $out->get_error_code() : $out, get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), event_kinds( $app ), WPCPM_Institution_Approval::is_half_done( $app ), count( $GLOBALS['users'] ) ),
		array( 'wpcpm_app_undone_name_only', '', array( WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED, WPCPM_Institution_Approval::EVENT_JOIN_UNDONE ), false, 0 ) );

	reset_world();
	seed_school( $on, array() );
	list( $app, $user ) = seed_resume( $on, true );
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: and with an account made earlier it says so by its code, the user stamp kept",
		array( is_wp_error( $out ) ? $out->get_error_code() : $out, get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), (int) get_post_meta( $app, WPCPM_Institution_Application::META_USER, true ) ),
		array( 'wpcpm_app_undone_name_only_account', '', $user ) );

	// A resume the rule lets through is as today: the stamp stays, nothing is undone, the approval finishes.
	reset_world();
	seed_school( $on, array( 'contact' => 'contact@example.edu' ) );
	list( $app, $user ) = seed_resume( $on, true );
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resume the rule lets through is as today: the stamp kept, no undone event, approved on the school",
		array( is_array( $out ) ? array( $out['record'], $out['adopted'], $out['user_id'] ) : $out->get_error_code(), get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), event_kinds( $app ) ),
		array( array( $other, true, $user ), $other, array( WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED, WPCPM_Institution_Approval::EVENT_APPROVED ) ) );
}

echo "\n-- a resume whose own account already joined finishes; two presses for one school; the preview and the own account --\n";

foreach ( array( false => 'setting off', true => 'setting on' ) as $on => $mode ) {
	// The earlier press attached and invited the applicant's account and stopped at a later step; another member
	// arrived meanwhile. The join has happened: the resume finishes as before, nothing is undone.
	reset_world();
	seed_school( $on, array( 'members' => array( 90 ) ) );
	list( $app, $user ) = seed_resume( $on, true );
	WPCPM_Institution_Members::attach( $user, $other, WPCPM_Institution_Members::HOW_APPROVED, 7 );
	WPCPM_Mail::queue_invites( array( $user ) );
	$GLOBALS['invited'] = array();
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resume whose own account is already a member of the school finishes, whatever members it gained: approved, the stamp kept, nothing undone, no second invitation",
		array( is_array( $out ) ? array( $out['record'], $out['adopted'], $out['user_id'] ) : $out->get_error_code(), get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), event_kinds( $app ), $GLOBALS['invited'] ),
		array( array( $other, true, $user ), $other, array( WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED, WPCPM_Institution_Approval::EVENT_APPROVED ), array() ) );

	// The `_account` sentence is reached only for an account that truly belongs to no school: made, never attached.
	reset_world();
	seed_school( $on, array( 'members' => array( 90 ) ) );
	list( $app, $user ) = seed_resume( $on, true );
	$out                = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resume whose own account was made and never attached is undone, and the notice says the account belongs to no school, which is true of it",
		array( is_wp_error( $out ) ? $out->get_error_code() : $out, false !== strpos( is_wp_error( $out ) ? $out->get_error_message() : '', 'belongs to no school' ), isset( $GLOBALS['members'][ $user ] ) ),
		array( 'wpcpm_app_undone_member_account', true, false ) );

	// An account that has since become a member of another school belongs to one: the sentence about it is left out.
	reset_world();
	seed_school( $on, array( 'members' => array( 90 ) ) );
	list( $app, $user )          = seed_resume( $on, true );
	$GLOBALS['members'][ $user ] = 'recELSEWHERE00001';
	$out                         = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a resume whose own account has since joined another school is undone, and the notice says nothing of an account that belongs to no school",
		array( is_wp_error( $out ) ? $out->get_error_code() : $out, false !== strpos( is_wp_error( $out ) ? $out->get_error_message() : '', 'belongs to no school' ), get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), $GLOBALS['members'][ $user ] ),
		array( 'wpcpm_app_undone_member', false, '', 'recELSEWHERE00001' ) );

	// Point 5: a stamped application with its own account attached and no other member: the preview answers nothing,
	// and the press finishes.
	reset_world();
	seed_school( $on, array() );
	list( $app, $user ) = seed_resume( $on, true );
	WPCPM_Institution_Members::attach( $user, $other, WPCPM_Institution_Members::HOW_APPROVED, 7 );
	$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
	$preview                   = WPCPM_Institution_Approval::join_preview( $app );
	if ( ! $on ) {
		unset( $GLOBALS['extra_settings'] );
	}
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "$mode: a stamped application whose own account is a member: no preview (no line, no refusal), and the press finishes",
		array( $preview, is_array( $out ) ? $out['record'] : $out->get_error_code() ),
		array( null, $other ) );

	// Point 3: two presses for one school with nobody on the site. Between this press's search and its account step a
	// member arrives (the other press's): the rule asked again refuses, the stamp this press wrote is taken off.
	reset_world();
	seed_school( $on, array( 'stage' => 'First Contact Made', 'status' => '' ) );
	$app                  = $name_only_app();
	$GLOBALS['on_rebuild'] = static function () use ( $other ) {
		$GLOBALS['users'][95]   = new WP_User( 95, 'other.press@example.edu', 'otherpress' );
		$GLOBALS['members'][95] = $other;
	};
	$out = WPCPM_Institution_Approval::approve( $app, 7 );
	unset( $GLOBALS['on_rebuild'] );
	ck( "$mode: a member that appears between the search and the account step refuses the fresh join with the fresh-hit code: the stamp taken off, the join undone in the history, no account, no mail, no adoption row, the lock free",
		array(
			is_wp_error( $out ) ? $out->get_error_code() : $out,
			get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ),
			event_kinds( $app ),
			count( $GLOBALS['users'] ),
			array( $GLOBALS['mail_queue'], audit_kinds(), $GLOBALS['attached'] ),
			get_option( WPCPM_Institution_Approval::lock_name( $app ) ),
			WPCPM_Institution_Approval::is_half_done( $app ),
		),
		array( 'wpcpm_app_has_member', '', array( WPCPM_Institution_Approval::EVENT_RECORD_ADOPTED, WPCPM_Institution_Approval::EVENT_JOIN_UNDONE ), 1, array( array(), array(), array() ), false, false ) );
}
unset( $GLOBALS['extra_settings'] );

// A half-done approval of a school the application itself created is not a join: it is never undone.
reset_world();
$GLOBALS['create_answer'] = $institution;
$GLOBALS['attach_fails']  = 1;
$app                      = seed_application();
WPCPM_Institution_Approval::approve( $app, 7 );
$GLOBALS['members'][90]   = $institution;
$GLOBALS['users'][90]     = new WP_User( 90, 'member90@example.edu', 'member90' );
$out                      = WPCPM_Institution_Approval::approve( $app, 7 );
ck( 'a half-done approval of a school it created is finished as today, never undone, a member there or not',
	array( is_array( $out ) ? $out['record'] : $out->get_error_code(), get_post_meta( $app, WPCPM_Institution_Application::META_RECORD, true ), in_array( WPCPM_Institution_Approval::EVENT_JOIN_UNDONE, event_kinds( $app ), true ) ),
	array( $institution, $institution, false ) );
unset( $GLOBALS['extra_settings'] );

echo "\n-- the card's reading: one verdict for the card and the press --\n";

// With the setting off the card makes no read at all: no preview, nothing asked of Airtable or the index.
reset_world();
seed_school( false, array( 'members' => array( 90 ) ) );
$app                = $name_only_app();
$GLOBALS['journal'] = array();
ck( 'with the setting off join_preview() answers nothing and asks nothing', array( WPCPM_Institution_Approval::join_preview( $app ), $GLOBALS['journal'], $GLOBALS['searched'], $GLOBALS['fetched'] ), array( null, array(), array(), array() ) );

reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => rid( 'ELSEWHERE' ), 'name' => 'Another School', 'contact_email' => 'someone@example.test' ) ) );
ck( 'with the setting on and no school of this name or address, join_preview() answers nothing', WPCPM_Institution_Approval::join_preview( $name_only_app() ), null );

// Each state of the rule, read by the card and then pressed: the two answer alike, so they can never disagree.
$verdicts = array(
	'a member'                     => array( array( 'members' => array( 90 ) ), $name_only_app, 'name', 1, 'wpcpm_app_has_member' ),
	'two members, by the address'  => array( array( 'name' => 'A Differently Named School', 'contact' => 'contact@example.edu', 'members' => array( 90, 92 ) ), $by_address_app, 'email', 2, 'wpcpm_app_has_member' ),
	'settled, by the name'         => array( array(), $name_only_app, 'name', 0, 'wpcpm_app_name_only' ),
	'settled, by name and address' => array( array( 'contact' => 'contact@example.edu' ), $name_only_app, 'both', 0, '' ),
	'from outreach, by the name'   => array( array( 'stage' => 'First Contact Made', 'status' => '' ), $name_only_app, 'name', 0, '' ),
	'a former member'              => array( array( 'stage' => 'First Contact Made', 'status' => '', 'former' => array( 91 ) ), $name_only_app, 'name', 0, 'wpcpm_app_name_only' ),
);

foreach ( $verdicts as $why => $case ) {
	reset_world();
	seed_school( true, $case[0] );
	$app     = $case[1]();
	$preview = WPCPM_Institution_Approval::join_preview( $app );
	$out     = WPCPM_Institution_Approval::approve( $app, 7 );
	ck( "join_preview(), $why: the school, how it matched, its members, and the verdict the press then gives",
		array(
			is_array( $preview ) ? array( $preview['record'], $preview['by'], $preview['members'], $preview['refusal'], $preview['begun'] ) : $preview,
			is_wp_error( $out ) ? $out->get_error_code() : '',
		),
		array( array( $other, $case[2], $case[3], $case[4], false ), $case[4] ) );
}

// An approval begun earlier that took a school and stopped: the preview says so, with the verdict of its resume.
reset_world();
seed_school( true, array( 'contact' => 'contact@example.edu', 'members' => array( 90 ) ) );
list( $begun_app ) = seed_resume( true, false );
$preview           = WPCPM_Institution_Approval::join_preview( $begun_app );
ck( 'join_preview(), an approval begun earlier whose school gained a member: begun, and refused as the press would',
	is_array( $preview ) ? array( $preview['record'], $preview['refusal'], $preview['begun'] ) : $preview,
	array( $other, 'wpcpm_app_has_member', true ) );

reset_world();
seed_school( true, array( 'name' => 'Universidad  Example', 'stage' => '' ) );
$preview = WPCPM_Institution_Approval::join_preview( $name_only_app() );
ck( 'join_preview() carries the school\'s name and stage as the index holds them, and the reason in the card\'s words',
	is_array( $preview ) ? array( $preview['name'], $preview['stage'], $preview['reason'] ) : $preview,
	array( 'Universidad  Example', '', 'A school of this name is already a partner on the site, and this address is not its contact email. Ask the applicant a question or reject the application; a member of the school, or an Administrator, can invite this person.' ) );

reset_world();
seed_school( true, array( 'stage' => 'First Contact Made', 'status' => '' ) );
$preview = WPCPM_Institution_Approval::join_preview( $name_only_app() );
ck( 'and no reason when the press would join', is_array( $preview ) ? $preview['reason'] : $preview, '' );
unset( $GLOBALS['extra_settings'] );

// An earlier press adopted a school that neither key matches any more: the preview names it, matched by nothing.
reset_world();
$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
WPCPM_Institutions_Index::insert( array_merge( WPCPM_Institutions_Index::empty_row(), array( 'record_id' => $other, 'name' => 'Example Renamed Institute', 'stage' => 'First Contact Made', 'contact_email' => 'renamed@example.edu' ) ) );
$renamed_app = seed_application( 'new', array( WPCPM_Institution_Application::META_RECORD => $other ) );
adopted_on_an_earlier_press( $renamed_app, $other );
$preview = WPCPM_Institution_Approval::join_preview( $renamed_app );
ck( 'join_preview(), a stamped school no key matches any more: matched by nothing, and joined as the press would',
	is_array( $preview ) ? array( $preview['record'], $preview['by'], $preview['refusal'], $preview['begun'] ) : $preview,
	array( $other, '', '', true ) );
unset( $GLOBALS['extra_settings'] );

ck( 'matched_by(): the name folded, the address lowercase, both, or neither', array(
	WPCPM_Institution_Approval::matched_by( ' Universidad  EXAMPLE ', 'x@example.edu', 'universidad example', 'contact@example.edu' ),
	WPCPM_Institution_Approval::matched_by( 'Other', ' Contact@Example.edu ', 'universidad example', 'contact@example.edu' ),
	WPCPM_Institution_Approval::matched_by( 'Universidad Example', 'contact@example.edu', 'universidad example', 'CONTACT@example.edu' ),
	WPCPM_Institution_Approval::matched_by( 'Other', '', 'universidad example', '' ),
), array( 'name', 'email', 'both', '' ) );

// The outside review of the first fixes (ruling 6): the answers are read again under the lock, as the state is. An
// application edited between this request's first read and its lock is approved from what it holds now, with each
// read the table's and with this request holding its own copy of the application from before.
foreach ( array( 'each read the table\'s' => false, 'this request holding its own copy from before' => true ) as $how => $copy ) {
	reset_world();
	$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
	$GLOBALS['create_answer']  = $institution;
	$GLOBALS['meta_cache']     = $copy;
	$edited                    = seed_application();
	$GLOBALS['before_lock']    = static function () use ( $edited ) {
		$GLOBALS['pmeta'][ $edited ][ WPCPM_Institution_Application::META_FIELDS ] = array( array_merge( seeded_answers(), array( 'Name' => 'Example Institute', 'City' => 'Gdansk', 'Contact Email' => 'office@example.org' ) ) );
	};
	$made                      = WPCPM_Institution_Approval::approve( $edited, 7 );
	$row                       = WPCPM_Institutions_Index::row( $institution );
	ck( "Ruling 6: an application edited between the first read and the lock is approved from its answers as they are now: the school's name and city, and the account's address ($how)",
		array( is_array( $made ) ? $made['record'] : $made->get_error_code(), $row['name'] ?? null, $row['city'] ?? null, array_values( array_map( static function ( $user ) { return $user->user_email; }, $GLOBALS['users'] ) ) ),
		array( $institution, 'Example Institute', 'Gdansk', array( 'office@example.org' ) ) );

	reset_world();
	$GLOBALS['extra_settings'] = array( 'institutions_on_site' => true );
	$GLOBALS['create_answer']  = $institution;
	$GLOBALS['meta_cache']     = $copy;
	$emptied                   = seed_application();
	$GLOBALS['before_lock']    = static function () use ( $emptied ) {
		$GLOBALS['pmeta'][ $emptied ][ WPCPM_Institution_Application::META_FIELDS ] = array( array() );
	};
	$none                      = WPCPM_Institution_Approval::approve( $emptied, 7 );
	ck( "Ruling 6: and one whose answers were taken away meanwhile is refused: no school, no account, the lock given back ($how)",
		array( is_wp_error( $none ) ? $none->get_error_code() : $none, count( WPCPM_Institutions_Index::rows() ), count( $GLOBALS['users'] ), get_option( WPCPM_Institution_Approval::lock_name( $emptied ) ) ),
		array( 'wpcpm_app_fields', 0, 0, false ) );
}
$GLOBALS['meta_cache'] = false;

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
