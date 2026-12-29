<?php
/**
 * The Help Center's REST routes.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The routes the Help Center's store calls, under `wpcpm/v1/help/`, each for the signed-in account alone, behind
 * core's `wp_rest` nonce: `search`, the guide search; `ai-mentor`, the account's own AI Mentor card for the panel's
 * AI Mentor view; and `seen`, which notes the first open of the panel.
 *
 * The search ranks the site's own guide index (`WPCPM_Guide_Search::rank()`) over the audiences the account reads,
 * as Need help? does before it asks the model, and stops there: it never reaches an AI provider. Of what it ranks,
 * the sections whose heading holds every word searched come first, here alone; `rank()` itself, which the AI
 * Mentor also asks, is unchanged.
 */
class WPCPM_Help_Center_Routes {

	/** The routes' namespace. */
	const ROUTE_NAMESPACE = 'wpcpm/v1';

	/** The user meta that says the account has opened the Help Center: the button stops pulsing and hides its label. */
	const META_SEEN = 'wpcpm_help_seen';

	/** The fewest characters a search runs on. */
	const MIN_CHARS = 2;

	/** The most results a search answers. */
	const RESULTS = 6;

	/** How many passages a search asks the guide search for, so the six shown can put the sections named for the words first. */
	const POOL = 18;

	/** About how many characters a result's snippet holds. */
	const SNIPPET = 160;

	/** The most searches an account runs in a minute. */
	const SEARCHES = 120;

	/** The most characters of a search that are searched. */
	const MAX_CHARS = 200;

	/** How far before the first word found a snippet starts, in characters. */
	const LEAD = 40;

