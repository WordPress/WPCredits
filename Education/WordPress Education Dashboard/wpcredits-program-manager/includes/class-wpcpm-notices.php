<?php
/**
 * A notice at the top of the page, addressed to one audience.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows a program manager's notice to the people it is for, and nobody else.
 *
 * One notice per audience - students, mentors, institutions, administrators. An empty
 * notice is simply off, so there is no separate switch to forget to turn back on.
 *
 * **A person can be in more than one audience, and sees every notice that applies.** An
 * administrator who also mentors gets both, in that order. The alternative - picking the
 * "most specific" audience - would silently withhold a notice from exactly the people who
 * hold two roles, which is the group most likely to need it.
 *
 * **Each notice is a piece of markup in one option, edited in the classic editor.** A notice
 * is a paragraph or two with a link in it. Holding four of those in an option and editing
 * them where the rest of the plugin's settings are edited keeps the whole feature on one
 * screen; the block editor briefly used instead had to be a post type to exist at all, which
 * bought revisions and autosave for content that does not need either, and moved editing off
 * to a screen with no way back to the tool.
 */
class WPCPM_Notices {

	/** Option holding audience slug → notice markup. */
	const OPT_NAME = 'wpcpm_notices';

	/** Records which recovery revision this site has been brought up to. */
	const OPT_PLAIN = 'wpcpm_notices_plain';

	/**
	 * The current recovery revision. Bump this to run the recovery again.
	 *
	 * A counter rather than a boolean, for the reason the page-title migration found out the
	 * hard way: a flag records only *that* it ran, so a site it did not fully recover can
	 * never be revisited. Revision 2 adds the fallback to the old settings keys, which
	 * revision 1 ignored - and which on at least one site were the only surviving copy.
	 */
	const MIGRATION_VERSION = 2;

	/**
	 * The post type notices briefly used, kept for the one-time move back off it.
	 *
	 * Not registered any more. Named here so the migration below and `uninstall.php` can
	 * still find what that version left behind.
	 */
	const POST_TYPE = 'wpcpm_notice';

	/** Post meta the old posts carried, naming the audience. */
	const META_AUDIENCE = '_wpcpm_notice_audience';

	/** Option flag the post-backed version set. Read by the migration, deleted on uninstall. */
	const OPT_MIGRATED = 'wpcpm_notices_migrated';

	const STYLE = 'wpcpm-notices';

	/** What `replace()` answers: the notice is stored, somebody else changed it since, or the site could not write it. */
	const STORED  = 'stored';
	const CHANGED = 'changed';
	const BUSY    = 'busy';

	/** How often `replace()` reads again when the notices change under it. */
	const TRIES = 5;

