<?php
/**
 * Plugin Name:       WPCredits Program Manager
 * Plugin URI:        https://github.com/gomp/wpcredits-program-manager
 * Description:       Runs the WPCredits program on WordPress for five audiences - Students, Mentors, Institutions, Sponsors and Administrators - plus a Tools section. Keeps the program's records, makes accounts with the right role, gives each mentor a Mentor Report Card listing the students assigned to them, and includes the Mentor Status Checker.
 * Version:           1.123.190
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Maciej Pilarski
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpcredits-program-manager
 * Domain Path:       /languages
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'WPCPM_VERSION', '1.123.190' );
define( 'WPCPM_PLUGIN_FILE', __FILE__ );
define( 'WPCPM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPCPM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roles.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-read-once.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-choices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-rows.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-airtable.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-outcome-figures.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-learn.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-content-access.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-privacy-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-wporg-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-program.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-icons.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ui.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-state.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-return.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-flash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ceiling.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-abilities.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ability-answers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mcp.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-refusal-meter.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-notices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-ics.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-lock.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-mail.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-templates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-log.php';
require_once WPCPM_PLUGIN_DIR . 'includes/mail/class-wpcpm-mail-capture.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-contribution-teams.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-field-value.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-typed-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-errors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-palette.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-columns.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-questions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-diff.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-headings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-place.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-changes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-live.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-publish.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-definition.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-partners.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-choice.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tracks/class-wpcpm-track-store.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-updates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-agreement-template.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-two-factor.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-language.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-spoken-languages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-sign-ins.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-presence.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-plain-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources-store.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-resources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-playground-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cohort.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-roster-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-secret.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-private-files.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-image-upload.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-pdf-check.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-form-stash.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboard-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-report-card-frame.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-screen-tabs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-module.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sync-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-keys.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-records.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-person-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-files.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-views.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php';
// Before the modules that use it: PHP declares a class only once the traits it uses are declared.
require_once WPCPM_PLUGIN_DIR . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollments.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-fill.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-emails.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-accounts.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-report-pictures.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-report-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-feedback.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-graduation.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-activity.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-flags.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-start-pages.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-checklist.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-process.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-tab.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interest-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interests-tab.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-provision.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-questions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-store.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-memory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tutor-transcripts-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-availability.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-days-away.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-calls.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-call-calendar.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-group-sessions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-engagement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-queue.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-application-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-reminders.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-program-figures-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-grad-snapshots.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-impact-consent.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-graduates.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-program-stats.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-impact.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-hours.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-hours-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-places.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-partner-places-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-airtable-row.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-activation.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-acknowledgement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries-added.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-countries.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-test-institutions.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-sync.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-announce.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-audit.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-roster-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-people.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-panel.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-agreement-generate.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-approval.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-record.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talk-notes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-leads.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-list-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-bulk-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-accounts-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-agreements-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-reports-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-application-lists.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-work-filter.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-quiet-students.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-quiet-students-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-overview-lines.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-weekly.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-talks-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-details.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-tutors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-areas.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-parity-retention.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-move-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-emails-codes-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-enrollment-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-registrations-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-student-interests-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-invites.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-impact-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-activity-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-applications-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-applications-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-applications-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-press.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-switch.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-changes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-freeze.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-guard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-owed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-history.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-students.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-export.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-import-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-create.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-invite.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-request.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-details-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-resend.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-semester-report-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-members.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-person.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-policy.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-roster.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-tiers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-tiers-run.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-tier-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-listing.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-page.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-badge.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-report.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-report-numbers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-report-files.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-report-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-event.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-event-planner.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-event-queue.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-event-list.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-list.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-groups.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-when.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-art.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-community-events-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-report-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-manager-booking.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-feed.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-codes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-offers.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-offer-review.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-claims.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-tools.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-usage.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-interests.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-mentors.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-logo.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-agreement.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-agreement-card.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-application.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-applications-weekly.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-approval.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-posts.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-bulk.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-bulk-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-record-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-record-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsor-offers-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-resources-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-site-checks.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-cohort-timeline-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators-dashboard.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrator-guide-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrator-updates-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-administrators.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-modules.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-tool.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-header-notices.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-emails.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-text.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-index.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-search.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-guide-sources.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-ai-call.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-waiting.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-answer-links.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-answer.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook-assistant.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-handbook.php';
require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-content.php';
require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center-routes.php';
require_once WPCPM_PLUGIN_DIR . 'includes/help-center/class-wpcpm-help-center.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-runner.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker-slack.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-mentor-checker.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-duplicate-vault.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-builder-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-builder.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-editor-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-history-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-drawn.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-turn.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-names.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-editor.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-certificate.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-track-certificate-press.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-tracks-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-question-form.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-questions-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-publish-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-track-certificate-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-tools.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-dashboards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-settings-screen.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentor-checker-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-cards.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-settings-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-emails-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-email-page-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-email-log-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-help-folds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-help-settings.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-notices-view.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-guide-jobs.php';
require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin.php';

/**
 * Load the audience screens' account lists, the first time one is needed.
 *
 * Not with the rest: the lists extend core's list table, which core loads for wp-admin requests,
 * after plugins have loaded, so declaring them as the plugin loads would load core's class on the
 * front end, in REST and on cron as well. The Students, Mentors, Institutions and Sponsors screens
 * call this, in the plumbing they share (`WPCPM_Accounts_Screen`), on their load hooks, when their
 * rows-per-page choices are saved and when they draw their lists without that hook, and wherever
 * they read their accounts table's role and invitation stamp (their invitations cards, and the cards' buttons, which
 * admin-post.php runs), and where they print what a press on the ticked rows did in the table's
 * words. The base still loads core's class itself when it is missing.
 */
