=== WPCC-Tracker ===
Contributors: gomp
Tags: campus connect, wordpress, education, events, statistics
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress Campus Connect programme data rendered as native blocks.

== Description ==

Six standalone blocks plus a combined one, covering scale, regions, a world map,
a timeline, the organiser pipeline and an event list. The figures come from the
Campus Connect Details report on WordCamp Central, read by the Campus Connect
Central Feed plugin and stored on this site. This plugin reads that snapshot.

= Shortcode =

Use `[wpcc_tracker]` to render the combined view - every section in order,
followed by the provenance line - in a classic editor, a widget, or a theme
template. It takes no attributes and is identical to the "WPCC-Tracker (full)"
block. For a single section, use that section's own block.

= The screen =

The plugin adds a top-level **WPCC-Tracker** menu in wp-admin (requires the
`manage_options` capability). There is nothing to configure: it shows whether a
snapshot is on offer and how big it is, a "Sync now" button with a live progress
bar, when Central was last read, when this plugin last rebuilt from it, the last
sync error if any, the current headline totals, and a report of any event
countries that could not be matched to one of the five reporting regions. Until
the first successful sync the blocks render bundled seed data.

== Changelog ==

= 2.0.0 =

The Airtable source is gone. Nothing writes to that base any more: the plugin
that filled it now reads WordCamp Central and stores the result on this site, so
a second source could only go stale without saying so.

With one source and no token, there is nothing left to configure. The settings
registration and the save form go with the fields, and a one-time upgrade
deletes the stored `wpcct_settings` option on first load after the update. That
option held any Airtable personal access token ever saved through the old form,
and nothing reads it any more: leaving it would mean a credential sitting in the
database with no screen left that could show or clear it.

An install that still had "airtable" stored as its source would have stopped
rebuilding when the snapshot changed, because the guard on that signal compared
the stored value against the connector; the value is no longer read at all.

The two age rows on the screen are now "Central last read" and "Dashboard
rebuilt". They were "Central to Airtable" and "Airtable to dashboard".

= 1.3.0 =

The figures now refresh when the snapshot does, instead of waiting for the next
daily run.

The connector reads WordCamp Central and stores a snapshot; this plugin read
that snapshot once a day. On a site whose cron only runs when something asks it
to, those two can be most of a day apart, and on 13 Nov 2026 they were: a
snapshot read from Central at 07:16 would not have reached the dashboard until
22:32.

* Added: this plugin listens for `wcac_campus_snapshot_updated`, which the
  connector fires once it has accepted and stored a snapshot, and rebuilds in
  the same request. On the connector source that costs no HTTP at all: it reads
  a filter and normalises 180-odd rows.
* Added: the handler ignores the signal on the Airtable source. Rebuilding from
  Airtable inside the connector's own request would mean a pile of third-party
  HTTP nobody asked for, on a path that has its own schedule.
* Unchanged: the daily schedule. It is now a backstop rather than the only way
  figures ever refresh.

Rebuilding inline rather than scheduling a run for "now" is deliberate. A single
event would wait for the next time cron is asked to run, which on this site is
the problem being solved rather than the solution.

The action's name is a contract between two plugins that cannot see each other's
code, so both sides assert the literal in their own suite. A rename that slipped
through would stop the dashboard updating and report nothing, which is the exact
failure mode this line of work keeps meeting.

= 1.2.0 =

The figures can now come straight from WordCamp Central, with no Airtable in
the path.

Nothing this plugin publishes was ever Airtable's own knowledge. The event rows
come from a report on Central, and the coordinates, the one thing that could
only be read from the Airtable `WordCamps` table, turn out to be on
`wp/v2/wordcamps`, which is public. Airtable was in the middle because this
plugin had no way to be handed the rows by something on the same site.
wordcamp-airtable-connector 1.1.13 offers them through a filter, and this
release can read it.

* Added: a source choice on the settings screen. 'A connector on this site'
  asks for a snapshot through the `wcac_campus_connect_export` filter; 'The
  Airtable base' is the original path, unchanged, and remains the only one that
  can see the hand-curated columns in the base.
