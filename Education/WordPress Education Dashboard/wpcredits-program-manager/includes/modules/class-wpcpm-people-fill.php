<?php
/**
 * The shadow fill: the site's record of students and mentors, filled from Airtable.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plans the record of enrollments and mentor records from the Airtable rows (design of 20 November
 * 2026, sections 3.1, 3.2 and 6).
 *
 * **Finding the account** (design 3.1). An account is found by the stamp first, the account's
 * `wpcpm_student_record_id` equal to the Students Reports ID, else to the Students ID, then by the
 * address, the account's email lowercased against the row's. Never by the login, the display name
 * or the WordPress.org username: those only group rows for an Administrator to look at. An account
 * found by its address goes through the students sync's own fence, `adoption_block()`, and one it
 * refuses places nothing for that address: the one account case that blocks.
 *
 * **Pairing the two student tables** (design 3.2). Airtable makes the report row from the Students
 * row and copies status and dates across by address, with no reliable link between them. A
 * Students row whose "Students Reports" link names a row of the read pairs with it; the rest pair
 * by address, then the same state (the Students row's Pending graduation counting as the report's
 * track), then the same track, then the nearest start date within `PAIR_DAYS`. A row left over is
 * an enrollment of its own. A tie places none of its rows and lists them all by record ID. For each
 * pair made by the link, the address join's own choice is checked against it: the one check that
 * does not lean on the address.
 *
 * **Two halves.** `context()` reads WordPress and nothing else; `plan()` reads its arguments alone
 * and calls no WordPress function, makes no request and sends no mail, so a plan can be built,
 * compared and tested on arrays. Everything `plan()` needs from the site, the translated notes and
 * each Status's state among it, comes in through the context.
 *
 * **No certificate code is named here.** The code columns carry a track's name, one of them a
 * school's, so they are found at run time by `CODE_PREFIX`, compared without regard to case, and a
 * code found is sealed by the sealer the caller hands in, never kept in the clear.
 *
 * **Without the privacy tools no `HELD` column is read.** With them loaded, accessibility needs
 * and Feedback free text answers are read; Notes cells remain the import's.
 *
 * **Writing** (plan task A15a). `apply()` writes the plan by hash, each enrollment through
 * `WPCPM_Enrollments::fill()` under its person's lock and every unit under the fill's own lock, so an
 * unchanged row costs no write; it resumes from its cursor. `remove()` gives a record and the person's
 * notes the removed status on an Administrator's command. Nothing is deleted, no email is sent, nothing
 * is asked of Airtable, and no account is made, adopted or revoked.
 */
final class WPCPM_People_Fill {

	/**
	 * Each table the fill reads, and the setting that holds its table ID.
	 *
	 * @var array<string, string>
	 */
	const TABLES = array(
		'students' => 'students_table',
		'reports'  => 'reports_table',
		'feedback' => 'feedback_table',
		'mentors'  => 'mentors_table',
	);

	/**
	 * The groups a fill plans, and the tables each one reads. A group is planned only when every
	 * one of its tables is in the rows.
	 *
	 * @var array<string, string[]>
	 */
	const GROUPS = array(
		'students' => array( 'students', 'reports', 'feedback' ),
		'mentors'  => array( 'mentors' ),
	);

	/**
	 * The columns the fill reads, by table: field key => column name, byte for byte the base's
	 * (`bin/test-fixtures.php` pins them against the fixtures). "Tutor " keeps its space and
	 * "Prefered language" its spelling: both are the base's.
	 *
	 * The certificate code columns are not here: they are found by `CODE_PREFIX`. The answer
	 * columns of the report form are not here either: they are the live tracks' questions, read
	 * when a fill runs. The chat handle, the website and the contribution team are, since every
	 * track asks them.
	 *
	 * @var array<string, array<string, string>>
	 */
	const COLUMNS = array(
		'students' => array(
			'name'               => 'Full Name',
			'email'              => 'Email',
			'username'           => 'WP Profile',
			'status'             => 'Status',
			'reports_link'       => 'Students Reports',
			'requested_track'    => 'Requested track',
			'reason'             => 'Dropped out reason',
			'institution'        => 'Educational Institutions',
			'tutor'              => 'Tutor ',
			'tutor_email'        => 'Tutor email',
			'tutors_official'    => 'Tutors official',
			'start'              => 'Start Date',
			'end'                => 'End Date',
			'field_of_study'     => 'Your field of study',
			'languages'          => 'Languages',
			'preferred_language' => 'Prefered language',
			'total_hours'        => 'Total hours',
			'english'            => 'English and proactivity acceptance',
			'privacy'            => 'Privacy Policy Compliance',
			'import_key'         => 'Site import key',
			'help_desk'          => 'HelpScout',
		),
		'reports'  => array(
			'name'             => 'Name',
			'email'            => 'Email',
			'username'         => 'WordPress Profile',
			'status'           => 'Status',
			'institution'      => 'Educational institution',
			'mentor'           => 'Mentor',
			'start'            => 'Internship Start Date',
			'end'              => 'Internship End Date',
			'hours'            => 'Hours',
			'chat'             => 'Slack Name',
			'website'          => 'Personal Website URL',
			'team'             => 'Main Contribution Team',
			'edited'           => 'Student report last edited',
			'graduation'       => 'Graduation date',
			'code_date'        => 'Certificate code date',
			'permanent_email'  => 'Permanent contact email',
			'alumni_email'     => 'Alumni program: personal email',
			'alumni_mentoring' => 'Alumni program: mentoring opt-in',
		),
		// Design 3.4: the address and the Course place the row; then each form's mentor and its
		// choice, rating and consent answers, never a free text one. The older forms' answers,
		// from before the website, are the last five.
		'feedback' => array(
			'email'                => 'Email',
			'course'               => 'Course',
			'f1_mentor'            => 'F1 - Mentor',
			'f1_language'          => 'F1 - Are the course materials available in a language you are comfortable working in?',
			'f1_choosing'          => 'F1 - How clear was choosing your contribution and project?',
			'f1_getting_started'   => 'F1 - How easy was it to get started?',
			'f1_mentor_support'    => 'F1 - How well is your mentor\'s support helping you make progress?',
			'f1_confidence'        => 'F1- How confident do you feel contributing?',
			'f1_overall'           => 'F1- Overall experience so far',
			'f2_mentor'            => 'F2 - Mentor',
			'f2_hours'             => 'F2 - Do the required hours feel achievable?',
			'f2_community'         => 'F2 - Do you feel part of the WordPress community?',
			'f2_confidence'        => 'F2 - How confident do you feel contributing?',
			'f2_mentor_support'    => 'F2 - How well is your mentor\'s support helping you make progress?',
			'f2_overall'           => 'F2 - Overall experience so far',
			'f3_mentor'            => 'F3 - Mentor',
			'f3_community'         => 'F3 - Do you feel part of the WordPress community?',
			'f3_confidence'        => 'F3 - How confident do you feel contributing?',
			'f3_impact'            => 'F3 - How impactful do you feel your contributions were?',
			'f3_keep_contributing' => 'F3 - How likely are you to keep contributing to WordPress?',
			'f3_recommend'         => 'F3 - How likely are you to recommend WP Credits to another student?',
			'f3_mentor_influence'  => 'F3 - How much did your mentor influence your intention to keep contributing to WordPress after the program?',
			'f3_mentor_support'    => 'F3 - How well is your mentor\'s support helping you make progress?',
			'f3_overall'           => 'F3 - Overall experience so far',
			'f3_list_me'           => 'F3 - Report: my institution may list me in its semester report',
			'f3_quote_me'          => 'F3 - Report: my institution may quote my feedback in its semester report',
			'f3_contact_me'        => 'F3 - Yes, you can contact me about WordPress events, learning and skill building opportunities, and career opportunities.',
			'f4_how_far'           => 'F4 - How far did you get?',
			'f4_stopped'           => 'F4 - What stopped you?',
			'f4_come_back'         => 'F4 - Would you consider coming back?',
			'f50h_hours'           => 'F50H - Did the 50 hours feel achievable in the time you had?',
			'f50h_project_size'    => 'F50H - Did the single guided project feel like the right amount of work?',
			'f50h_relevance'       => 'F50H - How relevant was what you did to what you study?',
			'f50h_certification'   => 'F50H - Would a version of this course that prepares you for a professional certification or micro-credential be valuable to you?',
			'older_confidence'     => 'How confident do you feel contributing',
			'older_mentor_post'    => 'Interaction with mentor post-website',
			'older_mentor_pre'     => 'Interaction with mentor pre-website',
			'older_progress'       => 'Project/website progress satisfaction',
			'older_mentor_rating'  => "Rate your mentor\xE2\x80\x99s support",
		),
		// Design 3.5's table, "Anything else" with the base's U+2019.
		'mentors'  => array(
			'name'            => 'Full Name',
			'email'           => 'Email',
			'profile'         => 'WordPress profile',
			'status'          => 'Status',
			'country'         => 'Country',
			'languages'       => 'Languages',
			'expertise'       => 'Contribution Area - Expertise',
			'sponsored'       => 'Sponsored',
			'sponsor_company' => 'Sponsor company',
			'sponsor_name'    => 'Sponsor Company Name',
			'sponsor_list'    => 'Wants to be in the looking for sponsors list',
			'hours'           => 'Available hours per week',
			'teacher'         => 'Teacher from a participating institution?',
			'anything_else'   => "Anything else you\xE2\x80\x99d like us to know?",
			'gpl'             => 'GPL & Trademark',
			'privacy'         => 'Privacy Policy Compliance',
			'help_desk'       => 'HelpScout',
		),
	);

	/**
	 * The columns release 1 never reads, by table: no request of the fill, the import or the
	 * archive names one. Their handling arrives with release 2, beside the exporter and the eraser.
	 *
	 * The Students Reports table holds no Notes column in the read of 26 November 2026, so its
	 * list is empty; Feedback's and Lessons' are every long and rich text column.
	 *
	 * @var array<string, string[]>
	 */
	const HELD = array(
		'students' => array(
			'Accessibility needs',
			'Notes',
		),
		'reports'  => array(),
		'feedback' => array(
			'Additional resources, guidance, or support that would make you feel more effective',
			'F1 - What helped you most in getting started?',
			'F1 - What was hardest or most confusing?',
			'F1* - What specifically slowed you down or was unclear?',
			'F2 - What could your mentor\'s support do better?',
			'F2 - What is making you feel part of the community, or what is missing?',
			'F2 - What was most helpful about your mentor\'s support?',
			'F2* - What is making the hours hard to reach?',
			'F3 - May we share a quote about your experience publicly? If so, please share your thoughts below',
			'F3 - New skills, knowledge or experiences you gained',
			'F3 - One example of a contribution you are proud of',
			'F3 - One main change that would improve the program',
			'F3 - What made you feel part of the community, or what was missing?',
			'F3 - What would have made you more likely to recommend?',
			'F3 - What would make you keep contributing?',
			'F4 - What could we have done differently?',
			'F50H- If yes or maybe: Which would interest you most? ',
			'How to make onboarding smoother',
			'Mentor support - What was most helpful  and what could be improved',
			'Review',
			'Why not likely keep participating?',
			'Why not likely recommend?',
		),
		'mentors'  => array(
			'Notes',
		),
		'lessons'  => array(
			'Getting started - What was most helpful and what could be improved',
			'How to make onboarding smoother',
			'Mentor support - What was most helpful and what could be improved',
			'Additional resources, guidance, or support that would make you feel more effective',
			'1 example of a contribution',
			'New skills, knowledge, or experiences',
			'1 main change to improve the program',
			'Review',
			'Why not likely recommend?',
			'Why not likely keep participating?',
			'Contribution Project Description',
			'Slack/GitHub/Blog WordPress Community meetings/discussions',
		),
	);

	/**
	 * How every certificate code column's name starts, compared without regard to case: the base
	 * spells it two ways.
	 */
	const CODE_PREFIX = 'certificate code (';

	/**
	 * How the staging options' names start, the run's rows and its plan between ticks (A15b).
	 */
	const STAGE_PREFIX = 'wpcpm_people_stage_';

	/**
	 * The option that keeps the last fills' facts, which `runs()` reads (A15b writes it).
	 */
	const OPT_RUNS = 'wpcpm_people_fill_runs';

	/**
	 * The fill's lock (A15b).
	 */
	const LOCK = 'wpcpm_people_fill';

	/**
	 * A mentor record's lock, this prefix and the mentor key: the name the mentor record's writers lock by
	 * (`WPCPM_Mentor_Records::LOCK_PREFIX`), written here as a string so the fill does not wait for that constant.
	 */
	private const MENTOR_LOCK_PREFIX = 'wpcpm_mrec_';

	/** How long a mentor record's lock is held, in seconds. */
	private const MENTOR_LOCK_TTL = 30;

	/**
	 * The Status words of the one onboarding status that is no track's own: it is placed on the
	 * 150-hour track, `WPCPM_Program::STATUS_150H` (design 3.3, section 11 item 9).
	 */
	private const SELF_ONBOARDING = 'In Sensei Self-onboarding';

	/**
	 * How many days apart two start dates may be and still pair a Students row with a report row.
	 */
	const PAIR_DAYS = 14;

	/**
	 * How many enrollments one staged chunk of the plan holds (A15b).
	 */
	const PLAN_CHUNK = 100;

	/**
	 * One address on several rows: each its own enrollment.
	 */
	const CASE_SEVERAL_ROWS = 'several_rows';

	/**
	 * Rows of one address that cannot be paired: blocking, none placed.
	 */
	const CASE_UNPAIRED = 'cannot_pair';

	/**
	 * Two rows of one address on one track, one current and one closed: the closed one a past take.
	 */
	const CASE_PAST_TAKE = 'past_take';

	/**
	 * Two current enrollments of one holder, every unit that shares an account or an address
	 * (section 11, items 83 and 92): blocking, none of them placed.
	 */
	const CASE_TWO_CURRENT = 'two_current';

	/**
	 * An account found by its address that the students sync's fence refuses: blocking.
	 */
	const CASE_ADOPTION = 'adoption_blocked';

	/**
	 * Two addresses that look like one person: Good to know.
	 */
	const CASE_SAME_PERSON = 'same_person';

	/**
	 * One address whose rows carry two WordPress.org usernames: Good to know.
	 */
	const CASE_TWO_USERNAMES = 'two_usernames';

	/**
	 * No account for the address: counted, not listed.
	 */
	const CASE_NO_ACCOUNT = 'no_account';

	/**
	 * A Feedback row with no Course, or a Course no enrollment holds: counted.
	 */
	const CASE_FEEDBACK_NO_COURSE = 'feedback_no_course';

	/**
	 * A Feedback row whose address has no student row: listed, not placed.
	 */
	const CASE_FEEDBACK_NO_STUDENT = 'feedback_no_student';

	/**
	 * A link to a row that no longer exists (a school, or a Students Reports row the read does not
	 * hold): the field left empty, the old ID in the case's records, never on the record. Listed.
	 */
	const CASE_BROKEN_LINK = 'broken_link';

	/**
	 * The two student tables disagree on the Status.
	 */
	const CASE_STATUS_DISAGREE = 'status_disagree';

	/**
	 * A Status no state holds: blocking, not placed.
	 */
	const CASE_UNKNOWN_STATUS = 'unknown_status';

	/**
	 * A Duplicated row: counted, no enrollment.
	 */
	const CASE_DUPLICATED = 'duplicated';

	/**
	 * An enrollment whose track cannot be found, at any state but Waiting for a decision: counted
	 * (section 11, item 81). Its raw Status is kept; only the track is empty.
	 */
	const CASE_NO_TRACK = 'no_track';

	/**
	 * A Mentors row at Vetted - positive whose address has an application: listed.
	 */
	const CASE_APPLICATION_EXISTS = 'application_exists';

	/**
	 * A row gone from the base, or erased there, after a complete fill: listed.
	 */
	const CASE_GONE = 'gone';

	/**
	 * A unit `apply()` refused because two live records hold its rows (`wpcpm_fill_two_posts`, section 11, item 119):
	 * blocking, with both records' keys. An Administrator removes the stale one (A15b).
	 */
	const CASE_TWO_POSTS = 'two_posts';

	/**
	 * A unit `apply()` did not write for any other refusal, the code in its note: blocking (A15b).
	 */
	const CASE_NOT_WRITTEN = 'not_written';

	/**
	 * A certificate code that differs from its track's typed code: listed (release 2).
	 */
	const CASE_CODE_DIFFERS = 'code_differs';

	/**
	 * A link that names another row than the address join chose: blocking.
	 */
	const CASE_LINK_DISAGREES = 'link_disagrees';

	/**
	 * An answer of the copies that differs from the record's (the report of differences).
	 */
	const CASE_ANSWERS_DIFFER = 'answers_differ';

	/**
	 * A unit with neither an address nor an account (section 11, item 94): a current one is not
	 * placed and blocks; a closed one is placed, held for no one, and listed without blocking.
	 */
	const CASE_NO_ADDRESS = 'no_address';

	/**
	 * A row with a certificate code in more than one column (section 11, item 95): the first column
	 * by name, case ignored, is kept. Listed, not blocking.
	 */
	const CASE_TWO_CODES = 'two_codes';

	/**
	 * A report row whose Mentor cell names more than one mentor (section 11, item 86): the first is
	 * kept. Listed, not blocking.
	 */
	const CASE_SEVERAL_MENTORS = 'several_mentors';

	/**
	 * Two Feedback rows of one address that fall on one enrollment (the review of A14b): the one
	 * kept is placed, the other is not, and the answers are never merged. Listed, not blocking.
	 */
	const CASE_SEVERAL_FEEDBACK = 'several_feedback';

	/**
	 * A Students row whose link names a report row of another address, the two rows on no one account (section 11,
	 * item 162): the link is not followed, each row pairs by its own address or stands alone. Blocking.
	 */
	const CASE_LINK_OTHER_ADDRESS = 'link_other_address';

	/**
	 * A live enrollment whose every stored Students and report row is in the read and marked Duplicated (section 11,
	 * item 163): not planned and not gone, to be removed by command. Blocking.
	 */
	const CASE_DUPLICATED_RECORDED = 'duplicated_recorded';

	/**
	 * A placed pair whose Students row and report row each name a school, the report row's not the one the enrollment
	 * takes (section 11, item 179): the enrollment is placed as before, with the Students row's school. Blocking.
	 */
	const CASE_INSTITUTION_DISAGREE = 'institution_disagree';

	/**
	 * The Mentors Status words that make a mentor record, and the state each one is (decision 13).
	 * Every other Status plans none: Vetted - positive rows become applications (plan task A21), the
	 * rest are archived. A row at any other Status whose key a live record holds is planned inactive (item 163).
	 *
	 * @var array<string, string>
	 */
	private const MENTOR_STATES = array(
		'Active'   => 'active',
		'Inactive' => 'inactive',
	);

	/**
	 * The two entries of design 3.4 that no form of the site asks, by the prefix of their field keys
	 * in `COLUMNS['feedback']`: the 50-hour track's form, and the forms from before the website.
	 *
	 * @var string[]
	 */
	private const OTHER_FORMS = array( 'f50h', 'older' );

	/**
	 * The question types kept without the privacy tools: choices, ratings and consent (design 3.4).
	 * With the tools loaded, text questions join them.
	 *
	 * @var string[]
	 */
	private const FORM_TYPES = array( 'rating', 'select', 'checkbox' );

	/**
	 * The allowed choices of each select of the 50-hour form and the older forms, which no form of the
	 * site asks: the base's choices in its order, without the values once typed into a select by
	 * mistake (the fixture's "Address <n>" and "Free text answer <n>"). `bin/test-fixtures.php` pins
	 * each list against the fixture. Every other column of those two entries is a rating.
	 *
	 * @var array<string, string[]>
	 */
	private const OTHER_CHOICES = array(
		'F50H - Did the 50 hours feel achievable in the time you had?' => array( 'Yes', 'Unsure', 'No' ),
		'F50H - Did the single guided project feel like the right amount of work?' => array( 'Too little', 'About right', 'Too much' ),
		'F50H - Would a version of this course that prepares you for a professional certification or micro-credential be valuable to you?' => array( 'Yes', 'Maybe', 'No' ),
		'How confident do you feel contributing' => array( 'Confident', 'Neutral', 'Very confident', 'Not very confident', 'A few times per week', 'Not confident at all' ),
		'Interaction with mentor post-website'   => array( 'A few times per week', 'Once per week', 'Daily', 'Less than once per week' ),
		'Interaction with mentor pre-website'    => array( 'Daily', 'A few times per week', 'Less than once per week', 'Once per week' ),
		"Rate your mentor\xE2\x80\x99s support"  => array( 'Excellent', 'Good', 'Needs improvement', 'Neutral', 'Poor', 'Confident' ),
	);

	/**
	 * The counts of a plan, in 4.9's order, each starting at nothing.
	 *
	 * @var array<string, int|array>
	 */
	private const COUNTS = array(
		'students_rows'      => 0,
		'reports_rows'       => 0,
		'feedback_rows'      => 0,
		'mentors_rows'       => 0,
		'persons'            => 0,
		'by_state'           => array(),
		'mentors_by_state'   => array(),
		'paired_link'        => 0,
		'paired_status'      => 0,
		'paired_track'       => 0,
		'paired_date'        => 0,
		'paired_address'     => 0,
		'students_alone'     => 0,
		'reports_alone'      => 0,
		'unpaired'           => 0,
		'link_disagrees'     => 0,
		'feedback_no_course' => 0,
		'feedback_dropped'   => 0, // The cells dropped from the Feedback rows placed (section 11, item 106).
		'feedback_waiting'   => 0,
		'duplicated'         => 0,
		'empty_rows'         => 0, // The Students and report rows with no cell the fill reads filled, set aside (A15b, fix round 1).
		'no_track'           => 0,
		'no_account'         => 0,
		'codes_held'         => 0,
	);

	/**
	 * How long `apply()` holds the fill's lock when it takes it itself, in seconds (4.1).
	 *
	 * @var int
	 */
	private const LOCK_TTL = 120;

	/**
	 * How many times one fill waits out a refused read the sync would retry (plan task A16b): the sixth refusal ends
	 * the fill as incomplete.
	 *
	 * @var int
	 */
	private const WAITS = 5;

	/**
	 * The longest refused read's delay a fill waits on, in seconds (fix round 1 of plan task A17b): a longer one counts
	 * as a read that will not mend.
	 *
	 * @var int
	 */
	private const WAIT_CEILING = 300;

	/**
	 * The most `pause_until()` sleeps in one call, in seconds: a longer wait is made of several, the lock held between.
	 *
	 * @var int
	 */
	private const PAUSE_STEP = 60;

	/**
	 * How long the fill's lock is held for its close, in seconds (fix round 1 of plan task A17b): `close()` builds the
	 * report of differences, which reads the whole record, and no sync's tick may write meanwhile. Public since the
	 * whole-branch review (section 11, item 161): a sync holds its own tick lock through a record slice for this and
	 * its own lock's time.
	 *
	 * @var int
	 */
	const CLOSE_TTL = 600;

	/**
	 * How many times one fill reads a table again from its first page when Airtable no longer honors the page offset
	 * it gave (plan task A16b).
	 *
	 * @var int
	 */
	private const RESTARTS = 2;

	/**
	 * The seconds a sync's tick keeps after its last file fetch (section 11, item 41): one file's save may outlast the
	 * deadline.
	 *
	 * @var int
	 */
	private const FILES_MARGIN = 3;

	/**
	 * The most pages one fill reads of a table (fix round 2 of plan task A16b): a table that still gives an offset
	 * after them is marked failed, so a read that goes nowhere ends.
	 *
	 * @var int
	 */
	private const MAX_PAGES = 400;

	/**
	 * The certificate code columns the last complete fill of the students group read (fix round 3 of plan task A16b):
	 * a list of column names, autoload off. A fill that does not find one of them stops before any page, since a read
	 * without a code column would take every stored code of that track off its record. Only a complete fill of a group
	 * that reads Students Reports writes it. A column removed in Airtable on purpose is accepted by deleting this
	 * option; nothing in release 1 does so.
	 *
	 * @var string
	 */
	private const OPT_CODE_COLUMNS = 'wpcpm_people_fill_code_columns';

	/**
	 * The link cells whose rows' names a sync's fill reads once per run, by group, then table, then field keys of
	 * `COLUMNS` (section 11, item 96): the students' Languages and Prefered language, and the mentors' Languages and
	 * Country (plan task A17a), which `mentor_fields()` names through `$context['links']` (item 122 for the country).
	 *
	 * @var array<string, array<string, string[]>>
	 */
	private const LINKS = array(
		'students' => array( 'students' => array( 'languages', 'preferred_language' ) ),
		'mentors'  => array( 'mentors' => array( 'languages', 'country' ) ),
	);

	/**
	 * How long one apply slice of the command runs, in seconds (plan task A17b): the cursor is handed back and the
	 * fill's lock extended between two slices, so no apply outlasts the lock's time. The suites shorten it.
	 *
	 * @var float|int
	 */
	public static $slice = 30;

	/**
	 * What `pause_until()` calls in place of `sleep()`, given the seconds: null for `sleep()`. The suites set it, so
	 * nothing sleeps (plan task A17b).
	 *
	 * @var callable|null
	 */
	public static $pause = null;

	/**
	 * The fill's lock this `apply()` call holds: `token`, and `own` (taken by the call, let go at its end).
	 *
	 * @var array
	 */
	private static $hold = array();

	/**
	 * The record as this `apply()` call read it once (`record_map()`).
	 *
	 * @var array
	 */
	private static $map = array();

	/**
	 * An Airtable attachment ID, as `WPCPM_People_Files` keys a file.
	 *
	 * @var string
	 */
	private const ATTACHMENT_PATTERN = '/\Aatt[A-Za-z0-9]{14}\z/';

	/** What a staged attachment item keeps (the wave's review): never its link or its thumbnails' links. */
	private const ATTACHMENT_KEYS = array( 'id', 'filename', 'size', 'type' );

	/**
	 * How a pair was made, and the count it adds to.
	 *
	 * @var array<string, string>
	 */
	private const PAIRED_BY = array(
		'link'    => 'paired_link',
		'status'  => 'paired_status',
		'track'   => 'paired_track',
		'date'    => 'paired_date',
		'address' => 'paired_address',
	);

	/**
	 * What the fill needs from the site to plan these rows.
	 *
	 * The account part (plan task A13): every account stamped with a record ID of the rows, every
	 * account an address of the rows belongs to, each with its roles, its foreign stamps, the
	 * fence's answer for an address-found one, its course and its mentor activation time; the live
	 * tracks by status; each Status of the rows read into its state; the notes, translated; the
	 * encoder the hash uses; and the time of the read.
	 *
	 * Plan task A14a's part: `institutions`, the record IDs of every school the site knows, its own
	 * copy of the Institutions table (`WPCPM_Institutions_Index::rows()`) joined with the mentors
	 * sync's lookups, a school being gone only when this list is not empty and lacks it (section 11,
	 * items 80 and 97); `teams`, team record ID => name, the names the students sync resolves the
	 * team with; `answer_columns`, the live tracks' question columns; `links`, record ID => name for
	 * the linked cells of `registration`, left `array()` here, which plan task A16b fills by reading
	 * the linked table once per run (item 96); and `fingerprint`, the keyed fingerprint the hash
	 * covers a certificate code by (`WPCPM_Secret::fingerprint()`, item 95). With `plan()`'s `$seal`,
	 * the fingerprint is one of the two callables handed in, the only things `plan()` calls that are
	 * not its own; the real ones read the site's key (item 100).
	 *
	 * Plan task A14b's part: `feedback_forms`, form key => its form's mentor column and its choice,
	 * rating and consent questions, each with its type and a select's allowed choices, the keys and
	 * the questions `WPCPM_Student_Feedback::forms()` names, then `f50h` and `older` from `COLUMNS`
	 * and `OTHER_CHOICES` (design 3.4); `applications`, the site's mentor applications by address
	 * (section 11, item 103): through `sanitize_email()`, lowercased, compared exactly, never by
	 * `email_hash()`, an address that `sanitize_email()` changes beyond letter case and surrounding
	 * spaces counting as none, since it would match another person's. `plan()` matches a Mentors
	 * row's own address, trimmed and lowercased, against it: since every key is an address
	 * `sanitize_email()` keeps, that is the same answer as reading the row's address through it.
	 * The Mentors rows' addresses are in `by_email` too; the accounts of the Mentors rows' stamps in
	 * `by_mentor_stamp`, resolved where two accounts carry one stamp as provisioning resolves it,
	 * and those stamps in `shared_mentor_stamps`.
	 *
	 * Plan task A15b's part: `record`, read by `record_map()`, the one reader of the record (section 11, item 120):
	 * `enrollments` (stored key => `post`, `hash`, `files`, `rows`, `removed`, `email`), `mentors` (stored key =>
	 * `post`, `hash`, `removed`, `email`), a post with no key left out, the lowest post ID kept for a key two posts
	 * hold; and `held`, table key => how many rows of that table the live records hold: `students`, `reports` and
	 * `feedback` the live enrollments' stored `students:`, `reports:` and `feedback:` rows, each row ID once, `mentors`
	 * the live mentor records. `complete()` judges a read against `held`; `plan()` lists what is gone against the keys. The caller
	 * adds `complete` (true) once `complete()` answered true for the read.
	 *
	 * @param array $rows Table key => array( record ID => Airtable record ).
	 * @return array
	 */
	public static function context( array $rows ): array {
		$tracks = array();

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			$tracks[ (string) $status ] = (string) $row['key'];
		}

		$lookups = WPCPM_Mentors_Sync::lookups();

		return array_merge(
			array(
				'read'           => time(),
				'encode'         => 'wp_json_encode',
				'notes'          => self::notes(),
				'tracks'         => $tracks,
				'statuses'       => self::statuses( $rows, $tracks ),
				'institutions'   => self::schools( $lookups ),
				'teams'          => $lookups['teams'],
				'answer_columns' => self::answer_columns( $tracks ),
				'links'          => array(),
				'fingerprint'    => array( 'WPCPM_Secret', 'fingerprint' ),
				'feedback_forms' => self::feedback_forms(),
				'record'         => self::record_part( self::record_map() ),
			),
			self::applications( $rows ),
			self::accounts( $rows )
		);
	}

	/**
	 * The record's part of `context()`, from what `record_map()` read (plan task A15b).
	 *
	 * @param array $map What `record_map()` answers.
	 * @return array `enrollments`, `mentors`, `held`.
	 */
	private static function record_part( array $map ): array {
		$out  = array(
			'enrollments' => array(),
			'mentors'     => array(),
			'held'        => array_fill_keys( array_keys( self::TABLES ), 0 ),
		);
		$seen = array(); // "table:ID" => table, of the live enrollments' rows.

		foreach ( $map['posts'] as $post_id => $facts ) {
			if ( '' === $facts['key'] || isset( $out['enrollments'][ $facts['key'] ] ) ) {
				continue;
			}

			$out['enrollments'][ $facts['key'] ] = array(
				'post'    => (int) $post_id,
				'hash'    => $facts['hash'],
				'files'   => $facts['files'],
				'rows'    => $facts['rows'],
				'removed' => $facts['removed'],
				'email'   => $facts['email'],
			);

			if ( $facts['removed'] ) {
				continue;
			}

			// Each row ID once: two posts that store one row hold it once (fix round 2).
			foreach ( $facts['rows'] as $row ) {
				foreach ( array( 'students', 'reports', 'feedback' ) as $table ) {
					if ( 0 === strpos( $row, $table . ':' ) ) {
						$seen[ $row ] = $table;
					}
				}
			}
		}

		foreach ( $seen as $table ) {
			++$out['held'][ $table ];
		}

		foreach ( $map['mentors'] as $key => $facts ) {
			$out['mentors'][ (string) $key ] = array(
				'post'    => (int) $facts['post'],
				'hash'    => $facts['hash'],
				'removed' => $facts['removed'],
				'email'   => $facts['email'],
			);

			if ( ! $facts['removed'] ) {
				++$out['held']['mentors'];
			}
		}

		return $out;
	}

	/**
	 * The plan of the record these rows make: pure.
	 *
	 * It reads only its arguments and calls no WordPress function. A certificate code is sealed by
	 * `$seal` (the real caller passes `array( 'WPCPM_Secret', 'seal_for_option' )`); with no sealer,
	 * or when the sealer answers a `WP_Error`, the code is left out and counted `codes_held`.
	 *
	 * **Two callables are handed in**, the sealer's twins (section 11, item 100): `$seal` and the
	 * context's `fingerprint`. They are the only things `plan()` calls that are not its own, and the
	 * real ones (`WPCPM_Secret::seal_for_option()` and `WPCPM_Secret::fingerprint()`) read the site's
	 * key; the suites hand in stand-ins, so the plan stays pure on arrays.
	 *
	 * **Only after a complete read** (section 11, item 129). A caller calls `complete()` before `plan()`; when it
	 * answers `wpcpm_fill_incomplete` the caller neither plans nor applies, since a missing page pairs rows wrongly
	 * (a Students row whose report row sat on the missing page would be planned alone and written over a record made
	 * from both), and ends the fill with `close()` and no plan.
	 *
	 * **Gone** (items 129 and 130). `gone` is filled only when `$context['complete']` is true (the caller sets it
	 * once `complete()` answered true; absent, nothing is ever listed gone) and `$context['record']` is there. For
	 * each group planned: a live enrollment none of whose stored `students:` and `reports:` rows is in the read with
	 * a cell the fill reads filled, and a live mentor record whose key's row is likewise absent or empty, is listed:
	 * its key in `gone` and one `CASE_GONE` row, not blocking. It is neither written nor removed: `apply()` writes
	 * the plan's units only. A removed record is never listed; a record whose rows are read but whose unit is not
	 * planned (a blocked case, a Duplicated row set aside) is not gone.
	 *
	 * **Every problem row carries its `group`**, `students` or `mentors`, the group whose planning raised it.
	 *
	 * @param array         $rows    Table key => array( record ID => Airtable record ).
	 * @param array         $context What `context()` answers.
	 * @param callable|null $seal    The sealer: callable( string ): string, or null.
	 * @return array read, groups, enrollments, mentors, problems, gone, counts (4.9). An enrollment is
	 *               `fields`, `hash` and `user_id`, with `held` (true) when its code could not be
	 *               sealed (section 11, item 95) and `files` (column => attachment IDs) when its report
	 *               row holds a file, for `apply()`; a mentor record is `fields`, `hash` and `user_id`.
	 */
	public static function plan( array $rows, array $context, $seal = null ): array {
		$plan = array(
			'read'        => isset( $context['read'] ) ? (int) $context['read'] : 0,
			'groups'      => array(),
			'enrollments' => array(),
			'mentors'     => array(),
			'problems'    => array(),
			'gone'        => array(),
			'counts'      => self::COUNTS,
		);

		foreach ( self::GROUPS as $group => $tables ) {
			if ( count( array_intersect_key( array_flip( $tables ), $rows ) ) === count( $tables ) ) {
				$plan['groups'][] = $group;
			}
		}

		foreach ( array( 'students', 'reports', 'feedback', 'mentors' ) as $table ) {
			$plan['counts'][ $table . '_rows' ] = isset( $rows[ $table ] ) && is_array( $rows[ $table ] ) ? count( $rows[ $table ] ) : 0;
		}

		$listing = isset( $context['complete'] ) && true === $context['complete'] && isset( $context['record'] ) && is_array( $context['record'] );

		foreach ( array_keys( self::GROUPS ) as $group ) {
			if ( ! in_array( $group, $plan['groups'], true ) ) {
				continue;
			}

			$from = count( $plan['problems'] );

			if ( 'students' === $group ) {
				self::plan_students( $rows, $context, $seal, $plan );
			} else {
				self::plan_mentors( (array) $rows['mentors'], $context, $plan );
			}

			if ( $listing ) {
				self::list_gone( $group, $rows, $context, $plan );
			}

			for ( $i = $from, $n = count( $plan['problems'] ); $i < $n; $i++ ) {
				$plan['problems'][ $i ]['group'] = $group;
			}
		}

		return $plan;
	}

	/**
	 * List what a group's complete read no longer holds (section 11, items 129 and 130): each live record of the group
	 * none of whose stored rows is in the read with a cell the fill reads filled. Its key goes in `gone`, in key
	 * order, with one `CASE_GONE` row, not blocking, about the record's stored address and its key. Pure.
	 *
	 * @param string $group   `students` or `mentors`.
	 * @param array  $rows    The rows read.
	 * @param array  $context The context, with its `record` part.
	 * @param array  $plan    The plan.
	 */
	private static function list_gone( $group, array $rows, array $context, array &$plan ) {
		$record = $context['record'];
		$tables = 'students' === $group ? array( 'students', 'reports' ) : array( 'mentors' );
		$filled = array(); // "table:ID" => true, for each row read with a cell filled.

		foreach ( $tables as $table ) {
			foreach ( isset( $rows[ $table ] ) ? (array) $rows[ $table ] : array() as $id => $row ) {
				$id    = is_array( $row ) && isset( $row['id'] ) ? (string) $row['id'] : (string) $id;
				$cells = is_array( $row ) && isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();

				if ( self::has_read_cell( $table, $cells, $context ) ) {
					$filled[ $table . ':' . $id ] = true;
				}
			}
		}

		$gone = array(); // Key => the stored address.

		if ( 'students' === $group ) {
			foreach ( isset( $record['enrollments'] ) ? (array) $record['enrollments'] : array() as $key => $facts ) {
				if ( ! empty( $facts['removed'] ) ) {
					continue;
				}

				// Its own key's row read with a cell filled: not gone, whatever rows it stores (fix round 2).
				$read  = isset( $filled[ 'students:' . $key ] ) || isset( $filled[ 'reports:' . $key ] );
				$keyed = false; // Whether it stores a students: or reports: row at all.

				foreach ( isset( $facts['rows'] ) ? (array) $facts['rows'] : array() as $row ) {
					$row = (string) $row;

					if ( 0 === strpos( $row, 'students:' ) || 0 === strpos( $row, 'reports:' ) ) {
						$keyed = true;

						if ( isset( $filled[ $row ] ) ) {
							$read = true;
							break;
						}
					}
				}

				// An enrollment that stores no students: and no reports: row did not come from Airtable (release 2
				// makes such records on the site): a read cannot say it left, so it is never gone (fix round 1).
				if ( $keyed && ! $read ) {
					$gone[ (string) $key ] = isset( $facts['email'] ) ? (string) $facts['email'] : '';
				}
			}
		} else {
			foreach ( isset( $record['mentors'] ) ? (array) $record['mentors'] : array() as $key => $facts ) {
				// A key that is not an Airtable record ID was made on the site: a read cannot say it left (fix round 2).
				if ( empty( $facts['removed'] ) && WPCPM_Airtable::is_record_id( (string) $key ) && ! isset( $filled[ 'mentors:' . $key ] ) ) {
					$gone[ (string) $key ] = isset( $facts['email'] ) ? (string) $facts['email'] : '';
				}
			}
		}

		ksort( $gone, SORT_STRING );

		foreach ( $gone as $key => $who ) {
			$plan['gone'][] = (string) $key;
			self::problem( $plan, self::CASE_GONE, false, $who, array( (string) $key ), $context );
		}
	}

	/**
	 * How many of a table's rows hold no cell the fill reads filled (`has_read_cell()`): the rows `read_rows()` sets
	 * aside as empty, counted `empty_rows` (A15b, fix round 1). Pure.
	 *
	 * @param array  $records Record ID => Airtable record.
	 * @param string $table   `students` or `reports`.
	 * @param array  $context The context, for the question columns.
	 * @return int
	 */
	private static function count_empty( array $records, $table, array $context ) {
		$n = 0;

		foreach ( $records as $record ) {
			if ( ! self::has_read_cell( $table, is_array( $record ) && isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array(), $context ) ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * Whether a row holds a filled cell the fill reads: a column of `COLUMNS` of its table and, of a Students Reports
	 * row, a certificate code column, a live track's question column or a file column. A cell is empty when it is
	 * nothing, '', false, an empty list or only spaces. Pure.
	 *
	 * @param string $table   The table key.
	 * @param array  $cells   The row's cells.
	 * @param array  $context The context, for the question columns.
	 * @return bool
	 */
	private static function has_read_cell( $table, array $cells, array $context ) {
		$read  = isset( self::COLUMNS[ $table ] ) ? array_flip( array_values( self::COLUMNS[ $table ] ) ) : array();
		$extra = array();

		if ( 'reports' === $table ) {
			$extra = array_flip( array_map( 'strval', isset( $context['answer_columns'] ) ? (array) $context['answer_columns'] : array() ) );

			if ( class_exists( 'WPCPM_People_Files' ) ) {
				$extra += array_flip( WPCPM_People_Files::file_columns() );
			}
		}

		foreach ( $cells as $column => $value ) {
			$column = (string) $column;

			if ( ! isset( $read[ $column ] ) && ! isset( $extra[ $column ] ) && ! ( 'reports' === $table && self::is_code_column( $column ) ) ) {
				continue;
			}

			if ( ! self::is_empty_cell( is_string( $value ) ? trim( $value ) : $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Write the record from a plan: each enrollment under its person's lock, then each mentor record, by hash, from
	 * a cursor, until a deadline (plan task A15a; design 6.1).
	 *
	 * **The fill's own lock.** The whole walk is made under `LOCK`, so the fill inserts only under it (section 11,
	 * item 43) and writes a mentor record under it (item 20). A caller that already holds it (a sync's tick, the
	 * command) passes its token as the cursor's `lock`; with none given, `apply()` takes the lock for this call and
	 * lets it go at the end. Before the walk, and again before each unit it is about to write, the lock is checked: a
	 * token handed in must still be the row's, and an own lock is extended for `LOCK_TTL` more (item 120). When the
	 * lock is no longer this caller's, the walk stops there, writes nothing more, and `refused` names `LOCK` with
	 * `wpcpm_fill_running`; the cursor says where to resume. A unit that writes nothing needs no check.
	 *
	 * **One map per call** (item 120). Every enrollment's and mentor record's key, Airtable rows, stamp, status and
	 * author is read once (`record_map()`), and answers the lookups, the units refused and the unchanged shortcut,
	 * compared exactly in PHP; a post is read again only under its lock, when it is to be written.
	 *
	 * **The enrollments, in key order.** Both of a unit's IDs are looked up, its Students Reports ID and its Students
	 * ID, removed posts included, so a post found by either is filled and keeps its key (item 33). One live post and
	 * one removed: the live one. Two live posts: the unit is refused (`wpcpm_fill_two_posts`) and neither is
	 * written. Two units that find one post: the strongest match owns it (the post's own key, then its report row,
	 * then its Students row) and the other waits a run (`wpcpm_fill_same_post`; item 119, ranked by the second fix
	 * round). A unit is unchanged, and costs no write at all, not even a lock, when the
	 * stored hash is the plan's, the stored files' digest is the digest of the files it would be given now, and the
	 * stored author is the planned account (items 16, 34 and 117); a removed one is counted `removed` and not written
	 * (item 14). An enrollment erased on the site (`WPCPM_Enrollments::is_erased()`) is read under the person's lock
	 * like any changed unit, and `fill()` writes nothing to it, whatever the base's row still holds: it is counted
	 * `unchanged`. Every other unit is written by `WPCPM_Enrollments::fill()`, which guards its authors, inside the person's
	 * lock (`WPCPM_Enrollments::with_lock()`): the account's, else the address's. A unit whose account or address
	 * differs from the post's is two persons' change: the address's lock first, then the account's, neither waiting
	 * (item 42); when one is held both are let go, and the unit is refused with `wpcpm_person_locked` for the next run.
	 *
	 * **What is handed to `fill()`** is the plan's fields as they are (item 109), the plan's hash, and two additions
	 * of this step: `files`, the stored files of the unit's report row (`WPCPM_People_Files::for_cells()`, from the
	 * plan's `files` entry, its attachment IDs by column) and, for the account's current enrollment, the account's own
	 * images (`copy_account_images()`), a column the account holds taking the account's entry and the Airtable copy
	 * of that column left out (item 40); and the stored sealed code where it must stay (`stored_code()`, items 95 and
	 * 118). Once a fill succeeded, still under the lock, the row's images with no author are given the student's
	 * account. No account's meta is written: the account's images stay where they are.
	 *
	 * **Then the mentor records, in key order**, each by `WPCPM_Mentor_Records::fill()`, and each one written with
	 * one `mentor_rec_changed` history row (actor 0, the `system` ground, the names of the fields written); a record
	 * whose row the log refuses, or one of whose writes the database refuses, is put back as it was (items 47 and
	 * 121) and refused with `wpcpm_mrec_write`.
	 *
	 * **The cursor.** It stops at `$deadline` (a `microtime( true )`, 0 for none), after at least one unit, and
	 * answers where it stopped: `phase` (`enrollments`, `mentors`, `list` when only the list is left, or `done`), `after` (the last key handled), the
	 * units refused before anything is written (`refusals`, found on the first call) and the caller's `lock`. Given
	 * back, it resumes after that key, so two applies with a deadline write what one without writes. After the last
	 * mentor record, `WPCPM_People_Views::write_list()`, the one view release 1 writes, with autoload off. The counts
	 * are this call's.
	 *
	 * **A request cut short** mid-write (a fatal error, a killed process) leaves the fields it wrote with no history
	 * row and no stamp, since `fill()` clears the stamp before its first write: the next run writes the unit again,
	 * and its row names every field the post holds.
	 *
	 * No email, no Airtable request, no account made, adopted or revoked, no role changed, and no action of this
	 * plugin fired (WordPress's own hooks of a post write run as they always do).
	 *
	 * @param array     $plan     What `plan()` answered.
	 * @param float|int $deadline A `microtime( true )` to stop at; 0 to run to the end.
	 * @param array     $cursor   What the last call answered as its cursor, and the caller's `lock`; array() to start.
	 * @return array `done`, `cursor`, `written` (enrollments), `unchanged` (enrollments, an erased one among them, and
	 *               mentor records), `removed` (units whose record was removed: not written), `mentors_written`,
	 *               `refused` (key => error code).
	 */
	public static function apply( array $plan, $deadline = 0, array $cursor = array() ): array {
		$answer = array(
			'done'            => false,
			'cursor'          => $cursor,
			'written'         => 0,
			'unchanged'       => 0,
			'removed'         => 0,
			'mentors_written' => 0,
			'refused'         => array(),
		);

		$given = isset( $cursor['lock'] ) && is_string( $cursor['lock'] ) ? $cursor['lock'] : '';

		self::$hold = array(
			'token' => '' !== $given ? $given : (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL ),
			'own'   => '' === $given,
		);

		try {
			if ( '' === self::$hold['token'] || ( ! self::$hold['own'] && ! self::keep_lock() ) ) {
				$answer['refused'][ self::LOCK ] = 'wpcpm_fill_running';
				return $answer;
			}

			self::$map = self::record_map();

			return self::walk( $plan, (float) $deadline, $cursor, $answer );
		} finally {
			if ( self::$hold['own'] && '' !== self::$hold['token'] ) {
				WPCPM_Lock::release( self::LOCK, self::$hold['token'] );
			}

			self::$hold = array();
			self::$map  = array();
		}
	}

	/**
	 * Remove a record from the site's record, on an Administrator's command only (`wp wpcredits people_fill
	 * --remove=<key>`; design 6.1). The caller passes the operator's account ID (0 for the system) and has checked
	 * the operator's capability: nothing here asks who is signed in. An enrollment goes through
	 * `WPCPM_Enrollments::remove()` (under the person's lock); a mentor record through `WPCPM_Mentor_Records::remove()`
	 * with its `mentor_rec_changed` history row, under the fill's lock (section 11, item 121), refused with
	 * `wpcpm_fill_running` while a fill holds it; and in both cases the person's notes through
	 * `WPCPM_Person_Notes::remove_for()` of the record's own key, once the record is removed (item 23). Each is given
	 * `WPCPM_People_Keys::STATUS_REMOVED`; nothing is deleted.
	 *
	 * @param mixed $key   An enrollment key, an old Airtable ID an enrollment came from, or a mentor key.
	 * @param mixed $actor The operator's account ID, 0 for the system.
	 * @return true|WP_Error True; `wpcpm_fill_unknown` for a key nothing holds; `wpcpm_fill_running`; or the record's
	 *                       own refusal.
	 */
	public static function remove( $key, $actor ) {
		$enrollment = WPCPM_People_Keys::is_enrollment_key( $key ) ? WPCPM_Enrollments::find_by_key( $key, true ) : 0;

		if ( 0 !== $enrollment ) {
			$record = WPCPM_Enrollments::get( $enrollment );
			$own    = is_array( $record ) ? (string) $record['key'] : '';
			$done   = WPCPM_Enrollments::remove( $own, $actor );

			if ( is_wp_error( $done ) ) {
				return $done;
			}

			self::remove_notes( $own );

			return true;
		}

		$mentor = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key, true ) : 0;
		$record = 0 !== $mentor ? WPCPM_Mentor_Records::get( $mentor ) : null;

		if ( null === $record ) {
			return new WP_Error( 'wpcpm_fill_unknown', __( 'Nothing on the site has that key.', 'wpcredits-program-manager' ) );
		}

		$actor = self::actor_id( $actor );

		if ( null === $actor ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_fill_running', __( 'A fill is running. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );
		}

		try {
			return self::remove_mentor( $record, $actor );
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * The mentor path of `remove()`, under the fill's lock.
	 *
	 * @param array $record The mentor record, as `WPCPM_Mentor_Records::get()` reads it.
	 * @param int   $actor  The operator's account ID, 0 for the system.
	 * @return true|WP_Error
	 */
	private static function remove_mentor( array $record, $actor ) {
		$own = (string) $record['key'];

		if ( ! $record['removed'] ) {
			$done = WPCPM_Mentor_Records::remove( $own );

			if ( is_wp_error( $done ) ) {
				return $done;
			}

			$row = WPCPM_Institution_Audit::record_mentor_rec(
				array(
					'kind'       => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
					'mentor_rec' => $own,
					'subject'    => $own,
					'actor'      => $actor,
					'ground'     => 0 === $actor ? WPCPM_Institution_Audit::GROUND_SYSTEM : WPCPM_Institution_Audit::GROUND_MANAGER,
					'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'    => __( 'Removed from the site\'s record.', 'wpcredits-program-manager' ),
					'data'       => array( 'removed' => true ),
				)
			);

			// A removal the history cannot hold did not happen (section 11, item 47): the record is put back.
			if ( is_wp_error( $row ) ) {
				$back = wp_update_post(
					array(
						'ID'          => $record['post_id'],
						'post_status' => 'private',
					),
					true
				);
				$data = is_wp_error( $back ) || ! $back ? array( 'removed' => true ) : '';

				return new WP_Error( 'wpcpm_mrec_write', __( 'The mentor record could not be written. Try again in a while.', 'wpcredits-program-manager' ), $data );
			}
		}

		self::remove_notes( $own );

		return true;
	}

	/**
	 * Whether the fill's lock is still this call's, checked before each write (section 11, item 120): a token handed
	 * in must still be the row's and not run out; an own lock is held `LOCK_TTL` more, its new token kept for the
	 * release.
	 *
	 * @return bool
	 */
	private static function keep_lock(): bool {
		$token = isset( self::$hold['token'] ) ? (string) self::$hold['token'] : '';

		if ( '' === $token ) {
			return false;
		}

		if ( empty( self::$hold['own'] ) ) {
			return ctype_digit( $token ) && (int) $token > time() && (string) WPCPM_Lock::until( self::LOCK ) === $token;
		}

		$next = (string) WPCPM_Lock::extend( self::LOCK, $token, self::LOCK_TTL );

		if ( '' === $next ) {
			return false;
		}

		self::$hold['token'] = $next;

		return true;
	}

	/**
	 * Every enrollment and mentor record the site holds, at every status, read once (section 11, item 120): one query
	 * of each type, which primes the meta of every post it finds, so what follows reads from the cache.
	 *
	 * **Shared.** The record's part of `context()` (plan task A15b: the keys the record holds, their stored hashes
	 * and post IDs, the rows it holds per table) is this reader's answer; it is read once per call, by one reader.
	 *
	 * Each enrollment: `key` (the stored key, '' for a post half written), `rows` (its `_wpcpm_enr_airtable` rows),
	 * `hash` and `files` (its stamp's hash and files' digest, '' for none), `removed`, `author`, `email`. The lookups
	 * index the posts whose key was written, the lowest post ID first, as `WPCPM_Enrollments::find_by_key()` answers:
	 * by the key, then by a `reports:` row, then by a `students:` row, each compared exactly. Each mentor record, by
	 * its stored key: `post`, `hash`, `removed`, `author`, `email`.
	 *
	 * @return array `posts` (post ID => facts), `by_key`, `by_reports`, `by_students` (ID => post ID), `mentors`
	 *               (key => facts).
	 */
	private static function record_map(): array {
		$map = array(
			'posts'       => array(),
			'by_key'      => array(),
			'by_reports'  => array(),
			'by_students' => array(),
			'mentors'     => array(),
		);

		foreach ( self::posts_of( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::ALL_STATUSES ) as $post ) {
			$id     = (int) $post->ID;
			$key    = get_post_meta( $id, WPCPM_Enrollments::META_KEY, true );
			$key    = is_string( $key ) && WPCPM_People_Keys::is_enrollment_key( $key ) ? $key : '';
			$source = get_post_meta( $id, WPCPM_Enrollments::META_SOURCE, true );
			$rows   = array_map( 'strval', (array) get_post_meta( $id, WPCPM_Enrollments::META_AIRTABLE, false ) );
			$email  = get_post_meta( $id, WPCPM_Enrollments::META_EMAIL, true );

			$map['posts'][ $id ] = array(
				'key'     => $key,
				'rows'    => $rows,
				'hash'    => is_array( $source ) && isset( $source['hash'] ) ? (string) $source['hash'] : '',
				'files'   => is_array( $source ) && isset( $source['files'] ) ? (string) $source['files'] : '',
				'removed' => WPCPM_People_Keys::STATUS_REMOVED === $post->post_status,
				'author'  => (int) $post->post_author,
				'email'   => is_string( $email ) ? $email : '',
			);

			if ( '' === $key ) {
				continue;
			}

			if ( ! isset( $map['by_key'][ $key ] ) ) {
				$map['by_key'][ $key ] = $id;
			}

			foreach ( $rows as $row ) {
				foreach ( array( 'reports', 'students' ) as $table ) {
					if ( 0 === strpos( $row, $table . ':' ) && ! isset( $map[ 'by_' . $table ][ substr( $row, strlen( $table ) + 1 ) ] ) ) {
						$map[ 'by_' . $table ][ substr( $row, strlen( $table ) + 1 ) ] = $id;
					}
				}
			}
		}

		foreach ( self::posts_of( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::ALL_STATUSES ) as $post ) {
			$id     = (int) $post->ID;
			$key    = get_post_meta( $id, WPCPM_Mentor_Records::META_KEY, true );
			$source = get_post_meta( $id, WPCPM_Mentor_Records::META_SOURCE, true );

			if ( ! is_string( $key ) || ! WPCPM_People_Keys::is_mentor_key( $key ) || isset( $map['mentors'][ $key ] ) ) {
				continue;
			}

			$email = get_post_meta( $id, WPCPM_Mentor_Records::META_EMAIL, true );

			$map['mentors'][ $key ] = array(
				'post'    => $id,
				'hash'    => is_array( $source ) && isset( $source['hash'] ) ? (string) $source['hash'] : '',
				'removed' => WPCPM_People_Keys::STATUS_REMOVED === $post->post_status,
				'author'  => (int) $post->post_author,
				'email'   => is_string( $email ) ? $email : '',
			);
		}

		return $map;
	}

	/**
	 * Every post of a type at these statuses, in post ID order, its meta primed by the query.
	 *
	 * @param string   $type     A post type.
	 * @param string[] $statuses The statuses, every one registered.
	 * @return WP_Post[]
	 */
	private static function posts_of( $type, array $statuses ): array {
		$posts = get_posts(
			array(
				'post_type'              => $type,
				'post_status'            => $statuses,
				'numberposts'            => -1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'suppress_filters'       => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		return array_values(
			array_filter(
				(array) $posts,
				static function ( $post ) {
					return $post instanceof WP_Post;
				}
			)
		);
	}

	/**
	 * The walk of `apply()`, made while the fill's lock is held.
	 *
	 * @param array $plan     The plan.
	 * @param float $deadline When to stop, 0 for never.
	 * @param array $cursor   Where the last call stopped.
	 * @param array $answer   The answer being built.
	 * @return array The answer.
	 */
	private static function walk( array $plan, $deadline, array $cursor, array $answer ): array {
		$enrollments = isset( $plan['enrollments'] ) && is_array( $plan['enrollments'] ) ? $plan['enrollments'] : array();
		$mentors     = isset( $plan['mentors'] ) && is_array( $plan['mentors'] ) ? $plan['mentors'] : array();

		ksort( $enrollments, SORT_STRING );
		ksort( $mentors, SORT_STRING );

		$phase = isset( $cursor['phase'] ) && in_array( $cursor['phase'], array( 'enrollments', 'mentors', 'list', 'done' ), true ) ? $cursor['phase'] : 'enrollments';
		$after = isset( $cursor['after'] ) && is_string( $cursor['after'] ) ? $cursor['after'] : '';

		if ( ! isset( $cursor['refusals'] ) || ! is_array( $cursor['refusals'] ) ) {
			$cursor['refusals'] = self::refusals( $enrollments );
		}

		self::prime_accounts( $enrollments );

		$steps = array(
			'enrollments' => $enrollments,
			'mentors'     => $mentors,
		);

		foreach ( $steps as $step => $units ) {
			if ( 'done' === $phase || 'list' === $phase || ( 'mentors' === $phase && 'enrollments' === $step ) ) {
				continue;
			}

			if ( $phase !== $step ) {
				$phase = $step;
				$after = '';
			}

			$keys = array_map( 'strval', array_keys( $units ) );

			foreach ( $keys as $index => $key ) {
				if ( '' !== $after && strcmp( $key, $after ) <= 0 ) {
					continue;
				}

				$went_on = 'enrollments' === $step ? self::apply_enrollment( $key, (array) $units[ $key ], $cursor['refusals'], $answer ) : self::apply_mentor( $key, (array) $units[ $key ], $answer );

				// The fill's lock is no longer this call's: nothing more is written, and the next call resumes here.
				if ( ! $went_on ) {
					$answer['refused'][ self::LOCK ] = 'wpcpm_fill_running';
					$cursor['phase']                 = $step;
					$cursor['after']                 = $after;
					$answer['cursor']                = $cursor;

					return $answer;
				}

				$after = $key;

				if ( $deadline > 0 && microtime( true ) >= $deadline && ( isset( $keys[ $index + 1 ] ) || 'enrollments' === $step ) ) {
					$cursor['phase']  = $step;
					$cursor['after']  = $after;
					$answer['cursor'] = $cursor;

					return $answer;
				}
			}
		}

		// The list is a write too: with the fill's lock lost, none is written, and the next call writes it.
		if ( 'done' !== $phase && ! self::keep_lock() ) {
			$answer['refused'][ self::LOCK ] = 'wpcpm_fill_running';
			$cursor['phase']                 = 'list';
			$cursor['after']                 = '';
			$answer['cursor']                = $cursor;

			return $answer;
		}

		if ( 'done' !== $phase && class_exists( 'WPCPM_People_Views' ) ) {
			WPCPM_People_Views::write_list();
		}

		$cursor['phase']  = 'done';
		$cursor['after']  = '';
		$answer['cursor'] = $cursor;
		$answer['done']   = true;

		return $answer;
	}

	/**
	 * The accounts whose own images an enrollment may be given, their meta read into the cache in one query, so the
	 * walk asks nothing per account; and the images' own meta likewise.
	 *
	 * @param array $enrollments Key => planned unit.
	 */
	private static function prime_accounts( array $enrollments ): void {
		$users = array();

		foreach ( $enrollments as $unit ) {
			$fields = isset( $unit['fields'] ) && is_array( $unit['fields'] ) ? $unit['fields'] : array();
			$user   = isset( $fields['user_id'] ) && is_numeric( $fields['user_id'] ) ? (int) $fields['user_id'] : 0;

			if ( $user > 0 && isset( $fields['state'] ) && WPCPM_Enrollment_States::is_current( $fields['state'] ) ) {
				$users[ $user ] = $user;
			}
		}

		if ( empty( $users ) || ! class_exists( 'WPCPM_Student_Report_Form' ) ) {
			return;
		}

		update_meta_cache( 'user', array_values( $users ) );

		$images = array();

		foreach ( $users as $user ) {
			foreach ( (array) get_user_meta( $user, WPCPM_Student_Report_Form::META_IMAGES, true ) as $attachment ) {
				if ( is_numeric( $attachment ) && (int) $attachment > 0 ) {
					$images[ (int) $attachment ] = (int) $attachment;
				}
			}
		}

		if ( ! empty( $images ) ) {
			update_meta_cache( 'post', array_values( $images ) );
		}
	}

	/**
	 * The planned units refused before anything is written (section 11, items 119 and the second fix round), found on
	 * the first call.
	 *
	 * A unit that finds two live posts is refused `wpcpm_fill_two_posts`. Of the units that find one post, the
	 * strongest match owns it and is filled: a match by the post's own key, then by its report row, then by its
	 * Students row. Every other unit that found the post waits this run (`wpcpm_fill_same_post`); the owner's fill
	 * keeps only its own Airtable rows, so the row that led the other unit to the post is gone at the next run, which
	 * makes that unit a post of its own. Nothing is ever refused for both. Within one plan two units cannot tie: a
	 * post holds one key, one report row and one Students row, and each Airtable ID belongs to one unit of a plan. Were
	 * a tie to happen all the same, the unit with the lower key owns the post and the other waits.
	 *
	 * @param array $enrollments Key => planned unit.
	 * @return array<string, string> Key => error code, in key order.
	 */
	private static function refusals( array $enrollments ): array {
		$by_post = array(); // Post ID => key => the rank of its match.
		$out     = array();

		foreach ( $enrollments as $key => $unit ) {
			$found = self::locate( (string) $key, (array) $unit );

			if ( '' !== $found['refuse'] ) {
				$out[ (string) $key ] = $found['refuse'];
			} elseif ( 0 !== $found['post'] ) {
				$by_post[ $found['post'] ][ (string) $key ] = $found['rank'];
			}
		}

		foreach ( $by_post as $units ) {
			if ( count( $units ) < 2 ) {
				continue;
			}

			$keys = array_keys( $units );

			usort(
				$keys,
				static function ( $a, $b ) use ( $units ) {
					$by_rank = $units[ $b ] <=> $units[ $a ];

					return 0 !== $by_rank ? $by_rank : strcmp( (string) $a, (string) $b );
				}
			);

			foreach ( array_slice( $keys, 1 ) as $key ) {
				$out[ (string) $key ] = 'wpcpm_fill_same_post';
			}
		}

		ksort( $out, SORT_STRING );

		return $out;
	}

	/**
	 * The post a planned unit is filled into (section 11, items 14, 33 and 119). Both of its IDs are looked up, the
	 * Students Reports ID and the Students ID, removed posts included; its key when it names neither. The same post,
	 * or one post found: that post. One live post and one removed: the live one. Two live posts: none, and the unit
	 * is refused `wpcpm_fill_two_posts`; the fill never removes a record by itself. Two removed posts: the one the
	 * report ID found, which the walk counts as removed.
	 *
	 * @param string $key  The unit's key.
	 * @param array  $unit The planned unit.
	 * @return array `post` (0 for none), `rank` (how the unit matches it: 3 by the post's own key, 2 by its report
	 *               row, 1 by its Students row) and `refuse` ('' or the error code).
	 */
	private static function locate( $key, array $unit ): array {
		$airtable = isset( $unit['fields']['airtable'] ) && is_array( $unit['fields']['airtable'] ) ? $unit['fields']['airtable'] : array();
		$reports  = isset( $airtable['reports'] ) && is_string( $airtable['reports'] ) ? $airtable['reports'] : '';
		$students = isset( $airtable['students'] ) && is_string( $airtable['students'] ) ? $airtable['students'] : '';
		$found    = array(
			'post'   => 0,
			'rank'   => 0,
			'refuse' => '',
		);

		$posts = '' === $reports && '' === $students ? array( self::post_of( $key ) ) : array( '' !== $reports ? self::post_of( $reports ) : 0, '' !== $students ? self::post_of( $students ) : 0 );
		$posts = array_values( array_unique( array_filter( $posts ) ) );

		if ( empty( $posts ) ) {
			return $found;
		}

		if ( 2 === count( $posts ) ) {
			$live = array_values(
				array_filter(
					$posts,
					static function ( $post_id ) {
						return ! self::post_facts( $post_id )['removed'];
					}
				)
			);

			if ( 2 === count( $live ) ) {
				$found['refuse'] = 'wpcpm_fill_two_posts';
				return $found;
			}

			$posts = empty( $live ) ? $posts : $live;
		}

		$facts         = self::post_facts( $posts[0] );
		$found['post'] = $posts[0];

		if ( in_array( $facts['key'], array_filter( array( (string) $key, $reports, $students ) ), true ) ) {
			$found['rank'] = 3;
		} elseif ( '' !== $reports && in_array( 'reports:' . $reports, $facts['rows'], true ) ) {
			$found['rank'] = 2;
		} else {
			$found['rank'] = 1;
		}

		return $found;
	}

	/**
	 * The enrollment that holds an ID, removed ones included, from the call's map, as
	 * `WPCPM_Enrollments::find_by_key()` would find it: by the key, then a `reports:` row, then a `students:` row.
	 *
	 * @param string $id An enrollment key or an Airtable ID.
	 * @return int The post ID, 0 for none.
	 */
	private static function post_of( $id ): int {
		foreach ( array( 'by_key', 'by_reports', 'by_students' ) as $index ) {
			if ( isset( self::$map[ $index ][ $id ] ) ) {
				return (int) self::$map[ $index ][ $id ];
			}
		}

		return 0;
	}

	/**
	 * What the walk knows of an enrollment's post from the call's map.
	 *
	 * @param int $post_id The post.
	 * @return array `key`, `rows`, `hash`, `files`, `removed`, `author`, `email`.
	 */
	private static function post_facts( $post_id ): array {
		return isset( self::$map['posts'][ $post_id ] ) ? self::$map['posts'][ $post_id ] : array(
			'key'     => '',
			'rows'    => array(),
			'hash'    => '',
			'files'   => '',
			'removed' => false,
			'author'  => 0,
			'email'   => '',
		);
	}

	/**
	 * Write one planned enrollment, and count it.
	 *
	 * @param string $key      The unit's key.
	 * @param array  $unit     The planned unit: fields, hash, user_id, and `held` and `files` when planned.
	 * @param array  $refusals Key => the error code of a unit refused before anything is written.
	 * @param array  $answer   The answer, counted into.
	 * @return bool False when the fill's lock is no longer this call's, and nothing was written.
	 */
	private static function apply_enrollment( $key, array $unit, array $refusals, array &$answer ): bool {
		if ( isset( $refusals[ $key ] ) ) {
			$answer['refused'][ $key ] = $refusals[ $key ];
			return true;
		}

		$fields = isset( $unit['fields'] ) && is_array( $unit['fields'] ) ? $unit['fields'] : array();
		$user   = isset( $fields['user_id'] ) && is_numeric( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;
		$email  = isset( $fields['email'] ) && is_string( $fields['email'] ) ? strtolower( trim( $fields['email'] ) ) : '';
		$open   = isset( $fields['state'] ) && WPCPM_Enrollment_States::is_current( $fields['state'] );
		$cells  = self::file_cells_of( $unit );
		$hash   = isset( $unit['hash'] ) ? (string) $unit['hash'] : '';

		$fields['user_id'] = $user;
		$fields['files']   = self::files_for( $cells, $user, $open );

		$post_id = self::locate( $key, $unit )['post'];
		$stored  = 0 !== $post_id ? self::post_facts( $post_id ) : null;

		// A removed record counts as gone (item 14); an unchanged unit costs no write at all, not even a lock.
		if ( null !== $stored && $stored['removed'] ) {
			++$answer['removed'];
			return true;
		}

		if ( null !== $stored && '' !== $stored['key'] && $user === $stored['author'] && $hash === $stored['hash'] && self::files_digest( $fields['files'] ) === $stored['files'] ) {
			++$answer['unchanged'];
			return true;
		}

		if ( ! self::keep_lock() ) {
			return false;
		}

		$held  = ! empty( $unit['held'] );
		$locks = self::lock_order( null !== $stored ? array( $stored['author'], $stored['email'] ) : null, array( $user, $email ) );
		$names = array_map(
			static function ( array $person ) {
				return WPCPM_Enrollments::lock_name( $person[0], $person[1] );
			},
			$locks
		);

		$result = self::under_locks(
			$locks,
			static function () use ( $fields, $hash, $post_id, $held, $cells, $user, $names ) {
				$fields = self::stored_code( $fields, $post_id, $held );
				// The locks are named, so a post whose person changed since the walk read it is refused.
				$filled = WPCPM_Enrollments::fill( $fields, $hash, $post_id, $names );

				// Once the fill wrote, the report row's images no account owns are given the student's. A fill that wrote
				// nothing gives no image an author: an enrollment removed or erased, which the fill answers unwritten,
				// keeps its images as they are. One being erased is its erasure's alone: its images are given to nobody.
				if ( ! is_wp_error( $filled ) && ! empty( $filled['written'] ) && $user > 0 && ! empty( $cells ) && ! ( self::held_on() && WPCPM_People_Privacy::erasing( (int) $filled['post_id'] ) ) ) {
					WPCPM_People_Files::for_cells( $cells, $user );
				}

				return $filled;
			}
		);

		if ( is_wp_error( $result ) ) {
			$answer['refused'][ $key ] = $result->get_error_code();
		} elseif ( ! empty( $result['written'] ) ) {
			++$answer['written'];
		} elseif ( isset( $result['post_id'] ) && WPCPM_People_Keys::STATUS_REMOVED === get_post_status( (int) $result['post_id'] ) ) {
			++$answer['removed'];
		} else {
			++$answer['unchanged'];
		}

		return true;
	}

	/**
	 * The planned fields with the stored sealed code where it must stay, read under the person's lock (section 11,
	 * items 95 and 118): a code that could not be sealed this time keeps the one the record holds; and a code that
	 * did not change keeps the stored sealed value, the two unsealed in memory and compared, so a random sealer
	 * rewrites nothing and names no graduation in the history. Neither plain value is kept or logged.
	 *
	 * @param array $fields  The planned fields.
	 * @param int   $post_id The enrollment's post, 0 for a new one.
	 * @param bool  $held    Whether the plan held the code back.
	 * @return array The fields to hand to `fill()`.
	 */
	private static function stored_code( array $fields, $post_id, $held ): array {
		$now    = 0 !== $post_id ? WPCPM_Enrollments::get( $post_id ) : null;
		$stored = is_array( $now ) && is_array( $now['graduation'] ) && isset( $now['graduation']['code'] ) && is_string( $now['graduation']['code'] ) ? $now['graduation']['code'] : '';

		if ( '' === $stored ) {
			return $fields;
		}

		$planned = isset( $fields['graduation']['code'] ) && is_string( $fields['graduation']['code'] ) ? $fields['graduation']['code'] : '';
		$keep    = $held && '' === $planned;

		if ( ! $keep && '' !== $planned && $planned !== $stored && class_exists( 'WPCPM_Secret' ) ) {
			$was  = WPCPM_Secret::unseal_from_option( $stored );
			$is   = WPCPM_Secret::unseal_from_option( $planned );
			$keep = is_string( $was ) && is_string( $is ) && '' !== $was && hash_equals( $was, $is );
			unset( $was, $is );
		}

		if ( $keep ) {
			$fields['graduation']         = isset( $fields['graduation'] ) && is_array( $fields['graduation'] ) ? $fields['graduation'] : array();
			$fields['graduation']['code'] = $stored;
		}

		return $fields;
	}

	/**
	 * Write one planned mentor record, with its history row, and count it. Made under the fill's lock, which the
	 * walk holds, and under the mentor's own lock (`wpcpm_mrec_<key>`, the name `WPCPM_Mentor_Records` writes under),
	 * taken before the record is read and let go after its history row and any put-back, so no writer of the site
	 * changes the record between them. A mentor's lock held elsewhere refuses the unit (`wpcpm_mrec_locked`) for the
	 * next run, and nothing of it is written.
	 *
	 * @param string $key    The mentor key.
	 * @param array  $unit   The planned unit: fields, hash, user_id.
	 * @param array  $answer The answer, counted into.
	 * @return bool False when the fill's lock is no longer this call's, and nothing was written.
	 */
	private static function apply_mentor( $key, array $unit, array &$answer ): bool {
		$fields = isset( $unit['fields'] ) && is_array( $unit['fields'] ) ? $unit['fields'] : array();
		$hash   = isset( $unit['hash'] ) ? (string) $unit['hash'] : '';
		$known  = isset( self::$map['mentors'][ $key ] ) ? self::$map['mentors'][ $key ] : null;
		$user   = isset( $fields['user_id'] ) && is_numeric( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;

		// A removed record counts as gone; an unchanged one costs no write and no read.
		if ( null !== $known && $known['removed'] ) {
			++$answer['removed'];
			return true;
		}

		if ( null !== $known && $known['hash'] === $hash && $known['author'] === $user ) {
			++$answer['unchanged'];
			return true;
		}

		if ( ! self::keep_lock() ) {
			return false;
		}

		$lock  = self::MENTOR_LOCK_PREFIX . $key;
		$token = WPCPM_Lock::take( $lock, self::MENTOR_LOCK_TTL );

		if ( '' === $token ) {
			$answer['refused'][ $key ] = 'wpcpm_mrec_locked';
			return true;
		}

		try {
			self::apply_mentor_locked( $key, $fields, $hash, $known, $answer );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		return true;
	}

	/**
	 * The part of `apply_mentor()` made under the mentor's lock: the record read, filled, its history row, and the
	 * put-back of a write or a row refused. A copy a fill cut short left (`WPCPM_Mentor_Records::META_BEFORE`) is what
	 * the history row compares against and a put-back writes, but for a record being erased or erased, which is put
	 * back from no copy; otherwise the store keeps the record as read before its first write, until the history row
	 * holds the change. A record being erased takes no write of the fill (`WPCPM_Mentor_Records::fill()` answers it
	 * unwritten), and counts as unchanged.
	 *
	 * @param string     $key    The mentor key.
	 * @param array      $fields The planned fields.
	 * @param string     $hash   The unit's hash.
	 * @param array|null $known  What the call's map knows of the record, null for a new one.
	 * @param array      $answer The answer, counted into.
	 */
	private static function apply_mentor_locked( $key, array $fields, $hash, $known, array &$answer ): void {
		$post_id = null !== $known ? (int) $known['post'] : 0;

		if ( $post_id > 0 && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		$rows    = 0 !== $post_id ? self::mentor_rows( $post_id ) : null;
		$before  = $rows;
		$restore = $rows;
		$keep    = null;

		if ( null !== $rows ) {
			$stamped = array() !== $rows['meta'][ WPCPM_Mentor_Records::META_SOURCE ];
			$record  = WPCPM_Mentor_Records::get( $post_id );

			// A record being erased or erased is put back from no copy, and keeps none for this fill: what a copy holds
			// is the erasure's to delete, and a record being erased takes no write but its erasure's.
			$frozen = null !== $record && self::held_on() && ( WPCPM_People_Privacy::erasing( $post_id ) || WPCPM_People_Privacy::is_erased( $record, true ) );
			$kept   = $stamped || $frozen ? '' : get_post_meta( $post_id, WPCPM_Mentor_Records::META_BEFORE, true );

			if ( is_array( $kept ) && isset( $kept['author'], $kept['meta'] ) ) {
				// A fill cut short left this copy: the record as it was before that fill changed it.
				$before  = $kept;
				$restore = $kept;
			} elseif ( ! $stamped && array() === WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 1 ) ) {
				// Made by a fill that stopped before its first history row: recorded as made, as a new record is.
				$before = null;
			} elseif ( ! $frozen ) {
				// The record as read, which the store keeps under the guards before its first write.
				$keep = $rows;
			}
		}

		// The guard is the author a put-back writes: the record's, or the one the copy a fill cut short kept.
		$author = isset( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;
		$write  = static function ( $rollback_author = null ) use ( $key, $fields, $hash, $post_id, $rows, $before, $restore, $keep, &$answer ) {
			if ( null !== $restore && null !== $rollback_author ) {
				$restore['rollback_author'] = $rollback_author;
			}

			self::apply_mentor_write( $key, $fields, $hash, $post_id, $rows, $before, $restore, $keep, $answer );
			return true;
		};
		$result = null !== $restore && $restore['author'] !== $author
			? WPCPM_Mentor_Records::with_account_guard( $restore['author'], $write, true ) : $write();

		if ( is_wp_error( $result ) ) {
			$answer['refused'][ $key ] = $result->get_error_code();
		}
	}

	/**
	 * Write and, if refused, put back while the mentor and original author's guards remain held.
	 *
	 * @param string     $key     The mentor key.
	 * @param array      $fields  The planned fields.
	 * @param string     $hash    The unit's hash.
	 * @param int        $post_id The existing post, or zero.
	 * @param array|null $rows    Its author and meta rows as read under the mentor's lock, null for a new record.
	 * @param array|null $before  What its history row compares against: those rows, the copy a fill cut short kept,
	 *                            or null for a record made by a fill that stopped before its first history row.
	 * @param array|null $restore What a put-back writes: those rows or that copy, with a safe rollback author when
	 *                            needed.
	 * @param array|null $keep    The copy the store keeps before its first write, null for none.
	 * @param array      $answer  The answer, counted into.
	 */
	private static function apply_mentor_write( $key, array $fields, $hash, $post_id, $rows, $before, $restore, $keep, array &$answer ): void {
		$result = WPCPM_Mentor_Records::fill( $fields, $hash, $post_id, false, $keep );

		if ( is_wp_error( $result ) ) {
			// A write refused part way left the fields written before it: put back as for a refused row (item 121).
			if ( 'wpcpm_mrec_write' === $result->get_error_code() ) {
				$written_to = 0 !== $post_id ? $post_id : self::mentor_post_by_title( $key );

				if ( 0 !== $written_to && self::mentor_touched( $written_to, $rows ) ) {
					self::mentor_put_back( $written_to, $restore );
				} elseif ( null !== $keep ) {
					// The record reads as it did: the copy kept for this fill goes with it.
					delete_post_meta( $post_id, WPCPM_Mentor_Records::META_BEFORE );
				}
			} elseif ( null !== $keep ) {
				delete_post_meta( $post_id, WPCPM_Mentor_Records::META_BEFORE );
			}

			$answer['refused'][ $key ] = $result->get_error_code();
			return;
		}

		if ( empty( $result['written'] ) ) {
			if ( null !== $keep ) {
				delete_post_meta( $post_id, WPCPM_Mentor_Records::META_BEFORE );
			}

			++$answer['unchanged'];
			return;
		}

		$after     = self::mentor_rows( (int) $result['post_id'] );
		$changed   = self::mentor_changed( $before, $after );
		$fill_hash = hash( 'sha256', wp_json_encode( array( $hash, $after ) ) );
		$row       = 0;

		// A retry after the history write recognizes its completed fields and account, even without the stamp.
		if ( null !== $rows && array() === $rows['meta'][ WPCPM_Mentor_Records::META_SOURCE ] ) {
			$latest = WPCPM_Institution_Audit::entries_for_mentor_rec( $key, 1 );

			if ( isset( $latest[0]['data']['fill_hash'] ) && $fill_hash === $latest[0]['data']['fill_hash'] && WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED === $latest[0]['kind'] ) {
				$row = (int) $latest[0]['id'];
			}
		}

		if ( 0 === $row ) {
			$row = WPCPM_Institution_Audit::record_mentor_rec(
				array(
					'kind'       => WPCPM_Institution_Audit::KIND_MENTOR_REC_CHANGED,
					'mentor_rec' => $key,
					'subject'    => $key,
					'actor'      => 0,
					'ground'     => WPCPM_Institution_Audit::GROUND_SYSTEM,
					'evidence'   => WPCPM_Institution_Audit::EVIDENCE_LIVE,
					'message'    => __( 'Filled from Airtable.', 'wpcredits-program-manager' ),
					'data'       => array(
						'fields'    => $changed,
						'fill_hash' => $fill_hash,
					),
				)
			);
		}

		// A change the history cannot hold did not happen (section 11, item 47): the record goes back as it was.
		if ( is_wp_error( $row ) ) {
			self::mentor_put_back( (int) $result['post_id'], $restore );
			$answer['refused'][ $key ] = 'wpcpm_mrec_write';
			return;
		}

		// The history holds the change now: the copy has done its work before the stamp is written.
		delete_post_meta( (int) $result['post_id'], WPCPM_Mentor_Records::META_BEFORE );

		$stamp = array(
			'hash' => $hash,
			'at'   => time(),
		);

		if ( false === update_post_meta( (int) $result['post_id'], WPCPM_Mentor_Records::META_SOURCE, $stamp ) && get_post_meta( (int) $result['post_id'], WPCPM_Mentor_Records::META_SOURCE, true ) !== $stamp ) {
			$answer['refused'][ $key ] = 'wpcpm_mrec_write';
			return;
		}

		++$answer['mentors_written'];
	}

	/**
	 * A mentor record's author and meta rows, for its put-back and its history row.
	 *
	 * @param int $post_id The record's post.
	 * @return array array( 'author' => int, 'meta' => meta key => rows ).
	 */
	private static function mentor_rows( $post_id ): array {
		$post = get_post( $post_id );
		$meta = array();

		foreach ( WPCPM_Mentor_Records::FIELDS as $meta_key ) {
			$meta[ $meta_key ] = (array) get_post_meta( $post_id, $meta_key, false );
		}

		return array(
			'author' => $post ? (int) $post->post_author : 0,
			'meta'   => $meta,
		);
	}

	/**
	 * The names of a mentor record's fields a fill wrote, the account as `user_id`, the stamp left out.
	 *
	 * @param array|null $before The rows before, null for a new record.
	 * @param array      $after  The rows after.
	 * @return string[]
	 */
	private static function mentor_changed( $before, array $after ): array {
		$names = array();

		if ( null !== $before && $before['author'] !== $after['author'] ) {
			$names[] = 'user_id';
		}

		foreach ( WPCPM_Mentor_Records::FIELDS as $field => $meta_key ) {
			$was = null !== $before && isset( $before['meta'][ $meta_key ] ) ? (array) $before['meta'][ $meta_key ] : array();

			if ( 'source' !== $field && serialize( $was ) !== serialize( $after['meta'][ $meta_key ] ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Compares two lists of rows exactly, types and order kept.
				$names[] = $field;
			}
		}

		return $names;
	}

	/**
	 * Put a mentor record back as it was before a fill whose history row, or one of whose writes, was refused (section
	 * 11, items 47 and 121): the stamp is cleared first, the fields and the author put back, the old stamp written last
	 * and only when every other row came back, so a failure anywhere leaves no stamp and the next run writes again,
	 * with a row. A new record is left with no meta at all, so the next fill of its key takes it up by its title.
	 * Nothing is deleted.
	 *
	 * @param int        $post_id The record's post.
	 * @param array|null $before  The rows before, null for a new record.
	 */
	private static function mentor_put_back( $post_id, $before ): void {
		$author = null !== $before ? ( $before['rollback_author'] ?? $before['author'] ) : 0;
		$source = WPCPM_Mentor_Records::META_SOURCE;
		$whole  = true;

		delete_post_meta( $post_id, $source );

		foreach ( WPCPM_Mentor_Records::FIELDS as $meta_key ) {
			$rows = null !== $before && isset( $before['meta'][ $meta_key ] ) ? (array) $before['meta'][ $meta_key ] : array();

			if ( $source === $meta_key || (array) get_post_meta( $post_id, $meta_key, false ) === $rows ) {
				continue;
			}

			delete_post_meta( $post_id, $meta_key );

			foreach ( $rows as $row ) {
				add_post_meta( $post_id, $meta_key, wp_slash( $row ), false );
			}

			if ( (array) get_post_meta( $post_id, $meta_key, false ) !== $rows ) {
				$whole = false;
			}
		}

		$post = get_post( $post_id );

		if ( null !== $before && $post && (int) $post->post_author !== $author ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_author' => $author,
				)
			);

			$post  = get_post( $post_id );
			$whole = $whole && $post && (int) $post->post_author === $author;
		}

		if ( $whole && null !== $before ) {
			foreach ( $before['meta'][ $source ] as $row ) {
				add_post_meta( $post_id, $source, wp_slash( $row ), false );
			}
		}

		// The kept copy has done its work once every row is back; left in place when one is not, it still says what the next fill compares against.
		if ( $whole ) {
			delete_post_meta( $post_id, WPCPM_Mentor_Records::META_BEFORE );
		}
	}

	/**
	 * Whether a refused fill changed a mentor record: its author or its meta read now differ from those read before.
	 *
	 * A refusal made before any write leaves the record as it was, so nothing is put back and a dead author stays.
	 *
	 * @param int        $post_id The record's post.
	 * @param array|null $before  The rows before, null for a record this call's map did not know.
	 * @return bool
	 */
	private static function mentor_touched( $post_id, $before ): bool {
		if ( null === $before ) {
			return true;
		}

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $post_id, 'posts' );
			wp_cache_delete( $post_id, 'post_meta' );
		}

		$now = self::mentor_rows( $post_id );

		return $now['author'] !== $before['author'] || serialize( $now['meta'] ) !== serialize( $before['meta'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Compares two lists of rows exactly, types and order kept.
	}

	/**
	 * A mentor record's post left by a fill whose key write was refused: found by its title, the key alone, compared
	 * exactly, at every status.
	 *
	 * @param string $key A mentor key.
	 * @return int The post ID, 0 for none.
	 */
	private static function mentor_post_by_title( $key ): int {
		$found = WPCPM_Mentor_Records::find_by_key( $key, true );

		if ( 0 !== $found ) {
			return $found;
		}

		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Records::POST_TYPE,
				'post_status'      => WPCPM_Mentor_Records::ALL_STATUSES,
				'title'            => $key,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		foreach ( (array) $ids as $id ) {
			$post = get_post( (int) $id );

			if ( $post && $post->post_title === $key ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * The persons' locks a unit's write takes, in order: the planned person's alone, or, when the post's person
	 * differs from it (another account, an account found for an address, another address), the address's lock
	 * first and then the account's (section 11, item 42); of two accounts the post's first.
	 *
	 * @param array|null $stored  array( user ID, address ) of the post, null for a new one.
	 * @param array      $planned array( user ID, address ) planned.
	 * @return array[] Each array( user ID, address ).
	 */
	private static function lock_order( $stored, array $planned ): array {
		$name = static function ( array $person ) {
			return WPCPM_Enrollments::lock_name( $person[0], $person[1] );
		};

		if ( null === $stored || $name( $stored ) === $name( $planned ) ) {
			return array( $planned );
		}

		$both = array( $stored, $planned );

		// The address's lock first: a person held by address before an account.
		if ( 0 !== (int) $stored[0] && 0 === (int) $planned[0] ) {
			$both = array( $planned, $stored );
		}

		return $both;
	}

	/**
	 * Run work under each of these persons' locks, taken in order; none waits, and when one is held every lock taken
	 * is let go and the work is not run.
	 *
	 * @param array[]  $locks Each array( user ID, address ).
	 * @param callable $work  The work.
	 * @return mixed What the work answers, or `wpcpm_person_locked`.
	 */
	private static function under_locks( array $locks, callable $work ) {
		if ( empty( $locks ) ) {
			return $work();
		}

		$first = array_shift( $locks );

		return WPCPM_Enrollments::with_lock(
			$first[0],
			$first[1],
			static function () use ( $locks, $work ) {
				return self::under_locks( $locks, $work );
			}
		);
	}

	/**
	 * The report row's file cells of a planned unit, in the shape `WPCPM_People_Files::for_cells()` reads: column =>
	 * list of `array( 'id' => attachment ID )`.
	 *
	 * @param array $unit The planned unit.
	 * @return array
	 */
	private static function file_cells_of( array $unit ): array {
		$cells = array();

		foreach ( isset( $unit['files'] ) && is_array( $unit['files'] ) ? $unit['files'] : array() as $column => $ids ) {
			foreach ( (array) $ids as $id ) {
				if ( is_string( $id ) && 1 === preg_match( self::ATTACHMENT_PATTERN, $id ) ) {
					$cells[ (string) $column ][] = array( 'id' => $id );
				}
			}
		}

		return $cells;
	}

	/**
	 * An enrollment's files: the stored files of its report row, by column, and for the account's current enrollment
	 * the account's own images, a column the account holds taking the account's entry (section 11, item 40). Reads
	 * only: an image's author is given after the fill, under the person's lock.
	 *
	 * @param array $cells The report row's file cells.
	 * @param int   $user  The account, 0 for none.
	 * @param bool  $open  Whether the enrollment is current.
	 * @return array Column => list of entries.
	 */
	private static function files_for( array $cells, $user, $open ): array {
		if ( ! class_exists( 'WPCPM_People_Files' ) ) {
			return array();
		}

		$files = empty( $cells ) ? array() : WPCPM_People_Files::for_cells( $cells, 0 );

		if ( $user > 0 && $open ) {
			foreach ( WPCPM_People_Files::copy_account_images( $user ) as $column => $entries ) {
				$files[ $column ] = $entries;
			}
		}

		return $files;
	}

	/**
	 * The digest of an enrollment's files, as its stamp keeps it beside the plan's hash (section 11, item 117): ''
	 * for none; the same digest `WPCPM_Enrollments::fill()` stores.
	 *
	 * @param mixed $files Column => list of entries.
	 * @return string
	 */
	private static function files_digest( $files ): string {
		if ( ! is_array( $files ) || empty( $files ) ) {
			return '';
		}

		return hash( 'sha256', serialize( $files ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A digest's input, never stored or read back.
	}

	/**
	 * Give a person's notes the removed status, under the record's own key, once the record is removed.
	 *
	 * @param string $key The record's own key.
	 */
	private static function remove_notes( $key ): void {
		if ( class_exists( 'WPCPM_Person_Notes' ) && '' !== $key ) {
			WPCPM_Person_Notes::remove_for( $key );
		}
	}

	/**
	 * An actor's ID as given: an integer of zero or more, or the digits of one.
	 *
	 * @param mixed $value The actor.
	 * @return int|null Null for a value that is nobody's ID.
	 */
	private static function actor_id( $value ) {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}

		return is_string( $value ) && ctype_digit( $value ) && (string) (int) $value === $value ? (int) $value : null;
	}

	/**
	 * The last fills' facts, newest first: what `OPT_RUNS` holds, read whole.
	 *
	 * `close()` writes the option (plan task A15b); before the first fill, and on any option that is
	 * not a list of runs, the answer is none yet. A row that is not a run (no start or finish time) is left out.
	 *
	 * @return array[] Each started, finished, groups, complete, short, written, unchanged, error, skipped.
	 */
	public static function runs(): array {
		$stored = get_option( self::OPT_RUNS, array() );
		$out    = array();

		if ( ! is_array( $stored ) ) {
			return $out;
		}

		foreach ( $stored as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['started'], $row['finished'] ) || ! is_numeric( $row['started'] ) || ! is_numeric( $row['finished'] ) ) {
				continue;
			}

			$out[] = array(
				'started'   => (int) $row['started'],
				'finished'  => (int) $row['finished'],
				'groups'    => isset( $row['groups'] ) && is_array( $row['groups'] ) ? array_values( array_map( 'strval', $row['groups'] ) ) : array(),
				'complete'  => ! empty( $row['complete'] ),
				'short'     => isset( $row['short'] ) && is_array( $row['short'] ) ? array_values( array_map( 'strval', $row['short'] ) ) : array(),
				'written'   => isset( $row['written'] ) ? (int) $row['written'] : 0,
				'unchanged' => isset( $row['unchanged'] ) ? (int) $row['unchanged'] : 0,
				'error'     => isset( $row['error'] ) && is_string( $row['error'] ) ? $row['error'] : '',
				'skipped'   => ! empty( $row['skipped'] ),
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return $b['started'] <=> $a['started'];
			}
		);

		return $out;
	}

	/**
	 * When the newest complete fill of a group finished, 0 for none.
	 *
	 * For '' both groups: the older of the two groups' last complete fills, so the answer says how
	 * fresh the whole record is. A skipped run filled nothing and is never complete.
	 *
	 * @param string $group `students`, `mentors`, or '' for both.
	 * @return int
	 */
	public static function last_complete( $group = '' ): int {
		if ( '' === $group ) {
			$each = array();
			foreach ( array_keys( self::GROUPS ) as $one ) {
				$each[] = self::last_complete( $one );
			}

			return (int) min( $each );
		}

		$last = 0;

		foreach ( self::runs() as $run ) {
			if ( $run['complete'] && ! $run['skipped'] && in_array( (string) $group, $run['groups'], true ) && $run['finished'] > $last ) {
				$last = $run['finished'];
			}
		}

		return $last;
	}

	/**
	 * Whether a fill's read is whole, in the manner of `WPCPM_Sync_Guard::check()` (plan task A15b; design 6.1).
	 *
	 * A table is short when a page of its read failed, when its read did not end (`ended` not true: the last page
	 * still gave an offset; a missing `ended` counts as short), or when it read fewer than half the rows the record
	 * holds from it (`$context['record']['held']`): 400 against 1,000 is short, 500 against 1,000 is not, anything
	 * against 0 (a first fill) is not. For each group with at least one of its tables named in `$reads`, every table
	 * of that group is judged, and one not named is short; with no table named at all, every table is short, so a
	 * caller that lost its reads never lists every live record gone (fix round 2). A mentors-only read judges Mentors
	 * alone.
	 *
	 * **An incomplete read writes nothing** (section 11, item 129). The callers (plan tasks A16b, A17a and A17b) call
	 * this before `plan()`; on its error they neither plan nor apply, and end the fill with `close()` and no plan, its
	 * facts' `short` the keys this error's data names. Only after a true answer do they plan, with the context's
	 * `complete` set to true, so `plan()` may list what is gone.
	 *
	 * @param array $reads   Table key => array( 'rows' => int, 'pages' => int, 'failed' => bool, 'ended' => bool ).
	 * @param array $context What `context()` answers (its `record` part).
	 * @return true|WP_Error `wpcpm_fill_incomplete`, its data `short` (the table keys, in `TABLES` order).
	 */
	public static function complete( array $reads, array $context ) {
		$held   = isset( $context['record']['held'] ) && is_array( $context['record']['held'] ) ? $context['record']['held'] : array();
		$names  = array(
			'students' => 'Students',
			'reports'  => 'Students Reports',
			'feedback' => 'Feedback',
			'mentors'  => 'Mentors',
		);
		$short  = array();
		$judged = array(); // Table key => true: every table of a group with one of its tables named.

		foreach ( self::GROUPS as $tables ) {
			if ( empty( $reads ) || array() !== array_intersect_key( $reads, array_flip( $tables ) ) ) {
				$judged += array_fill_keys( $tables, true );
			}
		}

		foreach ( array_keys( self::TABLES ) as $table ) {
			if ( ! isset( $judged[ $table ] ) ) {
				continue;
			}

			// A table of a named group that is not named was not read: short.
			$read  = isset( $reads[ $table ] ) ? (array) $reads[ $table ] : array( 'failed' => true );
			$rows  = isset( $read['rows'] ) ? (int) $read['rows'] : 0;
			$holds = isset( $held[ $table ] ) ? (int) $held[ $table ] : 0;

			if ( ! empty( $read['failed'] ) || ! isset( $read['ended'] ) || true !== $read['ended'] || ( $holds > 0 && $rows * 2 < $holds ) ) {
				$short[] = $table;
			}
		}

		if ( empty( $short ) ) {
			return true;
		}

		return new WP_Error(
			'wpcpm_fill_incomplete',
			sprintf(
				/* translators: %s: the Airtable tables read short, joined by commas. */
				__( 'The fill read %s short, so nothing was written and nothing was marked gone. The next fill reads it again.', 'wpcredits-program-manager' ),
				implode(
					', ',
					array_map(
						static function ( $table ) use ( $names ) {
							return $names[ $table ];
						},
						$short
					)
				)
			),
			array( 'short' => $short )
		);
	}

	/**
	 * Keep one page of a table's read between ticks (plan task A15b), in `STAGE_PREFIX . <table>_<page>`, autoload
	 * off. An unchanged value is no failure: `update_option()` answers false for it.
	 *
	 * @param string $table A key of `TABLES`.
	 * @param int    $page  The page's number, 0 or more.
	 * @param array  $rows  The page's Airtable records.
	 * @return bool
	 */
	public static function stage( $table, $page, array $rows ): bool {
		if ( ! is_string( $table ) || ! isset( self::TABLES[ $table ] ) || ! is_numeric( $page ) || (int) $page < 0 ) {
			return false;
		}

		return self::store( self::STAGE_PREFIX . $table . '_' . (int) $page, array_values( $rows ) );
	}

	/**
	 * Every page of a table staged, record ID => row, in page order.
	 *
	 * @param string $table A key of `TABLES`.
	 * @return array
	 */
	public static function staged( $table ): array {
		$out = array();

		if ( ! is_string( $table ) || ! isset( self::TABLES[ $table ] ) ) {
			return $out;
		}

		$pages = array();

		foreach ( self::stage_names() as $name ) {
			if ( 1 === preg_match( '/\A' . preg_quote( self::STAGE_PREFIX . $table . '_', '/' ) . '(\d+)\z/', $name, $m ) ) {
				$pages[ (int) $m[1] ] = $name;
			}
		}

		ksort( $pages, SORT_NUMERIC );

		foreach ( $pages as $name ) {
			foreach ( (array) get_option( $name, array() ) as $id => $row ) {
				$id = is_array( $row ) && isset( $row['id'] ) ? (string) $row['id'] : (string) $id;

				$out[ $id ] = $row;
			}
		}

		return $out;
	}

	/**
	 * Keep a group's plan between ticks (plan task A15b; section 11, item 131): its enrollments in chunks of
	 * `PLAN_CHUNK`, in `STAGE_PREFIX . plan_<group>_<n>` from 1, in the plan's order, then the head in
	 * `STAGE_PREFIX . plan_<group>_0`: `chunks` (how many) and `plan`, the plan with its enrollments left empty
	 * (`read`, `groups`, `mentors`, `problems`, `gone`, `counts` kept).
	 *
	 * **Whole or absent** (fix round 2). The group's head is deleted before any chunk is written, and the new head is
	 * written only once every chunk was saved: a request that dies part way, or a chunk the database refuses, leaves
	 * no head, so `staged_plan()` answers `array()` and never new chunks and old ones read as one plan. A refused
	 * chunk answers false. An empty plan answers false and writes nothing. Each group stages under its own
	 * names, so the two syncs, which may be mid-run at the same moment, never touch each other's. Autoload off.
	 *
	 * @param string $group A key of `GROUPS`.
	 * @param array  $plan  What `plan()` answered.
	 * @return bool False when a write was refused or the group is unknown.
	 */
	public static function stage_plan( $group, array $plan ): bool {
		if ( ! is_string( $group ) || ! isset( self::GROUPS[ $group ] ) ) {
			return false;
		}

		if ( empty( $plan ) ) {
			return false;
		}

		$prefix      = self::STAGE_PREFIX . 'plan_' . $group . '_';
		$enrollments = isset( $plan['enrollments'] ) && is_array( $plan['enrollments'] ) ? $plan['enrollments'] : array();
		$chunks      = array_chunk( $enrollments, self::PLAN_CHUNK, true );

		// The old head goes first: from here until the new head, no plan of this group is staged at all.
		delete_option( $prefix . '0' );

		foreach ( $chunks as $index => $chunk ) {
			if ( ! self::store( $prefix . ( $index + 1 ), $chunk ) ) {
				return false;
			}
		}

		$plan['enrollments'] = array();

		return self::store(
			$prefix . '0',
			array(
				'chunks' => count( $chunks ),
				'plan'   => $plan,
			)
		);
	}

	/**
	 * A group's staged plan, read back chunk by chunk, equal to the one staged; array() when none is staged or a
	 * chunk is missing, never a part of one.
	 *
	 * @param string $group A key of `GROUPS`.
	 * @return array
	 */
	public static function staged_plan( $group ): array {
		if ( ! is_string( $group ) || ! isset( self::GROUPS[ $group ] ) ) {
			return array();
		}

		$prefix = self::STAGE_PREFIX . 'plan_' . $group . '_';
		$head   = get_option( $prefix . '0', null );

		if ( ! is_array( $head ) || ! isset( $head['chunks'], $head['plan'] ) || ! is_array( $head['plan'] ) ) {
			return array();
		}

		$plan                = $head['plan'];
		$plan['enrollments'] = array();

		for ( $n = 1; $n <= (int) $head['chunks']; $n++ ) {
			$chunk = get_option( $prefix . $n, null );

			if ( ! is_array( $chunk ) ) {
				return array();
			}

			$plan['enrollments'] += $chunk;
		}

		return $plan;
	}

	/**
	 * Delete a group's staging, its pages (the tables of `GROUPS[ $group ]`) and its plan's chunks, and nothing of the
	 * other group's; with '' every option whose name starts with `STAGE_PREFIX`.
	 *
	 * @param string $group A key of `GROUPS`, or '' for all.
	 */
	public static function clear_stage( $group = '' ): void {
		$group = (string) $group;

		if ( '' !== $group && ! isset( self::GROUPS[ $group ] ) ) {
			return;
		}

		$pattern = '' === $group ? '' : '/\A' . preg_quote( self::STAGE_PREFIX, '/' ) . '(?:(?:' . implode( '|', array_map( 'preg_quote', self::GROUPS[ $group ] ) ) . ')|plan_' . preg_quote( $group, '/' ) . ')_\d+\z/';

		foreach ( self::stage_names() as $name ) {
			if ( '' === $pattern || 1 === preg_match( $pattern, $name ) ) {
				delete_option( $name );
			}
		}
	}

	/**
	 * End a fill, whatever its outcome (complete, short, failed, skipped): the one call that does (plan task A15b;
	 * section 11, item 132).
	 *
	 * In this order: (a) the run row of 4.9 is built (`started`, `finished` now, `groups`, `complete`, `short`,
	 * `written` the enrollments and the mentor records written, `unchanged`, `error`, `skipped`), `complete` only with
	 * no table short, no error and not skipped, and stored first in `OPT_RUNS`, newest first, the last 20 kept,
	 * autoload off; (b) after a short read or an error the report is handed `array()`, nothing else (the report
	 * compares exactly the groups a plan names, section 11, item 133), a skipped run's plan as it was given, else the plan with
	 * `apply()`'s refusals as blocking rows (`CASE_TWO_POSTS` with both records' keys, `CASE_NOT_WRITTEN` for the
	 * rest, each with its group); (c) when `WPCPM_People_Parity` is loaded, its `build()` and `save()`, which read
	 * `runs()` themselves, which is why the row is stored first; (d) when `$facts['staged']` is true (a sync's tick,
	 * which staged its pages and plan; never the command, which keeps them in memory), each of the run's groups'
	 * staging is cleared; (e) the run row is answered.
	 *
	 * **It never throws** (fix round 2). A `Throwable` of the report's `build()` or `save()` is caught: the stored run
	 * row is rewritten with the fixed error "The report of differences could not be built." (never the throwable's
	 * message, which could hold a value) and `complete` false, and the staging is cleared in the `finally`, so the
	 * staged rows, which hold students' answers, never outlive the fill and a sync's record phase always ends. A run
	 * with no known group is not complete, its error a fixed sentence. The refusal under `LOCK` (`wpcpm_fill_running`) is no row: it is the run's error.
	 *
	 * **After an incomplete read** (section 11, item 129) the caller passes no plan (`array()`) and the short tables'
	 * keys: nothing was planned, written or marked gone.
	 *
	 * Nothing else: no email, no Airtable request, no account or role touched.
	 *
	 * @param array $plan  What `plan()` answered, or array() after a short, failed or skipped read.
	 * @param array $facts `started` (int), `groups` (string[]), `short` (table keys), `written`, `unchanged`,
	 *                     `mentors_written`, `refused` (key => error code, summed over the apply calls), `error`
	 *                     (string), `skipped` (bool), `staged` (bool: the fill staged between ticks).
	 * @return array The run row.
	 * @throws RuntimeException Never out of it: a refused save of the report is caught here, and the run is answered
	 *                          as one whose report could not be built.
	 */
	public static function close( array $plan, array $facts ): array {
		$listed  = static function ( $value, array $known ) {
			return array_values( array_intersect( $known, array_map( 'strval', is_array( $value ) ? $value : array() ) ) );
		};
		$refused = isset( $facts['refused'] ) && is_array( $facts['refused'] ) ? $facts['refused'] : array();
		$error   = isset( $facts['error'] ) && is_string( $facts['error'] ) ? $facts['error'] : '';

		if ( '' === $error && isset( $refused[ self::LOCK ] ) ) {
			$error = __( 'A fill is running. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' );
		}

		$run = array(
			'started'   => isset( $facts['started'] ) ? (int) $facts['started'] : 0,
			'finished'  => time(),
			'groups'    => $listed( isset( $facts['groups'] ) ? $facts['groups'] : array(), array_keys( self::GROUPS ) ),
			'complete'  => false,
			'short'     => $listed( isset( $facts['short'] ) ? $facts['short'] : array(), array_keys( self::TABLES ) ),
			'written'   => ( isset( $facts['written'] ) ? (int) $facts['written'] : 0 ) + ( isset( $facts['mentors_written'] ) ? (int) $facts['mentors_written'] : 0 ),
			'unchanged' => isset( $facts['unchanged'] ) ? (int) $facts['unchanged'] : 0,
			'error'     => $error,
			'skipped'   => ! empty( $facts['skipped'] ),
		);

		if ( empty( $run['groups'] ) && '' === $run['error'] ) {
			$run['error'] = __( 'The fill named no group, so nothing was filled.', 'wpcredits-program-manager' );
		}

		$run['complete'] = ! empty( $run['groups'] ) && empty( $run['short'] ) && '' === $run['error'] && ! $run['skipped'];

		// Once per fill (fix round 2 of plan task A16b): a slice whose state was never stored is played again, and its
		// replay must not store a second row, a false one, on top of the true one, nor build the report from nothing.
		$known = $run['started'] > 0 ? self::run_of( $run['started'], $run['groups'] ) : array();

		if ( array() !== $known ) {
			if ( ! empty( $facts['staged'] ) ) {
				try {
					foreach ( $run['groups'] as $group ) {
						self::clear_stage( $group );
					}
				} catch ( Throwable $thrown ) {
					// Nothing of a fill's end may throw; the staging is cleared by the next fill's start.
					unset( $thrown );
				}
			}

			return $known;
		}

		$stored = false;

		try {
			// (a) First: the report reads runs() itself. Inside the `try`, so a row the database refuses still clears
			// the staging in the `finally`.
			self::store_run( $run );

			$stored = true;

			// Build the comparison report from the stored run.
			$report = self::report_plan( $plan, $run, $refused );

			// A save refused without a throw leaves the older report stored, which condition 6 and the summary's line
			// read: the run is then answered as one whose report could not be built. Once the comparison was deleted
			// after the switch, save() refuses by design and writes nothing, and the run is complete as before.
			if ( class_exists( 'WPCPM_People_Parity' ) && ! WPCPM_People_Parity::save( WPCPM_People_Parity::build( $report ) ) && ! self::comparison_deleted() ) {
				throw new RuntimeException( 'The report of differences was not saved.' );
			}
		} catch ( Throwable $thrown ) {
			// Never the throwable's message: it could hold a value of a row. A row that could not be stored is
			// answered as it was built.
			if ( $stored ) {
				$failed             = $run;
				$failed['error']    = __( 'The report of differences could not be built.', 'wpcredits-program-manager' );
				$failed['complete'] = false;

				try {
					self::replace_run( $run, $failed );
				} catch ( Throwable $again ) {
					unset( $again );
				}

				$run = $failed;
			}
		} finally {
			// (d) Only a fill that staged clears: the command keeps its read in memory and passes no `staged`, so it
			// never deletes the pages of a sync between two ticks.
			if ( ! empty( $facts['staged'] ) ) {
				foreach ( $run['groups'] as $group ) {
					self::clear_stage( $group );
				}
			}
		}

		return $run;
	}

	/**
	 * Whether the privacy tools that handle the held fields are loaded.
	 *
	 * @return bool
	 */
	public static function held_on(): bool {
		return class_exists( 'WPCPM_People_Privacy' );
	}

	/**
	 * The columns one read of a table names (section 11, item 54): for `students`, `feedback` and `mentors` the names of
	 * `COLUMNS[ $table ]`; for `reports` `COLUMNS['reports']`, then the questions of every live track
	 * (`WPCPM_Student_Report_Form::fields()` of each `WPCPM_Tracks::live()` row's key), then the 13 file columns of
	 * `WPCPM_People_Files::file_columns()`. Each once, in that order; with the privacy tools, also the
	 * Students accessibility needs and Feedback free text columns, never Notes. Never a column whose name, its
	 * leading spaces aside, starts with `CODE_PREFIX` in any letter case. The fill adds
	 * `code_columns()` to a Students Reports read itself; the import's read asks this list as it is.
	 *
	 * A table the fill does not read names nothing: a caller must never send a read with no fields, since Airtable
	 * answers one with every column, the held ones among them.
	 *
	 * @param string $table A key of `COLUMNS`.
	 * @return string[]
	 */
	public static function read_fields( $table ): array {
		if ( ! is_string( $table ) || ! isset( self::COLUMNS[ $table ] ) ) {
			return array();
		}

		$fields = array_values( self::COLUMNS[ $table ] );

		if ( 'reports' === $table ) {
			if ( class_exists( 'WPCPM_Student_Report_Form' ) ) {
				foreach ( WPCPM_Tracks::live() as $row ) {
					$fields = array_merge( $fields, array_keys( (array) WPCPM_Student_Report_Form::fields( (string) $row['key'] ) ) );
				}
			}

			if ( class_exists( 'WPCPM_People_Files' ) ) {
				$fields = array_merge( $fields, WPCPM_People_Files::file_columns() );
			}
		}

		$held = self::held_columns( $table );
		if ( self::held_on() ) {
			$extra  = 'students' === $table ? array( 'Accessibility needs' ) : ( 'feedback' === $table ? $held : array() );
			$fields = array_merge( $fields, $extra );
			$held   = array_values( array_diff( $held, $extra ) );
		}

		$out = array();

		foreach ( $fields as $field ) {
			if ( ! is_string( $field ) || '' === $field || in_array( $field, $out, true ) || in_array( $field, $held, true ) || self::is_code_column( ltrim( $field ) ) ) {
				continue;
			}

			$out[] = $field;
		}

		return $out;
	}

	/**
	 * The certificate code columns of the Students Reports table: the keys of the columns `cached_schema()` gives for the
	 * table the `reports_table` setting names whose names start with `CODE_PREFIX`, in any letter case, in the schema's
	 * order. `cached_schema()` reads the schema itself when it holds none, so this asks it once and makes no second
	 * call. `array()` on a `WP_Error` (the schema endpoint needs the token's `schema.bases:read` scope) or a table the
	 * schema does not hold: the read then goes on without them.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @return string[]
	 */
	public static function code_columns( WPCPM_Airtable $airtable ): array {
		$codes = self::codes_in( $airtable->cached_schema() );

		return null === $codes ? array() : $codes;
	}

	/**
	 * The certificate code columns a schema read gives for the Students Reports table, or null when the read is a
	 * `WP_Error` or the schema does not hold that table: a fill then knows no answer, which is not the same as a table
	 * with no code column (fix round 1 of plan task A16b).
	 *
	 * @param array|WP_Error $read What `cached_schema()` answered.
	 * @return string[]|null
	 */
	private static function codes_in( $read ) {
		$table = (string) WPCPM_Settings::get_value( self::TABLES['reports'], '' );

		if ( is_wp_error( $read ) || ! isset( $read['schema'][ $table ]['columns'] ) || ! is_array( $read['schema'][ $table ]['columns'] ) ) {
			return null;
		}

		$out = array();

		foreach ( array_keys( $read['schema'][ $table ]['columns'] ) as $name ) {
			if ( self::is_code_column( (string) $name ) ) {
				$out[] = (string) $name;
			}
		}

		return $out;
	}

	/**
	 * One page of a table, every row (no formula), its fields named: `read_fields()`, and for `reports` also the
	 * certificate code columns: `$codes` when given (a sync's fill passes the ones it read once at its start, so the
	 * schema is never asked once a page), else `code_columns()`. The table is the one its setting in `TABLES` names.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param string         $table    A key of `TABLES`.
	 * @param string         $offset   The offset the last page gave; '' for the first.
	 * @param string[]|null  $codes    The code columns to name for `reports`; null to ask `code_columns()`.
	 * @return array|WP_Error `rows` (record ID => record) and `offset` ('' after the last page), or the client's
	 *                        refusal; `wpcpm_no_table` for a table the fill does not read.
	 */
	public static function read_page( WPCPM_Airtable $airtable, $table, $offset = '', $codes = null ) {
		$fields = self::read_fields( $table );

		if ( ! isset( self::TABLES[ (string) $table ] ) || array() === $fields ) {
			return new WP_Error( 'wpcpm_no_table', __( 'No Airtable table was specified.', 'wpcredits-program-manager' ) );
		}

		if ( 'reports' === $table ) {
			$codes  = null === $codes ? self::code_columns( $airtable ) : array_map( 'strval', (array) $codes );
			$fields = array_values( array_unique( array_merge( $fields, $codes ) ) );
		}

		$page = $airtable->fetch_page(
			(string) WPCPM_Settings::get_value( self::TABLES[ $table ], '' ),
			array(
				'fields' => $fields,
				'offset' => (string) $offset,
			)
		);

		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$rows = array();

		foreach ( isset( $page['records'] ) && is_array( $page['records'] ) ? $page['records'] : array() as $record ) {
			if ( is_array( $record ) && isset( $record['id'] ) && is_scalar( $record['id'] ) ) {
				$rows[ (string) $record['id'] ] = $record;
			}
		}

		return array(
			'rows'   => $rows,
			'offset' => isset( $page['offset'] ) && is_scalar( $page['offset'] ) ? (string) $page['offset'] : '',
		);
	}

	/**
	 * One slice of a sync's fill of a group (plan task A16b; section 11, item 142): the record phase of the students
	 * sync calls it for `students`, and the mentors sync's for `mentors` (plan task A17a), until the fill is over, its
	 * progress in `$state['record']`. The mentors group reads the Mentors table whole, every Status and no formula
	 * (item 111: the sync's own read asks for Active rows only, and a record whose row a fill did not read would be
	 * listed gone), its Languages and Country names once, and no code column.
	 *
	 * The steps, one a call: **codes**, at the fill's start, the schema read once: the certificate code columns of
	 * the Students Reports table and the tables the group's link cells point to, kept in the state (a read that fails
	 * waits as a refused read does, and if it will not mend the fill ends incomplete before any page, nothing written:
	 * a read without the code columns would take every stored code off its record); **read** one page of the current table (the first call clears the group's staging
	 * first, so pages a fill that died left never mix into this read), stage it, and after a Students Reports page
	 * list its files and fetch what is listed until three seconds before the deadline; **links**, the names of the
	 * rows the group's link cells point to, read once (`LINKS`; a read that fails waits, and if it will not mend the
	 * fill ends incomplete, nothing written, since IDs in place of names would rewrite every enrollment with a
	 * language; only an ID the map does not hold, a row deleted in Airtable, is kept as an ID); **plan**, under the fill's lock: the staged pages, a table with fewer staged rows than its read
	 * counted marked failed, `context()`, `complete()` before `plan()`, the plan staged; **apply**, one `apply()` a call
	 * under the lock, extended at each call and taken again when it ran out with nobody holding it; then `close()`.
	 *
	 * A refused read the sync would retry (`WPCPM_Students_Sync::retry_delay()` above 0) waits, at most five times in
	 * one fill; any other, or the sixth, marks the table failed and the fill ends incomplete, the read's own error in
	 * the run row. An offset Airtable no longer honors reads that table again from its first page, at most twice.
	 *
	 * **The fill's failure stays the fill's.** It never answers a `WP_Error` and never throws: a `Throwable` ends the
	 * fill through `close()` with a fixed error, the lock let go, since a sync must never be left unable to end. Every
	 * `close()` of a tick says `staged`, so the group's staging is cleared whatever the outcome.
	 *
	 * **No code is staged in the clear** (section 11, item 159): a Students Reports page is staged with its certificate
	 * code cells sealed (`seal_codes()`) and unsealed in memory at the plan step (`unseal_codes()`); a code that cannot
	 * be sealed or unsealed ends the fill incomplete, Students Reports short, nothing written.
	 *
	 * `$state['record']`: `group`, `step` (`codes`, `read`, `links`, `plan`, `apply`, then `done` once the fill is over: the one
	 * key the sync reads), `table`, `offset`, `page` (the next page's number), `started`, `wait_until`, `waits`,
	 * `restarts` (table => times read again), `reads` (table => `rows`, `pages`, `failed`, `ended`), `error` (a refused
	 * read's message), `codes` (the code columns' names), `link_tables` (linked table ID => its first column),
	 * `links` (record ID => name), `lock` (the fill's lock token while held), `cursor` (`apply()`'s)
	 * and `counts` (`written`, `unchanged`, `mentors_written`, `refused`, summed over the apply calls).
	 *
	 * @param string         $group    A key of `GROUPS`.
	 * @param array          $state    The sync's state, by reference.
	 * @param WPCPM_Airtable $airtable The client.
	 * @param float|int      $deadline A `microtime( true )` the slice stops at; 0 for none.
	 * @return bool True while it made progress, is waiting or has finished; false only when another fill holds the
	 *              fill's lock (the fill is then over, its run row skipped or ended).
	 */
	public static function tick( $group, array &$state, WPCPM_Airtable $airtable, $deadline ): bool {
		$group  = (string) $group;
		$record = isset( $state['record'] ) && is_array( $state['record'] ) ? $state['record'] : array();
		$answer = true;

		try {
			if ( ! isset( self::GROUPS[ $group ] ) ) {
				$record['step'] = 'done';
			} elseif ( ! self::record_whole( $record, $group ) ) {
				// A fill not begun, or a state that lacks its keys: the fill starts over (fix round 2), first letting go
				// of the lock the old state holds, so the new fill never waits for its own lock (fix round 3).
				if ( isset( $record['lock'] ) && is_string( $record['lock'] ) && '' !== $record['lock'] ) {
					WPCPM_Lock::release( self::LOCK, $record['lock'] );
				}

				$record = self::fill_start( $group );

				self::clear_stage( $group );
			}

			switch ( $record['step'] ) {
				case 'codes':
					$answer = self::fill_codes( $record, $airtable );

					// The first page in the same slice, once the columns are known.
					if ( 'read' === $record['step'] ) {
						$answer = self::fill_read( $record, $airtable, (float) $deadline );
					}
					break;
				case 'read':
					$answer = self::fill_read( $record, $airtable, (float) $deadline );
					break;
				case 'links':
					$answer = self::fill_links( $record, $airtable );
					break;
				case 'plan':
					$answer = self::fill_plan( $record );
					break;
				case 'apply':
					$answer = self::fill_apply( $record, (float) $deadline );
					break;
				default:
					$record['step'] = 'done';
					break;
			}
		} catch ( Throwable $thrown ) {
			// Never the throwable's message: it could hold a value of a row.
			self::fill_end( $record, $group, array(), array( 'error' => __( 'The fill stopped on a site error.', 'wpcredits-program-manager' ) ) );

			$answer = true;
		}

		$state['record'] = $record;

		return $answer;
	}

	/**
	 * The time a waiting fill resumes, while it is in the future; else 0.
	 *
	 * @param array $state The sync's state.
	 * @return int
	 */
	public static function waiting( array $state ): int {
		$until = isset( $state['record']['wait_until'] ) ? (int) $state['record']['wait_until'] : 0;

		return $until > time() ? $until : 0;
	}

	/**
	 * Wait in this process towards a time (plan task A17b): the command's waits for a refused read, and `wp wpcredits
	 * sync_mentors` waiting with a fill that waits. At most `PAUSE_STEP` seconds in one call (fix round 1), so a caller
	 * holds its lock between two steps and calls again until the time has come. Through `$pause` when it is set (the
	 * suites, so nothing sleeps), else `sleep()`. Nothing when the time is not ahead.
	 *
	 * @param int $until A Unix time.
	 * @return int The seconds paused, 0 when the time has come.
	 */
	public static function pause_until( $until ): int {
		$seconds = min( self::PAUSE_STEP, (int) $until - time() );

		if ( $seconds <= 0 ) {
			return 0;
		}

		if ( is_callable( self::$pause ) ) {
			call_user_func( self::$pause, $seconds );
		} else {
			sleep( $seconds );
		}

		return $seconds;
	}

	/**
	 * Fill both groups to the end in one process, for `wp wpcredits people_fill` (plan task A17b; design 6.1; section 11,
	 * items 129, 134 and 151), or, with `remove`, remove one record from the site's record and fill nothing.
	 *
	 * **The same rules as a sync's tick, everything in memory.** Nothing is staged in an option (a sync's staging has
	 * the same names and may sit between two of its ticks), and `close()` is called without `staged`, so the command
	 * never clears a sync's pages. The fill's lock is taken before the schema read and held to the end: extended after
	 * each page and each step of a wait, before `context()`, before `plan()`, before each apply slice (`$slice` seconds
	 * each, the cursor handed back) and, for `CLOSE_TTL`, right before the `close()` that follows the last slice (fix
	 * round 1: the report reads the whole record), and let go on every ending. Held by another fill at the start: `wpcpm_fill_running`, nothing read or written, no
	 * run row. A lock another process took over on the way ends the run with what it wrote and "A fill was running."
	 *
	 * In order: the schema read once (the certificate code columns of the Students Reports table, checked by
	 * `codes_refused()` against the names the last complete fill read, and the tables the link cells of both groups
	 * point to); every page of the four tables, every row, no formula, its fields named (`read_page()`), the files of
	 * each Students Reports page listed and none fetched; the linked names read once; `context()`, `complete()` over
	 * the four reads before `plan()`, so a table of either group that is short or failed plans and writes nothing of
	 * either group (item 129); `plan()` with the real sealer; `apply()` slice by slice; then one `close()` with both
	 * groups and the counts summed over the slices, and the code columns' names stored after a complete run. A refused
	 * read the syncs would retry is waited on in the process (`pause_until()`), at most five times a run; one that will
	 * not mend ends the run incomplete, and so does one whose delay is past `WAIT_CEILING`. A run starts no earlier than
	 * the second after the newest stored run of both groups (`command_start()`). It runs whatever `people_shadow` says.
	 *
	 * **It never throws** and never answers a `WP_Error` once the fill began: a `Throwable` ends the run through
	 * `close()` with "The fill stopped on a site error.", the lock let go, and the summary is answered all the same.
	 *
	 * **`remove`** (a key), with `yes` and `actor`: without `yes` the record the key names is found and a line says
	 * which kind would be removed (never its key), and nothing is, or "That record is already removed."; with it, an `actor` above 0 must hold
	 * `WPCPM_Roles::CAP_MANAGE` (section 11, item 121), checked before `remove()` is called with that actor.
	 *
	 * No email, no Airtable write, no account made or changed.
	 *
	 * **`compare`** (true): the switch's first step (`run_compare()`), which reads and plans as a fill does, writes
	 * nothing, and answers what it found in place of the summary; `hold`, a callable it asks at each hold of the fill's
	 * lock, lets the caller keep a lock of its own held while it waits.
	 *
	 * @param WPCPM_Airtable|null $airtable The client; null only with `remove`, which reads nothing of Airtable.
	 * @param array               $options  `remove` (a key), `yes` (bool), `actor` (an account ID, 0 for the system);
	 *                                      or `compare` (true) with `hold` (callable(): bool, optional).
	 * @return array|WP_Error The summary: `complete`, `error`, `message`, `lines` (counts only, the lines the command
	 *                        prints), `run` (the run row), `reads` (table => rows read), `persons`, `by_state`,
	 *                        `mentors_by_state`, `written`, `unchanged`, `blocking`, `good_to_know` (a complete run's
	 *                        as the stored report of differences counts them), `files_listed`,
	 *                        `files_stored`, `codes_sealed`, `codes_held`, `seconds`, `stale` (sync => seconds since its
	 *                        last run, past 30 minutes); an incomplete run's `lines` are the rows read and the time
	 *                        taken alone. A removal's `complete`, `error`, `message`, `lines` and, for the preview,
	 *                        `preview` true (its sentence the message, no error). Or the refusal: `wpcpm_fill_site_mode`
	 *                        once the site keeps the record, for a fill and a removal alike; `wpcpm_fill_running`,
	 *                        `wpcpm_fill_no_key`, `wpcpm_fill_unknown`, `wpcpm_fill_removed`, `wpcpm_fill_not_allowed`,
	 *                        or `remove()`'s own.
	 */
	public static function run( ?WPCPM_Airtable $airtable, array $options = array() ) {
		// Once the site keeps the record the command reads nothing and writes nothing, a removal as much as a fill: the
		// mentors sync's command's words (design 8.7). Asked first, before a client, a lock or a key is looked at.
		if ( class_exists( 'WPCPM_Students_Sync' ) && WPCPM_Students_Sync::site_mode() ) {
			return new WP_Error( 'wpcpm_fill_site_mode', WPCPM_Students_Sync::site_read_line() );
		}

		// `remove` given selects the removal whatever its value: an empty key never runs a fill (fix round 1).
		if ( array_key_exists( 'remove', $options ) ) {
			$key = is_string( $options['remove'] ) || is_int( $options['remove'] ) ? (string) $options['remove'] : '';

			if ( '' === $key ) {
				return new WP_Error( 'wpcpm_fill_no_key', __( 'Give the key of the record to remove: --remove=<key>.', 'wpcredits-program-manager' ) );
			}

			return self::run_remove( $key, ! empty( $options['yes'] ), isset( $options['actor'] ) ? $options['actor'] : 0 );
		}

		if ( null === $airtable ) {
			return new WP_Error( 'wpcpm_not_connected', __( 'Airtable is not configured.', 'wpcredits-program-manager' ) );
		}

		if ( ! empty( $options['compare'] ) ) {
			return self::run_compare( $airtable, isset( $options['hold'] ) && is_callable( $options['hold'] ) ? $options['hold'] : null );
		}

		$began = microtime( true );
		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_fill_running', __( 'A fill is running. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );
		}

		$unread = array(
			'rows'   => 0,
			'pages'  => 0,
			'failed' => false,
			'ended'  => false,
		);
		$fill   = array(
			'started'    => self::command_start(),
			'lock'       => $token,
			'lost'       => false,
			'waits'      => 0,
			'wait_until' => 0,
			'reads'      => array_fill_keys( array_keys( self::TABLES ), $unread ),
			'codes'      => array(),
			'counts'     => array(
				'written'         => 0,
				'unchanged'       => 0,
				'mentors_written' => 0,
				'refused'         => array(),
			),
		);
		$plan   = array();
		$row    = array();

		try {
			try {
				$facts = self::command_fill( $fill, $airtable, $plan );
			} catch ( Throwable $thrown ) {
				// Never the throwable's message: it could hold a value of a row.
				unset( $thrown );

				$facts = array( 'error' => __( 'The fill stopped on a site error.', 'wpcredits-program-manager' ) );
			}

			$done = ! empty( $facts['done'] );

			unset( $facts['done'] );

			if ( ! $done ) {
				$plan = array();
			}

			// No `staged`: the command kept its read in memory, and a sync's staging must outlive it.
			$row = self::close(
				$plan,
				array_merge(
					array(
						'started'         => (int) $fill['started'],
						'groups'          => array_keys( self::GROUPS ),
						'short'           => array(),
						'written'         => (int) $fill['counts']['written'],
						'unchanged'       => (int) $fill['counts']['unchanged'],
						'mentors_written' => (int) $fill['counts']['mentors_written'],
						'refused'         => (array) $fill['counts']['refused'],
						'error'           => '',
						'skipped'         => false,
					),
					$facts
				)
			);

			// The code columns a complete fill read are the ones the next fill must find (item 144).
			if ( ! empty( $row['complete'] ) ) {
				self::store( self::OPT_CODE_COLUMNS, array_values( array_map( 'strval', $fill['codes'] ) ) );
			}
		} catch ( Throwable $thrown ) {
			// `close()` never throws; were it to, the command still answers.
			unset( $thrown );

			$plan = array();
			$row  = array(
				'started'   => (int) $fill['started'],
				'finished'  => time(),
				'groups'    => array_keys( self::GROUPS ),
				'complete'  => false,
				'short'     => array(),
				'written'   => (int) $fill['counts']['written'] + (int) $fill['counts']['mentors_written'],
				'unchanged' => (int) $fill['counts']['unchanged'],
				'error'     => __( 'The fill stopped on a site error.', 'wpcredits-program-manager' ),
				'skipped'   => false,
			);
		} finally {
			if ( '' !== (string) $fill['lock'] ) {
				try {
					WPCPM_Lock::release( self::LOCK, (string) $fill['lock'] );
				} catch ( Throwable $thrown ) {
					// The lock runs out on its own.
					unset( $thrown );
				}
			}
		}

		return self::command_summary( $fill, $plan, $row, $began );
	}

	/**
	 * The comparing fill, the switch's first step (design 8.4): one more read of both groups by the command's rules,
	 * planned as a fill plans it, then each planned unit compared with what the record stores, where `apply()` would
	 * write it. It writes nothing at all: no record, no files' list (listing the files writes), no list view, no run
	 * row, no report of differences, no code columns' names. The only row it touches is the fill's own lock, taken
	 * and let go as the command's fill takes it, so no fill and no sync tick reads or writes beside it.
	 *
	 * A unit is `changed` when its planned hash or its files' digest differs from the stored one, or the planned
	 * account from the stored author (the test `apply()` makes before it writes), or when one of its file cells names
	 * an attachment the files' list does not hold yet: a screenshot added in Airtable since the last fill is in no hash
	 * and in no digest (those cover stored files), and the next fill would list it. `new` when no post holds it. A
	 * removed record is neither: the fill does not write it. A unit `apply()` would refuse (two live posts, or a post
	 * another unit owns) is in no count: it is a blocking row of the last fill's report of differences, which the
	 * guard asks about by its own condition, and filling again would not change it. `gone` is the plan's own list.
	 *
	 * A read that ends short or fails, a lock lost, the caller's `hold` answering false, or anything thrown, answers
	 * `complete` false and the rest zero, the lock let go: an incomplete compare must never read as a clean one.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param callable|null  $hold     Asked after each hold of the fill's lock; false ends the compare incomplete.
	 * @return array|WP_Error `complete` (bool), `changed`, `new`, `gone` (counts), `keys` (the first 50 keys of the
	 *                        changed units then the new ones, each in key order), `seconds`; or `wpcpm_fill_running`
	 *                        while another fill holds the lock, with nothing read.
	 */
	private static function run_compare( WPCPM_Airtable $airtable, $hold ) {
		$began = microtime( true );
		$none  = array(
			'complete' => false,
			'changed'  => 0,
			'new'      => 0,
			'gone'     => 0,
			'keys'     => array(),
			'seconds'  => 0,
		);
		$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_fill_running', __( 'A fill is running. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );
		}

		$unread = array(
			'rows'   => 0,
			'pages'  => 0,
			'failed' => false,
			'ended'  => false,
		);
		$fill   = array(
			'lock'       => $token,
			'lost'       => false,
			'waits'      => 0,
			'wait_until' => 0,
			'reads'      => array_fill_keys( array_keys( self::TABLES ), $unread ),
			'codes'      => array(),
			'hold'       => $hold,
		);
		$plan   = array();

		try {
			$facts = self::command_fill( $fill, $airtable, $plan, true );

			if ( empty( $facts['done'] ) ) {
				return $none;
			}

			$answer            = self::compare_plan( $plan );
			$answer['seconds'] = max( 0, (int) round( microtime( true ) - (float) $began ) );

			return $answer;
		} catch ( Throwable $thrown ) {
			// Never the throwable's message: it could hold a value of a row.
			unset( $thrown );

			return $none;
		} finally {
			if ( '' !== (string) $fill['lock'] ) {
				try {
					WPCPM_Lock::release( self::LOCK, (string) $fill['lock'] );
				} catch ( Throwable $thrown ) {
					// The lock runs out on its own.
					unset( $thrown );
				}
			}
		}
	}

	/**
	 * Compare a complete plan with the record, as `apply()` finds each unit's post, and write nothing.
	 *
	 * @param array $plan What `plan()` answered after a complete read.
	 * @return array `complete` true, `changed`, `new`, `gone`, `keys`.
	 */
	private static function compare_plan( array $plan ): array {
		$enrollments = isset( $plan['enrollments'] ) && is_array( $plan['enrollments'] ) ? $plan['enrollments'] : array();
		$mentors     = isset( $plan['mentors'] ) && is_array( $plan['mentors'] ) ? $plan['mentors'] : array();
		$changed     = array();
		$new         = array();

		ksort( $enrollments, SORT_STRING );
		ksort( $mentors, SORT_STRING );

		// The files' list, read and never written: an attachment it does not hold is one no fill has listed yet.
		$listed = class_exists( 'WPCPM_People_Files' ) ? get_option( WPCPM_People_Files::OPT, array() ) : array();
		$listed = is_array( $listed ) ? $listed : array();

		self::$map = self::record_map();

		try {
			$refusals = self::refusals( $enrollments );

			foreach ( $enrollments as $key => $unit ) {
				$key  = (string) $key;
				$unit = (array) $unit;

				if ( isset( $refusals[ $key ] ) ) {
					continue;
				}

				$post_id = self::locate( $key, $unit )['post'];

				if ( 0 === $post_id ) {
					$new[] = $key;
					continue;
				}

				$stored = self::post_facts( $post_id );

				if ( $stored['removed'] ) {
					continue;
				}

				$fields = isset( $unit['fields'] ) && is_array( $unit['fields'] ) ? $unit['fields'] : array();
				$user   = isset( $fields['user_id'] ) && is_numeric( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;
				$open   = isset( $fields['state'] ) && WPCPM_Enrollment_States::is_current( $fields['state'] );
				$cells  = self::file_cells_of( $unit );
				$files  = self::files_for( $cells, $user, $open );
				$hash   = isset( $unit['hash'] ) ? (string) $unit['hash'] : '';
				$unlist = false;

				foreach ( $cells as $entries ) {
					foreach ( $entries as $entry ) {
						$unlist = $unlist || ! isset( $listed[ $entry['id'] ] );
					}
				}

				if ( '' === $stored['key'] || $user !== $stored['author'] || $hash !== $stored['hash'] || self::files_digest( $files ) !== $stored['files'] || $unlist ) {
					$changed[] = $key;
				}
			}

			foreach ( $mentors as $key => $unit ) {
				$key    = (string) $key;
				$fields = isset( $unit['fields'] ) && is_array( $unit['fields'] ) ? $unit['fields'] : array();
				$user   = isset( $fields['user_id'] ) && is_numeric( $fields['user_id'] ) ? max( 0, (int) $fields['user_id'] ) : 0;
				$hash   = isset( $unit['hash'] ) ? (string) $unit['hash'] : '';
				$known  = isset( self::$map['mentors'][ $key ] ) ? self::$map['mentors'][ $key ] : null;

				if ( null === $known ) {
					$new[] = $key;
				} elseif ( ! $known['removed'] && ( $hash !== $known['hash'] || $user !== $known['author'] ) ) {
					$changed[] = $key;
				}
			}
		} finally {
			self::$map = array();
		}

		sort( $changed, SORT_STRING );
		sort( $new, SORT_STRING );

		return array(
			'complete' => true,
			'changed'  => count( $changed ),
			'new'      => count( $new ),
			'gone'     => isset( $plan['gone'] ) && is_array( $plan['gone'] ) ? count( $plan['gone'] ) : 0,
			'keys'     => array_slice( array_merge( $changed, $new ), 0, 50 ),
		);
	}

	/**
	 * The command's fill from the schema read to the last apply slice, in memory (plan task A17b).
	 *
	 * With `$compare` (the switch's comparing fill) the files are not listed during the read, since that listing
	 * writes, and it ends once the plan is made, `done` true, with nothing applied.
	 *
	 * @param array          $fill     The run's progress, by reference: `lock`, `lost`, `waits`, `wait_until`, `reads`,
	 *                                 `codes`, `counts`, and `hold` for a compare.
	 * @param WPCPM_Airtable $airtable The client.
	 * @param array          $plan     The plan, by reference, once planned.
	 * @param bool           $compare  Whether this is the comparing fill.
	 * @return array What `close()` is told beyond the counts (`short`, `error`), or `done` true after the last slice.
	 */
	private static function command_fill( array &$fill, WPCPM_Airtable $airtable, array &$plan, $compare = false ): array {
		$lost = array( 'error' => __( 'A fill was running.', 'wpcredits-program-manager' ) );

		// The schema, once: the code columns and the link targets of both groups.
		while ( true ) {
			$read  = $airtable->cached_schema();
			$found = self::codes_in( $read );

			if ( null !== $found && ! is_wp_error( $read ) ) {
				break;
			}

			if ( ! self::command_wait( $fill, $read ) ) {
				return $fill['lost'] ? $lost : array(
					'short' => array( 'reports' ),
					'error' => __( 'The certificate code columns could not be read from Airtable, so nothing was written.', 'wpcredits-program-manager' ),
				);
			}
		}

		$refused = self::codes_refused( $found );

		if ( '' !== $refused ) {
			return array(
				'short' => array( 'reports' ),
				'error' => $refused,
			);
		}

		$fill['codes'] = $found;
		$link_tables   = array();

		foreach ( array_keys( self::GROUPS ) as $group ) {
			$tables = self::link_tables( $read['schema'], $group );

			if ( null === $tables ) {
				return array( 'error' => self::links_lost() );
			}

			$link_tables += $tables;
		}

		// Every page of the four tables, in `TABLES` order.
		$rows = array_fill_keys( array_keys( self::TABLES ), array() );

		foreach ( array_keys( self::TABLES ) as $table ) {
			$offset   = '';
			$restarts = 0;

			while ( true ) {
				$page = self::read_page( $airtable, $table, $offset, $fill['codes'] );

				if ( is_wp_error( $page ) ) {
					// The offset ran out: the table is read again from its first page.
					if ( '' !== $offset && self::offset_gone( $page ) && $restarts < self::RESTARTS ) {
						++$restarts;
						$rows[ $table ]          = array();
						$fill['reads'][ $table ] = array(
							'rows'   => 0,
							'pages'  => 0,
							'failed' => false,
							'ended'  => false,
						);
						$offset                  = '';
						continue;
					}

					if ( self::command_wait( $fill, $page ) ) {
						continue;
					}

					if ( $fill['lost'] ) {
						return $lost;
					}

					$fill['reads'][ $table ]['failed'] = true;

					return self::command_short( $fill, $page->get_error_message() );
				}

				// The files are listed; the syncs' ticks and the import's --files fetch them. A compare lists none. A page the
				// file list's lock refused is said, and the run ends short: its files would be lost to this run.
				if ( ! $compare && 'reports' === $table && class_exists( 'WPCPM_People_Files' ) && false === WPCPM_People_Files::list_page( $page['rows'] ) ) {
					$fill['reads'][ $table ]['failed'] = true;

					return self::command_short( $fill, __( 'The list of stored files is busy. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );
				}

				foreach ( $page['rows'] as $id => $record ) {
					$rows[ $table ][ $id ] = $record;
				}

				$fill['reads'][ $table ]['rows']  += count( $page['rows'] );
				$fill['reads'][ $table ]['pages'] += 1;

				if ( ! self::command_hold( $fill ) ) {
					return $lost;
				}

				if ( '' === $page['offset'] ) {
					$fill['reads'][ $table ]['ended'] = true;
					break;
				}

				if ( $fill['reads'][ $table ]['pages'] >= self::MAX_PAGES ) {
					$fill['reads'][ $table ]['failed'] = true;

					return self::command_short( $fill, '' );
				}

				$offset = $page['offset'];
			}
		}

		// The linked names, once.
		while ( true ) {
			$names = self::link_names( $airtable, $link_tables );

			if ( ! is_wp_error( $names ) ) {
				break;
			}

			if ( ! self::command_wait( $fill, $names ) ) {
				return $fill['lost'] ? $lost : array( 'error' => self::links_lost() );
			}
		}

		// Before context().
		if ( ! self::command_hold( $fill ) ) {
			return $lost;
		}

		$context          = self::context( $rows );
		$context['links'] = $names;
		$whole            = self::complete( $fill['reads'], $context );

		// Item 129: a short or failed table of either group plans and writes nothing of either group.
		if ( is_wp_error( $whole ) ) {
			$data = $whole->get_error_data();

			return array(
				'short' => is_array( $data ) && isset( $data['short'] ) ? (array) $data['short'] : array(),
				'error' => $whole->get_error_message(),
			);
		}

		$context['complete'] = true;

		// Before plan().
		if ( ! self::command_hold( $fill ) ) {
			return $lost;
		}

		$plan = self::plan( $rows, $context, array( 'WPCPM_Secret', 'seal_for_option' ) );

		// A compare stops at the plan: it is compared with the record where the fill would apply it.
		if ( $compare ) {
			return array( 'done' => true );
		}

		$cursor = array();

		while ( true ) {
			if ( ! self::command_hold( $fill ) ) {
				return $lost;
			}

			$cursor['lock'] = (string) $fill['lock'];
			$done           = self::apply( $plan, microtime( true ) + (float) self::$slice, $cursor );
			$refusals       = isset( $done['refused'] ) && is_array( $done['refused'] ) ? $done['refused'] : array();
			$gone           = isset( $refusals[ self::LOCK ] );

			unset( $refusals[ self::LOCK ] );

			foreach ( array( 'written', 'unchanged', 'mentors_written' ) as $count ) {
				$fill['counts'][ $count ] += isset( $done[ $count ] ) ? (int) $done[ $count ] : 0;
			}

			$fill['counts']['refused'] = array_merge( $fill['counts']['refused'], $refusals );
			$cursor                    = isset( $done['cursor'] ) && is_array( $done['cursor'] ) ? $done['cursor'] : $cursor;

			unset( $cursor['lock'] );

			if ( ! empty( $done['done'] ) ) {
				// The lock held through the close for `CLOSE_TTL` (fix round 1): the report reads the whole record.
				return self::command_hold( $fill, self::CLOSE_TTL ) ? array( 'done' => true ) : $lost;
			}

			if ( $gone ) {
				$fill['lock'] = '';

				return $lost;
			}
		}
	}

	/**
	 * Wait out a refused read the syncs would retry, in this process, as one of the run's five waits (`wait_for()`),
	 * then hold the lock again. False when the read will not mend, or the lock was lost while waiting (`lost`).
	 *
	 * @param array $fill The run's progress, by reference.
	 * @param mixed $why  The refusal, or what the read answered.
	 * @return bool True when the read is to be made again.
	 */
	private static function command_wait( array &$fill, $why ): bool {
		if ( ! self::wait_for( $fill, $why ) ) {
			return false;
		}

		// In steps of `PAUSE_STEP` at most, the lock held after each (fix round 1).
		$left = (int) $fill['wait_until'] - time();

		while ( $left > 0 ) {
			$step = self::pause_until( time() + $left );

			if ( $step <= 0 ) {
				break;
			}

			$left -= $step;

			if ( ! self::command_hold( $fill ) ) {
				return false;
			}
		}

		$fill['wait_until'] = 0;

		return true;
	}

	/**
	 * When a run of the command starts: now, and never in the second of the newest stored run of both groups or before
	 * it, so two runs never share one run row (`run_of()` keys a run by its start and its groups; fix round 1).
	 *
	 * @return int
	 */
	private static function command_start(): int {
		$start = time();

		foreach ( self::runs() as $run ) {
			if ( array_keys( self::GROUPS ) === $run['groups'] && $run['started'] >= $start ) {
				$start = $run['started'] + 1;
			}
		}

		return $start;
	}

	/**
	 * Hold the fill's lock one more `LOCK_TTL` (or the time given); false, `lost` set and the token dropped, when
	 * another holds it now. A compare's `hold` is asked after each such hold, so its caller (the switch) keeps its own
	 * lock through a long read; false from it ends the run as a lost lock does, the fill's lock still this run's to
	 * let go.
	 *
	 * @param array $fill The run's progress, by reference.
	 * @param int   $ttl  How long, in seconds.
	 * @return bool
	 *
	 * @phpstan-impure
	 */
	private static function command_hold( array &$fill, $ttl = self::LOCK_TTL ): bool {
		$next = (string) WPCPM_Lock::extend( self::LOCK, (string) $fill['lock'], (int) $ttl );

		if ( '' === $next ) {
			$fill['lock'] = '';
			$fill['lost'] = true;

			return false;
		}

		$fill['lock'] = $next;

		if ( isset( $fill['hold'] ) && is_callable( $fill['hold'] ) && ! call_user_func( $fill['hold'] ) ) {
			$fill['lost'] = true;

			return false;
		}

		return true;
	}

	/**
	 * The facts of a read that failed: the tables short as `complete()` judges the four reads alone (the failed one and
	 * every one not yet read), and the read's own error, else `complete()`'s sentence.
	 *
	 * @param array  $fill  The run's progress.
	 * @param string $error The read's error, or ''.
	 * @return array `short`, `error`.
	 */
	private static function command_short( array $fill, $error ): array {
		$whole = self::complete( $fill['reads'], array() );
		$data  = is_wp_error( $whole ) ? $whole->get_error_data() : array();

		return array(
			'short' => is_array( $data ) && isset( $data['short'] ) ? (array) $data['short'] : array(),
			'error' => '' !== (string) $error ? (string) $error : ( is_wp_error( $whole ) ? $whole->get_error_message() : '' ),
		);
	}

	/**
	 * What `run()` answers once a fill began, counts only: never a name, an address, an answer, a file's name or a
	 * record ID. A run that did not complete reports no plan's counts: nothing of it was written.
	 *
	 * @param array $fill  The run's progress.
	 * @param array $plan  The plan the run wrote, or array().
	 * @param array $row   The run row.
	 * @param float $began When the run began, a `microtime( true )`.
	 * @return array
	 */
	private static function command_summary( array $fill, array $plan, array $row, $began ): array {
		$counts   = isset( $plan['counts'] ) && is_array( $plan['counts'] ) ? $plan['counts'] : array();
		$names    = array(
			'students' => __( 'Students', 'wpcredits-program-manager' ),
			'reports'  => __( 'Students Reports', 'wpcredits-program-manager' ),
			'feedback' => __( 'Feedback', 'wpcredits-program-manager' ),
			'mentors'  => __( 'Mentors', 'wpcredits-program-manager' ),
		);
		$reads    = array();
		$blocking = 0;
		$good     = 0;
		$sealed   = 0;
		$listed   = 0;
		$stored   = 0;
		$stale    = array();

		foreach ( array_keys( self::TABLES ) as $table ) {
			$reads[ $table ] = isset( $fill['reads'][ $table ]['rows'] ) ? (int) $fill['reads'][ $table ]['rows'] : 0;
		}

		foreach ( isset( $plan['problems'] ) && is_array( $plan['problems'] ) ? $plan['problems'] : array() as $problem ) {
			if ( ! empty( $problem['blocks'] ) ) {
				++$blocking;
			} else {
				++$good;
			}
		}

		// The refusals of the apply are blocking rows of the report (`report_plan()`), the lock's aside.
		if ( array() !== $plan ) {
			$refused = (array) $fill['counts']['refused'];

			unset( $refused[ self::LOCK ] );

			$blocking += count( $refused );
		}

		// Rehearsal 1, finding 5: a complete run gives the rows as the report of differences `close()` stored counts
		// them, the plan's problems and the apply's refusals with what the comparison found, which is the number the
		// switch's condition 6 refuses on and `wp wpcredits people_parity --counts` prints.
		if ( ! empty( $row['complete'] ) && class_exists( 'WPCPM_People_Parity' ) ) {
			$report   = WPCPM_People_Parity::read();
			$blocking = count( WPCPM_People_Parity::blocking( $report ) );
			$good     = count( WPCPM_People_Parity::good_to_know( $report ) );
		}

		foreach ( isset( $plan['enrollments'] ) && is_array( $plan['enrollments'] ) ? $plan['enrollments'] : array() as $unit ) {
			if ( isset( $unit['fields']['graduation']['code'] ) && is_string( $unit['fields']['graduation']['code'] ) && '' !== $unit['fields']['graduation']['code'] ) {
				++$sealed;
			}
		}

		if ( class_exists( 'WPCPM_People_Files' ) ) {
			foreach ( WPCPM_People_Files::progress() as $column ) {
				$listed += isset( $column['listed'] ) ? (int) $column['listed'] : 0;
				$stored += isset( $column['stored'] ) ? (int) $column['stored'] : 0;
			}
		}

		// Item 134: the report compares the record with what the syncs last wrote.
		$syncs = array(
			'students' => array(
				'WPCPM_Students_Sync',
				/* translators: %s: how long ago, such as "45 mins". */
				__( 'The students sync last finished %s ago: a change made since then shows as a difference.', 'wpcredits-program-manager' ),
				__( 'The students sync has not finished a run on this site.', 'wpcredits-program-manager' ),
			),
			'mentors'  => array(
				'WPCPM_Mentors_Sync',
				/* translators: %s: how long ago, such as "45 mins". */
				__( 'The mentors sync last finished %s ago: a change made since then shows as a difference.', 'wpcredits-program-manager' ),
				__( 'The mentors sync has not finished a run on this site.', 'wpcredits-program-manager' ),
			),
		);
		$late  = array();

		foreach ( $syncs as $sync => $about ) {
			$last = class_exists( $about[0] ) ? (int) get_option( constant( $about[0] . '::OPT_LAST' ), 0 ) : 0;

			// Fix round 1: a sync with no finished run on record has a line of its own.
			if ( $last <= 0 ) {
				$late[] = $about[2];
			} elseif ( time() - $last > 30 * MINUTE_IN_SECONDS ) {
				$stale[ $sync ] = time() - $last;
				$late[]         = sprintf( $about[1], human_time_diff( $last, time() ) );
			}
		}

		$by_state = isset( $counts['by_state'] ) && is_array( $counts['by_state'] ) ? array_map( 'intval', $counts['by_state'] ) : array();
		$mentors  = isset( $counts['mentors_by_state'] ) && is_array( $counts['mentors_by_state'] ) ? array_map( 'intval', $counts['mentors_by_state'] ) : array();

		ksort( $by_state, SORT_STRING );
		ksort( $mentors, SORT_STRING );

		$listing = static function ( array $states ) {
			$out = array();

			foreach ( $states as $state => $n ) {
				$out[] = $state . ' ' . $n;
			}

			return array() === $out ? __( 'none', 'wpcredits-program-manager' ) : implode( ', ', $out );
		};

		$summary = array(
			'complete'         => ! empty( $row['complete'] ),
			'error'            => isset( $row['error'] ) ? (string) $row['error'] : '',
			'message'          => '',
			'lines'            => array(),
			'run'              => $row,
			'reads'            => $reads,
			'persons'          => isset( $counts['persons'] ) ? (int) $counts['persons'] : 0,
			'by_state'         => $by_state,
			'mentors_by_state' => $mentors,
			'written'          => (int) $fill['counts']['written'] + (int) $fill['counts']['mentors_written'],
			'unchanged'        => (int) $fill['counts']['unchanged'],
			'blocking'         => $blocking,
			'good_to_know'     => $good,
			'files_listed'     => $listed,
			'files_stored'     => $stored,
			'codes_sealed'     => $sealed,
			'codes_held'       => isset( $counts['codes_held'] ) ? (int) $counts['codes_held'] : 0,
			'seconds'          => max( 0, (int) round( microtime( true ) - (float) $began ) ),
			'stale'            => $stale,
		);

		if ( $summary['complete'] ) {
			$summary['message'] = __( 'The fill of the site\'s record of students and mentors is complete.', 'wpcredits-program-manager' );
		} elseif ( '' === $summary['error'] ) {
			$summary['error'] = __( 'The fill did not complete.', 'wpcredits-program-manager' );
		}

		foreach ( $names as $table => $name ) {
			/* translators: 1: an Airtable table's name, 2: how many of its rows were read. */
			$summary['lines'][] = sprintf( __( 'Rows read from %1$s: %2$d', 'wpcredits-program-manager' ), $name, $reads[ $table ] );
		}

		// Fix round 1: a run that did not complete wrote no plan, so it prints none of the plan's lines (a zero of
		// blocking rows would read as a clear move), only the rows read and the time taken, then its error.
		if ( ! $summary['complete'] ) {
			/* translators: %d: how many seconds the fill took. */
			$summary['lines'][] = sprintf( _n( 'Time taken: %d second', 'Time taken: %d seconds', $summary['seconds'], 'wpcredits-program-manager' ), $summary['seconds'] );

			return $summary;
		}

		/* translators: %d: how many persons the fill planned. */
		$summary['lines'][] = sprintf( __( 'Persons: %d', 'wpcredits-program-manager' ), $summary['persons'] );
		/* translators: %s: each state and how many enrollments are in it, joined by commas. */
		$summary['lines'][] = sprintf( __( 'Enrollments by state: %s', 'wpcredits-program-manager' ), $listing( $by_state ) );
		/* translators: %s: each state and how many mentor records are in it, joined by commas. */
		$summary['lines'][] = sprintf( __( 'Mentor records by state: %s', 'wpcredits-program-manager' ), $listing( $mentors ) );
		/* translators: 1: how many records were written, 2: how many were unchanged. */
		$summary['lines'][] = sprintf( __( 'Written: %1$d, unchanged: %2$d', 'wpcredits-program-manager' ), $summary['written'], $summary['unchanged'] );
		/* translators: 1: how many rows block the move, 2: how many rows are good to know. */
		$summary['lines'][] = sprintf( __( 'Rows that block the move: %1$d, good to know: %2$d', 'wpcredits-program-manager' ), $blocking, $good );
		/* translators: 1: how many files are listed, 2: how many of them are stored. */
		$summary['lines'][] = sprintf( __( 'Files listed: %1$d, stored: %2$d', 'wpcredits-program-manager' ), $listed, $stored );
		/* translators: 1: how many certificate codes were sealed, 2: how many were held. */
		$summary['lines'][] = sprintf( __( 'Certificate codes sealed: %1$d, held: %2$d', 'wpcredits-program-manager' ), $sealed, $summary['codes_held'] );
		/* translators: %d: how many seconds the fill took. */
		$summary['lines'][] = sprintf( _n( 'Time taken: %d second', 'Time taken: %d seconds', $summary['seconds'], 'wpcredits-program-manager' ), $summary['seconds'] );

		foreach ( $late as $line ) {
			$summary['lines'][] = $line;
		}

		return $summary;
	}

	/**
	 * The command's `--remove` (plan task A17b; section 11, item 121): the record the key names found as `remove()`
	 * finds it; a record already removed is refused, nothing written; without `yes` a preview (`preview` true, its
	 * sentence the message) saying which kind would be removed; with it, an actor above 0 must hold
	 * `WPCPM_Roles::CAP_MANAGE`, checked before `remove()`. No line holds a key, a name or an address.
	 *
	 * @param string $key   The key.
	 * @param bool   $yes   Whether to remove.
	 * @param mixed  $actor The account WP-CLI runs as, 0 for none.
	 * @return array|WP_Error `complete`, `error`, `message`, `lines`; or the refusal.
	 */
	private static function run_remove( $key, $yes, $actor ) {
		$found = self::removable( $key );

		if ( array() === $found ) {
			return new WP_Error( 'wpcpm_fill_unknown', __( 'Nothing on the site has that key.', 'wpcredits-program-manager' ) );
		}

		// Fix round 1: nothing is written for a record already removed, and no history row.
		if ( $found['removed'] ) {
			return new WP_Error( 'wpcpm_fill_removed', __( 'That record is already removed.', 'wpcredits-program-manager' ) );
		}

		$mentor = 'mentor' === $found['kind'];

		// A preview did what was asked: `preview` true, its sentence the message, no error (fix round 1), and no line
		// holds the key.
		if ( ! $yes ) {
			return array(
				'complete' => false,
				'preview'  => true,
				'error'    => '',
				'message'  => __( 'Nothing was removed. Run the command again with --yes to remove it.', 'wpcredits-program-manager' ),
				'lines'    => array( $mentor ? __( 'A mentor record would be removed.', 'wpcredits-program-manager' ) : __( 'An enrollment would be removed.', 'wpcredits-program-manager' ) ),
			);
		}

		$id = self::actor_id( $actor );

		if ( null === $id ) {
			return new WP_Error( 'wpcpm_move_ground', __( 'That change is not yours to make.', 'wpcredits-program-manager' ) );
		}

		if ( $id > 0 && ! user_can( $id, WPCPM_Roles::CAP_MANAGE ) ) {
			return new WP_Error( 'wpcpm_fill_not_allowed', __( 'That account may not remove a record.', 'wpcredits-program-manager' ) );
		}

		$done = self::remove( $key, $id );

		if ( is_wp_error( $done ) ) {
			return $done;
		}

		return array(
			'complete' => true,
			'error'    => '',
			'message'  => __( 'Removed from the site\'s record.', 'wpcredits-program-manager' ),
			'lines'    => array( $mentor ? __( 'The mentor record was removed.', 'wpcredits-program-manager' ) : __( 'The enrollment was removed.', 'wpcredits-program-manager' ) ),
		);
	}

	/**
	 * The record a key names, as `remove()` finds it (an enrollment first, removed ones included, then a mentor record):
	 * its kind, its own key and whether it is removed; array() for none.
	 *
	 * @param string $key The key.
	 * @return array `kind` (`enrollment` or `mentor`), `key` and `removed`, or array().
	 */
	private static function removable( $key ): array {
		$enrollment = WPCPM_People_Keys::is_enrollment_key( $key ) ? WPCPM_Enrollments::find_by_key( $key, true ) : 0;
		$record     = 0 !== $enrollment ? WPCPM_Enrollments::get( $enrollment ) : null;

		if ( is_array( $record ) ) {
			return array(
				'kind'    => 'enrollment',
				'key'     => (string) $record['key'],
				'removed' => ! empty( $record['removed'] ),
			);
		}

		$mentor = WPCPM_People_Keys::is_mentor_key( $key ) ? WPCPM_Mentor_Records::find_by_key( $key, true ) : 0;
		$record = 0 !== $mentor ? WPCPM_Mentor_Records::get( $mentor ) : null;

		return is_array( $record ) ? array(
			'kind'    => 'mentor',
			'key'     => (string) $record['key'],
			'removed' => ! empty( $record['removed'] ),
		) : array();
	}

	/**
	 * A fill's progress as it starts: the first table of the group, its first page, every table of the group unread.
	 *
	 * @param string $group A key of `GROUPS`.
	 * @return array
	 */
	private static function fill_start( $group ): array {
		$unread = array(
			'rows'   => 0,
			'pages'  => 0,
			'failed' => false,
			'ended'  => false,
		);

		return array(
			'group'       => $group,
			'step'        => 'codes',
			'table'       => self::GROUPS[ $group ][0],
			'offset'      => '',
			'page'        => 0,
			'started'     => time(),
			'wait_until'  => 0,
			'waits'       => 0,
			'restarts'    => array(),
			'reads'       => array_fill_keys( self::GROUPS[ $group ], $unread ),
			'error'       => '',
			'codes'       => array(),
			'link_tables' => array(),
			'links'       => array(),
			'lock'        => '',
			'lock_waits'  => 0,
			'stuck'       => 0,
			'cursor'      => array(),
			'counts'      => array(
				'written'         => 0,
				'unchanged'       => 0,
				'mentors_written' => 0,
				'refused'         => array(),
			),
		);
	}

	/**
	 * Whether a fill's progress holds every key a step reads, each of its type (fix round 2 of plan task A16b); a fill
	 * that is over (`done`) is whole as it is. A state that is not starts the fill over, never a PHP warning.
	 *
	 * @param array  $record The fill's progress.
	 * @param string $group  The group the sync fills.
	 * @return bool
	 */
	private static function record_whole( array $record, $group ): bool {
		if ( isset( $record['step'] ) && 'done' === $record['step'] ) {
			return true;
		}

		$types = array(
			'group'      => 'is_string',
			'step'       => 'is_string',
			'table'      => 'is_string',
			'offset'     => 'is_string',
			'page'       => 'is_int',
			'started'    => 'is_int',
			'wait_until' => 'is_int',
			'waits'      => 'is_int',
			'restarts'   => 'is_array',
			'reads'      => 'is_array',
			'error'      => 'is_string',
			'codes'      => 'is_array',
			'links'      => 'is_array',
			'lock'       => 'is_string',
			'lock_waits' => 'is_int',
			'stuck'      => 'is_int',
			'cursor'     => 'is_array',
			'counts'     => 'is_array',
		);

		foreach ( $types as $key => $is ) {
			if ( ! isset( $record[ $key ] ) || ! $is( $record[ $key ] ) ) {
				return false;
			}
		}

		if ( $group !== $record['group'] || ! in_array( $record['step'], array( 'codes', 'read', 'links', 'plan', 'apply' ), true ) || ! in_array( $record['table'], self::GROUPS[ $group ], true ) ) {
			return false;
		}

		if ( ! array_key_exists( 'link_tables', $record ) || ( null !== $record['link_tables'] && ! is_array( $record['link_tables'] ) ) ) {
			return false;
		}

		foreach ( self::GROUPS[ $group ] as $table ) {
			if ( ! isset( $record['reads'][ $table ]['rows'], $record['reads'][ $table ]['pages'], $record['reads'][ $table ]['failed'], $record['reads'][ $table ]['ended'] ) ) {
				return false;
			}
		}

		foreach ( array( 'written', 'unchanged', 'mentors_written' ) as $count ) {
			if ( ! isset( $record['counts'][ $count ] ) || ! is_int( $record['counts'][ $count ] ) ) {
				return false;
			}
		}

		return isset( $record['counts']['refused'] ) && is_array( $record['counts']['refused'] );
	}

	/**
	 * End a fill whose read failed, from the read step (fix round 2 of plan task A16b): incomplete, the tables short
	 * as `complete()` judges the reads alone, the read's own error kept; no lock taken and no `context()` read.
	 *
	 * @param array $record The fill's progress, by reference.
	 */
	private static function fill_short( array &$record ): void {
		$whole = self::complete( $record['reads'], array() );
		$data  = is_wp_error( $whole ) ? $whole->get_error_data() : array();
		$short = is_array( $data ) && isset( $data['short'] ) ? (array) $data['short'] : array( (string) $record['table'] );
		$error = '' !== (string) $record['error'] ? (string) $record['error'] : ( is_wp_error( $whole ) ? $whole->get_error_message() : '' );

		self::fill_end(
			$record,
			(string) $record['group'],
			array(),
			array(
				'short' => $short,
				'error' => $error,
			)
		);
	}

	/**
	 * Wait once for the fill's lock that another holds (fix round 2 of plan task A16b): until just after the lock runs
	 * out, as one of the fill's five waits. So a fill whose own lost slice still holds the lock costs one lock's time.
	 *
	 * @param array $record The fill's progress, by reference.
	 * @return bool True when the fill waits; false when it waited once already, or has no wait left.
	 */
	private static function wait_for_lock( array &$record ): bool {
		if ( (int) $record['lock_waits'] >= 1 || (int) $record['waits'] >= self::WAITS ) {
			return false;
		}

		++$record['waits'];
		++$record['lock_waits'];
		// Never longer than the lock's ordinary time (fix round 2 of plan task A17b, the product owner's ruling of item 154):
		// a live fill lets go of a lock taken for `CLOSE_TTL` (its plan step, its close) as it ends, well before that
		// time. A tick that died after its plan step holds it for up to that time (an extend never shortens a lock):
		// this fill then waits its one wait, finds the lock held and is skipped, and its group is filled at its next run.
		$record['wait_until'] = min( time() + self::LOCK_TTL + 1, max( time() + 1, (int) WPCPM_Lock::until( self::LOCK ) + 1 ) );

		return true;
	}

	/**
	 * The codes step, at the fill's start (fix round 1 of plan task A16b): one schema read for the whole fill, its
	 * Students Reports code columns and the group's link targets kept in the state. A read that answers a `WP_Error`,
	 * or a schema without the report table, is a refused read: waited on while `retry_delay()` is above 0, among the
	 * five waits, else the fill ends incomplete before any page is read, Students Reports short. A group that reads
	 * neither asks nothing.
	 *
	 * @param array          $record   The fill's progress, by reference.
	 * @param WPCPM_Airtable $airtable The client.
	 * @return bool True.
	 */
	private static function fill_codes( array &$record, WPCPM_Airtable $airtable ): bool {
		$group = (string) $record['group'];
		$codes = in_array( 'reports', self::GROUPS[ $group ], true );

		if ( ! $codes && empty( self::LINKS[ $group ] ) ) {
			$record['step'] = 'read';

			return true;
		}

		if ( ! self::waited( $record ) ) {
			return true;
		}

		$read  = $airtable->cached_schema();
		$found = $codes ? self::codes_in( $read ) : array();

		if ( null === $found || is_wp_error( $read ) ) {
			if ( ! self::wait_for( $record, $read ) ) {
				self::fill_end(
					$record,
					$group,
					array(),
					$codes ? array(
						'short' => array( 'reports' ),
						'error' => __( 'The certificate code columns could not be read from Airtable, so nothing was written.', 'wpcredits-program-manager' ),
					) : array( 'error' => self::links_lost() )
				);
			}

			return true;
		}

		// Fix round 3: no code column at all, or one the last complete fill read and that is gone now, stops the fill
		// before any page; a new one goes on.
		if ( $codes ) {
			$refused = self::codes_refused( $found );

			if ( '' !== $refused ) {
				self::fill_end(
					$record,
					$group,
					array(),
					array(
						'short' => array( 'reports' ),
						'error' => $refused,
					)
				);

				return true;
			}
		}

		$record['codes']       = $found;
		$record['link_tables'] = self::link_tables( $read['schema'], $group );

		// A link column whose table the schema does not give: its names cannot be read, so the fill ends here, before
		// any page (fix round 3).
		if ( null === $record['link_tables'] ) {
			self::fill_end( $record, $group, array(), array( 'error' => self::links_lost() ) );

			return true;
		}

		$record['step'] = 'read';

		return true;
	}

	/**
	 * Why the certificate code columns a schema read found stop a fill (fix round 3 of plan task A16b), shared by a
	 * sync's codes step and the command: none found at all, or a name the last complete fill read and kept in
	 * `OPT_CODE_COLUMNS` missing now (a column renamed or removed in Airtable). A new column goes on.
	 *
	 * @param string[] $found The code columns the schema gives.
	 * @return string The fill's error, or '' when the fill goes on.
	 */
	private static function codes_refused( array $found ): string {
		$known   = get_option( self::OPT_CODE_COLUMNS, array() );
		$missing = array_values( array_diff( array_map( 'strval', is_array( $known ) ? $known : array() ), $found ) );

		if ( array() === $found ) {
			return __( 'The certificate code columns could not be read from Airtable, so nothing was written.', 'wpcredits-program-manager' );
		}

		if ( array() !== $missing ) {
			return sprintf(
				/* translators: %s: the certificate code columns no longer found, joined by commas. */
				__( 'A certificate code column read before is no longer in Airtable (%s), so nothing was written.', 'wpcredits-program-manager' ),
				implode( ', ', $missing )
			);
		}

		return '';
	}

	/**
	 * The links step: the names of the rows the group's link cells point to, from the tables the codes step found. A
	 * read that fails waits as a refused read does, and if it will not mend the fill ends incomplete, nothing written,
	 * no table short.
	 *
	 * @param array          $record   The fill's progress, by reference.
	 * @param WPCPM_Airtable $airtable The client.
	 * @return bool True.
	 */
	private static function fill_links( array &$record, WPCPM_Airtable $airtable ): bool {
		if ( ! self::waited( $record ) ) {
			return true;
		}

		$names = self::link_names( $airtable, $record['link_tables'] );

		if ( is_wp_error( $names ) ) {
			if ( ! self::wait_for( $record, $names ) ) {
				self::fill_end( $record, (string) $record['group'], array(), array( 'error' => self::links_lost() ) );
			}

			return true;
		}

		$record['links'] = $names;
		$record['step']  = 'plan';

		return true;
	}

	/**
	 * Whether a fill's wait is over; the wait is cleared once it is.
	 *
	 * @param array $record The fill's progress, by reference.
	 * @return bool
	 */
	private static function waited( array &$record ): bool {
		if ( (int) $record['wait_until'] > time() ) {
			return false;
		}

		$record['wait_until'] = 0;

		return true;
	}

	/**
	 * Wait out a refused read when the sync would retry it (`WPCPM_Students_Sync::retry_delay()` above 0), at most
	 * `WAITS` times in one fill; a schema without the table the fill needs, or a refusal of the fill's own, never mends.
	 *
	 * @param array $record The fill's progress, by reference.
	 * @param mixed $why    The refusal, or what the read answered.
	 * @return bool True when the fill waits.
	 */
	private static function wait_for( array &$record, $why ): bool {
		$delay = $why instanceof WP_Error && 'wpcpm_fill_links' !== $why->get_error_code() ? (int) WPCPM_Students_Sync::retry_delay( $why ) : 0;

		// A delay past the ceiling is a read that will not mend (fix round 1 of plan task A17b).
		if ( $delay > 0 && $delay <= self::WAIT_CEILING && (int) $record['waits'] < self::WAITS ) {
			++$record['waits'];
			$record['wait_until'] = time() + $delay;

			return true;
		}

		return false;
	}

	/**
	 * The read step: one page of the current table.
	 *
	 * @param array          $record   The fill's progress, by reference.
	 * @param WPCPM_Airtable $airtable The client.
	 * @param float          $deadline The slice's deadline; 0 for none.
	 * @return bool True.
	 */
	private static function fill_read( array &$record, WPCPM_Airtable $airtable, $deadline ): bool {
		if ( (int) $record['wait_until'] > time() ) {
			return true;
		}

		$record['wait_until'] = 0;

		$table = (string) $record['table'];
		$page  = self::read_page( $airtable, $table, (string) $record['offset'], isset( $record['codes'] ) && is_array( $record['codes'] ) ? $record['codes'] : array() );

		if ( is_wp_error( $page ) ) {
			$restarts = isset( $record['restarts'][ $table ] ) ? (int) $record['restarts'][ $table ] : 0;

			// The offset ran out between two ticks: the table is read again from its first page, its pages replaced.
			if ( '' !== (string) $record['offset'] && self::offset_gone( $page ) && $restarts < self::RESTARTS ) {
				$record['restarts'][ $table ] = $restarts + 1;
				$record['reads'][ $table ]    = array(
					'rows'   => 0,
					'pages'  => 0,
					'failed' => false,
					'ended'  => false,
				);
				$record['offset']             = '';
				$record['page']               = 0;

				self::clear_pages( $table );

				return true;
			}

			if ( self::wait_for( $record, $page ) ) {
				return true;
			}

			$record['reads'][ $table ]['failed'] = true;
			$record['error']                     = $page->get_error_message();

			self::fill_short( $record );

			return true;
		}

		// Section 11, item 159: a Students Reports page is staged with its certificate codes sealed, never as Airtable
		// sent them. A code that cannot be sealed ends the fill here, nothing staged in the clear and nothing written.
		$staged = 'reports' === $table ? self::seal_codes( $page['rows'] ) : $page['rows'];

		if ( null === $staged ) {
			self::fill_end(
				$record,
				(string) $record['group'],
				array(),
				array(
					'short' => array( 'reports' ),
					'error' => self::codes_unsealed(),
				)
			);

			return true;
		}

		// Item 41: the files of a Students Reports page are listed first. A page the file list's lock refused (answered
		// false) is not counted, staged or passed: the offset stays and the next tick reads that page again.
		if ( 'reports' === $table && class_exists( 'WPCPM_People_Files' ) && false === WPCPM_People_Files::list_page( $page['rows'] ) ) {
			return true;
		}

		// The wave's review: each attachment item is staged as its ID, file name, size and type alone, never its link or
		// its thumbnails'. The files list is handed the page as Airtable sent it.
		self::stage( $table, (int) $record['page'], self::attachments_cut( $staged ) );

		$record['reads'][ $table ]['rows']  += count( $page['rows'] );
		$record['reads'][ $table ]['pages'] += 1;

		// The listed files are fetched while the tick has three seconds left, the margin one file's save may take past the
		// deadline. The fill does not wait for them.
		if ( 'reports' === $table && class_exists( 'WPCPM_People_Files' ) ) {
			WPCPM_People_Files::fetch_listed( $deadline > 0 ? $deadline - self::FILES_MARGIN : 0 );
		}

		if ( '' !== $page['offset'] ) {
			// A read that still gives an offset after `MAX_PAGES` pages goes nowhere: that table is short.
			if ( $record['reads'][ $table ]['pages'] >= self::MAX_PAGES ) {
				$record['reads'][ $table ]['failed'] = true;

				self::fill_short( $record );

				return true;
			}

			$record['offset'] = $page['offset'];
			++$record['page'];

			return true;
		}

		$record['reads'][ $table ]['ended'] = true;

		$tables = self::GROUPS[ (string) $record['group'] ];
		$next   = array_search( $table, $tables, true );
		$next   = false === $next ? count( $tables ) : (int) $next + 1;

		$record['offset'] = '';
		$record['page']   = 0;

		if ( isset( $tables[ $next ] ) ) {
			$record['table'] = $tables[ $next ];
		} else {
			$record['step'] = 'links';
		}

		return true;
	}

	/**
	 * The plan step: under the fill's lock, taken for `CLOSE_TTL`, the staged pages judged, planned and the plan
	 * staged. Right before the staging the lock is extended for `LOCK_TTL`, its new token kept; a lock another fill
	 * took over meanwhile ends the fill with "A fill was running.", nothing staged.
	 *
	 * @param array $record The fill's progress, by reference.
	 * @return bool False when another fill holds the lock.
	 */
	private static function fill_plan( array &$record ): bool {
		$group = (string) $record['group'];

		if ( ! self::waited( $record ) ) {
			return true;
		}

		// A read that failed takes no lock and reads no context: the fill ends from what it read.
		if ( '' !== (string) $record['error'] || in_array( true, array_column( $record['reads'], 'failed' ), true ) ) {
			self::fill_short( $record );

			return true;
		}

		// Held for the closing time: the plan step reads and plans the whole read, which can outlast the ordinary time.
		$token = (string) WPCPM_Lock::take( self::LOCK, self::CLOSE_TTL );

		if ( '' === $token ) {
			if ( self::wait_for_lock( $record ) ) {
				return true;
			}

			self::fill_end(
				$record,
				$group,
				array(),
				array( 'skipped' => true )
			);

			return false;
		}

		$record['lock']       = $token;
		$record['lock_waits'] = 0;

		if ( self::newer_fill( $group, (int) $record['started'] ) ) {
			self::fill_end( $record, $group, array(), array( 'error' => __( 'A newer fill wrote the record, so this one stopped.', 'wpcredits-program-manager' ) ) );

			return true;
		}

		$rows = array();

		// A page lost between two ticks: every page the read counted must be staged (by pages, not rows: a row
		// Airtable serves on two pages is staged once).
		foreach ( self::GROUPS[ $group ] as $table ) {
			$rows[ $table ] = self::staged( $table );
			$pages          = self::staged_pages( $table );

			for ( $page = 0; $page < (int) $record['reads'][ $table ]['pages']; $page++ ) {
				if ( ! in_array( $page, $pages, true ) ) {
					$record['reads'][ $table ]['failed'] = true;
				}
			}
		}

		// Item 159: the staged codes are unsealed in memory, so `plan()` is handed the cells as Airtable sent them. A
		// staged code that cannot be unsealed ends the fill, nothing written.
		if ( isset( $rows['reports'] ) ) {
			$rows['reports'] = self::unseal_codes( $rows['reports'] );

			if ( null === $rows['reports'] ) {
				self::fill_end(
					$record,
					$group,
					array(),
					array(
						'short' => array( 'reports' ),
						'error' => self::codes_unsealed(),
					)
				);

				return true;
			}
		}

		$context          = self::context( $rows );
		$context['links'] = (array) $record['links'];
		$whole            = self::complete( $record['reads'], $context );

		// Item 129: an incomplete read plans and writes nothing.
		if ( is_wp_error( $whole ) ) {
			$data = $whole->get_error_data();

			self::fill_end(
				$record,
				$group,
				array(),
				array(
					'short' => is_array( $data ) && isset( $data['short'] ) ? (array) $data['short'] : array(),
					'error' => '' !== (string) $record['error'] ? (string) $record['error'] : $whole->get_error_message(),
				)
			);

			return true;
		}

		$context['complete'] = true;
		$plan                = self::plan( $rows, $context, array( 'WPCPM_Secret', 'seal_for_option' ) );

		// Checked right before the plan is staged: a lock another fill took over meanwhile stages nothing.
		$next = (string) WPCPM_Lock::extend( self::LOCK, (string) $record['lock'], self::LOCK_TTL );

		if ( '' === $next ) {
			$record['lock'] = '';

			self::fill_end( $record, $group, array(), array( 'error' => __( 'A fill was running.', 'wpcredits-program-manager' ) ) );

			return false;
		}

		$record['lock'] = $next;

		if ( ! self::stage_plan( $group, $plan ) ) {
			self::fill_end( $record, $group, array(), array( 'error' => self::plan_lost() ) );

			return true;
		}

		$record['step']   = 'apply';
		$record['cursor'] = array();

		return true;
	}

	/**
	 * The apply step: the lock held one more `LOCK_TTL` (taken again when it ran out and nobody holds it), then one
	 * `apply()` of the staged plan from the cursor; once it is done, `close()`.
	 *
	 * @param array $record   The fill's progress, by reference.
	 * @param float $deadline The slice's deadline; 0 for none.
	 * @return bool False when another fill holds the lock.
	 */
	private static function fill_apply( array &$record, $deadline ): bool {
		$group = (string) $record['group'];

		if ( ! self::waited( $record ) ) {
			return true;
		}

		$token = '' !== (string) $record['lock'] ? (string) WPCPM_Lock::extend( self::LOCK, (string) $record['lock'], self::LOCK_TTL ) : '';

		if ( '' === $token ) {
			$record['lock'] = '';
			$token          = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

			if ( '' === $token ) {
				if ( self::wait_for_lock( $record ) ) {
					return true;
				}

				self::fill_end( $record, $group, array(), array( 'error' => __( 'A fill was running.', 'wpcredits-program-manager' ) ) );

				return false;
			}

			$record['lock']       = $token;
			$record['lock_waits'] = 0;

			// Taken again after it ran out: a newer fill of this group may have written the record meanwhile, and this
			// fill's older plan must not be written over it.
			if ( self::newer_fill( $group, (int) $record['started'] ) ) {
				self::fill_end( $record, $group, array(), array( 'error' => __( 'A newer fill wrote the record, so this one stopped.', 'wpcredits-program-manager' ) ) );

				return true;
			}
		}

		$record['lock'] = $token;
		$plan           = self::staged_plan( $group );

		if ( array() === $plan ) {
			self::fill_end( $record, $group, array(), array( 'error' => self::plan_lost() ) );

			return true;
		}

		$before         = is_array( $record['cursor'] ) ? $record['cursor'] : array();
		$cursor         = $before;
		$cursor['lock'] = $token;
		$done           = self::apply( $plan, $deadline, $cursor );
		$refused        = isset( $done['refused'] ) && is_array( $done['refused'] ) ? $done['refused'] : array();
		$lost           = isset( $refused[ self::LOCK ] );

		// A lock lost inside the call is no unit's refusal: the next call holds it again or ends the fill.
		unset( $refused[ self::LOCK ] );

		foreach ( array( 'written', 'unchanged', 'mentors_written' ) as $count ) {
			$record['counts'][ $count ] += isset( $done[ $count ] ) ? (int) $done[ $count ] : 0;
		}

		$record['counts']['refused'] = array_merge( $record['counts']['refused'], $refused );
		$record['cursor']            = isset( $done['cursor'] ) && is_array( $done['cursor'] ) ? $done['cursor'] : $cursor;

		unset( $record['cursor']['lock'] );

		if ( ! empty( $done['done'] ) ) {
			// The lock held through the close (fix round 1 of plan task A17b): the report reads the whole record.
			$closing = (string) WPCPM_Lock::extend( self::LOCK, (string) $record['lock'], self::CLOSE_TTL );

			if ( '' === $closing ) {
				$record['lock'] = '';

				self::fill_end( $record, $group, array(), array( 'error' => __( 'A fill was running.', 'wpcredits-program-manager' ) ) );

				return false;
			}

			$record['lock'] = $closing;

			self::fill_end( $record, $group, $plan, array() );

			return true;
		}

		// A slice that goes nowhere: refused for the lock with the cursor where it was, twice in a row, ends the fill.
		$record['stuck'] = $lost && $record['cursor'] == $before ? (int) $record['stuck'] + 1 : 0; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Two cursors are the same place whatever the order of their keys.

		if ( $record['stuck'] >= 2 ) {
			self::fill_end( $record, $group, array(), array( 'error' => __( 'A fill was running.', 'wpcredits-program-manager' ) ) );
		}

		return true;
	}

	/**
	 * Whether a fill of this group that started later than this one has a run row: it wrote the record (or tried),
	 * so this older fill stops. A skipped run wrote nothing and is passed over.
	 *
	 * @param string $group   The group.
	 * @param int    $started When this fill started.
	 * @return bool
	 */
	private static function newer_fill( $group, $started ): bool {
		foreach ( self::runs() as $run ) {
			if ( ! $run['skipped'] && $run['started'] > $started && in_array( (string) $group, $run['groups'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The numbers of a table's staged pages.
	 *
	 * @param string $table A key of `TABLES`.
	 * @return int[]
	 */
	private static function staged_pages( $table ): array {
		$pages = array();

		foreach ( self::stage_names() as $name ) {
			if ( 1 === preg_match( '/\A' . preg_quote( self::STAGE_PREFIX . $table . '_', '/' ) . '(\d+)\z/', $name, $m ) ) {
				$pages[] = (int) $m[1];
			}
		}

		return $pages;
	}

	/**
	 * A Students Reports page as a sync's tick stages it (section 11, item 159): each cell of a certificate code column
	 * (`is_code_column()`) that holds a code is replaced by its sealed value, `WPCPM_Secret::seal_for_option()` of the
	 * cell's JSON (so a cell comes back of the type Airtable sent), and the row is marked: `sealed` lists the columns
	 * sealed, the one key a staged row has that Airtable's do not. A row with no code is staged as it was read, with
	 * no mark. The command keeps its rows in memory and never calls this.
	 *
	 * @param array $rows The page's Airtable records.
	 * @return array|null The rows to stage; null when a code cannot be sealed (nothing is staged then).
	 */
	private static function seal_codes( array $rows ) {
		foreach ( $rows as $id => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['fields'] ) || ! is_array( $row['fields'] ) ) {
				continue;
			}

			$columns = array();

			foreach ( $row['fields'] as $column => $value ) {
				if ( ! self::is_code_column( $column ) || self::is_empty_cell( $value ) ) {
					continue;
				}

				$json   = wp_json_encode( $value );
				$sealed = false === $json ? null : self::sealed( $json, class_exists( 'WPCPM_Secret' ) ? array( 'WPCPM_Secret', 'seal_for_option' ) : null );

				if ( null === $sealed ) {
					return null;
				}

				$rows[ $id ]['fields'][ $column ] = $sealed;
				$columns[]                        = (string) $column;
			}

			if ( array() !== $columns ) {
				$rows[ $id ]['sealed'] = $columns;
			}
		}

		return $rows;
	}

	/**
	 * A page's rows with each attachment item, in any column at any depth, cut to `ATTACHMENT_KEYS`: an attachment
	 * item is an array whose `id` is an Airtable attachment ID (`ATTACHMENT_PATTERN`). What `plan()` takes of an
	 * attachment cell is its `id` alone (`file_cells()`); `apply()` takes the plan's IDs. The command keeps its rows
	 * in memory and never calls this.
	 *
	 * @param array $rows The page's Airtable records.
	 * @return array
	 */
	private static function attachments_cut( array $rows ) {
		foreach ( $rows as $id => $row ) {
			if ( is_array( $row ) && isset( $row['fields'] ) && is_array( $row['fields'] ) ) {
				$rows[ $id ]['fields'] = self::attachment_cut( $row['fields'] );
			}
		}

		return $rows;
	}

	/**
	 * A value with each attachment item in it cut to `ATTACHMENT_KEYS` (`attachments_cut()`).
	 *
	 * @param mixed $value A cell, or a part of one.
	 * @return mixed
	 */
	private static function attachment_cut( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( isset( $value['id'] ) && is_string( $value['id'] ) && 1 === preg_match( self::ATTACHMENT_PATTERN, $value['id'] ) ) {
			return array_intersect_key( $value, array_flip( self::ATTACHMENT_KEYS ) );
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::attachment_cut( $item );
		}

		return $value;
	}

	/**
	 * The reverse of `seal_codes()`, in memory, for the plan step (item 159): each column a staged row's `sealed`
	 * lists is unsealed (`WPCPM_Secret::unseal_from_option()`) and decoded, and the mark taken off, so the rows are
	 * the ones Airtable sent.
	 *
	 * @param array $rows The staged rows, record ID => row.
	 * @return array|null The rows; null when a sealed cell cannot be unsealed.
	 */
	private static function unseal_codes( array $rows ) {
		foreach ( $rows as $id => $row ) {
			if ( ! is_array( $row ) || ! array_key_exists( 'sealed', $row ) ) {
				continue;
			}

			if ( ! is_array( $row['sealed'] ) || ! class_exists( 'WPCPM_Secret' ) ) {
				return null;
			}

			foreach ( $row['sealed'] as $column ) {
				$stored = isset( $row['fields'][ $column ] ) && is_string( $row['fields'][ $column ] ) ? $row['fields'][ $column ] : '';
				$json   = '' === $stored ? null : WPCPM_Secret::unseal_from_option( $stored );
				$value  = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : null;

				if ( null === $value ) {
					return null;
				}

				$rows[ $id ]['fields'][ $column ] = $value;
			}

			unset( $rows[ $id ]['sealed'] );
		}

		return $rows;
	}

	/**
	 * The error of a fill whose certificate codes could not be sealed for the staging, or unsealed from it (item 159).
	 *
	 * @return string
	 */
	private static function codes_unsealed(): string {
		return __( 'The certificate codes could not be sealed, so nothing was written.', 'wpcredits-program-manager' );
	}

	/**
	 * End a sync's fill: `close()` with the fill's facts (`staged` always, so the group's staging is cleared), the
	 * fill's lock let go when this fill holds it, and the progress marked `done`. Nothing here throws.
	 *
	 * @param array  $record The fill's progress, by reference.
	 * @param string $group  The group.
	 * @param array  $plan   The plan, or array() after a short, failed or skipped fill.
	 * @param array  $facts  What `close()` is told beyond the counts: `short`, `error`, `skipped`.
	 */
	private static function fill_end( array &$record, $group, array $plan, array $facts ): void {
		$counts = isset( $record['counts'] ) && is_array( $record['counts'] ) ? $record['counts'] : array();
		$token  = isset( $record['lock'] ) ? (string) $record['lock'] : '';

		try {
			$row = self::close(
				$plan,
				array_merge(
					array(
						'started'         => isset( $record['started'] ) ? (int) $record['started'] : time(),
						'groups'          => array( (string) $group ),
						'short'           => array(),
						'written'         => isset( $counts['written'] ) ? (int) $counts['written'] : 0,
						'unchanged'       => isset( $counts['unchanged'] ) ? (int) $counts['unchanged'] : 0,
						'mentors_written' => isset( $counts['mentors_written'] ) ? (int) $counts['mentors_written'] : 0,
						'refused'         => isset( $counts['refused'] ) && is_array( $counts['refused'] ) ? $counts['refused'] : array(),
						'error'           => '',
						'skipped'         => false,
					),
					$facts,
					array( 'staged' => true )
				)
			);

			// The code columns a complete fill read are the ones the next fill must find (fix round 3).
			if ( ! empty( $row['complete'] ) && empty( $row['skipped'] ) && isset( self::GROUPS[ (string) $group ] ) && in_array( 'reports', self::GROUPS[ (string) $group ], true ) && isset( $record['codes'] ) && is_array( $record['codes'] ) ) {
				self::store( self::OPT_CODE_COLUMNS, array_values( array_map( 'strval', $record['codes'] ) ) );
			}
		} catch ( Throwable $thrown ) {
			// `close()` never throws; were it to, the sync must still end, and its staging must not outlive it.
			unset( $thrown );

			try {
				self::clear_stage( (string) $group );
			} catch ( Throwable $again ) {
				unset( $again );
			}
		} finally {
			if ( '' !== $token ) {
				try {
					WPCPM_Lock::release( self::LOCK, $token );
				} catch ( Throwable $thrown ) {
					// The lock runs out on its own.
					unset( $thrown );
				}
			}
		}

		$record['lock']       = '';
		$record['wait_until'] = 0;
		$record['step']       = 'done';
	}

	/**
	 * Whether a refused read is Airtable's word that the page offset it gave is no longer good.
	 *
	 * @param WP_Error $error The refusal.
	 * @return bool
	 */
	private static function offset_gone( WP_Error $error ): bool {
		$data = $error->get_error_data();

		return 'wpcpm_airtable_error' === $error->get_error_code() && is_array( $data ) && isset( $data['status'], $data['error_type'] ) && 422 === (int) $data['status'] && 'LIST_RECORDS_ITERATOR_NOT_AVAILABLE' === (string) $data['error_type'];
	}

	/**
	 * Delete one table's staged pages, for a read of it started again.
	 *
	 * @param string $table A key of `TABLES`.
	 */
	private static function clear_pages( $table ): void {
		$pattern = '/\A' . preg_quote( self::STAGE_PREFIX . $table . '_', '/' ) . '\d+\z/';

		foreach ( self::stage_names() as $name ) {
			if ( 1 === preg_match( $pattern, $name ) ) {
				delete_option( $name );
			}
		}
	}

	/**
	 * The tables a group's link cells point to, found from the schema as the import's read finds them (section 11,
	 * item 96): each column's `linkedTableId`, and that table's first column. Null when a link column's table cannot be
	 * found: its names cannot be read.
	 *
	 * @param array  $schema The schema, table ID => table.
	 * @param string $group  A key of `GROUPS`.
	 * @return array<string, string>|null Linked table ID => its first column.
	 */
	private static function link_tables( array $schema, $group ) {
		$linked = array();

		foreach ( isset( self::LINKS[ $group ] ) ? self::LINKS[ $group ] : array() as $table => $fields ) {
			$own = (string) WPCPM_Settings::get_value( self::TABLES[ $table ], '' );

			foreach ( $fields as $field ) {
				$column  = self::COLUMNS[ $table ][ $field ];
				$id      = isset( $schema[ $own ]['columns'][ $column ]['options']['linkedTableId'] ) ? (string) $schema[ $own ]['columns'][ $column ]['options']['linkedTableId'] : '';
				$primary = '' !== $id && isset( $schema[ $id ]['primary'] ) ? (string) $schema[ $id ]['primary'] : '';

				if ( '' === $primary ) {
					return null;
				}

				$linked[ $id ] = $primary;
			}
		}

		return $linked;
	}

	/**
	 * The names of the rows the link cells point to: each linked table read once, its first column alone. Names only.
	 * A table with no link to read reads nothing.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param mixed          $tables   What `link_tables()` answered.
	 * @return array<string, string>|WP_Error Record ID => name; the client's refusal, or `wpcpm_fill_links` when the
	 *                                        tables are not known.
	 */
	private static function link_names( WPCPM_Airtable $airtable, $tables ) {
		if ( ! is_array( $tables ) ) {
			return new WP_Error( 'wpcpm_fill_links', self::links_lost() );
		}

		$names = array();

		foreach ( $tables as $id => $primary ) {
			$rows = $airtable->fetch_all( (string) $id, array( 'fields' => array( (string) $primary ) ) );

			if ( is_wp_error( $rows ) ) {
				return $rows;
			}

			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$record_id = is_array( $row ) && isset( $row['id'] ) ? (string) $row['id'] : '';
				$name      = isset( $row['fields'][ $primary ] ) ? trim( WPCPM_Airtable::flatten( $row['fields'][ $primary ] ) ) : '';

				if ( WPCPM_Airtable::is_record_id( $record_id ) && '' !== $name ) {
					$names[ $record_id ] = $name;
				}
			}
		}

		return $names;
	}

	/**
	 * The fixed error of a fill whose linked names could not be read.
	 *
	 * @return string
	 */
	private static function links_lost(): string {
		return __( 'The names of the linked rows could not be read from Airtable, so nothing was written.', 'wpcredits-program-manager' );
	}

	/**
	 * The fixed error of a plan that could not be staged, or was gone at the apply step.
	 *
	 * @return string
	 */
	private static function plan_lost(): string {
		return __( 'The plan could not be kept between two steps.', 'wpcredits-program-manager' );
	}

	/**
	 * The stored run row of a fill, by its start and its groups (fix round 2 of plan task A16b); array() for none.
	 * Two fills of one group that start in the same second would share one row; no real path makes them, since a
	 * group's fills run one at a time inside its sync, under the fill's lock.
	 *
	 * @param int      $started When the fill started.
	 * @param string[] $groups  Its groups.
	 * @return array
	 */
	private static function run_of( $started, array $groups ): array {
		foreach ( self::runs() as $row ) {
			if ( (int) $started === $row['started'] && $groups === $row['groups'] ) {
				return $row;
			}
		}

		return array();
	}

	/**
	 * Store a run row first in `OPT_RUNS`, newest first, the last 20 kept, autoload off. Only the rows `runs()` would
	 * answer are kept, so a malformed row takes no slot of the twenty.
	 *
	 * It is a read and a write of one option with nothing between them, not a lock: two fills ending in the same
	 * instant can lose one row. The harm is an older `last_complete()` until the next run writes its own.
	 *
	 * @param array $run The run row.
	 */
	private static function store_run( array $run ): void {
		self::store( self::OPT_RUNS, array_slice( array_merge( array( $run ), self::stored_runs() ), 0, 20 ) );
	}

	/**
	 * Put a run row in the place of the one stored for this run (the newest equal to it), or store it first when it is
	 * gone; the same read and write as `store_run()`.
	 *
	 * @param array $was The row stored.
	 * @param array $now The row to store in its place.
	 */
	private static function replace_run( array $was, array $now ): void {
		$rows = self::stored_runs();

		foreach ( $rows as $index => $row ) {
			if ( $row === $was ) {
				$rows[ $index ] = $now;
				self::store( self::OPT_RUNS, $rows );
				return;
			}
		}

		self::store_run( $now );
	}

	/**
	 * The stored run rows `runs()` would answer, in their stored order, as stored.
	 *
	 * @return array[]
	 */
	private static function stored_runs(): array {
		$stored = get_option( self::OPT_RUNS, array() );
		$out    = array();

		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( is_array( $row ) && isset( $row['started'], $row['finished'] ) && is_numeric( $row['started'] ) && is_numeric( $row['finished'] ) ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * The plan the report of differences is handed (plan task A15b): after a short read or an error `array()`, nothing
	 * else, since the report compares exactly the groups a plan names (section 11, item 133); a skipped run's plan as
	 * it was given; else the plan with `apply()`'s refusals added to its problems, each blocking and
	 * with its group: `CASE_TWO_POSTS` for `wpcpm_fill_two_posts`, with both stored records' keys (read from the
	 * record once), and `CASE_NOT_WRITTEN` for every other code, with the unit's key and the code in its note
	 * ("Waits for the next fill." for `wpcpm_fill_same_post`). The entry under `LOCK` is no row.
	 *
	 * @param array $plan    The plan.
	 * @param array $run     The run row: `groups`, `short`, `error`.
	 * @param array $refused Key => error code.
	 * @return array
	 */
	private static function report_plan( array $plan, array $run, array $refused ): array {
		// Nothing at all: the report compares exactly the groups a plan names (section 11, item 133), so a plan that
		// named a group and held nothing would wipe that group's rows and compare a record no fill just wrote.
		if ( ! empty( $run['short'] ) || ( isset( $run['error'] ) && '' !== $run['error'] ) ) {
			return array();
		}

		unset( $refused[ self::LOCK ] );

		if ( empty( $refused ) ) {
			return $plan;
		}

		$plan['problems'] = isset( $plan['problems'] ) && is_array( $plan['problems'] ) ? $plan['problems'] : array();
		$notes            = self::notes();
		$map              = in_array( 'wpcpm_fill_two_posts', $refused, true ) || array() !== array_diff_key( $refused, (array) ( $plan['enrollments'] ?? array() ), (array) ( $plan['mentors'] ?? array() ) ) ? self::record_map() : array();

		foreach ( $refused as $key => $code ) {
			$key    = (string) $key;
			$code   = (string) $code;
			$mentor = isset( $plan['mentors'][ $key ] );
			$unit   = $mentor ? $plan['mentors'][ $key ] : ( isset( $plan['enrollments'][ $key ] ) ? $plan['enrollments'][ $key ] : array() );
			$who    = isset( $unit['fields']['email'] ) && is_string( $unit['fields']['email'] ) ? $unit['fields']['email'] : '';
			$row    = array(
				'case'    => self::CASE_NOT_WRITTEN,
				'blocks'  => true,
				'who'     => $who,
				'records' => array( $key ),
				'note'    => 'wpcpm_fill_same_post' === $code ? $notes['not_written_same_post'] : sprintf( $notes[ self::CASE_NOT_WRITTEN ], $code ),
				'group'   => $mentor || ( ! isset( $plan['enrollments'][ $key ] ) && self::is_mentor_unit( $key, $map ) ) ? 'mentors' : 'students',
			);

			if ( 'wpcpm_fill_two_posts' === $code && ! $mentor ) {
				$row['case']    = self::CASE_TWO_POSTS;
				$row['records'] = self::two_posts_keys( $key, $unit, $map );
				$row['note']    = $notes[ self::CASE_TWO_POSTS ];
			}

			$plan['problems'][] = $row;
		}

		return $plan;
	}

	/**
	 * Whether a refused key the plan does not hold is a mentor record's, by its kind (`WPCPM_People_Keys`, fix round
	 * 2): a key the site minted says it (`mnt` a mentor's, `enr` an enrollment's); an Airtable record ID, which both
	 * kinds share, is a mentor's when the record holds a mentor record under it.
	 *
	 * @param string $key The key.
	 * @param array  $map What `record_map()` answers, or array().
	 * @return bool
	 */
	private static function is_mentor_unit( $key, array $map ): bool {
		if ( WPCPM_People_Keys::is_site_key( $key ) ) {
			return 0 === strpos( $key, 'mnt' );
		}

		return WPCPM_People_Keys::is_mentor_key( $key ) && isset( $map['mentors'][ $key ] );
	}

	/**
	 * The stored keys of the two live records a unit's two IDs found (its Students Reports ID's, then its Students
	 * ID's), as `locate()` found them; the unit's own key when the record no longer shows two.
	 *
	 * @param string $key  The unit's key.
	 * @param array  $unit The planned unit.
	 * @param array  $map  What `record_map()` answers.
	 * @return string[]
	 */
	private static function two_posts_keys( $key, array $unit, array $map ): array {
		$keys = array();

		foreach ( array( 'reports', 'students' ) as $table ) {
			$id   = isset( $unit['fields']['airtable'][ $table ] ) && is_string( $unit['fields']['airtable'][ $table ] ) ? $unit['fields']['airtable'][ $table ] : '';
			$post = '' !== $id ? self::post_in( $map, $id ) : 0;

			if ( 0 !== $post && '' !== $map['posts'][ $post ]['key'] ) {
				$keys[] = $map['posts'][ $post ]['key'];
			}
		}

		$keys = array_values( array_unique( $keys ) );

		return 2 === count( $keys ) ? $keys : array( (string) $key );
	}

	/**
	 * The post a map holds an ID in, as `post_of()` finds it: by the key, then a `reports:` row, then a `students:`
	 * row.
	 *
	 * @param array  $map What `record_map()` answers.
	 * @param string $id  An enrollment key or an Airtable ID.
	 * @return int
	 */
	private static function post_in( array $map, $id ): int {
		foreach ( array( 'by_key', 'by_reports', 'by_students' ) as $index ) {
			if ( isset( $map[ $index ][ $id ] ) ) {
				return (int) $map[ $index ][ $id ];
			}
		}

		return 0;
	}

	/**
	 * Write an option with autoload off. An unchanged value is no failure: `update_option()` answers false for it,
	 * and the value stored is then compared.
	 *
	 * @param string $name  The option.
	 * @param mixed  $value The value.
	 * @return bool
	 */
	private static function store( $name, $value ): bool {
		return update_option( $name, $value, false ) || get_option( $name, null ) === $value;
	}

	/**
	 * Every option whose name starts with `STAGE_PREFIX`, read by a LIKE on the options table: the staging's names
	 * are made by page and chunk, so they are read rather than counted. Each is deleted through `delete_option()`,
	 * which drops its cached copy too.
	 *
	 * @return string[]
	 */
	private static function stage_names(): array {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Staging rows are addressable only by name; read once per page, chunk or clear.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::STAGE_PREFIX ) . '%' ) );

		return array_values(
			array_filter(
				array_map( 'strval', (array) $names ),
				static function ( $name ) {
					return 0 === strpos( $name, self::STAGE_PREFIX );
				}
			)
		);
	}

	/**
	 * The students group: pair the rows, find each unit's account, map each unit to an enrollment,
	 * and list the cases of design 6.3 the rows raise (plan tasks A13 and A14a).
	 *
	 * Each unit is mapped by `enrollment()`; one whose governing Status no state holds is listed and
	 * not placed, a Duplicated one is counted and not placed. Then the rule of one current enrollment
	 * per holder (the account, else the address, as `WPCPM_Enrollments::fill()` sees a person) takes
	 * out every current enrollment of a holder that has two; then each address with several
	 * enrollments, and each track taken twice at one address, is listed. The counts are taken over
	 * what is placed, and each placed enrollment gets its hash last.
	 *
	 * @param array         $rows    The rows.
	 * @param array         $context The context.
	 * @param callable|null $seal    The sealer, for the certificate codes.
	 * @param array         $plan    The plan being built.
	 */
	private static function plan_students( array $rows, array $context, $seal, array &$plan ) {
		$students = self::read_rows( (array) $rows['students'], 'students', $context );
		$reports  = self::read_rows( (array) $rows['reports'], 'reports', $context );
		$units    = self::pair( $students, $reports, $context, $plan );
		$courses  = self::feedback_courses( isset( $rows['feedback'] ) ? (array) $rows['feedback'] : array() );
		$read_ids = array_map( 'strval', array_keys( (array) $rows['reports'] ) ); // Set-aside rows too: a link to one is no broken link.

		// The rows `read_rows()` set aside: the empty ones and the Duplicated ones, each counted, no enrollment.
		$empty = self::count_empty( (array) $rows['students'], 'students', $context ) + self::count_empty( (array) $rows['reports'], 'reports', $context );

		$plan['counts']['empty_rows'] += $empty;
		$plan['counts']['duplicated'] += count( (array) $rows['students'] ) - count( $students ) + count( (array) $rows['reports'] ) - count( $reports ) - $empty;

		self::list_duplicated( $rows, $students, $reports, $context, $plan );
		self::look_alike( $students, $reports, $context, $plan );

		$placed  = array(); // Key => array( 'unit', 'fields', 'held', 'column' ), in the units' order.
		$blocked = array();
		$several = array(); // Address => 'shared' | 'split' => record IDs whose stamps name more than one account.
		$cases   = array(); // The cases of each unit, in the units' order.

		foreach ( $units as $unit ) {
			$found = self::find_account( $unit, $context );

			if ( 'blocked' === $found['by'] ) {
				$blocked[ $unit['address'] ][] = $unit;
				continue;
			}

			foreach ( array( 'shared', 'split' ) as $why ) {
				if ( $found[ $why ] ) {
					$several[ $unit['address'] ][ $why ] = array_merge( isset( $several[ $unit['address'] ][ $why ] ) ? $several[ $unit['address'] ][ $why ] : array(), self::unit_records( $unit ) );
				}
			}

			$made  = self::enrollment( $unit, $found['user_id'], $context, $seal, $courses, $read_ids );
			$cases = array_merge( $cases, $made['cases'] );

			if ( null === $made['fields'] ) {
				continue;
			}

			// Neither an address nor an account (item 94): a current enrollment held for nobody is
			// not placed and blocks; a closed one is kept, held for no one, and listed.
			if ( '' === $unit['address'] && 0 === $made['fields']['user_id'] ) {
				$open    = '1' === $made['fields']['current'];
				$cases[] = self::a_case( self::CASE_NO_ADDRESS, $open, '', self::unit_records( $unit ), $open ? '' : 'no_address_closed' );

				if ( $open ) {
					continue;
				}
			}

			// A placed pair whose two rows name different schools: one blocking row (section 11, item 179).
			if ( null !== $made['disagree'] ) {
				$cases[] = $made['disagree'];
			}

			$placed[ $made['fields']['key'] ] = array(
				'unit'   => $unit,
				'fields' => $made['fields'],
				'held'   => $made['held'],
				'column' => $made['column'],
				'print'  => $made['print'],
			);
		}

		ksort( $several, SORT_STRING );

		// Two silent picks, each with a sentence of its own (section 11, item 31): a record ID two
		// accounts carry, and a pair whose two rows are stamped to two accounts.
		foreach ( $several as $address => $whys ) {
			foreach ( array( 'shared', 'split' ) as $why ) {
				if ( isset( $whys[ $why ] ) ) {
					self::problem( $plan, self::CASE_SAME_PERSON, false, $address, self::in_table_order( $whys[ $why ], $students, $reports ), $context, self::CASE_SAME_PERSON . '_' . $why );
				}
			}
		}

		ksort( $blocked, SORT_STRING );

		foreach ( $blocked as $address => $held ) {
			$records = array();

			foreach ( $held as $unit ) {
				$records = array_merge( $records, self::unit_records( $unit ) );
			}

			self::problem( $plan, self::CASE_ADOPTION, true, $address, $records, $context );
		}

		foreach ( $cases as $case ) {
			self::problem( $plan, $case['case'], $case['blocks'], $case['who'], $case['records'], $context, $case['note'] );
		}

		self::one_current( $placed, $students, $reports, $context, $plan );
		self::takes( $placed, $context, $plan );

		// Each Feedback row on its enrollment, once every enrollment is known (plan task A14b).
		self::place_feedback( $placed, $students, $reports, isset( $rows['feedback'] ) ? (array) $rows['feedback'] : array(), $context, $plan );

		$persons = array(); // Person => true.
		$held_by = array(); // Person => true, once one of their enrollments has an account.
		$states  = array_fill_keys( array_merge( WPCPM_Enrollment_States::current_states(), WPCPM_Enrollment_States::closed_states() ), 0 );

		foreach ( $placed as $key => $one ) {
			$fields = $one['fields'];

			$persons[ $one['unit']['person'] ] = true;

			if ( 0 !== $fields['user_id'] ) {
				$held_by[ $one['unit']['person'] ] = true;
			}

			++$states[ $fields['state'] ];

			// A track not found is a case for every state but Waiting for a decision (item 81).
			if ( '' === $fields['track'] && WPCPM_Enrollment_States::REGISTERED !== $fields['state'] ) {
				++$plan['counts']['no_track'];
			}

			if ( $one['held'] ) {
				++$plan['counts']['codes_held'];
			}

			$plan['enrollments'][ $key ] = array(
				'fields'  => $fields,
				'hash'    => self::hash( $fields, $one['column'], $one['print'], $context, $one['held'] ),
				'user_id' => $fields['user_id'],
			);

			// A code that could not be sealed never costs a stored one: A15a leaves it in place
			// (section 11, item 95).
			if ( $one['held'] ) {
				$plan['enrollments'][ $key ]['held'] = true;
			}

			// The report row's files, by their attachment IDs, for `apply()` to hand `WPCPM_People_Files::for_cells()`:
			// never a field and never in this hash, there only when the row holds one; the stamp keeps the digest of
			// the files written beside this hash (section 11, item 117).
			$files = self::file_cells( $one['unit']['reports'] );

			if ( ! empty( $files ) ) {
				$plan['enrollments'][ $key ]['files'] = $files;
			}
		}

		$plan['counts']['persons']    = count( $persons );
		$plan['counts']['no_account'] = count( array_diff_key( $persons, $held_by ) );
		$plan['counts']['by_state']   = array_filter( $states );
	}

	/**
	 * A live enrollment of the context whose every stored `students:` and `reports:` row is in the read and set aside
	 * as Duplicated (section 11, item 163), or, after a complete read only, none of whose stored rows is a live row of
	 * the read any more (each set aside as Duplicated or absent), one at least set aside (the wave's review): one
	 * `CASE_DUPLICATED_RECORDED` row each, blocking, about the record's stored address and its key, in key order. Such
	 * a record is not gone (a set-aside row is read) and not planned; a record with one such row and another still
	 * planned is not listed. Pure.
	 *
	 * @param array $rows     The rows read.
	 * @param array $students The Students rows `read_rows()` kept.
	 * @param array $reports  The report rows `read_rows()` kept.
	 * @param array $context  The context.
	 * @param array $plan     The plan.
	 */
	private static function list_duplicated( array $rows, array $students, array $reports, array $context, array &$plan ) {
		if ( ! isset( $context['record']['enrollments'] ) || ! is_array( $context['record']['enrollments'] ) ) {
			return;
		}

		$aside    = array(); // "table:ID" => true, of each row read with a cell filled and set aside as Duplicated.
		$live     = array(); // "table:ID" of each row `read_rows()` kept.
		$complete = isset( $context['complete'] ) && true === $context['complete'];

		foreach ( array(
			'students' => $students,
			'reports'  => $reports,
		) as $table => $kept ) {
			foreach ( isset( $rows[ $table ] ) ? (array) $rows[ $table ] : array() as $id => $record ) {
				$id    = is_array( $record ) && isset( $record['id'] ) ? (string) $record['id'] : (string) $id;
				$cells = is_array( $record ) && isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

				// `read_rows()` sets aside the empty rows and the Duplicated ones: a row with a cell filled it did not keep is Duplicated.
				if ( ! isset( $kept[ $id ] ) && self::has_read_cell( $table, $cells, $context ) ) {
					$aside[ $table . ':' . $id ] = true;
				} elseif ( isset( $kept[ $id ] ) ) {
					$live[] = $table . ':' . $id;
				}
			}
		}

		$listed = array(); // Key => the stored address.

		foreach ( $context['record']['enrollments'] as $key => $facts ) {
			if ( ! is_array( $facts ) || ! empty( $facts['removed'] ) ) {
				continue;
			}

			$stored = array();

			foreach ( isset( $facts['rows'] ) ? (array) $facts['rows'] : array() as $row ) {
				$row = (string) $row;

				if ( 0 === strpos( $row, 'students:' ) || 0 === strpos( $row, 'reports:' ) ) {
					$stored[] = $row;
				}
			}

			$set_aside = array_values( array_intersect( $stored, array_keys( $aside ) ) );

			// Every stored row read and set aside, as before; or, after a complete read only, none of them live any more
			// (each set aside or absent) with one at least set aside. Such a record is not gone: a set-aside row is read.
			if ( array() !== $set_aside && ( count( $set_aside ) === count( $stored ) || ( $complete && array() === array_intersect( $stored, $live ) ) ) ) {
				$listed[ (string) $key ] = isset( $facts['email'] ) ? (string) $facts['email'] : '';
			}
		}

		ksort( $listed, SORT_STRING );

		foreach ( $listed as $key => $who ) {
			self::problem( $plan, self::CASE_DUPLICATED_RECORDED, true, $who, array( (string) $key ), $context );
		}
	}

	/**
	 * At most one current enrollment per holder (rule 5): a holder with two places neither.
	 *
	 * The holder is the account, else the address: the person `WPCPM_Enrollments::fill()` refuses a
	 * second current enrollment for (section 11, item 83). The closed enrollments stay placed.
	 *
	 * @param array $placed   Key => the unit, its fields, its held code.
	 * @param array $students The Students rows, for the records' order.
	 * @param array $reports  The report rows, likewise.
	 * @param array $context  The context, for the note.
	 * @param array $plan     The plan.
	 */
	private static function one_current( array &$placed, array $students, array $reports, array $context, array &$plan ) {
		// One holder is every unit that shares an account or an address, joined both ways (section
		// 11, item 92): a union of the units by both.
		$parent = array(); // Key => the key it is joined to.
		$first  = array(); // 'user:<ID>' or 'address:<address>' => the first key that has it.

		$root = static function ( $key ) use ( &$parent ) {
			while ( $parent[ $key ] !== $key ) {
				$parent[ $key ] = $parent[ $parent[ $key ] ];
				$key            = $parent[ $key ];
			}

			return $key;
		};

		foreach ( $placed as $key => $one ) {
			$key            = (string) $key;
			$parent[ $key ] = $key;
			$marks          = array();

			if ( 0 !== $one['fields']['user_id'] ) {
				$marks[] = 'user:' . $one['fields']['user_id'];
			}

			if ( '' !== $one['unit']['address'] ) {
				$marks[] = 'address:' . $one['unit']['address'];
			}

			foreach ( $marks as $mark ) {
				if ( ! isset( $first[ $mark ] ) ) {
					$first[ $mark ] = $key;
					continue;
				}

				$parent[ $root( $key ) ] = $root( $first[ $mark ] );
			}
		}

		$holders = array(); // Holder => keys of its current enrollments.

		foreach ( $placed as $key => $one ) {
			if ( '1' === $one['fields']['current'] ) {
				$holders[ $root( (string) $key ) ][] = (string) $key;
			}
		}

		$listed = array(); // Who => record IDs.

		foreach ( $holders as $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}

			$records   = array();
			$addresses = array();

			foreach ( $keys as $key ) {
				$records = array_merge( $records, self::unit_records( $placed[ $key ]['unit'] ) );

				if ( '' !== $placed[ $key ]['unit']['address'] ) {
					$addresses[ $placed[ $key ]['unit']['address'] ] = true;
				}

				unset( $placed[ $key ] );
			}

			$addresses = array_keys( $addresses );
			sort( $addresses, SORT_STRING );

			$listed[ implode( ', ', $addresses ) ] = self::in_table_order( $records, $students, $reports );
		}

		ksort( $listed, SORT_STRING );

		foreach ( $listed as $who => $records ) {
			self::problem( $plan, self::CASE_TWO_CURRENT, true, $who, $records, $context );
		}
	}

	/**
	 * Several enrollments at one address (`several_rows`), and one track taken twice there, one
	 * take current and one closed (`past_take`): both Good to know, every enrollment placed, the
	 * records in start order (rule 5).
	 *
	 * @param array $placed  Key => the unit and its fields.
	 * @param array $context The context, for the notes.
	 * @param array $plan    The plan.
	 */
	private static function takes( array $placed, array $context, array &$plan ) {
		$by_address = array(); // Address => keys.

		foreach ( $placed as $key => $one ) {
			if ( '' !== $one['unit']['address'] ) {
				$by_address[ $one['unit']['address'] ][] = (string) $key;
			}
		}

		ksort( $by_address, SORT_STRING );

		$in_start_order = static function ( array $keys ) use ( $placed ) {
			usort(
				$keys,
				static function ( $a, $b ) use ( $placed ) {
					$da = self::day( $placed[ $a ]['fields']['start'] );
					$db = self::day( $placed[ $b ]['fields']['start'] );

					if ( $da !== $db ) {
						if ( null === $da ) {
							return 1;
						}

						if ( null === $db ) {
							return -1;
						}

						return $da <=> $db;
					}

					return strcmp( $a, $b );
				}
			);

			$records = array();
			foreach ( $keys as $key ) {
				$records = array_merge( $records, self::unit_records( $placed[ $key ]['unit'] ) );
			}

			return $records;
		};

		$past = array(); // Address => record IDs.

		foreach ( $by_address as $address => $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}

			self::problem( $plan, self::CASE_SEVERAL_ROWS, false, $address, $in_start_order( $keys ), $context );

			// Each track's keys, the current ones and the closed ones apart.
			$tracks = array();
			foreach ( $keys as $key ) {
				$fields = $placed[ $key ]['fields'];

				if ( '' !== $fields['track'] ) {
					$tracks[ $fields['track'] ][ '1' === $fields['current'] ? 'current' : 'closed' ][] = $key;
				}
			}

			$taken = array();
			foreach ( $tracks as $both ) {
				if ( ! empty( $both['current'] ) && ! empty( $both['closed'] ) ) {
					$taken = array_merge( $taken, $both['current'], $both['closed'] );
				}
			}

			if ( ! empty( $taken ) ) {
				$past[ $address ] = $in_start_order( $taken );
			}
		}

		foreach ( $past as $address => $records ) {
			self::problem( $plan, self::CASE_PAST_TAKE, false, $address, $records, $context );
		}
	}

	/**
	 * Each Feedback row on its enrollment (design 3.4, plan task A14b rule 1).
	 *
	 * The person is the Feedback row's address: the placed enrollments either of whose rows holds
	 * it. A pair made by the Students row's link may hold two addresses; the link makes its two
	 * rows one person, so a Feedback row at either address reaches that enrollment. The row goes on the enrollment on the track its Course names, the earliest if several;
	 * with no Course, or a Course no enrollment of the person holds, on the person's earliest
	 * enrollment, counted `feedback_no_course`. Earliest is by start date, a missing one last, then
	 * by Airtable's created time, then by key. A row whose address no student row holds (a
	 * Duplicated row, set aside, holds none) is `feedback_no_student`, listed and not placed; a row
	 * whose address has student rows but no placed enrollment (two current, a tie, an unknown
	 * status, a blocked adoption) waits for those rows' own cases, counted `feedback_waiting` and
	 * listed nowhere.
	 *
	 * The rows whose Course names an enrollment's track are placed first, then the rest, each in
	 * Airtable's created order. A row that falls on an enrollment already holding one is not placed,
	 * and listed `several_feedback` with the row kept: the answers of two rows are never merged.
	 *
	 * @param array $placed   Key => the unit and its fields; each placed row's answers are written into
	 *                        `feedback` and its ID into `airtable['feedback']`.
	 * @param array $students The Students rows of the read, as `read_rows()` answers.
	 * @param array $reports  The report rows, likewise.
	 * @param array $records  Record ID => Feedback record.
	 * @param array $context  The context, for the tracks, the forms and the notes.
	 * @param array $plan     The plan.
	 */
	private static function place_feedback( array &$placed, array $students, array $reports, array $records, array $context, array &$plan ) {
		$tracks  = isset( $context['tracks'] ) ? (array) $context['tracks'] : array();
		$known   = array(); // Address => true, for every student row of the read.
		$holders = array(); // Address => keys of the placed enrollments either of whose rows holds it.

		foreach ( array_merge( array_values( $students ), array_values( $reports ) ) as $row ) {
			if ( '' !== $row['address'] ) {
				$known[ $row['address'] ] = true;
			}
		}

		foreach ( $placed as $key => $one ) {
			foreach ( array( $one['unit']['address'], self::row_address( $one['unit']['students'] ), self::row_address( $one['unit']['reports'] ) ) as $address ) {
				if ( '' !== $address && ! in_array( (string) $key, isset( $holders[ $address ] ) ? $holders[ $address ] : array(), true ) ) {
					$holders[ $address ][] = (string) $key;
				}
			}
		}

		$rows = array();

		foreach ( $records as $id => $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();

			$rows[] = array(
				'id'      => isset( $record['id'] ) ? (string) $record['id'] : (string) $id,
				'created' => isset( $record['createdTime'] ) ? (string) $record['createdTime'] : '',
				'address' => self::address( self::text( $cells, self::COLUMNS['feedback']['email'] ) ),
				'track'   => self::track_of( self::text( $cells, self::COLUMNS['feedback']['course'] ), $tracks ),
				'cells'   => $cells,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $a['created'], $a['id'] ) <=> array( $b['created'], $b['id'] );
			}
		);

		$by_course = array(); // The rows whose Course names a track one of the person's enrollments is on, each with it.
		$fallback  = array(); // The rest, each with the person's earliest enrollment.

		foreach ( $rows as $row ) {
			if ( '' === $row['address'] || ! isset( $known[ $row['address'] ] ) ) {
				self::problem( $plan, self::CASE_FEEDBACK_NO_STUDENT, false, $row['address'], array( $row['id'] ), $context );
				continue;
			}

			$keys = isset( $holders[ $row['address'] ] ) ? $holders[ $row['address'] ] : array();

			if ( empty( $keys ) ) {
				++$plan['counts']['feedback_waiting'];
				continue;
			}

			$on_track = '' === $row['track'] ? array() : array_values(
				array_filter(
					$keys,
					static function ( $key ) use ( $placed, $row ) {
						return $placed[ $key ]['fields']['track'] === $row['track'];
					}
				)
			);

			if ( ! empty( $on_track ) ) {
				$by_course[] = array( $row, self::earliest( $on_track, $placed ) );
				continue;
			}

			++$plan['counts']['feedback_no_course'];
			$fallback[] = array( $row, self::earliest( $keys, $placed ) );
		}

		$holder = array(); // Enrollment key => the Feedback row ID it holds.

		foreach ( array_merge( $by_course, $fallback ) as $pick ) {
			list( $row, $key ) = $pick;

			if ( isset( $holder[ $key ] ) ) {
				self::problem( $plan, self::CASE_SEVERAL_FEEDBACK, false, $row['address'], array( $row['id'], $holder[ $key ] ), $context );
				continue;
			}

			$holder[ $key ] = $row['id'];

			$placed[ $key ]['fields']['feedback']             = self::feedback_entries( $row['cells'], $context, $plan['counts']['feedback_dropped'] );
			$placed[ $key ]['fields']['airtable']['feedback'] = $row['id'];
		}
	}

	/**
	 * The earliest of some placed enrollments: by start date, a missing one last, then by the
	 * oldest created time of its rows, then by key.
	 *
	 * @param string[] $keys   Enrollment keys, at least one.
	 * @param array    $placed Key => the unit and its fields.
	 * @return string
	 */
	private static function earliest( array $keys, array $placed ) {
		$order = array();

		foreach ( $keys as $key ) {
			$day     = self::day( $placed[ $key ]['fields']['start'] );
			$created = array();

			foreach ( array( 'students', 'reports' ) as $table ) {
				if ( null !== $placed[ $key ]['unit'][ $table ] && '' !== $placed[ $key ]['unit'][ $table ]['created'] ) {
					$created[] = $placed[ $key ]['unit'][ $table ]['created'];
				}
			}

			sort( $created, SORT_STRING );

			$order[ $key ] = array( null === $day ? 1 : 0, null === $day ? 0 : $day, isset( $created[0] ) ? $created[0] : '', (string) $key );
		}

		uasort(
			$order,
			static function ( $a, $b ) {
				return $a <=> $b;
			}
		);

		return (string) key( $order );
	}

	/**
	 * One Feedback row's entries (design 3.4): per form, by its key, the answers of its choice,
	 * rating and consent questions by column name, its `F<n> - Mentor` as the first mentor key the
	 * cell links, and the time it was sent, 0 since Airtable keeps none per form. A form the row
	 * holds nothing for has no entry.
	 *
	 * **An allow-list, never the column's type alone** (the review of A14b): the live base holds
	 * values typed into select cells. A select answer is kept only when it is exactly one of its
	 * question's choices, a rating only when it is a whole number from 1 to 5, a consent only when
	 * it is ticked, a mentor only as a record ID of Airtable's shape. Every other value of a cell
	 * that is not empty is dropped and counted, cell by cell, and kept nowhere; an unticked box is an
	 * empty cell, not a dropped one. Only a column of `read_fields( 'feedback' )` is read, and never
	 * the address or the Course (`not_answers()`), whatever the context names. With the privacy tools
	 * loaded, a held text answer is kept as written.
	 *
	 * Called for the rows placed only, so `feedback_dropped` counts the cells of the rows placed: a
	 * row that waits or is left out drops nothing until it is placed.
	 *
	 * @param array $cells   The Feedback row's cells.
	 * @param array $context The context, for `feedback_forms`.
	 * @param int   $dropped `feedback_dropped`, the count of the dropped cells of the rows placed, added to.
	 * @return array<string, array> Form key => array( 'answers' => column => text, 'mentor' => string, 'time' => int ).
	 */
	private static function feedback_entries( array $cells, array $context, &$dropped ) {
		$forms = isset( $context['feedback_forms'] ) ? (array) $context['feedback_forms'] : array();
		$read  = self::read_fields( 'feedback' );
		$out   = array();

		$readable = static function ( $column ) use ( $read ) {
			return in_array( $column, $read, true ) && ! in_array( $column, self::not_answers(), true );
		};

		foreach ( $forms as $key => $form ) {
			$answers = array();

			foreach ( isset( $form['questions'] ) ? (array) $form['questions'] : array() as $column => $question ) {
				$column = (string) $column;

				if ( ! $readable( $column ) || ! array_key_exists( $column, $cells ) || self::is_empty_cell( $cells[ $column ] ) ) {
					continue;
				}

				$kept = self::held_on() && in_array( $column, self::HELD['feedback'], true )
					? ( is_string( $cells[ $column ] ) ? $cells[ $column ] : null )
					: self::allowed_answer( $cells[ $column ], is_array( $question ) ? $question : array() );

				if ( null === $kept ) {
					++$dropped;
					continue;
				}

				$answers[ $column ] = $kept;
			}

			$mentor = '';
			$column = isset( $form['mentor'] ) ? (string) $form['mentor'] : '';

			if ( '' !== $column && $readable( $column ) && array_key_exists( $column, $cells ) && ! self::is_empty_cell( $cells[ $column ] ) ) {
				$ids = WPCPM_Airtable::link_ids( $cells[ $column ] );

				if ( isset( $ids[0] ) && is_string( $ids[0] ) && 1 === preg_match( '/^rec[A-Za-z0-9]{14}\z/', $ids[0] ) ) {
					$mentor = $ids[0];
				} else {
					++$dropped;
				}
			}

			if ( empty( $answers ) && '' === $mentor ) {
				continue;
			}

			$out[ (string) $key ] = array(
				'answers' => $answers,
				'mentor'  => $mentor,
				'time'    => 0,
			);
		}

		return $out;
	}

	/**
	 * One answer as the record keeps it, or null when it is not on its question's allow-list: a
	 * select's exact choice, a rating's whole number from 1 to 5 as text, a tick as '1'.
	 *
	 * @param mixed $value    The cell.
	 * @param array $question `type` and, for a select, `choices`.
	 * @return string|null
	 */
	private static function allowed_answer( $value, array $question ) {
		$type = isset( $question['type'] ) ? (string) $question['type'] : '';

		if ( 'select' === $type ) {
			$choices = isset( $question['choices'] ) ? (array) $question['choices'] : array();

			return is_string( $value ) && in_array( $value, $choices, true ) ? $value : null;
		}

		if ( 'rating' === $type ) {
			if ( is_string( $value ) && 1 === preg_match( '/^[1-5]\z/', $value ) ) {
				return $value;
			}

			return is_int( $value ) && $value >= 1 && $value <= 5 ? (string) $value : null;
		}

		if ( 'checkbox' === $type ) {
			return true === $value ? '1' : null;
		}

		return null;
	}

	/**
	 * Whether a cell holds nothing: absent, null, '', false or an empty list. An unticked box is
	 * empty, not dropped.
	 *
	 * @param mixed $value The cell.
	 * @return bool
	 */
	private static function is_empty_cell( $value ) {
		return null === $value || '' === $value || false === $value || array() === $value;
	}

	/**
	 * The Feedback columns that are never an answer, whatever a form or a filter of the forms names:
	 * the address, which finds the person, and the Course, which places the row (design 3.4).
	 *
	 * @return string[]
	 */
	private static function not_answers() {
		return array( self::COLUMNS['feedback']['email'], self::COLUMNS['feedback']['course'] );
	}

	/**
	 * A report row's file cells by their attachment IDs: column => the IDs of Airtable's shape, of the
	 * columns `WPCPM_People_Files::file_columns()` names that hold one. Nothing else of an attachment
	 * (its link, its name, its size) is carried.
	 *
	 * @param array|null $r A report row of `read_rows()`, or null.
	 * @return array<string, string[]>
	 */
	private static function file_cells( $r ) {
		$out = array();

		if ( null === $r || ! class_exists( 'WPCPM_People_Files' ) ) {
			return $out;
		}

		foreach ( WPCPM_People_Files::file_columns() as $column ) {
			foreach ( isset( $r['cells'][ $column ] ) && is_array( $r['cells'][ $column ] ) ? $r['cells'][ $column ] : array() as $attachment ) {
				$id = is_array( $attachment ) && isset( $attachment['id'] ) && is_string( $attachment['id'] ) ? $attachment['id'] : '';

				if ( 1 === preg_match( self::ATTACHMENT_PATTERN, $id ) ) {
					$out[ $column ][] = $id;
				}
			}
		}

		return $out;
	}

	/**
	 * A row's address, '' for no row.
	 *
	 * @param array|null $row A row of `read_rows()`.
	 * @return string
	 */
	private static function row_address( $row ) {
		return null === $row ? '' : (string) $row['address'];
	}

	/**
	 * The mentors group: each Active and Inactive Mentors row a mentor record (design 3.5, plan
	 * task A14b rule 2). Every other Status plans none, but a row whose key a live record of the context
	 * holds: that row is planned as an Inactive row (section 11, item 163).
	 *
	 * **The account** (design 3.1, with the mentor's own fence, as `WPCPM_Mentor_Provision::provision()`
	 * finds it today): the account stamped with the row's ID (`wpcpm_mentor_record_id`) first; where
	 * two accounts carry it, the one `find_by_record_id()` answers, and the row is listed
	 * `same_person`. Else, for an Active row only, the account of the row's address, lowercased and
	 * compared exactly, unless that account is stamped with another Mentors row. An Inactive row is
	 * found by its stamp only, since provisioning only ever sees Active rows; with no stamped account
	 * it is held by its address and nothing is listed. The fence is provisioning's claimed-record
	 * check, not the students sync's `adoption_block()`: a mentor's account may hold any role, a
	 * student's among them, and that is not listed.
	 *
	 * **One account, one record.** When two rows lead to one account, the Active row keeps it, then
	 * the older by Airtable's created time, then the lower ID. Since an Inactive row is found by its
	 * stamp only and the fence refuses an account stamped with another row, two rows can share an
	 * account only when both are Active rows found by the address; the order still puts Active first.
	 * Every row refused an account is held by its address, with no account, and listed
	 * `same_person` with the other row. An Active row with neither an address nor an account is
	 * kept, held for no one, and listed `no_address`, not blocking.
	 *
	 * **The fields** are `mentor_fields()`'s. The Notes are `HELD` and never read. The hash of 4.9
	 * covers every field, the account included (item 16).
	 *
	 * @param array $records Record ID => Mentors record.
	 * @param array $context The context.
	 * @param array $plan    The plan.
	 */
	private static function plan_mentors( array $records, array $context, array &$plan ) {
		$by_stamp = isset( $context['by_mentor_stamp'] ) ? (array) $context['by_mentor_stamp'] : array();
		$shared   = isset( $context['shared_mentor_stamps'] ) ? (array) $context['shared_mentor_stamps'] : array();
		$by_email = isset( $context['by_email'] ) ? (array) $context['by_email'] : array();
		$accounts = isset( $context['accounts'] ) ? (array) $context['accounts'] : array();
		$columns  = self::COLUMNS['mentors'];
		$live     = isset( $context['record']['mentors'] ) && is_array( $context['record']['mentors'] ) ? $context['record']['mentors'] : array();
		$rows     = array(); // Key => the row's facts, in the read's order.

		foreach ( $records as $id => $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
			$key   = isset( $record['id'] ) ? (string) $record['id'] : (string) $id;
			$state = trim( self::text( $cells, $columns['status'] ) );

			if ( trim( $key ) !== $key || ! WPCPM_Airtable::is_record_id( $key ) ) {
				continue;
			}

			// A record follows a row that left (section 11, item 163): a row at a Status that makes no record, whose
			// key a live record holds, is planned as an Inactive row would be. With no live record, nothing; nor for a
			// row erased in Airtable, no cell the fill reads filled, which is listed gone and stays (items 138 and 139).
			if ( isset( self::MENTOR_STATES[ $state ] ) ) {
				$state = self::MENTOR_STATES[ $state ];
			} elseif ( isset( $live[ $key ] ) && is_array( $live[ $key ] ) && empty( $live[ $key ]['removed'] ) && self::has_read_cell( 'mentors', $cells, $context ) ) {
				$state = self::MENTOR_STATES['Inactive'];
			} else {
				continue;
			}
			$address = self::address( self::text( $cells, $columns['email'] ) );
			$user_id = 0;
			$others  = array(); // The other Mentors rows that keep this row's account.

			if ( isset( $by_stamp[ $key ] ) ) {
				$user_id = (int) $by_stamp[ $key ];
			} elseif ( 'active' === $state && '' !== $address && isset( $by_email[ $address ] ) ) {
				$found   = (int) $by_email[ $address ];
				$claimed = isset( $accounts[ $found ]['mentor_stamp'] ) ? (string) $accounts[ $found ]['mentor_stamp'] : '';

				if ( '' === $claimed || $claimed === $key ) {
					$user_id = $found;
				} else {
					$others[] = $claimed;
				}
			}

			$rows[ $key ] = array(
				'state'   => $state,
				'address' => $address,
				'user_id' => $user_id,
				'others'  => $others,
				'shared'  => isset( $shared[ $key ] ),
				'created' => isset( $record['createdTime'] ) ? (string) $record['createdTime'] : '',
				'cells'   => $cells,
			);
		}

		// One account, one record: the Active row keeps it, then the older, then the lower ID.
		$by_user = array();
		foreach ( $rows as $key => $row ) {
			if ( 0 !== $row['user_id'] ) {
				$by_user[ $row['user_id'] ][] = (string) $key;
			}
		}

		foreach ( $by_user as $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}

			usort(
				$keys,
				static function ( $a, $b ) use ( $rows ) {
					return array( 'active' === $rows[ $a ]['state'] ? 0 : 1, $rows[ $a ]['created'], $a ) <=> array( 'active' === $rows[ $b ]['state'] ? 0 : 1, $rows[ $b ]['created'], $b );
				}
			);

			foreach ( array_slice( $keys, 1 ) as $key ) {
				$rows[ $key ]['user_id']  = 0;
				$rows[ $key ]['others'][] = $keys[0];
			}
		}

		$states = array_fill_keys( array_values( self::MENTOR_STATES ), 0 );

		foreach ( $rows as $key => $row ) {
			$key = (string) $key;

			if ( ! empty( $row['others'] ) ) {
				self::problem( $plan, self::CASE_SAME_PERSON, false, $row['address'], array_merge( array( $key ), $row['others'] ), $context, 'same_person_mentor' );
			}

			if ( $row['shared'] && 0 !== $row['user_id'] ) {
				self::problem( $plan, self::CASE_SAME_PERSON, false, $row['address'], array( $key ), $context, 'same_person_mentor_stamp' );
			}

			if ( 'active' === $row['state'] && '' === $row['address'] && 0 === $row['user_id'] ) {
				self::problem( $plan, self::CASE_NO_ADDRESS, false, '', array( $key ), $context, 'no_address_mentor' );
			}

			$fields = self::mentor_fields( $key, $row, $context );

			++$states[ $fields['state'] ];

			$plan['mentors'][ $key ] = array(
				'fields'  => $fields,
				'hash'    => self::hash( $fields, '', '', $context ),
				'user_id' => $fields['user_id'],
			);
		}

		$plan['counts']['mentors_by_state'] = array_filter( $states );
	}

	/**
	 * One mentor record's fields, every field `WPCPM_Mentor_Records::fill()` takes but `source`
	 * (design 3.5, section 11, items 27, 77, 86 and 96): the name, the address lowercased, the
	 * profile as typed; the country as one value, every linked country's name through `$context['links']`
	 * joined by ", " where all resolve, else the first linked country's record ID (`country()`, item
	 * 122); the languages as names, an ID the map does not hold
	 * kept; the expertise as its choices; `sponsorship` and `answers` each a map of column name to
	 * cell text, non-empty cells only; the hours as text; `since`, a Unix time, the account's
	 * activation stamp when it has one, else the row's created time; `application`, the post ID of
	 * the application at the row's own address, trimmed and lowercased, else 0; `airtable`, the
	 * Mentors record ID.
	 *
	 * @param string $key     The Mentors record ID.
	 * @param array  $row     The row's facts, as `plan_mentors()` keeps them.
	 * @param array  $context The context.
	 * @return array
	 */
	private static function mentor_fields( $key, array $row, array $context ) {
		$cells     = $row['cells'];
		$columns   = self::COLUMNS['mentors'];
		$names     = isset( $context['links'] ) ? (array) $context['links'] : array();
		$activated = 0 !== $row['user_id'] && isset( $context['accounts'][ $row['user_id'] ]['activated_at'] ) ? (int) $context['accounts'][ $row['user_id'] ]['activated_at'] : 0;
		$created   = '' !== $row['created'] ? strtotime( $row['created'] ) : false;
		$apps      = isset( $context['applications'] ) ? (array) $context['applications'] : array();

		$expertise = isset( $cells[ $columns['expertise'] ] ) ? $cells[ $columns['expertise'] ] : array();
		$expertise = is_array( $expertise ) ? $expertise : array( $expertise );
		$expertise = array_values( array_filter( array_map( 'trim', array_map( array( 'WPCPM_Airtable', 'flatten' ), $expertise ) ), array( self::class, 'filled' ) ) );

		$sponsorship = array();
		$answers     = array();

		foreach ( array( 'sponsored', 'sponsor_company', 'sponsor_name', 'sponsor_list' ) as $field ) {
			$text = self::text( $cells, $columns[ $field ] );

			if ( '' !== trim( $text ) ) {
				$sponsorship[ $columns[ $field ] ] = $text;
			}
		}

		foreach ( array( 'teacher', 'anything_else', 'gpl', 'privacy' ) as $field ) {
			$text = self::text( $cells, $columns[ $field ] );

			if ( '' !== trim( $text ) ) {
				$answers[ $columns[ $field ] ] = $text;
			}
		}

		return array(
			'key'         => $key,
			'user_id'     => (int) $row['user_id'],
			'state'       => $row['state'],
			'name'        => trim( self::text( $cells, $columns['name'] ) ),
			'email'       => $row['address'],
			'profile'     => trim( self::text( $cells, $columns['profile'] ) ),
			'country'     => self::country( isset( $cells[ $columns['country'] ] ) ? $cells[ $columns['country'] ] : null, $names ),
			'languages'   => self::linked_names( isset( $cells[ $columns['languages'] ] ) ? $cells[ $columns['languages'] ] : null, $names ),
			'expertise'   => $expertise,
			'sponsorship' => $sponsorship,
			'hours'       => trim( self::text( $cells, $columns['hours'] ) ),
			'answers'     => $answers,
			'application' => '' !== $row['address'] && isset( $apps[ $row['address'] ] ) ? (int) $apps[ $row['address'] ] : 0,
			'help_desk'   => trim( self::text( $cells, $columns['help_desk'] ) ),
			'since'       => $activated > 0 ? $activated : ( false === $created ? 0 : (int) $created ),
			'airtable'    => $key,
		);
	}

	/**
	 * A mentor's country as today's directory shows it (section 11, item 122): every linked country's name, joined by
	 * ", ", where the map resolves them all; else the first linked country's record ID. A cell that is text keeps its
	 * first part.
	 *
	 * @param mixed $value The Country cell.
	 * @param array $names Record ID => name.
	 * @return string
	 */
	private static function country( $value, array $names ) {
		$ids = array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', WPCPM_Airtable::link_ids( $value ) ) ), array( self::class, 'filled' ) ) ) );

		if ( empty( $ids ) ) {
			return (string) current( array_merge( self::linked_names( $value, $names ), array( '' ) ) );
		}

		$found = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $names[ $id ] ) || '' === trim( (string) $names[ $id ] ) ) {
				return $ids[0];
			}

			$found[] = trim( (string) $names[ $id ] );
		}

		return implode( ', ', array_values( array_unique( $found ) ) );
	}

	/**
	 * A linked cell's values as names, each once, in the cell's order: a record ID by its name
	 * through the map, kept as it is where the map does not hold it (section 11, items 86 and 96);
	 * a cell that is text, its parts between commas.
	 *
	 * @param mixed $value The cell.
	 * @param array $names Record ID => name.
	 * @return string[]
	 */
	private static function linked_names( $value, array $names ) {
		$ids   = WPCPM_Airtable::link_ids( $value );
		$parts = ! empty( $ids ) ? $ids : explode( ',', WPCPM_Airtable::flatten( $value ) );
		$out   = array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			$part = isset( $names[ $part ] ) && '' !== trim( (string) $names[ $part ] ) ? trim( (string) $names[ $part ] ) : $part;

			if ( '' !== $part && ! in_array( $part, $out, true ) ) {
				$out[] = $part;
			}
		}

		return $out;
	}

	/**
	 * Each address's Feedback Courses, the oldest row first (Airtable's created time, then the
	 * record ID): the second fallback of the track (rule 3).
	 *
	 * @param array $records Record ID => Feedback record.
	 * @return array<string, string[]> Address, lowercased => Courses.
	 */
	private static function feedback_courses( array $records ) {
		$rows = array();

		foreach ( $records as $id => $record ) {
			$cells   = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
			$address = self::address( self::text( $cells, self::COLUMNS['feedback']['email'] ) );
			$course  = trim( self::text( $cells, self::COLUMNS['feedback']['course'] ) );

			if ( '' === $address || '' === $course ) {
				continue;
			}

			$rows[] = array(
				'created' => isset( $record['createdTime'] ) ? (string) $record['createdTime'] : '',
				'id'      => isset( $record['id'] ) ? (string) $record['id'] : (string) $id,
				'address' => $address,
				'course'  => $course,
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $a['created'], $a['id'] ) <=> array( $b['created'], $b['id'] );
			}
		);

		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['address'] ][] = $row['course'];
		}

		return $out;
	}

	/**
	 * The cells the pairing and the account finding read, for each row of one table.
	 *
	 * @param array  $records Record ID => Airtable record.
	 * @param string $table   `students` or `reports`.
	 * @param array  $context The context, for each Status's state and track.
	 * @return array<string, array> Record ID => id, table, address, person, name, username, institution, status (the raw Status, trimmed), state, track, start, links, cells, created.
	 */
	private static function read_rows( array $records, $table, array $context ) {
		$columns  = self::COLUMNS[ $table ];
		$statuses = isset( $context['statuses'] ) ? (array) $context['statuses'] : array();
		$out      = array();

		foreach ( $records as $id => $record ) {
			$cells = isset( $record['fields'] ) && is_array( $record['fields'] ) ? $record['fields'] : array();
			$id    = isset( $record['id'] ) ? (string) $record['id'] : (string) $id;

			// A row with no cell the fill reads filled, a row erased in Airtable, is set aside as a Duplicated row is
			// (design 6.1; A15b, fix round 1): it never pairs, makes no enrollment and raises no case, and a link that
			// names it is not followed. A record that held only such rows is listed gone after a complete read.
			if ( ! self::has_read_cell( $table, $cells, $context ) ) {
				continue;
			}

			$address = self::address( self::text( $cells, $columns['email'] ) );
			$status  = trim( self::text( $cells, $columns['status'] ) );

			// A Duplicated row is set aside before the pairing (section 11, item 93): it never
			// pairs, makes no enrollment, and a link that names it is not followed.
			if ( isset( $statuses[ $status ]['state'] ) && WPCPM_Enrollment_States::ARCHIVED === $statuses[ $status ]['state'] ) {
				continue;
			}

			$institution = WPCPM_Airtable::link_ids( isset( $cells[ $columns['institution'] ] ) ? $cells[ $columns['institution'] ] : null );

			$out[ $id ] = array(
				'id'          => $id,
				'table'       => $table,
				'address'     => $address,
				// A row with no address joins nobody by address: it is a person of its own.
				'person'      => '' !== $address ? $address : 'row:' . $id,
				'name'        => self::lower( trim( preg_replace( '/\s+/u', ' ', self::text( $cells, $columns['name'] ) ) ) ),
				'username'    => WPCPM_Mentors_Sync::typed_username( self::text( $cells, $columns['username'] ) ),
				'institution' => isset( $institution[0] ) ? (string) $institution[0] : '',
				'status'      => $status,
				'state'       => isset( $statuses[ $status ]['state'] ) ? (string) $statuses[ $status ]['state'] : '',
				'track'       => isset( $statuses[ $status ]['track'] ) ? (string) $statuses[ $status ]['track'] : '',
				'start'       => self::day( self::text( $cells, $columns['start'] ) ),
				'links'       => isset( $columns['reports_link'], $cells[ $columns['reports_link'] ] ) ? WPCPM_Airtable::link_ids( $cells[ $columns['reports_link'] ] ) : array(),
				// The row as read, for the fields plan task A14a places: never handed on whole.
				'cells'       => $cells,
				'created'     => isset( $record['createdTime'] ) ? (string) $record['createdTime'] : '',
			);
		}

		return $out;
	}

	/**
	 * Pair the Students rows with the report rows (design 3.2, rules 6 and 7 of plan task A13).
	 *
	 * Step 1, the link: a Students row whose link names exactly one row of the read pairs with it.
	 * Two Students rows naming one report row, or one naming two, cannot be paired. A link to a row
	 * the read does not hold is no link here (plan task A14a lists it as a broken link), and the
	 * Students row goes on to step 2. A link to a row of another address is followed only when both
	 * rows are on one account; otherwise it is no link here either, and the two rows are listed
	 * `link_other_address`, blocking (section 11, item 162). Ties that share a row are one
	 * `cannot_pair`, each row counted once (item 164).
	 *
	 * Step 2, the address: the rows left, address by address, through `choose()`; then, when one
	 * Students row and one report row of the address are still left, the two pair by the address
	 * alone (`paired_address`). Step 3: a row left after both is an enrollment of its own.
	 *
	 * The check: for each pair made by the link, the address join over every row of the Students
	 * row's address, as if no link existed. A definite other choice is a disagreement; a tie, or no
	 * choice, is not, since the link is how a tie is settled.
	 *
	 * @param array $students Students rows, as `read_rows()` answers.
	 * @param array $reports  Report rows, likewise.
	 * @param array $context  The context, for the notes.
	 * @param array $plan     The plan, for the problems and the counts.
	 * @return array[] Units: each `students` (a row or null), `reports` (a row or null), `by`, `address`, `person`, `links`.
	 */
	private static function pair( array $students, array $reports, array $context, array &$plan ) {
		$units  = array();
		$taken  = array(); // Report row ID => true, once a unit holds it or a tie lists it.
		$linked = array(); // Students row ID => the report row its link names.
		$ties   = array(); // Address => record IDs that cannot be paired.
		$other  = array(); // "who, Students ID, report ID" => the link not followed across two addresses.
		$follow = array(); // Students row ID => the links followed.

		// A link across two addresses is followed only within one account (section 11, item 162): each row's account
		// as `find_account()` finds one, the same and not zero for both. A row with no address is across none.
		foreach ( $students as $sid => $s ) {
			$follow[ $sid ] = array();

			foreach ( $s['links'] as $rid ) {
				$rid = (string) $rid;

				if ( isset( $reports[ $rid ] ) && '' !== $s['address'] && '' !== $reports[ $rid ]['address'] && $s['address'] !== $reports[ $rid ]['address'] ) {
					$one = self::find_account( self::unit( $s, null, '' ), $context )['user_id'];
					$two = self::find_account( self::unit( null, $reports[ $rid ], '' ), $context )['user_id'];

					if ( 0 === $one || $one !== $two ) {
						$who = self::tie_key( array( $s['person'], $reports[ $rid ]['person'] ) );

						$other[ $who . "\0" . $sid . "\0" . $rid ] = array( $who, (string) $sid, $rid );
						continue;
					}
				}

				$follow[ $sid ][] = $rid;
			}
		}

		// Step 1: the links.
		$named = array();

		foreach ( $students as $sid => $s ) {
			$held = array_values( array_intersect( $follow[ $sid ], array_map( 'strval', array_keys( $reports ) ) ) );

			if ( count( $held ) > 1 ) {
				$key          = self::tie_key( array( $s['person'] ) );
				$ties[ $key ] = array_merge( isset( $ties[ $key ] ) ? $ties[ $key ] : array(), array( $sid ), $held );
				foreach ( $held as $rid ) {
					$taken[ $rid ] = true;
				}
				continue;
			}

			if ( 1 === count( $held ) ) {
				$named[ $held[0] ][] = $sid;
			}
		}

		foreach ( $named as $rid => $sids ) {
			if ( count( $sids ) > 1 || isset( $taken[ $rid ] ) ) {
				$persons = array();
				foreach ( $sids as $sid ) {
					$persons[] = $students[ $sid ]['person'];
				}

				$key           = self::tie_key( $persons );
				$ties[ $key ]  = array_merge( isset( $ties[ $key ] ) ? $ties[ $key ] : array(), $sids, array( $rid ) );
				$taken[ $rid ] = true;
				continue;
			}

			$linked[ $sids[0] ] = $rid;
			$taken[ $rid ]      = true;
		}

		$tied_students = array();
		foreach ( $ties as $ids ) {
			foreach ( $ids as $id ) {
				$tied_students[ $id ] = true;
			}
		}

		// Step 2: the address join of the rows left, by address.
		$by_address = array();

		foreach ( $students as $sid => $s ) {
			if ( ! isset( $linked[ $sid ] ) && ! isset( $tied_students[ $sid ] ) && 0 !== strpos( $s['person'], 'row:' ) ) {
				$by_address[ $s['person'] ]['students'][ $sid ] = $s;
			}
		}

		foreach ( $reports as $rid => $r ) {
			if ( ! isset( $taken[ $rid ] ) && 0 !== strpos( $r['person'], 'row:' ) ) {
				$by_address[ $r['person'] ]['reports'][ $rid ] = $r;
			}
		}

		// The persons a tie of the link step reaches: an address that holds a tie pairs nothing by
		// the address alone (section 11, item 25).
		$tie_persons = array();
		foreach ( $ties as $ids ) {
			foreach ( $ids as $id ) {
				$row = isset( $students[ $id ] ) ? $students[ $id ] : ( isset( $reports[ $id ] ) ? $reports[ $id ] : null );

				if ( null !== $row ) {
					$tie_persons[ $row['person'] ] = true;
				}
			}
		}

		$chosen = array(); // Students row ID => array( report row ID, how ).

		foreach ( $by_address as $person => $group ) {
			$join = self::join(
				isset( $group['students'] ) ? $group['students'] : array(),
				isset( $group['reports'] ) ? $group['reports'] : array()
			);

			foreach ( $join['pairs'] as $sid => $pair ) {
				$chosen[ $sid ]           = $pair;
				$taken[ $pair['report'] ] = true;
			}

			if ( ! empty( $join['tied'] ) ) {
				$ties[ $person ] = array_merge( isset( $ties[ $person ] ) ? $ties[ $person ] : array(), $join['tied'] );
				foreach ( $join['tied'] as $id ) {
					$taken[ $id ]         = true;
					$tied_students[ $id ] = true;
				}
			}

			// One Students row and one report row left at the address pair by the address: they
			// share nothing else, but Airtable made the one from the other, and two enrollments
			// would hide the disagreement of the two tables that A14a lists. Not at an address
			// that holds a tie: which row the tie's rows were made from is not known, so the two
			// left could belong to them.
			if ( ! empty( $join['tied'] ) || isset( $tie_persons[ $person ] ) ) {
				continue;
			}

			$left_students = array_diff_key( isset( $group['students'] ) ? $group['students'] : array(), $join['pairs'], $tied_students );
			$left_reports  = array_diff_key( isset( $group['reports'] ) ? $group['reports'] : array(), $taken );

			if ( 1 === count( $left_students ) && 1 === count( $left_reports ) ) {
				$rid = (string) key( $left_reports );

				$sid = (string) key( $left_students );

				$chosen[ $sid ] = array(
					'report' => $rid,
					'by'     => 'address',
				);
				$taken[ $rid ]  = true;
			}
		}

		// The units, in the read's order of the Students rows, then the report rows left.
		foreach ( $students as $sid => $s ) {
			if ( isset( $tied_students[ $sid ] ) ) {
				continue;
			}

			if ( isset( $linked[ $sid ] ) ) {
				$units[] = self::unit( $s, $reports[ $linked[ $sid ] ], 'link' );
				self::check_link( $s, $linked[ $sid ], $reports, $context, $plan );
				continue;
			}

			if ( isset( $chosen[ $sid ] ) ) {
				$units[] = self::unit( $s, $reports[ $chosen[ $sid ]['report'] ], $chosen[ $sid ]['by'] );
				continue;
			}

			$units[] = self::unit( $s, null, '' );
		}

		foreach ( $reports as $rid => $r ) {
			if ( ! isset( $taken[ $rid ] ) ) {
				$units[] = self::unit( null, $r, '' );
			}
		}

		foreach ( $units as $unit ) {
			if ( isset( self::PAIRED_BY[ $unit['by'] ] ) ) {
				++$plan['counts'][ self::PAIRED_BY[ $unit['by'] ] ];
			} elseif ( null === $unit['reports'] ) {
				++$plan['counts']['students_alone'];
			} else {
				++$plan['counts']['reports_alone'];
			}
		}

		// Ties that share a row are one problem, and each row is counted once (section 11, item 164): two ties of
		// the link step under two addresses could hold one report row.
		$merged = array(); // Index => array( 'persons' => the addresses or row keys, 'ids' => record IDs ).

		foreach ( $ties as $person => $ids ) {
			$persons = explode( ', ', (string) $person );
			$ids     = array_values( array_unique( array_map( 'strval', $ids ) ) );

			foreach ( $merged as $index => $tie ) {
				if ( array() !== array_intersect( $tie['ids'], $ids ) ) {
					$persons = array_merge( $persons, $tie['persons'] );
					$ids     = array_values( array_unique( array_merge( $tie['ids'], $ids ) ) );
					unset( $merged[ $index ] );
				}
			}

			$merged[] = array(
				'persons' => $persons,
				'ids'     => $ids,
			);
		}

		$listed = array(); // Who => record IDs.

		foreach ( $merged as $tie ) {
			$persons = array_values( array_unique( $tie['persons'] ) );
			sort( $persons, SORT_STRING );

			$key = self::tie_key( $persons );

			$listed[ $key ] = array_values( array_unique( array_merge( isset( $listed[ $key ] ) ? $listed[ $key ] : array(), $tie['ids'] ) ) );
		}

		ksort( $listed, SORT_STRING );

		foreach ( $listed as $person => $ids ) {
			$ids = self::in_table_order( $ids, $students, $reports );
			$who = 0 === strpos( (string) $person, 'row:' ) ? '' : (string) $person;

			$plan['counts']['unpaired'] += count( $ids );
			self::problem( $plan, self::CASE_UNPAIRED, true, $who, $ids, $context );
		}

		// The links not followed across two addresses: one blocking row each, its two rows (item 162).
		ksort( $other, SORT_STRING );

		foreach ( $other as $link ) {
			self::problem( $plan, self::CASE_LINK_OTHER_ADDRESS, true, $link[0], self::in_table_order( array( $link[1], $link[2] ), $students, $reports ), $context );
		}

		return $units;
	}

	/**
	 * The key a tie is listed under: its addresses in byte order, joined, so the read's order
	 * cannot change it; a row with no address is listed under its own record ID.
	 *
	 * @param string[] $persons The persons of the tied rows.
	 * @return string
	 */
	private static function tie_key( array $persons ) {
		$addresses = array_values(
			array_unique(
				array_filter(
					$persons,
					static function ( $person ) {
						return 0 !== strpos( $person, 'row:' );
					}
				)
			)
		);

		if ( empty( $addresses ) ) {
			return (string) $persons[0];
		}

		sort( $addresses, SORT_STRING );

		return implode( ', ', $addresses );
	}

	/**
	 * The address join of one address's rows: each Students row's choice through `choose()`, and the
	 * rows that cannot be paired.
	 *
	 * A Students row whose choice is a tie, two Students rows that choose one report row, and any
	 * row a tie reaches, cannot be paired: none of them is placed.
	 *
	 * @param array $students Students rows of one address.
	 * @param array $reports  Report rows of one address.
	 * @return array array( 'pairs' => Students row ID => array( report, by ), 'tied' => record IDs ).
	 */
	private static function join( array $students, array $reports ) {
		$choices = array();
		$tied    = array();

		foreach ( $students as $sid => $s ) {
			$choice = self::choose( $s, $reports );

			if ( count( $choice['rows'] ) > 1 ) {
				$tied[ $sid ] = true;
				foreach ( $choice['rows'] as $rid ) {
					$tied[ $rid ] = true;
				}
				continue;
			}

			if ( 1 === count( $choice['rows'] ) ) {
				$choices[ $sid ] = array(
					'report' => $choice['rows'][0],
					'by'     => $choice['by'],
				);
			}
		}

		// Two Students rows that match one report row.
		$by_report = array();
		foreach ( $choices as $sid => $choice ) {
			$by_report[ $choice['report'] ][] = $sid;
		}

		foreach ( $by_report as $rid => $sids ) {
			if ( count( $sids ) > 1 ) {
				$tied[ $rid ] = true;
				foreach ( $sids as $sid ) {
					$tied[ $sid ] = true;
				}
			}
		}

		// A pair whose report row a tie reaches is part of that tie.
		$pairs = array();
		foreach ( $choices as $sid => $choice ) {
			if ( isset( $tied[ $choice['report'] ] ) ) {
				$tied[ $sid ] = true;
				continue;
			}

			$pairs[ $sid ] = $choice;
		}

		return array(
			'pairs' => $pairs,
			'tied'  => array_map( 'strval', array_keys( $tied ) ),
		);
	}

	/**
	 * One Students row's choice among the report rows of its address.
	 *
	 * Each step narrows the candidates when at least one keeps up: the same state, then the same
	 * track, then the nearest start date within `PAIR_DAYS`. One candidate left after a step that
	 * narrowed is the choice; more than one is a tie; a step that keeps none leaves the candidates
	 * as they were. With no step narrowing at all, the row has no choice: a Students row and a
	 * report row that share nothing but the address are two enrollments.
	 *
	 * @param array $s       A Students row.
	 * @param array $reports The report rows of its address.
	 * @return array array( 'rows' => report row IDs, 'by' => status|track|date|'' ).
	 */
	private static function choose( array $s, array $reports ) {
		$candidates = $reports;
		$by         = '';

		if ( empty( $candidates ) ) {
			return array(
				'rows' => array(),
				'by'   => '',
			);
		}

		$same = array_filter(
			$candidates,
			static function ( $r ) use ( $s ) {
				return self::same_state( $s, $r );
			}
		);

		if ( ! empty( $same ) ) {
			$candidates = $same;
			$by         = 'status';
		}

		if ( count( $candidates ) > 1 || '' === $by ) {
			$same = array_filter(
				$candidates,
				static function ( $r ) use ( $s ) {
					return '' !== $s['track'] && $s['track'] === $r['track'];
				}
			);

			if ( ! empty( $same ) ) {
				$candidates = $same;
				$by         = 'track';
			}
		}

		if ( count( $candidates ) > 1 || '' === $by ) {
			$near = array();

			foreach ( $candidates as $rid => $r ) {
				if ( null !== $s['start'] && null !== $r['start'] && abs( $s['start'] - $r['start'] ) <= self::PAIR_DAYS ) {
					$near[ $rid ] = abs( $s['start'] - $r['start'] );
				}
			}

			if ( ! empty( $near ) ) {
				$nearest    = min( $near );
				$candidates = array_intersect_key( $candidates, array_flip( array_keys( $near, $nearest, true ) ) );
				$by         = 'date';
			}
		}

		if ( '' === $by ) {
			return array(
				'rows' => array(),
				'by'   => '',
			);
		}

		return array(
			'rows' => array_map( 'strval', array_keys( $candidates ) ),
			'by'   => 1 === count( $candidates ) ? $by : '',
		);
	}

	/**
	 * Whether a Students row and a report row are in the same state: the Students row's Pending
	 * graduation counts as the report row's track, since Airtable keeps the track status on the
	 * report row while the Students row waits for graduation.
	 *
	 * @param array $s A Students row.
	 * @param array $r A report row.
	 * @return bool
	 */
	private static function same_state( array $s, array $r ) {
		if ( '' === $s['state'] || '' === $r['state'] ) {
			return false;
		}

		if ( WPCPM_Enrollment_States::PENDING === $s['state'] && WPCPM_Enrollment_States::ENROLLED === $r['state'] && '' !== $r['track'] ) {
			return true;
		}

		return $s['state'] === $r['state'];
	}

	/**
	 * Check one pair made by the link against the address join's own choice (rule 7).
	 *
	 * @param array  $s       The Students row.
	 * @param string $rid     The report row its link names.
	 * @param array  $reports Every report row.
	 * @param array  $context The context, for the notes.
	 * @param array  $plan    The plan.
	 */
	private static function check_link( array $s, $rid, array $reports, array $context, array &$plan ) {
		if ( 0 === strpos( $s['person'], 'row:' ) ) {
			return;
		}

		$same = array_filter(
			$reports,
			static function ( $r ) use ( $s ) {
				return $r['person'] === $s['person'];
			}
		);

		$choice = self::choose( $s, $same );

		if ( 1 !== count( $choice['rows'] ) || $choice['rows'][0] === $rid ) {
			return;
		}

		++$plan['counts']['link_disagrees'];
		self::problem( $plan, self::CASE_LINK_DISAGREES, true, $s['address'], array( $s['id'], $rid, $choice['rows'][0] ), $context );
	}

	/**
	 * Two addresses that look like one person (rule 3), and one address with two WordPress.org
	 * usernames (rule 4): both Good to know, and neither changes where a row is placed.
	 *
	 * @param array $students Students rows.
	 * @param array $reports  Report rows.
	 * @param array $context  The context, for the notes.
	 * @param array $plan     The plan.
	 */
	private static function look_alike( array $students, array $reports, array $context, array &$plan ) {
		$rows      = array_merge( array_values( $students ), array_values( $reports ) );
		$records   = array(); // Address => record IDs.
		$usernames = array(); // Address => usernames.
		$by_user   = array(); // Username => addresses.
		$by_name   = array(); // Name and school => addresses.

		foreach ( $rows as $row ) {
			if ( '' === $row['address'] ) {
				continue;
			}

			$records[ $row['address'] ][] = $row['id'];

			if ( '' !== $row['username'] ) {
				$usernames[ $row['address'] ][ $row['username'] ] = true;
				$by_user[ $row['username'] ][ $row['address'] ]   = true;
			}

			if ( '' !== $row['name'] && '' !== $row['institution'] ) {
				$by_name[ $row['name'] . "\0" . $row['institution'] ][ $row['address'] ] = true;
			}
		}

		$sets = array();
		foreach ( array_merge( array_values( $by_user ), array_values( $by_name ) ) as $addresses ) {
			if ( count( $addresses ) > 1 ) {
				$addresses = array_keys( $addresses );
				sort( $addresses, SORT_STRING );
				$sets[ implode( ', ', $addresses ) ] = $addresses;
			}
		}

		ksort( $sets, SORT_STRING );

		foreach ( $sets as $who => $addresses ) {
			$ids = array();
			foreach ( $addresses as $address ) {
				$ids = array_merge( $ids, $records[ $address ] );
			}

			self::problem( $plan, self::CASE_SAME_PERSON, false, $who, self::in_table_order( $ids, $students, $reports ), $context );
		}

		ksort( $usernames, SORT_STRING );

		foreach ( $usernames as $address => $names ) {
			if ( count( $names ) > 1 ) {
				self::problem( $plan, self::CASE_TWO_USERNAMES, false, $address, self::in_table_order( $records[ $address ], $students, $reports ), $context );
			}
		}
	}

	/**
	 * The account a unit's rows belong to (rules 1, 2 and 5).
	 *
	 * @param array $unit    A unit of `pair()`.
	 * @param array $context The context.
	 * @return array array( 'user_id' => int, 'by' => 'stamp'|'address'|'blocked'|'', 'shared' => bool, true when two
	 *               accounts carry one row's record ID, 'split' => bool, true when the pair's two rows are stamped to
	 *               two accounts ).
	 */
	private static function find_account( array $unit, array $context ) {
		$by_stamp = isset( $context['by_stamp'] ) ? (array) $context['by_stamp'] : array();
		$by_email = isset( $context['by_email'] ) ? (array) $context['by_email'] : array();
		$shared   = isset( $context['shared_stamps'] ) ? (array) $context['shared_stamps'] : array();

		// The silent picks, listed: a record ID more than one account carries (the lowest ID, the
		// older account, is used), and a pair whose two rows are stamped to two accounts (the
		// report row's is used).
		$is_shared = false;
		foreach ( array( $unit['reports'], $unit['students'] ) as $row ) {
			if ( null !== $row && isset( $shared[ $row['id'] ] ) ) {
				$is_shared = true;
			}
		}

		$is_split = null !== $unit['reports'] && null !== $unit['students']
			&& isset( $by_stamp[ $unit['reports']['id'] ], $by_stamp[ $unit['students']['id'] ] )
			&& (int) $by_stamp[ $unit['reports']['id'] ] !== (int) $by_stamp[ $unit['students']['id'] ];

		foreach ( array( $unit['reports'], $unit['students'] ) as $row ) {
			if ( null !== $row && isset( $by_stamp[ $row['id'] ] ) ) {
				return array(
					'user_id' => (int) $by_stamp[ $row['id'] ],
					'by'      => 'stamp',
					'shared'  => $is_shared,
					'split'   => $is_split,
				);
			}
		}

		if ( '' !== $unit['address'] && isset( $by_email[ $unit['address'] ] ) ) {
			$user_id = (int) $by_email[ $unit['address'] ];
			$block   = isset( $context['accounts'][ $user_id ]['block'] ) ? (string) $context['accounts'][ $user_id ]['block'] : '';

			return array(
				'user_id' => '' === $block ? $user_id : 0,
				'by'      => '' === $block ? 'address' : 'blocked',
				'shared'  => false,
				'split'   => false,
			);
		}

		return array(
			'user_id' => 0,
			'by'      => '',
			'shared'  => false,
			'split'   => false,
		);
	}

	/**
	 * One unit mapped to an enrollment, with the cases it raises (plan task A14a, rules 1 to 7).
	 *
	 * **The state** (rule 1): the Students Reports Status governs, except the Students row's Pending
	 * graduation, which governs over every report row but a graduate's; beside a Graduate it is
	 * stale, the report row governs, and the pair is `status_disagree` with a sentence of its own,
	 * not blocking (section 11, items 91 and 99). A governing Status no state holds is `unknown_status`, blocking, and
	 * nothing is placed (rule 2; a Duplicated row never reaches here, item 93). When the
	 * two rows' states differ, or both are Enrolled on two tracks, `status_disagree`: blocking when
	 * one is current and the other closed, else not; it is placed with the governing Status either
	 * way (section 11, item 82).
	 *
	 * **The track** (rule 3): the governing Status's track; else the other row's track (item 91),
	 * so the Students row's Pending graduation takes the report row's; then the account's course, the address's Feedback
	 * Course, the Students Requested track, each only when it names a live track; else none. The
	 * raw governing Status is kept in `status` whatever the track (items 62 and 81).
	 *
	 * **The fields** (rule 6, items 69 and 84): the name, the address and the username from the
	 * report row first; the start, the end, the school and the tutor from the Students row first;
	 * `answers`, `registration` and `alumni` map each column name to its text, non-empty cells
	 * only. With the privacy tools loaded, `access` comes from the Students row. `files`,
	 * `graduates_on`, `mailed` and `source` are not planned here. The certificate code is sealed by
	 * `$seal` into `graduation`; with no sealer, or one that fails, it is left out and `held` says so.
	 *
	 * **A link that is gone** (rule 7, item 80): a school the site's list does not hold, and a
	 * Students Reports link to a row the read does not hold, leave the field empty and keep the old
	 * ID in the `broken_link` case's records, never on the record.
	 *
	 * @param array         $unit     A unit of `pair()`.
	 * @param int           $user_id  The account, 0 for a person held by address.
	 * @param array         $context  The context.
	 * @param callable|null $seal     The sealer.
	 * @param array         $courses  Address => Feedback Courses, oldest first.
	 * @param string[]      $read_ids Every report row ID of the read, the set-aside ones among them, for the links that are gone.
	 * @return array array( 'fields' => array|null, 'cases' => array[], 'held' => bool, 'column' => string, 'print' => string,
	 *               'disagree' => array|null ), `print` being the sealed code's keyed fingerprint, '' for none, and
	 *               `disagree` the pair's `institution_disagree` case, listed only when the unit is placed (item 179).
	 */
	private static function enrollment( array $unit, $user_id, array $context, $seal, array $courses, array $read_ids ) {
		$s       = $unit['students'];
		$r       = $unit['reports'];
		$who     = $unit['address'];
		$records = self::unit_records( $unit );
		$out     = array(
			'fields'   => null,
			'cases'    => array(),
			'held'     => false,
			'column'   => '',
			'print'    => '',
			'disagree' => null,
		);

		// The Students row's Pending graduation governs, unless the report row says the student
		// graduated: then it is stale and the report row governs (section 11, items 91 and 99).
		// Beside any other report Status, an unknown one among them, it still governs (item 82).
		$pending     = null !== $s && WPCPM_Enrollment_States::PENDING === $s['state'];
		$stale       = $pending && null !== $r && WPCPM_Enrollment_States::GRADUATED === $r['state'];
		$by_students = null === $r || ( $pending && ! $stale );
		$govern      = $by_students ? $s : $r;
		$other       = $by_students ? $r : $s;
		$state       = $govern['state'];

		// ARCHIVED cannot reach here (read_rows() sets Duplicated rows aside); kept as a guard.
		if ( '' === $state || WPCPM_Enrollment_States::ARCHIVED === $state ) {
			$out['cases'][] = self::a_case( self::CASE_UNKNOWN_STATUS, true, $who, $records );
			return $out;
		}

		$current = in_array( $state, WPCPM_Enrollment_States::current_states(), true );

		if ( $stale ) {
			$out['cases'][] = self::a_case( self::CASE_STATUS_DISAGREE, false, $who, $records, 'status_disagree_pending' );
		} elseif ( null !== $other && self::disagree( $s, $r ) ) {
			$real   = in_array( $other['state'], array_merge( WPCPM_Enrollment_States::current_states(), WPCPM_Enrollment_States::closed_states() ), true );
			$blocks = $real && in_array( $other['state'], WPCPM_Enrollment_States::current_states(), true ) !== $current;

			$out['cases'][] = self::a_case( self::CASE_STATUS_DISAGREE, $blocks, $who, $records, $blocks ? 'status_disagree_blocks' : '' );
		}

		// The governing words; when both rows give one state and these are empty, the other
		// row's words, so "Interested" stays "Interested" (item 97).
		$words = $govern['status'];

		if ( '' === $words && null !== $other && $other['state'] === $state ) {
			$words = $other['status'];
		}

		$tracks = isset( $context['tracks'] ) ? (array) $context['tracks'] : array();
		$track  = $govern['track'];

		// When the governing Status names no track, the other row's track comes before the weaker
		// steps (item 91): the Students row's Pending graduation takes the report row's track.
		if ( '' === $track && null !== $other ) {
			$track = $other['track'];
		}

		if ( '' === $track && 0 !== (int) $user_id && isset( $context['accounts'][ (int) $user_id ]['course'] ) ) {
			$track = self::track_of( $context['accounts'][ (int) $user_id ]['course'], $tracks );
		}

		if ( '' === $track && isset( $courses[ $who ] ) ) {
			foreach ( $courses[ $who ] as $course ) {
				$track = self::track_of( $course, $tracks );

				if ( '' !== $track ) {
					break;
				}
			}
		}

		if ( '' === $track && null !== $s ) {
			$track = self::track_of( self::cell( $s, 'requested_track' ), $tracks );
		}

		// The school: the Students row's first, else the report row's; gone when the site's list
		// of institutions, while it holds any, does not hold it.
		$institution = '';
		$school_row  = null;
		foreach ( array( $s, $r ) as $row ) {
			if ( null === $row ) {
				continue;
			}

			$ids = WPCPM_Airtable::link_ids( isset( $row['cells'][ self::COLUMNS[ $row['table'] ]['institution'] ] ) ? $row['cells'][ self::COLUMNS[ $row['table'] ]['institution'] ] : null );

			if ( isset( $ids[0] ) && WPCPM_Airtable::is_record_id( $ids[0] ) ) {
				$institution = trim( (string) $ids[0] );
				$school_row  = $row;
				break;
			}
		}

		// Two rows, two schools (section 11, item 179): the Students row gives the school and the report row names
		// another. Compared with the school the rows give, before a gone one is left out, so two rows naming one gone
		// school agree. Listed by the caller once the unit is placed; nothing written changes.
		if ( null !== $r && null !== $school_row && 'students' === $school_row['table'] ) {
			$theirs = WPCPM_Airtable::link_ids( isset( $r['cells'][ self::COLUMNS['reports']['institution'] ] ) ? $r['cells'][ self::COLUMNS['reports']['institution'] ] : null );

			if ( isset( $theirs[0] ) && WPCPM_Airtable::is_record_id( $theirs[0] ) && trim( (string) $theirs[0] ) !== $institution ) {
				$out['disagree'] = self::a_case( self::CASE_INSTITUTION_DISAGREE, true, $who, array( $s['id'], $r['id'] ) );
			}
		}

		$known = isset( $context['institutions'] ) ? (array) $context['institutions'] : array();

		if ( '' !== $institution && ! empty( $known ) && ! in_array( $institution, $known, true ) ) {
			$out['cases'][] = self::a_case( self::CASE_BROKEN_LINK, false, $who, array( $school_row['id'], $institution ), 'broken_link_institution' );
			$institution    = '';
		}

		if ( null !== $s ) {
			$gone = array_values( array_diff( array_map( 'strval', $unit['links'] ), $read_ids ) );

			if ( ! empty( $gone ) ) {
				$out['cases'][] = self::a_case( self::CASE_BROKEN_LINK, false, $who, array_merge( array( $s['id'] ), $gone ) );
			}
		}

		$mentors = null !== $r ? WPCPM_Airtable::link_ids( isset( $r['cells'][ self::COLUMNS['reports']['mentor'] ] ) ? $r['cells'][ self::COLUMNS['reports']['mentor'] ] : null ) : array();
		$mentor  = isset( $mentors[0] ) && WPCPM_Airtable::is_record_id( $mentors[0] ) ? trim( (string) $mentors[0] ) : '';

		// More than one mentor on the row: the first is kept, and the row listed (section 11, item 86).
		if ( count( $mentors ) > 1 ) {
			$out['cases'][] = self::a_case( self::CASE_SEVERAL_MENTORS, false, $who, array( $r['id'] ) );
		}

		$official = null !== $s ? WPCPM_Airtable::link_ids( isset( $s['cells'][ self::COLUMNS['students']['tutors_official'] ] ) ? $s['cells'][ self::COLUMNS['students']['tutors_official'] ] : null ) : array();

		$start = self::cell( $s, 'start' );
		$end   = self::cell( $s, 'end' );

		// The certificate code: the first code column, by name, that holds one.
		$graduation = array(
			'date'      => self::cell( $r, 'graduation' ),
			'code_date' => self::cell( $r, 'code_date' ),
		);

		$codes = array(); // Column => code, of the columns that hold one, the first by name, case ignored.

		if ( null !== $r ) {
			$names = array_map( 'strval', array_keys( $r['cells'] ) );
			usort(
				$names,
				static function ( $a, $b ) {
					$order = strcasecmp( $a, $b );
					return 0 !== $order ? $order : strcmp( $a, $b );
				}
			);

			foreach ( $names as $name ) {
				$code = self::is_code_column( $name ) ? trim( self::text( $r['cells'], $name ) ) : '';

				if ( '' !== $code ) {
					$codes[ $name ] = $code;
				}
			}
		}

		if ( ! empty( $codes ) ) {
			$column = (string) key( $codes );
			$code   = (string) reset( $codes );
			$sealed = self::sealed( $code, $seal );

			// A code of another track than the enrollment's own, as a student who went on to a second track holds: the
			// graduation names the track the code is of, so it is not read as this track's. Named for a code held back
			// too: the stored one stays, and so must its track.
			$code_track = self::code_column_track( $column, $tracks );

			if ( '' !== $code_track && $code_track !== $track ) {
				$graduation['track'] = $code_track;
			}

			if ( null === $sealed ) {
				$out['held'] = true;
			} else {
				$graduation['code'] = $sealed;
				$out['column']      = $column;
				$out['print']       = self::fingerprint( $code, $context );
			}

			if ( count( $codes ) > 1 ) {
				$out['cases'][] = self::a_case( self::CASE_TWO_CODES, false, $who, array( $r['id'] ) );
			}
		}

		$students_id = null !== $s ? $s['id'] : '';
		$reports_id  = null !== $r ? $r['id'] : '';

		$out['fields'] = array(
			'key'          => '' !== $reports_id ? $reports_id : $students_id,
			'user_id'      => (int) $user_id,
			'name'         => self::first( trim( self::cell( $r, 'name' ) ), trim( self::cell( $s, 'name' ) ) ),
			'email'        => $who,
			'username'     => self::first( WPCPM_Mentors_Sync::wporg_username( self::cell( $r, 'username' ) ), WPCPM_Mentors_Sync::wporg_username( self::cell( $s, 'username' ) ) ),
			'track'        => $track,
			'status'       => $words,
			'state'        => $state,
			'current'      => $current ? '1' : '',
			// Design 3.2: an imported closed enrollment is closed from Enrolled, Spam from Waiting
			// for a decision, so it can be reopened (section 11, item 35).
			'closed_from'  => $current ? '' : ( WPCPM_Enrollment_States::SPAM === $state ? WPCPM_Enrollment_States::REGISTERED : WPCPM_Enrollment_States::ENROLLED ),
			'reason'       => trim( self::cell( $s, 'reason' ) ),
			'institution'  => $institution,
			'mentor'       => $mentor,
			'tutor'        => array(
				'name'     => trim( self::cell( $s, 'tutor' ) ),
				'email'    => trim( self::cell( $s, 'tutor_email' ) ),
				'official' => array_values( array_map( 'strval', $official ) ),
			),
			'start'        => '' !== trim( $start ) ? $start : self::cell( $r, 'start' ),
			'end'          => '' !== trim( $end ) ? $end : self::cell( $r, 'end' ),
			'hours'        => self::cell( $r, 'hours' ),
			'answers'      => self::answers( $r, $context ),
			'edited'       => self::cell( $r, 'edited' ),
			'registration' => self::registration( $s, $context ),
			'graduation'   => $graduation,
			'alumni'       => self::texts( $r, array( 'permanent_email', 'alumni_email', 'alumni_mentoring' ) ),
			'feedback'     => array(), // Plan task A14b places the Feedback row.
			'help_desk'    => self::cell( $s, 'help_desk' ),
			'airtable'     => array(
				'students' => $students_id,
				'reports'  => $reports_id,
				'feedback' => '',
			),
		);

		if ( self::held_on() ) {
			$out['fields']['access'] = null !== $s ? self::text( $s['cells'], 'Accessibility needs' ) : '';
		}

		return $out;
	}

	/**
	 * Whether a pair's two rows disagree on the Status: their states differ (the Students row's
	 * Pending graduation counting as the report row's track), or both are Enrolled on two tracks.
	 *
	 * @param array $s The Students row.
	 * @param array $r The report row.
	 * @return bool
	 */
	private static function disagree( array $s, array $r ) {
		if ( ! self::same_state( $s, $r ) ) {
			return true;
		}

		return WPCPM_Enrollment_States::ENROLLED === $s['state'] && WPCPM_Enrollment_States::ENROLLED === $r['state'] && $s['track'] !== $r['track'];
	}

	/**
	 * A track key from a status's words, when they name a live track; '' otherwise.
	 *
	 * @param string $words  A track's status words (an account's course, a Feedback Course, a Requested track).
	 * @param array  $tracks Status => track key, of the live tracks.
	 * @return string
	 */
	private static function track_of( $words, array $tracks ) {
		$words = trim( (string) $words );

		return '' !== $words && isset( $tracks[ $words ] ) ? (string) $tracks[ $words ] : '';
	}

	/**
	 * The report answers: the WordPress.org profile as the student gave it, the chat handle, the
	 * website, the team as resolved names, then every live track's question column (the context's
	 * `answer_columns`), each non-empty cell's text under its column name. The profile is also the
	 * enrollment's `username`, in its short form; the report form and a certificate rule read the
	 * answer, so it is kept here too.
	 *
	 * @param array|null $r       The report row.
	 * @param array      $context The context.
	 * @return array<string, string>
	 */
	private static function answers( $r, array $context ) {
		if ( null === $r ) {
			return array();
		}

		$out     = self::texts( $r, array( 'username', 'chat', 'website' ) );
		$team    = self::team_names( self::cell( $r, 'team' ), isset( $context['teams'] ) ? (array) $context['teams'] : array() );
		$columns = isset( $context['answer_columns'] ) ? (array) $context['answer_columns'] : array();

		if ( '' !== $team ) {
			$out[ self::COLUMNS['reports']['team'] ] = $team;
		}

		foreach ( $columns as $column ) {
			$column = (string) $column;
			$text   = self::text( $r['cells'], $column );

			if ( '' !== trim( $text ) && ! isset( $out[ $column ] ) && ! self::is_code_column( $column ) ) {
				$out[ $column ] = $text;
			}
		}

		return $out;
	}

	/**
	 * The team cell as the students sync resolves it (`WPCPM_Mentors_Sync::resolve_stored()`): each
	 * record ID by its name, an ID with no name left out, any other text kept.
	 *
	 * @param string $value The cell as text.
	 * @param array  $names Record ID => team name, from the context.
	 * @return string
	 */
	private static function team_names( $value, array $names ) {
		$value = trim( (string) $value );

		if ( '' === $value || false === strpos( $value, 'rec' ) ) {
			return $value;
		}

		$out = array();

		foreach ( explode( ',', $value ) as $part ) {
			$part = trim( $part );

			if ( '' === $part ) {
				continue;
			}

			if ( ! WPCPM_Airtable::is_record_id( $part ) ) {
				$out[] = $part;
			} elseif ( isset( $names[ $part ] ) ) {
				$out[] = (string) $names[ $part ];
			}
		}

		return implode( ', ', $out );
	}

	/**
	 * The registration answers of a Students row, each non-empty cell's text under its column name,
	 * the linked cells (Languages, Prefered language) as their names through `$context['links']`,
	 * an ID the map does not hold kept as it is (section 11, item 96).
	 *
	 * @param array|null $s       The Students row.
	 * @param array      $context The context.
	 * @return array<string, string>
	 */
	private static function registration( $s, array $context ) {
		$out = self::texts( $s, array( 'field_of_study', 'languages', 'preferred_language', 'total_hours', 'english', 'privacy', 'requested_track', 'import_key' ) );

		if ( null === $s ) {
			return $out;
		}

		$names = isset( $context['links'] ) ? (array) $context['links'] : array();

		foreach ( array( 'languages', 'preferred_language' ) as $field ) {
			$column = self::COLUMNS['students'][ $field ];
			$ids    = WPCPM_Airtable::link_ids( isset( $s['cells'][ $column ] ) ? $s['cells'][ $column ] : null );

			if ( ! isset( $out[ $column ] ) || empty( $ids ) ) {
				continue;
			}

			$parts = array();
			foreach ( $ids as $id ) {
				$id      = (string) $id;
				$parts[] = isset( $names[ $id ] ) && '' !== (string) $names[ $id ] ? (string) $names[ $id ] : $id;
			}

			$out[ $column ] = implode( ', ', $parts );
		}

		return $out;
	}

	/**
	 * A code's keyed fingerprint through the context's `fingerprint`, '' when there is none or it
	 * does not answer a string (a `WP_Error` among them).
	 *
	 * @param string $code    The code, in the clear.
	 * @param array  $context The context.
	 * @return string
	 */
	private static function fingerprint( $code, array $context ) {
		if ( ! isset( $context['fingerprint'] ) || ! is_callable( $context['fingerprint'] ) ) {
			return '';
		}

		$print = call_user_func( $context['fingerprint'], (string) $code );

		return is_string( $print ) ? $print : '';
	}

	/**
	 * Non-empty cells of one row by their column names.
	 *
	 * @param array|null $row    A row.
	 * @param string[]   $fields Field keys of `COLUMNS` for the row's table.
	 * @return array<string, string>
	 */
	private static function texts( $row, array $fields ) {
		$out = array();

		if ( null === $row ) {
			return $out;
		}

		foreach ( $fields as $field ) {
			$text = self::cell( $row, $field );

			if ( '' !== trim( $text ) ) {
				$out[ self::COLUMNS[ $row['table'] ][ $field ] ] = $text;
			}
		}

		return $out;
	}

	/**
	 * One cell of a row by its field key, as text; '' for no row.
	 *
	 * @param array|null $row   A row of `read_rows()`.
	 * @param string     $field A field key of `COLUMNS` for the row's table.
	 * @return string
	 */
	private static function cell( $row, $field ) {
		if ( null === $row || ! isset( self::COLUMNS[ $row['table'] ][ $field ] ) ) {
			return '';
		}

		return self::text( $row['cells'], self::COLUMNS[ $row['table'] ][ $field ] );
	}

	/**
	 * The first of two values that is not empty.
	 *
	 * @param string $first  The value that wins.
	 * @param string $second The fallback.
	 * @return string
	 */
	private static function first( $first, $second ) {
		return '' !== (string) $first ? (string) $first : (string) $second;
	}

	/**
	 * One case of a unit, kept until the plan's problems are written.
	 *
	 * @param string   $kind    A CASE_ constant.
	 * @param bool     $blocks  Whether it blocks.
	 * @param string   $who     The address.
	 * @param string[] $records The record IDs, a gone link's old ID among them.
	 * @param string   $note    The note's key, '' for the case's own.
	 * @return array
	 */
	private static function a_case( $kind, $blocks, $who, array $records, $note = '' ) {
		return array(
			'case'    => $kind,
			'blocks'  => (bool) $blocks,
			'who'     => (string) $who,
			'records' => $records,
			'note'    => $note,
		);
	}

	/**
	 * The hash of 4.9 over every field handed on, the account included (section 11, item 16),
	 * keys sorted, through the context's encoder.
	 *
	 * A certificate code never enters it, plain or sealed (item 79): the sealer is random, so a
	 * sealed code would change the hash on every run. In its place the hash covers the code's
	 * keyed fingerprint when the context gives one (item 95), so a corrected code reaches the
	 * record, else a marker that a code is sealed; and the name of the column it came from. The
	 * code's date is a field already. A code held back (no sealer, or the sealer failed) puts a
	 * marker of its own in the hash input and nowhere else, so held, sealed and no code are three
	 * hashes: hashed as "no code", a code cleared in Airtable after a run with no sealer would never
	 * leave the record (section 11, item 118). An encoder that does not answer a string is passed
	 * over for PHP's own `serialize()` of the same sorted fields, never for ''.
	 *
	 * @param array  $fields  The fields.
	 * @param string $column  The code column the sealed code came from, '' for none.
	 * @param string $keyed   The code's keyed fingerprint, '' for none.
	 * @param array  $context The context, for the encoder.
	 * @param bool   $held    Whether a code was found and held back.
	 * @return string 64 hex characters.
	 */
	private static function hash( array $fields, $column, $keyed, array $context, $held = false ) {
		if ( isset( $fields['graduation']['code'] ) ) {
			$fields['graduation']['code']   = '' !== (string) $keyed ? 'fingerprint:' . $keyed : true;
			$fields['graduation']['column'] = (string) $column;
		} elseif ( $held && isset( $fields['graduation'] ) && is_array( $fields['graduation'] ) ) {
			$fields['graduation']['code'] = 'held';
		}

		$sorted  = self::sorted( $fields );
		$encode  = isset( $context['encode'] ) && is_callable( $context['encode'] ) ? $context['encode'] : 'json_encode';
		$encoded = call_user_func( $encode, $sorted );

		if ( ! is_string( $encoded ) || '' === $encoded ) {
			$encoded = serialize( $sorted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hashed, never stored or read back.
		}

		return hash( 'sha256', $encoded );
	}

	/**
	 * An array with every keyed level sorted by key, lists left in their order.
	 *
	 * @param mixed $value A value.
	 * @return mixed
	 */
	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::sorted( $item );
		}

		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value, SORT_STRING );
		}

		return $value;
	}

	/**
	 * A unit: the rows one enrollment is made from.
	 *
	 * Its address is the report row's, else the Students row's, as the enrollment's Email is
	 * (design 3.2). `links` keeps the Students row's link as read, for plan task A14a's broken link.
	 *
	 * @param array|null $s  The Students row.
	 * @param array|null $r  The report row.
	 * @param string     $by How it was paired, '' for a row alone.
	 * @return array
	 */
	private static function unit( $s, $r, $by ) {
		$row     = null !== $r ? $r : $s;
		$address = ( null !== $r && '' !== $r['address'] ) || null === $s ? $row['address'] : $s['address'];

		return array(
			'students' => $s,
			'reports'  => $r,
			'by'       => $by,
			'address'  => $address,
			'person'   => '' !== $address ? $address : $row['person'],
			'links'    => null !== $s ? $s['links'] : array(),
		);
	}

	/**
	 * The record IDs of a unit, the Students row's first.
	 *
	 * @param array $unit A unit.
	 * @return string[]
	 */
	private static function unit_records( array $unit ) {
		$ids = array();

		foreach ( array( 'students', 'reports' ) as $table ) {
			if ( null !== $unit[ $table ] ) {
				$ids[] = $unit[ $table ]['id'];
			}
		}

		return $ids;
	}

	/**
	 * Record IDs listed once each, the Students rows' first, each table's in the read's order.
	 *
	 * @param string[] $ids      Record IDs.
	 * @param array    $students The Students rows, in the read's order.
	 * @param array    $reports  The report rows, likewise.
	 * @return string[]
	 */
	private static function in_table_order( array $ids, array $students, array $reports ) {
		$wanted = array_flip( array_map( 'strval', $ids ) );
		$out    = array();

		foreach ( array_merge( array_keys( $students ), array_keys( $reports ) ) as $id ) {
			if ( isset( $wanted[ (string) $id ] ) ) {
				$out[] = (string) $id;
			}
		}

		return $out;
	}

	/**
	 * Add one problem to the plan.
	 *
	 * @param array    $plan    The plan.
	 * @param string   $kind    One of the CASE_ constants.
	 * @param bool     $blocks  Whether it blocks the switch.
	 * @param string   $who     The address or addresses it is about.
	 * @param string[] $records The record IDs it lists.
	 * @param array    $context The context, for the note.
	 * @param string   $note    The note's key in the context, when the case has more than one sentence; the case by default.
	 */
	private static function problem( array &$plan, $kind, $blocks, $who, array $records, array $context, $note = '' ) {
		$note = '' !== $note ? $note : $kind;

		$plan['problems'][] = array(
			'case'    => $kind,
			'blocks'  => (bool) $blocks,
			'who'     => (string) $who,
			'records' => array_values( array_map( 'strval', $records ) ),
			'note'    => isset( $context['notes'][ $note ] ) ? (string) $context['notes'][ $note ] : '',
		);
	}

	/**
	 * A certificate code sealed by the caller's sealer, or null when it is held: no sealer, a
	 * sealer that answers a `WP_Error`, or an answer that is not a string. Plan task A14a counts a
	 * held code as `codes_held`. Pure: `instanceof`, not `is_wp_error()`.
	 *
	 * @param string        $code The code, in the clear.
	 * @param callable|null $seal The sealer.
	 * @return string|null
	 */
	private static function sealed( $code, $seal ) {
		if ( null === $seal || ! is_callable( $seal ) ) {
			return null;
		}

		$sealed = call_user_func( $seal, (string) $code );

		if ( $sealed instanceof WP_Error || ! is_string( $sealed ) || '' === $sealed ) {
			return null;
		}

		return $sealed;
	}

	/**
	 * The live track a certificate code column is of, by the words between its brackets, compared without regard to
	 * case: the track whose status they are, else the one track whose status holds them ("Intro to Contribution" in
	 * "WordPress Credits Intro to Contribution"). '' when no track's does, or more than one's.
	 *
	 * @param string $column A certificate code column.
	 * @param array  $tracks Status => track key, of the live tracks.
	 * @return string
	 */
	private static function code_column_track( $column, array $tracks ) {
		$words = trim( substr( trim( (string) $column ), strlen( self::CODE_PREFIX ) ) );
		$words = ')' === substr( $words, -1 ) ? trim( substr( $words, 0, -1 ) ) : $words;

		if ( '' === $words ) {
			return '';
		}

		$holding = array();

		foreach ( $tracks as $status => $key ) {
			if ( 0 === strcasecmp( trim( (string) $status ), $words ) ) {
				return (string) $key;
			}

			if ( false !== stripos( (string) $status, $words ) ) {
				$holding[ (string) $key ] = true;
			}
		}

		return 1 === count( $holding ) ? (string) key( $holding ) : '';
	}

	/**
	 * Whether a column is a certificate code column: its name starts with `CODE_PREFIX`, compared
	 * without regard to case.
	 *
	 * @param string $name A column name.
	 * @return bool
	 */
	private static function is_code_column( $name ) {
		return 0 === stripos( (string) $name, self::CODE_PREFIX );
	}

	/**
	 * One cell as text.
	 *
	 * @param array  $cells  A row's cells.
	 * @param string $column A column name.
	 * @return string
	 */
	private static function text( array $cells, $column ) {
		return isset( $cells[ $column ] ) ? WPCPM_Airtable::flatten( $cells[ $column ] ) : '';
	}

	/**
	 * A Y-m-d date as a day number, null for anything else.
	 *
	 * @param string $value A date cell.
	 * @return int|null
	 */
	private static function day( $value ) {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', trim( (string) $value ), $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		return intdiv( gmmktime( 0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ), 86400 );
	}

	/**
	 * The notes of the cases this part lists, translated, for the context.
	 *
	 * @return array<string, string> Case => note.
	 */
	private static function notes() {
		return array(
			self::CASE_UNPAIRED             => __( 'These rows of one address cannot be told apart. Fill in each Students row\'s "Students Reports" link to its own report row, or correct the status or the start date of the wrong row.', 'wpcredits-program-manager' ),
			self::CASE_ADOPTION             => __( 'The account of this address is a mentor\'s, a school member\'s, or holds another role. Give the student\'s rows an address of their own.', 'wpcredits-program-manager' ),
			self::CASE_SAME_PERSON          => __( 'Two accounts look like one person: the same WordPress.org username, or the same name at one school. Each stays held by its own address; check whether they are one student.', 'wpcredits-program-manager' ),
			'same_person_shared'            => __( 'Two accounts carry this row\'s record ID. The enrollment was placed on the older one; check which account is the student\'s.', 'wpcredits-program-manager' ),
			'same_person_split'             => __( 'The two rows of this pair are stamped to different accounts. The enrollment was placed on the report row\'s account; check which account is the student\'s.', 'wpcredits-program-manager' ),
			self::CASE_TWO_USERNAMES        => __( 'The rows of this address give two different WordPress.org usernames. The enrollment was placed by the address; correct the wrong username in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_SEVERAL_ROWS         => __( 'This address is on several student rows. Each row is its own enrollment, in start order.', 'wpcredits-program-manager' ),
			self::CASE_TWO_CURRENT          => __( 'This person holds two current enrollments, so neither was placed. Give the one that ended a closed status in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_PAST_TAKE            => __( 'This address took one track twice. The closed enrollment is kept as a past take beside the current one.', 'wpcredits-program-manager' ),
			self::CASE_STATUS_DISAGREE      => __( 'The Students row and the Students Reports row give different statuses. The Students Reports status was used, or the Students row\'s Pending graduation.', 'wpcredits-program-manager' ),
			'status_disagree_pending'       => __( 'The Students row still says Pending graduation, but the report row says the student graduated. The report row\'s status was used.', 'wpcredits-program-manager' ),
			self::CASE_NO_ADDRESS           => __( 'This row has no address and no account, so the enrollment cannot be held for anyone. Add the student\'s address in Airtable.', 'wpcredits-program-manager' ),
			'no_address_closed'             => __( 'This closed row has no address and no account. It is kept, held for no one.', 'wpcredits-program-manager' ),
			'status_disagree_blocks'        => __( 'One row of this pair says the student is current and the other says closed. The enrollment was placed with the status that governs; correct the wrong row in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_UNKNOWN_STATUS       => __( 'No state holds this row\'s status, so the row was not placed. Give it one of the program\'s statuses in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_BROKEN_LINK          => __( 'The Students row\'s "Students Reports" link names a row that no longer exists. The link was left out; correct it in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_TWO_CODES            => __( 'This row holds a certificate code in more than one column. The record keeps one; clear the other in Airtable.', 'wpcredits-program-manager' ),
			'broken_link_institution'       => __( 'The row\'s school link names an institution that no longer exists. The school was left empty; correct the link in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_LINK_DISAGREES       => __( 'The Students row\'s "Students Reports" link names one report row, but the status, track and start date of this address\'s rows point to another. Check which report row is this student\'s, then correct the link or that row.', 'wpcredits-program-manager' ),
			self::CASE_SEVERAL_MENTORS      => __( 'This report row names more than one mentor. The record keeps the first; leave one mentor on the row in Airtable.', 'wpcredits-program-manager' ),
			'feedback_no_student'           => __( 'No student row that makes an enrollment has this Feedback row\'s address, so its answers were not placed. Correct the address in Airtable if it is a student\'s.', 'wpcredits-program-manager' ),
			'several_feedback'              => __( 'Two Feedback rows of this address fall on one enrollment. The record keeps the older one, or the one whose Course names the enrollment\'s track; leave one Feedback row in Airtable.', 'wpcredits-program-manager' ),
			'same_person_mentor'            => __( 'Two Mentors rows lead to one account. This row\'s record is held by its address, with no account; resolve the duplicate in Airtable.', 'wpcredits-program-manager' ),
			'same_person_mentor_stamp'      => __( 'Two accounts carry this Mentors row\'s record ID. The record was placed on the account the site uses today; check which account is the mentor\'s.', 'wpcredits-program-manager' ),
			'no_address_mentor'             => __( 'This Mentors row has no address and no account. The record is kept, held for no one; add the mentor\'s address in Airtable.', 'wpcredits-program-manager' ),
			self::CASE_GONE                 => __( 'Gone from Airtable', 'wpcredits-program-manager' ),
			self::CASE_TWO_POSTS            => __( 'Two records on the site hold these rows, so neither was written. Remove the stale one with wp wpcredits people_fill --remove=<key>.', 'wpcredits-program-manager' ),
			self::CASE_LINK_OTHER_ADDRESS   => __( 'The Students row links a Students Reports row with another address, so the link was not followed. Make the two addresses the same in Airtable, or correct the link.', 'wpcredits-program-manager' ),
			self::CASE_DUPLICATED_RECORDED  => __( 'This record\'s rows are marked Duplicated in Airtable. Remove the record with wp wpcredits people_fill --remove=<key>.', 'wpcredits-program-manager' ),
			self::CASE_INSTITUTION_DISAGREE => __( 'The Students row and the Students Reports row name different schools. The record follows the Students row; make the two rows agree in Airtable.', 'wpcredits-program-manager' ),
			'not_written_same_post'         => __( 'Waits for the next fill.', 'wpcredits-program-manager' ),
			/* translators: %s: the error code the site answered. */
			self::CASE_NOT_WRITTEN          => __( 'The site refused the write (%s).', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Each Status of the Students and report rows, read into its state and its track.
	 *
	 * @param array                 $rows   The rows.
	 * @param array<string, string> $tracks Status => track key, of the live tracks.
	 * @return array<string, array> Status, trimmed => array( 'state' => string, 'track' => string ).
	 */
	private static function statuses( array $rows, array $tracks ) {
		$out = array();

		foreach ( array( 'students', 'reports' ) as $table ) {
			$column = self::COLUMNS[ $table ]['status'];

			foreach ( isset( $rows[ $table ] ) ? (array) $rows[ $table ] : array() as $record ) {
				$status = trim( self::text( isset( $record['fields'] ) ? (array) $record['fields'] : array(), $column ) );

				if ( ! isset( $out[ $status ] ) ) {
					$track = isset( $tracks[ $status ] ) ? $tracks[ $status ] : '';

					// In Sensei Self-onboarding is on the 150-hour track, its words kept (item 9).
					if ( self::SELF_ONBOARDING === $status && isset( $tracks[ WPCPM_Program::STATUS_150H ] ) ) {
						$track = $tracks[ WPCPM_Program::STATUS_150H ];
					}

					$out[ $status ] = array(
						'state' => WPCPM_Enrollment_States::from_airtable( $status, array_keys( $tracks ) ),
						'track' => $track,
					);
				}
			}
		}

		return $out;
	}

	/**
	 * The record IDs of every school the site knows: its own copy of the Institutions table, joined
	 * with the mentors sync's lookups (section 11, item 97). The lookups alone miss a school with no
	 * name and one added since the last mentors sync; the copy alone misses nothing the sync named.
	 *
	 * @param array $lookups `WPCPM_Mentors_Sync::lookups()`.
	 * @return string[]
	 */
	private static function schools( array $lookups ) {
		$ids = array_keys( $lookups['institutions'] );

		if ( class_exists( 'WPCPM_Institutions_Index' ) ) {
			$ids = array_merge( $ids, array_keys( WPCPM_Institutions_Index::rows() ) );
		}

		return array_values( array_unique( array_map( 'strval', $ids ) ) );
	}

	/**
	 * The report answer columns of the live tracks' questions, in the order the tracks ask them:
	 * never a screenshot column (the files are plan task A18's), a certificate code column, a `HELD`
	 * column, or a column `COLUMNS['reports']` already reads.
	 *
	 * @param array<string, string> $tracks Status => track key, of the live tracks.
	 * @return string[]
	 */
	private static function answer_columns( array $tracks ) {
		$out = array();

		if ( ! class_exists( 'WPCPM_Student_Report_Form' ) ) {
			return $out;
		}

		$skip = array_merge( self::HELD['reports'], array_values( self::COLUMNS['reports'] ) );

		foreach ( array_unique( array_values( $tracks ) ) as $track ) {
			foreach ( (array) WPCPM_Student_Report_Form::fields( $track ) as $name => $spec ) {
				$name = (string) $name;

				if ( ( is_array( $spec ) && isset( $spec['type'] ) && 'image' === $spec['type'] ) || self::is_code_column( $name ) || in_array( $name, $skip, true ) || in_array( $name, $out, true ) ) {
					continue;
				}

				$out[] = $name;
			}
		}

		return $out;
	}

	/**
	 * The held columns of one table, `HELD`'s list or none: never read, never written. A reader of its own, so the
	 * guards that keep a held column out of a read stay guards whatever a caller's table is known to be.
	 *
	 * @param string $table A key of `COLUMNS`.
	 * @return string[]
	 */
	private static function held_columns( string $table ): array {
		return isset( self::HELD[ $table ] ) ? self::HELD[ $table ] : array();
	}

	/**
	 * Each Feedback entry's questions, by form key (design 3.4): the four forms of the site by the
	 * keys and the questions `WPCPM_Student_Feedback::forms()` names, each choice, rating and consent
	 * question with its type and, for a select, the form's own choices, and the form's mentor
	 * column; then the two entries no form of the site asks, `f50h` and `older`, from
	 * `COLUMNS['feedback']` by the prefix of their field keys, a select's choices from
	 * `OTHER_CHOICES` and every other column a rating. Only a column the read names
	 * (`read_fields( 'feedback' )`), and never the address or the Course
	 * (`not_answers()`), whatever a filter of the forms names. With the privacy tools, text questions
	 * join their forms, the F50H text joins `f50h`, and the unprefixed text joins `older`.
	 *
	 * @return array<string, array> Form key => array( 'mentor' => column or '', 'questions' => column => array( 'type' => string, 'choices' => string[] ) ).
	 */
	private static function feedback_forms() {
		$read = self::read_fields( 'feedback' );
		$out  = array();

		$usable = static function ( $column ) use ( $read ) {
			return in_array( $column, $read, true ) && ! in_array( $column, self::not_answers(), true );
		};

		$forms = class_exists( 'WPCPM_Student_Feedback' ) ? (array) WPCPM_Student_Feedback::forms() : array();

		foreach ( $forms as $key => $form ) {
			$questions = array();

			foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $name => $spec ) {
				$name = (string) $name;

				if ( is_array( $spec ) && isset( $spec['type'] ) && in_array( $spec['type'], self::held_on() ? array_merge( self::FORM_TYPES, array( 'textarea' ) ) : self::FORM_TYPES, true ) && $usable( $name ) ) {
					$questions[ $name ] = array(
						'type'    => (string) $spec['type'],
						'choices' => 'select' === $spec['type'] && isset( $spec['choices'] ) ? array_values( array_map( 'strval', (array) $spec['choices'] ) ) : array(),
					);
				}
			}

			$mentor = isset( $form['mentor'] ) ? (string) $form['mentor'] : '';

			$out[ (string) $key ] = array(
				'mentor'    => $usable( $mentor ) ? $mentor : '',
				'questions' => $questions,
			);
		}

		foreach ( self::OTHER_FORMS as $key ) {
			if ( isset( $out[ $key ] ) ) {
				continue;
			}

			$questions = array();

			foreach ( self::COLUMNS['feedback'] as $field => $column ) {
				if ( 0 === strpos( (string) $field, $key . '_' ) && $usable( $column ) ) {
					$questions[ $column ] = isset( self::OTHER_CHOICES[ $column ] )
						? array(
							'type'    => 'select',
							'choices' => self::OTHER_CHOICES[ $column ],
						)
						: array(
							'type'    => 'rating',
							'choices' => array(),
						);
				}
			}

			if ( self::held_on() ) {
				foreach ( self::HELD['feedback'] as $column ) {
					$owner = 0 === strpos( $column, 'F50H' ) ? 'f50h' : ( 1 === preg_match( '/^F[1-4]/', $column ) ? '' : 'older' );

					if ( $key === $owner ) {
						$questions[ $column ] = array(
							'type'    => 'textarea',
							'choices' => array(),
						);
					}
				}
			}

			$out[ $key ] = array(
				'mentor'    => '',
				'questions' => $questions,
			);
		}

		return $out;
	}

	/**
	 * The site's mentor applications by address (section 11, item 103), when the rows hold the
	 * Mentors table.
	 *
	 * An application's address is the one its answers hold, as `WPCPM_Mentor_Application::email_of()`
	 * reads it, through `usable_address()`. An application at `STATE_SPAM` is never matched. Of
	 * several at one address, an activated one (`STATE_ACTIVE`) answers first, then a selected one
	 * (`STATE_SELECTED`), then any other state, the lowest post ID within each (the review of A14b).
	 * Never by `email_hash()`: it depends on a site's salts.
	 *
	 * @param array $rows The rows.
	 * @return array array( 'applications' => address => post ID ).
	 */
	private static function applications( array $rows ) {
		$out = array( 'applications' => array() );

		if ( empty( $rows['mentors'] ) || ! is_array( $rows['mentors'] ) || ! class_exists( 'WPCPM_Mentor_Application' ) ) {
			return $out;
		}

		$posts = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Application::POST_TYPE,
				'post_status'      => array( 'private' ),
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		$rank = array(
			WPCPM_Mentor_Application::STATE_ACTIVE   => 0,
			WPCPM_Mentor_Application::STATE_SELECTED => 1,
		);
		$best = array(); // Address => array( rank, post ID ).

		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$state = WPCPM_Mentor_Application::state_of( $post );

			if ( WPCPM_Mentor_Application::STATE_SPAM === $state ) {
				continue;
			}

			$fields  = WPCPM_Mentor_Application::fields_of( $post );
			$address = self::usable_address( isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? (string) $fields['email'] : '' );
			$order   = array( isset( $rank[ $state ] ) ? $rank[ $state ] : 2, (int) $post->ID );

			if ( '' !== $address && ( ! isset( $best[ $address ] ) || $order < $best[ $address ] ) ) {
				$best[ $address ] = $order;
			}
		}

		foreach ( $best as $address => $order ) {
			$out['applications'][ $address ] = $order[1];
		}

		return $out;
	}

	/**
	 * An address as the applications are matched by it: through `address()`, then `sanitize_email()` and `is_email()`,
	 * lowercased; '' when there is none, and when `sanitize_email()` changes it beyond letter case and
	 * the spaces around it, since what is left would be another person's address (section 11, items 103 and 164).
	 *
	 * @param string $raw An address as typed.
	 * @return string
	 */
	private static function usable_address( $raw ) {
		$raw = self::address( $raw ); // Unicode spaces trimmed, and no address for a value that is none (item 164).

		if ( '' === $raw ) {
			return '';
		}

		$clean = sanitize_email( $raw );

		if ( ! is_string( $clean ) || '' === $clean || ! is_email( $clean ) || self::lower( $clean ) !== self::lower( $raw ) ) {
			return '';
		}

		return self::lower( $clean );
	}

	/**
	 * The accounts of these rows: by stamp, by address, and each one's roles, foreign stamps,
	 * fence answer, course and mentor activation time.
	 *
	 * An address is matched exactly, letter case aside: the users table's collation also ignores
	 * accents, so the account it answers is kept only when its address lowercased is the row's, and
	 * when it is not, the accounts the collation takes for that address are searched for the one
	 * that is. The Students, Students Reports and Mentors addresses are looked up, and only an
	 * account a student row's address finds is put through the students sync's fence; a Feedback
	 * row is placed by its address with no account of its own.
	 *
	 * @param array $rows The rows.
	 * A Mentors record ID that two accounts carry goes to the account the site uses today:
	 * `WPCPM_Mentor_Provision::find_by_record_id()`'s, its `get_users()` by that meta key and value,
	 * one account, in WP_User_Query's default order (the login, ascending). It is kept in
	 * `shared_mentor_stamps`, so `plan()` lists it.
	 *
	 * @return array array( 'accounts' => user ID => row, 'by_stamp' => record ID => user ID, 'shared_stamps' => record ID => user IDs, 'by_mentor_stamp' => record ID => user ID, 'shared_mentor_stamps' => record ID => user IDs, 'by_email' => address => user ID ).
	 */
	private static function accounts( array $rows ) {
		$out = array(
			'accounts'             => array(),
			'by_stamp'             => array(),
			'shared_stamps'        => array(),
			'by_mentor_stamp'      => array(),
			'shared_mentor_stamps' => array(),
			'by_email'             => array(),
		);

		$student_ids = array();
		foreach ( array( 'students', 'reports' ) as $table ) {
			$student_ids = array_merge( $student_ids, array_map( 'strval', array_keys( isset( $rows[ $table ] ) ? (array) $rows[ $table ] : array() ) ) );
		}

		$stamps = array(
			'by_stamp'        => array( WPCPM_Students_Sync::META_RECORD_ID, $student_ids ),
			'by_mentor_stamp' => array( WPCPM_Mentors_Sync::META_RECORD_ID, array_map( 'strval', array_keys( isset( $rows['mentors'] ) ? (array) $rows['mentors'] : array() ) ) ),
		);

		foreach ( $stamps as $index => $stamp ) {
			if ( empty( $stamp[1] ) ) {
				continue;
			}

			$users = get_users(
				array(
					'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One query for every stamp of the read, once per fill.
						array(
							'key'     => $stamp[0],
							'value'   => array_values( array_unique( $stamp[1] ) ),
							'compare' => 'IN',
						),
					),
					'fields'      => 'all',
					'count_total' => false,
				)
			);

			foreach ( (array) $users as $user ) {
				if ( ! $user instanceof WP_User ) {
					continue;
				}

				$value = trim( (string) get_user_meta( $user->ID, $stamp[0], true ) );

				if ( '' !== $value && ( ! isset( $out[ $index ][ $value ] ) || $user->ID < $out[ $index ][ $value ] ) ) {
					$out[ $index ][ $value ] = (int) $user->ID;
				}

				if ( '' !== $value ) {
					$out[ 'by_stamp' === $index ? 'shared_stamps' : 'shared_mentor_stamps' ][ $value ][] = (int) $user->ID;
				}

				self::account_row( $user, $out );
			}
		}

		// A stamp one account holds is no shared stamp; the lowest ID of a shared student stamp is used.
		foreach ( array( 'shared_stamps', 'shared_mentor_stamps' ) as $index ) {
			foreach ( $out[ $index ] as $value => $ids ) {
				$ids = array_values( array_unique( $ids ) );
				sort( $ids );

				if ( count( $ids ) > 1 ) {
					$out[ $index ][ $value ] = $ids;
				} else {
					unset( $out[ $index ][ $value ] );
				}
			}
		}

		// A shared mentor stamp goes to the account provisioning finds for it today, when that is
		// one of the accounts that carry it exactly.
		foreach ( $out['shared_mentor_stamps'] as $value => $ids ) {
			$used = class_exists( 'WPCPM_Mentor_Provision' ) ? WPCPM_Mentor_Provision::find_by_record_id( (string) $value ) : null;

			if ( $used instanceof WP_User && in_array( (int) $used->ID, $ids, true ) ) {
				$out['by_mentor_stamp'][ $value ] = (int) $used->ID;
			}
		}

		// Address => whether a student row holds it: only those go through the students sync's
		// fence. A Mentors row's account passes the mentor's own, which `plan()` applies.
		$addresses = array();
		foreach ( array( 'students', 'reports', 'mentors' ) as $table ) {
			foreach ( isset( $rows[ $table ] ) ? (array) $rows[ $table ] : array() as $record ) {
				$address = self::address( self::text( isset( $record['fields'] ) ? (array) $record['fields'] : array(), self::COLUMNS[ $table ]['email'] ) );

				if ( '' !== $address ) {
					$addresses[ $address ] = ! empty( $addresses[ $address ] ) || 'mentors' !== $table;
				}
			}
		}

		foreach ( $addresses as $address => $student ) {
			$user = self::user_by_address( (string) $address );

			if ( null === $user ) {
				continue;
			}

			$out['by_email'][ $address ] = (int) $user->ID;
			self::account_row( $user, $out );

			if ( $student ) {
				$out['accounts'][ (int) $user->ID ]['block'] = WPCPM_Students_Sync::adoption_block( $user );
			}
		}

		ksort( $out['accounts'] );

		return $out;
	}

	/**
	 * The account whose address is this one exactly, letter case aside, or null.
	 *
	 * @param string $address A row's address, lowercased.
	 * @return WP_User|null
	 */
	private static function user_by_address( $address ) {
		$user = get_user_by( 'email', $address );

		if ( ! $user instanceof WP_User ) {
			return null;
		}

		if ( self::address( (string) $user->user_email ) === $address ) {
			return $user;
		}

		$found = get_users(
			array(
				'search'         => $address,
				'search_columns' => array( 'user_email' ),
				'fields'         => 'all',
				'count_total'    => false,
			)
		);

		foreach ( (array) $found as $candidate ) {
			if ( $candidate instanceof WP_User && self::address( (string) $candidate->user_email ) === $address ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Text lowercased as the students sync lowers it: by its letters where mbstring is there.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function lower( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value, 'UTF-8' ) : strtolower( (string) $value );
	}

	/**
	 * An address as the fill reads one (section 11, item 164): trimmed of every Unicode space, a no-break space, a
	 * zero-width no-break space, the zero-width space, non-joiner and joiner, the word joiner and any `\s` under the
	 * `u` flag, then lowercased. A value that is no single address
	 * (a space inside, a comma, a semicolon, or no "@") is no address: ''. A row with no address is a person of its
	 * own. Pure.
	 *
	 * @param string $value A cell's text, or an account's address.
	 * @return string
	 */
	private static function address( $value ) {
		$value   = (string) $value;
		$trimmed = preg_replace( '/^[\s\x{FEFF}\x{200B}\x{200C}\x{200D}\x{2060}]+|[\s\x{FEFF}\x{200B}\x{200C}\x{200D}\x{2060}]+$/u', '', $value );

		// Not UTF-8: the ASCII spaces only, and the ASCII checks below.
		if ( null === $trimmed ) {
			$trimmed = trim( $value );
		}

		$address = self::lower( $trimmed );

		if ( '' === $address || false === strpos( $address, '@' ) || 1 === preg_match( '/[\s,;]/', $address ) || 1 === preg_match( '/[\s\x{FEFF}]/u', $address ) ) {
			return '';
		}

		return $address;
	}

	/**
	 * One account's row of the context, written once.
	 *
	 * @param WP_User $user The account.
	 * @param array   $out  The accounts part being built.
	 */
	private static function account_row( WP_User $user, array &$out ) {
		$id = (int) $user->ID;

		if ( isset( $out['accounts'][ $id ] ) ) {
			return;
		}

		$foreign = array();
		foreach ( array_keys( WPCPM_Students_Sync::foreign_stamps() ) as $key ) {
			$value = trim( (string) get_user_meta( $id, $key, true ) );

			if ( '' !== $value ) {
				$foreign[ $key ] = $value;
			}
		}

		$out['accounts'][ $id ] = array(
			'email'        => self::address( (string) $user->user_email ),
			'roles'        => array_values( (array) $user->roles ),
			'stamp'        => trim( (string) get_user_meta( $id, WPCPM_Students_Sync::META_RECORD_ID, true ) ),
			'mentor_stamp' => trim( (string) get_user_meta( $id, WPCPM_Mentors_Sync::META_RECORD_ID, true ) ),
			'foreign'      => $foreign,
			'block'        => '',
			'course'       => trim( (string) get_user_meta( $id, WPCPM_Students_Sync::META_COURSE, true ) ),
			'activated_at' => class_exists( 'WPCPM_Mentor_Provision' ) ? (int) get_user_meta( $id, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, true ) : 0,
		);
	}

	/**
	 * Whether a value is a non-empty string once cast, as strlen() kept it: the filter for lists of IDs and cells.
	 *
	 * @param mixed $value A cell, an ID or a key.
	 * @return bool
	 */
	private static function filled( $value ): bool {
		return '' !== (string) $value;
	}

	/**
	 * Whether the switch's record holds the comparison's deletion, read past this request's copies as `save()` reads it:
	 * a save refused then is the retention's, not a failed write.
	 *
	 * @return bool
	 */
	private static function comparison_deleted() {
		return is_callable( array( 'WPCPM_People_Parity_Retention', 'deleted' ) ) && WPCPM_People_Parity_Retention::deleted( true ) > 0;
	}
}
