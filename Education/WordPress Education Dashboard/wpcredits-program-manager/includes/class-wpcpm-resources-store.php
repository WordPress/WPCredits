<?php
/**
 * What Administrators change in Tools and resources: the rows they add and the built-in rows they hide.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option holds it, `array( 'hidden' => string[], 'rows' => array( id => row ), 'by' => int, 'at' => int )`, which no
 * page loads unless it asks (1.123.149). `WPCPM_Resources` puts it together with the rows the plugin knows, and
 * `WPCPM_Resources_View` is the screen that changes it.
 *
 * - The class has no words: a refusal is a reason, and the screen says it.
 * - Every write goes through `change()`, which reads the option again under a lock, so of two Administrators saving at
 *   once neither loses what the other did.
 * - Whatever the option holds, a reader gets the rows that can be read, and never an error.
 */
final class WPCPM_Resources_Store {

	const OPTION = 'wpcpm_resources';

	/** The lock around a write. */
	const LOCK = 'wpcpm_resources_lock';

	/** How long a write that never let go holds the others back, in seconds. */
	const LOCK_TTL = 10;

	/** How often a write asks for the lock, 50 milliseconds apart. */
	const LOCK_TRIES = 5;

	/** How many letters a row's name, its sentence and its address hold at most. */
	const NAME_MAX  = 80;
	const ABOUT_MAX = 160;
	const URL_MAX   = 2048;

	/** The page's groups and the roles, as `WPCPM_Resources` names them. */
	const GROUPS = array( 'slack', 'guides', 'tools' );
	const ROLES  = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' );

	/** The built-in rows, by the names `WPCPM_Resources` gives them: each can be hidden and shown again. */
	const BUILT_IN = array( 'join-slack', 'channel', 'channel-mentors', 'guide-student', 'guide-mentor', 'guide-institution', 'guide-sponsor', 'guide-administrator', 'handbook', 'start-here', 'faq', 'updates', 'playground', 'patterns', 'photos', 'openverse', 'translate', 'create-block-theme', 'plugin-check', 'team-matcher' );

	/** What a write answers. */
	const SAVED     = 'saved';
	const REFUSED   = 'refused';
	const GONE      = 'gone';
	const CHANGED   = 'changed';
	const BUSY      = 'busy';
	const NOT_SAVED = 'not-saved';

	/**
	 * The rows Administrators added, in their order.
	 *
	 * @return array<string, array{name: string, about: string, url: string, group: string, roles: string[], shown: bool}>
	 */
	public static function rows(): array {
		return self::read()['rows'];
	}

	/**
	 * The added rows shown to any of some roles, in their order.
	 *
	 * @param string[] $roles Of `ROLES`.
	 * @return array<string, array> As `rows()`.
	 */
	public static function rows_for( array $roles ): array {
		return array_filter(
			self::rows(),
			static function ( array $row ) use ( $roles ): bool {
				return $row['shown'] && array() !== array_intersect( $row['roles'], $roles );
			}
		);
	}

	/**
	 * The built-in rows that are hidden.
	 *
	 * @return string[] Of `BUILT_IN`.
	 */
	public static function hidden(): array {
		return self::read()['hidden'];
	}

	/**
	 * What an added row holds now, as a short mark: the edit form carries it, so a form opened before somebody else's save
	 * does not write over it.
	 *
	 * @param string $id The row.
	 * @return string '' for a row that is not there.
	 */
	public static function mark( string $id ): string {
		$row = self::rows()[ $id ] ?? null;

		return null === $row ? '' : self::mark_of( $row );
	}

	/**
	 * A row's words as they are kept: tags out, spaces single, and only the roles there are, in their order.
	 *
	 * @param array $typed `name`, `about`, `url`, `group` and `roles`, as a form sends them, unslashed.
	 * @return array{name: string, about: string, url: string, group: string, roles: string[]}
	 */
	public static function clean( array $typed ): array {
		$word = static function ( string $key ) use ( $typed ): string {
			return isset( $typed[ $key ] ) && is_scalar( $typed[ $key ] ) ? (string) $typed[ $key ] : '';
		};

		return array(
			'name'  => sanitize_text_field( $word( 'name' ) ),
			'about' => sanitize_text_field( $word( 'about' ) ),
			'url'   => trim( $word( 'url' ) ),
			'group' => in_array( $word( 'group' ), self::GROUPS, true ) ? $word( 'group' ) : '',
			'roles' => array_values( array_intersect( self::ROLES, is_array( $typed['roles'] ?? null ) ? array_filter( $typed['roles'], 'is_string' ) : array() ) ),
		);
	}

	/**
	 * What keeps a row from being saved.
	 *
	 * @param array $row As `clean()` answers it.
	 * @return array<string, string> A field => the reason: 'empty', 'long', or for the address one of `address()`'s.
	 */
	public static function problems( array $row ): array {
		return array_filter(
			array(
				'name'  => self::words_problem( $row['name'], self::NAME_MAX ),
				'about' => self::words_problem( $row['about'], self::ABOUT_MAX ),
				'url'   => self::address( $row['url'] )['why'],
				'group' => '' === $row['group'] ? 'empty' : '',
				'roles' => array() === $row['roles'] ? 'empty' : '',
			)
		);
	}

