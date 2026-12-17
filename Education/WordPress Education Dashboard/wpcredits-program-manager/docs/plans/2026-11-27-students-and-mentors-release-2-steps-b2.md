# Students and mentors off Airtable, release 2: the steps of stream B, Thursday 3 December (A41a, A41b, A41c, A44a, B9a)

The frame's sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Every path is written in full. "The frame" is `docs/plans/2026-11-27-students-and-mentors-release-2.md`; "the design" is `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md`; "R1" is `docs/plans/2026-11-27-students-and-mentors-release-1.md`; "B1's file" is `docs/plans/2026-11-27-students-and-mentors-release-2-steps-b1.md`. "Questions" points to the list at the end; a task resting on one is built to its recommendation unless the controller rules otherwise. Friday 4 December (A42a, A42b, A40a, A40b) is not written here (see the end).

The non-Latin names every task that stores or prints a name uses: "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子".

## Thursday 3 December

#### Task A41a (stream B, 1 slot): registration makes an enrollment waiting for a decision

**Goal.** In site mode a registration sent on the site becomes an enrollment at Waiting for a decision, held by its address, with no Airtable request; during the freeze it waits; and the switch and the way back can put a site-made registration back to waiting (design 9.5, 3.3, 8.2; frame 4.14, the plan of record of 8.2, risk 2).

