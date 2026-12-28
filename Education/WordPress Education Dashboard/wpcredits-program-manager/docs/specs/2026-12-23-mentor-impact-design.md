# The mentor impact page, and the same count for Administrators

Design, 23 December 2026. Status: approved by the owner on 23 December 2026. The plan is `docs/plans/2026-12-23-mentor-impact.md`.

This file's home is the WPCredits Program Manager's `docs/specs`. It covers two repositories: the WPCredits
Program Manager and the theme `wpcredits-theme`.

## 1. Intent

The owner asked on 23 December 2026 for a mentor impact page "similar to" the rebuilt stats page, and then
said what each audience gets: "For the public view, totals without names, internally details stats on the
Administrator Dashboard about mentor activity".

So there are two views of one count:

- A public page on https://wordpresseducation.org that says, in totals, who mentors in WordPress Credits and
  what the mentoring adds up to. Nobody is named on it.
- On the Administrator Dashboard, the same figures with the ones the page leaves out, and a row per mentor.

Why now: the site keeps its own record of students and mentors from the switch (Monday 28 December 2026,
00:00 UTC), and the stats page has just been rebuilt on that record. No page of the site gives a figure about
mentors. The public feed gives four counts of them to whoever asks its address, and the tracker counts
mentors and shows the count nowhere.

## 2. Goals, non-goals, anti-goals

Goals

- A page at `/mentor-impact/` with the look of the stats page, every figure counted from the site's record by
  one written rule each (section 6).
- One number for one thing across the site. The page's mentors are the mentors the Mentors page lists. Its
  three student figures can never read higher than the stats page's. "Students with a mentor now" is the
  figure the public feed gives as `students_with_mentor`.
- Administrators see the figures the public page leaves out, and for each mentor how many students they
  have now, have had, and have seen graduate.
- Every public total is the sum of rows an Administrator can see, and a test holds the two together.

Non-goals

- Changing the Mentors page (Credits Program Mentors), the Administrator Dashboard's Mentors view and mentor
  card, the wp-admin **Mentors** screen and its **Engagement** tab, the Mentor engagement card, the stats
  page or the public feed.
- The count of mentors the theme's Program hero pattern can show (the accounts that hold the Mentor role).
  It is another rule, and neither the live homepage nor the Mentors page showed it on 23 December.
- Hours. The hours a mentor offers are a promise, and the site does not measure the hours given.
- Calls on the public page (section 6, "What the public page leaves out").
- Sponsorship figures. `~/GitHub/DESIGN.md` keeps sponsorship off pages that persuade.
- Mentors' own contributions to WordPress. The record does not hold them.
- An export, a command or an ability for the row per mentor. They can be added when somebody asks.

Anti-goals

- A mentor's name, photo, username or country beside a number on a public page. No "top mentors".
- A row per mentor in the page's source, in a transient, in an option, in the REST API or in the public feed.
- A public figure broken down so far that one group holds a single person.
- A page that reads Airtable, the public feed over HTTP or the tracker's stored data.

## 3. What is there today

- The Mentors page (`/mentors/`, page 2119) names every active mentor: name, WordPress.org profile, country,
  languages and, where there is one, sponsor. Credits Program Mentors draws it from the list the WPCredits
  Program Manager answers on `wpcpm_public_mentors`. Once the record is in charge that list is written by
  `WPCPM_People_Views::directory()`: a row for each active mentor record that holds a name.
- No public page pairs a mentor with a number. Sponsors see mentors' names with student counts on the Sponsor
  Dashboard, which the application form tells applicants.
- The consent an applicant gives covers keeping their answers while the application is reviewed. It says
  nothing of publishing figures about them, which is one reason the public page names nobody.
- The public feed (`GET /wp-json/wpcpm/v1/program-figures`, open to anyone) gives, under `now.mentors`, the
  active and the inactive mentor records and the students in the program with and without a mentor. Once
  the record is in charge, a student has a mentor there only while the mentor named is an active record.
  Under `months` it gives the mentors activated each month, from November 2026, as the applications feed
  counts them.
- The Administrator Dashboard has a Mentors view (`?wpcpm_view=mentors`, `WPCPM_Mentors_View`): every live
  mentor record with its country, current students, start and state, shown by state and found by name, each
  name opening the mentor's card. Its head says how many active mentors have no current student. "Current"
  there includes a registered student and leaves no test school out.
- The Administrator Dashboard's view The program holds the Mentor engagement card (six tiles on how mentors
  use the site), which links to the wp-admin **Mentors** screen's **Engagement** tab: a row per mentor
  account with status, students, last visit, last sign-in, schedule, notes, calls and group sessions. Its
  Students column is the count the mentor's own list keeps on the account, with the past students under it.
- None of these says how many of a mentor's students graduated or left, or how many mentors have more than
  five students.
