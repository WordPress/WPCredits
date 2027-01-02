<?php
/**
 * The list of the site's changes for a way back (People release 2, task A30b; design 8.9, frame 4.21):
 * `wp wpcredits people_changes --since=<time>` prints, as CSV on standard output, every change the site made to the
 * students' and mentors' record since a time, for an Administrator to type into Airtable by hand.
 *
 * What is pinned here and why:
 *
 * - **`rows()` lists three kinds of history row and no other** (`enrollment_moved`, `enrollment_changed`,
 *   `mentor_rec_changed`): a fill's row, an import's row and a program's row are absent; a row at exactly `--since` is
 *   present, one a second before it is not; oldest first, the row's ID breaking a tie.
 * - **One line for each field a row names**: a move gives `state`, then `reason` and `note` when they are not empty; a
 *   `changed => true` field is printed as the record holds it now (a removed record too, an erased one as it is now
 *   blank); a pair as stored; any other value as it is, a list as JSON.
 * - **No sealed code is ever printed**, from the record now or from a row's own pair.
 * - **`by`** is the actor's login, "site" for the site itself, the ID for an account that is gone.
 * - **`csv()`** is the schools' export's own writer: byte order mark, line ends, a cell that starts a formula guarded.
 * - **`command()`** reads `--since` as digits or a UTC time that reads back to itself, else says one sentence, and
 *   prints the CSV whole. Nothing is written on the server: the class holds no call that opens or writes a file, and
 *   the temporary folder, the working folder and the plugin's folders are the same after a run as before it.
 * - **Nothing is hooked, nothing is written, nothing asks the mode or the freeze**; the wiring is the loader's, the
 *   uninstall's and the command's, with the docblock the plan gives.
 *
 * The audit, `WPCPM_Enrollments` and `WPCPM_Mentor_Records` are the real classes, on post stand-ins in the shape of
 * `bin/test-enrollments.php`'s (rows and records are posts and post meta).
 *
 * Run from the plugin root:  php bin/test-people-changes.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require_once __DIR__ . '/stubs/all-post-meta.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['posts']      = array();
$GLOBALS['pmeta']      = array();
$GLOBALS['users']      = array();
$GLOBALS['calls']      = array();
$GLOBALS['wp_cli']     = array();
$GLOBALS['next_id']    = 100;
$GLOBALS['last_query'] = array();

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

class WP_Post {
	public $ID            = 0;
	public $post_type     = 'post';
	public $post_status   = 'draft';
	public $post_title    = '';
	public $post_name     = '';
	public $post_author   = '0';
	public $post_content  = '';
	public $post_date_gmt = '0000-00-00 00:00:00';
}

/** The command's own stand-in: every line and error it is given, in order. */
class WP_CLI {
	public static function line( $message ) {
		$GLOBALS['wp_cli'][] = 'line: ' . $message;
	}

	public static function error( $message ) {
		$GLOBALS['wp_cli'][] = 'error: ' . $message;
	}

	public static function get_config( $key = null ) {
		return false;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', (string) $text ) );
}

function sanitize_textarea_field( $text ) {
	return trim( (string) $text );
}

function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}

function wp_slash( $value ) {
	return $value;
}

function wp_unslash( $value ) {
	return $value;
}

function get_post( $id ) {
	return is_object( $id ) ? $id : ( $GLOBALS['posts'][ (int) $id ] ?? null );
}

function get_post_meta( $id, $key = '', $single = false ) {
	if ( '' === $key ) { return wpcpm_test_all_meta( $id ); }
	$rows = $GLOBALS['pmeta'][ (int) $id ][ $key ] ?? array();

	return $single ? ( array() === $rows ? '' : $rows[0] ) : $rows;
}

function update_post_meta( $id, $key, $value ) {
	$GLOBALS['calls'][]                 = 'update_post_meta';
	$GLOBALS['pmeta'][ (int) $id ][ $key ] = array( $value );

	return true;
}

function add_post_meta( $id, $key, $value, $unique = false ) {
	$GLOBALS['calls'][]                   = 'add_post_meta';
	$GLOBALS['pmeta'][ (int) $id ][ $key ][] = $value;

	return true;
}

function delete_post_meta( $id, $key, $value = '' ) {
	$GLOBALS['calls'][] = 'delete_post_meta';
	unset( $GLOBALS['pmeta'][ (int) $id ][ $key ] );

	return true;
}

function wp_update_post( $postarr, $wp_error = false ) {
	$GLOBALS['calls'][] = 'wp_update_post';

	return (int) $postarr['ID'];
}

function wp_insert_post( $postarr, $wp_error = false ) {
	$GLOBALS['calls'][] = 'wp_insert_post';

	return 0;
}

function get_userdata( $id ) {
	return $GLOBALS['users'][ (int) $id ] ?? false;
}

