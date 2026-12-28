<?php
/**
 * The stats page's sections, drawn on the server.
 *
 * The WPCredits Program Manager answers the filter `wpcpm_program_stats` with counts and public names
 * from its own record. Each section here prints the inner markup the WPCredits-Tracker's script
 * (assets/js/dashboard.js) prints for the same figures, class names and words included, so the page
 * keeps its look. The growth chart and the map are containers a script fills; the students' quotes
 * are the theme's own (assets/data/stats-voices.json).
 *
 * @package WPCredits_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The page's sections, in page order. */
const WPCREDITS_STATS_SECTIONS = array( 'updated', 'scale', 'growth', 'map', 'field-of-study', 'outcomes', 'produce', 'skills', 'voices' );

/** The most quotes the page shows. */
const WPCREDITS_STATS_VOICES_MAX = 12;

/**
 * Register the sections' stylesheet, after the hub's, which declares the two typefaces it names.
 */
function wpcredits_stats_register_style() {
	wp_register_style(
		'wpcredits-stats',
		get_theme_file_uri( 'assets/css/stats.css' ),
		array( 'wpcredits-hub' ),
		WPCREDITS_VERSION
	);
}
add_action( 'init', 'wpcredits_stats_register_style', 10 );

/**
 * The sections' stylesheet in the editor too, so a section's preview there, which is the server's own
 * markup, is drawn as the page draws it. Core gives an editor style to every post the editor opens,
 * not to one page: it changes nothing elsewhere because every rule names the page's own `wpc-stats`
 * scope. It is added after the hub's sheet (inc/hub.php), which declares the two typefaces it names.
 */
function wpcredits_stats_editor_style() {
	add_editor_style( 'assets/css/stats.css' );
}
add_action( 'after_setup_theme', 'wpcredits_stats_editor_style', 14 );

/**
 * Register the script that draws the growth chart and the map, the two libraries it draws them with,
 * Chart.js and Leaflet, at their own versions, and the script of the table under a growth chart.
 */
