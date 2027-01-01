<?php
/**
 * Shared plugin settings.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the single settings option shared by all four modules.
 *
 * Airtable *field* names are not settings - they live as constants on the module
 * that consumes them (filterable via `wpcpm_mentors_fields`), because twenty text
 * inputs for a schema that changes once a year is worse than one filter.
 */
class WPCPM_Settings {

	const OPT_NAME = 'wpcpm_settings';

	/** Option holding the settings schema version, so `maybe_upgrade()` runs once per change. */
	const OPT_VERSION = 'wpcpm_settings_version';

	/**
	 * The field the Settings form carries "Currently mentoring" in as the page drew it, one status
	 * a field, so a save can tell a list somebody changed from one it only carried back (the deep
	 * check of 1.109.1, BUILDER-3). A form field, never a stored setting.
	 */
	const FIELD_DRAWN_STATUSES = 'student_statuses_drawn';

	/**
	 * The field a settings form posts what it drew under: each setting of its scope and the
	 * fingerprint of the value the page was drawn with (`drawn_fields()`), so a save writes only what
	 * the person changed and keeps what changed elsewhere since (1.123.58). A form field, never a
	 * stored setting.
	 */
	const FIELD_DRAWN = 'wpcpm_drawn';

	/**
	 * The five Who is mailed lists, each of which, left empty, mails every Administrator account
	 * (`addresses()`'s callers fall back to them). The fifth, since 1.123.64, is who is told of a new
	 * interest from a student.
	 */
	const NOTIFY_LISTS = array( 'agreement_notify', 'report_notify', 'sponsor_notify', 'mentor_notify', 'student_interest_notify' );

	/**
	 * What a Who is mailed list's box posts under, after the list's own name: ticked, the list is
	 * written empty, which mails every Administrator account, whatever the list below it holds
	 * (1.123.58). A form field, never a stored setting.
	 */
	const EVERYONE_SUFFIX = '_everyone';

	/**
	 * Why the last write refused each setting it did not write, by setting: a value its rule would
	 * have saved as blank, or a list it would have emptied (`write()`, 1.123.58). Read with
	 * `last_refused()`.
	 *
	 * @var array<string, string>
	 */
	private static $refused = array();

	/**
	 * Two settings that are one answer, each with its other half. Who can use the AI Mentor means the list while the
	 * accounts are chosen: one person's choice and another's emptied list would take it from every student, and the next
	 * nightly run would delete their notes (`write()`).
	 */
	const ONE_ANSWER = array(
		'tutor_open'     => 'tutor_accounts',
		'tutor_accounts' => 'tutor_open',
	);

	/**
	 * The settings the last write kept as stored because they changed since the page was drawn and
	 * the person changed them too (`write()`, 1.123.58). Read with `last_kept()`.
	 *
	 * @var string[]
	 */
	private static $kept = array();

	/**
	 * Bump this when a *saved* option has to be migrated rather than merely defaulted.
	 *
	 * 2: `Paused` and `Pending graduation` joined `student_statuses`.
	 * 3: `Designer Track` joined `student_statuses`.
	 * 4: `handbook_provider` and `handbook_key` left: Need help? answers through the AI provider set up
	 *    in Settings > Connectors, so the plugin stores no key.
	 */
	const SETTINGS_VERSION = 4;

