<?php
/**
 * Team scoring tests for CONTTEMA_Quiz_Data::score_teams().
 *
 * Each expected score is worked out by hand in the comment above its test from
 * the small teams the test saves as the option.
 *
 * @package Find_Your_Team
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

require_once __DIR__ . '/harness.php';
require_once __DIR__ . '/../includes/class-conttema-quiz-data.php';

/**
 * Small team set saved as the option by the hand-calculated tests.
 *
 * @return array
 */
function conttema_t_small_teams() {
	return array(
		array(
			'id'   => 'alpha',
			'name' => 'Alpha',
			'tags' => array(
				'php'    => 3,
				'code'   => 2,
				'design' => 1,
			),
		),
		array(
			'id'   => 'beta',
			'name' => 'Beta',
			'tags' => array(
				'code' => 5,
				'ux'   => 4,
			),
		),
		array(
			'id'   => 'gamma',
			'name' => 'Gamma',
			'tags' => array(
				'design' => 2,
			),
		),
	);
}

/**
 * Return the score of one team in a scored list, or null when it is absent.
 *
 * @param array  $scored Scored teams.
 * @param string $id     Team id.
 * @return int|null
 */
function conttema_t_team_score( $scored, $id ) {
	foreach ( $scored as $team ) {
		if ( isset( $team['id'] ) && $id === $team['id'] ) {
			return isset( $team['score'] ) ? $team['score'] : null;
		}
	}
	return null;
}

/**
 * Check that scores never rise from one team to the next.
 *
 * @param array $scored Scored teams.
 * @return bool
 */
function conttema_t_scores_descending( $scored ) {
	$previous = null;
	foreach ( $scored as $team ) {
		if ( ! isset( $team['score'] ) ) {
			return false;
		}
		if ( null !== $previous && $team['score'] > $previous ) {
			return false;
		}
		$previous = $team['score'];
	}
	return true;
}

/**
 * Run the scoring tests.
 */
function conttema_t_test_scoring() {
	/*
	 * Test 1: weights times selection count, unknown tags ignored, sorted.
	 *
	 * Saved teams:
	 *   Alpha: php 3, code 2, design 1
	 *   Beta:  code 5, ux 4
	 *   Gamma: design 2
	 *
	 * Selected tags: php, code, code, design, unknown.
	 *   Alpha = 3*1 + 2*2 + 1*1 = 3 + 4 + 1 = 8
	 *   Beta  = 5*2            = 10
	 *   Gamma = 2*1            = 2
	 *
	 * Expected order: Beta (10), Alpha (8), Gamma (2).
	 */
	conttema_t_reset_options();
	$GLOBALS['conttema_t_options']['conttema_teams'] = conttema_t_small_teams();

	$scored = CONTTEMA_Quiz_Data::score_teams(
		array( 'php', 'code', 'code', 'design', 'unknown' )
	);

	$order = array();
	foreach ( $scored as $team ) {
		$order[] = $team['id'];
	}

	conttema_t_eq( count( $scored ), 3, 'Scoring keeps every saved team' );
	conttema_t_eq(
		conttema_t_team_score( $scored, 'alpha' ),
		8,
		'Alpha scores 3*1 + 2*2 + 1*1 = 8'
	);
	conttema_t_eq(
		conttema_t_team_score( $scored, 'beta' ),
		10,
		'Beta scores 5*2 = 10 and ignores the unknown tag'
	);
	conttema_t_eq(
		conttema_t_team_score( $scored, 'gamma' ),
		2,
		'Gamma scores 2*1 = 2'
	);
	conttema_t_eq(
		$order,
		array( 'beta', 'alpha', 'gamma' ),
		'Teams come back sorted by score, highest first'
	);
	conttema_t_ok( conttema_t_scores_descending( $scored ), 'Scores never rise from one team to the next' );

	/*
	 * Test 2: an empty selection gives every team a score of 0.
	 *
	 * Saved teams: Alpha, Beta and Gamma as above.
	 * Selected tags: none.
	 *   Alpha = 0, Beta = 0, Gamma = 0.
	 */
	conttema_t_reset_options();
	$GLOBALS['conttema_t_options']['conttema_teams'] = conttema_t_small_teams();

	$scored_empty = CONTTEMA_Quiz_Data::score_teams( array() );

	$all_zero = true;
	foreach ( $scored_empty as $team ) {
		if ( ! isset( $team['score'] ) || 0 !== $team['score'] ) {
			$all_zero = false;
		}
	}

	conttema_t_eq( count( $scored_empty ), 3, 'Empty selection still returns every saved team' );
	conttema_t_ok( $all_zero, 'Empty selection gives every team a score of 0' );

	/*
	 * Test 3: saved teams are the ones scored.
	 *
	 * Saved teams:
	 *   saved_one: php 7
	 *   saved_two: php 2, code 1
	 *
	 * Selected tags: php, php.
	 *   saved_one = 7*2 = 14
	 *   saved_two = 2*2 + 1*0 = 4
	 *
	 * Expected order: saved_one (14), saved_two (4). The built-in teams are
	 * absent, so only the two saved teams come back.
	 */
	conttema_t_reset_options();
	$GLOBALS['conttema_t_options']['conttema_teams'] = array(
		array(
			'id'   => 'saved_one',
			'name' => 'Saved One',
			'tags' => array( 'php' => 7 ),
		),
		array(
			'id'   => 'saved_two',
			'name' => 'Saved Two',
			'tags' => array(
				'php'  => 2,
				'code' => 1,
			),
		),
	);

	$scored_saved = CONTTEMA_Quiz_Data::score_teams( array( 'php', 'php' ) );

	$saved_order = array();
	foreach ( $scored_saved as $team ) {
		$saved_order[] = $team['id'];
	}

	conttema_t_eq( count( $scored_saved ), 2, 'Scoring reads the saved teams when they exist' );
	conttema_t_eq(
		$saved_order,
		array( 'saved_one', 'saved_two' ),
		'Saved teams are the only teams scored, highest score first'
	);
	conttema_t_eq(
		conttema_t_team_score( $scored_saved, 'saved_one' ),
		14,
		'Saved One scores 7*2 = 14'
	);
	conttema_t_eq(
		conttema_t_team_score( $scored_saved, 'saved_two' ),
		4,
		'Saved Two scores 2*2 + 1*0 = 4'
	);

	conttema_t_reset_options();
}

conttema_t_test_scoring();
