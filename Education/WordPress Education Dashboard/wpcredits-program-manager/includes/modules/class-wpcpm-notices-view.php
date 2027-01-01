<?php
/**
 * Program updates on the Administrator Dashboard: its two pages, Updates and Notices.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the program tells its people, at `?wpcpm_view=updates` of the Administrator Dashboard: the updates, which are posts,
 * and the notices, up to two for each audience, which stand at the top of the page for the people they are for.
 *
 * **Updates** is the newest update's own page, in the same frame, with the others listed beside it
 * (`WPCPM_Administrator_Updates_View`, which draws the two links too). The page here lists them, and says so while none is
 * published. **Notices** lists the notices of the five audiences, the ended ones too, and each has a page of its own to edit
 * it on, as a new one has to be written on, so the editor and the media window load there and on no other page of the
 * dashboard.
 *
 * The notices are `WPCPM_Notices`', stored as they always were. The Saves, the fields and the editor are
 * `WPCPM_Header_Notices`', whose screen in wp-admin draws only while the dashboard has no page.
 */
final class WPCPM_Notices_View {

	/** The view's name in the dashboard's address, `WPCPM_Administrators_Dashboard::VIEW_UPDATES`. */
	const VIEW = 'updates';

	/** The argument that names the page of the view. The first page, Updates, has none. */
	const ARG_PAGE = 'wpcpm_updates';

	/** The page Notices. */
	const PAGE_NOTICES = 'notices';

	/** The argument that names the audience whose notice is edited, on the page Notices. */
	const ARG_ONE = 'wpcpm_notice_for';

	/**
	 * The argument that says which of the audience's notices: its number, or `WPCPM_Header_Notices::A_NEW`. An address
	 * without it, as all were before there could be two, opens the one that was there then (`WPCPM_Notices::one()`).
	 */
	const ARG_ID = 'wpcpm_notice_id';

	/** How many updates the page Updates lists, as many as the list beside an update. */
	const UPDATES_MAX = 20;

	/** How many words of a notice its row shows. */
	const WORDS = 14;

	/**
	 * Draw the view: the page the address names.
	 *
	 * @param array $frame What the dashboard gives the view: `page_name` (the page's H1, escaped markup, or '') and
	 *                     `messages` (a callable that prints the page's outcomes, after the head).
	 */
	public static function render( array $frame = array() ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		if ( self::PAGE_NOTICES !== WPCPM_Request::key( self::ARG_PAGE ) ) {
			self::render_updates( $frame );

			return;
		}

		$slug = WPCPM_Request::key( self::ARG_ONE );

		if ( ! array_key_exists( $slug, WPCPM_Notices::audiences() ) ) {
			self::render_list( $frame, '' === $slug ? '' : __( 'That link names no group with a notice. Choose one of the five here.', 'wpcredits-program-manager' ) );

			return;
		}

		$asked = WPCPM_Request::key( self::ARG_ID );
		$id    = WPCPM_Header_Notices::number( $asked );
		$one   = WPCPM_Header_Notices::A_NEW === $asked ? null : WPCPM_Notices::one( $slug, $id );

		if ( null === $one && null !== $id ) {
			self::render_list( $frame, __( 'That notice is not there any more. Choose one of these.', 'wpcredits-program-manager' ) );

			return;
		}

		self::render_one( $slug, $one, $frame );
	}

	/**
	 * Whether the dashboard's page is there to hold the view.
	 *
	 * @return bool
	 */
	public static function on_dashboard(): bool {
		return class_exists( 'WPCPM_Administrators_Dashboard' ) && '' !== (string) WPCPM_Administrators_Dashboard::page_url();
	}

	/**
	 * The address of Notices.
	 *
	 * @return string Not escaped.
	 */
	public static function url(): string {
		return (string) add_query_arg( array( self::ARG_PAGE => self::PAGE_NOTICES ), WPCPM_Administrators_Dashboard::view_url( self::VIEW ) );
	}

