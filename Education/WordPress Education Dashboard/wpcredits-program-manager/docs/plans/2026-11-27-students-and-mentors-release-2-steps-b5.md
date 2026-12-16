# Students and mentors off Airtable, release 2: the steps of stream B, Wednesday 9 December (B8c, B8d, B5, B6, B9b, B9c, B28)

The frame's sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Every path is written in full. "The frame" is `docs/plans/2026-11-27-students-and-mentors-release-2.md`, with its section 10 (the amendments, binding; "item N" below is its item; items 189 to 193 were ruled on 4 December and reach the branch with this file); "the design" is `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md`; "R1" is `docs/plans/2026-11-27-students-and-mentors-release-1.md`; "B4's file" is the steps of Tuesday 8 December for stream B (`-steps-b4.md`, where B7, B8a, B8b and B30 are), "B3's file" `-steps-b3.md`. Every test of the mode is `WPCPM_People::on_site()` and every test of the freeze `WPCPM_People_Freeze::holds()`, each guarded by `class_exists()` (frame 2, 4.5); a writer asks the freeze first, then the mode; a reader asks the mode alone. Every key test on a value read from a post, a row or a request is made on `trim( (string) $value )` and pins a padded value (R1 item 3). A refusal under the freeze is `WPCPM_People_Freeze::card_line()` wherever nothing typed is kept (item 129). Many changes in one request go inside `WPCPM_People_Views::batch()` (item 161).

These steps were read on `feature/people-r2` at `5fac561f` (stream A's files) and on `feature/people-r2-b` at `ed7297b8` (stream B's files: `b69d5f47`'s import with A43a's accounts class and A26b's `people_owed` being built). Line numbers below are those commits'; a function is found by its name. Stream B is a day ahead of the calendar, so Wednesday's five and a half slots stand as one list, built in this file's order. B8c is built once B7 and B8a are (B4's file), and B8d after B8c; both call B7's private `person()`. B8c and B8d are the one task first written as B8c, cut in two as ruled (Rulings applied, 2). B9b and B9c are built only once the sixth merge (M6, frame 3.3, Tuesday 8 December 13:00) has brought `includes/modules/class-wpcpm-students-dashboard.php` to stream B with A27's and A35b's changes (A35b is in A3's file and not built when this was written); a task started before it stops and reports. B9c is built on the frame's recommendation for section 9's item 1, which the product owner has not answered: every gate is one row of one table, so another answer changes that table and its checks, and B9c is not built before he answers or the controller says to build on the recommendation (Questions, 1). No task here calls into A43b, A44b, B23, B30, B25b, A30b, A31b, A35a, A36a, A29c, A29d, A57, A36b, A38a, A38b or A39a, and none relies on the store taking a second current enrollment for one person (item 190).

The non-Latin names every task that stores or prints a name uses: "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子".

## Wednesday 9 December

#### Task B8c (stream B, 0.5 slot): the exporter and the eraser reach a mentor's notes and calls about a student

**Goal.** WordPress's Export Personal Data and Erase Personal Data tools reach, by a person's address, a mentor's notes and calls about each of the person's enrollments, which B7 and B8a leave out, with the setting off as on; the erasure is made inside B8a's step for each enrollment (design 13.2; frame 4.18; item 192; the "Hands to." lines of B7 and B8a in B4's file; ruled, 2 and 4 under Rulings applied).

**Files.** Change `includes/modules/class-wpcpm-people-privacy.php` (`export()`, `erase()`'s step 4, new private helpers); suite `bin/test-people-privacy.php`. Must not touch `includes/modules/class-wpcpm-mentor-notes.php` or `-mentor-calls.php` (each is called through its public methods as built), `includes/modules/class-wpcpm-student-questions.php` or `includes/modules/class-wpcpm-tutor-store.php` (they keep their own exporter and eraser, by the account's address: `class-wpcpm-student-questions.php:80` to `:310`, `class-wpcpm-tutor-store.php:57`, `:422` to `:534`), the loader (nothing new to load).

**What the two stores hold today, read for this entry.**

- A mentor's note (`WPCPM_Mentor_Notes::POST_TYPE`, `private`): one `META_STUDENT` row per student it is about, the enrollment's key (a group session's note holds several, `class-wpcpm-mentor-notes.php:625` to `:627`); `META_STUDENT_NAME`, the student's name, and a title "Note on <name> - <time>" on a one-student note (`:457` to `:492`); a Need help? note is authored by the student, `META_SOURCE` `need_help`, and is already exported and erased by the student questions' tools through the account (`class-wpcpm-student-questions.php:129` to `:161`). No exporter or eraser reaches a note by its key today.
- A call (`WPCPM_Mentor_Calls::POST_TYPE`): `META_STUDENT` (account IDs), `META_RECORD` (enrollment keys), `META_NAME` and `META_ZONE` of the student who booked, its topic in `post_content` (`class-wpcpm-mentor-calls.php:944` to `:972`); a group session holds one `META_STUDENT` and one `META_RECORD` row per attendee and no name (`:780` to `:810`); a cancelled call goes to the trash, not away (`:1081` to `:1084`), so `for_record()` and `for_student()` (`private` only, 200 at most) do not see it. Nothing exports or erases a call.

**Builds.** Everything runs in both modes, as B7 and B8a do; the erasure is refused whole while frozen by B8a's first step, so nothing below runs then.

- `export()` gains two groups, after the registrations, in this order, each value through `esc_html()`, an empty value left out, `item_id` `ID . '-' . <group> . '-' . <post ID>`; the items join B7's one list, so its paging holds them (this plan's choice of every word below):
  - `wpcpm-people-mentor-notes`, "Mentors' notes": every note at `private` whose `META_STUDENT` rows hold one of the person's enrollment keys (compared exactly after `trim()`), its source not `need_help`, oldest first: "About" (the key), "Written on" (`post_date_gmt`, `Y-m-d H:i`, UTC), "Note" (`wp_specialchars_decode( post_content, ENT_QUOTES )`, as the questions' exporter reads a note). No author, no other student's key.
  - `wpcpm-people-calls`, "Calls with a mentor": every call at `private` or `trash` whose `META_RECORD` rows hold one of the keys or whose `META_STUDENT` rows hold the account, each once, by `META_START`: "Kind" ("Call", or "Group session" when `capacity()` is above 1), "Starts" and "Ends" (`Y-m-d H:i`, UTC), "Time zone" (`META_ZONE`, a call only), "Topic" (a call only: a session's topic is its mentor's), "State" ("Cancelled" in the trash, else "Booked").
- `erase()` gains, in B8a's order:
  - 4(b2), for each enrollment it erases, before 4(c): its notes and its calls. A note whose `META_STUDENT` rows hold only that key is deleted for good (`wp_delete_post( $id, true )`); a note about others too keeps them and loses that key's row alone (`delete_post_meta( $id, META_STUDENT, $key )`), its words left as the mentor wrote them (ruled). A call (`private` or `trash`) whose `META_RECORD` holds the key, under its mentor's booking lock (`WPCPM_Mentor_Calls::lock_for( <META_MENTOR> )`, not waiting, `forget_cached()` right after, `unlock_for()` at the end): with `capacity()` 1, deleted for good; a session keeps its other attendees and loses this one (`remove_attendee( $call_id, <the enrollment's account, or 0>, $key )`; ruled). A lock refused, or a delete WordPress refuses, leaves that enrollment for the next call: 4(c) and 4(d) are not made for it, it counts retained with B8a's sentence "A record was being changed at that moment and was left as it is. Run the erasure again." once in `messages`, and B8a's step 2 finds it again, since it is not erased.
  - 6(b), the account: every call (`private` or `trash`) whose `META_STUDENT` holds the account and that 4(b2) did not reach (one booked under a key the person no longer holds), under the same lock: a call deleted for good, a session losing the account's row (`remove_attendee( $call_id, $user_id, '' )`).
  - Each change counts in `items_removed`; nothing found changes nothing, so a second call answers `items_removed` false.
- No history row of its own; no hook added (`init()` is B7's and B8a's, unchanged).

**Tests first** (`bin/test-people-privacy.php`, extended, B7's fixture person: account 51, "Zdzblo@Example.org", `enrSITE0000000001` held by account 51, `enrSITE0000000002` held by the address alone; the stores real on the post and meta stand-ins; `WPCPM_Mentor_Calls::lock_for()` real on the option stand-ins; the deletes recorded):

- Off: with the setting off, `init()` hooks the same two filters and nothing more (the hook recorder), and `export()` and `erase()` answer as in site mode below (both modes reach the record).
- The fixture, beside B7's: note 801 about `enrSITE0000000001` alone, `META_STUDENT_NAME` "Źdźbło Łąkowe", text "Spoke about the first patch"; note 802 about `enrSITE0000000001` and `enrSITE0000000003` (a group session's); note 803, a Need help? note of account 51 about `enrSITE0000000001`; call 701 booked by account 51 for `enrSITE0000000001`, mentor 61, topic "Pytanie o blok", zone "Europe/Warsaw"; session 702 of mentor 61 with attendees 51 (`enrSITE0000000001`) and 53 (`enrSITE0000000003`), capacity 4; call 703 in the trash for `enrSITE0000000002`, no account.
- `export( ' zdzblo@example.org ' )`: after B7's groups, "Mentors' notes" holds notes 801 and 802 (not 803), each "About" `enrSITE0000000001`; "Calls with a mentor" holds 701 ("Call", "Pytanie o blok", "Europe/Warsaw", "Booked"), 702 ("Group session", no topic) and 703 ("Cancelled"). No other person's key (`enrSITE0000000003`) is in the answer.
- `erase( 'zdzblo@example.org' )`, site mode: notes 801 and 803 deleted, note 802 kept with `META_STUDENT` `enrSITE0000000003` alone; calls 701 and 703 deleted, session 702 kept with attendee 53 and `enrSITE0000000003` alone; `items_removed` true. Afterwards no post or meta row holds "Źdźbło", "Pytanie o blok" or "Spoke about the first patch" (every stand-in store searched).
- Mentor 61's booking lock held: `enrSITE0000000001` and its notes and calls untouched, `items_retained` true, B8a's sentence once; the next call, the lock let go, erases them.
- A second `erase()`: `items_removed` false, nothing written.
- Frozen: nothing read or written of either store (the recorders), `messages` the card line.

**Mutations.** Delete a group session's note whole (note 802's check). Delete a session whole (session 702's check). Leave the trashed call (call 703's check). Added: erase an enrollment whose call lock was refused (the lock check); export a Need help? note twice (note 803's check).

**Keep working.** B7's and B8a's checks, `bin/test-mentor-notes.php`, `bin/test-group-sessions.php`, `bin/test-student-questions.php`, `bin/test-tutor-transcripts.php`, the battery (`bin/test-roles.php` may fail only on the privacy class until M7).

**Hands to.** B8d (the same class, after it). Nothing for the loader or `uninstall.php`. Changelog line for A51: "WordPress's privacy tools also reach a mentor's notes and calls about a student." Guide note for A51 (`docs/sections/34-admin-operations.md`): what the export holds of notes and calls; that a group session's note or session keeps the other students, its words as the mentor wrote them.

**Size:** half a slot. **Commit:** `People R2: WordPress's privacy tools reach a mentor's notes and calls about a student`.

#### Task B8d (stream B, 0.5 slot): the exporter and the eraser reach a person's mentor applications and a school's lists

**Goal.** WordPress's Export Personal Data and Erase Personal Data tools reach, by a person's address, their mentor applications and their rows in a school's import lists, which B7 and B8a leave out, with the setting off as on (design 13.2; frame 4.18; items 186, 192; the "Hands to." lines of B7, B8a and B30 in B4's file; ruled, 2 and 3 under Rulings applied).

