<?php
/**
 * Uninstall cleanup.
 *
 * Removes plugin state: settings, sync state, module options, custom roles and
 * the user meta this plugin wrote. User *accounts* are deliberately left behind -
 * they belong to real mentors, and a plugin removal is not a reason to delete
 * people. Accounts holding only a program role are moved to Subscriber.
 *
 * Two things are kept on purpose, and an inventory of them is mailed to the site's admin
 * address as the plugin goes (WPCPM_Institution_Agreement::manifest_kept_files()): the signed
 * Collaboration Agreements under uploads/.wpcpm-private/, encrypted, and the key that opens
 * them in the option `wpcpm_private_key`. They are the program's legal records, and a plugin
 * being removed is no reason to lose a signature. Delete both by hand if they are truly not
 * wanted; nothing else reads them.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// WordPress includes this file from inside `uninstall_plugin()`, and `wp plugin uninstall` calls
// the same function, so the file's top level is that function's scope and a global is in reach
// only once it is declared. Without this line `$wpdb` was undefined, the option sweep below died
// on a call to `get_col()` on null, and nothing after it ever ran: not the Track Builder's
// clean-up, the notices, the cron hooks or the mail log (the deep check of 1.109.1, TRACKS-2).
// bin/test-uninstall.php includes the file the same way.
global $wpdb;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-roles.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-read-once.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-settings.php';
// Named below for the flag of the Administrator guide's one-time move (1.123.41), whose constant it owns.
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-settings-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-checker-cards.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-settings-cards.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-settings-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-emails-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-email-page-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-email-log-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-help-folds.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-help-settings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-notices-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-guide-jobs.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-settings-choices.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-settings-rows.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-airtable.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-outcome-figures.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-learn.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-content-access.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-privacy-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-sign-ins.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-presence.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-plain-text.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-list-state.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-slack.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-resources-store.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-resources.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-tools-page.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-playground-page.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-wporg-profile.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-program.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-icons.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-ui.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-request.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-return.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-admin-redirects.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-flash.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-ceiling.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-abilities.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-ability-answers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-mcp.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-refusal-meter.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-notices.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-ics.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-lock.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-mail.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/mail/class-wpcpm-mail-catalog.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/mail/class-wpcpm-mail-templates.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/mail/class-wpcpm-mail-log.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/mail/class-wpcpm-mail-capture.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-contribution-teams.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-field-value.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-typed-text.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-form-errors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-updates.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-agreement-template.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-two-factor.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-language.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-spoken-languages.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-cohort.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-dates.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-roster-index.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-secret.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-private-files.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-image-upload.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-pdf-check.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-form-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-form-stash.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-dashboard-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-dashboard-frame.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-report-card-frame.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-screen-tabs.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-palette.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-columns.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-questions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-diff.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-headings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-place.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-changes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-live.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-publish.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-definition.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-tracks.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-partners.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-invites.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-choice.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tracks/class-wpcpm-track-store.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-module.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sync-module.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sync-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-keys.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-records.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-person-notes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-files.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-views.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-gates.php';
// Before the modules that use it: PHP declares a class only once the traits it uses are declared.
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/trait-wpcpm-accounts-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students-sync.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-enrollment-states.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-enrollments.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-fill.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-enrollment-emails.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-accounts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-report-pictures.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-report-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-feedback.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-graduation.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-activity.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-flags.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-start-pages.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-checklist.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-registration.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-airtable-row.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-registration-process.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-registration-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-registrations-tab.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-interest.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-interest-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-interests-tab.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors-sync.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-provision.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-assigned.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-notes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-questions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tutor-store.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tutor.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tutor-memory.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tutor-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tutor-transcripts-view.php';
// The calendar's three classes are required here for one reason: `WPCPM_Mentors`
// names them in its own `uninstall()`. This file builds its dependencies by hand
// rather than booting the plugin, so a class the modules reach for and this list
// forgets is a fatal in the middle of cleanup - which leaves everything behind and
// says nothing.
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-availability.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-days-away.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-calls.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-call-calendar.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-group-sessions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-engagement.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-application.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-application-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-application-queue.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-application-feed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-reminders.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-program-figures-feed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-grad-snapshots.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-directory.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-impact-consent.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-graduates.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-program-stats.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-impact.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-hours.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-hours-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-places.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-partner-places-feed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-certificate-codes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-airtable-row.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-activation.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-acknowledgement.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institutions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-countries-added.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-countries.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institutions-index.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-test-institutions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institutions-sync.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-announce.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-audit.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-members.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-agreement.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-policy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institutions-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-roster.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-roster-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-student-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-people.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-panel.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-agreement-generate.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-application.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-approval.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-record.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talks.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talk-notes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-leads.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talks-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-invites.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-list-invites.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-bulk-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-accounts-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-agreements-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-reports-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-application-lists.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-work-filter.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-quiet-students.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-quiet-students-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-overview-lines.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talks-weekly.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talks-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-talks-bulk-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-details.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-tracks.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-tutors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-areas.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-move.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-parity.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-parity-retention.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-move-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-emails-codes-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-enrollment-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-invites.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students-bulk-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-registrations-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-student-interests-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-students-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-invites.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors-bulk-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentors-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-impact-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-activity-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-applications-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-applications-bulk-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-applications-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-checker-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-mentor-checker-press.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-switch.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-changes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-privacy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-freeze.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-guard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-owed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-assignment.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-groups.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-history.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-student-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-student-track.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-students.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-export.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-import.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-import-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-create.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-invite.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-request.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-details-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-institution-resend.php';
// The semester report's two halves. `WPCPM_Institutions::uninstall()` calls `delete_all()` on
// the data half, so leaving them out of this list would be a fatal in the middle of cleanup.
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-semester-report.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-semester-report-screen.php';
// Instantiated by `WPCPM_Modules::uninstall()` like the other four; it was missing here, which
// would have been a fatal in the middle of cleanup on the day somebody uninstalled.
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-members.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-person.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-policy.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-roster.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-index.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-tiers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-tiers-run.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-tier-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-listing.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-page.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-badge.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-report.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-report-numbers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-report-files.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-report-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-event.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-event-planner.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-event-queue.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-event-list.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events-list.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-groups.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events-when.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events-art.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-community-events-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-report-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-manager-booking.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-feed.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-codes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-offers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-offer-review.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-claims.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-tools.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-usage.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-profile.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-interests.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-mentors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-logo.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-agreement.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-agreement-card.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-application.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-applications-weekly.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-approval.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-posts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-bulk.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsors-bulk-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-record-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-record-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-sponsor-offers-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-resources-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-site-checks.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-administrators-cards.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-cohort-timeline.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-cohort-timeline-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-administrators-dashboard.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-administrator-guide-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-administrator-updates-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-administrators.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-modules.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-tool.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-header-notices.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-emails.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-guide-text.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-guide-index.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-guide-search.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-guide-sources.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-ai-call.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-waiting.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-answer-links.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-handbook-answer.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-handbook-assistant.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-handbook.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/help-center/class-wpcpm-help-center-content.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/help-center/class-wpcpm-help-center-routes.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/help-center/class-wpcpm-help-center.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-mentor-checker-profile.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-mentor-checker-runner.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-mentor-checker-slack.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-mentor-checker.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-duplicate-vault.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-builder-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-builder.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-editor-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-history-screen.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-drawn.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-turn.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-names.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-editor.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-certificate.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/tools/class-wpcpm-track-certificate-press.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-tracks-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-track-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-track-question-form.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-track-questions-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-track-publish-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-track-certificate-view.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-wpcpm-tools.php';

WPCPM_Modules::uninstall();

// The stored rewrite rules, written again without the sponsor badge's rule, for a site whose rules
// still hold it: this request never ran the plugin's init, so the rule is not in memory to be
// written back, and left stored it would answer `/sponsor-badge/<name>` with the home page.
flush_rewrite_rules();

// The roster index the students sync writes for the institution side, and the stamp that
// says which institution a student belongs to. Both are the plugin's own cache of a fact
// Airtable holds; the accounts they describe are people and are left alone.
WPCPM_Roster_Index::delete_all();
// The enrollments, the mentor records and the person notes (People release 1), a removed one of each included:
// each class's `delete_all()` names both its statuses, `private` and `wpcpm_removed`. The status is registered first:
// a query keeps only the statuses registered when it runs and drops the rest without a word, and this request runs no
// init, so without it every removed one would stay behind.
WPCPM_Enrollments::register_post_status();
// The students' screenshots: their folder of the private store, which stays for the agreements.
WPCPM_Report_Pictures::delete_all();
delete_option( WPCPM_Report_Pictures::OPT_UNNAMED );
WPCPM_Enrollments::delete_all();
WPCPM_Mentor_Records::delete_all();
WPCPM_Person_Notes::delete_all();
// The post-graduation snapshots, at any status, half-written ones included.
WPCPM_Grad_Snapshots::delete_all();
// The tracks' certificate codes, sealed (People release 2): one option, which no prefix below sweeps.
WPCPM_Certificate_Codes::delete_all();
// How many emails and codes wait to be checked: after the enrollments and the codes, whose going makes the number old.
delete_option( WPCPM_Emails_Codes_Card::OPT_COUNT );
delete_metadata( 'user', 0, WPCPM_Students_Sync::META_INSTITUTION, '', true );
// The way back's stamp on every account changed on the site after the move (People release 2).
delete_metadata( 'user', 0, WPCPM_People_Switch::META_KEPT, '', true );
// The mark on an account made for an enrollment whose invitation is still owed (People release 2). Named as a
// literal: the accounts' class keeps the name to itself.
delete_metadata( 'user', 0, 'wpcpm_people_invite_owed', '', true );
// The three keys an activation of a mentor application leaves on the account it made a mentor
// (1.122.33): that its Mentors row is still to be written, when it was made, and why its invitation
// is held. The account is a person and is left alone.
delete_metadata( 'user', 0, WPCPM_Mentor_Provision::USER_ROW_PENDING, '', true );
delete_metadata( 'user', 0, WPCPM_Mentor_Provision::USER_ACTIVATED_AT, '', true );
delete_metadata( 'user', 0, WPCPM_Mentor_Provision::USER_INVITE_HELD, '', true );
// The accounts the mentors sync found by a mentor's WordPress.org username alone, waiting under Needs
// confirming on the Mentors screen's Sync tab (1.123.58).
delete_option( WPCPM_Mentor_Provision::OPT_UNCONFIRMED );
// The marker that a student registration not confirmed yet is still held (People release 2), which keeps
// the Registrations tab's Not confirmed yet view and the deletion of the unconfirmed going with the setting off.
delete_option( WPCPM_Student_Registration::OPT_UNCONFIRMED );
WPCPM_Tools::uninstall();
// The copies of rows deleted as duplicates, sealed cells and log entries together, with the daily event that erased
// them, and what finding and deleting them kept: the two other events, the report, the state and the locks. All by
// name, since what wrote most of them is gone from the plugin.
foreach ( get_posts(
	array(
		'post_type'        => 'wpcpm_dup_copy',
		'post_status'      => 'any',
		'numberposts'      => -1,
		'fields'           => 'ids',
		'suppress_filters' => true,
	)
) as $wpcpm_copy ) {
	wp_delete_post( (int) $wpcpm_copy, true );
}
wp_clear_scheduled_hook( 'wpcpm_duplicates_purge' );
wp_clear_scheduled_hook( 'wpcpm_duplicates_scan' );
wp_clear_scheduled_hook( 'wpcpm_duplicates_tick' );
delete_option( 'wpcpm_duplicates_state' );
delete_option( 'wpcpm_duplicates_report' );
delete_option( 'wpcpm_duplicates_last_scan' );
delete_option( 'wpcpm_duplicates_last_error' );
delete_option( 'wpcpm_duplicates_lock' );
delete_option( 'wpcpm_duplicates_delete_lock' );
// What the sponsors' earlier move onto the site kept, and what the sync before it left on a site that never made the
// move: its report and lock, the wait between its runs, and the six options and two events of the sync. The held
// index and team go with the sponsors' store.
delete_option( 'wpcpm_sponsors_migrated' );
delete_option( 'wpcpm_sponsors_migrate_lock' );
delete_transient( 'wpcpm_sponsors_migrating' );
delete_option( 'wpcpm_sponsors_state' );
delete_option( 'wpcpm_sponsors_report' );
delete_option( 'wpcpm_sponsors_last_sync' );
delete_option( 'wpcpm_sponsors_last_error' );
delete_option( 'wpcpm_sponsors_lock' );
delete_option( 'wpcpm_sponsors_sync_shrink' );
wp_clear_scheduled_hook( 'wpcpm_sponsors_daily' );
wp_clear_scheduled_hook( 'wpcpm_sponsors_sync_tick' );
WPCPM_Roles::unregister();

delete_option( WPCPM_Settings::OPT_NAME );
delete_option( WPCPM_Settings::OPT_VERSION );
// The one-time move of the Administrator guide's page to its new address has run (1.123.41).
delete_option( WPCPM_Settings_Screen::OPT_GUIDE_MOVED );
// The one-time flip of the plugin's private records to `private` status has run; the rows it
// flipped go with their modules above.
delete_option( WPCPM_Privacy_Guard::OPT_VERSION );
// Each track's private course invitation link (#298), and the course each was saved for.
delete_option( WPCPM_Track_Invites::OPTION );
delete_option( WPCPM_Track_Invites::OPTION_COURSES );
// The tracks only students at schools that have them ticked can choose (1.123.162), and a save's lock, which a request that dies leaves behind.
delete_option( WPCPM_Track_Choice::OPTION );
delete_option( WPCPM_Track_Choice::LOCK );
// The turn a press that makes a track takes, which a request that dies while making one leaves behind.
delete_option( WPCPM_Track_Builder::LOCK );
// What Administrators added to Tools and resources and hid there (1.123.149).
delete_option( WPCPM_Resources_Store::OPTION );
delete_option( WPCPM_Resources_Store::LOCK );
// The languages Administrators added to the forms.
delete_option( WPCPM_Spoken_Languages::OPTION );
// The countries Administrators added to the forms.
delete_option( WPCPM_Countries_Added::OPTION );

// A student's last report save, last Airtable edit and "we've already talked" stamp.
delete_metadata( 'user', 0, WPCPM_Student_Activity::META_REPORT, '', true );
delete_metadata( 'user', 0, WPCPM_Student_Activity::META_EDITED, '', true );
delete_metadata( 'user', 0, WPCPM_Student_Activity::META_TALKED, '', true );
// That an account has opened the Help Center once, so its button no longer pulses (Help Center, 14 Dec 2026).
delete_metadata( 'user', 0, WPCPM_Help_Center_Routes::META_SEEN, '', true );
// The quiet students' daily list, the time the switch last went On, the week of the last Monday
// email, the run's lock and each student's last reminder. The students module clears them too; a
// plugin can be deleted from a state where that never ran.
delete_option( WPCPM_Student_Flags::OPT_SNAPSHOT );
delete_option( WPCPM_Student_Flags::OPT_ON_SINCE );
delete_option( WPCPM_Student_Flags::OPT_WEEKLY );
delete_option( WPCPM_Student_Flags::LOCK );
delete_option( WPCPM_Student_Flags::LIST_LOCK );
delete_metadata( 'user', 0, WPCPM_Student_Flags::META_REMINDED, '', true );
// The first-week checklist: the time the switch first went on and each student's own ticks.
delete_option( WPCPM_Student_Checklist::OPT_ON_SINCE );
delete_metadata( 'user', 0, WPCPM_Student_Checklist::META_TICKS, '', true );
// That a graduate agreed to be shown on the Student Impact page, when and under which username, and the username of a yes that ended.
delete_metadata( 'user', 0, WPCPM_Impact_Consent::META, '', true );
delete_metadata( 'user', 0, WPCPM_Impact_Consent::META_BEFORE, '', true );
// The months mentors were asked for their hours. The hours are with the mentors' records.
delete_option( WPCPM_Mentor_Hours::OPT_ASKED );
// How many reminders of the mentors' course went on the last day one did, and the run's lock.
delete_option( WPCPM_Mentor_Reminders::OPT_SENT );
delete_option( WPCPM_Mentor_Reminders::LOCK );
// A change to several schools an Administrator was about to make.
delete_metadata( 'user', 0, WPCPM_Institution_Talks_Bulk::META_DRAFT, '', true );
// The Start here and Team Matcher pages' IDs. The pages stay: they are content an Administrator may have edited.
delete_option( WPCPM_Start_Pages::OPT_START );
delete_option( WPCPM_Start_Pages::OPT_MATCHER );

// When each account last signed in and visited (1.122.26), and the seed's two options.
delete_metadata( 'user', 0, WPCPM_Sign_Ins::META_SIGN_IN, '', true );
delete_metadata( 'user', 0, WPCPM_Sign_Ins::META_VISIT, '', true );
delete_option( WPCPM_Sign_Ins::OPT_VERSION );
delete_option( WPCPM_Sign_Ins::OPT_SINCE );

// The must-use file that limits Presence API to Administrators, when a release put it there. It stays while Presence
// API is active: the capability it asks for is gone by now, so it shows nobody who is online, where that plugin's own
// check would show anybody who may edit a kind of post. On a network it stays too: every site there reads the same file.
if ( ! is_multisite() && ! WPCPM_Presence::api_active() && file_exists( WPMU_PLUGIN_DIR . '/' . WPCPM_Presence::FILE ) ) {
	wp_delete_file( WPMU_PLUGIN_DIR . '/' . WPCPM_Presence::FILE );
}

// The institutions already announced on Slack (WPCredits#282), and the lock one announcer holds
// while it reads that set, sends and writes it back (1.123.57), which a request that dies sending
// leaves behind until its two minutes are up.
delete_option( WPCPM_Institution_Announce::OPT_ANNOUNCED );
delete_option( WPCPM_Institution_Announce::LOCK );

// The students each mentor has been told about ("Student assigned, to the mentor").
delete_option( WPCPM_Mentor_Assigned::OPT_TOLD );

// The wait Airtable last asked for, if the plugin is removed inside one.
delete_option( WPCPM_Airtable::BACKOFF_OPTION );
// The outcome figures (1.122.24): the stored set, the last attempt and a lock a run killed halfway
// left behind, with the weekly event and any retry.
delete_option( WPCPM_Outcome_Figures::OPTION );
delete_option( WPCPM_Outcome_Figures::RUN_OPTION );
delete_option( WPCPM_Outcome_Figures::LOCK_OPTION );
wp_clear_scheduled_hook( WPCPM_Outcome_Figures::HOOK );
wp_clear_scheduled_hook( WPCPM_Outcome_Figures::RETRY_HOOK );
// The Monday email of applications that wait too long (1.123.169): the week that is done, a run's lock and the event.
delete_option( WPCPM_Applications_Weekly::OPT_WEEK );
delete_option( WPCPM_Applications_Weekly::LOCK );
wp_clear_scheduled_hook( WPCPM_Applications_Weekly::CRON );
// The community events read from WordPress.org, the WordPress groups, and the reading that is booked twice a day.
delete_option( WPCPM_Community_Events::OPTION );
delete_option( WPCPM_Community_Groups::OPTION );
wp_clear_scheduled_hook( WPCPM_Community_Events::HOOK );
// The Countries routing map, rebuilt from the base by the next sync or by the button.
delete_option( WPCPM_Countries::OPT_NAME );
// The one-time repair of the sponsor accounts an older detach left holding posting
// capabilities has run (1.99.0).
delete_option( WPCPM_Sponsor_Members::OPT_CAPS_REPAIRED );
// The one-time marking of the test sponsors the store held at 1.123.18 has run.
delete_option( WPCPM_Sponsors_Index::OPT_TESTS_MARKED );
// A manager's rows-per-page choice for the sponsor accounts, which core keeps as user meta.
delete_metadata( 'user', 0, WPCPM_Sponsors::PER_PAGE_OPTION, '', true );

// Pending one-shot messages. Nobody is going to read "Saved." after the plugin is gone.
delete_metadata( 'user', 0, WPCPM_Flash::META, '', true );
// The rows a page each person chose on the Administrator Dashboard's lists.
delete_metadata( 'user', 0, WPCPM_List_State::META, '', true );

// The four header notices, both one-time setup flags, and the posts and audience meta the
// briefly post-backed version left behind. `delete_all()` removes the option and the posts;
// the meta goes separately because the posts are deleted by ID and orphaned rows would
// otherwise survive a post that had already been removed by hand.
WPCPM_Notices::delete_all();
delete_option( WPCPM_Notices::OPT_MIGRATED );

// The Student Report Card's module order: the site-wide option 1.95.11 wrote, and every
// student's own order since 1.95.12.
delete_option( 'wpcpm_student_modules' );
delete_metadata( 'user', 0, 'wpcpm_student_modules', '', true );

// Which Media Library file answers which screenshot question on the Designer Track's report
// form (1.98.2). The row goes; the attachments stay, like every other file this plugin put in
// the Media Library - deleting a student's pictures is a decision for whoever removes them in
// wp-admin, where what else uses them is visible.
delete_metadata( 'user', 0, WPCPM_Student_Report_Form::META_IMAGES, '', true );

// The Students Reports files fetched from the base (People release 1): every stored file other than an image is
// forgotten from the private store, which itself stays for the agreements' records, and then the class's option goes.
// It runs before the option sweep below because that option, `WPCPM_People_Files::OPT`, is the only list of those
// files: once the `wpcpm_people_` prefix has swept it, nothing would say which stored files are students'. The images
// stay, private Media Library attachments like every other file this plugin put there.
WPCPM_People_Files::delete_all();

// Every institution's module order (1.96.4), and every Track Builder form (1.101.0), a form the
// index lost track of included: `WPCPM_Track_Store::delete_all()` below finds forms through the
// posts and the index only. And the copies of a Learn course and of a course's structure the
// track editor keeps for a day (1.107.0; the deep check of 1.109.1, SURFACES-7): named after the
// course, so they are swept by prefix too, from the two rows a transient is where no object cache
// is installed, the value and its timeout; where one is installed they are not in this table and
// expire in the cache within the day. And the lock an account's invitation holds while it is sent
// (1.122.32), which a request that dies sending leaves behind, one row per account; the lock an
// application holds while it is made a mentor (1.122.33), one row per application, the same way; and
// the locks a school's details request is raised, decided and withdrawn under (Institutions release 2),
// one row per request and one per school, and the lock a note of a school's talks is added under, one per school or
// lead (the same prefix). And the order a company keeps its Sponsor Dashboard's four
// sections in, one option per sponsor (Institutions release 3), beside the order each institution keeps
// its Institution Dashboard's three in. And the lock a company's interest in a mentor is filed under
// (1.123.58), one row per sponsor and mentor. And the locks the Airtable copy holds (Institutions release 2):
// the one its list of pending copies is written under, and one per school while its copy is written. And the
// lock a lead is promoted under (Institutions release 2), one row per lead. And People release 1's options, every one
// named `wpcpm_people_` (the list view, the fill's staging pages, its runs and its lock, the parity report, the file
// progress, the import's last read), and the person's lock, one row per account or address. And a mentor record's lock
// (People release 2), one row per mentor key, which the fill takes around each mentor record it writes. And the locks a
// change for several students, mentors, applicants or sponsors is taken under, one row per Administrator. And the turn
// a press of the Track Builder takes while it writes a track, one row per track. And the lock on an address while a person
// is added to a sponsor with it, and what that press came to, kept a minute.
foreach ( array( 'wpcpm_institution_modules_', 'wpcpm_sponsor_modules_', WPCPM_Tracks::OPT_FIELDS_PREFIX, '_transient_wpcpm_learn_', '_transient_timeout_wpcpm_learn_', WPCPM_Mail::INVITE_LOCK, WPCPM_Mentor_Application::LOCK_PREFIX, WPCPM_Student_Registration::LOCK_PREFIX, WPCPM_Institution_Request::LOCK_PREFIX, WPCPM_Sponsor_Mentors::INTEREST_LOCK, 'wpcpm_institution_copy_lock', WPCPM_Institution_Leads::LOCK_PREFIX, 'wpcpm_people_', WPCPM_Enrollments::LOCK_PREFIX, 'wpcpm_mrec_', 'wpcpm_account_delete_', WPCPM_Students_Bulk::LOCK, WPCPM_Mentors_Bulk::LOCK, WPCPM_Mentor_Applications_Bulk::LOCK, WPCPM_Sponsors_Bulk::LOCK, WPCPM_Track_Turn::PREFIX, WPCPM_Sponsor_Person::LOCK, '_transient_' . WPCPM_Sponsor_Person::ANSWER, '_transient_timeout_' . WPCPM_Sponsor_Person::ANSWER ) as $wpcpm_prefix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Sweep stored lock rows and options past the cache during uninstall.
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $wpcpm_prefix ) . '%' ) ) as $wpcpm_swept_option ) {
		delete_option( $wpcpm_swept_option );
	}
}

// The Track Builder's tracks (1.100.0): every definition post with its revisions, and the
// options the live site runs on.
WPCPM_Track_Store::delete_all();

// And what else the Track Builder keeps outside its posts and options (the deep check of 1.109.1,
// SURFACES-7): the lock of what is live, which a request killed while it holds it leaves behind; the
// lock a publish run held before that one (1.104.0), left behind the same way; and the copy of the
// base's schema the track editor reads (1.105.0). The Learn copies went with the sweep above.
delete_option( WPCPM_Track_Live::LOCK );
delete_option( WPCPM_Track_Publish::OPT_LOCK );
delete_transient( WPCPM_Airtable::SCHEMA_TRANSIENT );

// The bases and the column options the Settings screen keeps a day for its lists, and the read of
// them that failed, which it remembers five minutes.
delete_transient( WPCPM_Airtable::BASES_TRANSIENT );
delete_transient( WPCPM_Airtable::OPTIONS_TRANSIENT );
delete_transient( WPCPM_Airtable::FAILED_TRANSIENT );

// The stats page's figures, kept an hour.
delete_transient( WPCPM_Program_Stats::TRANSIENT );
delete_transient( 'wpcpm_program_stats' ); // The name before the answer's shape changed.

// The mentor impact figures, kept an hour.
delete_transient( WPCPM_Mentor_Impact::TRANSIENT );

// The names of the tables a Mentors row links to (the countries and the languages), kept a day by
// the table so that a row is not written with a read of each (1.122.33).
delete_transient( WPCPM_Mentor_Airtable_Row::LINKS_TRANSIENT );

// The program's figures feed keeps its answer a day (outcome figures, release 2).
WPCPM_Program_Figures_Feed::delete_all();

// The partner places feed keeps its answer fifteen minutes.
delete_transient( WPCPM_Partner_Places_Feed::TRANSIENT );

delete_option( WPCPM_Notices::OPT_PLAIN );
delete_metadata( 'post', 0, WPCPM_Notices::META_AUDIENCE, '', true );

// Access levels are meaningless once the capabilities that read them are gone.
delete_metadata( 'post', 0, WPCPM_Content_Access::META_KEY, '', true );

// Both syncs, not just the mentors one. The students module clears its own in
// `deactivate()`, which WordPress does run in the ordinary deactivate-then-delete
// flow - but a plugin can also be deleted from a state where that never fired, and
// a scheduled hook whose callback no longer exists is a cron entry that fails
// silently forever. The mentors hooks were already cleared here; the asymmetry was
// the bug.
wp_clear_scheduled_hook( WPCPM_Mentors_Sync::CRON_DAILY );
wp_clear_scheduled_hook( WPCPM_Mentors_Sync::CRON_TICK );
wp_clear_scheduled_hook( WPCPM_Students_Sync::CRON_AUTO );
wp_clear_scheduled_hook( WPCPM_Students_Sync::CRON_TICK );
wp_clear_scheduled_hook( WPCPM_Student_Flags::CRON_DAILY );
wp_clear_scheduled_hook( WPCPM_Mentor_Calls::CRON_REMINDERS );
wp_clear_scheduled_hook( WPCPM_Mail::CRON_QUEUE );
wp_clear_scheduled_hook( WPCPM_Institutions_Sync::CRON_DAILY );
// The one extra run a patch of the institutions index asks for while a sync reads (Institutions
// release 2), on the same hook with arguments of its own, which a clear that names none leaves.
wp_clear_scheduled_hook( WPCPM_Institutions_Sync::CRON_DAILY, WPCPM_Institutions_Sync::AGAIN_ARGS );
wp_clear_scheduled_hook( WPCPM_Institutions_Sync::CRON_TICK );
// The Airtable copy's hourly retry (Institutions release 2), which the module's deactivate() clears too.
wp_clear_scheduled_hook( 'wpcpm_institution_copy_hourly' );
// The Monday email of follow-ups due (Institutions release 2), which the module's deactivate() clears too.
wp_clear_scheduled_hook( WPCPM_Institution_Talks_Weekly::CRON_DAILY );
// The Claude access log's daily sweep (1.123.30), which `WPCPM_MCP::deactivate()` clears too.
wp_clear_scheduled_hook( WPCPM_MCP::CRON_SWEEP );
// One person's views tried again a minute after their lock refused it (People release 2): a single event per key,
// which deactivation clears too. Named as a literal: the views' class keeps the name to itself.
wp_unschedule_hook( 'wpcpm_people_views_catchup' );
// One person's account tried again a minute after a refusal (People release 2): a single event per key, which
// deactivation clears too. Named as a literal: the accounts' class keeps the name to itself.
wp_unschedule_hook( 'wpcpm_people_account_retry' );
wp_unschedule_hook( 'wpcpm_people_address_retry' );
// The mentors set on a student on the site, told a minute on (People release 2): a single event, which deactivation
// clears too. Named as a literal, as the two above.
wp_unschedule_hook( 'wpcpm_people_mentees_tell' );
// The daily event that deletes the saved comparison 30 days after the switch, which deactivation clears too. Named as
// a literal, as the three above.
wp_unschedule_hook( 'wpcpm_people_parity_delete' );
// The rebuild of the live tracks tried again a minute after its lock was somebody else's, which deactivation clears too.
wp_unschedule_hook( WPCPM_Track_Live::REBUILD );
// The enrollments' daily run and the whole rebuild it books (People release 2), which deactivation clears too.
wp_clear_scheduled_hook( WPCPM_Student_Graduation::CRON_DAILY );
wp_clear_scheduled_hook( WPCPM_Student_Graduation::CRON_REBUILD );
// Named as literals because the classes that owned them are gone. A site upgrading from the
// version that kept a local copy still has both schedules and the table, and a scheduled hook
// whose callback no longer exists fails silently for ever.
wp_clear_scheduled_hook( 'wpcpm_handbook_sync_daily' );
wp_clear_scheduled_hook( 'wpcpm_handbook_sync_tick' );

// The email log's table, its two options, the option the plugin kept its mail in before 1.122.18
// and the daily cleanup; anyone still waiting for an invitation that is no longer coming, and the
// counts and times of the last bulk invite (the final fix wave of the deep check of 1.109.1); and the
// lock the queue is written under (1.123.58), which a request that dies holding it leaves behind.
WPCPM_Mail_Log::uninstall();
// Need help?'s index: both tables, the schema version, the state, the handbook's state, the lock and both events.
WPCPM_Guide_Sources::uninstall();
// Need help?'s daily counts of how its questions ended, which hold no text.
delete_option( WPCPM_Handbook_Answer::OPT_COUNTS );
// The tutor's transcript (AI Mentor R3): its table, its schema version and the daily purge.
WPCPM_Tutor_Store::uninstall();
// The tutor's learner memory: its table, schema version option, and daily consolidation event.
WPCPM_Tutor_Memory::uninstall();
// The AI Mentor's persona (AI Mentor R3).
delete_option( WPCPM_Tutor::OPT_PERSONA );
// The AI Mentor's daily counts of how its messages ended, which hold no text.
delete_option( WPCPM_Tutor::OPT_COUNTS );
// The Administrators' edits of the emails and of the signature and footer (1.122.19).
delete_option( WPCPM_Mail_Templates::OPTION );
// The time each email was last saved in Emails, the one trace a save with the shipped words leaves.
delete_option( WPCPM_Mail_Templates::OPT_SAVED );
// The lock the two are written under, which a request that dies holding it leaves behind.
delete_option( WPCPM_Mail_Templates::LOCK );
// Forced: an uninstall deletes the queue whether or not a request holds its lock, since nothing
// of the plugin's may run after it (the fix wave of 1.123.58).
WPCPM_Mail::clear_queue( true );
delete_option( WPCPM_Mail::RUN_OPTION );
delete_option( WPCPM_Mail::QUEUE_LOCK );

// Reminder markers on calls. `WPCPM_Mentor_Calls::delete_all()` removes the calls
// themselves, but a call deleted by hand before now would leave its marker behind.
delete_metadata( 'post', 0, WPCPM_Mentor_Calls::META_REMINDED, '', true );
