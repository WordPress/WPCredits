<?php
/**
 * What a list of records is sorted by, which way, which page it shows and how many rows a page holds.
 *
 * A list view names its own prefix (`wpcpm_students`), the sorts it allows and the sort it opens with. This class reads
 * the four values from the address under that prefix, checks each against what the list allows, orders and slices
 * the rows, and names the address arguments of any change. A value the list does not allow is the list's default:
 * a list never answers a wrong address with an error.
 *
 * The rows per page a person chose last are kept for that person and list, in one user meta, as WordPress keeps a
 * screen's own.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The state of a list of records, read from the address.
 */
final class WPCPM_List_State {

	/** The rows per page offered. */
	const SIZES = array( 20, 50, 100 );

	/** The rows per page of a list nobody chose a size for: 20 since the short pages (1.123.143), so a list is read in one go. */
	const DEFAULT_SIZE = 20;

	/** The user meta that keeps a person's rows per page, a list's prefix => a size. */
	const META = 'wpcpm_list_rows';

	/** What `pick_links()` asks a list for to have the rows of every page selected; any other word is the page's own rows. */
	const EVERY = 'every';

	/** The highest page read from an address; `slice()` brings any page back to the last one. */
	private const PAGE_CAP = 999999999;

	/**
	 * A list's state, from the address.
	 *
	 * @param string     $prefix  The list's prefix, the start of its four arguments: `_sort`, `_dir`, `_page`, `_rows`.
	 * @param string[]   $sorts   The sorts the list allows.
	 * @param string     $sort    The sort it opens with.
	 * @param string     $dir     The direction it opens with, `asc` or `desc`.
	 * @param array|null $request The address's arguments; null reads the request's own.
	 * @param int        $user_id The person whose rows per page are read and kept; 0 keeps nothing.
	 * @return array{prefix:string,sort:string,dir:string,page:int,size:int,default_sort:string,default_dir:string}
	 */
	public static function read( string $prefix, array $sorts, string $sort, string $dir = 'asc', ?array $request = null, int $user_id = 0 ): array {
		if ( null === $request ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list's view state, read to draw the list; each value is checked against what the list allows and nothing is changed by it.
			$request = $_GET;
		}

		$dir        = 'desc' === $dir ? 'desc' : 'asc';
		$asked_sort = self::word( $request, $prefix . '_sort' );
		$asked_dir  = self::word( $request, $prefix . '_dir' );

		// Sort by, the field, asks for a column and its way in one word (`WPCPM_UI::sort_by()`).
		if ( 1 === preg_match( '/^(.+)-(asc|desc)$/', $asked_sort, $both ) && in_array( $both[1], $sorts, true ) ) {
			list( , $asked_sort, $asked_dir ) = $both;
		}

		$now_sort = in_array( $asked_sort, $sorts, true ) ? $asked_sort : $sort;
		// A direction left out is the list's own for its own sort, and ascending for any other.
		$now_dir    = in_array( $asked_dir, array( 'asc', 'desc' ), true ) ? $asked_dir : ( $now_sort === $sort ? $dir : 'asc' );
		$asked_size = self::whole( self::word( $request, $prefix . '_rows' ) );
		$kept       = self::kept( $user_id, $prefix );

		if ( in_array( $asked_size, self::SIZES, true ) ) {
			$size = $asked_size;

			// Beside a later page the size came with Next, or with a link somebody sent: it is shown, and the person's own
			// stays. A press on a size always opens the first page, which the lists on Overview's cards name.
			if ( $user_id > 0 && $size !== $kept && self::whole( self::word( $request, $prefix . '_page' ) ) < 2 ) {
				self::keep( $user_id, $prefix, $size );
			}
		} else {
			$size = $kept > 0 ? $kept : self::DEFAULT_SIZE;
		}

		return array(
			'prefix'       => $prefix,
			'sort'         => $now_sort,
			'dir'          => $now_dir,
			'page'         => max( 1, self::whole( self::word( $request, $prefix . '_page' ) ) ),
			'size'         => $size,
			'default_sort' => $sort,
			'default_dir'  => $dir,
		);
	}