function wpcpm_load_accounts_tables() {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-accounts-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-students-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-mentors-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institutions-table.php';
	require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-sponsors-table.php';
}

/**
 * Boot the plugin.
 *
 * Roles and content gating are global; everything else belongs to a module or a
 * tool and is booted through its registry, so the modules stay a stable
 * description of the program while tools come and go independently.
 */
function wpcpm_bootstrap() {
	// Role labels are translated and get stored in the database, so the upgrade
	// check waits for `init` - calling __() on plugins_loaded triggers WordPress's
	// "translations loaded too early" warning and would store an untranslated label.
	add_action( 'init', 'wpcpm_load_textdomain', 1 );
	add_action( 'init', array( 'WPCPM_Roles', 'maybe_upgrade' ), 5 );
	// Same moment for the settings: `save()` stamps the version, and a settings form posted
	// before this ran would stamp it without the statuses the upgrade exists to add.
	add_action( 'init', array( 'WPCPM_Settings', 'maybe_upgrade' ), 5 );
	// A save that had to put a default back says so on the screen it redirects to.
	add_action( 'admin_notices', array( 'WPCPM_Settings', 'render_notices' ) );

	WPCPM_Two_Factor::init();
	// A signed-in person's pages in the language their own account keeps (1.123.73).
	WPCPM_Language::init();
	// The plugin's sheets print in one order on every page, whichever part of the page asked for its own first. Last of
	// all: a sheet that another plugin takes away after this would take those that stand on it along.
	add_action( 'wp_print_styles', array( 'WPCPM_UI', 'order_styles' ), PHP_INT_MAX );
	// When each account last signed in and last used the site (1.122.26), on every request.
	WPCPM_Sign_Ins::init();
	// Who else has a record open, for Administrators. Booted here rather than by a module: it also switches Presence
	// API's recording off while the must-use file that limits it to Administrators is missing.
	WPCPM_Presence::init();
	// What people typed stays text on every page the plugin draws: no short code in it runs.
	WPCPM_Plain_Text::init();
	WPCPM_Content_Access::init();
	WPCPM_Privacy_Guard::init();
	WPCPM_Notices::init();
	WPCPM_Mail::init();
	// The email log, booted here rather than by the Emails tool, so a site that filters the tool out
	// of `wpcpm_tools` still keeps it (1.122.18).
	WPCPM_Mail_Log::init();
	// The sealed copies of deleted duplicate rows, until the daily job has erased the last one.
	WPCPM_Duplicate_Vault::init();
	// The tutor's transcript (AI Mentor R3), booted here so it purges and erases whether or not Need help? is on.
	WPCPM_Tutor_Store::init();
	// The tutor's learner memory, booted beside the store for upgrades, purges, privacy tools, and forget actions.
	WPCPM_Tutor_Memory::init();
	// The enrollments, the mentor records and the person notes (People release 1): three private post types, and the
	// status wpcpm_removed, registered here rather than by a module, so the record stays whole whichever modules a site
	// runs. Nothing writes them until the fill is switched on (the setting people_shadow, off as shipped).
	WPCPM_Enrollments::init();
	WPCPM_Mentor_Records::init();
	WPCPM_Person_Notes::init();
	// Once the site keeps the record, each change of an enrollment or a mentor record rebuilds that person's views
	// (People release 2). Every listener returns at once while the setting people_on_site is off.
	WPCPM_People_Views::init();
	// In either mode, release an account's enrollments and mentor records before WordPress moves its posts.
	// While frozen, stop deletion of accounts holding either kind of record.
	WPCPM_People::init();
	WPCPM_Enrollment_Emails::init();
	// The enrollment card's "Change the details" handler, on admin-post (People release 2); it saves nothing while
	// the setting people_on_site is off.
	WPCPM_Enrollment_Card::init();
	// The Students view's "Download as CSV" handler, on admin-post (People release 2); it sends nothing while the
	// setting people_on_site is off.
	WPCPM_Students_View::init();
	// Its invitations, on admin-post, the same way.
	WPCPM_Student_Invites::init();
	WPCPM_Students_Bulk_View::init();
	// The Mentors view's "Download as CSV" handler, on admin-post; it sends nothing while the setting people_on_site
	// is off.
	WPCPM_Mentors_View::init();
	WPCPM_Mentor_Invites::init();
	WPCPM_Mentors_Bulk_View::init();
	WPCPM_Mentor_Applications_Bulk_View::init();
	// The Talks view's "Download as CSV" handler, on admin-post; it sends nothing until the site keeps the record of
	// institutions.
	WPCPM_Institution_Talks_View::init();
	// The Agreements view's "Download as CSV" handler, the same way.
	WPCPM_Institution_Agreements_View::init();
	WPCPM_Institution_Accounts_View::init();
	WPCPM_Institution_Reports_View::init();
	// Its changes to several schools at once: the post type they are kept in, and the daily run that forgets old ones.
	WPCPM_Institution_Talks_Bulk::init();
	WPCPM_Institution_Talks_Bulk_View::init();
	WPCPM_Sponsors_Bulk_View::init();
	// Tools and resources: the presses of All links, on admin-post.
	WPCPM_Resources_View::init();
	// The same of Students gone quiet and of Mentor impact; each sends nothing until the site keeps what it lists.
	WPCPM_Quiet_Students::init();
	WPCPM_Mentor_Impact_View::init();
	WPCPM_Mentor_Activity_View::init();
	// The mentor card's three forms, on admin-post (People release 2); each saves nothing while the setting
	// people_on_site is off.
	WPCPM_Mentor_Card::init();
	// Once the site keeps the record, an enrollment made, moved or given a corrected address finds or makes its
	// person's account, and a person's role follows their record (People release 2). Every listener returns at once
	// while the setting people_on_site is off.
	WPCPM_People_Accounts::init();
	// The enrollments' daily run (the graduations of the day, accounts and roles put right) and, a minute after it, the
	// whole rebuild of the views as an event of its own (People release 2). Both do nothing while the setting is off.
	WPCPM_Student_Graduation::init();
	// A mentor set on a student on the site is told once, and whoever cannot be told at once is told by the daily
	// run, after the graduations: hooked here, after them, for that order. Off, it reads the setting and nothing else.
	WPCPM_Mentor_Assigned::init();
	// The graduates another plugin of the site may ask for (name, WordPress.org username, team and a count), and the ones
	// among them who agreed to be named on a public page, by two filters and with no address. Booted here rather than by
	// a module, so the answers do not depend on which run.
	WPCPM_Graduates::init();
	WPCPM_Impact_Consent::init();
	// The figures of the public stats page, counted from the record and asked for by one filter; while the site runs
	// on Airtable's copies it answers that and reads nothing.
	WPCPM_Program_Stats::init();
	// The mentor impact figures, counted from the record and asked for by one filter, with the totals and the row per
	// mentor the Administrator Dashboard reads; while the site runs on Airtable's copies it answers that and reads nothing.
	WPCPM_Mentor_Impact::init();
	// The hours a mentor gave, asked once a month on the Mentor Report Card: these keep the months that are asked about
	// and hook the form's save.
	WPCPM_Mentor_Hours::init();
	WPCPM_Mentor_Hours_Card::init();
	// Each track's certificate code, kept sealed, and who may read it. Booted here rather than by a module, as the
	// record is; it hooks one action, the listener that records the day an enrollment meets its track's certificate
	// rule, which returns at once while the site does not keep the record.
	WPCPM_Certificate_Codes::init();
	// How many emails and codes wait to be checked, as Overview says it: it hooks what makes that number old, and reads
	// and writes nothing while no number is kept.
	WPCPM_Emails_Codes_Card::init();
	// The program's figures for the public site, by one public route, kept a day (outcome figures, release 2).
	WPCPM_Program_Figures_Feed::init();
	// The confirmed partner schools and where they are, by one public route, for the Education Programs Map plugin
	// on another site; while the site does not keep the record it lists none.
	WPCPM_Partner_Places_Feed::init();
	// The post-graduation snapshots: their post type, the two private routes the snapshot script uses, and the
	// snapshots' Export and Erase Personal Data tools. Booted here rather than by a module, as the record is.
	WPCPM_Grad_Snapshots::init();
	// WordPress's Export Personal Data tool reaches the students' and mentors' record. Booted here rather than by a
	// module, as the record is: a person can ask for their data whichever modules run and whether or not the site
	// keeps the record yet.
	WPCPM_People_Privacy::init();
	// The saved comparison of the move, deleted by its daily event once the 30 days after the switch end (owner, 16
	// December 2026). Booted here rather than by a module, as the record is.
	WPCPM_People_Parity_Retention::init();
	// Need help?'s index of the guides, the FAQ and the handbook, booted here rather than by the tool, so the
	// ability and the CLI find it whether or not the tool is switched on (AI Mentor R1).
	WPCPM_Guide_Sources::init();
	// The Help Center, the floating button and its panel on every front-end page for a signed-in account (design of
	// 14 December 2026), booted here rather than by Need help?: its guides and resources stay while the tool is off.
	WPCPM_Help_Center::init();
	// The outcome figures' weekly read (1.122.24), booted here rather than by a module: the figures
	// belong to the program, and the homepage reads them whichever modules a site runs.
	WPCPM_Outcome_Figures::init();
	// The Monday email of applications that wait too long (1.123.169), booted here rather than by a module: it names
	// institutions, mentors and sponsors together.
	WPCPM_Applications_Weekly::init();

	// WordPress community events on the Student Report Card, and the groups that hold them: asks nothing and books nothing until
	// an Administrator switches them on.
	WPCPM_Community_Events::init();
	WPCPM_Community_Groups::init();
	// The category and the four abilities Claude can ask (1.123.30), registered only while the Claude
	// access switch is on, WordPress has the Abilities API and the MCP Adapter plugin is active.
	WPCPM_Abilities::init();
	// The log of those calls and its daily sweep (1.123.30), whatever the switch says: a log that outlives
	// the switch is still pruned.
	WPCPM_MCP::init();
	// The Track Builder's tracks reach the program map through its filters (1.100.0), hooked
	// before any module asks the map anything.
	WPCPM_Track_Store::init();
	WPCPM_Track_Live::init();
	WPCPM_Tracks::init();
	WPCPM_Modules::boot();
	WPCPM_Tools::boot();
	WPCPM_Dashboards::init();
	WPCPM_Admin_Redirects::boot();
	new WPCPM_Admin();
}
// The MCP fences go on as the plugin loads, not at `plugins_loaded`: this program's live host resolves an
// admin-ajax request's user from its application password before `plugins_loaded` fires, so a fence added
// there would be too late for that request (WPCPM_MCP::guard()).
WPCPM_MCP::guard();

