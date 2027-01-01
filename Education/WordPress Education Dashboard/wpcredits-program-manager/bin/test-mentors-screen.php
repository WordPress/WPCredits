<?php
/**
 * The Mentors screen: its two tabs, Accounts and Sync, and on the Accounts tab every Mentor account
 * as a WordPress list table, searched, sorted and paged, and the invitations sent from it.
 *
 * What this pins, and why each part is worth pinning:
 *
 * - Every Mentor account is reachable, however many the site has. Until 1.117.2 the list asked
 *   WordPress for the first 500 accounts by display name, the cap the Students screen carried until
 *   1.117.1, where it hid 13 of 513 accounts with no trace once the site passed 500 students. The
 *   list is paged now: the heading, the pagination and the views count every account, and the last
 *   page holds the 501st.
 * - The table's columns and their values (Mentor, Username, Students, Past, Status), the four after
 *   the name offered under Screen Options, the row actions under the name (Edit, View page to the
 *   Mentor Report Card, the invitation) and the views' counts.
 * - The sorts: Mentor by name, Username by username, and Students and Status by what the mentors
 *   sync writes on each account, read as the cells show it. The sync deletes the count of a mentor
 *   left with no student, and an account made by hand holds neither value, so a query sorting by
 *   the meta would drop them: the table orders every account itself, each value's accounts by name,
 *   then by ID, so every account is listed and none shows twice while another is on no page.
 * - The bulk actions are handled on the screen's load hook, before anything is drawn, as core's own
 *   lists handle theirs: the capability and the list's nonce before anything is read, then the
 *   accounts base's arithmetic called on the Mentor accounts table for its role and stamps, and
 *   the base's sentence for what came of it. The invitations card's own button queues everybody
 *   never invited and comes back to the Accounts tab.
 * - A row's invitation is a nonce link to the Mentors module's own invite handler, which sends it at
 *   once, as the row's form did, and a wrong nonce is refused before anything is read. The link
 *   carries the list's view, search, sort and page, and the handler comes back to them.
 * - The screen's wiring: its load hook, found once the menu has added the page; the tables loaded
 *   there, for the Accounts tab, and not before; the rows-per-page option on it; and the choice's
 *   save, hooked at boot, because WordPress saves screen options before it builds the menu.
 * - The screen is two tabs in the bar every audience screen prints (`WPCPM_Screen_Tabs`): Accounts,
 *   the tab the screen opens on, holding the invitations card and the list, and Sync, holding the
 *   Airtable sync, its last error, the warning that names are still unread, and its last report.
 *   Every press comes back to the tab it was made on, and each tab prints the notices of the
 *   presses made on it. The invitations card is handed the flash channel the screen reads its
 *   outcomes from, which the card's Stop names, so "Sending stopped." prints on this screen.
 *
 * WordPress is stood in for as far as the screen reaches, by the stand-ins every accounts screen's
 * suite shares (bin/stubs/accounts-screen.php), on the harness of bin/test-students-screen.php:
 * `WP_User_Query` answers over the fixture accounts the way WordPress answers the arguments the
 * screen passes, and anything else it is asked is kept apart and fails the last check, `include`
 * among them, which this screen has no reason to ask; `add_query_arg()` is core's, encoding and
 * all. The mentors sync, the mail layer, the flash and the tab bar are the plugin's own. The list
 * table is bin/stubs/class-wp-list-table.php, loaded through this suite's own
 * `wpcpm_load_accounts_tables()`, which requires what the plugin's does (bin/test-accounts-table.php
 * pins the plugin's); its markup is close to core's and is not core's.
 *
 * Each step is run, and what it drew is read, through the helpers the three screen suites share
 * (bin/stubs/screen-helpers.php).
 *
 * Run from the plugin root:  php bin/test-mentors-screen.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
define( 'WPCPM_VERSION', 'test' );

require_once __DIR__ . '/stubs/accounts-screen.php';
require_once __DIR__ . '/stubs/caps.php';
require_once __DIR__ . '/stubs/screen-helpers.php';

/**
 * Core's AJAX nonce check and JSON answer, for the sync's tick behind the progress bar: the check
 * dies with core's answer when the request carries anything but the nonce for this action, and the
 * answer is kept (`$GLOBALS['json_sent']`) and ends the request, as core's does.
 *
 * @param string $action    The nonce action.
 * @param string $query_arg Where the request carries it.
 * @return int
 */
function check_ajax_referer( $action = -1, $query_arg = false ) {
	$GLOBALS['nonce_checks'][] = $action;

	if ( ! isset( $_REQUEST[ $query_arg ] ) || wp_create_nonce( $action ) !== $_REQUEST[ $query_arg ] ) {
		throw new DieSignal( '-1' );
	}

	return 1;
}
function wp_send_json_success( $data = null, $status = null ) {
	$GLOBALS['json_sent'] = array( 'success' => true, 'data' => $data );
	throw new DieSignal( 'json' );
}
function wp_send_json_error( $data = null, $status = null ) {
	$GLOBALS['json_sent'] = array( 'success' => false, 'data' => $data );
	throw new DieSignal( 'json' );
}

/**
 * The settings, as far as the screen and the sync's start read them: whether Airtable is connected,
 * which a check can switch off, and the two statuses the start refuses to run without.
 */
class WPCPM_Settings {
	public static $connected = true;
	/** The values a check sets, read by Confirm for the invitation setting (1.123.58). */
	public static $values = array();
	public static function is_connected() { return self::$connected; }
	public static function get_value( $key, $fallback = null ) { return array_key_exists( $key, self::$values ) ? self::$values[ $key ] : $fallback; }
	public static function get() {
		return array(
			'student_statuses' => array( 'Currently mentoring' ),
			'mentor_status'    => 'Active',
		);
	}
}

/**
 * The Mentor Report Card's page and a mentor's count of current students, which the list prints:
 * the count read as the real class reads it, from the meta the mentors sync writes.
 */
class WPCPM_Mentors_Dashboard {
	public static $url = 'https://example.test/mentor-report-card/';
	public static function page_url() { return self::$url; }
	public static function get_mentee_count( $user_id ) { return (int) get_user_meta( (int) $user_id, WPCPM_Mentors_Sync::META_COUNT, true ); }
	public static function init() {}
	public static function ensure_page() {}
}

/** What the module boots besides its screen: notes, availability, calls, the calendar, sessions. None is drawn here. */
class WPCPM_Mentor_Notes {
	public static function init() {}
}
class WPCPM_Student_Questions {
	public static function init() {}
}
class WPCPM_Mentor_Availability {
	public static function init() {}
	// Asked by the freeze's lines for a reader's own zone: no account here has one.
	public static function has_timezone( $user_id ) { return false; }
}
class WPCPM_Mentor_Days_Away {
	public static function init() {}
}
class WPCPM_Mentor_Places {
	public static function init() {}
}
class WPCPM_Mentor_Calls {
	public static function init() {}
	public static function schedule() {}
}
class WPCPM_Call_Calendar {
	const STYLE     = 'wpcpm-call-calendar';
	public static function init() {}
}
class WPCPM_Group_Sessions {
	public static function init() {}
}
/**
 * And the applications to mentor (1.122.31): the post type, the public form and the decisions it
 * boots, how many wait, which the screen's choice of tab reads, and the Waiting for review tab, drawn
 * here as a mark with the outcome its notices know: bin/test-mentor-application-queue.php draws it whole.
 */
class WPCPM_Mentor_Application {
	public static $waiting = 0;
	public static function init() {}
	public static function waiting_count() { return self::$waiting; }
}
class WPCPM_Mentor_Application_Form {
	public static function init() {}
}
class WPCPM_Mentor_Application_Feed {
	public static function init() {}
}
/**
 * The queue's notices take the words a press carried for its outcome where it carried any
 * (`notices()`, 1.122.33), stood in here as a check sets them, and its Activated view is at its own
 * address, which the Sync tab links.
 */
class WPCPM_Mentor_Application_Queue {
	public static $carried = array();
	public static function init() {}
	public static function messages() { return array( 'mapp-selected' => array( 'success', 'The applicant is selected.' ) ); }
	public static function notices() {
		$messages = self::messages();
		foreach ( self::$carried as $status => $words ) {
			$messages[ $status ][1] = $words;
		}
		return $messages;
	}
	public static function view_url( $view = 'waiting' ) {
		$url = admin_url( 'admin.php?page=wpcpm-mentors&tab=queue' );
		return 'waiting' === $view ? $url : add_query_arg( 'mapp_view', $view, $url );
	}
	public static function render() { echo '<div class="wpcpm-card" id="wpcpm-mentor-applications">The applications</div>'; }
}
/**
 * And the activation (1.122.33), as far as the Sync tab reads it: how many mentors made from
 * applications wait for their Airtable row, as a check sets it.
 */
class WPCPM_Mentor_Activation {
	public static $unwritten = 0;
	public static $counted   = 0;
	/** What counting settles, as the real count may settle a row whose account was linked meanwhile; null for nothing. */
	public static $settles = null;
	public static function unwritten_count() {
		++self::$counted;
		if ( is_callable( self::$settles ) ) {
			call_user_func( self::$settles );
		}
		return self::$unwritten;
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
// The switch of the shared parts, which each screen and dashboard names itself to while it draws, as the plugin
// loads it before its modules.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-capture.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-screen-tabs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
// The students sync keeps the three-hour recurrence every sync's schedule is placed on.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
// The record ID pattern, which `WPCPM_Mentors_Sync::is_record_id()` delegates to: a search that is a Mentors record ID finds its mentor.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-sign-ins.php';
// The moment a waiting match was found is printed in the site's own formats.
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';

// The Engagement table prints no checkbox, so `row_ids()` (which reads the Accounts list's) cannot read it.
function engagement_ids( $html ) {
	preg_match_all( '/<tr id="mentor-(\d+)">/', (string) $html, $found );

	return array_map( 'intval', $found[1] );
}
/**
 * The account a confirmed match links, as core keeps it: the account by its ID, its website written
 * where the account holds it, and the address cleaned as core's own cleaning leaves an address
 * already clean.
 */
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		return isset( $GLOBALS['users'][ (int) $id ] ) ? $GLOBALS['users'][ (int) $id ] : false;
	}
}
function wp_update_user( $data ) {
	$GLOBALS['users'][ (int) $data['ID'] ]->user_url = (string) $data['user_url'];

	return (int) $data['ID'];
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null ) {
		return gmdate( $format, (int) $timestamp );
	}
}

/**
 * The plugin's lazy loader, as this suite has it: the stand-in for core's list table, which there is
 * no WordPress here to lend, then the files the plugin's own `wpcpm_load_accounts_tables()` requires,
 * in its order. The Mentors table's file is required once it exists, so a copy of the plugin without
 * it fails its checks rather than ending this run.
 */
function wpcpm_load_accounts_tables() {
	require_once __DIR__ . '/stubs/class-wp-list-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-accounts-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-table.php';

	if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-table.php' ) ) {
		require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-table.php';
	}
}

/* ---- helpers -------------------------------------------------------------- */

$total = 0;
$fails = 0;
function ck( $label, $actual, $expected ) {
	global $total, $fails;
	++$total;
	if ( $actual === $expected ) {
		echo "ok   $label\n";
		return;
	}
	++$fails;
	echo "FAIL $label\n       expected: " . var_export( $expected, true ) . "\n       actual:   " . var_export( $actual, true ) . "\n";
}
function has( $haystack, $needle ) {
	return false !== strpos( (string) $haystack, (string) $needle );
}

/**
 * Whether a filter was added to a hook, by the stand-ins' own record of what `add_filter()` was
 * given (`$GLOBALS['hooks']`, hook => each callback with its priority and argument count).
 *
 * @param string $hook The hook.
 * @return bool
 */
function has_filter_for( $hook ) {
	return ! empty( $GLOBALS['hooks'][ $hook ] );
}

/**
 * Core's `update_meta_cache()`, as far as the screen reaches it: the one query that loads every
 * listed account's meta, kept as a read among the others (`prime <ids>`) so a check can tell it came
 * before the first count was read.
 *
 * @param string $type Meta type.
 * @param array  $ids  Object IDs.
 * @return array
 */
function update_meta_cache( $type, $ids ) {
	$ids = array_map( 'intval', (array) $ids );
	sort( $ids );
	$GLOBALS['reads'][] = 'prime ' . $type . ' ' . implode( ',', $ids );

	return array();
}

/**
 * The Mentors screen's query, with whatever else a check wants on it.
 *
 * @param array $more More query arguments.
 * @return array
 */
function screen( array $more = array() ) {
	return array_merge(
		array(
			'page' => 'wpcpm-mentors',
			'tab'  => 'accounts',
		),
		$more
	);
}

/**
 * A method of the Mentors module a check reaches that the module keeps to itself.
 *
 * @param string $name The method.
 * @return ReflectionMethod
 */
function reach( $name ) {
	$method = new ReflectionMethod( 'WPCPM_Mentors', $name );

	// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
	if ( PHP_VERSION_ID < 80100 ) {
		$method->setAccessible( true );
	}

	return $method;
}

/**
 * The Mentor accounts card, as the screen draws it for a request.
 *
 * @param array $query The query string.
 * @return array What run() kept; the markup is its value.
 */
function draw( array $query ) {
	request( $query );
	$GLOBALS['queries'] = array();

	return run(
		function () {
			$method = reach( 'render_accounts_list' );
			ob_start();

			try {
				$method->invoke( new WPCPM_Mentors() );
			} finally {
				$html = (string) ob_get_clean();
			}

			return $html;
		}
	);
}

/**
 * A press on the screen: its load hook, run for the request, as WordPress runs it before the page.
 *
 * @param array $query The query string.
 * @return array What run() kept; `drawn` when the hook let the page go on.
 */
function press( array $query ) {
	request( $query );
	$GLOBALS['queries']        = array();
	$GLOBALS['current_screen'] = new WPCPM_Stub_Screen();

	return run(
		function () {
			$module = new WPCPM_Mentors();
			$module->load_screen();

			return 'drawn';
		}
	);
}

/**
 * The Mentors screen as WordPress draws it for a request: the screen's load hook, then the page,
 * from the one module, as the plugin's registry keeps one.
 *
 * @param array $query The query string.
 * @return array What run() kept; the markup is its value.
 */
function page_for( array $query ) {
	request( $query );
	$GLOBALS['queries']        = array();
	$GLOBALS['current_screen'] = new WPCPM_Stub_Screen();

	return run(
		function () {
			$module = new WPCPM_Mentors();
			$module->load_screen();

			ob_start();

			try {
				$module->render_admin_page();
			} finally {
				$html = (string) ob_get_clean();
			}

			return $html;
		}
	);
}

/**
 * The status notice the screen prints for what the last press left, for the person looking: the
 * Mentors screen drawn at the tab the press came back to, the Accounts tab unless a check names
 * another, and the notices in it.
 *
 * @param string $tab The tab.
 * @return array What run() kept; the notices' markup is its value.
 */
function notice_now( $tab = 'accounts' ) {
	$out = page_for( screen( array( 'tab' => $tab ) ) );

	if ( '' === $out['error'] ) {
		$out['value'] = notices_in( html_of( $out ) );
	}

	return $out;
}

/**
 * The tab bar a drawn screen prints: core's newer bar, a navigation region named for a screen
 * reader, holding plain links.
 *
 * @param string $html Markup.
 * @return array|null The name the region gives itself, then each tab: its address, entities
 *                    decoded; its label as printed; whether its class marks it as the tab shown;
 *                    and whether it says so to a screen reader. Null when there is no bar.
 */
function bar_of( $html ) {
	if ( ! preg_match( '#<nav class="nav-tab-wrapper wp-clearfix" aria-label="([^"]*)">(.*?)</nav>#s', (string) $html, $bar ) ) {
		return null;
	}

	preg_match_all( '#<a href="([^"]*)" class="nav-tab( nav-tab-active)?"( aria-current="page")?>([^<]*)</a>#', $bar[2], $links, PREG_SET_ORDER );

	$tabs = array();

	foreach ( $links as $link ) {
		$tabs[] = array( html_entity_decode( $link[1], ENT_QUOTES, 'UTF-8' ), $link[4], '' !== $link[2], '' !== $link[3] );
	}

	return array( html_entity_decode( $bar[1], ENT_QUOTES, 'UTF-8' ), $tabs );
}

/**
 * The label of the tab a drawn screen's bar marks as the one shown, or null for none.
 *
 * @param string $html Markup.
 * @return string|null
 */
function shown_tab( $html ) {
	$bar = bar_of( $html );

	foreach ( null === $bar ? array() : $bar[1] as $tab ) {
		if ( $tab[2] ) {
			return $tab[1];
		}
	}

	return null;
}

/**
 * The tab a form names in its hidden field, or null when it names none.
 *
 * @param string $form A form's markup.
 * @return string|null
 */
function tab_field_of( $form ) {
	return preg_match( '#<input type="hidden" name="wpcpm_tab" value="([^"]*)" />#', (string) $form, $found ) ? $found[1] : null;
}

/**
 * A drawn form sent as a browser sends it, its hidden fields posted to admin-post.php, to the
 * handler its action names.
 *
 * @param string   $form    The form's markup.
 * @param callable $handler The handler.
 * @return array What run() kept.
 */
function press_form( $form, callable $handler ) {
	request( array(), hidden_fields_of( $form ) );
	$_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';

	return run(
		function () use ( $handler ) {
			$handler();
		}
	);
}

/**
 * A press on one of the module's admin-post handlers: its action's nonce, and the fields its form posts.
 *
 * @param string $method The handler.
 * @param string $action The admin-post action, which is also the nonce's.
 * @param array  $fields The form's other fields.
 * @return array What run() kept.
 */
function post_to( $method, $action, array $fields ) {
	request( array( 'action' => $action ), array_merge( array( '_wpnonce' => wp_create_nonce( $action ) ), $fields ) );

	return run(
		function () use ( $method ) {
			( new WPCPM_Mentors() )->$method();
		}
	);
}

/**
 * A fresh program manager for a press: WPCPM_Flash remembers what it took for a person within one
 * run of PHP, so each press that leaves a notice is made by somebody new.
 *
 * @param int $uid User ID.
 */
function manager( $uid ) {
	$GLOBALS['uid']          = (int) $uid;
	$GLOBALS['caps']         = true;
	$GLOBALS['nonce_checks'] = array();
	$GLOBALS['reads']        = array();
	$GLOBALS['mails']        = array();
	$GLOBALS['opts']         = array();
	$GLOBALS['scheduled']    = array();
}

/**
 * One account's row, by its checkbox.
 *
 * @param string $html Markup.
 * @param int    $id   User ID.
 * @return string
 */
function row_for( $html, $id ) {
	foreach ( array_slice( preg_split( '/<tr[ >]/', between( $html, '<tbody', '</tbody>' ) ), 1 ) as $row ) {
		if ( has( $row, 'name="users[]" id="wpcpm-account-' . (int) $id . '"' ) ) {
			return $row;
		}
	}

	return '';
}

function heading_count( $html ) {
	return preg_match( '/<h2>Mentor accounts <span class="wpcpm-count">([^<]*)<\/span><\/h2>/', (string) $html, $found ) ? $found[1] : null;
}

/**
 * The queries a drawn list made, by what each was for.
 *
 * @param string $kind `page` (the rows drawn), `every` (a read of every account the list may hold,
 *                     whole, which a sort by a column's value orders itself) or `count` (a view's count).
 * @return array[]
 */
function queries( $kind ) {
	return array_values(
		array_filter(
			$GLOBALS['queries'],
			function ( $args ) use ( $kind ) {
				$ids    = isset( $args['fields'] ) && 'ID' === $args['fields'];
				$number = isset( $args['number'] ) ? (int) $args['number'] : 0;

				switch ( $kind ) {
					case 'page':
						return ! $ids && $number > 0;
					case 'every':
						return ! $ids && -1 === $number;
					case 'count':
						return $ids && 1 === $number;
				}

				return false;
			}
		)
	);
}

/* ---- fixtures ------------------------------------------------------------- */

/**
 * Put an account on the site with what the mentors sync writes on it: how many current and past
 * students the mentor has and whether Airtable holds them as Active, and the invitation stamp. A
 * null leaves the key off, as the sync leaves it off an account it has not written: it deletes the
 * count of a mentor left with no student, and an account made by hand holds none of them.
 *
 * @param int      $id       User ID.
 * @param string   $name     Display name.
 * @param string   $login    Username, or '' for one made from the name.
 * @param string[] $roles    Roles.
 * @param int|null $students The count of current students, or null for none written.
 * @param int|null $past     The count of past students, or null for none written.
 * @param int|null $active   The Active flag, or null for none written.
 * @param int|null $invited  The invitation stamp, or null for none.
 */
function mentor( $id, $name, $login, array $roles, $students = null, $past = null, $active = null, $invited = null ) {
	$GLOBALS['users'][ $id ] = new WP_User( $id, $name, $roles, $login );
	$GLOBALS['umeta'][ $id ] = array();

	foreach ( array(
		WPCPM_Mentors_Sync::META_COUNT      => $students,
		WPCPM_Mentors_Sync::META_PAST_COUNT => $past,
		WPCPM_Mentors_Sync::META_ACTIVE     => $active,
		'wpcpm_mentor_invited'              => $invited,
	) as $key => $value ) {
		if ( null !== $value ) {
			$GLOBALS['umeta'][ $id ][ $key ] = $value;
		}
	}
}

function reset_site() {
	$GLOBALS['users']       = array();
	$GLOBALS['umeta']       = array();
	$GLOBALS['ids_as_rows'] = false;
	$GLOBALS['no_editor']   = false;
	manager( 1 );
}

/**
 * Three mentors: Ada, invited long ago, four students and two past, Active; Bruno, never invited,
 * one student, Active; Cleo, never invited, an account made by hand that the sync has written
 * nothing on. And a student and an administrator, neither of them on the list.
 */
function three_mentors() {
	reset_site();
	mentor( 11, 'Ada Kowalski', 'akowalski', array( WPCPM_Roles::ROLE_MENTOR ), 4, 2, 1, 1700000000 );
	mentor( 12, 'Bruno Diaz', 'bdiaz', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
	mentor( 13, 'Cleo Ahn', 'cahn', array( WPCPM_Roles::ROLE_MENTOR ) );
	mentor( 20, 'Sam Student', 'sstudent', array( WPCPM_Roles::ROLE_STUDENT ) );
	mentor( 21, 'Ola Admin', 'oadmin', array( 'administrator' ) );
}

/**
 * The three, and two more for the sorts, each named so that the name order differs from the ID
 * order among the mentors of one value: Beth, one student as Bruno has, whom the sync no longer
 * finds Active (the flag written 0); Aria, Active with past students only, her count written 0.
 */
function five_mentors() {
	three_mentors();
	mentor( 14, 'Beth Park', 'bpark', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 0 );
	mentor( 15, 'Aria Stone', 'astone', array( WPCPM_Roles::ROLE_MENTOR ), 0, 3, 1, 1700000000 );
}

// The request that saves a rows-per-page choice, as WordPress makes it: the module booted on
// `plugins_loaded`, then the save's filter applied in `set_screen_options()`, before the menu, the
// screen's load hook or any table exists. In a process of its own, because the checks below declare
// the tables, and a class once declared cannot be undeclared.
if ( isset( $argv[1] ) && 'child-save' === $argv[1] ) {
	$declared = class_exists( 'WPCPM_Mentors_Table', false );
	$saved    = run(
		function () {
			( new WPCPM_Mentors() )->boot();

			return apply_filters( 'set_screen_option_wpcpm_mentors_per_page', false, 'wpcpm_mentors_per_page', '50' );
		}
	);

	echo json_encode(
		array(
			'before' => $declared,
			'saved'  => $saved['value'],
			'error'  => $saved['error'],
			'after'  => class_exists( 'WPCPM_Mentors_Table', false ),
		)
	);
	exit( 0 );
}

// The invitations card's button as WordPress runs it: admin-post.php, where nothing has loaded the
// list tables the card's reading of the role and the stamp comes from. In a process of its own, for
// the reason the save's run above has one. With `rows`, WordPress answers the request for IDs with
// rows, and every warning is kept for the check rather than printed.
if ( isset( $argv[1] ) && 'child-card' === $argv[1] ) {
	three_mentors();

	$warnings               = array();
	$GLOBALS['ids_as_rows'] = isset( $argv[2] ) && 'rows' === $argv[2];
	set_error_handler( static function ( $number, $message ) use ( &$warnings ) { $warnings[] = $message; return true; } );

	$declared = class_exists( 'WPCPM_Mentors_Table', false );
	$pressed  = post_to( 'handle_bulk_invite', WPCPM_Mentors::ACTION_BULK, array( 'wpcpm_tab' => 'accounts' ) );

	restore_error_handler();

	echo json_encode(
		array(
			'before'   => $declared,
			'error'    => $pressed['error'],
			'redirect' => $pressed['redirect'],
			'queue'    => WPCPM_Mail::queue(),
			'warnings' => $warnings,
		)
	);
	exit( 0 );
}

// The Accounts tab drawn without the screen's load hook, the way the module draws its list when
// nothing built the table first, under what a press on the ticked accounts left: the sentence for
// it is the accounts base's, which nothing has loaded yet. In a process of its own, as above.
if ( isset( $argv[1] ) && 'child-notice' === $argv[1] ) {
	three_mentors();
	manager( 7 );
	WPCPM_Flash::set( 'mentors_admin', 'invites-queued' );
	WPCPM_Flash::set(
		'mentors_admin_detail',
		array(
			'status' => 'invites-queued',
			'resend' => false,
			'queued' => 2,
		)
	);
	request( screen() );

	$declared = class_exists( 'WPCPM_Accounts_Table', false );
	$drawn    = run(
		function () {
			ob_start();

			try {
				( new WPCPM_Mentors() )->render_admin_page();
			} finally {
				$html = (string) ob_get_clean();
			}

			return $html;
		}
	);

	echo json_encode(
		array(
			'before'  => $declared,
			'error'   => $drawn['error'],
			'notices' => notices_in( html_of( $drawn ) ),
		)
	);
	exit( 0 );
}

/* ---- the checks ----------------------------------------------------------- */

echo "=== The screen loads its list table on its own load hook, and not before ===\n";

ck( 'nothing has declared a list table before the screen loads',
	array( class_exists( 'WP_List_Table', false ), class_exists( 'WPCPM_Accounts_Table', false ), class_exists( 'WPCPM_Mentors_Table', false ) ),
	array( false, false, false ) );

exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-save 2>&1', $save_out, $save_status );
$save = (array) json_decode( implode( "\n", $save_out ), true );

ck( 'a rows-per-page choice is saved as WordPress saves it, before any table is loaded: the save loads the table itself, and keeps 50',
	array( $save_status, isset( $save['before'] ) ? $save['before'] : implode( "\n", $save_out ), isset( $save['error'] ) ? $save['error'] : null, isset( $save['saved'] ) ? $save['saved'] : null, isset( $save['after'] ) ? $save['after'] : null ),
	array( 0, false, '', 50, true ) );

exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-card 2>&1', $card_out, $card_status );
$card_run = (array) json_decode( implode( "\n", $card_out ), true );

ck( 'the invitations card\'s button, pressed where no list table is loaded, as admin-post.php runs it, loads the table it reads the role and the stamp from, queues the two never invited and comes back to the Accounts tab, and nothing warns',
	array( $card_status, isset( $card_run['before'] ) ? $card_run['before'] : implode( "\n", $card_out ), isset( $card_run['error'] ) ? $card_run['error'] : null, isset( $card_run['redirect'] ) ? $card_run['redirect'] : null, isset( $card_run['queue'] ) ? $card_run['queue'] : null, isset( $card_run['warnings'] ) ? $card_run['warnings'] : null ),
	array( 0, false, '', 'https://example.test/wp-admin/admin.php?page=wpcpm-mentors&tab=accounts', array( 12, 13 ), array() ) );

// The mail layer's reading of who was never invited asks WordPress for IDs, which WordPress can
// answer with rows (see `WPCPM_Roles::id_of()`). Cast to an int, every row is account 1, with a
// warning for each, and the queue, which keeps an account once, would hold account 1 alone.
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-card rows 2>&1', $rows_out, $rows_status );
$rows_run = (array) json_decode( implode( "\n", $rows_out ), true );

ck( 'the same where WordPress answers the request for IDs with rows: the two never invited are queued, and nothing warns',
	array( $rows_status, isset( $rows_run['queue'] ) ? $rows_run['queue'] : implode( "\n", $rows_out ), isset( $rows_run['warnings'] ) ? $rows_run['warnings'] : null ),
	array( 0, array( 12, 13 ), array() ) );

exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' child-notice 2>&1', $notice_out, $notice_status );
$notice_run = (array) json_decode( implode( "\n", $notice_out ), true );

