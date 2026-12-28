# The stats page on the site's own record

Design, 23 December 2026. Status: approved by the owner on 23 December 2026. Built on local branches of three
repositories; nothing is released.

This file's home is the WPCredits Program Manager's `docs/specs`. A copy sits in the WPCredits-Tracker
repository so it can be read beside the plugin it retires.

In the move off Airtable this is the tracker's task (B19, decision D6: the tracker "reads the public
feed in a release of its own, or retires"). The owner chose on 23 December that it retires and that
the site draws the page itself.

## 1. Intent

https://wordpresseducation.org/stats/ ("WordPress Credits in numbers", page 2127) stays where it is and
looks as it looks today, because the program shares its figures through it. Its figures come from the
site's own database, the record the WPCredits Program Manager keeps once students and mentors are off
Airtable (the switch, Monday 28 December 2026, from 00:00 UTC). WPCredits-Tracker, which draws the
page from Airtable today, is then no longer needed and retires.

Why now: at the switch Airtable stops being written for students and mentors, so a page that reads
Airtable shows figures that no longer move.

## 2. Goals, non-goals, anti-goals

Goals

- The page keeps its address, its nine sections, their order and their look.
- Every figure on it is counted from the site's record, by one written rule each (section 6).
- One number for one thing across the site: a figure the homepage or the public feed also gives reads
  the same on the stats page.
- WPCredits-Tracker can be switched off and removed with nothing else on the site losing a figure.
- Before the new page goes live, the owner sees every figure old and new, side by side.

Non-goals

- A redesign, or new figures. Hours, events, courses, translations, mentors and sponsors are computed
  by the tracker today and shown nowhere on the page; they are not carried over.
- The public impact dashboard at wordpress.github.io/WPCredits and the monthly card. They read the
  public feed in their own time.
- Changing the public feed, the outcome figures or the homepage.
- An admin screen for the student quotes (section 7.4).

Anti-goals

- A page that reads Airtable, the public feed over HTTP, or the tracker's stored data.
- A row per student in the page source. Today's page hands every visitor 1172 rows (status, field of
  study, translated strings). The new page carries counts only.
- Coordinates looked up from an outside service.
- A figure that jumps at the changeover with nobody having seen the jump first.

## 3. What is there today

- Page 2127 is a block page on the `page-landing` template. Its hero and headings are ordinary
  blocks. Nine blocks come from WPCredits-Tracker, in this order: `updated`, `scale`, `growth`, `map`,
  `field-of-study`, `outcomes`, `produce`, `skills`, `voices`. No other post or page uses the
  tracker's blocks or shortcodes (checked on the live site, 23 December).
- The tracker's sync (`includes/class-wpct-sync.php`, 1655 lines) reads Airtable and WordPress.org
  profiles and stores one blob in the option `wpct_data`. The page script
  (`assets/js/dashboard.js`, 326 lines) builds every section in the browser from that blob.
- The page reads only these: students in the program, joined to date, the countries of confirmed
  schools, the growth chart's four series, the map's markers, each student's field of study and
  whether they graduated, first contributions, sites, the number of teams, graduates, dropouts, the
  impact average, the recommend and keep shares, repeat schools, and six shipped quotes.
- The site's record is already filled and kept current on the live site while the site still runs on
  Airtable: 1557 enrollments on 23 December, the newest change that morning.
- Student Impact takes four figures from the tracker's stored data (`si_tracker_figures()` in its
  `includes/shared.php`): graduates, first contributions, teams and the keep share.
- The theme already draws public figures that the WPCredits Program Manager answers in process: its
  block `wpcredits/program-stat` reads `WPCPM_Outcome_Figures::published()` through
  `wpcredits_outcome_figures()`.

## 4. Constraints

- The move's calendar makes Wednesday 23 December the last WPCredits Program Manager release before
  the switch. The new page ships after the switch at the earliest. Until it does, the stats page
  shows the tracker's last figures.
- Nothing is released, deployed or edited on the live site without the owner's yes, asked for each
  step. Each repository's own release rules apply.
- The record's who-counts rule is the public feed's: a live enrollment, not spam, not at a test
  school (`WPCPM_Program_Figures_Feed::counted()`). The stats page follows it.