- The stats page work, merged into each repository's local `main` on 23 December and not released:
  `WPCPM_Program_Stats` answers `wpcpm_program_stats`, and the theme's block `wpcredits/stats-section` draws
  it, with the stylesheet `assets/css/stats.css`, Chart.js and the answer checks in `inc/stats.php`.
- The Impact menu holds two rows, Student impact and The program in numbers. The theme adds a row only while
  its page is published (`inc/site-menu.php`).

## 4. Constraints

- Nothing is released, deployed, pushed or edited on the live site without the owner's yes, asked for each
  step. Each repository's own release rules apply, the live version read first.
- The stats work is another session's, reviewed and merged locally. This work sits on branches of its own
  cut from `main` (section 7.6) and leaves the stats files as they are, two lists aside (sections 7.4, 7.5).
- The reader answers figures only once the record is in charge (`WPCPM_People::on_site()`). Until then the
  public page draws no figure.
- In people's data, counts only: no name, address or username in a log line, a test, a fixture or a doc.
- Plain hyphens only, US English, full product names, sentence case.
- The page is a read and persuade surface in `~/GitHub/DESIGN.md`: EB Garamond headings over Inter, white
  cards on 1px hairlines, 2px corners, no shadow, 375px with no horizontal scroll.

## 5. Approaches

1. **One count in the WPCredits Program Manager, with a public view and an Administrator view.** The
   pick. A new reader walks the record once. Its public answer goes out on a filter of its own and holds
   totals only. The row per mentor is read by the Administrator Dashboard alone. The theme draws the public
   page with a block of its own that reuses the stats page's stylesheet and card markup. It is the split the
   stats page has, the counting rules stay with the record, and a public total cannot drift from the rows
   behind it.
2. Grow what the stats work has: a mentors part in the stats answer, mentor sections in the stats block,
   more columns on the Engagement tab. Less new code. Dropped because the theme checks the whole stats
   answer before it draws anything, so a fault in the mentor figures would blank the stats page, because it
   reopens code that was reviewed and merged today, and because an Engagement row would then carry two
   different rules for "students".
3. Totals in Credits Program Mentors, on the Mentors page. Dropped: that plugin reads the public list, which
   holds names and no enrollments.

The owner handed over the how with "built the same way as the stats page", so the pick was stated to the
owner on 23 December and is theirs to change on reading this.

Where the row per mentor sits has changed since the owner last saw it. The first proposal put the rows
under the card's tiles. A card of the dashboard carries figures, and no list on it runs past 50 rows, so the
approaches message moved the rows to a new tab of the wp-admin **Mentors** screen. The review of this design
then found the Administrator Dashboard's own Mentors view. The owner asked for the detail "on the
Administrator Dashboard", so the rows are now a view of that dashboard, Mentor impact, beside its Mentors
view (section 7.3), and the wp-admin **Mentors** screen is not changed.

## 6. The figures

Section 14 changes how students are counted (28 December 2026). Where this section and section 14 differ,
section 14 holds.

"Counted" means what it means on the stats page: a live enrollment that is not spam and not at a test school.
"Mentored" is a counted enrollment that names a mentor. "In the program" is Enrolled, Paused or Pending
graduation. "Joined" adds Graduated, Dropped out and Did not complete. "This month" follows UTC.

A "public mentor" is a mentor the Mentors page lists: a live mentor record that is active and holds a name,
as `WPCPM_People_Views::directory()` gives them.

### On the public page

| Section | Figure | Rule | From the record, 23 Dec |
|---|---|---|---|
| The mentors | Active mentors | Public mentors | 119 |
| The mentors | Countries they mentor from | Distinct countries of public mentors, as the Mentors page spells them, compared in lower case. A mentor may name more than one, with commas between them | 31 |
| The mentors | Languages they mentor in | Distinct languages of public mentors, compared in lower case, two spellings of one language counted once | 21 |
| The mentoring | Students mentored to date | Mentored, Joined, with a start month that has come: the stats page's rule for a student who has joined | 1,167 |
| The mentoring | Students with a mentor now | In the program, naming a mentor whose record is active: the public feed's `students_with_mentor` | 739 |
| The mentoring | Graduates who had a mentor | Mentored, Graduated | 437 |
| Growth | Joined, per month | Public mentors by the month of the record's `since`, from the first month to this one | 18 months from July 2025; between 0 and 17 a month |
| Growth | Cumulative | Running sum of Joined | ends on 119 |
| Contribution areas | Each area and its mentors | The areas public mentors name as their expertise, each with the number of mentors who name it. An area fewer than five mentors name is left out | 19 areas, from 62 mentors down to 5 |
| Updated | "Figures last updated on ..." | The day the figures were built | the day of the visit, or the day before |

Notes on the rules

