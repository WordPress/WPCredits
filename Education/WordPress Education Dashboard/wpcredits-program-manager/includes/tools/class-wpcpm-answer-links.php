<?php
/**
 * The pages of this site an answer names, as links.
 *
 * Need help? and the AI Mentor write their answers as text, and a guide gives a page as its path, such as
 * /institution-application/. Shown as it stands, the reader has to type it. Every place that shows an answer asks this
 * class instead, which makes a link of what it can vouch for and leaves the rest as words:
 *
 * - **a page of this site**, by its path or its full address, while it is published; one with a request after it
 *   (`?action=...`) only where the request names a view of a dashboard;
 * - **WordPress.org and its sites**, over https, which the guides send people to.
 *
 * Every other address stays words: a model can be talked into writing one, and a click is the step that would count.
 *
 * `for_model()` is the list of pages the model is given, so that it can name a page with its address at all: the passages
 * it answers from are the guides' text, without what their links go to.
 *
 * @package WPCredits_Program_Manager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds the addresses in an answer and makes links of them.
 */
final class WPCPM_Answer_Links {

	/**
	 * A path of this site, or an address with its scheme: not inside a word, a number or a longer address, and not the start of a longer
	 * one. A whole address ends at a space, a bracket, a quote or a sign that ends a phrase in any script.
	 */
	const ADDRESS = '~(?<![\p{L}\p{N}/.:@_\-])(?:https?://[^\s<>"\'`\[\]()\x{201C}\x{201D}\x{2018}\x{2019}\x{AB}\x{BB}\x{2026}\x{964}\x{60C}\x{61B}\x{61F}\x{3001}\x{3002}\x{FF0C}\x{FF1A}\x{FF1B}\x{FF01}\x{FF1F}]+|(?>/[a-z0-9][a-z0-9\-]*(?:/[a-z0-9\-]+)*/?(?:\?[a-z0-9_=&%\-]+)?(?:\#[a-z0-9_\-]+)?)(?![a-z0-9_%/]|(?<!/)\.\p{L}))~iu';

	/** How many different addresses of one answer are looked up: an answer names a few, and each may cost a query. */
	const MOST = 20;

	/** What a request after a page's address may name: where on a dashboard it opens. */
	const VIEW = '/^wpcpm_(?:view|page|settings)=[a-z0-9\-]+(?:&wpcpm_(?:view|page|settings)=[a-z0-9\-]+)*$/';

	/**
	 * The addresses already looked up in this request: the address as written => where it goes, or ''.
	 *
	 * @var array<string, string>
	 */
	private static $known = array();

	/**
	 * The pages the model is told of, by the name people know them by. The sponsors' form is not among them while
	 * sponsorship is not promoted.
	 *
	 * @return array<string, string> Name => path, of the forms that are open and the dashboards that have a page.
	 */
	private static function pages(): array {
		$pages = array();

		foreach ( array(
			'Student registration form'    => 'WPCPM_Student_Registration_Form',
			'Student interest form'        => 'WPCPM_Student_Interest_Form',
			'Mentor application form'      => 'WPCPM_Mentor_Application_Form',
			'Institution application form' => 'WPCPM_Institution_Application',
			'Student Report Card'          => 'WPCPM_Students_Dashboard',
			'Mentor Report Card'           => 'WPCPM_Mentors_Dashboard',
			'Institution Dashboard'        => 'WPCPM_Institutions_Dashboard',
			'Administrator Dashboard'      => 'WPCPM_Administrators_Dashboard',
		) as $name => $class ) {
			if ( ! class_exists( $class ) || ! is_callable( array( $class, 'page_url' ) ) || ( is_callable( array( $class, 'is_open' ) ) && ! $class::is_open() ) ) {
				continue;
			}

			$url  = (string) $class::page_url();
			$home = home_url( '/' );

			if ( '' !== $url && $url !== $home && 0 === strpos( $url, $home ) ) {
				$pages[ $name ] = '/' . substr( $url, strlen( $home ) );
			}
		}

		return $pages;
	}

	/**
	 * The pages of this site, for the model's instructions; '' when there are none.
	 *
	 * @return string One page a line, after the sentence that says what to do with them.
	 */
	public static function for_model(): string {
		$lines = array();

		foreach ( self::pages() as $name => $path ) {
			$lines[] = $name . ' (' . $path . ')';
		}

		return $lines ? 'Pages of this site, each with its address. When you send the reader to one of them, write its name and then its address in round brackets, exactly as here, and the site makes it a link. Give no other address of this site unless a passage holds it.' . "\n" . implode( "\n", $lines ) : '';
	}