- An erased enrollment keeps its state, track, school and dates and loses its answers, registration
  and feedback. It still counts as a student and drops out of the figures read from what was erased.
- Plain hyphens only, US English, no real person's name in code, tests or docs, full product names.
- The page is a read and persuade surface in `~/GitHub/DESIGN.md`: white cards on 1px hairlines, 2px
  corners, no shadow, EB Garamond and Inter.

## 5. Approaches

Three were weighed with the owner on 23 December.

1. **The WPCredits Program Manager answers the figures in process; the theme draws the page.** The
   owner's choice. It is the split the site already has for the homepage's figures, the counting rules
   stay in the plugin that owns the record, and Student Impact can read the same answer.
2. Everything in the WPCredits Program Manager: the reader, the blocks, the chart, the map and the
   styles. One release, but the plugin takes on a public page's look, which it leaves to the theme
   everywhere else.
3. The public feed (`/wp-json/wpcpm/v1/program-figures`) as the page's source. Dropped: it gives
   small counts as "<5", rounds breakdowns to the nearest 5, has no months before the switch and
   carries no first contributions, sites, teams, field of study or impact average.

Keeping WPCredits-Tracker and changing its source was ruled out by the owner: the plugin retires.

## 6. The figures

"Counted" below means: a live enrollment that is not spam and not at a test school. States are the
site's own: Waiting for a decision, Enrolled, Paused, Pending graduation (the four current ones),
Graduated, Dropped out, Not continuing, Did not complete, Spam.

**Students are people** (the owner, 28 December 2026: "all the program data needs to be accurate"). A person
with two enrollments is one student. A student has joined once the start date has come, is in the program when
such an enrollment is still running, and is counted in the same field of study ring, chart and card. The last
column holds the counts of 28 December by these rules.

A row marked Duplicated in Airtable is never an enrollment in the record, so the problem 1.8.7 fixed
cannot come back.

| Section | Figure | Rule on the new page | The page on 23 Dec | From the record, 28 Dec |
|---|---|---|---|---|
| Scale | Students currently in the program | People counted, Enrolled, Paused or Pending graduation, whose start date has come | 735 | 635 |
| Scale | Students who have joined to date | People counted, Enrolled, Paused, Pending graduation, Graduated, Dropped out or Did not complete, whose start date has come. One with no start date has joined, as the state says | 1171 | 1204 |
| Scale | Countries | Distinct countries of confirmed schools that are not tests | 17 | 17 |
| Growth | Joined, per month | The people of the joined card, by the month of their first start date | 16 months, September 2025 on | The same months |
| Growth | Graduated, per month | The people of the graduates card, by the month of their first graduation date, or of the end date when there is none | 434 in all | 444 in all |
| Growth | Cumulative joined | Running sum of Joined | ends on 1171 | ends on 1204 |
| Map | Markers | Confirmed schools that are not tests, grouped by city, placed by the shipped city list | 56 schools in 47 cities, of 67 | 68 schools in 58 cities, none left off |
| Field of study | The donut | The people of the joined card, by their latest registration answer "Your field of study"; none, or one the form does not offer, is "Unspecified" | 1172 students, 6 Unspecified | 1204 students, 15 Unspecified |
| Produce | First contributions made | People counted, any state, whose answer to "Post Reflection: Your First Contribution" holds a word | 750 | 750 |
| Produce | WordPress sites created | Different addresses in "Personal Website URL", any state; a profile page or a shared document is no site | 809 | 795 |
| Produce | WordPress teams contributed to | Distinct names in "Main Contribution Team" among those in the program, once their start date has come, or Graduated | 20 | 20 |
| Outcomes | Graduated from the program | The site's published outcome figure `graduation` | 78% (437 of 559) | 78% (444 of 569) |
| Outcomes | Graduates to date | People counted, Graduated | 437 | 444 |
| Outcomes | How impactful graduates rate their contributions | Mean of the Feedback form 3 answers to the impact question, one decimal, over every counted enrollment that answered | 4.6 of 5 (574 answers) | 4.6 of 5 (568) |
| Outcomes | Would recommend the program | The site's published outcome figure `recommend` | 89% (558 answers) | 91% (496 of 548) |
| Outcomes | Plan to keep contributing | The site's published outcome figure `keep` | 82% (553) | 82% (449 of 547) |
| Outcomes | Schools that have run more than one cohort | Schools whose joined students started in two or more calendar quarters, among schools whose first quarter is before this one | 53% (16 of 30) | 53% (16 of 30) |
| Skills | Ten chips | Fixed text, as today | - | - |
| Voices | Six quotes | Shipped with the theme (section 7.4) | six | the same six |
| Updated | "Figures last updated on ..." | The day the figures were built | 23 December | the day of the visit, or the day before |

