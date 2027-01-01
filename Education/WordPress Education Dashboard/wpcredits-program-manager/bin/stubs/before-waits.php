<?php
/**
 * What 1.123.175 added to the pages where something waits, for the suites that hold a drawing to its bytes or read a
 * Decide area by its class.
 *
 * Loaded with `require_once __DIR__ . '/stubs/before-waits.php';` from a suite's header.
 *
 * @package WPCreditsProgramManager
 */

/**
 * A page without the two things 1.123.175 added to what waits: the orange notice round a decision, which goes back to a
 * plain Decide area with its heading alone, and the row of steps of an application. Everything else stays as drawn.
 */
function before_waits( string $html ): string {
	$html = (string) preg_replace( '#<ol class="wpcpm-ui-stages">.*?</ol>#s', '', $html );
	$html = (string) preg_replace( '#<div class="wpcpm-ui-decide__head">(<h\d class="wpcpm-ui-h">[^<]*</h\d>)?<span class="wpcpm-status[^"]*--amber[^"]*">.*?Needs you</span></div>#s', '$1', $html );

	return str_replace( 'wpcpm-ui-decide wpcpm-ui-decide--waits', 'wpcpm-ui-decide', $html );
}
