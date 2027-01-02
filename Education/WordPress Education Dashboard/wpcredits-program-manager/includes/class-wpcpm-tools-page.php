<?php
/**
 * The tools on Tools and resources: a store to pick from, and the head of a tool that has a page of its own.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tools and resources opens with its tools (1.123.190): WordPress Playground featured, the free tools from WordPress.org,
 * the program's own with those Administrators added, and the sponsors' offers. Each is one row of a shelf: a picture or an
 * icon, the name, a sentence, and one button.
 *
 * - The tools the plugin knows are `known()`; `WPCPM_Resources` makes rows of them for every role, so **All links** lists
 *   each and an Administrator can hide it. What is drawn here is what that class hands over.
 * - A tool with a page of its own is asked with `?wpcpm_tool=` on the page's address. Each dashboard then prints `head()`
 *   in place of its own, and `WPCPM_Resources::page()` draws the tool in place of the store.
 * - Every picture is a file of the plugin: nothing is loaded from another site before a reader opens it.
 */
final class WPCPM_Tools_Page {

	/** The sheet's handle. */
	const STYLE = 'wpcpm-tools-page';

	/** The tool whose page is asked, an argument of the address of Tools and resources. */
	const ARG = 'wpcpm_tool';

	/** The one tool with a page of its own, by its row's name. */
	const PLAYGROUND = 'playground';

	/** What a tool the plugin knows is shown with: a file of assets/images/tools/, or one of `WPCPM_Icons`. */
	const MEDIA = array(
		self::PLAYGROUND     => 'playground.png',
		'patterns'           => 'pattern',
		'photos'             => 'camera',
		'openverse'          => 'media',
		'translate'          => 'translate',
		'create-block-theme' => 'create-block-theme.png',
		'plugin-check'       => 'plugin-check.svg',
	);

	/** Every other tool's icon: the Team Matcher's, and that of a link an Administrator added. */
	const ICONS = array( 'team-matcher' => 'people' );

	/** What the featured tool is shown with: three of the sites it can open. */
	const SHOWN = array( 'slides', 'photos', 'cv' );

