<?php
/**
 * The Help Center: the floating button and its panel on every front-end page for a signed-in account.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Help Center block, `wpcpm/help-center`, printed once on every front-end page for a signed-in account (design of
 * 14 December 2026, approach A). Its module and style are enqueued at `wp_enqueue_scripts`, where the conditions are
 * known and before a block theme prints the import map in the head; its markup is printed early in `wp_footer`,
 * through `do_blocks()`, so the Interactivity API processes its directives and prints its state after it. A page or
 * template that places the block itself gets it there, and the footer prints none.
 */
class WPCPM_Help_Center {

	/** The block's name, the store's namespace and the module's ID. */
	const BLOCK = 'wpcpm/help-center';

	/** The style's handle. */
	const STYLE = 'wpcpm-help-center';

	/** The footer's priority: before core prints the Interactivity API's state and the enqueued modules, at 10. */
	const FOOTER_PRIORITY = 5;

	/**
	 * Whether this request has printed the block, from a page's content or from the footer.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_footer' ), self::FOOTER_PRIORITY );
		add_action( 'rest_api_init', array( 'WPCPM_Help_Center_Routes', 'register' ) );
	}

	/**
	 * Register the style, the module and the block.
	 */
	public static function register(): void {
		wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/help-center.css', array(), WPCPM_VERSION );

		if ( function_exists( 'wp_register_script_module' ) ) {
			wp_register_script_module( self::BLOCK, WPCPM_PLUGIN_URL . 'assets/js/help-center.js', array( '@wordpress/interactivity' ), WPCPM_VERSION );
		}

		$dir = WPCPM_PLUGIN_DIR . 'blocks/help-center';

		if ( function_exists( 'register_block_type' ) && file_exists( $dir . '/block.json' ) ) {
			register_block_type( $dir, array( 'render_callback' => array( __CLASS__, 'render_block' ) ) );
		}
	}

	/**
	 * For tests: forget that the block was printed.
	 */
	public static function for_tests(): void {
		self::$printed = false;
	}

	/**
	 * Whether this request prints the Help Center: a page that has one (`has_place()`), not yet printed.
	 *
	 * @return bool
	 */
	public static function should_print(): bool {
		return ! self::$printed && self::has_place();
	}

	/**
	 * Whether this request is a page with a Help Center: a signed-in account on a front-end page. Never in wp-admin,
	 * on the login page, in a feed or an embed, for a REST or an AJAX request, or in the Customizer preview.
	 *
	 * @return bool
	 */
	private static function has_place(): bool {
		if ( ! is_user_logged_in() || is_admin() ) {
			return false;
		}

		if ( ( function_exists( 'is_login' ) && is_login() ) || ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) ) {
			return false;
		}

		if ( is_feed() || is_embed() || wp_doing_ajax() || is_customize_preview() ) {
			return false;
		}

		if ( ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Load the style and the module on a page with a Help Center, and the AI Mentor card's script and style for an
	 * account that may use it, so the card the panel fetches starts at once.
	 *
	 * Asked of the page, not of whether the block was printed: a block theme draws its template before `wp_head`,
	 * so a template that places the block has printed it by the time this runs.
	 */
	public static function enqueue(): void {
		if ( ! self::has_place() ) {
			return;
		}

		wp_enqueue_style( self::STYLE );

		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( self::BLOCK );
		}

		if ( is_callable( array( 'WPCPM_Tutor_Card', 'load' ) ) && WPCPM_Help_Center_Content::offers_ai_mentor( wp_get_current_user() ) ) {
			WPCPM_Tutor_Card::load();
		}
	}

