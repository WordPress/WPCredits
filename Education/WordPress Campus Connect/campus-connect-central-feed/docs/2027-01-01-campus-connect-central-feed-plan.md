# Campus Connect Central Feed Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Strip Airtable and the general WordCamp sync out of this plugin so it reads only Campus Connect data from WordCamp Central, then rename it to Campus Connect Central Feed.

**Architecture:** What survives is one daily run: read the Campus Connect Details report from Central with the stored credential, read the public `wp/v2/wordcamps` route anonymously for venue coordinates, map both, check the refusal guards, store the snapshot, fire `wcac_campus_snapshot_updated`. The queue, the five minute worker, the per-site crawl of 1,531 camp sites and the Airtable client all go. Option and hook names do not change, so the dashboard keeps running untouched.

**Tech Stack:** PHP, WordPress plugin, no framework. Tests are bare PHP with hand-stubbed WordPress functions, no PHPUnit: `php tests/test-campus-mapper.php` here, `php tests/run-tests.php` in the tracker.

**Spec:** `docs/2027-01-01-campus-connect-central-feed-design.md`

## Global Constraints

- Option names and the two hook names never change: `wcac_campus_snapshot`, filter `wcac_campus_connect_export`, action `wcac_campus_snapshot_updated`. They are the dashboard's contract and its stored data.
- The internal prefix stays `WCAC_` / `wcac_`, including the `wp wcac` CLI root. Only the plugin's identity is renamed.
- No credential value goes into any file, log, comment, test or example. The operator types it.
- `Number of Anticipated Attendees` is organiser free text and must never be summed.
- `WordPress/WPCredits` is public: its commit carries no names, no credentials, no fixtures.
- The connector suite is 141 checks and must stay at 141 or more, all passing. The tracker suite is 227 checks, currently 226 passing with 1 failing; Task 1 fixes that before anything else depends on a green gate.
- The live swap is the owner's to run, and Task 10 does not proceed without his go-ahead.

## Review Focus

Five things the spec requires that no task's own tests would otherwise exercise. Each has its test added to the task that owns the code.

- The report answers HTTP 200 with zero rows. The guards must hold the stored snapshot, never overwrite it with an empty one. (Task 4)
- A venue sits at latitude or longitude exactly 0. That is a real coordinate, not a missing one, and the row must keep it. (Task 2)
- A status label arrives outside the allow-list. It lands blank and the reader drops the row, so figures shrink with nothing logged. The behaviour is deliberate and must be pinned by a test, not left to chance. (Task 2)
- The daily event fires while a previous run is still going. The run lock must stop the second one. (Task 5)
- Upgrade runs on a site with no stored snapshot yet, or with the old cron events mid-flight. It must schedule the new event and clear the old three without touching a pending manual run. (Task 5)

## File Structure

In this plugin:

- `includes/class-wcac-airtable.php` — deleted.
- `includes/class-wcac-source.php` — keeps the report fetch and `campus_coords()`; loses the general collection fetching.
- `includes/class-wcac-mapper.php` — keeps the campus functions; loses camps, meetups, sessions, speakers, sponsors.
- `includes/class-wcac-sync.php` — keeps the campus run, the lock and the latch; loses the queue, the slices, the crawl and the upsert.
- `includes/class-wcac-campus-snapshot.php` — unchanged.
- `includes/class-wcac-settings.php`, `class-wcac-admin.php`, `class-wcac-cli.php` — trimmed to the campus surface.
- `includes/class-wcac-logger.php` — unchanged.
- `campus-connect-central-feed.php` — the renamed main file.
- `readme.txt`, `.gitattributes`, `uninstall.php` — updated by the rename.

In `~/GitHub/Plugins/wpcc-tracker`: `class-wpcct-sync.php`, `class-wpcct-settings.php`, `class-wpcct-normalize.php`, `class-wpcct-render.php` and their tests.

---

### Task 1: Fix the year-dependent tracker test

The suite's one failure is `blob completed in 2026 (expected 36, got 0)`. `WPCCT_Normalize` derives the year from `gmdate( 'Y' )` through the `wpcct_current_year` filter, so on 1 January 2027 a count of 0 is correct and the dashboard is right. The test is wrong: it hard-codes 36 without pinning the year.