/**
 * The query, stood in as far as `rows()` and the stores' lookups reach it: type, statuses, one meta pair, a meta query
 * of `IN`, `EXISTS` or equal clauses, a date query on `post_date_gmt` (`after`, `inclusive`), the order and the
 * fields. The last query asked is kept, for the check that says what was asked.
 */
function get_posts( $args = array() ) {
	// The query of the history rows is the one `rows()` is read by; the stores' own lookups come between.
	if ( 'wpcpm_audit_entry' === ( $args['post_type'] ?? '' ) ) {
		$GLOBALS['last_query'] = $args;
	}

	$out                   = array();

	foreach ( $GLOBALS['posts'] as $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}

		if ( isset( $args['post_status'] ) && ! in_array( $post->post_status, (array) $args['post_status'], true ) ) {
			continue;
		}

		if ( isset( $args['meta_key'] ) && ! in_array( (string) ( $args['meta_value'] ?? '' ), array_map( 'strval', get_post_meta( $post->ID, $args['meta_key'], false ) ), true ) ) {
			continue;
		}

		$holds = true;

		foreach ( (array) ( $args['meta_query'] ?? array() ) as $clause ) {
			$have  = get_post_meta( $post->ID, $clause['key'], false );
			$match = false;

			foreach ( $have as $one ) {
				if ( 'IN' === ( $clause['compare'] ?? '' ) ) {
					$match = $match || in_array( $one, (array) $clause['value'], true );
				} elseif ( 'EXISTS' === ( $clause['compare'] ?? '' ) ) {
					$match = true;
				} else {
					$match = $match || $one === $clause['value'];
				}
			}

			$holds = $holds && $match;
		}

		foreach ( (array) ( $args['date_query'] ?? array() ) as $clause ) {
			$at    = strtotime( $post->post_date_gmt . ' UTC' );
			$after = strtotime( $clause['after'] . ' UTC' );

			$holds = $holds && ( ! empty( $clause['inclusive'] ) ? $at >= $after : $at > $after );
		}

		if ( $holds ) {
			$out[] = $post;
		}
	}

	$by_date = isset( $args['orderby'] ) && is_array( $args['orderby'] ) && isset( $args['orderby']['date'] );

	usort(
		$out,
		static function ( $a, $b ) use ( $by_date ) {
			$when = $by_date ? strcmp( $a->post_date_gmt, $b->post_date_gmt ) : 0;

			return 0 !== $when ? $when : $a->ID - $b->ID;
		}
	);

	if ( 'ids' === ( $args['fields'] ?? '' ) ) {
		$out = array_map(
			static function ( $post ) {
				return $post->ID;
			},
			$out
		);
	}

	return $out;
}

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';

// A temporary folder of its own, asked for before PHP reads where that is: the shared one is written by every suite that
// runs at the same time, and a list of it is no proof about this class.
$own_tmp = rtrim( (string) ( getenv( 'TMPDIR' ) ?: '/tmp' ), '/' ) . '/wpcpm-people-changes-' . getmypid();
mkdir( $own_tmp );
putenv( 'TMPDIR=' . $own_tmp );
register_shutdown_function( static function () use ( $own_tmp ) { @rmdir( $own_tmp ); } );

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

$class_file = WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-changes.php';

if ( ! file_exists( $class_file ) ) {
	ck( 'the class file exists', false, true );
	printf( "\n%d FAILED (%d checks)\n", $fails, $total );
	exit( 1 );
}

require_once $class_file;

// ---------------------------------------------------------------------------------------------------------------------
// Fixtures: invented people, one enrollment and one mentor record each way, and the history rows about them.
// ---------------------------------------------------------------------------------------------------------------------

const SINCE = 1798423200; // 2026-12-28 02:00:00 UTC.

$enr_a = 'enrSITE0000000001'; // A moved enrollment, its name patched.
$enr_b = 'recSTUA000000000A'; // An enrollment kept from Airtable, graduated, with a sealed code.
$enr_c = 'enrERASED00000001'; // An erased enrollment.
$enr_d = 'enrREMOVED0000001'; // A removed enrollment.
$mnt_a = 'mntMENTOR00000001'; // A mentor record.

$GLOBALS['users'][7]  = (object) array( 'ID' => 7, 'user_login' => 'admin.example' );
$GLOBALS['users'][8]  = (object) array( 'ID' => 8, 'user_login' => 'second.example' );

/** A record post with its meta, the way the stores keep it. */
function make_post( $type, $status, array $meta ) {
	$id               = $GLOBALS['next_id']++;
	$post             = new WP_Post();
	$post->ID         = $id;
	$post->post_type  = $type;
	$post->post_status = $status;

	$GLOBALS['posts'][ $id ] = $post;

	foreach ( $meta as $key => $value ) {
		// The Airtable IDs of an enrollment are one meta row each; every other value is one row.
		$GLOBALS['pmeta'][ $id ][ $key ] = '_wpcpm_enr_airtable' === $key ? (array) $value : array( $value );
	}

	return $id;
}