ck( 'a press on the ticked accounts is worded on a tab drawn without the screen\'s load hook too: its sentence is the accounts base\'s, loaded for it',
	array( $notice_status, isset( $notice_run['before'] ) ? $notice_run['before'] : implode( "\n", $notice_out ), isset( $notice_run['error'] ) ? $notice_run['error'] : null, isset( $notice_run['notices'] ) ? $notice_run['notices'] : null ),
	array( 0, false, '', '<div class="notice notice-success is-dismissible"><p>2 invitations queued. They go out in the background, and the progress is shown below.</p></div>' ) );

three_mentors();
$sync_load = press( screen( array( 'tab' => 'sync' ) ) );

ck( 'on the Sync tab, which has no list, the load hook leaves the list alone: no list table is loaded, no rows-per-page option offered, no account read and no list headings set, and the page goes on',
	got(
		$sync_load,
		function ( $out ) {
			return array( $out['value'], class_exists( 'WP_List_Table', false ), class_exists( 'WPCPM_Accounts_Table', false ), class_exists( 'WPCPM_Mentors_Table', false ), $GLOBALS['screen_options'], $GLOBALS['queries'], $GLOBALS['current_screen']->reader_content );
		}
	),
	array( 'drawn', false, false, false, array(), array(), array() ) );

three_mentors();
$loaded = press( screen() );

ck( 'the screen\'s load hook loads core\'s list table, the accounts base and the Mentors table, and lets the page go on',
	got(
		$loaded,
		function ( $out ) {
			return array( $out['value'], class_exists( 'WP_List_Table', false ), class_exists( 'WPCPM_Accounts_Table', false ), class_exists( 'WPCPM_Mentors_Table', false ) );
		}
	),
	array( 'drawn', true, true, true ) );
ck( 'it puts the rows-per-page option on the screen: twenty until somebody chooses, kept under the Mentors\' own name',
	isset( $GLOBALS['screen_options']['per_page'] ) ? $GLOBALS['screen_options']['per_page'] : 'no option added',
	array(
		'default' => 20,
		'option'  => 'wpcpm_mentors_per_page',
	) );
ck( 'and prepares the list there, before the page\'s header, as core\'s own lists do', count( queries( 'page' ) ), 1 );
ck( 'it names the list\'s three headings for screen readers, which core leaves out unless the screen sets them',
	$GLOBALS['current_screen']->reader_content,
	array(
		'heading_views'      => 'Filter mentor accounts list',
		'heading_pagination' => 'Mentor accounts list navigation',
		'heading_list'       => 'Mentor accounts list',
	) );

request( screen() );
$GLOBALS['current_screen'] = null;
$screenless                = run(
	function () {
		( new WPCPM_Mentors() )->load_screen();

		return 'drawn';
	}
);

ck( 'and without a screen to name them on, it goes on without them', got(
	$screenless,
	function ( $out ) {
		return $out['value'];
	}
), 'drawn' );

// Core prints the three headings as they are given, so a translation holding markup would reach the
// page as markup.
$GLOBALS['l10n'] = array( 'Mentor accounts list' => 'Lista de <b>mentores</b>' );
press( screen() );
$GLOBALS['l10n'] = array();

ck( 'the headings are escaped before core prints them as they are',
	isset( $GLOBALS['current_screen']->reader_content['heading_list'] ) ? $GLOBALS['current_screen']->reader_content['heading_list'] : 'not set',
	'Lista de &lt;b&gt;mentores&lt;/b&gt;' );

// The menu opens the screen at its own address, which names no tab: that is the Accounts tab, and
// every sort and page link core builds from it names none either.
$GLOBALS['screen_options'] = array();
$from_menu                 = press( array( 'page' => 'wpcpm-mentors' ) );

ck( 'from the menu\'s own address, which names no tab, the load hook does the Accounts tab\'s work: the rows-per-page option, the three headings and the page of rows, read before the page\'s header',
	got(
		$from_menu,
		function ( $out ) {
			return array( $out['value'], isset( $GLOBALS['screen_options']['per_page']['option'] ) ? $GLOBALS['screen_options']['per_page']['option'] : 'no option added', array_keys( $GLOBALS['current_screen']->reader_content ), count( queries( 'page' ) ) );
		}
	),
	array( 'drawn', 'wpcpm_mentors_per_page', array( 'heading_views', 'heading_pagination', 'heading_list' ), 1 ) );

echo "\n=== Every Mentor account is reachable, a page at a time: 501 of them ===\n";

// Named so that display-name order is the numbering (Mentor 001 to Mentor 501), a student, and an
// administrator who is nobody's mentor.
reset_site();
for ( $i = 1; $i <= 501; $i++ ) {
	mentor( 100 + $i, sprintf( 'Mentor %03d', $i ), '', array( WPCPM_Roles::ROLE_MENTOR ), $i % 4, 0, 1, 1 );
}
mentor( 700, 'Student Example', '', array( WPCPM_Roles::ROLE_STUDENT ) );
mentor( 701, 'Manager Example', '', array( 'administrator' ) );

$first = draw( screen() );
$html  = html_of( $first );

ck( 'the first page lists twenty accounts, the rows a page until somebody chooses another number',
	got(
		$first,
		function ( $out ) {
			return count( row_ids( html_of( $out ) ) );
		}
	),
	20 );
ck( 'the heading, the pagination and the views count every Mentor account, all 501 of them, never a first page',
	array( heading_count( $html ), displaying( $html ), view_counts( $html ) ),
	array(
		'501',
		'501 items',
		array(
			'all'           => '501',
			'invited'       => '501',
			'never-invited' => '0',
			'no-students'   => '125',
		),
	) );
ck( 'the list asked WordPress for one page, and for its total',
	array( arg( first_query( 'page' ), 'number' ), arg( first_query( 'page' ), 'offset' ), arg( first_query( 'page' ), 'count_total' ), arg( first_query( 'page' ), 'role' ) ),
	array( 20, 0, true, WPCPM_Roles::ROLE_MENTOR ) );

$last = draw( screen( array( 'paged' => '26' ) ) );

ck( 'the last page, the 26th, holds the 501st account by name', row_ids( html_of( $last ) ), array( 601 ) );

$GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] = 999;
$every = row_ids( html_of( draw( screen() ) ) );
unset( $GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] );

ck( 'on one page of 999, every Mentor account is listed, and the student and the administrator are not',
	array( count( $every ), in_array( 601, $every, true ), in_array( 700, $every, true ), in_array( 701, $every, true ) ),
	array( 501, true, false, false ) );

echo "\n=== The table: a checkbox, then Mentor, Username, Students, Past and Status ===\n";

three_mentors();
$html = html_of( draw( screen() ) );

preg_match_all( "/<t[hd] [^>]*id='([a-z_]+)'/", between( $html, '<thead>', '</thead>' ), $header_ids );

ck( 'the headers are the checkbox, then the five columns in order', $header_ids[1], array( 'cb', 'name', 'login', 'students', 'past', 'status' ) );
ck( 'each says what it holds, the four that sort as sort links and Past as plain text',
	array( has( $html, '<span>Mentor</span>' ), has( $html, '<span>Username</span>' ), has( $html, '<span>Students</span>' ), has( $html, '>Past</th>' ), has( $html, '<span>Status</span>' ) ),
	array( true, true, true, true, true ) );
ck( 'a row per mentor, by name: Ada, Bruno, Cleo; the student and the administrator are not on it', row_ids( $html ), array( 11, 12, 13 ) );

$ada  = row_for( $html, 11 );
$cleo = row_for( $html, 13 );

ck( 'Ada\'s row: her name to her account\'s editor, her username, four students, two past, Active',
	array( cell( $ada, 'name' ), cell( $ada, 'login' ), cell( $ada, 'students' ), cell( $ada, 'past' ), cell( $ada, 'status' ) ),
	array( '<strong><a href="https://example.test/wp-admin/user-edit.php?user_id=11">Ada Kowalski</a></strong>', '<code>akowalski</code>', '4', '2', 'Active' ) );
ck( 'Cleo\'s, an account the sync has written nothing on: no students, none past, Not in Airtable, as the list has always shown it',
	array( cell( $cleo, 'students' ), cell( $cleo, 'past' ), cell( $cleo, 'status' ) ),
	array( '0', '0', 'Not in Airtable' ) );

$ada_actions   = actions_in( $ada );
$bruno_actions = actions_in( row_for( $html, 12 ) );

ck( 'under each name, Edit, View page, then the invitation: Resend invite for Ada, invited before, Send invite for Bruno',
	array( array_keys( $ada_actions ), array_keys( $bruno_actions ) ),
	array( array( 'edit', 'view', 'reinvite' ), array( 'edit', 'view', 'invite' ) ) );
ck( 'which say so', array_map( 'strip_tags', $ada_actions ), array( 'edit' => 'Edit', 'view' => 'View page', 'reinvite' => 'Resend invite' ) );
ck( 'Edit opens the account\'s editor, and View page the Mentor Report Card as that mentor',
	array( link_of( isset( $ada_actions['edit'] ) ? $ada_actions['edit'] : '' ), link_of( isset( $ada_actions['view'] ) ? $ada_actions['view'] : '' ) ),
	array( array( 'https://example.test/wp-admin/user-edit.php', array( 'user_id' => '11' ) ), array( 'https://example.test/mentor-report-card/', array( 'wpcpm_mentor' => '11' ) ) ) );
ck( 'the views count the four: All, one Invited, two Never invited, and one mentor with No students',
	view_counts( $html ),
	array(
		'all'           => '3',
		'invited'       => '1',
		'never-invited' => '2',
		'no-students'   => '1',
	) );

$form = between( $html, '<form method="get"', '</form>' );

ck( 'the list is one form, sent to the screen by GET with its page and its tab, holding the checkboxes, the bulk actions and their nonce',
	array( has( $form, '<input type="hidden" name="page" value="wpcpm-mentors" />' ), has( $form, '<input type="hidden" name="tab" value="accounts" />' ), has( $form, 'name="users[]"' ), has( $form, '<select name="action"' ), has( $form, 'value="' . wp_create_nonce( 'bulk-mentors' ) . '"' ) ),
	array( true, true, true, true, true ) );
ck( 'with the search box, and no form left in a row', array( has( $form, 'name="s"' ), substr_count( $html, '<form' ) ), array( true, 1 ) );
ck( 'above it the Mentor Report Card\'s address, under the page\'s own name, and below it how the accounts are made',
	array( has( $html, '<p>Mentor Report Card: <a href="https://example.test/mentor-report-card/">https://example.test/mentor-report-card/</a></p>' ), has( $html, '<p class="description">Accounts are created with a random password and no email.' ) ),
	array( true, true ) );

// Core's Screen Options offers a box to hide each column the screen's columns filter answers, and
// the table answers it with every column but the primary one, which holds the row's actions.
$GLOBALS['list_screen'] = (object) array(
	'id'   => 'wpcredits-program_page_wpcpm-mentors',
	'base' => 'wpcredits-program_page_wpcpm-mentors',
);
$offered                = run(
	function () {
		new WPCPM_Mentors_Table();

		return array_keys( apply_filters( 'manage_wpcredits-program_page_wpcpm-mentors_columns', array() ) );
	}
);
$GLOBALS['list_screen'] = null;

ck( 'Screen Options offers the four columns after the name to hide, and never the name, which holds the row\'s actions',
	got(
		$offered,
		function ( $out ) {
			return $out['value'];
		}
	),
	array( 'cb', 'login', 'students', 'past', 'status' ) );

$never = html_of( draw( screen( array( 'wpcpm_view' => 'never-invited' ) ) ) );

ck( 'on the Never invited view, Bruno and Cleo, and the form carries the view, so a search stays on it',
	array( row_ids( $never ), has( between( $never, '<form method="get"', '</form>' ), '<input type="hidden" name="wpcpm_view" value="never-invited" />' ) ),
	array( array( 12, 13 ), true ) );

WPCPM_Mentors_Dashboard::$url = '';
$GLOBALS['no_editor']         = true;
$bare_html                    = html_of( draw( screen() ) );
$bare                         = row_for( $bare_html, 11 );
WPCPM_Mentors_Dashboard::$url = 'https://example.test/mentor-report-card/';
$GLOBALS['no_editor']         = false;

ck( 'with no Mentor Report Card page and no right to the editor, the name is plain, the invitation the one action, and the card says the page is missing',
	array( cell( $bare, 'name' ), array_keys( actions_in( $bare ) ), has( $bare_html, 'The mentor page is missing. Re-activate the plugin to recreate it.' ) ),
	array( '<strong>Ada Kowalski</strong>', array( 'reinvite' ), true ) );

reset_site();

ck( 'with no Mentor account yet, the list says how accounts arrive, and on which tab the sync is', has( html_of( draw( screen() ) ), 'No mentor accounts yet. Run a sync on the Sync tab to create them.' ), true );

three_mentors();
unset( $GLOBALS['umeta'][11]['wpcpm_mentor_invited'] );
$nobody_invited = html_of( draw( screen( array( 'wpcpm_view' => 'invited' ) ) ) );

ck( 'a view nobody is in says the list found nobody, rather than that no accounts exist', array( row_ids( $nobody_invited ), has( $nobody_invited, 'No mentor accounts found.' ) ), array( array(), true ) );

echo "\n=== Invited is any stamp: a mentor who studies, sent a student's invitation ===\n";

// An account has one password, so an invitation sent it as a student is one sent it as a mentor
// too: the list's views, its row and the invitations card read every stamp, as the queue does.
// Dev mentors and studies and was stamped as a student alone; Bruno and Cleo were never sent one.
three_mentors();
mentor( 16, 'Dev Both', 'dboth', array( WPCPM_Roles::ROLE_MENTOR, WPCPM_Roles::ROLE_STUDENT ), 2, 0, 1 );
$GLOBALS['umeta'][16]['wpcpm_student_invited'] = 1700000000;
manager( 230 );
$both_page = html_of( page_for( screen() ) );
$both_card = forms_by_action( $both_page );

ck( 'Dev is Invited and counted so, his row offers Resend invite, and the invitations card counts the two never sent one',
	array(
		view_counts( $both_page ),
		array_keys( actions_in( row_for( $both_page, 16 ) ) ),
		has( isset( $both_card[ WPCPM_Mentors::ACTION_BULK ] ) ? $both_card[ WPCPM_Mentors::ACTION_BULK ] : '', '>Invite 2 mentors who have never been invited</button>' ),
	),
	array( array( 'all' => '4', 'invited' => '2', 'never-invited' => '2', 'no-students' => '1' ), array( 'edit', 'view', 'reinvite' ), true ) );
// The card's question is shared by every audience's screen, so its words fit any audience's noun.
ck( 'the card asks before it sends, of the two, in the plural',
	has( $both_page, 'data-wpcpm-confirm="Send an invitation to 2 of the mentors? They cannot be recalled once sent."' ),
	true );
ck( 'the Invited view lists him with Ada, and the Never invited view Bruno and Cleo',
	array( row_ids( html_of( draw( screen( array( 'wpcpm_view' => 'invited' ) ) ) ) ), row_ids( html_of( draw( screen( array( 'wpcpm_view' => 'never-invited' ) ) ) ) ) ),
	array( array( 11, 16 ), array( 12, 13 ) ) );

echo "\n=== An invitation an activation held waits for its own row ===\n";

// An account an activation of a mentor application linked by its WordPress.org username alone, or
// with another account answering for the applicant, holds the Mentor role and was never invited, but
// its invitation carries the welcome's private links and waits for an Administrator to confirm the
// account is the person's (rulings R5 and P9b). Hal is such an account: the card leaves him out and
// says so, and its button queues him nothing; his row still offers the invitation.
three_mentors();
mentor( 17, 'Hal Held', 'hheld', array( WPCPM_Roles::ROLE_MENTOR ), 0, 0, 1 );
$GLOBALS['umeta'][17][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] = 'login';
manager( 901 );
$held_page = html_of( page_for( screen() ) );
$held_card = forms_by_action( $held_page );

ck( 'the invitations card counts the two never sent one and leaves out the one held, saying so, and his row still offers Send invite',
	array(
		has( isset( $held_card[ WPCPM_Mentors::ACTION_BULK ] ) ? $held_card[ WPCPM_Mentors::ACTION_BULK ] : '', '>Invite 2 mentors who have never been invited</button>' ),
		has( $held_page, '<p class="description">1 of the mentors is left out: their invitation is held until an Administrator confirms the account is theirs, then sends it from its row.</p>' ),
		array_keys( actions_in( row_for( $held_page, 17 ) ) ),
	),
	array( true, true, array( 'edit', 'view', 'invite' ) ) );
manager( 902 );
post_to( 'handle_bulk_invite', WPCPM_Mentors::ACTION_BULK, array( 'wpcpm_tab' => 'accounts' ) );
ck( 'and its button queues the two, and not the one held', WPCPM_Mail::queue(), array( 12, 13 ) );

// One mentor to invite: the button's noun and verb agree with the count, as they do for two.
reset_site();
mentor( 11, 'Ada Kowalski', 'akowalski', array( WPCPM_Roles::ROLE_MENTOR ), 4, 2, 1, 1700000000 );
mentor( 12, 'Bruno Diaz', 'bdiaz', array( WPCPM_Roles::ROLE_MENTOR ), 0, 0, 1 );
manager( 904 );
$one_card = forms_by_action( html_of( page_for( screen() ) ) );
ck( 'with one mentor to invite, the button says so in the singular',
	has( isset( $one_card[ WPCPM_Mentors::ACTION_BULK ] ) ? $one_card[ WPCPM_Mentors::ACTION_BULK ] : '', '>Invite 1 mentor who has never been invited</button>' ),
	true );

// With nobody else left to invite, the card does not say that every one has been invited.
reset_site();
mentor( 11, 'Ada Kowalski', 'akowalski', array( WPCPM_Roles::ROLE_MENTOR ), 4, 2, 1, 1700000000 );
mentor( 17, 'Hal Held', 'hheld', array( WPCPM_Roles::ROLE_MENTOR ), 0, 0, 1 );
mentor( 18, 'Ivy Held', 'iheld', array( WPCPM_Roles::ROLE_MENTOR ), 0, 0, 1 );
$GLOBALS['umeta'][17][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] = 'login';
$GLOBALS['umeta'][18][ WPCPM_Mentor_Provision::USER_INVITE_HELD ] = 'record';
manager( 903 );
$all_held = html_of( page_for( screen() ) );
ck( 'with only held ones left, the card offers no button and says they are left out, not that every one was invited',
	array(
		isset( forms_by_action( $all_held )[ WPCPM_Mentors::ACTION_BULK ] ),
		has( $all_held, '<p class="description">2 of the mentors are left out: their invitations are held until an Administrator confirms each account is the person&#039;s, then sends each from its row.</p>' ),
		has( $all_held, 'Every one of the mentors has been invited.' ),
	),
	array( false, true, false ) );

// Nobody left to invite is two different facts here too, and the card says them differently: every
// mentor on the site was invited, or no account holds the Mentor role at all, which is not a fact
// about invitations, and "Every one of the mentors has been invited." is untrue of a list with no
// mentor on it. The card counts the accounts holding the role, invited or not, and says plainly that
// there is none, as the Students screen does for its own filters. A student and an administrator are
// accounts, and not mentors.
$card_text = static function ( $html ) {
	return trim( preg_replace( '/\s+/', ' ', preg_replace( '/<[^>]+>/', ' ', between( $html, '<div class="wpcpm-card wpcpm-invites">', '</div>' ) ) ) );
};
$every_one = 'Invitations Every one of the mentors has been invited. To send somebody a fresh link, use Resend invite on their row.';

reset_site();
mentor( 20, 'Sam Student', 'sstudent', array( WPCPM_Roles::ROLE_STUDENT ) );
mentor( 21, 'Ola Admin', 'oadmin', array( 'administrator' ) );
manager( 905 );
$nobody_page = html_of( page_for( screen() ) );
ck( 'on a site with no Mentor account, though a student and an administrator are accounts, the card says no mentor has one and offers no button, and does not say every one was invited',
	array( $card_text( $nobody_page ), isset( forms_by_action( $nobody_page )[ WPCPM_Mentors::ACTION_BULK ] ) ),
	array( 'Invitations No mentor has an account on the site yet.', false ) );

reset_site();
mentor( 11, 'Ada Kowalski', 'akowalski', array( WPCPM_Roles::ROLE_MENTOR ), 4, 2, 1, 1700000000 );
mentor( 15, 'Aria Stone', 'astone', array( WPCPM_Roles::ROLE_MENTOR ), 0, 3, 1, 1700000000 );
manager( 906 );
$invited_page = html_of( page_for( screen() ) );
ck( 'where every mentor was invited, the card still says every one was, and not that none has an account',
	array( $card_text( $invited_page ), isset( forms_by_action( $invited_page )[ WPCPM_Mentors::ACTION_BULK ] ) ),
	array( $every_one, false ) );

three_mentors();
manager( 907 );
$never_page = html_of( page_for( screen() ) );
ck( 'and where mentors were never invited, it offers the button as before, and says neither',
	array(
		has( isset( forms_by_action( $never_page )[ WPCPM_Mentors::ACTION_BULK ] ) ? forms_by_action( $never_page )[ WPCPM_Mentors::ACTION_BULK ] : '', '>Invite 2 mentors who have never been invited</button>' ),
		has( $never_page, 'No mentor has an account' ),
		has( $never_page, 'Every one of the mentors has been invited.' ),
	),
	array( true, false, false ) );

echo "\n=== The search: the name, the username and the email ===\n";

three_mentors();
$found = array();
foreach ( array( 'KOWAL', 'bdiaz', 'cahn@example', 'ahn' ) as $term ) {
	$found[ $term ] = row_ids( html_of( draw( screen( array( 's' => $term ) ) ) ) );
}

ck( 'whatever the case, by the name, the username or the email',
	$found,
	array(
		'KOWAL'        => array( 11 ),
		'bdiaz'        => array( 12 ),
		'cahn@example' => array( 13 ),
		'ahn'          => array( 13 ),
	) );

$searched = html_of( draw( screen( array( 's' => 'bdiaz' ) ) ) );

ck( 'WordPress is asked for the Mentor accounts the search finds, "contains", over the username, the email and the name',
	array( arg( first_query( 'page' ), 'search' ), arg( first_query( 'page' ), 'search_columns' ), arg( first_query( 'page' ), 'role' ) ),
	array( '*bdiaz*', array( 'user_login', 'user_email', 'display_name' ), WPCPM_Roles::ROLE_MENTOR ) );
ck( 'the views count the whole list, not the search, as WordPress\'s own views do',
	view_counts( $searched ),
	array(
		'all'           => '3',
		'invited'       => '1',
		'never-invited' => '2',
		'no-students'   => '1',
	) );

$nobody = html_of( draw( screen( array( 's' => 'zzz' ) ) ) );

ck( 'a search nobody matches says so, rather than that no accounts exist', array( row_ids( $nobody ), has( $nobody, 'No mentor accounts found.' ) ), array( array(), true ) );

echo "\n=== The search: a Mentors record ID finds the account that holds it ===\n";

// A record ID is rec and fourteen letters or digits, and its case counts. Ada, Bruno and Cleo hold one each
// (the Mentor role is what lists them); a student and an administrator hold one too, and neither is on the list.
// The list narrows to IDs of its own reading when a record ID is searched, so the query stand-in models `include` here.
$GLOBALS['query_include'] = true;
five_mentors();
$ADA   = 'recMENTOR00000011';
$BRUNO = 'recMENTOR00000012';
$CLEO  = 'recMENTOR00000013';
foreach ( array( 11 => $ADA, 12 => $BRUNO, 13 => $CLEO, 20 => 'recMENTOR00000020', 21 => 'recMENTOR00000021' ) as $holder => $record ) {
	$GLOBALS['umeta'][ $holder ][ WPCPM_Mentors_Sync::META_RECORD_ID ] = $record;
}
// Beth's name quotes Bruno's record ID, so a search of the name finds her and the record ID finds both.
$GLOBALS['users'][14]->display_name = 'Quoting ' . $BRUNO;

$ids_for = function ( $term, array $more = array() ) {
	return row_ids( html_of( draw( screen( array_merge( array( 's' => $term ), $more ) ) ) ) );
};

