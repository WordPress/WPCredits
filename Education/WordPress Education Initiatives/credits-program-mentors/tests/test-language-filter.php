<?php
/**
 * Language filter alias folding tests (WPCredits#319).
 *
 * Verifies that language synonyms (e.g. Bangla and Bengali) fold into one
 * dropdown option and filter token while leaving card display values intact.
 *
 * @package CreditsProgramMentors
 */

// Load the plugin classes under test, in load order, before the fixtures run.
require_once __DIR__ . '/../includes/class-credprme-settings.php';
require_once __DIR__ . '/../includes/class-credprme-avatars.php';
require_once __DIR__ . '/../includes/class-credprme-map.php';
require_once __DIR__ . '/../includes/class-credprme-source.php';
require_once __DIR__ . '/../includes/class-credprme-shortcode.php';

$GLOBALS['credprme_options'][ CREDPRME_Settings::OPTION_KEY ] = array(
	'source'   => 'site',
	'show_map' => false,
);

$shortcode = new CREDPRME_Shortcode();

/**
 * Extract the <select data-credprme-filter="language"> inner HTML.
 *
 * @param string $html Rendered directory markup.
 * @return string
 */
function credprme_test_language_select( $html ) {
	if ( preg_match( '/<select[^>]*data-credprme-filter="language"[^>]*>(.*?)<\/select>/s', $html, $m ) ) {
		return $m[1];
	}
	return '';
}

/*
 * 1. Bangla and Bengali collapse into a single "Bengali" dropdown option,
 *    and cards for both carry data-languages containing "|bengali|".
 */
remove_all_filters( CREDPRME_Source::SITE_FILTER );
remove_all_filters( 'credprme_language_aliases' );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Mentor One',
				'country'   => 'Bangladesh',
				'languages' => array( 'Bangla', 'English' ),
			),
			array(
				'name'      => 'Mentor Two',
				'country'   => 'India',
				'languages' => array( 'Bengali' ),
			),
			array(
				'name'      => 'Mentor Three',
				'country'   => 'Bangladesh',
				'languages' => array( 'Bangla', 'Bengali' ),
			),
		);
	}
);

$html        = $shortcode->render( array( 'map' => 'no' ) );
$lang_select = credprme_test_language_select( $html );

t_eq( substr_count( $lang_select, '<option value="bengali">Bengali</option>' ), 1, 'Language dropdown has one Bengali option' );
t_eq( substr_count( $lang_select, 'value="bangla"' ), 0, 'Language dropdown omits duplicate bangla option' );
t_eq( substr_count( $lang_select, '<option value="english">English</option>' ), 1, 'Other languages remain listed once' );
t_eq( substr_count( $html, 'data-languages="|bengali|english|"' ), 1, 'Bangla mentor emits bengali filter token' );
t_eq( substr_count( $html, 'data-languages="|bengali|"' ), 2, 'Bengali and Bangla+Bengali mentors emit deduplicated bengali token' );
t_ok( false === strpos( $html, '<span class="credprme-tag">Bangla</span>' ), 'Card tags show Bangla as Bengali' );
t_ok( false !== strpos( $html, '<span class="credprme-tag">Bengali</span>' ), 'Card tags show Bengali' );

/*
 * 2. Table layout uses the same folded language tokens.
 */
$table_html = $shortcode->render(
	array(
		'layout' => 'table',
		'map'    => 'no',
	)
);
t_eq( substr_count( $table_html, 'data-languages="|bengali|english|"' ), 1, 'Table row for Bangla mentor emits bengali token' );
t_eq( substr_count( $table_html, 'data-languages="|bengali|"' ), 2, 'Table rows for Bengali and Bangla+Bengali mentors emit deduplicated token' );

/*
 * 3. When only Bangla and Bengali appear across mentors, the Language filter
 *    hides itself because there is only one unique language to pick from.
 */