$p_a = make_post(
	'wpcpm_enrollment',
	'private',
	array(
		'_wpcpm_enr_key'      => $enr_a,
		'_wpcpm_enr_name'     => "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe",
		'_wpcpm_enr_airtable' => array( 'students:recSTUDENTS000001', 'reports:recREPORTS0000001', 'feedback:recFEEDBACK000001' ),
	)
);
$p_b = make_post(
	'wpcpm_enrollment',
	'private',
	array(
		'_wpcpm_enr_key'        => $enr_b,
		'_wpcpm_enr_name'       => 'Graduate Example',
		'_wpcpm_enr_graduation' => array(
			'date'     => '2026-12-20',
			'code_day' => '2026-12-21',
			'code'     => 'CODE-MARKER',
		),
		'_wpcpm_enr_airtable'   => array( 'reports:' . $enr_b ),
	)
);
$p_c = make_post(
	'wpcpm_enrollment',
	'private',
	array(
		'_wpcpm_enr_key'  => $enr_c,
		'_wpcpm_enr_name' => '',
	)
);
$p_d = make_post(
	'wpcpm_enrollment',
	WPCPM_People_Keys::STATUS_REMOVED,
	array(
		'_wpcpm_enr_key'  => $enr_d,
		'_wpcpm_enr_name' => 'Removed Example',
	)
);
$p_m = make_post(
	'wpcpm_mentor_rec',
	'private',
	array(
		'_wpcpm_mrec_key'      => $mnt_a,
		'_wpcpm_mrec_hours'    => '6',
		'_wpcpm_mrec_airtable' => 'recMNT00000000001',
	)
);

/**
 * A history row, written the way the audit's stores leave one: a private post of its type, its meta, its time.
 *
 * @param int    $at     When, a Unix time (UTC).
 * @param string $kind   The kind.
 * @param string $meta   The key meta the row is listed by.
 * @param string $key    The record's key.
 * @param array  $data   The row's data.
 * @param int    $actor  The account, 0 for the site.
 * @param string $ground The ground.
 * @return int The row's ID.
 */
function add_row( $at, $kind, $meta, $key, array $data, $actor = 0, $ground = 'system' ) {
	$id                = make_post(
		WPCPM_Institution_Audit::POST_TYPE,
		'private',
		array(
			WPCPM_Institution_Audit::META_KIND   => $kind,
			$meta                                => $key,
			WPCPM_Institution_Audit::META_ACTOR  => $actor,
			WPCPM_Institution_Audit::META_GROUND => $ground,
			WPCPM_Institution_Audit::META_DATA   => $data,
		)
	);
	$post              = $GLOBALS['posts'][ $id ];
	$post->post_date_gmt = gmdate( 'Y-m-d H:i:s', $at );

	return $id;
}

$E = WPCPM_Institution_Audit::META_ENROLLMENT;
$M = WPCPM_Institution_Audit::META_MENTOR_REC;