// What a search finds, pinned before the record ID joined it: the name, the username and the email as they were,
// and a record ID nobody holds as nothing, by the same query WordPress was always asked.
ck( 'a name, a username and an email address find what they found, with the same query as before',
	array( $ids_for( 'KOWAL' ), $ids_for( 'bdiaz' ), $ids_for( 'cahn@example' ), $ids_for( 'quoting' ) ),
	array( array( 11 ), array( 12 ), array( 13 ), array( 14 ) ) );
$unheld = html_of( draw( screen( array( 's' => 'recMENTOR00000099' ) ) ) );
ck( 'a record ID that nobody holds finds nobody, and says so, rather than listing every account',
	array( row_ids( $unheld ), has( $unheld, 'No mentor accounts found.' ) ),
	array( array(), true ) );
// The last query for a page of accounts is the list's own; a record ID is looked up first, by a query of its own.
$unheld_pages = queries( 'page' );
$unheld_page  = end( $unheld_pages );
ck( 'and WordPress was asked for the list as it asks for any words: the search, over the three columns, with no IDs of its own',
	array( arg( $unheld_page, 'search' ), arg( $unheld_page, 'search_columns' ), arg( $unheld_page, 'include' ) ),
	array( '*recMENTOR00000099*', array( 'user_login', 'user_email', 'display_name' ), 'absent' ) );
ck( 'a part of a record ID, one too long and the same in another case are words like any other: Beth\'s name quotes Bruno\'s ID, so a part of it and its lower case find Beth, as a search of the names always did, and never Bruno',
	array( $ids_for( 'recMENTOR0000001' ), $ids_for( 'recMENTOR000000111' ), $ids_for( strtolower( $BRUNO ) ) ),
	array( array( 14 ), array(), array( 14 ) ) );

// What the record ID adds.
ck( 'a Mentors record ID finds the Mentor account that holds it, with or without white space around it',
	array( $ids_for( $ADA ), $ids_for( $CLEO ), $ids_for( '  ' . $CLEO . '  ' ) ),
	array( array( 11 ), array( 13 ), array( 13 ) ) );
ck( 'and keeps what a search of the words finds: Bruno\'s ID is held by Bruno and quoted in Beth\'s name, and both are listed',
	$ids_for( $BRUNO ),
	array( 12, 14 ) );
ck( 'the account of a student or an Administrator that holds a Mentors record ID is not a Mentor account, so it is not listed',
	array( $ids_for( 'recMENTOR00000020' ), $ids_for( 'recMENTOR00000021' ) ),
	array( array(), array() ) );
ck( 'a view still applies: Cleo is in No students and Ada is not, and Ada is in Invited',
	array( $ids_for( $CLEO, array( 'wpcpm_view' => 'no-students' ) ), $ids_for( $ADA, array( 'wpcpm_view' => 'no-students' ) ), $ids_for( $ADA, array( 'wpcpm_view' => 'invited' ) ), $ids_for( $ADA, array( 'wpcpm_view' => 'never-invited' ) ) ),
	array( array( 13 ), array(), array( 11 ), array() ) );
ck( 'and so does a sort, the Students and Status sorts included, which order the whole list themselves',
	array( $ids_for( $BRUNO, array( 'orderby' => 'students', 'order' => 'desc' ) ), $ids_for( $BRUNO, array( 'orderby' => 'status', 'order' => 'asc' ) ), $ids_for( $BRUNO, array( 'orderby' => 'name', 'order' => 'desc' ) ), $ids_for( $CLEO, array( 'orderby' => 'students', 'wpcpm_view' => 'no-students' ) ) ),
	array( array( 12, 14 ), array( 12, 14 ), array( 14, 12 ), array( 13 ) ) );
ck( 'the views still count the whole list, not the search',
	view_counts( html_of( draw( screen( array( 's' => $ADA ) ) ) ) ),
	array(
		'all'           => '5',
		'invited'       => '2',
		'never-invited' => '3',
		'no-students'   => '2',
	) );
$GLOBALS['query_include'] = false;

echo "\n=== The sorts: Mentor, Username, Students and Status, and not Past ===\n";

five_mentors();
$plain = html_of( draw( screen() ) );

ck( 'Mentor sorts by name, Username by username, Students by the count of current students and Status by the flag the sync writes; Past does not sort',
	array(
		sort_of( $plain, 'name' ),
		sort_of( $plain, 'login' ),
		sort_of( $plain, 'students' ),
		sort_of( $plain, 'past' ),
		sort_of( $plain, 'status' ),
	),
	array( 'display_name', 'login', 'students', 'not sortable', 'status' ) );
ck( 'a list nobody sorted is by name, A to Z: Ada, Aria, Beth, Bruno, Cleo', row_ids( $plain ), array( 11, 15, 14, 12, 13 ) );
ck( 'Username sorts Z to A as asked', row_ids( html_of( draw( screen( array( 'orderby' => 'login', 'order' => 'desc' ) ) ) ) ), array( 13, 14, 12, 15, 11 ) );

$by_students   = draw( screen( array( 'orderby' => 'students', 'order' => 'asc' ) ) );
$students_read = $GLOBALS['queries'];

ck( 'Students A to Z, the fewest first, each count\'s mentors by name: Aria\'s written 0 and Cleo\'s, which the sync never wrote, read as the 0 her cell shows; Beth and Bruno\'s one; Ada\'s four',
	got(
		$by_students,
		function ( $out ) {
			return row_ids( html_of( $out ) );
		}
	),
	array( 15, 13, 14, 12, 11 ) );
ck( 'Students Z to A, the most first, each count\'s mentors still by name',
	row_ids( html_of( draw( screen( array( 'orderby' => 'students', 'order' => 'desc' ) ) ) ) ),
	array( 11, 14, 12, 15, 13 ) );
ck( 'Status A to Z, Active first, each by name: Ada, Aria, Bruno, then Not in Airtable, Beth, whom the sync no longer finds, and Cleo, who holds no flag at all, as her cell reads',
	row_ids( html_of( draw( screen( array( 'orderby' => 'status', 'order' => 'asc' ) ) ) ) ),
	array( 11, 15, 12, 14, 13 ) );
ck( 'Status Z to A, Not in Airtable first, each still by name',
	row_ids( html_of( draw( screen( array( 'orderby' => 'status', 'order' => 'desc' ) ) ) ) ),
	array( 14, 13, 11, 15, 12 ) );

$GLOBALS['queries'] = $students_read;

ck( 'a sort by a value lists every account, counted: one read of every Mentor account the list may hold, whole, which the table orders itself, and none WordPress is asked to sort by the value or to page',
	array( displaying( html_of( $by_students ) ), count( queries( 'every' ) ), arg( first_query( 'every' ), 'orderby' ), arg( first_query( 'every' ), 'role' ), count( queries( 'page' ) ) ),
	array( '5 items', 1, 'ID', WPCPM_Roles::ROLE_MENTOR, 0 ) );

$GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] = 2;
$second = html_of( draw( screen( array( 'orderby' => 'students', 'order' => 'asc', 'paged' => '2' ) ) ) );
unset( $GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] );

ck( 'two a page, the second page of Students A to Z is the third and the fourth, Beth then Bruno, and the pagination counts all five',
	array( row_ids( $second ), displaying( $second ) ),
	array( array( 14, 12 ), '5 items' ) );

$sorted_view   = html_of( draw( screen( array( 'orderby' => 'students', 'wpcpm_view' => 'never-invited' ) ) ) );
$sorted_search = html_of( draw( screen( array( 'orderby' => 'status', 'order' => 'desc', 's' => 'o' ) ) ) );

ck( 'sorted by a value, a view keeps to the view and a search to what the search found',
	array( row_ids( $sorted_view ), displaying( $sorted_view ), row_ids( $sorted_search ), displaying( $sorted_search ) ),
	array( array( 13, 14, 12 ), '3 items', array( 13, 11, 15, 12 ), '4 items' ) );

preg_match( "/<th scope=\"col\" id='students' class='([^']*)'/", html_of( $by_students ), $marked );

ck( 'the Students header says the list is sorted by it, A to Z', isset( $marked[1] ) ? $marked[1] : '', 'manage-column column-students sorted asc' );

// The base asks for the name sort in WP_User_Query's array form, so a table that sorts some of its
// columns itself reads what the list is sorted by from the array's first key.
$sorted_as_array = run(
	function () {
		$query = new ReflectionMethod( 'WPCPM_Mentors_Table', 'query' );

		// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$query->setAccessible( true );
		}

		request( screen() );
		$found = $query->invoke(
			new WPCPM_Mentors_Table(),
			array(
				'role'        => WPCPM_Roles::ROLE_MENTOR,
				'number'      => 20,
				'offset'      => 0,
				'orderby'     => array(
					'students' => 'ASC',
					'ID'       => 'ASC',
				),
				'order'       => 'ASC',
				'count_total' => true,
			)
		);

		return array_map(
			function ( $user ) {
				return $user->ID;
			},
			$found['items']
		);
	}
);

ck( 'asked for the Students sort in the array form, the table still sorts by the count, reading the array\'s first key',
	got(
		$sorted_as_array,
		function ( $out ) {
			return $out['value'];
		}
	),
	array( 15, 13, 14, 12, 11 ) );

echo "\n=== The No students view: the mentors whose Students column shows 0 ===\n";

// Five mentors: Ada's four and Bruno's and Beth's one are students they have; Aria's count is
// written 0 (past students only) and Cleo's was never written, and the column shows both as 0, so
// those two are the view. The view is the count the column shows, not a key being there or not.
five_mentors();
$html = html_of( draw( screen() ) );

ck( 'the views name No students beside Invited and Never invited, with its count, after them',
	array( array_keys( view_counts( $html ) ), view_counts( $html )['no-students'] ),
	array( array( 'all', 'invited', 'never-invited', 'no-students' ), '2' ) );
ck( 'its link is the Accounts tab naming the view, All is the view in force, and No students is not marked',
	array(
		has( $html, '<li class=\'no-students\'><a href="https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=accounts&#038;wpcpm_view=no-students">No students <span class="count">(2)</span></a></li>' ),
		has( $html, '<a href="https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=accounts" class="current" aria-current="page">All ' ),
	),
	array( true, true ) );

// The view's count reads the Students count of every Mentor account, one by one, and a cold read of
// an account's meta is a query: the accounts' meta is loaded in one go first, so the list's draw
// costs one query for it and not one for each mentor.
$GLOBALS['reads'] = array();
draw( screen() );
$primed_at        = array_keys( preg_grep( '/^prime /', $GLOBALS['reads'] ) );
$first_count_read = array_keys( preg_grep( '/^meta \d+ ' . preg_quote( WPCPM_Mentors_Sync::META_COUNT, '/' ) . '$/', $GLOBALS['reads'] ) );

ck( 'the Mentor accounts\' meta is loaded once for the view\'s count, all five accounts and no other, before any count is read',
	array( count( $primed_at ), isset( $GLOBALS['reads'][ $primed_at[0] ] ) ? $GLOBALS['reads'][ $primed_at[0] ] : '', isset( $primed_at[0], $first_count_read[0] ) && $primed_at[0] < $first_count_read[0] ),
	array( 1, 'prime user 11,12,13,14,15', true ) );

// The count asks WordPress for IDs, and the program's own site answers with rows (see
// `WPCPM_Roles::id_of()`). Cast to an int, every row is account 1, with a warning for each: the
// meta loaded would be account 1's alone and the count every mentor's, since account 1 has none.
$warnings               = array();
$GLOBALS['ids_as_rows'] = true;
$GLOBALS['reads']       = array();
set_error_handler( static function ( $number, $message ) use ( &$warnings ) { $warnings[] = $message; return true; } );
$by_rows = view_counts( html_of( draw( screen() ) ) );
restore_error_handler();
$GLOBALS['ids_as_rows'] = false;

ck( 'the same where WordPress answers a request for IDs with rows, as the program\'s own site does: No students counts Aria and Cleo, the five accounts\' meta is loaded, and nothing warns',
	array( isset( $by_rows['no-students'] ) ? $by_rows['no-students'] : 'absent', array_values( preg_grep( '/^prime /', $GLOBALS['reads'] ) ), $warnings ),
	array( '2', array( 'prime user 11,12,13,14,15' ), array() ) );

$without = html_of( draw( screen( array( 'wpcpm_view' => 'no-students' ) ) ) );

ck( 'the No students view lists Aria, whose count is written 0, and Cleo, whose count was never written, by name, and every one shows 0 in the Students column',
	array( row_ids( $without ), array_map( function ( $id ) use ( $without ) { return cell( row_for( $without, $id ), 'students' ); }, row_ids( $without ) ) ),
	array( array( 15, 13 ), array( '0', '0' ) ) );
ck( 'no mentor with a student is on it, the one whose flag is off (Beth) included',
	array( in_array( 11, row_ids( $without ), true ), in_array( 12, row_ids( $without ), true ), in_array( 14, row_ids( $without ), true ) ),
	array( false, false, false ) );
ck( 'the heading and the pagination count the view\'s accounts, and the views still count the whole list',
	array( heading_count( $without ), displaying( $without ), view_counts( $without ) ),
	array( '2', '2 items', array( 'all' => '5', 'invited' => '2', 'never-invited' => '3', 'no-students' => '2' ) ) );
ck( 'the view in force is marked as WordPress marks it, and the form carries it, so a search or a filter stays on it',
	array( has( $without, 'wpcpm_view=no-students" class="current" aria-current="page">No students ' ), has( between( $without, '<form method="get"', '</form>' ), '<input type="hidden" name="wpcpm_view" value="no-students" />' ) ),
	array( true, true ) );
ck( 'the view asks WordPress for the Mentor accounts, whole, and for no meta clause: the count it filters by is the column\'s, not a key WordPress could join, and the marker the view\'s clause carries never reaches it',
	array( count( queries( 'every' ) ), arg( first_query( 'every' ), 'role' ), arg( first_query( 'every' ), 'meta_query' ), arg( first_query( 'every' ), 'search' ), count( queries( 'page' ) ) ),
	array( 1, WPCPM_Roles::ROLE_MENTOR, array(), 'absent', 0 ) );

$searched_without = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 's' => 'ahn' ) ) ) );
$searched_miss    = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 's' => 'kowal' ) ) ) );

ck( 'a search keeps to the view: "ahn" finds Cleo, and "kowal" finds nobody, because Ada Kowalski has students and is not in it; the views still count the whole list',
	array( row_ids( $searched_without ), row_ids( $searched_miss ), has( $searched_miss, 'No mentor accounts found.' ), view_counts( $searched_without )['no-students'] ),
	array( array( 13 ), array(), true, '2' ) );

$by_status = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 'orderby' => 'status', 'order' => 'asc' ) ) ) );
$by_login  = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 'orderby' => 'login', 'order' => 'desc' ) ) ) );
$by_count  = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 'orderby' => 'students', 'order' => 'desc' ) ) ) );

ck( 'sorted, the view keeps to its accounts: Status puts the Active mentor (Aria) first, Username Z to A runs Cleo then Aria, and Students, all of them 0, falls back to the name',
	array( row_ids( $by_status ), row_ids( $by_login ), row_ids( $by_count ), displaying( $by_status ) ),
	array( array( 15, 13 ), array( 13, 15 ), array( 15, 13 ), '2 items' ) );

$GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] = 1;
$page_one = html_of( draw( screen( array( 'wpcpm_view' => 'no-students' ) ) ) );
$page_two = html_of( draw( screen( array( 'wpcpm_view' => 'no-students', 'paged' => '2' ) ) ) );
unset( $GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] );

ck( 'one a page, the view pages over its own accounts: Aria, then Cleo, and the pagination counts the two',
	array( row_ids( $page_one ), row_ids( $page_two ), displaying( $page_two ) ),
	array( array( 15 ), array( 13 ), '2 items' ) );

// A mentor who gets a student leaves the view the moment the sync writes the count.
$GLOBALS['umeta'][15][ WPCPM_Mentors_Sync::META_COUNT ] = 3;
$moved = html_of( draw( screen( array( 'wpcpm_view' => 'no-students' ) ) ) );

ck( 'a mentor the sync gives a student leaves the view, and the count follows', array( row_ids( $moved ), view_counts( $moved )['no-students'] ), array( array( 13 ), '1' ) );

// Everybody has a student.
$GLOBALS['umeta'][13][ WPCPM_Mentors_Sync::META_COUNT ] = 1;
$none = html_of( draw( screen( array( 'wpcpm_view' => 'no-students' ) ) ) );

ck( 'with no mentor in it, the view says every mentor has a student rather than that no accounts exist',
	array( row_ids( $none ), view_counts( $none )['no-students'], has( $none, 'Every mentor account has a current student.' ) ),
	array( array(), '0', true ) );

three_mentors();
$unknown = html_of( draw( screen( array( 'wpcpm_view' => 'no-such-view' ) ) ) );

ck( 'a view the table does not have is All, as it was', array( row_ids( $unknown ), has( $unknown, 'wpcpm_view=no-students' ) ), array( array( 11, 12, 13 ), true ) );

echo "\n=== Two mentors of one value and one name, where one page ends and the next begins ===\n";

// A row a page, so the boundary between two pages falls between the two Sam Riveras, whose count and
// flag are the same: the table's order has to settle them, or one could show on both pages and the
// other on neither.
reset_site();
mentor( 51, 'Sam Rivera', 'srivera', array( WPCPM_Roles::ROLE_MENTOR ), 2, 0, 1 );
mentor( 52, 'Sam Rivera', 'sriveraortiz', array( WPCPM_Roles::ROLE_MENTOR ), 2, 0, 1 );
mentor( 53, 'Tia Rivera', 'trivera', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
$GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] = 1;

$pages = array();
foreach ( array( 'students', 'status' ) as $sort ) {
	foreach ( array( 'asc', 'desc' ) as $way ) {
		foreach ( array( '1', '2', '3' ) as $number ) {
			$pages[ $sort . ' ' . $way ][] = row_ids( html_of( draw( screen( array( 'orderby' => $sort, 'order' => $way, 'paged' => $number ) ) ) ) );
		}
	}
}

unset( $GLOBALS['umeta'][1]['wpcpm_mentors_per_page'] );

ck( 'each Sam Rivera is on a page of their own, by either sort and either way: of one value and one name, the lower ID first',
	$pages,
	array(
		'students asc'  => array( array( 53 ), array( 51 ), array( 52 ) ),
		'students desc' => array( array( 51 ), array( 52 ), array( 53 ) ),
		'status asc'    => array( array( 51 ), array( 52 ), array( 53 ) ),
		'status desc'   => array( array( 51 ), array( 52 ), array( 53 ) ),
	) );

// PHP's sort is stable since 8.0, and the read comes back in ID order, so on the PHP here the two
// Sam Riveras keep their order whether or not the table's order settles them: the order the table
// sorts by is asked directly, for two accounts of one value and one name, either way round, so the
// ID that settles them on PHP 7.4, whose sort may put two equal items either way round, is pinned
// on any PHP.
$settled = run(
	function () {
		$compare = new ReflectionMethod( 'WPCPM_Mentors_Table', 'compare_accounts' );

		// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$compare->setAccessible( true );
		}

		$lower  = array(
			'user'  => $GLOBALS['users'][51],
			'value' => 2,
		);
		$higher = array(
			'user'  => $GLOBALS['users'][52],
			'value' => 2,
		);

		return array(
			$compare->invoke( null, $lower, $higher, false ) < 0,
			$compare->invoke( null, $lower, $higher, true ) < 0,
			$compare->invoke( null, $higher, $lower, false ) > 0,
			$compare->invoke( null, $higher, $lower, true ) > 0,
		);
	}
);

ck( 'and the order itself says so: of two accounts of one value and one name, the lower ID comes first, whichever way the values run and whichever of the two is asked about first',
	got(
		$settled,
		function ( $out ) {
			return $out['value'];
		}
	),
	array( true, true, true, true ) );

echo "\n=== Names within one value, read as a reader reads them ===\n";