	/**
	 * Default settings, pre-filled with the live WPCredits base coordinates.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_token'                     => '',
			'schema_token'                  => '',
			'base_id'                       => 'appIzQKfwTn5dyPVp',
			'mentors_table'                 => 'tblJmEYgBWYxVuzUw',
			'mentor_status'                 => 'Active',
			'reports_table'                 => 'tbljYkkVGbeoaWEtY',
			'students_table'                => 'tbla8GZg5x6NY7aWt',
			'tutors_table'                  => 'tbllW9yWhbg1UCHVy',
			// The feedback surveys. One row per student, with a column per question
			// and a `F1`/`F2`/`F3`/`F4` prefix saying which stage asked it.
			'feedback_table'                => 'tblx3TH6fp4edQJDm',
			// Linked-record fields come back from the REST API as bare record IDs,
			// so these two tables are read purely to turn those IDs into names.
			'institutions_table'            => 'tbl4V0FEbzRP7I2w2',
			'teams_table'                   => 'tblUBEXiS3QKUCXHf',
			// The Team Members table, the Sponsors table and its name column went with the sponsors
			// sync in 1.111.0: stored settings that still carry them are harmless, as nothing reads them.
			// The column holding each table's display name. Used when the schema
			// endpoint is unavailable, since it is the schema that reports which
			// field is primary.
			'institutions_name_field'       => 'Name',
			'teams_name_field'              => 'Contribution teams or areas',
			// Students a mentor is currently mentoring. `Paused` and `Pending graduation`
			// count as current: both syncs build their Airtable formula from this list,
			// so a status missing here is a student nobody fetches (see `maybe_upgrade()`).
			'student_statuses'              => array( 'In Sensei', 'In Sensei 50h', 'Developer Track', 'Designer Track', 'Paused', 'Pending graduation' ),
			// Students whose mentoring has finished. Shown in a separate, collapsed
			// section rather than mixed in with the current ones.
			'past_statuses'                 => array( 'Graduate', 'Dropped out' ),
			// What to do when a mentor is no longer Active in Airtable. `revoke`
			// takes the Mentor role away but never deletes the account.
			'on_inactive'                   => 'revoke',
			// Off by default: a first sync provisions ~90 accounts at once, and
			// nobody wants to discover that by way of ninety emails.
			'send_welcome_email'            => false,
			// On by default (1.123.90): whether the mentors sync emails a mentor about the students assigned
			// to them. It sends nothing the first run after the release, and a mentor is emailed once.
			'mentor_assigned_email'         => true,
			'auto_sync'                     => true,
			// The handbook assistant, and whether it exists at all. Off means no page, no
			// daily fetch of somebody else's site, and no question box - the stored copy is
			// kept, so switching it back on does not mean waiting for a sync.
			'handbook_enabled'              => true,
			// A family's name with no number in it: a numbered model (`gemini-2.5-flash`) can be
			// retired from under a site, and the symptom is a refused request and no answer. Asked to
			// think as little as it can (`WPCPM_AI_Call::THINKING`), it answers in seconds.
			'handbook_model'                => 'gemini-helium',
			'handbook_backup_model'         => 'gemini-flash-lite-latest',
			// Who may ask. `mentor` - mentors and program managers - is the default: the
			// handbook is written for the people running the program, and most of it describes
			// work students do not do. `program` widens it to students and institutions,
			// `any` to anybody logged in, `manage` to program managers alone.
			'handbook_access'               => 'mentor',
			// Generated answers per person per hour. The extractive answer is never limited.
			'handbook_limit'                => 20,
			// Whether a student may send a question Need help? could not answer to their mentor
			// (AI Mentor R2). Off until mentors are told.
			'handbook_to_mentors'           => false,
			// The AI Mentor's own switch. Off, it answers nobody and writes no new notes, and whom it is open to stays
			// as it was, so the nightly run deletes nobody's notes.
			'tutor_on'                      => true,
			// The AI Mentor, the tutor chat on the Student Report Card (AI Mentor R3): the logins it is
			// open to, one a line, and nobody while the box is empty; and how many messages one student
			// may send a day. Its persona is long text and lives in its own option.
			'tutor_accounts'                => '',
			'tutor_turns'                   => 30,
			'tutor_memory'                  => true,
			// Who the AI Mentor is open to (the Help Center release, the owner's decision of 14 Dec 2026): every
			// student with a record, or only the logins above; and how many messages it answers a day for all
			// students together, the code's 300 until then.
			'tutor_open'                    => 'students',
			'tutor_site_turns'              => 300,
			// On by default: a mentor logging in otherwise lands on a wp-admin
			// screen that shows them nothing they can use.
			'mentor_home'                   => true,
			// Students module, mirroring the mentors settings above.
			'student_home'                  => true,
			'student_on_inactive'           => 'revoke',
			// Mentor applications (1.122.31): the public form, off until an Administrator switches it
			// on, for the reason the other two forms' switches give; who is told of a new application,
			// every Administrator while it is empty; the link the selection email gives a selected
			// applicant to join the mentors' course, which an Administrator fills in and no code
			// holds; and how many days a selected applicant has before the application lapses.
			'mentor_applications_enabled'   => false,
			// Make mentors from applications (1.122.33): whether a selected applicant whose course shows,
			// or for whom The course is completed is pressed, is made a mentor on the site. Off until the
			// launch (owner item 1), since on means accounts made, invitations sent and rows written to
			// the shared base, which somebody decides on the day rather than an update deciding it.
			'mentor_activation_enabled'     => false,
			'mentor_notify'                 => '',
			'mentor_course_link'            => '',
			'mentor_lapse_days'             => 90,
			// Whether a selected applicant whose course does not show is reminded of it by email, twice at most
			// (`WPCPM_Mentor_Reminders`). Off until an Administrator turns it on: on means emails to people.
			'mentor_course_reminders'       => false,

			// Student registrations (1.123.54): whether students can register through the form on this
			// site, and the Current Stage of the institutions it offers. Off by default: on means
			// accepting writes into the shared Airtable base from anybody on the internet, which a
			// person decides on the day rather than an update deciding it. Confirmed alone, since an
			// institution that is not yet confirmed has no students to register.
			'student_registrations_enabled' => false,
			'student_registration_stages'   => array( 'Confirmed' ),

			// Interest from students (1.123.64): whether the student interest form takes anything, and
			// who is told of a new interest, every Administrator while it is empty. On by default,
			// unlike the forms above: the form writes nothing to Airtable and makes no account, and it
			// is drawn only where an editor has placed it on a page.
			'student_interest_open'         => true,
			'student_interest_notify'       => '',

			// Quiet students: a daily list of students with no activity for a while. `off` computes
			// nothing, `preview` shows Administrators the list and mails nobody, `on` also sends the
			// reminders. Off until a person says otherwise; two weeks is the quiet that starts the list.
			'student_flags_mode'            => 'off',
			'student_quiet_days'            => 14,

			// Cohort planning: how many students one mentor takes, for the cohort timeline's places
			// (1.123.68). Three by default.
			'students_per_mentor'           => 3,

			// The hours mentors gave: whether the Mentor Report Card asks for them once a month. Off until a person
			// turns it on: nobody is asked before the Privacy Notice says so.
			'mentor_hours_ask'              => false,

			// New students: the first-week checklist card on the Student Report Card. Off until a person
			// turns it on; the time it first goes on decides who counts as new.
			'student_checklist_enabled'     => false,

			// Institutions module. The countries table is read for the same reason as
			// the three lookup tables above: an institution's country arrives as a bare
			// record ID, and it is the country that says which manager looks after it.
			'countries_table'               => 'tbltB7GSRoTtSi4Ps',
			'countries_name_field'          => 'Name',
			// The `Current Stage` an approved application is created at, and the stages
			// that count as being in the pipeline. An institution whose stage leaves this
			// list is treated like a mentor who is no longer Active.
			'institution_new_stage'         => 'First Contact Made',
			'institution_active_stages'     => array( 'First Contact Made', 'Info Sent', 'Waiting on Reply', 'Under Review', 'Call Scheduled', 'Agreement Sent', 'Confirmed', 'Student' ),
			// Off by default for the same reason as the welcome email: a sync that
			// creates accounts should do so because somebody asked it to, not because
			// the files were updated.
			'institution_provision'         => false,
			'institution_on_inactive'       => 'revoke',
			'institution_home'              => true,
			// Institutions off Airtable, release 2: off, Airtable keeps the record of institutions and the
			// sync reads its Institutions and Countries tables; on, from the switch, the site keeps the
			// record and reads neither table, and every change is copied to Airtable. One setting turns
			// both on, so there is no moment when the site writes without a copy or reads Airtable while
			// it writes. Off by default: the switch is a day the program chooses.
			'institutions_on_site'          => false,
			// Students and mentors off Airtable, release 1: on, each students and mentors sync also fills the site's own
			// record of students and mentors from Airtable, in a phase of its own after its last one; no page reads that
			// record yet. Off by default, and off on the live site until the product owner turns it on.
			'people_shadow'                 => false,
			// Students and mentors off Airtable, release 2: on, the site keeps the record of students and mentors, both
			// syncs stop reading Airtable for them and the site sends their emails. Read only through
			// `WPCPM_People::on_site()`; turned on only by `wp wpcredits people_switch`, in its seventh step, and off only
			// through `WPCPM_People_Switch::off()`. Off by default: the move is a day the program chooses.
			'people_on_site'                => false,
			// The Sponsors module (design spec of 4 September 2026, section 5).
			'sponsor_home'                  => true,
			'sponsor_on_inactive'           => 'keep',
			'sponsor_notify'                => '',
			'logo_max_kb'                   => 1024,
			// The Tools section: students see it by default, mentors only when the program says
			// so (sponsors design spec of 4 September 2026, section 6.5). There is no switch for
			// managers: the Administrator Dashboard shows every live offer with its audience.
			'tools_students'                => true,
			'tools_mentors'                 => false,
			// Below this many available codes, one mail to the sponsor and one to the assigned
			// manager, once per crossing (section 6.6). Each offer can set its own.
			'offer_low_stock'               => 10,
			// The public sponsor application form (Sponsors design spec of 4 September 2026,
			// section 9.2). Off until a manager switches it on, for the reason the institution
			// switch gives: on means accepting writes from anybody on the internet, which is a
			// decision somebody makes rather than a side effect of installing an update.
			'sponsor_applications_enabled'  => false,
			'sponsor_tiers_live'            => false,
			'sponsor_tier_grace_until'      => '2026-12-31',
			// The public application form. Off until the page that hosts it exists,
			// because on means accepting submissions from anybody on the internet.
			'applications_enabled'          => false,
			// How long each kind of application is kept, in days. Spam goes quickly,
			// a rejection stays long enough to recognize the same institution applying
			// again, and approved ones are kept for ever (0): they are the audit trail
			// of who was let in.
			'application_spam_days'         => 30,
			'application_rejected_days'     => 365,
			'application_approved_days'     => 0,
			// The connecting address whose forwarded header the application form believes, or
			// empty for none. Empty is right on this host, where `REMOTE_ADDR` is the client.
			'application_trusted_proxy'     => '',
			// The signed-agreement upload. The size cap and the daily count per
			// institution are what stops a Subscriber-based account filling the disk.
			// `agreement_notify` is who is emailed about institutions, comma-separated:
			// a new application, an upload, the reminder, the template notice and a last
			// member leaving, since `WPCPM_Institutions::notify_managers()` writes to it
			// unless told another key; empty means every account that can manage the
			// program, so the queue is never silently nobody's job. The key kept its name
			// when its label became "Who is emailed about institutions" in 1.123.26. An upload nobody has looked at for
			// `agreement_review_days` is overdue and goes in the reminder; a withdrawn
			// or returned file is deleted after `agreement_discard_days`, an accepted
			// one never, because it is the agreement.
			'agreement_max_mb'              => 10,
			'agreement_uploads_per_day'     => 5,
			// Template generations per institution per day. Each one is a post, an Airtable
			// write and a document, and ten is more than getting the name right takes.
			'agreement_generations_per_day' => 10,
			'agreement_review_days'         => 3,
			// An application from an institution, a mentor or a sponsor that has waited longer than this is
			// named in Monday's email (`WPCPM_Applications_Weekly`), and an institution's is then overdue.
			'application_remind_days'       => 7,
			'agreement_notify'              => '',
			// The semester report approval flow (design of 4 September 2026): the daily
			// drafting job, how long a semester with unfinished rows waits, who hears of a draft.
			'report_autodraft'              => true,
			'report_autodraft_grace_days'   => 45,
			'report_notify'                 => '',
			// Who an institution's country routes to (Institutions off Airtable, R1): each country's
			// own Administrator and each region's, and the countries moved out of the region the
			// plugin ships. Cleaned by `WPCPM_Institution_Areas`.
			'institution_areas'             => array(
				'countries' => array(),
				'regions'   => array(),
			),
			'institution_regions'           => array(),
			// Where the wording actually lives, for the Agreement template card's link to it on the
			// Institutions screen. Deliberately empty by default and deliberately not in the code:
			// the document is editable by anyone holding its link, so the link belongs on the site
			// rather than in a public repository.
			'agreement_doc_url'             => '',
			'agreement_discard_days'        => 30,
			// Roster import by institutions. Off until it has run on the pilot, since
			// every import is a write to the shared base.
			'import_enabled'                => false,
			// Deleting from the Student Duplicate Finder. Off until a manager turns it on: every
			// delete removes rows from the shared base (1.102.0).
			'duplicate_delete_enabled'      => false,
			// Days an invitation to join an institution's account is kept once it has
			// lapsed, so a manager can still see who was invited and never came.
			'invite_retention_days'         => 30,

			// Which roles must present a second factor at login, laid over the Two Factor
			// plugin. Administrators and institutions by default: those two see other people's
			// data, and both are small enough groups to help one by one. Mentors are a
			// deliberate omission until the program tells them it is coming, and students are
			// left to choose for themselves. An empty list requires it of nobody.
			'two_factor_roles'              => array( 'administrator', 'wpcpm_institution' ),

			// Claude access through the MCP Adapter plugin (design of 24 October 2026, decision 5): a few
			// read-only answers from the site's own records, for the Administrators on the list. Off, and
			// nobody on the list, until an Administrator decides otherwise: on means an account can ask
			// the site questions from outside it, which is not a thing to inherit from an update.
			// `mcp_users` holds account IDs, lowest first (`user_ids()`); the two ceilings are per
			// account, across every answer; `mcp_people_per_hour` is a third, per account too, over
			// the answers that look people up (Phase B), counted on top of the first two;
			// `mcp_log_days` is how long a log row of an answer or a refusal is kept.
			'mcp_enabled'                   => false,
			'mcp_users'                     => array(),
			'mcp_calls_per_hour'            => 120,
			'mcp_calls_per_day'             => 600,
			'mcp_people_per_hour'           => 40,
			'mcp_log_days'                  => 90,

			// Tool - Mentor Status Checker. Prefixed so the tool's settings stay
			// visibly separate from the modules' in one shared option.
			'checker_source_status'         => 'Vetted - positive',
			'checker_target_status'         => 'Active',
			'checker_course_slug'           => 'wordpress-credits-mentors-course',
			'checker_course_title'          => "WordPress Credits Mentor's Course",
			'checker_completion_phrase'     => 'Completed the course',
			'checker_timeline_filter'       => 'meta',
			'checker_max_pages'             => 15,
			'checker_batch_size'            => 3,
			'checker_request_delay'         => 0,
			'checker_cache_ttl'             => 12 * HOUR_IN_SECONDS,
			// Off by default: promoting a mentor is a write to a shared base.
			'checker_cron_enabled'          => false,
			'checker_cron_promotes'         => false,
			// Stop checking mentors in Airtable (1.122.33): the checker reads the applications selected
			// on this site first and, until a person ticks this, Airtable's mentors holding the source
			// status after them. A stop, so that a save of the checker's screen from a page loaded
			// before this existed, which posts no box, leaves Airtable's mentors checked.
			'checker_skip_airtable'         => false,
			// The Slack incoming webhook the message after a promotion goes to, and the channel the
			// message asks administrators to add the mentors to. Empty: no message. The channel has no
			// default because this code is published and the channel is private.
			'checker_slack_webhook'         => '',
			'checker_slack_channel'         => '',

			// Tool - Emails. The address the signature and footer every email ends with names for
			// questions (`{program_contact}`), which the Administrators read. Empty until they name the
			// mailbox, and the footer then leaves that sentence out.
			'mail_contact'                  => '',
		);
	}

	/**
	 * The settings each form saves, by the scope it posts: a card of the Settings page
	 * (`WPCPM_Settings_Cards`), a tab of the Settings screen in wp-admin
	 * (`WPCPM_Settings_Screen::tab_scope()`), or `tool:` and a tool's ID (`WPCPM_Tool::id()`) for the
	 * settings that tool keeps on its own screen.
	 *
	 * `save()` given a scope reads that scope's settings and leaves every other setting as it was,
	 * so the Save on one card cannot switch off a box, or reset a rule, that another card draws. Every
	 * setting is in exactly one scope, and the Mail tab, which saves nothing, has none
	 * (bin/test-settings.php holds both). The tables and columns no screen drew sit with the
	 * rest of the connection; `advanced-tab` holds the other settings that had no control, and
	 * `people-record` the switch of the students' and mentors' record, alone.
	 *
	 * **A scope's name is never used again for another set.** A page opened before a set changed
	 * posts the old name with the old set's boxes. Read as the new set, every box that page did not
	 * draw would count as unticked, so `people`, `institutions`, `sponsors` and `advanced`, the
	 * tabs of before 1.123.144, name no scope and a form that posts one writes nothing. Nor does `tool:emails`, whose one
	 * setting is the card `mail-contact` now.
	 *
	 * @return array<string, string[]> Scope => the settings it saves.
	 */
	public static function scopes() {
		return array(
			'connection'                 => array(
				'api_token',
				'schema_token',
				'base_id',
				'mentors_table',
				'reports_table',
				'students_table',
				'institutions_table',
				'teams_table',
				'tutors_table',
				'feedback_table',
				'countries_table',
				'institutions_name_field',
				'teams_name_field',
				'countries_name_field',
				'mentor_status',
			),
			'public-forms'               => array(
				'student_registrations_enabled',
				'student_registration_stages',
				'student_interest_open',
				'mentor_applications_enabled',
				'applications_enabled',
				'sponsor_applications_enabled',
			),
			'who-is-emailed'             => array(
				'student_interest_notify',
				'mentor_notify',
				'agreement_notify',
				'report_notify',
				'sponsor_notify',
				// The first moved here from `agreements-reports` in 1.123.169. Neither name had to change: a number is
				// written only when a form posts it, so a page from before the move changes neither.
				'agreement_review_days',
				'application_remind_days',
			),
			'student-mentor-emails'      => array(
				'send_welcome_email',
				'mentor_assigned_email',
			),
			'mail-contact'               => array(
				'mail_contact',
			),
			'students-on-program'        => array(
				'student_statuses',
				'past_statuses',
				'student_on_inactive',
			),
			'student-report-card'        => array(
				'student_home',
				'student_checklist_enabled',
			),
			'quiet-students'             => array(
				'student_flags_mode',
				'student_quiet_days',
			),
			'mentor-applications'        => array(
				'mentor_activation_enabled',
				'mentor_course_link',
				'mentor_lapse_days',
				'mentor_course_reminders',
			),
			'mentors-on-program'         => array(
				'on_inactive',
				'mentor_home',
				'students_per_mentor',
				'mentor_hours_ask',
			),
			// The Mentor Status Checker's four cards (WPCPM_Mentor_Checker_Cards).
			'mentor-check'               => array(
				'checker_cron_enabled',
				'checker_cron_promotes',
			),
			'mentor-check-slack'         => array(
				'checker_slack_webhook',
				'checker_slack_channel',
			),
			'mentor-check-profiles'      => array(
				'checker_course_title',
				'checker_course_slug',
				'checker_completion_phrase',
				'checker_timeline_filter',
				'checker_max_pages',
				'checker_batch_size',
				'checker_request_delay',
				'checker_cache_ttl',
			),
			'mentor-check-airtable'      => array(
				'checker_source_status',
				'checker_target_status',
				'checker_skip_airtable',
			),
			'school-accounts'            => array(
				'institution_provision',
				'import_enabled',
				'institution_home',
				'institution_on_inactive',
			),
			'agreements-reports'         => array(
				'agreement_doc_url',
				'report_autodraft',
				'report_autodraft_grace_days',
			),
			'areas'                      => array(
				'institution_areas',
				'institution_regions',
			),
			'sponsor-accounts'           => array(
				'sponsor_home',
				'sponsor_on_inactive',
				'logo_max_kb',
				'offer_low_stock',
			),
			'sponsor-tools'              => array(
				'tools_students',
				'tools_mentors',
			),
			'sponsor-tiers'              => array(
				'sponsor_tiers_live',
				'sponsor_tier_grace_until',
			),
			// A card with no setting: its Save publishes the Partners page (`WPCPM_Settings_Screen::PUBLISH_PARTNERS`).
			'partners-page'              => array(),
			'need-help'                  => array(
				'handbook_enabled',
				'handbook_access',
				'handbook_limit',
				'handbook_to_mentors',
			),
			'ai-mentor'                  => array(
				'tutor_on',
				'tutor_open',
				'tutor_accounts',
				'tutor_turns',
				'tutor_site_turns',
				'tutor_memory',
			),
			'answer-models'              => array(
				'handbook_model',
				'handbook_backup_model',
			),
			'security'                   => array(
				'two_factor_roles',
				'mcp_enabled',
				'mcp_users',
				'mcp_calls_per_hour',
				'mcp_calls_per_day',
				'mcp_people_per_hour',
				'mcp_log_days',
			),
			// Another set than 1.123.144's, so another name: the record's switch left it for a form of its own.
			'advanced-tab'               => array(
				'institutions_on_site',
				'people_shadow',
				'auto_sync',
				'institution_new_stage',
				'institution_active_stages',
				'application_spam_days',
				'application_rejected_days',
				'application_approved_days',
				'application_trusted_proxy',
				'agreement_max_mb',
				'agreement_uploads_per_day',
				'agreement_generations_per_day',
				'agreement_discard_days',
				'invite_retention_days',
			),
			'people-record'              => array(
				'people_on_site',
			),
			'tool:duplicate-finder'      => array(
				'duplicate_delete_enabled',
			),
		);
	}

