<?php
/**
 * `get_post_meta( $id )` with no key: every field of an enrollment or a mentor record in one answer, as core gives it, each
 * field a list of its rows as they are stored, so an array is text still to be taken apart.
 *
 * A suite's own `get_post_meta()` hands a call with no key to `wpcpm_test_all_meta()`, which asks that same function for each
 * field the two classes name. So a suite's copies, refusals and counts of reads go on working as they do for one field.
 */

function wpcpm_test_all_meta( $id ) {
	$fields = array_merge(
		class_exists( 'WPCPM_Enrollments', false ) ? array_values( WPCPM_Enrollments::FIELDS ) : array(),
		class_exists( 'WPCPM_Mentor_Records', false ) ? array_values( WPCPM_Mentor_Records::FIELDS ) : array()
	);
	$all    = array();

	foreach ( array_unique( $fields ) as $meta_key ) {
		$rows = get_post_meta( $id, $meta_key, false );

		if ( is_array( $rows ) && array() !== $rows ) {
			$all[ $meta_key ] = array_map( static function ( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }, array_values( $rows ) );
		}
	}

	return $all;
}

if ( ! function_exists( 'maybe_unserialize' ) ) {
	function maybe_unserialize( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^(?:[aOs]:\d+:|[bid]:|N;)/', $value ) ? unserialize( $value ) : $value;
	}
}
