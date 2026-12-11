# Students and mentors off Airtable, release 2: the steps of stream B, Friday 4 and Monday 7 December (A42a, A42b, A40a, A40b, A43a, A43b, A44b, B23, A26b)

The frame's sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Every path is written in full. "The frame" is `docs/plans/2026-11-27-students-and-mentors-release-2.md`, with its section 10 (the amendments, binding); "the design" is `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md`; "R1" is `docs/plans/2026-11-27-students-and-mentors-release-1.md`; "B1's file" and "B2's file" are `docs/plans/2026-11-27-students-and-mentors-release-2-steps-b1.md` and `-steps-b2.md`. Every question this file first asked was ruled by the controller on 27 November (the frame's section 10, items 68 to 80); each ruling is written into its task, and "Rulings applied" at the end lists them. Every test of the mode is `WPCPM_People::on_site()` and every test of the freeze `WPCPM_People_Freeze::holds()`, each guarded by `class_exists()` (frame 2, 4.5); every key test on a value read from a post, a row or a request is made on `trim( (string) $value )` and pins a padded value (R1 item 3).

The non-Latin names every task that stores or prints a name uses: "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子".

## Friday 4 December

#### Task A42a (stream B, 1 slot): activation makes a mentor record

**Goal.** In site mode an Administrator's The course is completed, or the Mentor Status Checker's daily check, makes a selected applicant a mentor on the site's record, with no Airtable row; during the freeze it refuses and the application stays selected (design 3.6, 9.7; frame 4.16, first bullet).

**Files.** Change `includes/modules/class-wpcpm-mentor-activation.php` (`activate_held()`, `retry_held()`, a new private `make_record()`), `includes/modules/class-wpcpm-mentor-application-queue.php` (`handle_complete()`, `handle_airtable()`, `messages()`: Where the frame and the code differ, item 1); suites `bin/test-mentor-activation.php` (its freeze checks among them, frame 3.2), `bin/test-mentor-application-queue.php` if present, else the queue's checks in `bin/test-mentor-activation.php`. Must not touch `includes/modules/class-wpcpm-mentor-records.php` (B29's, merged), `bin/test-people-freeze.php` (A's), `includes/modules/class-wpcpm-mentors-sync.php` (A's).

**Builds.** 4.16's first bullet, through 4.3's `WPCPM_Mentor_Records::insert( array $fields, $actor, $ground, $source )` with `$source` `activation` (frame 10, item 11).