// Written out of their order, so the order the list comes in is the list's own.
$row_name    = add_row( 1798430100, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'name' => array( 'changed' => true ) ), 0, 'system' );
$row_move    = add_row(
	1798430000,
	WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED,
	$E,
	$enr_a,
	array(
		'from'   => 'enrolled',
		'to'     => 'dropped_out',
		'reason' => 'Moved away',
	),
	7,
	'manager'
);
$row_hours   = add_row( 1798430200, WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, $M, $mnt_a, array( 'hours' => array( 'from' => '4', 'to' => '6' ) ), 8, 'manager' );
// The mentor fill's own row: of the changing kind, its data the fields it filled and their hash (no writer of the site's
// own writes a `fields` key). Airtable already holds what it filled, so it is left out, as the switch's stamps leave it.
$row_mfill   = add_row( 1798430250, WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, $M, $mnt_a, array( 'fields' => array( 'name', 'hours' ), 'fill_hash' => 'MFILL-HASH' ), 0, 'system' );
// The notes import's own mentor row: of the changing kind, its data the two counts it brought over. Airtable holds
// those notes already, so it is left out, as its enrollment twin (`enrollment_imported`) is.
$row_mnotes  = add_row( 1798430260, WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED, $M, $mnt_a, array( 'notes' => 3, 'comments' => 1 ), 7, 'manager' );
$row_fill    = add_row( 1798430300, WPCPM_Institution_Audit::KIND_ENROLLMENT_FILLED, $E, $enr_a, array( 'fields' => array( 'name' ), 'fill_hash' => 'abc' ), 0, 'system' );
$row_import  = add_row( 1798430310, WPCPM_Institution_Audit::KIND_ENROLLMENT_IMPORTED, $E, $enr_a, array( 'imported' => true ), 0, 'system' );
$row_program = add_row( 1798430320, WPCPM_Institution_Audit::KIND_PEOPLE_FROZEN, WPCPM_Institution_Audit::META_PROGRAM, 'program', array( 'on' => true ), 7, 'manager' );
$row_before  = add_row( 1798423199, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'made' => 'before-the-time' ), 0, 'system' );
$row_exact   = add_row( 1798423200, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'made' => 'registration' ), 0, 'system' );
$row_grad    = add_row( 1798430400, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_b, array( 'graduation' => array( 'changed' => true ) ), 7, 'manager' );
$row_gpair   = add_row(
	1798430500,
	WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
	$E,
	$enr_b,
	array(
		'graduation' => array(
			'from' => array( 'date' => '2026-12-19', 'code' => 'CODE-MARKER' ),
			'to'   => array( 'date' => '2026-12-20', 'code' => 'CODE-MARKER' ),
		),
	),
	7,
	'manager'
);
$row_gone    = add_row( 1798430600, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'account' => false, 'form3' => array( 'a' => 1, 'b' => 'Źdźbło' ) ), 99, 'manager' );
$row_note    = add_row(
	1798430700,
	WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED,
	$E,
	$enr_a,
	array(
		'from'   => 'dropped_out',
		'to'     => 'enrolled',
		'reason' => '',
		'note'   => 'Came back',
	),
	7,
	'manager'
);
$row_tie_1   = add_row( 1798430800, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'retained' => 'first' ), 0, 'system' );
$row_tie_0   = add_row( 1798430800, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_a, array( 'retained' => 'second' ), 0, 'system' );
$row_removed = add_row( 1798430900, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_d, array( 'name' => array( 'changed' => true ) ), 7, 'manager' );
$row_erased  = add_row(
	1798431000,
	WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED,
	$E,
	$enr_c,
	array( 'name' => array( 'from' => 'Ola Eraseme', 'to' => 'Ola Erasedtwo' ) ),
	7,
	'manager'
);
$row_erased_now = add_row( 1798431100, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, $E, $enr_c, array( 'name' => array( 'changed' => true ) ), 7, 'manager' );

// The privacy eraser blanks the words of the row it names (the audit's own `erase_values()`), and the record's name.
ck( 'the audit blanks the erased row\'s name', WPCPM_Institution_Audit::erase_values( $row_erased, array( 'name' ) ), true );

$GLOBALS['calls'] = array();
$rows             = WPCPM_People_Changes::rows( SINCE );

/** The lines of one field of the rows, as `from` > `to` by key. */
function lines_for( array $rows, $key, $field = null ) {
	return array_values(
		array_filter(
			$rows,
			static function ( $line ) use ( $key, $field ) {
				return $line['key'] === $key && ( null === $field || $line['field'] === $field );
			}
		)
	);
}

/** The lines written at one time. */
function lines_at( array $rows, $when ) {
	return array_values(
		array_filter(
			$rows,
			static function ( $line ) use ( $when ) {
				return $line['when'] === $when;
			}
		)
	);
}

echo "=== rows(): the kinds, the time, the order ===\n";

