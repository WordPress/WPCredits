# Students and mentors off Airtable, release 1 (the record underneath): Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> **Amended:** section 11, at the end, holds what the first tasks' reviews settled. Where it and sections 4 to 8 differ, section 11 wins. Read it with section 2.

## 1. Header

**Goal.** Release 1 gives the site a record of its own for every student enrollment and every mentor, in WordPress's own tables, filled from Airtable at each sync while Airtable stays in charge. It builds the stores, the states and their moves, the one reader with its two answers, the views computed from the record, the fill and its report of differences, the import's read and the private archive, so that three weeks of shadow fills can find every problem before the switch. Nothing a person meets reads the record yet: the screens, the emails, the freeze and the switch are release 2's.

**Design:** `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md` at commit `4304101c` of branch `feature/people-off-airtable`, approved by the product owner on Thursday 26 November 2026. Cited below as "design" with its section numbers. Groundwork: `.superpowers/sdd/2026-11-20-mentors-students-exit/inventory-and-proposal.md` ("inventory").

**Code base.** The design and the first version of this plan read main at `b090cfde` (1.123.106). Before merge M0 the controller ports two changes to main (plugin 1.123.107, which touches `includes/modules/class-wpcpm-institution-roster-view.php` and its suite, `readme.txt`, the version and the pot; and test tooling: `bin/test-report-images.php`, `bin/test-ui-rig.php`, `bin/ui/copy.sh`) and merges main into stream A. A third change may follow before 8 December (it touches `uninstall.php`, the loader, the Track Builder, mail templates and mentor calls); the controller merges it into stream A the day it lands, and the task then running stops until it is in. The base of this release is main at the port's commit. Every line number this plan gives is `b090cfde`'s: an implementer finds the function by name. Every pinned count this plan quotes (`bin/test-privacy-guard.php`, `bin/test-audit.php`, `bin/test-settings.php`, `bin/test-fixtures.php`, `bin/test-institution-history.php`) is read again on the ported base by the task that changes it. The next free plugin version is 1.123.108 or later, read on the day of the release (section 8).

**What release 1 changes for a person, with every setting as it ships** (design 14.3, word for word): "Settings > Advanced shows the new box of `people_shadow`, "Fill the site's record from Airtable at each sync", off; Students > Sync and Mentors > Sync show one more phase line, "Filling the site's record", in their progress once it is on; the Watch view shows "Students and mentors move" to Administrators. Nothing else."

**The calendar lines of this release** (design 14.5), all times UTC:

