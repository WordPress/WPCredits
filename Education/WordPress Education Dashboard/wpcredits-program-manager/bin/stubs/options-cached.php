<?php
/**
 * WordPress's option functions with its object cache: what the options table holds, what this request holds of it, and how
 * many times an option's text was turned into a value (`$GLOBALS['taken_apart']`, by name) or asked of the table
 * (`$GLOBALS['option_queries']`).
 *
 * As core 6.9 and 7.0 do it: an option loaded at the start is in `alloptions`, any other is kept under its own name after the
 * first read, and one that is not there is in `notoptions`. Every read unserializes the text again.
 */

$GLOBALS['table']          = array();
$GLOBALS['loaded']         = array();
$GLOBALS['cache']          = array();
$GLOBALS['filters']        = array();
$GLOBALS['taken_apart']    = array();
$GLOBALS['option_queries'] = 0;
$GLOBALS['site']           = 1;

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
	$found = isset( $GLOBALS['cache'][ $GLOBALS['site'] ][ $group ] ) && array_key_exists( $key, $GLOBALS['cache'][ $GLOBALS['site'] ][ $group ] );
	return $found ? $GLOBALS['cache'][ $GLOBALS['site'] ][ $group ][ $key ] : false;
}
function wp_cache_set( $key, $value, $group = '', $expire = 0 ) { $GLOBALS['cache'][ $GLOBALS['site'] ][ $group ][ $key ] = $value; return true; }
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['cache'][ $GLOBALS['site'] ][ $group ][ $key ] ); return true; }
function wp_cache_get_last_changed( $group ) { return $GLOBALS['last_changed'] ?? ''; }
function has_filter( $name ) { return ! empty( $GLOBALS['filters'][ $name ] ); }

function wp_load_alloptions() {
	$all = wp_cache_get( 'alloptions', 'options' );
	if ( ! is_array( $all ) ) {
		$all = array_intersect_key( $GLOBALS['table'][ $GLOBALS['site'] ] ?? array(), array_filter( $GLOBALS['loaded'] ) );
		++$GLOBALS['option_queries'];
		wp_cache_set( 'alloptions', $all, 'options' );
	}
	return $all;
}
function get_option( $name, $default = false ) {
	if ( has_filter( 'pre_option_' . $name ) ) {
		return ( $GLOBALS['filters'][ 'pre_option_' . $name ] )();
	}
	$all = wp_load_alloptions();
	if ( isset( $all[ $name ] ) ) {
		$text = $all[ $name ];
	} else {
		$text = wp_cache_get( $name, 'options' );
		if ( false === $text ) {
			$missing = wp_cache_get( 'notoptions', 'options' );
			$missing = is_array( $missing ) ? $missing : array();
			if ( isset( $missing[ $name ] ) ) {
				return $default;
			}
			++$GLOBALS['option_queries'];
			if ( ! isset( $GLOBALS['table'][ $GLOBALS['site'] ][ $name ] ) ) {
				wp_cache_set( 'notoptions', $missing + array( $name => true ), 'options' );
				return $default;
			}
			$text = $GLOBALS['table'][ $GLOBALS['site'] ][ $name ];
			wp_cache_set( $name, $text, 'options' );
		}
	}
	$GLOBALS['taken_apart'][ $name ] = ( $GLOBALS['taken_apart'][ $name ] ?? 0 ) + 1;
	return maybe_unserialize( $text );
}
/** One query for all the options WordPress holds nothing about, as core does it. */
function wp_prime_option_caches( $names ) {
	$all     = wp_load_alloptions();
	$missing = wp_cache_get( 'notoptions', 'options' );
	$missing = is_array( $missing ) ? $missing : array();
	$wanted  = array_filter( $names, static function ( $name ) use ( $all, $missing ) { return ! isset( $all[ $name ] ) && ! isset( $missing[ $name ] ) && false === wp_cache_get( $name, 'options' ); } );
	if ( array() === $wanted ) {
		return;
	}
	++$GLOBALS['option_queries'];
	foreach ( $wanted as $name ) {
		if ( isset( $GLOBALS['table'][ $GLOBALS['site'] ][ $name ] ) ) {
			wp_cache_set( $name, $GLOBALS['table'][ $GLOBALS['site'] ][ $name ], 'options' );
		} else {
			$missing[ $name ] = true;
		}
	}
	wp_cache_set( 'notoptions', $missing, 'options' );
}
function update_option( $name, $value, $autoload = null ) {
	$text    = maybe_serialize( $value );
	$missing = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
		unset( $missing[ $name ] );
		wp_cache_set( 'notoptions', $missing, 'options' );
	}
	$GLOBALS['table'][ $GLOBALS['site'] ][ $name ] = (string) $text;
	$all = wp_load_alloptions();
	if ( ! empty( $GLOBALS['loaded'][ $name ] ) ) {
		$all[ $name ] = $text;
		wp_cache_set( 'alloptions', $all, 'options' );
	} else {
		wp_cache_set( $name, $text, 'options' );
	}
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	return isset( $GLOBALS['table'][ $GLOBALS['site'] ][ $name ] ) ? false : update_option( $name, $value, $autoload );
}
function delete_option( $name ) {
	unset( $GLOBALS['table'][ $GLOBALS['site'] ][ $name ] );
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$missing = wp_cache_get( 'notoptions', 'options' );
	wp_cache_set( 'notoptions', ( is_array( $missing ) ? $missing : array() ) + array( $name => true ), 'options' );
	return true;
}
function is_serialized( $text ) { return is_string( $text ) && 1 === preg_match( '/^(?:[aOs]:\d+:|[bid]:|N;)/', $text ); }
function maybe_unserialize( $text ) { return is_serialized( $text ) ? unserialize( $text ) : $text; }
function maybe_serialize( $value ) { return is_array( $value ) || is_object( $value ) ? serialize( $value ) : $value; }

/** How many times an option was taken apart while a check ran. */
function taken_apart_by( $name, callable $check ) {
	$before = $GLOBALS['taken_apart'][ $name ] ?? 0;
	$check();
	return ( $GLOBALS['taken_apart'][ $name ] ?? 0 ) - $before;
}
