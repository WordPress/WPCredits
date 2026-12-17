<?php
/**
 * The Mentors view of the Administrator Dashboard.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where the Administrators see every live mentor record: a view of the Administrator Dashboard's frame, at
 * `?wpcpm_view=mentors`, with each mentor's country, current students, start and state, shown by state (Active, Inactive,
 * All) and found by name, address or WordPress.org username.
 *
 * **The view:** the head says how many mentors are active and how many of them have no current student; the bar holds the
 * filter (each choice with its count, which a search never narrows) and the search; then one table, a mentor a row, the
 * name the row's one link to the mentor's card (`ARG_MENTOR`); or one line when nothing matches. With the setting off the
 * view reads the same record and says in one muted line that it is read only until the site keeps the record.
 *
 * **Where the rows come from:** the list view (`WPCPM_People_Views::list_view()`), read once a request, never a record at
 * a time. A mentor's current students are counted from the list's enrollments. The address and the profile are matched
 * and never carried into a row.
 *
 * The view writes nothing, asks Airtable nothing and hooks nothing.
 */
final class WPCPM_Mentors_View {

	/** The view's name in the dashboard's address. */
	private const VIEW = 'mentors';

	/** The mentor's card, by the mentor's key. */
	private const ARG_MENTOR = 'wpcpm_mentor';

	/** The state shown. */
	private const ARG_SHOW = 'wpcpm_mentors_show';

	/** Find: words, an address or a WordPress.org username. */
	private const ARG_FIND = 'wpcpm_mentors_find';

	/** The states the filter shows, the first the default. */
	private const SHOW = array( 'active', 'inactive', 'all' );

	/**
	 * The list view, read once for the request.
	 *
	 * @var array|null
	 */
	private static $list = null;

	/**
	 * Whether the mentor posts' meta was primed in this request.
	 *
	 * @var bool
	 */
	private static $primed = false;

	/**
	 * Forget what was read, so the next call reads the list view again (a suite that changes the record between drawings).
	 */
	public static function forget() {
		self::$list   = null;
		self::$primed = false;
	}

