<?php
/**
 * Tools and resources on the Administrator Dashboard: the page as Administrators have it, and All links, where they change
 * what every role is given.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The view `?wpcpm_view=tools` (1.123.149), two pages under one head:
 *
 * - **For Administrators**: their own rows, as `WPCPM_Resources` draws them for any role.
 * - **All links**: one table of every row, the built-in ones and those Administrators added, narrowed by **Who**. A built-in
 *   row can be hidden and shown; an added one also moves past its neighbor, and its name opens its own page, where it is
 *   changed or removed. **Add a link** opens the same page empty.
 *
 * The rows are `WPCPM_Resources`'s and what is changed is `WPCPM_Resources_Store`'s, which answers with reasons; the words
 * are here. They are read by Administrators alone, so this file is not on the list of `bin/translators-pot.php`.
 */
final class WPCPM_Resources_View {

	/** The view, as in `?wpcpm_view=`. */
	const VIEW = 'tools';

	/** What the list's own arguments start with. */
	const PREFIX = 'wpcpm_resources';

	/** Which of the two pages is shown: ALL, or nothing for the Administrators' own. */
	const ARG_SHOW = 'wpcpm_resources_show';

	/** The role the list is narrowed to. */
	const ARG_WHO = 'wpcpm_resources_who';

	/** The added row whose page is shown, or FRESH for the page that adds one. */
	const ARG_ROW = 'wpcpm_row';

	const ALL   = 'all';
	const FRESH = 'new';

	/** The three presses; each form's nonce is its action and then its row. */
	const ACTION_SAVE   = 'wpcpm_resource_save';
	const ACTION_CHANGE = 'wpcpm_resource_change';
	const ACTION_REMOVE = 'wpcpm_resource_remove';

	/** What the last press did, until the page has said it. */
	const FLASH = 'resources';

	/** What a refused form keeps of its typing, then the row's name. */
	const KEPT = 'resource:';

	/** The boxes of the form: a field of the store's row => the name it is posted under. */
	const BOXES = array(
		'name'  => 'wpcpm_name',
		'about' => 'wpcpm_about',
		'url'   => 'wpcpm_url',
		'group' => 'wpcpm_group',
		'roles' => 'wpcpm_roles',
	);

	/**
	 * Register the presses.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_CHANGE, array( __CLASS__, 'handle_change' ) );
		add_action( 'admin_post_' . self::ACTION_REMOVE, array( __CLASS__, 'handle_remove' ) );
	}

	/**
	 * Draw the view.
	 *
	 * @param array $frame `page_name` and `messages`, as `WPCPM_Administrators_Dashboard::people_frame()` gives them.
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
		$id    = self::asked( self::ARG_ROW );

		if ( self::FRESH === $id || isset( WPCPM_Resources_Store::rows()[ $id ] ) ) {
			self::render_row( self::FRESH === $id ? '' : $id, $frame );

			return;
		}

		$here = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		if ( self::ALL !== self::asked( self::ARG_SHOW ) && '' !== WPCPM_Tools_Page::opened() ) {
			echo WPCPM_Tools_Page::head( (string) $frame['page_name'], $here ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Tools_Page::head().
			self::render_said( $frame );
			echo WPCPM_Resources::page( 'administrator', wp_get_current_user(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Resources::page().

			return;
		}

		self::render_head( (string) $frame['page_name'], WPCPM_Resources::title(), esc_html( WPCPM_Resources::lede() ) );
		self::render_said( $frame, '' !== $id ? 'gone' : '' );
		self::render_pages();

		if ( self::ALL === self::asked( self::ARG_SHOW ) ) {
			self::render_all();
		} else {
			echo WPCPM_Resources::page( 'administrator', wp_get_current_user(), true, null, null, '', $here ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Resources::page().
		}
	}

	/*
	 * What is read
	 * --------------------------------------------------------------------
	 */