* Added: `WPCCT_Normalize::from_snapshot()`, the gate between a payload this
  plugin did not build and the rows it publishes. It refuses a missing
  provider, a malformed payload, an empty row list, an empty coordinate map,
  and rows missing the `ID` or `Status` column, naming which one in each case.
  Rows are passed through untouched: the provider owns the mapping, and that is
  where a wcpt status slug became the label bucketed here.
* Added: the row floor is now `MIN_ROWS` and applies to both sources, so
  neither path can be the lenient one.
* Added: `source_via` in the stored blob, so the provenance line describes the
  data in front of it rather than the path the next sync would take. A blob
  built before this release carries no source, really did come through
  Airtable, and keeps the old wording until the next sync replaces it.
* Changed: the provenance line says 'WordCamp Central' rather than 'WordCamp
  Central via Airtable' when the figures came through the connector, because
  naming a system that was not in the path is the kind of small lie this line
  exists to avoid.
* Changed: the Airtable reader is now `read_from_airtable()` and the sync
  chooses between it and `read_from_connector()`. Both return the same shape,
  and every refusal still goes through `fail()`, which keeps the published
  blob and releases the run lock.
* Changed: the 'normalised result is empty' refusal names the source it
  actually read.

Defaults to the Airtable source, deliberately: an upgrade must not switch a
live dashboard's source before anyone has confirmed a snapshot exists.

= 1.1.2 =

The totals route is kept out of Batcache too.

1.1.1 fixed the edge cache, which honours `no-store`. Batcache, the page cache
in `advanced-cache.php`, does not: it stores any signed-out GET keyed on the URL
alone, so a signed-out 401 was still handed to the next request carrying the
token. Only a URL nobody had asked for before got a 200.

* Fixed: every answer under `wpcct/v1` calls `batcache_cancel()` where the host
  has it, beside the `no-store` header.

= 1.1.1 =

Refusals from the totals route are no longer cached.

The host's edge cache keys on the URL and ignores the `X-WPCCT-Token` header.
1.1.0 marked only the 200 as `no-store`, so the 401 a signed-out request got
was cached for five minutes and served to the next request, token or not. The
first live run met exactly that.

* Fixed: every answer under `wpcct/v1`, the 401 and the 503 included, is
  `Cache-Control: no-store, private`, set as the response leaves the REST
  server, which is the only place the permission check's refusal passes.
* Unchanged: a 200 was never cached; checked on the live site with the same URL
  fetched with the token and then without it.

= 1.1.0 =

A read-only REST route for the headline totals, so the job that copies them
onto the dotorg P2 page no longer needs an SSH key and can run off the owner's
Mac.

* Added: `GET /wp-json/wpcct/v1/totals`. It returns the same keys the SSH
  reading printed (completed, completed_this_year, scheduled, planning,
  attendees, institutions, countries, year, as_of, source_synced,
  unmapped_statuses), so nothing downstream changes. A site with no synced
  figures answers 503 rather than a row of zeros.
* Access: a signed-in user who can read the site, or the token in an
  `X-WPCCT-Token` header. Application passwords are not available on this host,
  so the route carries its own credential. Only the token's sha256 is stored,
  it opens this route and no other, and it never goes in a URL.
* Added: `wp wpcct api-token create|revoke|status`. `create` prints the token
  once.
* The response is `Cache-Control: no-store, private`: the planning figure counts
  applications Central does not publish.
* Uninstall now removes the token hash too.
* Added: tests for the payload and the token check. Suite 162 to 177.

= 1.0.5 =

`Needs Action` now counts as in planning. It is the one status a Campus Connect
event can hold that this plugin did not recognise.

A Campus Connect event can hold nine statuses. The bucket map carried eight of
them and was missing `Needs Action`, which is the only one **exclusive** to
Campus Connect: WordCamp Central unsets it for every other post type. So the map
knew every status Campus Connect borrows from the WordCamp pipeline and not the
one that is its own, and an event sitting in it fell to the excluded bucket and
appeared in no headline figure.

