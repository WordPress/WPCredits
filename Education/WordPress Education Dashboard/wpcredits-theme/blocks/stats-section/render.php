<?php
/**
 * Server render for a section of the stats page.
 *
 * Picks the section, asks for the figures and wraps what wpcredits_stats_section_html() (inc/stats.php)
 * prints for them in the two elements the page's stylesheet dresses. With no figures to draw, a
 * section with nothing in it, or a section the page does not have, it prints nothing; an Administrator
 * is told once a page when the figures were expected and could not be drawn.
 *
 * @package WPCredits_Theme
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner blocks.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The name reaches a class and a data attribute, so only one of the page's sections gets past here.
$wpcredits_section = isset( $attributes['section'] ) ? $attributes['section'] : 'scale'; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable -- WordPress hands a block's render file its attributes.

if ( ! in_array( $wpcredits_section, WPCREDITS_STATS_SECTIONS, true ) ) {
	return;
}

// Asked once, unchecked, so that the figures and the reason there are none come from one answer.
$wpcredits_stats = wpcredits_stats_answer();

if ( ! wpcredits_stats_is_answer( $wpcredits_stats ) ) {
	$wpcredits_why = wpcredits_stats_why_not_drawn( $wpcredits_stats, current_user_can( 'manage_options' ) );

	if ( '' !== $wpcredits_why && wpcredits_stats_take_notice_turn() ) {
		wp_enqueue_style( 'wpcredits-stats' );

		printf(
			'<div %1$s><p class="wpc-stats-skipped">%2$s</p></div>',
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
			get_block_wrapper_attributes( array( 'class' => 'wpc-stats-block wpc-stats-block--' . $wpcredits_section ) ),
			esc_html( $wpcredits_why )
		);
	}

	return;
}

$wpcredits_html = wpcredits_stats_section_html( $wpcredits_section, $wpcredits_stats );

// The students' quotes may all be gone.
if ( '' === $wpcredits_html ) {
	return;
}

// The updated line is a paragraph on its own; every other section sits in the stats scope.
if ( 'updated' !== $wpcredits_section ) {
	// An Administrator is told which places the map could not put a marker on; a visitor never is.
	if ( 'map' === $wpcredits_section && $wpcredits_stats['map']['skipped'] && current_user_can( 'manage_options' ) ) {
		$wpcredits_html .= '<p class="wpc-stats-skipped">'
			/* translators: %s: the places that are not on the map yet, such as "City, Country", separated by semicolons. */
			. sprintf( esc_html__( 'Not on the map yet: %s.', 'wpcredits-theme' ), esc_html( implode( '; ', $wpcredits_stats['map']['skipped'] ) ) )
			. '</p>';
	}

	$wpcredits_html = '<div class="wpc-stats wpc-stats--section" data-section="' . esc_attr( $wpcredits_section ) . '"'
		. wpcredits_stats_data_attribute( $wpcredits_section, $wpcredits_stats )
		. '>' . $wpcredits_html . '</div>';
}

wpcredits_stats_enqueue( $wpcredits_section );

printf(
	'<div %1$s>%2$s</div>',
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	get_block_wrapper_attributes( array( 'class' => 'wpc-stats-block wpc-stats-block--' . $wpcredits_section ) ),
	$wpcredits_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built.
);
