<?php
/**
 * A card's address, as WPCPM_Administrators_Dashboard::card_url() makes it, for the suites that stand in their own
 * dashboard class: a card on a page of its own at that page (1.123.148), every other on the Overview.
 * bin/test-administrators-dashboard.php checks the real one against the same addresses.
 *
 * @package WPCreditsProgramManager
 */

if ( ! function_exists( 'wpcpm_test_card_url' ) ) {
	/**
	 * The address.
	 *
	 * @param string $page The page's address, or ''.
	 * @param string $card The card's anchor key.
	 * @param string $item An anchor inside the card, or ''.
	 * @return string
	 */
	function wpcpm_test_card_url( $page, $card, $item = '' ) {
		if ( '' === (string) $page ) {
			return '';
		}

		$views = array(
			'reference'                      => array( 'sponsors', 'programs', 'mentor-engagement' ),
			'students-quiet'                 => array( 'quiet-students' ),
			'cohort-timeline'                => array( 'cohort-timeline' ),
			'sponsor-offers'                 => array( 'offers-low' ),
			'sponsors'                       => array( 'interests', 'tiers-ending' ),
			'settings&wpcpm_settings=checks' => array( 'health', 'emails-codes', 'people-move', 'duplicates' ),
		);
		$query = '';

		foreach ( $views as $view => $cards ) {
			if ( in_array( (string) $card, $cards, true ) ) {
				$query = ( false === strpos( (string) $page, '?' ) ? '?' : '&' ) . 'wpcpm_view=' . $view;
			}
		}

		return $page . $query . '#' . ( '' !== (string) $item ? (string) $item : 'wpcpm-' . $card );
	}
}