ck( 'rows() answers lines of exactly the nine columns', array_unique( array_map( 'array_keys', $rows ), SORT_REGULAR ), array( array( 'when', 'kind', 'key', 'airtable', 'field', 'from', 'to', 'by', 'ground' ) ) );
ck( 'only the three kinds are listed', array_values( array_unique( array_column( $rows, 'kind' ) ) ), array( 'enrollment_changed', 'enrollment_moved', 'mentor_rec_changed' ) );
ck( 'the query asks the audit rows of the three kinds from the time, inclusive, on the GMT date, oldest first, in one query', array(
	$GLOBALS['last_query']['post_type'],
	$GLOBALS['last_query']['meta_query'][0]['key'],
	$GLOBALS['last_query']['meta_query'][0]['value'],
	$GLOBALS['last_query']['date_query'][0],
	$GLOBALS['last_query']['orderby'],
), array(
	'wpcpm_audit_entry',
	'_wpcpm_log_kind',
	array( 'enrollment_moved', 'enrollment_changed', 'mentor_rec_changed' ),
	array( 'column' => 'post_date_gmt', 'after' => '2026-12-28 02:00:00', 'inclusive' => true ),
	array( 'date' => 'ASC', 'ID' => 'ASC' ),
) );
ck( 'a move of an enrollment from enrolled to dropped_out with a reason gives two lines, state and reason', array_map(
	static function ( $l ) {
		return array( $l['when'], $l['kind'], $l['key'], $l['field'], $l['from'], $l['to'], $l['by'], $l['ground'] );
	},
	lines_at( lines_for( $rows, $enr_a ), '2026-12-28 03:53:20' )
), array(
	array( '2026-12-28 03:53:20', 'enrollment_moved', $enr_a, 'state', 'enrolled', 'dropped_out', 'admin.example', 'manager' ),
	array( '2026-12-28 03:53:20', 'enrollment_moved', $enr_a, 'reason', '', 'Moved away', 'admin.example', 'manager' ),
) );
ck( 'a move with a note and no reason gives the state line and the note line, no empty reason line', array_map(
	static function ( $l ) {
		return array( $l['field'], $l['from'], $l['to'] );
	},
	lines_at( $rows, '2026-12-28 04:05:00' )
), array(
	array( 'state', 'dropped_out', 'enrolled' ),
	array( 'note', '', 'Came back' ),
) );
ck( 'a patch of the name gives the name the record holds now, from empty', array_map(
	static function ( $l ) {
		return array( $l['field'], $l['from'], $l['to'], $l['by'], $l['ground'] );
	},
	lines_at( $rows, '2026-12-28 03:55:00' )
), array( array( 'name', '', "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe", 'site', 'system' ) ) );
ck( 'a mentor record\'s hours give the pair as stored, with the mentor\'s Airtable ID', array_map(
	static function ( $l ) {
		return array( $l['kind'], $l['key'], $l['airtable'], $l['field'], $l['from'], $l['to'], $l['by'] );
	},
	lines_for( $rows, $mnt_a )
), array( array( 'mentor_rec_changed', $mnt_a, 'recMNT00000000001', 'hours', '4', '6', 'second.example' ) ) );
ck( 'an enrollment line names the students, reports and feedback IDs in that order, joined by a space', lines_for( $rows, $enr_a, 'name' )[0]['airtable'], 'recSTUDENTS000001 recREPORTS0000001 recFEEDBACK000001' );
ck( 'an enrollment with one Airtable ID names only that one', lines_for( $rows, $enr_b, 'graduation' )[0]['airtable'], $enr_b );
ck( 'an enrollment with none names none', lines_for( $rows, $enr_c )[0]['airtable'], '' );
ck( 'a mentor fill\'s row (its data holds the fields it filled) is absent, as the switch leaves it out', array_values( array_filter( $rows, static function ( $l ) { return 'MFILL-HASH' === $l['to'] || 'fields' === $l['field'] || 'fill_hash' === $l['field']; } ) ), array() );
ck( 'the notes import\'s mentor row (its data two counts, notes and comments) is absent', array_values( array_filter( $rows, static function ( $l ) { return in_array( $l['field'], array( 'notes', 'comments' ), true ); } ) ), array() );
ck( 'an enrollment_filled row is absent', array_filter( $rows, static function ( $l ) { return 'abc' === $l['to']; } ), array() );
ck( 'an enrollment_imported row and a program\'s row are absent', array_filter( $rows, static function ( $l ) { return 'imported' === $l['field'] || 'on' === $l['field']; } ), array() );
ck( 'a row a second before the time is absent', array_filter( $rows, static function ( $l ) { return 'before-the-time' === $l['to']; } ), array() );
ck( 'a row at exactly the time is present, first', array( $rows[0]['when'], $rows[0]['field'], $rows[0]['to'] ), array( '2026-12-28 02:00:00', 'made', 'registration' ) );
ck( 'the order is oldest first, the row\'s ID breaking a tie', array_values( array_map( static function ( $l ) { return $l['to']; }, lines_for( $rows, $enr_a, 'retained' ) ) ), array( 'first', 'second' ) );
ck( 'the times never go back', array_column( $rows, 'when' ) === ( function () use ( $rows ) { $w = array_column( $rows, 'when' ); sort( $w ); return $w; } )(), true );
ck( 'every row is listed from a later time on, and none before it', array_values( array_unique( array_column( WPCPM_People_Changes::rows( 1798430800 ), 'when' ) ) )[0], '2026-12-28 04:06:40' );
ck( 'rows() writes nothing: no post, no meta, no row', array_filter( $GLOBALS['calls'], static function ( $c ) { return in_array( $c, array( 'wp_insert_post', 'wp_update_post', 'add_post_meta', 'update_post_meta', 'delete_post_meta' ), true ); } ), array() );

echo "\n=== The values: a list, true and false, a gone account, a removed and an erased record ===\n";