The Mentors page and this page count the same rows, so "Active mentors" is the number of cards on the Mentors
page. On 23 December both give 119, and so does the public feed, which counts every active record whether it
holds a name or not.

The Mentors page folds "Bangla" into "Bengali" in its language filter (`credprme_language_aliases`). The
reader carries the same one alias, as a short list a filter can change, so this page's 21 is the number of
languages that filter offers. As written in the record there are 22.

"Students mentored to date" leaves out a student whose start month has not come, and one with no start date,
as the stats page's "Students who have joined to date" does. 132 mentored students are left out that way
today. They are in "Students with a mentor now", as they are in the stats page's "Students currently in the
program".

The three student figures are the stats page's figures less the students no mentor is named for: 1,167 of
1,203 joined, 739 of 765 in the program, 437 of 444 graduates. A test holds each at or under its stats
figure for the same records.

"Students mentored to date" and "Graduates who had a mentor" count whoever the mentor was: an inactive
mentor's past students were mentored. "Students with a mentor now" counts a student only while the mentor
named is active, as the public feed does. A student in the program whose mentor has become inactive is
waiting for a mentor. Today no inactive mentor holds a student, and every mentor an enrollment names has a
live record.

`since` is the time the mentor's account was activated, or the time their Airtable row was made where there
is no activation. Every record holds one today. A public mentor without one, or with one in a month that
has not come, is in the cards and in no month, and the chart then ends under the Active mentors figure.

The chart counts today's mentors by when they joined. A mentor who becomes inactive leaves it, so it always
ends on the Active mentors figure and says nothing of anyone who is no longer listed. It is another figure
than the public feed's mentors activated per month, which the feed takes from the applications feed and
which begins in November 2026: for November the feed gives 3 and the chart 4, for December both give 6.
The chart's legend says "joined" and never "activated".

The record holds 22 contribution areas. Three are named by fewer than five mentors and are left out; one of
the three looks like a typing slip of another area's name. The stats page folds a small field of study into
"Unspecified" for the same reason. Here a small area is left out, since the figure counts mentors per area
and there is no group to fold it into.

The figures in the last column come from `2026-12-23-mentor-impact-figures-from-the-record.php`, the file
beside this one: a read-only count of the record by these rules, run on the live site on 23 December 2026 at
12:35 UTC. The reader has to give the same figures for the same record. That run was made before "Students
with a mentor now" was narrowed to active mentors. Its figures stand, because it found no inactive mentor
holding a student and no student naming a mentor without a record. The file as it is now was tried on the
owner's local copy of the site, where each of its checks holds.

### What the public page leaves out, and why

- Calls. The site knows only the calls booked through it, from August 2026: 92 calls and 55 group sessions,
  held by 28 mentors. Beside 1,167 students it would read as if few students ever spoke to a mentor.
- Students per mentor. The middle mentor with students has four. But 18 mentors have more than five, and
  the Mentors page says "Up to five students".
- Mentors with students now. 77 of the 119 have one, which leaves 42 who have none.
- Inactive mentors and students with no mentor. The public feed gives both counts already. This page does
  not draw them.
- Any breakdown by country or language. A country with one mentor points at that mentor, whom the Mentors
  page names.

### On the Administrator Dashboard

Totals, counted in the same walk:

| Figure | Rule | 23 Dec |
|---|---|---|
| Active mentors | Live mentor records that are active | 119 |
| Active and not listed | Of them, the ones the Mentors page does not list, for want of a name | 0 |
| Inactive mentors | Live mentor records that are not active | 6 |
| With students now | Active mentors with at least one mentored student in the program | 77 |
| Without a student in the program | Active mentors with none | 42 |
| With more than five students | Active mentors with more than five in the program | 18 |
| The longest list | The most students in the program one active mentor has | 131 |
| Students per mentor | The median over the active mentors with students now, one decimal | 4 |
| With a graduate | Live mentor records, active or not, with at least one mentored graduate | 48 |
| Students with no active mentor | In the program, less "Students with a mentor now": the public feed's `students_without_mentor` | 26 |
| ... naming no mentor | Of them, the ones whose enrollment names none | 26 |
| ... naming an inactive mentor | Of them, the ones whose mentor's record is not active | 0 |
| ... naming a mentor with no record | Of them, the ones whose mentor has no live record | 0 |
| Not started yet | Mentored, Joined, with a start month that has not come or no start date | 132 |
| Students of no record | Mentored, Joined, naming a mentor that has no live record | 0 |

A row per live mentor record, active or not (125 today), for Administrators only:

| Column | Rule |
|---|---|
| Mentor | The record's name, which opens the mentor's card in the Mentors view |
| State | Active or Inactive |
| In the program | The mentor's mentored students in the program |
| To date | The mentor's mentored students who Joined, whatever their start month: In the program, Graduated and Left together |
| Graduated | Of those, Graduated |
| Left | Of those, Dropped out or Did not complete |
| Schools | Distinct schools of the To date students |
| Calls, Group sessions, Notes | The Engagement tab's own figures for the mentor's account (`WPCPM_Mentor_Engagement::report()`): calls held, group sessions held, notes. A dash for a record with no account |
| Since | The day of `since` |

