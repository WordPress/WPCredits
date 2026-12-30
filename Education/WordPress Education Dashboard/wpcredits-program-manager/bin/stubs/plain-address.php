<?php
/**
 * A site with plain addresses, for the suites of the Administrator Dashboard's views: there the dashboard's page is an
 * argument of its address (`?page_id=42`), which a form sent by GET drops unless it brings it.
 *
 * @package WPCredits_Program_Manager
 */

/** The dashboard's address of a view: as a plain address while `$GLOBALS['plain_address']` is set, otherwise the given one. */
function wpcpm_test_view_address( string $pretty, string $view ): string {
	return empty( $GLOBALS['plain_address'] ) ? $pretty : 'https://example.org/?page_id=42&wpcpm_view=' . $view;
}

/** What the search form of a page sends besides what the reader types: its hidden fields, name => value. */
function wpcpm_test_search_fields( string $html ): array {
	if ( 1 !== preg_match( '~<form method="get"[^>]* role="search">((?:<input type="hidden"[^>]*>)*)~', $html, $form ) ) {
		return array( 'no search form' => '' );
	}

	preg_match_all( '~name="([^"]*)" value="([^"]*)"~', $form[1], $fields );

	return array_combine( $fields[1], $fields[2] );
}

/** What one drawing gives while the site has plain addresses. */
function wpcpm_test_on_plain_addresses( callable $draw ) {
	$GLOBALS['plain_address'] = true;
	$drawn                    = $draw();
	unset( $GLOBALS['plain_address'] );

	return $drawn;
}
