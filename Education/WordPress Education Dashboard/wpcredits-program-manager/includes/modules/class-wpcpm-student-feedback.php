<?php
/**
 * The feedback surveys, on the Student Report Card.
 *
 * Four short forms rather than one long one, because they are asked at four different moments and
 * the point of them is to be comparable *over time*: three questions repeat word for word in Forms
 * 1, 2 and 3 - overall experience, confidence contributing, and how much the mentor's support is
 * helping - so the same student's answers can be plotted across the program, and mentor support
 * correlated against belonging and intent to keep contributing. Those three are the anchors, and
 * they are the reason each stage is its own form: merging them would leave one answer per student
 * per question and nothing to compare.
 *
 * The question set comes from the July 2026 analysis of 242 responses, in issue #123. What that
 * write-up settles, and what is therefore encoded here rather than left to whoever fills the form
 * in next:
 *
 * - **Conditional follow-ups.** Two questions are only worth asking when the answer above them was
 *   poor - "what slowed you down" after a low *how easy was it to get started*, and "what is making
 *   the hours hard to reach" after an unsure or no. Asked of everybody they collect mostly blanks;
 *   asked of the people who had trouble they collect the reason.
 * - **Questions that were retired** because they duplicated their neighbor and returned the most
 *   empty answers, so they are absent here rather than carried over: onboarding-smoother, project
 *   satisfaction, mentor contact frequency, and the two backward-looking "why not" questions.
 * - **The permissions block is separate**, at the end of Form 3, and says so. Sharing a quote
 *   publicly and being contacted about opportunities are not feedback, and a student who does not
 *   want either must not feel that saying so colors the answers above.
 *
 * **One Airtable record per student, not per submission.** The Feedback table is one row of
 * `F1 - …`, `F2 - …`, `F3 - …` and `F4 - …` columns, so a stage fills in its own columns on the
 * student's row and leaves the rest alone. That is also what makes the record readable as a whole:
 * one row is one student's account of the program from start to finish.
 *
 * @package WPCredits_Program_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Student feedback surveys.
 */
class WPCPM_Student_Feedback {

	/** Save handler. */
	const ACTION_SAVE = 'wpcpm_save_feedback';

	/** Transient prefix for one student's feedback record. */
	const CACHE_PREFIX = 'wpcpm_feedback_';

	/** How long a fetched record is reused, in seconds. */
	const CACHE_TTL = 300;

	/** Where the student's own feedback record ID is remembered, so it is looked up once. */
	const META_RECORD = 'wpcpm_feedback_record';

	/**
	 * User meta: the institution `META_RECORD` was resolved against, or '' when there was none.
	 *
	 * The stamp is only as good as what the site knew when it was written. Every student who
	 * ever opened the feedback section before `preferred()` existed carries a stamp chosen by
	 * "the first row Airtable returned", and for the fifty duplicated addresses that is a coin
	 * toss that `preferred()` never got to correct, because the stamp is read first. So a
	 * withdrawal typed by a student landed on the other school's row while their own school's
	 * report went on reading the row that said yes. Recording *what the choice was made with*
	 * lets the lookup run again exactly when that knowledge has changed, once, rather than on
	 * every render or never.
	 */
	const META_RECORD_PLACEMENT = 'wpcpm_feedback_record_for';

	/**
	 * Where a student's own answers in the permissions box are stamped: what they said, the
	 * wording they were shown, and when.
	 *
	 * Airtable stays the authority on what the semester report may print, and it is re-read on
	 * every render so a withdrawal takes effect at once. This is the site's own record of the
	 * moment consent was given, which a row that has since been edited cannot supply: the
	 * question a student answered in March is not necessarily the question the form asks today.
	 */
	const META_REPORT_PERMISSIONS = 'wpcpm_report_permissions';

	/** Longest a free-text answer may be. */
	const MAX_TEXT = 5000;

