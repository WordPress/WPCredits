<?php
/**
 * The report form as the list of what it asks for: runs, states, markup and layout cases.
 *
 * Run from the plugin root:  php bin/test-report-proofs.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts']        = array();
$GLOBALS['umeta']       = array();
$GLOBALS['attachments'] = array();
$GLOBALS['filters']     = array();
$GLOBALS['uid']         = 0;
$GLOBALS['caps']        = false;

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = '' ) {
		$this->code    = $c;
		$this->message = $m;
		$this->data    = $d;
	}
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data( $c = '' ) { return $this->data; }
}

class WP_User {
	public $ID = 0, $display_name = '';
	public function __construct( $id = 0, $name = '' ) {
		$this->ID           = (int) $id;
		$this->display_name = (string) $name;
	}
	public function exists() { return $this->ID > 0; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function _x( $s, $c, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_html( $s ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s, $p = null ) { return trim( (string) $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function absint( $v ) { return abs( (int) $v ); }
function add_action() {}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ (string) $tag ][] = $cb; }
function apply_filters( $tag, $value, ...$rest ) {
	foreach ( $GLOBALS['filters'][ (string) $tag ] ?? array() as $cb ) {
		$value = $cb( $value, ...$rest );
	}
	return $value;
}
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function number_format_i18n( $n, $d = 0 ) { return (string) round( (float) $n, (int) $d ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ] ); return true; }
function get_user_meta( $id, $k, $single = false ) { return $GLOBALS['umeta'][ (int) $id ][ $k ] ?? ''; }
function update_user_meta( $id, $k, $v ) { $GLOBALS['umeta'][ (int) $id ][ $k ] = $v; return true; }
function delete_user_meta( $id, $k ) { unset( $GLOBALS['umeta'][ (int) $id ][ $k ] ); return true; }
function wp_slash( $v ) { return $v; }
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function is_user_logged_in() { return (int) $GLOBALS['uid'] > 0; }
function current_user_can( $cap ) { return (bool) $GLOBALS['caps']; }
function is_admin() { return false; }
function wp_create_nonce( $a = -1 ) { return 'nonce-' . (string) $a; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $echo = true ) {
	$field = sprintf( '<input type="hidden" name="%s" value="%s" />', esc_attr( $n ), esc_attr( wp_create_nonce( $a ) ) );
	if ( $echo ) {
		echo $field;
	}
	return $field;
}
function checked( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? ' checked="checked"' : '';
	if ( $echo ) {
		echo $r;
	}
	return $r;
}
function selected( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? " selected='selected'" : '';
	if ( $echo ) {
		echo $r;
	}
	return $r;
}
function wp_get_attachment_url( $id ) { return $GLOBALS['attachments'][ (int) $id ] ?? ''; }
function wp_get_attachment_image_url( $id, $size = 'thumbnail' ) { return $GLOBALS['attachments'][ (int) $id ] ?? ''; }

// The shared parts ask for their sheet and script as they are drawn.
function wp_style_is( $h, $l = 'enqueued' ) { return true; }
function wp_script_is( $h, $l = 'enqueued' ) { return true; }
function wp_enqueue_script( $h ) {}
function wp_enqueue_style( $h ) {}

require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-settings.php';
require_once __DIR__ . '/../includes/class-wpcpm-flash.php';
require_once __DIR__ . '/../includes/class-wpcpm-form-errors.php';
require_once __DIR__ . '/../includes/class-wpcpm-field-value.php';
require_once __DIR__ . '/../includes/class-wpcpm-image-upload.php';
require_once __DIR__ . '/../includes/class-wpcpm-icons.php';
require_once __DIR__ . '/../includes/class-wpcpm-ui.php';
require_once __DIR__ . '/../includes/class-wpcpm-program.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-students-sync.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-people-keys.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-mentor-calls.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-student-report-form.php';

$fail = 0;
$n    = 0;

function ck( $label, $got, $want ) {
	global $fail, $n;
	++$n;
	if ( $got === $want ) {
		echo "ok   $label\n";
		return;
	}
	++$fail;
	echo "FAIL $label\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}

function reset_flash_cache() {
	$prop = new ReflectionProperty( 'WPCPM_Flash', 'taken' );
	if ( PHP_VERSION_ID < 80100 ) {
		$prop->setAccessible( true );
	}
	$prop->setValue( null, array() );
}

function render_report( WP_User $student, array $program, bool $proofs = false ) {
	reset_flash_cache();
	ob_start();
	if ( $proofs ) {
		WPCPM_Student_Report_Form::render( $student, $program, '', true );
	} else {
		WPCPM_Student_Report_Form::render( $student, $program );
	}
	return (string) ob_get_clean();
}

function extract_names( string $html ): array {
	preg_match_all( '/\bname="([^"]+)"/', $html, $m );
	$names = $m[1];
	sort( $names );
	return $names;
}

function extract_hidden_inputs( string $html ): array {
	preg_match_all( '/<input\b[^>]*type="hidden"[^>]*>/', $html, $m );
	return $m[0];
}

function extract_forms( string $html ): array {
	preg_match_all( '/<form\b[^>]*>/', $html, $m );
	return $m[0];
}

function keep_case( string $name, string $report_html ): void {
	if ( function_exists( 'wpcpm_layout_keep' ) ) {
		// The view's own chrome: render_module()'s wrapper, then render_report_form()'s section and heading.
		$wrapped = '<div class="wpcpm-dashboard wpcpm-student wpcpm-student--report">'
			. '<div class="wpcpm-module wpcpm-module--forms" id="wpcpm-module-forms">'
			. '<section class="wpcpm-student__section wpcpm-student__links wpcpm-student__links--report" id="wpcpm-report-form">'
			. '<h3 class="wpcpm-student__heading">Report form</h3>'
			. $report_html
			. '</section></div></div>';
		wpcpm_layout_keep( $name, $wrapped, 'student' );
	}
}

$standin_fields = array(
	'Hours'          => array(
		'label' => 'Hours contributed',
		'type'  => 'number',
		'step'  => '1',
		'min'   => 0,
		'max'   => 10000,
		'group' => 'hours',
	),
	'Profile URL'    => array(
		'label' => 'WordPress.org profile',
		'type'  => 'url',
		'group' => 'onboarding',
		'row'   => 'contact',
	),
	'Slack Handle'   => array(
		'label' => 'Slack name',
		'type'  => 'text',
		'group' => 'onboarding',
		'row'   => 'contact',
	),
	'Grade One'      => array(
		'label'    => 'First course grade',
		'subgroup' => 'Course grades',
		'type'     => 'number',
		'step'     => '0.01',
		'min'      => 0,
		'max'      => 100,
		'group'    => 'onboarding',
		'row'      => 'grades',
	),
	'Grade Two'      => array(
		'label' => 'Second course grade',
		'type'  => 'number',
		'step'  => '0.01',
		'min'   => 0,
		'max'   => 100,
		'group' => 'onboarding',
		'row'   => 'grades',
	),
	'Optional Grade' => array(
		'label' => 'Optional course grade',
		'lead'  => 'Optional courses',
		'type'  => 'number',
		'step'  => '1',
		'min'   => 0,
		'max'   => 100,
		'group' => 'onboarding',
	),
	'Site Shot'      => array(
		'label'    => 'Homepage screenshot',
		'subgroup' => 'Site screenshot',
		'type'     => 'image',
		'group'    => 'project',
		'help'     => 'Upload a PNG or JPEG.',
	),
	'Closing Post'   => array(
		'label' => 'Closing post',
		'type'  => 'url',
		'group' => 'wrapup',
		'note'  => 'Share the published post address.',
	),
);

$GLOBALS['active_fields'] = $standin_fields;
add_filter(
	'wpcpm_report_form_fields',
	static function () {
		return $GLOBALS['active_fields'];
	}
);

$student = new WP_User( 41, 'Examplestudentwithaveryveryverylongnamex' );
$record  = 'recEXREPORT000041';
$program = array( 'program' => 'In Sensei', 'record_id' => $record );

$GLOBALS['umeta'][41] = array(
	WPCPM_Students_Sync::META_RECORD_ID    => $record,
	WPCPM_Student_Report_Form::META_IMAGES => array( 'Site Shot' => 501 ),
);
$GLOBALS['attachments'][501] = 'https://example.test/wp-content/uploads/example-shot.png';

$stored_values = array(
	'Hours'          => '42',
	'Profile URL'    => 'https://profiles.example.org/examplestudentwithaveryveryverylongnamex',
	'Slack Handle'   => 'averyveryveryverylongmailboxname1234@example.org',
	'Grade One'      => '95',
	'Grade Two'      => '',
	'Optional Grade' => '',
	'Closing Post'   => '',
);
set_transient( WPCPM_Student_Report_Form::CACHE_PREFIX . md5( $record ), $stored_values, 300 );

echo "=== Base render() output without proofs ===\n";
$GLOBALS['uid']  = 41;
$GLOBALS['caps'] = false;
$without_proofs  = render_report( $student, $program, false );
$base_md5        = '3380e8e8fb41c9890ba496d08246b675';
ck( 'without proofs: output md5 matches the base commit', md5( $without_proofs ), $base_md5 );

echo "\n=== proof_runs() ===\n";
ck( 'proof_runs() method exists', method_exists( 'WPCPM_Student_Report_Form', 'proof_runs' ), true );

if ( method_exists( 'WPCPM_Student_Report_Form', 'proof_runs' ) ) {
	$runs = WPCPM_Student_Report_Form::proof_runs( $standin_fields, false );
	ck(
		'six runs in group order without hours: two unheaded fields, subgroup of two, lead, image under subgroup, field with a note',
		$runs,
		array(
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'WordPress.org profile',
				'names'   => array( 'Profile URL' ),
			),
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'Slack name',
				'names'   => array( 'Slack Handle' ),
			),
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'Course grades',
				'names'   => array( 'Grade One', 'Grade Two' ),
			),
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'Optional courses',
				'names'   => array( 'Optional Grade' ),
			),
			array(
				'group'   => 'project',
				'section' => 'Project',
				'title'   => 'Site screenshot',
				'names'   => array( 'Site Shot' ),
			),
			array(
				'group'   => 'wrapup',
				'section' => 'Wrap-up',
				'title'   => 'Closing post',
				'names'   => array( 'Closing Post' ),
			),
		)
	);

	$runs_with_hours = WPCPM_Student_Report_Form::proof_runs( $standin_fields, true );
	ck(
		'with_hours true prepends the Total hours run',
		array( count( $runs_with_hours ), $runs_with_hours[0] ),
		array(
			7,
			array(
				'group'   => 'hours',
				'section' => 'Total hours',
				'title'   => 'Hours contributed',
				'names'   => array( 'Hours' ),
			),
		)
	);

	$edge_fields = array(
		'Unlabeled Field' => array(
			'type'  => 'text',
			'group' => 'onboarding',
		),
		'Lead One'        => array(
			'label' => 'First',
			'lead'  => 'Choose one',
			'type'  => 'text',
			'group' => 'onboarding',
		),
		'Lead Two'        => array(
			'label' => 'Second',
			'type'  => 'text',
			'group' => 'onboarding',
			'note'  => 'Complete one of the above.',
		),
	);
	ck(
		'a field with no label uses its name, and a field with a note stays in its run',
		WPCPM_Student_Report_Form::proof_runs( $edge_fields, false ),
		array(
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'Unlabeled Field',
				'names'   => array( 'Unlabeled Field' ),
			),
			array(
				'group'   => 'onboarding',
				'section' => 'Onboarding',
				'title'   => 'Choose one',
				'names'   => array( 'Lead One', 'Lead Two' ),
			),
		)
	);
}

echo "\n=== proof_state() ===\n";
ck( 'proof_state() method exists', method_exists( 'WPCPM_Student_Report_Form', 'proof_state' ), true );

if ( method_exists( 'WPCPM_Student_Report_Form', 'proof_state' ) ) {
	$state_fields = array(
		'Score' => array( 'type' => 'number' ),
		'Text'  => array( 'type' => 'text' ),
		'Teams' => array( 'type' => 'team' ),
		'Shot'  => array( 'type' => 'image' ),
	);
	ck( 'saved integer 0 is done', WPCPM_Student_Report_Form::proof_state( array( 'Score' ), $state_fields, array( 'Score' => 0 ), array() ), 'done' );
	ck( 'saved string "0" is done', WPCPM_Student_Report_Form::proof_state( array( 'Score' ), $state_fields, array( 'Score' => '0' ), array() ), 'done' );
	ck( 'blank text is todo', WPCPM_Student_Report_Form::proof_state( array( 'Text' ), $state_fields, array( 'Text' => " \t\n " ), array() ), 'todo' );
	ck( 'empty string is todo', WPCPM_Student_Report_Form::proof_state( array( 'Text' ), $state_fields, array( 'Text' => '' ), array() ), 'todo' );
	ck( 'empty array is todo', WPCPM_Student_Report_Form::proof_state( array( 'Teams' ), $state_fields, array( 'Teams' => array() ), array() ), 'todo' );
	ck( 'non-empty array is done', WPCPM_Student_Report_Form::proof_state( array( 'Teams' ), $state_fields, array( 'Teams' => array( 'recTEAM1' ) ), array() ), 'done' );
	ck( 'image with a picture is done', WPCPM_Student_Report_Form::proof_state( array( 'Shot' ), $state_fields, array(), array( 'Shot' => 501 ) ), 'done' );
	ck( 'image without a picture is todo', WPCPM_Student_Report_Form::proof_state( array( 'Shot' ), $state_fields, array(), array() ), 'todo' );
	ck( 'image with zero id is todo', WPCPM_Student_Report_Form::proof_state( array( 'Shot' ), $state_fields, array(), array( 'Shot' => 0 ) ), 'todo' );
	$GLOBALS['attachments'][502] = '';
	ck( 'image whose file is gone (no address) is todo, as the field says "No screenshot yet"', WPCPM_Student_Report_Form::proof_state( array( 'Shot' ), $state_fields, array(), array( 'Shot' => 502 ) ), 'todo' );
	ck( 'image with files on record the card cannot show is done, as the field says so', WPCPM_Student_Report_Form::proof_state( array( 'Shot' ), $state_fields, array(), array(), array( 'Shot' => 2 ) ), 'done' );
	$state_fields['Program Note'] = array( 'type' => 'text', 'read_only' => true );
	ck( 'a question the program fills in does not hold back a run the student answered', WPCPM_Student_Report_Form::proof_state( array( 'Score', 'Program Note' ), $state_fields, array( 'Score' => '7', 'Program Note' => '' ), array() ), 'done' );
	ck( 'a run of program-filled questions alone follows their values', array( WPCPM_Student_Report_Form::proof_state( array( 'Program Note' ), $state_fields, array( 'Program Note' => '' ), array() ), WPCPM_Student_Report_Form::proof_state( array( 'Program Note' ), $state_fields, array( 'Program Note' => 'Filled' ), array() ) ), array( 'todo', 'done' ) );
	$state_fields['Mentor later'] = array( 'type' => 'checkbox' );
	$box_run                      = array( 'Text', 'Mentor later' );
	ck( 'a tick box left empty does not hold back a run the student answered: empty is an answer too',
		array(
			WPCPM_Student_Report_Form::proof_state( $box_run, $state_fields, array( 'Text' => 'ok' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $box_run, $state_fields, array( 'Text' => 'ok', 'Mentor later' => '' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $box_run, $state_fields, array( 'Text' => 'ok', 'Mentor later' => '1' ), array() ),
		),
		array( 'done', 'done', 'done' ) );
	ck( 'a ticked box does not answer the questions beside it', WPCPM_Student_Report_Form::proof_state( $box_run, $state_fields, array( 'Mentor later' => '1' ), array() ), 'todo' );
	// The review of 1 January 2027: a row of tick boxes alone was to do until one was ticked, so a student who left them
	// empty, which is an answer too, never saw the form full and never reached Graduate.
	$state_fields['Speak later'] = array( 'type' => 'checkbox' );
	$two_boxes                   = array( 'Mentor later', 'Speak later' );
	ck( 'a row of tick boxes that may stay unticked is optional until one is ticked, and then done',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => '' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => '1' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $two_boxes, $state_fields, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( $two_boxes, $state_fields, array( 'Speak later' => '1' ), array() ),
		),
		array( 'optional', 'done', 'optional', 'done' ) );
	$asks_one                                = $state_fields;
	$asks_one['Mentor later']['one_answer']  = true;
	$asks_one['Filled box']                  = array( 'type' => 'checkbox', 'read_only' => true );
	ck( 'under a heading that says one answer is enough one of them is still asked for, and a box the program ticks is not the student\'s to leave out',
		array(
			WPCPM_Student_Report_Form::proof_state( $two_boxes, $asks_one, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( $two_boxes, $asks_one, array( 'Speak later' => '1' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Filled box' ), $asks_one, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Filled box' ), $asks_one, array( 'Filled box' => true ), array() ),
		),
		array( 'todo', 'done', 'todo', 'done' ) );
	// The outside review of the departments build: the rule above also let a REQUIRED tick box left empty read as done, and a
	// stored "0" count as a tick. A tick box the form marks required is owed like any question, and a tick box that
	// is judged is done only when the form would draw it ticked.
	$state_fields['Agreement'] = array( 'type' => 'checkbox', 'required' => true );
	$must_run                  = array( 'Text', 'Agreement' );
	ck( 'a required tick box left empty holds its run back, beside an answered question; ticked, the run is done',
		array(
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok', 'Agreement' => '' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok', 'Agreement' => '0' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok', 'Agreement' => false ), array() ),
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok', 'Agreement' => '1' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $must_run, $state_fields, array( 'Text' => 'ok', 'Agreement' => true ), array() ),
		),
		array( 'todo', 'todo', 'todo', 'todo', 'done', 'done' ) );
	ck( 'a required tick box beside an optional one alone: the required one decides',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Agreement', 'Mentor later' ), $state_fields, array( 'Mentor later' => '1' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Agreement', 'Mentor later' ), $state_fields, array( 'Agreement' => true ), array() ),
		),
		array( 'todo', 'done' ) );
	ck( 'a tick box that is judged is done only when the form would draw it ticked: a stored 0, "no" or false is an empty box',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => '0' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => 'no' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => false ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => true ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Mentor later' ), $state_fields, array( 'Mentor later' => 'Yes' ), array() ),
		),
		array( 'optional', 'optional', 'optional', 'done', 'done' ) );
	// The owner, 30 December 2026: a course the form calls optional, or one of several, does not hold the student back.
	$course_fields = array(
		'Course A' => array( 'type' => 'number', 'group' => 'onboarding', 'lead' => 'Complete one of the following courses', 'one_answer' => true ),
		'Course B' => array( 'type' => 'number', 'group' => 'onboarding' ),
		'Course C' => array( 'type' => 'number', 'group' => 'onboarding' ),
		'Extra A'  => array( 'type' => 'number', 'group' => 'onboarding', 'lead' => 'Optional courses', 'optional' => true ),
		'Extra B'  => array( 'type' => 'number', 'group' => 'onboarding', 'optional' => true ),
		'Notes'    => array( 'type' => 'textarea', 'group' => 'project' ),
		'Second'   => array( 'type' => 'textarea', 'group' => 'project', 'optional' => true ),
	);
	$one_run = array( 'Course A', 'Course B', 'Course C' );
	ck( 'one answer is enough for a row that says so, whichever question holds it, and a 0 is an answer',
		array(
			WPCPM_Student_Report_Form::proof_state( $one_run, $course_fields, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( $one_run, $course_fields, array( 'Course A' => '' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $one_run, $course_fields, array( 'Course A' => '80' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $one_run, $course_fields, array( 'Course C' => 0 ), array() ),
		),
		array( 'todo', 'todo', 'done', 'done' ) );
	ck( 'a row of questions the student may leave empty says it is optional, and is done once one is answered',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Extra A', 'Extra B' ), $course_fields, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Extra A', 'Extra B' ), $course_fields, array( 'Extra B' => '91' ), array() ),
		),
		array( 'optional', 'done' ) );
	ck( 'a question that may stay empty does not hold back the row it is in, and does not answer the one beside it',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Notes', 'Second' ), $course_fields, array( 'Notes' => 'ok' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Notes', 'Second' ), $course_fields, array( 'Second' => 'ok' ), array() ),
		),
		array( 'done', 'todo' ) );
	ck( 'the rows one answer is enough for, each with its heading and its questions; two with one heading are two',
		array(
			WPCPM_Student_Report_Form::one_answer_rows( $course_fields ),
			array_column( WPCPM_Student_Report_Form::one_answer_rows( $course_fields + array(
				'Between' => array( 'type' => 'text', 'group' => 'onboarding', 'lead' => 'Orientation' ),
				'Again A' => array( 'type' => 'text', 'group' => 'onboarding', 'lead' => 'Complete one of the following courses', 'one_answer' => true ),
				'Again B' => array( 'type' => 'text', 'group' => 'onboarding' ),
			) ), 'names' ),
		),
		array( array( array( 'title' => 'Complete one of the following courses', 'names' => $one_run ) ), array( $one_run, array( 'Again A', 'Again B' ) ) ) );
	// The outside review of 31 December 2026.
	$must_one = $course_fields;
	$must_one['Course A']['required'] = true;
	ck( 'one answer is enough, but a question of the row marked required is still owed',
		array(
			WPCPM_Student_Report_Form::proof_state( $one_run, $must_one, array( 'Course B' => '70' ), array() ),
			WPCPM_Student_Report_Form::proof_state( $one_run, $must_one, array( 'Course A' => '70' ), array() ),
		),
		array( 'todo', 'done' ) );
	// The owner, 29 December 2026: the alumni program's personal email is optional on every track.
	$alumni_mail                  = WPCPM_Student_Report_Form::ALUMNI_EMAIL;
	$state_fields[ $alumni_mail ] = array( 'type' => 'email' );
	ck( 'the alumni email is asked under the name every track gives it', $alumni_mail, 'Alumni program: personal email' );
	ck( 'the alumni email left empty does not hold back a run with other questions, and does not answer them',
		array(
			WPCPM_Student_Report_Form::proof_state( array( 'Text', $alumni_mail, 'Mentor later' ), $state_fields, array( 'Text' => 'ok' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( 'Text', $alumni_mail, 'Mentor later' ), $state_fields, array( $alumni_mail => 'a@example.org' ), array() ),
		),
		array( 'done', 'todo' ) );
	ck( 'a run of the alumni questions alone is optional while both are empty, and done once either is answered',
		array(
			WPCPM_Student_Report_Form::proof_state( array( $alumni_mail, 'Mentor later' ), $state_fields, array(), array() ),
			WPCPM_Student_Report_Form::proof_state( array( $alumni_mail, 'Mentor later' ), $state_fields, array( $alumni_mail => ' ', 'Mentor later' => '0' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( $alumni_mail, 'Mentor later' ), $state_fields, array( $alumni_mail => 'a@example.org' ), array() ),
			WPCPM_Student_Report_Form::proof_state( array( $alumni_mail, 'Mentor later' ), $state_fields, array( 'Mentor later' => '1' ), array() ),
		),
		array( 'optional', 'optional', 'done', 'done' ) );
	$must_mail                 = $state_fields;
	$must_mail[ $alumni_mail ] = array( 'type' => 'email', 'required' => true );
	ck( 'a track that marks the alumni email required still asks for it',
		array( WPCPM_Student_Report_Form::proof_state( array( 'Text', $alumni_mail ), $must_mail, array( 'Text' => 'ok' ), array() ), WPCPM_Student_Report_Form::is_optional( $must_mail[ $alumni_mail ], $alumni_mail ) ),
		array( 'todo', false ) );
	ck( 'another email question is owed as before', WPCPM_Student_Report_Form::is_optional( array( 'type' => 'email' ), 'Another email' ), false );
	ck( 'multi-field run needs every field answered', WPCPM_Student_Report_Form::proof_state( array( 'Score', 'Text' ), $state_fields, array( 'Score' => '0', 'Text' => '' ), array() ), 'todo' );
	ck( 'multi-field run with all answered is done', WPCPM_Student_Report_Form::proof_state( array( 'Score', 'Text' ), $state_fields, array( 'Score' => '0', 'Text' => 'ok' ), array() ), 'done' );
}

echo "\n=== render() with proofs ===\n";
$GLOBALS['uid']  = 41;
$GLOBALS['caps'] = false;
$with_proofs     = render_report( $student, $program, true );

ck( 'same set of name="..." attributes with and without proofs', extract_names( $with_proofs ), extract_names( $without_proofs ) );
ck( 'same two forms with the image field: save form and Remove form after it', array( count( extract_forms( $with_proofs ) ), extract_forms( $with_proofs ) ), array( 2, extract_forms( $without_proofs ) ) );
ck( 'same hidden inputs and nonces with and without proofs', extract_hidden_inputs( $with_proofs ), extract_hidden_inputs( $without_proofs ) );
ck( 'one Save my report button, matching without proofs', array( substr_count( $with_proofs, 'Save my report' ), substr_count( $without_proofs, 'Save my report' ) ), array( 1, 1 ) );

ck( 'prints the muted intro line and the done count', array(
	false !== strpos( $with_proofs, 'Your report form, as the list of what it asks for, in the order you meet it. Each row opens its questions.' ),
	false !== strpos( $with_proofs, '3 of 6 done' ),
), array( true, true ) );
ck( 'no outer report disclosure, no group fieldsets, no subgroup h4 headings', array(
	substr_count( $with_proofs, 'wpcpm-report__disclosure' ),
	substr_count( $with_proofs, 'wpcpm-report__group' ),
	substr_count( $with_proofs, '<h4 class="wpcpm-report__sub">' ),
), array( 0, 0, 0 ) );

preg_match_all( '/<details class="wpcpm-proof\b[^"]*"[^>]*>.*?<\/details>/s', $with_proofs, $row_matches );
$rows = $row_matches[0];
ck( 'six proof rows printed', count( $rows ), 6 );
ck( 'no row is open by default', substr_count( $with_proofs, '<details class="wpcpm-proof' ) - substr_count( preg_replace( '/<details class="wpcpm-proof[^"]*" open>/', '', $with_proofs ), '<details class="wpcpm-proof' ), 0 );

if ( 6 === count( $rows ) ) {
	ck( 'row 1 (done): done class, Onboarding · done, View action (link look)', array(
		false !== strpos( $rows[0], 'wpcpm-proof--done' ),
		false !== strpos( $rows[0], 'Onboarding' ) && false !== strpos( $rows[0], 'done' ),
		false !== strpos( $rows[0], '>View<' ),
		false === strpos( $rows[0], 'wpcpm-proof__action--next' ),
	), array( true, true, true, true ) );

	ck( 'row 3 (first todo): todo and next classes, Onboarding · next, Answer action in secondary button look', array(
		false !== strpos( $rows[2], 'wpcpm-proof--todo' ),
		false !== strpos( $rows[2], 'wpcpm-proof--next' ),
		false !== strpos( $rows[2], 'Onboarding' ) && false !== strpos( $rows[2], 'next' ),
		false !== strpos( $rows[2], 'wpcpm-proof__action--next">Answer<' ),
	), array( true, true, true, true ) );

	ck( 'row 4 (later todo): todo without next, Onboarding · to do, Answer action in link look', array(
		false !== strpos( $rows[3], 'wpcpm-proof--todo' ),
		false === strpos( $rows[3], 'wpcpm-proof--next' ),
		false !== strpos( $rows[3], 'Onboarding' ) && false !== strpos( $rows[3], 'to do' ),
		false !== strpos( $rows[3], 'wpcpm-proof__action">Answer<' ),
	), array( true, true, true, true ) );

	ck( 'row 5 (done image): done class, Project · done, View action', array(
		false !== strpos( $rows[4], 'wpcpm-proof--done' ),
		false !== strpos( $rows[4], 'Project' ) && false !== strpos( $rows[4], 'done' ),
		false !== strpos( $rows[4], '>View<' ),
	), array( true, true, true ) );

	ck( 'row 6 (todo with note): Wrap-up · to do, Answer action, keeps its note in the body', array(
		false !== strpos( $rows[5], 'wpcpm-proof--todo' ),
		false !== strpos( $rows[5], 'Wrap-up' ) && false !== strpos( $rows[5], 'to do' ),
		false !== strpos( $rows[5], 'wpcpm-proof__action">Answer<' ),
		false !== strpos( $rows[5], '<p class="wpcpm-report__note">Share the published post address.</p>' ),
	), array( true, true, true, true ) );
}

keep_case( 'Student report proofs, all closed', $with_proofs );

echo "\n=== Refused save opens only the row holding a problem ===\n";
$opt_key = WPCPM_Student_Report_Form::key( 'Optional Grade' );
WPCPM_Flash::keep(
	WPCPM_Student_Report_Form::KEPT_FORM . $record,
	array( $opt_key => 'not-a-number' ),
	array( $opt_key => 'Enter a number from 0 to 100.' )
);
$with_problem = render_report( $student, $program, true );
preg_match_all( '/<details class="wpcpm-proof\b[^"]*"[^>]*>/', $with_problem, $open_matches );
$open_flags = array_map(
	static function ( $tag ) {
		return false !== strpos( $tag, ' open>' );
	},
	$open_matches[0]
);
ck( 'error summary is printed and links to the refused field', false !== strpos( $with_problem, '#wpcpm-report-' . $opt_key ), true );
ck( 'only the row holding the refused field is open', $open_flags, array( false, false, false, true, false, false ) );

keep_case( 'Student report proofs, one open with a problem', $with_problem );

echo "\n=== What a row says when its new answer was refused (1.123.160) ===\n";
/** Each row's state in words, in order, with its class: as the older drawing prints it, and on the shared parts. */
$row_says = static function ( string $html ): array {
	preg_match_all( '#<details class="(wpcpm-proof\b[^"]*)"[^>]*>.*?&middot;</span> ([^<]*)</span>.*?<span class="wpcpm-proof__action[^"]*">([^<]*)<#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $r ) { return array( str_replace( array( 'wpcpm-proof--', 'wpcpm-proof ' ), '', $r[1] ), $r[2], $r[3] ); }, $m );
};
$parts_say = static function ( string $html ): array {
	preg_match_all( '#<span class="(wpcpm-status[^"]*)">(?:<svg.*?</svg>)?([^<]*)</span>#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $r ) { return array( trim( str_replace( array( 'wpcpm-status--icon', 'wpcpm-status--', 'wpcpm-status' ), '', $r[1] ) ), $r[2] ); }, $m );
};
$refuse = static function ( array $columns ) use ( $record, $student, $program, $row_says, $parts_say ): array {
	$out = array();
	foreach ( array( false, true ) as $live ) {
		$keys = array_map( array( 'WPCPM_Student_Report_Form', 'key' ), array_keys( $columns ) );
		WPCPM_Flash::keep( WPCPM_Student_Report_Form::KEPT_FORM . $record, array_combine( $keys, $columns ), array_fill_keys( $keys, 'Example of why.' ) );
		if ( $live ) {
			WPCPM_UI::set_live( array( 'report-cards' ) );
			WPCPM_UI::enter( 'report-cards' );
		}
		$html = render_report( $student, $program, true );
		if ( $live ) {
			WPCPM_UI::leave();
			WPCPM_UI::set_live( array() );
			keep_case( 'Student report proofs, refused: ' . implode( ', ', array_keys( $columns ) ), $html );
		}
		$out[] = $live ? $parts_say( $html ) : $row_says( $html );
		$out[] = preg_match( '/(\d+ of \d+ done)/', $html, $m ) ? $m[1] : '';
	}
	return $out;
};
$kept_words = 'Not saved. Your earlier answer is still here.';
$was        = $refuse( array() );
ck( 'with nothing refused the rows read as they did', array( array_column( $was[0], 1 ), array_column( $was[2], 1 ), $was[1], $was[3] ), array( array( 'done', 'done', 'next', 'to do', 'done', 'to do' ), array( 'done', 'done', 'next', 'to do', 'done', 'to do' ), '3 of 6 done', '3 of 6 done' ) );
$over = $refuse( array( 'Profile URL' => 'not an address' ) );
ck( 'a refused answer over an earlier one: the row says so in place of Done, with no tick, in the color of a problem and with Answer to press', array( $over[0][0], $over[2][0] ), array( array( 'todo', $kept_words, 'Answer' ), array( 'red', $kept_words ) ) );
ck( 'and the count goes by what is saved: the earlier answer still counts', array( $over[1], $over[3] ), array( '3 of 6 done', '3 of 6 done' ) );
ck( 'the other rows read as they did', array( array_slice( $over[0], 1 ), array_slice( $over[2], 1 ) ), array( array_slice( $was[0], 1 ), array_slice( $was[2], 1 ) ) );
$none = $refuse( array( 'Optional Grade' => 'not-a-number' ) );
ck( 'a refused answer where there was none: Not saved, and nothing about an earlier one', array( $none[0][3], $none[2][3], $none[1] ), array( array( 'todo', 'Not saved.', 'Answer' ), array( 'red', 'Not saved.' ), '3 of 6 done' ) );
// The two course grades stand in one row, and the first alone has a saved answer.
$one   = $refuse( array( 'Grade One' => 'high' ) );
$mixed = $refuse( array( 'Grade One' => 'high', 'Grade Two' => 'higher' ) );
ck( 'in a row of two questions the sentence is about the refused ones: the earlier answer is named only when each of them has one', array( $one[0][2][1], $one[2][2][1], $mixed[0][2][1], $mixed[2][2][1] ), array( $kept_words, $kept_words, 'Not saved.', 'Not saved.' ) );

echo "\n=== Typing kept by a refusal that names no field ===\n";
$closing_key = WPCPM_Student_Report_Form::key( 'Closing Post' );
WPCPM_Flash::keep(
	WPCPM_Student_Report_Form::KEPT_FORM . $record,
	array( $closing_key => 'https://example.test/typed-closing/', WPCPM_Student_Report_Form::key( 'Grade Two' ) => '' ),
	array()
);
$kept_typing = render_report( $student, $program, true );
preg_match_all( '/<details class="wpcpm-proof\b[^"]*"[^>]*>/', $kept_typing, $kept_matches );
ck( 'the row holding unsaved typing is open, and only it (a kept value equal to the saved one opens nothing)',
	array_map( static function ( $tag ) { return false !== strpos( $tag, ' open>' ); }, $kept_matches[0] ),
	array( false, false, false, false, false, true ) );
ck( 'the typing is drawn back in its field, and the count and states read the saved answers only',
	array( false !== strpos( $kept_typing, 'value="https://example.test/typed-closing/"' ), false !== strpos( $kept_typing, '3 of 6 done' ), substr_count( $kept_typing, 'wpcpm-proof wpcpm-proof--done' ) ),
	array( true, true, 3 ) );

echo "\n=== Reader who may not edit ===\n";
$GLOBALS['uid']  = 99;
$GLOBALS['caps'] = false;
$readonly_proofs = render_report( $student, $program, true );
ck( 'no form, no Save button, no nonce for a reader who may not edit', array(
	substr_count( $readonly_proofs, '<form' ),
	substr_count( $readonly_proofs, 'Save my report' ),
	substr_count( $readonly_proofs, '_wpnonce' ),
), array( 0, 0, 0 ) );
ck( 'six proof rows with View on every row and no Answer or next-button action', array(
	substr_count( $readonly_proofs, '<details class="wpcpm-proof' ),
	substr_count( $readonly_proofs, '>View<' ),
	substr_count( $readonly_proofs, '>Answer<' ),
	substr_count( $readonly_proofs, 'wpcpm-proof__action--next' ),
), array( 6, 6, 0, 0 ) );

echo "\n=== A run the student cannot answer ===\n";
$GLOBALS['uid']           = 41;
$GLOBALS['caps']          = false;
$GLOBALS['active_fields'] = array(
	'Program Note' => array( 'label' => 'Filled in by the program', 'type' => 'text', 'read_only' => true, 'group' => 'onboarding' ),
	'Closing Post' => $standin_fields['Closing Post'],
);
$program_only = render_report( $student, $program, true );
preg_match_all( '/<details class="(wpcpm-proof\b[^"]*)"[^>]*>.*?<span class="(wpcpm-proof__action[^"]*)">([^<]+)</s', $program_only, $rows, PREG_SET_ORDER );
ck( 'a run of program-filled questions reads View and is not next; the next row is the first the student can answer',
	array_map( static function ( $r ) { return array( $r[1], $r[3] ); }, $rows ),
	array( array( 'wpcpm-proof wpcpm-proof--todo', 'View' ), array( 'wpcpm-proof wpcpm-proof--todo wpcpm-proof--next', 'Answer' ) ) );
// The site review of 31 December 2026: the certificate's row stood as to do and kept the count short.
ck( 'the row the program fills in says so, and is in no count: one row is the student\'s here',
	array( false !== strpos( $program_only, '</span> the program fills this in</span>' ), substr_count( $program_only, '> to do<' ), false !== strpos( $program_only, '>0 of 1 done<' ) ), array( true, 0, true ) );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$program_parts = render_report( $student, $program, true );
WPCPM_UI::leave();
WPCPM_UI::set_live( array() );
ck( 'on the shared parts the words stand in a tag of no color',
	false !== strpos( $program_parts, '<span class="wpcpm-status">the program fills this in</span>' ), true );
keep_case( 'Student report proofs, a row the program fills in', $program_parts );

echo "\n=== A row of tick boxes that may stay unticked ===\n";
$box_form = static function ( array $more ) use ( $standin_fields, $student, $program ): array {
	$GLOBALS['active_fields'] = array(
		'Profile URL' => $standin_fields['Profile URL'],
		'Box One'     => array( 'label' => 'Example box one', 'lead' => 'Example later', 'type' => 'checkbox', 'group' => 'wrapup' ) + $more,
		'Box Two'     => array( 'label' => 'Example box two', 'type' => 'checkbox', 'group' => 'wrapup' ),
	);
	WPCPM_UI::set_live( array( 'report-cards' ) );
	WPCPM_UI::enter( 'report-cards' );
	$html = render_report( $student, $program, true );
	WPCPM_UI::leave();
	WPCPM_UI::set_live( array() );
	preg_match_all( '#<span class="wpcpm-status[^"]*">(?:<svg.*?</svg>)?([^<]*)</span>#s', $html, $m );
	return array( $m[1], preg_match( '/(\d+ of \d+ done)/', $html, $c ) ? $c[1] : '', $html );
};
$free_boxes = $box_form( array() );
ck( 'left empty it reads optional, is not next and keeps no count short', array_slice( $free_boxes, 0, 2 ), array( array( 'done', 'optional' ), '1 of 1 done' ) );
ck( 'with a box the track marks required it is owed: next, and in the count', array_slice( $box_form( array( 'required' => true ) ), 0, 2 ), array( array( 'done', 'next' ), '1 of 2 done' ) );
keep_case( 'Student report proofs, a row of tick boxes that may stay unticked', $free_boxes[2] );
$GLOBALS['active_fields'] = $standin_fields;

echo "\n=== A row has an address of its own ===\n";
$row_ids = static function ( string $html ): array { preg_match_all( '/ id="(wpcpm-report-row-[^"]+)"/', $html, $m ); return $m[1]; };
$want_ids = array_map( static function ( $first ) { return 'wpcpm-report-row-' . WPCPM_Student_Report_Form::key( $first ); }, array( 'Profile URL', 'Slack Handle', 'Grade One', 'Optional Grade', 'Site Shot', 'Closing Post' ) );
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$parts_rows = render_report( $student, $program, true );
WPCPM_UI::leave();
WPCPM_UI::set_live( array() );
ck( 'each row carries its address, in both drawings, so a link can open it', array( $row_ids( render_report( $student, $program, true ) ), $row_ids( $parts_rows ) ), array( $want_ids, $want_ids ) );
$read = WPCPM_Student_Report_Form::rows( $standin_fields, $stored_values, array( 'Site Shot' => 501 ) );
ck( 'rows() answers what the form draws: the same rows, in order, the same states, and the same one next',
	array( array_column( $read, 'id' ), array_column( $read, 'state' ), WPCPM_Student_Report_Form::next_row( $read )['title'] ),
	array( $want_ids, array( 'done', 'done', 'todo', 'todo', 'done', 'todo' ), 'Course grades' ) );
ck( 'a picture the record counts is given without its address being asked for', WPCPM_Student_Report_Form::rows( $standin_fields, $stored_values, array( 'Site Shot' => 999 ), array( 'Site Shot' => 1 ) )[4]['state'], 'done' );

echo "\n=== Save my report from inside a row ===\n";
// The one button stood under the last row, out of reach of a row opened at the top ("Find it faster", 1 January 2027).
$saves_of = static function ( string $html ): array {
	$out = array();
	foreach ( array_slice( explode( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner"', $html ), 1 ) as $row ) {
		$out[] = substr_count( strstr( $row, '</details>', true ), '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Save my report</button>' );
	}
	return $out;
};
ck( 'each row has the button, and the form keeps its own under the last one', array( $saves_of( $parts_rows ), substr_count( $parts_rows, '<button type="submit" class="wpcpm-btn">Save my report</button>' ) ), array( array_fill( 0, 6, 1 ), 1 ) );
ck( 'not the row the program fills in', $saves_of( $program_parts ), array( 0, 1 ) );
ck( 'on a phone the buttons that save are 44px high to press', 1 === preg_match( '/@container wpcpm-main \( max-width: 760px \) \{(?:(?!@container).)*\.wpcpm-student--report \.wpcpm-ui-actions > \.wpcpm-btn \{ min-height: 44px; \}/s', (string) file_get_contents( __DIR__ . '/../assets/css/dashboard-frame.css' ) ), true );
$GLOBALS['uid'] = 99;
WPCPM_UI::set_live( array( 'report-cards' ) );
WPCPM_UI::enter( 'report-cards' );
$read_rows = render_report( $student, $program, true );
WPCPM_UI::leave();
WPCPM_UI::set_live( array() );
$GLOBALS['uid'] = 41;
ck( 'nor any row for a reader who may not save', array( $saves_of( $read_rows ), substr_count( $read_rows, 'Save my report' ) ), array( array_fill( 0, 6, 0 ), 0 ) );
ck( 'the form carries the question asked before its typing is left behind, and a reader\'s page does not',
	array( substr_count( $parts_rows, ' data-wpcpm-leave="You have answers here that are not saved. Leave without saving them?">' ), substr_count( $read_rows, 'data-wpcpm-leave' ) ), array( 1, 0 ) );

echo "\n=== Nothing comes next once the program is over ===\n";
ck( 'with the program going on one row is next', substr_count( render_report( $student, $program, true ), 'wpcpm-proof--next' ), 1 );
eval( 'class WPCPM_Students_Dashboard { public static function over( array $program ): bool { return "Graduate" === $program["program"]; } }' );
$after = render_report( $student, array( 'program' => 'Graduate' ) + $program, true );
ck( 'a graduate\'s rows say what is done and what is not, and none of them is next', array( substr_count( $after, 'wpcpm-proof--next' ), substr_count( $after, '</span> next<' ), false !== strpos( $after, '3 of 6 done' ) ), array( 0, 0, true ) );
ck( 'the same class leaves a student in the program with their next row', substr_count( render_report( $student, $program, true ), 'wpcpm-proof--next' ), 1 );

echo "\n=== Long title layout case ===\n";
$GLOBALS['uid']           = 41;
$GLOBALS['caps']          = false;
$GLOBALS['active_fields'] = array(
	'Long Title Field' => array(
		'label'    => 'Your reflection for Examplestudentwithaveryveryverylongnamex',
		'subgroup' => 'Examplestudentwithaveryveryverylongnamex and averyveryveryverylongmailboxname1234@example.org',
		'type'     => 'url',
		'group'    => 'onboarding',
		'help'     => 'Send your link for averyveryveryverylongmailboxname1234@example.org.',
	),
	'Second Item'      => array(
		'label' => 'Another question',
		'type'  => 'text',
		'group' => 'project',
	),
);
$long_proofs = render_report( $student, $program, true );
ck( 'long title case draws both proof rows', substr_count( $long_proofs, '<details class="wpcpm-proof' ), 2 );
keep_case( 'Student report proofs, long title', $long_proofs );
$GLOBALS['active_fields'] = $standin_fields;

echo "\n=== CSS rules under .wpcpm-frame--student ===\n";
$css = (string) file_get_contents( __DIR__ . '/../assets/css/student.css' );
preg_match_all( '/^[^{}]*\.wpcpm-proof[^{}]*\{/m', $css, $css_rules );
$unscoped = array_values(
	array_filter(
		$css_rules[0],
		static function ( $selector_block ) {
			foreach ( explode( ',', rtrim( $selector_block, '{' ) ) as $sel ) {
				if ( false !== strpos( $sel, '.wpcpm-proof' ) && false === strpos( $sel, '.wpcpm-frame--student' ) ) {
					return true;
				}
			}
			return false;
		}
	)
);
ck( 'proof CSS rules exist in assets/css/student.css', count( $css_rules[0] ) > 0, true );
ck( 'the sentence of a refused answer may wrap: on one line it is wider than a 375px phone leaves it',
	(bool) preg_match( '/\.wpcpm-frame--student \.wpcpm-proofs \.wpcpm-ui-fold__end > \.wpcpm-status--red \{\s*white-space: normal;\s*\}/', (string) file_get_contents( __DIR__ . '/../assets/css/dashboard-frame.css' ) ), true );
ck( 'every proof selector in assets/css/student.css is scoped under .wpcpm-frame--student', $unscoped, array() );
ck( 'rows have a soft line between them and none above the first; a row\'s body has 8px above and 16px below',
	array(
		(bool) preg_match( '/\.wpcpm-frame--student \.wpcpm-proof \{\s*border-top: 1px solid var\( --wpcpm-f-line-soft \);/', $css ),
		(bool) preg_match( '/\.wpcpm-frame--student \.wpcpm-proof:first-child \{\s*border-top: 0;\s*\}/', $css ),
		(bool) preg_match( '/\.wpcpm-frame--student \.wpcpm-proof__body \{[^}]*padding: 8px 0 16px;/', $css ),
		(bool) preg_match( '/\.wpcpm-frame--student \.wpcpm-proof__mark \{[^}]*height: 20px;[^}]*width: 20px;/', $css ),
	),
	array( true, true, true, true ) );

printf( "\n%s (%d checks)\n", $fail ? "$fail of $n checks failed" : "all passed", $n );
exit( $fail ? 1 : 0 );
