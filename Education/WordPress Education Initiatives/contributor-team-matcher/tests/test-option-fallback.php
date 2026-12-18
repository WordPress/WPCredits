<?php
/**
 * Saved-option fallback tests for CONTTEMA_Quiz_Data.
 *
 * Checks that get_questions() and get_teams() return a saved option when it is
 * a non-empty array, and the built-in defaults otherwise.
 *
 * @package Find_Your_Team
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/fake-wp/' );

require_once __DIR__ . '/harness.php';
require_once __DIR__ . '/../includes/class-conttema-quiz-data.php';

/**
 * Run the option fallback tests.
 */
function conttema_t_test_option_fallback() {
	$saved_questions = array(
		array(
			'id'      => 'q_saved',
			'type'    => 'radio',
			'text'    => 'A saved question',
			'answers' => array(
				array(
					'id'   => 'a_saved',
					'text' => 'A saved answer',
					'tags' => array( 'code' ),
				),
				array(
					'id'   => 'a_saved_two',
					'text' => 'Another saved answer',
					'tags' => array( 'design' ),
				),
			),
		),
	);

	$saved_teams = array(
		array(
			'id'   => 'saved_team',
			'name' => 'Saved Team',
			'tags' => array( 'code' => 4 ),
		),
	);

	// No option saved: both getters fall back to the built-in defaults.
	conttema_t_reset_options();

	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_questions(),
		CONTTEMA_Quiz_Data::get_default_questions(),
		'get_questions() returns built-in defaults when no option is saved'
	);
	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_teams(),
		CONTTEMA_Quiz_Data::get_default_teams(),
		'get_teams() returns built-in defaults when no option is saved'
	);

	// A non-empty array saved as the option is returned unchanged.
	$GLOBALS['conttema_t_options']['conttema_questions'] = $saved_questions;
	$GLOBALS['conttema_t_options']['conttema_teams']     = $saved_teams;

	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_questions(),
		$saved_questions,
		'get_questions() returns the saved questions option'
	);
	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_teams(),
		$saved_teams,
		'get_teams() returns the saved teams option'
	);

	// An empty array is treated as "nothing saved" for both getters.
	$GLOBALS['conttema_t_options']['conttema_questions'] = array();
	$GLOBALS['conttema_t_options']['conttema_teams']     = array();

	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_questions(),
		CONTTEMA_Quiz_Data::get_default_questions(),
		'get_questions() falls back to defaults when the option is an empty array'
	);
	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_teams(),
		CONTTEMA_Quiz_Data::get_default_teams(),
		'get_teams() falls back to defaults when the option is an empty array'
	);

	// A non-array saved value is treated as "nothing saved" for both getters.
	$GLOBALS['conttema_t_options']['conttema_questions'] = 'not an array';
	$GLOBALS['conttema_t_options']['conttema_teams']     = 42;

	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_questions(),
		CONTTEMA_Quiz_Data::get_default_questions(),
		'get_questions() falls back to defaults when the option is a string'
	);
	conttema_t_eq(
		CONTTEMA_Quiz_Data::get_teams(),
		CONTTEMA_Quiz_Data::get_default_teams(),
		'get_teams() falls back to defaults when the option is an integer'
	);

	conttema_t_reset_options();
}

conttema_t_test_option_fallback();