Notes on the rules

One person holds two enrollments that joined, and is one student.

129 enrollments have a start date after 28 December 2026. Those students join the cards, the ring and the
chart on their day.

Every student in the cards holds a start date, so the chart ends on the card's number. The two that had none were
given one on 28 December 2026.

Three of the 444 graduates hold a graduation date, and the other 441 hold an end date. The months
the end dates give match today's chart closely (April 105 against 104, August 150 against 145).
Graduations made on the site after the switch write the graduation date. Two graduates hold neither
date: they are in the graduates card and in no month.

The three outcome shares come from `WPCPM_Outcome_Figures::published()`, the set the homepage shows,
so the two pages cannot disagree. The figures in the last column are that class's own `compute()` run
over the record. The set is built weekly and is withheld when a figure has fewer than 30 answers or
the set is over 29 days old; the card then shows "-", as it does today when a figure is missing. The
set does not leave out test schools. Leaving them out changes none of the three figures today, and
changing that rule belongs to the outcome figures, not here.

A field of study with fewer than five students is added to "Unspecified", in line with the feed's
rule for broken-down counts. Today the smallest group has ten.

The record holds "Main Contribution Team" as one string with commas between the teams. The teams
figure splits it at the commas and counts the distinct names.

For repeat schools a school's quarters are the calendar quarters in which its joined students
started, this quarter included and later ones left out. Two school records are one school (CNM
Ingenuity and Central New Mexico Community College): the reader carries the tracker's alias for
them, as a short list a filter can change, and counts the two as one. With those two points the
figure is today's. Counted by school record and over every state it would read 55% (17 of 31).

"This month" and "this quarter" follow UTC, as the tracker's do.

The figures in the last column come from `2026-12-23-stats-page-figures-from-the-record.php`, the
file beside this one: a read-only count of the record by these rules. The reader has to give the
same figures for the same record.

### What moves at the changeover, and why

The tracker reads Airtable's Students Reports table and skips a row with no name. The record follows
the Students table and notes, for each enrollment, the Students Reports row it knows of. Track by
track the two agree today (Pending graduation 204, Foundations Track 157, Designer Track 136, In
Sensei 127, Intro to Contribution 67, Developer Track 26, one school's own Foundations Track 11),
with these exceptions.

- In the program, 735 to 765, a difference of 30: 24 students on the Social Impact track, all starting
  in December 2026, and 1 on In Sensei 50h, none of whom has a Students Reports row yet; and 5 Paused
  students, whom the tracker leaves out by rule.
- Graduates, 437 to 444, and Dropped out, 122 to 125. The record holds 7 graduated and 3 dropped out
  enrollments that have a row in the Students table and none in Students Reports, so the tracker never
  sees them. The sizes match exactly, and the site's own report of its last fill agrees: 101 Students
  rows have no report row, the number of enrollments that hold none. Their state is the Status their
  Students row holds.
- Joined, 1171 to 1203 before the start dates were set, a difference of 32: the 24, the 1, the 7 and the 3
  above, less the 3 enrollments that had no start date. Paused students count as joined on both pages.
- The chart's graduated bars, 434 to 444.
- Would recommend, 89% to 91%: the record holds ten fewer answers than Airtable's Feedback table (548
  against 558). The site's report of its last fill (23 December, 09:19 UTC) says why: of 1,464
  Feedback rows, 28 are on no enrollment. 23 carry an address that no student row holds, and 5 are a
  second row for an enrollment that already holds one. The fill's own advice for the 23 is to correct
  the address in Airtable if it is a student's, which has to happen before the switch. That the ten
  answers are among those 28 rows is not checked row by row. The homepage's figure makes the same move
  at the switch, since it reads the same record.

