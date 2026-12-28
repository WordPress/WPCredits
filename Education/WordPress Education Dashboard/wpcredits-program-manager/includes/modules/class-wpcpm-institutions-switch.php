<?php
/**
 * Institutions module - the switch of the institutions' record (`institutions_on_site`): what every change of it
 * asks and does, for the settings screen's save and the command line alike.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One way to change the setting `institutions_on_site` (round 2 of the whole-branch wave of release 2, point 5): the
 * settings screen's save (`WPCPM_Settings_Screen::handle_settings_save()`) and `wp wpcredits setting set
 * institutions_on_site` both call `change()`, so the two cannot drift.
 *
 * - **Off to on** asks `WPCPM_Institutions_Index::may_turn_on()` first. A refusal changes nothing of the setting.
 * - **Turning on** empties the index changes owed first (`WPCPM_Institution_Agreement::forget_index_debts()`), so the
 *   first run pays none of them over rows the sync wrote from Airtable meanwhile (W2). A dry run empties nothing.
 * - **On to off** is refused. The site sends Airtable nothing about institutions, so a sync from Airtable would take the
 *   site's own changes back.
 *
 * `WPCPM_Settings::patch()` and `WPCPM_Settings::save()` themselves ask none of this: a direct call of either, and a
 * direct write of the option, pass the switch by.
 */
class WPCPM_Institutions_Switch {

	/**
	 * Change the switch: ask, empty, store.
	 *
	 * The caller says how the value is stored, since the screen stores the whole tab with it and the command the one
	 * setting: `$store( $allowed )` is called once, with false when the guard refused the change (the screen then
	 * stores the rest of its tab with the switch as it was; the command stores nothing), and with true when the
	 * change may be made. It answers the switch as stored after it. A dry run asks the guard and calls nothing.
	 *
	 * @param bool     $to    The value the switch is to take; the caller has seen it differs from the stored one.
	 * @param callable $store Stores the change, or the rest without it; answers the switch as stored after it.
	 * @param bool     $dry   True to ask the guard alone: nothing is stored or emptied.
	 * @return array{refusal: WP_Error|null, stored: bool|null} `stored` is null when `$store` was not called.
	 */
	public static function change( $to, callable $store, $dry = false ) {
		$out     = array(
			'refusal' => null,
			'stored'  => null,
		);
		$allowed = $to ? WPCPM_Institutions_Index::may_turn_on() : self::stays_on();

		if ( is_wp_error( $allowed ) ) {
			$out['refusal'] = $allowed;

			if ( ! $dry ) {
				$out['stored'] = (bool) call_user_func( $store, false );
			}

			return $out;
		}

		if ( $dry ) {
			return $out;
		}

		WPCPM_Institution_Agreement::forget_index_debts();

		$out['stored'] = (bool) call_user_func( $store, true );

		return $out;
	}

	/**
	 * Why the record is not turned back to Airtable.
	 *
	 * @return WP_Error
	 */
	private static function stays_on() {
		return new WP_Error( 'wpcpm_institutions_stay', __( 'The institutions\' record stays on the site: this cannot be turned off.', 'wpcredits-program-manager' ) );
	}
}
