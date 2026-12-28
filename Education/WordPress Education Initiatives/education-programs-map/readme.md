# Education Programs Map

Contributors: Maciej Pilarski
Tags: map, education, meetup, wpcc, wpcredits
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 2.5.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Displays a world map with city-level markers for WPCC, WPCredits, and Student Club activity, with a Dashboard settings section for managing institutions.

## Description

Implements https://github.com/WordPress/wordpress.org/issues/584.

This plugin adds an "Education Programs Map" section to the WordPress Dashboard where an administrator can add, edit, and delete institutions (name, city, country, coordinates, one or more programs, and event count) for WordPress Campus Connect (WPCC), WPCredits, and Student Club activity — an institution can take part in any combination of programs, not just one. Coordinates can be set by clicking on an interactive map instead of typing them by hand. Additional program types beyond the built-in three can be added from the Programs screen. Institutions can also link out to their own WPCC and Student Club pages.

Use the `[education_programs_map]` shortcode, or the "Education Programs Map" block in the block editor, on any page or post to display a world map with city-level markers sized by event count, filterable by program, styled to match the existing Meetup map on events.wordpress.org.

The map's on-page size (width and height) can be set once for the whole site under Dashboard > Education Programs Map > Settings, or overridden per shortcode/block instance.

### Shortcode

```
[education_programs_map]
```

Optional attributes:

- `program` — pre-filter the map to one of `wpcc`, `wpcredits`, or `student_club`.
- `height` — CSS height of the map container (defaults to the value set in Education Programs Map > Settings, e.g. `520px`).
- `width` — CSS width of the map container (defaults to the value set in Education Programs Map > Settings, e.g. `100%`).

### Block

Search for "Education Programs Map" in the block inserter to add the map without typing shortcode syntax. The block's sidebar (Settings panel) exposes the same `program`, `height`, and `width` options as the shortcode, with a live preview in the editor.

### Airtable Sync

Dashboard > Education Programs Map > Airtable Sync has an independent connection for each institutions-based program that reads Airtable (Student Club), since each can live in a completely different Airtable base. WordPress Campus Connect is not among them - it is imported from the events table by the Campus Connect Events connection described below. For each, configure a Personal Access Token (needs `data.records:read` on that base), the base ID, the institutions table name, and the linked table used for country names, then click that program's "Sync Now" - or check "Automatically sync every 7 days" to have it run on its own via WP-Cron. Each institution is matched to its Airtable record, so re-running a sync updates existing entries rather than duplicating them, and only ever affects institutions belonging to that program. Coordinates are looked up automatically from the institution's city and country via the Photon geocoding service (OpenStreetMap data).

### Education Directory Feed

WPCredits reads its institutions from the Education Directory feed, a public address that lists the program's confirmed schools: `https://wordpresseducation.org/wp-json/wpcpm/v1/partner-places`. It needs no token. On the Airtable Sync screen WPCredits has one field for it, "Education Directory Feed", and the address must start with `https://`.

A sync adds each school the feed lists, updates the ones it already has, and hides the ones the feed no longer lists. A school is matched by the key the feed gives it. A school with no such key yet is matched by its name to an institution an earlier sync made, so it never gets a second marker. Institutions added by hand are not touched. Coordinates come from the feed, and a school without them is looked up from its city and country. If the feed cannot be read, or lists no schools, the sync changes nothing, hides nothing, and says so.

### Campus Connect Events

The same screen has one further connection, "Campus Connect Events," which works differently from the two above: instead of an institutions table, it reads the WordCamp Central events table synced into Airtable (the `WordCamps` table), narrowed to Campus Connect by the `{Event Type}='Campus Connect'` filter formula, since that table also holds regular WordCamps. Configure a token, base ID, and table name, then click "Sync Events Now," or enable auto-sync to have it run alongside the others on the same weekly schedule.

Imported events become markers tagged with the WPCC program, so they appear under the map's WPCC filter. **This is the only source that feeds WPCC.** **Events are grouped by city**: a city that has hosted several Campus Connect events becomes one marker whose popup lists each event with its venue, date, and a link to its site, rather than several overlapping markers. Events whose record has no city each become their own marker, named after their venue. This sync needs no geocoding — the source records already carry coordinates — so it runs in a single pass.

