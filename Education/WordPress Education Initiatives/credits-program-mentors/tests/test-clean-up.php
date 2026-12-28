<?php
/**
 * The one-time clean-up after an update, and what a settings save stores.
 *
 * @package CreditsProgramMentors
 */

// Load the plugin classes under test.
require_once __DIR__ . '/../includes/class-credprme-settings.php';

$GLOBALS['credprme_actions'] = array();
$clean_up_settings           = new CREDPRME_Settings();

t_ok(
	in_array( array( $clean_up_settings, 'remove_old_data' ), isset( $GLOBALS['credprme_actions']['init'] ) ? $GLOBALS['credprme_actions']['init'] : array(), true ),
	'The clean-up runs on init'
);
t_ok( ! isset( $GLOBALS['credprme_actions']['admin_post_credprme_refresh_data'] ), 'The Refresh data action is gone' );

/**
 * Run the clean-up on one stored value and say what it wrote and printed.
 *
 * @param CREDPRME_Settings $settings Settings.
 * @param mixed             $stored   The stored option, or null for none.
 * @return array{writes: string[], queries: string[], printed: string}
 */
function credprme_test_clean_up( CREDPRME_Settings $settings, $stored ) {
	unset( $GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] );
	if ( null !== $stored ) {
		$GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] = $stored;
	}
	$GLOBALS['credprme_writes'] = array();
	$GLOBALS['wpdb']->queries   = array();

	ob_start();
	$settings->remove_old_data();
	return array(
		'writes'  => $GLOBALS['credprme_writes'],
		'queries' => $GLOBALS['wpdb']->queries,
		'printed' => ob_get_clean(),
	);
}

/*
 * 1. Settings of an earlier version lose the old keys, the token's first of all.
 */
$GLOBALS['credprme_options']['credprme_cache_salt'] = '1-example';

$old = array(
	'api_token' => 'example-not-a-token',
	'source'    => 'site',
	'base_id'   => 'appExample',
	'table_id'  => 'tblExample',
	'view_id'   => 'viwExample',
	'cache_ttl' => 3600,
	'show_map'  => false,
);
$run = credprme_test_clean_up( $clean_up_settings, $old );

t_eq( get_option( CREDPRME_Settings::OPTION_KEY ), array( 'show_map' => false ), 'Only the Country map setting is left, as it was' );
t_ok( false === get_option( 'credprme_cache_salt' ), 'The old cache key is deleted' );
t_eq( $run['printed'], '', 'The clean-up prints nothing' );
t_eq( count( $run['queries'] ), 4, 'The cached records and failures are deleted, each with its expiry' );
t_ok( false === strpos( implode( ' ', $run['queries'] ), 'example-not-a-token' ), 'No query holds the token' );

/*
 * 2. Once: a second run finds nothing and writes nothing.
 */
$run = credprme_test_clean_up( $clean_up_settings, get_option( CREDPRME_Settings::OPTION_KEY ) );
t_eq( $run['writes'], array(), 'A second run writes nothing' );
t_eq( $run['queries'], array(), 'A second run asks the database nothing' );

/*
 * 3. An empty token counts too, and a map setting that was never saved stays unsaved.
 */
credprme_test_clean_up( $clean_up_settings, array( 'api_token' => '' ) );
t_eq( get_option( CREDPRME_Settings::OPTION_KEY ), array(), 'The key of an empty token goes as well' );
$settings_now = CREDPRME_Settings::get();
t_eq( $settings_now, array( 'show_map' => true ), 'A map setting never saved keeps its default' );

/*
 * 4. Nothing stored, or something that is not settings: nothing to do.
 */
foreach ( array( null, 'broken' ) as $stored ) {
	$run = credprme_test_clean_up( $clean_up_settings, $stored );
	t_eq( $run['writes'], array(), 'Without stored settings the clean-up writes nothing' );
}

/*
 * 5. A settings screen opened before the update and saved after it stores no old key.
 */
t_eq( $clean_up_settings->sanitize( $old + array( 'forget_token' => '1' ) ), array( 'show_map' => false ), 'A save stores the Country map setting only' );
t_eq( $clean_up_settings->sanitize( array( 'show_map' => '1' ) ), array( 'show_map' => true ), 'A save keeps the map on' );
t_eq( $clean_up_settings->sanitize( null ), array( 'show_map' => false ), 'A save with every box off stores the map off' );

unset( $GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] );
