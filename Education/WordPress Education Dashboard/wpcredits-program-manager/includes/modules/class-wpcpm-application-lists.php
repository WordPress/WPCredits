<?php
/**
 * The two lists of the Institution applications card.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which applications the Administrator Dashboard's card draws: the open ones, oldest first, and every decided one a
 * page at a time.
 *
 * An address may name one application (`WPCPM_Institution_Application::QUERY_QUEUE`), as the emails' links do. It is
 * then drawn whatever its state: an open one past the ones drawn is added after them, and a decided one brings its own
 * page, in a list drawn open.
 */
final class WPCPM_Application_Lists {
	/** The decided list's prefix for its page and its rows in the address (`WPCPM_List_State`). */
	const PREFIX = 'wpcpm_applications';
	/** The decided list's anchor. */
	const ANCHOR = 'wpcpm-applications-decided';

	/**
	 * Both lists, as the card draws them. The totals leave a test school's applications out, which the lists hold.
	 *
	 * @param callable|null $holds Whether a choice made on the page holds an application, by its ID; null holds all.
	 * @return array{open: WP_Post[], open_total: int, closed: WP_Post[], closed_total: int, closed_open: bool, page: array, state: array}
	 */
	public static function read( ?callable $holds = null ): array {
		$open    = array_map( 'intval', WPCPM_Institution_Application::application_ids( WPCPM_Institutions::open_states() ) );
		$decided = array_map(
			'intval',
			WPCPM_Institution_Application::application_ids(
				array(
					WPCPM_Institution_Application::STATE_APPROVED,
					WPCPM_Institution_Application::STATE_REJECTED,
					WPCPM_Institution_Application::STATE_SPAM,
				)
			)
		);

		if ( null !== $holds ) {
			update_meta_cache( 'post', array_merge( $open, $decided ) );

			$open    = array_values( array_filter( $open, $holds ) );
			$decided = array_values( array_filter( $decided, $holds ) );
		}

		$asked = WPCPM_Request::id( WPCPM_Institution_Application::QUERY_QUEUE );
		$drawn = array_slice( $open, 0, WPCPM_Administrators_Cards::LIMIT );

		if ( in_array( $asked, $open, true ) && ! in_array( $asked, $drawn, true ) ) {
			$drawn[] = $asked;
		}

		$newest = array_reverse( $decided );
		$state  = WPCPM_List_State::read( self::PREFIX, array( 'newest' ), 'newest', 'desc', null, get_current_user_id() );
		$at     = array_search( $asked, $newest, true );

		if ( false !== $at ) {
			$state['page'] = intdiv( (int) $at, max( 1, (int) $state['size'] ) ) + 1;
		}

		$page = WPCPM_List_State::slice( $newest, $state );
		$rows = $page['rows'];

		unset( $page['rows'] );

		return array(
			'open'         => self::posts( $drawn ),
			'open_total'   => count( WPCPM_Test_Institutions::real_application_ids( $open ) ),
			'closed'       => self::posts( $rows ),
			'closed_total' => count( WPCPM_Test_Institutions::real_application_ids( $decided ) ),
			'closed_open'  => array() !== $rows && ( false !== $at || WPCPM_Request::id( self::PREFIX . '_page' ) > 0 || WPCPM_Request::id( self::PREFIX . '_rows' ) > 0 ),
			'page'         => $page,
			'state'        => $state,
		);
	}

	/**
	 * The paging line under the decided ones; nothing under a list the smallest page holds.
	 *
	 * @param array                 $lists `read()`'s answer.
	 * @param array<string, string> $keep  What else the page's address holds, name => value.
	 * @return string Escaped markup.
	 */
	public static function paging( array $lists, array $keep ): string {
		$page  = isset( $lists['page'] ) ? (array) $lists['page'] : array();
		$state = isset( $lists['state'] ) ? (array) $lists['state'] : array();

		if ( array() === $state || (int) ( $page['total'] ?? 0 ) <= min( WPCPM_List_State::SIZES ) ) {
			return '';
		}

		// The page is always named: it is what keeps the list open, and its card drawn when no application waits.
		$to    = static function ( array $change ) use ( $state, $keep ): string {
			return WPCPM_List_State::address( WPCPM_Administrators_Dashboard::view_url( 'overview' ), array_merge( $keep, WPCPM_List_State::args( $state, $change ), array( self::PREFIX . '_page' => (string) ( $change['page'] ?? 1 ) ) ) ) . '#' . self::ANCHOR;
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
				'label' => __( 'Decided applications, pages', 'wpcredits-program-manager' ),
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