function wpcredits_stats_register_scripts() {
	wp_register_script( 'wpcredits-stats-chart', get_theme_file_uri( 'assets/lib/chart.umd.min.js' ), array(), '4.4.1', true );
	wp_register_style( 'wpcredits-stats-leaflet', get_theme_file_uri( 'assets/lib/leaflet/leaflet.css' ), array(), '1.9.4' );
	wp_register_script( 'wpcredits-stats-leaflet', get_theme_file_uri( 'assets/lib/leaflet/leaflet.js' ), array(), '1.9.4', true );

	// Both libraries are its dependencies, so it is printed after them and whatever defers or delays
	// scripts keeps the order: run before its library, it would leave the chart or the map empty.
	wp_register_script(
		'wpcredits-stats',
		get_theme_file_uri( 'assets/js/stats.js' ),
		array( 'wpcredits-stats-chart', 'wpcredits-stats-leaflet' ),
		WPCREDITS_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	// The script of the table under a growth chart, which the mentor impact page's chart prints too
	// (inc/mentor-impact.php). It reads no library and draws nothing.
	wp_register_script(
		'wpcredits-stats-figures',
		get_theme_file_uri( 'assets/js/stats-figures.js' ),
		array(),
		WPCREDITS_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
add_action( 'init', 'wpcredits_stats_register_scripts', 10 );

/**
 * Ask for what a section needs, when the block is about to print it.
 *
 * @param string $section One of WPCREDITS_STATS_SECTIONS. Every section takes the stylesheet; the
 *                        growth chart and the map take the script, which brings both libraries, the
 *                        growth chart takes the script of the table under it, and the map takes
 *                        Leaflet's stylesheet.
 */
function wpcredits_stats_enqueue( string $section ): void {
	if ( 'growth' === $section || 'map' === $section ) {
		wp_enqueue_script( 'wpcredits-stats' );
	}

	if ( 'growth' === $section ) {
		wp_enqueue_script( 'wpcredits-stats-figures' );
	}

	if ( 'map' === $section ) {
		wp_enqueue_style( 'wpcredits-stats-leaflet' );
	}

	wp_enqueue_style( 'wpcredits-stats' );
}

/**
 * What the WPCredits Program Manager answers, unchecked: the figures (`source` `record`), `copies`
 * while the site runs on Airtable's copies, `unavailable` when the record could not be read on this
 * request, or null when nobody answers.
 *
 * @return mixed
 */
function wpcredits_stats_answer() {
	return apply_filters( 'wpcpm_program_stats', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the WPCredits Program Manager's filter.
}

/**
 * The program's figures, as the WPCredits Program Manager answers them.
 *
 * What the filter hands over is checked, so a section only ever draws whole figures: with no plugin,
 * an older one, a site still on Airtable's copies, or anything that is not the contract, there is
 * nothing to draw.
 *
 * @return array The answer as it was handed, `source` `record`; else empty.
 */
function wpcredits_program_stats() {
	$stats = wpcredits_stats_answer();

	return wpcredits_stats_is_answer( $stats ) ? $stats : array();
}

/**
 * Whether what the filter handed over is the record's answer, whole.
 *
 * @param mixed $stats What the filter handed over.
 * @return bool
 */
function wpcredits_stats_is_answer( $stats ) {
	if ( ! is_array( $stats ) || ! isset( $stats['source'], $stats['built'] ) || 'record' !== $stats['source'] || ! is_int( $stats['built'] ) || $stats['built'] <= 0 ) {
		return false;
	}

	foreach ( array( 'scale', 'growth', 'map', 'field_of_study', 'produce', 'outcomes' ) as $part ) {
		if ( ! isset( $stats[ $part ] ) || ! is_array( $stats[ $part ] ) ) {
			return false;
		}
	}

	return wpcredits_stats_are_counts( $stats['scale'], array( 'in_program', 'joined', 'countries' ) )
		&& wpcredits_stats_are_counts( $stats['produce'], array( 'first_contributions', 'sites', 'teams' ) )
		&& wpcredits_stats_is_growth( $stats['growth'] )
		&& wpcredits_stats_is_map( $stats['map'] )
		&& wpcredits_stats_are_fields( $stats['field_of_study'] )
		&& wpcredits_stats_are_outcomes( $stats['outcomes'] );
}

/**
 * Why no figures are drawn, in words for an Administrator: the record could not be read, or its answer
 * is not one this theme can draw. A visitor is never told, and nobody is while there is no answer to
 * expect, with no plugin or on Airtable's copies.
 *
 * @param mixed $answer           What wpcredits_stats_answer() answers.
 * @param bool  $is_administrator Whether the reader is an Administrator.
 * @return string The line, not escaped; '' when there is nothing to say.
 */
function wpcredits_stats_why_not_drawn( $answer, bool $is_administrator ): string {
	$source = is_array( $answer ) && isset( $answer['source'] ) ? $answer['source'] : '';

	if ( ! $is_administrator ) {
		return '';
	}

	if ( 'unavailable' === $source ) {
		return __( 'Program figures are not drawn: the WPCredits Program Manager could not read the record just now.', 'wpcredits-theme' );
	}

	if ( 'record' === $source && ! wpcredits_stats_is_answer( $answer ) ) {
		return __( 'Program figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read.', 'wpcredits-theme' );
	}

	return '';
}

/**
 * Whether the line of wpcredits_stats_why_not_drawn() is still to be printed on this page. Asking takes
 * the turn: the first block that has the line prints it, and the blocks after it do not.
 *
 * @return bool
 */
function wpcredits_stats_take_notice_turn(): bool {
	static $taken = false;

	$free  = ! $taken;
	$taken = true;

	return $free;
}

/**
 * Whether each of these keys holds a count, a whole number of zero or more.
 *
 * @param mixed $set  The array to look in.
 * @param array $keys The keys.
 * @return bool
 */
function wpcredits_stats_are_counts( $set, array $keys ) {
	foreach ( $keys as $key ) {
		if ( ! isset( $set[ $key ] ) || ! is_int( $set[ $key ] ) || $set[ $key ] < 0 ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether this is a list: an array with the keys 0 up in order, so that it encodes as a JSON array for
 * the chart's and the map's scripts. An empty array is one. PHP 7.4 has no array_is_list().
 *
 * @param mixed $value The value.
 * @return bool
 */
function wpcredits_stats_is_list( $value ) {
	return is_array( $value ) && ( array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) );
}

/**
 * Whether this is a list of strings.
 *
 * @param mixed $values The list.
 * @return bool
 */
function wpcredits_stats_are_strings( $values ) {
	return wpcredits_stats_is_list( $values ) && count( $values ) === count( array_filter( $values, 'is_string' ) );
}

/**
 * Whether the growth chart's four lists are there, of one length: the months, and a count for each.
 *
 * @param array $growth The `growth` part.
 * @return bool
 */
function wpcredits_stats_is_growth( array $growth ) {
	if ( ! isset( $growth['months'] ) || ! wpcredits_stats_are_strings( $growth['months'] ) ) {
		return false;
	}

	foreach ( array( 'joined', 'graduated', 'cumulative' ) as $key ) {
		if ( ! isset( $growth[ $key ] ) || ! wpcredits_stats_is_list( $growth[ $key ] ) || count( $growth[ $key ] ) !== count( $growth['months'] )
			|| ! wpcredits_stats_are_counts( $growth[ $key ], array_keys( $growth[ $key ] ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether the map's markers are each a place with its institutions, and the skipped places are names.
 *
 * @param array $map The `map` part.
 * @return bool
 */
function wpcredits_stats_is_map( array $map ) {
	if ( ! isset( $map['markers'], $map['skipped'] ) || ! wpcredits_stats_is_list( $map['markers'] ) || ! wpcredits_stats_are_strings( $map['skipped'] ) ) {
		return false;
	}

	foreach ( $map['markers'] as $marker ) {
		if ( ! is_array( $marker ) || ! isset( $marker['city'], $marker['country'], $marker['lat'], $marker['lng'], $marker['institutions'] )
			|| ! is_string( $marker['city'] ) || ! is_string( $marker['country'] )
			|| ! ( is_int( $marker['lat'] ) || is_float( $marker['lat'] ) ) || ! ( is_int( $marker['lng'] ) || is_float( $marker['lng'] ) )
			// NAN and INF are floats that wp_json_encode() cannot write for the map's script.
			|| ! is_finite( $marker['lat'] ) || ! is_finite( $marker['lng'] )
			|| ! wpcredits_stats_are_strings( $marker['institutions'] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether the fields of study are a list, each with a name and its two counts. The number of its students
 * may be missing: an older answer does not hold it.
 *
 * @param array $fields The `field_of_study` part.
 * @return bool
 */
function wpcredits_stats_are_fields( array $fields ) {
	if ( ! wpcredits_stats_is_list( $fields ) ) {
		return false;
	}

	foreach ( $fields as $field ) {
		if ( ! is_array( $field ) || ! isset( $field['name'] ) || ! is_string( $field['name'] ) || ! wpcredits_stats_are_counts( $field, array_merge( array( 'in_program', 'graduated' ), array_key_exists( 'students', $field ) ? array( 'students' ) : array() ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Whether the outcomes are two counts, four shares of 0 to 100 and a rating of 0 to 5, where each
 * share and the rating may be null, a figure that is not published.
 *
 * @param array $outcomes The `outcomes` part.
 * @return bool
 */
function wpcredits_stats_are_outcomes( array $outcomes ) {
	if ( ! wpcredits_stats_are_counts( $outcomes, array( 'graduates', 'repeat_total' ) ) ) {
		return false;
	}

	foreach ( array( 'graduated_pct', 'recommend_pct', 'keep_pct', 'repeat_pct' ) as $key ) {
		if ( ! array_key_exists( $key, $outcomes ) ) {
			return false;
		}

		$share = $outcomes[ $key ];

		if ( null !== $share && ( ! is_int( $share ) || $share < 0 || $share > 100 ) ) {
			return false;
		}
	}

	if ( ! array_key_exists( 'impact', $outcomes ) ) {
		return false;
	}

	$impact = $outcomes['impact'];

	return null === $impact || ( ( is_int( $impact ) || is_float( $impact ) ) && $impact >= 0 && $impact <= 5 );
}

/**
 * The students' quotes: the ones the theme ships, as the `wpcredits_stats_voices` filter leaves them,
 * cleaned by the rules the WPCredits-Tracker cleans them by. A row without a quote is dropped, a
 * country code is two capital letters or nothing, a language is a short tag or nothing, and at most
 * WPCREDITS_STATS_VOICES_MAX rows are kept.
 *
 * @return array Each `array( 'q', 'who', 'country', 'cc', 'lang' )`.
 */
function wpcredits_stats_voices() {
	$file = get_theme_file_path( 'assets/data/stats-voices.json' );
	$rows = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	/**
	 * The students' quotes on the stats page, before they are cleaned.
	 *
	 * @param mixed $rows The quotes the theme ships.
	 */
	$rows   = apply_filters( 'wpcredits_stats_voices', $rows );
	$voices = array();

	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$text = array();

		foreach ( array( 'q', 'who', 'country', 'cc', 'lang' ) as $key ) {
			$value        = isset( $row[ $key ] ) && is_string( $row[ $key ] ) ? $row[ $key ] : '';
			$text[ $key ] = trim( 'q' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
		}

		if ( '' === $text['q'] ) {
			continue;
		}

		$cc   = strtoupper( $text['cc'] );
		$lang = strtolower( $text['lang'] );

		$text['cc']   = preg_match( '/^[A-Z]{2}$/', $cc ) ? $cc : '';
		$text['lang'] = preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $lang ) ? $lang : '';
		$voices[]     = $text;

		if ( count( $voices ) >= WPCREDITS_STATS_VOICES_MAX ) {
			break;
		}
	}

	return $voices;
}

/**
 * The words a growth chart prints on its canvas: its series' names, which a tooltip shows, and the
 * titles of its two axes. A canvas cannot be translated where it is drawn, so the server looks the words
 * up and hands them over with the chart's lists, and the script holds no word of its own. The mentor
 * impact page's chart (inc/mentor-impact.php) takes its words here too, so the two charts' axes read
 * alike.
 *
 * @param array $series The key of a series in the lists the script is handed => its name, as the
 *                      chart's legend prints it; not escaped.
 * @return array The names, then `perMonth` and `runningTotal`, the two axes' titles; not escaped.
 */
function wpcredits_stats_chart_words( array $series ): array {
	return $series + array(
		'perMonth'     => _x( 'per month', 'the title of a chart\'s axis: a count for each month', 'wpcredits-theme' ),
		'runningTotal' => _x( 'cumulative', 'the title of a chart\'s axis: the running total', 'wpcredits-theme' ),
	);
}

/**
 * The attribute that hands a section's script its figures: the growth chart's series with the words
 * the chart prints, or the map's markers, and nothing else of the answer. Both are built key by key, so
 * a key the plugin adds later is not made public by this theme.
 *
 * @param string $section One of WPCREDITS_STATS_SECTIONS.
 * @param array  $stats   The figures, as wpcredits_program_stats() answers them; not empty.
 * @return string The attribute, escaped, with its leading space; '' for a section with nothing to draw
 *                in the browser, and for a growth chart with no month yet.
 */
function wpcredits_stats_data_attribute( $section, array $stats ) {
	if ( 'growth' === $section && $stats['growth']['months'] ) {
		$name = 'data-growth';
		$part = array(
			'months'     => $stats['growth']['months'],
			'joined'     => $stats['growth']['joined'],
			'graduated'  => $stats['growth']['graduated'],
			'cumulative' => $stats['growth']['cumulative'],
			'words'      => wpcredits_stats_chart_words(
				array(
					'joined'     => __( 'Joined', 'wpcredits-theme' ),
					'graduated'  => __( 'Graduated', 'wpcredits-theme' ),
					'cumulative' => __( 'Cumulative joined', 'wpcredits-theme' ),
				)
			),
		);
	} elseif ( 'map' === $section ) {
		$name = 'data-markers';
		$part = array_map(
			static function ( array $marker ) {
				return array(
					'city'         => $marker['city'],
					'country'      => $marker['country'],
					'lat'          => $marker['lat'],
					'lng'          => $marker['lng'],
					'institutions' => $marker['institutions'],
				);
			},
			$stats['map']['markers']
		);
	} else {
		return '';
	}

	// esc_attr() leaves an entity that is already spelled, which the browser would decode inside the
	// JSON: with each "&" written as \u0026, a name stays as it is written and the JSON stays whole.
	return ' ' . $name . '="' . esc_attr( wp_json_encode( $part, JSON_HEX_AMP ) ) . '"';
}

/**
 * A section's inner markup.
 *
 * @param string $section One of WPCREDITS_STATS_SECTIONS.
 * @param array  $stats   The figures, as wpcredits_program_stats() answers them; not empty.
 * @return string Escaped markup; '' for a section it does not know.
 */
function wpcredits_stats_section_html( $section, array $stats ) {
	switch ( $section ) {
		case 'updated':
			return wpcredits_stats_updated_html( $stats['built'] );
		case 'scale':
			return wpcredits_stats_scale_html( $stats['scale'] );
		case 'growth':
			return wpcredits_stats_growth_html( $stats['growth'] );
		case 'map':
			return wpcredits_stats_map_html();
		case 'field-of-study':
			return wpcredits_stats_field_of_study_html( $stats['field_of_study'] );
		case 'outcomes':
			return wpcredits_stats_outcomes_html( $stats['outcomes'] );
		case 'produce':
			return wpcredits_stats_produce_html( $stats['produce'] );
		case 'skills':
			return wpcredits_stats_skills_html();
		case 'voices':
			return wpcredits_stats_voices_html( wpcredits_stats_voices() );
	}

	return '';
}

/**
 * The line that says how fresh the figures are.
 *
 * @param int $built The Unix time the figures were counted.
 * @return string
 */
function wpcredits_stats_updated_html( $built ) {
	$time = '<time datetime="' . esc_attr( wp_date( 'Y-m-d', $built ) ) . '">'
		. esc_html( wp_date( (string) get_option( 'date_format', 'F j, Y' ), $built ) )
		. '</time>';

	/* translators: %s: the date the figures were counted. */
	$line = sprintf( esc_html__( 'Figures last updated on %s.', 'wpcredits-theme' ), $time );

	return '<p class="wpc-stats-updated">' . $line . '</p>';
}

/**
 * A number as text with a decimal point. Before PHP 8.0 a float turned into a string takes the decimal
 * mark of the server's locale, and a comma breaks the donut's lengths.
 *
 * @param int|float $number The number.
 * @return string
 */
function wpcredits_stats_number( $number ): string {
	return str_replace( localeconv()['decimal_point'], '.', (string) $number );
}

/**
 * A card: its figure and what the figure counts.
 *
 * @param string $figure The figure's escaped markup.
 * @param string $label  The label, escaped.
 * @param string $more   Escaped markup under the label.
 * @param string $extra  A further class of the card's.
 * @return string
 */
function wpcredits_stats_card_html( $figure, $label, $more = '', $extra = '' ) {
	return '<div class="card' . ( '' === $extra ? '' : ' ' . esc_attr( $extra ) ) . '"><div class="num">' . $figure . '</div><div class="lbl">' . $label . '</div>' . $more . '</div>';
}

/**
 * Scale and momentum.
 *
 * @param array $scale The `scale` part.
 * @return string
 */
function wpcredits_stats_scale_html( array $scale ) {
	return '<div class="act-label">' . esc_html__( 'Scale & momentum', 'wpcredits-theme' ) . '</div>'
		. '<div class="cards">'
		. wpcredits_stats_card_html( esc_html( $scale['in_program'] ), esc_html__( 'Students currently in the program', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( $scale['joined'] ), esc_html__( 'Students who have joined to date', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( $scale['countries'] ), esc_html__( 'Countries', 'wpcredits-theme' ) )
		. '</div>';
}

/**
 * The growth chart's container: the frame a script draws the chart in, and under it the chart's
 * figures as a table.
 *
 * @param array $growth The `growth` part.
 * @return string
 */
function wpcredits_stats_growth_html( array $growth ) {
	return '<div class="chart-container">'
		. '<h3>' . esc_html__( 'How the program is growing', 'wpcredits-theme' ) . '</h3>'
		. '<div class="chart-sub">' . esc_html__( 'Students joining and graduating, month by month', 'wpcredits-theme' ) . '</div>'
		. '<div class="chart-legend">'
		. '<span><i class="is-joined"></i>' . esc_html__( 'Joined', 'wpcredits-theme' ) . '</span>'
		. '<span><i class="is-graduated"></i>' . esc_html__( 'Graduated', 'wpcredits-theme' ) . '</span>'
		. '<span><i class="is-line is-cumulative"></i>' . esc_html__( 'Cumulative joined', 'wpcredits-theme' ) . '</span>'
		. '</div>'
		. '<div class="chart-canvas"><canvas class="wpct-growth" role="img" aria-label="' . esc_attr__( 'Bar chart of students joining and graduating each month, with a line for everyone who has joined to date.', 'wpcredits-theme' ) . '"></canvas></div>'
		. wpcredits_stats_figures_html(
			__( 'Students joining and graduating, month by month', 'wpcredits-theme' ),
			$growth['months'],
			array(
				array( __( 'Joined', 'wpcredits-theme' ), $growth['joined'] ),
				array( __( 'Graduated', 'wpcredits-theme' ), $growth['graduated'] ),
				array( __( 'Cumulative joined', 'wpcredits-theme' ), $growth['cumulative'] ),
			)
		)
		. '</div>';
}

/**
 * A chart's figures as a table, folded under the chart until a reader opens it: a row a month, in the
 * chart's order, and a column a series.
 *
 * A chart drawn on a canvas tells a screen reader what it depicts and nothing more, and it shows a
 * month's numbers only under a pointer or a finger. The table says them in text, to anyone: it is the
 * browser's own fold-out, so it opens with the keyboard and without a script, and it is there when the
 * chart's library did not arrive. The mentor impact page's chart (inc/mentor-impact.php) prints its
 * table here too. In a frame too narrow for the table, each month is drawn as a block.
 *
 * @param string $caption What the table holds, for a screen reader; not escaped. It names the table's
 *                        frame too.
 * @param array  $months  The chart's months, each `YYYY-MM`.
 * @param array  $series  The columns, in order: each a name, not escaped, and that series' counts, one
 *                        for each month.
 * @return string Escaped markup; '' with no month or no series, and with lists that do not match.
 */
function wpcredits_stats_figures_html( string $caption, array $months, array $series ): string {
	// Both pages hand over lists their own checks have passed (wpcredits_stats_is_growth(),
	// wpcredits_mentor_impact_is_growth()). The table asks the same of them itself, and of the series
	// too. A count that is missing would be printed as a 0 the chart does not draw. A month that is no
	// text would stop the page. Months that are no plain list, numbered from zero as the counts are,
	// would put a count beside a month it does not belong to. A table that cannot be right is not
	// printed, and neither is one with no month or no series.
	if ( ! $months || ! $series || ! wpcredits_stats_are_strings( $months ) ) {
		return '';
	}

	foreach ( $series as $column ) {
		// A series is a pair: its name, which is text, and its counts.
		if ( ! is_array( $column ) || ! isset( $column[0], $column[1] ) || ! is_string( $column[0] ) ) {
			return '';
		}

		if ( ! wpcredits_stats_is_list( $column[1] ) || count( $column[1] ) !== count( $months ) || ! wpcredits_stats_are_counts( $column[1], array_keys( $column[1] ) ) ) {
			return '';
		}
	}

	// Every part of the table names its role, though it is the role the element has anyway and a
	// browser needs no telling while the table is drawn as a table. Drawn as blocks
	// (assets/css/stats.css), a table can lose its meaning for a screen reader in some browsers, as
	// a list does that is drawn without its markers. A role written in the markup does not depend
	// on the drawing. It is there to let a reader still go through the figures by row and by column.
	$head = '<th scope="col" role="columnheader">' . esc_html__( 'Month', 'wpcredits-theme' ) . '</th>';

	foreach ( $series as $column ) {
		$head .= '<th scope="col" role="columnheader">' . esc_html( $column[0] ) . '</th>';
	}

	$rows = '';

	foreach ( $months as $at => $month ) {
		$name  = wpcredits_stats_month_name( $month );
		$short = wpcredits_stats_month_name( $month, true );

		// A month is written in two forms where they differ. Its full name is the one a screen reader
		// is read on every screen. The short one is for the eye alone: a phone shows it in place of
		// the full name, which has no room there beside three counts (assets/css/stats.css).
		if ( $short !== $name ) {
			$name = '<span class="chart-figures-month">' . esc_html( $name ) . '</span>'
				. '<span class="chart-figures-month-short" aria-hidden="true">' . esc_html( $short ) . '</span>';
		} else {
			$name = esc_html( $name );
		}

		$rows .= '<tr role="row"><th scope="row" role="rowheader">' . $name . '</th>';

		// A count carries its column's name, as text of its own before the count. In a frame the
		// table does not fit in, each month is drawn as a block, a count a line, and the name stands
		// at the line's start (assets/css/stats.css); while the table is a table the name is not
		// there at all. It is the column's own heading, so no other word is needed. It is text in
		// the page and not text a stylesheet writes, which some screen readers pass over and which
		// the browser's page search does not find.
		foreach ( $series as $column ) {
			$rows .= '<td role="cell"><span class="chart-figures-label">' . esc_html( $column[0] ) . '</span> ' . esc_html( number_format_i18n( $column[1][ $at ] ) ) . '</td>';
		}

		$rows .= '</tr>';
	}

	// The table stands in a frame of its own. On a screen narrower than the table can be, or in a
	// language of longer words, the table's script has each month drawn as a block, so nothing is cut
	// off at the frame's edge (assets/js/stats-figures.js, assets/css/stats.css). Without the script
	// the table moves sideways inside the frame and the card stays whole. For that reader the frame
	// is a stop of the keyboard, with a name a screen reader says: Chrome and Firefox let the keyboard
	// into a frame that moves by themselves, and Safari does not, so without the stop a reader there
	// could open the table and not reach its last column. The name is the chart's own caption and not
	// the fold's words again, so those are not said twice, and two charts on one page have frames of
	// two names. While the table is folded the stylesheet keeps the frame out of the keyboard's way.
	// Where nothing is wider than the frame there is nothing to move, so the script takes the stop
	// away there. It is printed here as a stop, so a reader without the script can always move a
	// wide table.
	return '<details class="chart-figures"><summary>' . esc_html__( 'Figures as a table', 'wpcredits-theme' ) . '</summary>'
		. '<div class="chart-figures-scroll" role="region" aria-label="' . esc_attr( $caption ) . '" tabindex="0">'
		. '<table role="table"><caption class="screen-reader-text">' . esc_html( $caption ) . '</caption>'
		. '<thead role="rowgroup"><tr role="row">' . $head . '</tr></thead><tbody role="rowgroup">' . $rows . '</tbody></table></div></details>';
}

/**
 * A chart's month as a reader says it: "October 2026" for `2026-10`, in the site's language. Its short
 * form, "Oct 2026", is for a screen with no room for the long one.
 *
 * @param string $month A month of a chart.
 * @param bool   $short Whether the short form is asked for.
 * @return string The month in words, not escaped; a value of another form as it is.
 */
function wpcredits_stats_month_name( string $month, bool $short = false ): string {
	// A year below 1000 is no year of the program, and PHP would read one below 100 as another year.
	if ( ! preg_match( '/^([1-9]\d{3})-(0[1-9]|1[0-2])$/D', $month, $parts ) ) {
		return $month;
	}

	// Noon on the 15th is in the same month wherever the site keeps its clock.
	$noon = gmmktime( 12, 0, 0, (int) $parts[2], 15, (int) $parts[1] );

	if ( $short ) {
		/* translators: a month and its year in a chart's table on a narrow screen, as PHP's date() writes them: "M Y" is "Oct 2026". */
		return (string) wp_date( __( 'M Y', 'wpcredits-theme' ), $noon );
	}

	/* translators: a month and its year in a chart's table, as PHP's date() writes them: "F Y" is "October 2026". */
	return (string) wp_date( __( 'F Y', 'wpcredits-theme' ), $noon );
}

/**
 * The map's container.
 *
 * @return string
 */
function wpcredits_stats_map_html() {
	return '<div class="chart-container"><h3>' . esc_html__( 'Where our partners are', 'wpcredits-theme' ) . '</h3>'
		. '<div class="chart-sub">' . esc_html__( 'Partner institutions around the world', 'wpcredits-theme' ) . '</div>'
		. '<div class="wpct-map"></div></div>';
}

/**
 * The fields of study: a ring of each field's share, and its legend, the largest first.
 *
 * @param array $fields The `field_of_study` part.
 * @return string
 */
function wpcredits_stats_field_of_study_html( array $fields ) {
	// A fixed list, so only these values can reach a style or stroke attribute; a name is text from a form.
	$colors = array(
		'Technology & Engineering'           => '#3858E9',
		'Design & Creative Media'            => '#6B4E9E',
		'Languages, Communication & Writing' => '#2F7D5B',
		'Education & Learning'               => '#2A7B8C',
		'Business, Marketing & Management'   => '#B07A22',
		'Humanities & Social Sciences'       => '#C0563A',
		'Arts & Architecture'                => '#A34568',
		'Natural Sciences & Mathematics'     => '#6E7B36',
		'Health & Medicine'                  => '#4E7A9E',
		'Unspecified'                        => '#979aa1',
	);

	// The students of a field are more than those in the program and the graduates together, as some have left, and
	// a graduate on a new track is in both.
	$sum = static function ( array $field ) {
		return isset( $field['students'] ) ? $field['students'] : $field['in_program'] + $field['graduated'];
	};

	usort(
		$fields,
		static function ( $a, $b ) use ( $sum ) {
			// By name on a tie: PHP 7.4's sort does not keep the order the rows came in.
			return $sum( $b ) - $sum( $a ) ? $sum( $b ) - $sum( $a ) : strcmp( $a['name'], $b['name'] );
		}
	);

	$total  = array_sum( array_map( $sum, $fields ) );
	$around = 2 * M_PI * 70;
	$offset = 0;
	$ring   = '';
	$legend = '';

	foreach ( $fields as $field ) {
		$count = $sum( $field );
		$color = isset( $colors[ $field['name'] ] ) ? $colors[ $field['name'] ] : '#979aa1';

		if ( $count ) {
			$length  = $around * $count / $total;
			$ring   .= '<circle cx="90" cy="90" r="70" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="24" stroke-dasharray="' . esc_attr( wpcredits_stats_number( $length ) . ' ' . wpcredits_stats_number( $around - $length ) ) . '" stroke-dashoffset="' . esc_attr( wpcredits_stats_number( 0 - $offset ) ) . '" transform="rotate(-90 90 90)"/>';
			$offset += $length;
		}

		$note = '';

		if ( $field['graduated'] > 0 ) {
			/* translators: %s: how many students of a field of study have graduated. */
			$note = ' <small>(' . sprintf( esc_html__( '%s graduated', 'wpcredits-theme' ), esc_html( $field['graduated'] ) ) . ')</small>';
		}

		$legend .= '<li><span class="fos-dot" style="background:' . esc_attr( $color ) . '"></span><span class="fos-name">' . esc_html( $field['name'] ) . '</span>'
			. '<span class="fos-count">' . esc_html( $count ) . ' <small>(' . esc_html( $total ? (int) round( $count / $total * 100 ) : 0 ) . '%)</small>' . $note . '</span></li>';
	}

	return '<div class="chart-container"><h3>' . esc_html__( 'Who\'s joining us', 'wpcredits-theme' ) . '</h3>'
		. '<div class="chart-sub">' . esc_html__( 'The academic backgrounds students bring', 'wpcredits-theme' ) . '</div>'
		. '<div class="wpct-fos"><div class="fos"><div class="fos-ring"><svg viewBox="0 0 180 180" aria-hidden="true">' . $ring . '</svg>'
		. '<div class="fos-total"><b>' . esc_html( $total ) . '</b><span>' . esc_html__( 'Students', 'wpcredits-theme' ) . '</span></div></div>'
		. '<ul class="fos-list">' . $legend . '</ul></div></div></div>';
}

/**
 * Outcomes and quality. A figure that is not published reads "-".
 *
 * @param array $outcomes The `outcomes` part.
 * @return string
 */
function wpcredits_stats_outcomes_html( array $outcomes ) {
	$share = static function ( $value ) {
		return null === $value ? '-' : esc_html( $value . '%' );
	};

	$impact = null === $outcomes['impact'] ? '-' : esc_html( wpcredits_stats_number( $outcomes['impact'] ) ) . '<span class="num-of">/5</span>';
	$of     = '';

	if ( $outcomes['repeat_total'] ) {
		/* translators: %s: how many schools have been in the program long enough to return. */
		$line = _n( 'of the %s school with us long enough to return', 'of the %s schools with us long enough to return', $outcomes['repeat_total'], 'wpcredits-theme' );
		$of   = '<div class="act-sub">' . sprintf( esc_html( $line ), esc_html( $outcomes['repeat_total'] ) ) . '</div>';
	}

	return '<div class="act-label">' . esc_html__( 'Outcomes & quality', 'wpcredits-theme' ) . '</div>'
		. '<div class="cards cards-outcomes">'
		. wpcredits_stats_card_html( $share( $outcomes['graduated_pct'] ), esc_html__( 'Graduated from the program', 'wpcredits-theme' ), '', 'hl' )
		. wpcredits_stats_card_html( esc_html( $outcomes['graduates'] ), esc_html__( 'Graduates to date', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( $impact, esc_html__( 'How impactful graduates rate their contributions', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( $share( $outcomes['recommend_pct'] ), esc_html__( 'Graduates who would recommend the program', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( $share( $outcomes['keep_pct'] ), esc_html__( 'Graduates who plan to keep contributing to WordPress', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( $share( $outcomes['repeat_pct'] ), esc_html__( 'Schools that have run more than one cohort', 'wpcredits-theme' ), $of )
		. '</div>';
}

/**
 * What students produce.
 *
 * @param array $produce The `produce` part.
 * @return string
 */
function wpcredits_stats_produce_html( array $produce ) {
	return '<div class="act-label">' . esc_html__( 'What students produce', 'wpcredits-theme' ) . '</div>'
		. '<div class="cards">'
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $produce['first_contributions'] ) ), esc_html__( 'First contributions made', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( number_format_i18n( $produce['sites'] ) ), esc_html__( 'WordPress sites created', 'wpcredits-theme' ) )
		. wpcredits_stats_card_html( esc_html( $produce['teams'] ), esc_html__( 'WordPress teams contributed to', 'wpcredits-theme' ) )
		. '</div>';
}

/**
 * The skills students build: words only, no figures.
 *
 * @return string
 */
function wpcredits_stats_skills_html() {
	$chips = static function ( array $skills ) {
		return '<div class="skills-chips"><span class="skill">' . implode( '</span><span class="skill">', $skills ) . '</span></div>';
	};

	return '<div class="act-label">' . esc_html__( 'Skills unlocked', 'wpcredits-theme' ) . '</div>'
		. '<div class="chart-container skills">'
		. '<div class="chart-sub">' . esc_html__( 'Technical and transferable skills students build through real open-source work.', 'wpcredits-theme' ) . '</div>'
		. '<div class="skills-grid">'
		. '<div><div class="skills-head">' . esc_html__( 'Technical', 'wpcredits-theme' ) . '</div>'
		. $chips(
			array(
				esc_html__( 'Website building & customization', 'wpcredits-theme' ),
				esc_html__( 'Localization & translation', 'wpcredits-theme' ),
				esc_html__( 'Design & visual media', 'wpcredits-theme' ),
				esc_html__( 'Content & documentation', 'wpcredits-theme' ),
				esc_html__( 'Quality, testing & accessibility', 'wpcredits-theme' ),
			)
		)
		. '</div>'
		. '<div class="skills-transferable"><div class="skills-head">' . esc_html__( 'Transferable', 'wpcredits-theme' ) . '</div>'
		. $chips(
			array(
				esc_html__( 'Open-source collaboration, tools & workflow', 'wpcredits-theme' ),
				esc_html__( 'Professional communication', 'wpcredits-theme' ),
				esc_html__( 'Project & time management', 'wpcredits-theme' ),
				esc_html__( 'Giving & receiving feedback', 'wpcredits-theme' ),
				esc_html__( 'Public speaking & community participation', 'wpcredits-theme' ),
			)
		)
		. '</div>'
		. '</div>'
		. '</div>';
}

/**
 * What students say: each quote with who said it and their country.
 *
 * @param array $voices As wpcredits_stats_voices() answers them.
 * @return string '' when there are none.
 */
function wpcredits_stats_voices_html( array $voices ) {
	if ( ! $voices ) {
		return '';
	}

	$figures = '';

	foreach ( $voices as $voice ) {
		$tag = '';

		if ( '' !== $voice['country'] ) {
			$flag = '';

			if ( '' !== $voice['cc'] ) {
				// The flag is the code's two letters as regional indicators. It is decoration: the country's
				// name is spelled out beside it, so a screen reader is told to skip it.
				$flag = '<span class="voice-flag" aria-hidden="true">&#' . ( 0x1F1E6 + ord( $voice['cc'][0] ) - 65 ) . ';&#' . ( 0x1F1E6 + ord( $voice['cc'][1] ) - 65 ) . ';</span>';
			}

			$tag = '<span class="voice-tag">' . $flag . esc_html( $voice['country'] ) . '</span>';
		}

		$figures .= '<figure class="voice"><blockquote class="voice-q"' . ( '' !== $voice['lang'] ? ' lang="' . esc_attr( $voice['lang'] ) . '"' : '' ) . '>“' . esc_html( $voice['q'] ) . '”</blockquote>'
			. '<figcaption class="voice-meta"><span>' . esc_html( $voice['who'] ) . '</span>' . $tag . '</figcaption></figure>';
	}

	return '<h3>' . esc_html__( 'What students say', 'wpcredits-theme' ) . '</h3>'
		. '<p class="voices-sub">' . esc_html__( 'In students’ own words, shared with their consent.', 'wpcredits-theme' ) . '</p>'
		. '<div class="voices-grid">' . $figures . '</div>';
}