**Files.** Change `includes/modules/class-wpcpm-people-privacy.php` (`export()`, `erase()`'s steps 5 and 8, new private helpers); suite `bin/test-people-privacy.php`. Must not touch `includes/modules/class-wpcpm-mentor-application.php`, `-institution-import.php`, `-institution-create.php` (each is called through its public methods and constants as built), the loader (nothing new to load). Built after B8c.

**What the two stores hold today, read for this entry.**

- A mentor application (`WPCPM_Mentor_Application::POST_TYPE`): its answers (name, address, profile, every answer) in `META_FIELDS`, the consent evidence, and a history of events with notes; found by `META_EMAIL`, `email_hash()` of the address (`class-wpcpm-mentor-application.php:86`, `:395`); `forget( $post, $days, $actor )` deletes one for good and keeps what it counted for the feed and a line of the log (`:1208`). Nothing exports or erases one.
- A school's list (`WPCPM_Institution_Import::POST_TYPE`): `META_ROWS`, every row with `line`, `name`, `email`, `email_key`, `profile`, `handle`, `field_of_study`, `tutor`, `detail` (another roster row's `name`, or `near`, a resembling roster name, `class-wpcpm-institution-import.php:1676` to `:1716`), `manager_reason`, and after creation `state`, `error`, `refusal`, `record_id` (`class-wpcpm-institution-create.php:812`, `:1874`); kept 30 days after it settles, 7 while staged, and while B30's request is open. Nothing exports or erases a row.

**Builds.** Everything runs in both modes, as B7 and B8a do; the erasure is refused whole while frozen by B8a's first step, so nothing below runs then. Neither part is found through an enrollment, so each runs on every call of `erase()` and ends by itself.