	/**
	 * Every row there is: the built-in ones as the site has them now, hidden or not, and the added ones after those of their
	 * group.
	 *
	 * @return array<string, array> A row by its name: `name`, `group`, `roles`, `shown`, and `added` (whether an
	 *                              Administrator added it).
	 */
	private static function read(): array {
		$hidden = WPCPM_Resources_Store::hidden();
		$reader = wp_get_current_user();
		$rows   = array();
		$out    = array();

		foreach ( WPCPM_Resources::ROLES as $role ) {
			foreach ( WPCPM_Resources::known( $role, $reader ) as $id => $row ) {
				$rows[ $id ]            = $rows[ $id ] ?? array(
					'name'  => $row['label'],
					'group' => $row['group'],
					'roles' => array(),
					'shown' => ! in_array( $id, $hidden, true ),
					'added' => false,
				);
				$rows[ $id ]['roles'][] = $role;
			}
		}

		foreach ( WPCPM_Resources_Store::rows() as $id => $row ) {
			$rows[ $id ] = $row + array( 'added' => true );
		}

		foreach ( array_keys( WPCPM_Resources::group_names() ) as $group ) {
			foreach ( $rows as $id => $row ) {
				if ( $group === $row['group'] ) {
					$out[ $id ] = $row;
				}
			}
		}

		return $out;
	}

	/**
	 * The roles by the words of the list.
	 *
	 * @return array<string, string>
	 */
	private static function role_names(): array {
		return array(
			'student'       => __( 'Students', 'wpcredits-program-manager' ),
			'mentor'        => __( 'Mentors', 'wpcredits-program-manager' ),
			'institution'   => __( 'Institutions', 'wpcredits-program-manager' ),
			'sponsor'       => __( 'Sponsors', 'wpcredits-program-manager' ),
			'administrator' => __( 'Administrators', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Who sees a row, in words.
	 *
	 * @param string[] $roles The row's roles.
	 * @return string
	 */
	private static function seen_by( array $roles ): string {
		$names = array_intersect_key( self::role_names(), array_flip( $roles ) );

		return count( $names ) === count( WPCPM_Resources::ROLES ) ? __( 'Everybody', 'wpcredits-program-manager' ) : implode( ', ', $names );
	}

	/**
	 * An argument of the address, a view to read, which changes nothing.
	 *
	 * @param string $name The argument.
	 * @return string '' when it is not asked.
	 */
	private static function asked( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A view to read, which changes nothing.
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $name ] ) ) : '';
	}

	/**
	 * The role the list is narrowed to.
	 *
	 * @return string '' for every one.
	 */
	private static function who(): string {
		$asked = self::asked( self::ARG_WHO );

		return in_array( $asked, WPCPM_Resources::ROLES, true ) ? $asked : '';
	}

	/**
	 * The list's page and its rows a page. Its order is the page's own, so it has no other sort.
	 *
	 * @return array `WPCPM_List_State::read()`.
	 */
	private static function state(): array {
		return WPCPM_List_State::read( self::PREFIX, array( 'order' ), 'order', 'asc', null, get_current_user_id() );
	}

	/**
	 * What the list is narrowed to and its page, as an address holds them: a row's page and each press carry them, so the
	 * way back is to the list as it stood.
	 *
	 * @return array<string, string|int>
	 */
	private static function carried(): array {
		return array( self::ARG_WHO => self::who() ) + WPCPM_List_State::args( self::state() );
	}

	/**
	 * The address of All links.
	 *
	 * @param array $args More arguments, name to value; '' leaves one out.
	 * @return string Not escaped; '' while the dashboard has no page.
	 */
	private static function url( array $args = array() ): string {
		$view = (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW );

		return '' === $view ? '' : WPCPM_List_State::address( $view, array( self::ARG_SHOW => self::ALL ) + $args );
	}

	/*
	 * The head
	 * --------------------------------------------------------------------
	 */

