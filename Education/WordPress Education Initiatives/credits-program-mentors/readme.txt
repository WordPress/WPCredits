=== Credits Program Mentors ===
Contributors: gomp
Tags: mentors, airtable, directory, shortcode, block
Requires at least: 6.3
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.7.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display a filterable directory of mentors from an Airtable base, with WordPress.org profile photos and a Sponsored badge.

== Description ==

Credits Program Mentors turns an Airtable table of mentors into a clean, filterable
directory on your site. It pulls records through Airtable's official REST API,
caches them for speed, and renders them as a responsive card grid or a table via
the `[credits_program_mentors]` shortcode or the bundled block.

= Features =

* **Shortcode and block** — `[credits_program_mentors]`, or the "Credits Program Mentors"
  block with a live preview and sidebar controls.
* **Card grid or table** layout, with the detail fields aligned across cards.
* **Active mentors only** — shows mentors whose Airtable `Status` is `Active`.
* **Sponsored badge** — mentors with a value in `Sponsor Company Name` get a
  small "Sponsored" badge.
* **Profile photos** — each mentor's WordPress.org profile avatar, loaded
  directly in the visitor's browser via WordPress.org's official avatar redirect.
* **Front-end filters** — visitors can narrow the list by Sponsorship, Language,
  and Country, entirely in the browser (works on cached pages).
* **Optional country map** — an interactive Leaflet map showing where mentors
  are based, with a marker per country sized by mentor count; enable or disable
  it from the plugin settings. Visitors can zoom and pan, and click a country to
  filter the list. Styled to match the Education Programs Map plugin.
* **Caching** — Airtable records are stored in transients; a "Refresh data"
  button and a configurable cache lifetime are provided.
* **Privacy-aware, escaped output, and translation-ready.**

= Configuration =

Records are requested with Airtable's `cellFormat=string`, so single-selects,
multi-selects, linked records, and URL fields all render cleanly. The Base ID,
Table ID, optional View, cache lifetime, and country map are all configurable
from the **Credits Program Mentors** menu in the admin sidebar.

The optional country map is a Leaflet map with an OpenStreetMap basemap,
matching the Education Programs Map plugin. Country names and marker positions
come from public-domain Natural Earth data (https://www.naturalearthdata.com/)
bundled with the plugin; only the basemap tiles are loaded at runtime (see
External services).

== External services ==

This plugin connects to the following third-party services. It only does so with
data you configure; it does not transmit personal data about your site visitors
beyond what any embedded remote image would.

**1. Airtable API (api.airtable.com)**
Not contacted at all while the directory reads the site's own list of mentors
(see the "Mentor source" setting). Otherwise it is used to fetch the mentor
records that the plugin displays. When a page with the
shortcode/block is rendered (and periodically in the background), the plugin
sends a request to Airtable containing your configured Base ID, Table ID,
optional View, and your Airtable Personal Access Token (as a Bearer credential
for authentication). No site-visitor data is sent.
Airtable: https://airtable.com/ — Terms: https://www.airtable.com/company/tos — Privacy: https://www.airtable.com/company/privacy

**2. WordPress.org avatar redirect (wordpress.org)**
Used to display each mentor's profile photo. The plugin outputs an `<img>` whose
source is WordPress.org's official avatar redirect,
`https://wordpress.org/grav-redirect.php?user=USERNAME`, which redirects to that
user's Gravatar. The image is requested by the visitor's browser, so the
visitor's IP address and user agent are sent to WordPress.org (and to Gravatar,
below) when the image loads. The mentor's public WordPress.org username, taken
from your Airtable data, appears in the URL. Photos can be disabled with
`photos="no"`.
WordPress.org: https://wordpress.org/ — Privacy: https://wordpress.org/about/privacy/

**3. Gravatar (secure.gravatar.com)**
The avatar redirect above resolves to a Gravatar image, which the visitor's
browser loads directly from Gravatar (operated by Automattic). Mentors without a
Gravatar get a generated identicon.
Gravatar: https://gravatar.com/ — Privacy: https://automattic.com/privacy/

