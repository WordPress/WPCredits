<?php
/**
 * Built-in defaults integrity tests for CONTTEMA_Quiz_Data.
 *
 * Checks that the shipped questions and teams hang together: every question
 * has an id, text and at least two answers; question ids are unique; every
 * answer tag is offered by at least one team; every team has a name and at
 * least one positive tag weight.
 *
 * @package Find_Your_Team
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

require_once __DIR__ . '/harness.php';
require_once __DIR__ . '/../includes/class-conttema-quiz-data.php';

/**
 * Run the built-in defaults integrity tests.
 */
function conttema_t_test_defaults() {
	$questions = CONTTEMA_Quiz_Data::get_default_questions();
	$teams     = CONTTEMA_Quiz_Data::get_default_teams();

	conttema_t_ok( is_array( $questions ) && count( $questions ) > 0, 'Defaults include at least one question' );
	conttema_t_ok( is_array( $teams ) && count( $teams ) > 0, 'Defaults include at least one team' );

	$question_ids = array();

	foreach ( $questions as $index => $question ) {
		$position = 'Default question ' . ( $index + 1 );

		$has_id   = isset( $question['id'] ) && is_string( $question['id'] ) && '' !== trim( $question['id'] );
		$has_text = isset( $question['text'] ) && is_string( $question['text'] ) && '' !== trim( $question['text'] );
		$answers  = isset( $question['answers'] ) && is_array( $question['answers'] ) ? $question['answers'] : array();

		conttema_t_ok( $has_id, $position . ' has an id' );
		conttema_t_ok( $has_text, $position . ' has question text' );
		conttema_t_ok( count( $answers ) >= 2, $position . ' has at least two answers' );

		$question_ids[] = isset( $question['id'] ) ? $question['id'] : '';
	}

	conttema_t_eq(
		count( array_unique( $question_ids ) ),
		count( $question_ids ),
		'Default question ids are unique'
	);

	foreach ( $teams as $index => $team ) {
		$position = 'Default team ' . ( $index + 1 );

		$has_name = isset( $team['name'] ) && is_string( $team['name'] ) && '' !== trim( $team['name'] );
		$tags     = isset( $team['tags'] ) && is_array( $team['tags'] ) ? $team['tags'] : array();

		$positive_weights = 0;
		foreach ( $tags as $weight ) {
			if ( is_numeric( $weight ) && $weight > 0 ) {
				++$positive_weights;
			}
		}

		conttema_t_ok( $has_name, $position . ' has a name' );
		conttema_t_ok( $positive_weights > 0, $position . ' has at least one tag with a positive weight' );
	}

	// Collect every tag the default answers can select and every tag a team offers.
	$answer_tags = array();
	foreach ( $questions as $question ) {
		$answers = isset( $question['answers'] ) && is_array( $question['answers'] ) ? $question['answers'] : array();
		foreach ( $answers as $answer ) {
			$tags = isset( $answer['tags'] ) && is_array( $answer['tags'] ) ? $answer['tags'] : array();
			foreach ( $tags as $tag ) {
				$answer_tags[ $tag ] = true;
			}
		}
	}

	$team_tags = array();
	foreach ( $teams as $team ) {
		$tags = isset( $team['tags'] ) && is_array( $team['tags'] ) ? $team['tags'] : array();
		foreach ( $tags as $tag => $weight ) {
			$team_tags[ $tag ] = true;
		}
	}

	$orphan_tags = array_keys( array_diff_key( $answer_tags, $team_tags ) );
	sort( $orphan_tags );

	// Every tag an answer gives must be weighed by at least one team, or that
	// answer cannot affect a match. 1.0.16 removed the last four that were not.
	$expected_orphan_tags = array();

	conttema_t_eq(
		$orphan_tags,
		$expected_orphan_tags,
		'Every answer tag is weighed by at least one team'
	);
}

conttema_t_test_defaults();