	/**
	 * The tools the plugin knows, in their order, the featured one first. The names of products are not translated.
	 *
	 * @return array<string, array{string, string, string}> A row's name => the tool's name, address and sentence.
	 */
	public static function known(): array {
		return array(
			self::PLAYGROUND     => array( 'WordPress Playground', WPCPM_Playground_Page::URL, __( 'A whole WordPress site in your browser. No account, nothing to install, and no real site to break.', 'wpcredits-program-manager' ) ),
			'patterns'           => array( __( 'Block Pattern Directory', 'wpcredits-program-manager' ), 'https://wordpress.org/patterns/', __( 'Ready-made page sections to copy into your site.', 'wpcredits-program-manager' ) ),
			'photos'             => array( __( 'WordPress Photo Directory', 'wpcredits-program-manager' ), 'https://wordpress.org/photos/', __( 'Free photos for your site and your posts.', 'wpcredits-program-manager' ) ),
			'openverse'          => array( 'Openverse', 'https://openverse.org/', __( 'A search engine for openly licensed media.', 'wpcredits-program-manager' ) ),
			'translate'          => array( __( 'Translate WordPress', 'wpcredits-program-manager' ), 'https://translate.wordpress.org/', __( 'Put WordPress and its plugins into your language.', 'wpcredits-program-manager' ) ),
			'create-block-theme' => array( 'Create Block Theme', 'https://wordpress.org/plugins/create-block-theme/', __( 'A plugin: make a theme of your own, right in the editor.', 'wpcredits-program-manager' ) ),
			'plugin-check'       => array( 'Plugin Check', 'https://wordpress.org/plugins/plugin-check/', __( 'A plugin: test your own plugin before you share it.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The tool whose page is asked, while it has one and no Administrator hid it.
	 *
	 * @return string A row's name, or '' for the store.
	 */
	public static function opened(): string {
		return self::PLAYGROUND === WPCPM_Request::key( self::ARG ) && ! in_array( self::PLAYGROUND, WPCPM_Resources_Store::hidden(), true ) ? self::PLAYGROUND : '';
	}

	/**
	 * The store: the featured tool, then a shelf of each kind there is.
	 *
	 * @param array<string, array> $rows   The page's tools, as `WPCPM_Resources::groups()` has them.
	 * @param string               $offers The sponsors' offers, escaped markup, or ''.
	 * @param string               $here   The address of Tools and resources on the dashboard, not escaped, or ''.
	 * @return string Escaped markup, '' without a tool.
	 */
	public static function store( array $rows, string $offers, string $here ): string {
		self::enqueue();

		$free = array_intersect_key( $rows, self::MEDIA );
		$out  = '';

		if ( isset( $free[ self::PLAYGROUND ] ) ) {
			$out = self::featured( $free[ self::PLAYGROUND ], $here );
			unset( $free[ self::PLAYGROUND ] );
		}

		$out .= self::shelf( __( 'Free tools from WordPress.org', 'wpcredits-program-manager' ), $free );
		$out .= self::shelf( __( 'From the program', 'wpcredits-program-manager' ), array_diff_key( $rows, self::MEDIA ) );

		if ( '' !== $offers ) {
			$out .= '<section class="wpcpm-ui-block">' . WPCPM_UI::heading( __( 'From our sponsors', 'wpcredits-program-manager' ), 'h3', WPCPM_Resources::OFFERS ) . $offers . '</section>';
		}

		return $out;
	}

	/**
	 * The head of a tool's page: the dashboard's name, the way back to the store, the tool with the button that opens it,
	 * and what there is to know before one does.
	 *
	 * @param string $page_name The dashboard's own name, the page's H1, escaped markup.
	 * @param string $here      As `store()` takes it.
	 * @param string $viewing   An Administrator's Viewing as control, escaped markup, or ''.
	 * @return string Escaped markup.
	 */
	public static function head( string $page_name, string $here, string $viewing = '' ): string {
		self::enqueue();

		$back  = WPCPM_UI::way_back( WPCPM_Resources::title(), $here );
		$facts = '';

		foreach ( WPCPM_Playground_Page::facts() as $name => $value ) {
			$facts .= '<div><dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}

		return '<header class="wpcpm-head wpcpm-tool-head"><div class="wpcpm-head__copy">' . $page_name . ( '' !== $viewing ? WPCPM_UI::head_row( $back . $viewing ) : $back )
			. '<div class="wpcpm-tool-head__row">' . self::media( self::PLAYGROUND, 'huge' )
			. '<div class="wpcpm-tool-head__words"><h2 class="wpcpm-head__title">' . esc_html( self::known()[ self::PLAYGROUND ][0] ) . '</h2><p class="wpcpm-head__lede">' . esc_html( WPCPM_Playground_Page::lede() ) . '</p></div>'
			. '<div class="wpcpm-tool-head__act">' . self::open_featured() . '</div></div>'
			. '<dl class="wpcpm-tool-facts">' . $facts . '</dl></div></header>';
	}

	/**
	 * One tool of a shelf.
	 *
	 * @param array $args name (plain text), media (from `media()` or `frame()`), about (plain text), maker (escaped markup:
	 *                    whose it is), more (escaped markup under the sentence), act (escaped markup: its button or its
	 *                    tag), kind ('offer' for a sponsor's).
	 * @return string Escaped markup.
	 */
	public static function tool( array $args ): string {
		$kind  = 'offer' === ( $args['kind'] ?? '' ) ? ' wpcpm-shelf__tool--offer' : '';
		$maker = (string) ( $args['maker'] ?? '' );
		$about = trim( (string) ( $args['about'] ?? '' ) );
		$act   = (string) ( $args['act'] ?? '' );

		return '<li class="wpcpm-shelf__tool' . $kind . '">' . (string) ( $args['media'] ?? '' )
			. '<div class="wpcpm-shelf__words"><span class="wpcpm-shelf__name">' . WPCPM_UI::breakable( (string) ( $args['name'] ?? '' ) ) . '</span>'
			. ( '' !== $maker ? '<span class="wpcpm-shelf__maker">' . $maker . '</span>' : '' )
			. ( '' !== $about ? '<p class="wpcpm-shelf__about">' . nl2br( esc_html( $about ) ) . '</p>' : '' )
			. (string) ( $args['more'] ?? '' ) . '</div>'
			. ( '' !== $act ? '<div class="wpcpm-shelf__act">' . $act . '</div>' : '' ) . '</li>';
	}

	/**
	 * A picture in a tool's box.
	 *
	 * @param string $inner The picture, or the letter in place of one, escaped markup.
	 * @param string ...$names More of the box's kinds: `icon`, `logo`, `large`, `huge`.
	 * @return string Escaped markup.
	 */
	public static function frame( string $inner, string ...$names ): string {
		$class = 'wpcpm-shelf__media';

		foreach ( $names as $name ) {
			$class .= ' wpcpm-shelf__media--' . $name;
		}

		return '<span class="' . esc_attr( $class ) . '">' . $inner . '</span>';
	}

	/**
	 * A picture of the plugin's own.
	 *
	 * @param string $file   Its name in assets/images/tools/.
	 * @param int    $wide   Its width.
	 * @param int    $high   Its height.
	 * @param bool   $lazily Whether it waits until it is scrolled to.
	 * @return string Escaped markup. Its words are beside it, so a screen reader passes it over.
	 */
	public static function picture( string $file, int $wide, int $high, bool $lazily = true ): string {
		return '<img src="' . esc_url( WPCPM_PLUGIN_URL . 'assets/images/tools/' . $file . '?ver=' . WPCPM_VERSION ) . '" alt="" width="' . $wide . '" height="' . $high . '"' . ( $lazily ? ' loading="lazy"' : '' ) . ' decoding="async" />';
	}

	/**
	 * Ask for the page's sheet.
	 */
	public static function enqueue(): void {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/tools.css', array(), WPCPM_VERSION );
		}

		wp_enqueue_style( self::STYLE );
	}

	/**
	 * The featured tool, across the page.
	 *
	 * @param array  $row  Its row.
	 * @param string $here As `store()` takes it.
	 * @return string Escaped markup.
	 */
	private static function featured( array $row, string $here ): string {
		$page  = '' !== $here ? (string) add_query_arg( array( self::ARG => self::PLAYGROUND ), $here ) : '';
		$name  = esc_html( $row['label'] );
		$shown = '';

		foreach ( self::SHOWN as $file ) {
			$shown .= self::picture( 'blueprint-' . $file . '.jpg', 900, 472, false );
		}

		return '<section class="wpcpm-star"><div class="wpcpm-star__words"><div class="wpcpm-star__id">' . self::media( self::PLAYGROUND, 'large' )
			. '<div><h3 class="wpcpm-star__name">' . ( '' !== $page ? '<a href="' . esc_url( $page ) . '">' . $name . '</a>' : $name ) . '</h3>'
			/* translators: %s: who makes a tool, as WordPress.org. */
			. '<span class="wpcpm-shelf__maker">' . esc_html( sprintf( __( 'By %s', 'wpcredits-program-manager' ), 'WordPress.org' ) ) . '</span></div></div>'
			. '<p class="wpcpm-star__about">' . esc_html( $row['about'] ) . '</p><div class="wpcpm-star__act">' . self::open_featured()
			. ( '' === $page ? '' : WPCPM_UI::button(
				array(
					'label' => __( 'Start from a Blueprint', 'wpcredits-program-manager' ),
					'kind'  => 'secondary',
					'side'  => 'front',
					'href'  => $page . '#' . WPCPM_Playground_Page::ANCHOR,
				)
			) )
			. '</div></div><div class="wpcpm-star__show" aria-hidden="true">' . $shown . '</div></section>';
	}

	/**
	 * The button that opens WordPress Playground, the one filled button of the page.
	 *
	 * @return string Escaped markup.
	 */
	private static function open_featured(): string {
		return WPCPM_UI::button(
			array(
				'label'   => __( 'Open Playground', 'wpcredits-program-manager' ),
				'side'    => 'front',
				'href'    => WPCPM_Playground_Page::URL,
				'rel'     => 'noopener',
				'target'  => '_blank',
				'context' => __( '(opens in a new tab)', 'wpcredits-program-manager' ),
			)
		);
	}

	/**
	 * A shelf of rows, under its name.
	 *
	 * @param string               $name The shelf's name.
	 * @param array<string, array> $rows Rows, as `WPCPM_Resources` makes them.
	 * @return string Escaped markup, '' without a row.
	 */
	private static function shelf( string $name, array $rows ): string {
		$out = '';

		foreach ( $rows as $id => $row ) {
			$open = array(
				'label'   => __( 'Open', 'wpcredits-program-manager' ),
				'kind'    => 'secondary',
				'side'    => 'front',
				'href'    => $row['url'],
				'context' => $row['label'],
			);

			if ( $row['external'] ) {
				$open['rel']      = 'noopener';
				$open['target']   = '_blank';
				$open['context'] .= ' ' . __( '(opens in a new tab)', 'wpcredits-program-manager' );
			}

			$out .= self::tool(
				array(
					'name'  => $row['label'],
					'media' => self::media( (string) $id ),
					'about' => $row['about'],
					'act'   => WPCPM_UI::button( $open ),
				)
			);
		}

		return '' === $out ? '' : '<section class="wpcpm-ui-block">' . WPCPM_UI::heading( $name, 'h3' ) . '<ul class="wpcpm-shelf">' . $out . '</ul></section>';
	}

	/**
	 * What a tool is shown with: its own picture, or an icon.
	 *
	 * @param string $id   The row's name.
	 * @param string $size '', `large` or `huge`.
	 * @return string Escaped markup.
	 */
	private static function media( string $id, string $size = '' ): string {
		$sizes = '' !== $size ? array( $size ) : array();
		$media = self::MEDIA[ $id ] ?? self::ICONS[ $id ] ?? 'external';

		return false !== strpos( $media, '.' )
			? self::frame( self::picture( $media, 128, 128, false ), ...$sizes )
			: self::frame( WPCPM_Icons::svg( $media, 30 ), 'icon', ...$sizes );
	}
}
