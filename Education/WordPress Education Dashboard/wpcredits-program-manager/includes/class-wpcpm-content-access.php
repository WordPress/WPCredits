<?php
/**
 * Per-post access levels.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gates content by program level.
 *
 * Every post carries an access level in `_wpcpm_access_level`; absent meta means
 * public. A user reaches a level only when they hold that level's marker cap, so
 * a Mentor sees public plus Mentor-level content and nothing belonging to
 * Students, Institutions or Administrators.
 *
 * Gating is applied in four places on purpose. The query filter hides restricted
 * posts from listings, feeds and search, the template guard stops direct URL access,
 * the content filter covers anything that renders a post outside a gated query
 * (related-post widgets, hand-rolled `WP_Query` with `suppress_filters`, the feed
 * body and excerpt hooks), and the REST filter covers the same ground for headless
 * and block-editor reads.
 */
class WPCPM_Content_Access {

	const META_KEY = '_wpcpm_access_level';
	const NONCE    = 'wpcpm_access_level';

	/**
	 * A query var the plugin sets on a WP_Query of its own that must not be gated: the Sponsor
	 * Dashboard's Posts card lists a sponsor's posts to a member who does not hold the level they
	 * sit at. Not a registered public query var, so nothing in a URL can set it on the main query;
	 * only code building a WP_Query can.
	 */
	const QUERY_UNGATED = 'wpcpm_ungated';

	/**
	 * The level sponsor posts default to: readable by students and mentors alike (Sponsors
	 * module, Phase S3). The only level whose grant is either of two marker capabilities.
	 */
	const LEVEL_STUDENTS_MENTORS = 'students_mentors';

	/**
	 * The post `guard_singular()` refused to the signed-in reader on this request, or 0: while it is
	 * set, the browser tab says what the page says (`refused_document_title()`).
	 *
	 * @var int
	 */
	private static $refused = 0;

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_editor_assets' ) );