- `activate()` and `retry_airtable()`: first, before the application's lock, `if ( WPCPM_People_Freeze::holds() )`: nothing is read or written and the answer is the outcome `frozen` with `message` the sentence of `WPCPM_People_Freeze::refusal()` (frame 10, item 69). The application stays selected.
- `activate_held()` in site mode, in this order (this plan's choice, keeping today's order of the account before the record): the state checks as today; `find_account()` as today; `holder_by_address()` is not called and no `WPCPM_Airtable` is made (Where the frame and the code differ, item 2); the found account's record is `WPCPM_Mentor_Records::for_user()`, and an account with an active record that holds the Mentor role (or is an Administrator's) is filed as already a mentor by `file_already_mentor()` with its key as `$record`, as today; an account with an inactive record is set back to active by `WPCPM_Mentor_Records::set_state( $key, 'active', array( 'actor' => $actor, 'ground' => $actor > 0 ? 'manager' : 'system' ) )`, its `application` patched to the post ID by `patch()`, and the outcome is `activated` with `linked` true (frame 10, item 68). Else a key from `WPCPM_People_Keys::mint_mentor()` (an `Exception` there: the outcome `no-account` with "The site could not make a key for the mentor, so the application stays selected. Try again in a minute." (frame 10, item 69), nothing written; R1 item 4, said in the docblock); then `WPCPM_Mentor_Provision::provision()` with `record_id` the new key, so the account holds it in `wpcpm_mentor_record_id`; then `make_record()`; then the application filed and the invitation queued as today. `USER_ROW_PENDING` is not written in site mode (no row is owed), `USER_ACTIVATED_AT` is.
- `make_record( $post, $key, $user_id, $actor )`: `insert()` with `key`, `user_id`, `state` `active`, `since` `time()`, `application` the post ID, `airtable` the application's `WPCPM_People_Move::META_IMPORTED` value when it passes `WPCPM_People_Keys::is_mentor_key()` (else not given), and, from the application by the map of `WPCPM_Mentor_Airtable_Row::ANSWERS`: `name` (`WPCPM_Typed_Text::mail_text()` of `name_of()`), `email` (`email_of()`), `profile` (`WPCPM_Mentor_Application::profile_url( handle_of() )`), `country` (the name as typed), `languages` and `expertise` (the names, a list), `hours` (text), `answers` (column name of `WPCPM_Mentors_Sync::fields()` for `mentor_teacher` and `mentor_anything` => the text, non-empty only) and `sponsorship` (the same for `mentor_sponsored`, `mentor_sponsor_text`, `mentor_wants_sponsor`, as the fill stores it; frame 10, item 70). An `insert()` refusal: the account made is kept (as a refused Airtable row keeps it today), the application stays selected, `META_PROBLEM` holds "The mentor record could not be made, so the application stays selected. Try again in a minute." (frame 10, item 69), and the outcome is `no-account` with that sentence; the refusal's own words are never printed (R1 item 45).
- `keep_row()` in site mode keeps `array( 'state' => 'site', 'how' => 'create', 'record' => $key )` (this plan's choice), so `row_unwritten()` is false, `retry_offered()` is false and "Write the Airtable row again" is not drawn; the application's history gains no Airtable event. `activated_sentence()` gets no error. With the setting off, all as today.
- The queue (`includes/modules/class-wpcpm-mentor-application-queue.php`): `handle_complete()` and `handle_airtable()` check the freeze right after `begin()` (the nonce and the capability), keep the typed note through `WPCPM_Typed_Text::keep_box()` as `note()` keeps a refused one, and leave with the new notice `mapp-frozen` (frame 10, item 69), an `error` whose sentence is `WPCPM_People_Freeze::sentence()`; `handle_airtable()` in site mode leaves with `mapp-airtable-not-needed` and its existing sentence.

**Tests first** (`bin/test-mentor-activation.php`, extended; its own stand-ins of lines 46 to 229 and its recording `WPCPM_Airtable`; `WPCPM_People`, `WPCPM_People_Freeze`, `WPCPM_People_Keys` and `WPCPM_Mentor_Records` loaded real, each stood in whole only when `class_exists()` says it is not loaded; `do_action()` recorded):

- Off and not frozen: a recording of `activate()` for `activated` (row created), `activated` with the row refused, `already-mentor` and `no-account`, taken on the unchanged code, is the same after the change: every Airtable request, user meta, post meta and event; and `WPCPM_Mentor_Records::insert` is never called (the recording stand-in's log empty).
- Frozen, setting off: `activate()` answers `outcome` `frozen` and `message` "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00 UTC. What you typed is kept, so you can save it then." for an account with no zone; the application is `selected`, no lock row was taken, no Airtable request, no user meta; `retry_airtable()` on an active one answers the same.
- Site mode, the applicant "Źdźbło Łąkowe", `zdzblo@example.org`, country "Polska", languages "Polski" and "English", hours 4, teacher "No", anything "Weekends only", sponsored "Yes", company "Example Co": one `insert()` with source `activation`, state `active`, `application` the post ID, `user_id` the account made, a key matching `/^mnt[A-Za-z0-9]{14}\z/`, `languages` `array( 'Polski', 'English' )`, `answers` keyed "Teacher from a participating institution?" and "Anything else you’d like us to know?", `sponsorship` keyed "Sponsored" and "Sponsor company"; the account's `wpcpm_mentor_record_id` is the key; no `USER_ROW_PENDING`; the recording client records no request; the outcome `activated`, `airtable` '', `message` ''.
- Site mode, an application carrying `WPCPM_People_Move::META_IMPORTED` " recMNT00000000001 " (padded): `airtable` `recMNT00000000001`; one carrying "nonsense": no `airtable` field given.
- Site mode, the other three names stored byte for byte through `WPCPM_Mentor_Records::get()`: "Pădure Înaltă", "الواحة الخضراء", "架空 花子".
- Site mode, the account already holding an active record and the Mentor role: `already-mentor`, no `insert()`, nothing sent. Holding an inactive record `mntSITE0000000002`: no `insert()`, one `set_state()` to `active`, one `patch()` of `application` to the post ID, the outcome `activated` with `linked` true.
- Site mode, `insert()` stood in to refuse `wpcpm_mrec_twice`: the outcome `no-account` with "The mentor record could not be made, so the application stays selected. Try again in a minute.", the application `selected`, the refusal's words in no meta and no message; `mint_mentor()` stood in to throw: `no-account` with its sentence and no `provision()` call.
- Site mode: `row_unwritten()` is false after an activation, and the queue's Activated view draws no "Write the Airtable row again" (a drawing searched for the label); `retry_airtable()` answers `not-needed`.
- The queue, frozen: a hand-made post to `handle_complete()` with the note "Ünïcode note" leaves `mapp-frozen` with the freeze's sentence, the note kept for the box `complete`, the application `selected`.
- Off: no file under `includes/` but `includes/modules/class-wpcpm-mentor-activation.php` calls `WPCPM_Mentor_Records::insert(` (B29's source check, its list widened by this task, naming itself).

**Mutations.** Write an Airtable row in site mode (the recording client). Make a second record for the account (the active-record check). Leave the application activated on a refusal (the refused-`insert()` check). Make a record with no name or address (the field checks). Added: insert a second record for an account with an inactive one (the inactive-record check); check the freeze after the lock (the "no lock row" check); write `USER_ROW_PENDING` in site mode (its check); store an unpadded imported ID untrimmed (the padded check).

**Keep working.** `bin/test-mentor-provision.php`, `bin/test-mentor-checker.php`, `bin/test-mentor-application.php`, `bin/test-mentor-records.php`, `bin/test-mentors-sync.php`, the battery.

**Hands to.** A42b (the outcome `frozen`, the site-mode `keep_row()`), A43b (the `wpcpm_mentor_rec_changed` that `insert()` fires), B12a to B12c (records made here). Nothing for the loader. Changelog: none (nothing changes with the setting off). Guide note for A51 (`docs/sections/63-admin-steps-mentors.md`): in site mode The course is completed makes the mentor's record on the site, and no Airtable row is written.

**Size:** 1 slot. **Commit:** `People R2: in site mode activation makes the mentor's record on the site, and waits during the freeze`.

#### Task A42b (stream B, 1 slot): the provisioning, the mentor row and the checker on site rows

**Goal.** In site mode the Mentor Status Checker reads only the site's selected applications and promotes through the activation; while frozen its daily run skips and no promote writes; the mentor row's check command writes nothing (design 9.7; frame 4.16, second bullet).

**Files.** Change `includes/modules/class-wpcpm-mentor-provision.php` (no code change unless a check below needs one: `provision()` takes the site key as `record_id` as it is), `includes/modules/class-wpcpm-mentor-airtable-row.php` (`check_row()`), `includes/tools/class-wpcpm-mentor-checker-runner.php` (`reads_airtable()`, `verify_and_promote()`, `promote()`, `run_cron()`), `includes/tools/class-wpcpm-mentor-checker.php` (`ajax_promote()`, `ajax_promote_all()`, `ajax_start_run()`); suites `bin/test-mentor-provision.php`, `bin/test-mentor-checker.php`, `bin/test-people-keys.php` (3 rows). Must not touch `includes/class-wpcpm-cli.php` (A's: `check_row()`'s caller prints its `error` as it is).

**Builds.** 4.16's second bullet.

- `reads_airtable()` answers false in site mode, so `get_mentors_to_check()` reads `site_rows()` only (the constructor's `new WPCPM_Airtable()` makes no request and stays).
- `verify_and_promote( $record_id )` in site mode: a key that is not an application's (`application_of()` 0) is a `WP_Error` `wpcpm_sync_site_mode` with 4.8's "The site keeps the students' and mentors' record since %s. Nothing was read." (%s the switch's time in the Watch card's UTC form, or "the switch" with no stamp, frame 10, item 15), before any request. `promote()` while frozen and in site mode: the same error, or `WPCPM_People_Freeze::refusal()`, before `read_mentor()`.
- `run_cron()`: while frozen it returns at once and fires neither action. In site mode it runs as today on site rows.
- `ajax_promote()`, `ajax_promote_all()` and `ajax_start_run()` with apply: while frozen, after `verify_ajax()`, `wp_send_json_error()` with `WPCPM_People_Freeze::sentence()`; nothing is promoted. A check without apply still runs (reading goes on, frame 2).
- `check_row()`: first, while frozen, `error` is `WPCPM_People_Freeze::sentence()`; in site mode, 4.8's site-mode sentence above; nothing is fetched or written, `record` ''.
- The three key tests of `bin/test-people-keys.php`'s A42 rows (`rows_by_email()`, `first_record_id()`, `ajax_promote()`) test a Mentors row ID Airtable sends back or a promote of one with the setting off; they move from `$still` to `$not_a_key` with that reason, no code changed (frame 10, item 71).

**Tests first** (`bin/test-mentor-checker.php`, extended; its `Options_Table`, its recording `WPCPM_Airtable` of line 270, its `Json_Sent`; the freeze and the reader real or stood in as A42a's):

- Off and not frozen: a recording of `run_all( true )` with one site row and two Airtable rows, of `verify_and_promote()` on a `rec` key and of `ajax_promote()`, taken on the unchanged code, is the same after the change.
- Site mode: `run_all( true )` makes no Airtable request (the recording empty) and checks the site row; `verify_and_promote( 'recMNT00000000001' )` answers `wpcpm_sync_site_mode` with its sentence and no request; `verify_and_promote( 'app-7' )` activates through `WPCPM_Mentor_Activation::activate()` (its stand-in's log); `verify_and_promote( 'mntSITE0000000001' )` is the same refusal as a `rec` key.
- Frozen: `run_cron()` with `cron_enabled` fires no `wpcpm_checker_cron_completed` and records no request; `ajax_promote()` answers the error with the freeze's sentence; `ajax_promote_all()` likewise; `promote( 'recMNT00000000001' )` answers `wpcpm_people_frozen`, no request.
- `check_row( 'check@example.org', $client )` while frozen: `error` "The program's records are being moved to this site. Saving is paused until Monday 28 December, 02:00 UTC. What you typed is kept, so you can save it then.", `record` '', no request; in site mode the site-mode sentence, no request.
- `bin/test-mentor-provision.php`: `provision()` with `record_id` `mntSITE0000000001` stamps the account with it and links by address as for a `rec` ID.
- `bin/test-people-keys.php` (counts read again on the day, with A37's, A41a's and B9a's commits on the branch): the three A42 rows leave `$still` for `$not_a_key` with the reason "a Mentors row ID Airtable sends back, read with the setting off only"; `count( $still )` and its calls drop by 3, `count( $not_a_key )` and its calls rise by 3, the calls found are unchanged; the rows by task lose `A42`.

**Mutations.** Read the Mentors table in site mode (the recording client). Promote while frozen (the frozen `ajax_promote()` check). Take a `mnt` key for an application's (the `mntSITE` refusal). Added: let the cron run while frozen (the action check); let `check_row()` fetch the schema while frozen (its no-request check).

**Keep working.** `bin/test-mentor-activation.php`, `bin/test-mentor-checker-slack.php` if present, `bin/test-cli.php`, the battery.

**Hands to.** A55 (the recording client finds nothing here). REPORT for A: none for the loader; for `includes/class-wpcpm-cli.php`, nothing (the command prints `check_row()`'s `error` as it is). Changelog: none. Guide note for A51 (`docs/sections/63-admin-steps-mentors.md`): in site mode the Mentor Status Checker reads the site's applications only.

**Size:** 1 slot. **Commit:** `People R2: in site mode the Mentor Status Checker reads the site's applications only, and nothing promotes during the freeze`.

#### Task A40a (stream B, 1 slot): the school's check against the record

**Goal.** In site mode a school's list, and its single-student form, are checked against the site's record with no Airtable request; a member learns everything about their own roster and nothing about anyone else; and each member has an allowance of their own (design 9.3; frame 4.15, 8.3).

**Files.** Change `includes/modules/class-wpcpm-institution-import.php` (new `check_against_record()`, `HELD_PER_DAY`, `rows_used_by()`, `held_used_by()`, `claim_held()`, `may_check()`, `claim_rows()`), `includes/modules/class-wpcpm-institution-import-form.php` (`handle_check()`); suites `bin/test-institution-import.php`, `bin/test-institution-import-form.php`. Must not touch `includes/class-wpcpm-roster-index.php` or `includes/modules/class-wpcpm-enrollments.php` (A's).

**Builds.** 4.15's first four bullets: `WPCPM_Institution_Import::check_against_record( array $rows, $institution, array $settings ): array` exactly; `check_against_base()` is unchanged.

- `check_against_record()` judges, for each row at `OK`, in today's order (`judge()`): this school's own roster first, read from the record through `WPCPM_People::roster_rows( $institution )` (an enrollment at this school, current or not, whose address is the row's in lower case): `EXISTS_HERE` with `name`, `status` (the state's one word, `WPCPM_Enrollment_States::words()`), `start` and `record` (the key), as today; then `NEAR_NAME` against the same rows, as today. A row known anywhere else (an enrollment of any state held by the address or by an account with the address, at another school or none, `WPCPM_Enrollments::by_email()`; a username on another person's enrollment; a registration at `written` or `waiting` holding the address, `WPCPM_Student_Registration::held_for()`; a mentor record with the address; an account of any kind, `get_user_by( 'email' )`) keeps the verdict `OK` and gains `held` true and `manager_reason` one of `enrollment elsewhere`, `username on a record`, `registration`, `mentor record`, `account on this site` (this plan's words, never shown to a member). `detail` stays `array()`. It makes no Airtable request and builds no client.
- The preview: a held row is drawn by `sentence_for()` and `row_cells()` exactly as an unknown row, "Ready to create.", and counted by `counts()` as `ok`; no member's page prints `held` or `manager_reason` (they live on the staged batch only).
- `handle_check()` in site mode calls `check_against_record( $rows, $institution, $settings )` and makes no `WPCPM_Airtable`; with the setting off, `check_against_base()` as today. The single-student route posts to the same handler (`single_row_text()`), so it goes through it too.
- The limits: `CHECKS_PER_HOUR` and `ROWS_PER_DAY` stay per school. In site mode `may_check( $institution )` also claims `WPCPM_Ceiling::key( 'import-check-member', $user_id )` against `CHECKS_PER_HOUR` and refuses `rows_used_by( $user_id ) >= ROWS_PER_DAY`, and `claim_rows()` also claims `import-rows-member` for the member, all or none (a member refused undoes the school's claim with `WPCPM_Ceiling::release()`; this plan's choice). `$user_id` is `get_current_user_id()`, passed as a new optional last argument `$user_id = 0` of both (0 claims per school only, as today).
- `const HELD_PER_DAY = 10;` In site mode `may_check()` refuses with `too_often` (the sentence it has today, "That is several checks in a short time. Try again in an hour.") once `held_used_by( $user_id ) > HELD_PER_DAY`. `claim_held( $user_id, $count )` adds `$count` to `WPCPM_Ceiling::key( 'import-held-member', $user_id )` over `DAY_IN_SECONDS` with no limit (`PHP_INT_MAX`); A40b calls it at confirm. The refusal is also told for Administrators (frame 10, item 72): one `WPCPM_Institution_Audit::record()` row on the institution, kind `WPCPM_Institution_Import::LOG_REFUSED = 'import_refused'` (a constant of the import's own class), the member as actor, ground `member`, data `array( 'held' => <the member's count> )`, message `sprintf( "A list check was refused: this member's lists held more than %d students known elsewhere today.", HELD_PER_DAY )`. `record()` takes any kind that is not empty (`includes/modules/class-wpcpm-institution-audit.php:611` to `615`), so nothing is handed over.

**Tests first** (`bin/test-institution-import.php` and `bin/test-institution-import-form.php`, extended; their `Fake_Airtable` recording every request; `WPCPM_People` and `WPCPM_Enrollments` real with the record stood up in posts, or stood in whole only when not loaded; the real `includes/class-wpcpm-ceiling.php` with its clock for tests):

- Off: every existing check of `check_against_base()`, the preview and the limits passes unchanged; a drawing of a preview with one row of each verdict, taken on the unchanged code, is byte for byte the same; a member's second school claims nothing per member.
- Site mode: no request is recorded for a list of five rows. A row whose address has an enrollment at this school: `EXISTS_HERE`, "Already on your roster: Źdźbło Łąkowe, Enrolled."; a near name: `NEAR_NAME` as today.
- Site mode, five rows known elsewhere (an enrollment at another school; one at no school; "pad@example.org" whose username "padure" is on another person's enrollment; an address with a waiting registration; a mentor record's address; a Subscriber account) and one unknown row: each of the six draws "Ready to create." and the same markup byte for byte (the six rows' cells compared, line numbers apart); `counts()` answers `ok` 6; each known row holds `held` true and its `manager_reason`; the rendered page holds no "held", no reason and no `blocked`.
- Site mode, a member of two schools: five checks at school A and the sixth at school B: refused `too_often`; 600 rows at A, then one row at B: refused `rows_today`, and the school's claim at B released (its count unchanged).
- Site mode: `claim_held( 9, 11 )`, then `may_check()` for member 9: refused `too_often` with its sentence, and one history row of kind `import_refused`, actor 9, message "A list check was refused: this member's lists held more than 10 students known elsewhere today."; after `claim_held( 9, 10 )` alone: allowed, no such row.
- The single-student form in site mode reaches `check_against_record()` (no request, the same held drawing).

**Mutations.** Draw a held row differently in any byte (the byte-equal drawing). Count held rows in the preview (`counts()` 6). Claim the limit per school only (the two-schools checks). Added: build an Airtable client in site mode (the recording); show a reason on the page (the "no reason" search).

**Keep working.** `bin/test-institution-create.php`, `bin/test-institution-roster.php`, `bin/test-ceiling.php` if present, the battery.

**Hands to.** A40b (`check_against_record()`, the `held` mark, `claim_held()`, `held_used_by()`). Nothing for the loader. Changelog: none. Guide note for A51 (`docs/sections/51-institution-students.md`): in site mode a row known elsewhere looks ready in the preview and is not enrolled on confirm.

**Size:** 1 slot. **Commit:** `People R2: in site mode a school's list is checked against the site's record, and tells a member nothing about other schools`.

#### Task A40b (stream B, 1 slot): the school's import makes enrollments

**Goal.** In site mode a school's confirmed list makes enrollments at Enrolled on the offered track, with no mentor and no Airtable request; a held row makes none and the summary says so in one sentence; a retry never makes a row twice; during the freeze no batch starts (design 9.3; frame 4.15, last two bullets).

**Files.** Change `includes/modules/class-wpcpm-institution-create.php` (`create_slice()`, `run_rows()`, `recheck()`, `announce()`, `finish()`, `tally()`, a new `ROW_HELD`), `includes/modules/class-wpcpm-institution-import-form.php` (`handle_confirm()`, `handle_continue()`, `render_outcome()`, `render_exceptions()`, `summary_sentence()`); suites `bin/test-institution-create.php` (its freeze checks among them, frame 3.2), `bin/test-institution-import-form.php`. Must not touch `includes/modules/class-wpcpm-enrollments.php` or `includes/class-wpcpm-roster-index.php` (A's).

**Builds.** 4.15's `run_rows()` and summary.

- The freeze: `handle_confirm()` and `handle_continue()`, right after the nonce and the policy, leave with a new status `frozen` whose sentence is `WPCPM_People_Freeze::sentence()`; `create_slice()` (the tick's path) answers `outcome( 'frozen', $batch['state'], $batch['rows'] )` before the lock and creates nothing, and the tick reschedules as for `locked` (this plan's choice: the batch waits, never parks).
- `create_slice()` in site mode builds no `WPCPM_Airtable`; `recheck()` calls A40a's `check_against_record()`; a pending row that comes back `held` (its address gained an enrollment since the check) becomes `ROW_HELD` (`const ROW_HELD = 'held'`, this plan's choice), never `ROW_BLOCKED`, and gets no `changed` mark, so no "Checked again" sentence reveals it.
- `run_rows()` in site mode, for each pending or creating row: a staged `held` row becomes `ROW_HELD` and makes nothing. Else: the row's `enrollment` (this plan's name) is read; when empty a key from `WPCPM_People_Keys::mint_enrollment()` is written into the batch row (`save_rows()`) before the insert (an `Exception` there: the row stays pending, the slice halts and reschedules, R1 item 4 said in the docblock); a row in `creating` whose `enrollment` is held by a post (`WPCPM_Enrollments::find_by_key()`) is stamped and not made again. Then `WPCPM_Enrollments::insert()` with `key`, `user_id` 0, `state` `enrolled`, `name`, `email` (`email_key`), `username` (`handle`, when given), `institution` the batch's, `track` the key of the live track whose status the batch's `status` names (as A41a maps it, frame 10, item 50; none matching: the row `ROW_FAILED` with "This row's program is not a live track." (frame 10, item 75)), `start` and `end` the batch's, `tutor` `array( 'name' => <the row's tutor>, 'email' => '', 'official' => array() )` when given, no `mentor`; actor the batch's actor, ground the slice's ground, source `import`. Answers: a post ID, the row is stamped (`state` `created`, `record_id` the key); `wpcpm_enr_current` (a current enrollment appeared meanwhile), the row `ROW_HELD`; `wpcpm_person_locked`, the row stays `creating` and the slice halts; any other refusal, `ROW_FAILED` with "The site could not enroll this student. An Administrator can see why." (frame 10, item 75), never the refusal's words (R1 item 45).
- `announce()` in site mode writes no roster row (the roster follows `wpcpm_enrollment_made`, A33b; frame 10, item 73) and raises no request until B30 (frame 10, item 74) gives `WPCPM_Institution_Request` an enrollment's key. `finish()` in site mode writes its `import_created` row with the message "Import finished: %1$s created, %2$s held, %3$s failed." and data `batch`, `created`, `held`, `failed` and `held_rows` (each held row's line number and `manager_reason`, no name or address; frame 10, item 73). Each held row keeps its line, `name`, `email_key` and `manager_reason` in the batch's rows (`META_ROWS`), which no member's page draws, for B30.
- `tally()` gains `held`. The outcome page: held rows are not listed one by one; the summary gains, in site mode, after today's line, "%d student was not enrolled from here. An Administrator has been told and will write to you." / "%d students were not enrolled from here. An Administrator has been told and will write to you." (frame 4.15, through `_n()`), only when `held` is above 0. With the setting off every sentence is today's: none of today's names Airtable (Where the frame and the code differ, item 4).
- `handle_confirm()` in site mode calls `WPCPM_Institution_Import::claim_held( $actor, <the staged held rows> )` once, and `recheck()` claims one for each row it turns `ROW_HELD`, against the batch's actor.

**Tests first** (`bin/test-institution-create.php`, extended; its `Fake_Airtable` of line 216 recording every request, its `Lost` exception for a lost answer; `WPCPM_Enrollments` and `WPCPM_People_Freeze` real when loaded, else stood in whole with `insert()` recording its arguments):

- Off and not frozen: a recording of a three-row batch, created whole, one row refused by the base and one lost answer recovered by `find_created()`, taken on the unchanged code, is the same after the change: every request, row state and roster call.
- Frozen: `handle_confirm()` leaves `frozen` with the freeze's sentence and the batch stays `staged`; `create_slice()` answers `frozen`, creates nothing, records no request, and schedules the next tick.
- Site mode, a batch of four for school `recSCH00000000001` on the live track `track-a`, names "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子": four `insert()` calls, each `state` `enrolled`, `user_id` 0, `institution` the school, `track` `track-a`, no `mentor`, source `import`, actor and ground the batch's; each key written to its batch row before its insert (the saved rows read between the two); no Airtable request; the names stored byte for byte.
- A retry: a row left `creating` with its `enrollment` key held by a post is stamped with that key and no second `insert()` is recorded; a row left `creating` whose key is held by no post is inserted once with the same key.
- Held: a staged held row and a row whose address gained a current enrollment before the slice (`check_against_record()` marks it): neither is inserted, both are `held`, neither carries `changed`; the summary reads "Done: 2 students created, 0 blocked, 0 failed. Nobody has been emailed. 2 students were not enrolled from here. An Administrator has been told and will write to you."; with one held, the singular sentence; `held_used_by( actor )` is 2; the `import_created` row reads "Import finished: 2 created, 2 held, 0 failed.", its `held_rows` holding the two line numbers and reasons and no name or address (the fixture names and addresses searched for)
- `insert()` refusing `wpcpm_enr_current` for one row: that row `held`; refusing `wpcpm_enr_write`: `failed` with "The site could not enroll this student. An Administrator can see why." and the refusal's words in no row field.

**Mutations.** Make a row twice on a retry (the retry checks). Enroll a held row (the held checks). Start a batch while frozen (the frozen checks). Name Airtable in the summary (the summary sentences, read whole). Added: write the key after the insert (the read-between check); mark a held row `changed` (its check).

**Keep working.** `bin/test-institution-import.php`, `bin/test-institution-roster.php`, `bin/test-institution-history.php`, the battery.

**Hands to.** A48a (enrollments made by an import, at Enrolled with no mentor), A43a (`wpcpm_enrollment_made` at `enrolled`, source `import`, makes the accounts), A33b (the roster). B30 follows this task (frame 10, item 74): it takes the batch, the count of its held rows, and each held row's line, name, address and reason, kept in the batch's rows where an Administrator's page can read them and no member's can; it makes `announce()`'s site-mode branch raise `KIND_ADD` with the enrollment's key and adds `raise_held()` for a list that held rows. Until B30, that branch raises nothing. Nothing for the loader. Changelog: none. Guide note for A51 (`docs/sections/51-institution-students.md`): in site mode an import enrolls each student on the site at once; a row known elsewhere is not enrolled, and an Administrator writes to the school.

**Size:** 1 slot. **Commit:** `People R2: in site mode a school's import enrolls each student on the site, never twice, and holds back rows known elsewhere`.

## Monday 7 December

#### Task A43a (stream B, 1 slot): an enrollment's account

**Goal.** In site mode a student enrolled on the site gets an account: the one stamped with the key, else the one at the address if it may be adopted, else a new one, invited while invitations are on (design 9.6; frame 4.11).

**Files.** Create `includes/modules/class-wpcpm-people-accounts.php`, `bin/test-people-accounts.php`. Must not touch the loader (handed over), `includes/modules/class-wpcpm-students-sync.php` or `includes/modules/class-wpcpm-enrollments.php` (A's).

**Builds.** 4.11's class: `init()` and `follow( $key )`, signatures exactly; `follow_mentor()` is A43b's.

- `init()` hooks `follow()` to `wpcpm_enrollment_made` (four arguments) and `wpcpm_enrollment_moved` (four), through two small public callbacks that read only the key and the state (this plan's choice). Every callback returns at once unless `WPCPM_People::on_site()`, before it reads anything (frame 2, 4.1). The fill fires none of the actions.
- `follow( $key )` acts only on an enrollment read again from `WPCPM_Enrollments::get( find_by_key( $key ) )` (never what the action carried, R1 item 60) at `enrolled` with `user_id` 0; any other answers `array( 'account' => <its author>, 'made' => false, 'adopted' => false, 'role' => '' )`. In order: the account stamped `wpcpm_student_record_id` equal to the key (one `get_users()` by meta, exactly); else the account whose address is the enrollment's, compared exactly in lower case (`get_user_by( 'email' )`, then `strtolower()` equality, R1 item 26), put through `WPCPM_Students_Sync::adoption_block()`; never by a login or a username. An account holding `WPCPM_Roles::CAP_MANAGE` is never adopted or changed (answer `wpcpm_accounts_manager`, "This address belongs to an Administrator's account, so no student account was given." (frame 10, item 76)). A fenced account: a `WP_Error` `wpcpm_accounts_fenced`, "The address belongs to an account that cannot be a student's, so no account was given.", and one history row (`WPCPM_Institution_Audit::record_enrollment()`, `enrollment_changed`, ground `system`, data `array( 'fenced' => true )`, that sentence as its message; frame 10, item 76), the enrollment left held by its address. With none found: a login by a private twin of the students sync's rule, `WPCPM_Students_Sync::unique_login()` (the username, else the address's local part cleaned to `[a-z0-9._-]`, then `sanitize_user( ..., true )`, "student" when empty, a number from 2 added while taken; frame 10, item 76), `WPCPM_Roles::insert_user()` with the Student role, a password of 24, the display name and nickname the enrollment's name, `user_url` `WPCPM_Mentor_Application::profile_url( username )` when the enrollment holds one; `WPCPM_Mail::queue_invite()` only for an account made here and only while `send_welcome_email` is on. An adopted account gains the Student role unless it holds it (`add_role()`). Then `WPCPM_Enrollments::assign_account( $post_id, $user_id, 0, 'system' )`, called holding no person's lock (it takes the address's and the account's, not re-entrant); its refusal is the answer, unchanged in code, and a made account is kept (this plan's choice: the next move or the switch's step 5 stamps it). Then the account's `wpcpm_student_record_id` is the key.
- `random_int()` throwing inside `insert_user()`'s password: the `Exception` reaches no caller; the answer is `wpcpm_accounts_made` "The student account could not be made. Try again in a minute." (frame 10, item 76), nothing made (R1 item 4, in the docblock).
- No history row of its own for an account given: `assign_account()` writes "Given the student's account." (frame 10, item 12).

**Tests first** (`bin/test-people-accounts.php`, new; modeled on `bin/test-institutions-accounts.php` for the user stand-ins (`get_users()`, `get_user_by()`, `insert_user()`, roles) and on `bin/test-enrollments.php` for the lock and the audit; `WPCPM_Enrollments`, `WPCPM_People`, `WPCPM_People_Keys`, `WPCPM_Lock` and the real audit loaded; `WPCPM_Students_Sync` stood in whole with today's `adoption_block()` body only when not loaded; `WPCPM_Mail::queue_invite()` recorded):

- Off: each of the two actions fired for an enrolled enrollment with no account, with the setting off: no user made, no meta, no role, no invitation, no history row, and no `get_users()` recorded.
- Site mode, an enrollment `enrSITE0000000001` at `enrolled`, held by "zdzblo@example.org", name "Źdźbło Łąkowe", no account anywhere: one account made, login "zdzblo", role Student, display name "Źdźbło Łąkowe"; with `send_welcome_email` on one `queue_invite()`, off none; the enrollment's author is the account; one "Given the student's account." row; the account's stamp is the key; the answer `array( 'account' => <id>, 'made' => true, 'adopted' => false, 'role' => 'given' )`.
- The stamp first: an account stamped " enrSITE0000000001 " (padded) is not the stamp's (compared exactly); one stamped `enrSITE0000000001` is used, even with another account at the address.
- Adoption: a Subscriber at " Zdzblo@Example.ORG " is adopted (lower-case equality), gains Student, gets no invitation; an account whose login is "zdzblo" and whose address differs is never found (no login search: a new account "zdzblo2" is made).
- The fence: an account at the address holding `wpcpm_mentor_record_id`: `wpcpm_accounts_fenced` with its sentence, one `fenced` row, the enrollment's author still 0, the account unchanged; an Administrator's account: `wpcpm_accounts_manager`, nothing changed, no row.
- No account for a waiting registration: `follow()` of an enrollment at `registered` makes nothing; `wpcpm_enrollment_made` at `registered` reaches nothing.
- `assign_account()` stood in to answer `wpcpm_person_locked`: that answer, the made account kept, no second account on a second call (the stamp finds it).
- `insert_user()` stood in to throw an `Exception`: `wpcpm_accounts_made` with its sentence, no account.
- The twin login: for six inputs (username "padure"; no username and "zdzblo@example.org"; "Ana.Maria+x@example.org"; "架空@example.org"; an address whose local part cleans to nothing; "padure" taken twice), the twin and `WPCPM_Students_Sync::unique_login()` (through `ReflectionMethod`) answer the same login.

**Mutations.** Adopt a fenced account (the fence check). Find an account by its login (the "zdzblo2" check). Queue an invitation with `send_welcome_email` off (the invitation check). Make an account for a waiting registration (the `registered` check). Added: act with the setting off (the off check); compare a padded stamp trimmed (the padded stamp check).

**Keep working.** `bin/test-students-sync.php`, `bin/test-enrollments.php`, `bin/test-institutions-accounts.php`, the battery (`bin/test-roles.php` may fail only on this new file until M5).

**Hands to.** A43b (the class), A40b's and A49b's enrolled enrollments, A33a's step 5 (the stamp written here). REPORT for A at M5: `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-accounts.php';` beside the other people classes, and `WPCPM_People_Accounts::init();` in `wpcpm_bootstrap()`; nothing for `uninstall.php` (accounts are program data). Changelog: none with the setting off. Guide note for A51 (`docs/sections/62-admin-steps-students.md`): in site mode enrolling a student gives them an account, and an address held by a mentor or a school's account is left for an Administrator.

**Size:** 1 slot. **Commit:** `People R2: in site mode an enrolled student gets an account, found by the key or the address, never by a login`.

#### Task A43b (stream B, 0.5 slot): the role on a close, and a mentor's

**Goal.** In site mode a student whose enrollment closes loses the Student role under `student_on_inactive`, except a graduate, and gets it back on a Reopen; a mentor made inactive loses the Mentor role under `on_inactive`, and gets it back when made active (design 9.6; frame 4.11, last three bullets).

**Files.** Change `includes/modules/class-wpcpm-people-accounts.php`; suites `bin/test-people-accounts.php`.

**Builds.** `follow_mentor( $key )` exactly, and `follow()`'s close and Reopen.

- `init()` also hooks `wpcpm_mentor_rec_changed` (three arguments) to `follow_mentor()` when `$changes` holds `state` or `made`; site mode only, as A43a's.
- `follow()` on a move into a closed state (`WPCPM_Enrollment_States::closed_states()`) but `graduated`: when `student_on_inactive` is `revoke`, the author holds the Student role, holds no `CAP_MANAGE`, and holds no other current enrollment (`WPCPM_Enrollments::current_of( $user_id )` 0): `remove_role( Student )`, and Subscriber when no role is left, as `revoke_departed()` does; `role` `taken`. A move out of a closed state (a Reopen) to a current one: `add_role( Student )` unless held or an Administrator's; `role` `given`. Else `kept`.
- `follow_mentor( $key )`: the record read again by `WPCPM_Mentor_Records::find_by_key()` and `get()`; its author's Mentor role only (the mentor's list and `wpcpm_mentor_active` are the views', A33b; this plan's choice, said in the docblock): `inactive` under `on_inactive` `revoke`, `remove_role( Mentor )`, Subscriber when none is left; `active`, `add_role( Mentor )`. Never an account with `CAP_MANAGE`; never a password or an address; the account is kept. A record with no author answers `array( 'account' => 0, 'made' => false, 'adopted' => false, 'role' => '' )`.

**Tests first** (`bin/test-people-accounts.php`, extended):

- Off: `wpcpm_enrollment_moved` to `dropped_out` and `wpcpm_mentor_rec_changed` with `state` fired with the setting off: no role changed.
- Site mode, `revoke`: Dropped out takes Student (Subscriber left); Graduated keeps it (`kept`); Not continuing while the account holds another current enrollment keeps it; with `student_on_inactive` `keep`, nothing taken; a Reopen gives it back (`given`).
- A mentor record `mntSITE0000000001` made `inactive`: the Mentor role taken, the account kept with its address; made `active`: given back; an Administrator's account holding a record: no role changed either way.

**Mutations.** Take a graduate's role (the Graduated check). Take it while another enrollment is current (that check). Change an Administrator's roles (the two Administrator checks).

**Keep working.** A43a's checks, `bin/test-mentors-sync.php`, the battery.

**Hands to.** A30a (accounts changed here are among those `off()` stamps). Nothing for the loader. Changelog: none.

**Size:** half a slot. **Commit:** `People R2: in site mode a closed enrollment and an inactive mentor give up their role, and get it back`.

#### Task A44b (stream B, 1 slot): Graduate with a day, and the daily run

**Goal.** In site mode an Administrator, or a school while it is offered, graduates a student today or on a later day, with an optional note; a daily run at 00:15 UTC graduates those whose day has come (design 11.1, decision 16; frame 4.12).

**Files.** Change `includes/modules/class-wpcpm-student-graduation.php` (`CRON_DAILY`, `graduate()`, `daily()`, new `init()`, `schedule()`, `unschedule()`, `next_run()`, `run_daily()`); suites `bin/test-enrollment-graduation.php` (A44a's). Must not touch the loader or `uninstall.php` (handed over).

**Builds.** 4.12's `CRON_DAILY`, `graduate()` and `daily()` exactly.

- `graduate( $key, $day, $args )`: `$day` a `Y-m-d` that `DateTimeImmutable::createFromFormat( '!Y-m-d', ..., UTC )` reads back to itself, else `wpcpm_graduate_day` "Choose a day." (frame 10, item 77); before today in UTC, `wpcpm_graduate_past` "Choose today or a later day." (4.12). While frozen, `WPCPM_People_Freeze::refusal()` (frame 10, item 77). Today: `WPCPM_Enrollments::patch()` writes `graduation` with `date` `$day` (the rest of `graduation` kept), then `WPCPM_Enrollment_States::move( $key, 'graduated', array( 'actor', 'ground', 'note' ) )`; answer `graduated`. A later day: `patch()` writes `graduates_on` `$day`, and, when a note is given, one more `enrollment_changed` row through `WPCPM_Institution_Audit::record_enrollment()`, data `array( 'note' => <the note, trimmed> )`, message "A note was kept with the graduation day." (frame 10, item 77); answer `scheduled`. `ground` `member` is taken for today only and only while `WPCPM_Institution_Students::graduation_offered()` (else `wpcpm_move_refused`, the existing refusal); a later day on `member` is refused `wpcpm_graduate_past` with its sentence (frame 10, item 77). A refusal of `patch()` or `move()` is the answer, unchanged in code (R1 item 45 is the screens').
- `daily( $now )`: returns `array( 'graduated' => 0, 'failed' => array(), 'retained' => array() )` at once unless `WPCPM_People::on_site()`, and while frozen. Else every enrollment whose `graduates_on` is `gmdate( 'Y-m-d', $now )` or earlier (one meta query, `meta_value` compared as `DATE`, this plan's choice) and whose state allows `graduated` on `system` (`WPCPM_Enrollment_States::allowed()`): `graduate( $key, <today>, array( 'actor' => 0, 'ground' => 'system' ) )`; one that does not allow it (paused, dropped out) is left and its key listed in `failed`; `graduates_on` is kept (this plan's choice: it records the day chosen). Then `WPCPM_People_Privacy::retain( $now )` when that class is loaded, its answer in `retained`. Run twice in a day: the second finds the graduated ones no longer allowed to move and moves nothing.
- The cron, modeled on `WPCPM_Student_Flags` (`includes/modules/class-wpcpm-student-flags.php:102` to `135`): `init()` hooks `run_daily()` to `CRON_DAILY` and calls `schedule()` when `wp_next_scheduled()` finds none; `next_run( $now )` is the next 00:15 UTC; `unschedule()` clears it. The event is scheduled with the setting off too, and runs nothing then.

**Tests first** (`bin/test-enrollment-graduation.php`, extended; its stand-ins from A44a; `WPCPM_Enrollments` and `WPCPM_Enrollment_States` real; `do_action()` recorded; a cron stand-in for `wp_next_scheduled()`, `wp_schedule_event()`, `wp_clear_scheduled_hook()`):

- Off: `daily()` answers the zeros and records no query of enrollments and no write; `run_daily()` likewise; no file under `includes/` calls `WPCPM_Student_Graduation::graduate(` (a source check, its list widened by A39b, A49b and A50b, each naming itself).
- `graduate( 'enrSITE0000000001', today )` for "Pădure Înaltă" at `enrolled`, actor 7, ground `manager`, note "  Late: exam re-sit  ": answers `graduated`; `graduation` holds `date` today; one `enrollment_moved` row whose data holds `note` "Late: exam re-sit"; one `wpcpm_enrollment_moved` to `graduated`.
- A day before today: `wpcpm_graduate_past` with "Choose today or a later day.", nothing written; "2026-02-30": `wpcpm_graduate_day`; a later day: `scheduled`, `graduates_on` that day, the state `enrolled`, no move fired; with the note "Exam re-sit", one more `enrollment_changed` row, data `array( 'note' => 'Exam re-sit' )`, message "A note was kept with the graduation day."; with no note, no such row.
- `member` today while `graduation_offered()` is false: refused, nothing written; true: `graduated`.
- Frozen: `graduate()` answers `wpcpm_people_frozen`; `daily()` answers the zeros.
- `daily()` with three enrollments due (one `enrolled`, one `pending`, one `paused`): `graduated` 2, `failed` `array( <the paused key> )`; the two moved on `system` with actor 0; run again the same day: `graduated` 0, no second `wpcpm_enrollment_moved`, so no second certificate (A45b's listener counts moves).
- `next_run()` at 2026-12-07 00:14:59 UTC is 00:15:00 that day; at 00:15:00 it is the next day's; `init()` schedules once when none is scheduled and not again when one is.

**Mutations.** Take a past day (the past-day check). Graduate a paused enrollment on its day (`failed`). Send a second certificate on a second run (the second-run check). Drop the note from the history row (the note check). Added: run the daily graduations with the setting off (the off check); schedule at 00:15 site time (the UTC `next_run()` check).

**Keep working.** A44a's checks, `bin/test-feedback.php`, `bin/test-institution-graduate.php`, `bin/test-administrators-dashboard.php`, the battery.

**Hands to.** A39b, A49b, A50b (`graduate()` with its `note`, M5), A45b (the move to `graduated` its certificate listens for), B8b (`daily()` calls `retain()`). REPORT for A at M5: `WPCPM_Student_Graduation::init();` in `wpcpm_bootstrap()`; `WPCPM_Student_Graduation::schedule();` in `wpcpm_activate()`; `WPCPM_Student_Graduation::unschedule();` in `wpcpm_deactivate()`; `wp_clear_scheduled_hook( WPCPM_Student_Graduation::CRON_DAILY );` in `uninstall.php` beside the other crons (line 468). Changelog: none with the setting off. Guide note for A51 (`docs/sections/62-admin-steps-students.md`): Graduate takes today or a later day, and the site graduates on that day at 00:15 UTC.

**Size:** 1 slot. **Commit:** `People R2: in site mode a student graduates today or on a chosen day, and a daily run makes the day's graduations`.

#### Task B23 (stream B, 1 slot): the mentor's email on a change made on the site

**Goal.** In site mode a mentor set on an enrollment on the site is emailed "Student assigned, to the mentor" once, by the email's own rules, with no sync (design 10.1; frame 4.21, last bullet).

**Files.** Change `includes/modules/class-wpcpm-mentor-assigned.php` (new `init()`, `on_changed()`, `OPT_OWED`, `tell_owed()`); suites `bin/test-mentor-assigned.php`. Must not touch `includes/modules/class-wpcpm-mentors-sync.php` (A's) or the loader (handed over).

**Builds.** 4.21's `WPCPM_Mentor_Assigned::on_changed( $key, array $changes, $actor ): void` exactly.

- `init()` hooks `on_changed()` to `wpcpm_enrollment_changed` with three arguments, and `tell_owed()` to the daily event `WPCPM_Student_Graduation::CRON_DAILY` (A44b's; 4.1 adds no other cron) (Where the frame and the code differ, item 7; frame 10, items 78 and 80).
- `on_changed()`: returns at once unless `WPCPM_People::on_site()`, before it reads anything. Acts only when `$changes['mentor']['to']` is a mentor key (`WPCPM_People_Keys::is_mentor_key()` on its trimmed value); a change to no mentor, or of anything else, does nothing. The enrollment is read again (R1 item 60); the mentor's record by `WPCPM_Mentor_Records::find_by_key()`, its account its author; an inactive or authorless record does nothing (no account: told once they have one, as `run()` says). The one row is the enrollment's mentee row as `WPCPM_People_Views::mentees_for( $mentor_key )` builds it, the row whose `record_id` is the key; none, nothing sent.
- It then calls `run( array( $mentor_key => array( 'user_id' => <the account>, 'rows' => array( $row ) ) ), array( 'run' => <the UTC day's 00:00 time>, 'by_hand' => false ) )`, so the told set (`OPT_TOLD`, keyed by the mentor's key, holding the row's key), its seed on a first run, the switch `mentor_assigned_email`, the brake and the ceiling are today's code, so at most 25 mentors are told in a UTC day (frame 10, item 78). A pair `run()` does not tell (its answer's `waiting` or `failed` above 0) is kept in `const OPT_OWED = 'wpcpm_mentees_owed'` (autoload off), a list of `array( <mentor key>, <enrollment key> )` in the order kept, two keys a pair and nothing else, a pair already there not added again. `tell_owed()`, in site mode only, takes the kept pairs oldest first, reads each enrollment again (a pair whose enrollment's mentor is no longer that mentor, or whose record is gone, is dropped), and runs each through `run()` under that UTC day's `run`, removing each pair told and keeping the rest in order, so the ceiling holds and no mentor is missed. An imported enrollment's key is its Students Reports ID and an imported mentor's key its Mentors record ID, so a pair the sync told before the switch is in the set already and is not told again. The told set keeps its keys: nothing here removes one.

**Tests first** (`bin/test-mentor-assigned.php`, extended; its option, mail and settings stand-ins; `WPCPM_People_Views::mentees_for()` and `WPCPM_Mentor_Records` stood in whole only when not loaded):

- Off: `on_changed( 'enrSITE0000000001', array( 'mentor' => array( 'from' => '', 'to' => 'mntSITE0000000001' ) ), 7 )` with the setting off: no option read or written, no mail; every existing check of `run()` passes unchanged, so the mentors sync's call is as before.
- Site mode, a set of this version holding nothing for the mentor: one email to the mentor's account, context `student-assigned-mentor`, its line "架空 花子, <track>, starts <day>: hanako@example.org"; the set holds `enrSITE0000000001` under `mntSITE0000000001`.
- The same change again, and a change from one mentor to the same: no second email.
- A pair already in the set (the imported `recSTU00000000010` under `recMNT00000000001`): no email.
- A change to no mentor (`to` ''), a change of `hours` only, and a change to `mntSITE0000000009` whose record is inactive: no email, the set unchanged.
- The ceiling: 25 different mentors set in one UTC day each get one email; the 26th gets none, is not in the told set, and is kept: `wpcpm_mentees_owed` holds exactly `array( array( 'mntSITE0000000026', 'enrSITE0000000026' ) )` (two keys, nothing else), written with autoload off. The next UTC day, `tell_owed()` sends it one email and empties the option; run again, it sends nothing (told once).
- Oldest first: three kept pairs and a ceiling with one place left: the first kept is told and the other two stay in their order. A kept pair whose enrollment's mentor changed meanwhile is dropped unsent. With the setting off `tell_owed()` reads nothing.
- No set of this version: the first call seeds and sends nothing, as `run()` does today.

**Mutations.** Tell a mentor twice (the repeated change). Pass the ceiling of 25 (the 26th). Lose a pair past the ceiling (the kept-and-told-next-day check). Tell a kept pair twice (the run-again check). Keep a name or an address in the option (the two-keys check). Tell on a change to no mentor (that check). Added: act with the setting off (the off check); remove a key from the set (the set's keys after a change of mentor).

**Keep working.** `bin/test-mentors-sync.php`, `bin/test-mail-catalog.php`, the battery.

**Hands to.** A33b, A45a (beside it on the same action). REPORT for A at M5: `WPCPM_Mentor_Assigned::init();` in `wpcpm_bootstrap()` (the file is required already), which also hooks `tell_owed()` to the daily event `wpcpm_enrollments_daily` that A44b's lines schedule (frame 10, item 78); `delete_option( WPCPM_Mentor_Assigned::OPT_OWED );` in `uninstall.php` beside `OPT_TOLD`. Changelog: none with the setting off. Guide note for A51 (`docs/sections/63-admin-steps-mentors.md`): in site mode a mentor is emailed when they are set on a student on the site.

**Size:** 1 slot. **Commit:** `People R2: in site mode a mentor set on the site is told about the student once`.

#### Task A26b (stream B, 0.5 slot): `people_owed`

**Goal.** Before the freeze an operator sees what the site still owes Airtable and what to do for each, and can write every waiting or failed registration at once (design 8.3, last paragraph; frame 4.6).

**Files.** Create `includes/modules/class-wpcpm-people-owed.php`, `bin/test-people-owed.php`. Must not touch `includes/class-wpcpm-cli.php` or the loader (handed over), `includes/modules/class-wpcpm-people-guard.php` (A's).

**Builds.** 4.6's `WPCPM_People_Owed`: `lines(): array`, `write( $airtable = null ): array`, `command()`.

- `lines()` reads `WPCPM_People_Guard::owed()` (A26a, M3) and answers, in its order, one line for each count above 0, each with what to do while not frozen, then whether either sync is running (`WPCPM_Students_Sync::is_running()`, `WPCPM_Mentors_Sync::is_running()`), then when each is next due (`wp_next_scheduled()` of `wpcpm_students_daily` and `wpcpm_mentors_daily`, written `Y-m-d H:i` and "UTC"). The words, each count with its singular through `_n()` (frame 10, item 79): "%d registration is waiting or failed. Write it: Students > Registrations, Write it now, or wp wpcredits people_owed --write."; "%d mentor row is owed. On the application's page, press Write the Airtable row again."; "%d graduation is owed. The Students waiting to graduate card says what Airtable lacks for each."; "%d school import is unfinished. On the school's import page, let it finish or cancel it."; "Neither sync is running." or "The %s sync is running." (with "students" or "mentors"); "The students sync is next due at %s UTC." or "The students sync is not scheduled.", and the same for the mentors sync. It prints no address, name or key.
- `write( $airtable )`: while frozen, `WPCPM_People_Freeze::refusal()`; in site mode, `wpcpm_owed_site_mode` "The site keeps the students' and mentors' record now, so nothing is owed to Airtable. Nothing was written." (frame 10, item 79); else every registration at `STATE_WAITING` or `STATE_FAILED` (`WPCPM_Student_Registration::in_states()`, oldest first) through `WPCPM_Student_Registration_Process::process( $post_id, $airtable )`, and answers the count of each outcome process returned (`written`, `account`, `already`, `waiting`, `failed`, `busy`).
- `command( $args, $assoc_args )`: prints `lines()` one per `WP_CLI::log()`, "Nothing is owed to Airtable." when no count is above 0 (frame 10, item 79); with `--write`, `write()` and one line per outcome counted in the same form, as "%d registration written.", a refusal through `WP_CLI::error()` with its sentence.

**Tests first** (`bin/test-people-owed.php`, new; `WPCPM_People_Guard` real from M3, its `owed()` fed by stand-ins as A26a's suite feeds it; `process()` stood in recording its calls; the two syncs' `is_running()` and `wp_next_scheduled()` stood in):

- Off and not frozen: `owed()` 3 registrations, 1 mentor row, 1 graduation, 1 batch: `lines()` answers "3 registrations are waiting or failed. Write it: Students > Registrations, Write it now, or wp wpcredits people_owed --write.", "1 mentor row is owed. On the application's page, press Write the Airtable row again.", "1 graduation is owed. The Students waiting to graduate card says what Airtable lacks for each.", "1 school import is unfinished. On the school's import page, let it finish or cancel it." (the plural forms as `_n()` gives them), then "Neither sync is running.", then two next-due lines ending "UTC"; no line holds an address (the fixtures' addresses searched for).
- All zeros: the one sentence "Nothing is owed to Airtable.", then the two sync lines.
- `write()`: three waiting and one failed registration: four `process()` calls, oldest first, the client passed through; a `written` registration is not called.
- Frozen: `write()` answers `wpcpm_people_frozen`, no `process()` call; site mode: `wpcpm_owed_site_mode`, none.
- Off: no hook, cron or page reaches the class (a source check: `WPCPM_People_Owed::` is called only by itself and by the command's wrapper).

**Mutations.** Write while frozen (the frozen check). Print an address (the address search). Added: skip a failed registration (the four calls).

**Keep working.** `bin/test-people-guard.php`, `bin/test-student-registration.php`, the battery (`bin/test-roles.php` may fail only on this new file until M5).

**Hands to.** The controller's step 0 and the dry run of Thursday 24 December (design 8.5). REPORT for A at M5: `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-owed.php';`; and the wrapper for `includes/class-wpcpm-cli.php`, with its docblock: "Print what the site still owes Airtable before the freeze, and with --write write every waiting or failed registration now. ## OPTIONS [--write] : Write every waiting or failed registration through the registration process. @subcommand people_owed" and the body `WPCPM_People_Owed::command( $args, $assoc_args );`. Changelog line for A51: "wp wpcredits people_owed prints what the site still owes Airtable before the move." Guide note for A51 (`docs/sections/34-admin-operations.md`).

**Size:** half a slot. **Commit:** `People R2: wp wpcredits people_owed says what the site owes Airtable, and writes the waiting registrations`.

## Questions for the controller

None open: the thirteen this file first asked were ruled on 27 November (below).

## Where the frame and the code differ

1. **"Write the Airtable row again" is drawn by the queue**, not by the activation (`includes/modules/class-wpcpm-mentor-application-queue.php:2187` to `2196`, through `retry_offered()` at `:1901`), and the two writers' handlers are there (`handle_complete()` `:681`, `handle_airtable()` `:741`). A42a changes that file too (stream B's, 3.2), and the frame's entry names only `includes/modules/class-wpcpm-mentor-activation.php`.
2. **The activation asks Airtable before it makes the account** (`holder_by_address()`, `includes/modules/class-wpcpm-mentor-activation.php:148` to `166`, `:413`); in site mode A42a does not call it.
3. **The school's import counts no refusal for Administrators** (4.15's last sentence of the limits): `may_check()` and `claim_rows()` answer refusals that only the member's page shows (`includes/modules/class-wpcpm-institution-import.php:508` to `599`). Ruled: the frame's section 10, item 72.
4. **No sentence of the import names Airtable.** 4.15 says the summary's words that name Airtable become "enrolled on the site"; the form's sentences say "the program records" (`includes/modules/class-wpcpm-institution-import-form.php:1843` to `1890`, `:1895` onwards). A40b changes no existing sentence for that rule and adds the held sentence of 4.15.
5. **`announce()` writes the roster and raises a request by an Airtable ID** (`includes/modules/class-wpcpm-institution-create.php:677` to `690`); neither takes a site key. Ruled: the frame's section 10, items 73 and 74 (B30).
6. **The students sync's login rule is private, in stream A's file** (`includes/modules/class-wpcpm-students-sync.php:2824`). Ruled: the frame's section 10, item 76.
7. **`WPCPM_Mentor_Assigned` has no `init()`** and nothing hooks it: B23 adds `init()` and hands its line to the loader.
8. **`patch()` takes no note** (`includes/modules/class-wpcpm-enrollments.php:762`), so 4.12's note on a `graduates_on` change has no way in. Ruled: the frame's section 10, item 77.
9. **The daily cron's schedule lives in the loader** (`wpcredits-program-manager.php:381` to `415`), stream A's: A44b hands the three lines over, and `uninstall.php`'s line.
10. **Design 8.3's words for an owed graduation say "the base"**, against R1 item 102. Ruled: the frame's section 10, item 79.

## Not read

The bodies of the suites extended here past their stand-ins' declarations (`bin/test-mentor-activation.php`, `bin/test-mentor-checker.php`, `bin/test-institution-create.php`, `bin/test-institution-import.php`, `bin/test-institution-import-form.php`, `bin/test-mentor-assigned.php`, `bin/test-mentor-provision.php`): each task's implementer reads how its suite pins recordings before writing the "Off" recording. `includes/modules/class-wpcpm-people-views.php`'s `mentees_for()` and `mentee_row()` past their names. Stream A's step files past A26a's `owed()`.

## Rulings applied

All by the controller, 27 November.

1. An inactive mentor record set back to active at activation, `application` patched, `activated` with `linked` true (the frame's section 10, item 68). (A42a)
2. The outcome `frozen`, the notice `mapp-frozen` and the two activation sentences (item 69). (A42a)
3. `sponsorship` written from the three sponsor answers, as the fill stores it (item 70). (A42a)
4. The three A42 key-test rows moved to `$not_a_key`; site mode refuses any key but an application's (item 71). (A42b)
5. The `HELD_PER_DAY` refusal's history row, kind `import_refused` a constant of `WPCPM_Institution_Import`, `%d` from `HELD_PER_DAY` (item 72). (A40a)
6. `finish()`'s held row and no roster row from `announce()` (item 73). (A40b)
7. B30 follows A40b for the requests and the held lists; `announce()` raises nothing until then (item 74). (A40b, B30)
8. The import's two row sentences (item 75). (A40b)
9. The twin login and the accounts class's three sentences (item 76). (A43a)
10. The note kept with a later day, "Choose a day.", the school's later day refused, and graduation during the freeze (item 77). (A44b)
11. At most 25 mentors told in a UTC day; a pair past the ceiling kept in `wpcpm_mentees_owed` and told by the next day's daily event (item 78). (B23)
12. `people_owed`'s words (item 79). (A26b)
13. The differences of A42a, B23 and A44b recorded (item 80). (A42a, B23, A44b)
