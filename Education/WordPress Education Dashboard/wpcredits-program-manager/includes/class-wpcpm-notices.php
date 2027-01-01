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
 * Up to two notices per audience - students, mentors, institutions, sponsors, administrators -
 * the newer first. A notice shows until somebody removes it, or through its last day when it has
 * one, and then no longer, without anybody doing anything. An ended notice stays in the store, for
 * the list of notices, until somebody removes it or writes it anew.
 *
 * **A person can be in more than one audience, and sees every notice that applies.** An
 * administrator who also mentors gets both, in that order. The alternative - picking the
 * "most specific" audience - would silently withhold a notice from exactly the people who
 * hold two roles, which is the group most likely to need it.
 *
 * **Each notice is a piece of markup in one option, edited in the classic editor.** A notice
 * is a paragraph or two with a link in it. Holding a few of those in an option and editing
 * them where the rest of the plugin's settings are edited keeps the whole feature on one
 * screen; the block editor briefly used instead had to be a post type to exist at all, which
 * bought revisions and autosave for content that does not need either, and moved editing off
 * to a screen with no way back to the tool.
 *
 * **What one option holds, and who else reads it.** Under each audience's slug stands the markup of
 * one notice, as it always has: an older version of this plugin reads and writes that, and so does a
 * scheduled task outside the plugin (`body()`, `replace()`). It is the oldest notice that shows.
 * What an older version does not know stands beside it under `MORE`, which it leaves alone: that
 * notice's number and last day, kept with the fingerprint of its words, so words an older version
 * puts in its place never take over its last day; and the group's other notices. Only `read()` and
 * `pack()` know this shape. Everything else sees a list of notices, each with its number (`id`), its
 * markup (`body`) and its last day (`until`, `Y-m-d`, or '' for none).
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

	/** The script that takes a notice off an open page once its last day has passed. */
	const SCRIPT = 'wpcpm-notices';

	/** The key of the option, no audience's, under which an audience's last days and other notices stand. */
	const MORE = 'more';

	/** How many notices show for one audience. */
	const MOST = 2;

	/** What a write answers: the notice is stored, somebody else changed it since, the site could not write it, or two show already. */
	const STORED  = 'stored';
	const CHANGED = 'changed';
	const BUSY    = 'busy';
	const FULL    = 'full';

	/** How often a write reads again when the notices change under it. */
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
		$stored   = get_option( self::OPT_NAME, array() );
		$stored   = is_array( $stored ) ? $stored : array();

		foreach ( array_keys( self::audiences() ) as $slug ) {
			$stored[ $slug ] = isset( $stored[ $slug ] ) ? trim( (string) $stored[ $slug ] ) : '';

			// Anything written since the upgrade wins over every older copy. This is what
			// makes the recovery safe to re-run: a notice somebody has rewritten is never
			// reverted, and one they deliberately emptied is only refilled if an older copy
			// still exists - which, for a notice that has been through the new editor, it
			// does not.
			if ( '' !== $stored[ $slug ] ) {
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
	 * The one notice of each audience that `body()` answers with.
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
			$own          = self::own( self::read( $stored, $slug ) );
			$out[ $slug ] = null === $own ? '' : $own['body'];
		}

		return $out;
	}

	/**
	 * One audience's notice, as written: of two that show the older, which is the one it was before there could be two.
	 *
	 * @param string $slug Audience slug.
	 * @return string '' when none shows.
	 */
	public static function body( $slug ) {
		$bodies = self::bodies();

		return isset( $bodies[ $slug ] ) ? $bodies[ $slug ] : '';
	}

	/**
	 * Every notice of one audience, the newest first, the ended ones among them.
	 *
	 * @param string $slug Audience slug.
	 * @return array<int, array{id: int, body: string, until: string}> By their numbers.
	 */
	public static function all( string $slug ): array {
		$stored = get_option( self::OPT_NAME, array() );

		return is_array( $stored ) && array_key_exists( $slug, self::audiences() ) ? self::read( $stored, $slug ) : array();
	}

	/**
	 * The notices among these that show now, in their order.
	 *
	 * @param array $notices As `all()` answers them.
	 * @return array<int, array{id: int, body: string, until: string}>
	 */
	public static function showing( array $notices ): array {
		return array_filter(
			$notices,
			static function ( $one ) {
				return ! self::ended( $one['until'] );
			}
		);
	}

	/**
	 * One notice of an audience: by its number, or, for an address or a form from before there could be two, the one that
	 * was there then: number 0, which a notice of that time keeps, or else the one `body()` answers with, or else the
	 * newest that has ended.
	 *
	 * @param string   $slug Audience slug.
	 * @param int|null $id   The notice's number; null for the address that names none.
	 * @return array{id: int, body: string, until: string}|null
	 */
	public static function one( string $slug, ?int $id = null ): ?array {
		$all = self::all( $slug );

		if ( null !== $id ) {
			return $all[ $id ] ?? null;
		}

		$first = reset( $all );

		return $all[0] ?? self::own( $all ) ?? ( false === $first ? null : $first );
	}

	/**
	 * The moment a last day is over: the start of the day after it on the site's clock, which is not always 24 hours after
	 * the start of the day.
	 *
	 * @param string $until A day, `Y-m-d`.
	 * @return int A Unix time, or 0 for what is no day.
	 */
	public static function ends( string $until ): int {
		if ( '' === self::day( $until ) ) {
			return 0;
		}

		list( $year, $month, $day ) = array_map( 'intval', explode( '-', $until ) );

		return ( new DateTimeImmutable( 'now', wp_timezone() ) )->setDate( $year, $month, $day + 1 )->setTime( 0, 0 )->getTimestamp();
	}

	/**
	 * Whether a notice with this last day has ended.
	 *
	 * @param string $until Its last day, or '' for none.
	 * @return bool
	 */
	public static function ended( string $until ): bool {
		$ends = self::ends( $until );

		return $ends > 0 && $ends <= time();
	}

	/**
	 * A last day as it is stored: a day there is, written `Y-m-d`.
	 *
	 * @param mixed $value What was posted or stored.
	 * @return string '' for anything else.
	 */
	public static function day( $value ): string {
		return is_string( $value ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : '';
	}

	/**
	 * An audience's notices out of the option's value.
	 *
	 * @param array  $stored The option's value.
	 * @param string $slug   Audience slug.
	 * @return array<int, array{id: int, body: string, until: string}> By their numbers, the newest first.
	 */
	private static function read( array $stored, string $slug ): array {
		$more = isset( $stored[ self::MORE ] ) && is_array( $stored[ self::MORE ] ) && isset( $stored[ self::MORE ][ $slug ] ) ? (array) $stored[ self::MORE ][ $slug ] : array();
		$out  = array();

		foreach ( isset( $more['rest'] ) ? (array) $more['rest'] : array() as $one ) {
			if ( is_array( $one ) && isset( $one['id'], $one['body'] ) && '' !== trim( (string) $one['body'] ) ) {
				$out[ (int) $one['id'] ] = self::notice( (int) $one['id'], trim( (string) $one['body'] ), $one['until'] ?? '' );
			}
		}

		$body = isset( $stored[ $slug ] ) ? trim( (string) $stored[ $slug ] ) : '';

		if ( '' !== $body ) {
			$own = isset( $more['own'] ) ? (array) $more['own'] : array();
			// What is known of other words, an older version having written these since, is not true of these.
			$own = ( $own['of'] ?? '' ) === self::fingerprint( $body ) ? $own : array();
			$id  = (int) ( $own['id'] ?? 0 );

			while ( isset( $out[ $id ] ) ) {
				++$id;
			}

			$out[ $id ] = self::notice( $id, $body, $own['until'] ?? '' );
		}

		krsort( $out );

		return $out;
	}

	/**
	 * The option's value with an audience's notices in it, the others as they were.
	 *
	 * @param array  $stored  The option's value.
	 * @param string $slug    Audience slug.
	 * @param array  $notices The audience's notices, by their numbers.
	 * @return array
	 */
	private static function pack( array $stored, string $slug, array $notices ): array {
		krsort( $notices );

		$own  = self::own( $notices );
		$more = array();

		if ( null !== $own ) {
			unset( $notices[ $own['id'] ] );

			// A notice from before, with no last day, is stored as it was then.
			if ( 0 !== $own['id'] || '' !== $own['until'] ) {
				$more['own'] = array(
					'of'    => self::fingerprint( $own['body'] ),
					'id'    => $own['id'],
					'until' => $own['until'],
				);
			}
		}

		if ( $notices ) {
			$more['rest'] = array_values( $notices );
		}

		$stored[ $slug ] = null === $own ? '' : $own['body'];
		$all             = isset( $stored[ self::MORE ] ) && is_array( $stored[ self::MORE ] ) ? $stored[ self::MORE ] : array();

		unset( $all[ $slug ], $stored[ self::MORE ] );

		if ( $more ) {
			$all[ $slug ] = $more;
		}

		return $all ? array_merge( $stored, array( self::MORE => $all ) ) : $stored;
	}

	/**
	 * A notice, as everything outside `read()` and `pack()` sees it.
	 *
	 * @param int    $id    Its number: 0 for one from before there could be two, else the time it was written.
	 * @param string $body  Its markup.
	 * @param mixed  $until Its last day.
	 * @return array{id: int, body: string, until: string}
	 */
	private static function notice( int $id, string $body, $until ): array {
		return array(
			'id'    => $id,
			'body'  => $body,
			'until' => self::day( $until ),
		);
	}

	/**
	 * The oldest of these notices that shows: the one that stands under the audience's own slug.
	 *
	 * @param array $notices The newest first.
	 * @return array{id: int, body: string, until: string}|null
	 */
	private static function own( array $notices ): ?array {
		$showing = self::showing( $notices );

		return $showing ? end( $showing ) : null;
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
	 * A mark of a notice as a page draws it, its words and its last day, for a form to say what it was drawn with. Of a
	 * notice with no last day it is the fingerprint of its words, as it was before a notice could have one.
	 *
	 * @param string $body  Its markup.
	 * @param string $until Its last day, or ''.
	 * @return string
	 */
	public static function mark( string $body, string $until ): string {
		return '' === $until ? self::fingerprint( $body ) : WPCPM_Settings::fingerprint( self::clean( $body ) . "\n" . $until );
	}

	/**
	 * A mark of all the notices of an audience, for the form a new one is written in: with none, the fingerprint of no words.
	 *
	 * @param array $notices As `all()` answers them.
	 * @return string
	 */
	public static function marks( array $notices ): string {
		$marks = '';

		foreach ( $notices as $one ) {
			$marks .= $one['id'] . ':' . self::mark( $one['body'], $one['until'] ) . ' ';
		}

		return '' === $marks ? self::fingerprint( '' ) : WPCPM_Settings::fingerprint( $marks );
	}

	/**
	 * Replace one audience's notice, the one `body()` answers with, only while it is still the one a page was drawn with, and
	 * leave the others as stored. For who knows no numbers: a page an older version drew, and a scheduled task outside the
	 * plugin that ends a notice. Words put in the place of others keep the last day those had.
	 *
	 * @param string $audience Audience slug.
	 * @param string $body     Markup, unslashed; '' ends the notice.
	 * @param string $drawn    The fingerprint of the notice the page was drawn with.
	 * @return string `STORED` when the notice now is this body, or reads the same, `CHANGED` when somebody else changed it since, and nothing
	 *                was written, `BUSY` when the site could not read or write it.
	 */
	public static function replace( $audience, $body, $drawn ) {
		$body = self::clean( $body );

		return self::change(
			(string) $audience,
			static function ( array $notices ) use ( $body, $drawn ) {
				$own = self::own( $notices );
				$now = null === $own ? '' : $own['body'];

				if ( self::reads_the_same( $now, $body ) ) {
					return self::STORED;
				}

				if ( self::fingerprint( $now ) !== (string) $drawn ) {
					return self::CHANGED;
				}

				$id = null === $own ? self::next_id( $notices ) : $own['id'];

				return self::with( $notices, $id, $body, null === $own ? '' : $own['until'] );
			}
		);
	}

	/**
	 * Write one notice of an audience: a new one, or one that is there, only while it is still the one a page was drawn with.
	 *
	 * A new one stands first, and so does one that has ended and is written anew with a later last day or none. Neither is
	 * written while two show. One pressed twice is written once.
	 *
	 * @param string   $audience Audience slug.
	 * @param int|null $id       The notice's number, or null for a new one.
	 * @param string   $body     Markup, unslashed; '' takes the notice away.
	 * @param string   $until    Its last day, `Y-m-d`, or '' for none.
	 * @param string   $drawn    What the page was drawn with: `mark()` of the notice, or `marks()` of all for a new one.
	 * @return array{0: string, 1: int|null} `STORED`, `CHANGED`, `BUSY` or `FULL`, and the notice's number from now on.
	 */
	public static function write( string $audience, ?int $id, string $body, string $until, string $drawn ): array {
		$body  = self::clean( $body );
		$until = self::day( $until );
		$at    = $id;

		$result = self::change(
			$audience,
			static function ( array $notices ) use ( $id, $body, $until, $drawn, &$at ) {
				$was = null === $id ? null : ( $notices[ $id ] ?? null );
				$at  = $id;

				// The press before this one has made it, or moved it to the front.
				foreach ( null === $was ? $notices : array( $was ) as $one ) {
					if ( $until === $one['until'] && self::reads_the_same( $one['body'], $body ) ) {
						$at = $one['id'];

						return self::STORED;
					}
				}

				if ( null === $was && '' === $body ) {
					return self::STORED;
				}

				if ( null !== $id && null === $was ) {
					return self::CHANGED;
				}

				$appears = '' !== $body && ! self::ended( $until ) && ( null === $was || self::ended( $was['until'] ) );

				if ( $appears && count( self::showing( $notices ) ) >= self::MOST ) {
					return self::FULL;
				}

				if ( ( null === $was ? self::marks( $notices ) : self::mark( $was['body'], $was['until'] ) ) !== $drawn ) {
					return self::CHANGED;
				}

				$at = null === $was || $appears ? self::next_id( $notices ) : $id;

				if ( null !== $was ) {
					unset( $notices[ $id ] );

					// The visual editor drops the paragraphs' tags, which `html()` puts back: words that read the same stay as stored.
					$body = self::reads_the_same( $was['body'], $body ) ? $was['body'] : $body;
				}

				return self::with( $notices, $at, $body, $until );
			}
		);

		return array( $result, $at );
	}

	/**
	 * The number a notice has now: its own or, where it ended and was made to show again since, the later one that its words
	 * stand under.
	 *
	 * @param array  $notices As `all()` answers them.
	 * @param int    $id      The number a page was drawn with.
	 * @param string $words   `fingerprint()` of the words that page was drawn with.
	 * @return int|null Null when it is gone.
	 */
	public static function number_now( array $notices, int $id, string $words ): ?int {
		if ( isset( $notices[ $id ] ) ) {
			return $id;
		}

		foreach ( $notices as $one ) {
			if ( $one['id'] > $id && self::fingerprint( $one['body'] ) === $words ) {
				return $one['id'];
			}
		}

		return null;
	}

	/**
	 * Take one notice of an audience away, only while it is still the one a page was drawn with.
	 *
	 * @param string $audience Audience slug.
	 * @param int    $id       The notice's number.
	 * @param string $drawn    `mark()` of the notice the page was drawn with.
	 * @param string $words    `fingerprint()` of its words then.
	 * @return string `STORED` when it is gone, before this too, `CHANGED`, also when it has a new number, or `BUSY`.
	 */
	public static function remove( string $audience, int $id, string $drawn, string $words ): string {
		return self::change(
			$audience,
			static function ( array $notices ) use ( $id, $drawn, $words ) {
				$now = self::number_now( $notices, $id, $words );

				if ( null === $now ) {
					return self::STORED;
				}

				return $now === $id && self::mark( $notices[ $id ]['body'], $notices[ $id ]['until'] ) === $drawn ? self::with( $notices, $id, '', '' ) : self::CHANGED;
			}
		);
	}

	/**
	 * Notices with one of them written, or taken away when it has no words.
	 *
	 * @param array  $notices By their numbers.
	 * @param int    $id      Its number.
	 * @param string $body    Its markup, as `clean()` answers it.
	 * @param string $until   Its last day, or ''.
	 * @return array
	 */
	private static function with( array $notices, int $id, string $body, string $until ): array {
		unset( $notices[ $id ] );

		return '' === $body ? $notices : $notices + array( $id => self::notice( $id, $body, $until ) );
	}

	/**
	 * The number of a notice written now: the time, and later than every other of its audience.
	 *
	 * @param array $notices By their numbers.
	 * @return int
	 */
	private static function next_id( array $notices ): int {
		return max( time(), $notices ? max( array_keys( $notices ) ) + 1 : 0 );
	}

	/**
	 * Whether two bodies are the same to who reads them. The visual editor drops the paragraphs' tags, which `html()` puts
	 * back.
	 *
	 * @param string $stored A stored body.
	 * @param string $body   A body as `clean()` answers it.
	 * @return bool
	 */
	private static function reads_the_same( string $stored, string $body ): bool {
		$stored = self::clean( $stored );

		return $stored === $body || ( '' !== $body && '' !== $stored && self::html( $stored ) === self::html( $body ) );
	}

	/**
	 * Change one audience's notices in one step, and leave the others as stored.
	 *
	 * All notices are one option, and more than one hand writes it: two Administrators, and a scheduled task outside
	 * the plugin that ends a notice. A lock of the plugin's own would not hold that task back. So the write is one statement
	 * that names the value read, as `WPCPM_Lock` and the sponsor codes take a row over: it changes nothing when the row is no
	 * longer that value. Then the row is read again, and the press goes on only while the audience's notices still allow it,
	 * which `$work` decides each time. The other notices are always the ones just read, never an older copy.
	 *
	 * The row is read from the table, since the options cache may answer with a value from before another request's write. It
	 * is compared by a checksum the database makes, letter for letter: the column's own comparison takes "Reports" and
	 * "reports" for the same.
	 *
	 * @param string   $audience Audience slug.
	 * @param callable $work     Takes the audience's notices, by their numbers, and answers them as they are to be, or, to
	 *                           write nothing, the result.
	 * @return string `STORED`, `BUSY` when the site could not read or write, or what `$work` answered.
	 */
	private static function change( string $audience, callable $work ): string {
		global $wpdb;

		$result = self::BUSY;

		if ( ! array_key_exists( $audience, self::audiences() ) ) {
			return $result;
		}

		for ( $try = 0; $try < self::TRIES && self::BUSY === $result; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The row itself, which the options cache must not answer.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, MD5( option_value ) AS checksum FROM {$wpdb->options} WHERE option_name = %s", self::OPT_NAME ) );

			if ( '' !== (string) $wpdb->last_error ) {
				break;
			}

			$stored  = $row ? maybe_unserialize( $row->option_value ) : array();
			$stored  = is_array( $stored ) ? $stored : array();
			$notices = $work( self::read( $stored, $audience ) );

			if ( ! is_array( $notices ) ) {
				$result = (string) $notices;
				break;
			}

			$value = maybe_serialize( self::pack( $stored, $audience, $notices ) );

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
	 * Register the stylesheet and the script, and load the one only when there is a notice to dress, the other only when one
	 * of them has a last day.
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

		$notices = self::current();

		if ( ! empty( $notices ) ) {
			wp_enqueue_style( self::STYLE );
		}

		if ( array_intersect_key( self::$ends, $notices ) ) {
			wp_enqueue_script( self::SCRIPT, WPCPM_PLUGIN_URL . 'assets/js/notices.js', array(), WPCPM_VERSION, true );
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
	 * When the notices of `current()` end: a notice's key there, for one with a last day, and the Unix time.
	 *
	 * @var array<string, int>
	 */
	private static $ends = array();

	/**
	 * The notices to show the current user, in audience order, the newer of an audience's two first.
	 *
	 * @return array<string, string> Audience slug → rendered notice HTML. An audience's second notice has `:2` after the slug.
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

		foreach ( array_keys( self::audiences() ) as $slug ) {
			$showing = self::showing( self::all( $slug ) );

			if ( ! $showing || ! self::applies_to( $slug ) ) {
				continue;
			}

			foreach ( array_slice( $showing, 0, self::MOST ) as $at => $one ) {
				$key         = 0 === $at ? $slug : $slug . ':' . ( $at + 1 );
				$out[ $key ] = self::html( $one['body'] );

				if ( '' !== $one['until'] ) {
					self::$ends[ $key ] = self::ends( $one['until'] );
				}
			}
		}

		/**
		 * Filter the notices about to be shown.
		 *
		 * @param array<string, string> $out Audience slug → rendered HTML; an audience's second notice has `:2` after its slug.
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
		return self::wrap( self::current(), self::$ends );
	}

	/**
	 * One audience's saved notices as its people see them, for the page an Administrator edits them on: drawn by the code that
	 * draws them on theirs, whoever is looking. A theme that leaves a notice off the page it links to
	 * (`wpcpm_current_notices`) is not asked: what it would answer is about this page, not about theirs.
	 *
	 * Two things are for this page alone. The tags are balanced, so a notice with a closing tag too many cannot close the
	 * page's own parts. And an opening bracket goes out as its number: this is page content, in which WordPress would run a
	 * shortcode, while its people read it as text.
	 *
	 * @param string $slug Audience slug.
	 * @return string '' when none shows.
	 */
	public static function preview( $slug ) {
		$notices = array();

		foreach ( array_values( self::showing( self::all( (string) $slug ) ) ) as $at => $one ) {
			$notices[ 0 === $at ? $slug : $slug . ':' . ( $at + 1 ) ] = str_replace( '[', '&#91;', force_balance_tags( self::html( $one['body'] ) ) );
		}

		return self::wrap( $notices );
	}

	/**
	 * Notices in their strip, or an empty string for none.
	 *
	 * @param array<string, string> $notices As `current()` answers them: filtered markup.
	 * @param array<string, int>    $ends    When they end, for those with a last day, by the same keys.
	 * @return string
	 */
	private static function wrap( array $notices, array $ends = array() ) {
		if ( empty( $notices ) ) {
			return '';
		}

		$out = '<div class="wpcpm-notices" role="region" aria-label="'
			. esc_attr__( 'Program notices', 'wpcredits-program-manager' ) . '">';

		foreach ( $notices as $key => $body ) {
			$out .= sprintf(
				'<div class="wpcpm-notices__item wpcpm-notices__item--%1$s"%2$s>%3$s</div>',
				esc_attr( explode( ':', (string) $key )[0] ),
				// The moment it ends, for the script: a page kept in a cache, or open since yesterday, was drawn before it.
				isset( $ends[ $key ] ) ? ' data-wpcpm-ends="' . (int) $ends[ $key ] . '"' : '',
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