// The mentors are international, and a name compared byte by byte puts every name that opens on an
// accented letter after Z, where a reader of the list looks for it among its plain letter.
reset_site();
mentor( 61, 'Zofia Nowak', 'znowak', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
mentor( 62, 'Łukasz Wójcik', 'lwojcik', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
mentor( 63, 'Álvaro Núñez', 'anunez', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
mentor( 64, 'alba Ruiz', 'aruiz', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );

ck( 'within one value, names run A to Z without regard to case or accents, by Students and by Status: alba Ruiz, written lowercase, then Álvaro, then Łukasz among the L\'s, then Zofia',
	array(
		row_ids( html_of( draw( screen( array( 'orderby' => 'students', 'order' => 'asc' ) ) ) ) ),
		row_ids( html_of( draw( screen( array( 'orderby' => 'status', 'order' => 'desc' ) ) ) ) ),
	),
	array( array( 64, 63, 62, 61 ), array( 64, 63, 62, 61 ) ) );

echo "\n=== Send invite and Resend invite on the ticked accounts, handled before the screen draws ===\n";

three_mentors();

// What the list's form sends besides the choice: core's nonce and the address it came from; and
// what a press of its Apply button adds, the button's name, which core gives it from WordPress 6.7
// on, as the version here does. A search is sent without it.
$sent_with = array(
	'_wpnonce'         => wp_create_nonce( 'bulk-mentors' ),
	'_wp_http_referer' => '/wp-admin/admin.php?page=wpcpm-mentors&tab=accounts',
	'action2'          => '-1',
);
$applied   = array_merge( $sent_with, array( 'bulk_action' => 'Apply' ) );
$accounts  = array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts' ) );

manager( 2 );
$sent       = press( screen( array_merge( $applied, array( 'action' => 'invite', 'users' => array( '12', '13' ) ) ) ) );
$sent_reads = $GLOBALS['reads'];

ck( 'Send invite on Bruno and Cleo, never invited, queues the two',
	got(
		$sent,
		function () {
			return WPCPM_Mail::queue();
		}
	),
	array( 12, 13 ) );
ck( 'through the queue the invitations card uses, which records the run the card reports, and sends nothing yet',
	array( WPCPM_Mail::run() ? WPCPM_Mail::run()['total'] : 0, $GLOBALS['mails'] ),
	array( 2, array() ) );
ck( 'then back to the Accounts tab', link_of( $sent['redirect'] ), $accounts );
ck( 'the list\'s nonce was the one asked about', $GLOBALS['nonce_checks'], array( 'bulk-mentors' ) );
ck( 'the ticked accounts are read in one go, with their meta, before any of them is looked at',
	array( isset( $sent_reads[0] ) ? $sent_reads[0] : 'nothing read', count( preg_grep( '/^cache /', $sent_reads ) ) ),
	array( 'cache 12,13', 1 ) );
ck( 'and the screen says how many were queued, in the words every audience\'s list uses',
	html_of( notice_now() ),
	'<div class="notice notice-success is-dismissible"><p>2 invitations queued. They go out in the background, and the progress is shown below.</p></div>' );

manager( 3 );
$again = press( screen( array_merge( $applied, array( 'action' => 'reinvite', 'users' => array( '11', '12' ) ) ) ) );

ck( 'Resend invite on Ada and Bruno queues Ada, invited before, and skips Bruno, never invited',
	got(
		$again,
		function () {
			return WPCPM_Mail::queue();
		}
	),
	array( 11 ) );
ck( 'one account at a time, not through the card\'s run, which stays its own button\'s: Ada waits in the queue, and nothing is sent yet', array( WPCPM_Mail::queue(), WPCPM_Mail::run(), $GLOBALS['mails'] ), array( array( 11 ), array(), array() ) );
ck( 'the screen says so, and that the new link replaces the old one',
	html_of( notice_now() ),
	'<div class="notice notice-success is-dismissible"><p>1 invitation queued. It goes out with the next batch and replaces the link in any earlier invitation.</p></div>' );

manager( 4 );
$nothing = press( screen( array_merge( $applied, array( 'action' => 'invite' ) ) ) );

ck( 'with nothing ticked, the press queues nobody, returns to the list and says why',
	array( link_of( $nothing['redirect'] ) === $accounts, WPCPM_Mail::queue(), html_of( notice_now() ) ),
	array( true, array(), '<div class="notice notice-info is-dismissible"><p>Nothing to send: no accounts were selected.</p></div>' ) );

manager( 5 );
press( screen( array_merge( $applied, array( 'action' => 'invite', 'users' => array( '20', '12', '999', '12' ) ) ) ) );

ck( 'every ticked ID is checked against the Mentor role: the student and an ID nobody holds are skipped, a repeat counts once',
	array( WPCPM_Mail::queue(), html_of( notice_now() ) ),
	array( array( 12 ), '<div class="notice notice-success is-dismissible"><p>1 invitation queued. It goes out in the background, and the progress is shown below.</p></div>' ) );

manager( 6 );
$kept = press(
	screen(
		array_merge(
			$applied,
			array(
				'action'     => 'invite',
				'users'      => array( '13' ),
				'wpcpm_view' => 'never-invited',
				's'          => 'cleo',
				'orderby'    => 'students',
				'order'      => 'desc',
				'paged'      => '2',
			)
		)
	)
);

ck( 'the press returns to the list as it was, its view, search, sort and page, and none of the form\'s own fields',
	link_of( $kept['redirect'] ),
	array(
		'https://example.test/wp-admin/admin.php',
		array(
			'page'       => 'wpcpm-mentors',
			'tab'        => 'accounts',
			'wpcpm_view' => 'never-invited',
			's'          => 'cleo',
			'orderby'    => 'students',
			'order'      => 'desc',
			'paged'      => '2',
		),
	) );

manager( 8 );
$forged = press( screen( array_merge( $applied, array( '_wpnonce' => 'forged', 'action' => 'invite', 'users' => array( '12', '13' ) ) ) ) );

ck( 'a press with the wrong nonce dies with WordPress\'s own sentence, before any account is read or queued',
	array( $forged['died'], $GLOBALS['reads'], WPCPM_Mail::queue() ),
	array( 'The link you followed has expired.', array(), array() ) );

manager( 9 );
$GLOBALS['caps'] = false;
$refused         = press( screen( array_merge( $applied, array( 'action' => 'invite', 'users' => array( '12' ) ) ) ) );
$GLOBALS['caps'] = true;

ck( 'somebody without the program\'s capability is refused before the nonce is asked about or anything is read',
	array( $refused['died'], $GLOBALS['nonce_checks'], $GLOBALS['reads'], WPCPM_Mail::queue() ),
	array( 'You do not have permission to manage the program.', array(), array(), array() ) );

manager( 10 );
$other = press( screen( array( 'action' => 'delete', 'users' => array( '12' ), 'bulk_action' => 'Apply' ) ) );

ck( 'a bulk action the list does not have does nothing: the screen draws, no nonce is asked about, nobody is queued',
	array( $other['value'], $GLOBALS['nonce_checks'], WPCPM_Mail::queue() ),
	array( 'drawn', array(), array() ) );

manager( 31 );
$searched = press( screen( array_merge( $sent_with, array( 'action' => '-1', 's' => 'ada' ) ) ) );

ck( 'a search sent from the list\'s form comes back to the same list without the form\'s nonce, as core\'s own lists do',
	link_of( $searched['redirect'] ),
	array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts', 's' => 'ada' ) ) );
ck( 'and nothing is asked about or queued on the way', array( '' !== $searched['redirect'], $GLOBALS['nonce_checks'], WPCPM_Mail::queue() ), array( true, array(), array() ) );

// A search pressed with Send invite chosen and Bruno ticked is a search: the form is sent without
// Apply, so nothing is asked about or queued, and the press comes back to the list, searched.
manager( 32 );
$searched_invite = press( screen( array_merge( $sent_with, array( 'action' => 'invite', 'users' => array( '12' ), 's' => 'bruno' ) ) ) );

ck( 'a search pressed with Send invite chosen and Bruno ticked queues nobody and asks about no nonce: the press comes back to the list, searched',
	array( WPCPM_Mail::queue(), $GLOBALS['nonce_checks'], link_of( $searched_invite['redirect'] ) ),
	array( array(), array(), array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts', 's' => 'bruno' ) ) ) );

echo "\n=== A row's invitation: a nonce link to the Mentors module's own handler ===\n";

three_mentors();
manager( 40 );
$rows       = html_of( draw( screen() ) );
$bruno_link = link_of( actions_in( row_for( $rows, 12 ) )['invite'] ?? '' );

ck( 'Bruno\'s Send invite goes to the module\'s invite handler with his account, the tab to come back to and the nonce that handler checks, keyed to his account',
	array( $bruno_link[0], arg( $bruno_link[1], 'action' ), arg( $bruno_link[1], 'user' ), arg( $bruno_link[1], 'wpcpm_tab' ), arg( $bruno_link[1], '_wpnonce' ) ),
	array( 'https://example.test/wp-admin/admin-post.php', WPCPM_Mentors::ACTION_INVITE, '12', 'accounts', wp_create_nonce( WPCPM_Mentors::ACTION_INVITE . '_12' ) ) );

request( $bruno_link[1] );
$followed = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

ck( 'followed, it sends Bruno his invitation now, as the row\'s form did, and stamps his account',
	array( $GLOBALS['mails'], isset( $GLOBALS['umeta'][12]['wpcpm_mentor_invited'] ) && is_int( $GLOBALS['umeta'][12]['wpcpm_mentor_invited'] ) ),
	array( array( 12 ), true ) );
ck( 'then returns to the Accounts tab, saying the email went',
	array( link_of( $followed['redirect'] ), has( html_of( notice_now() ), 'Invitation email sent to Bruno Diaz.' ) ),
	array( $accounts, true ) );

manager( 41 );
$ada_link = link_of( actions_in( row_for( $rows, 11 ) )['reinvite'] ?? '' );
request( $ada_link[1] );
run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

ck( 'Ada\'s Resend invite sends her a fresh one', $GLOBALS['mails'], array( 11 ) );

manager( 42 );
request( array( 'action' => WPCPM_Mentors::ACTION_INVITE ), array( 'user_id' => '13', '_wpnonce' => wp_create_nonce( WPCPM_Mentors::ACTION_INVITE . '_13' ) ) );
$posted = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

// The account is read from the row's link alone: no form in the plugin posts one, so a posted
// account names nobody, the nonce asked is keyed to no account, and the request dies there.
ck( 'an account posted by a form is not read: the request names no account, dies at the nonce keyed to none, and sends nothing', array( $posted['died'], $GLOBALS['nonce_checks'], $GLOBALS['mails'] ), array( 'The link you followed has expired.', array( WPCPM_Mentors::ACTION_INVITE . '_0' ), array() ) );

manager( 43 );
request( array_merge( $bruno_link[1], array( '_wpnonce' => 'forged' ) ) );
$forged = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

ck( 'with the wrong nonce the link dies before any account is read, and sends nothing',
	array( $forged['died'], $GLOBALS['reads'], $GLOBALS['mails'] ),
	array( 'The link you followed has expired.', array(), array() ) );

// The nonce is keyed to the account, so a link taken from one row is no use on another: the
// handler's own action alone, which every row's link was signed with before, is refused, and so is
// Bruno's link pointed at Cleo's account.
manager( 35 );
request( array_merge( $bruno_link[1], array( '_wpnonce' => wp_create_nonce( WPCPM_Mentors::ACTION_INVITE ) ) ) );
$unkeyed = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);
$unkeyed_asked = $GLOBALS['nonce_checks'];
manager( 36 );
request( array_merge( $bruno_link[1], array( 'user' => '13' ) ) );
$borrowed = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

ck( 'the link verifies only under the nonce keyed to its account: the handler\'s unkeyed nonce is refused, and so is Bruno\'s nonce on Cleo\'s account, each before anything is sent',
	array( $unkeyed['died'], $unkeyed_asked, $borrowed['died'], $GLOBALS['nonce_checks'], $GLOBALS['mails'] ),
	array( 'The link you followed has expired.', array( WPCPM_Mentors::ACTION_INVITE . '_12' ), 'The link you followed has expired.', array( WPCPM_Mentors::ACTION_INVITE . '_13' ), array() ) );

// A link to an account nobody holds, as a row left open while the account went: the send fails,
// and the Accounts tab, which prints no sync error, says what failed without pointing below.
manager( 44 );
request( array_merge( $bruno_link[1], array( 'user' => '999', '_wpnonce' => wp_create_nonce( WPCPM_Mentors::ACTION_INVITE . '_999' ) ) ) );
$failed = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);

ck( 'a row\'s send that fails comes back to the Accounts tab, which says the invitation could not be sent, and sends nothing',
	array( link_of( $failed['redirect'] ), html_of( notice_now() ), $GLOBALS['mails'] ),
	array( $accounts, '<div class="notice notice-error is-dismissible"><p>The invitation could not be sent.</p></div>', array() ) );

echo "\n=== A row's invitation comes back to the list's page ===\n";

// Three never invited whose names hold "Norte", one invited among them, and one never invited
// elsewhere; a page a row, so the view, the search and the sort by the most students leave three
// pages, and the second holds Hal.
reset_site();
mentor( 41, 'Gia Norte', 'gnorte', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
mentor( 42, 'Hal Norte', 'hnorte', array( WPCPM_Roles::ROLE_MENTOR ), 2, 0, 1 );
mentor( 43, 'Ivo Norte', 'inorte', array( WPCPM_Roles::ROLE_MENTOR ), 3, 0, 1 );
mentor( 44, 'Jo Norte', 'jnorte', array( WPCPM_Roles::ROLE_MENTOR ), 4, 0, 1, 1700000000 );
mentor( 45, 'Kai Sur', 'ksur', array( WPCPM_Roles::ROLE_MENTOR ), 5, 0, 1 );
manager( 260 );
$GLOBALS['umeta'][260]['wpcpm_mentors_per_page'] = 1;

$place   = array(
	'wpcpm_view' => 'never-invited',
	's'          => 'norte',
	'orderby'    => 'students',
	'order'      => 'desc',
	'paged'      => '2',
);
$on_page = html_of( draw( screen( $place ) ) );
$hal     = link_of( actions_in( row_for( $on_page, 42 ) )['invite'] ?? '' );
$carried = array();

foreach ( $place as $key => $value ) {
	$carried[ $key ] = arg( $hal[1], $key );
}

ck( 'the second page of the Never invited view, searched and sorted by the most students, is Hal\'s row', row_ids( $on_page ), array( 42 ) );
ck( 'his Send invite carries where the list stands, beside the handler\'s own action, account, tab and nonce',
	array( $carried, $hal[0], arg( $hal[1], 'action' ), arg( $hal[1], 'user' ), arg( $hal[1], 'wpcpm_tab' ), arg( $hal[1], '_wpnonce' ) ),
	array( $place, 'https://example.test/wp-admin/admin-post.php', WPCPM_Mentors::ACTION_INVITE, '42', 'accounts', wp_create_nonce( WPCPM_Mentors::ACTION_INVITE . '_42' ) ) );

request( $hal[1] );
$back    = run(
	function () {
		( new WPCPM_Mentors() )->handle_invite();
	}
);
$landing = link_of( $back['redirect'] );
$landed  = html_of( page_for( $landing[1] ) );

ck( 'followed, it sends Hal his invitation and comes back to that page of that list, as a press on the ticked accounts does',
	array( $GLOBALS['mails'], $landing ),
	array( array( 42 ), array( 'https://example.test/wp-admin/admin.php', array_merge( array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts' ), $place ) ) ) );
ck( 'where the Accounts tab says the email went, above the same list, two now that Hal has left the view, on its second page, Gia\'s',
	array( shown_tab( $landed ), notices_in( $landed ), displaying( $landed ), row_ids( $landed ) ),
	array( 'Accounts', '<div class="notice notice-success is-dismissible"><p>Invitation email sent to Hal Norte. It replaces the link in any earlier invitation, so ask them to use this newest email.</p></div>', '2 items', array( 41 ) ) );

unset( $GLOBALS['umeta'][260]['wpcpm_mentors_per_page'] );

echo "\n=== The screen's wiring: the load hook, the rows-per-page save, the names ===\n";

reset_site();
$GLOBALS['hooks'] = array();
$module           = new WPCPM_Mentors();
run(
	function () use ( $module ) {
		$module->boot();
	}
);

$on_menu = array();
foreach ( isset( $GLOBALS['hooks']['admin_menu'] ) ? $GLOBALS['hooks']['admin_menu'] : array() as $added ) {
	$on_menu[] = array( is_array( $added[0] ) ? ( is_object( $added[0][0] ) ? get_class( $added[0][0] ) : $added[0][0] ) . '::' . $added[0][1] : 'another callback', $added[1] );
}

ck( 'at boot, the module hooks its screen to the menu, after the menu is built', $on_menu, array( array( 'WPCPM_Mentors::hook_screen', 11 ) ) );

// What add_menu_page() leaves for the pages under the menu: the name their hooks are filed under.
$GLOBALS['admin_page_hooks'] = array( WPCPM_Admin::MENU_SLUG => 'wpcredits-program' );
foreach ( isset( $GLOBALS['hooks']['admin_menu'] ) ? $GLOBALS['hooks']['admin_menu'] : array() as $added ) {
	call_user_func( $added[0] );
}
$on_load = isset( $GLOBALS['hooks']['load-wpcredits-program_page_wpcpm-mentors'] ) ? $GLOBALS['hooks']['load-wpcredits-program_page_wpcpm-mentors'] : array();

ck( 'once the menu has added the page, the page\'s own load hook runs the screen\'s load',
	array( count( $on_load ), isset( $on_load[0][0][1] ) ? $on_load[0][0][1] : '', isset( $on_load[0][0][0] ) && $on_load[0][0][0] === $module ),
	array( 1, 'load_screen', true ) );

// Core files the menu under its translated title, so on a site in Spanish the page's hooks carry
// the Spanish name, and a hook named in English would never fire there.
$menu_callbacks              = isset( $GLOBALS['hooks']['admin_menu'] ) ? $GLOBALS['hooks']['admin_menu'] : array();
$GLOBALS['hooks']            = array();
$GLOBALS['admin_page_hooks'] = array( WPCPM_Admin::MENU_SLUG => 'programa-wpcredits' );
foreach ( $menu_callbacks as $added ) {
	call_user_func( $added[0] );
}

ck( 'on a site in another language, the load hook follows the name the menu was registered under',
	array_keys( $GLOBALS['hooks'] ), array( 'load-programa-wpcredits_page_wpcpm-mentors' ) );

$GLOBALS['hooks'] = array();
run(
	function () use ( $module ) {
		$module->boot();
	}
);

$saved = array();
foreach ( array( '50', '0', '1000' ) as $value ) {
	$saved[ $value ] = apply_filters( 'set_screen_option_wpcpm_mentors_per_page', false, 'wpcpm_mentors_per_page', $value );
}
$save_hook = isset( $GLOBALS['hooks']['set_screen_option_wpcpm_mentors_per_page'][0] ) ? $GLOBALS['hooks']['set_screen_option_wpcpm_mentors_per_page'][0] : array( null, 0, 0 );

ck( 'at boot too, the save\'s filter, with the three arguments core passes: 1 to 999 kept, anything else not stored',
	array( $saved, $save_hook[2] ),
	array(
		array(
			'50'   => 50,
			'0'    => false,
			'1000' => false,
		),
		3,
	) );

$names = run(
	function () {
		return array( WPCPM_Mentors::PER_PAGE_OPTION, WPCPM_Mentors_Table::per_page_option(), WPCPM_Mentors::TAB_ACCOUNTS, WPCPM_Accounts_Table::TAB, WPCPM_Mentors_Table::bulk_nonce_action(), WPCPM_Mentors::FLASH_DETAIL );
	}
);

ck( 'the module\'s names for the option and the tab are the table\'s, the bulk nonce is the Mentors\', and the count travels on a channel of its own',
	got(
		$names,
		function ( $out ) {
			return $out['value'];
		}
	),
	array( 'wpcpm_mentors_per_page', 'wpcpm_mentors_per_page', 'accounts', 'accounts', 'bulk-mentors', 'mentors_admin_detail' ) );

// The role and the stamp the invitations read are the table's own: the module names its table
// (`table_class()`), and the plumbing every accounts screen shares reads both from it, so neither is
// kept in a literal of the module's own. The stamp's name is left written once in the module, in the
// uninstall's list of keys, where no table is loaded. Read from the module's code and the shared
// plumbing's with their comments left out, so a docblock naming either is not read as a use of it.
reset_site();
mentor( 12, 'Bruno Diaz', 'bdiaz', array( WPCPM_Roles::ROLE_MENTOR ), 1, 0, 1 );
$stamps      = run(
	function () {
		WPCPM_Mentors_Sync::send_invite( 12 );

		return array( WPCPM_Mentors_Table::role(), WPCPM_Mentors_Table::invite_meta(), array_keys( $GLOBALS['umeta'][12] ) );
	}
);
$code_of     = function ( $file ) {
	return implode(
		'',
		array_map(
			function ( $token ) {
				if ( ! is_array( $token ) ) {
					return $token;
				}

				// Below PHP 8.0 a line comment's token holds its line's end: keep it, so no two lines join.
				return in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? ( "\n" === substr( $token[1], -1 ) ? "\n" : '' ) : $token[1];
			},
			token_get_all( (string) file_get_contents( WPCPM_PLUGIN_DIR . $file ) )
		)
	);
};
$module_code = $code_of( 'includes/modules/class-wpcpm-mentors.php' );
$screen_code = $code_of( 'includes/modules/trait-wpcpm-accounts-screen.php' );
$named       = run(
	function () {
		$method = new ReflectionMethod( 'WPCPM_Mentors', 'table_class' );

		// Needed on PHP 7.4, which this plugin still supports; a no-op since 8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke( null );
	}
);
$named_table = got(
	$named,
	function ( $out ) {
		return $out['value'];
	}
);

ck( 'the Mentor accounts table says which role and which stamp it reads, the stamp a row\'s send writes, and the module\'s invitations read them there, holding neither as a literal of their own',
	array(
		got(
			$stamps,
			function ( $out ) {
				return array( $out['value'][0], $out['value'][1], in_array( $out['value'][1], $out['value'][2], true ) );
			}
		),
		substr_count( $module_code . $screen_code, "'wpcpm_mentor_invited'" ),
		substr_count( $module_code . $screen_code, 'WPCPM_Roles::ROLE_MENTOR' ),
		$named_table,
		substr_count( $screen_code, 'WPCPM_Mail::never_invited( $table_class::role(), $table_class::invite_meta() )' ) > 0,
	),
	array( array( WPCPM_Roles::ROLE_MENTOR, 'wpcpm_mentor_invited', true ), 1, 1, 'WPCPM_Mentors_Table', true ) );
ck( 'the list queues through the accounts base, called on the Mentor accounts table, and the one queueing the module does itself is the invitations card\'s button',
	array(
		$named_table,
		substr_count( $module_code . $screen_code, '$table_class::queue_ticked(' ),
		substr_count( $module_code . $screen_code, 'WPCPM_Mail::queue_invites(' ),
		substr_count( $module_code . $screen_code, 'WPCPM_Mail::queue_invite(' ),
		substr_count( $module_code . $screen_code, 'WPCPM_Mail::may_invite(' ),
	),
	array( 'WPCPM_Mentors_Table', 1, 1, 0, 0 ) );

$selected = run(
	function () {
		return ( new ReflectionMethod( 'WPCPM_Mentors', 'invite_selected' ) )->isPrivate();
	}
);

ck( 'the call is the module\'s own, reached from the list\'s form once its nonce is checked, and nothing outside can hand it accounts',
	got(
		$selected,
		function ( $out ) {
			return $out['value'];
		}
	),
	true );

echo "\n=== The notices the card's own button and a stray count leave ===\n";

three_mentors();
manager( 50 );
WPCPM_Flash::set( 'mentors_admin', 'invites-queued' );

ck( 'the invitations card\'s button keeps its sentence',
	html_of( notice_now() ),
	'<div class="notice notice-success is-dismissible"><p>Invitations queued. They go out in the background, and the progress is shown below.</p></div>' );

manager( 51 );
WPCPM_Flash::set( 'mentors_admin', 'invites-queued' );
WPCPM_Flash::set(
	'mentors_admin_detail',
	array(
		'status' => 'invites-none',
		'resend' => false,
		'why'    => 'none-selected',
	)
);

ck( 'a count carried for another outcome is not printed under this one',
	html_of( notice_now() ),
	'<div class="notice notice-success is-dismissible"><p>Invitations queued. They go out in the background, and the progress is shown below.</p></div>' );

three_mentors();
manager( 52 );
WPCPM_Flash::set(
	'mentors_admin_detail',
	array(
		'status' => 'invites-queued',
		'resend' => false,
		'queued' => 7,
	)
);
request( array( 'action' => WPCPM_Mentors::ACTION_BULK ), array( '_wpnonce' => wp_create_nonce( WPCPM_Mentors::ACTION_BULK ) ) );
run(
	function () {
		( new WPCPM_Mentors() )->handle_bulk_invite();
	}
);

ck( 'a count a press on the ticked accounts left unprinted is not shown under the card\'s own button, which queues its two',
	array( WPCPM_Mail::queue(), html_of( notice_now() ) ),
	array( array( 12, 13 ), '<div class="notice notice-success is-dismissible"><p>Invitations queued. They go out in the background, and the progress is shown below.</p></div>' ) );

echo "\n=== The screen in four tabs, Waiting for review, Accounts, Engagement and Sync, in the bar every audience screen prints ===\n";

three_mentors();
manager( 200 );

$home       = 'https://example.test/wp-admin/admin.php?page=wpcpm-mentors';
$three_tabs = function ( $shown ) use ( $home ) {
	return array(
		'Secondary menu',
		array(
			array( $home . '&tab=queue', 'Waiting for review', 'queue' === $shown, 'queue' === $shown ),
			array( $home . '&tab=accounts', 'Accounts', 'accounts' === $shown, 'accounts' === $shown ),
			array( $home . '&tab=engagement', 'Engagement', 'engagement' === $shown, 'engagement' === $shown ),
			array( $home . '&tab=sync', 'Sync', 'sync' === $shown, 'sync' === $shown ),
		),
	);
};
$drawn      = array();
$bars       = array();

// The Engagement tab reads the whole site; here it is asked for its bar alone, over no mentors.
WPCPM_Mentor_Engagement::for_tests( array( 'accounts' => array(), 'notes' => array(), 'calls' => array() ) );

foreach ( array(
	'from the menu'                    => array( 'page' => 'wpcpm-mentors' ),
	'asked for Waiting for review'     => screen( array( 'tab' => 'queue' ) ),
	'asked for Accounts'               => screen(),
	'asked for Engagement'             => screen( array( 'tab' => 'engagement' ) ),
	'asked for Sync'                   => screen( array( 'tab' => 'sync' ) ),
	'asked for a tab it does not have' => screen( array( 'tab' => 'nope' ) ),
) as $case => $query ) {
	$drawn[ $case ] = page_for( $query );
	$bars[ $case ]  = got(
		$drawn[ $case ],
		function ( $out ) {
			return bar_of( html_of( $out ) );
		}
	);
}

WPCPM_Mentor_Engagement::for_tests( null );

ck( 'the bar holds four tabs, Waiting for review, Accounts, Engagement then Sync, each at the screen\'s address with its tab; with no application waiting, Accounts is the tab shown from the menu, when asked for and for a tab the screen does not have, and each other tab when asked for, marked for the eye and for a screen reader',
	$bars,
	array(
		'from the menu'                    => $three_tabs( 'accounts' ),
		'asked for Waiting for review'     => $three_tabs( 'queue' ),
		'asked for Accounts'               => $three_tabs( 'accounts' ),
		'asked for Engagement'             => $three_tabs( 'engagement' ),
		'asked for Sync'                   => $three_tabs( 'sync' ),
		'asked for a tab it does not have' => $three_tabs( 'accounts' ),
	) );
ck( 'a tab the screen does not have draws the Accounts tab itself, its list among it',
	has( html_of( $drawn['asked for a tab it does not have'] ), '<h2>Mentor accounts <span class="wpcpm-count">' ),
	true );

$printed_bar = run(
	function () {
		ob_start();

		try {
			WPCPM_Screen_Tabs::render(
				'wpcpm-mentors',
				array(
					'queue'      => 'Waiting for review',
					'accounts'   => 'Accounts',
					'engagement' => 'Engagement',
					'sync'       => 'Sync',
				),
				'accounts'
			);
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}
);
$menu_page   = html_of( $drawn['from the menu'] );

ck( 'the bar is the one every audience screen prints, `WPCPM_Screen_Tabs`\'s, tag for tag: the screen\'s one bar, right under its title and lede, and no heading holds it',
	array( '' !== html_of( $printed_bar ) && has( $menu_page, html_of( $printed_bar ) ), substr_count( $menu_page, 'nav-tab-wrapper' ), preg_match( '#<h[1-6][^>]*nav-tab-wrapper#', $menu_page ), has( $menu_page, '</p><nav class="nav-tab-wrapper wp-clearfix"' ) ),
	array( true, 1, 0, true ) );

$GLOBALS['l10n'] = array(
	'Waiting for review' => 'En espera de revisión',
	'Accounts'           => 'Cuentas',
	'Engagement'         => 'Participación',
	'Sync'               => 'Sincronización',
	'Secondary menu'     => 'Menú secundario',
);
$spanish         = page_for( screen( array( 'tab' => 'sync' ) ) );
$GLOBALS['l10n'] = array();

ck( 'the labels are translated where the bar prints them, and so is the name the bar gives itself',
	got(
		$spanish,
		function ( $out ) {
			$bar = bar_of( html_of( $out ) );

			return null === $bar ? null : array( $bar[0], array_column( $bar[1], 1 ) );
		}
	),
	array( 'Menú secundario', array( 'En espera de revisión', 'Cuentas', 'Participación', 'Sincronización' ) ) );

$names = run(
	function () {
		return array( WPCPM_Mentors::TABS, WPCPM_Mentors::TAB_ACCOUNTS, WPCPM_Mentors::TAB_SYNC, WPCPM_Mentors::TAB_FIELD, WPCPM_Accounts_Table::TAB_FIELD );
	}
);

ck( 'the tabs are the module\'s own list, Waiting for review first, and a form names its tab in the field the list\'s row links carry theirs in',
	got(
		$names,
		function ( $out ) {
			return $out['value'];
		}
	),
	array(
		array(
			'queue'      => 'Waiting for review',
			'accounts'   => 'Accounts',
			'engagement' => 'Engagement',
			'sync'       => 'Sync',
		),
		'accounts',
		'sync',
		'wpcpm_tab',
		'wpcpm_tab',
	) );

$read = array();
foreach ( array(
	'none'       => null,
	'accounts'   => 'accounts',
	'engagement' => 'engagement',
	'sync'       => 'sync',
	'unknown'    => 'nope',
	'empty'      => '',
) as $case => $value ) {
	request( null === $value ? array( 'page' => 'wpcpm-mentors' ) : array( 'page' => 'wpcpm-mentors', 'tab' => $value ) );
	$read[ $case ] = got(
		run(
			function () {
				return WPCPM_Mentors::tab();
			}
		),
		function ( $out ) {
			return $out['value'];
		}
	);
}

ck( 'the tab shown is the one the address names, and, with no application waiting, Accounts when it names none or one the screen does not have',
	$read,
	array(
		'none'       => 'accounts',
		'accounts'   => 'accounts',
		'engagement' => 'engagement',
		'sync'       => 'sync',
		'unknown'    => 'accounts',
		'empty'      => 'accounts',
	) );

// The queue first when it holds rows (design of 16 October 2026, section 3, decision 3): from the
// menu, and for a tab the screen does not have, the screen opens on Waiting for review while
// applications wait there, and a tab the address names is still the one shown.
WPCPM_Mentor_Application::$waiting = 2;
$queue_read                        = array();
foreach ( array(
	'none'     => null,
	'unknown'  => 'nope',
	'accounts' => 'accounts',
) as $case => $value ) {
	request( null === $value ? array( 'page' => 'wpcpm-mentors' ) : array( 'page' => 'wpcpm-mentors', 'tab' => $value ) );
	$queue_read[ $case ] = got(
		run(
			function () {
				return WPCPM_Mentors::tab();
			}
		),
		function ( $out ) {
			return $out['value'];
		}
	);
}
$queue_page = html_of( page_for( array( 'page' => 'wpcpm-mentors' ) ) );
WPCPM_Mentor_Application::$waiting = 0;

ck( 'with applications waiting, the screen opens on Waiting for review, from the menu and for a tab it does not have, and a tab the address names is still the one shown',
	$queue_read,
	array(
		'none'     => 'queue',
		'unknown'  => 'queue',
		'accounts' => 'accounts',
	) );
ck( 'and the tab draws the applications, and no account list',
	array( has( $queue_page, 'id="wpcpm-mentor-applications"' ), has( $queue_page, '<h2>Mentor accounts' ) ),
	array( true, false ) );

// A sort or a page link of the Accounts list opened from the menu names no tab, since core builds
// those links from the address the screen was opened at. Such an address, and one that carries a
// search, is the list's own: it stays on Accounts however many applications wait, while the menu's
// own address, which carries none of the three, still opens Waiting for review. A search for "0" is
// a search.
WPCPM_Mentor_Application::$waiting = 2;
$list_read                         = array();
foreach ( array(
	'menu'     => array(),
	'page two' => array( 'paged' => '2' ),
	'sorted'   => array( 'orderby' => 'students', 'order' => 'asc' ),
	'searched' => array( 's' => 'ada' ),
	'zero'     => array( 's' => '0' ),
) as $case => $more ) {
	request( array_merge( array( 'page' => 'wpcpm-mentors' ), $more ) );
	$list_read[ $case ] = got(
		run(
			function () {
				return WPCPM_Mentors::tab();
			}
		),
		function ( $out ) {
			return $out['value'];
		}
	);
}
WPCPM_Mentor_Application::$waiting = 0;

ck( 'with applications waiting, an address that carries no tab but a page, a sort or a search is the Accounts list\'s own and opens Accounts, and the menu\'s own address still opens Waiting for review',
	$list_read,
	array(
		'menu'     => 'queue',
		'page two' => 'accounts',
		'sorted'   => 'accounts',
		'searched' => 'accounts',
		'zero'     => 'accounts',
	) );

echo "\n=== Each tab holds its own cards ===\n";

// Ada's students carry an institution the sync has not turned into a name yet, which the Sync tab
// warns about, since a sync is what fills it in.
three_mentors();
manager( 201 );
$GLOBALS['umeta'][11][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'name' => 'Sam Student', 'institution' => 'recINST0000000001' ) );
WPCPM_Settings::$connected                                = false;
update_option( WPCPM_Mentors_Sync::OPT_ERROR, 'Airtable answered 401.' );
update_option( WPCPM_Mentors_Sync::OPT_REPORT, array( 'stats' => array( 'mentors_seen' => 3 ), 'notices' => array() ) );
$accounts_page             = html_of( page_for( screen() ) );
$sync_page                 = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
WPCPM_Settings::$connected = true;

$parts_of = function ( $html ) {
	return array(
		'warning'     => has( $html, 'Airtable is not connected yet, so no mentors can be synced.' ),
		'invitations' => has( $html, '<div class="wpcpm-card wpcpm-invites">' ),
		'list'        => has( $html, '<h2>Mentor accounts <span class="wpcpm-count">' ),
		'error'       => has( $html, '<strong>Last sync error:</strong> Airtable answered 401.' ),
		'names'       => has( $html, '<strong>Institution and team names have not been read yet.</strong>' ),
		'sync'        => has( $html, '<h2>Airtable sync</h2>' ),
		'report'      => has( $html, '<h2>Last sync report</h2>' ),
	);
};

ck( 'the Accounts tab holds the invitations card and the Mentor accounts list, under the warning that Airtable is not connected, and not the sync card, its last error, the names still unread or its last report',
	$parts_of( $accounts_page ),
	array(
		'warning'     => true,
		'invitations' => true,
		'list'        => true,
		'error'       => false,
		'names'       => false,
		'sync'        => false,
		'report'      => false,
	) );
ck( 'the Sync tab the reverse: the warning, the last sync error, the names still unread, which ask for a sync, the Airtable sync card and the last sync report, and neither the invitations card nor the list',
	$parts_of( $sync_page ),
	array(
		'warning'     => true,
		'invitations' => false,
		'list'        => false,
		'error'       => true,
		'names'       => true,
		'sync'        => true,
		'report'      => true,
	) );

// Each tab's parts in the order a manager reads them: what the last press did, then why no more
// accounts arrive while Airtable is not connected, then the tab's own cards. A part the tab does not
// hold is named, so a tab missing one cannot pass as being in order.
$in_order = function ( $html, array $parts ) {
	$at = array();

	foreach ( $parts as $name => $needle ) {
		$found = strpos( (string) $html, $needle );

		if ( false === $found ) {
			return 'missing: ' . $name;
		}

		$at[ $name ] = $found;
	}

	asort( $at );

	return array_keys( $at );
};
$ordered  = array();

foreach ( array(
	'accounts' => array( 205, 'invited' ),
	'sync'     => array( 206, 'cancelled' ),
) as $tab => $press ) {
	manager( $press[0] );
	WPCPM_Settings::$connected = false;
	update_option( WPCPM_Mentors_Sync::OPT_ERROR, 'Airtable answered 401.' );
	update_option( WPCPM_Mentors_Sync::OPT_REPORT, array( 'stats' => array( 'mentors_seen' => 3 ), 'notices' => array() ) );
	WPCPM_Flash::set( 'mentors_admin', $press[1] );
	$ordered[ $tab ]           = html_of( page_for( screen( array( 'tab' => $tab ) ) ) );
	WPCPM_Settings::$connected = true;
}

ck( 'the Accounts tab reads top to bottom: the press\'s notice, the warning, the invitations card, the list',
	$in_order(
		$ordered['accounts'],
		array(
			'notice'      => '<div class="notice notice-success is-dismissible">',
			'warning'     => 'Airtable is not connected yet, so no mentors can be synced.',
			'invitations' => '<div class="wpcpm-card wpcpm-invites">',
			'list'        => '<h2>Mentor accounts <span class="wpcpm-count">',
		)
	),
	array( 'notice', 'warning', 'invitations', 'list' ) );
ck( 'and the Sync tab: the press\'s notice, the warning, the last sync error, the names still unread, the Airtable sync card, the last sync report',
	$in_order(
		$ordered['sync'],
		array(
			'notice'  => '<div class="notice notice-info is-dismissible">',
			'warning' => 'Airtable is not connected yet, so no mentors can be synced.',
			'error'   => '<strong>Last sync error:</strong>',
			'names'   => '<strong>Institution and team names have not been read yet.</strong>',
			'sync'    => '<h2>Airtable sync</h2>',
			'report'  => '<h2>Last sync report</h2>',
		)
	),
	array( 'notice', 'warning', 'error', 'names', 'sync', 'report' ) );

manager( 202 );

$connected_accounts = html_of( page_for( screen() ) );
$connected_sync     = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );

ck( 'with Airtable connected, neither tab warns',
	array( shown_tab( $connected_accounts ), has( $connected_accounts, 'Airtable is not connected yet' ), shown_tab( $connected_sync ), has( $connected_sync, 'Airtable is not connected yet' ) ),
	array( 'Accounts', false, 'Sync', false ) );

// The mentors made from applications whose Airtable row is not written yet (1.122.33): the Sync tab
// counts them, since the sync leaves each alone until it is, and links the view that writes them.
$unwritten = array();
foreach ( array( 2, 1, 0 ) as $count ) {
	manager( 270 + $count );
	WPCPM_Mentor_Activation::$unwritten = $count;
	$drawn                              = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
	preg_match_all( '#<div class="notice notice-warning"><p>[^<]*no Airtable row yet\..*?</p></div>#s', $drawn, $found );
	$unwritten[ $count ] = $found[0];
}
WPCPM_Mentor_Activation::$unwritten = 0;
$accounts_unwritten                 = html_of( page_for( screen() ) );

ck( 'the Sync tab says how many mentors made from applications have no Airtable row yet, linking the Activated view',
	$unwritten,
	array(
		2 => array( '<div class="notice notice-warning"><p>2 mentors made from applications have no Airtable row yet. <a href="https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=queue&#038;mapp_view=active">Write the Airtable row again is on each, under Made a mentor on the Waiting for review tab.</a></p></div>' ),
		1 => array( '<div class="notice notice-warning"><p>1 mentor made from an application has no Airtable row yet. <a href="https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=queue&#038;mapp_view=active">Write the Airtable row again is on each, under Made a mentor on the Waiting for review tab.</a></p></div>' ),
		0 => array(),
	) );
ck( 'and only the Sync tab', has( $accounts_unwritten, 'no Airtable row yet' ), false );

// A press on the Waiting for review tab may carry the words for its notice (Task 3's step words one
// for every outcome that made no mentor): the tab prints them in place of the map's sentence.
manager( 273 );
WPCPM_Mentor_Application_Queue::$carried = array( 'mapp-selected' => 'The words the press carried.' );
WPCPM_Flash::set( 'mentors_admin', 'mapp-selected' );
$carried_notice                          = notices_in( html_of( page_for( screen( array( 'tab' => 'queue' ) ) ) ) );
WPCPM_Mentor_Application_Queue::$carried = array();
manager( 274 );
WPCPM_Flash::set( 'mentors_admin', 'mapp-selected' );
$own_notice = notices_in( html_of( page_for( screen( array( 'tab' => 'queue' ) ) ) ) );

ck( 'the Waiting for review tab prints the words a press carried for its notice, and the map\'s sentence when it carried none',
	array( $carried_notice, $own_notice ),
	array( '<div class="notice notice-success is-dismissible"><p>The words the press carried.</p></div>', '<div class="notice notice-success is-dismissible"><p>The applicant is selected.</p></div>' ) );

echo "\n=== Every form names the tab it is on ===\n";

three_mentors();
manager( 203 );
$accounts_forms = forms_by_action( html_of( page_for( screen() ) ) );
$sync_forms     = forms_by_action( html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) ) );
update_option(
	WPCPM_Mentors_Sync::OPT_STATE,
	array(
		'phase'   => 'mentors',
		'started' => time(),
		'touched' => time(),
	)
);
$running_forms = forms_by_action( html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) ) );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );

ck( 'the Sync tab\'s one form, Sync mentors now, names the Sync tab, and so does Cancel sync, its one form while a run is on',
	array( array_map( 'tab_field_of', $sync_forms ), array_map( 'tab_field_of', $running_forms ) ),
	array( array( WPCPM_Mentors::ACTION_SYNC => 'sync' ), array( WPCPM_Mentors::ACTION_CANCEL => 'sync' ) ) );
ck( 'the invitations card\'s button names the Accounts tab; the list is a form to the screen itself, whose fields are the Accounts tab\'s address',
	array(
		array_map( 'tab_field_of', $accounts_forms ),
		has( isset( $accounts_forms['list'] ) ? $accounts_forms['list'] : '', '<input type="hidden" name="tab" value="accounts" />' ),
	),
	array(
		array(
			WPCPM_Mentors::ACTION_BULK => 'accounts',
			'list'                     => null,
		),
		true,
	) );

echo "\n=== A press comes back to the tab it was made on ===\n";

$to_sync     = array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'sync' ) );
$to_accounts = array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts' ) );
$to_screen   = array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors' ) );

three_mentors();
manager( 210 );
$started = post_to( 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array( 'wpcpm_tab' => 'sync' ) );
$landing = link_of( $started['redirect'] );
$landed  = html_of( page_for( $landing[1] ) );

ck( 'Sync mentors now, pressed on the Sync tab, starts the run and comes back to the Sync tab',
	array( $landing, WPCPM_Mentors_Sync::is_running() ),
	array( $to_sync, true ) );
ck( 'the tab drawn there, which says the run started, above the progress it points to',
	array( shown_tab( $landed ), notices_in( $landed ), has( $landed, 'data-wpcpm-progress' ) ),
	array( 'Sync', '<div class="notice notice-success is-dismissible"><p>Sync started. Progress is shown below and updates as it runs.</p></div>', true ) );
ck( 'and the panel holds the notice the poller prints when the count check stops the run, hidden, kept in place, with the way to Run anyway',
	has( $landed, '<div class="notice notice-error inline wpcpm-progress__stopped" data-wpcpm-stopped data-hint="Reload this page to choose Run anyway." hidden><p data-wpcpm-stopped-sentence></p><p data-wpcpm-stopped-hint></p></div>' ),
	true );

manager( 211 );
update_option(
	WPCPM_Mentors_Sync::OPT_STATE,
	array(
		'phase'   => 'mentors',
		'started' => time(),
		'touched' => time(),
	)
);
$cancelled = post_to( 'handle_cancel', WPCPM_Mentors::ACTION_CANCEL, array( 'wpcpm_tab' => 'sync' ) );
$landing   = link_of( $cancelled['redirect'] );

ck( 'Cancel sync the same: the run stops, the press comes back to the Sync tab, and the tab says so',
	array( $landing, WPCPM_Mentors_Sync::is_running(), notices_in( html_of( page_for( $landing[1] ) ) ) ),
	array( $to_sync, false, '<div class="notice notice-info is-dismissible"><p>Sync canceled.</p></div>' ) );

manager( 212 );
WPCPM_Settings::$connected = false;
$refused                   = post_to( 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array( 'wpcpm_tab' => 'sync' ) );
$landing                   = link_of( $refused['redirect'] );
$landed                    = html_of( page_for( $landing[1] ) );
WPCPM_Settings::$connected = true;

$said  = strpos( $landed, 'That action could not be completed. See the error below.' );
$below = strpos( $landed, '<strong>Last sync error:</strong> Add an Airtable Personal Access Token and Base ID before syncing.' );

ck( 'a start that fails comes back to the Sync tab too, whose notice points to the error, printed below it',
	array( $landing, notices_in( $landed ), false !== $said && false !== $below && $said < $below ),
	array( $to_sync, '<div class="notice notice-error is-dismissible"><p>That action could not be completed. See the error below.</p></div>', true ) );

manager( 213 );
$card    = post_to( 'handle_bulk_invite', WPCPM_Mentors::ACTION_BULK, array( 'wpcpm_tab' => 'accounts' ) );
$landing = link_of( $card['redirect'] );

ck( 'the invitations card\'s button, pressed on the Accounts tab, queues the two never invited and comes back to the Accounts tab, which says so',
	array( $landing, WPCPM_Mail::queue(), notices_in( html_of( page_for( $landing[1] ) ) ) ),
	array( $to_accounts, array( 12, 13 ), '<div class="notice notice-success is-dismissible"><p>Invitations queued. They go out in the background, and the progress is shown below.</p></div>' ) );

$elsewhere = array();
foreach ( array(
	'a tab the screen does not have' => 'nope',
	'a tab and more'                 => 'sync&tab=accounts',
	'an empty tab'                   => '',
	'no tab'                         => null,
) as $case => $tab ) {
	manager( 214 + count( $elsewhere ) );
	$out                = post_to( 'handle_cancel', WPCPM_Mentors::ACTION_CANCEL, null === $tab ? array() : array( 'wpcpm_tab' => $tab ) );
	$elsewhere[ $case ] = link_of( $out['redirect'] );
}

ck( 'a form that names no tab, or one the screen does not have, comes back to the screen\'s own address, which shows Accounts',
	$elsewhere,
	array_fill_keys( array( 'a tab the screen does not have', 'a tab and more', 'an empty tab', 'no tab' ), $to_screen ) );

three_mentors();
manager( 219 );
update_option( WPCPM_Mail::QUEUE_OPTION, array( 12, 13 ) );
update_option(
	WPCPM_Mail::RUN_OPTION,
	array(
		'total'    => 2,
		'started'  => time(),
		'finished' => 0,
	)
);
$sending   = forms_by_action( html_of( page_for( screen() ) ) );
$stop_form = isset( $sending[ WPCPM_Mail::ACTION_STOP ] ) ? $sending[ WPCPM_Mail::ACTION_STOP ] : '';

// The press is the manager's next request. WPCPM_Flash remembers within one run of PHP what it took
// for a person, and drawing the tab above took this one's, so the press is made by somebody new,
// the queue and the run it stops left as the page found them.
$GLOBALS['uid'] = 224;
$stopped        = press_form( $stop_form, array( 'WPCPM_Mail', 'handle_stop' ) );
$stopped_page   = html_of( page_for( link_of( $stopped['redirect'] )[1] ) );

ck( 'the invitations card is handed the flash channel the Mentors screen reads its outcomes from, which its Stop names; pressed, Stop cancels the rest, and the Accounts tab it comes back to says sending stopped',
	array( arg( hidden_fields_of( $stop_form ), 'wpcpm_flash' ), WPCPM_Mail::queue(), WPCPM_Mail::run(), shown_tab( $stopped_page ), notices_in( $stopped_page ) ),
	array( 'mentors_admin', array(), array(), 'Accounts', '<div class="notice notice-info is-dismissible"><p>Sending stopped. Invitations already sent cannot be recalled.</p></div>' ) );

// The same Stop while another request holds the queue's lock through all of Stop's tries (the fix
// wave of 1.123.58): the run is left as it was, and the tab says to press again.
three_mentors();
manager( 910 );
update_option( WPCPM_Mail::QUEUE_OPTION, array( 12, 13 ) );
$busy_run = array(
	'total'    => 2,
	'started'  => time(),
	'finished' => 0,
);
update_option( WPCPM_Mail::RUN_OPTION, $busy_run );
$sending   = forms_by_action( html_of( page_for( screen() ) ) );
$stop_form = isset( $sending[ WPCPM_Mail::ACTION_STOP ] ) ? $sending[ WPCPM_Mail::ACTION_STOP ] : '';

$GLOBALS['uid']                            = 911;
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$stop_busy                                 = press_form( $stop_form, array( 'WPCPM_Mail', 'handle_stop' ) );
$stop_busy_page                            = html_of( page_for( link_of( $stop_busy['redirect'] )[1] ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );

ck( 'a Stop that cannot take the queue\'s lock leaves the run as it was, and the Accounts tab says to press Stop again',
	array( WPCPM_Mail::queue(), WPCPM_Mail::run(), shown_tab( $stop_busy_page ), notices_in( $stop_busy_page ) ),
	array( array( 12, 13 ), $busy_run + array( 'unsent' => 0 ), 'Accounts', '<div class="notice notice-error is-dismissible"><p>The run could not be stopped this moment. Press Stop again.</p></div>' ) );

// The invitations card's button while another request holds the queue's lock: nothing is queued, and
// the tab says the queue was busy rather than that the invitations were queued.
three_mentors();
manager( 912 );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$bulk_busy                                 = post_to( 'handle_bulk_invite', WPCPM_Mentors::ACTION_BULK, array( 'wpcpm_tab' => 'accounts' ) );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
$bulk_busy_landing = link_of( $bulk_busy['redirect'] );

ck( 'the invitations card\'s button, pressed while the queue\'s lock is held by another request, queues nothing and says the queue was busy',
	array( $bulk_busy_landing, WPCPM_Mail::queue(), notices_in( html_of( page_for( $bulk_busy_landing[1] ) ) ) ),
	array( $to_accounts, array(), '<div class="notice notice-info is-dismissible"><p>The queue was busy for a moment and nothing was queued. Press the button again.</p></div>' ) );

manager( 220 );
update_option(
	WPCPM_Mail::RUN_OPTION,
	array(
		'total'    => 2,
		'started'  => time(),
		'finished' => time(),
	)
);
$finished  = forms_by_action( html_of( page_for( screen() ) ) );
$dismissed = press_form( isset( $finished[ WPCPM_Mail::ACTION_DISMISS ] ) ? $finished[ WPCPM_Mail::ACTION_DISMISS ] : '', array( 'WPCPM_Mail', 'handle_dismiss' ) );

ck( 'the invitations card\'s Stop and Dismiss, the mail layer\'s own forms, name no tab and need none: each comes back to the address it was pressed on, the Accounts tab',
	array( link_of( $stopped['redirect'] ), link_of( $dismissed['redirect'] ) ),
	array(
		array( '/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts' ) ),
		array( '/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'accounts' ) ),
	) );

echo "\n=== Each tab prints the notices of the presses made on it ===\n";

three_mentors();
$printed = array();
$person  = 230; // Not $uid, which at the top level is the global the stand-ins read as the person looking.

foreach ( array( 'started', 'cancelled', 'error', 'invited', 'invite-too-soon', 'invites-queued', 'invites-none', 'invites-stopped' ) as $status ) {
	foreach ( array( 'accounts', 'sync' ) as $tab ) {
		manager( $person++ );
		WPCPM_Flash::set( 'mentors_admin', $status );
		$printed[ $status ][ $tab ] = '' !== notices_in( html_of( page_for( screen( array( 'tab' => $tab ) ) ) ) );
	}
}

ck( 'the sync\'s outcomes print on the Sync tab and the invitations\' on the Accounts tab, and the shared error on either: a failed start comes back to Sync, a row\'s failed send to Accounts',
	$printed,
	array(
		'started'         => array( 'accounts' => false, 'sync' => true ),
		'cancelled'       => array( 'accounts' => false, 'sync' => true ),
		'error'           => array( 'accounts' => true, 'sync' => true ),
		'invited'         => array( 'accounts' => true, 'sync' => false ),
		'invite-too-soon' => array( 'accounts' => true, 'sync' => false ),
		'invites-queued'  => array( 'accounts' => true, 'sync' => false ),
		'invites-none'    => array( 'accounts' => true, 'sync' => false ),
		'invites-stopped' => array( 'accounts' => true, 'sync' => false ),
	) );

manager( 250 );
WPCPM_Flash::set( 'mentors_admin', 'started' );
$wrong = notices_in( html_of( page_for( screen() ) ) );
$left  = get_user_meta( 250, WPCPM_Flash::META, true );

ck( 'an outcome that comes back to the other tab, as a form drawn before the screen had tabs sends it, is taken there unprinted, so no later page shows it as news',
	array( $wrong, is_array( $left ) && array_key_exists( 'mentors_admin', $left ) ),
	array( '', false ) );

echo "\n=== The count check's stop, and Run anyway (1.123.58) ===\n";

$stop_sentence = WPCPM_Sync_Guard::sentence( 'mentors', 0, 140 );
$stopped_state = array(
	'phase'   => 'revoke',
	'started' => time(),
	'touched' => time(),
	'guard'   => array(
		'read'   => 0,
		'linked' => 140,
	),
);

three_mentors();
manager( 300 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $stopped_state );
update_option( WPCPM_Mentors_Sync::OPT_ERROR, $stop_sentence );
$stopped_page  = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
$stopped_forms = forms_by_action( $stopped_page );
$run_anyway    = isset( $stopped_forms[ WPCPM_Mentors::ACTION_ACCEPT ] ) ? $stopped_forms[ WPCPM_Mentors::ACTION_ACCEPT ] : '';
delete_option( WPCPM_Mentors_Sync::OPT_STATE );
delete_option( WPCPM_Mentors_Sync::OPT_ERROR );
manager( 301 );
$plain_page = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );

$said_at = strpos( $stopped_page, '<div class="notice notice-error"><p><strong>Last sync error:</strong> ' . esc_html( $stop_sentence ) . '</p></div>' );
$form_at = strpos( $stopped_page, 'data-wpcpm-confirm="Run the sync anyway? Every linked account it did not read loses the Mentor role."' );

ck( 'the Sync tab prints Run anyway with its confirm while the state holds the stop, and not otherwise',
	array( false !== $said_at, false !== $form_at && $said_at < $form_at, has( $run_anyway, '<button type="submit" class="button">Run anyway</button>' ), tab_field_of( $run_anyway ), arg( hidden_fields_of( $run_anyway ), '_wpnonce' ), isset( forms_by_action( $plain_page )[ WPCPM_Mentors::ACTION_ACCEPT ] ), has( $plain_page, 'Run anyway' ) ),
	array( true, true, true, 'sync', wp_create_nonce( WPCPM_Mentors::ACTION_ACCEPT ), false, false ) );

manager( 302 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $stopped_state );
$GLOBALS['caps'] = false;
$no_right        = post_to( 'handle_accept', WPCPM_Mentors::ACTION_ACCEPT, array( 'wpcpm_tab' => 'sync' ) );
$GLOBALS['caps'] = true;
$no_right_checks = $GLOBALS['nonce_checks'];
request( array( 'action' => WPCPM_Mentors::ACTION_ACCEPT ), array( '_wpnonce' => 'a-stale-nonce', 'wpcpm_tab' => 'sync' ) );
$bad_nonce = run(
	function () {
		( new WPCPM_Mentors() )->handle_accept();
	}
);
$kept_stop = get_option( WPCPM_Mentors_Sync::OPT_STATE );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );
update_option( WPCPM_Mentors_Sync::OPT_STATE, array( 'phase' => 'mentors', 'started' => time(), 'touched' => time() ) );
$not_stopped     = post_to( 'handle_accept', WPCPM_Mentors::ACTION_ACCEPT, array( 'wpcpm_tab' => 'sync' ) );
$not_stopped_at  = link_of( $not_stopped['redirect'] );
$not_stopped_now = notices_in( html_of( page_for( $not_stopped_at[1] ) ) );

