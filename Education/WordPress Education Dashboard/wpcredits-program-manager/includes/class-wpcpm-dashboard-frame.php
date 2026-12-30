<?php
/**
 * The dashboards' frame: the top bar, the menu down the side a reader starts from, and the main area.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One frame for the five dashboards (the version 3 concepts of 10 November 2026, the owner's "full width
 * with a left sidebar, or right depending on the local language").
 *
 * The frame is three parts. The top bar holds the site's name, the homepage and the viewer's photo with
 * Log out behind it; it is printed only when the theme says it draws the dashboard pages as a bare canvas
 * (`current_theme_supports( 'wpcpm-dashboard-frame' )`), since the theme's own header would otherwise sit
 * above it saying the same things. The menu opens with the Ask box, the Handbook Assistant's question
 * field in place of a Need help? link, then holds what the viewer is looking at, a link for each view or
 * screen with a thin-line icon and, beside what waits, a count in words, then the help for the role, and
 * Collapse menu at its foot. The main area is as wide as the window.
 *
 * Every rule the stylesheet writes is in start and end, never left and right, so the menu sits on the left
 * in a left-to-right language and on the right in Arabic, Hebrew, Persian or Urdu with no second
 * stylesheet. Above 1,100px the menu is 256px wide and can fold to its icons; from 783px to 1,100px it
 * shows its icons alone; at 782px and below, wp-admin's own breakpoint, it is a drawer behind a Menu
 * button. The script (`assets/js/dashboard-frame.js`) opens and closes the drawer, holds focus inside it
 * while it is open, and remembers a folded menu in the browser; without it the menu is a plain list of
 * links above the page on a phone.
 *
 * A page calls `open()` with its menu, prints its main area, then calls `close()`.
 */
final class WPCPM_Dashboard_Frame {

	/** The stylesheet's handle. */
	const STYLE = 'wpcpm-dashboard-frame';

	/** The script's handle. */
	const SCRIPT = 'wpcpm-dashboard-frame';

	/** What the theme declares when it draws the dashboard pages as a bare canvas for the frame. */
	const THEME_SUPPORT = 'wpcpm-dashboard-frame';

	/** What a theme declares when it draws the site's own header on the dashboards too, above the frame. */
	const SITE_HEADER = 'wpcpm-site-header';

	/** The menu's id, which the Menu button controls. */
	const MENU_ID = 'wpcpm-frame-menu';

