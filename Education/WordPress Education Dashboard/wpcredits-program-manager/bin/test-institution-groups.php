<?php
/**
 * WPCPM_Institution_Groups: which institution a school record is part of, and the one map every count reads.
 *
 * What is pinned here and why:
 *
 * - A record with no value stands alone: its key is its own record ID, its name its own.
 * - A department of an institution that has a record takes that record's key and name. Two departments of an
 *   institution that has no record share one key and one name, however each spelled it.
 * - One level only, read as well as written: a value that names the record itself, a record the index does not
 *   hold, a record that is itself part of another, or a loop reads as standing alone. A stored value that makes no
 *   sense must never break a count.
 * - A row written before the value existed has no such key and reads as standing alone.
 * - `clean()` turns what the field posts into the value to store, or a refusal with a code: itself, a record that
 *   is part of another, a record that has departments of its own, a value that is nothing, a name too long. A name
 *   typed that differs from an institution on record only by case, accents or spaces becomes that institution and
 *   is never made twice.
 * - `choices()` offers a record every institution it may be part of: no entry for itself, none for a department.
 * - `drop_kept_figures()` drops the four kept answers that count institutions, and nothing else.
 *
 * The groups class and the institutions index are the real classes. WordPress is an options table and a transient
 * table in two arrays; `remove_accents()` is a stand-in that knows the letters used here.
 *
 * Every school here is invented: the names hold "Example" and the record IDs hold no small letter after `rec`.
 *
 * Run from the plugin root:  php bin/test-institution-groups.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['opts']       = array();
$GLOBALS['transients'] = array();

class WP_Error {
	public $code    = '';
	public $message = '';
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function number_format_i18n( $n ) { return (string) $n; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_cache_get( $key, $group = '' ) { return false; }
function wp_cache_set( $key, $value, $group = '' ) { return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['transients'] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function remove_accents( $s ) { return strtr( (string) $s, array( 'ó' => 'o', 'é' => 'e', 'ü' => 'u', 'á' => 'a' ) ); }

class WPCPM_Mentors_Sync {
	public static function is_record_id( $value ) {
		return (bool) preg_match( '/^rec[A-Za-z0-9]{14}$/', trim( (string) $value ) );
	}
}

class WPCPM_Institution_Agreement {
	const STAGE_CONFIRMED = 'Confirmed';
	const STAGE_ORDER     = array( 'First Contact Made', 'Call Scheduled', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Agreement Sent', 'Confirmed', 'Student' );
	const TERMINAL_STAGES = array( 'Not Moving Forward', 'SPAM', 'Revisit Later' );
}

// The four classes whose kept answers count institutions, at their one constant.
class WPCPM_Program_Stats { const TRANSIENT = 'wpcpm_program_stats_2'; }
class WPCPM_Program_Figures_Feed { const TRANSIENT = 'wpcpm_program_figures_feed_3'; }
class WPCPM_Partner_Places_Feed { const TRANSIENT = 'wpcpm_partner_places_feed'; }
class WPCPM_Mentor_Impact { const TRANSIENT = 'wpcpm_mentor_impact'; }

require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
// The shared parts: the words of a department's line are drawn with them.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       expected: ' . var_export( $expected, true ) . "\n";
		echo '       actual:   ' . var_export( $actual, true ) . "\n";
	}
}

/** The code of a refusal, or the value itself. */
function code_of( $value ) { return is_wp_error( $value ) ? $value->get_error_code() : $value; }

/** A school's row: its name and the value it holds. `null` for a row written before the value existed. */
function school( $name, $part_of = '' ) {
	$row = array_merge( WPCPM_Institutions_Index::empty_row(), array( 'name' => $name, 'stage' => 'Confirmed' ) );

	if ( null === $part_of ) {
		unset( $row['part_of'] );
	} else {
		$row['part_of'] = $part_of;
	}

	return $row;
}

/** Put rows in the index as the site stores it, and drop the request's copies. */
function hold( array $rows ) {
	foreach ( $rows as $id => $row ) {
		$rows[ $id ]['record_id'] = $id;
	}

	$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ] = array( 'v' => WPCPM_Institutions_Index::VERSION, 'read' => 1, 'rows' => $rows );
	WPCPM_Institutions_Index::forget_cached();
	WPCPM_Institution_Groups::forget();
}

