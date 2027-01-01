<?php
/**
 * The Track Builder on the Administrator Dashboard: which of its pages is asked for, where each one is, and the list.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The view `?wpcpm_view=tracks`: the tracks, and the pages of one track, which `WPCPM_Track_View`,
 * `WPCPM_Track_Questions_View` and `WPCPM_Track_Publish_View` draw.
 *
 * The views only print. What a page says is read by `WPCPM_Track_Builder` (`rows()`, `form()`, `preview()`, `history()`)
 * and by the publish preflight, as for the old screen in wp-admin, and every press is answered by the same handlers.
 *
 * While the dashboard's page is missing, or Airtable keeps the students' record, the old screen is the tool's and draws in
 * wp-admin (`WPCPM_Admin_Redirects::tracks_moved()`). `url()` writes the address of every page in either place, so no other
 * file builds one.
 */
final class WPCPM_Tracks_View {
	/** The view's name in `?wpcpm_view=`. */
	const VIEW = 'tracks';

	/** The view's stylesheet, drawn with it alone. */
	const STYLE = 'wpcpm-tracks';

	/** The arguments that name a page. The first four are the old screen's own names, kept so that its links need no table. */
	const ARG_TRACK     = 'wpcpm_track';
	const ARG_QUESTION  = 'wpcpm_question';
	const ARG_NEW       = 'wpcpm_new';
	const ARG_DUPLICATE = 'wpcpm_duplicate';
	const ARG_LESSON    = 'wpcpm_lesson';
	const ARG_PAGE      = 'wpcpm_track_page';
	const ARG_GROUP     = 'wpcpm_group';
	const ARG_PLACE     = 'wpcpm_place';

	/** A track's pages beside its first one, as `ARG_PAGE` names them. */
	const PAGES = array( 'details', 'questions', 'preview', 'publish', 'history' );

	/** The three of them the old screen opened by an argument of their own, which holds the track's ID. */
	const OLD_PAGES = array(
		'preview' => 'wpcpm_preview',
		'publish' => 'wpcpm_publish',
		'history' => 'wpcpm_history',
	);

	/** The group of questions a link that names none opens. */
	const FIRST_GROUP = 'onboarding';

	/** The list's own arguments: what narrows it, and the start of the names of its page and its rows a page. */
	const ARG_FIND  = 'wpcpm_tracks_find';
	const ARG_STATE = 'wpcpm_tracks_state';
	const PREFIX    = 'wpcpm_tracks';

	/** The states the list can be narrowed to, as `WPCPM_Track_Store::state()` names them. */
	const STATES = array( 'draft', 'published', 'changed' );

	/**
	 * Whether the view is the page's: once the tool has moved. Until then it is in wp-admin alone, and every link of these
	 * pages would lead there.
	 *
	 * @return bool
	 */
	public static function shown(): bool {
		return self::moved();
	}

	/**
	 * The address of one page of the Track Builder: on the dashboard once the tool has moved there, in wp-admin until then.
	 *
	 * @param array $args The page's arguments by name: `wpcpm_new`, `wpcpm_duplicate`, `wpcpm_track` with `wpcpm_track_page`,
	 *                    `wpcpm_group`, `wpcpm_place`, `wpcpm_lesson` or `wpcpm_question`, and the old screen's
	 *                    `wpcpm_preview`, `wpcpm_publish` and `wpcpm_history`, each the track's ID; `#` for the row to
	 *                    land on. None for the list. A question's column is given as it is stored and encoded here, once.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		$args  = self::one_page( $args );
		$moved = class_exists( 'WPCPM_Admin_Redirects' ) && WPCPM_Admin_Redirects::tracks_moved();
		$query = $moved ? self::dashboard_query( $args ) : self::old_query( $args );

		if ( $moved ) {
			$anchor = isset( $args['#'] ) ? '#' . sanitize_key( (string) $args['#'] ) : '';

			return add_query_arg( $query, (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ) ) . $anchor;
		}

		$url = admin_url( 'admin.php?page=wpcpm-tool-track-builder' );

		foreach ( $query as $name => $value ) {
			$url .= '&' . $name . '=' . $value;
		}

		return $url;
	}

	/**
	 * A page's arguments with the old screen's name for a page as this one's.
	 *
	 * @param array $args As `url()` takes them.
	 * @return array
	 */
	private static function one_page( array $args ): array {
		foreach ( self::OLD_PAGES as $page => $old ) {
			if ( ! empty( $args[ $old ] ) ) {
				$args = array(
					self::ARG_TRACK => $args[ $old ],
					self::ARG_PAGE  => $page,
				) + $args;
			}
		}

		return $args;
	}

