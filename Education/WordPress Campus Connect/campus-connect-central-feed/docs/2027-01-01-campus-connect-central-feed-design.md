# Campus Connect Central Feed: design

Date: 2027-01-01
Status: awaiting approval
Supersedes the Airtable half of: WordCamp Airtable Connector 1.1.17

## Intent and why

The plugin must stop depending on Airtable and read its data from the source only.
It also needs a name that is not about Airtable, because the current one is
"WordCamp Airtable Connector" and every identifier follows from it.

The owner settled the scope in conversation: **the plugin needs only the Campus
Connect data**. Everything else the plugin collects exists solely to fill an
Airtable base that nothing reads, so it goes rather than moves.

The decision rests on two facts established while scoping:

1. WordCamp Central's REST API exposes only `wordcamps` and `meetups`. Sessions,
   speakers and sponsors are not on Central at all. Each camp's programme lives on
   that camp's own site, so collecting them means crawling 1,531 separate hosts,
   about 4,600 requests, over an hour of wall time. That crawl is the bulk of the
   plugin.
2. Nothing reads the result. Base `appoiPJkMFdnJEmfa` (WordCamp Central Reports)
   has no interfaces and no automations, the connector is its only writer, and its
   one documented reader, WPCredits-Tracker, already reads the site snapshot
   instead.

## Goals

- The plugin reads Campus Connect data from WordCamp Central and nothing else.
- No Airtable code, credentials, settings or requests remain in it.
- The dashboard keeps working across the change with no gap in the figures it shows.
  The snapshot contract is untouched, so the tracker needs no change to keep running.
- The plugin and its folder are renamed to **Campus Connect Central Feed** /
  `campus-connect-central-feed`.

## Non-goals

- Rehoming the general WordCamp data (camps, meetups, sessions, speakers, sponsors)
  anywhere. It is dropped, not moved.
- Deleting or editing anything in the Airtable base. It is left untouched as a
  frozen record. A peer session asked specifically that table
  `tblLBVsO4rU2oj2Ki` not be deleted; nothing here touches it.
- Renaming the internal `WCAC_` / `wcac_` prefix (see Calls).

## Anti-goals

These would make the change a failure even if it technically worked:

- The dashboard loses its figures, even briefly.
- The tracker's contract breaks, so the dashboard silently stops refreshing.
- A credential value ends up in a file, a log, a comment or an example.
- The Campus Connect refresh is left with no trigger because the queue that
  carried it was removed.

## Verified before writing

- **The Reporting P2 is the only install.** `wpcredits-dashboard`, `wpedu-staging`,
  `wpcredits-staging` and `wpedu-initiatives` carry neither this plugin nor the
  tracker. So there is one dashboard to protect, not several.
- **That install is already on the connector source.** Its stored data reports
  `source_via = connector`, read 2027-01-01T07:35:16Z.
- **The Campus Connect Airtable write is already off.** `wp wcac status` reports
  `campus airtable write: off (snapshot only)` and the last run wrote 0 rows of 198
  read.

## The companion release

The owner decided WPCredits-Tracker gets a small second release, covering two things
that the strip leaves behind. Neither is a dependency of the connector change, so the
two releases are independent and can ship in either order.

1. **Remove the Airtable source option.** Its Airtable path reads
   `tbld8niqsLWyNbcVF` and `tblLBVsO4rU2oj2Ki`, and nothing will refresh the second
   again. Left selectable it would serve figures frozen at the cutover while looking
   healthy. The way back to the old behaviour is reactivating the previous plugin
   folder from git, not this option, so removing it costs no recovery path.
2. **Correct the three strings that name the old plugin**, in
   `class-wpcct-settings.php` (the provider note and the `wp wcac central-check`
   hint) and in `class-wpcct-normalize.php` (the message shown when no provider
   answers, which is read precisely when the snapshot is missing).

## Constraints

- **The campus run is currently a queue job.** `job_campus_connect()` is pushed by
  the daily `wcac_enqueue_daily` event and executed by the five minute
  `wcac_run_queue` worker. Removing the queue therefore removes the campus
  trigger, and it must be replaced in the same change.
- **The tracker's contract is two names**: the `wcac_campus_connect_export` filter
  it reads through and the `wcac_campus_snapshot_updated` action it rebuilds on,
  plus the stored option `wcac_campus_snapshot`. These must survive the rename
  untouched.