const COLLEGE     = 'recAAAAAAAAAAAAAA';
const ARTS        = 'recBBBBBBBBBBBBBB';
const CITY_ARTS   = 'recCCCCCCCCCCCCCC';
const CITY_SCI    = 'recDDDDDDDDDDDDDD';
const ITSELF      = 'recEEEEEEEEEEEEEE';
const ORPHAN      = 'recFFFFFFFFFFFFFF';
const CHAIN       = 'recGGGGGGGGGGGGGG';
const OLD_ROW     = 'recHHHHHHHHHHHHHH';
const LOOP_ONE    = 'recIIIIIIIIIIIIII';
const LOOP_TWO    = 'recJJJJJJJJJJJJJJ';
const STALE_TOP   = 'recKKKKKKKKKKKKKK';
const UNDER_STALE = 'recLLLLLLLLLLLLLL';
const NAMELESS    = 'recMMMMMMMMMMMMMM';
const BLANK_NAME  = 'recNNNNNNNNNNNNNN';
const NOT_HELD    = 'recZZZZZZZZZZZZZZ';

$rows = array(
	COLLEGE     => school( 'Example College ' ),
	ARTS        => school( 'Example College, Arts', COLLEGE ),
	CITY_ARTS   => school( 'Example City College, Arts', 'name:Example City College' ),
	CITY_SCI    => school( 'Example City College, Science', 'name:example  CITY cóllege' ),
	ITSELF      => school( 'Example Self', ITSELF ),
	ORPHAN      => school( 'Example Orphan', NOT_HELD ),
	CHAIN       => school( 'Example Chain', ARTS ),
	OLD_ROW     => school( 'Example Old Row', null ),
	LOOP_ONE    => school( 'Example Loop One', LOOP_TWO ),
	LOOP_TWO    => school( 'Example Loop Two', LOOP_ONE ),
	STALE_TOP   => school( 'Example Stale Top', NOT_HELD ),
	UNDER_STALE => school( 'Example Under Stale', STALE_TOP ),
	NAMELESS    => school( '', COLLEGE ),
	BLANK_NAME  => school( 'Example Blank Name', 'name:   ' ),
);

echo "=== of_rows(): the map ===\n";

$map = WPCPM_Institution_Groups::of_rows( $rows );

ck( 'every row given is in the map', array_keys( $map ), array_keys( $rows ) );
ck( 'a record with no value stands alone, under its own name, trimmed', $map[ COLLEGE ], array( 'key' => COLLEGE, 'name' => 'Example College', 'part' => false ) );
ck( 'a department of a record takes its key and its name', $map[ ARTS ], array( 'key' => COLLEGE, 'name' => 'Example College', 'part' => true ) );
ck( 'a department of a kept name: the key is the name folded', $map[ CITY_ARTS ]['key'], 'name:example city college' );
ck( 'two spellings of one kept name share one key', $map[ CITY_SCI ]['key'], $map[ CITY_ARTS ]['key'] );
ck( 'and one name, the one the smallest record ID holds', array( $map[ CITY_ARTS ]['name'], $map[ CITY_SCI ]['name'] ), array( 'Example City College', 'Example City College' ) );
ck( 'both are parts', array( $map[ CITY_ARTS ]['part'], $map[ CITY_SCI ]['part'] ), array( true, true ) );

foreach ( array(
	'itself'                         => ITSELF,
	'a record the index does not hold' => ORPHAN,
	'a record that is part of another' => CHAIN,
	'a loop, one side'               => LOOP_ONE,
	'a loop, the other side'         => LOOP_TWO,
	'a kept name of spaces only'     => BLANK_NAME,
) as $what => $id ) {
	ck( 'a value naming ' . $what . ' reads as standing alone', array( $map[ $id ]['key'], $map[ $id ]['part'] ), array( $id, false ) );
}

ck( 'a row written before the value existed stands alone', $map[ OLD_ROW ], array( 'key' => OLD_ROW, 'name' => 'Example Old Row', 'part' => false ) );
ck( 'a stale value on the institution does not cost it its departments', $map[ UNDER_STALE ], array( 'key' => STALE_TOP, 'name' => 'Example Stale Top', 'part' => true ) );
ck( 'the institution with the stale value stands alone itself', $map[ STALE_TOP ]['part'], false );
ck( 'a department with no name of its own still has its institution\'s', $map[ NAMELESS ], array( 'key' => COLLEGE, 'name' => 'Example College', 'part' => true ) );
ck( 'no rows, no map', WPCPM_Institution_Groups::of_rows( array() ), array() );
ck( 'a row that is no array is left out', WPCPM_Institution_Groups::of_rows( array( COLLEGE => 'x' ) ), array() );