**4. OpenStreetMap basemap tiles (tile.openstreetmap.org)**
When the optional country map is enabled, the visitor's browser loads map tiles
from OpenStreetMap's standard basemap. This sends the visitor's IP address and
the requested tile coordinates to the OpenStreetMap Foundation as the map
renders. The map can be turned off in the plugin settings.
OpenStreetMap: https://www.openstreetmap.org/ - Tile usage policy: https://operations.osmfoundation.org/policies/tiles/ - Privacy: https://wiki.osmfoundation.org/wiki/Privacy_Policy - Copyright: https://www.openstreetmap.org/copyright

== Installation ==

1. Upload the `credits-program-mentors` folder to `/wp-content/plugins/`, or install
   the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** screen.
3. Open the **Credits Program Mentors** menu in the admin sidebar.
4. Create a read-only **Personal Access Token** at
   https://airtable.com/create/tokens with the `data.records:read` scope and
   access to your base, and paste it in. Set your Base ID and Table ID (the
   Sponsored mentors base IDs are pre-filled as a default).
5. Add `[credits_program_mentors]` to a page or post — or insert the
   **Credits Program Mentors** block.

== Frequently Asked Questions ==

= Do I need an Airtable account and token? =

Yes. The plugin uses Airtable's official REST API, which always requires a
Personal Access Token — even for a base that is shared publicly. Use a
read-only token scoped to `data.records:read`.

= What data leaves my site? =

See the "External services" section above. In short: your configured Airtable
IDs and token go to Airtable (server-side); and mentor avatar images are loaded
by the visitor's browser from WordPress.org's avatar redirect, which resolves to
Gravatar.

= Which mentors are displayed? =

Mentors whose Airtable `Status` field equals `Active`. Mentors that also have a
`Sponsor Company Name` are marked with a "Sponsored" badge.

= Where do the profile photos come from? =

Each photo is the mentor's WordPress.org profile avatar. The plugin points the
image at WordPress.org's official avatar redirect
(`grav-redirect.php?user=USERNAME`), so the visitor's browser loads it directly
and in parallel — there is no server-side fetching or cache to warm up. Mentors
with no Gravatar get a generated identicon; mentors with no WordPress.org profile
URL show their initials.

= Can I show a map of where mentors are based? =

Yes. Enable **Country map** in the plugin settings to show an interactive map
above the list, with a marker per country sized by the number of mentors.
Visitors can zoom and pan, and click a country's marker to filter the list to
mentors from that country (click empty map to clear). It uses the same Leaflet
map and OpenStreetMap basemap as the Education Programs Map plugin, for a
consistent look. Override it per placement with the `map="yes|no"` shortcode
attribute.

= What shortcode attributes are available? =

`layout` (grid|table), `limit`, `columns`, `country`, `language`, `search`,
`fields`, `view`, `photos` (yes|no), `photo_size`, `filters` (yes|no),
`sponsorship` (yes|no) and `map` (yes|no; defaults to the setting).
Example: `[credits_program_mentors layout="grid" columns="3" map="yes"]`

== Screenshots ==

1. Mentor directory as a responsive card grid, with profile photos and the
   Sponsorship / Language / Country filter bar.
2. A sponsored mentor card showing the "Sponsored" badge.
3. The settings screen: Airtable connection, the Display (country map) toggle,
   and the Refresh data control.
4. The Credits Program Mentors block with live preview in the editor.
5. The optional country map highlighting mentor countries above the list.

== Changelog ==

= 1.7.6 =
* Code tidy-up to the WordPress coding standards: doc comments, spacing,
  array layout and comparison order. Nothing changes for visitors or
  Administrators.

= 1.7.5 =
* A shortcode set to one language, such as `language="Bangla"`, now lists
  every mentor who speaks it under either name. Tests for the Language filter
  are in `tests/`; run `php tests/run-tests.php`.

= 1.7.4 =
* The Language filter lists "Bangla" and "Bengali" once, as Bengali, so a
  student who picks it sees every mentor who speaks it. The cards and the table
  say Bengali too, and a mentor who gives both shows the language once. The filter `credprme_language_aliases` folds other
  pairs.

= 1.7.3 =
* The cards, the map, the notices and the chips have the Education Directory's
  own corner: 2px, as the homepage's cards, chips and tags. They were 8px, 4px
  and fully round.

= 1.7.2 =
* Privacy: the directory asks Airtable for the public fields only (Full Name,
  Country, Languages, WordPress profile, Sponsor Company Name, and Status to
  tell who is active), and the `fields` attribute shows nothing outside that
  list. Before, every column of a mentor's record was fetched and cached, and
  whoever could edit a page could print any of them. A site adds a column of
  its own through the filter `credprme_allowed_fields`.
