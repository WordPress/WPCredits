<?php
/**
 * Who else has a record open, for Administrators.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the program does with Presence API, a plugin of its own that keeps who is online for 150 seconds.
 *
 * **Only Administrators.** Presence API lets in anybody who may edit some kind of post, and a sponsor may. Its one
 * check is replaced by a must-use file, `mu/wpcpm-presence-check.php` in this plugin's folder, copied to
 * wp-content/mu-plugins because it has to load first. The file defines `WPCPM_PRESENCE_CHECK`.
 *
 * **Presence API does not ask that check everywhere.** Two of its answers to a Heartbeat beat ask only for the right to
 * edit the post: one names who has it open, the other keeps the reader as somebody who has. `guard_heartbeat()` takes
 * all of its answers off a beat of anybody else, and `recording()` keeps nobody else, wherever it is asked.
 *
 * **No check, no recording, no rows, no answers.** While that constant is not there, or is not `CHECK_VERSION`,
 * recording is switched off, this class reads nothing, and what was written before is removed at the start of the next
 * request (`sweep()`): until those rows ran out, Presence API's own check would show them to a sponsor. A delete can
 * fail, so everything of Presence API that shows a person is taken off WordPress's hooks as well (`silence()`).
 *
 * **Without Presence API** every call here answers nothing, and the pages draw as they do without it.
 */
final class WPCPM_Presence {
	/** The version of the must-use file this plugin asks for. Goes up with every change to what the file answers. */
	const CHECK_VERSION = 1;

	/** The first version of Presence API this is tried with. What an earlier one answers, or removes, is not known here. */
	const API_VERSION = '0.22.0';

	/**
	 * The hooks on which Presence API shows who is online, or loads a script that asks: its routes, its abilities, the
	 * toolbar, the posts list, the dashboard, the Users screen and the editor. A beat has a guard of its own.
	 *
	 * Everything it has on a hook goes, or only the one that is named: it does its own cleaning up on the same hook.
	 */
	const SHOWS = array(
		'rest_api_init'               => '',
		'wp_abilities_api_init'       => '',
		'admin_bar_menu'              => '',
		'admin_init'                  => 'wp_presence_register_post_list_columns',
		'wp_dashboard_setup'          => '',
		'views_users'                 => '',
		'pre_get_users'               => '',
		'enqueue_block_editor_assets' => '',
		'admin_enqueue_scripts'       => '',
		'wp_enqueue_scripts'          => '',
	);

	/** The must-use file's name, in this plugin's `mu` folder and in the site's must-use folder. */
	const FILE = 'wpcpm-presence-check.php';

	/** The script's handle, the box's class, and the name of this plugin's part of a Heartbeat beat. */
	const HANDLE = 'wpcpm-presence';

	/** The address a closing page says goodbye to, and its nonce's action. */
	const ACTION_LEAVE = 'wpcpm_presence_leave';

	/** Seconds between two check-ins of a page in view. */
	const EVERY = 30;

	/** Seconds a name stands with no fresh answer: as long as Presence API keeps the row it came from. */
	const KEEP = 150;

	/** The kinds of record a place can be: a student's enrollment, a mentor, a school or a lead for one. */
	const KINDS = array( 'student', 'mentor', 'school' );

	/** What Presence API has to offer before anything here is done with it. */
	const NEEDED = array( 'wp_set_presence', 'wp_get_presence', 'wp_remove_presence', 'wp_presence_recording_enabled' );

	/**
	 * Hooks. Called from `wpcpm_bootstrap()`.
	 */
	public static function init(): void {
		// The last to answer: no other code switches recording back on while the check is missing.
		add_filter( 'wp_presence_recording_enabled', array( __CLASS__, 'recording' ), PHP_INT_MAX );
		add_filter( 'wp_presence_current_user_can_access_screen', array( __CLASS__, 'screen_access' ), PHP_INT_MAX );
		// The first to answer: it decides whether Presence API answers the beat at all.
		add_filter( 'heartbeat_received', array( __CLASS__, 'guard_heartbeat' ), PHP_INT_MIN );
		add_filter( 'heartbeat_received', array( __CLASS__, 'on_heartbeat' ), 10, 2 );
		add_action( 'wp_ajax_' . self::ACTION_LEAVE, array( __CLASS__, 'handle_leave' ) );

		// At once, on plugins_loaded: every page, REST route, ability and Heartbeat answer of Presence API comes later.
		if ( ! self::limited() ) {
			foreach ( self::SHOWS as $hook => $only ) {
				self::silence( $hook, $only );
			}
		}

		self::sweep();
	}