**Files.** Change `includes/modules/class-wpcpm-student-registration-process.php`, `includes/modules/class-wpcpm-student-registration.php`, `includes/modules/class-wpcpm-student-airtable-row.php` (no code change: its two key-test rows move from `$still` to `$not_a_key`, the frame's section 10, item 46), `includes/modules/class-wpcpm-student-registrations-tab.php`; suites `bin/test-student-registration.php` (its freeze checks among them, 3.2), `bin/test-people-keys.php` (2 rows). Must not touch `bin/test-people-freeze.php` (A's) or `includes/modules/class-wpcpm-enrollments.php` (A's).

**Builds.** 4.14's `WPCPM_Student_Registration::back_to_waiting()` and `WPCPM_Student_Registration_Process::to_enrollment()` exactly, and 4.14's plan of record. Every test of the mode is `WPCPM_People::on_site()`; every test of the freeze `WPCPM_People_Freeze::holds()`; each guarded by `class_exists()` (frame 2, 4.5).

- `settle()` (`includes/modules/class-wpcpm-student-registration-process.php`, under the address's lock): first, after the registration is read again, while frozen it answers `waiting` and writes, asks and sends nothing. In site mode, steps 1 (the account email) and 3 to 4 (Airtable) are not run: step 2 (`held_for()`, filed `already` as today) runs, then `to_enrollment( $post_id, array( 'now' => $now, 'notify' => true ) )`, whose answer `settle()` returns (`written` for a key). With the setting off and no freeze, `settle()` is as today, request for request.
- `run_hourly()`: while frozen it takes no registration and returns its answer with every count 0 (this plan's choice: no new key in the answer); the run lock and the purge are not run either. In site mode it runs as today, `refresh_languages()` and every Airtable client left out (no client is made).
- `held_for( $hash, $exclude_id )`: in site mode and during the freeze a `waiting` registration holds the address only while `META_QUEUED` is within `WAIT_HOURS` of `time()`, counted from the time it was queued (the frame's section 10, item 50; Where the frame and the code differ, item 5); a `written` one holds it as today. Off and not frozen: as today.
- `to_enrollment( $post_id, $args )`, `$args` `now`, `notify` (default true), under the address's lock its caller holds (`settle()` holds it; the switch's step 2 calls through `process()`'s lock, A32a's): frozen, with `notify` true, `waiting`, nothing written; frozen with `notify` false, which is the switch's step 2 alone, it makes the enrollment, since step 2 runs inside the freeze (the frame's section 10, item 56). Then 4.14's steps: (1) no account is looked up to hold the enrollment; (2) when `WPCPM_Enrollments::current_of( 0, <address> )`, or the current enrollment of the account that has the address (`get_user_by( 'email', ... )`, compared in lower case, used for this check only), is not 0: no enrollment is made or moved, the registration is filed `already` keeping its answers and name (`file_already( ..., false )`), `student-registration-already` is sent, and the answer is `already`; (3) as `settle()`'s step 2; (4) a key from `WPCPM_People_Keys::mint_enrollment()` (an `Exception` there is a try that did not settle: `note_try()` with the sentence "The site could not make a key for the enrollment. It is tried again within the hour." (the frame's section 10, item 49), and `waiting`; R1 item 4, said in the docblock), then `WPCPM_Enrollments::insert()` with `key`, `user_id` 0, `state` `registered`, `name`, `email`, `institution` (the form's record ID), `track` (the key of the live track whose status the form's `track` names; '' for `not-sure` or none; the frame's section 10, item 50), `start`, `end`, `access` (the form's `access` text, trimmed, only when not empty), `registration` (each answer of `WPCPM_Student_Airtable_Row::ANSWERS` but `access` and `privacy`, under its Students column name `WPCPM_Mentors_Sync::fields()[ ANSWERS[ $answer ] ]`, as `WPCPM_Airtable::flatten()` reads the value `cells_for()` would write, each linked ID replaced by its name from `institution_links()` and `languages()`; empty ones left out; R1 item 96), `airtable` none; actor 0, ground `system`, source `registration` when `notify` is true, else `switch` (4.10: the notice is never sent from `switch`). An `insert()` refusal is `note_try()` with its code and `waiting` (frame 2, R1 item 45: never printed unchanged on a screen; the tab prints the tab's own sentence). Then the registration is `written` with outcome `enrollment` => the key (this plan's choice of the outcome's name), and, only when `notify` is true, `student-registration-received` is sent through `announce()` as today. Answer: the key.
- A second call for a registration already `written` with an `enrollment` outcome answers `already` and writes nothing (this plan's choice: a resumed step 2 makes no second enrollment, review focus 5).
- `back_to_waiting( $post_id )`: only a registration at `written` whose outcome holds an `enrollment` key (one the site made in site mode or by step 2); it goes to `waiting`, `META_QUEUED` now, `META_SETTLED` deleted, the outcome cleared, as `requeue()` does (`includes/modules/class-wpcpm-student-registration.php:474`). Anything else, a Spam registration and an Airtable-written one among them: a `WP_Error`, code `wpcpm_sreg_back`, "Only a registration the site made into an enrollment can go back to waiting." (the frame's section 10, item 49). `requeue()` is unchanged.
- The Registrations tab, in site mode: a registration `written` with an `enrollment` outcome is drawn with the state line "Made an enrollment on the site", followed by the key, never "Written to Airtable" or an Airtable link; and nothing on the tab says Airtable (the frame's section 10, item 47). The flashes in site mode: "The registration made an enrollment waiting for a decision, and the student is sent the received email."; "The registration waits, and is tried again every hour."; "The registration could not be made into an enrollment. The reason is on it." The introduction in site mode: "Students who registered through the form on the site, newest first. A registration becomes a student waiting for a decision on the Students view unless the address is registered already; one that cannot be made waits and is tried again every hour, and after 72 hours shows as Could not be written." With the setting off, byte for byte as today.

**Tests first** (`bin/test-student-registration.php`, extended; its recording Airtable client of lines 788 to 965; the real `includes/modules/class-wpcpm-people-freeze.php` from M1, `WPCPM_People` and `WPCPM_Enrollments` stood in whole only when `class_exists()` says they are not loaded, the stand-in `insert()` recording its arguments):

- Off and not frozen: a recording of `settle()` for each of today's four outcomes (account, already by a registration, already by a Students row, written) on the unchanged code is pinned, and each request, email and state is the same after the change; `held_for()` answers as before for a waiting registration queued 100 hours ago.
- Frozen, setting off: `process()` answers `waiting`, the recording client records no request, no email, the state stays `waiting`; `run_hourly()` answers every count 0, takes no lock, purges nothing (a spam registration past its days is still there).
- Site mode, a new address "pad@example.org", name "Pădure Înaltă", the form's track status of the live track `track-a`, languages two Languages IDs: one `insert()` with `user_id` 0, `state` `registered`, `track` `track-a`, source `registration`, `registration` holding the Students column names with the languages as their names; the registration `written` with outcome `enrollment` the key; `student-registration-received` sent once; the recording client records no request and no `WPCPM_Student_Airtable_Row` method is called.
- Site mode, the address of an account with no enrollment: one enrollment, `user_id` 0 (held by the address), no `student-registration-account` email.
- Site mode, the one-current rule: the address holds a current enrollment at another school; and, apart, the account with the address holds one: no `insert()`, no move, the registration `already`, its answers and name kept, `student-registration-already` sent once.
- Site mode, another waiting registration of the address queued 10 hours ago: `already` as today; queued 80 hours ago (past `WAIT_HOURS`): it does not hold, and an enrollment is made.
- Site mode, `access` "Screen reader" is passed as `access`; empty, `access` is not passed.
- `to_enrollment()` with `notify` false: source `switch`, no email at all.
- Frozen, with `notify` false, the enrollment is made: one `insert()`, source `switch`, the registration `written`, no email; frozen with `notify` true: `waiting`, no `insert()`.
- `to_enrollment()` twice: the second answers `already` and records no second `insert()`.
- `mint_enrollment()` stood in to throw: `waiting`, the try noted with "The site could not make a key for the enrollment. It is tried again within the hour.", nothing inserted.
- `back_to_waiting()`: a site-made `written` one goes back (state, queued, settled, outcome as `requeue()` leaves them); a Spam one, a `waiting` one and an Airtable-written one (outcome `record`) are refused `wpcpm_sreg_back` with "Only a registration the site made into an enrollment can go back to waiting.", unchanged.
- The tab in site mode draws the site-made row with "Made an enrollment on the site" and its key, each of the three flashes and the introduction exactly as Builds quotes them, and holds no "Airtable" anywhere; off, the tab's drawing is byte for byte the unchanged code's.
- `bin/test-people-keys.php`: the rows of `find_by_email` and `create` leave `$still` for `$not_a_key` with the reason "they test a row ID Airtable sends back and run with the setting off only" (the frame's section 10, item 46); `count( $still )` and its calls drop by 2, `count( $not_a_key )` and its calls rise by 2 (7 to 9), the calls found are unchanged; the rows by task lose `A41`.

**Mutations.** Make a second current enrollment for an address (the one-current checks). Move an enrollment to another school (no move recorded). Drop the answers of an `already` (the kept-answers check). Use a fenced account, or any account, as the enrollment's (`user_id` 0 checks). Let a registration hold an address past `WAIT_HOURS` in site mode (the 80-hour check). Let `back_to_waiting()` move a Spam registration (the refusal). Ask Airtable in site mode (the recording client). Run the hourly batch while frozen (the purge check). Refuse step 2's call while frozen (the frozen `notify` false check).

**Keep working.** `bin/test-student-registration-form.php` (if present) and every suite that loads `includes/modules/class-wpcpm-student-registration-process.php`, `bin/test-mail-catalog.php`, the battery.

**Hands to.** A30a and A31b (`back_to_waiting()`, M4), A32a (`to_enrollment()` with `notify` false, M4), A46 (the source `registration` it listens for), A48a (the row's "not confirmed" line: no mark of it is stored; while A41b is not built, A48a draws that line for every `registered` enrollment whose history says it was made from a registration, the frame's section 10, item 49), A26a and A26b (registrations at `waiting` or `failed`). A32b, of stream A, not in this file (the frame's section 10, item 48): a student who registered during the freeze is sent `student-registration-received` once, at step 8, for each registration step 2 made into an enrollment; step 2 sends nothing (`to_enrollment()` with `notify` false sends no email), and A32b builds the send with step 8's other sends, under the same rule of never twice and never missed. A41a exposes nothing new for it. Nothing for the loader. Changelog line for A51: none until the switch (nothing changes with the setting off). Guide note for A51 (`docs/sections/62-admin-steps-students.md`): in site mode a registration becomes a student waiting for a decision, held by the address until an Administrator enrolls them.

**Size:** 1 slot. **Commit:** `People R2: in site mode a registration becomes an enrollment waiting for a decision, and waits during the freeze`.

#### Task A41b (stream B, 1 slot): a registration is confirmed by its address (built only on the product owner's yes; until then its 1.5 slots stay free)

**Goal.** In site mode and during the freeze a sent form is held as unconfirmed until its address follows a signed link, so an address a stranger types never holds or reaches somebody's record (frame 4.14, 8.3; section 9, item 3).

**Files.** Change `includes/modules/class-wpcpm-student-registration.php`, `includes/modules/class-wpcpm-student-registration-process.php`, `includes/modules/class-wpcpm-student-registration-form.php`, `includes/mail/class-wpcpm-mail-catalog.php` (the id, by the controller's ruling of 27 November on B1's file), `includes/mail/templates/student-registrations.php`; suites `bin/test-student-registration.php`, `bin/test-mail-catalog.php`, `bin/test-mail-templates.php`.

**Builds.** 4.14's `STATE_UNCONFIRMED`, `META_CONFIRM`, `CONFIRM_HOURS`, `UNCONFIRMED_KEEP_DAYS`, `confirm_token()`, `confirm()`, `MAIL_CONFIRM`, `confirms()` exactly. `states()` gains `unconfirmed`.

- `confirms()` is `WPCPM_People::on_site() || WPCPM_People_Freeze::holds()`, each guarded by `class_exists()`.
- The form's submit (`WPCPM_Student_Registration_Form::handle_submit()`, `includes/modules/class-wpcpm-student-registration-form.php:1638`): while `confirms()`, the registration is stored at `unconfirmed` (not `waiting`), `process()` is not called, one `student-registration-confirm` is sent with `{confirm_link}` from `confirm_token()`, and the form answers every sender, whatever the address holds, "Check your email: we sent a link to confirm your address. It works for three days." (frame 4.14). Otherwise as today.
- `confirm_token( $post_id )`: 32 bytes of `random_bytes()`, hex, its sha256 stored in `META_CONFIRM` with `sent` and `expires` (`sent` + `CONFIRM_HOURS` hours); answers the token. A throw is caught: no email, and the registration stays unconfirmed to end by itself (this plan's choice; R1 item 4 said in the docblock).
- The link (the frame's section 10, item 53: "The link is read on the registration form's own page."): the registration page's address with `wpcpm_sreg=<post ID>` and `wpcpm_sreg_token=<token>`, read by the form class on that page.
- `confirm( $post_id, $token, $now )`: under the address's lock; a registration not `unconfirmed`, a token whose sha256 does not match by `hash_equals()`, or `$now` past `expires`: `wpcpm_sreg_confirm`, "This link does not work any more. Register again and use the new link within three days." (frame 4.14); else the state becomes `waiting`, `META_QUEUED` now, `META_CONFIRM`'s hash removed (a used link fails), and, after the lock is let go, `process()` runs it (A41a's site mode or freeze path). Any other unconfirmed registration of the address is left to end by itself. The page then says "Your address is confirmed. Your registration is sent, and you will hear from us by email." (the frame's section 10, item 53).
- `held_for()` and every count pass over `unconfirmed` (A41c ends them).
- The catalog id `student-registration-confirm` in the area `student-registrations`, audience `applicant`, with the starting words of the frame's section 10, item 53: label "Confirm the address of a student registration, to the student"; subject "Confirm your address - WordPress Credits Program"; body "Hi," / "Someone, probably you, registered for the WordPress Credits Program on {site_name} with this address. Confirm it here to send your registration:" / "{confirm_link}" / "The link works until {expires}. If this was not you, you can ignore this email: nothing is kept after that." Its trigger line, which item 53 does not give, is the one this file first proposed: "When a student registers on the site while the site keeps, or is moving to, the students' record: to the address the registration gives." It has exactly the placeholders `{site_name}`, `{confirm_link}` (required, body only), `{expires}` (4.10).
- With A41b built, the "not confirmed" sentence of `enrollment-registered` (B1's file, B4) is taken out of `includes/mail/templates/enrollments.php` (stream B's file).

**Tests first** (`bin/test-student-registration.php`):

- Off and not frozen: the form's answer and its writes are the unchanged code's (a recording of a submit, pinned): no `unconfirmed` state, no confirm email.
- Site mode: a submit stores `unconfirmed`, sends one `student-registration-confirm`, calls no `process()`; the form's answer is "Check your email: we sent a link to confirm your address. It works for three days." for a new address, for an address with an account and for an address already registered, byte for byte the same markup.
- `META_CONFIRM` holds a 64-hex hash, never the token (the token searched for in every meta row); the source compares with `hash_equals(` (read off the file).
- `confirm()` with the right token within 72 hours: `waiting`, then the A41a path (one enrollment made); the same token again: `wpcpm_sreg_confirm` with its sentence; a wrong token, a token at 72 hours and one second: refused, the state `unconfirmed`.
- An unconfirmed registration holds no address: a second registration of the address, confirmed, makes the enrollment, and the first stays `unconfirmed`.
- The Administrator's notice: no `wpcpm_enrollment_made` is fired on the submission; it fires on confirmation.
- `bin/test-mail-catalog.php`: the Student registrations area gains `student-registration-confirm` with its label; `bin/test-mail-templates.php`: its placeholders exactly `site_name`, `confirm_link`, `expires`, `confirm_link` required and body only.

**Mutations.** Store the token itself (the hash check). Compare without `hash_equals()` (the source check). Let an unconfirmed registration hold an address (the second-registration check). Answer a known address differently (the byte-equal answers). Send the Administrator's notice on the submission (the no-action check).

**Keep working.** A41a's checks, `bin/test-emails-templates.php`, the battery.

**Hands to.** A32a (step 2 takes confirmed registrations only), A26a (an unconfirmed registration is not owed), A41c. Nothing for the loader. Changelog line for A51: "From the day the site keeps the students' record, a registration counts once its address is confirmed by a link." Guide note for A51 (`docs/sections/62-admin-steps-students.md`).

**Size:** 1 slot. **Commit:** `People R2: in site mode a registration counts once its address follows the link`.

#### Task A41c (stream B, 0.5 slot): the confirmation's ends (built only on the product owner's yes; until then its 1.5 slots stay free)

**Goal.** An unconfirmed registration ends by itself: its link after 72 hours, its post seven days later, and it is counted nowhere (frame 4.14).

**Files.** Change `includes/modules/class-wpcpm-student-registration.php` (`purge()`, `held_for()`, `count_in()`, `in_states()`'s callers' counts), `includes/modules/class-wpcpm-student-registrations-tab.php`; suites `bin/test-student-registration.php`.

**Builds.** `purge()` deletes an `unconfirmed` registration `UNCONFIRMED_KEEP_DAYS` days after its `META_CONFIRM` `expires`, whatever the retention settings say; it never was an enrollment, so nothing of the record is deleted. `held_for()` passes over `unconfirmed` (it already holds only `written` and `waiting`; a check pins it). The Registrations tab names an `unconfirmed` registration "Not confirmed yet", under a filter of its own after "Waiting", counted in no other state, with the row's line "The link works until %s." or, once it has ended, "The link ended on %s; this registration is deleted on %s." (the frame's section 10, item 54); the guard's `owed()` reads `STATE_WAITING` and `STATE_FAILED` only, so it needs no change.

**Tests first** (`bin/test-student-registration.php`):

- An unconfirmed registration whose link ended 7 days and one second ago is deleted by `purge()`; at 7 days less one second it stays; a `waiting` one of any age stays (as today).
- With `application_spam_days` and `application_rejected_days` 0, the unconfirmed one past its days is still deleted, and nothing else is.
- `held_for()` answers null against an `unconfirmed` registration of the address.
- The tab: the counts of every other state are the unchanged code's with one unconfirmed registration present; the unconfirmed one is listed as "Not confirmed yet" under its own filter, right after "Waiting", with "The link works until %s." before its link ends and "The link ended on %s; this registration is deleted on %s." after.
- Off and not frozen: no registration is ever `unconfirmed`, and the suite's existing purge and count checks pass unchanged.

**Mutations.** Accept a link after 72 hours (A41b's check, run here again). Accept a link twice (likewise). Purge a waiting registration (the waiting check).

**Keep working.** A41a's and A41b's checks, the battery.

**Hands to.** Nothing waits. Nothing for the loader. Changelog: none beyond A41b's.

**Size:** half a slot. **Commit:** `People R2: an unconfirmed registration ends by itself and is counted nowhere`.

#### Task A44a (stream B, 1 slot): Feedback form 3 on the record

**Goal.** In site mode a student who finishes Feedback form 3 is moved to Pending graduation on the record; during the freeze the send is kept, owed by nobody, for the switch to settle or the abandon to hand back (design 3.3, 8.2; frame 4.12, last bullet).

**Files.** Change `includes/modules/class-wpcpm-student-graduation.php` (`form_finished()`, `retry()`, `owing()`, `on_track()`, `rows_of()`, and new `kept_sends()`, `settle_kept()`, `release_kept()`); create `bin/test-enrollment-graduation.php` (its freeze checks and Feedback form 3 on the record; `bin/test-feedback.php` is A's, 3.2); suites `bin/test-administrators-dashboard.php`, `bin/test-people-keys.php` (1 row). Must not touch `includes/modules/class-wpcpm-student-feedback.php` (A's) or `uninstall.php` (handed over).

**Builds.** 4.12's last bullet and its three kept-send signatures exactly. The user meta `wpcpm_student_pending_frozen` (4.1), the time of the kept send; this plan's constant `const META_KEPT = 'wpcpm_student_pending_frozen'`. Tests of the mode and the freeze as A41a's, guarded by `class_exists()` (the students sync's 33 suites load this file's callers alone).

- `form_finished( $student_id, $actor_id, $spent )`: first, while frozen, it writes `META_KEPT` (time now) once (an account holding it keeps its first time) and answers `kept` (this plan's choice of the new answer; the one caller, `WPCPM_Student_Feedback::handle_save()`, reads no answer); nothing else is written or owed. In site mode: the account's current enrollment (`WPCPM_Enrollments::current_of()`) moves to `pending` by `WPCPM_Enrollment_States::move()`, ground `student` when the actor is the student, `manager` when it is another account (4.12); answers `set`; an enrollment already `pending` answers `already-set`; none current at `enrolled` answers `not-track`; a refused move is tried once more at `shutdown`, and refused again it answers `owed` and writes one `enrollment_changed` row on the `system` ground, data `array( 'form3' => 'not moved' )`, with the message "Feedback form 3 was sent, but the move to Pending graduation was refused. Move the student by hand." (the frame's section 10, item 51); no `owed` stamp is written in site mode. Off and not frozen: as today.
- `retry()`: while frozen, `WPCPM_People_Freeze::refusal()`; in site mode, `array()` and nothing else.
- `owing()`: in site mode `array()` (no query).
- `on_track( $user_id )`: in site mode, true when the account's current enrollment is `enrolled` (`WPCPM_People::enrollments_of()`); off, as today.
- `rows_of( $user_id )`: the key test becomes `WPCPM_People_Keys::is_enrollment_key( trim( (string) $record ) )` (R1 item 3), so a site key a roster row holds in site mode (A33b) is read; the rows are the roster index's in both states.
- `kept_sends(): array`: the account IDs holding `META_KEPT`, one `get_users()` query, in ID order.
- `settle_kept( $user_id )`: the switch's step 2 (frozen, setting still off): moves the account's current enrollment to `pending` on the `student` ground with actor the account, deletes `META_KEPT`, answers the key; an enrollment already `pending` deletes the stamp and answers its key (a resumed step, review focus 5); none current: `wpcpm_grad_kept_none`, "This student has no current enrollment, so Feedback form 3 sent during the move moved nothing. Look at the student on the Students view." (the frame's section 10, item 52), the stamp kept; a refused move: its error, the stamp kept.
- `release_kept( $user_id )`: the abandon, after the freeze is lifted: while frozen, `refusal()` and the stamp kept; else deletes `META_KEPT` and answers `form_finished( $user_id, $user_id )`, which writes Airtable as today.

**Tests first** (`bin/test-enrollment-graduation.php`, new; the students sync and roster index stood in as `bin/test-feedback.php` stands them for `form_finished()`; the freeze's real class; `WPCPM_Enrollments` and `WPCPM_Enrollment_States` real, as `bin/test-enrollment-states.php` loads them, with its stand-ins):

- Off and not frozen: a recording of `form_finished()`'s Airtable requests and meta writes for `set`, `owed` and `not-in-base`, taken on the unchanged code, is the same after the change; `owing()` and `retry()` answer as before.
- Frozen: `form_finished()` answers `kept`, records no Airtable request, writes `META_KEPT` and no `META_OWED`; a second call keeps the first time; `owing()` does not list the account (a kept send is never owed); `retry()` answers `wpcpm_people_frozen`.
- Site mode, the student "Źdźbło Łąkowe" enrolled: `form_finished( 61, 61 )` moves the enrollment to `pending`, its history row on the `student` ground; `form_finished( 61, 7 )` (an Administrator) on `manager`; a second call answers `already-set`; no Airtable request in either; `owing()` is `array()` with no `get_users()` recorded; `retry()` is `array()`.
- `kept_sends()` lists the two accounts holding the stamp, in ID order, from one query.
- `settle_kept()`: the move to `pending` on `student`, the stamp deleted, the key answered; run again, the key answered and no second move; an account with no current enrollment keeps its stamp and answers `wpcpm_grad_kept_none` with its sentence.
- Site mode, the move refused by the person's lock (held by the suite): tried again at `shutdown` (the suite fires it); held still, the answer is `owed`, one `enrollment_changed` row on `system` with data `array( 'form3' => 'not moved' )` and the message "Feedback form 3 was sent, but the move to Pending graduation was refused. Move the student by hand.", no `META_OWED` written, and `owing()` still `array()`; the lock let go before `shutdown`, the move is made there and no such row is written.
- `release_kept()`: while frozen, `wpcpm_people_frozen` and the stamp kept, no Airtable request; not frozen, the stamp deleted and `form_finished()`'s Airtable write made as today (the recording).
- `rows_of()` takes a roster row keyed `enrSITE0000000001` and one keyed " recSTU00000000010 " as before.
- `bin/test-administrators-dashboard.php`: "Students waiting to graduate" draws as before with the setting off, and in site mode lists no owed row.
- `bin/test-people-keys.php`: `rows_of`'s row leaves `$still`; its count and calls drop by 1, the calls found by 1; the rows by task lose `A44`.

**Mutations.** Count a kept send as owed (the `owing()` check while frozen). Move on the `manager` ground for the student (the ground check). Write Airtable from `release_kept()` while frozen (the frozen `release_kept()` check). Move a second time on a resumed `settle_kept()` (the run-again check).

**Keep working.** `bin/test-feedback.php`, `bin/test-students-sync.php`, `bin/test-uninstall.php`, the battery.

**Hands to.** A32a (`kept_sends()`, `settle_kept()`, M4), A31b (`release_kept()`, M4), A26a (`owing()`), A36b (`form_finished()`), A44b. REPORT for A at M4: `wpcpm_student_pending_frozen` for `uninstall.php`'s user meta list (frame 4.1). Changelog: none with the setting off.

**Size:** 1 slot. **Commit:** `People R2: Feedback form 3 moves the enrollment to Pending graduation in site mode, and is kept during the freeze`.

#### Task B9a (stream B, 0.5 slot): the key tests of the abilities, the table and the engagement

**Goal.** The abilities, the Students table's search and the engagement report take an enrollment or mentor key made on the site wherever they take a Students Reports or Mentors ID today (design 3.8, 3.9).

**Files.** Change `includes/class-wpcpm-ability-answers.php` (`mentor()`, `mentor_account()`, `roster_pool()`, `people_matching()`, `mentor_tracks()`, `tracks_holding()`), `includes/modules/class-wpcpm-students-table.php` (`search_ids()`), `includes/modules/class-wpcpm-mentor-engagement.php` (`holder_of()`); suites `bin/test-ability-answers.php`, `bin/test-students-screen.php`, `bin/test-mentor-engagement.php`, `bin/test-people-keys.php` (its 8 rows).

**Builds.** Each call below changes from `WPCPM_Mentors_Sync::is_record_id( $x )` to the `WPCPM_People_Keys` test named, on `trim( (string) $x )` (R1 item 3); the value used after the test is the one used before it:

- `mentor()`, line 833 (the mentor's own stamp): `is_mentor_key()`; line 845 (a mentee's key): `is_enrollment_key()`.
- `mentor_account()`, line 1122: `is_mentor_key()`.
- `roster_pool()`, line 1215 (a roster row's key): `is_enrollment_key()`. Lines 1201 and 1231 test an institution's key and stay (the frame's section 10, item 55: B9a changes the student test alone and corrects the pins, naming them in its report).
- `people_matching()`, line 1272: `is_enrollment_key()`.
- `mentor_tracks()`, line 1373 (a student's mentor card's key): `is_mentor_key()`.
- `tracks_holding()`, line 1406: `is_enrollment_key()`.
- `WPCPM_Students_Table::search_ids()`, line 276: `is_enrollment_key()`; line 502 (`roster()`, an institution) stays.
- `WPCPM_Mentor_Engagement::holder_of()`, line 424: `is_mentor_key()`.

Every suite that reaches one of these and does not load `includes/modules/class-wpcpm-people-keys.php` gains its `require_once` and nothing else (as A37, B1's file).

**Tests first:**

- `bin/test-ability-answers.php`: `mentor()` for an account stamped `mntSITE0000000001` answers its students; a mentee keyed `enrSITE0000000001` is listed; a mentee keyed `mntSITE0000000002` is not; the students lookup by `enrSITE0000000001` finds that student; an institution asked by its record ID reads its roster as before and one asked as `enrSITE0000000001` reads none; each padded `rec` value answers as before.
- `bin/test-students-screen.php`: a search for `enrSITE0000000001` finds the account stamped with it; for " recSTU00000000010 " as before; for `mntSITE0000000001`, nothing.
- `bin/test-mentor-engagement.php`: `holder_of( 'mntSITE0000000001' )` answers the account stamped with it; `holder_of( 'enrSITE0000000001' )` answers 0.
- `bin/test-people-keys.php` (counts read again on the day; with A37's and A41a's commits on the branch): the eight B9 rows leave `$still` (its calls drop by 10); `roster_pool`'s `$institution` row's calls go from 1 to 2 and the dual pin at line 576 reads `still` 0 and `institution` 2 (the frame's section 10, item 55; the corrected pins named in B9a's report); the calls found drop by 9; the rows by task lose `B9`. No other row changes.
- Off: every existing check on a `rec` key passes unchanged.

**Mutations.** An institution's key test moved by mistake (the institution-by-record-ID check and the `$institution` pin). Take a padded key unpadded (the padded checks). Swap `is_mentor_key()` and `is_enrollment_key()` in `mentor()` (the `mnt` mentee check).

**Keep working.** `bin/test-abilities.php` (if present) and every suite that loads `includes/class-wpcpm-ability-answers.php`, the battery.

**Hands to.** B9b (the readers of the same files, M6). Nothing for the loader. Changelog: none.

**Size:** half a slot. **Commit:** `People R2: the abilities, the Students table's search and the engagement report take the site's own keys`.

## Questions for the controller

None open: the nine this file first asked were ruled on 27 November (below).

## Where the frame and the code differ

1. **`roster_pool()`'s pinned calls** are not the code's (ruled: the frame's section 10, item 55).
2. **4.14's "its two key-test rows go"** (A41a): the rows test Airtable's own row IDs, not keys of the record; they move lists, the code unchanged (ruled: the frame's section 10, item 46).
3. **Feedback form 3's suite.** `form_finished()` is tested in `bin/test-feedback.php`, A's; A44a's checks go in the new `bin/test-enrollment-graduation.php` (3.2 says so), standing the feedback save in.
4. **The Registrations tab names Airtable** in every sentence about a written registration (`includes/modules/class-wpcpm-student-registrations-tab.php:126` to `129`, `302`, `444`); in site mode they would be false. A41a changes them (ruled: the frame's section 10, item 47).
5. **`held_for()` takes no time.** The plan of record counts a waiting registration for `WAIT_HOURS`; `held_for( $hash, $exclude_id )` (`includes/modules/class-wpcpm-student-registration.php:357`) has no `$now`, so the site-mode test reads `time()`, and its suite moves `META_QUEUED` instead of the clock.
6. **The registration's track is a status, the enrollment's a key.** The form stores the live track's status or `not-sure` (`WPCPM_Institution_Tracks::NOT_SURE`); A41a maps a status to its live row's key and `not-sure` to ''.

## Not written

Friday 4 December (A42a, A42b, A40a, A40b) is not in this file: the rulings on B1's file and Thursday's five took this session's room, and a thin Friday would be worse than none. The notes for it are in the notes folder.

## Rulings applied

All by the controller, 27 November.

1. The two key tests of `WPCPM_Student_Airtable_Row` move from `$still` to `$not_a_key`, no code changed (the frame's section 10, item 46). (A41a)
2. The words of Students > Registrations in site mode, nothing of Airtable: the state line, the three flashes, the introduction (item 47). (A41a)
3. The student who registered during the freeze is sent `student-registration-received` once, at step 8; A32b's, noted in A41a's hands-over (item 48). (A41a, A32b)
4. The untried key's note and `wpcpm_sreg_back`'s sentence; no "not confirmed" mark stored, A48a draws it from the history (item 49). (A41a, A48a)
5. The form's track status mapped to its live track's key, `not-sure` to none; `WAIT_HOURS` counted from the time queued (item 50). (A41a)
6. A refused move at Feedback form 3 tried once more at `shutdown`, then `owed` with one `form3` history row; the checks in `bin/test-enrollment-graduation.php` (item 51). (A44a)
7. `wpcpm_grad_kept_none` and its sentence (item 52). (A44a)
8. The confirmation's label, subject, body and page, read on the form's own page (item 53). (A41b)
9. "Not confirmed yet", its filter and its two lines (item 54). (A41c)
10. `roster_pool()`: the student test alone changed, the pins corrected to the code (item 55). (B9a)
11. `to_enrollment()` refuses while frozen only when asked to notify; with `notify` false, the switch's step 2, it makes the enrollment while frozen (item 56). (A41a)