And every contribution area with the number of public mentors who name it, the ones under five included
and marked as not on the public page, so that a slip can be seen and corrected in the mentor's record.

What holds between the views, and is tested:

- The active rows' In the program adds up to "Students with a mentor now".
- The students in the program are "Students with a mentor now" and the three kinds with no active mentor.
- The rows' Graduated, plus the graduates naming a mentor with no record, is "Graduates who had a mentor".
- The rows' To date, plus the students of no record, is "Students mentored to date" plus Not started yet.
- Each row's To date is its In the program, Graduated and Left together.

Two counts on the dashboard stay close to these and follow other rules. The Mentors view's "with no current
student" counts a registered student as current and leaves no test school out. The Engagement tab's Students
column is the count the mentor's own list keeps on the account: it agrees with In the program for all but
one mentor today, by one student (740 against 739 over the active mentors). Both are left as they are. The
new view says in one line how its count differs from the Mentors view's.

## 7. Design

### 7.1 The reader (WPCredits Program Manager)

A new class, `WPCPM_Mentor_Impact`, in `includes/modules/`, in the shape of `WPCPM_Program_Stats`.

The public answer

- It answers the filter `wpcpm_mentor_impact`. Any value in, the answer out.
- `array( 'source' => 'copies' )` while the record is not in charge: no figures.
- `array( 'source' => 'unavailable' )` when the record is in charge and could not be read: no figures,
  nothing kept, the next request reads again. One line goes to PHP's error log, at most one an hour under a
  `WPCPM_Ceiling` key of its own: the fault's class, the base name of its file and the line, never its message.
- Otherwise `source` is `record`, then:
  - `built`, a Unix time;
  - `mentors`: `active`, `countries`, `languages`;
  - `mentoring`: `mentored`, `now`, `graduates`;
  - `growth`: `months` (`YYYY-MM`), `joined`, `cumulative`, three lists of one length;
  - `teams`: a list of `name` and `mentors`, the most named first, then A to Z.
- Counts and the names of contribution areas, and nothing else: no person's name, address, username, key or
  account, and no country or language by name.
- The answer is put together key by key from what was counted. A key the count gains later is not made
  public by this method.

The Administrators' view

- `WPCPM_Mentor_Impact::totals()` gives `source`, `built` and the totals of section 6, counts only. It is
  what the dashboard card reads.
- `WPCPM_Mentor_Impact::report()` gives `source`, `built`, the totals, the rows and the areas. It counts
  afresh each time and keeps nothing. It is what the Mentor impact view reads.
- Neither is on a filter, a REST route, an ability or the feed. A row holds a mentor's key, post, account,
  name, state and `since` with the counts.

The count

- One walk, as the stats reader makes it: one query for the live mentor records and one for the live
  enrollments, the caches primed once, each read through its record class. Of an enrollment only its state,
  school, mentor and start date are held.
- The public mentors, their countries and their languages come from `WPCPM_People_Views::directory()`.
- The counting is a pure function from mentors, enrollments and a context (the time, the test schools, the
  language aliases) to the public parts, the totals, the rows and the areas. It is tested on fixtures. Only
  the read touches the database.
- The who-counts rule is the stats reader's, repeated here in the reader: that class keeps the rule
  private, and it is left as it was merged. A test gives both classes the same records and holds this
  class's three student figures at the stats class's when every enrollment names an active mentor.
- A check in the public feed's suite, beside the stats page's, holds `now` at the feed's
  `students_with_mentor` and "Students with no active mentor" at its `students_without_mentor` for that
  suite's records.
- Kept in the transient `wpcpm_mentor_impact` for one hour: `source`, `built`, the public parts and the
  totals. Counts only. The rows and the per-area list are never kept.
- Reads only: no write to the record, no email, no request to Airtable or anywhere else.
- Posts found and none read is a failed read, as in the stats reader.
- The plugin's `uninstall.php` deletes the transient.

### 7.2 The Administrator Dashboard's card (WPCredits Program Manager)

A card, Mentor impact, on the dashboard's view The program, right after Mentor engagement, drawn folded, in
that card's markup (`WPCPM_Administrators_Cards::render_mentor_impact()`):

- The count beside its title is the active mentors. The phrase after it says how many have students now.
- Six tiles: Active mentors (with students now); Without a student in the program; More than five students
  (the longest list); With a graduate (graduates who had a mentor); Students with a mentor (how many in the
  program have no active mentor); Students per mentor (the median).