ck( 'Run anyway checks the right, then the nonce, then the state',
	array( $no_right['died'], $no_right_checks, $bad_nonce['died'], $kept_stop === $stopped_state, $not_stopped_at, $not_stopped_now, array_key_exists( 'accepted', get_option( WPCPM_Mentors_Sync::OPT_STATE ) ) ),
	array( 'You do not have permission to manage the program.', array(), 'The link you followed has expired.', true, $to_sync, '<div class="notice notice-info is-dismissible"><p>That sync was not stopped by its count check, so there was nothing to run anyway.</p></div>', false ) );

manager( 303 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $stopped_state );
update_option( WPCPM_Mentors_Sync::OPT_ERROR, $stop_sentence );
$accepted    = post_to( 'handle_accept', WPCPM_Mentors::ACTION_ACCEPT, array( 'wpcpm_tab' => 'sync' ) );
$accepted_at = link_of( $accepted['redirect'] );
$after       = get_option( WPCPM_Mentors_Sync::OPT_STATE );

ck( 'Run anyway on a stopped run lets it go on, clears the stop\'s error, and comes back to the Sync tab, which says so above the progress',
	array( $accepted_at, ! empty( $after['accepted'] ), array_key_exists( 'guard', $after ), get_option( WPCPM_Mentors_Sync::OPT_ERROR ), notices_in( html_of( page_for( $accepted_at[1] ) ) ) ),
	array( $to_sync, true, false, false, '<div class="notice notice-success is-dismissible"><p>The sync goes on from where it stopped, with the counts it read.</p></div>' ) );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );

echo "\n=== One run at a time, and the tick that finishes says so (LOG-05, ADM-03, 1.123.58) ===\n";

$going_state = array(
	'phase'   => 'mentors',
	'offset'  => 'page2',
	'started' => time() - 30,
	'touched' => time(),
);

