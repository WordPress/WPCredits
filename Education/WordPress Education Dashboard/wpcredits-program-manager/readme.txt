=== WPCredits Program Manager ===
Contributors: gomp
Tags: members, roles, education, wordpress-credits
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.123.190
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Runs the WPCredits program on WordPress for five audiences - Students, Mentors, Institutions, Sponsors and Administrators - plus a Tools section, with role-based access and the program's records kept on the site.

== Description ==

The plugin is organized around five audiences:

1. **Students** - the Student role, the registration form, account creation, and the Student Report Card, a private page with each student's program details and their assigned mentor. **Built.**
2. **Mentors** - the Mentor role, account creation, the Mentor Report Card, a private page listing each mentor's assigned students, and the public mentor application form with its review on the Administrator Dashboard. **Built.**
3. **Institutions** - the Institution role, the institution records, account creation, the Institution Dashboard with its roster, student imports and semester reports, the public institution application form, the Collaboration Agreement, and the institution queues on the Administrator Dashboard. **Built.**
4. **Sponsors** - the Sponsor role, the sponsor records kept on the site, account creation, the Sponsor Dashboard, the public sponsor application form, the sponsors' guide, the public sponsors feed, and the sponsor queues on the Administrator Dashboard. **Built.**
5. **Administrators** - the people who manage the program: the built-in WordPress Administrator role, granted the program capabilities.

Students, Mentors, Institutions and Sponsors each get a custom role cloned from **Subscriber**, plus one marker capability that controls which content they can read. Administrators can read every level.

The tools for running the program are pages of the Administrator Dashboard too: the **Track Builder**, the Mentor Status Checker, the emails the site sends, the notices, and the settings. In wp-admin, only the settings **Security**, **Mail** and **Advanced** are left.

= Roles and capabilities =

| Audience | Role slug | Marker capability |
| --- | --- | --- |
| Students | `wpcpm_student` | `wpcpm_view_student_content` |
| Mentors | `wpcpm_mentor` | `wpcpm_view_mentor_content` |
| Institutions | `wpcpm_institution` | `wpcpm_view_institution_content` |
| Sponsors | `wpcpm_sponsor` | `wpcpm_view_sponsor_content` |
| Administrators | `administrator` | `wpcpm_manage_program` + every marker capability above |

Role slugs are prefixed on purpose. Bare `student` and `teacher` slugs are commonly claimed by LMS plugins, and sharing a role slug means sharing its capability set.

= Tools: Header notices =

One notice per audience - Students, Mentors, Institutions, Sponsors, Administrators. **WPCredits Program > Tools > Header notices** puts them all on one screen, each with its own editor, whether it is showing, and a single Save button under the lot.

**Each notice is a classic `wp_editor()` box, stored as HTML in one option.** Not `teeny`, so the media button and the kitchen-sink row are both there: a notice is written in the same place it is read about, and saving all of them is one press rather than five round trips through a post editor.

Notices were posts on the block editor until 1.22.0. The upgrade migrates each body through `do_blocks()` into the option once - that is the last moment anything knows it was block markup - and leaves the old posts alone; `uninstall.php` removes them with everything else. Nobody's words are deleted as a side effect of an upgrade.

Rendered `wpautop()` → `wp_kses_post()`. Images are capped in height on the front end and buttons scaled down - a notice is read at a glance, and markup that expects a full column of page will not get one.

Empty a notice to stop it showing; there is no separate switch.

An empty notice is off. There is no separate switch, because a switch is one more thing to leave in the wrong position.

**Anyone in two audiences sees both notices.** An administrator who also mentors gets the mentor notice and the administrator one, mentor first - they are reading as a mentor most of the time. The alternative, showing only the "most specific" audience, would withhold a notice from exactly the people holding two roles, who are the likeliest to need it. Audience membership uses the same tests the dashboards do, so an administrator matched to a mentor's record counts as a mentor even though the site never gives them the role.

Links and simple emphasis survive; scripts and other markup are stripped **on save**, so nothing dangerous is stored rather than merely hidden at render time.

Prepended to the page's content, so a notice appears at the top of the page somebody is on rather than above the site header. A theme that wants them elsewhere can return false from `wpcpm_notices_auto_render` and call `WPCPM_Notices::render()` itself. Filter `wpcpm_current_notices` to change what a given person is shown.

= The program's records =

The site keeps the program's records itself: students, mentors, institutions, sponsors, agreements and reports. It sends nothing to an outside base and reads nothing from one.

A person joins through a form on the site, and an Administrator decides. Each form leads to an account:

* A student registers, and the site makes the account and the student's enrollment.
* A person applies as a mentor, completes the *WordPress Credits Mentor's Course*, and an Administrator makes them a mentor.
* An institution or a sponsor applies, and an Administrator approves it.

Accounts are created with a random password. An invitation carries the link to set one. No account is ever deleted when somebody leaves the program: they lose the role, and with it access to that level's content, unless the settings say to leave it in place. Administrators' roles are never modified.

= Content access levels =

Every post and page gets a **Program access** control in the editor sidebar with seven options: Public, Student level, Mentor level, Institution level, Sponsor level, Students and mentors, and Administrators only. A post with no explicit level is public.

Gating is applied in six places: front-end listings (restricted posts are filtered out), direct URL access (logged-out visitors go to the login form, logged-in users get an explanation), the rendered content and excerpt, the content and excerpt in feeds, the oEmbed response (a post the public cannot read is not embedded, so its title and author stay private), and the REST API.

= Mentors =

**The mentor page.** Activation creates a page called *Mentor Report Card* at `/mentor-dashboard/`, gated to Mentor level, containing the *Mentor Report Card* block. There is one page, not one per mentor: it renders against the logged-in user, so every mentor sees only their own students and no mentor can reach another's list by guessing a URL. Administrators can inspect any mentor's view with the *Viewing as mentor* control. An administrator who is also an active mentor sees their own students by default and appears in that switcher like anyone else - the site never gives an administrator the Mentor role, so they are recognized by their link to a mentor's record instead.

A side menu opens one view at a time: **Overview**, **My students**, **Calls**, **Availability**, **Events**, **Program updates** and **Tools and resources**. Each student gets a card with their photo, name and status, and the details, report and notes that belong to them.

= Current and past students =

The list of students is split in two. **Currently mentoring** lists the students a mentor is working with now, ordered by internship end date - soonest deadline first, unknown dates last. **Past students** is a separate, collapsed section for students whose mentoring has finished, ordered most recently finished first. Their details and notes are kept for reference.

Which is which comes from the student's status, not from their end date: a student can be past their end date and still being mentored, or have graduated early.

= Call notes =

Each student carries a running history of notes - one per call, typically - so a mentor can see what was discussed and when. Notes are written and read on the student's own card: type into **Add a note**, press **Save note**, and it appears at the top of the list stamped with the date, time and author. The collapsed row shows a note count, so it is obvious at a glance who has been spoken to and who has not.

A mentor can delete their own notes; an Administrator can delete any. Nobody can delete a colleague's record of a call. There is no editing - correct a mistake by deleting and writing again.

**Past students cannot receive new notes.** A student who has graduated is not going to be called again, so the *Add a note* form is not shown for anyone in the Past students section, and a request to add one is refused rather than merely hidden. Their existing history stays readable, and still deletable.

**Who can see them.** Only mentors that student is actually assigned to, plus administrators. The check is made against the mentor's own student list on every read and every write, so a mentor cannot reach notes for somebody else's student even by crafting a request. A note for a whole group session is the one exception: the mentor whose session it was may write it for everybody who was on it, a student since moved to another mentor included.

**Where they live.** In their own private post type, apart from the lists the site builds from its records, so building a list again never touches a note. They are removed only when the plugin is uninstalled.

= Call calendar =

Students book their own mentor calls, from hours the mentor has set. A mentor who has set no availability offers nothing - the calendar is never a guess at when somebody might be free.

**The mentor sets their hours first.** *Your availability for calls*, on the mentor dashboard, takes a weekly pattern - two ranges per day, so a morning can be split from an afternoon - plus the call length, the shortest notice they will accept, how far ahead students may book, how many calls one student may hold at once, days away, and an optional note shown above the slots. The panel says how many slots that opens right now, so a schedule can be checked before anyone books against it.

**Students pick from a month calendar.** Days with something open are marked with a count and lead to that day's times. Booking is one press, with an optional note about what they would like to discuss. Both people get an email, and both can cancel - which puts the slot straight back on the calendar.

**Timezones are the point of most of this.** The program runs across a dozen countries, so a single clock would be wrong for nearly everybody. A mentor's hours are stored in the mentor's own timezone, because that is the clock they mean when they say "mornings". Every time is then shown to whoever is reading it on *their* timezone, chosen once and remembered; a student who has never chosen is offered their device's timezone rather than having it applied silently. A mentor looking at a booking also sees what time it is for the student, so a call is not rescheduled over a misunderstanding.

Daylight saving is handled rather than hoped for. Nothing is offered inside an hour the clocks skip, and on the night an hour repeats a wall-clock time is offered once, not twice - "Sunday 03:00" is one appointment, and two identical buttons would be a coin toss.

**Two students cannot take the same slot.** Booking holds a short database-level lock and re-checks the slot inside it; the insert is then checked against the table for a clash, and the later of two bookings is undone and its owner told to pick again. A slot that is taken, blocked, in the past, or inside the mentor's notice period is never generated in the first place, so no screen has to decide what to gray out and two screens cannot disagree.

**Nothing here needs JavaScript.** Months and days are links and booking is a form post. The one script offers the browser's timezone to somebody who has not set one.

Past students cannot book, for the reason they cannot receive new notes. Administrators can book on a student's behalf, which a student locked out of their account still needs. Calls live in their own private post type, and canceling keeps the record rather than erasing it.

= Each student collapses =

A mentor with sixty students needs a list they can scan, so each student starts collapsed. The row always shows their photo, name, status, institution and internship end date; opening it reveals the full details table.

It is a native disclosure, so it works with JavaScript switched off, responds to the keyboard, and is announced properly by screen readers. **Expand all** and **Collapse all** buttons appear above the list when scripting is available, and printing opens everything first so a printed list is never half-empty. A mentor with exactly one student gets that student already open, since collapsing a list of one helps nobody.

Note that some browsers do not search inside collapsed sections with Ctrl+F. Use **Expand all** first if you are looking for something specific.

= The mentor's landing page =

Mentors have Subscriber-level accounts, so wp-admin shows them nothing they can use. By default the *Mentor Report Card* page therefore acts as their dashboard:

* Logging in takes them straight there.
* It replaces the wp-admin Dashboard, so a bookmark or a `/wp-admin/` link lands on it too.
* A **Mentor Report Card** link sits in the toolbar, so they can get back from anywhere on the site.

Three deliberate exceptions. A mentor who followed a link to a specific page and was sent through the login form still ends up at **that** page, not the dashboard. `profile.php` is left alone, so they can still change their own password and name. And an account that also holds an editor or author role is never redirected, since it has a real reason to be in wp-admin. Administrators are unaffected throughout, and get the same toolbar link for inspecting the page.

Turn the whole behavior off with **Mentor landing page**, on the Students and mentors tab of **WPCredits Program > Settings**.

= Profile photos =

Photos come from the person's WordPress.org profile. WordPress.org serves them through Gravatar, keyed on a hash of the *wordpress.org* account email - which this plugin never sees, so the hash cannot be worked out locally. Rather than scraping each profile page or caching a hash that goes stale the moment someone changes their picture, the plugin uses wordpress.org's own username-to-avatar redirect (`grav-redirect.php`). For anyone with no WordPress.org profile recorded, it falls back to a Gravatar of their program email address.

= Nothing is silently hidden =

Fields are **never dropped when empty**. A blank value shows a muted "Not set" instead of the row disappearing, because a silently dropped row is indistinguishable from the page having forgotten the field.

This surfaces real data problems. For instance, a student whose WordPress.org profile reads `https://someone.blog/` has put a personal blog in that column: there is no WordPress.org username to extract, so the plugin shows "Not set" rather than inventing a handle from the hostname.

= Students =

**The student page.** Activation creates a page called *Student Report Card* at `/student-dashboard/`, gated to Student level. It renders against the logged-in user, so each student sees only their own. A side menu opens one view at a time: **Overview**, **My programs**, **Report form**, **My mentor**, **AI Mentor** when the program offers it, **Events**, **Program updates** and **Tools and resources**.

What a student can change about themselves is asked on the report form, so no detail is written from two places.

= Reaching the dashboards =

Administrators see a **Dashboards** menu in the toolbar holding every dashboard they can reach. A mentor or student with one page gets a direct link to it instead, and somebody who is both gets both, each labeled as theirs.

= The mentor's contact details =

The student page shows the mentor assigned to them, with enough detail to actually reach them: name, email, Slack, WordPress.org, website and GitHub, plus their job line, location and contributor teams.

The name and the email address come from the mentor's record on the site. **Everything else is read from the mentor's WordPress.org profile**, kept for a while and shared by every student assigned to them. The profile never overwrites a value the record holds. A mentor whose profile cannot be read keeps the details from their record.

= Tools: Mentor Status Checker =

**WPCredits Program > Tools > Mentor Status Checker** reads the mentor applications an Administrator has selected, looks up each applicant's WordPress.org history, and makes a mentor of each one who has completed the *WordPress Credits Mentor's Course*, once **Make mentors from applications** is on.

* **Report only** is the default and never makes a mentor. A separate button promotes, and each row also has its own **Promote**.
* An applicant whose history is longer than the page cap is reported as *could not check*, never as *not completed* - a false negative would leave them waiting.
* The completion phrase and the course link must appear in the **same** history entry, so somebody who merely blogged about the course is not counted as having taken it.
* Runs are batched, with a progress bar, live counts and an ETA. The whole queue is listed up front and each row resolves in place, so the screen is never blank while work is happening.
* A daily automatic run is available, off by default - as is letting that run promote.
* **A Slack message after every promotion**, once a Slack incoming webhook is saved in the tool's settings: one message per run or press, calling the channel and naming each new mentor, with their WordPress.org profile and, where their profile shows one, their Slack name, so an administrator adds them to the mentors' channel. A message Slack refuses is kept and sent with the next one.

`wp wpcredits check_mentors [--promote]` does the same from the command line.

= Credits =

Wapuu, the mascot in two pictures of the Events page, is the original design by Kazuko Kaneuchi, licensed under the GPL, version 2 or later.

== Installation ==

1. Upload and activate the plugin. Activation registers the roles, grants the program capabilities to Administrator, and creates the *Mentor Report Card* page.
2. Go to **WPCredits Program > Settings** and check each tab.
3. Follow the Administrator guide in `docs/` to take in institutions, mentors and students.

== Frequently Asked Questions ==

= When is somebody emailed an invitation? =

When you send it, or when you turn on **Invitation emails** in the settings. A mentor made from an application is always invited, except an Administrator and while the account is not yet confirmed as the person's.

= What happens when a mentor stops mentoring? =

Their Mentor role is removed and their student list cleared, so they can no longer read Mentor-level content. The account itself is kept. A setting leaves the role in place instead.

= Can mentors see each other's students? =

No. The page renders against the logged-in user. Only accounts with `wpcpm_manage_program` - Administrators - can view another mentor's list.

= Does uninstalling delete the mentor accounts? =

No. Uninstall removes settings, sync state, access-level meta, the last sign-in and last visit the site records for every account, and the custom roles, and moves affected accounts to Subscriber. Sponsor offers, their code pools and the pools' locks, the claims meta on every account, the yearly reports written for sponsors, and the online events sponsors plan with the program, with who joined each and the events' locks, are deleted with them. Accounts are never deleted.

= Does Claude access need pretty permalinks? =

Yes. A password named for Claude access reaches the site only at the REST address under /wp-json/, so the site must use pretty permalinks. On a site without them, where the REST API is reached through ?rest_route= instead, Claude cannot connect.

== Screenshots ==

1. The Overview, with what waits for a decision, the syncs, the tools and the way to Settings.
2. The Mentors list on the Administrator Dashboard, with what to do for the mentors you select.
3. A mentor's *Mentor Report Card*.
4. The Program access control in the editor.

== Changelog ==

= 1.123.190 =

**Tools and resources** is a store to pick a tool from, on every dashboard.

* WordPress Playground stands first: a whole WordPress site in the browser, with no account. It has a page of its own with six Blueprints to start from, six things to open right away, how to keep the work, and how to make a Blueprint.
* The free tools of WordPress.org follow, each with its picture and a button: the Block Pattern Directory, the WordPress Photo Directory, Openverse, Translate WordPress, Create Block Theme and Plugin Check.
* Offers from sponsors are in the store too. Once a student or a mentor has a code, it stands in the offer's own row with its **Copy** button, and **How to use it** holds the instructions. The separate list **Your codes** is gone from the two Report Cards.
* The links an Administrator adds to the group **Tools** stand under **From the program**. Every built-in tool can be hidden under **All links**.
* Slack and the guides come last, side by side.
* **Copy** beside a sponsor's code copies the code. It said "Copied." and copied nothing, unless the code was a link.
* The pictures on the **Events** page are larger again. Under **Online** the cup is larger and steams, and now and then The Owl knocks on her screen or turns her head upside down. Nothing moves for anyone who asked their device for less motion.

= 1.123.189 =

The dashboards take less room over their content, and the list of events on the Events page of the Student Report Card starts higher.

* The next event and its picture take less room. They stand in the two columns of the list under them, so on a wide screen the picture is near the middle and not at the far edge.
* How long it is until the event stands beside its title. On a phone it stays under it.
* On a tablet the picture stands beside the words, and a date that takes two lines is readable to its first letter.
* The sentence under the page's title is gone: the tabs say the same.
* No dashboard shows its own name over the page's title any more. A screen reader still reads it as the page's main heading.
* For Administrators, **Viewing as student**, **Viewing as mentor** and **Viewing as institution** stand beside the page's title where there is room for both, and under it otherwise. **Open the enrollment card** is next to the first.
* The Overview of the Sponsor Dashboard says since when the company has been a sponsor, under its name.

= 1.123.188 =

The Events page also shows the WordPress groups near the student's school, so a student with no event near them still finds people to meet. This is part of the events of the WordPress community, and it is off while they are.

* Under the events near the school are up to six WordPress groups that met in the last 90 days, the nearest first. Each has its name, its city, the day it last met and a link to its page.
* If no group is within 100 km, the page shows groups in the country instead, the one that met last on top. If the site does not know where the school's city is, the events near it are in the tab of the country, and the groups are under them.
* When nothing is near, **Find a WordPress group** leads to these groups. Without them, it opens the groups' page on WordPress.org, as before.
* The groups come from the public events dashboard of the WordPress Community Team, https://wordpress.github.io/wp-events-dashboard/. Thank you to the team for making it and keeping it open. The site reads it once a day.
* The site keeps a group's name, address, place and the day it last met. It keeps nothing about the people who run a group.
* A list of groups that is more than seven days old is not shown.
* The card **WordPress community events** in **Settings**, **Sponsors** has the groups as one more list, and **Site checks** says when they could not be read.
* The Student guide and the Administrator guide say how it works.

= 1.123.187 =

Students can find the events of the WordPress community on their Student Report Card. This is switched off until an Administrator switches it on.

* **Events** then has a tab for each kind: **Coming up**, the events near the student's school, those in its country, **WordCamps**, **Online** and **Program** for the program's own. Each tab is an address of its own and works without JavaScript.
* **Coming up** opens with The Owl and Wapuu. On the other tabs the next event is on top, with its day, its time if it has one and a picture, and **WordCamps** has the next flagship there. The events follow as tickets, six on **Coming up** and twenty on the other tabs, and **Show more** brings the next ones.
* Each event has a button to its own page, where the student signs up. The site keeps no record of who signs up.
* If events show a time, the line under them names the time zone.
* If nothing is near, the page says how many events are online and links to all WordPress groups. A list that is more than seven days old is not shown.
* An Administrator who opens a student's card sees the same events on the student's clock, with buttons that sign nobody up.
* The switch is in **Settings**, **Sponsors**, on the card **WordPress community events**. The card says when the site last read the lists from WordPress.org and WordCamp.org and how many events each has. Of a WordCamp the site keeps its title, its days, its place and its address, and nothing about its organizers.
* While it is on, **Site checks** has a line for it, which needs a look when one of the lists had no good answer for two days.
* The Student guide, the Mentor guide and the Administrator guide say how it works.
* Style sheets: the report form has a sheet of its own, the Sponsor Dashboard loads no sheet of the Administrators', and the sheets of a page always come in one order. No page looks different.
* Guides: the limit of ten versions is for the published guide pages only. A draft at a guide's address keeps all of its versions.
* Translations: the words approved since the last version.

= 1.123.186 =

The dashboards open faster, and they look and count as before.

* Each page of the Administrator Dashboard worked out the figures of the whole program, for its side menu. Now a page reads what it shows and what the menu shows, and reads it once. In a test on a copy of the site, these pages opened in about half the time or less.
* **My students** on the Mentor Report Card took over half a minute in that test for a mentor with about 200 students. Now it takes one second.
* The Sponsor Dashboard opens faster too.
* The figures are worked out anew each time a page opens, as before. Nothing is kept from one page to the next.
* Each of the five guide pages keeps its last ten versions. WordPress deletes the older ones the next time the guide is saved.

= 1.123.185 =

Code that nothing used any more is gone, and a mentor can delete their own note about a group session.

* A mentor's note for a whole group session could not be deleted once the first student on it had another mentor. Now it can, as long as one of its students is still theirs.
* 75 functions and constants that earlier redesigns left behind are gone.
* So are the style rules no page used, in eight stylesheets.
* Translations: the words approved since the last version in German and English (UK).

= 1.123.184 =

**Partnerships** says how many of a school's students have gone quiet, and a graduate's Student Report Card invites them to become a mentor.

* A school's row in **Partnerships** shows how many of its students are on **Students gone quiet**. Its **Partnership** page shows it too, with a link to those students. The file has the column "Quiet students".
* **Students gone quiet** can be narrowed to one institution.
* A graduate finds **Become a mentor** on the **Overview** of their Student Report Card, with a button to the application form. While an application of theirs is under way, the card says where it is. A graduate who is a mentor already does not see it.
* **Mentor applications** marks an applicant who graduated from the program. The application shows their track, the day they graduated and a link to their page.
* A student who graduated or left the program is no longer asked under **Waiting for you** to start the report form or to book a first call. One who waits for graduation is asked for the report form alone, while nothing is saved in it.
* If sending the email about new semester report drafts ever stops the daily job, the next day's run drafts the reports first, so they still come.

= 1.123.183 =

The **Cohort timeline** counts how many students each mentor can take. Before, every mentor counted as three.

* Mentors say how many students they can take on their Mentor Report Card, under **Availability**. An Administrator can change the number on the mentor's page. A mentor who has not said a number counts as **Students per mentor** in Settings.
* A mentor who is away for more than half of a month gives no places that month.
* Students who only wait for graduation need no mentor, so they are no longer counted. The page says how many they are.
* All active mentors count, the Administrators who mentor among them.
* The figures show how many places are free, how many mentors are full and how many are sponsored. Below them stands how many applicants take the mentors' course and how many applications wait for a decision.
* The date at the top is the day the students were last read. An empty list of students no longer holds it back.
* In a right-to-left language the chart runs from right to left.

= 1.123.182 =

When the site drafts several semester reports on one day, one email lists them. Before, each draft was an email of its own, ten on the first day after a semester.

* The new email is **Semester reports drafted**. It has a line for each draft: the institution, the semester, how many students were still in progress, and the link. Administrators can edit it under **Emails**.
* One draft on a day still comes in the email **Semester report drafted**.
* A run that the server cuts short, or an email that cannot be sent, no longer leaves a draft nobody was told of: the next run tells of it.
* On a phone, in a right-to-left language, **Add a note** in **My students** stands under the student's name again.

= 1.123.181 =

Three accessibility points on the dashboards. The lists look as they did.

* In an institution's list of students the name is a link of its own, beside the line that opens the row. Before, it stood inside that line, where a screen reader may not say it. **Add a note** in **My students** has the same change.
* Names in that list and the "How to do this" links in a card's head are easier to press: at least 24 pixels high.
* The words of the **Question waiting** tag are darker.
* A new check looks for a link, a button or a field inside a line that opens and closes, on every page the tests draw.
* "Congo (Democratic Republic)", "Congo, Dem. Rep." and "Congo (DR)" no longer add that country a second time.

= 1.123.180 =

Each dashboard, Report Card and guide page asks for the stylesheets it uses. Before, it also loaded those of the other dashboards. No page looks different.

* Rules that more than one dashboard uses stand in the stylesheet they all load.
* Cohort timeline and the AI Mentor's transcripts load their own stylesheet only when they are shown.
* A new check holds a limit on how much style each dashboard may load.
* A country typed by a short name, as "UK" or "UAE", goes on the forms by its full name.
* A second name typed in brackets, as in "Turkey (Türkiye)", or the two names of a listed country the other way round, no longer adds a country twice. "Congo" and "Congo (DRC)" are two countries.
* A public form that is closed because the list of countries is empty now links an Administrator to **Public forms**.

= 1.123.179 =

The institutions' record stays on the site for good: the code that read it from Airtable, or could give it back, is gone.

* The Institutions check, the approval of an application, the Collaboration Agreement and the details of an institution work with the site's own record only, as they have since the switch. No screen looks different.
* The setting that gave the institutions' record to the site, and the commands institutions_import and institutions_seed, are removed.
* A country typed under a second name of one that was taken off the forms, or as "Türkiye", is recognized instead of added twice.
* In the list of added countries, a country with its own Administrator says so.
* A public form that is closed because the list of countries is empty now tells an Administrator where to add the first one.
* "Need help?" no longer speaks of the passages it reads. When they leave a part of a question open, it says that it does not have that answer.

= 1.123.178 =

An Administrator can add a country the forms are missing, and two tools that only worked with Airtable are gone.

* Settings, Public forms has a new place, Countries on the forms. Type the name, choose its region and press Add to the list: every form that asks for a country offers it at once. A second name of a listed one, such as "USA", is recognized. An added country can be taken off again, and a record that has it keeps it.
* The Student Duplicate Finder and the box that moved the sponsors onto the site are removed, with their settings. Neither has been on a screen since the site keeps the records itself. The daily job deletes what the finder had kept of its last check.
* The program figures count three more mentors activated in December 2026: the ones who were on Airtable's own list.
* The summary of a form that was refused has the red sign on the dashboards too.
* In an answer, an address is a link also when a word in another script follows it without a space.

= 1.123.177 =

What a press came to is said in plain words and in one look on every page, an answer links the pages it names, and the owl flies to it.

* After a press, the message stands in a tinted box with a sign: green for done, orange for something left to do, red for refused, blue for a note. The colored bar at its side and the black frame around it are gone, on every dashboard and on the public forms.
* On the Administrators' pages the email an applicant gets first is called by what it holds, the confirmation link. The button, the question before it, the message after it and the history all say so.
* In the AI Mentor and in Need help?, a page of the site that an answer names is a link to that page. So is an address on WordPress.org. The AI Mentor and Need help? also know the addresses of the public forms and the dashboards, so an answer can send a person straight there.
* When a question is asked, the owl flies from its seat to the line where the answer will appear, and in the AI Mentor back again once the answer is there. Nothing flies for a person who asked their device for less movement.

= 1.123.176 =

A sponsor's account no longer reaches the site's page templates.

* A person who writes posts for a sponsor can neither read the site's page templates nor choose one for a post. They write, save and send their posts as before.

= 1.123.175 =

What needs a decision stands out on every page, and applications show how far they are.

* Every decision that is yours on the **Administrator Dashboard** is an orange notice with **Needs you**: applications of schools and sponsors, Collaboration Agreements, requests from institutions, interest from students, and the posts, offers and events of sponsors. So is the approval of a semester report, on the report's own pages. One that waits for somebody else has no notice.
* The application of a school or a sponsor, and a student's registration, show their three steps, with the one they are at marked.
* On a school's or a sponsor's own pages, what came back with a note is an orange notice too. So is a student's question that waits for a mentor's answer.
* The email that confirms an application to mentor says what its link is for: so that the program can write to them about the application.

= 1.123.174 =

Approving a mentor is one clear press, on the list and on the application's page.

* **Select for the course** is now **Approve**, and **The course is completed** is now **Make active mentor**.
* **Approve** is on every row of **Mentor applications** that needs you. It opens the application with its question open, over the answers.
* An applicant who has not confirmed their email address can be approved too. The page says so, and asks you to do it only if you know that the address is theirs. **Ask for more information** and **Decline** still wait.
* **Decide** is an orange notice while the decision is yours, on the page of a mentor application and of a student registration.
* Each application shows its three steps: you approve, they complete the course, active mentor. The one it is at is marked.
* The screens, the settings and the guide say approved where they said selected. The emails to applicants keep their words, but for one sentence: the acknowledgement no longer says that nothing happens until the address is confirmed.
* The card **Partners page** under **Settings**, **Sponsors** says that the page was not made public when it has a password or limited **Program access**.

= 1.123.173 =

The sponsor application says nothing of the levels while the Partners page is not public.

* The question about the level, and what each level includes, show only while everybody can read the Partners page. Once it is published they come back by themselves.
* The card **Partners page** under **Settings**, **Sponsors** says what publishing and hiding the page do to the application. A page with a password or limited **Program access** cannot be published there, and the card says why.
* An application sent without the question is taken as not answered. Applications already sent keep their answer.
* A long word beside the owl stays inside its box at very large text on a phone.

= 1.123.172 =

The owl sits in both chats from the start.

* The AI Mentor and **Need help?** open with a small owl beside their first line. It blinks and tilts its head, then sits still. While an answer is on its way it reads its book, as before.
* For a visitor who asked for less movement, the owl sits still from the start.

= 1.123.171 =

Notices that end by themselves, and one form that adds a person to a sponsor.

* A notice at the top of the pages can have a last day, under **Show until**. After it the notice no longer shows, and the list says that it ended.
* A group can have two notices at once, the newer first. **Write another** starts the second.
* A sponsor's **Accounts** page has one form, **Add this person**. If the address has an account, that account joins the company and keeps its name. If not, the site makes one and emails the invitation.
* A press sent twice makes one account and sends one email.

= 1.123.170 =

A mentor's days away, and languages that are not on the list.

* **Availability** has a card **Days away**: a first and a last day, and every call and group session already booked on them, each with its way to cancel. Nothing is canceled by itself. Dates typed before are kept, and past ones are no longer listed.
* A student whose mentor is away reads until when, or the next free time. When no other time is open, the page names the days away. Before, it said that every time was taken.
* The forms for mentors and institutions, and a school's details, have a box **Another language** with a field for its name.
* An application shows a language that is **Not on the list**, and **Add to the list** puts it on the forms. **Settings**, under **Public forms**, takes it off again.
* Czech, Dutch, Swedish and Ukrainian are on the list.
* A change of a school's languages no longer drops one that the list lacks.
* Long lists of boxes in the dashboards open in two columns.

= 1.123.169 =

The site reminds people of what waits, and Site checks says more.

* On Monday morning one email names every application from an institution, a mentor or a sponsor that has waited longer than seven days. Each goes to the people who are told about a new one.
* **Who is emailed**, in **Settings**, has two numbers: the days before a reminder about agreements, and the days before one about applications. **Days for review** moved there.
* The site can remind selected mentors of the mentors' course: after 14 days, and 14 days before their application closes. The switch is in **Settings**, under **Mentors**, and off at first. A line beside it says how many people would get an email in the next daily run.
* **Course pending** says when an application closes and when the applicant was last reminded. It never closes before the day an email gave, nor while the course shows on the applicant's profile.
* A mentor application that ran out of days is called **Closed** everywhere. It was **Lapsed** in some places.
* **Site checks** has two more rows: whether the AI provider answers, and how the daily check of the mentors' course went. **Overview** says when one of them needs a look.
* The Administrator guide shows in four pictures who is emailed when.

= 1.123.168 =

The pages are easier to press, read and find your way in on a phone.

* On a phone buttons, tabs, filters, page numbers and boxes to tick are at least 44 pixels high and stand apart from the next. So are the fields of the public forms.
* A mentor's student is one short row on a phone: the name, the call and **Add a note**. The rest is in the opened card.
* The five stars of a feedback form stand on one line on a phone, with the words under the first and the last.
* The long lists of languages and contribution areas are closed, and their line says what is ticked: on the mentor and the institution form, in a school's details and in a mentor's record.
* On the public forms a field to type in is as large as the text around it, so a phone no longer zooms in on it.
* A field that was refused has a red edge as well as the red words, on every form.
* A chart or a table that goes on to the right fades at that edge until its end is reached.
* Tabs that need two lines share them evenly. On the narrowest phones nothing stands past the edge of the screen.
* **How to do this** is the same blue, underlined link everywhere, in **Settings** too. Dates, empty lines and **Delete** are no longer pale.
* The hours in a mentor's **Availability** look like the other fields of the form.
* A school's language that the site's list lacks stays on its record when the school changes another detail.
* Read from right to left, the public forms no longer scroll far to the side.

= 1.123.167 =

Pages say who they are about, where a search looked and what a number counts.

* The page of one student, mentor, school or semester report starts with its name, and a link over it leads back to the list as it was left. The record's key moved to the details.
* **All mentors** shows each mentor's hours a week and languages, in the file too. **Students gone quiet** shows the address and the school. **Follow-ups due** says whose each one is.
* A search with no result says where it looked and links to the same search in another tab that has a match.
* **Registrations** can be narrowed to those sent on or after a day, and **Registered already** links the earlier registration.
* **AI Mentor transcripts** has a search. In a transcript the conversation comes first, and what the AI Mentor remembers is under it.
* Counts that do not add up say why, and lead to their list where there is one.
* On a student's **Overview**, **Next** opens the row it names, and the count is the same as in the report form. The report and the feedback forms stand on two tabs, and the page asks before answers that are not saved are lost.
* Calls and sessions name their month and their time zone. A mentor's row has the meeting link.
* A school's figures lead to their students, and a tutor reads that they are for the whole institution.
* A school corrects one mistake in a checked list of students without typing the rest again.
* The Mentor Report Card says "No recent note" where it said "Need a call". The rule is the same.

= 1.123.166 =

The pages say what a button does before it is pressed.

* Over the buttons of a decision an Administrator reads who gets an email, or that nobody does: applications, requests, registrations, agreements, semester reports, offers, events and a student's record. **Drop out**, **Not continuing** and **Did not complete** say what each one means.
* A mentor reads on **Overview** that a student's question waits. A mentor without students is asked to set their hours too. Over **Cancel**, and for a student over **Leave the session**, the page says who gets an email. Under a note it says who can read it.
* A former mentor reads that their account is not active and whom to write to. A student without a mentor reads one sentence in place of three.
* A form that has been sent says what comes next and gives an address to write to, and its instructions go. The login page says why it opened.
* The sentence about Google stands above the box for a question, in the side menu too.
* A sponsor's badge has a code for a light and a code for a dark background. **Create offer** says that it makes a draft, and the draft opens in the list.
* The email about a new student registration goes to the school's own Administrator first, then to the one of its area.
* A school's list says when a student is already enrolled. A checked list in which nobody can be added no longer waits for anybody. Who is the only representative reads to invite a colleague before they leave.

= 1.123.165 =

Schools say themselves which tracks they offer.

* A representative ticks the tracks under **Your institution** and presses **Save tracks**. Saving a list that is right already counts as the answer. A tutor can read the list.
* The page says who set the list, the school or an Administrator, and on which day.
* Once a school has answered, its students choose only among its ticked tracks, or say that they are not sure yet.
* **Overview** reminds a school that has not answered, and asks again when no track on its list is on the site any more. An Administrator sees both lines on the school's page.
* **Partnerships** has the filter **Tracks offered**, and its file has two more columns: the tracks, and who set them.
* A track that is off the site leaves the list at the school's next save, and the page and the history say so.
* The list is not saved over somebody else's change, or when a ticked track has gone off the site while the page was open.

= 1.123.164 =

Administrators see what mentors do on one page, and mentors can say how many hours they gave.

* **Mentor activity** on the Administrator Dashboard has a row for each mentor: their students, last visit, calls, group sessions, notes and hours, for the month, quarter or semester you choose. The list can be sorted, narrowed and saved as a file.
* Once a month the Mentor Report Card can ask a mentor how many hours they gave, and for which contribution areas. It starts from the calls and sessions on record. A mentor sees their own hours and nobody else's.
* The question is off until an Administrator ticks **Ask mentors how many hours they gave** in the settings.
* **Hours by area** adds the hours up, and marks an area where fewer than five mentors gave hours as too small to publish.
* Claude can answer how many hours mentors gave, by area and without names. It leaves out an area where fewer than five mentors gave hours.

= 1.123.163 =

A graduate decides whether the public Student Impact page shows them.

* **My programs** on the Student Report Card has a box for graduates, "Show me on the Student Impact page". It is off until they tick it, and it says what anyone on the web can then see. They can untick it at any time.
* A yes is for one WordPress.org username. It ends when the username changes, and the page says why. Nobody is shown under a username that two enrollments have.
* An Administrator can take a graduate off the page, and cannot put anybody on it. The enrollment's history says who did what, and when.
* The export of a person's data holds what they agreed to, and the eraser removes it.
* The Student Impact plugin shows only the graduates who agreed (from its version 1.8.4).

= 1.123.162 =

Every student is asked which track they would like, and schools can choose too.

* The registration form asks every student for a track, whatever the school offers. "Not sure yet" is an answer, and the choice is a wish: an Administrator decides. Where a school has two or more tracks ticked, its students choose among those.
* A school can choose the track of a student who waits for a decision, on the student's page or in the list. The page says what the student asked for.
* The students who wait are a group of their own, "Waiting for a decision", first in the school's **Students** page. A line there leads to those who wait in another cohort, and the Overview says how many wait.
* **Enroll** says who chose the track: the student, the school or an Administrator. It also says when the start date somebody asked for has passed. A track that nobody is on record for is no longer filled in.
* In the Track Builder, **Who can choose this track** can show a track only to students at the schools that have it ticked.
* The email "New student registered" says which track the student asked for, "Not sure yet" included.
* Claude is told that a track asked for is a wish, and never to take a school's ticked tracks as a student's choice.
* The lists of students say whether a waiting student's track was chosen or only asked for. **Enroll** stops when the track changed while the page was open, for one student and for several.
* A waiting student no longer keeps a track on the live site. The page says how many of them asked for it or had it chosen by their school.
* The email to a student who was never enrolled and is not continuing says "the program", not the name of a track they only asked for.
* A student who pastes the address of the page where they edit their WordPress.org profile is kept under their username, not under the number at its end, and the report keeps the profile's own address.
* The Administrator guide shows eight workflows as pictures, which open larger on a press and scroll on a phone.

= 1.123.161 =

Claude access answers two more questions, and the mentor form asks for two hours a week.

* Claude lists one institution's students, 25 at a time, for one group or all four and for one semester or all: each one's status, semester, dates, hours, contribution team and mentor, with how many students each group has.
* Claude lists the students gone quiet, the longest quiet first, for every institution or one: how long, since when, what they were last seen doing, their mentor, and the day the site reminded them.
* Both answers give people by record ID with a link to their page, never by name, and both count toward the limit on lookups of people. When the words mean more than one institution, Claude gets the institutions and no students.
* The form for mentors asks for at least two hours a week, as its own help text says. A mentor already in the program keeps the hours on record.

= 1.123.160 =

Nineteen points from a review of the whole site, for schools, students, mentors, sponsors and Administrators.

Schools:

* A school can correct one detail on its page without filling in the ones the program does not hold.
* A list of students says what it leaves out, such as a field of study it does not know, and the page shows the nine fields of study. A profile is kept only when it is a WordPress.org username or address.
* The standard text of the Semester Report no longer says that each student has a mentor.
* A school whose agreement was returned or revoked can open its document again or generate a new one.

Students:

* The hours box asks for the new total, and asks before a smaller number is saved.
* A student who has registered reads that the registration is in and what comes next.
* The page after the registration form says when no second email comes, and whom to write to.
* **Overview** shows a certificate code that is ready, and a new group session with a free place.
* A claimed offer keeps its text and instructions, and its code has a **Copy** button.
* An answer that could not be saved says that the earlier one is still there.

Mentors and sponsors:

* **Places** in a group session starts at the number of the mentor's students, and the page says that the site does not email them.
* **Availability** is not saved with a day or a meeting link it would have to drop: the page names it.
* A student can join a group session of a mentor who offers no private calls.
* A mentor's list tells **Next call** and **Last call** apart.
* A sponsor sees **Renew** from 30 days before its term ends, and an offer's last day cannot be in the past.
* **People reached** on the Sponsor Dashboard counts the people who claimed and the students among them apart.

Administrators:

* **Settings**, **Need help? and AI Mentor**: the box **AI Mentor is on** switches it off and keeps the students' notes. A change that would cost students their notes asks first.
* **Security, mail, advanced**, **Advanced**: the switch of the students' and mentors' records has a Save of its own.

= 1.123.159 =

The AI Mentor and **Need help?** answer faster, usually in two to three seconds, and the page shows that an answer is on its way.

* A small owl reads and a line of words changes where the answer will appear. For a visitor who asked for less movement, the owl sits still.
* When an answer takes longer than 12 seconds, the page says so.
* The **Need help?** panel never shows an earlier question's answer under a newer question. Closed and opened again, it still shows that an answer is on its way.
* New sites start with the model `gemini-helium`, which is asked to think as briefly as it can. A site that has already chosen a model keeps it.

= 1.123.158 =

Claude access answers three more questions, and a student's waiting time starts on the right day.

* Claude lists the students who wait for a decision, 25 at a time: since when, their school, track, expected hours and languages, with a link to each student's page.
* Claude finds active mentors by language, contribution area and country, those with the fewest students first.
* A student's tracks also give their expected hours, the languages they speak and their area of study.
* These answers give no student's or mentor's name, no email address and no accessibility needs. Each page of a list counts toward the limit on lookups of people.
* On a site that does not keep the students' records itself, a student's preferred language and the course they asked for are no longer given.
* **Students waiting for a decision** no longer shows the day a record was copied from the old system as the day the student registered.

= 1.123.157 =

A student's page on the Administrator Dashboard shows what they answered when they registered.

* **Registration answers** lists the field of study, the expected hours, the languages, the preferred language, the accessibility needs and the other answers the site keeps (WordPress/WPCredits#353).
* It is open while the student waits for a decision, and closed after it.
* An answer the site does not have says **Not recorded**.
* What the page already says above, such as the name and the dates, is listed only when the student had answered something else.
* **Tutor** shows the tutor's email address too.
* In **Enroll**, you can type to find the mentor. Before, that field was a long list to scroll.

= 1.123.156 =

Claude access names the Administrator a school is assigned to.

* **One institution** gives the name of the Administrator the school is assigned to, as on its Partnership card (WordPress/WPCredits#350).
* **Schools assigned to an Administrator** was **Schools assigned to you**. It lists your own schools, or those of another Administrator when you give a name.
* It also names every Administrator with a school or an open lead, with how many, so you can choose a name. A name that fits none of them, or more than one person, lists no school.
* An Administrator is given by the name they show on the site, never by an email address or an account number. **Latest calls** does not keep the name you asked for.
* The site can be read in Lao too. Thank you to the translators and the reviewers on translate.wordpress.org.

= 1.123.155 =

The **Track Builder** is part of the Administrator Dashboard now, and it is easier to use. A track's certificate has a form of its own. With this, the last of the plugin's tools has left wp-admin.

**Make and change a track**

* A new track, or a copy, needs only a name. The site makes the student status and the key from it.
* The hours box has a button of its own, and a question no longer needs a name typed for its answers.
* Choose where a question goes in one list, when you add it or later. **Save and add another** adds several in a row.
* The list of questions shows the rows a student gets, each with its heading.
* One choice says whether a student has to answer a question.
* A question that other tracks ask too says that a change is for this track only.
* A question you removed by mistake comes back as it is on the live site, with its heading and in its place, until you publish without it.
* Every lesson of a course on Learn WordPress is offered, also when the course names its modules differently.

**Before you publish**

* **Preview** shows the same rows as the student's page. For a live track you can choose between the draft and what students see now.
* **Publish** names each question by its own words, shows the old text and the new one, and asks once more when students are on the track.
* **What this track still needs** says for each thing whether it is done, and links to where you do it.

**The certificate**

* Under **Certificate** on a track's page, choose the hours and the questions a student has to answer, and type the code. You no longer need the command line.
* The page does not show the code again after you save it. You can replace it or remove it, and the page first says how many students can see it.
* If the form has no place for the code, one button adds the question. You publish it yourself.
* The page names the students who have done what the certificate asks and do not see the code yet. **Show them the code** gives it to them.
* On the student's **Report form**, the row of the certificate says **Done** once the student has the code. It said **To do** for good before.

**Safer for everybody**

* Two people can work on one track. Nobody's Save writes over what the other just saved, and what you typed comes back when somebody changed the question meanwhile.
* The number of students on a track counts everybody whose program is not over. A track that past students were on stays on the live site, because their answers are read with its questions.
* The course invitation link is not shown any more. The page says whether it is set, and whether it was saved for another course.

**In wp-admin**

* The plugin's screens **Overview** and **Administrators** are gone. Their addresses open the Administrator Dashboard and the list of users. Old links to the Track Builder open the new pages.
* Only the settings **Security**, **Mail** and **Advanced** are left there. **Security, mail, advanced** in the side menu opens them.

= 1.123.154 =

* **Report form** on the Student Report Card: when an answer in a closed row needs a change, **Save my report** opens that row and shows what to change. Until now the button did nothing and said nothing.
* A link to one feedback form opens that form.

= 1.123.153 =

**Emails** is a page of the Administrator Dashboard, and no longer in wp-admin.

* Find an email by its name, its subject or when it is sent. Read it as it is sent, edit it, send yourself a test and restore the original.
* The boxes open with the original text in the site's language, and the page says in which language people get the email.
* When somebody else saved an email while you were writing, nothing of theirs or yours is lost: their text is shown under yours, and **Restore the original** does not delete it.
* The **Email log** says what each status means and opens a student's own page from their name.
* The contact address in emails is set in **Settings**, on the page **Who is emailed**.
* Old links to Emails open the new pages. The Administrator guide describes them, and each page links its own task.

= 1.123.152 =

**Need help?** and the **AI Mentor** have a page in **Settings** on the Administrator Dashboard, and no longer a screen in wp-admin.

* **Need help? and AI Mentor** has a card for each, with who may use it, its limits and its own **Save**.
* The top of the page says what is wrong, if something is, and links to where to put it right.
* The questions and messages of the last 7 days show the total and the failures before you open them.
* **How answers are made** has the model, the backup model, what the index holds and **Rebuild the index**, which says what it could not read.
* **Try a question** asks once for each press. Loading the page again asks nothing.
* On every page of **Settings**, the message after a **Save** has a green, amber or red bar.
* The old address in wp-admin leads to the new page. The Administrator guide describes it, with the task **Set up Need help? and the AI Mentor**.

= 1.123.151 =

The **Mentor Status Checker** is a page of the Administrator Dashboard, under **Mentors**, and no longer in wp-admin.

* **Check the profiles now** reads every profile that did not show the mentors' course yet, and changes nothing. The page says when the last check ran, what started it, and when the daily check runs next.
* People who completed the course are under **Ready**. Select them and press the button, which says how many people it makes mentors. Before you confirm, the page says what each of them gets.
* **Not ready**, **Could not be read** and **Already dealt with** list the others, with the reason beside each name.
* Nobody can start a second check, make mentors or clear the results while a check runs. A daily check that comes due then tries again ten minutes later.
* When the invitation of a new mentor could not be queued, the page and **Mentor applications** say so, and which button to press.
* The settings of the check are in **Settings**, on the page **Mentors**. The old address in wp-admin leads to the new page.
* The Administrator guide has a new task, **Check who finished the mentors' course**.

= 1.123.150 =

**Header notices** are on the Administrator Dashboard, and no longer in wp-admin.

* Choose **Program updates**, then **Notices**. The page lists the five groups and says which notices are showing.
* **Edit** or **Write** opens one notice: what its people see now, the editor, **Save this notice** and **Remove this notice**.
* A notice that somebody else, or a scheduled task, changes at the same moment is never written over.
* The old address in wp-admin leads to the new page. What people see at the top of their pages does not change.
* The Administrator guide describes the new page.

= 1.123.149 =

Everybody has one page with the program's links, guides and tools.

* **Tools and resources** is in the menu of all five dashboards. It has up to three groups: **Slack**, **Guides and answers** and **Tools**. Each link has one sentence on what it is for.
* On the **Student Report Card** and the **Mentor Report Card** it takes the place of **Tools**. The sponsors' offers are on it, and every old link to them still works.
* When the offers are switched off, the codes people already claimed stay on the page.
* On the **Administrator Dashboard**, **All links** has every link and who sees it. An Administrator can add a link, choose who gets it, move it, hide it and remove it, and can hide a link that is built in.
* A school gets the links an Administrator adds once its agreement is accepted. The built-in ones are there before that.
* **More resources** in the Help Center and the links under **Help** in the menus come from the same list, so a link that is hidden is gone from all of them.
* The five guides describe the page, and the Administrator guide explains how to add a link.

= 1.123.148 =

**Overview** and **Watch** are one page of the Administrator Dashboard.

* **Overview** shows the queues that hold something. Under them, **Keep an eye on** has one line for each thing that needs a look, with its number and a link to the page where the list is. **Watch** is no longer in the menu. Old links to it, and links in emails already sent, open **Overview**, on the line they were about. A storage test that failed is the first line.
* **Students gone quiet** is a page under **Students**, with 20 students at a time.
* **New interests** and **Sponsor terms ending** stand under the list in **All sponsors** while there is something in them. A new interest has one date: the day it was written, with who wrote it. Offers running low are marked in **Offers and codes**, as before.
* **Settings** has a page **Site checks**. It holds **Scheduled tasks and health** and, while somebody is on its lists, **Emails and codes to check**: welcome emails that may still be owed, emails not recorded as sent, and certificate codes that differ.
* **Students and mentors move** and **Duplicated students** are on **Site checks** only while the site does not keep the record itself. While the record is frozen for the move, **Overview** has a line for it, and **Site checks** says since when, until when and which steps are done.
* **Overview** shows **Events** when an event waits or is coming up. On other days, press **Events** in the line that says nothing waits.
* A short code (a word in square brackets) that somebody typed in a form no longer runs on the pages of the program: a reader sees it as it was typed. A text box no longer comes back with other quote marks, dashes or dots than were saved.
* Administrator guide: the pages above, and a new task, **Check emails and certificate codes**.

= 1.123.147 =

Administrators see who else has the same record open.

* Student, mentor and school pages: when another Administrator has the same record open, a line at the top says who. It does not lock the page. It needs the Presence API plugin (0.22.0 or later) and the file `wpcpm-presence-check.php` in `wp-content/mu-plugins`.
* Presence API shows and records Administrators only, also on a post that a sponsor may edit, and nobody at all while this plugin is switched off.
* **Watch**: when the file that limits the list of who is online is missing or out of date, the list is switched off and emptied at once, and the **Scheduled tasks and health** card says so and who can put it right.
* Administrator guide: **Start here** explains the line.

= 1.123.146 =

Courses the report form calls optional no longer hold a student back.

* On the **Student Report Card**, a row headed "Complete one of the following courses" is done once one course has a grade. A row of optional courses reads "optional" until it has an answer. Neither keeps the student at **Onboarding** any more, on the card or in the mentor's list of students.
* The same goes for a question that says it may be left empty, such as a second contribution project.
* In the **Track Builder**, a question can say **The student may leave it empty**, and the first question under a heading can say **One answer is enough for the questions under this heading**. The update sets both on the tracks the site has, from the words their forms already use.
* Certificates and graduation go by their own rules, as before.

= 1.123.145 =

The longest pages are split into short ones with a row of links under the title, and long queues are folded.

* On the Institution Dashboard, **Your institution** has the pages **Details** and **People**, and **For Administrators** has **Partnership**, **Notes**, **From the application** and **History**.
* A semester report being written has two pages. **Write** has three steps: the students' answers, the report, its approval. Each section is a line that says what the report will hold there, and opens to be edited, with what the program records add shown under your words. **As it prints** shows the report as it was last saved, and you can approve it there too. The page asks before you lose something you typed and did not save.
* The semester report, on the page, in print and in the PDF: Participation opens with the number of students, and each part of it, and each team, has a bar for its share. The students' names stand in columns.
* Two people who save the same semester report at the same moment no longer overwrite each other, and a report that a colleague changed after you opened it is not approved until you have read it again.
* **Enroll students** has the pages **One student** and **A list**, each a whole form with its own button.
* On a school's **Overview**, how many students are on the program and how many wait for a mentor are shown as shares of those who signed up, each with a bar, and each contribution team has a bar.
* A student enrolled twice in one semester counts once in the shares of the contribution teams on a school's **Overview**, and the line above them says so.
* Next to a button that publishes a semester report, or records or uploads an agreement for a school, the page says who gets an email.
* On a school's **Students**, the fields that narrow the list stand on one line, with the file to download on the line of the count. No student's row opens by itself, unless you asked for that student.
* On one student's page, **Finishing this placement** is closed until you open it, because what it holds emails the student and cannot be undone there. Its line names the buttons in it.
* A page of the Institution Dashboard or the Sponsor Dashboard that holds one card shows it open, without a heading that repeats the page's name. Facts stand in two columns on a wide screen.
* In **Agreements**, where a school's agreement stands is a tag with a color, and **Record the agreement** opens the form it is recorded with.
* On the Sponsor Dashboard, a refused event form says at the field what is wrong and keeps what you typed, and an event you canceled is shown once more as canceled.
* Lists on a phone keep a name on one line, with its tag under it. The number of selected rows stands beside the button that changes them.
* The Collaboration Agreement page shows three numbered steps, with the one to do now open. An Administrator can record an agreement the program already holds at the top of the page.
* On the Administrator Dashboard, **Mentor impact** has the pages **Mentors**, **Figures** and **Areas**, and **Cohort timeline** has **Chart**, **Month by month** and **Intakes**.
* **Figures** of **Mentor impact** has three blocks, for the students, the mentors and the graduates, each with one main number, its share as a bar and the counts behind it.
* In **Semester reports**, **Draft this semester** stands beside the school and the semester it is for.
* On the Sponsor Dashboard, **Your sponsorship** has the pages **Sponsorship**, **Events**, **Reports** and **Badge**.
* After a press you are back at the same page. Old links, and links in emails already sent, open the page that holds what they name.
* In **Partnerships**, each stage is a line with its number of schools. A stage with a follow-up due is open, and what a search or a filter finds is always in view.
* On **Overview**, a school's or a company's application or agreement, a school's request, a registration to check, an interest from a student, and a sponsor's post, offer, event or report are one line each, with the name and how long it has waited. The one that has waited longest is open. After a press, the line it was made on is open.
* The end of a page no longer keeps empty room for buttons that are inside a closed part.
* The guides say on which page each thing is.

= 1.123.144 =

The settings of every module are on the Administrator Dashboard, in seven short pages.

* **Settings** is a new line in the Administrator Dashboard's menu. Its pages are **Public forms**, **Who is emailed**, **Students**, **Mentors**, **Institutions**, **Areas** and **Sponsors**.
* Each card has its own **Save**, which changes what is on that card and nothing else. The page asks before you lose something you typed and did not save.
* **Who is emailed** holds every list of who gets an email when something new arrives. Each list shows its people before you open it. The emails to students and mentors have a card of their own.
* A setting that is refused says why beside its field, and what you typed is kept. The rest of the card is saved.
* The Partners page has a card of its own. It says if visitors can read the page, and only its box, **Publish the Partners page now**, publishes it. Turning the sponsor tiers on, or activating the plugin, no longer does.
* **Mentor applications**, **Registrations**, **Semester reports**, **Agreements**, **Partnerships** and the **Cohort timeline** link to the setting they use.
* In wp-admin, **Settings** keeps **Security**, **Mail** and **Advanced**. Old links to the other tabs open the new pages.
* The Administrator guide has a part for each page of **Settings**, and each card links to its part.

= 1.123.143 =

Everything about sponsors is on the Administrator Dashboard, in short pages, and the **Sponsors and offers** screen leaves wp-admin.

* The Administrator Dashboard's menu has a new section, **Sponsors**, with two pages: **All sponsors** and **Offers and codes**.
* **All sponsors** is one list in place of three: the companies, their accounts and their agreements. Find a company, a person or an email address, and narrow the list by account, agreement and Administrator. **Add a sponsor** is above the list, and so is the way to the applications that wait for you.
* Select several companies and press **Create account**, **Send invites** or **Resend invites**. The next page shows who it is for, who is left out and why, and nothing happens before you press the button there.
* A company has a page of its own, in six short parts: **Overview**, **Record**, **Accounts**, **Agreement**, **Reports** and **Offers**. After a press you are back at the same part, and what you typed is kept when something is refused. When a contact email cannot be used, the page says why.
* **Record** shows its main fields first. The rest is folded, each with a line on what is recorded. When a field in a closed part needs a change, that part opens.
* The report editor is about half as long. It says that a report can be final without a PDF.
* **Offers and codes** finds an offer by company, offer or person. An offer has two parts: **Offer**, and **Who claimed**, where you void a claim. When a search finds nothing, the page says in which other states there are offers. Companies with no offer yet are listed under it.
* **Sponsor applications** on **Overview** says in plain sentences what the checks noticed, and warns when the address already has an account. **Approve** and **Reject** say what happens and who is emailed before the last button. The decided applications are one press away, with **Put back in the queue** and **Delete for good**.
* The list for the handbook is at the end of **All sponsors**. An agreement you uploaded can be downloaded.
* Every list shows 20 rows a page. Choose 50 or 100, and it stays that way for you.
* On a phone, a row of a list takes about three lines, the filters stand two to a line, and what you can do with several rows is one line that opens.
* The buttons over the list of students show every action that anybody in the list can take, on every page of it.
* A school that was added or renamed on the site shows its name on the Student Report Card and the Mentor Report Card.
* The line that counts the invitations being sent includes one that was added while the others were going out.
* The checks on a school's application use plain words too.
* Four emails to Administrators about sponsors name the new pages. The email about a code that did not work opens **Who claimed** of that offer. Old links, and links in emails already sent, open the new place.

= 1.123.142 =

The way into Slack, where the WordPress community talks, is easy to find.

* **Join the WordPress Slack** is a new line in the menu of every dashboard and Report Card, under **Help** and directly under the Slack channel. It opens the steps on the FAQ page, or WordPress.org's own page about Slack while the FAQ page is not public. The channel alone opens a sign-in page, which is no help to somebody who has no account there yet.
* The Sponsor Dashboard has the Slack channel in its menu too.
* The **Help Center** has the same line under **More resources**.
* When a student has registered and confirmed their email address, the message on the page also leads to the steps for joining Slack.
* On the Student Report Card, the mentor's WordPress.org name is a link whenever the site knows the name.

= 1.123.141 =

Everything about mentors is on the Administrator Dashboard, and the **Mentors** screen leaves wp-admin.

* The Administrator Dashboard's menu has sections: **Students**, **Mentors**, **Institutions** and **In wp-admin**. Press one to open or close it. The section of the page you are on opens by itself, and the browser remembers the others you opened. A closed section shows how many things wait inside it. The lists are now called **All students** and **All mentors**.
* **Mentor applications** is a new page in the menu, under **Mentors**. It opens with the applications that need you. The others are one press away: those whose course is pending, those made mentors, and the lapsed, declined and spam ones. Search it by name, email address or reference.
* An application has a page of its own, with the answers, the history and the buttons for what you can decide now. Each button says before you press it if the applicant gets an email. **Select** is now called **Select for the course**, because that is what it does.
* Several applicants who completed the course become mentors in one go. Select them and press **The course is completed**. The next page shows who it is for, who is left out and why, and nothing happens before you press the button there.
* **Mentors** shows what you can do with several mentors as buttons over the list: send invites, and make them inactive or active. All the buttons are there from the start, and one that fits nobody you selected is gray.
* When a list has several pages, you can select everyone on all of them: on **Mentors** and on **Mentor applications**. The filters decide who that is, and clearing a box leaves one out.
* **Invitation** and **Follow up** are new fields over the list of mentors. **Never invited** finds who to send an invitation to, and **Follow up** finds who to write to, for example mentors with students and no weekly hours.
* Only active mentors can be invited, and Administrators are not, because they can sign in already. The list and the mentor's page say why.
* A mentor's page has **Send invite** or **Resend invite**, the way to the Mentor Report Card as the mentor sees it, the application the mentor came from, and the email address the site writes to.
* The red count in the menu of every dashboard and Report Card says **1 pending**, and no longer **1 waits**. The red tag on a row under **Waiting for you** says **Pending**. The menu is a little wider, so a name and its count stay on one line.
* The history of an application says what the applicant did as the applicant's, no longer as the site's.
* Overview and **Mentors** say the same number of active mentors. Overview used to leave out the Administrators who also mentor.
* Old links and bookmarks to the wp-admin screen open the matching page. A new email about an application links to that application. The link in an email already sent opens the list.

= 1.123.140 =

Everything about students is on the Administrator Dashboard, and the **Students** screen leaves wp-admin.

* **Students** shows what you can do with several students as buttons over the list: enroll, graduate, pause, send invites, and record who left. Select the students and press a button. The next page shows who it is for, who is left out and why, and who gets an email, and nothing happens before you press the button there.
* When a list has several pages, you can select everyone on all of them, not only the page you see: on **Students** and on **Accounts**. The filters decide who that is, and clearing a box leaves one out.
* **Partnerships** changes up to 500 schools at once.
* **Students** sends the invitations. A student's page has **Send invite** or **Resend invite** beside **Graduate** and **Pause**, and **Never invited** and **Invited** under **Invitation** find who to send one to.
* **Registrations** is a new page in the menu, under **Students**. It lists everyone who registered through the form, what happened to each registration, and the student's state now. Search it by name or email address.
* A registration that could not be added, or is held, is also on **Overview**, in **Registrations to check**. Open one that is held to read the form before you add it, or to mark it as spam.
* **Interest from students** is a card on **Overview**. It shows what each student sent and who to write to, with **Mark as contacted**, **Close** and **Mark as spam**. The ones you answered are at the end of the card.
* **Delete for good** asks first, for a registration and for a student's interest.
* **Students** finds a student by a record ID too, and by the address they sign in with when their record holds another.
* A student's page shows the email address the site writes to. When the enrollment has another address, the page names that one too.
* Old links and bookmarks to the wp-admin screen, and the links in emails already sent, open the matching page.
* **Accounts**: creating accounts for several schools at once no longer waits until every Confirmed school has an agreement. A school with none is left out and named.

= 1.123.139 =

Everything about schools is on the Administrator Dashboard, and the **Institutions** screen leaves wp-admin.

* The menu has a group named **Institutions**: **Partnerships**, **Accounts**, **Semester reports** and **Agreements**. Old links and bookmarks to the wp-admin screen open the matching page.
* **Accounts** lists the Confirmed schools with no account, the people who never got an invitation, the contacts with no account, and every account. Each row says what is missing and has the next step beside it.
* **Agreements** lists the Confirmed schools with none in force, the agreements in force and the revoked ones. **Record the agreement**, **Revoke** and **Record or reinstate** are beside each school.
* **Semester reports** lists the drafts to review, the semesters due for drafting and the approved reports. **Ask the students** is at the top of the report itself.
* **Institution applications** on **Overview** says before the decision if the email address is confirmed, if anything looks wrong and if the school is already on the site. Every decided application is listed under the open ones.
* A school's own page has **Add a representative now** and the **Former members** with **Re-add**, for Administrators only.
* **Partnerships** says how many students each school has now, names the countries no Administrator looks after, marks a test school, and lists the schools at **Student**.
* **Scheduled tasks and health** on **Watch** starts the Institutions check and the storage test.
* **Students** can show the students of no school.

= 1.123.138 =

**Partnerships** changes several schools at once.

* Select schools in the list, up to 100, and give them a new Administrator, a new follow-up date, or both. The next page shows each school as it is now and as it will be, and nothing is saved before **Save the change**. Nobody is emailed.
* Each of these changes names its schools and keeps its **Undo** for 30 days, under **Changes to several schools** at the end of the list. A school somebody has changed since stays as it is, and the page names it.

= 1.123.137 =

The remaining long lists can be narrowed, sorted and downloaded, and none is cut without saying so.

* **Overview** has Administrator and Country: choose one or both and the page shows only the work of those schools, with how many of all decisions that is. **Students gone quiet** on **Watch** has the same two fields, shows twenty students a group with a link to the rest, and downloads as CSV.
* The cards **Students waiting for a decision** and **Students waiting to graduate** show the twenty who have waited longest, and lead to the whole list. **Students** under **Pending graduation** has a column for how long each has waited, and its Administrator field has Not assigned.
* **Mentor impact** sorts by each of its ten columns, has pages, and downloads as CSV. Before, it had one fixed order.
* **Programs running** sorts by each column. Its boxes now count the same students as its table: Pending graduation has a box of its own, and so does Paused while somebody is paused. Before, those students were in the table alone.
* On the **Students** list, **Not assigned** now also holds the students with no institution.
* A school's **Students** view has Sort by, shows twenty students a group with a link to the rest, and opens by name. A search says how many students it found, and names the other cohorts that hold one.
* A school's **History** lists every change, fifty to a page. Before, it stopped at the last 100.
* On a page too narrow for a wide table, Sort by takes the place of the headings at the same width as the table folds.

= 1.123.136 =

Old links to a section of a guide open the right section again.

* A link to a guide's section that was renamed, or whose words moved, opens the section that covers it now, not the top of the guide. The old names are in `docs/old-sections.json`, and the guides hold them unseen.
* Building the guides names every section that is gone and has no line there, and stops on a line that leads nowhere.
* Claude access says "most likely" of the course a student waits for when the registration form did not ask: the school may have changed its courses since.

= 1.123.135 =

Claude access gives a student's language and course, and Administrators have the language list too.

* **A student's tracks** now also gives, for each track, the language the student prefers and the course they asked for when they registered (WordPress/WPCredits#351).
* It gives the courses the student's school offers today too. The registration form asks for a course only when a school offers two or more: when it did not ask and there is one course on the list, that is the one a student who has not started waits for.
* The language list at the top of every page is there for Administrators too, so the menu is the same for everyone. Most of the Administrator Dashboard stays in English: translators are given what students and mentors read.

= 1.123.134 =

The site's own menu on every dashboard.

* The dashboards, their guides and their updates have the same menu at the top as every other page: Students, Mentors, Institutions, Impact, FAQ and Get involved, the language, and your own links behind your picture. Before, their bar held Homepage alone. It needs WPCredits theme 1.32.42; with another theme the bar stays as it was.
* On a phone the dashboard's own menu button says whose menu it opens, such as Menu, Student Report Card, since the site's menu has a button of its own above it.
* For developers: a theme that draws its own header on the dashboards says so with `add_theme_support( 'wpcpm-site-header' )`.

= 1.123.133 =

A language menu at the top of every page, a booking calendar that shows two or three months side by side, and lists on the Administrator Dashboard that can be narrowed, sorted and downloaded.

* Talks is called Partnerships: the list of schools in contact with the program, from first contact to signed agreement. The page says so under its name, and a school's own card is its Partnership card.
* New: the language menu, a flag at the top of every page, for visitors too. It replaces the list behind the photo on the Report Cards. The site's emails follow the language a person chooses there.
* Booking a call: the calendar shows two or three months side by side on a wide window and one under another on a phone. Earlier and Later move it, and a line says the last day that can be booked.
* Students: the list narrows by country, Administrator and start date as well as by track, institution and mentor.
* Partnerships: the schools narrow by Administrator, country and stage (WordPress/WPCredits#334). Thanks to webtechpooja for the idea.
* Mentors: the list narrows by country, language, and whether a mentor has current students.
* The fields that narrow a list are always in view, side by side across the page; there is no fold to open. What is chosen stands over the list, and a press takes it off.
* Partnerships: Not assigned, under Administrator, shows the schools nobody has taken. A line over the list says why a school with nobody is in it.
* Students and Mentors sort by a column: press its heading, and press again to reverse the order. On a phone one field, Sort by, does it.
* Students and Mentors show 20, 50 or 100 rows a page, 50 at first, and the site remembers each person's choice.
* Clear all takes off the search and the narrowing at once, and keeps the sort.
* Download as CSV is on Partnerships and Mentors too. Each file holds every page of what the list shows, and no email address. With more pages than one the button says how many rows that is.
* A list's address holds its choices, so an Administrator can send a narrowed list to another as a link.
* Fixed: a search with "&", "+" or "#" in it was cut short in the links of the Students and Partnerships lists.
* Fixed: in Partnerships, an Administrator whose only school already has students saw an empty page.
* Guides: Choose your language is in every guide and says how to help translate the site, and the Administrator guide has a new task, Find, sort and download a long list.

= 1.123.132 =

The Help Center: a help button on every page for signed-in accounts, with a search of the guides and the AI Mentor inside.

* New: the Help Center. Signed-in accounts get a round help button at the bottom right of every page of the site. It opens a panel with the next step, a search of the guides, recommended guide sections, more resources and the AI Mentor.
* The search covers the guides, the FAQ and the WordPress Credits handbook. It runs on this site and never asks the AI provider.
* AI Mentor: it can open inside the Help Center on any page, with the same conversation as on the Student Report Card.
* AI Mentor: two new settings on Tools > Need help?. Who can use the AI Mentor is Every student at first, or only the accounts listed. AI Mentor turns a day for all students together is 300 at first.
* AI Mentor and Need help?: a new setting, Backup model. When the model is busy or does not answer in time, they ask the backup, gemini-flash-lite-latest at first. Empty turns it off.
* Guides: a new task, Get help, in the Student, Mentor, Institution and Sponsor guides, and the Help Center with its settings in the Administrator guide.

= 1.123.131 =

Departments of one institution count as one. Also: the course's join link in the student welcome, the other person's clock in booking emails, and an optional alumni email.

* Institutions: a new field, Part of, on a school's Talks card. An Administrator picks the institution a department or a faculty belongs to, or types a new institution's name. Each department keeps its own contact, students, agreement and Institution Dashboard (WordPress/WPCredits#330).
* An institution's page lists its Departments, and the history says when a school became part of an institution, and of which.
* Every figure counts an institution once, however many of its departments are in the program: the program statistics, the public figures, the list of partner places, the sponsor report's numbers and Mentor impact.
* Talks and the Administrator Dashboard's tables say "Part of" and the institution's name on a department's row.
* Student welcome email: each track can hold a Course invitation link, the private join link of its course group on Learn WordPress. An Administrator saves it on the track's page in the Track Builder, and new students on the track get it in their invitation and in the track's welcome (WordPress/WPCredits#298). The link is printed in the email's text only, never in its subject. An email sent with an edited text prints the link only where that text holds {course_invite_link}: the track's page says which email does not, with the way to its text.
* Booking emails: when the mentor and the student are on different clocks, the confirmation of a one-to-one call also says the time on the other person's clock (WordPress/WPCredits#311). Thanks to emma838 for the idea.
* Student Report Card: the alumni program's personal email is optional. Left empty, it no longer keeps a student short of Graduate.
* Administrator guide: the new task Mark a department as part of its institution, and the Course invitation link in Build and publish a new track.

= 1.123.130 =

The steps of a list show their state with a color and an icon, and an optional tick box left empty no longer holds a student back.

* Student Report Card: on the report form, each row's state is a colored tag with an icon. Done is green with a ticked box, the step to take next is blue with an arrow, and a step still to do is orange with an empty box. Before, all three were gray.
* The start checklist's Done and To do tags take the same colors and icons.
* Student Report Card: an optional tick box you leave empty no longer counts as an unanswered question, so it no longer keeps its row at To do or the progress line short of Graduate. A required tick box still counts.

= 1.123.129 =

A mentor who was already active before the move to the site is not activated a second time.

* Mentor applications: when the daily check finds the mentors' course of somebody who already is an active mentor, it files their application without a second invitation, a second Slack message or a new activation date. This happened to a mentor whose record came over from Airtable.
* An activation that stopped halfway is still finished by the next check.
* Translations: the words approved since the last version in Dutch, English (UK), German, Hindi, Turkish and Yoruba.
* The plugin's own tests no longer depend on the day they run.

= 1.123.128 =

Students and mentors can read the site in thirteen more languages.

* Student Report Card and Mentor Report Card: choose a language in the account menu, above Log out. The languages are Czech, Dutch, Dutch (Belgium), English (UK), Galician, German, Hindi, Marathi, Persian, Serbian, Spanish (Spain), Turkish and Yoruba. Thank you to the translators and the reviewers on translate.wordpress.org.
* In a language read from right to left, such as Persian, both Report Cards are drawn from right to left.
* An email is written in the language of the person who gets it, whoever caused it.
* The history that Administrators read stays in the site's own language, whatever language the student or the mentor uses.
* The site's name, Education Directory, reads the same in every language.
* The language list has its own row in the account menu and no longer covers Log out. It shows every language when the window has room for them.
* Dashboards: a long word in the side menu or on a button wraps instead of covering the text beside it, and a hint that is too long for its field ends in an ellipsis.
* Student, Mentor and Administrators' guides: how to choose a language.
* For translators: the words of the Report Cards' frame, the file fields and AI Mentor are now in the translation project.
* The script that downloads the translations reads the program's one project on translate.wordpress.org, and has a check that names a missing language.

= 1.123.127 =

Mentor impact: what the mentoring adds up to, for Administrators and for a public page, and three small corrections in the Administrator Dashboard.

* Administrator Dashboard: a new view, Mentor impact. It shows the mentors' totals and a row per mentor: students in the program, students to date, graduates, students who left, schools, calls, group sessions and notes. You can filter the rows and find a mentor by name.
* Administrator Dashboard, The program: a Mentor impact card with the main totals and a link to the view.
* A public Mentor impact page can now show the mentors' totals from the site's own records: active mentors, their countries and languages, how the mentor community has grown, students mentored, graduates, and the contribution areas at least five mentors name. Nobody is named on it. The page comes with the WPCredits theme 1.32.36.
* Mentor impact counts each student once, from their start day, as WordPress Credits in numbers does.
* WordPress Credits in numbers and Mentor impact: when the database cannot answer while the figures are counted, the page draws no figures until it can. It could show zeros for an hour.
* Administrators' guide: how to read Mentor impact.
* Administrator Dashboard: the menu's Students row has its icon.
* Administrator Dashboard, Mentors and Students: on a narrow screen a long name no longer runs under its state tag.
* Administrator Dashboard, Students: a long mentor name no longer makes the table wider than the page.

= 1.123.126 =

Schools' records kept on the site alone, corrections after the students' and mentors' records moved to the site, and screenshots in reports kept encrypted.

* Institutions: approving a school, moving a lead into the talks and every step of a Collaboration Agreement are kept on the site alone. Nothing about them is sent to Airtable or waits for it.
* The site works with no Airtable connection. Nothing is read from Airtable or sent to it, and no screen asks for a token.
* Controls with nothing left to do are out of sight: the Connection tab of Settings, the Sync tab of the Students and the Mentors screens, the Student Duplicate Finder, and the students' and mentors' rows on the Overview and on the Administrator Dashboard. The old connection screen is linked from Settings > Advanced, for the way back.
* The Institutions sync is now the Institutions check, on the tab Checks and storage. The Overview's card is Scheduled tasks, and the Administrator Dashboard's view is Scheduled tasks and health. It does what it did: every three hours it updates each school's access, creates first accounts if you allowed it, and closes schools that left the pipeline.
* Emails screen: the descriptions of the two invitations and of the mentor's email about a new student say what sends them now.
* A public list of the program's confirmed partners, each with its city, country, website and place on the map, at /wp-json/wpcpm/v1/partner-places. The Education Programs Map reads it in place of Airtable.
* Institutions: when the site cannot save an approval, a lead's move into the talks or a step of a Collaboration Agreement, it says so, and pressing again finishes it. Two Administrators approving the same application at the same moment make one school.
* Institutions: an approval that stops on an error can be pressed again at once, without waiting a minute.
* Administrator Dashboard, Requests from institutions: a school's import is one row, and you can mark all its students as handled at once.
* Emails: nobody is written to about a student or a mentor whose data was erased at their own request, Administrators included. A greeting without a name no longer reads "Hi ,".
* Emails screen and notices: three notices say when the email they speak of did not go.
* Institution Dashboard, Students: a student the program knows only from an old report is on the list of the school that report names. No days left are counted for a student who finished or left before the end date.
* Sponsor Dashboard: you can withdraw a newer Collaboration Agreement and read the note on one sent back, and the Overview says when one was sent back. A shared code that waits for review stays in the form.
* Offers: changes to one offer are made one at a time. Somebody who has to wait too long is asked to try again, and nothing is lost. An offer whose kind changed is reviewed again before it is shown. A code is shown only once its claim is saved, and a change that could not be saved says so.
* Student Report Card, booking calendar: a student who has not saved a timezone is told so (WordPress/WPCredits#348). Thanks to miyanialkesh7.
* Student Report Card: a new screenshot is kept encrypted on the site, and the report loads a smaller copy of it.
* Student Report Card: when two people have the same report open, each save keeps what the other changed.
* When the host refuses to save a school's list, the site tries again a minute later.
* Mentor Status Checker: a username with no WordPress.org profile now reads Profile not found (WordPress/WPCredits#339). Thanks to shamiulbishal.
* Tests: checks for the Slack messages, the calendar files and the contribution teams (WordPress/WPCredits#332, #333 and #338). Thanks to shamiulbishal.
* Program updates: an update for mentors or students opens with the menu for an Administrator too.
* A signed-in reader who opens a page they have no access to sees the site's own page with the reason.
* Institution applications: the line about the address says whether the applicant was sent the link.
* Accounts: when a student or a mentor changes the email address on their own account, the program's record of them follows.
* Claude access: One institution gives the school's contact person and their email address (WordPress/WPCredits#329).
* The saved comparison of the site's records with the old base is deleted 30 days after the move.

= 1.123.125 =

Mentors and students: the Mentor Report Card and the Student Report Card in the dashboards' frame.

* Both cards have a menu down the side and a page for each item. Mentors have Overview, My students, Calls, Availability, Events and Tools. Students have Overview, My programs, Report form, My mentor, AI Mentor, Events and Tools. Events and AI Mentor show only while there is something to show, and Tools while the program has it switched on. A link you already have, from an email or a guide, still lands on the right page. Every page uses the buttons, lists and sections of the other dashboards, so they look and work alike.
* The Overview opens on what waits for you, then what is good to know. A red number beside a menu item says how much waits on that page.
* Availability is a page of its own, apart from Calls and the group sessions.
* You choose your language in the account menu, and the arrows that moved the parts of the Student Report Card are gone, because each part now has its own page.
* An Administrator who has not chosen a mentor or a student sees Choose a mentor or Choose a student first.
* The Mentor guide, the Student guide and Program updates open in the same frame. Both guides are rewritten as short tasks with numbered steps, about 1,000 and 1,500 words.
* Group session forms: a hint under a field is a solid gray in place of a faded one, so it reads the same as on the public forms.
* Connected AI apps: WordPress's own list of the site's users is offered to no app.
* Every dashboard and Report Card: when your account has nothing to show there, the page keeps the site's name, Homepage and Log out at the top.
* Institution Dashboard, Students: a closed row also shows the student's team and hours, so you can compare students without opening each one.
* Become a mentor: the page the plugin makes links to the call for mentors at its current address in the handbook.
* Applications from sponsors and institutions: when the acknowledgement cannot be sent, the page now says so and asks the applicant to keep the reference, and the queue says why.
* Administrator guide: the task Graduate a student links Sensei grading on Learn, where the quiz is approved (WordPress/WPCredits#331).
* Activating the plugin no longer leaves a translation notice in the debug log.
* Program updates: the column of updates still shows when WordPress cannot build the link to all of them.
* WordPress Credits in numbers: every student is counted once, also with a second track, and only from the day they start. The number of students who joined, the chart and the fields of study now count the same people.
* WordPress Credits in numbers: the map shows every confirmed partner whose city is known, 11 cities more. A website counts once, and a profile page or a shared document no longer counts as one.
* Public feed of the program's figures: December 2026 shows its number to date, the days before the site kept the record included. It said zero. It also says how many of today's enrolled students start later.

= 1.123.124 =

Three corrections for the first days after the students' records move to the site.

* Emails to students who leave: when the enrollment names no track, the email says "the program" in its place. The one an Administrator sends by turning a registration down had a gap there, in the subject and in the text.
* Administrator Dashboard, Students waiting for a decision: "Address not confirmed" is shown only while nobody has confirmed the address, which is most often a registration sent before the move. A student who followed the link in the email no longer has it.
* Institution Dashboard, Students: a student who registered on the site is listed once, not a second time under Enrollment not recorded yet.

= 1.123.123 =

Ready for the move of the students' and mentors' records to the site on 28 December: every Administrator screen speaks of the site's own records, and the guides are short.

* Every Administrator screen: once the site keeps the records, no sentence speaks of Airtable. What is left of the old connection is in one section, Settings > Connection. Screens about institutions say so from this release, and screens about students and mentors from the move.
* Settings, Mentor Status Checker, Students and Mentors screens: controls that do nothing after the move are not drawn, and the values stored in them are kept.
* Settings > Advanced: unticking The site keeps the record asks a second time before the site goes back to the old base.
* Institutions > Sync and storage: after the move the Reconciliation card gives way to two short cards, Students with no institution and Contacts who are not members, each drawn only when it holds something.
* Administrator guide: rewritten as short tasks with numbered steps and a short reference, from about 100,000 words to about 12,000.
* Institution guide and Sponsor guide: rewritten as short tasks, about 1,000 words each.
* Mentor calls: after the move, when a student gets a new mentor, the calls booked with the former mentor are canceled within the hour, and both people are told.
* Students' record: a student enrolled again after a pause, a leave or a closed enrollment counts as current on every list. When the enrollment names no track, the card says where to choose one.
* Syncs and health, and the plugin's Overview: after the move the students and mentors syncs say they are not used, and they no longer count as syncs that need a look.
* Student registration form: after the move it does not wait for the old connection to be set up.
* Tests: the suite of the students' changes no longer crashes on a temporary folder it cannot read. Thanks to miyanialkesh7.

= 1.123.122 =

Stats page: its figures can come from the site's own record.

* Stats page: the plugin counts the page's figures from the site's record. They are the students in the program and joined to date, the countries, the students joining and graduating by month, the cities of the confirmed schools, the fields of study, the first contributions, websites and contribution teams, and the outcome figures. They are numbers, places and school names, never a person.
* Stats page: the figures are answered only once the site keeps the record, so this release changes nothing on any page.
* Stats page: the count is kept for an hour. If the record cannot be read, no figures are answered and nothing is kept, and the error log gets at most one line an hour saying where the count failed.
* Administrator guide: The program's figures says where the stats page's figures come from.

= 1.123.121 =

Students and mentors: fixes to the move of the record to the site, before it runs on 28 December.

* Student Report Card: once the site keeps the record, the report form shows the WordPress.org profile the student gave, and a certificate rule that asks for the profile can be met. A profile changed on the form also updates the username the cards link.
* Student Report Card: once the site keeps the record, the permanent contact email and the two alumni program questions show the student's answers. An address the student clears is removed from the record.
* Students' record: a certificate code held for another track is kept under that track, so the switch no longer asks for a certificate rule on the student's current track because of it.
* Tools > Emails: the site notes when an email was last saved. The switch counts an email saved with its shipped words as read, and Restore the original clears that note.
* Command: wp wpcredits people_switch no longer counts a school's import that stopped part way as owed to Airtable, and before a freeze it says what is owed now.
* Command: wp wpcredits people_switch --stop-after, on a rehearsal copy, also stops at a step that was stamped before.
* Command: wp wpcredits people_switch lists the Airtable steps of the day without a date.
* Command: wp wpcredits people_fill gives the same number of blocking rows as the report of differences, and says so when that report could not be saved.
* Need help?: the Sources heading stands clear of the answer above it, on the page and in the panel.
* Administrator guide: graduating a student now links Sensei grading on Learn, where the quiz is approved.

= 1.123.120 =

Students and mentors: the privacy tools and the saved comparison of the move.

* Export Personal Data and Erase Personal Data judge whose a mentor's name is in the last comparison by the mentor it was saved with, not by today's mentor cards and lists. A mentor change made after the comparison, or two mentors who share a name, no longer hands a value to the wrong mentor.
* A mentor's name in that comparison counts as theirs only when the comparison proves it. A name it cannot place is left out of an export and kept by an erasure.
* A comparison saved by 1.123.119 still exports and erases a mentor's own addresses and username, and leaves the names it cannot place.

= 1.123.119 =

Students and mentors: the site can keep the students' and mentors' record itself. The setting that turns it on ships off. The move is the command wp wpcredits people_switch, run on 28 December. Most lines below start once the site keeps the record.

Administrators:

* Administrator Dashboard: a Students view lists every enrollment from the site's record, with a filter, Find a student, Narrow the list (Track, Institution, Mentor) and, once the site keeps the record, Download as CSV. It is read only, with a line saying so, until the site keeps the record.
* Administrator Dashboard: a Mentors view lists every mentor with their country, current students and state, with Find a mentor. It is read only until the site keeps the record.
* Administrator Dashboard, Overview: once the site keeps the record, a Students waiting for a decision queue lists the registrations to decide, and each row of Students waiting to graduate has a Graduate link to that enrollment's card.
* Students view: each enrollment opens on an enrollment card, read only until the site keeps the record. The site's record of an enrollment keeps a history row from the day it is made, and the history names the mentor.
* Enrollment card: once the site keeps the record, Administrators enroll, pause, resume, graduate, drop out, close as Not continuing, reopen and mark as spam on the card, and send the welcome email from it. Graduate takes today or a later day and an optional note, and the site graduates the student on that day.
* Enrollment card: four folds show Notes (Administrators only), Feedback, History and Earlier enrollments.
* Student Report Card: once the site keeps the record, Administrators see an Open the enrollment card link, which opens the card of the enrollment the Student Report Card shows.
* Mentors view: a mentor's card shows their record, their students and their history.
* Mentor card: once the site keeps the record, Administrators change a mentor's country, languages, expertise and hours, make a mentor inactive or active again, and keep notes about them.
* Watch card: Students and mentors move shows the freeze and each step of the switch as it is stamped, lists the students enrolled before the move with no welcome, lists a student who left or graduated whose email is not recorded as sent, and lists a student whose own certificate code differs from the track's.
* Settings > Advanced: a row, Students' and mentors' record, shows the setting. Only wp wpcredits people_switch turns it on. After a way back it says when the record went back, how many accounts were kept and why a way back stopped. A tab drawn before the switch no longer turns the record off when it is saved.
* Command: wp wpcredits people_freeze on|off freezes the record for the move. The Student Report Card and the Watch card say so. Freezing is refused while a sync or a school's import runs, and a freeze that could not be taken back says how to lift it.
* Command: wp wpcredits people_switch moves the record to the site in eight steps that resume, after twelve conditions, with --dry-run first and --yes to run. The second step makes each registration of the freeze an enrollment waiting for a decision. The third marks the emails of before the move as sent. The last lifts the freeze and emails the registrations made during it, once: New student registered to Administrators, and the received or already registered email to each student.
* Command: wp wpcredits people_switch --abandon gives up a run of the move before the site keeps the record, and --abandon --dry-run says what it would do. Turning the record back to Airtable keeps every account changed on the site and sets that run aside, so the switch can run again.
* Command: wp wpcredits people_kept lists the accounts kept after a way back, and --clear --yes ends the keeping.
* Command: wp wpcredits people_changes --since="2026-12-28 02:00" lists, as CSV on standard output, every change the site made to the students' and mentors' record since a time, to be typed into Airtable after a way back. The mentor fill's own rows and the notes import's own rows are left out, and a graduation's sealed code is never printed.
* Command: wp wpcredits people_owed prints what the site still owes Airtable before the move, and --write writes it.
* Command: wp wpcredits people_views --rebuild rebuilds every view of the record once the site keeps it.
* Command: wp wpcredits track_certificate writes a track's certificate rule without publishing the track. wp wpcredits certificate_code keeps a track's certificate code sealed on the site, typed on standard input and never printed.
* Command: wp wpcredits people_import brings the Notes cells and the record comments over as notes (--comments-only reads the comments once more after the switch, --skip-comments leaves them out), brings the mentor applications over to wait until the site keeps the record, and writes on the live site as it does on a copy, until the site keeps the record. --archive=- --held writes the private archive with the held columns.
* Sync tabs: once the site keeps the record, neither sync reads Airtable. Sync now and Run anyway give way to one line, and wp wpcredits sync_mentors and wp wpcredits people_fill refuse and say so. During the freeze the Sync tabs say since when.
* Track Builder: once the site keeps the record, it says what a new track still needs on the site and makes no Airtable column. The Student Duplicate Finder is retired.
* Students screen, Registrations tab: a Not confirmed yet view lists registrations whose student has not followed the confirmation link, and deletes them seven days after the link ends. Restoring a registration says whether its link confirms it.
* Accounts: once the site keeps the record, enrolling a student gives them an account (the one at that address, or a new one with an invitation), a closed enrollment loses its account the Student role under When a student leaves the program (a graduate keeps it), a mentor made inactive loses the Mentor role under When a mentor is no longer active, and deleting an account hands nothing to another account.
* Mentor applications: once the site keeps the record, The course is completed and the Mentor Status Checker make the mentor on the site and write no Airtable row. Imported applications show in the Selected view from the switch.
* Mentors are emailed when they are set on a student on the site: one email for each mentor, at most 25 mentors a day.
* Tools > Emails: a new area, Enrollments, with each track's welcome, Not continuing, Dropped out, Withdrawal, Certificate and New student registered. Their texts are read and saved before the switch.
* Privacy tools: WordPress's Export Personal Data gives a person's enrollments, notes, history, mentor record and registrations, and Erase Personal Data erases them and keeps the counts. They also reach a mentor's notes, calls and applications and a person's rows in a school's lists. A daily run deletes an enrollment's accessibility needs 90 days after it closes, an enrollment marked Spam after 30 days, and a half-written enrollment after a day.
* Privacy tools: every save of a record that is being erased is refused, and Erase Personal Data says it is done only after it reads the record back clean: mentor notes, group notes, call bookings and the notes in the history included.
* Mentor notes: a group note that is saved while another attendee is being erased now reaches the students who stay on it.
* Privacy tools: a note or a history row that a stopped request left half written holds nothing of the person, so an erasure that says it is done leaves nothing behind, and a write the database refuses is undone and reported. An erasure and the saves it races with read the mentor record, the notes and the call bookings afresh. A call booked by a student whose account does not name an enrollment goes under the student's own enrollment, so it is refused while that record is being erased. A note refused on a record being erased says to run the erasure again in Tools > Erase Personal Data.
* Privacy tools: a Need help? note and a call a student books hold nothing of the student until the records an erasure finds them by are saved, and a refused save undoes them and says so. A history row that a stopped request left unfinished is passed over wherever the history is read, and an erasure still finds and blanks it. On the mentor card, a details or state change on a record being erased says to run the erasure again, as a refused note already did.
* Privacy tools: Export Personal Data and Erase Personal Data reach a person's values in the last comparison of the move, and never a username or address the site holds as another person's. On another person's row, only the person's own username or address counts. A mentor's name on a student's card or roster row counts as the mentor's only where a mentor key ties it to them. Erasing a person the comparison does not hold does not wait for a running fill.
* Public feed wpcpm/v1/program-figures gives the program's figures by month and for today. It holds numbers only. Counts of one to four in its breakdowns are given as "<5". Two private routes let the post-graduation snapshot script read the graduates and keep its monthly snapshots.
* The outcome figures on the homepage are counted from the site's record once it keeps it.
* Once the site keeps the record, a student has a Student Report Card at any enrollment state but Waiting for a decision and Spam, and a mentor is an active mentor record.
* Two feedback forms of one student saved at the same moment now both stay.
* Enrollment card: a page that was open while someone else changed the enrollment saves nothing and shows the enrollment as it is now.
* Feedback form 3: once the site keeps the record, sending it moves the student to Pending graduation, and if that cannot be done, the History says so.
* Mentor Report Card: once the site keeps the record, a student's needs are read from the site's record, for their mentor and Administrators only.
* AI Mentor transcripts: opening a transcript is recorded in the audit log.

Institution Dashboard:

* Once the site keeps the record, a school's roster has one row for each enrollment, each with its own team, website, hours, mentor, program and status, and a student's file carries the grades of the enrollment the school was allowed on. A student waiting for a decision reads "Waiting for a decision".
* While the record is frozen, a school's correction, its Mark as dropped out and its Mark as graduated are refused with the day saving comes back, and what the school typed stays in its boxes.
* Once the site keeps the record, a school's confirmed list enrolls each student on the site at Enrolled. A student known outside the school is not enrolled and is counted in one sentence. While the record is frozen a checked list waits.
* Mark as dropped out asks a reason (Withdrew or No participation), and the site emails the student, the school's contacts and the tutor.
* A program that is no longer offered is told to the school, and a list that held back students raises one request on the Requests from institutions card.
* The semester report reads the students' reports and answers from the site's record once it keeps it.

Students:

* While the record is frozen, the Student Report Card and the feedback forms keep what a student typed and say when saving comes back.
* Once the site keeps the record, the Student Report Card reads and saves the report answers and hours on the student's own enrollment and asks Airtable nothing. A save that cannot be made just then keeps what was typed.
* Each enrollment keeps its own screenshots, and the certificate code shows read only on the card once its day is recorded. A student sees Earlier tracks, each opened read only.
* The feedback forms save their answers on the student's enrollment.
* Once the site keeps the record or while it is frozen, a student who registers gets an email with a link to confirm the address. It works for three days, and a registration counts once confirmed.
* Student Report Card: the report form keeps its dropdowns and team tiles inside their boxes, and the feedback forms stack their questions below 854px.

Mentors:

* A mentor reads the earlier track they mentored.

Guides:

* The Student guide's and the Mentor guide's pictures of the Student Report Card and the Mentor Report Card show made-up names only.

= 1.123.118 =

Claude access: the talks with schools.

* One institution now gives each school's talks: whether it is assigned to you, its next step, its follow-up, last contact and first students dates, its estimated students and how many talks notes it has. It also gives its ten newest talks notes and the answers the school gave on the sign-up form, without its contact or signer. Email addresses and phone numbers in them show as [email hidden] and [phone hidden]; names stay as written. Every account ticked under Who may connect gets them.
* A new question, Schools assigned to you: every institution assigned to you on its Talks card, 25 a page, the soonest follow-up first. Open leads assigned to you are counted, not listed.
* An institution marked SPAM is never a match of One institution and never listed in Schools assigned to you.

= 1.123.117 =

Mentor application and institution application: Greek joins the language list.

* Become a mentor: "Languages in which you could mentor students" now lists Greek, between German and Gujarati. The institution application asks which languages its students study from the same list, so Greek shows there too.

= 1.123.116 =

Cohort timeline and AI Mentor transcripts: small fixes.

* Cohort timeline: a half-year over only one or two of the chart's months showed its name cut short ("July to ..."). It now shows its year, with the half-year's name when you point at it.
* Cohort timeline: on a narrow screen a flag such as +675 was wider than its month and ran over the next one. A month's column is now never narrower than its flag, and the chart scrolls sideways when the screen is narrower than that.
* Cohort timeline: the places line's value sat over the last months' flags. It now stands just past the line's end.
* AI Mentor transcripts: the list and a transcript's heading name the student by their account's name instead of the record ID. The record ID stands in when the account is no longer there, and in the heading of a record that more than one account shares.
* AI Mentor: on a student's Student Report Card, an Administrator now reads "No AI Mentor messages in the last 90 days." with no link when nothing is kept, instead of a count of 0 and Read the transcript.
* Student Report Card: on a student's card, an Administrator's AI Mentor line and Tools from our sponsors line sat bare at the card's edge, with the module's arrows under them. Each now has its own section and heading, like every other module.

= 1.123.115 =

AI Mentor R4: learner memory.

* AI Mentor: it now keeps notes about each listed student between sessions: four lists (topics the student knows well, topics to practice, how the student likes to learn, what the student is stuck on) and one short summary for each day. A daily job updates them from the student's messages and the AI Mentor's replies, up to 50 students a run, with three tries for a batch.
* AI Mentor: the notes and the latest summary go with the student's turn, after the persona and before the fixed rules, as information and never as instructions. The fixed rules now say so for notes from earlier sessions.
* AI Mentor: a new setting on Tools > Need help?, Remember earlier sessions, on by default. Off stops the updates, leaves the notes out of turns and hides them; nothing stored is deleted.
* AI Mentor: the student's Student Report Card gets a fold, What the AI Mentor remembers about you, with Forget for each note and Forget everything. A forgotten note is not written again.
* AI Mentor transcripts: an Administrator sees the student's notes and session summaries above the transcript, read only.
* AI Mentor: before a note is stored, web and mail addresses, @handles, phone numbers and words that match the student's own name or school are taken out. It is a best effort.
* AI Mentor: a summary is kept 90 days, and all of a student's notes go 90 days after the last message. They are included in WordPress's personal data export and erasure, deleted with the account or when the account is taken off AI Mentor for these accounts, and removed on uninstall.

= 1.123.114 =

* People: the site begins keeping its own record of students and mentors in the background, behind a setting on Settings > Advanced that ships off. Nothing a person sees changes.
* People: the Watch view gains a card, Students and mentors move, that shows what the last comparison found.
* People: three WP-CLI commands, wp wpcredits people_fill, people_parity and people_import. The import writes nothing on the live site in this release.

= 1.123.113 =

* The three emails a student gets after registering say "an Administrator" where they said "a program manager". An email among the three that an Administrator edited on Tools > Emails keeps its edit.
* A link inside a hint on the public forms is no longer faded with the hint, so it meets the contrast WCAG asks (it read 3.28:1 where 4.5:1 is asked).

= 1.123.112 =

Scan release 2, part one.

* A press that cannot be taken back asks first even with scripts off: a page names what it acts on and whom it reaches, with one button that does it and a way back. Deleting a sponsor application, withdrawing an uploaded agreement, canceling an event, removing a sponsor report's PDF, voiding a claim and removing a sponsor's account each ask.
* The semester report's Approve saves what the editor holds before it approves, and asks first, naming the institution, the semester and how many accounts are emailed. Ask the students asks too, with how many it writes to.
* The call calendar names the time zone its times are in, and offers the device's zone with one press.
* A signed or edit-restricted PDF that opens without a password is accepted, with a note for the reviewer; one that needs a password, or whose protection cannot be checked, is refused in words true for it.
* On the Sponsors screen, Take it out of force asks first, naming the company and how many of its accounts get the note. Void, Remove, Take it out of force, Record it as on file and each queue's Open on the Administrator Dashboard name what they act on for a screen reader, and so do Remove and Re-add on the Institutions screen. The No account view says when an address already has an account, which Create account then attaches; the Attach account box shows its label, the seed buttons have a heading, and a shared offer's counts are left empty.
* On the Sponsor Dashboard, each offer's buttons, each waiting post's and the mentor tiles' name their item for a screen reader, a mentor's photo no longer repeats the name beside it, and a message's edge and a card's action follow the writing direction. The sponsor application form's level choices and logo files are named groups. The Need help? question box has a label.
* The sponsor applications queue reads only the rows it shows and counts to 200, and the sponsor and institution application forms check for a second application from one address without reading every open application.

= 1.123.111 =

* Claude access: a question now refuses an account that is not ticked under **Who may connect**, however it is reached.
* Claude access: each question's description says that each call is logged and counted, and that nothing else on the site changes.
* AI Mentor: a search's tool call now keeps each passage's number, title and link, not its text, and what it was given cut to 200 characters.
* AI Mentor: a reply no longer carries an unused html field.
* AI Mentor: a message of more than 8,192 bytes is refused before it is cleaned.
* AI Mentor: a refused request gets one plain sentence.
* AI Mentor: a new card, **AI Mentor messages in the last 7 days**, on the Need help? screen counts how each message ended on each UTC day, with no message or reply.

= 1.123.110 =

* Claude access: **One institution**, **A student's tracks** and **A mentor's students** now give the address of each school's or person's page on the site, as an Administrator opens it: the institution's page on the Institution Dashboard, the Student Report Card and the Mentor Report Card. Answers still give record IDs, never names.
* Claude access: the two student writes added in 1.123.103 are no longer registered, since no Claude connection could call them. Claude access offers eight read-only questions.
* Claude access: for **A student's tracks**, **A mentor's students** and **Mentor applications**, the log keeps only the length and a short hash of what was typed to look someone up, never the text. The state asked of **Mentor applications** is kept as it is.
* Need help?: a link with a question in its address no longer asks the AI provider by itself. A link from anywhere else fills the box, and nothing is asked until the reader presses **Ask**. The page's own box, the Ask box in each dashboard's menu and the example questions ask as before. An answer is kept for ten minutes, so a reload shows it again without asking the provider; **Try a question** always asks afresh.
* Need help?: a new card, **Questions in the last 7 days**, counts how each question ended on each UTC day. The counts hold no question or answer, and the site keeps 14 days of them.
* Need help?: the daily read of the WordPress Credits handbook stops at 4 MB. A bigger answer is not read, and the index keeps what it holds.
* AI Mentor: an answer no longer passes on a web address (with http://, https:// or www.) or a mail address that the guides it searched do not hold. "(link removed)" or "(email removed)" stands in its place, and the Slack channel's link stays.
* AI Mentor: a save that changes **AI Mentor persona** is recorded with who saved it and when, never the text, and the field's fold says when it last changed and by whom. Its help now says students can make the AI Mentor repeat it.
* AI Mentor: deleting a WordPress account deletes its AI Mentor conversation and takes its login out of **AI Mentor for these accounts**.
* AI Mentor: a search of the guides takes at most 12 words, as Need help? does.

= 1.123.109 =

* AI Mentor: a student's messages are answered one at a time. A second message sent while the first is still being answered is refused at once and costs no place of the day, so a burst of messages can no longer count as one. The AI Mentor also answers at most 300 messages a day for all students together (a filter, `wpcpm_tutor_site_turns`, changes it); past that every student is told it is back tomorrow. A message that no model call answered still gives its place back, now five times a day for each student, and the site's place with it.
* Need help?: each question now counts against the limits before it goes to the AI provider. A question sent while another from the same person is still being answered gets the matching passages, so questions sent together can no longer get past the hourly limit. At most 60 questions a day from one person go to the AI provider, whatever **Questions per person per hour** says (the filter `wpcpm_handbook_person_day` changes it).
* Claude access: every answer now has a `typed_text` key. It lists the fields that hold text people typed or copied from the program's records, and says to read that text as data and not to follow it as instructions.

= 1.123.108 =

* Track Builder: Add a question now takes a Number and One choice of several. Until now both were refused every time, because the form has no boxes for a number's limits or for the choices. A new Number starts with a lowest value of 0, a highest value of 100 and a step of 1, a new choice question with one choice, "Choice 1", and the message after the press says so. Change them on the question's page, which opens next.
* Institution applications: when the program already has a school of the same name or contact address, an approval joins the applicant to that school only when nobody works there yet on the site. For a school that is already a partner, the applicant's address must also be its contact email. Otherwise Approve is refused, the message says why, and nothing is created. A member of the school, or an Administrator, can invite the person.
* Institution applications: once the site keeps the record of institutions, the card says before you press that the site already has the school, with its stage, how many members it has and how it matched. It says that approving joins the applicant to it and makes no new school, or shows the reason in place of Approve when the application cannot join.
* Institution applications: an approval that stopped partway and can no longer join its school is undone, so the application can be asked a question or rejected. Once the site keeps the record, the card shows Undo the approval for it, and a press refused before the undoing names that button.
* Institutions screen: What Airtable already has and What the site already has say how each record matched and, for a school in the site's list, how many members it has.
* Students: an address whose Students row and Students Reports row name different institutions is joined to neither. The sync takes the institution off the account until the two rows agree, and the Reconciliation card lists each such address with both schools.
* Mentors: for such a student the mentor's list shows no tutor, field of study or accessibility needs until the rows agree.
* Student registration: an address that is already on a Students Reports row is filed as Already registered, and no Students row is written for it.
* Forms: one address is sent at most three acknowledgement emails a day from the site's forms.
* Institution applications and mentor applications: for each of the two forms, Administrators can send the confirmation link again 50 times a day between them, apart from the form's own daily limit.
* Institution Dashboard: one member's enrollment checks have the same hourly and daily ceilings as the school's, and the messages say whose ceiling was reached. A school's history notes a day when many rows of its lists could not be imported.
* Privacy: the REST API's list of accounts stays closed to everybody but Administrators. The check now also runs where the request is answered.
* Institutions import: a read saved to a file never writes over a file that is already there. Choose another name, or remove the file first.
* Administrator guide: the steps for deciding an application, for an approval that stopped halfway, and a new one, A student whose two rows name different institutions.

= 1.123.107 =

* Institution roster: an empty Hours cell now says why it is empty. A student on a track who has not logged any hours yet reads "No hours logged yet". A student on a track whose report form has no Hours question, so they were never shown the hours box, reads "Hours not tracked on this track". Anybody on no track, such as a lead or a student who graduated or left, still reads "Not recorded". A logged 0 still reads "0 of 150" (WordPress/WPCredits#291).

= 1.123.106 =

* AI Mentor: Enter sends the message, and Shift+Enter starts a new line. While an input method is still composing, as in Japanese, Chinese or Korean typing, Enter does not send.

= 1.123.105 =

* AI Mentor, a chat on the Student Report Card for the accounts an Administrator lists. A student whose login is in AI Mentor for these accounts, a new setting on the Need help? screen, gets an AI Mentor card. It answers from the program's guides and links the parts it used, answers a general WordPress how-to question marked Not from the program's guides, and asks what the student has tried before it solves an exercise. While Send to mentors is on, it offers to send a question that is for the mentor. A student can send 30 messages a day, set in AI Mentor turns a day. When the model cannot answer, the card shows the parts of the guides that match the message. The list starts empty, so nobody sees the card until an Administrator adds a login.
* AI Mentor persona, on the Need help? screen, sets how the AI Mentor speaks. The program's rules are fixed and come after it.
* What the AI Mentor sends to Google for each answer: the persona, the fixed rules, the student's last ten messages and replies, the new message and the guide passages it found. Never the student's name, address or record.
* AI Mentor transcripts, a new view on the Administrator Dashboard, lists the accounts that wrote to the AI Mentor in the last 90 days and opens one account's conversation with its searches. Each opening is recorded, and the last five readers are listed under Read by. An Administrator viewing a student's Student Report Card sees only how many messages the student sent, with a link to the transcript.
* Conversations are kept 90 days and then deleted. Export Personal Data and Erase Personal Data cover them, and uninstalling the plugin removes them.
* A Need help? note about a student who is also a mentor no longer counts toward that mentor's engagement.
* Administrator guide: the AI Mentor settings and the AI Mentor transcripts view.

= 1.123.104 =

* This release is the Administrator guide, its links, and two fields of the Talks card. While the site does not keep the record of institutions, nothing anyone sees on a screen changes.
* Once the site keeps the record, a school's Last contact and Help desk link are changed on its Talks card, and a lead's Last contact on its page. Last contact cannot be a day after today. A help desk link must start with https://, as a lead's always had to, and Open the help desk link under its box opens it.
* Administrator guide: ready for the site keeping the record of institutions. The start page lists what changes for an Administrator, the switch's job runs from telling the Administrators to switching off the six Airtable automations, each kind of line in the import's summary says what to do, and the glossary has talks, lead, stage and due. It also says what the institutions sync does once the site keeps the record, when the first Monday email goes, and where Last contact and the help desk link are changed.
* Once the site keeps the record, the Talks card has a How to do this link to the guide, a lead's page too, and the Institutions screen's notice about Airtable's copy ends with How to read this.
* Settings, Create accounts automatically: once the site keeps the record, its description names the institution's contact email on the site in place of Airtable's.
* Administrator guide: five clips, one under each daily job of the talks, and pictures of the Talks view, the Talks card and a lead's page.
* Spacing: with the script off, the Decide heading stands 12px over its panel. On the Sponsor Dashboard the error summary, a group's note, an empty view and the mentor tiles follow the shared rhythm, and on a phone nothing on Your sponsorship or the Usage card is wider than the screen, and the usage chart names every other month.

= 1.123.103 =

* Need help? shows three questions to try, chosen for the reader's role, in the box on every dashboard and on the Need help? page. Pressing one asks it.
* When nothing in the guides answers a question, Need help? links the WordPress Credits Slack channel.
* Send to mentors, a new setting on the Need help? screen, lets a student with a mentor send a question Need help? could not answer to that mentor. The mentor gets an email and can reply to the student directly, and the question waits on the Mentor Report Card, tagged Question waiting, until the mentor presses Mark as answered. A student can send three questions a day, and a student without a mentor is pointed to the Slack channel instead. The setting is off, so nobody sees any of this until an Administrator turns it on.
* Tools > Emails: a new email, A student's question, to the mentor.
* Export Personal Data and Erase Personal Data now cover a student's questions to a mentor and the notes Need help? writes for them.
* Claude access: two new abilities, wpcpm/post-student-message and wpcpm/add-mentor-note, for the program's own tools. Each acts only for the signed-in student and is refused to every Administrator, so no Claude connection can call them. Their calls are logged with record IDs and none of the text.
* Administrator guide: the Send to mentors setting, the new email and the ten abilities. Student guide: the questions to try.

= 1.123.102 =

* Collaboration Agreements: Reinstate is refused for a school whose stage is outside the active stages, from the Institutions screen's Agreements tab, from the Administrator Dashboard and from a page drawn earlier. Reinstated, the next institutions sync would close it again. Nothing is written and nobody is emailed; the refusal says to move the school to an active stage first. The same holds for a school no longer in the site's list of institutions.
* Administrator Dashboard, Collaboration Agreements: such a school's revoked row has no Reinstate, and one more line says its stage and where to move it, or that it is no longer in the site's list. The count is unchanged.
* With the site's own record of institutions still off, as it is today, these two are the only changes anyone meets in this release.
* Institutions screen, once the site keeps the record: its sentences say what is true then. They name the site's record, the Talks card and Your institution's details in place of Airtable, and no longer send an Administrator to a sync that cannot help. The sync card is Institutions sync.
* Talks card, once the site keeps the record: a note refused because someone else was adding one at the same moment comes back in its box, and a note refused for its length comes back whole.
* Administrator guide: the stage rule of Reinstate, and the Institutions screen's sentences once the site keeps the record.

= 1.123.101 =

* Need help? answers from this site's own guides. The site keeps an index of the Student, Mentor, Institution, Sponsor and Administrator guides, the FAQ and the WordPress Credits handbook's pages. It finds the five passages a question needs, and the AI service set up in Settings > Connectors writes a short answer from them in the language of the question. Every answer lists its sources, each linked to the section it came from. Until now each question went to Google with web search on, and the site's guides were never read.
* Each person gets answers only from passages their own access level lets them read, and the guide written for their role comes first. The FAQ is read only while it is public, and a change to its access applies from the next question.
* When the AI service cannot answer (none is set up, it is busy, or it refuses), Need help? shows the three parts of the guides that best match the question, with links, under one sentence that says why. Past the hourly or daily limit, people get the same passages instead of no answer.
* The plugin keeps no AI key. The provider and its key are core's, in Settings > Connectors. The provider and key rows are gone from the Need help? screen, and the first load of this version deletes the stored Gemini key from the settings. Model stays a setting, gemini-flash-latest by default.
* Tools > Need help?: How answers are produced shows the provider, whether it offers the model, each source with its passages and when it was indexed, the handbook's last sync, and Rebuild the index.
* A page is indexed again each time it is saved, and each release's republish of the guides is such a save. The whole index is rebuilt after each release, and every day the handbook is read again from make.wordpress.org. A failed read, or a handbook page sent incomplete, keeps what the index holds, and a page the database cannot store fails the sync, which the screen reports. wp wpcredits guides shows the index, rebuilds it, loads the handbook from a saved file and shows what a question would be given.
* Claude access: an eighth ability, Search the guides (wpcpm/search-guides), returns the passages that best match English search words.
* The panel, the Need help? page and the Ask box in the dashboards' side menu say where answers come from and where the question goes. Only Administrators see the AI service's own error text.

= 1.123.100 =

* Institutions: the site can now keep the record of institutions itself, and Airtable gets a copy. Nothing changes until an Administrator ticks "The site keeps the record, and Airtable gets a copy" on Settings, tab Advanced. With it off, the site reads the institutions from Airtable exactly as before. The import from Airtable and the switch are run with the product owner.
* Administrator Dashboard: a new Talks view, once the site keeps the record. It lists the follow-ups due, oldest first, and the schools by stage, your own or everyone's. Find a school searches all the talks, and Add a lead adds a school. The menu counts your own follow-ups due.
* Institution Dashboard, For Administrators: a Talks card comes first, for Administrators only. It holds the school's stage, next step, follow-up date, assigned Administrator, country, estimated students and the day its first students begin, and your notes. Program details keeps what each school asks for, such as hours, dates and reports. A school never sees the card.
* The stages the Talks card offers follow the Collaboration Agreement: Confirmed and Student only once it is settled. A move out of the active stages asks first. A save made after someone else changed the same talks is refused, and the card shows the values as they are now.
* Leads: a school the program has not talked to yet can be kept as a lead, which is never written to Airtable. A lead can be closed and reopened, and moved into the talks as an institution. A closed lead can be deleted: it goes to WordPress's Trash with its notes.
* Each Monday, every Administrator who has an area or an assigned school, and follow-ups due, gets one email that lists them.
* Institutions screen: a notice lists the schools whose changes are not in Airtable yet. An application names a lead of the same name or address, so the lead can be moved into the talks first and its notes come with it.
* WordPress's Export Personal Data and Erase Personal Data tools now cover a lead's contact. The eraser blanks the contact person and email, and keeps the lead and its notes.
* Administrator guide: jobs and reference entries for the talks, leads, the Monday email, Airtable's copy, the import and the switch.

= 1.123.99 =

* Mentor Report Card, Plan a group session: the form says where the link to the call comes from. It is the one in Where we meet, under Your availability for calls; a session has no link of its own. A mentor who has set no link is told so there, and where to add one.
* Mentor guide, Group sessions: says the same.
* Institution Dashboard, Representatives and tutors: when the school's contact had an account that was removed from the school, their row no longer says they have no account on this site. To representatives and Administrators it says their account is no longer among the institution's people and that an Administrator can add them again; a tutor reads only that the program records name them, and so does everyone when that account now belongs to another institution. The same on the Institutions screen's Accounts tab.
* Institution Dashboard, Viewing as institution: a school's name too long for the box can be read whole by pointing at the box, and by assistive technology that reads titles. The box keeps its size and place.
* Institution Dashboard, Invite a colleague: after Send invitation, the outcome (the invitation sent, or why nothing was sent) stands under the section's opening sentence, directly over the Email address box. The outcome of Resend or Cancel invitation stays over the invitations waiting.
* Institution Dashboard, Agreement, for Administrators: the note at the top no longer repeats what the school's own sentence under it says. It drops the state for a generated template, a copy waiting for review or a returned copy, and its first sentence for no agreement or a revoked one. Where this site and Airtable disagree it reads as on the Overview. What Airtable records stays. The Overview's row reads as before, and a school's own page does not change.
* Student Report Card, for Administrators: saving a student's report form, hours, a feedback form or removing a report picture on that student's card now brings you back to the same student's card, with the outcome there. Before, it opened the first student A to Z, and the outcome was shown on that other student's card. A student saving their own form lands where they did before.

= 1.123.98 =

* Institution Dashboard, Overview: the figures add how many students are waiting to graduate, beside graduated. "On the program now" and "waiting for a mentor" no longer count those students, so the figures after "signed up" never add up to more than it.
* Good to know adds four facts about the school's students, each with See them and no tag, counted nowhere: the students who have not signed in yet (only accounts made since the site began recording sign-ins; the page says whether, never when), the students who finish within 30 days, the placements that ended and are still open, and the students waiting to graduate, with the day the wait began when the site knows it. A tutor is not shown the first or the third. An Administrator viewing the school sees them as the school does.
* A new block, What your students work on, lists the teams of the semester's students with how many are on each, and says how many mentors work with the students on the program now and for how many of the semester's students more than zero hours are on record.
* See them opens the Students view with those students alone, and Show all students brings the whole roster back. The list of students who have not signed in yet says which accounts it leaves out.
* Students: the Current group keeps the students waiting to graduate and its line says so ("With a mentor assigned or a progress record already started, students waiting to graduate included."), since the Overview's "on the program now" no longer counts them.
* Representatives and tutors counts the people with an account here: the program's contact who has no account yet is still listed and no longer counted, on the dashboard and on the Institutions screen.
* The head's icon column is the icon's own width, so the school's name stands one gap from its icon.
* A school whose Collaboration Agreement is not settled is shown none of the above.
* Administrator guide: a clip under "Invite a representative or a tutor for a school, and keep its tutor list" shows the job on the new Institution Dashboard.

= 1.123.97 =

* The Institution Dashboard's head keeps its width when a school's site icon does not load. In 1.123.96 the title and the facts were squeezed into a narrow column for such a school.

= 1.123.96 =

* Institution Dashboard: the page is drawn in the dashboards' frame, as the Administrator Dashboard and the Sponsor Dashboard are, with a menu down the side and a page of its own for each item: Overview, Students, Enroll students, Semester reports, Your institution, Agreement and Events. The Institution guide and Program updates open in the same frame.
* The Overview holds the school's figures, what waits for the school and what is new. Enroll students is a page of its own, at its own address.
* An Administrator who belongs to no school chooses a school first, while two or more exist, and changes school with "Viewing as institution" at the top of every page.
* A school with no settled Collaboration Agreement: its representatives see only the Overview and the Agreement, and its tutors no page. The screens and the Settings choice that describe this say so in the same words. Of the three emails, the one that says an agreement was revoked describes what such a school reaches; the other two name the Agreement view.
* On every screen of the plugin that sends a reader back to a place on the page after a form (the dashboards, the Report Cards, the public forms and the wp-admin screens), the keyboard focus now lands on the message that says what happened, whether the form was refused or not.
* The Institution guide and the Administrator guide describe the new page, and what a tutor sees.
* In wp-admin three sentences change with it: the Settings choice and its description, the question the Institutions screen asks before an agreement is revoked, and the message after it. Nothing else changes on any other screen.
* A semester report's heading, on the dashboard and on paper, and the title of its PDF no longer begin with "Private:".
* Install this release and WPCredits theme 1.32.29 the same day, the plugin first, and roll them back together. If the plugin alone is rolled back under theme 1.32.29, the Institution Dashboard of 1.123.95 or older has no site header and no title, and the theme's new sheet does not dress it.

= 1.123.95 =

* Feedback forms: a student who finishes Finishing up (Feedback form 3) on their Student Report Card is now set to Pending graduation in Airtable's Students table, as Airtable's own form does, and is on the Administrator Dashboard's card "Students waiting to graduate" at once. The site finds the student's row by its record, writes only over a track, and sends no email.
* The status is set once, never costs the student their answers or more than a few seconds, and is never written over a status that is not a track. If it cannot be set at once, the student is listed on the card with a line saying why, and the students sync tries again at the end of each run. A form finished before this version is not touched.

= 1.123.94 =

* Administrator guide: six short clips show a job done on the Administrator Dashboard, from the first press to the result: a school applied, a signed Collaboration Agreement arrived, a school's other requests, a student is waiting to graduate, reading the cohort timeline, and finding a job in the guide. Each plays only when pressed, has no sound, shows the guide's own words in the picture and carries a captions file.
* Administrator guide: a new reference section, "The card of students waiting to graduate": what the card lists, how a student comes onto it and leaves it, its columns, how it counts, what "Waiting since" and "Before" mean, and its limits.
* Collaboration Agreements: the review of a signed agreement now shows the name the institution typed when it generated the agreement. Until now that line read "(not recorded)" every time. An agreement uploaded before this version still reads "(not recorded)".

= 1.123.93 =

* Administrator Dashboard: the Events card stays on the Overview when no event waits, so the events coming up and "Plan an event of the program's" are always there. Its row then reads "Nothing waiting, 2 coming up" (or "none coming up"), with Open and no age tag.
* The count of decisions at the top, the menu's count and the line of empty queues count only the events that wait, as before.
* Administrator Dashboard: a new card, "Students waiting to graduate", in Waiting for you after Requests from institutions. It lists every student whose Status in Airtable's Students table is Pending graduation, oldest first: the student (linked to their Student Report Card), with their institution under the name, then track (linked to its Learn course), mentor, hours and "Waiting since". A very long unbroken name breaks rather than widen the card. Its "How to do this" opens a new guide job, "A student is waiting to graduate". Nothing about a graduation is changed on the site.
* The students sync now keeps, per student, the day it first saw them pending. A student already pending at the first sync after this release reads "Before" that day.
* The card's count joins the decisions that wait: the count at the top, the menu's count, the wp-admin Overview's list (to the Students screen filtered by Pending graduation) and the assistant's answer about what waits. A test institution's students are listed and not counted. With nobody pending, the card is not drawn and the line of empty queues names it.

= 1.123.92 =

* Administrator Dashboard: every card is drawn alike. One head holds the title, how many wait, the age and "How to do this"; each item gives its name, a line of facts and its state in words; the card ends with its link to the wp-admin screen.
* Each item has one "Decide" row of buttons. Some decisions act at once; others open a panel under the row, holding a note or what the act does, with the button that names the act in full, such as "Reject the application", and Cancel. One panel per item is open at a time, and Cancel sends nothing.
* A school's request: Mark as handled or Decline opens one optional note, "What you did about it", then "Mark the request as handled" or "Decline the request". A sponsor post's "Preview the post" is now a link beside its facts.
* Canceling an event of the program's own first says what canceling does, with "Cancel the event" and "Keep the event".
* A wide table reads as one block per row when its area is narrow, as on a phone. Nothing scrolls sideways.
* Nothing changes on any other screen: the wp-admin screens, the Sponsor Dashboard, the Institution Dashboard and both Report Cards look and work as before.

= 1.123.90 =

* The site now emails a mentor when a student is assigned to them: one email per mentor per sync, listing every student just assigned to them with the track, the institution, the start date and the address, and a link to the Mentor Report Card.
* Nobody is emailed about students already on a list. The first sync after this release only remembers who is there, and says so in its report.
* A switch, on by default: Settings, Students and mentors, Accounts, "Students assigned to a mentor". The email's text is "Student assigned, to the mentor" on the Emails screen, under Invitations.
* Two guards. At most 25 mentors are emailed per sync, the rest at the next one. And a scheduled sync that would email more than half of the mentors who have students at once (and at least 20) emails nobody and says how to go on. The sync's report has a new row, "Mentors emailed about assigned students".
* Until the welcome emails Airtable sends are switched off, a mentor is also copied on the student's welcome email.

= 1.123.89 =

* A graduate keeps the Student role and the Student Report Card: a student who holds the role when they reach a past status that reads as graduated, completed, finished or passed is no longer shut out by "When a student leaves the program". A graduate who had already lost the role is not given it back, and nobody is invited. Any other past student loses the role as before.
* When a student is moved to another mentor, the students sync cancels their upcoming one-to-one calls with the former mentor, and both receive the "Call canceled" email with a calendar file. A call already under way is left. The email says when it was the site that canceled, and why.
* An institution with no stage in Airtable is left alone by the institutions sync from now on: its agreement record is kept and its people are not taken off it. People taken off at earlier syncs are not put back. One at a stage outside the active list, or gone from Airtable, is closed as before.
* Settings: under "When an institution leaves the pipeline" the second choice now reads "Leave its people in place, able to open only its agreement", and the help says what either choice does.
* Institutions screen, Agreements tab: a new "Revoked agreements" card lists each institution whose Collaboration Agreement was revoked, with a Reinstate button that asks first. A school that has left the pipeline is listed without the button. Reinstate no longer depends on a signed agreement waiting on the Administrator Dashboard.
* The Administrator, Mentor and Student guides say all of the above.

= 1.123.88 =

* The Administrator guide's reference (the screens, the settings, the tools, who can read what, running the site, the feedback surveys) is rewritten into short entries. A setting is one line: what it changes, its choices, its default. Tabs, columns, states and emails are tables. Each part ends with links to the jobs done there.
* Every statement of the reference was written from the code and checked against it by a second reader. Release history and code names are gone from it, except in the one table kept for whoever maintains the site.
* The Emails part lists every email the site sends, by area, with who gets it and when.
* The long Sponsors part now has thirteen parts of its own (the record, accounts, the application form, offers and codes, posts, tiers, the Partners page, reports, events, test sponsors and more), so it folds like the rest of the reference.
* Corrected in the step-by-step jobs: what else stops an approval, when a public form is closed, what a selected mentor application's lapse depends on, who is emailed about a sponsor's event, and a few more.
* About fifty help texts, notices and confirm questions on the plugin's own screens said something the code does not do, or were out of date. They now say what happens. Examples: removing a member of an institution emails nobody, the toolbar link to a dashboard is there whatever the landing page switch says, and Largest upload also limits a sponsor report's PDF. Two choices are renamed to say what they do: Remove the Mentor role (the student list is cleared with either choice) and, under Who can ask, Students, institutions and sponsors as well. Five retired emails in the Log end (no longer sent). Nothing behaves differently.
* On a phone the guide's tables keep tighter cells, so most fit the screen without scrolling.
* For developers: `bin/test-guide-labels.php` now covers the reference too, so a name it prints in bold must be a name in the code.

= 1.123.87 =

* The progress bars on the Students, Mentors and Institutions sync tabs, the Student Duplicate Finder's scan, the invitations card and the Mentor Status Checker are the browser's own progress bars now, not hand-built ones. They look as before, stripes included, and screen readers announce their value without the extra markup. Nothing else changes.

= 1.123.86 =

* The Administrator guide now starts with the jobs an Administrator does, each as numbered steps with the names on the screen: for institutions, students, mentors, sponsors and running the site, about a hundred in all. Each group opens with its whole path, and each job says what happens next and who is emailed.
* Two new parts of the guide: Start here, with the Administrator Dashboard at a glance and how to open someone's page as they see it, and Where does it stand?, four tables of what a screen shows, what it means and what to do next.
* In each job, What happens next and Good to know are drawn as notices, each with its own tint and mark, so the steps, what follows them and what to watch for are told apart at a glance.
* The guide's page has a search box. It looks through the whole guide, lists the places that hold your words and marks them. Press / to reach it.
* The reference (the screens, the settings, the tools, access and running the site) is folded under its headings, so the page opens on the jobs. A link or a search result opens the part it leads to. Without script, or in a browser that cannot find text in a folded part, every part stays open.
* Each card on the Administrator Dashboard that waits for a decision has a How to do this link to its job in the guide. The queue of applications to mentor and the Registrations and Interests tabs of the Students screen have one too.
* The Administrator guide no longer repeats the Student guide and the Mentor guide. It links to both, which an Administrator can open.
* The reference was checked against the code statement by statement, and the 107 statements that were wrong are corrected.
* For developers: `bin/test-guide-labels.php` fails when a name the guide's new parts print in bold is not a name in the code. A job points at another with `[[its heading]]`, and the build stops on a pointer to a heading that is gone. `bin/test-guide-jobs.php` ties each How to do this link to its job. The guides' table is `bin/docs-guides.php`.

= 1.123.84 =

* Every institution has an assigned Administrator. Settings > Institutions has a new section, Areas of responsibility: one Administrator for a country, or for a region, never two for the same country. A new application takes the Administrator of its country's area, and approval keeps it. Once the areas are set, the Countries table in Airtable no longer decides who follows an institution up.
* The assigned Administrator is emailed when an institution is assigned to them, on a new application or when somebody reassigns it, and is the only one told of an application that has an Administrator. An application no area covers goes to the agreement notification addresses, or to every Administrator, as before.
* A school added in Airtable is given its area's Administrator by the institutions sync, and that Administrator is emailed.
* An Administrator reassigns an institution from its details card. The queues, the Administrator Dashboard and the school's Institution Dashboard name the assigned Administrator, with their booking link.
* An invitation to an institution has a Level: Representative, or Tutor. A tutor sees the students, their Student Report Cards and the semester reports, and changes nothing.
* Each school keeps its tutor list on the site, in the Tutors section of its People card. The Tutor box on the enrollment form reads that list, not Airtable.
* New command: `wp wpcredits institutions_seed` fills in the areas, booking links, assignments and tutor lists once from Airtable. Run it with `--dry-run` first. It never replaces what the site holds and sends no email.

= 1.123.83 =

* The cohort timeline's outlook no longer says how many mentors to recruit. A short program's line says from which month the confirmed students need more places than the mentors have; the number stays in the Mentors to recruit figure above it.

= 1.123.81 =

* The company's logo in the Sponsor Dashboard's head is shown whole. Its box is as wide as the logo needs, up to 220px, where a fixed 176px box cut a wide wordmark on both sides.

= 1.123.80 =

* Every card on the Sponsor Dashboard's views is open when the view opens, as the owner asked. A card still folds with one press on its title, and the forms inside a card (New offer, Edit this offer) and each offer's row keep their own fold.

= 1.123.79 =

* An update for sponsors opens in the Sponsor Dashboard's frame for an Administrator too. Before, only a sponsor's own people read it there, and an Administrator, the sponsor menu's Program updates included, got the post outside any dashboard.
* Program updates and the list of updates beside one keep the sponsor an Administrator is viewing, as the Sponsor guide's link does, so the menu leads back to that sponsor.

= 1.123.78 =

* The Sponsor Dashboard is drawn in the dashboards' frame, as the Administrator Dashboard is: a menu down the side and a view for each item, each at its own address (`?wpcpm_view=`). Overview, Your sponsorship (while the tiers are switched on), Offers, Students reached, Mentors to sponsor, Your company and Agreement; under Help the Sponsor guide, Write to the program (the company's contact at the program) and the Ask box. A view's menu item counts what waits in it.
* The Overview leads with what the company's support did: the company's name and logo, a thank-you that says how many people its offers reached this year and how many mentors it sponsors, and New offer. Under it the figures (people reached this year, codes claimed of the codes loaded with the codes left where they run out first, the mentors it sponsors), what waits on the company's people as rows with a status tag in words and a link to the card that holds each, the offers in play as program cards (state, what you get, claimed, last day, who it is open to, claims a month for the last six months, Change the offer, See the claims), and the mentors looking for a sponsor.
* The Offers card: New offer is a button and the form opens under it, open again after a save that was refused; each offer's state is a status tag; "(primary)" is no longer printed.
* The Sponsor guide opens in the Sponsor Dashboard's frame with its sections listed beside it, and each program update a sponsor reads opens there with the other updates listed beside it, as the Administrator guide and updates do. Program updates is in the menu.
* The At a glance strip, the Resources block and the four movable sections are gone: what the strip counted is on the Overview and in the menu, the Resources' links are the menu's, and each section is a view of its own.
* Every link to a Sponsor Dashboard card, in the emails, on the Administrator Dashboard, from the offers' review and after a press, goes to the view that holds the card. Older links to the page still open the Overview.

= 1.123.77 =

* A mentor application whose address is not confirmed has a new press, **Send the confirmation link again**, first among its decisions and in the notice that says nothing was sent because the address is not confirmed. It sends the acknowledgement once more, with the same link, counts against the day's limit on acknowledgements and writes a line in the application's history.

= 1.123.76 =

* An Administrator can set the tracks an institution offers: **Tracks offered**, on the institution's details card in its Institution Dashboard, one tick for each track the site runs. A school that offers two or more now asks its students "Which track would you like to join?" when they register, with the ticked tracks and "Not sure yet"; a school that offers fewer asks nothing, as before.
* The answer is written to a new Students column, **Requested track**, and shows with the registration on the Students screen. It is a request: an Administrator still assigns the track. A school's own accounts read the tracks and write to the program to change them. (#304)

= 1.123.75 =

* For translators: the answers a feedback form lists ("Very clear", "Yes, with my name", "No time" and the rest) can be translated. Until now a translated form would have asked its question in the reader's language and listed its answers in English. What is sent to the program's records is unchanged: the answer as the base spells it, whatever language it was read in.

= 1.123.74 =

* The Administrator guide gains the section 1.123.73 was written with and did not publish, "A student's or a mentor's own language". Nothing else changes.

= 1.123.73 =

* A student or a mentor can choose their own language. At the top right of the Student Report Card and the Mentor Report Card a small switcher shows the flag and the name of the language the page is in; it opens a short list of the languages the plugin has a translation for, each named in itself, and pressing one puts their pages in that language, and the emails the site sends them, which already followed the account. The choice is kept on their account and is theirs alone.
* While the plugin has no translation the switcher is not shown, so nothing changes yet. A sentence that is not translated stays in English, and a language whose translation is later taken out goes back to the site's language by itself.
* For translators: the sponsors' tools and the program's updates, which students and mentors read on their pages, join the strings they are given.

= 1.123.72 =

* For translators: the strings students and mentors read, and the emails the site sends them, are published as their own smaller translation template for translate.wordpress.org (about a sixth of the plugin's strings), and a release step brings the approved translations back into the plugin. Nothing on the site changes in this version.

= 1.123.71 =

* Administrator Dashboard: the Reference view is called **The program**, which says what it holds: the program's sponsors, programs and mentors, and the tools from our sponsors. Its address is the same, so a saved link still opens it.
* **Watch** is its own view, at `?wpcpm_view=watch`, with its own head; the Overview keeps the head, the figures and Waiting for you, at full width. The menu marks whichever you are on, and every link to a card to watch, the mails' and the decisions' way back included, opens that view. A link to a card on The program now opens that view too.
* **Program updates** in the menu, after The program, opens the newest of the program's updates. Each update an Administrator reads opens in the dashboard's frame, with the same menu and Program updates marked, its title and date in the serif head, and the other updates listed down the right of the page, newest first, the one being read marked. Needs the WPCredits theme 1.32.24; anybody else reads the post as before.
* The program view ends with Tools from our sponsors: its Resources column is gone, since its links are the menu's own and its updates are Program updates.

= 1.123.70 =

* Administrator Dashboard: the page names itself once, in its head. The menu no longer opens with "Dashboard, Administrator Dashboard", and the cohort timeline has no link back of its own: the menu is the way back. The timeline opens with the same head as the Reference view, its name in the serif.
* The Administrator guide opens in the Administrator Dashboard's frame, with the same menu and its counts, the guide marked as where you are. Its sections are listed down the right of the page: the section you are reading is marked and shows its parts, and the list stays in view as you scroll. On a narrow screen the list sits under the guide's title, folded behind **On this page**. Needs the WPCredits theme 1.32.23; under another theme the guide is drawn as before.
* The Administrator guide no longer shows a working Mentor Application form and Student Interest Form in its text: the guides name the two shortcodes, and the published page ran them. The guides now write a shortcode's bracket so it reads the same and runs nothing.

= 1.123.69 =

* Administrator Dashboard, a new look (the version 3 concepts): the page is drawn in a frame, a top bar with the site's name, the homepage and your photo with Log out behind it, a menu down the side, and a main area as wide as the window. The menu holds **Overview** with the number of decisions waiting, **Watch**, the **Cohort timeline** and a new **Reference** view, then the screens in wp-admin, then Help with the Ask box. It folds to its icons with **Collapse menu**, shows its icons alone on a tablet, opens from a **Menu** button on a phone, and sits on the right in a right-to-left language.
* The Overview opens with how many decisions wait and how long the oldest has waited, in the homepage's serif, with **Review the oldest**, and the program's figures with the homepage's definitions. Each queue with something in it is one row, its age a red status tag and **Review** opening it in place; the empty queues are named in one sentence, each a link to its screen in wp-admin. **Watch** stands beside the rows, each card one row. The sponsors, the programs running, mentor engagement, the Tools from our sponsors and the resources are on the Reference view.
* What waits is marked by the homepage's status tag in words, in the menu, on the rows and on the cohort timeline's tiles, flags and outlook, never by a colored edge. The cohort chart's flag over its tallest month is no longer cut off, and the page is set in Inter, its head and figures in EB Garamond. The full-width page needs theme 1.32.22; with an older theme the frame is drawn inside the theme's column.

= 1.123.68 =

* Cohort timeline: plan mentors ahead of an intake. A new card on the Administrator Dashboard, **Upcoming cohorts** (first in Watch), counts the students starting in the next six months and says the first month the program runs short of mentors, with four figures and a six-month chart. **Open the cohort timeline** opens the whole view on the same page: the next twelve months under the half-year bands, each month a column of the students already on the program, the confirmed students starting and the registrations in review, against one line for the mentor places (active mentors times students per mentor). Each month says Covered, Tight (over only with the registrations in review) or Short (over with the confirmed students alone), with how many start and finish; a table holds every number, and Intakes lists each month's starts by institution and track. Interested leads, past statuses and test institutions are left out. The chart is HTML and CSS only, readable by keyboard and screen reader, and the review layer is hatched so it is never told apart by color alone.
* Settings > Students and mentors > **Cohort planning**: **Students per mentor**, 1 to 20, 3 by default, which the cohort timeline's places are counted with.

= 1.123.67 =

* The mentor application form asks a teacher which institution they teach at: answer Yes to the teacher question and the form asks **Which institution do you teach at?**, picked from the Confirmed institutions by typing part of the name. It is required beside a Yes and dropped beside a No, and a teacher whose institution is not listed is told to answer No. The application's answers show the institution by name (WordPress/WPCredits#302). The list of institutions a form may offer is now one rule shared with the student registration form, so the two can never offer different schools.

= 1.123.66 =
* Student registration form: its questions are drawn in five groups, each in a box under its heading (About you, Your institution, Dates and hours, Languages and access, Before you send this), as the mentor, institution and sponsor applications and the student interest form draw theirs. The questions, their order and what is stored are unchanged.

= 1.123.65 =
* Student interest form: a page that only writes about the form's shortcode, as the Administrator guide does, is no longer taken for the form's page. In 1.123.64 the guide was, so the student registration form's line for a student whose institution is not listed led to the guide until the form's own page was published.

= 1.123.64 =
* Student interest form: a student whose institution is not in the program yet says so on the site, through the Student Interest Form block or the [wpcpm_student_interest] shortcode on a page of your choosing, and names a representative of the institution who agreed to be contacted. It takes the place of the form kept on Airtable, with the same questions, is guarded as the student registration form is, and writes nothing to Airtable. The student is sent an acknowledgement; the representative is never emailed by the site. The form may sit anywhere on a longer page: after it is sent, the thank-you or what to correct is shown at the form, not at the page's top.
* Students screen: a new Interests tab lists every interest, newest first and 50 to a page, in the views New, Held, Contacted, Closed and Spam, with Mark contacted, Close, Mark as spam, Put back to New and Delete. Administrators are emailed about each new one: Settings > Students and mentors > Interest from students holds the form's switch, on by default, and Who hears of a new interest. Spam is deleted after 30 days and a closed interest after 365, and the privacy tools export and erase an interest by the student's or the representative's address, the student's export with the consent the site keeps.
* Student registration form: the line for a student whose institution is not on the list leads to the student interest form while it is open and on a published page, and to the institution application otherwise, as before.
* Every form of the site (the mentor, institution and sponsor applications, the student registration and the student interest form) sets its short answers two to a row where the page is wide enough, in place of one answer stretched across it; a list to choose from, a long text, a file and a box to tick keep the whole row, and a narrow page or a phone has one answer to a row, as before. The student interest form's questions are drawn in five groups under their headings, in the old form's order.
* Every form of the site takes the Education Directory's 2px corner on its groups, notices, buttons, the level tag and the picker's list, as the homepage's cards have it. They were rounder, as the dashboards' cards are.

= 1.123.63 =
* Student registration form: the line for a student whose institution is not on the list leads to the institution application page on this site while it is published, and says to get in touch otherwise. It led to the Students Interest Form on Airtable; no public page of the site links to a form there now.
* Administrator guide: the sync's section says what the public list of active mentors holds (since 1.123.62), when a run replaces it, where a mentor's sponsors come from and what reads it.

= 1.123.62 =
* The site keeps the public list of active mentors. The mentors sync now also reads each mentor's country and languages and stores them with the name, the WordPress.org profile and whether the mentor is sponsored (option `wpcpm_mentors_directory`, written when a run has read the whole Mentors table). A plugin that draws a mentor directory asks for the list through the filter `wpcpm_public_mentors` and makes no Airtable request of its own. Each mentor comes with the names of the sponsors whose record on the site holds them (Approved sponsors only, never a test sponsor). The list holds no address.

= 1.123.61 =

New students: the first-week checklist, Start here and the Team Matcher page, switched off.

* A card on the Student Report Card, "Your first weeks", for new students: eight items, five ticked by the site when it sees them (a WordPress.org profile on record, a sign-in, the report form started, a first call booked, a contribution team chosen) and three the student ticks (the Making WordPress Slack, the #wpcredits channel, the Learn course). It folds to one line when all are done and gates nothing. A student is new when the account was made after the switch first went on, or the track started in the 28 days before it. One box, in Settings, Students and mentors, New students, ships Off.
* Two public pages, Start here at /start-here/ and the Team Matcher at /find-your-team/, made when the box is first turned on or by `wp wpcredits start_pages`. The Team Matcher page is made only while the Find Your Team plugin's quiz block is available. A page that exists is never rewritten; an Administrator edits it in the editor. They are linked from the Student Report Card's resources, the student welcome email (the optional start_here_link placeholder in Tools > Emails) and the registration form's confirmation. Both pages stay on the site when the plugin is deleted.
* Quiet students, fixed: switching the mode Off stops a run within one email; a "We've already talked" press during a run stays; a student is reminded again only after activity later than the reminder; the Student Report Card's note ends as soon as the student is active again or books a call, yet a student arriving from the reminder still finds the button; and the mentor email lists only the students actually mailed.
* Quiet students, on the screens: the note sits under the heading of the My mentor call block, and the Mentor Report Card's line at the top of the student's card; the card is one form, with a short line confirming a press; a row reads "Track started" or "Account made". A student who is their own mentor counts as having none, and a student with no mentor and no booking page for their country is pointed at the program's contact address instead of a booking link.
* Uninstall removes the checklist's start time and ticks and the two page IDs; the pages themselves stay, as every page the plugin makes does.

= 1.123.60 =

Quiet students: flags, reminders and we've already talked, switched off.

* A daily list of the students who have gone quiet: a student on a track with no sign-in, visit, call, report save, Airtable edit or "We've already talked" for 14 days (7 to 60 in Settings, Students and mentors, Quiet students) is listed once a day at 06:00 UTC. The switch ships Off; Preview shows the list to Administrators and mails nobody; On sends the reminders.
* The Administrator Dashboard gains the Students gone quiet card, grouped by the Administrator who is the contact for the student's country, with the days, what was last seen, the mentor and whether a reminder went or Would remind. A test institution's students are listed with the Test mark and not counted.
* While the switch is On, the Student Report Card says how long it has been, with a Book a call link, and the Mentor Report Card shows a line on the student's card. Both have the We've already talked button, which counts as activity and takes the student off the list at once.
* Three emails in Tools > Emails, area Quiet students: one friendly note to the student for each stretch of quiet, one email a day to the mentor listing the students just reminded, and one on Mondays to each Administrator who is a country contact. A stretch of quiet already past the set days when the switch moves to On, from Off or Preview, is never mailed, so neither the launch nor an On after Off sends a wave; a student who goes quiet after it is reminded on reaching the set days, and a test institution's student never is.
* A student with a call or group session booked ahead is not quiet, and the days count from the track's start date or the account's creation when that is later than the last activity, so nobody is listed before their track begins. Saving the switch Off clears the list, and the card says why a row is not mailed: a test institution, or quiet before the switch went On.
* The report form's save time and the Airtable column "Student report last edited" are recorded as activity. Uninstall removes the list, the time the switch last went On, the lock, the daily job and the new user meta.

= 1.123.59 =

Routing, web addresses and plain sentences.

* A student or an institution member who can write posts lands on their own page after signing in, the Student Report Card or the Institution Dashboard, as mentors and sponsors already did; only an editor or an administrator stays in wp-admin.
* A website that is not a web address is refused at its field with the typing kept, on the sponsor and institution application forms, the Sponsor Dashboard's profile, the Sponsors screen's Add and Edit forms and the Student Report Card: one with a space in it, or whose host has no dot, or with a user name before the host. The field says "Enter a web address such as example.com." Before, "not a site" was saved as https://not%20a%20site.
* No sentence of the plugin's own starts with "Please": the thank-you pages of the three application forms, the Institution Dashboard's details card, the mentor calls' refusals and the forms' one-line refusals say the same things in the plain voice. The emails edited in Tools > Emails are untouched.

= 1.123.58 =

Scan release 1.

* Nothing typed is lost to a refusal. Every form that is refused comes back with what was typed, opens with a summary of what needs a change, linked to each field, and marks each field with its reason: the public forms, the Student Report Card's report, hours and feedback forms, the Mentor Report Card's session planner and notes, the Institution Dashboard's enrollment, correction, Add account and Invite a colleague forms, the Sponsor Dashboard's profile, offers and event planner, the Institutions and Sponsors screens, the Track Builder and Settings. A chosen file is the one thing a form cannot keep, and the form says so.
* A public form refused for too many attempts from one connection keeps its answers and says when to try again; the privacy box is checked with every other answer; a second press of Send files one application, not a second one as spam; a page whose kept answers expired says so.
* No action runs twice: Select, Ask for more information and Decline check the application again as they send, the note form, the Track Builder's Publish, Check and Take off, the link form and the four enrollment forms can be pressed once, a second interest in the same mentor within 30 days is on record already, a sync runs once at a time, and the invitation queue is written under a lock.
* A page opened earlier never undoes a change made since. A Settings tab writes only what changed on it and names a setting changed elsewhere meanwhile; a value a setting cannot take is refused, not saved as blank; a Who is mailed list is never emptied by accident, and its new box, Mail every Administrator account instead of the people below, is the way to every Administrator account. The header notices save one audience at a time; a sponsor, a track and an email edited after the page was opened are refused with the typing kept. `wp wpcredits setting get` and `set` change a setting by the Save's own rules, `everyone` setting a Who is mailed list to every Administrator account.
* The mentors and students syncs count before they take anyone's role, and stop on a read of nothing or of under half the linked accounts, with Run anyway on the Sync tab and `--accept` on the command line; a stopped run is not running, so the Sync tab stops polling and says why. A mentor found by an account's login alone waits under Needs confirming. Every sync waits out a passing Airtable refusal; a create that fails partway keeps the ids it made.
* No page reloads under you: the invitations card counts in place, and a screen reader hears it at each quarter and at the end; the sync's steps, a stall and the finish are heard, and its counts are said on the Sync tab.
* Every outcome is printed where you are: inside the card a dashboard press came from, with its tone, read out and focused; queue outcomes name the applicant; the offer moves say what each did; a rejection says whether its acknowledgement went; a failed module or question move is put back.
* A busy invitation queue is said, never hidden: a Stop that cannot take the queue's lock leaves the run as it was and asks to be pressed again, and a press that queued nothing because the queue was busy says so rather than that the invitations are queued.

= 1.123.57 =

* A record's own text can no longer speak in the program's voice on Slack. An institution's name, its city, its country and the Administrator's name are escaped before they go into the message, so a name holding `<!channel>` or a link reads as those characters rather than notifying the channel or becoming a link. The name is typed into a public application form, and both announcers now ask the one rule for it (WordPress/WPCredits#282).
* Two syncs finishing close together can no longer announce the same institution twice or forget one. The sync lets its own lock go before the announcement, so the announcement takes one of its own and holds it while it reads what has been announced, sends and writes it back; a run that cannot take it says nothing and leaves the institutions to the next run, as a refused message already did. Before this, an Administrator pressing **Sync institutions now** while an automatic run waited on Slack could produce overlapping messages and lose a record, which announced that institution again later.
* An institution with no name in a message about several arrivals is named "An institution", as it already was in a message about one. It was left out of the list while still being recorded as announced, so its arrival was never announced, and the message counted one fewer than it recorded.

= 1.123.56 =

* The Institutions screen marks every institution that has students on the program now, with how many, and each stage's heading says how many of its institutions have them. The site works this out for itself from the stage and the roster it already holds, so there is no status for anyone to keep up by hand. Both figures on a stage's heading are over its real institutions, a test institution left out of them as it is everywhere else, while every institution at the stage is still listed below it (WordPress/WPCredits#259).
* A message goes to Slack when an institution reaches Confirmed: its name, where it is, the Administrator for its country, and how many confirmed institutions that makes. The Administrator is named from the country's contact and the account that address belongs to, so the message never prints an address or a record ID where a person belongs; an institution in a country with no contact is announced without that line. The institutions already confirmed when this is installed are recorded silently and never announced, and several arriving at once become one message rather than one each. A confirmation dated more than thirty days ago is treated the same way as those: recorded without a word, so a batch of old partnerships loaded into Airtable in one go is not read as new ones. A confirmation with no date on it, or a date nothing can read, is still announced. A test institution is announced nowhere and left out of the count the message prints, as it is left out of every other number on the site (WordPress/WPCredits#282).
* The Engagement tab, the Administrator Dashboard's engagement card and the Abilities answers no longer say that a mentor "never signed in". The site has only kept a sign-in record since 15 October 2026, so they read "No sign-in on record", and the card's line names the day the record began.

= 1.123.55 =

* An institution whose name starts with the word TEST, in capitals, is a test institution. It, and its application, agreement, requests, semester reports, representatives and students, are listed wherever a real institution's are, with a Test mark beside the name, and left out of every count: the Administrator Dashboard and the menu bubble, the Institutions and Students screens (the Registrations tab's counts too), the sponsor report's numbers, the agreement reminder's counts and the answers Claude access gives, where the institution summary says which institution is a test.
* Accepting a test institution's Collaboration Agreement leaves its Airtable stage as it was, so it never reaches Confirmed and the public pages that list Confirmed institutions never show it. Everything else works as for any institution.
* The site remembers a test institution after its row is removed from Airtable, so what it leaves on the site stays uncounted.
* On the student registration form, an Administrator who is signed in also finds every test institution in the list of institutions, named with "(Test)", whatever its stage, so a test student can be registered for it. Everyone else sees the institutions offered as before, and the form opens or stays closed on those alone.

= 1.123.54 =

* Students can register for the WordPress Credits Program on this site, at /student-registration/, with the same questions as the Airtable Student Registration Form, in its words and its order. The form is off until it is switched on, under Student registrations on the Students and mentors tab of Settings, and lists the institutions at the stages ticked under Institutions offered, Confirmed alone by default.
* A registration is written to the Airtable Students table with an empty Status, as the Airtable form writes it, so a program manager assigns the mentor and the track as before and the site makes no account and sends no invitation by itself. An address that belongs to an account on this site, or that the site or the Students table holds already, writes nothing: the student is sent an email that says so instead. Every student sees the same thank-you, whatever happened.
* When Airtable cannot be reached, the registration waits on the site and is tried again every hour; after 72 hours it shows as Could not be written, with Write it now.
* Past 200 registrations in a day, a registration is still taken but waits for an Administrator, who writes it with Write it now on the Registrations tab.
* A Registrations tab on the Students screen lists every registration, newest first, with what happened to it and a link to the Airtable row or the account; a registration filed as spam can be put back or deleted for good.
* Three new emails, in a Student registrations area of Tools > Emails: registration received, already has an account, already registered.

= 1.123.53 =

* The Mentor guide marks where the Student guide begins: a section of its own, "What your students read", says that what follows is the Student guide as students read it, kept whole because a mentor cannot open the Student guide page, and the student sections sit under it in the page's contents list. Links into those sections still land where they did. The Student and Administrator guides are unchanged.
* The Student and Mentor guides name the tracks by kind, not by hours: "the WordPress Credits Course full tracks" and "the Intro tracks" in place of the 150-hour and the 50-hour course.

= 1.123.52 =

* The mentor application form asks three questions the Airtable form never did, after the hours: whether the applicant is sponsored to contribute to WordPress, which company sponsors them, and whether they would like to be on the list of mentors looking for a sponsor, with a line under it saying what sponsors see of that list on their Sponsor Dashboard and when. The company is asked of a sponsored applicant only: a Yes with no company is sent back with "Please name the company that sponsors you.", and a company typed beside a No is not kept. The answers show with the others in Waiting for review.
* When an applicant becomes a mentor, their new row in Airtable's Mentors table carries the three answers in Sponsored, Sponsor company and Wants to be in the looking for sponsors list, so a mentor who said Yes to the list shows on the Sponsor Dashboard's "Mentors looking for a sponsor" once active. The linked Sponsor Company Name column is left empty, since the sponsors live on this site. The check row an Administrator writes before the launch fills all three.

= 1.123.51 =

* The Student guide now says that what a student hands in depends on their track, in place of the 150-hour course's list, and that a mentor's support is the calls they book and help on Slack, with no weekly meeting promised.
* The Mentor guide's check-in templates and checklist now say they follow the 150-hour course and send a mentor to the student's report form for what their track asks: the personal website and the wrap-up follow the track.

= 1.123.50 =

* The Student guide button on the Student Report Card opens the Student guide on this site while its page is published, and the handbook's page until then, as the Mentor, Institution and Sponsor guide buttons do.
* The Student guide now holds what the handbook's introduction told students on the program: what to expect, what contributing means, where to start, their responsibilities and what they will gain.

= 1.123.49 =

* The Mentor guide button on the Mentor Report Card opens the Mentor guide on this site while its page is published, and the handbook's page until then, as the Institution and Sponsor guide buttons do.
* The Mentor guide now holds the mentoring tips, the check-in templates and the mentor checklist that were on the handbook, updated to how the program runs on this site: a mentor reads a student's report on the Mentor Report Card, and the student fills it in on their Student Report Card.

= 1.123.48 =

* Claude access, its second part: an Administrator on the allowed list can now ask Claude about a student's tracks, a mentor's students and the mentor applications waiting. People come back by record ID and applicants by reference, never by name, address or username, and an Administrator puts the name to one on the site.
* The Student accounts list's search also takes a student's Students record ID, the Mentor accounts list and the Engagement tab take a mentor's Mentors record ID, and Waiting for review has Find by reference, which opens any application the tab lists, except one filed as spam, whatever its age. On the Institution Dashboard an Administrator's search of the roster takes a Students record ID too, exactly as written, so a student with no account on the site can be found by it.
* Settings, Security: "Lookups of people an hour, per person" (40 by default) limits these three questions on their own, beside the hour's and the day's limits.
* For developers: the abilities `wpcpm/find-student`, `wpcpm/mentor-students` and `wpcpm/mentor-applications` (`WPCPM_Ability_Answers::students()`, `mentor()`, `applications()`; `WPCPM_Abilities::PEOPLE`, `PEOPLE_MAX`; the setting `mcp_people_per_hour`); `WPCPM_Mentors_Dashboard::find_mentor()` (the `wp wpcredits mentor` lookup, which no longer tries a name with a letter a username cannot hold as the username without it: `WPCPM_Mentors_Sync::typed_username()`) and `logged_count()`; `WPCPM_Mentor_Engagement::holder_of()`; `WPCPM_Mentor_Application_Feed::today()`.

= 1.123.47 =

* An Administrator reading an institution's semester report through the Institution Dashboard's "Viewing as institution" switcher stays on that institution: Open on the semester list and Back to the other semesters keep it, where they opened the first institution with an account on the site. An institution's own links and the emails are as they were.
* For developers: `WPCPM_Semester_Report_Screen::keep_view()` adds `wpcpm_institution_view` to the screen's Open and Back links for a viewer who holds `CAP_MANAGE`, the rule `post_url()` writes for its forms; `report_url()` stays the bare address, which the emails are built from.

= 1.123.46 =

* Track Builder: a question can be marked "Filled in by the program: students see it but cannot change it". The Student Report Card shows its value as text the student can copy, and no save, a student's or an Administrator's, writes it, so a certificate code the program writes can no longer be typed over, cleared, or wiped by a save from a page opened before the code arrived. A wrong code is corrected in the program's records.
* On the Mentors, Institutions and Sponsors screens, the Invitations card says when nobody holds the role yet, where it said that every one of them had been invited.
* The Institution Dashboard opens the folded part a link lands on, as the Sponsor and Administrator Dashboards do, so its address followed by `#wpcpm-import` opens Enroll students and its "Download a sample list".
* For developers: the question property `read_only` (refused on a screenshot, the contribution team and the Hours question; skipped first in `WPCPM_Student_Report_Form::handle_save()`; on the Track Builder's decision 29 list); `everyone()` moved into the accounts screens' trait; the Institution Dashboard enqueues `WPCPM_Dashboard_Card::OPENER`; `bin/js/dashboard-open.js` runs the opener under node from `bin/test-dashboard-card.php`.

= 1.123.45 =

* The Sponsor guide is rewritten in the Institution guide's shape: short parts in the order the Sponsor Dashboard shows them, lists for its states, its steps and what each tier includes, and seven screenshots of the dashboard taken with an invented sponsor. What it said is kept, and the details it had wrong now follow the plugin, among them that the Collaboration Agreement has no text to download and why an offer the program returned reads "Not switched on yet".
* For developers: the Sponsor guide is built from `docs/sections/40-sponsor-dashboard.md` to `46-sponsor-visibility.md` (`41-sponsor-sponsorship.md`, `44-sponsor-mentors.md` and `45-sponsor-company.md` are new, the offers part is now 42 and the visibility part 46), its screenshots are `docs/images/sponsor-*.png`, and `bin/test-handbook.php` checks that every part it lists exists, that the built guide is what a fresh build makes, and that it holds no email address.

= 1.123.44 =

* The Sponsor Dashboard's guide button opens this site's own Sponsor guide, a page at /sponsor-guide/ that sponsors and Administrators read and that each release republishes from the plugin's built guide, as the Institution guide is; until that page is published it keeps the handbook's sponsor guide.
* On the Students screen, the Invitations card says when no student holds the status or belongs to the institution chosen, where it said that every one of them had been invited.

= 1.123.43 =

* The Email Log links a recipient's name to their row on the Accounts tab of the screen for the role their account holds now (Students, Mentors, Institutions, Sponsors or Administrators), found by the account's email address, where Send invite and Resend invite are; an account with no program role links to its user editor, and a row with no account stays plain text. Contributed on the public repository.
* The Students screen's Accounts tab filters by status, beside the institution picker, and shows above the list how many students hold each status, each count a link to the list narrowed to it. Contributed on the public repository.
* The column that shows a student's status is called Status, and the column, the status picker and the summary show the same words for it, in the program's order of statuses (Currently mentoring, then Past students); each picker and the summary count within the other filter chosen.
* The Invitations card on the Students screen counts and invites within the status chosen as well as the institution, so a narrowed list never offers to invite more students than it shows.

= 1.123.42 =

* A mentor whose account already existed on the site, a returning mentor or someone who was a student or an institution member here, is sent the mentor invitation, which carries the mentor welcome, when the mentors sync makes their account an active mentor, as a mentor whose account the sync creates already is (the site's owner, 27 October 2026). Once each time they become active: a mentor who stays active is never sent it again by a later run, and the activation of a mentor application, which sends its own, is unchanged. It follows the "Invitation emails" setting and is never sent to an Administrator; an account matched by its username alone waits until it is sent from its row in the Mentors screen's Accounts tab.
* A brake: when more than 5 mentors whose accounts already existed become active in one run, none is sent the welcome, each is held where the Mentors screen's Accounts tab lists it, and the run's report names them, so Send invite or Resend invite on each row sends it.
* The Last sync report counts "Invitations sent to existing accounts".
* The Partner level's lines, on a sponsor's level card and in the Champion level's upsell line, follow an edit of the Partners page (27 October 2026); the Administrator guide says the same.

= 1.123.41 =

* The student import refuses a row whose address is at example.test, the domain of the sample list's example student, and tells the school it is the sample row to replace or delete; the file's other rows import as usual. An unchanged sample can no longer create a student (the site's owner, 25 October 2026).
* The Administrator guide moves from /program-manager-guide/ to /administrator-guide/, its title's own words (the site's owner, 25 October 2026). The page keeps its ID, title, content, access level and modified date: once, on the first request after the update, only its address changes, written straight to the page so no save runs. The old address answers with a permanent redirect, its query kept, so every link already sent still lands on the guide. The settings screen's section intros link the new address.
* The institution form's old address, /apply/, keeps a query of "0" on its redirect, as the guide's does.
* For developers: `WPCPM_Settings_Screen::GUIDE_PAGE_PATH` is `administrator-guide`, `GUIDE_OLD_PATH` the old one, and the option `wpcpm_guide_page_moved` records the move (deleted on uninstall); the import's problem code `email_sample`; `bin/test-guide-address.php`.

= 1.123.40 =

* The Move up and Move down arrows on the Student Report Card, the Institution Dashboard and the Sponsor Dashboard move a section past the one you see. A page leaves out a section with nothing to show, and with JavaScript off a move could trade places with that hidden section, so nothing on the page changed. Each arrow now sends the sections the page drew, and the hidden ones keep their places in the saved order. A page opened before the update still moves as it did. With JavaScript on, a move the site keeps no longer redraws every section.
* On the Sponsor Dashboard, the note a plan was returned with, above the event planner, and the Event returned tile in At a glance belong to the running term: once a sponsor's term is renewed, a plan dated in the term before is not shown there again. The mail that carried the note is unchanged. The Sponsor guide and the Administrator guide say so.
* At a glance: the tier tile's name carries the class `wpcpm-attention__n--word`, so the theme can size a word to its tile (theme 1.32.8).
* For developers: `WPCPM_Module_Order::moved_among()`, `WPCPM_Module_Order::posted_drawn()` and the field `wpcpm_drawn`; `WPCPM_Sponsor_Event::starts_before()`, the one comparison the event allowance and the returned note share; `bin/js/modules-arrange.js` runs `assets/js/modules.js` under node from `bin/test-student-modules.php`.

= 1.123.39 =

* For developers: the test suites, their fixtures and the design notes name roles, not people. The fixtures' maintainer is "Program Administrator" at administrator@example.test, the fixtures walk no longer keeps a work domain's addresses as they are, and the plans and specs say "the designer", "an Administrator" and the new-institution automation (by its ID) where they named people, with home paths written from `~/`. Nothing the site does changes.

= 1.123.38 =

* The Sponsor Dashboard takes the Institution Dashboard's shape. Under the company's name, At a glance shows the tier and the days left in its term first, then a tile for each thing waiting on the company's people: an offer returned with a note, an offer running low on codes, an offer not switched on yet, a post returned with a note, an event returned, the Collaboration Agreement returned or revoked, and company profile details missing. The tier tile is marked in the term's last 30 days and once it has ended, and "Nothing waits for you" shows when nothing does. The figures the strip used to show (the offers live, the mentors sponsored, the next event, the reports) stay beside their cards' titles.
* The program's updates, Slack, the Sponsor guide, Need help? and the company's contact at the program now come right under At a glance, as on the Institution Dashboard, with the contact under the buttons. The header names the contact without the address.
* The four sections (Your sponsorship, What you offer, Mentors, Your company) have Move up and Move down arrows; the order is the company's, kept for everyone who signs in for it, and an Administrator can arrange it for them. The Institution Dashboard's modules and the Sponsor Dashboard's are drawn by the same code.
* An offer's "Running low" line no longer shows beside an offer whose last day has passed.

= 1.123.37 =

* Claude access: outside the plugin's own address, a password named for this access now authenticates nobody rather than being turned away mid sign-in. On one host the turning-away could make a background request fail heavily; letting the sign-in stand and then treating the request as signed out refuses it cleanly, with no change to what the password can reach.

= 1.123.36 =

* An institution corrects its own details on its Institution Dashboard. The card "Your institution's details", in Representatives and agreement, reads as a list first. The contact person, their role, who signs the agreement and their title, the languages the students study in and the institution's page about WordPress Credits are saved at once, the contact person in Airtable as well; the name, website, city, country and contact's email are asked for, and wait for an Administrator. A refused save keeps what was typed and names what was refused, and two tabs pressing the same save write it once.
* A request to correct an institution's details waits in "Requests from institutions" on the Administrator Dashboard, with what is on record now beside what was asked for, and is approved or declined as a whole. Approve writes the change to Airtable and to the site, Decline needs a note the school reads, and the person who asked is told either way by email. One request waits per school at a time; the school may withdraw it, and a second decision or withdrawal from another tab is refused without a second email. The emails are in Tools > Emails.
* A student's card on the Institution Dashboard holds "Correct this student's details", folded, for an account allowed to correct students, in plain words and keeping what was typed when a save is refused. Its Mentor row reads "No mentor yet" when the student has none.
* Enroll students has "Download a sample list", a CSV the site makes when it is pressed, with the four headings the import reads and one example student.
* Removed from the Institution Dashboard: the institution's notes card (no institution held a note) and the school's "Ask for a mentor". A mentor request already on record is still decided on the Administrator Dashboard.
* A new Institution guide, built with the other four, describes the Institution Dashboard; the dashboard's Institution guide button opens the site's page at /institution-guide/ once it is published, and the handbook until then.
* An institution's history reads in today's words, whatever the date of the entry: members joining and leaving as the People card says it, "Administrator" for every old "program manager", every request's outcome and who withdrew it, and the new details entries.
* The Pipeline's "Find an institution" orders names as the other long lists do. A correction written to the site's copy of the institutions list no longer loses a correction saved at the same moment, and one saved while a sync is reading Airtable is read again within minutes.
* The code's comments are in US English.

= 1.123.35 =

* Claude access: the password fence now goes on as the plugin loads, not a step later. On some hosts (this program's own included) a background request can sign in with an application password before that later step runs, which left the fence briefly absent and let a password named for this access through on such a request; it no longer can.

= 1.123.33 =

* Claude access: a password named for this access is held to the MCP address by the request's web address, not by a platform flag. On some hosts (this program's included) that flag is set on requests the host does not actually serve as a REST request, which let such a password sign in at an admin-ajax door another plugin had opened to application passwords; it no longer can. A Claude client reaches the server at its /wp-json/ address.

= 1.123.32 =

* Claude access: a password whose name begins with Claude now signs in to nothing but a REST request, where it opens only the MCP address. XML-RPC was refused already; so now is any request a plugin opens to application passwords, such as the VideoPress requests Jetpack opens in wp-admin.
* An answer is checked against its schema before it is logged as answered, and one that does not fit is logged as failed. A failed answer, or a server the MCP Adapter could not create, leaves at most one line an hour in PHP's error log and nothing else: for an answer, the question's name and the exception's class, not_an_answer or invalid_output; for the server, the error's code or the exception's class.
* Names in answers keep one space where an invisible character was taken out and never end on a space, and a PHP without mbstring no longer stops an answer. "No stage" reads the same in every language, and One institution lists its matches in the dashboards' order, so an accented name sorts among its letters.
* Settings > Security: Who may connect shows an account whose display name is its login, or empty, by its login once.

= 1.123.30 =

* Claude access (MCP), off until an Administrator turns it on: the Administrators ticked on Settings > Security can ask Claude for the program's figures, and the site answers from its own records, read-only, through four abilities: Program counts, What waits for an Administrator, Mentor engagement and One institution. No answer names a person. The abilities are offered only through the plugin's own MCP server at /wp-json/mcp/wpcredits, on the MCP Adapter plugin 0.7.1 or later, whose default server is turned off; none of them is public.
* Who may connect: an Administrator on the list, signed in with an application password whose name begins with Claude. Such a password opens that address and nothing else, over the REST API and XML-RPC alike, whether the switch is on or off; the address refuses every other way of signing in.
* Each person may ask 120 answers an hour and 600 a day by default. Every answer, and every refusal of a signed-in account (at most 60 an hour), is logged without its content or an IP address; Settings > Security lists the latest 100, `wp wpcredits mcp_log` lists more, and a daily job deletes them after the number of days the tab sets (90 by default, never fewer than 7).
* Before deactivating the plugin or installing an older version, revoke every application password whose name begins with Claude: without the plugin, such a password opens every address its account can use.

= 1.123.29 =

* The institution application asks five more questions: the contact's role at the institution, the languages the students study in (the mentor form's list), and, in a new group named The agreement, who will sign the agreement, their title and the institution's page about WordPress Credits. Every question asked before stays, worded as before. The new answers stay on the site and are never sent to Airtable; the queue and the Administrator Dashboard show them with the application, and an approved institution keeps them in a record of its own that outlives the application's clean-up, and an approval whose answers could not be kept stops and can simply be pressed again. An address that names any scheme but http or https is refused, for the website and the page alike.
* On the Institutions screen, the Pipeline tab links each institution's name to its page, and one "Find an institution" field, which opens on "Choose an institution", finds any record by typing and opens its page. Its counts leave out SPAM, Not Moving Forward, Revisit Later and No stage, which are listed below the others, folded, under "Not counted above". The semester report's institution picker and the Reconciliation picker are the same kind of field.
* The Agreements tab lists the agreements in force, each with a folded "Revoke this agreement" and a required note that every member of the institution receives by email. A refused note comes back in its box, and a second press from another tab is refused without a second email. The accept dialog now says where an agreement is revoked.
* An institution's page shows Administrators, and only Administrators, a For Administrators section at its foot: what was kept from the application, and the institution's history in plain sentences, the latest 100 entries, a revoke's note included.

= 1.123.28 =

* The message a school sees when marking a student as graduated is switched off says Administrators record graduations in the program records, without naming Airtable.
* The Administrator Dashboard's email health line reads "Last email: ..., sent to ... on ...", so an email's name ending in "to Administrators" no longer runs into the address.
* After a refused application, the country field on the institution and mentor forms is marked as the one to correct for screen readers, as the other fields are.
* The Administrators' review of an uploaded agreement prints the upload date in the site's date format.
* The institution application page is created with its title and content kept exactly, a translation holding a backslash included.

= 1.123.27 =

* The institution application form is at /institution-application/, titled "Bring WordPress Credits to your institution", with one line under the title saying who it is for and that an Administrator writes back. Its old address, /apply/, takes a visitor there. The page is moved once, on the first request after the update, and only what is still the plugin's own text moves: a title or content an Administrator edited stays.
* The Institution Dashboard speaks plainly to a school: no Airtable table names, view IDs or stored statuses. A student's status reads as a word ("Getting started", "Not continuing", "Did not complete", "Graduated") in the roster, on the student card and on the placement card, the roster's last group is headed "Not on the program now", the semester report counts "Not continuing" where it counted "Did not start", and the Stage line shows only to an Administrator. What is filed, counted, searched and exported still reads the program records' own words; the export's Group column follows the roster's headings.
* Every date on the Institution Dashboard and in an institution's invitation is in the site's date format, the "read from the program records" line shows once, at the foot of the page, and the student guide names the WordPress Credits Slack channel.
* The Administrator Dashboard and the Institutions screen print labels, not stored states: an agreement's and a semester report's state, an application's state and why it is held. The requests card is "Requests from institutions", and the Institutions screen's description, sync card and agreement fingerprint say what they mean without technical terms.
* Institution and semester report emails say what the site does: an institution generates or uploads its Collaboration Agreement, the Collaboration Agreement card replaces the "agreement panel", no Airtable record ID is shown, the site is named with its "the", and every report email's subject starts with the site's name. Tools > Emails names each institution email for what it is. No placeholder is removed, so an edit an Administrator saved keeps working.
* The application forms: the internship question says practicums and is marked required, the country is one field to type into, and the sponsor form asks for the company's and the contact's names and address in plain words. What each answer is saved under is unchanged.
* Removed: the "Check against the Doc" promise on Settings > Institutions, which no screen ever drew, and the code behind it; other code nothing called. Deactivating the plugin takes the Institutions module's six daily jobs off the clock, and uninstalling it also clears the semester report and import queues.
* For developers: `WPCPM_Dates::day()` and `moment()`, `WPCPM_Program::status_words()`, `WPCPM_Institution_Agreement::summary_label()`, `WPCPM_Semester_Report::state_label()`; `WPCPM_Institutions::application_state_label()` is public; `WPCPM_Institution_Application::SLUG` is `institution-application`, with `redirect_old_address()` and the option `wpcpm_application_page_moved`; `WPCPM_Agreement_Template::drift()` and its helpers, `WPCPM_Semester_Report::maybe_upgrade()` and the other removed names are gone.

= 1.123.26 =

* An institution's invitations end with the person who sent them: removing a member, or the last member leaving, cancels the invitations they sent for that institution, and an invitation from someone who is no longer a member or an Administrator cannot be accepted or sent again.
* The Agreements tab's one-press "Record all as signed" is gone. Each Confirmed institution with no agreement on the site is listed with a link to its own page, where an Administrator records the agreement the program holds, one at a time.
* An institution application waiting on its confirmation link can be moved on: "Send the confirmation link again" emails the applicant the acknowledgement with the same link, and putting back a spam-filed application that was never acknowledged sends it. The acknowledgement, for institutions and mentors, now says the application cannot go further until the link is followed.
* An approval that stopped partway is marked on the application in wp-admin and on the Administrator Dashboard, and Reject, Reject as spam and Put back in the queue are refused until Approve is pressed again to finish.
* A switched-off application form, for institutions, sponsors or mentors, shows visitors one sentence saying applications are closed, where it showed a blank page.
* The Institution Dashboard's student search says what it searches: name, WordPress.org username, tutor and field of study (an Administrator also searches email addresses).
* Settings > Institutions: "Who reviews agreements" is now "Who is emailed about institutions", and says what it covers: new applications, agreements to review, reminders, template problems and an institution's last member leaving. With nobody named, a notice says every Administrator account gets these emails.
* For developers: `WPCPM_Institution_Application::acknowledge_again()`, the action `wpcpm_app_resend_link` (`WPCPM_Institutions::ACTION_RESEND_LINK`); invitations check their sender when used; the on-file-all form, its handler, `ACTION_ON_FILE_ALL` and `OPT_ON_FILE_ALL` are removed.

= 1.123.25 =

* The sponsor application's logo field and the Sponsor Dashboard's logo card ask for a horizontal logo about twice as wide as it is tall, at least 300 pixels wide, 600 or more looking sharper, so the partners' logos look alike side by side (a program Administrator's ask). The upload still refuses only a logo under 300 pixels wide; the shape is advice. The Sponsor guide says the same.

= 1.123.24 =

* The institution, mentor and sponsor applications link their consent to the WordPress.org privacy policy, https://wordpress.org/about/privacy/, while legal reviews the site's own privacy notice, which does not cover sponsors yet (the site's owner, 22 October 2026). Each box now says "I confirm I have read the WordPress.org privacy policy and ...", and the line under it "You can read the WordPress.org privacy policy here." The forms no longer depend on the site having a privacy policy page, so the Settings warnings about one are gone. An application records the address it agreed to; one filed before 1.123.24 still shows the site's notice and the date of the version it read.
* The email to a company whose sponsor application is not accepted says "You are welcome to apply again later.", without guessing a reason.
* Every email's signature gains the site's address on its second line, under "WordPress Credits, WordPress Education". An email whose text already names the home page, or whose dashboard is the home page, prints it once.
* The sponsor application asks "Which level are you considering?", in the Partners page's word, and under the choices a closed *What each level includes* section lists each level with its amount and what it includes, as the Partners page words them, and links to the Partners page's levels in a new tab. The levels come from the theme (1.31.11 and later); with an older theme the hint links to the Partners page instead.
* For developers: `WPCPM_Form_Guard::POLICY_URL`; the filter `wpcpm_partner_levels` (a list of levels, lowest first, each `name`, `amount`, `lead`, `items` and an optional `tag`; malformed entries skipped, everything escaped); the shipped signature and footer uses `{site_link}`. The three application blocks' editor scripts are stamped 1.123.24.

= 1.123.23 =

* An offer's review decides what the Administrator saw. *Approve* and *Return it with this note* carry a fingerprint of everything the review item showed: the offer's words and code, a change waiting for review, the codes waiting, and for a new offer its codes and audience. When any of it changed after the page was drawn, a code added, the words changed, the offer paused or resumed, nothing is decided and the item says "This offer changed after you opened it, so nothing was decided. Read it again, then decide.", showing what waits now and keeping a typed note. The codes are checked again at the moment they move. A page drawn before 1.123.23 is refused the same way once. What a student claims meanwhile changes nothing.
* A test sponsor is a company named "TEST" alone, or "TEST" followed by a space, a hyphen, a colon, a bracket or another character that is neither a letter nor a digit: "TEST - Acme" is a test name, "TESTAMENT Publishing" is not. Flags already set or cleared stay as they are.
* The sponsors feed the Credits Monthly Report reads leaves out every application from a company with a test name, open, rejected or approved, and every sponsor with one, where it left out only an application approved into a test sponsor.
* Ending an offer with codes waiting records on its trail how many waiting codes the End took out, as a discard and a return do.
* One code, one student. Two students pressing *Get my code* on the same offer at the same moment could be handed the same code, and an approval, a return or a code added just as a student claimed could undo the claim: every change to an offer's codes now reads them afresh once it holds the offer's lock. One student pressing *Get my code* twice at once, in two tabs, gets one code, where they could get two and lose the first.
* For developers: `WPCPM_Sponsor_Offer_Review::fingerprint()` and the hidden `wpcpm_seen` field, the status `offer-changed` and the codes error `wpcpm_codes_changed`; `release_held()` and `drop_held()` take the prints they expect. `WPCPM_Sponsors_Index::is_test_name()` reads `/^TEST(?![\p{L}\p{N}])/u`. `WPCPM_Sponsor_Application::name_of_post()`. `WPCPM_Sponsor_Offers::set_state()` passes back the codes an End dropped by reference. `WPCPM_Sponsor_Codes::lock()` drops the request's cached copy of the pool and of its own row, and `WPCPM_Sponsor_Claims::claim()` the person's cached user meta, before reading them under the lock. What was left of the offer cap of the pilot's first design goes: `set_dormant()`, which nothing called since 1.123.18, and `live_count()`'s second and third arguments; a dormant offer from before 1.123.18 still wakes on the daily run.

= 1.123.22 =

* The Sponsor Dashboard after the levels. What came from before the levels leaves it, and what a level does not include is not offered to it.
* The *Offer more* card is gone. Its six choices were the sponsor application's support question from before the levels, which the form dropped in 1.123.12, and the partner page names none of them; *Talk to your program contact* on the *Sponsorship* card is how a sponsor asks for more, and the Mentors card's *I would like to sponsor this mentor* and the event planner mail the program contact as before. What sponsors told the program before stays where Administrators read it: the whole history, newest first and read only, on each sponsor's Edit form on the Sponsors screen, under *Interests*, right after *Would like to support*; the Sponsors screen's *Interests* tab; and the Administrator Dashboard's *New interests*, which now opens the sponsor's *Sponsorship* card. The sponsor's invitation no longer asks the company to tell the program how it would like to support it: "Set your password using the link below, then check your company profile." In Tools > Emails, the interest email's description and its example line name *Talk to your program contact*, which sends it.
* *Type of product* is no longer printed under the company's name or asked on the *Company profile and logo* card: the application form no longer asks it and nothing public shows it. A member's save leaves the stored value alone, and Administrators keep it on the Sponsors screen. The profile is complete with the website, the contact person and the contact email. "Your offer's text, instructions and link are edited on the Offers card." is now part of the card's first note, where it stood between *Contact email* and *Anything else* and read as the latter's.
* *See the program's partners.* is on the *Sponsorship* card at every level, after the level's name or after the last day of a running term, since every partner is in the Partners page's one alphabetical list; a term that has ended keeps its renewal sentence without it.
* The *Your sponsorship* line names only the cards the group shows for that sponsor: a Friend reads "Your tier and what it includes.", a Supporter or a Backer "Your tier, your reports and your badge." once it has a report, and a Champion or a Partner the four once it has a report ("Your tier, your events and your badge." before).
* At Friend and Supporter, whose level includes no posts, the *Posts* card is shown only while the company has a post of its own (a draft, one in review or one published), and says that the level includes no posts, with the link to its posts in wp-admin. The *What you offer* line ends "and what it wrote for them." only while the *Posts* card is shown, and otherwise reads "What your company gives the program's students and mentors."
* On a phone the *At a glance* strip, on the Sponsor Dashboard and the Administrator Dashboard alike, has one tile a row with the number beside its words, so the strip is about a quarter shorter; on a narrow phone the words drop under a long level's name, "Supporter" or "Champion", rather than squeeze beside it. Wider screens are unchanged.
* The sponsor badge shows a change of level at once on the Sponsor Dashboard, in its header and on the *Badge* card, and within an hour on the company's own site, where it took up to a day: the badge is cached an hour, under an ETag, and the dashboard draws it at an address that names the tier and the year. The embed code a sponsor copies is unchanged, so badges already pasted keep working.
* The Student guide and the Sponsor guide name the site the Education Directory.
* For developers: `WPCPM_Sponsor_Interests` keeps `file()`, `mail_manager()`, `line()`, `CHOICES` and its ceiling and log constants, and loses its card (`render()`, `messages()`, `labels()`, `CARD`), its form handler (`ACTION_SAVE`, `handle_save()`, `init()`) and the `MAX_*` limits; it is no longer in the module boot loop. `WPCPM_Sponsor_Profile::FORM` lists the fields a member's save reads (website, contact person, contact email, anything else), and `FIELDS`, `CHOICES` and `clean()` still serve the Sponsors screen's Edit form. `WPCPM_Sponsors_Dashboard::sponsorship_lead()` returns one of eight whole strings from `WPCPM_Sponsor_Tier_Card::draws_events()`, `WPCPM_Sponsor_Report_Card::finals()` and `WPCPM_Sponsor_Badge::eligible()`. `WPCPM_Sponsor_Posts::drawn()` decides the Posts card, and the public `draws()` asks it for the dashboard's *What you offer* line. `WPCPM_Sponsors::render_interests_row()` draws the Edit form's read-only history. `WPCPM_Sponsor_Badge::serve()` takes a third parameter, the request's If-None-Match, which `handle()` reads from `$_SERVER`; a 200 carries `Cache-Control: public, max-age=3600` and an `ETag` (a quoted md5 of the SVG), a matching tag, plain, weak or in a list, gets a 304 with no body after the ceiling and the eligibility checks, and refusals keep `no-cache`. `WPCPM_Sponsor_Badge::versioned_url( $row, $dark, $today )` is `url()` with `?v=<recorded tier>-<year>`, used by the dashboard's header and the Badge card's previews, not by the embed code. In `administrator.css`, under 480px `.wpcpm-attention__tiles` is one column 8px apart and `.wpcpm-attention__link` a wrapping flex row (12px between the number and its words, 4px between lines), the number at a 1.25em minimum with `tabular-nums` asked at three classes (`.wpcpm-attention__tiles .wpcpm-attention__link .wpcpm-attention__n`) past the theme's font shorthand, and the words `flex: 1 1 7em` with `overflow-wrap: anywhere`. The theme's `.wpcpm-sponsor__form select` rules for both pages and its `.wpc-sponsor-page .wpcpm-sponsor__form > .wpcpm-sponsor__field + .wpcpm-student__note` rule have no markup left.

= 1.123.21 =

* A sponsor offer's review card reads on a phone. Where the card is narrow, each label (Title, What you get, How to redeem it, Codes added) sits over its value instead of in a column beside it, so the value has the card's whole width: a 200-character checkout link under *Codes added* takes nine lines on a 375px phone where it took some twenty-five. Wider cards, on a tablet or a computer, keep the two columns. The *Codes added* sentence starts level with its label, and the list of codes keeps a bullet each with a smaller indent. In a change waiting for review, *Now* and *Asked for* are two lines instead of one sentence, at every width.
* For developers: in `assets/css/administrator.css`, `article.wpcpm-sponsor-offer` is a size container (`container-type: inline-size`), and under 480px its `dl.wpcpm-offer__details` is one column with 4px under each `dt` and 12px under each `dd` but the last; `.wpcpm-sponsor-offer__codes-added dd > p` loses its margin, `ul.wpcpm-sponsor-offer__codes` has `margin: 0.5em 0 0` and `padding-left: 1.25em`, and `.wpcpm-offer__was` and `.wpcpm-offer__now` are blocks, 4px apart.

= 1.123.20 =

* Codes a sponsor's member adds to an approved offer wait for an Administrator's review, as a change to its words does, since a code can be a whole checkout link. Codes added to an offer students can see or could see again, live, paused or dormant, one approved before 1.123.18 among them, are kept beside the pool, sealed and checked for repeats like every code and counted toward the 5,000 an offer holds, but nobody can claim them, they are not among the codes available, and they neither re-arm nor answer the low-stock warning until they are approved. The offer waits on the Sponsors screen's **Waiting for review** tab under *Sponsor offers to review*, on the Administrator Dashboard's card and tile of that title, in the Sponsors menu bubble and on the Offers card's line, as one item with any change held beside it. Its new *Codes added* line says how many codes there are and how many are web addresses, then lists the codes, web addresses first, at most 20, and how many more are not shown, every code as plain text and never as a link; a new pool sent for review shows its codes the same way. *Approve* puts them in the pool with the change and clears the low-stock stamp; *Return it with this note* takes them out of the offer entirely, mailing the note as for any return, and the Offers card says how many were taken out; the member's *Discard the changes* takes them out too. A member's *Add codes* says "Your codes were saved and wait for an Administrator's review. Until they are approved, nobody can claim them.", and the offer says how many codes wait. Codes added to a draft or to an offer waiting for review go in at once and are read with the offer, and a member's codes added to a draft that carried the program's OK, a sponsor's seeded first offer or one an Administrator drafted, take that OK away, so the draft is sent for review rather than switched on. Every code an Administrator adds goes in at once, *Void unclaimed codes* leaves codes that wait as they are, and ending an offer takes them out of it. Nothing in a pool at the update waits.
* A test sponsor's post is not found by its own link, as its listings already left it out: for everyone but an Administrator, a member of that sponsor and the post's author, its page is the site's 404 page with a 404 status, its REST route answers as for a post that is not there, however the route is spelled, its oEmbed answers as not found, and a 404 for it, by `?p=`, part of its slug or an old slug, redirects to none of its addresses. Once a sponsor's *Test sponsor* flag is cleared, its posts are reachable again at once. wp-admin is as it was.
* When an Administrator approves a sponsor application, the question *Approve* asks ends with what a ticked *Test sponsor* box does: the sponsor is approved as a test sponsor, left out of the Partners page, the logo strip, the handbook listing and the public feed, its offers, posts and events shown to no student or mentor, and its own accounts still see its Sponsor Dashboard.
* For developers: a sponsor offer's pool option (`wpcpm_codes_<offer>`) gains a `held` list beside `codes`, read as empty for a pool written before, and keeps version 1; `WPCPM_Sponsor_Codes::add()` takes a third argument, `$hold`, and the class gains `held_count()`, `held_codes()`, `available_codes()`, `release_held()` and `drop_held()`, each rewrite under the pool's lock. Offers gain the post meta `_wpcpm_offer_codes_held` and `_wpcpm_offer_codes_returned`, `WPCPM_Sponsor_Offers::codes_wait()`, a third argument to `add_codes()`, `$held_by`, and the flash status `codes-waiting`; `return_with_note()` answers `codes` too, `set_state()` to `ended` drops held codes and may answer `wpcpm_codes_busy`, the `offer_approved` and `offer_returned` rows and a discard's `offer_saved` row carry `codes` when they moved any, and `offer_codes` rows carry `waiting`. `WPCPM_Sponsor_Offer_Review::codes_added()` and `is_web_address()` draw the *Codes added* line, a `ul.wpcpm-sponsor-offer__codes` in a `div.wpcpm-sponsor-offer__codes-added`. `WPCPM_Sponsor_Posts::is_hidden_test_post()` is the one predicate for `hide_test_post_page()` on `posts_results`, `hide_test_post_rest()` on `rest_request_before_callbacks`, which knows the route by its matched handler, a posts controller's `get_item()`, `filter_oembed()`, `hide_test_post_redirect()` on `redirect_canonical`, `hide_test_post_guess()` on `pre_redirect_guess_404_permalink` and `hide_test_post_old_slug()` on `old_slug_redirect_post_id`. No block changed.

= 1.123.19 =

* The Administrator Dashboard's *Program updates and announcements* column lists private posts as well as published ones: a post in *Updates* whose visibility is *Private* and whose access level is *Administrators only* appears there for the Administrators, by its title alone, without WordPress's "Private:" before it. The biweekly site update is such a post, filed under *Site updates* too, so the site never emails it to subscribers or shares it outside the site, and the Administrators' Slack channel gets only its link. No other card lists a private post, whoever is looking at it, and the Administrator guide's *Program updates and announcements* section says so.
* For developers: `WPCPM_Updates::posts()` asks for `publish` and `private` on the `administrator` audience (the private `statuses_for()`) and `publish` on every other, and a private post must also pass `current_user_can( 'read_post', $id )`. `render_column()` adds a `private_title_format` filter returning `%s` for its list and removes it after.

= 1.123.18 =

* The tiers line takes main's 1.122.36, 1.122.37 and 1.122.38, whose entries are further down: the Student Duplicate Finder's and the Emails tool's sideways table boxes are stops for the Tab key named by the words above their tables; the email footer's `{site_link}` and the note on whose page each email's dashboard link opens; and the mentor welcome's WordPress Credits Translation Track. On this line the Emails tool's Templates tab has seven such boxes, the Sponsor events among them.
* Sponsor tiers follow the program lead's partner page, which is the source of truth for the levels. On the Sponsor Dashboard's *Sponsorship* card, what a tier includes is the page's list for that level, in its words, and every level above the lowest is led by a line that names the level below it, on a line of its own above the list rather than as one of its checked items. The line under the list says in one sentence what the next tier adds, from the same lists, and the Events card names the events as the page does.
* Offers are separate from the tiers, as the page says, so no tier caps live offers any more, and a Friend, a Supporter or a Backer can switch on as many as a Champion. The New offer form says "Offers are separate from the tiers: your company may have any number of live offers, whatever its tier." An offer the daily run put to dormant under the earlier caps comes back on the next daily run while Sponsor tiers is on.
* Posts follow the page too: a Backer has one self-written post at a time, in review or published, and a Champion and a Partner two, where they had any number; a Friend and a Supporter none. On the first daily run after the grace date (31 December 2026 by default, unchanged), a Champion or a Partner with more than two published posts has the newest put to dormant, as a Backer's are beyond one.
* The public page is the Partners page, at /partners/, titled Partners, made as a draft on an Administrator's first admin request and published by Sponsor tiers, as the sponsors page was. Its content is a heading, a sentence on the order of the list and the Sponsors block; the theme's page-partners.html template prints the rest of the partner page around it, the levels with their amounts, the products and the ways to apply. On a site where an earlier build of this line already made the sponsors page, that page stays the one Sponsor tiers publishes: put it in the trash before switching Sponsor tiers on, and the next Administrator request makes the Partners page.
* The Sponsors block, on the Partners page and in the landing page's strip, and the Sponsors screen's *Listing for the handbook* list every sponsor in one list in alphabetical order by name, whatever its tier, in the same format: no tier headings, no larger logos higher up the ladder, no line naming what a sponsor funds and no "Partner of the" line for a track. A Friend is listed by name; every tier from Supporter up by its logo, its name, now printed beside the logo, and its description. The strip shows the logos from Supporter up in the same order and links *All partners*. A Partner is still named on its track and on its students' Student Report Cards.
* The *Company profile and logo* card asks every tier from Supporter up for its *Description for the partner page*, 300 characters at most, where it asked a Supporter alone. What the sponsorship funds is shown on the sponsor's *Sponsorship* card and in its report, never on the Partners page, as the Tier box's help now says.
* Settings, the application form, the event planner, the profile card and the guides say the partner page or the Partners page where they said the sponsors page or the sponsor listing.
* An offer waits for an Administrator's review before students and mentors see it, as a sponsor post does, whether Sponsor tiers is on or off. A sponsor's member creates an offer as a draft and presses *Send for review*; the offer is *Waiting for review*, seen by nobody but its sponsor, and *Take it back* makes it a draft again. A member's change to what students see of an approved offer, its title, what a person gets, how to redeem it, its link and, for one shared code, the code itself, is saved and waits too, sealed like the code students see, while students and mentors go on seeing the approved version; *Discard the changes* drops it. Pausing, resuming and ending an offer, its last day, its audience, its warning threshold and adding or voiding codes take effect at once. The Sponsors screen's **Waiting for review** tab lists both under *Sponsor offers to review*, and the Administrator Dashboard has the card and the strip's tile of the same title, after the posts', where each is approved with *Approve* or returned with *Return it with this note*; a return mails the person who sent it, through the new email *Sponsor offer returned with a note* (`sponsor-offer-returned`), and shows the note on the offer. The Sponsors menu bubble counts what waits, and the Offers card's line says how many offers and changes wait. What an Administrator creates or changes on a sponsor's dashboard needs no review. Offers live at install stay live: an offer that was live, paused or dormant when 1.123.18 is installed carries no mark and reads as approved, so nothing changes for it and no migration runs; a draft from before is sent for review like a new one.
* Sponsor posts are never sent to the site's email subscribers: the Sponsors category and every sponsor's own under it are on the list of categories Jetpack Subscriptions never emails, and every sponsor post carries Jetpack's own mark against it, set on a member's save, on *Publish* and when the daily run wakes a dormant post, before it goes live. Without Jetpack nothing of this does anything, and nothing needs Jetpack.
* A test sponsor is never listed publicly. Its flag, *Test sponsor: not listed publicly*, is a box on a sponsor's Edit and Add forms and beside *Approve* on an application, ticked already for a company named "TEST" first, so a test application is approved straight into a test sponsor, and the Sponsors card marks the row. A test sponsor is left out of the Partners page's listing and events, the strip and its count, the handbook listing and the public feed and its counts, and students and mentors are shown none of its offers, posts or events, nor its name on a Partner's track; its own accounts see their Sponsor Dashboard as usual, and Administrators see it everywhere. On the first request after the update, and on the move onto the site, every sponsor whose name starts with "TEST" becomes a test sponsor, the site's own "TEST - WordPress Education Dashboard (do not use)" among them. The guides say how to test with one.
* For developers: `WPCPM_Sponsors_Listing::sponsors()` replaces `groups()` and `heading()` and returns one sorted list (`strnatcasecmp()` after `remove_accents()`), each entry with its `tier` and `listing`; `WPCPM_Sponsor_Tiers` drops `LISTING_FUNDED`, `LISTING_TOP`, `LISTING_TRACK` and the `top_placement` benefit, `includes( $tier, 'description' )` answers from Supporter up, `offer_cap()` and the table's offers column are gone with the recount after a racing switch to live, `post_cap()` is 0, 0, 1, 2, 2, and `describe()` returns `lead` and `items` apart. Offers gain the state `review` and the post meta `_wpcpm_offer_approved`, `_wpcpm_offer_proposed`, `_wpcpm_offer_submitted`, `_wpcpm_offer_return_note` and `_wpcpm_offer_returned`; `WPCPM_Sponsor_Offer_Review` decides them under the policy act `review_offer` and logs `offer_approved` and `offer_returned`. A sponsor row gains `test`, read by `WPCPM_Sponsors_Index::is_test()` and `test_keys()`, with `is_test_name()` and the once-per-site `maybe_mark_tests()` under the option `wpcpm_sponsor_tests_marked`; `WPCPM_Sponsor_Approval::approve()` takes a third argument, `$test`; `WPCPM_Sponsor_Tools::may_claim_reason()` answers `test`; `WPCPM_Sponsor_Posts::hide_test_posts()` is on `pre_get_posts` and `exclude_from_subscriptions()` on `jetpack_subscriptions_exclude_these_categories`. The Administrator Dashboard block is 1.123.18. `WPCPM_Sponsors_Page::SLUG` is `partners`. The full list is one `ul.wpcpm-sponsors__list` before the upcoming events, with no `section.wpcpm-sponsors__group` and no `ul.wpcpm-sponsors__names`, and its names lose `screen-reader-text`; the theme's rules for the groups are for it to retire. The block's editor script is 1.123.18.

= 1.123.17 =

* The tiers line takes main's 1.122.35, whose entry is further down: the Administrator Dashboard's tables with column headers each sit in a box that scrolls sideways on a phone, is a stop for the Tab key and is a region named by its card's heading, so a keyboard reaches and scrolls them and a screen reader says what scrolls. On this line the cards of its own get the same: the Sponsor terms ending card's table, named by its heading, and the Sponsor reports card's three, each named by the card's heading and its part's, Drafts to finish, Terms ended with no report and Final this semester, nine boxes in all.
* Sponsor Dashboard, Usage card: its table sits in such a box too, named "Usage" by the card's heading, not the count beside it. On a phone the box, not the table, scrolls sideways, as on the Administrator Dashboard; a keyboard reaches it with Tab and scrolls it with the arrow keys, and its focus ring is the plugin's own, which a theme's ring replaces. The heading looks as it did.
* For developers: `WPCPM_Dashboard_Card::open()` takes `title_id`, off by default: on, the title's words print in a span carrying the anchor and `-title` (`WPCPM_Dashboard_Card::title_id()`), which the Administrator Dashboard's cards turn on for every card and the Usage card for itself. The Usage table's box is `div.wpcpm-usage__scroll`, styled in sponsor.css by the Administrator Dashboard's rule for `div.wpcpm-administrator__scroll`. `bin/test-sponsors-dashboard.php` and `bin/test-sponsor-offers.php` pin the box, its name, its rule and its ring; `bin/test-administrators-dashboard.php` counts nine boxes on this line.

= 1.123.16 =

* Sponsor Dashboard, Usage card: on a phone the table of offers scrolls sideways inside its own box, as the Administrator Dashboard's queues do, instead of widening the page (open at 390px it made the page 595px wide). It takes the queues' own rule, value for value, under 782px; the theme dresses the table as before.

= 1.123.15 =

* The tiers line takes main's 1.122.33 and 1.122.34, whose entries are further down: one step that makes a selected mentor applicant a mentor, behind its own switch, off by default; the Mentors row it writes and `wp wpcredits mentor_airtable_row`; the invitation an activation holds until an Administrator confirms the account, and the wording and cards around it; the Mentor Status Checker reading the applications on the site; and the guides naming the site the Education Hub.
* Sponsors screen, Accounts tab: an account whose invitation an activation held, one that also mentors, is left out of the invitations card's button, and the card says how many, as on the Students and Institutions screens; the queue and the bulk actions pass it over too, and its own row's Resend invite sends it, as on every screen. Settings keeps this line's Sponsor tiers switch beside main's two new ones.
* This line names no Sponsor Company Name column for the mentors (its sponsors live on the site), so the Mentors columns an application writes follow the contribution areas one place earlier than on main; the suite that names them reads them from there.

= 1.123.14 =

* The tiers line takes main's 1.122.32, whose entry is further down: one invitation at a time per person on every route, under a lock, so two presses at the same moment send one email; an invitation the mail host refuses keeps no stamp and says that the earlier link no longer works and what to do next; and the invitations card counts what a finished run did not send.
* On this line every invitation goes the same way: the Sponsors screen's Send invite and Resend invite on a row of its Accounts tab, through the sponsor members' own invitation, and approval of a sponsor application, Create account and the Accounts tab's bulk actions, through the queue. A second press for the same person while the first is sending, or within fifteen minutes of it, is told it is too soon and sends nothing, and the Sponsors screen prints main's sentence for a refused email.
* For developers: `bin/test-sponsors-screen.php` reads the plugin's code, comments aside, and checks that `wp_new_user_notification()` and `WPCPM_Mail::stamp_invited()` are called inside `WPCPM_Mail::send_invite_now()` alone, and that the Sponsors screen's `invite_one()` hands the account to `WPCPM_Sponsor_Members::send_invite()`.

= 1.123.13 =

* The lowest sponsor tier is named Friend, where it said Mentor sponsor, on every page and in every email that names it: the Sponsor Dashboard's Sponsorship card and its tile ("Your company reads as a Friend now" once a term has ended), the public sponsors page and the Sponsors block, whose lowest group is headed Friends, the application form's first tier choice, the Sponsors screen's Tier box, Tier column ("Friend (Backer ended ...)") and Term ends note, the offer and post caps' sentences ("Your tier, Friend, includes no posts."), the Administrator Dashboard's Sponsors card, the daily run's audit line and the two term emails' closing sentence ("From the day after, the sponsor reads as a Friend"). The Sponsors block's editor offers Friends as its lowest group.
* Nothing stored changes: the tier's key is still `mentor`, so every sponsor, setting and event reads exactly as before, and a sponsor with no tier set is a Friend. An Administrator who saved their own wording of either term email in **WPCredits Program > Tools > Emails** keeps it as saved, Mentor sponsor and all, and the Templates tab marks it "Edited, and the shipped text has changed since"; Restore the original brings back the shipped words.
* The guides for Administrators and for sponsors say Friend throughout.
* For developers: `WPCPM_Sponsor_Tiers::MENTOR` and its key `mentor` stay; the label and the listing's plural are the only strings with the name, and the suites check that both read Friend under the old key, that the form's first tier choice reads Friend and posts `mentor`, and that no file under includes/ or blocks/ names the tier the old way. The term emails' recording keeps its words, with the rename declared beside the site name it already declared.

= 1.123.12 =

* The sponsor application form at /sponsor-application/ no longer asks *How would you like to support WP Credits?* (Sponsor one or multiple mentors, Sponsor mentors + tools/services, Other (please specify)), nor gives its note that sponsoring tools or services also means sponsoring at least one mentor at two hours a week, since the tiers cover both. Nothing asks, requires or stores it now: an application without it is taken, and a form opened before the update and sent after it is taken too, with that answer left out.
* The section *How you would like to support the program* keeps its heading and asks the one question left, *Which tier are you considering?*, optional and with its note, as before. While Sponsor tiers is off in Settings that question is not asked, so the form draws no such section at all rather than a heading over nothing, and the editor's summary of the form leaves it out the same way.
* An application filed before keeps its answer, and the Administrators read it where they read the rest, on the Sponsors screen's opened application and under *Read the application* on the Administrator Dashboard: *How would you like to support WP Credits? (older answer, no longer asked)*, just before the tier question, where the form asked it. Approve still copies it to the sponsor's *Sponsorship option*. An application filed since has no row for the question at all, and the sponsor it becomes starts with *Sponsorship option* empty, which an Administrator can set on the Edit form.
* No email changes: none of the five application emails in **WPCredits Program > Tools > Emails** ever printed the answer or offered a placeholder for it.
* For developers: `WPCPM_Sponsor_Application::fields()` holds eight questions, the `choice` type and `support_choices()` are gone, and `retired()` names the questions an older application may still hold an answer to, with their labels; `COL_OPTION` and `OPTION_CHOICES` stay, for those applications and for the sponsor record's field. A group with no question asked is neither drawn nor counted. The application, approval and Sponsors screen suites check the form without the question, a submission without it and a stale one with it, an older answer and a newer application on the answers table, and the five emails' placeholders.

= 1.123.11 =

* The tiers line takes main's 1.122.30 and 1.122.31, whose entries are further down: an institution sends a student's welcome invitation again from the student's card on the Institution Dashboard; and people apply to mentor on the site, at /become-a-mentor/, with the Mentors screen's Waiting for review tab where each application is read and decided, the five emails of a new Mentor applications area in **WPCredits Program > Tools > Emails**, and the public feed of the applications' counts by month.
* Administrator Dashboard: the strip's Mentor applications waiting tile follows this line's rule for every tile, drawn only while its count is above zero, and stands between the institutions' tiles and the sponsors', right after Mentor requests open and before Sponsor applications waiting, beside the other two kinds of application. No card on the page lists the applications, so the tile opens the Mentors screen's Waiting for review tab. The Overview's Waiting for a decision list reads it in the same place.
* **WPCredits Program > Tools > Emails** and the Log: the Mentor applications area comes after this line's Sponsor events area, so the areas read Invitations, Mentor calls, Institutions, Semester reports, Sponsors, Sponsor events, Mentor applications, WordPress, Two Factor and Other.
* For developers: the settings suite counts the Settings screen's 25 section intros, this line's Tiers section and main's Mentor applications section among them; the dashboard and Overview suites place the new tile in the strip's order and check that it is left out at zero.

= 1.123.10 =

* The tiers line takes main's 1.122.26 to 1.122.29, whose entries are further down: the record of when each account last signed in and last visited the site, the Mentors screen's Engagement tab, the Administrator Dashboard's Mentor engagement card and `wp wpcredits mentor_engagement`; the Mentors screen's No students count; five more places that read a list of account IDs through `WPCPM_Roles::id_of()`; and the plain keyboard on the Student Report Card's single-line answers. The record covers every account on this line too, the sponsors' accounts among them: a sponsor member's sign-in and first page of the day are recorded as anybody's are, and an Administrator who opens a Sponsor Dashboard through the switcher is recorded as the Administrator.
* Administrator Dashboard: the Mentor engagement card is the Reference group's last, right after Programs running, whose tiles it wears, and it is folded, as the group's other cards are. Its row says how many mentors are active and how many of them were seen in the last 30 days, such as "9 active mentors, 5 seen in the last 30 days", and while it is folded it links the Mentors screen's Engagement tab, **Open the Mentors screen's Engagement tab**, as every card with a home in wp-admin links its tab; open, its body ends with the same link. No tile in the strip leads to it, since it holds the program's numbers and nothing waits there.
* This line's own code asks WordPress for no list of account IDs, and its single-line boxes ask a phone for the web-address keyboard only on a box for a web address, so main's 1.122.28 and 1.122.29 needed nothing more here.
* For developers: `WPCPM_Return::ANCHORS` names `mentor-engagement` right after `programs`; `bin/test-dashboard-card.php` counts thirty cards drawn in the shell; the Sponsors screen's scan for hand-built Edit addresses leaves alone a row action named Edit that is given its link's markup under its key, as the Engagement tab's is.

= 1.123.9 =

* The tiers line takes main's 1.122.18 to 1.122.25, whose entries are further down: the email log, the template registry with the signature and footer at the end of every plugin email and Send me a test, "Administrators" in every string, the Mentor calls, Semester reports, Institutions and Sponsors emails in **WPCredits Program > Tools > Emails**, the mail fixes, the outcome figures, and the invitation queue kept across a deactivation. On this line the sponsors live on the site, so 1.122.25's sponsors sync that starts again after a run that stopped halfway does not come with it: this line retired that sync in 1.111.0, and has no run to take over.
* **WPCredits Program > Tools > Emails**, Templates: this line's event and term emails are in the list, so an Administrator reads, edits and tests them as every other email. A sixth area, **Sponsor events**, holds 27: a join and a leave, the change, the cancel and the reminder the day before to the people on an event, the reminder to the sponsor's accounts that are not on it, an Administrator's approval, return and cancel with a note, a change or a cancel of an approved event made on the Sponsor Dashboard, and what a sponsor plans, changes or cancels there, to its Administrator. An event of the program's own, and what an Administrator did on a sponsor's behalf through the switcher, each have emails of their own. The Sponsors area holds two more, the mail to a sponsor's Administrator thirty days before its term ends and its twin for a term the daily run finds already over. Each is logged in the Log under its own name, in the Sponsor events or the Sponsors area. Their words are as before, word for word, but the term mails' subject, below.
* Every event and term email ends with the signature and footer, as every plugin email does since 1.122.19. A sponsor's name, the site's name and an event's title stored with an entity, such as the "&lt;" the Sponsors screen's cleaner writes for a typed "<", reach these emails as typed, and the term's mail goes out with a plain-text subject, as every email of the registry does: "Ada & Bo <3 Hosting" where it said "Ada & Bo &lt;3 Hosting". The term's mail names the site at the head of its subject, as every Sponsors email does, "[WordPress Education] Ada & Bo <3 Hosting: the Backer term ends on November 5, 2026" where it said "[WordPress Credits] ...", and an edit of it in Tools > Emails is saved only with the sponsor's name, the tier and the day in it; the sponsor's name is needed in every Sponsor events email whose line it opens or fills as well.
* This line's screens, emails and guides say Administrator where they said program manager or manager, as main's 1.122.20 does everywhere else: "An Administrator approved your company's event.", "Shown to you as an Administrator.", the Sponsor terms ending card's **Administrator** column and the Edit form's *Assigned Administrator* among them.
* Administrator Dashboard, Syncs and health: the outcome figures' weekly read, the card's fourth row on this line, is counted among the syncs that need a look when its last read was held, as the first read always is until somebody stores it, or failed, or when the read has stopped and the figures stored are more than 29 days old, so the homepage shows none, Automatic sync on or off; the six hours the audiences' syncs are held to do not apply to a read made once a week, and a read that waits for the dashboard's build, a site that is not connected and a figure over too few answers are notes, not a look. With nothing else to look at, the row says which, "The outcome figures are held for a look", "The outcome figures' last read failed" or "The outcome figures are no longer shown on the homepage", a held read never as an error; with nothing to look at, "Every audience's sync ran in the last six hours", where it said "Every sync ran in the last six hours".
* For developers: `WPCPM_Sponsor_Event::mail_values()` gives every event email the values it fills its template with, in place of `when_line()`; the queue's mailer to a sponsor's accounts is `tell_sponsor()`, so the catalog's scan of `mail_members()` calls never reads a decision for an email's id. The five event and term suites compare every email they send with a recording made before the move (`bin/fixtures/sponsor-event-mails-*.json` and `sponsor-term-mails-run.json`, each pinned by its sha256), the signature and footer apart.

= 1.123.8 =

* The tiers line takes main's 1.122.17, whose entry is further down. On this line it mends what a phone showed: the Administrator Dashboard's Sponsor reports card laid the hidden labels of a report's **Open** and **Draft now** buttons past the edge of their tables, so the whole page scrolled sideways and zoomed out, and a tap could land on the wrong control. Each table now holds its labels, and the page keeps the phone's width.

= 1.123.7 =

* The tiers line takes main's 1.122.16, whose entry is further down. On the Institution Dashboard, a long email address on the roster's **Not yet in the Students table** list breaks inside its card on a phone instead of letting the whole page scroll sideways, and under *Tools from our sponsors*, on the Student Report Card, the Mentor Report Card and the Administrator Dashboard, a claimed code that is a long link breaks at its card's edge.
* Sponsor posts, Return with a note, on the Administrator Dashboard: the note is counted as its box counts what was typed, so a note the box took, up to 2,000 characters, is no longer refused because the text cleaner writes a reference typed after a "<", such as `&#9;`, longer than it was typed.
* WP-CLI: the help, the readme and the Administrators' guide name each command as WP-CLI registers it, `wp wpcredits sync_mentors`, `wp wpcredits check_mentors` and `wp wpcredits seed_tracks`.

= 1.123.6 =

* The tiers line takes main's 1.122.13, whose entry is further down. The four institution boxes that 1.122.12 listed as not covered yet keep every word now: an institution application's question and the reason given with **Reject**, the note an institution agreement is returned with, and *What you did about it* on an institution's request. These boxes are counted as they were typed and refused, rather than cut, when they are too long: on an institution application, the question sent with **Send this question** and the reason given with **Reject**; the note an institution agreement is returned with; *What you did about it* on an institution's request; on a sponsor application, the question to the applicant and the reason given with **Reject**; and the note a Collaboration Agreement is returned with or taken out of force with. This release counts the notes of the Administrator Dashboard's Events card, given with **Return it with this note** and **Cancel with this note**, the same way; before, they were counted as WordPress stores them, which writes a reference typed after a "<", such as `&#9;`, longer than it was typed, so a note of 2,000 typed characters holding `Kids < 5, see &#9; list` counted 2,002 and was refused, though its box had taken it. A line break saved inside a one-line box, such as the *Contact person* on the Company profile and logo card and an offer's *Title*, is drawn as a space, so it no longer joins two words. A link keeps its percent codes, and an institution agreement's outcome is told in the institution's own words. The Sponsors screen and the event planner each folded a stored line break with a copy of their own; both now use the shared rule, which reads a break exactly as the copies did, so nothing a box draws or keeps changes.
* The tiers line takes main's 1.122.14, whose entry is further down. The Mentor Report Card shows each student's hours; a student waiting to graduate keeps their course; the **Viewing as** lists run A to Z; a logo uploaded on the Sponsor Dashboard or sent with a sponsor application has to be at least 300 pixels wide, and a logo already stored is never refused for its width; and a long link in an offer's text breaks at the edge of its card in *Tools from our sponsors*. The Institutions screen names the students whose two rows disagree on status, the Mentor accounts list has a **No students** view, and the guides describe them. This line has no sponsors sync, so the clause of that entry's logo sentence about a sync copying in a narrower logo does not apply.
* The tiers line takes main's 1.122.15, whose entry is further down. The **Viewing as** switchers are one field, and the Sponsor Dashboard's is that field too: the separate **Find a sponsor** box is gone, the field beside **Viewing as sponsor** shows the name being viewed, drops down its A to Z list, narrows it as you type, and says *Find a sponsor* while it is empty. With theme 1.31.1, or public theme 1.24.14, the field takes the list's look; with an older theme it is drawn in the plugin's own.
* Administrator Dashboard, the Events card: a save that would lose words is refused, as on the Sponsor Dashboard's event planner. A plan or a change of the program's own events whose *Title* or *Description* WordPress would take words from, "Ages 8 <12 welcome, adults >18 pay" being stored as "Ages 8 18 pay", is refused before anything is stored, mailed or sent: the call link is not looked up, nobody on the event is told and the schedule stays as it was. So is a note given with **Return it with this note** or **Cancel with this note** that WordPress would take words from: the event is not returned or canceled and nobody is mailed. The notice names the box in the words of the button pressed, such as "Nothing was planned, because WordPress would remove part of what you typed in "Title". To keep every word, put a space after each "<" (or write "less than") and after each "%", then plan the event again." after **Plan the event**, "Nothing was saved" and "then save again" after **Save the changes**, "Nothing was returned" and "then return it again" after **Return it with this note**, and "Nothing was canceled" and "then cancel it again" after **Cancel with this note**. The form comes back with everything that was typed, once, to the Administrator who pressed and in that form alone, its fold drawn open; the two notes come back in their boxes. In the Change form a *Title* or *Description* left as it was drawn is not asked about words, and the event keeps the text it holds there. A note that is nothing but a tag, such as "<b></b>", is refused for its words rather than as empty, and a note refused for its length comes back in its box as typed, up to the 2,000 characters the box holds.
* Administrator Dashboard, the Events card: a plan or a change refused for another reason the Administrator puts right, such as a day that has passed or fewer places than the people already on the event, now comes back with the title and the description exactly as typed. Before, they came back as WordPress cleans them, so an event titled "Get 10%cashback at the booth", with the title left as it was drawn, was stored by the next press as "Get 10shback at the booth".
* Event planner and Events card: the title and the description of a refused form are kept exactly as typed for ten minutes. A refusal whose page is drawn after that finds the form's other boxes as typed, and the title and the description of the event itself, where it drew the cleaned text in their place, so a title such as "Get 10%cashback at the booth", left as drawn, would have been counted an edit, stored by the next press and told to everyone on the event. A Plan form has no stored text, so its title and description come back empty.
* Sponsor Dashboard, Company profile and logo card: the *Website* and the *Contact email* are read as the Sponsors screen's Edit form reads them, so a save that touches neither changes neither. A *Website* stored with an entity, such as the `&amp;` in a query, was shown with the character it stands for and posted back as an edit that rewrote the link; it is now shown and posted back as stored. A *Contact email* stored with one was counted as changed in the same way; it is shown with the character the entity stands for, so the browser takes it as an address, and an address that reads the same as the stored one is not written. The *Contact person* already read the same way on both screens.
* Sponsors screen: **Create account** and the Accounts tab's **No account** view read a stored contact address with each entity read back before they clean it. A row holding `sam&amp;co@example.org`, say, was cleaned to `sam&ampco@example.org`, the "amp" kept and the ";" dropped, and one holding `sam&#43;co@example.org`, which the Edit form shows as `sam+co@example.org`, to `sam&#43co@example.org`: each another address, where the account would be made, or the account somebody else holds there attached. Every entity is read, named or numbered. It now reads the address the row means, the one the Edit form's *Contact email* box shows. An address that cleaning would still change, such as `sam&#59;co@example.org`, read back as `sam;co@example.org`, reads as none: **Create account** says the sponsor has no address and makes nothing, rather than make an account at what cleaning leaves. The row keeps the address as stored.
* Student Report Card and *Tools from our sponsors*: a student waiting to graduate is shown the partners of the course they took. Their *My course* section, or *My hours* on a track with no course link, carries the "In partnership with" line of that course's track, as a student on the track has, and *Tools from our sponsors* offers them the offers of that track's partners alone, as it offers a student on the track. Before, both read the track from the status Pending graduation, which is on no track, so the card showed no line and every sponsor's offers were open to them. The two read the course the student's account keeps, so they name the same partners; a student waiting with no course the site knows has none, as before. As before, the line shows, and the partners' offers alone bind, only while Sponsor tiers is switched on in Settings.
* For developers: `WPCPM_Typed_Text::loss_message()` answers a `cancel` sentence beside `save`, `send`, `plan`, `return`, `revoke`, `reject`, `handle` and `decline`. `WPCPM_Sponsor_Event_Planner` gains three public methods, which the Administrator Dashboard's Events card calls with no sponsor, `''`: `loss_check( $sponsor, $event_id, $posted )` answers `unedited`, the boxes posted back as drawn, and `lost`, the first of `title` and `description` the cleaner would take words from or '', and on a loss keeps every row of the form under the form's own name; `kept_for( $sponsor, $event_id )` answers what a form draws after a refusal of that very form, for `render_fields()`'s `$kept`; and `forget_typed( $sponsor, $event_id )` drops what an earlier refusal kept. `keep_typed()` now keeps the title and the description exactly as typed, beside the channel's rows, for every outcome of the caller's `KEEPS_TYPED`, which `leave_typed()` did for the planner alone; once that typing has gone (`WPCPM_Typed_Text::KEPT_FOR`), the planner hands a form the channel's other rows without a title or a description. A refused program form keeps its typing under `sevent::new` and `sevent::<event ID>`, the planner's names with no sponsor key. `WPCPM_Sponsor_Event_Queue::TYPED_RETURN` (`sevent-return`) and `TYPED_CANCEL` (`sevent-cancel`) are the names a refused return and a refused cancel keep their note under, through `WPCPM_Typed_Text::box_form()`; the card passes `$kept` to `render_fields()`, and `handle_program_change()` hands `WPCPM_Sponsor_Event::change()` the `unedited` field. `WPCPM_Sponsors::contact_address()`, private, reads a sponsor row's contact address for `provision_account()` and `provision_worklist()`: `html_entity_decode()` of every entity, named or numbered, in UTF-8, the decoder `WPCPM_Typed_Text::same_text()` uses, then `sanitize_email()`. `WPCPM_Sponsor_Event::return_with_note()` takes the typing as an optional last argument, `$typed`, and counts the note's limit on it (`WPCPM_Typed_Text::box_length()`), or on the note as handed when there is none, as `WPCPM_Institution_Request::settle()` counts its cut; the Events card's note refusal counts the same way. `WPCPM_Sponsors::one_line()` and `WPCPM_Sponsor_Event_Planner::one_line()` are gone; both call `WPCPM_Typed_Text::one_line()`. New statuses, all on the Events card: `sevent-program-plan-title-loss`, `sevent-program-plan-description-loss`, `sevent-program-change-title-loss`, `sevent-program-change-description-loss`, `sevent-return-note-loss` and `sevent-cancel-note-loss`; `sevent-note-long` keeps the typing too. The methods, constants and statuses of public 1.122.13 to 1.122.15 are in their own entries below.

= 1.123.5 =

* The tiers line takes main's 1.122.12, whose entry is further down: a save that would lose words is refused, and the typing stays. When WordPress would remove part of what a person typed, nothing is saved, the notice names the box and says what to change, and the box comes back as it was typed. On this line that reaches, on the Sponsor Dashboard, the Offers and codes card (an offer's *Title*, *What you get* and *How to redeem it*), the Offer more card (*Anything else* and the events) and the Company profile and logo card (*Contact person* and *Anything else you would like to share*); and, for an Administrator, the note a sponsor post or a Collaboration Agreement is returned with, the note given with **Take it out of force**, and the question to a sponsor applicant and the reason given with **Reject**. That entry names three boxes of the company profile that this line's profile card does not have, *Your offer, in one line*, *How students use it* and *Link with more information*: an offer's words and link are on the Offers and codes card, and the profile card's one link, the *Website*, keeps every "%" and the two characters after it. On the Sponsor Dashboard the sentence of each of its refusals for lost words is printed with the other notices. A text refused for its length on the profile card comes back in its box too, *Anything else* over 4,000 characters among them.
* Sponsors screen: the Add form and the Edit form refuse a save that would lose words. The *Name*, the *Contact person*, *What the sponsorship funds* (on the Edit form; the Add form has no such box) and the *Notes* are asked before anything is cleaned or written, and a text such as "Kids <12 free, adults >18 pay", which was saved as "Kids 18 pay" without a word said, now refuses the whole save with a sentence that names the box: "Nothing was saved, because WordPress would remove part of what you typed in "Name". To keep every word, put a space after each "<" (or write "less than") and after each "%", then save again." On the Edit form only a box an Administrator changed is asked, and one left as it was drawn keeps the text the record holds, a "%" and the two characters after it included, such as the `%C3%A9` of a name in another alphabet, which an Edit that touched nothing in the box used to take out. Where the stored *Name*, *Contact person*, *What the sponsorship funds* or *Website* holds a line break, its box is drawn with a space in its place, since a text input would otherwise drop the break and join the words, and an Edit that touches nothing in it keeps the stored text; a stored *Website* that holds an entity, such as `&amp;`, posts back as stored too, and a stored *Contact email* that holds one is shown with the character it stands for, so the browser takes it as an address, and an Edit that leaves the box as shown keeps the stored text. The *Website* on both forms keeps every "%" and the two characters after it, whether typed or left as it was, where a save took them out.
* Sponsors screen: a refused Add or Edit, for lost words, for a box's length or for any other value, such as a contact email that is no address, brings the whole form back as it was typed, once, to the Administrator who pressed and in that form alone: the other boxes, the choices, the ticked lists, *Term ends* and *Extra events this term* included, so that making the change the sentence names loses none of the others. The exception 1.122.12 names holds in these boxes as well: a text that holds an entity typed out inside another, such as `&amp;lt;`, is shown one level read, so a save that changes nothing else counts as a change, and it is checked and stored as shown.
* Sponsors screen, the sponsor report's editor: a Save that would lose words from a narrative is refused. "Costs <25, adults >18 pay" would have been stored as "Costs 18 pay"; now the whole Save is refused, nothing is stored, and the notice names the box as the editor heads it, such as "Nothing was saved, because WordPress would remove part of what you typed in "The cost line". To keep every word, put a space after each "<" (or write "less than") and after each "%", then save again." Every narrative box of the report comes back as it was typed, once, to the Administrator who pressed and in that report's editor alone, after this refusal and after a narrative refused for its length. A narrative left as it was drawn is not asked about words or length, and keeps its stored text.
* Sponsor Dashboard, the event planner: a plan or a change whose *Title* or *Description* WordPress would take words from is refused before anything is stored, mailed or sent: the call link is not looked up, nobody on the event is told, no calendar file goes out and the schedule stays as it was. The notice names the box in the words of the button pressed, "Nothing was planned, because WordPress would remove part of what you typed in "Title". To keep every word, put a space after each "<" (or write "less than") and after each "%", then plan the event again." after **Plan the event**, and the same with "Nothing was saved" and "then save again" after **Save the changes**. The form comes back with everything that was typed, once, to the person who pressed and in that sponsor's form alone, and the Change form's fold is drawn open. In the Change form a *Title* or *Description* left as it was drawn is not asked about words, and the event keeps the text it holds there; a title the event holds over two lines is drawn with a space in its place. A plan or a change refused for lost words no longer counts toward the ten presses an hour, nor does one refused because the sponsorship does not include a co-hosted event right now, nor a change for an event that is not the sponsor's; before, each did.
* Sponsor Dashboard, Company profile and logo card: the *Description for the sponsor listing* refuses a typing that would lose words, as *Contact person* and *Anything else you would like to share* do, and comes back as it was typed, also when it is refused for being over 300 characters. One left as it was drawn is not asked and keeps the text the record holds.
* Not covered in this release: the Administrator Dashboard's Events card, where an Administrator plans or changes the program's own events and returns or cancels an event with a note. Their title, description and note kept the old behavior in 1.123.5: what WordPress removed from them was lost without a word. 1.123.6 covers them.
* Not in this release: public 1.122.13 and 1.122.14, which were live on the site, and 1.122.15 after them. They came in by merge with 1.123.6.
* For developers: `WPCPM_Typed_Text::loss_message()` answers a `plan` sentence beside `save`, `send`, `return`, `revoke` and `reject`. `WPCPM_Sponsors::TYPED` carries a third element for each box, the status a changed one the cleaner would take words from refuses a save with: `name-loss`, `contact-loss`, `funded-loss` and `notes-loss`. `WPCPM_Sponsors::clean_fields()` still cleans what it is given and does not ask about lost words: the Add and Edit handlers ask first, and the Edit handler leaves the boxes posted back as drawn out of what it hands over, so they keep the record's text. `WPCPM_Sponsor_Report_Screen::FLASH_LOSS` is the flash channel that carries the label of the narrative a Save was refused for, with the status `sreport-loss`. `WPCPM_Sponsor_Event_Planner::TYPED_BOXES` names the planner's two typed boxes, the field each posts and how the cleaner reads it; `render_fields()` takes a seventh argument, `$kept`, the typing a refused form comes back with, which the Administrator Dashboard's Events card passed no value for until 1.123.6. `WPCPM_Sponsor_Event::change()` takes `unedited` among its fields, the keys among `title` and `description` that the form posted back as it drew them, which the store keeps as the event holds them. A refused form keeps its typing under `sponsor-edit:<sponsor key>`, `sponsor-add`, `sreport:<post ID>`, `sevent:<sponsor key>:new`, `sevent:<sponsor key>:<event ID>` and, for the listing description, the profile card's `profile:<sponsor key>`. The planner counts a plan's or a change's press against `PER_HOUR` after it has asked whether the sponsor holds the planner and whether words would be lost, and a cancel's before it asks for the event. The Sponsor Dashboard's notice prints a status's detail alone when its sentence is empty, as it is for `profile-loss`, `offer-loss` and `interest-loss`; a sentence that names values it was not given is still left out. New statuses: `name-loss`, `contact-loss`, `funded-loss`, `notes-loss`, `sreport-loss`, `sevent-plan-title-loss`, `sevent-plan-description-loss`, `sevent-change-title-loss` and `sevent-change-description-loss`, and, from main, `profile-loss`, `offer-loss`, `interest-loss`, `post-note-loss`, `agreement-note-loss`, `agreement-revoke-loss`, `sapp-loss`, `sapp-reason-loss` and `sapp-reason-long`, with the methods and the constant main's entry names.

= 1.123.4 =

* The tiers line takes main's 1.122.11: text typed on the sponsor screens keeps its words, is refused rather than cut when it is too long, and reaches the emails as typed. On this line that covers the Sponsor Dashboard's Offers and codes, Offer more and Company profile and logo cards and its usage CSV; the note on a returned sponsor post and on a returned or revoked Collaboration Agreement; an Administrator's question to a sponsor applicant; and the emails that carry these texts, a returned sponsor post's title among them. On the Sponsor Dashboard that also means: the *Contact person* on the Company profile and logo card is refused when it is longer than 200 characters as typed, with a sentence that names it and says how far over it is, where it was cut at 200; the Offers and codes card refuses a title over 120 characters, *What you get* over 500 and *How to redeem it* over 4,000, and saves nothing, where it cut them; the Offer more card refuses a note over 4,000 characters, an event over 120 and an eleventh event, where it cut the first two and left the last out, and its *Anything else* keeps its line breaks in the email to the program contact; the *Contact person* box shows an entity typed out, such as `&copy;`, as it was typed, where it showed the sign it stands for; and the email of **Talk to your program contact** gives the name of the person who pressed as it was written, so that "Bob & Co" arrives as such and no longer as `Bob &amp; Co`.
* Sponsors screen: on the Edit form, the *Name*, the *Contact person*, *What the sponsorship funds* and the *Notes* are counted as they were typed, and one changed to more than its limit, 200 characters and 4,000 for the notes, is refused with a sentence that names the box, such as "Nothing was saved: "Name" is longer than 200 characters. Shorten it and save again.", and nothing is saved. Before, a text was counted as the cleaner leaves it, so a "<", and the quote marks and ampersands after it, counted as several characters each and a line break in the notes as two; now each counts once. The four come back into their boxes as they were typed. The *Name*, the *Contact person* and *What the sponsorship funds* no longer take the words out of a text such as "We <3 our team > all" when an Edit touches none of them, which saved it as "We all"; the *Notes* kept its words, but showed the cleaner's code, `&lt;`, `&amp;`, `&quot;` and `&#039;`, where a "<" and the quote marks and ampersands after it had been typed. A box that holds a ">" the cleaner would read as the end of a tag, shown as `&gt;` so that the words survive, allows three more characters for each one. A box left as it is keeps the text it holds whatever its length, so a text saved longer than its limit does not stop the other boxes from being saved. The Add form counts and draws the boxes it has the same way.
* Sponsors screen, the sponsor report's editor: a narrative is no longer cut at 5,000 characters. One changed to more than 5,000 as it was typed, a line break counting once and a "<", with the quote marks and ampersands after it, as the characters typed, refuses the whole Save and nothing is stored, with a notice that names the box, such as "Nothing was saved: "The cost line" is longer than 5,000 characters. Shorten it and save again."; before, the text was cut, and a narrative that fit its box could lose its last characters when it held a "<", and the quote marks and ampersands after it. The editor shows each narrative as it was typed, where it showed code such as `&lt;`, `&amp;` and `&#039;`. A Save that changed no narrative writes nothing, files no revision and leaves the last editor as it was, and says "Nothing changed, so nothing was saved." The sponsor's printed report reads what is stored as it always did.
* A limit that comes with 1.122.11 now reaches two texts that came back from their boxes byte for byte before, the Edit form's *Notes* and the report editor's narratives: a text that holds an entity typed out inside another, such as `&amp;lt;` written to show HTML, is shown in its box one level read, as `&lt;`, so a Save that changes nothing else counts as a change and stores it one level further, and so does each later one, until the text holds a single level. For the *Notes* that is a row on the trail of the sponsor's changes; for a narrative it also files a revision and changes what the sponsor's printed report shows.
* For developers: the event store's `typed_text()`, `same_text()`, `drawn_limit()`, `insert_text()` and `mail_text()`, and the profile's `same_lines()`, now live in `WPCPM_Typed_Text`, which the event store, the event planner, the event queue, the event list and the profile call, and their copies are gone; `WPCPM_Sponsor_Event::typed_length()` stays as a delegate to the shared one. `WPCPM_Sponsor_Report::long_narrative()` and `changes_narratives()` are new and public: the first answers the first changed narrative over `MAX_TEXT` as typed, with how far over it is, and `save_narratives()` stores nothing when it finds one; the second answers whether a save would write any text, and `save_narratives()` writes nothing when it would not. `WPCPM_Sponsors::clean_fields()` also answers `long` when it refuses a save: the typed text refused for its length, or ''. `WPCPM_Sponsors::long_sentence()` is public, the one builder of the sentence that names a typed text over its limit, which the report editor's notice asks as well. New statuses: `name-too-long`, `contact-too-long`, `funded-too-long`, `notes-too-long`, `sreport-too-long` and `sreport-unchanged` and, from main, `profile-long`, `interest-long`, `post-note-long` and `sapp-too-long`. From main too, `WPCPM_Sponsor_Offers::clean()` answers the reasons `title_long`, `text_long` and `instructions_long`, with `over`, how many characters a long field is over.

= 1.123.3 =

* Sponsor Dashboard: when a sponsor member saves an event, its title and description now keep a "<" that a space or a line break follows, the words after it and the ">" that ends them, which were taken out before: a title such as "Ages 8 < 12 welcome, adults > 18 pay" lost "< 12 welcome, adults >". A "<" followed by a letter, a digit or another sign, with a ">" before the next "<", is still read as the start of a tag when the text is first cleaned, as before, here and in every text named below, so "Kids <12 free, adults >18 pay" is saved as "Kids 18 pay". The event planner's boxes, the Change form's among them, now bring the title and the description back exactly as they were typed, so a change sent with them untouched changes nothing. Where a ">" follows something WordPress would read as the start of a tag, such as "<3", the box shows it as `&gt;`, so that the next save keeps the words around it, and the box allows three more characters for each one, so the browser never refuses a text the planner accepts. A refused plan or change brings back everything its boxes allowed. The Administrator Dashboard's Events card does the same for the program's own events.
* Sponsor Dashboard: on the Company profile and logo card, the *Description for the sponsor listing* and *Anything else you would like to share* are counted as they were typed, and one longer than its limit, 300 and 4,000 characters, is refused with a sentence that says so and nothing is saved. Before, it was cut, and could be cut short of its limit when it held a "<", and the quote marks and ampersands after it. Both come back into their boxes as they were typed, where they showed code such as `&lt;`, `&quot;` and `&amp;`. *Anything else* keeps its line breaks, which every save turned into spaces; an answer carried over from the sponsor application and saved untouched changes nothing; and one saved longer than 4,000 characters before this update is refused only once it is changed.
* Administrator Dashboard: on the Events card, a note for **Return it with this note** or **Cancel with this note** longer than 2,000 characters as typed is refused and nothing is changed. Before, it was cut, and could be cut well short of 2,000 when it held a "<", and the quote marks and ampersands after it.
* Sponsor event mails give the title, the description and the note as they were typed, in the subject and in the body: the mails to the people on an event when it changes, is canceled or is about to start, to the sponsor's members when their event is approved, returned, changed, canceled or about to start, to the program contact, and to a person who joins or leaves. A title such as "We <3 our <b>team</b> > all" arrived as `We &lt;3 our team &gt; all`, and now arrives as "We <3 our team > all", and a "<", a quote mark or an "&" could arrive as `&lt;`, `&quot;` or `&amp;`. The calendar file had them right already.
* Nothing goes back over text saved before this update: words it lost then stay lost until they are typed again.
* The tiers line takes main's 1.122.10: **Download as CSV** on the Sponsor Dashboard's Usage card can be pressed again for another copy, where it stayed grayed out, reading *Preparing*, until the page was reloaded. No other press on this line's sponsor screens changes: `forms.js` now locks a form marked `data-wpcpm-once` from the one listener on the page that asks the questions, and no screen of this line inserts such a form after the page has loaded.
* For developers: for a person without `unfiltered_html`, `WPCPM_Sponsor_Event::insert_text()` writes each "<" and ">" of an event's title and description as `&lt;` and `&gt;` before `wp_insert_post()` and `wp_update_post()`, so kses finds no tag to take. `typed_text()`, now public on `WPCPM_Sponsor_Event`, draws the boxes, `drawn_limit()` gives their `maxlength`, `typed_length()` also counts the listing description, *Anything else* and the note, and `mail_text()` decodes what the mails carry. A mail builder sets `plain_subject` for a subject that is plain text, and `WPCPM_Mail` then cleans it with each "&" and "<" held as an entity. New refusals: `profile-too-long`, `profile-text-long`, `sevent-note-long` and the event store's `note_long`. The kses stand-in in `bin/stubs/member-kses.php` drops a tag as core does, and is on by default in the planner and queue suites.

= 1.123.2 =

* Sponsor Dashboard: the event planner counts an event's title and description as they were typed, as their boxes count them, so a title or a description that fits its box is no longer refused as too long for a "<" in it, with the quote marks and ampersands after it, nor a description for its line breaks, and a refused form keeps them by the same count. The Administrator Dashboard's Events card counts the program's own events the same way.
* Sponsor Dashboard: an event's description comes back into its box as it was typed, in a form that comes back after a refusal and in the Change form, ampersands and ">" signs included, where a sponsor member's text showed as code such as `&amp;`, `&gt;` and `&lt;` and a description that fit its box could come back too long for it. The Administrator Dashboard's Events card draws its forms the same way.
* The tiers line takes main's 1.122.9, with 1.122.8, 1.122.7 and 1.122.6 under it. From 1.122.9, **Remove** under a screenshot on the Student Report Card asks first, an administrator who presses a button on a list already gone, or on a report removed meanwhile, comes back to the institution they were viewing, and in Safari before version 15.4 **Record it** on the Institution Dashboard asks its question when the form is sent with Enter. On this line's sponsor screens no question changes: `forms.js` now asks each one named below from one listener on the page, off the button pressed or else off the form it sends, and in that Safari each one came up already and still does, since none sits on a button beside a box where Enter sends the form.
* From 1.122.7, text typed with a backslash keeps it when it is saved, on this line's sponsor screens as well: an offer's title, text and instructions, the answers to the sponsor application form and an administrator's questions on it, the notes on a returned or revoked sponsor agreement and on a returned sponsor post, a sponsor's category name and its logo's title. The sponsor events, the sponsor reports and the sponsor records kept theirs already. And the toolbar names the *Student Report Card* and the *Mentor Report Card* for everyone.
* From 1.122.6, every question a destructive press asks first is a `data-wpcpm-confirm` sentence that `forms.js` asks, on this line's sponsor screens as well. On the Sponsor Dashboard: **Withdraw it** on an uploaded agreement, **Remove it** on an uploaded logo, **End this offer** and **Void unclaimed codes**. On the Sponsors screen: **Void** on a claim, **Remove** on an account, **Reinstate** on the Agreements tab, and the four that still asked through an inline handler of this line's own: the sponsor report editor's **Remove the PDF**, **Mark final** and **Regenerate**, and the Tier box's **Not a renewal**, which asks on the form it posts, since its button sits inside the Edit form. On the Administrator Dashboard and the Sponsors screen: a sponsor application's **Approve**, **Reject**, **Reject as spam** and **Delete for good**. On the Administrator Dashboard: a sponsor agreement's **Accept it** and **Reinstate**. The sponsor events asked this way already: **Leave** wherever they are listed, **Cancel the event** in the Sponsor Dashboard's event planner, and on the Administrator Dashboard's Events card **Cancel with this note** and, for an event of the program's own, **Cancel the event**.

= 1.123.1 =

* Sponsor Dashboard: when the event planner refuses a plan or a change for something the person who pressed can put right, a detail missing or not valid, a start outside the sponsorship term or one that has passed, fewer places than the people already on the event, another change to the company's events going through or a save that failed, the form comes back once with what that person typed, backslashes included, and the Change form's fold is drawn open. A value longer than its box allows is not kept: that box comes back empty.
* Administrator Dashboard: the Events card's plan and change of the program's own events come back the same way when refused for something the manager can put right, with the refused form's fold drawn open.
* The tiers line takes main's 1.122.3: on this line's Administrator Dashboard the sponsor applications, sponsor posts and Sponsor Collaboration Agreements cards count everything waiting, in the number beside each title and the words after it, and say under a list cut at fifty how many more are waiting.

= 1.123.0 =

* The tiers line takes the module screens of the main line, 1.118.0 to 1.122.2: the audience screens are tabs, their accounts WordPress list tables with search, views and sortable columns, and with invitations on every one but the Administrators'; the WPCredits Program screen opens on the Overview; the Institutions and Sponsors screens list their queues to be read in wp-admin, while the decisions on them are made on the Administrator Dashboard; and the double-press guard locks a pressed button in wp-admin as on the dashboards, on every form the guide names, the Sponsors screen's own forms among them.
* Sponsors module: on this line the Sponsors screen has eight tabs, Waiting for review, Sponsors, Accounts, Offers and codes, Interests, Reports, Agreements and, while the sponsor tiers are announced, Handbook listing; a sponsor's Edit form opens as a view of the Sponsors tab and a sponsor report's editor as a view of the Reports tab, and, while the sponsor tiers are announced, Waiting for review lists the sponsor events waiting for the program's OK beside the applications, posts and signed agreements, and the menu bubble counts them.
* Sponsors module: a sponsor added on the site is matched by its key everywhere in the accounts list, so the No account view ticks, creates and manages it like any other, and an account created whose sponsor record could not be marked says so.
* Administrator Dashboard and Overview: each card with a home in wp-admin links the tab that holds its items, the Administrator Dashboard's links to the Institutions and Sponsors screens name their card for screen readers, the Events card returns an event with "Return it with this note", as posts and agreements are returned, and the Overview's list of what waits for a decision reads the same tiles as the dashboard's strip, each with its count first.

= 1.122.38 =

* The welcome a new mentor is sent, which the mentor's invitation carries (Invitation: mentor in Tools > Emails), now lists the WordPress Credits Translation Track among the student courses, after the Design Track, with the course's page on learn.wordpress.org, so a mentor sees every course their mentees may be asked to take. The shipped text of the email has the new line, and the mentor's invitation holds one more public link than before: seven in all.
* An Invitation: mentor that an Administrator has already saved keeps its own text, since a saved edit is sent in place of the shipped text. It has no line for the Translation Track until the mentor coordinator adds one to the course list in that edit, copied from the shipped text of the email, and types the track's invitation link in where the edit holds the courses' private links. An email still on the shipped text is sent with the line from this release on. Nothing else in any email changed.

= 1.122.37 =

* In wp-admin, on Tools > Emails > Signature and footer, a note under the preview now says that the preview and Send me a test show the footer as an Administrator gets it, and lists what `{dashboard_link}` links to for each kind of person, with the page's address: students their Student Report Card, mentors their Mentor Report Card, institution members the Institution Dashboard, sponsor members the Sponsor Dashboard and Administrators the Administrator Dashboard (a page that is not published is left out). Somebody with no account, such as an applicant, gets no dashboard link, and its line is left out. The footer's test email says the same: it went to you, an Administrator, so its link is the Administrator Dashboard, and everybody else's emails link to their own page. What everybody else receives has not changed: the link in their footer was always their own page (WordPress/WPCredits#255).
* The footer has a new placeholder, `{site_link}`: the site's public address, its home page, the same for everyone. Add it to the footer on the same tab to give every email a link to the public site, for the many people the program writes to who cannot open a dashboard. Like the dashboard link, it is left out of an email that already names the home page. The footer as shipped is unchanged.
* For developers: `WPCPM_Mail_Templates::footer_placeholders()` holds `site_link`, filled with `WPCPM_Mail_Templates::site_link()` (`home_url( '/' )`) by `footer_values()`, while the footer uses it, and by `footer_examples()`; `add_footer()` leaves it out where the body names that address standing whole, with or without its last slash, and keeps it where the body names a page under it. `WPCPM_Mail_Templates::dashboard_pages()` returns each recipient type whose page is published, with `who`, `page` and `url`, which the tab's note and the footer's test list.

= 1.122.36 =

* In wp-admin, the tables of the Student Duplicate Finder (each student's rows on the list and on the confirmation, the Deleted rows log, and View copy) and of the Emails tool's Templates tab (one for each area) still scroll sideways when they are wider than the screen. The box each one scrolls in can now be reached with the Tab key: it shows wp-admin's own focus ring, in the admin color scheme's color, and the arrow keys scroll it. Before, the confirmation's tables and View copy's table could not be reached with Safari's keyboard at all, since they hold no link or checkbox, and neither could the Deleted rows log once its copies were erased; their hidden columns could only be scrolled into view with a mouse or a finger. The list's tables and the Templates tables could be reached only through the links and checkboxes inside them, and now each has a named stop of its own that the arrow keys scroll.
* A screen reader names each box by the words above its table: a student's name and email address in the Student Duplicate Finder, so no two boxes on a screen share a name, even for two students with the same name; "Deleted rows" for the log; "A deleted row" for a copy; and the area's heading on the Templates tab ("Mentor calls"). The boxes of the confirmation, the log, View copy and the Templates tab are regions. A student's box on the list is a group, so a list of many students does not fill the screen reader's list of landmarks. Nothing looks different, and each of these tables is one more stop for the Tab key, on a wide screen too.
* For developers: `WPCPM_Duplicate_Finder_Screen::scroll_open()` prints `<div class="wpcpm-duplicates__scroll" tabindex="0" role="region" aria-labelledby="...">` before each of the finder's four tables, with `role="group"` for a student's table on the list, and the Emails tool prints `<div class="wpcpm-emails__scroll" tabindex="0" role="region" aria-labelledby="wpcpm-emails-area-<area>">` around each Templates table, the area's `h2` carrying that id. On the finder's list a student's name carries `wpcpm-dup-<key>-name` (on the `h3`, or on a span inside a Ready student's checkbox label) and the address `wpcpm-dup-<key>-email`; the confirmation's student heading carries `wpcpm-dup-<key>-title`, and the log's and View copy's headings `wpcpm-dup-log-title` and `wpcpm-dup-copy-title`. The boxes' focus ring, `.wpcpm-duplicates__scroll:focus-visible` and `.wpcpm-emails__scroll:focus-visible`, copies core's `a:focus` ring from wp-admin/css/common.css: `border-radius: 2px; box-shadow: 0 0 0 var( --wp-admin-border-width-focus, 1.5px ) var( --wp-admin-theme-color, #3858e9 ); outline: 2px solid transparent`.

= 1.122.35 =

* On a phone or a window 782px wide or narrower, each table with column headers on the Administrator Dashboard (Offers running low, the two tables of Semester reports, Programs running, and Syncs and health) still scrolls sideways inside its card, and the box it scrolls in can now be reached with the Tab key: it shows a focus ring, and the arrow keys scroll it. A screen reader announces the box as a region named by the card's heading, with the heading above the table in Semester reports ("Semester reports To review"). Before, Safari's keyboard could not reach such a table when it held no link or button, so its hidden columns could only be scrolled into view with a mouse or a finger. On a wider screen nothing scrolls and nothing looks different, and each of these tables is one more stop for the Tab key.
* For developers: `WPCPM_Administrators_Cards` prints each `wpcpm-admin-table` inside `<div class="wpcpm-administrator__scroll" tabindex="0" role="region" aria-labelledby="...">` (`scroll_open()`), and administrator.css's rule under 782px (`display: block; overflow-x: auto; position: relative`) moves from the table to that box, so the table is a table again on a phone. A card's heading words carry the id `wpcpm-<card>-title` (`title_id()`), in a span inside the `h3`, and Semester reports' two subheadings carry `wpcpm-reports-review-title` and `wpcpm-reports-due-title`. The box's focus ring is `:where( .wpcpm-administrator__scroll:focus-visible )`, the card heading row's 2px ring, weightless so a theme's own ring wins.

= 1.122.34 =

* Send invite and Resend invite on ticked accounts leave out an account whose invitation was held when an application made it a mentor, and the notice says how many they left out: their invitation waits for an Administrator to confirm the account on the Mentors screen, where its own row sends it. When that is everybody the press would have sent to, the notice says so as the reason nothing went. Before, Resend invite said such an account's invitation was queued, and the queue then dropped it without a word, and Send invite said the account had been invited already.
* The Students, Institutions and Sponsors screens' Invitations cards say how many accounts they left out because their invitation is held, an account that also mentors (on the Students screen at the institution the list shows too), as the Mentors card does; with nobody else left they no longer say that every one has been invited.
* The Invitations card's button agrees with its count on the Students and Mentors screens: "Invite 1 student who has never been invited" (with the institution after "student" on a list narrowed to one) and "Invite 1 mentor who has never been invited", where it read "Invite 1 students who has never been invited"; the plurals read as before.
* Every sentence about a held invitation (the notice after The course is completed, the application's history and its invitation line under Activated) says to press Send invite or Resend invite on the account's row in the Mentors screen's Accounts tab, since an account never invited shows Send invite there. The question before The course is completed says what the press does: it makes or links the account, writes or reactivates the Airtable row, and queues the invitation with the welcome unless the account must be confirmed first or is an Administrator's, the applicant is a mentor all the same if Airtable refuses the row, and an applicant who is a mentor already is only filed as one.
* On the Institution Dashboard, a student whose invitation is held shows, in the Resend invitation button's place, that the program's Administrators send this invitation once they have confirmed the account belongs to the student, and a press from a page drawn before says the same and sends nothing, rather than that the invitation could not be sent. It takes none of the day's twenty.
* Write the Airtable row again on an application whose account no longer exists says so in a warning, not in the green notice.
* While Make mentors from applications is off, the Mentor Status Checker draws an application whose course shows as Waiting, with no Promote, since the row says it waits, and counts it apart from those awaiting promotion: the summary above the results and the tool's status line say how many wait for the switch, and Promote all eligible leaves them out and promotes Airtable's mentors as before. Once the switch is on, the same rows await promotion again, and no longer say they wait. An Airtable mentor's row keeps its Promote. An application that leaves Selected (course pending) between a run and Promote all eligible comes back as failed under the applicant's name, with the reason, rather than as "(unnamed)".
* `wp wpcredits mentor_airtable_row <reference>` says why the base's columns could not be read when they could not. `wp wpcredits mentor_airtable_row --check` says "The check row's create failed:" before a create that failed on its way to Airtable, which may still have reached the base, and keeps "Airtable refused the check row:" for a create Airtable answered.
* For developers: `WPCPM_Accounts_Table::queue_ticked()` reads `WPCPM_Mentor_Provision::USER_INVITE_HELD` through `WPCPM_Mail::is_held()` before it queues, answers the reason `held` or `left-out`, and carries how many it left out as `held`, which `selected_sentence()` words; the accounts screens' shared code has `held_back()`, which the Students and Mentors cards pass to `WPCPM_Mail::render_invite_card()`; `WPCPM_Institution_Resend` gains `OUT_HELD` (`invite-held`); `WPCPM_Mail::render_invite_card()` takes `button_args`, the values the button's own words take after the count, and its default button names people; `WPCPM_Mentor_Checker_Runner::waits_for_switch()` says whether a result row waits for Make mentors from applications, `note_of()` words a row's note from the switch as it is, and `summarize()` counts those rows as `waiting`; `WPCPM_Mentor_Activation::retry_airtable()` answers `gone`, which the queue flashes as `mapp-airtable-gone`; `WPCPM_Mentor_Airtable_Row::left_out_sentence()` takes `$reasons`, and `check_row()` answers `transport`.

= 1.122.33 =

* A selected applicant can become a mentor on this site: once Make mentors from applications is switched on, under Mentor applications on the Students and mentors tab of Settings (it is off until the launch), the daily Mentor Status Checker finding the mentors' course on their WordPress.org profile, or an Administrator pressing The course is completed on their application, makes or links their account as the mentors sync makes one, writes one row to the Airtable Mentors table (or sets the row that already holds them back to Active), and sends them one invitation that carries the welcome, except to an Administrator, and when the account is not yet confirmed as the person's (linked by WordPress.org username alone, or another account also answered for the applicant). An applicant who is a mentor already is filed as such, and nothing is sent.
* The invitation goes whatever Invitation emails says, since it carries the welcome. It is held, and the mentor is made all the same, in the two cases where the site cannot be sure whose address it would reach: the account was found by the applicant's WordPress.org username alone, which may be somebody else's, or the Mentors row that holds the applicant's address belongs to one account while another account also answered for the applicant. Activated says so and why, and an Administrator presses Resend invite on the Mentors screen's Accounts tab once the account is confirmed; until then the Mentors screen's invitations card leaves the account out of its count and its button, saying how many it left out, and the email queue passes it over. An Administrator who applied keeps their roles and is sent no invitation.
* The Institution Dashboard's Resend invitation, pressed by an institution's representative, sends nothing to such an account: the press says the invitation could not be sent, no place of the day's twenty is spent, and the hold stays for an Administrator to lift.
* If Airtable refuses the row, the mentor is made and invited all the same, and Write the Airtable row again waits on the application under Activated, a new view of the Waiting for review tab, where those rows come first and each says what became of the welcome since; the Mentors screen's Sync tab says how many are waiting, and the mentors sync leaves those mentors alone meanwhile.
* The Mentor Status Checker reads the applications selected on this site, newest first, and, until Stop checking mentors in Airtable is ticked on its screen, the Airtable mentors at its source status as before. It checks the site's applications without the Airtable connection, and its Slack message names the mentors made from applications.
* Invitation: mentor carries the welcome after its own lines: the two Start here posts, the four student courses, the private Slack channel, the discount codes, the mentor resource folder and the sign-off. The courses' invitation links and the folder's link are typed into the template in Tools > Emails; until then one bracketed line says where they go. A reply to it reaches the address under Contact address in emails.
* Before this release is deployed, two things are done on the site, since every invitation the mentor's template sends carries the welcome from the deploy on (an activation's, one sent from the Mentors screen, and one the mentors sync queues with Invitation emails on): the mentor coordinator edits Invitation: mentor in Tools > Emails, where the live editor shows the earlier text with no welcome, adding the welcome after the invitation's own lines, copied from the release's shipped text of that email (which shows it with one bracketed line where the private links go), types the private links in where that line stands, and saves, and checks that the edit just saved is the one in place and no other, older saved edit, since a saved edit is sent in place of the shipped text, welcome or none; and Contact address in emails is set, since the welcome asks mentors to reply.
* Send the acknowledgement, on an application in Waiting whose acknowledgement never went, sends it once, with the link that confirms the address, and two presses at one moment send it once. Withdraw leaves alone an application that another request is making a mentor at that moment.
* The feed at /wp-json/wpcpm/v1/mentor-applications counts each application once per figure in a month; one selected again in a later month counts in both.
* For developers: the mentors sync makes and links accounts through `WPCPM_Mentor_Provision`, which `WPCPM_Mentor_Activation` shares; `WPCPM_Mentor_Airtable_Row` finds a person's row by address and shapes a new one by each column's type from the base's schema; an activation, Withdraw and Send the acknowledgement hold the application through `WPCPM_Lock`; an invitation an activation held is marked with `WPCPM_Mentor_Provision::USER_INVITE_HELD`, which `WPCPM_Mail::never_invited()`, `queue_invites()` and `drain_queue()` pass over (`WPCPM_Mail::is_held()`; `held_back()` lists those left out) and `send_invite_now()` deletes once it has sent; `wp wpcredits mentor_airtable_row <reference>` prints the row an application would write and writes nothing.
* `wp wpcredits mentor_airtable_row --check --email=<address>` is for the launch only, run by hand before Make mentors from applications is switched on: it writes one synthetic row to the Airtable Mentors table, with the address given and a Status that neither the mentors sync nor the Mentor Status Checker reads, reads it back, deletes it, and says which columns the base kept. It may be run against the live base because it only ever deletes the row it just wrote. It ends in an error while a row may be left behind or while a column did not take what the site sends, and it changes nothing on the site.

= 1.122.32 =

* Two presses for one person at the same moment send one invitation, not two: Resend invite on a row of the Accounts tab of the Students, Mentors, Institutions and Sponsors screens, and the Resend invitation button on a student's card on the Institution Dashboard. The second press, made while the first is still sending, is refused and told what a press within the fifteen minutes is told, and on the Institution Dashboard it takes none of the day's twenty. Before, both could pass the fifteen minutes before either was recorded, and the second email canceled the link in the first. The invitations Send invite and Resend invite queue for ticked accounts pass over a person being sent one at that moment, as they pass over one invited in the last fifteen minutes.
* An invitation the mail host refuses no longer counts as sent, on every route: it does not start the fifteen minutes, so it can be sent again at once, and the accounts lists and the student card's line ("Invitation last sent") still show the last invitation that did go, or none. That invitation's link no longer works, though, since the refused attempt made a new one. Resend invite on a row now says so: "The site's mail host refused the invitation, so nothing was sent, and the link in any earlier invitation no longer works. Send it again once the site's email is working." The Institution Dashboard's button says "The invitation could not be sent, and the link in any earlier invitation no longer works. Try again in a few minutes; if it fails again, write to your program contact." Before, a refused email started the fifteen minutes, and Resend invite said the email had gone.
* The invitations card says how many of a finished run were not sent, where it counted every one as sent: "Finished: 238 invitations sent to students, 3 not sent." A run that sent every one reads as before.
* An invitation that went is no longer reported as not sent because another email, which another plugin sent while the invitation was on its way, could not be sent.
* For developers: `WPCPM_Lock` is a lock one request holds over a name, as one row of the options table written by three single statements and never through the options cache or `add_option()`: `take( $name, $ttl )` (an `INSERT IGNORE`, or an `UPDATE` matching only a row whose time has passed), `release( $name, $token )` (a `DELETE` matching the token exactly) and `until( $name )`. The row's value is the time the lock runs to, digits only, so the take-over's `CAST( option_value AS UNSIGNED )` never cuts it short in a strict SQL session, and it is the holder's token; `autoload` is off. The four `send_invite()` methods (`WPCPM_Students_Sync`, `WPCPM_Mentors_Sync`, `WPCPM_Institutions_Sync`, `WPCPM_Sponsor_Members`) and the queue (`WPCPM_Mail::drain_queue()`) send through `WPCPM_Mail::send_invite_now()`, which takes the account's lock (`wpcpm_invite_lock_` and the ID, ten minutes at most) before it asks `may_invite()` and lets it go in a `finally`; a request that finds the lock taken gets `wpcpm_invite_too_soon`, whose `wait` is the seconds the lock has left. `send_invite_now()` listens on `wp_mail_failed` around the send and counts a failure only when the recipients it names, read by `WPCPM_Mail_Capture::recipients()`, include the account's address, or when it names none; a refused send answers `wpcpm_invite_refused`, which `WPCPM_Mail::invite_outcome()` reads as `invite-mail-refused`, and writes no stamp. `WPCPM_Mail::invite_refused_message()` words the refusal for the Administrators and, with `member`, for an institution's members; `WPCPM_Mail::invite_failed_message()` words "The invitation could not be sent." once, for the other failures. `WPCPM_Mail::run()` gains `unsent`, the accounts a run passed over. Uninstalling removes any lock rows left. `WPCPM_Request::back()` is the way back the Institution Dashboard's resend, student and student form presses share: the referer, or the dashboard's page, or the site's home. bin/test-lock.php holds the lock to its contract against a stand-in for the three statements, two take-overs of one lock that ran out and a strict SQL session among them; bin/test-institution-resend.php plays two presses at the same moment, a lock a dead request left, a refused email and the press after it, another email failing during the send, the day's edge and a press with no referer, and its stand-in for `wp_nonce_field()` prints the two fields core prints.

= 1.122.31 =

* People can apply to mentor on this site, at /become-a-mentor/, with the eleven questions the Airtable form asks, in its order: full name, email, WordPress.org profile, country, whether they are a teacher at a participating institution, the languages they can mentor in, their contribution areas, the hours a week they can give, the compliance declaration, anything else, and the privacy policy. The form is off until Take mentor applications through the form on this site is switched on, under Mentor applications on the Students and mentors tab of Settings, and it is guarded as the sponsor form is. Each applicant sees a reference on the thank-you page and, unless the day's ceiling on acknowledgements has been reached or the email cannot be handed to the mail queue, is emailed an acknowledgement with a link that confirms their address, and the addresses under Who is mailed, or every Administrator, are told of each new application.
* The page the plugin makes at /become-a-mentor/ starts with the Airtable form's introduction, which is the page's to edit, and the Mentor Application Form block takes the thank-you sentence an applicant reads once the form is sent, in its Thank you panel; the shortcode takes it as thanks. Without one, the plugin's sentence is shown.
* The Mentors screen has a new first tab, Waiting for review, where each application is read whole and decided: Select, which sends the link set under Mentors' course invitation link, Ask for more information, Second opinion, Decline, Mark as spam, and Withdraw for a selected applicant. Under its five views, Recently decided lists the declined applications and those filed as spam, newest first: Select is offered on a declined one, for an applicant who appeals, and Put back in the queue returns one filed as spam to Waiting, sending the acknowledgement, with the link that confirms the address, to one that never had it. A decision that emails the applicant waits until they have confirmed their address. The screen opens on this tab while applications wait.
* Nothing is written to Airtable yet. A selected applicant waits under Selected (course pending), and lapses when the course has not shown after the days under Selected applications lapse after (days), 90 by default. Somebody who completes the course still becomes a mentor in Airtable, as before.
* The five emails are a new Mentor applications area of Tools > Emails, where their words can be edited. The four to the applicant start with the words the program's Airtable automations send.
* The Administrator Dashboard's strip has a Mentor applications waiting tile, which opens the tab, and the Overview lists the same count.
* Decided mentor applications are deleted after the days under Applications on the Advanced tab of Settings, as the other two forms' are: spam after 30 days, and declined, lapsed and held ones after a year, by default.
* A public feed at /wp-json/wpcpm/v1/mentor-applications gives, for each month since the first application, how many people applied, were selected, became mentors, were declined and lapsed, and how many applications are open and how many selected today, with nothing about any person. The feed is there for the Credits Monthly Report and the WPCredits Tracker to read in releases of their own.

= 1.122.30 =

* An institution can send a student's welcome invitation again from the Institution Dashboard. On a student's card, a student with no sign-in on record since the site began recording sign-ins (October 15, 2026) shows a line saying so, with when their last invitation was sent, or that none has been, and a Resend invitation button (Send invitation when none has). Every member of the student's own institution can press it, and so can an Administrator through the switcher. It sends the same invitation as Resend invite in wp-admin, with a new link that replaces the one before; one every fifteen minutes for each student and twenty a day for each institution. A press that sends nothing takes none of the day's twenty, an email the host refuses included, though a refused email still starts the fifteen minutes, since the new link made for it has replaced the old one. The institution's history records each send, with who pressed it.
* An institution now sees whether a sign-in is on record for each of its students since October 15, 2026, and nothing more: never when. A student with a sign-in on record shows no line and no button.

= 1.122.29 =

* A single-line answer box on the Student Report Card, such as Your Slack name, asks a phone for the plain keyboard. It asked for the web-address keyboard, which on iPhone has no space bar, because every single-line box shared its markup with the web-address boxes; those keep the web-address keyboard, since that is what their answer needs.
* Two formatting slips in the code, a keyed array on one line and a block comment with no empty line before it, are tidied so the standards check passes with no errors again. Nothing changes for a person.

= 1.122.28 =

* Five more places read a list of account IDs from WordPress the way the No students count did before 1.122.27, and now read it as that count does. WordPress can answer a request for account IDs with rows: its cache of user queries keeps one answer for a request for a list of IDs and a request for rows holding only the ID, whichever came first. Read as a number, a row is account 1, with one warning for each ("Object of class stdClass could not be converted to int"). A check of this site on 15 October 2026 found plain IDs in all five, so none of this is known to have happened here; it is what would have happened had rows arrived.
* The invitations card's button on the Students, Mentors, Institutions and Sponsors screens would have queued an invitation for account 1 alone.
* The mentors sync would never have marked a mentor who left the Mentors table inactive, cleared their student list or removed the Mentor role.
* The institutions sync would never have revoked the membership of an account whose institution left the active stages.
* On the Institutions screen's Sync tab, the count of tracked student accounts with no institution stamp would have counted the accounts the sync left without one on purpose.
* On the Security tab of Settings, the two-factor coverage would have read every account as account 1: each role's total would have been right, but the accounts covered, using an app, enforced and uncovered would have described that one account.

= 1.122.27 =

* The No students view on the Mentors screen's Accounts tab now counts only the mentors with no student. This site hands back a list of account IDs as rows, and since the view arrived in 1.122.14 its count had read every row as account 1, so it showed every Mentor account, and each load of the tab logged one warning for each mentor ("Object of class stdClass could not be converted to int"). The list the view shows was right; only its count was wrong.

= 1.122.26 =

* The site records when each account last signed in and when it last opened the site, the first signed-in page of the day. A sign-in that asks for a two-factor code counts once the code is accepted. Sign-ins from before this release are read once from what the site already held, the first time an Administrator opens wp-admin after the update.
* The Mentors screen has a new Engagement tab: every mentor's last visit and sign-in, students, schedule, notes, one-to-one calls and group sessions, sorted, searched and filtered, with views for the mentors to follow up with. It reads only. The Engagement and Accounts tabs share one list of hidden columns, so hiding a column on one tab shows every column again on the other (WordPress keeps one list per screen).
* The Administrator Dashboard has a Mentor engagement card after Programs running, with the same figures and a link to the tab.
* `wp wpcredits mentor_engagement` prints the figures (`--summary`) or one row per mentor, as a table, JSON or CSV, and writes nothing.

= 1.122.25 =

* Deactivating the plugin no longer drops the invitations still waiting to be sent: the queue is kept, and activating the plugin again, or the next visit to wp-admin by someone who manages the program, puts its sending back on the clock.
* The calendar file attached to a Mentor calls email keeps a person's name as written: a comma, a semicolon or a colon stays, and a double quote shows as an apostrophe; a control character or a Unicode line separator in a name becomes a space.
* The sponsors sync starts again on its own after a run that stopped halfway, for example on an Airtable error, instead of waiting for an Administrator to press Cancel or Read now.

= 1.122.24 =

* Outcome figures: the site counts the three figures the WordPress Credits impact dashboard publishes, the share of students who graduated rather than dropped out, the share of graduates who would recommend the program and the share who plan to keep contributing to WordPress, with the dashboard's own definitions, field IDs and rounding, and stores each with its counts and the time it was read. No page shows them yet; the theme reads them from `WPCPM_Outcome_Figures::published()`.
* They are read every Monday at 07:00 UTC, after the dashboard's weekly build. A run that finds the dashboard not built yet that Monday reads nothing and tries again each hour, and reads Airtable anyway at 12:00 UTC; a run that fails, or finds another read running, tries again each hour until 12:00 UTC, then the next Monday, and books that try before it reads, so a run stopped halfway still has its next one. A table setting left empty in Settings is told as such and not tried again each hour. The graduation share is rounded as the dashboard's page rounds it, and the two survey shares as its build does.
* A run stores nothing when a read fails, when a count is zero, or when a count fell by more than 10% or a share moved by more than 10 points from the figures stored; those stay as they were. The weekly read never stores the first figures: it holds them until a person has compared the counts with the dashboard's with `wp wpcredits outcome_figures --refresh --dry-run` and stored them with `wp wpcredits outcome_figures --refresh`, since the first set is what every later read is compared with. A run whose figures the site could not save is told as failed, never as stored, and an error's own sentence is kept to 300 characters. A figure over fewer than 30 answers or outcomes is not shown, and none is once the figures stored are more than 29 days old (`wpcpm_outcome_figures_min_sample`, `wpcpm_outcome_figures_max_age`, in days). Only counts are kept: no record ID, no name and no answer.
* The Overview's Syncs card and the Administrator Dashboard's Syncs and health card have a fifth row, Outcome figures: on the Overview its name opens the Connection tab of Settings, and on the dashboard its Open link does; its last run is when the figures stored were read, and the line under it on the Overview, or its last error on the dashboard, says why the last attempt was held or failed, that the site is not connected, which figure the homepage leaves out for having fewer than 30 answers or outcomes, that the homepage shows none because the figures stored are more than 29 days old, or that it waits for the dashboard's build, which it says only while the next try is booked. On the dashboard that line is a note and not always an error.
* WP-CLI: `wp wpcredits outcome_figures` shows the figures stored and the last attempt; `--refresh` reads them at once and stores what every guard passes, the first figures included; `--refresh --dry-run` reads at once too, prints the counts, with P the answers of Likely and N every answer to each survey question, and the name the base gives each field ID, and stores nothing, neither the figures nor the attempt, and books no later try; and `--refresh --accept` stores a read the guards held for a fall or a move once a person has checked it. A count of zero is never stored, with `--accept` or without: the command says so, and sends the person to `--refresh --dry-run` to check the base's names, since a zero usually means a renamed status or answer.
* For developers: `WPCPM_Airtable::fetch_page()` takes `by_id` to key a record's fields by field ID (`returnFieldsByFieldId`), and `fetch_schema()` gives each table's field names by ID as `ids`. Uninstalling removes the figures, the last attempt, the lock and both events.

= 1.122.23 =

* A sponsor's member can upload the signed Collaboration Agreement on the Sponsor Dashboard: a valid PDF was refused with "That file is not a PDF.", since the check of the file's name also asked whether the member may put a PDF in the media library, where a sponsor's member writing posts may put images alone. The media library still takes images alone from them.
* Every email prints a name as a person reads it: an institution's name as its application gave it ("Arts & Sciences", where the acknowledgement and the notice to the Administrators said "Arts &amp; Sciences", subject included), a company's name and an applicant's answers with a "<" in them, and every account's name, in an upload's, a return's and a revocation's "by", the claimant, the member, the inviter, a post's author, a Mentor calls email's mentor and student, and the name in a reply address. The subject of every email in WPCredits Program > Tools > Emails, Templates is plain text now, as an edited one's has been since 1.122.22, so a name reads as typed there too: a "<" in it no longer arrives as `&lt;` with the quote marks and "&" after it as entities, and a part of a name that looked like a tag is no longer taken out. A line break in a subject is still one space, and no subject can add a header. WordPress's Export Personal Data tool shows such a subject as text, a link in it included.
* A reply address keeps every character of the name it carries, and no quote marks of its own: a comma, a double quote, a backslash or a semicolon in a name was written as a space, a name stored with an "&" lost a character, and a name arrived in quote marks, as `"Ida Admin"`. Only a control character in a name is left out, and a name holding a comma too long for the one line a reply address takes, some 180 letters of Chinese or Japanese, is cut where the line ends.
* The warning that an offer's codes are running low says "1 code left" for one. `{codes_left}` is a counted phrase now, such as "3 codes", where it was a number: an edit of that email saved before, which says "{codes_left} codes left", reads "3 codes codes left" until it is edited again. Past a thousand, the count and the mark beside it are written alike, as the recipient's language writes a number, "4,999 codes left; it warns below 5,000" in English, where the mark was written "5000".
* With the Sponsor Dashboard's page not published, the same warning leaves out its line about the Offers card, which linked to nowhere.
* A Collaboration Agreement sent back or revoked by an Administrator whose account holds no name, or only spaces, says "by an Administrator", where it said "by ,"; a sponsor's says "An Administrator" for an account of spaces too.
* An invitation to an institution with nobody to name as its sender, the inviter's account gone or holding no name, is an email of its own, "Invitation to join an institution, with no sender named": it opens "You have been invited to see ..." where it opened " has invited you". An Administrator's edit of "Invitation to join an institution" does not carry over to it: it is edited on its own, and is sent as shipped until it is.
* An invitation to an institution, with its sender named or not, says that a reply reaches the person who sent it only while it carries their address to reply to (`{replies_reach}`): an inviter whose account holds a name and no address was promised a reply nobody could receive. Both invitations gain `{replies_reach}`, optional: an edit saved before, which lacks it, is still sent as edited.
* What a sponsor says on the Sponsor Dashboard it would like to support, and its request to sponsor a mentor, name the site in their subject as every other email does, where they said "[WordPress Credits]"; each gains an optional `{site_name}`, so an edit saved before, which lacks it, is still sent as edited.
* The notice to the Administrators of an upload the courtesy scan noticed something in says what it noticed in words, each with the PDF's own name in brackets, such as "an action that runs when the file is opened (/OpenAction)", and so do the Institutions screen's and the Sponsors screen's review of a signed agreement and the Administrator Dashboard's agreement cards. `{scan_flags}` carries those words, in an edit saved before as well, where it carried the PDF's own names alone.
* An edited email whose shipped body ends with a line break, as a Semester reports email's does, ends with one again after its signature and footer.
* For developers: `WPCPM_Pdf_Check::named_pdf()` asks WordPress's map with the allowed types narrowed to PDF for that one call (`only_pdf()`), and `WPCPM_Pdf_Check::in_words()` words the scan's notes, a blank name left out. `WPCPM_Mail_Templates::fill()` reads every value back once, as `WPCPM_Typed_Text::mail_text()` reads a typed text, so each builder hands its values over as stored, and `WPCPM_Mail::site_name()` gives the site's name as WordPress stores it, for a template to read back, where it read the name back itself. `text_of()` gives an edit the shipped body's ending, `WPCPM_Mail::hand_off()` marks the subject of every email the registry fills plain text, so the `wpcpm_mail` filter is handed `plain_subject` true for each, and `WPCPM_Mail::reply_to()` writes a name as it is, for the mailer to quote and encode, and one holding a comma or a "=?" as RFC 2047 encoded words, its line no longer than 998 characters. `WPCPM_Mail_Log::export()` escapes a logged subject. `WPCPM_Mail_Catalog` gains `institution-invite-no-sender`, which the `wpcpm_mail` filter is handed as `$context` for that invitation, where it was handed `institution-invite`. `bin/test-institutions-sponsors-text.php` and `bin/test-calls-reports-text.php` hold every email to its recording but for the changes each lists, and the cases 1.122.23 adds to a recording made from 1.122.22.

= 1.122.22 =

* WPCredits Program > Tools > Emails, Templates: the Institutions and the Sponsors emails can be edited too, so every email the plugin sends while it runs is now in the list, in five areas: Invitations, Mentor calls, Institutions, Semester reports and Sponsors. Each has who receives it, what sends it, its state, Send me a test and Restore the original. Their shipped text is word for word what they said before.
* Where one email said other words in one case than in another, each case is an email of its own: the acknowledgement of an institution's application with a call to book and without one, the notice of an uploaded agreement with the courtesy scan's notes and without, the revocation with a country contact named and without, and the acknowledgement of a sponsor application whose logo files were not kept. A Collaboration Agreement put back in force, logged as an acceptance until now, and a sponsor's request to sponsor a mentor, logged as its interest, have names of their own.
* Every link that carries a secret, an institution application's confirmation link and a colleague's invitation to an institution, is needed in its email and goes in the body, never in the subject. What an Administrator or a sponsor wrote, a question, a note or a sponsor's message, is needed where it is the email's point and goes in the body; so does a code's last four characters, and an applicant's own answers (an address, a website, a contact, a city). A returned post needs its title and its author's name, either of which can be empty. A rejection still carries none of the reason the Administrator wrote.
* An uploader with no name ("a member of your institution") and the day a membership ended are worded in the recipient's language, as the rest of their email always was, where they used the language of whoever pressed.
* The institution's agreement emails are named for the Collaboration Agreement in full in the Templates tab and the Log, such as "Collaboration Agreement accepted, to the institution", and the sponsor's five agreement emails say who receives them, such as "Collaboration Agreement accepted, to the sponsor".
* An edited subject goes out as the Administrator typed it, a "<" or an "&" in it included, as its preview and Send me a test show it. Until now a "<" in the edited subject of a Mentor calls or a Semester reports email reached its recipients written as `&lt;`, with an "&" or a quote mark after it written as an entity too; the invitations were never affected. An email sent with its shipped text goes out as before.
* For developers: the registry's areas gain includes/mail/templates/institutions.php and sponsors.php, each area's file read in a scope of its own (`WPCPM_Mail_Templates::area()`), and `WPCPM_Mail_Templates::mail()` hands a builder its email as the mail layer takes it. `WPCPM_Mail_Templates::sent_as_edited()` says whether an email goes out as an Administrator edited it, and the mail layer marks such an email's subject plain text, so the `wpcpm_mail` filter is handed it with `plain_subject` true. `WPCPM_Mail_Catalog` gains six ids, `institution-applied-no-call`, `agreement-landed-flagged`, `agreement-reinstated`, `agreement-revoked-no-contact`, `sponsor-applied-no-logo` and `sponsor-mentor-interest`, and the `wpcpm_mail` filter is handed them as `$context`, where it was handed `institution-applied`, `agreement-landed`, `agreement-accepted`, `agreement-revoked`, `sponsor-applied` and `sponsor-interest` for those emails. `WPCPM_Institution_Agreement::contact_line()` is `contact_of()`, the contact's facts alone. `bin/test-institutions-sponsors-text.php` holds every Institutions and Sponsors email to a recording made from 1.122.21 before the move.

= 1.122.21 =

* WPCredits Program > Tools > Emails, Templates: the Mentor calls and the Semester reports emails can be edited too, each with who receives it, what sends it, its state, Send me a test and Restore the original, as the invitations can. Their shipped text is word for word what they said before; the one line that changes is in the drafted and approved report emails, when the Institution Dashboard page is not published, which no longer leave a second blank line above the signature and footer.
* Mentor calls: where the mentor and the student are told different words, each now has an email of its own, named for whom it goes to (such as "Call booked, to the mentor" and "Call booked, to the student"), and a one-to-one call and a group session each have their own. A group session's cancellation and its reminder say the same words to the mentor and to every student, so each is one email. The mentor's confirmations of a call, a join and a series each have a second email for a mentor who has not set a meeting link yet. Every time stays on its recipient's own clock.
* Every email about a call needs its time, `{when}`, or a series its dates, `{session_dates}`, and a semester report its semester, `{semester}`; the mentor's confirmation sent with a meeting link needs `{meeting_place}`. A mentor's meeting link, `{meeting_place}`, and what a student or a mentor typed, `{topic}` and `{session_topic}`, go in the body, never in the subject, since a meeting link can carry the meeting's passcode and the Log keeps every subject.
* A mentor who is also a student is sent the emails written for the mentor (a booking, a join, a series, a move, a call's cancellation and its reminder) as a mentor: the Log reads them as one, and the signature and footer no longer adds the Student Report Card under a body that names the Mentor Report Card. A group session's cancellation and reminder, which use the same words for the mentor and the students, still treat an account that is both a mentor and a student as a student: the Log lists it as a student, and the footer gives the Student Report Card address.
* An edited subject made of placeholders alone that all come out empty is sent as the shipped subject, so the email still goes out.
* The Log names the rows the Mentor calls left before this version by the five names they were sent under then, which end "(until 1.122.21)", such as "Call booked (until 1.122.21)", for the 30 days it keeps them.
* For developers: the registry's areas gain includes/mail/templates/calls.php and reports.php, and `WPCPM_Mail_Templates::all()` is built once a request for each language. `WPCPM_Mail_Catalog` gains the nineteen Mentor calls ids; the five the area was sent under until this version, `call-booked` among them, stay, to name the rows they left, and nothing sends them now. The `wpcpm_mail` filter is handed the new ids as `$context`; a filter keyed on `call-booked` and the four others no longer matches. In `WPCPM_Mentor_Calls`, `mail_body()` is `calendar_text()`, the calendar file's description alone, and `series_mail_body()` is gone. `bin/test-calls-reports-text.php` holds every Mentor calls and Semester reports email to a recording made from 1.122.20 before the move.

= 1.122.20 =

* Every screen, email and guide now says Administrator where it said program manager, or just manager for the same people ("Nothing is waiting for an Administrator right now", "drafted by an Administrator"). That covers the Settings screen, the Tools, the Administrators screen, the Institution Dashboard, the Sponsor Dashboard, the notices, and the emails to students, mentors, institutions, sponsors and applicants ("An Administrator reads every application by hand", "Ask an Administrator"), and the student, mentor, Administrator and sponsor guides. Each sentence means what it meant.
* The guide for the people who run the program is now the Administrator guide, in its own title and in the link to it on the Settings screen. The page keeps its address, /program-manager-guide/, so links and bookmarks keep working.
* Tools > Need help?: the Administrator's link to the WordPress Credits section of the Make handbook is labeled WordPress Credits handbook, since it leads to the handbook and not to this site's guide.
* The Administrator Dashboard block's description in the block inserter, and the preview text in its editor, say Administrator too.
* The changelog below keeps the words of each release's day.
* For developers: `bin/test-admin-menu.php`, which already refuses "module" in any string passed to a translation function, also refuses "program manager" (any case) in those strings, in every guide section, in what this readme says before its changelog and in each block's title and description; only the plugin's name, WPCredits Program Manager, keeps the words. `bin/test-invitation-text.php` still holds the invitations to the 1.122.18 recording, and applies to it the one sentence this release words differently. Airtable field names, option keys, capability names and the guide's address are data, not words on a screen, and keep their names.

= 1.122.19 =

* WPCredits Program > Tools > Emails has three tabs: Templates, Signature and footer, and Log. The tool's own address opens Templates; every link to the Log keeps working.
* Templates: the plugin's emails as text an Administrator edits, grouped by area, each with who receives it, what sends it, its state (Shipped text, Edited, Edited and the shipped text has changed since, or an edit set aside, with why) and who edited it last and when. In this version they are the Invitations: the student's, the mentor's and the sponsor's, and the institution's two, for an institution whose Collaboration Agreement is not on file yet and for one whose agreement is on file. The shipped text is word for word what the invitations said before.
* The editor: a Subject and a Body, the email's placeholders with what each means and an example, and a preview filled with the examples. Save refuses, stores nothing and gives back what was typed, when a box is empty, a required placeholder is missing (every invitation needs its set-password link, in its body, never in the subject), a placeholder is not the email's, WordPress would remove part of the text, or the subject passes 200 characters or the body 10,000. Send me a test, beside Save, sends the email as it is saved, with "[Test]" before its subject, to the Administrator who pressed and to nobody else, and the Log marks it Test; pressed with typing not saved yet, it sends nothing and keeps the typing. Restore the original asks first, then drops the edit. An edit that an update no longer fits is set aside and the shipped text sent.
* Signature and footer: every email the plugin sends now ends with one block, after a line holding "-- ", which names the program, the recipient's dashboard (left out for somebody with no account, and for an email that names it already, as an invitation does) and, once it is set, the program's contact address. It is edited, tested and restored on its own tab, an empty one is not saved, and it is never added to WordPress's or the Two Factor plugin's emails.
* A new setting, Contact address in emails, at the top of the Signature and footer tab: the address the footer names for questions. It ships empty, and the footer leaves that sentence out until it is set.
* Settings > Mail: the four "Email me the ... invitation" buttons are gone; Send me a test on each template's editor takes their place. The Invitations section now says how many invitations are waiting and links the templates; Recent mail is unchanged.
* The email that returns a sponsor's post no longer signs off with its own line, since the footer now ends it, and says "An Administrator read your post" where it said "A program manager".
* Invitations: a "%" in the site's name, or in a subject an Administrator writes, no longer stops the invitation going out. WordPress reads the subject as a format a second time, and the "%" made that fail.
* The two application-declined emails, the institution's and the sponsor's, now say plainly that the application was read and not accepted, and that a new application later is welcome and is read on its own merits. The subjects are unchanged, and neither email ever carries the reason.
* For developers: `WPCPM_Mail_Templates` (includes/mail/class-wpcpm-mail-templates.php, with each area's emails in includes/mail/templates/) holds every editable email by its catalog id, and `render()`, `add_footer()` and `send_test()` are its doors; a placeholder marked `body_only`, as the set-password link is, goes in the body alone; the edits are kept in the `wpcpm_mail_templates` option, not autoloaded, and deleted on uninstall. `WPCPM_Mail_Catalog` gains `invite-institution-settled` and `footer-test`; the four `test-*` ids stay, to name the rows they left in the Log. `WPCPM_Mail::send()`'s builder may now return `test` and `footer_values`, and `WPCPM_Mail::take_test()` hands the test mark to the capture. `WPCPM_Tool::settings_url()` says where a tool's Settings section is. Gone: `WPCPM_Mail::handle_test()` and `WPCPM_Mail::ACTION_TEST`.

= 1.122.18 =

* WPCredits Program > Tools > Emails: a record of every email the site sends, kept for 30 days. Each row is one recipient of one email: when, to whom (with the person's name when the address belongs to an account), the recipient type, the area that sent it, which email it was, its subject, and whether WordPress handed it to the mail server, failed, or did not say. Search by address, name or subject, and filter by area, recipient type, status, email and time; the Email filter is one field to type into and pick from. It covers the plugin's emails, WordPress's own and the Two Factor plugin's sign-in codes, and never keeps an email's text, attachments or anything secret.
* Settings > Mail: Recent mail, which showed the last 25 of the emails the plugin had recorded, now points to the new log, and says how many emails failed in the last 30 days when any failed. The emails recorded before this version (up to a hundred) move into the log, with their addresses masked as they were kept, no subject and no recipient type; those older than 30 days are deleted with the rest.
* Administrator Dashboard, the site health card: the last email (its name, the masked address it went to, when it went and its status) and how many failed in the last day, each linked to the log. Until the log's table exists, the line says the email log is not ready yet.
* Privacy: WordPress's Export Personal Data and Erase Personal Data tools include a person's entries in the log. Uninstalling the plugin removes the log's table.
* For developers: `WPCPM_Mail_Log` (the table `{prefix}wpcpm_mail_log`, created on `init` and stamped in `wpcpm_mail_log_version`, booted from the plugin's bootstrap), `WPCPM_Mail_Capture` (the `wp_mail`, `pre_wp_mail`, `wp_mail_succeeded`, `wp_mail_failed`, `shutdown` and `wp_php_error_args` hooks) and `WPCPM_Mail_Catalog` (every email's name, area and audience). `WPCPM_Dashboards::render_combo()` draws the one field for a long list that the Viewing as switcher and the Email filter share. Gone from `WPCPM_Mail`: `log()`, `failures()`, `clear_log()`, `mail_succeeded()`, `mail_failed()` and the constants `LOG_OPTION` and `LOG_MAX`; the `wpcpm_mail_log` option goes with them, and the two outcome hooks are the capture's now; `WPCPM_Mail::take_context()` hands the email's id to the capture.

= 1.122.17 =

* Administrator Dashboard on a phone: a table that scrolls sideways inside its card keeps everything drawn in it inside it, including a label hidden for screen readers, such as the longer name of a button. Such a label would be laid out past the table's edge and widen the whole page, so the page would scroll sideways and zoom out, and a tap could land on the wrong control. No table on the dashboard holds such a label today, so nothing you see changes; the rule is in place before one does.
* The same holds for the Student Duplicate Finder's tables in wp-admin and for the answers in the **Need help?** panel.
* For developers: `bin/test-institution-panel.php` refuses a rule in `assets/css/` that lets a box scroll (any value of `overflow`, `overflow-x` or `overflow-y` set to `auto`, `scroll` or `overlay`) without a position in the same rule.

= 1.122.16 =

* Institution Dashboard, the roster's **Not yet in the Students table** list: a long email address breaks where the line ends, inside the card, instead of running past the edge of a phone's screen and letting the whole page scroll sideways.
* Sponsor posts, Return with a note: the note is counted as its box counts what was typed, as the sponsor application's and the Collaboration Agreement's notes have been since 1.122.13. A note the box took, up to 2,000 characters, is no longer refused because the text cleaner writes a character such as a tab entity longer than it was typed.
* Tools from our sponsors, on the Student Report Card, the Mentor Report Card and the Administrator Dashboard: a claimed code that is a long link breaks at the edge of its card instead of running out of it on a phone. A click still selects the whole code.
* WP-CLI: the help, the readme and the Administrators' guide name each command as WP-CLI registers it, `wp wpcredits sync_mentors`, `wp wpcredits check_mentors` and `wp wpcredits seed_tracks`; the help said `sync-mentors`, `check-mentors` and `seed-tracks`, which WP-CLI does not know. Older entries below keep the names they used.

= 1.122.15 =

* The **Viewing as** switchers are one field. On the Student Report Card, the Mentor Report Card, the Institution Dashboard and the Sponsor Dashboard, the separate box above the list, **Find a student**, **Find a mentor**, **Find an institution** or **Find a sponsor**, is gone. The field beside **Viewing as student**, **Viewing as mentor**, **Viewing as institution** or **Viewing as sponsor** shows the name being viewed, drops down its A to Z list on a click or Down, closes it again on a second click, and takes typing: the list narrows as you type to the names that hold what was typed, anywhere in the name and without regard to capitals or accents, with the first match highlighted, and the find sentence is the field's placeholder while it is empty. Up and Down move through the list and Home and End go to its ends; Enter or a click picks a name, and Escape, Tab or a click elsewhere puts back the name picked last. When nothing matches, the list says so in its own row. Picking a name opens nothing and Enter in the field never sends the form: **Show** opens the page, as before. Come back to a page with the browser's Back button and the field, and what **Show** opens, are the name that page is about, not the one picked before leaving it. The field is as wide as its longest name needs, in its own type and with room for its arrow, and never narrower than the list was, so it does not move while you type and the longest name fits where the page has the room; its list opens under it at that width, scrolls past about ten names and sits above the cards. Enter in the field while a name is being composed with an input method, as in Japanese or Chinese, picks nothing. It is built to the WAI-ARIA combobox pattern: a screen reader hears the highlighted name and how many names the list shows. Without JavaScript the sorted list works as before. With theme 1.24.14 the field takes the list's look; with an older theme it is drawn in the plugin's own.
* The guides. The Administrators' guide describes the switcher's one field.
* For developers: `WPCPM_Dashboards::render_switcher()` now draws, beside the select and hidden, `div.wpcpm-dashboard__switcher-combo` holding the field `input.wpcpm-dashboard__switcher-input` (ID `<id>-input`, role `combobox`), its listbox `ul.wpcpm-dashboard__switcher-list` (ID `<id>-list`) and the status line `span.wpcpm-dashboard__switcher-status`, and gives the label the ID `<id>-label`. Its `find` argument is the field's placeholder, and `.wpcpm-dashboard__switcher-find`, `.wpcpm-dashboard__switcher-none` and the search box are gone. `assets/js/switcher.js` fills the list with `li.wpcpm-dashboard__switcher-option` rows (ID `<id>-option-<n>`), marks the highlighted row `is-active`, with `aria-selected="true"`, and the picked one `is-current`, puts the row `li.wpcpm-dashboard__switcher-empty` in the list when nothing matches, and gives the field's block `is-open` while the list is open. The select stays in the form as the value Show sends, hidden while the field is shown, and carries `autocomplete="off"` so that a browser does not put it back on another name after Back; the script sets it on its `defaultSelected` option when it starts and when the page is shown again from the back-forward cache.

= 1.122.14 =

* Mentor Report Card: each student shows the hours they have logged. Opening a student shows an **Hours** row under **Program**: "12 of 150" against the course's target, or "7.5 h" on a track with no target, in the words the Institution Dashboard's roster uses, and "Not set" while nothing is logged. A paused or finished student, whose **Program** row names no course, shows the hours alone too. The target is that of the course the Program row names, and a track whose report form asks no Hours question has no Hours row, so the card never shows a gap nobody can fill. The count is the one the student's own box on the Student Report Card saves, read from the copies the syncs keep on this site, so the page asks the program records for nothing more. The student's report form, as their mentor or an Administrator reads it, now opens with **Total hours**, read only like the rest of it; the institution's copy is unchanged.
* A student waiting to graduate keeps their course. Pending graduation is a status on no track, so until now a student who reached it lost their course: the Student Report Card named none and had no **Open your course**; the report form fell back to the 150-hour course's questions, so a student on another course could neither see nor save some of their own, and a 50-hour student was asked questions that were not theirs; and the Institution Dashboard counted their hours against no target. Now the **Program** row of the Student Report Card, the Mentor Report Card and the Institution Dashboard's page for one student names the course they took, linked as for a student on it, with the **Pending graduation** badge beside it, and the Institution Dashboard's roster shows the course's badge before that one. The Student Report Card keeps **My course** with **Open your course** and the hours box; the report form keeps their course's questions and the answers they saved, and saves to the same columns, screenshots included; their hours count against their course's target on the Mentor Report Card and the roster; and the download of one student's details and course grades on the Institution Dashboard has their course's grade columns. Paused is unchanged.
* How the course is known. The students sync now keeps on each account the last course the student's record named, through Paused and Pending graduation, until the record names another. For a student already waiting to graduate when this version arrives, it reads the course once from their Feedback record, in a few requests at the end of a run, and never asks again once each has an answer; if the read is refused, the run's report says so and the next run asks again. Most students already waiting to graduate get their course back at the first students sync after the update; the rest, whose Feedback record names no course or who have no Feedback record, show Pending graduation alone, as before, with the 150-hour course's questions. A Feedback record may name the course a student started on, so one who changed course may be shown the first. A course this site runs no track for yet is named once a track for it is published.
* The **Viewing as** switchers are sorted and searchable. On the Student Report Card, the Mentor Report Card, the Institution Dashboard and the Sponsor Dashboard, the list from which an Administrator opens someone's page now runs A to Z without regard to capitals or accents, with numbers read as numbers (Student 2 before Student 10) and a space before any letter (Teo Polytechnic before Teodora School); the institutions and the sponsors were listed in the program records' order. A box above the list, **Find a student**, **Find a mentor**, **Find an institution** or **Find a sponsor**, narrows it as you type to the names that hold what was typed, anywhere in the name and again without regard to capitals or accents. The name chosen always stays in the list, a sentence says when nothing matches, Escape empties the box, and Enter in it sends nothing, so **Show** still decides. The box sits directly above the list, at its left edge and its width, and the list keeps that width while it narrows, so the box and **Show** stay where they are as you type. Without JavaScript the box is not shown and the sorted list works as before. The four switchers are now one form with one note, "Only Administrators see this control."; two of them said "program managers". With theme 1.24.12 the box takes the list's look.
* Institutions screen, **Sync and storage**, **Reconciliation**: the students whose Students row and Students Reports row carry different statuses are now named, under **Status disagreements on joined rows**, each with both statuses and both rows linked to Airtable, the first fifty by name and "and N more" for the rest; before, only their count was shown. The students sync keeps each one's name, the two statuses and the two record IDs for it, and no address, and only Administrators see the names. Until the first students sync after the update, the card says "The names arrive with the next students sync." in their place.
* The **Mentor accounts** list in wp-admin has a fourth view, **No students**, with its count: the mentors whose **Students** column shows 0, whether every student they had has finished or they never had one. The search, the sorts and the pages work in it, and when every mentor has a current student it says "Every mentor account has a current student."
* The accounts lists in wp-admin, for students, mentors, Administrators, institutions and sponsors, open at the list after a search, after the Student accounts list's institution filter and after its **Show all students**, rather than at the top of the screen, above the notices and the invitations card.
* Tools from our sponsors, on the Student Report Card, the Mentor Report Card and the Administrator Dashboard: a long link in an offer's text, such as a redemption link, breaks at the edge of the offer's card instead of running out of it on a phone.
* Sponsor logos: a logo uploaded on the Sponsor Dashboard or sent with a sponsor application has to be at least 300 pixels wide, as the help beside both says, and a narrower one is refused with a sentence naming the width needed. Before, 200 pixels was enough, though the application form's help already asked for 300. A logo already on the site is never refused for its width, and the sponsors sync still copies in a logo 200 pixels wide.
* The guides. *Signing in*, in all four guides, now walks through the code a sign-in may ask for: the emailed code, an authenticator app and how to set one up, recovery codes, and what to do when no code reaches you; the Administrators' guide now opens with it, as the other three do, and it is worded to hold for an Administrator too and says who besides you can open your page. The student and mentor guides say what Pending graduation means and where it shows, and the mentor guide describes the Hours row. The Administrators' guide describes the Viewing as switchers and their box, the No students view and the 300 pixel logo floor.
* For developers: `WPCPM_Program::hours_text( $hours, $status )` writes a count of hours as the cards print it ("12 of 150", "12 h", or '' when nothing is recorded), shared by the Mentor Report Card and the Institution Dashboard's roster. `WPCPM_Program::course_status( $status, $user_id )` answers the course a status stands for: the status itself on a track and, for Pending graduation, the course kept on the account while a track holds it, else ''. `WPCPM_Program::program_field( $status, $user_id )` is the Program row the three cards draw, and `WPCPM_Program::STATUS_PENDING` names the status. The students sync keeps the course in the user meta `wpcpm_student_course` (`WPCPM_Students_Sync::META_COURSE`), which uninstall removes, and seeds it once per account through `WPCPM_Student_Feedback::courses()`, `COURSE_SEED_BATCH` addresses a request and `COURSE_SEED_BATCHES` requests a run; `WPCPM_Student_Feedback::trusted_record()` is the Feedback row choice the surveys and the seed share. `WPCPM_Dashboards::compare_names( $a, $b )` is the name order the switchers' lists and the reconciliation's names share; the accounts lists in wp-admin keep their own. `WPCPM_Dashboards::render_switcher( $args )` draws every Viewing as switcher from `id`, `name`, `options`, `current`, `label`, `find` and `none`, and enqueues `assets/js/switcher.js` (handle `wpcpm-switcher`, `WPCPM_Dashboards::SWITCHER_SCRIPT`) only where it draws one. `WPCPM_Accounts_Table::LIST_ANCHOR` (`wpcpm-accounts-list`) is the accounts list card's id and its form's target, `view_clause()` is now protected, and `WPCPM_Mentors_Table::VIEW_NO_STUDENTS` is `no-students`. `WPCPM_Image_Upload::LOGO_MIN_WIDTH` (300) is the floor the two logo uploads ask `accept()` for with its new `min_width` rule, read through `min_width()`, which never goes below `MIN_WIDTH` (200). The reconciliation the students sync stores in `wpcpm_roster_counts` gains `status_disagreement_rows`, at most `WPCPM_Students_Sync::DISAGREEMENT_ROWS_MAX` (50) entries of `name`, `students_record`, `reports_record`, `students_status` and `reports_status`, beside the count.

= 1.122.13 =

* The four institution boxes 1.122.12 listed as not covered yet are covered now: on an institution application, the question sent with **Send this question** and the reason given with **Reject**; the note an institution agreement is returned with, given with **Return it with this note**; and *What you did about it* on an institution's request, for **Mark as handled** and **Decline** alike. When WordPress would remove part of what was typed, as 1.122.12 describes, nothing is sent, rejected, returned, marked as handled or declined, by the button pressed: a sentence names the box and what to change, and what was typed is still in the box. Before, what WordPress removed from them was lost without a word.
* Counted as typed, and refused rather than cut. The question and the reason on an institution application are each counted as they were typed and refused over 2,000 characters; before, both were cut at 2,000 characters in the form WordPress stores them in, without a word. The question's minimum, 10 characters, is counted as typed too, and the sentence for a question too short now says it: "The question has to be at least 10 characters". The note an institution agreement is returned with is counted as typed against its 20 to 2,000 characters; before, a "<" and the quote marks or ampersands after it counted as several characters each. *What you did about it* is refused over 2,000 characters as typed, and a note that fits is now kept whole on the request; before, it was cut at 2,000 characters in its stored form without a word. The line the audit log keeps for the request is written as before. As typed means each character as it was typed, as the box counts it, a line break as one and the white space at its ends left out: an entity written out by hand, such as `&lt;`, is its four characters.
* The same count on the sponsor side. The question to an applicant and the reason given with **Reject** on a sponsor application, and the note a Collaboration Agreement is returned with or taken out of force with, are now counted the same way. Since 1.122.12 they counted an entity written out by hand as the one character it stands for, and a reference written out after a "<", such as `&#9;`, as more characters than it was typed with, so `Type &lt;b&gt; for bold`, 23 characters in its box, was refused as too short for a note of at least 20.
* A box refused for being too short or too long now gives back what was typed as well, in each of these four places. On the Institutions screen, a question or a reason refused for its words or its length comes back on the opened application, where its box is, rather than on the queue.
* The question mailed to an applicant, and the note mailed when an institution agreement is returned or revoked, now read as they were typed; before, "Kids < 12" could arrive as "Kids &lt; 12". An entity written out by hand, such as `&amp;`, reaches the mail as the character it stands for.
* Administrator Dashboard: an institution agreement's outcome is told in the institution's words. The dashboard decides institutions' agreements and companies' side by side, and the two named their outcomes alike, so after **Accept it** or **Return it with this note** on an institution agreement, or a refusal, the notice could be the company's sentence, such as one saying everybody at the company had been emailed. Each agreement is now told in its own words.
* Links keep their percent codes. The Drive link recorded for an institution agreement the program already holds, for one institution or for all of them at once, keeps a "%" and the two characters after it as typed, such as the `%C3%B3` of an accented letter or the `%20` in a query; before, they were taken out of the link stored on the site and in the program records. The Track Builder reads a track's Learn course link the same way, so a course link that holds one, which the course-link rule does not accept, is now refused with the sentence that says what a course link must be, and stays in its box; before, the code was taken out without a word, which could leave a link to another course. WordPress still removes a `%0A` or a `%0D`, a line break written as a code, from any link.
* A saved line break no longer joins two words. A value saved with a line break inside it, as one written in the program records can be, such as "Free hosting" and "for students" on two lines, is now drawn with a space for each break in the company profile's one-line boxes (*Contact person*, *Your offer, in one line*, *Website* and *Link with more information*) and in an offer's *Title* on the Offers card, and a box saved as it was shown keeps the saved value exactly as it is, line break and all. Before, the box dropped the break, so a later save of the profile or of the offer could store "Free hostingfor students", even one that did not touch that box. An offer whose *Title* held such a break and also a "%" with two characters after it, as in "10%cashback", or a "<" and a ">" that WordPress reads as a tag once the break is gone, could also be refused on a save that left the title as it was, as if it had been edited; it no longer is.
* For developers: `WPCPM_Typed_Text` gains `box_form( $form, $record )`, the name a refused form of one box keeps its typing under (what the form does and its post's ID, as in `post-return:42`), and `keep_box( $form, $field, $typed, $limit )` and `kept_box( $form, $field )`, which keep that box's typing for its one redraw and hand it back once; the sponsor posts, the sponsor agreement and the sponsor application keep theirs through them now, with no change to what they keep. `loss_message()` gains two actions, `handle` and `decline`, whole sentences for **Mark as handled** and **Decline**. `WPCPM_Typed_Text::one_line( $value )` gives a stored value as a one-line box draws it, each line break a space, for the company profile and the Offers card's title. `WPCPM_Typed_Text::box_length( $typed )` counts a typing as its box counted it, each CR LF one character, the ends trimmed and every other character as typed, for a box whose typing has passed `cleaner_loses()`; the question, reason and note boxes named above count their limits with it, and `WPCPM_Institution_Request::settle()` takes the typing as an optional last argument, `$typed`, and counts its cut on it. `WPCPM_Sponsor_Agreement::DASHBOARD_PREFIX` (`sponsor-`) comes before each outcome a decision on a company's agreement leaves on the Administrator Dashboard, and the dashboard reads the company's sentences under it. Also new: the form names `TYPED_QUESTION` and `TYPED_REASON` on `WPCPM_Institutions` and `WPCPM_Sponsor_Application`, `TYPED_RETURN` on `WPCPM_Institution_Agreement`, `WPCPM_Sponsor_Agreement` and `WPCPM_Sponsor_Posts`, `TYPED_REVOKE` on `WPCPM_Sponsor_Agreement`, and `TYPED_NOTE` on `WPCPM_Institution_Request`; and `WPCPM_Institution_Agreement::kept_return_note( $post_id )`, the return note a refusal kept, for its form's one redraw.

= 1.122.12 =

* A save that would lose words is refused, and the typing stays. When WordPress would remove part of what a person typed, the save is now refused with a sentence that names the box, says that nothing was saved (or sent, returned, revoked or rejected, by the form's own button) and what to change, and what they typed is still in the box, except a code, which is never kept. Before, the save went through without those words, and nothing said so.
* What WordPress removes, and the plain way around it. A "<" with no space after it, when a ">" comes later in the text, is read as a tag and removed with the words between them: "Free for teams <10 seats -> sign up" would be saved as "Free for teams sign up". With a quote mark or an apostrophe between the "<" and the ">", everything from the "<" to the end can go: "Kids <12 don't pay > adults do. Ask us." would be saved as "Kids". A "%" followed by two characters that are digits or the letters a to f, in either case, is removed with them: "Get 10%cashback" would be saved as "Get 10shback". A space after the "<" or the "%" keeps every word ("Free for teams < 10 seats", "Get 10% cashback"), and so does writing "less than", as the sentence says.
* Where: the Offers card (an offer's title, *What you get* and *How to redeem it*); the *What else would you like to support?* card (*Anything else* and the events, where a message refused this way does not count toward the five a day); the company profile (*Contact person*, *Your offer, in one line*, *How students use it* and *Anything else you would like to share*); the note an Administrator returns a sponsor post or a Collaboration Agreement with; the note given with **Take it out of force**; and, on a sponsor application, the question to the applicant and the reason given with **Reject**.
* Not covered yet: on an institution application, the question sent with **Send this question** and the reason given with **Reject**; the note an institution agreement is returned with; and *What you did about it* on an institution's request. These keep the old behavior: what WordPress removes from them is still lost without a word, and the question and the reason are still cut at 2,000 characters as WordPress stores them.
* A box left as it was is never refused for text it already held. On the Offers card and the company profile, a box saved as it was shown is not checked and keeps its saved text exactly as it is, even when that text holds a "<" or a "%" like those above, as a text written straight into the program records can. Only what a person changes is checked. The one exception is 1.122.11's: a box holding an entity typed out inside another, such as `&amp;lt;`, shows it read one level, so saving that box unchanged counts as a change, and it is checked and saved as shown.
* The typing that comes back is shown once, only to the person who typed it, and only for ten minutes after the refusal. A text refused for its length now comes back in its box too, except a code, which is never kept. The other refusals, such as a missing title or a link that is not one, keep nothing, as before.
* Reject on a sponsor application: a reason over 2,000 characters, counted as typed, is refused, where before it was cut at 2,000 without a word. The Reject box on sponsor and institution applications alike now reads *Why, for the next Administrator who reads this*, and the notice after an institution application is rejected says its reason is where the next Administrator can read it.
* Sponsors screen: a question or a Reject reason refused for its words or its length comes back on the opened application, where its box is, rather than on the queue.
* Offers card: an offer whose saved title, text or instructions is longer than its box allows no longer refuses every save of that offer, since a box saved as it was shown is not measured. The first offer seeded from a sponsor's name takes the whole name as its title whenever the name fits the title's 120 characters as typed; before, a name with a "<" and quote marks could be seeded short, or ending in a stray `&quot`.
* Your company profile: a saved value with a space at its end, or a line break at its start, is left as it is by a save that does not change it; before, that save took the white space off and said the profile was saved. The *Website* and *Link with more information* keep every "%" and the two characters after it, such as the `%C3%B3` of an accented letter in an address or the `%20` in a query, whether typed or left as they were; before, any save of the profile took them out, even one that did not touch either link.
* Collaboration Agreement: the Drive link given with **Record it as on file** keeps every "%" and the two characters after it too; before, they were taken out of the link stored on the site and in the program records.
* For developers: `WPCPM_Typed_Text` gains `cleaner_loses( $raw, $kind )`, whether `sanitize_text_field()` (`line`) or `sanitize_textarea_field()` (`lines`) would take more than white space from a typing; `loss_message( $label, $action )`, the refusal sentence for a `save`, `send`, `return`, `revoke` or `reject`; and `keep()`, `kept()`, `forget()`, `kept_room()` and `kept_attr()`, which hold a refused form's typing in the person's flash for its one redraw, for `KEPT_FOR` (600 seconds); `keep()` first clears the person's kept typings older than that, through the new `WPCPM_Flash::sweep( $stale, $user_id )`, which clears unread every flash channel its test picks. `WPCPM_Request::posted_raw()` hands over a posted value unslashed and not cleaned, for the loss check and the redraw only. Also new: `WPCPM_Sponsor_Agreement::kept_revoke_note()`, `labels()` on `WPCPM_Sponsor_Offers` and `WPCPM_Sponsor_Interests`, `WPCPM_Sponsor_Interests::MAX_EVENTS_BOX`, and a third parameter of `WPCPM_Sponsor_Offers::clean()`, `$drawn`, the boxes posted back as they were drawn.

= 1.122.11 =

* Text typed on the sponsor screens keeps its words. Before, a member's offer title lost the words between a "<" and a ">" when it was first saved: "Ages 8 < 12 welcome, adults > 18 pay" was saved as "Ages 8 18 pay". And a "<" that opens no tag, as in "Ages 8 < 12" or "We <3 our team", with the quote marks and ampersands after it, was counted as several characters each, shown in some boxes and in the emails as `&lt;`, `&quot;` and `&amp;`, and could be taken out with the words after it when a box was saved again unchanged. In the places below a text is now counted as it was typed, shown in its box and its email as it was typed, and kept as it is when its box is saved again without a change, within the limits under *What this does not change* below. Nothing saved before this update is rewritten.
* Too long is refused rather than cut. A text over its limit in the places below is sent back with a sentence that says so, and nothing is saved or sent until it is shorter. Before, most were cut off at the limit without a word.
* Offers card: an offer's title, *What you get* and *How to redeem it*. When an offer is imported from the program records, its text and instructions are still cut to their limits if they are longer than their boxes allow, now never in the middle of a character.
* *What else would you like to support?* card: *Anything else* keeps its line breaks in the email to the program contact. Each event is counted as typed, up to 120 characters, and ten at most: an eleventh is refused with a sentence that says so, where before the events after the tenth were left out without a word. The events box says how many and how long.
* Your company profile: the *Contact person*, *Your offer, in one line*, *How students use it* and *Anything else you would like to share*. The last two keep their line breaks. A value over its limit that was written straight into the program records is left as it is by a save that does not change it; before, that save cut it.
* Return notes: the note an Administrator returns a sponsor post with, up to 2,000 characters, in a box that now stops there; and the note on a returned or revoked Collaboration Agreement, counted as typed between 20 and 2,000 characters.
* Emails, as typed: the email returning a sponsor post, its subject and the post's title included, so "Q&A" arrives as "Q&A"; the agreement emails with their notes; the low-stock and code-problem emails with the offer's title; the *What else would you like to support?* card's email to the program contact; and an Administrator's question to a sponsor applicant, which is also counted as typed, from 10 to 2,000 characters.
* Sponsor Dashboard: **Download as CSV** writes each offer's title as typed.
* What this does not change, on every save, an edit of a saved text included. A "<" followed by anything but white space, with a ">" before the next "<", is read as a tag and taken out with what lies between them: "We <3 our team > all" typed as such is saved as "We all". So a saved text that holds such a "<" loses the words up to any ">" typed later before the next "<": "Free for teams <10 seats", edited to add ", then -> sign up at our site", is saved as "Free for teams sign up at our site". A box can show a ">" after such a "<" as `&gt;`, kept so the words survive; typing ">" in its place takes them. When a quote mark or an apostrophe stands between the "<" and the ">", everything from the "<" to the end of the text can be taken: "Students <18 don't pay > adults pay full price. Ask us." is saved as "Students". A "%" followed by two hexadecimal digits is dropped: "Get 10%cashback on every plan" is saved as "Get 10shback on every plan". An entity typed out is shown and mailed as the character it stands for: "Use &lt;b&gt; for bold" shows in its box as "Use <b&gt; for bold" and is mailed as "Use <b> for bold". One typed out inside another, such as `&amp;lt;` written to show HTML, is read one level further each time the text is saved without a change. The program records in Airtable keep the text as the site stores it, so a "<" can show there as `&lt;`.
* For developers: `WPCPM_Typed_Text` (`includes/class-wpcpm-typed-text.php`) holds the rules these places share: `typed_length()`, `typed_text()`, `attr_text()`, `same_text()`, `same_lines()`, `drawn_limit()`, `mail_text()` and `insert_text()`. A `WPCPM_Mail` builder can mark its subject `plain_subject`: a "<" and an "&" in it then go out as they are, with CR and LF still stripped, and a `wpcpm_mail` filter sees the key.

= 1.122.10 =

* Sponsor Dashboard: **Download as CSV** can be pressed again for another copy. It used to stay grayed out, reading *Preparing*, until the page was reloaded.
* For developers: `forms.js` guards a form marked `data-wpcpm-once` from the one listener on the document that already asks the confirm questions, so a form a page inserts after it has loaded is locked at its first press, shows its busy word and is restored after Back like a form drawn with the page. No screen inserts such a form today. `triage.js` no longer looks for a "Last updated" paragraph that the Mentor Report Card does not print.

= 1.122.9 =

* Questions: in Safari before version 15.4, on a Mac, an iPhone or an iPad, **Record it**, under *Record an agreement the program already holds* on the Institution Dashboard, now asks its question when the form is sent with Enter. Clicking into one of its boxes and pressing Enter recorded the agreement without asking. Every other question listed under 1.122.6 already came up there and still does.
* Student Report Card: **Remove** under a screenshot asks first, because it takes the picture off this site and out of the program records. A No keeps it. Before, one press removed it. A second **Remove** pressed while the first is still on its way is dropped without a question; press it again once the page has come back.
* Institution Dashboard: an administrator who presses a button on a list that is already gone, or on a report removed meanwhile, now comes back to the institution they were viewing. Before, the page came back on the first institution with a representative. This holds for enrolling students (**Throw this list away**, **Create these student records** and **Continue**) and for the semester report (**Save the report**, **Check the students' answers again**, **Approve this report**, **Reopen for editing** and **Put this version back**). On the Institutions screen, **Ask the students** for a report removed meanwhile now opens the Institution Dashboard on that report's institution, as it does when the request goes out. A representative's own pages are unchanged.
* For developers: `php bin/test-forms-js.php` runs `forms.js` on a stand-in for the page when node is installed, and prints one skip line when it is not; `bin/test-submit-guard.php` fails for a file under `includes/` that prints a question on a page that does not load the script.

= 1.122.8 =

* Institution Dashboard: an administrator who presses a button on an institution's page now comes back to that institution. Before, the page came back on the first institution with a representative, with the message about the press on it, and the next press landed on a school nobody chose. This holds for the semester report (**Write the first draft**, **Save the report**, **Check the students' answers again**, **Approve this report**, **Reopen for editing**, **Put this version back**), for enrolling students (checking a list, creating the records, carrying on, throwing a list away), and for the representatives (removing one, and inviting, resending or canceling an invitation). A representative's own pages are unchanged.
* Enroll students: an administrator can check a list for any institution they are viewing. The form did not say which school it was for, so for every school but the first one with a representative the check was refused.

= 1.122.7 =

* Saved text keeps its backslashes. A backslash typed on the site, or held in Airtable, was taken out whenever the text was saved, so `C:\drafts` came back as `C:drafts` and two backslashes in a row as one. It now stays, in every place below. Nothing goes back over text already saved: what lost a backslash before this update stays as it was saved until it is typed again.
* Semester reports: the sections and the quote translations, also in a saved version, so a restored version brings them back as they were typed; and the students' quotes and the institution's name a report is made with, which also stops a regeneration from dropping the translation of a quote whose words had not changed. That holds for reports saved from this version on: a report stored before the update, whose quote had already lost a backslash, clears that quote's translation once more, at its first regeneration or consent re-read.
* Notes: a mentor's or an institution's note on a student and a note on a group session, a call's topic and a group session's, a mentor's availability note, the notes on a Collaboration Agreement and on a sponsor agreement, an institution request's closing note, a sponsor post's return note, the questions and reasons on an application, and the messages in the audit log.
* Forms: the answers to the institution and sponsor application forms, the name typed for a Collaboration Agreement, an offer's title, text and instructions, the quote in a student's permissions box, and the names and columns of a student import.
* From Airtable: the names, Slack names and other details the students and mentors syncs keep for the Student Report Card and the Mentor Report Card, a mentor's profile address, an institution's details on its members' accounts, a country's name and contact on an application, an agreement's template version, the names on every account the plugin creates, a sponsor's category name, and the title of a sponsor's logo in the Media Library. A track's history and its record of the columns it created keep the column names as they were typed.
* Toolbar: the **Dashboards** menu names the two pages *Student Report Card* and *Mentor Report Card* for everyone, administrators included, as the pages themselves are titled. The Students and Mentors screens name them the same way above their lists.

= 1.122.6 =

* Every question a destructive press asks first - Approve, Reject, Reject as spam and Delete for good on an application, a note's Delete, Remove on a person, Void on a claim or a code pool, Withdraw or Accept on an agreement - goes the one way the session buttons already went: a `data-wpcpm-confirm` sentence on the form or its button that `forms.js` asks with `window.confirm()`, in place of the inline `onsubmit` and `onclick` handlers the other forms carried. One reader, one escaping, and a test that keeps the forms on it. The Mentor Dashboard loads `forms.js` so a note's Delete asks there too.

= 1.122.5 =

* Mentor Status Checker: a mentor promoted while another Slack message was being sent goes in a message about a minute later, rather than with the next run or press, and the line under the buttons says how many still wait even after a message that went. The mentors waiting are read in one query with their values, past the object cache, so a stale cache cannot hide one, and uninstall forgets every waiting row and the retry.
* Mentor Status Checker: messages of 25 go a second apart, Slack's limit for an incoming webhook, and `wp wpcredits check-mentors` reports only a Slack message sent during its own run, or that mentors wait when its send could not go.
* Mentor Status Checker: a row under the Slack message's prefix that the plugin did not write is ignored unless it is named for the record it holds (otherwise the retry could post it every minute), a row missing a name reads as empty without a warning, and a send lock dated in the future no longer blocks every send.

= 1.122.4 =

* Mentor Status Checker: the automatic check runs every day instead of every week. A site that had the weekly run moves to the daily one by itself on its first request after the update, the next run within the hour; the two boxes now read *Run the check automatically once a day* and *Let the daily check also promote mentors*.
* Mentor Status Checker: a Slack message after every promotion. With a Slack incoming webhook saved in the tool's new **Slack webhook** setting, each action that promotes - a run, **Promote all eligible**, or **Promote** on one row - sends one message once it has finished, calling the channel and naming each mentor moved with a link to their WordPress.org profile and, where the profile shows one, their Slack name, and the channel to add them to (the new **Channel to add them to** setting). Only mentors whose status was actually written are named. A message Slack refuses is kept and sent with the next one, at the latest after the next daily check when it is on; a promotion never waits on Slack. Each Slack name is shown as code, so an address typed into a profile is not a link, and a long list goes in messages of 25. The webhook is shown masked and never sent to the browser, and only an address on hooks.slack.com/services/ is taken.

= 1.122.3 =

* Administrator Dashboard: the sponsor applications, sponsor posts and sponsor agreements cards, their tiles in the strip and their counts on the Overview count everything waiting, where they stopped at fifty, and give the number the Sponsors screen gives for the same queue: the applications in full at any size, the posts and the agreements up to 200, past which they read 200+ as their cards on the Sponsors screen do. A card that lists only the fifty oldest says under its list how many more are waiting.
* Track Builder: what was typed into a track's boxes or a question's, kept when a press is refused so that nothing has to be typed again, comes back with its backslashes, as does anything else a message carries across a redirect.
* Semester reports: when a save is refused because somebody saved the report first, the words handed back in the editor's boxes keep their backslashes.

= 1.122.2 =

* wp-admin menu: the tools listed under Tools are marked with a plain hyphen, not an en dash. WordPress prints a menu line's lone hyphen as an en dash, so the marker is now written in a form it leaves alone.
* Words: product names are written in full where a few sentences had them short: the institution welcome email and the Institutions screen's Semester reports tab name the Institution Dashboard, and the student welcome email and the notice that a group session moved name the Student Report Card.

= 1.122.1 =

* wp-admin screens: on the forms named here a press locks the button at once and the button says what it is doing, as on the dashboards, so a double press acts once: the decisions and the question on an opened application, on the Sponsors and Institutions screens; on the Sponsors screen, the offer and code forms, a sponsor's Attach account, Remove and posting switch, and the agreement forms; on the Institutions screen, the signed agreement's upload and withdrawal and the semester report buttons; the test invitations on Settings > Mail; and the Track Builder's Create the track and Make the copy. The Sponsors screen's sync buttons lock without changing their words. Every other form works as before, searching, filtering, a list's Apply and Screen Options among them.

= 1.122.0 =

* Sponsors module: the Sponsors screen is six tabs, Waiting for review, Sponsors, Accounts, Offers and codes, Interests, and Agreements; the queue lists sponsor applications, sponsor posts and signed agreements read-only, each with a link to decide it on the Administrator Dashboard, whose sponsor cards link back to the tab that holds each item; the accounts are a WordPress list table with search, the All, Invited, Never invited and No account views, sortable columns, a per-page screen option, invitations sent to the selected accounts or from a row's own link, which sponsor accounts did not have before, and accounts created for the selected Approved sponsors or from a row; each sponsor's accounts are attached and removed, and its posting switched, from the Accounts tab; the Overview's links open the tab that holds each queue.
* Administrator Dashboard: the sponsor agreement and sponsor post decisions use the same words as the institution side ("Accept it", "Return it with this note", "Reinstate"), accepting or reinstating a sponsor agreement there asks before it acts, and a link from wp-admin opens the item it names.
* Accounts screens: on WordPress 6.7 or later an action on the ticked rows runs only when Apply is pressed; a row's invitation link is signed for its own account.

= 1.121.0 =

* Institutions module: the Institutions screen is six tabs, Waiting for review, Pipeline, Accounts, Semester reports, Agreements, and Sync and storage; the queue lists applications, signed agreements and requests from institutions read-only, each with a link to decide it on the Administrator Dashboard, and an open application past the fifty oldest that the dashboard's card lists is decided where it is opened; the menu bubble counts the requests from institutions too; the accounts are a WordPress list table with search, the All, Invited, Never invited and No account views, sortable columns, a per-page screen option, invitations sent to the selected accounts or from a row's own link, and accounts created for the selected Confirmed institutions or from a row; each institution's members are added, re-added and removed from the Accounts tab; the Overview's links open the tab that holds each queue, and the Administrator Dashboard's four institution cards end with a link to the Institutions screen's tab that holds their items.
* Mail: an account holding more than one program role is stamped for each when its invitation goes out, so every audience's Never invited view agrees with the queue; on the Students and Mentors lists an account invited under another of its roles now reads as Invited, so a view's count and the invitations card's can change.

= 1.120.0 =

* Overview: the WPCredits Program screen now shows what is waiting for a decision, with a link to each queue and to the Administrator Dashboard, when each audience's sync last ran and runs next, whether each tool can run, and the way to Settings, in place of the cards that listed the audiences.

= 1.120.0 (tiers line) =

* Sponsors module: more of the groundwork for the coming change to the program's sponsorships, behind the same switch in Settings, still off: reminders before an online event, events the program plans itself, an upcoming-events section on the sponsors page, and a few safeguards behind the scenes. Theme 1.31.0 dresses the new section.

= 1.119.0 =

* Mentors and Administrators modules: the Mentors screen is two tabs, Accounts and Sync, its accounts a WordPress list table with search, the All, Invited and Never invited views, sortable columns, a per-page screen option, and invitations sent to the selected accounts or from a row's own link; the Administrators screen is two tabs, Accounts and Capabilities, its accounts the same kind of table.
* Track Builder: a track definition written by a newer version keeps its partners' narrative property, as it keeps the sponsors property since 1.116.3, so a site that returns to this version after an update still reads every track it published.
* Settings, the guide and the plugin's description call the people who manage the program Administrators, one name in place of two, and the Need help? tool's Who can ask choices follow. On a narrow screen an administrator's row keeps the Show more details toggle, and names with accents sort in their alphabetical place in the Mentors list's Students and Status sorts and in the Students list's Institution sort, the schools included.

= 1.119.0 (tiers line) =

* Administrators module: the Administrator Dashboard reads in three groups, what is waiting for a decision, what to watch, and the program's numbers; a card opens only when it needs a manager, a closed card says what it holds and offers the way to its wp-admin screen, and the At a glance strip shows only what needs attention, or says that nothing does. Theme 1.30.0 dresses it.

= 1.118.2 =

* Institution Dashboard: a finished student who never had an account is no longer a bare row. The sync creates no account for a student in a past status, and the closed card drew its badge and its mentor's name from the account alone, so a student who dropped out or graduated before an account existed showed dates and a portrait and nothing else while the opened card named the mentor and the hours. The closed row now badges "Graduate" or "Dropped out" off the Students row, which spells them the same way, and takes the mentor's name from the row when the account has none. A current student without a joined report record still gets no badge. The same change shipped as 1.117.7 on the older line; this release puts it on the current one.

= 1.118.1 =

* Institutions module: marking a student as graduated from the Institution Dashboard is switched off for now; marking a student as dropped out stays. Program managers record graduations in Airtable, as before.

= 1.118.0 =

* Students module: the Students screen is two tabs, Accounts and Sync. The accounts are a WordPress list table: search, the All, Invited and Never invited views, sortable columns, a per-page screen option, and invitations sent to the selected accounts in one press or from a row's own link.

= 1.118.0 (tiers line) =

* Sponsors module: the Sponsor Dashboard answers at a glance. Tiles under the company's details show the sponsorship's state and jump to the card that holds it; the cards sit in four groups in the order a sponsor works through them, open where they hold something live, and a closed card says what it holds and offers its next step; the program's updates and resources sit below the cards.

= 1.117.7 =

* Institution Dashboard: a finished student who never had an account is no longer a bare row. The sync creates no account for a student in a past status, and the closed card drew its badge and its mentor's name from the account alone, so a student who dropped out or graduated before an account existed showed dates and a portrait and nothing else while the opened card named the mentor and the hours. The closed row now badges "Graduate" or "Dropped out" off the Students row, which spells them the same way, and takes the mentor's name from the row when the account has none. A current student without a joined report record still gets no badge.

= 1.117.6 =

* Reconciliation card: a mentored student with no same-name Students Reports row is described truthfully. The sync reads report rows in the tracked statuses only, so "no row of this name" can also mean a row with a status it does not read; the sentence now says both, instead of claiming the automation has not created the record. Found on the live site the minute 1.117.5 was on it.

= 1.117.5 =

* The students sync names the mentored students whose report record the address join missed. Each is a Students row with a mentor and no Students Reports row under the same address, so since 1.117.4 the roster shows them as Current with no hours, and nothing said why. The sync now pairs each with a report row of the same name and records the outcome beside the reconciliation counts: a report row that matched no Students row (make the two addresses identical), a report row on the address of a second Students row filed elsewhere (one of the two is a duplicate), or no report row at all (the automation has not run). The reconciliation card on the Institutions screen counts them and lists each with links to the Airtable rows and the address to fix, and the run report on the Sync tab says how many. The pairing is a pointer for a program manager, never a join: no report is read into a school's roster on a name.

= 1.117.4 =

* Institution Dashboard: a student with a mentor on her Students row is Current even when the students sync found no Students Reports record under her address, and is Waiting for a mentor only with neither a mentor nor a report record. The two tables carry different addresses for some students, or the address sits on a second Students row filed under another institution, and the roster called them waiting while their own Student Report Card named their mentor (WordPress/WPCredits#222). The Administrators Dashboard's "Waiting for a mentor" count reads the same rule through one predicate, and its Mentors column counts an assigned mentor whose name the join never brought instead of printing 0 beside the student. The mentor cell says the report record "has not reached this page yet" rather than claiming it was never created, and the two group notes name both signals. From WordPress/WPCredits#226.

= 1.117.3 =

* The Administrators screen, the program managers a notification reaches, the mentor switcher with the call calendar behind it, and the student switcher each read every account instead of a first page (200, 200, 500 and 1000), the same change the Students and Mentors screens had in 1.117.1 and 1.117.2.

= 1.117.2 =

* Mentors screen: the Mentor accounts list shows every account instead of the first 500 by name, the same change the Students screen had in 1.117.1.

= 1.117.1 =

* Students screen: the Student accounts list shows every account instead of the first 500 by name, so an institution's list and the picker's counts stay complete once the site has more than 500 students.

= 1.117.1 (tiers line) =

* Sponsors module: the groundwork for the coming change to the program's sponsorships takes the fixes of a pre-launch check, behind the same switch in Settings, still off; the line now includes everything in 1.116.3.

= 1.117.0 =

* Settings: the screen is now seven tabs (Connection, Students and mentors, Institutions, Sponsors, Security, Mail, Advanced), each saved on its own; choices such as tables, statuses and reviewers are picked from lists instead of typed; help is one sentence with a Details fold; each tool keeps its settings on its own screen; every setting that could only be changed in code now has a control, the tables on the Connection tab and the rest under Advanced. The two dashboard blocks are titled Student Report Card and Mentor Report Card in the editor, the Invitation emails setting is relabeled, and menu paths in help texts are written with ">", as in WPCredits Program > Settings.

= 1.117.0 (tiers line) =

* Sponsors module: part of the groundwork for a coming change to the program's sponsorships, behind the same switch in Settings, still off. A sponsor will be able to plan an online event with the program from its dashboard, the program will approve it, and students, mentors and institutions will see it beside their calls and join; nothing of it shows until the program announces the change. Theme 1.28.0 dresses the form and the lists. The full entry for this release follows with the announcement.

= 1.116.4 =

* Tools from our sponsors: an offer you have claimed now shows only the offer and the day you claimed it, since your code sits under Your codes; Get my code sits beside More information; Report a problem with this code sits beside each code under Your codes. Theme 1.24.7 dresses the two rows.

= 1.116.3 =

* Tracks: a track definition written by a newer version of the plugin is read as before, instead of being set aside as unknown, so every track stays in place if the site returns to this version after an update.

= 1.116.2 =

* Every time range now reads "4:00 pm to 5:00 pm" on the dashboards and in mail. The hyphen the plugin printed between the two times was shown as a dash by WordPress's text formatting on the dashboard pages.

= 1.116.1 =

* Mentors and Students modules: pressing Join, Leave or Book a call on a page left open after the login lapsed now says "Please log in" instead of showing an empty page. The five form handlers that check the login first are hooked for signed-out requests as well, which is what lets WordPress reach them.

= 1.116.0 =

* **Track Builder: the four original tracks run from their definitions alone.** The hand-written report forms and the program map's rows for the 150-hour, 50-hour, Developer and Designer tracks are gone, along with the switch between a track's hand-written form and its definition, the refresh from the plugin and the "Runs from" column: every track is a definition now. The four original tracks keep their statuses and keys, which no other track can take, and cannot be deleted or unpublished; a fresh site seeds and publishes them at once. Nothing a student, a mentor or an institution sees changes.

= 1.115.1 =

* Sponsors module: the Sponsor Dashboard's header shows the badge from the Your badge card beside the company's details, once the coming change to the program's sponsorships is announced; nothing shows until then.

= 1.115.0 =

* Sponsors module: the last part of the groundwork for a coming change to the program's sponsorships, behind the same switch in Settings, still off. The program's site can now write a sponsor a yearly report of the program and of its own sponsorship, kept as a draft for a program manager to finish and attach a PDF to; sponsors see nothing of it until the program announces the change. Theme 1.27.0 dresses the card. The full entry for this release follows with the announcement.

= 1.114.0 =

* Sponsors module: the third part of the groundwork for a coming change to the program's sponsorships, behind the same switch in Settings, still off. A track on the Track Builder can name the companies that partner with it; the Student Report Card, the Tools section and the sponsors listing read that once the program announces the change. Theme 1.26.0 dresses the new line. The full entry for this release follows with the announcement.

= 1.113.0 =

* Sponsors module: the second part of the groundwork for a coming change to the program's sponsorships, behind the same switch in Settings, still off. A Sponsors block and a draft page for the program's sponsors, a badge a sponsor can put on its own site, a box on the Sponsors screen and one more question on the application form, none of them shown until the program announces the change. Theme 1.25.0 dresses them. The full entry for this release follows with the announcement.

= 1.112.0 =

* Sponsors module: groundwork for a coming change to the program's sponsorships, behind a switch in Settings that is off. Nothing changes for sponsors until the program announces it; program managers see three new fields on the Sponsors screen's Edit form and a new card on the Administrator Dashboard. The full entry for this release follows with the announcement.

= 1.111.0 =

* **The site is the record for sponsors.** Every sponsor is a private post on this site instead of a row read from Airtable: a sponsor already here keeps its old Airtable record ID as its key for ever, a sponsor added since gets one the site mints, and nothing about a sponsor's identity is read from or written to Airtable any more.
* **The Sponsors screen owns it.** Add a sponsor starts a record for a company that never applied; Edit holds its name, website, status, contacts, sponsorship shape, assigned program manager, sponsored mentors and private notes. Moving a sponsor's status away from Approved detaches its accounts when "When a sponsor is no longer Approved" says so, and a renamed sponsor's category follows the new name.
* **A program manager's booking link moves to their own profile.** Each keeps the link a sponsor sees on their own account, seeded once from the old Team Members record by matching email address.
* **The move onto the site runs itself.** The first request after the update turns every held sponsor row into a post, maps its manager, seeds a draft primary offer for a sponsor whose old row carried offer text but no offer yet, and shows a box on the Sponsors screen with its counts and a Run again button until every row is a post.
* **The sponsors sync is gone**, with its three-hour schedule and its six write-backs to Airtable (the profile save, the primary offer's mirrored fields, the logo, each expression of interest, the agreement columns and the Dashboard account flag); the two Airtable settings that named the Sponsors table and its name field go with it. Approving an application no longer creates a record in Airtable either: that record is the site's own now.
* **A public feed replaces the table for other tools.** GET /wp-json/wpcpm/v1/sponsors lists the Approved sponsors (name, slug, website, logo, mentors count, since) and applications received and approved by month for the last two years, cached for fifteen minutes and metered per address, with no contact data. The WPCredits Tracker and the Credits Monthly Report switch to reading it in their own releases.
* One thing stays manual, for the program team: retire the seven Airtable automations that answered the old interest form. The Airtable Sponsors table is left as it is and simply falls out of use. No theme change.

= 1.110.4 =

* Tools from our sponsors shows again for students. The section read a student's status under a key the students sync never writes, so no student counted as current and the section stayed hidden whatever the setting said; it now reads the key the sync writes. Mentors were never affected. The suites' stand-ins carry the sync's real shape from now on, so the mismatch cannot hide again.

= 1.110.3 =

* On the Student Report Card, a single-line answer box on a row of its own now runs the full width of the row, like the longer answers. It used to sit in a narrow column.

= 1.110.2 =

* The program manager guide's Track Builder section now shows its screens, drawn with sample data: the track list, a track's page, one question, the preview, History and the publish screen. No code changed.

= 1.110.1 =

* For developers: every test suite keeps its temporary files in a folder of its own and removes it when it ends, and a new checker, `php bin/check-temp-litter.php`, proves the battery leaves the temp directory as it found it.

= 1.110.0 =

* **The deep check fixes.** Every finding of the deep check of 22 and 23 September 2026, which read everything changed since 1.99.0, is closed but one: the two high ones shipped as 1.109.2, and Refresh from the plugin on a published built-in track waits for phase T5 of the Track Builder. The student, mentor and program manager guides say what changed.
* **A session blocks the whole of its time.** A group session or a call blocks every slot it overlaps, not only a slot starting when it starts: a sixty-minute session at 10:00 left 10:30 open for a one-to-one booking. A session planned or moved, or a series planned, onto a time the mentor has taken is refused, saying so.
* **A re-paired student leaves the old mentor's sessions.** Once both sides of a re-pairing agree, the students sync takes the student off the former mentor's upcoming group sessions, with a mail and a calendar file for each; until then each stays on their list with Leave, and its mentor can still note everybody on it. A program manager on a student's page is offered "Take them off the session", where the only button canceled the session for everybody.
* **A calendar follows every change to a session.** Every join, leave, move and cancellation raises the session's calendar version, so a leave or a cancellation after a move takes the session out of a calendar that kept it. Each press reads the session again under the mentor's lock, so a press no longer undoes one made a moment before. A session moved after its reminder is reminded again, and a program manager's move sends the mentor the invitation that moves it.
* **A session is worded as a session.** Its mails and calendar files no longer borrow a one-to-one call's words: the join mail names who joined, a cancellation offers nobody another booking, and each file is titled "Group session with" the mentor rather than with each student who joins. The mentor's Upcoming calls shows a session with its places rather than as "Unnamed student", a student's sessions leave their booked calls for the sessions list, and every button that takes anybody off a session asks first.
* **Currently mentoring keeps a live track's status.** A Settings page left open while a track was published no longer writes the old list back, which would have made the next students sync take the Student role from everybody on the track. A change that would take out a live track's status leaves the list as it was, saves the rest and names the track, and the Track Builder flags a live track whose status is missing.
* **Publishing a track.** A publish that would create columns in Airtable waits for the track's name, typed, which consents only to the columns the page listed. What goes live is the definition the preflight judged, where a question saved in another tab meanwhile went live without its column; a Students Reports table setting that is not the ID of a table in the base stops the preflight, where every question read as a column to create; and the track page reads the base again once columns are created.
* **Tracks and the Student Report Card.** A name, status or key another track holds is refused, drafts and the trash included, and deleting a draft deletes it alone, where one sharing a published track's key took that track's form with it. Only the Hours question goes in Total hours, and Hours nowhere else, since the card draws that group as the hours box. A track with no Learn course shows the hours box in a section of its own, My hours, as does a student on no track, who is drawn the 150-hour track's published form. Required checkboxes show their mark, and questions keep a matched lesson through a new Learn course.
* **The Track Builder's screens.** A background move the store refuses puts the row back and says why, a refused Save keeps emptied boxes empty, a new course link Learn cannot answer for is held back and stays in its box, Duplicate starts the copy with no Learn course and no hours target, and a built-in track its hand-written form runs no longer offers Unpublish the definition.
* **The Student Duplicate Finder.** A delete is refused while another runs, so two confirmations a moment apart no longer take a student's last row between them, and the confirmation lists exactly what the press deletes. A row whose work, answers, hours or notes changed since the scan is refused; an address typed with a space around it is found; a delete or a scan that cannot read the site's references to the rows stops; a retried delete keeps one copy and one log entry a row; and a copy whose delete Airtable never confirmed is erased at 30 days, its log line saying so.
* **Deleting the plugin works again.** Since 1.96.4 the uninstall stopped with a fatal error at its option sweep, so the plugin could not be deleted. It runs to its end now, and also removes the Track Builder's publish lock and copies of the base's schema and of Learn's courses, the Student Duplicate Finder's delete lock, canceled calls and the last bulk invite's counts.
* An oEmbed request for a post the public cannot view answers nothing, where on WordPress 6.5 to 6.7 a published track gave out its name and its publisher's, and the Track Builder's and the Student Duplicate Finder's post types are not embeddable. A team member's name, a live record ID and six real WordPress.org accounts are gone from the code, the readme, the suites and the documents.
* For developers: a suite runs the whole of `uninstall.php` as WordPress does, the builder suite presses every Track Builder handler without its capability, the publish suites catch a run that deletes a column or sends the wrong column type, and an undefined variable is an error in `bin/check-standards.sh`.

= 1.109.2 =

* A group session may be canceled by its mentor or a program manager only. The student who joined first was offered Cancel beside it under My mentor call, as if it were their own booking, and one press canceled the session for everybody on it; a student leaves a session from the sessions list instead.
* When a group session is canceled, each student's calendar file names that student and the mentor alone. It carried the first student's name and email address to every other student.

= 1.109.1 =

* The planning form's Sessions box is required, and open, only once a repeat rule is chosen, so a rule with no count is stopped in the browser rather than bounced into an emptied form. A More dates box holding something that is not a date is refused naming what it held. The cap's two notices and the count box's hint read the number from one place.
* Changing a session takes the two rules planning one takes: a start the clocks jump over is refused rather than saved an hour late, and the change goes through under the mentor's booking lock.
* A series calendar file describes each session as its own invitation would, so a session whose topic was changed apart keeps its own text, and a second message for the same session or series in one request gets a calendar file of its own rather than a path to nothing.

= 1.109.0 =

* A repeat rule on the planning form: every week, every two weeks, every four weeks or every month, with how many sessions in all, fills the dates of a series after the first one, up to sixteen in one go. Every month keeps the weekday and its place in the month, so a second Tuesday stays a second Tuesday. The dates go through the same rules as a list typed in by hand, all or nothing, and the boxes for odd dates stay.

= 1.108.1 =

* A group session that has already started no longer offers Join or Leave on a student's list, which the handlers refused anyway: the row says "This session has started." and its time reads how long ago it began rather than "in 20 mins". The row stays on the list for an hour after the start, as before, so a late student still finds the link.

= 1.108.0 =

* A mentor can plan a series of group sessions at once. The planning form takes up to eight more dates with the same time, length, places and topic, all or nothing: a date that has passed, a date given twice or a date the mentor already holds refuses the whole list and names the date. The lists show a series under one heading, each date as its own row.
* A student joins a whole series in one press. Join all takes every session of the series that still has a place, skips a full one and says so, and sends one email with one calendar file that holds every session as its own event, so importing it once plans them all. Joining or leaving a single session works as before, and a change or cancellation of one session reaches its own calendar entry.
* The notice after a press can name a date or a count: which date a series was refused on, how many sessions were planned, how many a student is on.

= 1.107.1 =

* A student may join every group session that has a place. Joining no longer counts against the number of upcoming calls a mentor lets one student hold, which is now a limit on one-to-one calls alone: with the default of one, a student who had joined a session could join no other and could not book a private call either. The availability form's note and the student and mentor guides say so.

= 1.107.0 =

* The Track Builder follows a Learn course. A track's Learn course link resolves to the course when the track is saved, and the track's page lists the course's lessons under the group that is their module, each naming the questions that report on it or offering "Add a question under this lesson", which places the new question after the lesson's last and gives it the lesson's title as its heading. A question's screen has a "Learn lesson" row: the course's lessons by module, or a number box when Learn cannot be read.
* New track takes a Learn course link, and the track's name is taken from the course when it is left empty. Choosing another course matches every question that carried a lesson against the new course's lessons by heading, and the notice names the questions matched and the ones that no longer point at a lesson.
* Learn is read through one client and the reading kept for a day; "Read the course again" on the track's page reads it afresh. The publish screen's warning about a course link that does not resolve comes from the same client.
* The track list, History and the publish log say when and who through one helper, with "by the site itself" for a save nobody signed in made, and the preview of a built-in draft that fell behind the plugin's own form says so instead of claiming to be what students see.
* wp wpcredits seed-tracks tries every seed, then exits non-zero naming the ones that failed.
* The program manager guide gains its Track Builder section.

= 1.106.1 =

* The invitation email no longer says "Of the two addresses above" about an email that, since WordPress 7.1, carries one address. It now says the link above sets the password and stops working after a day, names the username when WordPress does not print it, and prints the login page on a line of its own, which is also where a fresh link comes from once the first has expired.

= 1.106.0 =

* The Track Builder previews a track: its form as a student sees it, with empty answers and no student's record, drawn in wp-admin through the Student Report Card's own renderer and stylesheet. Nothing typed on a preview is kept.
* A track can be started from nothing. New track, above the list, asks for its name, its Airtable status and its key, and opens the empty track for its questions. A new track, and a duplicate, take the first chip color no track holds.
* Every track has a History: what publishing would change, each save against the one before it (the questions added, removed and moved, and which properties of which question changed), and the publish log, with who and when.
* A built-in track still running from its hand-written form reads "Live, from its hand-written form" on the track list rather than "Draft", says that its definition is not published yet and what publishing it does, and offers "Publish definition". Its publish screen says the same.
* A question locked by publishing keeps its stored control on its screen even after a refused control change, and its forked-from notice no longer promises a rename. A store refusal about one column names that column on the publish screen.

= 1.105.0 =

* The Track Builder edits a track's questions. Under a track's properties its questions are listed by group; each is edited on a screen of its own, moved up or down within its group, or removed, and a question is added to a group with its Airtable column, its words and its control.
* A question whose column another track also writes says so and names the track. Rewording keeps the column shared; changing its control or its choices gives this track a column of its own, named after the track, so the other tracks are not changed.
* A question that has been published keeps its column and its control, because the column in Airtable holds what students have written, in that shape. Its wording can still change; to ask it differently, remove it and add a new question.
* The line above the questions says how many columns publishing would create, from a reading of the base kept for fifteen minutes. The publish screen still reads the base afresh before anything is created.
* A track that was never published can be deleted from the track list. One that has been published is kept as the record of what was created in Airtable, and can only be unpublished.
* Publishing refuses a select question whose Airtable column does not offer every one of its choices, naming the missing ones, since Airtable's API cannot add a choice; and it refuses a track in the trash before reading the base.
* Unpublishing a track returns to its publish screen rather than to the list.

= 1.104.0 =

* A track is published from the Track Builder. Before anything happens the screen says what would: which columns Airtable is missing, which are ready, what the table would come to, and anything that would stop the publish, in the same words the editor uses.
* With a schema token configured, publishing creates the columns a track's questions name, one at a time, and a run stopped by Airtable carries on from where it left off when it is pressed again. Without one, the screen lists the columns for somebody to create by hand and waits for them.
* What the site cannot do is a checklist of three, each ticked by whoever did it and recorded with their name: the reports automation, the welcome email, and the two Status choices no token can add. Ticking the first is what lets an institution import offer the track.
* A live track can be checked against Airtable at any time, which catches a column renamed in the base before students write into nothing, and taken off the live site once nobody is on it.
* Publishing a built-in track no longer puts its status back into "Currently mentoring", so one taken out in Settings stays out.
* The track list counts the students on every track in one pass rather than one per row, and saving the settings compiles from the settings screen rather than from anything else that saves them.

= 1.103.0 =

* The Track Builder screen, under Modules: every program track with its state, how many students are on it, its Learn course, who published it last, and what the last compile left out and why. Nothing on this screen reaches students; publishing a track arrives in the next release.
* A track's properties are edited here, and a new track starts as a copy of one that exists, questions and all, with a name, a status and a key of its own. What the editor refuses is exactly what publishing would refuse, so the two screens can never disagree.
* A built-in track that its hand-written form still runs is read-only, shows how its definition compares with that form, and offers the switch in both directions while the two are identical. A built-in draft that a release has left behind refreshes itself from the seed the plugin ships, and can be refreshed from its row.
* Saving the program settings compiles the tracks again, so a status moved out of "Currently mentoring" reaches both the live site and the list at once.

= 1.102.2 =

* The guide builder turns a Markdown link in a section into a link. It had no link mark, so a section that wrote one printed it at the reader: the feedback section has shown a raw `[#123](https://github.com/WordPress/WPCredits/issues/123)` since it was written, and now shows the link. Only http and https addresses are accepted, and an address carrying whitespace, a quote or an angle bracket is left as text, because the address is the one place a section's prose reaches an HTML attribute.
* The Student Duplicate Finder's section now points at the separate page explaining how to stop duplicates being created in Airtable at all, which the finder does not do.

= 1.102.1 =

* The program manager guide's Student Duplicate Finder section is now a guide to running it rather than a description of it: why duplicates should be deleted from the finder and never by hand in Airtable, what a scan does, six steps for working through the list, a table of every reason a row is held back with what to do about each, what a press of Delete checks again, the 30-day copy and that there is no automatic restore, and the switch. No code changed.

= 1.102.0 =

* New module: the Student Duplicate Finder (WPCredits Program → Modules), from docs/specs/2026-09-11-student-duplicate-finder-design.md. It lists every student with more than one row in the Airtable tables Students, Students Reports and Feedback, proposes which rows to delete, and deletes the rows a program manager ticks and then confirms on a second page. It scans every three hours, 150 minutes into the cycle the syncs share, and on Scan now; a scan writes nothing to Airtable, and a failed one keeps the last list.
* Nothing is deleted until a manager turns on "Deleting duplicates" under Settings: the finder ships switched off. Before a delete it reads the rows from Airtable again and asks every question again, refuses a row the site points at, a row that changed since the scan and the last row an address has in a table, keeps a sealed copy of each row on the site, and deletes children first: Feedback, then Students Reports, then Students. A daily job erases the copies after 30 days; the log of what was deleted, by whom and when, stays, without names or addresses.
* The Administrator Dashboard gains a thirteenth tile, Duplicated students, and a small card linking to the finder. New underneath: `WPCPM_Airtable::delete_records()`, ten records a request, and `WPCPM_Request::posted_list()`.

= 1.101.1 =

* Invitations: nobody is sent a second set-your-password invitation within 15 minutes of the last one. Each invitation replaces the link in the one before it, and on 8 and 9 September 2026, while a class was signing in for the first time, one student was sent 17 invitations in two days and students opening an older email kept landing on "Your password reset link appears to be invalid". Resend invite on the Students and Mentors screens now refuses inside that window and says why, the invitation queue passes over anybody invited in it, and the notice after a resend says that only the newest email works.
* The invitation email says the same to the person reading it: each new invitation or password email replaces the link in the ones before it, so use the newest.

= 1.101.0 =

* Track Builder, phase T2a (docs/plans/2026-09-11-track-builder-t2a.md): the definitions the Track Builder screen of phase T2b will work on. Nothing changes on any page. The first request after the update puts the four built-in tracks into the Track Builder as drafts, from the seed definitions the plugin now ships in `includes/tracks/seeds/`, each held byte for byte to its hand-written form by `bin/test-track-definitions.php`; their PHP keeps running them.
* Publishing a track records its definition as published, and the live site compiles that copy, never the latest saved one, so an edit reaches students only once it is published. Every compile checks each published track again and leaves out one the rules now refuse, or one claiming a status or key another track holds; a new track can no longer take one of the four built-in statuses.
* The rules are stricter: a track's name may not be another track's name or status, nor its status another track's name, a column one capital or space away from a column the syncs own is refused, a whole number is refused as a column name however it is written, and lengths are counted in characters. `WPCPM_Student_Report_Form::fields()` now hands the Track Builder `builtin_fields()`, and the three alumni answers carry `hide_from_institution` in the PHP as well.
* New underneath, with no screen yet: publishing and unpublishing, the switch between a built-in track's PHP and its definition (allowed only while the two are identical), a log of both, and `wp wpcredits seed-tracks`. A built-in track cannot be edited while its PHP runs it. The uninstall also removes any Track Builder form the index lost track of.

= 1.100.0 =

* Groundwork for the Track Builder, the module that will let Program Administrators create and edit program tracks on the site (phase T1 of the design in docs/specs/2026-09-10-track-builder-design.md). Nothing changes on any page: while no track has been made on the site, every program map, form and card answers exactly as before. New underneath: the private `wpcpm_track` post type, whose definition is kept in revisions; the options the live site will read a published track from; and the rules a track's definition has to pass, every one of which accepts all 115 questions of the four existing Student Report Card forms.
* `WPCPM_Program::track()` is filtered (`wpcpm_program_tracks`), the program map now carries each track's Learn WordPress course ID (`course_ids()` and `course_id()`, filtered as `wpcpm_program_course_ids`), and it names its two states on no track (`states()`).
* The Administrator Dashboard's Programs running card and the Institutions Link control's automation guard now ask the program map for the tracks instead of keeping lists of their own, so a track added later reaches both without a change to either.

= 1.99.3 =

* Linking a Students row to an institution from the reconciliation card is refused when the row carries a mentor at `Designer Track`, as it already was for the other four statuses the Airtable automation `Add students to Students Reports and Feedback` watches: writing the institution onto such a row completes the automation's conditions and can create a second Students Reports row. The Designer Track shipped in 1.98.2 without joining that list, so until now those rows were guarded by the address check alone. The automation was read again on 10 September 2026 and watches five statuses; the suite checks all five.

= 1.99.2 =

* The Designer Track report form: the project lesson (the contribution team, the project summary and the second project, under the heading "Define and begin developing your contribution project") now sits where the Learn course places it, after the eight practical lessons and directly above "Your reflection posts", so the portfolio runs straight into the first practical lesson (the product owner, 8 September 2026). The same 49 fields.

= 1.99.1 =

* The Designer Track report form, two changes asked for on 8 September 2026. The lesson heading "Define and begin developing your contribution project" now opens over the contribution team list, so the team, the project summary and the second project all read as that lesson's questions. The alumni program section reads exactly as the Developer Track's: the meetings and discussions question opens it under the short "Alumni Program" heading, then how the student plans to keep contributing, the personal address and the mentoring opt-in follow, and the event link after them keeps its own heading. The set is 49 fields.

= 1.99.0 =
* **The deep check fixes.** The fifty findings of the 7 September 2026 deep check of 1.98.1 - one high, eight medium and forty-one low - are closed, and every fix ships with a check that fails on the code before it. With theme 1.24.3.
* **A sponsor member keeps nothing after a detach.** Removing a person from a sponsor now drops the posting capabilities last, so the role write can no longer put them back from a stale copy of the account, and a one-time repair on the first admin page after the update takes `edit_posts`, `delete_posts` and `upload_files` off the accounts an older detach left holding them. The history the detach leaves behind grants nothing on its own, and the Sponsor Dashboard no longer waves an account past the dashboard because it can write posts.
* **A manager acting for a sponsor writes to the sponsor the page shows.** The logo and the roster take the record the manager opened rather than the one the manager's own account is attached to, and Remove says so when the logo on the page came from Airtable and there is nothing here to remove.
* **Offer codes and claims.** A pasted list of codes is measured before it is read, so a paste too large to accept is refused instead of filling the pool; a paste refused on a new offer says the paste was refused and leaves no half-made offer behind, rather than reporting an offer created without codes. Claiming honors the Tools switches, so an offer switched off for an audience cannot be claimed by that audience through a link.
* **The agreement, the sync and the queue.** Withdrawing a Collaboration Agreement never writes an older status over the newer one the base already holds. The sponsors sync refuses a read that has lost records until a second run confirms the table really is smaller, and says so.
* **The application forms.** A second send from the same person moments after the first is held rather than filed as spam; the ceilings are keyed on the /64 for an IPv6 address, so a visitor cannot walk around them; a held row stores no uploaded file; and held rows are purged on the rejected window on both the sponsor and the institution form.
* **The institution agreement option and the Administrator Dashboard.** The agreement option never stores an empty Airtable status, which read as an open gate. The dashboard's decided lists are bounded, its Recently closed list is dated by when each request was closed and says so, and the arrows on a movable module belong to the modules the page actually draws, on the Institution Dashboard and the Student Report Card alike.
* **The front end.** A form's buttons are released when the reader comes back to the page with Back, focus stays on the module that was just moved, a move the site refused is put back where it was, and the Administrator Dashboard reads at the 14px floor with the contrast the other dashboards have. One table rule now dresses every dashboard.
* The seed fixture and the suites are synthetic throughout, so nothing on the public mirror carries a real record ID, name, address or organization: the list of what to replace is kept as hashes rather than as the names themselves, and the check reads the whole of `bin/` and `docs/`. `bin/check-spelling.php` refuses a root that is not a plugin tree instead of passing silently, `bin/check-standards.sh` exits 0 when it is clean, and `truncate_ip()` is byte-true for compressed and mapped addresses.
* A mentor who also works for a sponsor is sent to the Mentor Report Card at login again, instead of landing on the wp-admin dashboard because writing the sponsor's posts looked like editing the site. A file of codes with a blank line between each one is measured by its codes, not by its lines, so a full pool is accepted. Two moves refused in a row both put the page back, and focus returns to the arrow that was pressed.

= 1.98.3 =
* The Designer Track report form, four changes asked for on 8 September 2026: every course grade the base holds is on the form (the three WordPress User levels under "Complete one of the following courses" right after the required Beginner WordPress Designer mark, then the Beginner WordPress Developer and Intermediate Theme Developer marks under "Optional courses"); the project summary sits directly under the contribution team, before the practical lessons; the second contribution project follows it, as on the Developer Track form; and the two alumni program questions stand in their own section, under the Learn lesson's heading, between the meetings question and the event link, which now carries its own heading. The set is 48 fields.

= 1.98.2 =
* **The Designer Track, a fourth program.** The Airtable status `Designer Track` is a track the way the Developer Track is: its own chip on a Mentor Report Card, its own Learn course button, a 150-hour target and a report form of its own. The form follows the Learn course lesson by lesson - the onboarding grades and the portfolio, then the eight practical lessons each with its notes and its screenshots, then the contribution project, the reflection posts and the closing post. Students on the track are fetched from the first sync after the update, without anybody editing the status list by hand.
* **Two new controls on the report form.** A choice list, written to Airtable as the option's own name and cleared by choosing nothing; and a screenshot upload - PNG, JPEG or WebP up to 4 MB, twenty a day per student - kept in the Media Library and copied to Airtable, so the Student Report Card shows this site's copy rather than an Airtable attachment URL, which expires within hours. Choosing a new file replaces what is there and Remove deletes it from both places.
* **Every Airtable sync on a three-hour clock.** The mentors, institutions and sponsors syncs leave the daily schedule and join the students sync's recurrence, staggered half an hour, one hour, an hour and a half and two hours into a shared cycle so no two land in the same run of the scheduler. Each sync moves its own event on the first request after the update - a daily event is cleared and rescheduled - so nothing has to be deactivated and reactivated. The daily housekeeping jobs and the weekly Mentor Status Checker are unchanged.
* The Airtable fixture gains the track's twenty-one practical columns, so the fixture and reference checks know them; the students, settings and administrator guides are rewritten for the new cadence and the new track.

= 1.98.1 =
* **Clean-up.** The two application forms share one stash-and-redirect class. The Sponsors menu bubble is counted once a minute and forgets its count the moment a row changes. A dwell token has one shape (a token minted before 6 September 2026 is refused; every one of them expired that day). Recently decided is bounded by a decision-time index, backfilled once. The docs build escapes a section's text. The institution agreement retries a failed Airtable write nightly. A refused image store leaves no file behind. A dead phpcs annotation and a dead class are gone.

= 1.98.0 =
* **The Sponsors module, phase six: the guide and the queues.** Sponsors have a guide of their own, composed by the docs build as a fourth audience and published on the handbook beside the other three; the Sponsor Dashboard's guide button points at it.
* **Three cards on the Administrator Dashboard.** Offers running low lists every live pool under the threshold its sponsor set, emptiest first, linked to the sponsor's Offers and codes card. New interests lists what sponsors sent from their dashboards in the last thirty days, as they wrote it. Sponsors counts the Approved sponsors, how many hold an account, the offers live today and the claims since the semester began.
* **The whole application on the card.** Each item of the Sponsor applications card folds the answers, the logo files and the base matches under Read the application; the decisions stay where they were.
* **A twelfth tile and a fourth sync.** The needs-attention strip counts the pools running low, and the Syncs card lists the sponsors sync.

= 1.97.6 =
* Sponsor Dashboard: a live offer's state sentence reads "Live: shown on the site."

= 1.97.5 =
* Sponsor Dashboard: the state block of an open offer no longer wears the state chip's class, so it is a block and not a pill. With theme 1.23.23.

= 1.97.4 =
* Sponsor Dashboard: an open offer reads as text first: its details, then Edit this offer (which reveals the form and Save offer), then its state under a title of its own with one sentence on what the state means and the moves (Switch on, Pause, Resume, End this offer), then the codes. With theme 1.23.22.

= 1.97.3 =
* Sponsor Dashboard: inside an open offer, Add codes and Void unclaimed codes stand on one line too.

= 1.97.2 =
* Sponsor Dashboard: inside an open offer, Save offer, Pause and End this offer stand on one line, and the codes forms sit under a line of their own, 24px down. With theme 1.23.21.

= 1.97.1 =
* Sponsor Dashboard: the Offers and codes card is two columns. The new-offer form sits first, on the left; the offers sit on the right, each folded to its title and its counts, under "Active offers" and, for the ended and expired ones, under "Ended and expired offers". With theme 1.23.20.

= 1.97.0 =
* **The Sponsors module, phase five: the application form.** A company applies to sponsor the program on this site, at /sponsor-application/, with the Airtable form's eight questions in its order and wording, two optional logo files through the plugin's image handler, and the seven guards the institution form runs: a honeypot, a signed single-use dwell token, five submissions an hour per address, forty a day site-wide before the rest are held, consent as a precondition with the sentence, the policy and its version recorded, link counting, and a ceiling on acknowledgements. Off until "Applications from sponsors" is switched on. The applicant gets an acknowledgement with a reference; the managers get the facts and a link. Duplicates are flagged twice and never merged: another open application naming the company or the address, and a sponsor the index already holds under the name or the website.
* **Six decisions, on two screens.** The Sponsors screen lists the applications waiting, oldest first, opens one with its answers, its logo files, what was agreed to and what the base already holds, and offers Approve, Send this question (with the manager's address to reply to), Reject (a short acknowledgement with no reason), Reject as spam (silent), Put back in the queue and Delete for good; the Administrator Dashboard offers the same six on a Sponsor applications card and counts the queue in its strip. Approve creates the Airtable record with Status Approved and, in the same press, the account through the shipped provisioning path, the company's category, the logo record, the first offer in draft and the welcome through the invitation queue; when Airtable refuses, nothing else happens and pressing again starts clean.
* **Retention** reuses the three institution application settings; a spam or rejected application's logo files are deleted with it, an approved one's stay as the sponsor's logo.
* `WPCPM_Form_Guard` is the extraction: the seven checks both public forms now run, with its own suite; the institution form is rewired to it and its suite is unchanged. `WPCPM_Sponsors::provision_account()` is the account half of Create account, shared with the approval. The Sponsors menu entry now carries a bubble counting applications, agreements and posts waiting.
* **After go-live, one manual step:** change the form link on the handbook page by hand to the site's page at /sponsor-application/. Nothing else is by hand.

= 1.96.8 =
* Sponsor Dashboard: the Usage card draws the last twelve months as a bar chart above the table, one bar per offer and month, in place of the two lines of numbers; the numbers stay in the chart's label, in each bar's title and in the CSV. With theme 1.23.19.

= 1.96.7 =
* Sponsor Dashboard: the profile card is two columns, the company's details on the left and its logo on the right. With theme 1.23.16.

= 1.96.6 =
* Sponsor Dashboard: the profile and the logo are one card, "Your company profile and logo", the logo block under the profile form; a saved or removed logo lands back on that card. With theme 1.23.15.

= 1.96.5 =
* Institution Dashboard: the "Read from the program records" line closes the page under its own hairline, as the Student Report Card ends, instead of closing the roster. With theme 1.23.13.

= 1.96.4 =
* Institution Dashboard: the page under the header is three movable modules - Students, Semester report, Representatives and agreement - each with an eyebrow title and a sentence saying what it is for, and the same two arrows the Student Report Card has; the order is the institution's own, arranged by a representative or by a program manager viewing the page. The module order code is shared with the Student Report Card (`WPCPM_Module_Order`). With theme 1.23.10.

= 1.96.3 =
* Mentor Report Card: the ordering sentence sits under the "Currently mentoring" heading inside the same row, so the search beside them centers on that sentence, and the hairline above the row stays. With theme 1.23.3.

= 1.96.2 =
* Mentor Report Card: the student search sits in the "Currently mentoring" heading row, on the right, rather than in a band of its own above the groups. With theme 1.23.2.

= 1.96.1 =
* Administrator Dashboard: a Sponsor Collaboration Agreements card, after the sponsor posts, with every signed copy waiting for review (who uploaded it, when, its size, what the scan noticed, Download, Accept, Return with a note) and the agreements out of force with the way back; the needs-attention strip counts the documents to review. The same handlers as the wp-admin Sponsors screen, and a decision taken here lands back here. With theme 1.23.1.

= 1.96.0 =
* **The Sponsors module, phase four: logo and agreement.** A sponsor uploads its own logo, in color and optionally in white, on the Sponsor Dashboard. Every byte goes through the plugin's image handler (PNG, JPEG or WebP by content, at least 200 pixels wide, re-saved through WordPress's editor; SVG refused), five uploads a day per company, and the attachments' public URLs replace Airtable's `Logo` so the base shows what the site shows. Remove takes the logo out of the site and out of the program records in the same breath, and deletes nothing from the Media Library. An upload that PHP dropped for its size, or that did not finish, is told so.
* **The sponsor's Collaboration Agreement.** A private `wpcpm_sponsor_agr` post type with the Collaboration Agreement's shape and none of its gate: a sponsor's dashboard, offers and codes work with or without one. A signed PDF is checked for its name, its magic bytes, its type and a bounded stream scan before anything is stored, kept encrypted in the private store, and offered back only as an attachment under a name this site chose. A program manager accepts, returns with a note, revokes with a note, reinstates, or records an agreement the program already holds with a Drive link, from the Agreements card on the Sponsors screen; `Agreement Status`, `Agreement Accepted On` and `Agreement Document` are written in one PATCH each time, and when the site row cannot be written after the base was told, the manager is told exactly that. A withdrawn file is deleted the moment it is withdrawn, and a returned one by a daily run after `agreement_discard_days`, scheduled on every load and not only on activation, and never on a date the site cannot read; accepted, superseded and revoked ones are kept on uninstall and listed in the same mailed manifest as the institutions' files.
* `WPCPM_Pdf_Check` is the PDF scanner both agreement classes now run: the magic bytes, the `finfo` type, WordPress's name-and-type map, and the bounded inflate of every `FlateDecode` stream, with its own suite. The Collaboration Agreement keeps its published names as delegates and its suite is unchanged; its own discard run gained the same never-on-an-unreadable-date guard.
* With theme 1.23.0.

= 1.95.14 =
* Mentor Report Card: the program updates and announcements with the resources lead the page, above the mentor's calls, as they do on the Student Report Card. With theme 1.22.15.

= 1.95.13 =
* Student Report Card: the in-place move now saves. The script posted to the form's action property, which the hidden action field shadows, so the order was never kept; it reads the attribute.

= 1.95.12 =
* Student Report Card: the modules move in place, without a page load, and the order is the student's own - remembered for that student only, arranged by the student on their own card or by a program manager viewing it. Program updates and announcements with the resources come first until they are moved. Tools from our sponsors is a module of its own. The arrows fall back to a plain form without JavaScript.

= 1.95.11 =
* Student Report Card: the four blocks under the profile and mentor columns - My course, the report and feedback forms, My mentor call, and the program updates with the resources - are movable modules. A program manager moves one up or down with the two arrows at its top right, the way the block editor moves blocks, and every student sees the new order. Tools from our sponsors travel with the updates and resources. With theme 1.22.11.

= 1.95.10 =
* Sponsor Dashboard: each group says under its heading what its cards do; the descriptive first paragraph inside the Your profile, Offers and codes, Usage, Mentors looking for a sponsor and Posts cards is gone, and only the notes that belong to a state remain. With theme 1.22.10.

= 1.95.9 =
* Sponsor Dashboard: the group headings wear the eyebrow style of "Program updates and announcements" and "Resources" and sit inside their group, under its line. With theme 1.22.9.

= 1.95.8 =
* Sponsor Dashboard: the three groups of cards carry headings - "Your company", "What you offer", "Mentors" - so they read as groups. With theme 1.22.7.

= 1.95.7 =
* wp-admin for a sponsor's accounts: the category lists show their own category and its Sponsors parent alone (the editor's list, Quick Edit, the classic box), and the Posts screen loses the category filter, since every post there is theirs.

= 1.95.6 =
* Sponsor Dashboard: the cards in three groups - the sponsor itself (Your profile, People), what it offers (Offers and codes, Usage, What else would you like to support?, Posts), then its mentors (Your mentors, Mentors looking for a sponsor).

= 1.95.5 =
* Administrator Dashboard: a "Sponsor posts to review" card and its tile in the attention strip. Each pending sponsor post shows its company, its author and when it was submitted, with Preview, Publish and a folded "Return with a note" that says what it does (the post goes back to the sponsor's account as a draft and the note is mailed to its author). A decision taken there returns to the dashboard with its sentence. With theme 1.22.6.

= 1.95.4 =
* Sponsor Dashboard, Posts card: the list of posts takes the Updates list's shape and classes (a bold title, the state and date on one muted line under it, a hairline between), exactly like "Program updates and announcements" on the Student Report Card and the Mentor Report Card. The manager's Publish and Return controls are off the card: the sponsor's accounts submit, a program manager publishes from wp-admin, and the Administrator Dashboard's queue (a later phase) will carry Publish and Return with the note. With theme 1.22.5.

= 1.95.3 =
* Sponsor Dashboard, Posts card: shorter leads; the actions in one row; each post's title, state and date in one head line; a manager's decision is one row of Preview, Publish and a folded "Return with a note" whose form opens only when chosen, with the level hint under it. With theme 1.22.2.

= 1.95.2 =
* Sponsor Dashboard, Posts card: the way into wp-admin's Posts screen sits beside Write a post for a sponsor's accounts, and a program manager gets the same screen filtered to the sponsor's category. With theme 1.22.1.

= 1.95.1 =
* The author of a post reads it whatever its access level: a sponsor's accounts can open their own published guides, which sit at the Students and mentors level while the accounts hold the sponsor marker alone. Found on the live demonstration of 1.95.0.

= 1.95.0 =
* **The Sponsors module, phase three: sponsor posts.** A sponsor's accounts write posts in the site's editor with Contributor-level capabilities added per account (`edit_posts`, `delete_posts`, `upload_files`; never on the role, never `publish_posts`), switched per sponsor on the Sponsors screen and applied when an account is attached or detached. A member's post is pending, dated now, their own, in the Sponsors category and the company's child category, at the new "Students and mentors" access level, and stamped with the sponsor, whatever the editor said; the block editor's REST save is pinned the same way. Members see their own posts and media only, upload images only, and lose the access box, Comments and Tools. A program manager publishes from the editor or from the Posts card on the Sponsor Dashboard, or returns a post as a draft with a note that is kept on the post and mailed to the author.
* For a sponsor's accounts, every wp-admin query (the screens' own and admin-ajax's) lists their own posts and files only; oEmbed names the company and answers nothing for a gated post; publishing from the card stamps the publish moment on the post.
* Access levels: "Students and mentors", readable with either marker capability; the Updates column of the Student Report Card and the Mentor Report Card lists it.
* Tools from our sponsors: a sponsor's published guides are listed under its first offer, for readers the level admits. A sponsor post carries the company as its author and opens with a byline box; the author archive was already closed.
* Categories: "Sponsors" and one child per company, created on first use, renamed by the sync when the company is renamed in Airtable, kept on uninstall.
* With theme 1.22.0.

= 1.94.7 =
* Student Report Card: the sentence that opens a run of marks ("Complete one of the following courses", "Optional courses", "Your contribution team and project", "Your reflection posts") is a lesson sub-heading like "Enter your final grade, 0 to 100": capitals and the rule above, one treatment for every run.
* Mentor Report Card: the sentence saying how the student list is ordered sits above the list, under its heading, instead of after the list under a rule.
* Institution Dashboard: each student row carries the same 44px portrait the Mentor Report Card shows for that student; the People card shows the colleague-invite flow (invite a colleague by email, see and resend or cancel pending invitations) that the module already had, in place of the sentence saying it would ship later.
* Institution Dashboard: a student's portrait comes from their WordPress.org profile only, with no Gravatar fallback, because the page withholds the address the fallback is derived from.
* The Institutions screen's note about an institution's pending invitations now says where to find them: the institution's own dashboard, where they can be resent or canceled.
* With theme 1.21.0, the dashboard consistency pass of 6 September 2026: one button size on every dashboard, the Mentor Report Card's band, ordering note and past-students box aligned, the Administrator Dashboard's rows centered on their buttons, the Institution Dashboard's student rows laid out like the Mentor Report Card's.

= 1.94.6 =
* Student Report Card: every hint is tied to its control with an id and `aria-describedby`, the team list included. A mentor or a program manager reading a student's card now sees text rows - a label and a value, "Not filled in" for an empty answer, and links that open in a new tab - instead of disabled boxes, with the team tiles kept so the chosen teams still show. The marks stack their label over the box, with the heading above a run of marks stating the scale, "Enter your final grade, 0 to 100"; the card's last hairline divider is gone. The reflection posts are named "Your reflection posts", and on the Developer Track the team and project pair is named "Your contribution team and project". Whoever reads the card gets the line breaks of the final project report back, so a multi-paragraph write-up reads as it was written.
* Sponsor Dashboard, offers: the codes box and the file field on the offer form each carry their own hint under them, described to a screen reader; the fixed kind's note stays a plain note, not a description; and the Title field says "Required" in its label.
* Institution Dashboard: required fields on the import form and the application form say "Required" in their labels.
* The plugin's own stylesheets gain the `.wpcpm-field__required` mark and the `.wpcpm-field--read` rows.
* With theme 1.20.0, phases two and three of the type and color review of 5 September 2026.

= 1.94.5 =
* Student Report Card: the "My mentor" card looks as it did before 1.94.1 again. The Sponsor Dashboard's mentor tiles had reused the card's class name, and because every dashboard page loads every dashboard stylesheet, the tile rules reached the student's card. The tiles are their own block now (`wpcpm-mentor-tile`), and only the Sponsor Dashboard shows mentors that way. With theme 1.19.4.

= 1.94.4 =
* Form controls in the plugin's own stylesheets (the Institution Dashboard's student and import forms, the application form, the mentor notes box) take a control border at 3:1 against the page instead of the card hairline, the boundary WCAG 1.4.11 asks for. With theme 1.19.3, which does the same for the Sponsor Dashboard's and the Administrator Dashboard's controls.

= 1.94.3 =
* Student Report Card and Mentor Report Card: the sentence that opens a run of marks ("Complete one of the following courses", "Optional courses") is a heading printed above the run, not a note under it, and lesson sub-headings are headings for a screen reader too. Hints and notes in the plugin's own stylesheet are one step under the body size instead of two.
* Sponsor Dashboard: the number and date fields on the offer forms take the same width as the text fields.
* Writing: US English throughout the interface, as the WordPress writing style guide asks (program, color, canceled, enrollment), and `bin/check-standards.sh` now fails on the British spellings.
* With theme 1.19.2, phase one of the type and color review of 5 September 2026.

= 1.94.2 =
* Student Report Card and Mentor Report Card: the team icons on the tiles are 24px, half of 1.94.1's size, on the owner's request after seeing them on the page.

= 1.94.1 =
* Sponsor Dashboard: "Your mentors" and "Mentors looking for a sponsor" are two sections of mentor cards, the shape the Credits Program Mentors plugin gives the program's mentors: photo, name linked to the WordPress.org profile, how many students the mentor works with now and worked with before, and their expertise.
* Offers and codes: a pool's codes can be uploaded as a .txt or .csv file (one code per line, or the first column) as well as pasted, on the new-offer form and on the pool's own box, so a pool and its codes are one step. The kind of offer is two plain choices, and the form shows only the box that belongs to the kind chosen.
* Student Report Card and Mentor Report Card: the contribution teams are tiles across the full width of the Project section, the team icon three times its old size and the tick blue once chosen; the project questions follow under the list, full width.
* Administrator Dashboard: the page's own text takes the dashboards' inset and the note fields fit their column (with theme 1.19.1).

= 1.94.0 =
* **The Sponsors module, phase two: offers, codes and "Tools from our sponsors".** A sponsor publishes offers from the Sponsor Dashboard: a pool of one-time codes pasted in (all or nothing, refused by line number, encrypted at rest with the site key) or one shared code or link, with what you get, how to redeem it, a link, the audience (current students always; mentors and the program team when the sponsor says so), a low-stock threshold and an optional last day. The first offer is seeded from the base on provisioning (or from a button on the Sponsors screen) and mirrors its text, instructions and link back to the base on every save. Current students claim a code from a new "Tools from our sponsors" section on their own Student Report Card (mentors on theirs when the program switches it on; managers see every live offer on the Administrator Dashboard); a second press returns the same code, a code once given stays under "Your codes", and "Report a problem" tells the sponsor's program manager. The sponsor's Usage card counts claims by month and offer, with a CSV; the Sponsors screen lists who claimed, for support, with a Void button. Below the threshold, the sponsor and the manager are mailed once. Nobody is ever sent a code by mail, sponsors never see a name, and nothing about a claim reaches Airtable.
* `WPCPM_Secret`, extracted from the private files store: the site key, the seal and the unseal every store uses, plus a base64 form for options and a keyed fingerprint for finding duplicates without unsealing.
* Settings: the two Tools switches and the low-stock default. `forms.js` selects a claimed code on click.

= 1.93.2 =
* The Sponsor Dashboard takes the Institution Dashboard's spacing everywhere the two pages share a shape. Each card is now a section with the rule above it and the room the institution's cards have, and the disclosure inside it only folds; the switcher, the message under it, the program-contact block, the sub-headings, the list rows and the foot of the page carry the institution's values, copied value for value into the sponsor stylesheet. Theme 1.18.2 stops sizing those parts itself.

= 1.93.1 =
* The Sponsor Dashboard's identity block takes the Institution Dashboard's rules for the details beside the logo: the name at the size the institution's name has, the website a plain line, the facts a quiet line each. Theme 1.18.1 stops sizing them itself, so the two headers read as the same header.

= 1.93.0 =
* **The Sponsors module, phase one: accounts, sync and the Sponsor Dashboard.** A nightly sync reads the Team Members and Sponsors tables into an index and copies each Approved sponsor's logo into the Media Library (an Airtable attachment URL expires within hours). A program manager creates each sponsor's account one at a time from the Sponsors screen, from the contact address, with the welcome through the invitation queue; accounts are attached and removed there too, and the base's Dashboard account checkbox follows. Sponsors get a Sponsor Dashboard at /sponsor-dashboard/: logo, name, website, product type and contact; their contact at the program; a profile they can save back to Airtable through an allowlist with an audit row; their sponsored mentors with student counts and never a student's name; the mentors looking for a sponsor, with one press to say they would like to sponsor one; and a form to say what else they would like to support, which mails their program contact and appends a dated line to the base's Sponsorship interests column. One policy decides every sponsor action; every refusal of a member is metered, twenty a day.
* Extracted for both modules: `WPCPM_Refusal_Meter` (the institution roster's twenty-a-day lock) and `WPCPM_Image_Upload` (the one image handler: PNG, JPEG or WebP, re-saved through WordPress's editor, never SVG). The audit log gains a sponsor key. The welcome mail, the settings and the audience maps know sponsors. The mentors sync keeps a sponsorship index of every Active mentor.
* Five new Airtable columns on the Sponsors table: Agreement Status, Agreement Accepted On, Agreement Document, Sponsorship interests, Dashboard account.

= 1.92.0 =
* **The Administrator Dashboard.** A page for program managers at /administrator-dashboard/, gated to the administrator level, built like the other dashboards. It shows every queue with its count and its decisions: institution applications with the six decisions, Collaboration Agreements awaiting review with the reviewer's checklist, download, accept and return (and the returned and revoked ones, with Reinstate), semester reports to review, semesters due for drafting with Draft now, and approved reports this semester, open mentor requests with handle and decline, the programs running as a totals strip per track and one row per institution with students in progress, and the syncs' health with locked accounts, the private storage probe, the last mail and the invitation run. A strip of eight counts at the top links to the cards. Decisions made on the page come back to it; Draft now opens the new draft where the manager reads it, and a refused Draft now comes back; the wp-admin screens stay for settings, syncs and the rarer work.
* The Updates column and the guide button know the administrator audience; the toolbar's Dashboards menu lists the page for managers.
* Collaboration Agreements and mentor requests can be listed by state from code (`in_state()`, `closed_requests()`), and the decision forms carry the double-submit guard everywhere they are drawn.

= 1.91.2 =
* **A vetted person's account is created even when the host's signup spam check would refuse the address.** On WordPress.com every new account passes through the platform's bkismet signup check, which answers "block" for some addresses, and WordPress reported that as "Not enough data to create this user." - so a mentor synced from Airtable on 4 September had no account, the sync notice named no cause, and Add New User in wp-admin failed the same way. Every account this plugin creates was vetted by a person first - a mentor or student from Airtable, an institution account from an approved application, a manager's import or invitation - and none is a self-signup, so all of them are now created through one helper that switches that check off for the length of the insert and no longer. A new test suite reproduces the host's refusal and refuses any account path in the plugin that does not go through the helper.

= 1.91.1 =
* A semester report stays on the Institution Dashboard and the manager's index when a sync re-dates or removes the roster rows it was written from; the card reads the reports themselves rather than the roster.
* The Institutions screen lists every draft, however old, and caps only the approved list at the sixty most recently edited.
* A member following a link to a report that is still being prepared lands on an open card.
* Test suites: the report suite's policy stand-in now refuses a member the edit action, as the real policy does; three assertions that could not fail were replaced.

= 1.91.0 =
* **The semester report is drafted by the site and approved by a program manager; the institution reads it.** A daily job drafts a report for every institution semester that has ended (after a grace of 45 days when students are still in progress, and never for a semester that ended before this release was installed), and tells the program managers. A manager can also press Draft now on the Institutions screen for any institution and semester. Managers edit the report on the Institution Dashboard as before and press Approve; only then does the institution see it, as a read-only document with a Download PDF button, and its accounts are mailed. Reopening takes it back to a draft and out of the institution's view. Institutions can no longer generate or edit reports (design of 4 September 2026).
* The two states are draft and approved. Reports marked final by the earlier flow read as approved after the upgrade, approved by nobody in particular. Approval is refused while the students' consent answers cannot be read, because a report that cannot be drawn in full must not be published.
* The Institutions screen's Semester reports card lists drafts first, says whether the site or a manager drafted each report, lists the semesters due for drafting with a Draft now button each, and keeps a log of drafts, approvals and reopenings.
* Three settings: whether the job runs, the grace, and who hears of a draft (empty means every program manager).

= 1.90.0 =
* **Every finding of the 3 September deep check is fixed, each with a test that fails without the fix.** Forty-one findings across seven review lenses, independently refuted before they were accepted; the release is those fixes and nothing else. The high and the eight mediums first.
* **Author archives no longer name the program's people.** WordPress answered `?author=N` with a 200 and the account's display name for every existing account, and for anyone who had authored a published record of any type it redirected to `/author/<login>/` as well. The syncs set display names to real names, and the plugin stored calls, notes and audit rows as published with the person as author, so a logged-out visitor could walk the IDs and read the program's students, mentors and university staff. Author archives are now a 404 for anyone without the manage capability, sent before the redirect can fire; the users sitemap is gone and the users REST route is refused to the same people (a signed-in person may still read their own record); and calls, notes and audit rows are private posts, with the rows written before this release flipped once on upgrade. Real content (the dashboard pages, the Updates posts) is untouched.
* **Gated posts no longer appear in listings, feeds and search to people who may not read them.** The content-access filter returned early on any query with no post type set, which is the main query on the blog index, the Updates category, every feed and front-end search; the welcome post gated to institutions was on a logged-out search page. An unset post type is gated now, and the two feed hooks that never passed through the content filter are taken as well.
* **A plus sign in a student's address reaches Airtable as itself.** The formula went into the request URL unencoded and the HTTP layer left `+`, `&` and `=` alone, so `anna+wp@example.org` reached Airtable as `anna wp@example.org` and matched nobody: the roster refused a real student, the semester report withheld them, the import could create a duplicate, all without a word. Every value in an Airtable request URL is percent-encoded now.
* **A running sync no longer overwrites what a school or a manager did during it.** The roster index used to be rewritten wholesale at the end of every run from rows read at its start, so a graduate press, an edit or an imported student landing in between vanished until the next run three hours later, and the roster claimed to be fresher than before. Rows written on this site now carry the time of the write, and the run keeps any row touched since it read the table.
* **An account follows the report record that governs it, not the first one that arrived.** Twenty-three students have two Students Reports rows for one address. The account was bound forever to whichever row Airtable returned first, so a re-enrolled student whose old row said Dropped out stayed inactive with no mentor while the active row was reported as a conflict on every run. When the stamped row is past, or is no longer among the tracked records, and another row for the address is active, the account follows the active row; two active rows prefer the most recently created; every move is written into the run report.
* **A newly approved institution can act on its own imported students at once.** Inserting a student into a roster the last sync wrote no counts for left the row visible but unplaceable, so edits and status changes were refused until the next sync. An insert registers the institution in the counts, and the policy opens the caller's own roster first.
* **Two presses of Upload file one agreement.** The Institution Dashboard never loaded the script behind the double-submit guard its forms carry, and the upload handler had no lock between reading "nothing in review" and inserting. The dashboard loads the guard now, and the upload holds the institution's lock across the read and the insert, releasing it on every exit.
* **The Student Report Card an institution reads leaves out what is between the student and the program.** For a Developer Track student the read-only card included the personal alumni address, the post-program plans and the mentoring opt-in. The card knows who is reading: a manager and the student's own mentor see all of it, an institution sees none of those three and no field of type email.
* **A blank status setting no longer makes a sync read the whole table.** An empty list turned into no filter, so a manager saving the settings screen with a status box blank would have provisioned every SPAM and rejected row, or revoked every current student. The three fields that must never be blank go back to their defaults on save, the screen says so, and both syncs refuse to start on an empty list.
* The five Institutions cron jobs (application retention, agreement discard and reminders, invitation expiry, the ceiling sweep) and the call reminders are put on the clock on every load, not only at activation, which never fires on this site's deploy path. They happened to be scheduled here; a site that lost them would never have got them back.
* Uploading an agreement refuses an unresolved institution before the nonce, as generating one already did, so a manager with no switcher value cannot file a document under an empty record. The public application form reads X-Forwarded-For from the edge's end, not the client's, so an applicant cannot pick their own limiter bucket. The roster's "Not yet in the Students table" list and search no longer show or match students' addresses to institution members. The student card no longer falls back to a Gravatar URL built from the student's address. Institution members are told a read failed in a fixed sentence rather than shown Airtable's own error text.
* Uninstall now removes invitation and request posts, mails the site owner an inventory of the signed agreements it deliberately keeps (they are the program's legal records) and writes that inventory beside the files only when the host blocks the directory. The import lock is a heartbeat with a token, so a slow slice is not mistaken for a dead one and a slice that lost its lock does not release the newcomer's. A 404 or 413 from Airtable halts an import recoverably instead of failing every row. The semester report caches only what it may use, so an unreleased quote is held nowhere on this site. Every folded panel's title is a heading, which heading navigation reaches. The ceiling counts a claim of several places as one row first, so two concurrent first claims are told the truth. A request argument that is an array reads as 0, as the docblock promised. The mail log keeps a masked address and the template's name, never the subject.
* Twenty refused cheap claims a day lock an institution account out of roster changes for the rest of the day, as design spec 5.3 always said and the code never did; the lock writes one audit row and the Institutions screen lists the accounts locked today.
* The code that owns the Airtable record-ID check is the Airtable client; the Mentors sync keeps an alias for one release. The three modules that own a sync share one base class for their three handlers, the capability check, the redirect and one wording for the shared outcomes, all traveling by a per-user flash rather than a query argument. The student edit handler is four steps a suite can drive, and the branch that fires when the audit row will not insert is finally executed by one. The suites share one capability stand-in that reads the capability it is asked for, so a handler checking the wrong one fails. The "decides before Airtable" scan follows one call. Forty-four `phpcs:ignore` annotations that suppressed nothing are gone, and `bin/check-standards.sh --dead` finds the next one. Every em and en dash in the plugin is a hyphen, and the standards check fails on a new one. Two look-alike action names are told apart (`wpcpm_semester_report_save`, `wpcpm_student_report_save`), every option constant is spelled `OPT_`, and the administrators' guide lists every option the plugin keeps. The installable zip is built from `.distignore` and carries no development files.

= 1.89.0 =
* **Phase 6 of the Institutions module: the semester report.** An institution can generate a report about the students it sent in one semester, edit its narrative on the dashboard, and print it. Eight sections: an overview, participation from the roster index with the previous semester beside it, the contribution teams across the cohort, the students' projects and blogs, recognition and events, continuing engagement, student feedback, and looking ahead. The report is a snapshot document: it is generated on request, it carries the date the roster was read, and it holds nothing the school could not print. No email address, no status beside a name, no hours, no grade, no accessibility disclosure, no rating, no mentor's name.
* **A student appears in it only if they said so, and is quoted only if they said so.** Two questions join the Permissions box of the Finishing-up form: whether the institution may list the student in its semester report (by name, by blog address only, or not), and whether it may quote their feedback (with their name, without it, or not). Only the student can answer them: a program manager saving that form on a student's behalf has those two answers dropped, and is told so. A school never sees a quote before its author released it. The answers are checked again on every render, on screen and in print alike, so a student who changes their mind disappears from a report that was generated weeks ago without anybody regenerating it, and the screen says a withdrawal happened; the printed sheet does not, because on paper that sentence would be about the student.
* **The quotes are the students' answers to "One example of a contribution you are proud of."** That is the column every quote in the reference report came from; the column whose label asks about sharing a quote publicly has never been filled in on any of the 834 feedback rows and is not read.
* The report is edited where the roster is, never in wp-admin: one form, each section a card with the generated part read-only above the school's own paragraph, a hide toggle, and a picker for the released quotes with an English translation box and a show-the-name tick that exists only where the student allowed their name. Two colleagues share one institution, so a save made from a page opened before somebody else's save is refused and the text kept, not lost. Revisions can be restored. A report can be marked final and reopened.
* Printing is a plain document with the plugin's own stylesheet and no theme part, opened through a link that asks the browser to print. Every link on it shows its address as text, so a photocopy still leads somewhere.
* **Asking students who have written something but not said whether it may be used is a program manager's act, not the institution's.** The button sits on the Institutions screen in wp-admin, writes to at most twenty-five students a press with the rest queued, and never to the same student twice inside thirty days. The institution's own screen shows how many students are withheld and why, and says a program manager can send the request. The student guide names this exception to its promise that the institution never sees the feedback forms: it sees exactly what the student released, and nothing else.
* The Institutions screen lists every semester report with its institution, semester, state and dates, opened through the switcher.
* **Every panel on the Institution Dashboard folds.** Current and Waiting for a mentor, Institution representatives and the Collaboration Agreement were plain headings beside three panels that folded; they are disclosures now, drawn open, with the same chevron. Finished and Did not start still start closed, and a long group starts closed whichever it is.
* Fixes to the report before it shipped, each with a test that fails without it: a student's remembered feedback row is resolved again when the site learns which institution they belong to, so a withdrawal typed by a student lands on the row their school's report reads rather than on a duplicate linked elsewhere; a website address carrying a user name, which is how an email address typed into the website box arrives, is dropped whole rather than printed under the heading of the one path meant not to name the student; a save made while the students' answers could not be read, or after a colleague refreshed them, keeps the quotes and translations the form could not see instead of unticking every one; every handler answers a report that is not the reader's exactly as it answers one that does not exist, so nobody can count another school's reports by trying numbers; a report whose roster index has gone reads as "the answers could not be checked" rather than as every student having withdrawn; a student with no program record is no longer counted as one whose records could not be matched, and that count is its own sentence rather than an item in the list of students not shown; a lead who never enrolled is neither listed nor counted, so the report and the roster's participation numbers agree; a semester holding only a spam row is a semester with no students rather than one with zero; the same WordCamp typed with a capital letter is one event; and uninstall removes a trashed report as well as the live ones.

= 1.88.1 =
* A list pasted into the enrollment form is read with its lines intact. It was read through the sanitiser that collapses whitespace, so a pasted CSV arrived as a single line: the header ran into the first student's name and the file was refused for having no email column. Every test had fed the parser a string directly and none had come through a posted form, so nothing caught it until a real import did.

= 1.88.0 =
* A school's uploaded list of students is no longer kept forever. Each import batch holds names and email addresses, and nothing removed one: a check run once left those names on the site indefinitely. A finished batch is now kept for thirty days and one nobody confirmed for seven, on the same daily job the application retention runs on. A batch still being created is never swept, however old, because rows of it may be in flight.
* Uninstalling removes them too, with the check log and any lock a dead request left behind. Before this the plugin could be deleted and every list would stay in the database. The students an import created are untouched: they are records and accounts, which is the line uninstall draws everywhere else.
* The two windows are fixed rather than settings. The application retention is configurable because a program may want to keep a rejected application for a year; nobody wants a longer copy of a working list, and a setting would only be a way to switch a data-protection rule off by accident.

= 1.87.0 =
* Phase 5 of the Institutions module is complete. An institution can now send a list of students, see what it was understood to say, and confirm it; the records are created a slice at a time, and an import that runs long carries on by itself.
* Creating is written to survive being interrupted. A row's state is saved before the request and not after, so a row whose answer was lost is identifiable afterward and is searched for by its `Site import key` before anything is created again: a killed request costs a retry, never a second student. Records are created one call at a time, because a batch call returns a re-indexed list and would stamp the wrong record on the wrong person after the first refusal.
* A refusal that is not the row's own no longer writes off the batch. A missing token, an open rate-limit window or a 500 refuses every call that follows, and marking each row failed in turn would have ended a three hundred row import with three hundred students terminally failed. The slice stops and is rescheduled; rows that were never sent go back to pending, and a row whose answer may have been lost stays recoverable.
* The guard runs before every slice and reads the member who confirmed rather than whoever is present, so a revoke or an unsettled agreement stops an import that is continuing on cron with nobody signed in.
* A student's logged hours are on the roster and in both exports, reading "12 of 150" against a track with a target and "12 h" against one without, never "12 of 0". Fractional hours are kept: the base holds 6.2 and 135.5 for real students.

= 1.86.4 =
* The enrollment section's chevron matches the roster's, and the open form is the bordered panel the theme hangs off an open row, which is what says the section is open. The section had its own left padding to line the form up by hand; the theme zeroes that padding at a higher specificity, so it never applied and the alignment came from the theme all along. Handed back rather than left as a rule that looks load-bearing and is not.

= 1.86.3 =
* The consent tick is beside its own words again. Every input on the dashboard is given a full width, and a checkbox obeying that became a control the width of the page with the tick drawn in the middle of it and its label pushed into a narrow column at the far right.
* The enrollment form lines up with the row that opens it. The shared group summary carries its own inset, so the form beneath it sat 32px to the left of the heading it belongs to.
* The row now shows whether the section is open: it was missing the class the shared disclosure hangs its open state on, so the chevron never turned.
* Tutor is a picker whether or not the base has any for that institution. A free-text box invites a name matching nothing in the Tutors table, which is how that column filled with spellings; an institution with none recorded now gets an empty picker and a sentence saying who to ask.

= 1.86.2 =
* The enrollment form no longer mentions a WordPress.org profile anywhere. The confirmation a school gives now reads "These students have been notified that their name and email address are shared with the WordPress Foundation for the WordPress Credits Program", which is what is actually shared at that point: a profile is not, because the student does not have one until after they are enrolled. The file hint stopped listing it as a column too.
* "Told" is "notified" throughout that form, in the confirmation, in the refusal when it is not ticked, and in the field the two are recorded under.

= 1.86.1 =
* The tutor picker finds its tutors. 1.86.0 asked Airtable for them with a formula, and a formula reading a linked-record column sees the linked rows' name rather than their record ID, so matching on the ID found nothing for every institution and every picker was empty. The whole table is fourteen rows across the program, so it is read once and filtered here, where the record IDs are what the data actually holds.

= 1.86.0 =
* The enrollment section folds, using the same disclosure the roster's own groups use, and opens by itself when a list is waiting or the last attempt left something to say. It is the longest thing on the page and the rarest thing anybody comes for.
* It is styled. Every class it prints now has a rule on this page: the field styling it was relying on lives in the application form's stylesheet, which is not loaded on the dashboard, so labels, boxes and the consent tick came out as the browser's own.
* The form no longer asks for a WordPress.org profile. Getting one is the student's own first step of onboarding, after they are enrolled, so nobody has one to give at the moment a school fills this in. A CSV that happens to carry the column is still read.
* Field of study is a picker of the base's own nine values rather than a text box. It is a single-select in Airtable and records are written without typecast, so a value spelled any other way was a refusal of the whole record.
* Tutor is a picker of this institution's own tutors, read from the Tutors table and cached for half a day. Never the program's whole list: that would tell one school who tutors at another. A school with none recorded gets a text box.

= 1.85.1 =
* The switch that turns enrollment lists on is on the settings screen, under Institutions, beside the applications switch. It had been deliberately left off the form while the import had no screen of its own, which was right until the screen shipped in 1.85.0 and wrong from that moment: the setting existed, defaulted to off, and had nowhere to be turned on. The row names the ceilings, so nobody has to read the source to learn what a school is allowed to send.

= 1.85.0 =
* An institution can send a list of students to be enrolled. Choose the program and the term once, then add one student through five boxes or send a CSV, and the site reads it and shows what it understood before anything is created: which rows are ready, which are already on your roster, which cannot be imported from here, and which could not be read and why. Nothing is created yet; that is the next release, and the screen says so. The whole section is behind a setting that is off by default.
* The file is read and never stored. It is refused rather than converted when it is not UTF-8, because guessing an encoding wrong spells somebody's name wrong on a record that is then created, synced and printed on a certificate. A start date more than a year from today is refused as a typo, since a whole cohort filed under the wrong year is unpicked a record at a time.
* The roster carries a download control, and one student's card carries its own. Both are drawn only for a reader the fence would allow to follow them, and the roster's file matches the cohort on screen.
* An institution can mark a student graduated or withdrawn from that student's card. The control is the last thing on the page, because it is the one thing there that cannot be taken back.

= 1.84.1 =
* A student's personal website appears on the roster whether or not they have signed in here. It was the last column still read only through the student's WordPress account, after the profile, the mentor and the team. The four are now filled from one list in the sync, so a fifth is a line rather than another round of somebody spotting a blank cell.

= 1.84.0 =
* A student's mentor and contribution team appear on an institution's roster whether or not that student has ever signed in here. Both live on the Students Reports row and were read only through the student's WordPress account, so a school saw them for the handful of students who happen to hold an account and nothing for the rest: at one university, two rows of fifteen. The sync has both values in hand when it joins the two tables and now writes them into the roster index. Where a student does hold an account, that copy is still preferred, being the fresher of the two between runs.
* The mentor column no longer tells a school its student is further behind than they are. An empty mentor name has two causes, and the cell named only one of them: it said the report record had not been created yet, while the index was holding that record's ID. It now says which of the two it is.
* The roster index carries two more columns, so a stored copy from before this release is discarded and rebuilt on the next sync rather than rendering half a row.

= 1.83.0 =
* Provisioning no longer adopts an account that belongs to somebody else. An account found by email carrying another module's record stamp, or a role this program did not give it, is a conflict rather than a match: it is counted, named in the run report, and left alone. Without this, an institution importing a mentor's or a colleague's address would have had that person's account turned into a student on their roster at the next sync, opening their Student Report Card to a school they have nothing to do with.
* An institution can mark a student graduated or withdrawn, and nothing else. Pausing and pending graduation are the program's calls. The row is read again and confirmed before the write, and a currently Paused student is refused by name: the mirror automation is restricted to a view that Paused is not in, so marking one Graduate would mail the student while the report record, the account and the mentor's list all stayed Paused.
* Two CSV exports, the roster and one student. Both are written with a byte order mark, because Excel reads a BOM-less UTF-8 file as Latin-1 and mangles every accented name in the program, and any cell beginning `=`, `+`, `-` or `@` is prefixed with an apostrophe so a spreadsheet reads it as text rather than as a formula. Accessibility needs appear in neither: they were disclosed to the program, not to the school.
* A program manager can link an unlinked Students row to an institution from the reconciliation card. It refuses when the row already carries a mentor with a matching status, and when any Students Reports row exists for the address, because writing the link onto such a row fires the Airtable automation and creates a second report record.
* A student's WordPress.org profile appears on institution rosters again. The profile lives on the Students Reports row and the index was reading only the Students table's own column, which at one university is empty for every one of their fifteen students while the report record carries it for eleven of them. The index now falls back to it, and a school that fills its own column keeps what it wrote.

= 1.82.0 =
* The import now checks each row against the two Airtable tables and this site's accounts before anything is created. A student already on the institution's own roster is named in full, with their status and start date, because that is the school's own list. Every other kind of hit gets one answer and one only: this student cannot be imported from here. A preview that said which other university, or whether an account exists, would answer three hundred questions about who is in the program for anyone who could paste three hundred addresses. A program manager is told which it was; the school never is.
* A WordPress.org profile is treated as an identity alongside the address, so a student enrolled elsewhere under a different mailbox is still found. The base holds profiles as URLs and the file holds handles, so the query is a substring search and every candidate it returns is then normalised and compared exactly in PHP: a URL written three ways still matches, and `student-three` inside `other-student-three` does not.
* A name already on the institution's own roster is a warning rather than a refusal. Two people at one university do share a name.

= 1.81.0 =
* The reading half of the institutions import. `WPCPM_Institution_Import` takes the text of a CSV, or one student's row, and returns cleaned rows with a verdict each. It opens no socket, writes no post and creates nothing: the staging, the checks against the base and the creation loop are separate pieces still to come, and a test asserts this file reaches none of them.
* A file is read the way registries actually export one: a byte order mark stripped, semicolons and tabs read as well as commas, quoted newlines kept whole, and headers matched by spelling, so `Full Name`, `E-Mail` and `full_name` all land. An unknown column is listed back rather than refusing the file. A file that is not UTF-8 is refused rather than converted, because guessing an encoding wrong writes a mangled name onto a record that is then created, synced and printed.
* A name beginning `=`, `+`, `-` or `@` refuses the row: it is a formula to every spreadsheet a program manager opens the export in, and it reaches the subject line of the welcome automation. A mandatory field that fails refuses the row; an optional one is dropped and named, so a mistyped field of study costs a school a column and not a student. Two rows describing one person block each other, naming the line.

= 1.80.2 =
* A program track is no longer required to count hours. 1.80.0 asserted that every track had a row in the hours map, which would have made hours a condition of adding a track at all: the next track that does not count them would have failed a test rather than simply showing no denominator. A track absent from the map now has no target, the same answer the Developer Track's explicit zero gives, and that is pinned as the supported state.

= 1.80.1 =
* An institution whose home page has a very long head no longer reports having no site icon. The resolver read at most 200KB, and one university in the program does not close its head until byte 309,827, so its icon declarations were past the cut. The answer was wrong rather than failed, and cached for a week. The read now covers any real head, and only the head is searched, which keeps it cheap and keeps a link tag in the page body from being mistaken for the site's icon.

= 1.80.0 =
* Phase 5 of the Institutions module begins with hours. `WPCPM_Program::hours_target()` and `has_hours_target()` say what each track is worked towards: 150 hours, 50 hours, and none at all for the Developer Track, which is worked to merged contributions rather than to a clock. The Students Reports `Hours` column now travels through both syncs and the report form, so a student's logged hours reach the mentor's card and the institution's roster.
* Every Students Reports column the syncs read is now checked against the table's field list, not just the columns the report form writes. A renamed column used to fail silently: Airtable answers with the field simply absent, so it reads empty for every student and nothing reports a problem.

= 1.79.0 =
* The contact an institution's record names is now listed under Institution representatives, whether or not they hold an account on this site. The card counted accounts alone, so forty of the forty-two confirmed institutions read "Institution representatives 0" three lines under a header naming that very person. The row says the account is what is missing, and it disappears by itself once one exists. The Institutions screen counts and lists the same way, so the heading means one thing on both.

= 1.78.4 =
* The panels on the Institution Dashboard now sit evenly inside their own borders. A heading does not collapse its top margin through a panel's padding, so the cohort strip and the agreement card carried 45px and 53px above their first line against 21px below it. The inset is now the padding on both sides.

= 1.78.3 =
* An institution's icon that this site can reach but the reader cannot now takes itself off the page instead of leaving a broken-image glyph beside the name. A university's server answering this site quickly says nothing about whether it answers a program manager on another continent.

= 1.78.2 =
* The cohort summary and the agreement panel have the same room inside them. They are the two bordered blocks a school sees on the page, and one being tighter than the other made it read as a different kind of thing.

= 1.78.1 =
* An institution whose site serves its logo from a CDN gets its icon again. The declaration is still skipped, because a page the program does not own must not be able to point a dashboard at a third party, but the lookup now goes on to the site's own conventional icon instead of giving up at the first candidate.

= 1.78.0 =
* **A long group of students starts closed, whichever group it is.** One institution has forty-two students on the program at once, and an open list of forty-two buried everything under it: the other groups, the people, the agreement. Past twelve the group opens on its count with one press to see inside; below that it stays open, because a short list that has to be opened has been hidden for no reason. The students are all still on the page, so the browser's own find still reaches them.

= 1.77.2 =
* The facts under an institution's name lose their full stops. They are labeled values on their own lines now rather than a sentence, and a trailing point on "Stage: Confirmed" reads as a typo rather than as grammar.

= 1.77.1 =
* The institution's header reads a fact to a line: the name, where it is, its website, the stage the program has it at, and who the program writes to. They used to run together in one sentence.
* The site icon sits beside that whole block rather than against the first line of it, which is the arrangement the Mentor Report Card uses for a mentor's photo.

= 1.77.0 =
* **The institution's own site icon sits beside its name**, which is the nearest thing an institution has to the profile photo a mentor and a student are shown. Read from the institution's own website and never through a third-party icon service, which would be told which institution every program manager looked at and when. A site that declares none, or answers with a sign-in page where an icon should be, shows nothing rather than a broken image, and both answers are cached for a week.
* **"People with access" is now "Institution representatives."**

= 1.76.1 =
* The line under the consent box reads "You can read the privacy policy here", with the link on the word rather than trailing a colon. The tags are passed to the sentence as arguments, so a translation can put the linked word where its own grammar wants it.

= 1.76.0 =
* **The Institutions module has its own settings section.** The application form was a single row at the foot of the Students card, under a heading that said Students module, which is where nobody would look for it.
* **Five institution settings gained a control**, having existed since Phase 0 with none, so the only way to change any of them was in code: the institution landing page, whether the nightly sync creates the first account for a Confirmed institution, what happens to an institution's people when it leaves the pipeline, how long a signed agreement may wait before the queue calls it overdue, who is told when one arrives, and where the agreement wording lives.

= 1.75.1 =
* **The announcements and the Resources section move to the top of the Institution Dashboard**, under the institution's name. The two Report Cards end on that section, which is right for them: a mentor comes to work through a list. A school arrives with a question more often than with a task, and the answer was three screens down past a roster it had not come to read.

= 1.75.0 =
* **Institutions module, Phase 4: an institution can change things, not just read them.** A student's name, dates and field of study are editable through an allowlist: a column outside it has no control, is never read from the request and cannot be written, and every save writes one audit row naming who changed what, from what, to what, and on what ground.
* **Institutions can keep their own notes on their own students.** A mentor never sees them and they never see a mentor's; a note written before this release keeps exactly the audience it had.
* **Members can invite their colleagues.** The invitation token is stored hashed and never in the clear, the link lands on a page that asks before anything happens, and every failure gives one message, because "this expired" and "no such invitation" together would tell a stranger which addresses were invited. A revoked agreement cancels the pending invitations and the acceptance asks the gate again for itself.
* **A member can ask for a mentor** for a student who has none, once per student, and a program manager resolves it.
* **An accepted agreement can be revoked and reinstated.** Revoking writes Airtable first, deletes the site's record of the agreement so the account is limited from that request rather than after the next sync, leaves the pipeline stage alone, and emails everybody at the institution the reason.
* **The plugin's copy of the Collaboration Agreement can be checked against the Doc** from a button on the Institutions screen. A button only: the Doc is world-editable, so a scheduled check could be told what to say by anybody.
* **Three post types had names longer than WordPress allows and were never registered.** `wpcpm_institution_app` had been in that state since 1.73.0, which meant the application form's storage had no capability mapping at all. All are renamed, nothing was lost because no rows existed, and a test now measures every post type the plugin declares.

= 1.74.0 =
* **The Institution Dashboard ends on a Resources section**, the same one the Student and Mentor Report Cards end on: the program's announcements at that access level, the handbook page written for institutions, the WordPress Credits Slack channel, and the "Need help?" assistant.
* **It names the institution's own contact at the program.** Every institution is routed to a program manager by country, and until now that name appeared only in the panel of a revoked agreement, which is the worst possible moment to meet it for the first time. Their address is there, and a booking link where the program has one. A country the program has not routed yet shows nothing rather than an empty heading.
* Drawn for a locked account as well, deliberately: an institution that cannot see its students yet is the one most likely to need somebody to ask.

= 1.73.4 =
* The first person in the People card has its top border back. An older rule was still stripping it from the first row, left over from when the members were a hairline-separated list rather than cards, and it outranked the rule that draws the card.

= 1.73.3 =
* **A collapsed group now looks like something you press.** Finished and Did not start were headings with a chevron pushed to the far side of the page, and nothing under the cursor changed; they are bordered rows that lift on hover, joining the panel they open. The Mentor Report Card gains the same, because it draws the same component.
* **Each person with access is a card**, so who they are and how they got there stands out from the paragraph explaining the card, rather than reading as one more line of it.
* A student's closed card shows their mentor's name. It was showing the Mentor column's full sentence about whether a mentor had been assigned, which under eight names in a row is noise.

= 1.73.2 =
* **The roster is no longer a table that scrolls sideways.** Each student is a card that opens, which is the component the Mentor Report Card already uses for the same job: the name, the program badge and the dates and mentor on the closed row, everything else inside. Nothing on the page scrolls horizontally at any width, and the cards need no separate mobile layout because they were built for one.
* **The cohort summary reads as a notice** rather than as more body text, in the same tinted shape the page already uses for one.
* The cards are drawn with the Mentor Report Card's own classes, so the two pages share one stylesheet and cannot drift apart.

= 1.73.1 =
* **The Institution Dashboard now reads like the Student and Mentor Report Cards.** Its sections are separated by space and a rule rather than boxed one inside another, and only the agreement panel keeps a border, because it is the one place a school is asked to do something.
* **The filter bar was stacking every control down the page.** All three fields shared one wrapper, while the stylesheet lays a field out as its label above its control, so it stacked label, control, label, control. Each field has its own wrapper now and the bar is one row that wraps.
* **The roster is readable.** Dates no longer break across five lines, the head reads as a head, and the columns that must not wrap are named by the plugin's own column keys rather than by their headings, which are translated.
* **On a phone the roster becomes one card per student**, each cell carrying its own label, which is the shape a mentor already reads on the same screen. The markup was prepared for this and the stylesheet had never used it.
* The People card lists a person per row with the control at the end, and a switcher's select no longer runs off the side of a narrow screen, on any dashboard.

= 1.73.0 =
* **Institutions module, Phase 3: institutions can apply, and agreements can be signed through the site.** A public application form with thirteen questions, a consent gate that stores the wording and the policy's own modified date rather than a tick, a honeypot, a dwell token, per-source and site-wide limits, content scoring that holds a submission for a person rather than refusing it, and duplicate flagging that never merges two submissions. Off by default: switch it on under Settings, and note that it shows nothing to the public until the site has a published privacy policy.
* **A review queue on the Institutions screen**, one list of applications and signed agreements waiting, oldest first, with an overdue mark, the country's contact for information, and a count on the menu. Six decisions: approve, ask for more information, reject, reject as spam, reopen, purge. A rejection is a neutral acknowledgement with no reason; a spam row is told nothing at all.
* **Approving creates the Airtable record, the pipeline row, the account and the invitation**, in that order, each half stamped as it lands so an interrupted approval is finished by pressing Approve again rather than by starting over. An address that already has an account is a conflict and is named, never adopted.
* **The agreement path**: generate the program's template as a print document the institution saves as a PDF, upload a signed copy, download it, accept it, return it with a note, or withdraw it. Uploads are checked as PDFs rather than trusted by name, refused if encrypted or carrying a launch action, and stored encrypted with an unguessable name; nothing that fails a check reaches the store. Every step emails every member of the institution, and a nightly digest tells program managers what is still waiting.
* **Agreement files for withdrawn and returned documents are forgotten on a schedule**, and applications are purged by three retention settings.

= 1.72.1 =
* **A newly created dashboard page is gated as intended.** The access level is registered with a default of public, which is what WordPress answers for a page that has no access row at all, so "gate it unless it is already set" read a brand-new page as deliberately public and left it open. Found on the live site with the new Institution Dashboard; the same line was in the Mentor and Student dashboards and is fixed in all three. Existing pages already gated are untouched.

= 1.72.0 =
* **Institutions module, Phase 2: an institution can log in.** A new Institution Dashboard page, gated to institution accounts, with the students the pipeline index holds for that institution in four groups (current, waiting for a mentor, finished, did not start), a cohort picker with a comparison against the previous cohort, a filter bar whose state lives in the URL, a read-only card for one student including their Student Report Card, and a People card listing who has access with Remove and Leave. Program managers see every institution through a switcher and a banner naming any unsettled agreement.
* **The agreement gate is real.** An institution whose Collaboration Agreement is not recorded sees only the agreement panel, and the policy refuses its roster, its students and the report route whatever the page hides. Every render and every handler asks the policy first; the one fence in front of live Airtable reads, claim(), now hands over only the columns the roster publishes, so the accessibility disclosure and the program's notes cannot reach a school through it.
* **Accounts are created from the Contact Email**, for a Confirmed institution with a recorded agreement and no membership history, live or former; an address that already has any account is a conflict and is named rather than adopted. Per-institution and bulk controls, both gated on the agreement.
* **Agreements signed before this site existed can be recorded as on file**, one at a time with a Drive link, or all at once: every Confirmed institution with nothing recorded, with the one link they share. Each gets its own recorded agreement, its own audit row and its own Airtable cells, written base-first and refused outright if the base refuses.
* Managers can add an account for an institution by hand, re-add a former member in one click, and are told, rather than silenced, when they press Remove on a membership that has already ended.
* The institution identity header reads the pipeline index rather than the stamp taken when the account was attached, so it no longer freezes at that day.

= 1.71.0 =
* **The address of the Collaboration Agreement wording is now a setting rather than a value in the code.** The document it was copied from is editable by anyone holding its link, and this plugin's source is public, so carrying the link in the code handed out write access to the wording institutions sign. The template says in words where it came from; a site that needs the address is given it in Settings, where it is held to https and to Google's own hosts.

= 1.70.1 =
* Translation template regenerated: 1,146 strings, against 1.70.0's behavior. It had not been rebuilt since 19 August, so everything added since then was untranslatable.
* Coding standards: the tree now reports no errors at all.

= 1.70.0 =
* **A group session can be changed, not only canceled.** Moving one used to mean canceling on everybody and asking them to join again. The mentor can now change the time, the length, the places and what it is about, from the session itself.
* **Everybody on a moved session is emailed a new invitation that replaces the one in their calendar**, and only when the time actually changed. The invitation counts up each time it is sent, which is what makes a calendar move the entry it already holds instead of adding a second one beside it.
* Places cannot be set below the number of students already on the session, and the form will not let a mentor try. A session no longer clashes with itself when it is saved without being moved.

= 1.69.0 =
* **Signing in can now ask for a code as well as a password.** The codes, the login step and the rate limiting come from the Two Factor plugin, which WordPress.org publishes and which runs entirely on this site. Nothing is sent to any other service and no account anywhere else is involved.
* **Program managers and institution accounts are asked for one from their next sign-in, with nothing to set up first**, because the code is emailed. That matters more than it sounds: the alternative, letting people in on a password and then asking them to set up an app, leaves a gap in which somebody holding a stolen password sets up their own.
* Everyone can then set up an authenticator app on their profile screen, which is quicker and does not depend on email. The Mentor and Student Report Cards now say so, because the plugin puts its controls in an admin screen that mentors and students never open.
* Mentors and students are not required to use it, and can turn it on for themselves. Which roles must use it is a setting, so widening it later does not need a release.
* Settings gains a card showing the policy and how far along each role is.

= 1.68.0 =
* **Signed agreements are protected without asking the host for anything.** This site's host hands out any file under the uploads directory to whoever knows its name, and will not add a rule to stop. So the store now does two things for itself: the folder's name begins with a dot, which the host's own rules already refuse, and every file is encrypted before it is written, so what a misconfigured host would hand over is unreadable. The storage card says which of the two is doing the work, measured rather than assumed, and would notice the day the host changed.
* A file altered after it was stored is refused rather than shown to a reviewer as the document that was signed, and the store accepts one kind of file, a PDF.
* Nothing had been uploaded yet, so nothing needed converting; a site that did have files in the old folder has them moved on the next load.

= 1.67.0 =
* **The Institutions screen is real.** It reads the site's own copy of the base and never Airtable: a sync panel, the pipeline grouped by stage with an agreement column and a "Confirmed with no agreement recorded" filter, the reconciliation card, the consent report, the agreement template card and a storage probe. Nothing institutions themselves can see yet; that is the next release.
* A daily **institutions sync** reads the Institutions and Countries tables into an index, rebuilds each institution's agreement state, and closes the gate on any institution that has left the active stages. It runs four hours off the students sync, which recurs every three, so the two never share a slot.
* **A student's institution is now a record ID, not a name.** The students sync reads it from the Students table by the email join and stamps the account; a name that failed to resolve used to match every other unresolved name. The sync also writes a per-institution roster index and the reconciliation counts behind the manager card.
* **`WPCPM_Institution_Policy` is the one fence.** Every institution-side path asks it and acts on what it returns; the map of who may do what is explicit, an unknown action is refused rather than allowed, and "not yours", "no such record" and "agreement outstanding" are one message, so a form cannot be walked to learn which records exist.
* **Membership is a stamp on the person**, written only by `WPCPM_Institution_Members`, with an audit row for every attach and detach and a notice to the program when an institution's last member leaves.
* **The Collaboration Agreement gate reads two sources and fails closed.** It is settled only when the site's accepted document and Airtable's `Agreement Status` agree; typing `On file` with a Drive link into the grid settles it and materialises the record on the site, and typing `Revoked` locks it again on the next sync.
* `WPCPM_Cohort` derives a semester from a start date, reading the date as text so a student who started on 1 July is never filed under June, and its participation counts always sum to the number who signed up.
* Notices addressed to institutions now reach current members rather than every account that once held the role, and `uninstall.php` no longer misses a module class, which would have stopped cleanup halfway.

= 1.66.0 =
* Groundwork for the Institutions module; nothing new on screen yet. The settings the module will read (institutions, applications, agreements, imports) exist with their defaults, and `WPCPM_Settings::maybe_upgrade()` adds **Paused** and **Pending graduation** to a saved status list once. Both syncs build their Airtable formula from that list, so until it held the two statuses no paused student was fetched while every line of code looked correct.
* `WPCPM_Airtable::request()` paces requests to five a second and honours a 429. The wait Airtable asks for is recorded in one option so every process on the site stays away; a cron or WP-CLI run sleeps out a wait of five seconds or less, and a page render gets a `wpcpm_airtable_rate_limited` error at once rather than a hung tab. `formula_in()` takes a third argument that matches through Airtable's own `LOWER()`, for email addresses only.
* `WPCPM_Mail::send_to()` mails an address that has no account yet, in a chosen locale, through the same log; the `wpcpm_mail` filter's third argument is now `WP_User|null`. The invitation gains an institution branch with two wordings: the Collaboration Agreement as the first step, or the account is open because the agreement is on file. Institutions carry their own `wpcpm_institution_invited` stamp, and the sample-invitation card on Settings can send the institution one.
* `WPCPM_Field_Value` holds the one set of cleaning rules the Student Report Card and the feedback forms used to keep separately. Both forms behave as before.
* The Collaboration Agreement template (English, from the Foundation's Doc as modified on 4 November 2025) as a block list, with `WPCPM_Agreement_Template` and a fixture that pins its text so an edit without a version bump fails the suite.
* The submit guard moves out of `calendar.js` into its own `forms.js`, the progress script drives more than one panel on a page, and modules gain `menu_label()` so a screen can carry a count bubble in the menu.
* Fixtures for the Students, Feedback and Institutions tables as read from the base on 2 September 2026, including the eleven fields the module adds, and a suite that checks the settings defaults against the base's own choices.

= 1.65.0 =
* The Students screen shows each student's institution and can be narrowed to one of them.
* **The bulk invitation obeys that filter.** With a cohort selected the button says how many it will reach and names the institution, and the send is narrowed again on the way through - the form posts to `admin-post.php`, which never sees the screen's query string, so a handler reading the filter from the URL would have emailed every student while the screen showed one institution.

= 1.64.4 =
* On the Developer Track the meetings and discussions question moves into the **Alumni Program** section and heads it, which is where that course asks it. The other two tracks keep asking it with the project questions - it is one Airtable column, so it is moved rather than copied.
* The rule now falls above the contribution team, where the next lesson starts, instead of above the section's first heading where it divided nothing.

= 1.64.3 =
* Names the Developer Track's two new runs of questions after the lessons they answer: **Practical**, with the patch-testing question under it, and **Alumni Program**. Patch testing takes a full-width row at the head of the project section, because a section heading closes the two-column pair it would otherwise sit in.

= 1.64.2 =
* Puts two Developer Track questions where the Learn course asks them. Patch testing is lesson 3 and moves out of the course grades into the project section; the alumni program is lesson 7 and moves ahead of the first-contribution reflection at lesson 9, rather than after it. The Airtable view lists columns in table order, which is not the order a student works through.

= 1.64.1 =
* More air between one question and the next on the report form. A field's gray hint sat 3px under the answer it describes and 8px above the next question's title, so it read as belonging to whichever one you looked at first. It is 6px and 28px now, and the vertical rhythm is set in `rem` so the three containers that lay out fields actually agree - in `em` they resolved differently and did not.

= 1.64.0 =
* The Mentor Report Card's triage, counts and search now live in the plugin. They were in wpcredits-theme, which meant a theme change would have taken them with it - the one piece of the card a theme was carrying that was function rather than decoration.
* Ships a baseline stylesheet for them, so they are legible and usable under any theme. A theme's own richer skin still overrides it.
* Which mentor's list is being grouped now comes from the plugin's own `current_mentor()` rather than being worked out a second time, which is what once made an administrator who also mentors see rows with no end dates or note counts.
* The `wpcredits_ending_soon_days` and `wpcredits_stale_note_days` filters are now `wpcpm_ending_soon_days` and `wpcpm_stale_note_days`.

= 1.63.3 =
* Fixes password and invitation links landing on "That page could not be found". On a WordPress.com host with Jetpack SSO switched off, logged-out login requests are redirected to a support-session detection page that is only served under narrow conditions - so a reset link re-opened from a mailbox, the back button, or a pasted message 404s. The password screens now opt out of that detection, which repairs the links already in people's inboxes as well as the ones sent from now on.

= 1.63.2 =
* Lines the consent checkbox up with the left edge every other field in the group shares. The inset was the browser's own margin on a checkbox.

= 1.63.1 =
* Fixes the Developer Track's Project section, which rendered as a run of half-width boxes with an empty column beside them. The second project summary had been inserted into the middle of the team/project pair, which closed the pair early and made the questions after it open a second one.
* The alumni consent checkbox now sits under the address it goes with rather than beside it, and the address takes a full row like every other single-value field.
* Tests now assert that fields sharing a row stay contiguous, and that every control the group lays out itself has a width rule - the two properties whose absence let the section come out scattered.

= 1.63.0 =
* Moves the Developer Track's three end-of-program questions - how you plan to keep contributing, the alumni personal email, and the mentoring opt-in - out of Wrap-up and into Project, between the first-contribution post and the halfway one, which is the order the Airtable view asks them in.

= 1.62.1 =
* Refreshes the Airtable field-name fixture: `Post Reflection: Choosing Your Team and Project copy` was confirmed a duplicated field and deleted from the base, so the table is 52 columns rather than 53. The report form never used it; this keeps the check that guards every field name honest.

= 1.62.0 =
* Adds a bulk invitation to the Students and Mentors screens: one button that invites everybody who has never been invited, with the count in the button so nobody presses it without reading how many people it reaches.
* The sending is reported as it goes - a progress bar, how many of how many have gone out, and when the next batch is due - because at ten every two minutes a few hundred invitations take the better part of an hour, and a screen that says nothing invites a second press.
* A Stop button cancels whatever is left. Messages already sent cannot be recalled; the rest can.
* Anybody already invited is skipped, in the queue itself and not only by the screen that fills it, so the button is safe to press twice.

= 1.61.0 =
* Adds the **Developer Track** as a third program, from the `Developer Track` status in Airtable. It has its own report form - the 150-hour form plus seven fields - its own Learn WordPress course, and its own reporting-form link.
* The track is now derived from the Airtable status rather than carried as an `is_50h` boolean. Two tracks fit a boolean; three do not, and a second flag beside the first would have made "both true" representable.
* **Fixes a field the report form could never save.** It read and wrote `Contribution Project Description`, which is not a column in the base - the column is `Contribution Project Summary` - so a student's project description neither loaded nor stored. Tests now check every field name against a fixture of the table's real columns.
* Adds email and checkbox controls to the report form, the latter with the hidden zero that makes unticking reach Airtable.

= 1.60.3 =
* A group session can be 60 minutes again. A number field's step counts from its min, so `min="1" step="5"` made the valid lengths 1, 6, 11 … 61 - rejecting 60, which was the field's own default. Reported by a mentor in prerelease testing (WordPress/WPCredits#166).

= 1.60.2 =
* **The "Need help?" retry now tries a different model.** "This model is currently experiencing high
  demand" is a statement about one model's capacity, so asking the same one again is asking the
  thing that is full - `gemini-flash-latest` answered 503 twice in a row while
  `gemini-flash-lite-latest` answered the same grounded question in three seconds.
* **The retry was never firing at all.** It was guarded on the first attempt having taken under 15
  seconds, on the reasoning that a busy provider fails fast; a grounded request takes 20 to 60
  seconds even when it works, so the guard never passed and the reader saw the error on the first
  failure. It is now guarded on the time actually left in the request.
* Fixes the model used when a site has none saved: it was `gemini-2.5-flash`, which Google has
  retired and which answers 404, so the fallback was itself a failure.

= 1.60.1 =
* The program repository moved from `WordPress/WPCredits-Tracker` to `WordPress/WPCredits`, and the
  old `wordpress.github.io/WPCredits-Tracker/` dashboard address now 404s. Links in the guides point
  at the new one.

= 1.60.0 =
* **The feedback surveys open one stage at a time.** *Half way* appears once *Getting started* is
  fully answered, and *Finishing up* once both are. The three forms ask the same three questions at
  three different points, and those answers only mean anything given months apart - a student who
  opens all three on their last day gives three copies of one opinion.
* Two things keep that from trapping anybody. A conditional follow-up that was never triggered does
  not count as unanswered, so a form cannot sit one question short of complete for a question nobody
  was asked. And **a form somebody has already written in is never taken away**, however incomplete
  the one before it - answers given in another order would otherwise be stranded behind it.
* The optional permissions at the end of the last form are not required to finish it, as it says.
* The summary counts the questions being *asked*: a finished form reads *all answered* rather than
  sitting a question short for a follow-up that did not apply.
* Says so on the page when a form is still to come, rather than leaving a gap that reads as
  something taken away, and in all three guides.

= 1.59.1 =
* Every heading in the three program guides now carries an anchor, written by `bin/build-docs.php`.
  An anchor is part of the document - it is what a shared link points at - so it is generated with
  the guide rather than added by a stylesheet at render time. Repeated headings are numbered, since
  the mentor guide carries the student guide in full and Resources appears in both.

= 1.59.0 =
* **The 1-to-5 scales are stars.** Every rating column behind them is an Airtable star column, so a
  row of numbered boxes here and five stars in the base were two renderings of one answer - and the
  people who read the answers see the stars. They fill from the left, the way a star rating means
  three rather than "the third", and hovering previews the same.
* The star is drawn as decoration and the number is not: the glyph is `aria-hidden`, and each radio
  keeps a name a screen reader can use - "3 of 5". Where `:has()` is unsupported the radio itself
  stays visible, because a scale that cannot show its own answer is worse than a plain one.
* The steps keep the width the dropdowns are measured against, so nothing else on the row moves.

= 1.58.5 =
* *Send my answers* is now **Save my answers**, which is what it does - the answers can be changed
  and saved again at any time.
* A rule under each survey, the twin of the one above them, so three stacked forms read as three
  rather than as one long one with headings in it.
* **More room throughout.** The line explaining what a form is for sat flush against the first
  group of questions with no gap at all. The gaps were nominally 1.25em, but they sit against notes
  set at 11px, so an em bought 14px of space where it read as 20 - they are in rem now and measure
  the same wherever they are used.

= 1.58.4 =
* The dropdowns end where the second step of a scale ends, and their value is centered.
* **The numbers are centered in their boxes.** `.wpcpm-field label { display: block }` in
  `calendar.css` is more specific than the rule that makes a step a flex box, so a step was not one
  - `justify-content: center` computed as "center" and did nothing, and every digit sat 8px from
  the left edge with 35px of space after it.
* A step is a fixed, border-box `--wpcpm-scale-step` wide, so the widths the dropdowns are measured
  against no longer depend on the padding around a digit.

= 1.58.3 =
* **The dropdowns line up with the scales and stop hogging the row.** They started 72px to the left
  of the 1 on every scale beside them, and ran 347px wide for answers like "Yes" and "Partly". They
  now begin at the same x as the first step and are the width of a scale.
* The indent both share is held in `rem` rather than `em`: a custom property resolves where it is
  used, so an em value came out 66px inside the 12px end label and 85px against the 13px dropdown -
  which is the misalignment it exists to prevent.

= 1.58.2 =
* **Every 1-to-5 scale now starts at the same place.** The label at the low end is part of the
  scale rather than a heading for it, so its width was deciding where the steps began - "Poor",
  "Not at all" and "Very hard" put three rows of steps at three different x positions on the same
  card. The low end takes a fixed column now, right-aligned against the 1 it labels.
* **The consent checkbox sits in front of its sentence again.** Two rules were taking it apart: the
  treatment that makes every question a block killed the flex row, and the report form's
  `width: 100%` on field inputs - loaded after this stylesheet - stretched the checkbox across the
  line and pushed its own words underneath it.
* *Feedback forms* moves below the rule that separates the surveys from the report. The rule
  belonged to the paragraph under the heading, so it was drawn between the heading and the text it
  introduces, leaving the heading up against the report form and labeling the wrong thing.
* *Save my report* and *Send my answers* are centered. Every question in these forms is left-aligned
  against one edge, so a button on that edge read as one more row of the last group rather than as
  the end of the form.

= 1.58.1 =
* **The surveys use the width of the card.** Questions on the left, answers aligned down the right,
  prose two boxes to a row - instead of every 1-to-5 scale wrapping onto two lines inside a 208px
  column with 1,176px of card empty beside it. The layout rules now sit two classes deep, because
  the report form's own column rule is loaded after this one and a rule of equal weight lost.
* **Fixes the two conditional follow-ups, which were shown to everybody.** Giving those fields a
  `display` of their own beat the `[hidden]` rule every browser ships, so the script hid them and
  nothing happened.
* Adds a *Feedback forms* heading above them, and gives every question one treatment - a scale's
  question is a span and the rest are labels, and they were styled as two different things.

= 1.58.0 =
* **The feedback surveys, on the Student Report Card.** Four short forms under *Your report form*,
  each its own toggle: *Getting started*, *Half way*, *Finishing up*, and - for anyone who did not
  finish - *Leaving the program*. They write to the Feedback table in Airtable, one row per student,
  so a stage fills in its own columns and leaves the rest alone.
* The question set is the one settled in issue #123 after the analysis of 242 responses, and the
  reasoning is encoded rather than left to whoever edits the form next:
  * **The three anchors repeat word for word** in the first three forms - overall experience,
    confidence contributing, and how much the mentor's support is helping - because that is what
    lets a student's answers be read as a line rather than three unrelated snapshots. The test
    suite asserts they are identical across the three.
  * **Two follow-ups are conditional**, shown only when the answer above them was poor: what
    slowed you down, and what is making the hours hard to reach. Asked of everybody they come back
    mostly blank. They stay visible without JavaScript, and never vanish once something has been
    typed into them.
  * **The eight retired questions are not asked**, and a test keeps them retired.
  * **Form 3's permissions are fenced off** in a box of their own that says it is optional: sharing
    a quote publicly and being contacted about opportunities are not feedback about the program.
* Ratings are 1-to-5 radio scales with both ends named, so they work without JavaScript, from the
  keyboard, and on a phone.
* Answers are prefilled from the record and can be changed at any time; each form's summary says
  how many of its questions are answered.
* A single-select answer is checked against the choices the column actually has, so a hand-edited
  form cannot add an option to the base or take the whole submission down with it.
* Adds `feedback_table` to the settings, and `WPCPM_Airtable::create_records()`.
* Fixes a fatal in `uninstall.php`, which still required the student profile editor deleted in
  1.52.0 - cleanup would have stopped there and left everything behind.

= 1.57.0 =
* **The student sync now runs every three hours** instead of once a day, so what people see on
  their cards is at most a few hours behind Airtable rather than up to a day. The mentors sync
  stays daily: it reads one WordPress.org profile per mentor, which is the expensive half.
* **A run already in progress is left to finish.** Starting a sync wipes the state and begins
  again, which was harmless once a day and is not at three hours - a slow run would be restarted
  from the top by the next one, and a site whose runs take longer than the gap would sync forever
  without ever completing. A run whose ticks have stopped is still restarted, since that one is
  not going to finish on its own.
* Sites upgrading are moved onto the new interval. A recurring event keeps the schedule it was
  created with, so the existing daily one is replaced rather than left in place - otherwise the
  code would say three hours and the site would go on syncing daily, with nothing to show the
  disagreement.
* Renames the *Daily sync* setting to *Automatic sync* and says what it actually does now.

= 1.56.3 =
* **What a student saves on the report form now shows on their card.** Their WordPress.org profile,
  Slack name, contribution team and personal website are asked for on the form but drawn on the
  cards, and the cards read the copy the sync leaves behind - so a student who had just chosen
  *Community* was shown "Not set" until the next weekly sync, with the answer sitting in Airtable
  the whole time. Saving now carries those four back into both cached copies of the row: the
  student's own, and the one inside their mentor's list. No extra Airtable request - the values
  written are the ones just accepted from the form.
* Pins that in `bin/test-student-program.php`, including the case that looks fixed: updating the
  student's copy and not the mentor's.

= 1.56.2 =
* **Restores the notes section on a student's card.** It was dropped by accident when the report
  disclosure took its place in the card; notes are the mentor's own record of their calls and
  nothing else on the page holds them. They sit beside the details table again.
* **A report opened from a mentor's page is read only for everyone, program managers included.**
  The capability said a manager may edit any report, so a manager reading a mentor's page got live
  boxes and a *Save my report* button over somebody else's answers. Whether a report may be edited
  is now the view's decision as well as the capability's: on a mentee card it is a record, and a
  manager still edits from the student's own card.
* Read only now means there is no form at all - no `<form>`, no nonce, no hidden fields, no submit
  - rather than a form with everything in it disabled.
* The report spans the full width of the card under the details table, instead of being auto-placed
  into the notes column at half width.
* Pins all of that in `bin/test-report-form.php`, asserted on the rendered markup: every control
  disabled, no save button, and the student's own form still editable.

= 1.56.1 =
* **A student's report opens on the mentor's card instead of loading a page.** It was a link
  dressed as a disclosure, which is not the same thing: pressing it navigated. It is a real
  `<details>` now, and the body is fetched the first time it is opened.
* **New route `wpcpm/v1/report/<record>`**, which serves one student's report rendered read only.
  A program manager may read any; a mentor may read the students assigned to them and nobody else,
  checked against the same mentee list their page is drawn from - so a record they were never
  given cannot be asked for by editing a URL.
* Fetched once and kept: closing and reopening does not ask again, and a request that fails clears
  the flag so the next open retries rather than staying broken until the page is reloaded.
* `render()` is split into the disclosure and its body, so the page and the route render the same
  markup and there is no second copy of the form to keep in step.

= 1.56.0 =
* **The group sessions panel splits in two.** What is planned stays on the left with the booked
  calls - that column is what is in the calendar. Planning one moves to the right, under the
  availability panel and in a box like it, because those two are the controls that *change* what is
  in the calendar. The explanation travels with the control rather than with the list, since it
  describes what pressing it does.
* **A student's report form opens from a disclosure, not a button.** Same triangle, same wording as
  the student's own card. It is still a link rather than a `<details>` with the form already
  inside: reading a report costs an Airtable request, and rendering sixty of them on every page
  load - for the fifty-nine nobody opened - is not a page a mentor would wait for.

= 1.55.1 =
* **Group sessions really do follow the diary now.** 1.55.0 put them in the same grid column, which
  was not enough: the availability form beside them spans those rows, and a spanning item has its
  height divided between the rows it covers - so the sessions still sat as far down the page as
  the form is tall. The diary and the sessions are one box on the left now, which does not care how
  tall the column beside it is.
* The left-hand side carries its own inset, so the sessions keep the margin the booked calls have.

= 1.55.0 =
* **A mentor can read their student's report form.** The button in the student's row linked to the
  Airtable form; the answers are on this site now, so the row offers *View report form* and the
  card shows it read only - `user_can_edit()` is false for a mentor, so it renders as a record
  rather than as something they could change.
* **Only the card that was asked for loads one.** Reading a report costs an Airtable request, and
  doing that for sixty cards on every page load would not be a page anybody waits for. The link
  carries the record and comes back to the same card.
* **Group sessions sit under the diary rather than under both columns.** An open availability form
  is tall, and spanning the row pushed the sessions the whole height of it down the page, leaving a
  column of white beside them.
* **"24 fields" is gone from beside "Your report form".** It was there to say how much was behind
  the disclosure, and what it said was "twenty-four things to do" - the opposite of the reason the
  form is grouped and headed at all.

= 1.54.1 =
* **Fixes the last hint in the project column falling through the bottom of the pair**, under the
  rule that follows it. The textareas there were stretched to `min-height: 100%` - right when the
  description was the only thing beside the team list and had to fill it, wrong once three
  questions were stacked in that column, because a percentage of an auto-height box resolved
  against the whole row. They take their own height now.
* **The published schedule sits under the availability toggle again, not under the open form.** It
  has to be readable with the form shut, which rules out the body, and it belongs under the
  control rather than over it - so it goes inside the summary, under the label, which is the one
  place that is both.

= 1.54.0 =
* **"Meetings and discussions you took part in" joins the column beside the team list**, under the
  project description and the post about choosing it. Three questions about the project in one
  column, with the tall list of teams beside all of them.
* A pair can now hold a **stack**: one cell of the pair with however many fields belong in it.
  Spanning the team list across N grid rows divided its height between them, so each question
  floated a third of the way down the column instead of following the one above it - this is one
  cell holding a column, which does not care how many questions there are.
* **The availability toggle sits above what it publishes**, and the panel takes the same border,
  radius and inset as the booked calls beside it, so the two halves of that section read as one
  thing rather than as a list next to a panel.

= 1.53.0 =
* **"Link to the Post 'Reflection: Choosing Your Team and Project'" moved beside the team**, under
  the project description. The team list is a column of its own and the two questions about the
  project now stack next to it.
* **The five course marks are headed *Enter your final grade*.** It is the one instruction that
  applies to all of them and it was nowhere on the form.
* **"Optional courses" moved under its three fields as a note.** Nothing had to be done for those
  courses, which is a thing to say about the answers rather than a name for them.
* **The availability disclosure is the control group sessions uses** - a plain summary with its own
  triangle, not a bar with a chevron bolted to the end. Two disclosures a few inches apart on one
  card should be the same thing. What is published moves out of the summary and above it, so it
  stays put whether the form is open or shut.

= 1.52.1 =
* **A divider opens the run of reflection links in Project**, under the contribution team and the
  project description. The two halves at the top are what a student is doing; everything below is
  what they did, and the two ran together. On the 50-hour track the same rule falls in the same
  place, above the meetings and discussions.

= 1.52.0 =
* **"Complete one of the following courses" sits under the three user levels**, set as a field
  hint. It was a heading over them reading *Minimum 1 of the following courses* - but it is a
  condition on the three answers, not a name for them, so it belongs where the other notes about
  filling something in belong.
* **The five course marks open with the same rule** the lessons below them do. They started a
  section of their own and had nothing to mark it, so they read as a continuation of the two
  contact questions above.
* Two new things a field can declare: `divider`, which opens a section with a rule and no heading
  where the labels already say what the run is, and `note`, which writes a line under a run rather
  than a heading over it.

= 1.51.2 =
* **The lesson headings inside a group look like headings.** *Minimum 1 of the following courses*,
  *Optional courses* and *Create your personal website* were set smaller and lighter than the field
  labels they introduce, so they read as a stray line of text and the fields under them looked like
  they belonged to whatever came before. Each now opens its section with a rule and takes the same
  uppercase tracking every other heading on the card uses - one step below the group's own legend,
  so the order reads group, lesson, field.
* The space says it too: generous above the rule, tight under the heading, so a heading sits with
  what it introduces rather than floating between two runs of fields.

= 1.51.1 =
* **The number boxes are the width of the answer.** 52px, which fits 100 and nothing more. The
  spinner arrows go with it - at this width they would sit on top of the number, and nobody steps
  a course mark up one at a time.
* **The three user levels line up with the marks above them.** They were wrapped in a paired row,
  and a pair makes its own grid - `auto-fit` collapsed it to three tracks where the group has
  four, so its boxes sat between the columns rather than in them. They are ordinary fields in the
  group's grid now; the heading above them is what keeps the three together.
* **Every row of the team list is the same height**, whether the team's name fits on one line or
  two, with more space between rows. Measured rather than eyeballed: all 25 rows are 36px.

= 1.51.0 =
* **Every number box is the same width, and narrow.** The widest answer any of them takes is three
  digits, and they were as wide as the column they sat in.
* **The question sits beside the box rather than above it.** A mark sheet is a list of names with a
  number against each; a two-character answer under a three-line label was mostly label. The
  columns are wider to suit, so the group still reads several to a row. Each field is capped at
  24em, so a box in a wide column stays near the question it answers.
* **The gap between a team's icon and its name is the same on every row.** The Dashicon glyphs are
  not all the same width, so the icon now sits in a fixed box of its own with the glyph centered in
  it.
* The hours box takes the same width as the rest, so the one number outside the form matches the
  twenty inside it.

= 1.50.1 =
* **The hours box is the height of every other number box.** Its row was set to `stretch`, so the
  input grew to the height of the button beside it - and the button was tall because "Save hours"
  had wrapped onto two lines. The button no longer wraps, and the two now match each other and the
  five grade boxes below them.
* **The project description starts on the same line as every other right-hand field.** Its pair was
  split 3:4 where every other pair is halves, which left the column a little to the left of the
  ones above it. Measured rather than eyeballed: all three right-hand columns now begin at the
  same offset.

= 1.50.0 =
* **Fixes the contribution teams scattering across the row.** Every field in this form was wrapped
  in a `<p>`, and **a `<p>` cannot contain a `<fieldset>`** - the parser closes the paragraph the
  moment one opens, so the checkbox list and the hint after it stopped being part of the field and
  became loose items in the grid. The team block is a `<div>` now. This is why the list sat beside
  its own label, and why the project description never moved up beside it.
* Two collisions the fix exposed, both from the list finally being inside `.wpcpm-field`: the
  form's `label { display: block }` stood every checkbox above its own name, and its
  `input { width: 100% }` made each checkbox as wide as its column. Both are answered rather than
  worked around - a check is a flex row, and its box is `width: auto`.
* **Team icons beside the team names**, the same ones the student's card and the mentor's table
  show, so a team is recognisable by its mark and not only by reading the name.
* **The hours box takes the report's own controls**, so the one number outside the form does not
  look like a different kind of field to the twenty inside it.
* The reflection links say what they are: *Link to the Post "Reflection: Choosing Your Team and
  Project"*, *"Your First Contribution"*, *"Halfway Check-In"*, and *Link to a WordPress event you
  have participated in (online or in person)*.

= 1.49.1 =
* **The paired fields in 1.49.0 never actually paired.** The rule giving a URL or a paragraph the
  full row was a descendant selector, so it also caught the fields *inside* a pair and told each of
  them to span it - the two halves stacked, and the pair was a pair in the markup only. It applies
  to the fields the group places itself now; a pair sets its own columns. Slack sits beside the
  WordPress.org profile, the reflection post beside the website, and the project beside the team.
* **The three WordPress User levels are one lesson**, headed *Minimum 1 of the following courses*
  and kept on a row together. They were three separate questions the grid packed wherever they
  fit, which left Advanced stranded on a line of its own.
* **The hours box is a box and a button on one line**, with the label over them and the hint under.
  It was drawn through the form's field renderer, which puts label, input and hint in one block and
  left the Save button an outsider beside all three.

= 1.49.0 =
* **Hours moved to *My course*, beside the button**, which now has two columns. It is the one
  number a student updates without having anything else to report, and it was the first question
  behind a disclosure holding twenty others. The box is the width of the answer now rather than
  the width of the card.
* **Fields that belong together share a row.** The two contact lessons, the website and the post
  about building it, and the contribution team beside the project it is for. The group packs
  whatever fits into a row, which is how the Slack box ended up in the middle of a run of course
  marks - a pair is wrapped now, so it stays a pair.
* **The team checkboxes run across rather than down.** Two dozen teams in one column was most of a
  screen before the next question.
* Renamed, to the program's own wording: *What you contributed* is **Describe your contribution
  project**, *Your personal website* is **Your personal website URL**, and the reflection post is
  **Link to the Post "Reflection: Building Your Personal Website"**.

= 1.48.0 =
* **The report form asks the three questions the profile editor used to.** *Your WordPress.org
  profile* and *Your Slack name* open Onboarding, where both course forms ask them, and the personal
  website was already there - which meant it was editable from two controls writing one Airtable
  column, the thing that had just been fixed for contribution teams. One question, one place.
* **The inline profile editor is gone**, with its handler, its validation and its flash message.
  *My profile* is a record now: the same details, read from the program, with nothing to press. A
  student changes them on the form, on the same page, a section further down.
* Nothing was lost with it. The team validation it owned moved with the question in 1.46.0, and
  `bin/test-handlers.php` exercises the same hostile shapes against the form's handler instead.

= 1.47.0 =
* **Conflict resolution is asked on both courses.** It was on the 50-hour track alone, which was
  the 50-hour form having been built first rather than a difference between the two. On *In Sensei*
  it sits between the voice course and the three user levels, the order that form uses.
* **Two lessons inside Onboarding are headed** - *Optional courses* and *Create your personal
  website* - so a mark for a course nobody had to take does not read as a missing answer, and the
  website pair reads as the lesson it belongs to rather than as more of the list above it.

= 1.46.0 =
* **The report form is grouped the way the Airtable form is** - *Total hours*, *Onboarding*,
  *Project*, *Wrap-up* - rather than by the kind of field each question happens to be. A student
  who has filled the Airtable form in before finds the same shape, and the two can be read side by
  side while both exist. The personal website sits in Onboarding on the long course and under
  Wrap-up on the 50-hour one, which is where each form has it.
* **Contribution teams are asked for on the report form again**, at the head of *Project*, above
  what you contributed. They came off the form in 1.45.0 on the reasoning that two controls writing
  one Airtable column invite two answers - which stands, so the profile editor no longer offers
  them. One question, one place, and that place is now the form the question belongs to.
* Removed the "Fill in what you have; you can come back and add the rest" line above the form. It
  said nothing the form does not.
* URLs take a full row like the prose fields do. A URL in a 13em column is as unreadable as a
  paragraph in one.

= 1.45.0 =
* **The report form is a disclosure, and its fields are grouped.** Twenty boxes in one run is a wall
  rather than a form; grouped into *Your hours*, *Course grades*, *Additional courses*, *Your
  project*, *Taking part* and *Your posts*, it reads as a few short questions and a student can
  answer the part they came for. The numbers sit several to a row because they are two characters
  wide; the prose takes the full width. Closed by default - it opens itself when there is a message
  to read, because a "Saved" behind a closed disclosure is a message nobody sees.
* **Contribution teams are no longer asked for on the report form.** They are chosen once, in *My
  profile*, and a second control writing the same Airtable column invited two answers to one
  question.
* **The sponsor company is off the form**, pending the Sponsors module that will own it. The
  Sponsors catalog the sync now builds stays, because that module will need it.
* **Removed the "Open the full form" link.** The fields *are* the report now, and a second route to
  the same record invited the same thing to be filled in two ways.
* In Sensei is 20 fields and In Sensei 50h is 8. `bin/test-report-form.php` pins both lists, and now
  also asserts that every field lands in a declared group - a field with an unknown group would
  render nowhere at all, invisible and impossible to fill in.

= 1.44.0 =
* **The Report form section is the report form now**, filled in on the Student Report Card rather
  than only linked to - and it differs by track: twenty-two fields for *In Sensei*, ten for
  *In Sensei 50h*, with the 50-hour course asking for a final project report and the conflict
  resolution grade that the longer course does not, and none of its reflection posts.
* **Hours and the grades are the student's to type.** They are marked elsewhere and copy the score
  across, so this records a result rather than deciding one.
* Values are read **live from Airtable**, cached for five minutes and cleared on save. The sync does
  not carry these fields, and adding them to it would mean a form showing "Not set" for everything
  until the next run - the trap that hid *Field of study* on every student card.
* Every value is validated by type before it goes anywhere: a grade takes digits between 0 and 100
  and understands a comma decimal, an empty box **clears** the column rather than being refused,
  and an unreadable one is named in the message rather than saved as zero. One bad answer no longer
  costs the other twenty-one - an Airtable PATCH fails whole.
* Linked-record fields - *Main Contribution Team* and *Company* - are checkbox lists validated
  against catalogs the sync builds, so a hand-edited form cannot write an unknown link.
* **Sponsors is a third lookup table**, for the Company field; `LOOKUPS_VERSION` moves to 3, so a
  site upgrading refetches the catalogs on its next sync. Settings gain the Sponsors table and its
  name field.
* A mentor can read a student's report but not edit it: the report is the student's own account of
  their work. A program manager can, for a student locked out of their account.
* The prefilled Airtable form stays, below the fields, as a second route.
* Adds `bin/test-report-form.php`, which pins both field lists by name - Airtable exposes no way to
  read a view's visible fields, so the lists are maintained by hand and would otherwise drift in
  silence.

= 1.43.2 =
* **Actually fixed that warning.** Asking `get_users()` for `'ID'` is documented to return a flat
  list of IDs, and on this site it returns `stdClass` rows regardless - something in the stack
  filters the query - so 1.43.1 moved the `intval()` from core into the plugin rather than removing
  it. `WPCPM_Roles::id_of()` now resolves an int, a numeric string, a row object or a `WP_User`
  without assuming which arrived. Verified by rendering all four dashboard paths with an error
  handler attached: zero notices.

= 1.43.1 =
* **Fixed a PHP warning on every Student Report Card render.** Looking a student's mentor up asked
  `get_users()` for whole rows, and on this stack `WP_User_Query` hands those to core's user-meta
  cache as raw objects - so `update_meta_cache()` tried to `intval()` one and warned. Both lookups
  now ask for a flat list of IDs and hydrate what they need. Found by rendering the four dashboard
  paths with an error handler attached rather than by reading the page.

= 1.43.0 =
* **New: group sessions.** A mentor announces a session - date, time, length, how many places and
  what it is about - and their students join it. An office hour rather than a slot: it is not carved
  out of the weekly hours, and a mentor can run one at a time they would never offer privately. It
  **does** block that time from one-to-one booking, so nobody books them over it.
  * Students join and leave from *My mentor call*; leaving frees the place. Joining counts towards
    the mentor's per-student limit on upcoming calls, because an upcoming session is one.
  * Everybody who joins gets a calendar invitation, the 24-hour reminder goes to all of them, and
    canceling the session tells everybody on it.
  * **One note for the whole group.** The mentor writes it once and it appears on every attendee's
    card, counts for each of them in the triage - so nobody who attended is left in *Need a call* -
    and one deletion removes it from everyone.
  * Built on the existing call post type rather than a second one, which is why the diary, the
    reminder sweep, the slot blocking, the cancellation mail and the ICS builder needed no changes.
    A call with no capacity marked is still a one-to-one call, so nothing was migrated.
* **The Student Report Card's "My course and report form" is two sections**, *My course* and
  *Report form*, stacked. One section holding two buttons read as a single task with two links
  rather than the two separate things a student does.
* **A student can select several contribution teams.** Airtable's field is a linked record and
  already took a list, so this is a checkbox list rather than a single select - visible at once and
  usable on a phone. Every submitted ID is checked against the catalog, so a hand-edited form cannot
  write an unknown link.
* **"Accessibility needs" now reads "None" rather than an amber "Not set" when it is empty.** A
  blank there is the student's answer, not missing data, and flagging it asked mentors to chase
  something already settled. Fields may now declare what their blank means.
* **A student's row heals itself from the mentor's copy.** Two syncs write two caches of the same
  student and are not run together, so whichever has not run since a field was added showed "Not
  set" for data sitting in the other cache - which is what happened to *Field of study* on every
  student card while 546 of 558 mentor rows had it. The student's own value always wins; the
  mentor's copy only ever fills a blank.
* Adds `bin/test-group-sessions.php` and `bin/test-student-program.php`, and listed `study` and
  `access` in both syncs' opening state - they auto-vivified, but the asymmetry with `tutors` is
  what made a stale cache read as a code difference.

= 1.42.0 =
* **Three program guides**, one per audience, in `docs/`: a student guide, a mentor guide that
  contains the whole student guide, and a program manager guide that contains both plus the
  wp-admin walkthrough - every screen, every setting, the access levels, the sync and a
  what-to-check-when table. Each guide is complete on its own because the access levels do not
  nest: a mentor cannot open a Student-level page, so linking to it instead of repeating it would
  send them to the restricted notice.
* **`bin/build-docs.php` assembles them from one set of sections**, so a section used by more than
  one guide is written once. It emits Markdown for reading in the repository and block markup for
  the published pages, resolving each image reference differently for the two.
* The guides are published at `/student-guide/`, `/mentor-guide/` and `/program-manager-guide/`,
  gated to Student level, Mentor level and Administrators only.
* Screenshots are mockups built from the plugin's own markup and the theme's stylesheets with
  invented people, not captures of live Report Cards - real ones carry students' names, emails,
  photos and call notes, and these documents are read by everybody on the program.

**Fixed while writing them**, all three found by documenting what the code actually does:

* The Overview screen said "The program in four modules" and the Modules screen "the four audiences
  above". Both have been wrong since Sponsors was added.
* The Header notices tool described its audiences as "students, mentors, institutions or
  administrators", which has not included sponsors since 1.41.0.
* This readme still described notices as posts edited in the block editor. They have been classic
  editors saving to one option since 1.22.0.

= 1.41.0 =
* **New module: Sponsors**, with a `wpcpm_sponsor` role cloned from Subscriber and a
  `wpcpm_view_sponsor_content` marker capability, wired in exactly like the other audiences -
  it appears in the admin menu, Administrator is granted its capability on activation and loses
  it on uninstall, "Sponsor level" joins the access control in the editor, header notices can be
  aimed at Sponsors, and uninstall moves sponsor accounts back to Subscriber. Like Institutions,
  the module registers its role and reserves its screen; sponsor-facing functionality is not
  built yet.
* **The role schema version moved to 2**, so the new role reaches sites that update by dropping
  in files rather than by re-activating the plugin.
* **Administrator's capabilities are now derived from the roles** instead of being listed by
  hand in two places. Adding an audience meant remembering to grant its marker capability on
  activation *and* remove it on uninstall, and missing the second left the capability behind on
  a site that had removed the plugin.
* Adds `bin/test-roles.php`, which asserts the wiring a new audience needs rather than any one
  behavior: unique prefixed slugs, one marker capability each, grant and removal reading the
  same list, the module loaded and registered, and the notice audience actually tested. It loops
  over the roles, so the next audience is covered the day it is added.

= 1.40.1 =
* **"Updates" is now "Program updates and announcements"** on both Report Cards. One word left it
  ambiguous next to WordPress's own update notices; the heading now says what the column holds.

= 1.40.0 =
* **Updates now lead the Resources section, on the left.** What is new changes; the guide and
  the assistant do not, and a fixed pair of buttons in the first column trains people to skip
  the half of the section that is different every time they open the page. Swapped in the
  markup rather than turned around in CSS, so what a screen reader hears is what the page
  shows.
* **The sentence under the "Need help?" button follows the button again.** It pinned itself to
  the bottom of its column, which is as tall as the updates beside it - so on a card with a few
  announcements the sentence sat a long way under the buttons it describes and read as
  belonging to nothing.

= 1.39.2 =
* **My course and report form moved above My mentor call** on the Student Report Card. The two
  buttons a student comes to the page to press were at the foot of it, under a section tall
  enough - a month grid beside a day's worth of times - to push them off the screen. Order is
  now My profile and My mentor, then the course and report form, then the calendar.

= 1.39.1 =
* **"Need help?" answers read as prose again.** Providers answer in Markdown whichever way the
  instructions are worded, and `wpautop()` knows nothing about it - so an answer arrived with
  literal `**During weekly syncs:**` around every emphasis and a column of asterisks where a
  list belonged. Bold is now bold and bullets are a real list, in the panel, the block and the
  admin preview alike. Only those two constructs are handled: anything more is a Markdown
  parser, and a wrong one is worse than none.

= 1.39.0 =
* **The Updates column now shows whose card it is, not what the viewer may read.** A program
  manager may read every access level, so mentor announcements were appearing on the Student
  Report Card and student ones on the Mentor Report Card whenever a manager looked at either -
  and a manager had no way of seeing the list a student actually gets. Each card now lists
  Public plus its own audience's level, the same question the "Need help?" button asks.
* The reader's own permission is still checked underneath, so the audience can only narrow the
  list, never widen it: a student sent a mentor-audience render still sees nothing extra.

= 1.38.0 =
* **The Resources section is now two columns: Resources on the left, Updates on the right.**
  Updates lists the newest posts in the *Updates* category, newest first, with a link to the
  category archive when there are more than the column shows.
* **Who sees which update is decided by the post's own "Program access" level.** Public reaches
  everybody; *Student level* reaches students; *Mentor level* mentors; *Institution level*
  institutions; *Administrators only* nobody else. Program managers read every level, as
  everywhere else in the plugin. Enforced twice - by the existing query filter and again on
  every post the column is about to list - so a bypassed query filter cannot leak an
  announcement.
* The example question in the question box is now *"How does the WordPress Credits Program
  work?"*, which any audience could ask, rather than a mentor's onboarding question.
* Shortened the note under the button to "Ask anything about the program or WordPress itself,
  and get an answer."
* No category called *Updates* means an empty column that says so, not a broken one. The plugin
  does not create the category: it does not own the site's taxonomy.

= 1.37.0 =
* The Slack logo in the Resources section is now exactly as tall as the buttons beside it, so
  the three read as one row.

= 1.36.0 =
* The Slack logo in the Resources section is now a plain link rather than a button: no border,
  no fill, just the logo. A box around a logo fights the logo, and the artwork reads as
  somewhere to go on its own.
* Drawn a little larger to make up for having no button around it.

= 1.35.0 =
* The Resources section's Slack button now carries Slack's published logo - the four-color mark
  and the "slack" wordmark together - taken from Slack's own brand asset rather than drawn here.
* Still exactly the height of the labeled buttons beside it, scaled from the logo's own
  proportions so it is never stretched.

= 1.34.0 =
* The Resources section on each Report Card now opens with a Slack button carrying Slack's own
  mark, before the guide: the students channel on the Student Report Card, the mentors channel
  on the Mentor Report Card.
* Icon only and the same height as the labeled buttons beside it - 54px either way - and
  outlined rather than filled, because Slack's mark keeps its own four colors and needs a
  light background to read against. It is named for screen readers, which get nothing from an
  icon.
* This is the one brand mark the plugin ships. `WPCPM_Icons` otherwise draws its own line
  icons on purpose; Slack's guidelines permit their mark for pointing at Slack, so it is
  reproduced unmodified and kept out of the line-icon set so it cannot be used as one.
* The two dashboards no longer filter the section through `wp_kses_post()`, which strips
  `<svg>` outright and would have left an empty button. A check now fails if either starts
  doing so again.

= 1.33.0 =
* The Resources section on each Report Card now links that reader's own handbook guide, before
  the "Need help?" button: **Student guide** on the Student Report Card and **Mentor guide** on
  the Mentor Report Card. Filled rather than outlined, and first, because the guide is the
  thing to read and the assistant is for when it has not answered the question - the same
  relationship "Open your course" has to "Open your report form".
* The guide shows whether or not an AI provider is configured, and whether or not this
  audience may ask questions. Those govern the button beside it and nothing else; hiding a
  handbook link because an API key is missing would make no sense to anybody looking at the
  page.
* The "Need help?" button requires a provider again, so it can no longer open a panel that
  has nothing to answer with.

= 1.32.0 =
* **Citations now show the actual page, not just the domain.** Google returns an opaque
  redirect and gives only the hostname, so the list read "wordpress.org" four times over.
  Following each redirect one hop - about 0.2 seconds apiece - yields the real address, which
  is now shown under a name taken from the page itself: "Certificate graduation -
  make.wordpress.org", with the full path beneath it. Links go straight to the page rather
  than through Google.
* That also makes the site check stronger: it is now made against where the page actually is,
  rather than against a label the provider supplied. A citation labeled wordpress.org that
  resolves somewhere else is refused. A redirect that cannot be followed still yields a
  citation, named by its host.
* The same page cited twice arrives as two different redirects; it is now shown once.
* The privacy note is prefixed "NOTE:" and set in italic, in the panel and on the page.

= 1.31.2 =
* **Fixes a busy AI service being reported as a retired model.** "This model is currently
  experiencing high demand" was matched on the word "model" and turned into "no longer
  available - change it in the plugin settings", which sent people to change a setting that
  was correct. Failures are now told apart by HTTP status, plus a short list of unmistakable
  phrases for the retired case, because Google has answered 404 for one retired model and 400
  for another.
* A reader now gets the right advice for each: busy means try again in a minute, a refused
  request points at the API key, and only a genuinely unavailable model sends anybody to the
  settings. The provider's own wording is kept alongside either way.
* **Retries once when the service is busy.** "High demand" is transient and fails within a
  second or two, so there is room to try again inside the same request rather than asking
  somebody to press the button again. Only on a fast failure - after a slow one there is no
  time left, and a second attempt would only trip the browser's own limit.

= 1.31.1 =
* **Fixes answers timing out.** The provider was given 25 seconds; measured against this
  site's own key, three ordinary questions took 9.4, 18.7 and 24.1 seconds, so the limit was a
  coin toss rather than a margin and the failure was a cURL 28 with no answer. Raised to 60.
* **The panel shows a progress bar and a running count of seconds while it waits.** A
  ten-to-twenty-five second wait behind a line of static text reads as a page that has
  stopped. Indeterminate on purpose - nothing reports how far through a web search is, and a
  bar that pretended to know would stall at 90%. It also gives up on its own after 75 seconds
  rather than spinning for ever.
* **Corrects settings text that described a design the plugin no longer has.** Four claims
  were false once the local copy was removed: that there is a private copy of the
  documentation, that it works with no provider at all, that nothing you type leaves the site,
  and that there is a daily refresh keeping an index. A check now fails if any of them
  reappears.
* Removes the note about contact details coming from a mentor's WordPress.org profile.

= 1.31.0 =
* **Google AI Studio is the only answer provider.** The OpenAI-compatible path, the endpoint
  field and the table of free services are gone; a stored provider that no longer exists is
  migrated across. Google's is the one that searches the web for free and returns the
  citations this arrangement depends on.
* **Fixes answers arriving with no citations and marked unverified.** The token ceiling was
  800, and Gemini returns `groundingMetadata` *empty* when a grounded answer is cut off - so
  the limit was not shortening answers, it was silently destroying every source. Raised to
  2048.
* **Fixes the citation filter reading a field that does not exist.** The API documents the
  source domain as `web.domain`; it actually arrives in `web.title`, with an opaque redirect
  as the URI. The filter read `domain`, found nothing, and would have refused every real
  citation. It now reads either, and refuses anything it cannot place on one of the four
  sites.
* The default model is `gemini-flash-latest`, an alias. Both `gemini-2.0-flash` and
  `gemini-2.5-flash` were retired during development, each time leaving sites with a refused
  request and no answer; an alias cannot be retired out from under a site. Sites on a retired
  default are moved across automatically, and a model chosen by hand is left alone.
* A provider error mentioning the model now says the model needs changing, instead of
  suggesting you try again - which for a retired model would never have worked.
* **Fixes the Resources section never appearing on the Student Report Card.** Choosing
  "Students and institutions as well" changed nothing, because the section had also been
  removed from that page outright - two mechanisms for one decision, and the setting lost. The
  audience setting is now the only authority.
* Removes the note about contact details coming from a mentor's WordPress.org profile.

= 1.30.1 =
* **Fixes settings that would not save.** The save handler read from a hand-written list of
  field names, and twenty-one settings the form renders were missing from it - including the
  AI provider and its API key, the whole mentor-checker card, the linked-table names, past
  student statuses and the student inactive rule. Those fields rendered, accepted what you
  typed, posted it, and discarded it without a word.
* The list is gone. The handler now derives the fields from the settings defaults, so adding a
  setting can no longer mean forgetting the one place that lets it through.
* New `bin/test-settings.php` drives the real save with a real request and fails if any
  rendered setting does not survive the round trip - plus the awkward shapes: an unticked
  checkbox, the masked API key being posted back, an unknown provider, and a non-http endpoint.

= 1.30.0 =
* **Need help? no longer keeps a copy of the documentation.** The AI provider searches
  wordpress.org, make.wordpress.org, learn.wordpress.org and developer.wordpress.org itself.
  Gone with it: the passage table, the resumable sync, two cron hooks, the progress bar, the
  per-source switches and about 1,500 lines of retrieval code. Nothing is stored, so nothing
  refreshes and nothing goes stale.
* **What that costs, stated plainly.** With no provider configured there is now no answer at
  all - there is nothing left to fall back on - and the screens say so rather than returning
  an empty box.
* **Two safeguards in place of the guarantee.** Google's search tool has no site filter, so
  the sites are named in the system instruction and every citation that comes back is checked
  against them: anything from elsewhere is not shown, and an answer citing nothing from those
  sites is **marked as unverified** in the panel, on the page and on the admin screen. The
  host check matches on the host's tail, so `developer.wordpress.org` counts and
  `wordpress.org.example.com` does not.
* Gemini's default model is now `gemini-2.5-flash`, which grounds noticeably better than
  2.0-flash and is on the same free tier. The OpenAI-compatible provider still works and reads
  citations where the service returns them - OpenRouter's `:online` models and Perplexity do;
  a plain chat model returns none and its answers are marked unverified.
* Uninstall removes everything every version of this module ever created, including the table
  and schedules belonging to classes that no longer exist. A check in `bin/test-handbook.php`
  fails if any of those names is dropped from the removal path.

= 1.29.1 =
* Removing the plugin now removes everything Need help? created. Three things were being
  left behind: the per-person rate counters, the posts an earlier version stored pages in -
  invisible to `get_posts()` because that post type is no longer registered - and the
  assistant's own page. The page is deleted only when nobody has written on it.
* A check in `bin/test-handbook.php` now fails if the module writes an option, transient,
  table or cron hook that the removal path does not name. The mistake it catches is a
  forgotten line, which nothing else would surface until somebody deleted the plugin.

= 1.29.0 =
* **Need help? now answers from all of the WordPress documentation, not just one handbook**:
  make.wordpress.org's team handbooks, Learn WordPress courses and lessons, the
  documentation site, the nine developer handbooks and the wordpress.org pages - including
  wordpress.org/education/. Around 3,200 pages. Each source is switched on or off on its own
  screen, and switching one off removes what it contributed.
* Two things are left out on purpose and can be added if wanted: developer.wordpress.org's
  code reference - 12,230 functions, hooks, classes and methods, four times everything else
  combined - and make.wordpress.org's meeting notes.
* **A real search index.** Passages now live in their own table with a MySQL full-text index,
  which narrows thirteen thousand of them to a couple of hundred candidates before BM25
  re-ranks those in PHP. Holding the whole corpus in memory was right for one handbook and
  an out-of-memory error at this size.
* **A progress bar, because the first read takes minutes.** The read happens in slices and
  is resumable: the browser advances it while somebody is watching, cron advances it when
  nobody is, and it survives leaving the screen. It reuses the plugin's existing progress
  component rather than adding a second one.
* Everything user-facing is called **Need help?**. On the Mentor Report Card it is a
  **Resources** section built from the same markup as "My course and report form".

= 1.28.1 =
* The assistant is called **"Need help?"** everywhere it appears.
* **Mentors and program managers only, by default.** The handbook describes running the
  program rather than being on it, so students no longer see the assistant unless somebody
  widens the audience deliberately - the setting still offers students and institutions, or
  anybody logged in, or managers alone.
* Removed from the Student Report Card entirely. Restricting the audience would have hidden
  it from students anyway, but a manager inspecting a student's card would still have seen it
  on a page that belongs to the student. It lives on the Mentor Report Card.
* The button wears the plugin's own `wpcpm-button` classes, so the companion theme's
  treatment of the course and report buttons covers it rather than there being a second kind
  of button on the same card.

= 1.28.0 =
* **The handbook assistant is no longer a page.** It opens in a slide-over panel from "Ask
  the handbook" in the site header, and from a prompt at the foot of both Report Cards.
  Questions arise while somebody is looking at a student record, not on a page they have to
  remember exists - and the answer now appears beside what they were reading instead of
  replacing it.
* Answers arrive over a REST endpoint, which makes the same access decision the page does:
  logged out, outside the audience, or the assistant switched off all refuse it.
* **A new OpenAI-compatible provider**, so Groq, OpenRouter, Cerebras, Mistral, Together and
  GitHub Models all work with one implementation. Trying a different free service - or a
  different model on the same one - is now two settings and a key rather than new code. The
  settings screen lists four services with a working endpoint and model for each.
* The rules the model must follow are sent as a system message rather than folded in above
  the extracts, which chat models follow noticeably better. Gemini gets them as a
  `systemInstruction` for the same reason.
* No page is created on activation any more. An existing one keeps working and the tool
  screen says so, in case you would rather delete it.
* The inline block submits back to whatever page it is on, so it works anywhere and needs no
  page of its own - and it carries the rest of the query string with it, so asking a question
  from a dashboard does not lose which student was being looked at.

= 1.27.0 =
* Switching the handbook assistant off now removes it from the site rather than leaving a
  page that renders nothing. The page is unpublished, so it drops out of navigation menus and
  the sitemap and has no URL to land on, and the shortcode renders nothing anywhere for
  anybody - a manager included. Switching it back on republishes the same page, with its slug
  and anything written on it intact.
* A page unpublished by hand stays unpublished. Only a *change* of the setting moves it, so
  the plugin never overrules an administrator who did it deliberately, and upgrading never
  moves a page at all.
* **The admin section "Tools" is now called "Modules"** - the menu item, the screen and the
  Overview heading. The page slugs are unchanged, so existing bookmarks still work.

= 1.26.0 =
* **New: the Education Handbook assistant.** A private question box over a synced copy of the
  WordPress Education Handbook, for logged-in people on the program. Ask it something and it
  finds the handbook sections that answer it, quotes them, and links back to make.wordpress.org.
* The handbook is read through the REST API that make.wordpress.org already publishes - no
  scraping - and split at the headings its authors wrote, so a question about one thing gets
  the section about that thing rather than a page covering five. 58 pages become 219
  answerable sections. Refreshed daily; pages that have not changed are skipped.
* Ranking is Okapi BM25, computed in PHP at the moment a question is asked. There is no
  index to keep in step and nothing to go stale, because the corpus is small enough that
  scoring all of it is cheaper than maintaining an index of it.
* **It works with no AI provider at all**, and that is the default: answers are quoted
  straight from the handbook and nothing you type leaves the site. Setting a provider and key
  in Settings has the answer written in prose instead, grounded strictly in the retrieved
  sections and told to admit when the handbook does not cover the question. Google AI Studio
  (Gemini) ships as a provider; `wpcpm_handbook_generate` accepts others.
* Whichever provider is on, the quoted answer is always produced first, so a provider that
  is down, misconfigured, rate-limited or out of quota degrades the answer instead of
  removing it. Per-person hourly and site-wide daily ceilings keep a free tier from being
  spent in an afternoon.
* Switchable on and off in Settings, with its own audience setting: students, mentors,
  institutions and managers by default, or anybody logged in, or managers only. Never anybody
  logged out, whatever the setting says, and the shortcode refuses to draw for a visitor even
  on a public page.
* The tool screen shows what is stored, when it was last read, where people ask, and a
  try-a-question box that shows exactly what somebody on the program would get.

= 1.25.2 =
* Recovers header notices that stopped appearing after 1.24.0. Moving notices off the
  block-editor post type read the post and nothing else, so an audience whose post had been
  created empty lost sight of text that was still sitting in the settings option from before
  any of this existed. The recovery now falls back to that older copy.
* The recovery is a revision counter rather than a one-shot flag, so a site it has already
  half-finished can be revisited - the same lesson the page-title rename learned. Anything
  written in the current editor always wins, so a rewritten notice is never reverted.

= 1.25.1 =
* Fixes mentors and students who are linked to an Airtable record but do not hold the
  Mentor or Student role still landing on the wp-admin dashboard. Both redirects tested the
  role alone, while everything else in the plugin - including the toolbar link to the page -
  counts the record link too. The result was an account the plugin recognized as a mentor
  everywhere except the one place that would have taken them to their page.
* Somebody whose mentoring has ended is still not redirected. Going inactive removes the
  role and leaves the Airtable link in place on purpose, and the page it would send them to
  has nothing on it.
* Administrators are unaffected. Starting from the wider test brings in administrators the
  sync has linked to a mentor record, and the existing capability exclusions keep them in
  wp-admin where they need to be.

= 1.25.0 =
* **Mentors and students are now actually redirected to their Report Card when they log in.**
  They always ended up there, but by way of the wp-admin dashboard: the `login_redirect`
  filter stepped aside whenever a destination had been "requested", and core's login form
  carries a hidden `redirect_to` whose default value is the admin URL - so it stepped aside
  on every single login and never redirected anybody. The `admin_init` fallback covered for
  it one hop later, which is why nothing looked wrong.
* The admin root now counts as "nowhere in particular", so a real destination is still
  honored: a mentor or student bounced off gated content through the login form still lands
  on the page they asked for, and so does anyone sent to a specific admin screen.
* `WPCPM_Request::is_explicit_redirect()` holds that decision once, rather than the same
  subtle test being written out in both dashboards where one could be fixed and the other
  forgotten.
* New `bin/test-login-redirect.php`, driving the filter with the arguments `wp-login.php`
  really passes rather than the ones that would agree with the old code.

= 1.24.2 =
* Fixes "Email me the mentor invitation" sending the student invitation. The two buttons post
  the audience, and the handler was reading it from the query string, so it fell back to
  `student` whichever one was pressed. `WPCPM_Request` gains a `posted_key()` to go with the
  `posted_id()` it already had.
* `bin/check-references.php` now also reports a `$_GET` read inside a form handler. This one
  could not fail loudly - the read returns the fallback and the feature carries on doing the
  wrong thing - so it is worth a static check rather than a hope.

= 1.24.1 =
* Fixes the sample invitation printing the same address twice. WordPress puts two URLs in
  that email - a one-use reset link carrying a key, then the plain login page - and the
  sample stood the login URL in for both, so it looked like a duplicated link. The stand-in
  now keeps the real shape and is visibly an example. A real invitation was never affected.
* The invitation now says which of those two addresses does what. Unlabelled, a keyed
  reset link followed by a bare login URL reads as the same address twice.

= 1.24.0 =
* **Bookings and cancellations carry a calendar invitation.** Two people agreeing a
  half-hour slot across two timezones previously had to transcribe a date out of an email
  and type it into a calendar by hand, twice, correctly. The cancellation reuses the
  booking's own event ID, so it withdraws the call rather than adding a second one.
* **Mentors can say where the call happens.** A "Where we meet" link beside your
  availability goes into both confirmations and the calendar invitation, so nobody has to
  arrange the video room separately afterward. A mentor who has not set one is told so in
  their own confirmation, where it is still fixable.
* **A reminder goes out the day before.** A call booked four weeks ahead is a call somebody
  forgets, and the confirmation was read a month earlier. Nothing is sent for a call booked
  inside the reminder window - there the confirmation *is* the reminder.
* **Mail is sent in the recipient's language.** Templates are now built inside
  `switch_to_user_locale()`. They were translated in the site's language before, so a
  student whose profile is Italian was reading English.
* **Replies go somewhere.** Every notification carries a `Reply-To` for the other party, so
  answering "Call booked with your mentor" reaches the mentor instead of `wordpress@`.
* **The invitation email says what it is.** Students and mentors get different copy naming
  the program, what they are to it and what to do first, around the username and reset link
  WordPress generates. A bare "Login Details" from a site you do not recognize reads as
  phishing. It also says how to get a fresh link once the old one has expired.
* Invitations are queued and sent a few at a time instead of ninety inside one sync request,
  where a timeout or a mail limit could swallow an unknown number of them.
* Wording fixes: the student's own confirmation no longer refers to them in the third
  person; a canceled call tells mentors and students each what *they* can do next; a
  cancellation states its timezone and carries a link, as the booking already did; and an
  administrator canceling on someone's behalf is named as "a program manager" rather than
  by a name the student has never seen.
* The cancellation subject now names the date, so a mentor with three booked calls can tell
  which one it is about.
* A call crossing midnight in the reader's timezone states the end date. "11:45 pm - 12:15
  am" previously read as ending fourteen hours before it started.
* New on Settings: send yourself a sample invitation as either audience, and a log of recent
  mail with what the site did with it. "The student says they got nothing" was unanswerable
  before, because every caller discarded what `wp_mail()` reported.
* New filters: `wpcpm_mail` over subject, body and headers together; `wpcpm_call_ics` over
  the calendar file; `wpcpm_call_reminder_lead` over the reminder's lead time.

= 1.23.0 =
* **The mentor page is titled "Mentor Report Card"**, matching the student side. An install
  that still has the "My Students" title the plugin created is renamed once on upgrade; a
  page renamed by hand is left alone. The slug stays `mentor-dashboard` - the theme matches
  its template on it.
* The mentor's name steps down from `<h1>` to a paragraph, the same shape the student card
  uses for the student's name. It was the page's heading while the page had no title of its
  own; now the title is, and two `<h1>`s is not a document outline.
* The toolbar link and the "Mentor landing page" setting name the page by its new title
  rather than pointing at a "My Students" page that no longer exists.

= 1.22.0 =
* **Header notices go back to a plain editor.** Each notice is written in the classic editor
  on the Header notices tool screen - four editors and one Save button - instead of opening
  the block editor on a hidden post. A notice is a paragraph with a link in it; it did not
  need revisions, autosave or a screen with no way back to the tool.
* Notices are stored as markup in one option again. Anything written while they were posts is
  moved into that option once, on upgrade, with its block markup rendered to HTML on the way
  in, so nothing already published is lost. The old posts are left alone rather than deleted.
* The classic editor keeps its media button, so a notice can still hold links, images, lists
  and headings. It is deliberately not the `teeny` editor, which drops that button.
* Saving reports its outcome through the one-shot message store rather than a query
  argument, so reloading the screen no longer claims a save that did not happen.

= 1.21.0 =
* **Coding standards: both projects now pass WordPress Coding Standards with zero
  violations**, down from 194 in the plugin and 11 in the theme. `phpcs.xml.dist` in each
  pins the standard, so `phpcs` with no arguments is the whole check, and
  `sh bin/check-standards.sh` runs it. Every exclusion in those files is a path WordPress
  dictates the name of, or a sniff whose default does not apply here - bounded dashboard
  meta queries, and `numberposts` ceilings that exist so a runaway query cannot hang a page
  - each with the reason recorded. Nothing silences a category of mistake.
* Beyond formatting, the sniffs surfaced eleven real things: a stale docblock missing four
  keys `render_row()` reads, three parameters documented under names the signature no longer
  used, four missing translator comments on placeholder strings, an unparenthesized
  `||`/`&&` expression that was correct but only if you know the precedence table, and - the
  one worth having - **several `phpcs:ignore` annotations that had drifted onto the line
  above the code they described and silently stopped applying.**
* That last one pointed at real duplication: eleven near-identical
  `isset($_GET[…]) ? sanitize(…) : ''` reads, each needing its own annotation. They now go
  through `WPCPM_Request`, which writes the unslash-sanitize-default sequence once and keeps
  the "this is view state, not form data" note beside the three reads it describes. No raw
  `$_GET` access is left outside it.
* Added `VariableAnalysis` to both rulesets, and it immediately earned its place: renaming
  three reserved-keyword parameters (`$class`, `$default`, `$list`) left dangling references
  in the method bodies that `php -l` cannot see and that would have returned null at
  runtime.


* **Header notices are edited in the block editor.** Each notice is now a post, which is
  what makes that possible - blocks are a property of post content and the editor is bound
  to a post, so no settings field can host one. Revisions, autosave and the media library
  come with it. The tool screen lists the four with their status and an Edit link.
* Existing notices are carried over automatically: whatever was written in the old settings
  fields becomes the post's content on first load.
* The post type is private and every capability maps to `wpcpm_manage_program` with
  `map_meta_cap` off - mapping to the `post` type would have let any editor or author on the
  site rewrite a notice shown to every student.
* **Notices now appear at the top of the page's content** rather than above the site
  header. On `wp_body_open` they landed over the chrome, outside the page; a notice belongs
  at the top of the page somebody is actually reading. Rendered once, on the main singular
  query - `the_content` also runs for excerpts, other loops, feeds and REST responses.

= 1.20.0 =

* **Header notices moved to Tools**, at *WPCredits Program → Tools → Header notices*, and
  each notice now has a **WordPress editor** - links, images, lists, emphasis, a
  subheading. Writing a notice is something somebody sits down and does, which is what the
  Tools section is for; the Settings screen is the program's plumbing and nobody visits it
  to talk to students. It also gives four notices room for an editor, which a settings-table
  row does not have.
* Only the screen moved. The notices still live in the same shared option, so nothing
  needed migrating and anything already written is where it was.
* `wp_kses_post()` was already the filter, so images and links needed no change to survive
  - but the front end did: an uploaded image is whatever size it was uploaded at, and a
  full-width screenshot would have turned a one-line notice into a page. Images are capped,
  and lists, headings and blockquotes are styled for a band a few lines tall.
* Two things the tests caught while writing this. The editor was configured `teeny` *and*
  given a toolbar, which cancels both the toolbar and the media button - so images could not
  have been inserted at all. And the notices test had been asserting its own `wp_kses_post`
  stub rather than WordPress's tag list, reporting that images were stripped when they are
  not; the stub now mirrors the post context, and a separate assertion pins the filter the
  plugin actually calls so nobody narrows it later.

= 1.19.1 =
* **Fixed: "That call is canceled and the slot is free again" never went away.** Outcome
  messages traveled as a query argument - `?wpcpm_call=canceled` - so the argument stayed
  in the address bar and the message came back on every reload, and for anyone the URL was
  shared with. On both dashboards, as reported.
* They are **one-shot messages** now: queued for the user, read and deleted by the page the
  redirect lands on, gone from the next one. The same defect was in three more places and
  all four are converted - saving availability, adding or deleting a note, and saving the
  student's own details. Which mentor or student a manager is inspecting stays in the URL,
  because that is a description of the page and *should* survive a reload.
* The Airtable error detail moves into the message too. It used to be url-encoded into the
  address bar, which made for a URL a screen wide as well as a stale error that reappeared
  on every reload.
* **New: the student's email on their own Student Report Card**, in My profile, where the
  mentor's view of them already had it. Airtable's value when there is one and the account's
  own otherwise - about three in ten students have no email in the program records. Not
  editable there: it is the account's email, and writing it back to Airtable from this page
  would put the two out of step with no way to tell which is right.
* `php bin/test-flash.php` covers the behavior: shown once, gone on reload, channels
  independent, one user's message invisible to another, and no status argument left in any
  redirect.
* `bin/test-handlers.php` now reads the plugin's require list from the bootstrap instead of
  keeping its own copy. The copy had already drifted - adding the message store broke every
  handler test with "Class not found" until it was noticed.

= 1.19.0 =
* **New: header notices, one per audience.** Students, Mentors, Institutions and
  Administrators each get a notice written under **Settings → Header notices**, shown at
  the top of the site to the people it is for and to nobody else. See *Header notices*
  above.
* Somebody in two audiences sees both, in audience order. Withholding one from a person who
  holds two roles would hide it from the group likeliest to need it.
* Rendered on `wp_body_open` so it works under any theme, with
  `wpcpm_notices_auto_render` to take the placement over. The stylesheet is registered
  always and enqueued only when a notice will actually appear, because `wp_body_open` fires
  after `wp_head` and is far too late to ask for one.
* `php bin/test-notices.php` asserts the targeting across all seven combinations of
  audience, plus that an empty notice is off, that a logged-out visitor sees nothing, and
  that a script tag never reaches the database while a link survives. That last pair is the
  reason notices are filtered on save and not only on output.

= 1.18.1 =
* **My mentor call spans the card**, like My course and report form, instead of sitting in
  the page's right-hand column under the mentor. A month grid wants more width than half a
  card gives it - that column was the reason the calendar squares were as small as they
  were.
* Inside the section it now splits into two of its own: **booked calls on the left, the
  picker on the right** - the calendar, its slots and the timezone control. They answer
  different questions ("when am I speaking to my mentor" and "when could I"), and the one
  that needs room now has it. Back to a single column at 900px, with the divider becoming a
  rule above.
* A student with nothing booked gets *Nothing booked yet* in the left column rather than an
  empty half.
* Four paths through that section finish early - no mentor linked, not bookable, nothing
  open, or a full calendar - and each is now two `<div>`s deep. They share one closing
  helper rather than each closing by hand, because the one that eventually forgets would
  pull the whole card apart.

= 1.18.0 =
* **Pressing a time slot now shows that it is working.** It used to look like nothing had
  happened until the page came back, so students pressed again - and a second press can
  hit the booking lock and be told *"another booking was going through at the same
  moment"*, when their own first press was what was going through. The pressed slot reads
  **Booking…**, the other slots step back, a line under them says *Booking your call - one
  moment*, and a repeat press is swallowed rather than posted.
* The same guard covers every form on the two dashboards: canceling a call, saving
  availability, changing timezone, and the student's inline detail edits.
* One trap worth recording, because getting it wrong would have been much worse than the
  problem being fixed: **a disabled control is not submitted**, and the slot buttons carry
  the value being submitted (`name="start"`). Disabling the pressed button inside the
  submit handler would have posted the form with no slot in it and broken booking outright.
  The pressed button is therefore disabled from a deferred callback, after the browser has
  built the request; only the buttons that carry nothing are disabled immediately.
  `php bin/test-submit-guard.php` asserts exactly that, so it cannot be quietly undone.
* Going back to a booking page from the browser's cache clears the busy state, rather than
  restoring a page where every slot is disabled and one still reads "Booking…".
* All of this is a progressive enhancement: with no JavaScript the form posts as it always
  did, and nothing on screen claims otherwise.

= 1.17.2 =
* **Your availability for calls is now closed unconditionally** - at rest, with nothing
  set, and after a save. 1.15.1 closed the first two but kept it opening on save, because
  the confirmation was rendered inside the panel and a shut panel would have swallowed it.
  The confirmation moved outside the disclosure, so it reads with the panel closed and the
  panel no longer has a reason to spring open at all.

= 1.17.1 =
* **Fixed a fatal error on every booking, cancellation and timezone change.** The redirect
  at the end of those handlers used `self::ANCHOR`, but that constant belongs to
  `WPCPM_Call_Calendar`, not `WPCPM_Mentor_Calls` - so the request died with *Undefined
  constant* instead of returning to the calendar. Present from 1.13.1; **anyone on 1.13.1
  to 1.17.0 should update.** No data was lost: the booking itself was written before the
  redirect, so calls made during that window exist and appear on both dashboards.
* Two checks added under `bin/`, because `php -l` cannot catch this and nothing here was
  executing the handlers:
  * `php bin/check-references.php` - resolves every `self::` and `WPCPM_X::` reference
    against what the class actually declares. An undefined class constant is a runtime
    fatal, so it parses cleanly and then takes the site down on the one request that
    reaches it. 1166 references checked.
  * `php bin/test-handlers.php` - runs every `admin-post` handler against stubbed
    WordPress and fails on a PHP `Error`. A redirect or a `wp_die()` is a pass; both are
    normal. Confirmed to fail on the bug above and pass with it fixed.

= 1.17.0 =
* **Copy hours between days** in the availability editor's Weekly hours: pick a day, pick
  *every day*, *weekdays* or *the weekend*, press Copy. It fills the form in; it does not
  save. The mentor still presses **Save availability**, which means a copy that went to the
  wrong days is undone by not saving - a better escape hatch than an undo button.
* Copying a day with no hours in it is **refused**, with a line saying so. Copying blanks
  across the week is a fair reading of "copy" and a destructive surprise; a mentor reaching
  for this wants to fill days in. Days are still cleared one at a time by hand.
* A half-filled window - a start with no end - is not treated as empty, and copies as it
  stands. The form already tolerates a half-finished row and drops it on save.
* The control is scripted and has nothing to degrade to, so it is rendered hidden and
  unhidden by the script: nobody is shown a button that would do nothing. This is also why
  the calendar script now loads on the mentor page, where its other job - offering the
  browser's timezone - simply finds nothing to do.

= 1.16.2 =
* The page is **Student Report Card**, and the section holding the student's own photo,
  name and details is **My profile**. The toolbar and menu items that point at the page
  follow its title.
* Existing pages are renamed automatically. This is the third title this page has had, and
  the revision counter added in 1.16.0 is what makes it a one-line change: a site on any
  earlier revision converges on the current title exactly once, and a page renamed by hand
  is still left alone.

= 1.16.1 =
* The student's photo and name moved **inside the My program section**, under its heading
  and above its table - built with the same three-element shape as the mentor card in the
  column beside it, so the two columns are a pair rather than merely similar.
* Two things follow from that, and both are changes from how it looked as a page header:
  the portrait is **88px**, matching the mentor's, and the name takes the mentor name's
  type rather than 22px. At page-header size inside a column the left column shouts while
  the right one whispers. Say the word if you want either back.
* The name is a paragraph, not an `<h2>`. It sits inside the section whose `<h3>` is
  directly above it, so the heading it used to be nested a higher outline level inside a
  lower one - an outline error rather than a styling preference.
* The section renders unconditionally now, because it owns the identity card. A student
  waiting on their first sync used to get a page with nobody on it; they now get their own
  name and photo, and a notice where the table would be rather than ten rows of "Not set".

= 1.16.0 =
* The student page is **My Profile**, and its sections are first person: **My program**,
  **My mentor**, **My mentor call**. Only the first of those was asked for; the other two
  follow because "My program" beside "Your mentor" in one card reads as an unfinished edit
  rather than a choice. Each is one string if you want it back.
* **New section: My course and report form**, below the two columns, holding a button to
  the Learn WordPress course for the student's track and the report-form button that used
  to sit under the program table. Those are the only two *actions* on the page -
  everything above them is reference - and a button at the foot of one column reads as
  belonging to that column rather than to the page. The section renders nothing at all
  when neither link exists.
* **Fixed a flaw in the page-rename migration.** It recorded a boolean, so an install that
  had already been renamed once was skipped for ever and would have kept a title two
  revisions old. It records a revision number now, so each rename runs exactly once
  however many there have been - and every past title is listed, so a site on any earlier
  revision converges on the current one. A page renamed by hand is still left alone.

= 1.15.2 =
* The contribution team's icon **labels the row** - before the words "Contribution team",
  where every other row's icon is - instead of sitting in the value beside each team name.
* **A question mark labels the row when no team has been chosen.** That is a different
  fact from an empty value, and the one a mentor scanning a list of students is looking
  for, so it stays at full strength where the other icons dim on an empty row.
* A team that is set but not in the icon map gets a neutral team glyph rather than a
  question mark - one *has* been chosen, and a question mark would say otherwise.
* **Mentors' team badges have no icons.** They share the same renderer as the student's
  team value, and that renderer is back to plain linked names.
* A student on more than one team takes the first recognized one for the label. The label
  has room for one; the value lists them all.

= 1.15.1 =
* **Your availability for calls** starts closed, whether or not anything is set. It used
  to unfold itself for a mentor who had set nothing, on the theory that an empty schedule
  is a job to do - but it sits beside the diary now, and a form that opens on arrival
  every time is a form that has to be closed every time. It still opens after a save,
  because the confirmation renders inside it.
* An empty schedule says so in `#daa39b` rather than the same gray as the rest of the
  supporting text. With the panel closed by default that summary line is the only thing
  that will tell a mentor they are not receiving calls, so it stops reading as a footnote.
  Set on `--wpcpm-attention`, so a theme can restate it in one place.

= 1.15.0 =
* **Contribution teams carry their team icon**, on both dashboards, sized and colored to
  sit with the contact-row icons rather than at the 20px Dashicons ships at.
* These are **Dashicons**, WordPress's own set - *not* icons from make.wordpress.org,
  which does not publish any. Its team list is plain headings, every team site serves the
  same generic WordPress favicon, and the team badges on a wordpress.org profile are text
  chips. So the mapping is authored here, from the icons WordPress itself uses in wp-admin
  for these concepts. GPL like this plugin, and every slug was checked against the shipped
  `dashicons.min.css` - a slug that does not exist renders as a blank box, which is the
  kind of thing nobody notices until a screenshot. Filter:
  `wpcpm_contribution_team_icons`.
* All 25 contribution areas in Airtable get an icon, including the seven that have no
  make.wordpress.org page - BuddyPress, bbPress, GlotPress, Mobile, Tide, Data Liberation
  and DEIB. Those stay unlinked, as before, but are no longer bare text.
* `dashicons` is declared as a dependency of the dashboard stylesheet rather than
  enqueued at each render site, so it cannot be forgotten at one.

= 1.14.3 =
* Shortened the **WordPress.org profile** row label to **WordPress.org**, matching the
  other contact rows, which name the service rather than the kind of page. Applied on
  both dashboards, in the student's own editor, and to the matching column on the Mentor
  Status Checker screen so the two do not disagree.

= 1.14.2 =
* **Edit** now sits at the right edge of the table rather than beside the value: the
  value takes whatever width is left. Opened, the form spans the cell so its fields read
  left to right like any other form.
* Renamed "Slack name" to **Slack**.
* The contact rows carry small icons - Email, Slack, WordPress.org, Website,
  GitHub, and the internship dates - on both the mentor's student details and the
  student's own two tables. They are drawn from primitives and stroked in
  `currentColor`, so they take the color of the text beside them and cannot come out
  wrong in a theme nobody has seen. None is a brand mark: Slack gets a channel hash,
  GitHub gets code brackets. Shipping a service's own logo would mean redistributing a
  trademark, which this does not need to do.
* The icons are echoed rather than passed through `wp_kses()`, deliberately: every byte
  is a static array in `WPCPM_Icons`, and kses lowercases attribute names - SVG is
  case-sensitive, so `viewBox` would come back as `viewbox` and every icon would lose
  its scaling.

= 1.14.1 =
* **Editing moved into the table.** The four details a student maintains are now edited
  where they are shown: each row in *Your program* carries an **Edit** link that opens a
  one-field form beside the current value. The separate "Your details" section is gone.
  One small form per field rather than one for all four - a save touches only the field
  that was edited, where a single form rewrote all four every time and turned a typo in
  one into a rewrite of the others.
* **Fixed: the student's name and photo appeared at the foot of the page**, under the
  administrator's "view as" control. The two-column grid was declared on the dashboard
  root, so the identity header and that control were unplaced children competing with
  explicitly-placed sections - grid put them in the first *free* row, which was below
  both. The two-column region now has a container of its own, which also means anything
  added to the page later cannot land in the grid by accident.
* **Fixed: the mentor's contact table was indented** under their name instead of lining
  up with their photo. It was inside the card's text column; it is a sibling of the whole
  card now, so it starts at the same left edge the portrait does.
* **The existing page gets renamed.** `ensure_page()` only sets a title when it *creates*
  the page, so 1.14.0's switch to American spelling left "My Programme" on every install
  that already had one. A one-time migration renames it, and only if the title is still
  the one this plugin set - a page renamed by hand is left alone. The slug is untouched.
* The mentor's own contribution teams link to their team sites too, matching the
  student's.

= 1.14.0 =
* **American English throughout**, in the interface and in the code's own comments. "Programme" is "Program" everywhere, including the student page's title and the *My Program* menu item, along with the other British spellings the codebase had picked up.
  *One thing this does not change:* the student page's stored title. `ensure_page()` only sets a title when it creates the page, so an existing install keeps "My Programme" until it is renamed under **Pages**. The slug is `student-dashboard` and is untouched, so nothing breaks either way. Identifiers, database keys and query values were deliberately left alone - `_wpcpm_call_cancelled_by` names live data, and renaming it would orphan every canceled booking on disk.
* **Students maintain four of their own details**, and the changes go back to Airtable: WordPress.org profile, Slack name, contribution team and personal website. Airtable is written first and the local cache updated only if that succeeded - the other order would show a student their change and then lose it on the next sync, which is worse than refusing the save. Contribution team is a *linked-record* field in Airtable, so it is a select of the teams the sync has cataloged rather than a text box; an unknown value is refused rather than written. Needs `data.records:write` on the token.
* Airtable's `In Sensei` and `In Sensei 50h` are shown as **WordPress Credits Program 150h** and **WordPress Credits Program 50h** everywhere, with a link to that track's Learn WordPress course. The raw values stay the storage format - the sync still matches on them and the settings still list them. Filters: `wpcpm_program_labels`, `wpcpm_program_courses`.
* **Contribution team names link to their team site.** The list is *read from* the Contributor Team Matcher plugin when it is installed, rather than copied, so it cannot go stale; a bundled fallback covers a site without it. Airtable's list is longer than the matcher's, and a team with no known page stays plain text - guessing a URL from a team name is how somebody ends up linked to a 404. Filter: `wpcpm_contribution_team_links`.
* **Two new fields from the Students table**: *Field of study* on both dashboards, and *Accessibility needs* on the mentor's side only - it is the one field there a mentor may need to act on before a call. Both are joined by email, the same way the tutor already is, because neither exists in Students Reports. **Run one sync after updating** for them to appear.
* Renamed: "Main contribution team" → **Contribution team**, "Internship" → **Internship duration**.
* The mentor dashboard shows **the mentor's name as the page heading**, with the student count and last-updated on one line beneath it. The page's own "My Students" title is gone - it said less than the name does. *Upcoming calls* and *Your availability for calls* now sit side by side.
* The student page leads with a larger portrait and their name, and drops the "Program: In Sensei" line under it - the program is the first row of the table directly below. The mentor's photo is larger too, and booking a call now sits directly under the mentor card, which is what names the person the call is with.
* Matching theme update (WPCredits theme 1.6.0), which also fixes the student page's profile photos: they had their own brand-colored border instead of the site's shared photo mount, which is why they did not look like any other photo on the site.

= 1.13.1 =
Cross-check against the WPCredits theme, plus a hardening pass over the calendar.

* **Fixed: uninstall crashed and cleaned up nothing.** `uninstall.php` builds its own
  dependency list rather than booting the plugin, and 1.13.0 taught the Mentors module to
  call the three new calendar classes without adding them to that list - a fatal in the
  middle of cleanup, which leaves every option, role and record behind and says nothing
  about it.
* Uninstall now also clears the **students** sync cron, which it never did - the mentors
  hooks were cleared and the students ones were not, and a scheduled hook whose callback
  no longer exists fails silently forever. And it sweeps the prefix-named leftovers that
  cannot be removed by listing keys: cached WordPress.org profile reads, booking locks
  from requests that died holding one, and the per-student resolved-mentor cache.

* **New public API: `WPCPM_Mentors_Dashboard::current_mentor()`.** Which mentor's list a
  request is showing was private, so the theme reimplemented it - and the copy tested for
  the Mentor *role*, which an administrator who also mentors never holds, since the sync
  refuses to touch an administrator's roles. The page and the theme's data therefore
  described different mentors. Exposing the real answer removes the duplicate. Anything
  dressing this page should call it rather than guess.
* **Fixed: a student could exceed the bookings-per-student limit by racing.** The limit
  was checked before the booking lock was taken, so two requests could both see zero
  upcoming calls and then book different slots in turn. It is now re-checked inside the
  lock. The slot re-check did not catch this, because the two requests were not competing
  for the same slot.
* **Fixed: paging the calendar dropped a program manager's student view.** The month and
  day links preserved `wpcpm_student`, which is the notes focus on the mentor page and
  holds an Airtable record ID, while the argument that actually selects a student -
  `wpcpm_student_view` - was discarded. Booking and canceling now keep it too.
* Hardened: every value in the availability form is read as a scalar, so a posted array
  can no longer become the literal string "Array" in a schedule; and the names that reach
  a mail *subject* are stripped of the newlines that would turn one into extra headers.
  Both come from outside this code - an Airtable column and a WordPress profile.
* Documented: the `wpcpm_slack_url` filter is now the only place the Slack target is set.
  The theme used to link the handle as well and has dropped its own filter.

= 1.13.0 =
* **New: a call calendar for the Mentors module.** A mentor sets their weekly availability on their own dashboard; the students assigned to them pick a date and time from it. See *Call calendar* above for the whole feature.
* A mentor's hours are stored in the mentor's timezone and shown to everybody on their own, chosen once and remembered - a program running across a dozen countries has no single right clock. Daylight saving is handled: nothing is offered in an hour the clocks skip, and a wall-clock time in a repeated hour is offered once.
* Double-booking is prevented at the database, not in the interface: a short lock, a re-check of the slot inside it, and a clash check on the table afterward that undoes the later of two bookings.
* Booking and canceling both email the other person. Filter `wpcpm_send_call_mail` to stop that.
* Filter `wpcpm_availability_defaults` sets the program-wide starting point for call length, notice, horizon and bookings per student. Availability itself is deliberately empty until a mentor sets it - a default nine-to-five nobody chose would still take bookings.
* Matching theme update (WPCredits theme 1.5.0), which dresses the calendar, the diary and the availability editor in the dashboard's own grays and control shapes. Without it the calendar works but is styled by the plugin's theme-agnostic fallback.

= 1.12.0 =
* Administrators now get every dashboard in one **Dashboards** toolbar menu - *Student Dashboard* and *Mentor Dashboard* together - instead of separate top-level items. Anyone with a single page still gets a direct link rather than a menu wrapped around one destination, and someone who is both a mentor and a student gets both, labeled as their own.
* Fixed: an administrator opening a dashboard before anything had been synced was told "your account does not hold the Mentor role" - untrue, and no help. They now get the real reason, that no accounts have been synced yet, and a link to the screen that fixes it.

= 1.11.1 =
* The student page now matches the mentor page's layout. Its stylesheet depends on the mentor one and the two share the shell - identity header, "view as" switcher, muted text, avatars, badges and buttons - so a single definition serves both and they cannot drift apart. Detail tables use the same label column and spacing.
* Matching theme update (WPCredits theme 1.4.0): the student page gets the same card, the same 32px insets and the same grays and type as the mentor page, its own template, and a **My Program** link in the header.

= 1.11.0 =
* **The Students module is built.** Student accounts are provisioned from Airtable, hold the Student role, and can read Student-level content only.
* Added the *My Program* page at `/student-dashboard/`, gated to Student level: program, internship dates, tutor, institution, WordPress.org profile, Slack name, contribution team, personal website, and a button to the student's prefilled report form.
* The page shows the mentor assigned to the student with their contact details. Airtable holds only a mentor's name, email and profile URL, so their Slack handle, job line, location, website, GitHub and teams are read from their WordPress.org profile - cached for twelve hours and shared across that mentor's students.
* Usernames come from a student's WordPress.org profile where Airtable has one, and from their email address otherwise.
* Students land on their page at login and in place of the wp-admin Dashboard, with a *My Program* toolbar link. Same exceptions as the mentor side.
* Added a `wpcpm_slack_url` link for student and mentor Slack handles alike, and a `wpcpm_field_descriptions`-style separation so nothing new was hardcoded.

= 1.10.1 =
* The Slack name is now a link to the program's Slack channel, <code>https://wordpress.slack.com/archives/C0959D2M3T8</code>. Slack has no public per-user URL, so every handle points at the channel where a mentor would use it. Override with the `wpcpm_slack_url` filter.
* A student with no Slack handle still shows "Not set" rather than an empty link.
* The WPCredits theme was linking the handle to make.wordpress.org/chat itself; it now takes the plugin's target so the two cannot disagree (theme 1.3.3).

= 1.10.0 =
* Administrators who are also Active mentors in Airtable now see **their own** current and past students on the mentor page. The sync deliberately never gives an administrator the Mentor role, so a role check alone treated them as a non-mentor and showed them the first mentor in the list instead.
* Such an administrator now also appears in the *Viewing as mentor* switcher, so they can inspect a colleague and switch back to themselves. Previously the switcher rejected their own ID.
* Renamed the **Mentor page** link to **Mentor Dashboard**. Anyone with a list of their own - administrators who mentor included - still sees it labeled **My Students**.

= 1.9.0 =
* Removed the **Description** column from the student details table, and the Field/Value header row with it - two columns of label and value need no headings to explain them.
* The Airtable source line under each description went with the column. Field descriptions are still read from Airtable and still available through the `wpcpm_field_descriptions` filter; nothing on the page uses them now.
* Matching theme update (WPCredits theme 1.2.1): the rules for the removed header and description column are gone, and the label column width moved from the header row onto the body, where it now lives.

= 1.8.1 =
* Past students can no longer be given new notes - a graduated student is not going to be called again. The form is hidden for them and the request is refused server-side, not just hidden. Existing history stays readable and deletable.
* Spaced out the **Currently mentoring** and **Past students** headings, so the count no longer sits flush against the label and the heading keeps clear of the cards below it.

= 1.8.0 =
* The My Students page is now split into **Currently mentoring** and **Past students**, the latter in its own collapsed section.
* Past students are read from Airtable for the first time - previously only `In Sensei` and `In Sensei 50h` were fetched, so finished students were not in the data at all. **Run one sync after updating** for the Past section to appear.
* Which section a student falls into comes from their Airtable status, not their end date, and both status lists are editable in the settings. A status listed in both counts as current.
* Current students are ordered by soonest deadline; past students by most recently finished.
* The Mentors admin screen gained a **Past** column, and the sync report now counts current and past reports separately.
* Expand all now also opens the Past students section.

= 1.7.3 =
* Fixed: the **Program access** panel forced a horizontal scrollbar on the editor sidebar. Two causes. The plugin's admin stylesheet is only loaded on its own screens, so the editor got no styling for the control at all; and a select is sized from its widest option and will not shrink below it without `min-width: 0`, which `widefat` does not set.
* Added a small editor stylesheet, loaded on the post editor only.
* The "Public - everyone" option now reads "Public", with the explanation moved to the description under the control.

= 1.7.2 =
* Reverted the 1.7.1 change: the **Student report form** button is inside the student's card again, visible once the card is opened, rather than in an always-visible footer row.
* The empty-`id` fix from 1.7.1 is kept - it was an unrelated correctness fix, not part of the reverted behavior.

= 1.7.1 =
* The **Student report form** button is now visible on a collapsed student, not only once the card is opened.
* It sits outside the disclosure rather than inside the clickable summary row: a link nested in a summary is an accessibility trap, where activating it can toggle the disclosure instead of following the link.
* Fixed: a student row with no Airtable record ID rendered an empty `id` attribute, which repeated on every such card.

= 1.7.0 =
* Added call notes. Each student now has a running history of notes - one per call, typically - written and read on their own card, each stamped with date, time and author. The collapsed row shows a note count.
* A mentor can delete their own notes; a program manager can delete any. Nobody can delete a colleague's note.
* Notes are only visible to mentors that student is assigned to, plus administrators. Every read and write is checked against the mentor's own synced student list.
* Stored in a private post type rather than with the cached student data, which the sync rewrites in full on every run - a note kept there would not survive the next sync. Notes are never written back to Airtable.
* Saving a note returns to that student's card with it already open, without relying on JavaScript.

= 1.6.0 =
* Added the student's **email address** to their details, as a `mailto:` link so a mentor can write to them in one click. It sits with Slack name, since both answer "how do I reach them".
* The email was already being read from Airtable for the Gravatar fallback, so this needs no re-sync - existing student lists show it immediately.
* `mailto:` links no longer carry `target="_blank"`, which would leave an empty tab behind once the mail client takes over. External links are unchanged.

= 1.5.1 =
* Renamed the **Open personal link** button to **Student report form**. The 50-hour track's button reads **Student report form (50h)**, so the pair stays consistent.
* The button's tooltip no longer runs the Airtable column name through translation - it names the actual column to go and edit, which does not change with locale.

= 1.5.0 =
* Each student's details table is now collapsible and starts collapsed, so a mentor with dozens of students gets a list they can scan. The collapsed row still shows photo, name, status, institution and internship end date.
* Built on a native disclosure element, so it works without JavaScript, from the keyboard, and with screen readers.
* Added **Expand all** and **Collapse all** above the list, shown only when scripting is available.
* Printing opens every student first, then restores what was open, so a printed list is never half-empty.
* A mentor with exactly one student sees that student already open.

= 1.4.0 =
* The *My Students* page is now the mentor's dashboard. Mentors land there when they log in, it replaces the wp-admin Dashboard for them, and a **My Students** link sits in the toolbar so they can return from anywhere. Previously a mentor could log in and have no route to their own page at all.
* A mentor sent through the login form from a specific link still arrives at that link, not the dashboard. `profile.php` stays reachable so they can change their password. Accounts that also hold an editor or author role are never redirected, and administrators are unaffected.
* Controlled by **Mentor landing page** in the settings, on by default.
* Fixed: `page_url()` returned a link to the mentor page even when it was in the trash, because `get_post_status()` returns `trash` rather than nothing. It now requires the page to be published - which matters much more now that logging in depends on it.

= 1.3.3 =
* Fixed: **Educational institution** showed "Confirmed" and **Main contribution team** showed a list of student names. Resolving a record ID to a name read every column and took the first text value it found, on the assumption that a table's primary column is returned first. It is not - that picked Institutions → *Current Stage* and Contribution areas → *Students Reports copy*. The primary column is now identified from Airtable's schema and requested by name, which is also a much smaller request.
* Lookup maps written by the previous version held those wrong values, so they are version-stamped and discarded on upgrade. Until you run a sync the two fields read "Not set" and the Mentors screen asks for one - the plugin will not show a name it cannot stand behind.
* A name column that returns nothing is now reported in the sync warnings instead of silently producing an empty map.
* The Institutions and Contribution areas tables, and the column each uses for its name, are now editable on the settings screen.

= 1.3.2 =
* The settings screen now lists the token scopes and what each is for, instead of mentioning only `data.records:read`. The Mentor Status Checker needs **both** `data.records:read` and `data.records:write` to promote a mentor.
* A permissions error from Airtable now names the scope that is missing - write, schema or read - depending on what the request was, rather than passing Airtable's generic message through.

= 1.3.1 =
* Fixed: **Educational institution** and **Main contribution team** still showed raw record IDs after 1.3.0. Two reasons. The mentor page renders student rows cached in user meta, so resolving them only at sync time left every already-stored row unchanged until someone happened to re-sync; and the ID → name maps were held in the sync state, which is deleted when a run finishes, so nothing was left to resolve with afterward. The maps are now stored in their own option, and the page resolves record IDs as it renders - so existing rows are corrected immediately.
* A record ID that cannot be resolved is left blank rather than printed, so a raw `rec…` never reaches the page.
* The Mentors screen now says when institution and team names have not been read yet, and that a sync will fill them in.

= 1.3.0 =
* Added a **Tools** section, separate from the four modules.
* The standalone **Credits Program Mentor Checker** plugin is now the **Mentor Status Checker** tool. It uses the plugin's shared Airtable connection and settings screen instead of its own. Deactivate the standalone plugin - the tool warns you if it is still active.
* Airtable client gained write support (`data.records:write`), used only to promote a mentor's status.
* Fixed: **Educational institution** and **Main contribution team** showed raw Airtable record IDs such as `recXXXXXXXXXXXXXX` instead of names. The REST API returns linked-record fields as bare record IDs, so the sync now reads the Institutions and Contribution areas tables and resolves them. An ID with no matching name is shown as "Not set" rather than printed raw.
* Fixed: the mentor page could render unreadable light-on-light text. Colors were set behind `prefers-color-scheme`, which follows the operating system rather than the theme, so a light theme on a dark-mode machine got near-white muted text on white. Everything is now derived from the theme's own text color.
* `wp wpcredits check-mentors [--promote]` added, with per-mentor progress output.

= 1.2.0 =
* Student details are now laid out as a table with Field, Value and Description columns.
* Field descriptions are read from Airtable itself, via the schema endpoint, so a description written on a column in Airtable appears on the mentor page after the next sync. Built-in descriptions are used until then, and if the token lacks the optional `schema.bases:read` scope.
* Added a `wpcpm_field_descriptions` filter for overriding the built-in descriptions.
* The Airtable source is shown as visible text under each description instead of only as a tooltip.
* Fixed: a description written on the Students `Tutor ` column was never found, because the column name has a trailing space and was matched exactly. Names are now compared trimmed.
* Fixed: a scheme-less URL in Airtable's *Personal Website URL* column linked to a path on this site. Missing schemes are normalized to `https://`.
* Student cards are now full width, since a three-column table does not fit a narrow card, and the table stacks on small screens.

= 1.1.0 =
* Mentor page now shows profile photos - the mentor's own in the page header, and each student's on their card - taken from their WordPress.org profile, with a Gravatar fallback for anyone who has no profile recorded.
* Every field label now carries a tooltip naming the Airtable table and column the value came from, so it is clear where each piece of data originates.
* Empty fields are no longer hidden. A blank value shows a muted "Not set" with a tooltip, so a gap in Airtable is visible as a gap instead of the row silently vanishing - this is what made a missing Educational institution look like a bug in the page.
* Syncs now always show live progress: a progress bar, step counter, running record counts and a per-second elapsed clock.
* Starting a sync no longer blocks the request that started it - previously the click could hang for up to 18 seconds with nothing on screen.
* The admin screen drives the run as it polls, so a sync progresses even where WP-Cron is unreliable; cron stays as a fallback for a closed tab.
* Added a database-level lock so a browser-driven tick and a cron tick can never process the same Airtable page twice.
* A run that stops advancing for more than two minutes is now reported as stalled instead of spinning indefinitely.
* `wp wpcredits sync-mentors` prints percentage and live counts, one line per slice.
* Mentee counts are stored as their own user meta, so the admin list no longer unserializes every mentor's full student array to render a count.

= 1.0.0 =
* Initial release.
* Four-module structure: Students, Mentors, Institutions, Administrators.
* Student, Mentor and Institution roles based on Subscriber, each with its own content-access capability; program capabilities granted to Administrator.
* Per-post access levels enforced on listings, direct access, rendered content and the REST API.
* Mentors module: Airtable sync provisioning Mentor accounts from WordPress.org usernames, collision-safe account matching, opt-in invitation emails, and role revocation when a mentor stops being Active.
* Mentors module: *My Students* page listing each mentor's assigned `In Sensei` and `In Sensei 50h` students, as a block and the `[wpcpm_mentor_dashboard]` shortcode.
* WP-CLI: `wp wpcredits sync-mentors [--dry-run]`, `wp wpcredits mentor <mentor>`, `wp wpcredits roles`.