**Files:**
- Modify: `~/GitHub/Plugins/wpcc-tracker/tests/run-tests.php:151`

**Interfaces:**
- Consumes: the `wpcct_current_year` filter, already present at `includes/class-wpcct-normalize.php:413`.
- Produces: a suite that passes independent of the wall clock. Every later task's green gate depends on it.

- [ ] **Step 1: Run the suite to see the failure**

Run: `cd ~/GitHub/Plugins/wpcc-tracker && php tests/run-tests.php`
Expected: `226 passed, 1 failed`, naming `blob completed in 2026`.

- [ ] **Step 2: Pin the year through the filter before the blob is built**

Set `wpcct_current_year` to `'2026'` for this assertion, so it tests the fixture's year rather than today's. Keep the expected value at 36 and keep the assertion's wording about 2026 true.

- [ ] **Step 3: Run the suite**

Run: `php tests/run-tests.php`
Expected: `227 passed, 0 failed`.

- [ ] **Step 4: Prove it is not clock-dependent**

Run: `faketime '2028-06-01' php tests/run-tests.php` if `faketime` is present; otherwise temporarily set the filter to `'2031'` and confirm only that one assertion moves, then restore.
Expected: still `227 passed, 0 failed`.

- [ ] **Step 5: Commit**

```bash
git add tests/run-tests.php
git commit -m "fix: pin the completed-this-year test to its fixture's year"
```

---

### Task 2: Narrow the source and the mapper to Campus Connect

**Files:**
- Modify: `includes/class-wcac-source.php`, `includes/class-wcac-mapper.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: nothing from earlier tasks.
- Produces: `WCAC_Source::campus_report()` and `WCAC_Source::campus_coords( )`; `WCAC_Mapper::campus_event()`, `campus_coords()`, `campus_snapshot()`, `is_campus_name()`, and the constants `CAMPUS_SNAPSHOT_COLUMNS`, `CAMPUS_STATUS`, `CAMPUS_STATUS_PRESENT`, `CAMPUS_STATUS_PREAPPROVED`. Tasks 3 to 5 call only these.

- [ ] **Step 1: Write the failing tests**

Three additions to the existing suite, in its own `ok`/`fail` style:

```php
// A zero coordinate is a real place, not a missing one.
$coords = WCAC_Mapper::campus_coords( array(
    array( 'id' => 9001, 'title' => array( 'rendered' => 'Campus Connect Kampala' ),
           'meta' => array( '_venue_coordinates' => array( 'latitude' => 0, 'longitude' => 32.58 ) ) ),
) );
t_true( isset( $coords['9001'] ), 'a latitude of exactly 0 is kept' );
t_eq( $coords['9001']['lat'], 0, 'and stored as 0, not dropped' );

// The allow-list blanks seven known labels, deliberately.
$row = WCAC_Mapper::campus_event( array( 'ID' => 42, 'Status' => 'wcpt-needs-site' ) );
t_eq( isset( $row['Status'] ) ? $row['Status'] : '', '', 'a denied status lands blank' );