	/**
	 * The address of one notice.
	 *
	 * @param string     $slug Audience slug.
	 * @param int|string $id   Its number, or `WPCPM_Header_Notices::A_NEW`. Number 0, a notice from before there could be two, has
	 *                         the address it had then.
	 * @return string Not escaped.
	 */
	public static function edit_url( string $slug, $id = 0 ): string {
		$args = array( self::ARG_ONE => $slug );

		if ( 0 !== $id ) {
			$args[ self::ARG_ID ] = (string) $id;
		}

		return (string) add_query_arg( $args, self::url() );
	}

	/**
	 * The two links under the title Program updates, on this view and on an update's own page. Updates opens the newest
	 * update, as the menu does, or the page that says there is none.
	 *
	 * @param string $shown The page drawn: `PAGE_NOTICES`, or '' for Updates.
	 * @return string Escaped markup.
	 */
	public static function links( string $shown = '' ): string {
		$newest = class_exists( 'WPCPM_Updates' ) ? WPCPM_Updates::posts( 1, 'administrator' ) : array();

		return WPCPM_UI::pages(
			array(
				'label' => __( 'Program updates', 'wpcredits-program-manager' ),
				'items' => array(
					array(
						'label'   => __( 'Updates', 'wpcredits-program-manager' ),
						'href'    => $newest ? (string) get_permalink( $newest[0] ) : WPCPM_Administrators_Dashboard::view_url( self::VIEW ),
						'current' => self::PAGE_NOTICES !== $shown,
					),
					array(
						'label'   => __( 'Notices', 'wpcredits-program-manager' ),
						'href'    => self::url(),
						'current' => self::PAGE_NOTICES === $shown,
					),
				),
			)
		);
	}

