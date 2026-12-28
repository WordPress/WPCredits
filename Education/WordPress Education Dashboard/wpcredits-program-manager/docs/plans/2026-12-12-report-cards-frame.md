# The Mentor Report Card and the Student Report Card in the frame: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. Workers build in a stripped copy with no `docs/plans`, `docs/specs` or `.superpowers`: the controller pastes "Global Constraints", "Words" and the task's whole text into each brief.

**Goal:** Move the Mentor Report Card and the Student Report Card into the dashboards' frame (a side menu, a view per item with its own address, the head, an Overview that opens on what waits, the Administrator's viewing and choice states, the guide and the updates in the frame), the way the Institution Dashboard moved in November, then draw every card on the shared parts; every other surface prints and looks exactly as before.

**Architecture:** Each card keeps its own router on its own class, the Institution Dashboard's pattern: `WPCPM_Mentors_Dashboard` and `WPCPM_Students_Dashboard` gain view constants, `asked_view()`, `view()`, `view_url()`, `view_of()`, `view_card_url()`, `views_for()`, `waiting_items()`, `menu_args()` and a `render()` that opens `WPCPM_Dashboard_Frame` and draws one view. A new class, `WPCPM_Report_Card_Frame`, holds what both cards draw alike (the page name, the head, the figures, the two Overview groups, the badge words, the language picker's markup), so the two card files are two lanes three workers can build side by side. Stage A does all of it with the surface `report-cards` still off: today's markup prints inside each view, the new blocks are drawn with the parts' helpers. Stage B gives each view a parts' branch behind `WPCPM_UI::on()`, then one task adds `report-cards` to `WPCPM_UI::LIVE` and deletes what only the old pages used. The theme names the six pages (two cards, two guides, two kinds of update) in its own tasks.

**Tech Stack:** WordPress plugin PHP, PHP 7.4 to 8.4 (stand-alone suites run as `php bin/test-*.php` from the plugin root, with stand-ins for WordPress); node harnesses in `bin/js/` run by a PHP suite (skipped with a `skip` line when `node` is absent); the layout harness `bin/ui/layout/` (node, `playwright-core` with Chrome, no site); the guide's builder (`php bin/build-docs.php`, run twice); the picture rig `bin/ui/` (the controller's, against the local Docker copy only).

**Spec:** `docs/specs/2026-12-12-report-cards-frame-design.md` (commit `bfba280f`). "Design 2.6" is its section 2, rule 6; "answer 5" is section 3, answer 5. The models: `docs/plans/2026-11-15-institution-dashboard-frame.md` and `includes/modules/class-wpcpm-institutions-dashboard.php` (read it for every pattern named "the Institution's").

**Branch and worktrees:** plugin `feature/report-cards-frame` in `.worktrees/report-cards` at `bfba280f` (on `1392fbc8`, `feature/people-r2`); theme `feature/report-cards-frame` in `~/GitHub/wpcredits-theme/.worktrees/report-cards` at `b5ca9d0` (1.32.31). Line numbers below were read at those commits; later tasks find functions by name.

**Release:** nothing reaches the live site from this branch without the owner's yes (design 1). The version is the next free version at release time (Task 32). The plan ends at "ready for the owner's pictures".

**The demo:** the owner presents both cards in the frame on the local Docker copy on Tuesday 15 December 2026, 14:30 UTC. The **Demo set** (Tasks 1 to 13, marked "Demo set" in their titles) is what a demo-ready frame on both cards needs; it is built, reviewed and fixed by three workers in parallel by **Monday 14 December 18:00 UTC** and checked on the Docker copy by the controller that night. Every task marked "After the demo" waits until Wednesday 16 December. Stage B is after the demo.

## Demo set

Tasks 1 to 13, in four plugin rounds of three parallel tasks that share no file, plus the theme task in any round:

| Round (target, UTC) | Lane 1: Mentor Report Card | Lane 2: Student Report Card | Lane 3: shared |
|---|---|---|---|
| Group A (Sun 13 Dec, morning) | Task 1: views and addresses | Task 2: views and addresses | Task 3: the shared frame drawing |
| Group B (Sun 13 Dec, afternoon) | Task 5: what waits, the triage rule on the server | Task 6: what waits | Task 4: the calendar in pieces |
| Group C (Sun 13 Dec, evening) | Task 7: `render()` in the frame | Task 8: `render()` in the frame | Task 9: ways back, the mentor side |
| Group D (Mon 14 Dec, morning) | Task 10: the Overview | Task 11: the Overview | Task 12: ways back, the student side |
| Group T (any round, theme repository) | Task 13: the theme names the pages | | |

Monday 14 December, afternoon: fix rounds from the reviews, then the controller's Docker check (the "Demo check" brief at the end) by 18:00 UTC. After the demo (from Wednesday 16 December): Group E, Tasks 14, 15 and 17 in parallel; Group F, Task 16 (it shares both card files with Task 14); then Gate A; then Stage B.

## The controller's rulings (binding; where they differ from the design, these win)

1. The Student Report Card gets the same "Choose a student" state for an Administrator with no student chosen, on answer 5's reason (the dashboards look alike). The owner may overrule it.

## The planner's rulings (where the design leaves a choice, or cannot be built as written)

