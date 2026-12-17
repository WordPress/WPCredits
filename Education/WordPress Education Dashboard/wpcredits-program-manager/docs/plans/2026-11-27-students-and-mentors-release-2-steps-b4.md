# Students and mentors off Airtable, release 2: the steps of stream B, Tuesday 8 December (B30, B7, B8a, B8b, B25b, A30b)

The frame's sections 2 and 4 bind every task here; where this file and the frame differ, the frame wins and the difference is a fault to report.

Every path is written in full. "The frame" is `docs/plans/2026-11-27-students-and-mentors-release-2.md`, with its section 10 (the amendments, binding; "item N" below is its item); "the design" is `docs/specs/2026-11-20-students-and-mentors-off-airtable-design.md`; "R1" is `docs/plans/2026-11-27-students-and-mentors-release-1.md`; "B3's file" and "A3's file" are `docs/plans/2026-11-27-students-and-mentors-release-2-steps-b3.md` and `-steps-a3.md`. The twelve questions this file first asked were ruled by the controller on 4 December; each ruling is written into its task, and "Rulings applied" at the end lists them. Two methods these tasks call are stream A's to build first: "What stream A builds first" says exactly what each must be. Every test of the mode is `WPCPM_People::on_site()` and every test of the freeze `WPCPM_People_Freeze::holds()`, each guarded by `class_exists()` (frame 2, 4.5); a writer asks the freeze first, then the mode; a reader asks the mode alone. Every key test on a value read from a post, a row or a request is made on `trim( (string) $value )` and pins a padded value (R1 item 3). A refusal under the freeze is `WPCPM_People_Freeze::card_line()` wherever nothing typed is kept (item 129). Many changes in one request go inside `WPCPM_People_Views::batch()` (item 161).

These steps were read on `feature/people-r2` at `44aeba18`, and the import's files again on `feature/people-r2-b` at `b69d5f47`, which holds the fix round of the school's import (item 183: the answer `create-waiting`, `WPCPM_Institution_Create::running()` at `includes/modules/class-wpcpm-institution-create.php:1778`, a row whose key only a removed enrollment holds stamped as created and announced to nobody) and A43a's accounts class (`588f8208`). Line numbers of the import's three files below are `b69d5f47`'s. Stream B is a day ahead of the calendar, so the six tasks are one list, built in this file's order: B30 first, then B7, B8a, B8b, B25b and A30b. B8a stays whole; its implementer says so if it runs long. B8b is built only once a merge has brought it `WPCPM_Enrollments::clear_access()`, and B8a once it has `WPCPM_Institution_Audit::erase_values()` (both stream A's, below). Of the entries not built yet, A44b (B3's file) calls B8b's `retain()`; no task here calls into A43b, A44b, B23, A26b, A30a, A31b, A35a, A35b or A36a.

The non-Latin names every task that stores or prints a name uses: "Źdźbło Łąkowe", "Pădure Înaltă", "الواحة الخضراء", "架空 花子".

## The school's requests after the move

#### Task B30 (stream B, 1 slot): a school's requests after the move

**Goal.** In site mode a student a school's import enrolls raises the request for a mentor as today, by the enrollment's key; a list that held or failed rows raises one request of a new kind, on which an Administrator alone reads each such row's line, name, address and why; and the list is kept while that request is open (frame 10, items 74 and 186; section 9, item 5; design 9.3; frame 4.15). In site mode the import form also stops sending a school to the Airtable automation when its track is no longer offered.