- **WordPress.com Atomic blocks option writes** past 300 MB to one option inside 60
  seconds, returning the old value with no error and nothing in the log, and takes
  autoloaded options over 2 MB off autoload. This is why no bulk store is being
  built, and why the remaining snapshot (112 KB) stays well inside the limit.
- **Renaming a WordPress plugin means a new folder and a reactivation.** There is
  no in-place rename.
- **`Number of Anticipated Attendees` is organiser free text** and must never be
  summed. The existing mapper already treats it as text; that must not regress.
- The report endpoint needs the `campus_connect_viewer` subrole. The coordinates
  route is public and is read anonymously, with no Authorization header.

## Approaches

Three were considered, and the owner picked the third.

**Strip it in place.** Cut Airtable and the general sync out of the plugin as it
stands, keeping the folder, options and contract. One deploy, no handover, the
dashboard never notices. Rejected on its own because it leaves a plugin called
"WordCamp Airtable Connector" that touches no Airtable, which was half the ask.

**Write a new small plugin and retire this one.** Clean and honestly named, but the
snapshot provider changes hands on a live site the dashboard depends on, and the
log, counters and failure latch all start empty. Rejected: it pays the handover
cost and throws away working, tested code that would only be rewritten.

**Strip it in place, then rename.** Chosen. The deletion lands first as an ordinary
change to the existing plugin, then the rename follows as a folder swap. It reaches
the same end state as the new plugin, but the code that survives is the code that is
already tested, and the two steps can be verified separately.

## How it works after the change

One scheduled run a day does this:

1. Read the Campus Connect Details report from Central with the stored credential.
2. Read the public `wp/v2/wordcamps` route anonymously, filtered to Campus Connect,
   for venue coordinates.
3. Map both into the snapshot shape, check the refusal guards, store it.
4. Fire `wcac_campus_snapshot_updated`.

WPCredits-Tracker hears that action and rebuilds the dashboard in the same second.
Nothing else happens, and nothing leaves the site.

Estimated runtime is 20 to 30 seconds: one report request, plus up to 20 coordinate
pages at roughly 0.7 seconds each. That fits one cron tick, which is why the queue,
the slices and the continue hook are no longer needed.

## What stays

- The Central credential handling, its fingerprint, and the
  `wcac_central_credential_changed` hook that releases the failure latch.
- `WCAC_Source::campus_coords()`, including `CAMPUS_COORD_MAX_PAGES` and the
  anonymous read.
- The report fetch.
- The campus functions of `WCAC_Mapper`: `campus_event()`, `campus_coords()`,
  `campus_snapshot()`, `is_campus_name()` and `CAMPUS_SNAPSHOT_COLUMNS`.
- `WCAC_Campus_Snapshot` whole: the option, `MIN_ROWS`, `COLLAPSE_RATIO` and
  `refuse_reason()`.
- The `cc_running()` lock and the failure latch with its block reasons.
- `WCAC_Logger`.
- The campus rows of the admin screen and the campus CLI modes, including
  `--snapshot` and `--coords`.

## What goes

- `includes/class-wcac-airtable.php`, deleted outright, and every call to it in
  `class-wcac-sync.php`, `class-wcac-cli.php` and `class-wcac-admin.php`.
- The queue: the `wcac_queue` option, `push()`, `new_jobs_only()`, `job_key()`,
  `enqueue_incremental()`, the `wcac_run_queue` five minute event and the
  `wcac_continue_queue` single event.
- The per-site crawl: `sync_collection()`, `job_event_data()`,
  `record_event_data_outcome()` and the sessions, speakers and sponsors mapping.
- The refusing-site back-off: the `wcac_refusing` option, `site_is_refusing()`,
  `note_refusal()` and `REFUSAL_COOLDOWN`. It exists for camp sites that refuse all
  three collections, which are no longer read.
- The camps cache (`wcac_camps`) and the meetups sync.
- The Airtable settings: API token, base ID and the six table IDs, with their admin
  fields and validation.
- The Airtable rows of `wp wcac status` and the admin screen.

By function count this is roughly two thirds of the plugin, almost all deletion.

## The trigger, replaced

The three cron events become one. On upgrade the plugin clears `wcac_run_queue`,
`wcac_continue_queue` and `wcac_enqueue_daily`, and schedules a single daily event
that calls the campus run directly. Daily matches today's effective cadence, so
nothing about the dashboard's freshness changes.

