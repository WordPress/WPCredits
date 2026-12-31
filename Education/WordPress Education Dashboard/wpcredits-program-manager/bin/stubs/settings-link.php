<?php
/**
 * What another page needs of the Settings page: the address of a card, and the link to it. For a suite that draws
 * such a page and tests no setting. `bin/test-settings-view.php` tests the page itself.
 *
 * @package WPCredits_Program_Manager
 */

/** The Settings page as its callers know it. */
class WPCPM_Settings_View {

	public static function on_dashboard() {
		return true;
	}

	public static function url() {
		return 'https://example.test/administrator-dashboard/?view=settings';
	}

	public static function card_url( $set ) {
		return self::url() . '#' . $set;
	}

	public static function group_url( $group ) {
		return self::url() . '&group=' . $group;
	}

	public static function link( $set, $label ) {
		return '<a href="' . esc_url( self::card_url( $set ) ) . '">' . esc_html( $label ) . '</a>';
	}
}