	/**
	 * The settings a save of this scope reads: the scope's own, every setting for '' (every scope),
	 * or null for a scope this version does not have.
	 *
	 * The one place a scope is resolved, asked by both `save()` and the settings screen's handler, so
	 * the two cannot come to disagree about what a scope holds. Null is not "every scope": read that
	 * way, a mistyped scope would let one tab's form reset every setting the other tabs hold, so both
	 * refuse it.
	 *
	 * @param string $scope A key of `scopes()`, or ''.
	 * @return string[]|null
	 */
	public static function scope_keys( $scope ) {
		$scope = (string) $scope;

		if ( '' === $scope ) {
			return array_keys( self::defaults() );
		}

		$scopes = self::scopes();

		return isset( $scopes[ $scope ] ) ? $scopes[ $scope ] : null;
	}

	/**
	 * Current settings, merged over defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPT_NAME, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * A record's address in Airtable's own interface, for a link a program manager follows.
	 *
	 * @param string $table_key The settings key holding the table ID: `students_table`,
	 *                          `reports_table` or `feedback_table`.
	 * @param string $record_id The record.
	 * @return string '' when the base, the table or the record is not there to link to.
	 */
	public static function airtable_record_url( $table_key, $record_id ) {
		$settings  = self::get();
		$base      = isset( $settings['base_id'] ) ? trim( (string) $settings['base_id'] ) : '';
		$table     = isset( $settings[ $table_key ] ) ? trim( (string) $settings[ $table_key ] ) : '';
		$record_id = trim( (string) $record_id );

		if ( '' === $base || '' === $table || '' === $record_id ) {
			return '';
		}

		return 'https://airtable.com/' . rawurlencode( $base ) . '/' . rawurlencode( $table ) . '/' . rawurlencode( $record_id );
	}

