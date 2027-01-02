=== Campus Connect Central Feed ===
Contributors: gomp
Tags: wordcamp, campus-connect, reporting, rest-api
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reads the Campus Connect Details report from WordCamp Central once a day and stores it on this site.

== Description ==

This plugin fetches one report from WordCamp Central and keeps a copy of it on
this site, where the reporting dashboard reads it. Nothing else reads Central,
and no third party sits in the middle.

The source is one authenticated route:
`/wp-json/wordcamp-reports/v1/campus-connect-details` on central.wordcamp.org.
It needs an account on Central holding the `campus_connect_viewer` subrole or
`view_wordcamp_reports`; anonymous callers get HTTP 401.

Venue coordinates come from the public `/wp-json/wp/v2/wordcamps` route, read
without a credential, and only for events whose title names Campus Connect.

= What it stores =

One option on this site, holding the event rows and their coordinates, plus the
time Central was read. `WCAC_Campus_Snapshot::get()` returns it, and the plugin
fires `wcac_campus_snapshot_updated` when a read replaces it. That hook name is
a contract with the dashboard: renaming it on either side stops the dashboard
updating and reports nothing at all.

= What this plugin cannot do =

* It does not read sessions, speakers or sponsors. Those live on each camp's own
  site, not on Central, and collecting them means crawling roughly 1,500 hosts.
* It does not write anywhere but this site.
* It does not delete. A row that leaves the report leaves the snapshot on the
  next read; nothing is kept behind.

= Statuses =

The report's Status values are mapped to a fixed set of labels, and anything
outside that set lands blank rather than being guessed at, so a new status
upstream shows up as a gap instead of quietly changing a published figure. Add
a label to **Approved Status options** to let it through.

== Installation ==

1. Install and activate the plugin.
2. Go to **Campus Connect Feed** in the main admin menu.
3. Store a Central credential: a WordPress.org login and an application
   password for it, from an account that holds the `campus_connect_viewer`
   subrole. Better still, put it in `wp-config.php` as `WCAC_CENTRAL_USER` and
   `WCAC_CENTRAL_APP_PASSWORD`, where a settings save cannot touch it.
4. Tick **Campus Connect events**.
5. Press **Test Central access**, then **Read Campus Connect now**.

Activation schedules one daily read. To see what a read would hold before it is
stored:

    wp wcac campus-connect --dry-run

= What is safe to run unattended =

The daily read, and `wp wcac campus-connect --run`. Both stop on a standing
failure latch rather than retrying into a fault, and `--run` exits non-zero so
a crontab line notices. `--clear-block` prompts on the terminal, so cron cannot
answer it even if the flag is pasted into a crontab.

The read refuses to start while another holds the running lock, so a slow read
and the next tick cannot both be in flight against one credential.

= Guards on a read =

A read is refused, and the stored snapshot left standing, when:

* the report answers with zero rows, which is what a maintenance page looks like
  once the envelope check has passed;
* the row count moves more than the volume guard allows;
* the `ID` column is missing, so no row can be identified;
* a zero is read for more cells than on the last accepted run, which is what a
  report regression sending 0 for every row looks like.

A key that is renamed or disappears is logged as a warning and the read goes
on: a column that stops arriving leaves its figure where it was rather than
blanking it.

`--accept-growth` waives the volume guard for one run, on acknowledgement.

== Frequently Asked Questions ==

= Central answers 401. What is wrong? =

Either no credential is stored, or the account behind it does not hold the
`campus_connect_viewer` subrole. An application password is required; a normal
password will not authenticate against the REST API. Check with:

    wp wcac central-check

= Where does the Central credential travel, and who can see it? =

It goes to central.wordcamp.org over HTTPS and nowhere else. It is never
rendered back to a browser, never logged, and never placed in an error message.
The settings screen shows a twelve-character fingerprint of it, which exists so
you can tell that it changed, and cannot be reversed.

A credential in `wp-config.php` wins over a stored one, so a constant cannot be
overridden by a settings save.

= Can I point this at a staging copy of WordCamp Central? =

Yes. Set **Source site**. Only http and https are accepted, and any user
information in the URL is stripped rather than stored.

= Campus Connect stopped reading and the screen says it is blocked. =

The block is a latch, not a timeout: nothing on a clock lowers it. Read the
reason on the settings screen, put the cause right, then clear it from there, or
run `wp wcac campus-connect --run --clear-block`, which prompts for
acknowledgement.

= Does uninstalling remove the credential? =