three_mentors();
manager( 360 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $going_state );
$pressed    = post_to( 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array( 'wpcpm_tab' => 'sync' ) );
$pressed_at = link_of( $pressed['redirect'] );
$kept_run   = get_option( WPCPM_Mentors_Sync::OPT_STATE );
ck( 'Sync now pressed during a run comes back with running',
	array( $pressed_at, $kept_run === $going_state, notices_in( html_of( page_for( $pressed_at[1] ) ) ) ),
	array( $to_sync, true, '<div class="notice notice-info is-dismissible"><p>A sync is already running. Its progress is shown below.</p></div>' ) );

/** The tick behind the progress bar, pressed by the person looking. */
function tick_now() {
	$GLOBALS['json_sent'] = null;
	request( array( 'action' => WPCPM_Mentors::ACTION_TICK ), array( 'nonce' => wp_create_nonce( WPCPM_Mentors::ACTION_TICK ) ) );
	run(
		function () {
			( new WPCPM_Mentors() )->handle_tick();
		}
	);

	return $GLOBALS['json_sent'];
}

three_mentors();
manager( 361 );
update_option(
	WPCPM_Mentors_Sync::OPT_STATE,
	array(
		'phase'   => 'assign',
		'offset'  => null,
		'started' => time() - 60,
		'touched' => time(),
		'steps'   => array(),
		'mentors' => array(),
		'reports' => array(),
		'stats'   => array_merge( WPCPM_Mentors_Sync::empty_stats(), array( 'created' => 2, 'linked' => 3, 'updated' => 2 ) ),
		'notices' => array(),
	)
);
$answered = tick_now();
$flashed  = get_user_meta( 361, WPCPM_Flash::META, true );
$finished = notices_in( html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) ) );
ck( 'the tick that finishes a run flashes finished with its counts, and the Sync tab says it',
	array( $answered['data']['running'] ?? null, is_array( $flashed ) ? ( $flashed['mentors_admin'] ?? null ) : null, $finished ),
	array( false, array( 'status' => 'finished', 'created' => 2, 'refreshed' => 5 ), '<div class="notice notice-success is-dismissible"><p>Sync finished. Accounts created: 2. Accounts refreshed: 5.</p></div>' ) );

manager( 362 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $going_state );
// Another tick holds the run's lock, so this one runs no slice and the run goes on.
$GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] = (string) ( time() + WPCPM_Mentors_Sync::LOCK_TIMEOUT );
$answered = tick_now();
ck( 'a tick that does not finish the run flashes nothing', array( $answered['data']['running'] ?? null, get_user_meta( 362, WPCPM_Flash::META, true ) ), array( true, '' ) );
unset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_LOCK ] );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );

manager( 363 );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $stopped_state );
$answered = tick_now();
ck( 'a stopped run is not ticked by the poll',
	array( $answered['data']['stopped'] ?? null, $answered['data']['running'] ?? null, get_option( WPCPM_Mentors_Sync::OPT_STATE ) === $stopped_state, get_user_meta( 363, WPCPM_Flash::META, true ) ),
	array( true, false, true, '' ) );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );

echo "\n=== Needs confirming: a login is not a mentor (1.123.58) ===\n";

three_mentors();
mentor( 40, 'Lee Login', 'lee-example', array( WPCPM_Roles::ROLE_STUDENT ) );
manager( 310 );
update_option(
	WPCPM_Mentor_Provision::OPT_UNCONFIRMED,
	array(
		'recMENTOR0001' => array(
			'name'    => 'Lee Mentor',
			'profile' => 'https://profiles.wordpress.org/lee-example/',
			'user_id' => 40,
			'at'      => 1700000000,
		),
	)
);
$waiting_page  = html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
$waiting_card  = between( $waiting_page, '<h2>Needs confirming</h2>', '</table>' );
$confirm_forms = forms_by_action( $waiting_page );
$confirm_form  = isset( $confirm_forms[ WPCPM_Mentors::ACTION_CONFIRM_MATCH ] ) ? $confirm_forms[ WPCPM_Mentors::ACTION_CONFIRM_MATCH ] : '';

ck( 'Needs confirming lists a waiting match with its Confirm',
	array(
		has( $waiting_page, '<h2>Needs confirming</h2>' ),
		has( $waiting_card, 'The sync found an account whose login is a mentor&#039;s WordPress.org username, and nothing else ties the two: no address and no record. It gave the account nothing. Confirm a match only when the account is the mentor&#039;s.' ),
		substr_count( $waiting_card, '<tr>' ) - 1,
		has( $waiting_card, '<a href="https://profiles.wordpress.org/lee-example/">Lee Mentor</a>' ),
		has( $waiting_card, 'lee-example' ),
		has( $waiting_card, 'lee-example@example.test' ),
		has( $waiting_card, 'Lee Login' ),
		has( $waiting_card, WPCPM_Dates::moment( 1700000000 ) ),
		substr_count( $waiting_card, '>Confirm</button>' ),
		has( $waiting_card, 'data-wpcpm-confirm="Make Lee Login a mentor and give the account this mentor&#039;s students?"' ),
		arg( hidden_fields_of( $confirm_form ), 'record' ),
		arg( hidden_fields_of( $confirm_form ), '_wpnonce' ),
		tab_field_of( $confirm_form ),
	),
	array( true, true, 1, true, true, true, true, true, 1, true, 'recMENTOR0001', wp_create_nonce( WPCPM_Mentors::ACTION_CONFIRM_MATCH . '_recMENTOR0001' ), 'sync' ) );
ck( 'and only while a match waits', has( $plain_page, 'Needs confirming' ), false );

$GLOBALS['uid'] = 311;
$confirmed      = press_form( $confirm_form, array( new WPCPM_Mentors(), 'handle_confirm_match' ) );
$confirmed_at   = link_of( $confirmed['redirect'] );

ck( 'Confirm links the record and adds the role, and comes back to the Sync tab, which says so; with invitation emails off nothing is queued and the sentence says nothing of one',
	array( $confirmed_at, $GLOBALS['users'][40]->roles, get_user_meta( 40, WPCPM_Mentors_Sync::META_RECORD_ID, true ), (int) get_user_meta( 40, WPCPM_Mentors_Sync::META_ACTIVE, true ), WPCPM_Mail::queue(), get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ), notices_in( html_of( page_for( $confirmed_at[1] ) ) ) ),
	array( $to_sync, array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ), 'recMENTOR0001', 1, array(), array(), '<div class="notice notice-success is-dismissible"><p>Confirmed: Lee Login is linked to the mentor&#039;s record and holds the Mentor role. The next sync gives the account its students.</p></div>' ) );

$GLOBALS['uid'] = 312;
$again          = press_form( $confirm_form, array( new WPCPM_Mentors(), 'handle_confirm_match' ) );
$again_at       = link_of( $again['redirect'] );

ck( 'and a match no longer waiting is match-gone, changing nothing',
	array( $again_at, notices_in( html_of( page_for( $again_at[1] ) ) ), $GLOBALS['users'][40]->roles ),
	array( $to_sync, '<div class="notice notice-info is-dismissible"><p>That match is no longer waiting: a sync found the mentor another way, or the account is gone. Nothing was changed.</p></div>', array( WPCPM_Roles::ROLE_STUDENT, WPCPM_Roles::ROLE_MENTOR ) ) );

// With invitation emails on, Confirm queues the welcome as a link by address does, and says so; an
// Administrator's account keeps its own roles, is queued nothing, and the sentence says which.
$confirm_press = function ( $uid, $user_id, $record ) {
	update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, array( $record => array( 'name' => 'Pat Mentor', 'profile' => '', 'user_id' => $user_id, 'at' => 1700000000 ) ) );
	$GLOBALS['uid'] = $uid;
	$out            = post_to( 'handle_confirm_match', WPCPM_Mentors::confirm_action( $record ), array( 'record' => $record, 'wpcpm_tab' => 'sync' ) );

	return notices_in( html_of( page_for( link_of( $out['redirect'] )[1] ) ) );
};
three_mentors();
mentor( 41, 'Pat Login', 'pat-example', array( WPCPM_Roles::ROLE_STUDENT ) );
mentor( 42, 'Ola Admin', 'oadmin2', array( 'administrator' ) );
WPCPM_Settings::$values = array( 'send_welcome_email' => true );
manager( 320 );
$queued_notice = $confirm_press( 320, 41, 'recMENTOR0003' );
$queued_now    = WPCPM_Mail::queue();
manager( 330 );
$admin_notice = $confirm_press( 330, 42, 'recMENTOR0004' );
$admin_queue  = WPCPM_Mail::queue();
WPCPM_Settings::$values = array();

ck( 'with invitation emails on, Confirm queues the invitation and says so in a second sentence',
	array( $queued_now, $queued_notice ),
	array( array( 41 ), '<div class="notice notice-success is-dismissible"><p>Confirmed: Pat Login is linked to the mentor&#039;s record and holds the Mentor role. The next sync gives the account its students. An invitation with the welcome is queued.</p></div>' ) );
ck( 'an Administrator\'s account confirmed keeps its roles, is queued nothing, and the sentence says it keeps its Administrator role',
	array( $GLOBALS['users'][42]->roles, $admin_queue, get_user_meta( 42, WPCPM_Mentors_Sync::META_RECORD_ID, true ), $admin_notice ),
	array( array( 'administrator' ), array(), 'recMENTOR0004', '<div class="notice notice-success is-dismissible"><p>Confirmed: Ola Admin is linked to the mentor&#039;s record and keeps its Administrator role. The next sync gives the account its students.</p></div>' ) );

// Confirm while another request holds the queue's lock (the fix wave of 1.123.58): the account is
// linked, nothing is queued, and the second sentence says to send the invitation from its row.
three_mentors();
mentor( 43, 'Kim Login', 'kim-example', array( WPCPM_Roles::ROLE_STUDENT ) );
WPCPM_Settings::$values = array( 'send_welcome_email' => true );
manager( 916 );
$GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] = (string) ( time() + WPCPM_Mail::QUEUE_LOCK_TTL );
$busy_notice                               = $confirm_press( 916, 43, 'recMENTOR0005' );
unset( $GLOBALS['opts'][ WPCPM_Mail::QUEUE_LOCK ] );
WPCPM_Settings::$values = array();

ck( 'Confirm while the queue\'s lock is held by another request links the account, queues nothing, and says the invitation could not be queued',
	array( WPCPM_Mail::queue(), get_user_meta( 43, WPCPM_Mentors_Sync::META_RECORD_ID, true ), $busy_notice ),
	array( array(), 'recMENTOR0005', '<div class="notice notice-success is-dismissible"><p>Confirmed: Kim Login is linked to the mentor&#039;s record and holds the Mentor role. The next sync gives the account its students. The invitation could not be queued: the queue was busy. Send it from the account&#039;s row.</p></div>' ) );

manager( 313 );
update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, array( 'recMENTOR0002' => array( 'name' => 'Kim Mentor', 'profile' => '', 'user_id' => 12, 'at' => 1700000000 ) ) );
$GLOBALS['caps'] = false;
$no_right        = post_to( 'handle_confirm_match', WPCPM_Mentors::ACTION_CONFIRM_MATCH . '_recMENTOR0002', array( 'record' => 'recMENTOR0002', 'wpcpm_tab' => 'sync' ) );
$GLOBALS['caps'] = true;
$no_right_checks = $GLOBALS['nonce_checks'];
$wrong_record    = post_to( 'handle_confirm_match', WPCPM_Mentors::ACTION_CONFIRM_MATCH . '_recMENTOR0001', array( 'record' => 'recMENTOR0002', 'wpcpm_tab' => 'sync' ) );

ck( 'Confirm checks the right, then a nonce keyed to the record',
	array( $no_right['died'], $no_right_checks, $wrong_record['died'], array_keys( get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ) ), $GLOBALS['users'][12]->roles ),
	array( 'You do not have permission to manage the program.', array(), 'The link you followed has expired.', array( 'recMENTOR0002' ), array( WPCPM_Roles::ROLE_MENTOR ) ) );
delete_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED );

echo "\n=== The Engagement tab ===\n";

$NOW = time();
$GLOBALS['opts']['date_format'] = 'Y-m-d';
$e_account = function ( $id, $name, array $more = array() ) {
	return array_merge( array( 'id' => $id, 'name' => $name, 'login' => 'login' . $id, 'email' => 'e' . $id . '@example.test', 'roles' => array( 'wpcpm_mentor' ), 'active' => true, 'students_now' => 0, 'students_past' => 0, 'last_sign_in' => 0, 'last_visit' => 0, 'schedule_saved' => false, 'weekly_hours' => false, 'meeting_link' => false ), $more );
};
WPCPM_Mentor_Engagement::for_tests(
	array(
		'accounts' => array(
			$e_account( 301, 'Ada Engaged', array( 'students_now' => 3, 'students_past' => 1, 'last_sign_in' => $NOW - 2 * 86400, 'last_visit' => $NOW - 86400, 'schedule_saved' => true, 'weekly_hours' => true, 'meeting_link' => true ) ),
			$e_account( 302, 'Bo Quiet', array( 'students_now' => 1 ) ),
			$e_account( 303, 'Cy <b>Tag</b>', array( 'roles' => array( 'administrator', 'wpcpm_mentor' ) ) ),
		),
		'notes'    => array(),
		'calls'    => array(),
	)
);

$e_page = html_of( page_for( screen( array( 'tab' => 'engagement' ) ) ) );
ck( 'the figures come first, in the card\'s words', array( false !== strpos( $e_page, 'Active mentors' ), false !== strpos( $e_page, 'Administrators who also mentor are counted apart: 1.' ), strpos( $e_page, 'Active mentors' ) < strpos( $e_page, 'wpcpm-mentor-engagement-list' ) ), array( true, true, true ) );
ck( 'the rows open on students now, most first', engagement_ids( $e_page ), array( 301, 302, 303 ) );
ck( 'the views with their counts', view_counts( $e_page ), array( 'all' => '3', 'active' => '2', 'students' => '2', 'never' => '1', 'quiet' => '0', 'idle' => '1', 'no-hours' => '1', 'staff' => '1' ) );
ck( 'a row says its schedule, its last visit and its status', array( false !== strpos( $e_page, 'Weekly hours, meeting link' ), false !== strpos( $e_page, 'Not recorded yet' ), false !== strpos( $e_page, 'Active<br />Administrator' ) ), array( true, true, true ) );
ck( 'a name is printed escaped', array( false !== strpos( $e_page, 'Cy &lt;b&gt;Tag&lt;/b&gt;' ), false === strpos( $e_page, 'Cy <b>Tag</b>' ) ), array( true, true ) );
ck( 'View page opens the mentor\'s Mentor Report Card', false !== strpos( $e_page, 'wpcpm_mentor=301' ), true );
ck( 'the note under the list says how far back sign-ins go', false !== strpos( $e_page, 'Sign-ins ' ), true );

// Review Focus 1: two tables, one screen.
wpcpm_load_accounts_tables();
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement-table.php';
$accounts_keys = array_keys( ( new WPCPM_Mentors_Table() )->get_columns() );
$e_keys        = array_keys( ( new WPCPM_Mentor_Engagement_Table( WPCPM_Mentor_Engagement::report() ) )->get_columns() );
ck( 'no column key is the Accounts list\'s, so hiding one never hides the other', array_values( array_intersect( $accounts_keys, $e_keys ) ), array() );
ck( 'nor is the rows-per-page option', array( WPCPM_Mentors::ENGAGEMENT_PER_PAGE_OPTION !== WPCPM_Mentors::PER_PAGE_OPTION, WPCPM_Mentors::ENGAGEMENT_PER_PAGE_OPTION ), array( true, 'wpcpm_mentor_engagement_per_page' ) );

$GLOBALS['hooks'] = array();
run(
	function () {
		( new WPCPM_Mentors() )->boot();
	}
);
$e_saved = array();
foreach ( array( '50', '0', '1000' ) as $value ) {
	$e_saved[ $value ] = apply_filters( 'set_screen_option_wpcpm_mentor_engagement_per_page', false, 'wpcpm_mentor_engagement_per_page', $value );
}
ck( 'and its save is hooked at boot, 1 to 999 kept, anything else not stored', array( has_filter_for( 'set_screen_option_wpcpm_mentor_engagement_per_page' ), $e_saved ), array( true, array( '50' => 50, '0' => false, '1000' => false ) ) );

// Review Focus 5: nothing to show, and a hostile search.
$e_none = html_of( page_for( screen( array( 'tab' => 'engagement', 's' => '"><script>x</script>' ) ) ) );
ck( 'a search that matches nothing says so', false !== strpos( $e_none, 'No mentors match.' ), true );
ck( 'and nothing of the search is printed as markup', false === strpos( $e_none, '<script>x</script>' ), true );

$e_sorted = html_of( page_for( screen( array( 'tab' => 'engagement', 'orderby' => 'mentor', 'order' => 'desc' ) ) ) );
ck( 'a sort by name, Z to A', engagement_ids( $e_sorted ), array( 303, 302, 301 ) );
$e_view = html_of( page_for( screen( array( 'tab' => 'engagement', 'engagement_view' => 'no-hours' ) ) ) );
ck( 'a view keeps its rows', engagement_ids( $e_view ), array( 302 ) );

// The rest of what the tab draws, cell by cell.
$e_row = between( $e_page, '<tr id="mentor-301">', '</tr>' );
ck( 'a row has one "Show more details" toggle, as core\'s own lists draw one, with Edit and View page under the name',
	array( substr_count( $e_row, 'toggle-row' ), array_keys( actions_in( $e_row ) ) ), array( 1, array( 'edit', 'view' ) ) );
ck( 'the cells of a row that is active, has students, hours and a link, and has not written or been called',
	array(
		'mentor'       => cell( $e_row, 'mentor' ),
		'standing'     => cell( $e_row, 'standing' ),
		'students_now' => cell( $e_row, 'students_now' ),
		'last_visit'   => cell( $e_row, 'last_visit' ),
		'last_sign_in' => cell( $e_row, 'last_sign_in' ),
		'schedule'     => cell( $e_row, 'schedule' ),
		'notes'        => cell( $e_row, 'notes' ),
		'calls'        => cell( $e_row, 'calls' ),
		'sessions'     => cell( $e_row, 'sessions' ),
	),
	array(
		'mentor'       => '<strong>Ada Engaged</strong>',
		'standing'     => 'Active',
		'students_now' => '3<br /><span class="description">1 before</span>',
		'last_visit'   => gmdate( 'Y-m-d', $NOW - 86400 ) . '<br /><span class="description">5 mins ago</span>',
		'last_sign_in' => gmdate( 'Y-m-d', $NOW - 2 * 86400 ),
		'schedule'     => 'Weekly hours, meeting link',
		'notes'        => '0',
		'calls'        => '0 held, 0 upcoming',
		'sessions'     => '0 held, 0 upcoming',
	) );
ck( 'an email is searched but never printed, and a name, a username or an email finds its row, in any case',
	array(
		false === strpos( $e_page, 'e301@' ),
		engagement_ids( html_of( page_for( screen( array( 'tab' => 'engagement', 's' => 'BO QUIET' ) ) ) ) ),
		engagement_ids( html_of( page_for( screen( array( 'tab' => 'engagement', 's' => 'login303' ) ) ) ) ),
		engagement_ids( html_of( page_for( screen( array( 'tab' => 'engagement', 's' => 'E301@example' ) ) ) ) ),
	),
	array( true, array( 302 ), array( 303 ), array( 301 ) ) );
// A Mentors record ID finds the mentor that holds it (the accounts the tab lists here are the report's own, stood in above;
// the account that holds the ID is looked up on the site, once for the whole search).
$e_id = array( 301 => 'recMENTOR00000301', 302 => 'recMENTOR00000302' );
foreach ( $e_id as $holder => $record ) {
	$GLOBALS['users'][ $holder ]                                       = new WP_User( $holder, 'Held ' . $holder, array( 'wpcpm_mentor' ), 'held' . $holder );
	$GLOBALS['umeta'][ $holder ][ WPCPM_Mentors_Sync::META_RECORD_ID ] = $record;
}
$e_for = function ( $term, array $more = array() ) {
	return engagement_ids( html_of( page_for( screen( array_merge( array( 'tab' => 'engagement', 's' => $term ), $more ) ) ) ) );
};
ck( 'a Mentors record ID finds the mentor that holds it, with or without white space around it, and only that mentor',
	array( $e_for( $e_id[301] ), $e_for( $e_id[302] ), $e_for( '  ' . $e_id[302] . ' ' ) ),
	array( array( 301 ), array( 302 ), array( 302 ) ) );
ck( 'a record ID that nobody holds, one in another case and a part of one find nobody, and say so',
	array( $e_for( 'recMENTOR00000999' ), $e_for( strtolower( $e_id[301] ) ), $e_for( substr( $e_id[301], 0, 12 ) ), has( html_of( page_for( screen( array( 'tab' => 'engagement', 's' => 'recMENTOR00000999' ) ) ) ), 'No mentors match.' ) ),
	array( array(), array(), array(), true ) );
ck( 'the view and the sort still apply to what a record ID finds, and the views still count every row',
	array( $e_for( $e_id[301], array( 'engagement_view' => 'students' ) ), $e_for( $e_id[301], array( 'engagement_view' => 'quiet' ) ), $e_for( $e_id[302], array( 'orderby' => 'mentor', 'order' => 'desc' ) ), view_counts( html_of( page_for( screen( array( 'tab' => 'engagement', 's' => $e_id[301] ) ) ) ) )['all'] ),
	array( array( 301 ), array(), array( 302 ), '3' ) );
ck( 'a name, a username and an email address find what they found, with record IDs on the site',
	array( $e_for( 'BO QUIET' ), $e_for( 'login303' ), $e_for( 'E301@example' ) ),
	array( array( 302 ), array( 303 ), array( 301 ) ) );
ck( 'a view that holds nobody says so, with every other view still counted over every row',
	array( engagement_ids( html_of( page_for( screen( array( 'tab' => 'engagement', 'engagement_view' => 'quiet' ) ) ) ) ), has( html_of( page_for( screen( array( 'tab' => 'engagement', 'engagement_view' => 'quiet' ) ) ) ), 'No mentors match.' ), view_counts( html_of( page_for( screen( array( 'tab' => 'engagement', 'engagement_view' => 'quiet' ) ) ) ) )['all'] ),
	array( array(), true, '3' ) );
ck( 'the sortable columns sort by their own key, and Status, Schedule and Group sessions do not',
	array( sort_of( $e_page, 'mentor' ), sort_of( $e_page, 'students_now' ), sort_of( $e_page, 'last_visit' ), sort_of( $e_page, 'last_sign_in' ), sort_of( $e_page, 'notes' ), sort_of( $e_page, 'calls' ), sort_of( $e_page, 'standing' ), sort_of( $e_page, 'schedule' ), sort_of( $e_page, 'sessions' ) ),
	array( 'mentor', 'students_now', 'last_visit', 'last_sign_in', 'notes', 'calls', 'not sortable', 'not sortable', 'not sortable' ) );
// Review finding F: the list opens most students first, and its header says so.
$e_head = function ( $html, $column ) {
	return preg_match( "/<th scope=\"col\" id='" . preg_quote( $column, '/' ) . "' class='([^']*)'([^>]*aria-sort=\"([a-z]+)\")?/", $html, $found ) ? array( $found[1], isset( $found[3] ) ? $found[3] : '' ) : array( 'no header', '' );
};
$e_by_visit = html_of( page_for( screen( array( 'tab' => 'engagement', 'orderby' => 'last_visit', 'order' => 'asc' ) ) ) );
ck( 'with nobody having sorted, the Students header is marked sorted, most first, and the others wait to be sorted',
	array( $e_head( $e_page, 'students_now' ), $e_head( $e_page, 'last_visit' ), $e_head( $e_page, 'mentor' ) ),
	array( array( 'manage-column column-students_now sorted desc', 'descending' ), array( 'manage-column column-last_visit sortable asc', '' ), array( 'manage-column column-mentor column-primary sortable desc', '' ) ) );
ck( 'its link turns the list around, and a list sorted by another column hands the mark to that column',
	array(
		arg( link_of( preg_match( "/<th scope=\"col\" id='students_now'[^>]*><a href=\"([^\"]*)\"/", $e_page, $found ) ? $found[1] : '' )[1], 'order' ),
		$e_head( $e_by_visit, 'students_now' ),
		$e_head( $e_by_visit, 'last_visit' ),
	),
	array( 'asc', array( 'manage-column column-students_now sortable asc', '' ), array( 'manage-column column-last_visit sorted asc', 'ascending' ) ) );
ck( 'a view links to its tab and its own list, the one shown is marked, and the form carries the view, the tab and the screen',
	array(
		has( $e_page, "<li class='students'><a href=\"https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=engagement&#038;engagement_view=students#wpcpm-mentor-engagement-list\">" ),
		has( $e_view, "<li class='no-hours'><a href=\"https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=engagement&#038;engagement_view=no-hours#wpcpm-mentor-engagement-list\" class=\"current\" aria-current=\"page\">" ),
		array_intersect_key( hidden_fields_of( forms_by_action( $e_view )['list'] ), array_flip( array( 'page', 'tab', 'engagement_view' ) ) ),
	),
	array(
		true,
		true,
		array( 'page' => 'wpcpm-mentors', 'tab' => 'engagement', 'engagement_view' => 'no-hours' ),
	) );

// Review finding E: a search leaves core's nonce and the address it came from in the address bar, as
// the list table prints both inside the GET form; the load hook sends the request back without them.
$e_state = array( 'engagement_view' => 'students', 's' => 'bo', 'orderby' => 'mentor', 'order' => 'asc', 'paged' => '2' );
$e_clean = array( 'https://example.test/wp-admin/admin.php', array_merge( array( 'page' => 'wpcpm-mentors', 'tab' => 'engagement' ), $e_state ) );
$e_sent  = array_merge( $e_state, array( '_wpnonce' => wp_create_nonce( 'bulk-mentors' ), '_wp_http_referer' => '/wp-admin/admin.php?page=wpcpm-mentors&tab=engagement' ) );
$e_both  = press( screen( array_merge( array( 'tab' => 'engagement' ), $e_sent ) ) );
ck( 'a search sent with core\'s nonce and referer comes back to the same list without them: the view, the search, the sort and the page stay',
	array( link_of( $e_both['redirect'] ), $e_both['value'] ), array( $e_clean, null ) );
ck( 'either argument alone is enough to send it back',
	array(
		link_of( press( screen( array_merge( array( 'tab' => 'engagement' ), $e_state, array( '_wpnonce' => wp_create_nonce( 'bulk-mentors' ) ) ) ) )['redirect'] ),
		link_of( press( screen( array_merge( array( 'tab' => 'engagement' ), $e_state, array( '_wp_http_referer' => '/wp-admin/admin.php' ) ) ) )['redirect'] ),
	),
	array( $e_clean, $e_clean ) );