**Files.** Change `includes/modules/class-wpcpm-institution-request.php` (`KIND_HELD`, `META_BATCH`, `kinds()`, `kind_label()`, `raise()`, `open_for()`, new `raise_held()` and `held_for_batch()`, `facts()`, `render_decisions()`), `includes/modules/class-wpcpm-institution-create.php` (`announce()`, `create_slice()`), `includes/modules/class-wpcpm-institution-import.php` (`purge_batches()`), `includes/modules/class-wpcpm-institution-import-form.php` (`messages()`, `:1992`, its `program-ungated` sentence at `:2028`); suites `bin/test-institution-request.php`, `bin/test-institution-create.php`, `bin/test-institution-import.php`, `bin/test-institution-import-form.php`, `bin/test-administrators-dashboard.php` (drawings only). Must not touch `includes/modules/class-wpcpm-administrators-cards.php` or `includes/modules/class-wpcpm-institutions.php` (A's: the Requests from institutions card, `:3262` to `:3346`, and the queue tab, `:3651`, draw a request's `kind_label` and call `render_decisions()` as they are), `includes/modules/class-wpcpm-institution-history.php` (A's), `bin/test-people-keys.php` (it does not read this file: Where the frame and the code differ, item 1).

**Builds.** Item 74, with item 186's additions.

- `const KIND_HELD = 'held';`, last in `kinds()`; `kind_label()` "Students not enrolled from a list" (ruled, 1 to 4 under Rulings applied). `const META_BATCH = '_wpcpm_req_batch';`, the batch's post ID, written by `raise_held()` alone. `transitions()` is unchanged: a `held` request closes with Mark as handled or Decline, the card's own controls.
- The two student key tests (`raise()` `:409`, `open_for()` `:855`) ask `WPCPM_People_Keys::is_enrollment_key()` of the trimmed value, with today's `WPCPM_Mentors_Sync::is_record_id()` as the fallback when the keys class is not loaded; the enrollment pattern takes every Students ID, so copies mode answers as before. The institution's four tests (`:402`, `:471`, `:890`, `:972`) are unchanged. `raise()` refuses `KIND_HELD` as it refuses `details`: `wpcpm_request_kind`, "A request about the students a list held back is raised by the import, and not here.".
- `raise_held( $institution, $batch, $count, $actor_id, $ground = '' )`: `int|WP_Error`, refusing in this order (sentences as ruled): an institution `is_record_id()` does not take, `wpcpm_request_institution` with today's sentence; a batch `WPCPM_Institution_Import::batch( (int) $batch )` does not find, or whose `institution` is not the same string, `wpcpm_request_batch` "A request about a list needs the list it is about."; `(int) $count` below 1, `wpcpm_request_count` "A request about a list needs one or more students it held back."; `held_for_batch( $batch ) > 0`, whatever its state, `wpcpm_request_open` "There is already a request about this list.". Then `create()` with student '', the title `sprintf( '%1$s: list %2$d at %3$s', kind_label, batch, institution )`, `$extra` `array( self::META_BATCH => (int) $batch )`; and `record_raised()` with the institution as subject and data `array( 'batch' => (int) $batch, 'count' => (int) $count )`. It takes no lock: its one caller holds the school's import lock. Its docblock says both: no lock of its own, and a request closed before its list finished is not raised again for rows held later (ruled).
- `held_for_batch( $batch, $open_only = false ): int`: the oldest request of kind `held` whose `META_BATCH` is the batch (and, with `$open_only`, at `open`), one query, the batch compared again in PHP; 0 for none.
- `facts()` of a `held` request also answers `batch` (int), `held` and `failed` (its batch's rows at `WPCPM_Institution_Create::ROW_HELD` and `ROW_FAILED` now, through `state_of()`; 0 when the batch is gone), and `student_name` ''. No name and no address in any kind's facts. Every other kind's facts are unchanged.
- `render_decisions()` keeps its first refusal (no `CAP_MANAGE`, nothing drawn). For `held`: the intro "Held: %1$d. Could not be enrolled: %2$d. Raised by %3$s." (the actor as today, its fallback "somebody whose account is gone"); the muted intro "Write to the school about these students without saying why each was not enrolled. Closing the row here only says the queue has dealt with it." (ruled; 4.15 tells the school "An Administrator has been told and will write to you."); then a table of the shared parts, columns "Line", "Student", "Email address", "Why": each held row (its `line`, `name`, `email` as typed else `email_key`, the words of its `manager_reason`), then each failed row (its `error`, then its `refusal` code in brackets when it holds one, item 186), every value escaped; a batch no longer kept draws `WPCPM_UI::list_empty( 'The list is no longer kept on the site.' )` in place of the table; then the Decide area as today. The words of a reason (ruled; the six of item 174): `enrollment elsewhere` "Enrolled elsewhere, or at no school"; `username on a record` "Their WordPress.org username is on another student's record"; `registration` "A registration is waiting for this address"; `mentor record` "A mentor record holds this address"; `account on this site` "An account on the Education Directory holds this address"; `enrollment here, not on the roster` "Enrolled at this school, but not on its roster"; any other "Not recorded". For an `add` request in site mode the muted intro reads "A mentor is set on the student's card, on the Students view. Closing the row here only says the queue has dealt with it." (ruled: today's names Airtable and the students sync); with the setting off, today's.
- `announce()` (`includes/modules/class-wpcpm-institution-create.php:1144`) in site mode writes no roster row (as built) and calls `WPCPM_Institution_Request::raise( KIND_ADD, $institution, $record, $actor, $ground )` with the enrollment's key, as copies mode does; a refusal (a request open already) is left unread, as today. A row item 183 stamps by a removed enrollment's key announces nothing.
- `create_slice()` in site mode, after `run_rows()` and before `release_lock()`: when `tally( $rows )`'s `held` plus `failed` is above 0, `raise_held( $institution, $batch_id, <that sum>, self::actor_of( $batch_id ), $allowed['ground'] )`, its answer unread, whenever held plus failed is above 0, a list that failed rows and held none included (ruled). So the request exists from the slice whose summary first says an Administrator has been told, a slice the freeze or a halt stopped included, and a later slice is refused by the request already there; a request closed before its list finished is not raised again (ruled). With the setting off nothing is raised and no new query is made.
- `purge_batches()`: a batch with `held_for_batch( $id, true ) > 0` is passed over, whatever its age; once the request is closed the batch goes by its own clock (item 186).
- `messages()` of the import form (handed over from stream A): `program-ungated` reads in site mode "The program you chose is no longer being offered. Choose another and try again."; with the setting off, today's sentence, which names the Reports and Feedback automation. The sentence is chosen when `messages()` is read, by the mode alone (a reader).

**Tests first** (`bin/test-institution-create.php` with its `Fake_Airtable` and stand-ins, and `bin/test-institution-request.php` with its own; `WPCPM_Institution_Request`, `WPCPM_People_Keys` and the real audit loaded; `WPCPM_Institution_Import` real; a school `recSCH00000000001`, batch 41 confirmed by member 7, "Ana Member"):

- Off: a recording of a three-row batch on the unchanged code (each `raise()` with its arguments, each roster call, each request post and its meta) is the same after: one `add` for each created row by its Students ID, no `held` request, no `META_BATCH`. `purge_batches()` deletes a done batch settled 31 days before, as today. The card drawn with no `held` request is byte for byte as before.
- Site mode, batch 41 of four rows: "Źdźbło Łąkowe" enrolled as `enrSITE0000000001`; "Pădure Înaltă" (`padure@example.org`, line 3) held `mentor record`; "الواحة الخضراء" (`wahat@example.org`, line 4) held `registration`; "架空 花子" (`hanako@example.org`, line 5) failed with refusal `wpcpm_enr_write`: one `add` request whose student is `enrSITE0000000001`; one `held` request with `META_BATCH` 41, its history row's data `batch` 41 and `count` 3, its title and its row's message holding none of the names or addresses. A second slice and a tick of the done batch raise nothing more. A frozen `create_slice()` raises nothing. A batch whose rows were all created raises no `held` request; a batch of two rows, one created and one failed with none held, raises one `held` request with `count` 1.
- `raise( 'add', 'recSCH00000000001', ' enrSITE0000000001 ', 7 )` (padded) is a post with student `enrSITE0000000001`, a second is `wpcpm_request_open`, and `open_for( 'add', 'recSCH00000000001', 'enrSITE0000000001' )` finds it; `raise( 'add', 'enrSITE0000000001', 'enrSITE0000000002', 7 )` is `wpcpm_request_institution`; `raise( 'held', ... )` is `wpcpm_request_kind` with its sentence; `raise_held()` for batch 41 under `recSCH00000000002`, with count 0, and a second time: each its code and sentence, nothing written.
- As an Administrator, `render_decisions()` of the `held` request prints "Held: 2. Could not be enrolled: 1. Raised by Ana Member.", the muted line, the table's rows for lines 3, 4 and 5 with the three names and addresses byte for byte, "A mentor record holds this address", "A registration is waiting for this address" and "The site could not enroll this student. An Administrator can see why. (wpcpm_enr_write)"; with batch 41 deleted, "The list is no longer kept on the site.". As member 7, and as an account without `CAP_MANAGE`, it prints nothing; `facts()` of it, serialized, holds no name or address of the fixture.
- `bin/test-administrators-dashboard.php`: the Requests card with the `held` request draws "Students not enrolled from a list" and the table; an `add` request in site mode draws no "Airtable".
- `bin/test-institution-import-form.php`: `messages()['program-ungated']` with the setting off is today's sentence letter for letter; in site mode "The program you chose is no longer being offered. Choose another and try again.", and holds no "automation" or "Airtable".
- `bin/test-institution-import.php`: done batch 41 settled 31 days before with its `held` request open is kept by `purge_batches()`; after `settle()` of the request to `done`, the next purge deletes it.

**Mutations.** Raise a request for a held row to a member's page (the member's drawing). Raise two for one list (the second slice). Accept an institution's key that is an enrollment's (the institution check). Draw a held row's address to a member (the member's drawing, `facts()`). Added: purge a batch whose request is open (the purge check); raise in copies mode (the recording); put a name in the request's title (the title check); draw the site's `program-ungated` sentence with the setting off (the off sentence check).

**Keep working.** `bin/test-institutions-screen.php`, `bin/test-overview.php`, `bin/test-institution-history.php`, `bin/test-institution-import-form.php`, `bin/test-institution-roster.php`, the battery.

**Hands to.** The switch of 28 December, which does not run without this task (item 186); B8c (Wednesday 9 December, its steps written with that day's group): a list's rows hold names and addresses, kept while the list's request is open, which B8c blanks for the person erased; A51. Nothing for the loader or `uninstall.php` (the request posts and their meta go with the post type, as today). Changelog: none with the setting off. Guide note for A51 (`docs/sections/51-institution-students.md`): in site mode a track no longer offered is said without naming Airtable. Guide note for A51 (`docs/sections/61-admin-steps-institutions.md`): in site mode a list that held back or failed students raises one request on the Requests from institutions card, which lists each row and why, for the Administrator who writes to the school.

**Size:** 1 slot. **Commit:** `People R2: in site mode a school's import asks for a mentor by the enrollment's key, and tells Administrators of the students a list held back`.

## Tuesday 8 December

#### Task B7 (stream B, 1 slot): the exporter

**Goal.** WordPress's Export Personal Data tool gives a person, by their address, every enrollment with its Administrators' notes and history, their mentor record with its own, and their registrations, with the setting off as on, and never a certificate code (design 13.2; frame 4.18).

**Files.** Create `includes/modules/class-wpcpm-people-privacy.php`, `bin/test-people-privacy.php`. Must not touch the loader or `uninstall.php` (handed over), `includes/modules/class-wpcpm-enrollments.php` or `includes/modules/class-wpcpm-institution-audit.php` (A's).

**Builds.** 4.18's class with its three constants, public (the guard reads `ID` by name: `includes/modules/class-wpcpm-people-guard.php:861` to `:863`), `init()`, `register_exporter()` and `export()`. `register_eraser()` and `erase()` are B8a's, `retain()` B8b's.

- `init()`: `add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) )` and nothing else hooked (this plan's choice: the eraser's filter comes with the eraser); `add_option( 'wpcpm_people_tools_since', time(), '', false )`, which writes once and never again (guard condition `privacy`). It runs with the setting off too: the header of the frame lists the tools.
- `register_exporter( array $exporters )`: `$exporters[ self::ID ] = array( 'exporter_friendly_name' => __( "Students' and mentors' record" ), 'callback' => array( __CLASS__, 'export' ) )`.
- `private static function person( $email ): array` (B8a calls it): the address trimmed and lower-cased; '' or not `is_email()` answers nothing and reads nothing. The account: `get_user_by( 'email', ... )`, kept only when `strtolower( $user->user_email )` equals it (R1 item 26). Enrollments: one query by `WPCPM_Enrollments::META_EMAIL` and, with an account, one by author, both at `WPCPM_Enrollments::ALL_STATUSES` (a removed one still holds its values); each read by `get()` and kept only when its stored `email` is the address exactly or its `user_id` the account. Mentor records: the same two queries of `WPCPM_Mentor_Records::POST_TYPE` (`META_EMAIL`, author) at its `ALL_STATUSES`, through its `get()`. Registrations: every status of `WPCPM_Student_Registration::POST_TYPE` whose `META_EMAIL` is `email_hash()` of the address. Each list in post ID order; a post with no key is in none (`get()` answers null).
- `export( $email, $page = 1 )`: the items, in this order: each enrollment, then its notes (`WPCPM_Person_Notes::for_key()`), then its history rows (`WPCPM_Institution_Audit::entries_for_enrollment( $key, 0 )`, oldest first); then the mentor record, its notes and its rows (`entries_for_mentor_rec()`); then each registration. `private const PAGE = 50` items a call; `done` when `$page * PAGE >= <the count>`. Each item has `group_id`, `group_label`, `item_id` (`ID . '-' . <group> . '-' . <the key, or the post ID>`) and `data`, each `value` through `esc_html()`, an empty value left out. Its words (this plan's choice):
  - `wpcpm-people-enrollments`, "Enrollments": "Reference" (the key), "Name", "Email address", "WordPress.org username", "Track" (the live track's `label`, else the key), "State" (`WPCPM_Enrollment_States::words()`), "Institution" (`WPCPM_Institutions_Index::row()`'s `name`, else the record ID), "Start date", "End date", "Hours", "Tutor" (the name only), "Answer: %s" for each answer's column, "File: %s" for each stored file's `name` by column, "Registration: %s", "After the program: %s" and "Feedback: %s" for each column of `registration`, `alumni` and each form's `answers`, "Reason", "Accessibility needs", "Help desk link", "Graduation date" (`graduation.date`), "Certificate day" (`graduation.code_date`). Never `graduation.code`, `mailed`, `airtable`, `source` or `mentor`.
  - `wpcpm-people-notes`, "Administrators' notes": "About" (the key), "Written on" (the note's `date`, UTC), "Note".
  - `wpcpm-people-history`, "History": "About", "When" (`Y-m-d H:i`, UTC), "What": an enrollment's row through `WPCPM_Enrollments::history_sentence()`, a mentor record's its message.
  - `wpcpm-people-mentor`, "Mentor record": "Reference", "Name", "Email address", "WordPress.org profile", "Country", "Languages" and "Expertise" (joined by ", "), "Hours", "State" ("Active" or "Inactive"), "Mentor since" (`Y-m-d`), "Answer: %s" and "Sponsorship: %s" for each column.
  - `wpcpm-people-registrations`, "Registrations": "Sent on" (the post's date, UTC), "State" (`waiting` "Waiting", `written` "Written", `account` "Has an account", `already` "Registered already", `failed` "Could not be written", `spam` "Spam"), then each answer under its question's `label` in `WPCPM_Student_Registration_Form::fields()`, else its key.

**Tests first** (`bin/test-people-privacy.php`, new; the post, meta and user stand-ins of `bin/test-enrollments.php`; `WPCPM_Enrollments`, `WPCPM_Mentor_Records`, `WPCPM_Person_Notes`, `WPCPM_People_Keys`, `WPCPM_Enrollment_States`, `WPCPM_Student_Registration` and the audit real; `WPCPM_Tracks::live()` stood in with `track-a`, "Track A"; codes are markers):

- `init()` adds one filter, `wp_privacy_personal_data_exporters`, and no action (the hook recorder); the filtered list holds `wpcpm-people` with `export`; `wpcpm_people_tools_since` is written once with autoload off, and a second `init()` an hour later leaves the first time.
- The person: account 51, address "Zdzblo@Example.org"; enrollment `enrSITE0000000001` held by account 51 ("Źdźbło Łąkowe", track `track-a`, answer "Odpowiedź", a file "shot.png", access "Rampă de acces", reason "Moved away", graduation date and code day and a sealed `CODE-MARKER-SEALED`); enrollment `enrSITE0000000002` held by the address alone and removed; one note "Called on Monday"; one move row to `dropped_out`; mentor record `mntSITE0000000001` at the address; one registration of its hash. `export( ' ZDZBLO@example.org ' )` answers the items in the order of Builds, each group's words letter for letter, "Track A", "Dropped out", the reason, the access, "shot.png", `done` true, and no `CODE-MARKER` anywhere in the answer.
- The same answer with the setting off and on (the exporter reads the record in both).
- Look-alikes in no answer: an enrollment of "zdzblo@example.org.example", one of "xzdzblo@example.org", account 52 at another address, a registration of another hash.
- Paging: 60 history rows: page 1 holds 50 items and `done` false; page 2 the rest and `done` true.
- '' and "not-an-address": `data` empty, `done` true, no query recorded.
- The other three names come back byte for byte.
- Off: no file under `includes/` but this class names `WPCPM_People_Privacy::` (a source check, to be widened by A44b, naming itself; the guard reads the class by name only).

**Mutations.** Export another person's enrollment by a look-alike address (the look-alike checks). Leave the history rows out (the order check). Added: export the sealed code (the `CODE-MARKER` search); hook the eraser's filter in this task (the one-filter check); write `wpcpm_people_tools_since` again on a second `init()` (its check).

**Keep working.** `bin/test-enrollments.php`, `bin/test-mentor-records.php`, `bin/test-person-notes.php`, `bin/test-people-guard.php`, `bin/test-institution-leads.php`, the battery (`bin/test-roles.php` may fail only on this new file until M7).

**Hands to.** B8a (`person()`, the class), B8b, B8c (Wednesday 9 December, its steps written with that day's group: the export of a mentor's notes and calls about a student, of a mentor's application, and of a person's rows in a school's lists, none of which this exporter reads), A26a's guard (the class loaded and its exporter under `ID`). REPORT for A at M7: in `wpcredits-program-manager.php`, `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-privacy.php';` after the people guard's require (line 182) and `WPCPM_People_Privacy::init();` in `wpcpm_bootstrap()` after `WPCPM_Certificate_Codes::init();`; in `uninstall.php`, `require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-privacy.php';` after the people switch's (line 194); the option is swept by the prefix `wpcpm_people_`. Changelog line for A51: "WordPress's Export Personal Data tool exports a person's enrollments, notes, history, mentor record and registrations from the students' and mentors' record." Guide note for A51 (`docs/sections/34-admin-operations.md`): what the export holds, and that it never holds a certificate code.

**Size:** 1 slot. **Commit:** `People R2: WordPress's Export Personal Data tool reaches the students' and mentors' record`.

#### Task B8a (stream B, 1 slot): the eraser

**Goal.** WordPress's Erase Personal Data tool erases a person by their address: their stored files and notes deleted; every enrollment and their mentor record blanked to "Erased", the state, track, school and dates kept so the counts hold; the reasons and notes in their history blanked, and their name in older rows of others replaced by their key; their registrations, kept typing and kept Feedback form 3 stamp deleted; a half-written enrollment of the address removed (design 13.2; frame 4.2, 4.4, 4.18; items 10, 88, 89, 126, 150 (g), 153, 154, 159, 187).

**Files.** Change `includes/modules/class-wpcpm-people-privacy.php` (`init()`, new `register_eraser()`, `erase()`), `includes/modules/class-wpcpm-person-notes.php` (new `delete_for()`); suites `bin/test-people-privacy.php`, `bin/test-person-notes.php`. Must not touch `includes/modules/class-wpcpm-mentor-records.php` (item 10: `erase()` is B29's, whole; the frame 6 line naming it is dropped), `includes/modules/class-wpcpm-enrollments.php`, `includes/modules/class-wpcpm-institution-audit.php` (A's), `includes/class-wpcpm-flash.php`. Built once a merge has brought it `WPCPM_Institution_Audit::erase_values()` (What stream A builds first, 2).

**Builds.** 4.18's `register_eraser()` and `erase( $email, $page = 1 )`.

- `init()` also adds `wp_privacy_personal_data_erasers` to `register_eraser()`: `$erasers[ self::ID ] = array( 'eraser_friendly_name' => __( "Students' and mentors' record" ), 'callback' => array( __CLASS__, 'erase' ) )`.
- `WPCPM_Person_Notes::delete_for( $key ): int`: every note whose `META_FOR` is the key as `for_key()` reads it (trimmed, compared exactly), at both statuses and half-written, deleted for good with its meta (`wp_delete_post( $id, true )`); answers how many.
- `erase()` answers WordPress's `items_removed`, `items_retained`, `messages`, `done`. In this order:
  1. While frozen: nothing read or written; `items_retained` true, `messages` `array( WPCPM_People_Freeze::card_line() )`, `done` true (item 129; `done` false would make WordPress call again at once).
  2. The person by B7's `person()`, each record taken only while not yet erased (an enrollment or a mentor record whose name is "Erased" and address '' is passed over, so the calls WordPress repeats end); at most `PAGE` records a call, `done` false while more are left.
  3. The whole in `WPCPM_People_Views::batch()` (both stores' erasers fire their actions).
  4. Each enrollment: (a) its stored files, each `files` entry's `attachment` above 0 through `wp_delete_attachment( $id, true )` and each `path` through `WPCPM_Private_Files::forget()`; (b) `WPCPM_Person_Notes::delete_for( $key )`; (c) `WPCPM_Enrollments::erase( $post_id, get_current_user_id() )`: a non-empty array counts removed (`graduation` alone among them too, item 88); `wpcpm_person_locked` or `wpcpm_enr_write` counts retained, with "A record was being changed at that moment and was left as it is. Run the erasure again." once in `messages`; (d) each history row of its key (`entries_for_enrollment( $key, 0 )`): a non-empty `reason` or `note` in its data becomes ''; an `enrollment_moved` row to `dropped_out` whose reason was not empty gets the message "Moved from %1$s to %2$s." with the words of its `from` and `to` (`WPCPM_Enrollment_States::words()`; the sentence `move()` writes for any other move, `includes/modules/class-wpcpm-enrollment-states.php:536`). Each through `WPCPM_Institution_Audit::erase_values( $row_id, <the keys of `reason` and `note` that are not empty>, <the new message, or null> )`, never a direct write of a row's post or meta (ruled); a refusal counts retained with the sentence of 4(c).
  5. The mentor record: its name read first; its notes deleted; `WPCPM_Mentor_Records::erase( $post_id, get_current_user_id() )` (a removed record too, item 89; refusals as in 4c); its rows as 4(d) for `note`; then every `enrollment_changed` row whose stored message holds that name and whose data's `mentor` has that key as `from` or `to` (one query of the audit's posts of that kind whose `post_content` holds the name, `$wpdb->prepare()` with `$wpdb->esc_like()`, the data compared in PHP) gets the message with the name replaced by the key, through `erase_values( $row_id, array(), <that message> )`, so `history_sentence()` names the record ("Erased") from then (4.2's last bullet; R1 item 49).
  6. The account: its `WPCPM_Flash::META` (item 126) and `WPCPM_Student_Graduation::META_SENT` (item 154) deleted; each attachment its `WPCPM_Student_Report_Form::META_IMAGES` map names deleted, then the map (this plan's choice: the screenshots the fill copied into `files`, A35a). The account, its login and its address are WordPress's and stay.
  7. Registrations (items 150 (g), 153, 159): under `WPCPM_Lock::take( WPCPM_Student_Registration::lock_name( $address ), WPCPM_Student_Registration::LOCK_TTL )`, not waiting, every registration of the address's hash, whatever its state, deleted for good; a held lock counts retained with the sentence of 4(c).
  8. Half-written enrollments (item 187): every post of the enrollment type at either status whose `META_EMAIL` is the address exactly and which holds no `META_KEY`, deleted for good with its meta.
  9. With the setting off, `messages` also holds "Until the site keeps the record, erase this person's rows in Airtable too, or the next fill brings them back." (frame 4.18).
- No history row of its own: the stores write "Erased at the person's request." and "Erased.".

**Tests first** (`bin/test-people-privacy.php`, extended, B7's fixture person; the deletes of attachments and private files recorded; `bin/test-person-notes.php`, extended):

- `erase( 'zdzblo@example.org' )`, site mode: attachment 501 and the private file `people/2026/shot.pdf` deleted; the note gone at both statuses; both enrollments named "Erased" with `email`, `answers`, `access`, `reason` blank, `graduation` keeping its date and code day and no `code`, track, state, school and dates kept; the mentor record "Erased" with `sponsorship` `array()` and its country kept; the move row's data `reason` '' and message "Moved from Enrolled to Dropped out.", its kind, ground, actor and time as before; the registration gone; `wpcpm_flash` and `wpcpm_student_pending_sent` gone from account 51 and `nickname` kept; the answer `items_removed` true, `items_retained` false, `messages` `array()`, `done` true. The setting off: the same writes, and `messages` holds the Airtable sentence letter for letter.
- Afterwards no post, meta row, option or answer holds "Źdźbło", "zdzblo@example.org", "Rampă" or "Called on Monday" (every stand-in store searched; the account's own `user_email` aside).
- An older row of "Pădure Înaltă"'s enrollment, message "Mentor changed from Źdźbło Łąkowe to Mentor B." with data `mentor` from `mntSITE0000000001` to `mntSITE0000000002`, reads "Mentor changed from mntSITE0000000001 to Mentor B."; a row naming "Źdźbło Łąkowe" whose data names other keys is unchanged.
- A second `erase()` writes nothing: `items_removed` false, `done` true.
- The person's lock held: that enrollment untouched, `items_retained` true, the sentence once, `done` true; a call after the lock is let go erases it.
- Frozen: nothing written, `messages` the card line, `done` true.
- A half-written post at the address made two hours before is deleted; one of another address is not; look-alikes as B7's are untouched.
- 25 records: the first call `done` false, the second `done` true.
- `delete_for( ' enrSITE0000000001 ' )` with a note, a removed note and a half-written note of that key and one of `enrSITE0000000002` answers 3 and leaves the other.

**Mutations.** Keep a file (the delete recorder). Delete the enrollment (the "Erased" post's check). Leave a reason in a history row (the row check). Leave a mentor's name in an older row (the other's row). Added: keep a registration (its check); keep `wpcpm_flash` (the user meta check); erase while frozen (the frozen check); find an erased record again (the second call).

**Keep working.** `bin/test-enrollments.php`, `bin/test-mentor-records.php`, `bin/test-student-registration.php`, `bin/test-flash.php`, `bin/test-people-views.php`, `bin/test-people-guard.php`, the battery.

**Hands to.** B8b (`delete_for()`, the file deletes); B8c (Wednesday 9 December, its steps written with that day's group): the erasure of a mentor's notes and calls about a student, of a mentor's application, and of the person's name and address in a school's lists (blanked in a list's rows while a request keeps the list), none of which this eraser reaches. Nothing for the loader. Changelog line for A51: "WordPress's Erase Personal Data tool erases a person from the students' and mentors' record and keeps the counts." Guide note for A51 (`docs/sections/34-admin-operations.md`): what the eraser removes and keeps, and that before the switch the person's rows must be erased in Airtable too.

**Size:** 1 slot. **Commit:** `People R2: WordPress's Erase Personal Data tool erases a person from the record, keeping the counts`.

#### Task B8b (stream B, 0.5 slot): retention

**Goal.** In site mode the daily run deletes an enrollment's accessibility needs 90 days after it closed, deletes for good an enrollment marked Spam from Waiting for a decision 30 days after that move, and removes a half-written enrollment a day old (design 13.3, D17; frame 4.18; section 9, item 2; item 187).

**Files.** Change `includes/modules/class-wpcpm-people-privacy.php` (`retain()`); suite `bin/test-people-privacy.php`. Must not touch `includes/modules/class-wpcpm-student-graduation.php` (A44b's `daily()` calls this), `includes/modules/class-wpcpm-enrollments.php` (A's). Built once a merge has brought it `WPCPM_Enrollments::clear_access()` (What stream A builds first, 1).

**Builds.** `retain( $now = 0 ): array`, answering `array( 'access_cleared' => int, 'spam_deleted' => int, 'half_deleted' => int )` (the third key ruled).

- Zeros at once, nothing read, while frozen and then unless in site mode. `$now` 0 is `time()`.
- Accessibility needs: one query of enrollments at both statuses whose `META_ACCESS` is not '' and whose `META_STATE` is in `WPCPM_Enrollment_States::closed_states()`. The day it closed is the time of the newest `enrollment_moved` row of its key whose data `to` is a closed state; with none, `WPCPM_People_Switch::switched_at()`, and 0 passes it over. When `day + ACCESS_DAYS * DAY_IN_SECONDS <= $now`: `WPCPM_Enrollments::clear_access( $post_id, 0 )`, the store being the only writer of an enrollment (ruled; no meta written here). `true` counts in `access_cleared`; `false` (nothing left to clear) and a `WP_Error` (the person's lock held, a write refused) count nothing, and the next day's run asks again.
- Spam: enrollments at both statuses at `spam`. Deleted only when every `enrollment_moved` row of its key goes between `registered` and `spam`; the day is the newest move to `spam`, or, with no move row at all (imported at Spam), `switched_at()`. When `day + SPAM_DAYS * DAY_IN_SECONDS <= $now`, under the person's lock: its stored files deleted as B8a deletes them, `WPCPM_Person_Notes::delete_for()`, each history row of its key deleted for good, then the post with its meta. After the lock, `WPCPM_People_Views::rebuild_person( $key, array( 'institution' => ..., 'mentor' => ..., 'user_id' => ... ) )` with what it held, so its list row and its roster entry go (`includes/modules/class-wpcpm-people-views.php:1440`: true for a key no record holds).
- Half-written: posts of the enrollment type at either status with no `META_KEY` whose `post_date_gmt` is more than `DAY_IN_SECONDS` before `$now`, deleted for good with their meta (item 187).
- Run twice in a day it changes nothing more.

**Tests first** (`bin/test-people-privacy.php`, extended; the audit real with its rows' times set; `WPCPM_People_Switch::switched_at()` stood in at 1798423200 when the class is not loaded; `rebuild_person()` recorded):

- Off: with the setting off, `retain( 1806883200 )` answers zeros and records no query and no write; frozen in site mode, the same.
- An enrollment moved to `dropped_out` at 1799107200 with access "Rampă de acces": `retain( 1806796800 )` (89 days) clears nothing; `retain( 1806883200 )` (90 days) calls `clear_access()` once for it (the store real: the meta gone, its row "The accessibility needs were deleted."), answers `access_cleared` 1; run again, 0 and no call. Reopened and closed again later: counted from the later move. Imported closed with no move: cleared at 1798423200 plus 90 days and not a second before. An `enrolled` enrollment's access is never cleared. `clear_access()` stood in to answer `wpcpm_person_locked`: 0, and cleared by the next run.
- A registration moved `registered` to `spam` at 1799107200: kept at 29 days, deleted at 30 with its note, its two history rows and its file, and `rebuild_person()` called with its key; an enrollment once `enrolled` now at `spam`: never deleted; one imported at Spam with no move: deleted at 1798423200 plus 30 days, kept a second before.
- Half-written posts 25 and 23 hours old: the first deleted, the second kept; a post with a key untouched.

**Mutations.** Clear after 89 days (the 89-day check). Delete a Spam enrollment that was once enrolled (that check). Run with the setting off (the off check). Added: write the access meta directly (a source check: this class names no `META_ACCESS` write); delete a half-written post younger than a day (the 23-hour check).

**Keep working.** B8a's checks, `bin/test-enrollments.php`, `bin/test-person-notes.php`, `bin/test-people-views.php`, the battery.

**Hands to.** A44b (B3's file: `daily()` calls `retain()` after the day's graduations when the class is loaded, and puts its answer in `retained`). Nothing for the loader. Changelog: none with the setting off. Guide note for A51 (`docs/sections/34-admin-operations.md`): what the daily run deletes and when, as the Privacy Notice says it. Built after the merge that brings `clear_access()`.

**Size:** half a slot. **Commit:** `People R2: in site mode the daily run deletes accessibility needs and Spam enrollments when their days have passed`.

#### Task B25b (stream B, 1 slot): the day a certificate rule is met, and the imported codes

**Goal.** In site mode the day an enrollment first meets its track's certificate rule, on a change of its answers, files or hours, is recorded once with its track and never taken away; and the imported codes that differ from their track's typed code are listed, an equal one dropping its own copy (design 11.2, 6.3's last row; frame 4.13; items 33, 34, 133, 136).

**Files.** Change `includes/modules/class-wpcpm-certificate-codes.php` (`init()`, new `on_changed()` and `compare_imported()`); suite `bin/test-certificate-codes.php`. Must not touch `includes/modules/class-wpcpm-enrollments.php`, `includes/modules/class-wpcpm-people-move-card.php` (A's) or the loader (`init()` is booted already, `wpcredits-program-manager.php:347`).

**Builds.** 4.13's `on_changed()` and `compare_imported()` exactly.

- `init()` hooks `on_changed()` to `wpcpm_enrollment_changed` with three arguments (item 34).
- `on_changed( $key, array $changes, $actor ): void`: returns at once, before it reads anything, unless in site mode, and while frozen (it writes). Acts only when `$changes` holds `answers`, `files` (item 136) or `hours`. The enrollment read again, `WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( trim( (string) $key ) ) )` (R1 item 60); null, removed, or a `graduation.code_date` that is set: nothing. `rule_met()` of it false: nothing. Else one `WPCPM_Enrollments::patch( $post_id, array( 'graduation' => <the stored graduation, every key kept, the sealed code among them, with code_date gmdate( 'Y-m-d' ) and track the enrollment's track> ), 0, 'system' )`. A refusal is not retried: the next change of the three asks again. The read and the patch are not under one lock: `patch()` takes the person's lock itself and takes no caller's locks (`includes/modules/class-wpcpm-enrollments.php:879` to `:923`), and `WPCPM_Lock` is not re-entrant, so a patch inside `WPCPM_Enrollments::with_lock()` answers `wpcpm_person_locked`. Two writers of `graduation` at once (this and A44b's `graduate()`) can therefore drop the other's key; accepted for this release (ruled) and said in this method's docblock. Nothing writes a `code_date` that is set, so the day never moves and is never taken away. The patch's own action carries `graduation`, which this listener does not act on.
- `compare_imported(): array`: the enrollments at `READ_STATUSES` holding a graduation, read in one query as `unruled()` reads them. For each holding its own sealed code (`own_code()`) whose code track (`code_track()`) `has()` a kept code: both opened (`opened()`), compared with `hash_equals()`. Different: a row `array( 'key' => <the key>, 'track' => <the track key> )`, in post ID order. Equal: in site mode and not frozen, one `patch()` of `graduation` without `code` (actor 0, `system`), and no row; with the setting off or frozen, no write and no row. A code that does not open, or a track with no kept code: no row, no write. No row holds a code, a hash of one or a part of one.
- Nothing in this task calls `compare_imported()`: a small task of stream A after the merge draws its rows on the Watch card (ruled).

**Tests first** (`bin/test-certificate-codes.php`, extended; its stand-ins and markers; `WPCPM_Enrollments` real on the post stand-ins with `do_action()` dispatching to the hooked listener):

- Off: `on_changed( 'enrSITE0000000001', array( 'answers' => ... ), 7 )` with the setting off reads no post and writes nothing; `init()` adds one action; the public face pinned by reflection gains `on_changed` and `compare_imported` (the pin updated, named in the report); the existing source check passes unchanged.
- Site mode, `track-a` (two columns, 100 hours, code `CODE-MARKER-A` kept): `enrSITE0000000001` with one column answered and hours "120"; a patch answering the second fires the listener and writes `graduation` with `code_date` today and `track` `track-a`, its date and sealed code kept; a further change writes nothing; a change emptying a column leaves the day. A column met by a stored file and a change of `files` records the day; hours reaching "100" by a change of `hours` records it, "99" does not; `track-b` (no hours target) met with hours "0" records it. A change of `mentor` alone reads nothing. A padded key " enrSITE0000000001 " is found. Frozen in site mode: nothing.
- `compare_imported()`: on `track-a`, one enrollment sealing `CODE-MARKER-A`, one `CODE-MARKER-OLD`, one whose seal does not open; on `track-c` (no kept code) one sealing `CODE-MARKER-C`: the answer is exactly `array( array( 'key' => <the OLD one's key>, 'track' => 'track-a' ) )`; in site mode the equal one's `graduation` loses `code` and keeps its date; with the setting off, and frozen, no patch; no answer, row or meta holds `CODE-MARKER` in the clear or a 64-character hex string.

**Mutations.** Ask a track with no hours target for hours (the `track-b` check). Move a recorded day (the further-change and emptied-column checks). Put a code in a hash (the answer search). Added: act with the setting off (the off check); drop an equal copy with the setting off (its check); pass over a change of `files` (the stored-file check).

**Keep working.** `bin/test-track-definition.php`, `bin/test-enrollments.php`, `bin/test-people-guard.php`, `bin/test-report-form.php`, the battery.

**Hands to.** A35a and A47 (`for_enrollment()` answers once the day is set), A44b (`graduate()`'s docblock says the same of its read and patch of `graduation`), and a small task of stream A after M7 that draws, on the Watch card under `code_differs` in Good to know, the rows of `compare_imported()`: a list, in post ID order, of `array( 'key' => <the enrollment's key>, 'track' => <the key of the track whose typed code it differs from> )`, no code or hash; an empty list when none differs; in site mode and not frozen it also drops an equal copy as it reads. Nothing for the loader. Changelog: none with the setting off. Guide note for A51 (`docs/sections/62-admin-steps-students.md`): in site mode the site records the day a student meets the track's certificate rule, and the code shows on their Student Report Card from then.

**Size:** 1 slot. **Commit:** `People R2: in site mode the day a certificate rule is met is recorded once, and imported codes are compared with their track's`.

#### Task A30b (stream B, 0.5 slot): `people_changes`

**Goal.** After a way back an operator prints, as CSV on standard output, every change the site made to the students' and mentors' record since a time, to type into Airtable by hand (design 8.9; frame 4.21).

**Files.** Create `includes/modules/class-wpcpm-people-changes.php`, `bin/test-people-changes.php`. Must not touch `includes/class-wpcpm-cli.php` or the loader (handed over), `includes/modules/class-wpcpm-institution-audit.php` (A's).

**Builds.** 4.21's `WPCPM_People_Changes`: `rows( $since ): array`, `csv( array $rows ): string`, `command( array $args, array $assoc_args ): void`.

- `rows( $since )`: `$since` a Unix time. The history rows of kinds `enrollment_moved`, `enrollment_changed` and `mentor_rec_changed` (never `enrollment_filled`, `enrollment_imported` or a program's row) written at or after it, in one query of the audit's posts (`META_KIND` in the three, `post_date_gmt` inclusive), oldest first, the ID breaking a tie; each read by the audit's constants (`META_ENROLLMENT`, `META_MENTOR_REC`, `META_DATA`, `META_ACTOR`, `META_GROUND`), as A30a reads them. One line for each field a row names:
  - `enrollment_moved`: `state` with its `from` and `to`; `reason` and `note`, each when not empty, `from` '' and `to` the value.
  - `enrollment_changed` and `mentor_rec_changed`: each key of the data. A pair of `from` and `to`: as stored. `array( 'changed' => true )`: `from` '' and `to` the record's value now, as frame 4.21 says (ruled: names, addresses, answers and the accessibility needs are printed to the operator; `WPCPM_Enrollments::get()` or `WPCPM_Mentor_Records::get()` by the key, a removed record too). Any other value (`made`, `account`, `erased`, `note`, `form3`, `retained`): `from` '' and `to` the value.
  - A value that is an array is written as `wp_json_encode()` of it; a `graduation`'s sealed `code` is taken out first (frame 2), the one value left out (ruled).
  - Each line: `when` (`Y-m-d H:i:s`, UTC), `kind`, `key`, `airtable` (the record's Airtable IDs, an enrollment's `students`, `reports` and `feedback` in that order, a mentor record's one, joined by a space), `field`, `from`, `to`, `by` (the actor's login; "site" for 0; the ID for an account that is gone; ruled), `ground`.
- `csv( $rows )`: `WPCPM_Institution_Export::csv()` of the header "When (UTC)", "Kind", "Key", "Airtable IDs", "Field", "From", "To", "By", "Ground" and the lines in that order, so a cell that starts a formula is guarded (`::cell()`), with its byte order mark and line ends (this plan's choice).
- `command()`: `--since` is digits (a Unix time) or a UTC time `Y-m-d H:i` or `Y-m-d H:i:s` that `DateTimeImmutable::createFromFormat()` reads back to itself; else `WP_CLI::error( 'Give the time to list from, in UTC: --since="2026-12-28 02:00".' )` (this plan's choice). Then `csv( rows() )` printed whole to standard output with `WP_CLI::line()`; no file is written anywhere. With no change, the header line alone.
- A reader: it runs in either mode and while frozen, and asks neither.

**Tests first** (`bin/test-people-changes.php`, new; the audit, `WPCPM_Enrollments` and `WPCPM_Mentor_Records` real on the post stand-ins of `bin/test-enrollments.php`; a `WP_CLI` stand-in recording lines and errors; `fopen()` and `file_put_contents()` recorded where the suite can stand them in):

- `rows( 1798423200 )`: a move of `enrSITE0000000001` from `enrolled` to `dropped_out` with reason "Moved away" at 1798430000 gives two lines, `state` and `reason`; a patch of `name` gives `to` "Źdźbło Łąkowe", the record now; a `mentor_rec_changed` of `hours` 4 to 6 gives its pair, with the mentor's Airtable ID `recMNT00000000001`; an `enrollment_filled` row and a row at 1798423199 are absent; a row at 1798423200 is present.
- A `graduation` changed: its `to` holds the date and the code day and no `code`; no line holds `CODE-MARKER`.
- `csv()`: the header; a name "=HYPERLINK(1)" guarded as `::cell()` guards it; the other three names byte for byte.
- `command()` with `--since="2026-12-28 02:00"` prints the header first; `--since=tomorrow` and no `--since` error with the sentence; no file opened but `php://temp`.
- Off: nothing hooks the class (it has no `init()`); no file under `includes/` but the class and its wrapper names `WPCPM_People_Changes::` (a source check).

**Mutations.** List a fill's row (the `enrollment_filled` check). Write a file on the server (the file recorder). Added: print the sealed code (the `graduation` check); leave out a row at exactly `--since` (that check).

**Keep working.** `bin/test-audit.php`, `bin/test-enrollments.php`, `bin/test-institution-export.php` if present, the battery (`bin/test-roles.php` may fail only on this new file until M7).

**Hands to.** The operator after A30a's way back (A3's file), A51. REPORT for A at M7: in `wpcredits-program-manager.php`, `require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-people-changes.php';` after the people switch's require; in `uninstall.php`, `require_once plugin_dir_path( __FILE__ ) . 'includes/modules/class-wpcpm-people-changes.php';` after the people switch's (line 194); for `includes/class-wpcpm-cli.php`, beside `people_freeze`:

```php
	/**
	 * Print every change the site made to the students' and mentors' record since a time, as CSV, for typing into Airtable after a way back.
	 *
	 * ## OPTIONS
	 *
	 * --since=<time>
	 * : The time to list from, in UTC, as "2026-12-28 02:00", or a Unix time.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_changes --since="2026-12-28 02:00" > changes.csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_changes( $args, $assoc_args ) {
		WPCPM_People_Changes::command( (array) $args, (array) $assoc_args );
	}
```

Changelog line for A51: "wp wpcredits people_changes prints, as CSV, every change the site made to the record since a time." Guide note for A51 (`docs/sections/34-admin-operations.md`): the way back's list of changes, printed to standard output only.

**Size:** half a slot. **Commit:** `People R2: wp wpcredits people_changes prints the site's changes since a time, for Airtable after a way back`.

## What stream A builds first

Two writers in stream A's files (3.2), ruled on 4 December so that the store stays the only writer of an enrollment and the audit the only writer of a history row. Each is built and merged into stream B before the task that calls it: `clear_access()` before B8b, `erase_values()` before B8a. Neither asks the setting or the freeze: like `WPCPM_Enrollments::erase()` and `::patch()` they are stores, and their callers ask (B8b asks both, B8a the freeze).

**1. `WPCPM_Enrollments::clear_access( $post_id, $actor = 0 )`** (`includes/modules/class-wpcpm-enrollments.php`; suite `bin/test-enrollments.php`). Deletes an enrollment's accessibility needs (`META_ACCESS`), the one field `patch()` may not write (`:243`), for the retention of design 13.3.

- Answers `true` (deleted), `false` (the stored needs were '' already: nothing written, no row), or a `WP_Error`: `wpcpm_move_ground` "That change is not yours to make." for an actor that is no whole number of zero or more, before anything, as `erase()` refuses it; `wpcpm_enr_unknown` for a post that is no enrollment or holds no key; `wpcpm_person_locked` while the person's lock is held; `wpcpm_enr_write` when the database or the history refuses. Each code with the store's own sentence, as `erase()` answers it.
- A removed enrollment is taken too (`under_person( $post_id, true, ... )`, as `erase()`): its needs are still stored.
- Under the person's lock, the enrollment read again there: first the meta row deleted; then one history row through `WPCPM_Institution_Audit::record_enrollment()`: kind `enrollment_changed`, `enrollment` and `subject` the key, the actor, ground `system` for actor 0 and `manager` otherwise, evidence `live`, data `array( 'access' => array( 'changed' => true ) )` (no value), message "The accessibility needs were deleted.". A refused row writes the needs back as they were and answers `wpcpm_enr_write`; a refused delete answers `wpcpm_enr_write` with no row.
- No action is fired. No view holds the needs (frame 2, Privacy), and `wpcpm_enrollment_changed` would hand them to every listener. `WPCPM_Enrollments` keeps its four `do_action()` calls (item 88).
- It checks no state: which enrollment is old enough is the caller's rule.
- Checks to pin:
  - An enrollment `enrSITE0000000001` holding "Rampă de acces", actor 0: `true`; the meta row gone; one row with that kind, ground `system`, data and message; the row's data and message hold no "Rampă".
  - A second call: `false`, no write, no row.
  - A removed enrollment is cleared the same way.
  - The person's lock held: `wpcpm_person_locked`, the needs kept, no row.
  - The history refusing its row: `wpcpm_enr_write`, the needs back byte for byte, no row.
  - Actor -1: `wpcpm_move_ground`, no lock taken.
  - No `do_action()` in any case (the action recorder); the file's count of `do_action()` calls stays four.
  - The public face by reflection gains `clear_access` (the pin updated).
- Mutations: fire `wpcpm_enrollment_changed`; skip the row; keep the needs deleted when the row is refused.

**2. `WPCPM_Institution_Audit::erase_values( $row_id, array $blank, $message = null )`** (`includes/modules/class-wpcpm-institution-audit.php`; suite `bin/test-audit.php`). Blanks named values in one history row about an enrollment or a mentor record, and may replace its message, for the eraser (frame 4.18; R1 item 49). The name follows the file's verbs (`delete_mcp_before()`, `move_lead_rows()`).

- `$blank`: the top-level keys of the row's data whose values become '' (the eraser passes `reason` and `note`). A key the data does not hold is passed over; no key is added or removed. `$message`: a new message, or null to keep the stored one; cleaned and cut as `write()` cleans and cuts a message (`sanitize_textarea_field()`, `MAX_MESSAGE`).
- Answers `true` (something changed), `false` (nothing to change: every named value '' already and the message the same; nothing written), or a `WP_Error` (sentences this plan's words):
  - `wpcpm_audit_row` "That history row is not here any more." for an ID that is no audit row, and for a row holding neither `META_ENROLLMENT` nor `META_MENTOR_REC`. An institution's, sponsor's, lead's, call's or the program's row is never changed.
  - `wpcpm_audit_write` "The history row could not be changed." when the database refuses, with whatever it wrote put back.
- Order: first the data (`update_post_meta()` of `META_DATA`, slashed, through `clean_data()` as `write()` stores it), then the message (`wp_update_post()` of `post_content` alone). The kind, subject, actor, ground, evidence, the record's key and the time are never touched (`post_date` and `post_date_gmt` kept).
- No action, no lock, no row about the change: the eraser's own rows ("Erased at the person's request.", "Erased.") record the erasure.
- Checks to pin:
  - An `enrollment_moved` row with data `reason` "Moved away" and a message holding it: `erase_values( $id, array( 'reason', 'note' ), 'Moved from Enrolled to Dropped out.' )` is `true`. The data's `reason` is '', no `note` key is added, the message is replaced, every other meta and the time are unchanged, and `entries_for_enrollment()` reads it so.
  - A mentor record's row with its `note` blanked.
  - The same call again: `false`, no write.
  - An institution's row (`record()`) is refused `wpcpm_audit_row` and left unchanged; an unknown ID is refused.
  - The database refusing the message's write: `wpcpm_audit_write`, the data put back.
- Mutations: change an institution's row; move the row's time; add a key to the data.

## Questions for the controller

None open.

## Where the frame and the code differ

1. **The request store's student tests take a Students ID alone** (`includes/modules/class-wpcpm-institution-request.php:409` and `:855`), and `bin/test-people-keys.php` does not read that file (its list, `:310` to `:362`), so no pinned count moves when B30 changes them. (B30)
2. **The Requests from institutions card is stream A's** (`includes/modules/class-wpcpm-administrators-cards.php:3262` to `:3346`), and draws a request's `kind_label` and `render_decisions()` only, which are the request class's: B30 draws the held rows inside `render_decisions()` and changes no line of the card. (B30)
3. **`announce()` returns at once in site mode** (`includes/modules/class-wpcpm-institution-create.php:1125` to `:1128`), and `purge_batches()` asks nothing of the requests (`includes/modules/class-wpcpm-institution-import.php:438` to `:484`). Item 183's fix round was on neither branch when this was written. (B30)
4. **The batch's rows hold `email` as typed and `email_key`**, and a failed row its `error` and `refusal` (`includes/modules/class-wpcpm-institution-import.php:1168` to `:1185`; `includes/modules/class-wpcpm-institution-create.php:815` to `:817`). (B30)
5. **`by_person()` and `by_email()` leave removed enrollments out** (`includes/modules/class-wpcpm-enrollments.php:691`, `:733`), `WPCPM_Mentor_Records::for_user()` reads the live status alone and there is no lookup of a record by address (`includes/modules/class-wpcpm-mentor-records.php:241`), and a registration keeps its address only as `wp_hash()` (`includes/modules/class-wpcpm-student-registration.php:70`): B7's `person()` makes its own queries. (B7, B8a)
6. **The audit has no writer that changes a row** (`includes/modules/class-wpcpm-institution-audit.php:690`), and a Dropped out row keeps its reason in its message (`includes/modules/class-wpcpm-enrollment-states.php:569` to `:579`). Ruled: stream A adds `erase_values()` (What stream A builds first, 2). (B8a)
7. **`patch()` cannot write `access`** (`includes/modules/class-wpcpm-enrollments.php:243`). Ruled: stream A adds `clear_access()` (What stream A builds first, 1). (B8b)
8. **`WPCPM_Person_Notes` gives a note the removed status and deletes none** (`includes/modules/class-wpcpm-person-notes.php:342`): B8a adds `delete_for()`, in stream B's file. (B8a, B8b)
9. **Frame 6's B8a changes `m/mentor-records.php`**; item 10 gives its `erase()` to B29 whole, and B8a only calls it. (B8a)
10. **The guard reads the privacy class's `ID` by name** (`includes/modules/class-wpcpm-people-guard.php:861` to `:863`), so `ID` stays a public constant against 4.1's rule for a new class's constants. (B7)
11. **4.13's trigger is answers and hours**; item 136 lets a stored file answer a question, so B25b also listens to `files`. (B25b)
12. **4.18's `retain()` answers two counts**; B8b adds `half_deleted` for item 187, as ruled. (B8b)
13. **`patch()` takes no caller's locks** (`includes/modules/class-wpcpm-enrollments.php:879` to `:923`; `with_lock()` at `:833` takes `WPCPM_Lock`, which is not re-entrant), unlike `fill()`, `stamp_mailed()` and `unstamp_mailed()` (item 85): a writer cannot read an enrollment and patch it under one lock. (B25b, A44b)
14. **The import form's `program-ungated` sentence names the Reports and Feedback automation** (`includes/modules/class-wpcpm-institution-import-form.php:2028`, at `b69d5f47`). Ruled: B30 gives it a site-mode sentence. (B30)

## Rulings applied

1. A list whose rows failed and none were held raises its request: one request when held plus failed is above 0; ruled by the controller on 4 December. (B30)
2. The words of the six reasons, the two intro lines, the kind's label and the four refusals, as written; ruled by the controller on 4 December. (B30)
3. A request closed before its list finished is not raised again, and `raise_held()`'s docblock says so; ruled by the controller on 4 December. (B30)
4. The `add` request's site-mode line as written, and the import form's `program-ungated` site-mode sentence handed over from stream A; ruled by the controller on 4 December. (B30)
5. A mentor's notes and calls about a student, a mentor's application and a school's lists go to a new task B8c (Wednesday 9 December), not to B8a; ruled by the controller on 4 December. (B7, B8a, B30)
6. Item 187 both ways: the eraser deletes the address's half-written posts at once, and retention deletes every one a day old; ruled by the controller on 4 December. (B8a, B8b)
7. `retain()` answers a third key, `half_deleted`; ruled by the controller on 4 December. (B8b)
8. The accessibility needs are cleared only through stream A's `WPCPM_Enrollments::clear_access()`, never by a direct meta write; ruled by the controller on 4 December. (B8b)
9. History rows are blanked only through stream A's `WPCPM_Institution_Audit::erase_values()`, never by a direct write; ruled by the controller on 4 December. (B8a)
10. `compare_imported()` is built and pinned by B25b, and a small stream A task after the merge draws its rows on the Watch card; ruled by the controller on 4 December. (B25b)
11. `on_changed()`'s read and patch of `graduation` cannot share one lock, since `patch()` takes no caller's locks; the race is accepted and the docblock says so; ruled by the controller on 4 December. (B25b)
12. `people_changes` prints the record's value now, as frame 4.21 says, with only the sealed code taken out, and `by` as the actor's login; ruled by the controller on 4 December. (A30b)