	/**
	 * Register (but do not enqueue) the stylesheet and the script.
	 */
	public static function register_assets() {
		WPCPM_UI::register_assets();

		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, WPCPM_PLUGIN_URL . 'assets/css/dashboard-frame.css', array( WPCPM_UI::STYLE ), WPCPM_VERSION );
		}

		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			wp_register_script( self::SCRIPT, WPCPM_PLUGIN_URL . 'assets/js/dashboard-frame.js', array(), WPCPM_VERSION, true );
		}
	}

	/**
	 * Whether the theme draws this dashboard's page as a bare canvas, so the frame prints its own top bar
	 * and the page prints its one H1: the theme names the dashboards it does this for,
	 * `add_theme_support( 'wpcpm-dashboard-frame', array( 'administrator' ) )`.
	 *
	 * @param string $page The dashboard's key, as `open()` takes it: `administrator` and so on.
	 * @return bool
	 */
	public static function owns_page( $page ) {
		$support = get_theme_support( self::THEME_SUPPORT );

		if ( ! $support ) {
			return false;
		}

		$pages = is_array( $support ) && isset( $support[0] ) ? (array) $support[0] : array();

		return in_array( (string) $page, $pages, true );
	}

	/**
	 * Whether the frame prints the site's name, Homepage, the language and the account itself: only on a page the theme
	 * leaves to it, and not where the theme draws the site's own header above the frame, whose menu is the same for
	 * everyone on every page.
	 *
	 * @param string $page The dashboard's key, as `open()` takes it.
	 * @return bool
	 */
	private static function draws_site( $page ) {
		return self::owns_page( $page ) && ! get_theme_support( self::SITE_HEADER );
	}

	/**
	 * The frame's opening: the top bar, the menu and the main area's opening tag.
	 *
	 * @param array $args {
	 *     The menu.
	 *
	 *     @type string $page    The page's key, after `--` in the frame's class: `administrator` and so on.
	 *     @type string $label   The menu's name for a screen reader, the dashboard's full name.
	 *     @type array  $context What the viewer is looking at, first in the menu: `label`, the small heading,
	 *                           `title`, the words, and optionally `sub`, a line under them. Only for what
	 *                           the page's own head does not already say, such as whose record a page is
	 *                           when one person may hold several: the Administrator Dashboard passes none
	 *                           (1.123.70), since it named the page a second time under the page's H1.
	 *     @type array  $groups  Each `heading` ('' for none) and `items`, built by `item()` and `section()`.
	 *     @type array  $help    The help items, under the heading Help.
	 *     @type string $audience `student`, `mentor`, `institution`, `sponsor` or `administrator`: whose
	 *                           dashboard this is, which the Ask box sends along so the question is answered
	 *                           first from that dashboard's guide. Empty for none.
	 * }
	 */
	public static function open( array $args ) {
		$args = array_merge(
			array(
				'page'     => '',
				'label'    => '',
				'context'  => array(),
				'groups'   => array(),
				'help'     => array(),
				'audience' => '',
			),
			$args
		);

		self::register_assets();
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		// While the surface drawing is on, the frame's root carries the switch's class (design 3.5), so the frame's
		// own buttons and tags take the parts' look with the page's.
		printf(
			'<div class="wpcpm-frame wpcpm-frame--%1$s%2$s" data-wpcpm-frame>',
			esc_attr( sanitize_key( (string) $args['page'] ) ),
			esc_attr( WPCPM_UI::root_class() )
		);

		// A folded menu is put back before the first paint, so it never opens and then folds.
		echo '<script>try{if(window.localStorage.getItem("wpcpm-frame-folded")==="1"){document.currentScript.parentNode.setAttribute("data-folded","")}}catch(e){}</script>';

		self::bar( (string) $args['label'], (string) $args['page'] );

		echo '<div class="wpcpm-frame__body">';

		self::menu( $args );

		echo '<div class="wpcpm-frame__main">';
	}

	/**
	 * The main area's closing tag, the body's and the frame's.
	 */
	public static function close() {
		echo '</div></div></div>';
	}

	/**
	 * A page with nothing to show for this reader: the page's notice under the frame's own top bar, so the site's
	 * name, Homepage and Log out are there as on every other page. There is no menu, so nothing names one. While
	 * the theme draws its own header on the page, the notice alone, as it is handed in.
	 *
	 * @param string $page   The dashboard's key, as `open()` takes it.
	 * @param string $title  The dashboard's full name, the page's one H1.
	 * @param string $notice The notice's markup, escaped by the caller.
	 * @return string
	 */
	public static function notice( string $page, string $title, string $notice ): string {
		if ( ! self::owns_page( $page ) ) {
			return $notice;
		}

		self::register_assets();
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );

		ob_start();

		printf(
			'<div class="wpcpm-frame wpcpm-frame--%1$s wpcpm-frame--bare%2$s" data-wpcpm-frame>',
			esc_attr( sanitize_key( $page ) ),
			esc_attr( WPCPM_UI::root_class() )
		);

		if ( self::draws_site( $page ) ) {
			echo '<div class="wpcpm-frame__bar">';
			self::site();
			echo '</div>';
		}

		printf(
			'<div class="wpcpm-frame__body"><div class="wpcpm-frame__main"><header class="wpcpm-head"><div class="wpcpm-head__copy"><h1 class="wpcpm-head__title">%1$s</h1></div></header>%2$s</div></div></div>',
			esc_html( $title ),
			$notice // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		);

		return (string) ob_get_clean();
	}

	/**
	 * One menu item.
	 *
	 * @param string $label    The words.
	 * @param string $url      Where it goes.
	 * @param string $icon     A key of `WPCPM_Icons`.
	 * @param array  $extra    Optional `current` (bool), `badge` (words beside the label), `tone` (`red`,
	 *                         `amber` or `blue`, '' for a plain count) and `external` (bool, an item that
	 *                         leaves the dashboard for wp-admin).
	 * @return array
	 */
	public static function item( $label, $url, $icon, array $extra = array() ) {
		return array_merge(
			array(
				'label'    => (string) $label,
				'url'      => (string) $url,
				'icon'     => (string) $icon,
				'current'  => false,
				'badge'    => '',
				'tone'     => '',
				'external' => false,
			),
			$extra
		);
	}

	/**
	 * The menu's two lines about Slack: the reader's channel, and directly under it how to join. The channel alone
	 * opens a sign-in page for somebody who has no Slack account yet, and nothing there says how to get one. The
	 * words name the WordPress Slack, since many people have a Slack account from work, which does not open it. A
	 * dashboard with no channel to offer gets neither line.
	 *
	 * @param string $label   The channel's words, as the dashboard says them.
	 * @param string $channel The channel's address, from `WPCPM_Handbook_Assistant::guides()`.
	 * @return array[] Menu items, none to two.
	 */
	public static function slack_items( $label, $channel ) {
		if ( '' === (string) $label || '' === (string) $channel ) {
			return array();
		}

		$items = array( self::item( $label, $channel, 'slack' ) );

		if ( class_exists( 'WPCPM_Help_Center_Content' ) ) {
			$join    = WPCPM_Help_Center_Content::join_slack();
			$items[] = self::item( $join['label'], $join['url'], 'book' );
		}

		return $items;
	}

	/**
	 * A section of the menu: a row that opens and closes the rows under it, for a menu with several pages about one
	 * thing (the owner, 30 December 2026: "organized into collapsible sections related to modules"). It stands among a
	 * group's `items`, as an item does. The section of the page the reader is on is drawn open; the browser remembers
	 * the others the reader opens.
	 *
	 * @param string $key   The section's name in the browser's memory, which stays when its label changes.
	 * @param string $label The words.
	 * @param string $icon  A key of `WPCPM_Icons`.
	 * @param array  $items The items, as `item()` builds them. With none the section is not drawn.
	 * @return array
	 */
	public static function section( $key, $label, $icon, array $items ) {
		return array(
			'section' => sanitize_key( (string) $key ),
			'label'   => (string) $label,
			'icon'    => (string) $icon,
			'items'   => $items,
		);
	}

	/**
	 * The top bar, when the theme leaves the page to the frame and draws no header of the site's there.
	 *
	 * @param string $label The dashboard's full name.
	 * @param string $page  The dashboard's key.
	 */
	private static function bar( $label, $page ) {
		if ( ! self::draws_site( $page ) ) {
			// The theme's header carries the site's name and its own menu; the Menu button still opens the
			// dashboard's menu on a phone.
			echo '<div class="wpcpm-frame__bar wpcpm-frame__bar--slim">';
			self::menu_button( $label, self::owns_page( $page ) );
			echo '</div>';

			return;
		}

		echo '<div class="wpcpm-frame__bar">';
		self::menu_button( $label );
		self::site();
		echo '</div>';
	}

	/**
	 * What the top bar holds on every page: the site's name, Homepage, the reader's language and the account menu.
	 */
	private static function site() {
		// The site's name is the same in every language: its two words went to translators one by one, and came
		// back as "Opleiding Folder" (28 December 2026).
		printf( '<a class="wpcpm-frame__brand" href="%1$s"><b>Education</b> Directory</a>', esc_url( home_url( '/' ) ) );
		echo '<div class="wpcpm-frame__nav">';
		printf( '<a class="wpcpm-frame__home" href="%1$s">%2$s</a>', esc_url( home_url( '/' ) ), esc_html__( 'Homepage', 'wpcredits-program-manager' ) );

		// The reader's own language, in the same place as in the theme's header on every other page. It prints nothing
		// to an Administrator, nor while the plugin has no translation.
		if ( class_exists( 'WPCPM_Language' ) ) {
			WPCPM_Language::picker( null, 'wpcpm-language--menu' );
		}

		self::account();
		echo '</div>';
	}

	/**
	 * The Menu button, shown on a phone, which opens the menu as a drawer.
	 *
	 * @param string $label The dashboard's full name, for a screen reader.
	 * @param bool   $shown Whether everybody sees that name beside Menu: under the site's header, which has a menu
	 *                      button of its own on a phone, it says which menu this one opens.
	 */
	private static function menu_button( $label, $shown = false ) {
		printf(
			'<button class="wpcpm-frame__menu-button" type="button" aria-controls="%1$s" aria-expanded="false">%2$s<span>%3$s</span><span class="%5$s"> %4$s</span></button>',
			esc_attr( self::MENU_ID ),
			WPCPM_Icons::svg( 'menu', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_html__( 'Menu', 'wpcredits-program-manager' ),
			esc_html( $label ),
			$shown ? 'wpcpm-frame__menu-of' : 'screen-reader-text'
		);
	}

	/**
	 * The Ask box: the Handbook Assistant's question, asked from any dashboard, answered on its page.
	 * Nothing when the assistant is off or the viewer may not ask it.
	 *
	 * @param string $audience Whose dashboard this is; sent along as `wpcpm_ask_for` when it is one of the five.
	 */
	private static function ask( $audience = '' ) {
		foreach ( array( 'is_available', 'user_can_ask', 'page_url' ) as $method ) {
			if ( ! class_exists( 'WPCPM_Handbook_Assistant' ) || ! method_exists( 'WPCPM_Handbook_Assistant', $method ) ) {
				return;
			}
		}

		if ( ! WPCPM_Handbook_Assistant::is_available() || ! WPCPM_Handbook_Assistant::user_can_ask() ) {
			return;
		}

		$url = (string) WPCPM_Handbook_Assistant::page_url();

		if ( '' === $url ) {
			return;
		}

		// A form sent by GET replaces its address's query, so the page's own arguments (`?page_id=42` on a
		// site with plain addresses) travel as hidden fields.
		$carried = '';
		$query   = (string) wp_parse_url( $url, PHP_URL_QUERY );

		if ( '' !== $query ) {
			$args = array();

			wp_parse_str( $query, $args );

			foreach ( $args as $name => $value ) {
				if ( is_scalar( $value ) && WPCPM_Handbook_Assistant::ARG !== $name ) {
					$carried .= sprintf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( (string) $name ), esc_attr( (string) $value ) );
				}
			}
		}

		// Which dashboard's guide the question belongs to, so the page answers from it first. Only one of the
		// five names a guide; anything else is left off rather than passed on.
		if ( in_array( $audience, array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' ), true ) ) {
			$carried .= sprintf( '<input type="hidden" name="wpcpm_ask_for" value="%s">', esc_attr( $audience ) );
		}

		// Since 1.123.110 the Need help? page answers only a question that carries its nonce, so a link made
		// anywhere else cannot spend the reader's questions; this box is the site's own and carries one.
		if ( is_callable( array( 'WPCPM_Handbook_Assistant', 'nonce_field' ) ) ) {
			$carried .= WPCPM_Handbook_Assistant::nonce_field();
		}

		printf(
			'<form class="wpcpm-frame__ask" role="search" method="get" action="%1$s"><label class="screen-reader-text" for="wpcpm-frame-ask">%2$s</label>%3$s<input id="wpcpm-frame-ask" type="search" name="%4$s" maxlength="%5$d" placeholder="%2$s" autocomplete="off">%7$s<button class="screen-reader-text" type="submit">%6$s</button></form>',
			esc_url( $url ),
			esc_attr__( 'Ask about the program', 'wpcredits-program-manager' ),
			WPCPM_Icons::svg( 'search', 18 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_attr( WPCPM_Handbook_Assistant::ARG ),
			(int) WPCPM_Handbook_Assistant::MAX_LENGTH,
			esc_html__( 'Ask', 'wpcredits-program-manager' ),
			$carried // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Hidden fields, each value escaped above.
		);

		printf(
			'<a class="wpcpm-frame__item wpcpm-frame__ask-link" href="%1$s">%2$s<span class="wpcpm-frame__label">%3$s</span></a>',
			esc_url( $url ),
			WPCPM_Icons::svg( 'search', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_html__( 'Ask about the program', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The viewer's photo and first name, with Log out behind them.
	 */
	private static function account() {
		$user = wp_get_current_user();

		if ( ! $user || ! $user->exists() ) {
			return;
		}

		$first = trim( (string) get_user_meta( $user->ID, 'first_name', true ) );

		if ( '' === $first ) {
			$parts = preg_split( '/\s+/', trim( (string) $user->display_name ) );
			$first = is_array( $parts ) && isset( $parts[0] ) ? (string) $parts[0] : '';
		}

		printf(
			'<details class="wpcpm-frame__account"><summary>%1$s<span class="wpcpm-frame__account-name">%2$s</span>%3$s<span class="screen-reader-text"> %4$s</span></summary><div class="wpcpm-frame__account-menu"><a href="%5$s">%6$s</a></div></details>',
			get_avatar( $user->ID, 28, '', '', array( 'class' => 'wpcpm-frame__avatar' ) ),
			esc_html( $first ),
			WPCPM_Icons::svg( 'chevron-down', 16 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_html__( 'Your account', 'wpcredits-program-manager' ),
			esc_url( wp_logout_url( home_url( '/' ) ) ),
			esc_html__( 'Log out', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The menu.
	 *
	 * @param array $args What `open()` was given.
	 */
	private static function menu( array $args ) {
		printf( '<nav class="wpcpm-frame__menu" id="%1$s" aria-label="%2$s"><div class="wpcpm-frame__menu-in">', esc_attr( self::MENU_ID ), esc_attr( (string) $args['label'] ) );

		printf(
			'<button class="wpcpm-frame__close" type="button">%1$s<span>%2$s</span></button>',
			WPCPM_Icons::svg( 'close', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_html__( 'Close menu', 'wpcredits-program-manager' )
		);

		$context = is_array( $args['context'] ) ? $args['context'] : array();

		if ( ! empty( $context['title'] ) ) {
			printf(
				'<div class="wpcpm-frame__context"><span class="wpcpm-frame__heading">%1$s</span><span class="wpcpm-frame__context-title">%2$s</span>%3$s</div>',
				esc_html( isset( $context['label'] ) ? (string) $context['label'] : '' ),
				esc_html( (string) $context['title'] ),
				! empty( $context['sub'] ) ? '<span class="wpcpm-frame__context-sub">' . esc_html( (string) $context['sub'] ) . '</span>' : ''
			);
		}

		$n = 0;

		foreach ( (array) $args['groups'] as $group ) {
			self::menu_list( isset( $group['heading'] ) ? (string) $group['heading'] : '', isset( $group['items'] ) ? (array) $group['items'] : array(), 'wpcpm-frame-menu-' . ( ++$n ) );
		}

		// The Ask box opens the Help group, down the menu (the owner, 10 November 2026: "Move search to the
		// sidebar", then "the search should go down the sidebar"): in the drawer on a phone, one icon in the
		// strip on a tablet. It is what replaces Need help?, so it stands with the help.
		ob_start();
		self::ask( (string) $args['audience'] );
		$ask = (string) ob_get_clean();

		if ( ! empty( $args['help'] ) || '' !== $ask ) {
			self::menu_list( __( 'Help', 'wpcredits-program-manager' ), (array) $args['help'], 'wpcpm-frame-menu-help', 'wpcpm-frame__list--help', $ask );
		}

		printf(
			'<div class="wpcpm-frame__foot"><button class="wpcpm-frame__item wpcpm-frame__fold" type="button" aria-pressed="false" data-expand="%3$s">%1$s<span class="wpcpm-frame__label">%2$s</span></button></div>',
			WPCPM_Icons::svg( 'collapse', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed icon from WPCPM_Icons.
			esc_html__( 'Collapse menu', 'wpcredits-program-manager' ),
			esc_attr__( 'Expand menu', 'wpcredits-program-manager' )
		);

		// The sections the reader left open are opened before the first paint, so the menu does not move after it.
		if ( self::has_section( (array) $args['groups'] ) ) {
			echo '<script>try{var o=(window.localStorage.getItem("wpcpm-frame-sections")||"").split(",");document.currentScript.parentNode.querySelectorAll("details[data-section]").forEach(function(d){if(o.indexOf(d.getAttribute("data-section"))>-1){d.open=true}})}catch(e){}</script>';
		}

		echo '</div></nav>';
	}

	/**
	 * Whether a menu has a section to open.
	 *
	 * @param array $groups The menu's groups.
	 * @return bool
	 */
	private static function has_section( array $groups ): bool {
		foreach ( $groups as $group ) {
			foreach ( isset( $group['items'] ) ? (array) $group['items'] : array() as $item ) {
				if ( ! empty( $item['section'] ) && ! empty( $item['items'] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * One list of the menu, under its heading.
	 *
	 * @param string $heading The small heading, or '' for none.
	 * @param array  $items   The items, as `item()` builds them.
	 * @param string $id      The heading's id, which names the list.
	 * @param string $list_class A class the list adds, or ''.
	 * @param string $before     Markup printed under the heading, before the list (the Ask box), or ''.
	 */
	private static function menu_list( $heading, array $items, $id, $list_class = '', $before = '' ) {
		if ( empty( $items ) && '' === $before ) {
			return;
		}

		printf( '<div class="%s">', esc_attr( 'wpcpm-frame__list--help' === $list_class ? 'wpcpm-frame__group wpcpm-frame__group--help' : 'wpcpm-frame__group' ) );

		if ( '' !== $heading ) {
			printf( '<span class="wpcpm-frame__heading" id="%1$s">%2$s</span>', esc_attr( $id ), esc_html( $heading ) );
		}

		echo $before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The Ask box's own markup, escaped where it was built.

		if ( '' !== $heading ) {
			printf( '<ul class="%1$s" aria-labelledby="%2$s">', esc_attr( trim( 'wpcpm-frame__list ' . $list_class ) ), esc_attr( $id ) );
		} else {
			printf( '<ul class="%s">', esc_attr( trim( 'wpcpm-frame__list ' . $list_class ) ) );
		}

		foreach ( $items as $item ) {
			echo empty( $item['section'] ) ? self::link_row( (array) $item ) : self::section_row( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A row's markup, escaped where it is built.
		}

		echo '</ul></div>';
	}

	/**
	 * One link of the menu.
	 *
	 * @param array $item The item, as `item()` builds it.
	 * @return string The list item, escaped; '' for an item without a label or an address.
	 */
	private static function link_row( array $item ): string {
		$item = array_merge( self::item( '', '', '' ), $item );

		if ( '' === $item['label'] || '' === $item['url'] ) {
			return '';
		}

		return sprintf(
			'<li><a class="wpcpm-frame__item%1$s" href="%2$s"%3$s>%4$s<span class="wpcpm-frame__label">%5$s%6$s</span>%7$s%8$s</a></li>',
			$item['current'] ? ' is-current' : '',
			esc_url( (string) $item['url'] ),
			$item['current'] ? ' aria-current="page"' : '',
			WPCPM_Icons::svg( (string) $item['icon'], 20 ),
			esc_html( (string) $item['label'] ),
			// The count is part of the link's name, so a screen reader hears "Overview, 2 pending".
			'' !== (string) $item['badge'] ? '<span class="screen-reader-text">, ' . esc_html( (string) $item['badge'] ) . '</span>' : '',
			self::badge( (string) $item['badge'], (string) $item['tone'] ),
			$item['external'] ? WPCPM_Icons::svg( 'external', 16 ) . '<span class="screen-reader-text"> ' . esc_html__( '(in wp-admin)', 'wpcredits-program-manager' ) . '</span>' : ''
		);
	}

	/**
	 * One section of the menu: its row, which opens and closes it, and its links. While it is closed, the row carries
	 * the count of what waits inside it, so a closed section never hides one.
	 *
	 * @param array $section The section, as `section()` builds it.
	 * @return string The list item, escaped; '' for a section with nothing in it.
	 */
	private static function section_row( array $section ): string {
		$rows    = '';
		$count   = 0;
		$tone    = '';
		$current = false;

		foreach ( $section['items'] as $item ) {
			$rows   .= self::link_row( (array) $item );
			$current = $current || ! empty( $item['current'] );

			if ( ! empty( $item['badge'] ) ) {
				$count += (int) preg_replace( '/\D/', '', (string) $item['badge'] );
				$tone   = '' === $tone || 'red' === $item['tone'] ? (string) $item['tone'] : $tone;
			}
		}

		if ( '' === $rows ) {
			return '';
		}

		$badge = $count > 0 ? number_format_i18n( $count ) : '';

		return sprintf(
			'<li><details class="wpcpm-frame__section%1$s" data-section="%2$s"%3$s><summary class="wpcpm-frame__item wpcpm-frame__section-head">%4$s<span class="wpcpm-frame__label">%5$s%6$s</span>%7$s%8$s</summary><ul class="wpcpm-frame__list" aria-label="%9$s">%10$s</ul></details></li>',
			$current ? ' has-current' : '',
			esc_attr( (string) $section['section'] ),
			$current ? ' open' : '',
			WPCPM_Icons::svg( (string) $section['icon'], 20 ),
			esc_html( (string) $section['label'] ),
			// What the open section's links say themselves: the count, and that the reader is on one of them.
			( '' !== $badge ? '<span class="screen-reader-text wpcpm-frame__section-count">, ' . esc_html( $badge ) . '</span>' : '' )
				. ( $current ? '<span class="screen-reader-text wpcpm-frame__section-here">, ' . esc_html__( 'with the page you are on', 'wpcredits-program-manager' ) . '</span>' : '' ),
			self::badge( $badge, $tone ),
			WPCPM_Icons::svg( 'chevron-down', 16 ),
			esc_attr( (string) $section['label'] ),
			$rows
		);
	}

	/**
	 * The count at the end of a row, for the eye alone: the row's name says it too.
	 *
	 * @param string $words The words, or '' for none.
	 * @param string $tone  `red`, `amber` or `blue`, or '' for a plain count.
	 * @return string Markup, escaped, or ''.
	 */
	private static function badge( string $words, string $tone ): string {
		if ( '' === $words ) {
			return '';
		}

		return sprintf(
			'<span aria-hidden="true" class="wpcpm-frame__badge%1$s">%2$s</span>',
			in_array( $tone, array( 'red', 'amber', 'blue' ), true ) ? ' wpcpm-frame__badge--' . esc_attr( $tone ) : '',
			esc_html( $words )
		);
	}
}