	/**
	 * Read a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback when the key is unknown.
	 * @return mixed
	 */
	public static function get_value( $key, $fallback = null ) {
		$settings = self::get();

		return array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Persist a settings array after sanitizing it.
	 *
	 * Given a scope, a key of `scopes()`, the save reads that scope's settings alone: a switch of the
	 * scope that the input lacks is off, since the scope's form draws its box and an unticked box
	 * posts nothing, and every setting outside the scope stays as it was, whatever the input holds
	 * for it. A scope this version does not have writes nothing. Given none, the save is every
	 * scope's, by the rules the screen's single form was saved by: every setting is read, eleven are
	 * written whatever the input holds (the four leaving rules, four switches of the Students and
	 * mentors tab and the checker's three), and every other setting only when the input holds it.
	 * Code outside the Settings screen that changes a setting or two writes through `patch()`.
	 *
	 * @param array  $input Raw input, typically from $_POST.
	 * @param string $scope A key of `scopes()`, or '' for every scope.
	 * @return array The saved settings, or the settings as they are when nothing was written.
	 */
	public static function save( array $input, $scope = '' ) {
		$scope = (string) $scope;
		$keys  = self::scope_keys( $scope );
		$drawn = isset( $input[ self::FIELD_DRAWN ] ) ? self::drawn_from( $input[ self::FIELD_DRAWN ] ) : null;

		unset( $input[ self::FIELD_DRAWN ] );

		if ( null === $keys ) {
			return self::get();
		}

		if ( '' !== $scope ) {
			$reads = array_fill_keys( $keys, true );

			foreach ( self::defaults() as $key => $default ) {
				if ( ! isset( $reads[ $key ] ) ) {
					unset( $input[ $key ] );
				} elseif ( is_bool( $default ) && ! array_key_exists( $key, $input ) && ( null === $drawn || isset( $drawn[ $key ] ) ) ) {
					// Unticked: a box posts nothing then. A form that says what it drew and does not name this box was
					// open since before the box existed (1.123.160), and the setting stays as stored.
					$input[ $key ] = false;
				}
			}
		}

		$saved = self::write( $input, $keys, $drawn );

		// Every save of How answers are made forgets which provider offers the model, the model moved or not:
		// pressing Save there is how an Administrator who put the key right at the provider has it looked up
		// again, with nothing else to clear.
		if ( 'answer-models' === $scope && class_exists( 'WPCPM_Handbook_Answer' ) ) {
			WPCPM_Handbook_Answer::forget_check();
		}

		return $saved;
	}

	/**
	 * A setting's value as a fingerprint: what a form posts for the value it was drawn with
	 * (`drawn_fields()`), and what a save compares the value it would write, and the value stored
	 * now, with (1.123.58).
	 *
	 * The value is read as text before it is hashed, a boolean as '1' or '', null as '', and a list
	 * item by item with its keys, so a value read back from the database, where an integer can come
	 * back as a numeral, gives the fingerprint the value written gave. A fingerprint, not the value,
	 * so a secret the page shows masked never reaches the page.
	 *
	 * @param mixed $value A setting's value.
	 * @return string 32 hexadecimal characters.
	 */
	public static function fingerprint( $value ) {
		return md5( serialize( self::as_text( $value ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hashed, never stored or read back.
	}

	/**
	 * A value with every scalar in it as text, for `fingerprint()`.
	 *
	 * @param mixed $value A setting's value.
	 * @return string|array
	 */
	private static function as_text( $value ) {
		if ( is_array( $value ) ) {
			$text = array();

			foreach ( $value as $key => $item ) {
				$text[ (string) $key ] = self::as_text( $item );
			}

			return $text;
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The hidden fields a settings form carries: for every setting of its scope, the fingerprint of
	 * the value the page is drawn with (1.123.58). `WPCPM_Settings_Screen::open_settings_form()`
	 * prints them, so a tab's form and a tool's Settings section carry them alike.
	 *
	 * One field a setting rather than one fingerprint of the whole tab: a fingerprint of the tab can
	 * say only that something changed since the page was drawn, and a save would then have to refuse
	 * the whole tab or write it whole; a fingerprint a setting says which setting the person changed
	 * and which changed elsewhere, so the save writes the first and keeps the second. The price is
	 * forty bytes a setting, about a kilobyte on the largest tab.
	 *
	 * @param string $scope A key of `scopes()`.
	 * @return string The fields' markup, or '' for a scope this version does not have.
	 */
	public static function drawn_fields( $scope ) {
		$keys = self::scope_keys( (string) $scope );

		if ( null === $keys || '' === (string) $scope ) {
			return '';
		}

		$settings = self::get();
		$fields   = '';

		foreach ( $keys as $key ) {
			$fields .= sprintf(
				'<input type="hidden" name="%1$s[%2$s]" value="%3$s" />',
				esc_attr( self::FIELD_DRAWN ),
				esc_attr( $key ),
				esc_attr( self::fingerprint( array_key_exists( $key, $settings ) ? $settings[ $key ] : null ) )
			);
		}

		return $fields;
	}

	/**
	 * The fingerprints a form posted, by setting: only a known setting's, and only a fingerprint's
	 * shape, so a hand-made post can do no more than a form posting no fingerprint at all.
	 *
	 * @param mixed $posted What the form posted under `FIELD_DRAWN`.
	 * @return array<string, string>
	 */
	public static function drawn_from( $posted ) {
		$drawn    = array();
		$defaults = self::defaults();

		if ( ! is_array( $posted ) ) {
			return $drawn;
		}

		foreach ( $posted as $key => $print ) {
			if ( is_string( $key ) && array_key_exists( $key, $defaults ) && is_string( $print ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $print ) ) {
				$drawn[ $key ] = $print;
			}
		}

		return $drawn;
	}

	/**
	 * Why the last save or patch did not write each setting it refused, by setting (1.123.58).
	 *
	 * @return array<string, string>
	 */
	public static function last_refused() {
		return self::$refused;
	}

	/**
	 * The settings the last save kept as stored because they changed since the page was drawn
	 * (1.123.58).
	 *
	 * @return string[]
	 */
	public static function last_kept() {
		return self::$kept;
	}

	/**
	 * Refuse one setting in the write under way: its stored value stays, and the sentence says why.
	 *
	 * @param array  $clean    The settings the write builds, by reference.
	 * @param array  $current  The settings as stored.
	 * @param string $key      The setting.
	 * @param string $sentence Why.
	 */
	private static function refuse( array &$clean, array $current, $key, $sentence ) {
		$clean[ $key ]         = array_key_exists( $key, $current ) ? $current[ $key ] : self::defaults()[ $key ];
		self::$refused[ $key ] = (string) $sentence;
	}

	/**
	 * Write the settings given, each by the rule `save()` applies to it, and leave every other
	 * setting exactly as stored.
	 *
	 * For code that changes a setting or two outside the Settings screen, such as the handbook's
	 * move off a retired model. `save()` is the wrong door for that: with no scope it keeps the
	 * single form's rules, which write the four leaving rules and seven switches from whatever input
	 * they are handed, so a one-setting save switches those seven off and puts each rule at its
	 * fallback answer. A patch fills in nothing absent. It writes the settings it holds, puts back a
	 * setting that cannot be blank only when it holds that one, stamps the settings version only
	 * when it holds "Currently mentoring", reschedules the daily check only when it changed one
	 * of the checker's settings, and compiles the tracks only when it changed a status list, the
	 * question the settings handler asks after a save (decision 14).
	 *
	 * A status list is asked the two questions that handler asks before a save: one that would take
	 * a live track's status out of "Currently mentoring" (`tracks_dropped_by()`), or put one among
	 * the past statuses (`tracks_ended_by()`), is left as stored, and the rest of the patch is
	 * written. There is no screen to say so on, so a caller that needs to know compares the list it
	 * gets back with the one it sent.
	 *
	 * @param array $changes Setting => raw value, as `save()` is handed them.
	 * @param bool  $dry     True to work out what would be written and write nothing: the settings
	 *                       as they would be written come back, `last_refused()` is filled, and
	 *                       nothing is stored, flashed, stamped, scheduled or compiled.
	 * @return array The settings as written, or as they would be written for a dry patch.
	 */
	public static function patch( array $changes, $dry = false ) {
		if ( array() !== self::tracks_dropped_by( $changes ) ) {
			unset( $changes['student_statuses'], $changes[ self::FIELD_DRAWN_STATUSES ] );
		}

		if ( array() !== self::tracks_ended_by( $changes ) ) {
			unset( $changes['past_statuses'] );
		}

		$current = self::get();
		$saved   = self::write( $changes, array_keys( array_intersect_key( $changes, self::defaults() ) ), null, (bool) $dry );

		if ( ! $dry && class_exists( 'WPCPM_Track_Live' ) && self::changed( $current, $saved, array( 'student_statuses', 'past_statuses' ) ) ) {
			WPCPM_Track_Live::rebuild();
		}

		return $saved;
	}

	/**
	 * Whether a posted value is what a person types into a field: text or a number.
	 *
	 * @param mixed $value The value as posted.
	 * @return bool
	 */
	private static function is_typed( $value ) {
		return is_string( $value ) || is_int( $value ) || is_float( $value );
	}

	/**
	 * Sanitize and store the settings a save or a patch reads, and leave every other setting as
	 * stored.
	 *
	 * @param array                      $input Raw input, typically from $_POST.
	 * @param string[]                   $keys  The settings this write reads.
	 * @param array<string, string>|null $drawn The fingerprints the form was drawn with, by setting
	 *                                          (`drawn_from()`), or null for a write that carries none:
	 *                                          a patch, or a form from before.
	 * @param bool                       $dry   True to return the settings as they would be written and do
	 *                                          nothing after: no option, flash, version stamp or schedule.
	 * @return array The settings as written.
	 */
	private static function write( array $input, array $keys, $drawn = null, $dry = false ) {
		$current       = self::get();
		$reads         = array_fill_keys( $keys, true );
		$clean         = $current;
		self::$refused = array();
		self::$kept    = array();

		// An empty token field means "leave the stored token alone" - the UI only
		// ever renders a masked placeholder, so blank must not wipe the secret. Once the site keeps
		// both records nothing uses the token, and the word "remove" takes it away, as for the
		// schema token below. The word is never stored as a token: while a record is still in
		// Airtable the syncs need the token, and it stays as it is. A value that cleans to nothing
		// is no token either, and leaves the stored one alone. The word and the mask are told by
		// the cleaned value as well as the typed one, since the cleaned value is what would be
		// stored: tags around either are gone by then. A token is typed text: anything else posted
		// under its name, a list for one, is no value.
		if ( isset( $input['api_token'] ) && self::is_typed( $input['api_token'] ) ) {
			$typed = trim( (string) wp_unslash( $input['api_token'] ) );
			$token = sanitize_text_field( $typed );

			if ( 'remove' === strtolower( $typed ) || 'remove' === strtolower( $token ) ) {
				if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() && ! empty( $current['institutions_on_site'] ) ) {
					$clean['api_token'] = '';
				}
			} elseif ( '' !== $token && ! self::is_mask( $typed ) && ! self::is_mask( $token ) ) {
				$clean['api_token'] = $token;
			}
		}

		// The schema token is the same secret in a second field, kept apart so the everyday
		// token never carries the right to change the base's structure (the design's 7.2).
		// Blank leaves it alone, as above, and the word "remove" clears it, because a field
		// that only ever shows a mask has no other way to say "take it away". The word, the
		// mask and a blank are told by the cleaned value as well as the typed one, as above.
		if ( isset( $input['schema_token'] ) && self::is_typed( $input['schema_token'] ) ) {
			$schema = trim( (string) wp_unslash( $input['schema_token'] ) );
			$kept   = sanitize_text_field( $schema );

			if ( 'remove' === strtolower( $schema ) || 'remove' === strtolower( $kept ) ) {
				$clean['schema_token'] = '';
			} elseif ( '' !== $kept && ! self::is_mask( $schema ) && ! self::is_mask( $kept ) ) {
				$clean['schema_token'] = $kept;
			}
		}

		foreach ( array( 'base_id', 'mentors_table', 'reports_table', 'students_table', 'tutors_table', 'feedback_table', 'institutions_table', 'teams_table', 'countries_table', 'institutions_name_field', 'teams_name_field', 'countries_name_field', 'institution_new_stage' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = sanitize_text_field( wp_unslash( $input[ $key ] ) );
			}
		}

		if ( isset( $input['mentor_status'] ) ) {
			$clean['mentor_status'] = sanitize_text_field( wp_unslash( $input['mentor_status'] ) );
		}

		// "Currently mentoring" through `student_statuses_from()`, which leaves the stored list alone
		// when the Settings form carried it back unchanged (BUILDER-3); the other three as posted. A
		// list posted as boxes keeps the order it is stored in (`kept_in_stored_order()`), so a Save
		// that changed nothing writes it back as it was.
		$statuses = self::student_statuses_from( $input );

		if ( null !== $statuses ) {
			$clean['student_statuses'] = $statuses;
		}

		foreach ( array( 'past_statuses', 'institution_active_stages', 'student_registration_stages', 'two_factor_roles' ) as $list_key ) {
			if ( isset( $input[ $list_key ] ) ) {
				$raw  = wp_unslash( $input[ $list_key ] );
				$list = self::clean_list( $raw );

				$clean[ $list_key ] = is_array( $raw ) ? self::kept_in_stored_order( $list, self::clean_list( isset( $current[ $list_key ] ) ? $current[ $list_key ] : array() ) ) : $list;
			}
		}

		// The accounts that may connect to the MCP address, as whole numbers, lowest first: the Security
		// tab posts the boxes ticked, behind an empty value that makes unticking every one still a post,
		// so the order the page drew them in is of no weight and there is no stored order to keep. An ID
		// saved for an account that no longer exists or no longer holds the capability does no harm, since
		// the MCP address asks for the capability on every request, and the next Save of the tab drops it,
		// since the tab no longer draws it.
		if ( isset( $input['mcp_users'] ) ) {
			$clean['mcp_users'] = self::user_ids( wp_unslash( $input['mcp_users'] ) );
		}

		// This rule and ten settings further down (the other three leaving rules and seven switches)
		// are written from whatever input a write reads them from, absent included: a radio always
		// posts one of its answers, and a box left unticked posts nothing. So each is written only
		// by a save that reads it or a patch that holds it, and another tab's Save leaves it alone.
		if ( isset( $reads['on_inactive'] ) ) {
			$clean['on_inactive'] = ( isset( $input['on_inactive'] ) && 'keep' === $input['on_inactive'] ) ? 'keep' : 'revoke';
		}

		// Keep by default: a sponsor that pauses keeps its accounts, and a manager who wants them
		// gone says so (design spec of 4 September 2026, section 5.2, phase 4).
		if ( isset( $reads['sponsor_on_inactive'] ) ) {
			$clean['sponsor_on_inactive'] = ( isset( $input['sponsor_on_inactive'] ) && 'revoke' === $input['sponsor_on_inactive'] ) ? 'revoke' : 'keep';
		}

		if ( isset( $input['logo_max_kb'] ) ) {
			$clean['logo_max_kb'] = max( 100, min( 8192, (int) $input['logo_max_kb'] ) );
		}

		if ( isset( $input['offer_low_stock'] ) ) {
			// One is the smallest threshold that means anything; a thousand is above any pool
			// the program has seen (section 6.2 caps a pool at five thousand codes).
			$clean['offer_low_stock'] = max( 1, min( 1000, (int) $input['offer_low_stock'] ) );
		}

		if ( array_key_exists( 'sponsor_tier_grace_until', $input ) ) {
			$clean['sponsor_tier_grace_until'] = self::date_or_stored( $input['sponsor_tier_grace_until'], $clean['sponsor_tier_grace_until'] );
		}

		foreach ( array( 'handbook_model', 'handbook_backup_model' ) as $model_key ) {
			if ( isset( $input[ $model_key ] ) ) {
				$clean[ $model_key ] = sanitize_text_field( $input[ $model_key ] );
			}
		}

		if ( isset( $input['handbook_access'] ) ) {
			$access = sanitize_key( $input['handbook_access'] );

			$clean['handbook_access'] = in_array( $access, array( 'mentor', 'program', 'any', 'manage' ), true ) ? $access : 'mentor';
		}

		// Off, preview or on; anything else, off, so a typo never starts the mailing.
		if ( isset( $input['student_flags_mode'] ) ) {
			$flags_mode = sanitize_key( $input['student_flags_mode'] );

			$clean['student_flags_mode'] = in_array( $flags_mode, array( 'off', 'preview', 'on' ), true ) ? $flags_mode : 'off';
		}

		if ( isset( $input['handbook_limit'] ) ) {
			$clean['handbook_limit'] = max( 0, min( 200, (int) $input['handbook_limit'] ) );
		}

		// One login a line, trimmed, blank lines left out; what a login must match is the account's own, and
		// `WPCPM_Tutor::may_chat()` compares without regard to case.
		if ( isset( $input['tutor_accounts'] ) && is_string( $input['tutor_accounts'] ) ) {
			$logins = array_filter(
				array_map(
					static function ( $line ) {
						return sanitize_text_field( $line );
					},
					preg_split( '/\R/', $input['tutor_accounts'] )
				),
				static function ( $line ) {
					return '' !== $line;
				}
			);

			$clean['tutor_accounts'] = implode( "\n", $logins );
		}

		if ( isset( $input['tutor_turns'] ) ) {
			$clean['tutor_turns'] = max( 1, min( 200, (int) $input['tutor_turns'] ) );
		}

		// Every student unless the list is chosen, so a typo never shuts the students out.
		if ( isset( $input['tutor_open'] ) ) {
			$clean['tutor_open'] = 'listed' === sanitize_key( (string) $input['tutor_open'] ) ? 'listed' : 'students';
		}

		// Something that is not a number keeps the saved cap: read as 0 it would leave the whole site one message a day.
		if ( isset( $input['tutor_site_turns'] ) && is_numeric( $input['tutor_site_turns'] ) ) {
			$clean['tutor_site_turns'] = max( 1, min( 10000, (int) $input['tutor_site_turns'] ) );
		}

		// Every boolean of the form arrives from the handler on every save, because an unchecked
		// checkbox posts nothing and "absent" would otherwise be indistinguishable from "off".
		if ( array_key_exists( 'handbook_enabled', $input ) ) {
			$clean['handbook_enabled'] = ! empty( $input['handbook_enabled'] );
		}

		if ( array_key_exists( 'handbook_to_mentors', $input ) ) {
			$clean['handbook_to_mentors'] = ! empty( $input['handbook_to_mentors'] );
		}

		if ( array_key_exists( 'tutor_on', $input ) ) {
			$clean['tutor_on'] = ! empty( $input['tutor_on'] );
		}

		if ( array_key_exists( 'tutor_memory', $input ) ) {
			$clean['tutor_memory'] = ! empty( $input['tutor_memory'] );
		}

		foreach ( array( 'send_welcome_email', 'auto_sync', 'mentor_home', 'student_home' ) as $flag ) {
			if ( isset( $reads[ $flag ] ) ) {
				$clean[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		if ( isset( $reads['student_on_inactive'] ) ) {
			$clean['student_on_inactive'] = ( isset( $input['student_on_inactive'] ) && 'keep' === $input['student_on_inactive'] ) ? 'keep' : 'revoke';
		}

		// Institutions module.
		if ( isset( $reads['institution_on_inactive'] ) ) {
			$clean['institution_on_inactive'] = ( isset( $input['institution_on_inactive'] ) && 'keep' === $input['institution_on_inactive'] ) ? 'keep' : 'revoke';
		}

		if ( isset( $input['agreement_doc_url'] ) ) {
			$url  = esc_url_raw( trim( wp_unslash( $input['agreement_doc_url'] ) ), array( 'https' ) );
			$host = $url ? strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) : '';

			// Google only, and https only: this value is rendered as a link on an admin screen,
			// and a free-text URL field there is a redirect waiting to happen. A link typed that the
			// rule would save as none is refused, the stored link kept (SET-03, 1.123.58).
			$typed = is_string( $input['agreement_doc_url'] ) ? trim( wp_unslash( $input['agreement_doc_url'] ) ) : '';

			if ( in_array( $host, array( 'docs.google.com', 'drive.google.com' ), true ) ) {
				$clean['agreement_doc_url'] = $url;
			} elseif ( '' === $typed ) {
				$clean['agreement_doc_url'] = '';
			} else {
				self::refuse( $clean, $current, 'agreement_doc_url', __( 'Give a link that starts with https://docs.google.com/ or https://drive.google.com/. The link saved before was kept.', 'wpcredits-program-manager' ) );
			}
		}

		// Who hears about an agreement upload, a drafted report or a sponsor's interest (`addresses()`).
		// The form posts each list as its text input's text, or, where it lists the program managers,
		// as the boxes ticked beside its Other addresses line (`agreement_notify[]` and so on), every
		// entry split the way the text is, so both write the same list for the same addresses, and the
		// boxes keep the order the list is stored in, as the status lists do.
		foreach ( self::NOTIFY_LISTS as $notify_key ) {
			// The box above the list, "Every Administrator":
			// ticked, the list is written empty and what it holds is not read (1.123.58).
			if ( ! empty( $input[ $notify_key . self::EVERYONE_SUFFIX ] ) ) {
				$clean[ $notify_key ] = '';

				continue;
			}

			if ( ! isset( $input[ $notify_key ] ) ) {
				continue;
			}

			$raw       = wp_unslash( $input[ $notify_key ] );
			$addresses = self::addresses( $raw );
			$wrong     = self::not_addresses( $raw );

			// A typed entry that is no address refuses the list, rather than the list saved without it:
			// with one address typed wrong, the list would be empty, which mails every Administrator
			// account (SET-02, 1.123.58). And a list the save would empty is refused too, for the same
			// reason: an empty list is never what a person meant by unticking the last box.
			if ( array() !== $wrong ) {
				self::refuse(
					$clean,
					$current,
					$notify_key,
					sprintf(
						/* translators: %s: the entries that are not email addresses, in quotes, separated by commas. */
						_n( '%s is not an email address, so the list was not saved. Correct it or remove it, then save again.', '%s are not email addresses, so the list was not saved. Correct them or remove them, then save again.', count( $wrong ), 'wpcredits-program-manager' ),
						'"' . implode( '", "', $wrong ) . '"'
					)
				);

				continue;
			}

			if ( array() === $addresses ) {
				self::refuse( $clean, $current, $notify_key, __( 'Name at least one address, or tick the box above to mail every Administrator account.', 'wpcredits-program-manager' ) );

				continue;
			}

			if ( is_array( $raw ) ) {
				$addresses = self::kept_in_stored_order( $addresses, self::addresses( isset( $current[ $notify_key ] ) ? (string) $current[ $notify_key ] : '' ) );
			}

			$clean[ $notify_key ] = implode( ',', $addresses );
		}

		// The mentors' course invitation link, which the selection email gives a selected applicant: an
		// https link or none. It goes to a stranger in an email the site sends, so a link that is not
		// https, or not a link, is saved as none rather than mailed.
		if ( isset( $input['mentor_course_link'] ) ) {
			$typed = is_string( $input['mentor_course_link'] ) ? trim( wp_unslash( $input['mentor_course_link'] ) ) : '';
			$link  = '' !== $typed ? esc_url_raw( $typed, array( 'https' ) ) : '';

			if ( is_string( $link ) && 0 === strpos( $link, 'https://' ) ) {
				$clean['mentor_course_link'] = $link;
			} elseif ( '' === $typed ) {
				$clean['mentor_course_link'] = '';
			} else {
				self::refuse( $clean, $current, 'mentor_course_link', __( 'Give a link that starts with https://. The link saved before was kept.', 'wpcredits-program-manager' ) );
			}
		}

		// The one connecting address whose forwarded header the application form believes.
		// The form's per-address ceiling keys on the client address, and a header anybody can
		// send is not an address: only the edge itself may say who is behind it. On this host
		// `REMOTE_ADDR` is already the client (design spec, open question 9), so the default is
		// empty and no header is trusted. Anything but an IP is dropped rather than kept: the
		// value is compared with `REMOTE_ADDR`, and one that can never match is an empty
		// setting that looks set.
		if ( isset( $input['application_trusted_proxy'] ) ) {
			$proxy = is_string( $input['application_trusted_proxy'] ) ? trim( wp_unslash( $input['application_trusted_proxy'] ) ) : '';

			if ( '' === $proxy || false !== filter_var( $proxy, FILTER_VALIDATE_IP ) ) {
				$clean['application_trusted_proxy'] = $proxy;
			} else {
				self::refuse( $clean, $current, 'application_trusted_proxy', __( 'Give one IP address, such as 192.0.2.10, or leave the box empty. The address saved before was kept.', 'wpcredits-program-manager' ) );
			}
		}

		// Guarded like `handbook_enabled`, unlike the checkboxes above: a write can be handed
		// partial input - a patch always is - and a flag this loop finds absent from that input
		// must stay whatever it already was, not flip to false. The settings form's own handler
		// never hits that case: it forwards every checkbox it renders as a boolean, ticked or
		// not, so unticking one still switches it off through this same guarded read. Absent
		// means "leave alone" for a patch and for a save that names no scope: a save given a
		// scope has already read each of the scope's absent switches as off.
		foreach ( array( 'institution_provision', 'institution_home', 'applications_enabled', 'import_enabled', 'report_autodraft', 'sponsor_home', 'tools_students', 'tools_mentors', 'sponsor_applications_enabled', 'sponsor_tiers_live', 'duplicate_delete_enabled', 'mentor_applications_enabled', 'mentor_activation_enabled', 'mentor_course_reminders', 'student_registrations_enabled', 'student_interest_open', 'student_checklist_enabled', 'mentor_hours_ask', 'mentor_assigned_email', 'mcp_enabled', 'institutions_on_site', 'people_shadow', 'people_on_site', 'handbook_to_mentors' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$clean[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		// Mentor Status Checker.
		foreach ( array( 'checker_source_status', 'checker_target_status', 'checker_course_slug', 'checker_course_title', 'checker_completion_phrase', 'checker_slack_channel' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = sanitize_text_field( wp_unslash( $input[ $key ] ) );
			}
		}

		// The Slack webhook is a secret like the schema token: blank or the mask keeps it, "remove"
		// clears it. Anything else must be a Slack incoming webhook, or the one saved stays and the
		// field says why (`last_refused()`).
		// A value that is not a string, which no form of the plugin's posts, is refused the same way.
		if ( isset( $input['checker_slack_webhook'] ) ) {
			$webhook = is_string( $input['checker_slack_webhook'] ) ? trim( wp_unslash( $input['checker_slack_webhook'] ) ) : null;

			if ( is_string( $webhook ) && 'remove' === strtolower( $webhook ) ) {
				$clean['checker_slack_webhook'] = '';
			} elseif ( '' !== $webhook && ! ( is_string( $webhook ) && self::is_mask( $webhook ) ) ) {
				if ( class_exists( 'WPCPM_Mentor_Checker_Slack' ) && WPCPM_Mentor_Checker_Slack::is_webhook( $webhook ) ) {
					$clean['checker_slack_webhook'] = $webhook;
				} else {
					self::refuse( $clean, $current, 'checker_slack_webhook', __( 'Give the address Slack showed when the incoming webhook was made, or type remove to clear it. The webhook saved before was kept.', 'wpcredits-program-manager' ) );
				}
			}
		}

		// The contact address the emails' footer names: an address, or blank to name none. Anything else
		// keeps the one saved, and the field says why (`last_refused()`): a footer naming
		// a mistyped address would send every question nowhere.
		if ( isset( $input['mail_contact'] ) ) {
			$contact = is_string( $input['mail_contact'] ) ? trim( wp_unslash( $input['mail_contact'] ) ) : null;

			if ( '' === $contact ) {
				$clean['mail_contact'] = '';
			} elseif ( is_string( $contact ) && is_email( $contact ) && sanitize_email( $contact ) === $contact ) {
				$clean['mail_contact'] = $contact;
			} else {
				self::refuse( $clean, $current, 'mail_contact', __( 'Enter one email address, such as program@example.org, or leave the box empty to name none. The address saved before was kept.', 'wpcredits-program-manager' ) );
			}
		}

		if ( isset( $input['checker_timeline_filter'] ) ) {
			$clean['checker_timeline_filter'] = ( 'all' === $input['checker_timeline_filter'] ) ? 'all' : 'meta';
		}

		// Clamped rather than merely cast: a zero page cap would report every
		// mentor as unresolvable, and a zero batch size would stall the run.
		$limits = array(
			'checker_max_pages'             => array( 1, 100 ),
			'checker_batch_size'            => array( 1, 25 ),
			'checker_request_delay'         => array( 0, 5000 ),
			'checker_cache_ttl'             => array( 0, MONTH_IN_SECONDS ),
			// Institutions module. The floors keep a typo from purging today's
			// applications tonight or refusing every upload; the approved-application
			// floor is 0 because 0 is the value that means "keep for ever".
			'application_spam_days'         => array( 1, 365 ),
			'application_rejected_days'     => array( 30, 3650 ),
			'application_approved_days'     => array( 0, 3650 ),
			'agreement_max_mb'              => array( 1, 50 ),
			'agreement_uploads_per_day'     => array( 1, 50 ),
			'agreement_generations_per_day' => array( 1, 100 ),
			'agreement_review_days'         => array( 1, 60 ),
			'application_remind_days'       => array( 1, 60 ),
			'agreement_discard_days'        => array( 7, 365 ),
			'invite_retention_days'         => array( 7, 365 ),
			// A week's floor keeps a typo from drafting every unfinished semester tonight.
			'report_autodraft_grace_days'   => array( 7, 365 ),
			// Two weeks' floor keeps a typo from lapsing tonight everybody selected this month.
			'mentor_lapse_days'             => array( 14, 365 ),
			// A week's floor keeps a typo from calling every student quiet; two months is the longest wait.
			'student_quiet_days'            => array( 7, 60 ),
			// One student a mentor is the least that plans anything; twenty is more than anybody mentors.
			'students_per_mentor'           => array( 1, 20 ),
			// Claude access. One is the least a ceiling can be and still answer: a zero would refuse every
			// question and read as a broken site. A week is the least the log is kept, so a typo cannot
			// empty today's record tonight.
			'mcp_calls_per_hour'            => array( 1, 1000 ),
			'mcp_calls_per_day'             => array( 1, 10000 ),
			// Lookups of people: one is the least that still answers, as above, and 200 an hour the most
			// the ceiling can be set to, since each lookup names up to ten people.
			'mcp_people_per_hour'           => array( 1, 200 ),
			'mcp_log_days'                  => array( 7, 365 ),
		);

		foreach ( $limits as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = max( $range[0], min( $range[1], (int) $input[ $key ] ) );
			}
		}

		foreach ( array( 'checker_cron_enabled', 'checker_cron_promotes', 'checker_skip_airtable' ) as $flag ) {
			if ( isset( $reads[ $flag ] ) ) {
				$clean[ $flag ] = ! empty( $input[ $flag ] );
			}
		}

		// The areas of responsibility and the countries moved between regions, each cleaned by the class
		// that owns them. An areas post that gives a country twice, or names an account that is not an
		// Administrator, is refused as a whole and the stored areas stay (`last_refused()` says why);
		// the moves cannot be wrong that way, so a bad one is simply not made.
		if ( isset( $input['institution_areas'] ) ) {
			$areas = WPCPM_Institution_Areas::clean( wp_unslash( $input['institution_areas'] ), $current['institution_areas'] );

			if ( is_wp_error( $areas ) ) {
				self::refuse( $clean, $current, 'institution_areas', $areas->get_error_message() );
			} else {
				$clean['institution_areas'] = $areas;
			}
		}

		if ( isset( $input['institution_regions'] ) ) {
			$clean['institution_regions'] = WPCPM_Institution_Areas::clean_regions( wp_unslash( $input['institution_regions'] ), $current['institution_regions'] );
		}

		// A page drawn earlier writes only what the person changed on it (SET-01, LOG-03, 1.123.58).
		// The form posted, for every setting of its scope, the fingerprint of the value it was drawn
		// with. A setting posted back as drawn is not the person's change, so the stored value stays,
		// whatever another tab, another Administrator or the command line made it since. A setting the
		// person changed is written, unless the stored value changed since the page was drawn too, to
		// something else: then the stored value stays and the setting is named (`last_kept()`). A
		// setting the form drew no fingerprint for is written as before; a refused one is already back
		// to its stored value. Of two settings that are one answer (`ONE_ANSWER`), either one changed elsewhere holds the
		// other too.
		if ( is_array( $drawn ) ) {
			foreach ( $keys as $key ) {
				if ( ! isset( $drawn[ $key ] ) || array_key_exists( $key, self::last_refused() ) || ! array_key_exists( $key, $clean ) ) {
					continue;
				}

				$mine = self::fingerprint( $clean[ $key ] );

				if ( $mine === $drawn[ $key ] ) {
					$clean[ $key ] = $current[ $key ];

					continue;
				}

				$stored = self::fingerprint( $current[ $key ] );
				$half   = self::ONE_ANSWER[ $key ] ?? '';
				$moved  = $stored !== $drawn[ $key ] || ( isset( $drawn[ $half ] ) && self::fingerprint( $current[ $half ] ) !== $drawn[ $half ] );

				if ( $moved && $stored !== $mine ) {
					$clean[ $key ] = $current[ $key ];
					self::$kept[]  = $key;
				}
			}
		}

		// Five fields that must never be blank. The mentor status and "Currently mentoring" are
		// what the mentors and students syncs filter the base by, and
		// `WPCPM_Airtable::formula_in()` turns an empty list into no filter at all: a blank would
		// make the next run read every row of the table, an account and a role for every SPAM and
		// rejected row, or, for the current-student list on its own, the revocation of every
		// current student; a blank already stored before this guard is refused by both syncs'
		// `start()`. The pipeline stages are how the institutions sync tells an institution that
		// has left, so a blank list would count every institution as gone. The starting stage is
		// what an approved application's institution is created at, and blank the approval would
		// fall back to the same default without a word. With no model Need help? writes no answer and
		// no student has the AI Mentor. The default goes back in and the screen
		// says so (`render_notices()`). Only a write that reads the field puts it back: a blank
		// stored in a setting this save or patch does not read is its own tab's to put right, and
		// a notice about it after another tab's Save would name a setting the manager never
		// touched.
		$restored = array();

		foreach ( array_keys( self::never_blank() ) as $key ) {
			if ( isset( $reads[ $key ] ) && empty( $clean[ $key ] ) ) {
				$clean[ $key ] = self::defaults()[ $key ];
				$restored[]    = $key;
			}
		}

		if ( $dry ) {
			return $clean;
		}

		// The plugin stores no key and chooses no provider since version 4 (Settings > Connectors does):
		// whatever an older option still holds of the two is never written back, so a save at the old
		// version cannot carry them forward, past the migration that deletes them.
		unset( $clean['handbook_provider'], $clean['handbook_key'] );

		update_option( self::OPT_NAME, $clean );

		// A model's name that moved forgets which provider was found to offer the old one.
		if ( self::changed( $current, $clean, array( 'handbook_model', 'handbook_backup_model' ) ) && class_exists( 'WPCPM_Handbook_Answer' ) ) {
			WPCPM_Handbook_Answer::forget_check();
		}

		if ( ! empty( $restored ) ) {
			WPCPM_Flash::set( 'settings-defaults', $restored );
		}

		// A write that reads "Currently mentoring" carries the manager's current list, so it is
		// by definition up to date: stamping here means `maybe_upgrade()` can never follow a save
		// and put back a status that was just removed on purpose. A save of another scope, or a
		// patch of other settings, carries no such list and vouches for none.
		if ( isset( $reads['student_statuses'] ) ) {
			update_option( self::OPT_VERSION, self::SETTINGS_VERSION );
		}

		// Keep the daily schedule in step with the setting that governs it. Only a write that changed
		// one of the checker's settings can have moved it, so any other leaves it alone.
		if ( class_exists( 'WPCPM_Mentor_Checker_Runner' ) && self::changed( $current, $clean, preg_grep( '/^checker_/', array_keys( $clean ) ) ) ) {
			WPCPM_Mentor_Checker_Runner::sync_cron( $clean['checker_cron_enabled'] );
		}

		// People R1, section 11, item 160: the fill's staging holds students' answers, and `people_shadow` turned off is
		// one of the three ends it never outlives. Every write that turns it off clears it, a save or a patch alike.
		if ( ! empty( $current['people_shadow'] ) && empty( $clean['people_shadow'] ) ) {
			self::clear_people_staging();
		}

		return $clean;
	}

	/**
	 * Clear the fill's staging once `people_shadow` was turned off (People R1, section 11, item 160): each group's, the
	 * students' and the mentors', unless that group's sync is at its record phase, whose next tick lets go of its own
	 * fill as it ends (its staging cleared, the fill's lock let go). Nothing when the fill is not loaded.
	 */
	private static function clear_people_staging() {
		if ( ! class_exists( 'WPCPM_People_Fill' ) ) {
			return;
		}

		foreach ( array(
			'students' => 'WPCPM_Students_Sync',
			'mentors'  => 'WPCPM_Mentors_Sync',
		) as $group => $sync ) {
			$state = class_exists( $sync ) && defined( $sync . '::OPT_STATE' ) ? get_option( constant( $sync . '::OPT_STATE' ) ) : null;

			if ( is_array( $state ) && isset( $state['phase'] ) && 'record' === $state['phase'] ) {
				continue;
			}

			WPCPM_People_Fill::clear_stage( $group );
		}
	}

	/**
	 * Whether any of these settings differs between two readings of the settings, such as the
	 * settings before a save and what the save wrote.
	 *
	 * @param array    $before The settings before.
	 * @param array    $after  The settings after.
	 * @param string[] $keys   The settings to compare.
	 * @return bool
	 */
	public static function changed( array $before, array $after, array $keys ) {
		foreach ( $keys as $key ) {
			$was = array_key_exists( $key, $before ) ? $before[ $key ] : null;
			$now = array_key_exists( $key, $after ) ? $after[ $key ] : null;

			if ( $was !== $now ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Migrate a saved option when the settings schema moves, in the shape of
	 * `WPCPM_Roles::maybe_upgrade()`: it covers sites updated by dropping in new files.
	 *
	 * Defaults only reach a site that has never saved. A saved option is merged over
	 * them key by key, so a new *value* inside an existing list never arrives on its
	 * own, and for `student_statuses` that is a silent failure: both syncs build their
	 * Airtable formula from the saved list, so until it holds `Paused` and `Pending
	 * graduation` no Paused student is fetched and every line of code looks correct.
	 * The Developer Track shipped with a manual step for the same trap; this closes
	 * the gap with code, once, by appending whatever the site has not seen yet.
	 *
	 * The version option is what makes it once. Without it, a manager who removes a
	 * status on purpose would find it back after the next request, so a status is
	 * appended only by the version that introduced it - `status_upgrades()` says which
	 * that is - and both this and `save()` stamp the version afterwards. A site with no
	 * saved option inherits the new default and is stamped without writing one.
	 */
	public static function maybe_upgrade() {
		$from = (int) get_option( self::OPT_VERSION );

		if ( $from >= self::SETTINGS_VERSION ) {
			return;
		}

		$stored = get_option( self::OPT_NAME, array() );

		// Version 4: the plugin stores no AI key and no provider (Settings > Connectors holds them), so
		// the two are deleted from the stored option, and with them the marker of the old retired-model
		// move. Once: a site stamped 4 is not touched, and every other setting stays as stored.
		if ( $from < 4 ) {
			if ( is_array( $stored ) && ( array_key_exists( 'handbook_provider', $stored ) || array_key_exists( 'handbook_key', $stored ) ) ) {
				unset( $stored['handbook_provider'], $stored['handbook_key'] );
				update_option( self::OPT_NAME, $stored );
			}

			delete_option( 'wpcpm_handbook_model_fixed' );
		}

		if ( is_array( $stored ) && isset( $stored['student_statuses'] ) && is_array( $stored['student_statuses'] ) ) {
			$statuses = $stored['student_statuses'];

			foreach ( self::status_upgrades() as $version => $added ) {
				// A version this site has already been stamped with has had its say: a status
				// missing from the list now was taken out on purpose, and putting it back would
				// undo a manager's decision on every request.
				if ( $version <= $from ) {
					continue;
				}

				foreach ( $added as $status ) {
					if ( ! in_array( $status, $statuses, true ) ) {
						$statuses[] = $status;
					}
				}
			}

			if ( $statuses !== $stored['student_statuses'] ) {
				$stored['student_statuses'] = $statuses;
				update_option( self::OPT_NAME, $stored );
			}
		}

		update_option( self::OPT_VERSION, self::SETTINGS_VERSION );
	}

	/**
	 * Add a status to "Currently mentoring", and never take one away.
	 *
	 * Publishing a Track Builder track calls it (7.2 of the design): the students sync reads only
	 * the statuses listed here, and `WPCPM_Students_Sync::revoke_departed()` treats a student it
	 * did not read as departed, so a published track's students would lose their role at the next
	 * run without it. Matched exactly, as the sync matches: a status the list holds in another
	 * case would not fetch this one's students, so it does not count as present.
	 *
	 * @param string $status Status.
	 * @return bool Whether the list changed.
	 */
	public static function add_student_status( $status ) {
		$status = trim( (string) $status );

		if ( '' === $status ) {
			return false;
		}

		$stored   = get_option( self::OPT_NAME, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$statuses = isset( $stored['student_statuses'] ) && is_array( $stored['student_statuses'] ) ? $stored['student_statuses'] : self::defaults()['student_statuses'];

		if ( in_array( $status, $statuses, true ) ) {
			return false;
		}

		$statuses[]                 = $status;
		$stored['student_statuses'] = $statuses;
		update_option( self::OPT_NAME, $stored );

		return true;
	}

	/**
	 * The "Currently mentoring" list a save of this input writes, or null when it leaves the stored
	 * list as it is.
	 *
	 * The Settings form posts the whole list from its textarea, so a page drawn before a track was
	 * published, or before `maybe_upgrade()` appended a status, and saved after it wrote the old
	 * list back: nothing put the new status back, and the next students sync took the Student role
	 * from everybody holding it (the deep check of 1.109.1, BUILDER-3). The form carries the list as
	 * it drew it beside the textarea (`FIELD_DRAWN_STATUSES`): a textarea nobody changed leaves the
	 * stored list alone, and one somebody changed is written with every status the stored list has
	 * gained since the page was drawn put after it. A blank is written blank however stale the page,
	 * so `save()` puts the default list back and says so: merged, a status gained since the page was
	 * drawn was written alone, past that rule and its notice (the fix round of BUILDER-3). A caller
	 * that sends no drawn list, which is every caller but the form, has a list sent as text written
	 * as sent.
	 *
	 * The form posts the list one of two ways: as its textarea's text, or, where the screen can read
	 * the statuses, as the boxes ticked in its checkbox list (`student_statuses[]`, an array), each
	 * box that may not be unticked carried in a hidden field of the same name. A textarea's lines are
	 * in the order somebody typed them, so a list put in another order is a change. The boxes post in
	 * the order the lists draw them, which is not the order the list is stored in, so boxes holding
	 * the statuses the page drew are the list unchanged, whatever their order, and boxes that changed
	 * it keep the statuses still ticked in the order they are stored in, the newly ticked after them
	 * (`kept_in_stored_order()`), with or without a drawn list. The list written from either is the
	 * list the other writes for the same statuses in the same order.
	 *
	 * @param array $input What the save is handed.
	 * @return string[]|null
	 */
	public static function student_statuses_from( array $input ) {
		if ( ! isset( $input['student_statuses'] ) ) {
			return null;
		}

		$raw    = wp_unslash( $input['student_statuses'] );
		$posted = self::clean_list( $raw );

		if ( array() === $posted ) {
			return $posted;
		}

		$stored = self::get();
		$held   = self::clean_list( isset( $stored['student_statuses'] ) ? $stored['student_statuses'] : array() );

		if ( ! isset( $input[ self::FIELD_DRAWN_STATUSES ] ) ) {
			return is_array( $raw ) ? self::kept_in_stored_order( $posted, $held ) : $posted;
		}

		$drawn = self::clean_list( wp_unslash( $input[ self::FIELD_DRAWN_STATUSES ] ) );

		if ( $posted === $drawn || ( is_array( $raw ) && array() === array_diff( $posted, $drawn ) && array() === array_diff( $drawn, $posted ) ) ) {
			return null;
		}

		foreach ( $held as $gained ) {
			if ( ! in_array( $gained, $drawn, true ) && ! in_array( $gained, $posted, true ) ) {
				$posted[] = $gained;
			}
		}

		return is_array( $raw ) ? self::kept_in_stored_order( $posted, $held ) : $posted;
	}

	/**
	 * A list posted as ticked boxes, in the order its stored copy holds its entries: each stored
	 * entry still ticked where it stood, then each newly ticked one in the order it was posted.
	 *
	 * The boxes post in the order the screen draws them (Airtable's order, a group at a time, the
	 * program managers by name), which need not be the order the list is stored in, and nothing a
	 * box can do puts a list in another order. Written as posted, a Save that changed nothing rewrote
	 * the list, and for a status list compiled the tracks, which a Save that changes nothing does not
	 * do. No reader of these lists depends on their order.
	 *
	 * @param string[] $posted The entries posted, cleaned.
	 * @param string[] $stored The entries stored, cleaned the same way.
	 * @return string[]
	 */
	private static function kept_in_stored_order( array $posted, array $stored ) {
		$list = array();

		foreach ( $stored as $entry ) {
			if ( in_array( $entry, $posted, true ) ) {
				$list[] = $entry;
			}
		}

		foreach ( $posted as $entry ) {
			if ( ! in_array( $entry, $list, true ) ) {
				$list[] = $entry;
			}
		}

		return $list;
	}

	/**
	 * The entries of a typed list of addresses, split as `addresses()` splits them, that are not
	 * addresses, as typed (SET-02, 1.123.58).
	 *
	 * @param string|string[] $raw The text input's text, or the boxes and the Other addresses line.
	 * @return string[]
	 */
	private static function not_addresses( $raw ) {
		$wrong = array();

		foreach ( is_array( $raw ) ? $raw : array( (string) $raw ) as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}

			foreach ( preg_split( '/[\s,]+/', $entry, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
				$clean = sanitize_email( strtolower( trim( (string) $address ) ) );

				if ( '' === $clean || ! is_email( $clean ) ) {
					$wrong[] = sanitize_text_field( (string) $address );
				}
			}
		}

		return array_values( array_unique( $wrong ) );
	}

	/**
	 * The addresses a reviewer list holds: one per line or comma-separated, whichever the manager
	 * typed, or an array of such entries, as the boxes and the Other addresses line post them.
	 *
	 * Anything that is not an address is dropped rather than kept, because a bad recipient here fails
	 * the one message that most needs to arrive, and an empty result falls back to every program
	 * manager. Lowercased before the de-duplication: an address is one mailbox however it was typed,
	 * and the notice must not reach it twice.
	 *
	 * @param mixed $raw The list, already unslashed.
	 * @return string[]
	 */
	private static function addresses( $raw ) {
		$split = array();

		foreach ( is_array( $raw ) ? $raw : array( (string) $raw ) as $entry ) {
			if ( is_string( $entry ) ) {
				$split = array_merge( $split, preg_split( '/[\s,]+/', $entry ) );
			}
		}

		$addresses = array();

		foreach ( $split as $address ) {
			$address = sanitize_email( strtolower( trim( (string) $address ) ) );

			if ( '' !== $address && is_email( $address ) ) {
				$addresses[] = $address;
			}
		}

		return array_values( array_unique( $addresses ) );
	}

	/**
	 * The tracks the site runs from their definitions whose status a save of this input would take
	 * off "Currently mentoring", by status.
	 *
	 * The Settings screen keeps the stored list on such a save, saving everything else, and says why
	 * (BUILDER-3, the design's 7.5): the students sync reads only the statuses listed, and treats
	 * every student it did not read as gone, so taking a live track's status out takes the Student
	 * role from everybody on it. A status may leave the list once its track is off the live site.
	 * Only a status the stored list holds can be taken out: one it already lacks is not the save's
	 * doing, and the Track Builder's list flags that track. Matched exactly, as the sync matches,
	 * once the live status is sanitized as the list is read: publishing appends a status trimmed
	 * alone, so one holding a run of spaces or a "<" was never found in the sanitized list, and
	 * taking it out slipped past (the fix round of BUILDER-3). A blank list is judged as the default
	 * list, which is what `save()` writes for one.
	 *
	 * @param array $input What the save is handed.
	 * @return array<string, string> Status => the track's name; empty when nothing would be dropped.
	 */
	public static function tracks_dropped_by( array $input ) {
		$statuses = self::student_statuses_from( $input );

		if ( null === $statuses || ! class_exists( 'WPCPM_Tracks' ) ) {
			return array();
		}

		if ( array() === $statuses ) {
			$statuses = self::defaults()['student_statuses'];
		}

		$stored  = self::get();
		$held    = self::clean_list( isset( $stored['student_statuses'] ) ? $stored['student_statuses'] : array() );
		$dropped = array();

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			$status = (string) $status;
			$judged = self::clean_list( array( $status ) );
			$judged = array() === $judged ? '' : $judged[0];

			if ( '' !== $judged && in_array( $judged, $held, true ) && ! in_array( $judged, $statuses, true ) ) {
				$dropped[ $status ] = is_array( $row ) && isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : $status;
			}
		}

		return $dropped;
	}

	/**
	 * The live tracks whose status a save of this input would put among the past statuses, by
	 * status.
	 *
	 * The twin of `tracks_dropped_by()` for "Past students": the Settings screen keeps the stored
	 * list on such a save, saving everything else, and says why. A past status is refused to every
	 * track (`status_refused`), and the save compiles (the design's decision 14), so the track would
	 * leave the live site at once with nothing standing in: its students would lose its form, and
	 * with the 150-hour track every student on no track would lose theirs (decision 34). That holds
	 * for the program's four original tracks too, since their hand-written forms were removed. A
	 * status may become a past status once its track is off the live site. Only a status the stored
	 * list lacks can be put in: one it already holds is not the save's doing, keeping the list would
	 * not keep the track, and the Track Builder's list shows the track the compile left out. Judged
	 * as the compile judges it: the list as `save()` would store it, against each live status by the
	 * rule's own comparison (`WPCPM_Track_Definition::is_refused_status()`), which folds case and
	 * spacing.
	 *
	 * @param array $input What the save is handed.
	 * @return array<string, string> Status => the track's name; empty when no track would leave.
	 */
	public static function tracks_ended_by( array $input ) {
		if ( ! isset( $input['past_statuses'] ) || ! class_exists( 'WPCPM_Tracks' ) || ! class_exists( 'WPCPM_Track_Definition' ) ) {
			return array();
		}

		$past   = self::clean_list( wp_unslash( $input['past_statuses'] ) );
		$stored = self::get();
		$held   = isset( $stored['past_statuses'] ) ? (array) $stored['past_statuses'] : array();
		$ended  = array();

		foreach ( WPCPM_Tracks::live() as $status => $row ) {
			$status = (string) $status;

			if ( WPCPM_Track_Definition::is_refused_status( $status, $past ) && ! WPCPM_Track_Definition::is_refused_status( $status, $held ) ) {
				$ended[ $status ] = is_array( $row ) && isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : $status;
			}
		}

		return $ended;
	}

	/**
	 * A list setting as `save()` keeps it: one entry a line, or an array, each trimmed and
	 * sanitized, the empty ones dropped, and each once.
	 *
	 * Public, so the Settings screen compares a value it offers with a list in the form the list
	 * keeps it in, as the save's own rules do (`tracks_dropped_by()`).
	 *
	 * @param mixed $raw The list, already unslashed.
	 * @return string[]
	 */
	public static function clean_list( $raw ) {
		$raw  = is_array( $raw ) ? $raw : explode( "\n", (string) $raw );
		$list = array();

		foreach ( $raw as $entry ) {
			$entry = is_scalar( $entry ) ? sanitize_text_field( trim( (string) $entry ) ) : '';

			if ( '' !== $entry ) {
				$list[] = $entry;
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * A list of accounts as `save()` keeps it: whole numbers above zero, each once, lowest first.
	 *
	 * An account is its ID, so an entry is kept only when it is a whole number above zero spelled as a
	 * number or as its digits, and anything else is dropped rather than read as something near it: a
	 * fraction, a word, a truth, a list inside the list, a number too long to be an account. Not an
	 * array, and the empty string and nothing with it, is no list.
	 *
	 * @param mixed $raw The list, already unslashed.
	 * @return int[]
	 */
	public static function user_ids( $raw ) {
		$raw = is_array( $raw ) ? $raw : array( $raw );
		$ids = array();

		foreach ( $raw as $entry ) {
			if ( ! is_int( $entry ) && ! is_string( $entry ) ) {
				continue;
			}

			$id = filter_var( $entry, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );

			if ( false !== $id ) {
				$ids[] = $id;
			}
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * Which schema version added which `student_statuses` entry.
	 *
	 * Version-keyed rather than a flat list, because the two questions "has this site ever been
	 * offered this status" and "does this site still want it" have different answers and only
	 * the stored version can tell them apart. A site stamped at 2 has already been offered
	 * `Paused`; if the list no longer names it, a manager removed it, and version 3's run must
	 * add its own status without reopening that decision.
	 *
	 * `Developer Track` is deliberately in no version's list. It shipped before there was an
	 * upgrade path at all, with a manual step on the one site that needed it, so no version can
	 * claim to have offered it and nothing here will ever put it back.
	 *
	 * @return array<int, string[]> Settings version to the statuses it appends.
	 */
	private static function status_upgrades() {
		return array(
			2 => array( 'Paused', 'Pending graduation' ),
			3 => array( 'Designer Track' ),
		);
	}

	/**
	 * The settings `save()` never leaves blank, with the label each wears on the screen.
	 *
	 * @return array<string, string> Setting key => translated label.
	 */
	public static function never_blank() {
		return array(
			'mentor_status'             => __( 'Mentor status to sync', 'wpcredits-program-manager' ),
			'student_statuses'          => __( 'Currently mentoring', 'wpcredits-program-manager' ),
			'institution_active_stages' => __( 'Institution pipeline stages', 'wpcredits-program-manager' ),
			'institution_new_stage'     => __( 'Institution starting stage', 'wpcredits-program-manager' ),
			'handbook_model'            => __( 'Model', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * Tell the manager which fields the last save put back to their defaults.
	 *
	 * Hooked on `admin_notices` from the bootstrap. `save()` queues the list inside the
	 * admin-post request, and the handler then redirects to the settings screen, so the
	 * notice appears once, beside the one saying the settings were saved, and is gone on the
	 * next reload.
	 */
	public static function render_notices() {
		$restored = WPCPM_Flash::take( 'settings-defaults' );

		if ( ! is_array( $restored ) || empty( $restored ) ) {
			return;
		}

		$labels   = self::never_blank();
		$defaults = self::defaults();
		$parts    = array();

		foreach ( $restored as $key ) {
			if ( ! isset( $labels[ $key ] ) ) {
				continue;
			}

			$value   = $defaults[ $key ];
			$parts[] = sprintf(
				/* translators: 1: setting label, 2: its default value. */
				__( '%1$s (now %2$s)', 'wpcredits-program-manager' ),
				$labels[ $key ],
				is_array( $value ) ? implode( ', ', $value ) : $value
			);
		}

		if ( empty( $parts ) ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: the settings that were reset, with their defaults. */
			__( 'These settings cannot be left blank, so their defaults were put back: %s.', 'wpcredits-program-manager' ),
			implode( '; ', $parts )
		);

		// Each reason only for the settings it is true of: two are what a sync filters the base
		// by, the stages are the pipeline an institution is in or has left, and the starting stage
		// is what an approval writes.
		if ( array() !== array_intersect( $restored, array( 'mentor_status', 'student_statuses' ) ) ) {
			$message .= ' ' . ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ? __( 'With no status in the list, no student would count as current.', 'wpcredits-program-manager' ) : __( 'With nothing to filter by, a sync would read every row of the Airtable table and treat each one as current.', 'wpcredits-program-manager' ) );
		}

		if ( in_array( 'institution_active_stages', $restored, true ) ) {
			// The run that would count them is the Institutions check once the site keeps the institutions' record.
			$message .= ' ' . ( class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site()
				? __( 'With no stage in the pipeline, the Institutions check would count every institution as having left it.', 'wpcredits-program-manager' )
				: __( 'With no stage in the pipeline, the institutions sync would count every institution as having left it.', 'wpcredits-program-manager' ) );
		}

		if ( in_array( 'institution_new_stage', $restored, true ) ) {
			$message .= ' ' . ( class_exists( 'WPCPM_Institutions_Index' ) && WPCPM_Institutions_Index::on_site() ? __( 'An approved application\'s institution is created at the starting stage, so there has to be one.', 'wpcredits-program-manager' ) : __( 'An approved application\'s institution is created in Airtable at the starting stage, so there has to be one.', 'wpcredits-program-manager' ) );
		}

		printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}

	/**
	 * Whether the Airtable connection is configured well enough to try.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$settings = self::get();

		return ! empty( $settings['api_token'] ) && ! empty( $settings['base_id'] );
	}

	/**
	 * The stored Airtable token, safe to print.
	 *
	 * Last four characters only, which is enough to tell one token from another when checking
	 * whether the right one is in place, and not enough to use.
	 *
	 * @return string Masked token, or an empty string if none is stored.
	 */
	public static function masked_token() {
		$token = (string) self::get_value( 'api_token', '' );

		if ( '' === $token ) {
			return '';
		}

		return str_repeat( '•', 12 ) . substr( $token, -4 );
	}

	/**
	 * The schema token as the screen may show it: a mask, never the secret.
	 *
	 * @return string
	 */
	public static function masked_schema_token() {
		$token = (string) self::get_value( 'schema_token', '' );

		if ( '' === $token ) {
			return '';
		}

		return str_repeat( '•', 12 ) . substr( $token, -4 );
	}

	/**
	 * The Mentor Status Checker's Slack webhook as the screen may show it: a mask, never the address,
	 * which is all anyone needs to post into the channel.
	 *
	 * @return string
	 */
	public static function masked_slack_webhook() {
		$webhook = (string) self::get_value( 'checker_slack_webhook', '' );

		if ( '' === $webhook ) {
			return '';
		}

		return str_repeat( '•', 12 ) . substr( $webhook, -4 );
	}

	/**
	 * Whether the site can create columns at all.
	 *
	 * @return bool
	 */
	public static function has_schema_token() {
		return '' !== (string) self::get_value( 'schema_token', '' );
	}

	/**
	 * Detect the masked placeholder coming back on submit.
	 *
	 * @param string $value Submitted value.
	 * @return bool
	 */
	private static function is_mask( $value ) {
		return (bool) preg_match( '/^\x{2022}+/u', $value );
	}

	/**
	 * A posted `Y-m-d` that is a real day, else the stored value. The same rule as the offer form's
	 * last day (WPCPM_Sponsor_Offers::clean()); not WPCPM_Sponsor_Tiers::is_date(), because this class
	 * loads before the modules and its suite boots without them.
	 *
	 * @param mixed  $raw Raw input value.
	 * @param string $stored Currently stored value.
	 * @return string
	 */
	private static function date_or_stored( $raw, $stored ) {
		$raw = trim( (string) $raw );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return (string) $stored;
		}
		return $raw;
	}
}