$gone = lines_for( $rows, $enr_a, 'account' );
ck( 'an account that is gone is printed as its ID; a false value is written as false', array( $gone[0]['by'], $gone[0]['to'] ), array( '99', 'false' ) );
ck( 'a list is written as JSON, its letters readable', lines_for( $rows, $enr_a, 'form3' )[0]['to'], '{"a":1,"b":"Źdźbło"}' );
ck( 'a removed record\'s name is printed as it holds now', lines_for( $rows, $enr_d, 'name' )[0]['to'], 'Removed Example' );
$erased = lines_for( $rows, $enr_c, 'name' );
ck( 'an erased enrollment\'s patched name prints an empty from and an empty to', array_map( static function ( $l ) { return array( $l['from'], $l['to'] ); }, $erased ), array( array( '', '' ), array( '', '' ) ) );
ck( 'no line holds a word of the erased row', array_filter( $rows, static function ( $l ) { return false !== strpos( implode( '|', $l ), 'Eraseme' ) || false !== strpos( implode( '|', $l ), 'Erasedtwo' ); } ), array() );
ck( 'a record the store does not hold prints an empty value now', array_map(
	static function ( $l ) {
		return $l['to'];
	},
	( function () {
		add_row( 1798431200, WPCPM_Institution_Audit::KIND_ENROLLMENT_CHANGED, WPCPM_Institution_Audit::META_ENROLLMENT, 'enrNOSUCHONE00001', array( 'name' => array( 'changed' => true ) ), 0, 'system' );

		return lines_for( WPCPM_People_Changes::rows( SINCE ), 'enrNOSUCHONE00001' );
	} )()
), array( '' ) );

echo "\n=== The sealed code is never printed ===\n";

$grad = lines_for( $rows, $enr_b, 'graduation' );
ck( 'a graduation changed: its to holds the date and the code day and no code', $grad[0]['to'], '{"date":"2026-12-20","code_day":"2026-12-21"}' );
ck( 'a graduation\'s own pair has its code taken out of both sides', array( $grad[1]['from'], $grad[1]['to'] ), array( '{"date":"2026-12-19"}', '{"date":"2026-12-20"}' ) );
ck( 'no line and no csv holds CODE-MARKER', array(
	array_filter( $rows, static function ( $l ) { return false !== strpos( implode( '|', $l ), 'CODE-MARKER' ); } ),
	false !== strpos( WPCPM_People_Changes::csv( $rows ), 'CODE-MARKER' ),
), array( array(), false ) );

echo "\n=== csv() ===\n";

$names = array( '=HYPERLINK(1)', "\u{0179}d\u{017A}b\u{0142}o \u{0141}\u{0105}kowe", "O'Brien, Jr.", 'Ana "Ann" Example' );
$lines = array();

foreach ( $names as $name ) {
	$lines[] = array(
		'when'     => '2026-12-28 02:00:00',
		'kind'     => 'enrollment_changed',
		'key'      => $enr_a,
		'airtable' => '',
		'field'    => 'name',
		'from'     => '',
		'to'       => $name,
		'by'       => 'site',
		'ground'   => 'system',
	);
}

$csv    = WPCPM_People_Changes::csv( $lines );
$parsed = array_map( static function ( $line ) {
		return str_getcsv( $line, ',', '"', '' );
	}, explode( "\r\n", rtrim( substr( $csv, 3 ), "\r\n" ) ) );

ck( 'the file starts with the byte order mark and the header, line ends CRLF', array( substr( $csv, 0, 3 ), $parsed[0], substr( $csv, -2 ) ), array( "\xEF\xBB\xBF", array( 'When (UTC)', 'Kind', 'Key', 'Airtable IDs', 'Field', 'From', 'To', 'By', 'Ground' ), "\r\n" ) );
ck( 'a name that starts a formula is guarded as the export guards it', $parsed[1][6], WPCPM_Institution_Export::cell( '=HYPERLINK(1)' ) );
ck( 'the guard is the apostrophe', $parsed[1][6], "'=HYPERLINK(1)" );
ck( 'the other three names come back byte for byte', array( $parsed[2][6], $parsed[3][6], $parsed[4][6] ), array( $names[1], $names[2], $names[3] ) );
ck( 'one line for each row and the header', count( $parsed ), 5 );
ck( 'no rows give the header alone', WPCPM_People_Changes::csv( array() ), WPCPM_Institution_Export::csv( array( array( 'When (UTC)', 'Kind', 'Key', 'Airtable IDs', 'Field', 'From', 'To', 'By', 'Ground' ) ) ) );

echo "\n=== A row its writer did not finish (eraser fix 7b) ===\n";