	/**
	 * Where an address goes, when it may be a link.
	 *
	 * @param string $address The address as written, a path or a whole one.
	 * @return string The whole address, or '' for one that stays words.
	 */
	private static function goes_to( string $address ): string {
		if ( isset( self::$known[ $address ] ) ) {
			return self::$known[ $address ];
		}

		$home = home_url( '/' );
		$url  = '/' === $address[0] ? rtrim( $home, '/' ) . $address : $address;
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$to   = '';

		// A backslash or a name before the host makes a browser go elsewhere than the words say.
		if ( false !== strpos( $url, '\\' ) || null !== wp_parse_url( $url, PHP_URL_USER ) ) {
			$to = '';
		} elseif ( strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) === $host ) {
			$request = (string) wp_parse_url( $url, PHP_URL_QUERY );

			if ( '' === $request || 1 === preg_match( self::VIEW, $request ) ) {
				$id = (int) url_to_postid( $url );
				$to = $id && 'publish' === get_post_status( $id ) ? $url : '';
			}
		} elseif ( 1 === preg_match( '/^(?:[a-z0-9\-]+\.)*wordpress\.org$/', $host ) && 0 === stripos( $url, 'https://' ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- A host name.
			$to = $url;
		}

		self::$known[ $address ] = '' === $to ? '' : (string) esc_url_raw( $to );

		return self::$known[ $address ];
	}

	/**
	 * An answer in pieces, in order: its words as they stand, and its links.
	 *
	 * @param string              $text  The answer, as text.
	 * @param array<string, bool> $asked The addresses looked up so far, for an answer that comes in parts (`in_html()`).
	 * @return array<int, array{text: string, url: string}> Each piece's words, and where it goes, or '' for plain words. Empty
	 *                     when the answer holds no link.
	 */
	public static function pieces( string $text, array &$asked = array() ): array {
		if ( ! preg_match_all( self::ADDRESS, $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}

		$pieces = array();
		$from   = 0;

		foreach ( $matches[0] as $match ) {
			$address = rtrim( $match[0], '.,;:!?*' );

			if ( '' === $address || ( count( $asked ) >= self::MOST && ! isset( $asked[ $address ] ) ) ) {
				continue;
			}

			$asked[ $address ] = true;
			$url               = self::goes_to( $address );

			if ( '' === $url ) {
				continue;
			}

			$at     = $match[1];
			$end    = $at + strlen( $address );
			$words  = $address;
			$before = substr( $text, $from, $at - $from );

			// A page's own name with its own address after it in brackets, as the model is asked to write it, is one link.
			if ( ')' === substr( $text, $end, 1 ) && ' (' === substr( $before, -2 ) ) {
				foreach ( self::pages() as $name => $path ) {
					$written = (string) substr( $before, -2 - strlen( $name ), strlen( $name ) );

					if ( 0 === strcasecmp( $written, $name ) && rtrim( home_url( $path ), '/' ) === rtrim( (string) preg_replace( '/[?#].*/', '', $url ), '/' ) ) {
						$words  = $written;
						$before = substr( $before, 0, -2 - strlen( $name ) );
						++$end;
						break;
					}
				}
			}

			if ( '' !== $before ) {
				$pieces[] = array(
					'text' => $before,
					'url'  => '',
				);
			}

			$pieces[] = array(
				'text' => $words,
				'url'  => $url,
			);
			$from     = $end;
		}

		if ( $pieces && '' !== (string) substr( $text, $from ) ) {
			$pieces[] = array(
				'text' => substr( $text, $from ),
				'url'  => '',
			);
		}

		return $pieces;
	}

	/**
	 * An answer as markup: its text escaped, its links drawn. They open beside the answer, as its sources do.
	 *
	 * @param string              $text  The answer, as text.
	 * @param array<string, bool> $asked As `pieces()`.
	 * @return string Escaped markup.
	 */
	public static function html( string $text, array &$asked = array() ): string {
		$pieces = self::pieces( $text, $asked );

		if ( ! $pieces ) {
			return esc_html( $text );
		}

		$out = '';

		foreach ( $pieces as $piece ) {
			$words = esc_html( $piece['text'] );
			$out  .= '' === $piece['url'] ? $words : '<a href="' . esc_url( $piece['url'] ) . '" target="_blank" rel="noopener noreferrer">' . $words . '</a>';
		}

		return $out;
	}

	/**
	 * The links of an answer that is markup already, in its text alone: its tags stay as they are.
	 *
	 * @param string $html The answer's markup, its text escaped.
	 * @return string
	 */
	public static function in_html( string $html ): string {
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$asked = array();

		foreach ( (array) $parts as $i => $part ) {
			if ( '' !== $part && '<' !== $part[0] && false !== strpos( $part, '/' ) ) {
				$parts[ $i ] = self::html( html_entity_decode( $part, ENT_QUOTES, 'UTF-8' ), $asked );
			}
		}

		return implode( '', (array) $parts );
	}
}