	/**
	 * A row's address: a page of this site, as its path too, or an https address of another.
	 *
	 * @param string $typed The address as typed.
	 * @return array{url: string, why: string} The whole address and '', or '' and why not: 'empty', 'long', 'not-address',
	 *                                         'http', 'sign-in' (a name or a password in it), 'admin' (a page of wp-admin
	 *                                         or the sign-in page) or 'airtable'.
	 */
	public static function address( string $typed ): array {
		$url = trim( $typed );
		$no  = static function ( string $why ): array {
			return array(
				'url' => '',
				'why' => $why,
			);
		};

		if ( '' === $url ) {
			return $no( 'empty' );
		}

		if ( strlen( $url ) > self::URL_MAX ) {
			return $no( 'long' );
		}

		// A browser reads a backslash as a slash and drops a line break, so an address with one leads elsewhere than it says.
		if ( 1 === preg_match( '/[\s\\\\<>"\x00-\x1f\x7f]/', $url ) ) {
			return $no( 'not-address' );
		}

		if ( 1 === preg_match( '#^/(?!/)#', $url ) ) {
			$url = home_url( $url );
		}

		// Checked as WordPress writes it in a link, since that is the address that is opened.
		$url    = 1 === preg_match( '#^https?://[^/?\#]#i', $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
		$parts  = '' === $url ? false : wp_parse_url( $url );
		$scheme = is_array( $parts ) ? strtolower( (string) ( $parts['scheme'] ?? '' ) ) : '';
		$host   = is_array( $parts ) ? rtrim( strtolower( (string) ( $parts['host'] ?? '' ) ), '.' ) : '';

		if ( '' === $scheme || '' === $host ) {
			return $no( 'not-address' );
		}

		// What stands before the first slash, not the parsed name alone: "https://@host/" has an empty one.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || 1 === preg_match( '#^https?://[^/?\#]*@#i', $url ) ) {
			return $no( 'sign-in' );
		}

		$home = wp_parse_url( home_url( '/' ) );
		$ours = is_array( $home ) && strtolower( (string) ( $home['host'] ?? '' ) ) === $host;

		if ( ! $ours && ( false === strpos( $host, '.' ) || 1 !== preg_match( '/^[a-z0-9.\-\x80-\xff]+\z/', $host ) ) ) {
			return $no( 'not-address' );
		}

		if ( 'airtable.com' === $host || '.airtable.com' === substr( $host, -13 ) ) {
			return $no( 'airtable' );
		}

		// This site's own pages stand on its own scheme, which is http only on a copy on one computer.
		if ( 'https' !== $scheme && ! ( $ours && strtolower( (string) ( $home['scheme'] ?? '' ) ) === $scheme ) ) {
			return $no( 'http' );
		}

		if ( 1 === preg_match( '#/(?:wp-admin(?:/|\z)|wp-login\.php)#', strtolower( rawurldecode( (string) ( $parts['path'] ?? '' ) ) ) ) ) {
			return $no( 'admin' );
		}

		return array(
			'url' => $url,
			'why' => '',
		);
	}

	/**
	 * Add a row at the end, or change one in its place. Whether it is shown stays as it was; a new one is shown.
	 *
	 * @param string $id    The row to change, or '' to add one.
	 * @param array  $typed As `clean()` takes it.
	 * @param string $mark  What `mark()` answered when the form was drawn, for a row that is changed.
	 * @return string `SAVED`, `REFUSED` for a row `problems()` finds fault with, `GONE`, `CHANGED` when somebody else saved
	 *                the row meanwhile, `BUSY` or `NOT_SAVED`.
	 */
	public static function save( string $id, array $typed, string $mark = '' ): string {
		$row = self::clean( $typed );

		if ( array() !== self::problems( $row ) ) {
			return self::REFUSED;
		}

		$row['url'] = self::address( $row['url'] )['url'];

		return self::change(
			static function ( array $stored ) use ( $id, $row, $mark ) {
				if ( '' === $id ) {
					do {
						$new = 'row-' . bin2hex( random_bytes( 4 ) );
					} while ( isset( $stored['rows'][ $new ] ) );

					$stored['rows'][ $new ] = $row + array( 'shown' => true );

					return $stored;
				}

				if ( ! isset( $stored['rows'][ $id ] ) ) {
					return self::GONE;
				}

				if ( self::mark_of( $stored['rows'][ $id ] ) !== $mark ) {
					return self::CHANGED;
				}

				$stored['rows'][ $id ] = $row + array( 'shown' => $stored['rows'][ $id ]['shown'] );

				return $stored;
			}
		);
	}