// A history row stopped after its kind and before its data is unfinished: it gives no line, where a move would read
// from nothing to nothing. Taken out again after, so nothing below sees it.
$row_cut = add_row( 1798437777, WPCPM_Institution_Audit::KIND_ENROLLMENT_MOVED, $E, $enr_a, array(), 7, 'manager' );
unset( $GLOBALS['pmeta'][ $row_cut ][ WPCPM_Institution_Audit::META_DATA ] );
ck( 'a move row with its kind and no data gives no line', lines_at( WPCPM_People_Changes::rows( SINCE ), '2026-12-28 06:02:57' ), array() );
unset( $GLOBALS['posts'][ $row_cut ], $GLOBALS['pmeta'][ $row_cut ] );

echo "\n=== command() ===\n";

/** Run the command and answer what it said. */
function run_command( array $assoc ) {
	$GLOBALS['wp_cli'] = array();
	WPCPM_People_Changes::command( array(), $assoc );

	return $GLOBALS['wp_cli'];
}

/** Every file and folder under the paths, with its size and time, for the before and after of a run. */
function disk_listing( array $paths ) {
	$seen = array();

	foreach ( $paths as $path ) {
		if ( ! is_dir( $path ) || ! is_readable( $path ) ) {
			continue;
		}

		// A folder the suite may not open (on a CI runner, /tmp holds the system's own) is passed over, not thrown on:
		// no file the command wrote could be in it.
		$walker = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD );

		foreach ( $walker as $file ) {
			// A link is recorded by where it points: one that points nowhere (a browser leaves such in the temp
			// folder) has no size to read.
			if ( $file->isLink() ) {
				$seen[ $file->getPathname() ] = 'link:' . readlink( $file->getPathname() );
				continue;
			}

			// The suite's own temporary folder may hold the run's lock files of PHP itself; the CSV is what is looked for.
			try {
				$seen[ $file->getPathname() ] = $file->isDir() ? 'dir' : $file->getSize() . '@' . $file->getMTime();
			} catch ( RuntimeException $gone ) {
				// A file another process removed while the folder was read.
				unset( $gone );
			}
		}
	}

	ksort( $seen );

	return $seen;
}

$watched = array( $own_tmp, getcwd(), WPCPM_PLUGIN_DIR . 'includes', WPCPM_PLUGIN_DIR . 'bin/fixtures', WPCPM_PLUGIN_DIR . 'docs' );
$before  = disk_listing( $watched );
$said    = run_command( array( 'since' => '2026-12-28 02:00' ) );
$after   = disk_listing( $watched );

ck( 'with --since="2026-12-28 02:00" one line is printed, the header first', array( 1, 0 === strpos( $said[0], 'line: ' . "\xEF\xBB\xBF" . '"When (UTC)",Kind,Key,"Airtable IDs",Field,From,To,By,Ground' ) ), array( count( $said ), true ) );
ck( 'what is printed is the csv of the rows, whole', $said, array( 'line: ' . WPCPM_People_Changes::csv( WPCPM_People_Changes::rows( SINCE ) ) ) );
ck( 'the temporary folder PHP writes to is this suite\'s own', realpath( sys_get_temp_dir() ), realpath( $own_tmp ) );
ck( 'no file was written anywhere the suite looks: the temporary folder, the working folder, the plugin\'s folders',
	array( array_diff_assoc( $after, $before ), array_diff_assoc( $before, $after ) ), array( array(), array() ) );
ck( 'with seconds, a time that reads back to itself is taken', run_command( array( 'since' => '2026-12-28 02:00:00' ) ), $said );
ck( 'with digits, a Unix time is taken', run_command( array( 'since' => '1798423200' ) ), $said );
ck( 'a later time lists fewer lines', strlen( run_command( array( 'since' => '1798431000' ) )[0] ) < strlen( $said[0] ), true );
ck( 'a time with nothing after it prints the header alone', run_command( array( 'since' => '2999-01-01 00:00' ) ), array( 'line: ' . WPCPM_Institution_Export::csv( array( array( 'When (UTC)', 'Kind', 'Key', 'Airtable IDs', 'Field', 'From', 'To', 'By', 'Ground' ) ) ) ) );

$sentence = array( 'error: Give the time to list from, in UTC: --since="2026-12-28 02:00".' );

foreach ( array( 'tomorrow', '2026-12-28', '2026-02-30 10:00', '2026-12-28 02:00:60', '2026-12-28T02:00', '2026-12-28 02:00 UTC', ' 1798423200', '17984232.5', '-1', '', '1e9' ) as $bad ) {
	ck( 'since=' . var_export( $bad, true ) . ' says the one sentence, and prints no list', run_command( array( 'since' => $bad ) ), $sentence );
}

ck( 'no --since says the sentence', run_command( array() ), $sentence );
ck( '--since given as a flag with no value says the sentence', run_command( array( 'since' => true ) ), $sentence );
ck( 'a list given as the value says the sentence', run_command( array( 'since' => array( '1' ) ) ), $sentence );

echo "\n=== Off: no hook, no write, no file, no mode ===\n";

