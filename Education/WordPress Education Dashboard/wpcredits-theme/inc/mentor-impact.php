<?php
/**
 * The mentor impact page's sections, drawn on the server.
 *
 * The WPCredits Program Manager answers the filter `wpcpm_mentor_impact` with totals from its own
 * record: counts, and the names of the contribution areas at least five mentors name. Nobody is named
 * in that answer, and nothing here adds a name. Each section is printed in the stats page's own scope
 * and markup, with its card and its updated line (inc/stats.php), so assets/css/stats.css dresses it
 * as it is. The growth chart is a container that a script of its own fills.
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The page's sections, in page order. */
const WPCREDITS_MENTOR_IMPACT_SECTIONS = array( 'updated', 'mentors', 'mentoring', 'growth', 'teams' );

/**
 * The fewest mentors an area needs to be printed, the number the page's own line names: a smaller area
 * could point at its mentors. The WPCredits Program Manager leaves such areas out of its answer, and
 * the page does not rely on that.
 */
const WPCREDITS_MENTOR_IMPACT_SMALL_AREA = 5;

/**
 * Register the page's stylesheet and the script that draws its growth chart.
 *
 * The stylesheet holds the little the stats page's sheet does not, and reads that sheet's custom
 * properties, so it is registered after it. The script draws with Chart.js as the stats page
 * registers it (inc/stats.php): the library is its one dependency, so it is printed after it and
 * whatever defers or delays scripts keeps the order.
 */