	/**
	 * Leave what a press did, and what was typed when it was refused, for the page the press goes back to: that track's, that
	 * page's and that question's alone, so that a page opened in another tab neither shows it nor uses it up. The old screen
	 * in wp-admin keeps its one place for all of them.
	 *
	 * What a page never came for is cleared when the next press leaves something, ten minutes later or after.
	 *
	 * @param array $outcome `status`, `message` and what a form has to come back with.
	 * @param array $args    The page the press goes back to, as `url()` takes it.
	 */
	public static function leave( array $outcome, array $args ): void {
		if ( ! self::moved() ) {
			WPCPM_Flash::set( WPCPM_Track_Builder::FLASH, $outcome );

			return;
		}

		WPCPM_Flash::sweep(
			static function ( $channel, $kept ) {
				return 0 === strpos( $channel, WPCPM_Track_Builder::FLASH ) && array() === self::fresh( $kept );
			}
		);
		WPCPM_Flash::set(
			self::place( $args ),
			array(
				'at'   => time(),
				'left' => $outcome,
			)
		);
	}

	/**
	 * What the last press left for the page this request asks for, handed over once.
	 *
	 * @return array As `leave()` was given it; empty when there is nothing.
	 */
	private static function left_here(): array {
		$args = array(
			self::ARG_TRACK     => WPCPM_Request::id( self::ARG_TRACK ),
			self::ARG_QUESTION  => WPCPM_Request::exact( self::ARG_QUESTION ),
			self::ARG_PAGE      => WPCPM_Request::key( self::ARG_PAGE ),
			self::ARG_GROUP     => WPCPM_Request::key( self::ARG_GROUP ),
			self::ARG_NEW       => WPCPM_Request::id( self::ARG_NEW ),
			self::ARG_DUPLICATE => WPCPM_Request::id( self::ARG_DUPLICATE ),
		);

		return self::fresh( WPCPM_Flash::take( self::place( $args ) ) );
	}

	/**
	 * The channel of `WPCPM_Flash` one page has to itself. A lesson or a place chosen for Add a question makes no other page.
	 *
	 * @param array $args As `url()` takes them.
	 * @return string
	 */
	private static function place( array $args ): string {
		unset( $args[ self::ARG_LESSON ], $args[ self::ARG_PLACE ] );

		return WPCPM_Track_Builder::FLASH . ':' . http_build_query( self::dashboard_query( self::one_page( $args ) ) );
	}

	/**
	 * What `leave()` kept, unless it has waited longer than a refused form does.
	 *
	 * @param mixed $kept What a channel holds.
	 * @return array Empty when it is too old, or nothing `leave()` wrote.
	 */
	private static function fresh( $kept ): array {
		$is_kept = is_array( $kept ) && isset( $kept['at'], $kept['left'] ) && is_array( $kept['left'] );

		return $is_kept && time() - (int) $kept['at'] <= WPCPM_Flash::KEPT_FOR ? $kept['left'] : array();
	}

