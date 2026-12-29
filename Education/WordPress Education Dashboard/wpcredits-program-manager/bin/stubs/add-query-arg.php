<?php
/**
 * WordPress's add_query_arg(), for the suites whose addresses carry words a person typed or a record holds.
 *
 * It does what core's does with a value: what the address already holds is read and encoded again, and what is added is
 * put in as it is given, never encoded. A stand-in that encoded the added value hid a real fault: a country named
 * "A & B" cut in two by the next argument added after it. The caller encodes (`WPCPM_List_State::address()`).
 *
 * Loaded with `require_once __DIR__ . '/stubs/add-query-arg.php';`.
 */
function add_query_arg( ...$args ) {
	$new = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$uri = (string) ( is_array( $args[0] ) ? $args[1] : $args[2] );

	$frag = (string) strstr( $uri, '#' );
	$uri  = '' !== $frag ? substr( $uri, 0, -strlen( $frag ) ) : $uri;

	list( $base, $query ) = array_pad( explode( '?', $uri, 2 ), 2, '' );

	parse_str( $query, $have );
	$have = array_map( 'urlencode', $have );

	foreach ( $new as $name => $value ) {
		$have[ $name ] = $value;
	}

	$pairs = array();

	foreach ( $have as $name => $value ) {
		if ( false !== $value && null !== $value ) {
			$pairs[] = $name . ( '' === (string) $value ? '' : '=' . $value );
		}
	}

	return $base . ( $pairs ? '?' . implode( '&', $pairs ) : '' ) . $frag;
}