- **P1. One shared class, two router lanes.** Each card's routing, policy and rows live on its own class (`WPCPM_Mentors_Dashboard`, `WPCPM_Students_Dashboard`). What both draw alike lives in a new final class `WPCPM_Report_Card_Frame` (`includes/class-wpcpm-report-card-frame.php`, required from `wpcredits-program-manager.php` beside the frame's line `:86`). Reason: three workers build in parallel without sharing a file.
- **P2. A new link helper, the old one kept.** Both card classes get `view_card_url( string $card, int $who = 0, string $item = '', array $args = array() ): string`; `WPCPM_Students_Dashboard::card_url( $student_id )` keeps its signature and its answer (the Overview). Reason: `card_url()` has callers across the plugin whose links must keep landing.
- **P3. The view keys.** Mentor: `overview`, `students`, `calls`, `availability`, `events`, `tools`. Student: `overview`, `program`, `report`, `mentor`, `ai-mentor` (menu item "AI Mentor", listed while `WPCPM_Tutor::shows_card()` is true), `events`, `tools`. Reason: the design's table, and the AI Mentor card prints for a reader only now and then, so it is a view of its own, listed only while it prints.
- **P4. The "needs a call" rule moves to the server, one source.** `WPCPM_Mentors_Dashboard::triage_group()` answers `call`, `ending` or `ok` from the same four facts the script reads; `triage_data()` hands each student's `group` and `lastNoteDays` to the script, and `triage.js` files a student under the server's group, keeping its own rule only as a fallback for a payload without one. Reason: design 6's risk, and the Overview needs the rule without a browser.
- **P5. A view the reader may not open draws the Overview.** `view()` answers a view outside `views_for()` with the Overview, after an old address is inferred. Reason: the Institution's ruling, and no card is ever drawn for a reader who may not see it.
- **P6. Old addresses.** With no `wpcpm_view`: on the Mentor Report Card `wpcpm_student` gives `students`, `wpcpm_month` or `wpcpm_day` gives `calls`; on the Student Report Card `wpcpm_month` or `wpcpm_day` gives `mentor`. Reason: every mail and table link that exists today lands on the view that holds its card (design 2.2).
- **P7. The module wrappers stay, the mover goes.** The Student Report Card keeps each card's `<section id="wpcpm-module-<key>">` wrapper (anchors in mails and guides point at them); in Stage A the Move up and Move down markup and the `wpcpm-modules` script stop printing; `handle_move()`, `ACTION_MOVE`, `META_MODULES`, `modules()`, `module_order()`, `moved()`, `moved_among()` and `WPCPM_Module_Order` stay until Task 27 deletes them (uninstall keeps deleting the meta). Reason: answer 12, and a stale form posting after the release still lands.
- **P8. Resources move into the menu.** `WPCPM_Handbook_Assistant::render_resources()` is not drawn in the frame. Program updates is a menu item; Help holds the card's guide, the Slack link with the guide's existing chat label ("Ask in the mentors Slack channel", "Ask in the WordPress Credits Slack channel"), on the Student Report Card "Start here" (`WPCPM_Start_Pages::start_url()`, while it is not empty), and the Ask box (`audience` `mentor` or `student`). Reason: design 2.5, and each label already exists.
- **P9. The language picker goes to the account menu by a new frame argument.** `WPCPM_Dashboard_Frame::open()` takes `account` (escaped markup, default ''), printed inside `.wpcpm-frame__account-menu` before Log out; with '' the frame prints byte for byte as today. When the theme does not own the page (no bar), the card prints the picker at the top of its root as today. The picker already refuses Administrators. Reason: answer 11 with no change to any other frame page.
- **P10. "Your first weeks" is one row and the checklist card.** One Waiting row ("Your first weeks", the checklist's own summary sentence, "See the list" to `#wpcpm-checklist`), counted by the open items the student can tick; the checklist card prints on the Overview under Waiting for you. The report and the first call are said by their own rows. Reason: a row per item beside the card that lists them would say each item twice (see "What cannot be built as written").
- **P11. The mentor's quiet student is a row with today's button.** Title the student's name; why the sentence `mentee_line()` prints today, extracted as `WPCPM_Student_Flags::quiet_line( int $days ): string`; action today's `talked_form()` while the reader may say it. After a press, the said line (`said()`) prints at the top of Waiting for you. Reason: the button is the thing to finish, and its handler already goes back by referer.
- **P12. The calendar is cut into the views' pieces, the old whole kept.** `WPCPM_Call_Calendar` gains `render_mentor_calls( WP_User $mentor )` (the diary, the group sessions panel and their planner) and `render_mentor_availability( WP_User $mentor )` (the editor); `render_student()` gains a fourth parameter `bool $events = true`; `render_mentor()` prints byte for byte as today until Task 27. Reason: answer 1 (Availability is its own view) and design 2.11 (`bin/test-handlers.php` draws the old whole).
- **P13. Who a row waits for.** A row is "Waits" only for a reader who can finish it: on the reader's own card, or a quiet student for whoever may press "We've already talked". On somebody else's card every other row is neutral, tagged "With the mentor" or "With the student", and counts in no badge. Reason: design 2.4, "Waiting for you" holds only what the reader can finish.
- **P14. The Mentor Report Card's head.** The mentor's avatar (80) and name (`WPCPM_UI::breakable()`); facts: for the mentor the existing count sentence, for anybody else a new third-person one, then "Last updated %s ago."; the one primary action "Add a note" to My students (to the one student's card when there is exactly one current student), while the mentor has current students; the figures are the three triage counts with their existing words, a zero left out. Reason: answers 4 and the design's "never says you".
- **P15. The Student Report Card's head.** The student's name, "Last updated %s ago.", the frozen line (`WPCPM_People_Freeze::card_line()`) when it is not empty, and "Open your course" (the existing string, `target="_blank"`) while the course address is set. An Administrator gets today's switcher and "Open the enrollment card" link above the head. Reason: answer 9; nothing on the head is new but its place.
- **P16. The choice states.** "Choose a mentor" and "Choose a student", each with a one-line lede and today's switcher (`blank`, `keep` carrying the view). Shown to an Administrator whose address names nobody, who is not a mentor (a student) themselves, with more than one to choose from; with one, that one opens as today. Reason: answer 5, ruling 1, the Institution's `choosing()`.
- **P17. Events and Tools only on the reader's own card.** Mentor: Tools while `WPCPM_Sponsor_Tools::offers_for( AUDIENCE_MENTORS, $viewer )` is not empty, Events while `WPCPM_Sponsor_Event_List::shows( $viewer )`. Student: Tools while `WPCPM_Sponsor_Tools::enabled( AUDIENCE_STUDENTS )`, Events while `shows( $viewer )`. Reason: design 4, "An Administrator viewing: no Events and no Tools"; the Administrator's tools count line on the Student Report Card goes with it (listed under "What cannot be built as written").
- **P18. Print rules for these two frames only.** `assets/css/dashboard-frame.css` gains an `@media print` block scoped to `.wpcpm-frame--mentor` and `.wpcpm-frame--student` that hides the bar and the menu and gives the main area the page's width; the My students view prints the whole list (answer 13). Reason: design 2.11, the other frames print as before.
- **P19. The roots name the card and the view.** In the frame the roots are `<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--<view><root_class>">` and `<div class="wpcpm-dashboard wpcpm-student wpcpm-student--<view><root_class>">` (`overview` for the Overview). The triage script and its data are enqueued on the My students view only. Reason: the layout harness keys a surface by the root's second class, and the script would build its band and search box on an Overview with no list.
- **P20. New blocks are drawn with the parts from Stage A** (the head, the figures, the rows, the choice state), as on the Institution Dashboard. Reason: they have no "before" to keep.
- **P21. A view's lede says no "you".** One neutral sentence serves the mentor (student) and an Administrator viewing. Reason: the design's "never says you" without two strings per view.

## What cannot be built as written

1. Design 4, Student, "each checklist item still to do" as rows: the checklist card is on the same Overview, so a row per item would say each twice; one row and the card (P10).
2. Design 4, Mentor and Student, "no Tools from our sponsors" for an Administrator: today's Student Report Card prints an Administrator a count line of the student's tools (`render_count_line()`); it goes with the view (P17). The owner may want it kept on My program; it is one call.
3. Design 4, Student, "the quiet notice" as a row: the notice is a box with its own sentence, button and form; it prints as today's markup under the Waiting heading, counted once, not as a row (Task 6).
4. The mentor's diary says "the hours you set beside this" and "set your availability beside this": on the Calls view the editor is no longer beside it. Two new sentences replace them there (Words, Task 4); the old ones stay in `render_mentor()` until Task 27.
5. Design 4, Student, Tools "The offers" has no "while one is listed", unlike the Mentor Report Card's: the view is listed while the students' tools are enabled, as the module is today (P17).

## Global Constraints

- **The rule above all (design 2.11): every other surface prints and looks exactly as before.** The Administrator, Sponsor and Institution Dashboards, wp-admin, emails (but the card links this plan names), and the guides of the other dashboards. Proved by these suites passing with no edit: `bin/test-sponsors-dashboard.php`, `bin/test-administrators-dashboard.php`, `bin/test-institutions-dashboard.php`, every `bin/test-institution-*.php`, `bin/test-dashboard-card.php`, `bin/test-ui.php`, `bin/test-administrator-guide.php`, `bin/test-administrator-updates.php`, `bin/test-dashboard-switcher.php`, `bin/test-parts-js.php`, `bin/test-handbook.php`; and by the controller's pictures (every scene not on the two cards, their guides or their updates compares `same`).
- **Behavior does not change (design 2.12):** same forms, field `name`s, values, nonce actions, `action`s, handlers, messages, permissions and data. Words change only where "Words" lists them. Every anchor and id a mail, redirect, link, guide or script points at stays (`wpcpm-student-<record>`, `wpcpm-calls`, `wpcpm-availability`, `wpcpm-sevents`, `wpcpm-tools`, `wpcpm-checklist`, `wpcpm-report-form`, `wpcpm-feedback-<key>`, `wpcpm-module-<key>`).
- **Design 2, kept verbatim where it applies:** "Full width with a side menu, on the right in a right-to-left language." "A view per menu item, each with its own address (`?wpcpm_view=`); the page with no argument is the Overview, so every link that exists today still lands; every link to a card goes to the view that holds it; old anchors keep working." "One name per page: the head's H1 only, no back links; the menu is the way back." "What waits is a status tag in words on a plain card, never a colored edge. One box per card row. "Waiting for you" holds only what the reader can finish; the rest is "Good to know"." "The Ask box goes down the side menu, under Help. Each card's own guide (Mentor guide, Student guide) moves into its frame. Program updates open in the frame." "Under 800px of main area every part takes its phone form. Nothing is wider than its card at any width. Dates whole. A long unbroken word in a name breaks (`WPCPM_UI::breakable()`)." "Dashboards look alike: the same parts, rhythm and words as the Institution Dashboard. Rhythm 14 / 16 / 24px, nothing under 12px, corners 2px, flat." "Secondary controls stay subtle: one small control, no Save button." "One field to type and pick. "Administrators", full product names ("Mentor Report Card", "Student Report Card"), the Education Directory, no em or en dashes." "No wp-admin screen, no setting, no restyle of wp-admin. Nothing links to Airtable." "Every card on a view is drawn open; the disclosures inside a card keep their own state."
- **Words:** every new string through `__()`, `esc_html__()`, `_n()` in the `wpcredits-program-manager` text domain, with a `/* translators: */` comment where it holds a placeholder; sentence case; no "Please"; "Administrators", never "program manager"; full product names; plain hyphens only, never an em or en dash, in strings, comments, docs, tests and commit messages (check: `grep -cP '[\x{2013}\x{2014}]' <file>` prints 0 for each file you touched). US English. Only the strings in "Words" are new; an existing sentence keeps its words.
- **No real names:** invented people and places only, every one holding "Example", at `example.org` or `example.test`. No personal path or account in a committed file.
- **Nothing wider than its card, measured before you report.** A task that prints markup keeps its suite's drawings with the layout harness: `if ( function_exists( 'wpcpm_layout_keep' ) ) { wpcpm_layout_keep( '<case name>', $html, '<surface>' ); }` (surface `mentor` or `student`, from Task 3), runs `WPCPM_LAYOUT_OUT=/tmp/cases.json php -d auto_prepend_file=bin/ui/layout/dump.php bin/<suite>.php` then `node bin/ui/layout/run.mjs --in /tmp/cases.json` (widths 358, 569, 736, 799, 800, 880, 936, 960), with the long fixture: the mentor `Examplementorwithaveryveryverylongnamexy`, the student `Examplestudentwithaveryveryverylongnamex` (40 characters each), the address `averyveryveryverylongmailboxname1234@example.org`, 13 current and 6 past students, 4 calls in the next 7 days, 3 feedback forms. The report quotes the last line. In Stage A only the new blocks (head, figures, rows, choice state) must print `0 faults`; a fault inside today's markup in a view is listed, not fixed (Stage B fixes it).
- **Standards:** `PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH" phpcs -d memory_limit=2G <the PHP files you touched>` (0 errors, no warning you added); before you report, the whole check once (`... phpcs -d memory_limit=2G`), whose last line reads 0 errors and at most `<PHPCS_WARNINGS>` warnings, the count the controller records at `bfba280f` before Task 1 and writes into the brief. Do not trust `bin/check-standards.sh`. WordPress coding standards throughout.
- **Static analysis** when you touched PHP under `includes/`: `PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH" phpstan analyse -c "$HOME/Projects/wpcredits-release/kit/phpstan.neon" --error-format=json --no-progress --memory-limit=2G includes blocks wpcredits-program-manager.php uninstall.php > /tmp/phpstan.json; python3 -c "import json;print(json.load(open('/tmp/phpstan.json'))['totals'])"` reports `file_errors` of at most `<PHPSTAN_ERRORS>` (recorded at `bfba280f`). Never pass a string callback to `array_filter`, `array_map` and the like: use a closure.
- **PHP 7.4:** no union types, no `mixed` or `static` return types, no `match`, no named arguments, no nullsafe `?->`, no `str_contains()`, `str_starts_with()` or `str_ends_with()`, no constructor promotion. Nullable types (`?int`) and arrow functions are fine.
- **The battery,** before every commit: `n=0; f=0; for t in bin/test-*.php; do php "$t" > /tmp/suite.out 2>&1 || { f=$((f+1)); echo "FAIL $t"; tail -15 /tmp/suite.out; }; n=$((n+1)); done; echo "suites=$n failed=$f"` ends with `failed=0`. The baseline at `bfba280f` is `suites=262 failed=0`; each new suite raises `n` by one in your copy, and the report says the count.
- **The `.pot`:** after any change to a translatable string, regenerate it with the command `bin/test-translators-pot.php` names at its top and run that suite, but **do not stage `languages/`**: parallel tasks would conflict on it. The controller regenerates and commits the `.pot` once after each round's cherry-picks (`Translations: the .pot after Group <X>`).
- **Tests first:** every behavior and printed part gets a check that fails before the code is written, in the suite the task names, in the repository's style (a plain PHP script, `ck( $label, $actual, $expected )` printing `ok   ` or `FAIL `, last line `all passed (N checks)` or `N of M checks failed`, exit 1 on failure). A new suite copies its stand-ins from `bin/test-mentors-dashboard.php`, `bin/test-student-modules.php`, `bin/test-institution-views.php` and `bin/test-institution-overview.php`. An existing assertion is changed only where the markup it pins changes by design; the report lists each, with its old and new expectation.
- **Git:** commit by explicit path list (`git add <path> ...` then `git commit -m "..." -- <path> ...`); never `git add -f`, `-A` or `.`; never `git stash` in any form; no push; one commit per task with the message the task gives, ending with your own session's `Co-Authored-By:` line. You build in your own copy at the commit the controller names; the controller cherry-picks each round in lane order (1, 2, 3).
- **No version bump** (plugin header, `WPCPM_VERSION`, `readme.txt`, theme `style.css` and `readme.txt`) until Task 32.
- Implementers never use Docker, ssh, the live site, Airtable or Slack, never run the picture rig, never dispatch subagents. The layout harness needs no site and is every worker's to run.
- If the task's text and the code disagree, stop and report NEEDS_CONTEXT with what you found; do not guess.
- **Report:** status (DONE, DONE_WITH_CONCERNS, NEEDS_CONTEXT or BLOCKED), commit, each check written with its red and its green, the last lines of the battery, the standards, the static analysis and the layout harness, every existing assertion changed, anything decided that the task did not decide, anything nearby that looks wrong.

## Words

Every new string, exact copy, by the task that adds it. Everything else on the two cards keeps its words; the existing strings the menu and rows reuse are named in their tasks.

| Task | New string | Where |
|---|---|---|
| 1 | `My students` | Mentor menu item and view title |
| 1 | `Availability` | Mentor menu item and view title |
| 2 | `My program` | Student menu item and view title |
| 4 | `Nothing booked yet. Students pick from the hours you set under Availability.` | Calls view diary, availability published (replaces the "beside this" sentence there) |
| 4 | `Nothing booked yet. Set your availability and your students can start picking times.` | Calls view diary, availability not published (replaces the "beside this" sentence there) |
| 5 | `/* translators: %s: how long ago, e.g. "40 days". */ Last note %s ago.` | Mentor row why, needs a call with notes |
| 5 | `See the calls` | Mentor and Student rows' action to the calls |
| 5 | `/* translators: %s: a date. */ Ends on %s.` | Mentor row why, ending soon |
| 5 | `Open the card` | Mentor row action to a student's card |
| 5 | `Set your availability` | Mentor row action, availability not published |
| 5 | `Your availability is not published` | Mentor row title |
| 5 | `With the mentor` | Tag, a row on a mentor's card read by somebody else |
| 6 | `See the list` | Student row action, Your first weeks |
| 6 | `Unlocked and not sent yet.` | Student row why, a feedback form |
| 6 | `Open the form` | Student row action, a feedback form |
| 6 | `Start your report form` | Student row title |
| 6 | `Nothing is saved in it yet.` | Student row why, report form |
| 6 | `Open the report form` | Student row action |
| 6 | `Book your first call` | Student row title |
| 6 | `Your mentor has open times on the calendar.` | Student row why |
| 6 | `Next call` | Student Good to know title |
| 6 | `No hours logged yet` | Student Good to know title |
| 6 | `Log your hours` | Student Good to know action |
| 6 | `With the student` | Tag, a row on a student's card read by somebody else |
| 7 | `Current and past students, with the notes on each.` | Lede, My students |
| 7 | `Upcoming calls and group sessions, and the planner for new sessions.` | Lede, Calls |
| 7 | `The hours students can pick for a call.` | Lede, Availability |
| 7 | `Events the program's sponsors host for mentors.` | Lede, mentor Events |
| 7 | `Offers from the program's sponsors for mentors.` | Lede, mentor Tools from our sponsors |
| 7 | `Choose a mentor` | Choice state title and the switcher's blank option |
| 7 | `Pick the mentor whose page you want to see. Only Administrators see this.` | Choice state lede |
| 8 | `The profile, and the course or the hours on record.` | Lede, My program |
| 8 | `The report form and the feedback forms.` | Lede, Report form |
| 8 | `The mentor, then the calendar to book a call.` | Lede, My mentor |
| 8 | `Events the program's sponsors host for students.` | Lede, student Events |
| 8 | `Offers from the program's sponsors for students.` | Lede, student Tools from our sponsors |
| 8 | `Choose a student` | Choice state title and the switcher's blank option |
| 8 | `Pick the student whose page you want to see. Only Administrators see this.` | Choice state lede |
| 10 | `/* translators: %s: number of students. */ %s student currently assigned.` / `%s students currently assigned.` (`_n`) | Mentor head fact for a reader who is not the mentor |
| 10 | `Students by what they need` | `aria-label` of the mentor's figures |
| 16 | `/* translators: %s: an event's title. */ New event: %s` | After the demo, news row title |
| 16 | `/* translators: %s: a tool's name. */ New offer: %s` | After the demo, news row title |
| 16 | `See the events` | After the demo, news row action |
| 16 | `See the offers` | After the demo, news row action |

Changed words: none in an existing string. The two "beside this" sentences stop printing on the Calls view only (Task 4) and leave the code in Task 27. The AI Mentor view has no lede (its card titles itself).

## Review Focus

Five inputs most likely to bite a real reader that no task's own happy path tests. Each has its test in the owning task; that task's reviewer checks the test exists and fails on the old code.

1. **The theme does not own the page, or an Administrator reads it.** A copy whose theme does not name `mentor` or `student` in `wpcpm-dashboard-frame` draws no bar, so the account menu is not there: the language picker must print at the top of the root as today, and never twice. When the theme owns the page it prints in the account menu only. An Administrator gets no picker anywhere. Tests: Task 3 (the `account` argument, '' prints today's frame byte for byte), Task 7 and Task 8 (owned, not owned, Administrator: count of `wpcpm-language` in the output is 1, 1, 0).
2. **Paging the calendar drops the view.** Next month, a day, or the previous month on Calls or My mentor must keep `wpcpm_view` (and `wpcpm_mentor` or `wpcpm_student_view` for an Administrator); without it the link lands on the Overview, where no calendar is. Test: Task 4 (`bin/test-calendar-pieces.php`, the month and day links with `$_GET` holding each view and each kept argument).
3. **An old mail link lands on the wrong view.** The mentor digest, the questions mail and the notes redirect all send `?wpcpm_student=<record>#wpcpm-student-<record>`; a calendar link sends `?wpcpm_month=2026-12`; a plain page link sends nothing. Each must open My students with that card focused, Calls, and the Overview. Tests: Task 1 (`asked_view()` for every row), Task 9 (each link built through `view_card_url()`).
4. **An Administrator's save on somebody else's card comes back to their own, or a student's own save gains a stranger's argument.** After an Administrator viewing student X presses any form on any view, the redirect names `wpcpm_view=<the view whose card takes the message>` and `wpcpm_student_view=X`; after the student presses it, the redirect names the view and no `wpcpm_student_view`. The same for `wpcpm_mentor` on the Mentor Report Card. Tests: Task 9 and Task 12 (one row per handler, as the owner of the card and as an Administrator).
5. **The server and the script file a student differently at a boundary.** 30 and 31 days since the last note; a note written at 23:30 UTC yesterday (rounds to 1 day, not 0); notes that exist but whose dates the viewer cannot read; no notes and ending in 10 days (call, not ending); ended but not past (negative days left: ending); 60 and 61 days left. The Overview's "needs a call" rows and the My students band must agree. Test: Task 5 (the PHP table, and the same table through `bin/js/triage-group.js` with and without the server's group).

---

## Pre-flight: tasks that share a file or an interface

| Tasks | Shared | What one produces, what the other consumes | Ruling |
|---|---|---|---|
| 1, 5, 7, 10, 14, 16, 18, 26, 27 | `includes/modules/class-wpcpm-mentors-dashboard.php` | each adds to the class in order: 1 the router and `views_for()`, 5 `triage_group()` and `waiting_items()`, 7 `render()` in the frame, 10 the Overview, 14 the anchor map, 16 news rows, 18 My students on the parts, 26 the compact Viewing as, 27 deletions | lane 1, in order; each task finds methods by name |
| 2, 6, 8, 11, 14, 16, 21, 22, 24, 26, 27 | `includes/modules/class-wpcpm-students-dashboard.php` | as above for the Student Report Card | lane 2, in order |
| 14, 16 | both card classes | 14 adds `anchor_views()` to both, 16 adds news rows to both | after the demo, 14 then 16 |
| 3; 7, 8, 10, 11 | `WPCPM_Report_Card_Frame` | 3 produces every method; 7 and 8 consume `page_name()`, `head()`, `language()`, `badge()`, `choice()`; 10 and 11 consume `figures()` and `groups()` | signatures fixed in Task 3 |
| 1; 5, 7, 9, 10 | `WPCPM_Mentors_Dashboard::VIEW_*`, `VIEW_CARDS`, `view_of()`, `view_card_url()`, `managed_mentor()`, `views_for()` | 1 produces; 5 (rows by card), 7 (menu, gate), 9 (ways back), 10 (head action) consume | signatures fixed in Task 1 |
| 2; 6, 8, 9, 11, 12 | `WPCPM_Students_Dashboard::VIEW_*`, `VIEW_CARDS`, `view_of()`, `view_card_url()`, `managed_student()`, `views_for()` | 2 produces; 6, 8, 11 consume; 9 (the calls bounce and event list on the student page) and 12 consume | signatures fixed in Task 2 |
| 4; 7, 8 | `WPCPM_Call_Calendar::render_mentor_calls()`, `render_mentor_availability()`, `render_student( ..., $events )` | 4 produces; 7 draws the first two in Calls and Availability; 8 draws `render_student( ..., false )` in My mentor | signatures fixed in Task 4 |
| 5, 12 | `includes/modules/class-wpcpm-student-flags.php` | 5 extracts `quiet_line()` from `mentee_line()`; 12 changes `booking_link()` and the digest link | rounds B and D, serial |
| 6, 12 | `includes/modules/class-wpcpm-student-feedback.php`, `includes/modules/class-wpcpm-student-report-form.php` | 6 adds `waiting_forms()` and `hours_unlogged()`; 12 changes `bounce()` and `shown_line()` | rounds B and D, serial |
| 7, 8 | `bin/test-sponsor-tools.php` (source checks `:781-797` read both card files) | 7 changes the lines that read the mentors file (about `:794-797`), 8 those that read the students file (about `:781-792`) | CONFLICT found, same round. Ruling: each worker edits only its own lines; the controller cherry-picks 7 first and resolves a textual conflict by keeping both edits |
| 4, 9 | `bin/test-handlers.php` | 4 adds nothing there (`render_mentor()` unchanged); 9 moves the calls bounce assertions | rounds B and C, serial |
| 8, 27 | `bin/test-student-modules.php` | 8 changes the checks of the mover's markup in the page to its absence in the frame; 27 deletes the order's checks with the code | in order |
| 3; 5, 6, 7, 8, 10, 11 | `bin/ui/layout/page.mjs`, `bin/ui/layout/dump.php` | 3 adds the `mentor` and `student` surfaces and the suite map; the others keep cases on them | Task 3 first (Group A) |
| 13, 28 | the theme's `functions.php`, `inc/dashboard.php`, `templates/`, `assets/css/dashboard.css`, `bin/test-guide-frame.php` | 13 adds names, predicate, templates; 28 deletes dead rules after 27 | separate commits in the theme repository |
| 7, 8; 15 | `menu_args( 'guide' \| 'updates' )` on both card classes; `WPCPM_Administrator_Guide_View`, `WPCPM_Administrator_Updates_View` | 7 and 8 produce; 15 makes the guide and update views call them for `mentor` and `student` | after the demo |
| 1 to 12 (parallel) | `languages/*.pot` | every task that adds a string regenerates it | CONFLICT avoided: workers never stage `languages/`; the controller commits the `.pot` after each round |
| 13 | the theme only | no plugin file | any round; its suite stubs `frame_for()` and the predicates |
| each task with itself | tests against code | nothing found on a read of the Files lists against `bfba280f`; the review loop is the net | - |

---

## Stage A: the frame, the views, the routing and every way back (`report-cards` off)

Stage A ends with `report-cards` still off and both cards fully usable on the Docker copy: every view in the frame with today's markup inside it, the new blocks on the parts, every save landing on its view. Tasks 1 to 13 are the Demo set; 14 to 17 follow after the demo.

### Task 1 (Demo set, Group A, lane 1): The Mentor Report Card's views, their addresses and who may open which

**Files:**
- Modify: `includes/modules/class-wpcpm-mentors-dashboard.php` (constants after the existing ones at `:25-35`; new public methods before `render()` at `:520`; `resolve_mentor()` `:785` calls the new `requested_mentor()`).
- Test: `bin/test-mentor-report-views.php` (new).

**Interfaces:**
- Consumes: `page_url()` (`:1937`), `resolve_mentor()` (`:785`, its test of `wpcpm_mentor` for an Administrator), `mentor_gate()`, `is_mentor()`, `openable_mentors()`, `WPCPM_Call_Calendar::ARG_MONTH` (`wpcpm_month`) and `ARG_DAY` (`wpcpm_day`), `WPCPM_Mentor_Notes::anchor()`, `WPCPM_Sponsor_Event_List::shows( WP_User )`, `WPCPM_Sponsor_Tools::offers_for( WPCPM_Sponsor_Tools::AUDIENCE_MENTORS, $viewer )`, `WPCPM_Request::id()`, `WPCPM_Roles::CAP_MANAGE`.
- Produces, on `WPCPM_Mentors_Dashboard`:
  ```php
  const VIEW_ARG          = 'wpcpm_view';
  const VIEW_OVERVIEW     = 'overview';
  const VIEW_STUDENTS     = 'students';
  const VIEW_CALLS        = 'calls';
  const VIEW_AVAILABILITY = 'availability';
  const VIEW_EVENTS       = 'events';
  const VIEW_TOOLS        = 'tools';
  const VIEW_GUIDE        = 'guide';
  const VIEW_UPDATES      = 'updates';
  const FRAME_PAGE        = 'mentor';
  const MENTOR_ARG        = 'wpcpm_mentor';
  /** The cards each view draws, by their anchors without `wpcpm-`: what view_card_url() routes by. */
  const VIEW_CARDS = array(
  	'students'     => array( 'student', 'mentees' ),
  	'calls'        => array( 'calls' ),
  	'availability' => array( 'availability' ),
  	'events'       => array( 'sevents' ),
  	'tools'        => array( 'tools' ),
  );
  public static function asked_view(): string;
  public static function view_url( string $view = self::VIEW_OVERVIEW, int $mentor_id = 0, array $args = array() ): string;
  public static function view_of( string $card ): string;
  public static function view_card_url( string $card, int $mentor_id = 0, string $item = '', array $args = array() ): string;
  public static function requested_mentor(): int;
  public static function managed_mentor( int $mentor_id ): int;
  public static function views_for( WP_User $mentor, WP_User $viewer, bool $can_manage ): array;
  public static function view( WP_User $mentor, WP_User $viewer, bool $can_manage ): string;
  public static function forget(): void;
  ```
  - `asked_view()`: `$_GET['wpcpm_view']` through `sanitize_key()` when it is a key of `VIEW_CARDS`; an explicit `wpcpm_view` that is not a key is the Overview, with no inference; with no `wpcpm_view` (P6): `students` when the request has a non-empty `wpcpm_student`, `calls` when it has `wpcpm_month` or `wpcpm_day`, else `overview`. Never gated.
  - `view_url()`: `page_url()`, then `wpcpm_view` for any key of `VIEW_CARDS` (none for the Overview or an unknown key), then each scalar non-empty value of `$args`, then `wpcpm_mentor` when `$mentor_id > 0`; '' while the page has no address.
  - `view_of()`: the view whose `VIEW_CARDS` list holds the card; `overview` for any other.
  - `view_card_url()`: `view_url( view_of( $card ), $mentor_id, $args ) . '#' . ( '' !== $item ? $item : 'wpcpm-' . sanitize_key( $card ) )`; '' while the page has no address.
  - `requested_mentor()`: the mentor an Administrator's address names, by the exact test `resolve_mentor()` applies to `wpcpm_mentor` today (move that test here; `resolve_mentor()` calls this method and keeps every other branch, its fallback included); 0 for anybody else.
  - `managed_mentor( $id )`: `$id` when the current user can manage and is not that user, else 0. Every handler and link passes it, so a mentor's own link never gains `wpcpm_mentor`.
  - `views_for()`: in this order, `overview`, `students`, `calls`, `availability` always; `events` when the viewer is the mentor and `WPCPM_Sponsor_Event_List::shows( $viewer )`; `tools` when the viewer is the mentor and `offers_for( AUDIENCE_MENTORS, $viewer )` is not empty (each guarded by `class_exists()`). Memoized per mentor and viewer in a static array that `forget()` empties.
  - `view()`: `asked_view()` when it is in `views_for()`, else `overview` (P5).

- [ ] **Step 1: Write the failing checks** in `bin/test-mentor-report-views.php` (stand-ins: `get_option`, `get_post_status` returning `publish`, `get_permalink` returning `https://example.test/mentor-dashboard/`, `add_query_arg` as WordPress builds it, `sanitize_key`, `current_user_can` from `$GLOBALS['manage']`, `get_current_user_id` from `$GLOBALS['me']`, `$_GET`, stand-in classes `WPCPM_Sponsor_Event_List` and `WPCPM_Sponsor_Tools` whose answers the suite sets):
  ```php
  $page = 'https://example.test/mentor-dashboard/';
  ck( 'the Overview is the bare page', WPCPM_Mentors_Dashboard::view_url(), $page );
  ck( 'a view names itself', WPCPM_Mentors_Dashboard::view_url( 'students' ), $page . '?wpcpm_view=students' );
  ck( 'an Administrator keeps the mentor', WPCPM_Mentors_Dashboard::view_url( 'calls', 7 ), $page . '?wpcpm_view=calls&wpcpm_mentor=7' );
  ck( 'an unknown view is the Overview', WPCPM_Mentors_Dashboard::view_url( 'nope' ), $page );
  foreach ( array( 'student' => 'students', 'mentees' => 'students', 'calls' => 'calls', 'availability' => 'availability', 'sevents' => 'events', 'tools' => 'tools', 'checklist' => 'overview' ) as $card => $view ) {
  	ck( "card $card is on view $view", WPCPM_Mentors_Dashboard::view_of( $card ), $view );
  }
  ck( 'a student card link', WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-recEXA00000000001', array( 'wpcpm_student' => 'recEXA00000000001' ) ), $page . '?wpcpm_view=students&wpcpm_student=recEXA00000000001#wpcpm-student-recEXA00000000001' );
  ck( 'the card anchor by default', WPCPM_Mentors_Dashboard::view_card_url( 'availability' ), $page . '?wpcpm_view=availability#wpcpm-availability' );
  // Review Focus 3: old addresses.
  $old = array(
  	array( array( 'wpcpm_student' => 'recEXA00000000001' ), 'students' ),
  	array( array( 'wpcpm_month' => '2026-12' ), 'calls' ),
  	array( array( 'wpcpm_day' => '2026-12-14' ), 'calls' ),
  	array( array( 'wpcpm_mentor' => '7' ), 'overview' ),
  	array( array(), 'overview' ),
  	array( array( 'wpcpm_view' => 'availability', 'wpcpm_student' => 'recEXA00000000001' ), 'availability' ),
  	array( array( 'wpcpm_view' => 'bogus', 'wpcpm_month' => '2026-12' ), 'overview' ),
  );
  foreach ( $old as $case ) {
  	$_GET = $case[0];
  	ck( 'asked view for ' . http_build_query( $case[0] ), WPCPM_Mentors_Dashboard::asked_view(), $case[1] );
  }
  // views_for: the mentor with an event and an offer; an Administrator viewing the same mentor.
  ck( 'the mentor\'s own views', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), array( 'overview', 'students', 'calls', 'availability', 'events', 'tools' ) );
  ck( 'an Administrator gets no Events and no Tools', WPCPM_Mentors_Dashboard::views_for( $mentor, $admin, true ), array( 'overview', 'students', 'calls', 'availability' ) );
  ck( 'no event listed, no Events', /* shows() false */ in_array( 'events', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), false );
  ck( 'no offer listed, no Tools', /* offers_for() empty */ in_array( 'tools', WPCPM_Mentors_Dashboard::views_for( $mentor, $mentor, false ), true ), false );
  $_GET = array( 'wpcpm_view' => 'tools' );
  ck( 'a view the reader may not open is the Overview', WPCPM_Mentors_Dashboard::view( $mentor, $admin, true ), 'overview' );
  ck( 'managed_mentor for the mentor', WPCPM_Mentors_Dashboard::managed_mentor( 7 ), 0 ); // $GLOBALS['me'] = 7, manage false
  ck( 'managed_mentor for an Administrator', WPCPM_Mentors_Dashboard::managed_mentor( 7 ), 7 ); // $GLOBALS['me'] = 1, manage true
  ```
  (Call `forget()` between the `views_for()` cases.) Also: `requested_mentor()` is 0 for a non-manager whose address names a mentor, and the id for an Administrator, by the same cases `bin/test-people-gates.php` already gives `resolve_mentor()`.
- [ ] **Step 2: Run** `php bin/test-mentor-report-views.php`. Expected: fails (no methods).
- [ ] **Step 3: Implement** the constants and the methods, each with a docblock naming the Institution's twin.
- [ ] **Step 4: Run** the new suite (last line `all passed (`), `bin/test-mentors-dashboard.php`, `bin/test-people-gates.php`, the battery (`suites=263` in your copy). Expected: all pass.
- [ ] **Step 5: Commit:** `Mentor Report Card: views, their addresses, who may open which, old addresses inferred` (paths: the class, the new suite).

### Task 2 (Demo set, Group A, lane 2): The Student Report Card's views, their addresses and who may open which

**Files:**
- Modify: `includes/modules/class-wpcpm-students-dashboard.php` (constants after `:68`; new public methods before `render()` at `:231`; `resolve_student()` `:386` calls the new `requested_student()`); `includes/modules/class-wpcpm-tutor.php` (`render_card()` `:563` calls the new `shows_card()`).
- Test: `bin/test-student-report-views.php` (new); `bin/test-tutor.php` passes untouched.

**Interfaces:**
- Consumes: `page_url()` (`:1603`), `resolve_student()`, `card_gate()` (`:219`), `is_student()`, `all_students()`, `WPCPM_Students_Sync::get_program()`, `WPCPM_Call_Calendar::ARG_MONTH`, `ARG_DAY`, `WPCPM_Sponsor_Event_List::shows()`, `WPCPM_Sponsor_Tools::enabled( WPCPM_Sponsor_Tools::AUDIENCE_STUDENTS )`.
- Produces, on `WPCPM_Students_Dashboard`:
  ```php
  const VIEW_ARG       = 'wpcpm_view';
  const VIEW_OVERVIEW  = 'overview';
  const VIEW_PROGRAM   = 'program';
  const VIEW_REPORT    = 'report';
  const VIEW_MENTOR    = 'mentor';
  const VIEW_AI_MENTOR = 'ai-mentor';
  const VIEW_EVENTS    = 'events';
  const VIEW_TOOLS     = 'tools';
  const VIEW_GUIDE     = 'guide';
  const VIEW_UPDATES   = 'updates';
  const FRAME_PAGE     = 'student';
  const STUDENT_ARG    = 'wpcpm_student_view';
  const VIEW_CARDS = array(
  	'program'   => array( 'module-course' ),
  	'report'    => array( 'report-form', 'module-forms', 'feedback' ),
  	'mentor'    => array( 'calls', 'module-calls' ),
  	'ai-mentor' => array( 'tutor', 'module-tutor' ),
  	'events'    => array( 'sevents' ),
  	'tools'     => array( 'tools', 'module-tools' ),
  );
  public static function asked_view(): string;
  public static function view_url( string $view = self::VIEW_OVERVIEW, int $student_id = 0, array $args = array() ): string;
  public static function view_of( string $card ): string;
  public static function view_card_url( string $card, int $student_id = 0, string $item = '', array $args = array() ): string;
  public static function requested_student(): int;
  public static function managed_student( int $student_id ): int;
  public static function views_for( WP_User $student, WP_User $viewer, bool $can_manage ): array;
  public static function view( WP_User $student, WP_User $viewer, bool $can_manage ): string;
  public static function forget(): void;
  ```
  and on `WPCPM_Tutor`: `public static function shows_card( WP_User $student, WP_User $viewer, bool $can_manage ): bool;`, true exactly when `render_card()` returns markup, by the same tests in the same order (booted; the student's own card while `may_chat()` is `true`; a manager viewing a student who is listed or has a message kept), without building the panel; `render_card()` returns '' when it is false and is otherwise unchanged.
  - The rules are Task 1's, with: `asked_view()` with no `wpcpm_view` gives `mentor` for `wpcpm_month` or `wpcpm_day`, else `overview`; `view_url()` adds `wpcpm_student_view` when `$student_id > 0`; `requested_student()` moves `resolve_student()`'s test of `wpcpm_student_view` for a manager (`card_gate( 'S4' )`); `managed_student()` is `managed_mentor()`'s twin.
  - `views_for()`, in this order: `overview`, `program` always; `report` while `get_program( $student->ID )` is not empty (the report form draws only then); `mentor` always; `ai-mentor` while `WPCPM_Tutor::shows_card()`; `events` when the viewer is the student and `shows( $viewer )`; `tools` when the viewer is the student and `enabled( AUDIENCE_STUDENTS )` (P17).
  - `card_url( $student_id )` (`:1623`) is unchanged (P2).

- [ ] **Step 1: Write the failing checks** in `bin/test-student-report-views.php`, Task 1's cases read for this card (page `https://example.test/student-dashboard/`), and: `view_of( 'module-calls' )` is `mentor`, `view_of( 'feedback' )` is `report`, `view_of( 'checklist' )` and `view_of( 'module-start' )` are `overview`; `view_card_url( 'feedback', 12, 'wpcpm-feedback-midterm' )` is `$page . '?wpcpm_view=report&wpcpm_student_view=12#wpcpm-feedback-midterm'`; `?wpcpm_month=2026-12` asks `mentor`; the student's own views with a program, the AI Mentor showing, an event and tools on are all seven in order; with no program there is no `report`; an Administrator viewing gets `overview`, `program`, `report`, `mentor` (and `ai-mentor` while `shows_card()` says so for a manager); `shows_card()` is false when `render_card()` would return '' and true when it returns markup, for each of the four branches (the suite's stand-ins for `WPCPM_Tutor_Store::count_since()`, `is_listed()` and `may_chat()` as `bin/test-tutor.php` sets them).
- [ ] **Step 2: Run** `php bin/test-student-report-views.php`. Expected: fails.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `bin/test-tutor.php`, `bin/test-student-modules.php`, `bin/test-people-gates.php`, the battery. Expected: all pass.
- [ ] **Step 5: Commit:** `Student Report Card: views, their addresses, who may open which; the AI Mentor card says when it prints` (paths: the two classes, the new suite).

### Task 3 (Demo set, Group A, lane 3): What both cards draw alike, the account menu, the print rules and the harness surfaces

**Files:**
- Create: `includes/class-wpcpm-report-card-frame.php`.
- Modify: `wpcredits-program-manager.php` (one `require_once` after the frame's line `:86`); `includes/class-wpcpm-dashboard-frame.php` (`open()` `:103` takes `account`; the private `bar()` passes it; `account()` `:293` prints it); `assets/css/dashboard-frame.css` (one `@media print` block at the end); `bin/ui/layout/page.mjs` (`SURFACES`, and the refusal in `surfaceOf()` at `:89`); `bin/ui/layout/dump.php` (`wpcpm_layout_suite_surface()` `:33`); `bin/js/ui-rig.js` (checks).
- Test: `bin/test-report-card-frame.php` (new); `bin/test-ui-rig.php`, `bin/test-ui-layout.php`, `bin/test-ui.php` (its source pin of the frame's opening `printf` at `:234` must still match), `bin/test-administrators-dashboard.php`, `bin/test-sponsors-dashboard.php`, `bin/test-institutions-dashboard.php` pass untouched, except a check that pins the harness's refusal of `mentor` and `student`, which now pins the two surfaces (list it).

**Interfaces:**
- Consumes: `WPCPM_Dashboard_Frame::owns_page()`, `WPCPM_UI::heading()`, `row()`, `button()`, `facts_line()`, `list_open()`, `list_close()`, `breakable()`; `WPCPM_Language::picker( $user )` (it prints); the Institution's `render_head()`, `render_group()`, `render_choice()` and the figures block of its Overview, read in `includes/modules/class-wpcpm-institutions-dashboard.php` for the markup to copy.
- Produces:
  ```php
  final class WPCPM_Report_Card_Frame {
  	const KIND_WAITS   = 'waits';
  	const KIND_NEUTRAL = 'neutral';
  	const KIND_NEWS    = 'news';
  	public static function badge( int $count ): string;
  	public static function page_name( string $frame_page, string $title ): string;
  	public static function head( array $args ): string;
  	public static function figures( array $figures, string $label ): string;
  	public static function groups( string $frame_page, array $items, array $leads = array() ): string;
  	public static function choice( string $frame_page, string $page_title, string $title, string $lede, string $switcher ): string;
  	public static function language( WP_User $user ): string;
  }
  ```
  - `badge()`: '' for 0 or less; else `sprintf( _n( '%s waits', '%s wait', $count, 'wpcredits-program-manager' ), number_format_i18n( $count ) )`, the existing string the Institution's menu uses.
  - `page_name()`: `<h1 class="wpcpm-head__eyebrow">` + the escaped title + `</h1>` while `owns_page( $frame_page )`, else ''.
  - `head( $args )`: keys `frame_page`, `page_title`, `title_html` (escaped markup), `lede`, `facts` (string[]), `actions` (button markup[]), `media` (escaped markup). The Institution's `render_head()` markup, returned not printed: `<header class="wpcpm-head">` (`wpcpm-head wpcpm-head--logo` while `media` is not ''), the media, `<div class="wpcpm-head__copy">`, `page_name()`, `<h2 class="wpcpm-head__title">`, the lede paragraph `wpcpm-head__lede` only when the lede is not '', the facts through `facts_line()`, the actions wrapped as `render_head()` wraps them.
  - `figures( $figures, $label )`: each figure `array( 'value' => int, 'label' => string )`; the Institution's `<section class="wpcpm-figures wpcpm-figures--N" aria-label="...">` with `wpcpm-figure`, `wpcpm-figure__value`, `wpcpm-figure__label` (no base line); '' for an empty list.
  - `groups( $frame_page, $items, $leads )`: each item `array( 'key', 'href', 'title', 'why', 'action', 'kind', 'tag', 'count', 'markup' )`. First `<section class="wpcpm-report-card__waiting" aria-labelledby="wpcpm-<frame_page>-overview-waiting">` with `heading( __( 'Waiting for you' ), 'h2', id )`, then `$leads['waiting']` (escaped markup) when set, then the `waits` rows; with neither a lead nor a row, `<p class="wpcpm-overview__quiet">` and the existing "Nothing waits for you.". Then, only when it has a lead or a row, `<section class="wpcpm-report-card__known" aria-labelledby="wpcpm-<frame_page>-overview-known">` with "Good to know", `$leads['known']`, then neutral rows with a tag, then news rows, then neutral rows with no tag, each group in the order given. A row: `WPCPM_UI::row()` with `name_html` `WPCPM_UI::breakable( title )`, `tag` `array( 'words' => tag, 'tone' => 'red' for waits, '' otherwise )` only when the tag is not '', `facts` `array( why )` when why is not '', `actions`: `array( markup )` when markup is not '', else one `button( array( 'kind' => 'secondary', 'href' => href, 'label' => action, 'side' => 'front' ) )` when both are set, else none.
  - `choice()`: `head()` with the title and the lede, then the switcher markup, in `<div class="wpcpm-report-card__choice">`: the Institution's `render_choice()`.
  - `language( $user )`: the picker's output buffered and trimmed; '' when it prints nothing (it already prints nothing for an Administrator).
  - On `WPCPM_Dashboard_Frame::open()`: a new key `account` (escaped markup, default ''), handed through `bar()` to `account( string $extra = '' )`, printed inside `<div class="wpcpm-frame__account-menu">` before the Log out link. With '' every frame prints byte for byte as today.
  - `dashboard-frame.css`: `@media print` rules whose every selector starts with `.wpcpm-frame--mentor` or `.wpcpm-frame--student`: the bar and the menu (the classes `bar()` and `menu()` print) are not printed, the body is a block and the main area takes the page's width with no margin (P18).
  - `page.mjs`: `SURFACES` gains `mentor` (label `Mentor Report Card`, page `mentor`, `live: false`, view `overview`) and `student` (label `Student Report Card`, page `student`, `live: false`, view `overview`), each with the sheets its page loads, in the order the `institution` entry lists its own: the parts and the card's own sheets (`dashboard`, `triage`, `calendar` for the Mentor Report Card; `student`, `calendar`, `tutor` for the Student Report Card), `dashboard-frame`, `report-print`, then `WORDPRESS`, then `THEME_TAIL`. The refusal of `student` and `mentor` in `surfaceOf()` goes. `dump.php` maps `test-mentor-report-*.php` to `mentor` and `test-student-report-*.php` to `student`.

- [ ] **Step 1: Write the failing checks** in `bin/test-report-card-frame.php`:
  ```php
  ck( 'no badge for nothing', WPCPM_Report_Card_Frame::badge( 0 ), '' );
  ck( 'one waits', WPCPM_Report_Card_Frame::badge( 1 ), '1 waits' );
  ck( 'three wait', WPCPM_Report_Card_Frame::badge( 3 ), '3 wait' );
  ck( 'the page name when the theme owns the page', WPCPM_Report_Card_Frame::page_name( 'mentor', 'Mentor Report Card' ), '<h1 class="wpcpm-head__eyebrow">Mentor Report Card</h1>' );
  ck( 'no page name otherwise', WPCPM_Report_Card_Frame::page_name( 'student', 'Student Report Card' ), '' ); // owns_page stand-in false
  $empty = WPCPM_Report_Card_Frame::groups( 'mentor', array() );
  ck( 'nothing waits', has( $empty, '<p class="wpcpm-overview__quiet">Nothing waits for you.</p>' ), true );
  ck( 'no Good to know with nothing in it', has( $empty, 'Good to know' ), false );
  ```
  and: a waits row carries the tag "Waits" with the red tone and a neutral row none; Good to know's order is tagged neutral, news, untagged neutral whatever the input order; a row with `markup` prints the markup and no button; a 40-character name prints through `breakable()`; `head()` with media carries `wpcpm-head--logo`, with an empty lede no `wpcpm-head__lede`; `choice()` holds one `wpcpm-head__title` and the switcher; `language()` of an Administrator stand-in is ''; `WPCPM_Dashboard_Frame::open()` with no `account` prints the account markup byte for byte as at `bfba280f` (the literal string built from today's `printf` with the suite's stand-in user), with `account` `<form class="x"></form>` the menu holds it before `Log out`; the CSS block exists and no selector in it lacks `.wpcpm-frame--mentor` or `.wpcpm-frame--student`. Keep three cases with the layout harness (a head with a long name and an avatar, the groups with every kind of row, the choice state), surface `mentor` and `student`. In `bin/js/ui-rig.js`: `surfaceOf('mentor')` and `surfaceOf('student')` answer their specs, and `frameFor()` wraps a case on `mentor` in `wpcpm-frame--mentor` and `wpcpm-dashboard wpcpm-mentor wpcpm-mentor--overview`.
- [ ] **Step 2: Run** `php bin/test-report-card-frame.php` and `php bin/test-ui-rig.php`. Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `php bin/test-ui-rig.php`, `php bin/test-ui-layout.php`, `php bin/test-ui.php`, the three dashboards' suites, the battery; then the harness on the new suite's cases (`0 faults`).
- [ ] **Step 5: Commit:** `Report Cards: one class for what both draw alike, a place in the account menu, print rules, two harness surfaces` (paths: the new class, the main file, the frame, the sheet, `page.mjs`, `dump.php`, `bin/js/ui-rig.js`, the new suite, any suite whose pin of the refusal changed).

### Task 4 (Demo set, Group B, lane 3): The calendar in the views' pieces

**Files:**
- Modify: `includes/modules/class-wpcpm-call-calendar.php` (`render_student()` `:109`, the private `close_student()` `:261`, `render_mentor()` `:765`, the month and day link builder at `:375-392`, `current_url()` `:399`).
- Test: `bin/test-calendar-pieces.php` (new); `bin/test-handlers.php` and `bin/test-group-sessions.php` pass untouched.

**Interfaces:**
- Consumes: `WPCPM_Mentor_Availability::render_editor()`, `is_published()`; `WPCPM_Group_Sessions::render_mentor_panel()`, `render_mentor_planner()`; `WPCPM_Sponsor_Event_List::render()`.
- Produces:
  ```php
  public static function render_student( WP_User $student, $can_manage, $lead = '', bool $events = true );
  public static function render_mentor_calls( WP_User $mentor ): void;
  public static function render_mentor_availability( WP_User $mentor ): void;
  ```
  - `render_student()`: with `$events` false, `close_student()` does not draw the sponsor events list; otherwise byte for byte as today.
  - `render_mentor_calls()`: `<section class="wpcpm-calls wpcpm-calls--mentor wpcpm-calls--frame" id="wpcpm-calls">` holding the diary column (as `render_mentor()` draws it, but its two empty sentences are the new ones in "Words", Task 4), the group sessions panel and the planner (`render_mentor_planner()`), no sponsor events, no availability editor. The diary is drawn by one private method both callers share, told which empty sentences to print.
  - `render_mentor_availability()`: the editor as `render_mentor()` calls it, alone (it prints its own `id="wpcpm-availability"`).
  - `render_mentor()`: byte for byte as today (P12).
  - `current_url()`: also keeps `wpcpm_view` (through `sanitize_key()`) when the request has one, after `wpcpm_mentor` and `wpcpm_student_view`.

- [ ] **Step 1: Write the failing checks** in `bin/test-calendar-pieces.php` (stand-ins copied from `bin/test-handlers.php`'s calendar part): `md5()` of `render_mentor()` for a mentor with two calls and for one with none equals the digest the code at `bfba280f` gives (take each digest by running the drawing before your change; write it with a comment naming the commit); `render_mentor_calls()` holds `id="wpcpm-calls"`, the diary and the planner, and no `id="wpcpm-availability"` and no `wpcpm-sevents`; with no call and availability published it prints "Nothing booked yet. Students pick from the hours you set under Availability.", unpublished "Nothing booked yet. Set your availability and your students can start picking times."; `render_mentor_availability()` holds `id="wpcpm-availability"` and no `id="wpcpm-calls"`; `render_student( ..., false )` holds no `wpcpm-sevents` and `render_student( ... )` still does for the student's own view; Review Focus 2: with `$_GET` holding `wpcpm_view=calls` and `wpcpm_mentor=7` the next month's link holds `wpcpm_view=calls`, `wpcpm_mentor=7` and `wpcpm_month=`, and ends `#wpcpm-calls`; with `wpcpm_view=mentor` and `wpcpm_student_view=12`, a day's link holds both. Keep the two new pieces with the layout harness (surface `mentor`).
- [ ] **Step 2: Run** `php bin/test-calendar-pieces.php`. Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `bin/test-handlers.php`, `bin/test-group-sessions.php`, `bin/test-call-zone.php`, the battery.
- [ ] **Step 5: Commit:** `Call calendar: the mentor's calls and availability as pieces, events optional on the student's, the view kept when paging` (paths: the class, the new suite).

### Task 5 (Demo set, Group B, lane 1): The Mentor Report Card's rows, and the "needs a call" rule on the server

**Files:**
- Modify: `includes/modules/class-wpcpm-mentors-dashboard.php` (`triage_data()` `:347`; new methods); `assets/js/triage.js` (`classify()` `:166`); `includes/modules/class-wpcpm-student-flags.php` (`mentee_line()` `:1386`, `said_markup()` `:1194`: two extractions).
- Create: `bin/js/triage-group.js` (a node harness run by the suite).
- Test: `bin/test-mentor-report-waiting.php` (new); `bin/test-mentors-dashboard.php`, `bin/test-mentor-notes.php`, `bin/test-student-flags.php` pass untouched.

**Interfaces:**
- Consumes: Task 1's `VIEW_CARDS`, `view_of()`, `view_card_url()`, `managed_mentor()`; Task 3's `WPCPM_Report_Card_Frame::KIND_*`; `get_mentees()`; `WPCPM_Mentor_Notes::count_notes()`, `get_notes( $record, AUDIENCE_MENTOR )`, `anchor()`; `WPCPM_Student_Flags::notice_row()`, `may_say_talked()`, `may_say_talked_as_mentor()`, `talked_form()`, `said()`; `WPCPM_Mentor_Availability::is_published()`, `summary()`; `WPCPM_Mentor_Calls::for_mentor( $id, true )`, `details()`, `format_range()`; `WPCPM_Group_Sessions::for_mentor()`.
- Produces, on `WPCPM_Mentors_Dashboard`:
  ```php
  public static function triage_group( bool $is_past, int $notes, ?int $last_note_days, ?int $days_left ): string; // 'call', 'ending' or 'ok'
  public static function triage_facts( array $mentee, string $today ): array; // array( 'notes' => int, 'lastNoteDays' => ?int, 'daysLeft' => ?int, 'group' => string )
  public static function waiting_items( WP_User $mentor, WP_User $viewer, bool $can_manage, int $now = 0 ): array;
  public static function waiting_by_view( WP_User $mentor, WP_User $viewer, bool $can_manage ): array; // view => waits count; 'overview' => the sum
  ```
  and on `WPCPM_Student_Flags`: `public static function quiet_line( int $days ): string;` (the existing `_n( 'Not seen on the site for %d day.', 'Not seen on the site for %d days.' )` sentence, unescaped; `mentee_line()` calls it and prints byte for byte as today) and `public static function said_line( bool $own = false ): string;` (the said markup `mentee_line()` prints after a press, `said_markup( said_sentence( name, $own ) )`, when `said()` is not null; else '').
  - `triage_group()` is `classify()`'s rule, first match wins: past is `ok`; no notes is `call`; notes whose dates are unknown (`null`) are not stale; more than the stale window (`wpcpm_stale_note_days`, default 30, at least 1) is `call`; days left known and at most the ending window (`wpcpm_ending_soon_days`, default 60, at least 1; negative days count) is `ending`; else `ok`. The two windows come from two private methods that `triage_data()` also uses, so the filters are read in one place.
  - `triage_facts()`: notes from `count_notes( record, AUDIENCE_MENTOR )`; last note days from the newest `post_date_gmt` of `get_notes( record, AUDIENCE_MENTOR )` as `max( 0, (int) round( ( strtotime( $today . ' 00:00:00 UTC' ) - newest ) / DAY_IN_SECONDS ) )`, `null` when no date can be read; days left from the end date `triage_data()` already formats, as `(int) round( ( end - today ) / DAY_IN_SECONDS )` at midnight UTC, `null` with no end. These are the script's own sums (`lastNoteAge()`, `daysUntil()`); `max( 0, ... )` clamps the only negative halves, where PHP's and the script's rounding differ.
  - `triage_data()`: each student also carries `group` and `lastNoteDays` from `triage_facts()`.
  - `triage.js` `classify()`: after the past test, when `row.info.group` is `call`, `ending` or `ok`, return it; otherwise today's rule, unchanged.
  - `waiting_items()`: rows in Task 3's item shape plus `card`, `item`, `args` (the href is `view_card_url( card, managed_mentor( mentor ), item, args )`), current students only (not `is_past`). Own card means the viewer is the mentor.
    - Waiting for you, in this order: each student whose group is `call`: title the name `render_mentee()` prints, why the existing "No notes" when there are none, else "Last note %s ago." with `human_time_diff()` of the newest note, action the existing "Add a note", card `student`, item `WPCPM_Mentor_Notes::anchor( record )`, args `wpcpm_student` => record. Each quiet student (`notice_row( $id, false, $now )` not null, the account id as `render_mentee()` finds it for `mentee_line()`), skipped when `said()` names that student: why `quiet_line( days )`, markup `talked_form( $id )` while the reader may say it (`may_say_talked_as_mentor( mentor )` on the mentor's own card, `may_say_talked( $id )` for anybody else), card `student`, item the anchor. Availability not published (`! is_published( mentor )`) while there are current students: title "Your availability is not published", why `html_entity_decode( summary( mentor ), ENT_QUOTES, 'UTF-8' )` (the existing sentence, unescaped once so the part escapes it once), action "Set your availability", card `availability`.
    - Kind and tag (P13): on the mentor's own card every row above is `waits`, tag the existing "Waits", count 1; for anybody else a row is `waits` only when its markup holds a form the reader may press (the quiet row), else `neutral`, tag "With the mentor", count 0.
    - Good to know, all `neutral` with no tag, count 0: each one-to-one call (`! details()['is_group']`) starting in the next 7 days, by start: title the student's name from `details()`, why `format_range( start, end, zone )` in the zone the diary uses, action "See the calls", card `calls`; each group session starting in the next 7 days: title the existing "Group session", same why and action; each student whose group is `ending`: title the name, why "Ends on %s." with the end date in the site's date format, action "Open the card", card `student`, item the anchor, args `wpcpm_student`.
  - `waiting_by_view()`: the sum of `count` of `waits` rows by `view_of( card )`, and `overview` the sum of all; memoized per mentor and viewer, emptied by `forget()`.

- [ ] **Step 1: Write the failing checks** in `bin/test-mentor-report-waiting.php`. Review Focus 5, the table, each row through `triage_group()` (PHP) and through `bin/js/triage-group.js` twice (with the server's `group`, and without it, so the script's own rule answers): `( false, 0, null, 10 )` call; `( false, 2, 30, null )` ok; `( false, 2, 31, null )` call; `( false, 2, null, 5 )` ending; `( false, 1, 0, -3 )` ending; `( false, 1, 1, 60 )` ending; `( false, 1, 1, 61 )` ok; `( true, 0, null, 5 )` ok. `triage_facts()` of a note written at 23:30 UTC yesterday with today `2026-12-14` has `lastNoteDays` 1. The script, given a student whose server group is `ok` but whose page shows no notes, files them `ok` (the server wins). Rows: a mentor with one student needing a call, one quiet student, availability unpublished, two calls and a session in the next 7 days, one call in 9 days, one student ending in 40 days: Waiting for you holds the three rows in order, each "Waits" and counted, Good to know the two calls, the session and the ending student, in order, not the call in 9 days; an Administrator viewing the same mentor gets the call row and the availability row tagged "With the mentor" with count 0, and the quiet row "Waits" with the form only when `may_say_talked()` is true; `waiting_by_view()` for the mentor is `students` 2, `availability` 1, `overview` 3; `said()` naming the quiet student leaves their row out; `quiet_line( 1 )` is "Not seen on the site for 1 day." and `mentee_line()` prints byte for byte as at `bfba280f`; `said_line()` is '' with no press. `bin/js/triage-group.js` loads `assets/js/triage.js` with a stand-in `window.wpcpmTriage` and a stand-in document holding one `.wpcpm-dashboard` with a current list (copy the stand-in page pattern of `bin/js/dashboard-open.js`) and prints one group per student; the suite runs it with `shell_exec` as `bin/test-institution-anchors.php` does and prints `skip` when `node` is absent.
- [ ] **Step 2: Run** `php bin/test-mentor-report-waiting.php`. Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `bin/test-mentors-dashboard.php`, `bin/test-mentor-notes.php`, `bin/test-student-flags.php`, the battery.
- [ ] **Step 5: Commit:** `Mentor Report Card: what waits and what is good to know, the needs-a-call rule on the server and read by the script` (paths: the class, `triage.js`, the flags class, the node harness, the new suite).

### Task 6 (Demo set, Group B, lane 2): The Student Report Card's rows

**Files:**
- Modify: `includes/modules/class-wpcpm-students-dashboard.php` (new methods; `render_mentor()` `:1206` prints its no-mentor sentence through the new `no_mentor_sentence()`); `includes/modules/class-wpcpm-student-checklist.php` (`items()` `:117`, `render()` `:197`: three extractions); `includes/modules/class-wpcpm-student-feedback.php` (`render()` `:993`: its reading of keys, forms and values extracted into a private method it then calls); `includes/modules/class-wpcpm-student-report-form.php` (`render_hours()` `:1420`: its record and track tests extracted into a private method it then calls).
- Test: `bin/test-student-report-waiting.php` (new); `bin/test-student-checklist.php`, `bin/test-feedback.php`, `bin/test-report-form.php`, `bin/test-student-modules.php` pass untouched.

**Interfaces:**
- Consumes: Task 2's `VIEW_CARDS`, `view_of()`, `view_card_url()`, `managed_student()`; Task 3's `KIND_*`; `WPCPM_Students_Sync::get_program()`, `get_mentor()`; `WPCPM_Mentor_Calls::mentor_for_student()`, `for_student()`, `details()`, `format_range()`; `WPCPM_Mentor_Availability::slots()`; `WPCPM_Group_Sessions::for_student()`, `has_joined()`; `WPCPM_Student_Flags::student_notice()`, `may_say_talked()`; `WPCPM_Student_Activity::META_REPORT`, `META_EDITED`.
- Produces:
  ```php
  // WPCPM_Student_Checklist
  public static function report_started( int $student_id ): bool; // the test items() makes for its 'report' item today
  public static function summary( WP_User $student ): string;     // the sentence render() prints over the list ('%1$d of %2$d done. ...' or 'All done. ...'), unescaped; render() calls it
  public static function open_count( WP_User $student ): int;     // open items the student can tick: by 'student', and 'team' while it has a link
  // WPCPM_Student_Feedback
  public static function waiting_forms( WP_User $student, array $program ): array; // list of array( 'key' => string, 'title' => string ): unlocked, not complete, of the record render() draws; empty when it cannot be read
  // WPCPM_Student_Report_Form
  public static function hours_unlogged( WP_User $student, array $program ): bool; // render_hours() would draw the box and the record's Hours is empty or 0
  // WPCPM_Students_Dashboard
  public static function no_mentor_sentence(): string; // the existing 'No mentor is assigned to you yet. An Administrator will introduce you to one.'
  public static function waiting_items( WP_User $student, WP_User $viewer, bool $can_manage, int $now = 0 ): array;
  public static function waiting_by_view( WP_User $student, WP_User $viewer, bool $can_manage ): array;
  public static function notice_lead( WP_User $student, WP_User $viewer, int $now = 0 ): array; // array( 'markup' => string, 'waits' => bool )
  ```
  - Waiting for you, in this order (on the student's own card `waits`, tag "Waits"; for anybody else `neutral`, tag "With the student", count 0, P13): "Your first weeks" (the existing title) while `applies( $student )` and `open_count()` is above 0: why `summary()`, action "See the list", card `checklist`, item `wpcpm-checklist`, count `open_count()`. Each of `waiting_forms()`: title the form's title, why "Unlocked and not sent yet.", action "Open the form", card `feedback`, item `wpcpm-feedback-<key>`, count 1. The report form while the program is not empty and `! report_started()`: title "Start your report form", why "Nothing is saved in it yet.", action "Open the report form", card `report-form`, count 1. "Book your first call" while `mentor_for_student()` names a mentor, `slots( $mentor )` is not empty and `for_student( $id, false )` is empty: why "Your mentor has open times on the calendar.", action the existing "Book a call", card `module-calls`, count 1.
  - Good to know, `neutral`, no tag: "Next call", the first upcoming one-to-one call by start, why `format_range()` in the zone the student's calendar uses, action "See the calls", card `calls`; each upcoming group session the student joined (`has_joined()`), title the existing "Group session", same why and action; the existing "No mentor yet" while `mentor_for_student()` is 0 and `get_mentor()` is empty, why `no_mentor_sentence()`, no action; "No hours logged yet" while `hours_unlogged()`, action "Log your hours", card `module-course`.
  - `notice_lead()`: markup `student_notice( $student, (int) $viewer->ID, $now )` (as the calls module passes it today); `waits` when the markup is not '' and the viewer is the student or `may_say_talked( $student->ID )`. `waiting_by_view()` adds 1 to `overview` when it waits; otherwise the sum of `count` of `waits` rows by view, as Task 5's.

- [ ] **Step 1: Write the failing checks** in `bin/test-student-report-waiting.php`: a new student with the checklist on, three open items of which two are the student's, a midterm form unlocked and not sent, no report saved, a mentor with open slots and no call: Waiting for you holds "Your first weeks" (count 2, why the checklist's summary byte for byte), the form, the report form, "Book your first call", in order; the same student read by an Administrator: four rows tagged "With the student", `waiting_by_view()` all 0; with a call booked "Book your first call" goes and "Next call" is in Good to know; a joined session and a session not joined: one "Group session" row; no mentor: "No mentor yet" with the sentence and no action, and no "Book your first call"; hours mode with nothing logged: "No hours logged yet" to `?wpcpm_view=program#wpcpm-module-course`; `waiting_forms()` names the forms `render()` draws open and sendable, for a site record and for an Airtable record (the two fixtures `bin/test-feedback.php` uses), and `render()` prints byte for byte as at `bfba280f` (`md5()`, as Task 4); `summary()`, `report_started()` and `render_hours()` likewise unchanged in what they print; `notice_lead()` waits for the student and for a reader who may say talked, not for a reader who may not.
- [ ] **Step 2: Run** `php bin/test-student-report-waiting.php`. Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, the four suites named above, the battery.
- [ ] **Step 5: Commit:** `Student Report Card: what waits and what is good to know, from the checklist, the forms, the calls and the hours` (paths: the four classes, the new suite).

### Task 7 (Demo set, Group C, lane 1): The Mentor Report Card's `render()` in the frame, its menu, its views and the choice state

**Files:**
- Modify: `includes/modules/class-wpcpm-mentors-dashboard.php` (`render()` `:520-756`; `render_mentor_switcher()` `:941`; where the triage script and its data are enqueued); `bin/test-sponsor-tools.php` (only its lines that read the mentors file, about `:794-797`); `bin/test-mentors-dashboard.php` (only checks that pin the old page's order, its header or its resources column; list each).
- Test: `bin/test-mentor-report-frame.php` (new); `bin/test-people-gates.php`, `bin/test-dashboard-switcher.php`, `bin/test-language.php`, `bin/test-handbook.php`, `bin/test-handlers.php` pass untouched.

**Interfaces:**
- Consumes: Task 1 (router, `views_for()`, `view()`, `requested_mentor()`, `managed_mentor()`); Task 3 (`WPCPM_Report_Card_Frame::page_name()`, `head()`, `groups()`, `choice()`, `language()`, `badge()`, `open()`'s `account`); Task 4 (`render_mentor_calls()`, `render_mentor_availability()`); Task 5 (`waiting_items()`, `waiting_by_view()`); `WPCPM_Dashboard_Frame::open()`, `close()`, `item()`, `owns_page()`; `WPCPM_Handbook_Assistant::guides()['mentor']` (`url`, `slack`, `chat`); `WPCPM_Updates::posts( 1, 'mentor' )`; `WPCPM_Sponsor_Event_List::render( $mentor, WPCPM_Sponsor_Event_List::BACK_MENTOR )`; `WPCPM_Sponsor_Tools::render( AUDIENCE_MENTORS, $viewer )`; the Institution's `frame_args()`, `menu_args()`, `choosing()`, `render_view()`.
- Produces:
  ```php
  public static function title(): string;                                       // the existing __( 'Mentor Report Card' )
  public static function menu_args( string $current, ?WP_User $mentor = null ): array; // $current a view key, VIEW_GUIDE or VIEW_UPDATES; null: requested_mentor() or the current user
  private static function choosing( WP_User $viewer, bool $can_manage ): bool;
  private static function render_view( string $view, WP_User $mentor, WP_User $viewer, bool $can_manage, array $mentees ): void;
  private static function render_mentor_switcher( ?WP_User $current, string $view = self::VIEW_OVERVIEW ): void;
  ```
  - `render()`: the logged-out and nothing-to-show notices as today. Then, while `choosing()`: the frame with Overview, Program updates and Help only, and `choice( FRAME_PAGE, title(), __( 'Choose a mentor' ), __( 'Pick the mentor whose page you want to see. Only Administrators see this.' ), <the switcher with no current mentor> )`. Otherwise `resolve_mentor()`, `$view = view( ... )`, `WPCPM_UI::enter( 'report-cards' )`, `ob_start()`, `WPCPM_Dashboard_Frame::open( menu_args( $view, $mentor ) + array( 'account' => <language( $viewer ) while owns_page( FRAME_PAGE ), else ''> ) )`, the root `<div class="wpcpm-dashboard wpcpm-mentor wpcpm-mentor--<view><root_class>">` (P19), the language picker at the top of the root only while the page is not owned (Review Focus 1), `WPCPM_Two_Factor::prompt()`, the optional `title` attribute's `<h2>` as today, for an Administrator `render_mentor_switcher( $mentor, $view )`, then the Overview or `render_view()`, then close the root and the frame.
  - The Overview in this task: `head()` with the page name and the mentor's name (`breakable()`), then `groups( FRAME_PAGE, waiting_items( ... ) )`. Task 10 completes it.
  - `render_view()`: a head per view (title the menu label, lede from "Words", Task 7), then: `students` today's empty sentence, Expand all and Collapse all, Currently mentoring and Past students exactly as today's `:684-741` print them, with the triage style, script and data enqueued here only (P19); `calls` `render_mentor_calls()`; `availability` `render_mentor_availability()`; `events` the sponsor events list; `tools` the offers. A view that prints nothing prints the existing "Nothing to show here yet.".
  - `menu_args()`: the Institution's `frame_args()` read for this card: `page` `FRAME_PAGE` (`mentor-guide` for `VIEW_GUIDE`, `mentor-updates` for `VIEW_UPDATES`), `label` `title()`, `context` as the Institution fills it with the mentor's display name for an Administrator viewing, else empty; one group with Overview (icon `home`, badge `badge( overview sum )`), "My students" (`users`), the existing "Calls" (`chat`), "Availability" (`timeline`), the existing "Events" (`calendar`) and "Tools from our sponsors" (`tag`) while in `views_for()`, each with `badge()` of its `waiting_by_view()` count and `current` when it is `$current`, each URL `view_url( view, managed_mentor( mentor ) )`; then the existing "Program updates" (`inbox`) to the newest `WPCPM_Updates::posts( 1, 'mentor' )` post, keeping `wpcpm_mentor` for an Administrator; `help`: the existing "Mentor guide" (`book`, current for `VIEW_GUIDE`), the Slack link (`slack`, label the guide's `chat`, external); `audience` `mentor`.
  - `choosing()`: an Administrator, `requested_mentor()` 0, `is_mentor( $viewer )` false, more than one of `openable_mentors()`.
  - `render_mentor_switcher()`: as today, with `current` the mentor's id or '' for null, `keep` `array( 'wpcpm_view' => $view )` for any view but the Overview, `blank` "Choose a mentor" while there is no current mentor. Its labels are unchanged (`bin/test-dashboard-switcher.php:438` reads them), and `bin/test-people-gates.php`'s call with one `WP_User` still works.
  - `render_resources( 'mentor' )` is not drawn (P8).

- [ ] **Step 1: Write the failing checks** in `bin/test-mentor-report-frame.php` (stand-ins from `bin/test-mentors-dashboard.php`; the enqueue stand-in logs handles): the mentor's page starts with `<div class="wpcpm-frame wpcpm-frame--mentor` and holds the root `wpcpm-dashboard wpcpm-mentor wpcpm-mentor--overview`; one `<h1` while the theme owns the page, none while it does not; the menu's labels in order for the mentor with an event and an offer: Overview, My students, Calls, Availability, Events, Tools from our sponsors, Program updates, then Help with Mentor guide, the Slack label and the Ask box; an Administrator viewing mentor 7: no Events and no Tools item, every view URL holds `wpcpm_mentor=7`, the switcher above the head; `?wpcpm_view=students` draws `wpcpm-group` and enqueues `wpcpm-triage`, the Overview does not; `?wpcpm_view=calls` draws `id="wpcpm-calls"` and no `id="wpcpm-availability"`, `?wpcpm_view=availability` the reverse; an Administrator asking `?wpcpm_view=tools` gets the Overview; no `render_resources()` markup on any view; Review Focus 1: `substr_count( $out, 'wpcpm-language' )` is 1 when owned (inside `wpcpm-frame__account-menu`), 1 when not owned (inside the root), 0 for an Administrator; the choice state for an Administrator with three openable mentors and no `wpcpm_mentor`: "Choose a mentor", the lede, a blank option, no `wpcpm-group`; with one openable mentor that mentor's Overview; an Administrator who is a mentor gets their own page; the Overview's badge is the sum of the others; `menu_args( 'guide' )` has page `mentor-guide` and Mentor guide current; `menu_args( 'updates' )` page `mentor-updates`. Keep the Overview and each view with the layout harness (surface `mentor`).
- [ ] **Step 2: Run** `php bin/test-mentor-report-frame.php`. Expected: fail.
- [ ] **Step 3: Implement;** change `bin/test-sponsor-tools.php`'s mentor lines and `bin/test-mentors-dashboard.php`'s old-page checks where they pin what moved, listing each with its old and new expectation.
- [ ] **Step 4: Run** the new suite, every suite named above, the battery, the harness (`0 faults` on the head, the rows and the choice state; faults inside today's markup listed).
- [ ] **Step 5: Commit:** `Mentor Report Card: in the frame, a view per menu item, the choice state, the language picker in the account menu` (paths: the class, the new suite, the two changed suites).

### Task 8 (Demo set, Group C, lane 2): The Student Report Card's `render()` in the frame, the mover dropped, its menu and the choice state

**Files:**
- Modify: `includes/modules/class-wpcpm-students-dashboard.php` (`render()` `:231-384`; `render_module_body()` `:648` gains a sixth parameter `bool $events = true` passed to `render_student()`; `render_switcher()` `:780`); `bin/test-student-modules.php` (the checks of the mover's markup and of the `wpcpm-modules` enqueue in the page now pin their absence; the checks of `module_order()`, `moved()`, `moved_among()` and `handle_move()` stay); `bin/test-sponsor-tools.php` (only its lines that read the students file, about `:781-792`).
- Test: `bin/test-student-report-frame.php` (new); `bin/test-people-gates.php`, `bin/test-dashboard-switcher.php`, `bin/test-language.php`, `bin/test-tutor.php`, `bin/test-report-form.php`, `bin/test-feedback.php` pass untouched.

**Interfaces:**
- Consumes: Task 2, Task 3, Task 4 (`render_student( ..., false )`), Task 6; `render_program()`, `render_mentor()`, `render_module()` (with `$can_move` false it prints the wrapper and no arrows), `render_module_body()`, `render_enrollment_link()`; `WPCPM_People_Freeze::card_line()`; `WPCPM_Handbook_Assistant::guides()['student']`; `WPCPM_Start_Pages::start_url()`; `WPCPM_Updates::posts( 1, 'student' )`; `WPCPM_Sponsor_Event_List::render( $student, WPCPM_Sponsor_Event_List::BACK_STUDENT )`.
- Produces: `title()` (the existing "Student Report Card"), `menu_args( string $current, ?WP_User $student = null ): array`, the private `choosing()`, `render_view()` and `render_choice()`, and `render_switcher( ?WP_User $current, string $view = self::VIEW_OVERVIEW )`, each Task 7's twin with these differences:
  - Views (P3): `program` `render_program()` then the `course` module; `report` the `forms` module; `mentor` `render_mentor()` then the `calls` module with `$events` false (the notice stays its lead, as today); `ai-mentor` the `tutor` module; `events` the sponsor events list; `tools` the `tools` module. Each module through `render_module()` with `$can_move` false, so every `wpcpm-module-<key>` anchor stays and no arrow prints; the `wpcpm-modules` script is not enqueued (P7). The `start` module prints on the Overview in Task 11; the `updates` module is not drawn (P8). The AI Mentor view has no lede.
  - The Overview in this task: `head()` with the student's name (`breakable()`), facts "Last updated %s ago." (the existing string, while the card has a time) and the frozen line while it is not '', then `groups()`. For an Administrator, `render_switcher( $student, $view )` and `render_enrollment_link()` above the head, as today above the grid.
  - Menu: Overview (`home`), "My program" (`profile`), the existing "Report form" (`file`), "My mentor" (`users`), "AI Mentor" (`chat`), "Events" (`calendar`), "Tools from our sponsors" (`tag`), each while in `views_for()`; Program updates (`inbox`) for `student`, keeping `wpcpm_student_view`; Help: "Student guide" (`book`), "Start here" (`route`, while `start_url()` is not ''), the Slack link (label the guide's `chat`); `audience` `student`; pages `student`, `student-guide`, `student-updates`.
  - Choice: "Choose a student", "Pick the student whose page you want to see. Only Administrators see this.", for an Administrator with `requested_student()` 0, `is_student( $viewer )` false and more than one of `all_students()`.

- [ ] **Step 1: Write the failing checks** in `bin/test-student-report-frame.php`, Task 7's list read for this card, and: `?wpcpm_view=mentor` draws `id="wpcpm-module-calls"` and no `wpcpm-sevents`, `?wpcpm_view=events` draws `wpcpm-sevents` for the student; no mover form anywhere (no `wpcpm_student_module_move`, the `ACTION_MOVE` value `render_mover()` posts) and no `wpcpm-modules` enqueue; every `wpcpm-module-<key>` of a drawn module is on its view; `?wpcpm_view=ai-mentor` for a reader for whom `shows_card()` is false draws the Overview; an Administrator asking `?wpcpm_view=tools` gets the Overview and no `render_count_line()` markup; "Start here" is in Help only while `start_url()` is set; no `render_resources()` markup; Review Focus 1's three counts. Keep the Overview and each view with the layout harness (surface `student`).
- [ ] **Step 2: Run** `php bin/test-student-report-frame.php`. Expected: fail.
- [ ] **Step 3: Implement;** change the two existing suites' lines named above, listing each.
- [ ] **Step 4: Run** the new suite, every suite named above, the battery, the harness.
- [ ] **Step 5: Commit:** `Student Report Card: in the frame, a view per menu item, the module arrows gone, the choice state` (paths: the class, the new suite, the two changed suites).

### Task 9 (Demo set, Group C, lane 3): Every way back and every card link, the mentor side and the shared handlers

**Files:**
- Modify: `includes/modules/class-wpcpm-mentor-availability.php` (`redirect_back()` `:689`); `includes/modules/class-wpcpm-mentor-notes.php` (`redirect_back()` `:713`); `includes/modules/class-wpcpm-student-questions.php` (`handle_answered()` redirect `:772`, the mail link `:882`); `includes/modules/class-wpcpm-mentor-calls.php` (`bounce()` `:1261-1311`); `includes/modules/class-wpcpm-sponsor-event-list.php` (`page_of()` `:1117-1140`, `BACK_MENTOR` and `BACK_STUDENT` only).
- Test: `bin/test-mentor-report-ways-back.php` (new); `bin/test-mentor-notes.php`, `bin/test-student-questions.php`, `bin/test-handlers.php`, `bin/test-sponsor-event-list.php`, `bin/test-group-sessions.php`: only the expected addresses change (list each).

**Interfaces:**
- Consumes: Task 1's `view_card_url()`, `managed_mentor()`, `VIEW_*`; Task 2's `VIEW_MENTOR`, `VIEW_EVENTS`, `view_url()`.
- Produces (each address keeps today's anchor and today's kept arguments, and gains the view):
  - Availability saved: `view_card_url( 'availability', <the mentor id `redirect_back()` keeps today for a manager, else 0>, 'wpcpm-availability' )`; the flash is set as today.
  - A note added or deleted, a question answered (redirect and mail): `wpcpm_view=students`, `wpcpm_student=<record>`, `#wpcpm-student-<record>`.
  - A call booked, moved or canceled, a session joined or left (`bounce()`): `wpcpm_view=calls` when the page is the Mentor Report Card, `wpcpm_view=mentor` when it is the Student Report Card, added to `$query` beside today's kept `wpcpm_mentor` and `wpcpm_student_view`; `#wpcpm-calls`.
  - An event joined or left from a Report Card (`page_of()`): `wpcpm_view=events` on the page `BACK_MENTOR` or `BACK_STUDENT` names; `#wpcpm-sevents`. `BACK_INSTITUTION` and every other key unchanged.
  - Already right and not touched: the tools handler, the checklist tick, "We've already talked" and the language picker (they go back by referer).
- [ ] **Step 1: Write the failing checks** in `bin/test-mentor-report-ways-back.php`, one row per handler, each as the card's owner and as an Administrator viewing (Review Focus 4): the redirect's `wpcpm_view` equals `view_of()` of the card that takes that handler's message, the owner's address holds no `wpcpm_mentor` or `wpcpm_student_view`, the Administrator's holds the one it held, the anchor is today's. Use each suite's existing stand-in for `wp_safe_redirect()` that records and throws.
- [ ] **Step 2: Run.** Expected: fail.
- [ ] **Step 3: Implement;** change the existing suites' expected addresses, listing each old and new.
- [ ] **Step 4: Run** the new suite, the five suites named, the battery.
- [ ] **Step 5: Commit:** `Report Cards: every save on the Mentor Report Card, and every call and event save, comes back to its view` (paths: the five classes, the new suite, the changed suites).

### Task 10 (Demo set, Group D, lane 1): The Mentor Report Card's Overview

**Files:**
- Modify: `includes/modules/class-wpcpm-mentors-dashboard.php` (the Overview branch Task 7 wrote).
- Test: `bin/test-mentor-report-overview.php` (new).

**Interfaces:**
- Consumes: Task 3 (`head()`, `figures()`, `groups()`), Task 5 (`triage_facts()`, `waiting_items()`, `WPCPM_Student_Flags::said_line()`), `render_avatar()` (it prints: buffer it), `mentor_username()`, `view_url()`, `view_card_url()`, `managed_mentor()`.
- Produces, on the Overview (P14): `head()` with media the avatar (80), title the name through `breakable()`, facts: for the mentor the existing `_n( '%s student currently assigned to you.', ... )`, for anybody else the new `_n( '%s student currently assigned.', '%s students currently assigned.' )`, then the existing "Last updated %s ago." while the card has a time; one primary action, the existing "Add a note", while there are current students: to `view_card_url( 'student', managed, anchor, array( 'wpcpm_student' => record ) )` when there is exactly one, else `view_url( 'students', managed )`. Then `figures()` over the current students' groups, labels the existing "need a call", "ending soon" and "on track", a zero left out, `aria-label` "Students by what they need". Then `groups()` with `$leads['waiting']` `said_line()`.
- [ ] **Step 1: Write the failing checks** in `bin/test-mentor-report-overview.php`: the mentor's head holds `wpcpm-head--logo`, the name, "3 students currently assigned to you." and no "assigned." without "to you"; an Administrator's head says "3 students currently assigned." and never "you" (`stripos( $head, 'you' )` is false); "Add a note" goes to `?wpcpm_view=students` with three students and to the student's card with one, and is absent with none; the figures show 2, 1 and 0 left out; after a press of "We've already talked" (`said()` stand-in set) the said line is the first thing under "Waiting for you"; the long fixture's head and rows through the layout harness print `0 faults` at the eight widths.
- [ ] **Step 2: Run.** Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `bin/test-mentor-report-frame.php`, the battery, the harness.
- [ ] **Step 5: Commit:** `Mentor Report Card: the Overview's head, figures and what waits` (paths: the class, the new suite).

### Task 11 (Demo set, Group D, lane 2): The Student Report Card's Overview

**Files:**
- Modify: `includes/modules/class-wpcpm-students-dashboard.php` (the Overview branch Task 8 wrote).
- Test: `bin/test-student-report-overview.php` (new).

**Interfaces:**
- Consumes: Task 3, Task 6 (`waiting_items()`, `notice_lead()`), Task 5 (`said_line()`), `WPCPM_Student_Checklist::render()`, `render_module()`, the course address `render_links()` hands to `render_course_button()`.
- Produces, on the Overview (P15, P10): the head's one primary action, `WPCPM_UI::button( array( 'kind' => 'primary', 'href' => <course>, 'label' => __( 'Open your course' ), 'target' => '_blank', 'rel' => 'noopener noreferrer', 'side' => 'front' ) )`, while the course address is set; `groups()` with `$leads['waiting']` the said line (`said_line( true )`) and the notice while `notice_lead()` waits, `$leads['known']` the notice while it does not; after the Waiting section, the `start` module (`render_module( MODULE_START, <the checklist>, ... )` with `$can_move` false), so `#wpcpm-module-start` and `#wpcpm-checklist` are on the Overview.
- [ ] **Step 1: Write the failing checks** in `bin/test-student-report-overview.php`: "Open your course" with `target="_blank"` only while a course is set; "See the list" goes to `#wpcpm-checklist` and the checklist is on the same page; the quiet notice prints once on the Overview, under Waiting for you for the student and under Good to know for a reader who may not say talked; an Administrator's head holds the name, the switcher and "Open the enrollment card" link above it; the long fixture through the layout harness prints `0 faults`.
- [ ] **Step 2: Run.** Expected: fail.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the new suite, `bin/test-student-report-frame.php`, `bin/test-student-checklist.php`, the battery, the harness.
- [ ] **Step 5: Commit:** `Student Report Card: the Overview's head, what waits and the first weeks` (paths: the class, the new suite).

### Task 12 (Demo set, Group D, lane 3): Every way back and every card link, the student side

**Files:**
- Modify: `includes/modules/class-wpcpm-student-feedback.php` (`bounce()` `:2259`); `includes/modules/class-wpcpm-student-report-form.php` (`shown_line()` `:885` link `:891`, `bounce()` `:3812`); `includes/modules/class-wpcpm-student-flags.php` (`booking_link()` `:580`, the digest's card link `:894-912`).
- Test: `bin/test-student-report-ways-back.php` (new); `bin/test-feedback.php`, `bin/test-report-form.php`, `bin/test-student-flags.php`, `bin/test-student-reminders.php`: only the expected addresses change (list each).

**Interfaces:**
- Consumes: Task 2's `view_card_url()`, `managed_student()`; Task 1's `view_card_url()`.
- Produces:
  - A feedback form sent or refused: `view_card_url( 'feedback', managed_student( $student_id ), 'wpcpm-feedback-<key>' )`, or `'report-form'` with `#wpcpm-report-form` where it goes there today.
  - The report form saved, its link in `shown_line()`: `view_card_url( 'report-form', managed, 'wpcpm-report-form' )`; the hours saved: `view_card_url( 'module-course', managed, 'wpcpm-module-course' )`.
  - `booking_link()`: `WPCPM_Students_Dashboard::view_card_url( 'module-calls', 0, 'wpcpm-module-calls' )` while it answers today (a mentor); '' otherwise as today.
  - The mentor digest's card link: `WPCPM_Mentors_Dashboard::view_card_url( 'student', 0, 'wpcpm-student-<record>', array( 'wpcpm_student' => <record> ) )`. The plain page links at `:868` and `:964` stay (they land on the Overview).
- [ ] **Step 1: Write the failing checks** in `bin/test-student-report-ways-back.php`, one row per handler and link, as the student and as an Administrator viewing student 12 (Review Focus 4): the Administrator's address holds `wpcpm_student_view=12` and the view, the student's the view and no `wpcpm_student_view`; the view is `view_of()` of the card that takes the handler's message; anchors are today's.
- [ ] **Step 2: Run.** Expected: fail.
- [ ] **Step 3: Implement;** change the four suites' expected addresses, listing each.
- [ ] **Step 4: Run** the new suite, the four suites, the battery.
- [ ] **Step 5: Commit:** `Student Report Card: every save comes back to its view, the booking and digest links name theirs` (paths: the three classes, the new suite, the changed suites).

### Task 13 (Demo set, Group T, theme repository): The theme names the two cards, their guides and their updates

**Repository:** `~/GitHub/wpcredits-theme/.worktrees/report-cards`, branch `feature/report-cards-frame` at `b5ca9d0` (1.32.31).

**Files:**
- Modify: `functions.php:79` (the support list gains `mentor`, `mentor-guide`, `mentor-updates`, `student`, `student-guide`, `student-updates`, after the institution names); `inc/dashboard.php` `wpcredits_is_frame_page()` (`:195-201`: `|| ( wpcredits_frame_names( 'mentor' ) && wpcredits_is_mentor_page() ) || ( wpcredits_frame_names( 'student' ) && wpcredits_is_student_page() )`); `templates/page-mentor-dashboard.html` and `templates/page-student-dashboard.html` (the bare canvas: `page-institution-dashboard.html` with `wpc-main--institution` read as `wpc-main--mentor` and `wpc-main--student`; no `header` part, no post title, no `wpc-dash`).
- Create: `templates/page-mentor-guide.html`, `templates/page-student-guide.html` (copies of `page-institution-guide.html`), `templates/single-mentor-update.html`, `templates/single-student-update.html` (copies of `single-institution-update.html`), with `institution` read as `mentor` or `student` in class names only.
- Test: `bin/test-guide-frame.php` (its pin of the support list at `:165` gains the six names; new checks).

- [ ] **Step 1: Write the failing checks:** the support list holds the six names; `wpcredits_is_frame_page()` is true on the mentor page and on the student page while the names are supported, false without them; `wpcredits_guide_frame_template()` for a guide whose `frame_for()` answers `mentor-guide` puts `page-mentor-guide.php` first (and `student-guide` likewise); `wpcredits_update_frame_template()` for audiences `mentor` and `student` puts `single-<audience>-update.php` first; the two card templates hold `wpc-main--app wpc-main--mentor` (`--student`), no `post-title` and no `wpc-dash`; the body classes `wpc-mentor-page`, `wpc-student-page` and `wpc-dashboard-page` still come from `inc/template-tags.php` (unchanged), so the plugin's and the theme's rules for today's markup still apply inside the frame.
- [ ] **Step 2: Run** `php bin/test-guide-frame.php`. Expected: fail.
- [ ] **Step 3: Implement.** No CSS in this task: the `.wpc-main--app` rules already serve any frame page, and `wpcredits_lift_switcher()` acts only inside `.wpc-dash`, so the switchers stay where the plugin prints them.
- [ ] **Step 4: Run** every theme suite (`for t in bin/test-*.php; do php "$t" || echo "FAIL $t"; done` from the theme root) and `php bin/check-selectors.php` with the plugin beside it (today's report, no new line).
- [ ] **Step 5: Commit** in the theme repository: `Mentor Report Card and Student Report Card, their guides and their updates on the frame's bare canvas` (paths: the six templates, `functions.php`, `inc/dashboard.php`, the suite).

### Task 14 (After the demo, Stage A): Anchor-only old links

An old link with only an anchor (`/mentor-dashboard/#wpcpm-availability`, `/student-dashboard/#wpcpm-report-form`, a guide's `#wpcpm-calls`) lands on the Overview, where the card is not. The Overview hands the generic opener a map, as the Institution's does.

**Files:** Modify both card classes (a private `anchor_views()` each, printed at the end of the Overview); Create `bin/js/report-card-anchors.js`; Test `bin/test-report-card-anchors.php` (new); `bin/test-institution-anchors.php` and `bin/test-dashboard-card.php` pass untouched.

**Interfaces:**
- Consumes: the Institution's `anchor_views( $views, $managed )` and `anchor_views_script()` (`<script type="application/json" class="wpcpm-anchor-views">`, `JSON_HEX_TAG | JSON_HEX_AMP`), read by `assets/js/dashboard-open.js` unchanged.
- Produces: on each Overview, the map from every `wpcpm-<card>` of `VIEW_CARDS` whose view the reader has to that view's URL (keeping `managed_*()`); on the Mentor Report Card also each student's `wpcpm-student-<record>` to My students with `wpcpm_student`; on the Student Report Card also each `wpcpm-feedback-<key>` of the reader's forms to Report form. No map entry for a view the reader may not open.
- [ ] **Step 1:** Failing checks: the map's entries per reader (the mentor, an Administrator viewing a mentor, the student, an Administrator viewing a student); `bin/js/report-card-anchors.js` runs `dashboard-open.js` on a stand-in page with `location.hash` `#wpcpm-availability` and records the move to `?wpcpm_view=availability#wpcpm-availability` (copy `bin/js/institution-anchors.js`).
- [ ] **Step 2: Run.** Expected: fail. **Step 3: Implement.** **Step 4: Run** the new suite, the two named, the battery.
- [ ] **Step 5: Commit:** `Report Cards: an old anchor-only link moves to the view that holds its card` (paths: the two classes, the node harness, the new suite).

### Task 15 (After the demo, Stage A): The Mentor guide, the Student guide and Program updates in the frame

**Files:** Modify `includes/modules/class-wpcpm-administrator-guide-view.php` (`guides()` `:87-103`, `may_read()` `:163-173`, the private `surface_of()`); `includes/modules/class-wpcpm-administrator-updates-view.php` (`audience_of()` `:79-98`, `surface_of()`, `render()` `:147-160`). Test `bin/test-report-card-frame-pages.php` (new); `bin/test-administrator-guide.php`, `bin/test-administrator-updates.php`, `bin/test-institution-frame-pages.php`, `bin/test-updates.php`, `bin/test-handbook.php` pass untouched.

**Interfaces:**
- Consumes: Task 7's and Task 8's `menu_args( VIEW_GUIDE | VIEW_UPDATES )`, `requested_mentor()`, `requested_student()`, `FRAME_PAGE`; `WPCPM_Handbook_Assistant::MENTOR_GUIDE_PATH` (`mentor-guide`), `STUDENT_GUIDE_PATH` (`student-guide`); `WPCPM_Mentors_Dashboard::is_mentor()`, `WPCPM_Students_Dashboard::is_student()`; `WPCPM_Updates::lists( $post, 'mentor' | 'student' )`, `posts( $n, ... )`.
- Produces: `guides()` gains `mentor-guide` (frame `mentor-guide`, dashboard `WPCPM_Mentors_Dashboard`, reader `mentor`, title the existing "Mentor guide") and `student-guide` (frame `student-guide`, `WPCPM_Students_Dashboard`, `student`, "Student guide"); `may_read( 'mentor' )` an Administrator or a mentor, `may_read( 'student' )` an Administrator or a student; `surface_of()` answers `report-cards` for both cards. `audience_of()` gains `mentor` and `student` after `sponsor` and `institution` (their behavior unchanged): `owns_page( '<audience>-updates' )`, the post lists the audience, and the reader is a mentor (a student), or an Administrator whose address names one (`requested_mentor()`, `requested_student()`); a reader who is both a mentor and a student reads a post both lists as a mentor. `render( $content, $post, 'mentor' | 'student' )` opens the card's `menu_args( VIEW_UPDATES )` with the card's surface, the others' list keeping the Administrator's `wpcpm_mentor` or `wpcpm_student_view`.
- [ ] **Step 1:** Failing checks: `frame_for()` of `mentor-guide` is `mentor-guide` for a mentor and an Administrator while the theme names it, '' for a student, a logged-out reader, or with no theme name; the same for `student-guide`; `render()` of each draws `wpcpm-frame--mentor-guide` (`--student-guide`) with the card's menu, Mentor guide (Student guide) current, and `WPCPM_UI::surface()` read inside is `report-cards`; the Sponsor and Institution guides unchanged; `audience_of()` per reader as above; an update's page draws the card's menu with Program updates current.
- [ ] **Step 2: Run.** Expected: fail. **Step 3: Implement.** **Step 4: Run** the new suite, the five named, the battery.
- [ ] **Step 5: Commit:** `Mentor guide, Student guide and Program updates: drawn in their Report Card's frame` (paths: the two classes, the new suite).

### Task 16 (After the demo, Stage A): News rows, an event or a tool newly offered

**Files:** Modify both card classes (`waiting_items()`); Test: `bin/test-mentor-report-waiting.php` and `bin/test-student-report-waiting.php` (new checks).

**Interfaces:**
- Consumes: the list `WPCPM_Sponsor_Event_List::render()` draws for the reader and the offers `WPCPM_Sponsor_Tools::offers_for()` answers (read each for the post and its date).
- Produces, on the reader's own card only (P17), in Good to know after the tagged rows: each event the reader's list holds whose post was published in the last 30 days, kind `news`, tag the existing "New", title "New event: %s", why the event's date as the list prints it, action "See the events", card `sevents`; each offer published in the last 30 days, title "New offer: %s", no why, action "See the offers", card `tools`. No badge counts them.
- [ ] **Step 1:** Failing checks: an event published 10 days ago is a "New" row for the mentor and for the student, one published 40 days ago is not, an Administrator viewing sees neither; `waiting_by_view()` unchanged by them. **Step 2: Run.** **Step 3: Implement.** **Step 4: Run** both suites, the battery.
- [ ] **Step 5: Commit:** `Report Cards: a new event or offer is news on the Overview` (paths: the two classes, the two suites).

### Task 17 (After the demo, Stage A): The rig's Stage A scenes (rig files only)

**Files:** Modify `bin/ui/scenes.mjs`, `bin/ui/seed.mjs`, `bin/js/ui-rig.js`.

**Interfaces:**
- Produces: `export const REPORT_CARD_WIDTHS = [390, 601, 700, 716, 768, 782, 783, 880, 900, 927, 928, 1000, 1015, 1024, 1110, 1200, 1280];`, `export const MENTOR_VIEWS = ['overview', 'students', 'calls', 'availability', 'events', 'tools'];`, `export const STUDENT_VIEWS = ['overview', 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools'];`. Readers: `mentor` (the seed's mentor with current and past students, one quiet, availability unpublished), `admin-viewing-mentor` (`wpcpm_mentor={MENTOR_ID}`), `admin-no-mentor`, `student` (a new student with the checklist on and a mentor with open slots), `admin-viewing-student` (`wpcpm_student_view={STUDENT_ID}`), `admin-no-student`; one scene per view the reader has, closed and all open, at `REPORT_CARD_WIDTHS`; the old addresses (`?wpcpm_student=<record>#wpcpm-student-<record>`, `?wpcpm_month=2026-12`, `#wpcpm-availability` with no view, `#wpcpm-report-form` with no view) as scenes that must land on their view; the two guides and one update for each audience. Today's Report Card scenes keep their names (the comparison needs them). Invented people only, every name holding "Example".
- [ ] **Step 1:** Checks in `bin/js/ui-rig.js`: file names unique at each width; each reader's scenes hold the views of P3 and P17 for that reader and no other (an Administrator has no `events` or `tools` scene); the widths are the seventeen. **Step 2: Run** `php bin/test-ui-rig.php`. Expected: fail. **Step 3: Implement.** **Step 4: Run** it and the battery.
- [ ] **Step 5: Commit:** `UI rig: both Report Cards' views for every reader at seventeen widths, the old addresses, the guides and an update` (paths: the three files).

### Gate A (the controller's; not an implementer task)

The brief is in "The gate briefs" below. Gate A passes when the suites prove the routing and every way back, and the pictures show every view of both cards in the frame with today's cards in it, every other surface `same`. Stage B does not start before it passes and before the demo.

---

## Stage C: the two cards as the concepts of 10 November draw them (for the demo of 15 December)

The owner, 13 December 2026, on the Stage A pictures: "The screenshots don't look like the graphics from the design
revamp you shared with me months ago"; then "Rebuild for Tuesday", and "Leave them out for now" for the parts with no
data. **Binding: `.job-context/stage-c-rulings.md` (R1 to R18)**, the controller's rulings for this stage; where they
differ from anything else in this plan, they win. The drawing: `.job-context/concepts.html` (the concepts' styles, then
the sections `#student` and `#mentor`; the `.m-*` rules are the look) and the two pictures beside it,
`student-concept.png` and `mentor-concept.png`. Draw what the pictures show inside the views this plan built, with
the plugin's own classes and the frame's tokens (`--wpcpm-f-*` in `assets/css/dashboard-frame.css`), never the
concepts' `.m-*` class names.

**What every Stage C task has (Task 40 built them, base commit of every lane):** in `WPCPM_Report_Card_Frame`:
`head()` takes `photo` (a face's markup; the head's photo column, 96px, 64px in the narrow form) and `lede` (one
plain sentence); `figures( array $figures, string $label, string $source = '' )`, each figure `value`, `label`, and
optionally `of` (a target: printed small after the value, with a bar under the label) and `sub` (a muted line), the
`$source` a line under the band; `bar( int $value, int $of ): string` (a 64px bar with "96 / 150" beside it; the
number alone with no target); `face( string $name, string $url, int $size ): string` (sizes 28, 40, 56, 96: the first
letter on the brand tint with the photo over it, the photo asked with a blank default; pass the address
`WPCPM_Mentors_Dashboard::avatar_url()` gives); `date_tile( int $time, DateTimeZone $zone ): string`;
`callout( string $html ): string` (the brand-tint box a next call stands in). The shared parts in `WPCPM_UI` (the
table: `table_open()`, `row_open()`, `cell()`, `cell_sub()`, `row_close()`, `table_close()`; `tag()`, `chip()`,
`filter()`, `search()`, `fold_head()`, `button()`, `breakable()`, `whole()`) draw themselves without the switch: use
them where the drawing has their shape.

Every Stage C task: draw directly in the view (R5: no switch, no old branch); the same handlers, posted fields,
nonces, permissions and data (R6); every figure, clause and line only while its data is on record (R3); the strings
listed in the report in full; the suites that pin today's markup moved, each moved expectation listed with its old and
new value; new checks for every new block (data present, data absent, the Administrator's third person where the
task has one); the battery, references, spelling, phpcs and phpstan as the Global Constraints write them. Lanes:
41, 42 and 43 (the Mentor Report Card) and 44, 45 and 46 (the Student Report Card) run side by side; 41 and 42 share
`class-wpcpm-mentors-dashboard.php`, and 44, 45 and 46 share `class-wpcpm-students-dashboard.php`: each touches only
the functions its entry names there. Task 47 runs last, and only if the controller says so.

### Task 40 (Stage C, the controller): the pieces both cards draw

Built by the controller before the lanes start (see "What every Stage C task has"); `bin/test-report-card-frame.php`,
section "The concepts' pieces".

### Task 41 (Stage C, Mentor lane 1): the Mentor Report Card's Overview head and figures

**Files:** `includes/modules/class-wpcpm-mentors-dashboard.php` (`render_overview()` only, and new private helpers
beside it); `assets/css/dashboard-frame.css` only if a rule is needed (none is expected); tests in
`bin/test-mentor-report-overview.php` (or the suite that pins `render_overview()` today; find it by running the battery
after a one-word change) and `bin/test-report-card-frame.php` only for a new piece.

Build R9 and R10 exactly. The head: `photo` = `WPCPM_Report_Card_Frame::face( display name, avatar_url( username,
email, 192 ), 96 )` in place of today's `media`; the lede sentence of R9 (own card, Administrator, none needing a call,
no students: today's "No students are assigned to you right now." words are the card's, reuse them); the facts line
goes, except the frozen line while frozen (`WPCPM_People_Freeze::card_line()`, as the Student card prints it). The
next call: the earliest upcoming one-to-one or group session of this mentor from `WPCPM_Mentor_Calls::for_mentor(
$id, true )` and `details()` (its start, and the student's name, or the session's title for a group session), printed
with the time zone the calendar prints the mentor's calls in (`WPCPM_Mentor_Availability::viewer_timezone()` of the
reader, as `class-wpcpm-call-calendar.php` does); find how the calendar formats a start and use the same format.
The figures, always four, in R10's order, via `figures()` with `sub` lines and the `$source` line; the counts by the
server's rule (`triage_facts()`: `call` is "need a call"); "on track" and "pending graduation" from the records (a
student's status is Pending graduation by `WPCPM_Program`'s own test for it; find it); "calls this month" from
`for_mentor( $id, false )` within the site's current month (booked calls not cancelled, a group session once), the
sub "%1$d one-to-one, %2$d group sessions"; "internship ends within 30 days" by the end dates of the current students
(30 days, a constant of its own, not the triage window). Every new string through `__()` with a translators comment
for each placeholder, `_n()` where a count names a noun.

### Task 42 (Stage C, Mentor lane 2): My students as the concept's table

**Files:** `includes/modules/class-wpcpm-mentors-dashboard.php` (`render_students()`, `render_mentee_list()`,
`render_mentee()` and its private helpers only, and `triage_data()`'s `i18n` and `groups` only where the table needs
words), `assets/js/triage.js`, `assets/css/triage.css` (and `assets/css/dashboard-frame.css` for frame-scoped rules,
under `.wpcpm-frame--mentor`); tests: the suites that pin the list today (`bin/test-mentors-dashboard.php`,
`bin/test-mentor-notes.php`, `bin/test-mentor-report-waiting.php`, the triage script's node checks under `bin/js/` if
any), each moved expectation listed.

Build R11. Keep what works: each student stays one fold (its anchor, `?wpcpm_student=<record>` opening it, the note
form, "We've already talked", the contact rows inside it, Expand all and Collapse all as today's one small control,
Past students a closed fold under the list); the server's grouping (`triage_facts()`, groups `call`, `ending`, `ok`
in that order, labels "Need a call", "Ending soon", "On track": the concept's "Pending graduation" group is not built,
R3; a pending student stays in the group the rule files it in, with a "Pending graduation" tag in its Team cell);
the search box under the filter. Redraw: the list as the concept's table: a head row (Student, Team, Hours, Last call,
Ends, and an empty last column for the action, as `<span>` cells, `aria-hidden` when the closed rows carry their own
labels for a screen reader), each closed fold's summary as one row in those columns: `face()` 40 (the student's
photo, initials beneath), the name (`breakable()`) over the school in muted text; the team as one `tag()` per team;
hours as `bar( hours, target )` with the target from `WPCPM_Program::hours_target( status )` (no target: "%d h, no
target" is R11's words, as the number alone and a muted "no target"); last call from `WPCPM_Mentor_Calls::for_record(
$record, false )` (the newest past call: "%d days ago"; none: "No call yet" as plain text; a booked upcoming call wins
and reads "Booked %s" with the date whole); ends as the date whole (`whole()`); "Add a note" as a secondary small
button at the row's end that opens the fold at its note form (today's link). The group heads as the concept's
banded rows (name in capitals with letter spacing, count, the group's one sentence under it in muted text: "No note
in the last 30 days, or no note yet." for need a call; "Internship ends within 60 days." for ending soon; "Notes are
up to date." for on track; the windows from `stale_note_days()` and `ending_soon_days()`, not written as numbers in
the code), with no colored edge (R4). The filter: the parts' `filter()` with counts (All, then each group with
students), above the search. Under 800px of main area each row stacks: face and name on the first line, then
Team, Hours, Last call and Ends as label and value pairs, the button full width last. The triage script must keep
working on the new markup (search, the filter, regrouping by the server's `group`, Expand all, the open state): read
it whole before changing the markup, and keep its node checks green.

### Task 43 (Stage C, Mentor lane 3): Calls and Availability as the concept's cards

**Files:** `includes/modules/class-wpcpm-call-calendar.php` (`render_mentor_calls()`, `render_mentor_availability()`
and new private helpers), `includes/modules/class-wpcpm-group-sessions.php` (`render_mentor_panel()` only if the
list moves into the date tiles), `includes/modules/class-wpcpm-mentor-availability.php` (a new public
`sentence( int $mentor_id ): string` beside `summary()` if `summary()` cannot give R13's sentence),
`assets/css/calendar.css` or `assets/css/dashboard-frame.css` (frame-scoped); tests:
`bin/test-calendar-pieces.php`, `bin/test-group-sessions.php`, `bin/test-mentor-availability*.php` as they apply.

Build R12 and R13. Calls: one list, "This week and later", every upcoming one-to-one and group session of the mentor
in date order (`WPCPM_Mentor_Calls::for_mentor( $id, true )`, `details()`, `capacity()`, `attendees()`), each row a
`date_tile()` then the title ("Call with %s" with the student's name; a session's own title, or "Group session"
when it has none) over its time range and length in the reader's zone as the calendar formats them, and for a group
session "%1$d of %2$d places taken"; each row keeps today's controls for that call (cancel, the meeting link) as they
are. None: today's empty sentence. Then a secondary button "Plan a group session" that opens today's planner in place
(a disclosure; open when the planner's form was just sent back with a problem). Availability: on top, the concept's
"Your hours for calls" card: R13's sentence built from the saved availability (the length, the days, the times, the
zone, as `summary()` holds them), or, unpublished, "Your hours are not published yet, so students cannot book a
call."; an Administrator reads "Their hours..." / "The mentor's hours are not published yet..." (third person); today's
editor under the card, unchanged.

### Task 44 (Stage C, Student lane 1): the Student Report Card's Overview head and figures

**Files:** `includes/modules/class-wpcpm-students-dashboard.php` (`render_view()`'s Overview branch only, and new
private helpers beside it); tests: `bin/test-student-report-overview.php` and the suites that pin the Overview head.

Build R14 and R15. The head: `photo` = `face()` 96 from the student's WordPress.org username or email (the program
row's `username` and `email`, as `render_program()` reads them); the H1 name with the login as its fallback when the
display name is empty; the lede of R14 (own card in the second person; an Administrator in the third person with the
student's first name, or the display name when there is none); the track's name from `WPCPM_Program` by the status
(find the label function); hours from `WPCPM_Mentors_Dashboard::logged_count()` read with the student's account;
the target from `WPCPM_Program::hours_target( status )`; days left and the end date from the program row's `end`
(whole days from the site's today; past the end: no days clause); dates whole, in the site's date format. Actions:
"Open your course" (the student) or "Open the course" (anyone else), primary, as today; then "Log hours", secondary,
to the hours form (`view_card_url()` of the card that holds the hours box, at its anchor) only while the hours box
draws for this student (`WPCPM_Student_Report_Form::render_hours()`'s own conditions; find the predicate). The facts
line goes, except the frozen line while frozen. The figures of R15, each only with its data (a band of 1 to 4); the
questions answered from the report form's own count if it has one (`WPCPM_Student_Report_Form::fields()` and
`values()`: a question is a field the student answers, answered when its saved value is not empty; if the form has
no clean way to say which fields are questions, leave this figure out and say so); calls with the mentor from
`WPCPM_Mentor_Calls::for_student( $id, false )` (past, not cancelled), the sub "the last on %s". Then the `$source`
line "As of %s." with today's date. Also from Monday's list: a save refused with `report-no-record`
(`WPCPM_Student_Report_Form::message()`) lands on `?wpcpm_view=report`, which a student with no program row has no
view for; the Overview prints that refusal's message at its top (the frame's notice, as the report view prints it)
when the request carries it, and the check proves it for a student with no program row.

### Task 45 (Stage C, Student lane 2): My mentor as the concept's card

**Files:** `includes/modules/class-wpcpm-students-dashboard.php` (`render_mentor()` and the VIEW_MENTOR branch of
`render_view()` only); `assets/css/student.css` or `assets/css/dashboard-frame.css` (frame-scoped, under
`.wpcpm-frame--student`); tests: the suites that pin the mentor's card.

Build R16. The card: `face()` 96, the name (`breakable()`), the job line and location as today, the teams as one
`tag()` each; while a call with this mentor is booked, a `callout()`: "Your next call: %1$s, %2$d minutes." (date
and time in the reader's zone as the calendar prints them), then "Open the meeting link" (opens in a new tab, with
the plugin's new-tab words) while the meeting place is a link (`WPCPM_Mentor_Availability::meeting_place()`);
an Administrator reads "Next call: ...". Then "Book a call" (no call booked) or "Book another call" (one booked) as a
secondary button to the calendar on the same view (its anchor), only while the student may book
(`WPCPM_Mentor_Calls::why_not_bookable()` gives no reason); then one line of links, each only while on record, in this
order: Email, Slack, WordPress.org, Website, GitHub (today's rows become these links; their URLs as today). No
mentor: today's sentence (`no_mentor_sentence()`). The calendar (My mentor call) under the card, unchanged.

### Task 46 (Stage C, Student lane 3): My program as a clean profile and course

**Files:** `includes/modules/class-wpcpm-students-dashboard.php` (`render_program()`, `render_identity()`,
`render_row()`, `render_links()` only); `assets/css/student.css` or `assets/css/dashboard-frame.css`
(frame-scoped); tests: `bin/test-student-program.php`, `bin/test-student-modules.php`, the frame suite's profile
checks if the markup they read moves.

Build R17. My profile as a key and value list in the concept's style: label column muted 14px, value 16px, one soft
line between rows, a muted "Not set" where today's row is empty, today's Edit controls kept where they are; the
identity block (`render_identity()`) with `face()` 56 beside the name. My course: the course button and the hours box
side by side above 800px of main area, stacked under it, the hours box in the parts' field look. The phone rules of
commit `3be82c82` (one line per row) must hold.

### Task 47 (Stage C, last, only on the controller's word): the report form as "What you'll have to show"

R18, dispatched by the controller on 13 December. Nothing is posted differently: every field keeps its markup, id and
name, the report's save `<form>`, its nonce and hidden inputs, the error summary and the one **Save my report** button
stay as they are, and so does the separate screenshot Remove form printed after it (its own nonce and hidden inputs) on
a track with a picture question: two forms today, two forms after. Only how the groups are laid out changes, and only on the Student Report Card's Report form view.

**Files:** `includes/modules/class-wpcpm-student-report-form.php` (`render()`, `render_body()`, `render_groups()`, and
the new `proof_runs()`, `proof_state()`, `render_proofs()`); `includes/modules/class-wpcpm-students-dashboard.php`
(`render_report_form()` passes the flag, nothing else); `assets/css/student.css` (rules at its end, every one under
`.wpcpm-frame--student`); tests: new `bin/test-report-proofs.php` (kept with the layout harness, so
`bin/test-ui-layout.php`'s pin becomes 43 with its name), `bin/test-student-modules.php` (one check that the view passes
the flag).

**Interfaces:**
- `WPCPM_Student_Report_Form::render( WP_User $student, array $program, $heading = '', bool $proofs = false )`;
  `render_body( ..., $shown = null, bool $proofs = false )`. `$proofs` is true only from
  `WPCPM_Students_Dashboard::render_report_form()`. Every other caller (the mentor's and the Institution's reads, the
  Track Builder's preview, `bin/test-report-form.php`) passes nothing and prints exactly as before: an `md5()` of
  `render()`'s output for the suite's own stand-in student, taken at the base commit, pinned in the new suite.
- `public static function proof_runs( array $fields, bool $with_hours ): array`: the form's questions in the order
  `render_groups()` prints them, as a list of `array( 'group' => key, 'section' => the group's legend, 'title' =>
  string, 'names' => string[] )`. A run starts where `render_groups()` prints an `<h4 class="wpcpm-report__sub">` (a
  `subgroup` change or a `lead`) and takes that heading's words as its title; a field before any heading in its group is
  a run of its own, titled by its `label` (its name if none). A field with a `note` stays in its run. The `hours` group
  only when `$with_hours`, as `render_groups()` decides.
- `public static function proof_state( array $names, array $fields, array $values, array $images ): string`: `done`
  when every field named has an answer (a non-empty array; a scalar with non-blank text, a saved `0` included; for an
  `image` field a picture in `$images[ $name ]`), else `todo`.
- `private static function render_proofs( array $fields, array $values, $can, array $context, bool $with_hours )`: in
  place of `render_groups()`'s fieldsets when `$proofs`; the runs' fields are printed by the same code
  `render_groups()` uses (pairs, stacks and notes as today; extract a helper rather than copy it), less the `<h4>`.

**The drawing** (the concept's "What you'll have to show"): under the view's heading one muted line, "Your report form,
as the list of what it asks for, in the order you meet it. Each row opens its questions." and the count "%1$d of %2$d
done". Then the rows, each a `<details class="wpcpm-proof wpcpm-proof--done|--todo">` whose `<summary>` holds: a 20px
state circle (`aria-hidden`; done: the green tint with a tick; to do: a ring in the control colour; the first to-do row
is "next": a brand ring with a dot), the title (15px, 500), a line under it with the section and the state in words
("Onboarding", a separator, "done", "next" or "to do"; 13px muted), and the action at the end: "View" for a done row or
for a reader who may not edit, "Answer" for a to-do row (link look; the next row's in the secondary button's look,
small). The body holds the run's fields with 8px above and 16px below. Rows sit on one line each, a soft line between
them, none above the first. Closed by default; a run holding a field with a problem from a refused save is printed
`open`, so the error summary's links land on visible fields. No JavaScript.

**Tests first** (`bin/test-report-proofs.php`, each seen failing): `proof_runs()` on a stand-in set with a subgroup of
two fields, a lead, two fields with no heading, an image field under a subgroup and a field with a note: six runs, their
titles, sections and names in order; `proof_state()` for a saved `0`, blank text, an empty array, an image with and
without a picture; `render()` with `$proofs`: the same set of `name="..."` attributes, the same forms (two with the
image field: the save form and the Remove form after it), the same hidden inputs and nonces and one Save button as with
`$proofs` false, six rows, the first to-do marked next, View and Answer as above, every row
closed but the one holding a problem; a reader who may not edit (no form, View on every row); without `$proofs` the
output's `md5()` equals the base commit's; the CSS rules present under `.wpcpm-frame--student`; kept cases for the
harness (all closed; one open with a problem; a long title) at `0 faults`.

**Commit:** `Student Report Card: the report form as the list of what it asks for`.

### Task 48 (Stage C, the controller, 13 December, done): the steps

The owner, 13 December: "I'm still missing the elements from the concepts like the steps (dots) showing progress."
Ruling R19 lifts R2 for the steps only (Learn, the AI Mentor block and the program switcher stay out).

- **The rule.** Each group of report questions the student answers (Onboarding, Project, Wrap-up, in the form's
  order; a group with none left out) is a step, and Graduate comes last. The questions are the ones the Overview's
  questions figure counts (`WPCPM_Students_Dashboard::asks_student()`). The current step is the first with a
  question left unanswered; none left, or Pending graduation or Graduated, puts the student on Graduate. An
  enrollment that ended (Dropped out, Fail) has no steps. `WPCPM_Students_Dashboard::steps()`, `::step_of()`,
  `::finished()`, `::ended()`.
- **The student's climb** beside the Overview's head: `WPCPM_Report_Card_Frame::climb()` (two to four steps, the
  path solid to the current one and dashed after it, a flag on the last) under the step card (the step of how many,
  its name in Inter, the next question or the status in words). Below 900px of main area the card alone, as the
  concepts draw a phone.
- **The mentor's Step column** in My students after Team: `WPCPM_Report_Card_Frame::steps()` (dots and the step's
  name), only once the site keeps the record (`WPCPM_People::on_site()`): before the switch each row's report is
  an Airtable request. A table with the column stacks into labeled rows below 880px of main area; a student's name
  wraps between words at every width.
- Commits `6bafc944`, `7b91574d`, `00d99eaf`; checks in the frame, student Overview and mentor frame suites.

## Stage B: every view on the shared parts, then `report-cards` on (after the demo)

Coarse by design (the coordinator, 12 December): one task per view, the switch, the theme's dead rules. Each task gives its view a parts' branch taken only when `WPCPM_UI::on()` and `WPCPM_UI::surface() === 'report-cards'`; the old branch is pinned by an `md5()` of today's output taken at the commit before the task. Each task keeps its view's cases with the layout harness and runs them with `--surface mentor` or `--surface student` (`live` read as `true` for the run with `WPCPM_LAYOUT_LIVE=1`, which Task 18 adds to `run.mjs`), and must print `0 faults` at the eight widths with the long fixture. A table that needs more than 800px takes `wide`, the measure in the commit message. Strings the Mentor guide or the Student guide names in bold stay in the code, unused, with `// Named by the <guide> until Task 29.` (or 30), until the guide task deletes them.

| Task | View | Files | Suites that move (old branch pinned, new branch asserted) |
|---|---|---|---|
| 18 | Mentor: My students (the triage band as a filter bar under the parts' bar rule of 12 December: the search under the filter, at the start of its line; each student a row with its fold; Expand all and Collapse all as one small control; Past students as a closed fold) | `class-wpcpm-mentors-dashboard.php` (`render_mentee_list()`, `render_mentee()`, `render_row()`), `assets/js/triage.js` (reads the parts' markup on the new branch), `assets/css/triage.css`, `bin/ui/layout/run.mjs` (`WPCPM_LAYOUT_LIVE`) | `bin/test-mentors-dashboard.php`, `bin/test-mentor-notes.php` (the note list's markup, the `datetime` the script reads kept), `bin/test-mentor-report-waiting.php` (the node harness on the new markup) |
| 19 | Mentor: Calls and Availability | `class-wpcpm-call-calendar.php` (`render_mentor_calls()`, `render_mentor_availability()`, the diary), `class-wpcpm-mentor-availability.php` (`render_editor()`), `class-wpcpm-group-sessions.php` (`render_mentor_panel()`, `render_mentor_planner()`), `assets/css/calendar.css` | `bin/test-calendar-pieces.php`, `bin/test-group-sessions.php`, `bin/test-handlers.php` (old branch only) |
| 20 | Mentor and Student: Events and Tools from our sponsors | `class-wpcpm-sponsor-event-list.php` (the parts' branch the Institution's Events view already takes, now also for `report-cards`), `class-wpcpm-sponsor-tools.php` (`render()`) | `bin/test-sponsor-event-list.php`, `bin/test-sponsor-tools.php` |
| 21 | Student: My program (My profile with Earlier tracks, My course or My hours) | `class-wpcpm-students-dashboard.php` (`render_program()`, `render_identity()`, `render_earlier()`, `render_links()`, `render_row()`), `class-wpcpm-student-report-form.php` (`render_hours()`), `assets/css/student.css` | `bin/test-student-modules.php`, `bin/test-student-program.php`, `bin/test-report-form.php` (hours) |
| 22 | Student: Report form | `class-wpcpm-student-report-form.php` (the form's renderers), `class-wpcpm-students-dashboard.php` (`render_report_form()`) | `bin/test-report-form.php` (posted fields asserted unchanged, field by field), `bin/test-submit-guard.php` |
| 23 | Student: the feedback forms | `class-wpcpm-student-feedback.php` (`render()` and its form renderers) | `bin/test-feedback.php` (posted fields unchanged) |
| 24 | Student: My mentor (the mentor's card, My mentor call: calendar, booking, sessions, the quiet notice) | `class-wpcpm-students-dashboard.php` (`render_mentor()`), `class-wpcpm-call-calendar.php` (`render_student()`, `close_student()`), `class-wpcpm-group-sessions.php` (`render_student_list()`), `class-wpcpm-student-flags.php` (`student_notice()`) | `bin/test-calendar-pieces.php`, `bin/test-group-sessions.php`, `bin/test-student-flags.php`, `bin/test-student-reminders.php` |
| 25 | Student: AI Mentor, and the checklist on the Overview | `class-wpcpm-tutor-card.php`, `class-wpcpm-student-checklist.php` (`render()`) | `bin/test-tutor.php`, `bin/js/tutor-card.js` (run by its suite), `bin/test-student-checklist.php` |
| 26 | Both: Viewing as mentor and Viewing as student, the compact control (the Institution's Task 14: no Show with a script, choosing loads the page, its own line under the H1 below 800px of main area) | `includes/class-wpcpm-dashboards.php` (`render_switcher()`'s compact branch, also taken for `report-cards`), both card classes, `assets/js/switcher.js` | `bin/test-dashboard-switcher.php` (passes untouched on every other surface), `bin/js/switcher-filter.js`, `bin/js/switcher-pick.js`, `bin/test-people-gates.php` |
| 27 | Turn `report-cards` on, delete what only the old pages used: `report-cards` into `WPCPM_UI::LIVE`; `live: true` for both surfaces in `page.mjs`; delete `WPCPM_Call_Calendar::render_mentor()` and the two "beside this" sentences, `render_mover()`, `handle_move()`, `ACTION_MOVE`, `modules()`, `module_order()`, `moved()`, `moved_among()`, `SCRIPT_MODULES`, `assets/js/modules.js`, `WPCPM_Module_Order` (its file), the triage band's old-markup branch, `render_resources()`'s calls from the two cards; `META_MODULES` stays only for `uninstall.php`'s deletion. Each deletion's commit message records the search showing no caller left | `includes/class-wpcpm-ui.php`, both card classes, `class-wpcpm-call-calendar.php`, `includes/class-wpcpm-module-order.php`, `assets/js/modules.js`, `assets/js/triage.js`, `wpcredits-program-manager.php`, `bin/ui/layout/page.mjs` | `bin/test-student-modules.php` (the order's checks deleted with the code), `bin/js/modules-arrange.js` (deleted with its suite's checks), `bin/test-handlers.php` (its `render_mentor()` cases move to `render_mentor_calls()`), `bin/test-ui.php` (`LIVE`), `bin/test-sponsor-tools.php`, `bin/test-admin-menu.php`, `bin/test-track-builder.php`, `bin/test-enrollment-card.php` (any pin of the module anchors' mover) |
| 28 | The theme's dead rules (theme repository): the 15 `.wpc-dash` rules and the body-class rules for today's Report Card markup that no plugin markup prints any more after Task 27; `wpcredits_lift_switcher()` if no page prints `.wpc-dash`; pinned against the plugin at Task 27 by `bin/check-selectors.php` | `assets/css/dashboard.css`, `inc/dashboard.php`, `assets/css/print.css` (only if a rule names the old markup) | the theme's suites, `bin/check-selectors.php`, `bin/test-check-selectors.php` |

Each Stage B task: tests first (both branches), the battery, the standards, the static analysis, the harness at `0 faults` on its view, one commit `<Card>: <view> on the shared parts` (Task 27: `Report Cards: on, and what only the old pages used, deleted`; Task 28 in the theme: `Report Cards: the old pages' rules removed`). Lanes: 18, 19 (lane 1) and 21, 22, 23, 24, 25 (lane 2) run side by side; 19 and 24 share `class-wpcpm-call-calendar.php` and `class-wpcpm-group-sessions.php`, 21 and 22 share `class-wpcpm-student-report-form.php`: each pair runs in order; 20 and 26 touch files both lanes use and run alone; 27 after all; 28 after 27.

### Gate B (the controller's; not an implementer task)

The brief is below. The guides (Tasks 29, 30), the rig's Stage B scenes (Task 31, before the gate's capture) and the version follow it.

---

## After the gates: the guides, the rig, the version, the review

### Task 29: The Mentor guide says what the screens show

**Files:** `docs/mentors.md`, `docs/sections/20-mentor-card.md` to `docs/sections/23-mentor-tips.md`; the strings kept by Stage B's comment, deleted; `languages/` through the `.pot` command; `docs/build/` through `php bin/build-docs.php` twice. **Test:** `bin/test-guide-labels.php`, `bin/test-guide-jobs.php`, `bin/test-build-docs.php`, `bin/test-handbook.php`, `bin/test-translators-pot.php`, `php bin/check-spelling.php`, `php bin/check-references.php`.

- [ ] **Step 1:** Write the new text: bold is the exact name on screen ("Overview", "My students", "Calls", "Availability", "Events", "Tools from our sponsors", "Program updates", "Mentor guide", "Waiting for you", "Good to know", "Add a note", "Viewing as mentor", "Choose a mentor"); the menu is the way back; a count beside an item says how much waits there; "need a call" means no note at all, or none in 30 days; the language is chosen in the account menu. Short sentences, hyphens only, "Administrators", no names.
- [ ] **Step 2:** Delete the kept strings no covered section names now; regenerate the `.pot`. **Step 3:** Build twice; run the suites named. **Step 4: Commit:** `Mentor guide: the Mentor Report Card's menu, views and Overview`.

### Task 30: The Student guide says what the screens show

**Files:** `docs/sections/10-student-card.md` to `docs/sections/16-student-send-to-mentor.md`, as Task 29. Bold names: "Overview", "My program", "Report form", "My mentor", "AI Mentor", "Events", "Tools from our sponsors", "Program updates", "Student guide", "Start here", "Your first weeks", "Open your course", "Book a call", "Viewing as student", "Choose a student". Say the Move up and Move down arrows are gone and each section has its own page. **Commit:** `Student guide: the Student Report Card's menu, views and Overview`.

### Task 31: The rig's Stage B scenes and seed

**Files:** `bin/ui/scenes.mjs`, `bin/ui/seed.mjs`, `bin/ui/states.php` (only if a state is needed), `bin/js/ui-rig.js`. Every view and open state of Gate B's list, for each reader who can see it, at `REPORT_CARD_WIDTHS`; the seed's 40-character words (Global Constraints) in `INVENTED`; a refusal kept on the report form and on a feedback form (posted through the form, photographed on the bounce). **Commit:** `UI rig: every view and open state of both Report Cards on the parts, with long words`.

### Task 32: Version and changelog

**Files:** `wpcredits-program-manager.php` (header `:6`, `WPCPM_VERSION` `:22`), `readme.txt` (Stable tag and an entry), `languages/`; the theme's `style.css` and `readme.txt`.

- [ ] **Step 1:** Read the version on the live site's build record, on main and on every branch of both repositories (`git branch --format='%(refname:short)'`, `git show <branch>:wpcredits-program-manager.php | grep Version`; the theme's `style.css` likewise); take the next free version of each at release time and say which in the report. Any `_doing_it_wrong()` version written by this plan equals it.
- [ ] **Step 2:** The plugin changelog, plain words for mentors, students and Administrators, four to six bullets: both Report Cards in the dashboards' frame with a menu down the side and a page per item; the Overview with what waits and what is good to know; Availability its own page; the language in the account menu; the module arrows gone; an Administrator chooses a mentor or a student first; the guides and Program updates in the same frame. The theme's: one bullet. No names, hyphens only.
- [ ] **Step 3:** The battery, the standards, the static analysis, `check-references`, `check-spelling`, `test-translators-pot`, the theme's suites and `check-selectors.php`. **Step 4: Commit** in each repository: `<version>: the Mentor Report Card and the Student Report Card in the dashboards' frame`.

### Task 33: The whole-branch review (the controller dispatches it)

A reviewer who built no task reads the whole diff of both repositories from `bfba280f` and `b5ca9d0` against the design, this plan and the five Review Focus lines, and runs the battery, the standards, the static analysis, the layout harness over every kept case and the theme's checks. Findings are fixed by the controller's dispatch, each with its test. The plan ends here: **ready for the owner's pictures.** One release per card, the Mentor Report Card first (answer 14), is a later yes.

---

## The gate briefs (for the controller and the rig operator)

All checks run on the local Docker copy only (`localhost:8900`), with `bin/ui/` (`copy.sh prepare`, `swap`, `snap.mjs`, `measure.mjs`, `compare.mjs`, `restore`). The copy is shared: before any `prepare`, check that no other session's trial is on it. No mail leaves the copy.

**Demo check (Monday 14 December, after the Demo set's last cherry-pick, by 18:00 UTC):** the plugin at the Demo set's head and the theme at Task 13's commit on the copy. As the seed's mentor, an Administrator viewing that mentor, an Administrator with no mentor, the seed's student, an Administrator viewing that student and an Administrator with no student, at 1280 and 390: open every view from the menu; the Overview shows the head, Waiting for you and Good to know, and the menu's counts match the waiting rows; the choice states open a card through the switcher; the language picker is in the account menu (and absent for an Administrator); one save per handler of Tasks 9 and 12 lands on its view with its message (add a note, save availability, book and cancel a call, join an event, send a feedback form, save the report form, save hours, "We've already talked"); `?wpcpm_student=<record>` and `?wpcpm_month=2026-12` land on My students and Calls. Anything that fails goes to Monday evening's fix round; a fault inside today's markup in a view is known and stays for Stage B. Then `copy.sh restore`, unless the owner wants the copy left as it is for Tuesday's demo (the controller asks).

**Common to both gates:**
- **Who:** the six readers of the Demo check.
- **Widths:** `REPORT_CARD_WIDTHS` (seventeen); at 1110 and 1200 also with the menu folded.
- **The comparison rule:** every scene whose area is not `mentor-dashboard`, `student-dashboard`, `mentor-guide`, `student-guide`, `mentor-update` or `student-update` compares `same` between the build at `bfba280f` and the gate's build, at every width; one `DIFFERS` stops the gate.
- **Overflow at zero:** no OVERFLOW, H-SCROLL or CELL line on any scene of the two cards, their guides or their updates (at Gate A only the new blocks; today's known lines inside the views are listed and carried).
- **Keyboard:** Tab through the menu and every view; the menu drawer opens and closes on a phone; focus lands on the card a link names; the focus ring on every control; the account menu opens with Enter and its picker is reachable.
- **Print:** My students prints the whole list with no menu and no bar; the Overview and one view of the Student Report Card print with no menu.
- **The presses:** each handler of Tasks 9 and 12, as the card's owner and as an Administrator viewing, each landing on its view with its message there and the person kept; each mail in the mail log as before.

**Gate A must photograph:** every view each reader has, closed and all open, in the frame (today's cards inside); both Overviews with figures and rows of each tag; both choice states; the old addresses landing on their views; an Administrator asking `?wpcpm_view=tools` and `?wpcpm_view=events`; both guides and an update of each audience in their frames; the menus' counts. Read the menus against P3 and P17, the counts against the rows, the head's one H1.

**Gate B must photograph, in addition:** every card open and each inner fold open (a student's fold with notes, Past students, the report form's sections, each feedback form, the availability editor, the planner); a refusal kept on the report form and a feedback form; the compact Viewing as at every width; the long words in a mentor's name, a student's and an address. The measures: one button height, heads 56 and 44, one field height, gaps only on the rhythm. No script: with JavaScript off every form posts and the Viewing as select has its Show. Then the before and after set, for the owner.