	/**
	 * Audience slug → label, in the order notices are shown.
	 *
	 * Administrators last on purpose. Somebody who is both an administrator and a mentor is
	 * reading as a mentor most of the time, and the notice for the work they are doing
	 * should come before the one about running the program.
	 *
	 * @return array<string, string>
	 */
	public static function audiences() {
		return array(
			'student'     => __( 'Students', 'wpcredits-program-manager' ),
			'mentor'      => __( 'Mentors', 'wpcredits-program-manager' ),
			'institution' => __( 'Institutions', 'wpcredits-program-manager' ),
			'sponsor'     => __( 'Sponsors', 'wpcredits-program-manager' ),
			'admin'       => __( 'Administrators', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		// On `init` rather than only in the admin: the front end reads the option, so a site
		// whose notices are still in the old posts would show nothing at all until somebody
		// happened to open the tool screen.
		add_action( 'init', array( __CLASS__, 'maybe_migrate' ) );

		/**
		 * Filter whether the plugin places the notices itself.
		 *
		 * Return false to suppress the automatic output and call
		 * `WPCPM_Notices::render()` from a theme instead.
		 *
		 * @param bool $auto Whether to place the notices.
		 */
		if ( apply_filters( 'wpcpm_notices_auto_render', true ) ) {
			// Prepended to the content rather than printed on `wp_body_open`. On
			// `wp_body_open` a notice lands above the site header - outside the page, over
			// the chrome - where what a reader wants is a notice at the top of the page they
			// are actually on. `the_content` puts it inside the content area, which in this
			// program's theme is the top of the dashboard card.
			add_filter( 'the_content', array( __CLASS__, 'prepend' ), 5 );
		}

		// The stylesheet has to be decided at enqueue time, before any content filter has
		// run, so it is registered always and enqueued only when a notice will appear.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Bring any notice written on the post-backed version into the option. Runs once.
	 *
	 * `do_blocks()` is applied here rather than at render time: a notice written in the block
	 * editor is block markup, and this is the last moment anything knows that. Converting it
	 * on the way in means the stored value is plain HTML - which is what the classic editor
	 * expects to be handed, and what everything downstream now assumes.
	 *
	 * The posts are left in place. They are invisible with the type unregistered, and
	 * deleting somebody's only copy of their own words as a side effect of an upgrade is not
	 * this function's business; `uninstall.php` removes them with everything else.
	 */
	public static function maybe_migrate() {
		if ( (int) get_option( self::OPT_PLAIN ) >= self::MIGRATION_VERSION ) {
			return;
		}

		update_option( self::OPT_PLAIN, self::MIGRATION_VERSION, true );

		$settings = WPCPM_Settings::get();
		$stored   = self::bodies();

		foreach ( array_keys( self::audiences() ) as $slug ) {
			// Anything written since the upgrade wins over every older copy. This is what
			// makes the recovery safe to re-run: a notice somebody has rewritten is never
			// reverted, and one they deliberately emptied is only refilled if an older copy
			// still exists - which, for a notice that has been through the new editor, it
			// does not.
			if ( isset( $stored[ $slug ] ) && '' !== $stored[ $slug ] ) {
				continue;
			}

			// Newest surviving copy first: the post the block-editor version wrote, then the
			// settings key that predates all of this. Revision 1 read only the post, so a
			// site whose posts were created empty - because the post-backed migration set its
			// own flag before the content was in place - lost sight of text that was sitting
			// in the settings option the whole time.
			$body = self::legacy_body( $slug );

			if ( '' === $body ) {
				$key  = 'notice_' . $slug;
				$body = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
			}

			$body = trim( $body );

			if ( '' !== $body ) {
				$stored[ $slug ] = wp_kses_post( do_blocks( $body ) );
			}
		}

		update_option( self::OPT_NAME, $stored, true );
	}

	/**
	 * The content of the old notice post for one audience.
	 *
	 * Queried with `WP_Query` directly because the post type is no longer registered, so the
	 * usual helpers have no type object to work from.
	 *
	 * @param string $slug Audience slug.
	 * @return string
	 */
	private static function legacy_body( $slug ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The post type is unregistered, so WP_Query has no type object; runs once per site.
		$body = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.post_content FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				 WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value = %s
				 ORDER BY p.ID ASC LIMIT 1",
				self::POST_TYPE,
				self::META_AUDIENCE,
				(string) $slug
			)
		);

		return null === $body ? '' : trim( (string) $body );
	}

	/**
	 * Every stored notice, keyed by audience.
	 *
	 * @return array<string, string>
	 */
	public static function bodies() {
		$stored = get_option( self::OPT_NAME, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		// Keyed off the audience list rather than the option, so a slug that is no longer an
		// audience cannot be resurrected by editing the database.
		foreach ( array_keys( self::audiences() ) as $slug ) {
			$out[ $slug ] = isset( $stored[ $slug ] ) ? trim( (string) $stored[ $slug ] ) : '';
		}

		return $out;
	}

	/**
	 * One stored notice, as written.
	 *
	 * @param string $slug Audience slug.
	 * @return string
	 */
	public static function body( $slug ) {
		$bodies = self::bodies();

		return isset( $bodies[ $slug ] ) ? $bodies[ $slug ] : '';
	}

	/**
	 * A body as it is stored: filtered through `wp_kses_post()` and trimmed, its lines ended in one way. A browser posts a
	 * box's lines with two characters at the end of each, and they must not make the same words other words.
	 *
	 * The one place the store's cleaning is written, so a screen that compares a posted body with
	 * the stored one (`WPCPM_Header_Notices::handle_save()`) compares what would be written.
	 *
	 * @param string $body Markup, unslashed.
	 * @return string
	 */
	public static function clean( $body ) {
		return trim( str_replace( array( "\r\n", "\r" ), "\n", wp_kses_post( (string) $body ) ) );
	}

	/**
	 * Replace the stored notices.
	 *
	 * Each body is filtered through `wp_kses_post()` here, so what is stored is already safe
	 * - the same filter runs again at render time, because a value that reaches the database
	 * some other way must not be trusted either.
	 *
	 * @param array<string, string> $input Audience slug → markup, unslashed.
	 */
	public static function save( array $input ) {
		$out = array();

		foreach ( array_keys( self::audiences() ) as $slug ) {
			$body = isset( $input[ $slug ] ) ? (string) $input[ $slug ] : '';

			$out[ $slug ] = self::clean( $body );
		}

		update_option( self::OPT_NAME, $out, true );
	}

	/**
	 * A notice's fingerprint: of its words as they are stored, so two bodies that `clean()` makes the same have one.
	 *
	 * @param string $body Markup, unslashed.
	 * @return string
	 */
	public static function fingerprint( $body ) {
		return WPCPM_Settings::fingerprint( self::clean( $body ) );
	}

	/**
	 * Replace one audience's notice, only while it is still the one a page was drawn with, and leave the others as stored.
	 *
	 * The five notices are one option, and more than one hand writes it: two Administrators, and a scheduled task outside
	 * the plugin that ends a notice. A lock of the plugin's own would not hold that task back. So the write is one statement
	 * that names the value read, as `WPCPM_Lock` and the sponsor codes take a row over: it changes nothing when the row is no
	 * longer that value. Then the row is read again, and the press goes on only while this audience's notice is still the one
	 * drawn. The other notices are always the ones just read, never an older copy.
	 *
	 * The row is read from the table, since the options cache may answer with a value from before another request's write. It
	 * is compared by a checksum the database makes, letter for letter: the column's own comparison takes "Reports" and
	 * "reports" for the same.
	 *
	 * @param string $audience Audience slug.
	 * @param string $body     Markup, unslashed; '' ends the notice.
	 * @param string $drawn    The fingerprint of the notice the page was drawn with.
	 * @return string `STORED` when the notice now is this body, or reads the same, `CHANGED` when somebody else changed it since, and nothing
	 *                was written, `BUSY` when the site could not read or write it.
	 */
	public static function replace( $audience, $body, $drawn ) {
		global $wpdb;

		$audience = (string) $audience;
		$body     = self::clean( $body );
		$result   = self::BUSY;

		if ( ! array_key_exists( $audience, self::audiences() ) ) {
			return $result;
		}

		for ( $try = 0; $try < self::TRIES && self::BUSY === $result; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The row itself, which the options cache must not answer.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, MD5( option_value ) AS checksum FROM {$wpdb->options} WHERE option_name = %s", self::OPT_NAME ) );

			if ( '' !== (string) $wpdb->last_error ) {
				break;
			}

			$stored = $row ? maybe_unserialize( $row->option_value ) : array();
			$stored = is_array( $stored ) ? $stored : array();
			$now    = self::clean( isset( $stored[ $audience ] ) ? $stored[ $audience ] : '' );

			// The visual editor drops the paragraphs' tags, which `html()` puts back: words that read the same are no change.
			if ( $now === $body || ( '' !== $body && self::html( $now ) === self::html( $body ) ) ) {
				$result = self::STORED;
				break;
			}

			if ( WPCPM_Settings::fingerprint( $now ) !== (string) $drawn ) {
				$result = self::CHANGED;
				break;
			}

			$stored[ $audience ] = $body;
			$value               = maybe_serialize( $stored );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A compare-and-write in one statement; the cached copies are dropped below.
			$written = $row
				? $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND MD5( option_value ) = %s", $value, self::OPT_NAME, $row->checksum ) )
				: $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", self::OPT_NAME, $value ) );
			// phpcs:enable

			if ( false === $written ) {
				break;
			}

			if ( 1 === (int) $written ) {
				$result = self::STORED;
			}
		}

		self::forget_cached();

		return $result;
	}

	/**
	 * Drop every cached copy of the option, so the next read is the table's: its own, and the two lists WordPress asks
	 * first, the options loaded at the start and the names known absent, when they name it.
	 */
	private static function forget_cached() {
		wp_cache_delete( self::OPT_NAME, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options' );

			if ( is_array( $cached ) && array_key_exists( self::OPT_NAME, $cached ) ) {
				wp_cache_delete( $list, 'options' );
			}
		}
	}

	/**
	 * Register the stylesheet, and load it only when there is a notice to dress.
	 */
	public static function enqueue() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style(
				self::STYLE,
				WPCPM_PLUGIN_URL . 'assets/css/notices.css',
				array(),
				WPCPM_VERSION
			);
		}

		if ( ! empty( self::current() ) ) {
			wp_enqueue_style( self::STYLE );
		}
	}

