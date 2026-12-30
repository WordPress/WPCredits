<?php
/**
 * The two lists of the Institution applications card, and of the Sponsor applications card.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which applications a card of the Administrator Dashboard draws: the open ones, oldest first, and every decided one a
 * page at a time. The institutions' card and the sponsors' each read theirs from their own class (`about()`).
 *
 * An address may name one application (the class's `QUERY_QUEUE`), as the emails' links do. It is then drawn whatever its
 * state. A decided one brings its own page, in a list drawn open. An open school's past the ones drawn is added after
 * them; the sponsors' open ones come in pages, so theirs brings its page too.
 */
final class WPCPM_Application_Lists {
	/** The institutions' decided list's prefix for its page and its rows in the address (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_applications';
	/** The institutions' decided list's anchor. */
	const ANCHOR = 'wpcpm-applications-decided';
	/** The sponsors' decided list's prefix. */
	const PREFIX_SPONSORS = 'wpcpm_sapps';
	/** The sponsors' decided list's anchor. */
	const ANCHOR_SPONSORS = 'wpcpm-sponsor-applications-decided';
	/** The prefix of the sponsors' open list, which has pages of its own. */
	const PREFIX_SPONSORS_OPEN = 'wpcpm_sapps_open';

	/**
	 * What sets one card's lists apart.
	 *
	 * @param string $from The class that keeps the applications.
	 * @return array{open: string[], decided: string[], prefix: string, anchor: string, open_prefix: string, open_anchor: string, real: callable}
	 *         The states of each list, the decided list's names, the open list's ('' for one with no pages), and what leaves
	 *         out of a total the IDs it does not count.
	 */
	private static function about( string $from ): array {
		if ( 'WPCPM_Sponsor_Application' === $from ) {
			return array(
				'open'        => WPCPM_Sponsor_Application::open_states(),
				'decided'     => WPCPM_Sponsor_Application::decided_states(),
				'prefix'      => self::PREFIX_SPONSORS,
				'anchor'      => self::ANCHOR_SPONSORS,
				'open_prefix' => self::PREFIX_SPONSORS_OPEN,
				'open_anchor' => 'wpcpm-sponsor-applications',
				// The card's count and its tile count a test sponsor's too (`pending_count()`).
				'real'        => 'array_values',
			);
		}

		return array(
			'open'        => WPCPM_Institutions::open_states(),
			'decided'     => array(
				WPCPM_Institution_Application::STATE_APPROVED,
				WPCPM_Institution_Application::STATE_REJECTED,
				WPCPM_Institution_Application::STATE_SPAM,
			),
			'prefix'      => self::PREFIX,
			'anchor'      => self::ANCHOR,
			'open_prefix' => '',
			'open_anchor' => '',
			'real'        => array( 'WPCPM_Test_Institutions', 'real_application_ids' ),
		);
	}

	/**
	 * Both lists, as the card draws them. The institutions' totals leave a test school's applications out, which the lists
	 * hold.
	 *
	 * @param callable|null $holds Whether a choice made on the page holds an application, by its ID; null holds all.
	 * @param string        $from  The class that keeps the applications: `WPCPM_Institution_Application` or
	 *                             `WPCPM_Sponsor_Application`.
	 * @return array{from: string, open: WP_Post[], open_total: int, open_page: array, open_state: array, closed: WP_Post[], closed_total: int, closed_open: bool, page: array, state: array}
	 */
	public static function read( ?callable $holds = null, string $from = 'WPCPM_Institution_Application' ): array {
		$about   = self::about( $from );
		$open    = array_map( 'intval', $from::application_ids( $about['open'] ) );
		$decided = array_map( 'intval', $from::application_ids( $about['decided'] ) );

		if ( null !== $holds ) {
			update_meta_cache( 'post', array_merge( $open, $decided ) );

			$open    = array_values( array_filter( $open, $holds ) );
			$decided = array_values( array_filter( $decided, $holds ) );
		}

		$asked      = WPCPM_Request::id( $from::QUERY_QUEUE );
		$open_page  = array();
		$open_state = array();

		if ( '' !== $about['open_prefix'] ) {
			$open_state = self::state( $about['open_prefix'], 'oldest', 'asc', $open, $asked );
			$open_page  = WPCPM_List_State::slice( $open, $open_state );
			$drawn      = $open_page['rows'];

			unset( $open_page['rows'] );
		} else {
			$drawn = array_slice( $open, 0, WPCPM_Administrators_Cards::LIMIT );

			if ( in_array( $asked, $open, true ) && ! in_array( $asked, $drawn, true ) ) {
				$drawn[] = $asked;
			}
		}

		$newest = array_reverse( $decided );
		$state  = self::state( $about['prefix'], 'newest', 'desc', $newest, $asked );
		$page   = WPCPM_List_State::slice( $newest, $state );
		$rows   = $page['rows'];

		unset( $page['rows'] );

		return array(
			'from'         => $from,
			'open'         => self::posts( $drawn ),
			'open_total'   => count( $about['real']( $open ) ),
			'open_page'    => $open_page,
			'open_state'   => $open_state,
			'closed'       => self::posts( $rows ),
			'closed_total' => count( $about['real']( $decided ) ),
			'closed_open'  => array() !== $rows && ( in_array( $asked, $newest, true ) || WPCPM_Request::id( $about['prefix'] . '_page' ) > 0 || WPCPM_Request::id( $about['prefix'] . '_rows' ) > 0 ),
			'page'         => $page,
			'state'        => $state,
		);
	}