Yes. Uninstalling deletes the plugin's options, including a stored credential,
and clears its scheduled read. A credential in `wp-config.php` is yours to
remove.


== Changelog ==

= 2.1.0 =

A failure of the public coordinates route no longer costs the day's figures.

Until now a failure there kept the previous snapshot whole and threw away rows
that had already been read, mapped and passed through every guard. That was a
fair trade while the same run also wrote those rows elsewhere. With nothing else
written, one bad minute on a route that carries no figures at all cost a whole
day of them.

The rows are stored now, with the coordinate map from the last good read. A camp
that had a point keeps it; a camp added that day has none and is not placed,
which is already what happens to any camp the route does not carry. The figures
are current and the map may be a day behind, and the screen says so rather than
reporting a clean read.

A read that answers with no coordinates at all is treated the same way. The
route answering with nothing is far likelier than every WordCamp losing its
location at once, and storing that would blank the map rather than leave it a
day old.

= 2.0.3 =

Finishes one thing 2.0.2 claimed. That release said seven state keys nothing
writes were gone, which was true of the code and not of the stored data: the
state is read through wp_parse_args, which carries unknown stored keys straight
through, so on any site that had run an older version all eight retired keys sat
in the option for good. An upgrade now removes them, once per version, leaving
the live values alone.

= 2.0.2 =

Housekeeping, from the same review. No change to what the plugin does, with two
exceptions noted below.

Nine identifiers the strip left behind are gone: the creates guard and its
ceiling, the queue and camp-cache options, the refusal option and its cooldown,
the meetup field list, the term cache, and an integer cast nothing called. Seven
state keys nothing writes are gone too, and with them the two status rows that
could only ever read empty: "Current run", and the count of runs leaving rows
unwritten. `cc_ok()` lost the half that counted failed write chunks, which
became unreachable when the writes did.

Every string an operator reads has been rewritten where it still described a
second system, a job queue, five other syncs or guards that no longer exist.
The admin menu is labelled **Campus Connect Feed**. The readme's setup steps
point at it rather than a Settings submenu that was never there, and its list of
what blocks a read now matches the guards in the code.

Two real fixes in passing. The "nothing was blocked" notice carried a severity
WordPress does not style, so it printed with no colour or border. The snapshot's
stored timestamp had two producers and differed by which path wrote it; there is
one now, keeping the form already stored.

Also: five orphaned docblocks removed, two of which documented deleted methods
while sitting above live ones; comments corrected where they described the
opposite of what the code does, including the two admin buttons, which run the
read inline on purpose. `DISABLE_WP_CRON` is true on the site this runs on and
WP-Cron is driven hourly from outside, so a scheduled one-off would not fire for
up to an hour and the button would appear to do nothing.

One thing this release documents rather than changes: if the public coordinates
route fails, the whole read is discarded and the previous snapshot kept, so a
transient failure there costs that day's rows as well as its map. That trade
made sense when rows were also written elsewhere in the same run.

= 2.0.1 =

Three faults the 2.0.0 review found, two of them reachable on a live site.

The button inside the block notice, and `--clear-block`, could no longer clear
anything except a credential block. Both had been pointed at the credential
hook, which refuses a data-shaped block by design, so the volume guard, an HTTP
403, five empty reports in a row and "every row was dropped for want of an ID"
all became permanent, and the screen reported a successful read anyway. They now
use a path that clears any kind and report honestly when nothing was blocked.

`wp wcac status` and `wp wcac campus-connect --run` read the stored snapshot's
rows without checking it was there, which is a fatal on PHP 8 on a site that has
never stored one.

The zero-write profile guard was dropped rather than re-pointed. It is the only
check that catches a report regression sending 0 for every row: the row count
does not move, so the volume guard, the row floor, the collapse ratio and the
key-set check all pass, and the dashboard's figures would go to zero with
nothing logged. It is back, measured against the last accepted run.

Also: an upgrade now clears the three queue-era cron events, not only a
deactivation, so a folder overwritten in place does not leave a five-minute
event firing for ever against no listener. Uninstall deletes `wcac_refusing`,
which it had missed.

= 2.0.0 =
* Airtable removed. This plugin reads WordCamp Central and stores the result on
  this site; nothing is written to a third party and no Airtable credential is
  kept. The stored snapshot and its hook are unchanged, so the dashboard reads
  exactly what it read before.
* Renamed from WordCamp Airtable Connector to Campus Connect Central Feed. The
  option names are deliberately unchanged, so stored data survives the rename.