	/**
	 * The address arguments of a state, after a change.
	 *
	 * What the list opens with is left out. A change of sort, direction or size puts the page back to 1. A size that
	 * was chosen is always written, so the list reads it and keeps it for the person; and the size is written beside
	 * a page, so a link sent on shows the same rows to a person who keeps another size.
	 *
	 * @param array $state  `read()`'s answer.
	 * @param array $change Any of `sort`, `dir`, `page`, `size`.
	 * @return array<string, string|int> Argument => value, in the order sort, direction, page, rows.
	 */
	public static function args( array $state, array $change = array() ): array {
		$prefix = (string) $state['prefix'];
		$sort   = isset( $change['sort'] ) ? (string) $change['sort'] : (string) $state['sort'];
		$own    = $sort === (string) $state['default_sort'] ? (string) $state['default_dir'] : 'asc';

		if ( isset( $change['dir'] ) ) {
			$dir = 'desc' === $change['dir'] ? 'desc' : 'asc';
		} else {
			// Another sort asked with no direction starts at that sort's own.
			$dir = isset( $change['sort'] ) ? $own : (string) $state['dir'];
		}

		$size = isset( $change['size'] ) ? (int) $change['size'] : (int) $state['size'];

		if ( isset( $change['page'] ) ) {
			$page = max( 1, (int) $change['page'] );
		} else {
			$page = array() !== array_intersect_key( $change, array_flip( array( 'sort', 'dir', 'size' ) ) ) ? 1 : (int) $state['page'];
		}

		$out = array();

		if ( $sort !== (string) $state['default_sort'] ) {
			$out[ $prefix . '_sort' ] = $sort;
		}

		if ( $dir !== $own ) {
			$out[ $prefix . '_dir' ] = $dir;
		}

		if ( $page > 1 ) {
			$out[ $prefix . '_page' ] = $page;
		}

		if ( isset( $change['size'] ) || self::DEFAULT_SIZE !== $size || $page > 1 ) {
			$out[ $prefix . '_rows' ] = $size;
		}

		return $out;
	}

	/**
	 * The rows in the state's order.
	 *
	 * @param array      $rows   The rows, in the order the list opens with; rows that compare equal keep it.
	 * @param array      $state  `read()`'s answer.
	 * @param callable[] $values A sort => what gives a row's value for it: words (compared as they are given, so the
	 *                           caller folds them), a number, or null for a row with nothing recorded, which comes
	 *                           last both ways. A sort with no entry leaves the rows as they came.
	 * @return array The rows, as a list.
	 */
	public static function order( array $rows, array $state, array $values ): array {
		$rows = array_values( $rows );
		$rule = isset( $values[ $state['sort'] ] ) ? $values[ $state['sort'] ] : null;

		if ( ! is_callable( $rule ) ) {
			return $rows;
		}

		$down = 'desc' === $state['dir'];
		$held = array();

		foreach ( $rows as $at => $row ) {
			$held[] = array( $rule( $row ), $at, $row );
		}

		usort(
			$held,
			static function ( array $a, array $b ) use ( $down ): int {
				if ( null === $a[0] || null === $b[0] ) {
					if ( null === $a[0] && null === $b[0] ) {
						return $a[1] <=> $b[1];
					}

					return null === $a[0] ? 1 : -1;
				}

				$numbers = ( is_int( $a[0] ) || is_float( $a[0] ) ) && ( is_int( $b[0] ) || is_float( $b[0] ) );
				$by      = $numbers ? $a[0] <=> $b[0] : strcmp( (string) $a[0], (string) $b[0] );

				if ( 0 === $by ) {
					return $a[1] <=> $b[1];
				}

				return $down ? -$by : $by;
			}
		);

		return array_column( $held, 2 );
	}

	/**
	 * The page of the rows the state asks for.
	 *
	 * @param array $rows  The rows, in order.
	 * @param array $state `read()`'s answer.
	 * @return array{rows:array,page:int,pages:int,total:int,from:int,to:int} The page's rows as a list, its number
	 *               brought into 1 to `pages`, and the numbers of its first and last row, 0 and 0 for no rows.
	 */
	public static function slice( array $rows, array $state ): array {
		$rows  = array_values( $rows );
		$total = count( $rows );
		$size  = max( 1, (int) $state['size'] );
		$pages = max( 1, (int) ceil( $total / $size ) );
		$page  = min( max( 1, (int) $state['page'] ), $pages );
		$start = ( $page - 1 ) * $size;

		return array(
			'rows'  => array_slice( $rows, $start, $size ),
			'page'  => $page,
			'pages' => $pages,
			'total' => $total,
			'from'  => $total > 0 ? $start + 1 : 0,
			'to'    => min( $total, $start + $size ),
		);
	}