	/**
	 * A list's page and rows, as the address and the reader's last choice say; the page of the application the address
	 * names, when the list holds it.
	 *
	 * @param string $prefix The list's prefix.
	 * @param string $sort   Its one order.
	 * @param string $dir    That order's way.
	 * @param int[]  $ids    The list, in that order.
	 * @param int    $asked  The application the address names, or 0.
	 * @return array `WPCPM_List_State::read()`'s answer.
	 */
	private static function state( string $prefix, string $sort, string $dir, array $ids, int $asked ): array {
		$state = WPCPM_List_State::read( $prefix, array( $sort ), $sort, $dir, null, get_current_user_id() );
		$at    = array_search( $asked, $ids, true );

		if ( false !== $at ) {
			$state['page'] = intdiv( (int) $at, max( 1, (int) $state['size'] ) ) + 1;
		}

		return $state;
	}

	/**
	 * The anchor of a card's decided list.
	 *
	 * @param array $lists `read()`'s answer.
	 * @return string
	 */
	public static function anchor( array $lists ): string {
		return self::about( (string) ( $lists['from'] ?? '' ) )['anchor'];
	}

	/**
	 * The paging line under the decided ones; nothing under a list the smallest page holds.
	 *
	 * @param array                 $lists `read()`'s answer.
	 * @param array<string, string> $keep  What else the page's address holds, name => value.
	 * @return string Escaped markup.
	 */
	public static function paging( array $lists, array $keep ): string {
		$from  = (string) ( $lists['from'] ?? '' );
		$about = self::about( $from );
		$label = 'WPCPM_Sponsor_Application' === $from ? __( 'Decided sponsor applications, pages', 'wpcredits-program-manager' ) : __( 'Decided applications, pages', 'wpcredits-program-manager' );

		return self::steps( (array) ( $lists['page'] ?? array() ), (array) ( $lists['state'] ?? array() ), $keep, $about['prefix'], $about['anchor'], $label );
	}

	/**
	 * The paging line under the open ones, for a card whose open list has pages.
	 *
	 * @param array                 $lists `read()`'s answer.
	 * @param array<string, string> $keep  What else the page's address holds, name => value.
	 * @return string Escaped markup.
	 */
	public static function open_paging( array $lists, array $keep ): string {
		$about = self::about( (string) ( $lists['from'] ?? '' ) );

		return self::steps( (array) ( $lists['open_page'] ?? array() ), (array) ( $lists['open_state'] ?? array() ), $keep, $about['open_prefix'], $about['open_anchor'], __( 'Sponsor applications, pages', 'wpcredits-program-manager' ) );
	}

	/**
	 * A list's paging line.
	 *
	 * @param array                 $page   `WPCPM_List_State::slice()`'s answer, without the rows.
	 * @param array                 $state  `state()`'s, or none for a list with no pages.
	 * @param array<string, string> $keep   What else the page's address holds, name => value.
	 * @param string                $prefix The list's prefix.
	 * @param string                $anchor Where a step lands.
	 * @param string                $label  The line's name for a screen reader.
	 * @return string Escaped markup.
	 */
	private static function steps( array $page, array $state, array $keep, string $prefix, string $anchor, string $label ): string {
		if ( array() === $state || (int) ( $page['total'] ?? 0 ) <= min( WPCPM_List_State::SIZES ) ) {
			return '';
		}

		// The page is always named: it is what keeps the decided list open, and its card drawn when no application waits.
		$to    = static function ( array $change ) use ( $state, $keep, $prefix, $anchor ): string {
			return WPCPM_List_State::address( WPCPM_Administrators_Dashboard::view_url( 'overview' ), array_merge( $keep, WPCPM_List_State::args( $state, $change ), array( $prefix . '_page' => (string) ( $change['page'] ?? 1 ) ) ) ) . '#' . $anchor;
		};
		$sizes = array();

		foreach ( WPCPM_List_State::SIZES as $size ) {
			$sizes[] = array(
				'size'    => $size,
				'href'    => $to( array( 'size' => $size ) ),
				'current' => $size === (int) $state['size'],
			);
		}

		return WPCPM_UI::paging(
			array(
				'label' => $label,
				'from'  => $page['from'],
				'to'    => $page['to'],
				'total' => $page['total'],
				'page'  => $page['page'],
				'pages' => $page['pages'],
				'hrefs' => array(
					'first' => $page['page'] > 1 ? $to( array( 'page' => 1 ) ) : '',
					'prev'  => $page['page'] > 1 ? $to( array( 'page' => $page['page'] - 1 ) ) : '',
					'next'  => $page['page'] < $page['pages'] ? $to( array( 'page' => $page['page'] + 1 ) ) : '',
					'last'  => $page['page'] < $page['pages'] ? $to( array( 'page' => $page['pages'] ) ) : '',
				),
				'sizes' => $sizes,
			)
		);
	}

	/**
	 * The posts of some applications, read at once, in the order given; one deleted since is left out.
	 *
	 * @param int[] $ids Their IDs.
	 * @return WP_Post[]
	 */
	private static function posts( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		return array_values(
			array_filter(
				array_map( 'get_post', $ids ),
				static function ( $post ): bool {
					return $post instanceof WP_Post;
				}
			)
		);
	}
}
