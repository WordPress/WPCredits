<?php
/**
 * Registered screens, handlers, scheduled jobs and commands in site mode.
 *
 * Each entry runs with the old base held open (`WPCPM_Airtable::by_hand()`), so the recording transport sees any
 * caller that still asks it for something. The screens, the scheduled jobs, the public pages and the commands then
 * run once more as the site runs them, with the base closed and no token or base ID saved ("no connection"): none
 * sends anything, and none says that a connection is missing. Last come the commands that read the base although it
 * is closed ("by hand").
 *
 * Run: php bin/test-people-site-mode.php; --list lists the named entries; --only isolates one.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
require __DIR__ . '/stubs/people-site-mode.php';
require_once __DIR__ . '/stubs/read-pipes.php';

function site_callback_name( $callback ) {
	if ( $callback instanceof Closure ) {
		$reflection = new ReflectionFunction( $callback );
		return 'closure ' . basename( $reflection->getFileName() ) . ':' . $reflection->getStartLine();
	}
	return is_array( $callback ) ? ( is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0] ) . '::' . $callback[1] : $callback;
}
function site_reflection( $callback ) {
	if ( is_array( $callback ) ) {
		$method = new ReflectionMethod( $callback[0], $callback[1] );
		if ( PHP_VERSION_ID < 80100 ) { $method->setAccessible( true ); }
		return $method;
	}
	return new ReflectionFunction( $callback );
}
function site_arguments( $callback ) {
	$args = array();
	foreach ( site_reflection( $callback )->getParameters() as $parameter ) {
		if ( $parameter->isOptional() ) {
			break;
		}
		$type = $parameter->getType();
		$args[] = in_array( $parameter->name, array( 'attributes', 'atts', 'attrs' ), true ) ? array() : ( $type && 'array' === (string) $type ? array() : ( $type && 'WP_User' === (string) $type ? get_userdata( 1 ) : ( $type && 'WP_Post' === (string) $type ? new WP_Post() : ( $type && 'WP_REST_Request' === (string) $type ? new WP_REST_Request() : 0 ) ) ) );
	}
	return $args;
}

// Read every scheduling constant, including private retry hooks and hooks not booked on this request.
$scheduled = array_keys( $GLOBALS['cron'] );
foreach ( get_declared_classes() as $class ) {
	if ( 0 !== strpos( $class, 'WPCPM_' ) ) {
		continue;
	}
	foreach ( ( new ReflectionClass( $class ) )->getConstants() as $key => $value ) {
		if ( preg_match( '/CRON|HOOK|PURGE|RETRY|CATCHUP/', $key ) && is_string( $value ) && 0 === strpos( $value, 'wpcpm_' ) ) {
			$scheduled[] = $value;
		}
	}
}
$schedule_sites = site_schedule_sites();
$discovery_errors = array();
foreach ( $schedule_sites as $site ) {
	$expression = $site['hook'];
	$resolved_hooks = array();
	if ( preg_match( '/^(self|static|WPCPM_\w+)::(\w+)$/', $expression, $parts ) ) {
		$class = in_array( $parts[1], array( 'self', 'static' ), true ) ? $site['owner'] : $parts[1];
		$constants = ( new ReflectionClass( $class ) )->getConstants();
		$resolved_hooks[] = $constants[ $parts[2] ];
	} elseif ( preg_match( '/^[\'"]([^\'"]+)[\'"]$/', $expression, $parts ) ) {
		$resolved_hooks[] = $parts[1];
	} elseif ( '$hook' === $expression ) {
		// The scheduling loop books its class's CRON constants.
		foreach ( ( new ReflectionClass( $site['owner'] ) )->getConstants() as $key => $value ) {
			if ( 0 === strpos( $key, 'CRON_' ) && is_string( $value ) ) { $resolved_hooks[] = $value; }
		}
	}
	if ( ! $resolved_hooks ) { $discovery_errors[] = $site['file'] . ':' . $site['line'] . ' unresolved schedule ' . $expression; }
	foreach ( $resolved_hooks as $hook ) {
		$scheduled[] = $hook;
		if ( empty( $GLOBALS['hooks'][ $hook ] ) ) { $discovery_errors[] = $site['file'] . ':' . $site['line'] . ' unregistered scheduled hook ' . $hook; }
	}
}
if ( '--discovery' === ( $argv[1] ?? '' ) ) {
	echo json_encode( array( 'schedules' => $schedule_sites, 'errors' => $discovery_errors ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
	exit( $discovery_errors ? 1 : 0 );
}
if ( $discovery_errors ) {
	foreach ( $discovery_errors as $error ) { fwrite( STDERR, 'FAIL discovery ' . $error . "\n" ); }
	exit( 1 );
}
$entries = array();
foreach ( $GLOBALS['site_screens'] as $slug => $callback ) {
	$entries[ 'screen ' . $slug . ' ' . site_callback_name( $callback ) ] = array( $callback, array() );
	if ( is_array( $callback ) ) {
		$class = is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0];
		$reflection = new ReflectionClass( $class );
		$tabs = $reflection->hasConstant( 'TABS' ) ? $reflection->getConstant( 'TABS' ) : array();
		// The Emails screen draws the dashboard's pages, each at an argument of its own (the worker sets it).
		if ( 'WPCPM_Emails' === $class ) { $tabs = array( WPCPM_Emails_View::PAGE_LOG => '', WPCPM_Emails_View::PAGE_FOOTER => '' ); }
		foreach ( is_array( $tabs ) ? array_keys( $tabs ) : array() as $tab ) {
			$entries[ 'screen ' . $slug . '/' . $tab . ' ' . site_callback_name( $callback ) ] = array( $callback, array() );
		}
	}
}
foreach ( $GLOBALS['hooks'] as $hook => $callbacks ) {
	foreach ( $callbacks as $callback ) {
		if ( 0 === strpos( $hook, 'block:' ) ) {
			$callback = $callback['render_callback'] ?? null;
		}
		if ( ! is_callable( $callback ) ) {
			continue;
		}
		if ( 0 === strpos( $hook, 'admin_post_' ) || 0 === strpos( $hook, 'wp_ajax_' ) || in_array( $hook, $scheduled, true ) || 0 === strpos( $hook, 'shortcode:' ) || 0 === strpos( $hook, 'block:' ) || false !== strpos( site_callback_name( $callback ), '::handle_' ) ) {
			$entries[ $hook . ' ' . site_callback_name( $callback ) ] = array( $callback, site_arguments( $callback ) );
		}
	}
}
foreach ( $GLOBALS['site_routes'] ?? array() as $route => $callback ) {
	$entries[ 'rest ' . $route . ' ' . site_callback_name( $callback ) ] = array( $callback, array( new WP_REST_Request() ) );
}
foreach ( WP_CLI::$commands as $prefix => $class ) {
	foreach ( ( new ReflectionClass( $class ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		$entries[ 'command ' . $prefix . ' ' . $method->name . ' ' . $class . '::' . $method->name ] = array( array( new $class(), $method->name ), array( array(), array() ) );
	}
}
// Include public handler methods that are delegated to by a registered callback.
foreach ( get_declared_classes() as $class ) {
	if ( 0 !== strpos( $class, 'WPCPM_' ) ) { continue; }
	$reflection = new ReflectionClass( $class );
	if ( $reflection->isAbstract() ) { continue; }
	foreach ( $reflection->getMethods( ReflectionMethod::IS_PUBLIC ) as $method ) {
		if ( $method->getDeclaringClass()->name !== $class || false !== strpos( basename( $method->getFileName() ), 'trait-' ) || ! preg_match( '/^(?:handle_|ajax_|rest_)/', $method->name ) ) { continue; }
		$callback_name = $class . '::' . $method->name;
		$known = false;
		foreach ( array_keys( $entries ) as $entry_name ) {
			if ( substr( $entry_name, -strlen( $callback_name ) ) === $callback_name ) { $known = true; break; }
		}
		if ( $known ) { continue; }
		$callback = array( $method->isStatic() ? $class : $reflection->newInstance(), $method->name );
		$entries[ 'handler ' . $callback_name ] = array( $callback, site_arguments( $callback ) );
	}
}
foreach ( WPCPM_Settings_Screen::settings_tabs() as $tab => $label ) {
	$entries[ 'screen settings/' . $tab . ' WPCPM_Settings_Screen::render_settings' ] = array( array( new WPCPM_Settings_Screen(), 'render_settings' ), array() );
}
foreach ( array( 'escaped', 'empty' ) as $case ) {
	$entries[ 'screen connection/' . $case . ' WPCPM_Settings_Screen::render_settings' ] = array( array( new WPCPM_Settings_Screen(), 'render_settings' ), array() );
}
foreach ( array( '00', '01', '10' ) as $flags ) {
	$entries[ 'connection flags=' . $flags . ' WPCPM_Settings_Screen::render_settings' ] = array( array( new WPCPM_Settings_Screen(), 'render_settings' ), array() );
}
foreach ( array_keys( $entries ) as $entry_name ) {
	$hook = strtok( $entry_name, ' ' );
	if ( in_array( $hook, array( 'screen', 'rest', 'command' ), true ) || in_array( $hook, $scheduled, true ) || 0 === strpos( $hook, 'shortcode:' ) || 0 === strpos( $hook, 'block:' ) ) {
		$entries[ 'no connection: ' . $entry_name ] = $entries[ $entry_name ];
	}
}
foreach ( array( 'people_import --archive=-' => array( array(), array( 'archive' => '-' ) ), 'people_import --comments-only --yes' => array( array(), array( 'comments-only' => true, 'yes' => true ) ), 'mentor_airtable_row MAPP-2026-0503' => array( array( 'MAPP-2026-0503' ), array() ) ) as $typed => $arguments ) {
	$entries[ 'by hand: ' . $typed ] = array( array( new WPCPM_CLI(), strtok( $typed, ' ' ) ), $arguments );
}
ksort( $entries );
if ( '--manifest' === ( $argv[1] ?? '' ) ) {
	$manifest = array();
	foreach ( $entries as $entry_name => $entry ) {
		$method = site_reflection( $entry[0] );
		$manifest[ $entry_name ] = array( 'file' => substr( $method->getFileName(), strlen( WPCPM_PLUGIN_DIR ) ), 'start' => $method->getStartLine(), 'end' => $method->getEndLine(), 'method' => $method->name );
	}
	echo json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
	exit( 0 );
}
if ( in_array( '--list', $argv, true ) ) {
	echo implode( "\n", array_keys( $entries ) ) . "\n";
	exit( 0 );
}
if ( '--worker' !== ( $argv[1] ?? '' ) ) {
	$names = array_keys( $entries );
	if ( '--only' === ( $argv[1] ?? '' ) ) {
		$names = array( $argv[2] ?? '' );
	}
	$fails = 0;
	foreach ( $names as $name ) {
		if ( ! isset( $entries[ $name ] ) ) {
			echo 'FAIL unknown entry ' . $name . "\n";
			++$fails;
			continue;
		}
		$pipes = array();
		$process = proc_open( array( PHP_BINARY, __FILE__, '--worker', $name ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		fclose( $pipes[0] );
		// Both streams are read as they come (bin/stubs/read-pipes.php): read one to its end first, and a
		// process that fills the other pipe waits for ever.
		list( $output, $errors ) = wpcpm_test_read_pipes( $pipes[1], $pipes[2] );
		$status = proc_close( $process );
		$result = json_decode( $output, true );
		// The three pins: the Connection tab with a switch off is the page it was. The pin with the students' and
		// mentors' record on the site differs from the other two in one sentence, where the Student Duplicate Finder
		// keeps its settings, which is not there then (bin/test-settings.php holds its words).
		if ( is_array( $result ) && 0 === strpos( $name, 'connection flags=' ) ) {
			$pins = json_decode( file_get_contents( __DIR__ . '/fixtures/people-connection.json' ), true );
			if ( ( $pins[ $name ] ?? null ) !== array( 'html_hash' => $result['html_hash'], 'http' => $result['http'] ) ) { $result['error'] = 'Connection output or requests changed with a switch off'; }
		}
		$ok = 0 === $status && is_array( $result ) && empty( $result['error'] ) && isset( $result['reached'] ) && $result['reached'];
		if ( ! $ok ) {
			++$fails;
		}
		echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . ' ' . ( $result['error'] ?? ( $output . $errors ) ) . ( $ok ? '[' . $result['end'] . ']' : '' ) . "\n";
	}
	echo count( $names ) . ' entries, ' . $fails . " failures.\n";
	exit( $fails ? 1 : 0 );
}

$name = $argv[2] ?? '';
$GLOBALS['site_entry'] = $name;
$result = array( 'reached' => false, 'error' => '', 'end' => 'returned' );
$level = ob_get_level();
ob_start();
register_shutdown_function( static function () use ( &$result, $level ) {
	$html = '';
	while ( ob_get_level() > $level ) {
		$html = ob_get_clean() . $html;
	}
	$fatal = error_get_last();
	if ( $fatal && in_array( $fatal['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR ), true ) ) {
		$result['error'] = $fatal['message'];
	}
	$result['requests'] = $GLOBALS['site_requests'];
	$by_hand = 0 === strpos( $GLOBALS['site_entry'], 'by hand: ' );
	if ( $by_hand && ( array() === $GLOBALS['site_requests'] || ! WPCPM_Airtable::is_closed() ) ) {
		$result['error'] = $result['error'] ?: 'A command run by hand did not reach the old base, or left it open: ' . $result['end'];
	}
	$unconnected = 0 === strpos( $GLOBALS['site_entry'], 'no connection: ' );
	if ( $unconnected ) {
		$errors = array( get_option( WPCPM_Institutions_Sync::OPT_ERROR, '' ), get_option( WPCPM_Students_Sync::OPT_ERROR, '' ), get_option( WPCPM_Mentors_Sync::OPT_ERROR, '' ) );
		$said   = strtolower( html_entity_decode( $html, ENT_QUOTES ) . ' ' . $result['end'] . ' ' . implode( ' ', array_filter( $errors, 'is_string' ) ) );
		foreach ( array( 'not connected', 'connection is not set up', 'add a personal access token', 'add an airtable personal access token', 'no personal access token is set', 'no base id is set' ) as $words ) {
			if ( false !== strpos( $said, $words ) ) {
				$result['error'] = $result['error'] ?: 'Says a connection is missing: ' . $words;
			}
		}
	}
	if ( ! $by_hand && empty( $GLOBALS['connection_pin'] ) && array() !== $GLOBALS['site_requests'] ) {
		$result['error'] = $result['error'] ?: 'Unexpected client request: ' . json_encode( $GLOBALS['site_requests'] );
	}
	if ( false !== strpos( $GLOBALS['site_entry'], 'WPCPM_Student_Report_Form::handle_save' ) && 'fixture-student' !== ( WPCPM_Enrollments::get( 501 )['answers']['Slack Name'] ?? '' ) ) {
		$result['error'] = $result['error'] ?: 'The student report was not saved on the enrollment';
	}
	if ( false !== strpos( $GLOBALS['site_entry'], 'WPCPM_Student_Feedback::handle_save' ) && empty( WPCPM_Enrollments::get( 501 )['feedback']['f1']['answers'] ) ) {
		$result['error'] = $result['error'] ?: 'The feedback was not saved on the enrollment';
	}
	// The settings' own address opens the first page of the program's cards, Public forms, once the site keeps both records, when the bar no longer
	// lists Connection: none of the old connection's values is on that page, as text or as a field. The Connection
	// tab's own address still shows each as plain text, which the three entries below it hold.
	if ( 'screen wpcpm-settings WPCPM_Settings_Screen::render_settings' === $GLOBALS['site_entry'] ) {
		if ( false === strpos( $html, 'name="' . WPCPM_Settings_Screen::SETTINGS_TAB_FIELD . '" value="public-forms"' ) || false !== strpos( $html, '<span id="wpcpm-base_id">' ) || preg_match( '/<(?:input|select|textarea)\b[^>]*name=["\']base_id["\']/', $html ) ) {
			$result['error'] = $result['error'] ?: 'The settings\' own address did not open the program\'s cards, or drew a connection value';
		}
	}
	if ( in_array( $GLOBALS['site_entry'], array( 'screen settings/connection WPCPM_Settings_Screen::render_settings', 'screen connection/escaped WPCPM_Settings_Screen::render_settings', 'screen connection/empty WPCPM_Settings_Screen::render_settings' ), true ) ) {
		$settings = WPCPM_Settings::get();
		foreach ( array( 'base_id', 'mentors_table', 'reports_table', 'students_table', 'institutions_table', 'institutions_name_field', 'teams_table', 'teams_name_field', 'tutors_table', 'feedback_table', 'countries_table', 'countries_name_field' ) as $key ) {
			if ( false === strpos( $html, '<span id="wpcpm-' . $key . '">' . esc_html( $settings[ $key ] ) . '</span>' ) || preg_match( '/<(?:input|select|textarea)\b[^>]*name=["\']' . $key . '["\']/', $html ) ) {
				$result['error'] = $result['error'] ?: 'Saved connection value is not plain text: ' . $key;
			}
		}
	}

	// Without what the Settings screen says of the whole site above its tabs, here that the dashboard has no page
	// (bin/test-settings.php holds it): the rest of the tab is what the pins hold.
	$result['html_hash'] = hash( 'sha256', preg_replace( '#<div class="notice notice-warning inline">.*?</div>#s', '', $html ) );
	if ( isset( $GLOBALS['posts'][501] ) ) { $result['student'] = WPCPM_Enrollments::get( 501 ); }
	$result['http'] = $GLOBALS['site_http'];
	echo json_encode( $result ) . "\n";
} );
try {
	if ( ! isset( $entries[ $name ] ) ) {
		throw new RuntimeException( 'Unknown entry' );
	}
	$_GET = $_POST = $_REQUEST = $_FILES = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=wpcpm-settings';
	if ( preg_match( '#screen [^ /]+/([\w-]+) #', $name, $match ) ) {
		$_GET['tab'] = $_REQUEST['tab'] = $match[1];
	}
	if ( preg_match( '#screen ' . WPCPM_Admin_Redirects::PAGE_EMAILS . '/([\w-]+) #', $name, $match ) ) {
		$_GET = $_REQUEST = array( WPCPM_Emails_View::ARG_SHOW => $match[1] );
	}
	if ( preg_match( '/connection flags=(\d)(\d)/', $name, $match ) ) {
		$GLOBALS['connection_pin'] = true;
		$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['people_on_site'] = (bool) (int) $match[1];
		$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ]['institutions_on_site'] = (bool) (int) $match[2];
	}
	if ( false !== strpos( $name, 'WPCPM_Student_Report_Form::handle_save' ) || false !== strpos( $name, 'WPCPM_Student_Feedback::handle_save' ) ) {
		site_student_fixture();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = array( 'student' => '2' );
		if ( false !== strpos( $name, 'WPCPM_Student_Report_Form::handle_save' ) ) {
			$_POST['report'] = array( WPCPM_Student_Report_Form::key( 'Slack Name' ) => 'fixture-student' );
			$_POST['_wpnonce'] = wp_create_nonce( WPCPM_Student_Report_Form::ACTION_SAVE . '_2' );
		} else {
			$_POST['form'] = 'f1';
			$forms = WPCPM_Student_Feedback::forms();
			$column = array_keys( $forms['f1']['fields'] )[0];
			$_POST['feedback'] = array( WPCPM_Student_Feedback::key( $column ) => '5' );
			$_POST['_wpcpm_feedback_f1'] = wp_create_nonce( WPCPM_Student_Feedback::ACTION_SAVE . '_2_f1' );
		}
		$_REQUEST = $_POST;
	}
	if ( false !== strpos( $name, 'WPCPM_Settings_Screen::handle_settings_save' ) ) {
		$_POST = array( WPCPM_Settings_Screen::SETTINGS_NONCE => wp_create_nonce( WPCPM_Settings_Screen::SETTINGS_NONCE ), WPCPM_Settings_Screen::SETTINGS_TAB_FIELD => 'connection' );
		$_REQUEST = $_POST;
	}
	if ( preg_match( '#^screen connection/(escaped|empty) #', $name, $match ) ) {
		$_GET['tab'] = 'connection';
		foreach ( array( 'base_id', 'mentors_table', 'reports_table', 'students_table', 'institutions_table', 'tutors_table', 'teams_table', 'feedback_table', 'countries_table', 'institutions_name_field', 'teams_name_field', 'countries_name_field' ) as $key ) {
			$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ][ $key ] = 'empty' === $match[1] ? '' : '<b>Saved & "value"</b>';
		}
	}
	WPCPM_Airtable::for_tests( null, static function () {}, static function () { return false; } );
	if ( 0 === strpos( $name, 'no connection: ' ) ) {
		foreach ( array( 'api_token', 'schema_token', 'base_id' ) as $key ) {
			$GLOBALS['opts'][ WPCPM_Settings::OPT_NAME ][ $key ] = '';
		}
	}
	if ( 0 === strpos( $name, 'by hand: ' ) ) {
		site_student_fixture();
		$GLOBALS['pmeta'][501][ WPCPM_Enrollments::META_AIRTABLE ] = array( 'students:recSTU00000000001' );
		$application              = new WP_Post();
		$application->ID          = 502;
		$application->post_type   = WPCPM_Mentor_Application::POST_TYPE;
		$application->post_status = 'private';
		$application->post_title  = 'MAPP-2026-0503';
		$GLOBALS['posts'][502]    = $application;
		$GLOBALS['pmeta'][502][ WPCPM_Mentor_Application::META_REFERENCE ] = array( 'MAPP-2026-0503' );
	}
	$result['reached'] = true;
	$run               = static function () use ( $entries, $name ) {
		call_user_func_array( $entries[ $name ][0], $entries[ $name ][1] );
	};
	if ( preg_match( '/^(?:no connection|by hand): /', $name ) ) {
		$run();
	} else {
		WPCPM_Airtable::by_hand( $run );
	}
} catch ( WPCPM_Site_Request $sent ) {
	// The transport recorded the request and stopped the entry there, which is all a command run by hand is here for.
	$result['end'] = 'sent';
	if ( 0 !== strpos( $name, 'by hand: ' ) ) {
		$result['error'] = $sent->getMessage();
	}
} catch ( WPCPM_Test_Stop $stop ) {
	$result['end'] = $stop->getMessage();
} catch ( Throwable $error ) {
	$result['error'] = $error->getMessage() . ' ' . str_replace( WPCPM_PLUGIN_DIR, '', $error->getFile() ) . ':' . $error->getLine();
}