$nameless_top = WPCPM_Institution_Groups::of_rows(
	array(
		COLLEGE => school( '  ' ),
		ARTS    => school( 'Example College, Arts', COLLEGE ),
	)
);
// An institution's record with no name is no institution to be part of: its department stands alone, so every figure
// and every public list agrees on it (the outside review of the departments build, 29 December 2026).
ck( 'an institution record with no name: the department stands alone, under its own name', $nameless_top[ ARTS ], array( 'key' => ARTS, 'name' => 'Example College, Arts', 'part' => false ) );

// A kept name that a record carries is that record: departments linked by name before the institution had a record of
// its own, and departments linked to the record after, are one institution (the same review).
$later = WPCPM_Institution_Groups::of_rows(
	array(
		COLLEGE   => school( ' Example  CITY cóllege ' ),
		CITY_ARTS => school( 'Example City College, Arts', 'name:Example City College' ),
		CITY_SCI  => school( 'Example City College, Science', COLLEGE ),
	)
);
ck( 'a kept name a record carries is that record', $later[ CITY_ARTS ], array( 'key' => COLLEGE, 'name' => 'Example  CITY cóllege', 'part' => true ) );
ck( 'so a department linked by name and one linked to the record share one key', $later[ CITY_SCI ]['key'], $later[ CITY_ARTS ]['key'] );
ck( 'and the record itself is no department', $later[ COLLEGE ], array( 'key' => COLLEGE, 'name' => 'Example  CITY cóllege', 'part' => false ) );
$two_carry = WPCPM_Institution_Groups::of_rows(
	array(
		CITY_SCI  => school( 'Example City College' ),
		COLLEGE   => school( 'Example City College' ),
		CITY_ARTS => school( 'Example City College, Arts', 'name:Example City College' ),
	)
);
ck( 'two records carry the name: the smallest record ID is the institution', $two_carry[ CITY_ARTS ]['key'], COLLEGE );
$carried_by_part = WPCPM_Institution_Groups::of_rows(
	array(
		COLLEGE   => school( 'Example City College', 'name:Example Group' ),
		CITY_ARTS => school( 'Example City College, Arts', 'name:Example City College' ),
	)
);
ck( 'a record that is itself a department does not take the name', $carried_by_part[ CITY_ARTS ], array( 'key' => 'name:example city college', 'name' => 'Example City College', 'part' => true ) );
$own_name = WPCPM_Institution_Groups::of_rows( array( CITY_ARTS => school( 'Example City College', 'name:Example City College' ) ) );
ck( 'a department that carries its institution\'s name is not part of itself', $own_name[ CITY_ARTS ], array( 'key' => 'name:example city college', 'name' => 'Example City College', 'part' => true ) );
hold(
	array(
		COLLEGE   => school( 'Example City College' ),
		CITY_ARTS => school( 'Example City College, Arts', 'name:Example City College' ),
		OLD_ROW   => school( 'Example Old Row' ),
	)
);
$later_choices = WPCPM_Institution_Groups::choices( OLD_ROW );
ck( 'the list offers the institution once, as its record, when a record carries a kept name', array( $later_choices[ COLLEGE ] ?? null, isset( $later_choices['name:Example City College'] ) ), array( 'Example City College', false ) );
ck( 'the department\'s card shows the record', WPCPM_Institution_Groups::stored_of( CITY_ARTS ), COLLEGE );
ck( 'and the record lists the department', WPCPM_Institution_Groups::members( COLLEGE ), array( COLLEGE, CITY_ARTS ) );
hold( $rows );

echo "\n=== The map of the index ===\n";

hold( $rows );

