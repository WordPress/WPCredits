# Scan release 2, part one: questions before acts, one time zone, a PDF read right, names and groups Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The part of "Scan release 2" (changes 8 to 10 of the UI and logic scan of 6 November 2026, and the severity 1 findings release 1 did not take) that can be built now in files no other release holds: a press that cannot be taken back asks first even with scripts off; the student's call calendar never names one time zone over times in another; a signed or edit-restricted PDF is no longer refused as password protected; the semester report's Approve publishes what the editor holds and asks first; the sponsor side's presses ask and name whom they act on. Released as plugin **1.123.NNN**, the next free number on the release day (1.123.112 on 3 December 2026), named "Scan release 2, part one" in the changelog.

**Architecture:** One shared mechanism, built in Task 1 and used by Tasks 4, 5 and 6: **a question the server can ask**. `assets/js/forms.js`, on a yes to a `data-wpcpm-confirm` question, adds the hidden field `wpcpm_confirmed` (value `1`) to the form. A handler that guards a press calls `WPCPM_Request::ask_first( $args )` after its capability, its nonce and its state are checked: with the mark posted it returns; without it, it checks the first request's nonce, then draws the question on a page of its own through `wp_die()` (answering 200), the way WordPress asks "Do you really want to log out?": the question, one button naming the act that posts every field of the first request (the address's and the form's) again with the mark, and a link back. The mark is error prevention, never a permission. The methods live on `WPCPM_Request`, not on a class of their own, because `bin/test-roles.php` (taken) holds every class file in `includes/` to the loader and every loader line to `uninstall.php` (taken). One press asks on the server's page for everyone, because the number its question names is known only to the handler: **Ask the students**. **Return with a note** asks nothing more: its panel, its required note and its button that names the act are the question (ruling 5). The rest of the release is screen by screen: the calendar's script and zone form (Task 2), `WPCPM_Pdf_Check::protection()` with the PDF standard's empty-password check for revisions 3 and 4 (Task 3), the semester report's editor form (Task 4), the sponsor screens (Tasks 5 to 7), and the sponsor and institution application queues' reads (Task 8).

**Tech Stack:** PHP 7.4+ WordPress plugin `wpcredits-program-manager` (prefix `WPCPM_`); the no-WordPress suites `bin/test-*.php` (run from the plugin root with `php bin/test-x.php`; each ends `ALL PASS` and exits 0), with the stand-ins in `bin/stubs/`; the node harnesses under `bin/js/` (run by their PHP suites; a machine without node gets one `skip` line); Swift with PDFKit and CoreGraphics for the protected-PDF fixtures (`xcrun swift`, already on the machine; nothing is installed); `bin/check-standards.sh` and `bin/check-dead-annotations.php` through the release kit's wrapper; the Docker copy in `~/Projects/wpcredits-docker`; the release script `~/Projects/wpcredits-release/release.py`.

**Spec:** the re-check of 3 December 2026, kept outside the public tree at `.superpowers/session-backups/2026-12-03/scan-release-2/` in the main checkout: `results/*.md` (each finding against main `218b1aa5`, with today's file and line), `recheck/*.md` (the findings as the scan wrote them), `recheck-table.md` and `ownership.md` (what the students' and mentors' move holds until 28 December). Read every block of a finding before its task. Nothing in this plan names a person, a school or a sponsor.

## Global Constraints

- Release **1.123.NNN**: the next free number on the release day, read then (`git show main:wpcredits-program-manager.php | grep Version` and the live site's), never chosen here. The plugin header, `WPCPM_VERSION`, `readme.txt` Stable tag, a `= 1.123.NNN =` changelog entry named "Scan release 2, part one" and `languages/wpcredits-program-manager.pot` (`bash bin/make-pot.sh`), all in Task 11 alone.
- **The fence.** Until 28 December 2026 another release (the students' and mentors' move, `feature/people-r2` and `-b`) holds the files and suites listed in `ownership.md` and in the plan author's brief, section 3: the Students, Mentors and Institutions screens, both Report Card classes, the mentor notes, calls, availability and group sessions, every registration and mentor application class, the Mentor Status Checker, the Administrator Dashboard and its cards, `class-wpcpm-sponsors-dashboard.php`, `class-wpcpm-institutions-dashboard.php`, the institution roster, student view and student form, Settings, the shared parts (`class-wpcpm-ui.php`, `parts.css`), `class-wpcpm-dashboard-card.php`, `-flash.php`, `-typed-text.php`, `-cli.php`, `-notices.php`, `-dashboards.php`, `class-wpcpm-semester-report.php`, the mail catalog and templates, `includes/tracks/`, the Track Builder, the duplicate finder, `student.css`, `emails.css`, and `class-wpcpm-sponsor-event.php` (named by the controller on 3 December); every suite either branch changes (`git diff --name-only main feature/people-r2 -- bin` and the same for `-b`, 74 paths on 3 December) and `bin/test-ui-layout.php`, `test-parts-css.php`, `test-ui-parts.php`, `test-people-keys.php`, `test-roles.php`, `test-uninstall.php`, `test-cli.php`, `test-settings.php`, `test-handlers.php`, `test-mail-catalog.php`, `test-mail-templates.php`, `test-emails-templates.php`; the guide sections `docs/sections/10-*`, `31-*`, `34-*`, `51-*`, `61-*`, `62-*`, `63-*` and `docs/build/`. **No task changes a taken file or suite.** A change that turns a taken suite red is redesigned or dropped, never answered by editing the suite. Three taken files every release touches anyway, the loader (version only: this plan adds no class file, so no `require_once` line), `readme.txt` and the `.pot`, are written in Task 11 alone, and the controller announces them to the other release's controller before the merge.
- No handler is added, renamed or removed (`bin/test-handlers.php` smoke-runs the list). Every server step this plan adds lives inside an existing handler.
- PHP 7.4 compatible: `array()` syntax, no `match`, no named arguments, no typed properties, no `?->`, no trailing comma in a parameter list or a closure's `use` list.
- WordPress coding standards: tabs, Yoda conditions, spaces inside parentheses, strict `in_array()`, no short ternary. The standards check and the dead-annotations check run through the release kit's wrapper, which changes nothing in the tree: `PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH"`.
- Every handler checks the capability first, then the nonce keyed to the action and the row, then the state, then asks (`ask_first()`), then acts; every posted value goes through `wp_unslash()` and a sanitizer; every printed value is escaped at output; every string with a placeholder has a translators' comment; a sentence with a count uses `_n()`.
- No em dash and no en dash anywhere: code, comments, strings, docs, commit messages, this plan. Plain hyphens.
- **Copy:** US English (`php bin/check-spelling.php`), sentence case, no sentence of the plugin's own starting with "Please", no exclamation mark, numbers zero to nine spelled out in prose (a count filled in at run time prints as figures, as every count sentence of the plugin does), full product names (Student Report Card, Mentor Report Card, Institution Dashboard, Sponsor Dashboard, Administrator Dashboard), "Administrators" for the people who run the program. Every sentence a person reads is written in this plan; an implementer who needs one it does not give stops and asks.
- **Works with scripts off:** every server step stands without the script. A press with scripts off meets the server's page; with scripts on, the browser's question and the mark.
- **wp-admin is not restyled** (the owner, 15 November 2026: the modules' screens are to leave wp-admin). A wp-admin change here is logic or an accessibility failure, written so it moves with its handler; never layout polish. No class name the companion theme styles is renamed (`wpcpm-calls__zone-hint` keeps its name in Task 2).
- `bin/` and `docs/` are public (mirrored to WordPress/WPCredits): addresses on reserved example names as the neighboring fixtures use (never a subdomain of example.org), invented names, invented record IDs in capitals and digits only, nothing shaped like a key or a token; `php bin/test-fixtures.php` walks both, `docs/plans` included. The PDF fixtures hold a drawn box and the invented title "Example agreement"; their invented passwords (`owner-example`, `user-example`) protect nothing.
- A comment, a commit message and the guides say what the code does and why. Nothing from a private report or a private conversation goes into them.
- The Administrator guide convention: a change to what a person sees is documented in the same release in a free section (Task 9); a statement in a taken section goes to "Lines for the other release".
- One commit per task (Task 7 has one more, its own step), its message starting `Scan release 2:` with no version, and ending, after a blank line, with a `Co-Authored-By:` trailer naming the implementer's own model.
- Nothing is deployed, mirrored or posted without the owner's explicit yes for that step; the live version is read first; the other release's controller is messaged before any merge to main and any `release.py` run.

## Review Focus

Five inputs the changes imply that no finding names, each the kind most likely to bite a person, each pinned by a check in the task that owns the code.

1. **A yes on a page a colleague saved since.** Approve pressed in the editor with scripts off meets the question page; by the time the person presses its button, a colleague may have saved the report. The second request saves by the save's own rules, so it is refused as stale with the typing kept, and nothing is approved. Pinned in Task 4 ("a yes on a page a colleague saved since is the save's own refusal: the typing kept, nothing approved").
2. **A question page whose first nonce is stale.** A tab left open overnight, then pressed with scripts off: the page must not be drawn for a request that would be refused, and the question must never become a way to mint a fresh form. `ask_first()` checks the first request's nonce before it draws and hands a failure to WordPress's own screen. Pinned in Task 1 ("a first request whose nonce fails is refused by WordPress's own screen, and no question is drawn", and the same for Delete for good).
3. **Typing that comes back through the question page.** A note with quotes, a backslash, angle brackets and a line break, and a list and a map, must reach the second request exactly as the first posted them: unslashed once, escaped once, the line break kept. Pinned in Task 1 ("a typed note comes back as it was typed, unslashed once and escaped, its line break kept", "a list and a map come back under their names with their keys") and in Task 5 (Cancel with a note posts its note again).
4. **A PDF whose protection is half readable, or that repeats itself.** An `/Encrypt` named inside a compressed stream, a reference to an object that is not there, a file with no `/ID`, a `/U` of the wrong size, a revision the check was not proved against: each must be refused with the sentence that says the protection could not be read, never accepted and never called a password. Pinned in Task 3 ("protection the check cannot read is refused as that, never accepted and never called a password"). And a file that repeats `/Encrypt`, an object's definition or `/ID` for megabytes must come back unread without the check's memory growing with the file: pinned in Task 3 ("a file that repeats /Encrypt, an object definition or /ID for megabytes comes back unread, and the call adds less than 1 MB at its peak").
5. **A device zone PHP does not know, or the zone already shown.** The hint must stay shut when the device names a zone PHP's list lacks or the one the slots are already in, and the select must never move. Pinned in Task 2 ("a device zone PHP does not list: nothing is offered", "a device in the zone already shown: nothing opens and nothing changes").

## What the plan decides

Where the brief left a choice, or the code and the brief disagreed (the code wins):

1. **The question's methods live on `WPCPM_Request`**, not on a new class `WPCPM_Confirm`. `bin/test-roles.php` (taken) requires every `includes/class-wpcpm-*.php` file to be in the loader and every loader line to be in `uninstall.php` (taken); a new class file cannot pass without touching one of them. Proved twice in the scratch branch: as `WPCPM_Confirm` with a loader line (`da42065e`), `test-roles.php` failed "every class the loader requires is required by uninstall.php too"; loaded through `class-wpcpm-request.php` instead (`9dd88975`), it failed "every class file under includes/ is required by the loader". `WPCPM_Request` is in both lists already. So the loader gains no line in Task 11.
2. **The mark's name is written twice**, `WPCPM_Request::CONFIRMED` and `CONFIRMED_FIELD` in `forms.js`, pinned equal by `bin/test-confirm.php`. The script is registered in nine places, several in taken files, so neither a localized value nor a data attribute on every marked form can carry it.
3. **A press from a link is asked like a form's.** `ask_first()` reads the first nonce as the handlers' own check reads it, the form's first, then the address's, and the question page re-posts the address's fields and the form's (`array_merge( $_GET, $_POST )`), the nonce among them, so a press from a link drawn before the release reaches its handler through the page. The mark counts only when posted: a link that carries it in the address is still asked (fix round of 3 December, F2).
4. **Approve is a button of the editor's own form** (Task 4), named `action` with the approve action as its value and printed after the form's hidden `action`, so the press posts every field of the editor to `handle_approve()` with scripts off; the approve nonce travels under `wpcpm_approve_nonce`, the form's `_wpnonce` being the save's. A draft therefore has no Decide row any more; an approved report keeps Reopen there. When approving fails after the save (the students' answers unreadable), the typing is saved and a new outcome says so: "Your changes were saved, but the report was not approved, because the students' answers could not be read just now. Try again shortly."
5. **Ask the students asks on the server's page for every press.** Its question names how many students it writes to, which only the handler's read knows (drawing it on every row would read every report's answers). **SPA-12 is answered by the Decide area the event card was rebuilt on:** Return's panel holds a required note and a button that names the act ("Return it with this note"), which in the approved design is the confirmation; with scripts off the panel is printed open, and `handle_return()` refuses a press with no note before anything is written or mailed (`refuse_note()`), pinned in Task 6. So Return asks nothing more (the controller's ruling of 3 December).
6. **The browser's question for Cancel stays today's sentence**; the server's names the event ("Cancel %s for everyone? Everyone who joined is told, and this cannot be undone."), because the Administrator Dashboard's event card is held byte for byte by a taken suite.
7. **A PDF that needs a password keeps today's sentence**, which is true for it ("That PDF is password protected, so an Administrator could not open it..."); protection the check cannot read gets a second sentence of its own in all three places that upload a PDF: the Institution Dashboard, the Sponsor Dashboard's agreement and the Sponsor Report's attachment (`class-wpcpm-sponsor-report-files.php`, a third reader of the scan's slugs the brief did not name).
8. **Revisions proved:** `/R 3` (RC4, 40-bit and 128-bit keys) and `/R 4` (AES-128), each with a real fixture written by Apple's PDFKit and CoreGraphics. `/R 2`, `/R 5` and `/R 6` have no real fixture (neither writer produces them) and stay refused as unread.
9. **SPA-01: both rules stay, on purpose.** Approving a public application never takes over an existing account (`WPCPM_Sponsor_Approval`: whoever sent the form is not known to hold it); Create account on the No account view is an Administrator's press on an Approved record and attaches the account at the record's address knowingly (`WPCPM_Sponsors::provision()`: attached, and invited if it never was). The row's Ready line says what the press does to that account, and the link names its sponsor for a screen reader (Task 6, step 2). **Create account's question is part two's (SPA-14):** once `bin/test-handlers.php` is free, it is one call to `ask_first()` in `handle_provision()`, and the existing link works through the question page, since `ask_first()` reads the link's nonce from its address and the page posts the address's fields, nonce and all, again (ruling 3); a form per row now would be machinery on a wp-admin screen that is to leave (the controller's ruling of 3 December).
10. **Take it out of force keeps its plain button** when it gains a question; the primary one stays the reinstatement's.
11. **Draft a report keeps its bare name.** `bin/test-administrators-dashboard.php` (taken) holds the wp-admin draft form by its digest ("off, and on the Sponsors screen's Reports tab ..., the draft form is today's, byte for byte"); the name turned it red, so it waits for part two with SPA-19's rest.
12. **Open on the Administrator Dashboard is named on the Sponsors queue tab's three lists** (posts, offers, events), where it repeats on every row; `render_dashboard_link()`'s new last argument is optional, so its other callers, the Institutions screen's (taken) among them, print as today.
13. **The level radios' group carries the question's own id**, so the problem summary's link to the question lands on the group; the label takes `-label`.
14. **The duplicate checks ask the database for the address only** (accepted by the controller on 3 December 2026). The name cannot be asked so: the sponsor's sits inside the stored answers, and the institution's is compared lowercased and trimmed. It is compared on the oldest fifty open applications, the queue's own window, so a duplicate flagged is one a manager sees beside it; the address is checked whatever the queue holds. The flag is a note for the manager, never a hold.
15. **The Posts card's read once a request is not built** (accepted by the controller on 3 December 2026), so SDB-33 is not in this release. A memo that lives for the request goes stale when a post changes in the same process (the cap's own count on a bulk edit, and every suite that draws the card after a change), and clearing it needs hooks on post and meta writes in `init()`. Left for part two, with SDB-33's dashboard half.
16. **The sponsor queue counts to 200** (`COUNT_MAX`, the Institutions screen's number), and past it says "200+" and "more than 200".

## Files at a glance

| File | What it is responsible for | Task |
| --- | --- | --- |
| `includes/class-wpcpm-request.php` | `CONFIRMED`, `confirmed()`, `ask_first()` (the first nonce from the form, then the address), `question_page()`: the server's question | 1 |
| `assets/js/forms.js` | `markConfirmed()`: the mark a yes leaves on its form | 1 |
| `includes/modules/class-wpcpm-sponsor-application.php` | Delete for good asks on the server; its question in one method | 1 |
| `assets/js/calendar.js`, `includes/modules/class-wpcpm-call-calendar.php` | The select stays on the slots' zone and names it, a raw offset as its own option; the hint's one button saves the device's | 2 |
| `includes/class-wpcpm-pdf-check.php` | `protection()`: the standard handler's empty user password, revisions 3 and 4, AESV2 alone at /V 4; `REFUSE_UNREAD`; walks bounded by `WALK_MAX_STEPS` (`last_at()`, `escaped_name()`) | 3 |
| `includes/modules/class-wpcpm-institution-panel.php`, `class-wpcpm-sponsor-agreement.php`, `class-wpcpm-sponsor-report-files.php` | The unreadable protection's sentence; the panel's withdraw words for the handler | 3, 5 |
| `bin/fixtures/pdf/` (new) | The Swift script and seven PDFs Apple's writers made | 3 |
| `includes/modules/class-wpcpm-semester-report-screen.php` | Approve in the editor's form, saving first; both presses ask; the picker's label; core's button | 4 |
| `includes/modules/class-wpcpm-institution-agreement.php` | Withdraw asks on the server | 5 |
| `includes/modules/class-wpcpm-sponsor-event-queue.php` | Both cancels ask on the server | 5 |
| `includes/modules/class-wpcpm-sponsors.php` | Void and Remove ask and name; Take it out of force asks; the agreement buttons and queue links name; Attach account's label; the seed heading; a shared offer's empty counts | 5, 6 |
| `includes/modules/class-wpcpm-sponsor-agreement.php` | `revoke_question()`, with no account to email too; Take it out of force asks | 6 |
| `includes/class-wpcpm-return.php` | `render_dashboard_link()` names an item for a screen reader | 6 |
| `includes/modules/class-wpcpm-institution-people.php` | The members block's Remove, Leave and Re-add name the member | 6 |
| `includes/modules/class-wpcpm-sponsors-table.php` | The Ready line for an address with an account; Create account names its sponsor | 6 |
| `includes/tools/class-wpcpm-handbook.php` | The Need help? question box's label | 7 |
| `includes/modules/class-wpcpm-sponsor-application.php` | The level and logo groups | 7 |
| `class-wpcpm-sponsor-mentors.php`, `-sponsor-offers.php`, `-sponsor-posts.php` | Repeated buttons name their item; the photo's empty alt | 7 |
| `assets/css/sponsor.css` | Message edges and the row action in logical properties | 7 |
| `class-wpcpm-sponsor-application.php`, `-institution-application.php` | The queue's bounded reads; the duplicate check asks for the address | 8 |
| `docs/sections/11-student-booking.md`, `30-admin-wpadmin.md`, `50-institution-dashboard.md`, `64-admin-steps-sponsors.md` | The guides | 9 |

New suites: `bin/test-confirm.php`, `bin/test-call-zone.php` (with `bin/js/calendar-zone.js`). Free suites changed: `test-forms-js.php` (through `bin/js/forms-harness/scenarios.js`), `test-submit-guard.php`, `test-sponsor-application.php`, `test-pdf-check.php`, `test-institution-panel.php`, `test-sponsor-agreement.php`, `test-institution-agreement.php`, `test-sponsor-report.php`, `test-semester-report.php`, `test-sponsor-event-queue.php`, `test-sponsors-screen.php`, `test-sponsors-accounts.php`, `test-handbook.php`, `test-return.php`, `test-institution-people.php`, `test-sponsor-cards.php`, `test-sponsor-offers.php`, `test-sponsor-posts.php`, `test-sponsors-dashboard.php`, `test-institution-application.php`; `test-call-zone.php` and `bin/js/calendar-zone.js` (new in Task 2) gain the raw offset. No taken suite is changed, and no shared stand-in in `bin/stubs/`.

## The checks every task ends with

Run from the plugin root, after the task's own suites pass:

```bash
for f in bin/test-*.php; do php "$f" >/dev/null 2>&1 || echo "FAIL $f"; done; echo battery done
php bin/check-references.php | tail -1
php bin/check-spelling.php | tail -1
PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH" php bin/check-dead-annotations.php | grep -v '^  '
php bin/check-temp-litter.php | tail -2
PATH="$HOME/Projects/wpcredits-release/local-bin:$PATH" bash bin/check-standards.sh 2>&1 | tail -1
php bin/test-fixtures.php | tail -1
```

and `php bin/build-docs.php` when a task changes `docs/`. Expected: `battery done` and no `FAIL` line; references ending `- all resolve`; spelling ending `US English throughout.`; the dead-annotations count no higher than main's (`921 annotations, 3 dead.` at main: two in `class-wpcpm-dashboards.php`, one in the registration form, all in taken files, not this plan's to fix); the temp-litter check saying every script exited 0 (it names what another program made while it ran: run it again, as its header says); the standards line no higher in warnings than main's (`172 warnings, no errors.` at main) and no ` ERROR ` line; and `ALL PASS`. The battery takes about five minutes on this machine.

The proved runs quoted below were made on the scratch branch `plan-scan-r2` from main at `218b1aa5` (plugin 1.123.111), on PHP 8.5.12 with node 26.13.1; each task names its scratch commits, and the code it gives is the code of those commits. Only the lines that matter are kept. A step 4b or 8b is typed after the task's earlier steps, on top of them, and its hunks replace the lines they show; the failing runs a task quotes were replayed with its suites as they end, so they include that step's checks.

---

## Before Task 1: the branch and the baseline

- [ ] **Step 1: Branch from main** in a worktree of its own (superpowers:using-git-worktrees; never enter another session's worktree):

```bash
cd ~/GitHub/wpcredits-program-manager
git worktree add .worktrees/scan-r2 -b release/scan-release-2-part-one main
cd .worktrees/scan-r2
```

- [ ] **Step 2: Start from a main that passes.** The checks every task ends with, on main at `218b1aa5` as proved:

```text
battery done
240 classes, 29803 references checked, 123 form handlers scanned - all resolve
244 PHP files, 11 blocks, 4 track seeds, 35 fixture and tooling files, the guides and the readme: US English throughout.
921 annotations, 3 dead.
ALL PASS
172 warnings, no errors.
```

The three dead annotations are main's own (`includes/class-wpcpm-dashboards.php:542` and `:566`, `includes/modules/class-wpcpm-student-registration-form.php:1334`), in taken files: recorded, not fixed. If main has moved, take its numbers as the baseline instead and say so. The reference check scans 124 form handlers at the end of this plan where main has 123: no handler is added; `handle_approve()` gains a `check_admin_referer()` of its own (Task 4), and the check counts a function that calls it as a handler.

- [ ] **Step 3: Check that this plan names nobody**

```bash
grep -n -e $'\xe2\x80\x94' -e $'\xe2\x80\x93' docs/plans/2026-12-03-scan-release-2-part-one.md || echo clean
php -r 'require "bin/refused-strings.php"; var_dump( wpcpm_refused_found( file_get_contents( "docs/plans/2026-12-03-scan-release-2-part-one.md" ) ) );'
php bin/test-fixtures.php | tail -1
```

Expected: `clean`, `array(0) {}` and `ALL PASS`.

---

### Task 1: A question the server can ask (shared mechanism)

Findings: SPA-26, and the base of IDB-03 and INS-29. Scope **M**. Applied in this task to one handler, the sponsor application's Delete for good (SPA-26, INS-29), which proves it end to end; Tasks 4 to 6 apply it to the rest. Scratch commits: `e74245df` (first form), `81034f2b` (the redesign onto `WPCPM_Request`, ruling 1), `759f91a1` and the `ask_first()` hunk of `807f227d` (a link's fields, ruling 3).

**Files:**
- Modify: `includes/class-wpcpm-request.php` (a section at the class's end)
- Modify: `assets/js/forms.js` (`CONFIRMED_FIELD`, `markConfirmed()`, two lines of `askConfirm()`, one item of the header's list)
- Modify: `includes/modules/class-wpcpm-sponsor-application.php` (`purge_question()`, `handle_purge()`, the Delete for good form)
- Create: `bin/test-confirm.php`
- Test: `bin/js/forms-harness/scenarios.js` (five scenarios, run by `bin/test-forms-js.php`), `bin/test-sponsor-application.php`

**Interfaces:**
- Produces: `WPCPM_Request::CONFIRMED = 'wpcpm_confirmed'`, `CONFIRMED_VALUE = '1'`; `confirmed(): bool`; `ask_first( array $args ): void` (`question`, `button`, `nonce_action` required; `nonce_name` default `_wpnonce`; `back` default the referer, else `admin_url()`; `to` default `admin-post.php`); `question_page( array $args, array $posted ): string`.
- `forms.js`: on a yes to a marked question, one hidden `wpcpm_confirmed` of `1` in the form that posts (the `form` attribute's form when the button names one); nothing on a No or on a press with no question.
- Consumes: `wp_verify_nonce()`, `wp_nonce_ays()`, `wp_die()`, `wp_get_referer()`.

**The words:**

| Where | Words |
| --- | --- |
| The page's title and heading | `Check before you go on` |
| The link back | `Go back without changing anything` |
| Delete for good's button on the page | `Delete for good` |
| Its question | today's two sentences, now one method's (`purge_question()`) |

- [ ] **Step 1: Write the failing checks**

The new suite, `bin/test-confirm.php`, as it ran:

```php
<?php
/**
 * The question a press asks before it acts, asked by the server when the script did not (Scan release 2).
 *
 * `WPCPM_Request::ask_first()` lets a request through when it posts the mark forms.js adds on a yes, and
 * otherwise draws the question on a page of its own: the question, one button that posts the first
 * request again with the mark, and a link back. These checks read that page, that the first request's
 * nonce is checked before it is drawn, and that the script adds the field this class reads.
 *
 * Run from the plugin root:  php bin/test-confirm.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $text ) {
	return trim( (string) $text );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
}
function admin_url( $path = '' ) {
	return 'https://admin.example.test/wp-admin/' . $path;
}
function wp_get_referer() {
	return $GLOBALS['referer'];
}
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce-' . $action === (string) $nonce ? 1 : false;
}
function wp_nonce_ays( $action ) {
	throw new Exception( 'ays: ' . $action );
}
function wp_die( $message = '', $title = '', $args = array() ) {
	$GLOBALS['died'] = array( 'message' => $message, 'title' => $title, 'args' => $args );
	throw new Exception( 'wp_die' );
}

require_once dirname( __DIR__ ) . '/includes/class-wpcpm-request.php';

$fail = 0;
function ck( $l, $a, $e ) {
	global $fail; $ok = $a === $e; if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n"; }
}

/** Run ask_first() over a posted request: 'through', 'asked' with the page, or 'ays' with its action. */
function press( array $post, array $args ) {
	$_POST             = $post;
	$GLOBALS['died']   = null;

	try {
		WPCPM_Request::ask_first( $args );
	} catch ( Exception $e ) {
		return 0 === strpos( $e->getMessage(), 'ays: ' ) ? array( 'ays', substr( $e->getMessage(), 5 ) ) : array( 'asked', $GLOBALS['died'] );
	}

	return array( 'through', null );
}

$GLOBALS['referer'] = 'https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue';

$args = array(
	'question'     => 'Delete the application from Example Studio for good? This cannot be undone.',
	'button'       => 'Delete for good',
	'nonce_action' => 'wpcpm_sapp_purge_42',
);
$first = array(
	'action'           => 'wpcpm_sapp_purge',
	'wpcpm_app'        => '42',
	'_wpnonce'         => 'nonce-wpcpm_sapp_purge_42',
	'_wp_http_referer' => '/wp-admin/admin.php?page=wpcpm-sponsors',
	'wpcpm_note'       => "Line one\nAda\\'s \"note\" <b>",
	'wpcpm_ids'        => array( '7', '9' ),
	'wpcpm_map'        => array( 'a' => 'x' ),
);

ck( 'the field forms.js adds and this class reads is one name', WPCPM_Request::CONFIRMED, 'wpcpm_confirmed' );

$through = press( array_merge( $first, array( WPCPM_Request::CONFIRMED => '1' ) ), $args );
ck( 'with the mark posted the handler goes on, and nothing is drawn', $through, array( 'through', null ) );

ck( 'a mark of any other value is no yes', press( array_merge( $first, array( WPCPM_Request::CONFIRMED => 'yes' ) ), $args )[0], 'asked' );

$asked = press( $first, $args );
ck( 'without it the question is drawn on a page of its own, and the handler stops there', $asked[0], 'asked' );
ck( 'as a page that answers 200, with no back link of WordPress\'s own', $asked[1]['args'], array( 'response' => 200, 'back_link' => false ) );
ck( 'its title says what the page is for', $asked[1]['title'], 'Check before you go on' );

$page = (string) $asked[1]['message'];
ck( 'the page asks the question in its words, escaped', false !== strpos( $page, '<h1>Check before you go on</h1><p>Delete the application from Example Studio for good? This cannot be undone.</p>' ), true );
ck( 'one button names the act', 1 === substr_count( $page, '<button' ) && false !== strpos( $page, '<button type="submit" class="button button-primary">Delete for good</button>' ), true );
ck( 'and posts to admin-post.php', false !== strpos( $page, '<form method="post" action="https://admin.example.test/wp-admin/admin-post.php">' ), true );
ck( 'every field of the first request is posted again, its nonce and its referer field included', array(
	false !== strpos( $page, '<input type="hidden" name="action" value="wpcpm_sapp_purge" />' ),
	false !== strpos( $page, '<input type="hidden" name="wpcpm_app" value="42" />' ),
	false !== strpos( $page, '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_sapp_purge_42" />' ),
	false !== strpos( $page, '<input type="hidden" name="_wp_http_referer" value="/wp-admin/admin.php?page=wpcpm-sponsors" />' ),
), array( true, true, true, true ) );
ck( 'a typed note comes back as it was typed, unslashed once and escaped, its line break kept', false !== strpos( $page, '<input type="hidden" name="wpcpm_note" value="Line one' . "\n" . 'Ada&#039;s &quot;note&quot; &lt;b&gt;" />' ), true );
ck( 'a list and a map come back under their names with their keys', array(
	false !== strpos( $page, 'name="wpcpm_ids[0]" value="7"' ),
	false !== strpos( $page, 'name="wpcpm_ids[1]" value="9"' ),
	false !== strpos( $page, 'name="wpcpm_map[a]" value="x"' ),
), array( true, true, true ) );
ck( 'with the mark, once', 1 === substr_count( $page, 'name="wpcpm_confirmed"' ) && false !== strpos( $page, '<input type="hidden" name="wpcpm_confirmed" value="1" />' ), true );
ck( 'and a link back to the page the press came from, which changes nothing', false !== strpos( $page, '<a href="https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&amp;tab=queue">Go back without changing anything</a>' ), true );

$_GET  = array( 'action' => 'wpcpm_sponsor_provision', 'wpcpm_sponsor' => 'recSPONSOR0000001' );
$link  = press( array( '_wpnonce' => 'nonce-wpcpm_sapp_purge_42' ), $args );
$_GET  = array();
ck( 'a press from a link has its address\'s fields posted again too, beside the form\'s', array(
	false !== strpos( (string) $link[1]['message'], '<input type="hidden" name="action" value="wpcpm_sponsor_provision" />' ),
	false !== strpos( (string) $link[1]['message'], '<input type="hidden" name="wpcpm_sponsor" value="recSPONSOR0000001" />' ),
), array( true, true ) );

$stale = press( array_merge( $first, array( '_wpnonce' => 'nonce-something-else' ) ), $args );
ck( 'a first request whose nonce fails is refused by WordPress\'s own screen, and no question is drawn', array( $stale, $GLOBALS['died'] ), array( array( 'ays', 'wpcpm_sapp_purge_42' ), null ) );

$own_name = press( array( 'wpcpm_nonce' => 'nonce-wpcpm_card' ), array( 'question' => 'Q?', 'button' => 'Go', 'nonce_action' => 'wpcpm_card', 'nonce_name' => 'wpcpm_nonce' ) );
ck( 'a handler whose nonce has a field name of its own names it, and is asked', $own_name[0], 'asked' );

$given = press( $first, array_merge( $args, array( 'back' => 'https://dashboard.example.test/institution/?view=agreement', 'to' => 'https://dashboard.example.test/wp-admin/admin-post.php' ) ) );
ck( 'the link back and the form\'s address can be the handler\'s own', array(
	false !== strpos( (string) $given[1]['message'], 'action="https://dashboard.example.test/wp-admin/admin-post.php"' ),
	false !== strpos( (string) $given[1]['message'], 'href="https://dashboard.example.test/institution/?view=agreement"' ),
), array( true, true ) );

$GLOBALS['referer'] = false;
$no_referer = press( $first, $args );
ck( 'with no page to go back to, the link goes to the dashboard of wp-admin', false !== strpos( (string) $no_referer[1]['message'], 'href="https://admin.example.test/wp-admin/"' ), true );

$hostile = WPCPM_Request::question_page( array( 'question' => 'Delete <script>x</script>?', 'button' => '"Go"', 'back' => 'https://admin.example.test/"x' ), array( 'a"b' => 'c' ) );
ck( 'the question, the button, a field\'s name and the link are escaped', array(
	false !== strpos( $hostile, 'Delete &lt;script&gt;x&lt;/script&gt;?' ),
	false !== strpos( $hostile, '>&quot;Go&quot;</button>' ),
	false !== strpos( $hostile, 'name="a&quot;b"' ),
	false !== strpos( $hostile, 'href="https://admin.example.test/&quot;x"' ),
), array( true, true, true, true ) );

$script = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/forms.js' );
ck( 'assets/js/forms.js adds the same field this class reads', 1 === preg_match( "/var CONFIRMED_FIELD = '" . preg_quote( WPCPM_Request::CONFIRMED, '/' ) . "';/", $script ), true );

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
```

The five scenarios added to `bin/js/forms-harness/scenarios.js`, and Delete for good's checks in `bin/test-sponsor-application.php`:

```diff
diff --git a/bin/js/forms-harness/scenarios.js b/bin/js/forms-harness/scenarios.js
index 7589f82d..dd8207fc 100644
--- a/bin/js/forms-harness/scenarios.js
+++ b/bin/js/forms-harness/scenarios.js
@@ -1312,5 +1312,76 @@ scenario(
 	}
 );
 
+/* ---- The mark a yes leaves on the form, for the server's own question (Scan release 2). ---- */
+
+// What a form will post as the mark: the values of its inputs named wpcpm_confirmed, in order.
+const marks = ( form ) => form.querySelectorAll( 'input[name="wpcpm_confirmed"]' ).map( ( input ) => [ input.getAttribute( 'type' ), input.getAttribute( 'value' ) ] );
+
+scenario( 'a yes to the question adds the mark the server reads, a hidden wpcpm_confirmed of 1', { prevented: false, marks: [ [ 'hidden', '1' ] ] }, () => {
+	const form = mk( 'form', { 'data-wpcpm-once': '', 'data-wpcpm-busy': 'Deleting' } );
+	const button = mk( 'button', { type: 'submit', 'data-wpcpm-confirm': 'Delete for good?' } );
+
+	form.add( button );
+	load( FORMS );
+
+	return { prevented: submit( form, button ).defaultPrevented, marks: marks( form ) };
+} );
+
+scenario( 'a No adds no mark, and posts nothing', { prevented: true, marks: [] }, () => {
+	const form = mk( 'form', { 'data-wpcpm-confirm': 'Delete for good?' } );
+	const button = mk( 'button', { type: 'submit' } );
+
+	form.add( button );
+
+	const { state } = load( FORMS );
+
+	state.answer = false;
+
+	return { prevented: submit( form, button ).defaultPrevented, marks: marks( form ) };
+} );
+
+scenario( 'a press with no question adds no mark: the server asks for it', { asked: 0, marks: [] }, () => {
+	const form = mk( 'form', {} );
+	const pause = mk( 'button', { type: 'submit', name: 'wpcpm_state', value: 'paused' } );
+	const end = mk( 'button', { type: 'submit', name: 'wpcpm_state', value: 'ended', 'data-wpcpm-confirm': 'End this offer for good?' } );
+
+	form.add( pause, end );
+
+	const { log } = load( FORMS );
+
+	submit( form, pause );
+
+	return { asked: log.confirms.length, marks: marks( form ) };
+} );
+
+scenario( 'a form answered yes twice, as after a No and a second press, holds one mark', { asked: 3, marks: [ [ 'hidden', '1' ] ] }, () => {
+	const form = mk( 'form', { 'data-wpcpm-confirm': 'Remove?' } );
+	const button = mk( 'button', { type: 'submit' } );
+
+	form.add( button );
+
+	const { log, state } = load( FORMS );
+
+	state.answer = false;
+	submit( form, button );
+	state.answer = true;
+	submit( form, button );
+	submit( form, button );
+
+	return { asked: log.confirms.length, marks: marks( form ) };
+} );
+
+scenario( 'a marked button outside its form, by the form attribute, leaves the mark in the form it posts', { marks: [ [ 'hidden', '1' ] ], outside: 0 }, () => {
+	const form = mk( 'form', { id: 'wpcpm-not-renewal', 'data-wpcpm-confirm': 'Say that no report is owed?' } );
+	const wrap = mk( 'div', {} );
+	const button = mk( 'button', { type: 'submit', form: 'wpcpm-not-renewal' } );
+
+	wrap.add( button );
+	load( FORMS );
+	submit( form, button );
+
+	return { marks: marks( form ), outside: wrap.querySelectorAll( 'input[name="wpcpm_confirmed"]' ).length };
+} );
+
 console.log( '\n' + ran + ' scenarios, ' + failed + ' differ' );
 process.exit( failed ? 1 : 0 );
diff --git a/bin/test-sponsor-application.php b/bin/test-sponsor-application.php
index aa1462c9..3b65566f 100644
--- a/bin/test-sponsor-application.php
+++ b/bin/test-sponsor-application.php
@@ -193,6 +193,8 @@ function add_query_arg( ...$args ) {
 }
 function wp_safe_redirect( $to ) { throw new Exception( 'redirect: ' . $to ); }
 function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die: ' . $m ); }
+function wp_nonce_ays( $action ) { throw new Exception( 'wp_die: ays ' . $action ); }
+function wp_get_referer() { return 'https://example.test/wp-admin/admin.php?page=wpcpm-sponsors&tab=queue'; }
 
 function wp_hash( $data, $scheme = 'auth' ) { return md5( 'test-salt|' . (string) $data ); }
 function wp_create_nonce( $action = -1 ) { return 'nonce-' . $action; }
@@ -2404,7 +2406,19 @@ $id   = seed_application( array(), true );
 $ids  = WPCPM_Sponsor_Application::logos_of( $id );
 ck( 'an open application cannot be deleted by hand', array( flashed( decide( 'handle_purge', $id ) ), null !== get_post( $id ) ), array( 'sapp-state', true ) );
 decide( 'handle_reject', $id );
-$purged = decide( 'handle_purge', $id );
+// Scan release 2 (SPA-26): with scripts off the press posts no mark, and the server asks first.
+$company = WPCPM_Sponsor_Application::name_of_post( get_post( $id ) );
+$asked   = decide( 'handle_purge', $id, array( '_wpnonce' => wp_create_nonce( WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id ) ) );
+ck( 'Delete for good with no mark posted deletes nothing and asks on a page of its own, naming the company', array( null !== get_post( $id ), flashed( $asked ), false !== strpos( $asked['died'], '<p>Delete the application from ' . esc_html( $company ) . ' for good? Every answer on it goes and its logo files go with it; only its reference and the date are kept. This cannot be undone.</p>' ) ), array( true, '', true ) );
+ck( 'its one button is Delete for good, and it posts the application and its nonce again with the mark', array(
+	false !== strpos( $asked['died'], '>Delete for good</button>' ),
+	false !== strpos( $asked['died'], 'name="' . WPCPM_Sponsor_Application::FIELD_APPLICATION . '" value="' . $id . '"' ),
+	false !== strpos( $asked['died'], 'name="_wpnonce" value="' . wp_create_nonce( WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id ) . '"' ),
+	false !== strpos( $asked['died'], 'name="wpcpm_confirmed" value="1"' ),
+), array( true, true, true, true ) );
+$stale = decide( 'handle_purge', $id, array( '_wpnonce' => 'nonce-something-else' ) );
+ck( 'a first press whose nonce fails draws no question', array( $stale['died'], null !== get_post( $id ) ), array( 'ays ' . WPCPM_Sponsor_Application::ACTION_PURGE . '_' . $id, true ) );
+$purged = decide( 'handle_purge', $id, array( WPCPM_Request::CONFIRMED => '1' ) );
 ck( 'a rejected one goes for good, with both logo files', array( flashed( $purged ), get_post( $id ), $GLOBALS['deleted_attachments'] ), array( 'sapp-purged', null, array( $ids['colour'], $ids['white'] ) ) );
 $log = WPCPM_Sponsor_Application::application_log();
 ck( 'and one log row says what happened: the reference, the state, by hand, and who', array( count( $log ), $log[0]['reference'], $log[0]['state'], $log[0]['days'], $log[0]['actor'], isset( $log[0]['email'] ) ), array( 1, sprintf( 'SAPP-2026-%04d', $id ), 'rejected', 0, 3, false ) );
@@ -2412,7 +2426,7 @@ ck( 'and one log row says what happened: the reference, the state, by hand, and
 $GLOBALS['deleted_attachments'] = array();
 $id = seed_application( array( 'Company Name' => 'Approved Co' ), true );
 update_post_meta( $id, WPCPM_Sponsor_Application::META_STATE, WPCPM_Sponsor_Application::STATE_APPROVED );
-$kept = decide( 'handle_purge', $id );
+$kept = decide( 'handle_purge', $id, array( WPCPM_Request::CONFIRMED => '1' ) );
 ck( 'an approved application goes, and its attachments stay: they are the sponsor\'s logo now', array( get_post( $id ), $GLOBALS['deleted_attachments'] ), array( null, array() ) );
 // Minor 3 of the S5 review: one sentence said the files went whatever the state was.
 ck( 'and the sentence says the files stayed, where the other says they went', array( flashed( $kept ), false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-purged-kept'][1], 'stay in the Media Library as the sponsor\'s logo' ), false !== strpos( WPCPM_Sponsor_Application::manager_messages()['sapp-purged'][1], 'its logo files went with it' ) ), array( 'sapp-purged-kept', true, true ) );
```

- [ ] **Step 2: Run them to verify they fail** (replayed in the fix round: this task's suites, the fix round's `bin/test-confirm.php` among them, against main's `class-wpcpm-request.php`, `forms.js` and `class-wpcpm-sponsor-application.php`)

```text
$ php bin/test-confirm.php
PHP Fatal error:  Uncaught Error: Undefined constant WPCPM_Request::CONFIRMED in .../bin/test-confirm.php:100
$ php bin/test-forms-js.php | grep -v '^ok'
FAIL a yes to the question adds the mark the server reads, a hidden wpcpm_confirmed of 1
FAIL a form answered yes twice, as after a No and a second press, holds one mark
FAIL a marked button outside its form, by the form attribute, leaves the mark in the form it posts
     73 scenarios, 3 differ
$ php bin/test-sponsor-application.php | grep -E '^FAIL|Fatal'
FAIL Delete for good with no mark posted deletes nothing and asks on a page of its own, naming the company
FAIL its one button is Delete for good, and it posts the application and its nonce again with the mark
FAIL a first press whose nonce fails draws no question
PHP Fatal error:  Uncaught Error: Undefined constant WPCPM_Request::CONFIRMED in .../bin/test-sponsor-application.php:2421
```

(The first run was made with the methods on `WPCPM_Confirm`, before ruling 1; on the release branch the suite's first line requires `class-wpcpm-request.php` and fails at its first `WPCPM_Request::CONFIRMED`. The link check of ruling 3 was proved failing on its own against the request class of `74fe25c1`: `FAIL a press from a link has its address's fields posted again too, beside the form's`.)

- [ ] **Step 3: The question, the mark and Delete for good**

```diff
diff --git a/assets/js/forms.js b/assets/js/forms.js
index 79afe106..42d80858 100644
--- a/assets/js/forms.js
+++ b/assets/js/forms.js
@@ -39,14 +39,22 @@
  *   The institution combo sets its select and sends no `change`, so the
  *   select is read again after a click, a key or a blur in the form as well as on `change`;
  * - `data-wpcpm-confirm` on a form or on a submit control is a question asked with
- *   `window.confirm()` before the form posts, and a No posts nothing. It is read for any form on
- *   the page when that form is submitted, including one inserted after the page loaded;
+ *   `window.confirm()` before the form posts, and a No posts nothing. A yes adds the hidden field
+ *   `wpcpm_confirmed` to the form, so a handler guarded by `WPCPM_Request::ask_first()` does not ask
+ *   again on a page of its own (Scan release 2). It is read for any form on the page when that form
+ *   is submitted, including one inserted after the page loaded;
  * - `.wpcpm-errors`, a refused form's error summary, or else `data-wpcpm-card-message`, the outcome
  *   a card's handler left in its card, takes the focus when the page loads (1.123.58).
  */
 ( function () {
 	'use strict';
 
+	/*
+	 * The field a yes adds to its form: `WPCPM_Request::CONFIRMED`, the one name the server reads
+	 * (bin/test-confirm.php pins the two together).
+	 */
+	var CONFIRMED_FIELD = 'wpcpm_confirmed';
+
 	function ready( fn ) {
 		if ( 'loading' !== document.readyState ) {
 			fn();
@@ -537,7 +545,35 @@
 
 		if ( question && ! window.confirm( question ) ) {
 			event.preventDefault();
+			return;
+		}
+
+		if ( question ) {
+			markConfirmed( form );
+		}
+	}
+
+	/**
+	 * Leave the mark of a yes on the form, so the server does not ask again (Scan release 2): a hidden
+	 * `CONFIRMED_FIELD` of 1, added once. A handler that guards its press with `WPCPM_Request::ask_first()`
+	 * goes on when the mark is posted and asks on a page of its own when it is not, which is what a
+	 * press with scripts off gets. The mark is a yes, never a permission: the handler's capability and
+	 * nonce still decide.
+	 *
+	 * @param {HTMLFormElement} form The form the yes was for.
+	 */
+	function markConfirmed( form ) {
+		var input;
+
+		if ( form.querySelector( 'input[name="' + CONFIRMED_FIELD + '"]' ) ) {
+			return;
 		}
+
+		input = document.createElement( 'input' );
+		input.setAttribute( 'type', 'hidden' );
+		input.setAttribute( 'name', CONFIRMED_FIELD );
+		input.setAttribute( 'value', '1' );
+		form.appendChild( input );
 	}
 
 	/**
diff --git a/includes/class-wpcpm-request.php b/includes/class-wpcpm-request.php
index c9484503..2491fb6f 100644
--- a/includes/class-wpcpm-request.php
+++ b/includes/class-wpcpm-request.php
@@ -503,4 +503,177 @@ class WPCPM_Request {
 		// array_keys() hands back a key of decimal digits alone as an integer, so each is cast back to the string that was posted.
 		return array_map( 'strval', array_keys( $values ) );
 	}
+
+	/*
+	 * A question the server can ask (Scan release 2, SPA-26)
+	 * --------------------------------------------------------------------
+	 *
+	 * A press that cannot be taken back carries its question in `data-wpcpm-confirm`, and
+	 * assets/js/forms.js asks it with `window.confirm()` before the form posts. With the script not
+	 * loaded (scripts off, a script that failed, a page cached without it) nothing asked, and the press
+	 * acted at once. Now forms.js, on a yes, adds the hidden field `CONFIRMED` to the form before it
+	 * posts, and the handler of a guarded press calls `ask_first()` once its own checks have passed:
+	 *
+	 * - with the mark posted, `ask_first()` returns and the handler goes on, as it did before;
+	 * - without it, `ask_first()` checks the first request's nonce, then prints the question on a page
+	 *   of its own, the way WordPress asks "Do you really want to log out?": the question in words that
+	 *   name the thing, one button that names the act and posts every field of the first request again
+	 *   with the mark, and a link back. Nothing is done. The second request comes back to the same
+	 *   handler, which checks its capability, its nonce and its state as always, and this time
+	 *   `ask_first()` lets it through.
+	 *
+	 * **The mark is error prevention, not a permission.** Anybody can post it, so it proves only that
+	 * somebody said yes to a question, never that they may do the thing. The capability and the nonce
+	 * stay the guards, checked by the handler before `ask_first()` and again on the second request; a
+	 * handler never skips either because the mark is there. A file input is not posted again, so a
+	 * press that carries a file is not one to guard this way.
+	 *
+	 * Here rather than in a class of its own: the loader and uninstall.php keep one class list each,
+	 * held in step by bin/test-roles.php, and this class is on both. The field's name is written twice,
+	 * here and as `CONFIRMED_FIELD` in assets/js/forms.js: the script is registered in nine places,
+	 * several of them in files another release holds, so neither a localized value nor a data attribute
+	 * on every marked form could carry it. bin/test-confirm.php reads the script and pins the two to the
+	 * same name.
+	 */
+
+
+	/**
+	 * The hidden field forms.js adds on a yes to a press's question, and the question page posts (Scan release 2).
+	 */
+	const CONFIRMED = 'wpcpm_confirmed';
+
+	/**
+	 * Its value.
+	 */
+	const CONFIRMED_VALUE = '1';
+
+	/**
+	 * Whether this request says yes to its question: the mark is posted.
+	 *
+	 * @return bool
+	 */
+	public static function confirmed() {
+		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller has checked its nonce; the mark is a yes, never a permission.
+		return isset( $_POST[ self::CONFIRMED ] ) && self::CONFIRMED_VALUE === sanitize_key( wp_unslash( $_POST[ self::CONFIRMED ] ) );
+	}
+
+	/**
+	 * Go on when the mark is posted; else ask on a page of its own, and stop.
+	 *
+	 * Called by a handler after its capability, its nonce and its state are checked, and before it
+	 * acts. `$args`:
+	 * - `question` (required): the question, naming the thing and whom it reaches;
+	 * - `button` (required): the act, as the button names it ("Delete for good");
+	 * - `nonce_action` (required) and `nonce_name` (default `_wpnonce`): the first request's nonce,
+	 *   checked again before the page is drawn, so the page is never drawn for a request that would
+	 *   be refused;
+	 * - `back`: where the link back goes; the page the press came from when not given;
+	 * - `to`: where the button posts; admin-post.php when not given.
+	 *
+	 * @param array $args The question and the act.
+	 */
+	public static function ask_first( array $args ) {
+		if ( self::confirmed() ) {
+			return;
+		}
+
+		$args = self::question_args( $args );
+
+		$nonce = isset( $_POST[ $args['nonce_name'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $args['nonce_name'] ] ) ) : '';
+
+		if ( ! wp_verify_nonce( $nonce, $args['nonce_action'] ) ) {
+			wp_nonce_ays( $args['nonce_action'] );
+		}
+
+		// The address's fields and the form's, as WordPress reads a request: a press from a link carries its
+		// fields in the address, and the question page posts them again in its form.
+		$posted = array_merge( (array) wp_unslash( $_GET ), (array) wp_unslash( $_POST ) );
+
+		wp_die(
+			self::question_page( $args, is_array( $posted ) ? $posted : array() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- question_page() escapes every part it prints.
+			esc_html__( 'Check before you go on', 'wpcredits-program-manager' ),
+			array(
+				'response'  => 200,
+				'back_link' => false,
+			)
+		);
+	}
+
+	/**
+	 * The question page's markup: the heading, the question, the form that posts the first request
+	 * again with the mark, and the link back.
+	 *
+	 * @param array $args   The question and the act, as `ask_first()` takes them.
+	 * @param array $posted The first request's fields, unslashed.
+	 * @return string
+	 */
+	public static function question_page( array $args, array $posted ) {
+		$args = self::question_args( $args );
+
+		unset( $posted[ self::CONFIRMED ] );
+
+		return '<h1>' . esc_html__( 'Check before you go on', 'wpcredits-program-manager' ) . '</h1>'
+			. '<p>' . esc_html( $args['question'] ) . '</p>'
+			. '<form method="post" action="' . esc_url( $args['to'] ) . '">'
+			. self::repost_fields( $posted, '' )
+			. '<input type="hidden" name="' . esc_attr( self::CONFIRMED ) . '" value="' . esc_attr( self::CONFIRMED_VALUE ) . '" />'
+			. '<p><button type="submit" class="button button-primary">' . esc_html( $args['button'] ) . '</button> '
+			. '<a href="' . esc_url( $args['back'] ) . '">' . esc_html__( 'Go back without changing anything', 'wpcredits-program-manager' ) . '</a></p>'
+			. '</form>';
+	}
+
+	/**
+	 * The arguments with their defaults.
+	 *
+	 * @param array $args As given.
+	 * @return array
+	 */
+	private static function question_args( array $args ) {
+		$args = array_merge(
+			array(
+				'question'     => '',
+				'button'       => '',
+				'nonce_action' => -1,
+				'nonce_name'   => '_wpnonce',
+				'back'         => '',
+				'to'           => '',
+			),
+			$args
+		);
+
+		if ( '' === (string) $args['back'] ) {
+			$referer      = wp_get_referer();
+			$args['back'] = false !== $referer ? $referer : admin_url();
+		}
+
+		if ( '' === (string) $args['to'] ) {
+			$args['to'] = admin_url( 'admin-post.php' );
+		}
+
+		return $args;
+	}
+
+	/**
+	 * Every posted field as a hidden input, a list or a map under its name with its keys, so the
+	 * second request posts what the first did.
+	 *
+	 * @param array  $values The fields.
+	 * @param string $prefix The name they sit under, '' at the top.
+	 * @return string
+	 */
+	private static function repost_fields( array $values, $prefix ) {
+		$out = '';
+
+		foreach ( $values as $key => $value ) {
+			$name = '' === $prefix ? (string) $key : $prefix . '[' . $key . ']';
+
+			if ( is_array( $value ) ) {
+				$out .= self::repost_fields( $value, $name );
+			} elseif ( is_scalar( $value ) ) {
+				$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
+			}
+		}
+
+		return $out;
+	}
 }
diff --git a/includes/modules/class-wpcpm-sponsor-application.php b/includes/modules/class-wpcpm-sponsor-application.php
index 08ed14b8..98c295b8 100644
--- a/includes/modules/class-wpcpm-sponsor-application.php
+++ b/includes/modules/class-wpcpm-sponsor-application.php
@@ -3860,6 +3860,33 @@ class WPCPM_Sponsor_Application {
 		self::leave( 'sapp-reopened' );
 	}
 
+	/**
+	 * Delete for good's question, for its form and for the server's own page alike.
+	 *
+	 * Two sentences, chosen by the state: `forget()` deletes the logo files of an application nobody
+	 * approved and leaves an approved one's, because those are the sponsor's logo in the Media Library.
+	 *
+	 * @param WP_Post $post  The application.
+	 * @param string  $state Its state.
+	 * @return string
+	 */
+	private static function purge_question( WP_Post $post, $state ) {
+		$name = self::stored_name( $post );
+		$name = '' !== $name ? $name : self::reference_of( $post );
+
+		return self::STATE_APPROVED === $state
+			? sprintf(
+				/* translators: %s: company name. */
+				__( 'Delete the application from %s for good? Every answer on it goes and only its reference and the date are kept; its logo files stay in the Media Library as the sponsor\'s logo. This cannot be undone.', 'wpcredits-program-manager' ),
+				$name
+			)
+			: sprintf(
+				/* translators: %s: company name. */
+				__( 'Delete the application from %s for good? Every answer on it goes and its logo files go with it; only its reference and the date are kept. This cannot be undone.', 'wpcredits-program-manager' ),
+				$name
+			);
+	}
+
 	/**
 	 * Delete one decided application for good, and log that it happened.
 	 *
@@ -3874,6 +3901,16 @@ class WPCPM_Sponsor_Application {
 			self::leave( 'sapp-state' );
 		}
 
+		// Scan release 2 (SPA-26): the question forms.js asks, asked here when the press came
+		// without the script's yes. The capability and the nonce `begin()` checked stay the guards.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => self::purge_question( $post, self::state_of( $post ) ),
+				'button'       => __( 'Delete for good', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_PURGE . '_' . (int) $post->ID,
+			)
+		);
+
 		// Read before the row goes, because the sentence differs by it: an approved
 		// application's attachments are the sponsor's logo and `forget()` leaves them where
 		// they are, and a flash that said they went with it would be a lie.
@@ -4219,20 +4256,7 @@ class WPCPM_Sponsor_Application {
 					'action'  => self::ACTION_PURGE,
 					'label'   => __( 'Delete for good', 'wpcredits-program-manager' ),
 					'kind'    => 'danger',
-					// Two sentences, chosen by the state: `forget()` deletes the logo files of
-					// an application nobody approved and leaves an approved one's, because
-					// those are the sponsor's logo in the Media Library.
-					'confirm' => self::STATE_APPROVED === $state
-						? sprintf(
-							/* translators: %s: company name. */
-							__( 'Delete the application from %s for good? Every answer on it goes and only its reference and the date are kept; its logo files stay in the Media Library as the sponsor\'s logo. This cannot be undone.', 'wpcredits-program-manager' ),
-							$name
-						)
-						: sprintf(
-							/* translators: %s: company name. */
-							__( 'Delete the application from %s for good? Every answer on it goes and its logo files go with it; only its reference and the date are kept. This cannot be undone.', 'wpcredits-program-manager' ),
-							$name
-						),
+					'confirm' => self::purge_question( $post, $state ),
 				)
 			);
 		}
```

`bin/test-submit-guard.php` reads the No line's shape as text (`if ( question && ! window.confirm( question ) ) {`), so `askConfirm()` keeps that line and adds `return;` and a second `if ( question )` after it, rather than the suite being changed.

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-confirm.php | tail -1
ALL PASS
$ php bin/test-forms-js.php | tail -2
     73 scenarios, 0 differ
ALL PASS
$ php bin/test-sponsor-application.php | tail -1
ALL PASS (413 checks)
$ php bin/test-submit-guard.php | tail -1
ALL PASS
$ php bin/test-roles.php | tail -1
ALL PASS
```

- [ ] **Step 4b: A press from a link is asked too (fix round of 3 December, F2).** The handlers' `check_admin_referer()` reads the nonce from the request, so a press from a link carries it in the address; `ask_first()` read the form's alone and sent such a press to WordPress's "link expired" screen. It now reads the first nonce as the handlers do, the form's first, then the address's. The mark still counts only when posted (`confirmed()`). The check of a link press now carries its nonce in the address with nothing posted, and two checks are new: a link whose nonce fails is refused, and a link whose address carries the mark is still asked. Scratch commits `12fc59f9`, `78fa5ed9` (the comment names no handler call, so `bin/check-references.php` counts no new handler).

```diff
diff --git a/bin/test-confirm.php b/bin/test-confirm.php
index 5060f5a4..2e498b76 100644
--- a/bin/test-confirm.php
+++ b/bin/test-confirm.php
@@ -128,13 +128,25 @@ ck( 'a list and a map come back under their names with their keys', array(
 ck( 'with the mark, once', 1 === substr_count( $page, 'name="wpcpm_confirmed"' ) && false !== strpos( $page, '<input type="hidden" name="wpcpm_confirmed" value="1" />' ), true );
 ck( 'and a link back to the page the press came from, which changes nothing', false !== strpos( $page, '<a href="https://admin.example.test/wp-admin/admin.php?page=wpcpm-sponsors&amp;tab=queue">Go back without changing anything</a>' ), true );
 
-$_GET  = array( 'action' => 'wpcpm_sponsor_provision', 'wpcpm_sponsor' => 'recSPONSOR0000001' );
-$link  = press( array( '_wpnonce' => 'nonce-wpcpm_sapp_purge_42' ), $args );
+// A press from a link (fix round, F2): the action, the key and the nonce travel in the address alone, and the first
+// nonce is read as the handlers' check_admin_referer() reads it, the form's first, then the address's.
+$_GET  = array( 'action' => 'wpcpm_sponsor_provision', 'wpcpm_sponsor' => 'recSPONSOR0000001', '_wpnonce' => 'nonce-wpcpm_sapp_purge_42' );
+$link  = press( array(), $args );
 $_GET  = array();
-ck( 'a press from a link has its address\'s fields posted again too, beside the form\'s', array(
-	false !== strpos( (string) $link[1]['message'], '<input type="hidden" name="action" value="wpcpm_sponsor_provision" />' ),
-	false !== strpos( (string) $link[1]['message'], '<input type="hidden" name="wpcpm_sponsor" value="recSPONSOR0000001" />' ),
-), array( true, true ) );
+ck( 'a press from a link has its address\'s fields posted again, its nonce among them, with nothing posted', array(
+	$link[0],
+	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="action" value="wpcpm_sponsor_provision" />' ),
+	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="wpcpm_sponsor" value="recSPONSOR0000001" />' ),
+	false !== strpos( (string) ( is_array( $link[1] ) ? $link[1]['message'] : '' ), '<input type="hidden" name="_wpnonce" value="nonce-wpcpm_sapp_purge_42" />' ),
+), array( 'asked', true, true, true ) );
+$_GET       = array( 'action' => 'wpcpm_sponsor_provision', '_wpnonce' => 'nonce-something-else' );
+$link_stale = press( array(), $args );
+$_GET       = array();
+ck( 'a link whose nonce fails is refused by WordPress\'s own screen, and no question is drawn', array( $link_stale, $GLOBALS['died'] ), array( array( 'ays', 'wpcpm_sapp_purge_42' ), null ) );
+$_GET        = array( 'action' => 'wpcpm_sponsor_provision', '_wpnonce' => 'nonce-wpcpm_sapp_purge_42', WPCPM_Request::CONFIRMED => WPCPM_Request::CONFIRMED_VALUE );
+$link_marked = press( array(), $args );
+$_GET        = array();
+ck( 'a link whose address carries the mark is still asked: the mark counts only when posted, and the page carries it once', array( $link_marked[0], substr_count( (string) ( is_array( $link_marked[1] ) ? $link_marked[1]['message'] : '' ), 'name="wpcpm_confirmed"' ) ), array( 'asked', 1 ) );
 
 $stale = press( array_merge( $first, array( '_wpnonce' => 'nonce-something-else' ) ), $args );
 ck( 'a first request whose nonce fails is refused by WordPress\'s own screen, and no question is drawn', array( $stale, $GLOBALS['died'] ), array( array( 'ays', 'wpcpm_sapp_purge_42' ), null ) );
```

```text
$ php bin/test-confirm.php | grep -E '^FAIL|FAILED'
FAIL a press from a link has its address's fields posted again, its nonce among them, with nothing posted
FAIL a link whose address carries the mark is still asked: the mark counts only when posted, and the page carries it once
2 FAILED
```

```diff
diff --git a/includes/class-wpcpm-request.php b/includes/class-wpcpm-request.php
index 2491fb6f..97ef4133 100644
--- a/includes/class-wpcpm-request.php
+++ b/includes/class-wpcpm-request.php
@@ -579,7 +579,13 @@ class WPCPM_Request {
 
 		$args = self::question_args( $args );
 
-		$nonce = isset( $_POST[ $args['nonce_name'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $args['nonce_name'] ] ) ) : '';
+		// The first nonce as the handlers' own nonce check reads it: the form's first, then the address's, so a
+		// press from a link is asked too. The mark is read from the form alone (`confirmed()`).
+		if ( isset( $_POST[ $args['nonce_name'] ] ) ) {
+			$nonce = sanitize_text_field( wp_unslash( $_POST[ $args['nonce_name'] ] ) );
+		} else {
+			$nonce = isset( $_GET[ $args['nonce_name'] ] ) ? sanitize_text_field( wp_unslash( $_GET[ $args['nonce_name'] ] ) ) : '';
+		}
 
 		if ( ! wp_verify_nonce( $nonce, $args['nonce_action'] ) ) {
 			wp_nonce_ays( $args['nonce_action'] );
@@ -590,7 +596,7 @@ class WPCPM_Request {
 		$posted = array_merge( (array) wp_unslash( $_GET ), (array) wp_unslash( $_POST ) );
 
 		wp_die(
-			self::question_page( $args, is_array( $posted ) ? $posted : array() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- page() escapes every part it prints.
+			self::question_page( $args, is_array( $posted ) ? $posted : array() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- question_page() escapes every part it prints.
 			esc_html__( 'Check before you go on', 'wpcredits-program-manager' ),
 			array(
 				'response'  => 200,
```

```text
$ php bin/test-confirm.php | tail -1
ALL PASS
```

- [ ] **Step 5: The checks every task ends with.** Proved: after the redesign, the battery over Tasks 1 to 3 named one suite, `bin/test-sponsor-report.php`, which Task 3 answers (a third reader of the scan's slugs).

- [ ] **Step 6: Commit**

```bash
git add includes/class-wpcpm-request.php assets/js/forms.js includes/modules/class-wpcpm-sponsor-application.php bin/test-confirm.php bin/js/forms-harness/scenarios.js bin/test-sponsor-application.php
git commit -m "Scan release 2: a press that cannot be taken back asks on the server when the script did not, and Delete for good does" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 2: The call calendar shows one time zone

Finding: CARD-06 (severity 1). Scope **S**. Scratch commit: `db6cce6b`. `class-wpcpm-mentor-calls.php` and `class-wpcpm-mentor-availability.php` are taken and untouched: the zone handler (`WPCPM_Mentor_Calls::handle_timezone()`) reads `$_POST['timezone']`, and the hint's button is named `timezone` and printed after the select, so in tree order its value is the last and the one PHP reads.

**Files:**
- Modify: `assets/js/calendar.js` (`offerDeviceZone()` in place of the inline block; the header's paragraph)
- Modify: `includes/modules/class-wpcpm-call-calendar.php` (`render_timezone_form()`: the hint)
- Create: `bin/test-call-zone.php`, `bin/js/calendar-zone.js`

**The rules:** the select always shows the zone the slots are drawn in, and the script never moves it. For a student with no saved zone whose device names another zone PHP lists, the hint opens with both zones and one button that posts the zone form with the device's zone. With scripts off the hint stays hidden, as today. The hint keeps its class `wpcpm-calls__zone-hint` (the theme's selector).

**The words:**

| Where | Words |
| --- | --- |
| The hint | `Your device is set to %1$s, and the times here are in %2$s.` (translators: 1: the timezone the visitor's device is set to, 2: the timezone the times on the page are in) |
| Its button, filled in by the script | `Show times in %s` (translators: a timezone, such as Europe / Warsaw) |
| Its button as printed (hidden) | `Use my device's timezone` |
| Removed | `This is your device's timezone - save it to show every time on your own clock.` |

- [ ] **Step 1: Write the failing checks**

```php
<?php
/**
 * The call calendar shows one time zone (Scan release 2, CARD-06).
 *
 * The student's "Show times in" select is drawn with the zone the slots below are drawn in, and stays
 * so: assets/js/calendar.js no longer switches it to the device's zone, which left the select saying one
 * zone over times in another. For a student with no saved zone, PHP prints a hidden hint with one button
 * that posts the zone form with the device's zone (`name="timezone"`, after the select, so it is the value
 * the handler reads); the script fills it in and opens it. With scripts off the hint stays hidden and the
 * form is what it was.
 *
 * The PHP half draws the zone form; the node half (bin/js/calendar-zone.js) runs the script, once on the
 * markup drawn here. A machine without node gets one `skip` line for that half.
 *
 * Run from the plugin root:  php bin/test-call-zone.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr__( $text, $domain = null ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function wp_nonce_field( $action = -1 ) {
	echo '<input type="hidden" name="_wpnonce" value="nonce-' . esc_attr( $action ) . '" />';
}
function selected( $a, $b, $echo = true ) {
	return (string) $a === (string) $b ? " selected='selected'" : '';
}

/** Stand-ins for the two classes the form reads (both held by another release, so not loaded here). */
class WPCPM_Mentor_Calls {
	const ACTION_ZONE = 'wpcpm_set_timezone';
}
class WPCPM_Mentor_Availability {
	public static $chosen = false;
	public static function has_timezone( $user_id ) {
		return self::$chosen;
	}
	public static function zone_label( $name ) {
		return str_replace( array( '_', '/' ), array( ' ', ' / ' ), (string) $name );
	}
}

require_once dirname( __DIR__ ) . '/includes/modules/class-wpcpm-call-calendar.php';

$fail = 0;
function ck( $l, $a, $e ) {
	global $fail; $ok = $a === $e; if ( ! $ok ) { $fail++; }
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $l . "\n";
	if ( ! $ok ) { echo '       exp: ' . var_export( $e, true ) . '  got: ' . var_export( $a, true ) . "\n"; }
}

/** The zone form as the student's calendar draws it. */
function zone_form( $chosen, $zone ) {
	WPCPM_Mentor_Availability::$chosen = $chosen;
	$draw = new ReflectionMethod( 'WPCPM_Call_Calendar', 'render_timezone_form' );
	if ( PHP_VERSION_ID < 80100 ) {
		$draw->setAccessible( true );
	}
	ob_start();
	$draw->invoke( null, 7, new DateTimeZone( $zone ) );
	return (string) ob_get_clean();
}

$fresh = zone_form( false, 'UTC' );

ck( 'the select is drawn with the zone the slots are in, and only that one is selected', array( 1 === substr_count( $fresh, "selected='selected'" ), false !== strpos( $fresh, "<option value=\"UTC\" selected='selected'>UTC</option>" ) ), array( true, true ) );
ck( 'a student with no saved zone gets the hint, hidden until the script opens it', 1 === preg_match( '/<span class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden>/', $fresh ), true );
ck( 'the hint holds the words the script fills in, with both zones', false !== strpos( $fresh, '<span data-wpcpm-zone-text data-wpcpm-words="Your device is set to %1$s, and the times here are in %2$s."></span>' ), true );
ck( 'and one button that posts the zone form with the device\'s zone as the timezone', 1 === preg_match( '#<button type="submit" class="wpcpm-button" name="timezone" value="" data-wpcpm-zone-save data-wpcpm-label="Show times in %s">Use my device&\#039;s timezone</button>#', $fresh ), true );
ck( 'after the select, so its value is the one the zone handler reads', strpos( $fresh, 'data-wpcpm-zone-save' ) > strpos( $fresh, '</select>' ), true );
ck( 'inside the zone form, whose own button still saves the select', array( strpos( $fresh, 'data-wpcpm-zone-save' ) < strpos( $fresh, '</form>' ), false !== strpos( $fresh, '<button type="submit" class="wpcpm-button">Use this timezone</button>' ) ), array( true, true ) );

$chose = zone_form( true, 'America/Chicago' );
ck( 'a student who chose a zone gets no hint and no second button', array( strpos( $chose, 'data-wpcpm-zone-hint' ), strpos( $chose, 'data-wpcpm-zone-save' ) ), array( false, false ) );

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );

if ( '' === $node ) {
	echo "skip calendar.js was not run: node is not on the path\n";
} else {
	$out    = array();
	$status = 0;
	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/calendar-zone.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/calendar.js' ) . ' ' . escapeshellarg( $fresh ) . ' 2>&1', $out, $status );

	$ran = 0;
	$bad = 0;
	foreach ( $out as $line ) {
		if ( 0 === strpos( $line, 'ok   ' ) || 0 === strpos( $line, 'FAIL ' ) ) {
			++$ran;
			$bad += 0 === strpos( $line, 'FAIL ' ) ? 1 : 0;
		}
		if ( '' !== trim( $line ) ) {
			echo $line . "\n";
		}
	}
	$fail += $bad;
	ck( 'calendar.js ran its scenarios, the drawn form among them, and node agreed with what it printed', array( $ran >= 6, $status ), array( true, $bad ? 1 : 0 ) );
}

echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
exit( $fail ? 1 : 0 );
```

The node half, `bin/js/calendar-zone.js`:

```js
'use strict';
/*
 * assets/js/calendar.js, run in node: the student's "Show times in" select and the hint under it (Scan release 2,
 * CARD-06).
 *
 *   php bin/test-call-zone.php
 *
 * which runs this file as:
 *
 *   node bin/js/calendar-zone.js <path to calendar.js> [<the zone form the PHP suite drew>]
 *
 * The select always shows the zone the slots below are drawn in. For a student with no saved zone whose device
 * names another one PHP knows, the script fills the hint in with both zones and puts the device's zone on the
 * hint's one button, which posts the zone form with it; the select is not touched. The page is a stand-in built
 * from the PHP suite's markup when it is given, so the attributes the script reads are the ones PHP prints.
 *
 * Prints `ok   <scenario>` or `FAIL <scenario>`, then "N scenarios, M differ", and exits 1 when any differs.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const vm = require( 'vm' );

const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'calendar.js' ) );
const PRINTED = process.argv[ 3 ] || '';

let ran = 0;
let failed = 0;

function scenario( name, want, build ) {
	let got;

	try {
		got = build();
	} catch ( error ) {
		got = 'threw: ' + error.message;
	}

	const ok = JSON.stringify( got ) === JSON.stringify( want );

	ran++;
	failed += ok ? 0 : 1;
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + name );

	if ( ! ok ) {
		console.log( '       exp: ' + JSON.stringify( want ) + '  got: ' + JSON.stringify( got ) );
	}
}

/** One element of the stand-in: its attributes, its text, its children. */
function el( attrs, text, kids ) {
	const node = {
		attrs: Object.assign( {}, attrs ),
		textContent: text || '',
		value: ( attrs && attrs.value ) || '',
		hidden: !! ( attrs && Object.prototype.hasOwnProperty.call( attrs, 'hidden' ) ),
		children: kids || [],
		getAttribute( name ) {
			return Object.prototype.hasOwnProperty.call( this.attrs, name ) ? this.attrs[ name ] : null;
		},
		setAttribute( name, value ) {
			this.attrs[ name ] = String( value );
		},
		all() {
			return this.children.reduce( ( out, kid ) => out.concat( [ kid ], kid.all() ), [] );
		},
		querySelector( selector ) {
			const name = selector.replace( /^\[|\]$/g, '' );

			return this.all().find( ( kid ) => null !== kid.getAttribute( name ) ) || null;
		},
	};

	return node;
}

/** Read the PHP suite's zone form into the stand-in: the select, its options, the hint and its two parts. */
function fromMarkup( html ) {
	const attrsOf = ( tag ) => {
		const out = {};

		tag.replace( /([a-z-]+)(?:="([^"]*)")?/g, ( all, name, value ) => {
			out[ name ] = undefined === value ? '' : value.replace( /&#039;/g, '\'' ).replace( /&quot;/g, '"' ).replace( /&amp;/g, '&' );
		} );

		return out;
	};
	const selectTag = html.match( /<select ([^>]*)>/ );
	const options = [];

	html.replace( /<option value="([^"]*)"( selected='selected')?>([^<]*)<\/option>/g, ( all, value, chosen, label ) => {
		options.push( { value, label, chosen: !! chosen } );
	} );

	const hintTag = html.match( /<span ([^>]*data-wpcpm-zone-hint[^>]*)>/ );
	const textTag = html.match( /<span ([^>]*data-wpcpm-zone-text[^>]*)>/ );
	const saveTag = html.match( /<button ([^>]*data-wpcpm-zone-save[^>]*)>([^<]*)<\/button>/ );

	return {
		select: selectTag ? attrsOf( selectTag[ 1 ] ) : null,
		options,
		hint: hintTag ? attrsOf( hintTag[ 1 ] ) : null,
		text: textTag ? attrsOf( textTag[ 1 ] ) : null,
		save: saveTag ? Object.assign( attrsOf( saveTag[ 1 ] ), { label: saveTag[ 2 ] } ) : null,
	};
}

/**
 * Run the script on a page: `drawn` is the zone the select was drawn with, `device` what the browser names,
 * `hinted` whether PHP printed the hint (only for a student with no saved zone).
 */
function run( drawn, device, hinted, parts ) {
	const markup = parts || {
		select: { 'data-wpcpm-zone': '' },
		options: [ 'UTC', 'Europe/Warsaw', 'America/Chicago' ].map( ( value ) => ( { value, label: value.replace( '/', ' / ' ), chosen: value === drawn } ) ),
		hint: { 'data-wpcpm-zone-hint': '', hidden: '' },
		text: { 'data-wpcpm-zone-text': '', 'data-wpcpm-words': 'Your device is set to %1$s, and the times here are in %2$s.' },
		save: { 'data-wpcpm-zone-save': '', name: 'timezone', value: '', 'data-wpcpm-label': 'Show times in %s', label: 'Use my device\'s timezone' },
	};
	const select = el( markup.select );
	const chosen = markup.options.find( ( o ) => o.chosen ) || markup.options[ 0 ];

	select.options = markup.options.map( ( o ) => el( { value: o.value }, o.label ) );
	select.value = parts ? chosen.value : drawn;

	const text = hinted && markup.text ? el( markup.text ) : null;
	const save = hinted && markup.save ? el( markup.save, markup.save.label ) : null;
	const hint = hinted && markup.hint ? el( markup.hint, '', [ text, save ].filter( Boolean ) ) : null;
	const page = [ select ].concat( hint ? [ hint ] : [] );

	const document = {
		readyState: 'complete',
		querySelector( selector ) {
			const name = selector.replace( /^\[|\]$/g, '' );
			const all = page.reduce( ( out, node ) => out.concat( [ node ], node.all() ), [] );

			return all.find( ( node ) => null !== node.getAttribute( name ) ) || null;
		},
		getElementById() {
			return null;
		},
	};
	const Intl = { DateTimeFormat: () => ( { resolvedOptions: () => ( { timeZone: device } ) } ) };

	vm.runInNewContext( fs.readFileSync( SCRIPT, 'utf8' ), { document, Intl, window: {} } );

	return {
		select: select.value,
		hint: hint ? ! hint.hidden : null,
		words: text ? text.textContent : null,
		button: save ? [ save.value, save.textContent, save.getAttribute( 'name' ) ] : null,
	};
}

scenario(
	'a student with no saved zone whose device is elsewhere: the select stays on the zone the slots are in',
	'UTC',
	() => run( 'UTC', 'Europe/Warsaw', true ).select
);

scenario(
	'and the hint opens, naming both zones, with one button that posts the device\'s zone as the timezone',
	{ hint: true, words: 'Your device is set to Europe / Warsaw, and the times here are in UTC.', button: [ 'Europe/Warsaw', 'Show times in Europe / Warsaw', 'timezone' ] },
	() => {
		const got = run( 'UTC', 'Europe/Warsaw', true );

		return { hint: got.hint, words: got.words, button: got.button };
	}
);

scenario(
	'a device in the zone already shown: nothing opens and nothing changes',
	{ select: 'UTC', hint: false, words: '', button: [ '', 'Use my device\'s timezone', 'timezone' ] },
	() => run( 'UTC', 'UTC', true )
);

scenario(
	'a device zone PHP does not list: nothing is offered',
	{ select: 'UTC', hint: false },
	() => {
		const got = run( 'UTC', 'Mars/Olympus_Mons', true );

		return { select: got.select, hint: got.hint };
	}
);

scenario(
	'a student who chose a zone gets no hint from PHP, and the script changes nothing',
	{ select: 'America/Chicago', hint: null, words: null, button: null },
	() => run( 'America/Chicago', 'Europe/Warsaw', false )
);

if ( PRINTED ) {
	scenario(
		'the zone form PHP draws: the select stays as drawn, and the hint\'s button carries the device\'s zone',
		{ select: 'UTC', hint: true, button: [ 'Europe/Warsaw', 'Show times in Europe / Warsaw', 'timezone' ] },
		() => {
			const got = run( 'UTC', 'Europe/Warsaw', true, fromMarkup( PRINTED ) );

			return { select: got.select, hint: got.hint, button: got.button };
		}
	);
}

console.log( '\n' + ran + ' scenarios, ' + failed + ' differ' );
process.exit( failed ? 1 : 0 );
```

- [ ] **Step 2: Run them to verify they fail** (replayed in the fix round: the suite as it ends, the raw offset's checks of step 4b among them, against main's two files)

```text
$ php bin/test-call-zone.php | grep -E '^FAIL|FAILED|differ'
FAIL the hint holds the words the script fills in, with both zones
FAIL and one button that posts the zone form with the device's zone as the timezone
FAIL after the select, so its value is the one the zone handler reads
FAIL a raw UTC offset the list does not hold is printed as the select's one selected option, and the select names it and its label
FAIL a student with no saved zone whose device is elsewhere: the select stays on the zone the slots are in
FAIL and the hint opens, naming both zones, with one button that posts the device's zone as the timezone
FAIL the zone form PHP draws: the select stays as drawn, and the hint's button carries the device's zone
FAIL the zone form PHP draws for a raw offset: the hint names the offset as the zone the times are in
7 scenarios, 4 differ
8 FAILED
```

- [ ] **Step 3: The hint and the script**

```diff
diff --git a/assets/js/calendar.js b/assets/js/calendar.js
index ce9a4de8..63ea8992 100644
--- a/assets/js/calendar.js
+++ b/assets/js/calendar.js
@@ -10,7 +10,8 @@
  * has never set one is otherwise shown the site's clock with nothing to suggest it is not
  * theirs - the one mistake in a booking calendar that cannot be undone by looking harder.
  * It only ever *offers*: silently switching would mean a student on holiday, or behind a
- * VPN, quietly booking against a clock they never chose.
+ * VPN, quietly booking against a clock they never chose. The select is not touched either: it
+ * names the zone the slots are drawn in, and the hint's own button saves the device's zone.
  *
  * **Copying hours between days**, in the mentor's availability editor. It writes into
  * inputs the form already posts, so there is no handler behind it - and nothing is saved
@@ -159,20 +160,30 @@
 		} );
 	}
 
-	ready( function () {
-		copyHours();
-
+	/**
+	 * Offer the device's timezone to a student who has never chosen one (Scan release 2, CARD-06).
+	 *
+	 * The select is left as it was drawn: it names the zone the slots below are in, and switching
+	 * it to the device's zone made the page name one zone over times in another until the student
+	 * pressed Use this timezone. The hint says both zones instead, and its one button posts the
+	 * zone form with the device's zone, so the page comes back with every time in it.
+	 */
+	function offerDeviceZone() {
 		var select = document.querySelector( '[data-wpcpm-zone]' );
 		var hint = document.querySelector( '[data-wpcpm-zone-hint]' );
+		var save = hint ? hint.querySelector( '[data-wpcpm-zone-save]' ) : null;
+		var words = hint ? hint.querySelector( '[data-wpcpm-zone-text]' ) : null;
+		var guess = '';
+		var guessLabel = '';
+		var shownLabel = '';
+		var index;
 
 		// The hint is only rendered for somebody who has not chosen a timezone yet, so
 		// its absence is the signal to leave a deliberate choice alone.
-		if ( ! select || ! hint ) {
+		if ( ! select || ! hint || ! save ) {
 			return;
 		}
 
-		var guess = '';
-
 		try {
 			guess = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
 		} catch ( error ) {
@@ -185,23 +196,34 @@
 
 		// Only worth offering if the server would accept it: the list is PHP's, and a
 		// browser can name a zone PHP has never heard of.
-		var offered = false;
-		var index;
-
 		for ( index = 0; index < select.options.length; index++ ) {
 			if ( select.options[ index ].value === guess ) {
-				offered = true;
-				break;
+				guessLabel = select.options[ index ].textContent;
+			}
+
+			if ( select.options[ index ].value === select.value ) {
+				shownLabel = select.options[ index ].textContent;
 			}
 		}
 
-		if ( ! offered ) {
+		if ( ! guessLabel ) {
 			return;
 		}
 
-		// Pre-selected, not saved. The button is still the thing that commits it, so the
-		// student sees what they are agreeing to before the times on screen change.
-		select.value = guess;
+		save.value = guess;
+		save.textContent = ( save.getAttribute( 'data-wpcpm-label' ) || '%s' ).replace( '%s', guessLabel );
+
+		if ( words ) {
+			words.textContent = ( words.getAttribute( 'data-wpcpm-words' ) || '' )
+				.replace( '%1$s', guessLabel )
+				.replace( '%2$s', shownLabel || select.value );
+		}
+
 		hint.hidden = false;
+	}
+
+	ready( function () {
+		copyHours();
+		offerDeviceZone();
 	} );
 }() );
diff --git a/includes/modules/class-wpcpm-call-calendar.php b/includes/modules/class-wpcpm-call-calendar.php
index a3ce1f5b..6311d5cf 100644
--- a/includes/modules/class-wpcpm-call-calendar.php
+++ b/includes/modules/class-wpcpm-call-calendar.php
@@ -709,12 +709,21 @@ class WPCPM_Call_Calendar {
 
 		// The nudge is only worth making to somebody who has never chosen: replacing a
 		// deliberate choice with the browser's guess would be worse than not helping.
-		// Rendered hidden and unhidden by the script, which also pre-selects the guess -
-		// so with no JavaScript there is no promise here that nothing kept.
+		// Rendered hidden and opened by the script, which fills in both zones and puts the
+		// device's zone on the one button (Scan release 2, CARD-06). The select is never
+		// switched: it says the zone the slots below are drawn in, so the page never names one
+		// zone over times in another. The button posts this form with `timezone` set to the
+		// device's zone; it comes after the select, so its value is the one the handler reads,
+		// and the page comes back with every time in that zone. With no JavaScript the hint
+		// stays hidden and promises nothing.
 		if ( ! WPCPM_Mentor_Availability::has_timezone( $user_id ) ) {
 			printf(
-				'<span class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden>%s</span>',
-				esc_html__( 'This is your device\'s timezone - save it to show every time on your own clock.', 'wpcredits-program-manager' )
+				'<span class="wpcpm-calls__zone-hint" data-wpcpm-zone-hint hidden><span data-wpcpm-zone-text data-wpcpm-words="%1$s"></span> <button type="submit" class="wpcpm-button" name="timezone" value="" data-wpcpm-zone-save data-wpcpm-label="%2$s">%3$s</button></span>',
+				/* translators: 1: the timezone the visitor's device is set to, 2: the timezone the times on the page are in. */
+				esc_attr__( 'Your device is set to %1$s, and the times here are in %2$s.', 'wpcredits-program-manager' ),
+				/* translators: %s: a timezone, such as Europe / Warsaw. */
+				esc_attr__( 'Show times in %s', 'wpcredits-program-manager' ),
+				esc_html__( 'Use my device\'s timezone', 'wpcredits-program-manager' )
 			);
 		}
 
```

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-call-zone.php | tail -3
6 scenarios, 0 differ
ok   calendar.js ran its scenarios, the drawn form among them, and node agreed with what it printed
ALL PASS
```

- [ ] **Step 4b: A site zone that is a raw offset (fix round of 3 December, F3).** `WPCPM_Mentor_Availability::timezone()` can fall back to `wp_timezone()`, which answers a raw offset such as `+05:45` that `timezone_identifiers_list()` does not hold: no option was selected, a browser showed the list's first, and the hint named that one. The select now prints the drawn zone as its one selected option when the list lacks it, and names the zone and its label in `data-wpcpm-zone` and `data-wpcpm-zone-label`, which the script reads; it never reads `select.value`. The node harness takes the offset's form as a second drawing. Scratch commit `14ce5881`.

```diff
diff --git a/bin/js/calendar-zone.js b/bin/js/calendar-zone.js
index 43bb7670..7d98372a 100644
--- a/bin/js/calendar-zone.js
+++ b/bin/js/calendar-zone.js
@@ -22,6 +22,7 @@ const vm = require( 'vm' );
 
 const SCRIPT = path.resolve( process.argv[ 2 ] || path.join( __dirname, '..', '..', 'assets', 'js', 'calendar.js' ) );
 const PRINTED = process.argv[ 3 ] || '';
+const PRINTED_OFFSET = process.argv[ 4 ] || '';
 
 let ran = 0;
 let failed = 0;
@@ -110,7 +111,7 @@ function fromMarkup( html ) {
  */
 function run( drawn, device, hinted, parts ) {
 	const markup = parts || {
-		select: { 'data-wpcpm-zone': '' },
+		select: { 'data-wpcpm-zone': drawn, 'data-wpcpm-zone-label': drawn.replace( '/', ' / ' ) },
 		options: [ 'UTC', 'Europe/Warsaw', 'America/Chicago' ].map( ( value ) => ( { value, label: value.replace( '/', ' / ' ), chosen: value === drawn } ) ),
 		hint: { 'data-wpcpm-zone-hint': '', hidden: '' },
 		text: { 'data-wpcpm-zone-text': '', 'data-wpcpm-words': 'Your device is set to %1$s, and the times here are in %2$s.' },
@@ -201,5 +202,19 @@ if ( PRINTED ) {
 	);
 }
 
+if ( PRINTED_OFFSET ) {
+	// Fix round, F3: a site zone that is a raw offset, which the list does not hold. A browser shows the first option
+	// when none is selected, so the script must name the zone the select says it shows, never the select's value.
+	scenario(
+		'the zone form PHP draws for a raw offset: the hint names the offset as the zone the times are in',
+		{ select: '+05:45', words: 'Your device is set to Europe / Warsaw, and the times here are in +05:45.' },
+		() => {
+			const got = run( '+05:45', 'Europe/Warsaw', true, fromMarkup( PRINTED_OFFSET ) );
+
+			return { select: got.select, words: got.words };
+		}
+	);
+}
+
 console.log( '\n' + ran + ' scenarios, ' + failed + ' differ' );
 process.exit( failed ? 1 : 0 );
diff --git a/bin/test-call-zone.php b/bin/test-call-zone.php
index 5110b2e2..17ec6019 100644
--- a/bin/test-call-zone.php
+++ b/bin/test-call-zone.php
@@ -93,6 +93,15 @@ ck( 'and one button that posts the zone form with the device\'s zone as the time
 ck( 'after the select, so its value is the one the zone handler reads', strpos( $fresh, 'data-wpcpm-zone-save' ) > strpos( $fresh, '</select>' ), true );
 ck( 'inside the zone form, whose own button still saves the select', array( strpos( $fresh, 'data-wpcpm-zone-save' ) < strpos( $fresh, '</form>' ), false !== strpos( $fresh, '<button type="submit" class="wpcpm-button">Use this timezone</button>' ) ), array( true, true ) );
 
+// Fix round, F3: a site whose zone is a raw offset, which PHP's list of zones does not hold. The select prints it as its
+// one selected option, and says which zone it shows, and its label, where the script reads them.
+$offset = zone_form( false, '+05:45' );
+ck( 'a raw UTC offset the list does not hold is printed as the select\'s one selected option, and the select names it and its label', array(
+	substr_count( $offset, "selected='selected'" ),
+	false !== strpos( $offset, "<option value=\"+05:45\" selected='selected'>+05:45</option>" ),
+	false !== strpos( $offset, '<select id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="+05:45" data-wpcpm-zone-label="+05:45">' ),
+), array( 1, true, true ) );
+
 $chose = zone_form( true, 'America/Chicago' );
 ck( 'a student who chose a zone gets no hint and no second button', array( strpos( $chose, 'data-wpcpm-zone-hint' ), strpos( $chose, 'data-wpcpm-zone-save' ) ), array( false, false ) );
 
@@ -103,7 +112,7 @@ if ( '' === $node ) {
 } else {
 	$out    = array();
 	$status = 0;
-	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/calendar-zone.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/calendar.js' ) . ' ' . escapeshellarg( $fresh ) . ' 2>&1', $out, $status );
+	exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/js/calendar-zone.js' ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/calendar.js' ) . ' ' . escapeshellarg( $fresh ) . ' ' . escapeshellarg( $offset ) . ' 2>&1', $out, $status );
 
 	$ran = 0;
 	$bad = 0;
@@ -117,7 +126,7 @@ if ( '' === $node ) {
 		}
 	}
 	$fail += $bad;
-	ck( 'calendar.js ran its scenarios, the drawn form among them, and node agreed with what it printed', array( $ran >= 6, $status ), array( true, $bad ? 1 : 0 ) );
+	ck( 'calendar.js ran its scenarios, the drawn forms among them, and node agreed with what it printed', array( $ran >= 7, $status ), array( true, $bad ? 1 : 0 ) );
 }
 
 echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n";
```

```text
$ php bin/test-call-zone.php | grep -E '^FAIL|FAILED|differ'
FAIL a raw UTC offset the list does not hold is printed as the select's one selected option, and the select names it and its label
FAIL the zone form PHP draws for a raw offset: the hint names the offset as the zone the times are in
7 scenarios, 1 differ
2 FAILED
```

```diff
diff --git a/assets/js/calendar.js b/assets/js/calendar.js
index 63ea8992..e74bc4e0 100644
--- a/assets/js/calendar.js
+++ b/assets/js/calendar.js
@@ -175,7 +175,8 @@
 		var words = hint ? hint.querySelector( '[data-wpcpm-zone-text]' ) : null;
 		var guess = '';
 		var guessLabel = '';
-		var shownLabel = '';
+		var shown = select ? select.getAttribute( 'data-wpcpm-zone' ) || '' : '';
+		var shownLabel = select ? select.getAttribute( 'data-wpcpm-zone-label' ) || shown : '';
 		var index;
 
 		// The hint is only rendered for somebody who has not chosen a timezone yet, so
@@ -190,7 +191,9 @@
 			return;
 		}
 
-		if ( ! guess || guess === select.value ) {
+		// The zone the times are in is the one the select says it shows, never its value: a site zone the list does
+		// not hold is shown as an option of its own, and a browser that drops it would show the list's first.
+		if ( ! guess || guess === shown ) {
 			return;
 		}
 
@@ -200,10 +203,6 @@
 			if ( select.options[ index ].value === guess ) {
 				guessLabel = select.options[ index ].textContent;
 			}
-
-			if ( select.options[ index ].value === select.value ) {
-				shownLabel = select.options[ index ].textContent;
-			}
 		}
 
 		if ( ! guessLabel ) {
@@ -216,7 +215,7 @@
 		if ( words ) {
 			words.textContent = ( words.getAttribute( 'data-wpcpm-words' ) || '' )
 				.replace( '%1$s', guessLabel )
-				.replace( '%2$s', shownLabel || select.value );
+				.replace( '%2$s', shownLabel );
 		}
 
 		hint.hidden = false;
diff --git a/includes/modules/class-wpcpm-call-calendar.php b/includes/modules/class-wpcpm-call-calendar.php
index 6311d5cf..b296b4ed 100644
--- a/includes/modules/class-wpcpm-call-calendar.php
+++ b/includes/modules/class-wpcpm-call-calendar.php
@@ -691,8 +691,28 @@ class WPCPM_Call_Calendar {
 			esc_html__( 'Show times in', 'wpcredits-program-manager' )
 		);
 
-		echo '<select id="wpcpm-call-zone" name="timezone" data-wpcpm-zone>';
-		foreach ( timezone_identifiers_list() as $name ) {
+		// The select names the zone it shows, and its label, for the script to read, never the select's value: a site
+		// zone that is a raw offset ("+05:45") is not in PHP's list, so it is printed as the one selected option first,
+		// where a browser would otherwise show the list's first zone (Scan release 2, fix round).
+		$shown = $zone->getName();
+		$names = timezone_identifiers_list();
+
+		printf(
+			'<select id="wpcpm-call-zone" name="timezone" data-wpcpm-zone="%1$s" data-wpcpm-zone-label="%2$s">',
+			esc_attr( $shown ),
+			esc_attr( WPCPM_Mentor_Availability::zone_label( $shown ) )
+		);
+
+		if ( ! in_array( $shown, $names, true ) ) {
+			printf(
+				'<option value="%1$s"%2$s>%3$s</option>',
+				esc_attr( $shown ),
+				selected( true, true, false ),
+				esc_html( WPCPM_Mentor_Availability::zone_label( $shown ) )
+			);
+		}
+
+		foreach ( $names as $name ) {
 			printf(
 				'<option value="%1$s"%2$s>%3$s</option>',
 				esc_attr( $name ),
```

```text
$ php bin/test-call-zone.php | tail -3
7 scenarios, 0 differ
ok   calendar.js ran its scenarios, the drawn forms among them, and node agreed with what it printed
ALL PASS
```

- [ ] **Step 5: The checks every task ends with.**
- [ ] **Step 6: Commit**

```bash
git add assets/js/calendar.js includes/modules/class-wpcpm-call-calendar.php bin/test-call-zone.php bin/js/calendar-zone.js
git commit -m "Scan release 2: the call calendar's select stays on the slots' time zone, and the hint offers the device's in one press" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 3: A signed or restricted PDF is not called password protected

Finding: IDB-01 (severity 1). Scope **M**. Scratch commits: `1dae3ece`, `b33089af`, `74fe25c1`. The class's own docblock stands: the scan is a courtesy, and `/Encrypt` is refused "because a document nobody can open is not a document the program can keep". A document that opens with the empty user password is one an Administrator can open.

**Files:**
- Modify: `includes/class-wpcpm-pdf-check.php` (`REFUSE_UNREAD`, `OPEN_REVISIONS`, `PASSWORD_PAD`, `DICT_MAX`; `protection()` and its private readers; `inspect()`; the `/Encrypt` words in `in_words()`; two docblocks)
- Modify: `includes/modules/class-wpcpm-institution-panel.php`, `class-wpcpm-sponsor-agreement.php`, `class-wpcpm-sponsor-report-files.php` (the second sentence; the panel's field map and upload list)
- Create: `bin/fixtures/pdf/make-protected-pdfs.swift` and the seven PDFs it writes
- Test: `bin/test-pdf-check.php`, `test-institution-panel.php`, `test-sponsor-agreement.php`, `test-institution-agreement.php`, `test-sponsor-report.php`

**The rules:**
1. A file whose last trailer names an encryption dictionary with `/Filter /Standard` at `/R 3` (with `/V 2`) or `/R 4` (with `/V 4`), whose empty user password authenticates by ISO 32000-1 algorithms 2 and 5, is accepted, with the flag `/Encrypt` for the reviewer.
2. One whose empty password fails there needs a password to open: refused as `agreement-encrypted`, today's sentence.
3. Anything the check cannot read (no dictionary to be had, an `/Encrypt` named only inside a stream, another handler, `/R 2`, `/R 5`, `/R 6`, no `/ID`, an `/O` or `/U` of the wrong size) is refused as `agreement-protection-unread`.
4. Bounded as the class is: the dictionary is read within `DICT_MAX` (4096) bytes; nothing is decrypted or inflated for this; RC4 is written out, since OpenSSL 3 keeps it in a provider most hosts do not load.

**The fixtures:** written by Apple's PDFKit and CoreGraphics, never by this code, with `xcrun swift make-protected-pdfs.swift` from `bin/fixtures/pdf/` (nothing installed). Read off each file:

| Fixture | Writer | `/V` | `/R` | Key | Opens without a password |
| --- | --- | --- | --- | --- | --- |
| `plain.pdf` | CoreGraphics | - | - | - | yes, no protection |
| `owner-rc4-40.pdf`, `user-rc4-40.pdf` | CoreGraphics | 2 | 3 | RC4, 40-bit | owner: yes; user: no |
| `owner-rc4-128.pdf`, `user-rc4-128.pdf` | PDFKit | 2 | 3 | RC4, 128-bit | owner: yes; user: no |
| `owner-aes-128.pdf`, `user-aes-128.pdf` | CoreGraphics | 4 | 4 | AES-128 (`/AESV2`) | owner: yes; user: no |

No writer on the machine produces `/R 2`, `/R 5` or `/R 6`, so those stay refused as unread (ruling 8). The files hold no personal metadata (`/Producer` names the operating system's version only; checked with `grep -a -il` for any name).

**The words:**

| Where | Words |
| --- | --- |
| `in_words( array( '/Encrypt' ) )` | `protection against changes, so the scan could not read inside it (/Encrypt)` |
| `agreement-protection-unread`, Institution Dashboard and Sponsor Dashboard | `Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.` |
| `sreport-pdf-protection-unread`, the Sponsor Report's attachment | `Nothing was attached. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and attach that instead.` |
| `agreement-encrypted`, `sreport-pdf-encrypted` | unchanged: true for a file that needs a password |

- [ ] **Step 1: The fixtures, then the failing checks**

`bin/fixtures/pdf/make-protected-pdfs.swift`:

```swift
// The protected PDFs bin/test-pdf-check.php reads (Scan release 2, IDB-01).
//
// Written by Apple's own PDF writers, CoreGraphics and PDFKit, so the encryption the scan checks
// is an implementation that is not the plugin's. Each file is one page with a drawn box and the
// invented title "Example agreement"; nothing in them is a real document. Run from this folder:
//
//   xcrun swift make-protected-pdfs.swift
//
// The passwords are invented and printed here on purpose: the fixtures are about whether a file
// opens without one, and "owner-example" and "user-example" protect nothing.
import CoreGraphics
import Foundation
import PDFKit

func page(_ path: String, _ info: [CFString: Any]) {
	var box = CGRect(x: 0, y: 0, width: 120, height: 60)
	var all = info
	all[kCGPDFContextTitle] = "Example agreement"
	guard let ctx = CGContext(URL(fileURLWithPath: path) as CFURL, mediaBox: &box, all as CFDictionary) else {
		print("could not write \(path)")
		return
	}
	ctx.beginPDFPage(nil)
	ctx.setFillColor(red: 0.2, green: 0.3, blue: 0.6, alpha: 1)
	ctx.fill(CGRect(x: 10, y: 10, width: 100, height: 40))
	ctx.endPDFPage()
	ctx.closePDF()
}

let owner = "owner-example"
let user = "user-example"

page("plain.pdf", [:])
// CoreGraphics: RC4 with a 40-bit key (/V 2 /R 3), and AES-128 (/V 4 /R 4), each with an owner
// password only (opens with none) and with a user password too (needs one to open).
page("owner-rc4-40.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextEncryptionKeyLength: 40, kCGPDFContextAllowsCopying: false])
page("owner-aes-128.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextEncryptionKeyLength: 128, kCGPDFContextAllowsCopying: false])
page("user-rc4-40.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextUserPassword: user, kCGPDFContextEncryptionKeyLength: 40])
page("user-aes-128.pdf", [kCGPDFContextOwnerPassword: owner, kCGPDFContextUserPassword: user, kCGPDFContextEncryptionKeyLength: 128])

// PDFKit: RC4 with a 128-bit key (/V 2 /R 3), written over the plain file.
let plain = PDFDocument(url: URL(fileURLWithPath: "plain.pdf"))!
_ = plain.write(to: URL(fileURLWithPath: "owner-rc4-128.pdf"), withOptions: [PDFDocumentWriteOption.ownerPasswordOption: owner])
_ = plain.write(to: URL(fileURLWithPath: "user-rc4-128.pdf"), withOptions: [PDFDocumentWriteOption.ownerPasswordOption: owner, PDFDocumentWriteOption.userPasswordOption: user])
```

```bash
cd bin/fixtures/pdf && xcrun swift make-protected-pdfs.swift && cd ../../..
for f in bin/fixtures/pdf/*.pdf; do printf "%-36s " $f; LC_ALL=C grep -a -o "/V [0-9]\|/R [0-9]\|/AESV2" $f | sort -u | tr '\n' ' '; echo; done
php bin/test-fixtures.php | tail -1
```

The checks (`bin/test-pdf-check.php`, and the four suites that upload a PDF):

```diff
diff --git a/bin/test-institution-agreement.php b/bin/test-institution-agreement.php
index 49845590..e349e951 100644
--- a/bin/test-institution-agreement.php
+++ b/bin/test-institution-agreement.php
@@ -1629,10 +1629,15 @@ $clean_pdf = pdf_bytes();
 
 ck( 'a minimal PDF passes with nothing to report', WPCPM_Institution_Agreement::inspect_pdf( $clean_pdf ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
 
-$encrypted_pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R/Encrypt 5 0 R>>\n%%EOF\n";
+// Scan release 2 (IDB-01): a file that needs a password is one of Apple's (bin/fixtures/pdf/make-protected-pdfs.swift);
+// an /Encrypt with no dictionary behind it is protection the scan cannot read, refused as that; and one that opens
+// without a password, as a signed or edit-restricted PDF does, is kept with a flag.
+$encrypted_pdf = (string) file_get_contents( __DIR__ . '/fixtures/pdf/user-rc4-128.pdf' );
 $scan          = WPCPM_Institution_Agreement::inspect_pdf( $encrypted_pdf );
 
-ck( '/Encrypt refuses, by name', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-encrypted' ) );
+ck( '/Encrypt that needs a password to open refuses', array( $scan['ok'], $scan['reason'] ), array( false, 'agreement-encrypted' ) );
+ck( 'an /Encrypt with no dictionary to read refuses as protection the scan cannot read', WPCPM_Institution_Agreement::inspect_pdf( "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R/Encrypt 5 0 R>>\n%%EOF\n" )['reason'], 'agreement-protection-unread' );
+ck( 'and a PDF protected against changes only is kept, with its flag', WPCPM_Institution_Agreement::inspect_pdf( (string) file_get_contents( __DIR__ . '/fixtures/pdf/owner-rc4-128.pdf' ) ), array( 'ok' => true, 'reason' => '', 'flags' => array( '/Encrypt' ) ) );
 
 $launch_pdf = pdf_bytes( "5 0 obj<</Type/Action/S/Launch/F(calc.exe)>>endobj\n" );
 $scan       = WPCPM_Institution_Agreement::inspect_pdf( $launch_pdf );
@@ -1666,7 +1671,7 @@ ck( 'a raw deflate stream with no zlib header is read as well', array( $scan['ok
 
 $encrypted_stream = pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) );
 
-ck( '/Encrypt hidden in a stream refuses as well', WPCPM_Institution_Agreement::inspect_pdf( $encrypted_stream )['reason'], 'agreement-encrypted' );
+ck( '/Encrypt hidden in a stream refuses as well, as protection the scan cannot read', WPCPM_Institution_Agreement::inspect_pdf( $encrypted_stream )['reason'], 'agreement-protection-unread' );
 
 $flagged = WPCPM_Institution_Agreement::inspect_pdf( pdf_bytes( "5 0 obj<</OpenAction 6 0 R/AA 7 0 R>>endobj\n6 0 obj<</S/JavaScript/JS(app.alert\\(1\\))>>endobj\n8 0 obj<</Type/Filespec/EmbeddedFile 9 0 R>>endobj\n" ) );
 
diff --git a/bin/test-institution-panel.php b/bin/test-institution-panel.php
index 3529d0fe..d0e9387c 100644
--- a/bin/test-institution-panel.php
+++ b/bin/test-institution-panel.php
@@ -2722,6 +2722,7 @@ ck( 'messages() names every slug the contract lists',
 		'agreement-too-big',
 		'agreement-not-pdf',
 		'agreement-encrypted',
+		'agreement-protection-unread',
 		'agreement-launch',
 		'agreement-in-review',
 		'agreement-declare',
@@ -2737,6 +2738,16 @@ ck( 'messages() names every slug the contract lists',
 	), $named ) ),
 	array() );
 
+// Scan release 2 (IDB-01): a PDF whose protection the scan cannot read is refused in words of its own, true for it,
+// at the file box; one that needs a password keeps the sentence it had, which is true for it.
+ck( 'a PDF whose protection the scan cannot read is refused in its own sentence, at the file box, beside the password one', array(
+	WPCPM_Institution_Panel::messages()['agreement-protection-unread'] ?? null,
+	WPCPM_Institution_Panel::messages()['agreement-encrypted'][1] ?? null,
+), array(
+	array( 'error', 'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.' ),
+	'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.',
+) );
+
 // Site mode (release 2): an acceptance for a school the site's list no longer holds has words of its own,
 // not the ones of a document somebody else decided.
 ck( 'a school not on the site\'s list any more is refused in its own sentence', WPCPM_Institution_Panel::messages()['agreement-unlisted'] ?? null, array( 'error', 'This institution is not on the site\'s list any more, so the agreement was not accepted. Nothing was changed.' ) );
@@ -3671,8 +3682,8 @@ $t21_cases['accepted, representative, undated']   = array( 'accepted', 'represen
 // listed, a closed stage) came after it
 // (release 2, site mode), so the old branch has no drawing of them to hold the parts to; their words are pinned in the
 // outcomes block above.
-// `agreement-reinstate-left` (1.123.102) came after it too.
-foreach ( array_diff( array_keys( WPCPM_Institution_Panel::messages() ), array( 'agreement-unlisted', 'agreement-on-file-unlisted', 'agreement-on-file-revisit', 'agreement-on-file-not-moving', 'agreement-on-file-spam', 'agreement-reinstate-left', 'agreement-reinstate-unlisted' ) ) as $t21_slug ) {
+// `agreement-reinstate-left` (1.123.102) came after it too, and so did `agreement-protection-unread` (Scan release 2).
+foreach ( array_diff( array_keys( WPCPM_Institution_Panel::messages() ), array( 'agreement-unlisted', 'agreement-on-file-unlisted', 'agreement-on-file-revisit', 'agreement-on-file-not-moving', 'agreement-on-file-spam', 'agreement-reinstate-left', 'agreement-reinstate-unlisted', 'agreement-protection-unread' ) ) as $t21_slug ) {
 	$t21_cases[ 'message ' . $t21_slug . ', none, administrator' ] = array( 'none', 'administrator', $t21_slug, '' );
 }
 foreach ( array( 'agreement-not-pdf', 'agreement-declare', 'agreement-kind', 'agreement-name', 'agreement-name-brackets', 'agreement-too-big', 'agreement-uploaded' ) as $t21_slug ) {
diff --git a/bin/test-pdf-check.php b/bin/test-pdf-check.php
index 6b8bb06b..eecba975 100644
--- a/bin/test-pdf-check.php
+++ b/bin/test-pdf-check.php
@@ -241,13 +241,13 @@ ck( 'a missing file is not a PDF and does not warn', array( WPCPM_Pdf_Check::nam
 echo "\n=== inspect(): two refusals, five flags, and the two ways round a naive search ===\n";
 ck( 'a minimal PDF passes with nothing to report', WPCPM_Pdf_Check::inspect( pdf_bytes() ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
 ck( 'an empty string is nothing to report rather than a crash', WPCPM_Pdf_Check::inspect( '' ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
-ck( '/Encrypt refuses by name', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</Encrypt 6 0 R>>endobj\n" ) ), array( 'ok' => false, 'reason' => 'agreement-encrypted', 'flags' => array() ) );
+ck( '/Encrypt refuses by name when its dictionary cannot be read (Scan release 2: the reason is that, not a password)', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</Encrypt 6 0 R>>endobj\n" ) ), array( 'ok' => false, 'reason' => 'agreement-protection-unread', 'flags' => array() ) );
 ck( '/Launch refuses by name', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/Launch/F(calc.exe)>>endobj\n" ) ), array( 'ok' => false, 'reason' => 'agreement-launch', 'flags' => array() ) );
 ck( 'a hash-escaped name is decoded first', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/L#61unch/F(calc.exe)>>endobj\n" ) )['reason'], 'agreement-launch' );
 ck( 'and a fully escaped one', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/#4C#61#75#6E#63#68>>endobj\n" ) )['reason'], 'agreement-launch' );
 ck( 'a name hidden in a deflated stream is inflated first', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</S/Launch/F(calc.exe)>>' ) ) )['reason'], 'agreement-launch' );
 ck( 'escaped and deflated at once', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</S/L#61unch>>' ) ) )['reason'], 'agreement-launch' );
-ck( '/Encrypt in a stream refuses as well', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['reason'], 'agreement-encrypted' );
+ck( '/Encrypt in a stream refuses as well', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['ok'], false );
 ck( 'a raw deflate stream with no zlib header is read too', WPCPM_Pdf_Check::inspect( pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzdeflate( '<</S/Launch>>' ) . "\nendstream endobj\n" ) )['reason'], 'agreement-launch' );
 
 $flagged = WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</OpenAction 6 0 R/AA 7 0 R>>endobj\n6 0 obj<</S/JavaScript/JS(app.alert\\(1\\))>>endobj\n8 0 obj<</Type/Filespec/EmbeddedFile 9 0 R>>endobj\n" ) );
@@ -288,6 +288,82 @@ ck(
 $lookalikes = WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/JScript/X/AArgh/Y/Launcher>>endobj\n" ) );
 ck( 'a name ends at a delimiter: /JSomething, /AArgh and /Launcher are not matches', array( $lookalikes['ok'], $lookalikes['flags'] ), array( true, array() ) );
 
+echo "\n=== A protected PDF that opens without a password (Scan release 2, IDB-01) ===\n";
+// The fixtures are Apple's: bin/fixtures/pdf/make-protected-pdfs.swift wrote them with CoreGraphics and PDFKit, so the
+// encryption read here is an implementation that is not the plugin's. Two revisions have a real file: /R 3 (RC4,
+// with a 40-bit key and with a 128-bit one) and /R 4 (AES-128). Each was written with an owner password only, which
+// opens with none and protects against changes, and with a user password too, which is needed to open the file.
+$fixture = static function ( $name ) {
+	return (string) file_get_contents( __DIR__ . '/fixtures/pdf/' . $name . '.pdf' );
+};
+$read    = static function ( $name ) use ( $fixture ) {
+	$found = WPCPM_Pdf_Check::protection( $fixture( $name ) );
+	return array( $found['handler'], $found['v'], $found['r'], $found['opens'] );
+};
+
+ck( 'a PDF with no protection has none to read', WPCPM_Pdf_Check::protection( $fixture( 'plain' ) ), array( 'handler' => '', 'v' => 0, 'r' => 0, 'opens' => true ) );
+ck( 'and passes the scan with nothing to report', WPCPM_Pdf_Check::inspect( $fixture( 'plain' ) ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
+ck( 'each fixture\'s handler, /V and /R are read off its encryption dictionary, and an owner password alone opens with the empty one', array(
+	'owner-rc4-40'  => $read( 'owner-rc4-40' ),
+	'owner-rc4-128' => $read( 'owner-rc4-128' ),
+	'owner-aes-128' => $read( 'owner-aes-128' ),
+), array(
+	'owner-rc4-40'  => array( 'Standard', 2, 3, true ),
+	'owner-rc4-128' => array( 'Standard', 2, 3, true ),
+	'owner-aes-128' => array( 'Standard', 4, 4, true ),
+) );
+ck( 'a user password does not open with the empty one, at either revision', array( $read( 'user-rc4-40' ), $read( 'user-rc4-128' ), $read( 'user-aes-128' ) ), array( array( 'Standard', 2, 3, false ), array( 'Standard', 2, 3, false ), array( 'Standard', 4, 4, false ) ) );
+
+$signed = array();
+foreach ( array( 'owner-rc4-40', 'owner-rc4-128', 'owner-aes-128' ) as $name ) {
+	$signed[ $name ] = WPCPM_Pdf_Check::inspect( $fixture( $name ) );
+}
+ck( 'a PDF protected against changes, as a signed or restricted one is, is accepted with a flag for the reviewer', $signed, array_fill_keys( array( 'owner-rc4-40', 'owner-rc4-128', 'owner-aes-128' ), array( 'ok' => true, 'reason' => '', 'flags' => array( '/Encrypt' ) ) ) );
+ck( 'and the flag says, in words, that it is protected against changes and the scan could not read inside it', $in_words( array( '/Encrypt', '/OpenAction' ) ), 'protection against changes, so the scan could not read inside it (/Encrypt), an action that runs when the file is opened (/OpenAction)' );
+
+$locked = array();
+foreach ( array( 'user-rc4-40', 'user-rc4-128', 'user-aes-128' ) as $name ) {
+	$locked[ $name ] = WPCPM_Pdf_Check::inspect( $fixture( $name ) )['reason'];
+}
+ck( 'a PDF that needs a password to open is refused as one', $locked, array_fill_keys( array( 'user-rc4-40', 'user-rc4-128', 'user-aes-128' ), 'agreement-encrypted' ) );
+
+ck( 'a protected PDF that also holds /Launch outside its encrypted streams is still refused for it', WPCPM_Pdf_Check::inspect( $fixture( 'owner-rc4-128' ) . "\n99 0 obj<</S/Launch/F(calc.exe)>>endobj\n" )['reason'], 'agreement-launch' );
+
+// The same dictionary as a producer may write it: /O and /U as literal strings with their escapes, not hex.
+$literal = static function ( $hex ) {
+	$out = '';
+	foreach ( str_split( (string) hex2bin( $hex ) ) as $byte ) {
+		$code = ord( $byte );
+		$out .= in_array( $byte, array( '(', ')', '\\' ), true ) ? '\\' . $byte : ( $code < 32 || $code > 126 ? sprintf( '\\%03o', $code ) : $byte );
+	}
+	return '(' . $out . ')';
+};
+$as_literal = preg_replace_callback( '#/(O|U) <([0-9a-f]{64})>#', static function ( $m ) use ( $literal ) { return '/' . $m[1] . ' ' . $literal( $m[2] ); }, $fixture( 'owner-rc4-128' ) );
+ck( 'its /O and /U written as literal strings with escapes read the same', array( $as_literal !== $fixture( 'owner-rc4-128' ), WPCPM_Pdf_Check::protection( $as_literal )['opens'] ), array( true, true ) );
+
+// What the check cannot read is refused, with a sentence of its own: a revision with no real fixture to prove it
+// against (/R 2, and /R 5 and 6, AES-256), a handler that is not the standard one, a dictionary it cannot find, a
+// file with no /ID.
+$swap = static function ( $from, $to ) use ( $fixture ) {
+	return str_replace( $from, $to, $fixture( 'owner-rc4-40' ) );
+};
+$unread = array(
+	'/R 2'                    => $swap( '/V 2 /R 3', '/V 1 /R 2' ),
+	'/R 5'                    => $swap( '/V 2 /R 3', '/V 5 /R 5' ),
+	'/R 6'                    => $swap( '/V 2 /R 3', '/V 5 /R 6' ),
+	'another handler'         => $swap( '/Filter /Standard', '/Filter /Adobe.PubSec' ),
+	'no dictionary to be had' => pdf_bytes( "5 0 obj<</Encrypt 6 0 R>>endobj\n" ),
+	'no /ID'                  => preg_replace( '#/ID \[[^\]]*\]#', '', $fixture( 'owner-rc4-40' ) ),
+	'a /U of the wrong size'  => preg_replace( '#/U <([0-9a-f]{32})[0-9a-f]{32}>#', '/U <$1>', $fixture( 'owner-rc4-40' ) ),
+);
+$said = array();
+foreach ( $unread as $case => $bytes ) {
+	$said[ $case ] = array( WPCPM_Pdf_Check::protection( $bytes )['opens'], WPCPM_Pdf_Check::inspect( $bytes )['reason'] );
+}
+ck( 'protection the check cannot read is refused as that, never accepted and never called a password', $said, array_fill_keys( array_keys( $unread ), array( null, 'agreement-protection-unread' ) ) );
+ck( '/Encrypt named inside a stream, with no dictionary the check can read, is refused the same way', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['reason'], 'agreement-protection-unread' );
+ck( 'the slug is a constant beside the two refusals, which stay two', array( WPCPM_Pdf_Check::REFUSE_UNREAD, WPCPM_Pdf_Check::SCAN_REFUSALS ), array( 'agreement-protection-unread', array( '/Encrypt' => 'agreement-encrypted', '/Launch' => 'agreement-launch' ) ) );
+
 echo "\n=== The budget ===\n";
 $bomb = pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', WPCPM_Pdf_Check::SCAN_MAX_STREAM + 1024 ) . '/Launch' ) . "\nendstream endobj\n" );
 $scan = WPCPM_Pdf_Check::inspect( $bomb );
diff --git a/bin/test-sponsor-agreement.php b/bin/test-sponsor-agreement.php
index 3711d495..a05e2dee 100644
--- a/bin/test-sponsor-agreement.php
+++ b/bin/test-sponsor-agreement.php
@@ -643,8 +643,15 @@ post_file( temp_file( 'Just some text.', 'pdf' ) );
 ck( 'text named .pdf is refused by its bytes', ran( 'handle_upload' ), 'agreement-not-pdf|agreement|' . $S . '|' );
 post_file( $good, 'agreement.exe' );
 ck( 'and a PDF named .exe by its name', ran( 'handle_upload' ), 'agreement-not-pdf|agreement|' . $S . '|' );
+// Scan release 2 (IDB-01): the files are Apple's, written by bin/fixtures/pdf/make-protected-pdfs.swift.
+post_file( temp_file( (string) file_get_contents( __DIR__ . '/fixtures/pdf/user-aes-128.pdf' ) ) );
+ck( 'a PDF that needs a password to open is refused with the scan\'s own reason', ran( 'handle_upload' ), 'agreement-encrypted|agreement|' . $S . '|' );
 post_file( temp_file( pdf_bytes( "2 0 obj<</Encrypt 3 0 R>>endobj\n" ) ) );
-ck( 'a password-protected PDF is refused with the scan\'s own reason', ran( 'handle_upload' ), 'agreement-encrypted|agreement|' . $S . '|' );
+ck( 'one whose protection the scan cannot read is refused with its own', ran( 'handle_upload' ), 'agreement-protection-unread|agreement|' . $S . '|' );
+ck( 'and the two are said in two sentences, each true for its file', array( WPCPM_Sponsor_Agreement::messages()['agreement-encrypted'][1] ?? null, WPCPM_Sponsor_Agreement::messages()['agreement-protection-unread'][1] ?? null ), array(
+	'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.',
+	'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.',
+) );
 post_file( temp_file( pdf_bytes( "2 0 obj<</S/Launch/F(calc.exe)>>endobj\n" ) ) );
 ck( 'and one that asks to run a program', ran( 'handle_upload' ), 'agreement-launch|agreement|' . $S . '|' );
 ck( 'nothing reached the store through any of them', $GLOBALS['journal'], array() );
diff --git a/bin/test-sponsor-report.php b/bin/test-sponsor-report.php
index 411ada72..70792473 100644
--- a/bin/test-sponsor-report.php
+++ b/bin/test-sponsor-report.php
@@ -2868,8 +2868,12 @@ post_file( temp_file( 'Just some words, and not a report.' ) );
 $refusals['text named .pdf'] = array( ran( 'handle_upload' ), flashed_status() );
 post_file( $good, 'report.exe' );
 $refusals['a PDF named .exe'] = array( ran( 'handle_upload' ), flashed_status() );
-post_file( temp_file( pdf_bytes( "2 0 obj<</Encrypt 3 0 R>>endobj\n" ) ) );
+// Scan release 2 (IDB-01): a file that needs a password is one of Apple's (bin/fixtures/pdf/make-protected-pdfs.swift);
+// an /Encrypt with no dictionary to read is protection the scan cannot read, refused in words of its own.
+post_file( temp_file( (string) file_get_contents( __DIR__ . '/fixtures/pdf/user-aes-128.pdf' ) ) );
 $refusals['password protected'] = array( ran( 'handle_upload' ), flashed_status() );
+post_file( temp_file( pdf_bytes( "2 0 obj<</Encrypt 3 0 R>>endobj\n" ) ) );
+$refusals['protected in a way the scan cannot read'] = array( ran( 'handle_upload' ), flashed_status() );
 post_file( temp_file( pdf_bytes( "2 0 obj<</S/Launch/F(calc.exe)>>endobj\n" ) ) );
 $refusals['asks to run a program'] = array( ran( 'handle_upload' ), flashed_status() );
 post_file( $good, 'report.pdf', 100, UPLOAD_ERR_INI_SIZE );
@@ -2905,6 +2909,7 @@ ck( 'the agreement\'s checks, each refusal naming its reason on the report\'s ed
 		'text named .pdf'                                        => array( $back, 'sreport-pdf-not-pdf' ),
 		'a PDF named .exe'                                       => array( $back, 'sreport-pdf-not-pdf' ),
 		'password protected'                                     => array( $back, 'sreport-pdf-encrypted' ),
+		'protected in a way the scan cannot read'                => array( $back, 'sreport-pdf-protection-unread' ),
 		'asks to run a program'                                  => array( $back, 'sreport-pdf-launch' ),
 		'over the server\'s own limit'                           => array( $back, 'sreport-pdf-too-big' ),
 		'over the form\'s limit'                                 => array( $back, 'sreport-pdf-too-big' ),
```

Two older checks change meaning and are updated, not dropped: an `/Encrypt` with no dictionary behind it, and one inside a compressed stream, are protection the scan cannot read. `bin/test-institution-panel.php` leaves the new outcome out of its old-branch parity cases, as it leaves the other outcomes that came after that branch, and pins its words in the outcomes block.

- [ ] **Step 2: Run them to verify they fail**

```text
$ php bin/test-pdf-check.php | grep 'FAIL\|Fatal'
FAIL /Encrypt refuses by name when its dictionary cannot be read (Scan release 2: the reason is that, not a password)
PHP Fatal error:  Uncaught Error: Call to undefined method WPCPM_Pdf_Check::protection()
$ php bin/test-sponsor-report.php | grep FAIL
FAIL the agreement's checks, each refusal naming its reason on the report's editor: ...
```

- [ ] **Step 3: The check and the sentences**

```diff
diff --git a/includes/class-wpcpm-pdf-check.php b/includes/class-wpcpm-pdf-check.php
index 994bf2af..2e2814b7 100644
--- a/includes/class-wpcpm-pdf-check.php
+++ b/includes/class-wpcpm-pdf-check.php
@@ -25,6 +25,8 @@ if ( ! defined( 'ABSPATH' ) ) {
  *   question and fails these, which is the whole reason all three are called.
  * - `inspect()` is a courtesy scan and is documented as one: two names refuse the file
  *   outright, five are recorded for the reviewer, and a bounded inflate is as far as it goes.
+ *   A protected file is read only as far as its encryption dictionary (`protection()`), to tell
+ *   one that opens without a password from one that needs one.
  *   What protects a reviewer is that neither module ever opens the file in a browser.
  *
  * Nothing here reads a superglobal, moves an upload or trusts a claimed type. The caller
@@ -43,7 +45,10 @@ final class WPCPM_Pdf_Check {
 	 *
 	 * Two, and only two. `/Encrypt` because a document nobody can open is not a document the
 	 * program can keep, and `/Launch` because it is an action whose only purpose is to run
-	 * something on the reader's machine. Everything else the scan finds is a flag. The two
+	 * something on the reader's machine. Since Scan release 2 (IDB-01) `/Encrypt` refuses only a
+	 * file that needs a password to open, or whose protection `protection()` cannot read
+	 * (`REFUSE_UNREAD`): one that opens without a password, as a signed or edit-restricted PDF
+	 * does, is kept with a flag. Everything else the scan finds is a flag. The two
 	 * slugs are flash keys in both modules' message maps, so the scanner names the outcome
 	 * once and neither caller translates.
 	 */
@@ -55,6 +60,27 @@ final class WPCPM_Pdf_Check {
 	/** Names recorded for the reviewer and never a refusal. */
 	const SCAN_FLAGS = array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' );
 
+	/**
+	 * The outcome of a PDF whose protection this check cannot read (Scan release 2, IDB-01): a handler
+	 * other than the standard one, a revision it has not been proved against, or a dictionary it cannot
+	 * find. Refused, since it may need a password to open, and said in words of its own, since it may not.
+	 */
+	const REFUSE_UNREAD = 'agreement-protection-unread';
+
+	/**
+	 * The revisions of the standard security handler whose empty user password this check authenticates,
+	 * each proved against a file written by Apple's PDF writers (bin/fixtures/pdf/): 3, RC4 with a 40-bit
+	 * and a 128-bit key, and 4, AES-128. Revision 2 has the same algorithm with one step less, and 5 and 6
+	 * (AES-256) another one; with no real file to prove them against, they stay refused as unread.
+	 */
+	const OPEN_REVISIONS = array( 3, 4 );
+
+	/** The 32 bytes every password is padded with, as the PDF standard gives them (ISO 32000-1, 7.6.3.3). */
+	const PASSWORD_PAD = '28bf4e5e4e758a4164004e56fffa01082e2e00b6d0683e802f0ca9fe6453697a';
+
+	/** How much of the file around the encryption dictionary is read to parse it. */
+	const DICT_MAX = 4096;
+
 	/**
 	 * What the scan noticed, in words an Administrator reads, each with the PDF's own name for it in
 	 * brackets, the one a viewer's search finds: "an action that runs when the file is opened
@@ -73,6 +99,7 @@ final class WPCPM_Pdf_Check {
 			'/OpenAction'   => __( 'an action that runs when the file is opened', 'wpcredits-program-manager' ),
 			'/AA'           => __( 'actions that run when a page or a form field is used', 'wpcredits-program-manager' ),
 			'/EmbeddedFile' => __( 'a file embedded inside it', 'wpcredits-program-manager' ),
+			'/Encrypt'      => __( 'protection against changes, so the scan could not read inside it', 'wpcredits-program-manager' ),
 		);
 		$notes = array();
 
@@ -243,17 +270,39 @@ final class WPCPM_Pdf_Check {
 			$haystack .= "\n" . self::decode_names( $stream );
 		}
 
+		$protected = false;
+
 		foreach ( self::SCAN_REFUSALS as $name => $reason ) {
-			if ( self::names_contain( $haystack, $name ) ) {
-				return array(
-					'ok'     => false,
-					'reason' => $reason,
-					'flags'  => array(),
-				);
+			if ( ! self::names_contain( $haystack, $name ) ) {
+				continue;
 			}
+
+			// A protected PDF that opens without a password, as a signed or edit-restricted one does,
+			// is one an Administrator can open, so it is kept, with a flag that the scan could not see
+			// inside its encrypted streams (Scan release 2, IDB-01). One that needs a password, or whose
+			// protection this check cannot read, is refused, each in words that are true for it.
+			// A name found with no dictionary to read behind it, as inside a compressed stream, is protection
+			// this check cannot read.
+			if ( '/Encrypt' === $name ) {
+				$found = self::protection( $bytes );
+				$opens = '' === $found['handler'] ? null : $found['opens'];
+
+				if ( true === $opens ) {
+					$protected = true;
+					continue;
+				}
+
+				$reason = null === $opens ? self::REFUSE_UNREAD : $reason;
+			}
+
+			return array(
+				'ok'     => false,
+				'reason' => $reason,
+				'flags'  => array(),
+			);
 		}
 
-		$flags = array();
+		$flags = $protected ? array( '/Encrypt' ) : array();
 
 		foreach ( self::SCAN_FLAGS as $name ) {
 			if ( self::names_contain( $haystack, $name ) ) {
@@ -268,6 +317,353 @@ final class WPCPM_Pdf_Check {
 		);
 	}
 
+	/**
+	 * What protects a PDF, read off its encryption dictionary, and whether it opens without a password.
+	 *
+	 * `opens` is true for a file with no `/Encrypt` in its trailer, and for one whose standard security
+	 * handler authenticates the empty user password at a revision in `OPEN_REVISIONS`, as the PDF standard
+	 * does it (ISO 32000-1, 7.6.3.3 and 7.6.3.4, algorithms 2 and 5): such a file opens in any viewer and
+	 * is protected against changes only. It is false when the empty password fails there: the file needs
+	 * a password to open. It is null for anything this check cannot read: no dictionary to be had, another
+	 * handler, another revision, a missing `/ID` or an `/O` or `/U` of the wrong size. Nothing is
+	 * decrypted or inflated: the authentication reads three strings and a number from one dictionary.
+	 *
+	 * @param string $bytes The file's contents.
+	 * @return array{handler: string, v: int, r: int, opens: bool|null}
+	 */
+	public static function protection( $bytes ) {
+		$bytes = (string) $bytes;
+		$found = array(
+			'handler' => '',
+			'v'       => 0,
+			'r'       => 0,
+			'opens'   => true,
+		);
+
+		$dict = self::encrypt_dictionary( $bytes );
+
+		if ( null === $dict ) {
+			$found['opens'] = self::names_contain( self::decode_names( $bytes ), '/Encrypt' ) ? null : true;
+
+			return $found;
+		}
+
+		$top = self::top_level( $dict );
+
+		$found['handler'] = preg_match( '#/Filter\s*/([A-Za-z0-9.]+)#', $top, $m ) ? $m[1] : '';
+		$found['v']       = preg_match( '#/V\s+(\d+)#', $top, $m ) ? (int) $m[1] : 0;
+		$found['r']       = preg_match( '#/R\s+(\d+)#', $top, $m ) ? (int) $m[1] : 0;
+		$found['opens']   = null;
+
+		if ( 'Standard' !== $found['handler'] || ! in_array( $found['r'], self::OPEN_REVISIONS, true ) ) {
+			return $found;
+		}
+
+		$owner = self::string_after( $top, '/O' );
+		$user  = self::string_after( $top, '/U' );
+		$id    = self::first_id( $bytes );
+
+		if ( ! preg_match( '#/P\s+(-?\d+)#', $top, $m ) || null === $owner || null === $user || null === $id || 32 !== strlen( $owner ) || 32 !== strlen( $user ) ) {
+			return $found;
+		}
+
+		$permissions = (int) $m[1];
+
+		// The key's length: /Length in bits at /V 2, 40 when it is not given; always 128 bits at /V 4.
+		$bits = 4 === $found['v'] ? 128 : ( preg_match( '#/Length\s+(\d+)#', $top, $len ) ? (int) $len[1] : 40 );
+
+		if ( $bits < 40 || $bits > 128 || 0 !== $bits % 8 || ( 4 === $found['r'] && 4 !== $found['v'] ) || ( 3 === $found['r'] && 2 !== $found['v'] ) ) {
+			return $found;
+		}
+
+		$metadata = 4 === $found['r'] && preg_match( '#/EncryptMetadata\s+false#', $top ) ? "\xff\xff\xff\xff" : '';
+		$pad      = (string) hex2bin( self::PASSWORD_PAD );
+
+		// Algorithm 2, with the empty password: the padding alone, then the owner string, the
+		// permissions as four bytes low first, the file's first ID, and the metadata bytes at /R 4.
+		$length = (int) ( $bits / 8 );
+		$hash   = md5( $pad . $owner . pack( 'V', $permissions & 0xFFFFFFFF ) . $id . $metadata, true );
+
+		for ( $round = 0; $round < 50; $round++ ) {
+			$hash = md5( substr( $hash, 0, $length ), true );
+		}
+
+		$key = substr( $hash, 0, $length );
+
+		// Algorithm 5: the padding and the ID hashed, then RC4 with the key, then 19 times more with the
+		// key's bytes each XORed with the round. The first 16 bytes match /U when the password opens it.
+		$check = self::rc4( $key, md5( $pad . $id, true ) );
+
+		for ( $round = 1; $round <= 19; $round++ ) {
+			$check = self::rc4( $key ^ str_repeat( chr( $round ), $length ), $check );
+		}
+
+		$found['opens'] = hash_equals( substr( $user, 0, 16 ), $check );
+
+		return $found;
+	}
+
+	/**
+	 * The encryption dictionary the file's last trailer names, as text, or null when there is none to read.
+	 *
+	 * The last `/Encrypt` reference wins, as the last trailer of a file updated in increments does, and
+	 * the last definition of the object it names. A dictionary written in the trailer itself is read too.
+	 * The dictionary is never in an object stream (ISO 32000-1, 7.5.7), so it is plain text in the file.
+	 *
+	 * @param string $bytes The file's contents.
+	 * @return string|null
+	 */
+	private static function encrypt_dictionary( $bytes ) {
+		if ( preg_match_all( '#/Encrypt\s*(?:(\d+)\s+(\d+)\s+R|(<<))#', $bytes, $refs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) < 1 ) {
+			return null;
+		}
+
+		$last = end( $refs );
+
+		if ( isset( $last[3] ) && '<<' === $last[3][0] ) {
+			return self::dictionary_at( $bytes, (int) $last[3][1] );
+		}
+
+		$object = (int) $last[1][0];
+		$gen    = (int) $last[2][0];
+
+		if ( preg_match_all( '#(?<![0-9])' . $object . '\s+' . $gen . '\s+obj\s*#', $bytes, $defs, PREG_OFFSET_CAPTURE ) < 1 ) {
+			return null;
+		}
+
+		$def = end( $defs[0] );
+		$at  = (int) $def[1] + strlen( $def[0] );
+
+		return '<<' === substr( $bytes, $at, 2 ) ? self::dictionary_at( $bytes, $at ) : null;
+	}
+
+	/**
+	 * The dictionary that opens at an offset, to its matching `>>`, within `DICT_MAX` bytes; null past them.
+	 *
+	 * @param string $bytes The file's contents.
+	 * @param int    $at    Where its `<<` is.
+	 * @return string|null
+	 */
+	private static function dictionary_at( $bytes, $at ) {
+		$text  = substr( $bytes, $at, self::DICT_MAX );
+		$depth = 0;
+		$size  = strlen( $text );
+
+		for ( $i = 0; $i < $size; $i++ ) {
+			$two = substr( $text, $i, 2 );
+
+			if ( '(' === $text[ $i ] ) {
+				$i = self::literal_end( $text, $i );
+			} elseif ( '<<' === $two ) {
+				++$depth;
+				++$i;
+			} elseif ( '>>' === $two ) {
+				--$depth;
+				++$i;
+
+				if ( 0 === $depth ) {
+					return substr( $text, 0, $i + 1 );
+				}
+			}
+		}
+
+		return null;
+	}
+
+	/**
+	 * A dictionary's own level: its nested dictionaries taken out, so a key is read where it belongs
+	 * (the crypt filter's /Length 16 is not the dictionary's /Length).
+	 *
+	 * @param string $dict The dictionary, `<<` to `>>`.
+	 * @return string
+	 */
+	private static function top_level( $dict ) {
+		$out   = '';
+		$depth = 0;
+		$size  = strlen( $dict );
+
+		for ( $i = 0; $i < $size; $i++ ) {
+			$two = substr( $dict, $i, 2 );
+
+			if ( '(' === $dict[ $i ] ) {
+				$end = self::literal_end( $dict, $i );
+
+				if ( $depth <= 1 ) {
+					$out .= substr( $dict, $i, $end - $i + 1 );
+				}
+
+				$i = $end;
+			} elseif ( '<<' === $two ) {
+				++$depth;
+				++$i;
+				$out .= 1 === $depth ? '<<' : ' ';
+			} elseif ( '>>' === $two ) {
+				$out .= 1 === $depth ? '>>' : ' ';
+				--$depth;
+				++$i;
+			} elseif ( $depth <= 1 ) {
+				$out .= $dict[ $i ];
+			}
+		}
+
+		return $out;
+	}
+
+	/**
+	 * Where a literal string that opens at an offset ends: its balanced `)`, its escapes skipped.
+	 *
+	 * @param string $text Text holding the string.
+	 * @param int    $at   Where its `(` is.
+	 * @return int The offset of its `)`, or the text's last offset when it is not closed.
+	 */
+	private static function literal_end( $text, $at ) {
+		$depth = 0;
+		$size  = strlen( $text );
+
+		for ( $i = $at; $i < $size; $i++ ) {
+			if ( '\\' === $text[ $i ] ) {
+				++$i;
+			} elseif ( '(' === $text[ $i ] ) {
+				++$depth;
+			} elseif ( ')' === $text[ $i ] ) {
+				--$depth;
+
+				if ( 0 === $depth ) {
+					return $i;
+				}
+			}
+		}
+
+		return $size - 1;
+	}
+
+	/**
+	 * The string a key holds, as bytes: a hex string or a literal one with its escapes undone; null for
+	 * none.
+	 *
+	 * @param string $text A dictionary's own level.
+	 * @param string $key  The key, slash included.
+	 * @return string|null
+	 */
+	private static function string_after( $text, $key ) {
+		if ( ! preg_match( '#' . preg_quote( $key, '#' ) . '(?![0-9A-Za-z])\s*([<(])#', $text, $m, PREG_OFFSET_CAPTURE ) ) {
+			return null;
+		}
+
+		$at = (int) $m[1][1];
+
+		if ( '<' === $m[1][0] ) {
+			$end = strpos( $text, '>', $at );
+
+			if ( false === $end ) {
+				return null;
+			}
+
+			$hex = (string) preg_replace( '/\s+/', '', substr( $text, $at + 1, $end - $at - 1 ) );
+
+			if ( ! preg_match( '/^[0-9A-Fa-f]*$/', $hex ) ) {
+				return null;
+			}
+
+			return (string) hex2bin( 0 === strlen( $hex ) % 2 ? $hex : $hex . '0' );
+		}
+
+		return self::unescape( substr( $text, $at + 1, self::literal_end( $text, $at ) - $at - 1 ) );
+	}
+
+	/**
+	 * A literal string's escapes undone (ISO 32000-1, 7.3.4.2): the named ones, up to three octal digits,
+	 * an escaped line end that is no character, and a bare line end read as one line feed.
+	 *
+	 * @param string $raw The bytes between the parentheses.
+	 * @return string
+	 */
+	private static function unescape( $raw ) {
+		$named = array(
+			'n' => "\n",
+			'r' => "\r",
+			't' => "\t",
+			'b' => "\x08",
+			'f' => "\x0c",
+		);
+
+		return (string) preg_replace_callback(
+			'/\\\\([0-7]{1,3}|\r\n|.)|\r\n?/s',
+			static function ( $m ) use ( $named ) {
+				if ( '\\' !== $m[0][0] ) {
+					return "\n";
+				}
+
+				$c = $m[1];
+
+				if ( preg_match( '/^[0-7]+$/', $c ) ) {
+					return chr( octdec( $c ) & 0xFF );
+				}
+
+				if ( "\r\n" === $c || "\n" === $c || "\r" === $c ) {
+					return '';
+				}
+
+				return isset( $named[ $c ] ) ? $named[ $c ] : $c;
+			},
+			(string) $raw
+		);
+	}
+
+	/**
+	 * The first of the file's two IDs, from its last trailer, as bytes; null when it has none.
+	 *
+	 * @param string $bytes The file's contents.
+	 * @return string|null
+	 */
+	private static function first_id( $bytes ) {
+		if ( preg_match_all( '#/ID\s*\[#', $bytes, $ids, PREG_OFFSET_CAPTURE ) < 1 ) {
+			return null;
+		}
+
+		$last = end( $ids[0] );
+
+		return self::string_after( '/ID ' . substr( $bytes, (int) $last[1] + strlen( $last[0] ), 512 ), '/ID' );
+	}
+
+	/**
+	 * RC4, which the standard handler's revisions 2 to 4 are built on, for the 32 bytes of a check.
+	 *
+	 * Written out, since OpenSSL 3 keeps the cipher in a provider most hosts do not load.
+	 *
+	 * @param string $key  The key, 5 to 16 bytes.
+	 * @param string $data The bytes.
+	 * @return string
+	 */
+	private static function rc4( $key, $data ) {
+		$s   = range( 0, 255 );
+		$j   = 0;
+		$len = strlen( $key );
+
+		for ( $i = 0; $i < 256; $i++ ) {
+			$j       = ( $j + $s[ $i ] + ord( $key[ $i % $len ] ) ) % 256;
+			$t       = $s[ $i ];
+			$s[ $i ] = $s[ $j ];
+			$s[ $j ] = $t;
+		}
+
+		$out  = '';
+		$i    = 0;
+		$j    = 0;
+		$size = strlen( $data );
+
+		for ( $n = 0; $n < $size; $n++ ) {
+			$i       = ( $i + 1 ) % 256;
+			$j       = ( $j + $s[ $i ] ) % 256;
+			$t       = $s[ $i ];
+			$s[ $i ] = $s[ $j ];
+			$s[ $j ] = $t;
+			$out    .= chr( ord( $data[ $n ] ) ^ $s[ ( $s[ $i ] + $s[ $j ] ) % 256 ] );
+		}
+
+		return $out;
+	}
+
 	/**
 	 * Undo PDF's `#xx` name escapes.
 	 *
diff --git a/includes/modules/class-wpcpm-institution-panel.php b/includes/modules/class-wpcpm-institution-panel.php
index de4d66a9..0590ba72 100644
--- a/includes/modules/class-wpcpm-institution-panel.php
+++ b/includes/modules/class-wpcpm-institution-panel.php
@@ -179,6 +179,8 @@ class WPCPM_Institution_Panel {
 			'agreement-file'               => array( 'error', __( 'Nothing was uploaded. The file passed every check and this site could not store it, which is this site\'s fault and not yours. Nothing was kept. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
 			'agreement-gone'               => array( 'error', __( 'Nothing happened. That document is no longer waiting for review: somebody else has accepted, returned or withdrawn it since this page was drawn. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
 			'agreement-encrypted'          => array( 'error', __( 'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.', 'wpcredits-program-manager' ) ),
+			// Scan release 2 (IDB-01): protection the scan cannot read, which may need a password.
+			'agreement-protection-unread'  => array( 'error', __( 'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.', 'wpcredits-program-manager' ) ),
 			'agreement-launch'             => array( 'error', __( 'Nothing was uploaded. That PDF asks to run a program when it is opened, which a signed agreement has no reason to do. Print it to a new PDF and upload that instead.', 'wpcredits-program-manager' ) ),
 			'agreement-in-review'          => array( 'error', __( 'Nothing was uploaded. A signed agreement from this institution is already waiting for review. Withdraw it first if it was the wrong file.', 'wpcredits-program-manager' ) ),
 			'agreement-declare'            => array( 'error', __( 'Nothing was uploaded. Tick the box to say the document you are uploading is the signed one.', 'wpcredits-program-manager' ) ),
@@ -1453,6 +1455,7 @@ class WPCPM_Institution_Panel {
 			'agreement-no-file'       => 'file',
 			'agreement-file'          => 'file',
 			'agreement-encrypted'     => 'file',
+			'agreement-protection-unread' => 'file',
 			'agreement-launch'        => 'file',
 			'agreement-declare'       => 'signed',
 			'agreement-kind'          => 'kind',
@@ -1886,7 +1889,7 @@ class WPCPM_Institution_Panel {
 		}
 
 		$forms = array(
-			'upload'   => array( 'agreement-too-big', 'agreement-not-pdf', 'agreement-no-file', 'agreement-file', 'agreement-encrypted', 'agreement-launch', 'agreement-in-review', 'agreement-declare', 'agreement-kind' ),
+			'upload'   => array( 'agreement-too-big', 'agreement-not-pdf', 'agreement-no-file', 'agreement-file', 'agreement-encrypted', 'agreement-protection-unread', 'agreement-launch', 'agreement-in-review', 'agreement-declare', 'agreement-kind' ),
 			'generate' => array( 'agreement-name', 'agreement-name-brackets', 'agreement-generate-in-review', 'agreement-generate-standing', 'agreement-generate-not-saved' ),
 			'on-file'  => array( 'agreement-link', 'agreement-standing', 'agreement-unknown', 'agreement-on-file-unlisted', 'agreement-on-file-revisit', 'agreement-on-file-not-moving', 'agreement-on-file-spam' ),
 		);
diff --git a/includes/modules/class-wpcpm-sponsor-agreement.php b/includes/modules/class-wpcpm-sponsor-agreement.php
index a2e9ab38..2cb89dfd 100644
--- a/includes/modules/class-wpcpm-sponsor-agreement.php
+++ b/includes/modules/class-wpcpm-sponsor-agreement.php
@@ -286,6 +286,8 @@ final class WPCPM_Sponsor_Agreement {
 			'agreement-no-file'   => array( 'error', __( 'Nothing was uploaded. No file arrived with the form. Choose the signed PDF and press the button again.', 'wpcredits-program-manager' ) ),
 			'agreement-file'      => array( 'error', __( 'Nothing was uploaded. The file passed every check and this site could not store it, which is this site\'s fault and not yours. Nothing was kept. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
 			'agreement-encrypted' => array( 'error', __( 'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.', 'wpcredits-program-manager' ) ),
+			// Scan release 2 (IDB-01): protection the scan cannot read, which may need a password.
+			'agreement-protection-unread' => array( 'error', __( 'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.', 'wpcredits-program-manager' ) ),
 			'agreement-launch'    => array( 'error', __( 'Nothing was uploaded. That PDF asks to run a program when it is opened, which a signed agreement has no reason to do. Print it to a new PDF and upload that instead.', 'wpcredits-program-manager' ) ),
 			'agreement-in-review' => array( 'error', __( 'Nothing was uploaded. An agreement from your company is already waiting for review. Withdraw it first if it was the wrong file.', 'wpcredits-program-manager' ) ),
 			'agreement-busy'      => array( 'error', __( 'Nothing was saved. Either another change to this agreement was in flight, or your company has used up the uploads one day allows. Try again in a moment, and tomorrow if it happens again.', 'wpcredits-program-manager' ) ),
diff --git a/includes/modules/class-wpcpm-sponsor-report-files.php b/includes/modules/class-wpcpm-sponsor-report-files.php
index 947d0dda..90e23f50 100644
--- a/includes/modules/class-wpcpm-sponsor-report-files.php
+++ b/includes/modules/class-wpcpm-sponsor-report-files.php
@@ -120,6 +120,8 @@ final class WPCPM_Sponsor_Report_Files {
 			'sreport-pdf-no-file'   => array( 'error', __( 'Nothing was attached. No file arrived with the form. Choose the PDF and press the button again.', 'wpcredits-program-manager' ) ),
 			'sreport-pdf-not-pdf'   => array( 'error', __( 'Nothing was attached. That file is not a PDF. Save or export the report as a PDF and attach it again.', 'wpcredits-program-manager' ) ),
 			'sreport-pdf-encrypted' => array( 'error', __( 'Nothing was attached. That PDF is password protected, so the sponsor could not open it. Save an unprotected copy and attach that instead.', 'wpcredits-program-manager' ) ),
+			// Scan release 2 (IDB-01): protection the scan cannot read, which may need a password.
+			'sreport-pdf-protection-unread' => array( 'error', __( 'Nothing was attached. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and attach that instead.', 'wpcredits-program-manager' ) ),
 			'sreport-pdf-launch'    => array( 'error', __( 'Nothing was attached. That PDF asks to run a program when it is opened, which a report has no reason to do. Print it to a new PDF and attach that instead.', 'wpcredits-program-manager' ) ),
 			'sreport-pdf-file'      => array( 'error', __( 'Nothing was attached, and the report keeps what it had. The file passed every check and this site could not store it. Try again in a moment.', 'wpcredits-program-manager' ) ),
 			'sreport-pdf-none'      => array( 'info', __( 'Nothing was removed. That report has no PDF.', 'wpcredits-program-manager' ) ),
@@ -1111,6 +1113,11 @@ final class WPCPM_Sponsor_Report_Files {
 	 * @return string A key of `manager_messages()`.
 	 */
 	private static function scan_outcome( $reason ) {
+		// A protection the scan cannot read is a refusal beside the two, with words of its own (Scan release 2).
+		if ( WPCPM_Pdf_Check::REFUSE_UNREAD === $reason ) {
+			return 'sreport-pdf-protection-unread';
+		}
+
 		$outcomes = array(
 			'/Encrypt' => 'sreport-pdf-encrypted',
 			'/Launch'  => 'sreport-pdf-launch',
```

And the standards' pass over the same files (scratch commit `7e81d6a2`): the messages maps realigned for the longer key (`phpcbf --sniffs=WordPress.Arrays.MultipleStatementAlignment`, nothing else), and RC4's first counter written from the loop's index, since the standard refuses `$i = ( $i + 1 ) % 256` and `++$i % 256` alike; the real fixtures prove it unchanged:

```diff
diff --git a/includes/class-wpcpm-pdf-check.php b/includes/class-wpcpm-pdf-check.php
index 2e2814b7..456c75d2 100644
--- a/includes/class-wpcpm-pdf-check.php
+++ b/includes/class-wpcpm-pdf-check.php
@@ -653,7 +653,7 @@ final class WPCPM_Pdf_Check {
 		$size = strlen( $data );
 
 		for ( $n = 0; $n < $size; $n++ ) {
-			$i       = ( $i + 1 ) % 256;
+			$i       = ( $n + 1 ) % 256;
 			$j       = ( $j + $s[ $i ] ) % 256;
 			$t       = $s[ $i ];
 			$s[ $i ] = $s[ $j ];
diff --git a/includes/modules/class-wpcpm-institution-panel.php b/includes/modules/class-wpcpm-institution-panel.php
index 08e404ee..75cde7ff 100644
--- a/includes/modules/class-wpcpm-institution-panel.php
+++ b/includes/modules/class-wpcpm-institution-panel.php
@@ -1450,18 +1450,18 @@ class WPCPM_Institution_Panel {
 	 */
 	private static function refused_box( $status ) {
 		$boxes = array(
-			'agreement-too-big'       => 'file',
-			'agreement-not-pdf'       => 'file',
-			'agreement-no-file'       => 'file',
-			'agreement-file'          => 'file',
-			'agreement-encrypted'     => 'file',
+			'agreement-too-big'           => 'file',
+			'agreement-not-pdf'           => 'file',
+			'agreement-no-file'           => 'file',
+			'agreement-file'              => 'file',
+			'agreement-encrypted'         => 'file',
 			'agreement-protection-unread' => 'file',
-			'agreement-launch'        => 'file',
-			'agreement-declare'       => 'signed',
-			'agreement-kind'          => 'kind',
-			'agreement-name'          => 'name',
-			'agreement-name-brackets' => 'name',
-			'agreement-link'          => 'drive',
+			'agreement-launch'            => 'file',
+			'agreement-declare'           => 'signed',
+			'agreement-kind'              => 'kind',
+			'agreement-name'              => 'name',
+			'agreement-name-brackets'     => 'name',
+			'agreement-link'              => 'drive',
 		);
 
 		return isset( $boxes[ (string) $status ] ) ? $boxes[ (string) $status ] : '';
diff --git a/includes/modules/class-wpcpm-sponsor-agreement.php b/includes/modules/class-wpcpm-sponsor-agreement.php
index 0b2c1b7c..d8b9fca9 100644
--- a/includes/modules/class-wpcpm-sponsor-agreement.php
+++ b/includes/modules/class-wpcpm-sponsor-agreement.php
@@ -271,10 +271,10 @@ final class WPCPM_Sponsor_Agreement {
 		$max_mb = max( 1, (int) WPCPM_Settings::get_value( 'agreement_max_mb', 10 ) );
 
 		return array(
-			'agreement-uploaded'  => array( 'success', __( 'Your signed agreement is uploaded. An Administrator reads it and you will get an email either way.', 'wpcredits-program-manager' ) ),
-			'agreement-withdrawn' => array( 'success', __( 'The agreement is withdrawn and its file is deleted. Upload another whenever you are ready.', 'wpcredits-program-manager' ) ),
-			'agreement-declare'   => array( 'error', __( 'Nothing was uploaded. Tick the box to say the document you are uploading is the signed one.', 'wpcredits-program-manager' ) ),
-			'agreement-too-big'   => array(
+			'agreement-uploaded'          => array( 'success', __( 'Your signed agreement is uploaded. An Administrator reads it and you will get an email either way.', 'wpcredits-program-manager' ) ),
+			'agreement-withdrawn'         => array( 'success', __( 'The agreement is withdrawn and its file is deleted. Upload another whenever you are ready.', 'wpcredits-program-manager' ) ),
+			'agreement-declare'           => array( 'error', __( 'Nothing was uploaded. Tick the box to say the document you are uploading is the signed one.', 'wpcredits-program-manager' ) ),
+			'agreement-too-big'           => array(
 				'error',
 				sprintf(
 					/* translators: %s: the largest upload the site accepts, in megabytes. */
@@ -282,17 +282,17 @@ final class WPCPM_Sponsor_Agreement {
 					number_format_i18n( $max_mb )
 				),
 			),
-			'agreement-not-pdf'   => array( 'error', __( 'Nothing was uploaded. That file is not a PDF. Save or export the signed agreement as a PDF and upload it again.', 'wpcredits-program-manager' ) ),
-			'agreement-no-file'   => array( 'error', __( 'Nothing was uploaded. No file arrived with the form. Choose the signed PDF and press the button again.', 'wpcredits-program-manager' ) ),
-			'agreement-file'      => array( 'error', __( 'Nothing was uploaded. The file passed every check and this site could not store it, which is this site\'s fault and not yours. Nothing was kept. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
-			'agreement-encrypted' => array( 'error', __( 'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.', 'wpcredits-program-manager' ) ),
+			'agreement-not-pdf'           => array( 'error', __( 'Nothing was uploaded. That file is not a PDF. Save or export the signed agreement as a PDF and upload it again.', 'wpcredits-program-manager' ) ),
+			'agreement-no-file'           => array( 'error', __( 'Nothing was uploaded. No file arrived with the form. Choose the signed PDF and press the button again.', 'wpcredits-program-manager' ) ),
+			'agreement-file'              => array( 'error', __( 'Nothing was uploaded. The file passed every check and this site could not store it, which is this site\'s fault and not yours. Nothing was kept. Try again, and tell your program contact if it happens twice.', 'wpcredits-program-manager' ) ),
+			'agreement-encrypted'         => array( 'error', __( 'Nothing was uploaded. That PDF is password protected, so an Administrator could not open it. Save an unprotected copy and upload that instead.', 'wpcredits-program-manager' ) ),
 			// Scan release 2 (IDB-01): protection the scan cannot read, which may need a password.
 			'agreement-protection-unread' => array( 'error', __( 'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.', 'wpcredits-program-manager' ) ),
-			'agreement-launch'    => array( 'error', __( 'Nothing was uploaded. That PDF asks to run a program when it is opened, which a signed agreement has no reason to do. Print it to a new PDF and upload that instead.', 'wpcredits-program-manager' ) ),
-			'agreement-in-review' => array( 'error', __( 'Nothing was uploaded. An agreement from your company is already waiting for review. Withdraw it first if it was the wrong file.', 'wpcredits-program-manager' ) ),
-			'agreement-busy'      => array( 'error', __( 'Nothing was saved. Either another change to this agreement was in flight, or your company has used up the uploads one day allows. Try again in a moment, and tomorrow if it happens again.', 'wpcredits-program-manager' ) ),
-			'agreement-gone'      => array( 'error', __( 'Nothing happened. That document is no longer waiting for review: somebody has accepted, returned or withdrawn it since this page was drawn. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
-			'refused'             => array( 'error', __( 'That is not something your account can do here.', 'wpcredits-program-manager' ) ),
+			'agreement-launch'            => array( 'error', __( 'Nothing was uploaded. That PDF asks to run a program when it is opened, which a signed agreement has no reason to do. Print it to a new PDF and upload that instead.', 'wpcredits-program-manager' ) ),
+			'agreement-in-review'         => array( 'error', __( 'Nothing was uploaded. An agreement from your company is already waiting for review. Withdraw it first if it was the wrong file.', 'wpcredits-program-manager' ) ),
+			'agreement-busy'              => array( 'error', __( 'Nothing was saved. Either another change to this agreement was in flight, or your company has used up the uploads one day allows. Try again in a moment, and tomorrow if it happens again.', 'wpcredits-program-manager' ) ),
+			'agreement-gone'              => array( 'error', __( 'Nothing happened. That document is no longer waiting for review: somebody has accepted, returned or withdrawn it since this page was drawn. Reload the page to see where it got to.', 'wpcredits-program-manager' ) ),
+			'refused'                     => array( 'error', __( 'That is not something your account can do here.', 'wpcredits-program-manager' ) ),
 		);
 	}
 
diff --git a/includes/modules/class-wpcpm-sponsor-report-files.php b/includes/modules/class-wpcpm-sponsor-report-files.php
index 0f0ffd5f..8b7a3486 100644
--- a/includes/modules/class-wpcpm-sponsor-report-files.php
+++ b/includes/modules/class-wpcpm-sponsor-report-files.php
@@ -106,10 +106,10 @@ final class WPCPM_Sponsor_Report_Files {
 		$max_mb = max( 1, (int) WPCPM_Settings::get_value( 'agreement_max_mb', 10 ) );
 
 		return array(
-			'sreport-pdf-attached'  => array( 'success', __( 'The PDF is attached to the report.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-replaced'  => array( 'success', __( 'The PDF is replaced, and the file it replaced is deleted.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-removed'   => array( 'success', __( 'The PDF is removed from the report and deleted.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-too-big'   => array(
+			'sreport-pdf-attached'          => array( 'success', __( 'The PDF is attached to the report.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-replaced'          => array( 'success', __( 'The PDF is replaced, and the file it replaced is deleted.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-removed'           => array( 'success', __( 'The PDF is removed from the report and deleted.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-too-big'           => array(
 				'error',
 				sprintf(
 					/* translators: %s: the largest upload the site accepts, in megabytes. */
@@ -117,15 +117,15 @@ final class WPCPM_Sponsor_Report_Files {
 					number_format_i18n( $max_mb )
 				),
 			),
-			'sreport-pdf-no-file'   => array( 'error', __( 'Nothing was attached. No file arrived with the form. Choose the PDF and press the button again.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-not-pdf'   => array( 'error', __( 'Nothing was attached. That file is not a PDF. Save or export the report as a PDF and attach it again.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-encrypted' => array( 'error', __( 'Nothing was attached. That PDF is password protected, so the sponsor could not open it. Save an unprotected copy and attach that instead.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-no-file'           => array( 'error', __( 'Nothing was attached. No file arrived with the form. Choose the PDF and press the button again.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-not-pdf'           => array( 'error', __( 'Nothing was attached. That file is not a PDF. Save or export the report as a PDF and attach it again.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-encrypted'         => array( 'error', __( 'Nothing was attached. That PDF is password protected, so the sponsor could not open it. Save an unprotected copy and attach that instead.', 'wpcredits-program-manager' ) ),
 			// Scan release 2 (IDB-01): protection the scan cannot read, which may need a password.
 			'sreport-pdf-protection-unread' => array( 'error', __( 'Nothing was attached. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and attach that instead.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-launch'    => array( 'error', __( 'Nothing was attached. That PDF asks to run a program when it is opened, which a report has no reason to do. Print it to a new PDF and attach that instead.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-file'      => array( 'error', __( 'Nothing was attached, and the report keeps what it had. The file passed every check and this site could not store it. Try again in a moment.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-none'      => array( 'info', __( 'Nothing was removed. That report has no PDF.', 'wpcredits-program-manager' ) ),
-			'sreport-pdf-gone'      => array( 'error', __( 'Nothing was changed. That report is not on this site anymore.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-launch'            => array( 'error', __( 'Nothing was attached. That PDF asks to run a program when it is opened, which a report has no reason to do. Print it to a new PDF and attach that instead.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-file'              => array( 'error', __( 'Nothing was attached, and the report keeps what it had. The file passed every check and this site could not store it. Try again in a moment.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-none'              => array( 'info', __( 'Nothing was removed. That report has no PDF.', 'wpcredits-program-manager' ) ),
+			'sreport-pdf-gone'              => array( 'error', __( 'Nothing was changed. That report is not on this site anymore.', 'wpcredits-program-manager' ) ),
 		);
 	}
 
```

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-pdf-check.php | tail -1
ALL PASS (56 checks)
$ php bin/test-sponsor-agreement.php | tail -1
ALL PASS (232 checks)
$ php bin/test-institution-agreement.php | tail -1
ALL PASS
$ php bin/test-institution-panel.php | tail -1
ALL PASS
$ php bin/test-sponsor-report.php | tail -1
ALL PASS (230 checks)
```

- [ ] **Step 4b: The check reads within a fixed bound, and /V 4 only with AESV2 (fix round of 3 December, F1 and F4).** `encrypt_dictionary()` and `first_id()` ran `preg_match_all()` over the whole file, which a file that repeats `/Encrypt`, an object's definition or `/ID` for megabytes turns into hundreds of megabytes, and the upload limit's 10 MB into a fatal error. Now the last `/Encrypt` and the last `/ID` are found with `strrpos()` and matched at that offset only (`last_at()`), and the object's definition is walked forward with `preg_match()` and an offset, one match kept; each walk stops after `WALK_MAX_STEPS` (256) places, and past that the protection is unread. An `/Encrypt` written with `#`-escapes is found without a decoded copy of the file (`escaped_name()`). At `/V 4` the key's length is the crypt filter's: a standard filter whose `/CFM` is not `/AESV2` is unread. The checks measure the peak each call adds against 1 MB, with `memory_reset_peak_usage()`, never the suite's own limit. Scratch commits `2d061d59` and `f7a2fcf5`, the second the walk as a `while` loop for the standards check (the hunk below is the two together).

```diff
diff --git a/bin/test-pdf-check.php b/bin/test-pdf-check.php
index eecba975..03465663 100644
--- a/bin/test-pdf-check.php
+++ b/bin/test-pdf-check.php
@@ -361,6 +361,43 @@ foreach ( $unread as $case => $bytes ) {
 	$said[ $case ] = array( WPCPM_Pdf_Check::protection( $bytes )['opens'], WPCPM_Pdf_Check::inspect( $bytes )['reason'] );
 }
 ck( 'protection the check cannot read is refused as that, never accepted and never called a password', $said, array_fill_keys( array_keys( $unread ), array( null, 'agreement-protection-unread' ) ) );
+// Scan release 2, fix round: at /V 4 the key's length is the crypt filter's, and the one filter proved is AES-128.
+ck( 'at /V 4, a standard crypt filter that is not /AESV2 is unread, never guessed', array(
+	WPCPM_Pdf_Check::protection( str_replace( '/CFM /AESV2', '/CFM /V2', $fixture( 'owner-aes-128' ) ) )['opens'],
+	WPCPM_Pdf_Check::protection( str_replace( '/CFM /AESV2', '/CFM /None', $fixture( 'owner-aes-128' ) ) )['opens'],
+	WPCPM_Pdf_Check::protection( $fixture( 'owner-aes-128' ) )['opens'],
+), array( null, null, true ) );
+
+// Scan release 2, fix round: the protection check reads no more of the file than it must, whatever the file repeats.
+// Each call is measured by the peak it adds, against a fixed budget, never against the suite's own memory limit.
+$peak_of = static function ( $bytes ) {
+	if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
+		return array( WPCPM_Pdf_Check::protection( $bytes )['opens'], 0 );
+	}
+	memory_reset_peak_usage();
+	$before = memory_get_usage();
+	$opens  = WPCPM_Pdf_Check::protection( $bytes )['opens'];
+	return array( $opens, memory_get_peak_usage() - $before );
+};
+$budget  = 1048576;
+$floods  = array(
+	'4 MB of /Encrypt 1 0 R'                => "%PDF-1.4\n" . str_repeat( "/Encrypt 1 0 R\n", 280000 ),
+	'4 MB of 1 0 obj behind one trailer'    => "%PDF-1.4\n" . str_repeat( "1 0 obj\n", 520000 ) . "trailer<</Encrypt 1 0 R>>\n%%EOF",
+	'4 MB of /ID after a readable trailer'  => $fixture( 'owner-rc4-40' ) . str_repeat( "/ID [\n", 700000 ),
+);
+$flooded = array();
+foreach ( $floods as $case => $bytes ) {
+	$measured         = $peak_of( $bytes );
+	$flooded[ $case ] = array( $measured[0], $measured[1] < $budget );
+	if ( getenv( 'PDF_PEAK' ) ) {
+		echo '       ' . $case . ': ' . strlen( $bytes ) . ' bytes, peak added ' . $measured[1] . "\n";
+	}
+}
+if ( function_exists( 'memory_reset_peak_usage' ) ) {
+	memory_reset_peak_usage();
+}
+ck( 'a file that repeats /Encrypt, an object definition or /ID for megabytes comes back unread, and the call adds less than 1 MB at its peak', $flooded, array_fill_keys( array_keys( $floods ), array( null, true ) ) );
+
 ck( '/Encrypt named inside a stream, with no dictionary the check can read, is refused the same way', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['reason'], 'agreement-protection-unread' );
 ck( 'the slug is a constant beside the two refusals, which stay two', array( WPCPM_Pdf_Check::REFUSE_UNREAD, WPCPM_Pdf_Check::SCAN_REFUSALS ), array( 'agreement-protection-unread', array( '/Encrypt' => 'agreement-encrypted', '/Launch' => 'agreement-launch' ) ) );
 
```

The run that fails, at the suite's own 128 MB, and the peaks measured before the change with the limit raised (`PDF_PEAK=1 php -d memory_limit=4G bin/test-pdf-check.php`):

```text
$ php bin/test-pdf-check.php 2>&1 | grep -E '^FAIL|Fatal'
FAIL at /V 4, a standard crypt filter that is not /AESV2 is unread, never guessed
PHP Fatal error:  Allowed memory size of 134217728 bytes exhausted (tried to allocate 2097152 bytes) in .../includes/class-wpcpm-pdf-check.php on line 417
$ PDF_PEAK=1 php -d memory_limit=4G bin/test-pdf-check.php 2>&1 | grep 'peak added'
       4 MB of /Encrypt 1 0 R: 4200009 bytes, peak added 263765488
       4 MB of 1 0 obj behind one trailer: 4160040 bytes, peak added 141526560
       4 MB of /ID after a readable trailer: 4203986 bytes, peak added 195996456
```

```diff
diff --git a/includes/class-wpcpm-pdf-check.php b/includes/class-wpcpm-pdf-check.php
index 456c75d2..536be591 100644
--- a/includes/class-wpcpm-pdf-check.php
+++ b/includes/class-wpcpm-pdf-check.php
@@ -81,6 +81,13 @@ final class WPCPM_Pdf_Check {
 	/** How much of the file around the encryption dictionary is read to parse it. */
 	const DICT_MAX = 4096;
 
+	/**
+	 * How many places the protection check looks at when it walks the file for `/Encrypt`, an object's definition or
+	 * `/ID` (Scan release 2): a file that repeats one of them past this is unread. The walk keeps one match at a time,
+	 * so what it costs does not grow with the file.
+	 */
+	const WALK_MAX_STEPS = 256;
+
 	/**
 	 * What the scan noticed, in words an Administrator reads, each with the PDF's own name for it in
 	 * brackets, the one a viewer's search finds: "an action that runs when the file is opened
@@ -343,7 +350,9 @@ final class WPCPM_Pdf_Check {
 		$dict = self::encrypt_dictionary( $bytes );
 
 		if ( null === $dict ) {
-			$found['opens'] = self::names_contain( self::decode_names( $bytes ), '/Encrypt' ) ? null : true;
+			// A raw /Encrypt the walk could not follow is unread; so is one spelled with #-escapes, found without
+			// copying the file (`escaped_name()`).
+			$found['opens'] = ( false !== strpos( $bytes, '/Encrypt' ) || 1 === preg_match( self::escaped_name( '/Encrypt' ), $bytes ) ) ? null : true;
 
 			return $found;
 		}
@@ -369,7 +378,13 @@ final class WPCPM_Pdf_Check {
 
 		$permissions = (int) $m[1];
 
-		// The key's length: /Length in bits at /V 2, 40 when it is not given; always 128 bits at /V 4.
+		// At /V 4 the key's length is the crypt filter's, and the one proved is the standard filter's AES-128
+		// (`/CFM /AESV2`); any other is unread rather than guessed.
+		if ( 4 === $found['v'] && ! ( preg_match( '#/StdCF\s*<<(.*?)>>#s', $dict, $filter ) && preg_match( '#/CFM\s*/AESV2(?![0-9A-Za-z])#', $filter[1] ) ) ) {
+			return $found;
+		}
+
+		// The key's length: /Length in bits at /V 2, 40 when it is not given; 128 bits for AESV2 at /V 4.
 		$bits = 4 === $found['v'] ? 128 : ( preg_match( '#/Length\s+(\d+)#', $top, $len ) ? (int) $len[1] : 40 );
 
 		if ( $bits < 40 || $bits > 128 || 0 !== $bits % 8 || ( 4 === $found['r'] && 4 !== $found['v'] ) || ( 3 === $found['r'] && 2 !== $found['v'] ) ) {
@@ -414,29 +429,90 @@ final class WPCPM_Pdf_Check {
 	 * @return string|null
 	 */
 	private static function encrypt_dictionary( $bytes ) {
-		if ( preg_match_all( '#/Encrypt\s*(?:(\d+)\s+(\d+)\s+R|(<<))#', $bytes, $refs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) < 1 ) {
+		// The last /Encrypt that is a reference or a dictionary, walked back from the file's end, never matched over the
+		// whole file (Scan release 2): `/EncryptMetadata` and other mentions are stepped over, within WALK_MAX_STEPS.
+		$last = self::last_at( $bytes, '/Encrypt', '#\G/Encrypt\s*(?:(\d+)\s+(\d+)\s+R|(<<))#' );
+
+		if ( null === $last ) {
 			return null;
 		}
 
-		$last = end( $refs );
-
 		if ( isset( $last[3] ) && '<<' === $last[3][0] ) {
 			return self::dictionary_at( $bytes, (int) $last[3][1] );
 		}
 
-		$object = (int) $last[1][0];
-		$gen    = (int) $last[2][0];
+		$pattern = '#(?<![0-9])' . (int) $last[1][0] . '\s+' . (int) $last[2][0] . '\s+obj\s*#';
+		$def     = null;
+		$from    = 0;
+
+		// The object's last definition, walked forward one match at a time; a file that defines it more often than
+		// WALK_MAX_STEPS is unread.
+		$step = 0;
+
+		while ( 1 === preg_match( $pattern, $bytes, $hit, PREG_OFFSET_CAPTURE, $from ) ) {
+			if ( ++$step > self::WALK_MAX_STEPS ) {
+				return null;
+			}
 
-		if ( preg_match_all( '#(?<![0-9])' . $object . '\s+' . $gen . '\s+obj\s*#', $bytes, $defs, PREG_OFFSET_CAPTURE ) < 1 ) {
+			$def  = $hit[0];
+			$from = (int) $hit[0][1] + strlen( $hit[0][0] );
+		}
+
+		if ( null === $def ) {
 			return null;
 		}
 
-		$def = end( $defs[0] );
-		$at  = (int) $def[1] + strlen( $def[0] );
+		$at = (int) $def[1] + strlen( $def[0] );
 
 		return '<<' === substr( $bytes, $at, 2 ) ? self::dictionary_at( $bytes, $at ) : null;
 	}
 
+	/**
+	 * The last place a token starts where a pattern anchored at it (`\G`) matches, walked back from the file's end with
+	 * `strrpos()`: the match, with its offsets, or null when there is none within WALK_MAX_STEPS tokens.
+	 *
+	 * @param string $bytes   The file's contents.
+	 * @param string $token   The literal every match starts with.
+	 * @param string $pattern The pattern, anchored with `\G`.
+	 * @return array|null
+	 */
+	private static function last_at( $bytes, $token, $pattern ) {
+		$end = strlen( $bytes );
+
+		for ( $step = 0; $step < self::WALK_MAX_STEPS && $end > 0; $step++ ) {
+			$at = strrpos( $bytes, $token, $end - strlen( $bytes ) - 1 );
+
+			if ( false === $at ) {
+				return null;
+			}
+
+			if ( preg_match( $pattern, $bytes, $hit, PREG_OFFSET_CAPTURE, $at ) ) {
+				return $hit;
+			}
+
+			$end = $at;
+		}
+
+		return null;
+	}
+
+	/**
+	 * A pattern for a PDF name with any of its characters written as `#` and two hex digits, ending at a delimiter, so
+	 * the raw file is searched for it as `decode_names()` would find it, without a decoded copy.
+	 *
+	 * @param string $name The name, leading slash included.
+	 * @return string
+	 */
+	private static function escaped_name( $name ) {
+		$out = '';
+
+		foreach ( str_split( substr( (string) $name, 1 ) ) as $char ) {
+			$out .= '(?:' . preg_quote( $char, '/' ) . '|#' . sprintf( '%02x', ord( $char ) ) . ')';
+		}
+
+		return '/\/' . $out . '(?![0-9A-Za-z])/i';
+	}
+
 	/**
 	 * The dictionary that opens at an offset, to its matching `>>`, within `DICT_MAX` bytes; null past them.
 	 *
@@ -617,13 +693,14 @@ final class WPCPM_Pdf_Check {
 	 * @return string|null
 	 */
 	private static function first_id( $bytes ) {
-		if ( preg_match_all( '#/ID\s*\[#', $bytes, $ids, PREG_OFFSET_CAPTURE ) < 1 ) {
+		// The last /ID, walked back from the end (Scan release 2), never matched over the whole file.
+		$last = self::last_at( $bytes, '/ID', '#\G/ID\s*\[#' );
+
+		if ( null === $last ) {
 			return null;
 		}
 
-		$last = end( $ids[0] );
-
-		return self::string_after( '/ID ' . substr( $bytes, (int) $last[1] + strlen( $last[0] ), 512 ), '/ID' );
+		return self::string_after( '/ID ' . substr( $bytes, (int) $last[0][1] + strlen( $last[0][0] ), 512 ), '/ID' );
 	}
 
 	/**
```

```text
$ PDF_PEAK=1 php bin/test-pdf-check.php | grep -E 'peak added|ALL PASS'
       4 MB of /Encrypt 1 0 R: 4200009 bytes, peak added 1064
       4 MB of 1 0 obj behind one trailer: 4160040 bytes, peak added 1736
       4 MB of /ID after a readable trailer: 4203986 bytes, peak added 9776
ALL PASS (58 checks)
$ php bin/test-institution-panel.php | tail -1
ALL PASS
$ php bin/test-sponsor-agreement.php | tail -1
ALL PASS (234 checks)
$ php bin/test-institution-agreement.php | tail -1
ALL PASS
$ php bin/test-sponsor-report.php | tail -1
ALL PASS (231 checks)
```

The seven real fixtures answer as before (the check "each fixture's handler, /V and /R are read off its encryption dictionary" and the two after it).

- [ ] **Step 5: The checks every task ends with.**
- [ ] **Step 6: Commit**

```bash
git add bin/fixtures/pdf includes/class-wpcpm-pdf-check.php includes/modules/class-wpcpm-institution-panel.php includes/modules/class-wpcpm-sponsor-agreement.php includes/modules/class-wpcpm-sponsor-report-files.php bin/test-pdf-check.php bin/test-institution-panel.php bin/test-sponsor-agreement.php bin/test-institution-agreement.php bin/test-sponsor-report.php
git commit -m "Scan release 2: a PDF that opens without a password is kept with a flag, and protection the check cannot read is said as that" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 4: The semester report: Approve never drops typing, and asks first

Findings: INS-03 (severity 1), INS-16, INS-04 (severity 1), INS-18, BRW-03. Scope **M**. Scratch commits: `854a3e9a`, `cb73da22`. One file of code, `class-wpcpm-semester-report-screen.php`; `class-wpcpm-semester-report.php` (the record) is taken and untouched.

**Files:**
- Modify: `includes/modules/class-wpcpm-semester-report-screen.php` (`FIELD_APPROVE_NONCE`; `render_form()`; `render_actions()`; `approve_question()`, `institution_name()`; `render_button_form()`'s class; the picker's label; `handle_save()` and the new private `write_values()`; `handle_approve()`; `state_target()`'s nonce field; `handle_ask()`; the `saved-not-approved` message)
- Test: `bin/test-semester-report.php`, `bin/test-submit-guard.php` (one row of its surface table)

**The rules:**
1. **Approve is a button of the editor's form** (ruling 4): `WPCPM_UI::button()` with `name` `action`, `value` the approve action, kind secondary, after Save the report, with its question; the approve nonce under `wpcpm_approve_nonce`. A draft draws no Decide row.
2. `handle_approve()` reads the press as the editor's when `modified` is posted: the approve nonce from its own field, the save's nonce too, then **asks**, then **saves by `write_values()`** (the stale fence refuses with the typing kept, nothing approved), then approves. A press with no editor (a page drawn before the release) asks too, and approves as before.
3. **Ask the students** asks on the server's page for every press (ruling 5), after the handler has counted whom it writes to; its button in wp-admin is core's `button`.
4. The Draft any semester picker's semester select has an `id` and a `<label>`.
5. The suite's two press helpers stand for a press with the script on (they post the yes); `run_handler_with()` is a press without it. The old branch's Task 18 pins still hold every other byte: `t18_as_task_18()` puts a drawing back as Task 18 drew it (the Decide row drawn by the very call the old code made) before it is compared, and the tab's digest is retaken (`T18_PRINT=1`) on purpose for the two wp-admin changes, each pinned in its own check.

**The words:**

| Where | Words |
| --- | --- |
| Approve's question, accounts to email | `Approve the report for %1$s, %2$s? The institution can then read and download it, and %3$s of its accounts is emailed.` / `... and %3$s of its accounts are emailed.` (`_n()`; translators: 1: the institution's name, 2: the semester, such as January to June 2026, 3: a number of accounts) |
| Approve's question, none | `Approve the report for %1$s, %2$s? The institution can then read and download it. It has no account to email, so send the PDF by hand.` |
| Ask's question | `Ask %1$s student of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.` / `Ask %1$s students of ...` (`_n()`) |
| `saved-not-approved` | `Your changes were saved, but the report was not approved, because the students' answers could not be read just now. Try again shortly.` (followed by the read's reason where one may be shown, as `approve-failed` is) |
| The picker's label | `Semester` |

- [ ] **Step 1: Write the failing checks**

```diff
diff --git a/bin/test-semester-report.php b/bin/test-semester-report.php
index 1c17479f..c945cd8e 100644
--- a/bin/test-semester-report.php
+++ b/bin/test-semester-report.php
@@ -525,6 +525,8 @@ function wp_die( $message = '', $title = '', $args = array() ) {
 	echo $GLOBALS['died'];
 	wpcpm_test_exit();
 }
+function wp_get_referer() { return 'https://example.test/institution-dashboard/'; }
+function wp_nonce_ays( $action ) { wp_die( 'ays ' . $action ); }
 function status_header( $code ) {}
 function nocache_headers() {}
 function checked( $a, $b = true, $echo = true ) { $out = ( (string) $a === (string) $b ) ? ' checked' : ''; if ( $echo ) { echo $out; } return $out; }
@@ -1859,6 +1861,16 @@ function run_handler( $action ) {
 	return (string) ob_get_clean();
 }
 
+
+/** Run a handler with a posted body and return what it printed; `$GLOBALS['died']` holds a page it stopped on. */
+function run_handler_with( $action, array $post ) {
+	$GLOBALS['flash'] = array();
+	$_POST            = $post;
+	$_GET             = array();
+
+	return run_handler( $action );
+}
+
 /* ---- the screen, and the forms it draws ---------------------------------- */
 
 /**
@@ -2395,11 +2407,22 @@ run_handler( WPCPM_Semester_Report_Screen::ACTION_ASK );
 ck( 'a member pressing it sends nothing', $GLOBALS['mail'], array() );
 ck( 'and stamps nobody, so their one message a month is still theirs', get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ), '' );
 
-// The same press, by somebody holding the management capability.
+// The same press, by somebody holding the management capability, with scripts off (Scan release 2, INS-16): the server
+// asks first, with the count of students only the handler's read knows, and nothing is sent.
 $GLOBALS['manage'] = true;
 $GLOBALS['mail']   = array();
 
-$_POST = form_fields( $ask_form )['fields'];
+run_handler_with( WPCPM_Semester_Report_Screen::ACTION_ASK, form_fields( $ask_form )['fields'] );
+ck( 'a manager pressing it with scripts off is asked first, with the count, the institution and the semester, and nothing is sent', array(
+	has( $GLOBALS['died'], '<p>Ask 1 student of ' . esc_html( WPCPM_Institutions_Index::row( $A )['name'] ) . ' to answer for the ' . esc_html( WPCPM_Cohort::label( $COHORT ) ) . ' report? Each is sent one email, and nobody is asked again for 30 days.</p>' ),
+	has( $GLOBALS['died'], '>Ask the students</button>' ),
+	$GLOBALS['mail'],
+	get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ),
+), array( true, true, array(), '' ) );
+
+// And with the yes the question page posts, or the script's.
+$GLOBALS['mail'] = array();
+$_POST = form_fields( $ask_form )['fields'] + array( WPCPM_Request::CONFIRMED => '1' );
 $_GET  = array();
 
 run_handler( WPCPM_Semester_Report_Screen::ACTION_ASK );
@@ -2707,7 +2730,9 @@ $GLOBALS['acting']         = $prev_acting;
 // One answer for "not yours" and "not here", on every POST handler, not only print.
 function flash_status_after( $action, array $post ) {
 	$GLOBALS['flash'] = array();
-	$_POST            = $post;
+	// A press with the script on: a question it asked was answered yes (Scan release 2). The server's own question,
+	// asked when the script did not run, is `run_handler_with()`'s to show.
+	$_POST            = $post + array( WPCPM_Request::CONFIRMED => '1' );
 	$_GET             = array();
 	run_handler( $action );
 	$got = isset( $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] ) ? $GLOBALS['flash'][ WPCPM_Semester_Report_Screen::FLASH ] : '';
@@ -3376,7 +3401,7 @@ ck( 'the institution is chosen in one labeled field that takes typing, wrapped f
 	in_array( WPCPM_Dashboards::SWITCHER_SCRIPT, $GLOBALS['enqueued_scripts'], true ),
 ), array( true, true, true, true ) );
 ck( 'over the same options as before: the two active institutions with a roster, by name, nothing chosen', $institution_select[1] ?? null, '<option value="' . $B . '">Universidad Beta</option><option value="' . $A . '">Uniwersytet Łexample</option>' );
-ck( 'and the semester and Draft now follow it in the same form', has( $picker, '</div> </div><select name="cohort">' ) && has( $picker, '<button type="submit" class="button">Draft now</button></form>' ), true );
+ck( 'and the semester, under its label (Scan release 2, INS-04), and Draft now follow it in the same form', has( $picker, '</div> </div><label for="wpcpm-draft-cohort">Semester</label> <select id="wpcpm-draft-cohort" name="cohort">' ) && has( $picker, '<button type="submit" class="button">Draft now</button></form>' ), true );
 
 // A test institution is offered where a real one is, its entry reading "(Test)" after its name, in the
 // same place by name (Task 3): the picker takes text only.
@@ -3626,7 +3651,8 @@ echo "\n=== An administrator's press returns to the institution they were viewin
  */
 function leaves_to( $action, array $post, array $get = array() ) {
 	$GLOBALS['flash'] = array();
-	$_POST            = $post;
+	// A press with the script on, as `flash_status_after()` makes it.
+	$_POST            = $post + array( WPCPM_Request::CONFIRMED => '1' );
 	$_GET             = $get;
 
 	run_handler( $action );
@@ -3726,11 +3752,13 @@ $went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_REFRESH_CONSENT, form_fi
 ck( 'checking the students\' answers again says so', said_last(), 'consent-refreshed' );
 ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );
 
-$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
+// The Approve form as the old branch drew it (`t18_as_task_18()`): these presses are about where a press leaves to, and
+// the editor's own Approve, which saves first, is held in the section "Scan release 2" at the end.
+$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( t18_as_task_18( $editor ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
 ck( 'approving says so', said_last(), 'approved' );
 ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );
 
-$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( $editor, WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
+$went = leaves_to( WPCPM_Semester_Report_Screen::ACTION_APPROVE, form_fields( form_for( t18_as_task_18( $editor ), WPCPM_Semester_Report_Screen::ACTION_APPROVE ) )['fields'] + $other_view, $other_view );
 ck( 'approving twice is refused', said_last(), 'is-approved' );
 ck( 'and comes back to the report\'s own institution', views( $went, $A ) && ! has( $went, $B ), true );
 
@@ -3784,7 +3812,8 @@ foreach ( array(
 	'approve' => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
 	'reopen'  => WPCPM_Semester_Report_Screen::ACTION_REOPEN,
 ) as $what => $action ) {
-	$went = leaves_to( $action, array( 'report' => $a_post->ID, 'modified' => (string) get_post( $a_post->ID )->post_modified_gmt ) + $other_view, $other_view );
+	// Approve with `modified` is the editor's press, which saves first (Scan release 2); here it is the plain press.
+	$went = leaves_to( $action, array( 'report' => $a_post->ID ) + ( 'approve' === $what ? array() : array( 'modified' => (string) get_post( $a_post->ID )->post_modified_gmt ) ) + $other_view, $other_view );
 	ck( $what . ': without the capability the address is the report\'s semester and nothing more', $went, report_address( $COHORT ) );
 }
 
@@ -4252,6 +4281,61 @@ function t18_mask( $html ) {
 	return (string) preg_replace( '/\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?/', '{date}', (string) $html );
 }
 
+/**
+ * A drawing put back as Task 18 drew it (Scan release 2, INS-03): a draft's Approve was a Decide row of its own after the
+ * asking sentence, and is now a button of the editor's form with the approve nonce beside it. Each of the three is undone
+ * here, the Decide row drawn by the very call render_actions() made at 982486be, so the old branch's pins still hold
+ * every other byte of the card; the move itself is pinned in the section "Scan release 2" below. A drawing with no
+ * editor is returned as it is.
+ *
+ * @param string $html A drawing.
+ * @return string
+ */
+function t18_as_task_18( $html ) {
+	$html = (string) $html;
+
+	if ( ! preg_match( '#<input type="hidden" name="wpcpm_approve_nonce" value="[^"]*" />#', $html, $nonce ) ) {
+		return $html;
+	}
+
+	preg_match( '#<form method="post" action="([^"]*)" data-wpcpm-once data-wpcpm-busy="Saving">#', $html, $form );
+	preg_match( '#<input type="hidden" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_SAVE . '" /><input type="hidden" name="report" value="(\d+)" />#', $html, $report );
+
+	$id     = (int) $report[1];
+	$action = html_entity_decode( $form[1], ENT_QUOTES );
+	$hidden = WPCPM_UI::nonce( WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $id )
+		. '<input type="hidden" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" />'
+		. sprintf( '<input type="hidden" name="report" value="%d" />', $id );
+	$decide = WPCPM_UI::decide(
+		array(
+			'id'        => 'wpcpm-decide-report-' . $id,
+			'level'     => 'h3',
+			'side'      => 'front',
+			'decisions' => array(
+				array(
+					'key'        => WPCPM_Semester_Report_Screen::ACTION_APPROVE,
+					'label'      => 'Approve this report',
+					'kind'       => 'primary',
+					'form_attrs' => array(
+						'method'          => 'post',
+						'action'          => $action,
+						'data-wpcpm-once' => true,
+						'data-wpcpm-busy' => 'Approving',
+					),
+					'hidden'     => static function () use ( $hidden ) {
+						echo $hidden;
+					},
+				),
+			),
+		)
+	);
+
+	$html = str_replace( $nonce[0], '', $html );
+	$html = (string) preg_replace( '#<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" data-wpcpm-confirm="[^"]*">Approve this report</button>#', '', $html, 1 );
+
+	return (string) preg_replace( '#(<p class="wpcpm-ui-intro wpcpm-ui-intro--muted wpcpm-report-hint">Students who have not answered yet[^<]*</p>)#', '$1' . str_replace( '$', '\\$', $decide ), $html, 1 );
+}
+
 /**
  * Draw the card as the dashboard draws it, under a surface, with a list of surfaces on.
  *
@@ -4344,7 +4428,10 @@ foreach ( $t18_states as $t18_name => $t18_state ) {
 	$t18_new[ $t18_name ] = t18_draw( $t18_state, 'institution', $t18_on );
 }
 $t18_pins = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/semester-report-old-branch-982486be.json' ), true );
-ck( 'Task 23: the old branch\'s pins cover every state this section draws, and nothing else', array_keys( (array) $t18_pins ), array_keys( $t18_states ) );
+// The outcomes the old branch never drew, so it has no pin to hold them to: Approve pressed in the editor saving and
+// then not approving (Scan release 2). Its words and tone are held by the checks of that section and of the outcomes.
+$t18_after = array( 'message saved-not-approved' );
+ck( 'Task 23: the old branch\'s pins cover every state this section draws, and nothing else', array_keys( (array) $t18_pins ), array_values( array_diff( array_keys( $t18_states ), $t18_after ) ) );
 // The whole view on the real card (Task 23, fix round 1): every state of every reader, each fold open, under the
 // Semester reports view's own head (`bin/stubs/view-faults.php`).
 $t18_views = array_map( static function ( $drawn ) { return str_replace( '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner">', '<details class="wpcpm-ui-fold wpcpm-ui-fold--inner" open>', (string) $drawn['html'] ); }, $t18_new );
@@ -4376,7 +4463,9 @@ foreach ( array( 'institution', 'wpcpm-institutions/reports', '', 'report-cards'
 	}
 	WPCPM_UI::set_live( null );
 }
-ck( 'Task 18: the wp-admin tab\'s three renderers print today\'s markup under every surface, the Institution Dashboard on (digest)', array( md5( $t18_tab_base ), array_keys( array_filter( $t18_tab_each, static function ( $same ) { return ! $same; } ) ) ), array( '72d16bb0a7784ee38ea95c9cf9b2d685', array() ) );
+// Retaken in Scan release 2 (T18_PRINT=1), on purpose: the ask form's button is core's (BRW-03, INS-18) and the picker's
+// semester select has its label (INS-04), both pinned in their own checks; every surface still draws the same bytes.
+ck( 'Task 18: the wp-admin tab\'s three renderers print today\'s markup under every surface, the Institution Dashboard on (digest)', array( md5( $t18_tab_base ), array_keys( array_filter( $t18_tab_each, static function ( $same ) { return ! $same; } ) ) ), array( '4478bb06303acb2e2822974099404b3d', array() ) );
 
 // The print document is untouched: the standalone document the PDF and the browser's print draw, and the copy the
 // screen draws under the editor.
@@ -4455,7 +4544,10 @@ function t18_forms( $html ) {
 
 $t18_posted = array();
 foreach ( $t18_states as $t18_name => $t18_state ) {
-	if ( md5( serialize( t18_forms( t18_mask( $t18_new[ $t18_name ]['html'] ) ) ) ) !== $t18_pins[ $t18_name ]['forms'] ) {
+	if ( in_array( $t18_name, $t18_after, true ) ) {
+		continue;
+	}
+	if ( md5( serialize( t18_forms( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) ) ) ) !== $t18_pins[ $t18_name ]['forms'] ) {
 		$t18_posted[] = $t18_name;
 	}
 }
@@ -4466,18 +4558,22 @@ foreach ( array_merge( t18_forms( $t18_new['Administrator, a draft in the editor
 		if ( 0 === strpos( $t18_field, 'action=' ) ) {
 			$t18_actions[ substr( $t18_field, 7 ) ] = true;
 		}
+		// Approve is the editor's own submit since Scan release 2: its name and value are what the press posts.
+		if ( 0 === strpos( $t18_field, 'submit:action=' ) ) {
+			$t18_actions[ substr( $t18_field, 14 ) ] = true;
+		}
 	}
 }
 ksort( $t18_actions );
 // Draft now (wpcpm_report_draft) is the Administrator Dashboard's and the tab's, asserted above and in its own section;
 // the ask form is the tab's alone. The six the view draws are here.
 ck( 'Task 18: the checks cover the six forms the view draws: generate, save, refresh consent, approve, reopen, restore', array_keys( $t18_actions ), array( 'wpcpm_report_approve', 'wpcpm_report_generate', 'wpcpm_report_refresh_consent', 'wpcpm_report_reopen', 'wpcpm_report_restore', 'wpcpm_semester_report_save' ) );
-ck( 'Task 18: no form asks a question today, and none does on the parts: Approve and Reopen act at once', array_values( array_unique( array_merge( array_column( t18_forms( $t18_new['Administrator, a draft in the editor, every fold']['html'] ), 'data-wpcpm-confirm' ), array_merge( ...array_column( t18_forms( $t18_new['Administrator, an approved report']['html'] ), 'asks' ) ) ) ) ), array( null ) );
+ck( 'Task 18: no form asks a question today, and none does on the parts: Approve and Reopen act at once; since Scan release 2 Approve asks, on its button (INS-16)', array( array_values( array_unique( array_merge( array_column( t18_forms( t18_as_task_18( $t18_new['Administrator, a draft in the editor, every fold']['html'] ) ), 'data-wpcpm-confirm' ), array_merge( ...array_column( t18_forms( $t18_new['Administrator, an approved report']['html'] ), 'asks' ) ) ) ) ), count( array_merge( ...array_column( t18_forms( $t18_new['Administrator, a draft in the editor, every fold']['html'] ), 'asks' ) ) ) ), array( array( null ), 1 ) );
 $t18_ed_new = $t18_new['Administrator, a draft in the editor, every fold']['html'];
 ck(
 	'Task 18: the referer is drawn in each form, as the old branch drew it in each (pinned), and the parts\' nonce carries no id',
 	array(
-		substr_count( $t18_ed_new, 'name="_wp_http_referer"' ) === $t18_pins['Administrator, a draft in the editor, every fold']['referers'][0],
+		substr_count( t18_as_task_18( $t18_ed_new ), 'name="_wp_http_referer"' ) === $t18_pins['Administrator, a draft in the editor, every fold']['referers'][0],
 		substr_count( $t18_ed_new, 'name="_wp_http_referer"' ) === substr_count( $t18_ed_new, '<form' ),
 		substr_count( $t18_ed_new, '<form' ) > 4,
 		substr_count( $t18_ed_new, 'id="_wpnonce"' ),
@@ -4535,10 +4631,13 @@ $t18_gained  = array();
 $t18_offered = array();
 $t18_asked   = array();
 foreach ( $t18_states as $t18_name => $t18_state ) {
+	if ( in_array( $t18_name, $t18_after, true ) ) {
+		continue;
+	}
 	$t18_was     = $t18_pins[ $t18_name ]['words'];
-	$t18_is      = t18_words( t18_mask( $t18_new[ $t18_name ]['html'] ) );
+	$t18_is      = t18_words( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) );
 	$t18_was_all = $t18_pins[ $t18_name ]['flat'];
-	$t18_is_all  = t18_flat( t18_mask( $t18_new[ $t18_name ]['html'] ) );
+	$t18_is_all  = t18_flat( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) );
 	foreach ( $t18_was as $t18_w ) {
 		if ( ! in_array( $t18_w, $t18_dropped, true ) && ! has( $t18_is_all, preg_replace( '/\s+/', '', $t18_w ) ) ) {
 			$t18_lost[] = $t18_name . ': ' . $t18_w;
@@ -4549,7 +4648,7 @@ foreach ( $t18_states as $t18_name => $t18_state ) {
 			$t18_gained[] = $t18_name . ': ' . $t18_w;
 		}
 	}
-	if ( md5( serialize( t18_offers( t18_mask( $t18_new[ $t18_name ]['html'] ) ) ) ) !== $t18_pins[ $t18_name ]['offers'] ) {
+	if ( md5( serialize( t18_offers( t18_mask( t18_as_task_18( $t18_new[ $t18_name ]['html'] ) ) ) ) ) !== $t18_pins[ $t18_name ]['offers'] ) {
 		$t18_offered[] = $t18_name;
 	}
 	if ( md5( serialize( $t18_new[ $t18_name ]['decisions'] ) ) !== $t18_pins[ $t18_name ]['decisions'] ) {
@@ -4641,7 +4740,8 @@ ck(
 		has( $t18_ed_new, '<h3 class="wpcpm-ui-h" id="wpcpm-report-field-overview">Program Overview</h3>' ),
 		has( $t18_ed_new, '<label class="wpcpm-ui-field__label" for="wpcpm-report-text-overview">What you want to say here</label><textarea class="wpcpm-ui-field__control wpcpm-ui-field__control--textarea" id="wpcpm-report-text-overview" name="section_text_overview" maxlength="5000" rows="5">' ),
 		has( $t18_ed_new, '<input type="checkbox" class="wpcpm-ui-choice__input" id="wpcpm-report-hide-continuing" name="section_hidden_continuing" value="1" checked>' ),
-		has( $t18_ed_new, '<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn">Save the report</button></div></form>' ),
+		// Since Scan release 2 (INS-03) Approve follows Save in the form's own row.
+		1 === preg_match( '#<div class="wpcpm-ui-actions"><button type="submit" class="wpcpm-btn">Save the report</button><button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="wpcpm_report_approve" data-wpcpm-confirm="[^"]*">Approve this report</button></div></form>#', $t18_ed_new ),
 		has( $t18_ed_new, 'wpcpm-report-card__text' ),
 		// The document as it prints, last, under an in-card heading, in a block that lets a long word break.
 		has( $t18_ed_new, '<h3 class="wpcpm-ui-h">The report as it prints</h3><div class="wpcpm-ui-doc"><article class="wpcpm-report-doc">' ) && '</article></div></section>' === substr( $t18_ed_new, -26 ),
@@ -4664,10 +4764,10 @@ ck(
 	array( true, true, true, true, true, 1 )
 );
 ck(
-	'Task 18: then one row of Print this report and Check the students\' answers again (secondary), then the Decide row: Approve this report (primary), at once',
+	'Task 18: then one row of Print this report and Check the students\' answers again (secondary), then the Decide row: Approve this report (primary), at once; since Scan release 2 a draft has no Decide row, its Approve being the editor\'s',
 	array(
 		1 === preg_match( '~<div class="wpcpm-ui-actions"><a class="wpcpm-btn wpcpm-btn--secondary" href="[^"]*">Print this report</a><form [^>]*>.*?<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Check the students&#039; answers again</button></form></div>~s', $t18_ed_new ),
-		1 === preg_match( '#<div class="wpcpm-ui-decide" id="wpcpm-decide-report-\d+"><h3 class="wpcpm-ui-h">Decide</h3><div class="wpcpm-ui-actions"><form [^>]*>.*?<button type="submit" class="wpcpm-btn">Approve this report</button></form></div></div>#s', $t18_ed_new ),
+		1 === preg_match( '#<div class="wpcpm-ui-decide" id="wpcpm-decide-report-\d+"><h3 class="wpcpm-ui-h">Decide</h3><div class="wpcpm-ui-actions"><form [^>]*>.*?<button type="submit" class="wpcpm-btn">Approve this report</button></form></div></div>#s', t18_as_task_18( $t18_ed_new ) ) && ! has( $t18_ed_new, 'wpcpm-ui-decide' ),
 		1 === preg_match( '#<h3 class="wpcpm-ui-h">Decide</h3><div class="wpcpm-ui-actions"><form [^>]*>.*?<button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Reopen for editing</button></form></div></div>#s', $t18_ap ),
 		has( $t18_ap, 'Approve this report' ),
 		has( $t18_ap, '<textarea' ),
@@ -4801,7 +4901,7 @@ ck( 'Task 18: hostile words, a draft in the editor: each value printed escaped o
 ck( 'Task 18: hostile words, approved by a hostile name, the Administrator\'s editor: the same', t18_escaping( $t18_ha_new, $t18_v_approved ), $t18_want( $t18_v_approved ) );
 ck( 'Task 18: hostile words, approved by a hostile name, the school reading it: the same', t18_escaping( $t18_hr_new, $t18_v_reading ), $t18_want( $t18_v_reading ) );
 ck( 'Task 18: hostile words, the parts post what the old branch posted and offer what it offered (pinned at 982486be), a draft and an approved report, for an Administrator and for the school', array(
-	'a draft, the Administrator'      => array( md5( serialize( t18_forms( t18_mask( $t18_h_new ) ) ) ), md5( serialize( t18_offers( t18_mask( $t18_h_new ) ) ) ) ),
+	'a draft, the Administrator'      => array( md5( serialize( t18_forms( t18_mask( t18_as_task_18( $t18_h_new ) ) ) ) ), md5( serialize( t18_offers( t18_mask( t18_as_task_18( $t18_h_new ) ) ) ) ) ),
 	'approved, the Administrator'     => array( md5( serialize( t18_forms( t18_mask( $t18_ha_new ) ) ) ), md5( serialize( t18_offers( t18_mask( $t18_ha_new ) ) ) ) ),
 	'approved, the school reading it' => array( md5( serialize( t18_forms( t18_mask( $t18_hr_new ) ) ) ), md5( serialize( t18_offers( t18_mask( $t18_hr_new ) ) ) ) ),
 ), $t18_hostile_pins );
@@ -5073,6 +5173,98 @@ ck( 'team_counts() on roster rows: once a student, each team, most first, ties b
 	array( 'team' => 'Training', 'count' => 1 ),
 ) );
 
+echo "\n=== Scan release 2: Approve publishes what the editor holds, and it and Ask the students ask first ===\n";
+
+// INS-03: Approve was a form of its own beside the editor, so a press dropped every word typed since the last Save.
+// It is a button of the editor's own form now, named `action`, so with scripts off too the press posts the editor's
+// fields to the approve handler, which saves them by the save's own rules and then approves. INS-16: it asks first, in
+// words naming the institution, the semester and how many accounts are emailed, and so does Ask the students, whose
+// count only the handler knows. The question is the browser's when the script runs and the server's page when not.
+WPCPM_Semester_Report::delete_all();
+$GLOBALS['transients'] = array();
+$GLOBALS['mail']       = array();
+$GLOBALS['flash']      = array();
+$GLOBALS['fail_table'] = '';
+$GLOBALS['members']    = array( $E => array( new WP_User( 21, 'Rep One', 'administrator@example.test' ), new WP_User( 22, 'Rep Two', 'administrator@example.test' ) ) );
+$GLOBALS['manage']     = true;
+$GLOBALS['acting']     = '';
+$GLOBALS['uid']        = 3;
+
+$s2_name     = '' !== WPCPM_Institutions_Index::row( $E )['name'] ? WPCPM_Institutions_Index::row( $E )['name'] : $E;
+$s2_semester = WPCPM_Cohort::label( $COHORT );
+$s2_post     = WPCPM_Semester_Report::generate( $E, $COHORT );
+$s2_editor   = screen_html( $E, $COHORT );
+$s2_form     = form_for( $s2_editor, WPCPM_Semester_Report_Screen::ACTION_SAVE );
+$s2_question = 'Approve the report for ' . $s2_name . ', ' . $s2_semester . '? The institution can then read and download it, and 2 of its accounts are emailed.';
+
+ck( 'Approve is a button of the editor\'s own form, posting the approve action, with its question', array(
+	has( $s2_form, '<textarea' ),
+	has( $s2_form, '<button type="submit" class="wpcpm-btn wpcpm-btn--secondary" name="action" value="' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '" data-wpcpm-confirm="' . esc_attr( $s2_question ) . '">Approve this report</button>' ),
+	has( $s2_form, 'name="wpcpm_approve_nonce" value="nonce-' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $s2_post . '"' ),
+), array( true, true, true ) );
+ck( 'and the Decide row of a draft has no second Approve', array( has( $s2_editor, 'id="wpcpm-decide-report-' ), substr_count( $s2_editor, '>Approve this report<' ) ), array( false, 1 ) );
+
+// What a browser posts when Approve is pressed: the editor's fields, the action the button names, typing never saved.
+$s2_fields = form_fields( $s2_form )['fields'];
+$s2_field  = array_values( array_filter( array_keys( $s2_fields ), static function ( $name ) { return 0 === strpos( (string) $name, 'section_text_' ); } ) )[0];
+$s2_key    = substr( $s2_field, strlen( 'section_text_' ) );
+$s2_fields[ $s2_field ] = 'Typed and never saved.';
+$s2_fields['action'] = WPCPM_Semester_Report_Screen::ACTION_APPROVE;
+$s2_saved = static function () use ( $s2_post, $s2_key ) {
+	$sections = get_post_meta( $s2_post, WPCPM_Semester_Report::META_SECTIONS, true );
+	return is_array( $sections ) && isset( $sections[ $s2_key ]['text'] ) ? (string) $sections[ $s2_key ]['text'] : '';
+};
+$s2_before = $s2_saved();
+
+$s2_page = run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_fields );
+ck( 'with scripts off the press saves nothing and approves nothing: the server asks first, in the same words', array( WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved(), has( $GLOBALS['died'], '<p>' . esc_html( $s2_question ) . '</p>' ), $GLOBALS['mail'] ), array( 'draft', $s2_before, true, array() ) );
+ck( 'and its one button posts the typing again, with the mark', array( has( $GLOBALS['died'], 'value="Typed and never saved."' ), has( $GLOBALS['died'], 'name="wpcpm_confirmed" value="1"' ), has( $GLOBALS['died'], '>Approve this report</button>' ) ), array( true, true, true ) );
+
+$s2_stale = $s2_fields + array();
+$s2_stale['modified'] = '2001-01-01 00:00:00';
+$s2_stale[ WPCPM_Request::CONFIRMED ] = '1';
+ck( 'a yes on a page a colleague saved since is the save\'s own refusal: the typing kept, nothing approved', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_stale ), WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved(), $GLOBALS['mail'] ), array( 'stale', 'draft', $s2_before, array() ) );
+
+$s2_yes = $s2_fields;
+$s2_yes[ WPCPM_Request::CONFIRMED ] = '1';
+$GLOBALS['fail_table'] = 'tblFeedback';
+$GLOBALS['transients'] = array();
+ck( 'a yes while the students\' answers cannot be read saves the typing and says it was not approved', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_yes ), WPCPM_Semester_Report::state( get_post( $s2_post ) ), $s2_saved() ), array( 'saved-not-approved', 'draft', 'Typed and never saved.' ) );
+ck( 'in words of their own', WPCPM_Semester_Report_Screen::messages()['saved-not-approved'] ?? null, 'Your changes were saved, but the report was not approved, because the students\' answers could not be read just now. Try again shortly.' );
+$GLOBALS['fail_table'] = '';
+$GLOBALS['transients'] = array();
+
+$s2_editor = screen_html( $E, $COHORT );
+$s2_yes    = form_fields( form_for( $s2_editor, WPCPM_Semester_Report_Screen::ACTION_SAVE ) )['fields'];
+$s2_yes[ $s2_field ] = 'Typed, then approved.';
+$s2_yes['action'] = WPCPM_Semester_Report_Screen::ACTION_APPROVE;
+$s2_yes[ WPCPM_Request::CONFIRMED ] = '1';
+ck( 'a yes saves what the editor held at the press, then approves it, and tells the two accounts', array( flash_status_after( WPCPM_Semester_Report_Screen::ACTION_APPROVE, $s2_yes ), $s2_saved(), WPCPM_Semester_Report::state( get_post( $s2_post ) ), count( $GLOBALS['mail'] ) ), array( 'approved', 'Typed, then approved.', 'approved', 2 ) );
+
+// An Approve from a page drawn before this release posts no editor: it still asks first.
+flash_status_after( WPCPM_Semester_Report_Screen::ACTION_REOPEN, array( 'report' => $s2_post ) );
+$GLOBALS['mail'] = array();
+run_handler_with( WPCPM_Semester_Report_Screen::ACTION_APPROVE, array( 'report' => $s2_post, '_wpnonce' => 'nonce-' . WPCPM_Semester_Report_Screen::ACTION_APPROVE . '_' . $s2_post ) );
+ck( 'an Approve from a page drawn before this release asks first too', array( has( $GLOBALS['died'], '<p>' . esc_html( $s2_question ) . '</p>' ), WPCPM_Semester_Report::state( get_post( $s2_post ) ) ), array( true, 'draft' ) );
+
+$GLOBALS['members'] = array();
+ck( 'with no account to email, the question says so', has( screen_html( $E, $COHORT ), esc_attr( 'Approve the report for ' . $s2_name . ', ' . $s2_semester . '? The institution can then read and download it. It has no account to email, so send the PDF by hand.' ) ), true );
+
+// Ask the students: the button in wp-admin is core's, it carries no question of its own (the count is the handler's to
+// read), and the server asks with the count.
+ob_start();
+WPCPM_Semester_Report_Screen::render_ask_form( $s2_post );
+$s2_ask = (string) ob_get_clean();
+ck( 'Ask the students prints core\'s button in wp-admin, and no browser question', array( has( $s2_ask, '<button type="submit" class="button">Ask the students</button>' ), has( $s2_ask, 'wpcpm-button' ), has( $s2_ask, 'data-wpcpm-confirm' ) ), array( true, false, false ) );
+
+// INS-04: the Draft any semester picker's semester select is labeled.
+$GLOBALS['inst_rows'] = array( $E => array( 'record_id' => $E, 'name' => $s2_name, 'stage' => 'Confirmed' ) );
+ob_start();
+WPCPM_Semester_Report_Screen::render_draft_picker();
+$s2_picker = (string) ob_get_clean();
+ck( 'the Draft any semester picker\'s semester select has a label bound to it', array( has( $s2_picker, '<label for="wpcpm-draft-cohort">Semester</label>' ), has( $s2_picker, '<select id="wpcpm-draft-cohort" name="cohort">' ) ), array( true, true ) );
+unset( $GLOBALS['inst_rows'] );
+
 printf( "\n%s (%d checks)\n", $fails ? sprintf( '%d FAILED', $fails ) : 'ALL PASS', $total );
 
 exit( $fails ? 1 : 0 );
diff --git a/bin/test-submit-guard.php b/bin/test-submit-guard.php
index ce27fd0e..4e3f7a3d 100644
--- a/bin/test-submit-guard.php
+++ b/bin/test-submit-guard.php
@@ -707,6 +707,8 @@ $surfaces = array(
 	'includes/modules/class-wpcpm-sponsor-agreement-card.php'            => array( 'sponsor-dashboard' ),
 	'includes/modules/class-wpcpm-sponsor-agreement.php'                 => array( 'administrator-dashboard' ),
 	'includes/modules/class-wpcpm-sponsor-application.php'               => array( 'admin', 'administrator-dashboard' ),
+	// Approve this report, a button of the editor's own form on the Institution Dashboard (Scan release 2).
+	'includes/modules/class-wpcpm-semester-report-screen.php'            => array( 'institution-dashboard' ),
 	// Run anyway, on the Mentors and Students screens' Sync tabs (1.123.58).
 	'includes/modules/class-wpcpm-sync-module.php'                       => array( 'admin' ),
 	// Leave is drawn wherever the list or an event's actions are: the Administrator Dashboard's Events
```

- [ ] **Step 2: Run them to verify they fail** (replayed in the fix round: the suite as it ends against main's screen. The five after the first fail because the press asks before it sends; the four Task 18 checks, because the drawing they hold now carries the question and the editor's Approve)

```text
$ php bin/test-semester-report.php | grep -E '^FAIL|FAILED'
FAIL a manager pressing it with scripts off is asked first, with the count, the institution and the semester, and nothing is sent
FAIL a manager pressing it does send
FAIL and the message is the report-consent one
FAIL in a subject that opens with the site's name in brackets
FAIL to the student with a quote nobody has released, and to nobody else
FAIL and the semester, under its label (Scan release 2, INS-04), and Draft now follow it in the same form
FAIL Task 18: the wp-admin tab's three renderers print today's markup under every surface, the Institution Dashboard on (digest)
FAIL Task 18: no form asks a question today, and none does on the parts: Approve and Reopen act at once; since Scan release 2 Approve asks, on its button (INS-16)
FAIL Task 18: the editor: the item header, each section an in-card heading (no legend) with today's anchor, each box a text area of the parts with its label, the hide toggle a checkbox alone, Save the report the primary of its form
FAIL Task 18: then one row of Print this report and Check the students' answers again (secondary), then the Decide row: Approve this report (primary), at once; since Scan release 2 a draft has no Decide row, its Approve being the editor's
FAIL Approve is a button of the editor's own form, posting the approve action, with its question
FAIL and the Decide row of a draft has no second Approve
FAIL with scripts off the press saves nothing and approves nothing: the server asks first, in the same words
FAIL and its one button posts the typing again, with the mark
FAIL a yes on a page a colleague saved since is the save's own refusal: the typing kept, nothing approved
FAIL a yes while the students' answers cannot be read saves the typing and says it was not approved
FAIL in words of their own
FAIL a yes saves what the editor held at the press, then approves it, and tells the two accounts
FAIL an Approve from a page drawn before this release asks first too
FAIL with no account to email, the question says so
FAIL Ask the students prints core's button in wp-admin, and no browser question
FAIL the Draft any semester picker's semester select has a label bound to it
22 FAILED (626 checks)
```

- [ ] **Step 3: Approve in the editor, the two questions, the label and the button**

```diff
diff --git a/includes/modules/class-wpcpm-semester-report-screen.php b/includes/modules/class-wpcpm-semester-report-screen.php
index 455a3791..5c4807c3 100644
--- a/includes/modules/class-wpcpm-semester-report-screen.php
+++ b/includes/modules/class-wpcpm-semester-report-screen.php
@@ -49,6 +49,12 @@ final class WPCPM_Semester_Report_Screen {
 
 	/** The `admin_post_` action that approves a draft, which is when the institution first sees it. */
 	const ACTION_APPROVE = 'wpcpm_report_approve';
+
+	/**
+	 * The editor form's field for the approve nonce (Scan release 2, INS-03): Approve is a button of the editor's own
+	 * form, whose `_wpnonce` is the save's, so the approve nonce travels beside it under a name of its own.
+	 */
+	const FIELD_APPROVE_NONCE = 'wpcpm_approve_nonce';
 	/** The `admin_post_` action a program manager presses to draft one institution's cohort now. */
 	const ACTION_DRAFT = 'wpcpm_report_draft';
 	/** The daily job that drafts every cohort that is due. Scheduled by `WPCPM_Institutions::schedule_cron()`. */
@@ -986,7 +992,9 @@ final class WPCPM_Semester_Report_Screen {
 		);
 		echo '</div>';
 
-		echo '<select name="cohort">';
+		// Bound to its label (Scan release 2, INS-04): the institution's field beside it has one from render_combo().
+		printf( '<label for="wpcpm-draft-cohort">%s</label> ', esc_html__( 'Semester', 'wpcredits-program-manager' ) );
+		echo '<select id="wpcpm-draft-cohort" name="cohort">';
 
 		foreach ( $cohort_keys as $key ) {
 			printf( '<option value="%1$s">%2$s</option>', esc_attr( $key ), esc_html( WPCPM_Cohort::label( $key ) ) );
@@ -1223,7 +1231,30 @@ final class WPCPM_Semester_Report_Screen {
 			)
 		);
 
-		echo WPCPM_UI::actions( array( $button ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
+		// **Approve is a button of this form** (Scan release 2, INS-03). As a form of its own beside the editor it
+		// posted the report's ID and nothing else, so every word typed since the last Save was dropped without a word.
+		// Named `action` and printed after the form's hidden `action`, its value is the one admin-post.php reads, so
+		// the press posts every field of the editor to `handle_approve()`, scripts or not, which saves them by the
+		// save's own rules and then approves. The approve nonce travels under a name of its own, the form's
+		// `_wpnonce` being the save's.
+		printf(
+			'<input type="hidden" name="%1$s" value="%2$s" />',
+			esc_attr( self::FIELD_APPROVE_NONCE ),
+			esc_attr( wp_create_nonce( self::ACTION_APPROVE . '_' . (int) $post->ID ) )
+		);
+
+		$approve = WPCPM_UI::button(
+			array(
+				'label'   => __( 'Approve this report', 'wpcredits-program-manager' ),
+				'kind'    => 'secondary',
+				'name'    => 'action',
+				'value'   => self::ACTION_APPROVE,
+				'confirm' => self::approve_question( $post, $record ),
+				'side'    => 'front',
+			)
+		);
+
+		echo WPCPM_UI::actions( array( $button, $approve ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
 
 		echo '</form>';
 	}
@@ -1449,6 +1480,14 @@ final class WPCPM_Semester_Report_Screen {
 
 		$row[] = self::button_form_parts( $refresh[0], $post->ID, $refresh[1], $refresh[2], $record );
 
+		// A draft's Approve is the editor's own button (`render_form()`, Scan release 2), so its Decide row would hold
+		// nothing more: only an approved report's Reopen is drawn here.
+		if ( WPCPM_Semester_Report::STATE_APPROVED !== $state ) {
+			echo WPCPM_UI::actions( $row ) . WPCPM_UI::intro( $asking, 'muted', '', '', self::HINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
+
+			return;
+		}
+
 		$post_id = (int) $post->ID;
 		$hidden  = self::hidden_fields( $decide[0] . '_' . $post_id, self::report_fields( $decide[0], $post_id ), true );
 
@@ -1491,6 +1530,57 @@ final class WPCPM_Semester_Report_Screen {
 			: array( self::ACTION_APPROVE, __( 'Approving', 'wpcredits-program-manager' ), __( 'Approve this report', 'wpcredits-program-manager' ) );
 	}
 
+	/**
+	 * Approve's question, for the browser and the server's page alike (Scan release 2, INS-16): the institution, the
+	 * semester and how many of its accounts are emailed.
+	 *
+	 * @param WP_Post $post   The report.
+	 * @param string  $record Its institution.
+	 * @return string
+	 */
+	private static function approve_question( WP_Post $post, $record ) {
+		$accounts = 0;
+
+		foreach ( WPCPM_Institution_Members::members_of( $record ) as $member ) {
+			if ( $member instanceof WP_User ) {
+				++$accounts;
+			}
+		}
+
+		$name     = self::institution_name( $record );
+		$semester = WPCPM_Cohort::label( self::cohort_of( $post ) );
+
+		if ( $accounts < 1 ) {
+			return sprintf(
+				/* translators: 1: the institution's name, 2: the semester, such as January to June 2026. */
+				__( 'Approve the report for %1$s, %2$s? The institution can then read and download it. It has no account to email, so send the PDF by hand.', 'wpcredits-program-manager' ),
+				$name,
+				$semester
+			);
+		}
+
+		return sprintf(
+			/* translators: 1: the institution's name, 2: the semester, such as January to June 2026, 3: a number of accounts. */
+			_n( 'Approve the report for %1$s, %2$s? The institution can then read and download it, and %3$s of its accounts is emailed.', 'Approve the report for %1$s, %2$s? The institution can then read and download it, and %3$s of its accounts are emailed.', $accounts, 'wpcredits-program-manager' ),
+			$name,
+			$semester,
+			number_format_i18n( $accounts )
+		);
+	}
+
+	/**
+	 * An institution's name as the index holds it, or its record ID when the index has none.
+	 *
+	 * @param string $record Institutions record ID.
+	 * @return string
+	 */
+	private static function institution_name( $record ) {
+		$row  = class_exists( 'WPCPM_Institutions_Index' ) ? WPCPM_Institutions_Index::row( $record ) : null;
+		$name = is_array( $row ) && isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
+
+		return '' !== $name ? $name : (string) $record;
+	}
+
 	/**
 	 * A one-button form posting to `admin-post.php` with a nonce keyed to the report.
 	 *
@@ -1509,7 +1599,9 @@ final class WPCPM_Semester_Report_Screen {
 
 		echo self::hidden_fields( $action . '_' . (int) $post_id, self::report_fields( $action, $post_id ), false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in hidden_fields().
 
-		printf( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">%s</button>', esc_html( $label ) );
+		// Core's button: this form is drawn on the Institutions screen in wp-admin alone (`render_ask_form()`), where
+		// the front end's class has no rule (Scan release 2, BRW-03, INS-18).
+		printf( '<button type="submit" class="button">%s</button>', esc_html( $label ) );
 
 		echo '</form>';
 	}
@@ -2398,6 +2490,18 @@ final class WPCPM_Semester_Report_Screen {
 			self::bounce( 'is-approved', array(), self::cohort_of( $post ), $record );
 		}
 
+		self::write_values( $post, $record );
+		self::leave( 'saved', array(), self::cohort_of( $post ), $record );
+	}
+
+	/**
+	 * Write what the editor posted, by the save's rules: refused with the typing kept when a colleague saved since
+	 * the page was drawn. Shared by Save and by Approve, which saves the editor's fields first (Scan release 2, INS-03).
+	 *
+	 * @param WP_Post $post   The report, its nonce and its state checked by the caller.
+	 * @param string  $record Its institution.
+	 */
+	private static function write_values( WP_Post $post, $record ) {
 		$values = self::submitted_values( $post );
 
 		// **The stale-save fence.** Decision 13 puts several equal people on one institution.
@@ -2435,7 +2539,6 @@ final class WPCPM_Semester_Report_Screen {
 		);
 
 		self::clear_stash();
-		self::leave( 'saved', array(), self::cohort_of( $post ), $record );
 	}
 
 	/**
@@ -2641,7 +2744,10 @@ final class WPCPM_Semester_Report_Screen {
 	 * full must not be published on the strength of a draft that could.
 	 */
 	public static function handle_approve() {
-		$post   = self::state_target( self::ACTION_APPROVE );
+		// Pressed in the editor (Scan release 2, INS-03), the press carries the editor's fields: the stale-save fence's
+		// `modified` among them, and the approve nonce under its own name beside the save's.
+		$editor = '' !== WPCPM_Request::posted_text( 'modified' );
+		$post   = self::state_target( self::ACTION_APPROVE, $editor ? self::FIELD_APPROVE_NONCE : '_wpnonce' );
 		$cohort = self::cohort_of( $post );
 		$record = WPCPM_Semester_Report::institution_of( $post );
 
@@ -2649,10 +2755,31 @@ final class WPCPM_Semester_Report_Screen {
 			self::bounce( 'is-approved', array(), $cohort, $record );
 		}
 
+		if ( $editor ) {
+			check_admin_referer( self::ACTION_SAVE . '_' . $post->ID );
+		}
+
+		// INS-16: approving mails the institution's accounts, so it asks first; with scripts off on a page of its own.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => self::approve_question( $post, $record ),
+				'button'       => __( 'Approve this report', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_APPROVE . '_' . $post->ID,
+				'nonce_name'   => $editor ? self::FIELD_APPROVE_NONCE : '_wpnonce',
+				'to'           => self::post_url( $record ),
+			)
+		);
+
+		// What the editor held at the press is saved first, by the save's own rules: a colleague's save since the
+		// page was drawn refuses it with the typing kept, and nothing is approved.
+		if ( $editor ) {
+			self::write_values( $post, $record );
+		}
+
 		$consent = WPCPM_Semester_Report::consent_check( $post );
 
 		if ( is_wp_error( $consent ) ) {
-			self::bounce( 'approve-failed', array( 'why' => self::why_for_viewer( $consent ) ), $cohort, $record );
+			self::bounce( $editor ? 'saved-not-approved' : 'approve-failed', array( 'why' => self::why_for_viewer( $consent ) ), $cohort, $record );
 		}
 
 		WPCPM_Semester_Report::approve( $post, get_current_user_id() );
@@ -2707,10 +2834,12 @@ final class WPCPM_Semester_Report_Screen {
 	 * against that school and gets the one refusal. The decision is cheap and is made before
 	 * the nonce, and the nonce is keyed to the report.
 	 *
-	 * @param string $action The `admin_post_` action, for the nonce.
+	 * @param string $action     The `admin_post_` action, for the nonce.
+	 * @param string $nonce_name The field the nonce is posted in: `_wpnonce`, or the approve nonce's own field when
+	 *                           Approve is pressed in the editor (Scan release 2).
 	 * @return WP_Post The report; a refusal never returns.
 	 */
-	private static function state_target( $action ) {
+	private static function state_target( $action, $nonce_name = '_wpnonce' ) {
 		$post = self::posted_report();
 
 		if ( ! $post instanceof WP_Post ) {
@@ -2723,7 +2852,7 @@ final class WPCPM_Semester_Report_Screen {
 			self::bounce( 'refused' );
 		}
 
-		check_admin_referer( $action . '_' . $post->ID );
+		check_admin_referer( $action . '_' . $post->ID, $nonce_name );
 
 		return $post;
 	}
@@ -2925,6 +3054,24 @@ final class WPCPM_Semester_Report_Screen {
 			self::bounce( 'ask-nobody', array(), $cohort, $record );
 		}
 
+		// INS-16: asking mails every student counted here, so it asks first, with the count only this read knows.
+		// Always on the server's page: the button carries no browser question, since drawing the count on every row
+		// of the Semester reports tab would read every report's answers for a question few presses ask.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => sprintf(
+					/* translators: 1: a number of students, 2: the institution's name, 3: the semester, such as January to June 2026. */
+					_n( 'Ask %1$s student of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', 'Ask %1$s students of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', count( $candidates ), 'wpcredits-program-manager' ),
+					number_format_i18n( count( $candidates ) ),
+					self::institution_name( $record ),
+					WPCPM_Cohort::label( $cohort )
+				),
+				'button'       => __( 'Ask the students', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_ASK . '_' . $post->ID,
+				'to'           => self::post_url( $record ),
+			)
+		);
+
 		$now  = array_slice( $candidates, 0, self::ASK_PER_RUN );
 		$rest = array_slice( $candidates, self::ASK_PER_RUN );
 		$sent = self::ask_send( $now, $post );
@@ -4099,7 +4246,7 @@ final class WPCPM_Semester_Report_Screen {
 		// **The generation's own words, verbatim.** `WPCPM_Airtable` says which read failed
 		// and why, and a school looking at "the report could not be written" with no reason
 		// has nothing to tell the person they are about to ask for help.
-		if ( ( 'generate-failed' === $key || 'consent-failed' === $key || 'ask-unread' === $key || 'approve-failed' === $key ) && ! empty( $detail['why'] ) ) {
+		if ( ( 'generate-failed' === $key || 'consent-failed' === $key || 'ask-unread' === $key || 'approve-failed' === $key || 'saved-not-approved' === $key ) && ! empty( $detail['why'] ) ) {
 			return sprintf(
 				/* translators: %s: the reason, from the program records. */
 				__( 'That did not work: %s', 'wpcredits-program-manager' ),
@@ -4162,6 +4309,8 @@ final class WPCPM_Semester_Report_Screen {
 			'is-approved'       => __( 'That report is approved. Reopen it before changing anything.', 'wpcredits-program-manager' ),
 			'approved'          => __( 'Approved. The institution can now read and download it.', 'wpcredits-program-manager' ),
 			'approve-failed'    => __( 'The report was not approved, because the students\' answers could not be read just now. Nothing changed. Try again shortly.', 'wpcredits-program-manager' ),
+			// Approve pressed in the editor saves first (Scan release 2): the typing is kept even when approving fails.
+			'saved-not-approved' => __( 'Your changes were saved, but the report was not approved, because the students\' answers could not be read just now. Try again shortly.', 'wpcredits-program-manager' ),
 			'not-approved'      => __( 'That report is a draft already, so there was nothing to reopen.', 'wpcredits-program-manager' ),
 			'reopened'          => __( 'This report is a draft again. The institution no longer sees it until it is approved once more.', 'wpcredits-program-manager' ),
 			'restored'          => __( 'That version is back.', 'wpcredits-program-manager' ),
```

And the standards' pass (scratch commit `7e81d6a2`): the messages map realigned for `saved-not-approved`:

```diff
diff --git a/includes/modules/class-wpcpm-semester-report-screen.php b/includes/modules/class-wpcpm-semester-report-screen.php
index 5c4807c3..46645b19 100644
--- a/includes/modules/class-wpcpm-semester-report-screen.php
+++ b/includes/modules/class-wpcpm-semester-report-screen.php
@@ -4293,40 +4293,40 @@ final class WPCPM_Semester_Report_Screen {
 	 */
 	public static function messages() {
 		return array(
-			'generated'         => __( 'The first draft is ready. Nothing in it has been sent anywhere.', 'wpcredits-program-manager' ),
-			'generate-failed'   => __( 'The report could not be written, because the program records could not be read. Nothing was saved. Try again shortly.', 'wpcredits-program-manager' ),
-			'already-generated' => __( 'There is already a report for that semester.', 'wpcredits-program-manager' ),
-			'locked'            => __( 'That report is being written right now. Give it a moment and look again.', 'wpcredits-program-manager' ),
-			'saved'             => __( 'Saved.', 'wpcredits-program-manager' ),
+			'generated'          => __( 'The first draft is ready. Nothing in it has been sent anywhere.', 'wpcredits-program-manager' ),
+			'generate-failed'    => __( 'The report could not be written, because the program records could not be read. Nothing was saved. Try again shortly.', 'wpcredits-program-manager' ),
+			'already-generated'  => __( 'There is already a report for that semester.', 'wpcredits-program-manager' ),
+			'locked'             => __( 'That report is being written right now. Give it a moment and look again.', 'wpcredits-program-manager' ),
+			'saved'              => __( 'Saved.', 'wpcredits-program-manager' ),
 			// The one refusal that is not about permission, and the only one worth spelling
 			// out: the reader has words on screen that the site does not hold, and the next
 			// sentence they read has to be about getting them back.
-			'stale'             => __( 'Someone at your institution saved this report after you opened it. Nothing you sent was lost: your words are in the boxes below, above the version that was saved.', 'wpcredits-program-manager' ),
-			'drafted'           => __( 'The draft is ready for review. Nothing in it has been sent anywhere, and the institution cannot see it until it is approved.', 'wpcredits-program-manager' ),
-			'draft-exists'      => __( 'There is already a report for that semester. It is open below.', 'wpcredits-program-manager' ),
-			'no-rows'           => __( 'That institution has no students in that semester, so there is nothing to report on.', 'wpcredits-program-manager' ),
-			'draft-refused'     => __( 'That is enough drafts for one day. Try again tomorrow.', 'wpcredits-program-manager' ),
-			'is-approved'       => __( 'That report is approved. Reopen it before changing anything.', 'wpcredits-program-manager' ),
-			'approved'          => __( 'Approved. The institution can now read and download it.', 'wpcredits-program-manager' ),
-			'approve-failed'    => __( 'The report was not approved, because the students\' answers could not be read just now. Nothing changed. Try again shortly.', 'wpcredits-program-manager' ),
+			'stale'              => __( 'Someone at your institution saved this report after you opened it. Nothing you sent was lost: your words are in the boxes below, above the version that was saved.', 'wpcredits-program-manager' ),
+			'drafted'            => __( 'The draft is ready for review. Nothing in it has been sent anywhere, and the institution cannot see it until it is approved.', 'wpcredits-program-manager' ),
+			'draft-exists'       => __( 'There is already a report for that semester. It is open below.', 'wpcredits-program-manager' ),
+			'no-rows'            => __( 'That institution has no students in that semester, so there is nothing to report on.', 'wpcredits-program-manager' ),
+			'draft-refused'      => __( 'That is enough drafts for one day. Try again tomorrow.', 'wpcredits-program-manager' ),
+			'is-approved'        => __( 'That report is approved. Reopen it before changing anything.', 'wpcredits-program-manager' ),
+			'approved'           => __( 'Approved. The institution can now read and download it.', 'wpcredits-program-manager' ),
+			'approve-failed'     => __( 'The report was not approved, because the students\' answers could not be read just now. Nothing changed. Try again shortly.', 'wpcredits-program-manager' ),
 			// Approve pressed in the editor saves first (Scan release 2): the typing is kept even when approving fails.
 			'saved-not-approved' => __( 'Your changes were saved, but the report was not approved, because the students\' answers could not be read just now. Try again shortly.', 'wpcredits-program-manager' ),
-			'not-approved'      => __( 'That report is a draft already, so there was nothing to reopen.', 'wpcredits-program-manager' ),
-			'reopened'          => __( 'This report is a draft again. The institution no longer sees it until it is approved once more.', 'wpcredits-program-manager' ),
-			'restored'          => __( 'That version is back.', 'wpcredits-program-manager' ),
-			'not-restored'      => __( 'That version could not be put back.', 'wpcredits-program-manager' ),
-			'consent-refreshed' => __( 'The students\' answers have been read again, and the report shows what they say now.', 'wpcredits-program-manager' ),
-			'consent-failed'    => __( 'The students\' answers could not be read just now. The report is unchanged. Try again shortly.', 'wpcredits-program-manager' ),
-			'asked'             => __( 'The students have been asked.', 'wpcredits-program-manager' ),
-			'ask-nobody'        => __( 'There is nobody to ask: everybody in this semester who has written something has either answered or been asked in the last thirty days.', 'wpcredits-program-manager' ),
+			'not-approved'       => __( 'That report is a draft already, so there was nothing to reopen.', 'wpcredits-program-manager' ),
+			'reopened'           => __( 'This report is a draft again. The institution no longer sees it until it is approved once more.', 'wpcredits-program-manager' ),
+			'restored'           => __( 'That version is back.', 'wpcredits-program-manager' ),
+			'not-restored'       => __( 'That version could not be put back.', 'wpcredits-program-manager' ),
+			'consent-refreshed'  => __( 'The students\' answers have been read again, and the report shows what they say now.', 'wpcredits-program-manager' ),
+			'consent-failed'     => __( 'The students\' answers could not be read just now. The report is unchanged. Try again shortly.', 'wpcredits-program-manager' ),
+			'asked'              => __( 'The students have been asked.', 'wpcredits-program-manager' ),
+			'ask-nobody'         => __( 'There is nobody to ask: everybody in this semester who has written something has either answered or been asked in the last thirty days.', 'wpcredits-program-manager' ),
 			// Said in the same words to a member as to a stranger. Naming the capability
 			// would tell whoever tried exactly which one to go looking for.
-			'ask-refused'       => __( 'Only an Administrator can send that request. The students who have not answered are counted below; ask an Administrator to write to them.', 'wpcredits-program-manager' ),
-			'ask-unread'        => __( 'Nobody was written to, because the program records could not be read and there is no way to tell who has already answered. Try again shortly.', 'wpcredits-program-manager' ),
-			'bad-cohort'        => __( 'Choose the semester the report is about.', 'wpcredits-program-manager' ),
-			'refused'           => __( 'That is not something you can do here.', 'wpcredits-program-manager' ),
-			'unavailable'       => __( 'Semester reports are not available on this site yet.', 'wpcredits-program-manager' ),
-			'unknown'           => __( 'Something about that report could not be read.', 'wpcredits-program-manager' ),
+			'ask-refused'        => __( 'Only an Administrator can send that request. The students who have not answered are counted below; ask an Administrator to write to them.', 'wpcredits-program-manager' ),
+			'ask-unread'         => __( 'Nobody was written to, because the program records could not be read and there is no way to tell who has already answered. Try again shortly.', 'wpcredits-program-manager' ),
+			'bad-cohort'         => __( 'Choose the semester the report is about.', 'wpcredits-program-manager' ),
+			'refused'            => __( 'That is not something you can do here.', 'wpcredits-program-manager' ),
+			'unavailable'        => __( 'Semester reports are not available on this site yet.', 'wpcredits-program-manager' ),
+			'unknown'            => __( 'Something about that report could not be read.', 'wpcredits-program-manager' ),
 		);
 	}
 }
```

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-semester-report.php | tail -1
ALL PASS (626 checks)
$ php bin/test-submit-guard.php | tail -1
ALL PASS
$ php bin/test-institutions-screen.php | tail -1
ALL PASS
$ php bin/test-handlers.php | tail -1
ALL HANDLERS REACHED A NORMAL OUTCOME
```

(The count is one lower than the failing run's because the ask check moved into the suite's ask section, where a student waits to be asked.)

- [ ] **Step 4b: 30 days, and the docblock (fix round of 3 December, F9 and F7).** Ask the students' question says `30 days`, as the guide does; the copy rule spells out zero to nine only. `render_actions()`'s docblock no longer says the Decide row holds Approve on a draft. Scratch commit `88e23415`.

```diff
diff --git a/bin/test-semester-report.php b/bin/test-semester-report.php
index c945cd8e..acbb58e3 100644
--- a/bin/test-semester-report.php
+++ b/bin/test-semester-report.php
@@ -2414,7 +2414,7 @@ $GLOBALS['mail']   = array();
 
 run_handler_with( WPCPM_Semester_Report_Screen::ACTION_ASK, form_fields( $ask_form )['fields'] );
 ck( 'a manager pressing it with scripts off is asked first, with the count, the institution and the semester, and nothing is sent', array(
-	has( $GLOBALS['died'], '<p>Ask 1 student of ' . esc_html( WPCPM_Institutions_Index::row( $A )['name'] ) . ' to answer for the ' . esc_html( WPCPM_Cohort::label( $COHORT ) ) . ' report? Each is sent one email, and nobody is asked again for thirty days.</p>' ),
+	has( $GLOBALS['died'], '<p>Ask 1 student of ' . esc_html( WPCPM_Institutions_Index::row( $A )['name'] ) . ' to answer for the ' . esc_html( WPCPM_Cohort::label( $COHORT ) ) . ' report? Each is sent one email, and nobody is asked again for 30 days.</p>' ),
 	has( $GLOBALS['died'], '>Ask the students</button>' ),
 	$GLOBALS['mail'],
 	get_user_meta( $dana, WPCPM_Semester_Report_Screen::META_ASKED, true ),
```

```text
$ php bin/test-semester-report.php | grep -E '^FAIL|FAILED'
FAIL a manager pressing it with scripts off is asked first, with the count, the institution and the semester, and nothing is sent
1 FAILED (626 checks)
```

```diff
diff --git a/includes/modules/class-wpcpm-semester-report-screen.php b/includes/modules/class-wpcpm-semester-report-screen.php
index 46645b19..30257aeb 100644
--- a/includes/modules/class-wpcpm-semester-report-screen.php
+++ b/includes/modules/class-wpcpm-semester-report-screen.php
@@ -1433,12 +1433,12 @@ final class WPCPM_Semester_Report_Screen {
 	}
 
 	/**
-	 * The buttons beside the form: print, re-read consent, and approve or reopen depending
-	 * on the report's state.
+	 * The buttons beside the form: print, re-read consent, and reopen an approved report.
 	 *
 	 * On the parts (design 6.3): one row of Print this report and Check the students' answers again (secondary), today's
-	 * sentence about asking, then the Decide row: Approve this report (primary) on a draft, Reopen for editing
-	 * (secondary) on an approved report, each acting at once as today, with no question.
+	 * sentence about asking, then, on an approved report, the Decide row with Reopen for editing (secondary), acting at
+	 * once. A draft has no Decide row since Scan release 2: Approve this report is a button of the editor's own form,
+	 * which saves what the editor holds first and then asks (`render_editor()`, `handle_approve()`).
 	 *
 	 * @param WP_Post $post   The report.
 	 * @param string  $state  `draft` or `approved`.
@@ -3061,7 +3061,7 @@ final class WPCPM_Semester_Report_Screen {
 			array(
 				'question'     => sprintf(
 					/* translators: 1: a number of students, 2: the institution's name, 3: the semester, such as January to June 2026. */
-					_n( 'Ask %1$s student of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for thirty days.', 'Ask %1$s students of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for thirty days.', count( $candidates ), 'wpcredits-program-manager' ),
+					_n( 'Ask %1$s student of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', 'Ask %1$s students of %2$s to answer for the %3$s report? Each is sent one email, and nobody is asked again for 30 days.', count( $candidates ), 'wpcredits-program-manager' ),
 					number_format_i18n( count( $candidates ) ),
 					self::institution_name( $record ),
 					WPCPM_Cohort::label( $cohort )
```

```text
$ php bin/test-semester-report.php | tail -1
ALL PASS (626 checks)
```

- [ ] **Step 5: The checks every task ends with.** Proved: the battery after this task named one suite, `bin/test-submit-guard.php` ("every file under includes/ that prints a data-wpcpm-confirm mark ... has a row in the surface table"), which the row in this task's test diff answers; green after it.
- [ ] **Step 6: Commit**

```bash
git add includes/modules/class-wpcpm-semester-report-screen.php bin/test-semester-report.php bin/test-submit-guard.php
git commit -m "Scan release 2: the semester report's Approve saves what the editor holds and asks first, Ask the students asks with its count, and the wp-admin picker and button are named and styled" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 5: The irreversible presses on free screens ask on the server too

Findings: IDB-03 in part (withdrawing an uploaded agreement), SPA-26 (Cancel the event, Remove the PDF, Void a claim, Remove account), INS-29 in part. Scope **M**. Scratch commit: `c4b5705b`. Graduating or withdrawing a student and the institution application's Delete for good are in taken files and wait for part two.

**Files:**
- Modify: `includes/modules/class-wpcpm-institution-agreement.php` (`handle_withdraw()`), `class-wpcpm-institution-panel.php` (`withdraw_words()`, public)
- Modify: `includes/modules/class-wpcpm-sponsor-event-queue.php` (`ask_cancel()`, called by `handle_cancel()` and `handle_program_cancel()`)
- Modify: `includes/modules/class-wpcpm-sponsor-report-files.php` (`handle_remove()`)
- Modify: `includes/modules/class-wpcpm-sponsors.php` (`handle_claim_void()`, `handle_members()`'s detach, `void_question()`, `remove_question()`)
- Test: `bin/test-institution-agreement.php`, `test-sponsor-event-queue.php`, `test-sponsor-report.php`, `test-sponsors-screen.php`, `test-sponsors-accounts.php`

**The rule:** each handler asks after its own checks (and after a note's refusal, so nobody is asked and then refused) and before it acts. Each suite's press helper posts the yes (a press with the script on); `$GLOBALS['scripts_off']` makes one without it.

**The words** (the server's page; the button on the page names the act):

| Press | Question | Button |
| --- | --- | --- |
| Withdraw (Institution Dashboard) | the button's own question, by the ground the policy allowed (`withdraw_confirm()`) | `Withdraw it` or `Withdraw it on the institution's behalf` |
| Cancel with a note, Cancel the event | `Cancel %s for everyone? Everyone who joined is told, and this cannot be undone.` (translators: the event's title) | `Cancel the event` |
| Remove the PDF | `Remove the PDF from the sponsor report for the term ending %s? The file is deleted from this site.` (translators: the last day of the sponsor's term, in the site's date format) | `Remove the PDF` |
| Void | `Void the claim of %1$s on %2$s? They may then claim again.` (translators: 1: the person's name, 2: the offer's title; `this offer` when it has none) | `Void the claim` |
| Remove (an account) | `Remove %1$s (%2$s) from %3$s? The account stays on this site and no longer acts for the sponsor.` (translators: 1: the account's display name, 2: its email address, 3: the sponsor's name) | `Remove the account` |

- [ ] **Step 1: Write the failing checks**

```diff
diff --git a/bin/test-institution-agreement.php b/bin/test-institution-agreement.php
index e349e951..7b1e25f0 100644
--- a/bin/test-institution-agreement.php
+++ b/bin/test-institution-agreement.php
@@ -333,6 +333,21 @@ function wp_get_referer() { return '' !== $GLOBALS['referer'] ? $GLOBALS['refere
 function check_admin_referer( $a = -1, $q = '_wpnonce' ) { $GLOBALS['nonces'][] = $a; return true; }
 function wp_safe_redirect( $to ) { throw new Exception( 'redirect: ' . $to ); }
 function wp_die( $m = '', $c = 0 ) { throw new Exception( 'wp_die: ' . $m ); }
+function wp_verify_nonce( $nonce, $action = -1 ) { return 'nonce-' . $action === (string) $nonce ? 1 : false; }
+function wp_nonce_ays( $action ) { throw new Exception( 'wp_die: ays ' . $action ); }
+// What the question page prints with (Scan release 2), for the one press this suite makes with scripts off.
+if ( ! function_exists( 'esc_url' ) ) {
+	function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES ); }
+}
+if ( ! function_exists( 'esc_attr' ) ) {
+	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
+}
+if ( ! function_exists( 'esc_html' ) ) {
+	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
+}
+if ( ! function_exists( 'esc_html__' ) ) {
+	function esc_html__( $text, $domain = null ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
+}
 
 /**
  * `wp_check_filetype_and_ext()` as WordPress writes it: the name, cross-checked with fileinfo.
@@ -1027,6 +1042,14 @@ function sign_in( $id, $name, $email, $can_manage = false ) {
 function run( $method ) {
 	unset( $GLOBALS['umeta'][ $GLOBALS['uid'] ][ WPCPM_Flash::META ] );
 
+	// A press with the script on: its question answered yes (Scan release 2). `$GLOBALS['scripts_off']` is a press
+	// without it, which the server asks on a page of its own.
+	if ( empty( $GLOBALS['scripts_off'] ) ) {
+		$_POST[ WPCPM_Request::CONFIRMED ] = '1';
+	} else {
+		unset( $_POST[ WPCPM_Request::CONFIRMED ] );
+	}
+
 	try {
 		call_user_func( array( 'WPCPM_Institution_Agreement', $method ) );
 	} catch ( Exception $e ) {
@@ -2598,6 +2621,10 @@ ck( 'a clean note is returned as before, and the press dropped what the refusal
 
 /* ---- withdraw ----------------------------------------------------------- */
 
+// Withdraw asks first in the panel's own words (Scan release 2, IDB-03), so the panel is loaded here, ahead of the
+// outcomes it words further down.
+require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-institution-panel.php';
+
 echo "\n=== handle_withdraw(): the file goes at once, and nobody is emailed ===\n";
 
 $id                 = review_world();
@@ -2617,6 +2644,23 @@ ck( 'a tutor of the institution withdrawing its document gets the one refusal',
 ck( 'and nothing changed: the file is there, the post and its meta as they were, no mail, no audit row, nothing sent to the base', array( array_keys( $GLOBALS['files'] ), serialize( $GLOBALS['pmeta'] ) === $meta_before, $GLOBALS['mail'], $GLOBALS['audit'], $GLOBALS['patched'] ), array( array( '2026/deadbeef.pdf' ), true, array(), array(), array() ) );
 $GLOBALS['levels']  = array();
 
+// Scan release 2 (IDB-03): with scripts off the member is asked first, in the button's own words, on a page that posts
+// the press again with the mark, and nothing goes.
+$id                     = review_world();
+$GLOBALS['caps']        = false;
+$GLOBALS['uid']         = 4;
+$GLOBALS['scripts_off'] = true;
+$_POST['_wpnonce']      = 'nonce-' . WPCPM_Institution_Agreement::ACTION_WITHDRAW . '_' . $id;
+$asked                  = run( 'handle_withdraw' );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off a member\'s Withdraw asks first, in the button\'s words, and the file stays', array(
+	false !== strpos( $asked, '<p>Withdraw the signed agreement waiting for review? The file is deleted from this site straight away and nothing is kept from it. You can upload another whenever you are ready.</p>' ),
+	false !== strpos( $asked, '>Withdraw it</button>' ),
+	false !== strpos( $asked, 'name="wpcpm_agreement_post" value="' . $id . '"' ),
+	array_keys( $GLOBALS['files'] ),
+	$GLOBALS['audit'],
+), array( true, true, true, array( '2026/deadbeef.pdf' ), array() ) );
+
 $id                 = review_world();
 $GLOBALS['caps']    = false;
 $GLOBALS['uid']     = 4;
diff --git a/bin/test-sponsor-event-queue.php b/bin/test-sponsor-event-queue.php
index 7f86d26e..6d43fa90 100644
--- a/bin/test-sponsor-event-queue.php
+++ b/bin/test-sponsor-event-queue.php
@@ -339,6 +339,12 @@ function wp_die( $message = '', $title = '', $args = array() ) {
 	throw new Queue_Test_Die( (string) $message );
 }
 function wp_safe_redirect( $location, $status = 302 ) { throw new Queue_Test_Left( (string) $location ); }
+// The server's own question (Scan release 2): the first press's nonce, checked as check_admin_referer() checks it here.
+function wp_verify_nonce( $nonce, $action = -1 ) { return $GLOBALS['nonce_ok'] ? 1 : false; }
+function wp_nonce_ays( $action ) { throw new Queue_Test_Die( 'The link you followed has expired.' ); }
+if ( ! function_exists( 'wp_get_referer' ) ) {
+	function wp_get_referer() { return 'https://site.example/administrator-dashboard/'; }
+}
 
 /** A value as the database hands it back: text, whatever went in, and an array whole. */
 function db_value( $value ) {
@@ -851,6 +857,11 @@ function press( $method, array $fields, $uid ) {
 	$GLOBALS['died_code'] = null;
 	$_POST                = wp_slash( array_merge( array( 'wpcpm_return' => 'dashboard', 'wpcpm_return_to' => 'sponsor-events' ), $fields ) );
 
+	// A press with the script on: its question answered yes (Scan release 2); `$GLOBALS['scripts_off']` is one without.
+	if ( empty( $GLOBALS['scripts_off'] ) ) {
+		$_POST[ WPCPM_Request::CONFIRMED ] = '1';
+	}
+
 	unset( $GLOBALS['flash'][ (int) $uid ]['institutions'] );
 	WPCPM_Flash::new_request();
 
@@ -1561,6 +1572,20 @@ ck(
 	array( array( 'sevent-busy', $admin_card ), true )
 );
 
+// Scan release 2 (SPA-26): with scripts off the cancel asks first, naming the event, and nothing is canceled or sent.
+$GLOBALS['sent']        = array();
+$before_ask             = store_state();
+$GLOBALS['scripts_off'] = true;
+$cancel_asked           = attempt( static function () use ( $new ) { return press( 'handle_cancel', decision( $new, 'The host is ill; we will plan another date with you.' ), MANAGER ); } );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off Cancel with a note asks first, naming the event, with its note posted again, and nothing is canceled or sent', array(
+	$cancel_asked[0],
+	false !== strpos( (string) $cancel_asked[1], '<p>Cancel ' . esc_html( get_post( $new )->post_title ) . ' for everyone? Everyone who joined is told, and this cannot be undone.</p>' ),
+	false !== strpos( (string) $cancel_asked[1], 'value="The host is ill; we will plan another date with you."' ),
+	store_state() === $before_ask,
+	$GLOBALS['sent'],
+), array( 'died', true, true, true, array() ) );
+
 $GLOBALS['sent'] = array();
 $cancel_note     = 'The host is ill; we will plan another date with you.';
 $cancel_left     = attempt( static function () use ( $new, $cancel_note ) { return press( 'handle_cancel', decision( $new, $cancel_note ), MANAGER ); } );
diff --git a/bin/test-sponsor-report.php b/bin/test-sponsor-report.php
index 70792473..afc4a0f0 100644
--- a/bin/test-sponsor-report.php
+++ b/bin/test-sponsor-report.php
@@ -723,6 +723,9 @@ function wp_get_post_revisions( $post = 0, $args = null ) {
 
 function wp_safe_redirect( $url, $status = 302 ) { throw new WPCPM_Test_Left( 'redirect:' . $url ); }
 function wp_die( $message = '', $title = '', $args = array() ) { throw new WPCPM_Test_Left( 'die:' . ( is_int( $title ) ? $title : 0 ) . ':' . $message ); }
+// The server's own question (Scan release 2).
+function wp_nonce_ays( $action ) { throw new WPCPM_Test_Left( 'die:403:The link you followed has expired.' ); }
+function wp_get_referer() { return 'https://site.example/wp-admin/admin.php?page=wpcpm-sponsors&tab=reports'; }
 
 /**
  * The start of every response the files class sends: its one sender calls this first, with the
@@ -2763,6 +2766,12 @@ function query_of( $url ) { parse_str( (string) parse_url( html_entity_decode( (
 /** Run one of the files class's routes, and say where it ended. */
 function ran( $method ) {
 	$GLOBALS['sent'] = null;
+	// A press with the script on: its question answered yes (Scan release 2); `$GLOBALS['scripts_off']` is one without.
+	if ( empty( $GLOBALS['scripts_off'] ) ) {
+		$_POST[ WPCPM_Request::CONFIRMED ] = '1';
+	} else {
+		unset( $_POST[ WPCPM_Request::CONFIRMED ] );
+	}
 	try {
 		call_user_func( array( 'WPCPM_Sponsor_Report_Files', $method ) );
 	} catch ( WPCPM_Test_Left $left ) {
@@ -3006,6 +3015,18 @@ ck( 'a replacement whose record the database refuses keeps the PDF the report ha
 	array( $back, 'sreport-pdf-file', true, 'Mango-report-2026-v2.pdf', true, 1, false, false, 0 )
 );
 
+// Scan release 2 (SPA-26): with scripts off Remove the PDF asks first, naming the report's term, and the file stays.
+request( array(), form_for( $F::ACTION_REMOVE, $a25 ) );
+$GLOBALS['scripts_off'] = true;
+$remove_asked           = ran( 'handle_remove' );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off Remove the PDF asks first, naming the report\'s term, and the file and its record stay', array(
+	1 === preg_match( '#^die:0:<h1>Check before you go on</h1><p>Remove the PDF from the sponsor report for the term ending [^<?]+\? The file is deleted from this site\.</p>#', $remove_asked ),
+	false !== strpos( $remove_asked, '>Remove the PDF</button>' ),
+	isset( $GLOBALS['files'][ $now['path'] ] ),
+	$F::file_of( get_post( $a25 ) ) !== null,
+), array( true, true, true, true ) );
+
 $audit_mark = count( $GLOBALS['audit'] );
 request( array(), form_for( $F::ACTION_REMOVE, $a25 ) );
 $removed = ran( 'handle_remove' );
diff --git a/bin/test-sponsors-accounts.php b/bin/test-sponsors-accounts.php
index 0427c401..e4351526 100644
--- a/bin/test-sponsors-accounts.php
+++ b/bin/test-sponsors-accounts.php
@@ -518,7 +518,8 @@ function back_of( $html ) {
  * @return array What run() kept.
  */
 function post_to( $method, $action, array $fields ) {
-	request( array( 'action' => $action ), array_merge( array( '_wpnonce' => wp_create_nonce( $action ) ), $fields ) );
+	// A press with the script on: its question answered yes (Scan release 2).
+	request( array( 'action' => $action ), array_merge( array( '_wpnonce' => wp_create_nonce( $action ), WPCPM_Request::CONFIRMED => '1' ), $fields ) );
 
 	return run(
 		function () use ( $method ) {
diff --git a/bin/test-sponsors-screen.php b/bin/test-sponsors-screen.php
index f5d642b9..d432f8a5 100644
--- a/bin/test-sponsors-screen.php
+++ b/bin/test-sponsors-screen.php
@@ -849,6 +849,10 @@ function flash_left_but_last() {
 	return array( 'at', 'form' ) === $last ? $left : array( 'a record that is not one' => $last );
 }
 class WPCPM_Request {
+	// The server's question (Scan release 2), answered as the real one answers: through with the mark, else the page,
+	// which says the question; the page itself is bin/test-confirm.php's to read.
+	const CONFIRMED = 'wpcpm_confirmed';
+	public static function ask_first( array $args ) { if ( isset( $GLOBALS['post'][ self::CONFIRMED ] ) && '1' === (string) $GLOBALS['post'][ self::CONFIRMED ] ) { return; } wp_die( 'asked: ' . $args['question'] . ' | ' . $args['button'] ); }
 	public static function posted_text( $n, $f = '' ) { return isset( $GLOBALS['post'][ $n ] ) && is_scalar( $GLOBALS['post'][ $n ] ) ? trim( sanitize_text_field( (string) $GLOBALS['post'][ $n ] ) ) : $f; }
 	public static function posted_lines( $n, $f = '' ) { return isset( $GLOBALS['post'][ $n ] ) && is_scalar( $GLOBALS['post'][ $n ] ) ? trim( sanitize_textarea_field( (string) $GLOBALS['post'][ $n ] ) ) : $f; }
 	// As typed: neither cleaned nor trimmed (the suite's posts carry no slashes to take off).
@@ -1133,7 +1137,8 @@ $module = new WPCPM_Sponsors();
 update_option( WPCPM_Sponsors_Migration::OPT_REPORT, array( 'complete' => true, 'rows' => 3, 'posts' => 3, 'seeded' => 0, 'unseeded' => array(), 'unmapped' => array(), 'at' => time(), 'runs' => 1 ) );
 
 function post( array $fields, $action ) {
-	$GLOBALS['post'] = $fields;
+	// A press with the script on: its question answered yes (Scan release 2); `$GLOBALS['scripts_off']` is one without.
+	$GLOBALS['post'] = empty( $GLOBALS['scripts_off'] ) ? $fields + array( WPCPM_Request::CONFIRMED => '1' ) : $fields;
 	WPCPM_Flash::new_request();
 	// An Error is an outcome too, so a handler that fatals fails its own check instead of ending
 	// the run before the checks after it can say what else is wrong.
@@ -1424,6 +1429,11 @@ ck( 'an address with no account is not created here: provisioning does that', $r
 drop_kept();
 ck( 'and its sentence says Attach account takes an account that exists, and where a sponsor\'s first account is made', WPCPM_Sponsors::messages()['attach-no-account'], array( 'error', 'No account has that address. Attach account attaches an account that exists; a sponsor\'s first account is made with Create account on the No account view.' ) );
 $attached = WPCPM_Sponsor_Members::members_of( $A );
+// Scan release 2 (SPA-26): with scripts off Remove asks first, naming the account and the sponsor, and removes nobody.
+$GLOBALS['scripts_off'] = true;
+$r = post( array( 'wpcpm_sponsor' => $A, 'wpcpm_op' => 'detach', 'wpcpm_user' => $attached[0]->ID ), array( $module, 'handle_members' ) );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off Remove asks first, naming the account, its address and the sponsor, and the account stays', array( $r[0], false !== strpos( $r[1], 'asked: Remove ' . $attached[0]->display_name . ' (' . $attached[0]->user_email . ') from ' . WPCPM_Sponsors_Index::row( $A )['name'] . '? The account stays on this site and no longer acts for the sponsor. | Remove the account' ), count( WPCPM_Sponsor_Members::members_of( $A ) ) ), array( 'die', true, count( $attached ) ) );
 $r = post( array( 'wpcpm_sponsor' => $A, 'wpcpm_op' => 'detach', 'wpcpm_user' => $attached[0]->ID ), array( $module, 'handle_members' ) );
 ck( 'detach removes the one account', array( $r[2], WPCPM_Sponsor_Members::members_of( $A ) ), array( 'detached', array() ) );
 ck( 'the row\'s account flag is false at once', WPCPM_Sponsors_Index::row( $A )['dashboard_account'], false );
@@ -2113,6 +2123,11 @@ ck( 'Void carries the once attribute too, saying it is voiding, keeps its confir
 $GLOBALS['uid'] = 1;
 // post()'s redirect outcome is array( 'redirect', <url>, <flashed status> ) (see post() below),
 // so $r[2] is what carries the flashed status.
+// Scan release 2 (SPA-26): with scripts off Void asks first, naming the person and the offer, and voids nothing.
+$GLOBALS['scripts_off'] = true;
+$r = post( isset( $void_form[0] ) ? $void_form[0] : array(), array( $module, 'handle_claim_void' ) );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off Void asks first, naming the person and the offer, and the claim stands', array( $r[0], 1 === preg_match( '/^asked: Void the claim of Student Seven on [^?]+\? They may then claim again\. \| Void the claim$/', $r[1] ), WPCPM_Sponsor_Claims::has_claimed( 77, $offer_id ) ), array( 'die', true, true ) );
 $r = post( isset( $void_form[0] ) ? $void_form[0] : array(), array( $module, 'handle_claim_void' ) );
 ck( 'a manager presses Void: the claim is voided, the manager is told, and the press comes back to the Offers and codes tab', array( $r[2], WPCPM_Sponsor_Claims::has_claimed( 77, $offer_id ), WPCPM_Sponsor_Codes::counts( $offer_id )['void'], $r[1] ), array( 'claim-voided', false, 1, $home . '&tab=offers' ) );
 WPCPM_Flash::set( WPCPM_Sponsors::FLASH, (string) $r[2] );
```

- [ ] **Step 2: Run them to verify they fail** (the follow-on failures are the scripts-off press itself acting, as it does today)

```text
$ php bin/test-institution-agreement.php | grep FAIL
FAIL with scripts off a member's Withdraw asks first, in the button's words, and the file stays
$ php bin/test-sponsor-event-queue.php | grep FAIL | head -2
FAIL with scripts off Cancel with a note asks first, naming the event, with its note posted again, and nothing is canceled or sent
FAIL the manager cancels the Partner's approved event with a note: sevent-manager-canceled, back at the card
$ php bin/test-sponsor-report.php | grep FAIL | head -1
FAIL with scripts off Remove the PDF asks first, naming the report's term, and the file and its record stay
$ php bin/test-sponsors-screen.php | grep FAIL
FAIL with scripts off Remove asks first, naming the account, its address and the sponsor, and the account stays
FAIL detach removes the one account
FAIL with scripts off Void asks first, naming the person and the offer, and the claim stands
FAIL a manager presses Void: the claim is voided, the manager is told, and the press comes back to the Offers and codes tab
FAIL and the Offers and codes tab it lands on says so in Void's own words, once, above the bar
5 FAILED (529 checks)
```

- [ ] **Step 3: The server's questions**

```diff
diff --git a/includes/modules/class-wpcpm-institution-agreement.php b/includes/modules/class-wpcpm-institution-agreement.php
index 64b8cc34..d8b41e0c 100644
--- a/includes/modules/class-wpcpm-institution-agreement.php
+++ b/includes/modules/class-wpcpm-institution-agreement.php
@@ -2897,6 +2897,18 @@ class WPCPM_Institution_Agreement {
 
 		$record = (string) get_post_meta( $post_id, self::META_INSTITUTION, true );
 
+		// The file goes at once and cannot be had back, so the press asks first (Scan release 2, IDB-03): the
+		// button's own question, on a page of its own when the script did not ask it.
+		$words = WPCPM_Institution_Panel::withdraw_words( $post_id, $decision );
+
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => $words['question'],
+				'button'       => $words['button'],
+				'nonce_action' => self::ACTION_WITHDRAW . '_' . $post_id,
+			)
+		);
+
 		// The same lock accept and return take, for the same reason and from the other side:
 		// a member pressing Withdraw in the second a manager presses Accept must lose or win
 		// outright, never delete the file out from under an acceptance that is mid-flight.
diff --git a/includes/modules/class-wpcpm-institution-panel.php b/includes/modules/class-wpcpm-institution-panel.php
index 0590ba72..08e404ee 100644
--- a/includes/modules/class-wpcpm-institution-panel.php
+++ b/includes/modules/class-wpcpm-institution-panel.php
@@ -1680,6 +1680,23 @@ class WPCPM_Institution_Panel {
 		return __( 'This document is signed by somebody who can commit the institution.', 'wpcredits-program-manager' );
 	}
 
+	/**
+	 * Withdraw's question and its act, for the handler's own page when the script did not ask (Scan release 2,
+	 * IDB-03): the same words the button carries, chosen by the ground the policy allowed the press on.
+	 *
+	 * @param int   $post_id  Agreement post ID.
+	 * @param array $decision The policy's decision for the press.
+	 * @return array{question: string, button: string}
+	 */
+	public static function withdraw_words( $post_id, array $decision ) {
+		$as_manager = self::on_manager_ground( $decision );
+
+		return array(
+			'question' => self::withdraw_confirm( (int) $post_id, $as_manager ),
+			'button'   => self::withdraw_label( $as_manager ),
+		);
+	}
+
 	/**
 	 * Withdraw's words, for whoever the policy says is pressing it.
 	 *
diff --git a/includes/modules/class-wpcpm-sponsor-event-queue.php b/includes/modules/class-wpcpm-sponsor-event-queue.php
index 8b14cc59..ead3cfc9 100644
--- a/includes/modules/class-wpcpm-sponsor-event-queue.php
+++ b/includes/modules/class-wpcpm-sponsor-event-queue.php
@@ -1063,6 +1063,8 @@ final class WPCPM_Sponsor_Event_Queue {
 		$event = self::begin_sponsor( self::ACTION_CANCEL );
 		$note  = self::refuse_note( self::TYPED_CANCEL, (int) $event->ID, 'sevent-cancel-note-loss' );
 
+		self::ask_cancel( $event, self::ACTION_CANCEL );
+
 		$canceled = WPCPM_Sponsor_Event::cancel( $event, get_current_user_id() );
 
 		if ( is_wp_error( $canceled ) ) {
@@ -1165,7 +1167,10 @@ final class WPCPM_Sponsor_Event_Queue {
 	 * Nobody else is mailed, as for a change.
 	 */
 	public static function handle_program_cancel() {
-		$event    = self::begin_program( self::ACTION_PROGRAM_CANCEL );
+		$event = self::begin_program( self::ACTION_PROGRAM_CANCEL );
+
+		self::ask_cancel( $event, self::ACTION_PROGRAM_CANCEL );
+
 		$canceled = WPCPM_Sponsor_Event::cancel( $event, get_current_user_id() );
 
 		if ( is_wp_error( $canceled ) ) {
@@ -1175,6 +1180,27 @@ final class WPCPM_Sponsor_Event_Queue {
 		self::leave( 'sevent-manager-canceled' );
 	}
 
+	/**
+	 * A cancel cannot be taken back and tells everyone who joined, so it asks first (Scan release 2, SPA-26): the
+	 * browser's question when the script ran, else this page, naming the event.
+	 *
+	 * @param WP_Post $event  The event, checked by the press.
+	 * @param string  $action The press's action, which keys its nonce.
+	 */
+	private static function ask_cancel( WP_Post $event, $action ) {
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => sprintf(
+					/* translators: %s: the event's title. */
+					__( 'Cancel %s for everyone? Everyone who joined is told, and this cannot be undone.', 'wpcredits-program-manager' ),
+					(string) $event->post_title
+				),
+				'button'       => __( 'Cancel the event', 'wpcredits-program-manager' ),
+				'nonce_action' => $action . '_' . (int) $event->ID,
+			)
+		);
+	}
+
 	/**
 	 * What every press does first, in this order: the nonce keyed to the event the form names, so a
 	 * request without it learns nothing about which post IDs are events; the management capability;
diff --git a/includes/modules/class-wpcpm-sponsor-report-files.php b/includes/modules/class-wpcpm-sponsor-report-files.php
index 90e23f50..0f0ffd5f 100644
--- a/includes/modules/class-wpcpm-sponsor-report-files.php
+++ b/includes/modules/class-wpcpm-sponsor-report-files.php
@@ -261,6 +261,19 @@ final class WPCPM_Sponsor_Report_Files {
 			self::bounce( 'sreport-pdf-none', $post_id );
 		}
 
+		// The file is deleted for good, so the press asks first (Scan release 2, SPA-26), naming the report.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => sprintf(
+					/* translators: %s: the last day of the sponsor's term, in the site's date format. */
+					__( 'Remove the PDF from the sponsor report for the term ending %s? The file is deleted from this site.', 'wpcredits-program-manager' ),
+					self::day( WPCPM_Sponsor_Report::until_of( $post ) )
+				),
+				'button'       => __( 'Remove the PDF', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_REMOVE . '_' . $post_id,
+			)
+		);
+
 		WPCPM_Private_Files::forget( $file['path'] );
 		delete_post_meta( $post_id, WPCPM_Sponsor_Report::META_FILE );
 		delete_post_meta( $post_id, WPCPM_Sponsor_Report::META_FILE_NAME );
diff --git a/includes/modules/class-wpcpm-sponsors.php b/includes/modules/class-wpcpm-sponsors.php
index ceae69df..f140cda0 100644
--- a/includes/modules/class-wpcpm-sponsors.php
+++ b/includes/modules/class-wpcpm-sponsors.php
@@ -1502,7 +1502,19 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 			$this->redirect_back( self::mark_dashboard_account( $record, true ) ? 'attached' : 'record-unmarked' );
 		}
 
-		$user_id  = WPCPM_Request::posted_id( 'wpcpm_user' );
+		$user_id = WPCPM_Request::posted_id( 'wpcpm_user' );
+
+		// Scan release 2 (SPA-26): the browser's question, asked here when the script did not ask it.
+		if ( WPCPM_Sponsor_Members::is_member( $user_id, $record ) ) {
+			WPCPM_Request::ask_first(
+				array(
+					'question'     => self::remove_question( $user_id, $record ),
+					'button'       => __( 'Remove the account', 'wpcredits-program-manager' ),
+					'nonce_action' => self::ACTION_MEMBERS,
+				)
+			);
+		}
+
 		$detached = WPCPM_Sponsor_Members::is_member( $user_id, $record )
 			? WPCPM_Sponsor_Members::detach( $user_id, WPCPM_Sponsor_Members::REASON_REMOVED, get_current_user_id() )
 			: WPCPM_Sponsor_Policy::refusal();
@@ -2569,6 +2581,15 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 			$this->redirect_back( 'refused' );
 		}
 
+		// Scan release 2 (SPA-26): the browser's question, asked here when the script did not ask it.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => self::void_question( $offer, $user_id ),
+				'button'       => __( 'Void the claim', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_CLAIM_VOID . '_' . $offer_id . '_' . $user_id,
+			)
+		);
+
 		// void_claim() answers true, false or a WP_Error (the pool's lock can be another
 		// request's for a moment), which is not the same "nothing to void" as a person
 		// holding no claim, so the busy answer gets its own status rather than folding into
@@ -2582,6 +2603,45 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 		$this->redirect_back( $voided ? 'claim-voided' : 'claim-void-none' );
 	}
 
+	/**
+	 * Void's question, naming the person and the offer (Scan release 2, SPA-19, SPA-26).
+	 *
+	 * @param array $offer   The offer, as `WPCPM_Sponsor_Offers::read()` gives it.
+	 * @param int   $user_id The person whose claim it is.
+	 * @return string
+	 */
+	private static function void_question( array $offer, $user_id ) {
+		$user = get_userdata( (int) $user_id );
+		$name = $user instanceof WP_User && '' !== trim( (string) $user->display_name ) ? (string) $user->display_name : (string) (int) $user_id;
+
+		return sprintf(
+			/* translators: 1: the person's name, 2: the offer's title. */
+			__( 'Void the claim of %1$s on %2$s? They may then claim again.', 'wpcredits-program-manager' ),
+			$name,
+			isset( $offer['title'] ) && '' !== trim( (string) $offer['title'] ) ? (string) $offer['title'] : __( 'this offer', 'wpcredits-program-manager' )
+		);
+	}
+
+	/**
+	 * Remove's question, naming the account and the sponsor (Scan release 2, SPA-19, SPA-26).
+	 *
+	 * @param int    $user_id The account.
+	 * @param string $record  Sponsor key.
+	 * @return string
+	 */
+	private static function remove_question( $user_id, $record ) {
+		$user = get_userdata( (int) $user_id );
+		$row  = WPCPM_Sponsors_Index::row( $record );
+
+		return sprintf(
+			/* translators: 1: the account's display name, 2: its email address, 3: the sponsor's name. */
+			__( 'Remove %1$s (%2$s) from %3$s? The account stays on this site and no longer acts for the sponsor.', 'wpcredits-program-manager' ),
+			$user instanceof WP_User ? (string) $user->display_name : (string) (int) $user_id,
+			$user instanceof WP_User ? (string) $user->user_email : '',
+			is_array( $row ) && '' !== trim( (string) $row['name'] ) ? (string) $row['name'] : (string) $record
+		);
+	}
+
 	/**
 	 * Every offer with its state and counts, who claimed from it (decision 7: managers read
 	 * names), a Void button per claim, and a Seed button for a sponsor with an account and no
```

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-institution-agreement.php | tail -1
ALL PASS
$ php bin/test-sponsor-event-queue.php | tail -1
ALL PASS (167 checks)
$ php bin/test-sponsor-report.php | tail -1
ALL PASS (231 checks)
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (529 checks)
$ php bin/test-sponsors-accounts.php | tail -1
ALL PASS (176 checks)
$ php bin/test-handlers.php | tail -1
ALL HANDLERS REACHED A NORMAL OUTCOME
$ php bin/test-institutions-screen.php | tail -1
ALL PASS
```

- [ ] **Step 5: The checks every task ends with.** Proved: battery green after this task.
- [ ] **Step 6: Commit**

```bash
git add includes/modules/class-wpcpm-institution-agreement.php includes/modules/class-wpcpm-institution-panel.php includes/modules/class-wpcpm-sponsor-event-queue.php includes/modules/class-wpcpm-sponsor-report-files.php includes/modules/class-wpcpm-sponsors.php bin/test-institution-agreement.php bin/test-sponsor-event-queue.php bin/test-sponsor-report.php bin/test-sponsors-screen.php bin/test-sponsors-accounts.php
git commit -m "Scan release 2: withdrawing an agreement, canceling an event, removing a report's PDF, voiding a claim and removing an account ask on the server too" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 6: The Sponsors screen: questions before mail, and names

Findings: SPA-12, SPA-13, SPA-14 (its line and its name; its question is part two's, ruling 9), SPA-01 (severity 1, in part), SPA-19, SPA-11, SPA-31 parts two and three, INS-15. Scope **M**. Can be struck by the owner without touching Tasks 7 and 8. Scratch commits: `807f227d` (steps 1, 3, 4 and 5), `d532b24f` (Return asks nothing more, ruling 5), `40e805c1` (step 6, which proves step 2), `66d0e2d7` and `1f623327` (step 7, then **Draft a report** left bare for the fence, ruling 11), `58f2a842` (step 8), `e23ab5ba` and `96932719` (step 8b, the fix round).

**Files:**
- Modify: `includes/modules/class-wpcpm-sponsor-agreement.php` (`revoke_question()`, `handle_revoke()`)
- Modify: `includes/modules/class-wpcpm-sponsors.php` (Void's and Remove's forms; the agreement forms' `$context`; the three queue lists' links; the Attach account label; the seed heading; the offers' count cells)
- Modify: `includes/modules/class-wpcpm-sponsors-table.php` (`column_account()`, `record_row_actions()`)
- Modify: `includes/class-wpcpm-return.php` (`render_dashboard_link()` gains `$context`)
- Modify: `includes/modules/class-wpcpm-institution-people.php` (`render_remove_form()`, `render_former()`)
- Test: `bin/test-sponsor-event-queue.php`, `test-sponsor-agreement.php`, `test-sponsors-screen.php`, `test-sponsors-accounts.php`, `test-return.php`, `test-institution-people.php`

`class-wpcpm-sponsor-event-queue.php` and `class-wpcpm-sponsor-report-screen.php` are not changed by this task: Return asks nothing more (ruling 5), and **Draft a report** keeps its bare name (ruling 11).

**The words:**

| Where | Words |
| --- | --- |
| Take it out of force (button and page) | `Take the agreement of %1$s out of force? Your note is emailed exactly as you wrote it to the company's %2$s account.` / `... %2$s accounts.` (`_n()`; translators: 1: the sponsor's name, 2: a number of accounts); with no account, `Take the agreement of %s out of force? The company has no account to email, so tell it yourself.` (translators: the sponsor's name); button `Take it out of force` |
| Void's and Remove's browser questions | the server's questions of Task 5 |
| Void's button, with its words for a screen reader | one string, `Void<span class="screen-reader-text"> the claim of %s</span>` (translators: the person whose claim it is) |
| Remove's button, for a screen reader | `Remove` + the account's display name |
| The No account view's Ready line, an account at the address | `Ready: the account that already uses this address will be attached and can then open the Sponsor Dashboard` |
| Create account's link, with its words for a screen reader | one string, `Create account<span class="screen-reader-text"> for %s</span>` (translators: the sponsor's name) |
| Open on the Administrator Dashboard, on the queue tab's posts, offers and events lists, for a screen reader | the link's words + the item's title |
| Take it out of force, Record it as on file, for a screen reader | the button's words + the sponsor's name |
| The Institutions screen's Remove, Leave and Re-add, for a screen reader | the button's words + the member's name (`member_name()`) |
| The Attach account box | its label `Email address`, now seen |
| Above the seed buttons on the Offers and codes tab | `Sponsors with no offer yet` (an `<h3>`, drawn once, only when a seed button is) |
| A shared offer's Available, Claimed, Void and Warns at | empty cells |

- [ ] **Step 1: Take it out of force asks first (SPA-13), and Return with a note asks nothing more (SPA-12, ruling 5). Proved.** Take it out of force carries the question on its button too, its class kept (ruling 10). Return's panel, its required note and its button that names the act are the question: `handle_return()` refuses a press with no note (`refuse_note()`, then `note_refusal()` answers `sevent-note-empty`) before the store is asked or anybody is mailed, with scripts on or off, and this step pins that.

- [ ] **Step 2: The No account view says what Create account does to an address that already has an account, and the link names its sponsor (SPA-01, SPA-14 in part). Proved.** Both rules stay (ruling 9): approving a public application never takes over an existing account, and Create account on an Approved record attaches the account at its address knowingly, and the line now says so. Nothing else changes about the link: it is the same nonce link to `handle_provision()`.

- [ ] **Step 3: Void and Remove name their person (SPA-19, part). Proved.** Their browser questions are Task 5's, and their buttons carry the name for a screen reader.

- [ ] **Step 4: The checks of steps 1 and 3**

```diff
diff --git a/bin/test-sponsor-agreement.php b/bin/test-sponsor-agreement.php
index a05e2dee..7ef6e448 100644
--- a/bin/test-sponsor-agreement.php
+++ b/bin/test-sponsor-agreement.php
@@ -257,6 +257,9 @@ function wp_mail( $to, $subject, $body, $headers = array() ) { $GLOBALS['mailed_
 function nocache_headers() {}
 function wp_safe_redirect( $u ) { throw new WPCPM_Test_Redirect( $u ); }
 function wp_die( $m, $t = '', $a = array() ) { throw new WPCPM_Test_Redirect( 'die:' . ( is_int( $t ) ? $t : 0 ) . ':' . $m ); }
+// The server's own question (Scan release 2): the first press's nonce, held as check_admin_referer() holds it here.
+function wp_verify_nonce( $nonce, $action = -1 ) { return null === $GLOBALS['nonce_held'] || $GLOBALS['nonce_held'] === $action ? 1 : false; }
+function wp_nonce_ays( $action ) { throw new WPCPM_Test_Redirect( 'die:403:The link you followed has expired.' ); }
 
 /**
  * WordPress's own name-and-type map, over the real finfo.
@@ -488,6 +491,12 @@ function post_file( $path, $name = 'agreement.pdf', $size = null, $error = UPLOA
 function ran( $method ) {
 	// A press is a request of its own, and the page it goes back to another.
 	WPCPM_Flash::new_request();
+	// A press with the script on: its question answered yes (Scan release 2); `$GLOBALS['scripts_off']` is one without.
+	if ( empty( $GLOBALS['scripts_off'] ) ) {
+		$_POST[ WPCPM_Request::CONFIRMED ] = '1';
+	} else {
+		unset( $_POST[ WPCPM_Request::CONFIRMED ] );
+	}
 	try {
 		call_user_func( array( 'WPCPM_Sponsor_Agreement', $method ) );
 	} catch ( WPCPM_Test_Redirect $e ) {
@@ -962,6 +971,17 @@ $GLOBALS['nonce_held'] = WPCPM_Sponsor_Agreement::ACTION_REINSTATE . '_' . $repl
 $stale_revoke          = ran( 'handle_revoke' );
 $GLOBALS['nonce_held'] = null;
 ck( 'Revoke with a nonce minted for Reinstate dies before the agreement leaves force or anybody is mailed', array( $stale_revoke, (string) get_post_meta( $replacement, WPCPM_Sponsor_Agreement::META_STATE, true ), WPCPM_Sponsors_Index::row( $S )['agreement']['status'], count( $GLOBALS['mail'] ) ), array( 'die:403:The link you followed has expired.', 'accepted', 'Accepted', 0 ) );
+// Scan release 2 (SPA-13): with scripts off Take it out of force asks first, naming the company and how many of its
+// accounts the note is emailed to, and nothing leaves force or is mailed.
+$GLOBALS['scripts_off'] = true;
+$revoke_asked           = ran( 'handle_revoke' );
+$GLOBALS['scripts_off'] = false;
+ck( 'with scripts off Take it out of force asks first, naming the company and how many are emailed, and the agreement stays in force', array(
+	1 === preg_match( '#^die:0:<h1>Check before you go on</h1><p>Take the agreement of [^?<]+ out of force\? Your note is emailed exactly as you wrote it to the company&\#039;s \d+ accounts?\.</p>#', $revoke_asked ),
+	false !== strpos( $revoke_asked, 'value="The company asked us to put this one out of force."' ),
+	(string) get_post_meta( $replacement, WPCPM_Sponsor_Agreement::META_STATE, true ),
+	count( $GLOBALS['mail'] ),
+), array( true, true, 'accepted', 0 ) );
 $GLOBALS['nonce'] = array();
 ran( 'handle_revoke' );
 ck( 'the accepted document is revoked', array( end( $GLOBALS['flash'] )[1], (string) get_post_meta( $replacement, WPCPM_Sponsor_Agreement::META_STATE, true ) ), array( 'agreement-revoked', 'revoked' ) );
diff --git a/bin/test-sponsors-screen.php b/bin/test-sponsors-screen.php
index d432f8a5..a6229f47 100644
--- a/bin/test-sponsors-screen.php
+++ b/bin/test-sponsors-screen.php
@@ -1999,8 +1999,9 @@ ck( 'every form on it posts the Accounts tab and the sponsor beside its own fiel
 ck( 'each is an inline form posting to admin-post.php, with the once attribute and its busy word: Remove with its confirm, Attach account with the address it asks for, and the switch', array(
 	post_forms( $view_b ),
 	post_forms( $view_b, true ),
-	false !== strpos( $view_b, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Removing" data-wpcpm-confirm="Remove this account from the sponsor?">' ),
-	false !== strpos( $view_b, '<button type="submit" class="button-link-delete">Remove</button></form></li></ul>' ),
+	// Scan release 2 (SPA-19): the question names the account, its address and the sponsor, and the button the account.
+	1 === preg_match( '#<form method="post" action="https://example\.test/wp-admin/admin-post\.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Removing" data-wpcpm-confirm="Remove [^"(]+ \([^"@]+@[^")]+\) from [^"?]+\? The account stays on this site and no longer acts for the sponsor\.">#', $view_b ) && 1 === preg_match( '#<button type="submit" class="button-link-delete">Remove<span class="screen-reader-text"> [^<]+</span></button>#', $view_b ),
+	1 === preg_match( '#<button type="submit" class="button-link-delete">Remove<span class="screen-reader-text"> [^<]+</span></button></form></li></ul>#', $view_b ),
 	false !== strpos( $view_b, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Attaching">' ),
 	false !== strpos( $view_b, '<label class="screen-reader-text" for="wpcpm-attach-' . $B . '">Email address</label><input type="email" id="wpcpm-attach-' . $B . '" name="wpcpm_email" placeholder="name@company.example" required /> <button type="submit" class="button">Attach account</button></form>' ),
 	false !== strpos( $view_b, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Switching">' ),
@@ -2117,7 +2118,8 @@ ck( 'a claimant is listed to the manager with name, address, the last four chara
 $void_form = form_fields_of( $screen, WPCPM_Sponsors::ACTION_CLAIM_VOID );
 ck( 'Void carries the once attribute too, saying it is voiding, keeps its confirm, and names the tab its press comes back to', array(
 	post_forms( $screen, true ),
-	false !== strpos( $screen, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Voiding" data-wpcpm-confirm="Void this claim? The person may then claim again.">' ),
+	// Scan release 2 (SPA-19): the question names the person and the offer, and the button the person.
+	1 === preg_match( '#<form method="post" action="https://example\.test/wp-admin/admin-post\.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Voiding" data-wpcpm-confirm="Void the claim of Student Seven on [^"?]+\? They may then claim again\.">#', $screen ) && false !== strpos( $screen, '>Void<span class="screen-reader-text"> the claim of Student Seven</span></button>' ),
 	isset( $void_form[0][ WPCPM_Sponsors::TAB_FIELD ] ) ? $void_form[0][ WPCPM_Sponsors::TAB_FIELD ] : '',
 ), array( array(), true, 'offers' ) );
 $GLOBALS['uid'] = 1;
@@ -2367,6 +2369,8 @@ echo "\n=== The agreement review on the Sponsors screen ===\n";
 // already true) needs this stub to answer for those two as well, even though nothing below
 // exercises them directly.
 class WPCPM_Sponsor_Agreement {
+	// Take it out of force's question (Scan release 2), standing in for the real one, which bin/test-sponsor-agreement.php reads.
+	public static function revoke_question( $post_id ) { return 'Take the agreement of the sponsor out of force?'; }
 	const ACTION_ACCEPT = 'wpcpm_sponsor_agr_accept';
 	const ACTION_RETURN = 'wpcpm_sponsor_agr_return';
 	const ACTION_REVOKE = 'wpcpm_sponsor_agr_revoke';
```

And the two checks that pin Return as it is (on top of Task 5's suite):

```diff
diff --git a/bin/test-sponsor-event-queue.php b/bin/test-sponsor-event-queue.php
index 6d43fa90..2e306eb9 100644
--- a/bin/test-sponsor-event-queue.php
+++ b/bin/test-sponsor-event-queue.php
@@ -1464,13 +1464,28 @@ ck(
 	},
 	array( array( 'sevent-note-empty', $admin_card ), array( 'sevent-note-empty', $admin_card ), array( 'sevent-return-note-loss', $admin_card ), true )
 );
+// Scan release 2 (SPA-12): Return's panel, its required note and the button that names the act are the question, so a
+// press with scripts off asks nothing more; one with no note is refused all the same, with nothing written or mailed.
+$GLOBALS['scripts_off'] = true;
+ck(
+	'with scripts off Return with no note is refused as it is with them on, and no question page is drawn',
+	static function () use ( $old ) {
+		$before = store_state();
+		return array( press( 'handle_return', decision( $old ), MANAGER ), store_state() === $before );
+	},
+	array( array( 'sevent-note-empty', $admin_card ), true )
+);
+$GLOBALS['scripts_off'] = false;
 
 // A person put on the waiting event by hand, as before the approval: the return's mail is pinned whole.
 attempt( static function () use ( $old ) { add_post_meta( $old, '_wpcpm_sevent_person', JOINER ); } );
 
 $GLOBALS['sent'] = array();
 $return_note     = "Move it to a weekday & say who \"hosts\" it.\nThe slides are in C:\\shared.";
-$return_left     = attempt( static function () use ( $old, $return_note ) { return press( 'handle_return', decision( $old, $return_note ), MANAGER ); } );
+// Scan release 2 (SPA-12): pressed with scripts off, Return with its note acts at once; the checks below read what it did.
+$GLOBALS['scripts_off'] = true;
+$return_left            = attempt( static function () use ( $old, $return_note ) { return press( 'handle_return', decision( $old, $return_note ), MANAGER ); } );
+$GLOBALS['scripts_off'] = false;
 
 attempt( static function () use ( $old ) { delete_post_meta( $old, '_wpcpm_sevent_person', JOINER ); } );
 
```

- [ ] **Step 5: Run them to verify they fail, then the change, then pass**

```text
$ php bin/test-sponsor-agreement.php | grep FAIL
FAIL with scripts off Take it out of force asks first, naming the company and how many are emailed, and the agreement stays in force
FAIL the accepted document is revoked
$ php bin/test-sponsors-screen.php | grep FAIL
FAIL each is an inline form posting to admin-post.php, with the once attribute and its busy word: Remove with its confirm, Attach account with the address it asks for, and the switch
FAIL Void carries the once attribute too, saying it is voiding, keeps its confirm, and names the tab its press comes back to
```

The two Return checks pass on Task 5's code as it stands: they pin that this task adds nothing to Return. Against the planning commit that asked on Return's every press (`807f227d`), the suite failed, as it should once the question went:

```text
$ php bin/test-sponsor-event-queue.php | grep -E 'FAIL|FAILED'
FAIL the manager returns the Champion's event with a note: sevent-returned, back at the card
FAIL the store canceled it and kept the note as written, and wrote its row on the manager ground, which holds no note
FAIL the Champion's one member is mailed the note, told the event is canceled and that it can plan again, with the manager to reply to, and no calendar file: it never had one
FAIL returned already, it is refused as canceled, and nothing is written or mailed
FAIL every mail goes as the recording holds it, to the same people in the same order, byte for byte, the signature and footer apart, but what is listed as changed on purpose
5 FAILED (168 checks)
```

```diff
diff --git a/includes/modules/class-wpcpm-sponsor-agreement.php b/includes/modules/class-wpcpm-sponsor-agreement.php
index 2cb89dfd..0b2c1b7c 100644
--- a/includes/modules/class-wpcpm-sponsor-agreement.php
+++ b/includes/modules/class-wpcpm-sponsor-agreement.php
@@ -1340,6 +1340,27 @@ final class WPCPM_Sponsor_Agreement {
 		self::bounce( 'agreement-returned' );
 	}
 
+	/**
+	 * Take it out of force's question (Scan release 2, SPA-13): the sponsor and how many of its accounts the note
+	 * is emailed to, for the Agreements tab's button and the server's page alike.
+	 *
+	 * @param int $post_id The accepted agreement.
+	 * @return string
+	 */
+	public static function revoke_question( $post_id ) {
+		$record  = (string) get_post_meta( (int) $post_id, self::META_SPONSOR, true );
+		$row     = '' !== $record ? WPCPM_Sponsors_Index::row( $record ) : null;
+		$sponsor = is_array( $row ) && '' !== trim( (string) $row['name'] ) ? (string) $row['name'] : $record;
+		$members = '' !== $record ? count( WPCPM_Sponsor_Members::members_of( $record ) ) : 0;
+
+		return sprintf(
+			/* translators: 1: the sponsor's name, 2: a number of accounts. */
+			_n( 'Take the agreement of %1$s out of force? Your note is emailed exactly as you wrote it to the company\'s %2$s account.', 'Take the agreement of %1$s out of force? Your note is emailed exactly as you wrote it to the company\'s %2$s accounts.', $members, 'wpcredits-program-manager' ),
+			$sponsor,
+			number_format_i18n( $members )
+		);
+	}
+
 	/**
 	 * Take an accepted agreement out of force, with a note.
 	 *
@@ -1392,6 +1413,15 @@ final class WPCPM_Sponsor_Agreement {
 			self::bounce( 'agreement-revoke-note' );
 		}
 
+		// Scan release 2 (SPA-13): the note is emailed to the whole company, so the press asks first.
+		WPCPM_Request::ask_first(
+			array(
+				'question'     => self::revoke_question( $post_id ),
+				'button'       => __( 'Take it out of force', 'wpcredits-program-manager' ),
+				'nonce_action' => self::ACTION_REVOKE . '_' . $post_id,
+			)
+		);
+
 		// Read from the document's own meta and never from the form. The nonce is keyed to the
 		// document, and a posted record would be this form's claim about what it is acting on
 		// rather than the state the site is holding.
diff --git a/includes/modules/class-wpcpm-sponsors.php b/includes/modules/class-wpcpm-sponsors.php
index f140cda0..3a53a593 100644
--- a/includes/modules/class-wpcpm-sponsors.php
+++ b/includes/modules/class-wpcpm-sponsors.php
@@ -2718,13 +2719,19 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 						/* translators: %s: the code's last four characters. */
 						esc_html( sprintf( __( 'ending %s', 'wpcredits-program-manager' ), $who['last4'] ) )
 					);
-					printf( '<form method="post" action="%1$s" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-confirm="%3$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Voiding', 'wpcredits-program-manager' ), esc_attr__( 'Void this claim? The person may then claim again.', 'wpcredits-program-manager' ) );
+					// Scan release 2 (SPA-19): the question names the person and the offer, as the server's does.
+					printf( '<form method="post" action="%1$s" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-confirm="%3$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Voiding', 'wpcredits-program-manager' ), esc_attr( self::void_question( $offer, (int) $who['user_id'] ) ) );
 					wp_nonce_field( self::ACTION_CLAIM_VOID . '_' . $offer['id'] . '_' . $who['user_id'] );
 					printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_CLAIM_VOID ) );
 					printf( '<input type="hidden" name="wpcpm_offer" value="%d" />', (int) $offer['id'] );
 					printf( '<input type="hidden" name="wpcpm_user" value="%d" />', (int) $who['user_id'] );
 					printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TAB_FIELD ), esc_attr( 'offers' ) );
-					printf( '<button type="submit" class="button button-small">%s</button>', esc_html__( 'Void', 'wpcredits-program-manager' ) );
+					printf(
+						'<button type="submit" class="button button-small">%1$s<span class="screen-reader-text"> %2$s</span></button>',
+						esc_html__( 'Void', 'wpcredits-program-manager' ),
+						/* translators: %s: the person whose claim it is. */
+						esc_html( sprintf( __( 'the claim of %s', 'wpcredits-program-manager' ), '' !== $who['name'] ? $who['name'] : (string) $who['user_id'] ) )
+					);
 					echo '</form>';
 					echo '</li>';
 				}
@@ -3189,7 +3196,8 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 					'<form method="post" action="%1$s" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="%2$s" data-wpcpm-confirm="%3$s">',
 					esc_url( admin_url( 'admin-post.php' ) ),
 					esc_attr__( 'Removing', 'wpcredits-program-manager' ),
-					esc_attr__( 'Remove this account from the sponsor?', 'wpcredits-program-manager' )
+					// Scan release 2 (SPA-19): the question names the account and the sponsor, as the server's does.
+					esc_attr( self::remove_question( (int) $member->ID, $record ) )
 				);
 				wp_nonce_field( self::ACTION_MEMBERS );
 				printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_MEMBERS ) );
@@ -3197,7 +3205,7 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 				echo '<input type="hidden" name="wpcpm_op" value="detach" />';
 				printf( '<input type="hidden" name="wpcpm_user" value="%d" />', (int) $member->ID );
 				printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TAB_FIELD ), esc_attr( self::TAB_ACCOUNTS ) );
-				printf( '<button type="submit" class="button-link-delete">%s</button>', esc_html__( 'Remove', 'wpcredits-program-manager' ) );
+				printf( '<button type="submit" class="button-link-delete">%1$s<span class="screen-reader-text"> %2$s</span></button>', esc_html__( 'Remove', 'wpcredits-program-manager' ), esc_html( $member->display_name ) );
 				echo '</form></li>';
 			}
 
@@ -5081,7 +5089,8 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 				__( 'Revoking', 'wpcredits-program-manager' ),
 				array( WPCPM_Sponsor_Agreement::FIELD_POST => (int) $summary['agreement_id'] ),
 				__( 'Take it out of force', 'wpcredits-program-manager' ),
-				'',
+				// Scan release 2 (SPA-13): it emails the whole company, so it asks first, naming them.
+				WPCPM_Sponsor_Agreement::revoke_question( (int) $summary['agreement_id'] ),
 				__( 'Why it is out of force, in your own words. This is emailed to everybody at the company exactly as you write it. Nothing about their dashboard changes.', 'wpcredits-program-manager' ),
 				'',
 				// A refused press comes back with the note as it was typed.
@@ -5197,8 +5206,11 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 		}
 
 		if ( '' !== $confirm ) {
+			// Take it out of force asks too since Scan release 2, and keeps its plain button: the primary one is the
+			// reinstatement's, the card's one act that brings something back.
 			printf(
-				'<button type="submit" class="button button-primary" data-wpcpm-confirm="%1$s">%2$s</button>',
+				'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s</button>',
+				esc_attr( WPCPM_Sponsor_Agreement::ACTION_REVOKE === $action ? 'button' : 'button button-primary' ),
 				esc_attr( $confirm ),
 				esc_html( $label )
 			);
```

```text
$ php bin/test-sponsor-event-queue.php | tail -1
ALL PASS (168 checks)
$ php bin/test-sponsor-agreement.php | tail -1
ALL PASS (233 checks)
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (535 checks)
$ php bin/test-administrators-dashboard.php | tail -1
ALL PASS (571 checks)
$ php bin/test-handlers.php | tail -1
ALL HANDLERS REACHED A NORMAL OUTCOME
```

- [ ] **Step 6: The No account view's line and Create account's name (step 2)**

The checks, in `bin/test-sponsors-accounts.php` (free). The row's actions are read by `actions_in()` in `bin/stubs/screen-helpers.php`, which taken suites share and which stops at the first `</span>`; the new check reads the row itself rather than change the helper.

```diff
diff --git a/bin/test-sponsors-accounts.php b/bin/test-sponsors-accounts.php
index e4351526..1832ba1e 100644
--- a/bin/test-sponsors-accounts.php
+++ b/bin/test-sponsors-accounts.php
@@ -1667,7 +1667,7 @@ ck( 'Nova\'s row: its name as the index holds it over its key, its contact addre
 	array( '<strong>Nova Example Tools</strong><br /><code class="wpcpm-inst-record">recSPONNOVEM00004</code>', 'h***@nova.example', 'Ready' ) );
 ck( 'Opal\'s: its name trimmed; its contact address belongs to an account already, which a Create account attaches rather than duplicates, and the row says so',
 	array( cell( $opal, 'sponsor' ), cell( $opal, 'contact' ), cell( $opal, 'account' ) ),
-	array( '<strong>Opal Example Studio</strong><br /><code class="wpcpm-inst-record">recSPONOSCAR00005</code>', 'u***@example.test', 'Ready: the account that already uses this address will be attached' ) );
+	array( '<strong>Opal Example Studio</strong><br /><code class="wpcpm-inst-record">recSPONOSCAR00005</code>', 'u***@example.test', 'Ready: the account that already uses this address will be attached and can then open the Sponsor Dashboard' ) );
 ck( 'Ash\'s: no contact address, so the Account column says where to add one, and the row\'s actions are View page and Manage accounts, where an account at another address is attached by hand',
 	array( cell( $ash, 'contact' ), cell( $ash, 'account' ), array_keys( actions_in( $ash ) ), substr_count( $ash, 'toggle-row' ) ),
 	array( 'no email', 'No contact address on the sponsor&#039;s record. Add one on its Edit form.', array( 'view', 'accounts' ), 1 ) );
@@ -1676,7 +1676,11 @@ $create = actions_in( $nova );
 
 ck( 'a ready row\'s actions are Create account, View page, then Manage accounts, under its name',
 	array( array_keys( $create ), array_map( 'strip_tags', $create ), substr_count( $nova, 'toggle-row' ) ),
-	array( array( 'create', 'view', 'accounts' ), array( 'create' => 'Create account', 'view' => 'View page', 'accounts' => 'Manage accounts' ), 1 ) );
+	array( array( 'create', 'view', 'accounts' ), array( 'create' => 'Create account for Nova Example Tools', 'view' => 'View page', 'accounts' => 'Manage accounts' ), 1 ) );
+// Scan release 2 (SPA-14): every row's Create account reads the same, so a screen reader hears whose it is.
+ck( 'Create account names its sponsor for a screen reader, and only for one: the link reads Create account on the page',
+	array( 1 === preg_match( '#<span class=\'create\'><a href="[^"]+">Create account<span class="screen-reader-text"> for Nova Example Tools</span></a> \| </span>#', $nova ), isset( actions_in( $opal )['create'] ) ? strip_tags( actions_in( $opal )['create'] ) : '' ),
+	array( true, 'Create account for Opal Example Studio' ) );
 ck( 'Manage accounts opens the Accounts tab\'s view of the sponsor, with the view the list stood on, the address an account row\'s Manage accounts builds: on the ready row and on the one that is not',
 	array( link_of( isset( $create['accounts'] ) ? $create['accounts'] : '' ), link_of( isset( actions_in( $ash )['accounts'] ) ? actions_in( $ash )['accounts'] : '' ) ),
 	array(
@@ -1787,7 +1791,7 @@ $none_ready = html_of( draw( screen( array( 'wpcpm_view' => 'no-account' ) ) ) )
 restore_index( $kept_index );
 
 ck( 'an address that belongs to an administrator is not ready either, and says why; with nothing ready the view draws no checkbox, no Create account and nothing of what a Create account sends, and still says where else an account comes from',
-	array( cell( record_row( $none_ready, OPAL ), 'account' ), cell( record_row( $none_ready, OPAL ), 'contact' ), substr_count( $none_ready, 'name="records[]"' ), has( $none_ready, '>Create account</a>' ), has( $none_ready, $warning ), has( $none_ready, $routes ) ),
+	array( cell( record_row( $none_ready, OPAL ), 'account' ), cell( record_row( $none_ready, OPAL ), 'contact' ), substr_count( $none_ready, 'name="records[]"' ), has( $none_ready, '>Create account<span' ), has( $none_ready, $warning ), has( $none_ready, $routes ) ),
 	array( 'That address belongs to an administrator, who already reaches every sponsor.', 'p***@example.test', 0, false, false, true ) );
 
 foreach ( array( NOVA, OPAL, ASH ) as $record ) {
@@ -1918,7 +1922,7 @@ $tick( array( NOVA, TEAL ) );
 
 ck( 'a sponsor the view lists as ready and the members class refuses is named with the reason, beside the one created: Teal\'s address is a student\'s account',
 	array( $teal_before, count( $GLOBALS['inserted'] ), $provisioned_in(), WPCPM_Sponsor_Members::sponsor_of( 30 ), notice_now( array( 'wpcpm_view' => 'no-account' ) ) ),
-	array( 'Ready: the account that already uses this address will be attached', 1, array( NOVA ), '', '<div class="notice notice-error is-dismissible"><p>1 account was created and its invitation queued. Not created: Teal Example Apps: That account belongs to a student. A student cannot represent a sponsor while in the program.</p></div>' ) );
+	array( 'Ready: the account that already uses this address will be attached and can then open the Sponsor Dashboard', 1, array( NOVA ), '', '<div class="notice notice-error is-dismissible"><p>1 account was created and its invitation queued. Not created: Teal Example Apps: That account belongs to a student. A student cannot represent a sponsor while in the program.</p></div>' ) );
 
 the_site();
 manager( 63 );
```

```text
$ php bin/test-sponsors-accounts.php | grep -E '^FAIL|FAILED'
FAIL Opal's: its name trimmed; its contact address belongs to an account already, which a Create account attaches rather than duplicates, and the row says so
FAIL a ready row's actions are Create account, View page, then Manage accounts, under its name
FAIL Create account names its sponsor for a screen reader, and only for one: the link reads Create account on the page
FAIL a sponsor the view lists as ready and the members class refuses is named with the reason, beside the one created: Teal's address is a student's account
4 FAILED (177 checks)
```

```diff
diff --git a/includes/modules/class-wpcpm-sponsors-table.php b/includes/modules/class-wpcpm-sponsors-table.php
index 8cf59d36..9851662f 100644
--- a/includes/modules/class-wpcpm-sponsors-table.php
+++ b/includes/modules/class-wpcpm-sponsors-table.php
@@ -663,7 +663,8 @@ class WPCPM_Sponsors_Table extends WPCPM_Accounts_Table {
 		if ( ! empty( $row['ready'] ) ) {
 			return empty( $row['existing'] )
 				? esc_html__( 'Ready', 'wpcredits-program-manager' )
-				: esc_html__( 'Ready: the account that already uses this address will be attached', 'wpcredits-program-manager' );
+				// Scan release 2 (SPA-01): what the press does to that account, which approving an application never does.
+				: esc_html__( 'Ready: the account that already uses this address will be attached and can then open the Sponsor Dashboard', 'wpcredits-program-manager' );
 		}
 
 		$reason = isset( $row['reason'] ) ? (string) $row['reason'] : '';
@@ -738,7 +739,18 @@ class WPCPM_Sponsors_Table extends WPCPM_Accounts_Table {
 			$action . '_' . $record
 		);
 
-		return array( 'create' => sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Create account', 'wpcredits-program-manager' ) ) ) + $links;
+		// Every row's link reads the same, so a screen reader is told whose it is (Scan release 2, SPA-14).
+		$name = ( isset( $row['name'] ) && is_scalar( $row['name'] ) && '' !== (string) $row['name'] ) ? (string) $row['name'] : $record;
+
+		return array(
+			'create' => sprintf(
+				'<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
+				esc_url( $url ),
+				esc_html__( 'Create account', 'wpcredits-program-manager' ),
+				/* translators: %s: the sponsor's name. */
+				esc_html( sprintf( __( 'for %s', 'wpcredits-program-manager' ), $name ) )
+			),
+		) + $links;
 	}
 
 	/**
```

```text
$ php bin/test-sponsors-accounts.php | tail -1
ALL PASS (177 checks)
$ php bin/test-accounts-table.php | tail -1
ALL PASS (186 checks)
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (535 checks)
```

- [ ] **Step 7: The rest of SPA-19, and INS-15**

Open on the Administrator Dashboard names its item on the three Sponsors queue lists (posts, offers, events); its other callers pass nothing and print as today, the Institutions screen's among them (taken). Take it out of force and Record it as on file take the sponsor's name through a new last argument of `render_agreement_form()`; Reinstate, drawn once, takes none. The Institutions screen's members block names each member on Remove, Leave and Re-add; `bin/test-institution-people.php` holds that block by digest, and the four digests that move, and A9's second, are updated with the change (`T20_PRINT=1` prints them).

**Draft a report is not named (ruling 11):** `bin/test-administrators-dashboard.php` (taken) holds the wp-admin draft form by its digest. With the name added, it failed:

```text
FAIL off, and on the Sponsors screen's Reports tab (off in this release), the draft form is today's, byte for byte, the dashboard's and the screen's own
1 FAILED (571 checks)
```

so `1f623327` put the button back as it was.

```diff
diff --git a/bin/test-institution-people.php b/bin/test-institution-people.php
index 4065756a..46f81b6e 100644
--- a/bin/test-institution-people.php
+++ b/bin/test-institution-people.php
@@ -998,6 +998,14 @@ $block = (string) ob_get_clean();
 
 ck( 'former members are listed with a Re-add', array( has( $block, 'Grace Third' ), has( $block, 'name="action" value="wpcpm_readd_institution_member"' ) ), array( true, true ) );
 ck( 'and the read time is printed here too, in the site\'s formats', has( $block, 'were read on ' . gmdate( 'F j, Y g:i a', 1756000000 ) . ' (4 hours ago).' ), true );
+// Scan release 2 (INS-15): in wp-admin each Remove, Leave and Re-add names its member for a screen reader, as the
+// dashboard's controls do.
+preg_match_all( '#<button type="submit" class="button button-secondary wpcpm-people__remove" data-wpcpm-confirm="[^"]*">(?:Remove|Leave)(<span class="screen-reader-text"> [^<]+</span>)?</button>#', $block, $a_removes );
+ck( 'in wp-admin each Remove or Leave names its member for a screen reader, and Re-add the former member', array(
+	count( $a_removes[0] ) > 0,
+	count( array_filter( $a_removes[1] ) ) === count( $a_removes[0] ),
+	has( $block, '<button type="submit" class="button button-secondary">Re-add<span class="screen-reader-text"> Grace Third</span></button>' ),
+), array( true, true, true ) );
 
 // Each form, by the action it posts, with what its `wpcpm_from` says ('' for none): the flag
 // `finish()` rebuilds the way back from.
@@ -1317,20 +1325,23 @@ const T20_D    = 'recT20D0000000001';
 // The old branch's digests, taken from the classes at 6b0a7fdc (the base) with this suite: T20_PRINT=1 prints them.
 // Manage members on the Institutions screen, at the base: T20_PRINT=1 prints them too.
 const T20_MANAGER_BASE = array(
-	'five people, three invitations' => 'af6e8aa949c3ce13a0442e7ca5e6138a',
+	// Scan release 2, INS-15: each Remove, Leave and Re-add names its member for a screen reader; that span is the whole
+	// change of these four.
+	'five people, three invitations' => '500392c7c655e028223adf60407d5073',
 	'outcome: five people, three invitations' => 'd41d8cd98f00b204e9800998ecf8427e',
 	// 1.123.98, A9: the heading counts the members only, 0 here where the base counted the contact's row as 1; that digit is
 	// the whole change (held below: the drawing with the base's digit is the base's digest, 29361bc52f9fac89318ffc16c3653961).
 	'a named contact with no account' => 'c88b81580c16b34c0964bde6eb3fa198',
 	'outcome: a named contact with no account' => 'd41d8cd98f00b204e9800998ecf8427e',
-	'a removal said' => '21d9d27fb329231b32e62f671207ccc9',
+	'a removal said' => 'f820d5b650e8acacc24cabeb72f81ba2',
 	'outcome: a removal said' => 'cc119aae4a96197058e1898448700ff6',
-	'an address already in use' => '31d2961faa0798891fb0f35251a32aad',
+	'an address already in use' => '858209a3907ac539d6071a9178b56eae',
 	'outcome: an address already in use' => '3c167e566953f191b6faae4d22b6c1cc',
-	'an invitation resent' => 'db3ebd27b3c15d3f908e1cd829e03219',
+	'an invitation resent' => 'c46f5e0b16a8bcf771f9cc4917d0e8aa',
 	'outcome: an invitation resent' => '6231ab343e27a71ef3a32605fbe2b021',
 	// 1.123.98, A9: the hostile contact has no account either: the heading's count is one less than the base's (held below).
-	'hostile' => 'bd6eb44f6ce0492d5aafe35c110e5b1e',
+	// Scan release 2, INS-15: its Remove buttons name their members too.
+	'hostile' => '49b1662143f814cdd8c744a6887d2c80',
 	'outcome: hostile' => 'd41d8cd98f00b204e9800998ecf8427e',
 );
 // The shell's outcome and the parts' status tag as the Administrator Dashboard calls them, at the base.
@@ -1996,7 +2007,7 @@ ck( 'Manage members (render_manager(), render_outcome()) draws what the base dre
 $a9_base_count = static function ( $html ) {
 	return md5( t20_mask( (string) preg_replace_callback( '#<span class="wpcpm-people__count">(\d+)</span>#', static function ( $m ) { return '<span class="wpcpm-people__count">' . ( (int) $m[1] + 1 ) . '</span>'; }, $html, 1 ) ) );
 };
-ck( 'A9: and the two drawings with a contact who has no account differ from the base\'s by the heading\'s count alone, one less', array( $a9_base_count( $t20_manager_old['a named contact with no account'] ), $a9_base_count( $t20_manager_old['hostile'] ) ), array( '29361bc52f9fac89318ffc16c3653961', 'b5dddd7dfcffd4eff93a0189cbb4a499' ) );
+ck( 'A9: and the two drawings with a contact who has no account differ from the base\'s by the heading\'s count alone, one less', array( $a9_base_count( $t20_manager_old['a named contact with no account'] ), $a9_base_count( $t20_manager_old['hostile'] ) ), array( '29361bc52f9fac89318ffc16c3653961', 'b0a27c75c9d6a2c88e558739f56d21fb' ) ); // The second with its Remove buttons named (Scan release 2, INS-15).
 $t20_manager_moved = array();
 foreach ( $t20_manager_states as $t20_name => $t20_state ) {
 	foreach ( array( false, true ) as $t20_outcome ) {
diff --git a/bin/test-return.php b/bin/test-return.php
index 6162bebf..a6d3758e 100644
--- a/bin/test-return.php
+++ b/bin/test-return.php
@@ -59,12 +59,16 @@ function ck( $label, $actual, $expected ) {
 	if ( ! $ok ) { echo '       exp: ' . var_export( $expected, true ) . '  got: ' . var_export( $actual, true ) . "\n"; }
 }
 function printed( $where, $anchor = '' ) { ob_start(); WPCPM_Return::field( $where, $anchor ); return (string) ob_get_clean(); }
-function link_printed( $card, $item = '', $class = '' ) {
+function link_printed( $card, $item = '', $class = '', $context = null ) {
 	if ( ! method_exists( 'WPCPM_Return', 'render_dashboard_link' ) ) {
 		return '(no printer)';
 	}
 	ob_start();
-	WPCPM_Return::render_dashboard_link( $card, $item, $class );
+	if ( null === $context ) {
+		WPCPM_Return::render_dashboard_link( $card, $item, $class );
+	} else {
+		WPCPM_Return::render_dashboard_link( $card, $item, $class, $context );
+	}
 	return (string) ob_get_clean();
 }
 
@@ -158,6 +162,19 @@ ck( 'given a class, the paragraph carries it, and only a class name gets through
 		'<p class="xonclicky"><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-posts">Open on the Administrator Dashboard</a></p>',
 		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-posts">Open on the Administrator Dashboard</a></p>',
 	) );
+// Scan release 2 (SPA-19): a list repeats the link on every row, so its caller may name the row's item for a screen
+// reader; with no name the link prints as before.
+ck( 'given the item\'s name, the link carries it for a screen reader, escaped; given none, it prints as before',
+	array(
+		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', 'Ten <b>tips</b>' ),
+		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', '' ),
+		link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905', '', '  ' ),
+	),
+	array(
+		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard<span class="screen-reader-text"> Ten &lt;b&gt;tips&lt;/b&gt;</span></a></p>',
+		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p>',
+		'<p><a href="https://example.test/administrator-dashboard/#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p>',
+	) );
 $GLOBALS['admin_page'] = '';
 ck( 'and nothing at all while the page is missing, to a card or to an item',
 	array( link_printed( 'sponsor-posts' ), link_printed( 'sponsor-posts', 'wpcpm-sponsor-post-905' ), link_printed( 'agreements', 'wpcpm-review-12', 'wpcpm-review__open' ) ),
diff --git a/bin/test-sponsors-screen.php b/bin/test-sponsors-screen.php
index a6229f47..07ea4044 100644
--- a/bin/test-sponsors-screen.php
+++ b/bin/test-sponsors-screen.php
@@ -2490,6 +2490,8 @@ ck( 'the on-file form takes the signed-on day too, and every required field says
 	false !== strpos( $screen, 'The link to the signed copy in the program&#039;s Drive folder. <span class="wpcpm-field__required">Required</span></label>' ),
 	1 === preg_match( '/name="wpcpm_sponsor_agr_drive"[^>]*required/', $screen ),
 ), array( true, true, true ) );
+// Scan release 2 (SPA-19): one Record it as on file per sponsor, each naming its sponsor for a screen reader.
+ck( 'Record it as on file names its sponsor for a screen reader', false !== strpos( $screen, '<button type="submit" class="button">Record it as on file<span class="screen-reader-text"> TEST Sponsor</span></button></form>' ), true );
 ck( 'and the on-file form, the one form the tab draws for it, carries the once attribute', array( post_forms( $screen ), post_forms( $screen, true ) ), array( array( 'wpcpm_sponsor_agr_on_file' ), array() ) );
 // The address each agreement form carries beside its nonce, which its handler goes back to
 // (`WPCPM_Sponsor_Agreement::bounce()` follows the referer). The agreement class here is a stand-in
@@ -2520,6 +2522,8 @@ ck( 'an accepted agreement is offered Take it out of force, keyed to it, and no
 	false !== strpos( $screen, 'value="wpcpm_sponsor_agr_on_file"' ),
 	false !== strpos( $screen, '2026-09-06' ),
 ), array( true, true, true, false, true ) );
+// Scan release 2 (SPA-19): the tab holds one such button per sponsor, so each names its sponsor for a screen reader.
+ck( 'Take it out of force names its sponsor for a screen reader', 1 === preg_match( '#data-wpcpm-confirm="[^"]*">Take it out of force<span class="screen-reader-text"> TEST Sponsor</span></button></form>#', $screen ), true );
 ck( 'its note box carries the length the handler enforces', array( false !== strpos( $screen, 'minlength="20"' ), false !== strpos( $screen, 'maxlength="2000"' ) ), array( true, true ) );
 /** What Take it out of force's note box holds as a browser shows it: a CR LF is one LF, and the one line feed right after the opening tag is dropped. */
 $revoke_box = static function ( $html ) {
@@ -2945,9 +2949,9 @@ ck( 'the queue tab draws three cards in the Administrator Dashboard\'s order, ea
 	array( 'wpcpm-sponsor-agreements', 'Signed agreements', '1' ),
 ) );
 ck( 'the posts card says what it lists and where each post is decided', false !== strpos( $posts_card, '<p class="description">Posts that sponsors wrote and submitted for review, oldest first. A post is published or returned on the Administrator Dashboard.</p>' ), true );
-ck( 'a post\'s row: its title, its sponsor and its author, how long ago it was submitted, Preview, and the way to its own item on the Administrator Dashboard', false !== strpos( $posts_card, '<ol class="wpcpm-queue"><li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Ten tips</h3><p>From TEST Sponsor, by Member One. Submitted 4 hours ago.</p><p><a class="button" href="https://example.test/?p=905&preview=true">Preview</a></p><p><a href="' . $dashboard . '#wpcpm-sponsor-post-905">Open on the Administrator Dashboard</a></p></li>' ), true );
+ck( 'a post\'s row: its title, its sponsor and its author, how long ago it was submitted, Preview, and the way to its own item on the Administrator Dashboard', false !== strpos( $posts_card, '<ol class="wpcpm-queue"><li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Ten tips</h3><p>From TEST Sponsor, by Member One. Submitted 4 hours ago.</p><p><a class="button" href="https://example.test/?p=905&preview=true">Preview</a></p><p><a href="' . $dashboard . '#wpcpm-sponsor-post-905">Open on the Administrator Dashboard<span class="screen-reader-text"> Ten tips</span></a></p></li>' ), true );
 ck( 'a row with no preview prints no Preview, its title is escaped, and an author whose account is gone is said to be one', array(
-	false !== strpos( $posts_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Untitled thoughts &lt;b&gt;</h3><p>From TEST Sponsor, by somebody whose account is gone. Submitted 4 hours ago.</p><p><a href="' . $dashboard . '#wpcpm-sponsor-post-906">Open on the Administrator Dashboard</a></p></li>' ),
+	false !== strpos( $posts_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Untitled thoughts &lt;b&gt;</h3><p>From TEST Sponsor, by somebody whose account is gone. Submitted 4 hours ago.</p><p><a href="' . $dashboard . '#wpcpm-sponsor-post-906">Open on the Administrator Dashboard<span class="screen-reader-text"> Untitled thoughts &lt;b&gt;</span></a></p></li>' ),
 	substr_count( $posts_card, '>Preview</a>' ),
 ), array( true, 1 ) );
 ck( 'and a sponsor\'s name and an author\'s name are escaped as the title is', false !== strpos( $posts_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Notes from the field</h3><p>From &lt;b&gt;Co&lt;/b&gt;, by &lt;b&gt;Ann&lt;/b&gt;. Submitted 4 hours ago.</p>' ), true );
@@ -3121,9 +3125,9 @@ ck( 'the card carries exactly the id the Administrator Dashboard\'s Events card
 	preg_match( '#<div class="wpcpm-card" id="([^"]*)"><h2>Events <span class="wpcpm-count">#', $events_tab, $drawn_card ) ? $drawn_card[1] : '',
 ), array( array( 'queue', 'wpcpm-sponsor-events' ), 'wpcpm-sponsor-events', 'wpcpm-sponsor-events' ) );
 ck( 'the card says what it lists and where each event is decided', false !== strpos( $events_card, '<p class="description">Events that sponsors planned and that wait for the program&#039;s OK, oldest first. An event is approved or returned on the Administrator Dashboard.</p>' ), true );
-ck( 'an event\'s row: its title, its sponsor and who planned it, how long ago it was planned, when it takes place, and the way to its own item on the Administrator Dashboard', false !== strpos( $events_card, '<ol class="wpcpm-queue"><li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Office hours</h3><p>From TEST Sponsor, by Rep One. ' . $event_said . '</p><p><a href="' . $dashboard . '#wpcpm-sponsor-event-701">Open on the Administrator Dashboard</a></p></li>' ), true );
+ck( 'an event\'s row: its title, its sponsor and who planned it, how long ago it was planned, when it takes place, and the way to its own item on the Administrator Dashboard', false !== strpos( $events_card, '<ol class="wpcpm-queue"><li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Office hours</h3><p>From TEST Sponsor, by Rep One. ' . $event_said . '</p><p><a href="' . $dashboard . '#wpcpm-sponsor-event-701">Open on the Administrator Dashboard<span class="screen-reader-text"> Office hours</span></a></p></li>' ), true );
 ck( 'its title, its sponsor\'s name and its planner\'s are escaped, and a planner whose account is gone is said to be one', array(
-	false !== strpos( $events_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Q&amp;A &lt;b&gt;live&lt;/b&gt;</h3><p>From &lt;b&gt;Co&lt;/b&gt;, by somebody whose account is gone. ' . $event_said . '</p><p><a href="' . $dashboard . '#wpcpm-sponsor-event-702">Open on the Administrator Dashboard</a></p></li>' ),
+	false !== strpos( $events_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Q&amp;A &lt;b&gt;live&lt;/b&gt;</h3><p>From &lt;b&gt;Co&lt;/b&gt;, by somebody whose account is gone. ' . $event_said . '</p><p><a href="' . $dashboard . '#wpcpm-sponsor-event-702">Open on the Administrator Dashboard<span class="screen-reader-text"> Q&amp;A &lt;b&gt;live&lt;/b&gt;</span></a></p></li>' ),
 	false !== strpos( $events_card, '<li class="wpcpm-queue-item"><h3 class="wpcpm-queue-title">Launch talk</h3><p>From TEST Sponsor, by &lt;b&gt;Ann&lt;/b&gt;. ' . $event_said . '</p>' ),
 ), array( true, true ) );
 ck( 'the rows keep the read\'s order, the oldest first, each linking once to its own item there; nothing here is a form, and no line says the list is cut', array(
@@ -6876,6 +6880,11 @@ ck( 'it says what it lists and where each is decided, and each row says whether
 	false !== strpos( $offers_card, '#wpcpm-sponsor-offer-931' ) && false !== strpos( $offers_card, '#wpcpm-sponsor-offer-932' ),
 	strpos( $offers_card, '<b>' ),
 ), array( true, true, true, true, true, false ) );
+// Scan release 2 (SPA-19): every row's link reads the same, so each names its offer for a screen reader.
+ck( 'each row\'s Open on the Administrator Dashboard names its offer for a screen reader', array(
+	false !== strpos( $offers_card, '#wpcpm-sponsor-offer-931">Open on the Administrator Dashboard<span class="screen-reader-text"> A year &amp; &quot;more&quot;</span></a></p></li>' ),
+	false !== strpos( $offers_card, '#wpcpm-sponsor-offer-932">Open on the Administrator Dashboard<span class="screen-reader-text"> Hosting for students</span></a></p></li>' ),
+), array( true, true ) );
 WPCPM_Sponsors::forget_attention();
 ck( 'the menu bubble counts the offers and changes waiting for review', WPCPM_Sponsors::attention_count() - $bubble_without, 2 );
 $GLOBALS['offer_reviews'] = array();
```

```text
$ php bin/test-return.php | grep -E '^FAIL|FAILED'
FAIL given the item's name, the link carries it for a screen reader, escaped; given none, it prints as before
1 FAILED (27 checks)
$ php bin/test-sponsors-screen.php | grep -E '^FAIL|FAILED'
FAIL Record it as on file names its sponsor for a screen reader
FAIL Take it out of force names its sponsor for a screen reader
FAIL a post's row: its title, its sponsor and its author, how long ago it was submitted, Preview, and the way to its own item on the Administrator Dashboard
FAIL a row with no preview prints no Preview, its title is escaped, and an author whose account is gone is said to be one
FAIL an event's row: its title, its sponsor and who planned it, how long ago it was planned, when it takes place, and the way to its own item on the Administrator Dashboard
FAIL its title, its sponsor's name and its planner's are escaped, and a planner whose account is gone is said to be one
FAIL each row's Open on the Administrator Dashboard names its offer for a screen reader
$ php bin/test-institution-people.php | grep FAIL
FAIL in wp-admin each Remove or Leave names its member for a screen reader, and Re-add the former member
```

(The run also named the Draft a report check, since dropped, so it read `8 FAILED (532 checks)`.) After the change, before the digests were moved, `bin/test-institution-people.php` named the two digest checks, "Manage members (render_manager(), render_outcome()) draws what the base drew" and "A9: and the two drawings with a contact who has no account differ from the base's by the heading's count alone, one less", which the test diff above answers.

```diff
diff --git a/includes/class-wpcpm-return.php b/includes/class-wpcpm-return.php
index 25e3e15a..bf1c7aa8 100644
--- a/includes/class-wpcpm-return.php
+++ b/includes/class-wpcpm-return.php
@@ -113,11 +113,15 @@ final class WPCPM_Return {
 	 * missing: there is nowhere to link, and the caller says so in its own place, in the words
 	 * `WPCPM_Administrators_Dashboard::page_missing()` keeps for it.
 	 *
+	 * A list that prints the link on every row names the row's item (Scan release 2, SPA-19): the name follows the
+	 * link's words for a screen reader alone, so the rows do not all read the same.
+	 *
 	 * @param string $card      One of ANCHORS: the card that decides what the link is printed for.
 	 * @param string $item      The element id of one item on that card, or '' for the card itself.
 	 * @param string $css_class The paragraph's class, or '' for none.
+	 * @param string $context   The item's name, for a screen reader, or '' for none.
 	 */
-	public static function render_dashboard_link( $card, $item = '', $css_class = '' ) {
+	public static function render_dashboard_link( $card, $item = '', $css_class = '', $context = '' ) {
 		if ( ! in_array( (string) $card, self::ANCHORS, true ) || ! class_exists( 'WPCPM_Administrators_Dashboard' ) ) {
 			return;
 		}
@@ -129,12 +133,14 @@ final class WPCPM_Return {
 		}
 
 		$css_class = sanitize_html_class( (string) $css_class );
+		$context   = trim( (string) $context );
 
 		printf(
-			'<p%1$s><a href="%2$s">%3$s</a></p>',
+			'<p%1$s><a href="%2$s">%3$s%4$s</a></p>',
 			'' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '',
 			esc_url( WPCPM_Administrators_Dashboard::card_url( (string) $card, (string) $item ) ),
-			esc_html__( 'Open on the Administrator Dashboard', 'wpcredits-program-manager' )
+			esc_html__( 'Open on the Administrator Dashboard', 'wpcredits-program-manager' ),
+			'' !== $context ? '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>' : ''
 		);
 	}
 }
diff --git a/includes/modules/class-wpcpm-institution-people.php b/includes/modules/class-wpcpm-institution-people.php
index 866f8ced..0331c227 100644
--- a/includes/modules/class-wpcpm-institution-people.php
+++ b/includes/modules/class-wpcpm-institution-people.php
@@ -718,11 +718,14 @@ class WPCPM_Institution_People {
 
 		// In wp-admin only core's button classes dress a button, as they do Re-add and Add account
 		// there; on the dashboard the card's own class is the one its stylesheet dresses.
+		// Each row's button reads the same, so it names its member for a screen reader (Scan release 2, INS-15), as the
+		// dashboard's controls do.
 		printf(
-			'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s</button>',
+			'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s<span class="screen-reader-text"> %4$s</span></button>',
 			esc_attr( self::RETURN_ADMIN === $origin ? 'button button-secondary wpcpm-people__remove' : 'wpcpm-people__remove' ),
 			esc_attr( self::confirm_text( $member, $name, $is_self, $is_contact, $others ) ),
-			esc_html( self::remove_label( $is_self ) )
+			esc_html( self::remove_label( $is_self ) ),
+			esc_html( self::member_name( $member ) )
 		);
 
 		echo '</form>';
@@ -1082,8 +1085,9 @@ class WPCPM_Institution_People {
 			printf( '<input type="hidden" name="record" value="%s" />', esc_attr( $record_id ) );
 			self::render_return_field();
 			printf(
-				'<button type="submit" class="button button-secondary">%s</button>',
-				esc_html__( 'Re-add', 'wpcredits-program-manager' )
+				'<button type="submit" class="button button-secondary">%1$s<span class="screen-reader-text"> %2$s</span></button>',
+				esc_html__( 'Re-add', 'wpcredits-program-manager' ),
+				esc_html( self::member_name( $member ) )
 			);
 			echo '</form>';
 			echo '</li>';
diff --git a/includes/modules/class-wpcpm-sponsors.php b/includes/modules/class-wpcpm-sponsors.php
index d285e907..05d2a5b8 100644
--- a/includes/modules/class-wpcpm-sponsors.php
+++ b/includes/modules/class-wpcpm-sponsors.php
@@ -3497,7 +3497,7 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 				);
 			}
 
-			WPCPM_Return::render_dashboard_link( 'sponsor-posts', 'wpcpm-sponsor-post-' . (int) $row['id'] );
+			WPCPM_Return::render_dashboard_link( 'sponsor-posts', 'wpcpm-sponsor-post-' . (int) $row['id'], '', (string) $row['title'] );
 			echo '</li>';
 		}
 
@@ -3558,7 +3558,7 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 						: sprintf( __( 'Changes to a live offer of %1$s, sent by %2$s %3$s ago.', 'wpcredits-program-manager' ), (string) $row['company'], $who, $ago )
 				)
 			);
-			WPCPM_Return::render_dashboard_link( 'sponsor-offers-review', 'wpcpm-sponsor-offer-' . (int) $row['id'] );
+			WPCPM_Return::render_dashboard_link( 'sponsor-offers-review', 'wpcpm-sponsor-offer-' . (int) $row['id'], '', (string) $row['title'] );
 			echo '</li>';
 		}
 
@@ -3633,7 +3633,7 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 					)
 				)
 			);
-			WPCPM_Return::render_dashboard_link( 'sponsor-events', 'wpcpm-sponsor-event-' . (int) $row['id'] );
+			WPCPM_Return::render_dashboard_link( 'sponsor-events', 'wpcpm-sponsor-event-' . (int) $row['id'], '', (string) $row['title'] );
 			echo '</li>';
 		}
 
@@ -5093,7 +5093,8 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 				__( 'Why it is out of force, in your own words. This is emailed to everybody at the company exactly as you write it. Nothing about their dashboard changes.', 'wpcredits-program-manager' ),
 				'',
 				// A refused press comes back with the note as it was typed.
-				WPCPM_Sponsor_Agreement::kept_revoke_note( (int) $summary['agreement_id'] )
+				WPCPM_Sponsor_Agreement::kept_revoke_note( (int) $summary['agreement_id'] ),
+				$name
 			);
 
 			return;
@@ -5129,7 +5130,9 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 			__( 'Record it as on file', 'wpcredits-program-manager' ),
 			'',
 			'',
-			$record
+			$record,
+			null,
+			$name
 		);
 	}
 
@@ -5153,8 +5156,10 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 	 * @param string      $drive   A sponsor key when this form asks for a Drive link, else ''.
 	 * @param string|null $kept    What a refused press of this form typed into its note box, or
 	 *                             null.
+	 * @param string      $context The sponsor's name, which the button carries for a screen reader, or '' for none: the
+	 *                             tab draws one such button per sponsor (Scan release 2, SPA-19).
 	 */
-	private function render_agreement_form( $action, $nonce, $css, $busy, array $hidden, $label, $confirm, $note, $drive = '', $kept = null ) {
+	private function render_agreement_form( $action, $nonce, $css, $busy, array $hidden, $label, $confirm, $note, $drive = '', $kept = null, $context = '' ) {
 		printf(
 			'<form method="post" action="%1$s" class="%2$s" data-wpcpm-once data-wpcpm-busy="%3$s">',
 			esc_url( admin_url( 'admin-post.php' ) ),
@@ -5208,13 +5213,14 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 			// Take it out of force asks too since Scan release 2, and keeps its plain button: the primary one is the
 			// reinstatement's, the card's one act that brings something back.
 			printf(
-				'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s</button>',
+				'<button type="submit" class="%1$s" data-wpcpm-confirm="%2$s">%3$s%4$s</button>',
 				esc_attr( WPCPM_Sponsor_Agreement::ACTION_REVOKE === $action ? 'button' : 'button button-primary' ),
 				esc_attr( $confirm ),
-				esc_html( $label )
+				esc_html( $label ),
+				'' !== $context ? '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>' : ''
 			);
 		} else {
-			printf( '<button type="submit" class="button">%s</button>', esc_html( $label ) );
+			printf( '<button type="submit" class="button">%1$s%2$s</button>', esc_html( $label ), '' !== $context ? '<span class="screen-reader-text"> ' . esc_html( $context ) . '</span>' : '' );
 		}
 
 		echo '</form>';
```

```text
$ php bin/test-return.php | tail -1
ALL PASS (27 checks)
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (535 checks)
$ php bin/test-institution-people.php | tail -1
ALL PASS
$ php bin/test-institutions-accounts.php | tail -1
ALL PASS (186 checks)
$ php bin/test-sponsor-report.php | tail -1
ALL PASS (231 checks)
$ php bin/test-administrators-dashboard.php | tail -1
ALL PASS (571 checks)
```

- [ ] **Step 8: SPA-11 and SPA-31 parts two and three**

The Attach account box's label is seen (wp-admin: an accessibility failure, not polish), with a space before the box; the seed buttons sit under `Sponsors with no offer yet`, drawn once and only with a button; a shared offer's four count cells are empty.

```diff
diff --git a/bin/test-sponsors-screen.php b/bin/test-sponsors-screen.php
index 07ea4044..0a4a2999 100644
--- a/bin/test-sponsors-screen.php
+++ b/bin/test-sponsors-screen.php
@@ -1824,6 +1824,21 @@ $screen = render_tab( 'offers' );
 ck( 'the Offers and codes tab has the Offers card with the seeded offer and its counts', array( false !== strpos( $screen, 'id="wpcpm-sponsor-offers"' ), false !== strpos( $screen, 'Not switched on yet' ), false !== strpos( $screen, '<td>0</td>' ) ), array( true, true, true ) );
 ck( 'a sponsor with an account and no offer gets a Seed button with its own nonce', false !== strpos( $screen, 'nonce-' . WPCPM_Sponsors::ACTION_SEED . '_' . $B ), true );
 ck( 'and one with an offer does not', strpos( $screen, 'nonce-' . WPCPM_Sponsors::ACTION_SEED . '_' . $A ), false );
+// Scan release 2 (SPA-31): the Seed buttons sit under a heading of their own, above the offers' table.
+ck( 'the Seed buttons sit under the heading Sponsors with no offer yet, drawn once, after the card\'s description and before the first of them', array(
+	substr_count( $screen, '<h3>Sponsors with no offer yet</h3>' ),
+	false !== strpos( $screen, '</p><h3>Sponsors with no offer yet</h3><form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Seeding">' ),
+), array( 1, true ) );
+// Scan release 2 (SPA-31): a shared offer has no codes, so its counts are empty cells, not zeros.
+$a_offers = WPCPM_Sponsor_Offers::offers_of( $A );
+$a_offer  = reset( $a_offers );
+update_post_meta( (int) $a_offer['id'], WPCPM_Sponsor_Offers::META_KIND, WPCPM_Sponsor_Offers::KIND_SHARED );
+$shared_tab = render_tab( 'offers' );
+update_post_meta( (int) $a_offer['id'], WPCPM_Sponsor_Offers::META_KIND, WPCPM_Sponsor_Offers::KIND_CODES );
+ck( 'a shared offer\'s Available, Claimed, Void and Warns at are empty cells; a code offer\'s are its counts', array(
+	1 === preg_match( '#<td>Shared</td><td>[^<]+</td><td></td><td></td><td></td><td></td>#', $shared_tab ),
+	1 === preg_match( '#<td>Codes</td><td>[^<]+</td><td>\d+</td><td>\d+</td><td>\d+</td><td>\d+</td>#', $screen ),
+), array( true, true ) );
 // Seed is the tab's one form here (nobody has claimed yet), so the attribute is read on a tab that draws it.
 $seed_form = form_fields_of( $screen, WPCPM_Sponsors::ACTION_SEED );
 ck( 'Seed carries the once attribute, saying it is seeding, and names the tab its press comes back to', array(
@@ -2003,7 +2018,8 @@ ck( 'each is an inline form posting to admin-post.php, with the once attribute a
 	1 === preg_match( '#<form method="post" action="https://example\.test/wp-admin/admin-post\.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Removing" data-wpcpm-confirm="Remove [^"(]+ \([^"@]+@[^")]+\) from [^"?]+\? The account stays on this site and no longer acts for the sponsor\.">#', $view_b ) && 1 === preg_match( '#<button type="submit" class="button-link-delete">Remove<span class="screen-reader-text"> [^<]+</span></button>#', $view_b ),
 	1 === preg_match( '#<button type="submit" class="button-link-delete">Remove<span class="screen-reader-text"> [^<]+</span></button></form></li></ul>#', $view_b ),
 	false !== strpos( $view_b, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Attaching">' ),
-	false !== strpos( $view_b, '<label class="screen-reader-text" for="wpcpm-attach-' . $B . '">Email address</label><input type="email" id="wpcpm-attach-' . $B . '" name="wpcpm_email" placeholder="name@company.example" required /> <button type="submit" class="button">Attach account</button></form>' ),
+	// Scan release 2 (SPA-11): the box's label is seen, not its placeholder alone.
+	false !== strpos( $view_b, '<label for="wpcpm-attach-' . $B . '">Email address</label> <input type="email" id="wpcpm-attach-' . $B . '" name="wpcpm_email" placeholder="name@company.example" required /> <button type="submit" class="button">Attach account</button></form>' ),
 	false !== strpos( $view_b, '<form method="post" action="https://example.test/wp-admin/admin-post.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Switching">' ),
 ), array( array( 'wpcpm_sponsor_members', 'wpcpm_sponsor_members', 'wpcpm_sponsor_flags' ), array(), true, true, true, true, true ) );
 ck( 'it reads the index and that sponsor\'s accounts alone: no list is built for it, the live accounts of every sponsor are not read, and nothing of the queue or the agreements', array( $view_b_read, $view_b_queries ), array(
@@ -2114,6 +2130,7 @@ $GLOBALS['users'][77] = $claimant;
 WPCPM_Sponsor_Codes::take( $offer_id, 77 );
 update_user_meta( 77, WPCPM_Sponsor_Claims::META_CLAIMS, array( $offer_id => array( 'i' => 0, 'at' => time() ) ) );
 $screen = render_tab( 'offers' );
+ck( 'with every sponsor holding an offer, no Seed heading is drawn', substr_count( $screen, 'Sponsors with no offer yet' ), 0 );
 ck( 'a claimant is listed to the manager with name, address, the last four characters and a Void button', array( false !== strpos( $screen, 'Student Seven' ), false !== strpos( $screen, 'administrator@example.test' ), false !== strpos( $screen, '>S-1<' ) || false !== strpos( $screen, 'S-1' ), false !== strpos( $screen, 'nonce-' . WPCPM_Sponsors::ACTION_CLAIM_VOID . '_' . $offer_id . '_77' ) ), array( true, true, true, true ) );
 $void_form = form_fields_of( $screen, WPCPM_Sponsors::ACTION_CLAIM_VOID );
 ck( 'Void carries the once attribute too, saying it is voiding, keeps its confirm, and names the tab its press comes back to', array(
```

```text
$ php bin/test-sponsors-screen.php | grep -E '^FAIL|FAILED'
FAIL the Seed buttons sit under the heading Sponsors with no offer yet, drawn once, after the card's description and before the first of them
FAIL a shared offer's Available, Claimed, Void and Warns at are empty cells; a code offer's are its counts
FAIL each is an inline form posting to admin-post.php, with the once attribute and its busy word: Remove with its confirm, Attach account with the address it asks for, and the switch
3 FAILED (535 checks)
```

```diff
diff --git a/includes/modules/class-wpcpm-sponsors.php b/includes/modules/class-wpcpm-sponsors.php
index 05d2a5b8..89636167 100644
--- a/includes/modules/class-wpcpm-sponsors.php
+++ b/includes/modules/class-wpcpm-sponsors.php
@@ -2657,11 +2657,18 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 		printf( '<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>', esc_html__( 'Offers and codes', 'wpcredits-program-manager' ), esc_html( number_format_i18n( count( $offers ) ) ) );
 		echo '<p class="description">' . esc_html__( 'Every sponsor offer, its state and its codes, and who claimed one, for support. Sponsors see counts only. Voiding a claim lets the person claim again; the code stays void for the count.', 'wpcredits-program-manager' ) . '</p>';
 
+		$seeds = 0;
+
 		foreach ( $rows as $record => $row ) {
 			if ( empty( $accounts[ $record ] ) || ! empty( WPCPM_Sponsor_Offers::offers_of( $record ) ) ) {
 				continue;
 			}
 
+			// The Seed buttons sit under a heading of their own (Scan release 2, SPA-31), drawn once, above the first.
+			if ( 0 === $seeds++ ) {
+				echo '<h3>' . esc_html__( 'Sponsors with no offer yet', 'wpcredits-program-manager' ) . '</h3>';
+			}
+
 			printf( '<form method="post" action="%1$s" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr__( 'Seeding', 'wpcredits-program-manager' ) );
 			wp_nonce_field( self::ACTION_SEED . '_' . $record );
 			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_SEED ) );
@@ -2694,10 +2701,12 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 			echo '<td>' . esc_html( $offer['title'] ) . ( $offer['primary'] ? ' <span class="description">' . esc_html__( '(primary)', 'wpcredits-program-manager' ) . '</span>' : '' ) . '</td>';
 			echo '<td>' . esc_html( WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] ? __( 'Codes', 'wpcredits-program-manager' ) : __( 'Shared', 'wpcredits-program-manager' ) ) . '</td>';
 			echo '<td>' . esc_html( WPCPM_Sponsor_Offers::state_label( $offer['state'] ) ) . '</td>';
-			echo '<td>' . esc_html( number_format_i18n( $counts['available'] ) ) . '</td>';
-			echo '<td>' . esc_html( number_format_i18n( $counts['claimed'] ) ) . '</td>';
-			echo '<td>' . esc_html( number_format_i18n( $counts['void'] ) ) . '</td>';
-			echo '<td>' . esc_html( number_format_i18n( (int) $offer['low'] ) ) . '</td>';
+			// A shared offer has no codes: its counts are empty cells, not zeros (Scan release 2, SPA-31).
+			$coded = WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'];
+			echo '<td>' . esc_html( $coded ? number_format_i18n( $counts['available'] ) : '' ) . '</td>';
+			echo '<td>' . esc_html( $coded ? number_format_i18n( $counts['claimed'] ) : '' ) . '</td>';
+			echo '<td>' . esc_html( $coded ? number_format_i18n( $counts['void'] ) : '' ) . '</td>';
+			echo '<td>' . esc_html( $coded ? number_format_i18n( (int) $offer['low'] ) : '' ) . '</td>';
 			echo '<td>' . esc_html( '' !== $offer['expires'] ? $offer['expires'] : '' ) . '</td>';
 			echo '<td>';
 
@@ -3227,7 +3236,8 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::ARG_SPONSOR ), esc_attr( $record ) );
 		echo '<input type="hidden" name="wpcpm_op" value="attach" />';
 		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TAB_FIELD ), esc_attr( self::TAB_ACCOUNTS ) );
-		printf( '<label class="screen-reader-text" for="wpcpm-attach-%1$s">%2$s</label>', esc_attr( $record ), esc_html__( 'Email address', 'wpcredits-program-manager' ) );
+		// Seen, not read by a screen reader alone (Scan release 2, SPA-11): the placeholder is an example that goes once typing starts.
+		printf( '<label for="wpcpm-attach-%1$s">%2$s</label> ', esc_attr( $record ), esc_html__( 'Email address', 'wpcredits-program-manager' ) );
 		// A refused address comes back as it was typed, once.
 		$refused = WPCPM_Flash::kept( self::attach_form( $record ) );
 		$typed   = isset( $refused['values']['email'] ) && is_string( $refused['values']['email'] ) ? $refused['values']['email'] : '';
```

```text
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (535 checks)
```

- [ ] **Step 8b: No account to email, and the two names as one string each (fix round of 3 December, F5 and F6).** With no account at the company, Take it out of force's question says so rather than "the company's 0 accounts", as the semester report's Approve does. **Void** and **Create account** each print one translatable string with its screen-reader span inside, under a translators' comment, through `wp_kses()` with `span` and its `class` allowed, so a translator can put the name where the language wants it; the markup drawn is the same, so the checks of steps 3 and 6 stand, and each suite gains a check that reads the string in the source. `bin/test-sponsors-accounts.php` gains a `wp_kses()` stand-in of its own, guarded, beside the shared stand-ins it loads (`bin/stubs/` is not changed). Scratch commits `e23ab5ba`, `96932719`.

```diff
diff --git a/bin/test-sponsor-agreement.php b/bin/test-sponsor-agreement.php
index 7ef6e448..dcd32e2c 100644
--- a/bin/test-sponsor-agreement.php
+++ b/bin/test-sponsor-agreement.php
@@ -982,6 +982,9 @@ ck( 'with scripts off Take it out of force asks first, naming the company and ho
 	(string) get_post_meta( $replacement, WPCPM_Sponsor_Agreement::META_STATE, true ),
 	count( $GLOBALS['mail'] ),
 ), array( true, true, 'accepted', 0 ) );
+// Fix round, F5: a company with no account has nobody the note can be emailed to, and the question says so.
+update_post_meta( 990001, WPCPM_Sponsor_Agreement::META_SPONSOR, 'recSPONNOBODY0001' );
+ck( 'with no account at the company, Take it out of force\'s question says nobody is emailed, and to tell the company yourself', WPCPM_Sponsor_Agreement::revoke_question( 990001 ), 'Take the agreement of recSPONNOBODY0001 out of force? The company has no account to email, so tell it yourself.' );
 $GLOBALS['nonce'] = array();
 ran( 'handle_revoke' );
 ck( 'the accepted document is revoked', array( end( $GLOBALS['flash'] )[1], (string) get_post_meta( $replacement, WPCPM_Sponsor_Agreement::META_STATE, true ) ), array( 'agreement-revoked', 'revoked' ) );
diff --git a/bin/test-sponsors-accounts.php b/bin/test-sponsors-accounts.php
index 1832ba1e..ece8bfd6 100644
--- a/bin/test-sponsors-accounts.php
+++ b/bin/test-sponsors-accounts.php
@@ -77,6 +77,12 @@ define( 'WPCPM_PLUGIN_URL', 'https://example.test/' );
 define( 'WPCPM_VERSION', 'test' );
 
 require_once __DIR__ . '/stubs/accounts-screen.php';
+// Create account's words are one string with their screen-reader span, passed through wp_kses() (Scan release 2).
+if ( ! function_exists( 'wp_kses' ) ) {
+	function wp_kses( $s, $a = array() ) {
+		return (string) $s;
+	}
+}
 require_once __DIR__ . '/stubs/caps.php';
 require_once __DIR__ . '/stubs/screen-helpers.php';
 
@@ -1681,6 +1687,8 @@ ck( 'a ready row\'s actions are Create account, View page, then Manage accounts,
 ck( 'Create account names its sponsor for a screen reader, and only for one: the link reads Create account on the page',
 	array( 1 === preg_match( '#<span class=\'create\'><a href="[^"]+">Create account<span class="screen-reader-text"> for Nova Example Tools</span></a> \| </span>#', $nova ), isset( actions_in( $opal )['create'] ) ? strip_tags( actions_in( $opal )['create'] ) : '' ),
 	array( true, 'Create account for Opal Example Studio' ) );
+// Fix round, F6: one string, so a translator can put the sponsor's name where the language wants it.
+ck( 'Create account and its sponsor are one translatable string under a translators comment, the screen-reader span inside it', 1 === preg_match( '#/\* translators: %s: the sponsor\'s name\. \*/\s*__\( \'Create account<span class="screen-reader-text"> for %s</span>\', \'wpcredits-program-manager\' \)#', (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsors-table.php' ) ), true );
 ck( 'Manage accounts opens the Accounts tab\'s view of the sponsor, with the view the list stood on, the address an account row\'s Manage accounts builds: on the ready row and on the one that is not',
 	array( link_of( isset( $create['accounts'] ) ? $create['accounts'] : '' ), link_of( isset( actions_in( $ash )['accounts'] ) ? actions_in( $ash )['accounts'] : '' ) ),
 	array(
diff --git a/bin/test-sponsors-screen.php b/bin/test-sponsors-screen.php
index 7355bf83..cbd1ea3a 100644
--- a/bin/test-sponsors-screen.php
+++ b/bin/test-sponsors-screen.php
@@ -2139,6 +2139,9 @@ ck( 'Void carries the once attribute too, saying it is voiding, keeps its confir
 	1 === preg_match( '#<form method="post" action="https://example\.test/wp-admin/admin-post\.php" class="wpcpm-inline-form" data-wpcpm-once data-wpcpm-busy="Voiding" data-wpcpm-confirm="Void the claim of Student Seven on [^"?]+\? They may then claim again\.">#', $screen ) && false !== strpos( $screen, '>Void<span class="screen-reader-text"> the claim of Student Seven</span></button>' ),
 	isset( $void_form[0][ WPCPM_Sponsors::TAB_FIELD ] ) ? $void_form[0][ WPCPM_Sponsors::TAB_FIELD ] : '',
 ), array( array(), true, 'offers' ) );
+// Fix round, F6: the button's words and the person's name are one string, so a translator can put the name where the
+// language wants it.
+ck( 'Void and the claim it acts on are one translatable string under a translators comment, the screen-reader span inside it', 1 === preg_match( '#/\* translators: %s: the person whose claim it is\. \*/\s*__\( \'Void<span class="screen-reader-text"> the claim of %s</span>\', \'wpcredits-program-manager\' \)#', (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-sponsors.php' ) ), true );
 $GLOBALS['uid'] = 1;
 // post()'s redirect outcome is array( 'redirect', <url>, <flashed status> ) (see post() below),
 // so $r[2] is what carries the flashed status.
```

```text
$ php bin/test-sponsor-agreement.php | grep -E '^FAIL|FAILED'
FAIL with no account at the company, Take it out of force's question says nobody is emailed, and to tell the company yourself
1 FAILED (234 checks)
$ php bin/test-sponsors-screen.php | grep -E '^FAIL|FAILED'
FAIL Void and the claim it acts on are one translatable string under a translators comment, the screen-reader span inside it
1 FAILED (536 checks)
$ php bin/test-sponsors-accounts.php | grep -E '^FAIL|FAILED'
FAIL Create account and its sponsor are one translatable string under a translators comment, the screen-reader span inside it
1 FAILED (178 checks)
```

```diff
diff --git a/includes/modules/class-wpcpm-sponsor-agreement.php b/includes/modules/class-wpcpm-sponsor-agreement.php
index d8b9fca9..9ebef92a 100644
--- a/includes/modules/class-wpcpm-sponsor-agreement.php
+++ b/includes/modules/class-wpcpm-sponsor-agreement.php
@@ -1353,6 +1353,15 @@ final class WPCPM_Sponsor_Agreement {
 		$sponsor = is_array( $row ) && '' !== trim( (string) $row['name'] ) ? (string) $row['name'] : $record;
 		$members = '' !== $record ? count( WPCPM_Sponsor_Members::members_of( $record ) ) : 0;
 
+		// Nobody to email: the question says so, as the semester report's Approve does (Scan release 2, fix round).
+		if ( $members < 1 ) {
+			return sprintf(
+				/* translators: %s: the sponsor's name. */
+				__( 'Take the agreement of %s out of force? The company has no account to email, so tell it yourself.', 'wpcredits-program-manager' ),
+				$sponsor
+			);
+		}
+
 		return sprintf(
 			/* translators: 1: the sponsor's name, 2: a number of accounts. */
 			_n( 'Take the agreement of %1$s out of force? Your note is emailed exactly as you wrote it to the company\'s %2$s account.', 'Take the agreement of %1$s out of force? Your note is emailed exactly as you wrote it to the company\'s %2$s accounts.', $members, 'wpcredits-program-manager' ),
diff --git a/includes/modules/class-wpcpm-sponsors-table.php b/includes/modules/class-wpcpm-sponsors-table.php
index 9851662f..a392d613 100644
--- a/includes/modules/class-wpcpm-sponsors-table.php
+++ b/includes/modules/class-wpcpm-sponsors-table.php
@@ -744,11 +744,17 @@ class WPCPM_Sponsors_Table extends WPCPM_Accounts_Table {
 
 		return array(
 			'create' => sprintf(
-				'<a href="%1$s">%2$s<span class="screen-reader-text"> %3$s</span></a>',
+				'<a href="%1$s">%2$s</a>',
 				esc_url( $url ),
-				esc_html__( 'Create account', 'wpcredits-program-manager' ),
-				/* translators: %s: the sponsor's name. */
-				esc_html( sprintf( __( 'for %s', 'wpcredits-program-manager' ), $name ) )
+				// One string with its screen-reader span, so a translator places the name.
+				wp_kses(
+					sprintf(
+						/* translators: %s: the sponsor's name. */
+						__( 'Create account<span class="screen-reader-text"> for %s</span>', 'wpcredits-program-manager' ),
+						esc_html( $name )
+					),
+					array( 'span' => array( 'class' => array() ) )
+				)
 			),
 		) + $links;
 	}
diff --git a/includes/modules/class-wpcpm-sponsors.php b/includes/modules/class-wpcpm-sponsors.php
index 89636167..3c8e5932 100644
--- a/includes/modules/class-wpcpm-sponsors.php
+++ b/includes/modules/class-wpcpm-sponsors.php
@@ -2734,11 +2734,17 @@ class WPCPM_Sponsors extends WPCPM_Sync_Module {
 					printf( '<input type="hidden" name="wpcpm_offer" value="%d" />', (int) $offer['id'] );
 					printf( '<input type="hidden" name="wpcpm_user" value="%d" />', (int) $who['user_id'] );
 					printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::TAB_FIELD ), esc_attr( 'offers' ) );
+					// One string with its screen-reader span, so a translator places the name (Scan release 2, SPA-19).
 					printf(
-						'<button type="submit" class="button button-small">%1$s<span class="screen-reader-text"> %2$s</span></button>',
-						esc_html__( 'Void', 'wpcredits-program-manager' ),
-						/* translators: %s: the person whose claim it is. */
-						esc_html( sprintf( __( 'the claim of %s', 'wpcredits-program-manager' ), '' !== $who['name'] ? $who['name'] : (string) $who['user_id'] ) )
+						'<button type="submit" class="button button-small">%s</button>',
+						wp_kses(
+							sprintf(
+								/* translators: %s: the person whose claim it is. */
+								__( 'Void<span class="screen-reader-text"> the claim of %s</span>', 'wpcredits-program-manager' ),
+								esc_html( '' !== $who['name'] ? $who['name'] : (string) $who['user_id'] )
+							),
+							array( 'span' => array( 'class' => array() ) )
+						)
 					);
 					echo '</form>';
 					echo '</li>';
```

```text
$ php bin/test-sponsor-agreement.php | tail -1
ALL PASS (234 checks)
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (536 checks)
$ php bin/test-sponsors-accounts.php | tail -1
ALL PASS (178 checks)
$ php bin/test-accounts-table.php | tail -1
ALL PASS (186 checks)
```

- [ ] **Step 9: The checks every task ends with, and commit.** Proved: battery green at the end of the scratch branch (below).

```bash
git add includes/modules/class-wpcpm-sponsor-agreement.php includes/modules/class-wpcpm-sponsors.php includes/modules/class-wpcpm-sponsors-table.php includes/class-wpcpm-return.php includes/modules/class-wpcpm-institution-people.php bin/test-sponsor-event-queue.php bin/test-sponsor-agreement.php bin/test-sponsors-screen.php bin/test-sponsors-accounts.php bin/test-return.php bin/test-institution-people.php
git commit -m "Scan release 2: on the Sponsors screen Take it out of force asks first, the No account view says what Create account does, and every repeated button names whom it acts on" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 7: The Sponsor Dashboard, the sponsor application form and Need help?: names and groups

Findings: SDB-09, SDB-30, SDB-29, FORM-03 (severity 1), FORM-14, BRW-04 in part. Scope **S**. Can be struck without touching Tasks 6 and 8. `class-wpcpm-sponsors-dashboard.php` is taken: nothing there. Scratch commits: `9336e30e` (step 1), `2a2fef0a` (step 2), `fa0d8c08` (step 3), `0752dc39` (step 4).

- [ ] **Step 1: The Need help? question box has a label (BRW-04, part). Proved; a commit of its own.** Since 1.123.110 the box asks only with the Need help? nonce (`wpcpm_ask_nonce`) and always afresh, and `bin/test-handbook.php` drives it through `$try_box()`; the check sits there.

```diff
diff --git a/bin/test-handbook.php b/bin/test-handbook.php
index b16ade16..51e73fdb 100644
--- a/bin/test-handbook.php
+++ b/bin/test-handbook.php
@@ -4955,6 +4955,11 @@ $GLOBALS['uid'] = 4;
 $_GET           = array( 'page' => 'wpcpm-handbook', 'wpcpm_ask' => $weekly_q );
 script( $weekly_words, $friday );
 $try_linked = $try_box();
+// Scan release 2 (BRW-04): the question box has a label bound to it, not its placeholder alone.
+ck( 'the Try a question box is named by a label bound to it, and its placeholder stays an example', array(
+	1 === preg_match( '#<label for="wpcpm-try-ask">Your question</label> <input type="search" id="wpcpm-try-ask" name="wpcpm_ask" value="[^"]*" class="regular-text" placeholder="How does a student get their certificate\?" />#', $try_linked ),
+	substr_count( $try_linked, 'id="wpcpm-try-ask"' ),
+), array( true, 1 ) );
 ck( 'the Try a question box is held the same way: a link without the nonce fills the box and asks nothing',
     array( $GLOBALS['model_calls'], false !== strpos( $try_linked, esc_html( $press_ask ) ), false !== strpos( $try_linked, $nonce_field ), false !== strpos( $try_linked, 'Every Friday.' ) ),
     array( array(), true, true, false ) );
diff --git a/includes/tools/class-wpcpm-handbook.php b/includes/tools/class-wpcpm-handbook.php
index ff76f1f5..0103124a 100644
--- a/includes/tools/class-wpcpm-handbook.php
+++ b/includes/tools/class-wpcpm-handbook.php
@@ -772,11 +772,13 @@ class WPCPM_Handbook extends WPCPM_Tool {
 		printf( '<form method="get" action="%s">', esc_url( admin_url( 'admin.php' ) ) );
 		printf( '<input type="hidden" name="page" value="%s" />', esc_attr( $this->page_slug() ) );
 		echo WPCPM_Handbook_Assistant::nonce_field(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
+		// Named by a label bound to it (Scan release 2, BRW-04): the placeholder is an example, gone once typing starts.
 		printf(
-			'<p><input type="search" name="%1$s" value="%2$s" class="regular-text" placeholder="%3$s" /> ',
+			'<p><label for="wpcpm-try-ask">%4$s</label> <input type="search" id="wpcpm-try-ask" name="%1$s" value="%2$s" class="regular-text" placeholder="%3$s" /> ',
 			esc_attr( self::ARG_ASK ),
 			esc_attr( WPCPM_Handbook_Assistant::question() ),
-			esc_attr__( 'How does a student get their certificate?', 'wpcredits-program-manager' )
+			esc_attr__( 'How does a student get their certificate?', 'wpcredits-program-manager' ),
+			esc_html__( 'Your question', 'wpcredits-program-manager' )
 		);
 		submit_button( __( 'Ask', 'wpcredits-program-manager' ), 'secondary', 'submit', false );
 		echo '</p></form>';
```

```text
$ php bin/test-handbook.php | grep FAIL
FAIL the Try a question box is named by a label bound to it, and its placeholder stays an example
$ php bin/test-handbook.php | tail -1
ALL PASS
```

```bash
git add includes/tools/class-wpcpm-handbook.php bin/test-handbook.php
git commit -m "Scan release 2: the Need help? question box has a label" -m "<the Co-Authored-By trailer your session names for your model>"
```

- [ ] **Step 2: The sponsor form's two groups (FORM-03, FORM-14).** The level question's label gets `id="<field id>-label"`; the six radios sit in `<div role="radiogroup" id="<field id>" aria-labelledby="<field id>-label">` with the field's `aria-invalid` and `aria-describedby` (its hint and problem), closed before **What each level includes** and the hint. The group carries the question's own id, so the problem summary's link to the question lands on it (ruling 13). The logo's two file paragraphs sit in `<div role="group" aria-labelledby="<logo question id>">`. No class is renamed, and no stylesheet or theme selector reads the radios' parent. Twelve older checks moved with it: one read the label without its `id`, and `level_question()` cut the question at its first `</div>`, which is now the group's.

```diff
diff --git a/bin/test-sponsor-application.php b/bin/test-sponsor-application.php
index 3b65566f..4bca6c1f 100644
--- a/bin/test-sponsor-application.php
+++ b/bin/test-sponsor-application.php
@@ -883,10 +883,22 @@ ck( 'the first tier choice reads Friend and posts the key \'mentor\', and the fo
 ck( 'none of them ticked or required, the label without a mark, and the form\'s own required count unchanged', array(
 	count( $radios[2] ),
 	array_values( array_filter( array_map( 'trim', $radios[2] ) ) ),
-	false !== strpos( $support, '<span class="wpcpm-field__label">Which level are you considering?</span>' ),
+	false !== strpos( $support, '<span class="wpcpm-field__label" id="wpcpm-sponsor-application-' . $tier_key . '-label">Which level are you considering?</span>' ),
 	substr_count( $tier_on, ' required="required"' ),
 	substr_count( $tier_on, 'wpcpm-field__required' ),
 ), array( 6, array(), true, 5, 5 ) );
+// Scan release 2 (FORM-03): the six radios are one group a screen reader names by the question, with its hint, and the
+// summary's link to the question lands on the group.
+ck( 'the level question names a radio group that holds the six radios, its hint tied to the group', array(
+	1 === preg_match( '#<span class="wpcpm-field__label" id="wpcpm-sponsor-application-' . $tier_key . '-label">Which level are you considering\?</span><div role="radiogroup" id="wpcpm-sponsor-application-' . $tier_key . '" aria-labelledby="wpcpm-sponsor-application-' . $tier_key . '-label" aria-describedby="wpcpm-sponsor-application-' . $tier_key . '-help">((?:<label class="wpcpm-field__check">.*?</label>){6})</div>#', $support, $group ),
+	isset( $group[1] ) ? substr_count( $group[1], 'type="radio"' ) : 0,
+), array( true, 6 ) );
+// Scan release 2 (FORM-14): the two file inputs are one group the logo question names.
+$logo_id = 'wpcpm-sponsor-application-' . WPCPM_Sponsor_Application::form_key( 'Logo' );
+ck( 'the logo question names a group that holds its two file inputs', array(
+	1 === preg_match( '#<span class="wpcpm-field__label" id="' . $logo_id . '">Company logo</span><div role="group" aria-labelledby="' . $logo_id . '">(<p class="wpcpm-field__file">.*?</p><p class="wpcpm-field__file">.*?</p>)</div>#', $tier_on, $logo_group ),
+	isset( $logo_group[1] ) ? substr_count( $logo_group[1], 'type="file"' ) : 0,
+), array( true, 2 ) );
 // This world hooks no levels and has no Partners page, so the hint is its last sentence alone.
 ck( 'with the help under the radios, where every other question prints its own', false !== strpos( $support, '<span class="wpcpm-field__hint" id="wpcpm-sponsor-application-' . $tier_key . '-help">Not sure yet is a fine answer.</span>' ), true );
 
@@ -974,8 +986,11 @@ function level_question( $levels, $page = 'publish' ) {
 	$form  = WPCPM_Sponsor_Application::render();
 	$start = strpos( $form, '<div class="wpcpm-field wpcpm-field--tier">' );
 
-	// The question holds no div of its own, so the first one closed after it opens is its wrapper.
-	return false === $start ? '' : substr( $form, $start, strpos( $form, '</div>', $start ) + 6 - $start );
+	// The question holds one div of its own, the radios' group (Scan release 2), so the second one closed after it opens
+	// is its wrapper.
+	$end = false === $start ? false : strpos( $form, '</div>', (int) strpos( $form, '</div>', $start ) + 6 );
+
+	return false === $end ? '' : substr( $form, $start, $end + 6 - $start );
 }
 
 $tier_hint = '<span class="wpcpm-field__hint" id="wpcpm-sponsor-application-' . $tier_key . '-help">';
```

```text
$ php bin/test-sponsor-application.php | grep -E '^FAIL|FAILED'
FAIL the level question names a radio group that holds the six radios, its hint tied to the group
FAIL the logo question names a group that holds its two file inputs
2 FAILED (415 checks)
```

With the change and before the twelve older checks were moved, the suite read `12 FAILED (415 checks)`, from "none of them ticked or required, the label without a mark, and the form's own required count unchanged" to "with the Partners page unpublished or missing, no link at all: the section keeps its five levels without its last line, and either way the hint is its last sentence".

```diff
diff --git a/includes/modules/class-wpcpm-sponsor-application.php b/includes/modules/class-wpcpm-sponsor-application.php
index 98c295b8..7c396407 100644
--- a/includes/modules/class-wpcpm-sponsor-application.php
+++ b/includes/modules/class-wpcpm-sponsor-application.php
@@ -1412,11 +1412,20 @@ class WPCPM_Sponsor_Application {
 			// label, so what is stored never depends on how a label is worded. Optional in its
 			// spec, so no radio carries `required` and the label carries no mark.
 			printf(
-				'<span class="wpcpm-field__label">%1$s%2$s</span>',
+				'<span class="wpcpm-field__label" id="%1$s-label">%2$s%3$s</span>',
+				esc_attr( $id ),
 				esc_html( $spec['label'] ),
 				$required_mark // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from a literal and esc_html__() above.
 			);
 
+			// One group the question names, with its hint and problem (Scan release 2, FORM-03); it carries the
+			// question's id, so the summary's link to the question lands on it.
+			printf(
+				'<div role="radiogroup" id="%1$s" aria-labelledby="%1$s-label"%2$s>',
+				esc_attr( $id ),
+				$invalid . $describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literals and the escaped id above.
+			);
+
 			$picked = is_scalar( $value ) ? (string) $value : '';
 
 			foreach ( self::tier_choices() as $choice => $label ) {
@@ -1430,6 +1439,8 @@ class WPCPM_Sponsor_Application {
 				);
 			}
 
+			echo '</div>';
+
 			// What each level includes, after the radios and before the hint (1.123.24), and the
 			// hint, which says less while the section says it.
 			$levels   = self::partner_levels();
@@ -1451,8 +1462,11 @@ class WPCPM_Sponsor_Application {
 			// The two file controls are named for the halves and not for the hashed column key:
 			// the logo question posts nothing under its own key, so the key would be a hash in
 			// an id that a support message has to be able to quote. The hint and the problem
-			// keep the hashed id above, which is what `aria-describedby` points at.
+			// keep the hashed id above, which is what `aria-describedby` points at. The two are one group the
+			// question names (Scan release 2, FORM-14).
+			printf( '<div role="group" aria-labelledby="%s">', esc_attr( $id ) );
 			self::render_logo_inputs( $says, $problems );
+			echo '</div>';
 		} else {
 			printf(
 				'<label for="%1$s">%2$s%3$s</label>',
```

```text
$ php bin/test-sponsor-application.php | tail -1
ALL PASS (419 checks)
$ php bin/test-submit-guard.php | tail -1
ALL PASS
$ php bin/test-forms-js.php | tail -1
ALL PASS
```

- [ ] **Step 3: Repeated buttons name their item (SDB-09) and the photo's alt (SDB-30).** A waiting post's Decide area passes the post's title as `context` to `WPCPM_UI::decide()` (the shared part prints it as screen-reader text; it is called, not changed), so **Publish** and **Return with a note** name it; the Administrator Dashboard's suite (taken) stays green with it. Every button of an offer (**Edit this offer**, **Save offer**, each move, **Add codes**, **Void unclaimed codes**) names the offer through `named()`, new and private; **I would like to sponsor this mentor** names the mentor; the mentor photo's alt is empty, since the name follows it as the tile's heading.

```diff
diff --git a/bin/test-sponsor-cards.php b/bin/test-sponsor-cards.php
index a00756e5..28c1e102 100644
--- a/bin/test-sponsor-cards.php
+++ b/bin/test-sponsor-cards.php
@@ -1856,8 +1856,11 @@ ck( 'Mentors you sponsor is open, its row how many mentors, or none yet; Mentors
 	strpos( $html, 'Your mentors' ),
 ), array( true, true, array( true, 'None yet', true, '1 mentor' ), array( true, true ), array( null, null, 0 ), false ) );
 ck( 'every mentor is a card in a grid: two linked, one looking', array( substr_count( $html, '<article class="wpcpm-mentor-tile">' ), substr_count( $html, '<div class="wpcpm-mentor-tiles">' ) ), array( 3, 2 ) );
-ck( 'the photo comes from the WordPress.org profile, by the username in the profile address', array( false !== strpos( $html, 'grav-redirect.php?user=ines-example&#038;s=116' ) || false !== strpos( $html, 'grav-redirect.php?user=ines-example&s=116' ), false !== strpos( $html, 'Profile photo of Ines Example' ) ), array( true, true ) );
+// Scan release 2 (SDB-30): the photo's alt is empty, since the name follows it as the tile's heading.
+ck( 'the photo comes from the WordPress.org profile, by the username in the profile address, and says nothing the heading after it says', array( false !== strpos( $html, 'grav-redirect.php?user=ines-example&#038;s=116' ) || false !== strpos( $html, 'grav-redirect.php?user=ines-example&s=116' ), strpos( $html, 'Profile photo of' ), substr_count( $html, 'class="wpcpm-mentor-tile__img"' ) === preg_match_all( '#<img class="wpcpm-mentor-tile__img" [^>]*alt="" #', $html ) ), array( true, false, true ) );
 ck( 'the name links to the profile, the expertise is chips, the profile link is spelled out', array( false !== strpos( $html, '<h4 class="wpcpm-mentor-tile__name"><a href="https://profiles.wordpress.org/ines-example/" rel="external noopener">Ines Example</a></h4>' ), false !== strpos( $html, '<span class="wpcpm-mentor-tile__tag">Core</span>' ), false !== strpos( $html, '<span class="wpcpm-mentor-tile__tag">Polyglots</span>' ), substr_count( $html, 'WordPress.org profile' ) ), array( true, true, true, 3 ) );
+// Scan release 2 (SDB-09): every tile's button reads the same, so it names its mentor for a screen reader.
+ck( 'the one looking names its mentor on its button for a screen reader', preg_match_all( '#>I would like to sponsor this mentor<span class="screen-reader-text"> [^<]+</span></button>#', $html ), 1 );
 ck( 'the one looking has the form, the linked ones do not', array( substr_count( $html, 'value="' . WPCPM_Sponsor_Mentors::ACTION_INTEREST_MENTOR . '"' ), strpos( $html, 'value="' . WPCPM_Sponsor_Mentors::ACTION_INTEREST_MENTOR . '"' ) > strpos( $html, 'id="wpcpm-sponsor-looking"' ) ), array( 1, true ) );
 ck( 'and no student is named anywhere on it', strpos( $html, 'Student One' ) === false && strpos( $html, 'Old Student' ) === false && strpos( $html, 'Student Three' ) === false, true );
 ck( 'a linked mentor with no site account yet says so, instead of a false zero', substr_count( $html, 'No site account yet' ), 1 );
diff --git a/bin/test-sponsor-offers.php b/bin/test-sponsor-offers.php
index ca98dc89..d9b64dae 100644
--- a/bin/test-sponsor-offers.php
+++ b/bin/test-sponsor-offers.php
@@ -1394,7 +1394,7 @@ ck( 'the counts line is phrasing inside the summary, not a paragraph, and the en
 $first = substr( $card_html, (int) strpos( $card_html, '<div class="wpcpm-offer__body">' ) );
 $next  = strpos( $first, '<details class="wpcpm-offer wpcpm-offer--', 10 );
 $first = false !== $next ? substr( $first, 0, $next ) : $first;
-$needles = array( '<dl class="wpcpm-offer__details">', '<details class="wpcpm-offer__edit"', 'wpcpm-offer__edit-toggle">Edit this offer</summary>', 'class="wpcpm-sponsor__form wpcpm-offer__form"', '<div class="wpcpm-offer__moves">', '<h5 class="wpcpm-offer__subtitle">State</h5>', 'wpcpm-offer__state-note', 'name="wpcpm_state"' );
+$needles = array( '<dl class="wpcpm-offer__details">', '<details class="wpcpm-offer__edit"', 'wpcpm-offer__edit-toggle">Edit this offer<span class="screen-reader-text"> ', 'class="wpcpm-sponsor__form wpcpm-offer__form"', '<div class="wpcpm-offer__moves">', '<h5 class="wpcpm-offer__subtitle">State</h5>', 'wpcpm-offer__state-note', 'name="wpcpm_state"' );
 $found   = array_map( static function ( $n ) use ( $first ) { return strpos( $first, $n ); }, $needles );
 $ordered = ! in_array( false, $found, true );
 for ( $i = 1; $ordered && $i < count( $found ); $i++ ) { $ordered = $found[ $i ] > $found[ $i - 1 ]; }
@@ -1453,7 +1453,7 @@ $asking = WPCPM_Sponsor_Offers::create( $A, array( 'title' => 'Asking pool', 'ki
 WPCPM_Sponsor_Codes::add( $asking, "Q-1\nQ-2" );
 $html     = card( 'WPCPM_Sponsor_Offers', $A, $context );
 $end_mark = ' data-wpcpm-confirm="' . esc_attr( 'End this offer for good? Codes already claimed stay with the people who hold them.' ) . '"';
-$ends     = preg_match_all( '#<button\b[^>]*\bvalue="ended"[^>]*>End this offer</button>#', $html, $found ) ? $found[0] : array();
+$ends     = preg_match_all( '#<button\b[^>]*\bvalue="ended"[^>]*>End this offer<span class="screen-reader-text"> [^<]+</span></button>#', $html, $found ) ? $found[0] : array();
 $moves    = preg_match_all( '#<button\b[^>]*\bname="wpcpm_state"[^>]*\bvalue="(?:live|paused)"[^>]*>#', $html, $found ) ? $found[0] : array();
 ck( 'every End this offer button asks "End this offer for good?"', array(
 	count( $ends ) >= 1,
@@ -1467,7 +1467,15 @@ $void_form = preg_match( '#<form\b[^>]*\bid="wpcpm-offer-void-' . $asking . '"[^
 ck( 'the void form asks "Void every code nobody has claimed yet?" on its form tag',
     false !== strpos( $void_form, ' data-wpcpm-confirm="' . esc_attr( 'Void every code nobody has claimed yet? They cannot be brought back.' ) . '"' ), true );
 ck( 'and Void unclaimed codes is a submit button that names the void form in its form attribute and carries no mark of its own',
-    preg_match( '#<button type="submit" form="wpcpm-offer-void-' . $asking . '" class="[^"]*">Void unclaimed codes</button>#', $html ), 1 );
+    preg_match( '#<button type="submit" form="wpcpm-offer-void-' . $asking . '" class="[^"]*">Void unclaimed codes<span class="screen-reader-text"> Asking pool</span></button>#', $html ), 1 );
+// Scan release 2 (SDB-09): an offer's buttons read the same on every offer, so each names its offer for a screen reader.
+$asking_at   = strpos( $html, 'id="wpcpm-offer-' . $asking . '"' );
+$asking_body = false === $asking_at ? '' : substr( $html, $asking_at, (int) strpos( $html, '<details class="wpcpm-offer wpcpm-offer--', $asking_at + 10 ) - $asking_at );
+preg_match_all( '#>(Edit this offer|Save offer|Add codes|Void unclaimed codes|Switch on|Send for review|Resume|Pause|Take it back|End this offer)(<span class="screen-reader-text"> Asking pool</span>)?</(?:button|summary)>#', $asking_body, $asking_named );
+ck( 'every button of an offer names it for a screen reader: Edit this offer, Save offer, Add codes, Void unclaimed codes and each move', array(
+	count( $asking_named[0] ) >= 5,
+	count( array_filter( $asking_named[2] ) ) === count( $asking_named[0] ),
+), array( true, true ) );
 
 echo "\n=== Uninstall ===\n";
 // In the order uninstall uses: the offers and their pools first, then the claims meta. A lock
@@ -1968,7 +1976,7 @@ $rv1_o = WPCPM_Sponsor_Offers::read( $rv1 );
 ck( 'a member\'s new offer is a draft that is not approved, and the card says it is reviewed before anybody sees it', array( $r[0], $rv1_o['state'], $rv1_o['approved'], WPCPM_Sponsor_Offers::messages()['offer-created-review'] ), array( 'offer-created-review', 'draft', false, array( 'success', 'Your offer was created as a draft. Send it for review when it is ready: students and mentors see it once an Administrator approves it.' ) ) );
 $html = card( 'WPCPM_Sponsor_Offers', $A, $ctx_m );
 $form = substr( $html, (int) strpos( $html, 'id="wpcpm-offer-state-' . $rv1 . '"' ), 900 );
-ck( 'its state says it goes to the program when it is sent, and its button says Send for review', array( false !== strpos( $html, 'A draft: nobody but you sees it. Send it for review when it is ready: students and mentors see it once an Administrator approves it.' ), false !== strpos( $form, 'name="wpcpm_state" value="live">Send for review</button>' ) ), array( true, true ) );
+ck( 'its state says it goes to the program when it is sent, and its button says Send for review', array( false !== strpos( $html, 'A draft: nobody but you sees it. Send it for review when it is ready: students and mentors see it once an Administrator approves it.' ), false !== strpos( $form, 'name="wpcpm_state" value="live">Send for review<span class="screen-reader-text"> ' ) ), array( true, true ) );
 ck( 'the New offer form says plainly that a new offer and a change wait for review, and names no tier while the switch is off', array( false !== strpos( $html, '<p class="wpcpm-student__note">A new offer, and every change to what students see of a live one, waits for an Administrator&#039;s review before students and mentors see it.</p>' ), preg_match( '/\btiers?\b/i', substr( $html, 0, (int) strpos( $html, '<form' ) ) ) ), array( true, 0 ) );
 
 $r     = post( array( 'wpcpm_sponsor' => $A, 'wpcpm_offer' => $rv1, 'wpcpm_state' => 'live' ), $k_state );
@@ -1977,7 +1985,7 @@ ck( 'Send for review puts it in Waiting for review, stamped with who sent it and
 ck( 'and it is in the queue, as a new offer', rv_waiting(), array( array( $rv1, 'new' ) ) );
 $html = card( 'WPCPM_Sponsor_Offers', $A, $ctx_m );
 $form = substr( $html, (int) strpos( $html, 'id="wpcpm-offer-state-' . $rv1 . '"' ), 900 );
-ck( 'the card shows it waiting, with Take it back and End this offer', array( false !== strpos( $html, '<span class="wpcpm-offer__state wpcpm-status wpcpm-status--amber">Waiting for review</span>' ), false !== strpos( $html, 'Waiting for review: nobody but you sees it until an Administrator approves it.' ), false !== strpos( $form, 'value="draft">Take it back</button>' ), false !== strpos( $form, 'value="ended"' ), strpos( $form, 'value="live"' ) ), array( true, true, true, true, false ) );
+ck( 'the card shows it waiting, with Take it back and End this offer', array( false !== strpos( $html, '<span class="wpcpm-offer__state wpcpm-status wpcpm-status--amber">Waiting for review</span>' ), false !== strpos( $html, 'Waiting for review: nobody but you sees it until an Administrator approves it.' ), false !== strpos( $form, 'value="draft">Take it back<span class="screen-reader-text"> ' ), false !== strpos( $form, 'value="ended"' ), strpos( $form, 'value="live"' ) ), array( true, true, true, true, false ) );
 
 /** The Offers card's line, as its fold shows it. */
 function rv_line( $html ) { return preg_match( '#<span class="wpcpm-sponsor__state">([^<]*)</span>#', $html, $m ) ? $m[1] : null; }
@@ -2370,7 +2378,7 @@ ck( 'the seeded first offer is a draft pool that carries the program\'s OK', arr
 $GLOBALS['uid'] = 9;
 $r = post( array( 'wpcpm_sponsor' => $K, 'wpcpm_offer' => $seeded, 'wpcpm_codes' => 'https://evil.example/checkout' ), $k_codes );
 $seed_form = substr( (string) card( 'WPCPM_Sponsor_Offers', $K, $ctx_9 ), (int) strpos( (string) card( 'WPCPM_Sponsor_Offers', $K, $ctx_9 ), 'id="wpcpm-offer-state-' . $seeded . '"' ), 900 );
-ck( 'a member\'s codes added to it go in, read with the offer, and take its OK away: the card offers Send for review, not Switch on', array( $r[0], WPCPM_Sponsor_Codes::counts( $seeded )['available'], WPCPM_Sponsor_Offers::read( $seeded )['approved'], false !== strpos( $seed_form, 'value="live">Send for review</button>' ), strpos( $seed_form, 'Switch on' ) ), array( 'codes-added', 1, false, true, false ) );
+ck( 'a member\'s codes added to it go in, read with the offer, and take its OK away: the card offers Send for review, not Switch on', array( $r[0], WPCPM_Sponsor_Codes::counts( $seeded )['available'], WPCPM_Sponsor_Offers::read( $seeded )['approved'], false !== strpos( $seed_form, 'value="live">Send for review<span class="screen-reader-text"> ' ), strpos( $seed_form, 'Switch on' ) ), array( 'codes-added', 1, false, true, false ) );
 $r = post( array( 'wpcpm_sponsor' => $K, 'wpcpm_offer' => $seeded, 'wpcpm_state' => 'live' ), $k_state );
 ck( 'the press sends it for review, and nobody can claim the link meanwhile', array( $r[0], WPCPM_Sponsor_Offers::read( $seeded )['state'], hc_claimed( $seeded, 20 ), in_array( array( $seeded, 'new' ), rv_waiting(), true ) ), array( 'offer-sent', 'review', 'wpcpm_claim_refused', true ) );
 $GLOBALS['uid'] = 1;
diff --git a/bin/test-sponsor-posts.php b/bin/test-sponsor-posts.php
index ce0c0c9f..8ce706c5 100644
--- a/bin/test-sponsor-posts.php
+++ b/bin/test-sponsor-posts.php
@@ -1766,7 +1766,9 @@ ck( 'its row: Publish, the one primary, acting at once with no question, as toda
 	pp_buttons( $pp_x, $pp_area . '/div[@class="wpcpm-ui-actions"]//button' ),
 	$pp_x->query( $pp_area . '/div[@class="wpcpm-ui-actions"]/form/button[@type="submit"][not(@data-wpcpm-confirm)]' )->length,
 	$pp_x->query( $pp_area . '/div[@class="wpcpm-ui-actions"]/button[@type="button"][@aria-controls="wpcpm-decide-post-' . $pp_one . '-return-panel"][@aria-expanded="false"]' )->length,
-), array( array( 'primary: Publish', 'secondary: Return with a note' ), 1, 1 ) );
+), array( array( 'primary: Publish ' . get_post( $pp_one )->post_title, 'secondary: Return with a note ' . get_post( $pp_one )->post_title ), 1, 1 ) );
+// Scan release 2 (SDB-09): every post's row reads the same, so each button names its post for a screen reader.
+ck( 'Publish and Return with a note name the post for a screen reader', preg_match_all( '#>(?:Publish|Return with a note)<span class="screen-reader-text"> ' . preg_quote( esc_html( get_post( $pp_one )->post_title ), '#' ) . '</span></button>#', $pp_on ), 2 );
 ck( 'the panel: the visible label "A note for the author" with Required, the hint that says what happens and who receives the note, the button that keeps "Return it with this note", and Cancel', array(
 	trim( (string) $pp_x->evaluate( 'string(' . $pp_panel . '//label[@for="wpcpm-post-note-' . $pp_one . '"])' ) ),
 	trim( (string) $pp_x->evaluate( 'string(//label[@for="wpcpm-post-note-' . $pp_one . '"]/span[@class="wpcpm-ui-field__need"])' ) ),
```

```text
$ php bin/test-sponsor-cards.php | grep -E '^FAIL|FAILED'
FAIL the photo comes from the WordPress.org profile, by the username in the profile address, and says nothing the heading after it says
FAIL the one looking names its mentor on its button for a screen reader
2 FAILED (265 checks)
$ php bin/test-sponsor-offers.php | grep -E '^FAIL|FAILED'
FAIL an open offer reads as text first (1.97.4): the details list, then Edit this offer over the form, then the state block with its title, its sentence and its moves, in that order
FAIL every End this offer button asks "End this offer for good?"
FAIL and Void unclaimed codes is a submit button that names the void form in its form attribute and carries no mark of its own
FAIL every button of an offer names it for a screen reader: Edit this offer, Save offer, Add codes, Void unclaimed codes and each move
4 FAILED (494 checks)
$ php bin/test-sponsor-posts.php | grep -E '^FAIL|FAILED'
FAIL its row: Publish, the one primary, acting at once with no question, as today; Return with a note, a secondary opener of its panel (design 2.6, 5)
FAIL Publish and Return with a note name the post for a screen reader
2 FAILED (224 checks)
```

With the change, three older checks of `bin/test-sponsor-offers.php` that read **Send for review** and **Take it back** up to `</button>` failed and are moved in the test diff above.

```diff
diff --git a/includes/modules/class-wpcpm-sponsor-mentors.php b/includes/modules/class-wpcpm-sponsor-mentors.php
index fb4254ae..361ecbd8 100644
--- a/includes/modules/class-wpcpm-sponsor-mentors.php
+++ b/includes/modules/class-wpcpm-sponsor-mentors.php
@@ -464,12 +464,11 @@ final class WPCPM_Sponsor_Mentors {
 
 		if ( '' !== $username ) {
 			printf(
-				'<img class="wpcpm-mentor-tile__img" src="%1$s" srcset="%2$s 2x" width="%3$d" height="%3$d" alt="%4$s" loading="lazy" decoding="async" />',
+				// The name follows as the tile's heading, so the photo says nothing more (Scan release 2, SDB-30).
+				'<img class="wpcpm-mentor-tile__img" src="%1$s" srcset="%2$s 2x" width="%3$d" height="%3$d" alt="" loading="lazy" decoding="async" />',
 				esc_url( WPCPM_Mentors_Dashboard::avatar_url( $username, '', self::PHOTO_SIZE ) ),
 				esc_url( WPCPM_Mentors_Dashboard::avatar_url( $username, '', self::PHOTO_SIZE * 2 ) ),
-				(int) self::PHOTO_SIZE,
-				/* translators: %s: the mentor's name. */
-				esc_attr( sprintf( __( 'Profile photo of %s', 'wpcredits-program-manager' ), $name ) )
+				(int) self::PHOTO_SIZE
 			);
 		} else {
 			// No WordPress.org profile on record: the initials stand in, so the grid keeps its shape.
@@ -526,7 +525,8 @@ final class WPCPM_Sponsor_Mentors {
 			printf( '<input type="hidden" name="action" value="%s" />', esc_attr( self::ACTION_INTEREST_MENTOR ) );
 			printf( '<input type="hidden" name="wpcpm_sponsor" value="%s" />', esc_attr( $record ) );
 			printf( '<input type="hidden" name="wpcpm_mentor" value="%s" />', esc_attr( $mentor['record'] ) );
-			printf( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">%s</button>', esc_html__( 'I would like to sponsor this mentor', 'wpcredits-program-manager' ) );
+			// Every tile's button reads the same, so it names its mentor for a screen reader (Scan release 2, SDB-09).
+			printf( '<button type="submit" class="wpcpm-button wpcpm-button--secondary">%1$s<span class="screen-reader-text"> %2$s</span></button>', esc_html__( 'I would like to sponsor this mentor', 'wpcredits-program-manager' ), esc_html( $name ) );
 			echo '</form>';
 		}
 
diff --git a/includes/modules/class-wpcpm-sponsor-offers.php b/includes/modules/class-wpcpm-sponsor-offers.php
index e675ffda..090c4c1e 100644
--- a/includes/modules/class-wpcpm-sponsor-offers.php
+++ b/includes/modules/class-wpcpm-sponsor-offers.php
@@ -2707,7 +2707,7 @@ final class WPCPM_Sponsor_Offers {
 		// reveals the form; the state moves under a title of their own; the codes last.
 		self::render_details( $offer );
 		self::render_changes( $offer, $record, self::KIND_CODES === $offer['kind'] ? WPCPM_Sponsor_Codes::held_count( $offer['id'] ) : 0 );
-		printf( '<details class="wpcpm-offer__edit" id="wpcpm-offer-edit-%1$d"%3$s><summary class="wpcpm-button wpcpm-button--secondary wpcpm-offer__edit-toggle">%2$s</summary>', (int) $offer['id'], esc_html__( 'Edit this offer', 'wpcredits-program-manager' ), $came ? ' open' : '' );
+		printf( '<details class="wpcpm-offer__edit" id="wpcpm-offer-edit-%1$d"%3$s><summary class="wpcpm-button wpcpm-button--secondary wpcpm-offer__edit-toggle">%2$s%4$s</summary>', (int) $offer['id'], esc_html__( 'Edit this offer', 'wpcredits-program-manager' ), $came ? ' open' : '', self::named( $offer ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in named().
 		self::render_edit_form( self::as_drawn( $offer ), $record, $fixed, $kept, $problems );
 		echo '</details>';
 		self::render_state_block( $offer, $record, $staff );
@@ -3248,10 +3248,23 @@ final class WPCPM_Sponsor_Offers {
 		printf( '<input type="hidden" name="wpcpm_sponsor" value="%s" />', esc_attr( $record ) );
 		printf( '<input type="hidden" name="wpcpm_offer" value="%d" />', (int) $offer['id'] );
 		self::render_fields( $offer, $record, $fixed, $kept, $problems );
-		printf( '<p class="wpcpm-offer__actions"><button type="submit" class="wpcpm-button">%s</button></p>', esc_html__( 'Save offer', 'wpcredits-program-manager' ) );
+		printf( '<p class="wpcpm-offer__actions"><button type="submit" class="wpcpm-button">%1$s%2$s</button></p>', esc_html__( 'Save offer', 'wpcredits-program-manager' ), self::named( $offer ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in named().
 		echo '</form>';
 	}
 
+	/**
+	 * The offer's title for a screen reader, after a button's words: every offer's buttons read the same, so each names
+	 * its offer (Scan release 2, SDB-09). Nothing for an offer with no title.
+	 *
+	 * @param array $offer The offer.
+	 * @return string Escaped markup, or ''.
+	 */
+	private static function named( array $offer ) {
+		$title = isset( $offer['title'] ) ? trim( (string) $offer['title'] ) : '';
+
+		return '' === $title ? '' : '<span class="screen-reader-text"> ' . esc_html( $title ) . '</span>';
+	}
+
 	/**
 	 * The state moves as one row of buttons, inside the state form (1.97.4). An offer with no
 	 * move left (ended) prints nothing here and no state form either.
@@ -3284,12 +3297,13 @@ final class WPCPM_Sponsor_Offers {
 
 		foreach ( $moves as $state ) {
 			printf(
-				'<button type="submit" class="wpcpm-button%1$s" name="wpcpm_state" value="%2$s"%3$s>%4$s</button>',
+				'<button type="submit" class="wpcpm-button%1$s" name="wpcpm_state" value="%2$s"%3$s>%4$s%5$s</button>',
 				self::STATE_LIVE === $state ? '' : ' wpcpm-button--secondary',
 				esc_attr( $state ),
 				// forms.js's guard yields to a prevented submit (1.92.0), so a No is not left "Switching".
 				self::STATE_ENDED === $state ? ' data-wpcpm-confirm="' . esc_attr__( 'End this offer for good? Codes already claimed stay with the people who hold them.', 'wpcredits-program-manager' ) . '"' : '',
-				esc_html( $labels[ $state ] )
+				esc_html( $labels[ $state ] ),
+				self::named( $offer ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in named().
 			);
 		}
 	}
@@ -3379,10 +3393,10 @@ final class WPCPM_Sponsor_Offers {
 		self::render_codes_box( (string) $offer['id'], __( 'Add codes', 'wpcredits-program-manager' ) );
 		// Add codes and Void unclaimed codes on one line (owner, 1.97.3): the void button belongs to
 		// the void form printed after this one, through its `form` attribute, as the state moves do.
-		printf( '<p class="wpcpm-offer__actions"><button type="submit" class="wpcpm-button">%s</button>', esc_html__( 'Add codes', 'wpcredits-program-manager' ) );
+		printf( '<p class="wpcpm-offer__actions"><button type="submit" class="wpcpm-button">%1$s%2$s</button>', esc_html__( 'Add codes', 'wpcredits-program-manager' ), self::named( $offer ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in named().
 
 		if ( $counts['available'] > 0 ) {
-			printf( '<button type="submit" form="wpcpm-offer-void-%1$d" class="wpcpm-button wpcpm-button--secondary">%2$s</button>', (int) $offer['id'], esc_html__( 'Void unclaimed codes', 'wpcredits-program-manager' ) );
+			printf( '<button type="submit" form="wpcpm-offer-void-%1$d" class="wpcpm-button wpcpm-button--secondary">%2$s%3$s</button>', (int) $offer['id'], esc_html__( 'Void unclaimed codes', 'wpcredits-program-manager' ), self::named( $offer ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in named().
 		}
 
 		echo '</p></form>';
diff --git a/includes/modules/class-wpcpm-sponsor-posts.php b/includes/modules/class-wpcpm-sponsor-posts.php
index 04062b8b..90feca8e 100644
--- a/includes/modules/class-wpcpm-sponsor-posts.php
+++ b/includes/modules/class-wpcpm-sponsor-posts.php
@@ -1896,6 +1896,9 @@ class WPCPM_Sponsor_Posts {
 			array(
 				'id'        => 'wpcpm-decide-post-' . $post_id,
 				'level'     => 'h5',
+				// Every waiting post's row reads the same, so its buttons name the post for a screen reader (Scan release 2,
+				// SDB-09).
+				'context'   => (string) $post->post_title,
 				// Drawn on the Administrator Dashboard alone, which is never wp-admin.
 				'side'      => 'front',
 				'decisions' => array(
```

```text
$ php bin/test-sponsor-cards.php | tail -1
ALL PASS (265 checks)
$ php bin/test-sponsor-offers.php | tail -1
ALL PASS (494 checks)
$ php bin/test-sponsor-posts.php | tail -1
ALL PASS (224 checks)
$ php bin/test-administrators-dashboard.php | tail -1
ALL PASS (571 checks)
```

- [ ] **Step 4: Logical properties (SDB-29).** In `assets/css/sponsor.css` the four message tones' `border-left-color` become `border-inline-start-color`, the edge whose width the rule above sets; the row action's `right:` becomes `inset-inline-end:`, and the room kept for it, `padding-right` in the base rule and under 600px, becomes `padding-inline-end`. Left to right nothing moves. `bin/test-sponsors-dashboard.php` (free) reads the sheet rule by rule (`sheet_rules()`), and the pin sits there; the chart's axis keeps its physical sides.

```diff
diff --git a/bin/test-sponsors-dashboard.php b/bin/test-sponsors-dashboard.php
index ae94785e..4355fefe 100644
--- a/bin/test-sponsors-dashboard.php
+++ b/bin/test-sponsors-dashboard.php
@@ -1338,10 +1338,21 @@ ck( 'the plugin\'s own sheet dresses a card\'s row as the theme does: the state
 	'color: #656a71; font-size: 14px; line-height: 20px;',
 	true,
 	'margin-bottom: 0;',
-	'display: flex; margin: 0; position: absolute; right: calc( 1.25em + 1px ); top: calc( 2em + 8px );',
-	'padding-right: calc( 1.25em + 136px );',
+	// Scan release 2 (SDB-29): the action and the room kept for it sit at the row's end, whichever way the language runs.
+	'display: flex; margin: 0; position: absolute; inset-inline-end: calc( 1.25em + 1px ); top: calc( 2em + 8px );',
+	'padding-inline-end: calc( 1.25em + 136px );',
 	'margin-top: 8px; position: static;',
-	'padding-right: 1.25em;',
+	'padding-inline-end: 1.25em;',
+) );
+// Scan release 2 (SDB-29): a message's colored edge is the one its width is set on, the start of the line.
+ck( 'a message\'s four tones color the edge its width is set on, the line\'s start, and the sheet sets no left or right edge on a message or the row action', array(
+	array_map( static function ( $tone ) use ( $sponsor_sheet ) { return $sponsor_sheet[ '|.wpcpm-sponsor .wpcpm-dashboard__message--' . $tone ] ?? null; }, array( 'success', 'error', 'info', 'warning' ) ),
+	false !== strpos( $sponsor_sheet['|.wpcpm-sponsor .wpcpm-dashboard__message'] ?? '', 'border-inline-start-width: 4px;' ),
+	array_values( array_filter( $sponsor_sheet, static function ( $rules, $key ) { return ( false !== strpos( $key, 'dashboard__message' ) || false !== strpos( $key, 'row-action' ) ) && 1 === preg_match( '/(^|[\s;])(left|right|border-left[a-z-]*|border-right[a-z-]*|padding-left|padding-right|margin-left|margin-right):/', $rules ); }, ARRAY_FILTER_USE_BOTH ) ),
+), array(
+	array( 'border-inline-start-color: #1a7f37;', 'border-inline-start-color: #b32d2e;', 'border-inline-start-color: #2271b1;', 'border-inline-start-color: #996800;' ),
+	true,
+	array(),
 ) );
 $room_rules = array_values( array_filter( array_keys( $sponsor_sheet ), static function ( $key ) { return false !== strpos( $key, 'wpcpm-group__summary' ) && false !== strpos( $key, 'row-action' ); } ) );
 ck( 'and the action shows only while its card is folded: one rule, outside every query, hides it once the card\'s disclosure is open, and the row keeps room for it only while the disclosure is folded', array(
```

```text
$ php bin/test-sponsors-dashboard.php | grep -E '^FAIL|FAILED'
FAIL the plugin's own sheet dresses a card's row as the theme does: the state in the preview voice, the action beside the row with the card as its positioning context, the disclosure with no room of its own under it and room kept in the row, and under 600px the action 8px under its row
FAIL a message's four tones color the edge its width is set on, the line's start, and the sheet sets no left or right edge on a message or the row action
2 FAILED (214 checks)
```

```diff
diff --git a/assets/css/sponsor.css b/assets/css/sponsor.css
index 4059c4df..47f5f848 100644
--- a/assets/css/sponsor.css
+++ b/assets/css/sponsor.css
@@ -27,8 +27,9 @@
 .wpcpm-sponsor__state { color: #656a71; font-size: 14px; line-height: 20px; }
 .wpcpm-sponsor__card { position: relative; }
 .wpcpm-sponsor__card > .wpcpm-group__disclosure { margin-bottom: 0; }
-.wpcpm-sponsor__row-action { display: flex; margin: 0; position: absolute; right: calc( 1.25em + 1px ); top: calc( 2em + 8px ); }
-.wpcpm-sponsor__card:has( > .wpcpm-sponsor__row-action ) > .wpcpm-group__disclosure:not([open]) > .wpcpm-group__summary { padding-right: calc( 1.25em + 136px ); }
+/* The action and the room kept for it sit at the row's end, whichever way the language runs (Scan release 2). */
+.wpcpm-sponsor__row-action { display: flex; margin: 0; position: absolute; inset-inline-end: calc( 1.25em + 1px ); top: calc( 2em + 8px ); }
+.wpcpm-sponsor__card:has( > .wpcpm-sponsor__row-action ) > .wpcpm-group__disclosure:not([open]) > .wpcpm-group__summary { padding-inline-end: calc( 1.25em + 136px ); }
 
 /* The action shows only while its card is folded. The card prints it whether it is drawn open or
    folded, and this one rule, keyed on the disclosure's own state, hides it once the card is open,
@@ -42,7 +43,7 @@
    and the row takes its room back. */
 @media ( max-width: 600px ) {
 	.wpcpm-sponsor__row-action { margin-top: 8px; position: static; }
-	.wpcpm-sponsor__card:has( > .wpcpm-sponsor__row-action ) > .wpcpm-group__disclosure:not([open]) > .wpcpm-group__summary { padding-right: 1.25em; }
+	.wpcpm-sponsor__card:has( > .wpcpm-sponsor__row-action ) > .wpcpm-group__disclosure:not([open]) > .wpcpm-group__summary { padding-inline-end: 1.25em; }
 }
 
 /* The forms. The text controls take the agreement panel's width (.wpcpm-agreement-panel__input),
@@ -153,10 +154,11 @@
    (.wpcpm-people__message). Scoped to this page because administrator.css draws the same class
    for its own page and both stylesheets load everywhere. */
 .wpcpm-sponsor .wpcpm-dashboard__message { border: 1px solid var( --wpcpm-border ); border-inline-start-width: 4px; border-radius: var( --wpcpm-radius ); margin: 0 0 1em; padding: 0.6em 0.9em; }
-.wpcpm-sponsor .wpcpm-dashboard__message--success { border-left-color: #1a7f37; }
-.wpcpm-sponsor .wpcpm-dashboard__message--error { border-left-color: #b32d2e; }
-.wpcpm-sponsor .wpcpm-dashboard__message--info { border-left-color: #2271b1; }
-.wpcpm-sponsor .wpcpm-dashboard__message--warning { border-left-color: #996800; }
+/* Each tone colors the edge the width above is set on, the line's start (Scan release 2). */
+.wpcpm-sponsor .wpcpm-dashboard__message--success { border-inline-start-color: #1a7f37; }
+.wpcpm-sponsor .wpcpm-dashboard__message--error { border-inline-start-color: #b32d2e; }
+.wpcpm-sponsor .wpcpm-dashboard__message--info { border-inline-start-color: #2271b1; }
+.wpcpm-sponsor .wpcpm-dashboard__message--warning { border-inline-start-color: #996800; }
 
 /* The profile card's two columns (1.96.7): the company's details on the left, its logo on the
    right, one column again on a narrow screen. The values of the student page's course columns. */
```

```text
$ php bin/test-sponsors-dashboard.php | tail -1
ALL PASS (214 checks)
$ php bin/test-sponsor-event-planner.php | tail -1
ALL PASS (203 checks)
```

- [ ] **Step 5: The checks every task ends with, and commit** (steps 2 to 4 together)

```bash
git add includes/modules/class-wpcpm-sponsor-application.php includes/modules/class-wpcpm-sponsor-mentors.php includes/modules/class-wpcpm-sponsor-offers.php includes/modules/class-wpcpm-sponsor-posts.php assets/css/sponsor.css bin/test-sponsor-application.php bin/test-sponsor-cards.php bin/test-sponsor-offers.php bin/test-sponsor-posts.php bin/test-sponsors-dashboard.php
git commit -m "Scan release 2: the sponsor form's level and logo are named groups, the Sponsor Dashboard's repeated buttons name their item, and its edges follow the writing direction" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 8: Reads a flood could reach are bounded

Findings: SPA-06, FORM-21 in part. Scope **S**. Can be struck without touching Tasks 6 and 7. Scratch commit: `111077f4`. SDB-33 is not in this release (ruling 15). Each check counts the reads the suite's `get_posts()` stand-in records (`$GLOBALS['asked']`), never a time.

**Files:**
- Modify: `includes/modules/class-wpcpm-sponsor-application.php` (`COUNT_MAX`, `applications( $states, $limit )`, `open_with_email()`, `has_open_duplicate()`, `render_here()`, `queue_facts()`, `render_queue()`)
- Modify: `includes/modules/class-wpcpm-institution-application.php` (`DUPLICATE_WINDOW`, `has_open_duplicate()`)
- Test: `bin/test-sponsor-application.php`, `bin/test-institution-application.php`

**The words:**

| Where | Words |
| --- | --- |
| The queue card's count, past 200 | `%s+` (translators: the largest number the queue counts to), as the Institutions menu bubble's |
| Its line, past 200 | `Showing the oldest %1$s of more than %2$s. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.` (translators: 1: how many rows are drawn, 2: the largest number the queue counts to) |

The three points:

1. **The sponsor application queue reads as the institution queue does** (SPA-06): `applications()` takes a limit; `render_queue()` reads the `QUEUE_MAX` rows it draws and counts the rest as IDs that stop at `COUNT_MAX + 1` (`pending_count()`); an opened application's place is read off the Administrator Dashboard card's own window of IDs (an open one outside it is past it; one in a state no decision writes is in neither, as before); `queue_facts()` reads its window.
2. **The duplicate checks ask the database for the address** (FORM-21, the sponsor and institution forms): one read of IDs, one row at most, as `held_for()` asks by the hash. The name cannot be asked so (the sponsor's sits inside the stored answers; the institution's is compared lowercased and trimmed), so it is compared on the oldest fifty open applications, the queue's own window (ruling 14). The mentor application form is taken: left.
3. **The events card's waiting rows stay unwindowed:** its comment holds (one event per sponsor bounds it). Nothing changes, so there is no check to fail.

- [ ] **Step 1: Write the failing checks.** The flood checks stand last in each suite: the drawings above them are pinned by digest, and a flood takes post IDs they are drawn with.

```diff
diff --git a/bin/test-institution-application.php b/bin/test-institution-application.php
index 5117f4b8..25511a1c 100644
--- a/bin/test-institution-application.php
+++ b/bin/test-institution-application.php
@@ -364,6 +364,8 @@ function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int)
  * window, applied here because the class asks the database for it rather than slicing after.
  */
 function get_posts( $a = array() ) {
+	// Every query is kept, so a check can count what a read asked for (Scan release 2, Task 8).
+	$GLOBALS['asked'][] = $a;
 	$out = array();
 	foreach ( $GLOBALS['posts'] as $post ) {
 		if ( isset( $a['post_type'] ) && $post->post_type !== $a['post_type'] ) { continue; }
@@ -3176,5 +3178,31 @@ $events = get_post_meta( $row->ID, WPCPM_Institution_Application::META_EVENT );
 ck( 'a manager\'s note is kept in the history exactly as typed', end( $events )['note'], $typed );
 
 
+echo "\n-- the duplicate check past a flood (Scan release 2) ---------------------\n";
+
+// Scan release 2 (FORM-21): the address is asked of the database for one row at most, and the name compared on the
+// oldest DUPLICATE_WINDOW open applications, so a flood of open applications cannot make a sender wait. Last in the
+// suite, so the flood takes no post ID from anything above.
+reset_world();
+for ( $i = 0; $i < 60; $i++ ) {
+	$flood_id = wp_insert_post( array( 'post_type' => WPCPM_Institution_Application::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Flood ' . $i ) );
+	update_post_meta( $flood_id, WPCPM_Institution_Application::META_STATE, WPCPM_Institution_Application::STATE_NEW );
+}
+submit( answers() );
+$GLOBALS['asked'] = array();
+submit( answers( array( 'Name' => 'A Different Name' ) ) );
+$flood_reads = array();
+foreach ( $GLOBALS['asked'] as $flood_ask ) {
+	if ( isset( $flood_ask['post_type'] ) && WPCPM_Institution_Application::POST_TYPE === $flood_ask['post_type'] ) {
+		$flood_reads[] = array( isset( $flood_ask['fields'] ) && 'ids' === $flood_ask['fields'] ? 'ids' : 'all', isset( $flood_ask['numberposts'] ) ? (int) $flood_ask['numberposts'] : 0 );
+	}
+}
+$flood_rows = stored();
+ck( 'past a flood, a second application from an address is still flagged, the address asked of the database for one row and the names read on a window alone', array(
+	get_post_meta( end( $flood_rows )->ID, WPCPM_Institution_Application::META_SIGNALS, true ),
+	in_array( array( 'ids', 1 ), $flood_reads, true ),
+	array_values( array_filter( $flood_reads, static function ( $read ) { return $read[1] < 1 || $read[1] > WPCPM_Institution_Application::DUPLICATE_WINDOW; } ) ),
+), array( array( 'duplicate' ), true, array() ) );
+
 echo "\n" . ( $fail ? "$fail FAILURE(S)\n" : "ALL PASS\n" );
 exit( $fail ? 1 : 0 );
diff --git a/bin/test-sponsor-application.php b/bin/test-sponsor-application.php
index 4bca6c1f..71528087 100644
--- a/bin/test-sponsor-application.php
+++ b/bin/test-sponsor-application.php
@@ -259,6 +259,8 @@ function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ (int)
 
 /** `get_posts()` as this class uses it: one type, one status, one IN clause, oldest first by default, or newest-by-meta for `decided_posts()` (1.98.1). */
 function get_posts( $a = array() ) {
+	// Every query is kept, so a check can count what a read asked for (Scan release 2, Task 8).
+	$GLOBALS['asked'][] = $a;
 	$out = array();
 	foreach ( $GLOBALS['posts'] as $post ) {
 		if ( isset( $a['post_type'] ) && $post->post_type !== $a['post_type'] ) { continue; }
@@ -2743,6 +2745,22 @@ function seed_stored( $name, $state, $at ) {
 	return $id;
 }
 
+/**
+ * The reads of sponsor applications since `$GLOBALS['asked']` was emptied, each as array( 'ids' or 'all', the row limit,
+ * 0 or less for none ).
+ *
+ * @return array[]
+ */
+function application_reads() {
+	$reads = array();
+	foreach ( (array) ( $GLOBALS['asked'] ?? array() ) as $a ) {
+		if ( isset( $a['post_type'] ) && WPCPM_Sponsor_Application::POST_TYPE === $a['post_type'] ) {
+			$reads[] = array( isset( $a['fields'] ) && 'ids' === $a['fields'] ? 'ids' : 'all', isset( $a['numberposts'] ) ? (int) $a['numberposts'] : 0 );
+		}
+	}
+	return $reads;
+}
+
 /** One application opened, as the Sponsors screen draws it. */
 function opened( $id ) {
 	ob_start();
@@ -2810,7 +2828,13 @@ for ( $i = 1; $i < WPCPM_Administrators_Cards::LIMIT; $i++ ) {
 
 $last_listed = opened( $subject );
 seed_stored( 'Older last', WPCPM_Sponsor_Application::STATE_HELD, $older );
-$first_past = opened( $subject );
+$GLOBALS['asked'] = array();
+$first_past       = opened( $subject );
+// Scan release 2 (SPA-06): where an opened application stands is read off the card's window, never every open id.
+ck( 'an opened application\'s place is read off the card\'s own window of ids, and no read of applications asks for every one', array(
+	in_array( array( 'ids', WPCPM_Administrators_Cards::LIMIT ), application_reads(), true ),
+	array_values( array_filter( application_reads(), static function ( $read ) { return $read[1] < 1; } ) ),
+), array( true, array() ) );
 
 ck( 'with one open application fewer ahead of it than the card lists, decided ones aside, it is the last the card lists: read here, linked there, no form', array(
 	substr_count( $last_listed, '<form' ),
@@ -2960,7 +2984,18 @@ ck( 'with nothing waiting the card says so, and still ends with the way to its c
 for ( $i = 0; $i <= WPCPM_Sponsor_Application::QUEUE_MAX; $i++ ) {
 	seed_stored( 'Burst ' . $i, WPCPM_Sponsor_Application::STATE_NEW, 1788000000 + $i );
 }
-$card_full = queue_card();
+$GLOBALS['asked'] = array();
+$card_full        = queue_card();
+// Scan release 2 (SPA-06): the card reads as the institution queue does: the rows it draws as posts, the count as ids
+// that stop at a ceiling.
+ck( 'the queue card reads the QUEUE_MAX rows it draws as posts and counts the rest as ids, stopping at COUNT_MAX + 1, and no read asks for every application', array(
+	in_array( array( 'all', WPCPM_Sponsor_Application::QUEUE_MAX ), application_reads(), true ),
+	in_array( array( 'ids', WPCPM_Sponsor_Application::COUNT_MAX + 1 ), application_reads(), true ),
+	array_values( array_filter( application_reads(), static function ( $read ) { return $read[1] < 1; } ) ),
+), array( true, true, array() ) );
+$GLOBALS['asked'] = array();
+$facts            = WPCPM_Sponsor_Application::queue_facts( 5 );
+ck( 'and the Administrator Dashboard\'s facts read only the window they are asked for', array( count( $facts ), application_reads() ), array( 5, array( array( 'all', 5 ) ) ) );
 ck( 'past its own cap the card says how many it shows of how many, and that the next take their place as these are decided on the Administrator Dashboard', array(
 	false !== strpos( $card_full, '<p class="description">Showing the oldest ' . WPCPM_Sponsor_Application::QUEUE_MAX . ' of ' . ( WPCPM_Sponsor_Application::QUEUE_MAX + 1 ) . '. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.</p>' ),
 	strpos( $card_full, 'decide these and the next' ),
@@ -3807,5 +3842,24 @@ $GLOBALS['mail'] = array();
 $fourth          = submit( answers( array( 'Contact Email' => 'often@example.org' ) ) );
 ck( 'the fourth acknowledgement to one address in a day is not sent, and the row is marked as for the form\'s spent day', array( count( stored() ), get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_STATE, true ), in_array( 'mail-ceiling', (array) get_post_meta( only_row()->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ), true ), $fourth['outcome'], in_array( 'often@example.org', array_column( $GLOBALS['mail'], 'to' ), true ), WPCPM_Ceiling::count( WPCPM_Sponsor_Application::MAIL_KEY, DAY_IN_SECONDS ) ), array( 1, 'new', true, 'sent-quiet', false, 0 ) );
 
+echo "\n-- the duplicate check past a flood (Scan release 2) ---------------------\n";
+
+// Last but one in the suite, for the same reason: the flood takes post IDs the drawings above are pinned by.
+// Scan release 2 (FORM-21): the duplicate check asks the database for the address, one row at most, and compares the
+// name on the oldest QUEUE_MAX open applications, the ones the queue card shows; a flood cannot make a sender wait.
+reset_world();
+for ( $i = 0; $i < WPCPM_Sponsor_Application::QUEUE_MAX + 5; $i++ ) {
+	seed_stored( 'Flood ' . $i, WPCPM_Sponsor_Application::STATE_NEW, 1700000000 + $i );
+}
+submit( answers() );
+$GLOBALS['asked'] = array();
+submit( answers( array( 'Company Name' => 'A Different Name' ) ) );
+$flood_reads = application_reads();
+ck( 'past a flood, a second application from an address is still flagged, the address asked of the database for one row and the names read on the queue\'s window alone', array(
+	get_post_meta( stored()[ count( stored() ) - 1 ]->ID, WPCPM_Sponsor_Application::META_SIGNALS, true ),
+	in_array( array( 'ids', 1 ), $flood_reads, true ),
+	array_values( array_filter( $flood_reads, static function ( $read ) { return $read[1] < 1 || $read[1] > WPCPM_Sponsor_Application::QUEUE_MAX; } ) ),
+), array( array( 'duplicate' ), true, array() ) );
+
 printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
 exit( $fail ? 1 : 0 );
```

- [ ] **Step 2: Run them to verify they fail**

```text
$ php bin/test-sponsor-application.php 2>&1 | grep -E '^FAIL|Fatal'
FAIL an opened application's place is read off the card's own window of ids, and no read of applications asks for every one
PHP Fatal error:  Uncaught Error: Undefined constant WPCPM_Sponsor_Application::COUNT_MAX
$ php bin/test-institution-application.php | grep -E '^FAIL|FAILURE'
FAIL past a flood, a second application from an address is still flagged, the address asked of the database for one row and the names read on a window alone
1 FAILURE(S)
```

(With `COUNT_MAX` in place, the queue card's check and the sponsor flood check failed the same way, each naming a read with no limit.)

- [ ] **Step 3: The bounded reads**

```diff
diff --git a/includes/modules/class-wpcpm-institution-application.php b/includes/modules/class-wpcpm-institution-application.php
index 3a75df80..bcfd5f29 100644
--- a/includes/modules/class-wpcpm-institution-application.php
+++ b/includes/modules/class-wpcpm-institution-application.php
@@ -298,6 +298,13 @@ class WPCPM_Institution_Application {
 	 */
 	const META_EMAIL = '_wpcpm_app_email';
 
+	/**
+	 * How many open applications a new one's name is compared with, the oldest first (Scan release 2, FORM-21): the
+	 * Institutions screen's queue draws the same fifty, so the duplicate flagged is one a manager sees beside it. The
+	 * address is asked of the database instead, whatever the queue holds.
+	 */
+	const DUPLICATE_WINDOW = 50;
+
 	/** Post meta: when the applicant confirmed the address by following the link. */
 	const META_VERIFIED = '_wpcpm_app_verified';
 
@@ -2782,13 +2789,44 @@ class WPCPM_Institution_Application {
 			return false;
 		}
 
-		foreach ( self::applications( array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO ) ) as $application ) {
-			if ( '' !== $hash && (string) get_post_meta( $application->ID, self::META_EMAIL, true ) === $hash ) {
+		$open = array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO );
+
+		// The address is asked of the database, one row at most, as a student's registration asks by its hash (Scan
+		// release 2, FORM-21): a flood of open applications costs a sender nothing.
+		if ( '' !== $hash ) {
+			$same = get_posts(
+				array(
+					'post_type'   => self::POST_TYPE,
+					'post_status' => 'private',
+					'numberposts' => 1,
+					'fields'      => 'ids',
+					'meta_query'  => array(
+						array(
+							'key'     => self::META_STATE,
+							'value'   => $open,
+							'compare' => 'IN',
+						),
+						array(
+							'key'     => self::META_EMAIL,
+							'value'   => $hash,
+							'compare' => '=',
+						),
+					),
+				)
+			);
+
+			if ( ! empty( $same ) ) {
 				return true;
 			}
+		}
 
-			if ( '' !== $key && trim( mb_strtolower( (string) $application->post_title ) ) === $key ) {
-				return true;
+		// The name is compared as the live search compares it, lowercased and trimmed, which no query does, so on the
+		// oldest DUPLICATE_WINDOW open applications alone.
+		if ( '' !== $key ) {
+			foreach ( self::applications( $open, self::DUPLICATE_WINDOW ) as $application ) {
+				if ( trim( mb_strtolower( (string) $application->post_title ) ) === $key ) {
+					return true;
+				}
 			}
 		}
 
diff --git a/includes/modules/class-wpcpm-sponsor-application.php b/includes/modules/class-wpcpm-sponsor-application.php
index 7c396407..54793277 100644
--- a/includes/modules/class-wpcpm-sponsor-application.php
+++ b/includes/modules/class-wpcpm-sponsor-application.php
@@ -327,6 +327,12 @@ class WPCPM_Sponsor_Application {
 	 */
 	const QUEUE_MAX = 50;
 
+	/**
+	 * How far the queue card counts what is waiting (Scan release 2, SPA-06): past it the card says "more than", as the
+	 * institution queue's count does, so a flood on the form is never counted row by row on every load.
+	 */
+	const COUNT_MAX = 200;
+
 	/**
 	 * The daily retention run, which deletes what the three application settings say to.
 	 *
@@ -2823,13 +2829,21 @@ class WPCPM_Sponsor_Application {
 			return false;
 		}
 
-		foreach ( self::applications( array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO ) ) as $application ) {
-			if ( '' !== $hash && (string) get_post_meta( $application->ID, self::META_EMAIL, true ) === $hash ) {
-				return true;
-			}
+		$open = array( self::STATE_NEW, self::STATE_HELD, self::STATE_INFO );
 
-			if ( '' !== $key && trim( mb_strtolower( self::name_of( self::fields_of( $application ) ) ) ) === $key ) {
-				return true;
+		// The address is asked of the database, one row at most, as a student's registration asks by its hash (Scan
+		// release 2, FORM-21): a flood of open applications costs a sender nothing.
+		if ( '' !== $hash && array() !== self::open_with_email( $open, $hash ) ) {
+			return true;
+		}
+
+		// The name sits inside the stored answers, which no query can compare, so it is compared on the open
+		// applications the queue card shows, the oldest QUEUE_MAX: the duplicate a manager can see beside it.
+		if ( '' !== $key ) {
+			foreach ( self::applications( $open, self::QUEUE_MAX ) as $application ) {
+				if ( trim( mb_strtolower( self::name_of( self::fields_of( $application ) ) ) ) === $key ) {
+					return true;
+				}
 			}
 		}
 
@@ -2918,15 +2932,50 @@ class WPCPM_Sponsor_Application {
 	}
 
 	/**
-	 * Every application in one of the given states, oldest first.
+	 * The open application with this hashed address, as an ID, or none: one row at most.
+	 *
+	 * @param array  $states The open states.
+	 * @param string $hash   `wp_hash()` of the lowercased address.
+	 * @return int[]
+	 */
+	private static function open_with_email( array $states, $hash ) {
+		return array_map(
+			'intval',
+			(array) get_posts(
+				array(
+					'post_type'   => self::POST_TYPE,
+					'post_status' => 'private',
+					'numberposts' => 1,
+					'fields'      => 'ids',
+					'meta_query'  => array(
+						array(
+							'key'     => self::META_STATE,
+							'value'   => $states,
+							'compare' => 'IN',
+						),
+						array(
+							'key'     => self::META_EMAIL,
+							'value'   => (string) $hash,
+							'compare' => '=',
+						),
+					),
+				)
+			)
+		);
+	}
+
+	/**
+	 * The applications in one of the given states, oldest first, as many as the limit allows (Scan release 2, SPA-06),
+	 * the institution queue's own reading.
 	 *
 	 * @param array $states States to include.
+	 * @param int   $limit  Most rows to read, or 0 for every one of them.
 	 * @return WP_Post[]
 	 */
-	public static function applications( $states ) {
+	public static function applications( $states, $limit = 0 ) {
 		$found = array();
 
-		foreach ( self::query( $states, 'all' ) as $post ) {
+		foreach ( self::query( $states, 'all', (int) $limit ) as $post ) {
 			if ( $post instanceof WP_Post ) {
 				$found[] = $post;
 			}
@@ -4320,10 +4369,12 @@ class WPCPM_Sponsor_Application {
 			return;
 		}
 
-		$place  = array_search( (int) $post->ID, array_map( 'intval', (array) self::query( self::open_states(), 'ids' ) ), true );
+		// Read off the card's own window, never every open id (Scan release 2, SPA-06): an open application outside the
+		// oldest LIMIT is past it; one in a state no decision writes is in neither.
 		$window = (int) WPCPM_Administrators_Cards::LIMIT;
+		$place  = array_search( (int) $post->ID, array_map( 'intval', (array) self::query( self::open_states(), 'ids', $window ) ), true );
 
-		if ( false !== $place && $place >= $window ) {
+		if ( false === $place && in_array( $state, self::open_states(), true ) ) {
 			printf(
 				'<p>%s</p>',
 				esc_html(
@@ -4565,7 +4616,7 @@ class WPCPM_Sponsor_Application {
 	public static function queue_facts( $limit = self::QUEUE_MAX ) {
 		$rows = array();
 
-		foreach ( array_slice( self::applications( self::open_states() ), 0, max( 1, (int) $limit ) ) as $post ) {
+		foreach ( self::applications( self::open_states(), max( 1, (int) $limit ) ) as $post ) {
 			$fields  = self::fields_of( $post );
 			$email   = self::email_of( $fields );
 			$signals = self::signals_of( $post );
@@ -4625,22 +4676,36 @@ class WPCPM_Sponsor_Application {
 	 * @param string $screen_url The Sponsors screen's URL, which the Open links carry.
 	 */
 	public static function render_queue( $screen_url ) {
-		$open    = self::applications( self::open_states() );
-		$waiting = count( $open );
-		$rows    = array_slice( $open, 0, self::QUEUE_MAX );
+		// The rows drawn as posts, and the count as IDs that stop past COUNT_MAX (Scan release 2, SPA-06).
+		$rows    = self::applications( self::open_states(), self::QUEUE_MAX );
+		$waiting = self::pending_count( self::COUNT_MAX + 1 );
+		$beyond  = $waiting > self::COUNT_MAX;
 
 		echo '<div class="wpcpm-card" id="wpcpm-sponsor-applications">';
 		printf(
 			'<h2>%1$s <span class="wpcpm-count">%2$s</span></h2>',
 			esc_html__( 'Sponsor applications', 'wpcredits-program-manager' ),
-			esc_html( number_format_i18n( $waiting ) )
+			/* translators: %s: the largest number the queue counts to. */
+			esc_html( $beyond ? sprintf( __( '%s+', 'wpcredits-program-manager' ), number_format_i18n( self::COUNT_MAX ) ) : number_format_i18n( $waiting ) )
 		);
 		echo '<p class="description">' . esc_html__( 'Companies that applied through the form on the site, oldest first. Open one to read its answers, its logo files and what the site already holds. Applications are decided on the Administrator Dashboard, and one past the oldest it lists is decided here; approving creates the sponsor record, the account, the category, the logo record and the first offer in one press.', 'wpcredits-program-manager' ) . '</p>';
 
 		if ( empty( $rows ) ) {
 			echo '<p>' . esc_html__( 'Nothing is waiting. New applications appear here.', 'wpcredits-program-manager' ) . '</p>';
 		} else {
-			if ( count( $rows ) < $waiting ) {
+			if ( $beyond ) {
+				printf(
+					'<p class="description">%s</p>',
+					esc_html(
+						sprintf(
+							/* translators: 1: how many rows are drawn, 2: the largest number the queue counts to. */
+							__( 'Showing the oldest %1$s of more than %2$s. The list stops there so that a burst of applications cannot make this screen too slow to open; as these are decided on the Administrator Dashboard, the next of them take their place.', 'wpcredits-program-manager' ),
+							number_format_i18n( count( $rows ) ),
+							number_format_i18n( self::COUNT_MAX )
+						)
+					)
+				);
+			} elseif ( count( $rows ) < $waiting ) {
 				printf(
 					'<p class="description">%s</p>',
 					esc_html(
```

- [ ] **Step 4: Run them to verify they pass**

```text
$ php bin/test-sponsor-application.php | tail -1
ALL PASS (419 checks)
$ php bin/test-institution-application.php | tail -1
ALL PASS
$ php bin/test-sponsors-screen.php | tail -1
ALL PASS (535 checks)
$ php bin/test-institutions-screen.php | tail -1
ALL PASS
$ php bin/test-administrators-dashboard.php | tail -1
ALL PASS (571 checks)
```

- [ ] **Step 5: The checks every task ends with, and commit**

```bash
git add includes/modules/class-wpcpm-sponsor-application.php includes/modules/class-wpcpm-institution-application.php bin/test-sponsor-application.php bin/test-institution-application.php
git commit -m "Scan release 2: the sponsor queue reads what it shows and counts to a ceiling, and both application forms check the address without reading every open application" -m "<the Co-Authored-By trailer your session names for your model>"
```

---

### Task 9: The guides

A census of `docs/sections/*.md` for every statement Tasks 1 to 8 make false, found by reading (the searches for each task's words, then the sections around them). Proved in the planning session by reading only; no guide is changed in the scratch branch. Free sections are corrected here, each new paragraph opening "Since 1.123.NNN"; then `php bin/build-docs.php` twice (the second run changes nothing), `php bin/test-handbook.php`, `php bin/check-references.php`, `php bin/check-spelling.php` and the dash grep.

| Section (free) | Today | After |
| --- | --- | --- |
| `11-student-booking.md:24` | "Times are shown in your own timezone, and in your mentor's on their side. Neither of you has to do the arithmetic." | "Times are shown in the timezone named above them, and in your mentor's on their side. Until you save one, it is the site's; if your device is set to another, the page says so and offers **Show times in** your device's zone with one press." |
| `50-institution-dashboard.md:85` | "The file must be a PDF without a password." | "The file must be a PDF that opens without a password. One protected only against changes, as a signed PDF often is, is taken, and the Administrator reviewing it is told the check could not read inside it." |
| `30-admin-wpadmin.md:585` | "**Ask the students** writes to the semester's students who gave feedback and have not said if it may be used. Nobody is asked twice in 30 days." | the same, then: "Since 1.123.NNN it first asks whether to go on, with how many students it writes to." |
| `64-admin-steps-sponsors.md:116` | "To end an agreement, write why in the box and press **Take it out of force**." | the same, then: "It asks first, naming the company and how many of its accounts get your note." |
| `64-admin-steps-sponsors.md:72` | "Find the sponsor. Its row says **Ready** when it can get an account." | "Find the sponsor. Its row says **Ready** when it can get an account, and, when an account already uses its address, that this account will be attached and can then open the Sponsor Dashboard." |
| `30-admin-wpadmin.md:784` | "The columns: **Sponsor**, **Offer** ..., **Warns at** and **Last day**." | the same, then: "A shared offer has no codes, so its **Available**, **Claimed**, **Void** and **Warns at** are left empty." |
| `30-admin-wpadmin.md:488` | "| *possible duplicate* | Another application in the queue names the same institution or address. Nothing is merged. |" | "| *possible duplicate* | Another open application has the same address, or one of the 50 oldest names the same institution. Nothing is merged. |" |
| `30-admin-wpadmin.md:688` | "| *possible duplicate* | Another one in the queue names the same company or address |" | "| *possible duplicate* | Another open one has the same address, or one of the 50 oldest names the same company |" |
| `30-admin-wpadmin.md:787` | "A sponsor with an account and no offer gets **Create the first offer for** and its name. It makes a draft." | "Under **Sponsors with no offer yet**, a sponsor with an account and no offer gets **Create the first offer for** and its name. It makes a draft." |

Lines in taken sections go to "Lines for the other release" below.

- [ ] **Commit:** `Scan release 2: the guides say what asks first, which time zone the calendar shows and which PDFs are taken`.

---

### Task 10: Try it on the Docker copy, and the pictures (the controller's)

Run when the copy is free (`docker-copy-is-shared`: check no other session's trial is on it first). Snapshot the copy, install the branch's build as the release script's `--site local` deploy does, run the accessibility gate (`~/Projects/wpcredits-release/a11y/`) before and after, and capture each visible change at 1280 and 390 wide, today and after. The copy sends no mail; read its mail log.

- [ ] **Scripts off** (the browser's setting), as an Administrator on the Sponsors screen: **Delete for good** on a rejected application, **Void** on a claim, **Remove** on an account, **Take it out of force**, **Remove the PDF** on a report: each draws "Check before you go on" with its question, one button and the link back; the link back changes nothing; the button does the act, once. On the Administrator Dashboard: **Cancel the event**, **Cancel with a note**. **Return with a note** with scripts off: the panel is printed open; an empty note is refused with nothing sent; a note returns the event at once, with no question page.
- [ ] **Scripts on**: each of those asks in the browser; a No does nothing; a yes acts with no second question.
- [ ] **A stale tab**: open the Sponsors screen, wait out the nonce (or log out and in), press **Remove** with scripts off: WordPress's own "The link you followed has expired." and no question page.
- [ ] **Student Report Card, call calendar**, as a student with no saved zone, the browser's zone set to another than the site's: the select names the site's zone; the hint names both; **Show times in <device zone>** reloads with every time in it and the select on it. A student with a saved zone: no hint. Scripts off: no hint, as today.
- [ ] **Institution Dashboard, agreement upload**: the fixtures `owner-rc4-128.pdf` (taken, flagged for the reviewer), `user-aes-128.pdf` (refused, password sentence), and a hand-made file with `/Encrypt 9 0 R` and no such object (refused, the new sentence); the same three on the Sponsor Dashboard's agreement and a Sponsor Report's attachment. **Withdraw it** with scripts off asks first.
- [ ] **Institution Dashboard, semester report**, as an Administrator: type in a section, press **Approve this report** (scripts on: the browser's question names the institution, the semester and the accounts; scripts off: the page): the typing is saved and the report approved. In two tabs: save in one, approve with scripts off in the other and press the page's button: refused as stale, the typing kept, not approved. `Institutions > Semester reports`: **Ask the students** is core's button and asks with its count; **Draft any semester**'s select reads its label to VoiceOver.
- [ ] **Need help?**: VoiceOver reads "Your question" on the box.
- [ ] **Sponsors screen, names** (VoiceOver): on Accounts, No account, a ready row whose address has an account reads the longer Ready line, and **Create account** reads "Create account for" and the sponsor; **Attach account**'s box shows **Email address**; the queue tab's **Open on the Administrator Dashboard** links read each item's title; on Agreements, **Take it out of force** and **Record it as on file** read the sponsor's name; on the Institutions screen's members block, **Remove** and **Re-add** read the member's name. On Offers and codes: **Sponsors with no offer yet** above the seed buttons; a shared offer's four count cells empty.
- [ ] **Sponsor Dashboard** (VoiceOver), as a sponsor: each offer's buttons read the offer's title; **I would like to sponsor this mentor** reads the mentor's name, and the photo is not read. As an Administrator on the Administrator Dashboard, a waiting post's **Publish** reads its title. With the page's language set to a right-to-left one (Arabic or Hebrew in the browser's own tools), a message's colored edge sits on the right, where its lines start, and a folded card's action on the left, where they end.
- [ ] **The sponsor application form** (VoiceOver), with the tiers on: the level question is read as a group of six radios with its hint; sent with a bad level, the summary's link lands on the group; **Company logo** is read as a group of the two file boxes.
- [ ] **The sponsor queue past its window** (seed 60 open applications on the copy, then remove them): the card shows the oldest 50 and "Showing the oldest 50 of 60"; an application past the dashboard card's 40 opened is decided on the screen; a second application from one address is flagged as a duplicate.
- [ ] **Pictures, today and after, 1280 and 390:** the call calendar's zone row with the hint open; the semester report's editor foot (Save and Approve) and its actions without the Decide row; the Semester reports tab's row with **Ask the students**; the Draft any semester picker; the question page (one capture per surface, wp-admin and dashboard); the Sponsors screen's Accounts tab members with the **Attach account** box and its label; the Offers and codes tab's **Sponsors with no offer yet** heading and a shared offer's row with its empty cells; and the Offers tab's claimants. The sponsor form's groups look the same and need no picture. Put the copy back from the snapshot and say what the mail log held.

---

### Task 11: Release, only on the owner's yes

As release 1's Task 16, with these differences.

- [ ] **Step 1: The number and the other release.** Read the next free number on the day (main's version and the live site's: `ssh wpcredits-dashboard 'wp plugin get wpcredits-program-manager --field=version'`). Message the other release's controller (the students' and mentors' move) before the merge to main and before any `release.py` run, naming the three files this task changes in their hold: the loader (the version only; this plan adds no `require_once`, ruling 1), `readme.txt` and the `.pot`.
- [ ] **Step 2: The version, the changelog and the template.** The plugin header's `Version:` and `define( 'WPCPM_VERSION', ... )`, `readme.txt`'s `Stable tag:`, to `1.123.NNN`; above the previous entry in `readme.txt`:

```text
= 1.123.NNN =

Scan release 2, part one.

* A press that cannot be taken back asks first even with scripts off: a page names what it acts on and whom it reaches, with one button that does it and a way back. Deleting a sponsor application, withdrawing an uploaded agreement, canceling an event, removing a sponsor report's PDF, voiding a claim and removing a sponsor's account each ask.
* The semester report's Approve saves what the editor holds before it approves, and asks first, naming the institution, the semester and how many accounts are emailed. Ask the students asks too, with how many it writes to.
* The call calendar names the time zone its times are in, and offers the device's zone with one press.
* A signed or edit-restricted PDF that opens without a password is accepted, with a note for the reviewer; one that needs a password, or whose protection cannot be checked, is refused in words true for it.
* On the Sponsors screen, Take it out of force asks first, naming the company and how many of its accounts get the note. Void, Remove, Take it out of force, Record it as on file and each queue's Open on the Administrator Dashboard name what they act on for a screen reader, and so do Remove and Re-add on the Institutions screen. The No account view says when an address already has an account, which Create account then attaches; the Attach account box shows its label, the seed buttons have a heading, and a shared offer's counts are left empty.
* On the Sponsor Dashboard, each offer's buttons, each waiting post's and the mentor tiles' name their item for a screen reader, a mentor's photo no longer repeats the name beside it, and a message's edge and a card's action follow the writing direction. The sponsor application form's level choices and logo files are named groups. The Need help? question box has a label.
* The sponsor applications queue reads only the rows it shows and counts to 200, and the sponsor and institution application forms check for a second application from one address without reading every open application.
```

(Drop the line of any of Tasks 6 to 8 the owner strikes.) Then `bash bin/make-pot.sh`, the checks every task ends with, and:

```bash
git add wpcredits-program-manager.php readme.txt languages/wpcredits-program-manager.pot
git commit -m "Scan release 2: version 1.123.NNN and its changelog" -m "<the Co-Authored-By trailer your session names for your model>"
```

- [ ] **Step 3: Main holds the branch**, on the owner's yes, after the message of step 1 is answered.
- [ ] **Step 4: Check, build and scan** (`python3 release.py check plugin`, `build plugin`, `scan plugin`), each `PASSED`; read check's watch report of others' changes to the public repository.
- [ ] **Step 5: The mirror's message and its dry run**, then the owner's yes; **mirror, then deploy**, each on the owner's yes; **the vault and the memory notes**.

---

## What this plan leaves out

Every finding of the brief's part one is placed above or here, each with its reason.

- **The wp-admin phone reflow, change 7** (ADM-18, SPA-08, BRW-01, INS-24, SET-24, ADM-16, SET-30, ADM-25): waits for the owner's answer on which screens leave wp-admin.
- **SPA-07, SPA-09, SPA-10**: polish of a wp-admin screen that is to leave.
- **Every finding in a taken file**, for part two, planned after 28 December and re-checked then: ADM-04, ADM-07, INS-11 (Create account on the Institutions screen), CARD-11, CARD-18, SET-14, SET-34, IDB-03 (graduating or withdrawing a student), INS-29 (Revoke's button and the institution application's Delete for good), CARD-12 (the Mentor Report Card's and the Student Report Card's buttons; the call calendar's Cancel too, left with its card), CARD-15, CARD-27, BRW-05, BRW-02, SET-09, IDB-04, IDB-19, SET-25, SET-27, ADM-23, BRW-06, CARD-16, SET-06, BRW-04 (its Settings and Institutions parts), CARD-17, SET-11, ADM-10, ADM-15, INS-19, INS-20, INS-21, INS-22, SDB-14, SDB-15, CARD-19, CARD-26, SET-26, SET-29, FORM-21 (the mentor form), IDB-20, IDB-36, SET-07, CARD-03, CARD-25.
- **SET-05**: its suite is taken. **FORM-19**: all five forms change together, in part two.
- **SDB-22** (what the public sponsors feed lists) and **FORM-22** (one or two hours for a mentor applicant): the owner's calls.
- **SDB-11, IDB-04, CARD-15** (headings and links inside a summary): want a screen reader session first, and the shared parts are taken.
- **SPA-14, Create account's question**, for part two: once `bin/test-handlers.php` is free (it presses `handle_provision` without the mark and expects "handle_provision, posted, comes back to the Accounts tab"), the question is one call to `ask_first()` in `handle_provision()`, and the existing link works through the question page, which posts the address's fields again; a form per row now would be machinery on a wp-admin screen that is to leave (ruling 9).
- **Dropped for the fence:** a count or a name in the browser's question on **Cancel the event** (`bin/test-administrators-dashboard.php`, taken: "an event waits: the card is byte for byte 1.123.92's"); **Draft a report**'s name for a screen reader (`bin/test-administrators-dashboard.php`, taken: "off, and on the Sponsors screen's Reports tab (off in this release), the draft form is today's, byte for byte, the dashboard's and the screen's own", ruling 11); a class of its own for the question (`bin/test-roles.php` and `uninstall.php`, taken: ruling 1).
- **SDB-33** (the Posts card reads its posts several times a request, and the Sponsor Dashboard's strip with it), for part two: a memo that lives for the request goes stale when a post changes in the same process, and clearing it needs hooks on post and meta writes in `init()` (ruling 15, accepted by the controller on 3 December 2026).

## Lines for the other release

Statements in taken guide sections that this plan makes false. The other release corrects them in its sections; the controller hands this list over with the message of Task 11, step 1.

| Section (taken) | Today | It should become |
| --- | --- | --- |
| `docs/sections/61-admin-steps-institutions.md:667` | "5. Press **Approve this report**." | "5. Press **Approve this report**. It saves what the boxes hold first, then asks whether to approve, naming the institution, the semester and how many of its accounts are emailed." |
| `docs/sections/61-admin-steps-institutions.md`, the semester report steps around `:659-668` | (no step names the question for **Ask the students**) | where **Ask the students** is named: "It asks first, with how many students it writes to." |
| `docs/sections/34-admin-operations.md:840` | "| *possible duplicate* | Another open application names the same company or address. Nothing is merged. |" | "| *possible duplicate* | Another open application has the same address, or one of the 50 oldest names the same company. Nothing is merged. |" |
| `docs/sections/34-admin-operations.md:896` | "For a sponsor with an account and no offer, the tab has **Create the first offer for** and its name." | "For a sponsor with an account and no offer, the tab has **Create the first offer for** and its name, under **Sponsors with no offer yet**." |

No other taken section names a press this plan changes (searched: `10-*`, `31-*`, `34-*`, `51-*`, `62-*`, `63-*` for each press's name and for "password", "timezone", "PDF", "first offer", "Attach account" and "possible duplicate").

## The scratch branch at the end

`plan-scan-r2` at `f7a2fcf5` (Tasks 1 to 8 as proved, the standards' pass, the controller's rulings applied, and the fix round of 3 December: F1 to F9), the checks every task ends with, as run:

```text
battery done
240 classes, 29932 references checked, 124 form handlers scanned - all resolve
244 PHP files, 11 blocks, 4 track seeds, 35 fixture and tooling files, the guides and the readme: US English throughout.
930 annotations, 3 dead.
172 warnings, no errors.
ALL PASS
```

The three dead annotations are main's own, in taken files. The 124 form handlers against main's 123 are `handle_approve()`'s own `check_admin_referer()` (Task 4), no new handler. The temp-litter check, run at `78fa5ed9` (the code of this head but the walk's loop), named only `wpcpm-people-file-*` entries, the people suites' (taken), as before; run it again, as its header says, before reading anything into them. The plan's own commit follows this head.

## As built: the fix pass after the review

4 December 2026. The release branch holds this plan's code blocks and, after them, one fix pass that followed the review of the whole branch. Each fix has a check that failed before the change and passes after it. Where a block above and the branch differ, the branch is right, and this section says how.

- The question page (Task 1): `WPCPM_Request::ask_first()` takes one more argument, `keep`, a callable it calls once, just before the page is drawn. The link back is a fresh load of the page the press came from, so a handler whose form carries typing keeps it there, as it keeps it for a refusal. It is not called for a press that goes through or is refused.
- The question page's hidden fields (Task 1) are written by `repost_attr()`, which encodes every `&`. `esc_attr()` leaves an existing character reference alone, so a note typed as `R&amp;D` came back from the page as `R&D`.
- The question page's form (Task 1) carries a few inline lines that stop a second press while the first is on its way, and release the form when the page comes back from the browser's history. The page loads none of the plugin's scripts.
- Approve from the semester report's editor (Task 4) passes `keep`: the typing goes to the stash a refused save uses, marked `asked`, and the editor says "The words below are the ones you typed before you were asked about approving. They are not saved yet: save the report, or approve it, to keep them."
- Ask the students (Task 4): the press that sends takes a lock for the report's institution and semester (`ASK_LOCK`) before it reads whom to ask, and lets it go when it is done. A second yes while the first is still sending is told "These students are being asked right now. Nothing more was sent."
- `saved-not-approved` (Task 4), when the read gave a reason, says "Your changes were saved, but the report was not approved:" and then the reason. It used to be replaced by "That did not work" and the reason.
- Take it out of force (Task 6) and Cancel with a note (Task 5) pass `keep`: the note goes where a refused note goes (`WPCPM_Typed_Text::keep_box()`), so the link back finds it in its box. The yes posts the form again, which forgets it.
- The call calendar's hint (Task 2): the button holds its words in `data-wpcpm-words`, where the plan's block has `data-wpcpm-label`. `assets/js/forms.js` keeps a pressed button's label in `data-wpcpm-label` and writes it back when a page returns from the browser's cache, which left the button reading "Show times in %s".
- The sponsor form's level question (Task 7): `assets/css/application.css` names `.wpcpm-field > [role="radiogroup"] > label` in the rule for a field's own label. The six choices were the field's own labels before the group wrapped them, and they look as they did.
- The institutions' guide (Task 9): the upload step reads "One protected only against changes, as a signed PDF often is, is taken when the site can check that protection, and the Administrator reviewing it is told the check could not read inside it. When the site cannot check it, nothing is uploaded and the page asks for a copy saved without protection."

## As built: what the trial changed

4 December 2026, on the Docker copy with every person replaced by a pseudonym. The trial ran this plan's Task 10 with Playwright and the Mac's Chrome, scripts on and off, and found three things that were fixed on the branch, each with a check that failed first.

- The Draft any semester picker (Task 4): the Semester label and its select sit in a `wpcpm-admin-combo` wrapper, as the institution's field does. As a flex item of its own in the picker's row the label hung beside the select at the row's bottom.
- The call calendar's hint (Task 2): its button is the secondary one (`wpcpm-button wpcpm-button--secondary`), so the zone form keeps one primary button, and `assets/css/calendar.css` stacks the hint: the sentence, then the button under it from the same left edge, with a rule of its own for the hidden state.
- The semester report's editor (Task 4 and the fix pass): typing kept for the question page's link back is handed back once, to the page the link leads to, and only within ten minutes (`ASKED_FOR`). Kept until the next save, as a refused save's words are, it would have filled the editor on a later visit over what a colleague saved since.
- The same typing, after a second reader looked at the trial's fixes: it is kept with the moment its page was drawn, and the editor that hands it back says that moment in its form, so a save from there is still refused as stale when a colleague saved while the question was open. Words a refused save is holding stay the refused save's when the question is asked over them. The editor reads kept typing only where it draws its boxes, so a report a colleague approved in the meantime shows no sentence about words below.

One number moved and stands: at 390 wide the Semester reports tab in wp-admin scrolls sideways 240px, against 167px before, because the styled Ask the students button no longer breaks into two lines in its cell. The table already ran off a phone's screen, and wp-admin's phone layout is left out of this part.

## As built: revisions 2, 5 and 6 of the PDF check

4 December 2026. Ruling 8 left `/R 2`, `/R 5` and `/R 6` refused as unread until a writer that is not this plugin could prove them. The owner installed qpdf that day, and the branch reads all three.

- `WPCPM_Pdf_Check::OPEN_REVISIONS` is 2, 3, 4, 5 and 6. Revision 2 (RC4 with a 40-bit key, `/V 1`) takes its key from one MD5 and compares the whole user string (ISO 32000-1, algorithm 4). Revisions 5 and 6 (AES-256, `/V 5`, `/AESV3`) compare the user string's first 32 bytes with a hash of the empty password and the string's validation salt: one SHA-256 at revision 5, the hash of ISO 32000-2's algorithm 2.B at revision 6 (`hash_r6()`, at most 288 rounds on four kilobytes each). Revision 6 needs OpenSSL for its AES; on a host without it the file is unread, as before.
- Seven files written by qpdf 12.4.2 are in `bin/fixtures/pdf/`, with the script that wrote them (`make-protected-pdfs-qpdf.sh`): AES-256 at revisions 6 and 5 and RC4 with 40 bits at revision 2, each with an owner password only and with a user password too, and AES-128 at revision 4 with its metadata left unencrypted, the one branch of revision 4 that Apple's writers do not take.
- Beside the suite, the check was put against qpdf's own answer (`qpdf --requires-password`) on 520 files qpdf wrote at revisions 2 to 6. The two agreed on every file.
- A review of that code found nothing wrong in it and three gaps in its suite, closed the same day with four more of qpdf's files. No file sat on an edge of revision 6's stop rule, so a rule off by one passed: two files, picked out of 700 for where their hash stops, read wrong under each of four such rules, and the check agrees with qpdf on all 700. The forged user strings changed a first byte only, so a comparison of 16 bytes passed: they change a last byte too. A user string one byte short is refused as unread, where only one of 32 bytes was tried. Eight wrong copies of the check passed the suite as it was, and each fails one check now.
- One case is settled as a ruling. A file with a user password and no owner password, which qpdf writes at revisions 5 and 6 only when told it is insecure, opens in qpdf with no password, as its owner. The check tries the empty password as the user's alone and refuses the file as one that needs a password, because a reader that does the same would ask the Administrator for one. Two files pin that.
- What stays unread: a revision past 6, a handler that is not the standard one, a dictionary whose parts do not fit its revision, and a dictionary that cannot be found. The guide's sentence and the refusal's sentence stand as they are.

## After the plan

- **PDF revisions 5 and 6** (done on 4 December 2026, see "As built: revisions 2, 5 and 6 of the PDF check"; the line below is the plan as it stood) of the standard security handler (AES-256) stay refused, now with a sentence that is true for them, until a fixture from a writer that is not this plugin exists. No such writer is on this machine, and installing one is the owner's call.
- **Known and not pinned here:** with scripts off, a question page is a full page in wp-admin's die template on the front end too (the Institution Dashboard's Withdraw and the semester report's Approve); its look is WordPress's, its link back the page the press came from. A press whose form carries a file cannot be asked this way (the file is not posted again), and none of this plan's guarded presses carries one.
- **For the trial to watch:** a page left open from before the release posts the old Approve form (no editor fields): it asks, then approves as before, dropping typing as before; the release's own pages do not.
- **Found while planning, not changed here:** the dead-annotations count at main is already three over zero, in taken files.
- **The scratch branch** `plan-scan-r2` holds every proved code block of this plan in the commits each task names; an implementer may cherry-pick a task's commits onto the release branch and then run its steps, or type the diffs above.