| When | Stream A | Stream B |
|---|---|---|
| Friday 27 November | The fixtures built from the controller's read (section 6); release 1 begins | A1, A2 (the keys) |
| Friday 27 November to Friday 4 December | Release 1 built (Monday 30 November, the institutions switch, as half a day); no plugin release from 27 November to 1 December | A7, A8, A18, A11, A12a, A12b, A21 to A23, A20, A19 merged by Friday 4 December (section 3.5); then B1 to B4 (release 2's plan) |
| Friday 4 December | | The owner of the email texts asked of the product owner (D8) |
| Monday 7 December | The whole-branch review, its fix wave, A24; release 2 begins | |
| Tuesday 8 December | Release 1's checks (morning); release 1 released, `people_shadow` off (afternoon) | |
| Wednesday 9 December | Release 1 rehearsal, from a read taken with the released command | |
| Thursday 10 December | `people_shadow` on, on the product owner's word once the rehearsal passed; the first live fill | |
| Weekly from 10 December | `people_import --since-last --dry-run` on live (release 1 writes nothing with it on live: section 5, item 14); the report read; rows fixed in the base | |

The switch is Monday 28 December 2026 from 00:00 UTC and does not move (design 8.5). Nothing in this plan changes it.

**Commit prefix.** Every commit of this release, in both streams, starts `People R1:`. The version is not in the subject; it is read on the day of the release (section 8).

**Tech stack.** WordPress plugin PHP; stand-alone suites run as `php bin/test-<name>.php` from the plugin root; WP-CLI; the plugin's Airtable client (`includes/class-wpcpm-airtable.php`).

## 2. Global constraints (binding every task)

**Work rules.**

- Tests first: write the task's checks, run them and see them fail (red), then build until they pass (green). No pinned check is loosened, removed or skipped. A pin whose number grows because this task adds to a list (a post type, a ground, a setting, a card) is updated to the new number in the same commit, and the reviewer reads that diff line.
- New commits only, never amend, never rebase a pushed or merged commit. Each commit names its files explicitly (`git add <path> <path>`, never `git add -A` or `.`). Subjects start `People R1:`. Each commit ends with a `Co-Authored-By:` line for the model that wrote it.
- Never `git stash`, in any form. No push. No ssh, no Docker, no network, no Airtable, no Slack, no live site: an implementer works in its own worktree only, and never prints the `wpcpm_settings` option.
- An implementer never merges. The controller does every merge of section 3.4.
- An interface in section 4 is frozen. An implementer that finds it cannot build to it stops and reports; it never changes a signature, a name, a code or a shape.
- A suite that needs a class of the other stream before the merge that brings it stands in **the whole class** (a class of that name, with 4's signatures, defined by the suite only when `class_exists()` says it is not loaded), never one method of a loaded class. The follow-up commit of the merge that brings the real class removes the stand-in.
- With every setting as it ships, nothing a person meets changes except the three things the header lists. Every task proves it for what it touches (its "keep working" list).
- The fill, the import and the archive send no email, write nothing to Airtable, and make, adopt or revoke no account and change no role. Each of their suites asserts it: the suite's `wp_mail()` stand-in records no call (as `bin/test-institutions-move.php` keeps `$GLOBALS['mails']` empty), its Airtable stand-in records no create, update or delete, and `wp_insert_user()`, `wp_update_user()`, `WP_User::set_role()`, `add_role()` and `remove_role()` are stood in and never called.
- Nothing is deleted for good: no `wp_delete_post()`, `wp_trash_post()`, `delete_user_meta()` of an account's own keys, or `delete_option()` of anything but the fill's own staging options. A row gone from the base is listed, never removed (design 6.1); removal is the post status `wpcpm_removed`, on an Administrator's command only.
- Storage is WordPress's own tables only (the database connection is latin1, design 4): posts, post meta, options, user meta. No custom table. Every new option is written with autoload off (`update_option( $name, $value, false )` or `add_option( $name, $value, '', 'no' )`).
- **No answer, note or accessibility disclosure is ever kept in an option, with one exception:** the fill's staging options (`wpcpm_people_stage_<table>_<page>` and `wpcpm_people_stage_plan_<n>`) hold the report and feedback answers of one run between ticks, with autoload off, and are deleted when the run ends, when it is canceled, and when `people_shadow` is turned off. A16b's and A17a's suites prove none remains after each of the three.
- **Release 1 reads no `HELD` column and no record comment anywhere**: not the fill, not the import's read, not a saved read file, not the archive. `HELD` (section 4.9) lists accessibility needs, the feedback free text answers and the Notes cells of every table; record comments are not read at all (no switch turns them on in release 1). Rows the archive keeps whole leave the `HELD` columns out. Their handling arrives with release 2, beside the exporter and the eraser (B7, B8): the import's notes and comments, the archive's held columns, the fill's held fields (design 6.1, I11). Every suite of the fill, the import and the archive asserts that no recorded Airtable request names a `HELD` column and that no comment endpoint is called.
- **A certificate code never sits unsealed** in an option, a meta row, a staged plan, a fixture, a test, a report, a commit or a file. Each certificate automation writes one fixed code per track: no fixture, test, report or commit ever holds one (section 6).
- **No column or choice is named by a school.** A track's status and a certificate code column that carry a school's name are found at run time, never written into the code: a track by `WPCPM_Tracks::live()`, a certificate code column by the prefix "certificate code (", compared case-insensitively (two spellings exist).

**Copy rules** (every string a person reads, every guide, the changelog, every comment).

- No em dash and no en dash anywhere: plain hyphens. US English.
- "Administrators" is the role's one name; the other name for the role never appears in a string, a guide or a new comment.
- Full product names: Student Report Card, Mentor Report Card, Institution Dashboard, Administrator Dashboard, Track Builder, Mentor Status Checker, Student Duplicate Finder. The site is "Education Directory".
- No sentence a person reads starts with "Please". Words with a count have a singular and a plural (`_n()`).
- Nothing a person reads links to Airtable: no `airtable.com` address in any output, and a record ID is printed as plain text.
- No real person's name and no real school's or company's name anywhere, fixtures and tests included. Neutral labels only: Student A, Mentor A, School A, Institution 84 (the anonymized cohort name already in `bin/fixtures/students-table-fields.json`); addresses at `example.org` or `example.test`.
- Hours are never a requirement; a track with no hours target has no hours condition anywhere. A mentor is optional; a student with no mentor is normal.
- A path through WordPress menus is written `Settings > Advanced`.

**Screens.** Every screen part is built from the shared parts only (`WPCPM_UI` in `includes/class-wpcpm-ui.php`, `assets/css/parts.css`, `WPCPM_Dashboard_Card`), inside the Administrator Dashboard's frame. Secondary controls stay subtle. Release 1 draws one card (A20) and one settings row (A16a).

**The repository's traps.**

- A new class file under `includes/` needs its `require_once` in `wpcredits-program-manager.php` and in `uninstall.php`; `bin/test-roles.php` fails otherwise. Both files are stream A's (section 3), so stream B's branch carries its new class files without the requires until the merge, and `bin/test-roles.php` is the one suite allowed to fail there (the controller's ruling of 27 November), only with the checks "every class file under includes/ is required by the loader" and "every class the loader requires is required by uninstall.php too", and only naming stream B's own new files. Every other suite passes on both branches.
- Suites pin lists: `bin/test-privacy-guard.php` the private post types, `bin/test-audit.php` the grounds, `bin/test-institution-history.php` the institution kinds (it scans only `WPCPM_Institution_Audit::record(` and `::record_lead(`), `bin/test-settings.php` each scope's keys, `bin/test-fixtures.php` every column the plugin names, `bin/test-cli.php` that each command's examples name it, `bin/test-administrators-dashboard.php` the Watch view's cards, `bin/test-uninstall.php` what uninstall removes.
- 33 suites require the students sync or the mentors dashboard on their own. A door added to one of their getters must work when `WPCPM_People` is not loaded (A9).
- `uninstall.php` sweeps options by a fixed list of prefixes (`uninstall.php:396`), not every `wpcpm_` option; a new prefix is added to that list (A3).
- Guides are built: edit `docs/sections/*.md`, then `php bin/build-docs.php` twice (the second run changes nothing).
- A version bump is everywhere: the plugin header `Version`, `WPCPM_VERSION`, `readme.txt`'s `Stable tag` and its changelog entry, then `bash bin/make-pot.sh`.

**The checks every task runs before it reports**, from the worktree's root, each with its output read:

1. The suites the task wrote or touched, and the suites in its "keep working" list, one by one: `php bin/test-<name>.php`.
2. The whole battery: `for f in bin/test-*.php; do php "$f" >/dev/null 2>&1 || echo "FAIL $f"; done` (nothing printed; on stream B's branch, at most `FAIL bin/test-roles.php` for the reason above, with its failing lines quoted in the report).
3. `php bin/check-references.php`
4. `php bin/check-spelling.php`
5. `PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH" bash bin/check-standards.sh` (0 errors)
6. When a screen changed (A16a's settings row, A20's card): `WPCPM_THEME_DIR="$HOME/GitHub/wpcredits-theme" php bin/test-ui-layout.php`
7. `grep -rnP '\x{2014}|\x{2013}' <every file the task changed>` finds nothing.

A task's report holds: its commits, each check's result, every file it created or changed, and, for a stream B task, the hand-over lines of section 3.2 (the requires, the inits, the uninstall calls, the privacy guard line, the CLI wrapper) written out in full.

## 3. The two streams

### 3.1 Branches and worktrees

- **Stream A:** branch `feature/people-off-airtable`, worktree `~/GitHub/wpcredits-program-manager/.worktrees/people-off-airtable`. The enrollments and their states, the reader, the fill, the syncs' phases, the commands, the shared files, the guides and the version.
- **Stream B:** branch `feature/people-off-airtable-b`, worktree `~/GitHub/wpcredits-program-manager/.worktrees/people-off-airtable-b`, cut by the controller from the commit that holds this fixed plan. For release 1: the keys (A1, A2), the mentor records (A7), the person notes (A8), the files (A18), the views (A11, A12a, A12b), the import and the archive (A21 to A23), the report (A19) and the Watch card (A20), each in a class and a suite of its own. A11, A12 (cut into A12a and A12b), A19 and A20 move to stream B by this plan, under design 14.6's own rule ("stream B takes A's tasks that still sit in classes of their own"), because stream A's days do not hold them (3.5). Stream B's outside-repository tasks (B14, B16, B17, B19, B22) use their own repositories' worktrees, none in release 1.

### 3.2 One owner per shared file

From design 14.2, closed for release 1 where the design leaves it open:

| Shared file | Owner in release 1 | How the other stream's change reaches it |
|---|---|---|
| `wpcredits-program-manager.php` (the requires and `wpcpm_bootstrap()`'s inits) and `uninstall.php` | A | Each B task's report lists its `require_once` lines, its `::init()` call and its `::delete_all()` call; A writes them in the merge's follow-up commit, the same day |
| `includes/class-wpcpm-privacy-guard.php` and `bin/test-privacy-guard.php` | A | A7's `wpcpm_mentor_rec` and A8's `wpcpm_person_note`, written by A at merge M3 (nine types then) |
| `includes/class-wpcpm-cli.php` and `bin/test-cli.php` | A | A22 and A19 each hand over a two-line wrapper (`people_import` calls `WPCPM_People_Move::command()`, `people_parity` calls `WPCPM_People_Parity::command()`); A pastes them at M4 and M6 |
| `bin/test-roles.php`, `bin/test-uninstall.php` | A | Run green by A after each merge's follow-up commit |
| `bin/test-fixtures.php` | A | Pins `WPCPM_People_Fill::COLUMNS` and `::HELD` only. Stream B's column constants are pinned by B's own suites, each reading the fixture JSON itself |
| `bin/fixtures/*.json`, `bin/refused-strings.php` | A (F0) | B reads them after merge M0 |
| `includes/class-wpcpm-roster-index.php`, `bin/test-roster-index.php` | B (A12b) | Not touched by A in release 1 |
| `includes/modules/class-wpcpm-administrators-dashboard.php`, `bin/test-administrators-dashboard.php` | B (A20) | Not touched by A in release 1; back to A after M6, for release 2's screens |
| `includes/modules/class-wpcpm-institutions-move.php` | B (A21 only: two helpers made public, no behavior change) | Not touched by A in release 1 |
| `includes/modules/class-wpcpm-students-sync.php`, `includes/modules/class-wpcpm-mentors-sync.php`, `includes/modules/class-wpcpm-mentors-dashboard.php` | A (A9, A13, A16a, A16b, A17a) | Not touched by B in release 1 |
| `readme.txt`, the version, the pot, `docs/sections/*.md` | A (A24) | B's changelog lines and guide notes in its reports |
| `mail/class-wpcpm-mail-catalog.php`, `mail/templates/enrollments.php` | B (B3, B4, release 2) | Not touched in release 1 |

### 3.3 Every task's files, checked against the other stream

| Task | Stream | Creates | Changes |
|---|---|---|---|
| F0 | A | `bin/fixtures/lessons-table-fields.json`, `bin/fixtures/archive-tables-fields.json`, `bin/fixtures/people-automations.json` | `bin/fixtures/students-table-fields.json`, `reports-table-fields.json`, `feedback-table-fields.json`, `mentors-table-fields.json`, `bin/test-fixtures.php` (counts only), `bin/refused-strings.php` (when a new real name is found) |
| A5 | A | `includes/modules/class-wpcpm-enrollment-states.php`, `bin/test-enrollment-states.php` | loader, `uninstall.php` |
| A13 | A | `includes/modules/class-wpcpm-people-fill.php`, `bin/test-people-fill.php` | loader, `uninstall.php`, `includes/modules/class-wpcpm-students-sync.php` (two visibilities), `bin/test-fixtures.php` |
| A3 | A | `includes/modules/class-wpcpm-enrollments.php`, `bin/test-enrollments.php` | loader, `uninstall.php` (require, call, two sweep prefixes), `includes/class-wpcpm-privacy-guard.php`, `bin/test-privacy-guard.php`, `bin/test-uninstall.php` |
| A9 | A | `includes/modules/class-wpcpm-people.php`, `bin/test-people-reader.php` | loader, `uninstall.php`, `class-wpcpm-students-sync.php`, `includes/modules/class-wpcpm-mentors-dashboard.php` |
| A4 | A | | `class-wpcpm-enrollments.php`, `bin/test-enrollments.php` |
| A6 | A | | `class-wpcpm-enrollment-states.php`, `class-wpcpm-enrollments.php`, `includes/modules/class-wpcpm-institution-audit.php`, `bin/test-enrollment-states.php`, `bin/test-enrollments.php`, `bin/test-audit.php` |
| A14a | A | | `class-wpcpm-people-fill.php`, `bin/test-people-fill.php` |
| A14b | A | | `class-wpcpm-people-fill.php`, `bin/test-people-fill.php`, `bin/test-fixtures.php` |
| A10 | A | | `class-wpcpm-people.php`, `bin/test-people-reader.php` |
| A15a | A | | `class-wpcpm-people-fill.php`, `class-wpcpm-enrollments.php`, `bin/test-people-fill.php`, `bin/test-enrollments.php` |
| A15b | A | | `class-wpcpm-people-fill.php`, `bin/test-people-fill.php` |
| A16a | A | | `class-wpcpm-students-sync.php`, `includes/class-wpcpm-settings.php`, `includes/class-wpcpm-settings-screen.php`, `bin/test-students-sync.php`, `bin/test-settings.php` |
| A16b | A | | `class-wpcpm-students-sync.php`, `class-wpcpm-people-fill.php`, `bin/test-students-sync.php`, `bin/test-people-fill.php` |
| A17a | A | | `class-wpcpm-mentors-sync.php`, `class-wpcpm-people-fill.php`, `bin/test-mentors-sync.php`, `bin/test-people-fill.php` |
| A17b | A | | `class-wpcpm-people-fill.php`, `includes/class-wpcpm-cli.php`, `bin/test-people-fill.php`, `bin/test-cli.php` |
| A24 | A | | `docs/sections/31-admin-settings.md`, `docs/sections/34-admin-operations.md`, `docs/sections/66-admin-where-it-stands.md`, `docs/administrators.md` (built), `wpcredits-program-manager.php`, `readme.txt`, `languages/wpcredits-program-manager.pot` |
| A1 | B | `includes/modules/class-wpcpm-people-keys.php`, `bin/test-people-keys.php` | |
| A2 | B | | `bin/test-people-keys.php` |
| A7 | B | `includes/modules/class-wpcpm-mentor-records.php`, `bin/test-mentor-records.php` | |
| A8 | B | `includes/modules/class-wpcpm-person-notes.php`, `bin/test-person-notes.php` | |
| A18 | B | `includes/modules/class-wpcpm-people-files.php`, `bin/test-people-files.php` | |
| A11 | B | `includes/modules/class-wpcpm-people-views.php`, `bin/test-people-views.php` | |
| A12a | B | | `class-wpcpm-people-views.php`, `bin/test-people-views.php` |
| A12b | B | | `includes/class-wpcpm-roster-index.php`, `bin/test-roster-index.php`, `bin/test-people-keys.php` (its rows) |
| A21 | B | `includes/modules/class-wpcpm-people-move.php`, `bin/test-people-move.php` | `includes/modules/class-wpcpm-institutions-move.php` (two helpers public) |
| A22 | B | | `class-wpcpm-people-move.php`, `bin/test-people-move.php` |
| A23 | B | | `class-wpcpm-people-move.php`, `bin/test-people-move.php` |
| A20 | B | `includes/modules/class-wpcpm-people-move-card.php`, `bin/test-people-move-card.php` | `includes/modules/class-wpcpm-administrators-dashboard.php`, `bin/test-administrators-dashboard.php` |
| A19 | B | `includes/modules/class-wpcpm-people-parity.php`, `bin/test-people-parity.php` | |

No file is in both streams' lists (`bin/test-people-keys.php` is B's alone: A2 writes it, A12b lowers its rows; design 3.9's entries for A9 and A10 hold no key test at the base, section 5, item 18). The only files both streams need are the loader, `uninstall.php`, the privacy guard and the CLI, and those are A's alone, reached by hand-over (3.2).

### 3.4 Hand-overs, as dated merges (the controller's)

The controller accepted M0 to M5 on 27 November; the fix rounds move M2 to 13:00 (after A4, for A12a), M3 to 13:00 (after A12a) and add M6 for the two tasks that moved to stream B. Every merge is `git merge --no-ff`, done by the controller in the receiving worktree, after the giving branch's suites pass there. An implementer never merges.

| Merge | When (UTC, 2026) | What | From, into | Checked how |
|---|---|---|---|---|
| M0 | Friday 27 November, once A13 is committed | Whatever stream A holds then: the ported base (section 1), F0's commit and A13 (with A5 if it is done) | A into B | `php bin/test-fixtures.php` and the battery on B's worktree |
| M1 | Monday 30 November, 09:00 | A1, A2 | B into A | On A's worktree: `php bin/test-people-keys.php`; A's follow-up commit adds the require of `class-wpcpm-people-keys.php` to the loader and `uninstall.php`; then the whole battery green, `bin/test-roles.php` included |
| M2 | Tuesday 1 December, 13:00 | A5, A13, A3, A4, and A9 if it is done (A's commits since M0) | A into B | On B's worktree: the battery (only `bin/test-roles.php` may fail, for B's own files) |
| M3 | Wednesday 2 December, 13:00 | A7, A8, A18, A12b, A11, A12a | B into A | On A's worktree: the six suites; A's follow-up commit adds the requires, the inits (`WPCPM_Mentor_Records::init()`, `WPCPM_Person_Notes::init()` in `wpcpm_bootstrap()`), the uninstall calls (`::delete_all()` of both), the two post types in `WPCPM_Privacy_Guard::private_post_types()` and its pin (nine types); then the whole battery green |
| M4 | Thursday 3 December, 09:00 | A21, A22, A23 | B into A | On A's worktree: `php bin/test-people-move.php`; A's follow-up commit adds the require and pastes the `people_import` wrapper into `class-wpcpm-cli.php`, and `bin/test-cli.php`'s line; then the whole battery green |
| M5 | Thursday 3 December, 18:00 | Everything on A since M2, B's work included | A into B | On B's worktree: the whole battery green (B now has the requires); B's follow-up commit removes its whole-class stand-ins of `WPCPM_People_Fill` and `WPCPM_People` |
| M6 | Friday 4 December, 13:00 | A20, A19 | B into A | On A's worktree: the two suites; A's follow-up commit adds the requires, pastes the `people_parity` wrapper (a quarter slot); then the whole battery green |

If a merge conflicts, the controller stops and resolves it in the plan's spirit (each file has one owner), never by taking both sides of a file two committers changed. A conflict means a task broke section 3.3: the task is reopened.

### 3.5 Build order and days

Sizes are counted at the institutions' pace, as design 14.6 counts them: about three tasks a working day, each a third of a day of building with its checks. Monday 30 November is half a day for stream A.

| Day (2026) | Stream A | Stream B |
|---|---|---|
| Friday 27 November | F0 (a quarter day: the read is done); A5; A13 | A1; A2 |
| Monday 30 November (half day for A) | M1; A3 | A7; A8; A18 |
| Tuesday 1 December | A4; M2 at 13:00; A9; A6 | A12b and A21 (morning, needing only B's own work and A13's `COLUMNS`, on B since M0); after M2: A11 |
| Wednesday 2 December | A14a; A14b; M3 at 13:00; A10 | A12a (morning); A22; A23 |
| Thursday 3 December | M4 at 09:00; A15a; A15b; A16a; M5 at 18:00 | A20; release 2's B1 |
| Friday 4 December | A16b; A17a; A17b; M6 at 13:00 and its follow-up (to the end of the day) | A19 (morning, after M5); release 2's B2 |
| Monday 7 December | The whole-branch review (morning, on the head as M6's follow-up left it); its fix wave; A24 and its short review of the guides and the changelog (section 8, steps 1 and 2) | release 2's B3, B4 |
| Tuesday 8 December | The release checks (morning, section 8, step 3); the release, on the product owner's yes (afternoon, step 4) | |
| Wednesday 9 December | The release 1 rehearsal (step 5) | |
| Thursday 10 December | `people_shadow` on, on the product owner's word | |

Built in this order, not in number order: A13 and A5 are pure and need nothing; A9 needs nothing of B's; A12b needs only the keys (B's own A1); A21 needs only A13's `COLUMNS` (M0) and stands in the whole fill class; A11 needs A3 (M2); A12a needs A4's `by_person()` and `current_of()` and A5's words (M2 at 13:00); A10 reads through A11's and A12a's builders (M3); A15a needs A7, A11 and A18 (M3); A20 needs nothing of A's (it renders arrays); A19 needs A10's record branch and A15's fill (M5). Stream A holds 16 tasks and F0 to Friday 4 December (16 slots and a quarter day in 5.5 days, M6's follow-up a quarter slot) and A24 on Monday 7 December; stream B holds 13 release 1 tasks in 6 days and starts release 2 on Thursday 3 December, one day later than the design's calendar, inside its spare days (design 14.6: about 5).

**If the days do not hold.** What is left to give is Friday 4 December's end and Monday 7 December: if stream A's Friday runs over, its last task (A17b) or M6's follow-up finishes on Monday 7 December before the review begins; if the review or its fix wave runs past Monday, the checks run on Tuesday 8 December as late as noon and the release that afternoon; if the release cannot be on Tuesday 8 December, it goes on Wednesday 9 December morning and the rehearsal that afternoon, so `people_shadow` still goes on on Thursday 10 December. The days this costs release 2 are absorbed by the design's slip list from item 4 onward (B19 first), never by the date. No release 1 task is on the slip list: each is "never cut" (design 14.7). Past Tuesday 8 December, the controller tells the product owner the same day, and the release 1 rehearsal moves with it (risk 8).

## 4. Interfaces, frozen before the build

Every name below is **new** unless a path is given for it. "Closed by the plan" marks a choice the design leaves open.

### 4.1 Settings, options, post types, statuses, meta, hooks, locks, commands

- **Setting** `people_shadow`, boolean, default `false`, in `WPCPM_Settings::defaults()`, in `scopes()['advanced']` after `institutions_on_site`, and in the boolean flags list of `WPCPM_Settings` (the `foreach` near `includes/class-wpcpm-settings.php:1091`). Read with `WPCPM_Settings::get_value( 'people_shadow', false )`. (A16a)
- **Setting** `people_on_site` is release 2's (A25). In release 1 `WPCPM_People::on_site()` reads `WPCPM_Settings::get_value( 'people_on_site', false )`, which is `false` on every site because nothing registers or writes it.
- **Options**, all autoload off: `wpcpm_people_list` (A11); `wpcpm_people_stage_<table>_<page>` with `<table>` one of `students`, `reports`, `feedback`, `mentors` and `<page>` from 1 (A16b, A17a); `wpcpm_people_stage_plan_<n>` (the plan in chunks of 100 enrollments between ticks, closed by the plan); `wpcpm_people_fill_runs` (the last 20 fills' facts, closed by the plan: the design names no option for them); `wpcpm_people_parity` (A19); `wpcpm_people_files` (A18); `wpcpm_people_import_seen` (A22: each row's hash at the import's last run, for `--since-last`; closed by the plan). The staging options are section 2's one exception. Every name starts `wpcpm_people_`, a prefix A3 adds to `uninstall.php`'s sweep list (`uninstall.php:396`).
- **Post types**, all private (`public` false, `show_ui` false, `show_in_rest` false, `exclude_from_search` true, `publicly_queryable` false, `query_var` false, `rewrite` false, `capability_type` a pair of their own, `map_meta_cap` true), written at post status `private`: `wpcpm_enrollment` (A3), `wpcpm_mentor_rec` (A7), `wpcpm_person_note` (A8). The post title is the key alone, never a name (closed by the plan). **Every query of these types names its statuses**: `array( 'private' )` for the readers, `array( 'private', WPCPM_People_Keys::STATUS_REMOVED )` for the `$with_removed` lookups and for `delete_all()`; never `'any'`, which leaves out a status registered with `exclude_from_search` true.
- **Post status** `wpcpm_removed` (`WPCPM_People_Keys::STATUS_REMOVED`), registered by `WPCPM_Enrollments::register_post_status()` on `init` with `public` false, `internal` true, `exclude_from_search` true, `show_in_admin_all_list` false, `show_in_admin_status_list` false. WordPress's trash schedule never touches it (it is not `trash`). (A3)
- **Meta keys of an enrollment**, exactly design 3.2's: `_wpcpm_enr_key`, `_wpcpm_enr_name`, `_wpcpm_enr_email`, `_wpcpm_enr_username`, `_wpcpm_enr_track`, `_wpcpm_enr_status`, `_wpcpm_enr_state`, `_wpcpm_enr_current`, `_wpcpm_enr_closed_from`, `_wpcpm_enr_reason`, `_wpcpm_enr_institution`, `_wpcpm_enr_mentor`, `_wpcpm_enr_tutor`, `_wpcpm_enr_start`, `_wpcpm_enr_end`, `_wpcpm_enr_hours`, `_wpcpm_enr_answers`, `_wpcpm_enr_files`, `_wpcpm_enr_edited`, `_wpcpm_enr_registration`, `_wpcpm_enr_access`, `_wpcpm_enr_graduation`, `_wpcpm_enr_graduates_on`, `_wpcpm_enr_alumni`, `_wpcpm_enr_feedback`, `_wpcpm_enr_help_desk`, `_wpcpm_enr_mailed`, `_wpcpm_enr_airtable`, `_wpcpm_enr_source`. Two shapes closed by the plan: `_wpcpm_enr_email` is stored trimmed and lowercased (the one comparison the design uses); `_wpcpm_enr_airtable` is one meta key with one row per Airtable ID, each value `students:<rec>`, `reports:<rec>` or `feedback:<rec>` (added with `add_post_meta( $id, $key, $value, false )`), so `find_by_key()` finds an old Students ID with a plain meta query. `_wpcpm_enr_access` is never written in release 1. `_wpcpm_enr_graduation` holds the graduation date, the day the code was given and the code **sealed** (`WPCPM_Secret::seal_for_option()`), never the code in the clear.
- **Meta keys of a mentor record**, design 3.5's: `_wpcpm_mrec_key`, `_wpcpm_mrec_state`, `_wpcpm_mrec_name`, `_wpcpm_mrec_email` (lowercased, as above), `_wpcpm_mrec_profile`, `_wpcpm_mrec_country`, `_wpcpm_mrec_languages`, `_wpcpm_mrec_expertise`, `_wpcpm_mrec_sponsorship`, `_wpcpm_mrec_hours`, `_wpcpm_mrec_answers`, `_wpcpm_mrec_application`, `_wpcpm_mrec_help_desk`, `_wpcpm_mrec_since`, `_wpcpm_mrec_airtable`; plus `_wpcpm_mrec_source` (the fill's hash, as an enrollment's; closed by the plan).
- **Meta keys of a person note:** `_wpcpm_pnote_for`, `_wpcpm_pnote_author`, `_wpcpm_pnote_author_name`, `_wpcpm_pnote_source`, `_wpcpm_pnote_text` (closed by the plan: the shape of `WPCPM_Institution_Talk_Notes`' `_wpcpm_inote_*`).
- **Meta key of an imported application:** `_wpcpm_mapp_people_import` (the Mentors row's record ID, written by A22; closed by the plan). It is the import's own: `WPCPM_Mentor_Application::META_AIRTABLE` (`_wpcpm_mapp_airtable`) stays the activation's (`includes/modules/class-wpcpm-mentor-activation.php:493`, `:547`, `:714`).
- **Audit keys and writers** on `WPCPM_Institution_Audit` (`includes/modules/class-wpcpm-institution-audit.php`), A6:
  - `const META_ENROLLMENT = '_wpcpm_log_enrollment'; const META_MENTOR_REC = '_wpcpm_log_mentor_rec'; const GROUND_STUDENT = 'student';`
  - kinds `KIND_ENROLLMENT_MOVED = 'enrollment_moved'`, `KIND_ENROLLMENT_CHANGED = 'enrollment_changed'`, `KIND_ENROLLMENT_FILLED = 'enrollment_filled'`, `KIND_ENROLLMENT_IMPORTED = 'enrollment_imported'`, `KIND_MENTOR_REC_CHANGED = 'mentor_rec_changed'`, `KIND_PEOPLE_FROZEN = 'people_frozen'`, `KIND_PEOPLE_MOVED = 'people_moved'`.
  - `public static function record_enrollment( array $entry ); // int post ID | WP_Error` with `$entry`: `kind`, `enrollment` (an enrollment key), `subject` (string), `actor` (int, 0 for the system), `ground`, `evidence`, `message`, `data` (array, no prose). Refusal `wpcpm_audit_enrollment` "An audit row needs the enrollment it is about."
  - `public static function record_mentor_rec( array $entry ); // int | WP_Error` with `mentor_rec` (a mentor key) in place of `enrollment`. Refusal `wpcpm_audit_mentor_rec` "An audit row needs the mentor record it is about."
  - `public static function entries_for_enrollment( $key, $limit = 50 ): array` and `public static function entries_for_mentor_rec( $key, $limit = 50 ): array`, each the rows `entries_for()` returns, newest first.
  - **Evidence** (closed by the plan): `write()` refuses a row with no evidence (`:480`). Both writers set `evidence` to `EVIDENCE_LIVE` when the entry gives none: a move and a patch are made on the record read under the lock, and a fill row on the read of that run.
  - `entries_on()` gains two branches beside `META_LEAD` and `META_TUTOR`: `META_ENROLLMENT` accepts a key `WPCPM_People_Keys::is_enrollment_key()` accepts, `META_MENTOR_REC` one `::is_mentor_key()` accepts, each through `class_exists( 'WPCPM_People_Keys' )` with a literal copy of 4.2's pattern as the fallback, as the class guards `WPCPM_Sponsors_Index` (`:700`).
  - `grounds()` is `manager, member, tutor, system, student` (appended). Two existing callers accept any ground `grounds()` lists: `WPCPM_Institution_Request` (`includes/modules/class-wpcpm-institution-request.php:2213`) and `WPCPM_Institution_Details` (`includes/modules/class-wpcpm-institution-details.php:390`); their grounds come from `WPCPM_Institution_Policy`, which never gives `student`, and A6's source check pins that no file `includes/modules/class-wpcpm-institution-*.php` holds the token `GROUND_STUDENT` or matches `/'ground'\s*=>\s*'student'/` (`'student'` stays a subject type there, as in `class-wpcpm-institution-policy.php:178` and `:204`, which the check does not read as a ground).
- **Actions:**
  - `wpcpm_enrollment_moved`, fired by `WPCPM_Enrollment_States::move()` once per move made: `do_action( 'wpcpm_enrollment_moved', string $key, string $from, string $to, int $actor )`. (A6)
  - `wpcpm_enrollment_changed`, fired by `WPCPM_Enrollments::patch()` once per patch that changed a field: `do_action( 'wpcpm_enrollment_changed', string $key, array $changes, int $actor )`, `$changes` field name => `array( 'from' => mixed, 'to' => mixed )`. (A4)
  - Neither fires for the fill (`WPCPM_Enrollments::fill()`), so no view, email or account reacts to a fill (closed by the plan; A15a's test).
  - No filter is added in release 1.
- **Locks** (`WPCPM_Lock`, `includes/class-wpcpm-lock.php`, not re-entrant): the person's lock `wpcpm_person_<user ID>`, or `wpcpm_person_` and the first 32 hex characters of `sha256( strtolower( trim( $email ) ) )` for a person with no account, held 30 seconds (A4); the fill's lock `wpcpm_people_fill`, held 120 seconds and extended each slice (A15b). `wpcpm_person_` (`WPCPM_Enrollments::LOCK_PREFIX`) is added to `uninstall.php`'s sweep list by A3; `wpcpm_people_fill` is swept by the `wpcpm_people_` prefix.
- **Commands** (`WPCPM_CLI`, `includes/class-wpcpm-cli.php`, all A's file): `wp wpcredits people_fill [--remove=<key>] [--yes]` (A17b); `wp wpcredits people_parity [--counts]` (A19's logic, A's wrapper at M6); `wp wpcredits people_import [--dry-run] [--since-last] [--files] [--save=<file>] [--from=<file>] [--archive=<file>] [--part=<n>] [--yes]` (A21 to A23's logic, A's wrapper at M4). `--skip-comments` and `--comments-only` (design 7) are release 2's: release 1 reads no comment (section 2). No cron is added in release 1.
- **Sync phase** `record`, after the students sync's `provision` and after the mentors sync's `assign`, present in each sync's `phases()` only while `people_shadow` is on, label "Filling the site's record". (A16a, A17a)

### 4.2 `WPCPM_People_Keys` (stream B, A1), `includes/modules/class-wpcpm-people-keys.php`

```php
final class WPCPM_People_Keys {
	const ENROLLMENT_PATTERN = '/^(rec|enr)[A-Za-z0-9]{14}\z/';
	const MENTOR_PATTERN     = '/^(rec|mnt)[A-Za-z0-9]{14}\z/';
	const SITE_PATTERN       = '/^(enr|mnt)[A-Za-z0-9]{14}\z/';
	const STATUS_REMOVED     = 'wpcpm_removed'; // closed by the plan: the status's one name, in the class both streams load first
	public static function is_enrollment_key( $value ): bool;
	public static function is_mentor_key( $value ): bool;
	public static function is_site_key( $value ): bool;
	public static function mint_enrollment(): string; // 'enr' and 14 random base-62 characters (random_int)
	public static function mint_mentor(): string;     // 'mnt' and 14
}
```

A value that is not a string is no key. No method writes anything. Minting does not check for a clash (a 62^14 space); the writer that stores a minted key refuses a key already held (`wpcpm_enr_exists`).

### 4.3 `WPCPM_Enrollment_States` (A5, A6), `includes/modules/class-wpcpm-enrollment-states.php`

```php
final class WPCPM_Enrollment_States {
	const REGISTERED = 'registered'; const ENROLLED = 'enrolled'; const PAUSED = 'paused';
	const PENDING = 'pending'; const GRADUATED = 'graduated'; const DROPPED_OUT = 'dropped_out';
	const NOT_MOVING_FORWARD = 'not_moving_forward'; const FAILED = 'failed'; const SPAM = 'spam';
	const ARCHIVED = 'archived'; // Duplicated: not a state; makes no enrollment
	public static function states(): array;          // key => array( 'words' => string, 'tone' => string, 'current' => bool, 'airtable' => string ), design 3.3's order
	public static function words( $state ): string;  // '' for an unknown state
	public static function tone( $state ): string;   // 'amber' | 'green' | 'red' | '' (neutral), as WPCPM_UI::tag() takes it
	public static function is_current( $state ): bool;
	public static function current_states(): array;  // registered, enrolled, paused, pending
	public static function closed_states(): array;   // graduated, dropped_out, not_moving_forward, failed, spam
	public static function from_airtable( $status, array $track_statuses ): string; // a state key, ARCHIVED, or '' when no state holds it
	public static function airtable_words( $state, $track_status = '' ): string;
	public static function allowed( $from, $to, $ground ): bool;
	public static function moves_from( $from, $ground ): array;
	public static function move( $key, $to, array $args = array() ); // true|WP_Error (A6)
}
```

- `states()`: `registered` "Waiting for a decision", amber, current, airtable ''; `enrolled` "Enrolled", green, current, airtable '' (the track's own status is passed to `airtable_words()`); `paused` "Paused", neutral, current, "Paused"; `pending` "Pending graduation", amber, current, "Pending graduation"; `graduated` "Graduated", neutral, closed, "Graduate"; `dropped_out` "Dropped out", neutral, closed, "Dropped out"; `not_moving_forward` "Not continuing", neutral, closed, "Not moving forward"; `failed` "Did not complete", neutral, closed, "Fail"; `spam` "Spam", red, closed, "SPAM". The words are translated strings.
- `from_airtable()`: '' and "Interested" are `registered`; a status in `$track_statuses` (the caller passes the keys of `WPCPM_Tracks::live()`, `includes/tracks/class-wpcpm-tracks.php:143`) and "In Sensei Self-onboarding" are `enrolled`; "Paused", "Pending graduation", "Graduate", "Dropped out", "Not moving forward", "Fail", "SPAM" map as above; "Duplicated" is `ARCHIVED`; anything else, a cohort's name among them, is ''. Status words are compared trimmed and case-sensitive, as the base sends them.
- `airtable_words( 'enrolled', $track_status )` is `$track_status`; for a closed state, its fixed words; for `registered`, ''.
- `allowed()` and `moves_from()` hold design 3.3's table, with grounds the audit's: `manager` makes every listed move; `student` only `enrolled` to `pending`; `member` only `enrolled` to `dropped_out` and `enrolled` to `graduated` (the caller asks `WPCPM_Institution_Students::graduation_offered()` first, as today); `system` makes every move `manager` makes (closed by the plan: the switch's step 2 and the daily graduation cron of release 2 move on the system ground).
- **Reopen** (design 3.3's last row): `allowed( $closed, $current, $ground )` is true for any closed state to any current state on `manager` and `system`, since `allowed()` cannot know the enrollment's `closed_from`; `moves_from( $closed, 'manager' )` is the four current states in `current_states()`' order; `move()` narrows it: a move from a closed state is refused unless `$to` equals the enrollment's `_wpcpm_enr_closed_from`.
- `move( $key, $to, $args )`, `$args`: `actor` (int, 0 for the system), `ground` (string), `reason` (string, required to `dropped_out`), `note` (string, kept in the history row only). It takes the person's lock itself (`WPCPM_Enrollments::with_lock()`), reads the enrollment again under it, refuses a move `allowed()` refuses for the state read there (and a Reopen to anything but `closed_from`), writes `_wpcpm_enr_state`, writes or deletes `_wpcpm_enr_current`, writes `_wpcpm_enr_closed_from` (the state left, when moving to a closed state) or deletes it (on Reopen), writes `_wpcpm_enr_reason` (to `dropped_out`), writes one history row, releases the lock, then fires `wpcpm_enrollment_moved`. Errors: `wpcpm_enr_unknown` "The enrollment was not found."; `wpcpm_move_refused` "This enrollment cannot move from %1$s to %2$s." (the two states' words); `wpcpm_move_reason` "Choose a reason."; `wpcpm_move_reopen` "This student already has a current enrollment. Close it first, or change its track." (the design's sentence of 3.3); `wpcpm_move_ground` "That change is not yours to make."; `wpcpm_person_locked` (4.4). The sentences other than the design's are closed by the plan.

### 4.4 `WPCPM_Enrollments` (A3, A4, A6, A15a), `includes/modules/class-wpcpm-enrollments.php`

```php
final class WPCPM_Enrollments {
	const POST_TYPE   = 'wpcpm_enrollment';
	const META_KEY    = '_wpcpm_enr_key'; // ... one constant per meta key of 4.1, META_<FIELD> in upper case
	const FIELDS      = array( /* field name => meta key */ ); // field names: key, name, email, username, track, status, state, current, closed_from, reason, institution, mentor, tutor, start, end, hours, answers, files, edited, registration, access, graduation, graduates_on, alumni, feedback, help_desk, mailed, airtable, source
	const LOCK_PREFIX = 'wpcpm_person_';
	const LOCK_TTL    = 30;
	const READ_STATUSES = array( 'private' );
	const ALL_STATUSES  = array( 'private', 'wpcpm_removed' ); // WPCPM_People_Keys::STATUS_REMOVED
	public static function init(): void;                  // hooks register_post_type() and register_post_status() on init
	public static function register_post_type(): void;
	public static function register_post_status(): void;
	public static function insert( array $fields, $actor = 0 );       // int post ID | WP_Error
	public static function get( $post_id ): ?array;
	public static function find_by_key( $key, $with_removed = false ): int; // post ID, 0 for none
	public static function by_person( $user_id ): array;  // post IDs, by start date ascending, then post ID
	public static function by_email( $email ): array;     // post IDs of enrollments held by this address with no account (post_author 0)
	public static function current_of( $user_id, $email = '' ): int;
	public static function lock_name( $user_id, $email = '' ): string;
	public static function with_lock( $user_id, $email, callable $work );   // what $work returns | WP_Error wpcpm_person_locked
	public static function patch( $post_id, array $changes, $actor, $ground ); // array field => array( from, to ) | WP_Error
	public static function fill( array $fields, $hash, $post_id = 0 );       // array( 'post_id' => int, 'written' => bool ) | WP_Error (A15a)
	public static function remove( $key, $actor );                         // true | WP_Error (A15a)
	public static function delete_all(): int;                              // every post of the type, at ALL_STATUSES
}
```

- `insert()` and `fill()` take field names (not meta keys) plus `user_id` in `$fields` (0 for a person held by address). `key` must pass `WPCPM_People_Keys::is_enrollment_key()`; `state` must be a state of 4.3; `airtable` is `array( 'students' => rec|'', 'reports' => rec|'', 'feedback' => rec|'' )`. Errors: `wpcpm_enr_key` "That is not an enrollment key."; `wpcpm_enr_exists` "An enrollment with that key already exists."; `wpcpm_enr_field` "The enrollment has no field %s."; `wpcpm_enr_state` "That is not a state of an enrollment."; `wpcpm_enr_current` "This student already has a current enrollment. Close it first, or change its track." (design 3.3, A4).
- `get()` answers every field by its field name, plus `post_id`, `user_id` (the post's author) and `removed` (bool); `airtable` in the shape `insert()` takes; null for a post that is not an enrollment.
- `find_by_key()` answers by `_wpcpm_enr_key` first, then by `_wpcpm_enr_airtable` = `reports:<key>`, then `students:<key>`; at `READ_STATUSES`, or `ALL_STATUSES` with `$with_removed`.
- `insert()` and `patch()` take the person's lock themselves. `patch()` refuses `state`, `current` and `closed_from` (`wpcpm_enr_use_move` "Change the state with a move."), an unknown field (`wpcpm_enr_field`), a removed enrollment (`wpcpm_enr_removed` "This enrollment was removed."); writes only the fields whose value changes; fires `wpcpm_enrollment_changed` once when anything changed; from A6 writes one `enrollment_changed` history row. Unchanged values: an empty array, no action, no row.
- `fill()` (A15a) is the fill's writer. **It takes no lock**: its caller, `WPCPM_People_Fill::apply()`, holds the person's lock around it (`with_lock()`), since `WPCPM_Lock` is not re-entrant. It writes every field it is given including `state`, `current` and `closed_from` (the state is Airtable's while Airtable is in charge), writes `_wpcpm_enr_source` = `array( 'hash' => $hash, 'at' => time() )`, writes nothing and answers `written` false when the stored hash equals `$hash`, refuses a second current enrollment for the person (`wpcpm_enr_current`), and fires no action. It writes the history row `enrollment_filled` itself (ground `system`, actor 0, data: the field names written).
- `remove( $key, $actor )` (A15a) sets the post status `wpcpm_removed` and writes one `enrollment_changed` history row with data `array( 'removed' => true )`; `wpcpm_enr_unknown` for a key it does not find.
- `with_lock()` takes the lock with `WPCPM_Lock::take( lock_name(), LOCK_TTL )`, runs `$work`, releases it in a `finally`. Refusal: `wpcpm_person_locked` "Somebody else is changing this student's record. Try again in a minute." (closed by the plan).

### 4.5 `WPCPM_Mentor_Records` (stream B, A7), `includes/modules/class-wpcpm-mentor-records.php`

```php
final class WPCPM_Mentor_Records {
	const POST_TYPE = 'wpcpm_mentor_rec';
	const ACTIVE    = 'active';
	const INACTIVE  = 'inactive';
	const META_KEY  = '_wpcpm_mrec_key'; // ... one constant per meta key of 4.1
	const FIELDS    = array( /* field name => meta key */ ); // key, state, name, email, profile, country, languages, expertise, sponsorship, hours, answers, application, help_desk, since, airtable, source
	const READ_STATUSES = array( 'private' );
	const ALL_STATUSES  = array( 'private', 'wpcpm_removed' );
	public static function init(): void;
	public static function register_post_type(): void;
	public static function find_by_key( $key, $with_removed = false ): int;
	public static function for_user( $user_id ): int;          // the account's one record, 0 for none
	public static function get( $post_id ): ?array;            // fields by name, plus post_id, user_id, removed
	public static function all( $state = '' ): array;          // rows: key, post_id, user_id, name, email, state, country, since; removed ones left out
	public static function fill( array $fields, $hash, $post_id = 0 ); // array( 'post_id' => int, 'written' => bool ) | WP_Error
	public static function remove( $key );                     // true | WP_Error
	public static function delete_all(): int;                  // at ALL_STATUSES
}
```

`$fields` carries `user_id`. Errors: `wpcpm_mrec_key` "That is not a mentor key." (`WPCPM_People_Keys::is_mentor_key()`); `wpcpm_mrec_state` "A mentor is active or inactive."; `wpcpm_mrec_twice` "This account already has a mentor record." (a second record for one account under another key); `wpcpm_mrec_unknown` "The mentor record was not found." `fill()` writes by hash as `WPCPM_Enrollments::fill()` does, takes no lock, and writes no history row (A15a writes `mentor_rec_changed` through the audit; closed by the plan, so B needs no A6). `remove()` sets `WPCPM_People_Keys::STATUS_REMOVED`. Release 2's writers (the mentor card's) are added by release 2's tasks.

### 4.6 `WPCPM_Person_Notes` (stream B, A8), `includes/modules/class-wpcpm-person-notes.php`

```php
final class WPCPM_Person_Notes {
	const POST_TYPE  = 'wpcpm_person_note';
	const MAX_LENGTH = 5000;
	const META_FOR = '_wpcpm_pnote_for'; const META_AUTHOR = '_wpcpm_pnote_author'; const META_AUTHOR_NAME = '_wpcpm_pnote_author_name';
	const META_SOURCE = '_wpcpm_pnote_source'; const META_TEXT = '_wpcpm_pnote_text';
	const READ_STATUSES = array( 'private' );
	const ALL_STATUSES  = array( 'private', 'wpcpm_removed' );
	public static function init(): void;
	public static function register_post_type(): void;
	public static function add( $key, $text, $author_id, array $extra = array() ); // int | WP_Error; $extra: author_name, date (Y-m-d H:i:s UTC), source
	public static function for_key( $key ): array;    // newest first: id, text, author_id, author_name, date, source
	public static function has_source( $source ): bool;
	public static function count_for( $key ): int;
	public static function remove_for( $key ): int;   // how many it gave STATUS_REMOVED
	public static function delete_all(): int;         // at ALL_STATUSES
}
```

`$key` is an enrollment key or a mentor key (`WPCPM_People_Keys`). Errors: `wpcpm_pnote_key` "The note is for nobody the site knows."; `wpcpm_pnote_empty` "Write the note first."; `wpcpm_pnote_long` "A note is at most 5,000 characters." Notes are added and never edited. Nothing calls `add()` in release 1 but its suite (design 6.1, I11).

### 4.7 `WPCPM_People` (A9, A10), `includes/modules/class-wpcpm-people.php`

```php
final class WPCPM_People {
	const SETTING       = 'people_on_site';
	const SOURCE_COPIES = 'copies';
	const SOURCE_RECORD = 'record';
	public static function on_site(): bool;
	public static function source( $source = '' ): string;  // '' follows on_site(); anything else but SOURCE_RECORD is SOURCE_COPIES
	public static function program_row( $user_id, $source = '' ): array;
	public static function enrollments_of( $user_id, $source = '' ): array;
	public static function enrollment( $key, $source = '' ): ?array;
	public static function user_for_key( $key, $source = '' ): ?WP_User;
	public static function mentor_card( $user_id, $source = '' ): array;
	public static function mentees_of( $mentor_user_id, $source = '' ): array;
	public static function roster_rows( $institution, $source = '' ): array;
	public static function is_student( $user, $source = '' ): bool;
	public static function is_mentor( $user, $source = '' ): bool;
	public static function mentor( $key, $source = '' ): ?array;
	public static function mentors( $state = '', $source = '' ): array;
	public static function counts_by_state( $source = '' ): array;   // state key => count
	public static function counts_by_status( $source = '' ): array;  // status words => count, as WPCPM_Students_Sync::counts_by_status() answers
}
```

The `$source` argument is closed by the plan: the design names the methods without it, and the report of differences (A19) must ask for both answers while the setting is off. Every caller but A19 passes nothing.

- **Copies** (A9): `program_row()` is `WPCPM_Students_Sync::program_copy()`; `mentor_card()` is `::mentor_copy()`; `user_for_key()` is `::record_copy_user()`; `counts_by_status()` is `::counts_copy()`; `mentees_of()` is `WPCPM_Mentors_Dashboard::mentees_copy()`; `roster_rows()` is `WPCPM_Roster_Index::rows()` (`includes/class-wpcpm-roster-index.php:183`); `is_student()` is `WPCPM_Students_Dashboard::is_student()` (`includes/modules/class-wpcpm-students-dashboard.php:196`); `is_mentor()` is `WPCPM_Mentors_Dashboard::is_mentor()` (`:841`); `mentors()` is built from `WPCPM_Mentors_Dashboard::all_mentors()` (`:921`) as rows of 4.5's `all()` shape (key from `wpcpm_mentor_record_id`, state from `wpcpm_mentor_active`); `mentor()` is that row for the key, null when none; `enrollments_of()` is one row built from the program row (key `record_id`, state `from_airtable()` of its status) or none; `enrollment()` is null; `counts_by_state()` maps `counts_by_status()` through `from_airtable()`.
- **Record** (A10): each answer is built from the record through `WPCPM_People_Views`' builders (4.8), never from a written view, so it is right whatever the setting: `program_row()` is `account_keys_for( $user_id )[ 'wpcpm_student_program' ]`; `mentor_card()` likewise `wpcpm_student_mentor`; `mentees_of()` is `mentees_for()` of the mentor's record key; `roster_rows()` is `roster_rows_for()`; `enrollments_of()` is `WPCPM_Enrollments::by_person()` read through `get()`, the current one first, then by start date newest first; `enrollment()` is `get( find_by_key() )`; `user_for_key()` is the enrollment's or mentor record's author; `is_student()` is true for an account with an enrollment that is current or Graduated (closed by the plan: graduates keep the Student Report Card); `is_mentor()` is true for an account whose mentor record is active; `mentor()` and `mentors()` are `WPCPM_Mentor_Records`'; `counts_by_state()` and `counts_by_status()` count the list view's rows (`build_list()` when none is stored).
- **The doors** (A9), each now calls `WPCPM_People` **when the class is loaded**, and falls back to its own copy reader when it is not (`class_exists( 'WPCPM_People' ) ? WPCPM_People::<method>( $argument ) : self::<copy>( $argument )`), since 33 suites require the students sync or the mentors dashboard on their own: `WPCPM_Students_Sync::get_program()` (`includes/modules/class-wpcpm-students-sync.php:3221`), `::get_mentor()` (`:3583`), `::user_for_record()` (`:2717`), `::counts_by_status()` (`:3534`), `WPCPM_Mentors_Dashboard::get_mentees()` (`includes/modules/class-wpcpm-mentors-dashboard.php:1069`). Their bodies move, unchanged, into the new public readers `WPCPM_Students_Sync::program_copy( $user_id ): array`, `::mentor_copy( $user_id ): array`, `::record_copy_user( $record_id ): ?WP_User`, `::counts_copy(): array` and `WPCPM_Mentors_Dashboard::mentees_copy( $user_id ): array`, so the copies branch never calls a door (no loop). `counts_copy()` keeps the request cache `self::$counts`.

### 4.8 `WPCPM_People_Views` (stream B, A11, A12a), `includes/modules/class-wpcpm-people-views.php`

```php
final class WPCPM_People_Views {
	const OPT_LIST   = 'wpcpm_people_list';
	const FOR_SWITCH = 'switch'; // the token only release 2's switch passes
	public static function build_list(): array;   // array( 'built' => int, 'enrollments' => array( key => row ), 'mentors' => array( key => row ) )
	public static function list_view(): array;    // the stored one, or build_list() when none is stored
	public static function write_list(): bool;
	public static function roster_rows_for( $institution ): array;  // rows in WPCPM_Roster_Index::KEYS shape, keyed by record_id
	public static function rosters(): array;      // array( 'by_institution' => institution rec => rows, 'unlinked' => rows, 'counts' => institution => cohort key => participation )
	public static function mentees_for( $mentor_key ): array;       // rows in the shape the mentors sync writes into wpcpm_mentees
	public static function mentor_card_for( $enrollment_key ): array; // the shape of wpcpm_student_mentor
	public static function account_keys_for( $user_id ): array;    // user meta key => value (below)
	public static function directory(): array;                      // WPCPM_Mentor_Directory::OPTION's shape
	public static function sponsorship(): array;                    // WPCPM_Mentors_Sync::OPT_SPONSORSHIP's shape
	public static function write_rosters( $token = '' );            // true | WP_Error
	public static function write_mentees( $mentor_user_id, $token = '' );
	public static function write_account_keys( $user_id, $token = '' );
	public static function write_directory( $token = '' );
}
```

- An enrollment row of the list view: `key`, `post_id`, `user_id`, `name`, `email`, `username`, `track`, `state`, `institution`, `mentor`, `start`, `hours`, nothing else. A mentor row: `key`, `post_id`, `user_id`, `name`, `email`, `state`, `country`, `since`. Removed posts are left out.
- **A roster row** (closed by the plan): `record_id` is the enrollment's Students row ID (its `airtable['students']`), as `WPCPM_Roster_Index` keys rows today (`includes/class-wpcpm-roster-index.php:177`, "Rows keyed by Students record ID"); an enrollment with no Students row (made from a report row alone) has no roster row, as today. From release 2, an enrollment made on the site gets its own key as `record_id` (A12b's widening of the roster index accepts it); release 2's plan writes that rule.
- `rosters()` and `write_rosters()` build what `WPCPM_Roster_Index::write_all( $by_institution, $unlinked, $counts, $reconciliation, $read )` (`:458`) takes as `WPCPM_Students_Sync::write_roster()` builds it (`includes/modules/class-wpcpm-students-sync.php:2819`): rows grouped by institution, the rows with no institution apart, and per institution per cohort key `WPCPM_Cohort::participation()`; `$reconciliation` is the stored one (`WPCPM_Roster_Index::counts()['reconciliation']`) unchanged, since its numbers are about the two Airtable tables; `$read` is now.
- **The rule that keeps release 1 invisible** (closed by the plan): `write_list()` may write at any time, since no reader reads `wpcpm_people_list` with the setting off. Every other writer refuses with `WP_Error` `wpcpm_people_views_off` "The site does not keep the students' and mentors' record yet, so the views were not written." and writes nothing, unless `WPCPM_People::on_site()` is true or `$token` is `FOR_SWITCH`. The options and keys they write are the ones today's readers read: the roster options through `write_all()`, `wpcpm_mentees` and its counts, the account keys, `WPCPM_Mentor_Directory::OPTION` (`wpcpm_mentors_directory`) and `WPCPM_Mentors_Sync::OPT_SPONSORSHIP` (`wpcpm_mentors_sponsorship`).
- **The account keys** `account_keys_for()` answers (design 5, I8): for a student, `wpcpm_student_record_id` (the current enrollment's key, else the latest's), `wpcpm_student_program` (the program row, the same keys the students sync writes), `wpcpm_student_mentor`, `wpcpm_student_course`, `wpcpm_student_institution`, `wpcpm_student_active` (`1` while an enrollment is current, else `0`); for a mentor, `wpcpm_mentor_record_id`, `wpcpm_mentor_active`, `wpcpm_mentee_count`, `wpcpm_mentee_past_count`. A status in them is `airtable_words()` of the state, so `WPCPM_Program::label()`, `badge()`, `tone()` and `hours_text()` answer as today.

### 4.9 `WPCPM_People_Fill` (A13 to A17b), `includes/modules/class-wpcpm-people-fill.php`

```php
final class WPCPM_People_Fill {
	const TABLES         = array( 'students' => 'students_table', 'reports' => 'reports_table', 'feedback' => 'feedback_table', 'mentors' => 'mentors_table' ); // key => the setting holding its table ID
	const GROUPS         = array( 'students' => array( 'students', 'reports', 'feedback' ), 'mentors' => array( 'mentors' ) );
	const COLUMNS        = array( /* table key => array( field key => column name, byte for byte the refreshed fixture's ) */ );
	const HELD           = array( /* table key => column names never read in release 1 */ );
	const CODE_PREFIX    = 'certificate code ('; // compared case-insensitively; no certificate code column is named in the code
	const STAGE_PREFIX   = 'wpcpm_people_stage_';
	const OPT_RUNS       = 'wpcpm_people_fill_runs';
	const LOCK           = 'wpcpm_people_fill';
	const PAIR_DAYS      = 14;
	const PLAN_CHUNK     = 100;
	// The cases of design 6.3, one constant each:
	const CASE_SEVERAL_ROWS = 'several_rows'; const CASE_UNPAIRED = 'cannot_pair'; const CASE_PAST_TAKE = 'past_take';
	const CASE_TWO_CURRENT = 'two_current'; const CASE_ADOPTION = 'adoption_blocked'; const CASE_SAME_PERSON = 'same_person';
	const CASE_TWO_USERNAMES = 'two_usernames'; const CASE_NO_ACCOUNT = 'no_account'; const CASE_FEEDBACK_NO_COURSE = 'feedback_no_course';
	const CASE_FEEDBACK_NO_STUDENT = 'feedback_no_student'; const CASE_BROKEN_LINK = 'broken_link'; const CASE_STATUS_DISAGREE = 'status_disagree';
	const CASE_UNKNOWN_STATUS = 'unknown_status'; const CASE_DUPLICATED = 'duplicated'; const CASE_NO_TRACK = 'no_track';
	const CASE_APPLICATION_EXISTS = 'application_exists'; const CASE_GONE = 'gone'; const CASE_CODE_DIFFERS = 'code_differs';
	const CASE_LINK_DISAGREES = 'link_disagrees'; const CASE_ANSWERS_DIFFER = 'answers_differ';
	public static function context( array $rows ): array;                     // A13: accounts, tracks, applications; A15b: the record's part
	public static function plan( array $rows, array $context, $seal = null ): array; // pure; $seal: callable( string ): string, or null
	public static function complete( array $reads, array $context );          // true | WP_Error wpcpm_fill_incomplete (A15b)
	public static function apply( array $plan, $deadline = 0, array $cursor = array() ): array; // A15a
	public static function read_page( WPCPM_Airtable $airtable, $table, $offset = '' ); // array( 'rows' => array, 'offset' => string ) | WP_Error (A16b)
	public static function stage( $table, $page, array $rows ): bool;         // A15b
	public static function staged( $table ): array;
	public static function code_columns( WPCPM_Airtable $airtable ): array; // the keys of $airtable->cached_schema()['schema'][ <reports_table> ]['columns'] starting with CODE_PREFIX, any case; array() on a WP_Error or a missing table, no second call (A16b)
	public static function clear_stage(): void;
	public static function tick( $group, array &$state, WPCPM_Airtable $airtable, $deadline ): bool; // A16b, A17a
	public static function waiting( array $state ): int;                      // the time a waiting fill resumes, 0 when it is not waiting (A16b)
	public static function run( WPCPM_Airtable $airtable, array $options = array() ); // array summary | WP_Error (the command, A17b)
	public static function remove( $key, $actor );                            // true | WP_Error (A15a)
	public static function last_complete( $group = '' ): int;                 // A15b
	public static function runs(): array;                                     // A15b
}
```

- `$rows` is `array( 'students' => array( rec => row ), 'reports' => ..., 'feedback' => ..., 'mentors' => ... )`, each row the Airtable record (`id`, `createdTime`, `fields`). A group may be absent; `plan()` plans only the groups whose tables are all present (closed by the plan: the students sync fills enrollments, the mentors sync fills mentor records, `people_fill` both).
- `HELD`: Students' Accessibility needs and Notes; Students Reports' Notes; every Feedback free text answer column (each `multilineText` or `singleLineText` answer column of the refreshed Feedback fixture); Mentors' Notes; and a `lessons` entry: every `multilineText` column of the Lessons fixture (the archive's, A23). No request of the fill, the import or the archive names one.
- `context()` reads WordPress and nothing else. A13's part: the accounts by stamp (`wpcpm_student_record_id`, `wpcpm_mentor_record_id`) and by lowercased address for every address in `$rows`, each with its roles and its foreign stamps; `WPCPM_Students_Sync::adoption_block()` for each address-found account; each account's `wpcpm_student_course` and `wpcpm_mentor_activated_at`; the keys of `WPCPM_Tracks::live()` with each track's key; the institutions' record IDs; the mentor applications by `WPCPM_Mentor_Application::email_hash()` (for `_wpcpm_mrec_application`). A15b's part: the record's keys with their stored hashes and post IDs, and the counts of rows the record holds per table (for `complete()`).
- `plan()` is pure: it reads only its arguments and calls no WordPress function. A certificate code is sealed by `$seal` (the real caller passes `array( 'WPCPM_Secret', 'seal_for_option' )`; the suites pass a stand-in); with `$seal` null, or when `$seal` answers a `WP_Error` (`seal_for_option()` can, and it creates its key option on first use, `includes/class-wpcpm-secret.php:180` to `:202`), the code is left out of the plan and counted `codes_held`. Its answer: `read` (int), `groups` (string[]), `enrollments` (key => `array( 'fields' => array, 'hash' => string, 'user_id' => int )`), `mentors` (key => the same), `problems` (each `array( 'case' => string, 'blocks' => bool, 'who' => string, 'records' => string[], 'note' => string )`), `gone` (keys, filled by A15b), `counts` (`students_rows`, `reports_rows`, `feedback_rows`, `mentors_rows`, `persons`, `by_state` state => n, `mentors_by_state`, `paired_link`, `paired_status`, `paired_track`, `paired_date`, `students_alone`, `reports_alone`, `unpaired`, `link_disagrees`, `feedback_no_course`, `duplicated`, `no_track`, `no_account`, `codes_held`).
- The hash is `hash( 'sha256', wp_json_encode( <the row's cells the fill reads, keys sorted> ) )` over the paired rows of an enrollment (Students, Students Reports, Feedback, in that order) or the Mentors row. `wp_json_encode()` is handed in through the context as `$context['encode']` so `plan()` stays pure (closed by the plan; the suites pass `json_encode`).
- `apply()` answers `array( 'done' => bool, 'cursor' => array, 'written' => int, 'unchanged' => int, 'mentors_written' => int, 'refused' => array( key => error code ) )`. With `$deadline` 0 it runs to the end. It takes the person's lock around each `fill()`.
- **Where the fill runs inside a sync** (closed by the plan, after the controller's ruling): the students sync's outputs (its report, its rosters, its last-run time, its cleared error, `finish()`'s writes at `includes/modules/class-wpcpm-students-sync.php:2772` to `:2808`) are written **before** the `record` phase begins, so a sync is complete for people before the fill starts; `finish()` at `done` then only deletes the run's state. The mentors sync likewise: its phases run `reports`, `students`, `assign` (`includes/modules/class-wpcpm-mentors-sync.php:2045`, `:2128`), and `assign` writes every mentor's `wpcpm_mentees`, its counts and its updated time (`:2192` to `:2218`) and runs `WPCPM_Mentor_Assigned::run()`, the assignment emails (`:2224`); `record` comes after `assign`, and the mentors sync's outputs are written at the end of `phase_assign()`, so neither the mentee lists nor the assignment emails wait for the fill. **Where the fill keeps its progress** (closed by the plan): inside a sync, in `$state['record']` of that sync's own state option; in `wp wpcredits people_fill`, in the process's memory, since the command runs to the end in one process; no option of the fill's own holds progress. `$state['record']`: `array( 'table' => string, 'offset' => string, 'page' => int, 'step' => 'read'|'plan'|'apply'|'parity', 'cursor' => array, 'started' => int, 'wait_until' => int, 'reads' => array( table => array( 'rows' => int, 'pages' => int, 'failed' => bool ) ) )`.
- `tick()` answers true when it made progress, finished or is waiting, and false only when the fill's lock is held by another process (a `people_fill` command): then the sync's `run_tick()` ends the record phase as a skipped fill (its run row says "skipped: a fill was running") and goes to `done`. **It never answers a `WP_Error`**, so the sync never writes `OPT_ERROR` for the fill (`run_tick()`, `:783`): a read the sync's own `retry_delay()` would retry sets `wait_until` and answers true, and `run_tick()` breaks its loop while `waiting()` is above now and schedules its tick for then; a read it would not retry ends the fill as incomplete, with the error in the fill's run row (shown on the Watch card), and the phase goes to `done`.
- **What a fill costs a sync** (closed by the plan): while `people_shadow` is on, a sync stays running (`is_running()`) until its record phase ends, so its next run waits. The first fill writes every enrollment (about 35,000 meta rows, across ticks); a later fill reads every page again (about 40 pages a students run, 2 a mentors run) and compares each row by its hash, writing only the rows that changed. Section 8 step 5 times both on the copy; risk 5 says what the controller does.
- **The fields of each read** (closed by the plan, after the controller's ruling): a request always names its fields. The Students, Feedback and Mentors reads name `COLUMNS` of their table; the Students Reports read names `COLUMNS['reports']`, the live tracks' question columns, and `code_columns()`. No request names a `HELD` column.
- `run()` options: `remove` (a key). Refusals: `wpcpm_fill_running` "A fill is running. Wait until it finishes, then run the command again."; `wpcpm_fill_incomplete` "The fill read %s short, so nothing was marked gone. The next fill reads it again." (the table names); `wpcpm_fill_unknown` "Nothing on the site has that key." Release 2 adds `wpcpm_fill_site_mode`. Sentences closed by the plan.
- `runs()` rows: `started`, `finished`, `groups`, `complete` (bool), `short` (table keys), `written`, `unchanged`, `error` (a message or ''), `skipped` (bool). `last_complete( $group )` is the newest `finished` of a complete run of that group, or of both groups for ''.

### 4.10 `WPCPM_People_Files` (stream B, A18), `includes/modules/class-wpcpm-people-files.php`

```php
final class WPCPM_People_Files {
	const OPT = 'wpcpm_people_files';
	public static function file_columns(): array;      // the 13 Students Reports attachment columns, byte for byte the refreshed fixture's
	public static function may_fetch(): bool;          // false on a rehearsal copy (WPCPM_Institutions_Move::rehearsal())
	public static function list_page( array $rows ): int;          // records each attachment of a page of Students Reports rows; how many were new
	public static function fetch_listed( $deadline ): array;       // array( 'fetched' => int, 'failed' => int, 'left' => int )
	public static function for_cells( array $cells, $author = 0 ): array; // column => list of stored entries, for _wpcpm_enr_files
	public static function copy_account_images( $user_id ): array; // column => list, from WPCPM_Student_Report_Form::META_IMAGES; the account's own left in place
	public static function progress(): array;          // column => array( 'listed' => int, 'stored' => int, 'failed' => array( attachment ID => why ) )
}
```

An entry of an image: `array( 'airtable' => <attachment ID>, 'attachment' => int, 'name' => string )`; of any other file: `array( 'airtable' => <attachment ID>, 'path' => string, 'sha256' => string, 'size' => int, 'name' => string )`. The Airtable attachment ID is the key: a file is fetched once. `for_cells()` gives an image whose attachment author is 0 the author `$author` when `$author` is above 0.

### 4.11 `WPCPM_People_Parity` (stream B, A19), `includes/modules/class-wpcpm-people-parity.php`

```php
final class WPCPM_People_Parity {
	const OPT = 'wpcpm_people_parity';
	public static function build( array $plan ): array;
	public static function save( array $report ): bool;
	public static function read(): array;                       // the stored report, or array() before the first fill
	public static function blocking( $report = null ): array;
	public static function good_to_know( $report = null ): array;
	public static function lines( array $report, $counts_only = false ): array; // what people_parity prints
	public static function command( array $args, array $assoc_args ): void;    // the body of wp wpcredits people_parity
}
```

A report: `built` (int), `fill` (the fill's run row of 4.9), `problems` (the plan's problems, then one `answers_differ` row per subject that differs), `answers` (each `array( 'subject' => 'student:<user ID>' | 'mentor:<user ID>' | 'institution:<rec>', 'field' => string, 'copies' => mixed, 'record' => mixed )`, differences only), `files` (`WPCPM_People_Files::progress()`), `counts` (the plan's counts, plus `answers_compared`, `answers_differ`, and per pair of the roster the counts `school_differs`, `tutor_differs`, `dates_differ`).

### 4.12 `WPCPM_People_Move` (stream B, A21 to A23), `includes/modules/class-wpcpm-people-move.php`

```php
final class WPCPM_People_Move {
	const FRESH           = 1800;
	const VERSION         = 1;
	const LESSONS_TABLE   = 'tblGYMK0VpwMv3Bsy';
	const SNAPSHOTS_TABLE = 'tblwTv3G4WYIRztTG';
	const PART_BYTES      = 209715200; // 200 MB, archive()'s default
	const META_IMPORTED   = '_wpcpm_mapp_people_import';
	public static function ready( $read_at, $saved = false );    // true | WP_Error
	public static function may_write();                          // true | WP_Error (release 1: a rehearsal copy only)
	public static function read( WPCPM_Airtable $airtable, array $options = array() ); // array | WP_Error
	public static function read_file( $path );                    // array | WP_Error
	public static function save( array $read, $path );            // true | WP_Error
	public static function plan( array $read ): array;
	public static function apply( array $plan );                  // array counts | WP_Error
	public static function summary( array $plan ): array;         // lines
	public static function archive( WPCPM_Airtable $airtable, $path, array $options = array() ); // array manifest | WP_Error
	public static function command( array $args, array $assoc_args, $client = null ): void; // the body of wp wpcredits people_import
}
```

- `ready()`: a run that writes needs a complete fill no older than `FRESH` (`WPCPM_People_Fill::last_complete()`), else `wpcpm_people_stale` "Run wp wpcredits people_fill first: its last complete fill is older than 30 minutes."; a saved read (`$saved` true) on a rehearsal copy is taken whatever its age (`WPCPM_Institutions_Move::rehearsal()`); `--dry-run` and `--dry-run --save` never ask `ready()` (design 7: "A saved read has no freshness rule"). Release 2 adds `wpcpm_people_on_site`.
- `may_write()` (closed by the plan, after the controller's ruling): in release 1, `apply()` refuses unless `WPCPM_Institutions_Move::rehearsal()` is true, with `wpcpm_people_import_live` "In this release the import writes only on a rehearsal copy. Run it with --dry-run here." Release 2's task that keeps lapse, retention, the Mentor Status Checker, the queue and the feed off imported applications (section 5, item 14) lifts it.
- `read()` options: `since` (bool: `--since-last`). The read: `v`, `read` (time), `tables` (`students`, `reports`, `feedback`, `mentors`: every row, with the columns of `WPCPM_People_Fill::COLUMNS` and the Mentors application columns, never a `HELD` column). No record comment is read in release 1. The fill's tables are in it so the rehearsal's stand-in client can serve `people_fill` from the same file (design 14.4).
- `save()` follows `WPCPM_Institutions_Move::save()` (`includes/modules/class-wpcpm-institutions-move.php:304`) and calls its two helpers `expanded()` and `in_repository_or_site()`, which A21 makes public with no other change. Its codes: `wpcpm_import_save_folder`, `wpcpm_import_save_place`, `wpcpm_import_save_write` (the institutions' own, reused).
- `plan()`: `applications` (Vetted - positive rows to become selected applications), `archived_mentors`, `already` (rows whose address has an application, case `application_exists`), `counts`.
- `apply()`: `may_write()` first; then writes the applications only (4.1's import meta, 7's A22); answers counts written and already.
- `archive()` options: `part` (int), `part_bytes` (int, default `PART_BYTES`). Answers the manifest: per table the row count, the file names and each one's sha256.
- `command()` holds the command's whole logic: the options of 4.1, standard output for `--save=-` with the summary on standard error (`fwrite( STDOUT, ... )` and `fwrite( STDERR, ... )`), `WP_CLI::log()`, `WP_CLI::error()`; `$client` defaults to a new `WPCPM_Airtable`. A write run without `--yes` prints the summary and stops with "Nothing was written. Run the command again with --yes to write it." (closed by the plan). **The hand-over to A** at M4 is a two-line method of `WPCPM_CLI`: `public function people_import( $args, $assoc_args ) { WPCPM_People_Move::command( $args, $assoc_args, $this->seed_client() ); }`, with a docblock whose examples run `wp wpcredits people_import --dry-run` and `wp wpcredits people_import --dry-run --save=-`.

### 4.13 `WPCPM_People_Move_Card` (stream B, A20), `includes/modules/class-wpcpm-people-move-card.php`

```php
final class WPCPM_People_Move_Card {
	const CARD = 'people-move';
	public static function render( array $report ): void;
	public static function phrase( array $report ): string;
}
```

### 4.14 Methods that change visibility or key test, with no other change

- `WPCPM_Students_Sync::adoption_block()` (`includes/modules/class-wpcpm-students-sync.php:2502`) and `::foreign_stamps()` (`:2539`), private to public (A13).
- `WPCPM_Institutions_Move::expanded()` (`includes/modules/class-wpcpm-institutions-move.php:2025`) and `::in_repository_or_site()` (`:2038`), private to public (A21).
- The key tests design 3.9 gives to A12 (A12b): `WPCPM_Roster_Index::groups()`, `::unlinked_for()`, `::write_all()`, `::insert()`, `::update()`, `::update_unlinked()`, `::same_record()`, `::clean_rows()`, `::clean()` for the Students row key only (the institution key tests stay `is_record_id()`), each from `is_record_id(` to `WPCPM_People_Keys::is_enrollment_key()` (a `rec` key answers as before; an `enr` key is now taken too), through `class_exists( 'WPCPM_People_Keys' )` with 4.2's pattern as the fallback, for the suites that load the file alone. Design 3.9's entries for A9 and A10 change nothing (section 5, item 18).

## 5. Where the code differs from the design

The code wins; the plan follows it.

1. **History rows cannot go through `WPCPM_Institution_Audit::record()`.** Design 3.7 says `record()` "gains `META_ENROLLMENT`". `record()` (`includes/modules/class-wpcpm-institution-audit.php:209`) refuses any row without an institution record ID, and the class keys other subjects through writers of their own (`record_sponsor()`, `record_program()`, `record_lead()`, `record_tutor_read()`). A6 adds `record_enrollment()` and `record_mentor_rec()` beside them, writing through the private `write()`, which refuses a row with no evidence (`:480`), so both set `EVIDENCE_LIVE`.
2. **`bin/test-institution-history.php` does not pin the new kinds.** It counts the kinds passed to `record(` and `record_lead(` only. The new kinds are pinned in `bin/test-audit.php` (A6); the history suite's count is unchanged.
3. **`GROUND_TUTOR` already exists** (`:118`), so `grounds()` gains `student` only, appended after `system` (`bin/test-audit.php:137` pins the order). Two callers accept any listed ground (4.1).
4. **`WPCPM_Roster_Index::read()` is not a door.** Design 5 lists it among the doors and its own table says it reads "the same options and keys, written by `WPCPM_People_Views`". The plan follows the table: `read()` stays as it is, and `WPCPM_People::roster_rows()` answers the copies through `WPCPM_Roster_Index::rows()`.
5. **Roster rows are keyed by the Students record ID** (`includes/class-wpcpm-roster-index.php:177` to `:186`), and an enrollment from a report row alone has no roster row today. The views keep both rules (4.8), so the report does not flag such an enrollment.
6. **`WPCPM_Mentors_Dashboard::logged_count()` needs no door.** It reads `wpcpm_student_program` directly (`includes/modules/class-wpcpm-mentors-dashboard.php:1411`), one of the account keys the views keep true in site mode (I8). A9 leaves it unchanged.
7. **A mentor's list today carries two things the record does not hold:** each row's `link` (the personal Airtable form formula, which the design leaves off the record) and `accessibility` (joined from the Students table, held until release 2). `mentees_for()` (A12a) gives both as `''`, and the report compares each list by its keys and past flags only, as design 6.2 says. Release 2's mentor screens must not rely on either field.
8. **The sync phases are a fixed list,** and a sync writes its outputs only in `finish()`, at `done` (`class-wpcpm-students-sync.php:2772` to `:2808`; `class-wpcpm-mentors-sync.php:2330`). A16a adds `record` to `phases()` only while `people_shadow` is on and moves `finish()`'s writes to the end of `provision`; A17a moves the mentors sync's to the end of `phase_assign()` (its phases are `reports`, `students`, `assign`, `:2045`, `:2128`, `:2283`), so the fill never delays a sync's rosters, mentee lists, assignment emails, report or error.
9. **`WPCPM_Mail_Capture` is the site's mail log helper, not a test double.** "Asserted by `WPCPM_Mail_Capture`" (design 10.2) is read as the suites' `wp_mail()` stand-in recording no call, as `bin/test-institutions-move.php` does.
10. **No post status of the plugin's own exists anywhere yet.** `wpcpm_removed` is the first `register_post_status()` call in the plugin, and the existing `delete_all()` helpers it copies list their own statuses (`WPCPM_Institution_Talk_Notes::POST_STATUSES`, `includes/modules/class-wpcpm-institution-talk-notes.php:72`), not `wpcpm_removed`: 4.4 to 4.6 name both statuses.
11. **`uninstall.php` sweeps a fixed list of option prefixes** (`uninstall.php:396`), not every `wpcpm_` option: A3 adds `wpcpm_people_` and `wpcpm_person_`.
12. **The two helpers the import's save needs are private** in `WPCPM_Institutions_Move` (4.14): A21 makes them public rather than copy them.
13. **`WPCPM_Airtable::RECORD_ID_PATTERN` ends in `$`** (`includes/class-wpcpm-airtable.php:113`), which takes a trailing newline. The new key patterns end in `\z`, as the design writes them and as `WPCPM_Sponsors_Index`' pattern does.
14. **A selected mentor application is acted on at once by existing code** (design 3.6 and 7.3 have the import make Vetted - positive rows selected applications, and the calendar has the import write weekly from 10 December). `WPCPM_Mentor_Application::store()` takes only new, held or spam (`includes/modules/class-wpcpm-mentor-application.php:372`) and stamps a submission now; once selected, `daily()` lapses selections older than `mentor_lapse_days` (`:261`, `:1075` to `:1113`) and retention later deletes them; the Mentor Status Checker checks every selected application daily (`includes/tools/class-wpcpm-mentor-checker-runner.php:87` to `:96`, `:142`); the queue and the feed count them (`includes/modules/class-wpcpm-mentor-application-queue.php:193`, `includes/modules/class-wpcpm-mentor-application-feed.php:142`); and `META_AIRTABLE` is the activation's own. **Tightened by the plan:** in release 1 the import writes only on a rehearsal copy (`may_write()`), every live run is `--dry-run` (the 9 December read and the weekly runs from 10 December), and A22 writes through `store()` then `decide( $id, STATE_SELECTED, EVENT_SELECTED, 0, '', $created )`, keyed by `META_IMPORTED`. A release 2 task that must land before any live write keeps lapse, retention, the checker, the queue and the feed off imported rows (or decides they belong there), and lifts `may_write()`; listed in section 10 for the release 2 plan.
15. **The leaving notices copy the mentor and the tutor today, not the school's contacts** (the controller's read of the automations, 26 November): the three go to the student's Email, with the Mentor email lookup and the Tutor email in copy. Design 10.1 has the site's notices copy "the school's contacts and the tutor". Release 1 sends nothing; F0 records today's recipients, and the release 2 plan (B3, A46) settles the recipients with this difference in front of it.
16. **One track's Status choice and its certificate code column carry a school's name** (the same read). The code finds both at run time (section 2), and the fixtures carry neutral labels (section 6).
17. **`bin/test-roles.php` fails on a branch that has a class file without its require.** With the loader A's alone (design 14.2), stream B's branch is red on that one suite between merges (section 2).
18. **Five of design 3.9's entries hold no key test at the base.** `WPCPM_Students_Sync::user_for_record()` and `::find_by_record_id()` (`includes/modules/class-wpcpm-students-sync.php:2717` to `:2741`) are a plain meta query, and `includes/modules/class-wpcpm-mentors-dashboard.php` calls no `is_record_id()` anywhere (`is_mentor()` checks a non-empty stamp, `all_mentors()` an `EXISTS` query). Design 3.9 gives them to A9 and A10; there is nothing to move, so neither task moves a key test, and A2's list has no rows for them.
19. **A read that names no fields returns every column, `HELD` ones included,** so the certificate code columns, which no code names, are added to the Students Reports read from the client's schema: the keys of `WPCPM_Airtable::cached_schema()['schema'][ <reports table> ]['columns']` (`includes/class-wpcpm-airtable.php:702` to `:724`, which falls back to `fetch_schema()`, `:599` to `:688`, itself), never by leaving the fields out.

## 6. The first act: the fixtures built from the controller's read (task F0, before task 1)

**Who:** one implementer on stream A's worktree, Friday 27 November in the morning. **No connector and no network:** the controller read the base's metadata read-only on Thursday 26 November 2026 at 12:33 UTC and left two private files outside every repository:

- `~/Projects/wpcredits-airtable-exit/fixtures-raw-2026-11-26.json`: seven tables, each field's ID, name, type and choices in order.
- `~/Projects/wpcredits-airtable-exit/automations-raw-2026-11-26.json`: the six automations' rules, resolved to field and choice names.

The implementer reads both and never copies them, quotes them in a report, or commits them.

**Design:** 14.1; the inventory's table list (section 1) and automations (section 3).

**Tables:**

| Table | ID | Fixture | Fields |
|---|---|---|---|
| Students | `tbla8GZg5x6NY7aWt` | `bin/fixtures/students-table-fields.json` | 33 |
| Students Reports | `tbljYkkVGbeoaWEtY` | `bin/fixtures/reports-table-fields.json` | 104 (13 attachment fields, 3 formulas) |
| Feedback | `tblx3TH6fp4edQJDm` | `bin/fixtures/feedback-table-fields.json` | 64 |
| Mentors | `tblJmEYgBWYxVuzUw` | `bin/fixtures/mentors-table-fields.json` | 32 |
| Lessons | `tblGYMK0VpwMv3Bsy` | `bin/fixtures/lessons-table-fields.json` (**new**) | 61 |
| Tutors | `tbllW9yWhbg1UCHVy` | `bin/fixtures/archive-tables-fields.json` (**new**, closed by the plan) | 6 |
| Post-Grad Snapshots | `tblwTv3G4WYIRztTG` | `bin/fixtures/archive-tables-fields.json` | 10 |

**What is written.**

- For each table, from the raw read: every field's name (byte for byte, in the read's order), its type, and for every `singleSelect` and `multipleSelects` field its choices in order. The Students table's "Dropped out reason" choices are among them. Field IDs are not copied.
- **The JSON shapes match the existing files.** Each existing fixture keeps its own keys (`_comment`; `students_table`, `table`, `feedback_table` or `mentors_table`; `read`; `fields`; `types`; `choices`; and the extra keys each holds: `coverage`, `status_choices_confirmed`, `all_types_read`, `all_types`, `facts`), with `read` set to `2026-11-26` and `types` holding every field's type. A key the existing file has that this read cannot refresh (`coverage`, `facts`, read from rows in September) is kept as it is and its `_comment` says so. The new `lessons-table-fields.json`: `_comment`, `lessons_table`, `read`, `fields`, `types`, `choices`. The new `archive-tables-fields.json`: `_comment`, `read`, `tutors_table`, `tutors_fields`, `tutors_types`, `snapshots_table`, `snapshots_fields`, `snapshots_types`.
- **The automations' rules** (`bin/fixtures/people-automations.json`, **new**, closed by the plan): `_comment`, `read`, `certificate`, `notices`.
  - `certificate`: three entries, each `array( 'automation' => ID, 'track_status' => the Students Reports Status choice it watches, 'hours_at_least' => 100 | 50, 'required_columns' => the filled columns it asks, 'writes' => array( 'Certificate code date', 'Duration (between certificate and graduation)', <the track's certificate code column> ) )`. The three automations are `wfls4rwybSnLgB8Ca`, `wflauAnl0IVHmLOsq`, `wfl1wBjX7WzUynXJa`; their thresholds are 100, 50 and 100 in the read. **The code each writes is never recorded**: no fixture, test, report or commit ever holds one (section 2).
  - `notices`: three entries, each `array( 'automation' => ID, 'status' => string, 'reasons' => array( 'is' | 'is_not' => list ), 'to' => array( 'student' ), 'cc' => array( 'mentor', 'tutor' ) )`, by role, never by address: `wflHb6yUo2ktBUrtL` for Status "Not moving forward" with no reason; `wflnUMjfr1jozfQxV` (Dropped out) for Status "Dropped out" when "Dropped out reason" is none of "Withdrew"; `wflYHuN66wQxFJv2x` (Withdrawal) for Status "Dropped out" when "Dropped out reason" is "Withdrew". The roles are the student (its Email), the mentor (the Mentor email lookup) and the tutor (the Tutor email): section 5, item 15.
- **Real names never enter the repository.** One track's Status choice and its certificate code column carry a school's name in the read; both get neutral labels in every fixture ("Institution track" for the choice; "Certificate code (Institution track)" for the column, keeping the column's own prefix spelling), and the automation entry that names them uses the same labels. Any other field name or choice that names a real school, company or person is labeled the same way ("Institution <n>", "Company <n>", "Person <n>", continuing "Institution 84"), by running `php bin/anonymize-fixtures.php` after writing (it already does this for the Students Status's cohort choice) and, for a name it does not know, by adding its hash to `bin/refused-strings.php` the way that file holds them. The mapping from each label to the real name is written to `~/Projects/wpcredits-airtable-exit/fixture-labels.txt` (mode 0600, outside every repository) and to no other place, and it holds no comment. A field the plugin reads by name whose real name is a school's, other than the certificate code column (found by prefix, section 2), is a stop: report it, do not label it.
- **No pinned check is loosened.** `bin/test-fixtures.php` pins today's columns and counts (for example "Status offers 15 choices", line 324). A count the base has grown is updated to the new number, with the new choices named in the commit's body (by their fixture labels); a pinned name that the base no longer has, or whose type changed, is a stop: the implementer reports it and commits nothing.

**Checks:** `php bin/test-fixtures.php`; `php bin/anonymize-fixtures.php` run twice (the second run changes nothing); `grep -rn` of every real name in the mapping note over `bin/` and over the commit's message finds nothing; no fixture holds a field ID, a record, a record ID other than a table ID, or a certificate code; the whole battery; the dash check.

**Commit:** `People R1: the student, report, feedback and mentor fixtures read again, with the lessons, archive and automation fixtures`, files listed one by one.

**Hands to:** A13 and A14a, A14b (the fill's `COLUMNS` and `HELD`, pinned in `bin/test-fixtures.php` against these files); A18 (the 13 attachment columns); A21 to A23 (the Mentors application columns, the Lessons, Tutors and Post-Grad fields, the DELETED and grade columns); release 2's B3, A46 and B24 (the reasons, the notices and the certificate rules). Merge M0 gives it to stream B.

**What only the controller can give this implementer:** the two raw files (they exist); the private folder for the mapping note; and, when the implementer cannot tell whether a choice names a real school or company, the controller's word on it.

**Size:** a quarter day.

## 7. The tasks

Each task below is one slot (about a third of a working day at the institutions' pace, design 14.6) unless it says otherwise.

### Stream B

#### Task A1 (stream B): `WPCPM_People_Keys`, the shapes and minting

**Goal.** One class owns the shapes of an enrollment key and a mentor key and mints the site's own (design 3.8).

**Files.** Create `includes/modules/class-wpcpm-people-keys.php`, `bin/test-people-keys.php`. Must not touch the loader, `uninstall.php` or any file of stream A (3.3).

**Builds.** 4.2 exactly. Minting draws each of the 14 characters with `random_int( 0, 61 )` from `0-9A-Za-z`.

**Tests first** (`bin/test-people-keys.php`, new, a stand-alone suite in the style of `bin/test-lock.php`):

- `is_enrollment_key()` is true for `rec` and 14 letters and digits and for `enr` and 14; false for `mnt` and 14, for 13 and for 15 characters, for a hyphen or a colon inside, for a trailing newline, for an integer, an array and null.
- `is_mentor_key()` is true for `rec` and `mnt` and 14, false for `enr`; `is_site_key()` is true for `enr` and `mnt`, false for `rec`.
- 1,000 `mint_enrollment()` calls: each passes `is_enrollment_key()` and `is_site_key()`, starts `enr`, and all are distinct; the same for `mint_mentor()` with `mnt`.
- A minted key matches the report route's pattern as the source writes it: the suite reads `(?P<record>[A-Za-z0-9]+)` from `includes/modules/class-wpcpm-student-report-form.php` and matches the key against it.
- `STATUS_REMOVED` is `wpcpm_removed`.
- The source draws with `random_int(` and never with `rand(`, `mt_rand(` or `uniqid(` (read off the file).

**Keep working:** the battery (only `bin/test-roles.php` may fail, naming this file).

**Hands to:** A3 (key checks, `STATUS_REMOVED`), A7, A8, A12b, release 2's writers that mint. Report the require line for the loader and `uninstall.php`.

**Size:** a third of a slot. **Commit:** `People R1: one class for the enrollment and mentor keys, and the site's own`.

#### Task A2 (stream B): the source check of the key tests, its list pinned

**Goal.** A suite fails while a student or mentor key test it does not list calls `is_record_id(`, so no caller is missed as tasks move them (design 3.9).

**Files.** Change `bin/test-people-keys.php` only.

**Builds.** In the manner of the read-off-the-source checks in `bin/test-countries.php` and `bin/test-institution-history.php` (`code_without_comments()`, `token_get_all()`): for every file design 3.9 names, find each function whose body (comments removed) calls `is_record_id(` (through `WPCPM_Mentors_Sync::` or `WPCPM_Airtable::` or `self::`). Two lists in the suite, each row `file => function`: `$still` (the student and mentor key tests of 3.9, each row with the task that moves it) and `$institution` (the calls in the same files that test an institution's key, each with the reason `institution`). Not listed and not counted: `WPCPM_Mentor_Directory::listed()` and `WPCPM_Mentors_Sync::resolve_stored()` (design 3.9: they resolve link IDs, not keys) and `WPCPM_Mentors_Sync::is_record_id()` itself. A function that tests both a Students key and an institution key (the roster index's) is in `$still` for its student test and in `$institution` for the other, each counted by the call.

**Tests first:**

- Every function in `$still` exists in its file and calls `is_record_id(` (a stale row fails, naming it).
- Every function in the 3.9 files that calls `is_record_id(` is in `$still` or `$institution` (a new call fails, naming the file and function).
- `count( $still )` is pinned to the number found on the day, with a comment that each task of 3.9 removes its rows and lowers it; `$institution` is pinned the same way.
- The four retired Student Duplicate Finder files of 3.9 are in `$still` with the reason `retired with the Student Duplicate Finder`.

**Keep working:** A1's checks.

**Hands to:** A12b (its rows, on B), and every release 2 task that moves a caller (A29, A34 to A39, A42, A44, B9, B23).

**Commit:** `People R1: a source check of every key test of a student or a mentor`.

#### Task A7 (stream B): `wpcpm_mentor_rec` and `WPCPM_Mentor_Records`

**Goal.** One private record per mentor, never two per account (design 3.5).

**Files.** Create `includes/modules/class-wpcpm-mentor-records.php`, `bin/test-mentor-records.php`. Must not touch the privacy guard, the loader, `uninstall.php` (A writes them at M3).

**Builds.** 4.5 exactly. The post type's arguments as 4.1 says. `post_author` is the account (0 for none). The status `wpcpm_removed` is registered by A3; this class only writes it, and its suite stands the registration in.

**Tests first** (`bin/test-mentor-records.php`, new, with stand-ins for posts, post meta and users as `bin/test-institution-talk-notes.php` has them):

- The post type is registered private, not public, not in REST, not searchable, with no UI and a capability pair of its own.
- `fill()` of a new key writes every field given under its meta key, `post_status` `private`, `post_author` the `user_id` given, the title the key alone, and answers `written` true; `get()` answers the fields by name with `post_id`, `user_id`, `removed` false.
- A second `fill()` with the same hash writes nothing (no `update_post_meta()` call is made) and answers `written` false; a changed hash writes and stores the new hash.
- `fill()` refuses a bad key (`wpcpm_mrec_key`), a state that is not `active` or `inactive` (`wpcpm_mrec_state`), and a second record for an account that holds one under another key (`wpcpm_mrec_twice`).
- `find_by_key()`, `for_user()`, `all( 'active' )`, `all( 'inactive' )`, `all()`; a removed record is in none of them, and `find_by_key( $key, true )` finds it; every query names its statuses (the stand-in `get_posts()` records `post_status` and the suite checks it is never `any`).
- `remove()` sets the status `wpcpm_removed` and deletes nothing (no `wp_delete_post()` or `wp_trash_post()` call); `wpcpm_mrec_unknown` for an unknown key.
- Names in Polish, Romanian, Arabic and Japanese ("Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子") are stored and read back byte for byte.
- `delete_all()` removes every post of the type at both statuses, a removed one included, and its meta.
- No email, no Airtable request (a client that fails every request is handed over and asserted unused).

**Keep working:** the battery.

**Hands to:** A11, A12a, A10, A14b, A15a; release 2's B11, B12, A42. Report: the require, `WPCPM_Mentor_Records::init();` for `wpcpm_bootstrap()`, `WPCPM_Mentor_Records::delete_all();` for `uninstall.php`, and the privacy guard line.

**Commit:** `People R1: the site's record of a mentor`.

#### Task A8 (stream B): `wpcpm_person_note` and `WPCPM_Person_Notes`

**Goal.** Administrators' notes about a person are posts of their own, added and never edited (design 3.7).

**Files.** Create `includes/modules/class-wpcpm-person-notes.php`, `bin/test-person-notes.php`.

**Builds.** 4.6, in the shape of `WPCPM_Institution_Talk_Notes::add()` (`includes/modules/class-wpcpm-institution-talk-notes.php:147`), its length counted the same way and its text kept trimmed and as typed; its statuses 4.6's, not the talk notes' list.

**Tests first** (`bin/test-person-notes.php`, new, modeled on `bin/test-institution-talk-notes.php`):

- `add()` for an enrollment key and for a mentor key stores text, author, date and source; refusals `wpcpm_pnote_key` (an institution key, a lead key, a malformed key), `wpcpm_pnote_empty` (empty and spaces only), `wpcpm_pnote_long` (5,001 characters; 5,000 is taken).
- `for_key()` lists newest first, the ID breaking a tie; `count_for()`; `has_source( 'airtable-notes:recX' )` true after such a note, false before.
- `remove_for()` gives every note of a key `wpcpm_removed` and answers how many; they leave `for_key()`.
- The type is private as 4.1 says; `delete_all()` removes a removed note too.
- Nothing calls `add()` outside this class and its suite (read off `includes/`), since notes wait for release 2 (I11).

**Keep working:** the battery.

**Hands to:** A15a's `remove()` (notes by key); release 2's A50, B12, the import's notes. Report the require, the init, the uninstall call and the privacy guard line.

**Size:** a third to a half of a slot. **Commit:** `People R1: Administrators' notes about a person, a type of their own`.

#### Task A18 (stream B): screenshots fetched in the tick, stored, counted

**Goal.** Every Students Reports file is fetched in the tick whose read gave its link, stored privately, keyed by its Airtable attachment ID, and counted; the account's own screenshots are copied and left in place (design 7.2, I12).

**Files.** Create `includes/modules/class-wpcpm-people-files.php`, `bin/test-people-files.php`. Must not touch the students sync or the fill (A16b calls this class).

**Builds.** 4.10. `list_page()` records, for each attachment in each of `file_columns()` of each row, `array( 'row' => rec, 'column' => name, 'link' => url, 'name' => filename, 'type' => mime, 'size' => int )` in `wpcpm_people_files` under its attachment ID; a listed one with a new link takes the new link. `fetch_listed()` fetches each listed, unstored attachment while `microtime( true ) < $deadline` (0: no deadline) and `may_fetch()` is true: `wp_remote_get()` of the link into a temporary file, then an image (`image/*`) through `WPCPM_Image_Upload::accept( $path )` (`includes/class-wpcpm-image-upload.php:63`) and `::store( $accepted, $name, 0, $title, array( 'private' => true, 'generated_name' => true ) )` (`:164`), any other file through `WPCPM_Private_Files::store( $bytes, $extension )` (`includes/class-wpcpm-private-files.php:404`). A failure is kept with why and is fetched again once a later `list_page()` gives a fresh link. `copy_account_images()` reads `WPCPM_Student_Report_Form::META_IMAGES` (`_wpcpm_report_images`) of the account and answers its entries by column; it writes nothing on the account.

**Tests first** (`bin/test-people-files.php`, new):

- `file_columns()` equals the `multipleAttachments` columns of the refreshed `bin/fixtures/reports-table-fields.json`, byte for byte (the suite reads the JSON), and there are 13.
- `list_page()` on two pages lists each attachment once by its ID; the same ID again with a new link updates the link and counts nothing new.
- `fetch_listed()` stores an image through the image path with `private` and `generated_name` on and author 0, and a PDF through the private files path; each stored entry keeps attachment ID, or path, sha256 and size; a fetch that answers 403 is counted failed with its status and fetched again after a new listing; a deadline in the past fetches nothing and answers `left`.
- With the environment `local` or `development` (`may_fetch()` false) nothing is fetched and every listed file is counted as listed, not stored.
- `for_cells()` answers the stored entries by column and leaves unstored ones out; with an author above 0 it gives a stored image whose author is 0 that author, and leaves one with an author alone.
- `copy_account_images()` answers the account's entries by column and the account's `_wpcpm_report_images` is unchanged after (no `update_user_meta()` or `delete_user_meta()` call).
- `progress()` counts listed, stored and failed per column.
- No email; no Airtable write; the option is written with autoload off.

**Keep working:** `php bin/test-image-upload.php`, `php bin/test-private-files.php`, `php bin/test-report-images.php`, the battery.

**Hands to:** A15a (`for_cells()`, `copy_account_images()`), A16b (`list_page()`, `fetch_listed()`), A19 (`progress()`), A22 (`--files`). Report the require line.

**Commit:** `People R1: the report screenshots fetched while their links hold, stored privately and counted`.

#### Task A11 (stream B, moved by the plan): `WPCPM_People_Views`, the list view and the roster rows

**Goal.** The list view every count and list reads is built from the record and kept narrow, and each school's roster rows are computed from it, never written while the setting is off (design 4, 13.3).

**Files.** Create `includes/modules/class-wpcpm-people-views.php`, `bin/test-people-views.php`. Must not touch the loader or `uninstall.php` (A writes them at M3).

**Builds.** 4.8's `build_list()`, `list_view()`, `write_list()`, `roster_rows_for()`, `rosters()`, `write_rosters()` and its refusal rule. A roster row holds exactly `WPCPM_Roster_Index::KEYS` (`includes/class-wpcpm-roster-index.php:63`), `record_id` the enrollment's Students row ID, its `status` the state's `airtable_words()`; enrollments with no Students row have none. Built on Tuesday after M2 at 13:00, with the real `WPCPM_Enrollments` and `WPCPM_Enrollment_States`; `WPCPM_Mentor_Records` is B's own.

**Tests first** (`bin/test-people-views.php`, new, from a stand-in record of six enrollments at two schools and two mentors, one enrollment removed, one made from a report row alone):

- `build_list()`: five enrollment rows with exactly the twelve fields of 4.8 and two mentor rows with exactly the eight; no answer, note, feedback, file, reason, tutor or accessibility key in any row; the removed one left out.
- `write_list()` writes `wpcpm_people_list` with autoload off; `list_view()` reads it back; with none stored it builds.
- `roster_rows_for()` of School A: one row per enrollment there that has a Students row, keyed by that Students ID, each with exactly `KEYS`, its status the Airtable words (a Developer Track enrollment says "Developer Track", a graduated one "Graduate"); the report-row-alone enrollment has none; a Spam enrollment is kept out as `NEVER_SHOWN` keeps it out today.
- `rosters()` gives `by_institution`, `unlinked` and `counts`, the counts equal to `WPCPM_Cohort::participation()` of the rows per cohort key.
- With the setting off, `write_rosters()` answers `wpcpm_people_views_off` and its sentence and writes no option (the stand-in `update_option()` records nothing); with the token `FOR_SWITCH` it calls `write_all()` with the computed rows, the stored reconciliation unchanged and now as the read time.

**Keep working:** `php bin/test-roster-index.php`, `php bin/test-institution-roster.php`, the battery.

**Hands to:** A12a, A10, A15a (`write_list()` after each apply), release 2's A33 (the whole rebuild and `wp wpcredits people_views --rebuild`, closed by the plan as release 2's), A48. Report the require.

**Commit:** `People R1: the list view of the record, and each school's roster rows computed from it`.

#### Task A12b (stream B, moved by the plan): the roster index on the keys

**Goal.** The roster index takes a site key for a Students row, so release 2's enrollments made on the site have roster rows (design 3.9).

**Files.** Change `includes/class-wpcpm-roster-index.php` (4.14's key tests only), `bin/test-roster-index.php`, `bin/test-people-keys.php` (A2's rows of the roster index removed, its count lowered). Needs nothing of stream A's: only `WPCPM_People_Keys` (B's own A1).

**Builds.** The roster index's Students key tests of 4.14, each to `WPCPM_People_Keys::is_enrollment_key()` with the fallback; the institution key tests unchanged.

**Tests first:**

- `bin/test-roster-index.php`: a row keyed `enr` and 14 is kept by `insert()`, `update()`, `clean_rows()` and `write_all()`; a `rec` row is kept as before; a malformed key is dropped as before; the institution key tests still refuse an `enr` institution; every existing check of the suite passes unchanged, with `class-wpcpm-people-keys.php` loaded and without it.
- `bin/test-people-keys.php`: the roster index's rows are gone from `$still` and its count lowered by them.

**Keep working:** `php bin/test-roster-index.php`, `php bin/test-institution-roster.php`, `php bin/test-institution-roster-view.php`, `php bin/test-semester-report.php`, the battery.

**Hands to:** A11, A12a (rows written in site mode); release 2's site-made enrollments.

**Commit:** `People R1: the roster index takes a site key for a student`.

#### Task A12a (stream B, moved by the plan): views, the mentees' lists, the mentor cards, the account keys

**Goal.** Every copy a reader reads today can be computed from the record, field for field, and is written only in site mode (design 4, 5, I8).

**Files.** Change `includes/modules/class-wpcpm-people-views.php`, `bin/test-people-views.php`. Built on Wednesday morning, after M2 at 13:00 on Tuesday brought A4's `WPCPM_Enrollments::by_person()` and `::current_of()` and A5's words.

**Builds.** 4.8's `mentees_for()`, `mentor_card_for()`, `account_keys_for()`, `directory()`, `sponsorship()`, `write_mentees()`, `write_account_keys()`, `write_directory()`. A mentee row has the keys the mentors sync writes into `wpcpm_mentees` today (`includes/modules/class-wpcpm-mentors-sync.php`, the row built near line 2001: `record_id`, `name`, `email`, `email_key`, `status`, `is_past`, `start`, `end`, `institution`, `profile`, `username`, `slack`, `team`, `website`, `hours`, `link`, `tutor`, `field_of_study`, `accessibility`, `mentor_ids` and the rest of that array), `record_id` the enrollment key, `is_past` true for a closed enrollment, `link` and `accessibility` '' (section 5, item 7).

**Tests first:**

- `mentees_for()` of Mentor A: one row per enrollment whose mentor is Mentor A's key, current and past, with exactly today's keys and `is_past` true for the closed ones; Mentor B's list holds none of them.
- `mentor_card_for()` of an enrollment with a mentor has the shape of `wpcpm_student_mentor`; with no mentor, an empty card.
- `account_keys_for()` of a student with a current enrollment: `wpcpm_student_record_id` its key, `wpcpm_student_active` `1`, the program row's status the track's words, its start, end, hours, institution and mentor; of a graduate with no current one: the latest's key, `0`, "Graduate"; of a mentor: `wpcpm_mentor_record_id`, `wpcpm_mentor_active`, the two counts.
- `directory()` and `sponsorship()` have the shapes of `WPCPM_Mentor_Directory::OPTION` and `WPCPM_Mentors_Sync::OPT_SPONSORSHIP` as the mentors sync writes them, from the active records only for the directory.
- With the setting off, each of the three writers answers `wpcpm_people_views_off` and writes no user meta and no option; with `FOR_SWITCH` or the setting on they write exactly the computed values.

**Keep working:** A11's checks, `php bin/test-mentors-sync.php`, `php bin/test-mentors-dashboard.php`, the battery.

**Hands to:** A10, A19; release 2's A31 (step 4) and the per-person rebuild.

**Commit:** `People R1: the mentees' lists, the mentor cards and the account keys computed from the record`.

#### Task A21 (stream B): `people_import`, read and plan, `--save`, `--from`, `--dry-run`

**Goal.** One command reads what the fill does not carry and plans it, saves a read outside every repository and outside the site, and plans from a saved read on a rehearsal copy (design 7, 7.3, 7.4's archived rows, 14.4).

**Files.** Create `includes/modules/class-wpcpm-people-move.php`, `bin/test-people-move.php`. Change `includes/modules/class-wpcpm-institutions-move.php` (4.14 only: two `private` to `public`). Must not touch `class-wpcpm-cli.php` (the wrapper goes to A).

**Builds.** 4.12's `ready()`, `read()`, `read_file()`, `save()`, `plan()`, `summary()`. The Mentors application columns (Teacher from a participating institution?, Anything else, GPL & Trademark, Privacy Policy Compliance, and the directory columns of 3.5) are named in a constant and pinned against the refreshed `mentors-table-fields.json`. A Vetted - positive row plans an application whose fields come from the row and whose selection is dated by the row's created time with actor 0, unless `WPCPM_Mentor_Application::email_hash()` (`includes/modules/class-wpcpm-mentor-application.php:395`) of its address already has an application, which is then listed as `application_exists` and left as it is (design 3.6). Declined, Needs more information and Dropped out rows and the row with no status are planned into `archived_mentors` (decision 13). No Notes cell, no `HELD` column and no record comment is read. Built on Tuesday morning, before M2: `WPCPM_People_Fill::COLUMNS` is real (A13, on B since M0), and A21 needs nothing else of A's; `WPCPM_People_Fill`'s `last_complete()` is not built until A15b, so the suite stands in **the whole** `WPCPM_People_Fill` class (with A13's `COLUMNS` copied into the stand-in from the merged file) until M5, whose follow-up removes it.

**Tests first** (`bin/test-people-move.php`, new, in the style of `bin/test-institutions-move.php`, its client `Move_Client` the model):

- `ready()` refuses a write run whose last complete fill is 31 minutes old with `wpcpm_people_stale` and its sentence, takes one 29 minutes old, and takes a saved read of any age on a `local` copy; a dry run asks nothing (no `ready()` call is made for `--dry-run` with or without `--save`).
- `read()` reads Students, Students Reports, Feedback and Mentors to the last page with the fill's columns and the application columns; the recorded requests name no `HELD` column (the suite checks every `fields[]` of every request against `HELD`) and call no comment endpoint.
- `save()` refuses a folder inside a git work tree, inside the plugin's folder and inside WordPress's (the institutions' codes), and writes mode 0600; `read_file()` of what `save()` wrote answers the same read.
- `plan()`: three Vetted - positive rows (one whose address has an application) plan two applications and one `application_exists`; one each of Declined, Needs more information, Dropped out and no status plan four archived mentors; Active and Inactive rows plan nothing (the fill carries them).
- `summary()` prints counts only: no name, address or record ID in any line.
- The two helpers of `WPCPM_Institutions_Move` are public and `bin/test-institutions-move.php` is green.
- No email, no Airtable write, nothing written on the site by any of these methods.

**Keep working:** `php bin/test-institutions-move.php`, `php bin/test-mentor-application.php`, the battery.

**Hands to:** A22, A23; the release 1 rehearsal (section 8). Report the require line.

**Commit:** `People R1: wp wpcredits people_import reads and plans what the fill does not carry`.

#### Task A22 (stream B): `people_import`, apply (a rehearsal copy only), idempotent, `--since-last`, `--files`, the command

**Goal.** The import writes what it planned once, however often it runs, and in release 1 writes only on a rehearsal copy (design 7, 7.3; section 5, item 14).

**Files.** Change `includes/modules/class-wpcpm-people-move.php`, `bin/test-people-move.php`.

**Builds.**

- `may_write()` and `apply()` as 4.12 says: `may_write()` first; then each planned application through `WPCPM_Mentor_Application::store( $fields, WPCPM_Mentor_Application::STATE_NEW, $signals, $consent )` (`:349`; `store()` takes only new, held or spam), then `WPCPM_Mentor_Application::decide( $id, WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::EVENT_SELECTED, 0, '', $created )` (`:440`) with `$created` the row's created time; the Mentors row's record ID in `META_IMPORTED` (`_wpcpm_mapp_people_import`), never in `META_AIRTABLE`. A second run finds an application by `META_IMPORTED`, then by the address hash.
- `--since-last` (`read()`'s `since`): only rows whose hash differs from `wpcpm_people_import_seen`, written after a write run.
- `--files` (closed by the plan; the design names the option without saying what it does): a write run also lists and fetches, in the same process and while the links it just read hold, the screenshots of the Students Reports rows it read, through `WPCPM_People_Files::list_page()` and `::fetch_listed( 0 )`; on a dry run it counts them and fetches nothing; without it, the import leaves the files to the fill.
- `command()` as 4.12 says, and the two-line wrapper handed to A in the report.

**Tests first:**

- With the environment `production` or `staging`, `apply()` answers `wpcpm_people_import_live` and its sentence and writes nothing; with `local`, it writes.
- On `local`: `apply()` writes two applications at `selected`, each with an `EVENT_SUBMITTED` and an `EVENT_SELECTED` event (the selected one dated by the row's created time, actor 0), the Mentors record ID in `_wpcpm_mapp_people_import` and nothing in `_wpcpm_mapp_airtable`; a second `apply()` of the same plan writes none; a run stopped after the first application and run again writes the second only.
- `--since-last`: with one row changed since the last write run, the plan holds that row alone; with none, an empty plan and the summary says so.
- `--files` on a write run lists every attachment of the rows read and calls `fetch_listed( 0 )` once; on a dry run it counts them and calls no fetch; without it, neither is called.
- `command()` (with a stand-in `WP_CLI` class): a write run without `--yes` writes nothing and prints "Nothing was written. Run the command again with --yes to write it."; `--dry-run --save=-` writes the read to standard output and the summary to standard error; `--skip-comments` and `--comments-only` are not options of release 1's command (its docblock and its parsing name neither).
- No email, no Airtable write, no account; no recorded request names a `HELD` column.

**Keep working:** A21's checks, `php bin/test-mentor-application.php`, `php bin/test-mentor-checker.php`, the battery.

**Hands to:** A at M4 (the wrapper); the weekly `--since-last --dry-run` runs from 10 December; release 2's task of section 5, item 14 (lifting `may_write()`), and its notes and comments beside B7, B8.

**Commit:** `People R1: the import writes the selected applications once, on a rehearsal copy only`.

#### Task A23 (stream B): `--archive`

**Goal.** One private archive file set of what does not come over, without the held columns, written once during the shadow weeks (design 7.4, decision 11, D12).

**Files.** Change `includes/modules/class-wpcpm-people-move.php`, `bin/test-people-move.php`.

**Builds.** `archive( $airtable, $path, $options )`: `$path` is the manifest's file; each table's document is written beside it as `<path>.<table>.json`, a part above `part_bytes` (default `PART_BYTES`) as `<path>.<table>.<n>.json` (`part` writes that part only). Refused, as `save()`, inside a repository or the site; every file mode 0600. Holds: every Lessons row with its columns but the `HELD` ones (`HELD['lessons']`), paged to the end (the manifest says the count, which settles whether 2,001 was a cap), each Lessons file inside as its name, type, size and bytes in base64; the DELETED columns and the eleven grade columns of Students Reports (names pinned against the refreshed fixture); the mentors' four feedback lookups; the Tutors table's two phone columns (names from `archive-tables-fields.json`); the archived Mentors rows, the Duplicated rows and the Feedback rows whose lowercased Email matches no Students or Students Reports row's (closed by the plan: computed here), each with every column but the `HELD` ones; every Post-Grad Snapshots row. No certificate code column is archived (section 2). The manifest: per table the row count, the file names, each file's sha256 and size, the read time, and the line "Held columns are not in this archive; they come with release 2.". Nothing is written on the site.

**Tests first:**

- A path inside a git work tree or the site is refused with the institutions' codes; mode 0600 on every file.
- From a stand-in base of three Lessons pages, the Lessons document holds every row of every page, no `HELD` column, and each file's bytes in base64; the manifest's counts and sha256 match the files.
- With `part_bytes` set small by the test, the Lessons document is split into parts; `part` writes only that part.
- The column names of the DELETED, grade and phone columns are each in the refreshed fixtures.
- A Feedback row with an address no student row has is in the archive without its free text answers; one with an address a Students row has is not.
- No recorded request names a `HELD` column or a certificate code column (found by `WPCPM_People_Fill::CODE_PREFIX`), and no comment endpoint is called.
- Nothing written to options, posts or meta; no email; no Airtable write.

**Keep working:** A21's and A22's checks.

**Hands to:** the controller (the archive is written on live on the product owner's word, piped over ssh into `~/Projects/wpcredits-airtable-exit/`, and committed nowhere); release 2 (the held columns' archive, beside B7, B8).

**Commit:** `People R1: the private archive of the lessons and the columns that do not come over`.

#### Task A20 (stream B, moved by the plan): the Watch card "Students and mentors move"

**Goal.** Administrators read the report on the Watch view (design 9.4, 14.3).

**Files.** Create `includes/modules/class-wpcpm-people-move-card.php`, `bin/test-people-move-card.php`. Change `includes/modules/class-wpcpm-administrators-dashboard.php` (`VIEW_CARDS['watch']` gains `people-move`, first; `render_watch()` draws the card first, from `WPCPM_People_Parity::read()` when the class is loaded, else from `array()`), `bin/test-administrators-dashboard.php` (its Watch cards' pin). Must not touch `class-wpcpm-administrators-cards.php`.

**Builds.** 4.13, with `WPCPM_Dashboard_Card` and `WPCPM_UI` only, folded like the other Watch cards. It takes the report array of 4.11; the class `WPCPM_People_Parity` is B's A19, built after it (the suite needs none: it hands `render()` arrays). The words, from design 9.4:

- Title "Students and mentors move".
- The phrase, two counted parts: "%d row blocks the move" / "%d rows block the move", then "%d is good to know." / "%d are good to know.", joined by a comma and a space (closed by the plan).
- The blocking rows as a table (`WPCPM_UI::table_open()`): columns "Case", "Who", "Airtable rows", "What to do"; the record IDs as plain text, comma separated, never a link.
- A closed inner fold "Good to know", the same table.
- The counts: persons, enrollments by state (each state's one word), mentors by state, files listed and stored.
- The last fill's facts: when it finished, whether it was complete, and its error or "skipped" (4.9), so a fill that failed inside a sync shows here and never on the Sync tab.
- With nothing blocking: "Nothing blocks the move. The last fill finished %s." (the date and time with "UTC", written as design 8.2 writes a time: weekday, date, hour, then "UTC").
- Before any fill (closed by the plan): "No fill has run yet. It runs at each sync once Fill the site's record from Airtable at each sync is ticked on Settings > Advanced, and wp wpcredits people_fill runs one at once."
- The case words for the "Case" column and the "What to do" sentences (closed by the plan, from design 3.1, 3.2 and 6.3): `cannot_pair` "Rows that cannot be paired" / "Fill in the Students row's Students Reports link, or correct the status or start date of the wrong row."; `two_current` "Two current enrollments" / "Close one of them in Airtable, or correct its status."; `adoption_blocked` "The account belongs to someone else" / "Give the student's rows an address of their own."; `unknown_status` "A status the site does not know" / "Give the row a status the site knows."; `status_disagree` "The two tables disagree" / "Make the two tables agree on the status."; `link_disagrees` "The link and the address disagree" / "Check the Students Reports link: it names another row than the address does."; `answers_differ` "The site and the record differ" / "Correct the row in Airtable; the next fill compares again."; `same_person` "Possibly the same person" / "Each account stays held by its own address."; `two_usernames` "Two WordPress.org usernames" / "Placed by the address."; `past_take` "A past take of the same track" / "Kept as a past take."; `feedback_no_course` "Feedback with no course" / "Placed on the earliest enrollment."; `feedback_no_student` "Feedback with no student" / "Kept in the archive."; `broken_link` "A link to a row that is gone" / "The field is left empty."; `gone` "Gone from Airtable" / "It stays on the site."; `application_exists` "An application already on the site" / "The application on the site is left as it is."; `no_track` "No track recorded" / "Recorded as Not recorded.".
- Drawn on the Watch view, which only Administrators reach; it adds nothing to the Watch menu's badge in release 1 (closed by the plan).

**Tests first** (`bin/test-people-move-card.php`, new, and `bin/test-administrators-dashboard.php`):

- `VIEW_CARDS['watch']` begins with `people-move`; `view_of( 'people-move' )` is `watch`; the Watch view draws the card first, and draws it with "No fill has run yet." when `WPCPM_People_Parity` is not loaded.
- With one blocking row and two good to know: the phrase "1 row blocks the move, 2 are good to know."; with two and one: "2 rows block the move, 1 is good to know."; the table's four columns; the fold closed; the counts; the last fill's facts.
- With none blocking: "Nothing blocks the move. The last fill finished" and the time with "UTC".
- No `airtable.com` in the markup; no `<a` around a record ID; every string escaped (a name with `<b>` printed as text).
- The markup uses only the shared parts' classes (the suite compares the class names against `assets/css/parts.css`, as `bin/test-ui-parts.php` does).
- No sentence of the card starts with "Please" and none names the role by any word but "Administrators" (read off the class).

**Keep working:** `php bin/test-administrators-dashboard.php`, `php bin/test-ui-parts.php`, `php bin/test-dashboard-card.php`, `php bin/test-overview.php`, the layout harness, the battery.

**Hands to:** release 2's A27 (the freeze's steps on the card) and A45 (the doubtful welcomes' list); the dashboard file goes back to A after M6. Report the require.

**Commit:** `People R1: the Watch view's card Students and mentors move`.

#### Task A19 (stream B, moved by the plan): `WPCPM_People_Parity` and `people_parity`

**Goal.** After each fill the site keeps a report of the fill's problems and of every difference between what the site shows now and what the record would show (design 6.2, 6.3's rehearsal counts).

**Files.** Create `includes/modules/class-wpcpm-people-parity.php`, `bin/test-people-parity.php`. Must not touch `class-wpcpm-people-fill.php` (A15b calls `build()` and `save()`) or the CLI (the wrapper goes to A).

**Builds.** 4.11, on Friday 4 December after M5, with the real `WPCPM_People` (its record branch) and `WPCPM_People_Fill`. `build( $plan )`:

1. The plan's problems, each with `blocks`.
2. For every student account (`wpcpm_student_program` exists): `WPCPM_People::program_row()` with `SOURCE_COPIES` against `SOURCE_RECORD`, field by field: name, address (compared lowercased), status, track, start, end, institution, hours, mentor; the mentor card. For every mentor account: its list by keys and past flags (section 5, item 7). For every institution: its roster rows by `record_id`, each pair's school, tutor and dates, counted as `school_differs`, `tutor_differs`, `dates_differ`. The counts by state. Each subject that differs is one `answers_differ` problem, blocking, with the fields named.
3. Files: `WPCPM_People_Files::progress()`.
4. The counts of 4.11.

`command()` prints `lines()`: the counts, then each blocking row (case, who, record IDs, what to do), then the good to know rows; with `--counts`, the counts only, with no name, address or record ID (for the rehearsal's report). The wrapper handed to A: `public function people_parity( $args, $assoc_args ) { WPCPM_People_Parity::command( $args, $assoc_args ); }`, its docblock's examples running `wp wpcredits people_parity` and `wp wpcredits people_parity --counts`.

**Tests first** (`bin/test-people-parity.php`, new, on a stand-in site of three students, two mentors and one school and a record that agrees with it):

- An agreeing record gives no `answers_differ` row and `answers_compared` equal to the accounts and institutions compared.
- One student's start changed in the record: one `answers_differ` row naming `start`, blocking; the copies' and the record's values kept in `answers`.
- One mentor's list with one more key in the record: one row for that mentor; a list that differs only in `link` or `accessibility` gives none.
- A roster pair whose tutor differs counts `tutor_differs` once; an enrollment from a report row alone is not compared and not flagged.
- The plan's problems are carried with their `blocks`; `blocking()` and `good_to_know()` split them.
- `lines( $report, true )` holds no name, no address and no record ID (the suite's markers searched for).
- `save()` writes autoload off; `read()` answers `array()` before the first.
- `command()` with `--counts` prints the counts only (a stand-in `WP_CLI`).

**Keep working:** the battery.

**Hands to:** A at M6 (the wrapper; A15b's guarded call finds the class); the rehearsals; release 2's A26 (condition 5).

**Commit:** `People R1: the report of differences after each fill, and its command`.

### Stream A

#### Task A5: `WPCPM_Enrollment_States`, the map, the one words, the tones, the allowed moves (pure)

**Goal.** One state, one name everywhere, and the one table of who may move an enrollment where (design 3.3).

**Files.** Create `includes/modules/class-wpcpm-enrollment-states.php`, `bin/test-enrollment-states.php`. Change the loader and `uninstall.php` (the require).

**Builds.** 4.3 without `move()`, Reopen as 4.3 says. No WordPress call but `__()`.

**Tests first** (`bin/test-enrollment-states.php`, new):

- `states()` is the nine keys in design 3.3's order with exactly its words, tones and current flags; `current_states()` and `closed_states()` partition them.
- `from_airtable()` with the stand-in track statuses "In Sensei", "In Sensei 50h", "Developer Track", "Designer Track", "Foundations Track", "Intro to Contribution", "Translator Track" and "Institution track" (the fixtures' neutral label for one school's track): each is `enrolled`; '' and "Interested" are `registered`; "In Sensei Self-onboarding" is `enrolled`; "Paused", "Pending graduation", "Graduate", "Dropped out", "Not moving forward", "Fail", "SPAM" map to their states; "Duplicated" is `archived`; "Institution 84" and "Somewhere" are ''; " Paused " (spaces) is `paused`.
- `airtable_words()`: `enrolled` with "Developer Track" is "Developer Track"; each closed state's fixed words; `registered` ''.
- `words()` of `graduated`, `not_moving_forward` and `failed` equal `WPCPM_Program::status_words()` of "Graduate", "Not moving forward" and "Fail" (the real class, `includes/class-wpcpm-program.php:88`, with an empty label filter).
- `allowed()`: every move of design 3.3's table but Reopen is allowed on `manager` and `system`; every pair from a current state not in the table is refused on every ground; from each closed state, every current state is allowed on `manager` and `system` and refused on `student` and `member`, and every closed state is refused on every ground; `student` only `enrolled` to `pending`; `member` only `enrolled` to `dropped_out` and to `graduated`.
- `moves_from( 'registered', 'manager' )` is `enrolled`, `not_moving_forward`, `spam`, in that order; `moves_from( 'graduated', 'manager' )` is the four current states; `moves_from( 'graduated', 'member' )` is empty.

**Keep working:** `php bin/test-student-program.php`, `php bin/test-roles.php`, the battery.

**Hands to:** A6, A11, A12a, A14a; stream B at M2 (the words for A12a, B3 and B4).

**Size:** a half to a whole slot. **Commit:** `People R1: an enrollment's states, their one words and the moves between them`.

#### Task A13: `WPCPM_People_Fill::plan()`, finding the account and pairing the rows (pure)

**Goal.** The fill finds each person's account by stamp, then address, never by login, refuses the accounts the students sync's fence refuses, and pairs each Students row with its Students Reports row by design 3.2's rule, listing every row it cannot pair (design 3.1, 3.2, 6.3). Only the pure parts and the account part of `context()`: the record's part of `context()` is A15b's.

**Files.** Create `includes/modules/class-wpcpm-people-fill.php`, `bin/test-people-fill.php`. Change the loader and `uninstall.php` (the require), `includes/modules/class-wpcpm-students-sync.php` (4.14: `adoption_block()` and `foreign_stamps()` public, nothing else), `bin/test-fixtures.php` (pins `COLUMNS['students']`, `COLUMNS['reports']` and `HELD` against the refreshed fixtures).

**Builds.** `COLUMNS` for Students and Students Reports with every column design 3.2's table names, byte for byte the refreshed fixtures', **except the certificate code columns**, which are found at run time by `CODE_PREFIX` (section 2); the Students Reports answer columns are the columns of every live track's questions, read at run time from `WPCPM_Student_Report_Form::fields( $track )` (`includes/modules/class-wpcpm-student-report-form.php:147`), plus the chat handle column, Personal Website URL and Main Contribution Team, which are in `COLUMNS`. `HELD` as 4.9 says. `context()`'s account part and `plan( $rows, $context, $seal )`'s account finding and pairing:

1. An account is found by `wpcpm_student_record_id` equal to the Students Reports ID, else to the Students ID, else by the account's lowercased email equal to the row's lowercased email. Never by login, by display name or by WordPress.org username.
2. An account found by its address that `WPCPM_Students_Sync::adoption_block()` refuses (a mentor's stamp, an institution member's stamp current or `_was`, a role other than Student or Subscriber) places nothing for that address: one `adoption_blocked` problem, blocking, note "The account of this address is a mentor's, a school member's, or holds another role. Give the student's rows an address of their own." (design 6.3).
3. Two accounts with the same WordPress.org username, or the same name at one school: `same_person`, not blocking, note "Possibly the same person"; each stays held by its own address.
4. One address whose rows carry two WordPress.org usernames: `two_usernames`, not blocking, placed by the address.
5. No account: placed with `user_id` 0, counted `no_account`, not listed.
6. Pairing per address: (1) a Students row whose "Students Reports" link names a report row pairs with it; (2) else by the same status (design 3.3's state; the Students row's Pending graduation counts as the report's track), then the same track, then the nearest start date within `PAIR_DAYS`; (3) a Students row left alone is an enrollment of its own, a report row left alone is one of its own (school, tutor and dates from the report row). When two rows of one address match a third equally, or step 2 finds more than one answer: `cannot_pair`, blocking, every record ID listed, none of them placed.
7. For every pair made by the address join whose Students row holds a "Students Reports" link: the link's row against the address join's choice; each disagreement `link_disagrees`, blocking, and counted.

**Tests first** (`bin/test-people-fill.php`, new; rows built from the refreshed fixtures' column names; accounts and meta as stand-ins; the plan run on arrays alone, with a stand-in sealer and `json_encode` as the context's encoder):

- An account stamped with the report row's ID is found though its email differs; one stamped with the Students ID likewise; with no stamp, the account whose email equals the row's in another case is found.
- An account whose login equals the row's WordPress.org username and whose email differs is not found; the row is held by address (`user_id` 0).
- An address-found account with a mentor's stamp, one with an institution member's stamp, one with `_was` stamp and one with the Administrator role each give `adoption_blocked` with the design's note and place nothing; a Subscriber is adopted.
- Two accounts with one WordPress.org username give `same_person`, not blocking, both kept.
- Pairing: a pair by the link; a pair by address and status; by track; by the nearest start (10 days apart taken, 20 days apart not); a Students row alone; a report row alone.
- Two takes of one track by one address, no links, same status: they tie, `cannot_pair` blocks, both IDs listed, neither placed; the same two with the link filled in pair by the link.
- A link that names another row than the address join chose: `link_disagrees`, blocking, counted once.
- `counts`: `paired_link`, `paired_status`, `paired_track`, `paired_date`, `students_alone`, `reports_alone`, `unpaired`, `link_disagrees` as built.
- `plan()` is pure: during it no stand-in WordPress function is called (each records its calls), no request is made and no mail is sent.
- `bin/test-fixtures.php`: every column of `COLUMNS['students']` and `COLUMNS['reports']` and of `HELD` is in its refreshed fixture, byte for byte; no column of `COLUMNS` starts with `CODE_PREFIX` (case-insensitively); the reports fixture has exactly three columns that do.

**Keep working:** `php bin/test-students-sync.php`, `php bin/test-provision-conflict.php`, `php bin/test-fixtures.php`, the battery.

**Hands to:** A14a, A14b, A15b, A16b (`CODE_PREFIX`); stream B at M0 (`COLUMNS` for A21).

**Size:** a whole slot, the largest of the release; if it runs past it, the account finding (rules 1 to 5) is committed alone and the pairing (rules 6 and 7) is a second commit the same day, each reviewed alone. **Commit:** `People R1: the fill finds each account by stamp then address, and pairs the two student tables`.

#### Task A3: `wpcpm_enrollment`, insert, get, find by key and by old IDs

**Goal.** An enrollment is a private post with every field in meta, found by its key or an old Airtable ID (design 3.2, 3.8, 4).

**Files.** Create `includes/modules/class-wpcpm-enrollments.php`, `bin/test-enrollments.php`. Change the loader (require; `WPCPM_Enrollments::init();` in `wpcpm_bootstrap()`), `uninstall.php` (require; `WPCPM_Enrollments::delete_all();`; `'wpcpm_people_'` and `WPCPM_Enrollments::LOCK_PREFIX` added to the prefix list at `uninstall.php:396`), `includes/class-wpcpm-privacy-guard.php` (`private_post_types()` gains `WPCPM_Enrollments::POST_TYPE`), `bin/test-privacy-guard.php` (its pin, line 182: seven types), `bin/test-uninstall.php`.

**Builds.** 4.4's `init()`, `register_post_type()`, `register_post_status()`, `insert()` (without the one-current rule, A4), `get()`, `find_by_key()`, `delete_all()`. Keys through `WPCPM_People_Keys` (merged at M1).

**Tests first** (`bin/test-enrollments.php`, new):

- The post type's arguments are 4.1's; the status `wpcpm_removed` is registered with 4.1's arguments.
- `insert()` of a `rec` key and of an `enr` key: post status `private`, author the `user_id` given (0 for a person with no account), title the key, every field under its meta key, the email lowercased and trimmed, `_wpcpm_enr_airtable` as one row per non-empty ID (`students:`, `reports:`, `feedback:`); `get()` answers them by field name with `post_id`, `user_id`, `removed`, and `airtable` back in its array shape.
- Refusals: a malformed key (`wpcpm_enr_key`), a held key (`wpcpm_enr_exists`), an unknown field (`wpcpm_enr_field`), an unknown state (`wpcpm_enr_state`); each writes nothing.
- `find_by_key()` by the key, by the Students Reports ID, by the Students ID; 0 for an unknown one; a post given `wpcpm_removed` is not found unless asked with `$with_removed`; every query names its statuses, never `any`.
- A report answer "Zażółć gęślą jaźń" and a file name "zrzut-ekranu-łąka.png" are stored and read back byte for byte.
- `bin/test-privacy-guard.php`: the list holds `wpcpm_enrollment` beside the six.
- `bin/test-uninstall.php`: two seeded enrollments, one of them at `wpcpm_removed`, and their meta are gone after the uninstaller; one seeded option of each new prefix (`wpcpm_people_list`, `wpcpm_people_stage_reports_1`, `wpcpm_person_12`, `wpcpm_people_fill`) is gone.
- No option is written by `insert()`.

**Keep working:** `php bin/test-privacy-guard.php`, `php bin/test-uninstall.php`, `php bin/test-roles.php`, the battery.

**Hands to:** A4, A6, A10, A11, A12a, A15a; stream B at M2.

**Commit:** `People R1: the site's record of an enrollment, found by its key or an old Airtable ID`.

#### Task A9: `WPCPM_People`, the off branch, the doors on the old getters

**Goal.** One reader of students and mentors exists, every old getter asks it first when it is loaded, with every answer unchanged (design 5).

**Files.** Create `includes/modules/class-wpcpm-people.php`, `bin/test-people-reader.php`. Change the loader and `uninstall.php`, `includes/modules/class-wpcpm-students-sync.php` (the four doors and the four `*_copy()` readers), `includes/modules/class-wpcpm-mentors-dashboard.php` (the door and `mentees_copy()`). Must not touch `WPCPM_Roster_Index` (B's in release 1), `logged_count()` (section 5, item 6), any caller of the getters, or `bin/test-people-keys.php` (B's).

**Builds.** 4.7's class with the copies branch; with `SOURCE_RECORD` each method answers an empty answer (`array()`, `null`, `false`, `0`) until A10. The doors as 4.7 says, each guarded by `class_exists( 'WPCPM_People' )`: each getter's body moves, character for character, into its `*_copy()` reader, and the getter becomes the guarded call.

**Tests first** (`bin/test-people-reader.php`, new, with a stand-in site of Student A, Student B and Student C, Mentor A and Mentor B, and School A):

- With `people_on_site` absent and with it `false`, `source()` is `copies`; `source( 'record' )` is `record`; `source( 'other' )` is `copies`.
- Each method's copies answer equals the copy reader's: `program_row()` and `program_copy()`; `mentor_card()` and `mentor_copy()`; `user_for_key()` and `record_copy_user()`; `counts_by_status()` and `counts_copy()`; `mentees_of()` and `mentees_copy()`; `roster_rows()` and `WPCPM_Roster_Index::rows()`; `is_student()`, `is_mentor()`, `mentors()`, `mentor()`, `enrollments_of()`, `counts_by_state()` as 4.7 says.
- Each door answers exactly what it answered before (literal expected arrays in the suite, written from the getters' code before the change): `get_program()`, `get_mentor()`, `user_for_record()`, `counts_by_status()`, `get_mentees()`; and the same with `WPCPM_People` not loaded (a second process of the suite, run with `class-wpcpm-people.php` left out).
- `counts_by_status()` still answers from its request cache on a second call (one walk of the users).
- The source of each door is the guarded call (read off the files), and no `*_copy()` reader calls `WPCPM_People` (no loop).

**Keep working:** `php bin/test-students-sync.php`, `php bin/test-mentors-dashboard.php`, `php bin/test-students-screen.php`, `php bin/test-mentors-screen.php`, `php bin/test-ability-answers.php`, `php bin/test-mentor-engagement.php`, `php bin/test-institution-roster.php`, `php bin/test-track-store.php`, `php bin/test-student-flags.php`, every one of the 33 suites that load either file on its own (the battery runs them all), the battery.

**Hands to:** A10, A19; stream B at M5 (release 2's B9 keeps `WPCPM_Students_Dashboard::is_student()`'s body reachable, since the copies branch calls it).

**Commit:** `People R1: one reader of students and mentors, and the old getters ask it first`.

#### Task A4: enrollments by person, the one current, the person's lock, `patch()` and its action

**Goal.** At most one enrollment of a person is current, every change of a person's record is made under their lock, and every change of a field is announced (design 3.2, 3.3).

**Files.** Change `includes/modules/class-wpcpm-enrollments.php`, `bin/test-enrollments.php`.

**Builds.** 4.4's `by_person()`, `by_email()`, `current_of()`, `lock_name()`, `with_lock()`, `patch()`, and the one-current rule in `insert()` (both taking the lock themselves).

**Tests first:**

- `by_person()` lists a person's enrollments by start date, then post ID; `by_email()` lists the ones held by an address with no account; `current_of()` finds the one at a current state, 0 when none.
- `insert()` of a second current enrollment for one account, or one address with no account, is refused with `wpcpm_enr_current` and the design's sentence "This student already has a current enrollment. Close it first, or change its track."; a closed one is taken beside a current one, and any number of closed ones.
- `lock_name( 12 )` is `wpcpm_person_12`; `lock_name( 0, ' Student.A@Example.org ' )` is `wpcpm_person_` and 32 hex characters, the same for `student.a@example.org`.
- `with_lock()` refuses while the lock is held (`wpcpm_person_locked` and its sentence) and releases it after `$work`, a thrown exception included.
- `patch()` changes `mentor` and `start`, answers both with `from` and `to`, fires `wpcpm_enrollment_changed` once with the key, those changes and the actor; a patch that changes nothing answers `array()` and fires nothing; `state`, `current` and `closed_from` are refused (`wpcpm_enr_use_move`); an unknown field (`wpcpm_enr_field`); a removed enrollment (`wpcpm_enr_removed`).

**Keep working:** A3's checks, the battery.

**Hands to:** A6, A15a; release 2's A47, A39, B23 (the action).

**Commit:** `People R1: one current enrollment per person, the person's lock, and every field change announced`.

#### Task A6: `move()`, closed-from, the history row, the audit's new keys, ground and kinds, the action

**Goal.** Every move of an enrollment is one function under the person's lock that checks the move against the state it reads there, writes it, writes the history and announces it (design 3.3, 3.7).

**Files.** Change `includes/modules/class-wpcpm-enrollment-states.php` (`move()`), `includes/modules/class-wpcpm-enrollments.php` (`patch()` writes `enrollment_changed`), `includes/modules/class-wpcpm-institution-audit.php` (4.1's audit keys and the four methods, `GROUND_STUDENT` in `grounds()`, `entries_on()`'s two branches and `write()` taking the two new keys), `bin/test-enrollment-states.php`, `bin/test-enrollments.php`, `bin/test-audit.php`.

**Builds.** 4.3's `move()`, Reopen narrowed to `closed_from`. The history messages: a move "Moved from %1$s to %2$s." (the two words), a move to Dropped out "Moved from %1$s to Dropped out: %2$s." (the reason; the design's sentence of 9.4 with the state before as a word), a patch of the mentor "Mentor changed from %1$s to %2$s." (design 9.4), of another field "%s changed." (closed by the plan). `data`: a move `array( 'from', 'to', 'reason' )`, a patch the field names with `from` and `to`. The audit's four methods as 4.1 says, with `EVIDENCE_LIVE`.

**Tests first:**

- Each allowed move from each state writes the state, the current flag and `_wpcpm_enr_closed_from` (the state left, on closing); Reopen moves back to `closed_from` and deletes it; a Reopen to a current state that is not `closed_from` is refused with `wpcpm_move_refused`; Reopen while the person holds another current enrollment is refused with `wpcpm_move_reopen` and the design's sentence.
- A move the state read under the lock does not allow is refused (the stand-in changes the stored state between the caller's read and the lock: the move answers `wpcpm_move_refused` and writes nothing); a move to Dropped out with no reason is refused with `wpcpm_move_reason`; a ground the table does not allow is refused with `wpcpm_move_ground`; a held lock answers `wpcpm_person_locked`.
- A move writes one row: kind `enrollment_moved`, under `_wpcpm_log_enrollment` alone (no institution, sponsor, lead or tutor key), actor, ground, evidence `live`, `data` and the message above; and fires `wpcpm_enrollment_moved` once with key, from, to, actor; a refused move writes no row and fires nothing.
- `patch()` of the mentor writes one `enrollment_changed` row with "Mentor changed from Mentor A to Mentor B." (names given by the caller's stand-in mentor names).
- `bin/test-audit.php`: `grounds()` is manager, member, tutor, system, student; a row on `student` is written; `record_enrollment()` of an `enr` key writes a row that `entries_for_enrollment()` reads back, and `record_mentor_rec()` of an `mnt` key one that `entries_for_mentor_rec()` reads back; both refuse a malformed key with their codes; both set evidence `live` when the entry gives none; `entries_for_enrollment()` lists only that key's rows, newest first; `entries_for()` of an institution lists none of them; the seven kind constants hold their strings; no file `includes/modules/class-wpcpm-institution-*.php` holds the token `GROUND_STUDENT` or matches `/'ground'\s*=>\s*'student'/` (read off the source with comments removed; a subject type `'student'` passed to `subject()` is not matched).
- `php bin/test-institution-history.php` is green with its count unchanged.

**Keep working:** `php bin/test-audit.php`, `php bin/test-institution-history.php`, `php bin/test-institution-request.php`, `php bin/test-institution-details.php`, `php bin/test-institution-talk-notes.php`, `php bin/test-tutor-transcripts.php`, the battery.

**Hands to:** A15a (history of the fill), release 2's every writer (A31, A39, A44, A47, A49, B12).

**Commit:** `People R1: every move of an enrollment under the person's lock, with its history row`.

#### Task A14a: `plan()`, the status map, the track, the fields and the cases of the student rows (rules 1 to 7)

**Goal.** The plan maps every paired row to an enrollment with its state, track and fields, and lists the cases of design 6.3 that the student rows raise (design 3.2, 3.3, 6.3, I7).

**Files.** Change `includes/modules/class-wpcpm-people-fill.php`, `bin/test-people-fill.php`.

**Builds.** Rule by rule:

1. State: `WPCPM_Enrollment_States::from_airtable()` with the context's live track statuses. The Students Reports Status governs, except Pending graduation, where the Students Status governs (`WPCPM_Students_Sync::META_PENDING`); when one says current and the other closed: `status_disagree`, blocking; when they differ otherwise: `status_disagree`, not blocking.
2. A status no state holds: `unknown_status`, blocking, not placed. Duplicated: counted `duplicated`, no enrollment.
3. Track: the Status when it names a track (its key from `WPCPM_Tracks::live()`, `_wpcpm_enr_status` the status words); for any other Status, in order: the account's `wpcpm_student_course`, the Feedback row's Course, the Students Requested track; else "Not recorded" (track and status ''), counted `no_track`. In Sensei Self-onboarding is on the track whose status is "In Sensei".
4. Closed from, for an imported closed enrollment: `enrolled`; for Spam: `registered`.
5. Several rows of one address: one person, each row its own enrollment in start order (`several_rows`, counted); two current: `two_current`, blocking, neither placed; two on one track, one current and one closed: both placed, `past_take`, not blocking.
6. Every field of design 3.2's table from its column, with its fallback; `_wpcpm_enr_access` never; `_wpcpm_enr_answers` only the columns `COLUMNS` and the live tracks' questions name, never a `HELD` one. The certificate code: the row's columns whose names start with `CODE_PREFIX`, case-insensitively; the one that holds a value is sealed by `$seal` into `_wpcpm_enr_graduation` beside the graduation date and the code's date; with `$seal` null it is left out and counted `codes_held` (closed by the plan, after the controller's ruling: release 1 has no typed track codes to compare with, so every imported code is kept sealed in its own entry and `code_differs` is not listed until release 2's B25 compares).
7. A link to a row that no longer exists: the field left empty, the old ID kept in `airtable`, `broken_link`, not blocking.
8. The hash of 4.9 for each enrollment, through the context's encoder.

**Tests first:**

- Every Status of the refreshed Students and Students Reports fixtures maps as rules 1 and 2 say (the suite walks the fixture's choices, "Institution track" among them as a live track's status).
- The disagreement cases: Reports Graduate with Students Pending graduation is Pending graduation; Reports Enrolled-on-a-track with Students Dropped out blocks; Reports Paused with Students Enrolled is listed, not blocking.
- Track fallback, each step on its own row, then "Not recorded".
- Several rows: three closed takes and one current, all placed in start order; two current block and neither is placed; one current and one closed on one track give `past_take`.
- Every field of design 3.2 from its column, and from its fallback when the first is empty; no `HELD` column's value appears anywhere in the plan (the suite fills each with a marker string and searches the encoded plan for it).
- A certificate code in a column named "Certificate Code (Institution track)" and one in "Certificate code (Foundations Track)" (the fixtures' spellings) are each found and handed to the stand-in sealer; the code's marker is nowhere in the encoded plan; with `$seal` null the plan has no code and counts `codes_held`.
- The same rows planned twice give the same hashes; one changed cell changes that enrollment's hash alone.
- A13's purity check holds with the stand-in sealer and encoder.

**Keep working:** A13's checks, `php bin/test-fixtures.php`, the battery.

**Hands to:** A14b, A15a, A15b.

**Commit:** `People R1: the fill maps each student row to an enrollment and lists its cases`.

#### Task A14b: `plan()`, feedback placement and mentor rows (rules 8 and 9)

**Goal.** The plan places each Feedback row on its enrollment and maps each Mentors row to a mentor record, its application matched (design 3.4, 3.5, 3.6, 6.3).

**Files.** Change `includes/modules/class-wpcpm-people-fill.php`, `bin/test-people-fill.php`, `bin/test-fixtures.php` (pins `COLUMNS['feedback']`, `COLUMNS['mentors']`).

**Builds.**

1. Feedback: on the person's enrollment on the track its Course names (the earliest if several); with no Course, or a Course no enrollment holds, on the person's earliest enrollment by start date, then by Airtable's created time (`feedback_no_course`, counted); a Feedback row whose address has no student row: `feedback_no_student`, listed, not placed (the archive has it, A23). Only the choice and rating answers, and `f3`'s consents, by the form keys `WPCPM_Student_Feedback::forms()` names (`includes/modules/class-wpcpm-student-feedback.php:218`), each form's `F<n> - Mentor` as a mentor key and its time; never a free text answer.
2. Mentors: Active and Inactive rows become mentor records (decision 13), found as A13's rule 1 with `wpcpm_mentor_record_id`; `_wpcpm_mrec_since` is the account's `wpcpm_mentor_activated_at` when set, else the row's created time; `_wpcpm_mrec_application` is the post ID of the application the context holds for the row's address hash (design 3.5, "matched at the fill"), else 0; every other status plans no mentor record (A21 plans those). The hash of 4.9.

**Tests first:**

- Feedback with a Course, with none, with a Course no enrollment holds, and with no student row, each placed or listed as rule 1 says; a free text answer never placed (the marker search again).
- Mentors: Active and Inactive become records with their state; Vetted - positive does not; `since` from the activation stamp, else the created time; `application` the matching application's ID, else 0.
- `bin/test-fixtures.php`: every column of `COLUMNS['feedback']` and `COLUMNS['mentors']` is in its fixture; no `COLUMNS['feedback']` column is a free text type.

**Keep working:** A13's and A14a's checks, `php bin/test-feedback.php`, `php bin/test-fixtures.php`, the battery.

**Hands to:** A15a, A15b; stream B at M5.

**Commit:** `People R1: the fill places each feedback row and maps each mentor row`.

#### Task A10: `WPCPM_People`, the record branch

**Goal.** The one reader answers from the record when asked, so the report can compare its two answers while the setting is off (design 5, 6.2).

**Files.** Change `includes/modules/class-wpcpm-people.php`, `bin/test-people-reader.php`. Built on Wednesday afternoon, after M3 at 13:00 brought A7, A11 and A12a.

**Builds.** 4.7's record branch, every method through A3, A7 and A11's and A12a's builders.

**Tests first:**

- From the same stand-in site as A9, with a record built to agree with the copies: each method's record answer equals its copies answer (the suite's agreement case).
- With one enrollment's mentor changed in the record only: `mentees_of( 'record' )` of both mentors and `program_row( 'record' )` of that student differ from the copies by exactly that.
- `enrollments_of()` lists the current enrollment first, then by start, newest first; `enrollment()` by an old Students ID answers the enrollment (A3's lookup); `user_for_key()` of an enrollment held by address is null.
- `is_student()` is true for an account with a current or a graduated enrollment, false for one with only a Dropped out one; `is_mentor()` true for an active mentor record only.
- With the setting off and no source, every method still answers the copies (A9's checks run again unchanged).

**Keep working:** A9's checks, `php bin/test-mentors-dashboard.php`, `php bin/test-mentors-screen.php`, `php bin/test-mentor-engagement.php`, the battery.

**Hands to:** A19 (at M5); stream B at M5 (release 2's B5, B9, B10, B13 read the reader).

**Commit:** `People R1: the reader answers from the record when asked`.

#### Task A15a: `apply()`, `fill()`, `remove()`, writes by hash under the lock, its cursor

**Goal.** The fill writes the record from the plan under each person's lock, costs no write for an unchanged row, resumes from a cursor, and removes only on an Administrator's command (design 6.1).

**Files.** Change `includes/modules/class-wpcpm-people-fill.php`, `includes/modules/class-wpcpm-enrollments.php` (4.4's `fill()` and `remove()`), `bin/test-people-fill.php`, `bin/test-enrollments.php`.

**Builds.**

1. `apply()` walks the plan's enrollments in key order from `$cursor`, each inside `WPCPM_Enrollments::with_lock()` through `WPCPM_Enrollments::fill()`, with `_wpcpm_enr_files` from `WPCPM_People_Files::for_cells( $cells, $user_id )` and, for the account's current enrollment, the account's images from `copy_account_images()`; then the mentor records through `WPCPM_Mentor_Records::fill()`, each written one with a `mentor_rec_changed` history row (`record_mentor_rec()`, ground `system`, actor 0). It stops at `$deadline` and answers its cursor. After the last, `WPCPM_People_Views::write_list()`.
2. `WPCPM_People_Fill::remove( $key, $actor )`: an enrollment key through `WPCPM_Enrollments::remove()`, a mentor key through `WPCPM_Mentor_Records::remove()`, and in both cases the person's notes through `WPCPM_Person_Notes::remove_for()`; `wpcpm_fill_unknown` for a key nothing holds.

**Tests first:**

- A first apply writes every planned enrollment and mentor record, one `enrollment_filled` row and one `mentor_rec_changed` row each; a second apply of the same plan writes nothing (no `update_post_meta()`, `add_post_meta()` or `wp_insert_post()` call) and counts all unchanged; one changed row writes that enrollment alone.
- A deadline stops the walk and the cursor resumes it: two applies with a deadline write the same as one without.
- `apply()` holds the person's lock around each `fill()`, and `fill()` takes none (a stand-in `WPCPM_Lock` records every take: one per enrollment, by `apply()`).
- A person held by address has author 0; a later plan with the account found writes the author.
- **`fill()` fires neither `wpcpm_enrollment_moved` nor `wpcpm_enrollment_changed`** (the stand-in `do_action()` records nothing for either, across a first, an unchanged and a changed apply).
- A certificate code planned with the real sealer's stand-in is written into `_wpcpm_enr_graduation` sealed: the written meta holds the sealed value and not the code's marker, and `WPCPM_Secret::unseal_from_option()` (stood in) gives it back.
- `remove()` gives the enrollment, the mentor record and the person's notes `wpcpm_removed`, writes a history row, and calls neither `wp_delete_post()` nor `wp_trash_post()`; an unknown key answers `wpcpm_fill_unknown`.
- The account's `_wpcpm_report_images` is unchanged after an apply that copied them onto its enrollment.
- A second current enrollment for a person is refused by `fill()` (`wpcpm_enr_current`) and counted in `refused`.
- No `HELD` value anywhere in the written meta; no email; no Airtable write; no account made, adopted or revoked; no role changed (the stand-ins of section 2).
- `wpcpm_people_list` is written after the last enrollment, with autoload off.

**Keep working:** A13, A14a, A14b, A3, A4's checks, A18's (merged), the battery.

**Hands to:** A15b, A16b, A17a, A17b; release 2's A31 (step 1's comparing fill).

**Commit:** `People R1: the fill writes by hash under each person's lock, and resumes from its cursor`.

#### Task A15b: the staged plan, the count guard, rows gone listed, the runs, the record's part of `context()`

**Goal.** A fill keeps its plan between ticks, places nothing as gone after a short read, lists what is gone after a complete one, and records each run (design 6.1).

**Files.** Change `includes/modules/class-wpcpm-people-fill.php`, `bin/test-people-fill.php`.

**Builds.**

1. `context()`'s record part (4.9): the record's keys with their stored hashes and post IDs, and the rows the record holds per table.
2. `stage()`, `staged()`, `clear_stage()`; the plan kept in `wpcpm_people_stage_plan_<n>`, `PLAN_CHUNK` enrollments each, read back chunk by chunk; every staging option with autoload off.
3. `complete( $reads, $context )` in the manner of `WPCPM_Sync_Guard::check()` (`includes/modules/class-wpcpm-sync-guard.php:47`): a page that failed, a read that came back short (the last page's offset still set), or a table read with fewer than half the rows the record holds from it, is an incomplete fill: `wpcpm_fill_incomplete`, and the plan's `gone` is emptied.
4. After a complete fill, a key the record holds that the read does not, or whose source row's record cells are all empty, is listed as `gone` (not blocking, note "Gone from Airtable") and is neither written nor removed.
5. `runs()` and `last_complete()`: one run row per fill (4.9), the last 20 kept in `wpcpm_people_fill_runs`. After each apply, `WPCPM_People_Parity::build()` and `::save()`, guarded by `class_exists( 'WPCPM_People_Parity' )` (B's A19 reaches A at M6), as A20 guards its read; no suite stands the class in.

**Tests first:**

- A plan of 250 enrollments is staged in three chunks and read back whole; `clear_stage()` leaves no `wpcpm_people_stage_` option.
- `complete()`: a failed page, a short read, and a Students Reports read of 400 rows against a record holding 1,000 each give `wpcpm_fill_incomplete` and mark nothing gone; 500 of 1,000 is complete.
- After a complete fill, a key absent from the read and a row with its cells erased are listed `gone`, keep every field, and keep their post status.
- `runs()` keeps 20 rows, newest first; `last_complete( 'students' )` is the newest complete students run's finish, an incomplete one not counted; `last_complete()` asks for both groups.
- With `WPCPM_People_Parity` not loaded, a completed apply writes its run row and no report, and nothing fails; A19's suite checks the call once the class is there (the follow-up of M6 runs it).

**Keep working:** A15a's checks, the battery.

**Hands to:** A16b, A17a, A17b; stream B at M5 (`last_complete()` for A21's `ready()`); release 2's A26 (condition 4 reads `runs()`).

**Commit:** `People R1: the fill keeps its plan between ticks, marks nothing gone after a short read, and records its runs`.

#### Task A16a: `people_shadow`, the settings row, the phase list, the sync's outputs written before the fill

**Goal.** The setting exists and is drawn; with it on the students sync lists the `record` phase and writes its own outputs before it; with it off the sync is exactly as today (design 6.1, 14.3).

**Files.** Change `includes/modules/class-wpcpm-students-sync.php` (`phases()`; `finish()`'s writes moved into a new private `write_outputs( array &$state )` called once at the end of `provision` when `people_shadow` is on and by `finish()` when they were not written yet, `$state['outputs']` marking it), `includes/class-wpcpm-settings.php` (4.1's `people_shadow`), `includes/class-wpcpm-settings-screen.php` (`render_tab_advanced()`, `includes/class-wpcpm-settings-screen.php:2757`), `bin/test-students-sync.php`, `bin/test-settings.php`.

**Builds.**

1. `phases()` adds `'record' => array( 'label' => "Filling the site's record", 'weight' => 15, 'steps' => 40 )` after `provision` only while `people_shadow` is on (the weight and steps closed by the plan).
2. `phase_provision()` ends at `'record'` while `people_shadow` is on, after `write_outputs()`, else at `'done'` as today. A run whose phase is `record` while `people_shadow` is off is set to `done` and the fill's staging cleared (`WPCPM_People_Fill::clear_stage()`). Until A16b, `run_tick()`'s `record` case sets `done`.
3. Settings > Advanced: in the Pipeline stages section (`pipeline-stages`), right after the "Institutions' record" row, one row drawn the same way: label "Students' and mentors' record, filling"; the box "Fill the site's record from Airtable at each sync"; its description "Each students and mentors sync also copies what Airtable holds into the site's own record of students and mentors, and compares the two. No page reads that record until the move; the Watch view's card Students and mentors move shows what each fill found."; closed with `WPCPM_Settings_Rows::close_row()` and the off hint "Off, the syncs read Airtable as they do now and fill nothing." (the label, the description and the hint closed by the plan; the box's words are the design's). Release 2 puts `people_on_site`'s row beside it.

**Tests first:**

- `bin/test-settings.php`: `people_shadow` defaults to false, is in the `advanced` scope's list (its pin grows by one), saves as a boolean, and a save of another scope leaves it.
- The Advanced tab draws the row in the Pipeline stages section after the Institutions' record row, with the label, the box (unticked by default), the description and the hint, letter for letter, the box named `people_shadow`.
- `bin/test-students-sync.php`: with `people_shadow` off, `phases()` is today's four, and a whole run makes exactly the requests and writes exactly the options it made and wrote before (a recording client and a recording option store; the expected lists pinned before the change); the run ends `done` after `provision`, its outputs written once.
- With it on: `phases()` is five, `record` last with its label; at the end of `provision` the report, the rosters, the last-run time and the cleared error are written and the phase is `record`; at `done` they are not written again.
- `people_shadow` turned off during a run at `record`: the next tick ends the run `done`, the staging cleared.

**Keep working:** `php bin/test-students-sync.php`, `php bin/test-sync-guard.php`, `php bin/test-sync-schedule.php`, `php bin/test-settings.php`, `php bin/test-settings-choices.php`, the layout harness, the battery.

**Hands to:** A16b, A17a; release 2's A25 (the record row beside it).

**Commit:** `People R1: the people_shadow setting, and the students sync writes its outputs before the fill`.

#### Task A16b: the students sync's `record` phase, `tick()`

**Goal.** With `people_shadow` on, every students sync run ends by filling the record of enrollments, its failure kept to the fill's own record (design 6.1).

**Files.** Change `includes/modules/class-wpcpm-students-sync.php` (`run_tick()`'s `record` case and its waiting), `includes/modules/class-wpcpm-people-fill.php` (`read_page()`, `code_columns()`, `tick()` and `waiting()` for the `students` group), `bin/test-students-sync.php`, `bin/test-people-fill.php`. Must not touch the mentors sync (A17a) or the Sync screens' code (`WPCPM_Sync_Module`).

**Builds.** `run_tick()`'s `case 'record':` calls `WPCPM_People_Fill::tick( 'students', $state, $airtable, $deadline )`; when it answers false, the run row says skipped and the phase is `done`; when `waiting( $state )` is above now, `run_tick()` saves the state, schedules its tick for that time and returns. `tick()` pages Students, Students Reports and Feedback, every row (no status formula), the fields 4.9 names for each read (for Students Reports: `COLUMNS['reports']`, the live tracks' question columns and `code_columns()`, the keys of `$airtable->cached_schema()['schema'][ <the reports_table setting> ]['columns']` whose names start with `CODE_PREFIX` compared without regard to case; `cached_schema()` already falls back to `fetch_schema()` itself (`includes/class-wpcpm-airtable.php:702` to `:724`), so no second call is made; a `WP_Error` (the schema endpoint needs the token's `schema.bases:read` scope, `:591` to `:594`) or a missing table means no code columns, the read goes on without them and the plan counts their codes in `codes_held`), and nothing of `HELD`, each page into `wpcpm_people_stage_<table>_<page>` with autoload off; after each Students Reports page, `WPCPM_People_Files::list_page()` and `fetch_listed( $deadline )`; once every page is in: `context()`, `plan( $rows, $context, array( 'WPCPM_Secret', 'seal_for_option' ) )`, `complete()`, then `apply()` across ticks, then the staging cleared and the run row written, then the phase `done`. It holds the fill's lock while it plans and applies. Read failures as 4.9 says: never a `WP_Error` to the sync. `WPCPM_Students_Sync::cancel()` (`includes/modules/class-wpcpm-students-sync.php:545`) also calls `WPCPM_People_Fill::clear_stage()`; A17a does the same in `WPCPM_Mentors_Sync::cancel()` (`includes/modules/class-wpcpm-mentors-sync.php:752`).

**Tests first:**

- With it on, the record phase reads every row of the three tables (no `filterByFormula` on Status), every request names its fields, the Students Reports request names the stand-in schema's "Certificate code (Foundations Track)" and "Certificate Code (Institution track)", no recorded request names a `HELD` column and no comment endpoint is called; with a schema read that fails, the request names neither code column and the plan counts `codes_held`; each page is staged with autoload off, the plan and apply run once all pages are in, every staging option is cleared, and the run ends `done`.
- A 429 on a Students Reports page during `record` sets `wait_until`, ends the tick, schedules the next at that time, resumes from that page, and writes no `OPT_ERROR`; a 403 ends the record phase as an incomplete fill with the error in the fill's run row, the staging cleared, `done`, and no `OPT_ERROR`.
- A `people_fill` holding the fill's lock: the record phase ends `done` with a skipped run row.
- No staging option remains after a completed run, after a canceled run (the Sync tab's cancel, through `WPCPM_Students_Sync`'s own cancel path), and after `people_shadow` is turned off mid-run.
- The record phase sends no email, writes nothing to Airtable, and changes no account (section 2's stand-ins), and the students sync's own stats are the same as a run with it off.

**Keep working:** A16a's checks, `php bin/test-students-sync.php`, `php bin/test-sync-guard.php`, the battery.

**Hands to:** A17a, A17b, release 2's A28, A29 (the freeze and site mode at the same entries).

**Commit:** `People R1: the students sync fills the site's record at the end of each run, when people_shadow is on`.

#### Task A17a: the mentors sync's `record` phase, after `assign`

**Goal.** The mentors sync fills the mentor records the same way, after its mentee lists and assignment emails are done (design 6.1).

**Files.** Change `includes/modules/class-wpcpm-mentors-sync.php` (`phases()`; `run_tick()`'s switch; the mentors sync's `finish()` writes, `includes/modules/class-wpcpm-mentors-sync.php:2330`, moved into a private `write_outputs()` called at the end of `phase_assign()` when `people_shadow` is on, beside the `'done'` at `:2283`, which becomes `'record'` then; `cancel()`, `:752`), `includes/modules/class-wpcpm-people-fill.php` (`tick()` for `mentors`), `bin/test-mentors-sync.php`, `bin/test-people-fill.php`.

**Builds.** As A16a and A16b for the Mentors table, with its own staging pages and its read naming `COLUMNS['mentors']` and nothing of `HELD`: `phases()` gains `record` after `assign` only while `people_shadow` is on; at the end of `phase_assign()`, immediately before `:2283`, after the mentee lists (`:2192` to `:2218`), `WPCPM_Mentor_Assigned::run()` (`:2224`) and the waiting, failed and braked notices its answer adds to the report (`:2240` to `:2280`), the mentors sync's report, last-run time and cleared error are written and the phase is `record`; `record` ends `done`.

**Tests first:**

- `bin/test-mentors-sync.php`: with `people_shadow` off, today's phases (`schema`, `lookups`, `mentors`, `revoke`, `reports`, `students`, `assign`, as the base has them), requests and option writes exactly; with it on, every mentor's `wpcpm_mentees`, its counts and `WPCPM_Mentor_Assigned::run()` happen in `assign` as today, the outputs are written at the end of `assign`, `record` is last, the Mentors table is read whole with its fields named and no `HELD` column in any request, mentor records are filled, staging cleared, `done`, and no `OPT_ERROR` for a fill that failed.
- The assignment emails of a run with it on are the same, to the same mentors, at the same point of the run, as with it off (the stand-in `wp_mail()` records both runs).
- No staging option remains after a completed run, after `cancel()`, and after `people_shadow` is turned off mid-run.

**Keep working:** `php bin/test-mentors-sync.php`, `php bin/test-mentors-sync-guard.php`, `php bin/test-mentors-sync-welcome.php`, `php bin/test-mentor-assigned.php`, the battery.

**Hands to:** A17b; release 2's A28, A29.

**Commit:** `People R1: the mentors sync fills the mentor records after its assignments, when people_shadow is on`.

#### Task A17b: `run()` and `wp wpcredits people_fill`

**Goal.** One command runs both fills to the end in one process (design 6.1).

**Files.** Change `includes/modules/class-wpcpm-people-fill.php` (`run()`), `includes/class-wpcpm-cli.php` (method `people_fill`), `bin/test-people-fill.php`, `bin/test-cli.php`.

**Builds.**

1. `wp wpcredits people_fill [--remove=<key>] [--yes]`: reads the four tables to the last page (the fields of 4.9, `code_columns()` included), plans (with the real sealer), applies with no deadline, its progress in memory, writes the run row and the report (A15b), and prints counts: rows read per table, persons, enrollments by state, mentors by state, written, unchanged, blocking rows, good to know, files listed and stored, codes sealed and held, and how long it took. It runs whatever `people_shadow` says (the rehearsals run it with it off). It refuses while the fill's lock is held (`wpcpm_fill_running`). `--remove=<key>` without `--yes` prints what would be removed and stops with "Nothing was removed. Run the command again with --yes to remove it." (closed by the plan); with `--yes` it calls `WPCPM_People_Fill::remove()` with actor 0.
2. The docblock's examples run `wp wpcredits people_fill` and `wp wpcredits people_fill --remove=<key> --yes`.

**Tests first:**

- `bin/test-people-fill.php`: `run()` fills both groups in one call and writes no option of progress; a second `run()` writes nothing; `run()` while the lock is held answers `wpcpm_fill_running`; `run()` with `people_shadow` off fills all the same; every request names its fields and none a `HELD` column.
- `--remove` without `--yes` removes nothing; with it, the key's enrollment is `wpcpm_removed`.
- `bin/test-cli.php`: the command's examples name `people_fill`.
- No email, no Airtable write, no account.

**Keep working:** `php bin/test-cli.php`, the battery.

**Hands to:** A19 (at M5); the release 1 rehearsal; release 2's A26, A31.

**Commit:** `People R1: wp wpcredits people_fill runs both fills to the end`.

#### Task A24: guides, readme, version

**Goal.** Release 1 documents its own screens and commands, and carries its version (design 14.2's A24).

**Files.** Change `docs/sections/31-admin-settings.md` (the Advanced tab: one setting more in the Pipeline stages section, its box and rules), `docs/sections/34-admin-operations.md` (the shadow fill, the three commands, what the report holds), `docs/sections/66-admin-where-it-stands.md` (the Watch view's new card, if the section lists the Watch cards); `docs/administrators.md` through `php bin/build-docs.php` (twice); `wpcredits-program-manager.php` (`Version`, `WPCPM_VERSION`), `readme.txt` (`Stable tag`, one changelog entry), `languages/wpcredits-program-manager.pot` (`bash bin/make-pot.sh`).

**Builds.**

- Guides for Administrators, in the guides' voice: the box and what it does; that nothing a person sees reads the record until the move; the Watch card and how to read a blocking row, and that a fill's failure shows there and not on the Sync tab; `wp wpcredits people_fill`, `wp wpcredits people_parity` and `wp wpcredits people_import` (what each does, that `people_import` writes nothing on the live site in this release and is run with `--dry-run` there, that a saved read stays outside every repository and the site); that a row gone from Airtable stays on the site. Paths written `Settings > Advanced`. No link to Airtable.
- The version: the controller reads the live version, main and every branch on the day and gives the number (1.123.108 or later); the implementer writes it in the four places. The changelog entry, in the readme's voice, says the site begins keeping its own record of students and mentors in the background, behind a setting that ships off, and that nothing a person sees changes; it names the Watch card and the three commands.

**Tests first:** `php bin/test-build-docs.php`, `php bin/test-administrator-guide.php`, `php bin/test-guide-labels.php`, `php bin/test-translators-pot.php` pass after the change; `php bin/build-docs.php` run a second time changes nothing.

**Keep working:** the battery, and every check of section 2.

**Commit:** `People R1: the guides, the readme and the version`.

## 8. The release's own steps (the controller's and the product owner's, not a worker's)

1. **Monday 7 December, morning: the whole-branch review**, on the head as M6's follow-up left it, of `feature/people-off-airtable` from the plan's commit to its head (stream B's work reached it at M1, M3, M4 and M6), by a reviewer that reads this plan and the design and not the implementers' reports, against section 2's constraints and the review focus below. It does not wait for A24.
2. **Monday 7 December, after the review:** the review's fixes in one wave of new commits; then A24 (the controller reads the live version, main and every branch first and gives the number), with its own short review of the guides and the changelog against the copy rules.
3. **Tuesday 8 December, morning, the checks:** the battery and every check of section 2 on the branch's head; then `release.py check`, `build`, `scan` and the outside review (`review`) for the version (`~/Projects/wpcredits-release/release.py`, with `local-bin` on PATH). The built zip is installed on the Docker copy (localhost:8900, after checking no other session's trial is on it) with every setting as it ships: Settings > Advanced shows the new box unticked; the Students and Mentors Sync tabs show today's phases; the Watch view shows the card with "No fill has run yet."; nothing else differs (a census of the Overview, the Student Report Card, the Mentor Report Card and the Institution Dashboard against the live version's).
4. **Tuesday 8 December, afternoon, on the product owner's yes:** `mirror` and `deploy`, with `people_shadow` off. On live, read back: the version, the setting off, the Watch card's sentence, one students sync and one mentors sync run ending `done` with today's phases.
5. **Wednesday 9 December, the release 1 rehearsal** (design 14.4), counts only:
   - On the product owner's word: on live, `wp wpcredits people_import --dry-run --save=-`, piped over ssh into `~/Projects/wpcredits-airtable-exit/` (a read through the site; nothing written; no fill asked for; no comment and no held column in it).
   - On the Docker copy, after checking no other session's trial is on it: the institutions rehearsal's stand-in client serving that read and recording every request; four invented rows added to the read beside the real ones (Student A to Student D, named "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء" and "架空 花子", one report answer "Zażółć gęślą jaźń" and one file name "zrzut-ekranu-łąka.png"); `wp wpcredits people_fill`; `wp wpcredits people_import --from=<the file> --dry-run`, then with `--yes` (the copy is a rehearsal copy, so `may_write()` lets it write).
   - Counted and written down beside the number expected: persons; enrollments by state; mentors by state; applications made; rows archived; each case of design 6.3; the pairing counts (Students rows, Students Reports rows, pairs by the link, by address and status, by track, by date, Students rows alone, report rows alone, rows that cannot be paired, pairs that differ from the roster's school, tutor or dates, pairs whose link disagrees with the address join); certificate codes: none from the saved read (it holds no code column), so codes are counted only by a live fill, the first on 10 December; `codes_held` in the report (a missing `schema.bases:read` scope shows here before 10 December); files planned (the links have expired: counted, not fetched); `wp db query` reading `HEX()` of the four names, the answer and the file name: single UTF-8 (`Ł` as `C581`, never `C385C281`); a second `people_fill` and a second import writing nothing; the stand-in's request log holding no write and no `HELD` column; the first `wp wpcredits people_fill` timed, and the second, which compares every row by its hash and writes none, timed too (risk 5).
   - The report, counts only (`people_parity --counts`), under the release folder; read with the product owner.
6. **What the product owner is asked:** on 8 December, the deploy; on 9 December, the live read for the rehearsal; on 9 or 10 December, once the rehearsal passed, `people_shadow` on (Settings > Advanced on live, by an Administrator); by Friday 4 December, who owns the email texts (D8, design 14.5), asked by the controller in the same message as the deploy's date. The rehearsal's blocking counts are read with him, so the Administrators' work in the base can start on 10 December. From 10 December the weekly `people_import --since-last` on live is `--dry-run` (section 5, item 14).

**Review focus** (for every reviewer of this release):

1. With every setting as it ships, a sync makes the same requests and writes the same options, meta and accounts as the base (A16a's and A17a's recording checks), and with `people_shadow` on a sync's own outputs, the mentee lists and the assignment emails are written before the fill and never wait for it (A16a, A16b, A17a).
2. No writer of a copy today's readers read runs while `people_on_site` is off (A11's and A12a's refusals), and the fill fires no action (A15a).
3. An account is never found by login or username, and an account the fence refuses is never adopted (A13).
4. A short or failed read marks nothing gone, and nothing is ever deleted or trashed (A15a, A15b).
5. No `HELD` column and no record comment is read or written anywhere, and no certificate code sits unsealed (A13, A14a, A15a, A16b, A17a, A17b, A21, A23).
6. The fill, the import and the archive send no email, write nothing to Airtable and change no account; the import writes nothing on a live site (A22).

## 9. Risks to this release's dates, and what to do

1. **Monday 30 November is half a day for stream A** (the institutions switch). A3 alone sits there; if the switch runs long, A3 moves to Tuesday morning before A9, and A6 to Wednesday; Wednesday then holds A6, A14a, A14b, and A10 moves to Thursday morning, pushing A16a to Friday beside A16b and A17a, and A17b to Monday 7 December morning before A24; the review then starts on Monday morning and the checks run on Tuesday 8 December morning (3.5's fallback).
2. **The fixtures show a pinned column moved or renamed** (F0's stop). The controller decides the same day; A13 starts on the old fixtures' names for Students and Students Reports and is corrected by a new commit once F0 lands.
3. **A13 is larger than a slot** (the pairing rule). It is split into two commits the same day (A13's note); if it still overruns, A5 moves to Monday before A3, and A24 to Monday 7 December morning.
4. **Stream B's twelve tasks by Friday 4 December.** Its days hold them with release 2's B1 and B2 as the give; if A21 to A23 slip, M4 moves to Thursday afternoon and A24 waits for it; if A19 slips past Friday 13:00, M6 moves to Monday 7 December 09:00, before the checks.
5. **A fill's length.** While `people_shadow` is on, each sync stays running until its fill ends, so the next run waits (4.9). The first fill writes about 35,000 meta rows across ticks through the cursor (A15a); every later fill reads about 40 pages and writes only the rows whose hash changed. The rehearsal of 9 December times both on the copy. If the second is past an hour, or the first past the three-hour cycle, the controller tells the product owner before `people_shadow` goes on and proposes, for his word, the first fill by `wp wpcredits people_fill` on live outside the syncs' minutes (so the syncs only ever run later, comparing fills), and, if a comparing fill is still too long, `people_shadow` on with the fill every second run, a release 2 task; the date does not move.
6. **The base moves under the build** (section 1): the port and a possible third change. Each merge of main into stream A is followed by the whole battery; a task whose files the change touched stops and is resumed on the merged base; the pinned counts are read again.
7. **Another session releases a version meanwhile.** The version is read again on 4 and 7 December (section 8, step 1); a taken number costs one commit.
8. **The Docker copy is shared.** Each use (7 and 9 December) checks first that no other session's trial is on it; if one is, the step waits, and the rehearsal moves to Thursday 10 December morning, with `people_shadow` going on that afternoon at the latest. Ten working days of comparison weeks still hold (design 14.6) only if it goes on by Friday 11 December; past that, the product owner is told the same day.
9. **Stream B's branch is red on `bin/test-roles.php` between merges** (section 2). The merges of 3.4 keep the window to a day or two; a reviewer that sees any other failure there stops the task.

## 10. Decisions this plan takes that the design leaves open, or tightens

The controller's rulings of 27 November are marked "(ruled)".

- **Process:** the commit prefix `People R1:` (ruled); stream B's branch and worktree (ruled: the controller cuts it from the fixed plan's commit); the merges M0 to M5 in place of one merge on 3 December (ruled), M2 and M3 at 13:00 and M6 added for the moved tasks; stream B red on `bin/test-roles.php` between merges, its own files only (ruled); whole-class stand-ins only (ruled); A11, A12, A19 and A20 moved to stream B under design 14.6's rule, with `class-wpcpm-roster-index.php` and `class-wpcpm-administrators-dashboard.php` B's in release 1; `bin/test-people-keys.php` B's alone; A12 cut into A12a and A12b, A17 into A17a and A17b (ruled); A24 on Monday 7 December and the review from Friday 4 December afternoon (ruled); F0 from the controller's raw read, with no connector (ruled); sizes counted at the institutions' pace; if the days do not hold, the checks move to Tuesday 8 December morning and the release 2 slip list from item 4 absorbs the day, never the date.
- **Tightened by the plan:** release 1 reads no `HELD` column and no record comment anywhere, the import's `--skip-comments` and `--comments-only` and its notes, the archive's held columns and the fill's held fields all arriving with release 2 beside B7, B8 (ruled); the import writes only on a rehearsal copy in release 1, every live run is `--dry-run`, the weekly live import of design 7 writes nothing before release 2 (ruled); **for the release 2 plan:** a task, before any live import write, that keeps `lapse()`, retention, the Mentor Status Checker, the queue and the feed off imported applications or decides they belong there, and lifts `may_write()` (ruled); the staging options as the one place answers sit in an option (ruled); certificate codes sealed through an injected sealer, never unsealed anywhere (ruled); the fill placed after a sync's own outputs, its failure in its own record (ruled); the doors guarded by `class_exists()` (ruled); A12b moving the roster index's key tests from design 3.9 (ruled), A9 and A10 moving none since none exists at the base (ruled); the record phase after the mentors sync's `assign` (ruled); every read naming its fields, the code columns from the schema (ruled); the parity call guarded by `class_exists()` (ruled).
- **Interfaces:** `WPCPM_People_Keys::STATUS_REMOVED`; the `$source` argument of `WPCPM_People`; `_wpcpm_enr_email` lowercased and `_wpcpm_enr_airtable` as one row per ID; `_wpcpm_mrec_source`; `_wpcpm_mapp_people_import`; the person notes' meta names; `READ_STATUSES` and `ALL_STATUSES`; `wpcpm_people_fill_runs`, `wpcpm_people_stage_plan_<n>` and `wpcpm_people_import_seen`; the two sweep prefixes; the fill planning by group (students sync: enrollments; mentors sync: mentor records); `plan()`'s `$seal` and the context's encoder; `tick()` answering a boolean and `waiting()`; `code_columns()`; a sealer's `WP_Error` read as no sealer; the fill's progress in the sync's state or in the command's memory, never in an option of its own; the fill firing no action; `fill()` taking no lock; the views' writers refusing while off, `write_list()` excepted, and the `FOR_SWITCH` token; roster rows keyed by the Students row ID, none for a report row alone, and `write_rosters()` passing the stored reconciliation; Reopen in `allowed()` and `moves_from()`; the system ground making a manager's moves; `record_enrollment()`, `record_mentor_rec()` and their evidence; `CODE_PREFIX`; `WPCPM_People_Move::command()`, `may_write()` and `archive()`'s `part_bytes`; `WPCPM_People_Parity::command()`; the two two-line CLI wrappers; the new fixtures `archive-tables-fields.json` and `people-automations.json`; every imported certificate code kept sealed in release 1; the import's `--files` meaning; `--yes` for the import's and `--remove`'s writes; `people_parity --counts`; the archive computing its own Feedback orphans; the Watch card's sentences for no fill yet and for each case, its last fill's facts, and no badge; the settings row's label, description and off hint; `wp wpcredits people_views --rebuild` left to release 2's A33.
- **For the release 2 plan to settle:** the leaving notices' recipients (today the mentor and the tutor in copy, the design's the school's contacts and the tutor: section 5, item 15); roster rows of enrollments made on the site (their own key as `record_id`); the mentee rows' `link` and `accessibility`.

## 11. Amendments after the first reviews (binding; they win over sections 4 to 8)

Each line names the review it came from. A task whose brief repeats one of these lines is bound by the brief and by this section alike.

**The key tests (from A2, commits fb5c7e35 and 6e580b74 on stream B).**

1. Design 3.9's list of key tests is not the code's. `bin/test-people-keys.php` reads the source and pins the truth: `$still` 41 rows and 45 calls, `$institution` 32 rows and 36 calls, `$not_a_key` 7, the literal record-ID patterns 4, every call 88. A task that moves a key test lowers its own rows and the totals in the same commit; it never edits another task's rows.
2. A12b's rows are the roster index's six functions that test a student's key: `unlinked_for()`, `insert()`, `update()` (two calls), `update_unlinked()`, `clean_rows()` and `clean()`. `groups()`, `write_all()` and `same_record()` test only an institution's key and stay on `is_record_id()`: 4.14 lists nine functions, and three of them have nothing to change.
3. `WPCPM_People_Keys::is_enrollment_key()` and `is_mentor_key()` do not trim and refuse anything that is not a string, where `WPCPM_Airtable::is_record_id()` takes any scalar and trims first. A call site that swaps one for the other passes `trim( (string) $value )`, and its suite pins a padded value answering as before.
4. `mint_enrollment()` and `mint_mentor()` can throw an `Exception` from `random_int()`. A writer that mints says in its docblock what its caller gets then, and never swallows it.

**The fixtures (from F0, commits c4d26f6b, cc1ed77e and 6617cfb3).**

5. Every field's type: Students, Feedback, Mentors and Lessons under `types`; Students Reports under `all_types` (its `types` and `choices` stay the 21 pinned Designer Track columns); Tutors under `tutors_types`; Post-Grad Snapshots under `snapshots_types`, with their choices under `snapshots_choices`. The 13 attachment columns of Students Reports are the `all_types` entries whose value is `multipleAttachments` (A18).
6. The Students Reports Status choices are under `status_choices_confirmed`; `choices['Status']` is null there. Students "Total hours" is typed `number, precision 1`: a check on a type compares its start.
7. The fixtures hold six neutral labels: "Institution 84", "Institution track", "Certificate code (Institution track)", "Address 1", "Free text answer 1", and one word of a Students field name the refused list rewrites. No fixture holds an address of any kind (`bin/test-fixtures.php` pins it), so a placeholder is never an address shape.
8. `bin/anonymize-fixtures.php` is not run by a task: on a clean tree it rewrites five files that are not fixtures. F0 ran it for the fixtures and put those five back.

**The states (from A5, commits e35a1521 and 4187611c).**

9. `WPCPM_Enrollment_States::from_airtable()` takes the track statuses as strings: A14a passes `array_keys( WPCPM_Tracks::live() )`, never `live()` itself. "In Sensei Self-onboarding" answers `enrolled` and nothing more: A14a places that student on the 150-hour track and keeps the raw status in `_wpcpm_enr_status`.
10. `airtable_words( 'enrolled', '' )` answers `''`: A11 and A12a always pass the stored track status.
11. The grounds are compared as the strings `manager`, `member`, `student` and `system`: A6's `GROUND_STUDENT` equals `'student'`. `allowed()` answers true for any current target from a closed state; narrowing Reopen to `closed_from` and the rule of one current enrollment are `move()`'s (A6).
12. The class has no public constant beyond 4.3's ten (its suite pins it by reflection). An internal constant of any new class of this release is `private const`; `bin/check-references.php` reads a visibility keyword before `const` since 4187611c.

**The mentor record (from A7, commit ce58322e and its fix).**

13. 4.5 gains two codes: `wpcpm_mrec_write` (the database refused a write) and `wpcpm_mrec_field` (a field name not in `FIELDS`; nothing is written). 4.4 gains their twins for `WPCPM_Enrollments::fill()`: `wpcpm_enr_write`, beside the `wpcpm_enr_field` it has (A3, A15a).
14. A removed record counts as gone: `for_user()`, `all()` and `find_by_key()` without its second argument answer live records only, a fill of a removed key writes nothing and answers `written` false, and an account whose record was removed may hold a new one under another key. The same holds for enrollments.
15. An omitted field is never cleared. A caller of either `fill()` hands over every field each time (A15a).
16. **The hash covers every field handed to `fill()`,** the account (`user_id`) included, and for a mentor its `since` and `application`: A14a and A14b compute it over the whole field list they plan, not over the row's cells alone. Each `fill()` still writes when the hash is equal and the account given differs from the stored author.
17. A post half written (inserted, its key meta refused) is taken up again by its title, which is the key alone, at `ALL_STATUSES`; no reader answers a row with an empty key. `WPCPM_Enrollments` does the same (A3).
18. A suite's post meta stand-in returns scalars as strings, as `get_post_meta()` does.
19. Section 8 step 5's rehearsal adds one invented Mentors row whose name is in one of the four scripts, and reads its `HEX()` beside the students'.
20. For the release 2 plan: A42 and B11 take the fill's lock `wpcpm_people_fill`, or a lock of the mentor's own, before they write a mentor record.

**The notes (from A8, commits 94dbb4ec and 10fabc48 on stream B).**

21. 4.6 gains three codes, the twins of the talk notes' own: `wpcpm_pnote_write`, `wpcpm_pnote_author` and `wpcpm_pnote_date`. `add()` refuses a key with no live record (an institution's or a lead's ID has the shape of an enrollment key, so only the lookup tells them apart) and stores every note under the record's own key. `for_key()`, `count_for()` and `remove_for()` turn a key that resolves to a live record into that record's own key.
22. A caller that adds notes from a source (release 2's import, A50, B12) checks `has_source()` before each `add()` and passes the date in UTC as `Y-m-d H:i:s`. A11 and A12a do not call `count_for()` once per row of a long list without priming the meta cache.
23. A15a's suite runs its real order: the record set removed, then `remove_for()` of the record's own key, and expects the notes removed.

**The fill's plan (from A13, commits 49718b42 and 9f48439e).**

24. `counts` gains `paired_address`, right after `paired_date`: one Students row and one report row left at an address, after the link step and the joins, pair by the address. A14a lists every `paired_address` pair whose two states differ as `status_disagree`, two closed states included.
25. Two Students rows that choose one report row tie even when they do not match it equally, which is stricter than design 3.2. An address that holds a tie pairs nothing by the address (A14a's first commit adds that guard).
26. An account found by its address is kept only when its lowercased address equals the row's exactly: the database's collation ignores case and accents.
27. `HELD` is every multilineText and richText column of Feedback and of Lessons (22 and 12, "Review" among them), Students' "Accessibility needs" and "Notes", and Mentors' "Notes". Students Reports has no Notes column, whatever 4.9 says. The Mentors application's free-text answer is not held: design 3.5 keeps it with the mentor record's answers.
28. `COLUMNS` holds all four tables since A13 (students 21, reports 18, feedback 39, mentors 17), each pinned against its fixture. `runs()` and `last_complete()` are A13's readers and their writer is A15b's. `last_complete( '' )` is the older of the two groups' last complete fills.
29. `context()`: A13 built the account part for Students and Students Reports. A14a adds the institutions' record IDs. A14b adds the applications by `email_hash()` and the Mentors addresses in `by_email`, and says which fence a mentor's account passes; it is not the students sync's.
30. `plan()` calls no WordPress function, so the sentences and the states are worked out in `context()` and read from `$context['notes']` and `$context['statuses']`. A suite overrides `$context['encode']` with `json_encode`.
31. Two accounts that carry one row's record ID, and a pair whose two rows are stamped to different accounts, stay listed under `same_person`, each with a sentence of its own (A14a's first commit): "Two accounts carry this row's record ID. The enrollment was placed on the older one; check which account is the student's." and "The two rows of this pair are stamped to different accounts. The enrollment was placed on the report row's account; check which account is the student's."

**The enrollment store (from A3, commits 9be8840b and c3f14fff) and what it showed about all three record types.**

32. **A status that is not registered is dropped from a query's list.** WP_Query keeps only the statuses registered at that moment, so `uninstall.php` registers `wpcpm_removed` (`WPCPM_Enrollments::register_post_status()`) before the three `delete_all()` calls; without it every removed enrollment, mentor record and note stayed in the database at uninstall. None of the three classes' queries runs before `init`, and `wpcpm_activate()` and `wpcpm_deactivate()` never query these post types. Every suite whose stand-in answers `get_posts()` drops a listed status that is not registered: `bin/test-enrollments.php` and `bin/test-uninstall.php` do; `bin/test-mentor-records.php` and `bin/test-person-notes.php` get the same in the next merge's follow-up.
33. **An enrollment's key is fixed at its first write.** Before it inserts, the fill looks a planned unit up by its Students Reports ID and then by its Students ID (`find_by_key()` resolves both); a post found by either is filled and keeps its key, and only when neither finds one is a post inserted under the plan's key. Two units of one run that resolve to one post are listed, blocking, and neither is written (A15a). Without this, a Students row alone that later gains a report row would make a second enrollment for one person.
34. `WPCPM_Enrollments::insert()` writes the key last, so a post that holds its key was written whole; a post with no key is taken up again by its exact title, its leftover meta rows deleted first, which is not a record deleted for good. `fill()` (A15a) writes the key last too, or treats a keyed post with no `source` as unwritten; it never doubles the `_wpcpm_enr_airtable` rows; it counts the malformed Airtable IDs it drops.
35. `closed_from`: at a current state only `''`; at a closed state `''` or a current state. `fill()` never writes `''` at a closed state: it applies design 3.2's rule (`enrolled`, or `registered` for Spam), since an enrollment closed with none can never be reopened.
36. `get()` answers `array()` for an array field never written (tutor, answers, files, registration, graduation, alumni, feedback, mailed, source) and `''` for a scalar.
37. `wpcpm_enr_field` has two sentences: "The enrollment has no field %s." for a name not in `FIELDS`, and "The enrollment's field %s cannot hold that value." for a field that exists and is given a value it cannot take (a `user_id` that is not a whole number of zero or more, an object). A4's first commit puts the second sentence in and refuses a digit string too long to be an account's ID.
38. Deleting an account through WordPress's own screen with "Attribute all content to" moves that person's enrollments and mentor record to the other account, because core rewrites the author of every post type; without it the posts keep an author that is gone. A4 (the lookups by person), A10 and the release's review each say what a reader does with such a post.

**One current enrollment, the lock and patch() (from A4, commits 1dfcee16 and 3f1d4eff).**

42. **A writer that changes an enrollment's author** (A15a's `fill()`, when an account is found for a person held by address; release 2's path of design 9.6) takes the address's lock and then the account's. Neither lock waits: if one is held, both are let go and the writer answers `wpcpm_person_locked`. With both held, when the account already holds a current enrollment the case is listed, blocking, and nothing is written. For `insert()` and `patch()` an account and an address stay two persons, because a fenced account that carries the same address is another person (design 3.1).
43. The fill inserts only under its own lock `wpcpm_people_fill`: the person's lock does not serialize two inserts of one key for two people. It never inserts a current enrollment that has neither an account nor an address.
44. `by_person()`, `by_email()` and `current_of()` are for one person at a time. A11 and A12a build their lists from one query of every enrollment with the meta cache primed once, never from these lookups per row. `by_person()`'s ascending order is for history: A10 sorts again (the current one first, then the newest), lists a second current enrollment where a person holds two instead of hiding it, and handles an author whose account is gone (item 38).
45. No screen prints a refusal of `insert()`, `patch()` or `move()` unchanged; "Change the state with a move." is written for code. A screen routes a change of state through the move controls.
46. A6's commit also brings to `WPCPM_Enrollments`: the post and meta caches primed once in `by_person()` and `by_email()`; `patch()` answering a partial write with a `WP_Error` that carries `array( 'changes' => what was written )`; and `patch()` refusing, with the "cannot hold that value" sentence, an `email` that is not a string or is `''` on an enrollment with no account.

**The screenshots (from A18, commits cff8213c, d0225baf and cd8fd8e7 on stream B).**

39. 4.10 gains `delete_all()`: called from `uninstall.php` only, right before the option sweep, it forgets the stored non-image files this class wrote (an entry whose stored part names its own attachment ID and carries a sha256) and deletes the option. Private Media Library attachments stay at uninstall, as the plugin's policy already is. `WPCPM_Image_Upload::accept()` takes two optional rules, `max_side` (default 4000, every other caller unchanged) and `max_pixels`; the files class passes 8000 and 16,000,000, so a full-page or 5K screenshot is kept. The request is `wp_safe_remote_get()`, https only.
40. The same picture twice (A15a): for the account's current enrollment, a column the account's own images hold takes the account's entry; the Airtable copy of that column is left out of the enrollment's files and stays stored and counted.
41. A file's name can be personal: A11 and A19 escape it and never print it in a report. A16b leaves a margin for one file's re-save after the deadline. The 9 December rehearsal times the option's rewrite and counts the failed entries that clear on a fresh listing.

**Moves and the history (from A6, commits 7ccfdace, 423af5fd and 6a310120).**

47. **A change is in the history or it did not happen.** When its history row cannot be written, `move()` and `patch()` put the change back, answer `wpcpm_enr_write` and fire no action. No code says "made, with no history".
48. **A patch's history row holds no personal value.** For name, email, username, tutor, answers, files, registration, alumni, feedback, graduation, mailed and reason its data records only that the field changed (`array( 'changed' => true )`); for mentor, track, status, institution, start, end, hours, edited, graduates_on and help_desk it keeps `from` and `to`. A move's row keeps its reason, in the message and in the data, as design 9.4 wants. This tightens design 3.7 for release 1. The fill's row (A15a) is `enrollment_filled` on the `system` ground with field names only, written inside the locks its caller holds, and never looks a mentor's name up per row.
49. For release 2's B7 and B8: the exporter exports, and the eraser erases, the audit rows of every enrollment and mentor record of the person (`entries_for_enrollment()` and `entries_for_mentor_rec()` for each key). The eraser blanks the reason and the note in the message and the data and a mentor's name in a mentor sentence, and keeps the kind, the ground, the actor and the time.
50. A reader derives "current" from the state, never from the flag alone: the flag can lag the state for a moment between two writes. `reason` is shown only at Dropped out; it is kept through a Reopen.
51. Codes beyond 4.3 and 4.4: `patch()` refuses a ground `grounds()` does not list with the audit's `wpcpm_audit_ground`, before any write; `move()` and `patch()` refuse an actor that is not a whole number of zero or more with `wpcpm_move_ground`; a removed, unknown or malformed key answers `wpcpm_enr_unknown`; a target that is not a state answers `wpcpm_enr_state`.
52. The history sentences: "Moved from %1$s to %2$s."; "Moved from %1$s to Dropped out: %2$s." (no period added after a reason that ends in "?" or "!"); "Mentor changed from %1$s to %2$s."; "%s was assigned."; "%s was unassigned."; "%s changed." with the field's word.
53. Before `people_shadow` goes on: the Student Duplicate Finder's scan (`includes/tools/class-wpcpm-duplicates-scan.php`) sees only bare record IDs in post meta, so it does not see an enrollment's `students:rec...` rows as references and has no label for `wpcpm_enrollment`. The release's review settles whether the scan must learn them for the shadow weeks or whether the fill's listing of a row gone (A15b) covers it.

**The import's read and plan (from A21, commits 6bb094cd, 2542de4c and 93073c92 on stream B).**

54. **One list of columns for a read.** `WPCPM_People_Fill::read_fields( $table )` (new, A16b) returns, for `reports`, `COLUMNS['reports']`, the question columns of every live track and the 13 file columns, with every `HELD` column removed, and never a certificate code column. The fill adds `code_columns()` on top; the import calls it as it is and keeps its own prefix filter as a second guard. Until A16b, `WPCPM_People_Move` computes the same list in a private method; M5's follow-up swaps in the shared call with a check that the two lists are equal.
55. The read (4.12) has the keys `v`, `read`, `fields` (the columns asked, per table), `links` (record ID to name, for the Languages and Country rows), `links_unread`, `tables`, `repaired`. A saved file keeps of an attachment only its id, filename, size and type, in every column of every table. The read writes nothing on the site but the Airtable client's own schema cache. New code `wpcpm_people_import_columns`. The saved read carries the live tracks' report answers, free text among them: only the `HELD` columns are kept out.
56. The plan (4.12) has the keys `read`, `saved`, `applications`, `archived_mentors`, `already`, `same_address`, `counts`; the counts gain `same_address`, `no_address`, `applications_unread`, `link_names` and `links_unread`. An existing application is found by its address (through `sanitize_email()`, lowercased, compared exactly), never by `email_hash()`, which depends on a site's salts; A22's second-run lookup uses the same match. Every Mentors Status other than Vetted - positive, Active and Inactive is archived and counted by its Status.
57. For A22: every answer goes through `WPCPM_Mentor_Application_Form::clean()`; `privacy` is passed as the consent evidence, not as a field; `institution` is `''`; an application with no address is stored without failing; `command()` handles `--save=-` before `save()`, prints `summary()` only, and calls `ready()` on write runs only. A23 archives exactly `archived_mentors`. For release 2: `ready()`'s one sentence is wrong for a saved read with no time.
58. A live track's question that has no column in the base makes Airtable refuse the whole read (an unknown field). The fill shares this; the 9 December rehearsal shows it.

**The moves, second look (from A6, commit 7754943f).**

59. A move whose put-back fails (the history row was refused and the state could not be put back) fires `wpcpm_enrollment_moved` and answers `wpcpm_enr_write` with data `array( 'moved' => true )`. `insert()` and `patch()` refuse a mentor that is neither `''` nor a mentor's key. `help_desk` is in the changed-only list of item 48: its history row never holds the link.
60. For release 2: the mentor's sentence puts a mentor's name in a history message, so the eraser for a mentor reaches those rows, or the row keeps the mentor's key in its data and the name is resolved when the row is read. A reader never caches what it read from an enrollment without that enrollment's action.

**The list view and the roster rows (from A11, commits 8f5272af and fbab1ab8 on stream B): parity with today's roster.**

61. A roster row's status is the stored raw status while `from_airtable()` of it still gives the stored state; otherwise it is the state's words. A row that came from "Interested" says "Interested" and is left out of a school's signed-up count, as today.
62. **A14a stores what today's roster shows,** from the Students row as the students sync does (`class-wpcpm-students-sync.php`, near lines 1305 to 1318): the name (Students "Full Name"); the start and the end as the base sends them; the institution (the first "Educational Institutions" ID); the username by `wporg_username()` of the Students "WP Profile", else the report row's; the tutor so that today's text can be reproduced (the "Tutor " cell, else the "Tutors official" link's record IDs joined by ", "); the team as the resolved team names (`context()` carries the names the sync resolves); the hours from the report row's "Hours" as text; `registration` and `answers` holding each cell's text under its column name; the raw status kept in the status meta. Once A14a has settled the stored shapes, a follow-up on stream B aligns `WPCPM_People_Views`' private readers of tutor, registration and answers with them.
63. **A19 compares with these rules:** `email_key` only, since the record lowercases the address; `mentor_name` only when the mentor has a live record; today's side filtered through `WPCPM_Roster_Index::NEVER_SHOWN` (Spam and Duplicated rows are stored today and hidden by every reader); `reports` by the first row; `has_mentor` under a case of its own, not blocking, when the Students row's own "Mentor" link and the report row's disagree; an unknown Status, or a cohort name that is no live track, is a fill problem (`unknown_status`), not a difference of the views.
64. The list view is one option of about 0.7 MB for 1,250 enrollments and 110 mentors (autoload off), built from two queries that load every meta row of every enrollment. The 9 December rehearsal times `build_list()` and reads its peak memory; it is built in pages of 200 if that is high. A15a calls `write_list()` after each apply, a whole build each time. A10 never calls `list_view()` per row.

**The reader and its doors (from A9, commits cfbaf6b8 and 73612916).**

65. **The copies branch never reaches a door.** The one exception to "A9 touches no caller of the getters" is the students sync's private `mentor_user_id()`, which calls `mentor_copy()`: through `heal()` it would otherwise have made the copies' program row depend on the setting. The five copy readers keep no native return types, though 4.7 shows them: the moved bodies behave exactly as before, and the reader's own methods carry the types.
66. Item 47 has one exception, item 59. A put-back that is refused on the state stops there, so the current flag, closed-from and the reason keep the move's values and the record agrees with itself. Item 48's lists follow item 59: `help_desk` is changed-only.
67. `WPCPM_People::on_site()` is `! empty()` of the stored value, so `'no'` or a non-empty array would read as on. Nothing registers or writes `people_on_site` in release 1; the task that first registers it (release 2's A25) sanitizes it as a boolean.
68. From the copies, `mentors()` counts a mentor active only when the sync's Active flag is 1, as every screen does, and its rows have `post_id` 0 and `country` and `since` `''`. A10's record branches keep 4.7's types (`get_user_by()`'s false becomes null) and its `counts_by_state()` drops zero counts in `states()`' order. A19 compares mentors on key, state, user_id and email only, and pairs enrollments through `find_by_key()`, never by key equality: the copies' key is the Students Reports ID, while `user_for_key()` takes a Students ID.

**The mentees' lists, the cards and the account keys (from A12a, commit 2acda489 on stream B): parity with what the two syncs write today.**

69. **Each field comes from the column design 3.2 names, which corrects item 62 on the name and the username.** Name, address and username: the Students Reports row, else the Students row (the username through `wporg_username()`). Start, end, institution and tutor: the Students row, else the report row. Today the roster reads the Students row and the program row and a mentor's list read the report row, so where a pair's two rows differ, one view differs from the record whichever is stored. A19 blocks only on the fields design 6.2 names for each view: the program row's name, address, status, track, start, end, institution, hours and mentor; a roster pair's school, tutor and dates. It counts the rest per field (`name_differs`, `username_differs`), not blocking. Confirmed by the product owner, 27 November.
70. **A mentor's list and the active flag keep today's rule** (design 6.2: "the same keys, the same past flags"). `mentees_for()` holds the mentor's enrollments whose `status_of()` is in the mentors sync's two lists (`student_statuses` and `past_statuses`, cleaned as the sync cleans them, `class-wpcpm-mentors-sync.php` near line 1454); `is_past` is the past list. The program row's `is_past` is the same test, and `wpcpm_student_active` is `1` only when the chosen enrollment's status is in the first list. This amends 4.8 ("`1` while an enrollment is current") and A12a's "true for a closed enrollment": Waiting for a decision, Not continuing and Did not complete are on no list today. Moving these to the states is a later release's change, on the product owner's word. Confirmed by the product owner, 27 November.
71. **The enrollment an account follows** is chosen as the students sync chooses among several report rows of one address (`governing_reports()`, near line 1955): of the person's enrollments whose status is in the two lists, the newest in the first list, else the newest; when none is in a list, the current one, else the latest.
72. **`wpcpm_student_institution` is deleted, never written empty,** when the chosen enrollment names no school, as the sync does (near line 1511): the institution fence reads it, and a stamp that outlives its link fails open. This is a derived key, not a record, so the rule against deleting does not apply. `wpcpm_student_course` is left in place when the record names no track, as `remember_course()` remembers it. Confirmed by the product owner, 27 November.
73. **Reversed by item 85 for the list: read item 85 first.** A mentor's counts are computed whatever the mentor's state, and an active mentor with no students gets `array()`, 0 and 0. The mentor's account keys gain `wpcpm_mentor_profile` (`WPCPM_Mentors_Sync::META_PROFILE`), which the provisioning writes today.
74. A builder makes no network call. When the profile cache holds nothing for a mentor, `account_keys_for()` carries over the profile facts the account's stored card holds for the same mentor, so a card never loses its picture or chat name. Release 2 plans the pass that refreshes the cache.
75. 4.8 gains two refusals: `wpcpm_people_views_account` "That account does not exist, so nothing was written to it." and `wpcpm_people_views_no_mentor` "That account holds no mentor record, so no list was written." A mentee row has 18 keys: `phase_assign()` unsets `email_key` and `mentor_ids` before the list is written.
76. **A19 compares only what today's syncs keep fresh** (adds to item 63). Not compared, each counted: a student account whose chosen enrollment's status is in neither list (`not_read_today`: the sync leaves its row as it was); an inactive mentor's list (the revoke deletes it today, and item 85 has the record's writer leave none). Never compared: `profile`, `link`, `accessibility`, `report_files`, `institution_source`, a card's profile facts, and a roster row's status for a pair the plan already lists as `status_disagree`. The two mentee counts compare as whole numbers, an absent key being 0.
77. For A14b: a mentor record's `sponsorship` is a map of column name to cell text ("Sponsored", "Wants to be in the looking for sponsors list"), which `sponsorship()` reads. For the release 2 plan (A31): the students sync also writes `WPCPM_Students_Sync::META_PENDING`'s stamp and `WPCPM_Student_Activity::META_EDITED`, which 4.8 does not list; a site writer keeps them true.

**The student rows (from A14a's first commit bca969c3 and the questions it raised).**

78. A13's pairing checks read the units from the private `pair()` through reflection, so the pairing stays proven apart from placement: rules 1 and 5 put problems on rows that A13 pinned as having none. A check that said "no problem" names the cases it excludes (`cannot_pair`, `link_disagrees`), and the same rows carry their exact `status_disagree` and `two_current` problems in A14a's checks.
79. **A certificate code never enters a hash.** The sealer is random, so a sealed code would change the hash of 4.9 on every run, and a plain code in a stored hash would let a guess be confirmed. The hash covers a marker that a code is sealed, the name of the column it came from and the code's date. With no sealer the marker is absent, so the first run that has one writes.
80. **A link to a row that is gone** (corrects rule 7 and design 6.3 on where the old ID is kept): the field is left empty and the old ID is kept in the `broken_link` problem's `records`, not on the record. `_wpcpm_enr_airtable` holds only the rows an enrollment was filled from, and `find_by_key()` and the views read it, so a dead ID there would say a report row exists. An institution is checked only while the context's list of institutions is not empty.
81. Rule 3 keeps the raw Status when no track is found (item 62): only the track is `''`. `no_track` counts every state but Waiting for a decision, where no track is no case.
82. A blocking `status_disagree` is still placed, with the governing status: design 6.3 says "not placed" where it means it. When Pending graduation governs from the Students row, the track is the report row's when its Status names one. A Status no state holds: on the governing row `unknown_status`, blocking, not placed; on the other row `status_disagree`, not blocking.
83. `several_rows` and `past_take` are listed per address, `two_current` per holder, as item 92 defines one. 4.9's counts gain no key for them: A19 counts the plan's problems by case.
84. The planned unit's shapes, for stream B's follow-up of item 62: `tutor` is `array( 'name' => string, 'email' => string, 'official' => string[] )`, today's text being the name, else the official IDs joined by ", "; `answers`, `registration` and `alumni` map a column name to its text and hold non-empty cells only, the team as resolved names; `graduation` holds `date`, `code_date` and, only when sealed, `code`; `current` is `'1'` or `''`. A14a plans no `files`, `graduates_on`, `mailed` or `access`, and plans `feedback` as `array()` for A14b to fill.

**The mentees' lists, reviewed (stream B, the review of 4dbe0ba3): one ruling reversed.**

85. **Item 73 is reversed for the list: an inactive mentor holds none.** Today the revoke deletes `wpcpm_mentees` (`class-wpcpm-mentors-sync.php`, lines 1904 to 1906: "Their student list is no longer theirs to see"), and that list is what lets a user read a student's report: `WPCPM_Student_Report_Form::rest_permission()` and `audience_for()` check nothing else. `write_mentees()` writes the list only for a live mentor record whose state is active. For an inactive record, or an account that holds no live record, it deletes the list, so the key fails closed. `mentees_for()` computes for any mentor key and writes nothing. The rule this leaves for every later ruling: what the site does today is read in the code before a ruling rests on it, above all where a key grants access.
86. For A14b: a report row that names more than one mentor keeps the first and is listed as `several_mentors`, not blocking: "This report row names more than one mentor. The record keeps the first; leave one mentor on the row in the base." On 27 November one past student sat on two mentors' lists and no current one. A mentor's languages and country are stored as today's directory shows them, as resolved names: the views' `names_of()` drops a record ID.

**The mentees' lists, approved (stream B, commits 0d011e83, 39edbb5e and 29e4fc5f).**

87. **An account keeps following its stamped enrollment,** as `choose_report()` does first: when the account's `wpcpm_student_record_id` names one of the person's enrollments on the two lists (by its key or an ID in its `airtable` field), and that one is on the first list or none is, it stays; otherwise item 71's order. The record keeps no created time, so the start date stands in for "newest", a tie going to the greater key.
88. **One scan per request.** The views keep the enrollments and the mentor records they read in a memo keyed by `wp_cache_get_last_changed( 'posts' )`. Core moves that value on every write to a post (`clean_post_cache()`) and on added, updated and deleted post meta (`wp-includes/default-filters.php`, read in 6.5, the plugin's minimum, and in 7.1), so any write drops the memo with no hook of the plugin's. It holds only the records; the lookups, the settings, the profile cache and the account's keys are read fresh. It is per process: a long run sees another process's writes late, so the switch runs with the writers frozen. Without it a full rebuild scanned every enrollment about 220 times.
89. The views read the two status lists through `WPCPM_Mentors_Sync::tracked_statuses()`, where a status on both lists counts as active. `wpcpm_student_course` is answered only under `is_course()`'s test (a status on the first list that is not Paused or Pending graduation), as `remember_course()` writes it; its seeding of an account that never had the key is not mirrored. A cached empty profile lends no stored facts. `write_account_keys()` writes `wpcpm_student_updated` after a student's keys. `WPCPM_Mentor_Records::find_by_key()` and `WPCPM_Person_Notes`' readers compare the key exactly (item 26's reason): a note under a key one letter case apart was read, counted and removed with another person's.
90. For the release 2 plan (A31, the switch's rebuild): every mentor record is filled before any list is written, since an account with no live record loses its list; the lists are written before the account keys, or both for every mentor, so a list and its counts agree; `account_keys_for()` reads two keys of the account, the stamp and the stored card.

**The student rows, reviewed (stream A, the review of d2436683).**

91. **The Students row's Pending graduation governs only while the report row is current.** When the report row's state is closed, the report row is ahead: it governs, and the pair is listed as `status_disagree`, not blocking, with a sentence of its own ("The Students row still says Pending graduation, but the report row has moved on. The report row's status was used."). On 27 November the site's copies held 9 such pairs, every one a graduate, among 27 pairs that disagree at all; the letter of design 6.3 would have recorded each as waiting to graduate and blocked on it. When the governing Status names no track, the other row's track comes before the weaker steps of rule 3.
92. **One holder is every unit that shares an account or an address** (joined both ways), and rule 5 applies to that holder. A unit found by its stamp on one account and another found by the same address were two holders, so one address could hold two current enrollments.
93. **A Duplicated row is set aside before the pairing.** It never pairs, makes no enrollment and is counted `duplicated`; a "Students Reports" link that names it is not followed and is no `broken_link`. Paired first, a duplicate report row took its Students row with it, and an enrolled student left the record with only a count.
94. **`no_address`** (new case): a current unit with neither an address nor an account is not placed, and blocks: "This row has no address and no account, so the enrollment cannot be held for anyone. Add the student's address in the base." A closed one is placed, held for no one, and listed without blocking. Item 43 already has the fill refuse the current one; now the plan says so.
95. **A code that could not be sealed never costs a stored one.** An entry whose code was held (no sealer, or the sealer failed) carries `'held' => true` beside its hash, and A15a leaves a stored `code` in place for it. Where the context gives a keyed fingerprint (`WPCPM_Secret::fingerprint()`, whose key the sealing shares), the hash covers the code's fingerprint, so a corrected code reaches the record; without one it covers the marker, the column and the date of item 79. A row with a code in more than one column keeps the first column by name, case ignored, and is listed as `two_codes`, not blocking: "This row holds a certificate code in more than one column. The record keeps one; clear the other in the base."
96. **A linked cell is stored as its names.** `plan()` resolves the Languages and Prefered language cells of `registration` through `$context['links']` (record ID to name), keeping an ID the map does not hold. A16b fills the map by reading the linked table once per run, as the import's read does (item 55), and A17a the mentors' Languages and Country.
97. The school list of item 80 is the site's own record of schools joined with the sync's lookups, and a school is gone only when that joined list is not empty and lacks it: the lookups alone miss a school with no name and one added since the last mentors sync. When both rows give one state and the governing words are empty, the other row's words are kept, so a row that says "Interested" on the Students side still says it (item 61). If the encoder fails, the hash is taken over PHP's own `serialize()` of the same sorted fields, never over `''`.
98. For A19 (adds to items 63 and 76): a roster row's status is compared by its state, since the two tables word one state two ways; `counts['persons']` is the persons with a placed enrollment.

**The student rows, second look (stream A, the review of 4d869b93 and e596f43c).**

99. **Item 91 is narrowed to a graduate.** The Students row's Pending graduation gives way only when the report row says Graduate: design 3.3 lets Pending graduation move to Graduated or back to Enrolled and nowhere else, and all 9 pairs read on 27 November were graduates. Its sentence: "The Students row still says Pending graduation, but the report row says the student graduated. The report row's status was used." Beside any other closed report status (Dropped out, Fail, Not moving forward, SPAM) Pending graduation governs and the pair blocks, as rule 1 says; beside a report Status no state holds it governs and the pair is `status_disagree`, not blocking (item 82).
100. The context's `fingerprint` is the sealer's twin: a callable handed in, the second and last thing `plan()` may call that is not its own, and the suite proves its path with a stand-in. `duplicated` counts rows, so a pair marked on both sides counts two.
101. A known gap, left for the rehearsal's numbers: an account stamped with a row that is set aside as Duplicated, whose address differs from its rows', is not found, so its enrollment is held by the address. A19 lists every account that holds a program row and has no enrollment in the record (`no_enrollment`, not blocking), so the 9 December rehearsal shows how many there are.

**Before A14b (the student rows approved at dd027a73) and from the review of the import's write step (stream B, a283d4bf).**

102. **One name for Airtable in every sentence an Administrator reads.** The fill's sentences said "in the base"; design 9.4 says "in Airtable". A14b's first commit changes them all, and no later sentence says "the base". On the Watch card a row's own sentence, when the fill wrote one, is shown in "What to do", and the card's words for the case only when it wrote none; the card has words for `several_rows`, `no_address`, `two_codes` and `several_mentors`, and "Something else" for a case it does not know.
103. **An application is matched by its address everywhere,** which amends item 29: `context()` carries the site's mentor applications by address (through `sanitize_email()`, lowercased, compared exactly), as the import does (item 56), never by `email_hash()`. An address that `sanitize_email()` changes beyond case and spaces is treated as no address: it would match another person's.
104. **The import on a rehearsal copy** (4.12 gains these). `may_write()` also refuses while `mentor_activation_enabled` is on, with `wpcpm_people_import_activation` "Turn off mentor activation on this copy first: with it on, the Mentor Status Checker would act on the applications the import writes." The applications it writes are selected ones dated by their rows, so the daily job lapses them and the checker reads them; with the activation on, the checker would call it, and that writes to Airtable, makes an account and sends an invitation. The 9 December rehearsal runs on a copy with no route out, cron off and blank tokens (the rig's `bin/check`), and looks afterward for imported applications left at `new`.
105. The import's consent evidence carries the Mentors row's ID (`record`) beside `source`, so an application stored before its import key was written is found by it and finished; the same window inside `store()` itself is left and checked at the rehearsal. A list answer that the form's own list drops is counted, and a write run stops before `apply()` while any link name is unread. `--save` is refused with `--since-last` (a saved read is whole) and `--save=-` without `--dry-run`; `--dry-run` is read by its presence. On a site where no run has written, `--since-last` says that every row counts as changed: in release 1 it narrows only on a copy. Items 55 and 56 gain the keys `since` (the read and the plan) and `unchanged` (the counts). The wrapper for `WPCPM_CLI` hands no client when `--from` is given.

**Feedback and the mentor rows (from A14b, commits b66f5e81, 520a33c7, 7f74f4e1 and 2db664b6).**

106. **A cell is kept only when it is what its column allows.** People type into select cells: the fixtures made from the live base show a typed address in two Feedback selects and a typed sentence in a third, so a column's type does not say what its cells hold. A Feedback select answer is kept only when it is one of its column's own choices (the form's for f1 to f4; the constant `OTHER_CHOICES` for the 50-hour and older forms, pinned against the fixture without its typed labels), a rating only as a whole number from 1 to 5, a consent only when ticked, a mentor link only as a record ID. What is dropped is counted in `feedback_dropped` and kept nowhere: no field, no hash, no problem, no error. 4.9's counts gain `feedback_dropped` (cells of the rows placed) and `feedback_waiting` (Feedback rows whose student rows were not placed), so the Feedback rows add up.
107. **Which account a mentor record takes.** An Active row: the account that carries its record ID, else the account at its address, behind provisioning's one fence (an account stamped with another Mentors row is not adopted; the row is listed and held with no account, as provisioning skips it today). An Inactive row: the account that carries its record ID, and no other; provisioning never saw Inactive rows. No role is checked, as today, and a mentor record on a student's account is not listed: a graduate who mentors is the program's own path. Two accounts that carry one mentor stamp: the record goes to the account `WPCPM_Mentor_Provision::find_by_record_id()` answers today, and the case is listed. The application is matched by address (item 103), a spam one never, the activated one before a selected one before the rest.
108. Cases since 4.9 was written: `several_mentors`, `several_feedback`, `no_address` (a current student row: blocking; a closed one and an Active Mentors row: not), `two_codes`, and `same_person` with a sentence each for a look-alike, a shared student stamp, a split pair, two Mentors rows on one account and two accounts on one mentor stamp. A counter that splits a case splits it by `blocks`. Every sentence says what happened and, where there is something to do, what to do, since the Watch card shows it under "What to do".
109. The planned shapes, for stream B's follow-up of item 62. A mentor record: `since` a Unix time (the account's activation stamp, else the row's created time); `country` as item 122 has it; `languages` and `expertise` lists; `sponsorship` and `answers` maps of column name to text, non-empty cells only; `application` a post ID or 0; `airtable` the Mentors record ID. An enrollment's `feedback`: form key (`f1` to `f4`, `f50h`, `older`) to `array( 'answers' => column to text, 'mentor' => a record ID or '', 'time' => 0 )`; the Feedback row's ID goes into `airtable['feedback']`.
110. For A15a's first commit, four small points left by the second look: the rating and mentor patterns end in `\z` (a value followed by a newline got through `$`); `Email` and `Course` are never answer columns, whatever a filter names; the docblock says `feedback_dropped` counts the cells of the rows placed; two pins (an unticked box is not counted; a link of the wrong length is dropped).
111. For A17a: the mentors sync reads Active rows only (`class-wpcpm-mentors-sync.php`, near line 1550), so its `record` phase reads the Inactive rows itself, and a record whose row a run did not read is never taken as gone.

**The reader's record branch (from A10, commits 6508ba29 and 0679fb4e).**

112. From the record, `enrollments_of()` and `enrollment()` answer `get()`'s fields less four: `access`, the sealed code, `reason` at any state but Dropped out, and `source` (the fill's stamp). Every other field is answered as stored; the screen that shows a field is the one that fences it. `program_row()` and `mentor_card()` from the record read two keys of the account through the views (the stamp of item 87, the stored card of item 74), so they are not the record's alone.
113. **For A19** (adds to items 63, 76 and 98). It counts like with like: for each existing account, the status of the enrollment it follows, from `program_row( $id, 'record' )`, against its copy; never the reader's two counts against each other, which count different things (enrollments against accounts, an enrollment held by address, a stored list that lags). It pairs mentors and enrollments by key, never by order. It runs in the fill's tick or the command and stores its report; the Watch card only reads it: a whole comparison is some thousands of queries on a real site, and the suites' stand-ins count about a third of what a site runs. It writes the report's fill row for a failed or an incomplete fill too, so the card can say so. It adds to `includes/modules/class-wpcpm-administrators-dashboard.php` the one line that hands the card `WPCPM_People_Parity::read()`. The 9 December rehearsal counts the queries of one run with `SAVEQUERIES`.
114. For the release 2 plan (B9): `WPCPM_Students_Dashboard::is_student()` and `WPCPM_Mentors_Dashboard::is_mentor()` are not doors, so the setting does not switch them; the record governs them only when each caller is rewired. Then a student whose only enrollment is Dropped out, Not continuing or Did not complete loses their past Student Report Card; a revoked mentor who keeps the stamp loses the Mentor Report Card page, empty today; a registered student and a graduate never stamped gain the card; a Mentor role with no live record loses its routing. The review of 6508ba29 lists thirteen gates with their lines; the product owner decides each.

**The Watch card (from A20, commits 7c5db52a and 08adfc4c on stream B).**

115. "What to do" shows a row's own sentence when the fill wrote one that differs from the case's words, else the card's words for the case. Every text from the report goes through one cleaner that takes out any web address and any word holding "airtable.com". The blocking table and the Good to know table are one family (`fixed`, the same four widths). With nothing blocking the head holds no digit ("Nothing blocks the move." / "...; one row is good to know." / "...; some rows are good to know."): the number beside a title is the first number its phrase says, or zero. Each line about the last fill names the fill and the tables of its groups. Before any fill the body reads "Tick Fill the site's record from Airtable at each sync on Settings > Advanced and the site fills its record at each sync. To run a fill now, use wp wpcredits people_fill." The card's suite keeps its drawings for the layout harness, open states among them, and `blocks/administrator-dashboard/block.json` names the card in its Watch list.

**The import's archive (from A23's stop; stream B).**

116. **The archive holds rows and no file bytes.** The fixtures read on 26 November show no attachment column in Lessons, Students, Mentors or Feedback, and 13 in Students Reports, the report's own file columns, which `WPCPM_People_Files` handles; so design 7.4's "each Lessons file" has nothing to fetch, and `archive()` downloads nothing. An attachment-shaped cell in an archived row is kept as its id, name, size and type and counted. The columns of Students Reports that do not come over are the 13 the fixture names (5 ending in "(DELETED)", 8 in "- final grade"), not eleven. "Duplicated rows" are rows of Students and of Students Reports whose Status is exactly Duplicated. A table archived whole takes every column of the client's cached schema less `HELD` and the code columns, and with no schema the archive is refused. `--archive=-` writes the whole archive as one document on standard output, so a run on the live site leaves nothing on the server's disk; `--archive` is a run of its own, refused with every other option but `--part`.

**The fill's write step, reviewed (A15a, commits 83c4f6ed and 19b46c9a).**

117. **The stamp keeps the plan's own hash.** A planned enrollment may carry `files` (a file column to its Airtable attachment IDs), since `apply()` needs the cells and 4.9 gave it none. `_wpcpm_enr_source` keeps the plan's hash and, apart, a digest of the files written; a unit is unchanged when both equal the stored ones and the stored author is the planned account. So stored hashes stay comparable with `plan()`'s, which A15b and release 2's A31 lean on.
118. **Held, sealed and no code are three hashes.** A held code puts a marker in the hash input and is stored nowhere: hashed as "no code", a code cleared in Airtable after a run with no sealer was never removed. A code that did not change is not sealed again: under the lock the stored and the planned code are unsealed in memory and compared, and the stored value is kept when they are equal, so the random sealer rewrites nothing and names nothing in the history.
119. **One unit, one post.** Both of a unit's IDs are looked up. The same post, or one post: it is filled. One live post and one removed: the live one is filled. Two live posts: the unit is refused (`wpcpm_fill_two_posts`), neither is written, and A15b lists it as blocking with both keys; an Administrator removes the stale one. **The fill never removes a record by itself:** a removal cannot be undone in code (item 14), and pairings move during the shadow weeks. Two units that find one post: the strongest match owns it and the other waits a run (`wpcpm_fill_same_post`), as item 127 ranks them; nothing is refused for both (amended by item 127: the rule as first written refused two equal matches for good).
120. **One map per call.** Every stored key, old ID, stamp, status and author of the type, at every status, is read once (three queries) and answers the lookups, the clashes and the unchanged shortcut; only the units to write are read again under their locks. It is also the record's part of `context()` that A15b builds: one reader, shared. The fill's lock is re-checked or extended at each unit, and the walk stops with `wpcpm_fill_running` when the row no longer holds its token.
121. A put-back clears the stamp first, puts the fields back and writes the old stamp last, so a failure anywhere leaves no stamp and the next run writes with a row. A mentor record's write refused part way is put back as a refused history row is. Images get their author only after a fill that succeeded. A removed unit is counted apart, not as unchanged. The mentor path of `remove()` takes the fill's lock; A17b passes the operator's ID and checks the capability before it calls `remove()`.
122. A mentor record's `country` is today's directory text, every linked country's name joined by ", ", where the context resolves them all; else the first linked country's record ID. On 27 November 3 of the directory's 110 mentors showed more than one country.
123. `WPCPM_Person_Notes::reader_key()` keeps a key that is a record's own key, removed or not; only a key that is nobody's own and resolves through an old ID to a live record becomes that record's key. Otherwise removing a record could remove another record's notes.

**The setting and the sync (A16a, commit 7e373760).**

124. The settings row's description is its first sentence; the second sits in the row's Details fold before the off hint, as the Institutions' record row has it. With the setting on the sync's outputs take two slices: the due mark is stored, then the outputs are written with the mark's moment, so a run that dies between the two writes them once, whole. The progress percent divides by the sum of the weights of the phases listed at that moment. A run left at `record` after the setting is turned off shows as the last phase, finishing. A16a names no class of the fill: A16b puts the fill's tick in the `record` case and clears the fill's staging where a run ends with the setting off. With the setting off the sync is as it was, pinned by a recording of every write, request, hook, cron call and lock statement taken on the unchanged code.

**The archive, reviewed (A23, commits d0f475df, c70d90fa and ef22e04a on stream B).**

125. 4.14 is amended: `WPCPM_Institutions_Move::in_repository_or_site()` also refuses a path under the content folder, under uploads and under the folder above the content folder, each as written and as resolved. The live host keeps core apart from its web root, so the helper as it was let a private file into the web root, for the institutions' `--save` too. **On the live site a saved read and the archive go to standard output only.** The archive also drops, from requests and documents: Feedback's and Lessons' free-text columns by type, the Mentors lookup of held text, any column whose name holds "password", the Mentors link "Student Report personal table", and the three personal-link formulas of Students Reports. Its known addresses come from rows that are not Duplicated. It writes over nothing, and a file that cannot be made private stops it. `--part` and the `part` argument leave 4.1 and 4.12: a part written from a new read could not be checked.

**What the rehearsal of 9 December checks, gathered from the reviews.**

126. On a copy with no route out, cron off and blank tokens (the rig's `bin/check`): the queries and the time of a first apply, of an unchanged apply and of one comparison, with `SAVEQUERIES`; the first tick of a fill against its budget; a tick killed mid-walk, and that the fill still advances; the units refused as `wpcpm_enr_current`, `wpcpm_fill_same_post` and `wpcpm_fill_two_posts`; the accounts that hold a program row and no enrollment; the attachment IDs that sit on more than one report row; that an image given an author shows nowhere new; what Jetpack Sync and the Activity Log record for about 2,900 new private posts; a run with no sealer, then a code cleared in Airtable; that an author of 0 survives an insert under `wp --user`; the timing of `build_list()` and of a full rebuild of the views; and, after an import, any application left at `new`.

**The fill's write step, second review (A15a, to commit 3f3649ff).**

127. **The strongest match owns a post (amends item 119).** Units that find one post are ranked: a match by the post's own key, then by its report row, then by its Students row. The strongest is filled; every other unit waits a run (`wpcpm_fill_same_post`) and is a post of its own at the next, since the owner's fill keeps only its own rows. The one case of two equal matches under the first rule (a Students row linked to another report row after its post was filled) never cleared. Within one plan two units cannot tie; were they to, the lower key owns the post.
128. An existing post's stamp is deleted before its first write and the new one is written after the history row, so a request cut short anywhere leaves no stamp and the next fill writes the post with a row that names every field; a stamp the database refuses leaves none either. The list view is a write: it is made only while the fill's lock is still the call's, else the walk stops with `wpcpm_fill_running` at the cursor's phase `list`. The two classes' digests of the files are pinned to answer alike.

**The fill between ticks (A15b), ruled before the build.**

129. **An incomplete read writes nothing.** Design 6.1 says it places nothing as gone; it also plans and applies nothing, since a missing page pairs rows wrongly: a Students row whose report row sat on the missing page would be planned alone and written over a record made from both. The callers call `complete()` before `plan()`, and on an error they call `close()` with no plan. The sentence of `wpcpm_fill_incomplete` becomes "The fill read %s short, so nothing was written and nothing was marked gone. The next fill reads it again." A read's entry gains `ended` (the last page gave no offset), and a missing `ended` counts as short. A fill of both groups is whole or not at all.
130. `plan()` lists a record as gone only when the context says the read was complete (`complete`, which the caller sets after `complete()` answered true): a live record none of whose stored rows is in the read with a cell filled. A record whose rows are read but whose unit is not planned is not gone.
131. Staging is per group: the plan's chunks are `wpcpm_people_stage_plan_<group>_<n>` (section 4.1's name is amended), and `clear_stage( $group )` clears one group's pages and chunks, since the two syncs may each be mid-run.
132. **`WPCPM_People_Fill::close( $plan, $facts )` ends every fill**, whatever its outcome. It stores the run row first, turns `apply()`'s refusals into blocking rows (`two_posts` with both records' keys, `not_written` for the rest), calls the report's `build()` and `save()` when that class is loaded (with no plan after a short or failed read), and clears the run's staging. Every problem row carries its `group`.

**The report of differences, reviewed (A19, commit def9f82e on stream B).**

133. **A fill compares its own groups only,** right after that group's sync wrote its copies; the other group's part is carried as stored, with its time. Both syncs run every three hours, 30 minutes apart, each from its own read, and the site writes the copies between fills: a group compared at another time gave blocking rows for rows that were right. A mentor's list and counts are the mentors group's.
134. **A difference blocks once two fills in a row found it.** In a sync's fill (one group) the first sighting is kept and counted (`seen_once`) and makes no row; the same subject and field at that group's next comparison blocks. A fill of both groups (the command) lists every difference at once: it is one read, and it is the run the move is judged by. Release 2's guard (A26, condition 5) takes a report built by a complete fill of both groups run right after both syncs, and A17b's command says so when a sync's last run ended more than 30 minutes before.
135. Also ruled for A19: `fill_incomplete` follows the group's own newest run; a problem is filed by its `group`; a copy on an account that holds the pending stamp is read as waiting for graduation, and without the stamp the case is `pending_not_shown`, not blocking; a row about the start, the end, the school or the tutor names both Airtable rows and says they disagree; a school is the same school by its ID whatever its name; accounts only the record would give a row are counted (`record_only`), never listed (item 114 decides); the comparison reads the copies' program row directly and builds the card without the profile cache, so it causes no write but its report's.
136. Section 4.11's report holds `built`, `fill`, `compared`, `parts`, `problems`, `answers`, `files` and `counts`. The Watch card has words for `not_compared`, `fill_incomplete`, `mentor_link_disagrees`, `no_enrollment`, `several_feedback`, `pending_not_shown`, `two_posts` and `not_written`.
137. **The rehearsal of 9 December also checks** (adds to item 126): no unit refused `wpcpm_fill_same_post` at two fills in a row; the size and memory of the fill's one map; each mentor record written once after the country change of item 122 and unchanged after; the rows of `pending_not_shown`, of two Airtable rows that disagree on a date or a school, and the counts of `no_enrollment` and `record_only` by state; the queries and the time of one comparison with and without an object cache, and the report option's size; and, by hand since cron is off there, a mentor assignment changed between a students-only and a mentors-only fill, which must show no row then and none after the next students fill.

**The fill between ticks, built and reviewed (A15b, commits 0431da28, 0f8f9036 and 18def539).**

138. **A row with no cell filled is set aside before the pairing** (design 6.1: a row erased in Airtable is listed as gone and stays on the site). A Students or Students Reports row none of whose cells the fill reads is filled never pairs, makes no enrollment and raises no case, as a Duplicated row; it is counted `empty_rows`. As first built such a row was a blocking `no_address`, or, with its ID stamped on an account, an enrollment of empty fields that the apply would have written over a record listed gone.
139. **A record that did not come from Airtable is never gone:** an enrollment that stores no `students:` and no `reports:` row, and a mentor record whose key is not an Airtable record ID (release 2 makes both on the site). A record whose own key's row is read with a cell filled is not gone either, whatever rows it stores.
140. **The end of a fill.** After a short read or an error `close()` hands the report `array()`, nothing else: the report compares exactly the groups a plan names. `close()` never throws: a throw in the report rewrites the run row with the fixed error "The report of differences could not be built." and `complete` false. The staging is cleared in a `finally`, and only when the facts say `staged`: the syncs' ticks say it, the command does not, so the command can never delete the pages of a sync between two ticks. A staged plan is whole or absent: its head is deleted before any chunk and written only when every chunk was saved. `complete()` judges every table of a group it is given one table of, and a read that names no table is short everywhere. A run that names no group is not complete.

**The report of differences, second review (A19, to commit c4261d3a on stream B).**

141. A mentor's list makes one sighting per student (`mentees:<the enrollment's key>`), so two students of one mentor changing in two cycles are two first sightings; the two counts are compared only while the lists agree. A skipped run is passed over: a group's flag and time follow its newest run that was not skipped. A mentor record with no name of its own is not a difference: the site shows the profile's name before and after the move. A field blank on today's side has a sentence of its own. A19 is approved.

**For the ticks (A16b, A17a), from A15b's review.**

142. A tick clears its group's staging before its first page; marks a table failed when fewer rows are staged than it read; passes `staged` to `close()`; extends the fill's lock at each apply slice, and takes it again when it ran out and nobody holds it; ends the fill when `stage_plan()` answers false or the staged plan is gone; and never throws: a `Throwable` ends the fill through `close()` with a fixed error, since a sync must never be left unable to end. A17a reads the Inactive rows too (item 111), or every inactive record would be listed gone.
143. M4 and M6 were made as one merge on 27 November (43a97dab, stream B at c4261d3a) with their follow-up (c593bfc1): the two requires and the wrappers of `people_import` and `people_parity` are in. Stream B's own follow-ups wait for A16b (`read_fields()`).

**The students sync's record phase, built and reviewed (A16b, commits d7602af6, 6adff550, eb30f276 and 989552d7).**

144. **A fill that cannot know the certificate code columns writes nothing.** `apply()` keeps a stored sealed code only when the plan held it, so a read that asks no code column would take every graduate's code off the record. The first step of a fill is `codes`: one schema read a fill, before any page, the code columns and the link targets kept in the state (`read_page()` takes them as an optional fourth argument). A schema read that fails is waited on like any refused read and otherwise ends the fill incomplete, reports short. The names a complete fill read are kept in `wpcpm_people_fill_code_columns`: no code column found at all, or a kept name missing now (a column renamed or removed in Airtable), ends the fill incomplete before any page, its sentence naming the column; a new column goes on. A column removed on purpose is accepted by deleting that option, which nothing in release 1 does. Task A16b's sentence about `codes_held` after a failed schema read is withdrawn.
145. **The names of linked rows likewise:** a links read that fails, or a link column whose target the schema does not give, ends the fill incomplete with nothing written (a failed read would write record IDs over names, and back at the next run). Only an ID the map does not hold, a row deleted in Airtable, is kept as an ID (item 96).
146. **A slice played twice ends a fill once.** A slice whose state was never stored (the tick's own lock ran out during it, or the process was killed) is played again by the next tick. So: `close()` answers once per fill (a stored row with the same `started` and groups means nothing is stored or built again); a lock that is held is waited for once, as one of the five waits, at the plan step and at an apply slice whose extend failed; a lock taken again after a newer, not skipped, run of the group started ends the fill; two apply slices in a row that go nowhere end it; a table past 400 pages is failed; a state that lacks its keys starts the fill over, the old lock released. `start()` and `cancel()` let go of a fill (staging cleared, its own lock released) only when the state holds `record`. A canceled, started-over or switched-off fill gets no run row.
147. Also for the ticks: a failed read ends the fill from the read step, with no lock taken and no context read; a lost page is judged by pages, not rows; a skipped run row carries no error; the fixed sentence for a throw is "The fill stopped on a site error."; a fill is keyed by its start second and its groups. The suites' lock stand-in answers a new token at each extend, as `WPCPM_Lock::extend()` does. `$state['record']` holds `group`, `step` (`codes`, `read`, `links`, `plan`, `apply`, `done`), `table`, `offset`, `page`, `started`, `wait_until`, `waits`, `lock_waits`, `stuck`, `restarts`, `reads`, `error`, `codes`, `link_tables`, `links`, `lock`, `cursor`, `counts`: nothing personal.
148. **The rehearsal of 9 December also measures** (adds to items 126 and 137): the plan slice and the last apply slice, with the report's build, against the 120 seconds of the sync's tick lock; the size of the sync's state option during `record` and how often it is rewritten; the ticks and the time of the read with files fetched; the length of the Students Reports request's address with every column named; whether a lock's row is read from the primary database right after it is extended; and a tick killed at the plan step, mid-apply and after the close, with the run rows that follow. A24's guide says what an Administrator does when a certificate code column was renamed: give the column its name back in Airtable.

**Confirmed by the product owner, 27 November ("ok, all as ruled").**

149. Not to be asked again: a stale Pending graduation gives way to a Graduate only (items 91, 99); the import refuses on a copy while mentor activation is on (104); typed text in Feedback selects is never carried (106); the archive holds rows and no file bytes and drops the named columns (116, 125); a unit that finds two live records is refused and listed, never removed by the fill, and of two units on one record the strongest match owns it (119, 127); an incomplete read writes nothing (129); a fill compares its own group only (133); a difference shows once two fills in a row find it, and the command that fills both groups lists everything at once (134); waiting for graduation in Airtable only is good to know, and accounts only the record would give a row are counted, not listed (135); a row with no cell filled is set aside (138); a fill that cannot read the certificate code columns or the linked names writes nothing, and a code column renamed or removed in Airtable stops the fill until its name is back (144, 145); `wp wpcredits sync_mentors` waits with the fill (151). Still his to decide, for release 2: who counts as a student or a mentor once the record decides (item 114).

**The mentors sync's record phase, built and reviewed (A17a, commits f9133edf and 402be0a9).**

150. `record` comes after `assign` with weight 15 and 10 steps. With the setting on, the end of `phase_assign()` stores the due mark after the lists, the assignment emails and their notices, and the next slice writes the three outputs with the mark's moment and moves to `record`. In the fill only `LINKS['mentors']` changed (Languages and Country): `tick()` was generic. A schema read that fails ends a mentors' fill with the linked names' sentence. The two groups share one lock: a mentors' fill that arrives while a students' fill still applies waits once and is skipped that cycle, with every list and assignment email already done. The setting-off pin is a recording of a whole run taken on the unchanged code, which also sees the moments written, statements the lock stand-in does not model, cache writes and filters. A17a is approved.

**For the command (A17b), ruled before the build.**

151. `run()` keeps everything in memory and calls `close()` without `staged`, so it can never clear a sync's pages. It takes the fill's lock before the schema read and holds it to the end, extended after each page and between apply slices of 30 seconds; held at the start, the command is refused with no run row. It obeys the tick's rules (the code columns, the linked names, `complete()` before `plan()`), and a table of either group that is short or failed means nothing of either group is written. A refused read the syncs would retry is waited on in the process, five times at most. It lists the files and fetches none. It prints counts only, and one line for each sync whose last run ended more than 30 minutes ago. `--remove` passes the account WP-CLI runs as, and an account above 0 must hold the manage capability. **`wp wpcredits sync_mentors` waits with the fill:** a fill that waits made each of the command's 200 turns return at once, so the command printed "Finished." with the run still at its record phase; it now waits until the fill's time, does not count that turn, and ends with a warning and no success line when the sync is still running.
152. **The rehearsal of 9 December, more** (adds to items 126, 137 and 148): the copy's stand-in client must answer the schema with the Students Reports table and its certificate code column names (no values) and with the linked tables, and serve the linked rows from the saved read's `links`, or the fill ends incomplete by items 144 and 145; a mentors sync run while a students' fill holds the lock (expect one wait, a skipped run row, the students' staging and lock untouched); the command line during a fill's wait; the mentors with more than one country against item 122.
153. Stream B's follow-up is merged (8b521014, stream B at e62e21cd): `WPCPM_People_Move::fields_of()` takes its list from `WPCPM_People_Fill::read_fields()` and keeps `allowed()` after it as the import's own second guard (item 54 is done); the mentor records suite's helper gives each field in the fill's shape. Stream B holds nothing else of release 1.

**The command, built and reviewed (A17b, commits 60dcc3cd, ae1a425f and cf2a08be).**

154. **The lock is held through the end of a fill.** Right before a `close()` that follows an apply, the lock is extended for a closing time of 600 seconds, in the command and in the tick: the report's build reads the whole record, and it ran on what was left of the last slice's 120 seconds, so a sync's tick could have written under the report the move is judged by. A closing extend that fails closes the fill with no plan and "A fill was running." The command also extends before `context()` and before `plan()`. The one wait for a held lock is the lock's ordinary time at most (121 seconds), so a fill never sits out another fill's closing time.
155. **A wait has a ceiling.** A delay above 300 seconds is not waited on: the read counts as one that will not mend, in the tick and in the command, so a sync is never held running for hours. A pause sleeps 60 seconds at most, the lock extended between two.
156. **The command's words and endings.** `--remove` given selects the removal whatever its value, and an empty key is refused: no fill runs. A removal's lines name no key. A preview exits with code 0; a record already removed is an error with its sentence. An incomplete run prints the rows read and the time taken, never the plan's lines. A run starts a second after the newest stored run of both groups. A sync with no finished run on record has a line of its own. `run()` takes a client or none (a removal needs none). `wp wpcredits sync_mentors`, with either setting, ends with a warning and no success line when the sync is still running after its turns. A17b is approved: every build task of release 1 but A24 is done.
157. Side finding, not acted on: `bin/check-standards.sh` runs out of memory at PHP's 128M on the build machine as it is; the checks were run with a higher limit (no errors).

**The whole-branch review of 27 November (head df615f67, five reviewers by area), and what it ruled.**

158. **The review's answer.** With every setting as it ships nothing a person meets changes: the five doors answer from today's copies, no page, route, block or ability reads the record, the syncs make the calls they made. No Critical finding in any area. The faults below show only with `people_shadow` on, or on a command; each is fixed in one wave before A24.
159. **A certificate code is sealed before a page is staged** (found twice, by the reviewers of the fill's two halves). The staged pages of Students Reports held the codes as Airtable sent them, in an option, from the read to the fill's end, against section 2; only the staged plan was sealed, and no suite looked at the pages. Each code cell is sealed with the site's key before `stage()` and unsealed in memory before `plan()`; a cell that cannot be sealed ends the fill incomplete, nothing written. The command keeps its rows in memory and is as it was.
160. **The staging outlives no cancel.** A slice in flight when a run is canceled or started over wrote its page or its plan after the staging was cleared. A tick that finds its lock gone after a record slice reads the state again and clears its group's staging when no record phase is there; and turning `people_shadow` off clears both groups' staging when no sync is at its record phase.
161. **A record slice holds the sync's own tick lock.** The plan step and the closing slice (with the report's build) could outlast the tick lock's 120 seconds; the run then read as stalled, a new run was started over it, and the old tick, back from its slice, wrote its state over the new run and ended it. Through a record slice the sync holds its tick lock for the closing time; a start that is no restart refuses over a run at its record phase whose tick lock is live or whose fill waits; such a run does not read as stalled. Only a state that holds the record phase is treated so: the setting-off pins stay untouched.
162. **A link is followed across two addresses only within one account.** A Students row whose link named a report row of another address was paired with it, and one person's enrollment took the other's start, school, tutor, registration answers and reason, with nothing listed (design 3.2 pairs within an address). Such a link is followed only when both rows belong to one account, by stamp or by address; otherwise it is not followed, each row pairs by its own address or stands alone, and the two rows are one blocking case, `link_other_address`.
163. **A record follows a row that left.** A Mentors row at a status that makes no record, whose key a live record holds, is planned as inactive (a mentor who left stayed active in the record, and the report blocked on it with advice to correct a row that was right). A live enrollment whose every stored row is now marked Duplicated is listed as blocking, `duplicated_recorded`, to be removed by command: it is not gone, and was listed nowhere.
164. Also for the plan: the count of rows that cannot be paired counts each row once; an address is trimmed of Unicode spaces, and a value that is no single address (a space inside, a comma, a semicolon, no "@") is no address. Item 106's allow-list is the Feedback's choice questions' alone: other selects are carried as Airtable holds them. `help_desk` stays among the fields whose history says only that they changed.
165. **The stores.** A refused history row's put-back multiplied an enrollment's Airtable rows: `update_post_meta()` with no previous value sets every row of a key, which the suite's stand-in did not do. The put-back deletes the key and adds the rows again, a post already doubled heals at its next write, and the stand-in behaves as WordPress does. A mentor record's key is written last, as an enrollment's is. For release 2, before it adds writers: `fill()` checks under its locks that they are still the post's person's.
166. **The Student Duplicate Finder does not see the record in the shadow weeks** (item 53 settled). Its scan took an enrollment's key and its history rows for references to a Students row and would refuse to delete either of two duplicates. The scan leaves out the three record types and their history rows; a row deleted in Airtable is then listed as gone by the fill. For release 2's guard: a record that is gone and still current at the move.
167. **The import and its files.** `save()` creates its file exclusively, as the archive does, and refuses a name that is there (it wrote over a file, through a hard link too, and did not read chmod's answer). On a site that is not a copy, `--save` and `--archive` take `-` only: item 125's rule is code. A copy is told from the live site by the constant `WP_ENVIRONMENT_TYPE` itself, defined as local or development: the live site defines none (read 27 November: production by default), and WordPress would take a variable of the shell in its place. An attachment's link is stripped from any item that carries an attachment ID; files are fetched from Airtable's attachment hosts only; a failed entry keeps no link; the archive skips a lookup or rollup of a held column.
168. **The report and the card.** The not-complete note names its group, and both notes speak of comparing, not of reading (a fill can end on an error after a whole read). The card prints the first 50 rows of each table and says how many more the command lists.
169. **For release 2's plan, from this review.** Its guard takes nothing but zero blocking rows of a report of both groups: with the record deciding, a mentor's list can hold a student today's list leaves out (a Students row at Pending graduation beside a report row at a closed status), and the list grants access to that student's report. The door that resolves a key to an account must not answer a mentor's account for a Mentors row ID. No exporter or eraser of WordPress reaches the record until release 2's tools: a personal-data request in the shadow weeks is handled by hand, on the product owner's word. On a rehearsal copy, imported applications are removed, or the copy reset, before mentor activation is ever turned on there. A24's guide says that students' report images appear in the Media Library as private items once the setting is on.
170. **The product owner's confirmations of 27 November, 12:12 and 12:13 JST ("ok, all as ruled", twice).** Not to be asked again: the lock held through the end of a fill and the one wait for it of two minutes at most (154); a wait's ceiling (155); the command's words (156); a certificate code sealed before a page is staged (159); the staging after a cancel (160); the sync's tick lock through a record slice (161); a link followed across two addresses only within one account (162); a mentor who left recorded as inactive, and a record whose rows are all marked Duplicated listed as blocking (163); the put-back's fix (165); the Student Duplicate Finder leaving the record out (166); the saved read created exclusively, the live site taking no file, a copy told by the constant (167); release 2's guard taking nothing but zero blocking rows of a report of both groups (169). Noted, not a ruling: a personal-data request in the shadow weeks is handled by hand, on his word at the time.
171. **The wave as built: the fill's reading (items 162 to 164).** A Mentors row at a status that makes no record is planned inactive only when its row holds a read cell; a row erased in Airtable stays gone. An address is trimmed of the zero-width characters too (U+200B, U+200C, U+200D, U+2060): one at an address's end kept it from pairing with its own report row. Item 163 left one case listed nowhere, and it is listed now: after a complete read, a live enrollment none of whose stored rows is a live row of the read any more (each set aside as Duplicated, or absent), at least one of them set aside, is one blocking `duplicated_recorded` row and is not also gone. A record whose every stored row is set aside is listed whatever the read, as before; one whose every stored row is absent is gone, as before.
172. **The wave as built: the staging and the locks (items 159 to 161).** A staged Students Reports row carries its code cells sealed and a `sealed` list of the columns sealed, the one key a staged row has that Airtable's do not; a cell that cannot be sealed, or unsealed at the plan step, ends the fill incomplete, nothing written. A staged page of any table holds each attachment item as its ID, file name, size and type alone, never its link or its thumbnails'; the files' list is handed the page as Airtable sent it. `WPCPM_People_Fill::CLOSE_TTL` is public, and a sync reads it through `defined()`, since a suite's stand-in may name none. Turning `people_shadow` off clears each group's staging unless that group's own sync is at its record phase (per group: this amends item 160's "when no sync is at its record phase"). A slice that lost its tick lock, with no record phase stored any more, lets go of its fill: its group's staging cleared and the fill's lock released by token. The plan step takes the fill's lock for `CLOSE_TTL` and extends it for `LOCK_TTL` right before the plan is staged, the new token kept; a failed extend ends the fill with "A fill was running.", nothing staged. Accepted: a process that dies in a record slice leaves the tick lock held for up to about twelve minutes, and a recurring start that falls inside that window waits its whole interval; a lost slice that finds a record phase stored keeps its fill-lock token until it runs out; a page staged before a deploy carries no mark (the setting ships off: no site has staging).
173. **The wave as built: the import, the archive and the files (item 167).** The saved read and the archive are written through one exclusive create (mode 0600 under any umask, the mode and the owner read back), with two refusals of their own, `wpcpm_import_save_exists` and `wpcpm_import_save_private`; a short write or a failed close removes the file; the refusals that need no read (the folder, the place, a name that is there) are made before Airtable is read. A copy is told by one private check: the constant `WP_ENVIRONMENT_TYPE` defined as local or development, and nothing else (WP-CLI's own `--exec` can define it: a shell user's deliberate act, accepted). A file is fetched over https from `dl.airtable.com` or a host that ends with `.airtableusercontent.com`; a redirect is followed by hand, at most three, each next address held to the same rule; a failed entry keeps `tried`, a plain hash of the link, never the link. The archive drops every column derived from a held one: a lookup or a rollup that names no source, or whose source is held; a formula, or a text Airtable's AI writes (`aiText`), that reads a held column of its own table or names no list of the columns it reads (a list that is there and empty is kept); a rollup whose formula reads a held column of the linked table; and held spreads through all of these until a pass adds nothing. Accepted: a waiting file's link stays in the files' option until the file is fetched, since the fetch needs it (on a copy no fetch is made; the link runs out within hours).
174. **The wave as built: the stores, the Student Duplicate Finder, the report and the card (items 165, 166, 168).** A put-back deletes a key of several rows and adds its rows again; a post already doubled heals at its next write that changes it. A mentor record's fields are written first, then its key, then its stamp; a half-written post (its title is the key, no key stored) is answered by no reader, and the next fill takes it up as a new record is written: its leftover field rows deleted, a state required. The scan leaves out the three record types and the audit rows that carry the record's listing keys; the read that tells those rows is made whenever an audit row is among the hits (a school's, a lead's or a tutor's too), and a failed read refuses the scan and the delete alike. The report's four notes name the group whose next complete fill compares, since a fill of the other group does not; the report's command counts `link_other_address` and `duplicated_recorded` by name; the card prints the first fifty rows of each table and one sentence of how many more the command lists.
175. **The scoped looks of 27 November.** Three reviewers, by part (the fill and the syncs; the stores, the Duplicate Finder, the report and the card; the import, the archive and the files), each on its own extract of `4245b784`: each approved the wave, with no Critical and no Important finding. Of sixteen Minor points twelve were closed in one round (`e0a74a93`, `9ae07828`, `54d900d6`, `1b72bcb8`, and `c9b83a95` for the `aiText` column), and four accepted: a waiting file's link (item 173); an entry that failed, and a post that was doubled, under the code before the wave, which no site ran with the setting on; the lost slice's token (item 172).
176. **For the rehearsal of 9 December (adds to items 126, 137 and 148).** A tick killed inside a record slice: how long until the run moves, and what a recurring start does inside that window. The plan step's time against the 120 and the 600 seconds. A chain of redirects against a tick's deadline (each has the full timeout). The archive's dropped columns, listed by name against the real schema and read by the controller: the suite's column options were worked out from the fixtures' column names, not read from Airtable. The copy's stand-in client must serve each column's options (a link's table, a lookup's link and source, a formula's list), or every lookup and formula is dropped from the archive there.
177. **For a later release, apart from release 1.** `WPCPM_Institutions_Move::save()`, already live, gets the exclusive create its twin has: it writes over a file, through a hard link too, and does not read chmod's answer. The switch plan of 30 November gives the institutions' import no file, so the day does not meet it.
178. **The re-looks of the fix round (27 November).** Two of the three reviewers looked again at what closed their own findings, on `c9b83a95`: both approved. Closed after them (`74a0f0e2`, `59db04cf`): the spread of held columns runs over every table of the base, seeded from the archive's own tables, so held text looked up through a table the archive does not read is dropped too; a button is held, since the schema does not name what its link reads; a file stored before a fill is pinned on its enrollment through the staged page, which the record's hash did not show. Accepted as built: an extend never shortens a lock (`WPCPM_Lock::extend()` writes the later of now plus the time and the token plus one), so the plan step's take for `CLOSE_TTL` holds the fill's lock about ten minutes through the apply; a live fill lets go as it ends, and a tick that dies after its plan step leaves the lock held for that time: the other group's fill waits its one wait of two minutes at most (item 154, kept), finds the lock held and is skipped, its group filled at its next run, and the command refuses meanwhile; nothing is written wrong. Also accepted: the removal of a half-written saved file could remove a file swapped in between the create and the removal, which needs write access to the operator's own folder; PHP prints a warning when the exclusive create meets a name that appeared after the check. For the rehearsal of 9 December (adds to item 176): a tick killed right after its plan step, and what the other group's fill and the command do in the ten minutes that follow; the addresses of the real rows that hold an invisible character anywhere but at their ends (such a character is trimmed at the ends only, and a row that keeps one inside never finds its account), counted before anything is ruled.
179. **Two rows, two schools (27 November).** A Students row and its Students Reports row can each name a school, and the two can differ. The enrollment is placed as design 3.2 says, with the Students row's school first, and until now nothing said the rows disagreed: the record would have carried one of two schools into the move with no word to an Administrator. The fill gains a blocking case, `institution_disagree`: when the pair's two rows both name a school and the report row's is not the one the enrollment takes, the pair is listed once, about its address and its two rows, with the note `The Students row and the Students Reports row name different schools. The record follows the Students row; make the two rows agree in Airtable.` A row that names no school is no disagreement. The report's command counts the case by its name, and the card names it `The two tables disagree on the school` with `Make the two rows agree in Airtable.` Release 2's guard meets it among the blocking rows.

**Hand-overs recorded so far, for stream A's follow-up commits.** M1: the require of `includes/modules/class-wpcpm-people-keys.php` after `class-wpcpm-sync-guard.php`, in the loader and in `uninstall.php` (there with `plugin_dir_path( __FILE__ )`). M3: the require of `class-wpcpm-mentor-records.php` after it, `WPCPM_Mentor_Records::init();` in `wpcpm_bootstrap()`, `WPCPM_Mentor_Records::delete_all();` in `uninstall.php`, and `WPCPM_Mentor_Records::POST_TYPE` in `WPCPM_Privacy_Guard::private_post_types()` with its pin. Also at M3, for the notes: the require of `class-wpcpm-person-notes.php` after the mentor records', `WPCPM_Person_Notes::init();`, `WPCPM_Person_Notes::delete_all();` and `WPCPM_Person_Notes::POST_TYPE` in the privacy guard (its pin: nine types); the notes class's `call_user_func()` to `WPCPM_Enrollments` becomes a direct call, and its suite's whole-class stand-in of `WPCPM_Enrollments` goes. For the screenshots (A18): the require of `class-wpcpm-people-files.php` after the notes' in the loader and in `uninstall.php`, and `WPCPM_People_Files::delete_all();` in `uninstall.php` right before the option sweep; no `init()`. For the import (A21): the require of `class-wpcpm-people-move.php` after `class-wpcpm-institutions-move.php` and `class-wpcpm-people-fill.php`, in both files; no `init()`, no `delete_all()`. For the views (A11, A12a): the require of `class-wpcpm-people-views.php` after the files class's, in both files; no `init()`, no `delete_all()`; its `call_user_func()` to `WPCPM_People::on_site()` becomes a direct call once both streams hold that class. For the import's command (A22, A23), at M4: in `includes/class-wpcpm-cli.php`, `people_import` calls `WPCPM_People_Move::command( $args, $assoc_args, isset( $assoc_args['from'] ) ? null : $this->seed_client() );`, its docblock naming `--archive=<file>` and `-` and no `--part`, with its check in `bin/test-cli.php`. For the card and the report (A20, A19), at M6: the requires of `class-wpcpm-people-move-card.php` and `class-wpcpm-people-parity.php` in the loader and in `uninstall.php` (no `init()`, no `delete_all()`), and `public function people_parity( $args, $assoc_args ) { WPCPM_People_Parity::command( $args, $assoc_args ); }` with `[--counts]` in its docblock.
