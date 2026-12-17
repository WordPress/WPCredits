# Students and mentors off Airtable, release 2: the steps of stream B, Tuesday 1 and Wednesday 2 December (B29, B1, B2, B3, B13, B4, B24, B25a, A37)

The frame's sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Short paths are the frame's (3.2) only where a sentence quotes the frame; every path below is written in full. "The frame" is `docs/plans/2026-11-27-students-and-mentors-release-2.md`; "the design" is `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md`; "R1" is `docs/plans/2026-11-27-students-and-mentors-release-1.md`; "the parts spec" is `docs/specs/2026-11-13-ui-shared-parts-design.md`. Every question this file first asked was ruled by the controller on 27 November; each ruling is written into its task, and "Rulings applied" at the end lists them.

The non-Latin names every task that stores or prints a name uses: "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子".

## Tuesday 1 December

#### Task B29 (stream B, 1 slot): the mentor record's writers

**Goal.** The site's own writers can make a mentor record, change its fields, make it active or inactive and erase it, each under a lock of the mentor's own, with a history row and an action (design 3.5, 3.7; frame 4.3, 4.4). A42a and B12b write through them.

**Files.** Change `includes/modules/class-wpcpm-mentor-records.php`, `bin/test-mentor-records.php`. Must not touch the loader or `uninstall.php` (the sweep prefix is handed over), `includes/modules/class-wpcpm-people-fill.php` (A56's) or `includes/modules/class-wpcpm-enrollments.php` (A's).

