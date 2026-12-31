<?php
/**
 * Every Slack address the plugin links stands in its code once, so a channel that moves is changed in one place.
 *
 * - The two channels are constants of `WPCPM_Handbook_Assistant`, which `guides()` hands to each dashboard.
 * - The page of the WordPress community about its Slack is in `WPCPM_Help_Center_Content::join_slack()`, which answers
 *   how to join. The student's first-week checklist and the Start here page still write it out themselves: they are
 *   rebuilt with the onboarding of students, so the count allows them by name, once each.
 * - The five dashboards take the two lines about Slack from one list (`WPCPM_Resources::help()`), so none can have the
 *   channel without the way in. Each dashboard's own suite draws its menu and reads the lines there.
 *
 * Run: php bin/test-slack-addresses.php
 *
 * @package WPCreditsProgramManager
 */

$root = dirname( __DIR__ );
$run  = 0;
$bad  = 0;

function ck( $what, $got, $want ) {
	global $run, $bad;
	++$run;

	if ( $got === $want ) {
		echo "ok   $what\n";
		return;
	}

	++$bad;
	echo "FAIL $what\n  want: " . var_export( $want, true ) . "\n  got:  " . var_export( $got, true ) . "\n";
}

/** The plugin's code: what runs on a site, without the tests, the guides and the translations. */
function code_files( $root ) {
	$files = array_merge( glob( $root . '/*.php' ), array() );

	foreach ( array( 'includes', 'blocks', 'assets' ) as $folder ) {
		$tree = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $folder, FilesystemIterator::SKIP_DOTS ) );

		foreach ( $tree as $file ) {
			if ( in_array( $file->getExtension(), array( 'php', 'js', 'json', 'css' ), true ) ) {
				$files[] = $file->getPathname();
			}
		}
	}

	sort( $files );

	return $files;
}

$channels = array();
$joining  = array();
$files    = code_files( $root );

foreach ( $files as $file ) {
	$code = (string) file_get_contents( $file );
	$name = substr( $file, strlen( $root ) + 1 );

	if ( preg_match_all( '~wordpress\.slack\.com[^\s\'"<)]*~i', $code, $found ) ) {
		foreach ( $found[0] as $address ) {
			$channels[ $address ][] = $name;
		}
	}

	$times = substr_count( $code, 'make.wordpress.org/chat' );

	if ( $times > 0 ) {
		$joining[ $name ] = $times;
	}
}

ksort( $channels );
ksort( $joining );

ck( 'the plugin\'s code was read', count( $files ) > 200, true );
ck( 'each Slack channel\'s address is written once, with the guides', $channels, array(
	'wordpress.slack.com/archives/C0959D2M3T8' => array( 'includes/tools/class-wpcpm-handbook-assistant.php' ),
	'wordpress.slack.com/archives/C09KYQLS7F1' => array( 'includes/tools/class-wpcpm-handbook-assistant.php' ),
) );
ck( 'the community\'s page about Slack is written once, beside the two pages that wait for the onboarding of students', $joining, array(
	'includes/help-center/class-wpcpm-help-center-content.php' => 1,
	'includes/modules/class-wpcpm-start-pages.php'       => 1,
	'includes/modules/class-wpcpm-student-checklist.php' => 1,
) );

$drawn = array();

foreach ( array( 'students', 'mentors', 'institutions', 'administrators', 'sponsors' ) as $dashboard ) {
	$code                = (string) file_get_contents( $root . '/includes/modules/class-wpcpm-' . $dashboard . '-dashboard.php' );
	$drawn[ $dashboard ] = array( substr_count( $code, 'WPCPM_Resources::help(' ), preg_match_all( "~'slack' \);~", $code ) );
}

ck( 'every dashboard takes the two lines about Slack from the one list, and none draws the channel on its own', $drawn, array_fill_keys( array( 'students', 'mentors', 'institutions', 'administrators', 'sponsors' ), array( 1, 0 ) ) );

echo $bad ? "\n$bad FAILED ($run checks)\n" : "\nall $run checks passed\n";
exit( $bad ? 1 : 0 );
