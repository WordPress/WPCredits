# Students and mentors off Airtable, release 2: stream A, Friday 4 and Monday 7 December (A34, A32a, A30a, A31b, A35a, A35b, A36a)

The frame (`docs/plans/2026-11-27-students-and-mentors-release-2.md`) binds this file: its sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Paths are written in full. "The battery", "the layout harness", "frame 4.7", "R1 item 45" and "design 8.4" are read as in `docs/plans/2026-11-27-students-and-mentors-release-2-steps-a1.md`; "frame 10, item 43" is an item of the frame's section 10. "The Watch card's UTC form" is `WPCPM_People_Move_Card::utc()`'s, "Monday 28 December, 02:05 UTC" with a no-break space before "UTC". Monday 28 December 2026, 00:00 UTC is 1798416000. The tasks before these (A56 to A31a) are built as `-steps-a1.md` and `-steps-a2.md` write them, with their rulings; stream B's A41a and A44a as `-steps-b2.md` writes them, with frame 10, items 46 to 55. The controller ruled on every question this file raised on 27 November (frame section 10, items 56 to 67); each ruling is written into its task, and "Rulings applied" at the end lists them.

### Friday 4 December

#### Task A34 (stream A, 1.5 slots): the Student Report Card, answers and hours on the enrollment

**Goal.** In site mode a student, or an Administrator on their card, reads and saves the report answers and the hours on the enrollment the card draws, with a history row and no Airtable request (design 9.1, 3.2; frame 4.2, 4.9).

**Files.** Change `includes/modules/class-wpcpm-student-report-form.php` (`values()`, `handle_save()`, `render()`, `render_body()`, `render_hours()`, `forget()`, `message()`, a new public `enrollment_key()`). Suites: `bin/test-report-form.php`. Must not touch `includes/modules/class-wpcpm-mentor-calls.php` (B's, A37's) or `bin/test-people-keys.php` (A34 holds no key test, frame section 5, item 10).

**Builds.** Every test of the mode is `WPCPM_People::on_site()`, behind `class_exists()` (33 suites load the students sync alone). A28a's freeze check stays the first act of `handle_save()` after the nonce and `user_can_edit()`.