**Builds.** 4.3 exactly: `LOCK_PREFIX`, `with_lock()`, `insert()`, `patch()`, `set_state()`, `erase()`, all six here (`erase()` whole, by the controller's ruling). R1 4.5 and items 13, 14, 20, 107, 109, 122 stand: `fill()`, `remove()` and every reader are not changed.

- `with_lock( $key, $work )`: a key `WPCPM_People_Keys::is_mentor_key()` refuses is `wpcpm_mrec_key` before any lock (this plan's choice). The lock is `WPCPM_Lock::take( LOCK_PREFIX . $key, 30 )` (4.1: 30 seconds), let go in a `finally`, modeled on `WPCPM_Enrollments::with_lock()` (`includes/modules/class-wpcpm-enrollments.php:717`). Held by another: `wpcpm_mrec_locked` with 4.3's sentence, "Somebody else is changing this mentor's record. Try again in a minute." The lock is not re-entrant: no writer below is called from inside `$work` (said in the docblock).
- Order of checks in each writer, this plan's choice, modeled on `WPCPM_Enrollments::patch()` (`:762`): the actor (a whole number of zero or more, else `wpcpm_move_ground`, R1's sentence "That change is not yours to make."), the ground (`WPCPM_Institution_Audit::grounds()`, else `wpcpm_audit_ground`), the fields (refusals before the lock write nothing and take no lock), then the lock, then the record read again under it, then the writes, then one history row, then the lock let go, then the action.
- `insert( $fields, $actor, $ground, $source )`: `key` required, as given; `state` required, `active` or `inactive` (`wpcpm_mrec_state`); every other name must be in `FIELDS` (`wpcpm_mrec_field`); `source` given is ignored, as `fill()` ignores it (this plan's choice: the hash meta is the fill's own); `email` kept trimmed and lowercased, as `fill()` keeps it; `user_id` is `post_author`. Refusals under the lock: a key held by any record, removed ones included (`find_by_key( $key, true )`), or a half-written post of that title: `wpcpm_mrec_exists`, "This mentor key is already in use."; an account that holds a live record: `wpcpm_mrec_twice` "This account already has a mentor record." The writes follow `fill()`'s order (fields, then the key last, `includes/modules/class-wpcpm-mentor-records.php:472` to `503`), so a post cut short is answered by no reader. No `_wpcpm_mrec_source` row is written. Answer: the post ID. Country, languages and expertise are stored as names (R1 items 86, 122).
- `patch( $post_id, $changes, $actor, $ground )`: refuses `key`, `state`, `airtable` and `source` (`wpcpm_mrec_field`), an unknown field (`wpcpm_mrec_field`), an unknown or removed post (`wpcpm_mrec_unknown`). Under the lock it writes only the fields whose value changes, in `FIELDS` order, and answers field => `array( 'from', 'to' )`, `array()` when nothing changed (then no row, no action). A changed `user_id` is not a patch field: refused `wpcpm_mrec_field` (this plan's choice: an account moves only by the fill).
- `set_state( $key, $state, $args )`: `$args` `actor`, `ground`, `note` (trimmed, kept in the history row's data only, as `WPCPM_Enrollment_States::move()` keeps it, `includes/modules/class-wpcpm-enrollment-states.php:521`). A state other than the two: `wpcpm_mrec_state`. To the state held: true, nothing written, no row, no action. An unknown or removed key: `wpcpm_mrec_unknown`.
- `insert()`'s `$source`: any non-empty string of `[a-z_]+`, else `system`, stored in the history row's `made`; A42a passes `activation`.
- `erase( $post_id, $actor )`: name "Erased"; `email`, `profile`, `help_desk` become `''`; `answers` and `sponsorship` become `array()` (a company's name beside a country can point at one mentor); keeps the key, the state, the country, `since`, `languages`, `expertise`, `hours`, `application` and `airtable`. Answers the field names blanked. Ground `manager` when the actor is above 0, else `system` (this plan's choice, as the fill's `remove_mentor()` picks it).
- **The history row** of each writer: one `WPCPM_Institution_Audit::record_mentor_rec()` row (`includes/modules/class-wpcpm-institution-audit.php:446`), kind `mentor_rec_changed`, `mentor_rec` and `subject` the key, written while the lock is held. Its data: `from` and `to` for `state`, `hours`, `application` and `since`; `array( 'changed' => true )` for `name`, `email`, `profile`, `country`, `languages`, `expertise`, `sponsorship`, `answers`, `help_desk`. Its message, in R1 item 52's form: `insert()` "Made on the site." with data `array( 'made' => $source )`; `patch()` "%s changed." per field written, with the words "Name", "Email address", "WordPress.org profile", "Country", "Languages", "Expertise", "Sponsorship", "Available hours per week", "Application answers", "Application", "Help desk link", "Since"; `set_state()` "Moved from %1$s to %2$s." with "Active" and "Inactive" (design 9.4's tags); `erase()` "Erased." with data `array( 'erased' => true )`. When the log refuses the row, what the writer wrote is put back, as `WPCPM_Enrollments::write_changes()` and `put_back()` do (`:1584`, `:1642`), the answer is `wpcpm_mrec_write` with the existing sentence "The mentor record could not be written. Try again in a while.", and no action fires (R1 item 47). A new record whose row is refused is left with no key meta, to be taken up by its title, as `fill()` leaves a half-written post.
- **The action** `wpcpm_mentor_rec_changed( $key, $changes, $actor )` (4.1), once, after the lock is let go: `$changes` field => `array( 'from', 'to' )` of what was written; `insert()` carries `'made' => array( 'from' => false, 'to' => true )`; `set_state()` carries `state`; `erase()` carries each field blanked.

**Tests first** (`bin/test-mentor-records.php`, extended; the lock on `bin/stubs/options-lock-wpdb.php` with `includes/class-wpcpm-lock.php`, the real `includes/modules/class-wpcpm-institution-audit.php`, and a log that refuses a row by `$GLOBALS['insert_fails_type'] = 'wpcpm_audit_entry'`, all as `bin/test-enrollments.php` stands them in, lines 237 to 246 and 603 to 608; `do_action()` recorded with its arguments):

- `WPCPM_Mentor_Records::LOCK_PREFIX` is the string `wpcpm_mrec_`, compared exactly.
- `with_lock( 'mntSITE00000000A1', $work )` answers what `$work` returns; while a row `wpcpm_mrec_mntSITE00000000A1` is held by another token it answers `wpcpm_mrec_locked` with "Somebody else is changing this mentor's record. Try again in a minute." and never runs `$work`; a `$work` that throws lets the lock go (no row left) and the exception reaches the caller; the row is taken with autoload `off` and a time 30 seconds on (the stub's statement read).
- `insert()` of `mntSITE00000000A1`, user 41, `active`, name "Źdźbło Łąkowe", email " Ada@Example.ORG ": answers an integer; the post is private, author 41, title the key; meta holds every field given, the email `ada@example.org`, no `_wpcpm_mrec_source` row; one `mentor_rec_changed` row keyed `mntSITE00000000A1`; one `do_action( 'wpcpm_mentor_rec_changed', 'mntSITE00000000A1', array( 'made' => array( 'from' => false, 'to' => true ) ), 7 )` for actor 7, recorded after the lock row is gone.
- The four other names come back byte for byte through `get()` and `all()`: "Pădure Înaltă", "الواحة الخضراء", "架空 花子", and a name holding a backslash.
- `insert()` refuses, writing nothing (no post, no meta, no row, no action): a malformed key (`wpcpm_mrec_key`), state `paused` (`wpcpm_mrec_state`), field `colour` (`wpcpm_mrec_field`), a key already held by a live record and by a removed one (`wpcpm_mrec_exists`), user 41 again under `mntSITE00000000A2` (`wpcpm_mrec_twice`, "This account already has a mentor record."), actor `-1` (`wpcpm_move_ground`), ground `nobody` (`wpcpm_audit_ground`); user 41 after its record was removed takes a new record (R1 item 14).
- `patch()` of hours 3 to 5 and country "Polska": answers `array( 'country' => array( 'from' => ..., 'to' => 'Polska' ), 'hours' => array( 'from' => '3', 'to' => 5 ) )` in `FIELDS` order; one row; one action with those changes; a second identical patch answers `array()`, no row, no action.
- `patch()` refuses `key`, `state`, `airtable`, `source` and `user_id` with `wpcpm_mrec_field` and writes nothing; an unknown post and a removed record: `wpcpm_mrec_unknown`.
- `set_state( key, 'inactive', array( 'actor' => 7, 'ground' => 'manager', 'note' => '  Away until March  ' ) )`: true; the state meta `inactive`; one row whose data holds `note` "Away until March"; one action with `array( 'state' => array( 'from' => 'active', 'to' => 'inactive' ) )`. `set_state()` to `inactive` again: true, no write, no row, no action.
- `erase()` of a record holding every field: answers `array( 'name', 'email', 'profile', 'sponsorship', 'answers', 'help_desk' )` in `FIELDS` order; the name reads "Erased", `sponsorship` and `answers` read `array()`; the key, the state, the country, `since`, `languages`, `expertise`, `hours`, `application`, `airtable` read as before; one row, message "Erased.", data `array( 'erased' => true )`; one action.
- The history data: a patch of `hours` keeps `array( 'from' => '3', 'to' => 5 )`; a patch of `name` keeps `array( 'changed' => true )`; its message is "Name changed."; `set_state()`'s message is "Moved from Active to Inactive."; `insert()`'s is "Made on the site." with data `array( 'made' => 'activation' )` for `$source` `activation`, and `made` `system` for `$source` '' and for `Bad Source`.
- The log refuses the row, for each of `insert()`, `patch()`, `set_state()`, `erase()`: the answer is `wpcpm_mrec_write` with "The mentor record could not be written. Try again in a while."; every meta row and the author read as before (a new record: no reader answers it, `find_by_key()` 0); no action; the lock row is gone.
- Two writers at once (review focus 11): with the lock row of a key held, `patch()`, `set_state()` and `erase()` of that key each answer `wpcpm_mrec_locked` and write nothing.
- No history row holds a personal value (review focus 9): after a patch of name, email, profile, answers and help desk, and after `erase()`, the row's data and message hold none of the values written or blanked (the suite's markers searched for).
- `fill()` and `remove()` are unchanged: the source check at the suite's lines 926 to 954 is narrowed to the bodies of `fill()` and `remove()` (read off the file with `token_get_all()`): neither names `WPCPM_Lock`, `WPCPM_Institution_Audit` or `do_action`; the check "no action is fired and no history row is written" of `fill()` (line 870) stands unchanged.
- Off: no file under `includes/` but this class calls `WPCPM_Mentor_Records::insert(`, `::patch(`, `::set_state(` or `::erase(` (a source check, its list to be widened by A42a, B8a and B12b, each naming itself).

**Mutations.** Write with no history row (the refused-row and one-row checks). Let two records share an account (`wpcpm_mrec_twice`). Let `patch()` change the state (the `state` refusal). Change `LOCK_PREFIX` (the exact-string check). Fire the action inside the lock (the "lock row gone" check). Keep a mentor's name in a row's data (the personal-value check). Keep `sponsorship` through `erase()` (the `erase()` check).

**Keep working.** `bin/test-people-fill.php`, `bin/test-people-views.php`, `bin/test-people-reader.php`, `bin/test-people-parity.php`, `bin/test-institution-history.php`, and the battery (`bin/test-roles.php` may fail only on stream B's new files).

**Hands to.** A42a (`insert()`, M2), B12b (`patch()`, `set_state()`), B8a (calls `erase()`; its entry's change of `includes/modules/class-wpcpm-mentor-records.php` is dropped by the controller's ruling), A43b (the action). REPORT for A: the narrowed pin of `bin/test-mentor-records.php` (lines 926 to 954), named in the report; the sweep prefix `WPCPM_Mentor_Records::LOCK_PREFIX` for `uninstall.php`'s list at line 425 (M2). No require changes: the file is required already. Changelog: none (nothing a person meets).

**Size:** 1 slot. **Commit:** `People R2: the mentor record has writers of its own, each under the mentor's lock and in the history`.

#### Task B1 (stream B, 1 slot): `WPCPM_UI::filter()`

**Goal.** A screen can draw the filter with counts and the bar it sits in, from the shared parts (parts spec 2.9, 3.3), so the Students view (A48a) and the Mentors view (B11) draw theirs.

**Files.** Change `includes/class-wpcpm-ui.php`, `assets/css/parts.css`; create `bin/test-ui-filter-search.php`. Must not touch any screen (no caller yet).

**Builds.** 4.17's `WPCPM_UI::filter( array $args ): string`, to the parts spec 2.9 and 3.3 word for word: `label` (the group's name for a screen reader, "Show"), `items` (each `key`, `label`, `count`, `href` for a link or none for an in-place button, `current`). `in_place` is left out: the argument is read as false, and the docblock says the in-place filter is the Agreements tab's, with its script, since `assets/js/parts.js` holds none today (the controller's ruling). No new PHP method. This plan's choices, inside the task:

- The markup: `<div class="wpcpm-ui-filter" role="group" aria-label="<label>">`, then per item an `a` (with `href`) carrying `wpcpm-ui-filter__item`, the current one `wpcpm-ui-filter__item--current` and `aria-current="page"`; the words, then the count chip `<span class="wpcpm-ui-count">` holding `number_format_i18n( $count )`. An item with no `href` is drawn as a `span` with the same classes (the docblock says a filter of links gives every item an `href`). Everything escaped; `key` printed as `data-wpcpm-filter="<key>"`.
- The styles in `assets/css/parts.css`, values from 2.9 and 2.2: items 4px apart, left-aligned, no pipes; each 500 13px/20px Blueberry, min-height 32px, padding 5px 10px, a transparent 1px border, 2px corners, underlined on hover; the current one `#eff2ff` fill, `#c7d1ff` border, ink words, 600; the count chip `#f6f6f6` fill, 1px `#e6e6e6` border, fully round, 12px 500, 20px high, min-width 20px, padding 0 6px, 8px after its label. In wp-admin `font-family: inherit` (3.1).
- The bar (2.9): filter and search on one row, the search at the right, bottoms aligned, gap 12px 24px, 16px above and 12px under; the filter keeps to one line and the search goes under it when both do not fit; a filter wider than the bar wraps on its own lines; at 782px and under (wp-admin) and 600px and under (front end) the search is under the filter at full width. Its wrapper is `div.wpcpm-ui-bar`, which a caller prints around the two (the docblocks of `filter()` and `search()` say so, for A48a and B11).

**Tests first** (`bin/test-ui-filter-search.php`, new, its stand-ins copied from `bin/test-ui-parts.php`'s lines 40 to 60, `number_format_i18n()` stood in with a thousands comma):

- Three items, the second current, counts 3, 1250, 0: one `div.wpcpm-ui-filter` with `role="group"` and `aria-label="Show"`; three links in the given order, each `href` escaped; only the second carries `wpcpm-ui-filter__item--current` and `aria-current="page"`; the chips read `3`, `1,250`, `0`.
- No `|` character anywhere in the markup.
- An item with no `href`: a `span.wpcpm-ui-filter__item`, its words and its chip.
- A label "<b>" and an `href` holding `"` come out as entities; a label "Źdźbło Łąkowe" and one "الواحة الخضراء" come out byte for byte inside their links.
- No item current: no `aria-current` anywhere.
- `parts.css`: every rule this task adds has a selector that starts with `.wpcpm-ui-filter`, `.wpcpm-ui-count` or `.wpcpm-ui-bar` (read off the file between two marker comments the task writes); none sets `!important`.
- The layout harness: the bar drawn with seven items (the Students view's seven words of design 9.4, "Current", "Waiting for a decision", "Paused", "Pending graduation", "Graduated", "Left", "All", counts 1250, 14, 3, 7, 210, 96, 1580) is kept with `wpcpm_layout_keep( 'Filter: seven items', $html, 'administrator' )`, and the same filter inside a `div.wpcpm-ui-bar` beside a stand-in search block of 320px as `Bar: seven items`; `node bin/ui/layout/run.mjs` reports no fault for either at every width of `WIDTHS`.
- `filter()` with `'in_place' => true` draws the same links as without it (the argument is not read).
- Off: `bin/test-ui-parts.php` passes unchanged (no existing part's markup changes).

**Mutations.** Drop the current choice's mark (the `aria-current` and class check). Print a pipe between items (the no-separator check). Leave a label unescaped (the entity check).

**Keep working.** `bin/test-ui-parts.php`, `bin/test-ui-layout.php`, `bin/test-ui-rig.php`, the battery.

**Hands to.** A48a and B11 (`filter()`, M2 for A48a). Nothing for the loader. Changelog: none.

**Size:** 1 slot. **Commit:** `People R2: the shared filter with counts, and the bar it sits in`.

#### Task B2 (stream B, 0.5 slot): `WPCPM_UI::search()`

**Goal.** A screen can draw the search field of the bar from the shared parts (parts spec 2.9, 3.3).

**Files.** Change `includes/class-wpcpm-ui.php`, `assets/css/parts.css`, `bin/test-ui-filter-search.php`.

**Builds.** 4.17's `WPCPM_UI::search( array $args ): string`, to 2.9 and 3.3 word for word: `id`, `name`, `label`, `value`, `button` (a label, or '' for none); `in_place` left out and said so in the docblock, as in B1 (the controller's ruling). This plan's choices: the wrapper `div.wpcpm-ui-search`; the field drawn by `WPCPM_UI::field()` with `type` `search` (so the label over the box, its `for` and the box's id are the field part's own), the box 320px wide; the button, when `button` is not '', by `WPCPM_UI::button()` with `kind` `secondary` and `type` `submit`, 12px from the box, its bottom aligned with the box. `search()` prints no `form`: the caller's form holds it, with the view's own arguments.

**Tests first** (`bin/test-ui-filter-search.php`):

- `search( array( 'id' => 's-1', 'name' => 'q', 'label' => 'Find a student', 'value' => 'Pădure', 'button' => 'Find' ) )`: one `div.wpcpm-ui-search` holding exactly `WPCPM_UI::field()`'s markup for `id` `s-1`, `name` `q`, `label` "Find a student", `type` `search`, `value` "Pădure" (compared as strings), then `WPCPM_UI::button( array( 'label' => 'Find', 'kind' => 'secondary', 'type' => 'submit' ) )`'s markup.
- `button` '' prints no `button` element.
- The label's `for` equals the box's `id` (`s-1`), and the label's words are "Find a student".
- A value holding `"><script>` comes out as entities; "架空 花子" byte for byte.
- No `<form` in the markup.
- The layout harness: inside `div.wpcpm-ui-bar`, the seven-item filter of B1 and this search with "Find a student" and "Find" kept as `Bar: filter and search` on `administrator`, and as `Bar: two items and search` with "Active" and "All"; `run.mjs` reports no fault at any width of `WIDTHS` for either.
- Off: `bin/test-ui-parts.php` passes unchanged.

**Mutations.** Lose the search's label (the `for` and words check). Draw the button as primary (the markup comparison). Print a form (the no-form check).

**Keep working.** As B1.

**Hands to.** A48a and B11 (`search()`, M2). Nothing for the loader. Changelog for both B1 and B2, for A51: none (no screen changes).

**Size:** half a slot. **Commit:** `People R2: the shared search field of the bar`.

#### Task B3 (stream B, 1 slot): the catalog's Enrollments area, one welcome per track

**Goal.** The catalog names the Enrollments area and its emails, one welcome per live track, so the Log names them and A45a sends under them (design 10.1; frame 4.10).

**Files.** Change `includes/mail/class-wpcpm-mail-catalog.php`, `includes/mail/class-wpcpm-mail-templates.php`; create `includes/mail/templates/enrollments.php` holding an area that defines no email yet (`return array();` and its file docblock), since `AREAS` requires the file (Where the frame and the code differ, item 2); suites `bin/test-mail-catalog.php`, `bin/test-emails-screen.php`.

**Builds.** 4.10's catalog exactly: `WPCPM_Mail_Catalog::MODULE_ENROLLMENTS = 'enrollments'`, shown as "Enrollments" in `modules()`, placed right after "Student registrations" (this plan's choice; every other area keeps its place). `WPCPM_Mail_Templates::AREAS` gains `WPCPM_Mail_Catalog::MODULE_ENROLLMENTS => 'enrollments'`. In `emails()`: the five fixed ids `enrollment-not-moving-forward`, `enrollment-dropped-out`, `enrollment-withdrawn`, `enrollment-certificate`, `enrollment-registered`, and one `enrollment-welcome-<track key>` for each row of `WPCPM_Tracks::live()`, its key the row's `key` and its name `WPCPM_Program::labels()[ <status> ]`, else the row's `label` (this plan's choice). The welcomes first, in `live()`'s order, then the five fixed ids in 4.10's order (this plan's choice). Audience: `student` for the welcomes, the three leaving notices and the certificate; `administrator` for `enrollment-registered`. The labels: "Track welcome: %s, to the student" (the track's name), "Not continuing, to the student", "Dropped out, to the student", "Withdrawal, to the student", "Certificate, to the student", "New student registered, to Administrators". Both class lookups are guarded by `class_exists()`, since the catalog is loaded alone by many suites: with either class missing no welcome is listed. `student-registration-confirm` is A41b's, not this task's (the controller's ruling).

**Tests first** (`bin/test-mail-catalog.php` gains, before the catalog is first read, stand-ins of `WPCPM_Tracks::live()` with two rows, `In Track A` => key `track-a`, `Pădure Înaltă` => key `track-b`, and of `WPCPM_Program::labels()` answering `In Track A` => "Track A" and `Pădure Înaltă` => "Pădure Înaltă"; the stand-ins are defined only when `class_exists()` says the classes are not loaded):

- The count of the plugin's emails, pinned at 124 today (line 41), becomes 131: 124, the five fixed ids and the two welcomes; the check's sentence names the Enrollments area.
- The Enrollments area holds exactly, in this order, `enrollment-welcome-track-a`, `enrollment-welcome-track-b`, `enrollment-not-moving-forward`, `enrollment-dropped-out`, `enrollment-withdrawn`, `enrollment-certificate`, `enrollment-registered`; no id equals `enrollment-welcome-`.
- `get( 'enrollment-welcome-track-b' )` is label "Track welcome: Pădure Înaltă, to the student", module `enrollments`, audience `student`, test false; `get( 'enrollment-registered' )`'s audience is `administrator`.
- The areas check (line 333) reads `array( 'Invitations', 'Mentor calls', 'Institutions', 'Semester reports', 'Sponsors', 'Sponsor events', 'Mentor applications', 'Student registrations', 'Enrollments', 'Student interests', 'Quiet students', 'Need help?', 'WordPress', 'Two Factor', 'Other' )`.
- Every id of every other area, its label, its area and its audience are as before: the ids and entries of the catalog with the Enrollments area left out equal a copy of today's list the suite keeps (taken on the unchanged code).
- The check "every email of the plugin's the catalog names is one the source sends or a template the registry holds" (line 343) takes the Enrollments area apart, with a comment that B4 ends the exception; the area's own checks are the exact list above. The labels of the other five read as Builds gives them.
- A process of its own with no stand-ins (the suite runs `php -r` on a small script that requires the catalog alone): the Enrollments area holds the five fixed ids only.
- `WPCPM_Mail_Templates::AREAS['enrollments']` is `enrollments`, and `includes/mail/templates/enrollments.php` exists and returns an array (read in the templates suite's manner).
- `bin/test-emails-screen.php`: the Log's Area select holds `<option value="enrollments">Enrollments</option>` right after the Student registrations option; the Email select lists "Enrollments" emails among the rest, A to Z; the Templates tab draws no Enrollments heading yet (no template exists until B4).
- Off: the drawing of the Log tab's filters, with the Enrollments option taken out, is byte for byte the drawing taken on the unchanged code.

**Mutations.** List a welcome for a track that is not live (the stand-in `rows()` holds a third row with no `key`; the exact-list check). File an id under another area (the area list check). Read `labels()` without the guard (the alone-process check fails with a fatal error).

**Keep working.** `bin/test-mail-templates.php`, `bin/test-emails-templates.php`, `bin/test-mail.php`, `bin/test-mail-log.php`, the battery.

**Hands to.** A45a and A46 (the ids, M2), B4 (the area and its file). Nothing for the loader. Changelog line for A51: "Tools > Emails: a new area, Enrollments, for the emails the site will send about students once it keeps their record." Guide note for A51 (`docs/sections/34-admin-operations.md`): the Log's Area filter offers Enrollments.

**Size:** 1 slot. **Commit:** `People R2: the email catalog names the Enrollments area, one welcome per live track`.

#### Task B13 (stream B, 0.5 slot): `wpcpm_graduates`

**Goal.** Student Impact, on the same site, can ask the plugin for its graduates (name, WordPress.org username, team, and the count of all graduates) by a filter, with no address (design 12.2; frame 4.19).

**Files.** Create `includes/modules/class-wpcpm-graduates.php`, `bin/test-graduates.php`. Must not touch `includes/modules/class-wpcpm-people.php` or `includes/modules/class-wpcpm-people-views.php` (A's).

**Builds.** 4.19's second entry exactly: `final class WPCPM_Graduates`, `const FILTER = 'wpcpm_graduates'`, `init()` adding one filter on `FILTER`, an `answer( $value )` callback (this plan's choice of name) answering `array( 'count' => int, 'graduates' => array( array( 'name', 'username', 'team' ) ) )`, modeled on `WPCPM_Mentor_Directory::init()` (`includes/modules/class-wpcpm-mentor-directory.php:49`). Where it reads, by `WPCPM_People::on_site()` and nothing else (the controller's ruling; Where the frame and the code differ, item 4): off, every account holding `WPCPM_Students_Sync::META_PROGRAM` (one user query) whose `WPCPM_People::program_row()` says `is_graduate`, its `name`, `username`, `team`; on, every live enrollment at `graduated`, read in one query with the caches primed (`WPCPM_Enrollments::get()` each), its `name`, `username` and the answer "Main Contribution Team". `count` counts every graduate; `graduates` lists those with a username, trimmed, in name order (this plan's choice: `WPCPM_Dashboards::compare_names()`). No `email`, no key, no account ID in the answer.

**Tests first** (`bin/test-graduates.php`, new, stand-ins of users and user meta as `bin/test-people-reader.php` has them, `WPCPM_People` stood in for `on_site()` and `program_row()` when it is not loaded):

- Off, three accounts: a graduate "Źdźbło Łąkowe" with username `zdzblo` and team "Polyglots"; a graduate "架空 花子" with no username; an enrolled student. `apply_filters( 'wpcpm_graduates', array() )` answers `array( 'count' => 2, 'graduates' => array( array( 'name' => 'Źdźbło Łąkowe', 'username' => 'zdzblo', 'team' => 'Polyglots' ) ) )`.
- On, four enrollments: graduated with username " pad " (answered `pad`), graduated with none, `enrolled`, and one graduated and removed: `count` 2, one row.
- On, no copy is read: the stand-ins record every `get_user_meta()` and every `WP_User_Query` (and `get_users()`), and none reads `wpcpm_student_program` or queries by it.
- Off, no enrollment is read: the stand-in `get_posts()` and `get_post_meta()` record no query of the post type `wpcpm_enrollment`.
- No answer holds the string `@` or a key shape (`rec`, `enr` and 14 letters and digits), searched for in the serialized answer (review focus 9).
- `init()` adds exactly one filter, on `wpcpm_graduates`.
- Off: no file under `includes/` but this class calls `apply_filters( 'wpcpm_graduates'` (a source check), so no page of this plugin reaches the answer.

**Mutations.** Answer an address (the `@` check). Count a graduate with no username in the list (the off and on lists).

**Keep working.** The battery.

**Hands to.** B14 (Student Impact's release, its repository). REPORT for A at M2: the require `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-graduates.php';` and `WPCPM_Graduates::init();` in `wpcpm_bootstrap()`; nothing for `uninstall.php` (no stored data). Changelog: none.

**Size:** half a slot. **Commit:** `People R2: Student Impact can ask for the graduates by a filter, with no address`.

## Wednesday 2 December

#### Task B4 (stream B, 1 slot): the shipped texts and their placeholders

**Goal.** Each email of the Enrollments area has a text an Administrator reads and edits in Tools > Emails, with the placeholders A45a and A46 fill and no other (design 10.1, 10.3; frame 4.10).

**Files.** Change `includes/mail/templates/enrollments.php` (B3 made it empty); suites `bin/test-mail-templates.php`, `bin/test-emails-templates.php`, and `bin/test-mail-catalog.php`, where B4 ends B3's exception: it reads its five fixed ids by the suite's line read and the welcomes by the file's `'enrollment-welcome-' .` string (as the suite reads `'invite-' . ` today), and removes the taking-apart of the Enrollments area.

**Builds.** 4.10's table of placeholders exactly, in the file's own manner (`includes/mail/templates/student-registrations.php`: `$wpcpm_placeholders`, `$wpcpm_take`, `$wpcpm_body`). Required are the placeholders 4.10 does not mark optional. The texts, as the controller ruled them (each paragraph below is one paragraph of the body, a blank line between two):

- Each welcome. Subject "Welcome to {track_name} - WordPress Credits Program". Body: "Hi {first_name}," / "Welcome to the WordPress Credits Program. You are enrolled in {track_name}, and your course is ready: {course_link}" / "Your mentor is {mentor_name}. You can write to them at {mentor_email}." / "Keep your Student Report Card up to date as you go: {report_card_link}" / "{private_links}" / "If you have any questions, reply to this email." Trigger: "When an enrollment made or enrolled after the move is first Enrolled with a mentor, or when an Administrator sends it: to the student."
- `enrollment-not-moving-forward`. Subject "Your place in {track_name} - WordPress Credits Program". Body: "Hi {first_name}," / "You are not continuing in {track_name} this time. We have let {institution_name} know." / "If you think this is a mistake, or would like to join again later, reply to this email." Trigger: "When an enrollment moves to Not continuing: to the student, with the institution's contacts and the tutor in copy."
- `enrollment-dropped-out`. Subject "You have left {track_name} - WordPress Credits Program". Body: "Hi {first_name}," / "We have recorded that you left {track_name}. We have let {institution_name} know." / "If you would like to come back, reply to this email." Trigger: "When an enrollment moves to Dropped out for any reason but a withdrawal: to the student, with the institution's contacts and the tutor in copy."
- `enrollment-withdrawn`. Subject "Your withdrawal from {track_name} - WordPress Credits Program". Body: "Hi {first_name}," / "We have recorded your withdrawal from {track_name}. We have let {institution_name} know." / "If you change your mind, reply to this email." Trigger: "When an enrollment moves to Dropped out with the reason Withdrew: to the student, with the institution's contacts and the tutor in copy."
- `enrollment-certificate`. Subject "Your certificate for {track_name} - WordPress Credits Program". Body: "Hi {first_name}," / "Congratulations: you graduated from {track_name} on {graduation_date}." / "Your certificate code is on your Student Report Card: {report_card_link}" / "Your mentor, {mentor_name}, is copied on this email." Trigger: "When an enrollment becomes Graduated on its day: to the student, with the mentor in copy."
- `enrollment-registered`. Subject "New student registered - WordPress Credits Program". Body: "A student registered and waits for a decision: {student_name}." / "Institution: {institution_name}." / "Track: {track_name}." / "The address was not confirmed: anybody can type an address on the form." / "Open the registration: {queue_link}" Trigger: "When a registration made on the site waits for a decision: to the Administrator of the institution's area, else to every Administrator." The "not confirmed" sentence holds while A41b is not built (4.14's plan of record); A41b takes it out.
- Each placeholder's "means": `first_name` "The student's first name, as the enrollment holds it. It goes in the body, never in the subject, which the mail log keeps."; `track_name` "The track's name."; `course_link` "The track's course on Learn WordPress. It is the email's point, so the email needs it."; `report_card_link` "The student's Student Report Card."; `mentor_name` "The mentor's name. Left out, with its sentence, when there is no mentor."; `mentor_email` "The mentor's email address. Left out, with its sentence, when there is no mentor."; `private_links` "The private links the owner of these texts adds here in Tools > Emails. Empty as the plugin ships it."; `institution_name` "The institution of the enrollment. Left out, with its sentence, when there is none."; `graduation_date` "The day the student graduated."; `student_name` "The student's name, as they typed it on the form. It goes in the body, never in the subject, which the mail log keeps."; `queue_link` "The registration on the Students view of the Administrator Dashboard. It is the email's point, so the email needs it." Examples are invented values only: "Ada", "Track A", `https://learn.wordpress.org/course/example/`, `https://example.org/student-report-card/`, "Student A", "School A", and a date.

Every welcome ships the same words: the file defines one welcome entry and copies it under `enrollment-welcome-<key>` for each row of `WPCPM_Tracks::live()`, guarded by `class_exists()`. `{private_links}` is a line of its own, empty as shipped: the shipped text holds no link but `{course_link}` and `{report_card_link}`, which are filled. `{first_name}`, `{student_name}` and `{mentor_email}` go in a body alone (`body_only`, as the file's model keeps a student's name out of a subject). No text carries a reason, a note or an answer.

**Tests first** (`bin/test-mail-templates.php`, with B3's two stand-in tracks; `bin/test-emails-templates.php` for the screen):

- `WPCPM_Mail_Templates::all()` holds seven Enrollments entries, in the catalog's order, each with a non-empty `trigger`, `subject` and `body`.
- Each id's placeholder names, as `array_keys( $entry['placeholders'] )`, equal 4.10's row exactly, in its order, and the required ones are those 4.10 leaves unmarked: each welcome `first_name`, `track_name`, `course_link`, `report_card_link` required and `mentor_name`, `mentor_email`, `private_links` not; the three leaving notices `first_name`, `track_name` required, `institution_name` not; `enrollment-certificate` `first_name`, `track_name`, `graduation_date`, `report_card_link` required, `mentor_name` not; `enrollment-registered` `student_name`, `queue_link` required, `institution_name`, `track_name` not.
- `enrollment-welcome-track-a` and `enrollment-welcome-track-b` have byte-equal subjects and bodies.
- The general rule of line 642 (every template says what sends it, declares the placeholders it uses, its required ones in its body, none that goes in the body in its subject) passes for the seven.
- A welcome filled with `mentor_name` and `mentor_email` empty and `private_links` empty: no sentence that names the mentor, no line left empty, no doubled blank line (`WPCPM_Mail_Templates::fill()`).
- The same welcome filled with `mentor_name` "Pădure Înaltă" and `first_name` "الواحة": both appear byte for byte.
- The shipped bodies and subjects hold no `http` but the two link placeholders' filled examples; none starts a sentence with "Please"; none holds "Airtable", an em dash or an en dash; none holds a placeholder named `reason`, `note` or `answers`.
- Each subject, body and trigger is, character for character, the text of Builds (the suite keeps the expected texts and compares them); `enrollment-registered`'s body holds "The address was not confirmed: anybody can type an address on the form."; no body holds "of the WordPress Credits Program" after `{track_name}`.
- Every catalog id of the Enrollments area is a template the registry holds (`bin/test-mail-catalog.php`, B3's exception ended).
- Rendering each of the seven with its examples (`WPCPM_Mail_Templates::render()`) and building the registry twice records no `wp_mail()` call (the suite's stand-in); and `WPCPM_Mail_Templates::state()` of each is `shipped`.
- `bin/test-emails-templates.php`: the Templates tab draws the heading "Enrollments" after "Student registrations" with seven rows; every other area's table is byte for byte the drawing taken on the unchanged code.
- Off: every other area's template (`all()` with the Enrollments entries left out) equals a copy the suite keeps of today's, subject, body and placeholders byte for byte.

**Mutations.** Ship a link in `{private_links}` (the no-`http` check). Make `{mentor_name}` required (the required list). Start a sentence with "Please" (the "Please" check). Give the two welcomes different words (the byte-equal check).

**Keep working.** `bin/test-emails-screen.php`, `bin/test-mail.php`, the battery.

**Hands to.** A45a, A45b, A46 (the texts they send), guard condition 10 (A26a, the catalog labels). These texts are the plugin's starting words: the controller tells them to the product owner as his to overrule, and their owner (D8) edits them in Tools > Emails. Changelog line for A51: "Tools > Emails: the texts of the Enrollments emails, to be read and completed before the site keeps the students' record." Guide note for A51: the owner of the texts pastes the private links in place of the empty line in each welcome (design 10.3).

**Size:** 1 slot. **Commit:** `People R2: the Enrollments emails ship their texts, the same welcome for every track`.

#### Task B24 (stream B, 1 slot): the certificate rule in a track's definition

**Goal.** A track's definition can say what its certificate needs (questions answered, hours reached), and an Administrator can write that rule into a live track by a command, with nothing published or compiled (design 11.2; frame 4.13, as the controller amended it on 27 November: the command replaces the one-time step).

**Files.** Change `includes/tracks/class-wpcpm-track-definition.php`, `includes/tracks/class-wpcpm-track-store.php` (stream B's for this release, by the controller's amendment of 3.2); suites `bin/test-track-definition.php`, `bin/test-track-definitions.php`, `bin/test-track-store.php`. The seeds under `includes/tracks/seeds/` are untouched. Must not touch `includes/tracks/class-wpcpm-track-publish.php` (A's) or `includes/class-wpcpm-cli.php` (the wrapper is handed over). No rule, no track name and no column of the three live tracks with a code automation is written in the plugin, a suite or this plan: the suites use stand-in tracks, and the operator's three rule files are made privately from the fixture.

**Builds.**

- `TRACK_PROPERTIES` gains `certificate`. `normalize()` keeps it as `array( 'questions' => string[], 'hours' => int|null )`: a `questions` list emptied or absent is removed, so the default applies; an empty `hours` is removed, as `hours_target` is (this plan's choice).
- `validate()` refuses, each through `self::error( code, '', message )` in the shape of its other refusals: `certificate_shape` "The certificate rule could not be read." (not an array, or a property other than `questions` and `hours`); `certificate_question` "The certificate asks for a question this track does not have: %s." (a column not in the track's `questions`, `where` that column); `certificate_hours_number` "The certificate's hours must be a whole number of hours, or empty for none."; and `hours` on a track with no hours target (no `hours_target`, or 0), `certificate_hours`, "A track with no hours target has no hours condition for its certificate." (design 11.2 and the frame, the same words).
- `certificate_questions( array $definition ): array` (this plan's choice of name, public static): the given `questions`, else every column whose question is `required`, in the questions' order. B25a's `rule_met()` reads it.
- `compile_fields()` and `row()` are unchanged: the certificate reaches no compiled form and no index row.
- `WPCPM_Track_Store::write_certificate( $track_key, array $rule, $dry = false )` (this plan's choice of name): finds the live track whose `WPCPM_Tracks::live()` row has that `key`, compared exactly (`wpcpm_code_track` "There is no live track with that key.", the same lookup and sentence as `certificate_code`); puts `$rule` into a copy of its saved definition (`META_DEFINITION`) and of its published copy (`META_PUBLISHED`) and runs `validate()` on each (a refusal answers the first error's code and message, and nothing is written); then, unless `$dry`, writes both through `update_post_meta()` alone. It calls no `save()`, no `publish()`, no `compile()` and no `wp_update_post()`, and writes no stamp and no log line, so the published time is unchanged; a track whose saved definition equalled its published copy stays `published` (`state()`), one that was `changed` stays `changed`. Answer: `array( 'outcome' => 'written'|'same'|'replaced', 'name' => the track's name )` or a `WP_Error`. `same`, when both copies already hold a rule equal to the one given, writes nothing. Safe to repeat: no once-mark and no option (the controller's ruling).
- `WPCPM_Track_Store::certificate_command( array $args, array $assoc_args ): void` (this plan's choice of name), for `wp wpcredits track_certificate <track> [--dry-run]`: reads one rule from standard input as JSON, `{"questions": ["<column>", ...], "hours": <whole number or null>}`; one that cannot be read: "The rule could not be read. Give it on standard input as JSON with questions and hours."; then `write_certificate()`. It prints, the track's name for `%s`: written, "The certificate rule of %s is written. Nothing was published."; same, "The certificate rule of %s is already as given. Nothing was written."; replaced, "The certificate rule of %s was replaced. Nothing was published."; a refusal, its sentence, and exits with an error. `--dry-run` checks and prints what it would write (the rule's questions and hours), writing nothing; the line it prints after: this plan's choice, "Dry run: nothing was written." Standard input is read as B25a's command reads it (one helper of this class's own; this plan's choice not to share a private helper across the two files).

**Tests first:**

- `bin/test-track-definition.php`: a definition with `hours_target` 100 and `certificate` `array( 'questions' => array( 'Hours' ), 'hours' => 100 )` passes; with no `hours_target` and `hours` 50, the errors' codes are exactly `array( 'certificate_hours' )` and the message is "A track with no hours target has no hours condition for its certificate."; with `hours_target` 0 the same; a `certificate` of `'yes'` and one holding `colour`: `certificate_shape`; a question `Not a column`: `certificate_question` with that column in the message and `where`; `hours` 12.5 and `'many'`: `certificate_hours_number`; with no `questions`, `certificate_questions()` answers the required columns in order (a stand-in of three questions, the first and third required: those two); with `questions` given, those; `compile_fields()` and `row()` of a definition with and without `certificate` are equal.
- `bin/test-track-definitions.php`: the four seeds pass every rule unchanged and their bytes are as pinned (no seed gains `certificate`).
- `bin/test-track-store.php`, on three stand-in live tracks `track-a` (saved equal to published), `track-b` (a newer saved draft), `track-c` (hours target 0): `write_certificate( 'track-a', rule )` answers `written` and both copies hold the rule; `track-b` likewise, its state still `changed`; the same rule again answers `same` and writes nothing (no `update_post_meta()` recorded); another rule answers `replaced`; afterwards each track's `post_date`, `post_modified`, `META_STAMP`, `META_LOG`, `state()` and the compiled options (`WPCPM_Tracks::OPT_TRACKS`, each `OPT_FIELDS_PREFIX` option) are byte for byte as before, and no `wp_update_post()`, `publish()`, `compile()` or `save()` call is recorded (guard condition 9 and D16).
- `track-c` with `hours` 50: `certificate_hours`, nothing written; `track-x`: `wpcpm_code_track` "There is no live track with that key."; `$dry` true on `track-a`: the answer `written`, nothing written.
- The command, run in a php process of its own with the rule piped on standard input: each of the three outcome lines exactly, with the stand-in track's name "Pădure Înaltă" byte for byte; `not json` piped: "The rule could not be read. Give it on standard input as JSON with questions and hours.", an error exit, nothing written; `--dry-run`: nothing written and "Dry run: nothing was written." printed last.
- No file under `includes/` names a column beginning "Certificate code (" or a track status (a source check over `includes/tracks/` and the two files changed), so no live track's rule sits in the plugin.
- Off: a drawing of one track's page in the Track Builder (as `bin/test-track-builder.php` draws it) is byte for byte the same before and after a `written` run.

**Mutations.** Accept `hours` on a track with no hours target (the `certificate_hours` check). Default `questions` to every question (the two-of-three check). Publish a track in the command (the no-`publish()` check and the stamps). Write on `same` (the no-write check). Write on `--dry-run` (the dry-run check).

**Keep working.** `bin/test-track-publish.php`, `bin/test-tracks.php`, `bin/test-track-builder.php`, `bin/test-report-form.php`, `bin/test-uninstall.php`, the battery.

**Hands to.** B25a (`certificate_questions()`, the stored `certificate`), B21 (release 3's fields on the track's page). REPORT for A at M4, beside `certificate_code`'s, the wrapper for `includes/class-wpcpm-cli.php`:

```php
	/**
	 * Write a track's certificate rule into its stored definition and its published copy. The rule is read from standard input as JSON. Nothing is published or compiled.
	 *
	 * ## OPTIONS
	 *
	 * <track>
	 * : The track's key.
	 *
	 * [--dry-run]
	 * : Check the rule and print what would be written, writing nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits track_certificate track-a < rule.json
	 *     wp wpcredits track_certificate track-a --dry-run < rule.json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function track_certificate( $args, $assoc_args ) {
		WPCPM_Track_Store::certificate_command( $args, $assoc_args );
	}
```

Nothing for the loader or the uninstaller. Changelog line for A51: "A new command, wp wpcredits track_certificate, writes a track's certificate rule without publishing the track." Guide note for A51 (`docs/sections/34-admin-operations.md`): the rule is given once per track with a code, from a file made privately; no track is published for it.

**Size:** 1 slot. **Commit:** `People R2: a track's definition can carry its certificate rule, written by a command that publishes nothing`.

#### Task B25a (stream B, 1 slot): the sealed codes and `certificate_code`

**Goal.** An Administrator can type a track's certificate code once, from standard input, kept sealed; the site can say whether an enrollment meets its track's rule and, to its student or an Administrator alone, which code they were given (design 11.2; frame 4.13).

**Files.** Create `includes/modules/class-wpcpm-certificate-codes.php`, `bin/test-certificate-codes.php`. Must not touch `includes/class-wpcpm-cli.php` or `uninstall.php` (handed over).

**Builds.** 4.13's class, but `on_changed()` and `compare_imported()` (B25b's): `OPT`, `init()`, `set()`, `has()`, `missing()`, `rule_met()`, `for_enrollment()`, `command()`, `delete_all()`; and `unruled(): array`, added to the class by the controller's ruling of 27 November.

- `init()` hooks nothing in this task (this plan's choice: `on_changed()` is B25b's, which adds the hook; Where the frame and the code differ, item 9).
- `OPT` is `wpcpm_certificate_codes`, track key => `WPCPM_Secret::seal_for_option( $code )`, written with autoload off; the code trimmed before it is sealed. `set()` refuses, in this order: a key that is no live track's (`WPCPM_Tracks::live()` row `key`, compared exactly): `wpcpm_code_track`; an empty code after trimming: `wpcpm_code_empty`; a seal that answers a `WP_Error`: `wpcpm_code_seal`, nothing written. Sentences: `wpcpm_code_track` "There is no live track with that key."; `wpcpm_code_empty` "Type the code on standard input: wp wpcredits certificate_code <track> < code.txt."; `wpcpm_code_seal` "The code was not kept: this site cannot seal it." A second `set()` of a track replaces its code.
- `missing()`: the keys of live tracks whose published definition (`WPCPM_Track_Store::published()` of the row's `post`) holds a `certificate`, and whose key `has()` is false, in `live()`'s order. A code kept for a track no longer live is not counted and not listed (review focus 4).
- `unruled()`: the keys of live tracks whose published definition holds no `certificate` while one or more live enrollments of that track hold an imported code of their own (a sealed `graduation.code`, which release 1's fill stores for every imported code), in `live()`'s order. Read in one query of the enrollments that hold a `_wpcpm_enr_graduation` row, caches primed, never a lookup per enrollment (this plan's choice). Guard condition 11 (A26a, which stands this class in until M4) refuses while it is not empty; the controller tells stream A's writer.
- `rule_met( $enrollment )`: the track is the enrollment's `track`; its certificate read as `missing()` reads it; false with none. Every column of `WPCPM_Track_Definition::certificate_questions()` holds a non-empty trimmed text in `answers`; and, only when the track has an hours target (its index row's `hours` above 0) and the certificate holds `hours`, the enrollment's `hours`, read as a number, is at least that many. A track with no hours target is never asked for hours.
- `for_enrollment( $enrollment, $viewer )`: `''` unless the enrollment's `graduation.code_date` is set and the viewer (the current account when null) is the enrollment's own account (`user_id` above 0 and equal) or holds `WPCPM_Roles::CAP_MANAGE`. Then the enrollment's own sealed `graduation.code` when it holds one, else the code of `graduation.track`, else of the enrollment's `track`, each unsealed with `WPCPM_Secret::unseal_from_option()`; a refused unseal is `''`. The sealed code and `code_date` are read from `WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $enrollment['key'] ) )`, not from the array given, since the reader holds the code back (Where the frame and the code differ, item 5; this plan's choice).
- `command( $args, $assoc_args )`: `wp wpcredits certificate_code <track key>`; the code is read from standard input, one line, its line break removed; a code given as an argument or an option is refused and nothing is read (this plan's choice: `$args` beyond the key, or any `$assoc_args`, is refused). The lines it prints: a code given on the command line, "The code is read from standard input only, so that it stays out of the shell's history. Nothing was kept."; success, "The certificate code of %s is kept, sealed." (the track's name), and when it replaced one, "The certificate code of %s was replaced, sealed."; a refusal of `set()`, its sentence, with an error exit. It never prints the code, a part of it or its length.
- `delete_all()`: deletes `OPT`.

**Tests first** (`bin/test-certificate-codes.php`, new; options and `WPCPM_Secret` with a site key as `bin/test-people-fill.php` stands them; tracks stood in by `WPCPM_Tracks::live()` with `track-a` (hours 100, a certificate of two columns and 100 hours), `track-b` (no hours target, a certificate of one column) and `track-c` (no certificate); codes are markers, `CODE-MARKER-A` and the like, never a real code):

- `set( 'track-a', '  CODE-MARKER-A ' )` is true; the option row's value for `track-a` is not `CODE-MARKER-A` and unseals to `CODE-MARKER-A`; the row's autoload is off; `has( 'track-a' )` true.
- `set()` refusals, each with its sentence of Builds exactly: `track-x` (`wpcpm_code_track`), `track-a` with "   " (`wpcpm_code_empty`), a seal stood in to fail (`wpcpm_code_seal`); none writes the option.
- `unruled()`: with an enrollment on `track-c` (no certificate) holding a sealed `graduation.code`, `array( 'track-c' )`; with that enrollment removed, `array()`; an enrollment on `track-a` (which has a certificate) holding one adds nothing; an enrollment on `track-c` with no `code` adds nothing; one query of the enrollments is recorded, whatever their number (three and thirty).
- `missing()` is `array( 'track-a', 'track-b' )` before any code, `array( 'track-b' )` after `track-a`'s; a code kept for `track-old`, no longer live, is in no answer.
- `rule_met()`: `track-a` with both columns answered and hours "120" true; hours "99" false; one column "  " false; `track-b` with its column answered and hours "0" true (no hours asked); `track-c` false; an unknown track false.
- `for_enrollment()`: an enrollment of account 51 on `track-a` with `code_date` "2026-12-20": to account 51, `CODE-MARKER-A`; to an Administrator (holding `CAP_MANAGE`), `CODE-MARKER-A`; to account 52 (a mentor of the student), `''`; to a school's member, `''`; with `code_date` empty, `''` to all; an imported enrollment whose stored `graduation.code` seals `CODE-MARKER-OLD`: `CODE-MARKER-OLD` to account 51, even when the array passed holds no `code` (as the reader answers it).
- `command()` run in a php process of its own with `CODE-MARKER-A` piped on standard input and `track-a` as its argument: exit 0; its output is "The certificate code of Track A is kept, sealed." and holds no `CODE-MARKER` (review focus 9); the option holds the sealed code; run again, "The certificate code of Track A was replaced, sealed." With `--code=CODE-MARKER-A`: "The code is read from standard input only, so that it stays out of the shell's history. Nothing was kept.", nothing read, nothing written, and the output holds no `CODE-MARKER`.
- No option, meta row or output of the suite holds `CODE-MARKER` in the clear (every option and every printed line searched).
- `delete_all()` removes the option.
- Off: no file under `includes/` but this class names `WPCPM_Certificate_Codes::` (a source check, to be widened by A35a, A47, A26a and B25b, each naming itself), so no page, cron or hook reaches the class with the setting off.

**Mutations.** Read the code from an argument (the `--code` check). Store a code unsealed (the option-value check). Answer a code to a mentor (account 52). Count a track that is no longer live in `missing()` (the `track-old` check). Let `unruled()` pass a track whose enrollments hold an imported code (the `track-c` check).

**Keep working.** `bin/test-secret.php`, `bin/test-track-definition.php`, the battery.

**Hands to.** A35a and A47 (`for_enrollment()`, M4), A26a (the real class for condition 11, `missing()` and `unruled()`, M4), B25b (`on_changed()`, `compare_imported()`). REPORT for A at M4: the require `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-certificate-codes.php';` and `WPCPM_Certificate_Codes::init();`; for `uninstall.php`, `WPCPM_Certificate_Codes::delete_all();` and the option name `wpcpm_certificate_codes`; for `includes/class-wpcpm-cli.php`, the wrapper (with B24's `track_certificate`, in the same form):

```php
	/**
	 * Keep a track's certificate code, sealed. The code is read from standard input, never from an argument, so it stays out of the shell's history.
	 *
	 * ## OPTIONS
	 *
	 * <track>
	 * : The track's key.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits certificate_code track-a < code.txt
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function certificate_code( $args, $assoc_args ) {
		WPCPM_Certificate_Codes::command( $args, $assoc_args );
	}
```

Changelog line for A51: "A new command, wp wpcredits certificate_code, keeps each track's certificate code sealed on the site." Guide note for A51 (`docs/sections/34-admin-operations.md`): the code is typed once per track with a rule, read from standard input.

**Size:** 1 slot. **Commit:** `People R2: certificate codes are kept sealed per track, typed from standard input`.

#### Task A37 (stream B, 1 slot): mentor notes, calls and the AI Mentor transcripts on the keys

**Goal.** A mentor's notes, a student's calls and the AI Mentor's transcripts take an enrollment made on the site (an `enr` key) wherever they take a Students Reports ID today (design 3.8, 3.9).

**Files.** Change `includes/modules/class-wpcpm-mentor-notes.php` (`user_can_access()`, `get_notes()`, `attended()`, `focused_student()`), `includes/modules/class-wpcpm-mentor-calls.php` (`student_record()`, `for_record()`), `includes/modules/class-wpcpm-tutor-transcripts-view.php` (`render_view()`, `render_list()`); suites `bin/test-mentor-notes.php`, `bin/test-tutor-transcripts.php`, `bin/test-group-sessions.php`, `bin/test-student-questions.php`, `bin/test-people-keys.php` (its eight A37 rows, lines 389 to 396, and the totals). `includes/modules/class-wpcpm-tutor-store.php` needs no change (Where the frame and the code differ, item 7).

**Builds.** In each of the eight functions the call `WPCPM_Mentors_Sync::is_record_id( $x )` becomes `WPCPM_People_Keys::is_enrollment_key( trim( (string) $x ) )` (R1 item 3), and nothing else changes: the value used after the test is the one used before it (for `get_notes()`, `for_record()`, `attended()` and `render_list()`, as given; for the others, as they trim it today). The rule that grants a mentor access in `user_can_access()` (the mentor's list, `CAP_MANAGE`, `ROLE_MENTOR`) is read and left as it is (R1 item 85; review focus 8). Every suite that reaches one of the eight and does not load `includes/modules/class-wpcpm-people-keys.php` gains its `require_once` and nothing else (this plan's choice over a `class_exists()` fallback, which would keep a second key rule alive; the class is release 1's and the loader requires it).

**Tests first:**

- `bin/test-mentor-notes.php`: with a mentor whose list holds `enrSITE0000000001` beside `recSTU00000000010`: `user_can_access( 'enrSITE0000000001', mentor )` true; `user_can_access( 'enrSITE0000000002', mentor )` false (not on the list); `user_can_access( 'mntSITE0000000001', mentor )` false; `user_can_access( ' recSTU00000000010 ', mentor )` true, as before; `get_notes( 'enrSITE0000000001', <audience> )` lists that key's notes; `get_notes( 'mntSITE0000000001', ... )` is `array()`; `focused_student()` with `wpcpm_student=enrSITE0000000001` answers that key, with `mntSITE0000000001` `''`; `attended()` (through its public caller) takes an `enr` record on the mentor's own session.
- `bin/test-group-sessions.php`: `WPCPM_Mentor_Calls::student_record()` of an account stamped `enrSITE0000000001` answers it; stamped "  recSTU00000000010  " answers `recSTU00000000010`; stamped `mntSITE0000000001` answers `''`; `for_record( 'enrSITE0000000001' )` queries for that key; and a student on an `enr` key is settled with their mentor and booked as one on a `rec` key is (`settled_mentor()` holds no key test and the check pins that it answers the same for both).
- `bin/test-student-questions.php`: `mentor_of()` for a student stamped `enrSITE0000000001` on a mentor's list answers the pair, `student_record` the key; the function holds no key test of its own (the key suite's scan already reads the file).
- `bin/test-tutor-transcripts.php`: `render_view()` with `wpcpm_tutor_record=enrSITE0000000001` and rows for it draws them; with `mntSITE0000000001` draws the list; `render_list()` links an `enr` row's key and prints a `mnt` one as text, unlinked.
- `bin/test-people-keys.php`: the eight A37 rows leave `$still`; `count( $still )` 35 becomes 27; the calls of `$still` 38 become 30; the calls the scan finds, 81, become 73; the rows by task lose `A37`; `$tasks` is unchanged. The other rows and totals are untouched (R1 item 1).
- Off: every check above on a `rec` key answers as it did on the unchanged code (the suites' existing checks pass unchanged).

**Mutations.** Refuse an `enr` key (every `enr` check). Take a padded key unpadded (the padded `rec` checks in `user_can_access()` and `student_record()`). Widen the access rule (the off-list `enr` check).

**Keep working.** `bin/test-calls-reports-text.php`, `bin/test-mentor-engagement.php`, `bin/test-ability-answers.php`, `bin/test-tutor-store.php`, `bin/test-tutor.php`, `bin/test-report-form.php`, `bin/test-privacy-guard.php`, `bin/test-submit-guard.php`, every suite that loads `includes/modules/class-wpcpm-mentor-calls.php` (22 of them), the battery.

**Hands to.** Nothing waits on it in the frame; B23, B9a and the A tasks that lower `bin/test-people-keys.php` meet its lowered totals at M4 (3.2: the controller resolves two lowered totals to the sum). Nothing for the loader. Changelog: none.

**Size:** 1 slot. **Commit:** `People R2: mentor notes, calls and AI Mentor transcripts take an enrollment made on the site`.

## Questions for the controller

None open: the twelve this file first asked were ruled on 27 November (below).

## Where the frame and the code differ

Each was answered by the controller on 27 November and is recorded in the frame's amendments.

1. **The track store had no owner in 3.2.** B24 changes `includes/tracks/class-wpcpm-track-store.php`; the controller made it stream B's for this release.
2. **B3 creates `includes/mail/templates/enrollments.php`**, empty of entries, since `WPCPM_Mail_Templates::area()` requires the file of every area in `AREAS` (`includes/mail/class-wpcpm-mail-templates.php:159`); B4 fills it.
3. **`bin/test-mentor-records.php` pinned that the class names no lock, no audit and no action** (lines 926 to 954). B29 narrows that pin to `fill()` and `remove()` and names it in its report; the pin of line 870 stays.
4. **"From the reader" for `wpcpm_graduates`** (4.19): no reader lists graduates, and the list view holds no team (`includes/modules/class-wpcpm-people-views.php:140` to `158`). B13 reads the copies' program rows off and the enrollments on, behind `on_site()`.
5. **The sealed code of an enrollment.** Release 1's fill stores `graduation.code` for every imported code and no `graduation.track` (`includes/modules/class-wpcpm-people-fill.php:6660` to `6694`), and the reader removes `graduation.code` (`WPCPM_People::held_back()`, `includes/modules/class-wpcpm-people.php:649` to `654`). `for_enrollment()` reads the code by key from the store, the track from `graduation.track` else the enrollment's; `unruled()` reads the stored codes too.
6. **The third certificate track's name** in 4.13 is the fixture's stand-in for a school's name. No track's rule is written in the plugin: B24's command takes each rule on standard input.
7. **`includes/modules/class-wpcpm-tutor-store.php`** is in A37's files, but `by_record()` (`:330`) holds no key test and `student_record varchar(32)` takes an `enr` key. A37 changes nothing there; `bin/test-tutor-transcripts.php` pins an `enr` key's rows read back.
8. **A37's suites.** `includes/modules/class-wpcpm-mentor-calls.php` has no suite of its own; its functions are checked in `bin/test-group-sessions.php`. Twelve suites load `class-wpcpm-mentor-notes.php` and twenty-two load `class-wpcpm-mentor-calls.php`, and of them only `bin/test-people-keys.php` loads `class-wpcpm-people-keys.php`; those that reach the eight functions gain its `require_once`, their checks unchanged.
9. **`WPCPM_Certificate_Codes::init()`** hooks nothing in B25a; B25b adds the hook with `on_changed()`.
10. **Tools > Emails at B3** shows the Enrollments area in the Log's filters only; the Templates tab draws an area only when it holds a template (`includes/tools/class-wpcpm-emails.php:355` to `363`), so from B4.
11. **`bin/test-mail-catalog.php`'s comparison of the catalog with what is sent** (around line 343): B3 takes the Enrollments area apart, B4 ends the exception.

## Rulings applied

All by the controller, 27 November.

1. Mentor record history rows: `from` and `to` for `state`, `hours`, `application`, `since`, `changed` for the rest; the sentences and field words of B29; "This mentor key is already in use." (B29)
2. `erase()` built whole by B29, `sponsorship` blanked too; B8a only calls it. (B29, B8a)
3. `insert()`'s `$source`: `[a-z_]+`, else `system`; A42a passes `activation`. (B29)
4. The bar is `div.wpcpm-ui-bar` in `parts.css`, measured by the layout harness; no new PHP method; `in_place` left out. (B1, B2)
5. The catalog labels as B3 gives them; `student-registration-confirm` is A41b's. (B3)
6. B3 takes the Enrollments area out of the catalog suite's comparison; B4 ends the exception. (B3, B4)
7. The shipped texts as B4 gives them, the track's name standing alone; told to the product owner as his to overrule. (B4)
8. `wpcpm_graduates` reads the copies off and the record on, with two pins against reading the other side. (B13)
9. The certificate rules are written by `wp wpcredits track_certificate`, from standard input, in place of a one-time step; `unruled()` added, and guard condition 11 refuses while it is not empty. (B24, B25a, A26a)
10. No once-mark and no new option. (B24)
11. The malformed-rule sentences of B24. (B24)
12. The `certificate_code` sentences of B25a. (B25a)