* No longer reads WordCamps, Meetups, Sessions, Speakers or Sponsors. Sessions,
  speakers and sponsors were never on Central; collecting them meant crawling
  roughly 1,500 camp sites for a base nothing read.
* The job queue, the per-tick time budget, the refusing-site back-off and the
  camps cache are gone with the crawl. One daily hook reads one report.
* Settings reduced to the Campus Connect switch, the approved Status options,
  the source site and the Central credential.
* Removed from the CLI: `sync`, `clear` and `campus-connect --preflight`.
  `--dry-run` now reads Central fresh and reports what would be stored.
* Removed from the settings screen: the backfill, drain and discard buttons,
  the Airtable connection test, and the rows that reported a queue.


= 1.1.17 =

Say when a new snapshot has been stored, so a reader need not wait for its own
schedule to find out.

* Added: `WCAC_Campus_Snapshot::UPDATED_ACTION`, fired once a snapshot has been
  accepted and stored, carrying its read time and its row and coordinate
  counts. Fire-and-forget, so this plugin neither knows nor cares whether
  anything listens, exactly as with the export filter.
* Fired last, after the state and the log are written, so a listener that
  rebuilds on it sees a snapshot that is already stored and already accounted
  for.

Nothing else changed. The point is at the far end: the dashboard was reading the
snapshot once a day, so a snapshot read from Central at 07:16 would not have
reached it until 22:32.

= 1.1.16 =

Say how many jobs were actually queued, not how many were offered.

1.1.15's own fault, caught the same day while verifying it on the live site.
De-duplicating in `push()` meant the count `enqueue_incremental()` logged was no
longer the number of jobs queued: it counted what was handed to `push()`, so a
run that added six jobs would still have reported "34 jobs queued". That is the
same kind of reassuring-but-wrong reporting that let the stale Campus Connect
figures go unnoticed for two days, so it is not a cosmetic fix.

* Changed: `push()` returns how many jobs it added.
* Changed: `enqueue_incremental()` logs that number, and names how many were
  already waiting when any were skipped, so the log says where the difference
  went instead of leaving a gap to guess at.
* Changed: `enqueue_full()` logs its count too, which it never did.
* Changed: both return the number added rather than the number offered. No
  caller read either value, so nothing else changes.

= 1.1.15 =

Two kinds of waste in the job queue, both of which had been hiding a real fault
rather than causing one.

Found on 13 Nov 2026 while working out why the reporting P2's Campus Connect
figures were two days old. The cause turned out to be that the site has no cron
at all, which is fixed elsewhere, but the queue made it much worse and made it
much harder to see.

**Every enqueue appended blindly.** A site still waiting in the queue was queued
again the next day, and again the day after. The live queue held 81 jobs for 33
distinct sites, some of them four times over. Only the Campus Connect job was
ever protected from this, by `without_queued_duplicates()`, because that one job
is expensive enough that somebody noticed. Replaying the real queue through the
new rule takes it from 81 jobs to 38, a 53% cut, losing no distinct job.

* Added: `WCAC_Sync::new_jobs_only()`, and `push()` now uses it, so a job
  already waiting is not added twice. Identity is the whole payload with its
  keys sorted, because key order is an artefact of how a job was built. A later
  page and a read over a different window stay distinct, which they must:
  collapsing either would silently drop work. A job already mid-flight has been
  shifted out of the queue, so it can be queued again, which is correct.

**Three sites refuse their child collections, and were asked every day anyway.**
`liceo-la-paz-a-coruna`, `smktp2ska` and `ies-fernando-wirtz` answer HTTP 403 on
sessions, speakers and sponsors. Ten other Campus Connect sites answer 200, and
so do the regular WordCamps, so this is a property of the individual site and
not of Campus Connect, and it is now read from the site rather than guessed from
its URL. Nor is it the event's status: all three refusing sites are upcoming
events, but four other upcoming events serve their collections perfectly well,
so filtering on `wcpt-scheduled` would skip those four for nothing. The cost was not the nine wasted requests. It was that three log lines
per site per run had eaten 108 of the log's 200 entries, and the log is the only
place a fault like a stalled queue becomes visible at all.

* Added: a site that answers 403 on all three collections is skipped for three
  days and then tried again. 403 only: a 404 here is the documented ordinary
  case, a camp with no schedule yet or an archived camp, and backing off from
  those would skip sites that are going to have a schedule later. One collection
  answering is likewise enough to keep visiting the site.