	/**
	 * Draw the view, or a mentor's card when one is asked for.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes and the card slot, after the head).
	 */
	public static function render( array $frame = array() ): void {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		$key = self::asked( self::ARG_MENTOR );

		if ( '' !== $key && class_exists( 'WPCPM_Mentor_Card' ) ) {
			WPCPM_Mentor_Card::render( $key, $frame );

			return;
		}

		$show   = self::shown();
		$find   = self::asked( self::ARG_FIND );
		$counts = self::counts();

		self::render_head( $counts, (string) $frame['page_name'] );

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		if ( ! WPCPM_People::on_site() ) {
			echo WPCPM_UI::intro( __( 'Read only until the site keeps the record on 28 December. Until then, change students and mentors in Airtable.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		self::render_bar( $show, $find, $counts );
		self::render_list( self::rows( $show, $find ) );
	}

	/**
	 * The mentors shown: those of a state, then those that match the words asked for, by name.
	 *
	 * @param string $show `active`, `inactive` or `all`; anything else is `active`.
	 * @param string $find Words, an address or a WordPress.org username; '' for none.
	 * @return array[] Each: key, name, state, country, since (a Unix time, 0 for none), current (the current students).
	 */
	public static function rows( $show = 'active', $find = '' ): array {
		$show = in_array( $show, self::SHOW, true ) ? $show : 'active';
		$find = trim( (string) $find );
		$list = self::read();
		$have = array();

		foreach ( $list['mentors'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}

			$state = (string) ( $row['state'] ?? '' );

			if ( 'all' !== $show && $state !== $show ) {
				continue;
			}

			$have[] = $row;
		}

		if ( '' !== $find ) {
			$have = self::found( $have, $find );
		}

		$current = self::current_students( $list );
		$out     = array();

		foreach ( $have as $row ) {
			$name = (string) ( $row['name'] ?? '' );

			// The name is folded once here, beside the row, and the sort compares the folded values.
			$out[] = array(
				'fold' => self::fold( $name ),
				'row'  => array(
					'key'     => (string) $row['key'],
					'name'    => $name,
					'state'   => (string) ( $row['state'] ?? '' ),
					'country' => (string) ( $row['country'] ?? '' ),
					'since'   => is_numeric( $row['since'] ?? null ) ? (int) $row['since'] : 0,
					'current' => (int) ( $current[ (string) $row['key'] ] ?? 0 ),
				),
			);
		}

		usort(
			$out,
			static function ( array $a, array $b ): int {
				$by = strcmp( $a['fold'], $b['fold'] );

				return 0 !== $by ? $by : strcmp( $a['row']['key'], $b['row']['key'] );
			}
		);

		return array_column( $out, 'row' );
	}

	/**
	 * What the filter counts, which a search never narrows.
	 *
	 * @return array{active: int, inactive: int, all: int, idle: int} The active and the inactive mentors, all of them, and
	 *                                                              the active ones with no current student.
	 */
	public static function counts(): array {
		$list    = self::read();
		$current = self::current_students( $list );
		$counts  = array(
			'active'   => 0,
			'inactive' => 0,
			'all'      => 0,
			'idle'     => 0,
		);

		foreach ( $list['mentors'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) ) {
				continue;
			}

			++$counts['all'];

			$state = (string) ( $row['state'] ?? '' );

			if ( WPCPM_Mentor_Records::ACTIVE === $state ) {
				++$counts['active'];
				$counts['idle'] += 0 === (int) ( $current[ (string) $row['key'] ] ?? 0 ) ? 1 : 0;
			} elseif ( WPCPM_Mentor_Records::INACTIVE === $state ) {
				++$counts['inactive'];
			}
		}

		return $counts;
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * The list view of the record, read once for the request.
	 *
	 * @return array `mentors` and `enrollments`, each a list of rows keyed by the record's key.
	 */
	private static function read(): array {
		if ( null === self::$list ) {
			$list = WPCPM_People_Views::list_view();

			self::$list = array(
				'mentors'     => isset( $list['mentors'] ) && is_array( $list['mentors'] ) ? $list['mentors'] : array(),
				'enrollments' => isset( $list['enrollments'] ) && is_array( $list['enrollments'] ) ? $list['enrollments'] : array(),
			);
		}

		return self::$list;
	}

	/**
	 * How many current students each mentor has: the list's enrollments at a current state whose mentor is the key, compared
	 * exactly once trimmed.
	 *
	 * @param array $record `read()`.
	 * @return int[] Mentor key => the count.
	 */
	private static function current_students( array $record ): array {
		$current = array();

		foreach ( $record['enrollments'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['mentor'], $row['state'] ) || ! WPCPM_Enrollment_States::is_current( $row['state'] ) ) {
				continue;
			}

			$mentor = trim( (string) $row['mentor'] );

			if ( '' !== $mentor ) {
				$current[ $mentor ] = ( $current[ $mentor ] ?? 0 ) + 1;
			}
		}

		return $current;
	}

	/**
	 * The rows whose name holds the words (accents and letter case aside), or whose address holds them (letter case aside),
	 * or whose WordPress.org profile is the username typed. The profiles are read from the mentor posts' meta, primed once.
	 *
	 * @param array[] $rows The list view's mentor rows.
	 * @param string  $find The words, trimmed and not empty.
	 * @return array[] The rows kept.
	 */
	private static function found( array $rows, string $find ): array {
		$words    = self::fold( $find );
		$address  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $find, 'UTF-8' ) : strtolower( $find );
		$username = WPCPM_Mentors_Sync::typed_username( $find );

		if ( '' !== $username && ! self::$primed ) {
			update_meta_cache( 'post', array_values( array_filter( array_map( 'intval', array_column( self::read()['mentors'], 'post_id' ) ) ) ) );
			self::$primed = true;
		}

		$kept = array();

		foreach ( $rows as $row ) {
			$hold = false !== strpos( self::fold( (string) ( $row['name'] ?? '' ) ), $words )
				|| false !== strpos( self::fold_case( (string) ( $row['email'] ?? '' ) ), $address );

			if ( ! $hold && '' !== $username ) {
				$profile = get_post_meta( (int) ( $row['post_id'] ?? 0 ), WPCPM_Mentor_Records::META_PROFILE, true );
				$hold    = WPCPM_Mentors_Sync::wporg_username( $profile ) === $username;
			}

			if ( $hold ) {
				$kept[] = $row;
			}
		}

		return $kept;
	}

	/**
	 * Words as two are compared: accents taken off, lowercase, trimmed.
	 *
	 * @param mixed $text Words.
	 * @return string
	 */
	private static function fold( $text ): string {
		return self::fold_case( remove_accents( is_scalar( $text ) ? trim( (string) $text ) : '' ) );
	}

	/**
	 * Words in lowercase.
	 *
	 * @param string $text Words.
	 * @return string
	 */
	private static function fold_case( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/*
	 * The reader's choices
	 * --------------------------------------------------------------------
	 */

	/**
	 * The state asked for, `active` when none or an unknown one is.
	 *
	 * @return string
	 */
	private static function shown(): string {
		$asked = self::asked( self::ARG_SHOW );

		return in_array( $asked, self::SHOW, true ) ? $asked : 'active';
	}

	/**
	 * A GET argument, a view to read, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string The value as typed, cleaned and trimmed; '' when it is not asked.
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; cleaned below.
		return trim( sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) );
	}

	/**
	 * The view's address with the reader's choices.
	 *
	 * @param array $args Arguments to set; '' leaves one out.
	 * @return string Not escaped.
	 */
	private static function url( array $args = array() ): string {
		$url = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		foreach ( $args as $name => $value ) {
			if ( '' !== (string) $value ) {
				$url = (string) add_query_arg( $name, (string) $value, $url );
			}
		}

		return $url;
	}

	/*
	 * The drawing
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, the view's title and how many mentors are active and how many have no current student.
	 *
	 * @param array  $counts    `counts()`.
	 * @param string $page_name The page's H1, escaped, or ''.
	 */
	private static function render_head( array $counts, string $page_name ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		printf( '<p class="wpcpm-head__title">%s</p>', esc_html__( 'Mentors', 'wpcredits-program-manager' ) );
		printf(
			'<p class="wpcpm-head__lede">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: how many mentors are active, 2: how many of them have no current student. */
					_n( '%1$s active mentor; %2$s with no current student.', '%1$s active mentors; %2$s with no current student.', $counts['active'], 'wpcredits-program-manager' ),
					number_format_i18n( $counts['active'] ),
					number_format_i18n( $counts['idle'] )
				)
			)
		);
		echo '</div></header>';
	}

