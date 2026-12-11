# Students and mentors off Airtable, release 2 (the site reads its own record): Implementation Plan, the frame

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> **This is the frame.** It fixes the streams, the files, the interfaces and the task list. Each group of tasks gets its steps from a later writer, who is handed this document and decides nothing about another task. Where a task's steps and section 4 differ, section 4 wins until an amendment says otherwise.

## 1. Header

**Goal.** Release 2 puts the site's own record in charge of students and mentors, behind one setting that ships off: the setting `people_on_site` and its one change path, the freeze, the guard, the switch's steps and the way back's safety; every screen, form, handler, email and cron moved onto the record; the Students and Mentors views with their cards; graduation with a day; the accounts that follow an enrollment; the privacy tools; the feed for outside readers. With the setting off the site goes on reading Airtable's copies.

**Architecture.** One reader (`WPCPM_People`) answers from the copies while the setting is off and from the record once it is on. Every writer has two branches by that one test: off, it writes Airtable as today; on, it writes the record under the person's lock, with a history row. Four actions carry each change to the views, the accounts and the emails, and every listener returns at once while the setting is off. The freeze stops every writer and both syncs for the sitting, the guard reads twelve conditions, and the switch runs eight stamped steps, writing the setting in the seventh.

**Design:** `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md` as it stands at `5680b7a2`, approved by the product owner on Thursday 26 November 2026: "design", with its section numbers. Its decisions (the list at its top and its section 2) are closed. **Release 1's plan:** `docs/plans/2026-11-27-students-and-mentors-release-1.md`: "R1", with a section or an item of its section 11, which binds this release wherever it changes an interface.

**Code base.** Branch `feature/people-off-airtable` at `5680b7a2`: release 1 as built and reviewed, plugin 1.123.107 in its header, not released yet. Every line number here is that commit's; a function is found by its name. Every pinned count quoted is read again by the task that changes it. The version is read on the day of the release.

**What release 2 changes for a person, with every setting as it ships** (design 14.3, word for word): "the Students and Mentors views, read-only, with their one line (9.4); the "Students' and mentors' record" row on Settings > Advanced, off; nothing else. The freeze, the forms, the decisions, the queue and the graduation action are present in the code and shown only when their state is on."

Checked against the code, four more things can be met, each the design's own elsewhere, named here so that the release's census does not report them as faults: Tools > Emails lists a new area, Enrollments, and the Log's Area filter offers it (design 10.1, 14.5); the public route `wpcpm/v1/program-figures` answers, from the copies, and the two snapshot routes answer an account that holds the new capability (design 12); WordPress's Export Personal Data and Erase Personal Data tools reach the record (design 13.2); and with `people_shadow` on a fill also reads the accessibility needs and the feedback free text (design 6.1).

**The calendar**, all times UTC. The dates the design fixes do not move later; nothing here is after 31 December. Tuesday 1 to Friday 11 December: release 2 built (3.4). Friday 4 December: the owner of the email texts asked of the product owner (D8). Tuesday 8 to Thursday 10 December: release 1's release, rehearsal and `people_shadow` on (R1 section 8), the controller's, beside the build. Monday 14 to Wednesday 16 December: the last merge, the whole-branch review, its fix wave, A51 and the release checks (8.1). **Thursday 17 December: release 2 released, the setting off; the first rehearsal.** Monday 21 December: release 3. Tuesday 22, Wednesday 23, Thursday 24 December: the second rehearsal, the last small release, the forms closed and the dry run. Monday 28 December from 00:00: the day.

**Commit prefix:** `People R2:`, in both streams; no version in a subject.

## 2. Global constraints (binding every task)

**As R1's section 2, each line checked against the code at `5680b7a2` and still true.**

- Tests first, red then green. No pinned check is loosened, removed or skipped; a pin that grows is updated in the same commit.
- New commits only, never amended or rebased; files named one by one; a `Co-Authored-By:` line for the model that wrote the commit.
- Never `git stash`. No push, ssh, Docker, network, Airtable, Slack or live site. An implementer never prints the `wpcpm_settings` option and never merges.
- An interface of section 4 is frozen: an implementer that cannot build to it stops and reports.
- A class of the other stream that is not merged yet is stood in whole by the suite, only when `class_exists()` says it is not loaded.
- WordPress's own tables only (the connection is latin1). Every new option has autoload off. No answer, note or accessibility disclosure sits in an option but the fill's staging.
- A certificate code never sits unsealed in an option, a meta row, a staged page, a fixture, a test, a report, a commit or a file. Release 2 adds the one place it is read in the clear, in memory: the Student Report Card drawn for its student or for an Administrator (4.13).
- No column or choice is named by a school (`WPCPM_Tracks::live()`, `WPCPM_People_Fill::CODE_PREFIX`).
- The copy rules of R1's section 2, all of them (plain hyphens, no em or en dash; US English; "Administrators"; full product names; "Education Directory"; no sentence starting "Please"; a singular and a plural for a counted word; nothing a person reads links to Airtable; no real person's, school's or company's name anywhere, with Student A, School A and `example.org` in their place; hours never a requirement, a mentor optional; `Settings > Advanced`), and "Airtable", never "the base", in a sentence a person reads (R1 item 102).
- Screens are built from the shared parts only (`WPCPM_UI`, `assets/css/parts.css`, `WPCPM_Dashboard_Card`), in the Administrator Dashboard's frame: one primary button a card, a quiet row action, a danger button for a destructive act, `WPCPM_Dashboards::render_combo()` for a type-and-pick field.
- The traps of R1's section 2 stand: the requires in `wpcredits-program-manager.php` and `uninstall.php` (`bin/test-roles.php`, the one suite stream B's branch may fail between merges, for its own new files); the suites that pin lists, `bin/test-mail-catalog.php` and `bin/test-people-keys.php` now among them; the 33 suites that load the students sync or the mentors dashboard alone, so a call from either into a class of this release is guarded by `class_exists()`; the uninstaller's fixed list of prefixes; guides built twice; a version bumped in four places.
- Before it reports, a task runs, and reads the output of: its own suites and its "keep working" list; the whole battery; `php bin/check-references.php`; `php bin/check-spelling.php`; `bash bin/check-standards.sh` with a PHP memory limit above 128M (R1 item 157); the layout harness when a screen changed; the dash check over every file it changed. Its report holds its commits, each check's result, its files, and the hand-over lines of 3.2 in full.

**Changed from R1's section 2.**

- "Nothing is deleted for good" has two exceptions, both decided on 26 November (D17): the retention pass (accessibility needs 90 days after an enrollment closes; a registration marked Spam after 30 days) and the eraser of WordPress's privacy tools. A removal is still the status `wpcpm_removed`.
- "Release 1 reads no `HELD` column and no record comment" ends: the fill's held fields, the import's notes and comments and the archive's held columns arrive, each only while `WPCPM_People_Privacy` is loaded (I11; A54, B26, B28).
- "The fill, the import and the archive send no email, write nothing to Airtable and change no account" holds for them still, and for the switch's steps 1 to 7 and for `off()`. Step 8 sends one notice for each registration of the freeze.

**Release 2's own.**

- **With the setting off, nothing a person meets changes** but what the header lists. Every task proves it for what it touches: its "keep working" suites pass unchanged, and where it adds a branch, a recording of the off branch's writes, requests, hooks and mail, taken on the unchanged code, is pinned.
- **One test of the mode.** A branch asks `WPCPM_People::on_site()` and nothing else; no code reads the setting by its name. Every listener of the four actions returns at once while it is off, and the fill fires none of them.
- **Site mode makes no Airtable request about a student or a mentor** (A55). The Institutions table's copy and its two creates stay (design 8.8).
- **The freeze** (design 8.2; 4.5): every writer of a student's or a mentor's row refuses before it writes, with the one sentence, and keeps what was typed; reading goes on; both syncs do not run. It never begins over a sync in flight and never lifts by itself. Its until time is Monday 28 December, 02:00 UTC, moved once at most, by at most 30 minutes.
- **The guard** (design 8.3; 4.6): twelve conditions in the design's order, the first that refuses answered, each sentence beginning "The students' and mentors' record was not moved:". Condition 5 takes nothing but zero blocking rows of a report built by a complete fill of both groups (R1 items 134, 169).
- **One change path** (design 8.1; 4.7): the setting is turned on only by `wp wpcredits people_switch`, in its seventh step, and off only through `WPCPM_People_Switch::off()`. Only those two patch the key (a source check pins it).
- **A step is made once.** Each step is stamped when it ends and the command resumes at the first not stamped; steps 2, 3 and 8 are also idempotent per registration, per send and per enrollment.
- **An email is sent once and never missed** (design 10.2): the sender reads `_wpcpm_enr_mailed` under the person's lock, sends only when its key is absent, and stamps only once the mailer accepted. Nothing from before the day sends. On the live site a test email goes to the one test address only.
- **The way back** (design 8.9) has no guard; `off()` stamps `wpcpm_people_kept` before it writes the setting, and neither sync ever revokes an account so stamped. Nothing is copied back to Airtable.
- **A change is in the history or it did not happen** (R1 item 47), and a history row holds no personal value (R1 item 48), for every writer this release adds.
- **Privacy** (design 13): the list view, the roster index, the CSV, the feed and the filter carry no answer, note, reason, file name or accessibility disclosure; accessibility needs are in no view and are read through one fenced reader.
- **From R1's reviews, for every screen and writer:** no screen prints a refusal of `insert()`, `patch()` or `move()` unchanged (item 45); "current" is read from the state, and `reason` shown only at Dropped out (item 50); a key is compared exactly, a call site that swaps `is_record_id()` for `WPCPM_People_Keys` passes `trim( (string) $value )` and pins a padded value (item 3); a writer that mints says what its caller gets when `random_int()` throws (item 4); a rule that grants access is read in the code before it is changed (item 85).

## 3. The two streams

### 3.1 Branches and worktrees

Both are cut by the controller from the commit of `feature/people-off-airtable` that holds this frame. Release 1 is released from that branch itself, so no commit of release 2 lands there; a fix made to release 1 after its rehearsal is merged into stream A the day it lands.

- **Stream A:** `feature/people-r2`, worktree `~/GitHub/wpcredits-program-manager/.worktrees/people-r2`: the switch and all around it, the syncs, the student's and the school's screens, the emails, the Students view and the enrollment card, the fill's held fields, the shared files, the guides and the version.
- **Stream B:** `feature/people-r2-b`, worktree `.worktrees/people-r2-b`: the two shared parts, the mail catalog and texts, the mentor record's writers, registration, the school's import, activation, the accounts, graduation, the certificate codes, the privacy tools, the outside readers, the Mentors view and the mentor card, the readers in classes of their own, the import's notes. Its tasks in other repositories use those repositories' worktrees.

### 3.2 One owner per shared file

Design 14.2's table, corrected to the files as they are at `5680b7a2`. Never two committers in one file at a time. **Paths are written short from here on:** `m/x.php` is `includes/modules/class-wpcpm-x.php`; `i/x.php` is `includes/class-wpcpm-x.php`; `t/x.php` is `includes/tools/class-wpcpm-x.php`; `mail/x` is `includes/mail/x`; `b/x.php` is `bin/test-x.php`; "the loader" is `wpcredits-program-manager.php` with `uninstall.php`.