* Added: any later success clears the mark at once, so a site that reopens is
  picked up on the next run rather than waiting out the cooldown.
* Changed: `sync_collection()` reports the status it got instead of logging its
  own warning, and `job_event_data()` logs one line per site naming what was
  missing. Three lines became one.
* Added: the skipped sites are shown in `wp wcac status` and on the settings
  screen. A site quietly dropped from the queue for three days is the same shape
  of fault as a queue nothing drains, so it says so out loud.

Nothing about the Campus Connect path, the snapshot or the Airtable write
changed.

= 1.1.14 =

The Airtable write for Campus Connect is now a setting of its own, so the rows
can stop being copied there without stopping anything else.

1.1.13 moved the dashboards off the Airtable copy: they read the snapshot this
plugin stores on the site. That left the Campus Connect Events table with no
reader at all, and this plugin still writing 177 rows into it every day.

The obvious way to stop that was to clear "Campus Connect events" on the
WordCamp Sync screen, and it would have been wrong. That switch gates the whole
job: the Central read, the snapshot, and the Airtable write together. Clearing
it stops the write, and stops the snapshot with it, so every dashboard quietly
freezes on its last reading with nothing reporting a fault. The plugin's own
CLI says as much on its way past - "this command will not reach for Central".

So the write has its own switch, under the existing one: clear it to keep
reading Central and updating the snapshot while leaving Airtable alone. It
defaults on, so upgrading changes nothing about what an install already does.

Two guards move with it. The preflight gate exists to stop a blank or
duplicated merge value creating duplicate rows in the destination; with no
destination write there is nothing to protect, so it no longer holds the run
back and no longer costs a snapshot. And a run that writes nowhere is reported
as a clean run of 0 written rows rather than as a skip or a failure, because
the report was read in full and the snapshot was written.

`wp wcac status` gains a "campus airtable write" row.

Suite 100 to 109 checks, the new ones covering the regression above: that
`campus_connect_ready()` must never consult the write switch, and that the
snapshot is written before the switch is read. Both are checked by mutation.

= 1.1.13 =

The Campus Connect reporting data no longer has to travel through Airtable.

Both halves of it already existed upstream. The event rows come from
`wordcamp-reports/v1/campus-connect-details`, which this plugin has read
directly since the `campus_connect_viewer` subrole was granted. The
coordinates, the one thing the dashboard could only get from the Airtable
`WordCamps` table, turn out to be on `wp/v2/wordcamps`, which is public: an
anonymous request returns every public Campus Connect event with
`_venue_coordinates` filled in. Airtable was in the middle only because this
plugin had no way to hand rows to a reader on the same site.

* Added: `WCAC_Mapper::campus_coords()`, which picks the Campus Connect subset
  out of the public WordCamps route. The route is ~94% regular WordCamps, so
  the subset is found by name, which is the rule the Airtable base used in a
  formula field: `IF(FIND("campus connect", LOWER({Name})), ...)`. Default-deny,
  and `is_numeric()` rather than a truth test on the coordinates, because 0 is
  a real latitude. Only lat, lng and site leave the mapper; the route also
  returns `Organizer Name` and `WordPress.org Username`.
* Added: `WCAC_Source::campus_coords()`, which pages that route anonymously.
  No credential is sent, so a lapsed report credential cannot take the map
  down with it. `search=campus connect` narrows ~1,500 events to about a
  hundred; it is a narrowing, not the rule, and `X-WP-TotalPages` is followed
  because today's result is 99 rows against a page size of 100.
* Added: `WCAC_Campus_Snapshot`, which stores the rows and the coordinates in
  one option and offers them through the `wcac_campus_connect_export` filter.
  A reader need not know this class exists and keeps working unchanged if this
  plugin is deactivated: it finds no provider and says so.
* Added: refusal rules on the snapshot, so a broken read cannot blank a
  dashboard. Under 50 rows, no coordinates at all, or either count falling
  below half the stored snapshot, and the stored one is kept. A smaller dip is
  accepted, because refusing it would serve staler data to avoid a smaller
  inaccuracy.
* Added: the snapshot is written before the Airtable write and is not gated on
  it. The rows have passed the volume guard at that point, and a third party's
  write failing is no reason to leave the dashboard a day staler.
* Added: `cc_snapshot_at`, `cc_snapshot_rows`, `cc_snapshot_coords` and
  `cc_snapshot_error` in the run state, and a Campus Connect snapshot row on
  the status screen.
* Added: `wp wcac campus-connect --snapshot` to read the stored snapshot, and
  `--coords` to read the public route without writing anything.