* Fixed: `Needs Action` is mapped to the planning bucket. On the live data that
  moves one event out of nowhere and into "in setup and planning".
* Found by `unmapped_statuses`, added in 1.0.3 for exactly this, which reported
  it on real data eight days later.
* Added: a test that all nine statuses a Campus Connect event can hold resolve,
  so the next missing one fails a test rather than waiting to be noticed. Suite
  151 to 162.

= 1.0.4 =

The bundled seed no longer carries events Central does not publish.

`data/seed.json` ships inside the plugin zip, and the source is now mirrored to
a public repository. It had been built from the whole report, so it held 44
applications still in progress, naming the institution and city behind events
that were declined, cancelled or still being vetted.
`WordCamp_Loader::get_public_post_statuses()` is `['wcpt-scheduled',
'wcpt-closed']`, which is the very reason this plugin exists, and shipping the
rest published exactly what Central withholds.

* Fixed: the seed is built from Closed and Scheduled rows only. Rebuilt from the
  2026-10-07 export: 85 events of 165, with 80 withheld.
* Changed: the seed's planning figure therefore reads 0 until the first real
  sync. That is the honest default for a number this file may not carry, and it
  corrects itself the moment the plugin syncs.
* Changed: `bin/build-seed.php` applies the filter itself rather than leaving it
  to whoever runs it, and says how many rows it withheld and why.

No change to any synced figure. This is the bundled fallback only.

= 1.0.3 =

A Status the bucket map does not recognise is now reported, the way an unmapped
country always has been.

The map's fallback is the excluded bucket, so an unknown Status quietly lands in
no headline figure at all. That is the right direction, because guessing would
be worse, but it was silent. The upstream report renamed "Cancelled" to
"Canceled" between two pulls and nothing announced it. The totals happened to be
unaffected, both spellings belonging in the excluded bucket anyway. Had it been
a planning stage, the planning figure would simply have been short, with nothing
to explain it.

* Added: `unmapped_statuses` in the data blob, and an "Unrecognised statuses"
  table on the settings screen beside the unmapped-countries one. Cancelled and
  Declined are known exclusions and are not listed.
* Added: `WPCCT_Normalize::is_known_status()`, which answers what
  `status_bucket()` cannot, since its fallback makes an unknown value and a
  deliberate exclusion indistinguishable.
* Changed: the bucket map moved to `WPCCT_Normalize::status_map()` so the
  bucketer and the reporter read exactly the same filtered map and cannot
  disagree. The `wpcct_status_buckets` filter is unchanged.
* Nothing is re-bucketed. The surface reports; every total is what it was.
* Added: a second frozen export, `campus-connect-details-2026-10-07.tsv`, with
  assertions pinning the drift between the two. Suite 114 to 151.

= 1.0.2 =

The provenance line now reports how old the Campus Connect data actually is,
rather than when this plugin last read Airtable.

Those are two different hops. WordCamp Central is written to Airtable by the
WordCamp Airtable Connector plugin; this plugin then reads Airtable. Only the
first says anything about the age of the figures, and the footer was reporting
the second. On a dashboard whose Central data had not been refreshed for six
weeks, the footer read "synced yesterday".

* Fixed: the footer reads the newest `Synced At` value on the Airtable rows,
  which the connector stamps whenever it writes from Central, and applies the
  14-day staleness warning to that date instead of to this plugin's own run.
* Fixed: when no row carries a sync stamp, Central has never been read
  successfully. The footer says so plainly and gives the date the rows were
  first loaded, instead of falling back to this plugin's run date and implying
  the figures are current.
* Fixed: a blob with no source dates at all now reads "age of source data
  unknown". It corrects itself on the next sync, and it never borrows a date
  that would overstate freshness.
* Added: the settings screen lists both hops separately, labelled, since the
  front end deliberately shows only the one that matters to a reader.
* Added: 21 assertions covering the provenance branches and the blob plumbing,
  bringing the suite to 114.

= 1.0.1 =
* Replace every em dash with a plain hyphen in the plugin headers, block descriptions, admin notices, front-end strings and code comments.

= 1.0.0 =
* Initial release.