$e_plain = press( screen( array_merge( array( 'tab' => 'engagement' ), $e_state ) ) );
ck( 'a request carrying neither is not sent anywhere, and draws', array( $e_plain['redirect'], $e_plain['value'] ), array( '', 'drawn' ) );
ck( 'a search for 0 is a search, and a page that is no page is left out',
	link_of( press( screen( array( 'tab' => 'engagement', 's' => '0', 'paged' => '0', '_wpnonce' => wp_create_nonce( 'bulk-mentors' ) ) ) )['redirect'] ),
	array( 'https://example.test/wp-admin/admin.php', array( 'page' => 'wpcpm-mentors', 'tab' => 'engagement', 's' => '0' ) ) );
$e_again = press( link_of( $e_both['redirect'] )[1] );
ck( 'and the address it sends to is a request that draws, so it is no loop', array( $e_again['redirect'], $e_again['value'] ), array( '', 'drawn' ) );

// The load hook: the rows-per-page option under its own name, and the three headings for screen readers.
$GLOBALS['screen_options'] = array();
$e_loaded                  = press( screen( array( 'tab' => 'engagement' ) ) );
ck( 'the load hook puts the Engagement tab\'s own rows-per-page option on the screen, twenty until somebody chooses, and names the list\'s three headings for screen readers',
	array(
		got( $e_loaded, function ( $out ) { return $out['value']; } ),
		isset( $GLOBALS['screen_options']['per_page'] ) ? $GLOBALS['screen_options']['per_page'] : 'no option added',
		$GLOBALS['current_screen']->reader_content,
	),
	array(
		'drawn',
		array( 'default' => 20, 'option' => 'wpcpm_mentor_engagement_per_page' ),
		array(
			'heading_views'      => 'Filter mentor engagement list',
			'heading_pagination' => 'Mentor engagement list navigation',
			'heading_list'       => 'Mentor engagement list',
		),
	) );

// Rows per page: the tab's own choice pages the rows, and the Accounts list's choice does not touch them.
$GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_mentors_per_page']            = 1;
$GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_mentor_engagement_per_page'] = 2;
$e_first  = html_of( page_for( screen( array( 'tab' => 'engagement' ) ) ) );
$e_second = html_of( page_for( screen( array( 'tab' => 'engagement', 'paged' => '2' ) ) ) );
unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_mentors_per_page'], $GLOBALS['umeta'][ $GLOBALS['uid'] ]['wpcpm_mentor_engagement_per_page'] );
ck( 'the tab pages its rows by its own option: two a page, the second page holds the third, and the count is of every row',
	array( engagement_ids( $e_first ), engagement_ids( $e_second ), displaying( $e_first ) ), array( array( 301, 302 ), array( 303 ), '3 items' ) );

// Screen Options: every column but Mentor is offered, and a column somebody hid stays hidden, Mentor never.
$GLOBALS['list_screen'] = (object) array( 'id' => 'wpcredits-program_page_wpcpm-mentors' );
$GLOBALS['umeta'][ $GLOBALS['uid'] ]['managewpcredits-program_page_wpcpm-mentorscolumnshidden'] = array( 'schedule', 'mentor' );
$e_hidden = html_of( page_for( screen( array( 'tab' => 'engagement' ) ) ) );
$e_offer  = apply_filters( 'manage_wpcredits-program_page_wpcpm-mentors_columns', array() );
unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ]['managewpcredits-program_page_wpcpm-mentorscolumnshidden'] );
$GLOBALS['list_screen'] = null;
ck( 'Screen Options offers every column but Mentor, a column hidden there stays hidden, and Mentor is drawn all the same',
	array(
		array_keys( $e_offer ),
		has( $e_hidden, "<th scope=\"col\" id='schedule' class='manage-column column-schedule hidden'" ),
		has( $e_hidden, "<td class='schedule column-schedule hidden'" ),
		has( $e_hidden, "class='manage-column column-mentor column-primary" ) && ! has( $e_hidden, 'column-mentor column-primary hidden' ),
	),
	array( array( 'standing', 'students_now', 'last_visit', 'last_sign_in', 'schedule', 'notes', 'calls', 'sessions' ), true, true, true ) );

// The note under the list, once the history has been read.
$GLOBALS['opts']['date_format']                    = 'Y-m-d';
$GLOBALS['opts'][ WPCPM_Sign_Ins::OPT_SINCE ]      = $NOW - 5 * 86400;
$e_since = html_of( page_for( screen( array( 'tab' => 'engagement' ) ) ) );
unset( $GLOBALS['opts'][ WPCPM_Sign_Ins::OPT_SINCE ] );
ck( 'once the history has been read, the note names the day, and says the sign-ins before it are approximate',
	has( $e_since, '<p class="description">Sign-ins before ' . gmdate( 'Y-m-d', $NOW - 5 * 86400 ) . ' are approximate: they were read from the site&#039;s sessions, Two Factor and the activity log on the day of the release.</p>' ), true );

// Notes, calls and group sessions, and a mentor Airtable no longer holds as active.
WPCPM_Mentor_Engagement::for_tests(
	array(
		'accounts' => array(
			$e_account( 304, 'Di Noted', array( 'students_now' => 2, 'schedule_saved' => true, 'weekly_hours' => true ) ),
			$e_account( 305, 'Ed Gone', array( 'active' => false, 'schedule_saved' => true ) ),
		),
		'notes'    => array(
			array( 'id' => 1, 'author' => 304, 'created' => $NOW - 3 * 86400, 'records' => array( 'recA' ), 'session' => 0 ),
			array( 'id' => 2, 'author' => 304, 'created' => $NOW - 10 * 86400, 'records' => array( 'recB' ), 'session' => 0 ),
		),
		'calls'    => array(
			array( 'id' => 11, 'author' => 900, 'mentor' => 304, 'start' => $NOW - 5 * 86400, 'cancelled_by' => 0, 'status' => 'private', 'group' => false, 'records' => array( 'recA' ) ),
			array( 'id' => 12, 'author' => 900, 'mentor' => 304, 'start' => $NOW - 4 * 86400, 'cancelled_by' => 0, 'status' => 'private', 'group' => false, 'records' => array( 'recC' ) ),
			array( 'id' => 13, 'author' => 900, 'mentor' => 304, 'start' => $NOW + 2 * 86400, 'cancelled_by' => 0, 'status' => 'private', 'group' => false, 'records' => array( 'recA' ) ),
			array( 'id' => 14, 'author' => 304, 'mentor' => 304, 'start' => $NOW - 86400, 'cancelled_by' => 0, 'status' => 'private', 'group' => true, 'records' => array() ),
		),
	)
);
$e_more = html_of( page_for( screen( array( 'tab' => 'engagement', 'orderby' => 'mentor', 'order' => 'asc' ) ) ) );
$e_di   = between( $e_more, '<tr id="mentor-304">', '</tr>' );
$e_ed   = between( $e_more, '<tr id="mentor-305">', '</tr>' );
ck( 'notes say how many and the day of the last, calls say held and upcoming and how many held have a note, group sessions say held and upcoming',
	array( cell( $e_di, 'notes' ), cell( $e_di, 'calls' ), cell( $e_di, 'sessions' ) ),
	array(
		'2<br /><span class="description">last on ' . gmdate( 'Y-m-d', $NOW - 3 * 86400 ) . '</span>',
		'2 held, 1 upcoming<br /><span class="description">1 of 2 noted</span>',
		'1 held, 0 upcoming',
	) );
ck( 'a mentor Airtable no longer holds as active says so, and has no Administrator line',
	array( cell( $e_ed, 'standing' ), cell( $e_ed, 'schedule' ), cell( $e_ed, 'last_sign_in' ), cell( $e_ed, 'last_visit' ) ),
	array( 'Not active', 'Saved, no hours', 'Not recorded yet', 'Not recorded yet' ) );

WPCPM_Mentor_Engagement::for_tests( null );

echo "\n=== The freeze of the record for the move (People R2) ===\n";

/**
 * The Mentors screen's Sync tab for a fresh Administrator, from a known site: the three students, no run, unless a
 * check sets the state of one.
 *
 * @param int   $uid   The Administrator.
 * @param array $state The run's state; none when empty.
 * @return string The markup.
 */
function m_freeze_sync_tab( $uid, array $state = array() ) {
	three_mentors();
	manager( $uid );

	if ( array() !== $state ) {
		update_option( WPCPM_Mentors_Sync::OPT_STATE, $state );
	}

	if ( isset( $GLOBALS['freeze_opt'] ) ) {
		update_option( 'wpcpm_people_freeze', $GLOBALS['freeze_opt'] );
	}

	return html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
}

// Pinned on the code as it stood before the freeze reached the Sync tab: the tab byte for byte, with no run and with a
// run the count check stopped.
$freeze_plain_md5   = 'ffbc665cad00cc93bb7623c4c12190f1';
$freeze_stopped_md5 = 'eafccb02dfc0e2282d62344fd24fac66';
$freeze_stopped     = array( 'phase' => 'revoke', 'started' => time(), 'touched' => time(), 'guard' => array( 'read' => 0, 'linked' => 140 ) );
ck( 'not frozen and the freeze not loaded: the Sync tab is drawn as before, byte for byte, with no run and with a stopped run',
	array( md5( m_freeze_sync_tab( 950 ) ), md5( m_freeze_sync_tab( 951, $freeze_stopped ) ) ),
	array( $freeze_plain_md5, $freeze_stopped_md5 ) );

if ( ! function_exists( 'wp_date' ) ) {
	// Core's wp_date() in English: the format on the zone given, else on the site's (UTC here).
	function wp_date( $format, $time = null, $zone = null ) {
		$date = new DateTime( '@' . ( null === $time ? time() : (int) $time ) );
		$date->setTimezone( $zone instanceof DateTimeZone ? $zone : new DateTimeZone( 'UTC' ) );
		return $date->format( (string) $format );
	}
}
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
if ( file_exists( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php' ) ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
}
ck( 'the freeze is loaded for the checks below', class_exists( 'WPCPM_People_Freeze' ), true );

ck( 'not frozen, with the freeze loaded: the Sync tab is drawn as before, byte for byte, with no run and with a stopped run',
	array( md5( m_freeze_sync_tab( 952 ) ), md5( m_freeze_sync_tab( 953, $freeze_stopped ) ) ),
	array( $freeze_plain_md5, $freeze_stopped_md5 ) );

// Frozen since Monday 28 December 2026, 00:05 UTC.
$GLOBALS['freeze_opt'] = array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 );
$freeze_line           = "The record is frozen for the move since Monday 28 December, 00:05\u{00A0}UTC, so this sync does not run.";
$frozen_tab            = m_freeze_sync_tab( 954 );
$frozen_stopped_tab    = m_freeze_sync_tab( 955, $freeze_stopped );
ck( 'frozen: the Sync tab\'s card says the sync line in a paragraph where Sync mentors now was, and posts nothing',
	array( has( $frozen_tab, '<p>' . esc_html( $freeze_line ) . '</p>' ), isset( forms_by_action( $frozen_tab )[ WPCPM_Mentors::ACTION_SYNC ] ), has( $frozen_tab, 'Sync mentors now' ), has( $frozen_tab, '<p>No sync has run yet.</p>' ) ),
	array( true, false, false, true ) );
ck( 'frozen, a stopped run: no Run anyway, and the card says the sync line',
	array( has( $frozen_stopped_tab, 'Run anyway' ), isset( forms_by_action( $frozen_stopped_tab )[ WPCPM_Mentors::ACTION_ACCEPT ] ), has( $frozen_stopped_tab, esc_html( $freeze_line ) ) ),
	array( false, false, true ) );
$GLOBALS['freeze_sync_tabs']['mentors'] = $frozen_tab;

// A hand-made post to Sync mentors now while frozen lands on the Sync tab with the sync line, and no run is started.
three_mentors();
manager( 976 );
update_option( 'wpcpm_people_freeze', $GLOBALS['freeze_opt'] );
$freeze_started = post_to( 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array( 'wpcpm_tab' => 'sync' ) );
$freeze_landing = link_of( $freeze_started['redirect'] );
$freeze_wrote   = isset( $GLOBALS['opts'][ WPCPM_Mentors_Sync::OPT_STATE ] );
$freeze_landed  = html_of( page_for( $freeze_landing[1] ) );
ck( 'frozen, a hand-made post to Sync mentors now lands on the Sync tab with the sync line, and no run was started',
	array( $freeze_landing, notices_in( $freeze_landed ), $freeze_wrote, WPCPM_Mentors_Sync::is_running() ),
	array( $to_sync, '<div class="notice notice-info is-dismissible"><p>' . esc_html( $freeze_line ) . '</p></div>', false, false ) );

three_mentors();
manager( 977 );
update_option( 'wpcpm_people_freeze', $GLOBALS['freeze_opt'] );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $freeze_stopped );
$freeze_accepted = post_to( 'handle_accept', WPCPM_Mentors::ACTION_ACCEPT, array( 'wpcpm_tab' => 'sync' ) );
$freeze_landing  = link_of( $freeze_accepted['redirect'] );
$freeze_state    = get_option( WPCPM_Mentors_Sync::OPT_STATE );
$freeze_landed   = html_of( page_for( $freeze_landing[1] ) );
ck( 'frozen, a hand-made post to Run anyway on a stopped run lands on the Sync tab with the sync line, and the run keeps its guard',
	array( $freeze_landing, notices_in( $freeze_landed ), $freeze_state ),
	array( $to_sync, '<div class="notice notice-info is-dismissible"><p>' . esc_html( $freeze_line ) . '</p></div>', $freeze_stopped ) );
// The freeze lifted between the press and the drawing of the page it lands on: no notice is drawn, rather than one with
// nothing in it.
three_mentors();
manager( 978 );
update_option( 'wpcpm_people_freeze', $GLOBALS['freeze_opt'] );
$freeze_lifted_press = post_to( 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array( 'wpcpm_tab' => 'sync' ) );
delete_option( 'wpcpm_people_freeze' );
$freeze_lifted_page = html_of( page_for( link_of( $freeze_lifted_press['redirect'] )[1] ) );
ck( 'a press refused under the freeze, the freeze lifted before the page is drawn: the Sync tab draws no notice, and none empty',
	array( notices_in( $freeze_lifted_page ), has( $freeze_lifted_page, '<p></p>' ), isset( forms_by_action( $freeze_lifted_page )[ WPCPM_Mentors::ACTION_SYNC ] ) ),
	array( '', false, true ) );

// Confirm on a waiting match writes a mentor's account (the record ID, the role, the waiting entry, an invitation):
// under the freeze it does nothing, and lands with the Student Report Card's own line of the freeze.
$freeze_card_line = "The program's records are being moved to this site. You can read everything; saving comes back by Monday 28 December, 02:00\u{00A0}UTC.";
$freeze_waiting   = array( 'recMENTOR0006' => array( 'name' => 'Rae Mentor', 'profile' => '', 'user_id' => 46, 'at' => 1700000000 ) );
$freeze_confirm   = static function ( $uid, $lift ) use ( $freeze_waiting ) {
	three_mentors();
	mentor( 46, 'Rae Login', 'rae-example', array( WPCPM_Roles::ROLE_STUDENT ) );
	WPCPM_Settings::$values = array( 'send_welcome_email' => true );
	manager( $uid );
	update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, $freeze_waiting );
	update_option( 'wpcpm_people_freeze', $GLOBALS['freeze_opt'] );
	$meta_before = isset( $GLOBALS['umeta'][46] ) ? $GLOBALS['umeta'][46] : array();
	$out         = post_to( 'handle_confirm_match', WPCPM_Mentors::confirm_action( 'recMENTOR0006' ), array( 'record' => 'recMENTOR0006', 'wpcpm_tab' => 'sync' ) );
	$wrote       = array(
		( isset( $GLOBALS['umeta'][46] ) ? $GLOBALS['umeta'][46] : array() ) === $meta_before,
		$GLOBALS['users'][46]->roles,
		get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ),
		WPCPM_Mail::queue(),
	);
	WPCPM_Settings::$values = array();
	if ( $lift ) {
		delete_option( 'wpcpm_people_freeze' );
	}
	$landing = link_of( $out['redirect'] );
	return array( $landing, $wrote, notices_in( html_of( page_for( $landing[1] ) ) ) );
};
ck( 'frozen, a hand-made post to Confirm changes no meta, no role, no waiting entry, queues nothing, and lands on the Sync tab with the freeze\'s card line',
	$freeze_confirm( 979, false ),
	array( $to_sync, array( true, array( WPCPM_Roles::ROLE_STUDENT ), $freeze_waiting, array() ), '<div class="notice notice-info is-dismissible"><p>' . esc_html( $freeze_card_line ) . '</p></div>' ) );
ck( 'and with the freeze lifted before the page is drawn, no notice is drawn',
	$freeze_confirm( 980, true )[2],
	'' );
delete_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED );
unset( $GLOBALS['freeze_opt'] );
delete_option( 'wpcpm_people_freeze' );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );

echo "\n=== The site keeps the record (People R2) ===\n";

// The reader and the switch's stamp, loaded here and not before: every check above ran without them.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';

/**
 * Put the site in the state a site-mode check reads: the setting as `$on` says and the switch's seventh step stamped
 * at Monday 28 December 2026, 02:05 UTC. Called after `manager()`, which empties the options.
 *
 * @param bool $on Whether the site keeps the record.
 */
function m_site( $on ) {
	WPCPM_Settings::$values = array( 'people_on_site' => $on );
	update_option( WPCPM_People_Switch::OPT_STEPS, array( 7 => array( 'at' => 1798423500, 'by' => 3, 'facts' => array() ) ) );
}

/**
 * The Sync tab as the module's own method draws it, with no screen around it: once the site keeps the record no address
 * opens the tab (the checks under "The Sync tab is out of sight" hold that), and the module keeps what the tab would
 * say, which the checks here still hold.
 *
 * @return string The markup.
 */
function m_sync_tab_itself() {
	request( screen( array( 'tab' => 'sync' ) ) );

	return html_of(
		run(
			function () {
				$method = reach( 'render_tab_sync' );
				ob_start();

				try {
					$method->invoke( new WPCPM_Mentors() );
				} finally {
					$html = (string) ob_get_clean();
				}

				return $html;
			}
		)
	);
}

/**
 * The Mentors screen's Sync tab for a fresh Administrator, the setting as `$on` says, and a run's state and a last
 * error when given. With the setting off it is the screen at the tab's address; with it on, the tab as its own method
 * draws it (`m_sync_tab_itself()`).
 *
 * @param int    $uid   The Administrator.
 * @param bool   $on    Whether the site keeps the record.
 * @param array  $state The run's state; none when empty.
 * @param string $error The last run's error; none when empty.
 * @return string The markup.
 */
function m_site_sync_tab( $uid, $on, array $state = array(), $error = '' ) {
	three_mentors();
	manager( $uid );
	m_site( $on );

	if ( array() !== $state ) {
		update_option( WPCPM_Mentors_Sync::OPT_STATE, $state );
	}

	if ( '' !== $error ) {
		update_option( WPCPM_Mentors_Sync::OPT_ERROR, $error );
	}

	$html                   = $on ? m_sync_tab_itself() : html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
	WPCPM_Settings::$values = array();

	return $html;
}

ck( 'the setting off, with the reader and the switch loaded: the Sync tab is drawn as before, byte for byte, with no run and with a stopped run',
	array( md5( m_site_sync_tab( 990, false ) ), md5( m_site_sync_tab( 991, false, $freeze_stopped ) ) ),
	array( $freeze_plain_md5, $freeze_stopped_md5 ) );

$site_line        = "The site keeps the students' and mentors' record since Monday 28 December, 02:05\u{00A0}UTC, so this sync reads nothing.";
$site_notice      = '<div class="notice notice-info is-dismissible"><p>' . esc_html( $site_line ) . '</p></div>';
$site_tab         = m_site_sync_tab( 992, true );
$site_stopped_tab = m_site_sync_tab( 993, true, $freeze_stopped, $stop_sentence );
ck( 'in site mode the Sync tab, which the module still draws though no address opens it, says the site\'s line in a paragraph where Sync mentors now was, and posts nothing',
	array( has( $site_tab, '<p>' . esc_html( $site_line ) . '</p>' ), isset( forms_by_action( $site_tab )[ WPCPM_Mentors::ACTION_SYNC ] ), has( $site_tab, 'Sync mentors now' ), has( $site_tab, '<h2>Mentors sync</h2>' ), has( $site_tab, 'There is nothing to run here. To change a mentor&#039;s details, open the mentor on the Mentors view of the Administrator Dashboard.' ), has( $site_tab, 'Airtable' ) ),
	array( true, false, false, true, true, false ) );
ck( 'in site mode a run the count check stopped draws no Run anyway and not the stop\'s sentence that asks for it, and the card says the site\'s line',
	array( has( $site_stopped_tab, 'Run anyway' ), isset( forms_by_action( $site_stopped_tab )[ WPCPM_Mentors::ACTION_ACCEPT ] ), has( $site_stopped_tab, 'Last sync error:' ), has( $site_stopped_tab, '<p>' . esc_html( $site_line ) . '</p>' ), isset( forms_by_action( $site_stopped_tab )[ WPCPM_Mentors::ACTION_SYNC ] ) ),
	array( false, false, false, true, false ) );

// The names still unread ask for a sync, which no longer runs: in site mode that warning is not drawn, nor the last
// run's error, which is about the old base.
three_mentors();
manager( 994 );
m_site( true );
$GLOBALS['umeta'][11][ WPCPM_Mentors_Sync::META_MENTEES ] = array( array( 'name' => 'Sam Student', 'institution' => 'recINST0000000001' ) );
update_option( WPCPM_Mentors_Sync::OPT_ERROR, 'Airtable answered 401.' );
$site_names_tab = m_sync_tab_itself();
WPCPM_Settings::$values = array();
ck( 'in site mode the warning that names are still unread, which asks for a sync, is not drawn, nor the last run\'s error',
	array( has( $site_names_tab, 'have not been read yet' ), has( $site_names_tab, 'Last sync error:' ), has( $site_names_tab, 'Airtable' ) ),
	array( false, false, false ) );

/**
 * One tab of the Mentors screen with the last run's error and report stored and Airtable not connected, the setting as
 * `$on` says: the screen at the tab's address, or, for the Sync tab once the site keeps the record, the tab as its own
 * method draws it (`m_sync_tab_itself()`).
 *
 * @param int    $uid The Administrator.
 * @param bool   $on  Whether the site keeps the record.
 * @param string $tab The tab.
 * @return string The markup.
 */
function m_site_words_tab( $uid, $on, $tab ) {
	three_mentors();
	manager( $uid );
	m_site( $on );
	WPCPM_Settings::$connected = false;
	update_option( WPCPM_Mentors_Sync::OPT_ERROR, 'Airtable answered 401.' );
	update_option( WPCPM_Mentors_Sync::OPT_REPORT, array( 'stats' => array( 'mentors_seen' => 3, 'unassigned' => 1 ), 'notices' => array( 'Skipped a row of Airtable.' ) ) );
	$html                      = $on && 'sync' === $tab ? m_sync_tab_itself() : html_of( page_for( screen( array( 'tab' => $tab ) ) ) );
	$html                     .= '<p>' . ( new WPCPM_Mentors() )->description() . '</p>';
	WPCPM_Settings::$connected = true;
	WPCPM_Settings::$values    = array();

	return $html;
}

$words_off = array( 'accounts' => m_site_words_tab( 1195, false, 'accounts' ), 'sync' => m_site_words_tab( 1196, false, 'sync' ) );
$words_on  = array( 'accounts' => m_site_words_tab( 1197, true, 'accounts' ), 'sync' => m_site_words_tab( 1198, true, 'sync' ) );
ck( 'before the switch both tabs say what they said: Airtable is not connected, where accounts come from, a mentor the sync does not find as Not in Airtable, the sync\'s own card, its error and its report',
	array(
		has( $words_off['accounts'], 'Airtable is not connected yet, so no mentors can be synced.' ),
		has( $words_off['accounts'], 'Mentor accounts are created from the Airtable Mentors table' ),
		cell( row_for( $words_off['accounts'], 13 ), 'status' ),
		has( $words_off['sync'], '<h2>Airtable sync</h2>' ),
		has( $words_off['sync'], 'Active mentors in Airtable' ),
		has( $words_off['sync'], 'Last sync error:' ),
	),
	array( true, true, 'Not in Airtable', true, true, true ) );
ck( 'once the site keeps the record neither tab says Airtable, not connected or not, with an error and a report of the last run stored',
	array( substr_count( $words_on['accounts'], 'Airtable' ), substr_count( $words_on['sync'], 'Airtable' ), has( $words_on['sync'], 'Last sync report' ) ),
	array( 0, 0, false ) );
ck( 'and the Accounts tab says where accounts come from, and Inactive for a mentor whose record is not active, the word of the mentor\'s card',
	array( has( $words_on['accounts'], 'Mentor accounts are created from the applications an Administrator approves' ), cell( row_for( $words_on['accounts'], 11 ), 'status' ), cell( row_for( $words_on['accounts'], 13 ), 'status' ) ),
	array( true, 'Active', 'Inactive' ) );

reset_site();
m_site( true );
$site_no_mentor = html_of( draw( screen() ) );
WPCPM_Settings::$values = array();
ck( 'and with no Mentor account yet the list says an account comes from an application, and asks for no sync',
	array( has( $site_no_mentor, 'No mentor accounts yet. A mentor gets an account from their application, on the Waiting for review tab.' ), has( $site_no_mentor, 'Run a sync' ) ),
	array( true, false ) );
$GLOBALS['site_sync_tabs']['mentors']         = $site_tab;
$GLOBALS['site_sync_tabs']['mentors-stopped'] = $site_stopped_tab;

/**
 * A hand-made post to one of the Sync tab's handlers in site mode, the page it lands on drawn with the setting as
 * `$on_after` says.
 *
 * @param int    $uid      The Administrator.
 * @param string $method   The handler.
 * @param string $action   Its action.
 * @param array  $state    The run's state; none when empty.
 * @param bool   $on_after Whether the setting is on when the page is drawn.
 * @param bool   $frozen   Whether the record is frozen too.
 * @return array{0: array, 1: string, 2: mixed, 3: string} Where it landed, its notice, the run's state after, the page.
 */