Every other figure is unchanged. One caution on the match above: 3 enrollments on In Sensei also hold
no Students Reports row, and the In Sensei totals agree all the same. The site's report lists 10
students whose two rows disagree on the status, which is enough to hide three, so the explanation is
checked by its sizes and by the site's report, and not student by student.

## 7. Design

### 7.1 The reader (WPCredits Program Manager)

A new class, `WPCPM_Program_Stats`, in `includes/modules/`, in the shape of `WPCPM_Graduates`:

- It answers the filter `wpcpm_program_stats`. Any value in, the answer out.
- `source` is `record` when `WPCPM_People::on_site()` and `copies` otherwise. With `copies` the
  answer holds no figures: a caller shows nothing new and keeps what it showed before. On a request
  where the record is in charge and could not be read, `source` is `unavailable`: no figures, nothing
  kept, and the next request reads again. One line goes to PHP's error log, at most one an hour: the
  fault's class, file and line, never its message (added by the final review of the branch).
- The answer, when `source` is `record`: `built` (a Unix time) and one part per section: `scale`,
  `growth` (months, joined, graduated, cumulative), `map` (markers, each a city, a country, a latitude,
  a longitude and its schools' names; and `skipped`, the cities the list could not place),
  `field_of_study` (name to in-the-program and graduated counts), `produce`, `outcomes`.
- Counts and public names only: no person's name, address, username or key, no free text, no link a
  student typed. A confirmed school's name and city are public already: today's map shows them.
- One walk of the record, as `WPCPM_Outcome_Figures::read_record()` makes it: one query for the live
  enrollments, the caches primed once, `WPCPM_Enrollments::get()` for each.
- The feed's `counted()` is private and works on list rows, so the reader holds the who-counts rule
  itself, through `WPCPM_Test_Institutions::real_keys()`, and a test pins its in-the-program count to
  the sum of the feed's tracks. The feed's file is not touched.
- The counting is a pure function from records to the answer, tested on fixtures. Only the read
  touches the database.
- Kept in a transient for one hour. Reads only: no write to the record, no email, no request to
  Airtable or anywhere else.
- The city list moves here from the tracker (`data/city-coords.json`, 53 cities, filterable), with
  the tracker's rule for a city's key. A city it does not know is left off the map and named in
  `skipped`.

### 7.2 The blocks (theme)

- One server-rendered block, `wpcredits/stats-section`, with a `section` attribute and one inserter
  variation per section, registered as the theme registers `wpcredits/program-stat` (block.json,
  render.php, a hand-written editor script, no build step).
- The sections are drawn on the server. Cards, the donut, the skills, the quotes and the updated line are printed
  as HTML by PHP, with the class names today's script produces, so the tracker's stylesheet carries
  over with only its outer scope renamed. Script is left for the two things that need it: the growth
  chart (Chart.js) and the map (Leaflet), each handed only its own series or markers.
- The stylesheet becomes `assets/css/stats.css`; the two libraries move to the theme at the versions
  the tracker ships; the theme's own EB Garamond and Inter replace the tracker's copies. All of it
  loads only on a page that holds a stats section.
- With no answer, or `source` not `record`, a section prints nothing.
- Under the map, a signed-in Administrator sees one line naming the cities that are not on the map
  yet. This takes over from the tracker's settings screen, which is where that list lives today.

### 7.3 The page

The nine block comments in page 2127 change name, in place, in one edit:
`wp:wpcredits-tracker/<section>` becomes `wp:wpcredits/stats-section {"section":"<section>"}`. The
revision before the edit is the way back, and works for as long as the tracker is active.

### 7.4 The quotes

The six quotes the tracker ships (`data/voices.json`) move to the theme and are drawn as today. The
tracker's admin editor for them is not carried over: the live site has never saved a quote of its own.
Changing a quote is a theme change.

### 7.5 Student Impact

Student Impact is at 1.7.6 on the live site and on `main`: it still reads Airtable for its own list
of graduates, and takes four figures it shares with the stats page from the tracker's stored data
(`si_tracker_figures()`: graduates, first contributions, teams, the keep share). Moving its own list
onto `wpcpm_graduates` is the move's work (tasks B13 and B14, planned for January) and is not part of
this design.

This design changes `si_tracker_figures()` only: it reads `wpcpm_program_stats` when its `source` is
`record`, and otherwise the tracker's stored data as today. The change is written against 1.7.6 and
can ship alone or in the same release as B13 and B14.

The shared "Graduates to date" follows the stats page, so the two pages show one number. It counts
graduated enrollments and leaves test schools out. `wpcpm_graduates` counts people and keeps test
schools, and stays what Student Impact's own list is built from.

### 7.6 Retiring WPCredits-Tracker

In this order, each step on the owner's yes:

1. The WPCredits Program Manager release with the reader.
2. The theme release with the block.
3. On the live site, after the switch: the new figures read out beside the tracker's last ones
   (section 8), then the page edit.
4. The Student Impact release.
5. WPCredits-Tracker deactivated. Its stored data stays for now, as the way back.
6. Later, on a separate yes: the plugin deleted and its data removed (the options `wpct_settings`,
   `wpct_data`, `wpct_state`, `wpct_last_sync`, `wpct_last_error`, `wpct_feed_note`, `wpct_profiles`,
   `wpct_voices`, its lock and its two scheduled events). The plugin has no uninstall routine, so this
   is done by hand. Removing it also ends one of the two borrowings of the WPCredits Program Manager's
   Airtable token that the post-Airtable cleanup lists (the other is Student Impact's).

## 8. How it is checked

- Tests first in each repository, in its own harness (`php bin/test-<name>.php`).
- The reader: fixtures for every rule of section 6, including an enrollment at a test school, a spam
  one, an erased one, a start month that has not come, no start date, a graduate with an end date
  only, a field of study under five, a school in an unknown city.
- The blocks: for one known answer, the HTML of each server-drawn section equals what today's script
  produces for the same figures, captured once as a fixture. Then the rendered page is measured
  against the live one (computed styles and gaps, at desktop width and at 375px).
- The comparison of old and new is made before the switch, while Airtable and the record still move
  together: section 6 is that comparison, run on 23 December with the reference count and the site's
  own report of its last fill (`wp wpcredits people_parity`). After the switch the two stores drift
  apart.
- On the live site before the page edit: the reader's answer, read without changing anything, has
  to equal the reference count run at the same moment. Against the tracker's last figures a
  difference then has two parts, the ones section 6 names and what the record gained since the
  switch, and the second part is shown as counts of enrollments by state and month.

## 9. Calls made here, for the owner to check

1. The outcome shares come from the site's published outcome figures, not from a fresh count, so the
   homepage and the stats page agree. The other way round they could differ by a point for up to a
   week.
2. "In the program" counts Paused, and not students who have not started (changed 28 December 2026).
3. Graduated bars fall back to the end date.
4. The sections are drawn on the server, not in the browser.
5. The city list lives with the reader, not in the theme.
6. A field of study under five students is folded into "Unspecified".
7. The quote editor is dropped.
8. The reader holds its answer for one hour.
9. Repeat schools count joined students only and quarters that have come, and the tracker's one
   school alias carries over. This keeps the figure at 53%. Merging the two school records in the
   record would make the alias unnecessary.
10. Student Impact's shared graduates figure follows the stats page, not `wpcpm_graduates`.
11. A joined student with no start date is on the card and in no month. The tracker dates such a row by the day
    its Airtable row was made.

## 10. Open, for the owner

- The 23 Feedback rows whose address no student row holds. The WPCredits Program Manager lists them
  under Good to know. Each one corrected in Airtable before the switch is placed by the next fill;
  after the switch the answers stay out of the record, and out of the would recommend and keep
  figures on the homepage and the stats page.
- The release that carries the reader. `main` is at 1.123.121 and two candidates are ahead of it
  (`release/1.123.122-candidate` and `release/after-switch-candidate`). Neither changes the classes
  the reader uses, so the reader is written on a branch from `main` and this does not hold up the
  build. The version number, the changelog entry and the order of merging wait for the answer.

## 11. Left to the builder

File and method names beyond those given, the fixture format, the transient's name, how the editor
previews a section, and how the two libraries are registered in the theme. The new block takes the
supports the tracker's blocks have (wide and full alignment, margin). The look is checked on a local
copy of page 2127 with a stand-in answer on the filter.