	/**
	 * Take what Presence API has on a hook off it, for the rest of the request.
	 *
	 * Known by its name, which starts with `wp_presence_` whether it is a function or a class: a later version that adds
	 * an answer is covered as well.
	 *
	 * @param string $hook The hook.
	 * @param string $only One function of Presence API, '' for all it has there.
	 */
	private static function silence( string $hook, string $only = '' ): void {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook ]->callbacks ) ) {
			return;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$name = is_array( $callback['function'] ) ? $callback['function'][0] : $callback['function'];

				if ( is_string( $name ) && 0 === stripos( $name, 'wp_presence_' ) && ( '' === $only || $only === $name ) ) {
					remove_filter( $hook, $callback['function'], $priority );
				}
			}
		}
	}

	/**
	 * While the check is missing, remove what Presence API still holds about who is online, whoever it is about.
	 *
	 * One look at its table for each request, and none while the check is in place. The look is this plugin's own,
	 * because Presence API removes the rows of one account at a time and does not say which accounts have any.
	 *
	 * Its bookkeeping stays, the rows whose client starts with `_`: a room's version, and the lock on a post while that
	 * feature is on. No list of who is online reads them, and without the lock two people save over each other.
	 * Before 0.18.4 the locks went too, so an earlier version than `API_VERSION` is not asked to remove anything.
	 */
	public static function sweep(): void {
		global $wpdb;

		if ( self::check_in_place() || ! self::version_tried() || ! function_exists( 'wp_remove_user_presence' ) || empty( $wpdb->presence ) ) {
			return;
		}

		// The table may be gone while the plugin is still active: no reason for a line in the log on every request.
		$was = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another plugin's table, with no function for it, and an old answer would leave a name.
		$accounts = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE client_id NOT LIKE %s', $wpdb->presence, $wpdb->esc_like( '_' ) . '%' ) );
		$wpdb->suppress_errors( $was );

		foreach ( $accounts as $user_id ) {
			wp_remove_user_presence( (int) $user_id, array( 'skip_reserved' => true ) );
		}
	}

	/**
	 * Whether Presence API is active on this site.
	 *
	 * Its functions say so on a request of the site. WP-CLI can leave other plugins out of one, so the site's and the
	 * network's own lists are asked too, by the name of its file: its folder can have another name.
	 *
	 * @return bool
	 */
	public static function api_active(): bool {
		if ( function_exists( 'wp_presence_recording_enabled' ) ) {
			return true;
		}

		$active = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );

		return array() !== preg_grep( '#(^|/)presence-api\.php\z#', $active );
	}

	/**
	 * Whether an account is shown to others as online. Apart from `may_see()`, so that one can change without the other.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	public static function is_shown( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * Whether an account may see who is online.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	public static function may_see( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * Whether the must-use file answers Presence API's check, in the version this plugin asks for.
	 *
	 * @return bool
	 */
	public static function check_in_place(): bool {
		return defined( 'WPCPM_PRESENCE_CHECK' ) && self::CHECK_VERSION === constant( 'WPCPM_PRESENCE_CHECK' );
	}

	/**
	 * Whether Presence API is in a version this is tried with, or a later one. It says so in a constant.
	 *
	 * @return bool
	 */
	private static function version_tried(): bool {
		return defined( 'WP_PRESENCE_VERSION' ) && version_compare( (string) constant( 'WP_PRESENCE_VERSION' ), self::API_VERSION, '>=' );
	}

	/**
	 * Whether Presence API is known to tell Administrators only: the must-use file answers, and the version is one whose
	 * every way to a name was read. Otherwise it neither records nor shows anybody.
	 *
	 * @return bool
	 */
	private static function limited(): bool {
		return self::check_in_place() && self::version_tried();
	}

	/**
	 * Whether anything is done with presence at all: the check is in place, and Presence API is there, in a version this
	 * is tried with, has its table and records.
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		if ( ! self::limited() ) {
			return false;
		}

		foreach ( self::NEEDED as $function ) {
			if ( ! function_exists( $function ) ) {
				return false;
			}
		}

		return (bool) wp_presence_recording_enabled() && ( ! function_exists( 'wp_presence_is_available' ) || wp_presence_is_available() );
	}

	/**
	 * Presence API records only while it is limited, whatever its own setting says, and only who is shown.
	 *
	 * With nobody signed in the setting stands: that is somebody signing in, about whom Presence API asks the check.
	 *
	 * @param mixed $enabled Whether the site has recording switched on.
	 * @return bool
	 */
	public static function recording( $enabled ): bool {
		$reader = get_current_user_id();

		return $enabled && self::limited() && ( ! $reader || self::is_shown( $reader ) );
	}

	/**
	 * Whether the reader may read, or raise, the version of a screen: Presence API's notice that somebody saved it since.
	 *
	 * Its address takes writes also while the notice is switched off, from anybody who may edit the post or the profile
	 * it names. And the notice names who saved, so switched on it is for whoever may see who is online.
	 *
	 * @param mixed $may What Presence API decided.
	 * @return bool
	 */
	public static function screen_access( $may ): bool {
		return $may && function_exists( 'wp_presence_feature_enabled' ) && wp_presence_feature_enabled( 'stale-screen' ) && self::may_see( get_current_user_id() );
	}

	/**
	 * Before anybody answers a beat: Presence API answers only a reader who may see who is online, and nobody while the
	 * check is missing. WordPress's own answer about the lock on a post is not Presence API's, and stays.
	 *
	 * @param mixed $response What the beat is answered with so far.
	 * @return mixed The same.
	 */
	public static function guard_heartbeat( $response ) {
		if ( ! self::limited() || ! self::may_see( get_current_user_id() ) ) {
			self::silence( 'heartbeat_received' );
		}

		return $response;
	}

	/**
	 * The name a record goes by in Presence API: its kind and its key, never a person's name.
	 *
	 * @param string $kind One of `KINDS`.
	 * @param string $key  The record's key.
	 * @return string '' for another kind, and for a key that is not 1 to 100 letters, digits, hyphens and underscores.
	 */
	public static function place( string $kind, string $key ): string {
		if ( ! in_array( $kind, self::KINDS, true ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}\z/', $key ) ) {
			return '';
		}

		return 'wpcpm/' . $kind . ':' . $key;
	}

	/**
	 * Keep that the reader has a record open, for as long as Presence API keeps a row.
	 *
	 * @param string $place   What `place()` answered.
	 * @param string $opening The mark of this one opening of the page, so that a second tab is a row of its own.
	 */
	public static function arrive( string $place, string $opening ): void {
		$client = self::client( $place, $opening );

		if ( '' !== $client && function_exists( 'wp_set_presence' ) ) {
			wp_set_presence( $place, $client, array(), array( 'user_id' => get_current_user_id() ) );
		}
	}

	/**
	 * Take one opening of the reader's away. The same record open in another tab keeps its row.
	 *
	 * @param string $place   What `place()` answered.
	 * @param string $opening The mark `arrive()` was given.
	 */
	public static function leave( string $place, string $opening ): void {
		$client = self::client( $place, $opening );

		if ( '' !== $client && function_exists( 'wp_remove_presence' ) ) {
			wp_remove_presence( $place, $client );
		}
	}

	/**
	 * The names of the other Administrators who have a record open, each once, in order.
	 *
	 * The right is asked again for each: a row outlives a deleted account and a right taken away by up to 150 seconds.
	 *
	 * @param string $place What `place()` answered.
	 * @return string[] Display names, not escaped.
	 */
	public static function others( string $place ): array {
		$reader = get_current_user_id();
		$names  = array();

		if ( '' === $place || ! self::may_see( $reader ) || ! self::ready() || ! function_exists( 'wp_get_presence' ) ) {
			return array();
		}

		foreach ( wp_get_presence( $place ) as $row ) {
			$user_id = isset( $row->user_id ) ? (int) $row->user_id : 0;

			if ( $user_id === $reader || isset( $names[ $user_id ] ) || ! self::is_shown( $user_id ) ) {
				continue;
			}

			$user = get_userdata( $user_id );

			if ( $user ) {
				$names[ $user_id ] = (string) $user->display_name;
			}
		}

		natcasesort( $names );

		return array_values( $names );
	}

	/**
	 * What a record's page says about who else has it open.
	 *
	 * @param string[] $names What `others()` answered.
	 * @return string Plain text, '' for nobody.
	 */
	public static function words( array $names ): string {
		$names = array_values( $names );
		$rest  = count( $names ) - 2;

		if ( ! $names ) {
			return '';
		}

		if ( 1 === count( $names ) ) {
			/* translators: %s: an Administrator's name. */
			return sprintf( __( '%s has this open too.', 'wpcredits-program-manager' ), $names[0] );
		}

		if ( 0 === $rest ) {
			/* translators: 1: an Administrator's name, 2: another Administrator's name. */
			return sprintf( __( '%1$s and %2$s have this open too.', 'wpcredits-program-manager' ), $names[0], $names[1] );
		}

		/* translators: 1: an Administrator's name, 2: another Administrator's name, 3: how many more. */
		return sprintf( _n( '%1$s, %2$s and %3$s other have this open too.', '%1$s, %2$s and %3$s others have this open too.', $rest, 'wpcredits-program-manager' ), $names[0], $names[1], number_format_i18n( $rest ) );
	}

	/**
	 * The line at the top of a record's page: who else has it open. Drawing it keeps that the reader has it open too.
	 *
	 * Alone, a reader gets the box empty, so that a screen reader is already listening when somebody comes.
	 *
	 * @param string $kind One of `KINDS`.
	 * @param string $key  The record's key.
	 * @return string HTML; '' for a reader who may not see it, and while presence is not ready.
	 */
	public static function line( string $kind, string $key ): string {
		if ( ! self::ready() || ! self::may_see( get_current_user_id() ) ) {
			return '';
		}

		$place = self::place( $kind, $key );

		if ( '' === $place ) {
			return '';
		}

		$opening = wp_generate_password( 12, false );
		$words   = self::words( self::others( $place ) );

		self::arrive( $place, $opening );
		self::enqueue();

		// No space or line break inside: the stylesheet tells an empty box by `:empty`.
		return '<div class="' . esc_attr( self::HANDLE ) . '" role="status" data-wpcpm-kind="' . esc_attr( $kind ) . '" data-wpcpm-key="' . esc_attr( $key ) . '" data-wpcpm-opening="' . esc_attr( $opening ) . '">'
			. ( '' === $words ? '' : WPCPM_UI::intro( $words ) ) . '</div>';
	}

	/**
	 * A page in view checks in with WordPress's Heartbeat, and is answered with who else is there.
	 *
	 * @param mixed $response What the beat is answered with so far.
	 * @param mixed $data     What the page sent.
	 * @return mixed The response, with the words added for a reader who may see them and a record that can be one.
	 */
	public static function on_heartbeat( $response, $data ) {
		$asked = is_array( $data ) && isset( $data[ self::HANDLE ] ) ? $data[ self::HANDLE ] : null;

		if ( ! is_array( $response ) || ! is_array( $asked ) ) {
			return $response;
		}

		$place  = self::place( self::text( $asked, 'kind' ), self::text( $asked, 'key' ) );
		$client = self::client( $place, self::text( $asked, 'opening' ) );

		// Not answered at all: the page then empties its line, as it does when the check goes missing under it.
		if ( '' === $client || ! self::may_see( get_current_user_id() ) ) {
			return $response;
		}

		self::arrive( $place, self::text( $asked, 'opening' ) );

		$response[ self::HANDLE ] = array(
			'words' => self::words( self::others( $place ) ),
			// For the goodbye: the page's own runs out within a day, and a page can stay open for longer.
			'nonce' => wp_create_nonce( self::ACTION_LEAVE ),
		);

		return $response;
	}

	/**
	 * A page that closes takes its opening away at once, rather than leave the name for up to 150 seconds.
	 */
	public static function handle_leave(): void {
		check_ajax_referer( self::ACTION_LEAVE, 'nonce' );

		// Only the reader's own: `leave()` names the row by the account that is signed in.
		self::leave( self::place( WPCPM_Request::posted_text( 'kind' ), WPCPM_Request::posted_text( 'key' ) ), WPCPM_Request::posted_text( 'opening' ) );

		wp_send_json_success();
	}

	/**
	 * What Scheduled tasks and health says, and its line on Overview, while Presence API is active and the check is not in
	 * place.
	 *
	 * @return string Plain text; '' when Presence API is off, and when all is well.
	 */
	public static function health_line(): string {
		if ( self::check_in_place() || ! function_exists( 'wp_presence_recording_enabled' ) ) {
			return '';
		}

		return __( 'The list of who is online is switched off, and so is the line that says who else has a record open. Saving works as before. Ask the person who maintains the site to put the file wpcpm-presence-check.php back in wp-content/mu-plugins: it limits the list to Administrators, and it is missing or out of date.', 'wpcredits-program-manager' );
	}

	/**
	 * The script that checks in, once for a page.
	 */
	private static function enqueue(): void {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script( self::HANDLE, WPCPM_PLUGIN_URL . 'assets/js/presence.js', array( 'heartbeat', 'jquery' ), WPCPM_VERSION, true );
			wp_localize_script(
				self::HANDLE,
				'wpcpmPresence',
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( self::ACTION_LEAVE ),
					'every' => self::EVERY,
					'keep'  => self::KEEP,
				)
			);
		}

		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * One field of what a page sent, as text. `place()` and `client()` decide whether it is one they know.
	 *
	 * @param array  $asked What the page sent.
	 * @param string $name  The field.
	 * @return string '' when it is not there or is not text.
	 */
	private static function text( array $asked, string $name ): string {
		return isset( $asked[ $name ] ) && is_string( $asked[ $name ] ) ? $asked[ $name ] : '';
	}

	/**
	 * The name of one opening of the reader's in Presence API.
	 *
	 * @param string $place   What `place()` answered.
	 * @param string $opening The opening's mark.
	 * @return string '' when nothing may be kept: no place, a mark of another shape, a reader who is not shown, or
	 *                presence that is not ready.
	 */
	private static function client( string $place, string $opening ): string {
		$reader = get_current_user_id();

		if ( '' === $place || 1 !== preg_match( '/^[A-Za-z0-9]{12}\z/', $opening ) || ! self::is_shown( $reader ) || ! self::ready() ) {
			return '';
		}

		return 'wpcpm-' . $reader . '-' . $opening;
	}
}