add_action( 'plugins_loaded', 'wpcpm_bootstrap' );

/**
 * Load translations.
 */
function wpcpm_load_textdomain() {
	load_plugin_textdomain(
		'wpcredits-program-manager',
		false,
		dirname( plugin_basename( WPCPM_PLUGIN_FILE ) ) . '/languages'
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-cli.php';
	WP_CLI::add_command( 'wpcredits', 'WPCPM_CLI' );
}

/**
 * Create roles and module pages on activation.
 */
function wpcpm_activate() {
	WPCPM_Roles::register();
	WPCPM_Modules::activate();
	WPCPM_Tools::activate();
	WPCPM_Outcome_Figures::schedule();
	WPCPM_Student_Graduation::schedule();
	WPCPM_Mail::schedule_drain();
	WPCPM_Guide_Sources::activate();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'wpcpm_activate' );

/**
 * Stop scheduled work on deactivation. Roles and users are left in place - they
 * are program data, not plugin state, and are only removed on uninstall.
 */
function wpcpm_deactivate() {
	WPCPM_Modules::deactivate();
	WPCPM_Tools::deactivate();
	WPCPM_Duplicate_Vault::deactivate();
	WPCPM_Mail_Log::deactivate();
	WPCPM_Tutor_Store::deactivate();
	WPCPM_Tutor_Memory::deactivate();
	WPCPM_Guide_Sources::deactivate();
	WPCPM_Mail::deactivate();
	WPCPM_Outcome_Figures::deactivate();
	WPCPM_Applications_Weekly::deactivate();
	WPCPM_Community_Events::deactivate();
	WPCPM_MCP::deactivate();
	// One person's views tried again a minute after their lock refused it (People release 2): a single event per key,
	// so every one of them is cleared, whatever its key.
	wp_unschedule_hook( 'wpcpm_people_views_catchup' );
	// The enrollments' daily run and the rebuild it books (People release 2).
	WPCPM_Student_Graduation::unschedule();
	// One person's account tried again a minute after a refusal (People release 2): a single event per key, as above.
	wp_unschedule_hook( 'wpcpm_people_account_retry' );
	wp_unschedule_hook( 'wpcpm_people_address_retry' );
	// The mentors set on a student on the site, told a minute on (People release 2): one single event.
	wp_unschedule_hook( 'wpcpm_people_mentees_tell' );
	// The daily event that deletes the saved comparison 30 days after the switch (`WPCPM_People_Parity_Retention::CRON`).
	wp_unschedule_hook( 'wpcpm_people_parity_delete' );
	// The rebuild of the live tracks that waits for its lock (`WPCPM_Track_Live::REBUILD`).
	wp_unschedule_hook( 'wpcpm_tracks_rebuild' );

	// The sponsor badge's rule, added by this request's init, leaves the rules before they are
	// written: flushed with it, the stored rules would keep it once the plugin is gone, its query
	// var no longer public, and `/sponsor-badge/<name>` would answer the home page.
	if ( class_exists( 'WPCPM_Sponsor_Badge' ) && isset( $GLOBALS['wp_rewrite']->extra_rules_top[ WPCPM_Sponsor_Badge::RULE ] ) ) {
		unset( $GLOBALS['wp_rewrite']->extra_rules_top[ WPCPM_Sponsor_Badge::RULE ] );
	}

	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'wpcpm_deactivate' );
