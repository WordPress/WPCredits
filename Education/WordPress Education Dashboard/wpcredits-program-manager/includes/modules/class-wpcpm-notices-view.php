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
 * and the notices, one for each audience, which stand at the top of the page for the people they are for.
 *
 * **Updates** is the newest update's own page, in the same frame, with the others listed beside it
 * (`WPCPM_Administrator_Updates_View`, which draws the two links too). The page here lists them, and says so while none is
 * published. **Notices** lists the five audiences, and each has a page of its own to edit its notice on, so the editor and
 * the media window load there and on no other page of the dashboard.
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

		if ( array_key_exists( $slug, WPCPM_Notices::audiences() ) ) {
			self::render_one( $slug, $frame );

			return;
		}

		self::render_list( $frame, '' !== $slug );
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
	 * The address of one audience's notice.
	 *
	 * @param string $slug Audience slug.
	 * @return string Not escaped.
	 */
	public static function edit_url( string $slug ): string {
		return (string) add_query_arg( array( self::ARG_ONE => $slug ), self::url() );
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
	 * The page Notices: a row for each audience.
	 *
	 * @param array $frame   As `render()` takes it.
	 * @param bool  $unknown Whether the address named an audience there is not.
	 */
	private static function render_list( array $frame, bool $unknown ) {
		self::head( $frame, __( 'Program updates', 'wpcredits-program-manager' ), '', __( 'Each group sees its own notice at the top of its pages. A person in two groups sees both.', 'wpcredits-program-manager' ) );

		if ( $unknown ) {
			echo WPCPM_Dashboard_Card::message( 'warning', __( 'That link names no group with a notice. Choose one of the five here.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in message().
		}

		echo self::links( self::PAGE_NOTICES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::pages().

		$bodies  = WPCPM_Notices::bodies();
		$showing = 0;
		$out     = '';

		foreach ( WPCPM_Notices::audiences() as $slug => $name ) {
			$body     = (string) ( $bodies[ $slug ] ?? '' );
			$showing += '' === $body ? 0 : 1;
			$out     .= WPCPM_UI::row(
				array(
					'id'      => WPCPM_Header_Notices::editor_id( $slug ),
					'name'    => $name,
					'tag'     => self::state( $body ),
					'facts'   => '' === $body ? array() : array( self::first_words( $body ) ),
					'actions' => array(
						WPCPM_UI::button(
							array(
								'label'   => '' === $body ? __( 'Write', 'wpcredits-program-manager' ) : __( 'Edit', 'wpcredits-program-manager' ),
								'kind'    => 'secondary',
								'href'    => self::edit_url( $slug ),
								/* translators: %s: the audience, such as Students. Read after "Edit" or "Write". */
								'context' => sprintf( __( 'the notice for %s', 'wpcredits-program-manager' ), $name ),
								'side'    => 'front',
							)
						),
					),
				)
			);
		}

		$line = 0 === $showing
			? __( 'No notices are showing.', 'wpcredits-program-manager' )
			: sprintf(
				/* translators: %s: number of notices. */
				_n( '%s notice is showing.', '%s notices are showing.', $showing, 'wpcredits-program-manager' ),
				number_format_i18n( $showing )
			);

		echo '<div class="wpcpm-notices-list">' . WPCPM_UI::intro( $line ) . WPCPM_UI::list_open( array( 'facts' => 'under' ) ) . $out . WPCPM_UI::list_close() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts.
	}

	/**
	 * One audience's notice: the saved one as its people see it now, then the editor with its two buttons.
	 *
	 * @param string $slug  Audience slug.
	 * @param array  $frame As `render()` takes it.
	 */
	private static function render_one( string $slug, array $frame ) {
		$name    = WPCPM_Notices::audiences()[ $slug ];
		$body    = WPCPM_Notices::body( $slug );
		$showing = '' !== $body;
		$state   = self::state( $body );

		self::head(
			$frame,
			/* translators: %s: the audience, such as Students. */
			sprintf( __( 'Notice for %s', 'wpcredits-program-manager' ), $name ),
			WPCPM_UI::tag( $state['words'], $state['tone'] ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to Notices', 'wpcredits-program-manager' ) . '</a>',
			/* translators: %s: the audience, such as Students. */
			sprintf( __( '%s see this notice at the top of their pages.', 'wpcredits-program-manager' ), $name )
		);

		/* translators: %s: the audience, such as Students. */
		self::part_open( 'wpcpm-notice-look', esc_html( sprintf( __( 'What %s see now', 'wpcredits-program-manager' ), $name ) ) );

		if ( $showing ) {
			// The notices' own sheet, which the site loads by itself only on a page that shows the reader a notice.
			WPCPM_Notices::enqueue();
			wp_enqueue_style( WPCPM_Notices::STYLE );

			echo WPCPM_Notices::preview( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered through wp_kses_post().
		} else {
			echo WPCPM_UI::intro( __( 'Nothing shows now.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		echo '</article>';

		$heading = $showing ? __( 'Edit the notice', 'wpcredits-program-manager' ) : __( 'Write the notice', 'wpcredits-program-manager' );

		self::part_open( 'wpcpm-notice-edit', '<label for="' . esc_attr( WPCPM_Header_Notices::editor_id( $slug ) ) . '">' . esc_html( $heading ) . '</label>' );

		printf( '<form method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Saving', 'wpcredits-program-manager' ) );
		WPCPM_Header_Notices::fields( $slug, $body );

		self::editor( $slug, WPCPM_Header_Notices::typed( $slug, $body ) );

		$buttons = array(
			WPCPM_UI::button(
				array(
					'label' => __( 'Save this notice', 'wpcredits-program-manager' ),
					'side'  => 'front',
				)
			),
		);

		if ( $showing ) {
			$buttons[] = WPCPM_UI::button(
				array(
					'label'   => __( 'Remove this notice', 'wpcredits-program-manager' ),
					'kind'    => 'quiet-danger',
					'name'    => WPCPM_Header_Notices::FIELD_DO,
					'value'   => WPCPM_Header_Notices::DO_STOP,
					'confirm' => WPCPM_Header_Notices::stop_question( $name ),
					'side'    => 'front',
				)
			);
		}

		echo WPCPM_UI::intro( __( 'Saving shows it at once. Nobody gets an email.', 'wpcredits-program-manager' ), 'muted' ) . WPCPM_UI::actions( $buttons ) . '</form></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI's parts.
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
	 */
	private static function head( array $frame, string $title, string $facts, string $lede ) {
		printf(
			'<header class="wpcpm-head wpcpm-sponsor-head"><div class="wpcpm-head__copy">%1$s<p class="wpcpm-head__title">%2$s</p>%3$s<p class="wpcpm-head__lede">%4$s</p></div></header>',
			isset( $frame['page_name'] ) ? $frame['page_name'] : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the dashboard.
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
	 * Whether a notice shows, as a tag says it.
	 *
	 * @param string $body The stored notice.
	 * @return array `words` and `tone`.
	 */
	private static function state( string $body ): array {
		return '' === $body
			? array(
				'words' => __( 'Not showing', 'wpcredits-program-manager' ),
				'tone'  => '',
			)
			: array(
				'words' => __( 'Showing', 'wpcredits-program-manager' ),
				'tone'  => 'green',
			);
	}

	/**
	 * The first words of a notice as plain text. Two blocks, and two lines, keep a space between them.
	 *
	 * @param string $body The stored notice.
	 * @return string Not escaped. A notice with no words says what it is. An opening bracket is its number, as in the saved
	 *                notice on its own page (`WPCPM_Notices::preview()`), so a shortcode stays text.
	 */
	private static function first_words( string $body ): string {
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
	 * @param string $slug  Audience slug.
	 * @param string $typed What the editor is filled with.
	 */
	private static function editor( string $slug, string $typed ) {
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
		WPCPM_Header_Notices::editor( $slug, $typed );
		remove_filter( 'the_editor_content', $as_stored, PHP_INT_MAX );
	}
}
