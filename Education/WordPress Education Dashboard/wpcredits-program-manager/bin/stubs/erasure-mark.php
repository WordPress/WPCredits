<?php
/**
 * A store's erase as the eraser of WordPress's privacy tools calls it, for the suites that erase a record through its
 * store and not through the eraser: the record marked first (`_wpcpm_erasing`, as `WPCPM_People_Privacy::mark()`
 * writes it), unless it carries a mark already, erased under that mark, and the mark the call put on it deleted
 * again, as the eraser's read-back deletes it once the record reads erased. A store erases only a record that carries
 * the mark it is handed (`WPCPM_People_Privacy::carries()`), so a suite that erased by the store alone would erase
 * nothing.
 *
 * It writes and reads the mark through the suite's own `get_post_meta()`, `update_post_meta()` and
 * `delete_post_meta()`, so it fits every suite's own shape of post meta. The suite loads the eraser itself, or its
 * own double of it that reads the mark from the post's meta.
 *
 * Loaded with `require_once __DIR__ . '/stubs/erasure-mark.php';` from a suite's header.
 */

if ( ! function_exists( 'wpcpm_test_erase_marked' ) ) {
	/**
	 * Erase a record through its store under an erasure's mark.
	 *
	 * @param string $store   `WPCPM_Enrollments` or `WPCPM_Mentor_Records`.
	 * @param int    $post_id The record's post ID.
	 * @param int    $actor   Who erases.
	 * @return array|WP_Error What the store answers.
	 */
	function wpcpm_test_erase_marked( $store, $post_id, $actor ) {
		$held = get_post_meta( $post_id, '_wpcpm_erasing', true );
		$mark = is_string( $held ) && '' !== $held ? $held : 'mark-of-an-erased-address';

		if ( $mark !== $held ) {
			update_post_meta( $post_id, '_wpcpm_erasing', $mark );
		}

		$answer = call_user_func( array( $store, 'erase' ), $post_id, $actor, $mark );

		if ( $mark !== $held ) {
			delete_post_meta( $post_id, '_wpcpm_erasing' );
		}

		return $answer;
	}
}