	/**
	 * Whether a user belongs to one audience.
	 *
	 * Deliberately delegating, to `card_gate()` and `mentor_gate()`: in site mode the record
	 * answers; otherwise `is_student()` and `is_mentor()` each count somebody matched
	 * to an Airtable record without holding the role, which is how an administrator who
	 * mentors is recognized - the sync never gives an administrator the Mentor role.
	 * Testing roles here instead would miss exactly those people.
	 *
	 * @param string           $slug Audience slug.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function applies_to( $slug, $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		switch ( $slug ) {
			case 'student':
				return WPCPM_Students_Dashboard::card_gate( 'S1', $user );

			case 'mentor':
				return WPCPM_Mentors_Dashboard::mentor_gate( 'M1', $user );

			case 'institution':
				// Membership, not the role: an account keeps the role until a manager takes it
				// away, and a notice for institutions is for the people currently acting for one.
				return WPCPM_Institution_Members::is_member( $user );

			case 'sponsor':
				return WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_SPONSOR );

			case 'admin':
				return user_can( $user->ID, WPCPM_Roles::CAP_MANAGE );
		}

		return false;
	}

	/**
	 * The notices to show the current user, in audience order.
	 *
	 * @return array<string, string> Audience slug → rendered notice HTML.
	 */
	public static function current() {
		// Asked twice per request - once to decide whether the stylesheet is needed, once to
		// render - and each call runs four audience checks.
		static $cached = null;

		if ( null !== $cached ) {
			return $cached;
		}

		$out = array();

		// Nobody is in an audience while logged out.
		if ( ! is_user_logged_in() ) {
			$cached = $out;

			return $cached;
		}

		foreach ( self::bodies() as $slug => $body ) {
			if ( '' === $body || ! self::applies_to( $slug ) ) {
				continue;
			}

			$out[ $slug ] = self::html( $body );
		}

		/**
		 * Filter the notices about to be shown.
		 *
		 * @param array<string, string> $out Audience slug → rendered HTML.
		 */
		$cached = (array) apply_filters( 'wpcpm_current_notices', $out );

		return $cached;
	}