## The rename

- Folder and main file: `campus-connect-central-feed`.
- Plugin Name: Campus Connect Central Feed.
- Description rewritten: it currently says it upserts into an Airtable base.
- Text Domain: `campus-connect-central-feed`, across all 159 occurrences. There are
  no `.po` or `.mo` files, so nothing needs regenerating.
- Plugin URI updated off `gomp/wordcamp-airtable-connector`.
- The rename reaches the public mirror `WordPress/WPCredits` once. Four folders on
  this machine are clones of that one repo and pick the rename up by pulling, not by
  separate edits: `GitHub/Plugins/WPCredits-Tracker-mirror`,
  `GitHub/Plugins/WPCredits-partner-map`, `Projects/sbx-lane/public-clone` and
  `Projects/sbx-inference-trial/src`.
- One further copy sits in a different repository,
  `maciejpilarski/wpcredits-year-in-review` (`Projects/year-in-review-tools/source`),
  which vendors the plugin and needs its own update.
- `WordPress/WPCredits` is public, so that commit carries no names, no credentials
  and no fixtures.

### The live swap

Because the option names are unchanged, the stored snapshot survives the swap and
the dashboard keeps serving its figures throughout. The step is: deactivate the old
folder, activate the new one, in that order, so both are never running at once.
Deactivation drops the old cron events; activation schedules the new one.

## Calls made in writing this

These are the author's calls, not the owner's decisions. Any can be reversed.

- **Internal prefix stays `WCAC_` / `wcac_`.** Option and hook names must stay for
  the contract and the stored data. Renaming classes and constants as well would mix
  a global rename into a two-thirds deletion and make the diff unreviewable, and the
  deletion is the risky part. A later internal rename is possible on its own.
- **Airtable data is left where it is**, not exported. Nothing reads it, the base is
  not being deleted, and an export would be a second copy of data the owner has
  already decided the plugin does not need. Say so if a kept copy is wanted.
- **Daily, not hourly.** The run is now cheap enough to go hourly, but daily is the
  current behaviour and the data changes slowly. Easy to change later.
- **Version 2.0.0**, since the plugin drops most of its published behaviour.
- **The Status allow-list keeps behaving exactly as it does today.** Its stated
  reason was to stop typecast minting an unreviewed option on an Airtable
  singleSelect field, and that reason goes with Airtable. Seven mapped labels are
  still default-denied and land blank, and the reader drops blank-Status rows:
  Budget Review Scheduled, Needs Budget Review, Needs Contract to be Signed, Needs
  E-mail Address, Needs Site, Needs to be Added to Official Schedule, Needs to be
  Added to Pre-Planning Schedule. None of them occur in the live data: 0 of the 198
  current rows have a blank Status. Keeping the current behaviour therefore moves no
  published figure, which a strip-and-rename change must not do. Widening the list is
  a deliberate figures decision and belongs in its own change.
- **The two admin buttons schedule a one-off event, they do not run inline.** Both
  "Sync Campus Connect now" and the block-clearing button go through queue work
  today, and the screen already explains the job cannot be split across ticks so it
  is left to cron or WP-CLI. They will schedule a single event on a hook of its own,
  kept distinct from the daily hook so the "clear the old events" cleanup cannot
  wipe a pending manual run.
- **Of the three run guards, two stay and one is re-pointed.** `cc_volume_ok()`
  stays: it already gates the snapshot, so implausible growth still means something.
  `cc_creates_ok()` and `CC_MAX_CREATES` go: they count rows created in Airtable. The
  zero-write profile stays but is re-based on the snapshot rows rather than the
  chunks Airtable accepted, losing the failed-chunk subtraction. It is the only check
  that catches a report regression sending 0 for every row, which would otherwise
  blank the dashboard with nothing logged. `--accept-growth` then waives the volume
  guard alone, `cc_ok()` loses its `written`, `created` and `chunks` arguments, and
  `cc_partial` goes with the chunking it described.

## Left to the builder

- Whether the surviving sync class is still usefully called `WCAC_Sync` or should be
  split, now that it no longer runs a queue.
- How much of the 141 existing checks survive as-is and what the campus-only suite
  should assert instead. The suite must stay green and must still cover the
  anticipated-attendees-as-text rule and the snapshot refusal guards.
- Whether `uninstall.php` should now also remove the orphaned general options.