Institutions whose Airtable record no longer matches the filter (e.g. it's no longer "Confirmed," or was deleted) are hidden from the public map rather than deleted — they stay visible in the admin's "All Institutions" list (marked with a "Hidden" badge) and automatically reappear on the map if the record matches again on a later sync. Any institution's visibility can also be toggled by hand from its edit screen.

## Installation

1. Upload the `education-programs-map` folder to `/wp-content/plugins/`.
2. Activate the plugin through the "Plugins" screen in WordPress.
3. Go to Dashboard > Education Programs Map > Add New to add your first institution.
4. Add `[education_programs_map]` to any page to display the map.

## Changelog

### 2.5.4

- WPCredits institutions now come from the Education Directory feed, a public
  address that needs no token, instead of Airtable. The first sync takes over
  the institutions the Airtable sync made, by name, so no school gets a second
  marker. Schools the feed no longer lists are hidden, and institutions added
  by hand are not touched. A feed that cannot be read, or lists no schools,
  changes nothing and hides nothing. Student Club still syncs from Airtable.
- A school from the feed that the database cannot save is listed as skipped, not
  counted as a marker, and a name longer than its column is shortened to fit.

### 2.5.3

- Fixed the Airtable sync hiding institutions it could not update. A record that
  still matched the filter, but had no coordinates from the geocoder on that run
  (a timeout or rate limit is enough) or was missing its name or city, had its
  marker removed from the map. It now stays as it was and is listed under
  "Skipped".

### 2.5.2

- Code tidy-up to the WordPress coding standards: doc comments, spacing and
  comparison order. Nothing changes on the map or in the settings.

### 2.5.1

- The Campus Connect requests to central.wordcamp.org now name the client
  (`Education Programs Map/<version>; <site URL>`) instead of sending
  WordPress's default `WordPress/<version>; <site URL>` agent. Central closes
  the connection on the default one, and because it does so inside the TLS
  session the failure arrives as `cURL error 56: OpenSSL SSL_read ...
  unexpected eof` rather than an HTTP status, which makes it look like a
  network fault rather than a refusal. The Central source could not sync at
  all on some hosts because of it. The sibling plugin
  wordcamp-airtable-connector has always named itself this way, which is why
  its reads of the same route kept working.

### 2.5.0

- The Campus Connect Events connection can now read central.wordcamp.org
  directly instead of the Airtable table synced from it. The route it reads,
  `wp/v2/wordcamps`, is public: an anonymous request returns every public
  Campus Connect event with its venue coordinates already filled in, so this
  source needs no token and no base ID. It is the original of what the Airtable
  table is a copy of, so it can never be behind it.
- Pick the source on the Airtable Sync screen. It defaults to the Airtable copy,
  so an upgrade does not repoint a live map on its own, and the Airtable path is
  unchanged and stays as the fallback and as the only path that can see anything
  hand-edited in that table.
- Central is read anonymously on purpose, and the Campus Connect subset is
  picked out by name, which is the rule the Airtable base used in a formula
  field: `IF(FIND("campus connect", LOWER({Name})), ...)`. Default-deny, so an
  event this does not recognise is left off the map rather than guessed onto it.
- Coordinates are checked with `is_numeric()` rather than a truth test, because
  0 is a real latitude: Kampala is at 0.3 and Quito at -0.2. A non-numeric value
  is skipped rather than cast to 0.0, which would put a marker in the Gulf of
  Guinea.
- Central stores its dates as unix timestamps in fields named
  `Start Date (YYYY-mm-dd)`, so they are converted to `Y-m-d`; a value that is
  already a date is left alone, and an absent one stays empty rather than
  becoming 1 January 1970.
- One-off consequence of switching: events with no venue city are keyed by their
  own event ID, which changes from an Airtable record ID to a WordCamp ID. Those
  markers are recreated once under the new key and the old rows are hidden, not
  deleted. Every marker that has a city keeps its row.
- Added a test suite (`php tests/run-tests.php`), bare PHP with no WordPress, so
  the translation from a Central payload to a map marker is checked from a clean
  checkout.

### 2.4.0

- Map markers are now coloured per program instead of all being the same blue, using the WordPress Education Initiatives theme palette: WPCC keeps the WordPress blue (`#3858e9`), WPCredits is purple (`#8a54d6`), and Student Club is green (`#1a9e78`). Custom programs added on the Programs screen are assigned the remaining palette colours in order, so each keeps a stable colour.
- The filter bar doubles as the map's legend: each program's button carries a dot in that program's colour, and the selected button fills with its own colour rather than a fixed blue. A marker's popup heading matches its marker.
- An institution belonging to more than one program takes the colour of the program the map is currently filtered by; with no filter applied it takes the colour of the first program it belongs to.

### 2.3.0

- Removed the per-program WPCC connection from the Airtable Sync screen. Campus Connect activity now comes solely from the Campus Connect Events connection, which reads the events table rather than an institutions table, so there is one source per program again. The retired connection's stored settings (including its Airtable token) are deleted automatically on upgrade; any institutions it had already imported are left alone and can still be edited or deleted by hand.
- Fixed markers being silently dropped when a venue name is too long for the name column — one Campus Connect event names eleven schools in a single 255-character field, which made its insert fail. Over-long names, cities, countries, and URLs are now clipped to fit. The clip is measured in bytes rather than characters, because the institutions table can be latin1, where a `VARCHAR(191)` holds 191 bytes and 191 characters of text containing curly quotes would still be rejected.
- Fixed the sync reporting more markers than it actually created: it counted every row it attempted, without checking whether the database accepted it. Rows that fail to save are now reported under "Skipped" instead of being counted as created.

### 2.2.0

- Add a fourth "Campus Connect Events" connection to the Airtable Sync screen, which reads the WordCamp Central events table (the one synced from `central.wordcamp.org`) and turns WordPress Campus Connect events into map markers tagged with the existing WPCC program. It defaults to the `WordCamps` table filtered by `{Event Type}='Campus Connect'`, since that table also holds regular WordCamps.
- Events are grouped by city, so a city that has hosted several Campus Connect events becomes a single marker whose popup lists each event with its venue, date, and a link to its site — Ajmer, for example, becomes one marker covering three events at three different colleges. Events whose record has no city each become their own marker, named after their venue.
- This sync never calls the geocoder: the source records already carry latitude and longitude, so it imports in one pass with no per-record rate-limit delay and no "could not determine coordinates" skips.
- Fixed a data-safety issue that this second WPCC-tagged source would otherwise have exposed: hiding records that fall out of a sync's filter is now scoped to the sync that imported them, not just to the program. Previously two sources feeding the same program would each hide everything the other had just imported. Institutions imported by earlier versions are tagged as belonging to the per-program sync automatically on upgrade.
- The map popup no longer prints a leading comma for a marker that has a country but no city, and no longer repeats the newest event's link as a separate "WPCC site" line when the event list is already shown.

### 2.1.1

- The map popup no longer shows "0 events" for an institution with no recorded events — that line is now omitted entirely when the event count is zero.

### 2.1.0

- Map colors, marker style, and popup styling now match the education-credits-dashboard plugin's palette (mapped from the Educational Initiatives/Education Hub FSE theme): the same primary blue for markers, filter buttons, and popup headings, matching borders/shadows/border-radius/system font, and a solid blue marker with a white ring in place of the previous translucent circle.
- Switched the map's base tiles from the default OpenStreetMap style (blue water, tan land) to the same light CARTO "Positron" basemap the credits dashboard's map uses, so the map itself — not just the markers and UI chrome — matches.

### 2.0.0

- Renamed the plugin from "WP Education Map" to "Education Programs Map." This is a full technical rename: plugin folder and file names, the PHP class/constant prefix (`WEIM_` → `EPM_`), the shortcode (`[wp_education_map]` → `[education_programs_map]`), the Gutenberg block (`weim/education-map` → `epm/education-programs-map`), script/style handles, the text domain, and the database table and option names all changed.
- Sites upgrading from "WP Education Map" migrate automatically the first time this version runs: the institutions table is renamed in place (all rows and indexes preserved, nothing re-imported), and the Programs/Settings/Airtable Sync options are carried over. The old plugin should be deactivated and this one activated in its place; any page using the old `[wp_education_map]` shortcode or the old block will need to be updated to the new shortcode/block.

### 1.8.0

- Airtable Sync is now three independent connections, one per program (WPCC, WPCredits, Student Club), each with its own token, base ID, table names, filter formula, and auto-sync toggle — since each program's institutions can live in a completely different Airtable base. Settings from 1.6.0/1.7.0's single shared connection are not migrated; each program's connection needs to be (re)configured.
- Fixed a cross-program data-safety issue: hiding institutions that fall out of a sync's filter is now scoped to the program being synced, so running one program's sync can never affect another program's institutions.

### 1.7.0

- Institutions synced from Airtable that no longer match the sync filter (e.g. their "Current Stage" changed away from "Confirmed," or the record was deleted) are now automatically hidden from the public map instead of staying visible forever. They remain manageable from the admin list (flagged with a "Hidden" badge) and reappear automatically if they match again on a later sync. A "Visible on Map" checkbox on the institution edit screen allows manual overrides too.
- Add an "Automatically sync every 7 days" option to Airtable Sync settings, using WP-Cron; the admin screen shows the next scheduled run and the outcome (and trigger — manual or automatic) of the last sync.

### 1.6.0

- Add an Airtable Sync screen (Dashboard > Education Programs Map > Airtable Sync) to import institutions from an Airtable base, matched and updated by Airtable record ID on repeat syncs rather than duplicated.
- Institutions imported from Airtable are automatically geocoded (city + country → coordinates) via the Photon geocoding service.

### 1.5.0

- Institutions can now belong to multiple programs at once (e.g. both WPCC and Student Club), instead of exactly one. The Add New / Edit screen now uses checkboxes instead of a single dropdown, and the map's per-program filtering and popups account for institutions with more than one program.
- Add optional "WPCC Site" and "Student Club Site" link fields to institutions, shown in the map popup alongside the existing generic Website link.
- Existing installs are migrated automatically: the old single-value `program` column's data is copied into the new multi-value `programs` column the first time the updated plugin runs.

### 1.4.1

- Fix: the "Education Map" block's `edit()` implementation never called `useBlockProps()`, so Gutenberg had no wrapper element to attach the block's selection outline, toolbar, or preview to — inserting the block showed nothing at all. Added the missing `useBlockProps()` wrapper, a visible min-height so the block always has a footprint in the canvas, and a fallback notice if the preview component itself fails to load.

### 1.4.0

- Add an "Education Map" Gutenberg block (`epm/education-programs-map`) as a wrapper around the `[education_programs_map]` shortcode, so editors can insert the map from the block inserter instead of typing shortcode syntax. The block's sidebar exposes the same program/height/width options, with a live server-rendered preview in the editor.

### 1.3.0

- Pass WordPress-Extra coding standards cleanly (0 errors, 0 warnings): fixed unescaped output, unsanitized `$_POST` reads, formatting/alignment, and pre/post-increment style.
- Pass WordPressVIPMinimum with 0 errors; the only remaining warnings are "direct DB query without object caching," expected for a plugin with its own custom table.

### 1.2.2

- Fix: the map's REST URL and program list were passed to the browser via `wp_localize_script()`, which some hosts' JS-deferral/optimization features strip from the page, leaving the map with no data and no markers. This data now travels as `data-*` attributes on the map container itself, which is more resilient to that kind of output manipulation.

### 1.2.1

- Harden the REST API response by re-validating the `website` field with `esc_url_raw()` before output.

### 1.2.0

- Add a Programs screen (Dashboard > Education Map > Programs) to add or delete custom program types, in addition to the built-in WPCC, WPCredits, and Student Club.
- Add an interactive map picker to the Add New / Edit Institution screen — click or drag a marker to set coordinates instead of typing them by hand.

### 1.1.0

- Add a Settings screen (Dashboard > Education Programs Map > Settings) to control the map's width and height site-wide, with per-shortcode overrides.

### 1.0.0

- Initial release: Dashboard CRUD for institutions, REST endpoint, and frontend map shortcode.