- One muted line with the public page's "Students mentored to date" and how many more have not started yet.
- Its row action and the line its body ends with lead to the Mentor impact view.
- While the record is not in charge the card is not drawn. When the figures could not be counted it is
  drawn with one line that says so and names the error log.

### 7.3 The Administrator Dashboard's Mentor impact view (WPCredits Program Manager)

A view of the Administrator Dashboard, Mentor impact, at `?wpcpm_view=mentor-impact`, drawn by a new class
`WPCPM_Mentor_Impact_View` with the dashboard's own kit (`WPCPM_UI`), behind the capability the Mentors view
asks for (`WPCPM_Roles::CAP_MANAGE`):

- In the dashboard's menu it follows Mentors. The row is there only while the record is in charge. Asked
  for by its address before that, the dashboard draws its Overview, as it does for Talks.
- The head: the title, and one line with the active mentors and the students with a mentor now.
- The totals of section 6.
- One muted line on how "Without a student in the program" differs from the Mentors view's count.
- A bar in the Mentors view's shape: a filter (All, With students, Without a student, More than five
  students, With a graduate, Inactive, each with its count) and a search by the mentor's name. A search
  never narrows the filter's counts.
- One table with the columns of section 6, the most students in the program first, then by name. The order
  is fixed: the dashboard's tables have no sorting, and the filter does that work. The name is the row's one
  link and opens the mentor's card in the Mentors view.
- Under the table, the contribution areas with their mentors.
- Read-only: no form but the bar, nothing written.
- When the figures could not be counted, the view says so in one line and draws no table.

### 7.4 The block (theme)

- One server-rendered block, `wpcredits/mentor-impact-section`, with a `section` attribute and an inserter
  variation per section: `updated`, `mentors`, `mentoring`, `growth`, `teams`. It is registered as
  `wpcredits/stats-section` is: `block.json`, `render.php`, a hand-written editor script, no build step.
- `inc/mentor-impact.php` asks the filter once a request, checks the whole answer before anything is drawn
  (every count a whole number that is not negative, the three growth lists of one length with months in
  order, each area a name and a count), and prints each section as HTML on the server.
- The sections sit in the stats page's own scope and markup (`.wpc-stats`, `.cards`, `.card`, `.act-label`,
  `.chart-container`, the skills' chips), and reuse its card and updated-line functions, so
  `assets/css/stats.css` dresses them as it is. What the page needs beyond it goes in a small stylesheet of
  its own.
- Script is left for the growth chart alone: a small file of its own beside `assets/js/stats.js`, on the
  Chart.js the theme already bundles, handed only the three lists. Bars for Joined, a line for the running
  total, the stats chart's type, colors and reduced-motion rule.
- With no answer, `copies`, `unavailable` or an answer that fails the check, a section prints nothing. A
  signed-in Administrator is told why in one line, once a page; a visitor is told nothing.
- Of the stats work's files only `functions.php` changes: one more file required, one more block registered.

### 7.5 The page (theme)

- A block pattern, Mentor impact page, holds the whole page: a hero in the stats page's shape (a pill, the
  title, two lines of text and the updated line), a band with The mentors and the growth chart, a band with
  The mentoring and the contribution areas, and a last row with two links, Meet the mentors (`/mentors/`)
  and Become a mentor (`/become-a-mentor/`).
- The second line of the hero says the figures are anonymous totals from the program's records and that
  nobody is named here.
- The page is a new page at `/mentor-impact/`, titled Mentor impact, on the `page-landing` template the
  stats page uses. Made from the pattern on the live site, on the owner's yes, once both releases are out
  and the record is in charge.
- The Impact menu gains a third row, Mentor impact, shown while that page is published, by the menu's own
  rule.

Text sketch of the page:

```
[ The mentors' figures ]
Mentor impact in numbers.
Mentors from the WordPress community guide students to their first contribution. ...
Every figure is an anonymous total from the program's records. Nobody is named on this page.
Figures last updated on December 23, 2026.

THE MENTORS
[ 119 Active mentors ] [ 31 Countries they mentor from ] [ 21 Languages they mentor in ]
[ chart: today's mentors by the month they joined, and the running total ]

THE MENTORING
[ 1,167 Students mentored to date ] [ 739 Students with a mentor now ] [ 437 Graduates who had a mentor ]
Contribution areas mentors cover
( Community 62 ) ( Polyglots 55 ) ( Photos 40 ) ( Core 28 ) ( Plugins 28 ) ...

[ Meet the mentors ]  [ Become a mentor ]
```

Text sketch of the Administrator Dashboard's view:

```
Mentor impact
119 active mentors; 739 students with a mentor now.

[ 119 Active mentors ] [ 42 Without a student ] [ 18 More than five ] [ 48 With a graduate ] ...
A student counts here from Enrolled on, and test schools are left out. The Mentors view also counts ...

( All 125 ) ( With students 77 ) ( Without a student 42 ) ( More than five 18 ) ...   [ Find a mentor ]

Mentor      State    In the program  To date  Graduated  Left  Schools  Calls  Group sessions  Notes  Since
<name>      Active   12              31       15         4     3        6      2               9      Sep 2025
...

Contribution areas: Community 62, Polyglots 55, ... (3 named by fewer than five mentors, not on the page)
```

### 7.6 Branches and releases

- WPCredits Program Manager: branch `feature/mentor-impact` in the worktree `.worktrees/mentor-impact`, cut
  from local `main` at `7b6f4395`. It exists and holds this design and the reference count. Theme: the same
  branch name and worktree name, cut from local `main` at `d1e3019` when the build starts. Both hold the
  stats work, which was merged locally on 23 December and is not pushed.
- The theme side reuses the stats stylesheet, card markup, answer checks and bundled Chart.js, and the plugin
  side is tested against the stats reader. So this work can be released with the stats work or after it,
  and not before it.
- In this order, each step on the owner's yes: the stats work's own releases, or one release that carries
  both; the WPCredits Program Manager release with the reader, the card and the view; the theme release with
  the block, the pattern and the menu row; then, on the live site after the switch, the reader's answer read
  out beside the reference count, and the page made and published.
- Versions and changelog entries are written at release, the live version read first.

## 8. Privacy

- The public page names nobody and gives no figure by mentor, country or language. Every figure on it is a
  total over all mentors or all mentored students, or an area at least five mentors share.
- What goes out on the filter is the public answer and nothing else. The row per mentor leaves the reader
  only through `report()`, to a view behind `WPCPM_Roles::CAP_MANAGE`, and is never stored.
- The log line on a failed read carries no message, so no name or address can reach the log.
- Administrators already see each mentor's name, state and current students in the dashboard's Mentors
  view. The Mentor impact view adds counts about the same people to the same audience. Sponsors and mentors
  see none of it.
- No new consent is asked. Nothing new is published about any one mentor.
- Tests and fixtures use made-up mentors and schools.

## 9. How it is checked

- Tests first in each repository, in its own harness (`php bin/test-<name>.php`).
- The reader: fixtures for every rule of section 6. Among them an enrollment at a test school, a spam one, a
  removed one, one with no mentor, one naming a mentor with no record, one in the program naming an inactive
  mentor, a start month that has not come, no start date, an inactive mentor with past students, an active
  mentor with no name, a mentor naming two countries, the two spellings of one language, an area under five,
  a mentor with no `since`. Then the three answers, the transient holding counts only, the filter's answer
  holding the public keys only, and the sums of section 6.
- The check in the public feed's suite (section 7.1).
- The card: in the Administrator Dashboard's suite, beside the Mentor engagement card's. The view: a suite of
  its own, in the shape of the Mentors view's.
- The block: for one known answer, each section's HTML; an answer that fails the check draws nothing; what
  an Administrator is told; every value escaped. The chart's script in the theme's script harness.
- The page in a browser at 1440px and at 375px with no horizontal scroll, and the dashboard's card and view
  in a browser, on a local site with the reference figures standing in.
