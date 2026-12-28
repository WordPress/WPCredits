<?php
/**
 * The program guides: each one's title, lead-in and the sections it is made of, in reading order.
 *
 * One table, returned as an array, so bin/build-docs.php and the tests read the same source.
 * An optional `demote` lists parts whose headings sit one level down; an optional `reference` lists
 * the parts whose ## headings are marked as reference in the block output.
 *
 * @package WPCreditsProgramManager
 */

return array(
	'students'       => array(
		'title' => 'Student guide',
		'lede'  => 'Your hours, your report and your calls, step by step.',
		'intro' => "Welcome to the WordPress Credits Program. Find your task in the list and follow the steps.",
		'parts' => array( '10-student-jobs', '00-signing-in' ),
	),
	'mentors'        => array(
		'title' => 'Mentor guide',
		'lede'  => 'Your students, your calls and your notes, step by step.',
		'intro' => "Thank you for mentoring on the WordPress Credits Program. Find your task in the list and follow the steps.",
		'parts' => array( '20-mentor-jobs', '00-signing-in' ),
	),
	'administrators' => array(
		'title'     => 'Administrator guide',
		'lede'      => 'What to do, step by step, and a short reference for the screens and settings.',
		'intro'     => "Find your task in the list or with the search box, and follow the steps. The reference at the end is for looking things up.",
		'parts'     => array(
			'60-admin-start',
			'61-admin-steps-institutions',
			'62-admin-steps-students',
			'63-admin-steps-mentors',
			'64-admin-steps-sponsors',
			'65-admin-steps-site',
			'30-admin-wpadmin',
			'31-admin-settings',
			'32-admin-tools',
			'33-admin-access',
			'34-admin-operations',
			'35-admin-feedback',
			'00-signing-in',
			'67-admin-other-guides',
		),
		// The parts the guide view folds under the jobs: their ## headings carry the class wpcpm-guide-ref in the block output.
		'reference' => array( '30-admin-wpadmin', '31-admin-settings', '32-admin-tools', '33-admin-access', '34-admin-operations', '35-admin-feedback', '00-signing-in' ),
	),
	'institutions'   => array(
		'title' => 'Institution guide',
		'lede'  => 'Your students, your agreement and your reports, step by step.',
		'intro' => "Thank you for bringing the WordPress Credits Program to your institution. Find your task in the list and follow the steps.",
		'parts' => array( '50-institution-dashboard', '51-institution-students', '52-institution-details', '00-signing-in' ),
	),
	'sponsors'       => array(
		'title' => 'Sponsor guide',
		'lede'  => 'Your offers, your events and your company, step by step.',
		'intro' => "Thank you for sponsoring the WordPress Credits Program. Find your task in the list and follow the steps.",
		'parts' => array( '40-sponsor-dashboard', '42-sponsor-offers', '41-sponsor-sponsorship', '45-sponsor-company', '00-signing-in' ),
	),
);