	/** The form a track ends with: finished on this site, it sets the student's status to Pending graduation (1.123.95). */
	const FINAL_FORM = 'f3';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION_SAVE, array( __CLASS__, 'handle_save' ) );
	}


	/*
	 * The forms
	 * --------------------------------------------------------------------
	 */

	/**
	 * The three anchor questions, as they are named in each stage's columns.
	 *
	 * Spelled out per form rather than generated, because the column names are not consistent:
	 * Form 1's were created without the space after `F1`, and a name assembled from a prefix would
	 * write to a column that does not exist. Airtable answers a bad field name with an error for
	 * the whole record, so all three stages would fail to save.
	 *
	 * @param string $prefix Column prefix for this stage.
	 * @return array<string, array>
	 */
	private static function anchors( $prefix ) {
		$columns = array(
			'f1' => array(
				'F1- Overall experience so far',
				'F1- How confident do you feel contributing?',
				"F1 - How well is your mentor's support helping you make progress?",
			),
			'f2' => array(
				'F2 - Overall experience so far',
				'F2 - How confident do you feel contributing?',
				"F2 - How well is your mentor's support helping you make progress?",
			),
			'f3' => array(
				'F3 - Overall experience so far',
				'F3 - How confident do you feel contributing?',
				"F3 - How well is your mentor's support helping you make progress?",
			),
		);

		$labels = array(
			__( 'Your overall experience so far', 'wpcredits-program-manager' ),
			__( 'How confident do you feel contributing?', 'wpcredits-program-manager' ),
			__( "How well is your mentor's support helping you make progress?", 'wpcredits-program-manager' ),
		);

		$ends = array(
			array( __( 'Poor', 'wpcredits-program-manager' ), __( 'Excellent', 'wpcredits-program-manager' ) ),
			array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'Very confident', 'wpcredits-program-manager' ) ),
			array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'A great deal', 'wpcredits-program-manager' ) ),
		);

		$fields = array();

		foreach ( $columns[ $prefix ] as $i => $name ) {
			$fields[ $name ] = array(
				'label'  => $labels[ $i ],
				'type'   => 'rating',
				'max'    => 5,
				'ends'   => $ends[ $i ],
				'anchor' => true,
			);
		}

		return $fields;
	}

	/**
	 * What a reader is shown for each choice a single-select question offers (1.123.75).
	 *
	 * A choice is two things. It is the value Airtable keeps, which has to match the base's own
	 * option letter for letter, so it is never translated; and it is what the student reads in the
	 * list, which should be in their language like the question above it. Until 1.123.75 the list
	 * printed the stored value, so a translated form asked in one language and answered in English.
	 * The keys are the stored values, each written out so the translation template holds it.
	 *
	 * @return array<string, string>
	 */
	public static function choice_labels() {
		return array(
			'Very clear'                   => __( 'Very clear', 'wpcredits-program-manager' ),
			'Clear enough'                 => __( 'Clear enough', 'wpcredits-program-manager' ),
			'Neutral'                      => __( 'Neutral', 'wpcredits-program-manager' ),
			'Somewhat unclear'             => __( 'Somewhat unclear', 'wpcredits-program-manager' ),
			'Very unclear'                 => __( 'Very unclear', 'wpcredits-program-manager' ),
			'Yes'                          => __( 'Yes', 'wpcredits-program-manager' ),
			'Partly'                       => __( 'Partly', 'wpcredits-program-manager' ),
			'Unsure'                       => __( 'Unsure', 'wpcredits-program-manager' ),
			'Maybe'                        => __( 'Maybe', 'wpcredits-program-manager' ),
			'No'                           => __( 'No', 'wpcredits-program-manager' ),
			'Likely'                       => __( 'Likely', 'wpcredits-program-manager' ),
			'Neither likely nor unlikely'  => __( 'Neither likely nor unlikely', 'wpcredits-program-manager' ),
			'Unlikely'                     => __( 'Unlikely', 'wpcredits-program-manager' ),
			'Yes, with my name'            => __( 'Yes, with my name', 'wpcredits-program-manager' ),
			'Yes, by my blog address only' => __( 'Yes, by my blog address only', 'wpcredits-program-manager' ),
			'Yes, without my name'         => __( 'Yes, without my name', 'wpcredits-program-manager' ),
			'Never started'                => __( 'Never started', 'wpcredits-program-manager' ),
			'Started the course'           => __( 'Started the course', 'wpcredits-program-manager' ),
			'Chose a contribution'         => __( 'Chose a contribution', 'wpcredits-program-manager' ),
			'Started contributing'         => __( 'Started contributing', 'wpcredits-program-manager' ),
			'Did not know where to start'  => __( 'Did not know where to start', 'wpcredits-program-manager' ),
			'No time'                      => __( 'No time', 'wpcredits-program-manager' ),
			'Not what I expected'          => __( 'Not what I expected', 'wpcredits-program-manager' ),
			'Not enough support'           => __( 'Not enough support', 'wpcredits-program-manager' ),
			'Not relevant to my studies'   => __( 'Not relevant to my studies', 'wpcredits-program-manager' ),
			'Technical problems'           => __( 'Technical problems', 'wpcredits-program-manager' ),
			'Other'                        => __( 'Other', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What a reader is shown for one choice: its label, or the stored value for a choice with none.
	 *
	 * @param string $choice The value Airtable keeps.
	 * @return string
	 */
	public static function choice_label( $choice ) {
		$labels = self::choice_labels();

		return isset( $labels[ (string) $choice ] ) ? $labels[ (string) $choice ] : (string) $choice;
	}

	/**
	 * The four forms.
	 *
	 * @return array<string, array>
	 */
	public static function forms() {
		$forms = array();

		$forms['f1'] = array(
			'title'  => __( 'Getting started', 'wpcredits-program-manager' ),
			'note'   => __( 'For once you have chosen your contribution team and project. It takes a couple of minutes.', 'wpcredits-program-manager' ),
			'mentor' => 'F1 - Mentor',
			'fields' => self::anchors( 'f1' ) + array(
				'F1 - How easy was it to get started?'                     => array(
					'label' => __( 'How easy was it to get started?', 'wpcredits-program-manager' ),
					'type'  => 'rating',
					'max'   => 5,
					'ends'  => array( __( 'Very hard', 'wpcredits-program-manager' ), __( 'Very easy', 'wpcredits-program-manager' ) ),
				),
				'F1 - How clear was choosing your contribution and project?' => array(
					'label'   => __( 'How clear was choosing your contribution and project?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Very clear', 'Clear enough', 'Neutral', 'Somewhat unclear', 'Very unclear' ),
				),
				// The conditional. Asked of everybody it is mostly blank; asked of the people who
				// found it hard or unclear it is the reason why.
				'F1* - What specifically slowed you down or was unclear?'  => array(
					'label' => __( 'What specifically slowed you down or was unclear?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
					'when'  => array(
						array(
							'field'  => 'F1 - How easy was it to get started?',
							'values' => array( '1', '2' ),
						),
						array(
							'field'  => 'F1 - How clear was choosing your contribution and project?',
							'values' => array( 'Somewhat unclear', 'Very unclear' ),
						),
					),
				),
				'F1 - What helped you most in getting started?'            => array(
					'label' => __( 'What helped you most in getting started?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F1 - What was hardest or most confusing?'                 => array(
					'label' => __( 'What was hardest or most confusing?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F1 - Are the course materials available in a language you are comfortable working in?' => array(
					'label'   => __( 'Are the course materials available in a language you are comfortable working in?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Yes', 'Partly', 'No' ),
				),
			),
		);

		$forms['f2'] = array(
			'title'  => __( 'Half way', 'wpcredits-program-manager' ),
			'note'   => __( 'For the middle of your project, while there is still time to act on what you say.', 'wpcredits-program-manager' ),
			'mentor' => 'F2 - Mentor',
			'fields' => self::anchors( 'f2' ) + array(
				'F2 - Do you feel part of the WordPress community?'        => array(
					'label' => __( 'Do you feel part of the WordPress community?', 'wpcredits-program-manager' ),
					'type'  => 'rating',
					'max'   => 5,
					'ends'  => array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'Very much', 'wpcredits-program-manager' ) ),
				),
				'F2 - What is making you feel part of the community, or what is missing?' => array(
					'label' => __( 'What is making you feel part of the community, or what is missing?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				"F2 - What was most helpful about your mentor's support?"  => array(
					'label' => __( "What was most helpful about your mentor's support?", 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				"F2 - What could your mentor's support do better?"         => array(
					'label' => __( "What could your mentor's support do better?", 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F2 - Do the required hours feel achievable?'              => array(
					'label'   => __( 'Do the required hours feel achievable?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Yes', 'Unsure', 'No' ),
				),
				'F2* - What is making the hours hard to reach?'            => array(
					'label' => __( 'What is making the hours hard to reach?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
					'when'  => array(
						array(
							'field'  => 'F2 - Do the required hours feel achievable?',
							'values' => array( 'Unsure', 'No' ),
						),
					),
				),
			),
		);

		$forms['f3'] = array(
			'title'  => __( 'Finishing up', 'wpcredits-program-manager' ),
			'note'   => __( 'For the end of the program, on either track.', 'wpcredits-program-manager' ),
			'mentor' => 'F3 - Mentor',
			'fields' => self::anchors( 'f3' ) + array(
				'F3 - How impactful do you feel your contributions were?'  => array(
					'label' => __( 'How impactful do you feel your contributions were?', 'wpcredits-program-manager' ),
					'type'  => 'rating',
					'max'   => 5,
					'ends'  => array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'Very impactful', 'wpcredits-program-manager' ) ),
				),
				'F3 - Do you feel part of the WordPress community?'        => array(
					'label' => __( 'Do you feel part of the WordPress community?', 'wpcredits-program-manager' ),
					'type'  => 'rating',
					'max'   => 5,
					'ends'  => array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'Very much', 'wpcredits-program-manager' ) ),
				),
				'F3 - What made you feel part of the community, or what was missing?' => array(
					'label' => __( 'What made you feel part of the community, or what was missing?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F3 - How likely are you to recommend WP Credits to another student?' => array(
					'label'   => __( 'How likely are you to recommend WP Credits to another student?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Likely', 'Neither likely nor unlikely', 'Unlikely' ),
				),
				// Forward looking on purpose: the question it replaced asked why *not*, and came
				// back empty about 40% of the time.
				'F3 - What would have made you more likely to recommend?'  => array(
					'label' => __( 'What would have made you more likely to recommend?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F3 - How likely are you to keep contributing to WordPress?' => array(
					'label'   => __( 'How likely are you to keep contributing to WordPress?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Likely', 'Neither likely nor unlikely', 'Unlikely' ),
				),
				'F3 - How much did your mentor influence your intention to keep contributing to WordPress after the program?' => array(
					'label' => __( 'How much did your mentor influence your intention to keep contributing?', 'wpcredits-program-manager' ),
					'type'  => 'rating',
					'max'   => 5,
					'ends'  => array( __( 'Not at all', 'wpcredits-program-manager' ), __( 'A great deal', 'wpcredits-program-manager' ) ),
				),
				'F3 - What would make you keep contributing?'              => array(
					'label' => __( 'What would make you keep contributing?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F3 - One example of a contribution you are proud of'      => array(
					'label' => __( 'One example of a contribution you are proud of', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F3 - New skills, knowledge or experiences you gained'     => array(
					'label' => __( 'New skills, knowledge or experiences you gained', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F3 - One main change that would improve the program'      => array(
					'label' => __( 'One main change that would improve the program', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				// Optional, and fenced off from the feedback above it: these are about what may
				// be done with a student's name, not about how the program went.
				'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below' => array(
					'label' => __( 'May we share a quote about your experience publicly? If so, write it here.', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
					'group' => 'permissions',
				),
				'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.' => array(
					'label' => __( 'Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.', 'wpcredits-program-manager' ),
					'type'  => 'checkbox',
					'group' => 'permissions',
				),
				// The institution's semester report. Asked in the second person and about *this
				// student*, because that is what is being decided: not whether the program may
				// describe itself, but whether one named person appears in a document their
				// university sends out. Nothing else on this page leaves the program, so these
				// two carry the whole weight of that difference, and `handle_save()` refuses to
				// write them for anybody but the student themselves.
				//
				// The choices are the base's, byte for byte: `update_records()` sends no
				// `typecast`, so a choice spelled any other way is a 422 for the whole record and
				// the student is told their answers could not be sent.
				'F3 - Report: my institution may list me in its semester report' => array(
					'label'   => __( 'May your institution list you in its semester report?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Yes, with my name', 'Yes, by my blog address only', 'No' ),
					'group'   => 'permissions',
				),
				'F3 - Report: my institution may quote my feedback in its semester report' => array(
					'label'   => __( 'May your institution quote your feedback in its semester report?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Yes, with my name', 'Yes, without my name', 'No' ),
					'group'   => 'permissions',
				),
			),
		);

		$forms['f4'] = array(
			'title'  => __( 'Leaving the program', 'wpcredits-program-manager' ),
			'note'   => __( 'Four questions, for anyone who did not finish. This is the group we hear from least, and it is the one we most need to hear from.', 'wpcredits-program-manager' ),
			'fields' => array(
				'F4 - How far did you get?'                                => array(
					'label'   => __( 'How far did you get?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Never started', 'Started the course', 'Chose a contribution', 'Started contributing' ),
				),
				'F4 - What stopped you?'                                   => array(
					'label'   => __( 'What stopped you?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Did not know where to start', 'No time', 'Not what I expected', 'Not enough support', 'Not relevant to my studies', 'Technical problems', 'Other' ),
				),
				'F4 - What could we have done differently?'                => array(
					'label' => __( 'What could we have done differently?', 'wpcredits-program-manager' ),
					'type'  => 'textarea',
				),
				'F4 - Would you consider coming back?'                     => array(
					'label'   => __( 'Would you consider coming back?', 'wpcredits-program-manager' ),
					'type'    => 'select',
					'choices' => array( 'Yes', 'Maybe', 'No' ),
				),
			),
		);

		/**
		 * Filter the feedback forms.
		 *
		 * @param array $forms Form key => definition.
		 */
		return (array) apply_filters( 'wpcpm_feedback_forms', $forms );
	}

	/**
	 * Which forms this student is shown.
	 *
	 * The stages are what the forms are *for*, so a student who has left is asked why rather than
	 * how their project is going, and a student still on the program is not handed an exit survey.
	 * Everything they are still eligible for stays open, though: the three stage forms are offered
	 * together rather than unlocked one at a time, because a form that appears only during the week
	 * somebody happens to log in is a form nobody fills in.
	 *
	 * Once the site keeps the record, the forms follow the state of the enrollment drawn: Form 4 for one who left
	 * (`dropped_out`, `not_moving_forward`, `failed`), the three stage forms for every other state, a graduate's
	 * included, as the status rule reads it.
	 *
	 * @param array       $program The student's cached program row.
	 * @param string|null $key     In site mode, the key of the enrollment drawn; null for the one the program row names.
	 * @return string[] Form keys, in order.
	 */
	public static function forms_for( array $program, $key = null ) {
		if ( self::on_site() ) {
			$key = null === $key ? ( isset( $program['record_id'] ) && is_scalar( $program['record_id'] ) ? (string) $program['record_id'] : '' ) : (string) $key;

			return self::forms_for_state( self::enrollment_of( $key ) );
		}

		$status = isset( $program['program'] ) ? (string) $program['program'] : '';
		$left   = ! empty( $program['is_past'] ) && ! WPCPM_Program::is_track( $status ) && ! self::is_graduate( $status );

		return $left ? array( 'f4' ) : array( 'f1', 'f2', 'f3' );
	}

	/**
	 * The forms an enrollment's state asks: Form 4 for one who left, the three stage forms otherwise.
	 *
	 * @param array|null $enrollment The enrollment, as `WPCPM_People::enrollment()` answers it, or null.
	 * @return string[]
	 */
	private static function forms_for_state( $enrollment ) {
		$state = null !== $enrollment && is_string( $enrollment['state'] ) ? $enrollment['state'] : '';

		return in_array( $state, array( 'dropped_out', 'not_moving_forward', 'failed' ), true ) ? array( 'f4' ) : array( 'f1', 'f2', 'f3' );
	}

	/**
	 * Whether the site's record is in charge of students and mentors.
	 *
	 * @return bool
	 */
	private static function on_site() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * One enrollment from the site's record, by its key trimmed: null for a value that is no enrollment key or a key no
	 * live enrollment holds.
	 *
	 * @param mixed $key An enrollment key.
	 * @return array|null
	 */
	private static function enrollment_of( $key ) {
		$key = is_scalar( $key ) ? trim( (string) $key ) : '';

		if ( ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return null;
		}

		return WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );
	}

	/**
	 * An enrollment's feedback as one column => value map, the shape a Feedback row is read in: the answers of the forms
	 * before the website first, then each form's over them, and a form's mentor, where the form names a column for it,
	 * as that column holding the mentor's key in an array, as a linked cell is read.
	 *
	 * @param array|null $enrollment The enrollment, or null.
	 * @return array
	 */
	private static function feedback_values( $enrollment ) {
		$feedback = null !== $enrollment && is_array( $enrollment['feedback'] ) ? $enrollment['feedback'] : array();
		$forms    = self::forms();
		$values   = array();

		foreach ( array( 'older', 'f1', 'f2', 'f3', 'f4', 'f50h' ) as $form_key ) {
			$entry = isset( $feedback[ $form_key ] ) && is_array( $feedback[ $form_key ] ) ? $feedback[ $form_key ] : array();

			foreach ( isset( $entry['answers'] ) && is_array( $entry['answers'] ) ? $entry['answers'] : array() as $column => $answer ) {
				if ( is_string( $column ) && is_scalar( $answer ) ) {
					$values[ $column ] = (string) $answer;
				}
			}

			$mentor = isset( $entry['mentor'] ) && is_string( $entry['mentor'] ) ? trim( $entry['mentor'] ) : '';

			if ( '' !== $mentor && ! empty( $forms[ $form_key ]['mentor'] ) ) {
				$values[ (string) $forms[ $form_key ]['mentor'] ] = array( $mentor );
			}
		}

		return $values;
	}

	/**
	 * Whether a finished status means they completed the program.
	 *
	 * The test is `WPCPM_Program::is_graduation()`, shared with the students sync. Anything that is
	 * not recognizably a graduation is treated as leaving early, which asks the gentler set of
	 * questions and never hands a graduate an exit survey.
	 *
	 * @param string $status Airtable status.
	 * @return bool
	 */
	private static function is_graduate( $status ) {
		return WPCPM_Program::is_graduation( $status );
	}


	/*
	 * The record
	 * --------------------------------------------------------------------
	 */

	/**
	 * This student's row in the Feedback table.
	 *
	 * Matched on **email**, and remembered on the user afterwards so it is one lookup per student
	 * ever rather than one per page. Email is what the survey forms have always been keyed on, and
	 * it is what the existing 771 rows hold; the table's `Students` link would be a better key and
	 * is the open question in #123, but nothing populates it today, so matching on it would create
	 * a second row for every student who has already answered a survey.
	 *
	 * Once the site keeps the record, the key of the enrollment the card works on, the server's own choice
	 * (`WPCPM_Student_Report_Form::enrollment_key()`), never one asked in a request: nothing is looked up, created or
	 * stamped, and no enrollment is "You have no feedback record yet."
	 *
	 * @param WP_User $student The student.
	 * @param array   $program Their cached program row.
	 * @param bool    $create  Whether to create the row when there is none.
	 * @return string|WP_Error Record ID; in site mode an enrollment key.
	 */
	public static function record_for( WP_User $student, array $program, $create = false ) {
		if ( self::on_site() ) {
			$key = WPCPM_Student_Report_Form::enrollment_key( $student->ID );

			return '' !== $key ? $key : new WP_Error( 'wpcpm_feedback_none', __( 'You have no feedback record yet.', 'wpcredits-program-manager' ) );
		}

		// Which institution the site says this student belongs to, and only when it is a record
		// ID: the stamp is an Institutions record and the link column takes record IDs, so a name
		// that slipped in would be refused for the whole write.
		$institution = trim( (string) get_user_meta( $student->ID, WPCPM_Students_Sync::META_INSTITUTION, true ) );
		$institution = WPCPM_Mentors_Sync::is_record_id( $institution ) ? $institution : '';

		$known   = trim( (string) get_user_meta( $student->ID, self::META_RECORD, true ) );
		$trusted = self::trusted_record( $student->ID, $institution );

		if ( '' !== $trusted ) {
			return $trusted;
		}

		$email = isset( $program['email'] ) ? trim( (string) $program['email'] ) : '';
		$email = '' !== $email ? $email : trim( (string) $student->user_email );

		if ( '' === $email ) {
			return new WP_Error( 'wpcpm_feedback_no_email', __( 'Your record has no email address, so your feedback could not be matched to it.', 'wpcredits-program-manager' ) );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );

		$page = $airtable->fetch_page(
			$settings['feedback_table'],
			array(
				// Case-insensitively: an address typed into a survey form and one held on the
				// roster differ by case often enough to matter, and a miss here does not read as a
				// miss - it silently starts a second row.
				'formula' => sprintf( 'LOWER({Email}) = LOWER(%s)', self::quote( $email ) ),
				// `Institution` comes back in the same read rather than a second one, because the
				// answer to "which of these rows is this student's" is on it. See `preferred()`.
				'fields'  => array( 'Email', 'Institution' ),
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$record = self::preferred( $page['records'], $institution );

		if ( '' !== $record ) {
			update_user_meta( $student->ID, self::META_RECORD, $record );
			update_user_meta( $student->ID, self::META_RECORD_PLACEMENT, $institution );

			return $record;
		}

		// The address has no row at all any more, but a stamp says it once did. The row was
		// deleted in the base; the stamp is not evidence of anything now, and creating a fresh
		// row below is the right answer for a student who came to write.
		if ( '' !== $known && ! $create ) {
			return new WP_Error( 'wpcpm_feedback_none', __( 'You have no feedback record yet.', 'wpcredits-program-manager' ) );
		}

		if ( ! $create ) {
			return new WP_Error( 'wpcpm_feedback_none', __( 'You have no feedback record yet.', 'wpcredits-program-manager' ) );
		}

		$cells = array(
			'Name'  => isset( $program['name'] ) && '' !== $program['name'] ? (string) $program['name'] : $student->display_name,
			'Email' => $email,
		);

		// The track, where it is one. A finished student's status is a state rather than a course,
		// and writing "Graduate" into a column whose choices are the two courses would be refused.
		if ( ! empty( $program['program'] ) && WPCPM_Program::is_track( $program['program'] ) ) {
			$cells['Course'] = (string) $program['program'];
		}

		// The institution, on the row this student's answers will live on. It is linked on all 834
		// existing rows, and the semester report fetches Feedback by address and then keeps only
		// the rows whose link is empty or names the institution it is writing about: a new row
		// with no link would be read by every institution rather than by none, and a consent
		// given on it would be printed by a school this student never attended.
		if ( '' !== $institution ) {
			$cells['Institution'] = array( $institution );
		}

		$created = $airtable->create_records( $settings['feedback_table'], array( array( 'fields' => $cells ) ) );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		if ( empty( $created[0] ) ) {
			return new WP_Error( 'wpcpm_feedback_not_created', __( 'Your feedback record could not be created.', 'wpcredits-program-manager' ) );
		}

		update_user_meta( $student->ID, self::META_RECORD, (string) $created[0] );
		update_user_meta( $student->ID, self::META_RECORD_PLACEMENT, $institution );

		return (string) $created[0];
	}

	/**
	 * The Feedback row a student's stamp names, when the stamp is still to be believed; '' otherwise.
	 *
	 * **The stamp is believed only when it was made with what the site knows now.** A student the
	 * site cannot place has nothing to prefer between rows, so their stamp stands; a placed
	 * student's stamp stands when it was resolved against that same institution. Anything else - a
	 * stamp from before the placement was known, or from a different placement - is the coin toss
	 * described on `META_RECORD_PLACEMENT`, and `record_for()` resolves it again, once, and
	 * re-stamps it, so the cost is one read per change of knowledge and not one per render. Public
	 * because the students sync reads a pending student's course off the same row.
	 *
	 * @param int    $user_id     The student's account.
	 * @param string $institution The Institutions record ID the student is placed at, or ''.
	 * @return string Record ID, or ''.
	 */
	public static function trusted_record( $user_id, $institution ) {
		$known = trim( (string) get_user_meta( (int) $user_id, self::META_RECORD, true ) );

		if ( '' === $known ) {
			return '';
		}

		$institution  = trim( (string) $institution );
		$resolved_for = trim( (string) get_user_meta( (int) $user_id, self::META_RECORD_PLACEMENT, true ) );

		return ( '' === $institution || $resolved_for === $institution ) ? $known : '';
	}

	/**
	 * The `Course` each of a batch of students' Feedback rows names, in one read.
	 *
	 * For the students sync, which seeds the course of a student waiting to graduate from it: the
	 * column says which program the row belongs to, and it is the one place the base still holds the
	 * track once the report's Status has moved on. The rows are found the way `record_for()` finds
	 * one, by address and case-insensitively, a batch of addresses in one formula. The row read is
	 * the one the student's stamp names, when the surveys still trust it and it is among the rows
	 * the address finds, and otherwise the one `preferred()` gives the surveys, so the course read
	 * is the course of the row the student's own answers are on.
	 *
	 * Reads only; nothing here writes to the base. Once the site keeps the record nothing is asked: every key answers ''.
	 *
	 * @param array          $wanted   Key => array( 'email' => address, 'institution' => the
	 *                                 Institutions record ID the student is placed at, or '',
	 *                                 'record' => the row `trusted_record()` names, or '' ).
	 * @param WPCPM_Airtable $airtable Client.
	 * @param string         $table    The Feedback table.
	 * @return array|WP_Error Key => the Course as the row holds it, '' where the row names none or
	 *                        there is no row; an error when the read was refused.
	 */
	public static function courses( array $wanted, WPCPM_Airtable $airtable, $table ) {
		if ( self::on_site() ) {
			return array_fill_keys( array_keys( $wanted ), '' );
		}

		$address = static function ( $value ) {
			return strtolower( trim( WPCPM_Airtable::flatten( $value ) ) );
		};
		$emails  = array();

		foreach ( $wanted as $student ) {
			$email = $address( isset( $student['email'] ) ? $student['email'] : '' );

			if ( '' !== $email ) {
				$emails[ $email ] = true;
			}
		}

		$rows = array();

		if ( ! empty( $emails ) ) {
			$records = $airtable->fetch_all(
				$table,
				array(
					'formula' => $airtable->formula_in( 'Email', array_keys( $emails ), true ),
					'fields'  => array( 'Email', 'Institution', 'Course' ),
				)
			);

			if ( is_wp_error( $records ) ) {
				return $records;
			}

			foreach ( (array) $records as $record ) {
				if ( isset( $record['fields']['Email'] ) ) {
					$rows[ $address( $record['fields']['Email'] ) ][] = $record;
				}
			}
		}

		$courses = array();

		foreach ( $wanted as $key => $student ) {
			// A student with no address was never asked about, so no row is theirs.
			$email   = $address( isset( $student['email'] ) ? $student['email'] : '' );
			$found   = '' !== $email && isset( $rows[ $email ] ) ? $rows[ $email ] : array();
			$trusted = isset( $student['record'] ) ? trim( (string) $student['record'] ) : '';
			$chosen  = '' !== $trusted && in_array( $trusted, array_map( 'strval', array_column( $found, 'id' ) ), true )
				? $trusted
				: self::preferred( $found, isset( $student['institution'] ) ? (string) $student['institution'] : '' );
			$course  = '';

			foreach ( $found as $record ) {
				if ( isset( $record['id'] ) && (string) $record['id'] === $chosen ) {
					$course = trim( WPCPM_Airtable::flatten( isset( $record['fields']['Course'] ) ? $record['fields']['Course'] : '' ) );
					break;
				}
			}

			$courses[ $key ] = $course;
		}

		return $courses;
	}

	/**
	 * Which of several Feedback rows for one address is this student's.
	 *
	 * About fifty addresses have more than one row in the table, so "the first one Airtable
	 * returned" is a coin toss, and until now it decided which row a student's answers went to.
	 * That is survivable for feedback and not survivable for consent: the semester report fetches
	 * Feedback by address and keeps only the rows whose `Institution` is empty or names the
	 * institution it is writing about, so a "Yes, with my name" sitting on a row linked to a
	 * different school is never read, and the student is left out of a report they agreed to
	 * appear in without anybody being told why.
	 *
	 * So: this institution's row, else one with no link at all, else the first. The middle rung is
	 * there because the report keeps unlinked rows too, and a row linked to *another* school is the
	 * one row it is certain to throw away.
	 *
	 * A student the site cannot place keeps the old answer, the first row: without an institution
	 * there is nothing to prefer, and no report fetches them by an address it does not hold.
	 *
	 * @param array  $records     Records from the address lookup, as Airtable returned them.
	 * @param string $institution Institutions record ID this student belongs to, or ''.
	 * @return string Record ID, or '' when there are no rows at all.
	 */
	private static function preferred( array $records, $institution ) {
		$first    = '';
		$unlinked = '';

		foreach ( $records as $record ) {
			if ( empty( $record['id'] ) ) {
				continue;
			}

			$id = (string) $record['id'];

			if ( '' === $first ) {
				$first = $id;
			}

			$linked = isset( $record['fields']['Institution'] )
				? array_map( 'strval', (array) $record['fields']['Institution'] )
				: array();

			if ( '' !== $institution && in_array( $institution, $linked, true ) ) {
				return $id;
			}

			if ( '' === $unlinked && empty( $linked ) ) {
				$unlinked = $id;
			}
		}

		return ( '' !== $institution && '' !== $unlinked ) ? $unlinked : $first;
	}

	/**
	 * The answers already on a record.
	 *
	 * Once the site keeps the record, the feedback of the enrollment the key names (`feedback_values()`), with no cache
	 * and no request; none for a value that is no enrollment key or one no live enrollment holds.
	 *
	 * @param string $record Airtable record ID; in site mode an enrollment key.
	 * @return array|WP_Error Field name => value.
	 */
	public static function values( $record ) {
		$record = trim( (string) $record );

		if ( '' === $record ) {
			return array();
		}

		if ( self::on_site() ) {
			$enrollment = self::enrollment_of( $record );

			return null === $enrollment ? array() : self::feedback_values( $enrollment );
		}

		$key    = self::CACHE_PREFIX . md5( $record );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$result   = $airtable->get_record( $settings['feedback_table'], $record );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$fields = isset( $result['fields'] ) && is_array( $result['fields'] ) ? $result['fields'] : array();

		set_transient( $key, $fields, self::CACHE_TTL );

		return $fields;
	}

	/**
	 * The answers on a record before a save of the last form (1.123.95): the record cache when it holds them, else one
	 * read on a short timeout (`WPCPM_Student_Graduation::REQUEST_MAX`), so the save waits on it for seconds at most.
	 *
	 * @param string $record Airtable record ID.
	 * @return array Field name => value; empty when the row could not be read.
	 */
	private static function prior_answers( $record ) {
		// Once the site keeps the record the answers are read from the enrollment, with no request.
		if ( self::on_site() ) {
			return self::values( $record );
		}

		$cached = get_transient( self::CACHE_PREFIX . md5( (string) $record ) );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$read     = $airtable->set_timeout( WPCPM_Student_Graduation::REQUEST_MAX )->get_record( $settings['feedback_table'], (string) $record );

		return ( ! is_wp_error( $read ) && isset( $read['fields'] ) && is_array( $read['fields'] ) ) ? $read['fields'] : array();
	}

	/**
	 * Forget a cached record.
	 *
	 * @param string $record Airtable record ID.
	 */
	public static function forget( $record ) {
		delete_transient( self::CACHE_PREFIX . md5( (string) $record ) );
	}

	/**
	 * A stable form key for an Airtable column name.
	 *
	 * The same scheme the report form uses, and for the same reason: these names contain spaces,
	 * apostrophes, asterisks and question marks, and one of them is 108 characters long.
	 *
	 * @param string $name Airtable field name.
	 * @return string
	 */
	public static function key( $name ) {
		return 'f' . substr( md5( (string) $name ), 0, 12 );
	}

	/**
	 * The nonce field's name for one form.
	 *
	 * @param string $form_key Form key.
	 * @return string
	 */
	private static function nonce_name( $form_key ) {
		return '_wpcpm_feedback_' . sanitize_key( $form_key );
	}

	/**
	 * Quote a string for a formula.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	private static function quote( $value ) {
		return "'" . str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value ) . "'";
	}

	/**
	 * Whether the person on this request is the student themselves.
	 *
	 * Deliberately not a capability. `WPCPM_Student_Report_Form::user_can_edit()` answers "may
	 * this page be filled in", and a program manager passes it; the permissions box asks a
	 * different question, "is this person's own name being given away", and no capability can
	 * stand in for that. Both the form and the handler ask this one so they cannot disagree.
	 *
	 * @param int $student_id The student the form is about.
	 * @return bool
	 */
	private static function is_self( $student_id ) {
		$student_id = (int) $student_id;

		return $student_id > 0 && get_current_user_id() === $student_id;
	}


	/*
	 * Rendering
	 * --------------------------------------------------------------------
	 */

	/**
	 * What `render()` reads before it draws: the record, the enrollment the card shows, the forms this student is asked,
	 * their answers and which of the forms are open.
	 *
	 * @param WP_User $student The student.
	 * @param array   $program Their cached program row.
	 * @return array{site:bool,record:mixed,shown:string,drawn:string,earlier:bool,enrollment:mixed,keys:string[],ready:bool,forms:array,can:bool,values:array,unread:bool,unlocked:string[]}
	 *               `ready` is false while there is no record to draw the forms from.
	 */
	private static function read_forms( WP_User $student, array $program ) {
		$site = self::on_site();

		// Once the site keeps the record, the forms and the answers drawn are those of the enrollment the card shows
		// (`shown_key()`), which may be an earlier track asked in the address; one that is not the enrollment the card
		// works on (`record_for()`) is drawn read-only for everybody, takes no outcome and no kept typing (they are the
		// current card's), and draws no note of its own, since the card says once above what is shown. The shown
		// enrollment is read once.
		$record     = self::record_for( $student, $program );
		$shown      = $site ? WPCPM_Student_Report_Form::shown_key( $student->ID ) : '';
		$drawn      = $site && ! is_wp_error( $record ) ? (string) $record : '';
		$earlier    = $site && $shown !== $drawn;
		$enrollment = $site ? self::enrollment_of( $shown ) : null;
		$keys       = $site ? self::forms_for_state( $enrollment ) : self::forms_for( $program );
		$read       = array(
			'site'       => $site,
			'record'     => $record,
			'shown'      => $shown,
			'drawn'      => $drawn,
			'earlier'    => $earlier,
			'enrollment' => $enrollment,
			'keys'       => $keys,
			'ready'      => false,
			'forms'      => array(),
			'can'        => false,
			'values'     => array(),
			'unread'     => false,
			'unlocked'   => array(),
		);

		if ( empty( $keys ) || ( $site && '' === $drawn && '' === $shown ) ) {
			return $read;
		}

		$forms = self::forms();
		$can   = WPCPM_Student_Report_Form::user_can_edit( $student->ID ) && ( ! $site || ( '' !== $drawn && $drawn === $shown ) );

		if ( $site ) {
			$values = null === $enrollment ? array() : self::feedback_values( $enrollment );
		} else {
			$values = is_wp_error( $record ) ? array() : self::values( $record );
		}

		// A record that could not be read is not the same as a student who has not answered yet.
		// The forms still render - they are blank either way - but a failed read must not be shown
		// as "you have answered nothing", which invites somebody to type it all in again over
		// answers that are already there.
		$unread = is_wp_error( $values );
		$values = $unread ? array() : $values;

		$read['ready']    = true;
		$read['forms']    = $forms;
		$read['can']      = $can;
		$read['values']   = $values;
		$read['unread']   = $unread;
		$read['unlocked'] = self::unlocked( $keys, $forms, $values );

		return $read;
	}

	/**
	 * The forms this student has open and has not finished, of the record `render()` draws.
	 *
	 * @param WP_User $student The student.
	 * @param array   $program Their cached program row.
	 * @return array<int, array{key:string,title:string}> Empty while the record or its answers cannot be read, or when
	 *                                                  an earlier track is the one drawn.
	 */
	public static function waiting_forms( WP_User $student, array $program ): array {
		$read = self::read_forms( $student, $program );

		if ( ! $read['ready'] || $read['unread'] || $read['earlier'] || is_wp_error( $read['record'] ) ) {
			return array();
		}

		$waiting = array();

		foreach ( $read['unlocked'] as $key ) {
			if ( isset( $read['forms'][ $key ] ) && ! self::is_complete( $read['forms'][ $key ], $read['values'] ) ) {
				$waiting[] = array(
					'key'   => (string) $key,
					'title' => isset( $read['forms'][ $key ]['title'] ) ? (string) $read['forms'][ $key ]['title'] : '',
				);
			}
		}

		return $waiting;
	}

	/**
	 * Whether the feedback forms are drawn on the shared parts: only while the
	 * report-cards surface is active and on.
	 *
	 * @return bool
	 */
	private static function parts() {
		return class_exists( 'WPCPM_UI', false ) && WPCPM_UI::on() && 'report-cards' === WPCPM_UI::surface();
	}

	/**
	 * Insert pre-escaped HTML attributes right after an opening prefix.
	 *
	 * @param string $html   Escaped markup.
	 * @param string $prefix Exact prefix to insert after.
	 * @param string $attrs  Pre-escaped attributes, starting with a space.
	 * @return string
	 */
	private static function inject_attrs( $html, $prefix, $attrs ) {
		if ( '' === $attrs ) {
			return $html;
		}

		$at = strpos( $html, $prefix );

		if ( false === $at ) {
			return $html;
		}

		return substr_replace( $html, $prefix . $attrs, $at, strlen( $prefix ) );
	}

	/**
	 * Every form this student is asked, each in a disclosure of its own.
	 *
	 * **One Airtable read for all of them**, because they are four views of one record - so
	 * opening the section costs what opening one form costs, and the answers a student already gave
	 * are in the boxes rather than asked for twice.
	 *
	 * @param WP_User $student The student.
	 * @param array   $program Their cached program row.
	 */
	public static function render( WP_User $student, array $program ) {
		$read = self::read_forms( $student, $program );

		if ( empty( $read['keys'] ) ) {
			return;
		}

		if ( self::parts() ) {
			self::render_parts( $student, $read );

			return;
		}

		$record = $read['record'];

		// No enrollment of the card's own and none shown: nothing can be read or changed here, so the section says so
		// rather than drawing blank forms a save could not land anywhere.
		if ( ! $read['ready'] ) {
			self::render_message();

			printf(
				'<h4 class="wpcpm-student__heading wpcpm-feedback__title">%s</h4>',
				esc_html__( 'Feedback forms', 'wpcredits-program-manager' )
			);
			printf( '<p class="wpcpm-student__note">%s</p>', esc_html( is_wp_error( $record ) ? $record->get_error_message() : '' ) );

			return;
		}

		$earlier  = $read['earlier'];
		$keys     = $read['keys'];
		$forms    = $read['forms'];
		$can      = $read['can'];
		$values   = $read['values'];
		$unread   = $read['unread'];
		$unlocked = $read['unlocked'];

		// `user_can_edit()` is true for a program manager as well as for the student, and one box
		// on this page turns on which of the two is reading: a permission is only a permission
		// when the person it is about gave it. So who the reader is travels down with `$can`
		// rather than being asked again three functions lower, where it would be easy to forget.
		$is_self = self::is_self( $student->ID );

		// The outcome of a send is said inside the form it was sent from, which is drawn open, and
		// a refused form is drawn from what was sent (1.123.58, CARD-01 and CARD-09). Said above the
		// heading only when that form is not drawn on this page.
		$sent_from = $earlier ? '' : self::sent_from();

		if ( ! $earlier && ! in_array( $sent_from, $unlocked, true ) ) {
			self::render_message();
		}

		// A heading of its own, because these are a different errand from the report above them.
		// It is an <h4> under the section's <h3>, not another <h3>: they belong to the Report form
		// section, and a heading outline that says otherwise is wrong to a screen reader even
		// where it looks right on screen.
		printf(
			'<h4 class="wpcpm-student__heading wpcpm-feedback__title">%s</h4>',
			esc_html__( 'Feedback forms', 'wpcredits-program-manager' )
		);

		// Said once, under the heading. They sit in the same section as the report form and look
		// the same, so without this a student would reasonably assume these count towards their
		// credits - and answer them the way somebody answers a marked question.
		//
		// **The exception is named here rather than left to be discovered.** The permissions box
		// at the end of the last form is the one place an answer can reach the institution, and a
		// promise that is true everywhere except in one box is not a promise a student can act on.
		printf(
			'<p class="wpcpm-student__note wpcpm-feedback__intro">%s</p>',
			esc_html__( 'The forms below are feedback about the program itself. They are not part of your report, they are not marked, and your institution does not see them, so please say what you actually think. The one exception is the permissions box at the end of the last form: it asks what your institution may put in its own semester report, and nothing from it is shared unless you say yes.', 'wpcredits-program-manager' )
		);

		if ( $unread ) {
			printf(
				'<p class="wpcpm-student__note wpcpm-report__error">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the reason the record could not be read. */
						__( 'Your earlier answers could not be loaded just now: %s Anything you have already sent is safe. Try reloading the page before filling these in again.', 'wpcredits-program-manager' ),
						$values instanceof WP_Error ? $values->get_error_message() : ''
					)
				)
			);
		}

		// **One stage at a time.** A form appears once the one before it is finished, so the answers
		// arrive in the order they are asked about rather than all at the end - which is the whole
		// point of asking the same three questions three times. See `unlocked()`, asked above.
		foreach ( $unlocked as $key ) {
			if ( isset( $forms[ $key ] ) ) {
				// A form whose send the freeze refused is drawn as one just sent, from what it kept, at every drawing
				// while it is kept (`held()`).
				$held = $can ? self::held( $key, $student->ID ) : null;

				self::render_form( $key, $forms[ $key ], $student, $values, $can, $is_self, $key === $sent_from || null !== $held, $held, ! $earlier );
			}
		}

		// Said only when there is something still to come, and only to the person who can act on it:
		// a form that is simply absent looks like a form that was taken away.
		if ( $can && count( $unlocked ) < count( $keys ) ) {
			printf(
				'<p class="wpcpm-student__note wpcpm-feedback__locked">%s</p>',
				esc_html__( 'The next form appears once you have answered everything in this one. There is no rush: they are asked at different points in the program.', 'wpcredits-program-manager' )
			);
		}
	}

	/**
	 * Which of a student's forms are open to them.
	 *
	 * Each stage waits for the one before it to be finished. The surveys are meant to be answered
	 * *at* each stage - the three repeated questions only mean something if the answers are months
	 * apart - and a student who opens all three on their last day gives three copies of one opinion.
	 *
	 * **A form that has already been started is never taken away.** Answers given before this rule
	 * existed, or given in a different order, would otherwise be stranded behind a form somebody had
	 * left incomplete, with no way to reach them and nothing on screen to say why.
	 *
	 * @param string[] $keys   The forms this student is eligible for, in order.
	 * @param array    $forms  All form definitions.
	 * @param array    $values Answers on the record.
	 * @return string[]
	 */
	public static function unlocked( array $keys, array $forms, array $values ) {
		$open    = array();
		$blocked = false;

		foreach ( $keys as $key ) {
			if ( ! isset( $forms[ $key ] ) ) {
				continue;
			}

			$form = $forms[ $key ];

			if ( ! $blocked || self::answered( $form, $values ) > 0 ) {
				$open[] = $key;
			}

			if ( ! self::is_complete( $form, $values ) ) {
				$blocked = true;
			}
		}

		return $open;
	}

	/**
	 * One form.
	 *
	 * @param string  $key     Form key.
	 * @param array   $form    Form definition.
	 * @param WP_User $student The student.
	 * @param array   $values  Answers already on the record.
	 * @param bool    $can     Whether it may be filled in.
	 * @param bool    $is_self Whether the reader is the student themselves.
	 * @param bool    $sent    Whether the last send came from this form: it is drawn open with its
	 *                         outcome inside, and from what was sent when that was refused.
	 * @param array   $held    What a send refused under the freeze kept for this form (`held()`), or null.
	 * @param bool    $note    Whether a form that may not be filled in says why; false on an opened earlier track.
	 */
	private static function render_form( $key, array $form, WP_User $student, array $values, $can, $is_self, $sent = false, $held = null, $note = true ) {
		list( $answered, $asking ) = self::progress( $form, $values );

		if ( is_array( $held ) ) {
			$kept = $held;
		} else {
			$kept = $sent && $can ? WPCPM_Flash::kept( self::kept_form( $key, $student->ID ) ) : array(
				'values'   => array(),
				'problems' => array(),
			);
		}

		// Drawn from what was sent, never from the record, after a refusal: the count above still
		// says what the record holds.
		foreach ( array_keys( $form['fields'] ) as $name ) {
			$field_key = self::key( $name );

			if ( array_key_exists( $field_key, $kept['values'] ) ) {
				$values[ $name ] = $kept['values'][ $field_key ];
			}
		}

		$problems = $kept['problems'];

		printf(
			'<details class="wpcpm-report__disclosure wpcpm-feedback" id="wpcpm-feedback-%1$s"%2$s>',
			esc_attr( $key ),
			$sent ? ' open' : ''
		);

		// The count says what is done, not how much there is to do: "6 of 9 answered" is progress,
		// while the field count the report form used to carry read as a list of chores. It counts
		// **the questions being asked**, so a finished form says "9 of 9" rather than sitting a
		// question short for a follow-up nobody triggered - which now decides whether the next form
		// appears, and would be an unfixable "not finished" if it counted the wrong total.
		printf(
			'<summary class="wpcpm-report__toggle">%1$s%2$s</summary>',
			esc_html( $form['title'] ),
			$answered
				? sprintf(
					' <span class="wpcpm-report__count">%s</span>',
					esc_html(
						$answered >= $asking
							? __( 'all answered', 'wpcredits-program-manager' )
							: sprintf(
								/* translators: 1: number of questions answered, 2: number of questions being asked. */
								__( '%1$s of %2$s answered', 'wpcredits-program-manager' ),
								number_format_i18n( $answered ),
								number_format_i18n( $asking )
							)
					)
				)
				: ''
		);

		echo '<div class="wpcpm-report__body">';

		if ( $sent ) {
			// While the record is frozen, the freeze's sentence goes with what it kept at every drawing.
			self::render_message( is_array( $held ) && self::frozen() ? 'feedback-frozen' : '' );
		}

		printf( '<p class="wpcpm-student__note">%s</p>', esc_html( $form['note'] ) );

		if ( $can ) {
			printf(
				'<form class="wpcpm-report wpcpm-feedback__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-feedback>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Sending…', 'wpcredits-program-manager' )
			);

			// A nonce field of its own name per form, not the default `_wpnonce`. The name is also
			// the input's `id`, and three surveys plus the report and hours forms on one page
			// would otherwise put five elements with `id="_wpnonce"` in the document - which is
			// invalid, and makes `getElementById` on this page a coin toss.
			wp_nonce_field( self::ACTION_SAVE . '_' . (int) $student->ID . '_' . $key, self::nonce_name( $key ) );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SAVE ) );
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
			printf( '<input type="hidden" name="form" value="%s" />', esc_attr( $key ) );

			echo self::summary( $form, $problems ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.
		} else {
			if ( $note ) {
				printf(
					'<p class="wpcpm-student__note">%s</p>',
					esc_html__( 'This is the student\'s own feedback, so it is shown here but not editable.', 'wpcredits-program-manager' )
				);
			}

			echo '<div class="wpcpm-report wpcpm-feedback__form wpcpm-report--readonly">';
		}

		$anchors = array_filter(
			$form['fields'],
			static function ( $spec ) {
				return ! empty( $spec['anchor'] );
			}
		);

		if ( ! empty( $anchors ) ) {
			printf(
				'<fieldset class="wpcpm-report__group wpcpm-feedback__group"><legend>%1$s</legend><p class="wpcpm-report__note">%2$s</p>',
				esc_html__( 'The same three, every time', 'wpcredits-program-manager' ),
				esc_html__( 'Asked at each stage on the same scale, so your answers can be read as a line rather than as three separate snapshots.', 'wpcredits-program-manager' )
			);

			foreach ( $anchors as $name => $spec ) {
				self::render_field( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can, self::problem_for( $name, $problems ) );
			}

			echo '</fieldset>';
		}

		$rest        = array_diff_key( $form['fields'], $anchors );
		$permissions = array();

		printf(
			'<fieldset class="wpcpm-report__group wpcpm-feedback__group"><legend>%s</legend>',
			esc_html__( 'This stage', 'wpcredits-program-manager' )
		);

		foreach ( $rest as $name => $spec ) {
			if ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) {
				$permissions[ $name ] = $spec;
				continue;
			}

			self::render_field( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can, self::problem_for( $name, $problems ) );
		}

		echo '</fieldset>';

		if ( ! empty( $permissions ) ) {
			// Its own box, its own heading, and a sentence saying it is optional. These are all
			// about what may be done with somebody's name, and a student declining them must not
			// feel it reflects on the answers above.
			printf(
				'<fieldset class="wpcpm-report__group wpcpm-feedback__group wpcpm-feedback__group--permissions"><legend>%1$s</legend><p class="wpcpm-report__note">%2$s</p>',
				esc_html__( 'Permissions', 'wpcredits-program-manager' ),
				esc_html__( 'Optional, and separate from the feedback above. These are the only answers on this page that anyone outside the program sees, and only if you say yes. Leaving them blank changes nothing about your report or your place on the program.', 'wpcredits-program-manager' )
			);

			// **Read-only for anybody but the student**, said out loud rather than left as a row of
			// grayed-out boxes nobody can explain. A manager can fill in the rest of this form on a
			// student's behalf, and that is useful; a manager choosing "Yes, with my name" here
			// would be a consent nobody gave, recorded under the student's name in a document their
			// university prints. `handle_save()` refuses the write as well, because a disabled
			// control is a courtesy to the browser and not a rule.
			if ( $can && ! $is_self ) {
				printf(
					'<p class="wpcpm-report__note">%s</p>',
					esc_html__( 'Only the student can answer these. Their answers are shown here so you can see what they said.', 'wpcredits-program-manager' )
				);
			}

			foreach ( $permissions as $name => $spec ) {
				self::render_field( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can && $is_self, self::problem_for( $name, $problems ) );
			}

			echo '</fieldset>';
		}

		if ( $can ) {
			printf(
				'<p class="wpcpm-report__submit"><button type="submit" class="wpcpm-button">%s</button></p>',
				esc_html__( 'Save my answers', 'wpcredits-program-manager' )
			);
		}

		echo $can ? '</form>' : '</div>';
		echo '</div>';
		echo '</details>';
	}

	/**
	 * What a refused send keeps its answers under: the form and the student's record, or their
	 * account where the site knows no record (1.123.58).
	 *
	 * @param string $form_key   The form.
	 * @param int    $student_id The student.
	 * @return string
	 */
	private static function kept_form( $form_key, $student_id ) {
		$record = get_user_meta( (int) $student_id, WPCPM_Students_Sync::META_RECORD_ID, true );
		$record = is_string( $record ) ? sanitize_text_field( $record ) : '';

		return 'feedback:' . sanitize_key( (string) $form_key ) . ':' . ( '' !== $record ? $record : 'user-' . (int) $student_id );
	}

	/**
	 * Which form the last send came from, on the request its redirect lands on, or ''.
	 *
	 * @return string
	 */
	private static function sent_from() {
		return sanitize_key( (string) WPCPM_Flash::take( 'feedback-form' ) );
	}

	/**
	 * The sentence a question was refused with on the last send, or ''.
	 *
	 * @param string $name     Airtable field name.
	 * @param array  $problems Form key => sentence.
	 * @return string
	 */
	private static function problem_for( $name, array $problems ) {
		$key = self::key( $name );

		return isset( $problems[ $key ] ) && is_string( $problems[ $key ] ) ? $problems[ $key ] : '';
	}

	/**
	 * The summary a refused form opens with, or '' when no answer was refused (1.123.58).
	 *
	 * @param array $form     Form definition.
	 * @param array $problems Form key => sentence.
	 * @return string
	 */
	private static function summary( array $form, array $problems ) {
		if ( array() === $problems ) {
			return '';
		}

		$map = array();

		foreach ( $form['fields'] as $name => $spec ) {
			$key         = self::key( $name );
			$map[ $key ] = array(
				'id'    => 'wpcpm-feedback-' . $key,
				'label' => isset( $spec['label'] ) ? (string) $spec['label'] : (string) $name,
			);
		}

		return WPCPM_Form_Errors::summary( $problems, $map, array( 'level' => 3 ) );
	}

	/**
	 * How many of a form's questions already have an answer.
	 *
	 * @param array $form   Form definition.
	 * @param array $values Answers on the record.
	 * @return int
	 */
	private static function answered( array $form, array $values ) {
		list( $done ) = self::progress( $form, $values );

		return $done;
	}

	/**
	 * How far through a form somebody is: answered, and how many there are to answer.
	 *
	 * **Only the questions that actually apply are counted**, on both sides of the count. A
	 * conditional follow-up nobody triggered is not a question this student has left blank, and a
	 * form stuck at "8 of 9" for a question that will never be asked reads as unfinished forever -
	 * which matters more since the next stage waits on this one being finished.
	 *
	 * The optional permissions are left out entirely. They say they are optional, and a student who
	 * declines both must not be told they have not finished.
	 *
	 * @param array $form   Form definition.
	 * @param array $values Answers on the record.
	 * @return array{0:int,1:int} Answered, and the number that apply.
	 */
	private static function progress( array $form, array $values ) {
		$done  = 0;
		$total = 0;

		foreach ( $form['fields'] as $name => $spec ) {
			if ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) {
				continue;
			}

			if ( ! self::applies( $spec, $values ) ) {
				continue;
			}

			++$total;

			if ( self::has_answer( isset( $values[ $name ] ) ? $values[ $name ] : null ) ) {
				++$done;
			}
		}

		return array( $done, $total );
	}

	/**
	 * Whether a stored value counts as an answer.
	 *
	 * @param mixed $value Value from the record.
	 * @return bool
	 */
	private static function has_answer( $value ) {
		if ( null === $value ) {
			return false;
		}

		if ( is_array( $value ) ) {
			return ! empty( $value );
		}

		// A ticked checkbox is `true`; an unticked one is absent. An empty string is what Airtable
		// keeps for a cleared text box, and is not an answer.
		if ( is_bool( $value ) ) {
			return true;
		}

		return is_scalar( $value ) && '' !== trim( (string) $value );
	}

	/**
	 * Whether a conditional question is being asked at all.
	 *
	 * The server's copy of the rule the script reads out of `data-wpcpm-when`. Both take the same
	 * definition from `forms()`, so they cannot disagree about what a poor answer is.
	 *
	 * @param array $spec   Field spec.
	 * @param array $values Answers on the record.
	 * @return bool
	 */
	private static function applies( array $spec, array $values ) {
		if ( empty( $spec['when'] ) ) {
			return true;
		}

		foreach ( $spec['when'] as $rule ) {
			$current = isset( $values[ $rule['field'] ] ) ? $values[ $rule['field'] ] : '';
			$current = is_scalar( $current ) ? (string) $current : '';

			// Compared as strings: a rating comes back from Airtable as a number and the rule is
			// written as `'1'`.
			if ( in_array( $current, array_map( 'strval', (array) $rule['values'] ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether every question a form is currently asking has been answered.
	 *
	 * @param array $form   Form definition.
	 * @param array $values Answers on the record.
	 * @return bool
	 */
	public static function is_complete( array $form, array $values ) {
		list( $done, $total ) = self::progress( $form, $values );

		return $total > 0 && $done === $total;
	}

	/**
	 * One question.
	 *
	 * @param string $name  Airtable field name.
	 * @param array  $spec  Field spec.
	 * @param mixed  $value   Current answer.
	 * @param bool   $can     Whether it may be answered.
	 * @param string $problem The sentence it was refused with on the last send, or '' (1.123.58).
	 */
	private static function render_field( $name, array $spec, $value, $can, $problem = '' ) {
		$key  = self::key( $name );
		$id   = 'wpcpm-feedback-' . $key;
		$type = isset( $spec['type'] ) ? $spec['type'] : 'textarea';
		$dis  = $can ? '' : ' disabled="disabled"';

		// A refused answer is marked at its control, its sentence beside it (1.123.58, CARD-02).
		$marks = '' === $problem ? '' : WPCPM_Form_Errors::attrs( $id, $problem );

		// The conditional questions carry their rule in the markup rather than in the script, so
		// the script is one rule reader instead of one branch per question - and so a rule changed
		// in `forms()` cannot go out of step with a copy of it in JavaScript.
		$conditional = '';

		if ( ! empty( $spec['when'] ) ) {
			$rules = array();

			foreach ( $spec['when'] as $rule ) {
				$rules[] = array(
					'field'  => self::key( $rule['field'] ),
					'values' => array_values( (array) $rule['values'] ),
				);
			}

			$conditional = sprintf( ' data-wpcpm-when="%s"', esc_attr( wp_json_encode( $rules ) ) );
		}

		printf(
			'<div class="wpcpm-field wpcpm-field--%1$s%2$s"%3$s>',
			esc_attr( $type ),
			$conditional ? ' wpcpm-field--conditional' : '',
			$conditional // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped above.
		);

		// A rating and a checkbox have no single control to point a `for` at - the rating is a row
		// of radios, and the checkbox's own label is the question. Both carry the accessible
		// grouping on the `<fieldset>` inside instead.
		if ( 'rating' === $type ) {
			printf( '<span class="wpcpm-field__label">%s</span>', esc_html( $spec['label'] ) );
			self::render_rating( $key, $spec, $value, $can, $problem );
		} elseif ( 'checkbox' === $type ) {
			printf(
				'<label class="wpcpm-feedback__consent"><input type="checkbox"%5$s name="feedback[%1$s]" value="1"%2$s%3$s%6$s /> <span>%4$s</span></label>',
				esc_attr( $key ),
				self::is_ticked( $value ) ? ' checked="checked"' : '',
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				esc_html( $spec['label'] ),
				'' === $problem ? '' : ' id="' . esc_attr( $id ) . '"',
				$marks // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Form_Errors::attrs(), which escapes.
			);
		} elseif ( 'select' === $type ) {
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $spec['label'] ) );
			printf(
				'<select id="%1$s" name="feedback[%2$s]" data-wpcpm-field="%2$s"%3$s%4$s>',
				esc_attr( $id ),
				esc_attr( $key ),
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				$marks // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Form_Errors::attrs(), which escapes.
			);

			// A blank first option, selected when there is no answer: without one the browser
			// pre-selects the first real choice, and an untouched form would send an opinion
			// nobody expressed.
			printf(
				'<option value=""%1$s>%2$s</option>',
				( null === $value || '' === $value ) ? ' selected="selected"' : '',
				esc_html__( 'No answer', 'wpcredits-program-manager' )
			);

			foreach ( $spec['choices'] as $choice ) {
				printf(
					'<option value="%1$s"%2$s>%3$s</option>',
					esc_attr( $choice ),
					selected( (string) $value, (string) $choice, false ),
					// The value is the base's own; what is read is in the reader's language.
					esc_html( self::choice_label( $choice ) )
				);
			}

			echo '</select>';
		} else {
			printf( '<label for="%1$s">%2$s</label>', esc_attr( $id ), esc_html( $spec['label'] ) );
			printf(
				'<textarea id="%1$s" name="feedback[%2$s]" rows="3" maxlength="%3$d"%4$s%6$s>%5$s</textarea>',
				esc_attr( $id ),
				esc_attr( $key ),
				(int) self::MAX_TEXT,
				$dis, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of two literals above.
				esc_textarea( is_scalar( $value ) ? (string) $value : '' ),
				$marks // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Form_Errors::attrs(), which escapes.
			);
		}

		echo '' === $problem ? '' : WPCPM_Form_Errors::problem( $id, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().

		echo '</div>';
	}

	/**
	 * Whether a checkbox's answer is a tick: true from the record, `1` from a send drawn again.
	 *
	 * @param mixed $value The answer.
	 * @return bool
	 */
	private static function is_ticked( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		return is_scalar( $value ) && in_array( strtolower( trim( (string) $value ) ), array( '1', 'true' ), true );
	}

	/**
	 * A one-to-five scale.
	 *
	 * Radio buttons rather than stars: they work without JavaScript, they are operable from the
	 * keyboard, a screen reader announces which of five is chosen, and the ends are labeled - so
	 * nobody has to guess whether 1 is the good end.
	 *
	 * @param string $key   Field key.
	 * @param array  $spec  Field spec.
	 * @param mixed  $value   Current answer.
	 * @param bool   $can     Whether it may be answered.
	 * @param string $problem The sentence it was refused with on the last send, or '' (1.123.58).
	 * @param bool   $legend  Whether the scale needs its own question legend.
	 */
	private static function render_rating( $key, array $spec, $value, $can, $problem = '', $legend = true ) {
		$max  = isset( $spec['max'] ) ? (int) $spec['max'] : 5;
		$ends = isset( $spec['ends'] ) ? $spec['ends'] : array( '', '' );

		// **Stars, because the column is a star column.** Every one of these is an Airtable `rating`
		// field with `icon: star`, so a row of numbered boxes here and five stars in the base are two
		// renderings of one answer - and the person reading the answers sees the stars.
		//
		// The star is decorative and the number is not: the glyph carries `aria-hidden`, and the
		// radio's accessible name comes from the text beside it. A screen reader announces "3 of 5",
		// which is the answer; "star" is how it happens to be drawn.
		$star = '<svg class="wpcpm-rating__star" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
			. '<path d="M12 2.6l2.9 5.9 6.5.9-4.7 4.6 1.1 6.4-5.8-3-5.8 3 1.1-6.4L2.6 9.4l6.5-.9L12 2.6z" />'
			. '</svg>';

		// A refused rating's group carries the id the summary links to and the marks its control
		// would (1.123.58).
		$id = 'wpcpm-feedback-' . $key;

		printf(
			'<fieldset class="wpcpm-rating"%3$s data-wpcpm-field="%1$s"%4$s>%2$s',
			esc_attr( $key ),
			$legend ? '<legend class="screen-reader-text">' . esc_html( $spec['label'] ) . '</legend>' : '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Label escaped here.
			// A radio group, where `aria-invalid` is a state the role takes.
			'' === $problem ? '' : ' id="' . esc_attr( $id ) . '" role="radiogroup"',
			'' === $problem ? '' : WPCPM_Form_Errors::attrs( $id, $problem ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WPCPM_Form_Errors::attrs(), which escapes.
		);

		// Named low and high rather than left to `:first-of-type`. The low end is what the steps
		// start after, so it is the element the alignment rule has to hold on to, and a scale that
		// one day renders only one end must not have that rule land on the wrong label.
		if ( '' !== $ends[0] ) {
			printf( '<span class="wpcpm-rating__end wpcpm-rating__end--low">%s</span>', esc_html( $ends[0] ) );
		}

		for ( $i = 1; $i <= $max; $i++ ) {
			printf(
				'<label class="wpcpm-rating__step"><input type="radio" name="feedback[%1$s]" value="%2$d"%3$s%4$s />%5$s<span class="screen-reader-text">%6$s</span></label>',
				esc_attr( $key ),
				(int) $i,
				checked( (string) $value, (string) $i, false ),
				$can ? '' : ' disabled="disabled"',
				$star, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A literal above.
				esc_html(
					sprintf(
						/* translators: 1: this step's number, 2: the highest number on the scale. */
						__( '%1$s of %2$s', 'wpcredits-program-manager' ),
						number_format_i18n( $i ),
						number_format_i18n( $max )
					)
				)
			);
		}

		if ( '' !== $ends[1] ) {
			printf( '<span class="wpcpm-rating__end wpcpm-rating__end--high">%s</span>', esc_html( $ends[1] ) );
		}

		echo '</fieldset>';
	}

	/**
	 * The outcome of the last send, if there is one.
	 *
	 * @param string $otherwise The outcome said when the last send left none.
	 */
	private static function render_message( $otherwise = '' ) {
		$status  = self::status();
		$message = self::message( '' !== $status ? $status : $otherwise );

		if ( empty( $message ) ) {
			return;
		}

		// Every error-toned outcome is an alert focused on load, as the hours box prints its own: Airtable's
		// refusal since the fix wave of 1.123.58, and the rest since its trial (T12). A success is a status.
		if ( 'error' === $message[0] ) {
			echo WPCPM_Dashboard_Card::message( 'error', $message[1], 'wpcpm-calls__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.

			return;
		}

		echo WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-calls__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}

	/**
	 * The feedback section on the shared parts (`WPCPM_UI`).
	 *
	 * @param WP_User $student The student.
	 * @param array   $read    What `read_forms()` read for this render.
	 */
	private static function render_parts( WP_User $student, array $read ) {
		$record = $read['record'];

		if ( ! $read['ready'] ) {
			self::render_message_parts();

			echo WPCPM_UI::heading( __( 'Feedback forms', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().
			echo WPCPM_UI::intro( is_wp_error( $record ) ? $record->get_error_message() : '', 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			return;
		}

		$earlier  = $read['earlier'];
		$keys     = $read['keys'];
		$forms    = $read['forms'];
		$can      = $read['can'];
		$values   = $read['values'];
		$unread   = $read['unread'];
		$unlocked = $read['unlocked'];
		$is_self  = self::is_self( $student->ID );

		$sent_from = $earlier ? '' : self::sent_from();

		if ( ! $earlier && ! in_array( $sent_from, $unlocked, true ) ) {
			self::render_message_parts();
		}

		echo WPCPM_UI::heading( __( 'Feedback forms', 'wpcredits-program-manager' ), 'h3' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::heading().

		// The report's page says which earlier track is open and how to close it; this page is read without that one.
		if ( $earlier ) {
			echo WPCPM_Student_Report_Form::shown_line( $student, $read['shown'], true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shown_line() escapes everything it prints.
		}

		echo WPCPM_UI::intro( __( 'The forms below are feedback about the program itself. They are not part of your report, they are not marked, and your institution does not see them, so please say what you actually think. The one exception is the permissions box at the end of the last form: it asks what your institution may put in its own semester report, and nothing from it is shared unless you say yes.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( $unread ) {
			$sentence = sprintf(
				/* translators: %s: the reason the record could not be read. */
				__( 'Your earlier answers could not be loaded just now: %s Anything you have already sent is safe. Try reloading the page before filling these in again.', 'wpcredits-program-manager' ),
				$values instanceof WP_Error ? $values->get_error_message() : ''
			);

			echo WPCPM_UI::intro( $sentence, '', '', '', 'wpcpm-report__error' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}

		foreach ( $unlocked as $key ) {
			if ( isset( $forms[ $key ] ) ) {
				$held = $can ? self::held( $key, $student->ID ) : null;

				self::render_form_parts( $key, $forms[ $key ], $student, $values, $can, $is_self, $key === $sent_from || null !== $held, $held, ! $earlier );
			}
		}

		if ( $can && count( $unlocked ) < count( $keys ) ) {
			echo WPCPM_UI::intro( __( 'The next form appears once you have answered everything in this one. There is no rush: they are asked at different points in the program.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
		}
	}

	/**
	 * One feedback form on the shared parts (`WPCPM_UI`).
	 *
	 * @param string     $key     Form key.
	 * @param array      $form    Form definition.
	 * @param WP_User    $student The student.
	 * @param array      $values  Answers already on the record.
	 * @param bool       $can     Whether it may be filled in.
	 * @param bool       $is_self Whether the reader is the student themselves.
	 * @param bool       $sent    Whether the last send came from this form.
	 * @param array|null $held    What a send refused under the freeze kept for this form, or null.
	 * @param bool       $note    Whether a form that may not be filled in says why.
	 */
	private static function render_form_parts( $key, array $form, WP_User $student, array $values, $can, $is_self, $sent = false, $held = null, $note = true ) {
		list( $answered, $asking ) = self::progress( $form, $values );

		if ( is_array( $held ) ) {
			$kept = $held;
		} else {
			$kept = $sent && $can ? WPCPM_Flash::kept( self::kept_form( $key, $student->ID ) ) : array(
				'values'   => array(),
				'problems' => array(),
			);
		}

		foreach ( array_keys( $form['fields'] ) as $name ) {
			$field_key = self::key( $name );

			if ( array_key_exists( $field_key, $kept['values'] ) ) {
				$values[ $name ] = $kept['values'][ $field_key ];
			}
		}

		$problems = $kept['problems'];
		$second   = '';

		if ( $answered ) {
			$second = $answered >= $asking
				? __( 'all answered', 'wpcredits-program-manager' )
				: sprintf(
					/* translators: 1: number of questions answered, 2: number of questions being asked. */
					__( '%1$s of %2$s answered', 'wpcredits-program-manager' ),
					number_format_i18n( $answered ),
					number_format_i18n( $asking )
				);
		}

		$fold = WPCPM_UI::inner_open(
			array(
				'title'  => (string) $form['title'],
				'second' => $second,
				'open'   => (bool) $sent,
				'id'     => 'wpcpm-feedback-' . $key,
			)
		);

		echo $fold; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::inner_open().

		if ( $sent ) {
			self::render_message_parts( is_array( $held ) && self::frozen() ? 'feedback-frozen' : '' );
		}

		echo WPCPM_UI::intro( (string) $form['note'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

		if ( $can ) {
			printf(
				'<form class="wpcpm-feedback__form" method="post" action="%1$s" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-feedback%3$s>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr__( 'Sending…', 'wpcredits-program-manager' ),
				WPCPM_Student_Report_Form::leave_attrs( array() !== $kept['values'] && ! self::frozen() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped there.
			);

			wp_nonce_field( self::ACTION_SAVE . '_' . (int) $student->ID . '_' . $key, self::nonce_name( $key ) );
			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SAVE ) );
			printf( '<input type="hidden" name="student" value="%d" />', (int) $student->ID );
			printf( '<input type="hidden" name="form" value="%s" />', esc_attr( $key ) );

			echo self::summary( $form, $problems ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Form_Errors::summary() escapes every value it prints.
		} else {
			if ( $note ) {
				echo WPCPM_UI::intro( __( 'This is the student\'s own feedback, so it is shown here but not editable.', 'wpcredits-program-manager' ), 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			}

			echo '<div class="wpcpm-feedback__form wpcpm-report--readonly">';
		}

		$anchors = array_filter(
			$form['fields'],
			static function ( $spec ) {
				return ! empty( $spec['anchor'] );
			}
		);

		if ( ! empty( $anchors ) ) {
			echo self::group_open( __( 'The same three, every time', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices().
			echo WPCPM_UI::intro( __( 'Asked at each stage on the same scale, so your answers can be read as a line rather than as three separate snapshots.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			foreach ( $anchors as $name => $spec ) {
				self::render_field_parts( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can, self::problem_for( $name, $problems ) );
			}

			echo '</fieldset>';
		}

		$rest        = array_diff_key( $form['fields'], $anchors );
		$permissions = array();

		echo self::group_open( __( 'This stage', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices().

		foreach ( $rest as $name => $spec ) {
			if ( isset( $spec['group'] ) && 'permissions' === $spec['group'] ) {
				$permissions[ $name ] = $spec;
				continue;
			}

			self::render_field_parts( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can, self::problem_for( $name, $problems ) );
		}

		echo '</fieldset>';

		if ( ! empty( $permissions ) ) {
			echo self::group_open( __( 'Permissions', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices().
			echo WPCPM_UI::intro( __( 'Optional, and separate from the feedback above. These are the only answers on this page that anyone outside the program sees, and only if you say yes. Leaving them blank changes nothing about your report or your place on the program.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().

			if ( $can && ! $is_self ) {
				echo WPCPM_UI::intro( __( 'Only the student can answer these. Their answers are shown here so you can see what they said.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::intro().
			}

			foreach ( $permissions as $name => $spec ) {
				self::render_field_parts( $name, $spec, isset( $values[ $name ] ) ? $values[ $name ] : null, $can && $is_self, self::problem_for( $name, $problems ) );
			}

			echo '</fieldset>';
		}

		if ( $can ) {
			$actions = WPCPM_UI::actions(
				array(
					WPCPM_UI::button(
						array(
							'label' => __( 'Save my answers', 'wpcredits-program-manager' ),
							'side'  => 'front',
						)
					),
				)
			);

			echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::actions() and WPCPM_UI::button().
		}

		echo $can ? '</form>' : '</div>';
		echo WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal closing markup from WPCPM_UI::inner_close().
	}

	/**
	 * Open a field group using the shared choices wrapper and legend.
	 *
	 * @param string $title The group's title.
	 * @return string Escaped opening markup.
	 */
	private static function group_open( $title ) {
		$group = WPCPM_UI::choices( array( 'legend' => $title ) );

		return substr( $group, 0, -strlen( '</fieldset>' ) );
	}

	/**
	 * One question on the shared parts (`WPCPM_UI`).
	 *
	 * @param string $name    Airtable field name.
	 * @param array  $spec    Field spec.
	 * @param mixed  $value   Current answer.
	 * @param bool   $can     Whether it may be answered.
	 * @param string $problem The sentence it was refused with on the last send, or ''.
	 */
	private static function render_field_parts( $name, array $spec, $value, $can, $problem = '' ) {
		$key         = self::key( $name );
		$id          = 'wpcpm-feedback-' . $key;
		$type        = isset( $spec['type'] ) ? $spec['type'] : 'textarea';
		$conditional = '';

		if ( ! empty( $spec['when'] ) ) {
			$rules = array();

			foreach ( $spec['when'] as $rule ) {
				$rules[] = array(
					'field'  => self::key( $rule['field'] ),
					'values' => array_values( (array) $rule['values'] ),
				);
			}

			$conditional = sprintf( ' data-wpcpm-when="%s"', esc_attr( wp_json_encode( $rules ) ) );
		}

		if ( 'rating' === $type ) {
			echo self::inject_attrs( self::group_open( (string) $spec['label'] ), '<fieldset', $conditional ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in group_open() and above.
			self::render_rating( $key, $spec, $value, $can, $problem, false );
			echo '' === $problem ? '' : WPCPM_Form_Errors::problem( $id, $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WPCPM_Form_Errors::problem().
			echo '</fieldset>';

			return;
		}

		if ( 'checkbox' === $type ) {
			$field = WPCPM_UI::choices(
				array(
					'id'      => $id,
					'name'    => 'feedback[' . $key . ']',
					'type'    => 'checkbox',
					'options' => array( '1' => (string) $spec['label'] ),
					'checked' => self::is_ticked( $value ) ? array( '1' ) : array(),
					'problem' => $problem,
				)
			);

			if ( ! $can ) {
				$field = self::inject_attrs( $field, 'value="1"', ' disabled' );
			}

			$field = self::inject_attrs( $field, '<div', $conditional );

			echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::choices() and above.

			return;
		}

		if ( 'select' === $type ) {
			$options = array( '' => __( 'No answer', 'wpcredits-program-manager' ) );

			foreach ( $spec['choices'] as $choice ) {
				$options[ (string) $choice ] = self::choice_label( $choice );
			}

			$field = WPCPM_UI::field(
				array(
					'id'       => $id,
					'name'     => 'feedback[' . $key . ']',
					'label'    => (string) $spec['label'],
					'type'     => 'select',
					'options'  => $options,
					'value'    => null === $value ? '' : (string) $value,
					'disabled' => ! $can,
					'problem'  => $problem,
				)
			);

			$field = self::inject_attrs( $field, '<select', ' data-wpcpm-field="' . esc_attr( $key ) . '"' );
			$field = self::inject_attrs( $field, '<div', $conditional );

			echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field() and above.

			return;
		}

		$field = WPCPM_UI::field(
			array(
				'id'       => $id,
				'name'     => 'feedback[' . $key . ']',
				'label'    => (string) $spec['label'],
				'type'     => 'textarea',
				'rows'     => 3,
				'value'    => is_scalar( $value ) ? (string) $value : '',
				'disabled' => ! $can,
				'attrs'    => array( 'maxlength' => (int) self::MAX_TEXT ),
				'problem'  => $problem,
			)
		);

		$field = self::inject_attrs( $field, '<div', $conditional );

		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in WPCPM_UI::field() and above.
	}

	/**
	 * The outcome of the last send on the shared parts, always through the shared message printer.
	 *
	 * @param string $otherwise The outcome said when the last send left none.
	 */
	private static function render_message_parts( $otherwise = '' ) {
		$status  = self::status();
		$message = self::message( '' !== $status ? $status : $otherwise );

		if ( empty( $message ) ) {
			return;
		}

		echo WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-calls__message' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
	}


	/*
	 * Saving
	 * --------------------------------------------------------------------
	 */

	/**
	 * Write one form's answers: to Airtable, or, once the site keeps the record, on the enrollment the card works on
	 * (`save_on_site()`). The freeze is asked first, then the mode.
	 */
	public static function handle_save() {
		$student_id = isset( $_POST['student'] ) ? absint( wp_unslash( $_POST['student'] ) ) : 0;
		$form_key   = isset( $_POST['form'] ) ? sanitize_key( wp_unslash( $_POST['form'] ) ) : '';

		check_admin_referer( self::ACTION_SAVE . '_' . $student_id . '_' . $form_key, self::nonce_name( $form_key ) );

		if ( ! WPCPM_Student_Report_Form::user_can_edit( $student_id ) ) {
			wp_die( esc_html__( 'You cannot fill in that feedback form.', 'wpcredits-program-manager' ), 403 );
		}

		// While the record is frozen for the move nothing is read or sent: the answers are kept as a refused send keeps
		// them, and the student is told until when (`WPCPM_People_Freeze::sentence()`).
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			$typed = isset( $_POST['feedback'] ) && is_array( $_POST['feedback'] )
				? wp_unslash( $_POST['feedback'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only kept, and escaped where the form draws it.
				: array();

			// Kept until it can be sent: the freeze's until time and a day more, the flash's ten minutes at the least.
			WPCPM_Flash::keep( self::kept_form( $form_key, $student_id ), self::sendable( $typed ), array(), WPCPM_People_Freeze::kept_for( WPCPM_Flash::KEPT_FOR ) );
			self::bounce( 'feedback-frozen', $form_key, $student_id );
		}

		$forms = self::forms();

		if ( ! isset( $forms[ $form_key ] ) ) {
			self::bounce( 'feedback-unknown', $form_key, $student_id );
		}

		$student = get_user_by( 'id', $student_id );

		if ( ! $student instanceof WP_User ) {
			self::bounce( 'feedback-failed', $form_key, $student_id );
		}

		$program = WPCPM_Students_Sync::get_program( $student_id );
		$form    = $forms[ $form_key ];

		// What an earlier refusal of this form kept is dropped first (1.123.58).
		$kept_form = self::kept_form( $form_key, $student_id );

		WPCPM_Flash::forget( $kept_form );

		$posted = isset( $_POST['feedback'] ) && is_array( $_POST['feedback'] )
			? wp_unslash( $_POST['feedback'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every value is validated by type below.
			: array();

		// The permissions box is the student's own, and `user_can_edit()` above is not: it passes
		// program managers too, and it is right to, because a manager typing up a paper survey on
		// a student's behalf is a real errand. Consent is the one thing that errand cannot cover.
		$is_self  = self::is_self( $student_id );
		$cells    = array();
		$dropped  = 0;
		$problems = array();

		foreach ( $form['fields'] as $name => $spec ) {
			$key = self::key( $name );

			// **Never written by anybody but the student.** A manager choosing "Yes, with my name"
			// would put a name into a document a university sends out on a permission its owner
			// never gave, and nothing downstream could tell that consent from a real one. The cell
			// is dropped and the rest of the form still saves: refusing the whole submission would
			// lose answers that were legitimately typed in, and teach people to work around this.
			//
			// Skipped before the checkbox rule below, not after it: an absent checkbox reads as
			// "unticked", so a manager saving a form they were shown with the box disabled would
			// otherwise withdraw a consent the student had given.
			if ( ! $is_self && isset( $spec['group'] ) && 'permissions' === $spec['group'] ) {
				if ( isset( $posted[ $key ] ) ) {
					++$dropped;
				}

				continue;
			}

			// A checkbox posts nothing when it is unticked, so it is read whether or not it is
			// there - otherwise consent could be given and never withdrawn.
			if ( ! isset( $posted[ $key ] ) && 'checkbox' !== ( isset( $spec['type'] ) ? $spec['type'] : '' ) ) {
				continue;
			}

			$result = self::clean_result( isset( $posted[ $key ] ) ? $posted[ $key ] : '', $spec );

			// An answer that cannot be read is named at its field when the form comes back, and the
			// rest is sent (1.123.58, CARD-02).
			if ( $result['ok'] ) {
				$cells[ $name ] = $result['value'];
			} else {
				$problems[ $key ] = WPCPM_Student_Report_Form::problem_text( $result['problem'], $spec );
			}
		}

		// Every refusal below keeps what was sent, for the form to be drawn from (1.123.58, CARD-01).
		$keep = static function () use ( $kept_form, $posted, $problems ) {
			WPCPM_Flash::keep( $kept_form, self::sendable( $posted ), $problems );
		};

		if ( empty( $cells ) ) {
			$keep();

			// A post carrying nothing but somebody else's permissions is not an empty form, and
			// saying "nothing was filled in" would hide the one thing worth knowing about it.
			self::bounce( $dropped ? 'feedback-not-yours' : 'feedback-nothing', $form_key, $student_id );
		}

		// Only now: an empty submission should not create a row for somebody who has not answered.
		$record = self::record_for( $student, $program, true );

		if ( is_wp_error( $record ) ) {
			$keep();
			self::bounce( 'feedback-failed', $form_key, $student_id );
		}

		// Once the site keeps the record the answers are saved on that enrollment, and nothing below is reached.
		if ( self::on_site() ) {
			self::save_on_site( $student_id, $form_key, $form, $record, $cells, $problems, $dropped, $keep, $program );
		}

		// Which mentor they had at *this* stage. A student can change mentor between forms, and
		// the whole point of asking about mentor support three times is being able to tell whose
		// support each answer is about.
		if ( ! empty( $form['mentor'] ) ) {
			$mentor = WPCPM_Students_Sync::get_mentor( $student_id );

			if ( ! empty( $mentor['record_id'] ) && WPCPM_Mentors_Sync::is_record_id( $mentor['record_id'] ) ) {
				$cells[ $form['mentor'] ] = array( (string) $mentor['record_id'] );
			}
		}

		// The last form's answers before this save, so a save that finishes it can be told from one that changes it once
		// it was finished (1.123.95). Asked only of a student on a track the site has not set the status for already, and
		// usually answered by the record cache the page filled; a read goes on a short timeout and counts against the
		// status's budget. A row that cannot be read is taken as unfinished: the status is still read live before it is
		// written, and once the site has set it for this program, it never sets it again from a later save.
		//
		// A choice, ruled in review: when the earlier answers cannot be read (an expired cache and a failed read), the
		// save still treats the form as finishing now. In that rare state a missed finisher (the gap this release closes)
		// costs more than a student who re-saves an already complete form 3 from a track and lands on the card, where an
		// Administrator decides; and a program the site has already set stays blocked by the set meta (`blocks()`).
		$finishing = self::FINAL_FORM === $form_key && class_exists( 'WPCPM_Student_Graduation' )
			&& ! WPCPM_Student_Graduation::blocks( $student_id, $program )
			&& WPCPM_Program::is_track( WPCPM_Students_Sync::status_of( $program ) );
		$started   = $finishing ? WPCPM_Student_Graduation::now() : 0.0;
		$prior     = $finishing ? self::prior_answers( $record ) : array();
		$spent     = $finishing ? WPCPM_Student_Graduation::now() - $started : 0.0;

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$result   = $airtable->update_records(
			$settings['feedback_table'],
			array(
				array(
					'id'     => $record,
					'fields' => $cells,
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			$keep();
			self::bounce( 'feedback-refused', $form_key, $student_id );
		}

		// Sent but for the answers named: they come back as typed, at their fields.
		if ( array() !== $problems ) {
			$keep();
		}

		self::forget( $record );

		// Only the student reaches this: `$cells` cannot hold a permissions field otherwise.
		if ( $is_self ) {
			self::stamp_permissions( $student_id, $form, $cells );
		}

		// A save that finishes the last form sets the student's status to Pending graduation, as the base's own form
		// does (1.123.95), whoever saved it. After the answers and the consent stamp, so they are kept whatever the status
		// write does; it never throws, a fault being a debt, and the student's message is the answers' own, since a status
		// the site owes is the Administrators' to see, on their card.
		if ( $finishing && ! self::is_complete( $form, $prior ) && self::is_complete( $form, array_merge( $prior, $cells ) ) ) {
			WPCPM_Student_Graduation::form_finished( $student_id, get_current_user_id(), $spent );
		}

		if ( $dropped ) {
			self::bounce( 'feedback-not-yours', $form_key, $student_id );
		}

		self::bounce( array() !== $problems ? 'feedback-partly' : 'feedback-saved', $form_key, $student_id );
	}

	/**
	 * Save one form's answers on the enrollment the card works on, once the site keeps the record, and leave.
	 *
	 * The enrollment is the one `record_for()` named, the server's own choice and never one a request names. It is read
	 * again here, where it is written, and refused unless it is the student's own.
	 *
	 * The form's entry in the enrollment's `feedback` is the stored one with the posted answers over its answers, each
	 * kept as the fill keeps an answer, as text (`as_text()`): a rating as its digits, a tick as `1`. An answer
	 * cleared, an unticked box and an empty text leave the entry; an answer that was not posted stays as stored. The
	 * entry's mentor is the enrollment's own, trimmed, when the form names a mentor column and the value is a mentor's
	 * key, else the mentor the entry held; its time is now.
	 *
	 * Only a real change is a change: an answer equal to the stored one, the stored one cleaned as this save cleans it,
	 * keeps its stored value, and a save whose merged answers equal the stored ones keeps the mentor and writes nothing.
	 * Otherwise this form's entry alone is written, whole, by one `WPCPM_Enrollments::patch_entries()` of `feedback`,
	 * on the `student` ground for the student's own save and the `manager` ground for anyone else's: under the
	 * person's lock, from the store's own fresh read, every other form's entry stays as the database holds it then, so
	 * two forms saved at once both stay, and so does an entry the fill wrote meanwhile. The store writes the history
	 * row, which says only that the feedback changed, and fires the action with the changed fields. Nothing is asked of
	 * Airtable and nothing is cached.
	 *
	 * A refused write (the person's lock held, the enrollment erased since this save read it, a write or the history
	 * row refused) is never printed: what was typed is kept and the sender is told to send again; an erased
	 * enrollment's answers are never written back. A refusal saying the answers stayed written is a save. After a save,
	 * as with the setting off: the student's own consents are stamped, and a save that finishes the last form hands it
	 * to `WPCPM_Student_Graduation::form_finished()`, which moves the enrollment to Pending graduation.
	 *
	 * The form's own entry is still built from the read made before the lock: two saves of the same form at once keep
	 * the one written last, as two sends of one form always have.
	 *
	 * @param int      $student_id The student whose card the form is on.
	 * @param string   $form_key   Which form.
	 * @param array    $form       Its definition.
	 * @param string   $key        The enrollment's key, from `record_for()`.
	 * @param array    $cells      The posted answers, cleaned, by column name; the consents only when the student sent them.
	 * @param array    $problems   Form key => the sentence an answer was refused with.
	 * @param int      $dropped    How many consents were posted by somebody other than the student, and dropped.
	 * @param callable $keep       Keeps what was sent, for the form to be drawn from.
	 * @param array    $program    The student's program row.
	 */
	private static function save_on_site( $student_id, $form_key, array $form, $key, array $cells, array $problems, $dropped, callable $keep, array $program ) {
		$enrollment = self::enrollment_of( $key );

		if ( null === $enrollment || (int) $enrollment['user_id'] !== (int) $student_id ) {
			$keep();
			self::bounce( 'feedback-failed', $form_key, $student_id );
		}

		$feedback = is_array( $enrollment['feedback'] ) ? $enrollment['feedback'] : array();
		$entry    = isset( $feedback[ $form_key ] ) && is_array( $feedback[ $form_key ] ) ? $feedback[ $form_key ] : array();
		$stored   = isset( $entry['answers'] ) && is_array( $entry['answers'] ) ? $entry['answers'] : array();
		$answers  = $stored;

		foreach ( $cells as $name => $value ) {
			$text = self::as_text( $value );
			$was  = isset( $stored[ $name ] ) && is_scalar( $stored[ $name ] ) ? (string) $stored[ $name ] : '';

			if ( '' === $text ) {
				unset( $answers[ $name ] );
			} elseif ( self::stored_as_saved( $was, $form['fields'][ $name ] ) !== $text ) {
				$answers[ $name ] = $text;
			}
		}

		// Which mentor they had at this stage: the enrollment's own now, else the one the entry held.
		$held   = isset( $entry['mentor'] ) && is_string( $entry['mentor'] ) ? $entry['mentor'] : '';
		$mentor = $held;

		if ( ! empty( $form['mentor'] ) ) {
			$own = is_string( $enrollment['mentor'] ) ? trim( $enrollment['mentor'] ) : '';

			if ( WPCPM_People_Keys::is_mentor_key( $own ) ) {
				$mentor = $own;
			}
		}

		// The last form's answers before this save, read before the enrollment is written, so a save that finishes the
		// form can be told from one that changes it once it was finished.
		$finishing = self::FINAL_FORM === $form_key && class_exists( 'WPCPM_Student_Graduation' )
			&& ! WPCPM_Student_Graduation::blocks( $student_id, $program )
			&& WPCPM_Program::is_track( WPCPM_Students_Sync::status_of( $program ) );
		$prior     = $finishing ? self::prior_answers( $key ) : array();
		$is_self   = self::is_self( $student_id );

		if ( $answers !== $stored ) {
			$entry['answers'] = $answers;
			$entry['mentor']  = $mentor;
			$entry['time']    = time();

			$result = WPCPM_Enrollments::patch_entries( (int) $enrollment['post_id'], 'feedback', array( $form_key => $entry ), array(), get_current_user_id(), $is_self ? 'student' : 'manager' );

			// What stayed written is a save, even when the history is short of it; anything else was not taken.
			$data = is_wp_error( $result ) ? $result->get_error_data() : null;

			if ( is_wp_error( $result ) && ! ( is_array( $data ) && isset( $data['changes'] ) && is_array( $data['changes'] ) && isset( $data['changes']['feedback'] ) ) ) {
				$keep();
				self::bounce( 'feedback-site-refused', $form_key, $student_id );
			}
		}

		// Sent but for the answers named: they come back as typed, at their fields.
		if ( array() !== $problems ) {
			$keep();
		}

		// Only the student reaches this: `$cells` cannot hold a permissions field otherwise.
		if ( $is_self ) {
			self::stamp_permissions( $student_id, $form, $cells );
		}

		// A save that finishes the last form moves the enrollment to Pending graduation, whoever saved it, after the
		// answers and the consent stamp, so they are kept whatever the move does.
		if ( $finishing && ! self::is_complete( $form, $prior ) && self::is_complete( $form, array_merge( $prior, $cells ) ) ) {
			WPCPM_Student_Graduation::form_finished( $student_id, get_current_user_id(), 0.0 );
		}

		if ( $dropped ) {
			self::bounce( 'feedback-not-yours', $form_key, $student_id );
		}

		self::bounce( array() !== $problems ? 'feedback-partly' : 'feedback-saved', $form_key, $student_id );
	}

	/**
	 * A cleaned answer as the site's record keeps it, as the fill keeps Airtable's cell: text, a tick as `1`, an
	 * unticked box and a cleared answer as '', line breaks as the record keeps them.
	 *
	 * @param mixed $value A cleaned answer.
	 * @return string
	 */
	private static function as_text( $value ) {
		return str_replace( "\r\n", "\n", WPCPM_Airtable::flatten( $value ) );
	}

	/**
	 * A stored answer as this save would store it, cleaned by the same rules; as stored when the rules refuse it.
	 *
	 * @param string $stored The stored text.
	 * @param array  $spec   The question.
	 * @return string
	 */
	private static function stored_as_saved( $stored, array $spec ) {
		if ( '' === $stored ) {
			return '';
		}

		$result = self::clean_result( $stored, $spec );

		return $result['ok'] ? self::as_text( $result['value'] ) : $stored;
	}

	/**
	 * Record what a student released, in the wording they were shown, and when.
	 *
	 * Airtable remains the authority: the semester report re-reads these columns on every render
	 * so a withdrawal takes effect at once, and nothing reads this stamp to decide what may be
	 * printed. What it is for is the question Airtable cannot answer six months later - *what were
	 * they asked* - because the row holds today's answer under today's column name, and a question
	 * that has since been reworded leaves no trace at all.
	 *
	 * Every field in the permissions box is stamped, not only the two the report reads: they are
	 * one box, answered in one breath, and half a record of what somebody agreed to is worse than
	 * none. The stamp is replaced rather than merged, because the box is on one form and one save
	 * carries all of it - a merge could only ever leave an old answer sitting under a new time.
	 *
	 * @param int   $student_id The student.
	 * @param array $form       The form definition that was shown.
	 * @param array $cells      What is being written to Airtable, by column name.
	 */
	private static function stamp_permissions( $student_id, array $form, array $cells ) {
		$answers = array();
		$wording = array();

		foreach ( $form['fields'] as $name => $spec ) {
			if ( ! isset( $spec['group'] ) || 'permissions' !== $spec['group'] || ! array_key_exists( $name, $cells ) ) {
				continue;
			}

			$answers[ $name ] = $cells[ $name ];
			$wording[ $name ] = isset( $spec['label'] ) ? (string) $spec['label'] : '';
		}

		if ( empty( $answers ) ) {
			return;
		}

		// A slashed copy: user meta unslashes what it is handed, and the quote typed in the box
		// was read unslashed, so a backslash in it would otherwise be gone from the record.
		update_user_meta(
			$student_id,
			self::META_REPORT_PERMISSIONS,
			wp_slash(
				array(
					'v'       => 1,
					'time'    => time(),
					'answers' => $answers,
					'wording' => $wording,
				)
			)
		);

		self::forget_report_cache( $student_id );
	}

	/**
	 * Drop the semester report's cached reads for this student's institution.
	 *
	 * The report caches what it read from Airtable for five minutes per institution, which is right
	 * for a page somebody is editing and wrong for a withdrawal: a student who has just said "No"
	 * would go on being listed, by name, for as long as the cache stood, on the one screen where
	 * being listed is the whole point.
	 *
	 * Through the report's own `forget()` rather than by deleting a transient, because the key
	 * includes the set of addresses the read covered and cannot be worked out from one student.
	 * Guarded with `class_exists()` because the report is a separate module: a checkout without it
	 * must still be able to save a survey.
	 *
	 * @param int $student_id The student whose answers changed.
	 */
	private static function forget_report_cache( $student_id ) {
		if ( ! class_exists( 'WPCPM_Semester_Report' ) ) {
			return;
		}

		$institution = trim( (string) get_user_meta( $student_id, WPCPM_Students_Sync::META_INSTITUTION, true ) );

		if ( '' === $institution ) {
			return;
		}

		WPCPM_Semester_Report::forget( $institution );
	}

	/**
	 * A submitted answer, in the shape Airtable takes, or a refusal with its reason, for the sentence a
	 * refused answer is named with (1.123.58, CARD-02).
	 *
	 * The rules live in `WPCPM_Field_Value`, shared with the Student Report Card form. A field
	 * with no type is a long answer here, where the report form's is a single line, so the
	 * default is filled in before the shared rules see it - the `wpcpm_feedback_forms` filter
	 * can add a field without one. The form's own text cap goes along for the same reason.
	 *
	 * @param mixed $raw  Posted value.
	 * @param array $spec Field spec.
	 * @return array{ok:bool,value:mixed,problem:string}
	 */
	private static function clean_result( $raw, array $spec ) {
		if ( ! isset( $spec['type'] ) ) {
			$spec['type'] = 'textarea';
		}

		$spec['max_text'] = self::MAX_TEXT;

		return WPCPM_Field_Value::clean( $raw, $spec );
	}

	/**
	 * Whether the students' and mentors' record is frozen for the move.
	 *
	 * @return bool
	 */
	private static function frozen() {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * What a send refused under the freeze kept for one form, or null when there is none: while the record is frozen
	 * it is read and left, so every drawing shows it; once the freeze is lifted the first drawing takes it, as any
	 * refusal's answers are taken, and a send then stores them.
	 *
	 * @param string $form_key   The form.
	 * @param int    $student_id The student.
	 * @return array{values: array, problems: array}|null
	 */
	private static function held( $form_key, $student_id ) {
		$form  = self::kept_form( $form_key, $student_id );
		$entry = WPCPM_Flash::peek_kept( $form );

		if ( ! $entry['lasting'] || array() === $entry['values'] ) {
			return null;
		}

		return self::frozen() ? array(
			'values'   => $entry['values'],
			'problems' => $entry['problems'],
		) : WPCPM_Flash::kept( $form );
	}

	/**
	 * What was sent, keyed by the form's own keys, as `WPCPM_Flash::keep()` takes it (1.123.58).
	 *
	 * @param array $posted Form key => value, unslashed and not cleaned.
	 * @return array
	 */
	private static function sendable( array $posted ) {
		$values = array();

		foreach ( $posted as $key => $value ) {
			// A value longer than the store keeps is not kept at all, rather than kept cut.
			if ( is_string( $value ) && mb_strlen( $value ) > WPCPM_Flash::KEPT_MAX ) {
				continue;
			}

			$values[ sanitize_key( (string) $key ) ] = $value;
		}

		return $values;
	}

	/**
	 * Send them back to the form they were filling in.
	 *
	 * @param string $status     Flash status.
	 * @param string $form_key   Which form, so the page reopens at it.
	 * @param int    $student_id The student whose card the form was on.
	 */
	private static function bounce( $status, $form_key, $student_id ) {
		WPCPM_Flash::set( 'feedback', $status );
		WPCPM_Flash::set( 'feedback-form', sanitize_key( (string) $form_key ) );

		// Back to the card the form was on: an Administrator keeps the student they were viewing (1.123.99).
		$managed = WPCPM_Students_Dashboard::managed_student( (int) $student_id );
		$url     = WPCPM_Students_Dashboard::view_card_url( 'feedback', $managed, '' !== $form_key ? 'wpcpm-feedback-' . $form_key : '' );

		// A copy with no published page keeps the address the form always went back to.
		wp_safe_redirect( '' !== $url ? $url : WPCPM_Students_Dashboard::card_url( $student_id ) . ( '' !== $form_key ? '#wpcpm-feedback-' . $form_key : '#wpcpm-report-form' ) );
		exit;
	}

	/**
	 * The flash status from the last send.
	 *
	 * @return string
	 */
	public static function status() {
		return sanitize_key( (string) WPCPM_Flash::take( 'feedback' ) );
	}

	/**
	 * The message for a status.
	 *
	 * @param string $status Flash status.
	 * @return array{0:string,1:string}|array Empty when there is nothing to say.
	 */
	public static function message( $status ) {
		$messages = array(
			'feedback-saved'        => array( 'success', __( 'Thank you. Your answers have been sent. You can change them at any time.', 'wpcredits-program-manager' ) ),
			// Sent, but for the answers named at their fields under the summary (1.123.58).
			'feedback-partly'       => array( 'success', __( 'Your other answers have been sent. The ones marked below need a change.', 'wpcredits-program-manager' ) ),
			'feedback-nothing'      => array( 'error', __( 'Nothing was filled in, so nothing was sent.', 'wpcredits-program-manager' ) ),
			'feedback-refused'      => array( 'error', __( 'Airtable did not take your answers. They are still in the form below: send it again in a moment.', 'wpcredits-program-manager' ) ),
			// A save the site's own record did not take, once it keeps the record: the refusal itself is never printed.
			'feedback-site-refused' => array( 'error', __( 'Your answers were not sent just now. They are still in the form below: send it again in a moment.', 'wpcredits-program-manager' ) ),
			'feedback-failed'       => array( 'error', __( 'Your feedback could not be matched to your program record, so nothing was sent.', 'wpcredits-program-manager' ) ),
			'feedback-unknown'      => array( 'error', __( 'That form does not exist.', 'wpcredits-program-manager' ) ),
			// Seen by a manager, and it names the rule rather than the failure: the answers were
			// not refused because something went wrong, but because they are not this reader's to
			// give. Anything else on the same submission was saved.
			'feedback-not-yours'    => array( 'error', __( 'The permission answers are the student\'s own to give, so they were not saved. Anything else on the form was.', 'wpcredits-program-manager' ) ),
			// A send refused while the record is frozen for the move: until when, on the reader's clock.
			'feedback-frozen'       => array( 'error', class_exists( 'WPCPM_People_Freeze' ) ? WPCPM_People_Freeze::sentence() : '' ),
		);

		// Lifted since the send was refused: nothing is said, and the form is drawn from what was typed.
		if ( isset( $messages[ $status ] ) && '' === $messages[ $status ][1] ) {
			return array();
		}

		return isset( $messages[ $status ] ) ? $messages[ $status ] : array();
	}
}
