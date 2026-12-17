# Students and mentors off Airtable, release 2: stream A, Thursday 3 December (A29b, A33a, A33b, A31a)

The frame (`docs/plans/2026-11-27-students-and-mentors-release-2.md`) binds this file: its sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Paths are written in full. "The battery", "the layout harness", "frame 4.9", "R1 item 88" and "design 8.4" are read as in `docs/plans/2026-11-27-students-and-mentors-release-2-steps-a1.md`, whose tasks and rulings this file builds on (its "Rulings applied"). "The Watch card's UTC form" is `WPCPM_People_Move_Card::utc()`'s, "Monday 28 December, 02:05 UTC" with a no-break space before "UTC". Friday 4 December's tasks (A34, A32a, A30a) are not in this file yet. The controller ruled on every question this file raised on 27 November (frame section 10, items 36 to 45); each ruling is written into its task, and "Rulings applied" at the end lists them.

### Thursday 3 December

#### Task A29b (stream A, 0.5 slot): the Track Builder's Airtable step, the scan and the Student Duplicate Finder's delete

**Goal.** Once the site keeps the record, publishing a track reads and makes no Airtable column, the duplicates scan does not run, and the Student Duplicate Finder says it is retired; its delete is refused while frozen and in site mode (design 8.2, 8.7; the design's table of 5, row "`WPCPM_Track_Publish`").

**Files.** Change `includes/tracks/class-wpcpm-track-publish.php` (`preflight()`, `run()`, `verify()`), `includes/tools/class-wpcpm-duplicates-scan.php` (`cron_scan()`, `start()`, `run_tick()`), `includes/tools/class-wpcpm-duplicate-finder-screen.php` (`render_list()`), `includes/tools/class-wpcpm-duplicate-delete.php` (`run()`). Suites: `bin/test-sync-site-mode.php` (A29a's), `bin/test-track-publish.php`, `bin/test-duplicates-scan.php`, `bin/test-duplicate-delete.php`, `bin/test-duplicate-finder.php`. Every call into `WPCPM_People` and `WPCPM_People_Freeze` is behind `class_exists()`.

**Builds.**

- `preflight()` in site mode: the store's checks and the Learn course check as today; no `WPCPM_Airtable` is made and no schema read. The answer: no Airtable finding, `columns` `create` `array()`, `ready` the definition's question columns in its order, `detail` `array()`, `choices` both `ok`, `fields` `now` 0 and `after` 0 (so the screen prints no column count, `includes/tools/class-wpcpm-track-builder-screen.php:400`), `definition` as today. Answers are stored by column name on the enrollment, so a new question needs no column (frame 10, item 36: a site-mode preflight keeps the answer keys the builder's screen reads, with no Airtable finding).
- `run()` in site mode: no `create_field()`, no schema read; it publishes the judged definition through `WPCPM_Track_Store::publish()` and answers `created` `array()`, `published` true. The publish lock stays.
- `verify()` in site mode: `WP_Error` `wpcpm_track_site_mode`, "The site keeps the students' and mentors' record, so there is nothing to check in Airtable: a track's answers are kept on the site." (frame 10, item 36), which the builder's `handle_verify()` already prints as an error notice (`includes/tools/class-wpcpm-track-builder.php:1713`).
- The scan in site mode: `cron_scan()` and `run_tick()` return at once; `start()` answers `WP_Error` `wpcpm_sync_site_mode` with the retired sentence, "The Student Duplicate Finder is retired: the site keeps the students' and mentors' record, and Airtable is no longer read for them." (frame 10, item 37), before `OPT_ERROR`, the state or a tick is written. Step 6 of the switch unschedules `CRON_SCAN` (A31a); this gate, which frame 10, item 37 adds to the scan, holds a press of Scan now and a run already scheduled.
- The screen: in site mode `render_list()` draws the retired sentence in place of the scan panel and the groups form, and nothing else of the tool.
- The delete: `run()`'s first act, before the switched-off setting is read: in site mode `array( 'status' => 'retired' )`; while `WPCPM_People_Freeze::holds()`, `array( 'status' => 'frozen' )`. Their notices: `retired` the retired sentence, `frozen` `WPCPM_People_Freeze::sentence()` (the screen's `refusal()` map, `includes/tools/class-wpcpm-duplicate-finder-screen.php:104`). Nothing is read, locked or sent.

**Tests first.**

- `bin/test-track-publish.php`: in site mode, `preflight()` of a track with two new questions makes no Airtable request (the suite's client asserted unused) and answers `ready` true, `create` empty, `fields` 0 and 0, both choices `ok`; `run()` publishes it and calls no `create_field()`; `verify()` answers `wpcpm_track_site_mode` with "The site keeps the students' and mentors' record, so there is nothing to check in Airtable: a track's answers are kept on the site." letter for letter. A store refusal (a status another track holds) still refuses in site mode. Off: every existing case unchanged.
- `bin/test-duplicates-scan.php`: in site mode `start()` answers `wpcpm_sync_site_mode` with "The Student Duplicate Finder is retired: the site keeps the students' and mentors' record, and Airtable is no longer read for them." letter for letter and writes no option; `cron_scan()` and `run_tick()` make no request and book no tick. Off: unchanged.
- `bin/test-duplicate-delete.php`: frozen, `run()` answers `frozen`, takes no lock and makes no request (with `duplicate_delete_enabled` on); in site mode, `retired`, the same, its notice the retired sentence letter for letter. Off and not frozen: unchanged.
- `bin/test-duplicate-finder.php`: in site mode the tool draws the retired sentence letter for letter and no Scan now form; the `frozen` notice prints the freeze's sentence with "Monday 28 December, 02:00 UTC".
- `bin/test-sync-site-mode.php`: the source order of the four entries: the site-mode test comes before the first `WPCPM_Airtable`, `fetch_schema(`, `create_field(` and `update_option(` token.

**Mutations.** Let a publish create a field in site mode (the `create_field()` check). Let the delete send while frozen (the delete's `frozen` check). Added: read the schema in a site-mode preflight (the unused client check); let Scan now start in site mode (the scan's `start()` check).

**Keep working.** The five suites, `bin/test-track-builder.php`, `bin/test-track-store.php`, `bin/test-track-columns.php`, the layout harness on the Track Builder's publish screen and the Student Duplicate Finder, the battery.

**Hands to.** A31a (step 6 unschedules the scan; the gate holds it). Report for A51: guide note for `34-admin-operations.md`: publishing a track after the switch makes no Airtable column; the Student Duplicate Finder is retired.

**Size:** 0.5 slot. **Commit:** `People R2: once the site keeps the record, publishing a track and the duplicates tools leave Airtable alone`.

#### Task A33a (stream A, 1 slot): the whole rebuild, the stamps of step 5 and `people_views --rebuild`

**Goal.** The switch, and an Administrator after it, can rebuild every view and every account's keys from the record in one run, and the switch can set each account's stamp to its enrollment (frame 4.9; design 8.4 steps 4 and 5; R1 items 87 to 90).

**Files.** Change `includes/modules/class-wpcpm-people-views.php`, `includes/class-wpcpm-cli.php` (the `people_views` wrapper). Suites: `bin/test-people-views.php`, `bin/test-cli.php`.

**Builds.** 4.9's `rebuild_all()`, `write_stamps()` and `command()`.

- `rebuild_all( $token )`: refused with release 1's `wpcpm_people_views_off` (its sentence as `refused()` writes it) unless `may_write( $token )`. Then, in 4.9's order: `write_list()`; `write_rosters( $token )`; `write_directory( $token )`; `write_mentees()` for every live mentor record's account and for every account that holds `wpcpm_mentees` today (one `get_users()` by `meta_key`, IDs only: the views' one query of accounts by meta key, frame 10, item 45), each once, so a stale list is deleted; then `write_account_keys()` for every author of a live enrollment or mentor record, each once. Every writer is called with `$token`. It answers `list` (bool), `rosters` (the schools written), `mentors` (lists written), `accounts` (accounts whose keys were written), `refused` (account ID => error code, for `wpcpm_people_views_account` and `wpcpm_people_views_no_mentor`) and `seconds`. It reads the profile cache once per mentor and makes no network call (4.9).
- `write_stamps( $token )`: the same refusal; for each author of a live enrollment, `account_keys_for()`'s `wpcpm_student_record_id`, written with `update_user_meta()` only when it differs from the stored one; answers `accounts` (how many it looked at) and `changed`. An account that does not exist is passed over and not counted. `rebuild_all()` writes the stamp too, among the accounts' keys, so step 5 then changes none, and its count of 0 is the check that step 4 left none behind (frame 10, item 38).
- `command()`: `wp wpcredits people_views --rebuild [--yes]`. With the setting off, the error "The site does not keep the students' and mentors' record yet, so the views were not written." (release 1's sentence) and nothing written. Without `--yes`, "This rebuilds every view of the students' and mentors' record from the record. Run it again with --yes." and nothing written; with it, `rebuild_all()` with no token, then, in this order, "List view: written." or "List view: not written.", "Rosters: %d schools.", "Mentors' lists: %d.", "Accounts' keys: %d.", "Refused: %d accounts.", "Took %s seconds.", then "The views were rebuilt.", each count with its singular through `_n()` (frame 10, item 39): counts only, no name, no address, no key. The wrapper `people_views( $args, $assoc_args )` in `WPCPM_CLI` calls it, its docblock naming `--rebuild` and `[--yes]`.
- One scan per process (R1 item 88): no builder looks a person up one at a time but `account_keys_for()`.

**Tests first** (`bin/test-people-views.php`, existing, its stand-ins as they are):

- Off: `rebuild_all()` and `write_stamps()` with no token and with `'yes'` answer `wpcpm_people_views_off` and write no option and no user meta (the recording of writes is empty); release 1's refusal checks pass unchanged.
- With `FOR_SWITCH` on a site of 1,250 enrollments, 110 mentor records (100 active, 10 inactive) and 40 schools, built by the suite: the order of writes is the list view, the 40 roster options and the counts, the directory and the sponsorship index, then the mentors' lists, then the accounts' keys (the recording's first write of each kind in that order, and no mentor list after an account key); `get_posts()` of each post type is called at most twice for the whole run (one scan, read again only after a write to a post); the answer's `seconds` is a number and the suite prints it.
- An account that holds `wpcpm_mentees` today and no mentor record has it deleted, and is in `refused` as `wpcpm_people_views_no_mentor`; an inactive mentor's list is deleted and its two counts written (R1 item 85); a student whose enrollment names no school has `wpcpm_student_institution` deleted, never written empty (R1 item 72).
- An enrollment whose author is no account any more is in `refused` as `wpcpm_people_views_account` and nothing is written for it (R1 item 38).
- `write_stamps( FOR_SWITCH )`: an account stamped with a Students row ID whose enrollment key is its Students Reports ID gets the key and is counted in `changed`; one already stamped with its key is not written and not counted; a second run answers `changed` 0; after `rebuild_all( FOR_SWITCH )` on the same site, `write_stamps( FOR_SWITCH )` answers `changed` 0 (frame 10, item 38).
- Names in four scripts ("Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子") reach the directory, the lists and the program rows byte for byte.
- No request: a client that fails every request is handed nowhere and the HTTP stand-in records nothing; no email.
- `bin/test-cli.php`: with the setting off, `people_views --rebuild --yes` exits with the off sentence and writes nothing; on, without `--yes` it prints "This rebuilds every view of the students' and mentors' record from the record. Run it again with --yes." and writes nothing; with it, the seven lines of Builds in order, "Rosters: 1 school." for one school and "Rosters: 40 schools." for forty, and exit 0; no line holds an address or a key (the suite's addresses and keys searched for).

**Mutations.** Write a mentor's keys before the lists (the order check). Leave a stale list of an account with no record (the `no_mentor` check). Let the command write while the setting is off (the command's off check). Added: write the stamp when it is unchanged (the `changed` 0 check); scan every enrollment once per mentor (the `get_posts()` count).

**Keep working.** `php bin/test-people-views.php`, `bin/test-people-reader.php`, `bin/test-people-parity.php`, `bin/test-roster-index.php`, `bin/test-mentors-dashboard.php`, `bin/test-cli.php`, the battery.

**Hands to.** A31a (steps 4 and 5: `rebuild_all( FOR_SWITCH )`, `write_stamps( FOR_SWITCH )`), A33b (the writers it calls one person at a time). Report for A51: changelog "wp wpcredits people_views --rebuild rebuilds every view of the students' and mentors' record from the record, once the site keeps it."; guide note for `34-admin-operations.md`.

**Size:** 1 slot. **Commit:** `People R2: every view and account key can be rebuilt from the record in one run`.

#### Task A33b (stream A, 1 slot): one person's views rebuilt on each change

**Goal.** In site mode, every change to an enrollment or a mentor record reaches the list view, the rosters, the mentors' lists, the directory and the account's keys at once, for that person only (frame 4.9; design 4, 5, I8; R1 items 61, 64, 77).

**Files.** Change `includes/modules/class-wpcpm-people-views.php` (`init()`, `rebuild_person()`, `update_list_row()`, `roster_row()`, the listeners, the catch-up), `includes/class-wpcpm-roster-index.php` (`write_one()`, frame 10, item 40), `wpcredits-program-manager.php` (`WPCPM_People_Views::init();` in `wpcpm_bootstrap()`; the catch-up event cleared at deactivation beside the plugin's other single events). Suites: `bin/test-people-views.php`, `bin/test-roster-index.php`.

**Builds.** 4.9's `init()`, `rebuild_person()`, `update_list_row()`.

- `init()`: `add_action()` for `wpcpm_enrollment_made` (4 arguments), `wpcpm_enrollment_moved` (4), `wpcpm_enrollment_changed` (3), `wpcpm_mentor_rec_changed` (3), and for `wpcpm_people_views_catchup` (1, the key). Each listener's first act: return unless `WPCPM_People::on_site()` (frame section 2); it then calls `rebuild_person( $key, $before )`, `$before` built from the action: for `_changed`, the `from` of `institution` and of `mentor` when they are in `$changes`; for the others, `array()`. It reads the record again (R1 item 60).
- `rebuild_person( $key, $before )`: for an enrollment key (`find_by_key()`), under the person's lock (`WPCPM_Enrollments::with_lock()` of its author and address): `update_list_row( $key )`; the roster of its school and of `$before['institution']`, each through `WPCPM_Roster_Index::write_one()`; `write_mentees()` for the account of its mentor's record and of `$before['mentor']`'s record; `write_account_keys()` of its author; and `WPCPM_Students_Sync::META_PENDING` written on the account (the value the sync writes, read in its code) when the state is `pending`, deleted when it is not. For a mentor key (`WPCPM_Mentor_Records::find_by_key()`): that mentor's `write_mentees()` and `write_account_keys()`, then `write_directory()`. Every writer is called with no token, so each still refuses with the setting off. It makes no network call and never calls `write_list()` or `write_rosters()` (R1 item 64).
- A held lock: `rebuild_person()` answers `wpcpm_person_locked` and the listener queues the key for `shutdown` (one `add_action( 'shutdown', ... )` a request, keys kept in a private static list); a second refusal there schedules `wpcpm_people_views_catchup` for `time() + 60` with the key, unless one is already scheduled for it (`wp_next_scheduled()` with the args) (frame 4.9, closed by the plan).
- `update_list_row( $key )`: reads the stored list (`get_option( OPT_LIST )`); with none stored, `write_list()`; else replaces, adds or (for a removed or gone record) drops the one row, in `build_list()`'s row shape, and stores it with autoload off. Answers whether the option holds the list as now computed for that row.
- `WPCPM_Roster_Index::write_one( $institution, array $rows ): bool` (frame 10, item 40): one school's rows written whole, keeping no row for a sync's race, with that school's counts entry; the other schools and the reconciliation are left alone; `''` rewrites the rows of no school. It answers whether the option was written.
- `roster_row()` (frame 10, item 40): an enrollment with a site key (`WPCPM_People_Keys::is_site_key()` of its key) and no Students row is given a roster row whose `record_id` is its own key (frame 4.1, R1 4.8); an imported enrollment with no Students row still has none.
- The loader: `WPCPM_People_Views::init();` after `WPCPM_Person_Notes::init();` (line 333).

**Tests first** (`bin/test-people-views.php`, existing; `bin/test-roster-index.php`, existing):

- Off: each of the four actions fired by the suite with the setting off writes no option, no user meta and schedules nothing (the recording of writes is empty, and `WPCPM_People::on_site()` is the one function asked before the return, read off the listener's source).
- On: a move of an enrollment of School A to `paused` rewrites its row of the list view (state `paused`) and leaves every other row byte for byte; School A's roster option is written and School B's is not; the mentor's list and the account's keys are written.
- A change of `institution` from School A to School B: both schools' rosters are written, the row leaves A and is on B.
- A change of `mentor` from Mentor A to Mentor B: both mentors' lists are written; the student is on B's list and not on A's.
- A move to `pending`: `META_PENDING` is on the account; a move back to `enrolled`: it is deleted.
- An enrollment that names no school: `wpcpm_student_institution` is deleted, not written empty.
- `wpcpm_enrollment_made` of a site key "enrABCDEFGHIJKLMN" at School A with no Students row: its roster row is keyed "enrABCDEFGHIJKLMN" with `record_id` "enrABCDEFGHIJKLMN"; `bin/test-roster-index.php`: the row survives `clean_rows()` and is found by `read()` of School A.
- `bin/test-roster-index.php`, `write_one()`: `write_one( 'School A', $rows )` writes School A's rows exactly as given (cleaned), drops a row of School A that a sync marked touched and that `$rows` leaves out, writes School A's counts entry, and leaves School B's option, its counts entry and the reconciliation byte for byte; `write_one( '', $rows )` rewrites the rows of no school and no school's option; it answers true.
- `wpcpm_mentor_rec_changed` of a mentor made inactive: the list deleted, the counts written, the directory and the sponsorship index without that mentor.
- The person's lock held by the suite: the rebuild writes nothing in the action, runs once at `shutdown` (the suite fires it), and with the lock still held schedules one `wpcpm_people_views_catchup` at now plus 60 with the key; a second refusal of the same key schedules nothing more; the catch-up event, fired with the lock free, writes as the move would have.
- Every write of a rebuild is made while `wpcpm_person_<author>` is held (the lock stand-in's log).
- The list view row keeps no answer, note, reason, tutor or `access` ("Rampă de acces" set on the enrollment is in no option the rebuild wrote).
- One move makes no `get_posts()` call of every enrollment more than the one scan, and never builds the whole list (no `write_list()` when a list is stored).

**Mutations.** Rebuild only the new school's roster (the school A to B check). Leave the old mentor's list (the mentor A to B check). Write an empty institution stamp (the no-school check). Rebuild outside the person's lock (the lock log check). Added: let a listener act with the setting off (the off check); build the whole list on a move (the `write_list()` check).

**Keep working.** `php bin/test-people-views.php`, `bin/test-roster-index.php`, `bin/test-enrollments.php`, `bin/test-enrollment-states.php`, `bin/test-people-fill.php` (the fill fires none of the four, so no listener runs), `bin/test-institution-roster.php`, `bin/test-institution-roster-view.php`, `bin/test-roles.php`, the battery.

**Hands to.** A34 and every task that moves a screen onto the record (the views follow each change); A43a and A45a hook the same actions beside it. Report for A51: nothing a person reads changes.

**Size:** 1 slot. **Commit:** `People R2: in site mode each change rebuilds that person's views and keys`.

#### Task A31a (stream A, 1 slot): `people_switch`, the steps, their stamps and the resume

**Goal.** The controller can run `wp wpcredits people_switch` on the day: it compares once more, asks the guard, and runs the steps in order, each stamped as it ends, resuming at the first not stamped, the setting written in step 7 (frame 4.7, 4.8; design 8.1, 8.4).

**Files.** Change `includes/modules/class-wpcpm-people-switch.php` (`run()`, `steps()`, `command()`, steps 1, 4, 5, 6 and 7; `switched_at()` stays as A25 built it), `includes/modules/class-wpcpm-people-fill.php` (`run()`'s option `compare`), `includes/class-wpcpm-cli.php` (the `people_switch` wrapper). Suites: `bin/test-people-switch.php`, `bin/test-people-fill.php`, `bin/test-cli.php`.

**Builds.** 4.7's `run()`, `steps()` and `command()`, and 4.8's `compare`.

- `WPCPM_People_Fill::run( $client, array( 'compare' => true ) )`: the site-mode refusal first (A29a); the fill's lock taken and let go as a fill's; the read, the context, `complete()` and `plan()` as `command_fill()` does them, with these left out: `WPCPM_People_Files::list_page()`, `apply()`, `close()`, the code columns' store and every run row (frame 10, item 45: the comparing fill lists no files during its read, since that listing writes, and compares where the fill applies). Then each planned enrollment and mentor unit is compared with its stored post (`locate()` and `post_facts()`, the same reads `apply_enrollment()` makes): `changed` when the planned hash or the files' digest differs from the stored one, or the planned account from the stored author (R1 items 16, 117); `new` when no post holds it; `gone` the plan's `gone`. Answer: `complete`, `changed`, `new`, `gone` (counts), `keys` (the first 50 keys of `changed` then `new`, in key order), `seconds`. An incomplete read answers `complete` false and the rest zero.
- `run( $options )`: `dry`, `yes`, `actor`, `client`, `stop_after`. First: `stop_after` given while `WPCPM_Institutions_Move::rehearsal()` is false is `wpcpm_people_switch_rehearsal`, "--stop-after is for a rehearsal copy only, so nothing was run." (frame 10, item 41). Then the lock (`WPCPM_Lock::take( LOCK, 900 )`, `wpcpm_people_switch_running` with its 4.7 sentence), extended before each step, let go in a `finally`. Every step stamped: `wpcpm_people_switch_on` with its sentence, `%s` `switched_at()` in the Watch card's UTC form.
- A dry run: no lock taken, no step run, nothing stamped, no fill; it answers `lines` of `WPCPM_People_Guard::all( facts( array( 'yes' => $yes ) ) )`, one line for each condition, in order: "%1$d. Met.", or the number and the refusal's sentence; for condition 4 judged by its first half alone (`compared` false), the line adds " The comparing fill runs only in the real run, at its first step." (frame 10, item 42).
- The steps, from the first not stamped, each stamped in `OPT_STEPS` (autoload off) with `at`, `by` (the actor) and `facts` only once its work ended; a refusal stamps nothing and ends the run, `steps` saying `refused` for it:
  1. `compare`: the comparing run with `$options['client']`, then `WPCPM_People::may_turn_on( array( 'yes' => $yes, 'compared' => $answer ) )`. Facts: `complete`, `changed`, `new`, `gone`, `seconds`.
  2, 3, 8: A32a's and A32b's. Until they are built each answers `wpcpm_people_switch_step`, "This step of the switch is not built yet, so the switch stopped here.", and stamps nothing (frame 10, item 43), so no step after a missing one runs; the suites stamp 2 and 3 by hand to reach 4 to 7.
  4. `views`: `WPCPM_People_Views::rebuild_all( WPCPM_People_Views::FOR_SWITCH )`; its counts are the facts, its refusal the step's.
  5. `accounts`: `WPCPM_People_Views::write_stamps( WPCPM_People_Views::FOR_SWITCH )`; its counts the facts; after step 4 its `changed` is 0 (frame 10, item 38).
  6. `retire`: when `OPT_STEPS` holds no `kept` yet, it writes `kept` `array( 'checker_skip_airtable' => <the stored value>, 'scan' => wp_next_scheduled( WPCPM_Duplicates_Scan::CRON_SCAN ) )` first; then `WPCPM_Settings::patch( array( 'checker_skip_airtable' => true ) )` and `wp_clear_scheduled_hook( WPCPM_Duplicates_Scan::CRON_SCAN )`. A resumed step 6 never keeps again (4.7: `kept` is the earlier values).
  7. `setting`: `WPCPM_Settings::patch( array( 'people_on_site' => true ) )`, then one row through `record_program()`, kind `people_moved`, ground `system` for actor 0 else `manager`, evidence `live`, data `array( 'to' => 'site' )`, message "The students' and mentors' record moved to the site." (frame 10, item 44); a refused row puts the setting back off and answers `wpcpm_people_history`, "The change could not be written to the history, so it was not made. Try again in a while." (frame 10, item 13).
  After a step whose number is `stop_after`, the run stops, the step stamped, and answers.
- The answer: `steps` (step => `done`, `stamped before` or `refused`), `refusal` (a `WP_Error` or null), `lines`: one a step, "Step %1$d, %2$s: done." or "... stamped before." or the refusal's sentence, the step words of A27's ruling 7 ("comparing with Airtable", "the registrations of the freeze", "the emails marked as sent", "the views rebuilt", "the accounts' keys", "the Airtable tools retired", "the setting turned on", "the freeze lifted").
- `steps()`: the stored stamps by step, and `kept`.
- `command( $args, $assoc_args, $client )`: prints `WPCPM_People_Guard::airtable_steps()` first on every run but `--abandon`; then `run()` with `dry` from `--dry-run`, `yes` from `--yes`, `actor` `get_current_user_id()`, `stop_after` from `--stop-after`; prints `lines`; a refusal exits with its sentence as the error. `--abandon` calls `abandon()` once it exists (A31b); until then the error is "This step of the switch is not built yet, so the switch stopped here." (frame 10, item 43). The wrapper `people_switch( $args, $assoc_args )` in `WPCPM_CLI` calls `WPCPM_People_Switch::command( $args, $assoc_args, isset( $assoc_args['dry-run'] ) ? null : $this->seed_client() )`, its docblock naming `[--dry-run]`, `[--abandon]`, `[--yes]` and `[--stop-after=<step>]` (a rehearsal copy only).

**Tests first** (`bin/test-people-switch.php`, existing from A25, with whole-class stand-ins of `WPCPM_People_Fill`, `WPCPM_People_Guard`, `WPCPM_People_Views` when not loaded and the lock stand-in of `bin/test-people-fill.php`; `bin/test-people-fill.php` for `compare`):

- `compare` (`bin/test-people-fill.php`, on its whole-run stand-ins): a run equal to the stored record answers `complete` true, `changed` 0, `new` 0; one cell changed in Airtable answers `changed` 1 with that unit's key in `keys`; a new Students row, `new` 1. It writes no post, no meta, no run row (`runs()` unchanged), no list view, no parity report, no files list, no code columns option (the recording of writes holds only the fill's lock row, taken and released). A short read answers `complete` false. Two compares of the same rows with the real random sealer and a certificate code answer `changed` 0 (the hash is of the plain code, R1 item 118). With no `compare` option, R1's fill cases pass unchanged (the Off pin).
- `run()` with every condition passing (guard stand-in true) and steps 2 and 3 stamped by hand: steps 1, 4, 5, 6, 7 run in that order (the stand-ins' call log), each stamped after its work (the stamp's write follows the step's last write in the recording), and step 8 answers `wpcpm_people_switch_step` with "This step of the switch is not built yet, so the switch stopped here."; the setting is on; one `people_moved` row, data `to` `site`; `switched_at()` is step 7's `at`.
- The guard refusing at step 1: nothing stamped, no step after it run, the answer's `refusal` the guard's error; the comparing run was asked with `compare` true and `may_turn_on()` with `compared` its answer and `yes` false.
- The resume: a run killed after step 4's work and before its stamp (the stand-in throws after `rebuild_all()` returns) leaves step 4 unstamped; the next run starts at step 4, calls `rebuild_all()` once more and never calls the compare again; steps 1 to 3 answer `stamped before`. For each step of 1, 4, 5, 6, 7 killed between its work and its stamp, the resume runs that step once and no step twice that was stamped.
- Step 6: `kept` holds the earlier `checker_skip_airtable` (false) and the scan's next time, written before the setting is patched (the recording's order); killed after the patch and resumed, `kept` still holds false, not true; the scan's event is cleared.
- Step 7 is the only place in `run()` that patches `people_on_site`, after step 6's stamp (A25's source check runs as is); the row refused: the setting off again, `wpcpm_people_history`, step 7 unstamped.
- `stop_after` 4 on a rehearsal copy: steps through 4 stamped, 5 not; off a rehearsal copy, `wpcpm_people_switch_rehearsal` with "--stop-after is for a rehearsal copy only, so nothing was run." and nothing run.
- The lock held: `wpcpm_people_switch_running` with "The switch is running in another process. Wait until it ends, then run the command again."; the lock is extended before each step and let go after a refusal and after a thrown step.
- Every step stamped: `wpcpm_people_switch_on` with "The site already keeps the students' and mentors' record, since Monday 28 December, 00:58 UTC." (step 7 at 1798419480).
- A dry run: no lock, no stamp, no fill, no option written; its lines are twelve, one a condition in order, from a guard stand-in: "1. Met." for a condition met, "5. " and the refusal's sentence for one refused, and condition 4's line, judged with `compared` false, ending " The comparing fill runs only in the real run, at its first step."
- Steps 4 and 5 are called with `FOR_SWITCH` (the views stand-in records its token).
- `bin/test-cli.php`: `people_switch --dry-run` prints the four Airtable lines, then the twelve; `people_switch --yes` on a passing site prints the lines of steps 1 to 7 and exits with step 8's error until A32b; `--abandon` exits with "This step of the switch is not built yet, so the switch stopped here."; the wrapper hands no client to a dry run.

**Mutations.** Write the setting before step 6 (the order check of step 7 after step 6's stamp). Stamp a step before it ends (the recording order check). Let a comparing fill write a run row (the `runs()` unchanged check). Let step 6 forget the earlier value (the killed-after-patch check). Run a step twice on a resume (the resume checks). Call step 4 or 5 without `FOR_SWITCH` (the token check). Added: let the compare list files (the files list check); run a dry run's fill (the dry run check).

**Keep working.** `php bin/test-people-switch.php`, `bin/test-people-fill.php`, `bin/test-people-guard.php`, `bin/test-people-views.php`, `bin/test-cli.php`, `bin/test-settings.php`, `bin/test-roles.php`, the battery.

**Hands to.** A31b (`abandon()`, the stale tab), A32a (step 2), A32b (steps 3 and 8), A30a (`steps()`'s `kept` for `off()`), A27's Watch card (the stamps it reads). Report for A51: changelog "wp wpcredits people_switch moves the students' and mentors' record to the site in steps that resume, on the day of the move."; guide note for `34-admin-operations.md`: the steps, the dry run and the resume.

**Size:** 1 slot. **Commit:** `People R2: the switch runs its steps in order, stamped, resuming where it stopped`.

## Where the frame and the code differ

1. **The design's "no Airtable step" for `preflight()`, `run()` and `verify()`** leaves what a site-mode preflight answers to the task. The answer keys the builder screen reads (`fields`, `columns`, `choices`, `includes/tools/class-wpcpm-track-builder-screen.php:398`) are kept, with no Airtable finding; the checklist of Airtable steps (`CHECKLIST`: automation, welcome, choices) is not this task's and is drawn as today.
2. **`includes/class-wpcpm-roster-index.php` already takes a site key as a row's `record_id`** (`is_student_key()`, line 823, accepts `enr` since release 1's A12b). What leaves a site-made enrollment off every roster is `WPCPM_People_Views::roster_row()`, which answers null for an enrollment with no Students row (`includes/modules/class-wpcpm-people-views.php:690`). A33b changes `roster_row()`, and the roster index for `write_one()` (frame 10, item 40).
3. **The comparing fill cannot share `command_fill()` as it is**: it lists the files during the read (`WPCPM_People_Files::list_page()`, line 3084, a write) and applies in slices. A31a leaves the listing out under `compare` and compares instead of applying.
4. **4.9's `rebuild_all()` "for every account that holds `wpcpm_mentees` today"** needs one user query by meta key; no builder of release 1 reads accounts, so this is the views' first such query, in `rebuild_all()` only.
5. **`WPCPM_Duplicates_Scan` has no site-mode gate and its screen no retired state** in the code; design 8.7 relies on step 6's unscheduling alone. A29b adds the gate for Scan now and a run already on the clock.
6. **Steps 2, 3 and 8 do not exist when A31a is built** (frame 10, item 43).

## Rulings applied

Each by the controller, 27 November 2026.

1. `verify()` in site mode answers `wpcpm_track_site_mode` with its sentence; a site-mode preflight keeps the screen's answer keys with no Airtable finding (frame 10, item 36; difference 1).
2. The Student Duplicate Finder's retired sentence, on its screen, for a scan and for a delete; A29b gates the scan too (item 37; difference 5).
3. Both steps write the stamp: step 4's `rebuild_all()` among the keys, step 5's `write_stamps()` again, its count of 0 the check (item 38).
4. `people_views --rebuild` prints the lines written in A33a (item 39).
5. `WPCPM_Roster_Index::write_one()`, and `roster_row()` answers an enrollment with no Students row (item 40; difference 2).
6. `--stop-after` off a rehearsal copy answers `wpcpm_people_switch_rehearsal` with its sentence (item 41).
7. The dry run's lines, one a condition, with condition 4's added words (item 42).
8. Steps 2, 3 and 8, and `--abandon`, answer `wpcpm_people_switch_step` until built (item 43; difference 6).
9. Step 7's history message (item 44).
10. The comparing fill lists no files and compares where the fill applies; `rebuild_all()` makes the views' one query of accounts by meta key (item 45; differences 3 and 4).