	/**
	 * Print the block at the end of the page, unless the page placed it.
	 */
	public static function print_footer(): void {
		if ( ! self::should_print() ) {
			return;
		}

		if ( function_exists( 'do_blocks' ) && class_exists( 'WP_Block_Type_Registry' ) && WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK ) ) {
			echo do_blocks( '<!-- wp:' . self::BLOCK . ' /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The block's markup, escaped in markup().

			return;
		}

		echo self::render_block(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in markup().
	}

	/**
	 * The block: the Help Center for the signed-in account, once a request.
	 *
	 * @param array         $attributes Unused.
	 * @param string        $content    Unused.
	 * @param WP_Block|null $block      Unused.
	 * @return string Escaped markup, or ''.
	 */
	public static function render_block( $attributes = array(), $content = '', $block = null ): string {
		unset( $attributes, $content, $block );

		if ( ! self::should_print() ) {
			return '';
		}

		self::$printed = true;

		$user  = wp_get_current_user();
		$holds = WPCPM_Help_Center_Content::for_user( $user );
		$seen  = (bool) get_user_meta( $user->ID, WPCPM_Help_Center_Routes::META_SEEN, true );

		if ( function_exists( 'wp_interactivity_state' ) ) {
			wp_interactivity_state( self::BLOCK, self::state( $holds, $seen ) );
		}

		return self::markup( $holds, $seen );
	}

	/**
	 * The store's state from the server: what the page opens with, the routes with the REST nonce, and the words the
	 * store writes. Every value plain, so the server's directives and the browser's read the same thing.
	 *
	 * @param array $holds What the panel holds (`WPCPM_Help_Center_Content::for_user()`).
	 * @param bool  $seen  Whether the account has opened the panel before.
	 * @return array
	 */
	public static function state( array $holds, bool $seen ): array {
		return array(
			'started'       => false,
			'open'          => false,
			'seen'          => $seen,
			'aiMentor'      => (bool) $holds['ai_mentor'],
			'ask'           => (bool) $holds['ask'],
			'inMentor'      => false,
			'moreOpen'      => false,
			'query'         => '',
			'results'       => array(),
			'searched'      => false,
			'hasResults'    => false,
			'resultsLine'   => '',
			'message'       => '',
			'askLine'       => '',
			'minChars'      => WPCPM_Help_Center_Routes::MIN_CHARS,
			'loading'       => false,
			'failed'        => false,
			'mentorLoading' => false,
			'mentorFailed'  => false,
			'mentorLoaded'  => false,
			'endpoints'     => array(
				'search' => esc_url_raw( rest_url( 'wpcpm/v1/help/search' ) ),
				'seen'   => esc_url_raw( rest_url( 'wpcpm/v1/help/seen' ) ),
				'mentor' => esc_url_raw( rest_url( 'wpcpm/v1/help/ai-mentor' ) ),
			),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'strings'       => self::strings(),
		);
	}

	/**
	 * The words the store writes into the panel.
	 *
	 * @return array<string, string>
	 */
	public static function strings(): array {
		return array(
			/* translators: %d: how many sections of the guides were found, 1. */
			'resultsOne'  => __( '%d result in the guides', 'wpcredits-program-manager' ),
			/* translators: %d: how many sections of the guides were found, more than 1. */
			'resultsMany' => __( '%d results in the guides', 'wpcredits-program-manager' ),
			'resultsNone' => __( 'Nothing in the guides matches those words.', 'wpcredits-program-manager' ),
			'busy'        => WPCPM_Help_Center_Routes::busy_message(),
			'failed'      => __( 'The search did not work. Try again in a moment.', 'wpcredits-program-manager' ),
			/* translators: %s: the words the person searched the guides for. */
			'askMentor'   => __( 'Ask the AI Mentor about "%s"', 'wpcredits-program-manager' ),
			/* translators: %s: the words the person searched the guides for. */
			'askProgram'  => __( 'Ask about the program: "%s"', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The Help Center's markup: the button, its label and the panel with its title bar, the card, the search, the
	 * Recommended guides, the More resources, the AI Mentor view and the footer.
	 *
	 * @param array $holds What the panel holds (`WPCPM_Help_Center_Content::for_user()`).
	 * @param bool  $seen  Whether the account has opened the panel before: until then the button pulses and its
	 *                     label shows.
	 * @return string Escaped markup.
	 */
	public static function markup( array $holds, bool $seen ): string {
		$name = __( 'Help Center', 'wpcredits-program-manager' );
		$out  = '<div class="wpcpm-hc' . ( $seen ? '' : ' is-new' ) . '" data-wp-interactive="' . esc_attr( self::BLOCK ) . '"';
		$out .= ' data-wp-class--is-open="state.open" data-wp-class--is-new="!state.seen" data-wp-class--is-mentor="state.inMentor" data-wp-class--is-started="state.started"';
		$out .= ' data-wp-init="callbacks.start" data-wp-on-document--keydown="actions.onKeydown" data-wp-on-document--click="actions.onDocumentClick"';
		$out .= ' data-wp-on-window--load="callbacks.makeRoom" data-wp-on-window--resize="callbacks.makeRoom" data-wp-watch="callbacks.moveFocus">';

		// Until the store starts (no script, or its module blocked or failed), the button is a plain link to the
		// account's own guide, and the toggle stays hidden: no control that does nothing is ever shown.
		if ( '' !== (string) ( $holds['guide_url'] ?? '' ) ) {
			$out .= '<a class="wpcpm-hc__button wpcpm-hc__button--link" href="' . esc_url( (string) $holds['guide_url'] ) . '" aria-label="' . esc_attr( $name ) . '" data-wp-bind--hidden="state.started">' . self::icon( 'question', 'wpcpm-hc__glyph wpcpm-hc__glyph--question' ) . '</a>';
		}

		$out .= '<button type="button" class="wpcpm-hc__button" id="wpcpm-hc-button" aria-label="' . esc_attr( $name ) . '"';
		$out .= ' aria-describedby="wpcpm-hc-label" aria-expanded="false" aria-controls="wpcpm-hc-panel" hidden data-wp-bind--hidden="!state.started" data-wp-bind--aria-expanded="state.open" data-wp-on--click="actions.toggle">';
		$out .= self::icon( 'question', 'wpcpm-hc__glyph wpcpm-hc__glyph--question' ) . self::icon( 'chevron', 'wpcpm-hc__glyph wpcpm-hc__glyph--close' ) . '</button>';
		$out .= '<span class="wpcpm-hc__label" id="wpcpm-hc-label" aria-hidden="true">' . esc_html( (string) $holds['label'] ) . '</span>';

		$out .= '<div class="wpcpm-hc__panel" id="wpcpm-hc-panel" role="dialog" aria-labelledby="wpcpm-hc-title" hidden data-wp-bind--hidden="!state.open">';
		$out .= self::head( $holds );
		$out .= '<div class="wpcpm-hc__body" data-wp-bind--hidden="state.inMentor">';
		$out .= self::card( $holds['card'] );
		$out .= self::search();
		$out .= self::results( $holds );
		$out .= '<div class="wpcpm-hc__lists" data-wp-bind--hidden="state.searched">';
		$out .= self::group( 'recommended', __( 'Recommended guides', 'wpcredits-program-manager' ), (array) $holds['recommended'] );
		$out .= self::group( 'resources', __( 'More resources', 'wpcredits-program-manager' ), (array) $holds['resources'] );
		$out .= '</div></div>';
		$out .= self::mentor_view( $holds );
		$out .= self::foot( $holds );
		$out .= '</div></div>';

		return $out;
	}

	/**
	 * The title bar: Back in the AI Mentor view, the title, the More menu while it holds anything, and Close.
	 *
	 * @param array $holds What the panel holds.
	 * @return string Escaped markup.
	 */
	private static function head( array $holds ): string {
		$out  = '<div class="wpcpm-hc__head">';
		$out .= '<button type="button" class="wpcpm-hc__icon wpcpm-hc__back" aria-label="' . esc_attr__( 'Back to the Help Center', 'wpcredits-program-manager' ) . '" hidden data-wp-bind--hidden="!state.inMentor" data-wp-on--click="actions.back">' . self::icon( 'back' ) . '</button>';
		$out .= '<h2 class="wpcpm-hc__title" id="wpcpm-hc-title" tabindex="-1">';
		$out .= '<span data-wp-bind--hidden="state.inMentor">' . esc_html__( 'Help Center', 'wpcredits-program-manager' ) . '</span>';
		$out .= '<span hidden data-wp-bind--hidden="!state.inMentor">' . esc_html__( 'AI Mentor', 'wpcredits-program-manager' ) . '</span></h2>';

		$more = (array) $holds['more'];

		if ( array() !== $more ) {
			$out .= '<div class="wpcpm-hc__more" data-wp-on--focusout="actions.moreFocusOut">';
			$out .= '<button type="button" class="wpcpm-hc__icon" id="wpcpm-hc-more-button" aria-label="' . esc_attr__( 'More', 'wpcredits-program-manager' ) . '" aria-expanded="false" aria-controls="wpcpm-hc-more" data-wp-bind--aria-expanded="state.moreOpen" data-wp-on--click="actions.toggleMore">' . self::icon( 'more' ) . '</button>';
			$out .= '<ul class="wpcpm-hc__menu" id="wpcpm-hc-more" hidden data-wp-bind--hidden="!state.moreOpen">';

			foreach ( $more as $item ) {
				if ( 'memory' === ( $item['action'] ?? '' ) ) {
					$out .= '<li><button type="button" class="wpcpm-hc__menu-item" data-wp-on--click="actions.memory">' . esc_html( (string) $item['label'] ) . '</button></li>';
				} elseif ( '' !== (string) ( $item['url'] ?? '' ) ) {
					$out .= '<li><a class="wpcpm-hc__menu-item" href="' . esc_url( (string) $item['url'] ) . '">' . esc_html( (string) $item['label'] ) . '</a></li>';
				}
			}

			$out .= '</ul></div>';
		}

		$out .= '<button type="button" class="wpcpm-hc__icon" aria-label="' . esc_attr__( 'Close', 'wpcredits-program-manager' ) . '" data-wp-on--click="actions.close">' . self::icon( 'close' ) . '</button>';

		return $out . '</div>';
	}

	/**
	 * The card with the next useful step, or nothing.
	 *
	 * @param array|null $card `title`, `text`, `link` and `url`, or null.
	 * @return string Escaped markup.
	 */
	private static function card( $card ): string {
		if ( ! is_array( $card ) || '' === (string) ( $card['url'] ?? '' ) ) {
			return '';
		}

		$out  = '<section class="wpcpm-hc__card" aria-labelledby="wpcpm-hc-card-title">';
		$out .= '<h3 class="wpcpm-hc__card-title" id="wpcpm-hc-card-title">' . self::icon( 'calendar' ) . esc_html( (string) $card['title'] ) . '</h3>';
		$out .= '<p class="wpcpm-hc__card-text">' . esc_html( (string) $card['text'] ) . '</p>';
		$out .= '<a class="wpcpm-hc__card-link" href="' . esc_url( (string) $card['url'] ) . '">' . esc_html( (string) $card['link'] ) . self::icon( 'arrow' ) . '</a>';

		return $out . '</section>';
	}

	/**
	 * The search box, searched as the account types (`WPCPM_Help_Center_Routes::search()`), with Clear the search
	 * while it holds words.
	 *
	 * @return string Escaped markup.
	 */
	private static function search(): string {
		$label = __( 'Search the guides', 'wpcredits-program-manager' );
		$out   = '<div class="wpcpm-hc__search" role="search">';
		$out  .= '<label class="screen-reader-text" for="wpcpm-hc-search">' . esc_html( $label ) . '</label>';
		$out  .= self::icon( 'search', 'wpcpm-hc__svg wpcpm-hc__search-icon' );
		$out  .= '<input type="search" class="wpcpm-hc__input" id="wpcpm-hc-search" placeholder="' . esc_attr( $label ) . '" autocomplete="off" maxlength="' . (int) WPCPM_Help_Center_Routes::MAX_CHARS . '" data-wp-bind--value="state.query" data-wp-on--input="actions.search">';
		$out  .= '<button type="button" class="wpcpm-hc__icon wpcpm-hc__clear" aria-label="' . esc_attr__( 'Clear the search', 'wpcredits-program-manager' ) . '" hidden data-wp-bind--hidden="!state.query" data-wp-on--click="actions.clear">' . self::icon( 'close' ) . '</button>';

		return $out . '</div>';
	}

	/**
	 * A search's results, in place of the lists while a search shows: the count, or what went wrong, announced as
	 * it arrives; the sections found, each with its guide and its snippet; then the ask row.
	 *
	 * @param array $holds What the panel holds.
	 * @return string Escaped markup.
	 */
	private static function results( array $holds ): string {
		$out  = '<div class="wpcpm-hc__results" hidden data-wp-bind--hidden="!state.searched"><div role="status" aria-live="polite">';
		$out .= '<h3 class="wpcpm-hc__eyebrow" data-wp-bind--hidden="!state.hasResults" data-wp-text="state.resultsLine"></h3>';
		$out .= '<p class="wpcpm-hc__message" data-wp-bind--hidden="!state.message" data-wp-text="state.message"></p></div>';
		$out .= '<ul class="wpcpm-hc__list" data-wp-bind--hidden="!state.hasResults">';
		$out .= '<template data-wp-each--result="state.results" data-wp-each-key="context.result.key"><li>';
		$out .= '<a class="wpcpm-hc__result" data-wp-bind--href="context.result.url"><span class="wpcpm-hc__result-title" data-wp-text="context.result.heading"></span><span class="wpcpm-hc__result-guide" data-wp-text="context.result.guide"></span><span class="wpcpm-hc__snippet" data-wp-watch="callbacks.snippet"></span></a>';
		$out .= '</li></template></ul>';

		$open = '';

		if ( ! empty( $holds['ai_mentor'] ) ) {
			$open = ' data-wp-on--click="actions.askAbout"';
		} elseif ( ! empty( $holds['ask'] ) ) {
			$open = ' data-wpcpm-handbook-open' . ( '' !== (string) $holds['guide'] ? ' data-wpcpm-handbook-for="' . esc_attr( (string) $holds['guide'] ) . '"' : '' ) . ' data-wp-on--click="actions.askProgram"';
		}

		if ( '' !== $open ) {
			$out .= '<button type="button" class="wpcpm-hc__ask" hidden data-wp-bind--hidden="!state.askLine"' . $open . '>' . self::icon( 'chat' ) . '<span data-wp-text="state.askLine"></span>' . self::icon( 'chevron-right', 'wpcpm-hc__end' ) . '</button>';
		}

		return $out . '</div>';
	}

	/**
	 * One group of links under its eyebrow, or nothing while it has none.
	 *
	 * @param string $key   `recommended` or `resources`.
	 * @param string $title The eyebrow.
	 * @param array  $links Each `label`, `url` and, for resources, `external`.
	 * @return string Escaped markup.
	 */
	private static function group( string $key, string $title, array $links ): string {
		$items = '';

		foreach ( $links as $link ) {
			$url   = (string) ( $link['url'] ?? '' );
			$label = (string) ( $link['label'] ?? '' );

			if ( '' === $url || '' === $label ) {
				continue;
			}

			$external = ! empty( $link['external'] );
			$items   .= '<li><a class="wpcpm-hc__link" href="' . esc_url( $url ) . '"' . ( $external ? ' rel="noopener" target="_blank"' : '' ) . '>';
			$items   .= '<span class="wpcpm-hc__link-text">' . esc_html( $label ) . '</span>';
			$items   .= $external ? '<span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'wpcredits-program-manager' ) . '</span>' . self::icon( 'external', 'wpcpm-hc__end' ) : self::icon( 'chevron-right', 'wpcpm-hc__end' );
			$items   .= '</a></li>';
		}

		if ( '' === $items ) {
			return '';
		}

		$id = 'wpcpm-hc-' . $key;

		return '<section class="wpcpm-hc__group" aria-labelledby="' . esc_attr( $id ) . '"><h3 class="wpcpm-hc__eyebrow" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h3><ul class="wpcpm-hc__list">' . $items . '</ul></section>';
	}

	/**
	 * The AI Mentor view. It holds the AI Mentor card once the panel has fetched it.
	 *
	 * @param array $holds What the panel holds.
	 * @return string Escaped markup.
	 */
	private static function mentor_view( array $holds ): string {
		if ( empty( $holds['ai_mentor'] ) ) {
			return '';
		}

		$out  = '<div class="wpcpm-hc__mentor" hidden data-wp-bind--hidden="!state.inMentor">';
		$out .= '<p class="wpcpm-hc__message" data-wp-bind--hidden="!state.mentorLoading">' . esc_html__( 'Opening the AI Mentor...', 'wpcredits-program-manager' ) . '</p>';
		$out .= '<p class="wpcpm-hc__message" role="alert" data-wp-bind--hidden="!state.mentorFailed">' . esc_html__( 'The AI Mentor did not open. Try again in a moment.', 'wpcredits-program-manager' ) . '</p>';
		// No directive here: the card is the AI Mentor's own script's, added and started when the view opens.
		$out .= '<div class="wpcpm-hc__mentor-card" id="wpcpm-hc-mentor"></div>';

		return $out . '</div>';
	}

	/**
	 * The footer: one primary button, Ask the AI Mentor for an account that may use it, Ask about the program
	 * (Need help?) for an account that may ask it, none otherwise.
	 *
	 * @param array $holds What the panel holds.
	 * @return string Escaped markup.
	 */
	private static function foot( array $holds ): string {
		if ( ! empty( $holds['ai_mentor'] ) ) {
			return '<div class="wpcpm-hc__foot" data-wp-bind--hidden="state.inMentor"><button type="button" class="wpcpm-hc__primary" data-wp-on--click="actions.openMentor">' . self::icon( 'chat' ) . esc_html__( 'Ask the AI Mentor', 'wpcredits-program-manager' ) . '</button></div>';
		}

		if ( ! empty( $holds['ask'] ) ) {
			$for = '' !== (string) $holds['guide'] ? ' data-wpcpm-handbook-for="' . esc_attr( (string) $holds['guide'] ) . '"' : '';

			return '<div class="wpcpm-hc__foot" data-wp-bind--hidden="state.inMentor"><button type="button" class="wpcpm-hc__primary" data-wpcpm-handbook-open' . $for . '>' . self::icon( 'chat' ) . esc_html__( 'Ask about the program', 'wpcredits-program-manager' ) . '</button></div>';
		}

		return '';
	}

	/**
	 * An icon, hidden from screen readers: the controls are named by their labels.
	 *
	 * @param string $name    The icon.
	 * @param string $classes Its class.
	 * @return string
	 */
	public static function icon( string $name, string $classes = 'wpcpm-hc__svg' ): string {
		$paths = array(
			'question'      => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"', '<path d="M8.8 9a3.2 3.2 0 1 1 4.5 2.9c-.8.36-1.3 1.1-1.3 1.95V15"/><circle cx="12" cy="18.6" r=".6" fill="currentColor"/>' ),
			'chevron'       => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"', '<path d="m7 10 5 5 5-5"/>' ),
			'chevron-right' => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"', '<path d="m10 7 5 5-5 5"/>' ),
			'external'      => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"', '<path d="M14 5h5v5M19 5l-8 8M17 14v5H5V7h5"/>' ),
			'more'          => array( '0 0 24 24', 'fill="currentColor"', '<circle cx="12" cy="5.5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="18.5" r="1.6"/>' ),
			'close'         => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"', '<path d="M6 6l12 12M18 6 6 18"/>' ),
			'back'          => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"', '<path d="M19 12H5M11 6l-6 6 6 6"/>' ),
			'calendar'      => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"', '<rect x="3.75" y="5.25" width="16.5" height="14.25" rx="2"/><path d="M3.75 9.75h16.5M8.25 3.75v3M15.75 3.75v3"/>' ),
			'arrow'         => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"', '<path d="M5 12h14M13 6l6 6-6 6"/>' ),
			'search'        => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"', '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/>' ),
			'chat'          => array( '0 0 24 24', 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"', '<path d="M4.5 5.5h15v10h-8l-4.5 3.5v-3.5h-2.5z"/>' ),
		);

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		list( $box, $paint, $shapes ) = $paths[ $name ];

		return '<svg class="' . esc_attr( $classes ) . '" viewBox="' . $box . '" ' . $paint . ' aria-hidden="true" focusable="false">' . $shapes . '</svg>';
	}
}