	/**
	 * The head: the page's name, a title, the line under it, and on the page of one link the way back, on a line of its own.
	 *
	 * @param string $page_name The page's H1, escaped markup.
	 * @param string $title     The title.
	 * @param string $lede      The line under it, escaped markup.
	 * @param string $back      The way back, escaped markup, or ''.
	 */
	private static function render_head( string $page_name, string $title, string $lede, string $back = '' ): void {
		echo '<header class="wpcpm-head"><div class="wpcpm-head__copy">';
		echo WPCPM_UI::head_row( $page_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
		echo '<p class="wpcpm-head__title">' . WPCPM_UI::breakable( $title ) . '</p><p class="wpcpm-head__lede">' . $lede . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::breakable() and by the callers.
		echo '' !== $back ? '<div class="wpcpm-head__actions">' . $back . '</div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().
		echo '</div></header>';
	}

	/**
	 * What the page has to say, then what the last press did.
	 *
	 * @param array  $frame `render()`'s.
	 * @param string $else  What is said when no press says more: one of `sentences()`, or ''.
	 */
	private static function render_said( array $frame, string $else = '' ): void {
		if ( is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}

		$done = WPCPM_Flash::take( self::FLASH );
		$done = is_array( $done ) ? $done : array();
		$said = self::sentences( self::seen_by( (array) ( $done['roles'] ?? array() ) ) )[ (string) ( $done['said'] ?? $else ) ] ?? null;

		if ( null !== $said ) {
			echo WPCPM_Dashboard_Card::message( $said[0], $said[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_Dashboard_Card::message().
		}
	}

	/**
	 * What a press can end in.
	 *
	 * @param string $who Who sees the link that was saved, as `seen_by()` names them.
	 * @return array<string, array{string, string}> An outcome => its tone and its sentence.
	 */
	private static function sentences( string $who ): array {
		return array(
			/* translators: %s: who sees the link, as Students, Mentors. */
			'added'                          => array( 'success', sprintf( __( 'The link is added, at the end of its group. Who sees it: %s.', 'wpcredits-program-manager' ), $who ) ),
			/* translators: %s: who sees the link, as Students, Mentors. */
			'saved'                          => array( 'success', sprintf( __( 'The link is saved. Who sees it: %s.', 'wpcredits-program-manager' ), $who ) ),
			'saved-hidden'                   => array( 'success', __( 'The link is saved. It stays hidden.', 'wpcredits-program-manager' ) ),
			'hidden'                         => array( 'success', __( 'The link is hidden. Nobody sees it now.', 'wpcredits-program-manager' ) ),
			'shown'                          => array( 'success', __( 'The link is shown again.', 'wpcredits-program-manager' ) ),
			'moved'                          => array( 'success', __( 'The link is moved.', 'wpcredits-program-manager' ) ),
			'removed'                        => array( 'success', __( 'The link is removed.', 'wpcredits-program-manager' ) ),
			WPCPM_Resources_Store::GONE      => array( 'warning', __( 'That link is no longer on the list.', 'wpcredits-program-manager' ) ),
			WPCPM_Resources_Store::BUSY      => array( 'warning', __( 'Another Administrator is saving right now. Try again in a moment.', 'wpcredits-program-manager' ) ),
			WPCPM_Resources_Store::CHANGED   => array( 'error', __( 'Another Administrator changed this link while you were editing it. The boxes hold what you typed: Save puts it in place of theirs.', 'wpcredits-program-manager' ) ),
			WPCPM_Resources_Store::NOT_SAVED => array( 'error', __( 'The change was not saved. Try again.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The ways to the two pages, while they have an address.
	 */
	private static function render_pages(): void {
		if ( '' === self::url() ) {
			return;
		}

		$all   = self::ALL === self::asked( self::ARG_SHOW );
		$pages = WPCPM_UI::pages(
			array(
				'label' => WPCPM_Resources::title(),
				'items' => array(
					array(
						'label'   => __( 'For Administrators', 'wpcredits-program-manager' ),
						'href'    => (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
						'current' => ! $all,
					),
					array(
						'label'   => __( 'All links', 'wpcredits-program-manager' ),
						'href'    => self::url(),
						'current' => $all,
					),
				),
			)
		);

		echo $pages; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().
	}

	/*
	 * All links
	 * --------------------------------------------------------------------
	 */

	/**
	 * The list: Who, how many links with Add a link, the table, and the paging line.
	 */
	private static function render_all(): void {
		$who     = self::who();
		$rows    = array_filter(
			self::read(),
			static function ( array $row ) use ( $who ): bool {
				return '' === $who || in_array( $who, $row['roles'], true );
			}
		);
		$state   = self::state();
		$page    = WPCPM_List_State::slice( array_keys( $rows ), $state );
		$count   = count( $rows );
		$address = static function ( array $args ) use ( $who ): string {
			return self::url( array( self::ARG_WHO => $who ) + $args );
		};
		$clear   = static function (): string {
			return self::url();
		};
		$field   = array(
			'key'     => 'who',
			'id'      => 'wpcpm-resources-who',
			'name'    => self::ARG_WHO,
			'label'   => __( 'Who', 'wpcredits-program-manager' ),
			'type'    => 'select',
			'options' => array( '' => __( 'All', 'wpcredits-program-manager' ) ) + self::role_names(),
			'value'   => $who,
		);
		$add     = self::way( __( 'Add a link', 'wpcredits-program-manager' ), 'secondary', self::url( self::carried() + array( self::ARG_ROW => self::FRESH ) ) );
		$hidden  = WPCPM_UI::hidden_fields( (string) WPCPM_Administrators_Dashboard::view_url( self::VIEW ), array( WPCPM_Administrators_Dashboard::VIEW_ARG => self::VIEW ) );
		/* translators: %s: how many links a list holds. */
		$words = sprintf( _n( '%s link', '%s links', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		echo '<form method="get" role="search">' . $hidden . '<input type="hidden" name="' . esc_attr( self::ARG_SHOW ) . '" value="' . esc_attr( self::ALL ) . '" />' . WPCPM_UI::narrow( array( $field ) ) . '</form>';
		echo WPCPM_UI::chosen( array( $field ), $clear, self::url() );
		echo WPCPM_UI::list_head( $words, '', __( 'Press the name of a link you added to change or remove it. A link made for everybody is in every audience\'s list. Built-in links can be hidden, not changed or moved.', 'wpcredits-program-manager' ), $add );

		// Never empty: everybody has the tools the plugin knows.
		echo self::table( $rows, $page['rows'] );
		echo '' !== self::url() ? WPCPM_List_State::paging( __( 'All links, pages', 'wpcredits-program-manager' ), $state, $page, $address ) : '';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A button that opens a page of the view; none without an address, where the button would be one that sends a form.
	 *
	 * @param string $label Its words.
	 * @param string $kind  As `WPCPM_UI::button()` takes it.
	 * @param string $url   The page's address, not escaped.
	 * @return string Escaped markup, or ''.
	 */
	private static function way( string $label, string $kind, string $url ): string {
		return '' === $url ? '' : WPCPM_UI::button(
			array(
				'label' => $label,
				'kind'  => $kind,
				'href'  => $url,
				'side'  => 'front',
			)
		);
	}

	/**
	 * The table, a row each.
	 *
	 * @param array<string, array> $rows Every row of the list as it is narrowed, by name: what a row moves past.
	 * @param string[]             $ids  The names of the rows of this page.
	 * @return string Escaped markup.
	 */
	private static function table( array $rows, array $ids ): string {
		$columns = array(
			array(
				'label'  => __( 'Name', 'wpcredits-program-manager' ),
				'kind'   => 'text',
				'header' => 'row',
			),
			array(
				'label' => __( 'Group', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			array(
				'label' => __( 'Who sees it', 'wpcredits-program-manager' ),
				'kind'  => 'text',
			),
			array(
				'label' => __( 'State', 'wpcredits-program-manager' ),
				'kind'  => 'short',
				'joins' => true,
			),
			array(
				'label' => '',
				'kind'  => 'action',
			),
		);
		$groups  = WPCPM_Resources::group_names();
		$carried = self::carried();
		$out     = WPCPM_UI::table_open( $columns, array( 'caption' => __( 'All links', 'wpcredits-program-manager' ) ) );

		foreach ( $ids as $id ) {
			$row   = $rows[ $id ];
			$name  = WPCPM_UI::breakable( $row['name'] );
			$url   = $row['added'] ? self::url( $carried + array( self::ARG_ROW => $id ) ) : '';
			$cells = array(
				( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $name . '</a>' : $name ) . ( $row['added'] ? '' : WPCPM_UI::cell_sub( __( 'Built in', 'wpcredits-program-manager' ) ) ),
				esc_html( $groups[ $row['group'] ] ),
				esc_html( self::seen_by( $row['roles'] ) ),
				$row['shown'] ? WPCPM_UI::tag( __( 'Shown', 'wpcredits-program-manager' ), 'green' ) : WPCPM_UI::tag( __( 'Hidden', 'wpcredits-program-manager' ) ),
				self::presses( $id, $rows, $carried ),
			);
			$out  .= WPCPM_UI::row_open();

			foreach ( $columns as $at => $column ) {
				$out .= WPCPM_UI::cell( $column, $cells[ $at ] );
			}

			$out .= WPCPM_UI::row_close();
		}

		return $out . WPCPM_UI::table_close();
	}

	/**
	 * What can be done with a row where it stands: an added one moves past the added one before it or after it in its group,
	 * as the list is narrowed, and every row is hidden or shown.
	 *
	 * @param string $id      The row.
	 * @param array  $rows    As `table()` takes them.
	 * @param array  $carried `carried()`.
	 * @return string Escaped markup: one form.
	 */
	private static function presses( string $id, array $rows, array $carried ): string {
		$row     = $rows[ $id ];
		$beside  = $row['added'] ? array_keys(
			array_filter(
				$rows,
				static function ( array $other ) use ( $row ): bool {
					return $other['added'] && $other['group'] === $row['group'];
				}
			)
		) : array();
		$at      = array_search( $id, $beside, true );
		$buttons = array();
		$ways    = array();

		if ( false !== $at && $at > 0 ) {
			$ways[] = array( __( 'Move up', 'wpcredits-program-manager' ), 'wpcpm_move', 'before:' . $beside[ $at - 1 ] );
		}

		if ( false !== $at && $at < count( $beside ) - 1 ) {
			$ways[] = array( __( 'Move down', 'wpcredits-program-manager' ), 'wpcpm_move', 'after:' . $beside[ $at + 1 ] );
		}

		$ways[] = $row['shown']
			? array( __( 'Hide', 'wpcredits-program-manager' ), 'wpcpm_show', '0' )
			: array( __( 'Show again', 'wpcredits-program-manager' ), 'wpcpm_show', '1' );

		foreach ( $ways as list( $label, $name, $value ) ) {
			$buttons[] = WPCPM_UI::button(
				array(
					'label'   => $label,
					'kind'    => 'quiet',
					'type'    => 'submit',
					'name'    => $name,
					'value'   => $value,
					'context' => $row['name'],
					'side'    => 'front',
				)
			);
		}

		return self::form( self::ACTION_CHANGE, $id, WPCPM_UI::actions( $buttons ), __( 'Saving', 'wpcredits-program-manager' ), $carried );
	}

	/**
	 * A form of the view, with the way back to the list as it stands.
	 *
	 * @param string $action  One of the `ACTION_*`.
	 * @param string $id      The row it is about, FRESH for one that is added.
	 * @param string $inner   Its fields and buttons, escaped markup.
	 * @param string $busy    What the button says while the press is on its way.
	 * @param array  $carried `carried()`.
	 * @param string $confirm The question asked first, '' for none.
	 * @return string Escaped markup.
	 */
	private static function form( string $action, string $id, string $inner, string $busy, array $carried, string $confirm = '' ): string {
		ob_start();
		printf(
			'<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s"%3$s>',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $busy ),
			'' !== $confirm ? ' data-wpcpm-confirm="' . esc_attr( $confirm ) . '"' : ''
		);
		echo WPCPM_UI::nonce( $action . '_' . $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::nonce().
		printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_ROW ), esc_attr( $id ) );
		WPCPM_Return::view_field( self::VIEW, '', self::ALL, $carried );

		return (string) ob_get_clean() . $inner . '</form>';
	}

	/*
	 * One row
	 * --------------------------------------------------------------------
	 */

	/**
	 * The page that adds a row, or changes one and removes it.
	 *
	 * @param string $id    The row, or '' for a new one.
	 * @param array  $frame `render()`'s.
	 */
	private static function render_row( string $id, array $frame ): void {
		$fresh   = '' === $id;
		$row     = $fresh ? WPCPM_Resources_Store::clean( array() ) : WPCPM_Resources_Store::rows()[ $id ];
		$kept    = WPCPM_Flash::kept( self::KEPT . $id );
		$carried = self::carried();
		$back    = self::way( __( 'Back to All links', 'wpcredits-program-manager' ), 'quiet', self::url( $carried ) );
		$held    = array_intersect_key( $kept['values'], self::BOXES );

		// A box is drawn with what was typed, an entity too: what a refused save kept, else what the store holds.
		foreach ( array( 'name', 'about', 'url' ) as $field ) {
			if ( isset( $held[ $field ] ) ) {
				$held[ $field ] = WPCPM_Typed_Text::kept_attr( $held[ $field ] );
			} else {
				$held[ $field ] = 'url' === $field ? WPCPM_Typed_Text::kept_attr( $row[ $field ] ) : WPCPM_Typed_Text::attr_text( $row[ $field ] );
			}
		}

		self::render_head(
			(string) $frame['page_name'],
			$fresh ? __( 'Add a link', 'wpcredits-program-manager' ) : $row['name'],
			esc_html__( 'Anybody who has the address can open it, so do not add a link that must stay private.', 'wpcredits-program-manager' ),
			$back
		);
		self::render_said( $frame );

		$save = WPCPM_UI::button(
			array(
				'label' => $fresh ? __( 'Add the link', 'wpcredits-program-manager' ) : __( 'Save', 'wpcredits-program-manager' ),
				'kind'  => 'primary',
				'type'  => 'submit',
				'side'  => 'front',
			)
		);
		$note  = $fresh || $row['shown'] ? __( 'The link is on their page at once.', 'wpcredits-program-manager' ) : __( 'The link stays hidden until you press "Show again" on the list.', 'wpcredits-program-manager' );
		$inner = '<input type="hidden" name="wpcpm_mark" value="' . esc_attr( WPCPM_Resources_Store::mark( $id ) ) . '" />'
			. self::summary( $kept['problems'] )
			. self::fields( array_merge( $row, $held ), $kept['problems'] )
			. WPCPM_UI::actions( array( $save ), $note );

		echo self::form( self::ACTION_SAVE, $fresh ? self::FRESH : $id, $inner, __( 'Saving', 'wpcredits-program-manager' ), $carried ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.

		if ( $fresh ) {
			return;
		}

		$remove = WPCPM_UI::button(
			array(
				'label' => __( 'Remove the link', 'wpcredits-program-manager' ),
				'kind'  => 'quiet-danger',
				'type'  => 'submit',
				'side'  => 'front',
			)
		);

		echo self::form( self::ACTION_REMOVE, $id, WPCPM_UI::actions( array( $remove ) ), __( 'Removing', 'wpcredits-program-manager' ), $carried, self::question( $row['name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * The fields of a row.
	 *
	 * @param array    $row      What they hold, the words ready for `esc_attr()`.
	 * @param string[] $problems Field => why it was refused.
	 * @return string Escaped markup.
	 */
	private static function fields( array $row, array $problems ): string {
		$box = static function ( string $field, string $label, string $hint, array $attrs ) use ( $row, $problems ): string {
			return WPCPM_UI::field(
				array(
					'id'      => self::field_id( $field ),
					'name'    => self::BOXES[ $field ],
					'label'   => $label,
					'type'    => 'text',
					'value'   => (string) $row[ $field ],
					'need'    => 'required',
					'hint'    => $hint,
					'attrs'   => $attrs + array( 'autocomplete' => 'off' ),
					'problem' => (string) ( $problems[ $field ] ?? '' ),
				)
			);
		};
		$labels = self::labels();

		return $box( 'name', $labels['name'], '', array( 'maxlength' => WPCPM_Resources_Store::NAME_MAX ) )
			. $box( 'about', $labels['about'], __( 'One sentence, 160 characters at most.', 'wpcredits-program-manager' ), array( 'maxlength' => WPCPM_Resources_Store::ABOUT_MAX ) )
			. $box( 'url', $labels['url'], __( 'An https address, or a page of this site, such as /faq/.', 'wpcredits-program-manager' ), array( 'inputmode' => 'url' ) )
			. WPCPM_UI::choices(
				array(
					'id'            => self::field_id( 'group' ),
					'legend'        => $labels['group'],
					'name'          => self::BOXES['group'],
					'type'          => 'radio',
					'options'       => WPCPM_Resources::group_names(),
					'checked'       => (string) $row['group'],
					'need'          => 'required',
					'group_problem' => (string) ( $problems['group'] ?? '' ),
				)
			)
			. WPCPM_UI::choices(
				array(
					'id'            => self::field_id( 'roles' ),
					'legend'        => $labels['roles'],
					'name'          => self::BOXES['roles'] . '[]',
					'type'          => 'checkbox',
					'options'       => self::role_names(),
					'checked'       => (array) $row['roles'],
					'need'          => 'required',
					'group_problem' => (string) ( $problems['roles'] ?? '' ),
				)
			);
	}

	/**
	 * The fields' labels.
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		return array(
			'name'  => __( 'Name', 'wpcredits-program-manager' ),
			'about' => __( 'What it is for', 'wpcredits-program-manager' ),
			'url'   => __( 'Address', 'wpcredits-program-manager' ),
			'group' => __( 'Group', 'wpcredits-program-manager' ),
			'roles' => __( 'Who sees it', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The id of a field's box; of a choice's first one with `$first`, where a link to the field leads.
	 *
	 * @param string $field A key of `BOXES`.
	 * @param bool   $first Whether the box itself is asked for.
	 * @return string
	 */
	private static function field_id( string $field, bool $first = false ): string {
		$id    = 'wpcpm-resource-' . $field;
		$boxes = array(
			'group' => (string) array_key_first( WPCPM_Resources::group_names() ),
			'roles' => (string) array_key_first( self::role_names() ),
		);

		return $first && isset( $boxes[ $field ] ) ? WPCPM_UI::choice_id( $id, $boxes[ $field ] ) : $id;
	}

	/**
	 * What a refused save has to have corrected, each a link to its field.
	 *
	 * @param string[] $problems Field => sentence.
	 * @return string Escaped markup, or ''.
	 */
	private static function summary( array $problems ): string {
		$fields = array();

		foreach ( self::labels() as $field => $label ) {
			$fields[ $field ] = array(
				'id'    => self::field_id( $field, true ),
				'label' => $label,
			);
		}

		return WPCPM_Form_Errors::summary( $problems, $fields );
	}

	/**
	 * Why a field was refused.
	 *
	 * @param string $field The field.
	 * @param string $why   The store's reason, or 'lost'.
	 * @return string
	 */
	private static function reason( string $field, string $why ): string {
		$reasons = array(
			'name'  => array(
				'empty' => __( 'Give the link a name.', 'wpcredits-program-manager' ),
				'long'  => __( 'The name is longer than 80 characters. Shorten it.', 'wpcredits-program-manager' ),
			),
			'about' => array(
				'empty' => __( 'Say in one sentence what the link is for.', 'wpcredits-program-manager' ),
				'long'  => __( 'The sentence is longer than 160 characters. Shorten it.', 'wpcredits-program-manager' ),
			),
			'url'   => array(
				'empty'       => __( 'Type the address the link leads to.', 'wpcredits-program-manager' ),
				'long'        => __( 'The address is longer than 2,048 characters. Use a shorter one.', 'wpcredits-program-manager' ),
				'not-address' => __( 'That is not a web address. Type all of it, as https://example.org/page/, or its path, as /faq/, for a page of this site.', 'wpcredits-program-manager' ),
				'http'        => __( 'The address starts with http. Only https addresses are taken here: check whether the page has one.', 'wpcredits-program-manager' ),
				'sign-in'     => __( 'The address holds a name or a password. Take it out, or link to a page everybody can open.', 'wpcredits-program-manager' ),
				'admin'       => __( 'That is a page of wp-admin or the sign-in page, which most people who see this list cannot use. Link to a page of the site.', 'wpcredits-program-manager' ),
				'airtable'    => __( 'The program does not link to that service. Choose a page of this site, or another page everybody can open.', 'wpcredits-program-manager' ),
			),
			'group' => array( 'empty' => __( 'Choose the group the link stands in.', 'wpcredits-program-manager' ) ),
			'roles' => array( 'empty' => __( 'Choose who sees the link.', 'wpcredits-program-manager' ) ),
		);

		return $reasons[ $field ][ $why ] ?? __( 'The site cannot keep all of this text: words after < or a code such as %20 would be lost. Write it another way.', 'wpcredits-program-manager' );
	}

	/**
	 * The question before a row is removed.
	 *
	 * @param string $name The row's name.
	 * @return string
	 */
	private static function question( string $name ): string {
		/* translators: %s: a link's name. */
		return sprintf( __( 'Remove %s? It goes from the page and from More resources for everybody who sees it.', 'wpcredits-program-manager' ), $name );
	}

	/*
	 * The presses
	 * --------------------------------------------------------------------
	 */

	/**
	 * Add a row or change one. A refused form goes back to its page, which draws it as it was typed and says why.
	 */
	public static function handle_save(): void {
		$id = self::pressed( self::ACTION_SAVE );
		$id = self::FRESH === $id ? '' : $id;

		WPCPM_Flash::forget( self::KEPT . $id );

		$typed    = array(
			'name'  => WPCPM_Request::posted_verbatim( self::BOXES['name'] ),
			'about' => WPCPM_Request::posted_verbatim( self::BOXES['about'] ),
			'url'   => WPCPM_Request::posted_verbatim( self::BOXES['url'] ),
			'group' => WPCPM_Request::posted_key( self::BOXES['group'] ),
			'roles' => WPCPM_Request::posted_list( self::BOXES['roles'], '/^[a-z]+\z/' ),
		);
		$problems = WPCPM_Resources_Store::problems( WPCPM_Resources_Store::clean( $typed ) );

		foreach ( array( 'name', 'about' ) as $field ) {
			if ( WPCPM_Typed_Text::cleaner_loses( $typed[ $field ], 'line' ) ) {
				$problems[ $field ] = 'lost';
			}
		}

		foreach ( $problems as $field => $why ) {
			$problems[ $field ] = self::reason( $field, $why );
		}

		$done = array() === $problems ? WPCPM_Resources_Store::save( $id, $typed, WPCPM_Request::posted_key( 'wpcpm_mark' ) ) : WPCPM_Resources_Store::REFUSED;

		if ( WPCPM_Resources_Store::SAVED === $done ) {
			$stays = '' !== $id && empty( WPCPM_Resources_Store::rows()[ $id ]['shown'] );
			$said  = $stays ? 'saved-hidden' : 'saved';

			self::leave( '' === $id ? 'added' : $said, '', $typed['roles'] );
		}

		if ( WPCPM_Resources_Store::GONE === $done ) {
			self::leave( $done );
		}

		WPCPM_Flash::keep( self::KEPT . $id, $typed, $problems );
		self::leave( $done, '' === $id ? self::FRESH : $id );
	}

	/**
	 * Hide a row, show it, or move an added one past another.
	 */
	public static function handle_change(): void {
		$id   = self::pressed( self::ACTION_CHANGE );
		$move = WPCPM_Request::posted_text( 'wpcpm_move' );

		if ( '' !== $move ) {
			list( $where, $by ) = array_pad( explode( ':', $move, 2 ), 2, '' );

			$done = WPCPM_Resources_Store::move( $id, $by, $where );
			$said = 'moved';
		} else {
			$show = '1' === WPCPM_Request::posted_key( 'wpcpm_show' );
			$done = WPCPM_Resources_Store::show( $id, $show );
			$said = $show ? 'shown' : 'hidden';
		}

		self::leave( WPCPM_Resources_Store::SAVED === $done ? $said : $done );
	}

	/**
	 * Remove an added row, once its question is answered.
	 */
	public static function handle_remove(): void {
		$id  = self::pressed( self::ACTION_REMOVE );
		$row = WPCPM_Resources_Store::rows()[ $id ] ?? null;

		if ( null === $row ) {
			self::leave( WPCPM_Resources_Store::GONE );
		}

		WPCPM_Request::ask_first(
			array(
				'question'     => self::question( $row['name'] ),
				'button'       => __( 'Remove the link', 'wpcredits-program-manager' ),
				'nonce_action' => self::ACTION_REMOVE . '_' . $id,
				'back'         => self::back( $id ),
			)
		);

		$done = WPCPM_Resources_Store::remove( $id );

		self::leave( WPCPM_Resources_Store::SAVED === $done ? 'removed' : $done );
	}

	/**
	 * The row a press is about, once it is an Administrator's press of a form drawn for that row.
	 *
	 * @param string $action One of the `ACTION_*`.
	 * @return string
	 */
	private static function pressed( string $action ): string {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		$id = WPCPM_Request::posted_key( self::ARG_ROW );

		check_admin_referer( $action . '_' . $id );

		return $id;
	}

	/**
	 * Where a press goes back to: the list as it was narrowed, or a row's page. While the dashboard has no page of its own,
	 * the view stands on another page of the site, which only the press itself names.
	 *
	 * @param string $id The row, FRESH for the page that adds one, or '' for the list.
	 * @return string Not escaped.
	 */
	private static function back( string $id = '' ): string {
		$url = WPCPM_Return::url( self::url() );

		if ( '' === $url ) {
			$url = (string) remove_query_arg( self::ARG_ROW, WPCPM_Request::back() );
		}

		if ( '' === $url ) {
			return admin_url();
		}

		return '' === $id ? $url : WPCPM_List_State::address( $url, array( self::ARG_ROW => $id ) );
	}

	/**
	 * End a press: keep what it did for the page to say, and go back.
	 *
	 * @param string   $said  One of `sentences()`; a refusal is said at its fields.
	 * @param string   $id    As `back()` takes it.
	 * @param string[] $roles Who sees the link that was saved.
	 */
	private static function leave( string $said, string $id = '', array $roles = array() ): void {
		if ( WPCPM_Resources_Store::REFUSED !== $said ) {
			WPCPM_Flash::set(
				self::FLASH,
				array(
					'said'  => $said,
					'roles' => $roles,
				)
			);
		}

		wp_safe_redirect( self::back( $id ) );
		exit;
	}
}