Nothing about the Airtable path changed. The `Campus Connect Events` table is
still written exactly as before, so this release is additive and reversible.

= 1.1.12 =

Nothing filled the sync queue on a schedule. Now something does.

`wcac_run_queue` only ever drained. The two methods that put jobs in the queue,
`enqueue_full()` and `enqueue_incremental()`, were reachable only from the admin
buttons and `wp wcac sync`. So a site nobody touched synced nothing, while its
five-minute tick ran all day over an empty queue and every status screen looked
healthy: no errors, no backlog, a recent slice time. Campus Connect sat eight
days stale that way before anyone noticed.

* Added: a daily `wcac_enqueue_daily` event that calls `enqueue_incremental()`.
  Incremental rather than full because the two differ only for WordCamps and
  Meetups; the Campus Connect report accepts no query parameters, so its job is
  the same complete re-read either way.
* Safe unattended, by the design that was already there: `enqueue_incremental()`
  appends rather than clearing, so a queue still draining is not discarded, and
  its `without_queued_duplicates()` drops a second Campus Connect job while one
  is pending. It does not clear the failure latch, which was removed from that
  path precisely because a crontab takes it.
* Fixed: the schedule repaired itself only on an admin page load. The site this
  runs on is a private P2 that can go a fortnight without one, and the event
  being repaired is the one that fills the queue, so waiting on a human visit to
  restore unattended syncing was circular. It now also repairs on WP-CLI and
  cron requests, the way the settings rewrite has since 1.1.3.
* Every sync toggle is still honoured: switching one off switches it off here.

= 1.1.11 =

Campus Connect text is decoded before it is written, so HTML entities stop
landing in Airtable.

The report HTML-encodes what it returns. "St. Xavier's University" arrives as
"St. Xavier&#039;s University" and was stored that way. WPCC-Tracker decodes on
read, so the dashboard looked correct either way, which is how the entities sat
unnoticed in the table where people actually read them.

* Fixed: `campus_text()` and `campus_url()` decode HTML entities. Decoding runs
  before the control-character strip, so an entity resolving to one is still
  caught, and before any length limit, so a truncation can never cut an entity
  in half and leave "&am" in a cell.
* Fixed: an `&amp;` in a URL's query string was stored verbatim, which takes the
  link with it.
* Side effect worth having: the write is now idempotent. An encoded value never
  matched the decoded cell beside it, so every run reported the same cells as
  changed for ever.
* Suite 34 to 44.

= 1.1.10 =