	/**
	 * The arguments of an address of the old screen, for `url()`: each ID as a number, and a question's column letter for
	 * letter, since `url()` encodes it and nothing is looked up by it here.
	 *
	 * @param array $query The address's arguments, unslashed.
	 * @return array<string, int|string>
	 */
	public static function asked( array $query ): array {
		$args = array();

		foreach ( array_merge( array( self::ARG_NEW, self::ARG_DUPLICATE, self::ARG_TRACK, self::ARG_LESSON ), array_values( self::OLD_PAGES ) ) as $name ) {
			$args[ $name ] = isset( $query[ $name ] ) && is_scalar( $query[ $name ] ) ? absint( $query[ $name ] ) : 0;
		}

		if ( isset( $query[ self::ARG_QUESTION ] ) && is_string( $query[ self::ARG_QUESTION ] ) ) {
			$args[ self::ARG_QUESTION ] = $query[ self::ARG_QUESTION ];
		}

		return $args;
	}

	/**
	 * A page's arguments on the dashboard, encoded.
	 *
	 * @param array $args As `url()` takes them.
	 * @return array<string, string|int>
	 */
	private static function dashboard_query( array $args ): array {
		$track = isset( $args[ self::ARG_TRACK ] ) ? (int) $args[ self::ARG_TRACK ] : 0;

		if ( $track <= 0 ) {
			return self::start_query( $args );
		}

		$query = array( self::ARG_TRACK => $track );

		if ( isset( $args[ self::ARG_QUESTION ] ) && '' !== (string) $args[ self::ARG_QUESTION ] ) {
			$query[ self::ARG_QUESTION ] = rawurlencode( (string) $args[ self::ARG_QUESTION ] );

			return $query;
		}

		$lesson = isset( $args[ self::ARG_LESSON ] ) ? (int) $args[ self::ARG_LESSON ] : 0;
		$page   = $lesson > 0 ? 'questions' : (string) ( $args[ self::ARG_PAGE ] ?? '' );

		if ( ! in_array( $page, self::PAGES, true ) ) {
			return $query;
		}

		$query[ self::ARG_PAGE ] = $page;

		if ( 'questions' === $page ) {
			$group = (string) ( $args[ self::ARG_GROUP ] ?? '' );

			$query[ self::ARG_GROUP ] = in_array( $group, WPCPM_Track_Definition::GROUPS, true ) ? $group : self::FIRST_GROUP;

			if ( ! empty( $args[ self::ARG_PLACE ] ) ) {
				$query[ self::ARG_PLACE ] = sanitize_key( (string) $args[ self::ARG_PLACE ] );
			}
		}

		if ( $lesson > 0 ) {
			$query[ self::ARG_LESSON ] = $lesson;
		}

		return $query;
	}

	/**
	 * A page's arguments in wp-admin, encoded, as the old screen has always written them. A track's details and its
	 * questions are both on its one page there.
	 *
	 * @param array $args As `url()` takes them.
	 * @return array<string, string|int>
	 */
	private static function old_query( array $args ): array {
		$track = isset( $args[ self::ARG_TRACK ] ) ? (int) $args[ self::ARG_TRACK ] : 0;
		$page  = (string) ( $args[ self::ARG_PAGE ] ?? '' );

		if ( $track <= 0 ) {
			return self::start_query( $args );
		}

		if ( isset( self::OLD_PAGES[ $page ] ) ) {
			return array( self::OLD_PAGES[ $page ] => $track );
		}

		$query = array( self::ARG_TRACK => $track );

		if ( isset( $args[ self::ARG_QUESTION ] ) && '' !== (string) $args[ self::ARG_QUESTION ] ) {
			$query[ self::ARG_QUESTION ] = rawurlencode( (string) $args[ self::ARG_QUESTION ] );
		} elseif ( ! empty( $args[ self::ARG_LESSON ] ) ) {
			$query[ self::ARG_LESSON ] = (int) $args[ self::ARG_LESSON ];
		}

		return $query;
	}

	/**
	 * The arguments of the two pages that make a track, the same in both places; none for the list.
	 *
	 * @param array $args As `url()` takes them.
	 * @return array<string, int>
	 */
	private static function start_query( array $args ): array {
		if ( ! empty( $args[ self::ARG_NEW ] ) ) {
			return array( self::ARG_NEW => 1 );
		}

		return ! empty( $args[ self::ARG_DUPLICATE ] ) ? array( self::ARG_DUPLICATE => (int) $args[ self::ARG_DUPLICATE ] ) : array();
	}

