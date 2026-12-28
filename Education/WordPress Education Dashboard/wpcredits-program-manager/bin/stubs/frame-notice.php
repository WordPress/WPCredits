<?php
/**
 * What a dashboard draws for a reader it has nothing for, checked on the real page: one question for the five
 * dashboards' own suites, so each asks it of its own `render()`, under its own page's name in the theme.
 *
 * @package WPCreditsProgramManager
 */

if ( ! function_exists( 'wpcpm_test_frame_notice' ) ) {
	/**
	 * What is wrong with the notice, in words; an empty list when nothing is.
	 *
	 * @param callable $draw      Draws the page while the theme leaves the pages in its one argument to the frame.
	 * @param string   $page      The page's own name in the theme's support.
	 * @param string   $title     The dashboard's full name.
	 * @param string   $sentence  The sentence the notice holds, as it is printed.
	 * @param bool     $signed_in Whether the reader is signed in.
	 * @return string[]
	 */
	function wpcpm_test_frame_notice( callable $draw, $page, $title, $sentence, $signed_in ) {
		$pages = array( 'administrator', 'institution', 'sponsor', 'mentor', 'student' );
		$bare  = (string) $draw( array() );
		$other = (string) $draw( array_values( array_diff( $pages, array( $page ) ) ) );
		$owned = (string) $draw( array( $page ) );
		$wrong = array();

		foreach (
			array(
				'the notice alone is not the page\'s own box with the sentence in it'  => 0 === strpos( $bare, '<div class="wpcpm-dashboard ' ) && false !== strpos( $bare, $sentence ) && false === strpos( $bare, 'wpcpm-frame' ),
				'a theme that leaves only other pages to the frame changes the notice' => $bare === $other,
				'the frame\'s root is missing, or names another page'                  => 0 === strpos( $owned, '<div class="wpcpm-frame wpcpm-frame--' . $page . ' wpcpm-frame--bare' ),
				'the notice is not in the frame once, unchanged'                       => '' !== $bare && 1 === substr_count( $owned, $bare ),
				'the page\'s one H1 is not its full name'                              => 1 === substr_count( $owned, '<h1' ) && false !== strpos( $owned, '<h1 class="wpcpm-head__title">' . $title . '</h1>' ),
				'the site\'s name or Homepage is missing'                              => 1 === substr_count( $owned, 'wpcpm-frame__brand' ) && 1 === substr_count( $owned, 'wpcpm-frame__home' ),
				'Log out is not there once for a signed-in reader, or is for a visitor' => ( $signed_in ? 1 : 0 ) === substr_count( $owned, 'action=logout' ),
				'the account menu is wrong for the reader'                             => $signed_in === ( false !== strpos( $owned, 'wpcpm-frame__account' ) ),
				'something names a menu that is not there'                             => false === strpos( $owned, 'wpcpm-frame__menu' ) && false === strpos( $owned, 'aria-controls' ),
				'an element is left open, or closed twice'                             => substr_count( $owned, '<div' ) === substr_count( $owned, '</div>' ),
				'a visitor\'s notice has no way to sign in'                            => $signed_in || false !== strpos( $owned, 'wp-login.php' ),
			) as $fault => $right
		) {
			if ( ! $right ) {
				$wrong[] = $fault;
			}
		}

		return $wrong;
	}
}