* A failed Airtable request is remembered for five minutes, so a page no longer
  waits on Airtable at every view while it is down.
* Refresh data and a settings save now clear the cache on a site with an object
  cache too.
* The plugin's address in its header is its source on GitHub.

= 1.7.1 =
* The Sponsored chip always sits under the mentor's name, on a line of its own,
  and never beside it.

= 1.7.0 =
* The directory can read the site's own list of mentors instead of Airtable. A
  site that runs WPCredits Program Manager 1.123.62 or later offers its active
  mentors through the filter `wpcpm_public_mentors`; when the list is there the
  directory reads it and makes no Airtable request, so it needs no token.
* New "Mentor source" setting: Automatic (the site's list when there is one,
  Airtable otherwise), this site's list only, or Airtable only. The settings
  screen says which one is read now, and how many mentors the site's list holds.
* A checkbox removes the stored Airtable token.
* The site's list holds a mentor's name, WordPress.org profile, country,
  languages, whether they are sponsored and the names of their sponsors, and
  nothing else, so the `fields` attribute cannot show any other column of a
  mentor's record from it.

= 1.6.2 =
* The name and the details are centered under the photo, so a whole card reads
  on one axis.

= 1.6.1 =
* The profile photo sits in the middle of its card. The name and the details
  under it stay left-aligned.

= 1.6.0 =
* The directory is drawn in the WordPress.org Education look, as on the
  Education Directory (wordpresseducation.org): flat white cards on hairlines
  with 8px corners, in the font of the page they sit on; chips in
  place of the pills; filters with a label over a 40px select; no gradients,
  shadows, purple or movement on hover.
* New `sponsorship="yes|no"` attribute and block toggle. With `no`, a placement
  shows no Sponsored chip, no sponsor fields and no Sponsorship filter.
* A line above the list says how many mentors it shows, and follows the filters.
* Accessibility: every link and select shows a focus ring, each profile link
  names its mentor and says it opens a new tab, no text is under 12px, and two
  directories on one page no longer share filter ids.
* The Sponsored chip sits beside the mentor's name, so a row of cards with no
  sponsored mentor keeps no empty line for it.
* The default profile photo is 80px (was 116px). Set `photo_size` to change it.
* The map is 320px tall on phones.

= 1.5.2 =
* The country map draws on OpenStreetMap's standard tiles instead of CARTO's
  light "Positron" basemap. CARTO stopped serving anonymous tiles and now stamps
  "API KEY REQUIRED" across every one of them while still answering with a valid
  image, so the map kept drawing with the watermark over it and nothing reported
  an error. The basemap looks different as a result: OpenStreetMap's standard
  style carries more color than Positron's near-white one.
* The external services list names the OpenStreetMap Foundation, not CARTO, as
  the service a visitor's browser contacts while the map renders.

= 1.5.1 =
* Security: the Airtable Personal Access Token is no longer written back into the
  settings page. It was rendered into the token field's value attribute, which put
  the token in view-source and the browser cache even though the field was masked
  on screen. The field now shows only the last four characters as a placeholder and
  posts blank to mean "keep the current token".

= 1.5.0 =
* Country map reworked to match the Education Programs Map plugin: it is now a
  Leaflet map with the CARTO light basemap and a blue circle marker per country
  (sized by mentor count) with popups and native zoom/pan, replacing the inline
  SVG choropleth. Clicking a marker still filters the list to that country.
* Adds CARTO basemap tiles as a disclosed external service (map tiles load in
  the browser); country names and marker positions remain bundled (Natural
  Earth, public domain).

= 1.4.1 =
* Increased the default profile photo size to 116px.

= 1.4.0 =
* Design: restyled the mentor cards, chips, filter bar, and map to match the
  Education Student Stories plugin, so both read as part of the same site design
  (shared palette, 14px cards with hover lift, ringed circular avatars, navy
  names, primary/accent pills). Default profile photo size is now 96px.

= 1.3.2 =
* Fix: clicking a country on the map did not filter the list. Country selection
  is now detected on pointer release (the map's pan/zoom capture had suppressed
  the click), so tapping a country reliably filters the mentors below it.