		add_action( 'pre_get_posts', array( __CLASS__, 'filter_queries' ) );
		add_action( 'template_redirect', array( __CLASS__, 'guard_singular' ) );
		add_filter( 'login_message', array( __CLASS__, 'login_reason' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 5 );
		add_filter( 'the_excerpt', array( __CLASS__, 'filter_excerpt' ), 5 );

		// Feeds render through their own hooks. `the_content_feed` runs `the_content` first,
		// but `the_excerpt_rss` reads `get_the_excerpt()` and never passes `the_excerpt`, so
		// without these a gated post that reached a feed would carry its excerpt out.
		add_filter( 'the_content_feed', array( __CLASS__, 'filter_content' ), 5 );
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'filter_excerpt' ), 5 );

		add_filter( 'oembed_response_data', array( __CLASS__, 'filter_oembed' ), 10, 2 );

		foreach ( self::post_types() as $post_type ) {
			add_filter( "rest_prepare_{$post_type}", array( __CLASS__, 'filter_rest' ), 10, 3 );
		}
	}

	/**
	 * The selectable access levels, keyed by stored value.
	 *
	 * @return array<string, array{label: string, cap: string|string[]}> `cap` is one capability, or
	 *                                                                any one of a list.
	 */
	public static function levels() {
		$levels = array(
			'public' => array(
				// Short label; "everyone" is spelled out in the description under the
				// control instead. This is for tidiness, not width - "Administrators
				// only" is the longest option either way, and the control is kept
				// inside the sidebar by assets/css/editor.css.
				'label' => __( 'Public', 'wpcredits-program-manager' ),
				'cap'   => '',
			),
		);

		foreach ( WPCPM_Roles::custom_roles() as $slug => $role ) {
			$levels[ $slug ] = array(
				/* translators: %s: role display name, e.g. Mentor. */
				'label' => sprintf( __( '%s level', 'wpcredits-program-manager' ), $role['label'] ),
				'cap'   => $role['cap'],
			);
		}

		// One level for two audiences, so a sponsor's guide or a program-wide announcement is
		// posted once. `cap` is a list here: either marker capability reads it.
		$levels[ self::LEVEL_STUDENTS_MENTORS ] = array(
			'label' => __( 'Students and mentors', 'wpcredits-program-manager' ),
			'cap'   => array( WPCPM_Roles::CAP_VIEW_STUDENT, WPCPM_Roles::CAP_VIEW_MENTOR ),
		);

		$levels[ WPCPM_Roles::ROLE_ADMIN ] = array(
			'label' => __( 'Administrators only', 'wpcredits-program-manager' ),
			'cap'   => WPCPM_Roles::CAP_MANAGE,
		);

		return $levels;
	}

	/**
	 * Post types that carry an access level.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return (array) apply_filters( 'wpcpm_access_post_types', array( 'post', 'page' ) );
	}

	/**
	 * Register the meta so it is available to the REST API and the block editor.
	 */
	public static function register_meta() {
		foreach ( self::post_types() as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => 'public',
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_level' ),
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	/**
	 * Clamp a submitted level to a known value.
	 *
	 * @param string $level Raw level.
	 * @return string
	 */
	public static function sanitize_level( $level ) {
		$level = is_string( $level ) ? $level : '';

		return array_key_exists( $level, self::levels() ) ? $level : 'public';
	}

	/**
	 * The access level stored on a post.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @return string
	 */
	public static function get_level( $post ) {
		$post = get_post( $post );

		if ( ! $post ) {
			return 'public';
		}

		$level = get_post_meta( $post->ID, self::META_KEY, true );

		return self::sanitize_level( $level );
	}

	/**
	 * Whether a user may read a post.
	 *
	 * @param int|WP_Post      $post Post ID or object.
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function can_view( $post, $user = null ) {
		$post = get_post( $post );

		if ( ! $post ) {
			return true;
		}

		$level  = self::get_level( $post );
		$levels = self::levels();

		if ( 'public' === $level ) {
			return true;
		}

		$user_obj = WPCPM_Roles::resolve_user( $user );
		$user_id  = $user_obj instanceof WP_User ? $user_obj->ID : 0;

		// The author reads their own post whatever its level: a sponsor's account holds the sponsor
		// marker alone while the guides it writes sit at the students-and-mentors level (1.95.1).
		if ( $user_id > 0 && $user_id === (int) $post->post_author ) {
			return (bool) apply_filters( 'wpcpm_can_view_post', true, $level, $post->ID, $user_id );
		}

		$allowed = false;

		if ( $user_id ) {
			// Program managers see every level.
			if ( user_can( $user_id, WPCPM_Roles::CAP_MANAGE ) ) {
				$allowed = true;
			} else {
				$allowed = isset( $levels[ $level ]['cap'] ) && self::holds( $user_id, $levels[ $level ]['cap'] );
			}
		}

		/**
		 * Filter whether a user may read a gated post.
		 *
		 * @param bool   $allowed Whether access is granted.
		 * @param string $level   Required access level.
		 * @param int    $post_id Post ID.
		 * @param int    $user_id User ID, 0 when logged out.
		 */
		return (bool) apply_filters( 'wpcpm_can_view_post', $allowed, $level, $post->ID, $user_id );
	}

	/**
	 * Levels the current user is allowed to see, for use in a meta query.
	 *
	 * @param int $user_id User ID, 0 when logged out.
	 * @return string[]
	 */
	private static function allowed_levels( $user_id ) {
		$allowed = array( 'public' );

		if ( ! $user_id ) {
			return $allowed;
		}

		foreach ( self::levels() as $level => $config ) {
			if ( self::holds( $user_id, $config['cap'] ) ) {
				$allowed[] = $level;
			}
		}

		return array_values( array_unique( $allowed ) );
	}

	/**
	 * Whether a user holds a level's grant: one capability, or any one of a list.
	 *
	 * @param int          $user_id The user.
	 * @param string|array $cap     The level's `cap`.
	 * @return bool
	 */
	private static function holds( $user_id, $cap ) {
		foreach ( (array) $cap as $one ) {
			if ( '' !== (string) $one && user_can( $user_id, (string) $one ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Hide restricted posts from front-end listings, feeds and search.
	 *
	 * @param WP_Query $query Query being prepared.
	 */
	public static function filter_queries( $query ) {
		if ( is_admin() || ! $query instanceof WP_Query ) {
			return;
		}

		if ( $query->get( self::QUERY_UNGATED ) ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( $user_id && user_can( $user_id, WPCPM_Roles::CAP_MANAGE ) ) {
			return;
		}

		// A singular request is handled by guard_singular(), which can explain
		// itself; silently 404ing a gated page a mentor was linked to is worse.
		if ( $query->is_singular() ) {
			return;
		}

		// Only a query that names other post types and none of ours is left alone. An unset
		// `post_type` is the main query on the blog index, the Updates category, every feed and
		// front-end search: WordPress fills it in with `post` (or every searchable type) after
		// `pre_get_posts` has fired, so at this point it reads as an empty string, and treating
		// that as "not ours" listed every gated title and let `?s=` confirm phrases inside
		// gated bodies to anybody.
		$post_types = array_filter( array_map( 'strval', (array) $query->get( 'post_type' ) ), 'strlen' );

		if ( ! empty( $post_types ) && ! array_intersect( $post_types, self::post_types() ) && ! in_array( 'any', $post_types, true ) ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$meta_query = is_array( $meta_query ) ? $meta_query : array();

		$meta_query[] = array(
			'relation' => 'OR',
			array(
				'key'     => self::META_KEY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::META_KEY,
				'value'   => self::allowed_levels( $user_id ),
				'compare' => 'IN',
			),
		);

		$query->set( 'meta_query', $meta_query );
	}

	/**
	 * Stop direct access to a gated post.
	 *
	 * Logged-out visitors are sent to the login form and returned afterwards;
	 * logged-in users who simply lack the level get an explanation, because
	 * bouncing them to a login form they are already past reads as a bug.
	 *
	 * The explanation is the site's own page, with a 403 nobody caches: the theme's page template, its
	 * header, menu and footer, with "Restricted content" where the title goes and the level's notice where
	 * the body goes (`refuse_in_page()`). It used to be WordPress's bare refusal page (`wp_die()`), the same
	 * words with nothing of the site around them and no way on but Back, and it still is where the site's
	 * page cannot be drawn.
	 *
	 * Before the page is drawn the request stops being about the post: the main query and the global post
	 * are cleared, so no block, tag in the page's head or other plugin has the post to print (its title,
	 * excerpt, featured image, comments, a preview card's tags). And the page ends the request here, as the
	 * bare refusal did, so none of the post's other views is reached: its feed and comments feed, its embed,
	 * its trackback, an attachment's media, or a guard later on this hook.
	 */
	public static function guard_singular() {
		// One request refuses one post; a second call in the same process starts again.
		self::$refused = 0;

		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();

		if ( ! $post instanceof WP_Post || self::can_view( $post ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( get_permalink( $post ) ) );
			exit;
		}

		$level = self::get_level( $post );

		self::refuse_in_page( (int) $post->ID, $level );

		// Only where the site's page cannot be drawn does the request get this far.
		wp_die(
			self::denial_message( $level ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in denial_message().
			esc_html__( 'Restricted content', 'wpcredits-program-manager' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}

	/**
	 * Say on the login form why it was opened, to a visitor a members' page sent there (`guard_singular()`). The page
	 * is the one the form returns to, which it carries through a wrong password too. The words name no level: a page may be for Administrators only.
	 *
	 * @param string $message What the login form prints over its boxes.
	 * @return string
	 */
	public static function login_reason( $message ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: wp-login.php's own arguments, which carry no nonce.
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login';
		$page   = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'login' !== $action || '' === $page || is_user_logged_in() ) {
			return $message;
		}

		$post_id = url_to_postid( $page );
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post instanceof WP_Post || ! is_post_publicly_viewable( $post ) || 'public' === self::get_level( $post ) ) {
			return $message;
		}

		return $message . '<p class="message">' . esc_html__( 'Only people with an account can open that page. Log in to continue.', 'wpcredits-program-manager' ) . '</p>';
	}

	/**
	 * Draw the refusal as the site's own page and end the request.
	 *
	 * Returns, having changed nothing, where that page cannot be drawn: a theme without block templates,
	 * one whose page template has no body to put the notice in, a WordPress without the block template
	 * canvas's own head tags, or a main query that cannot be cleared; and where the request asks for no
	 * page at all (a feed reader asking for XML, a script for JSON), which `wp_die()` answers in its own
	 * format. The caller then answers with the bare refusal.
	 *
	 * @param int    $post_id The refused post.
	 * @param string $level   Its access level.
	 */
	private static function refuse_in_page( $post_id, $level ) {
		global $wp_query, $_wp_current_template_id, $_wp_current_template_content;

		if (
			! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme()
			|| wp_is_json_request() || wp_is_jsonp_request() || wp_is_xml_request()
			|| ! function_exists( '_block_template_viewport_meta_tag' ) || ! function_exists( '_block_template_render_title_tag' )
			|| ! is_object( $wp_query ) || ! method_exists( $wp_query, 'init' )
		) {
			return;
		}

		$template = self::refusal_template( $level );

		if ( null === $template ) {
			return;
		}

		// From here the request is no longer about the post. A cleared query is singular no more and names
		// no post, so the page's head prints no canonical link, shortlink, comments feed or embed link for
		// it, and a preview card's tags have nothing to read; with no global post, no block has a post to
		// draw.
		$wp_query->init();
		$GLOBALS['post']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the refused post leaves the request.
		$GLOBALS['posts'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- and so does the list it was in.

		self::$refused = (int) $post_id;

		status_header( 403 );
		nocache_headers();

		// The page is HTML whatever address it was asked at: a feed's address had its feed type sent
		// already (`WP::send_headers()`), and `wp_die()` sets it again for its own page too.
		if ( ! headers_sent() ) {
			header( 'Content-Type: ' . get_option( 'html_type' ) . '; charset=' . get_option( 'blog_charset' ) );
		}

		// What core's block template loader adds for its canvas (`locate_block_template()`), which this
		// request does not reach: the phone's viewport, and a title tag whatever the theme declares.
		add_action( 'wp_head', '_block_template_viewport_meta_tag', 0 );
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		add_action( 'wp_head', '_block_template_render_title_tag', 1 );
		add_filter( 'document_title_parts', array( __CLASS__, 'refused_document_title' ) );

		// Core's own two globals, which `get_the_block_template_html()` reads: the template the canvas draws.
		$_wp_current_template_id      = $template['id']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		$_wp_current_template_content = $template['content']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

		// Core's canvas, as `locate_block_template()` hands it to the template loader; WPINC is core's "wp-includes".
		require ABSPATH . ( defined( 'WPINC' ) ? WPINC : 'wp-includes' ) . '/template-canvas.php';
		exit;
	}

	/**
	 * The theme's page template with the refusal in it: "Restricted content" where the title goes and the
	 * level's notice where the body goes. The page template, else the singular one; null when neither
	 * holds a body block.
	 *
	 * The two blocks are read as WordPress writes them, self-closing comments whose attributes never hold
	 * "/-->" (`serialize_block_attributes()` escapes "--", "<" and ">"), and drawn with their class, text
	 * alignment, spacing, heading level and preset size, colors and font; a layout the body block was
	 * given is not drawn again, the notice being one paragraph. The first of each outside a query loop
	 * is filled and a second draws nothing, as it would with no post; a loop's own are its posts' and are
	 * left as they are. Every other block of the template is drawn as it is: with the post gone from the
	 * request, a block about the post (its date, author, featured image, excerpt, comments) has nothing
	 * to print.
	 *
	 * @param string $level Access level.
	 * @return array{id: string, content: string}|null
	 */
	private static function refusal_template( $level ) {
		if ( ! function_exists( 'get_block_template' ) || ! function_exists( 'get_stylesheet' ) ) {
			return null;
		}

		foreach ( array( 'page', 'singular' ) as $slug ) {
			$template = get_block_template( get_stylesheet() . '//' . $slug );

			if ( ! $template instanceof WP_Block_Template || ! is_string( $template->content ) ) {
				continue;
			}

			$found   = false;
			$filled  = array();
			$content = preg_replace_callback(
				'#<!--\s+wp:(?:core/)?query\s.*?<!--\s+/wp:(?:core/)?query\s+-->|<!--\s+wp:(?:core/)?(post-title|post-content)(?:\s+(\{.*?\}))?\s+/-->#s',
				static function ( $block ) use ( $level, &$found, &$filled ) {
					// A query loop, whole: its title and body blocks are its own posts'.
					if ( empty( $block[1] ) ) {
						return $block[0];
					}

					if ( isset( $filled[ $block[1] ] ) ) {
						return '';
					}

					$filled[ $block[1] ] = true;

					$attrs = isset( $block[2] ) ? json_decode( $block[2], true ) : array();
					$attrs = is_array( $attrs ) ? $attrs : array();
					$class = '';
					$style = '';

					if ( isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) {
						foreach ( preg_split( '/\s+/', trim( $attrs['className'] ) ) as $name ) {
							$class .= '' !== sanitize_html_class( $name ) ? ' ' . sanitize_html_class( $name ) : '';
						}
					}

					if ( isset( $attrs['textAlign'] ) && is_string( $attrs['textAlign'] ) && '' !== sanitize_html_class( $attrs['textAlign'] ) ) {
						$class .= ' has-text-align-' . sanitize_html_class( $attrs['textAlign'] );
					}

					$presets = array(
						'fontSize'        => array( 'has-%s-font-size' ),
						'textColor'       => array( 'has-%s-color', 'has-text-color' ),
						'backgroundColor' => array( 'has-%s-background-color', 'has-background' ),
						'fontFamily'      => array( 'has-%s-font-family' ),
					);

					foreach ( $presets as $key => $names ) {
						if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) && '' !== sanitize_html_class( $attrs[ $key ] ) ) {
							foreach ( $names as $name ) {
								$class .= ' ' . sprintf( $name, sanitize_html_class( $attrs[ $key ] ) );
							}
						}
					}

					if ( isset( $attrs['style'] ) && is_array( $attrs['style'] ) && function_exists( 'wp_style_engine_get_styles' ) ) {
						$css   = wp_style_engine_get_styles( $attrs['style'] );
						$style = ! empty( $css['css'] ) ? ' style="' . esc_attr( $css['css'] ) . '"' : '';
					}

					if ( 'post-content' === $block[1] ) {
						$found = true;

						return '<div class="entry-content wp-block-post-content' . esc_attr( $class ) . '"' . $style . '>' . self::notice( $level ) . '</div>';
					}

					// The title block's own default is a second-level heading, and level 0 a paragraph.
					$size = isset( $attrs['level'] ) ? (int) $attrs['level'] : 2;
					$tag  = $size >= 1 && $size <= 6 ? 'h' . $size : 'p';

					return '<' . $tag . ' class="wp-block-post-title' . esc_attr( $class ) . '"' . $style . '>' . esc_html__( 'Restricted content', 'wpcredits-program-manager' ) . '</' . $tag . '>';
				},
				$template->content
			);

			if ( $found && is_string( $content ) ) {
				return array(
					'id'      => (string) $template->id,
					'content' => $content,
				);
			}
		}

		return null;
	}

	/**
	 * The browser tab's title on a refused post: the same words, with the site's name kept.
	 *
	 * @param array $parts The parts `wp_get_document_title()` joins.
	 * @return array
	 */
	public static function refused_document_title( $parts ) {
		if ( self::$refused > 0 && is_array( $parts ) ) {
			$parts['title'] = __( 'Restricted content', 'wpcredits-program-manager' );
		}

		return $parts;
	}

	/**
	 * Replace the body of a gated post wherever it is rendered.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		$post = get_post();

		if ( ! $post instanceof WP_Post || is_admin() || self::can_view( $post ) ) {
			return $content;
		}

		return self::notice( self::get_level( $post ) );
	}

	/**
	 * Replace the excerpt of a gated post.
	 *
	 * @param string $excerpt Post excerpt.
	 * @return string
	 */
	public static function filter_excerpt( $excerpt ) {
		$post = get_post();

		if ( ! $post instanceof WP_Post || is_admin() || self::can_view( $post ) ) {
			return $excerpt;
		}

		return '';
	}

	/**
	 * Strip gated content from REST responses: the body and the excerpt become the level's notice, the
	 * title the bare refusal's, and the featured image goes, as on the refused page.
	 *
	 * @param WP_REST_Response $response Response object.
	 * @param WP_Post          $post     Post being prepared.
	 * @param WP_REST_Request  $request  Request object.
	 * @return WP_REST_Response
	 */
	public static function filter_rest( $response, $post, $request ) {
		unset( $request );

		if ( ! $response instanceof WP_REST_Response || self::can_view( $post ) ) {
			return $response;
		}

		$data = $response->get_data();

		foreach ( array( 'content', 'excerpt' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_array( $data[ $field ] ) ) {
				$data[ $field ]['rendered'] = self::notice( self::get_level( $post ) );
				unset( $data[ $field ]['raw'], $data[ $field ]['protected'] );
			}
		}

		// The title and the featured image as the refused page shows them (`guard_singular()`): the bare
		// refusal's title, and no image, neither its ID nor the link a client would follow to it.
		if ( isset( $data['title'] ) && is_array( $data['title'] ) ) {
			$data['title'] = array( 'rendered' => __( 'Restricted content', 'wpcredits-program-manager' ) );
		}

		if ( isset( $data['featured_media'] ) ) {
			$data['featured_media'] = 0;
		}

		$response->set_data( $data );
		$response->remove_link( 'https://api.w.org/featuredmedia' );

		return $response;
	}

	/**
	 * The oEmbed endpoint answers for any published post to anyone with the URL: a gated post's
	 * title and author would leak to a logged-out reader. Nothing for a post the public cannot read.
	 *
	 * **Nor for a post the public cannot view at all** (SURFACES-2). Before WordPress 6.8, inside
	 * this plugin's 6.5 floor, core answered for a post in publish status of any type a URL resolves
	 * to, a private type's included; a published track carries no access level, so it read as
	 * public, and its name and its publisher's name and author URL went to a logged-out requester.
	 * `is_post_publicly_viewable()` (5.7) asks the type and the status, as core does from 6.8.
	 *
	 * @param array|false $data The response, or false already.
	 * @param WP_Post     $post The post.
	 * @return array|false
	 */
	public static function filter_oembed( $data, $post ) {
		if ( false === $data || ! $post instanceof WP_Post ) {
			return $data;
		}

		if ( ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		// The level itself, not can_view() with a user of 0: resolve_user() reads 0 as the current
		// user, and this endpoint is meant to answer for the public alone.
		return 'public' === self::get_level( $post ) ? $data : false;
	}

	/**
	 * The denial message for a level. A former mentor on a mentors' page reads that the mentor account is not
	 * active, and whom to write to.
	 *
	 * @param string $level Access level.
	 * @return string HTML, escaped.
	 */
	private static function denial_message( $level ) {
		if ( in_array( $level, array( WPCPM_Roles::ROLE_MENTOR, self::LEVEL_STUDENTS_MENTORS ), true ) && class_exists( 'WPCPM_Mentors_Dashboard' ) && WPCPM_Mentors_Dashboard::is_former_mentor() ) {
			return WPCPM_Mentors_Dashboard::not_active_line();
		}

		$levels = self::levels();
		$label  = isset( $levels[ $level ]['label'] ) ? $levels[ $level ]['label'] : $level;

		return esc_html(
			sprintf(
				/* translators: %s: access level label, e.g. "Mentor level". */
				__( 'This content is limited to: %s. Your account does not have that level of access.', 'wpcredits-program-manager' ),
				$label
			)
		);
	}

	/**
	 * Markup shown in place of gated content.
	 *
	 * @param string $level Access level.
	 * @return string
	 */
	private static function notice( $level ) {
		$message = is_user_logged_in()
			? self::denial_message( $level )
			: esc_html__( 'This content is for program members. Log in to continue.', 'wpcredits-program-manager' );

		$html = '<p class="wpcpm-restricted">' . $message . '</p>';

		if ( ! is_user_logged_in() ) {
			$html .= '<p class="wpcpm-restricted__action"><a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'wpcredits-program-manager' ) . '</a></p>';
		}

		return $html;
	}

	/**
	 * Add the access-level control to the editor.
	 *
	 * A classic meta box is used deliberately: it renders in both the classic and
	 * block editors with no build step, where a sidebar panel would need one.
	 */
	public static function add_meta_box() {
		foreach ( self::post_types() as $post_type ) {
			add_meta_box(
				'wpcpm-access-level',
				__( 'Program access', 'wpcredits-program-manager' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'side',
				'default',
				array( '__block_editor_compatible_meta_box' => true )
			);
		}
	}

	/**
	 * Render the access-level select.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public static function render_meta_box( $post ) {
		$current = self::get_level( $post );

		wp_nonce_field( self::NONCE, self::NONCE );

		echo '<div class="wpcpm-access">';

		printf(
			'<label class="wpcpm-access__label" for="wpcpm-access-level-field">%s</label>',
			esc_html__( 'Who can read this?', 'wpcredits-program-manager' )
		);

		// Not `widefat`: that sets width alone, which a select will still overrun
		// because of its automatic minimum width. See assets/css/editor.css.
		echo '<select name="' . esc_attr( self::META_KEY ) . '" id="wpcpm-access-level-field" class="wpcpm-access__select">';

		foreach ( self::levels() as $level => $config ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $level ),
				selected( $current, $level, false ),
				esc_html( $config['label'] )
			);
		}

		echo '</select>';

		printf(
			'<p class="description wpcpm-access__description">%s</p>',
			esc_html__( 'Public means everyone. Administrators can always read every level.', 'wpcredits-program-manager' )
		);

		echo '</div>';
	}

	/**
	 * Load the meta box stylesheet on the post editor.
	 *
	 * The plugin's admin stylesheet is only enqueued on its own screens, so the
	 * editor previously got no styling for this control at all.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_editor_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'wpcpm-editor',
			WPCPM_PLUGIN_URL . 'assets/css/editor.css',
			array(),
			WPCPM_VERSION
		);
	}

	/**
	 * Persist the access level.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) ) {
			return; // Not our form - a REST/block-editor save goes through register_post_meta().
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}

		$level = isset( $_POST[ self::META_KEY ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::META_KEY ] ) ) : 'public';

		update_post_meta( $post_id, self::META_KEY, self::sanitize_level( $level ) );
	}
}