$reflection = new ReflectionClass( 'WPCPM_People_Changes' );
$public     = array();

foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
	$public[] = $method->getName();
}

sort( $public );
ck( 'the public face is command(), csv() and rows(), all static, and there is no init()', array( $public, $reflection->hasMethod( 'init' ), $reflection->isFinal() ), array( array( 'command', 'csv', 'rows' ), false, true ) );
ck( 'rows() and csv() and command() are static', array( $reflection->getMethod( 'rows' )->isStatic(), $reflection->getMethod( 'csv' )->isStatic(), $reflection->getMethod( 'command' )->isStatic() ), array( true, true, true ) );

$source = (string) file_get_contents( $class_file );
$called = array();

foreach ( token_get_all( $source ) as $i => $token ) {
	if ( is_array( $token ) && T_STRING === $token[0] ) {
		$called[] = strtolower( $token[1] );
	}
}

$writers = array( 'fopen', 'fwrite', 'fputs', 'fputcsv', 'fprintf', 'file_put_contents', 'tmpfile', 'tempnam', 'touch', 'mkdir', 'rename', 'copy', 'unlink', 'rmdir', 'chmod', 'splfileobject', 'wp_filesystem', 'wp_tempnam', 'wp_mkdir_p', 'readfile', 'fpassthru', 'header', 'file' );
ck( 'the class calls nothing that opens or writes a file', array_values( array_intersect( $writers, $called ) ), array() );
ck( 'the class hooks nothing and sets no option, no meta, no post', array_values( array_intersect( array( 'add_action', 'add_filter', 'update_option', 'add_option', 'delete_option', 'update_post_meta', 'add_post_meta', 'delete_post_meta', 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'wp_schedule_event', 'wp_schedule_single_event', 'register_post_type' ), $called ) ), array() );
ck( 'the class asks neither the mode nor the freeze nor the lock', array_values( array_intersect( array( 'wpcpm_people_switch', 'wpcpm_people_freeze', 'wpcpm_lock', 'wpcpm_people_guard' ), $called ) ), array() );
ck( 'the class does not touch the output but through WP_CLI::line()', array( substr_count( $source, 'WP_CLI::line(' ), preg_match( '/\b(echo|print|printf|var_dump|print_r)\b/', preg_replace( '/\/\*.*?\*\/|\/\/[^\n]*/s', '', $source ) ) ), array( 1, 0 ) );

$users_of_class = array();

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WPCPM_PLUGIN_DIR . 'includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && false !== strpos( (string) file_get_contents( $file->getPathname() ), 'WPCPM_People_Changes' ) ) {
		$users_of_class[] = substr( $file->getPathname(), strlen( WPCPM_PLUGIN_DIR . 'includes/' ) );
	}
}

sort( $users_of_class );
ck( 'no file under includes/ names the class but its own and the command\'s wrapper', $users_of_class, array( 'class-wpcpm-cli.php', 'modules/class-wpcpm-people-changes.php' ) );

echo "\n=== The wiring ===\n";

$loader      = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'wpcredits-program-manager.php' );
$uninstall   = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'uninstall.php' );
$loader_line = "require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-changes.php';";
$switch_line = "require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';";
$unin_line   = "require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-changes.php';";
$unin_switch = "require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-switch.php';";

ck( 'the loader requires the class once, after the people switch\'s', array( substr_count( $loader, $loader_line ), strpos( $loader, $loader_line ) > strpos( $loader, $switch_line ) ), array( 1, true ) );
ck( 'the uninstall requires the class once, after the people switch\'s', array( substr_count( $uninstall, $unin_line ), strpos( $uninstall, $unin_line ) > strpos( $uninstall, $unin_switch ) ), array( 1, true ) );
ck( 'the loader never calls an init() of the class', false !== strpos( $loader, 'WPCPM_People_Changes::init' ), false );

$cli = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php' );
$doc = <<<'DOC'
	/**
	 * Print every change the site made to the students' and mentors' record since a time, as CSV, for typing into Airtable after a way back.
	 *
	 * ## OPTIONS
	 *
	 * --since=<time>
	 * : The time to list from, in UTC, as "2026-12-28 02:00", or a Unix time.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_changes --since="2026-12-28 02:00" > changes.csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_changes( $args, $assoc_args ) {
		WPCPM_People_Changes::command( (array) $args, (array) $assoc_args );
	}
DOC;

ck( 'the command is beside people_freeze, its docblock and body word for word', array( substr_count( $cli, $doc ), strpos( $cli, $doc ) > strpos( $cli, 'public function people_freeze(' ) ), array( 1, true ) );

printf( "\n%s (%d checks)\n", 0 === $fails ? 'ALL PASSED' : $fails . ' FAILED', $total );
exit( 0 === $fails ? 0 : 1 );
