<?php
/**
 * What a sync publishes when WordPress.org cannot be read. Run: php tests/run-tests.php
 *
 * No WordPress and no network: the few functions the sync calls are stubbed here.
 *
 * @package Student_Impact
 */

// phpcs:disable -- stubs standing in for WordPress.
define( 'ABSPATH', __DIR__ . '/' );
define( 'SI_VERSION', 'test' );
foreach ( array( 'SI_OPT_DATA', 'SI_OPT_TOTALS', 'SI_OPT_STATE', 'SI_OPT_LASTSYNC', 'SI_OPT_LASTERR', 'SI_OPT_PROFILES', 'SI_CRON_RUN' ) as $name ) {
	define( $name, strtolower( $name ) );
}

$GLOBALS['options'] = array();
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function si_get_settings() {
	return array( 'airtable_pat' => 'x', 'base_id' => 'b', 'students_table' => 'students', 'reports_table' => 'reports', 'teams_table' => 'teams', 'status_value' => 'Graduate', 'count' => 5 );
}
function wp_next_scheduled() { return false; }
function wp_schedule_single_event() {}
function home_url() { return 'https://example.test'; }
function is_wp_error( $thing ) { return null === $thing; }
function wp_remote_retrieve_response_code( $response ) { return $response['code']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }

/** Airtable answers with one graduate; the profile answers with whatever the test set, null for a timeout. */
function wp_remote_get( $url ) {
	if ( false !== strpos( $url, 'profiles.wordpress.org' ) ) {
		return $GLOBALS['profile'];
	}
	$records = array();
	if ( false !== strpos( $url, '/students?' ) ) {
		$records[] = json_decode( '{"fields":{"Full Name":"Ada","Email":"ada@example.test"}}', true );
	}
	if ( false !== strpos( $url, '/reports?' ) ) {
		$records[] = json_decode( '{"fields":{"Email":"ada@example.test","WordPress Profile":"@ada","Hours":10}}', true );
	}
	return array( 'code' => 200, 'body' => json_encode( array( 'records' => $records ) ) );
}
// phpcs:enable

require __DIR__ . '/../includes/class-si-sync.php';

// phpcs:disable WordPress.Security.EscapeOutput -- command line output.
$failed = 0;

/**
 * Run a whole sync with the profile answering as given, then check what was published.
 *
 * @param array|null $profile       The profile response, null for a timeout.
 * @param int        $contributions Contributions expected in the showcase and the totals.
 * @param string     $label         What is being checked.
 */
function si_check( $profile, $contributions, $label ) {
	global $failed;
	$GLOBALS['profile'] = $profile;
	SI_Sync::start();
	SI_Sync::run_step();
	$got = array( get_option( SI_OPT_DATA )[0]['contributions'], get_option( SI_OPT_TOTALS )['contributions'] );
	if ( array( $contributions, $contributions ) !== $got ) {
		++$failed;
		echo "FAIL  $label (got " . implode( ', ', $got ) . ")\n";
	} else {
		echo "ok    $label\n";
	}
}

$profile_page = array(
	'code' => 200,
	'body' => '<p>Last 12 months</p><span>74</span><span>contributions</span> high 32 medium 40 score 90',
);

si_check( $profile_page, 74, 'a profile that loads is published' );
si_check( null, 74, 'a timeout keeps the last figures' );
si_check(
	array(
		'code' => 503,
		'body' => '',
	),
	74,
	'a server error keeps the last figures'
);
si_check(
	array(
		'code' => 404,
		'body' => '',
	),
	0,
	'a profile that is gone drops to zero'
);
si_check( null, 0, 'figures from before it went are not brought back' );

exit( $failed > 0 ? 1 : 0 );