	/**
	 * Draw the page the address asks for.
	 *
	 * @param array $frame `page_name` and `messages`, as `WPCPM_Administrators_Dashboard::people_frame()` gives them.
	 */
	public static function render( array $frame = array() ): void {
		if ( ! self::shown() || ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		$frame = array_merge(
			array(
				'page_name' => '',
				'messages'  => null,
			),
			$frame
		);

		wp_enqueue_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/tracks.css', array( WPCPM_UI::STYLE ), WPCPM_VERSION );

		$flash = self::left_here();
		$track = WPCPM_Request::id( self::ARG_TRACK );
		$copy  = WPCPM_Request::id( self::ARG_DUPLICATE );
		$asked = max( $track, $copy );

		if ( $asked > 0 && is_array( WPCPM_Track_Store::get( $asked ) ) ) {
			if ( $asked === $track ) {
				self::render_track( $frame, $track, $flash );
			} else {
				WPCPM_Track_View::render_duplicate( $frame, $copy, $flash );
			}

			return;
		}

		if ( 0 === $asked && WPCPM_Request::id( self::ARG_NEW ) > 0 ) {
			WPCPM_Track_View::render_new( $frame, $flash );

			return;
		}

		if ( $asked > 0 && empty( $flash['message'] ) ) {
			$flash = array(
				'status'  => 'error',
				'message' => __( 'That track does not exist.', 'wpcredits-program-manager' ),
			);
		}

		self::render_list( $frame, $flash );
	}

	/**
	 * Draw the page of one track the address asks for; the track's own when it names none.
	 *
	 * @param array $frame As `render()` takes it.
	 * @param int   $track The track.
	 * @param array $flash What the last press left.
	 */
	private static function render_track( array $frame, int $track, array $flash ): void {
		$question = WPCPM_Request::exact( self::ARG_QUESTION );

		if ( '' !== $question ) {
			$form = WPCPM_Track_Builder::question_form( $track, $question );

			if ( null !== $form ) {
				WPCPM_Track_Question_Form::render( $frame, $form, $flash );

				return;
			}

			$flash = array(
				'status'  => 'error',
				'message' => __( 'That question is no longer on this track.', 'wpcredits-program-manager' ),
			);

			WPCPM_Track_Questions_View::render( $frame, $track, $flash );

			return;
		}

		switch ( WPCPM_Request::key( self::ARG_PAGE ) ) {
			case 'details':
				WPCPM_Track_View::render_details( $frame, $track, $flash );
				break;

			case 'questions':
				WPCPM_Track_Questions_View::render( $frame, $track, $flash );
				break;

			case 'preview':
				WPCPM_Track_Publish_View::render_preview( $frame, $track, $flash );
				break;

			case 'publish':
				WPCPM_Track_Publish_View::render_publish( $frame, $track, $flash );
				break;

			case 'history':
				WPCPM_Track_Publish_View::render_history( $frame, $track, $flash );
				break;

			default:
				WPCPM_Track_View::render( $frame, $track, $flash );
		}
	}

	/**
	 * Whether the Track Builder is on the dashboard now. While it is not, wp-admin's screens draw and press as they always did,
	 * so what is new in a press belongs to this page alone.
	 *
	 * @return bool
	 */
	public static function moved(): bool {
		return class_exists( 'WPCPM_Admin_Redirects' ) && WPCPM_Admin_Redirects::tracks_moved();
	}

	/**
	 * Ask once more, on a page of its own, before a press that cannot be undone or that reaches people, when the browser
	 * has not asked. The old screen in wp-admin asks in the browser alone, so while it is the tool's nothing more is asked.
	 *
	 * Called by a handler after its capability, its nonce and its state are checked (`WPCPM_Request::ask_first()`).
	 *
	 * @param string $question The question, naming the thing and whom it reaches.
	 * @param string $button   The act, as its button names it.
	 * @param string $action   The nonce's action.
	 * @param array  $back     The page the link back opens, as `url()` takes it.
	 */
	public static function ask_first( string $question, string $button, string $action, array $back ): void {
		if ( ! self::moved() ) {
			return;
		}

		WPCPM_Request::ask_first(
			array(
				'question'     => $question,
				'button'       => $button,
				'nonce_action' => $action,
				'back'         => self::url( $back ),
			)
		);
	}

	/*
	 * The list
	 * --------------------------------------------------------------------
	 */

	/**
	 * The tracks: how many there are, the two fields that narrow them, and a row for each, twenty to a page.
	 *
	 * @param array $frame As `render()` takes it.
	 * @param array $flash What the last press left.
	 */
	private static function render_list( array $frame, array $flash ): void {
		$rows   = WPCPM_Track_Builder::rows();
		$new    = WPCPM_UI::button(
			array(
				'label' => __( 'New track', 'wpcredits-program-manager' ),
				'href'  => self::url( array( self::ARG_NEW => 1 ) ),
				'side'  => 'front',
			)
		);
		$counts = array() === $rows ? '' : ( new WPCPM_Track_Builder() )->status_line();

		self::render_head( $frame, __( 'Track Builder', 'wpcredits-program-manager' ), $counts, $new, '', WPCPM_Guide_Jobs::link( 'track-new', __( 'Track Builder', 'wpcredits-program-manager' ) ) );
		self::render_message( $flash );

		if ( array() === $rows ) {
			echo WPCPM_UI::list_empty( __( 'No tracks yet. The four the program runs today appear here the next time this site loads a page.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$state  = WPCPM_Request::key( self::ARG_STATE );
		$chosen = array(
			self::ARG_FIND  => trim( WPCPM_Request::text( self::ARG_FIND ) ),
			self::ARG_STATE => in_array( $state, self::STATES, true ) ? $state : '',
		);
		$picked = self::narrowed( $rows, $chosen );

		$fields = self::fields( $chosen );

		self::render_fields( $fields );

		if ( array() === $picked ) {
			$all = array(
				'label' => __( 'Show all tracks', 'wpcredits-program-manager' ),
				'href'  => self::url(),
			);
			echo WPCPM_UI::none_found( __( 'No track matches.', 'wpcredits-program-manager' ), $fields, '', $all ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::none_found().

			return;
		}

		// The order is the one the tracks were made in, so the list has no other to ask for.
		$at      = WPCPM_List_State::read( self::PREFIX, array( 'made' ), 'made', 'asc', null, get_current_user_id() );
		$page    = WPCPM_List_State::slice( $picked, $at );
		$address = static function ( array $list_args ) use ( $chosen ): string {
			return WPCPM_List_State::address( self::url(), $chosen + $list_args );
		};

		self::render_rows( $page['rows'] );
		echo WPCPM_List_State::paging( __( 'Tracks, pages', 'wpcredits-program-manager' ), $at, $page, $address ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::paging().
	}

	/**
	 * The tracks some choices leave, in the list's order.
	 *
	 * @param array[]               $rows   `WPCPM_Track_Builder::rows()`.
	 * @param array<string, string> $chosen The words and the state, by argument.
	 * @return array[]
	 */
	private static function narrowed( array $rows, array $chosen ): array {
		$find = self::fold( $chosen[ self::ARG_FIND ] );

		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $find, $chosen ): bool {
					if ( '' !== $chosen[ self::ARG_STATE ] && $chosen[ self::ARG_STATE ] !== $row['state'] ) {
						return false;
					}

					$words = array_merge( array( $row['label'], $row['status'], $row['key'] ), array_column( $row['partners'], 'label' ) );

					return '' === $find || false !== strpos( self::fold( implode( "\n", $words ) ), $find );
				}
			)
		);
	}

	/**
	 * Words as they are compared: with no accents and in one letter case.
	 *
	 * @param string $text The words.
	 * @return string
	 */
	private static function fold( string $text ): string {
		$text = remove_accents( trim( $text ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * The two fields that narrow the list.
	 *
	 * @param array<string, string> $chosen The words and the state, by argument.
	 * @return array[] As `WPCPM_UI::narrow()` takes them.
	 */
	private static function fields( array $chosen ): array {
		$states = array( '' => __( 'All', 'wpcredits-program-manager' ) );

		foreach ( self::STATES as $state ) {
			$states[ $state ] = WPCPM_Track_Builder_Screen::state_label( $state );
		}

		return array(
			array(
				'id'    => 'wpcpm-tracks-find',
				'name'  => self::ARG_FIND,
				'label' => __( 'Find a track', 'wpcredits-program-manager' ),
				'type'  => 'search',
				'value' => $chosen[ self::ARG_FIND ],
				'attrs' => array( 'placeholder' => __( 'Name, status, key or partner', 'wpcredits-program-manager' ) ),
			),
			array(
				'id'      => 'wpcpm-tracks-state',
				'name'    => self::ARG_STATE,
				'label'   => __( 'State', 'wpcredits-program-manager' ),
				'type'    => 'select',
				'options' => $states,
				'value'   => $chosen[ self::ARG_STATE ],
			),
		);
	}

	/**
	 * The form of the two fields, side by side and always in view.
	 *
	 * @param array[] $fields `fields()`.
	 */
	private static function render_fields( array $fields ): void {
		echo '<form method="get" role="search">';
		echo WPCPM_UI::hidden_fields( self::url(), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) ) . WPCPM_UI::narrow( $fields ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo '</form>';
	}

	/**
	 * The rows of one page.
	 *
	 * @param array[] $rows Of `WPCPM_Track_Builder::rows()`.
	 */
	private static function render_rows( array $rows ): void {
		$columns = array(
			'track'     => array(
				'label'  => __( 'Track', 'wpcredits-program-manager' ),
				'header' => 'row',
			),
			'state'     => array(
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'kind'  => 'short',
				'joins' => true,
			),
			'students'  => array(
				'label' => __( 'Students', 'wpcredits-program-manager' ),
				'kind'  => 'number',
			),
			'published' => array( 'label' => __( 'Last published', 'wpcredits-program-manager' ) ),
		);
		$out     = WPCPM_UI::table_open( array_values( $columns ), array( 'caption' => __( 'Tracks', 'wpcredits-program-manager' ) ) );

		foreach ( $rows as $row ) {
			$partners = WPCPM_Track_Builder_Screen::partners_sentence( $row );
			$name     = '<a href="' . esc_url( self::url( array( self::ARG_TRACK => $row['id'] ) ) ) . '">' . WPCPM_UI::breakable( $row['label'] ) . '</a>'
				. ( $row['status'] === $row['label'] ? '' : WPCPM_UI::cell_sub( $row['status'] ) )
				. ( '' === $partners ? '' : WPCPM_UI::cell_sub( $partners ) );

			foreach ( self::warnings( $row ) as $warning ) {
				$name .= WPCPM_UI::cell_sub( '', '<span class="wpcpm-tracks-warning">' . $warning . '</span>' );
			}

			$out .= WPCPM_UI::row_open()
				. WPCPM_UI::cell( $columns['track'], $name )
				. WPCPM_UI::cell( $columns['state'], self::state_tag( $row['state'] ) )
				. WPCPM_UI::cell( $columns['students'], esc_html( number_format_i18n( $row['students'] ) ) )
				. WPCPM_UI::cell( $columns['published'], esc_html( WPCPM_Track_Builder_Screen::published_line( $row, true ) ) )
				. WPCPM_UI::row_close();
		}

		echo $out . WPCPM_UI::table_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/*
	 * What the pages share
	 * --------------------------------------------------------------------
	 */

	/**
	 * What stands in the way of a live track: the last compile left it out, or its status is no longer one of the current
	 * students'.
	 *
	 * @param array $row One of `WPCPM_Track_Builder::rows()`.
	 * @return string[] Escaped markup, one each.
	 */
	public static function warnings( array $row ): array {
		$out = array();

		if ( ! empty( $row['skipped'] ) ) {
			$out[] = esc_html( WPCPM_Track_Builder_Screen::skipped_sentence( $row['skipped'] ) );
		}

		if ( ! empty( $row['unlisted'] ) ) {
			$out[] = WPCPM_Track_Builder_Screen::unlisted_html( $row );
		}

		return $out;
	}

	/**
	 * A track's state, as a tag.
	 *
	 * @param string $state `WPCPM_Track_Store::state()`.
	 * @return string Escaped markup.
	 */
	public static function state_tag( string $state ): string {
		$tones = array(
			'published' => 'green',
			'changed'   => 'amber',
		);

		return WPCPM_UI::tag( WPCPM_Track_Builder_Screen::state_label( $state ), $tones[ $state ] ?? '' );
	}

	/**
	 * What a Save leaves for the next page: its sentence, and when students see what was saved. The dashboard leads to
	 * Publish, and says nothing of it when the live site has all of it already; the old screen says its own words.
	 *
	 * @param int    $track   The track.
	 * @param string $message What was saved.
	 * @param string $old     The old screen's words for when students see it.
	 * @return array `status` and `message`, and `publish`, the track, where there is something to publish.
	 */
	public static function saved( int $track, string $message, string $old ): array {
		$out = array(
			'status'  => 'success',
			'message' => $message,
		);

		if ( ! self::moved() ) {
			$out['message'] .= ' ' . $old;
		} elseif ( 'published' !== WPCPM_Track_Store::state( $track ) ) {
			$out['publish'] = $track;
		}

		return $out;
	}

	/**
	 * The words around a link to a page of the track, for a sentence that ends in one.
	 *
	 * @return string
	 */
	public static function go_to(): string {
		/* translators: %s: the name of a page, such as Publish. It is a link. */
		return __( 'Go to %s.', 'wpcredits-program-manager' );
	}

	/**
	 * What the last press did, in its one sentence, and after a Save the way to Publish.
	 *
	 * @param array $flash `status` and `message`, and `publish` as `saved()` gives it.
	 */
	public static function render_message( array $flash ): void {
		if ( empty( $flash['message'] ) ) {
			return;
		}

		$tone    = isset( $flash['status'] ) && in_array( $flash['status'], array( 'error', 'warning' ), true ) ? $flash['status'] : 'success';
		$message = (string) $flash['message'];
		$track   = (int) ( $flash['publish'] ?? 0 );
		$named   = array();

		if ( $track > 0 ) {
			$message .= ' ' . ( 'draft' === WPCPM_Track_Store::state( $track )
				? __( 'Students see it once the track is published.', 'wpcredits-program-manager' )
				: __( 'Students see it after the next publish.', 'wpcredits-program-manager' ) );

			// The link stands at the sentence's first "%s", so a name typed with one leaves no place for it.
			if ( false === strpos( $message, '%s' ) ) {
				$message .= ' ' . self::go_to();
				$named    = array(
					'words' => __( 'Publish', 'wpcredits-program-manager' ),
					'url'   => self::page( $track, 'publish' ),
				);
			}
		}

		echo WPCPM_Dashboard_Card::message( $tone, $message, 'wpcpm-dashboard__message', '', $named ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
	}

	/**
	 * The address of one of a track's pages.
	 *
	 * @param int    $track The track.
	 * @param string $page  One of `PAGES`; '' for its own page.
	 * @return string
	 */
	public static function page( int $track, string $page = '' ): string {
		return self::url(
			array(
				self::ARG_TRACK => $track,
				self::ARG_PAGE  => $page,
			)
		);
	}

	/**
	 * The id of a question's row.
	 *
	 * @param string $column The question's column.
	 * @return string
	 */
	public static function row_id( string $column ): string {
		return 'wpcpm-question-' . md5( $column );
	}

	/**
	 * The id of the line of the heading that a question carries.
	 *
	 * @param string $column The question's column.
	 * @return string
	 */
	public static function heading_id( string $column ): string {
		return 'wpcpm-heading-' . md5( $column );
	}

	/**
	 * A page of Questions as `url()` takes it, at one question's row or at the form that adds one. The old
	 * screen has every question on the track's one page, so there it is that page.
	 *
	 * @param int    $track  The track.
	 * @param string $group  The group.
	 * @param string $anchor The id to land on, or ''.
	 * @return array<string, int|string>
	 */
	public static function group_at( int $track, string $group, string $anchor = '' ): array {
		$at = array(
			self::ARG_TRACK => $track,
			self::ARG_PAGE  => 'questions',
			self::ARG_GROUP => $group,
		);

		return '' === $anchor ? $at : $at + array( '#' => $anchor );
	}

	/**
	 * The way back to the list.
	 *
	 * @return string Escaped markup.
	 */
	public static function back(): string {
		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url() ), esc_html__( 'Back to All tracks', 'wpcredits-program-manager' ) );
	}

	/**
	 * The head of every page of a track: its name, its state and the way back, and the row of links to its pages.
	 *
	 * @param array  $frame As `render()` takes it.
	 * @param int    $track The track.
	 * @param string $here  The page drawn, one of `PAGES`; '' for the track's own, which Change the details belongs to.
	 */
	public static function render_track_head( array $frame, int $track, string $here ): void {
		$definition = (array) WPCPM_Track_Store::get( $track );
		$questions  = is_array( $definition['questions'] ?? null ) ? $definition['questions'] : array();
		$items      = array();
		$pages      = array(
			''          => __( 'Track', 'wpcredits-program-manager' ),
			'questions' => __( 'Questions', 'wpcredits-program-manager' ),
			'preview'   => __( 'Preview', 'wpcredits-program-manager' ),
			'publish'   => __( 'Publish', 'wpcredits-program-manager' ),
			'history'   => __( 'History', 'wpcredits-program-manager' ),
		);

		foreach ( $pages as $page => $label ) {
			$items[ $page ] = array(
				'label'   => $label,
				'href'    => self::page( $track, $page ),
				'current' => $page === $here || ( '' === $page && 'details' === $here ),
			);
		}

		// The forms that add a question were on the old screen's one page, each at an anchor of its own.
		$items['questions']['count']   = count( $questions );
		$items['questions']['anchors'] = array_map(
			static function ( string $group ): string {
				return 'wpcpm-questions-add-' . $group;
			},
			WPCPM_Track_Definition::GROUPS
		);

		$label = (string) ( $definition['label'] ?? '' );

		self::render_head( $frame, $label, '', '', self::state_tag( WPCPM_Track_Store::state( $track ) ) . ' ' . self::back() );

		$links = array(
			/* translators: %s: the track's name. */
			'label' => sprintf( __( 'Pages of %s', 'wpcredits-program-manager' ), $label ),
			'items' => array_values( $items ),
		);
		echo WPCPM_UI::pages( $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
	}

	/**
	 * The head of a page.
	 *
	 * @param array  $frame  As `render()` takes it.
	 * @param string $title  The page's name.
	 * @param string $lede   One sentence under it, or ''.
	 * @param string $action The page's one button, escaped, or ''.
	 * @param string $facts  What stands under the name, escaped, such as the way back, or ''.
	 * @param string $help   The link to the task in the guide (`WPCPM_Guide_Jobs::link()`), after the sentence, or ''.
	 */
	public static function render_head( array $frame, string $title, string $lede = '', string $action = '', string $facts = '', string $help = '' ): void {
		echo '<header class="wpcpm-head wpcpm-tracks-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( (string) $frame['page_name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Administrators_Dashboard::page_name().
		printf( '<p class="wpcpm-head__title">%s</p>', WPCPM_UI::breakable( $title ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::breakable().

		if ( '' !== $facts ) {
			echo '<p class="wpcpm-head__facts">' . $facts . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		}

		if ( '' !== $lede . $help ) {
			printf( '<p class="wpcpm-head__lede">%s</p>', trim( esc_html( $lede ) . ' ' . $help ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The link is escaped in WPCPM_Guide_Jobs::link().
		}

		echo '</div>';

		if ( '' !== $action ) {
			echo '<div class="wpcpm-head__actions">' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller, with WPCPM_UI::button().
		}

		echo '</header>';

		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}
	}
}