// The general mapping is gone.
t_false( method_exists( 'WCAC_Mapper', 'session_row' ), 'session mapping removed' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `php tests/test-campus-mapper.php`
Expected: the zero-coordinate and removed-method checks fail.

- [ ] **Step 3: Delete the general collection code**

From `WCAC_Mapper`, remove the camps, meetups, sessions, speakers and sponsors row builders and their helpers. From `WCAC_Source`, remove the per-site collection fetching and the camps listing, keeping the report fetch and `campus_coords()` with `CAMPUS_COORD_MAX_PAGES` and its anonymous read.

- [ ] **Step 4: Run the suite**

Run: `php tests/test-campus-mapper.php`
Expected: all checks pass, count at 144 or more.

- [ ] **Step 5: Commit**

```bash
git add includes/class-wcac-source.php includes/class-wcac-mapper.php tests/test-campus-mapper.php
git commit -m "refactor: narrow the source and mapper to Campus Connect"
```

---

### Task 3: Delete the Airtable client

**Files:**
- Delete: `includes/class-wcac-airtable.php`
- Modify: `includes/class-wcac-sync.php`, `includes/class-wcac-cli.php`, `includes/class-wcac-admin.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Task 2's mapper and source surface.
- Produces: a plugin with no Airtable code. Task 4 removes what called it.

- [ ] **Step 1: Write the failing test**

```php
// No file in the plugin mentions the Airtable client or an Airtable endpoint.
t_eq( wcac_grep_count( 'WCAC_Airtable' ), 0, 'the Airtable client is gone' );
t_eq( wcac_grep_count( 'api.airtable.com' ), 0, 'no Airtable endpoint remains' );
```

Add three helpers to the harness, beside the existing `wcac_snap()` and `wcac_cc_post()`, since later tasks use them too:

- `wcac_grep_count( $needle, $file = null )` — matches across `includes/*.php` and the main file, or one named file.
- `wcac_header_is( $field, $expected )` — reads a header field from the main plugin file.
- `wcac_cleanup_list_includes( $hook )` — whether the upgrade routine's cleanup list names that hook.

The suite already makes source-level assertions, so this follows its own pattern.

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/test-campus-mapper.php`
Expected: both checks fail with non-zero counts.

- [ ] **Step 3: Delete the client and its call sites**

Remove the file, its `require`, and the upsert calls in `class-wcac-sync.php`. Remove the Airtable branches of `class-wcac-cli.php` and `class-wcac-admin.php`. Where a call site only existed to write Airtable, delete it rather than stubbing it.

- [ ] **Step 4: Run the suite and a syntax check**

Run: `php tests/test-campus-mapper.php && for f in includes/*.php *.php; do php -l "$f" >/dev/null || echo "SYNTAX $f"; done`
Expected: all checks pass, no syntax output.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "refactor: delete the Airtable client and its call sites"
```

---

### Task 4: Remove the queue and the per-site crawl

**Files:**
- Modify: `includes/class-wcac-sync.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Tasks 2 and 3.
- Produces: `WCAC_Sync::campus_connect_run()` as the single entry point, still guarded by `cc_running()`. Task 5 wires the trigger to it.

- [ ] **Step 1: Write the failing tests**

```php
// An empty report never overwrites a stored snapshot.
$why = WCAC_Campus_Snapshot::refuse_reason(
    array( 'rows' => array(), 'coords' => array() ),
    array( 'rows' => array_fill( 0, 198, array( 'ID' => 1 ) ), 'coords' => array( '1' => array() ) )
);
t_true( '' !== $why, 'an empty read is refused, not stored' );

// The queue is gone.
t_false( method_exists( 'WCAC_Sync', 'push' ), 'the queue push is removed' );
t_eq( wcac_grep_count( 'wcac_refusing' ), 0, 'the refusing-site back-off is removed' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `php tests/test-campus-mapper.php`
Expected: the two removal checks fail.

- [ ] **Step 3: Remove the queue and the crawl**

Delete `push()`, `new_jobs_only()`, `job_key()`, `enqueue_incremental()`, `sync_collection()`, `job_event_data()`, `record_event_data_outcome()`, `job_campus_connect()`'s queue wrapper, `site_is_refusing()`, `note_refusal()`, `REFUSAL_COOLDOWN`, and the `wcac_queue`, `wcac_refusing` and `wcac_camps` option handling. Keep `campus_connect_run()`, `cc_running()` and the latch.

- [ ] **Step 4: Run the suite and the syntax check**

Run: `php tests/test-campus-mapper.php && for f in includes/*.php *.php; do php -l "$f" >/dev/null || echo "SYNTAX $f"; done`
Expected: all pass, count at 149 or more.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "refactor: remove the job queue and the per-site crawl"
```

---

### Task 5: Replace the trigger with one daily run

**Files:**
- Modify: `campus-connect-central-feed.php` (still `wordcamp-airtable-connector.php` until Task 7), `includes/class-wcac-sync.php`, `includes/class-wcac-admin.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Task 4's `campus_connect_run()`.
- Produces: the hook constants `WCAC_DAILY_HOOK` (`wcac_campus_daily`) and `WCAC_NOW_HOOK` (`wcac_campus_now`), and an upgrade routine that clears `wcac_run_queue`, `wcac_continue_queue` and `wcac_enqueue_daily`.

- [ ] **Step 1: Write the failing tests**

```php
t_eq( wcac_grep_count( "'wcac_run_queue'" ), 0, 'the five minute worker hook is gone' );
t_true( wcac_grep_count( "'wcac_campus_daily'" ) > 0, 'the daily hook exists' );
// The cleanup must not clear the manual hook, or a pending "sync now" is lost.
t_eq( wcac_cleanup_list_includes( 'wcac_campus_now' ), false, 'cleanup leaves the manual hook alone' );

// A second firing while a run is in flight does nothing.
$sync = new WCAC_Sync();
$sync->mark_running( time() );
t_true( $sync->cc_running(), 'the lock holds while a run is in flight' );
t_eq( $sync->campus_connect_run(), 'busy', 'a second run backs off rather than double-reading' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `php tests/test-campus-mapper.php`
Expected: the daily-hook and cleanup checks fail.

- [ ] **Step 3: Wire the new trigger**

On activation schedule `WCAC_DAILY_HOOK` daily; both hooks call `campus_connect_run()`, which the existing `cc_running()` lock already protects against overlap. On upgrade clear exactly the three old hooks, never `WCAC_NOW_HOOK`. Point the two admin buttons at a one-off `wp_schedule_single_event( time() + 5, WCAC_NOW_HOOK )` rather than running in the request, keeping the reason the screen already gives.

- [ ] **Step 4: Run the suite and the syntax check**

Run: `php tests/test-campus-mapper.php && for f in includes/*.php *.php; do php -l "$f" >/dev/null || echo "SYNTAX $f"; done`
Expected: all pass.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "feat: replace the queue trigger with one daily Campus Connect run"
```

---

### Task 6: Re-point the run guards

**Files:**
- Modify: `includes/class-wcac-sync.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Task 4.
- Produces: `cc_volume_ok()` unchanged in meaning; `cc_creates_ok()` and `CC_MAX_CREATES` removed; the zero-write profile re-based on snapshot rows.

- [ ] **Step 1: Write the failing test**

```php
// A report that starts sending 0 for every row is caught from the snapshot rows,
// not from chunks an API accepted.
$rows = array_fill( 0, 198, array( 'ID' => 7, 'Actual Attendees' => 0 ) );
t_true( WCAC_Sync::zero_profile_trips( $rows ), 'an all-zero report is caught' );
t_false( WCAC_Sync::zero_profile_trips( array( array( 'ID' => 7, 'Actual Attendees' => 40 ) ) ), 'a normal report is not' );
```

- [ ] **Step 2: Run to verify it fails**

Run: `php tests/test-campus-mapper.php`
Expected: FAIL, `zero_profile_trips` not defined.

- [ ] **Step 3: Re-point the guards**

Keep `cc_volume_ok()`. Delete `cc_creates_ok()` and `CC_MAX_CREATES`. Re-base the zero-write profile on the mapped snapshot rows, dropping the failed-chunk subtraction, and expose it as the pure static `zero_profile_trips( array $rows ): bool`. Drop `written`, `created` and `chunks` from `cc_ok()` and remove the `cc_partial` five-run block with the chunking it described. `--accept-growth` now waives the volume guard alone.

- [ ] **Step 4: Run the suite**

Run: `php tests/test-campus-mapper.php`
Expected: all pass, count at 153 or more.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "refactor: re-point the run guards at the snapshot rows"
```

---

### Task 7: Trim the settings, admin screen, CLI and readme

**Files:**
- Modify: `includes/class-wcac-settings.php`, `includes/class-wcac-admin.php`, `includes/class-wcac-cli.php`, `readme.txt`, `uninstall.php`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Tasks 3 to 6.
- Produces: settings holding the Central credential alone; `wp wcac status`, `run`, `dry-run`, `snapshot`, `coords` and `statuses` as the surviving CLI modes. `preflight` goes: it only ever checked that the Airtable table would accept a row, gated on `$writing`.

- [ ] **Step 1: Write the failing tests**

```php
foreach ( array( 'api_key', 'api_token', 'schema_token', 'base_id', 'tbl_wordcamps',
                 'tbl_meetups', 'tbl_sessions', 'tbl_speakers', 'tbl_sponsors',
                 'tbl_campus_connect' ) as $gone ) {
    t_false( array_key_exists( $gone, WCAC_Settings::defaults() ), "setting $gone removed" );
}
t_true( array_key_exists( 'central_credential', WCAC_Settings::defaults() ), 'the Central credential stays' );
t_false( method_exists( 'WCAC_Sync', 'set_campus_preflight' ), 'the Airtable preflight is removed' );
t_eq( wcac_grep_count( 'Airtable', 'readme.txt' ), 0, 'the readme no longer describes an Airtable sync' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `php tests/test-campus-mapper.php`
Expected: the removed-setting and readme checks fail.

- [ ] **Step 3: Trim each surface**

Drop the Airtable settings, their admin fields and validation, and the Airtable rows of `wp wcac status` and the admin screen. Remove the `preflight` CLI mode, `set_campus_preflight()` and the `cc_preflight_ok` and `cc_preflight_table` state with its admin row: all of it tested an Airtable write. Keep the campus rows, the snapshot row and the latch row; drop "Sites being skipped", which described the removed back-off. Rewrite `readme.txt` to describe the Campus Connect feed. Extend `uninstall.php` to remove the orphaned `wcac_camps`, `wcac_queue` and `wcac_refusing` options alongside the ones it already clears.

- [ ] **Step 4: Run the suite and the syntax check**

Run: `php tests/test-campus-mapper.php && for f in includes/*.php *.php; do php -l "$f" >/dev/null || echo "SYNTAX $f"; done`
Expected: all pass.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "refactor: trim the settings, admin screen, CLI and readme to the feed"
```

---

### Task 8: Rename the plugin

**Files:**
- Rename: `wordcamp-airtable-connector.php` to `campus-connect-central-feed.php`
- Modify: the new main file's header, every `'wordcamp-airtable-connector'` text domain (159 occurrences), `.gitattributes`, `readme.txt`
- Test: `tests/test-campus-mapper.php`

**Interfaces:**
- Consumes: Tasks 2 to 7.
- Produces: the plugin's new identity. Option and hook names are unchanged, which Task 10 relies on for the live swap.

- [ ] **Step 1: Write the failing tests**

```php
t_eq( wcac_grep_count( 'wordcamp-airtable-connector' ), 0, 'the old slug is gone from the code' );
t_true( wcac_header_is( 'Plugin Name', 'Campus Connect Central Feed' ), 'the plugin is renamed' );
t_eq( wcac_header_is( 'Text Domain', 'campus-connect-central-feed' ), true, 'the text domain matches the folder' );
// The contract is untouched by the rename.
t_true( wcac_grep_count( "'wcac_campus_snapshot_updated'" ) > 0, 'the action name survives the rename' );
t_true( wcac_grep_count( "'wcac_campus_connect_export'" ) > 0, 'the filter name survives the rename' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `php tests/test-campus-mapper.php`
Expected: the slug and header checks fail.

- [ ] **Step 3: Rename**

`git mv` the main file. Set Plugin Name to `Campus Connect Central Feed`, rewrite the Description off the Airtable wording, update the Plugin URI off `gomp/wordcamp-airtable-connector`, set Version to `2.0.0`, and replace the text domain throughout. Update the `git archive` example in `.gitattributes` to the new prefix and zip name. Leave every `WCAC_`, `wcac_` and `wp wcac` name alone.

- [ ] **Step 4: Run the suite, the syntax check and a build**

Run: `php tests/test-campus-mapper.php && git archive --prefix=campus-connect-central-feed/ -o /tmp/ccc-feed.zip HEAD && unzip -l /tmp/ccc-feed.zip | grep -cE "docs/|tests/"`
Expected: all checks pass, and `0` dev files in the zip.

- [ ] **Step 5: Commit**

```bash
git add -A
git commit -m "feat!: rename to Campus Connect Central Feed (2.0.0)"
```

---

### Task 9: The WPCredits-Tracker companion release

**Files:**
- Modify: `~/GitHub/Plugins/wpcc-tracker/includes/class-wpcct-sync.php`, `class-wpcct-settings.php`, `class-wpcct-normalize.php`, `class-wpcct-render.php`
- Test: `~/GitHub/Plugins/wpcc-tracker/tests/test-connector-source.php`, `tests/test-provenance.php`

**Interfaces:**
- Consumes: nothing. Independent of Tasks 2 to 8 and shippable in either order.
- Produces: a tracker with one source, the connector snapshot.

- [ ] **Step 1: Write the failing tests**

```php
t_false( defined( 'WPCCT_Sync::SOURCE_AIRTABLE' ) || method_exists( 'WPCCT_Sync', 'read_from_airtable' ),
         'the Airtable source is removed' );
t_eq( wpcct_grep_count( 'wordcamp-airtable-connector' ), 0, 'no string names the old plugin' );
t_eq( wpcct_grep_count( 'WordCamp Airtable Connector' ), 0, 'nor its display name' );
// Provenance still names Central, and no longer offers the Airtable wording.
t_true( false !== strpos( WPCCT_Render::provenance(), 'WordCamp Central' ), 'provenance names Central' );
t_eq( wpcct_grep_count( 'via Airtable' ), 0, 'the Airtable provenance wording is gone' );
```

- [ ] **Step 2: Run to verify they fail**

Run: `cd ~/GitHub/Plugins/wpcc-tracker && php tests/run-tests.php`
Expected: the removal and string checks fail.

- [ ] **Step 3: Remove the Airtable source and correct the copy**

Delete `SOURCE_AIRTABLE`, `read_from_airtable()`, the `wordcamps_table` handling and the source radio, and make the connector the only source rather than a setting. Update the three strings an administrator reads, at `class-wpcct-normalize.php:359`, `class-wpcct-settings.php:316` and `class-wpcct-settings.php:540`, to name Campus Connect Central Feed, and drop the stale `wp wcac central-check` hint if that command no longer exists after Task 7. Correct the four comments at `class-wpcct-render.php:139` and `class-wpcct-sync.php:32`, `:46` and `:473`, including the "Central-to-Airtable hop" wording.

- [ ] **Step 4: Run the suite**

Run: `php tests/run-tests.php`
Expected: all pass, count at 227 or more.

- [ ] **Step 5: Bump and commit**

Bump the tracker to `1.4.0` and add its changelog entry.

```bash
git add -A
git commit -m "feat!: read only the Campus Connect Central Feed snapshot (1.4.0)"
```

---

### Task 10: Build, deploy and verify

Do not start this task without the owner's explicit go-ahead. It changes a live site.

**Files:**
- Create: the two installable zips
- Modify: the public mirror `WordPress/WPCredits`, and `maciejpilarski/wpcredits-year-in-review`

**Interfaces:**
- Consumes: Tasks 1 to 9.

- [ ] **Step 1: Read the live versions first**

Run: `ssh <reporting-p2> 'wp plugin list --fields=name,status,version' | grep -Ei "wcac|wpcc|campus"`
Record what is installed before changing anything.

- [ ] **Step 2: Build both zips**

Run `git archive` for each plugin at its new version, then confirm each zip holds no `docs/` or `tests/` entries and the right version in its header.

- [ ] **Step 3: Swap the plugin on the live site**

Deactivate `wordcamp-airtable-connector`, install and activate `campus-connect-central-feed`, in that order, so both are never active at once. The stored snapshot is untouched, so the dashboard keeps serving its figures throughout.

- [ ] **Step 4: Verify the chain end to end**

Run: `ssh <reporting-p2> 'wp wcac status'` and confirm `campus connect: ready` with no Airtable rows. Then run one sync and confirm the tracker's `source_synced` moves to the same second.

Expected: the snapshot read time and the tracker's `source_synced` match, and `wp cron event list` shows `wcac_campus_daily` scheduled with the three old hooks gone.

- [ ] **Step 5: Update the mirrors**

Port the rename to `WordPress/WPCredits` once, with no names, credentials or fixtures in the commit, then update the vendored copy in `maciejpilarski/wpcredits-year-in-review`. The four local clones of `WordPress/WPCredits` pick it up by pulling.

- [ ] **Step 6: Report**

State the live versions before and after, the snapshot time, and anything left over.
