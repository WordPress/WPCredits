<?php
/**
 * What the suites of a list with boxes read of a drawing (`WPCPM_Bulk_Screen`): its rows, its bar, its page to check, its
 * messages, and the fields a press would post. Loaded after bin/stubs/talks-world.php.
 *
 * @package WPCreditsProgramManager
 */

/** The table's rows: the words of each cell, the box's label left out. */
function rows_in( $html ) {
	$out  = array();
	$body = (string) strstr( (string) strstr( $html . '</table>', '</table>', true ), '<tbody' );
	preg_match_all( '#<tr[^>]*>(.*?)</tr>#s', $body, $m );
	foreach ( $m[1] as $row ) {
		preg_match_all( '#<t[hd][^>]*>(.*?)</t[hd]>#s', $row, $cells );
		$out[] = array_map( static function ( $c ) { return plain( preg_replace( '#<label class="wpcpm-ui-pick">.*?</label>#s', '', $c ) ); }, $cells[1] );
	}
	return $out;
}
/** The headings: a sorting one is printed twice, its link and the plain word a narrow screen keeps, so half of it is read. */
function heads_in( $html ) {
	preg_match_all( '#<th scope="col"[^>]*>(.*?)</th>#s', $html, $m );
	return array_map( static function ( $head ) { $words = plain( $head ); $half = trim( substr( $words, 0, (int) ( strlen( $words ) / 2 ) ) ); return $half . ' ' . $half === $words ? $half : $words; }, $m[1] );
}
/** The headings that sort. */
function sorts_in( $html ) {
	preg_match_all( '#<th scope="col"[^>]*>(.*?)</th>#s', $html, $m );
	return array_values( array_filter( array_map( static function ( $head ) { return preg_match( '#<a [^>]*>(.*?)</a>#s', $head, $a ) ? plain( $a[1] ) : ''; }, $m[1] ) ) );
}
/** The bar's buttons: by group, each its words and whether it is red. */
function acts_in( $html ) {
	$out = array();
	foreach ( array_slice( explode( '<div class="wpcpm-ui-pick-bar__group"', $html ), 1 ) as $group ) {
		preg_match( '#aria-label="([^"]*)"#', $group, $name );
		preg_match_all( '#<button type="submit" class="([^"]*)" name="[a-z_]+_do" value="([^"]*)" data-wpcpm-do="([^"]*)">([^<]*)</button>#', $group, $m, PREG_SET_ORDER );
		$out[ $name[1] ] = array_map( static function ( $b ) { return $b[4] . ( has( $b[1], 'danger' ) ? ' (red)' : '' ) . ( $b[2] === $b[3] ? '' : ' MISNAMED' ); }, $m );
	}
	return $out;
}
/** What each box can be selected for, by the row's key. */
function cans_in( $html ) {
	preg_match_all( '#<input type="checkbox" class="wpcpm-ui-pick__box"[^>]*>#', $html, $m );
	$out = array();
	foreach ( $m[0] as $box ) {
		preg_match( '#value="([^"]*)"#', $box, $key );
		$out[ $key[1] ] = preg_match( '#data-wpcpm-can="([^"]*)"#', $box, $can ) ? $can[1] : '';
	}
	return $out;
}
/** The keys of the boxes drawn selected. */
function selected_in( $html ) {
	preg_match_all( '#class="wpcpm-ui-pick__box"[^>]*value="([^"]*)" checked#', $html, $m );
	return $m[1];
}
/** The fields of the posting form that holds some words, and the form as drawn. */
function form_with( $html, $words ) {
	foreach ( explode( '<form ', $html ) as $piece ) {
		$piece = (string) strstr( $piece . '</form>', '</form>', true );
		if ( has( plain( '<form ' . $piece ), $words ) && has( $piece, 'admin-post.php' ) && has( $piece, 'method="post"' ) ) { return array( as_drawn( '<form ' . $piece . '</form>' ), '<form ' . $piece ); }
	}
	return array( null, '' );
}
/** The address a press went to, as a request's arguments. */
function way( $went ) {
	parse_str( (string) parse_url( substr( $went, strlen( 'redirect:' ) ), PHP_URL_QUERY ), $out );
	unset( $out['wpcpm_view'] );
	return $out;
}
/** The messages of a page, each its tone and its words. */
function told_in( $html ) {
	preg_match_all( '#<p class="wpcpm-dashboard__message wpcpm-dashboard__message--([a-z]+)[^>]*>(.*?)</p>#s', $html, $m, PREG_SET_ORDER );
	return array_map( static function ( $one ) { return $one[1] . ': ' . plain( $one[2] ); }, $m );
}
/** A page's title, its ledes and what it says of those left out. */
function title_in( $html ) { return preg_match( '#<p class="wpcpm-head__title">(.*?)</p>#s', $html, $m ) ? plain( $m[1] ) : ''; }
function ledes_in( $html ) { preg_match_all( '#<p class="wpcpm-head__lede">(.*?)</p>#s', $html, $m ); return array_map( 'plain', $m[1] ); }
function out_in( $html ) { return preg_match( '#<div class="wpcpm-students-check__out">(.*?)</div>#s', $html, $m ) ? array_values( array_filter( array_map( 'plain', explode( '</p>', $m[1] ) ) ) ) : array(); }
/** One request's press of a handler, with what it posts; where it went. */
function posted( callable $handler, array $fields, $uid = 7 ) {
	$GLOBALS['uid'] = (int) $uid;
	$_POST          = $fields;
	try { $handler(); } catch ( Exception $e ) { $_POST = array(); return $e->getMessage(); }
	$_POST = array();
	return 'no end';
}