function m_site_press( $uid, $method, $action, array $state = array(), $on_after = true, $frozen = false ) {
	three_mentors();
	manager( $uid );
	m_site( true );

	if ( $frozen ) {
		update_option( 'wpcpm_people_freeze', array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ) );
	}

	if ( array() !== $state ) {
		update_option( WPCPM_Mentors_Sync::OPT_STATE, $state );
	}

	$pressed = post_to( $method, $action, array( 'wpcpm_tab' => 'sync' ) );
	$landing = link_of( $pressed['redirect'] );
	$after   = get_option( WPCPM_Mentors_Sync::OPT_STATE );

	WPCPM_Settings::$values = array( 'people_on_site' => $on_after );
	$page                   = html_of( page_for( $landing[1] ) );
	WPCPM_Settings::$values = array();
	delete_option( 'wpcpm_people_freeze' );

	return array( $landing, notices_in( $page ), $after, $page );
}

// The Sync tab is out of sight then, so a press that names it comes back to the screen's own address, and the tab the
// screen opens on, Accounts while no application waits, says why the press did nothing.
$site_pressed = m_site_press( 995, 'handle_sync', WPCPM_Mentors::ACTION_SYNC );
ck( 'in site mode a hand-made post to Sync mentors now lands on the screen\'s own address, on Accounts, with the site\'s line, and no run was started',
	array( $site_pressed[0], shown_tab( $site_pressed[3] ), $site_pressed[1], $site_pressed[2], WPCPM_Mentors_Sync::is_running() ),
	array( $to_screen, 'Accounts', $site_notice, false, false ) );
$site_pressed = m_site_press( 996, 'handle_accept', WPCPM_Mentors::ACTION_ACCEPT, $freeze_stopped );
ck( 'in site mode a hand-made post to Run anyway on a stopped run lands there too with the site\'s line, and the run keeps its guard',
	array( $site_pressed[0], shown_tab( $site_pressed[3] ), $site_pressed[1], $site_pressed[2] ),
	array( $to_screen, 'Accounts', $site_notice, $freeze_stopped ) );
WPCPM_Mentor_Application::$waiting = 2;
$site_pressed                      = m_site_press( 1009, 'handle_sync', WPCPM_Mentors::ACTION_SYNC );
WPCPM_Mentor_Application::$waiting = 0;
ck( 'and with applications waiting the screen opens on Waiting for review, which says the site\'s line as well',
	array( $site_pressed[0], shown_tab( $site_pressed[3] ), $site_pressed[1] ),
	array( $to_screen, 'Waiting for review', $site_notice ) );
$site_pressed = m_site_press( 997, 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array(), true, true );
ck( 'frozen and in site mode at once, a post to Sync mentors now lands on the site\'s line, not the freeze\'s',
	array( $site_pressed[1], has( $site_pressed[3], 'frozen for the move' ) ),
	array( $site_notice, false ) );
$site_pressed = m_site_press( 998, 'handle_sync', WPCPM_Mentors::ACTION_SYNC, array(), false );
ck( 'a press refused in site mode, the setting off again before the page is drawn: the tab it lands on draws no notice, and none empty, and Sync is back in the bar',
	array( $site_pressed[0], $site_pressed[1], has( $site_pressed[3], '<p></p>' ), array_column( (array) bar_of( $site_pressed[3] )[1], 1 ) ),
	array( $to_screen, '', false, array( 'Waiting for review', 'Accounts', 'Engagement', 'Sync' ) ) );

// The poll's tick in site mode runs no slice: a run left going ends itself as a cancel ends it, and nothing is flashed.
three_mentors();
manager( 999 );
m_site( true );
update_option( WPCPM_Mentors_Sync::OPT_STATE, $going_state );
$site_ticked = tick_now();
WPCPM_Settings::$values = array();
ck( 'in site mode the poll\'s tick runs no slice: the run going is ended, nothing is flashed, and the answer says it is not running',
	array( $site_ticked['data']['running'] ?? null, get_option( WPCPM_Mentors_Sync::OPT_STATE ), get_user_meta( 999, WPCPM_Flash::META, true ) ),
	array( false, false, '' ) );

// A waiting match came from Airtable's Mentors table: once the site keeps the record, Confirm would give the account
// the Mentor role and an Airtable record ID as its key with no mentor record behind them. In site mode a hand-made post
// does nothing and lands on the site's line, asked before the freeze; the Needs confirming card is not drawn, and the
// waiting matches are kept for the way back.
$site_confirm = static function ( $uid, $on, $frozen ) use ( $freeze_waiting ) {
	three_mentors();
	mentor( 46, 'Rae Login', 'rae-example', array( WPCPM_Roles::ROLE_STUDENT ) );
	manager( $uid );
	m_site( $on );
	WPCPM_Settings::$values['send_welcome_email'] = true;
	update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, $freeze_waiting );
	if ( $frozen ) {
		update_option( 'wpcpm_people_freeze', array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ) );
	}
	$meta_before = isset( $GLOBALS['umeta'][46] ) ? $GLOBALS['umeta'][46] : array();
	$out         = post_to( 'handle_confirm_match', WPCPM_Mentors::confirm_action( 'recMENTOR0006' ), array( 'record' => 'recMENTOR0006', 'wpcpm_tab' => 'sync' ) );
	$wrote       = array(
		( isset( $GLOBALS['umeta'][46] ) ? $GLOBALS['umeta'][46] : array() ) === $meta_before,
		$GLOBALS['users'][46]->roles,
		get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ),
		WPCPM_Mail::queue(),
	);
	$landing = link_of( $out['redirect'] );
	$page    = html_of( page_for( $landing[1] ) );
	WPCPM_Settings::$values = array();
	delete_option( 'wpcpm_people_freeze' );
	return array( $landing, $wrote, notices_in( $page ) );
};
$site_untouched = array( true, array( WPCPM_Roles::ROLE_STUDENT ), $freeze_waiting, array() );
ck( 'in site mode a hand-made post to Confirm changes no meta, no role, no waiting entry, queues nothing, and lands on the screen\'s own address with the site\'s line',
	$site_confirm( 1001, true, false ),
	array( $to_screen, $site_untouched, $site_notice ) );
ck( 'frozen and in site mode at once, Confirm lands on the site\'s line, not the freeze\'s',
	$site_confirm( 1002, true, true ),
	array( $to_screen, $site_untouched, $site_notice ) );
$site_confirmed_off = $site_confirm( 1003, false, false );
ck( 'with the setting off, Confirm links the account as before: the Mentor role given and the match no longer waiting',
	array( in_array( WPCPM_Roles::ROLE_MENTOR, $site_confirmed_off[1][1], true ), $site_confirmed_off[1][2] ),
	array( true, array() ) );

$site_card = static function ( $uid, $on ) use ( $freeze_waiting ) {
	three_mentors();
	mentor( 46, 'Rae Login', 'rae-example', array( WPCPM_Roles::ROLE_STUDENT ) );
	manager( $uid );
	m_site( $on );
	update_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED, $freeze_waiting );
	$html = $on ? m_sync_tab_itself() : html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
	WPCPM_Settings::$values = array();
	return array( $html, get_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED ) );
};
list( $site_card_on, $site_kept ) = $site_card( 1004, true );
list( $site_card_off )            = $site_card( 1005, false );
ck( 'in site mode the Needs confirming card is not drawn and posts nothing, and the waiting matches are kept',
	array( has( $site_card_on, 'Needs confirming' ), has( $site_card_on, '<input type="hidden" name="action" value="' . WPCPM_Mentors::ACTION_CONFIRM_MATCH . '" />' ), $site_kept ),
	array( false, false, $freeze_waiting ) );
ck( 'with the setting off the Needs confirming card is drawn as before, with its Confirm',
	array( has( $site_card_off, '<h2>Needs confirming</h2>' ), has( $site_card_off, '<input type="hidden" name="action" value="' . WPCPM_Mentors::ACTION_CONFIRM_MATCH . '" />' ) ),
	array( true, true ) );
$GLOBALS['site_sync_tabs']['mentors-waiting'] = $site_card_on;
delete_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED );

// The count of mentors made from applications whose Mentors row is not written yet: once the site keeps the record
// nothing is owed to Airtable, and the button the warning points to is not offered, so it is neither drawn nor
// counted, and counting settles no row from this screen. An active application of Źdźbło Łąkowe, account 41, whose
// row is unwritten and whose account is stamped as waiting for it; counting settles it, as the real count may.
$unwritten_tab = static function ( $uid, $on, $frozen, $count = 1 ) {
	three_mentors();
	mentor( 41, 'Źdźbło Łąkowe', 'zdzblo-example', array( WPCPM_Roles::ROLE_MENTOR ) );
	$GLOBALS['users'][41]->user_email                                 = 'zdzblo@example.org';
	$GLOBALS['umeta'][41][ WPCPM_Mentor_Provision::USER_ROW_PENDING ] = 1798400000;
	manager( $uid );
	m_site( $on );
	if ( $frozen ) {
		update_option( 'wpcpm_people_freeze', array( 'since' => 1798416300, 'until' => 1798423200, 'by' => 3, 'moved' => 0 ) );
	}
	$GLOBALS['application_events']      = array( 'activated' );
	WPCPM_Mentor_Activation::$unwritten = $count;
	WPCPM_Mentor_Activation::$counted   = 0;
	WPCPM_Mentor_Activation::$settles   = static function () {
		unset( $GLOBALS['umeta'][41][ WPCPM_Mentor_Provision::USER_ROW_PENDING ] );
		$GLOBALS['application_events'][] = 'settled';
	};
	$meta_before = $GLOBALS['umeta'][41];
	$html        = $on ? m_sync_tab_itself() : html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) );
	$after       = array( $GLOBALS['umeta'][41] === $meta_before, $GLOBALS['application_events'], WPCPM_Mentor_Activation::$counted );

	WPCPM_Mentor_Activation::$unwritten = 0;
	WPCPM_Mentor_Activation::$settles   = null;
	WPCPM_Settings::$values             = array();
	delete_option( 'wpcpm_people_freeze' );

	return array( $html, $after );
};
$unwritten_warning = static function ( $html ) {
	preg_match_all( '#<div class="notice notice-warning"><p>[^<]*no Airtable row yet\..*?</p></div>#s', (string) $html, $found );
	return $found[0];
};
$unwritten_line = '<div class="notice notice-warning"><p>1 mentor made from an application has no Airtable row yet. <a href="https://example.test/wp-admin/admin.php?page=wpcpm-mentors&#038;tab=queue&#038;mapp_view=active">Write the Airtable row again is on each, under Made a mentor on the Waiting for review tab.</a></p></div>';

list( $unwritten_off, $unwritten_off_after ) = $unwritten_tab( 1006, false, false );
ck( 'with the setting off the Sync tab says how many mentors made from applications have no Airtable row yet, and links the Activated view, as before',
	array( $unwritten_warning( $unwritten_off ), $unwritten_off_after[2] ),
	array( array( $unwritten_line ), 1 ) );
// Taken on the code as it stood before site mode reached this count, and pinned; the view was named Activated then.
ck( 'and the tab is the one drawn before site mode reached the count, byte for byte', md5( str_replace( 'under Made a mentor', 'under Activated', $unwritten_off ) ), '90dd4813ce1c8d02cdce9b9d5601f894' );

list( $unwritten_site, $unwritten_site_after ) = $unwritten_tab( 1007, true, false );
list( $unwritten_none )                        = $unwritten_tab( 1007, true, false, 0 );
ck( 'in site mode the Sync tab draws neither the sentence nor its link, counts nothing, and settles nothing: the account\'s stamp and the application\'s events as before',
	array( has( $unwritten_site, 'no Airtable row yet' ), has( $unwritten_site, 'Write the Airtable row again' ), $unwritten_site_after ),
	array( false, false, array( true, array( 'activated' ), 0 ) ) );
ck( 'and the rest of the tab is its site-mode drawing, byte for byte', $unwritten_site === $unwritten_none, true );

list( $unwritten_frozen ) = $unwritten_tab( 1008, false, true );
ck( 'frozen with the setting off, the warning is drawn as with the setting off', $unwritten_warning( $unwritten_frozen ), array( $unwritten_line ) );
// The whole tab: frozen with the setting off, it is the setting-off drawing with the freeze's line, once, in place of
// the Sync mentors now form, and nothing else changed.
preg_match_all( '#<form method="post" action="[^"]*admin-post\.php">(?:(?!</form>).)*name="action" value="' . preg_quote( WPCPM_Mentors::ACTION_SYNC, '#' ) . '".*?</form>#s', $unwritten_off, $unwritten_sync_form );
ck( 'frozen with the setting off, the whole Sync tab is the setting-off drawing, the freeze\'s line in place of Sync mentors now and nothing else changed',
	array( count( $unwritten_sync_form[0] ), substr_count( $unwritten_frozen, '<p>' . esc_html( $freeze_line ) . '</p>' ), str_replace( '<p>' . esc_html( $freeze_line ) . '</p>', $unwritten_sync_form[0][0] ?? '', $unwritten_frozen ) === $unwritten_off ),
	array( 1, 1, true ) );
delete_option( WPCPM_Mentors_Sync::OPT_STATE );
delete_option( WPCPM_Mentors_Sync::OPT_ERROR );

echo "\n=== The Sync tab is out of sight once the site keeps the record ===\n";

// The tab has nothing to run and nothing to say then, so the bar does not list it, its address shows the tab the
// screen opens on, and nothing the screen draws leads to it. With the setting off the screen is as it always was.
$sight_bars  = array();
$sight_shown = array();
$sight_leads = array();
$sight_named = array();
$sight_urls  = array();
$sight_asked = array(
	'from the menu' => array( 'page' => 'wpcpm-mentors' ),
	'queue'         => screen( array( 'tab' => 'queue' ) ),
	'accounts'      => screen(),
	'engagement'    => screen( array( 'tab' => 'engagement' ) ),
	'sync'          => screen( array( 'tab' => 'sync' ) ),
);

// The Engagement tab reads the whole site; here it is asked for its bar alone, over no mentors.
WPCPM_Mentor_Engagement::for_tests( array( 'accounts' => array(), 'notes' => array(), 'calls' => array() ) );

foreach ( array( 'off' => false, 'on' => true ) as $sight_state => $sight_on ) {
	foreach ( $sight_asked as $sight_case => $sight_query ) {
		three_mentors();
		manager( 1300 + count( $sight_bars, COUNT_RECURSIVE ) );
		m_site( $sight_on );
		$sight_html             = html_of( page_for( $sight_query ) );
		$sight_url              = reach( 'tab_url' )->invoke( new WPCPM_Mentors(), 'sync' );
		WPCPM_Settings::$values = array();

		$sight_bar                                  = bar_of( $sight_html );
		$sight_bars[ $sight_state ][ $sight_case ]  = null === $sight_bar ? null : array_column( $sight_bar[1], 1 );
		$sight_shown[ $sight_state ][ $sight_case ] = shown_tab( $sight_html );
		$sight_leads[ $sight_state ][ $sight_case ] = array( null !== $sight_bar && in_array( $home . '&tab=sync', array_column( $sight_bar[1], 0 ), true ), has( $sight_html, 'name="wpcpm_tab" value="sync"' ), has( $sight_html, 'Mentors sync</h2>' ) || has( $sight_html, 'Airtable sync</h2>' ) );
		$sight_urls[ $sight_state ]                 = $sight_url;

		// The tab's address anywhere in a page drawn at another address: in the bar's link alone before, nowhere after.
		if ( 'sync' !== $sight_case ) {
			$sight_named[ $sight_state ][ $sight_case ] = substr_count( $sight_html, 'tab=sync' );
		}
	}
}

WPCPM_Mentor_Engagement::for_tests( null );

// With applications waiting, the tab the screen opens on is Waiting for review, and that is what the Sync tab's
// address shows in site mode, as an address naming any tab the screen does not have does.
three_mentors();
manager( 1390 );
m_site( true );
WPCPM_Mentor_Application::$waiting = 2;
$sight_waiting                     = array( shown_tab( html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) ) ), shown_tab( html_of( page_for( screen( array( 'tab' => 'nope' ) ) ) ) ) );
WPCPM_Mentor_Application::$waiting = 0;

// Drawn at the Sync tab's own address, the list's sort links and its forms' way back carry that address, since core
// builds them from the address the screen was opened at: the page is the one an address naming a tab the screen does
// not have draws, byte for byte, with that tab's name in the same places. The list table numbers its select-all box
// from a counter that runs for the whole run, so that number alone is blanked on both sides.
$sight_at_sync          = (string) preg_replace( '/cb-select-all-\d+/', 'cb-select-all-N', html_of( page_for( screen( array( 'tab' => 'sync' ) ) ) ) );
$sight_at_none          = (string) preg_replace( '/cb-select-all-\d+/', 'cb-select-all-N', html_of( page_for( screen( array( 'tab' => 'nope' ) ) ) ) );
WPCPM_Settings::$values = array();

$sight_all   = array( 'Waiting for review', 'Accounts', 'Engagement', 'Sync' );
$sight_other = array( 'from the menu', 'queue', 'accounts', 'engagement' );

ck( 'the bar lists Sync until the site keeps the record, and then lists the other three tabs alone, whichever tab is asked for',
	$sight_bars,
	array(
		'off' => array_fill_keys( array_keys( $sight_asked ), $sight_all ),
		'on'  => array_fill_keys( array_keys( $sight_asked ), array( 'Waiting for review', 'Accounts', 'Engagement' ) ),
	) );
ck( 'the address that names the Sync tab shows it until the site keeps the record, and then the tab the screen opens on, Accounts while no application waits; every other address shows what it showed',
	$sight_shown,
	array(
		'off' => array( 'from the menu' => 'Accounts', 'queue' => 'Waiting for review', 'accounts' => 'Accounts', 'engagement' => 'Engagement', 'sync' => 'Sync' ),
		'on'  => array( 'from the menu' => 'Accounts', 'queue' => 'Waiting for review', 'accounts' => 'Accounts', 'engagement' => 'Engagement', 'sync' => 'Accounts' ),
	) );
ck( 'and Waiting for review while applications wait, as an address naming a tab the screen does not have shows',
	$sight_waiting,
	array( 'Waiting for review', 'Waiting for review' ) );
ck( 'once the site keeps the record nothing a tab draws leads to the Sync tab: the bar has no link to it, no form names it, no sync card is drawn; before, the bar links it from every tab and the tab itself draws its form and its card',
	$sight_leads,
	array(
		'off' => array_fill_keys( $sight_other, array( true, false, false ) ) + array( 'sync' => array( true, true, true ) ),
		'on'  => array_fill_keys( array_keys( $sight_asked ), array( false, false, false ) ),
	) );
ck( 'and a page drawn at another address names the Sync tab\'s address once before, in the bar, and nowhere after',
	$sight_named,
	array( 'off' => array_fill_keys( $sight_other, 1 ), 'on' => array_fill_keys( $sight_other, 0 ) ) );
ck( 'at the Sync tab\'s own address in site mode the page is the one a tab the screen does not have draws, byte for byte, the name in the address apart: the Accounts tab, its list among it',
	array( $sight_at_sync === str_replace( 'tab=nope', 'tab=sync', $sight_at_none ), has( $sight_at_none, 'tab=nope' ), has( $sight_at_sync, '<h2>Mentor accounts <span class="wpcpm-count">' ) ),
	array( true, true, true ) );
ck( 'and the way back to the Sync tab is the screen\'s own address then, as it is for any tab the screen does not have',
	$sight_urls,
	array( 'off' => $home . '&tab=sync', 'on' => $home ) );
delete_option( WPCPM_People_Switch::OPT_STEPS );

echo "\n=== The site keeps the record: the accounts a mentor list is read from ===\n";

// What this section changes, put back at its end.
$kept_site = array( $GLOBALS['users'], $GLOBALS['umeta'], $GLOBALS['opts'], $GLOBALS['reads'], $GLOBALS['queries'], WPCPM_Settings::$values );

// The views' one scan of the mentor records, stood in only when the real class is not loaded; each read is counted.
if ( ! class_exists( 'WPCPM_People_Views', false ) ) {
	class WPCPM_People_Views {
		public static function build_list() {
			$GLOBALS['site_reads'][] = 'build_list';
			return array( 'built' => 0, 'enrollments' => array(), 'mentors' => $GLOBALS['site_mentors'] );
		}
		public static function list_view() {
			$GLOBALS['site_reads'][] = 'list_view';
			return array( 'built' => 0, 'enrollments' => array(), 'mentors' => $GLOBALS['site_mentors'] );
		}
		public static function account_keys_for( $user_id ) { return array(); }
	}
}

/**
 * One mentor record's row, as the list view holds it.
 *
 * @param string $key   The key.
 * @param int    $user  The account, 0 for none.
 * @param string $state `active` or `inactive`.
 * @return array
 */
function mentor_list_row( $key, $user, $state ) {
	return array( 'key' => $key, 'post_id' => 1, 'user_id' => $user, 'name' => '', 'email' => '', 'state' => $state, 'country' => '', 'since' => '' );
}

/**
 * The real mentors dashboard's `all_mentors()`, which this suite stands in for: the file's own class, read from the
 * plugin and declared once under another name, so the answer is the product's.
 *
 * @return int[] The accounts' IDs, in the order given.
 */
function real_all_mentors() {
	if ( ! class_exists( 'WPCPM_Mentors_Dashboard_Real', false ) ) {
		$source = (string) file_get_contents( WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php' );
		$source = (string) preg_replace( '/^<\?php/', '', $source, 1 );
		eval( str_replace( 'class WPCPM_Mentors_Dashboard {', 'class WPCPM_Mentors_Dashboard_Real {', $source ) );
	}

	return array_map(
		static function ( $user ) {
			return $user->ID;
		},
		WPCPM_Mentors_Dashboard_Real::all_mentors()
	);
}

$GLOBALS['site_reads']   = array();
$GLOBALS['users']        = isset( $GLOBALS['users'][ $GLOBALS['uid'] ] ) ? array( $GLOBALS['uid'] => $GLOBALS['users'][ $GLOBALS['uid'] ] ) : array();
$GLOBALS['umeta']        = array();
$GLOBALS['site_mentors'] = array(
	'mntSITE0000000001' => mentor_list_row( 'mntSITE0000000001', 61, 'active' ),
	'mntSITE0000000002' => mentor_list_row( 'mntSITE0000000002', 62, 'inactive' ),
	'mntSITE0000000004' => mentor_list_row( 'mntSITE0000000004', 64, 'active' ),
	'mntSITE0000000005' => mentor_list_row( 'mntSITE0000000005', 0, 'active' ),
	'mntSITE0000000006' => mentor_list_row( 'mntSITE0000000006', 99, 'active' ),
);
// 61 and 62 hold records and the stamp, 63 holds the Mentor role and no record, 64 is an Administrator holding a record.
$GLOBALS['users'][61] = new WP_User( 61, 'Ana Site', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][62] = new WP_User( 62, 'Bo Site', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][63] = new WP_User( 63, 'Cal Site', array( WPCPM_Roles::ROLE_MENTOR ) );
$GLOBALS['users'][64] = new WP_User( 64, 'Dee Site', array( 'administrator' ) );
$GLOBALS['umeta'][61][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'recSTALE000000061';
$GLOBALS['umeta'][64][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'mntSITE0000000004';
$GLOBALS['umeta'][65][ WPCPM_Mentors_Sync::META_RECORD_ID ] = 'mntSITE0000000007';
$GLOBALS['users'][65] = new WP_User( 65, 'Eli Site', array( 'subscriber' ) );

WPCPM_Settings::$values = array();
ck( 'the setting off: the accounts with the Mentor role or a stamp, by display name, as before (61, 62, 63, 64, 65), and no record is read',
	array( real_all_mentors(), $GLOBALS['site_reads'] ),
	array( array( 61, 62, 63, 64, 65 ), array() ) );

WPCPM_Settings::$values = array( 'people_on_site' => true );
$GLOBALS['site_reads']  = array();
ck( 'in site mode the accounts are those of the live mentor records, active or not (61, 62, 64), and neither 63 who holds the role and no record, 65 who holds a stamp and no record, a record with no account, nor an account that is gone',
	real_all_mentors(),
	array( 61, 62, 64 ) );
ck( 'the mentor records are read once, and the accounts are primed with one cache_users(), for the accounts the records name',
	array( $GLOBALS['site_reads'], array_values( array_filter( $GLOBALS['reads'], static function ( $read ) { return 0 === strpos( $read, 'cache ' ); } ) ) ),
	array( array( 'build_list' ), array( 'cache 61,62,64,99' ) ) );
$GLOBALS['users'][64]->display_name = 'Abe Site';
$GLOBALS['users'][62]->display_name = 'Ana Site';
ck( 'by display name, then by ID: 64, then the two named alike by their IDs, 61 and 62', real_all_mentors(), array( 64, 61, 62 ) );
$GLOBALS['site_mentors'] = array();
ck( 'a site with no mentor record lists nobody, whoever holds the role', real_all_mentors(), array() );

$GLOBALS['users']       = $kept_site[0];
$GLOBALS['umeta']       = $kept_site[1];
$GLOBALS['opts']        = $kept_site[2];
$GLOBALS['reads']       = $kept_site[3];
$GLOBALS['queries']     = $kept_site[4];
WPCPM_Settings::$values = $kept_site[5];

echo "\n";
ck( 'and nothing asked a stand-in for anything it does not model', $GLOBALS['unmodeled'], array() );


// The shared parts' switch under the real constant (Task 18a): the Administrator Dashboard is on, every wp-admin tab
// off in this release. With no set_live() at all the Mentors screen's Accounts tab is its off drawing of this run,
// byte for byte, with no switch class and no part, and the screen leaves the surface it named. The list table numbers its select-all box
// from a counter that runs for the whole run, so that number alone is blanked on both sides.
$tab_blank = static function ( $html ) {
	return (string) preg_replace( '/cb-select-all-\d+/', 'cb-select-all-N', (string) $html );
};
WPCPM_UI::set_live( array() );
$tab_off = $tab_blank( html_of( page_for( screen() ) ) );
WPCPM_UI::set_live( null );
$tab_real = $tab_blank( html_of( page_for( screen() ) ) );
ck( 'under the real switch the Mentors screen\'s Accounts tab is its off drawing, byte for byte, with no switch class and no part', array(
	WPCPM_UI::live(),
	$tab_real === $tab_off,
	'' !== trim( (string) $tab_real ),
	preg_match( '/wpcpm-ui-/', (string) $tab_real ),
	WPCPM_UI::surface(),
), array( array( 'administrator', 'institution', 'report-cards' ), true, true, 0, '' ) );

printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
exit( $fails ? 1 : 0 );