ck( 'map() is of_rows() of the index', WPCPM_Institution_Groups::map(), $map );
ck( 'key_of() a department', WPCPM_Institution_Groups::key_of( ARTS ), COLLEGE );
ck( 'key_of() a record the index does not hold is the ID itself', WPCPM_Institution_Groups::key_of( NOT_HELD ), NOT_HELD );
ck( 'key_of() nothing is nothing', WPCPM_Institution_Groups::key_of( '' ), '' );
ck( 'name_of() a department is its institution\'s name', WPCPM_Institution_Groups::name_of( ARTS, 'x' ), 'Example College' );
ck( 'name_of() a record that stands alone is the name handed over', WPCPM_Institution_Groups::name_of( COLLEGE, 'As the caller has it' ), 'As the caller has it' );
ck( 'name_of() a record the index does not hold is the name handed over', WPCPM_Institution_Groups::name_of( NOT_HELD, 'Example Elsewhere' ), 'Example Elsewhere' );
ck( 'members(): the institution\'s own record first, then by name', WPCPM_Institution_Groups::members( COLLEGE ), array( COLLEGE, NAMELESS, ARTS ) );
ck( 'members() of a kept name', WPCPM_Institution_Groups::members( 'name:example city college' ), array( CITY_ARTS, CITY_SCI ) );
ck( 'members() of a record that stands alone is itself', WPCPM_Institution_Groups::members( OLD_ROW ), array( OLD_ROW ) );
ck( 'members() of nothing known', WPCPM_Institution_Groups::members( NOT_HELD ), array() );
$links = method_exists( 'WPCPM_Institution_Groups', 'links' ) ? WPCPM_Institution_Groups::links( WPCPM_Institutions_Index::rows() ) : array();
ck( 'links(): every record of the rows, in their order', array_keys( $links ), array_keys( WPCPM_Institutions_Index::rows() ) );
$same = true;
foreach ( $links as $id => $link ) {
	$same = $same && WPCPM_Institution_Groups::stored_of( $id ) === $link['part_of'] && array_values( array_diff( WPCPM_Institution_Groups::members( $id ), array( (string) $id ) ) ) === $link['departments'];
}
ck( 'links(): of each, what stored_of() says it is part of and what members() says is part of it, in one pass', array( $same, $links[ COLLEGE ] ?? null, $links[ CITY_SCI ] ?? null, $links[ ITSELF ] ?? null ), array( true, array( 'part_of' => '', 'departments' => array( NAMELESS, ARTS ) ), array( 'part_of' => 'name:Example City College', 'departments' => array() ), array( 'part_of' => '', 'departments' => array() ) ) );
ck( 'links(): what is no row is left out, and no rows are no links', array( WPCPM_Institution_Groups::links( array( COLLEGE => 'not a row' ) ), WPCPM_Institution_Groups::links( array() ) ), array( array(), array() ) );
ck( 'stored_of() a department of a record', WPCPM_Institution_Groups::stored_of( ARTS ), COLLEGE );
ck( 'stored_of() a department of a kept name is the name as kept', WPCPM_Institution_Groups::stored_of( CITY_SCI ), 'name:Example City College' );
ck( 'stored_of() a value that makes no sense is nothing', array( WPCPM_Institution_Groups::stored_of( ITSELF ), WPCPM_Institution_Groups::stored_of( ORPHAN ), WPCPM_Institution_Groups::stored_of( CHAIN ) ), array( '', '', '' ) );
ck( 'label() of a record', WPCPM_Institution_Groups::label( COLLEGE ), 'Example College' );
ck( 'label() of a kept name is the name as kept', WPCPM_Institution_Groups::label( 'name:EXAMPLE city college' ), 'Example City College' );
ck( 'label() of a name nobody holds yet is the name', WPCPM_Institution_Groups::label( 'name:Example New Institute' ), 'Example New Institute' );
ck( 'label() of nothing, and of a record not held', array( WPCPM_Institution_Groups::label( '' ), WPCPM_Institution_Groups::label( NOT_HELD ) ), array( '', '' ) );

// The map follows the index within one request: a change of the rows is a new map without being told.
$changed                       = $rows;
$changed[ OLD_ROW ]['part_of'] = COLLEGE;
foreach ( $changed as $id => $row ) {
	$changed[ $id ]['record_id'] = $id;
}
$GLOBALS['opts'][ WPCPM_Institutions_Index::OPT_NAME ]['rows'] = $changed;
WPCPM_Institutions_Index::forget_cached();
ck( 'the map follows the index when its rows change', WPCPM_Institution_Groups::key_of( OLD_ROW ), COLLEGE );
hold( $rows );

echo "\n=== choices() ===\n";

$choices = WPCPM_Institution_Groups::choices( OLD_ROW );

