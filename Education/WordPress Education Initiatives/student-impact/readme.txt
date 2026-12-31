=== Student Impact ===
Contributors: gomp
Tags: education, students, showcase, graduates, wordpress-org
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.8.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Showcase the graduates of the WordPress Credits program who agreed to be shown, ranked by their recent impact and contributions on WordPress.org.

== Description ==

Student Impact shows the program's graduates with the most recent impact on
WordPress.org. It names only the ones who agreed, each in their own account. Each
graduate is ranked by a composite of two signals, half each:

* **Recent impact** (50%): the weighted 12-month contribution score from their
  profiles.wordpress.org page (high-impact work such as commits, releases,
  approved translations and props counts 3x routine activity).
* **Contributions** (50%): contributions over the last 12 months.

Hours are not read, ranked or shown: they are hard to measure.

How the data is synced:

1. The WPCredits Program Manager on the same site gives the list of graduates:
   each one's name, WordPress.org username and contribution team.
2. Each WordPress.org profile is read for the impact figures and the avatar.
3. The totals and each profile's figures are stored, by username. No name is.
4. Each time a page is drawn, the WPCredits Program Manager says which graduates
   agreed to be shown. They are ranked by their stored figures. A graduate who takes
   the yes back is gone from the next drawing. Visitors can still see an older copy
   of the page for a few minutes, where the host keeps one.
5. When the WPCredits Program Manager says that a person was erased, the figures
   stored under their username are deleted at once.

When the WPCredits Program Manager gives no list, a sync publishes nothing and
keeps the previous figures.

A sync that cannot read more than a fifth of the profiles, or finds no impact
panel at all, publishes nothing and keeps the previous figures.

The plugin provides two displays, each a block and a shortcode:

**1. Student Stories**: the ranked showcase of the graduates who agreed. While
nobody has, a visitor sees nothing of it, and an Administrator one line that says why.

* Shortcode: `[student_impact columns="3" title="Student impact"]`
* Visitors can filter by contribution area (Polyglots, Support, Documentation
  and so on) with the filter bar above the grid.

**2. Graduate Stats**: totals across all graduates, not only the ones shown:
graduates to date, contributions and recent impact score. The count of graduates
is the one on the program's stats page, and three more of that page's figures join
the row: first contributions made, WordPress teams contributed to, and graduates
who plan to keep contributing. A page that shows Graduate Stats beside the stats
page's figures then shows one number for one thing.

* Shortcode: `[student_impact_stats title="Graduate impact"]`
* `layout="inline"` prints a compact strip.

== Configuration ==

Student Impact needs the WPCredits Program Manager on the same site, and no key of
its own. Go to the **Student Impact** menu in the WP-Admin sidebar:

* See how many graduates agreed to be shown. They choose it themselves, on their
  Student Report Card.
* Set how many graduates to show at most, 1 to 50.
* Click **Sync now**. A weekly background sync also runs, on Mondays at 06:30 UTC.

On activation the plugin seeds anonymous totals only. The showcase names people,
so it ships no snapshot and stays empty until a graduate has agreed and a sync has
read their profile.

== How students are selected and ranked ==

A graduate is shown only if all of these are true:

1. They graduated: one of their enrollments on the site is at Graduated.
2. They agreed to be shown, on their Student Report Card.
3. The WordPress.org username they agreed to be shown under is still on their
   enrollment, and on nobody else's.
4. A sync has read their WordPress.org profile.

A graduate with several contribution teams is listed under the first one. All
other graduates are left out of the showcase, but are still counted in the totals.

Card labels:

* Rank (#1 to #3 sit on a tinted card).
* "Active now": at least one contribution in the last 90 days.
* "N high-impact": high-impact contributions in the last 12 months.
* Team chip: the student's main contribution area (also the filter groups).

== Changelog ==

= 1.8.4 =
* The showcase names only graduates who agreed to be shown. They choose it on their
  Student Report Card, and the WPCredits Program Manager tells this plugin who did.
  Without that plugin, or with a version that does not tell it, nobody is named.
* A graduate who takes the yes back is gone the next time the page is drawn.
* The site keeps no ready list of names any more. An update deletes the stored one,
  and so does going back to an older version and forth. A sync still reads every
  profile, for the totals.
* When a person of the program is erased, what the last sync read of their profile is
  deleted at once.
* While there is nobody to show, a visitor sees nothing of the showcase. An
  Administrator, and anybody who edits the page, reads one line that says why.
* The settings screen says how many graduates agreed and how many cards the showcase
  can show.

= 1.8.3 =
* What a graduate's profile holds stays text on the page: a shortcode in a name is
  shown as it was typed and never runs.

= 1.8.2 =
* A profile that WordPress.org does not answer for during a sync keeps the figures
  and the picture of the last sync that read it, for up to thirty days. It used to be
  left out of the figures until the next sync. A profile that was never read, or not
  for more than thirty days, is still left out (WordPress/WPCredits#346).
  Thanks to miyanialkesh7.

= 1.8.1 =
* Graduate Stats takes the program's figures only from the WPCredits Program
  Manager on the same site. It no longer reads what WPCredits-Tracker stored.
  When the site gives no figures, those tiles are left out.

= 1.8.0 =
* The list of graduates comes from the WPCredits Program Manager on the same site.
  The plugin no longer reads Airtable: its key, base and table settings are gone,
  and what an earlier version saved of them is deleted.
* A sync that fails now ends. It used to start over again and again.
* A graduate with several contribution teams is listed under the first one.
* The weekly sync always starts from the beginning.
* A profile that WordPress.org does not answer for is read again, twice. If it still
  does not answer, that graduate is left out of the figures; it used to count as one
  with no contributions. When more than 2 in 100 profiles cannot be read, the page
  keeps its previous figures.
* Only the profile's own Recent impact panel is read, not the rest of the page.
* A sync that stops halfway goes on by itself, and two syncs never work at once.

= 1.7.6 =
* The chips on a card take the site's 2px corner too; they were fully round.

= 1.7.5 =
* Cards and tiles take the theme's own card shape: a 2px corner on a hairline,
  no shadow.

= 1.7.4 =
* The background sync runs weekly (Mondays 06:30 UTC, half an hour after
  WPCredits-Tracker's) instead of daily. A site on the daily schedule moves over
  by itself.

= 1.7.3 =
* The plugin no longer ships a snapshot of named graduates (`data/seed.json`):
  the showcase starts empty and the first sync fills it.
* On a phone: the first 12 graduates and a "Show all" button, smaller cards and
  filter buttons, and totals with the figure beside its label.
* The legend lists the rank before the chips.

= 1.7.2 =
* A legend under the showcase says what each figure and chip on a card means:
  Impact, Contributions, high-impact, Active now, the team and the rank. Hide it
  with `legend="no"` on the shortcode or the block's "Show the legend" switch.

= 1.7.1 =
* The graduate cards are centered: photo, name, figures and chips. The rank sits
  in the card's top corner.

= 1.7.0 =
* Hours are gone: not read from Airtable, not part of the ranking (now impact
  50%, contributions 50%), not stored and not shown on the cards or in the
  totals. The bundled snapshot is ranked the same way.
* Graduate Stats takes the program's figures from WPCredits-Tracker when it runs
  on the same site, so both plugins show the same count of graduates.
* A sync uses the WPCredits Program Manager's Airtable token when none is saved
  here.
* A sync that cannot read more than a fifth of the profiles, or finds no impact
  panel on any, keeps the previous figures instead of publishing zeros.
* The look of the Education Directory (wordpresseducation.org): EB Garamond
  headings and figures, Inter text, white cards on hairlines, one blue. The two
  typefaces ship with the plugin.
* Graduate Stats says when its figures were last updated.


= 1.6.1 =
* Backward compatibility: the previous shortcodes still work as aliases, so pages
  built with an earlier version keep rendering after the rename -
  [education_student_stories] and [ei_student_stories] map to the showcase, and
  [education_graduate_stats] maps to the stats block.

= 1.6.0 =
* Renamed the plugin to "Student Impact". Full re-slug: folder, text domain and
  asset handles → student-impact; prefixes → si_/SI_; CSS → si-; blocks →
  student-impact/showcase and student-impact/stats; shortcodes →
  [student_impact] and [student_impact_stats].

= 1.5.4 =
* Made the student profile photos larger on the showcase cards (88px → 116px).

= 1.5.3 =
* Documented the selection and ranking rules: a new "How students are selected
  and ranked" section here, and a collapsible help panel on the admin screen.

= 1.5.2 =
* Removed the "Current Job" line (e.g. "Student", "Studentessa", "Estudiante")
  from the showcase cards. This field is no longer scraped or displayed.

= 1.5.1 =
* Fixed: WordPress.org profile scraping read every student's impact and
  contributions as 0 (so Graduate Stats totals and the showcase ranking lost
  those signals after a live sync). The profile's impact panel packs the number
  and its label into adjacent tags with no whitespace; the flattener now inserts
  a space between tags so the parser matches. Re-run "Sync now" after updating.

= 1.5.0 =
* Reweighted the showcase ranking so **impact and contributions are the dominant
  criteria** (45% each) and hours is only a minor tiebreaker (10%) - students are
  no longer ranked primarily by hours. Refreshed the bundled snapshot to match.

= 1.4.0 =
* Graduate Stats now supports a `layout` option: the default "grid" of cards, or
  a compact "inline" horizontal strip suited to page headers and footers.
  Selectable in the block sidebar or via the shortcode `layout` attribute.

= 1.3.0 =
* Added a **Graduate Stats** block and `[student_impact_stats]` shortcode
  showing class-wide totals across all graduates: number of graduates, summed
  impact, summed contributions, and summed hours. Totals are computed over the
  full cohort during each sync (not just the top-N showcase).

= 1.2.0 =
* Renamed the plugin to "Student Impact".
* Moved the admin screen from Settings to its own top-level "Student Stories"
  item in the WP-Admin sidebar.

= 1.1.0 =
* Added a contribution-area filter bar (Polyglots, Support, Documentation, …)
  above the showcase, with per-area counts. Toggle via the block setting or the
  shortcode `filters` attribute.
* Increased the default showcase size to 50 students; refreshed the bundled
  snapshot to the top 50.

= 1.0.0 =
* Initial release: live Airtable + WordPress.org sync, ranking engine, Student
  Stories block and [student_impact] shortcode, admin settings with manual
  and daily sync.