	/**
	 * The direction a press on a column's heading asks for: ascending, and descending only on the column the list is
	 * sorted by ascending now.
	 *
	 * @param array  $state `read()`'s answer.
	 * @param string $key   The column's sort.
	 * @return string `asc` or `desc`.
	 */
	public static function heading_dir( array $state, string $key ): string {
		return $key === (string) $state['sort'] && 'asc' === (string) $state['dir'] ? 'desc' : 'asc';
	}

	/**
	 * One argument as a trimmed word; '' when it is missing or is no word.
	 *
	 * @param array  $request The address's arguments.
	 * @param string $name    The argument.
	 * @return string
	 */
	private static function word( array $request, string $name ): string {
		return isset( $request[ $name ] ) && is_scalar( $request[ $name ] ) ? trim( (string) $request[ $name ] ) : '';
	}

	/**
	 * A word of digits as a whole number, capped; 0 for anything else.
	 *
	 * @param string $word The word.
	 * @return int
	 */
	private static function whole( string $word ): int {
		if ( '' === $word || ! ctype_digit( $word ) ) {
			return 0;
		}

		return strlen( $word ) > 9 ? self::PAGE_CAP : (int) $word;
	}

	/**
	 * The rows per page a person keeps for a list; 0 for none, or for a value that is no size offered.
	 *
	 * @param int    $user_id The person.
	 * @param string $prefix  The list.
	 * @return int
	 */
	private static function kept( int $user_id, string $prefix ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}

		$all  = get_user_meta( $user_id, self::META, true );
		$size = is_array( $all ) && isset( $all[ $prefix ] ) && is_numeric( $all[ $prefix ] ) ? (int) $all[ $prefix ] : 0;