ck( 'no entry for the record itself', isset( $choices[ OLD_ROW ] ), false );
ck( 'no entry for a department', array( isset( $choices[ ARTS ] ), isset( $choices[ CITY_ARTS ] ), isset( $choices[ UNDER_STALE ] ) ), array( false, false, false ) );
ck( 'no entry for a record with no name', isset( $choices[ NAMELESS ] ), false );
ck( 'an entry for a record that stands alone', $choices[ COLLEGE ] ?? null, 'Example College' );
ck( 'one entry for a kept name, however many hold it', array_keys( array_filter( array_keys( $choices ), static function ( $key ) { return 0 === strpos( (string) $key, 'name:' ); } ) ) ? array_values( array_filter( array_keys( $choices ), static function ( $key ) { return 0 === strpos( (string) $key, 'name:' ); } ) ) : array(), array( 'name:Example City College' ) );
ck( 'the kept name\'s label', $choices['name:Example City College'] ?? null, 'Example City College' );
ck( 'sorted by name, whatever the case', array_values( $choices ), array( 'Example Blank Name', 'Example Chain', 'Example City College', 'Example College', 'Example Loop One', 'Example Loop Two', 'Example Orphan', 'Example Self', 'Example Stale Top' ) );
ck( 'a department is offered its own institution', isset( WPCPM_Institution_Groups::choices( ARTS )[ COLLEGE ] ), true );

echo "\n=== clean() ===\n";

ck( 'nothing clears', WPCPM_Institution_Groups::clean( '', ARTS ), '' );
ck( 'spaces are nothing', WPCPM_Institution_Groups::clean( '   ', ARTS ), '' );
ck( 'a record that stands alone is kept as its ID', WPCPM_Institution_Groups::clean( COLLEGE, OLD_ROW ), COLLEGE );
ck( 'itself is refused', code_of( WPCPM_Institution_Groups::clean( OLD_ROW, OLD_ROW ) ), 'wpcpm_part_of_self' );
ck( 'a record that is part of another is refused', code_of( WPCPM_Institution_Groups::clean( ARTS, OLD_ROW ) ), 'wpcpm_part_of_level' );
ck( 'and the refusal names it', false !== strpos( WPCPM_Institution_Groups::clean( ARTS, OLD_ROW )->get_error_message(), 'Example College, Arts' ), true );
ck( 'a record with departments cannot be part of another', code_of( WPCPM_Institution_Groups::clean( OLD_ROW, COLLEGE ) ), 'wpcpm_part_of_has_parts' );
ck( 'nor of a new name', code_of( WPCPM_Institution_Groups::clean( 'new:Example Group', COLLEGE ) ), 'wpcpm_part_of_has_parts' );
ck( 'but it can be told to stand alone', WPCPM_Institution_Groups::clean( '', COLLEGE ), '' );
ck( 'a record the index does not hold is refused', code_of( WPCPM_Institution_Groups::clean( NOT_HELD, OLD_ROW ) ), 'wpcpm_part_of_unknown' );
ck( 'anything else is refused', code_of( WPCPM_Institution_Groups::clean( 'something', OLD_ROW ) ), 'wpcpm_part_of_unknown' );
ck( 'a new name with no letters is refused', code_of( WPCPM_Institution_Groups::clean( 'new:   ', OLD_ROW ) ), 'wpcpm_part_of_unknown' );
ck( 'a new name is kept as typed, its spaces as one', WPCPM_Institution_Groups::clean( 'new:  Example   New Institute ', OLD_ROW ), 'name:Example New Institute' );
ck( 'a kept name posted back is kept', WPCPM_Institution_Groups::clean( 'name:Example City College', OLD_ROW ), 'name:Example City College' );
ck( 'a new name that is a record\'s, by case, accents and spaces, becomes that record', WPCPM_Institution_Groups::clean( 'new:  EXAMPLE  cóllege ', OLD_ROW ), COLLEGE );
ck( 'a new name that is a kept name, by case, becomes the name as kept', WPCPM_Institution_Groups::clean( 'new:example CITY college', OLD_ROW ), 'name:Example City College' );
ck( 'a new name that is the record\'s own is refused as itself', code_of( WPCPM_Institution_Groups::clean( 'new:example old row', OLD_ROW ) ), 'wpcpm_part_of_self' );
ck( 'a new name that is a department\'s is refused as one level only', code_of( WPCPM_Institution_Groups::clean( 'new:Example College, Arts', OLD_ROW ) ), 'wpcpm_part_of_level' );
ck( 'a name of 200 characters is kept', WPCPM_Institution_Groups::clean( 'new:' . str_repeat( 'x', 200 ), OLD_ROW ), 'name:' . str_repeat( 'x', 200 ) );
ck( 'a name of 201 characters is refused', code_of( WPCPM_Institution_Groups::clean( 'new:' . str_repeat( 'x', 201 ), OLD_ROW ) ), 'wpcpm_part_of_long' );
ck( 'the limit is in letters, not bytes', WPCPM_Institution_Groups::clean( 'new:' . str_repeat( 'ż', 200 ), OLD_ROW ), 'name:' . str_repeat( 'ż', 200 ) );
ck( 'a record whose own value is stale can be an institution', WPCPM_Institution_Groups::clean( STALE_TOP, OLD_ROW ), STALE_TOP );
ck( 'a record in a loop cannot', code_of( WPCPM_Institution_Groups::clean( LOOP_ONE, OLD_ROW ) ), 'wpcpm_part_of_level' );
ck( 'what is no string is nothing', WPCPM_Institution_Groups::clean( array( 'x' ), OLD_ROW ), '' );