- `export()` gains three groups, after B8c's, in this order, each value through `esc_html()`, an empty value left out, `item_id` `ID . '-' . <group> . '-' . <post ID>` (a list row: `<batch ID>-<line>`); the items join B7's one list (this plan's choice of every word below):
  - `wpcpm-people-applications`, "Mentor applications": every application whose `META_EMAIL` is `WPCPM_Mentor_Application::email_hash()` of the address, at any status, and the application a mentor record of the person names (`application`) when it is one, each once, in post ID order: "Reference" (`reference_of()`), "Sent on" (`post_date_gmt`, UTC), "State" (`new` and `held` "Waiting", `info` "Asked for more information", `second` "Second opinion", `selected` "Selected (course pending)", `active` "Activated", `lapsed` "Lapsed", the queue's labels, `class-wpcpm-mentor-application-queue.php:185` to `:209`; `spam` "Spam", `declined` "Declined"), then each answer under its question's `label` in `WPCPM_Mentor_Application_Form::fields()`, else its key (a list joined by ", ", a tick "Yes").
  - `wpcpm-people-application-history`, "Mentor application history": one item for each `events()` row of each of those applications: "Reference", "When" (UTC), "What" (the event as stored), "Note".
  - `wpcpm-people-lists`, "Schools' lists": every row of every batch, at any state, whose `email_key`, else its `email` trimmed and lower-cased, is the address exactly: "School" (`WPCPM_Institutions_Index::row()`'s `name`, else the batch's institution ID), "Sent on" (the batch post's `post_date_gmt`, UTC), "Line", "Name", "Email address", "WordPress.org profile", "Field of study". Never `tutor` (a staff member's name), `detail` or `manager_reason`.
- `erase()` gains:
  - 5(b), the applications: each application `export()` finds, under `WPCPM_Lock::take( WPCPM_Mentor_Application::lock_name( $id ), WPCPM_Mentor_Application::LOCK_TTL )`, not waiting, read again under it (`forget_cached()`), then `WPCPM_Mentor_Application::forget( $post, 0, get_current_user_id() )` (deleted for good, the feed's counts and a log line kept), the lock released. A held lock or a `forget()` that answers false counts retained with B8a's sentence "A record was being changed at that moment and was left as it is. Run the erasure again." once in `messages`. An application of any state goes, a selected or an active one too (an active one's Mentors row, if still owed with the setting off, is the person's to erase in Airtable, as B8a's Airtable line says).
  - 8(b), the lists: one query of every batch post (`fields` `ids`, `post_status` `any`), each read by `WPCPM_Institution_Import::batch()`. A batch at `staged` or `creating` holding a row of the address is left as it is and counts retained, with "A school's list that holds this address has not finished importing, so it was left as it is. Run the erasure again once it has finished." once in `messages` (ruled; a staged list ends by itself in 7 days, `KEEP_STAGED_DAYS`). In a batch at `done` or `blocked`, each such row: `name` "Erased"; `email`, `email_key`, `profile`, `handle`, `field_of_study` ''; `detail` `array()`; every other key kept (`line`, `verdict`, `state`, `error`, `refusal`, `manager_reason`, `record_id`), so B30's drawing of the request stays whole. Then, in every batch at `done` or `blocked`, a row whose `detail['near']` equals one of the names just blanked has it set to ''. The rows are written back whole, `update_post_meta( $id, WPCPM_Institution_Import::META_ROWS, wp_slash( $rows ) )`, as `stage()` and `save_rows()` write them, only when something changed. A list is never deleted here: a request may keep it (item 186).
  - Each change counts in `items_removed`; nothing found changes nothing, so a second call answers `items_removed` false.
- No history row of its own; no hook added.

**Tests first** (`bin/test-people-privacy.php`, extended, B7's fixture person with mentor record `mntSITE0000000001` at the address; the stores real on the post and meta stand-ins; the deletes recorded):

- Off: with the setting off, `init()` hooks the same two filters and nothing more, and `export()` and `erase()` answer as in site mode below.
- The fixture: application 901 of the address's hash, `declined`, name "Źdźbło Łąkowe", with one event note "Asked for a second look"; application 902 named by `mntSITE0000000001`'s `application`, `active`; batch 42 `done` of school `recSCH00000000001` with line 2 "Źdźbło Łąkowe" `zdzblo@example.org` held `mentor record` and line 3 "Pădure Înaltă" `padure@example.org` whose `detail['near']` is "Źdźbło Łąkowe"; batch 43 `staged` with line 1 at `ZDZBLO@example.org`.
- `export( ' zdzblo@example.org ' )`: after B8c's groups, "Mentor applications" holds 901 and 902 with "Declined" and "Activated" and the answers under their labels, the history holds the note; "Schools' lists" holds batch 42's line 2 and batch 43's line 1, and never line 3, a tutor or a reason.
- `erase( 'zdzblo@example.org' )`, site mode, batch 43 finished first (`done`): applications 901 and 902 gone, the kept counts of the feed grown by what they counted, two log lines holding no name; batch 42's line 2 "Erased" with every listed field '' and its `state`, `line` and `manager_reason` kept, line 3's `near` '', line 3's own name and address byte for byte; `items_removed` true. Afterwards no post, meta row, option or answer holds "Źdźbło" or "zdzblo@example.org" (every stand-in store searched; account 51's own `user_email` aside).
- With batch 43 still `staged`: it is unchanged, the list sentence once in `messages`, `items_retained` true, `done` true; the rest erased as above.
- Application 901's lock held: 901 kept, B8a's sentence once; a call after the lock is let go deletes it.
- A second `erase()`: `items_removed` false, nothing written.
- Frozen: nothing read or written of either store, `messages` the card line.
- The other three names (in batch 42 and on an application) come back byte for byte from `export()` of their own addresses.

**Mutations.** Erase the next row's own name in place of its `near` (line 3's check). Added: export the tutor (the "Schools' lists" check); blank a row in a staged list (the staged check); delete an application under a held lock (the lock check); delete a list (the batch 42 check).

**Keep working.** B7's, B8a's and B8c's checks, `bin/test-mentor-application.php`, `bin/test-mentor-application-feed.php`, `bin/test-institution-import.php`, `bin/test-institution-create.php`, `bin/test-institution-request.php`, the battery (`bin/test-roles.php` may fail only on the privacy class until M7).

**Hands to.** B30's drawing reads an erased row as "Erased" with no address. Nothing for the loader or `uninstall.php`. Changelog line for A51: "WordPress's privacy tools also reach a mentor's applications and a person's rows in a school's lists." Guide note for A51 (`docs/sections/34-admin-operations.md`): what the export holds of applications and lists; that a list still importing is left for a later run of the erasure.

**Size:** half a slot. **Commit:** `People R2: WordPress's privacy tools reach a mentor's applications and a person's rows in a school's lists`.

#### Task B5 (stream B, 1 slot): the feed and its counts

**Goal.** `GET /wp-json/wpcpm/v1/program-figures` answers the program's figures by month and today, and its feedback counts, from the record in site mode and from the copies before, never a person (design 12.1; frame 4.19; section 5, item 19).

**Files.** Create `includes/modules/class-wpcpm-program-figures-feed.php`, `bin/test-program-figures-feed.php`. Must not touch the loader or `uninstall.php` (handed over), `includes/modules/class-wpcpm-people.php` or `-people-views.php` (A's: read only), `includes/modules/class-wpcpm-mentor-application-feed.php`.

**Builds.** 4.19's `WPCPM_Program_Figures_Feed`, final, in the shape of `WPCPM_Mentor_Application_Feed` (`class-wpcpm-mentor-application-feed.php:43` to `:210`): its seven constants public (`ROUTE = '/program-figures'`, `TRANSIENT = 'wpcpm_program_figures_feed'`, `CEILING = 'program-figures-feed'`, `PER_HOUR = 60`, `CACHE_SECONDS = 900`, `SMALL = 5`, `VERSION = 1`: the frame names them as the interface, as the applications feed's are); `init()` (`rest_api_init` to `register_route()`, nothing else); `register_route()` (`wpcpm/v1`, `GET`, `permission_callback` `__return_true`, callback `rest_figures`); `rest_figures( WP_REST_Request $request )` answering `new WP_REST_Response( self::build(), 200 )` (B6 adds the ceiling and the cache); `build( $now = 0 ): array`. A reader: it asks the mode alone, writes nothing, and runs in either mode and while frozen.

- The answer: `v` (`VERSION`), `built` (`gmdate( 'c', $now )`), `months`, `now`, `feedback`, in that order.
- `months`: `Y-m` (UTC) => `registered`, `enrolled`, `graduated`, `dropped_out`, `not_continuing`, `mentors_activated`, from the first month any figure counts to `$now`'s month, every month in between present, walked by month number as `month_index()` walks (`:183` to `:208`); `new stdClass()` while there is none.
  - `mentors_activated`, in both modes: `WPCPM_Mentor_Application::kept_counts()` plus `month_counts_of()` of every application, the `activated` figure alone, added as the applications feed adds them, so the two feeds agree (their months are the site's clock, `class-wpcpm-mentor-application.php:1288` to `:1292`; the five student figures are UTC months; Where the frame and the code differ, 10).
  - The five student figures, in site mode, from the history: one query of the audit's posts (`WPCPM_Institution_Audit::POST_TYPE`, `META_KIND` in `enrollment_moved` and `enrollment_changed`, `post_date_gmt` at or after the first second of `WPCPM_People_Switch::switched_at()`'s month), each enrollment counted at most once per figure in a month: `registered`, an `enrollment_changed` row whose data `made` is `registration`; `enrolled`, an `enrollment_moved` row whose `to` is `enrolled`, or an `enrollment_changed` row whose `made` is `import` (a school's import makes it at Enrolled, 4.15); `graduated`, `dropped_out`, `not_continuing`: a move whose `to` is `graduated`, `dropped_out`, `not_moving_forward`. A month before the switch's month is `null` for all five (ruled: the fill writes no move, so the record cannot say). With `switched_at()` 0 in site mode, every month's five are `null`.
  - With the setting off, the five are `null` in every month (the copies hold no time of a move; frame 5, item 19).
- `now`, in site mode from `WPCPM_People_Views::list_view()` (the stored list, built when none is stored; read only): the current enrollments are its `enrollments` rows whose state `WPCPM_Enrollment_States::is_current()` says:
  - `by_track`: track key => count, for each live track (`WPCPM_Tracks::live()`'s `key`), a live track with none at 0, then any other key a current row holds, sorted by key.
  - `by_institution`: the name of each confirmed school (index rows at `WPCPM_Institution_Agreement::STAGE_CONFIRMED`, through `WPCPM_Test_Institutions::real_keys()`, as `WPCPM_Institution_Announce::confirmed()` picks them, `class-wpcpm-institution-announce.php:232`) => its current enrollments, a school with none at 0; two schools of one name summed; sorted by name.
  - `by_country`: the `country_name` of each current enrollment's school (`WPCPM_Institutions_Index::row()`), any school, test schools left out; an enrollment with no school or a school with no country under `none`; sorted by name, `none` last.
  - `mentors`: `active` and `inactive`, the list view's `mentors` rows by state; `students_with_mentor`, the current enrollments whose `mentor` is the key of a row at `active`; `students_without_mentor`, the rest of the current ones.
  - With the setting off: `by_institution` from `WPCPM_Roster_Index::current_count( $school )` for the same confirmed schools (the roster the copies keep, the Institutions screen's number); `mentors.active` and `.inactive` from `WPCPM_People::mentors( 'active' )` and `( 'inactive' )`; `by_track`, `by_country`, `students_with_mentor` and `students_without_mentor` `null` (ruled: the copies hold no track of a paused student and no country of a student outside a school, so a partial figure would jump at the switch; the outside readers read Airtable until `by_track` is no longer `null`).
- `feedback`, in site mode: for each form of `WPCPM_Student_Feedback::forms()` and each of its fields of `type` `rating` or `select` and no `group` `permissions` (the consents are not the program's to count; this plan's choice), column => answer as stored => how many enrollments hold it, over every live enrollment (`READ_STATUSES`), read in one query of IDs and one meta cache prime (`update_meta_cache( 'post', $ids )`), each enrollment's `feedback` meta read through `get_post_meta()`; answers sorted as the field's `choices`, ratings by number, an answer the field does not offer after them; a column nobody answered is `new stdClass()`. With the setting off, `null`.
- Never in the answer: a name, an address, a username, a key of an enrollment or a mentor, a school's record ID, a free text, a note, a reason, an accessibility answer.

**Tests first** (`bin/test-program-figures-feed.php`, new; the post, meta, user and option stand-ins of `bin/test-enrollments.php`; the store, the audit, `WPCPM_People`, `WPCPM_People_Views` and `WPCPM_Enrollment_States` real; `WPCPM_Tracks::live()` stood in with `track-a` and `track-b`; the institutions index stood in with `recSCH00000000001` "Szkoła Źdźbło" at Confirmed in Poland, `recSCH00000000002` at Confirmed named "TEST School", `recSCH00000000003` at another stage in Romania; `switched_at()` stood in at 1798423200 when the switch class is not loaded; `$now` 1801101600):

- Off: `init()` adds one action, `rest_api_init`, and no other hook; with the setting off `build()` reads no enrollment, no audit post and no feedback meta (the query recorder), and answers the five student figures and `by_track`, `by_country`, the two student counts and `feedback` as `null`, `by_institution` from a stood-in `current_count()`, the two mentor counts from two copies mentors.
- Site mode, 12 enrollments: 7 current (4 on `track-a` at school 1, 2 on `track-b` at school 3, 1 at no school), 2 graduated, 1 `registered`, 1 `spam`, 1 removed and current: `by_track` `track-a` 4 and `track-b` 3 (a removed one never counted); `by_institution` "Szkoła Źdźbło" 4 and no "TEST School"; `by_country` "Poland" 4, "Romania" 2, `none` 1; two mentor records `active` with 5 of the current ones on them and one `inactive`: `students_with_mentor` 5, `students_without_mentor` 2.
- Months: history rows in December 2026 (moves to `enrolled` twice for one key, to `graduated` once, a `made` of `registration`, a `made` of `import`): December's `enrolled` is 2 (one key once, the import's once), `registered` 1, `graduated` 1; November 2026, before the switch's month, has `null` for the five and its `mentors_activated` from an application activated on 20 November; every month from the first activation to January 2027 is present.
- Feedback: three enrollments answering a rating 4, 4, 5 and a select "Very clear" once; a free text column answered: the free text's column is absent, the rating reads `"4": 2, "5": 1`; a `permissions` select is absent.
- The serialized answer holds none of the fixture's names (the four non-Latin ones among them), addresses, `enr`, `mnt` or `rec` keys, or "TEST School".
- The route: `register_route()` registers `wpcpm/v1/program-figures`, `GET`, public.

**Mutations.** Guess a figure the copies lack (the off check's `null`s). Answer a key or a name (the serialized search). Added: count a removed enrollment (the removed one); count a test school (the "TEST School" check); count one enrollment twice in a month (the December `enrolled`); read the record with the setting off (the off recorder).

**Keep working.** `bin/test-mentor-application-feed.php`, `bin/test-people-reader.php`, `bin/test-people-views.php`, the battery (`bin/test-roles.php` may fail only on this new file until M7).

**Hands to.** B6 (the same class). REPORT for A at M7 (with B6's line): in `wpcredits-program-manager.php`, `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-program-figures-feed.php';` after the mentor application feed's require (line 139), and `WPCPM_Program_Figures_Feed::init();` in `wpcpm_bootstrap()` after `WPCPM_Certificate_Codes::init();`; in `uninstall.php`, `require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-program-figures-feed.php';` after the mentor application feed's (line 152). B17 and B19 (other repositories) read the shape. Changelog line for A51: "A public feed, wpcpm/v1/program-figures, gives the program's figures by month and today, never a person." Guide note for A51 (`docs/sections/34-admin-operations.md`): what the feed answers, and which figures are empty until the site keeps the record.

**Size:** 1 slot. **Commit:** `People R2: a public feed of the program's figures, from the record or the copies, never a person`.

#### Task B6 (stream B, 0.5 slot): the feed's small-count rule, cache and ceiling

**Goal.** The feed gives a broken-down count of 1 to 4 as `"<5"`, is metered per address and built at most once every 15 minutes (design 12.1, decision list 23; frame 4.19).

**Files.** Change `includes/modules/class-wpcpm-program-figures-feed.php` (`build()`, `rest_figures()`, new `delete_all()`); suite `bin/test-program-figures-feed.php`.

**Builds.**

- The small-count rule, inside `build()` as its last act: every count of `now.by_country`, `now.by_institution` and of `feedback` (each answer's count) that is 1 to `SMALL - 1` becomes the string `"<5"`; 0 stays 0 and `null` stays `null`. Not `months`, `by_track` or the `mentors` counts (design 12.1 names country, institution and answer; this plan's choice).
- `rest_figures()`, in the applications feed's order (`:85` to `:110`): `WPCPM_Ceiling::claim( WPCPM_Form_Guard::actor_key( self::CEILING ), self::PER_HOUR, HOUR_IN_SECONDS )` refused: a 429 `WP_REST_Response` of `array( 'code' => 'wpcpm_feed_busy', 'message' => 'Too many requests. Try again in an hour.' )` (the applications feed's words); else the transient, or `build()` set as the transient for `CACHE_SECONDS`; the response with `Cache-Control: public, max-age=900`. The transient holds the answer with the rule applied.
- `delete_all(): void`: `delete_transient( self::TRANSIENT )`, for the uninstaller.

**Tests first** (`bin/test-program-figures-feed.php`, extended):

- Off: with the setting off the rule leaves the `null`s as they are and turns a confirmed school's `current_count()` of 3 into `"<5"`.
- Site mode: a school of 4 current reads `"<5"`, one of 5 reads 5, one of 0 reads 0; a country of 1 reads `"<5"`; a feedback answer of 2 reads `"<5"` and one of 7 reads 7; `by_track` 3 stays 3; `students_without_mentor` 2 stays 2.
- The route: 60 calls from one address answer 200 and build once (the build counter), the 61st answers 429 with the code and sentence; a call from another address answers 200 from the transient; after 901 seconds (the transient stand-in's clock) it builds again; the header holds `max-age=900`.
- `delete_all()` removes the transient.

**Mutations.** Give a count of 3 (the school of 4 and the country of 1). Added: build on every call (the build counter); meter nothing (the 61st call); apply the rule to `by_track` (its check).

**Keep working.** B5's checks, `bin/test-mentor-application-feed.php`, `bin/test-ceiling.php` if present, the battery.

**Hands to.** REPORT for A at M7: in `uninstall.php`, `WPCPM_Program_Figures_Feed::delete_all();` beside `delete_transient( WPCPM_Mentor_Airtable_Row::LINKS_TRANSIENT );` (line 460) (the transient of 4.1, M7). Changelog: none beyond B5's. Guide note for A51 (`docs/sections/34-admin-operations.md`): counts under five are given as "<5", and the figures are 15 minutes old at most.

**Size:** half a slot. **Commit:** `People R2: the figures feed hides counts under five, and is cached and metered`.

#### Task B9b (stream B, 1 slot): the readers in classes of their own, on the reader

**Goal.** In site mode the lists of students and mentors that five classes build from accounts' roles and stamps are built from the record, and a mentor asked for by key is found by the record; with the setting off each list is the copies', as before (design 3.9, 5; frame 6's B9b).

**Files.** Change `includes/modules/class-wpcpm-students-dashboard.php` (`all_students()`), `includes/modules/class-wpcpm-mentors-dashboard.php` (`all_mentors()`), `includes/modules/class-wpcpm-student-flags.php` (`rows()`), `includes/modules/class-wpcpm-students-table.php` (`accounts_of_record()`), `includes/modules/class-wpcpm-mentor-engagement.php` (`read_accounts()`), `includes/class-wpcpm-ability-answers.php` (`mentor_account()`); suites `bin/test-students-screen.php`, `bin/test-mentors-screen.php`, `bin/test-student-flags.php`, `bin/test-mentor-engagement.php`, `bin/test-ability-answers.php`. Built only after M6 has brought `includes/modules/class-wpcpm-students-dashboard.php` to stream B (A35b's fold and link in it). Must not touch `includes/modules/class-wpcpm-people.php` or `-people-views.php` (A's: read only), any `is_student()` or `is_mentor()` call (B9c's).

**Builds.** Each function gains a branch first, `class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()` (a reader), and keeps today's body for the copies. Every list from the record is read from `WPCPM_People_Views::list_view()` (one stored option, no query per row) or the reader, accounts primed with one `cache_users()`.

- `WPCPM_Students_Dashboard::all_students()` (`:403`): the existing accounts that are the author (`user_id` above 0) of a list view enrollment whose state is neither `registered` nor `spam` (`WPCPM_People::has_card()`'s rule, `class-wpcpm-people.php:511`), each once, by display name then ID, as `get_users()` orders them. So the switcher lists exactly the accounts whose card the page opens under B9c's recommended rule (Questions, 1).
- `WPCPM_Mentors_Dashboard::all_mentors()` (`:921`): the existing accounts of `WPCPM_People::mentors()` (every live mentor record, active and inactive) with a `user_id` above 0, each once, by display name then ID. Neither the Mentor role nor the stamp counts: an account given the role by hand with no record is no mentor in site mode (section 9, item 1). `WPCPM_People::mentors( '', 'copies' )` calls `all_mentors()` (`class-wpcpm-people.php:399`); in site mode only the report of differences asks the copies, and the fill that builds it refuses in site mode (4.8), so the branch never answers a copies reader (said in the docblock).
- `WPCPM_Student_Flags::rows()` (`:220`): the candidates are the accounts that are the author of a current list view enrollment (`is_current()`), each once, in place of the Student role's accounts; each then goes through `is_followed()` and the rest as today.
- `WPCPM_Students_Table::accounts_of_record( $record )` (`:299`): the account `WPCPM_People::user_for_key( $record )` answers (the author of the live enrollment the key or an old Airtable ID finds), as one ID, or none; the rosters are not walked.
- `WPCPM_Mentor_Engagement::read_accounts()` (`:150`): the IDs are the accounts of `WPCPM_People::mentors()`, as `all_mentors()` takes them; each row's other fields are read as today (the views keep the account keys true, design I8), but `active`, which is the record's state (`active`) for the account's record.
- `WPCPM_Ability_Answers::mentor_account( $who )` (`:1162`): for a value `is_mentor_key()` takes, the account of `WPCPM_People::mentor( trim( (string) $who ) )`'s `user_id` when above 0 and existing, else null; a value it does not take goes to `find_mentor()` as today.

**Tests first** (each suite with its stand-ins as they are; the list view stood in as a stored option where the suite has no views class; the query recorder where the suite has one):

- Off: with the setting off each of the six answers exactly what the unchanged code answers for the suites' fixtures, and reads no list view and no enrollment (the recorders); `rows()` with the setting off is the same rows in the same order.
- Site mode, `all_students()`: accounts 51 (`enrolled`), 52 (`dropped_out`), 53 (`registered`), 54 (two enrollments, `spam` and `graduated`), 55 (the Student role and a stamp, no enrollment), an enrollment held by an address alone: the answer is 51, 52 and 54, in the order of their display names, never 53 or 55.
- `all_mentors()`: records `mntSITE0000000001` (account 61, active), `mntSITE0000000002` (account 62, inactive), an account 63 with the Mentor role and no record, an Administrator 64 holding an active record: 61, 62, 64, never 63.
- `rows()`: accounts 51 (current, quiet 30 days) and 52 (closed, quiet): only 51 is a candidate; 55 with the Student role and no enrollment is not.
- `accounts_of_record( 'enrSITE0000000001' )` and the old `recSTU00000000010` it came from: account 51; `' enrSITE0000000001 '` from the search the same; `mntSITE0000000001`: none.
- `read_accounts()`: 61, 62, 64 with `active` true, false, true from the records, whatever `wpcpm_mentor_active` holds.
- `mentor_account( 'mntSITE0000000001' )`: account 61, with no stamp on it; `mntSITE0000000009` (no record): null; a login: `find_mentor()` as today.

**Mutations.** A list read from the role in site mode (the 55 and 63 checks). Added: list a registrant (53); list a removed or address-held enrollment (the address check); read the record with the setting off (the off recorders); find a mentor by a stale stamp in site mode (the no-stamp check).

**Keep working.** `bin/test-students-dashboard*.php` that exist, `bin/test-mentors-dashboard.php`, `bin/test-people-reader.php`, `bin/test-people-keys.php` (no row of it moves), `bin/test-handbook.php`, the battery.

**Hands to.** B9c (the same files; `all_students()`'s filter mirrors gate S4's rule). Nothing for the loader. Changelog: none with the setting off. Guide note for A51 (`docs/sections/62-admin-steps-students.md`): in site mode the "Viewing as" lists and the quiet students' list come from the record.

**Size:** 1 slot. **Commit:** `People R2: in site mode the lists of students and mentors are read from the record`.

#### Task B9c (stream B, 1 slot): who has a Student Report Card and who is a mentor

**Goal.** In site mode each of the 25 places that ask "is this a student" or "is this a mentor" asks the record, by one table of gates, set to the frame's recommendation: a student gate asks `WPCPM_People::has_card()`, a mentor gate `WPCPM_People::is_mentor()`; with the setting off every gate answers as today (frame 9, item 1; section 5, item 2; design 3.1). Section 9's item 1 is the product owner's and open: B9c is not built before he answers or the controller says to build on the recommendation (Questions, 1). The two ability answers, `student_card()` and `mentor_card()`, take the rows of the pages they link to (S4 and M8), which makes 25 call sites where section 9's table lists 23.

**Files.** Create `includes/modules/class-wpcpm-people-gates.php`, `bin/test-people-gates.php`. Change `includes/class-wpcpm-notices.php` (`applies_to()`), `includes/class-wpcpm-dashboards.php` (`links()`), `includes/tools/class-wpcpm-handbook-assistant.php` (`user_can_ask()`), `includes/modules/class-wpcpm-students-dashboard.php` (new `card_gate()`; `resolve_student()`, `handle_move()`, `should_route()`, `admin_bar_link()`), `includes/modules/class-wpcpm-student-flags.php` (`is_followed()`, `may_say_talked()`), `includes/modules/class-wpcpm-mentor-calls.php` (`bounce()`), `includes/modules/class-wpcpm-sponsors-dashboard.php` (`should_route()`), `includes/modules/class-wpcpm-institutions-dashboard.php` (`should_route()`), `includes/modules/class-wpcpm-mentor-availability.php` (`user_can_edit()`), `includes/modules/class-wpcpm-mentors-dashboard.php` (new `mentor_gate()`; `admin_bar_link()`, `resolve_mentor()`, `is_active_mentor()`), `includes/class-wpcpm-ability-answers.php` (`student_card()`, `mentor_card()`); suites `bin/test-notices.php`, `bin/test-handbook.php`, `bin/test-students-screen.php`, `bin/test-mentors-dashboard.php`, `bin/test-student-flags.php`, `bin/test-sponsors-dashboard.php`, `bin/test-institutions-dashboard.php`, `bin/test-ability-answers.php`, `bin/test-sponsor-events.php`. Built after B9b and after M6. Must not touch `includes/modules/class-wpcpm-people.php` (A's; `has_card()` and `is_mentor()` are called as built), `includes/modules/class-wpcpm-sponsor-event.php` (its call of `is_active_mentor()` stays), the loader (handed over). `is_student()` and `is_mentor()` keep their bodies: the copies branch of the reader calls them (`class-wpcpm-people.php:305`, `:332`, `:513`).

**Builds.**

- `WPCPM_People_Gates`, final, with `private const GATES` (gate => rule; R1 item 12), the one table. Rules: for a student gate `card` (`WPCPM_People::has_card()`), `record` (`WPCPM_People::is_student()`: current or Graduated) or `role` (today's `WPCPM_Students_Dashboard::is_student()`); for a mentor gate `mentor` (`WPCPM_People::is_mentor()`: an active mentor record) or `role` (today's `WPCPM_Mentors_Dashboard::is_mentor()`). As recommended, every `S` gate is `card` and every `M` gate `mentor`:

| Gate | Place (line at `5fac561f` / `ed7297b8`) | Rule |
|---|---|---|
| S1 | `WPCPM_Notices::applies_to()`, `class-wpcpm-notices.php:332` | card |
| S2 | `WPCPM_Dashboards::links()`, `class-wpcpm-dashboards.php:48` | card |
| S3 | `WPCPM_Handbook_Assistant::user_can_ask()`, `class-wpcpm-handbook-assistant.php:695` | card |
| S4 | `WPCPM_Students_Dashboard::resolve_student()`, `:378`, `:385`; and `WPCPM_Ability_Answers::student_card()`, `class-wpcpm-ability-answers.php:1229`, which links the page S4 opens | card |
| S5 | `WPCPM_Students_Dashboard::handle_move()`, `:503`, `:506` | card |
| S6 | `WPCPM_Students_Dashboard::should_route()`, `:1243`, its narrowing by the active flag after it kept | card |
| S7 | `WPCPM_Students_Dashboard::admin_bar_link()`, `:1336` | card |
| S8 | `WPCPM_Student_Flags::is_followed()`, `class-wpcpm-student-flags.php:170` | card |
| S9 | `WPCPM_Student_Flags::may_say_talked()`, `:1041` | card |
| S10 | `WPCPM_Mentor_Calls::bounce()`, `class-wpcpm-mentor-calls.php:1288` | card |
| M1 | `WPCPM_Notices::applies_to()`, `:335` | mentor |
| M2 | `WPCPM_Dashboards::links()`, `:64` | mentor |
| M3 | `WPCPM_Handbook_Assistant::user_can_ask()`, `:696`, `:706` | mentor |
| M4 | `WPCPM_Sponsors_Dashboard::should_route()`, `class-wpcpm-sponsors-dashboard.php:412` | mentor |
| M5 | `WPCPM_Institutions_Dashboard::should_route()`, `class-wpcpm-institutions-dashboard.php:283` | mentor |
| M6 | `WPCPM_Mentor_Availability::user_can_edit()`, `class-wpcpm-mentor-availability.php:585` | mentor |
| M7 | `WPCPM_Mentors_Dashboard::admin_bar_link()`, `:233` | mentor |
| M8 | `WPCPM_Mentors_Dashboard::resolve_mentor()`, `:793`, `:802`; and `WPCPM_Ability_Answers::mentor_card()`, `:1251`, which links the page M8 opens | mentor |
| M9 | `WPCPM_Mentors_Dashboard::is_active_mentor()`, `:876`, read by the sign-in routing (`:135`) and the sponsor events' audiences (`class-wpcpm-sponsor-event.php:1165`) | mentor |

- `WPCPM_People_Gates::rule( $gate ): string`: the row's rule, `''` for a gate the table does not hold. `decides( $gate ): bool`: `class_exists( 'WPCPM_People' ) && WPCPM_People::on_site()` and the rule is neither `''` nor `role` (a reader). `student( $gate, $user = null ): bool`: `card` answers `WPCPM_People::has_card( $user )`, `record` `WPCPM_People::is_student( $user )`, anything else false. `mentor( $gate, $user = null ): bool`: `mentor` answers `WPCPM_People::is_mentor( $user )`, anything else false. Neither asks the mode: `decides()` does, once.
- `WPCPM_Students_Dashboard::card_gate( $gate, $user = null ): bool`: `class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( $gate ) ? WPCPM_People_Gates::student( $gate, $user ) : self::is_student( $user )`. `WPCPM_Mentors_Dashboard::mentor_gate( $gate, $user = null ): bool`, the same with `mentor()` and `self::is_mentor( $user )`. The guard is here once, so the 33 suites that load either dashboard alone go on running (frame 2).
- Each place in the table calls `WPCPM_Students_Dashboard::card_gate( '<gate>', <what it passes today> )` or `WPCPM_Mentors_Dashboard::mentor_gate( ... )` in place of its call, the argument unchanged (a call with none passes none, so the current account is read as today). No other line of the callers changes.
- `is_active_mentor()`: after its own resolving and the account's existence, `if ( class_exists( 'WPCPM_People_Gates' ) && WPCPM_People_Gates::decides( 'M9' ) ) { return WPCPM_People_Gates::mentor( 'M9', $user ); }`, so in site mode the record's answer is the whole answer ("one answer everywhere"), and the role-or-flag narrowing stays for the copies and for a `role` rule. Its docblock says so.
- No sentence a person reads is added or changed.

**Tests first** (`bin/test-people-gates.php`, new: the reader real on the enrollment and mentor record stand-ins of `bin/test-enrollments.php`, the two dashboards' `is_student()` and `is_mentor()` real; the caller suites each with their stand-ins as they are):

- Off: for each of the 19 gates and each of the accounts below, with the setting off, `card_gate()` and `mentor_gate()` answer what `is_student()` and `is_mentor()` answer, and read no enrollment and no mentor record (the recorder); a source check: under `includes/`, `Students_Dashboard::is_student(` and `self::is_student(` are called only in `card_gate()` and the reader's copies branch, and `Mentors_Dashboard::is_mentor(` and `self::is_mentor(` only in `mentor_gate()`, `is_active_mentor()`'s copies line and the reader (the 25 places gone); and each caller suite's existing drawing or answer for its gate passes unchanged.
- The accounts (site mode): 51 with the Student role and an `enrolled` enrollment; 52 with no role and a `dropped_out` one; 53 with a `registered` one; 54 with the role and a stamp and no enrollment; 55, a graduate with no role and no stamp; 61 with the Mentor role and an active record; 62 with the role and an inactive record; 63 with the role and no record; 64, an Administrator with an active record and no role. Student gates: 51, 52, 55 true; 53, 54 false. Mentor gates: 61, 64 true; 62, 63 false. M9 for 62 with `wpcpm_mentor_active` "1": false in site mode.
- One check per gate through its caller in site mode: S1 a notice to students reaches 52 and not 53; S2 the toolbar's "Student Report Card" is `own` for 55; S3 `user_can_ask()` at `program` for 52; S4 an Administrator opens 52's card and not 54's, and `student_card()` answers 52's address and null for 54; S5 52 saves the order; S6 55 is routed, 53 is not; S7 the admin bar link for 52; S8 and S9 for 52 (S8's flag still decides after); S10 52 lands on the Student Report Card; M1 a notice to mentors misses 62; M2, M7 no link for 63; M3 63 cannot ask at the default access; M4 a sponsor's representative who is 62 is sent to the Sponsor Dashboard; M5 the same for a school's; M6 62 cannot edit; M8 an Administrator cannot open 62's page, and `mentor_card()` is null for 62; M9 62 is in no sponsor event's mentor audience and 64 is.
- Frozen: every gate answers the same frozen as not (a reader).
- `rule()` answers each row of the table above, pinned whole, gate by gate; `rule( 'S11' )` is '' and `decides( 'S11' )` false in site mode, and `card_gate( 'S11', 51 )` then answers `is_student( 51 )`.

**Mutations.** Any one gate left on the old function (the source check and that gate's check). Added: answer the record with the setting off (the off recorder); keep the role-or-flag narrowing in site mode (M9 for 62); count a registrant as a student (53); let an unknown gate decide (`rule( 'S11' )` and `decides()`).

**Keep working.** B9b's checks, `bin/test-people-reader.php`, `bin/test-dashboards*.php` that exist, `bin/test-sponsors-listing.php`, `bin/test-tutor.php`, `bin/test-administrators-dashboard.php`, the layout harness on the Student Report Card and the Mentor Report Card, the battery (`bin/test-roles.php` may fail only on the new class until M7).

**Hands to.** The guard's refusal of a current student with no enrollment (condition `blocking`, A26a as built) follows the S rule: an answer that keeps such a student out removes it (frame 9, item 1). REPORT for A at M7: in `wpcredits-program-manager.php`, `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-gates.php';` after the people guard's require (line 183); in `uninstall.php`, `require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-gates.php';` after the people guard's (line 196); no init. Changelog: none with the setting off. Guide notes for A51: `docs/sections/10-student-card.md` (in site mode who has a Student Report Card: an enrollment at any state but Waiting for a decision and Spam), `docs/sections/62-admin-steps-students.md` and the mentors' guide section A51 names (in site mode a mentor is an active mentor record; a role given by hand opens nothing).

**Size:** 1 slot. **Commit:** `People R2: in site mode who has a Student Report Card and who is a mentor is the record's answer, gate by gate`.

#### Task B28 (stream B, 0.5 slot): the archive's held columns

**Goal.** `wp wpcredits people_import --archive=- --held` writes the private archive with the held columns in, to standard output only and only while the privacy tools are loaded; without `--held` the archive is as today (design 7.4, 6.1's I11; frame 2, 4.20).

**Files.** Change `includes/modules/class-wpcpm-people-move.php` (`OPTIONS`, `command()`'s refusals, `archive_command()`, `archive()`, `archive_build()`, `archived_columns()`, `allowed()`'s caller); suite `bin/test-people-move.php`. Must not touch `includes/class-wpcpm-cli.php` (handed over), `includes/modules/class-wpcpm-people-fill.php` (A's; `HELD` is read as it is).

**Builds.**

- `OPTIONS` gains `held`. `command()` refuses `--held` without `--archive`: "--held is for an archive. Run it with --archive=-." (this plan's words).
- `archive_command()`, before Airtable is read, with `--held`: refused while `! class_exists( 'WPCPM_People_Privacy' )`, "The held columns come with the site's privacy tools, which are not loaded here, so nothing was read." (code `wpcpm_people_archive_held`); refused with any path but `-`, everywhere, a copy included, "The held columns go to standard output only: use --archive=- --held." (this plan's choice: held text is never left on a disk the site can reach). Then `archive_build( $airtable, true )`.
- `archive( $airtable, $path, array $options = array() )` and `archive_build( $airtable, $held = false )`: `held` true leaves in, for each table, the `HELD` columns of `WPCPM_People_Fill::HELD`, Feedback's and Lessons' free text by type (`HELD_BY_TYPE`), the Mentors lookup of held text (`HELD_LOOKUP`) and every column `held_sources()` or `derived_held()` marks; it never leaves in a certificate code column (`CODE_PREFIX`), a column holding "password", the form links (`FORM_LINKS`) or the shared view's link (`VIEW_LINK`). `archive()` reads `$options['held']` only to pass it on, and refuses it with a path, as the command does, so no caller writes held text to a file.
- The manifest's `held` line: without `--held`, today's `ARCHIVE_HELD_LINE` unchanged; with it, "Held columns are in this archive." (this plan's words), and each table of the manifest gains `held_columns`, how many of its columns asked for `held` false would not ask (a count, no name; absent without `--held`, so the archive without it is byte for byte today's).
- Everything else of the archive as built: no record comment, no file fetched, counts only on standard error.

**Tests first** (`bin/test-people-move.php`, extended; its Airtable stand-in with a schema holding, per table, one `HELD` column of `WPCPM_People_Fill::HELD`, one free text column of Feedback, the held lookup, a lookup of a held column, one certificate code column, one column named with "Password", and one plain column; the privacy class stood in by a `class_exists()` switch the suite controls):

- Off: the archive without `--held`, the privacy class loaded and not, asks the same fields per table and writes the same bytes and the same manifest (its `held` line today's) as the unchanged code, read from the request recorder and standard output.
- `--archive=- --held` with the class loaded: the fields asked per table add the `HELD` column, the free text, the held lookup and the derived lookup, and never the code, the password column, a form link or the view's link; the manifest's line is "Held columns are in this archive." and `held_columns`, for each table, counts the held columns the fixture gives it (Feedback's: its `HELD` column, its free text and the derived lookup); standard output holds a held cell's text "Rampă de acces".
- With the class not loaded: the refusal's sentence, no request recorded, nothing on standard output.
- `--archive=/tmp/x --held` on a copy: the place refusal's sentence, no request, no file made (the file recorder); `--held` alone: its sentence; `archive( $client, '/tmp/x', array( 'held' => true ) )`: a `WP_Error`, no file.

**Mutations.** Write held text with the tools not loaded (the not-loaded check). Leave a file on the server (the path check and the file recorder). Added: ask a certificate code column under `--held` (the never-asked check); change the archive without `--held` (the off byte check).

**Keep working.** `bin/test-people-fill.php`, `bin/test-people-files.php`, `bin/test-cli.php`, the battery.

**Hands to.** B26 and B27 (the same file, later the same week). REPORT for A at M7, for `includes/class-wpcpm-cli.php`, the `people_import` docblock gains after the `[--archive=<file>]` option:

```php
	 * [--held]
	 * : With --archive=- only, and only once the site's privacy tools are loaded: the archive keeps the held
	 * columns too. It goes to standard output, never to a file.
```

and after the example `wp wpcredits people_import --archive=-`, the line `	 *     wp wpcredits people_import --archive=- --held`. Nothing for the loader. Changelog line for A51: "wp wpcredits people_import --archive=- --held writes the private archive with the held columns, to standard output only." Guide note for A51 (`docs/sections/34-admin-operations.md`): the held archive is run once on the live site, on the product owner's word, piped to the program's private folder.

**Size:** half a slot. **Commit:** `People R2: the private archive can keep the held columns, to standard output only, once the privacy tools are loaded`.

## Questions for the controller

1. **Open with the product owner: B9c and section 9's item 1** (who has a Student Report Card, and who is a mentor, once the record decides). The controller does not answer it for him. B9c is written to the frame's recommendation ("all as recommended": every student gate `card`, every mentor gate `mentor`), each gate one row of `WPCPM_People_Gates`' table. A different answer changes, for each gate he names: that row's rule (`card`, `record` or `role`; `mentor` or `role`) and that gate's check in `bin/test-people-gates.php`; for S4, B9b's `all_students()` filter and its check; and, if the S rule keeps a current student with no enrollment out, the guard's `blocking` refusal of such a student (A26a) goes. B9c is not built before he answers or the controller says to build on the recommendation.

## Where the frame and the code differ

1. **The gates are 25 places, not 23**: `WPCPM_Ability_Answers::student_card()` and `::mentor_card()` (`includes/class-wpcpm-ability-answers.php:1229`, `:1251`) ask `is_student()` and `is_mentor()` for the pages S4 and M8 open, and section 9's table does not list them; B9c gives them S4's and M8's rows. The handbook's are at `includes/tools/class-wpcpm-handbook-assistant.php:695`, `:696`, `:706`, not `:639`, `:640`, `:650`. (B9c)
2. **`has_card()` and the record's `is_mentor()` exist** (`includes/modules/class-wpcpm-people.php:511`, `:319`) and their copies branches call the two old functions (`:513`, `:332`), so B9c's gates call them and keep `is_student()` and `is_mentor()` whole. (B9c)
3. **`is_active_mentor()` narrows `is_mentor()` by the role or the active flag** (`includes/modules/class-wpcpm-mentors-dashboard.php:871` to `:882`); M9's recommendation is one answer, so in site mode the narrowing is not asked. (B9c)
4. **`WPCPM_People::mentors()`' copies branch calls `all_mentors()`** (`includes/modules/class-wpcpm-people.php:399`), which B9b changes in site mode; only the report of differences asks the copies, and it is not built in site mode. (B9b)
5. **The student questions and the AI Mentor already export and erase by the account's address** (`includes/modules/class-wpcpm-student-questions.php:80` to `:310`, Need help? notes among them; `includes/modules/class-wpcpm-tutor-store.php:57`, `:422` to `:534`); nothing reaches a note or a call by an enrollment's key, an application or a list. (B8c, B8d)
6. **A cancelled call is trashed and the call readers read `private` only** (`includes/modules/class-wpcpm-mentor-calls.php:631` to `:657`, `:1081` to `:1084`): B8c queries both statuses. (B8c)
7. **A school's list holds another student's name in a row's `detail`** (`includes/modules/class-wpcpm-institution-import.php:1676` to `:1681`, `:1716`): B8d blanks a resembling name it erased. (B8d)
8. **Design 12.1 has the feed answer from the copies before the switch "so its figures do not jump"**; the copies hold no time of a move, no track of a paused student and no feedback (frame 5, item 19), so those are `null`. (B5)
9. **The archive's manifest line says the held columns "come with release 2"** (`includes/modules/class-wpcpm-people-move.php:161`), pinned by `bin/test-people-move.php:2617`; B28 keeps it for an archive without `--held`. (B28)
10. **The applications feed counts months on the site's clock** (`includes/modules/class-wpcpm-mentor-application.php:1288`, `:1292`, `wp_date()`), and the record's history is in UTC: B5's `mentors_activated` follows the applications feed, its five student figures UTC. On a site whose clock is UTC the two agree. (B5)

## Rulings applied

1. Section 9's item 1 stays the product owner's; B9c is written on the recommendation and waits for his answer or the controller's word; the two ability answers take the rows of the pages they link to, 25 call sites; ruled by the controller on 4 December. (B9c)
2. The first B8c is cut in two: B8c (half a slot, notes and calls, inside B8a's step for each enrollment) and B8d (half a slot, applications and lists, after B8c); ruled by the controller on 4 December. (B8c, B8d)
3. A staged or still-importing list that holds the address is left alone, counted as retained, and the person who runs the erasure is told to run it again; ruled by the controller on 4 December. (B8d)
4. A group session's note or session keeps the other students and loses only the erased person's rows; ruled by the controller on 4 December. (B8c)
5. Before the switch the figures the copies cannot give are `null`, and the outside readers read Airtable until `by_track` is no longer `null`; ruled by the controller on 4 December. (B5)
6. In site mode the months count from the switch's month on, earlier months `null`; ruled by the controller on 4 December. (B5)