- Every suite and every check of each repository (`bin/check-references.php`, `bin/check-spelling.php`,
  `bin/check-standards.sh`, `bin/build-docs.php` in the plugin; the theme's own).
- On the live site before the page is published: the reader's answer, read without changing anything, has
  to equal the reference count run at the same moment.

## 10. Calls made here, for the owner to check

1. The row per mentor is a view of the Administrator Dashboard of its own, Mentor impact, with a row in the
   dashboard's menu after Mentors, and the card links to it (section 5). The Mentors view keeps its five
   columns and its rule.
2. A mentor on the public page is a mentor the Mentors page lists, so the two pages count alike.
3. "Students mentored to date" follows the stats page's joined rule and so leaves out 132 students who have
   a mentor and have not started.
4. "Students with a mentor now" counts a student only while the mentor named is active, as the public feed
   does. It changes no figure today.
5. The chart shows today's mentors by the month they joined. Five of its 18 months hold fewer than five
   mentors, and the bars are drawn as counted. It is another figure than the feed's mentors activated.
6. A contribution area fewer than five mentors name is not public. Each public area shows its number of
   mentors.
7. No calls, no students-per-mentor figure, no count of mentors with or without students, no hours and no
   sponsorship on the public page.
8. The page's address is `/mentor-impact/` and its menu row reads Mentor impact.
9. The dashboard card reads figures up to an hour old. The view counts afresh each time it is opened.
10. The view repeats the Engagement tab's calls, group sessions and notes beside the student counts. Its In
    the program column is counted from the enrollments, and the dashboard keeps two near counts by other
    rules (section 6), which the view explains in one line.
11. Both branches start from local `main`, which holds the stats work, so this ships with it or after it
    (section 7.6).
12. The reader repeats the stats reader's who-counts rule, with a test that holds the two together, and
    does not edit that class.
13. The theme's Program hero pattern keeps its own count of mentor accounts.

## 11. Open, for the owner

- Long lists. Seven active mentors have more than 20 students in the program, and the three longest lists
  are 131, 105 and 69 (read on the live site on 23 December at 13:08 UTC, counts only). Of the 131, 127 are
  one school's cohort that starts in January 2027, all on one mentor's record. They are 127 of the 132
  students counted as not started yet, and the same record has four students who started in July 2026. As
  designed every list counts as mentoring, so those 127 are in "Students with a mentor now". If such a list
  is a holding place until the students are matched, the record is where to say so: an enrollment that
  names no mentor, or one that names an inactive record, counts as waiting for a mentor (call 4), and this
  page and the public feed follow. For those 127 it would take "Students with a mentor now" from 739 to 612.
  The build is the same either way, and the change is the owner's to make on the site. The other long lists
  have not been looked at.
- The release that carries the reader, and its order after the stats work. The two candidate branches of
  the WPCredits Program Manager have both moved away from `main`. The build is planned without the answer,
  and the release steps wait for it.

## 12. Left to the builder

File and method names beyond those given, the fixture format, the transient's shape, the tiles' exact words,
how the view lays out the totals, the menu row's icon, the hero's wording and whether it carries an
illustration, how the editor previews a section, and the stylesheet's small additions. The look is checked
in a browser against the stats page.

## 13. As built, where it differs

Five things were built differently from the sections above. The owner approved the sections above, not these.
The first is the owner's to decide; the other four are the builder's calls, written down so the owner can
overrule them.

1. The table of mentors has ten columns and no Since (sections 6 and 7.5 list it). With an eleventh column the
   table needs about 983px of the dashboard's main area, and a wide table stops stacking at 880px, so the
   table ran out of the page in windows of about 1200 to 1300px. The kit has no scroll box and no wider
   threshold. Without Since the table fits from 880px. The Mentors view and the mentor's card show the day.
   The reader still hands each row its `since` and `post_id`, and the view reads neither. Putting the day
   back needs a narrower table or a new threshold in the kit.
2. No cell and no tile holds a hyphen alone (section 6 says "A dash" for a record with no account, and the
   plan says a hyphen for no median). WordPress's texturizer draws a lone hyphen as an en dash on the page.
   No median is the word "None". The three engagement cells are blank for a record with no account, or with
   an account the Engagement tab has no row for, and a muted line above the table says so.
3. The growth section prints nothing when no public mentor has a month of joining. The stats page prints its
   heading over an empty chart in that case.
4. The page's two buttons ask for their addresses: the mentors' page from the site's own address, and the
   mentor application from `wpcredits_mentor_application_url()`, which follows the plugin's form page when
   it is published at another address.
5. A `since` after the year 9999 is no moment, as one before 2000 is none: the mentor counts in the cards and
   is in no month of the chart. Months are compared as text, and a year of five digits would sort before
   this month.


## 14. Each student once, from their start day (28 December 2026)

The owner was asked on 28 December 2026: "Should mentor impact count as the stats page now does: each student
once, from their start day?" The answer was "Do recommend, follow stats page". This section is that change. It
replaces the student rules of section 6, the two bullets of section 7.1 on who counts and on the public feed,
and calls 3, 4 and 12 of section 10. The mentors, the growth chart, the contribution areas, the three answers
and the pages are as they were.

### Why

The stats page changed in the WPCredits Program Manager 1.123.125: every student is counted once, also with a
second track, and only from the day they start. The reader of 23 December counted enrollments, took a start
by its month, and counted a student as in the program whatever the start, as the public feed does. Once the
branch held `main`, two checks of `bin/test-mentor-impact.php` failed on the suite's own records: 15 students
in the program against the stats page's 14, and 17, 15 and 3 for the three student figures against 19, 14
and 3. Section 2 says the three figures can never read higher than the stats page's, so the reader follows.

### Who is a student

A student is a person, not an enrollment. The reader numbers people as the stats reader does:

- the account an enrollment belongs to;
- for an enrollment with no account, the account that holds its address among the counted enrollments, when
  exactly one account holds it;
- otherwise the address;
- an enrollment with neither is a person of its own.

The number is made in the read and is all the count sees of a person. `build()` takes it as `person` on each
enrollment, as `WPCPM_Program_Stats::build()` does, and an enrollment without one is a person of its own.

An enrollment counts when it is live, not spam and not at a test school, its state is Joined, and its start
day has come, by the UTC day. A Graduated enrollment counts whatever its start. A start that is no date is no
day to wait for, so the state alone says it. The reader asks `WPCPM_Program_Stats::starts_later()`, as the
public feed does. An enrollment is under way when it counts and is Enrolled, Paused or Pending graduation.

### The totals

Each figure counts a student once.

| Figure | Rule |
|---|---|
| Students mentored to date | Has an enrollment that counts and names a mentor |
| Students with a mentor now | Has an enrollment under way that names an active mentor record |
| Graduates who had a mentor | Has a Graduated enrollment that names a mentor |
| Students with no active mentor | Has an enrollment under way, and is not in "Students with a mentor now" |
| ... naming an inactive mentor | Of them, has an enrollment under way that names an inactive record |
| ... naming a mentor with no record | Of the rest, has one that names a mentor with no live record |
| ... naming no mentor | The rest |
| Not started yet | Has a Joined enrollment that names a mentor, and is not in "Students mentored to date" |
| Students of no record | Has a Joined enrollment, whatever its start, that names a mentor with no live record |

"With students now", "Without a student in the program", "With more than five students", "The longest list",
"Students per mentor" and "With a graduate" are counted from the rows below, as before.

### The row per mentor

Each column counts the mentor's students once.

| Column | Rule |
|---|---|
| In the program | Students with an enrollment under way that names this mentor |
| To date | Students with a Joined enrollment that names this mentor, whatever its start |
| Graduated | Of those, the ones with a Graduated enrollment that names this mentor |
| Left | Of those, the ones with a Dropped out or Did not complete enrollment that names this mentor |
| Schools | Distinct schools of the enrollments behind To date |

A student who names two mentors is in both rows. A student can be in two columns of one row, for example
Graduated on one track and In the program on a second one with the same mentor. A student who has a mentor
and has not started is in To date and in no other column, so To date less the other three shows how many of a
mentor's students are still to start. The view says so in one line above the table.

### What holds, and is tested

- The students in the program are the stats page's, for the same records: "Students with a mentor now" and
  "Students with no active mentor" together are its "Students currently in the program".
- "Students mentored to date" is never over the stats page's joined figure, and "Graduates who had a mentor"
  never over its graduates. With every enrollment naming an active mentor, the three student figures are the
  stats page's three.
- The three kinds with no active mentor add up to "Students with no active mentor".
- The active rows' In the program adds up to "Students with a mentor now", or to more when a student is under
  way with two active mentors.
- The rows' Graduated, plus the graduates naming a mentor with no record, is "Graduates who had a mentor", or
  more when a graduate names two mentors.
- The rows' To date, plus the students of no record, is "Students mentored to date" plus "Not started yet",
  or more when a student names two mentors.
- Each row's To date is at least each of its three parts.
- On the stand-in site of the public feed's suite, the reader and the stats reader number people alike: the
  students in the program are the same number, also on the day one enrollment starts tomorrow. "Students with
  a mentor now" is never over the feed's `students_with_mentor`, which counts enrollments and counts a later
  start.

### On the live record

Read on the live site on 28 December 2026 at 10:51 UTC, without changing anything, counts only.

| | Rule of 23 December | This section |
|---|---|---|
| Students in the program | 763 | 634 |
| Students mentored to date | 1,168 | 1,167 |
| Students with a mentor now | 737 | 608 |
| Graduates who had a mentor | 437 | 437 |

The stats page's rule gives 1,203 joined, 634 in the program and 444 graduates for the same record.

- 129 enrollments are Enrolled, Paused or Pending graduation and start after that day. All 129 name an active
  mentor. They are the difference in the two "now" figures, and they count from their start day.
- 1,550 enrollments count, of 1,547 people. Three people have two or more of them. One has two that are
  Joined. Nobody has two under way, and nobody's Joined enrollments name two mentors. Counting people moves
  "Students mentored to date" by one.
- No Joined enrollment is without a start date, and none has a start month that has come while its day has
  not.

### Calls made here, for the owner to check

1. To date keeps counting whatever the start, as section 6 had it. A mentor's students who are still to start
   are then the gap between To date and the other three columns. The table gets no eleventh column, for the
   reason section 13 gives for Since.
2. A student in the program with no active mentor is counted under one kind: an inactive mentor first, then a
   mentor with no record, then no mentor.
3. A student who names two mentors is in both rows, so the rows can add up to more than the totals.
4. The reader repeats the stats reader's numbering of people, since that class keeps it private and is not
   edited. The check on the feed suite's stand-in site holds the two together.
5. "Not started yet" counts every student named for a mentor on a Joined enrollment who is not mentored yet.
   A Dropped out enrollment with a start still to come is one of them, as it was before.
6. The public page's words and the theme do not change. The public figures keep their names and their shape.
7. The reference count beside this design follows this section, so that the last check of section 9 can still
   be made.

### What it settles of section 11

The first open item asked whether a long list of students who have not started is mentoring. With this rule a
student is in "Students with a mentor now" from their start day, so the 129 above are not in it today.