| Files | Owner | How the other stream's change reaches them |
|---|---|---|
| The loader (the requires, `wpcpm_bootstrap()`'s inits, the cron schedules, the sweep prefixes) | A | Each B task's report lists its lines; A writes them in the merge's follow-up, the same day |
| `i/privacy-guard.php`, `i/roles.php`, `b/privacy-guard.php`, `b/roles.php` | A | B15 hands over `wpcpm_grad_snapshot` and `CAP_SNAPSHOTS`; written at M8 |
| `i/cli.php`, `b/cli.php` | A | B hands over a two-line wrapper with its docblock for `certificate_code` (M4), `people_owed` (M5), `people_changes` (M7), and the new option lines of `people_import` (M8) |
| `i/settings.php`, `i/settings-screen.php`; `m/enrollments.php`, `m/enrollment-states.php`, `m/people.php`, `m/people-fill.php`, `m/people-files.php`, `m/institution-audit.php`, `i/roster-index.php`; `m/people-views.php`, `m/people-move-card.php`, `m/people-parity.php` (B's in release 1); `m/students-sync.php`, `m/mentors-sync.php`, `m/sync-module.php`; `m/student-report-form.php`, `m/student-feedback.php`; `m/administrators-dashboard.php`, `m/administrators-cards.php`; `m/institution-roster.php`, `-roster-view`, `-student-view`, `-export`, `-students`, `-student-form`, `m/institutions.php`; `includes/tracks/class-wpcpm-track-publish.php`; `t/duplicate-delete.php`, `t/duplicates-scan.php`, `t/duplicate-finder-screen.php` | A | Not touched by B. What B needs of the stores is A56's, merged at M1. A35a calls B25a's `for_enrollment()`. A48a adds both views to the menu and draws the Mentors view when its class is loaded, so B11 hands over nothing |
| `m/mentor-records.php`, `m/people-move.php`, `m/person-notes.php`; `m/institution-import.php`, `-import-form`, `-create`; `m/student-registration.php`, `-registration-process`, `-registration-form`, `-registrations-tab`, `m/student-airtable-row.php`; `m/mentor-activation.php`, `-provision`, `-airtable-row`, `m/mentor-application*.php`, `t/mentor-checker*.php`; `m/student-graduation.php`; `m/mentor-notes.php`, `m/mentor-calls.php`, `m/group-sessions.php`, `m/student-questions.php`, `m/tutor-transcripts-view.php`, `m/tutor-store.php`; `mail/class-wpcpm-mail-catalog.php`, `mail/class-wpcpm-mail-templates.php`, `mail/templates/enrollments.php`, `mail/templates/student-registrations.php`; `i/ui.php`, `assets/css/parts.css`; `i/ability-answers.php`, `m/mentor-engagement.php`, `m/student-flags.php`, `m/students-table.php`, `i/notices.php`, `i/dashboards.php`, `t/handbook-assistant.php`, `m/sponsors-dashboard.php`, `m/institutions-dashboard.php`, `m/mentor-availability.php`, `m/mentor-assigned.php`, `m/outcome-figures.php`, `m/semester-report.php`; `includes/tracks/class-wpcpm-track-definition.php` and the seeds | B | Not touched by A. The freeze in these files is built by the B task that owns each (A40b, A41a, A42a, A42b, A44a). B29's writers reach A at M2. The ids and placeholders A sends are frozen in 4.10, so A hands over nothing to the catalog |
| `m/students-dashboard.php` | A until M6 (A27, A35b), B after it (B9b, B9c) | By the date |
| `m/mentors-dashboard.php` | B until M8 (B9b, B9c), A after it (A54) | By the date |
| `b/people-keys.php` | Both, by rows | A task lowers its own rows and the totals and never edits another task's rows (R1 item 1); a merge that meets two lowered totals is resolved by the controller to the sum |
| `b/people-freeze.php` | A | Not touched by B. Each B task puts its freeze checks in a suite of its own file: `b/student-registration.php` (A41a), `b/enrollment-graduation.php` (A44a), `b/mentor-activation.php` (A42a), `b/institution-create.php` (A40b). `b/feedback.php` is A's until M3; no B task changes it |
| `readme.txt`, the version, the pot, `docs/sections/*.md` | A (A51) | B's changelog lines and guide notes in its reports |

### 3.3 Hand-overs, as dated merges (the controller's)

Every merge is `git merge --no-ff`, made by the controller in the receiving worktree after the giving branch's suites pass there. A conflict on a file with one owner means a task broke 3.2: it is reopened. All are earlier than the design's three merge points (9, 14 and 16 December).

| Merge | When (UTC, 2026) | What | From, into | A's follow-up, the same day |
|---|---|---|---|---|
| M1 | Wednesday 2 December, 09:00 | A56, A25, A27 | A into B | |
| M2 | Wednesday 2 December, 09:00 | B29, B1, B2, B3, B13 | B into A | `m/graduates.php` required and started; the sweep prefix `wpcpm_mrec_` |
| M3 | Friday 4 December, 09:00 | A26a, A28a, A28b, A29a, A29b, A31a, A33a, A33b | A into B | |
| M4 | Friday 4 December, 13:00 | B4, B24, B25a, A37, A41a, A41b and A41c (only if built, section 9 item 3), A44a, A42a, B9a | B into A | `m/certificate-codes.php` required, started, in the uninstaller; the `certificate_code` wrapper |
| M5 | Tuesday 8 December, 09:00 | A42b, A40a, A40b, A43a, A43b, A44b, B23, A26b | B into A | `m/people-accounts.php`, `m/people-owed.php`; the daily cron's schedule; the `people_owed` wrapper |
| M6 | Tuesday 8 December, 13:00 | A30a, A31b, A32a, A34, A35a, A35b, A36a; `m/students-dashboard.php` goes to B | A into B | |
| M7 | Thursday 10 December, 09:00 | B7, B8a, B8b, B25b, A30b, B5, B6, B9b, B9c, B28 | B into A | `m/people-privacy.php`, `m/program-figures-feed.php`, `m/people-changes.php`; the `people_changes` wrapper |
| M8 | Monday 14 December, 11:00 | B10a, B10b, B11, B12a, B12b, B12c, B15, B26, B27; `m/mentors-dashboard.php` goes to A | B into A | `m/mentors-view.php`, `m/mentor-card.php`, `m/grad-snapshots.php`; the post type in the privacy guard and in `uninstall.php`; `CAP_SNAPSHOTS`; the `people_import` lines |
| M9 | Monday 14 December, 15:00 | Everything on A | A into B | B removes its whole-class stand-ins |

### 3.4 Build order and days

**Sizes.** A slot is a third of a working day at the institutions' pace (design 14.6). Stream A holds 37 tasks of 36.5 slots, stream B 42 plugin tasks of 36.5 slots: 79 tasks, 73 slots. The design counted 44 tasks for the same work. The difference is the cuts of section 6 (24 tasks above half a day cut in two or three) and eight tasks added (A33b, A54, A55, A56, B26, B27, B28, B29), most of them handed on by release 1.

**The pace this frame is laid at: four slots a day a stream.** At the design's three a day the 73 slots need 12.2 days a stream, and there are nine before the review: the work does not fit at that pace, and the frame says so. Release 1's 29 tasks and F0, with their reviews, the whole-branch review and its fix wave, were built between Thursday 26 November 22:30 and Friday 27 November 14:01 local time (111 commits), above 15 slots a day a stream. Four a day is a third above the design's count and about a quarter of the pace seen. The design counted three a day (14.6); at three, the slip list's items 4 to 10 would be needed from the start, and the frame does not apply them now: the read of the pace at M3 decides (below).

No day of either stream holds more than four slots. The slots of each day are in brackets.

| Day (2026) | Stream A | Stream B |
|---|---|---|
| Tuesday 1 December | A56; A25; A27 (3.5) | B29; B1; B2; B3; B13 (4) |
| Wednesday 2 December | M1, M2 at 09:00; A26a; A28a; A28b; A29a (4) | B4; B24; B25a; A37 (4) |
| Thursday 3 December | A29b; A33a; A33b; A31a (3.5) | A41a; A41b and A41c only on the product owner's yes (section 9, item 3), else their 1.5 slots are left free; A44a; B9a (4) |
| Friday 4 December | M3 at 09:00; A34; M4 at 13:00; A32a; A30a (3.5) | A42a (morning); A42b; A40a; A40b (4) |
| Monday 7 December | A31b; A35a; A35b; A36a (4) | A43a; A43b; A44b; B23; A26b (4) |
| Tuesday 8 December | M5 at 09:00; M6 at 13:00; A36b; A38a; A38b; A39a (4) | B7; B8a; B8b; B25b; A30b (4) |
| Wednesday 9 December | A39b; A45a; A45b; A46 (4) | B5; B6; B9b; B9c; B28 (4) |
| Thursday 10 December | M7 at 09:00; A32b; A47; A48a; A48b (3.5) | B10a; B10b; B11; B12a (4) |
| Friday 11 December | A49a; A49b; A50a; A50b (4) | B12b; B15; B26; B27 (4) |
| Monday 14 December | M8 at 11:00; A54; A55 (1.5); M9 at 15:00; the whole-branch review from 15:00 | B12c (0.5) before 11:00; then B14, B16, B17, B19 in their repositories, to Wednesday 16 December |
| Tuesday 15, Wednesday 16 December | The review's fix wave and A51; the release checks | |
| Thursday 17 December | The release; the first rehearsal | The readers' releases |

Built in this order, not in number order: A56 and B29 make the stores ready for writers; A27's freeze is needed by every writer of both streams (M1); A26a is pure and stands in B's classes; A33a's `rebuild_all()` and `write_stamps()` come before A31a, which owns `run()` and wires steps 4 and 5; A33b's per-person rebuild comes before any screen is moved; A30a needs `back_to_waiting()` and A32a needs A41a and A44a (M4); A31b needs A32a and A44a's `release_kept()` (M4); A32b needs A45a's `stamp_before()` and A46's `registered()`; A35a needs B25a (M4); A39b, A49b and A50b need A44b's `graduate()` (M5); A45a needs B3 (M2) and comes before A49b's welcome button; A48a needs B1 and B2 (M2); B7 and B8a need A56's `erase()` and come before A54, B26 and B28, which read held text (I11); B9b and B9c need `m/students-dashboard.php` (M6).

**How many spare days.** At four slots a day: none whole. The building ends on Friday 11 December, with B12c on Monday before M8 and A54 and A55 after it. Monday then holds, in this order: B12c by 11:00; M8 at 11:00 and its follow-up; A54 and A55; M9 at 15:00; the whole-branch review from 15:00. Tuesday and Wednesday hold the review, its fix wave, A51 and the checks. At the pace of 26 and 27 November the building takes about three days and leaves about six. The controller reads the pace at M3 (Friday 4 December, 09:00), when stream A should hold 11 slots and stream B 12. With fewer than 9 in either, that stream will not end by 11 December, and the slip list is applied that day from item 4 (design 14.7): B19, B16 with B15, B17, B14 with B13, then B5 and B6, the mentor card's details form (B12b), the CSV (A48b). No item of the never-cut list waits, and the date does not move.

**Whether the first rehearsal could soundly come earlier.** Yes, by as much as the build ends early, and it is worth taking: each day gained goes to A52, A53 and the second rehearsal's margin. It is sound on the first working day after all four of these hold: (1) M9 is made and the whole-branch review's fix wave is merged and checked; (2) release 1's rehearsal has passed (planned Wednesday 9 December), since the first rehearsal stands on a record filled from a saved read; (3) the product owner has answered section 9's item 1, since B9c decides who reaches a screen in site mode; (4) the Docker copy is free. So not before Thursday 10 December. It runs on the built zip installed on the copy and needs no live release: the release may go out the same early day (it changes only what the header lists, and gives the owner of the email texts more days in Tools > Emails) or stay on Thursday 17 December, when any check the early rehearsal failed is run again on the released zip.

## 4. Interfaces, frozen before the build

Every name below is **new** unless a path or "R1" is given for it. "Closed by the plan" marks a choice the design leaves open. Each entry names the design's section and, where one changed it, the item of R1's section 11; where release 1's code holds a name the design gives differently, the code's name stands. A sentence in quotation marks is what a person reads.

### 4.1 Settings, options, post types, meta, actions, locks, crons, routes, commands

- **Setting** `people_on_site` (design 8.1; `WPCPM_People::SETTING`, R1 4.7): boolean, default `false`, in `WPCPM_Settings::defaults()` and `scopes()['advanced']` right after `people_shadow`, and in the boolean flags list, so a stored value is always a boolean (R1 item 67). Read only through `WPCPM_People::on_site()`. Its row sits on Settings > Advanced, Pipeline stages, right after the `people_shadow` row, drawn the same way (R1 item 124): label "Students' and mentors' record"; box "The site keeps the record"; description "Turned on with wp wpcredits people_switch on the day of the move."; in the row's Details fold "From then both syncs stop reading Airtable, every change is made on the site, and the site sends the students' and mentors' emails." and the off hint "Off, the syncs read Airtable again and rewrite the site's copies."; while on, a muted line "On since %s." (closed by the plan). (A25)
- **Options**, all autoload off, all under the swept prefix `wpcpm_people_` unless said: `wpcpm_people_freeze` (4.5); `wpcpm_people_switch_steps` (4.7); `wpcpm_people_tools_since` (the time release 2's privacy tools first ran on this site, written once; closed by the plan, for guard condition 12); `wpcpm_people_import_last` (4.20); `wpcpm_certificate_codes` (track key => sealed code, design 11.2; its own name is handed to the uninstaller by B25a).
- **Transient** `wpcpm_program_figures_feed` (4.19).
- **The uninstaller** (A's file, `b/uninstall.php` A's suite) gains, each at the merge that brings its writer: the prefix `wpcpm_mrec_` (M2), `wpcpm_certificate_codes` and the user meta `wpcpm_student_pending_frozen` (M4, from B25a's and A44a's reports), the user meta `wpcpm_people_kept` (A30a, its own), the transient (M7), the post type `wpcpm_grad_snapshot` (M8). `b/submit-guard.php` gains the card handlers' actions in A47, A49b, A50a and B12a to B12c.
- **Post type** `wpcpm_grad_snapshot` (design 12.4), private as R1 4.1's three, written at `private`, added to `WPCPM_Privacy_Guard::private_post_types()` at M8. (B15)
- **Capability** `wpcpm_snapshots` (`WPCPM_Roles::CAP_SNAPSHOTS`, design 12.4): given to no role; the controller grants it to the one account the snapshot script signs in as. (B15)
- **User meta** `wpcpm_people_kept` (design 8.9): the time `off()` stamped the account. (A30a) `wpcpm_student_pending_frozen` (closed by the plan): the time a student sent Feedback form 3 during the freeze; never counted as owed. (A44a)
- **Enrollment meta, the shapes release 2 writes.** The keys are R1 4.1's. Every site writer stores what the fill stores (R1 items 62, 69, 84, 96, 109): `tutor` is `array( 'name', 'email', 'official' => string[] )`; `answers`, `registration` and `alumni` map a column name to its text, non-empty cells only, a linked cell as its names; `feedback` is form key => `array( 'answers' => column => text, 'mentor' => a mentor key or '', 'time' => int )`; `current` is `'1'` or absent. New in release 2:
  - `_wpcpm_enr_access`: the accessibility needs as text. Written by the fill (A54) and by registration (A41a); never by `patch()`; in no view. (design 3.2, I11)
  - `_wpcpm_enr_mailed`: key => `array( 'at' => int, 'by' => 'site'|'before', 'id' => the email id sent or '', 'owed' => bool )`. The keys are the email ids of 4.10, except the welcome, whose key is `enrollment-welcome` whatever the track, so a track changed inside an enrollment never owes a second welcome (closed by the plan; design 10.2). `owed` is true only on a `before` stamp of an enrollment that was Enrolled before the move with no mentor (4.10).
  - `_wpcpm_enr_graduation`: `date` (Y-m-d), `code_date` (Y-m-d, the day the track's rule was met), `track` (the track key the code is of), and `code` (sealed) only for an imported code that differs from its track's (design 11.2).
  - `_wpcpm_enr_graduates_on`: Y-m-d, UTC (design 11.1).
  - A site-made enrollment stores no `students:` and no `reports:` row in `_wpcpm_enr_airtable`, so no fill ever lists it as gone (R1 item 139). Its roster row's `record_id` is its own key (R1 4.8).
- **Actions.** R1's two are unchanged: `wpcpm_enrollment_moved` ( string $key, string $from, string $to, int $actor ) and `wpcpm_enrollment_changed` ( string $key, array $changes, int $actor ). Two more, closed by the plan, because design 9.6 and 10.1 need a listener at the moment a record is made:
  - `wpcpm_enrollment_made` ( string $key, string $state, int $actor, string $source ), fired by `WPCPM_Enrollments::insert()` once, after the person's lock is let go. `$source` is one of `registration`, `import`, `switch`, `administrator`.
  - `wpcpm_mentor_rec_changed` ( string $key, array $changes, int $actor ), fired by the writers of 4.3 once per write that changed a field, `$changes` in the shape of `wpcpm_enrollment_changed`; a record just made carries `'made' => array( 'from' => false, 'to' => true )`.
  - The fill fires none of the four (R1 4.1). **Every listener returns at once unless `WPCPM_People::on_site()`**: `WPCPM_People_Views` (A33b), `WPCPM_People_Accounts` (A43a), `WPCPM_Enrollment_Emails` (A45a), `WPCPM_Mentor_Assigned` (B23), `WPCPM_Certificate_Codes::on_changed()` (B25b). A listener never caches what it read of an enrollment across its action (R1 item 60).
- **Filter** `wpcpm_graduates` (design 12.2; 4.19).
- **Locks** (`WPCPM_Lock`, not re-entrant): the person's lock and the fill's lock are R1's. New: `wpcpm_mrec_<mentor key>` (`WPCPM_Mentor_Records::LOCK_PREFIX`, 30 seconds; R1 item 20), prefix added to `uninstall.php`'s sweep list at M2; `wpcpm_people_switch` (900 seconds, extended at each step).
- **Crons.** `wpcpm_enrollments_daily` (`WPCPM_Student_Graduation::CRON_DAILY`, design 11.1): daily, first at the next 00:15 UTC, scheduled on activation and by `init` when missing, cleared on deactivation. It runs, in site mode only and in this order: the graduations whose day has come (4.12), then the retention pass (4.18). `wpcpm_people_views_catchup` (single event, closed by the plan; 4.9). No other cron is added; the two syncs' schedules stay in both states (design 8.7).
- **Routes.** New: `GET wpcpm/v1/program-figures`, `GET wpcpm/v1/graduates`, `POST wpcpm/v1/snapshots` (4.19). Changed: `wpcpm/v1/report/<record>` draws the enrollment its key names in site mode (design 9.1; A35b).
- **Commands** (`WPCPM_CLI`, all wrappers in A's file):
  - `wp wpcredits people_freeze <on|off> [--until="<date time UTC>"]` (A27)
  - `wp wpcredits people_owed [--write]` (A26b)
  - `wp wpcredits people_switch [--dry-run] [--abandon] [--yes] [--stop-after=<step>]` (A31a, A31b). `--stop-after` is closed by the plan for the rehearsal's "stopped at each step and resumed" (design 14.4) and is refused unless `WPCPM_Institutions_Move::rehearsal()`.
  - `wp wpcredits people_kept [--clear] [--yes]` (A30a)
  - `wp wpcredits people_changes --since=<time>` (A30b)
  - `wp wpcredits people_views --rebuild [--yes]` (A33a; R1 left it to release 2)
  - `wp wpcredits certificate_code <track key>`, the code read from standard input (B25a)
  - `wp wpcredits people_import` gains `[--skip-comments] [--comments-only]` (B26) and `--archive=- [--held]` (B28); `wp wpcredits setting set people_on_site <0|1>` goes through `WPCPM_People_Switch::change()` (A25).
- **New classes**, each in the file its name gives under `includes/modules/`. Stream A: `WPCPM_People_Freeze`, `WPCPM_People_Guard`, `WPCPM_People_Switch`, `WPCPM_Enrollment_Emails`, `WPCPM_Students_View`, `WPCPM_Enrollment_Card`. Stream B: `WPCPM_People_Owed`, `WPCPM_People_Changes`, `WPCPM_People_Accounts`, `WPCPM_People_Privacy`, `WPCPM_Program_Figures_Feed`, `WPCPM_Graduates`, `WPCPM_Grad_Snapshots`, `WPCPM_Certificate_Codes`, `WPCPM_Mentors_View`, `WPCPM_Mentor_Card`, and `includes/mail/templates/enrollments.php`. The design names six of them; the other names are closed by the plan. An internal constant of a new class is `private const` (R1 item 12).

### 4.2 The stores made ready for the site's writers (A56)

In `WPCPM_Enrollments` (R1 4.4, items 13 to 17, 33 to 37, 42, 46, 47, 48, 51, 59, 165):

```php
public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ); // int | WP_Error
public static function assign_account( $post_id, $user_id, $actor, $ground );             // true | WP_Error
public static function stamp_mailed( $post_id, $key, array $stamp );                      // true | false (already stamped) | WP_Error
public static function unstamp_mailed( $post_id, array $keys );                           // int: how many it removed
public static function erase( $post_id, $actor );                                         // array of the fields blanked | WP_Error
```

- `insert()` keeps R1's rules and gains three things. It writes `access` when given (it left it out in release 1). It writes one history row, `enrollment_changed` with data `array( 'made' => $source )` on `$ground`, under the lock; when the log refuses the row the post is left with no key, to be taken up by its title, and the answer is `wpcpm_enr_write` (R1 item 47). It fires `wpcpm_enrollment_made` once the lock is let go. The two new arguments default so that release 1's callers and suites are unchanged, a pin of A56.
- `patch()` gains one refusal: `track` or `status` changed at any state but `registered` and `enrolled` is `wpcpm_enr_track_state` "The track can be changed only while the enrollment is waiting for a decision or enrolled." (design 3.3; sentence closed by the plan). `access` stays unpatchable.
- `assign_account()` is the one writer that changes an enrollment's author outside the fill (design 9.6; R1 item 42): it takes the address's lock and then the account's, neither waiting (`wpcpm_person_locked`); refuses `wpcpm_enr_current` when the enrollment is current and the account already holds a current one; writes one `enrollment_changed` row with data `array( 'account' => true )`; fires `wpcpm_enrollment_changed` with `user_id`.
- `stamp_mailed()` writes one key of `_wpcpm_enr_mailed` under the person's lock, only when that key is absent, or when the stored stamp is `before` with `owed` true and the new one is `site`. It writes no history row and fires no action: the stamp is the sender's bookkeeping, as the fill's stamp is, and the mail log is its record (closed by the plan). `unstamp_mailed()` removes the keys given, under the lock, the same way (4.10, Reopen).
- `erase()` is the eraser's writer (design 13.2): name becomes "Erased"; `email`, `username`, `reason`, `access` and `help_desk` become `''`; `answers`, `files`, `registration`, `alumni` and `feedback` become `array()`; the sealed `code` leaves `graduation`. It keeps the key, the track, the status, the state, the institution, the mentor, the tutor, the dates, the hours and `mailed`. One history row, data `array( 'erased' => true )`; one `wpcpm_enrollment_changed`. It does not delete a stored file: B8a does, before it calls this.
- `fill()` checks, under the locks its caller holds, that they are still the post's person's, and answers `wpcpm_person_locked` when the author or the address changed meanwhile (R1 item 165). `WPCPM_People_Fill::apply()` takes the mentor's lock around each `WPCPM_Mentor_Records::fill()` through `WPCPM_Lock` by the name `'wpcpm_mrec_' . $key` directly, since B29's `with_lock()` is not merged when A56 is built; B29's `LOCK_PREFIX` equals that string and B29's suite pins it (4.3).
- The mentor's history sentence (R1 item 52, built in `WPCPM_Enrollments`, which names the mentors when the row is written today) keeps the two mentor keys in the row's data and resolves the names when the row is drawn (4.4; R1 item 60). A row written before this change keeps its names; B8a's eraser blanks a mentor's name in such a row.

In `WPCPM_People` (R1 4.7, items 65, 67, 68, 112, 114, 169):

```php
public static function has_card( $user, $source = '' ): bool;      // section 9, item 1
public static function access_of( $key, $viewer = null ): string;  // the accessibility needs, fenced
public static function may_turn_on( array $options = array() );    // true | WP_Error (4.6)
```

- `user_for_key()` from the record answers an enrollment's author and nothing else: a mentor key answers null (R1 item 169). From the copies it is unchanged.
- `has_card()`: from the copies, `WPCPM_Students_Dashboard::is_student()`; from the record, an existing account that is the author of a live enrollment at any state but `registered` and `spam`. `is_student()` and `is_mentor()` stay as R1 built them.
- `access_of()`: `''` unless the viewer (the current account when null) is the enrollment's own account, the account of its mentor's active record, or holds `WPCPM_Roles::CAP_MANAGE`; never a school's member. From the copies it answers `''` (section 5, question 1).

### 4.3 `WPCPM_Mentor_Records`, the writers (B29)

R1 4.5 and items 13, 14, 20, 107, 109, 122 stand. New, in the same class (`LOCK_PREFIX` is the string A56's fill already locks by, pinned in `b/mentor-records.php`):

```php
const LOCK_PREFIX = 'wpcpm_mrec_';
public static function with_lock( $key, callable $work );                            // what $work returns | WP_Error wpcpm_mrec_locked
public static function insert( array $fields, $actor = 0, $ground = 'system', $source = '' ); // int | WP_Error
public static function patch( $post_id, array $changes, $actor, $ground );            // array field => ( from, to ) | WP_Error
public static function set_state( $key, $state, array $args = array() );              // true | WP_Error; $args: actor, ground, note
public static function erase( $post_id, $actor );                                     // array | WP_Error
```

`insert()` refuses a second record for one account (`wpcpm_mrec_twice`) and a key already held (`wpcpm_mrec_exists`, new). `patch()` refuses `key`, `state`, `airtable` and `source` (`wpcpm_mrec_field`). Each takes the mentor's lock itself, writes one `mentor_rec_changed` history row under it (4.4), and fires `wpcpm_mentor_rec_changed` after it. `wpcpm_mrec_locked` reads "Somebody else is changing this mentor's record. Try again in a minute." `set_state()` to the state the record holds answers true and writes nothing. `erase()` blanks the name to "Erased", the address, the profile, the answers and the help desk link, and keeps the key, the state, the country and `since`. Country, languages and expertise are stored as names, as the fill stores them (R1 items 86, 122).

### 4.4 History rows (design 3.7; R1 4.1 and items 47, 48, 49, 52, 59, 60)

- A row about an enrollment or a mentor record goes through `WPCPM_Institution_Audit::record_enrollment()` or `::record_mentor_rec()` (R1 5.1), never through `record()`.
- **The kinds R1 declared and left unused are given their one meaning** (closed by the plan). `enrollment_imported`: one row for each enrollment `people_import` brought notes or comments to, in the manner of the institutions import's `talks_imported` (B26). `people_frozen`: the freeze began or ended. `people_moved`: the setting changed, either way, and an abandon. The last two are about no one record, so they are written through `record_program()`, which already exists for rows the program is the subject of; A27 pins that it takes the two kinds.
- A site-made enrollment's first row is `enrollment_changed` with `made` (4.2), as `remove()` writes `enrollment_changed` with `removed`.
- The mentor's sentence in a history message names the mentor by key in the row's data and resolves the name when the row is drawn, so no row written from release 2 holds a mentor's name (R1 item 60). A56 changes release 1's builder to do so; B8a's eraser blanks the names in a row written before (R1 item 49). The sentences are R1 item 52's.

### 4.5 `WPCPM_People_Freeze` (A27; design 8.2, decision 32)

```php
final class WPCPM_People_Freeze {
	const OPT      = 'wpcpm_people_freeze';
	const MOVE_MAX = 1800; // an until time moves once, by at most 30 minutes
	public static function holds(): bool;                       // the option is there; the until time is never compared with now
	public static function state(): array;                      // array() when not frozen; else since, until, by, moved
	public static function on( $until, $actor = 0 );            // true | WP_Error
	public static function off( $actor = 0, $why = 'command' ); // true | WP_Error; $why: command | switch | abandon
	public static function refusal( $user = null ): WP_Error;   // wpcpm_people_frozen, with sentence()
	public static function sentence( $user = null ): string;    // what a refused save shows
	public static function card_line( $user = null ): string;   // the Student Report Card's line, '' when not frozen
	public static function sync_line(): string;                 // the Sync tabs' line, '' when not frozen
	public static function until_text( $user = null ): string;
	public static function command( array $args, array $assoc_args ): void;
}
```

- `on()` refuses, in this order: `wpcpm_freeze_on_site` "The site keeps the record now, so there is nothing to freeze." (closed by the plan); `wpcpm_freeze_until` for a time that is missing, unreadable or past, "Give the time the freeze is planned to end, in UTC: --until=\"2026-12-28 02:00\"." (closed by the plan); `wpcpm_freeze_sync_running`, the design's "The record was not frozen: the %s sync is running. Wait until it finishes (its last run took %s, on its Sync tab), then run the command again."; and, while frozen, `wpcpm_freeze_moved` for a second move or one of more than `MOVE_MAX`, "The freeze's time was moved once already, or this moves it by more than 30 minutes. Abandon the sitting: wp wpcredits people_switch --abandon." (closed by the plan). While frozen, a first move within `MOVE_MAX` rewrites `until` and counts `moved`. "Running" is `WPCPM_Students_Sync::is_running()` or `WPCPM_Mentors_Sync::is_running()`, a record phase included.
- `off()` when nothing is frozen answers true and writes nothing.
- One history row at each start and each end: `people_frozen`, data `array( 'state' => 'on'|'off', 'until' => int, 'why' => string )`.
- `sentence()`: "The program's records are being moved to this site. Saving is paused until %s. What you typed is kept, so you can save it then." `card_line()`: "The program's records are being moved to this site. You can read everything; saving comes back by %s." `sync_line()`: "The record is frozen for the move since %s, so this sync does not run."
- `until_text()` writes the time as design 8.2 does: with no zone of the account's own (`WPCPM_Mentor_Availability::has_timezone()`), "Monday 28 December, 02:00 UTC"; with one, the account's time first, the zone named by `::zone_label()`, then the UTC time. No script shows a time on the reader's clock.
- **What a writer does** (A28a, A28b, A40b, A41a, A42a, A42b, A44a): its first act after the nonce and the capability is `if ( WPCPM_People_Freeze::holds() )`, then it keeps what was typed by the form's own keeping and answers `refusal()`. Guarded by `class_exists()` in the files 33 suites load alone.

### 4.6 The guard (A26a) and what is owed (A26b; design 8.3)

```php
final class WPCPM_People_Guard {
	const CONDITIONS = array( 'institutions', 'frozen', 'sync', 'changed', 'blocking', 'owed', 'history', 'confirmed', 'tracks', 'emails', 'codes', 'privacy' );
	public static function facts( array $options = array() ): array; // reads the site and nothing else; $options: yes (bool), compared (step 1's answer)
	public static function judge( array $facts );                    // true | WP_Error: the first condition that refuses; pure
	public static function all( array $facts ): array;               // condition => true | WP_Error, for --dry-run
	public static function owed(): array;                            // registrations, mentor_rows, graduations, batches
	public static function airtable_steps(): array;                  // the lines of design 8.6 the command prints before --yes
}
```

`WPCPM_People::may_turn_on( $options )` is `judge( facts( $options ) )`: the design's name is the door, and the conditions sit in a class of their own so that `judge()` is pure, as `WPCPM_People_Fill::plan()` is (closed by the plan). Each error's code is `wpcpm_guard_<condition>`; each sentence is design 8.3's for that number, word for word. What each reads, with what release 1's reviews tightened:

1. `institutions`: `institutions_on_site` is on.
2. `frozen`: `WPCPM_People_Freeze::holds()`.
3. `sync`: neither sync `is_running()`.
4. `changed`: two complete fills of both groups by the command (`WPCPM_People_Fill::runs()`, `groups` both, `complete`, not `skipped`) started after the freeze began, the newer one with `written` 0; and step 1's comparing fill (4.8) was complete and found no hash moved. A dry run has no comparing fill and says so in its line. The design's check of "Student report last edited" is carried by the comparing fill: that field is in the hash (section 5, item 9).
5. `blocking`: the stored report (`WPCPM_People_Parity::read()`) was built by the newer of those two fills (its `fill` row's `started` equal) and `blocking()` is empty (R1 items 134, 169). Two more refuse here, each with a sentence closed by the plan: a record the report lists as `gone` whose state is current (R1 item 166), "... %d students who are current on the site are gone from Airtable. Find them on the Watch card under Good to know, put each row back in Airtable or remove the record with wp wpcredits people_fill --remove, then run the command again."; and an account whose copy is at a current status and which has no enrollment in the record (the report's `no_enrollment` rows, R1 items 101, 135; this refusal follows from the answer to section 9's item 1 and is built to its recommendation), "... %d students have a Student Report Card today and no enrollment on the site, so they would lose it. Find them on the Watch card, then run wp wpcredits people_fill and this command again." (section 9, item 1).
6. `owed`: `owed()` is all zeros. It counts registrations at `WPCPM_Student_Registration::STATE_WAITING` or `STATE_FAILED` queued before the freeze began, the accounts that hold `WPCPM_Mentor_Provision::USER_ROW_PENDING`, `WPCPM_Student_Graduation::owing()`, and the import batches at `WPCPM_Institution_Import::STATE_CREATING` or `STATE_BLOCKED`. A registration not yet confirmed (4.14, only if A41b is built) and a Feedback form 3 kept during the freeze are not owed.
7. `history`: `WPCPM_People_Move::last_run()['finished']` is later than the newer fill's `started`, and `WPCPM_People_Files::progress()` shows every listed file stored. `WPCPM_People_Move` is release 1's class and `last_run()` is B26's, so the guard asks `is_callable( array( 'WPCPM_People_Move', 'last_run' ) )` first: until it is callable, the condition refuses with its sentence. A26a's suite pins both answers.
8. `confirmed`: `$options['yes']`.
9. `tracks`: no live track was published after the newer fill started.
10. `emails`: `WPCPM_Mail_Templates::state()` says `STATE_EDITED` or `STATE_CHANGED` (edited, its shipped text changed since) for the five fixed ids of 4.10 and for the welcome of every track that holds a current enrollment. The sentence names the first missing by its catalog label.
11. `codes`: `WPCPM_Certificate_Codes::missing()` is empty.
12. `privacy`: `WPCPM_People_Privacy` is loaded and registered, and the page `wp_page_for_privacy_policy` was modified after `wpcpm_people_tools_since`.

`WPCPM_People_Owed` (stream B, A26b): `lines(): array` (what `owed()` counts, each with what to do while not frozen, design 8.3's words; whether either sync is running; when each is next due, `wp_next_scheduled()` of `wpcpm_students_daily` and `wpcpm_mentors_daily`, in UTC), `write( $airtable = null ): array` (`--write`: every waiting or failed registration through `WPCPM_Student_Registration_Process::process()`, refused while frozen and in site mode), `command()`.

### 4.7 `WPCPM_People_Switch` (A25, A30a, A31a, A31b, A32a, A32b; design 8.1, 8.4, 8.9)

```php
final class WPCPM_People_Switch {
	const OPT_STEPS = 'wpcpm_people_switch_steps';
	const LOCK      = 'wpcpm_people_switch';
	const STEPS     = array( 1 => 'compare', 2 => 'arrivals', 3 => 'stamps', 4 => 'views', 5 => 'accounts', 6 => 'retire', 7 => 'setting', 8 => 'open' );
	public static function change( $to, callable $store, $dry = false ): array; // the box's and `setting set`'s one way
	public static function run( array $options = array() );     // array | WP_Error; $options: dry, yes, actor, client, stop_after
	public static function abandon( array $options = array() ); // array | WP_Error
	public static function off( $actor = 0 );                   // array( 'kept' => int, 'registrations' => int ) | WP_Error
	public static function steps(): array;                      // step => array( 'at' => int, 'by' => int, 'facts' => array ), and 'kept' (step 6's earlier values)
	public static function switched_at(): int;                  // step 7's time, 0 while off
	public static function kept(): array;                       // the account IDs stamped wpcpm_people_kept
	public static function clear_kept(): array;                 // the IDs it cleared
	public static function command( array $args, array $assoc_args, $client = null ): void;
	public static function kept_command( array $args, array $assoc_args ): void;
}
```

- `change()` has the shape of `WPCPM_Institutions_Switch::change()` and its answer's keys (`refusal`, `stored`, `warning`). To on: always refused, `wpcpm_people_switch_command` "Turn the students' and mentors' record on with wp wpcredits people_switch: it runs in steps that must be able to resume."; `$store( false )` is called, so the screen saves the rest of its tab. To off: `off()`, then `$store( true )`. The settings screen calls it from a twin of `record_switch()`, and a save whose drawn value (`WPCPM_Settings::FIELD_DRAWN`) was off while the stored value is on leaves it on with "The students' and mentors' record was turned on after this page was drawn, so it was left on. To turn it off, open the tab again." (A31b).
- `run()` takes the lock (`wpcpm_people_switch_running` "The switch is running in another process. Wait until it ends, then run the command again."; closed by the plan), resumes at the first step not stamped, and stamps each step as it ends. Answer: `steps` (step => `done`, `stamped before` or `refused`), `refusal` (a `WP_Error` or null), `lines`. A dry run stamps nothing, runs no fill, and prints `WPCPM_People_Guard::all()`. With every step stamped: `wpcpm_people_switch_on` "The site already keeps the students' and mentors' record, since %s." (closed by the plan).
  1. `compare`: `WPCPM_People_Fill::run( $client, array( 'compare' => true ) )`, then `WPCPM_People::may_turn_on()`. A refusal stamps nothing.
  2. `arrivals`: each registration that arrived during the freeze (and, only if A41b is built, is confirmed), through `WPCPM_Student_Registration_Process::to_enrollment()` with `notify` false (4.14); each account in `WPCPM_Student_Graduation::kept_sends()`, through `::settle_kept()` (4.12). Its `facts` list the registrations and the enrollment each made.
  3. `stamps`: `WPCPM_Enrollment_Emails::stamp_before()` (4.10).
  4. `views`: `WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH )` (4.9).
  5. `accounts`: `WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH )` (4.9).
  6. `retire`: keeps the stored `checker_skip_airtable` and the next time of `WPCPM_Duplicates_Scan::CRON_SCAN` under `kept` first, then sets the first on and clears the second.
  7. `setting`: writes `people_on_site` and one `people_moved` row, data `array( 'to' => 'site' )`.
  8. `open`: `WPCPM_Enrollment_Emails::registered()` for each enrollment of step 2, then `WPCPM_People_Freeze::off( $actor, 'switch' )`.
- `abandon()`: refused once step 7 is stamped, `wpcpm_people_abandon_late`, the design's "The site keeps the record now. To go back, untick the setting: see the way back." Else it undoes 6 to 2 in reverse: restores the two kept values; removes each enrollment step 2 made (`WPCPM_Enrollments::remove()`: the status `wpcpm_removed`, nothing deleted) and puts its registration back to waiting (`WPCPM_Student_Registration::back_to_waiting()`, 4.14; release 1's `requeue()` acts on Spam only); lifts the freeze (`why` `abandon`); then hands each kept Feedback form 3 send back (`WPCPM_Student_Graduation::release_kept()`), which writes Airtable as today and so comes after the lift. Step 3's stamps stay. It writes one `people_moved` row, data `array( 'abandoned' => true )`, and empties the steps.
- `off()` (no guard): stamps `wpcpm_people_kept` on every account that is the author of a record with a site key, or of a record with a history row of kind `enrollment_moved`, `enrollment_changed` or `mentor_rec_changed` written since `switched_at()`; puts every registration that made an enrollment in site mode back to waiting (`back_to_waiting()`); restores step 6's two kept values; then writes the setting off and one `people_moved` row, data `array( 'to' => 'airtable' )`. Called while the setting is off it answers zeros and writes nothing. The record stays, unread.
- `clear_kept()` removes every stamp and answers the account IDs; the command prints each ID and nothing else of the account.
- Both revokes skip a stamped account and name it in their report: "kept: changed on the site after the move" (design 8.9; A30a).

### 4.8 The syncs and the commands in the two states (A28a, A29a; design 8.2, 8.7)

| Entry | Frozen | Site mode |
|---|---|---|
| `WPCPM_Students_Sync::start()`, `WPCPM_Mentors_Sync::start()` | `WP_Error` `wpcpm_people_frozen`, before anything is read or written | `WP_Error` `wpcpm_sync_site_mode`, the same |
| `::run_tick()`, `::cron_auto()`, `::cron_daily()` | Return at once | Return at once; the schedules stay |
| `WPCPM_Sync_Module::handle_sync()`, `::handle_tick()` and the Sync tabs | No "Sync now"; the tab says `sync_line()`; a hand-made post lands on the same sentence | No "Sync now"; "The site keeps the students' and mentors' record since %s, so this sync reads nothing." |
| `wp wpcredits sync_mentors` | Prints `sync_line()`, exits with an error | "The site keeps the students' and mentors' record since %s. Nothing was read.", exits with an error |
| `wp wpcredits people_fill` | Runs: the one reader of the sitting | Refuses, `wpcpm_fill_site_mode`, the sentence above (R1 4.9) |
| `wp wpcredits people_import`, a run that writes | Runs | Refuses, `wpcpm_people_on_site` (R1 4.12) "The site keeps the students' and mentors' record now, so the import writes nothing. To read the record comments once more, use --comments-only." (closed by the plan); `--comments-only` runs (design 8.5, step 7b) |
| A sync's `record` phase | Not reached | Not in `phases()` |

Site mode is tested first, then the freeze, then a run in progress. `WPCPM_People_Fill::run()` gains the option `compare` (A31a): it reads and plans as a fill does, by a fill's rules for an incomplete read, and writes nothing: no record, no list view, no run row, no report. Its answer: `complete` (bool), `changed` (the units whose planned hash differs from the stored one, R1 item 117), `new`, `gone`, `keys` (the first 50 keys that moved), `seconds`.

### 4.9 `WPCPM_People_Views` (A33a, A33b; design 4, 5, I8; R1 4.8 and items 61, 70 to 77, 85 to 90)

```php
public static function init(): void;                                 // hooks the four actions of 4.1
public static function rebuild_all( $token = '' );                   // array counts | WP_Error wpcpm_people_views_off
public static function write_stamps( $token = '' );                  // array( 'accounts' => int, 'changed' => int ) | WP_Error
public static function rebuild_person( $key, array $before = array() ); // true | WP_Error
public static function update_list_row( $key ): bool;
public static function command( array $args, array $assoc_args ): void; // wp wpcredits people_views --rebuild
```

- `rebuild_all()` writes, in this order (R1 item 90): the list view; every roster option; the directory and the sponsorship index; every mentor's list, for every mentor record and for every account that holds `wpcpm_mentees` today, so a stale list is deleted; then every account's keys. Its answer counts each and gives `seconds`. Outside the switch it runs only in site mode. It runs with the writers frozen or by an Administrator's command, since its scan is per process (R1 item 88).
- `write_stamps()` sets each student account's `wpcpm_student_record_id` to the key `account_keys_for()` chose (design 8.4, step 5; R1 item 87) and counts how many changed; for an imported enrollment the key is the same Students Reports ID.
- `rebuild_person()` is what each listener calls: under the person's lock it rewrites that enrollment's row of the list view (`update_list_row()`, never the whole build, R1 item 64), the roster option of its school and of the school it left (`$before`), the list of its mentor and of the mentor it left, and the account's keys; for a mentor record, the mentor's list and keys, the directory and the sponsorship index. It also keeps true the two keys R1 4.8 does not list (R1 item 77): `WPCPM_Students_Sync::META_PENDING` (written on a move to `pending`, deleted on a move away) here, and `WPCPM_Student_Activity::META_EDITED` in A34's save. When the person's lock is held it tries again at `shutdown`, and failing that schedules `wpcpm_people_views_catchup` for one minute later with the key (closed by the plan).
- **Nothing refreshes the profile cache after the switch** (R1 item 74; closed by the plan, 8.3). The students sync fills it today (`WPCPM_WPorg_Profile::get()` in its run, 12 hours each) and stops in site mode; the Mentor Status Checker's chat message refreshes it only for the mentors it checks. `rebuild_all()` and `rebuild_person()` read the cache once per mentor and make no network call. A card with no cached profile keeps the facts the account's stored card holds, so a mentor's picture and chat name stay as they were at the switch; a student whose account holds no stored card (one first enrolled after the switch) sees the mentor's card with no picture and no chat name, unless the checker's message refreshed that mentor. A refresh pass is a later release's.
- The rules R1 confirmed stand in site mode: a mentor's list and `wpcpm_student_active` follow the mentors sync's two status lists (R1 items 70, 89); an inactive mentor holds no list (R1 item 85); `wpcpm_student_institution` is deleted, never written empty (R1 item 72).

### 4.10 Emails (B3, B4, A45a, A45b, A46; design 10; R1 5.9, 5.15)

**The catalog** (B3): `WPCPM_Mail_Catalog::MODULE_ENROLLMENTS = 'enrollments'`, shown as "Enrollments"; `WPCPM_Mail_Templates::AREAS` gains its file. Five fixed ids and one per track: `enrollment-welcome-<track key>`, one for each live track, made from `WPCPM_Tracks::live()` with `WPCPM_Program::labels()` for its name; `enrollment-not-moving-forward`; `enrollment-dropped-out`; `enrollment-withdrawn`; `enrollment-certificate`; `enrollment-registered`. One more id in the area `student-registrations`: `student-registration-confirm` (4.14).

**The texts** (B4), with these placeholders and no other, so A hands over nothing:

| Id | Placeholders (optional ones marked) |
|---|---|
| each welcome | `{first_name}`, `{track_name}`, `{course_link}`, `{report_card_link}`, `{mentor_name}` (optional), `{mentor_email}` (optional), `{private_links}` (optional, empty as shipped) |
| the three leaving notices | `{first_name}`, `{track_name}`, `{institution_name}` (optional) |
| `enrollment-certificate` | `{first_name}`, `{track_name}`, `{graduation_date}`, `{report_card_link}`, `{mentor_name}` (optional) |
| `enrollment-registered` | `{student_name}`, `{institution_name}` (optional), `{track_name}` (optional), `{queue_link}` |
| `student-registration-confirm` | `{site_name}`, `{confirm_link}`, `{expires}` |

Every welcome ships the same words. No text carries a reason, a note or an answer.

**The sender** (A45a, A45b, A46):

```php
final class WPCPM_Enrollment_Emails {
	const WELCOME = 'enrollment-welcome';
	const NOT_MOVING_FORWARD = 'enrollment-not-moving-forward'; const DROPPED_OUT = 'enrollment-dropped-out';
	const WITHDRAWN = 'enrollment-withdrawn'; const CERTIFICATE = 'enrollment-certificate'; const REGISTERED = 'enrollment-registered';
	const WITHDRAWAL_REASON = 'Withdrew';
	public static function init(): void;                      // hooks wpcpm_enrollment_made, _moved, _changed
	public static function welcome_id( $track_key ): string;
	public static function welcome( $key, $forced = false );  // true (sent) | false (not owed) | WP_Error (the mailer refused)
	public static function leaving( $key );
	public static function certificate( $key );
	public static function registered( $key );
	public static function recipients( $id, array $enrollment ): array; // array( 'to' => string[], 'cc' => string[] )
	public static function stamp_before(): array;             // step 3: counts by key
	public static function doubtful(): array;                 // the keys of the enrollments whose welcome stamp is owed
	public static function welcome_state( array $enrollment ): string; // sent | before | not_sent, for the card
}
```

- **One rule for every send** (design 10.2): under the person's lock, read `mailed`; with the key present, send nothing and answer false; else hand the email to `WPCPM_Mail_Templates::mail()`, and only when the mailer accepted it call `stamp_mailed()` with `by` `site`. A refused email is not stamped.
- **The welcome** is owed the first time an enrollment made or enrolled after the move is `enrolled` with a mentor: on a move to `enrolled`, on `wpcpm_enrollment_made` at `enrolled`, and on a change of `mentor` from none while `enrolled`. `welcome( $key, true )` sends whatever the mentor (the Enroll panel's box and the card's button) and replaces an `owed` stamp.
- **The leaving notices**: on a move to `not_moving_forward`, `enrollment-not-moving-forward`; on a move to `dropped_out`, `enrollment-withdrawn` when the reason is `WITHDRAWAL_REASON`, else `enrollment-dropped-out`. The reasons a person picks are the two choices of the Students table's "Dropped out reason" in `bin/fixtures/students-table-fields.json` ("Withdrew", "No participation"), read from the fixture's list by a constant the suite pins against it. A Reopen removes the three leaving stamps (`unstamp_mailed()`), whatever their `by`, so an enrollment that leaves again after the move is told again (closed by the plan).
- **The certificate**: on a move to `graduated`.
- **The registration notice**: on `wpcpm_enrollment_made` at `registered` from the source `registration`; never from `switch`, whose notices step 8 sends.
- **Recipients** (A45a builds `recipients()` for the welcome; A46 for the rest). Welcome: the student. The leaving notices: the student, with the school's contacts and the tutor in copy, as design 10.1 and three approved sentences say; the mentor, whom today's automations copy (R1 5.15), is not copied (8.3). Certificate: the student, the mentor in copy. Registered: `WPCPM_Institution_Areas::administrator_for()` of the school's country, else every account of `WPCPM_Institutions::managers()`.
- **`stamp_before()`** (design 10.2, C6), for every live enrollment whose key is absent: at `enrolled`, `paused` or `pending`, the welcome as `before`, with `owed` true when it is `enrolled` and has no mentor; at a closed state, the welcome and the three leaving ids as `before`; at `graduated` also the certificate; at `registered`, `enrollment-registered` as `before`, except the enrollments step 2 made. It writes no history row.
- **The doubtful ones are a list, not a send**: the Watch card lists `doubtful()` under Good to know with the design's sentence, and `welcome_state()` reads an `owed` stamp as `not_sent`, so the card offers "Send the welcome email" for it and never sends by itself.
- "Asserted by `WPCPM_Mail_Capture`" is read as a suite's `wp_mail()` stand-in recording no call (R1 5.9).

### 4.11 `WPCPM_People_Accounts` (stream B, A43a, A43b; design 9.6)

```php
final class WPCPM_People_Accounts {
	public static function init(): void; // hooks wpcpm_enrollment_made, _moved and wpcpm_mentor_rec_changed
	public static function follow( $key );      // array( 'account' => int, 'made' => bool, 'adopted' => bool, 'role' => 'given'|'taken'|'kept'|'' ) | WP_Error
	public static function follow_mentor( $key ); // the same, for a mentor record's state
}
```

- An enrollment that is `enrolled` with no account: the account is found by the stamp, then by the address compared exactly in lower case (R1 item 26), and put through `WPCPM_Students_Sync::adoption_block()`. A fenced account is never adopted: `wpcpm_accounts_fenced`, one history row, and the enrollment stays held by its address. With none found one is made by the students sync's rules for a login, given the Student role, and `WPCPM_Mail::queue_invite()` is called while `send_welcome_email` is on. The enrollment gets the account through `assign_account()`.
- An enrollment that closes takes the Student role under `student_on_inactive`, except `graduated`, which keeps it; never while the person holds another current enrollment. A Reopen gives it back. No run revokes in bulk.
- A mentor record made inactive loses the Mentor role as the mentors sync's revoke takes it today; made active again it is given back. The account is kept.
- It never changes an account that holds `WPCPM_Roles::CAP_MANAGE`, and never a password or an address.

### 4.12 Graduation (stream B, A44a, A44b; design 3.3, 11.1, decision 16)

In `WPCPM_Student_Graduation`:

```php
const CRON_DAILY = 'wpcpm_enrollments_daily';
public static function graduate( $key, $day, array $args = array() ); // 'graduated' | 'scheduled' | WP_Error; $args: actor, ground, note
public static function daily( $now = 0 ): array;   // array( 'graduated' => int, 'failed' => string[] keys, 'retained' => array )
public static function kept_sends(): array;        // the account IDs that hold wpcpm_student_pending_frozen
public static function settle_kept( $user_id );    // the enrollment key moved to pending | WP_Error
public static function release_kept( $user_id );   // what form_finished() answers
```

- `graduate()`: `$day` is a UTC date, today or later; a past day is `wpcpm_graduate_past` "Choose today or a later day." (closed by the plan). Today: `patch()` writes `graduation.date`, then `move()` to `graduated`. Later: `patch()` writes `graduates_on` and the state stays. An optional `note` (decision 16: a late graduation is dated the day it is pressed, with a note) is written into the history row of the move, or of the `graduates_on` change; it is sent to nobody. A school's press is today, on the `member` ground, only while `WPCPM_Institution_Students::graduation_offered()`.
- `daily()`: for each enrollment whose `graduates_on` is today or earlier and whose state still allows it, the date is written and the move made on the `system` ground; one that no longer allows it (paused, dropped) is left and listed. Then `WPCPM_People_Privacy::retain()` when that class is loaded. Run twice in a day it changes nothing more.
- `form_finished()` in site mode moves the student's current enrollment to `pending` on the `student` ground (an Administrator's press on `manager`). While frozen it stores Feedback form 3 on the site as today and stamps `wpcpm_student_pending_frozen` instead of writing or owing anything. `retry()` refuses while frozen and does nothing in site mode; `owing()` is empty in site mode; `rows_of()` and `on_track()` read the record in site mode.

### 4.13 Certificates (stream B, B24, B25a, B25b; design 11.2, D10)

- A track's definition takes an optional `certificate`: `array( 'questions' => string[], 'hours' => int|null )`, `questions` defaulting to the columns its questions mark `required`. `WPCPM_Track_Definition::validate()` refuses `hours` on a track with no hours target with "A track with no hours target has no hours condition for its certificate.", in the shape its other refusals have. The three tracks that have a code automation ("Foundations Track", "Intro to Contribution", "Institution track" in `bin/fixtures/people-automations.json`; 100, 50, 100 hours) are live Track Builder tracks with no seed in `includes/tracks/seeds` (which holds `150h`, `50h`, `design`, `dev`). Their `certificate` is written by a one-time step into their stored definitions that publishes nothing, compiles nothing and leaves each track's published time unchanged, so guard condition 9 and D16 hold (B24). The seeds are untouched.

```php
final class WPCPM_Certificate_Codes {
	const OPT = 'wpcpm_certificate_codes';
	public static function init(): void;                            // hooks on_changed() to wpcpm_enrollment_changed
	public static function on_changed( $key, array $changes, $actor ): void; // B25b; returns at once unless on_site()
	public static function set( $track_key, $code );                // true | WP_Error wpcpm_code_track | wpcpm_code_empty | wpcpm_code_seal
	public static function has( $track_key ): bool;
	public static function missing(): array;                        // the keys of live tracks with a certificate and no code typed
	public static function rule_met( array $enrollment ): bool;
	public static function for_enrollment( array $enrollment, $viewer = null ): string;
	public static function compare_imported(): array;               // the rows of the case code_differs
	public static function command( array $args, array $assoc_args ): void;
	public static function delete_all(): void;
}
```

- `set()` seals with `WPCPM_Secret::seal_for_option()`; the command reads the code from standard input and prints no code.
- On a change of `answers` or `hours` that leaves `rule_met()` true while `graduation.code_date` is empty, the day and the track are written, once, and never taken away (B25b). A track with no hours target is never asked for hours.
- `for_enrollment()` answers the code in the clear only when `code_date` is set and the viewer is the enrollment's own account or holds `CAP_MANAGE`: the track's code, or the enrollment's own sealed `code` when it holds one. Otherwise `''`.
- `compare_imported()` lists, as Good to know, each enrollment whose imported code differs from its track's typed code (design 6.3's last row; R1 left `code_differs` to this task); an equal one drops its own copy.

### 4.14 Registration (stream B, A41a, A41b, A41c; design 9.5, 3.3)

The public form is unchanged while the setting is off and no freeze holds: a registration is written to Airtable as today.

**The plan of record is the fallback of 8.2, risk 2, built in A41a**, until the product owner's yes to the confirmation (section 9, item 3). The confirmation below, marked "only on the product owner's yes", is A41b's and A41c's and is built only then. With it, its rules apply while `WPCPM_Student_Registration_Process::confirms()` is true, which is `WPCPM_People::on_site()` or `WPCPM_People_Freeze::holds()`; without it, `confirms()` does not exist and a registration counts once it is stored, as today.

```php
// WPCPM_Student_Registration (A41a)
public static function back_to_waiting( $post_id ); // true | WP_Error: a registration at written (in site mode, or by the switch's step 2) back to STATE_WAITING, its outcome cleared
// WPCPM_Student_Registration_Process (A41a)
public static function to_enrollment( $post_id, array $args = array() ); // an enrollment key | 'already' | 'waiting' | WP_Error; $args: now, notify
// Only on the product owner's yes (A41b, A41c)
// WPCPM_Student_Registration
const STATE_UNCONFIRMED = 'unconfirmed';
const META_CONFIRM      = '_wpcpm_sreg_confirm'; // array( 'hash' => sha256 of the token, 'sent' => int, 'expires' => int )
const CONFIRM_HOURS     = 72;
const UNCONFIRMED_KEEP_DAYS = 7;
public static function confirm_token( $post_id ): string;        // mints 32 random bytes, stores only their hash
public static function confirm( $post_id, $token, $now = 0 );    // true | WP_Error wpcpm_sreg_confirm
// WPCPM_Student_Registration_Process
const MAIL_CONFIRM = 'student-registration-confirm';
public static function confirms(): bool;
```

- **The plan of record (A41a; 8.2, risk 2),** in site mode and during the freeze only. `held_for()` counts a waiting registration for `WPCPM_Student_Registration::WAIT_HOURS` only, so a first registration cannot hold an address for good; the enrollment a registration makes is held by its address and attached to no account until an Administrator enrolls it, when `WPCPM_People_Accounts` finds or makes it (step 1 below; 4.11); and its row on the Students view, with the "New student registered" notice, says that the address was not confirmed. Steps 2 to 4 below stand as written.
- **A registration is confirmed by its address before it counts** (only on the product owner's yes). A sent form stores the registration at `unconfirmed` and sends one email with a signed link, `student-registration-confirm`; the form answers every sender the same way, whatever the address holds: "Check your email: we sent a link to confirm your address. It works for three days." (closed by the plan). The link carries the registration's ID and the token; the stored hash is compared with `hash_equals()`. A link that is unknown, wrong, used or past `CONFIRM_HOURS` gets one sentence: "This link does not work any more. Register again and use the new link within three days."
- **Where the state lives and what ends it** (only on the product owner's yes): on the registration's own post (`META_STATE` and `META_CONFIRM`); the link ends after 72 hours; `WPCPM_Student_Registration::purge()` deletes an unconfirmed registration `UNCONFIRMED_KEEP_DAYS` after its link ended. It never was an enrollment, so nothing of the record is deleted.
- **An unconfirmed registration never holds an address** (only on the product owner's yes): `held_for()` passes over it, and so does every count and the guard's `owed()`. **A confirmed one replaces an unconfirmed one**: confirming settles this registration and leaves any other unconfirmed one of the address to end by itself.
- **`to_enrollment()`** (A41a) is called by `settle()` in site mode on a stored registration (with the confirmation: when it is confirmed, after the move to `waiting`) and works under the address's lock:
  1. in the plan of record, looks up no account: the enrollment is held by the address. With the confirmation built, it finds the account by the address compared exactly in lower case, and puts it through `adoption_block()`; a fenced account is not used, and the enrollment is held by the address;
  2. **the one-current rule applies** (design 3.3): when the account or the address already holds a current enrollment, made from a report row, at another school or anywhere else, no second enrollment is made and none is moved; the registration is filed `already` with its answers and its name kept, for an Administrator to read on Students > Registrations, and `student-registration-already` is sent;
  3. when another registration holds the address, it is `already` as today;
  4. else it mints a key and calls `WPCPM_Enrollments::insert()` at `registered`, source `registration`, with the registration's answers under their column names in `registration` (`_wpcpm_enr_registration`, design 3.2; never in `answers`), the languages as names (R1 item 96), the accessibility needs in `access`, and the school and the track the form asked; the registration becomes `written`, its outcome holding the enrollment's key; `student-registration-received` is sent as today.
- **The Administrator's notice** ("New student registered") is sent when the enrollment is made (with the confirmation, on confirmation and never on the bare submission; 4.10). With `notify` false (the switch's step 2) it is left to step 8.
- **While frozen** `to_enrollment()` answers `waiting` and writes nothing; `settle()` and the hourly retry skip; a registration waits (with the confirmation, it may be confirmed and waits).
- **`back_to_waiting()`** is what `WPCPM_People_Switch::off()` and `::abandon()` call (A30a, A31b); release 1's `requeue()` acts on a Spam registration only and is unchanged.
- **In site mode** `settle()` never asks Airtable; `WPCPM_Student_Airtable_Row` is not called (its two key-test rows go, A41a).
- A41b and A41c are built only on the product owner's yes (section 9, item 3). Without it their 1.5 slots of Thursday 3 December are left free.

### 4.15 The school's import and the single-student form (stream B, A40a, A40b; design 9.3)

- `WPCPM_Institution_Import::check_against_record( array $rows, $institution, array $settings ): array` is the check in site mode; `check_against_base()` stays for the setting off. It asks nothing of Airtable. Both the list and the single-student route go through it, as they go through one check today.
- **What a member is told** (the design is silent; closed by the plan, section 8.3). About their own roster, everything, as today (`EXISTS_HERE`, `NEAR_NAME`). About anyone else, nothing: a row whose address or WordPress.org username is known anywhere else (an enrollment at another school or with none, a username on another person's enrollment, a confirmed registration, a mentor record, an account of any kind) is drawn in the preview exactly as a row nobody knows, with the same verdict, sentence, count and markup, "Ready to create." It carries a private mark, `held`, and its reason for an Administrator, neither of which reaches a member's page.
- **On confirm** a held row makes no enrollment and moves none. The summary gives it one sentence, the same for every reason: "%d student was not enrolled from here. An Administrator has been told and will write to you." / "%d students were not enrolled from here. An Administrator has been told and will write to you." The verdict `BLOCKED` and its preview sentence stay for the setting off.
- **The limits are kept and tightened.** `CHECKS_PER_HOUR` (5) and `ROWS_PER_DAY` (600) stay per school. In site mode each is also claimed per member (`WPCPM_Ceiling::key( 'import-check-member', $user_id )`, and `rows_used_by( $user_id )`), so a member of several schools has one allowance. New, `HELD_PER_DAY = 10` per member: once a member's confirmed lists held more than ten rows in a day, that member's next check is refused with the too-often sentence it has today, and the refusal is counted for Administrators as the other refusals of the module are.
- `WPCPM_Institution_Create::run_rows()` in site mode: each row that may be created gets a minted key written into its batch row before the insert, then `WPCPM_Enrollments::insert()` at `enrolled` on the offered track, with no mentor, the batch's school, source `import`, the actor and the ground the batch holds; a retry finds the row's key with `find_by_key()`, so a row in flight is never made twice. A row whose address gained a current enrollment since the check becomes held. The summary's words that name Airtable become "enrolled on the site". While frozen a batch is not started.

### 4.16 Activation and the Mentor Status Checker (stream B, A42a, A42b; design 3.6, 9.7)

- `WPCPM_Mentor_Activation::activate()` in site mode writes the mentor record through `WPCPM_Mentor_Records::insert()`: a key from `mint_mentor()`, `active`, the application's post ID, `since` now, and, for an application the import made, the Mentors row's ID in `airtable`; and `name`, `email`, `profile`, `country`, `languages`, `expertise` (as names), `hours` and `answers` from the application, by the same map `WPCPM_Mentor_Airtable_Row` uses for the Mentors row today. The account is made as today (`WPCPM_Mentor_Provision`) and holds the key in `wpcpm_mentor_record_id`. No Airtable row is written, and "Write the Airtable row again" is not drawn. While frozen `activate()` and `retry_airtable()` answer the freeze's refusal and the application stays selected.
- The checker in site mode reads `site_rows()` only and promotes through the activation; its cron skips while frozen; `WPCPM_Mentor_Airtable_Row::check_row()` prints the freeze's sentence, or the site-mode sentence of 4.8, and writes nothing.

### 4.17 The screens (A47 to A50b, B1, B2, B11, B12a to B12c; design 9.1 to 9.4)

- `WPCPM_UI::filter( array $args ): string` and `::search( array $args ): string` (B1, B2), built to `docs/specs/2026-11-13-ui-shared-parts-design.md` 2.9 and 3.3, word for word.
- `WPCPM_Administrators_Dashboard::VIEW_STUDENTS = 'students'`, `VIEW_MENTORS = 'mentors'`, `ARG_ENROLLMENT = 'wpcpm_enrollment'`, `ARG_MENTOR = 'wpcpm_mentor'`; the menu gains "Students" and "Mentors" after Talks (A48a).
- **Every string of the two views and the two cards is design 9.4's, word for word.**
- **Read-only until the switch** (decision 22): with the setting off both views and both cards draw their lists, filters, search, tables and folds from the record, asking the reader for the source `record`, with the muted line "Read only until the site keeps the record on 28 December. Until then, change students and mentors in Airtable." No form, decision, note box, button or export is drawn, and every handler answers a hand-made post with that line. The folds drawn are design 9.4's (Feedback, History, Earlier enrollments; on the mentor card, Students and History): the Notes fold of either card is drawn in site mode only.
- `WPCPM_Students_View` (A48a, A48b): `render( array $args ): void`; `rows( array $filter ): array`, from the list view; `handle_csv()` on `admin_post_wpcpm_students_csv`. The CSV's columns, closed by the plan from the design's consequence line: Reference (the key), Student, Track, State, Institution, Mentor, Start date, End date; a cell that starts a formula is guarded.
- `WPCPM_Enrollment_Card` (A47, A49a, A49b, A50a): `render( $key ): void`; `handle_details()` (`wpcpm_enrollment_details`), `handle_move()` (`wpcpm_enrollment_move`), `handle_note()` (`wpcpm_enrollment_note`), `handle_welcome()` (`wpcpm_enrollment_welcome`). Each handler checks, in this order: the nonce keyed to the enrollment, `CAP_MANAGE`, site mode, the freeze. Notes go through `WPCPM_Person_Notes::add()`; the accessibility needs are drawn in no fold of the card.
- `WPCPM_Mentors_View` (B11) and `WPCPM_Mentor_Card` (B12a to B12c): `render()`; `handle_details()` (`wpcpm_mentor_details`), `handle_state()` (`wpcpm_mentor_state`), `handle_note()` (`wpcpm_mentor_note_add`); the same four checks.
- The Overview's queue "Students waiting for a decision" and the row action and new intro of "Students waiting to graduate" are drawn in site mode only (A50b). With the setting off both cards are byte for byte as today.
- **Two answers every card handles** (R1 items 38, 59): an enrollment whose author is no account any more is drawn as held by nobody, with no account action, and is never hidden; and a `wpcpm_enr_write` that carries `moved` true is told to the Administrator as a move that was made and whose history row was not written, never as a refusal.

### 4.18 Privacy and retention (stream B, B7, B8a, B8b; design 13, D17)

```php
final class WPCPM_People_Privacy {
	const ID = 'wpcpm-people'; const ACCESS_DAYS = 90; const SPAM_DAYS = 30;
	public static function init(): void;                   // the two filters, and wpcpm_people_tools_since written once
	public static function register_exporter( array $exporters ): array;
	public static function register_eraser( array $erasers ): array;
	public static function export( $email, $page = 1 ): array; // WordPress's shape: data, done
	public static function erase( $email, $page = 1 ): array;  // items_removed, items_retained, messages, done
	public static function retain( $now = 0 ): array;          // array( 'access_cleared' => int, 'spam_deleted' => int )
}
```

- By address, compared exactly in lower case: every enrollment of the account and every one held by the address, with its feedback, its Administrators' notes, its files, and the mentor record. The exporter also exports, and the eraser reaches, the history rows of each key (R1 item 49): the eraser blanks a reason and a note in a row's message and data, and a mentor's name in a mentor sentence written before A56 changed it (4.2), and keeps the kind, the ground, the actor and the time.
- The eraser deletes the stored files and the notes, then calls `WPCPM_Enrollments::erase()` and `WPCPM_Mentor_Records::erase()`, so the counts and the feed hold. While the setting is off its messages add "Until the site keeps the record, erase this person's rows in Airtable too, or the next fill brings them back." (closed by the plan).
- `retain()`, in site mode only: `access` is cleared on an enrollment 90 days after it closed, the day being its newest move into a closed state, or the switch's day for one closed before it (closed by the plan); an enrollment moved to Spam from `registered` is deleted for good, with its notes and history rows, 30 days after that move, and one imported at Spam, with no move on the site, 30 days after the switch's day (D17; the Privacy Notice says so, section 9 item 2).

### 4.19 The outside readers (stream B, B5, B6, B13, B15; design 12)

- `WPCPM_Program_Figures_Feed`, the shape of `WPCPM_Mentor_Application_Feed`: `ROUTE = '/program-figures'`, `TRANSIENT`, `CEILING = 'program-figures-feed'`, `PER_HOUR = 60`, `CACHE_SECONDS = 900`, `SMALL = 5`, `VERSION = 1`; `init()`, `register_route()`, `rest_figures()`, `build( $now = 0 ): array`. The answer: `v`, `built`, `months` (`YYYY-MM` => `registered`, `enrolled`, `graduated`, `dropped_out`, `not_continuing`, `mentors_activated`), `now` (`by_track`, `by_country`, `by_institution` for confirmed schools, `mentors` => `active`, `inactive`, `students_with_mentor`, `students_without_mentor`), `feedback` (column => answer => count, ratings and choices only). Built from `WPCPM_People`, passing no source. A broken-down count of 1 to 4 is `"<5"`; a figure the copies cannot give before the switch is `null` (closed by the plan).
- `WPCPM_Graduates::FILTER = 'wpcpm_graduates'`: `apply_filters( 'wpcpm_graduates', array() )` answers `array( 'count' => int, 'graduates' => array( array( 'name', 'username', 'team' ) ) )`, the graduated enrollments that hold a username, from the reader. No address.
- `WPCPM_Grad_Snapshots`: `GET /wpcpm/v1/graduates` (username, graduation month, track key) and `POST /wpcpm/v1/snapshots` (one private post per username and month, a second post of the pair replacing the first; the fields of `bin/fixtures/archive-tables-fields.json`'s snapshots list), both allowed only to `CAP_SNAPSHOTS`; `delete_all()`.

### 4.20 The held fields, the import's notes and the imported applications (A54, B26, B27, B28; design 6.1, 7.1, 7.4, I11; R1 5.14)

- `WPCPM_People_Fill::held_on(): bool` is `class_exists( 'WPCPM_People_Privacy' )`. While true, `read_fields()` also names the Students' "Accessibility needs" and the Feedback free text columns of `HELD`; `plan()` puts the first in `access` and the others in each form's `answers`. The Notes cells stay the import's. Every other `HELD` rule of release 1 stands, the staging among them. (A54)
- `people_import` (B26): a run that writes also brings the Notes cells and the record comments, as design 7.1 says (the sources `airtable-notes:<rec>` with `:1`, `:2` and `airtable-comment:<id>`; "Imported from Airtable"; "Changed in Airtable"), each only when `WPCPM_Person_Notes::has_source()` says it is not there, its date in UTC as `Y-m-d H:i:s` (R1 item 22). `--skip-comments` leaves the comments out; `--comments-only` reads them alone and is the one run allowed in site mode. `WPCPM_People_Move::last_run(): array` (`finished`, `comments`) reads `wpcpm_people_import_last`.
- Imported applications (B27; R1 5.14, items 104, 169): while the setting is off, an application that carries `WPCPM_People_Move::META_IMPORTED` is dormant: `WPCPM_Mentor_Application::lapse()`, its retention, the checker's `site_rows()`, the queue's counts and the applications feed pass over it (`WPCPM_People_Move::is_dormant( $post_id ): bool`). From the switch it is an application like any other, and its lapse is counted from `WPCPM_People_Switch::switched_at()`. `may_write()` then lets the import write on the live site, and its refusal for mentor activation goes. `ready()` gains `wpcpm_people_read_time` "This saved read holds no time, so the site cannot tell how old it is. Save a new one." (R1 item 57). With the setting off a dormant application is not listed in the queue either, so the queue an Administrator reads is unchanged until the switch.
- The archive (B28): `archive()` takes `held` (bool), which leaves the held columns in; it is run once more on the live site, to standard output, on the product owner's word.

### 4.21 Smaller ones

- `WPCPM_People_Changes` (stream B, A30b; design 8.9): `rows( $since ): array`, `csv( array $rows ): string`, `command()`. Columns: when (UTC), kind, key, the Airtable row IDs the record came from, field, from, to, by, ground. For a field whose history keeps no value, `to` is the record's value now and `from` is empty (closed by the plan). Standard output only.
- `WPCPM_Mentor_Assigned::on_changed( $key, array $changes, $actor ): void` (B23; design 10.1), hooked to `wpcpm_enrollment_changed`: when `mentor` changed to a mentor, in site mode, it runs the email's own rules for that one pair (the told set `OPT_TOLD`, the ceiling of 25, the brake). The told set keeps its keys.

## 5. Where the code differs from the design

The code wins; the frame follows it. Items 1 to 9 are what release 1 built differently and release 2 must follow; 10 to 20 are what the code at `5680b7a2` shows that the design does not say; the last part is one question.

1. **Release 1 gains one more blocking case, `institution_disagree`.** When a Students row and its Students Reports row both name a school and the two differ, the enrollment is still placed as design 3.2 says (the Students row's first), and the pair is listed as blocking, to be settled in Airtable before the move. Release 2's guard meets it among the blocking rows of condition 5; nothing else changes here.
2. **`WPCPM_Students_Dashboard::is_student()` and `WPCPM_Mentors_Dashboard::is_mentor()` are not doors** (R1 item 114). Design 3.1 says every reader that asks "is this a student" keeps its answer; the setting does not switch these two, and their 23 call sites are rewired one by one (B9c), by the rule section 9's item 1 asks the product owner for.
3. **The record's `user_for_key()` answers a mentor's account for a Mentors row ID** (`includes/modules/class-wpcpm-people.php:203`; R1 item 169). It is the door of `WPCPM_Students_Sync::user_for_record()`, which the report route calls, so A56 narrows it to an enrollment's author.
4. **A mentor's list, the program row and `wpcpm_student_active` follow the mentors sync's two status lists, not the states** (R1 items 70, 71, 85, 87, 89; confirmed by the product owner on 27 November). In site mode a student at Waiting for a decision, Not continuing or Did not complete is on no mentor's list and has the flag at 0, as today. Moving these to the states is a later release's, on his word.
5. **History rows.** Design 3.7 has them go through `record()`; R1 built `record_enrollment()` and `record_mentor_rec()` (R1 5.1), and neither can hold a row about the freeze or the move, which are about no one record: those go through `record_program()` (4.4). The kinds `enrollment_imported`, `people_frozen` and `people_moved` are constants nothing writes yet.
6. **`WPCPM_Enrollments::insert()` fires nothing and writes no history row** in release 1, and takes no `access`. Design 9.6 and 10.1 need the views, the account and the emails to follow an enrollment made on the site, and design 3.3 names two actions only. The frame adds `wpcpm_enrollment_made` and the row (4.1, 4.2).
7. **`WPCPM_Mentor_Records` has no writer but the fill's**, and the design names none. B29 adds them with a lock of the mentor's own (R1 item 20).
8. **`WPCPM_People_Views::rebuild_all()` does not exist**, though design 8.4 calls it, and no code rebuilds one person's views on a change. A33a and A33b build both. The views' writers refuse while the setting is off unless handed `FOR_SWITCH` (R1 4.8), which steps 4 and 5 pass.
9. **Guard condition 4's check of "Student report last edited"** is not made apart: that column is a field of the record and so in the hash, and step 1's comparing fill reads every row again. The condition's other half stands as the design writes it.
10. **Design 3.9's list is not the code's.** `bin/test-people-keys.php` reads the source and pins `$still` at 35 rows and 38 calls today: A29 1, A36 1, A37 8, A38 3, A39 6, A41 2, A42 3, A44 1, B9 8, and 2 retired with the Student Duplicate Finder. Each task moves its own to `WPCPM_People_Keys` and lowers the pins (R1 item 1). Rows the design does not list: `phase_tutors()` in the students sync (A29a), `rows_by_email()` in the mentor row (A42b), `find_by_email()` and `create()` in `class-wpcpm-student-airtable-row.php` (A41a). Tasks the design gives a key test that hold none: A34, A35, B23, and A37's group sessions and questions.
11. **The design's line numbers are main's at `b090cfde`.** Here `revoke_departed()` is at 2877 of the students sync and `phase_revoke()` at 2064 of the mentors sync, for two. A function is found by its name.
12. **The two read-only views read the record while the setting is off.** Design 6.1 says "No screen reads the record until the setting is on"; decision 22 and design 9.4 show both views, with their Feedback and History folds, before the switch, and the copies hold nothing to draw them from. The frame follows decision 22: the two views and their cards ask for the source `record`, the only callers besides the report of differences that pass one.
13. **Design 8.2 names two keepers that are not public methods here**, `WPCPM_Student_Report_Form::keep()` and `WPCPM_Student_Feedback::kept_form()`. A28a and A28b find each form's own keeping (the school's student form keeps through `WPCPM_Typed_Text::keep()`) and add none of their own.
14. **Registration with an account.** Today an address that has an account settles as `account` with the sign-in email, and nothing is written (`class-wpcpm-student-registration-process.php`, step 1 of `settle()`). Design 9.5 makes the enrollment "on the account if one exists". The frame follows the design in site mode, behind the fence and, only on the product owner's yes, the confirmation (4.14; until then the enrollment is held by the address); the `account` state and its email stay for the setting off.
15. **Design 9.6 says accounts follow "as the sync does today".** The sync's rules for two report rows of one address (`governs()`, `may_follow()`) have no twin on the record, where a person holds one current enrollment: `WPCPM_People_Accounts` follows the enrollment that moved.
16. **A selected application is acted on at once** (R1 5.14): release 1's import writes only on a copy. B27 makes imported applications dormant until the switch and lets the import write on the live site (4.20).
17. **The leaving notices' recipients** (R1 5.15): today's automations copy the mentor and the tutor; the design copies the school's contacts and the tutor. The design stands (4.10).
18. **The import and the archive as built** (R1 items 116, 125, 167, 173): rows and no file bytes; no `--part`; on the live site a saved read and the archive go to standard output only. So the day's import uses `--since-last`, not design 8.5's `--from`.
19. **The feed before the switch.** Design 12.1 has it answer from the copies so that its figures do not jump. The copies hold no month a student registered in and no feedback answer, so those figures are `null` until the switch (4.19).
20. **Retention needs the day an enrollment closed**, and the record stores none: it is read from the history (4.18).
**One question, moved to the product owner.** Whether a mentor goes on reading a student's accessibility needs after the switch is section 9's item 4, with the code that bears on it. A54 is built to its recommendation (today's behavior) unless he says otherwise.

## 6. The task list

79 tasks: 37 in stream A, 42 in stream B. The design's numbers are kept; a task cut in two carries `a` and `b`; a task this frame adds takes the next free number after the design's last (A54 to A56, B26 to B29). Sizes are in slots (3.4). No step and no code is here: each group's writer adds them.

**What happens to the design's other tasks.** B14 (Student Impact reading `wpcpm_graduates`), B16 (`post_grad_snapshot.py` on the two routes), B17 (`build_dashboard.py` and `build_monthly.py` on the feed) and B19 (the WPCredits Tracker on the feed, or its retirement) live in other repositories: each gets a short plan of its own there, is built from Monday 14 December against the interfaces of 4.19, and is released on 17 December or slips (design 14.7, items 4 to 7); a reader that slips is switched off at the switch. B22 (Credits Program Mentors' `source` set to site, and stream B's guide sections) is release 3's, with A52 and A53. B18, B20 and B21 slipped to January on 26 November.

**Moved between the streams by this frame**, under design 14.6's rule for tasks in classes of their own: A26b (`people_owed`) and A30b (`people_changes`) to stream B.

**Paths are written short, as 3.2 says.** "Off:" says what the task must leave unchanged with the setting off and how that is pinned. "Mutations:" are the changes its reviewer makes by hand and expects a suite to catch. A task that names no "Off:" adds only code that a command runs or that site mode reaches; its pin is that no page, cron or hook reaches that code with the setting off.

### Stream A

#### A56 (1 slot): the stores made ready for the site's writers
Files: change `m/enrollments.php`, `m/people.php`, `m/people-fill.php`; suites `b/enrollments.php`, `b/people-reader.php`, `b/people-fill.php`, `b/enrollment-states.php`. Produces 4.2 whole, the mentor's lock taken by its name `'wpcpm_mrec_' . $key` in `apply()`, and the mentor's history sentence kept by key and resolved when drawn (4.2, 4.4). Consumes R1 4.4, 4.7, `WPCPM_Lock`. Off: `insert()` with two arguments answers and writes as before but for its history row; the reader's copies branch is untouched; the fill's writes are the same but for the lock it takes; pinned by release 1's suites passing unchanged and by a recording of a fill's writes. Mutations: drop the history row of `insert()` and expect a refusal; let `assign_account()` take one lock; let `user_for_key()` answer a mentor's account; let `stamp_mailed()` overwrite a `site` stamp; store a mentor's name in a new history row; fill a mentor record without its lock. After: nothing. Before: every writer of both streams (M1).

#### A25 (1 slot): `people_on_site`, its settings row and the off path
Files: create `m/people-switch.php`, `b/people-switch.php`; change `i/settings.php`, `i/settings-screen.php`, `i/cli.php` (`setting set`), the loader; suites `b/settings.php`, `b/cli.php`. Produces the setting and its row (4.1), `change()` and `off()` without the kept stamps (4.7). Off: the tab posts and saves every other setting as before; pinned by `b/settings.php` and the layout harness. Mutations: let a ticked box store true; let `setting set people_on_site 1` pass; store a string for the setting. After A56. Before A29a, A30a, A31a.

#### A26a (1 slot): the guard, each condition and sentence, pure
Files: create `m/people-guard.php`, `b/people-guard.php`; change `m/people.php` (`may_turn_on()`), the loader. Produces 4.6's `facts()`, `judge()`, `all()`, `owed()`, `airtable_steps()`. Consumes R1 4.9's `runs()`, R1 4.11's report, 4.5, and, stood in whole, `WPCPM_Certificate_Codes`, `WPCPM_People_Privacy`. `WPCPM_People_Move` is release 1's class and cannot be stood in, so condition 7 asks `is_callable()` of B26's `last_run()` and refuses until it is (4.6). Off: nothing calls it but the command. Mutations: swap two conditions' order; let a report of one group pass condition 5; let a current record that is gone pass; let a newer fill that wrote one row pass; drop "The students' and mentors' record was not moved:" from one sentence; let condition 7 pass while `last_run()` is not callable; refuse a template in `STATE_CHANGED`. After A27. Before A31a, A26b.

#### A27 (1.5 slots): the freeze, its command, its sentences and the lines people read
Files: create `m/people-freeze.php`, `b/people-freeze.php`; change `i/cli.php`, `m/students-dashboard.php` (the card's line), `m/people-move-card.php` (the freeze and the day's steps with their stamps, read from the option `wpcpm_people_switch_steps` itself, since `WPCPM_People_Switch::steps()` is A31a's), the loader; suites `b/cli.php`, `b/people-move-card.php`. Produces 4.5 and `b/people-freeze.php`, which is A's (3.2). Off and not frozen: the Student Report Card and the Watch card are byte for byte as before; pinned by their suites' drawings. Mutations: let `holds()` end at the until time; let `on()` start over a running sync; allow a second move; print a time with no "UTC". After A56. Before every writer (M1), A26a, A28a.

#### A28a (1 slot): the freeze in the student's writers and in both syncs
Files: change `m/student-report-form.php` (`handle_save()`, `handle_image_remove()`), `m/student-feedback.php` (`handle_save()`), `m/students-sync.php`, `m/mentors-sync.php`, `m/sync-module.php`, `i/cli.php` (`sync_mentors`); suites `b/people-freeze.php`, `b/report-form.php`, `b/feedback.php`, `b/students-sync.php`, `b/mentors-sync.php`. Consumes 4.5; produces 4.8's Frozen column. Off and not frozen: each handler and each sync entry is as before; pinned by R1's recordings of both syncs. Mutations: move a handler's check after its first Airtable call; drop the keeping of what was typed; let `run_tick()` read while frozen; leave "Sync now" drawn. After A27. Before A29a.

#### A28b (1 slot): the freeze in the school's writers, each keeping what was typed
Files: change `m/institution-student-form.php`, `m/institution-students.php`, `m/institutions.php` (`handle_link()`); suites `b/people-freeze.php`, `b/institution-student-form.php`, `b/institution-graduate.php`. Consumes 4.5. The school's status form gains the keeping the student form has (design 8.2). Off and not frozen: unchanged; pinned by the three suites. Mutations: let a status change through while frozen; lose the typed reason on the refusal; show the freeze's sentence with no time. After A27.

#### A29a (1 slot): both syncs, the Sync screens and the commands in site mode
Files: change `m/students-sync.php`, `m/mentors-sync.php`, `m/sync-module.php`, `i/cli.php`, `m/people-fill.php` (`wpcpm_fill_site_mode`); create `b/sync-site-mode.php`; suites `b/people-keys.php` (its A29 row), `b/people-fill.php`. Produces 4.8's Site mode column. Off: as A28a. Mutations: gate the cron and leave `start()` open; unschedule a sync; let `people_fill` run in site mode; leave the `record` phase in `phases()`. After A25, A28a.

#### A29b (0.5 slot): the Track Builder's Airtable step, the scan and the Student Duplicate Finder's delete
Files: change `includes/tracks/class-wpcpm-track-publish.php` (`preflight()`, `run()`, `verify()` make no Airtable step in site mode), `t/duplicates-scan.php`, `t/duplicate-finder-screen.php` (it says it is retired, in site mode), `t/duplicate-delete.php` (`run()` refused while frozen and in site mode); suites `b/sync-site-mode.php`, `b/track-publish.php`, `b/duplicates-scan.php`, `b/duplicate-delete.php`. Off: each as before. Mutations: let a publish create a field in site mode; let the delete send while frozen. After A29a.

#### A30a (1 slot): the way back's safety
Files: change `m/people-switch.php` (`off()` whole, `kept()`, `clear_kept()`, `kept_command()`), `m/students-sync.php` (`revoke_departed()`), `m/mentors-sync.php` (`phase_revoke()`), `i/cli.php`, `uninstall.php` (`wpcpm_people_kept`); create `b/people-way-back.php`. Produces the kept stamps, the revokes' report line "kept: changed on the site after the move", and the registrations back to waiting (4.7). Consumes `WPCPM_Student_Registration::back_to_waiting()` (A41a, M4). Off, with no stamp anywhere: both revokes are as before; pinned by R1's recordings. Mutations: stamp after the setting is written; let a revoke take a stamped account's role; leave a site-mode registration at written; let `off()` ask the guard; call `requeue()` for a written registration. After A25, M4.

#### A31a (1 slot): `people_switch`, the steps, their stamps and the resume
Files: change `m/people-switch.php` (`run()`, `steps()`, `switched_at()`, `command()`, steps 1, 4, 5, 6 and 7), `m/people-fill.php` (the option `compare`), `i/cli.php`; suites `b/people-switch.php`, `b/people-fill.php`, `b/cli.php`. Consumes 4.6, R1 4.9, A33a's `rebuild_all()` and `write_stamps()` (steps 4 and 5). Off: `people_fill` without the option is as before; pinned by `b/people-fill.php`. Mutations: write the setting before step 6; stamp a step before it ends; let a comparing fill write a run row; let step 6 forget the earlier value; run a step twice on a resume; call step 4 or 5 without `FOR_SWITCH`. After A26a, A33a. Before A31b, A32a.

#### A31b (1 slot): `--abandon`, and a tab drawn before the switch
Files: change `m/people-switch.php` (`abandon()`), `i/settings-screen.php` (the drawn value); suites `b/people-switch.php`, `b/settings.php`. Consumes `back_to_waiting()` (A41a) and `release_kept()` (A44a), both M4. Off: a save of Settings > Advanced whose drawn and stored values of `people_on_site` are both off saves every setting of the tab as before; pinned by `b/settings.php`'s existing saves and a drawing of the tab, byte for byte. Mutations: allow an abandon after step 7; leave a step 2 enrollment live; hand the form 3 sends back before the freeze lifts; let a stale tab turn the record off. After A31a, A32a, M4.

#### A32a (1 slot): step 2, the registrations and the Feedback form 3 sends of the freeze
Files: change `m/people-switch.php`; suites `b/people-switch.php`. Consumes 4.14's `to_enrollment()` and 4.12's `kept_sends()`, `settle_kept()` (M4). Mutations: make a second enrollment on a resumed step; take an unconfirmed registration (only if A41b is built); send a notice from step 2. After M4.

#### A32b (0.5 slot): steps 3 and 8, the stamps and the freeze's notices
Files: change `m/people-switch.php`; suites `b/people-switch.php`, `b/enrollment-emails.php`. Consumes 4.10's `stamp_before()` (A45a) and `registered()` (A46). Mutations: lift the freeze before the notices; send a notice twice on a resume; stamp a step 2 enrollment as told. After A32a, A46.

#### A33a (1 slot): the whole rebuild, the stamps of step 5 and `people_views --rebuild`
Files: change `m/people-views.php`, `i/cli.php`; suites `b/people-views.php`. Produces `rebuild_all()`, `write_stamps()`, `command()` (4.9), timed on 1,250 enrollments in its suite. Steps 4 and 5 of the switch are wired by A31a, which owns `run()`. Off: every writer still refuses without the token; pinned by R1's refusals. Mutations: write a mentor's keys before the lists; leave a stale list of an account with no record; let the command write while the setting is off. After A56. Before A31a.

#### A33b (1 slot): one person's views rebuilt on each change
Files: change `m/people-views.php`, `i/roster-index.php` (a site key as a row's `record_id`), the loader (`init()`); suites `b/people-views.php`, `b/roster-index.php`. Produces `init()`, `rebuild_person()`, `update_list_row()`, the catch-up event, `META_PENDING` kept true (4.9). Off: every listener returns at once; pinned by a check that each action fired with the setting off writes nothing. Mutations: rebuild only the new school's roster; leave the old mentor's list; write an empty institution stamp; rebuild outside the person's lock. After A33a. Before A34.

#### A34 (1.5 slots): the Student Report Card, answers and hours on the enrollment
Files: change `m/student-report-form.php` (`values()`, `handle_save()`, `render()`, `render_hours()`, `forget()`); suites `b/report-form.php`. Consumes 4.2's `patch()`, the reader's `enrollment()`. In site mode a save writes `answers`, `hours` and `edited`, and `WPCPM_Student_Activity::META_EDITED`. Off: every read and write is the Students Reports row's, as before; pinned by a recording of the off branch's requests. Mutations: read the row live in site mode; write an answer the track does not ask; draw a past enrollment's form as editable. After A28a, A33b.

#### A35a (1 slot): files per enrollment, and the certificate code read-only
Files: change `m/student-report-form.php` (`images()`, `handle_image_remove()`, the code's row), `m/people-files.php`; suites `b/report-form.php`, `b/report-images.php`, `b/people-files.php`. Consumes `WPCPM_Certificate_Codes::for_enrollment()` (M4). The account's own images stay in place (I12). Off: `_wpcpm_report_images` is read and written as before. Mutations: remove an image from another enrollment; show a code before its day; print a code to a mentor. After A34, M4.

#### A35b (1 slot): the route by key, "Earlier tracks" and the Administrators' link to the card
Files: change `m/student-report-form.php` (`register_route()` unchanged, `rest_permission()`, `audience_for()`, `rest_report()`), `m/students-dashboard.php` (the fold, the link); suites `b/report-form.php`, `b/students-screen.php`. A mentor of an earlier track reads the track they mentored (design 9.1). Off: the route's three audiences answer as before. Mutations: let a mentor key open a report; let a member read a student of another school by an old Students ID; draw the fold with one enrollment. After A35a. Before M6.

#### A36a (1 slot): the feedback forms read the enrollment
Files: change `m/student-feedback.php` (`record_for()`, `values()`, `prior_answers()`, `courses()`, `forms_for()`); suites `b/feedback.php`. Off: the Feedback row is read by address as before. Mutations: read another enrollment's `f1`; ask Airtable for the course in site mode. After A34.

#### A36b (1 slot): the feedback forms write the enrollment
Files: change `m/student-feedback.php` (`handle_save()`, the `F<n> - Mentor` key, the F3 consents); suites `b/feedback.php`, `b/people-keys.php` (its A36 row). Consumes `patch()`; hands Feedback form 3 to `WPCPM_Student_Graduation::form_finished()`. A select answer is kept only when it is one of its column's choices (R1 item 106). Off: as before. Mutations: store a mentor key untrimmed; stop stamping `wpcpm_report_permissions`; write form 3 without the move to Pending graduation. After A36a, M4.

#### A38a (1 slot): the Institution Dashboard's claim on the enrollment
Files: change `m/institution-roster.php` (`claim()`, `cached_subject()`, `live_students_row()`, `students_record()`, `students_row_for_email()`); suites `b/institution-roster.php`, `b/people-keys.php` (its 3 rows). The fence is read in the code first (section 2): a claim in site mode is decided on the enrollment's `institution` read from the record, never on a cached row. Off: the live Students row decides, as before. Mutations: allow a claim on an enrollment of another school; open the fence when the record cannot be read; accept a key with a space. After A33b.

#### A38b (1 slot): the roster, the student view and the export from the record
Files: change `m/institution-roster-view.php`, `m/institution-student-view.php`, `m/institution-export.php`; suites `b/institution-roster-view.php`, `b/institution-student-view.php`, `b/institution-export.php`. A link that carries a Students ID still opens the row (design 3.8); the states read in their one word. Off: unchanged. Mutations: show an email column to a school; export an answer flagged `hide_from_institution`; lose a row made on the site. After A38a.

#### A39a (1 slot): a school's edits write the enrollment
Files: change `m/institution-student-form.php` (`write_cells()`, `render_form()`, `diff_cells()`, `students_row_for()`, `current()`), `m/institutions.php` (`handle_link()`, `reports_by_email()`); suites `b/institution-student-form.php`, `b/people-keys.php` (the student form's 3 rows, 4 calls). Consumes `patch()` on the `member` ground. The allowlist of five cells stays the boundary. Off: unchanged. Mutations: let the form write the mentor; write with no history row; write to an enrollment the claim did not name. After A38a.

#### A39b (1 slot): a school's status change, with the reason
Files: change `m/institution-students.php` (`render_form()`, `handle_change()`, `check()`, `confirm()`, `forget()`); suites `b/institution-graduate.php`, `b/people-keys.php` (the status form's 3 rows). Consumes `move()` on `member`, `WPCPM_Student_Graduation::graduate()` (M5). Dropped out asks "Reason" (Required); the confirm is design 9.3's; the refusal of Paused goes in site mode. Off: unchanged, the Paused refusal included. Mutations: let a member pause; drop out with no reason; offer Graduated while `graduation_offered()` is false. After A39a, M5.

#### A45a (1 slot): the sender, its stamps and the welcome's rules
Files: create `m/enrollment-emails.php`, `b/enrollment-emails.php`; change the loader. Produces 4.10's class but its leaving, certificate and registered triggers, with `stamp_before()` and `recipients()` for the welcome. Consumes B3's ids (M2), `stamp_mailed()`. Off: no listener sends; pinned by the suite's `wp_mail()` stand-in. Mutations: stamp before the mailer answered; send a welcome on a repeated move; send one for an enrollment stamped `before`; send to a student with no mentor without `forced`; key the stamp by the track. After A33b, M2.

#### A45b (1 slot): the leaving and certificate triggers, and the doubtful list
Files: change `m/enrollment-emails.php`, `m/people-move-card.php` (the list, design 10.2's sentence); suites `b/enrollment-emails.php`, `b/people-move-card.php`. Off: the Watch card is byte for byte as before, since no `owed` stamp exists before step 3 and the list is drawn only in site mode; pinned by `b/people-move-card.php`'s drawing with the setting off. Mutations: send the withdrawal notice for another reason; keep a leaving stamp through a Reopen; send a certificate when a day is only set; list an enrollment with a mentor as doubtful. After A45a.

#### A46 (1 slot): the recipients, and the registration notice
Files: change `m/enrollment-emails.php`; suites `b/enrollment-emails.php`. Produces `recipients()` for the leaving notices, the certificate and the registration notice, and `registered()` (4.10). Mutations: copy the mentor on a leaving notice; send the notice from the source `switch`; fall back to nobody when the area has no Administrator; copy a contact of another school. After A45b. Before A32b.

#### A47 (1.5 slots): the enrollment card, its header, its table and "Change the details"
Files: create `m/enrollment-card.php`, `b/enrollment-card.php`; change the loader. Produces `render()` and `handle_details()` (4.17). Consumes the reader with the source `record`, `patch()`, `welcome_state()`, `WPCPM_Certificate_Codes::for_enrollment()` (M4) for the Certificate code row. Off: the card is read-only with its line, and `handle_details()` refuses a hand-made post. Mutations: draw a form with the setting off; let the details form set the state; show a reason on an enrolled card; print a refusal of `patch()` unchanged. After A45a.

#### A48a (1 slot): the Students view, its list, filter and search, and the menu
Files: create `m/students-view.php`, `b/students-view.php`; change `m/administrators-dashboard.php` (the two views, their arguments, the menu), the loader; suites `b/administrators-dashboard.php`. Consumes `WPCPM_UI::filter()`, `::search()` (M2), the list view. A list that counts anything per row (notes among them) primes the meta cache first and never calls `count_for()` once per row unprimed (R1 item 22). Off: every other view and card of the dashboard is as before; pinned by `b/administrators-dashboard.php` and the layout harness. Mutations: load an enrollment's answers for the list; find a student by an answer; count "Left" without Spam. After A47.

#### A48b (0.5 slot): the CSV
Files: change `m/students-view.php`; suites `b/students-view.php`. Produces `handle_csv()` (4.17), site mode only. Mutations: add an address column; leave a formula cell unguarded; answer the export with the setting off. After A48a. On the slip list (item 10).

#### A49a (1 slot): the Decide area, the moves a state allows
Files: change `m/enrollment-card.php`; suites `b/enrollment-card.php`, `b/ui-decide.php`. Consumes `WPCPM_Enrollment_States::moves_from()`, `WPCPM_UI::decide()`. Site mode only. Mutations: offer Reopen while the person holds another current enrollment; offer "Send the welcome email" once sent; draw two primary buttons. After A47.

#### A49b (1 slot): the Decide handlers
Files: change `m/enrollment-card.php`; suites `b/enrollment-card.php`. Produces `handle_move()` and `handle_welcome()`. Consumes `move()` on `manager`, `graduate()` with its `note` (M5), `welcome( $key, true )`. Off: each handler answers a hand-made post with the read-only line of 4.17 and writes, sends and moves nothing; pinned by a hand-made post to each action with the setting off. Mutations: graduate on a past day; enroll with the box ticked and send nothing; reopen with no "Why"; take a hand-made move the state does not allow. After A49a, A45a, M5.

#### A50a (1 slot): the card's notes, feedback, history and earlier enrollments
Files: change `m/enrollment-card.php`; suites `b/enrollment-card.php`. Produces `handle_note()`. Consumes `WPCPM_Person_Notes`, `entries_for_enrollment()`. Off: the card draws the Feedback, History and Earlier enrollments folds read-only, as design 9.4 lists, and no Notes fold, so the notes the import brings from 17 December show only from the switch; `handle_note()` answers a hand-made post with the read-only line; pinned by a drawing of the card and a hand-made post with the setting off. The notes list primes the meta cache before it counts (R1 item 22). Mutations: show the accessibility needs in a fold; resolve a mentor's name into a stored row; let a note be edited. After A49a.

#### A50b (1 slot): the Overview's queue and the graduation card's action
Files: change `m/administrators-cards.php` (`collect()`, `counts()`, `render_graduation()`, a new `render_enrollment_queue()`), `m/administrators-dashboard.php`; suites `b/administrators-dashboard.php`, `b/overview.php`. Off: both cards and the Overview's counts are byte for byte as before. Mutations: draw the queue with the setting off; keep the old intro in site mode; graduate from the card with no day. After A49b.

#### A54 (1 slot): the fill's held fields, and a mentor's reading of them
Files: change `m/people-fill.php` (`held_on()`, `read_fields()`, `plan()`), `m/enrollments.php` (`fill()` writes `access`), `m/mentors-dashboard.php` (the card's line; nothing drawn for an empty `link`), `bin/test-fixtures.php`; suites `b/people-fill.php`, `b/mentors-dashboard.php`. With `WPCPM_People_Privacy` not loaded the fill is release 1's, request for request. Built to section 9 item 4's recommendation unless the product owner says otherwise: the mentor keeps reading the line. Off: the Mentor Report Card draws the accessibility line from the mentee row as today; pinned by a drawing of the card with the setting off. In site mode the line is drawn through `WPCPM_People::access_of()`, never stored in the list. Mutations: read a held column with the tools not loaded; put `access` in a list view row; show the needs to a school's member; draw the line through `access_of()` with the setting off. After M8.

#### A55 (0.5 slot): one check across everything
Files: create `b/people-site-mode.php`. A client that records every Airtable request is handed to every screen, handler, cron and command in site mode and asserted unused, the Institutions table's copy apart (design 16.1). Mutations: put one live read back in any moved handler and expect its name in the failure. After M8.

#### A51 (1 slot): guides, readme, version
Files: change `docs/sections/31-admin-settings.md`, `34-admin-operations.md`, `62-admin-steps-students.md`, `63-admin-steps-mentors.md`, `66-admin-where-it-stands.md`, `51-institution-students.md`, `10-student-card.md`; `docs/administrators.md` and the other built guides through `php bin/build-docs.php`; the loader's version, `readme.txt`, the pot. A release documents its own screens: the two views, the cards, the freeze, the commands, a renamed certificate code column (R1 item 148), and students' report images shown in the Media Library as private items (R1 item 169). After the review's fix wave.

### Stream B

#### B29 (1 slot): the mentor record's writers
Files: change `m/mentor-records.php`; suites `b/mentor-records.php`. Produces 4.3. `LOCK_PREFIX` is `'wpcpm_mrec_'`, the name A56's fill locks by; the suite pins the string. Off: `fill()` and every reader are as before. Mutations: write with no history row; let two records share an account; let `patch()` change the state; change `LOCK_PREFIX`. Before A42a, B12b (M2).

#### B1 (1 slot) and B2 (0.5 slot): `WPCPM_UI::filter()` and `::search()`
Files: change `i/ui.php`, `assets/css/parts.css`; create `b/ui-filter-search.php`; suites `b/ui-parts.php`, the layout harness. Built to the shared parts' spec. Off: no screen calls them yet. Mutations: drop the current choice's mark; lose the search's label. Before A48a, B11.

#### B3 (1 slot): the catalog's Enrollments area, one welcome per track
Files: change `mail/class-wpcpm-mail-catalog.php`, `mail/class-wpcpm-mail-templates.php`; suites `b/mail-catalog.php`, `b/emails-screen.php`. Off: Tools > Emails gains the Enrollments area and the Log's Area filter offers it (the header's allowance); every other area, its ids, its labels and its order are as before; pinned by `b/mail-catalog.php`'s list of the other areas and a drawing of the screen. Mutations: list a welcome for a track that is not live; file an id under another area. Before A45a.

#### B4 (1 slot): the shipped texts and their placeholders
Files: create `mail/templates/enrollments.php`; suites `b/mail-templates.php`, `b/emails-templates.php`. 4.10's table, exactly. Off: no email of another area changes its subject, body or placeholders, and nothing sends an Enrollments email with the setting off; pinned by `b/mail-templates.php`'s existing texts and a `wp_mail()` stand-in recording no call. Mutations: ship a link in `{private_links}`; make `{mentor_name}` required; start a sentence with "Please". After B3.

#### B13 (0.5 slot): `wpcpm_graduates`
Files: create `m/graduates.php`, `b/graduates.php`. Mutations: answer an address; count a graduate with no username in the list.

#### B24 (1 slot): the certificate rule in a track's definition
Files: change `includes/tracks/class-wpcpm-track-definition.php`, and a one-time step (in the Track Builder's store's upgrade path, as its writer finds it) that writes the `certificate` of the three live tracks of 4.13 into their stored definitions; suites `b/track-definition.php`, `b/track-definitions.php`. The seeds under `includes/tracks/seeds` are untouched. The step publishes nothing, compiles nothing and leaves each track's published time unchanged. Its writer reads design 11.2 and `includes/tracks/class-wpcpm-track-store.php` first, and stops and reports if the stored definition cannot take the field without a publish. Off: every Track Builder page, every published track, its compiled form and its published time are as before, and guard condition 9 and D16 hold; pinned by a drawing of a track's page and a check that the three tracks' published times and compiled forms are unchanged after the step, run twice. Mutations: accept `hours` on a track with no hours target; default `questions` to every question; publish a track in the step; let the step run twice and write twice.

#### B25a (1 slot): the sealed codes and `certificate_code`
Files: create `m/certificate-codes.php`, `b/certificate-codes.php`. Produces 4.13 but `on_changed()` and `compare_imported()`. Hands A the command's wrapper. Mutations: read the code from an argument; store a code unsealed; answer a code to a mentor. After B24. Before A35a, A26a's real class (M4).

#### A37 (1 slot): mentor notes, calls and the AI Mentor transcripts on the keys
Files: change `m/mentor-notes.php`, `m/mentor-calls.php`, `m/tutor-transcripts-view.php`, `m/tutor-store.php`; suites `b/mentor-notes.php`, `b/tutor-transcripts.php`, `b/group-sessions.php`, `b/student-questions.php`, `b/people-keys.php` (its 8 rows). A site key is taken wherever a Students Reports ID is; group sessions and questions hold no key test and are pinned as such. Off: unchanged. Mutations: refuse an `enr` key; take a padded key unpadded.

#### A41a (1 slot): registration makes an enrollment waiting for a decision
Files: change `m/student-registration-process.php`, `m/student-registration.php`, `m/student-airtable-row.php`, `m/student-registrations-tab.php`; suites `b/student-registration.php` (its freeze checks among them, 3.2), `b/people-keys.php` (2 rows). Produces `to_enrollment()`, `back_to_waiting()`, the freeze in `settle()` and the hourly run, and the plan of record of 4.14 (8.2, risk 2: `held_for()` within `WAIT_HOURS`, the enrollment held by its address, the "not confirmed" line on its row and in the notice). Off and not frozen: `settle()` makes the requests it made, and `held_for()` answers as before; pinned by a recording. Mutations: make a second current enrollment for an address; move an enrollment to another school; drop the answers of an `already`; use a fenced account; let a registration hold an address past `WAIT_HOURS` in site mode; let `back_to_waiting()` move a Spam registration. After M1. Before A30a, A31b, A32a.

#### A41b (1 slot): a registration is confirmed by its address (only on the product owner's yes, section 9 item 3)
Built only on his yes; without it, nothing of this task is built and its slot is left free. Files: change `m/student-registration.php`, `m/student-registration-process.php`, `m/student-registration-form.php`, `mail/class-wpcpm-mail-catalog.php`, `mail/templates/student-registrations.php`; suites `b/student-registration.php`, `b/mail-catalog.php`. Produces the state, the token, `confirm()`, `confirms()`, the email (4.14). Off and not frozen: the form answers and writes as today. Mutations: store the token itself; compare without `hash_equals()`; let an unconfirmed registration hold an address; answer a known address differently; send the Administrator's notice on the submission. After A41a.

#### A41c (0.5 slot): the confirmation's ends (only on the product owner's yes, section 9 item 3)
Built only on his yes, after A41b. Files: change `m/student-registration.php` (`purge()`, `held_for()`, the counts), `m/student-registrations-tab.php`; suites `b/student-registration.php`. Off and not frozen: no registration is ever `unconfirmed`, so `purge()` deletes what it deletes today, `held_for()` answers as before and Students > Registrations counts as before; pinned by the suite's existing purge and count cases run unchanged. Mutations: accept a link after 72 hours; accept a link twice; purge a waiting registration. After A41b.

#### A44a (1 slot): Feedback form 3 on the record
Files: change `m/student-graduation.php` (`form_finished()`, `retry()`, `owing()`, `on_track()`, `rows_of()`, the three kept-send methods); create `b/enrollment-graduation.php` (its freeze checks and Feedback form 3 on the record; `b/feedback.php` is A's, 3.2); suites `b/administrators-dashboard.php`, `b/people-keys.php` (1 row). Off and not frozen: unchanged. Mutations: count a kept send as owed; move on the `manager` ground for the student; write Airtable from `release_kept()` while frozen. After M1. Before A32a.

#### B9a (0.5 slot): the key tests of the abilities, the table and the engagement
Files: change `i/ability-answers.php`, `m/students-table.php`, `m/mentor-engagement.php`; suites `b/ability-answers.php`, `b/students-screen.php`, `b/mentor-engagement.php`, `b/people-keys.php` (its 8 rows). Off: a `rec` key answers as before. Mutations: an institution's key test moved by mistake.

#### A42a (1 slot): activation makes a mentor record
Files: change `m/mentor-activation.php`; suites `b/mentor-activation.php` (its freeze checks among them, 3.2). Consumes 4.3, 4.5. Produces 4.16's first part, the fields copied from the application among them. Off and not frozen: unchanged. Mutations: write an Airtable row in site mode; make a second record for the account; leave the application activated on a refusal; make a record with no name or address. After M1, B29.

#### A42b (1 slot): the provisioning, the mentor row and the checker on site rows
Files: change `m/mentor-provision.php`, `m/mentor-airtable-row.php`, `t/mentor-checker-runner.php`, `t/mentor-checker.php`; suites `b/mentor-provision.php`, `b/mentor-checker.php`, `b/people-keys.php` (3 rows). Off: unchanged. Mutations: read the Mentors table in site mode; promote while frozen; take a `mnt` key for an application's. After A42a.

#### A40a (1 slot): the school's check against the record
Files: change `m/institution-import.php`, `m/institution-import-form.php`; suites `b/institution-import.php`, `b/institution-import-form.php`. Produces `check_against_record()`, the held mark, the per-member limits (4.15). Off: `check_against_base()` and its preview are as before. Mutations: draw a held row differently in any byte; count held rows in the preview; claim the limit per school only. After M1.

#### A40b (1 slot): the school's import makes enrollments
Files: change `m/institution-create.php`, `m/institution-import-form.php`; suites `b/institution-create.php` (its freeze checks among them, 3.2). Produces 4.15's `run_rows()` and summary. Off and not frozen: the Students rows are created as before; pinned by a recording. Mutations: make a row twice on a retry; enroll a held row; start a batch while frozen; name Airtable in the summary. After A40a.

#### A43a (1 slot): an enrollment's account
Files: create `m/people-accounts.php`, `b/people-accounts.php`. Produces `init()` and `follow()` for a made or enrolled enrollment (4.11). Off: no listener acts. Mutations: adopt a fenced account; find an account by its login; queue an invitation with `send_welcome_email` off; make an account for a waiting registration. After M1.

#### A43b (0.5 slot): the role on a close, and a mentor's
Files: change `m/people-accounts.php`; suites `b/people-accounts.php`. Mutations: take a graduate's role; take it while another enrollment is current; change an Administrator's roles. After A43a, B29.

#### A44b (1 slot): Graduate with a day, and the daily run
Files: change `m/student-graduation.php`; suites `b/enrollment-graduation.php`. Produces `graduate()` with its `note`, `daily()`, the cron (4.12). Off: the cron's run does nothing; pinned. Mutations: take a past day; graduate a paused enrollment on its day; send a second certificate on a second run; drop the note from the history row. After A44a. Before A39b, A49b, A50b (M5).

#### B23 (1 slot): the mentor's email on a change made on the site
Files: change `m/mentor-assigned.php`; suites `b/mentor-assigned.php`. Produces `on_changed()` (4.21). Off: the mentors sync's call is as before. Mutations: tell a mentor twice; pass the ceiling of 25; tell on a change to no mentor.

#### A26b (0.5 slot): `people_owed`
Files: create `m/people-owed.php`, `b/people-owed.php`. Consumes `WPCPM_People_Guard::owed()` (M3), `process()`. Mutations: write while frozen; print an address. After M3.

#### B7 (1 slot): the exporter
Files: create `m/people-privacy.php`, `b/people-privacy.php`. Produces 4.18's `init()` and `export()`. Mutations: export another person's enrollment by a look-alike address; leave the history rows out.

#### B8a (1 slot): the eraser
Files: change `m/people-privacy.php`, `m/mentor-records.php` (`erase()`); suites `b/people-privacy.php`, `b/mentor-records.php`. Consumes `WPCPM_Enrollments::erase()`. Blanks a mentor's name in a mentor sentence written before A56's change (4.18; R1 item 49). Mutations: keep a file; delete the enrollment; leave a reason in a history row; leave a mentor's name in an older row. After B7.

#### B8b (0.5 slot): retention
Files: change `m/people-privacy.php`; suites `b/people-privacy.php`. Produces `retain()`. Mutations: clear after 89 days; delete a Spam enrollment that was once enrolled; run with the setting off. After B8a, A44b.

#### B25b (1 slot): the day a certificate rule is met, and the imported codes
Files: change `m/certificate-codes.php`; suites `b/certificate-codes.php`. Produces `on_changed()`, `compare_imported()`. Mutations: ask a track with no hours target for hours; move a recorded day; put a code in a hash. After B25a.

#### A30b (0.5 slot): `people_changes`
Files: create `m/people-changes.php`, `b/people-changes.php`. Produces 4.21's first entry. Mutations: list a fill's row; write a file on the server.

#### B5 (1 slot) and B6 (0.5 slot): the feed, its counts, then its small-count rule, cache and ceiling
Files: create `m/program-figures-feed.php`, `b/program-figures-feed.php`. Produces 4.19's first entry. Mutations: give a count of 3; guess a figure the copies lack; answer a key or a name. On the slip list (item 8).

#### B9b (1 slot): the readers in classes of their own, on the reader
Files: change `m/students-dashboard.php` (`all_students()`), `m/mentors-dashboard.php` (`all_mentors()`), `m/student-flags.php` (`rows()`), `m/students-table.php` (`accounts_of_record()`), `m/mentor-engagement.php` (`read_accounts()`), `i/ability-answers.php`; suites `b/students-screen.php`, `b/mentors-screen.php`, `b/student-flags.php`, `b/mentor-engagement.php`, `b/ability-answers.php`. Off: each list is the copies', as before. After M6.

#### B9c (1 slot): who has a Student Report Card and who is a mentor
Files: change the ten files of section 9's table; suites `b/notices.php`, `b/handbook.php`, `b/students-screen.php`, `b/mentors-dashboard.php`, `b/student-flags.php`. Each of the 23 call sites is rewired to `WPCPM_People::has_card()` or `::is_mentor()` as the product owner answers; `WPCPM_Students_Dashboard::is_student()` keeps its body, which the copies branch calls. Off: every gate answers as before; pinned gate by gate. Mutations: any one gate left on the old function. After B9b and his answer; built to the recommendations if none has come by Wednesday 9 December.

#### B28 (0.5 slot): the archive's held columns
Files: change `m/people-move.php`; suites `b/people-move.php`. Mutations: write held text with the tools not loaded; leave a file on the server. After B8a.

#### B10a (1 slot) and B10b (1 slot): the outcome figures, then the semester report, on the record
Files: change `m/outcome-figures.php` (`refresh()`); then `m/semester-report.php` (`read_reports()`, `read_feedback()`); suites `b/outcome-figures.php`, `b/semester-report.php`. Off: both read Airtable as before. Mutations: read a live row in site mode; count a removed enrollment.

#### B11 (1 slot): the Mentors view
Files: create `m/mentors-view.php`, `b/mentors-view.php`. Consumes `WPCPM_UI::filter()`, `::search()`, the list view. Counted per row (current students) from the list view, with the meta cache primed first and never `count_for()` once per row unprimed (R1 item 22). Off: read-only with its line. Mutations: count an inactive mentor as active; draw a form with the setting off.

#### B12a (1 slot), B12b (1 slot), B12c (0.5 slot): the mentor card, its details form, its decisions and notes
Files: create `m/mentor-card.php`, `b/mentor-card.php`. Consumes 4.3, `WPCPM_Person_Notes`, `entries_for_mentor_rec()`. Off: read-only, the Notes fold drawn in site mode only (as A50a); every handler refuses. Mutations: move a mentor's students when the mentor is made inactive; store a country's record ID; email anyone. B12b is on the slip list (item 9). B12c is laid on Monday 14 December before M8 (3.4). After B11, B29.

#### B15 (1 slot): the snapshot routes, their capability and post type
Files: create `m/grad-snapshots.php`, `b/grad-snapshots.php`. Hands A the capability and the privacy guard's line. Mutations: answer without the capability; store a second post for one pair; answer an address. On the slip list (item 5).

#### B26 (1 slot): the import's notes and record comments
Files: change `m/people-move.php`; suites `b/people-move.php`, `b/person-notes.php`. Produces 4.20's second entry and `WPCPM_People_Move::last_run()`, which makes guard condition 7 callable. Off: the notes it writes on the live site from 17 December are read by no screen before the switch (A50a draws no Notes fold and B12c's fold is drawn in site mode only), and the import's other writes are as before; pinned by a drawing of the enrollment card and the mentor card with the setting off and an imported note present. Mutations: add a comment twice; overwrite a note changed in Airtable; read a comment with the tools not loaded; let a plain write run pass in site mode. After B8a.

#### B27 (1 slot): the imported applications, and the import on the live site
Files: change `m/people-move.php`, `m/mentor-application.php`, `m/mentor-application-queue.php`, `m/mentor-application-feed.php`, `t/mentor-checker-runner.php`; suites `b/people-move.php`, `b/mentor-application.php`, `b/mentor-checker.php`. Produces 4.20's third entry. Off, for an application the import did not make: unchanged. Off, for one it made: listed nowhere, the queue's list included, so the queue an Administrator reads is unchanged until the switch; pinned by a drawing of the queue with a dormant application present. Mutations: lapse a dormant application; promote one before the switch; count one on the feed; list one in the queue with the setting off. Must be merged before any live import that writes.

## 7. Review focus

The failure modes the design implies and no one task owns, most likely first. Every reviewer of this release reads them; the whole-branch review answers each by name.

1. **A screen, a handler, a cron or a command still reads the copies, or asks Airtable, in site mode.** Each task moved its own; nobody owns the ones no task lists. A55's recording client is the proof, and the reviewer looks for a caller it does not reach.
2. **An email sent twice, or never.** A move repeated, a step resumed, the daily run twice, a Reopen and a second leaving, a track changed inside an enrollment, a mentor set on an enrollment enrolled before the move, a welcome forced then a mentor set. And the other way: a refused email stamped, a registration of the freeze whose notice neither step 8 nor the listener sends.
3. **A writer that is not frozen.** Design 8.2's list has gaps the code shows: every handler of the new cards between step 7 and step 8, `people_owed --write`, the hourly registration run, the mentor row's command, an ability that writes, the retention pass.
4. **A guard condition passed stale.** A fill of one group, a report from before the freeze, a comparing fill that read short, a tab drawn before the switch, a `--yes` typed before the list was printed, a certificate code typed for a track that is no longer live.
5. **A step of the switch run twice, or the setting written before a step that can fail.** A kill between a step's work and its stamp, for each of the eight.
6. **The way back revoking an account it should keep,** or keeping one it should not: an account made by a school's import in site mode, a mentor activated on the site, a student whose only change was an email stamp.
7. **With every setting as it ships, something else changed.** A listener that acts with the setting off; a per-member limit claimed in Airtable mode; the confirmation asked outside site mode and the freeze; a dormant rule that hides an application the import did not make; the daily run doing anything.
8. **A rule that grants access widened.** A mentor's list holding a student today's list leaves out (R1 item 169); a claim decided on a stale row; `user_for_key()` answering a mentor; the report route opened by an old Students ID of another school.
9. **A personal value where it must not be:** in a history row, an option, the list view, the CSV, the feed, a command's output, a refusal's sentence, a file's printed name, a staged page after its run.
10. **An account found by login or username, or a fenced account adopted** (R1's focus 3), now by the site's own writers: registration, the import, the accounts class.
11. **Two writers of one record at once:** two Administrators on one enrollment, the daily run and a card, a rebuild that reads between a move's two writes.
12. **Something deleted that D17 does not allow,** or an erasure before the switch undone by the next fill with nobody told.

## 8. The release's own steps, its risks, and the decisions this frame takes

### 8.1 The steps (the controller's and the product owner's, not a worker's)

1. **Monday 14 December.** B12c by 11:00; M8 at 11:00 and its follow-up; A54 and A55; M9 at 15:00. From 15:00 the whole-branch review of `feature/people-r2`, from the frame's commit to its head, by reviewers who read this frame and the design and not the implementers' reports, against section 2 and section 7, by area.
2. **Tuesday 15 December.** The review's fixes in one wave of new commits. Then A51: the controller reads the live version, main and every branch first and gives the number; a short review of the guides and the changelog against the copy rules.
3. **Wednesday 16 December, the checks.** The battery and every check of section 2 on the branch's head; then `release.py check`, `build`, `scan` and the outside review (`review`). The built zip is installed on the Docker copy (localhost:8900, after checking no other session's trial is on it) with every setting as it ships. The census, against the live version's: Settings > Advanced shows the new row unticked; the Administrator Dashboard's menu shows Students and Mentors, each read-only with its line; Tools > Emails shows the Enrollments area; and nothing else differs on the Overview, the Watch view, the Student Report Card, the Mentor Report Card, the Institution Dashboard (the roster, one student, the import's preview and summary), the registration form and its answer, Students > Registrations, the mentor applications' queue and the two Sync tabs.
4. **Thursday 17 December, morning, on the product owner's yes:** `mirror` and `deploy`, the setting off. Read back on live: the version; the setting off; the two views' line; one students sync and one mentors sync ending `done`; the first fill that reads the held fields, and how long it took; the feed's answer.
5. **Thursday 17 December, the first rehearsal** (design 14.4), on a copy with no route out, cron off and blank tokens, from a read saved that day. Written down before it, each with the number expected: the freeze on, and refused over a running sync; each guard condition refused once, the two added to condition 5 among them; `people_switch` killed between each step's work and its stamp, and resumed; `--abandon` once; the switch; a day of writes (design 14.4's list, and: a mentor set later, a reopen and a second leaving, the daily run made by hand twice, a registration confirmed during the freeze and one after, a second registration for an address that holds an enrollment, a school's list with a row known elsewhere, a mentor made inactive and active); every email captured once; the recording client's log empty; the three routes read; the rebuild of every view timed on the real count; the way back, the kept accounts not revoked; `people_changes` printed. The imported applications are removed, or the copy reset, before mentor activation is ever turned on there (R1 item 169).
6. **From Thursday 17 December on the live site, each on the product owner's word:** `people_import --since-last --yes` weekly (the applications, the notes, and the record comments whole once, about an hour); `people_import --archive=- --held` once; the email texts saved in Tools > Emails and test-sent to the one test address, by Monday 21 December (D8); `certificate_code` for each track with a rule; the Privacy Notice.
7. **What the product owner is asked, and when:** by Thursday 3 December, section 9's item 3 (the registration's confirmation); by Friday 4 December, who owns the email texts (D8), section 9's items 1 and 4, and what item 5 tells him, in one message; on Wednesday 16 December, the deploy of the 17th; on the 17th, the first live import that writes; by Monday 21 December, the hosting plan's name (D3) and the Privacy Notice.

### 8.2 Risks to this release's dates, and what to do

1. **The pace.** 73 slots against the 72 that nine days hold at four a day a stream, and against 54 at the design's three (3.4). The controller reads it at M3 on Friday 4 December and applies the slip list from item 4 that day if either stream is behind. The date does not move.
2. **The registration's confirmation is new work the design did not count, and the design does not ask it** (A41b, A41c: 1.5 slots). It is the product owner's to decide (section 9, item 3). Until his yes, the plan of record is this, built in A41a in today's registration code, in site mode and during the freeze: `held_for()` counts a waiting registration for `WAIT_HOURS` only, so a first registration cannot hold an address for good; the enrollment a registration makes is held by its address and attached to no account until an Administrator enrolls it; and its row on the Students view, with the "New student registered" notice, says that the address was not confirmed. That keeps the harm of an unconfirmed address to a row an Administrator reads; it does not stop a stranger's address being registered.
3. **B9c waits for the product owner.** It is laid on Wednesday 9 December. With no answer by then it is built to section 9's recommendations, behind a setting that is off until the day; an answer that differs costs one commit, before the first rehearsal's condition 3 (3.4).
4. **The first fill after release 2 rewrites every enrollment that holds a held cell,** since its hash changes: one long fill. The first rehearsal times it on the copy; past the three-hour cycle on live, it is run once by `wp wpcredits people_fill` outside the syncs' minutes, on the product owner's word (R1 risk 5).
   If a comparing fill is still too long on live, `people_shadow` with the fill at every second run is a task added then (R1 risk 5).
5. **Release 1 is not released while release 2 is built.** A fix its rehearsal asks for lands on `feature/people-off-airtable` and is merged into stream A the same day (3.1); the pinned counts are read again; the version is read on 15 December.
6. **Two files change hands by the date** (3.2), and both streams lower `bin/test-people-keys.php`: a late A35b delays M6, B9b and B9c; a late B9c delays M8 and A54. The controller moves the merge, never the rule, and runs the key-test suite after each merge.
7. **A way back, then a second switch.** A registration that went back to waiting is written to Airtable, and the next fill meets the enrollment the site made for the same person: the fill refuses a second current enrollment and lists it, and an Administrator removes one with `people_fill --remove`.
8. **The Docker copy is shared**, and another session may release a version meanwhile (R1 risks 7, 8).
9. **Until 17 December no tool of WordPress reaches the record:** a personal-data request before then is handled by hand, on the product owner's word (R1 item 169).

### 8.3 Decisions this frame takes that the design leaves open, or tightens

Each with its reason. None reopens a decision of 26 November.

- **Process.** The prefix `People R2:`; two new branches, since release 1 is released from its own; nine merges, each earlier than the design's three; A26b and A30b moved to stream B, and the freeze in the files of A40 to A44 built by the tasks that own them, so that no file has two committers; 24 tasks cut and eight added (3.4); the build laid at four slots a day.
- **Registration and the one-current rule** (4.14). The design says a registration makes an enrollment "on the account if one exists, else held by address" and is silent on an address that already holds one. A registration for an address or an account that holds a current enrollment makes no second one and moves no existing one to another school; it is filed for an Administrator with its answers kept. Reason: design 3.3 allows one current enrollment, and a silent second one is the wrong merge the design calls a failure.
- **Registration is confirmed by its address** (4.14). **Not taken: proposed, and put to the product owner** (section 9, item 3); until his yes the plan of record of 8.2, risk 2 stands, and A41b and A41c are built only on his yes. The design does not ask it. Today the first registration for an address holds it against a later one, and on the record a registration also attaches to an account by its address; so an address typed by a stranger would hold, and reach, somebody's record. The state lives on the registration's post; the link ends after 72 hours; the post is purged seven days later. It applies in site mode and during the freeze, never before, so the form is unchanged with the setting off. The switch's step 2 takes the confirmed registrations of the freeze, and one confirmed after the switch is made an enrollment then.
- **What a school's member is told about a row** (4.15; told to the product owner, his to overrule, section 9 item 5). The design moves the check onto the record and says nothing of its answers. Today a row known elsewhere says "This student cannot be imported from here.", which tells the member, row by row, who the program knows. In site mode the preview gives such a row the answer of an unknown one, and the difference shows only after the member confirmed the list, under their name, in a history row, against a limit of their own. It cannot be hidden longer: design 9.3 enrolls an unknown row at once, so the roster shows who was enrolled. The limits are per member as well as per school, and a member whose lists held more than ten rows in a day is stopped.
- **Two more actions** (4.1), because an enrollment made on the site needs its account, its views and its notice, and the design's two actions fire only for a record that exists.
- **The guard in a class of its own, with two refusals added to condition 5** (4.6): a record gone from Airtable and still current (R1 item 166), and a student with a card today and no enrollment. Reason: each would lock a person out on the day, the design's first failure. The second follows from the answer to section 9's item 1 and is built to its recommendation.
- **The stamps** (4.1, 4.10): keyed by the email's id, the welcome by one key for every track; an `owed` mark for the doubtful ones, so the card offers the button and nothing sends by itself; a Reopen removes the leaving stamps, so a student who leaves again is told again. A stamp writes no history row.
- **The leaving notices' recipients are the design's** (4.10). Three approved sentences name the student, the school's contacts and the tutor; the mentor, whom today's automations copy, is not copied. Section 9 does not ask it again; it is named here so that it is not a surprise.
- **A fenced account at enrolling** leaves the enrollment held by its address, with one history row; the card gains no address field, since the design fixes its form. An Administrator settles it with the person, as the students sync's report asks today.
- **Two things release 1 left that no task here builds, named so that they are not lost.** No command deletes `wpcpm_people_fill_code_columns` (R1 item 144): a certificate code column removed on purpose in Airtable before the move is accepted by the controller deleting that option by hand, on the product owner's word, and A51's guide says so. `WPCPM_Institutions_Move::save()` gets its exclusive create in a release of its own (R1 item 177): no task of this release touches that file.
- **The profile cache after the switch** (4.9; R1 item 74). Nothing refreshes it: the students sync filled it and stops, and a refresh pass is new work no task holds. A mentor's card keeps the facts its stored card held at the switch, and a student first enrolled after the switch may see the mentor's card with no picture or chat name. Reason: the design names no refresh, and the facts are a convenience, not the record.
- **The three certificate rules** (4.13, B24) are written into the live tracks' stored definitions by a one-time step that publishes nothing, since those tracks have no seed and D16 forbids a publish.
- **Closed in section 4, each marked "closed by the plan" where it stands, with its reason:** 4.3 (a mentor's lock of its own, so a card's save never waits for a fill), 4.4 (the three unused kinds; `record_program()`), 4.6 (condition 12's "after release 2"), 4.8 (the comparing fill writes no run row), 4.9 (a rebuild's second try), 4.12 (the kept mark of a Feedback form 3 sent during the freeze, which condition 6 would otherwise count as owed), 4.16 (an activation's key), 4.17 (the CSV's columns; the read-only views reading the record), 4.18 (retention's day; the eraser's sentence before the switch), 4.19 (`null` and `"<5"`), 4.20 (imported applications dormant, since the checker with activation on would write a second Mentors row for each), 4.21 (`people_changes`).

## 9. Open decisions for the product owner, each with a recommendation

### 1. Who has a Student Report Card, and who is a mentor, once the record decides (R1 item 114)

`WPCPM_Students_Dashboard::is_student()` (the Student role, or a student stamp on the account) and `WPCPM_Mentors_Dashboard::is_mentor()` (the Mentor role, or a mentor stamp) are not doors of `WPCPM_People`, so the setting does not switch them. They are called at 23 places in 19 gates; a review of release 1 counted thirteen, and this frame counts each function and each audience apart.

**What the record's own rule would change** (`WPCPM_People::is_student()`: an enrollment that is current or Graduated; `::is_mentor()`: an active mentor record):

- A student whose only enrollment is Dropped out, Not continuing or Did not complete loses the Student Report Card they can open today.
- A student waiting for a decision gains the card before anyone enrolled them.
- A graduate whose account was never stamped gains the card.
- An account with the Student role or a stamp and no enrollment at all loses a card that is empty today.
- A revoked mentor who keeps the stamp, and an account given the Mentor role by hand with no record, lose the Mentor Report Card, which is empty for them today.

**Recommended, as one rule for each side, so that the answer can be "all as recommended":**

- **A student gate asks `WPCPM_People::has_card()`:** an account with an enrollment at any state but Waiting for a decision and Spam. Nobody who reads their card today loses it (decision 2: earlier enrollments stay readable); a graduate never stamped gains it; a registrant gains nothing before being enrolled; only an account with a role or a stamp and no enrollment loses an empty page. The guard refuses the switch while any student who is current today has no enrollment (4.6), so no current student loses a card on the day.
- **A mentor gate asks `WPCPM_People::is_mentor()`:** an active mentor record. An inactive mentor and a role given by hand lose pages that are empty for them today; a person an Administrator wants to act as a mentor is activated, which makes the record.

| # | Gate | What it guards | When the record decides | Recommendation, and why |
|---|---|---|---|---|
| S1 | `WPCPM_Notices::applies_to()`, `class-wpcpm-notices.php:332` | Who sees a notice addressed to students | Closed students lose them; waiting registrants gain them | `has_card()`: a past student keeps what they see today, and a registrant sees no student notice before being enrolled |
| S2 | `WPCPM_Dashboards::links()`, `class-wpcpm-dashboards.php:48` | The toolbar's "Student Report Card" link, and whether it is the person's own | As the five lines above | `has_card()`: the link follows the page |
| S3 | `WPCPM_Handbook_Assistant::user_can_ask()`, `class-wpcpm-handbook-assistant.php:639` | Asking the guide's assistant, when its access is "program" | Closed students lose it | `has_card()`: the assistant answers from the guides a person may read, and a past student reads theirs |
| S4 | `WPCPM_Students_Dashboard::resolve_student()`, `:368`, `:375` | Whose card the page draws: the one an Administrator asked for, else the viewer's own | Closed students lose the page; an Administrator cannot open a closed student's card | `has_card()`: the past card stays readable, read-only, for the student and for Administrators |
| S5 | `WPCPM_Students_Dashboard::handle_move()`, `:493`, `:496` | Saving the order of the card's parts | As S4 | `has_card()`: whoever has the page may arrange it |
| S6 | `WPCPM_Students_Dashboard::should_route()`, `:1233` | Sending a student to their card at sign-in | A waiting registrant is routed to a card with nothing to do | `has_card()`, with the function's own narrowing by the active flag kept: routed as today, plus the unstamped graduate with the role |
| S7 | `WPCPM_Students_Dashboard::admin_bar_link()`, `:1326` | The admin bar's link to the card | As S2 | `has_card()` |
| S8 | `WPCPM_Student_Flags::is_followed()`, `class-wpcpm-student-flags.php:170` | Whether the quiet-students line watches a student | Nobody: the active flag decides right after | `has_card()`: one rule for every student gate; the flag still decides |
| S9 | `WPCPM_Student_Flags::may_say_talked()`, `:1041` | Marking that a student already talked with the program | Closed students cannot be marked | `has_card()`: the mark is made on the card |
| S10 | `WPCPM_Mentor_Calls::bounce()`, `class-wpcpm-mentor-calls.php:1288` | Which page a person lands on after a call action | A closed student who also mentors lands on the mentor page | `has_card()`: as today |
| M1 | `WPCPM_Notices::applies_to()`, `:335` | Who sees a notice addressed to mentors | Inactive mentors and hand-given roles lose them | `is_mentor()`: a notice for mentors is for people mentoring now |
| M2 | `WPCPM_Dashboards::links()`, `:64` | The toolbar's "Mentor Report Card" link | They lose a link to an empty page | `is_mentor()`: the page lists students, and only an active mentor has a list |
| M3 | `WPCPM_Handbook_Assistant::user_can_ask()`, `:640`, `:650` | Asking the guide's assistant as a mentor, by its default access and by "program" | They lose it | `is_mentor()`: a mentor who left asks as whatever else they are |
| M4 | `WPCPM_Sponsors_Dashboard::should_route()`, `class-wpcpm-sponsors-dashboard.php:412` | A sponsor's representative who also mentors is not sent to the sponsor's dashboard at sign-in | An inactive mentor is now sent to their sponsor's dashboard | `is_mentor()`: they land where their work is |
| M5 | `WPCPM_Institutions_Dashboard::should_route()`, `class-wpcpm-institutions-dashboard.php:283` | The same, for a school's representative | An inactive mentor is now sent to the Institution Dashboard | `is_mentor()`: the same reason |
| M6 | `WPCPM_Mentor_Availability::user_can_edit()`, `class-wpcpm-mentor-availability.php:585` | A mentor editing their own availability | They can no longer edit it | `is_mentor()`: nobody books an inactive mentor |
| M7 | `WPCPM_Mentors_Dashboard::admin_bar_link()`, `class-wpcpm-mentors-dashboard.php:233` | The admin bar's link to the Mentor Report Card | As M2 | `is_mentor()` |
| M8 | `WPCPM_Mentors_Dashboard::resolve_mentor()`, `:793`, `:802` | Whose list the page draws | An Administrator cannot open an inactive mentor's page, which is empty; that mentor is on the Mentors view | `is_mentor()`: the mentor card is where an inactive mentor is read |
| M9 | `WPCPM_Mentors_Dashboard::is_active_mentor()`, `:876`, read by the sign-in routing and by the sponsor events' audiences (`class-wpcpm-sponsor-event.php:1165`) | Sending a mentor to their card at sign-in; counting them in an event's mentor audience | A Mentor role given by hand, with no record, loses both; today the role outranks the flag | `is_mentor()`: one answer everywhere, and an activation makes the record |

He can answer "all as recommended", or name the gates he wants otherwise. The answer is wanted by Friday 4 December, with D8, and is built in B9c. The guard's refusal of a student who has a card today and no enrollment (4.6, condition 5) follows from this answer: it is built to the recommendation, and an answer that keeps such a student out of `has_card()` removes it.

### 2. Decisions the design marks as waiting on him, with their dates

- **D8, who owns the email texts:** asked of him by Friday 4 December. That person pastes the private parts in Tools > Emails and test-sends them to the one test address by Monday 21 December. If nobody is named, the shipped words go out, guard condition 10 cannot be met as written, and every welcome has no private link (design 2.2).
- **D3, the hosting plan:** to be named for the Foundation before Monday 21 December. If it is not, the day still needs a backup taken and restored on the Docker copy the week before (design 2.2, 8.5).
- **D17, the Privacy Notice:** updated before the switch, by Monday 21 December; guard condition 12 checks that someone saved it after release 2 was installed. What it must say of retention includes this: accessibility needs are deleted 90 days after an enrollment closes; a registration marked Spam on the site is deleted 30 days after it was marked, and one that came over from Airtable already marked Spam 30 days after the switch (4.18).

### 3. Whether a registration is confirmed by its address (wanted by Thursday 3 December)

The design does not ask it, and says the opposite. Design 8.2: "Registering works as normal." and "a registration is stored on the site as today and waits". Design 9.5: "The public form is unchanged." and "the registrant's acknowledgement (`student-registration-received`) is unchanged". The frame proposes, in site mode and during the freeze only, that a sent form is held as unconfirmed until its address follows a link (4.14, A41b, A41c), because on the record a registration reaches an account by its address, so an address typed by a stranger would hold, and reach, somebody's record. **Recommended: yes.** Until his yes the plan of record is 8.2, risk 2 (A41a), and A41b and A41c are not built.

### 4. Whether a mentor goes on reading a student's accessibility needs after the switch

Design 3.2: `_wpcpm_enr_access` is "its own key, never in a view". Design 9.2: the Mentor Report Card "Looks as today". Today the card draws `accessibility` from the mentee row (`includes/modules/class-wpcpm-mentors-dashboard.php:1312`), which the mentors sync joins from the Students table (`includes/modules/class-wpcpm-mentors-sync.php:2403`); the views answer `''` for it (`includes/modules/class-wpcpm-people-views.php:760` and `:799`; R1 5.7). Reading (a): the mentor keeps reading it, drawn from the enrollment each time the card is drawn through the fenced `WPCPM_People::access_of()`, never stored in the list. Reading (b): no screen but an Administrator's shows it, and the line leaves the Mentor Report Card at the switch. **Recommended: (a), today's behavior.** A54 is built to it unless he says otherwise by Friday 4 December; (b) is one line removed and one check turned around. With the setting off the card is as today either way.

### 5. Told to the product owner, his to overrule

- **A school's import in site mode** (4.15): a row whose address or username is known anywhere else is shown in the preview as "Ready to create.", like a row nobody knows, and on confirm is not enrolled, with one sentence that an Administrator will write; and a member whose confirmed lists held more than ten such rows in a day (`HELD_PER_DAY = 10`) is stopped until the next day. Reason: today's preview tells a school, row by row, who the program knows.
- **The starting words of the six Enrollments emails** (item 27 of section 10): the welcome, the three leaving notices, the certificate and the notice of a new registration ship with plain texts written with the plan (`docs/plans/2026-11-27-students-and-mentors-release-2-steps-b1.md`, task B4). Their owner rewrites them in Tools > Emails before the move; nothing is sent from them while the setting is off.
- **A mentor's erasure also blanks the sponsoring company** (item 10 of section 10), beside the name, the address, the profile, the answers and the help desk link. Reason: a company's name beside a country can point at one person.
- **The three tracks' certificate rules are given by a command, by the controller** (item 29 of section 10), on the copy before the first rehearsal and on the live site before the dry run of Thursday 24 December. Reason: they cannot be read off the tracks, and they may not be written in the plugin.
- **One task added, B30: a school's requests after the move** (item 74 of section 10). Today a student a school enrolls raises a request for an Administrator to give a mentor; the design did not carry that over, so after the move nobody would be asked, and nothing would tell an Administrator of a student a list held back, though the school is told one has been. B30 keeps the request and adds one for a held list, on the Requests from institutions card. It is one slot: on Thursday 3 December if the registration's confirmation (item 3) is not built, else on Monday 14 December.

## 10. Amendments after the task steps were written (binding; they win over sections 3 to 8)

Made by the controller on 27 November 2026, on the questions the writers of the first steps raised (`docs/plans/2026-11-27-students-and-mentors-release-2-steps-a1.md` and `-steps-b1.md`). A step file follows these where it and the sections above differ.

**Owners (3.2).**

1. `includes/tracks/class-wpcpm-track-store.php` is stream B's. No task of stream A changes it; A26a reads its log.
2. `includes/modules/class-wpcpm-students.php` and `includes/modules/class-wpcpm-mentors.php`, which draw the Sync tabs, are stream A's, changed by A28a and A29a only.
3. `uninstall.php` is stream A's, so A56 adds the sweep prefix `wpcpm_mrec_` itself on Tuesday, when its fill first writes those lock rows. M2's follow-up no longer lists it.
4. B3 creates `includes/mail/templates/enrollments.php` with no entry; B4 fills it. Between the two, `bin/test-mail-catalog.php` leaves the Enrollments area out of its "sent or a template" comparison, by an exception B3 writes and B4 removes.

**The stores and the history (4.2, 4.3, 4.4).**

5. A56 adds `WPCPM_Enrollments::history_sentence( array $entry ): string`: an `enrollment_changed` row's mentor sentences built from its data when it is drawn, the names looked up then; a key no record holds is printed as the key. The stored message holds keys, never a name.
6. `fill()` takes an optional fourth argument, `array $locks = array()`, the names of the locks its caller holds. Empty, it checks nothing, so release 1's callers answer as before.
7. A56 changes checks of release 1 that pin what it changes (the public face read by reflection, the one place an action is fired, the count of history rows, names in stored messages). It does so in its own commit and names each in its report.
8. The mentor's lock is taken in `apply_mentor()`, where the fill writes a mentor record.
9. A mentor record's history keeps `from` and `to` for `state`, `hours`, `application` and `since`, and only `changed` for every other field. Its sentences: "Made on the site."; "%s changed." with the field's words; "Moved from %1$s to %2$s." with "Active" and "Inactive"; "Erased.". `wpcpm_mrec_exists` reads "This mentor key is already in use."
10. `WPCPM_Mentor_Records::erase()` is B29's, whole. It blanks what 4.3 names and `sponsorship` too; it keeps `languages`, `expertise`, `hours`, `application` and `airtable`. B8a calls it and changes nothing in that file.
11. A mentor record's `insert()` takes any `$source` of lowercase letters and underscores, else `system`. Activation passes `activation`.
12. The history sentences nothing fixed until now: an enrollment made, "Made from a registration.", "Made by a school's import.", "Made at the move, from a registration.", "Made by an Administrator.", "Made on the site."; an account given, "Given the student's account."; erased, "Erased at the person's request."; the setting turned off, "The students' and mentors' record went back to Airtable."; the freeze, "The record was frozen for the move." and "The freeze was lifted."
13. A switch or freeze write whose history row is refused is undone and answers `wpcpm_people_history`: "The change could not be written to the history, so it was not made. Try again in a while."

**The switch, the freeze and the guard (4.5 to 4.8).**

14. `may_turn_on()` is built by A26a, with the guard, not by A56.
15. `switched_at()` is built by A25 to 4.7's signature, a read of step 7's stamp, 0 when absent; A31a keeps it. A time a person reads is written in the Watch card's UTC form. With the setting on and no stamp, the settings row draws no "On since" line and the site-mode sentences say "the switch".
16. `people_freeze` prints: "The record is frozen until %s."; on a move, "The freeze now ends at %s."; off, "The freeze is lifted."; off while not frozen, "The record is not frozen. Nothing was changed.", with exit 0. A refusal is an error with its sentence.
17. The Watch card says, of the freeze, "The record is frozen for the move since %1$s, until %2$s.", with " The time was moved once." after a move, and one line for each stamped step, "Step %1$d, %2$s: done %3$s.", with the step's words: "comparing with Airtable", "the registrations of the freeze", "the emails marked as sent", "the views rebuilt", "the accounts' keys", "the Airtable tools retired", "the setting turned on", "the freeze lifted".
18. The guard's sentences that count take a singular through `_n()`. Condition 6 names its nonzero counts joined as a list.
19. "its last run took %s" says "an unknown time" when no run has finished.
20. Condition 11 refuses while `WPCPM_Certificate_Codes` is not loaded, as condition 7 does for its class. It also refuses while `WPCPM_Certificate_Codes::unruled()` is not empty (item 31): "The students' and mentors' record was not moved: %s has no certificate rule yet. Give it with wp wpcredits track_certificate, then run the command again."
21. In a dry run, `all()` judges the first half of condition 4 and marks its answer `array( 'compared' => false )`; the line the dry run prints says so.
22. `airtable_steps()` answers four lines: "The 27 Airtable automations of students and mentors are off, each one undeployed."; "Airtable is read-only for everyone but its owner, and the site's token holder when the test of Thursday 24 December asked for it."; "The Airtable forms of students and mentors were closed on Thursday 24 December."; "The shared Airtable views were switched off on Thursday 24 December."
23. Run anyway is a sync entry of 4.8: `accept()` answers false and writes nothing while the record is frozen or in site mode, and its handler lands on the freeze's or the site mode's line. Pressed then, it would clear a stopped run's guard that no tick could move again, and guard condition 3 would refuse for good.
24. `people_fill --remove` refuses whole in site mode, as the fill does.
25. The school's status form and the link from the Reconciliation card keep nothing when the freeze refuses them: neither holds typed text. The keeping of 8.2 is the student form's.

**Emails (4.10).**

26. The catalog's labels: "Track welcome: %s, to the student", "Not continuing, to the student", "Dropped out, to the student", "Withdrawal, to the student", "Certificate, to the student", "New student registered, to Administrators". `student-registration-confirm` is added by A41b with its template, not by B3.
27. The shipped texts are the ones B4's step holds. They are the plugin's starting words: their owner edits them in Tools > Emails, and they are told to the product owner as his to overrule (section 9, item 5).

**The shared parts (4.17).**

28. B1 adds the class `wpcpm-ui-bar` to `assets/css/parts.css`, to the parts spec's 2.9, for a caller to print around a filter and a search; no method is added. `in_place` is not built in this release: no caller passes it and no script reveals it.

**Certificates (4.13).**

29. The one-time step of B24 is replaced by a command, `wp wpcredits track_certificate <track>`, which reads one rule as JSON from standard input and writes it into the live track's stored definition and its published copy, publishing nothing, compiling nothing and leaving the published time unchanged. `--dry-run` writes nothing. It is safe to repeat, so no option marks it done. Its function is in `includes/tracks/class-wpcpm-track-store.php`; its wrapper reaches `includes/class-wpcpm-cli.php` at M4 with `certificate_code`'s. Reason: the three tracks' rules cannot be read off their definitions (none marks a question required, and one's hours target is not its certificate's hours), and no rule, track or column of theirs may be written in the plugin. The controller gives the three rules on the Docker copy before the first rehearsal and on the live site before the dry run of Thursday 24 December (8.1).
30. The command's sentences: "The certificate rule of %s is written. Nothing was published."; "The certificate rule of %s is already as given. Nothing was written."; "The certificate rule of %s was replaced. Nothing was published."; "The rule could not be read. Give it on standard input as JSON with questions and hours."; and for a track that is not live, `certificate_code`'s "There is no live track with that key." A malformed rule: `certificate_shape` "The certificate rule could not be read."; `certificate_question` "The certificate asks for a question this track does not have: %s."; `certificate_hours_number` "The certificate's hours must be a whole number of hours, or empty for none."
31. `WPCPM_Certificate_Codes` gains `unruled(): array`: the keys of live tracks with no certificate rule while one or more enrollments of that track hold an imported code of their own. B25a builds it.
32. `certificate_code` says: `wpcpm_code_track` "There is no live track with that key."; `wpcpm_code_empty` "Type the code on standard input: wp wpcredits certificate_code <track> < code.txt."; `wpcpm_code_seal` "The code was not kept: this site cannot seal it."; a code given as an argument, "The code is read from standard input only, so that it stays out of the shell's history. Nothing was kept."; "The certificate code of %s is kept, sealed." and "The certificate code of %s was replaced, sealed."
33. `for_enrollment()` reads the code from the store by the track's key, and takes the track from `graduation.track`, else from the enrollment: the fill keeps a sealed code for every imported code and no track beside it.
34. B25a's `init()` hooks nothing; B25b adds the hook of `on_changed()`.

**The outside readers (4.19).**

35. `wpcpm_graduates` (B13) reads behind `WPCPM_People::on_site()`: with the setting off, the copies' program rows in one user query; with it on, the enrollments at `graduated` in one query with the caches primed. Its suite pins that neither state reads the other's store.

**Thursday 3 December's tasks of stream A (rulings on `-steps-a2.md`).**

36. In site mode `WPCPM_Track_Publish::verify()` answers the `WP_Error` `wpcpm_track_site_mode`: "The site keeps the students' and mentors' record, so there is nothing to check in Airtable: a track's answers are kept on the site." A site-mode preflight keeps the answer keys the builder's screen reads, with no Airtable finding.
37. The Student Duplicate Finder says in site mode, on its screen, for a scan and for a delete: "The Student Duplicate Finder is retired: the site keeps the students' and mentors' record, and Airtable is no longer read for them." A29b adds that gate to the scan too, so a press of Scan now and a run already scheduled are held.
38. The stamp `wpcpm_student_record_id` is written by step 4's `rebuild_all()` among the accounts' keys and again by step 5's `write_stamps()`. Step 5 then changes none, and its count of 0 is the check that step 4 left none behind.
39. `people_views --rebuild` without `--yes` prints "This rebuilds every view of the students' and mentors' record from the record. Run it again with --yes." With it: "List view: written." or "List view: not written.", "Rosters: %d schools.", "Mentors' lists: %d.", "Accounts' keys: %d.", "Refused: %d accounts.", "Took %s seconds.", then "The views were rebuilt.", each count with its singular through `_n()`.
40. `WPCPM_Roster_Index` gains `write_one( $institution, array $rows ): bool` (A33b): one school's rows written whole, keeping no row for a sync's race, with that school's counts entry; the other schools and the reconciliation are left alone; `''` rewrites the rows of no school. A33b also lets `WPCPM_People_Views::roster_row()` answer an enrollment that has no Students row, which is what kept an enrollment made on the site off every roster.
41. `--stop-after` anywhere but a rehearsal copy answers `wpcpm_people_switch_rehearsal`: "--stop-after is for a rehearsal copy only, so nothing was run."
42. The dry run prints one line for each condition, in order: "%1$d. Met.", or the number and the refusal's sentence. For condition 4 judged by its first half alone (item 21) the line adds " The comparing fill runs only in the real run, at its first step."
43. Until A32a and A32b build steps 2, 3 and 8, each answers `wpcpm_people_switch_step`, "This step of the switch is not built yet, so the switch stopped here.", and stamps nothing; `--abandon` answers the same until A31b builds it. Nobody meets it: the release follows A32b.
44. Step 7 writes the history message "The students' and mentors' record moved to the site."
45. The comparing fill of step 1 does not list files during its read, since that listing writes, and compares where the fill applies. `rebuild_all()` makes the views' one query of accounts by meta key, for those that hold a mentor's list today.

**Thursday 3 December's tasks of stream B (rulings on `-steps-b2.md`).**

46. The two key tests of `WPCPM_Student_Airtable_Row` (`find_by_email()`, `create()`) test a row ID Airtable sends back and run with the setting off only. A41a moves their rows from `$still` to `$not_a_key` in `bin/test-people-keys.php`, with that reason, and changes no code.
47. Students > Registrations in site mode says nothing of Airtable. The state line: "Made an enrollment on the site", with the key. The flashes: "The registration made an enrollment waiting for a decision, and the student is sent the received email."; "The registration waits, and is tried again every hour."; "The registration could not be made into an enrollment. The reason is on it." The introduction: "Students who registered through the form on the site, newest first. A registration becomes a student waiting for a decision on the Students view unless the address is registered already; one that cannot be made waits and is tried again every hour, and after 72 hours shows as Could not be written."
48. A student who registered during the freeze is sent `student-registration-received` once, at step 8, for each registration step 2 made into an enrollment: step 2 sends nothing, and without this the student would hear nothing. A32b builds it with step 8's other sends, under the same rule of never twice and never missed.
49. A41a's other sentences: a key that could not be made, noted on the try, "The site could not make a key for the enrollment. It is tried again within the hour."; `wpcpm_sreg_back`, "Only a registration the site made into an enrollment can go back to waiting." No mark of "not confirmed" is stored: while A41b is not built, A48a draws that line for every `registered` enrollment whose history says it was made from a registration.
50. The form keeps a live track's status, or `not-sure`, and an enrollment keeps a track's key: A41a maps the status to its live track's key and `not-sure` to none. A waiting registration holds its address for `WAIT_HOURS` by the time it was queued.
51. In site mode a move to Pending graduation that is refused when Feedback form 3 is saved is tried once more at `shutdown`. Refused again, it answers `owed` and writes one `enrollment_changed` row on the `system` ground, data `array( 'form3' => 'not moved' )`, with the message "Feedback form 3 was sent, but the move to Pending graduation was refused. Move the student by hand." A44a's checks go in `bin/test-enrollment-graduation.php`, with the feedback save stood in.
52. `settle_kept()` refuses a student with no current enrollment with `wpcpm_grad_kept_none`: "This student has no current enrollment, so Feedback form 3 sent during the move moved nothing. Look at the student on the Students view."
53. A41b, built only on the product owner's yes (section 9, item 3), ships these starting words. Label: "Confirm the address of a student registration, to the student". Subject: "Confirm your address - WordPress Credits Program". Body: "Hi," / "Someone, probably you, registered for the WordPress Credits Program on {site_name} with this address. Confirm it here to send your registration:" / "{confirm_link}" / "The link works until {expires}. If this was not you, you can ignore this email: nothing is kept after that." The page after a good link: "Your address is confirmed. Your registration is sent, and you will hear from us by email." The link is read on the registration form's own page.
54. A41c names an unconfirmed registration "Not confirmed yet" on Students > Registrations, under a filter of its own after "Waiting" and counted in no other state, with the line "The link works until %s." or, once it has ended, "The link ended on %s; this registration is deleted on %s."
55. `roster_pool()` holds one student key test and two institution key tests, not the two and one `bin/test-people-keys.php` pins. B9a changes the student test alone and corrects the pins, naming them in its report.

**Friday 4 and Monday 7 December's tasks of stream A (rulings on `-steps-a3.md`).**

56. `to_enrollment()` refuses while frozen only when it is asked to notify. With `notify` false, which is the switch's step 2 alone, it makes the enrollment while frozen: step 2 runs inside the freeze. A41a gains the check "frozen, with `notify` false, the enrollment is made".
57. Step 2 writes each Feedback form 3 send it settles into `OPT_STEPS['partial'][2]` as it goes, deleted with the step's stamp, so a step killed halfway forgets none and an abandon can hand each back. `steps()` and the Watch card read the whole-number steps only.
58. A registration made during the freeze that is filed as registered already is sent `student-registration-already` once at step 8, as item 48 sends the received email (A32b).
59. Step 2 leaves out a registration held for an Administrator, as the hourly run does. In site mode Write it now makes it later.
60. The stamp of an account changed on the site after the move is `WPCPM_People_Switch::META_KEPT = 'wpcpm_people_kept'`, public, read by both syncs behind `class_exists()` and named in `uninstall.php`.
61. On the way back a sync skips a kept account whole: its active flag, its institution stamp, its mentor's list and its role all stay. One notice names it by its login, `"%s" kept: changed on the site after the move.`, and no count is added to the sync's report.
62. `people_kept` prints one account ID a line, then "Kept accounts: %d." or "No account is kept." `--clear` without `--yes`: "This clears the stamp of every kept account, so the next sync may take a role away. Run it again with --yes." With it: one ID a line, then "Stamps cleared: %d."
63. `off()` puts the registrations back to waiting only after its history row is written; the stamps stay first. A refused row puts the setting back on with no registration moved.
64. The abandon prints "Enrollments removed: %d.", "Registrations back to waiting: %d.", "Feedback form 3 sends handed back: %d.", "The sitting was abandoned and the freeze is lifted."; with nothing to abandon, "There is no sitting to abandon. Nothing was changed.", exit 0. Its history row, "The move was abandoned.", is written last; a refused row answers `wpcpm_people_history` and leaves the steps' option, so a second run redoes each part, each safe to repeat.
65. A save the site does not take in site mode says, on the report, "Your report was not saved just now. Your answers are still in the form below: save it again in a moment.", and on the hours box, "Your hours were not saved just now. They are still in the box: save them again in a moment."
66. A mentor reads a student's earlier track only as that enrollment's own mentor: an active mentor record whose key is the enrollment's `mentor`.
67. Until A37 changes `WPCPM_Mentor_Calls::student_record()` at M4, A34 reads the program row's `record_id` through its own `WPCPM_Student_Report_Form::enrollment_key()`. In site mode the report form matches and stores a team by its name, as the record keeps it. A35b puts "Earlier tracks" under the identity block of "My profile".

**Friday 4 and Monday 7 December's tasks of stream B (rulings on `-steps-b3.md`).**

68. At activation in site mode an account that already holds an inactive mentor record is set back to active with `set_state()`, its `application` patched to the application's post; the outcome is `activated` with `linked` true.
69. While frozen `activate()` and `retry_airtable()` answer the outcome `frozen` with the freeze's sentence, and the queue gains the notice `mapp-frozen`. Two new sentences: "The site could not make a key for the mentor, so the application stays selected. Try again in a minute." and "The mentor record could not be made, so the application stays selected. Try again in a minute."
70. Activation writes `sponsorship` from the three sponsor answers, keyed by the Mentors columns' names, as the fill stores it.
71. The key tests of `rows_by_email()`, `first_record_id()` and the checker's `ajax_promote()` test IDs Airtable sends back: A42b moves their rows to `$not_a_key` and changes no code. In site mode `verify_and_promote()` refuses any key but an application's with 4.8's site-mode sentence.
72. A check refused by `HELD_PER_DAY` writes one row of the institution's history, kind `import_refused` (the kind's name is a constant of the import's own class), the member as actor: "A list check was refused: this member's lists held more than %d students known elsewhere today."
73. In site mode `finish()` writes "Import finished: %1$s created, %2$s held, %3$s failed.", its data holding each held row's line number and reason and no name or address. `announce()` writes no roster row there: A33b's listener does.
74. **A new task, B30 (stream B, 1 slot): the requests of institutions on the record.** Today a student a school's import creates raises a request for an Administrator to give a mentor (`KIND_ADD`), and `WPCPM_Institution_Request` takes a Students record ID alone, so in site mode that request would be refused and nobody would be asked. And 4.15 promises a school that "An Administrator has been told" of a held row, which nothing does. B30 changes `includes/modules/class-wpcpm-institution-request.php` (stream B's from now) so that the student of a request may be an enrollment's key (its two student key tests; the institution's tests stay), has `announce()` raise `KIND_ADD` with the enrollment's key in site mode as it does today, and adds a door of its own, `raise_held( $institution, $batch, $count, $actor_id, $ground = '' )`, for a new kind `held` about a list and not one student: one request for each confirmed list that held one or more rows, drawn on the Requests from institutions card with the school, the count and, for an Administrator alone, each held row's line, name, address and reason, and closed with the card's own controls. With the setting off nothing changes. Suites: `bin/test-institution-request.php`, `bin/test-institution-create.php`, the card's. Mutations: raise a request for a held row to a member's page; raise two for one list; accept an institution's key that is an enrollment's; draw a held row's address to a member. After A40b and A33b (M3). It is built on Thursday 3 December in the 1.5 slots A41b and A41c leave free if the product owner does not ask for them, else on Monday 14 December before M8, with B12c. Its steps are written with the next group of stream B.
75. The import's two new row sentences: "This row's program is not a live track." and "The site could not enroll this student. An Administrator can see why."
76. `WPCPM_People_Accounts` makes a new student's login with a private twin of the students sync's rule, and its suite pins that the two give the same login for six inputs. Its sentences: `wpcpm_accounts_fenced`, also the history message, "The address belongs to an account that cannot be a student's, so no account was given."; `wpcpm_accounts_manager`, "This address belongs to an Administrator's account, so no student account was given."; `wpcpm_accounts_made`, "The student account could not be made. Try again in a minute."
77. A note given with a later graduation day is kept as one more `enrollment_changed` row, data `note`, message "A note was kept with the graduation day." `wpcpm_graduate_day` reads "Choose a day." A school asking for a later day is refused `wpcpm_graduate_past`. While frozen `graduate()` answers the freeze's refusal and `daily()` does nothing.
78. A mentor told of a student by a change made on the site: at most 25 mentors are told in a UTC day. A pair past the ceiling is kept, by its two keys alone, in the option `wpcpm_mentees_owed` (autoload off, swept by the uninstaller), and is told by the daily event of the next day, oldest first, under the same ceiling. No mentor is told twice and none is missed. B23 hands stream A the daily event's line.
79. `people_owed` prints, each count with its singular through `_n()`: "%d registration is waiting or failed. Write it: Students > Registrations, Write it now, or wp wpcredits people_owed --write."; "%d mentor row is owed. On the application's page, press Write the Airtable row again."; "%d graduation is owed. The Students waiting to graduate card says what Airtable lacks for each."; "%d school import is unfinished. On the school's import page, let it finish or cancel it."; "Neither sync is running." or "The %s sync is running."; "The students sync is next due at %s UTC." or "The students sync is not scheduled."; "Nothing is owed to Airtable." In site mode it answers `wpcpm_owed_site_mode`: "The site keeps the students' and mentors' record now, so nothing is owed to Airtable. Nothing was written." After `--write`, a line for each outcome in the same form, as "%d registration written."
80. A42a also changes `includes/modules/class-wpcpm-mentor-application-queue.php`, stream B's, which draws "Write the Airtable row again" and holds both handlers. In site mode activation does not ask Airtable who holds an address. B23 gives `WPCPM_Mentor_Assigned` an `init()` and hands its loader line over; A44b hands over the daily event's three loader lines and the uninstaller's.

**Plugin 1.123.108 merged into this branch (27 November), before the two streams are cut.**

81. The branch now holds plugin 1.123.108 (merge `a8ad97b2`). The steps files were written before it: a line number they give for `class-wpcpm-students-sync.php`, `class-wpcpm-mentors-sync.php`, `class-wpcpm-student-registration-process.php`, `class-wpcpm-student-airtable-row.php`, `class-wpcpm-institution-import.php`, `class-wpcpm-institutions.php` or `includes/tools/class-wpcpm-track-editor.php` may have moved. A task finds its place by the function's name.
82. What that release changed under a task of this plan:
    - `WPCPM_Student_Airtable_Row`: the lookup of an address is `ids_holding()`, behind `find_by_email()` and the new `find_report_by_email()`. Where A41a's steps name the key test of `find_by_email()`, the row of `bin/test-people-keys.php` is `ids_holding`'s (item 46 stands: it moves to `$not_a_key`). The pinned counts of that suite are the merge's: 34 institution rows, 40 of their calls, 85 calls found.
    - Registration with the setting off files an address found on a Students Reports row alone as registered already (`found_on`). A41a leaves that as it is.
    - Both syncs file an address whose Students row and Students Reports row name different schools as a conflict, and the mentors sync asks for the students' institution. The recordings of both syncs with `people_shadow` off were retaken at the merge, each change explained by that release. A28a and A29a take their own recordings from the merged code.
    - A school's enrollment check already has ceilings for each member with the setting off (`MEMBER_CHECKS_PER_HOUR`, `member_too_often`, `member_rows_today`, `member_rows_full`), equal to the school's. A40a builds 4.15's per-member claim in site mode on those, adding none beside them, and adds `HELD_PER_DAY` alone.
    - An approval of a school's application, the Track Builder's Add a question and the institutions import's saved file changed too; no task of this plan touches them.
83. The fill and the syncs do not judge one pair of rows alike in every case, and release 2 changes neither: a Students row that names no school beside a Students Reports row that names one is no conflict for the syncs (the account has no school today) and no disagreement for the fill (the record takes the report row's school, design 3.2), so such a student is on a school's roster after the move and on none before. The controller counts these pairs at release 1's rehearsal and tells the product owner the number before the move.

**Confirmed by the product owner (27 November).**

84. The four points told to him in section 9, item 5 on 27 November stand as written: the starting words of the six Enrollments emails (item 27), a mentor's erasure also blanking the sponsoring company (item 10), the three tracks' certificate rules given by a command (item 29), and the added task B30 (item 74).