- `enrollment_key( $student_id ): string` (this plan's choice of a name, read again by A35a, A35b and A36a): with the setting off, `''`. In site mode, the `record_id` of `WPCPM_Students_Sync::get_program( $student_id )` (the reader's program row, so the enrollment `account_keys_for()` chose: the current one, else the latest, design 9.1), trimmed, when `WPCPM_People_Keys::is_enrollment_key()` takes it and `WPCPM_People::enrollment( $key, 'record' )` answers an enrollment whose `user_id` is `$student_id`; else `''`. `WPCPM_Mentor_Calls::student_record()` is not asked in site mode: it takes no `enr` key until A37 (M4, Where the frame and the code differ, item 1).
- `values( $record )` in site mode: `$record` trimmed must be an enrollment key, else today's `wpcpm_no_record` error. The answer is the enrollment's `answers` (column => text, as the fill stores them), with `Hours` => its `hours` when not `''`. No transient is read or written, no Airtable client is made. Off: as today, request for request.
- `forget()` in site mode deletes nothing more: nothing is cached (it still deletes today's transient, which is harmless).
- `render_body()` and `render_hours()` in site mode read `enrollment_key()` in place of `student_record()` and `$program['record_id']`, and the track of the form from the enrollment's `track` (a track key, `''` read as `150h` by `fields()`). No key: the form says today's `wpcpm_no_record` sentence and `render_hours()` draws nothing, as today.
- `handle_save()` in site mode, after the freeze check: the key from `enrollment_key()`, none bouncing `report-no-record`. The fields are cleaned as today. Each cleaned answer is stored as `WPCPM_Airtable::flatten()` gives it (the fill's text, R1 items 62, 109), an empty one removed from `answers`; the teams answer (the `team` control, `WPCPM_Contribution_Teams::options()` ID => name) is stored as the ticked teams' names joined ", " and drawn ticked by name (frame 4.1: "a linked cell as its names"). Answers the track does not ask stay as stored (design 3.3). `Hours` goes to `hours` as its text. One `WPCPM_Enrollments::patch( $post_id, $changes, get_current_user_id(), $ground )`, `$changes` holding `answers` (the merged map), `hours` when posted, and `edited` (`gmdate( 'Y-m-d\TH:i:s.000\Z' )`, the form the fill stores Airtable's "Student report last edited" in; this plan's choice), `$ground` `student` for the student's own save and `manager` for anyone else's. Screenshots in site mode are A35a's; until it lands, a site-mode save posts no file to the enrollment and `store_images()` is not called (this plan's choice; A35a is Monday).
- On a patch answered with changes: `WPCPM_Student_Activity::stamp_report()` as today, and `update_user_meta( $student_id, WPCPM_Student_Activity::META_EDITED, time() )` (frame 4.9). `WPCPM_Students_Sync::apply_report()` is not called in site mode: A33b's listener rewrites the account's program row from the record. A patch answered with no change (the same answers) bounces `report-saved` and stamps nothing.
- A refused patch is never printed (R1 item 45): the typing is kept as today (`keep()`) and the bounce is `report-site-refused`, whose sentence is "Your report was not saved just now. Your answers are still in the form below: save it again in a moment."; from the hours box, "Your hours were not saved just now. They are still in the box: save them again in a moment." (frame 10, item 65). Today's `report-refused` and its "Airtable did not take ..." sentences stay for the setting off.

**Tests first** (`bin/test-report-form.php`, existing; its stand-ins as they are, `WPCPM_People`, `WPCPM_Enrollments` and `WPCPM_People_Keys` real on post stand-ins as `bin/test-enrollments.php` loads them, the audit real; the Airtable client a recording one that fails every request in site mode):

- Off: a recording of the requests and meta writes of `values()` (one read, the transient) and of `handle_save()` (one `update_records`, the stamps, `apply_report()`) for a save of three answers and the hours, taken on the unchanged code, is equal after the change; every existing case passes unchanged.
- Site mode, an enrollment `enrABCDEFGHIJKLMN` of "Pădure Înaltă" (account 61) on `150h` holding two answers and hours "12": `values( 'enrABCDEFGHIJKLMN' )` answers the two answers and `Hours` "12"; no request, no transient.
- Site mode, a save by account 61 of one changed answer "Am scris primul meu patch și 架空 花子 l-a revizuit." and hours "14": one `patch()` with `answers` (the changed one replaced, the other kept), `hours` "14", `edited` the time's ISO form; one `enrollment_changed` row on the `student` ground whose data names `answers` and `hours` and holds no answer text (R1 item 48: "Am scris" in no row); `META_EDITED` and `wpcpm_last_report_save` written; the flash `report-saved`; the recording client asked nothing.
- The same save by an Administrator (account 7, `CAP_MANAGE`): the row's ground `manager`, actor 7.
- An answer cleared: the column leaves `answers`. An answer for a question the track does not ask, present in `answers` before: still there after.
- The teams: a save ticking two teams stores "Polyglots, Training" and the form draws both ticked on the next read.
- The person's lock held: no write, the typing kept, the flash `report-site-refused`, its sentence "Your report was not saved just now. Your answers are still in the form below: save it again in a moment." letter for letter; from the hours box, "Your hours were not saved just now. They are still in the box: save them again in a moment."; neither holds "Airtable".
- Two enrollments of account 61, one `dropped_out` (older) and one `enrolled`: `enrollment_key( 61 )` is the enrolled one's, and a save writes it and leaves the other byte for byte (the mutation "draw a past enrollment's form as editable"). A key in the program row whose enrollment is another account's: `enrollment_key()` `''`, the save bounces `report-no-record`.
- A hand-made post naming a `read_only` question writes nothing to it in site mode either.
- Frozen in site mode is not reachable (the freeze refuses in site mode, frame 4.5); frozen with the setting off: A28a's case passes unchanged.

**Mutations.** Read the row live in site mode (the recording client in the site-mode cases). Write an answer the track does not ask (the kept-answer check: the save writes only the posted columns of the track's fields). Draw a past enrollment's form as editable (the two-enrollment check). Added: store an answer's text in the history row (the "Am scris" check); call `apply_report()` in site mode (the meta-writes recording of the site-mode save holds no `wpcpm_student_program` write).

**Keep working.** `php bin/test-report-form.php`, `bin/test-report-images.php`, `bin/test-students-screen.php`, `bin/test-people-freeze.php`, `bin/test-student-view-controls.php`, `bin/test-handlers.php`, the layout harness on the Student Report Card, the battery.

**Hands to.** A35a (the screenshots in site mode, `enrollment_key()`), A35b (`enrollment_key()` gains the asked earlier key), A36a (`enrollment_key()` for the feedback forms). Report for A51: guide note for `10-student-card.md`: from the move a report save is kept on the site.

**Size:** 1.5 slots. **Commit:** `People R2: in site mode the Student Report Card reads and saves the answers and hours on the enrollment`.

#### Task A32a (stream A, 1 slot): step 2, the registrations and the Feedback form 3 sends of the freeze

**Goal.** At the switch, each registration that arrived during the freeze becomes an enrollment waiting for a decision, and each Feedback form 3 sent during it moves its enrollment to Pending graduation, each once, a resumed step making none twice (design 8.4, step 2; frame 4.7).

**Files.** Change `includes/modules/class-wpcpm-people-switch.php` (step 2 in `run()`, a private worker). Suites: `bin/test-people-switch.php`. Must not touch `includes/modules/class-wpcpm-student-registration*.php` or `includes/modules/class-wpcpm-student-graduation.php` (B's).

**Builds.** Step 2 `arrivals`, in place of A31a's `wpcpm_people_switch_step` answer (frame 10, item 43; steps 3 and 8 keep it until A32b).

- The registrations: every one at `WPCPM_Student_Registration::STATE_WAITING` that does not carry `WPCPM_Student_Registration_Process::SIGNAL_HELD` (held for an Administrator, left out as the hourly run leaves it; in site mode Write it now makes it later; frame 10, item 59), oldest first (`in_states( array( STATE_WAITING ), 0, 'ASC', SIGNAL_HELD )`). With A41b built, an `unconfirmed` registration is not at `waiting`, so it is not taken. For each: its address from `fields_of()`; the address's lock (`WPCPM_Lock::take( WPCPM_Student_Registration::lock_name( $address ), WPCPM_Student_Registration::LOCK_TTL )`, the lock `process()` takes; frame 4.14); held, the registration is left `waiting`. Under it, `WPCPM_Student_Registration_Process::to_enrollment( $post_id, array( 'now' => time(), 'notify' => false ) )`, which makes the enrollment while frozen: with `notify` false it makes no freeze test (frame 10, item 56). The lock is let go in a `finally`.
- The facts of the registrations are read from the record, not kept by the loop, so a resumed step lists every one: each registration at `STATE_WRITTEN` whose outcome holds an `enrollment` key is listed `post_id => key` (with the setting off only step 2 writes such an outcome; A41a). A registration `to_enrollment()` filed `already` is listed `post_id => 'already'`, for step 8 to send it `student-registration-already` once (frame 10, item 58, A32b's); one left `waiting` (the lock held, the key not made, an `insert()` refusal) is listed `post_id => 'waiting'` and is made an enrollment by the hourly run once in site mode, with its notices then (A41a, A46).
- The sends: `WPCPM_Student_Graduation::kept_sends()`, each through `settle_kept( $user_id )`. Before each call the account is written into `OPT_STEPS['partial'][2]['sends']` (`$user_id => ''`), and after it its answer (the key, or the error's code), so a step killed halfway forgets none and an abandon can hand each back; `steps()` and the Watch card read the whole-number steps only (frame 10, item 57). A refused send keeps its stamp (A44a) and the step goes on.
- The step is stamped with `facts` `array( 'registrations' => array( post_id => key | 'already' | 'waiting' ), 'sends' => array( user_id => key | error code ) )` (no name, no address), and `OPT_STEPS['partial'][2]` is deleted with the stamp. The step's line is A31a's "Step 2, the registrations of the freeze: done."; after it, one line for each refused send, "%1$d: %2$s", the account ID and the refusal's sentence (frame 10, item 52; this plan's choice of no new words). The step sends nothing: `notify` false sends no email (A41a) and `settle_kept()` none.
- With A44a's `settle_kept()` or A41a's `to_enrollment()` not callable (`is_callable()`), the step answers `wpcpm_people_switch_step` with "This step of the switch is not built yet, so the switch stopped here." and stamps nothing (frame 10, item 43).

**Tests first** (`bin/test-people-switch.php`, existing; the real registration, process and graduation classes, merged at M4, on the post and user meta stand-ins of `bin/test-student-registration.php` and `bin/test-enrollment-graduation.php`, `WPCPM_Enrollments` and `WPCPM_Enrollment_States` real as `bin/test-enrollment-states.php` loads them, the real `WPCPM_People_Freeze` holding, the setting off; `wp_mail()` a stand-in recording every call):

- Three registrations queued during the freeze ("Źdźbło Łąkowe", "الواحة الخضراء", "架空 花子"), none of their addresses holding an enrollment: three `insert()` at `registered`, source `switch`, author 0; each registration `written` with its key; step 2 stamped with the three keys in `registrations`; `wp_mail()` recorded no call (the mutation "send a notice from step 2").
- A fourth registration whose address holds a current enrollment: no `insert()`, listed `already`, no email.
- A held registration (`SIGNAL_HELD`): not taken, still `waiting`, not in the facts.
- The address's lock of the first held by the suite: that one stays `waiting`, listed `waiting`; the other two are made.
- Two kept sends (accounts 61 and 62, each enrolled): both enrollments at `pending` on the `student` ground; `sends` `61 => key, 62 => key`; the stamps deleted. Account 63 kept with no current enrollment: `sends` `63 => 'wpcpm_grad_kept_none'`, its stamp kept, the line "63: This student has no current enrollment, so Feedback form 3 sent during the move moved nothing. Look at the student on the Students view."
- The resume: the step killed after the second registration's `to_enrollment()` and before the stamp (the stand-in throws), run again: no registration gets a second enrollment (`insert()` counted 3 over both runs), the facts list all three; killed after account 61's `settle_kept()`, run again: 61 is moved once (one `enrollment_moved` row), `sends` still names 61 with its key (read from `partial`), 62 settled now.
- A31a's and A27's readers take `partial` as no step: `steps()` answers step 2 unstamped while `partial` is there, and the Watch card draws no step 2 line for it.
- With A41b built (only then): an `unconfirmed` registration is not taken. Without it, the check is skipped and says so.
- Off: no page, cron or hook reaches step 2: the private worker is called from `run()` only (a source check of the class and of every file under `includes/`).

**Mutations.** Make a second enrollment on a resumed step (the resume's `insert()` count). Take an unconfirmed registration (only if A41b is built: its check). Send a notice from step 2 (the `wp_mail()` stand-in). Added: lose a settled send on a kill (the `partial` resume check); take a held registration (the held check).

**Keep working.** `php bin/test-people-switch.php`, `bin/test-student-registration.php`, `bin/test-enrollment-graduation.php`, `bin/test-people-freeze.php`, `bin/test-people-move-card.php`, `bin/test-cli.php`, `bin/test-roles.php`, the battery.

**Hands to.** A32b (step 8: `facts['registrations']`, its keys for `registered()` and `student-registration-received`, frame 10, item 48; its `already` ones, each sent `student-registration-already` once at step 8, frame 10, item 58), A41a (frame 10, item 56: its new check "frozen, with `notify` false, the enrollment is made", in stream B's file), A31b (the abandon reads the same registrations and `sends`, `partial` included). Report for A51: guide note for `34-admin-operations.md`: what step 2 makes and lists.

**Size:** 1 slot. **Commit:** `People R2: the switch makes the freeze's registrations and Feedback form 3 sends, each once`.

#### Task A30a (stream A, 1 slot): the way back's safety

**Goal.** Turning the record off keeps every account changed on the site since the switch: neither sync takes its role or its school, until `people_kept --clear`; and every registration the site made goes back to waiting, for the hourly retry to write to Airtable (design 8.9; frame 4.7).

**Files.** Change `includes/modules/class-wpcpm-people-switch.php` (`off()` whole, `kept()`, `clear_kept()`, `kept_command()`, `META_KEPT`), `includes/modules/class-wpcpm-students-sync.php` (`revoke_departed()`), `includes/modules/class-wpcpm-mentors-sync.php` (`phase_revoke()`), `includes/class-wpcpm-cli.php` (the `people_kept` wrapper), `uninstall.php` (the user meta). Create `bin/test-people-way-back.php`. Suites: `bin/test-students-sync.php`, `bin/test-mentors-sync.php`, `bin/test-cli.php`, `bin/test-uninstall.php`.

**Builds.** 4.7's `off()`, `kept()`, `clear_kept()`, `kept_command()`.

- `off( $actor )` (A25 built the setting, the restore and the row). With the setting off: zeros, no write, as A25 built. Else, in this order: (1) the kept stamps: one query of each record's post type (`WPCPM_Enrollments::POST_TYPE`, `WPCPM_Mentor_Records::POST_TYPE`, both statuses, IDs) and of the audit post type (kinds `enrollment_moved`, `enrollment_changed`, `mentor_rec_changed` by `META_KIND`, `post_date_gmt` at or after `switched_at()`, every row when it is 0), reading `META_ENROLLMENT` and `META_MENTOR_REC` by their constants (this plan's choice: the audit file is unchanged); every author above 0 of a record whose key `WPCPM_People_Keys::is_site_key()` takes, or whose key such a row names, gets `update_user_meta( $id, META_KEPT, time() )` unless it holds one (the first time stays); (2) step 6's kept values restored, the setting off and the row, as A25 built; (3) only once the row is written, every registration at `STATE_WRITTEN` whose outcome holds an `enrollment` key through `WPCPM_Student_Registration::back_to_waiting()`, a refused one passed over; a refused row puts the setting back on with no registration moved (frame 10, item 63). The answer: `kept` (the accounts stamped by this call), `registrations` (those put back). It asks nothing of the guard.
- `const META_KEPT = 'wpcpm_people_kept'`, public (frame 10, item 60), read by both syncs behind `class_exists()` and named in `uninstall.php`.
- `kept()`: the IDs holding `META_KEPT`, one `get_users()` by meta key, ID order. `clear_kept()`: deletes each and answers the IDs.
- `kept_command()` (frame 10, item 62): `people_kept` prints one account ID a line, then "Kept accounts: %d." or "No account is kept."; `--clear` without `--yes`, "This clears the stamp of every kept account, so the next sync may take a role away. Run it again with --yes."; with it, one ID a line, then "Stamps cleared: %d." Each count's singular through `_n()`. IDs only, nothing else of an account. The wrapper `people_kept( $args, $assoc_args )` in `WPCPM_CLI`, its docblock naming `[--clear]` and `[--yes]`.
- `revoke_departed()`: after a linked account's record is found not `known`, and before anything is written for it, an account holding `META_KEPT` (read behind `class_exists( 'WPCPM_People_Switch' )`; not loaded, no account is kept) is skipped whole: its active flag, its institution stamp, its mentor's list and its role stay; `$state['notices'][]` gets `"%s" kept: changed on the site after the move.` with the account's login (frame 10, item 61). `phase_revoke()` the same, after the activation's two holds and before `META_ACTIVE` and `META_MENTEES` are touched. No stat is added, so a run with no stamp writes the report it wrote before.
- `uninstall.php`: `delete_metadata( 'user', 0, WPCPM_People_Switch::META_KEPT, '', true )` beside the students sync's lines.

**Tests first** (`bin/test-people-way-back.php`, new; the switch's stand-ins as `bin/test-people-switch.php` builds them, the records and the audit real on post stand-ins as `bin/test-enrollments.php` loads them; the two revokes driven by reflection as `bin/test-students-sync.php:2044` and `bin/test-mentors-sync.php:542` drive them):

- `off()` on a site switched at 1798419480 holding: account 70, author of an enrollment `enrSITE0000000070` made by a school's import; account 71, a mentor activated on the site (`mntSITE0000000071`); account 72, author of an imported enrollment moved to `paused` at 1798420000 (an `enrollment_moved` row); account 73, whose only change is a `stamp_mailed()` (no row); account 74, whose enrollment's row is from 1798400000 (before the switch). Stamped: 70, 71, 72; not 73, 74. Answer `kept` 3. Every stamp is written before the setting (the write log; the mutation "stamp after the setting is written").
- Two registrations `written` with an `enrollment` outcome and one written to Airtable (outcome `record`): the first two go back to `waiting`, the third is untouched; `registrations` 2; `requeue()` is never called (a stand-in records it).
- The row refused: the setting back on (A25), no registration moved (frame 10, item 63), the stamps stay.
- `off()` while off: zeros, no write; the guard stand-in is never asked.
- `kept()` lists 70, 71, 72; `clear_kept()` answers them and leaves none.
- The revokes, `student_on_inactive` and `on_inactive` at `revoke`: account 72 not in the read set and stamped keeps the Student role, `META_ACTIVE`, `META_INSTITUTION`; the notice is `"student-seventytwo" kept: changed on the site after the move.` (its login); account 75, not in the read set and not stamped, loses the role as today; account 71 keeps the Mentor role and `wpcpm_mentees`.
- Off, with no stamp anywhere: R1's recordings of both syncs' runs (the cases of `bin/test-students-sync.php` and `bin/test-mentors-sync.php` around their revoke steps, and the pinned report hashes, such as `wpcpm_mentors_report #485beb589ab4`) pass unchanged, with the switch class loaded and not loaded.
- `bin/test-cli.php`: `people_kept`, `people_kept --clear`, `people_kept --clear --yes` print item 62's lines letter for letter ("Kept accounts: 3.", the preview sentence, "Stamps cleared: 3."), no login or address; the last leaves no stamp.
- `bin/test-uninstall.php`: a seeded `wpcpm_people_kept` on the suite's student is gone; the student keeps `nickname` only.

**Mutations.** Stamp after the setting is written (the write log). Let a revoke take a stamped account's role (the revoke checks). Leave a site-mode registration at written (the two put back). Let `off()` ask the guard (the guard stand-in). Call `requeue()` for a written registration (the `requeue()` stand-in). Added: stamp an account whose only change is an email stamp (account 73); count a row from before the switch (account 74).

**Keep working.** The five suites, `bin/test-people-switch.php`, `bin/test-settings.php`, `bin/test-sync-guard.php`, `bin/test-mentors-sync-guard.php`, `bin/test-student-registration.php`, `bin/test-roles.php`, the battery.

**Hands to.** A31b (`off()` stays guard-free), A30b of stream B (the history it lists). Report for A51: changelog "Turning the students' and mentors' record off keeps every account changed on the site; wp wpcredits people_kept --clear ends that."; guide note for `34-admin-operations.md`: the way back and `people_kept`.

**Size:** 1 slot. **Commit:** `People R2: the way back keeps every account changed on the site, and puts the site's registrations back to waiting`.

### Monday 7 December

#### Task A31b (stream A, 1 slot): `--abandon`, and a tab drawn before the switch

**Goal.** The sitting can be abandoned before step 7, undoing steps 6 to 2 and lifting the freeze; and a Settings > Advanced tab drawn before step 7 never turns the record off (design 8.4; frame 4.7).

**Files.** Change `includes/modules/class-wpcpm-people-switch.php` (`abandon()`, `command()`'s `--abandon`), `includes/class-wpcpm-settings-screen.php` (the people twin of `record_switch()`, `draw_marked()`). Suites: `bin/test-people-switch.php`, `bin/test-settings.php`, `bin/test-cli.php`.

**Builds.**

- `abandon( $options )`, `$options` `actor`: the switch's lock first (`wpcpm_people_switch_running`, its sentence). Step 7 stamped: `wpcpm_people_abandon_late`, "The site keeps the record now. To go back, untick the setting: see the way back." (design 8.4). No step stamped, no `partial` and not frozen: "There is no sitting to abandon. Nothing was changed.", exit 0, no write (frame 10, item 64). Else, in this order: (1) when `OPT_STEPS` holds `kept`, the two values restored as `off()` restores them (A25); (2) every registration at `STATE_WRITTEN` whose outcome holds an `enrollment` key (A32a's reading, which a stamped and a killed step 2 both leave): its enrollment through `WPCPM_Enrollments::remove( $key, $actor )` (status `wpcpm_removed`, nothing deleted), then the registration through `back_to_waiting()`; (3) `WPCPM_People_Freeze::off( $actor, 'abandon' )`, its refusal ending the abandon with it; (4) the accounts of step 2's `sends` (stamped or `partial`) and every account of `kept_sends()`, each once, through `WPCPM_Student_Graduation::release_kept()`, a refused one named on a line, "%1$d: %2$s", and passed over; (5) one row through `record_program()`, kind `people_moved`, ground `system` for actor 0 else `manager`, data `array( 'abandoned' => true )`, message "The move was abandoned.", written last; (6) `OPT_STEPS` deleted. Step 3's stamps stay. A refused row (5) answers `wpcpm_people_history` and leaves `OPT_STEPS`, so a second run redoes each part, each safe to repeat (frame 10, item 64).
- `command()`: `--abandon` calls `abandon()` with `actor` `get_current_user_id()` and prints "Enrollments removed: %d.", "Registrations back to waiting: %d.", "Feedback form 3 sends handed back: %d.", "The sitting was abandoned and the freeze is lifted." (each count's singular through `_n()`; frame 10, item 64), in place of A31a's `wpcpm_people_switch_step` answer (frame 10, item 43); a refusal is the error with its sentence. The Airtable lines are not printed for it (A31a).
- The stale tab: in the people twin of `record_switch()` (A25's), when the box is posted as drawn off (`FIELD_DRAWN['people_on_site']` is `WPCPM_Settings::fingerprint( false )` and the box unticked) while the stored value is on, the save already keeps it on (`WPCPM_Settings::save()`'s drawn rule); the handler adds `people_on_site` to the kept channel, and `draw_marked()` draws it with "The students' and mentors' record was turned on after this page was drawn, so it was left on. To turn it off, open the tab again." (design 8.4) in place of the generic sentence, at the row and in the warning summary (this plan's choice of where; the setting's own words). `change()` is not called.

**Tests first** (`bin/test-people-switch.php`, as A32a builds it; `bin/test-settings.php`, existing):

- Steps 1 to 6 stamped, `kept` `checker_skip_airtable` false and the scan's time 1798430000, two step 2 enrollments, one kept send (account 61): `abandon()` restores both values (the setting false, the scan event at 1798430000), removes both enrollments (status `wpcpm_removed`, their posts and meta still there), puts both registrations at `waiting`, lifts the freeze (one `people_frozen` row, `why` `abandon`), then calls `release_kept( 61 )` once; the order is that (the recording; the mutation "hand the form 3 sends back before the freeze lifts"); one `people_moved` row, data `abandoned` true; `OPT_STEPS` gone; step 3's stamps still on the other enrollments.
- Step 7 stamped: `wpcpm_people_abandon_late` with the design's sentence, nothing written. The mutation "allow an abandon after step 7".
- Step 2 killed (no stamp, `partial` holding account 62): the abandon removes the enrollment the killed step made and releases 62.
- Nothing stamped, not frozen: "There is no sitting to abandon. Nothing was changed.", exit 0, no write, no row.
- The freeze's row refused: the abandon stops with `wpcpm_people_history`, no `release_kept()` call; run again once the log takes rows, it ends, and no enrollment is removed twice (`remove()` answers true for a removed one).
- `bin/test-cli.php`: `people_switch --abandon` prints item 64's four lines in order ("Enrollments removed: 2." first), no name, no address.
- `bin/test-settings.php`: stored on, the tab posted with the box unticked as drawn off: the setting stays on, every other setting of the tab is saved, the tab drawn next holds the stale sentence letter for letter at the row and in the warning summary, and `change()` was not called (no `people_moved` row). Stored on, drawn on, posted unticked: `off()` runs (A25's case, unchanged).
- Off: a save of Settings > Advanced whose drawn and stored values of `people_on_site` are both off saves every setting of the tab as before (the existing saves of the advanced scope pass unchanged), and the tab drawn after it equals the drawing taken on the unchanged code but for A25's row (A25's md5 pin), byte for byte.

**Mutations.** Allow an abandon after step 7 (the late check). Leave a step 2 enrollment live (the removed status checks). Hand the form 3 sends back before the freeze lifts (the order recording). Let a stale tab turn the record off (the stale save check). Added: delete an enrollment on an abandon (the post still there); skip a send settled by a killed step 2 (the `partial` check).

**Keep working.** `php bin/test-people-switch.php`, `bin/test-settings.php`, `bin/test-settings-choices.php`, `bin/test-cli.php`, `bin/test-people-freeze.php`, `bin/test-student-registration.php`, `bin/test-enrollment-graduation.php`, the layout harness on Settings > Advanced, the battery.

**Hands to.** A32b (steps 3 and 8 beside a working abandon). Report for A51: guide note for `34-admin-operations.md`: `--abandon`, and the stale tab's sentence for `31-admin-settings.md`.

**Size:** 1 slot. **Commit:** `People R2: the sitting can be abandoned before step 7, and a stale tab never turns the record off`.

#### Task A35a (stream A, 1 slot): files per enrollment, and the certificate code read-only

**Goal.** In site mode the card's screenshots are the drawn enrollment's, added and removed there, and its certificate code is shown to the student, read-only, once its day is recorded (design 9.1, 7.2, 11.2, I12; frame 4.13).

**Files.** Change `includes/modules/class-wpcpm-student-report-form.php` (`images()`, `store_images()`, `handle_image_remove()`, `render_body()`'s context, the code's row), `includes/modules/class-wpcpm-people-files.php` (a reader of one enrollment's images). Suites: `bin/test-report-form.php`, `bin/test-report-images.php`, `bin/test-people-files.php`. Must not touch `includes/modules/class-wpcpm-certificate-codes.php` (B's).

**Builds.**

- `WPCPM_People_Files::images_of( array $files ): array` (this plan's choice of a name): column => attachment ID, the last entry of each column of an enrollment's `files` that holds an `attachment` above 0; a stored private file (`path`) is not an image and is left out.
- `images( $student_id, $key = '' )`: with the setting off or `$key` `''`, as today (the account's `_wpcpm_report_images`). In site mode the card passes `enrollment_key()` and gets `images_of()` of that enrollment's `files`. The account's map is never written in site mode and never removed (I12).
- The save in site mode: `store_images()` stores each new picture as today (private, generated name, the student its author) and puts it in the enrollment's `files` through the same `patch()` as the answers (A34), `array( 'airtable' => '', 'attachment' => <ID>, 'name' => <its file name> )` as the fill writes the account's copies (`copy_account_images()`), replacing the column's entry; a replaced attachment is deleted after the patch is taken, as today, unless the account's map names it.
- Remove in site mode: the column must hold an image in the drawn enrollment's `files`, else `report-image-none`; one `patch()` of `files` without it (no Airtable request); then the attachment is deleted unless the account's map or another enrollment's `files` names it (this plan's choice, so an image copied from the account still shows on the way back); a patch refused is `report-image-kept`. `WPCPM_Students_Sync::forget_report_file()` is not called in site mode.
- The code's row: a `read_only` question whose column name starts with `WPCPM_People_Fill::CODE_PREFIX` in any letter case (the fill's rule, so no column is named by a school) is drawn in site mode from `WPCPM_Certificate_Codes::for_enrollment( $enrollment, get_current_user_id() )` (behind `class_exists()`; not loaded, `''`), the enrollment read with the source `record`; `''` draws the row as an unanswered read-only question draws today. The code is never put in `values()`, a transient, the context's cache or the kept typing (frame section 2).

**Tests first** (`bin/test-report-images.php`, existing, its stand-ins as they are, the record's classes real as A34 loads them; `bin/test-report-form.php`; `bin/test-people-files.php`):

- Off: every existing case of `bin/test-report-images.php` passes unchanged, and a recording of the user meta writes of one upload and one Remove on the unchanged code is equal after the change (`_wpcpm_report_images` read and written as before).
- Site mode, an upload to the drawn enrollment `enrABCDEFGHIJKLMN`: its `files` holds the new entry; `_wpcpm_report_images` byte for byte as before; no Airtable request; the card draws the picture from the enrollment.
- Two enrollments of account 61, each holding an image in one column (attachments 501 and 502): Remove on the card removes 502 from the drawn one only; 501 and the other enrollment's `files` untouched (the mutation "remove an image from another enrollment").
- An image the account's map also names (copied by the fill): Remove drops it from `files` and keeps the attachment.
- `images_of()`: a column with two entries answers the last; a `path` entry is left out.
- The code: an enrollment with `graduation.code_date` "2026-12-30" and its track's code "CODE-ŹDŹBŁO-1" in the stand-in store: the student's card (viewer 61) and an Administrator's draw it in the code's row; `code_date` empty: `''` (the mutation "show a code before its day"); over the route as the student's mentor (audience `mentor`): `''` (the mutation "print a code to a mentor"); "CODE-ŹDŹBŁO-1" is in no transient, option or flash after either drawing.

**Mutations.** Remove an image from another enrollment (the two-enrollment check). Show a code before its day (the empty `code_date` check). Print a code to a mentor (the route check). Added: write the account's map in site mode (the map byte check); delete an attachment the account's map names (the copied-image check).

**Keep working.** `php bin/test-report-images.php`, `bin/test-report-form.php`, `bin/test-people-files.php`, `bin/test-people-fill.php`, `bin/test-image-upload.php`, `bin/test-privacy-guard.php`, the layout harness on the Student Report Card, the battery.

**Hands to.** A35b (the code and the images for an opened earlier enrollment), A47 (`for_enrollment()` on the card the same way). Report for A51: guide note for `10-student-card.md`: screenshots and the code after the move.

**Size:** 1 slot. **Commit:** `People R2: in site mode each enrollment keeps its own screenshots, and the code shows once its day is recorded`.

#### Task A35b (stream A, 1 slot): the route by key, "Earlier tracks" and the Administrators' link to the card

**Goal.** In site mode the route `wpcpm/v1/report/<record>` draws the enrollment its key names, so a mentor of an earlier track reads the track they mentored; a student reads their earlier tracks; and an Administrator opens the enrollment card from the student's card (design 9.1; frame 4.1's Routes).

**Files.** Change `includes/modules/class-wpcpm-student-report-form.php` (`register_route()` unchanged, `rest_permission()`, `audience_for()`, `rest_report()`, `render_body()`'s key, `enrollment_key()`'s asked key), `includes/modules/class-wpcpm-students-dashboard.php` (the fold, the link). Suites: `bin/test-report-form.php`, `bin/test-students-screen.php`. Must not touch `includes/modules/class-wpcpm-institution-roster.php` (`claim()` is A38a's) or `includes/modules/class-wpcpm-administrators-dashboard.php`.

**Builds.**

- The route in site mode, the key trimmed and taken only by `WPCPM_People_Keys::is_enrollment_key()` (a mentor key or anything else is `false`); the enrollment is `WPCPM_People::enrollment( $key, 'record' )` (by its key or an old Airtable ID, design 3.8). `rest_permission()`: an Administrator; else the viewer's mentor record (`WPCPM_Mentor_Records::for_user()`), active, whose key equals (frame 10, item 66) the enrollment's `mentor`, or the enrollment's key on the viewer's mentee list as today; else today's `claim()` (A38a moves it), and then, in site mode, also the enrollment's `institution` equal to `WPCPM_Institution_Members::institution_of( viewer )` (this plan's choice: a claim made on a Students row never reaches an enrollment another school holds now). A refusal is `false`, as today. `audience_for()`: the same grounds in the same order. `rest_report()`: the account `WPCPM_People::user_for_key( $key )` (an enrollment's author only, A56), none drawing today's "That student has no account on this site yet, so there is no report to show."; `render_body()` of that enrollment, read-only, its own track's fields, with A35a's images and code for it.
- `enrollment_key( $student_id )` takes the asked key `wpcpm_enrollment` (`WPCPM_Request`, this plan's choice of the argument, the name of 4.17's `ARG_ENROLLMENT`) when it is one of the student's own enrollments (`WPCPM_People::enrollments_of()`), else the drawn one. An asked one that is not the drawn one is drawn read-only: no form, no Save, no Remove; the hours box is not drawn for it.
- "Earlier tracks", in site mode only, on the Student Report Card under the identity block of "My profile" (Where the frame and the code differ, item 2), when `WPCPM_People::enrollments_of( $student_id )` holds more than one: an inner fold (`WPCPM_UI::inner_open()` with "Earlier tracks") listing every enrollment but the drawn one, each a list row (`inner_item()`): the track's name (`WPCPM_Program::labels()` of its `status`), the state's one word as a tag in its tone (`WPCPM_UI::tag()`, design 3.3's table), the dates as the "Internship duration" row writes them, and the quiet action "Open" (`WPCPM_UI::button()`, quiet), linking the card with `wpcpm_enrollment` set to its key. The words "Earlier tracks" and "Open" are design 9.1's.
- "Open the enrollment card", in site mode only, for a viewer holding `CAP_MANAGE`, after the "Viewing as student" switcher (the card's Administrators-only line, item 2): a quiet link to `add_query_arg( 'wpcpm_enrollment', $key, WPCPM_Administrators_Dashboard::view_url( 'students' ) )`, the values of 4.17's `VIEW_STUDENTS` and `ARG_ENROLLMENT`, whose constants A48a adds on Thursday 10 December.

**Tests first** (`bin/test-report-form.php` for the route; `bin/test-students-screen.php` for the card, its stand-ins as they are):

- Off: the route's three audiences answer as before (the existing route cases pass unchanged); the card drawn with the setting off, for a student with two enrollments on the record, equals its drawing on the unchanged code byte for byte (no fold, no link).
- Site mode: mentor M (active record `mntSITE00000000M1`) of a closed earlier enrollment `recREPA000000000A` of student 61 (state `graduated`, `mentor` `mntSITE00000000M1`), not on M's list: the route answers it, audience `mentor`; with M's record `inactive`: `false` (frame 10, item 66).
- The key `mntSITE00000000M1` itself on the route: `false` for M, and for an Administrator the route draws no student (the mutation "let a mentor key open a report"; R1 item 169).
- A member of School A with the old Students ID `recSTUb00000000B` of a student whose enrollment is at School B: `false`, whatever `claim()` answers (a `claim()` stand-in passing), and no Airtable request in site mode once A38a lands (the mutation "let a member read a student of another school by an old Students ID").
- An Administrator reading `enrABCDEFGHIJKLMN`: drawn read-only with its own track's fields; a padded " enrABCDEFGHIJKLMN " the same (R1 item 3).
- The fold: student 61 with one enrollment: no "Earlier tracks" (the mutation "draw the fold with one enrollment"); with three ("Foundations Track" enrolled, "Intro to Contribution" dropped out, "Translator Track" graduated, the student named "架空 花子", names from the suite's labels), the fold lists the two not drawn, each with its word ("Dropped out", "Graduated"), its dates and "Open"; "Open" with `wpcpm_enrollment` of the dropped one draws it with no `<form`; an asked key of another student's enrollment draws the student's own drawn one.
- The link: an Administrator sees "Open the enrollment card" with `wpcpm_view=students&wpcpm_enrollment=<key>`; the student does not.

**Mutations.** Let a mentor key open a report (the mentor key check). Let a member read a student of another school by an old Students ID (the School B check). Draw the fold with one enrollment (the one-enrollment check). Added: let an inactive mentor read an earlier track (the inactive check); draw an opened earlier enrollment as a form (the no `<form` check).

**Keep working.** `php bin/test-report-form.php`, `bin/test-students-screen.php`, `bin/test-report-images.php`, `bin/test-institution-student-view.php`, `bin/test-mentors-dashboard.php`, `bin/test-privacy-guard.php`, the layout harness on the Student Report Card, the battery.

**Hands to.** A36a (`enrollment_key()` with the asked key), A47 and A48a (the link's target: A48a may write its constants in the link), A38a (`claim()` beside this second check), M6 (`includes/modules/class-wpcpm-students-dashboard.php` goes to stream B after it). Report for A51: guide note for `10-student-card.md` ("Earlier tracks") and `62-admin-steps-students.md` (the link).

**Size:** 1 slot. **Commit:** `People R2: in site mode the report route draws the enrollment its key names, and the card lists earlier tracks`.

#### Task A36a (stream A, 1 slot): the feedback forms read the enrollment

**Goal.** In site mode the feedback forms read the answers and the forms offered from the enrollment the card draws, with no Airtable request (design 3.4, 9.1).

**Files.** Change `includes/modules/class-wpcpm-student-feedback.php` (`record_for()`, `values()`, `prior_answers()`, `courses()`, `forms_for()`, `render()`'s editable test). Suites: `bin/test-feedback.php`.

**Builds.** Every test of the mode is `WPCPM_People::on_site()`, behind `class_exists()`.

- `record_for( $student, $program, $create )` in site mode: `WPCPM_Student_Report_Form::enrollment_key( $student->ID )` (A34, A35b); `''` is today's `wpcpm_feedback_none` "You have no feedback record yet."; `$create` makes nothing, no Feedback row and no stamp (`META_RECORD` and `META_RECORD_PLACEMENT` are left as they are). No Airtable client is made.
- `values( $record )` in site mode: the key must be an enrollment key, else `array()`; the enrollment's `feedback` as one column => value map: `older`'s answers first, then each form's (`f1`, `f2`, `f3`, `f4`, `f50h`) over them, and each form's `mentor`, when set, as its `F<n> - Mentor` column holding `array( <mentor key> )`, the shape a linked cell is read in today (this plan's choice, so `unlocked()`, `is_complete()` and `render_field()` read it as before). No transient.
- `prior_answers( $record )` in site mode: `values( $record )`, no request.
- `courses()` in site mode: every key `''`, no request (its one caller, the students sync, does not run then; a second guard).
- `forms_for( $program )` in site mode: from the drawn enrollment's state: `dropped_out`, `not_moving_forward`, `failed` give `array( 'f4' )`; every other state `array( 'f1', 'f2', 'f3' )`, as today's rule reads a status (design 3.3's states; `graduated` asks the stage forms, as `is_graduate()` does today).
- `render()`: an enrollment opened from "Earlier tracks" (A35b) draws its forms with `$can` false.
- The writes stay as today until A36b: in site mode `handle_save()` is not changed here, and A36b moves it; A36a's suite pins that no site-mode page reaches a Feedback row read.

**Tests first** (`bin/test-feedback.php`, existing; its recording HTTP layer under the real `WPCPM_Airtable`, line 133; the record's classes real as A34 loads them):

- Off: every existing case passes unchanged, the request recording of `record_for()` (one `fetch_page` by `LOWER({Email})`) and of `values()` (one `get_record`) equal to the unchanged code's.
- Site mode, the enrollment `enrABCDEFGHIJKLMN` of account 61 holding `f1` answers ("How satisfied are you with the program?" => "5", a free text answer "الواحة الخضراء كانت مفيدة") and `mentor` `mntSITE00000000M1`, and `f2` empty: `record_for()` answers the key; `values()` holds the two answers byte for byte and `F1 - Mentor` `array( 'mntSITE00000000M1' )`; the HTTP layer recorded nothing.
- Two enrollments of account 61, the older one holding `f1` answers "3": the drawn one's `values()` does not hold "3" (the mutation "read another enrollment's `f1`").
- `forms_for()`: `dropped_out` answers `f4`; `enrolled` and `graduated` the three stage forms.
- `courses()` in site mode: each key `''` and no request (the mutation "ask Airtable for the course in site mode").
- `record_for( ..., true )` with no enrollment: `wpcpm_feedback_none` with "You have no feedback record yet.", no `create_records` request.
- An opened earlier enrollment: its forms drawn with no `<form`.

**Mutations.** Read another enrollment's `f1` (the two-enrollment check). Ask Airtable for the course in site mode (the `courses()` check). Added: create a Feedback row in site mode (the `create_records` check); draw an earlier enrollment's form as editable (the no `<form` check).

**Keep working.** `php bin/test-feedback.php`, `bin/test-report-form.php`, `bin/test-students-sync.php`, `bin/test-students-screen.php`, `bin/test-enrollment-graduation.php`, `bin/test-people-freeze.php`, the layout harness on the Student Report Card, the battery.

**Hands to.** A36b (the writes, the `F<n> - Mentor` key, the F3 consents, onto the same `values()` shape). Report for A51: nothing a person reads changes.

**Size:** 1 slot. **Commit:** `People R2: in site mode the feedback forms read the enrollment the card draws`.

## Where the frame and the code differ

1. **`WPCPM_Mentor_Calls::student_record()` takes no `enr` key** (`includes/modules/class-wpcpm-mentor-calls.php:177`, `WPCPM_Mentors_Sync::is_record_id()`), and A37 changes it at M4, after A34 is built. The report form's site mode reads the program row's `record_id` through `enrollment_key()` instead, which the views write from the record (A33b), so a site-made enrollment's card works from A34.
2. **The Student Report Card has no item header and no manager line** (`includes/modules/class-wpcpm-students-dashboard.php`: `render_switcher()`, `render_identity()`, `render_program()`; the shared parts are off on the Report Cards, `WPCPM_UI::enter( 'report-cards' )`, line 253). Design 9.1 places "Earlier tracks" under the item header and the link on the manager line. A35b puts the fold under the identity block of "My profile" and the link after the "Viewing as student" switcher, the card's one Administrators-only line.
3. **The report form stores Airtable's cells, not the record's text.** A linked cell (the contribution teams) arrives from Airtable as IDs and is matched by ID (`render_teams()`, line 1616); the record stores names (frame 4.1). A34 matches and stores names in site mode.
4. **4.7's `off()` order meets frame 10, item 13** (settled by frame 10, item 63).
5. **Frame 4.14 has `to_enrollment()` refuse while frozen, and step 2 runs frozen** (settled by frame 10, item 56).
6. **A35b's route reaches `claim()`, which still reads Airtable** until A38a (Tuesday 8 December): a member's read of an `enr` key is refused by `claim()`'s shape test (line 379) until then, which fails closed.

## Rulings applied

Each by the controller, 27 November 2026.

1. `to_enrollment()` makes no freeze test with `notify` false, so step 2 makes the enrollments while frozen; A41a gains that check (frame 10, item 56; A41a's, in stream B's file).
2. Step 2 writes its settled sends into `OPT_STEPS['partial'][2]` as it goes, deleted with the stamp (item 57).
3. A freeze registration filed `already` is sent `student-registration-already` once at step 8 (item 58; A32b's).
4. Step 2 leaves out a registration held for an Administrator (item 59).
5. `WPCPM_People_Switch::META_KEPT = 'wpcpm_people_kept'`, public (item 60).
6. A revoke skips a kept account whole, with one notice by its login and no count added (item 61).
7. `people_kept`'s lines (item 62).
8. `off()` puts the registrations back only after its row is written (item 63; difference 4).
9. The abandon's lines, its message and its row written last (item 64).
10. The two site-mode sentences of a save not taken (item 65).
11. Only an active mentor record that is the enrollment's own mentor reads an earlier track (item 66).
12. Differences 1, 2 and 3 accepted as written (item 67); 5 is settled by item 56, and 4 by item 63.
