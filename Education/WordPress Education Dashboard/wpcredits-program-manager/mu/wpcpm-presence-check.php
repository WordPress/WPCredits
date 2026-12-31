<?php
/**
 * Plugin Name: WPCredits Program Manager: who may see who is online
 * Description: Limits Presence API to accounts that may manage the program. Without this file WPCredits Program Manager switches Presence API's recording off.
 * Version: 1
 * License: GPL-2.0-or-later
 *
 * Copied to wp-content/mu-plugins, because it has to load before Presence API: that plugin defines this function
 * only when nobody has. As shipped, it lets in anybody who may edit some kind of post, and a sponsor may.
 *
 * WPCredits Program Manager reads the constant (`WPCPM_Presence::check_in_place()`): it is defined only when the
 * function below is the one that answers, and its number goes up with every change to what this file answers.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wp_can_access_presence_room' ) ) {
	define( 'WPCPM_PRESENCE_CHECK', 1 );

	/**
	 * Whether an account may read or write a place in Presence API: an Administrator, and for a post one who may edit
	 * that post.
	 *
	 * @param string $room    The place, as Presence API names it.
	 * @param int    $user_id The account; 0 for the reader.
	 * @return bool
	 */
	function wp_can_access_presence_room( $room, $user_id = 0 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Presence API's own function, answered in its place.
		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		// Named here rather than read from WPCPM_Roles: this file loads first, and may outlive the plugin.
		if ( ! $user_id || ! user_can( $user_id, 'wpcpm_manage_program' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- The plugin's own capability, WPCPM_Roles::CAP_MANAGE.
			return false;
		}

		$post = function_exists( 'wp_presence_parse_room' ) ? wp_presence_parse_room( $room ) : false;

		return ! $post || ( get_post_type( $post['post_id'] ) === $post['post_type'] && user_can( $user_id, 'edit_post', $post['post_id'] ) );
	}

	/**
	 * Presence API records nobody, and says of no screen who saved it last, while WPCredits Program Manager is
	 * switched off, removed or being updated.
	 *
	 * Some of what it shows never asks the function above: who edits or saved a post is told to anybody who may edit
	 * it. That plugin holds the guards on those, so without it there is nobody to tell of.
	 *
	 * @param mixed $may Whether Presence API would: record, or let the reader ask about a screen.
	 * @return bool
	 */
	function wpcpm_presence_check_guarded( $may ) {
		return $may && class_exists( 'WPCPM_Presence', false );
	}
	add_filter( 'wp_presence_recording_enabled', 'wpcpm_presence_check_guarded', PHP_INT_MAX );
	add_filter( 'wp_presence_current_user_can_access_screen', 'wpcpm_presence_check_guarded', PHP_INT_MAX );
}