= 1.3.1 =
* Map: added zoom and pan controls, and click-a-country to filter the list to
  mentors from that country (synced with the Country filter). Country matching
  is now keyed by country id, so name variants (e.g. "United States" vs "United
  States of America") and multi-country values are handled consistently across
  the map, cards, and filter.

= 1.3.0 =
* New: optional country map. A self-contained SVG world map highlights the
  countries mentors come from (shaded by count), shown above the list. Toggle it
  in the plugin settings, or per placement with `map="yes|no"`. Geometry is
  bundled from Natural Earth (public domain); no external requests are made.

= 1.2.1 =
* Fix: mentors who had another URL field (e.g. a personal site or social link)
  filled in showed an initials placeholder instead of their photo. The plugin
  now specifically locates each mentor's WordPress.org profile URL rather than
  the first link-type field, so far more photos display.
* Moved the admin screen to its own top-level "Credits Program Mentors" menu in
  the sidebar, instead of under Settings.

= 1.2.0 =
* Profile photos now load directly in the visitor's browser via WordPress.org's
  official avatar redirect (`grav-redirect.php`), instead of being scraped and
  cached server-side. This fixes photos not all loading on large mentor lists,
  and removes the background WP-Cron warm-up and avatar cache entirely.
* Settings: replaced "Refresh photos" with "Refresh data" (clears the Airtable
  records cache).

= 1.1.0 =
* Show all mentors with an active Status (not just sponsored ones); add a
  "Sponsored" badge for mentors that have a Sponsor Company Name.
* Add a front-end filter bar (Sponsorship / Language / Country).
* Resolve profile photos in the background (WP-Cron) instead of during page
  render, with initials placeholders and a "Refresh photos" button — fixes
  missing photos at scale.
* Align card detail fields on shared rows via CSS subgrid; stack the Languages
  label above its pills.
* Documented external services; hardened input sanitisation (`wp_unslash`).
* Set plugin author to Maciej Pilarski.

= 1.0.0 =
* Initial release: settings page, Airtable REST client with caching, the
  `[credits_program_mentors]` shortcode, and a matching editor block (with live
  preview) — both offering grid and table layouts.

== Upgrade Notice ==

= 1.7.6 =
Code tidy-up only. Nothing changes on the page.

= 1.7.3 =
Looks only: 2px corners on cards and chips, to match the Education Directory.

= 1.7.2 =
Privacy fix: only a mentor's public fields are fetched from Airtable and shown.
A placement whose `fields` attribute named another column no longer shows it.

= 1.7.1 =
The Sponsored chip sits under the mentor's name.

= 1.7.0 =
On a site with WPCredits Program Manager 1.123.62 or later the directory reads
the site's own list of mentors and stops calling Airtable. Other sites are
unchanged.

= 1.6.2 =
Cards are centered: photo, name and details.

= 1.6.1 =
The profile photo is centered in its card.

= 1.6.0 =
The directory takes the WordPress.org Education look and the default photo is
80px. Add sponsorship="no" to a placement that should not show who is sponsored.

= 1.5.2 =
The country map's basemap is now OpenStreetMap's standard tiles. CARTO stopped
serving anonymous tiles and stamped "API KEY REQUIRED" across every one, so the
old basemap was unusable. Visitors' browsers now contact the OpenStreetMap
Foundation rather than CARTO while the map renders (see External services).

= 1.5.0 =
The country map is now a Leaflet/CARTO map matching the Education Programs Map
plugin. The map loads basemap tiles from CARTO (see External services).

= 1.4.1 =
Larger default profile photos (116px).

= 1.4.0 =
Restyles the mentor directory to match the Education Student Stories plugin for
a consistent site design.

= 1.3.2 =
Fixes clicking a country on the map not filtering the list.

= 1.3.1 =
The country map can now be zoomed, panned, and clicked to filter the list by
country.

= 1.3.0 =
Adds an optional world map of mentor countries, toggleable in the plugin
settings.

= 1.2.1 =
Fixes profile photos not showing for mentors who also had another link field
filled in.

= 1.2.0 =
Profile photos now load directly from WordPress.org in the browser, fixing
missing photos on large mentor lists and removing the background cache.

= 1.1.0 =
Shows all active mentors with a Sponsored badge, adds front-end filters, and
resolves profile photos in the background to fix missing photos on large lists.
