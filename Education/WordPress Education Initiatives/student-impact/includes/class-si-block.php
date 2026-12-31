<?php
/**
 * Registers the plugin's dynamic blocks (server-rendered, no build step):
 * "Student Stories" (showcase) and "Graduate Stats" (class-wide totals).
 *
 * @package Student_Impact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SI_Block {

	/** @var SI_Block|null */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return SI_Block
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register' ), 20 );
	}

	/**
	 * Register the blocks from their block.json with PHP render callbacks.
	 */
	public function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			SI_DIR . 'blocks/showcase',
			array( 'render_callback' => array( $this, 'render' ) )
		);
		register_block_type(
			SI_DIR . 'blocks/stats',
			array( 'render_callback' => array( $this, 'render_stats' ) )
		);
	}

	/**
	 * Render callback for the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = wp_parse_args(
			is_array( $attributes ) ? $attributes : array(),
			array(
				'count'       => 0,
				'columns'     => 3,
				'title'       => __( 'Student impact', 'student-impact' ),
				'subtitle'    => __( 'Graduates of the program, ranked by their recent impact and contributions on WordPress.org.', 'student-impact' ),
				'showFilters' => true,
				'showLegend'  => true,
			)
		);

		$inner = SI_Render::render(
			array(
				'count'    => (int) $attributes['count'],
				'columns'  => (int) $attributes['columns'],
				'title'    => (string) $attributes['title'],
				'subtitle' => (string) $attributes['subtitle'],
				'filters'  => ! empty( $attributes['showFilters'] ),
				'legend'   => ! empty( $attributes['showLegend'] ),
			)
		);
		if ( '' === $inner ) {
			return ''; // Nobody to show: not even an empty box.
		}

		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';
		return self::plain( '<div ' . $wrapper . '>' . $inner . '</div>' );
	}

	/**
	 * Render callback for the Graduate Stats block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_stats( $attributes ) {
		$attributes = wp_parse_args(
			is_array( $attributes ) ? $attributes : array(),
			array(
				'title'    => __( 'Graduate impact', 'student-impact' ),
				'subtitle' => __( 'What graduates of the program have contributed to WordPress.', 'student-impact' ),
				'showNote' => true,
				'layout'   => 'grid',
			)
		);

		$inner = SI_Render::render_stats(
			array(
				'title'    => (string) $attributes['title'],
				'subtitle' => (string) $attributes['subtitle'],
				'note'     => ! empty( $attributes['showNote'] ),
				'layout'   => (string) $attributes['layout'],
			)
		);

		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';
		return self::plain( '<div ' . $wrapper . '>' . $inner . '</div>' );
	}

	/**
	 * What a block drew, with no bracket a shortcode can begin with. WordPress looks for shortcodes in a page
	 * after its blocks have drawn, so one written in a graduate's name would run. A browser shows the bracket.
	 * Written with the zero: `&#91;` is WordPress's own mark, which it turns back into a bracket.
	 *
	 * @param string $html The output of a block. The plugin prints no script in it.
	 * @return string
	 */
	private static function plain( $html ) {
		return str_replace( '[', '&#091;', $html );
	}

	/**
	 * `do_shortcode_tag`: the same for the plugin's own shortcodes, under each of their names. In a synced pattern
	 * they run while the page's blocks are drawn, and WordPress reads the page after that.
	 *
	 * @param mixed  $html What the shortcode drew.
	 * @param string $tag  Its name.
	 * @return mixed The output; another shortcode's as it came.
	 */
	public static function in_shortcode( $html, $tag ) {
		global $shortcode_tags;

		$draws = isset( $shortcode_tags[ $tag ] ) ? $shortcode_tags[ $tag ] : null;

		return is_string( $html ) && is_array( $draws ) && 'SI_Render' === $draws[0] ? self::plain( $html ) : $html;
	}
}