	/**
	 * The bar: the filter and the search, in one GET form that keeps the state shown.
	 *
	 * @param string $show   The state shown.
	 * @param string $find   The words asked for.
	 * @param array  $counts `counts()`.
	 */
	private static function render_bar( string $show, string $find, array $counts ): void {
		$items = array();

		foreach ( array(
			'active'   => __( 'Active', 'wpcredits-program-manager' ),
			'inactive' => __( 'Inactive', 'wpcredits-program-manager' ),
			'all'      => __( 'All', 'wpcredits-program-manager' ),
		) as $key => $label ) {
			$items[] = array(
				'key'     => $key,
				'label'   => $label,
				'count'   => $counts[ $key ],
				'href'    => self::url(
					array(
						self::ARG_SHOW => $key,
						self::ARG_FIND => $find,
					)
				),
				'current' => $show === $key,
			);
		}

		echo '<form method="get" role="search">';
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Administrators_Dashboard::VIEW_ARG ), esc_attr( self::VIEW ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SHOW ), esc_attr( $show ) );
		echo '<div class="wpcpm-ui-bar">';
		echo WPCPM_UI::filter( array( 'items' => $items ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::filter().
		$search = WPCPM_UI::search(
			array(
				'id'     => 'wpcpm-mentors-find',
				'name'   => self::ARG_FIND,
				'label'  => __( 'Find a mentor', 'wpcredits-program-manager' ),
				'hint'   => __( 'A name, an email address or a WordPress.org username.', 'wpcredits-program-manager' ),
				'value'  => $find,
				'button' => __( 'Find', 'wpcredits-program-manager' ),
			)
		);

		echo $search; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::search().
		echo '</div></form>';
	}

	/**
	 * The table, a mentor a row, or the one line that says none matches.
	 *
	 * @param array[] $rows `rows()`.
	 */
	private static function render_list( array $rows ): void {
		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( __( 'No mentor matches.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$mentor   = array(
			'key'    => 'mentor',
			'label'  => __( 'Mentor', 'wpcredits-program-manager' ),
			'kind'   => 'text',
			'header' => 'row',
		);
		$country  = array(
			'key'   => 'country',
			'label' => __( 'Country', 'wpcredits-program-manager' ),
			'kind'  => 'text',
		);
		$students = array(
			'key'   => 'students',
			'label' => __( 'Current students', 'wpcredits-program-manager' ),
			'kind'  => 'num',
		);
		$since    = array(
			'key'   => 'since',
			'label' => __( 'Since', 'wpcredits-program-manager' ),
			'kind'  => 'date',
		);
		$state    = array(
			'key'   => 'state',
			'label' => __( 'State', 'wpcredits-program-manager' ),
			'kind'  => 'short',
			'joins' => true,
		);
		$out      = WPCPM_UI::table_open( array( $mentor, $country, $students, $since, $state ), array( 'caption' => __( 'Mentors', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$name  = '' !== trim( $row['name'] ) ? $row['name'] : $row['key'];
			$link  = '<a href="' . esc_url( add_query_arg( self::ARG_MENTOR, $row['key'], WPCPM_Administrators_Dashboard::view_url( self::VIEW ) ) ) . '">' . WPCPM_UI::breakable( $name ) . '</a>';
			$place = trim( $row['country'] );
			$out  .= WPCPM_UI::row_open() . WPCPM_UI::cell( $mentor, $link );
			$out  .= '' === $place || WPCPM_Airtable::is_record_id( $place )
				? WPCPM_UI::cell( $country, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' )
				: WPCPM_UI::cell( $country, esc_html( $row['country'] ) );
			$out  .= WPCPM_UI::cell( $students, esc_html( number_format_i18n( $row['current'] ) ) );
			$out  .= $row['since'] > 0
				? WPCPM_UI::cell( $since, WPCPM_UI::whole( WPCPM_Dates::day( (int) $row['since'] ) ) )
				: WPCPM_UI::cell( $since, esc_html__( 'Not recorded', 'wpcredits-program-manager' ), 'empty' );
			$out  .= WPCPM_UI::cell( $state, WPCPM_Mentor_Records::ACTIVE === $row['state'] ? WPCPM_UI::tag( __( 'Active', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Inactive', 'wpcredits-program-manager' ) ) );
			$out  .= WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}
}