function wpcredits_mentor_impact_register_assets() {
	wp_register_style(
		'wpcredits-mentor-impact',
		get_theme_file_uri( 'assets/css/mentor-impact.css' ),
		array( 'wpcredits-stats' ),
		WPCREDITS_VERSION
	);

	wp_register_script(
		'wpcredits-mentor-impact',
		get_theme_file_uri( 'assets/js/mentor-impact.js' ),
		array( 'wpcredits-stats-chart' ),
		WPCREDITS_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'init', 'wpcredits_mentor_impact_register_assets', 10 );

/**
 * The page's stylesheet in the editor too, as the stats page's is (inc/stats.php), and after it: it
 * reads that sheet's custom properties.
 */
function wpcredits_mentor_impact_editor_style() {
	add_editor_style( 'assets/css/mentor-impact.css' );
}
add_action( 'after_setup_theme', 'wpcredits_mentor_impact_editor_style', 15 );

/**
 * Ask for what a section needs, when the block is about to print it.
 *
 * @param string $section One of WPCREDITS_MENTOR_IMPACT_SECTIONS. Every section takes the stats page's
 *                        stylesheet and this page's own; the growth chart takes the script, which
 *                        brings Chart.js, and the script of the table under it, which the stats page
 *                        registers (inc/stats.php).
 */
function wpcredits_mentor_impact_enqueue( string $section ): void {
	if ( 'growth' === $section ) {
		wp_enqueue_script( 'wpcredits-mentor-impact' );
		wp_enqueue_script( 'wpcredits-stats-figures' );
	}

	wp_enqueue_style( 'wpcredits-stats' );
	wp_enqueue_style( 'wpcredits-mentor-impact' );
}

/**
 * What the WPCredits Program Manager answers, unchecked: the figures (`source` `record`), `copies`
 * while the site runs on Airtable's copies, `unavailable` when the record could not be read on this
 * request, or null when nobody answers.
 *
 * @return mixed
 */
function wpcredits_mentor_impact_answer() {
	return apply_filters( 'wpcpm_mentor_impact', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the WPCredits Program Manager's filter.
}

/**
 * Whether what the filter handed over is the record's answer, whole: every count a whole number of
 * zero or more, the growth chart's three lists of one length with its months in order, and each
 * contribution area a name and a count. With no plugin, an older one, a site still on Airtable's
 * copies, or anything that is not the contract, there is nothing to draw.
 *
 * @param mixed $answer What the filter handed over.
 * @return bool
 */
function wpcredits_mentor_impact_is_answer( $answer ): bool {
	if ( ! is_array( $answer ) || ! isset( $answer['source'], $answer['built'] ) || 'record' !== $answer['source'] || ! is_int( $answer['built'] ) || $answer['built'] <= 0 ) {
		return false;
	}

	foreach ( array( 'mentors', 'mentoring', 'growth', 'teams' ) as $part ) {
		if ( ! isset( $answer[ $part ] ) || ! is_array( $answer[ $part ] ) ) {
			return false;
		}
	}

	return wpcredits_stats_are_counts( $answer['mentors'], array( 'active', 'countries', 'languages' ) )
		&& wpcredits_stats_are_counts( $answer['mentoring'], array( 'mentored', 'now', 'graduates' ) )
		&& wpcredits_mentor_impact_is_growth( $answer['growth'] )
		&& wpcredits_mentor_impact_are_teams( $answer['teams'] );
}

/**
 * Whether the growth chart's three lists are there, of one length: the months, each `YYYY-MM` and
 * later than the one before it, and two counts for each.
 *
 * @param array $growth The `growth` part.
 * @return bool
 */
function wpcredits_mentor_impact_is_growth( array $growth ): bool {
	if ( ! isset( $growth['months'] ) || ! wpcredits_stats_are_strings( $growth['months'] ) ) {
		return false;
	}

	$before = '';

	foreach ( $growth['months'] as $month ) {
		// Two months of this form compare as text the way they follow each other in time.
		if ( ! preg_match( '/^\d{4}-(?:0[1-9]|1[0-2])$/D', $month ) || strcmp( $month, $before ) <= 0 ) {
			return false;
		}

		$before = $month;
	}

	foreach ( array( 'joined', 'cumulative' ) as $key ) {
		if ( ! isset( $growth[ $key ] ) || ! wpcredits_stats_is_list( $growth[ $key ] ) || count( $growth[ $key ] ) !== count( $growth['months'] )
			|| ! wpcredits_stats_are_counts( $growth[ $key ], array_keys( $growth[ $key ] ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether the contribution areas are a list, each with a name that is not empty and its count of
 * mentors.
 *
 * @param array $teams The `teams` part.
 * @return bool
 */
function wpcredits_mentor_impact_are_teams( array $teams ): bool {
	if ( ! wpcredits_stats_is_list( $teams ) ) {
		return false;
	}

	foreach ( $teams as $team ) {
		if ( ! is_array( $team ) || ! isset( $team['name'] ) || ! is_string( $team['name'] ) || '' === trim( $team['name'] ) || ! wpcredits_stats_are_counts( $team, array( 'mentors' ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Why no figures are drawn, in words for an Administrator: the record could not be read, or its answer
 * is not one this theme can draw. A visitor is never told, and nobody is while there is no answer to
 * expect, with no plugin or on Airtable's copies.
 *
 * @param mixed $answer           What wpcredits_mentor_impact_answer() answers.
 * @param bool  $is_administrator Whether the reader is an Administrator.
 * @return string The line, not escaped; '' when there is nothing to say.
 */
function wpcredits_mentor_impact_why_not_drawn( $answer, bool $is_administrator ): string {
	$source = is_array( $answer ) && isset( $answer['source'] ) ? $answer['source'] : '';

	if ( ! $is_administrator ) {
		return '';
	}

	if ( 'unavailable' === $source ) {
		return __( 'Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.', 'wpcredits-theme' );
	}

	if ( 'record' === $source && ! wpcredits_mentor_impact_is_answer( $answer ) ) {
		return __( 'Mentor impact figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read.', 'wpcredits-theme' );
	}

	return '';
}

/**
 * Whether the line of wpcredits_mentor_impact_why_not_drawn() is still to be printed on this page.
 * Asking takes the turn: the first block that has the line prints it, and the blocks after it do not.
 *
 * @return bool
 */
function wpcredits_mentor_impact_take_notice_turn(): bool {
	static $taken = false;

	$free  = ! $taken;
	$taken = true;

	return $free;
}

/**
 * The attribute that hands the growth chart's script its three lists with the words the chart prints,
 * and nothing else of the answer. It is built key by key, so a key the plugin adds later is not made
 * public by this theme. The words are the stats chart's (wpcredits_stats_chart_words(), inc/stats.php),
 * with this chart's two series.
 *
 * @param string $section One of WPCREDITS_MENTOR_IMPACT_SECTIONS.
 * @param array  $answer  The figures, an answer wpcredits_mentor_impact_is_answer() passes.
 * @return string The attribute, escaped, with its leading space; '' for a section with nothing to draw
 *                in the browser, and for a growth chart with no month yet.
 */
function wpcredits_mentor_impact_data_attribute( string $section, array $answer ): string {
	if ( 'growth' !== $section || ! $answer['growth']['months'] ) {
		return '';
	}

	$part = array(
		'months'     => $answer['growth']['months'],
		'joined'     => $answer['growth']['joined'],
		'cumulative' => $answer['growth']['cumulative'],
		'words'      => wpcredits_stats_chart_words(
			array(
				'joined'     => __( 'Joined', 'wpcredits-theme' ),
				'cumulative' => __( 'Cumulative', 'wpcredits-theme' ),
			)
		),
	);

	// With each "&" written as \u0026, as the stats page's attributes are (inc/stats.php), the JSON
	// stays whole whatever esc_attr() leaves as it is.
	return ' data-mentor-growth="' . esc_attr( wp_json_encode( $part, JSON_HEX_AMP ) ) . '"';
}

/**
 * A section's inner markup.
 *
 * @param string $section One of WPCREDITS_MENTOR_IMPACT_SECTIONS.
 * @param array  $answer  The figures, an answer wpcredits_mentor_impact_is_answer() passes.
 * @return string Escaped markup; '' for a section it does not know, for the growth chart while there is
 *                no month to draw, and for the contribution areas when there is none.
 */
function wpcredits_mentor_impact_section_html( string $section, array $answer ): string {
	switch ( $section ) {
		case 'updated':
			return wpcredits_stats_updated_html( $answer['built'] );
		case 'mentors':
			return wpcredits_mentor_impact_mentors_html( $answer['mentors'] );
		case 'mentoring':
			return wpcredits_mentor_impact_mentoring_html( $answer['mentoring'] );
		case 'growth':
			// With no month there is no chart, and a heading over an empty frame says nothing.
			return $answer['growth']['months'] ? wpcredits_mentor_impact_growth_html( $answer['growth'] ) : '';
		case 'teams':
			return wpcredits_mentor_impact_teams_html( $answer['teams'] );
	}

	return '';
}

/**
 * The mentors: how many are active, and the countries and languages they mentor in.
 *
 * @param array $mentors The `mentors` part.
 * @return string
 */
function wpcredits_mentor_impact_mentors_html( array $mentors ): string {
	return '<div class="act-label">' . esc_html__( 'The mentors', 'wpcredits-theme' ) . '</div>'
		. '<div class="cards">'
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentors['active'] ) ), esc_html__( 'Active mentors', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentors['countries'] ) ), esc_html__( 'Countries they mentor from', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentors['languages'] ) ), esc_html__( 'Languages they mentor in', 'wpcredits-theme' ) )
		. '</div>';
}

/**
 * The mentoring: the students mentored to date, the ones with a mentor now, and the graduates.
 *
 * @param array $mentoring The `mentoring` part.
 * @return string
 */
function wpcredits_mentor_impact_mentoring_html( array $mentoring ): string {
	return '<div class="act-label">' . esc_html__( 'The mentoring', 'wpcredits-theme' ) . '</div>'
		. '<div class="cards">'
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentoring['mentored'] ) ), esc_html__( 'Students mentored to date', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentoring['now'] ) ), esc_html__( 'Students with a mentor now', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $mentoring['graduates'] ) ), esc_html__( 'Graduates who had a mentor', 'wpcredits-theme' ) )
		. '</div>';
}

/**
 * The growth chart's container: the stats chart's frame, with a canvas of its own class, so each of
 * the two scripts draws its own chart and neither draws the other's. Under the canvas is the stats
 * chart's table of figures (wpcredits_stats_figures_html(), inc/stats.php), with this chart's two
 * series.
 *
 * @param array $growth The `growth` part.
 * @return string
 */
function wpcredits_mentor_impact_growth_html( array $growth ): string {
	return '<div class="chart-container">'
		. '<h3>' . esc_html__( 'How the mentor community has grown', 'wpcredits-theme' ) . '</h3>'
		. '<div class="chart-sub">' . esc_html__( 'Today\'s active mentors by the month they joined', 'wpcredits-theme' ) . '</div>'
		. '<div class="chart-legend">'
		. '<span><i class="is-joined"></i>' . esc_html__( 'Joined', 'wpcredits-theme' ) . '</span>'
		. '<span><i class="is-line is-cumulative"></i>' . esc_html__( 'Cumulative', 'wpcredits-theme' ) . '</span>'
		. '</div>'
		. '<div class="chart-canvas"><canvas class="wpc-mentor-growth" role="img" aria-label="' . esc_attr__( 'Bar chart of today\'s active mentors by the month they joined, with a line for the running total.', 'wpcredits-theme' ) . '"></canvas></div>'
		. wpcredits_stats_figures_html(
			__( 'Today\'s active mentors by the month they joined', 'wpcredits-theme' ),
			$growth['months'],
			array(
				array( __( 'Joined', 'wpcredits-theme' ), $growth['joined'] ),
				array( __( 'Cumulative', 'wpcredits-theme' ), $growth['cumulative'] ),
			)
		)
		. '</div>';
}

/**
 * The contribution areas mentors cover: a chip for each area at least five mentors name
 * (`WPCREDITS_MENTOR_IMPACT_SMALL_AREA`), with the number of mentors who name it, in the order the
 * plugin answers them.
 *
 * @param array $teams The `teams` part.
 * @return string '' when there is none to print.
 */
function wpcredits_mentor_impact_teams_html( array $teams ): string {
	$chips = '';

	foreach ( $teams as $team ) {
		if ( $team['mentors'] < WPCREDITS_MENTOR_IMPACT_SMALL_AREA ) {
			continue;
		}

		// An area's name is text from a form.
		$chips .= '<span class="skill">' . esc_html( $team['name'] ) . ' <b class="wpc-mentor-impact__n">' . esc_html( number_format_i18n( $team['mentors'] ) ) . '</b></span>';
	}

	if ( '' === $chips ) {
		return '';
	}

	return '<div class="act-label">' . esc_html__( 'Contribution areas mentors cover', 'wpcredits-theme' ) . '</div>'
		. '<div class="chart-container skills">'
		. '<div class="chart-sub">' . esc_html__( 'The areas of the WordPress project that at least five mentors name, with the number of mentors for each.', 'wpcredits-theme' ) . '</div>'
		. '<div class="skills-chips">' . $chips . '</div>'
		. '</div>';
}
