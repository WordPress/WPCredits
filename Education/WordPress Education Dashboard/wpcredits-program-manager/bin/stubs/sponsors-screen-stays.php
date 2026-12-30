<?php
/**
 * WPCPM_Admin_Redirects while the Sponsors screen has not moved, for the suite that draws that screen.
 *
 * The suite's world has the sponsors' record complete on the site and the Administrator Dashboard published, which its
 * other checks need. In that world the screen has moved and nobody can open it, so its links would lead to the new
 * places. The suite is about the screen as it works until then, so here the answer is always "not moved", and an
 * address is the screen's own, written as the real class writes it (bin/test-admin-redirects.php holds that one).
 *
 * Loaded with `require_once __DIR__ . '/stubs/sponsors-screen-stays.php';` in place of the real class.
 *
 * @package WPCreditsProgramManager
 */

/** The real class's part that the Sponsors screen reads. */
class WPCPM_Admin_Redirects {
	const PAGE_SPONSORS = 'wpcpm-sponsors';
	const ARG_ONE_OFFER = 'wpcpm_sponsor_offers_one';

	public static function sponsors_moved(): bool {
		return false;
	}

	public static function sponsors( string $tab = '', array $args = array(), string $card = '', string $anchor = '' ): string {
		$old = 'admin.php?page=' . self::PAGE_SPONSORS;

		foreach ( ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args as $name => $value ) {
			$old .= '&' . $name . '=' . rawurlencode( (string) $value );
		}

		return admin_url( $old ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}
}