remove_all_filters( CREDPRME_Source::SITE_FILTER );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Mentor One',
				'country'   => 'Bangladesh',
				'languages' => array( 'Bangla' ),
			),
			array(
				'name'      => 'Mentor Two',
				'country'   => 'India',
				'languages' => array( 'Bengali' ),
			),
		);
	}
);

$single_lang_html = $shortcode->render( array( 'map' => 'no' ) );
t_eq( credprme_test_language_select( $single_lang_html ), '', 'Language dropdown is omitted when Bangla and Bengali fold into one choice' );

/*
 * 4. Shortcode language="..." attribute matches across Bangla <-> Bengali
 *    while preserving substring fallback for unaliased multi-word names.
 */
remove_all_filters( CREDPRME_Source::SITE_FILTER );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Mentor Bangla',
				'languages' => array( 'Bangla' ),
			),
			array(
				'name'      => 'Mentor Bengali',
				'languages' => array( 'Bengali' ),
			),
			array(
				'name'      => 'Mentor Arabic',
				'languages' => array( 'Modern Standard Arabic' ),
			),
			array(
				'name'      => 'Mentor French',
				'languages' => array( 'French' ),
			),
		);
	}
);

$by_bengali = $shortcode->render(
	array(
		'language' => 'Bengali',
		'filters'  => 'no',
		'map'      => 'no',
	)
);
t_ok( false !== strpos( $by_bengali, 'Mentor Bangla' ), 'Shortcode language="Bengali" includes Bangla mentor' );
t_ok( false !== strpos( $by_bengali, 'Mentor Bengali' ), 'Shortcode language="Bengali" includes Bengali mentor' );
t_ok( false === strpos( $by_bengali, 'Mentor French' ), 'Shortcode language="Bengali" excludes French mentor' );

$by_bangla = $shortcode->render(
	array(
		'language' => 'Bangla',
		'filters'  => 'no',
		'map'      => 'no',
	)
);
t_ok( false !== strpos( $by_bangla, 'Mentor Bangla' ), 'Shortcode language="Bangla" includes Bangla mentor' );
t_ok( false !== strpos( $by_bangla, 'Mentor Bengali' ), 'Shortcode language="Bangla" includes Bengali mentor' );
t_ok( false === strpos( $by_bangla, 'Mentor French' ), 'Shortcode language="Bangla" excludes French mentor' );

$by_arabic = $shortcode->render(
	array(
		'language' => 'Arabic',
		'filters'  => 'no',
		'map'      => 'no',
	)
);
t_ok( false !== strpos( $by_arabic, 'Mentor Arabic' ), 'Shortcode language="Arabic" preserves substring matching' );
t_ok( false === strpos( $by_arabic, 'Mentor Bangla' ), 'Shortcode language="Arabic" excludes unrelated mentors' );

/*
 * 5. Filter credprme_language_aliases normalizes case and lets sites extend aliases.
 */
add_filter(
	'credprme_language_aliases',
	static function ( $aliases ) {
		$aliases['Farsi'] = 'Iranian Persian';
		return $aliases;
	}
);
remove_all_filters( CREDPRME_Source::SITE_FILTER );
add_filter(
	CREDPRME_Source::SITE_FILTER,
	static function () {
		return array(
			array(
				'name'      => 'Mentor One',
				'languages' => array( 'Farsi' ),
			),
			array(
				'name'      => 'Mentor Two',
				'languages' => array( 'Iranian Persian' ),
			),
			array(
				'name'      => 'Mentor Three',
				'languages' => array( 'Spanish' ),
			),
		);
	}
);

$filtered_html   = $shortcode->render( array( 'map' => 'no' ) );
$filtered_select = credprme_test_language_select( $filtered_html );
t_eq( substr_count( $filtered_select, '<option value="iranian persian">Iranian Persian</option>' ), 1, 'Custom credprme_language_aliases collapses mixed-case keys' );
t_eq( substr_count( $filtered_select, 'value="farsi"' ), 0, 'Custom alias omits uncanonical option' );

remove_all_filters( 'credprme_language_aliases' );
remove_all_filters( CREDPRME_Source::SITE_FILTER );