	/**
	 * One stored notice as the page shows it.
	 *
	 * `wpautop()` for the case where somebody used the Text tab and typed bare lines; `wp_kses_post()` after it, because
	 * that is the last thing to touch the markup before it goes on the page.
	 *
	 * @param string $body A stored notice.
	 * @return string Filtered markup.
	 */
	private static function html( $body ) {
		return wp_kses_post( wpautop( $body ) );
	}

	/**
	 * Put the notices at the top of the page's content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function prepend( $content ) {
		static $done = false;

		// The main query's singular post, once. `the_content` also runs for excerpts, other
		// loops, feeds and REST responses, none of which is the top of the page.
		if ( $done || ! is_singular() || ! is_main_query() || ! in_the_loop() ) {
			return $content;
		}

		$markup = self::markup();

		if ( '' === $markup ) {
			return $content;
		}

		$done = true;

		return $markup . $content;
	}

	/**
	 * The notices as HTML, or an empty string.
	 *
	 * @return string
	 */
	public static function markup() {
		return self::wrap( self::current() );
	}

	/**
	 * One audience's saved notice as its people see it, for the page an Administrator edits it on: drawn by the code that
	 * draws it on theirs, whoever is looking. A theme that leaves a notice off the page it links to
	 * (`wpcpm_current_notices`) is not asked: what it would answer is about this page, not about theirs.
	 *
	 * Two things are for this page alone. The tags are balanced, so a notice with a closing tag too many cannot close the
	 * page's own parts. And an opening bracket goes out as its number: this is page content, in which WordPress would run a
	 * shortcode, while its people read it as text.
	 *
	 * @param string $slug Audience slug.
	 * @return string '' for an empty notice.
	 */
	public static function preview( $slug ) {
		$body = self::body( $slug );

		if ( '' === $body ) {
			return '';
		}

		return self::wrap( array( $slug => str_replace( '[', '&#91;', force_balance_tags( self::html( $body ) ) ) ) );
	}

	/**
	 * Notices in their strip, or an empty string for none.
	 *
	 * @param array<string, string> $notices Audience slug → filtered markup.
	 * @return string
	 */
	private static function wrap( array $notices ) {
		if ( empty( $notices ) ) {
			return '';
		}

		$out = '<div class="wpcpm-notices" role="region" aria-label="'
			. esc_attr__( 'Program notices', 'wpcredits-program-manager' ) . '">';

		foreach ( $notices as $slug => $body ) {
			$out .= sprintf(
				'<div class="wpcpm-notices__item wpcpm-notices__item--%1$s">%2$s</div>',
				esc_attr( $slug ),
				$body
			);
		}

		return $out . '</div>';
	}

	/**
	 * Print the notices, for a theme placing them itself.
	 */
	public static function render() {
		echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by markup(), which filters each body through wp_kses_post().
	}

	/**
	 * Delete the notices, and anything the post-backed version left. Called on uninstall.
	 */
	public static function delete_all() {
		delete_option( self::OPT_NAME );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The post type is unregistered, so WP_Query has no type object; uninstall only.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", self::POST_TYPE ) );

		foreach ( $ids as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
	}
}