		return in_array( $size, self::SIZES, true ) ? $size : 0;
	}

	/**
	 * Keep a person's rows per page for a list, beside the ones kept for their other lists.
	 *
	 * @param int    $user_id The person.
	 * @param string $prefix  The list.
	 * @param int    $size    A size offered.
	 */
	private static function keep( int $user_id, string $prefix, int $size ): void {
		$all            = get_user_meta( $user_id, self::META, true );
		$all            = is_array( $all ) ? $all : array();
		$all[ $prefix ] = $size;

		update_user_meta( $user_id, self::META, $all );
	}

	/**
	 * A list's columns with their headings as links that sort: ascending, and descending on the column the list is sorted
	 * by ascending. A column says what it sorts by in `sorts`; one that says nothing keeps a plain heading.
	 *
	 * @param array[]  $columns Columns as `WPCPM_UI::table_open()` takes them.
	 * @param array    $state   `read()`.
	 * @param callable $address The list's address for some `args()`, not escaped.
	 * @return array[] The columns, `sorts` taken off.
	 */
	public static function columns( array $columns, array $state, callable $address ): array {
		foreach ( $columns as $at => $column ) {
			$sort = (string) ( $column['sorts'] ?? '' );
			unset( $columns[ $at ]['sorts'] );

			if ( '' === $sort ) {
				continue;
			}

			$columns[ $at ]['sort'] = array(
				'href' => $address(
					self::args(
						$state,
						array(
							'sort' => $sort,
							'dir'  => self::heading_dir( $state, $sort ),
						)
					)
				),
				'now'  => $sort === (string) $state['sort'] ? (string) $state['dir'] : '',
			);
		}

		return $columns;
	}

	/**
	 * The line under a list: which rows are drawn of how many, the pages, and the rows a page.
	 *
	 * @param string   $label   The line's name for a screen reader.
	 * @param array    $state   `read()`.
	 * @param array    $page    `slice()`.
	 * @param callable $address The list's address for some `args()`, not escaped.
	 * @return string Escaped markup.
	 */
	public static function paging( string $label, array $state, array $page, callable $address ): string {
		$to    = static function ( int $number ) use ( $address, $state ): string {
			return $address( self::args( $state, array( 'page' => $number ) ) );
		};
		$sizes = array();

		foreach ( self::SIZES as $size ) {
			$sizes[] = array(
				'size'    => $size,
				'href'    => $address( self::args( $state, array( 'size' => $size ) ) ),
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
					'first' => $page['page'] > 1 ? $to( 1 ) : '',
					'prev'  => $page['page'] > 1 ? $to( $page['page'] - 1 ) : '',
					'next'  => $page['page'] < $page['pages'] ? $to( $page['page'] + 1 ) : '',
					'last'  => $page['page'] < $page['pages'] ? $to( $page['pages'] ) : '',
				),
				'sizes' => $sizes,
			)
		);
	}

	/**
	 * The links of the bar over a list whose rows are selected, and how many are: all the rows of the page drawn, those of
	 * every page while another page has some and not all are selected yet, and none. Each opens the list again with
	 * the rows drawn selected; `parts.js` ticks the page's own in place.
	 *
	 * @param string $here   The list's address, not escaped.
	 * @param string $arg    The argument the list reads what to draw selected from.
	 * @param string $bar    The bar's id, where the links lead.
	 * @param array  $counts How many rows can be selected on the page drawn (`page`) and on every page (`whole`), how many
	 *                       are on the page (`on`) and on others (`rest`), and how many pages there are (`pages`).
	 * @return array What `WPCPM_UI::pick_bar()` takes as on, rest, total, all, all_label, every, every_label and none.
	 */
	public static function pick_links( string $here, string $arg, string $bar, array $counts ): array {
		$page = (int) $counts['page'];
		$own  = '';

		if ( $page > 0 && $counts['rest'] > 0 ) {
			/* translators: %s: how many of the page's rows can be selected, 1 or more. The rows selected on other pages are left out then. The same words stand for every number. */
			$own = sprintf( __( 'Select only the %s on this page', 'wpcredits-program-manager' ), number_format_i18n( $page ) );
		} elseif ( $page > 0 ) {
			/* translators: %s: how many of the page's rows can be selected, 1 or more. The same words stand for every number. */
			$own = sprintf( __( 'Select all %s on this page', 'wpcredits-program-manager' ), number_format_i18n( $page ) );
		}

		return array(
			'on'          => (int) $counts['on'],
			'rest'        => (int) $counts['rest'],
			'total'       => $page,
			'all'         => self::address( $here, array( $arg => '1' ) ) . '#' . $bar,
			'all_label'   => $own,
			'every'       => $counts['pages'] > 1 && $counts['whole'] > $page && $counts['on'] + $counts['rest'] < $counts['whole'] ? self::address( $here, array( $arg => self::EVERY ) ) . '#' . $bar : '',
			/* translators: 1: how many rows of the list can be selected, more than one page holds, 2: how many pages the list has, 2 or more. */
			'every_label' => sprintf( __( 'Select all %1$s on all %2$s pages', 'wpcredits-program-manager' ), number_format_i18n( $counts['whole'] ), number_format_i18n( $counts['pages'] ) ),
			'none'        => $here . '#' . $bar,
		);
	}

	/**
	 * A list's address with a reader's choices. Each value is encoded here: `add_query_arg()` encodes what an address
	 * already holds and not what it adds, so a country's name or a search with "&" in it would be cut in two.
	 *
	 * @param string $base The list's address with nothing chosen.
	 * @param array  $args Argument => value, in the order to write them; '' leaves one out.
	 * @return string Not escaped.
	 */
	public static function address( string $base, array $args ): string {
		$set = array();

		foreach ( $args as $name => $value ) {
			if ( '' !== (string) $value ) {
				$set[ $name ] = rawurlencode( (string) $value );
			}
		}

		return array() === $set ? $base : (string) add_query_arg( $set, $base );
	}

	/**
	 * What a reader had chosen in a list, from the address of a page opened from it: the arguments under the list's
	 * prefix, each cleaned. Only the names are trusted: the list checks each value again when it reads it.
	 *
	 * @param string     $prefix  The list's prefix, the start of every argument it reads.
	 * @param array|null $request The address's arguments; null reads the request's own.
	 * @return array<string, string> Argument => value, for `address()`; empty when nothing was chosen.
	 */
	public static function carried( string $prefix, ?array $request = null ): array {
		if ( null === $request ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list's view state, read to link back to the list; nothing is changed by it.
			$request = $_GET;
		}

		$out = array();

		foreach ( $request as $name => $value ) {
			if ( ! is_scalar( $value ) || 1 !== preg_match( '/^' . preg_quote( $prefix, '/' ) . '_[a-z]+$/', (string) $name ) ) {
				continue;
			}

			$word = trim( sanitize_text_field( wp_unslash( (string) $value ) ) );

			if ( '' !== $word ) {
				$out[ (string) $name ] = $word;
			}
		}

		return $out;
	}

	/**
	 * The arguments of the page a press was made on, as the browser names that page, for `carried()`. The address itself is
	 * never followed: a handler builds its own and takes the list's choices from here by name.
	 *
	 * @return array Slashed, as a request's own arguments are; empty when the browser names no page of this site.
	 */
	public static function pressed_on(): array {
		$args = array();

		wp_parse_str( (string) wp_parse_url( (string) wp_get_referer(), PHP_URL_QUERY ), $args );

		return (array) wp_slash( $args );
	}
}