echo "\n=== drop_kept_figures() ===\n";

foreach ( array( 'wpcpm_program_stats_2', 'wpcpm_program_figures_feed_3', 'wpcpm_partner_places_feed', 'wpcpm_mentor_impact', 'wpcpm_something_else' ) as $name ) {
	set_transient( $name, 'kept', 60 );
}
WPCPM_Institution_Groups::drop_kept_figures();
ck( 'the four kept answers that count institutions are gone, and no other', array_keys( $GLOBALS['transients'] ), array( 'wpcpm_something_else' ) );


echo "\n=== The line under a department's name ===\n";

$long_inst = 'Example ' . str_repeat( 'W', 40 ) . ' & <Sons> University';
hold(
	array(
		COLLEGE   => school( 'Example College ' ),
		ARTS      => school( 'Example College, Arts', COLLEGE ),
		CITY_ARTS => school( 'Example City College, Arts', 'name:Example City College' ),
		OLD_ROW   => school( 'Example Old Row', null ),
		ORPHAN    => school( 'Example Orphan', NOT_HELD ),
		STALE_TOP => school( $long_inst ),
		CHAIN     => school( 'Example Long Department', STALE_TOP ),
		NAMELESS  => school( '' ),
		ITSELF    => school( 'Example Under No Name', NAMELESS ),
	)
);
$words = static function ( $id, $stored = null ) {
	return method_exists( 'WPCPM_Institution_Groups', 'part_words' ) ? WPCPM_Institution_Groups::part_words( $id, $stored ) : null;
};
$line  = static function ( $id, $stored = null ) {
	return method_exists( 'WPCPM_Institution_Groups', 'part_line' ) ? WPCPM_Institution_Groups::part_line( $id, $stored ) : null;
};
ck( 'part_words(): a department of a record, and of a kept name', array( $words( ARTS ), $words( CITY_ARTS ) ), array( 'Part of Example College', 'Part of Example City College' ) );
ck( 'part_words(): nothing for the institution itself, a record that stands alone, a value that makes no sense, a lead key, a record the site does not hold and no key at all', array( $words( COLLEGE ), $words( OLD_ROW ), $words( ORPHAN ), $words( 'lead-12' ), $words( NOT_HELD ), $words( '' ), $words( array( ARTS ) ) ), array( '', '', '', '', '', '', '' ) );
ck( 'part_words(): the name is escaped, and a long word in it can break', $words( CHAIN ), 'Part of Example ' . implode( '<wbr>', str_split( str_repeat( 'W', 40 ), 10 ) ) . ' &amp; &lt;Sons&gt; University' );
ck( 'part_words(): an institution with no name gives no line', $words( ITSELF ), '' );
ck( 'part_words(): with the stored value handed over the map is not asked: a record, a kept name, nothing', array( $words( 'recQQQQQQQQQQQQQQ', COLLEGE ), $words( 'recQQQQQQQQQQQQQQ', 'name:Example City College' ), $words( ARTS, '' ) ), array( 'Part of Example College', 'Part of Example City College', '' ) );
ck( 'part_line(): the words as a cell\'s second line, or nothing', array( $line( ARTS ), $line( COLLEGE ), $line( OLD_ROW, COLLEGE ) ), array( ' <span class="wpcpm-ui-cell__sub">Part of Example College</span>', '', ' <span class="wpcpm-ui-cell__sub">Part of Example College</span>' ) );

echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
exit( $fail ? 1 : 0 );
