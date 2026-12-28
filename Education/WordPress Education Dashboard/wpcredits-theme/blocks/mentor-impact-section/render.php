<?php
/**
 * Server render for a section of the mentor impact page.
 *
 * Picks the section, asks for the figures and wraps what wpcredits_mentor_impact_section_html()
 * (inc/mentor-impact.php) prints for them in the two elements the stats page's stylesheet dresses.
 * With no figures to draw, a section with nothing in it, or a section the page does not have, it
 * prints nothing; an Administrator is told once a page when the figures were expected and could not
 * be drawn.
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
$wpcredits_section = isset( $attributes['section'] ) ? $attributes['section'] : 'mentors'; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable -- WordPress hands a block's render file its attributes.

if ( ! in_array( $wpcredits_section, WPCREDITS_MENTOR_IMPACT_SECTIONS, true ) ) {
	return;
}

$wpcredits_classes = 'wpc-stats-block wpc-mentor-impact-block wpc-mentor-impact-block--' . $wpcredits_section;

// Asked once, unchecked, so that the figures and the reason there are none come from one answer.
$wpcredits_impact = wpcredits_mentor_impact_answer();

if ( ! wpcredits_mentor_impact_is_answer( $wpcredits_impact ) ) {
	$wpcredits_why = wpcredits_mentor_impact_why_not_drawn( $wpcredits_impact, current_user_can( 'manage_options' ) );

	if ( '' !== $wpcredits_why && wpcredits_mentor_impact_take_notice_turn() ) {
		// The line is the stats page's own, dressed by its sheet.
		wp_enqueue_style( 'wpcredits-stats' );

		printf(
			'<div %1$s><p class="wpc-stats-skipped">%2$s</p></div>',
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
			get_block_wrapper_attributes( array( 'class' => $wpcredits_classes ) ),
			esc_html( $wpcredits_why )
		);
	}

	return;
}

$wpcredits_html = wpcredits_mentor_impact_section_html( $wpcredits_section, $wpcredits_impact );

// No contribution area may have five mentors yet, and no mentor a month to chart.
if ( '' === $wpcredits_html ) {
	return;
}

// The updated line is a paragraph on its own; every other section sits in the stats scope.
if ( 'updated' !== $wpcredits_section ) {
	$wpcredits_html = '<div class="wpc-stats wpc-stats--section" data-section="' . esc_attr( $wpcredits_section ) . '"'
		. wpcredits_mentor_impact_data_attribute( $wpcredits_section, $wpcredits_impact )
		. '>' . $wpcredits_html . '</div>';
}

wpcredits_mentor_impact_enqueue( $wpcredits_section );

printf(
	'<div %1$s>%2$s</div>',
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	get_block_wrapper_attributes( array( 'class' => $wpcredits_classes ) ),
	$wpcredits_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built.
);