	/**
	 * Show a row or hide it: an added one, or a built-in one for everybody who has it.
	 *
	 * @param string $id   The row.
	 * @param bool   $show Whether it is shown.
	 * @return string `SAVED`, `GONE`, `BUSY` or `NOT_SAVED`.
	 */
	public static function show( string $id, bool $show ): string {
		return self::change(
			static function ( array $stored ) use ( $id, $show ) {
				if ( isset( $stored['rows'][ $id ] ) ) {
					$stored['rows'][ $id ]['shown'] = $show;

					return $stored;
				}

				if ( ! in_array( $id, self::BUILT_IN, true ) ) {
					return self::GONE;
				}

				$others           = array_values( array_diff( $stored['hidden'], array( $id ) ) );
				$stored['hidden'] = $show ? $others : array_merge( $others, array( $id ) );

				return $stored;
			}
		);
	}

	/**
	 * Put an added row next to another one.
	 *
	 * @param string $id    The row to move.
	 * @param string $by    The row it goes next to.
	 * @param string $where 'before' or 'after'.
	 * @return string `SAVED`, `GONE` when either is not there, `BUSY` or `NOT_SAVED`.
	 */
	public static function move( string $id, string $by, string $where ): string {
		return self::change(
			static function ( array $stored ) use ( $id, $by, $where ) {
				if ( ! isset( $stored['rows'][ $id ], $stored['rows'][ $by ] ) ) {
					return self::GONE;
				}

				$order = array_values( array_diff( array_keys( $stored['rows'] ), array( $id ) ) );
				$at    = array_search( $by, $order, true );

				if ( false === $at ) {
					return $stored;
				}

				array_splice( $order, 'before' === $where ? $at : $at + 1, 0, array( $id ) );
				$stored['rows'] = array_replace( array_flip( $order ), $stored['rows'] );

				return $stored;
			}
		);
	}

	/**
	 * Remove an added row.
	 *
	 * @param string $id The row.
	 * @return string `SAVED`, `GONE`, `BUSY` or `NOT_SAVED`.
	 */
	public static function remove( string $id ): string {
		return self::change(
			static function ( array $stored ) use ( $id ) {
				if ( ! isset( $stored['rows'][ $id ] ) ) {
					return self::GONE;
				}

				unset( $stored['rows'][ $id ] );

				return $stored;
			}
		);
	}

	/**
	 * What is stored, as far as it can be read: a row that is not whole, or whose address would be refused, is left out,
	 * and so is a name no built-in row has.
	 *
	 * @return array{hidden: string[], rows: array<string, array>}
	 */
	private static function read(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$hidden = is_array( $stored['hidden'] ?? null ) ? array_filter( $stored['hidden'], 'is_string' ) : array();
		$rows   = array();

		foreach ( is_array( $stored['rows'] ?? null ) ? $stored['rows'] : array() as $id => $row ) {
			if ( ! is_string( $id ) || 1 !== preg_match( '/^row-[0-9a-f]{8}\z/', $id ) || ! is_array( $row ) ) {
				continue;
			}

			$clean = self::clean( $row );

			if ( array() === self::problems( $clean ) ) {
				$rows[ $id ] = $clean + array( 'shown' => true === ( $row['shown'] ?? false ) );
			}
		}

		return array(
			'hidden' => array_values( array_intersect( array_unique( $hidden ), self::BUILT_IN ) ),
			'rows'   => $rows,
		);
	}

	/**
	 * Read what is stored under the lock, change it and write it.
	 *
	 * @param callable $change What is stored => the same changed, or the reason nothing is written.
	 * @return string `SAVED`, that reason, `BUSY` or `NOT_SAVED`.
	 */
	private static function change( callable $change ): string {
		$token = '';

		for ( $try = 0; '' === $token && $try < self::LOCK_TRIES; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );
		}

		if ( '' === $token ) {
			return self::BUSY;
		}

		try {
			// Past what this request's cache holds of the option, and its note that the option is not there.
			wp_cache_delete( self::OPTION, 'options' );

			$absent = wp_cache_get( 'notoptions', 'options' );

			if ( is_array( $absent ) && isset( $absent[ self::OPTION ] ) ) {
				unset( $absent[ self::OPTION ] );
				wp_cache_set( 'notoptions', $absent, 'options' );
			}

			$before = self::read();
			$after  = $change( $before );

			if ( ! is_array( $after ) ) {
				return (string) $after;
			}

			if ( $after === $before ) {
				return self::SAVED;
			}

			$after['by'] = get_current_user_id();
			$after['at'] = time();

			return update_option( self::OPTION, $after, false ) ? self::SAVED : self::NOT_SAVED;
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * What is wrong with a row's name or sentence.
	 *
	 * @param string $words The words, cleaned.
	 * @param int    $most  How many letters it holds at most.
	 * @return string 'empty', 'long' or ''.
	 */
	private static function words_problem( string $words, int $most ): string {
		if ( '' === $words ) {
			return 'empty';
		}

		return mb_strlen( $words, 'UTF-8' ) > $most ? 'long' : '';
	}

	/**
	 * A row's mark, as `mark()` answers it: of its words, not of whether it is shown, which a form does not change.
	 *
	 * @param array $row A row of `rows()`.
	 * @return string
	 */
	private static function mark_of( array $row ): string {
		return md5( (string) wp_json_encode( array_diff_key( $row, array( 'shown' => true ) ) ) );
	}
}