	/**
	 * Register the routes.
	 */
	public static function register(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/help/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => array( __CLASS__, 'signed_in' ),
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/help/ai-mentor',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ai_mentor' ),
				'permission_callback' => array( __CLASS__, 'ai_mentor_permission' ),
				'args'                => array(),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/help/seen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'seen' ),
				'permission_callback' => array( __CLASS__, 'signed_in' ),
				'args'                => array(),
			)
		);
	}

	/**
	 * Who may fetch the AI Mentor card: a signed-in account the AI Mentor lets in, while it runs.
	 *
	 * @return bool|WP_Error
	 */
	public static function ai_mentor_permission() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( ! WPCPM_Help_Center_Content::may_use_ai_mentor( wp_get_current_user() ) ) {
			return new WP_Error( 'wpcpm_help_no_ai_mentor', __( 'The AI Mentor is not available to you.', 'wpcredits-program-manager' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * The signed-in account's own AI Mentor card, as the Student Report Card draws it for a student, and for an
	 * Administrator using it as themselves: the panel's AI Mentor view starts it (`window.wpcpmTutorMount()`).
	 *
	 * @return WP_REST_Response|array `html`, the card's escaped markup.
	 */
	public static function ai_mentor() {
		return rest_ensure_response( array( 'html' => WPCPM_Tutor_Card::panel( wp_get_current_user() ) ) );
	}

	/**
	 * Who may call a route: a signed-in account. Core signs a cookie request in only with its `wp_rest` nonce.
	 *
	 * @return bool
	 */
	public static function signed_in(): bool {
		return is_user_logged_in();
	}

	/**
	 * The sentence a search refused by the limit answers.
	 *
	 * @return string
	 */
	public static function busy_message(): string {
		return __( 'That is a lot of searches at once. Wait a minute, then try again.', 'wpcredits-program-manager' );
	}

	/**
	 * Search the guides for the signed-in account: the sections it may read that match the words, best first.
	 *
	 * @param WP_REST_Request $request The request, with the words as `q`.
	 * @return WP_REST_Response|WP_Error|array `query` and `results`, each `key`, `heading`, `guide`, `url` and
	 *                                         `parts` (the snippet); 429 past the limit.
	 */
	public static function search( $request ) {
		$query = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $request->get_param( 'q' ) ) ) );
		$query = trim( mb_substr( $query, 0, self::MAX_CHARS, 'UTF-8' ) );

		if ( mb_strlen( $query, 'UTF-8' ) < self::MIN_CHARS ) {
			return rest_ensure_response(
				array(
					'query'   => $query,
					'results' => array(),
				)
			);
		}

		if ( ! WPCPM_Ceiling::claim( WPCPM_Ceiling::key( 'help_search', (string) get_current_user_id() ), self::SEARCHES, MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'wpcpm_help_busy', self::busy_message(), array( 'status' => 429 ) );
		}

		$user     = wp_get_current_user();
		$rows     = WPCPM_Guide_Search::rank( array( $query ), WPCPM_Guide_Sources::audiences_for( $user ), WPCPM_Guide_Sources::home_for( $user ), self::POOL, WPCPM_Guide_Sources::excluded_for( $user ) );
		$searched = self::words_of( $query );
		$named    = array();
		$results  = array();
		$pages    = array();

		foreach ( $rows as $row ) {
			// This site's page for the section, never the address the index was read at (a copy's index is the
			// live site's); each page looked up once.
			$kind     = (string) ( $row['kind'] ?? '' );
			$audience = (string) ( $row['audience'] ?? '' );

			if ( 'handbook' !== $kind && ! isset( $pages[ $kind . ':' . $audience ] ) ) {
				$pages[ $kind . ':' . $audience ] = WPCPM_Help_Center_Content::site_page( $kind, $audience );
			}

			$url = WPCPM_Help_Center_Content::section_url( (string) ( $row['url'] ?? '' ), $kind, $audience, $pages[ $kind . ':' . $audience ] ?? null );

			if ( '' === $url ) {
				continue;
			}

			$path    = array_values(
				array_filter(
					array_map( 'trim', explode( '>', (string) ( $row['heading'] ?? '' ) ) ),
					static function ( $part ) {
						return '' !== $part;
					}
				)
			);
			$guide   = trim( (string) ( $row['title'] ?? '' ) );
			$heading = array() !== $path ? (string) end( $path ) : $guide;

			$result = array(
				'key'     => 'r' . (int) ( $row['id'] ?? count( $results ) + count( $named ) ),
				'heading' => $heading,
				'guide'   => $guide,
				'url'     => $url,
				'parts'   => array(),
			);

			// A section whose heading, with the headings above it, holds every word searched comes first; the
			// rest keep the search's order (a search for "book a call" opens on Booking a call with your mentor).
			if ( self::holds_all( (string) ( $row['heading'] ?? '' ), $searched ) ) {
				$named[] = array( $result, (string) ( $row['body'] ?? '' ) );
			} else {
				$results[] = array( $result, (string) ( $row['body'] ?? '' ) );
			}
		}

		$shown = array();

		foreach ( array_slice( array_merge( $named, $results ), 0, self::RESULTS ) as $pair ) {
			$pair[0]['parts'] = self::snippet( $pair[1], $query );
			$shown[]          = $pair[0];
		}

		return rest_ensure_response(
			array(
				'query'   => $query,
				'results' => $shown,
			)
		);
	}

	/**
	 * The words of a search that count, each with its stem: the words typed of three letters or more that are not
	 * stop words (`WPCPM_Guide_Text::stop_words()`). "book a call" counts book and call.
	 *
	 * @param string $query The words searched.
	 * @return array<string, string> Word => its stem.
	 */
	private static function words_of( string $query ): array {
		$stop  = WPCPM_Guide_Text::stop_words();
		$typed = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();

		foreach ( is_array( $typed ) ? $typed : array() as $word ) {
			if ( mb_strlen( $word, 'UTF-8' ) >= 3 && ! isset( $stop[ $word ] ) ) {
				$out[ (string) $word ] = WPCPM_Guide_Text::stem( $word );
			}
		}

		return $out;
	}

	/**
	 * Whether a word of a page matches one of the words searched: by its stem, or by its start for a word typed in
	 * part ("avail" matches available). A word under three letters, or a stop word, never matches.
	 *
	 * @param string $word     The word.
	 * @param array  $searched `words_of()`.
	 * @return bool
	 */
	private static function matches( string $word, array $searched ): bool {
		$lower = mb_strtolower( $word, 'UTF-8' );

		if ( array() === $searched || mb_strlen( $lower, 'UTF-8' ) < 3 || isset( WPCPM_Guide_Text::stop_words()[ $lower ] ) ) {
			return false;
		}

		$stem = WPCPM_Guide_Text::stem( $lower );

		foreach ( $searched as $typed => $typed_stem ) {
			if ( $stem === $typed_stem || 0 === strpos( $lower, (string) $typed ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a text, such as a section's heading path, holds every word searched. With no word that counts, no.
	 *
	 * @param string $text     The text.
	 * @param array  $searched `words_of()`.
	 * @return bool
	 */
	private static function holds_all( string $text, array $searched ): bool {
		$found = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

		if ( array() === $searched || ! is_array( $found ) ) {
			return false;
		}

		foreach ( $searched as $typed => $typed_stem ) {
			$one = array( (string) $typed => $typed_stem );
			$hit = false;

			foreach ( $found as $word ) {
				if ( self::matches( $word, $one ) ) {
					$hit = true;
					break;
				}
			}

			if ( ! $hit ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A result's snippet: about `$length` characters of the body, from a little before the first word searched,
	 * cut at whole words with three dots where it was cut, as parts of plain text, each marked when it matches a
	 * word searched (`matches()`): never a word under three letters or a stop word, so "book a call" marks no "a".
	 *
	 * @param string $body   The passage's text.
	 * @param string $query  The words searched.
	 * @param int    $length About how many characters.
	 * @return array<int, array{text: string, mark: bool}>
	 */
	public static function snippet( string $body, string $query, int $length = self::SNIPPET ): array {
		$body = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $body ) ) );

		if ( '' === $body ) {
			return array();
		}

		$searched = self::words_of( $query );
		$is       = static function ( string $word ) use ( $searched ): bool {
			return self::matches( $word, $searched );
		};

		$total = mb_strlen( $body, 'UTF-8' );
		$from  = 0;
		$to    = $total;

		if ( $total > $length ) {
			$first = 0;

			if ( preg_match_all( '/[\p{L}\p{N}]+/u', $body, $words, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $words[0] as $found ) {
					if ( $is( $found[0] ) ) {
						$first = mb_strlen( substr( $body, 0, $found[1] ), 'UTF-8' );
						break;
					}
				}
			}

			$from = max( 0, min( $first - self::LEAD, $total - $length ) );

			if ( $from > 0 ) {
				$space = mb_strpos( $body, ' ', $from, 'UTF-8' );
				$from  = false === $space ? $from : $space + 1;
			}

			$to = min( $total, $from + $length );

			if ( $to < $total ) {
				$space = mb_strrpos( mb_substr( $body, 0, $to + 1, 'UTF-8' ), ' ', 0, 'UTF-8' );
				$to    = false === $space || $space <= $from ? $to : $space;
			}
		}

		$window = trim( mb_substr( $body, $from, $to - $from, 'UTF-8' ) );
		$window = ( $from > 0 ? '...' : '' ) . $window . ( $to < $total ? '...' : '' );
		$parts  = array();
		$at     = 0;

		if ( preg_match_all( '/[\p{L}\p{N}]+/u', $window, $words, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $words[0] as $found ) {
				if ( ! $is( $found[0] ) ) {
					continue;
				}

				if ( $found[1] > $at ) {
					$parts[] = array(
						'text' => substr( $window, $at, $found[1] - $at ),
						'mark' => false,
					);
				}

				$parts[] = array(
					'text' => $found[0],
					'mark' => true,
				);
				$at      = $found[1] + strlen( $found[0] );
			}
		}

		if ( $at < strlen( $window ) ) {
			$parts[] = array(
				'text' => substr( $window, $at ),
				'mark' => false,
			);
		}

		return $parts;
	}

	/**
	 * Note that the signed-in account has opened the Help Center. It takes no account: it writes its caller's.
	 *
	 * @return WP_REST_Response|array
	 */
	public static function seen() {
		update_user_meta( get_current_user_id(), self::META_SEEN, 1 );

		return rest_ensure_response( array( 'seen' => true ) );
	}
}