	/**
	 * The page Updates: the updates an Administrator may read, newest first, each opening its own page.
	 *
	 * @param array $frame As `render()` takes it.
	 */
	private static function render_updates( array $frame ) {
		self::head( $frame, __( 'Program updates', 'wpcredits-program-manager' ), '', __( 'What the program has announced, the newest first.', 'wpcredits-program-manager' ) );

		echo self::links(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().

		$posts = class_exists( 'WPCPM_Updates' ) ? WPCPM_Updates::posts( self::UPDATES_MAX, 'administrator' ) : array();

		if ( ! $posts ) {
			echo WPCPM_UI::list_empty( __( 'No program update is published yet. Write one as a post in the Updates category.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::list_empty().

			return;
		}

		$out = WPCPM_UI::list_open( array( 'facts' => 'under' ) );

		foreach ( $posts as $post ) {
			$out .= WPCPM_UI::row(
				array(
					// The post's own title: core's prefixes a private post's with "Private:".
					'name'  => '' !== trim( $post->post_title ) ? $post->post_title : __( 'Program update', 'wpcredits-program-manager' ),
					'href'  => (string) get_permalink( $post ),
					'facts' => array( (string) get_the_date( '', $post ) ),
				)
			);
		}

		echo $out . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::row().
	}

	/**
	 * The page Notices: a row for each notice, those that show before those that ended, and one for an audience with none.
	 *
	 * @param array  $frame As `render()` takes it.
	 * @param string $wrong What is wrong with the address, or ''.
	 */
	private static function render_list( array $frame, string $wrong ) {
		self::head( $frame, __( 'Program updates', 'wpcredits-program-manager' ), '', __( 'Each group sees its notices at the top of its pages, the newer first. There is room for two. A person in two groups sees the notices of both.', 'wpcredits-program-manager' ) );

		if ( '' !== $wrong ) {
			echo WPCPM_Dashboard_Card::message( 'warning', $wrong ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().
		}

		echo self::links( self::PAGE_NOTICES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().

		$out = '';

		foreach ( WPCPM_Notices::audiences() as $slug => $name ) {
			$all     = WPCPM_Notices::all( $slug );
			$showing = WPCPM_Notices::showing( $all );
			$first   = true;

			foreach ( $all ? $showing + $all : array( null ) as $one ) {
				$actions = array(
					WPCPM_UI::button(
						array(
							'label'   => null === $one ? __( 'Write', 'wpcredits-program-manager' ) : __( 'Edit', 'wpcredits-program-manager' ),
							'kind'    => 'secondary',
							'href'    => self::edit_url( $slug, $one['id'] ?? 0 ),
							'context' => self::which( $slug, $one ),
							'side'    => 'front',
						)
					),
				);

				if ( $first && $all ) {
					$actions[] = WPCPM_UI::button(
						array(
							'label'   => __( 'Write another', 'wpcredits-program-manager' ),
							'kind'    => 'quiet',
							'href'    => self::edit_url( $slug, WPCPM_Header_Notices::A_NEW ),
							/* translators: %s: the audience, such as Students. Read after "Write another". */
							'context' => sprintf( __( 'notice for %s', 'wpcredits-program-manager' ), $name ),
							'side'    => 'front',
						)
					);
				}

				$out  .= self::row( $slug, $one, $actions, $first ? WPCPM_Header_Notices::editor_id( $slug ) : '' );
				$first = false;
			}
		}

		echo '<div class="wpcpm-notices-list">' . WPCPM_UI::intro( WPCPM_Header_Notices::count_line() ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $out . WPCPM_UI::list_close() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts.
	}

	/**
	 * One notice's row: whose it is, whether it shows, its first words, and what can be done with it.
	 *
	 * @param string     $slug    Audience slug.
	 * @param array|null $one     The notice, or null for an audience with none.
	 * @param string[]   $actions Escaped markup.
	 * @param string     $id      The row's id, or '' for none.
	 * @return string Escaped markup.
	 */
	private static function row( string $slug, ?array $one, array $actions, string $id = '' ): string {
		return WPCPM_UI::row(
			array(
				'id'      => $id,
				'name'    => WPCPM_Notices::audiences()[ $slug ],
				'tag'     => self::state( $one ),
				'facts'   => null === $one ? array() : array( self::first_words( $one['body'] ) ),
				'actions' => $actions,
			)
		);
	}

	/**
	 * Which notice a button is for, read after the button's word by a screen reader. Where a group has more than one, its first
	 * words say which.
	 *
	 * @param string     $slug Audience slug.
	 * @param array|null $one  The notice, or null for an audience with none.
	 * @return string Not escaped.
	 */
	private static function which( string $slug, ?array $one ): string {
		$name = WPCPM_Notices::audiences()[ $slug ];

		if ( null === $one || count( WPCPM_Notices::all( $slug ) ) < 2 ) {
			/* translators: %s: the audience, such as Students. Read after "Edit", "Write" or "Remove". */
			return sprintf( __( 'the notice for %s', 'wpcredits-program-manager' ), $name );
		}

		/* translators: 1: the audience, such as Students. 2: the notice's first words. Read after "Edit" or "Remove". */
		return sprintf( __( 'the notice for %1$s: %2$s', 'wpcredits-program-manager' ), $name, self::first_words( $one['body'] ) );
	}

	/**
	 * One notice's page: what its people see now, then the editor with its last day and its buttons. Where two show and this
	 * one, new or ended, would be a third, the two stand first, each to edit or to remove; a new one then has no editor, but
	 * for words that were typed before the second came.
	 *
	 * @param string     $slug  Audience slug.
	 * @param array|null $one   The notice, or null for a new one.
	 * @param array      $frame As `render()` takes it.
	 */
	private static function render_one( string $slug, ?array $one, array $frame ) {
		$name    = WPCPM_Notices::audiences()[ $slug ];
		$all     = WPCPM_Notices::all( $slug );
		$showing = WPCPM_Notices::showing( $all );
		$ended   = null !== $one && WPCPM_Notices::ended( $one['until'] );
		$room    = count( $showing ) < WPCPM_Notices::MOST || ( null !== $one && ! $ended );
		$state   = self::state( $one );
		$typed   = WPCPM_Header_Notices::typed( $slug, $one );

		if ( $ended ) {
			/* translators: 1: the audience, such as Students. 2: a date. */
			$lede = sprintf( __( '%1$s no longer see this notice: its last day was %2$s.', 'wpcredits-program-manager' ), $name, WPCPM_Dates::day( $one['until'] ) );
		} elseif ( null === $one && $room && $showing ) {
			/* translators: %s: the audience, such as Students. */
			$lede = sprintf( __( '%s see this notice at the top of their pages, above the one that shows now.', 'wpcredits-program-manager' ), $name );
		} elseif ( ! $room ) {
			/* translators: %s: the audience, such as Students. */
			$lede = sprintf( __( '%s see their notices at the top of their pages, the newer first.', 'wpcredits-program-manager' ), $name );
		} else {
			/* translators: %s: the audience, such as Students. */
			$lede = sprintf( __( '%s see this notice at the top of their pages.', 'wpcredits-program-manager' ), $name );
		}

		self::head(
			$frame,
			/* translators: %s: the audience, such as Students. */
			sprintf( __( 'Notice for %s', 'wpcredits-program-manager' ), $name ),
			// A new one beside others has no state yet.
			null === $one && $all ? '' : WPCPM_UI::tag( $state['words'], $state['tone'] ),
			$lede,
			WPCPM_UI::way_back( __( 'Notices', 'wpcredits-program-manager' ), self::url() )
		);

		if ( $room ) {
			self::part_now( $slug, $name );
		} else {
			self::part_full( $slug, $name, $showing, $one );

			if ( null === $one && ! $typed['kept'] ) {
				return;
			}

			if ( $typed['kept'] ) {
				// Remove, over the editor, leaves this page: what was typed is there again after it.
				WPCPM_Header_Notices::keep_on( $slug, $one, $typed );
			}
		}

		if ( null !== $one ) {
			$heading = __( 'Edit the notice', 'wpcredits-program-manager' );
		} else {
			$heading = $all ? __( 'Write another notice', 'wpcredits-program-manager' ) : __( 'Write the notice', 'wpcredits-program-manager' );
		}

		$editor_id = WPCPM_Header_Notices::editor_id( $slug );

		self::part_open( 'wpcpm-notice-edit', '<label for="' . esc_attr( $editor_id ) . '">' . esc_html( $heading ) . '</label>' );

		printf( '<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Saving', 'wpcredits-program-manager' ) );
		WPCPM_Header_Notices::fields( $slug, $one );

		echo '<div class="wpcpm-notice-fields"><div class="wpcpm-notice-fields__text">';
		self::editor( $editor_id, $typed['body'] );
		echo '</div>' . WPCPM_Header_Notices::until_field( 'wpcpm-notice-until', $typed, null === $one ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field().

		$buttons = array(
			WPCPM_UI::button(
				array(
					'label' => __( 'Save this notice', 'wpcredits-program-manager' ),
					'side'  => 'front',
				)
			),
		);

		if ( null !== $one ) {
			$buttons[] = self::remove_button( $slug, $one, __( 'Remove this notice', 'wpcredits-program-manager' ) );
		}

		if ( ! $ended ) {
			$then = $room ? __( 'Saving shows it at once. Nobody gets an email.', 'wpcredits-program-manager' ) : __( 'Nobody gets an email.', 'wpcredits-program-manager' );
		} else {
			$then = $room ? __( 'Choose today or a later day, or leave the day empty, and it shows again. Nobody gets an email.', 'wpcredits-program-manager' ) : __( 'Nobody gets an email.', 'wpcredits-program-manager' );
		}

		echo WPCPM_UI::intro( $then, 'muted' ) . WPCPM_UI::actions( $buttons ) . '</form></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts.
	}

	/**
	 * What an audience sees now: its notices as it sees them.
	 *
	 * @param string $slug Audience slug.
	 * @param string $name Its name.
	 */
	private static function part_now( string $slug, string $name ) {
		/* translators: %s: the audience, such as Students. */
		self::part_open( 'wpcpm-notice-look', esc_html( sprintf( __( 'What %s see now', 'wpcredits-program-manager' ), $name ) ) );

		$look = WPCPM_Notices::preview( $slug );

		if ( '' !== $look ) {
			// The notices' own sheet, which the site loads by itself only on a page that shows the reader a notice.
			WPCPM_Notices::enqueue();
			wp_enqueue_style( WPCPM_Notices::STYLE );

			echo $look; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered through wp_kses_post().
		} else {
			echo WPCPM_UI::intro( __( 'Nothing shows now.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		echo '</article>';
	}

	/**
	 * That two show already, and the two, each to edit or to remove.
	 *
	 * @param string     $slug    Audience slug.
	 * @param string     $name    Its name.
	 * @param array      $showing The two.
	 * @param array|null $one     The notice of the page, an ended one, or null for a new one.
	 */
	private static function part_full( string $slug, string $name, array $showing, ?array $one ) {
		self::part_open( 'wpcpm-notice-full', esc_html__( 'There is room for two notices', 'wpcredits-program-manager' ) );

		$then = null === $one ? WPCPM_Header_Notices::A_NEW : (string) $one['id'];
		$rows = '';

		foreach ( $showing as $other ) {
			ob_start();
			printf( '<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Removing', 'wpcredits-program-manager' ) );
			WPCPM_Header_Notices::fields( $slug, $other );
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( WPCPM_Header_Notices::FIELD_THEN ), esc_attr( $then ) );
			echo self::remove_button( $slug, $other, __( 'Remove', 'wpcredits-program-manager' ), self::which( $slug, $other ) ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::button().

			$remove = (string) ob_get_clean();
			$rows  .= self::row(
				$slug,
				$other,
				array(
					WPCPM_UI::button(
						array(
							'label'   => __( 'Edit', 'wpcredits-program-manager' ),
							'kind'    => 'secondary',
							'href'    => self::edit_url( $slug, $other['id'] ),
							'context' => self::which( $slug, $other ),
							'side'    => 'front',
						)
					),
					$remove,
				)
			);
		}

		$line = null === $one
			/* translators: %s: the audience, such as Students. */
			? __( 'Two notices show for %s now. Edit one of them, or remove one to write another.', 'wpcredits-program-manager' )
			/* translators: %s: the audience, such as Students. */
			: __( 'Two notices show for %s now. To show this one again, remove one of them first.', 'wpcredits-program-manager' );

		echo WPCPM_UI::intro( sprintf( $line, $name ) ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $rows . WPCPM_UI::list_close() . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts.
	}

	/**
	 * The button that removes a notice, for a form that holds its fields.
	 *
	 * @param string $slug    Audience slug.
	 * @param array  $one     The notice.
	 * @param string $label   The button's words.
	 * @param string $context What a screen reader reads after them, or ''.
	 * @return string Escaped markup.
	 */
	private static function remove_button( string $slug, array $one, string $label, string $context = '' ): string {
		return WPCPM_UI::button(
			array(
				'label'   => $label,
				'kind'    => 'quiet-danger',
				'name'    => WPCPM_Header_Notices::FIELD_DO,
				'value'   => WPCPM_Header_Notices::DO_STOP,
				'confirm' => WPCPM_Header_Notices::stop_question( $slug, $one ),
				'context' => $context,
				'side'    => 'front',
			)
		);
	}

	/**
	 * Open one part of the edit page, with its heading; `</article>` ends it.
	 *
	 * @param string $id      The part's id.
	 * @param string $heading Its heading, escaped markup.
	 */
	private static function part_open( string $id, string $heading ) {
		$header = WPCPM_UI::item_header(
			array(
				'level'     => 'h2',
				'name_html' => $heading,
			)
		);

		echo WPCPM_UI::item_open( 'wpcpm-sponsor-part', $id ) . $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts, the heading by the caller.
	}

	/**
	 * A page's head, then what the last press did and the dashboard's own outcomes.
	 *
	 * @param array  $frame As `render()` takes it.
	 * @param string $title The page's title, plain.
	 * @param string $facts The line under it, escaped markup; '' for none.
	 * @param string $lede  What the page is for, plain.
	 * @param string $back  The way back to the list, over the title (`WPCPM_UI::way_back()`), or ''.
	 */
	private static function head( array $frame, string $title, string $facts, string $lede, string $back = '' ) {
		printf(
			'<header class="wpcpm-head wpcpm-sponsor-head"><div class="wpcpm-head__copy">%1$s<p class="wpcpm-head__title">%2$s</p>%3$s<p class="wpcpm-head__lede">%4$s</p></div></header>',
			( isset( $frame['page_name'] ) ? $frame['page_name'] : '' ) . $back, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard, and in WPCPM_UI::way_back().
			esc_html( $title ),
			'' === $facts ? '' : '<p class="wpcpm-head__facts">' . $facts . '</p>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
			esc_html( $lede )
		);

		$said = WPCPM_Header_Notices::outcome();

		if ( $said ) {
			echo WPCPM_Dashboard_Card::message( $said['tone'], $said['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().
		}

		if ( isset( $frame['messages'] ) && is_callable( $frame['messages'] ) ) {
			call_user_func( $frame['messages'] );
		}
	}

	/**
	 * Whether a notice shows, and until when, as a tag says it.
	 *
	 * @param array|null $one The notice, or null for none.
	 * @return array `words` and `tone`.
	 */
	private static function state( ?array $one ): array {
		$words = __( 'Not showing', 'wpcredits-program-manager' );
		$tone  = '';

		if ( null !== $one && WPCPM_Notices::ended( $one['until'] ) ) {
			/* translators: %s: a date, the last day a notice showed. */
			$words = sprintf( __( 'Ended %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $one['until'] ) );
		} elseif ( null !== $one ) {
			$tone  = 'green';
			$words = '' === $one['until']
				? __( 'Showing', 'wpcredits-program-manager' )
				/* translators: %s: a date, the last day a notice shows. */
				: sprintf( __( 'Until %s', 'wpcredits-program-manager' ), WPCPM_Dates::day( $one['until'] ) );
		}

		return array(
			'words' => $words,
			'tone'  => $tone,
		);
	}

	/**
	 * The first words of a notice as plain text. Two blocks, and two lines, keep a space between them.
	 *
	 * @param string $body The stored notice.
	 * @return string Not escaped. A notice with no words says what it is. An opening bracket is its number, as in the saved
	 *                notice on its own page (`WPCPM_Notices::preview()`), so a shortcode stays text.
	 */
	public static function first_words( string $body ): string {
		$spaced = (string) preg_replace( '#</?(?:address|blockquote|br|dd|div|dl|dt|figcaption|figure|h[1-6]|hr|li|ol|p|pre|table|td|th|tr|ul)\b[^>]*>#i', ' ', $body );
		$words  = html_entity_decode( wp_trim_words( $spaced, self::WORDS, "\u{2026}" ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$words  = (string) preg_replace( '/^[\s\x{A0}]+|[\s\x{A0}]+$/u', '', $words );

		if ( '' !== $words ) {
			return str_replace( '[', '&#91;', $words );
		}

		return false !== stripos( $body, '<img' )
			? __( 'A picture, with no words.', 'wpcredits-program-manager' )
			: __( 'It has no words.', 'wpcredits-program-manager' );
	}

	/**
	 * The editor, on the front of the site.
	 *
	 * The dashboard is page content, and WordPress goes over a page's content once it is drawn: it turns straight quotes,
	 * dashes and "9x9" into other characters and reads the shortcodes, in the text of a textarea too. The words would come
	 * back from the browser changed, links and pictures among them, and the next Save would store them. So every character
	 * those passes look for goes into the box as its number, which only the browser reads: the box holds what is stored.
	 *
	 * @param string $editor_id The editor's id.
	 * @param string $typed     What the editor is filled with.
	 */
	private static function editor( string $editor_id, string $typed ) {
		// Core loads the media window for the post in hand, and files an upload under it. Loaded here first, for no post, an
		// upload belongs to the Media Library alone. Core draws its button only for somebody who may upload.
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$as_stored = static function () use ( $typed ) {
			return (string) preg_replace_callback(
				'/[^a-zA-Z0-9\s\x80-\xFF]|[Wx]/',
				static function ( $m ) {
					return '&#' . ord( $m[0] ) . ';';
				},
				$typed
			);
		};

		add_filter( 'the_editor_content', $as_stored, PHP_INT_MAX );
		WPCPM_Header_Notices::editor( $editor_id, $typed );
		remove_filter( 'the_editor_content', $as_stored, PHP_INT_MAX );
	}
}