* Changed: a 403 from Central now names the `campus_connect_viewer` subrole
  alongside `view_wordcamp_reports`, in the sync's failure reason, `wp wcac
  central-check`, the access test and the Central credential screen. The
  subrole, defined by WordPress/wordcamp.org#2156, grants
  `view_campus_connect_report`, which opens the Campus Connect report route and
  nothing else, so it is the one to ask for. The readme's setup steps and 403
  answer say the same, and note that an account holding only the subrole can
  create its application password from any wordcamp.org site it can open.

= 1.1.9 =

* Fixed: `--preflight` ended with "Preflight stamped; the sync job will now run"
  whatever the toggle said. With the scheduled sync switched off that is simply
  untrue, and it is how a gate gets blamed for silence it is not causing. It now
  says which of the two it has unblocked.

= 1.1.8 =

Switching the Campus Connect sync off now stops the scheduled run without also
stopping an attended import.

While the Central credential cannot read the report, the useful posture is: no
timed runs reaching for a route that answers 403, but a manual `--from-file`
import whenever fresh figures are wanted. That was not possible before, because
one check answered two different questions.

* Fixed: `wp wcac campus-connect` gated every mode on `campus_connect_ready()`,
  which folds together a Central credential, the operator's toggle and a
  destination table. Switching the toggle off therefore refused the file import
  as well, which is the opposite of what switching it off is for. Each mode now
  requires only what it actually uses: the destination table always, and the
  credential and toggle only when the report will be read over the network.
* Fixed: `--preflight` demanded a Central credential and the toggle, although it
  reads the Airtable table and never the report.
* Changed: the status line read a flat "off", which sounded like nothing worked.
  It now says the scheduled run is off and that `--from-file` still works.

The scheduled job builders are unchanged and still gate on
`campus_connect_ready()`, so the toggle stops the cron exactly as before.

= 1.1.7 =

Campus Connect can sync from an exported report, so the data is no longer held
hostage by a permission that has not arrived.

The credential authenticates against Central but the account holds no role on
central.wordcamp.org at all, so the report route answers 403 and no code here
can change that. An operator with a browser session can still run the report
and export it, and that export is now a valid source.

* Added: `--from-file=<path>` on `wp wcac campus-connect`, accepting the tab- or
  comma-separated Campus Connect Details export with its header row. Only the
  source of the rows changes: the preflight gate, the volume and creation
  guards, the never-clobber mapper, the failure latch and the `Synced At` stamp
  all behave exactly as they do for a live read. The override lasts for the one
  command, so a later cron run can never inherit it, and it is refused with
  `--preflight`, which reads Airtable and never the report.
* Added: the export's display column names are translated back to the report's
  own keys. Three differ (`Institution Name`, `City` and `Country` against
  `Venue Name`, `_venue_city` and `_venue_country_name`), and skipping them
  would have blanked a venue, a city and a country on every row.
* Fixed: the report began spelling it "Canceled" where the Airtable choice is
  "Cancelled", which sent 14 rows down the unmapped path and left their Status
  unwritten. A spelling bridge maps the two. It is a rename only: the result
  must still be an existing Airtable choice, so it cannot be used to smuggle in
  a value the destination does not hold, and adding a second spelling to
  Airtable would have split WPCC-Tracker's grouping in two.
* Suite at 34 checks, up from 10, covering the alias, the default-deny it must
  not bypass, the header translation, and the four ways a bad export is refused
  rather than half-imported.

= 1.1.6 =

The Campus Connect rows now carry the date they were written, so the WPCC-Tracker
dashboard can report how old the underlying Central data is instead of only when
it last read Airtable.

* Added: the Campus Connect sync stamps a `Synced At` column on every row it
  writes, bringing it in line with the five older syncs. It is the one value in
  that payload written unconditionally, because it is this plugin's own stamp
  rather than a report value, so there is no hand-curated cell for it to
  overwrite. This needs the `Synced At` dateTime column on the Campus Connect
  Events table, added 7 October 2026.
* Note: `Synced At` is deliberately absent from the `--dry-run` field list. The
  sync rewrites it on every row on every run, so including it would report 142
  changed cells for ever and bury the handful that matter.

= 1.1.5 =

Recorded late: this release shipped on 3 September 2026 without a changelog
entry.

* Fixed: `wp wcac test` reported success while the Campus Connect report route
  was still refusing the credential. The default run now reports only what it
  actually proved, and the full end-to-end check moved behind `--deep`.

= 1.1.4 =

Recorded late: this release shipped on 3 September 2026 without a changelog
entry.

* Fixed: the documented WP-CLI subcommands did not exist. WP-CLI derives a
  subcommand name from the method name verbatim, so the hyphenated names given
  throughout the documentation had never been registered. `campus-connect`,
  `central-check` and `central-credential` now resolve, via `@subcommand`
  annotations.

= 1.1.3 =

A second fix pass over the 1.1.1 Campus Connect release, closing what the first
one left open. The first two are regressions the Campus Connect work introduced
into the five older syncs.

* Fixed: WP-Cron can no longer strand the queue lock for five minutes and stall
  the WordCamps, Meetups and per-camp syncs. WordPress fetches `wp-cron.php`
  over loopback HTTP, so a default cron run is a web request, and the server
  kills it on its own timeout like any other. The long lock is now taken only
  on the command line, where there really is no web request to lose. Every
  other context, that loopback cron request included, takes the same
  sixty-second lock the five original syncs have always used.
* Fixed: a stored **Source site** the plugin cannot parse is no longer wiped by
  an unrelated settings save. The field rendered empty, the empty value was
  saved back over the stored one, the screen said "Settings saved.", and every
  sync then failed with no host to read.
* Fixed: a legacy `user:pass@` source site is now rewritten out of `wp_options`
  on WP-CLI and cron runs as well as on a wp-admin load. A site nobody signs
  into kept that cleartext row indefinitely, through every backup and staging
  clone, even though every reader had already stopped using the credential part
  of it.
* Fixed: that rewrite, and the warning telling you to treat what it removed as
  exposed, now happen only when the stored value really carries userinfo in its
  authority. A trailing slash or a query string used to trigger both, so the
  log could tell you to rotate an application password that had never been
  there. A username with no password beside it now says exactly that.
* Fixed: removing a stored Central credential that the `wp-config.php`
  constants already override no longer releases a Campus Connect block. The
  credential the sync actually uses has not changed, so the failure counter
  must not be reset.
* Fixed: `wp wcac central-credential` no longer quietly writes a database
  credential that the `wp-config.php` constants override, and no longer
  confirms it by printing the constant's fingerprint. The settings screen has
  refused that since 1.1.1; the command did not.
* Fixed: `wp wcac status` reports the same Campus Connect verdict as the
  settings screen. On a site whose preflight had never passed it said `ready`
  for a job that could only skip.
* Fixed: `wp wcac campus-connect --run` counts jobs rather than slices, and
  names any job it ran that was not the Campus Connect one. A Campus Connect
  job that returns immediately, which is what it does until the preflight has
  passed, leaves enough of the budget for one more queued job to run.
* Fixed: the zero-write line is worth reading now. Cells in a chunk that failed
  to write are no longer counted as written, and a field raises a warning only
  when it wrote more zeroes than the run before it did. `Series Event` is
  legitimately 0 on nearly every event, so counting it afresh every run would
  have buried the regression this counter exists to catch; that steady state is
  an info line, and only a rise is a warning.
* One spelling, `(blank)`, on the `--statuses` table too, which 1.1.1 left
  printing `(empty)` while changing the other two surfaces.

= 1.1.2 =

Follow-up to the merge of WordPress/wordcamp.org#1963, the upstream PR that
added the `campus-connect-details` route this sync reads.

* Fixed: a Campus Connect event in **Needs Action** can now have its Status
  written. That slug (`wcpt-needs-action`) is the one status exclusive to
  Campus Connect: `WordCamp_Admin::get_post_statuses()` serves
  `get_campus_connect_statuses()` for a Campus Connect post and unsets
  `wcpt-needs-action` for every other post. The Airtable field was built from
  the WordCamp pipeline and has no such option, so the label resolved to
  `absent` and the cell was left untouched on every run: no error, no write,
  a column that never moved. Approved in code via a new
  `CAMPUS_STATUS_PREAPPROVED`, kept separate from `CAMPUS_STATUS_PRESENT` so
  that const stays a truthful snapshot of the live field.
* Documented: `CAMPUS_STATUS` maps nineteen slugs, but only the nine in
  `WordCamp_Loader::get_campus_connect_statuses()` are reachable for a Campus
  Connect event. The other ten stay deliberately, because the report queries
  `post_status => 'any'` and an event bulk-edited into a WordCamp-pipeline
  status before the Campus Connect list existed must still resolve.
* Documented: the labels in `CAMPUS_STATUS` are wcpt's global ones, which is
  correct because the route emits raw slugs and these strings are only ever
  Airtable option names. They are not what wp-admin shows for a Campus Connect
  post: `get_campus_connect_statuses()` renames four of the nine. Rebuilding
  the Airtable options from that dropdown would put four mappings outside
  `CAMPUS_STATUS_PRESENT` at once.

= 1.1.1 =

A fix pass over the 1.1.0 Campus Connect release. Four of these are
regressions the new sync introduced into the five older ones.

* Fixed: a refused **Source site** edit now says so. An `http` root was
  rejected silently while the screen still reported "Settings saved.", so the
  five original syncs went on reading the previous host. The notice is now an
  error naming the setting, and naming `WCAC_ALLOW_INSECURE_CENTRAL` as the
  supported way to point at an http staging Central.
* Fixed: `wp wcac test` exits 0 again whenever Airtable responds. A Central
  credential that no longer authenticates is now a warning, instead of failing
  a command that monitoring runs to check Airtable.
* Fixed: `wp wcac campus-connect --run` no longer drains up to fifty queued
  WordCamps, Meetups or per-camp jobs. A Campus Connect job that was already
  pending is moved to the head of the queue, so the command runs that job
  first, and says that it moved it.
* Fixed: a Campus Connect job interrupted inside a wp-admin request no longer
  holds the queue lock for five minutes and stalls the other syncs. The longer
  lock was still taken on cron requests, which 1.1.3 corrects.
* Fixed: a `user:pass@` left in the source site by a 1.0.x install is now
  stripped everywhere, not only on the Campus Connect path. It is rewritten out
  of the stored option on the next wp-admin load, and since 1.1.3 on WP-CLI and
  cron runs as well; it is no longer sent as Basic auth by the WordCamps and
  Meetups syncs nor baked into their error messages, and it is no longer
  printed by `wp wcac central-check` or rendered into the settings field.
* Fixed: log context really is redacted before it is stored now, as the FAQ
  above has claimed since 1.1.0.
* Fixed: `wp wcac central-credential` refuses to prompt on a terminal where it
  cannot prove echo is off, rather than printing the application password
  while announcing that it did not.
* Fixed: a credential saved into the database before the `wp-config.php`
  constants were added can be removed from the settings screen again. The
  constants hid that copy but left it in `wp_options`.
* Fixed: the Airtable token field now uses `autocomplete="new-password"`, so a
  browser password manager cannot drop this site's own wp-admin password into
  it and have it sent to Airtable.
* Fixed: Campus Connect writes a boolean `false` as 0 instead of dropping it,
  so `Series Event` and `Actual Attendees` can be corrected downward and not
  only upward.
* Fixed: Campus Connect refuses a calendar-invalid date such as `2026-02-30`
  and counts it as unparsed, instead of letting Airtable roll it forward onto
  a curated cell as a plausible wrong day.
* New: a run that writes a zero, or the string "0", now reports it in the log
  with a count per field. It is the one write that can flatten a curated
  column without anything failing.
* Fixed: a chunk that fails on every run now escalates. Ten rows failing while
  the rest succeed used to reset the failure counter, so the block never
  latched and the screen kept showing an unrelated stale error.
* Fixed: skipping a run because the preflight has not passed is a
  configuration gate, not a run failure. It no longer advances the error
  counter, and it now writes the reason and the command that clears it.
* Fixed: the settings screen shows whether the Campus Connect preflight has
  passed, and stops offering the sync button until it has. `wp wcac status`
  went on reporting the job as ready until 1.1.3.
* Fixed: saving the Central credential form without changing anything no
  longer releases a Campus Connect block. Saving releases it only when the
  stored credential actually differs. Removing a stored copy that the
  `wp-config.php` constants already override still released it; 1.1.3 closes
  that.
* Fixed: **Sync Campus Connect now** no longer reports a fresh job when one
  was already pending.
* `Organizer Name` is no longer a documented required key of the report.
  Nothing maps it, so its absence warned about a column that does not exist in
  the destination table.
* One spelling, `(blank)`, for a blank status in the `--dry-run` gap tables
  and in the gap counts the settings screen renders. The `--statuses` table
  went on printing `(empty)` until 1.1.3.

= 1.1.0 =
* New: Campus Connect events, read from Central's authenticated
  `wordcamp-reports/v1/campus-connect-details` report and upserted into the
  Campus Connect Events table on `WordCamp ID`.
* The Campus Connect mapper emits a field only where the report has a usable
  value, so it cannot overwrite a hand-curated cell with a blank, a coerced
  zero, or a date it failed to parse. Unparsed values are counted and logged
  instead of written.
* A `Status` option is written only when it already exists in the Airtable
  field or has been approved, by exact label, on the settings screen.
* Guards against writing a worse data set: the sync refuses a report that
  returned nothing, refuses one that has grown implausibly, requires a
  preflight proving the merge column is present and unique, and reports when
  the report's own key set changes.
* New commands: `wp wcac campus-connect` (`--statuses`, `--preflight`,
  `--dry-run`, `--run`), `wp wcac central-check` and
  `wp wcac central-credential`.
* The Central credential can live in `wp-config.php` as `WCAC_CENTRAL_USER`
  and `WCAC_CENTRAL_APP_PASSWORD`, keeping it out of the database entirely.
  It has its own admin form, is never rendered back to the browser, and can be
  removed again from the screen or with `--forget`.
* The source site must now be https, and any `user:pass@` in it is stripped,
  because the Campus Connect request attaches an `Authorization` header to
  that host and the request URL appears in error messages. A local development
  site can define `WCAC_ALLOW_INSECURE_CENTRAL` to allow http; do not do that
  anywhere a real credential is used.
* Log context is redacted before it is stored, so nothing credential-shaped
  reaches `wp_options` or a database dump.
* Corrected the documentation above: the `wordcamp-reports/v1` namespace does
  exist on Central, and the report route answers 401 rather than 404.
* Corrected the documentation above: the cron only drains the queue, it never
  fills it, so the connector does not keep itself current unattended.

Known follow-up, deliberately not in this release: the Airtable token is still
stored through `sanitize_text_field()`, which can silently mutate a pasted
token. Fixing it touches the path all five original syncs run on.

= 1.0.0 =
* Initial release: WordCamps, Meetups, Sessions, Speakers and Sponsors synced
  to Airtable via upsert, with a time-budgeted background queue, an admin
  status screen with a rolling log, and WP-CLI commands.
