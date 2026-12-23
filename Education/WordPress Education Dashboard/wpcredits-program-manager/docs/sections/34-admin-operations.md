## Running it day to day

### The sync

Three syncs bring the site in line with Airtable: students, mentors and institutions.

#### When the syncs run

- While **Automatic sync** is ticked (`WPCredits Program > Settings`, tab **Students and mentors**), all three run every three hours, half an hour apart: students, mentors, institutions. Default: on.
- WordPress starts each run at or after its time, so two can still fall close together.
- A run still going when the next is due is left to finish. A stalled run is started again.
- By hand: **Sync students now** and **Sync mentors now** on the Students and Mentors screens (tab **Sync**), **Sync institutions now** on the Institutions screen (tab **Sync and storage**).
- One run at a time: a press during a run starts nothing.
- A brief refusal from Airtable makes the run wait, then carry on.

#### What each sync reads and makes

| Sync | Reads in Airtable | Makes on the site |
|---|---|---|
| Students | Students Reports, mentors' contact details, the Students table | Student accounts and each student's program details |
| Mentors | Mentors at **Mentor status to sync**, student reports, the Students table | Mentor accounts, each mentor's students, the public list of mentors |
| Institutions | The Countries and Institutions tables | The site's copy of each institution, a first account while **Create accounts automatically** is ticked (tab **Institutions**), and removes the members of a school that left the pipeline |

- A student in **Past students** keeps an existing account but is never given a new one.
- The students sync notes the day it first sees a student at *Pending graduation*, for **Waiting since** in [[The card of students waiting to graduate]]. Another status clears it.
- Since 1.123.95, at the end of each run, the students sync tries again every *Pending graduation* the site still owes for a Feedback form 3 finished on the site. A refusal is named in the run's report.
- An institution's first account is made from its Contact Email, only for a *Confirmed* school whose agreement is recorded and that never had a member. An address already on an account is left alone.
- A school that leaves the stages in **Institution pipeline stages** (tab **Advanced**) loses its open agreement; one with no stage at all has not left and is left alone. By default its people lose their access; **Its people** (tab **Institutions**) decides.
- Once the site keeps the record of institutions (**Institutions' record**, tab **Advanced**), the institutions sync no longer reads the Institutions and Countries tables. It works from the site's own list, and assigns no school.

#### How an account is matched

- Students: by the Airtable record the sync stored, then by email address, never by username.
- A student's address that belongs to a mentor's account, an institution member's account, or an account with a role other than Student or Subscriber is a conflict. The account is left as it is.
- Mentors: by the stored record, then by email address, then by username.
- A mentor's account found by username alone is not linked. It waits under **Needs confirming** on the Mentors screen's **Sync** tab. **Needs confirming** is for the sync only. Making a mentor from an application links an account found by username at once, and holds its invitation.
- **Confirm** links it and gives it the Mentor role; an Administrator's account keeps its roles. With **Invitation emails** on, the invitation is queued, unless the account was an active mentor already, is an Administrator's, or its invitation is held.
- A run that passes the count check removes a waiting match whose mentor has left the base.
- An account linked to another record is a conflict. A mentor with no WordPress.org username or no valid address is skipped.

Step by step: [[A mentor's account waits under Needs confirming]]; [[A student the sync skipped, and a held invitation]].

#### Accounts of people who leave

A linked account the run did not read has left. **When someone leaves** (tab **Students and mentors**) decides whether the role is removed. The default removes it.

- A mentor who left loses their list of students with either choice.
- A graduate keeps the Student role and the Student Report Card whatever the setting: a status under **Past students** that reads as graduated, completed, finished or passed and does not say the opposite, such as Not completed. The sync does not give the role back to a graduate who had already lost it.
- Any other past student, and anyone the run did not read, loses the role at the default.
- An Administrator's roles are never touched. An account left with no role becomes a *Subscriber*.
- No sync ever deletes an account.
- A mentor made from an application keeps the role while their Mentors row is not written, or was written after the run began. The **Sync** tab says how many have no Airtable row yet.

#### The count check

Before the mentors or students sync takes a role, it compares the records it read with the accounts linked to a record.

- It stops when it read none, or under half as many. It never stops while nothing is linked.
- A stopped run keeps every account, and the automatic runs wait for you.
- **Run anyway** is on the **Sync** tab while a run is stopped, and goes on for that run only.

Step by step: [[A sync stopped before taking roles]].

#### The Last sync report

The **Last sync report** card on the Students and Mentors screens' **Sync** tab shows the last finished run: counts, then **Warnings**, which name each person skipped and why. It keeps 100 warnings.

| Line | What it counts |
|---|---|
| **Existing accounts linked** | Accounts linked to a record for the first time |
| **Accounts refreshed** | Accounts already linked, brought up to date |
| **Invitations sent to existing accounts** | Mentors only: welcomes queued for existing accounts |
| **Students skipped (missing data)**, **Mentors skipped (missing data)** | Students: no valid address, or an account that could not be made. Mentors: also no WordPress.org username |
| **Account conflicts** | An address or account that belongs to someone else |
| **Calls and group sessions taken off students whose mentor changed** | Students only: upcoming one-to-one calls canceled and group sessions left with a former mentor |
| **Students assigned to a non-active mentor** | Mentors only: reports linked to a mentor the run did not read |
| **Mentors emailed about assigned students** | Mentors only: mentors emailed this run, one email each however many students it lists |

Step by step: [[Run a sync by hand and read its report]].

#### The welcome for an existing account

With **Invitation emails** on, the mentors sync queues the invitation, which carries the welcome, for an existing account it makes an active mentor.

- Each mentor gets it once each time they become active. An Administrator never does.
- An account whose invitation is held is named in a warning and left as it is.
- A run that would welcome more than five sends none. It holds each and names them in the first warning. **Send invite** on the account's row, Mentors screen, tab **Accounts**, sends it.

#### Emailing a mentor about a student assigned to them

After the mentors sync writes the mentors' lists, it emails each mentor who has a current student assigned to them that they have not been emailed about. It sends one email per mentor per sync, **Student assigned, to the mentor**, listing every such student with the track, the institution, the start date and the address, and the link to the Mentor Report Card. The text is on the Emails screen, under **Invitations**. It is in the mentor's own language unless an Administrator has edited the text, and it has no reply address of its own.

- **Students assigned to a mentor** (`WPCredits Program > Settings`, tab **Students and mentors**, section **Accounts**) switches it. Default: on. While it is off the site keeps remembering who is on each list, so switching it on later sends no backlog.
- Left out: past students, students of a test institution, and a mentor with no account yet, who is emailed once they have one.
- A student moved over from another mentor counts as assigned to the new mentor. The former mentor is not emailed.
- A second track with the same mentor is a new enrollment, and the mentor is emailed about it. A student who comes back to a former mentor, or who was past and is current again, is not.
- The first sync after the feature arrives emails nobody. It remembers who is on every list, the lists of mentors that sync does not read included, and its report says: "The site now remembers who is on every mentor's list. Nobody was emailed about students already there."
- At most 25 mentors are emailed in a sync. The rest are emailed at the next sync, and the report says "{number} more mentors have students assigned and are emailed at the next sync." (one mentor: "1 more mentor has students assigned and is emailed at the next sync.")
- The brake: a scheduled sync emails nobody when it would email more than half of the mentors who have students at once, and at least 20 mentors. The report says: "{number} mentors would have been emailed about students assigned to them at once, more than half of the mentors who have students, so nobody was emailed. If the assignments are real, start a mentors sync by hand: each sync started by hand emails up to 25 mentors, so start another until none wait. If they are not, switch "Students assigned to a mentor" off (Settings, Students and mentors, Accounts), run a sync and switch it on again: nobody is emailed about them." A sync started by hand is **Sync mentors now**, on the Mentors screen's **Sync** tab.
- A send that is refused is tried again at the next sync. The report says: "{number} mentors could not be emailed about students assigned to them; the next sync tries again." (one mentor: "1 mentor could not be emailed about students assigned to them; the next sync tries again.")
- When the site cannot save what it remembers, the report says: "The site could not save its record of the students mentors have been emailed about, so the next sync tries again. Leave "Students assigned to a mentor" as it is until a sync ends without this line." It means the database refused the site's record of who has been emailed, so that sync emailed no more mentors, and the next sync tries again.
- Until the welcome emails Airtable sends are switched off, the mentor is also copied on the student's welcome email, so for a while a mentor gets two messages about one student.

#### The public list of mentors

The mentors sync keeps a list of active mentors for a mentor directory: name, WordPress.org profile, country, languages and whether sponsored. No address.

- Only a run that read the whole Mentors table and named every country and language replaces it. A linked table it could not read is named under **Warnings**.
- The list is as fresh as the last finished mentors sync.
- Who sponsors each mentor is read from the **Sponsors** screen, from *Approved* sponsors that are not test sponsors. A change there shows at once.

#### Corrections during an institutions sync

A school's details corrected on the site go to Airtable, then to the site's copy. If an institutions sync is reading then, the correction asks for one more run five minutes later. Only one waits at a time, and it keeps to **Automatic sync**. A correction the site could not copy at once is in Airtable already and arrives with the next run.

Once the site keeps the record, the order turns round: the site's list first, then Airtable's copy. See [[Airtable's copy of the record]].

Once the site keeps the record, an institutions sync may also report: "The site's list is behind on the agreement of {institution}, so its page was left as it is. Tell the product owner." It means the site's list holds an older agreement status for that school than its Institution Dashboard does, so the sync left the school's access as it was rather than take it away. `WPCredits Program > Institutions` shows that line for each such school, above the tabs, until the list is right again.

#### The Slack message for a new institution

After an institutions sync, the site posts on Slack for each institution newly at *Confirmed*. It uses the **Slack webhook** on the **Mentor Status Checker** screen, listed beneath **Tools** in the `WPCredits Program` menu. With none saved, nothing is sent or recorded.

- It gives the name, the city and country, the Administrator where one is assigned, and the new total of confirmed institutions.
- Up to three get a message each; more get one message naming them all.
- Each is announced once. The first run with a webhook records those already *Confirmed* and says nothing.
- A **Confirmed on** date over 30 days ago is recorded silently. An empty date is announced.
- Test institutions are never announced or counted. A refused message is sent again next run.

#### The site's own record of students and mentors

Since 1.123.114 the site can begin keeping its own record of students and mentors, in the background, beside Airtable. It is the first step of moving the two off Airtable. It is a **fill**, run by the students sync and the mentors sync, and it is off until someone ticks **Fill the site's record from Airtable at each sync** at `Settings > Advanced`. See [[The Advanced tab]].

- Until the move, a few places read this record and change nothing in it. Since 1.123.119 they are the **Students** and **Mentors** views and their cards, which are read only, the **Watch** card, WordPress's privacy tools and the program's figures. A student, a mentor and a school see the same pages and emails with the box ticked as with it unticked.
- A fill reads the Students, Students Reports, Feedback and Mentors tables to the last row. It writes the record only for rows that changed since the last fill, and then compares the record with what the site shows today.
- It sends no email, makes no account, changes no role and writes nothing to Airtable.
- Each sync does its own work first, and the fill follows as a last step, **Filling the site's record**. The run stays running until the fill ends.
- A table that is read short, or that fails, writes nothing.
- A row that has gone from Airtable stays on the site's record. The fill never deletes. It lists the row under *Gone from Airtable*, and leaves it.
- With the box ticked, a student's report images are fetched into the site. They appear in the Media Library as private items, as the images a student uploads on the Student Report Card do.
- A certificate code the fill finds is kept sealed. Nothing here prints one.

##### The Students and mentors move card

On the **Watch** view of the Administrator Dashboard. It reads the report the last fill stored, and builds nothing. It adds nothing to the **Watch** menu's count.

- The number beside the title is how many rows block the move. The words after it say how many rows block it and how many are good to know. With none blocking: "Nothing blocks the move."
- Before any fill has finished, the words are "No fill has run yet.", and the body says how to run one.
- A blocking row is a table row with four columns. **Case** says what is wrong in words. **Who** is the student's or mentor's address, printed and never a link. **Airtable rows** are the record IDs of the rows involved. **What to do** says how to put it right.
- Put a blocking row right in Airtable, as **What to do** says. The next fill compares again. The row leaves the card when the next complete fill finds it right.
- **Good to know** is a closed fold under the table, with the same four columns. Its rows do not block the move. One kind is *Gone from Airtable*: the row stays on the site.
- Under **Counts**: the students, the enrollments by state, the mentors by state, and the files listed and stored.
- Under the counts, the last fill's facts. When it finished, whether it was complete and which tables it read, and the error it ended with when it ended with one.
- Each table shows its first 50 rows. A line under it says how many more `wp wpcredits people_parity` lists.
- Since 1.123.119 the card also shows the freeze and each step of the switch as it is stamped, such as "Step 3, the emails marked as sent: done" with the time in UTC. While the record is frozen it says "The record is frozen for the move since" a time "until" another, and "The time was moved once." when it was.
- Once the site keeps the record, **Good to know** can hold three more lists. **Welcomes that may be owed** lists students enrolled before the move with no mentor, who got no welcome: send it from the enrollment card if it is still owed. **Emails not recorded as sent** lists a student who left or graduated on the site whose email is not recorded as sent: check the **Log** in **Tools > Emails** first, and if it is not there, write to the student yourself with the words in **Tools > Emails** and copy the people the email copies. A student whose own certificate code differs from the track's keeps it, and the card says so.

A fill that fails shows on this card, and not on the **Sync** tab. The sync's own run ends *done* all the same. Read the card's last lines when something looks wrong:

- "The last fill was not complete: not every row of ... was read." The fill wrote nothing of what it could not read whole. The next complete fill of that group reads the rows again.
- "The last fill was skipped: a fill was already running." Another fill held the lock. Nothing was written.
- "The last fill ended with an error: ..." The sentence after it says why.
- A row *Not compared yet* or *The last fill was not complete* in the table says the same of one group, until a complete fill of that group compares it.
- The card shows the last fill that finished. While a fill is still running, the **Sync** tab shows its step, and the card still shows the one before, or "No fill has run yet."

When a certificate code column was renamed in Airtable, the fill stops before it writes anything. The card says "A certificate code column read before is no longer in Airtable (...), so nothing was written.", with the column's name. Give the column its name back in Airtable. The next fill goes on. A column that is new does not stop a fill.

##### The three commands

All three print counts, and never a name, an address or a record ID. None sends an email, makes an account or writes to Airtable.

- `wp wpcredits people_fill` runs both fills, students and mentors, to the end in one go, builds the report and prints the counts: the rows read from each table, the students, the enrollments and the mentor records by state, what was written and what was unchanged, the rows that block the move and the rows good to know, the files listed and stored, the certificate codes sealed and held, and the time taken. It runs whether or not the box is ticked. It lists the files of the Students Reports rows and fetches none. It refuses while another fill is running: "A fill is running. Wait until it finishes, then run the command again." A fill that did not complete prints only the rows read and the time, then the error.
- `wp wpcredits people_fill --remove=<key>` takes one record off the site's record, by its key, which the card's **Airtable rows** column gives for a *Two records for one enrollment* row. Without `--yes` it says what would be removed, and removes nothing. With `--yes` the record is marked removed. Nothing is deleted. Run with `--user`, the account must be an Administrator's.
- `wp wpcredits people_parity` prints the report the last fill stored, with the rows that block the move first, then those that are good to know, then every difference. `--counts` prints the counts alone. It builds nothing and writes nothing. With no report stored it says so.
- `wp wpcredits people_import` reads the same four tables and plans what the record does not carry yet: a mentor application for each mentor at *Vetted - positive* who has none on the site. It asks for no fill, and prints counts only.

`wp wpcredits people_import` in this release:

- Since 1.123.119 a run that writes works on the live site as on a copy, until the site keeps the record. Once the site keeps the record it is refused with "The site keeps the students' and mentors' record now, so the import writes nothing. To read the record comments once more, use --comments-only." The applications it writes wait: no queue, feed, checker or lapse reaches them until the switch, whatever **Make mentors from applications** says. From the switch they show in the **Selected (course pending)** view, and the days they lapse after are counted from the switch.
- A run that writes needs a fill complete within the last 30 minutes. Without `--yes` it prints what it would write and stops.
- `--save=<file>` keeps what was read, as a file, for a rehearsal on a copy. The file holds personal data. Put it in a folder of your own that exists, outside the plugin's folder, WordPress's folder, the content and uploads folders and every repository. A folder inside a git work tree is refused. A name that is already there is refused, a link is refused, and nothing is written over. The file is made readable by your account alone.
- On the live site a saved read goes to standard output only: `--save=-`, with `--dry-run`. It is not saved on the site, so nothing is left on the server's disk. Pipe it to a file on your own computer.
- `--from=<file>` reads a saved file instead of Airtable. `--since-last` leaves out rows unchanged since the last run that wrote; it cannot be used with `--save`, because a saved read is whole. `--files` counts the report images of the rows read on any run that does not write, and fetches them on one that does, where the site may.
- Since 1.123.119 a run that writes, from a read of Airtable and not of a saved file, also brings the records' Notes cells over as notes, and, unless you give `--skip-comments`, the record comments. A Notes cell that changed in Airtable since comes with a later run as a new note signed "Changed in Airtable". Neither is read while the site's privacy tools are not loaded. `--skip-comments` is for a token without the `data.recordComments:read` scope, and a later run without it brings the comments over.
- `--comments-only --yes` is a run of its own: it reads the record comments of every record the site holds once more, about an hour, and brings over the ones not here yet. It reads no table, and it is the one run that works once the site keeps the record.
- `--archive=<file>`, or `--archive=-` for standard output, is a run of its own with no other option. It writes the private archive of what does not come over, rows only. Keep it outside every repository too. Since 1.123.119, `--archive=- --held` keeps the held columns in the archive, on standard output only, while the site's privacy tools are loaded.

##### The move on the day

Since 1.123.119. These commands run the move itself. Run them with `--user=<login>`, so the history names who acted.

- `wp wpcredits people_owed` prints what the site still owes Airtable before the freeze. `--write` writes every waiting or failed registration to Airtable now. Run it before `people_freeze`, because the switch asks for nothing to be owed.
- `wp wpcredits people_freeze on --until="2026-12-28 02:00"` freezes the record, with the time in UTC, and `wp wpcredits people_freeze off` lifts it. While the record is frozen, every save of a student's or a mentor's row waits with what was typed kept, neither sync runs, and everything can still be read. The **Student Report Card**, the Sync tabs and the **Watch** card say so. The freeze never lifts by itself at its time. The time can be moved once, by 30 minutes at most.
- The freeze is refused while a sync runs, while a school's import runs, and once the site keeps the record. If it answers that the record is frozen and could not be taken back, run `people_freeze off`, wait a minute, then freeze again.
- `wp wpcredits people_switch --dry-run` prints the twelve conditions of the move in order, each met or refused with what to do, and how many accounts' keys the move would clear. The comparing fill runs only in the real run. Conditions 7, 11 and 12 (the history import, the certificate codes and the privacy tools) refuse until each is on the site, and condition 10 asks that the **Enrollments** emails are read and saved in **Tools > Emails**.
- `wp wpcredits people_switch` prints the Airtable steps of the day first. Without `--yes` it stops after its first step. `--yes` says the Airtable steps are done. It runs the move in eight steps, one line each, counts only: comparing with Airtable, the registrations of the freeze, the emails marked as sent, the views rebuilt, the accounts' keys, the Airtable tools retired, the setting turned on, the freeze lifted. Each step is stamped when it ends. When a step is refused or the run stops, put the cause right and run the command again: it goes on from the first step not stamped. `--stop-after=<step>` is for a rehearsal copy only.
- Step 2 makes an enrollment of each registration made during the freeze, and sends nothing. Step 3 marks the emails of before the move as sent, and sends nothing. Step 8 lifts the freeze and sends, once, the **New student registered** email to Administrators and the received email to each student of those registrations, or the already registered email to a student the step filed so.
- `wp wpcredits people_switch --abandon` gives up a run of the move before the setting is turned on, and after the two refusals that say "Start over". It undoes the steps made, lifts the freeze, and sends the already registered email to each student the run filed so, when nothing was sent them. It prints counts and post IDs only. `--abandon --dry-run` says what it would do and writes nothing. Once the site keeps the record, it is refused, and the way back is the way out.
- The way back is **Settings > Advanced** with the box unticked, or `wp wpcredits setting set people_on_site off`. It keeps every account changed on the site since the move: the syncs leave that account's role, school and list of students alone, and name it in their report. `wp wpcredits people_kept` lists the kept accounts, one ID a line, and `--clear --yes` ends the keeping, so the next sync may take a role away.
- `wp wpcredits people_changes --since="2026-12-28 02:00"` is the list for the way back. Run it after a way back, with the time the move began, in UTC. It prints every change the site made to a student's enrollment or a mentor's record since that time, as CSV, oldest first, with one line for each field a change touched, so an Administrator can type the changes into Airtable by hand.
- `people_changes` writes nothing on the server: redirect its output to a file on your own computer, such as `> changes.csv`. The nine columns are **When (UTC)**, **Kind**, **Key**, **Airtable IDs**, **Field**, **From**, **To**, **By** and **Ground**. An `access` line with an empty **To** means the student's accessibility needs were cleared.
- `people_changes` leaves out the mentor fill's own rows and the notes import's own rows, since Airtable holds what they brought. A graduation's sealed certificate code is never printed. Notes and record comments written on the site have no history row, so they are not in the list: they stay on the site.
- `wp wpcredits people_views --rebuild` writes every list, roster, directory and account key again from the record, once the site keeps it. Without `--yes` it says what it would do. It prints counts only. Run it when a view says something the record does not.
- `wp wpcredits track_certificate <track>` writes a track's certificate rule from JSON on standard input, with no publishing. `--dry-run` shows what would be written, and `--remove` takes the rule away. `wp wpcredits certificate_code <track>` keeps the track's certificate code sealed, typed on standard input and never as an argument. It prints nothing of what was typed.

##### After the switch

Since 1.123.119, once the site keeps the record:

- Publishing a track makes no Airtable column, because a track's answers are kept on the enrollment. The Student Duplicate Finder is retired, and its Delete is refused.
- Enrolling a student gives them an account: the one at that address, or a new one with an invitation while invitations are on. An address that belongs to a mentor, a school member or a sponsor is left for an Administrator, and the **History** says why. An address that belongs to an Administrator's account gets no student account.
- A closed enrollment takes the Student role under **When a student leaves the program**, and a graduate keeps it. A mentor made inactive loses the Mentor role under **When a mentor is no longer active**, and keeps the account.
- Deleting an account puts each enrollment it held back with its address, so WordPress's "Attribute all content to" moves none of them to another account. Nothing is deleted.

##### Privacy tools

Since 1.123.119 WordPress's privacy tools under Tools, **Export Personal Data** and **Erase Personal Data**, reach the site's record of students and mentors. They work with the setting off as on, and they are asked for a person by email address.

- **Export Personal Data** gives each enrollment with the Administrators' notes about it and its history, the person's mentor record, and the registrations sent from the address, except one whose address was never confirmed. It also gives a mentor's notes and calls about the student, a mentor's applications, and the person's rows in a school's lists. It never gives a certificate code. An enrollment stored at the address while another account holds it appears as its address alone, so ask for that account's own address too.
- **Erase Personal Data** makes each enrollment and mentor record read "Erased", and keeps its track, state, school, dates and hours, so the counts stay. It deletes the notes, the files, the registrations and the reason and note in each history row. A mentor's note or call about the student alone is deleted, and a group session's note or session keeps the other students and loses this person only. The account stays, since WordPress owns it: delete it separately if asked. Before the move, also erase the person's rows in Airtable, since the next fill would bring them back.
- While a record is being erased, every save of it is refused with "This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it." The erasure says it is done only after it reads the record back clean: no note, no file, no entry in the fill's registry, no mentor note, call or booking about it, and no reason or note in its history. What could not be erased is said, and running the erasure again finishes it. A list that is still importing is left for a later run.
- A group note that is saved while another attendee is being erased still reaches the students who stay on it.
- The daily run, at 00:15 UTC, once the site keeps the record and never while the record is frozen, deletes an enrollment's accessibility needs 90 days after it closed, counted from its newest move into a closed state, or from the switch when it has none. It deletes an enrollment marked **Spam** from **Waiting for a decision** 30 days after that move, with its files, notes and history rows. It deletes a half-written enrollment that is more than a day old.

##### The program's figures

Since 1.123.119 the site has a public feed of the program's figures at `/wp-json/wpcpm/v1/program-figures`. It gives numbers and never a person.

- By calendar month: the students registered, enrolled, graduated, dropped out and not continuing, and the mentors activated. Today: the current students by track, by country and by confirmed school, and the mentors by state.
- Until the site keeps the record, the five student figures of every month, the tracks, the countries and the students with and without a mentor are empty, and each school's count comes from its roster. Once it keeps the record, the five student figures count from the switch's month, and months before it stay empty.
- A count of one to four in the breakdown by country, the breakdown by school and the feedback answers is given as "<5". From five up it is rounded to the nearest 5.
- The figures can be up to 30 minutes old: the site keeps its answer 15 minutes, and a cache on the way may keep it 15 more. One address may ask 60 times an hour.
- The outcome figures on the homepage are counted from the site's record from the switch, and the figures' command reads no Airtable field then. `wp wpcredits outcome_figures --refresh --dry-run` prints the counts first. A count that fell or moved more than the guards allow is held until `wp wpcredits outcome_figures --refresh --accept` stores it, once a person has checked it.
- Two private routes serve the post-graduation snapshot script: one lists the graduates, and one stores a monthly snapshot. They answer only the account that holds the capability `wpcpm_snapshots`. No role has it: it is given to the one account the script signs in as.

#### Commands for the command line

- `wp wpcredits sync_mentors` runs the mentors sync. Add `--dry-run` to change nothing, `--accept` to pass the count check once, `--restart` to start again during a run.
- `wp wpcredits mentor_airtable_row <reference>` prints the Mentors row a test application would write, and writes nothing.
- `wp wpcredits mentor_airtable_row --check --email=<address>` writes a test row to the Mentors table, reads it back and deletes it. Run it before switching on **Make mentors from applications**. After an error, delete any row left in Airtable.
- `wp wpcredits setting get <key>` prints a setting, a secret masked. `wp wpcredits setting set <key> <value>` changes it by the screen's rules; add `--dry-run` to only show the change. For a **Who is mailed** list, `everyone` means every Administrator.
- Change a live setting one way at a time: an open settings tab saves its own copy.
- `wp wpcredits setting set institutions_on_site on` (or `off`) asks the same questions as the **Advanced** tab's save. It is for the product owner: the screen is the way. See [[Let the site keep the record of institutions]].
- `wp wpcredits people_fill`, `wp wpcredits people_parity` and `wp wpcredits people_import` work on the site's own record of students and mentors. Since 1.123.119 so do `wp wpcredits people_owed`, `people_freeze`, `people_switch`, `people_kept`, `people_changes`, `people_views`, `track_certificate` and `certificate_code`. See [[The site's own record of students and mentors]].
- `wp wpcredits institutions_import` brings over what Airtable alone holds of the talks, once, before the switch. See [[Run the import from Airtable]].
- `wp wpcredits start_pages` makes the Start here page (`/start-here/`) and the Team Matcher page (`/find-your-team/`), keeping pages that exist. The Team Matcher page needs the Find Your Team plugin active.

### Invitations

An invitation is an email with a link to set a password. Each new link cancels the one before, so only the newest email works.

- In bulk: switch **Invitation emails** on before a sync (`WPCredits Program > Settings`, tab **Students and mentors**). It is off by default, since a first sync creates around ninety accounts.
- By hand: **Send invite** or **Resend invite** on a row of the **Accounts** tab of the Students, Mentors, Institutions and Sponsors screens. Several ticked rows go under **Bulk actions**.
- A bulk send is queued and goes out ten at a time. A card counts what is sent and left.

#### When an invitation is not sent

- A second invitation to the same person within 15 minutes is not sent. The screen says so, and a bulk send leaves them out.
- An invitation the mail host refuses does not count as sent, and the 15 minutes do not start. It has still canceled the earlier link, so send another once the email works.
- A finished bulk send counts how many were not sent. They were refused, already being sent, invited in the last 15 minutes, gone, or held for an Administrator.
- The **Log** of `WPCredits Program > Tools > Emails` shows each refusal. It keeps 30 days.

#### The mentor's invitation

**Invitation: mentor** also carries the welcome. It names the two Start here posts, the five student courses, the mentors' private Slack channel and the mentor resource folder.

- The courses' invitation links and the folder's link are private. An Administrator types them into the template, over its line in square brackets, before any mentor is sent it.
- Once you save an edit, the site sends your edit instead of the shipped text.
- A reply goes to **Contact address in emails** (`Tools > Emails`, tab **Signature and footer**), while it holds an address.

Activating a mentor application queues this invitation whatever **Invitation emails** says, but never for an Administrator's account. It is held when the account is linked by WordPress.org username alone, or another account also answers for the applicant. Confirm the account, then press **Send invite** on its row in the Mentors screen's **Accounts** tab.

The **Activated** view of the Mentors screen's **Waiting for review** tab says what became of each one.

#### A student's invitation from the Institution Dashboard

A student with no sign-in on record has a line on their card, on the school's **Students** view. It says when the last invitation went, with **Resend invitation** (**Send invitation** when none went).

- The school's representatives can press it, and so can an Administrator who opened the dashboard. Tutors cannot. No Administrator is emailed.
- The 15 minutes apply, and each school can send 20 a day. A press that sends nothing does not count.
- A held invitation shows no button: the card says the Administrators send it once they confirm the account.
- The school learns only whether a sign-in is on record, never when.
- Each send is in the **Log**, and in the **History** card under **For Administrators**.

Step by step: [[Invite a student, or several]]; [[A student the sync skipped, and a held invitation]]; [[A held invitation, and an Airtable row that was refused]]; [[Change the words of an email and test it]].

### Who follows an institution up

A school's assigned Administrator is its contact at the program. **Areas of responsibility** decide who it is (`WPCredits Program > Settings`, tab **Institutions**): the country's own Administrator first, then the region's.

Once any area is set, the Countries table in Airtable no longer decides who follows a school up. Only an Administrator can be assigned. Someone who stops being an Administrator stays on the record but is nobody's contact.

| When | Who it gets | Who is emailed |
|---|---|---|
| A school applies on this site | Its area's Administrator | That Administrator alone (**Institution assigned, to the Administrator**) |
| No area covers the applicant | Nobody | **Who is emailed about institutions**, or every Administrator when it is empty |
| The application is approved | The application's Administrator, or else today's area Administrator | Nobody |
| The sync reads a school added in Airtable, while Airtable keeps the record | Its area's Administrator | That Administrator |
| A lead is added in the Talks view | Its area's Administrator | That Administrator, unless they added it |
| You change it on the details card, or on the Talks card once the site keeps the record | Whoever you choose, or **Nobody** | The new Administrator, unless they made the change |

- An application held for review or filed as spam emails no Administrator. When the assigned Administrator's email fails, nobody else is emailed, and the application is marked.
- Approval and the sync never replace an Administrator the school has, or **Nobody**. The sync assigns only schools it had not read before, and none on its first read or after the stored list of schools was rebuilt.
- The sync sends at most five emails a run, and none for a test institution. With more than ten new schools in one read, it assigns none.
- A school no area covers stays unassigned until you assign it. Each change is in the school's history.

**Who is emailed about institutions** still decides who hears about the rest: agreements to review, their reminders, template problems and an institution's last member leaving.

The Institutions screen's queues and the Administrator Dashboard's application card say who an application is assigned to. The school's Institution Dashboard shows its Administrator under **Your contact at the program**, with their booking link.

#### Seeding the areas and assignments

`wp wpcredits institutions_seed`, run on the server, fills the areas, booking links, assignments and tutor lists from Airtable.

- `--dry-run` writes nothing and names each school it cannot assign, and why. `--yes` skips the question "Write this to the site?".
- It changes nothing in Airtable, and sends no email.
- It gives each country the Administrator whose address matches its Countries contact. It leaves regions empty, and writes no area while the site holds any.
- It never replaces what is already there, so it can run again.

#### Tutors

An invitation to a school has a **Level**: a **Representative** works the page, and a **Tutor** only reads the students, their Student Report Cards and the semester reports. Until the agreement is accepted, a tutor sees no more than a visitor. Each level has its own invitation email, and **Resend** keeps the level.

The school's tutor list is the names a student can pick in the **Tutor** box, kept in the **Tutors** section of the **Representatives and tutors** card. **Add a tutor** sends no email and makes no account, and **Remove** keeps any account. A tutor who accepts a **Tutor** invitation is added to it.

Step by step: [[Give a country or a region to an Administrator]]; [[Close a "no area" gap]]; [[Assign a school to another Administrator, or to nobody]]; [[Choose who is emailed about institutions, mentors and students]]; [[Run the seed command]]; [[Invite a representative or a tutor for a school, and keep its tutor list]].

### The talks with institutions

The talks are everything the program does with one school on its way in: its stage, the next step, the day to follow up, and your notes.

Who keeps the record of institutions is one setting: **Institutions' record**, at `WPCredits Program > Settings`, tab **Advanced**. While it is off, Airtable keeps the record, as before, and nothing in this part is shown. Once **The site keeps the record, and Airtable gets a copy** is saved, the site keeps each school's talks, and Airtable gets a copy of what it has columns for.

The stages, in order:

| Stage | Who sets it | Can be due |
|---|---|---|
| Lead | Set when a lead is added: a school the program has not talked to yet | Yes |
| First Contact Made | You, on the Talks card | Yes |
| Call Scheduled | You | Yes |
| Info Sent | You | Yes |
| Waiting on Reply | You | Yes |
| Under Review | You | Yes |
| Agreement Sent | You | Yes |
| Confirmed | The Collaboration Agreement, when it is accepted or recorded as on file | No |
| Student | You, once the agreement is settled | No |
| Not Moving Forward | You, to end the talks | No |
| SPAM | You | No |
| Revisit Later | You, to pause the talks. **Follow up on** moves 90 days ahead when you left the date as it was | Yes |

With the default **Institution pipeline stages**, a move to Not Moving Forward, SPAM or Revisit Later asks first, then takes away the school's access. See [[A school leaves the active stages, and comes back]].

Where each thing is done:

- The **Talks** view, `Administrator Dashboard > Talks`: every school by stage, the follow-ups due, **Find a school** and **Add a lead**. See [[The Talks view]].
- The Talks card: one school's stage, next step, follow-up date, notes and the rest, first under **For Administrators** on its Institution Dashboard. See [[The Talks card]].
- A lead's page: the Talks card of a lead, opened from the **Talks** view. See [[Leads]].

Your daily jobs:

- [[Read the follow-ups due and open a school's talks]]
- [[Change a school's stage, next step and follow-up date]]
- [[Add a note to a school's talks]]
- [[Add a lead]]
- [[Move a lead into the talks as an institution]]
- [[The Monday email of follow-ups due arrived]]

Airtable still gets a copy of a school's fields, but never the notes or the leads. See [[Airtable's copy of the record]].

#### The Talks view

Where an Administrator sees the talks with every school at once, and what is due. Only Administrators see it, and only once the site keeps the record.

{{image:talks-view|The Talks view: how many follow-ups are due, the table Follow-ups due, and the schools by stage. Names shown are examples.}}

`Administrator Dashboard > Talks`, after **Watch** in the menu, with an amber number: your own follow-ups due.

- The head says how many follow-ups are due and which is the oldest, or "No follow-up is due". **Add a lead** stands in the head.
- At its top right, "Showing your schools" with **Show all schools**, or "Showing all schools" with **Show your schools**. Your schools are the default for every Administrator.
- **Find a school**, with **Find**, and **Clear** while words are asked for.
- **Follow-ups due**: **School**, **Next step** and **Follow up on**, oldest first.
- A list for each stage from Lead to Confirmed, then **No stage**, each heading with its count in words. Then folded: Revisit Later, Not Moving Forward, SPAM and each stage the site's lists do not hold, A to Z.
- A stage shows 20 schools, then a link to show all of them.
- A school at Student is in no list: **Find a school** finds it.
- Each row: the name, a tag **Not assigned** or **Closed**, where it is, its Administrator, the next step and the follow-up day.
- **Add a lead**, folded, at the end of the view.
- A lead's page: the lead's name as the title, then its Talks card. A lead that became an institution says "This lead is an institution now: {school}."

How to: [[Read the follow-ups due and open a school's talks]]; [[Add a lead]]; [[Find a school in the talks]].

#### The Talks card

Where one school's talks are changed. Only Administrators see it, and only once the site keeps the record: it is the first card of **For Administrators** on a school's Institution Dashboard, and the card on a lead's page.

{{image:talks-card|A school's Talks card: its stage, next step, follow-up date, last contact and help desk link, with Open the help desk link under its box. Names shown are examples.}}

| Field | What it holds | Changed |
|---|---|---|
| **Stage** | Where the talks stand | On the card. Confirmed comes from the agreement. See [[The stages the Talks card offers]]. |
| **Next step** | What is to be done next, one line of at most 200 characters | On the card |
| **Follow up on** | The day to follow up | On the card. Revisit Later sets it 90 days ahead when you left the date as it was. |
| **Last contact** | The day of the last contact, never after today | On the card. It starts as the import or the lead left it. |
| **Assigned Administrator** | Who follows the school up | On the card |
| **Country** | The school's country | On the card |
| **Help desk link** | The school's help desk address, starting with https://, opened by **Open the help desk link** under the box | On the card. It starts as the import or the lead left it. |
| **City**, **Contact person**, **Contact's email** | A lead's own | On a lead's card |
| **Estimated students** | A whole number from 0 to 100000 | On the card |
| **First students begin** | A day | On the card |
| **Program details** | What the school asks for, at most 5,000 characters | On the card. See [[Program details]]. |
| **Notes** | Notes, each signed and dated, newest first | Added on the card, never changed |
| **Contact person**, **Contact's email**, under **On record** | A school's contact | On **Your institution's details** |
| **Lead owner**, under **On record** | The owner the import brought from the Outreach Tracker | No screen changes it |

- Beside the name, **Past due** when the follow-up date is before today, or **Closed** for a closed lead.
- The fields stand in the table's order, a school's **Help desk link** after **Country**, where a lead's card has it.
- One **Save**. A lead's row adds **Close this lead** or **Reopen this lead**, and a closed lead's **Delete this lead**.
- Under **Stage**: "Since {day}, by {name}.", the stage's last change.
- A save made after someone else changed the same talks is refused, and the card shows the values as they are now.
- While another request changes the same school, a save changes nothing and says "Someone else is changing these talks just now, so nothing was saved. Try again in a moment."

How to: [[Change a school's stage, next step and follow-up date]]; [[Add a note to a school's talks]]; [[Record what a school asks for]]; [[Assign a school to another Administrator, or to nobody]].

#### The stages the Talks card offers

| The school | **Stage** offers |
|---|---|
| A lead | Lead, and First Contact Made to Agreement Sent |
| A closed lead | Lead alone |
| A school whose Collaboration Agreement is not settled | First Contact Made to Agreement Sent, Not Moving Forward, SPAM, Revisit Later |
| A school whose agreement is accepted or on file | Confirmed, Student, Not Moving Forward, SPAM, Revisit Later |

- The stage the school is at is always offered too, so a save that does not touch it keeps it.
- A move to a stage outside **Institution pipeline stages** asks first, then takes away the school's agreement record, as a sync does. See [[A school leaves the active stages, and comes back]].
- Moving to Revisit Later sets the follow-up 90 days ahead, when you left the date as it was.

#### Leads

A lead is a school the program has not talked to yet, kept on the site alone. Only Administrators see leads, on the **Talks** view and on each lead's own page.

{{image:talks-lead-page|A lead's page: its name, then its Talks card with its own city, contact and help desk link. Names shown are examples.}}

- It is added on the **Talks** view, or brought over from the Outreach Tracker by the import.
- Its page holds its Talks card, with its own **City**, **Contact person**, **Contact's email** and **Help desk link**, which must start with https://. Its **Last contact** is changed there too.
- It is never written to Airtable. It gets an Airtable record only when it moves into the talks as an institution, at First Contact Made to Agreement Sent.
- It is assigned by its country's area when it is added.
- A lead that goes nowhere is closed, and can be reopened. A closed lead keeps everything, and in the **Talks** view only **Find a school** shows it.
- A closed lead can be deleted. It goes to WordPress's Trash with its notes. No screen brings it back.
- The lead and its notes are gone for good only once WordPress empties its Trash. Until then, `Tools > Export Personal Data` and `Tools > Erase Personal Data` still find the lead by its contact's email.
- A name is used once in the talks, by a school or a lead.

How to: [[Add a lead]]; [[Close a lead, or reopen it]]; [[Move a lead into the talks as an institution]]; [[Delete a lead]].

#### Program details

One long text on the Talks card, for what a school or a lead asks for: hours, dates, reports.

- At most 5,000 characters. Lines are kept.
- Only Administrators see it. It never goes to a school and never to Airtable, and the Talks view and the Monday email do not show it.
- A lead's text goes with it when it becomes an institution.

Step by step: [[Record what a school asks for]].

#### The Monday email of follow-ups due

One email a week to each Administrator with follow-ups due. Its words are **Institution follow-ups due this week, to the Administrator**, in `Tools > Emails`.

- When: Mondays at 07:00 UTC, once a week, only while the site keeps the record. A switch saved on a Monday after 07:00 UTC sends the first one a week later.
- Who: each Administrator who has an area or an assigned school, and only when they have follow-ups due among their own schools. Nobody else is mailed.
- Subject: "[{site}] Follow-ups due this week: {count}". The count is the lines the email holds.
- Two lists: "These follow-ups are due, oldest first:" for your own schools, and "Not assigned to anybody:" for the ones nobody is assigned to. A list with no line is left out.
- Each line: the school, its next step and the day it was due, with a link to its talks.
- Due means the follow-up date is today or earlier, while the talks go on. See [[The words the screens use]].

How to: [[The Monday email of follow-ups due arrived]].

#### Airtable's copy of the record

Once the site keeps the record, the site is written first, and Airtable gets a copy, so what still reads Airtable reads the same school.

| Copied to Airtable | Kept on the site only |
|---|---|
| The name | The notes |
| The stage | **Program details** |
| The country and the city | **First students begin** |
| The website | The assigned Administrator |
| The contact person and email | The lead owner |
| The day it was confirmed | Leads, which are never written to Airtable |
| The next step and the follow-up date | |
| The last contact date | |
| **Estimated students** | |
| The help desk link | |

- What changed is sent right after the save, with any earlier change of the same school that Airtable has not taken yet.
- When Airtable refuses a copy, the change stands on the site, and `WPCredits Program > Institutions` lists the school above the tabs. The site tries again by itself: a new change goes with the next hourly run, and after each refused try a school waits twice as long, up to a day.
- The site never reads Airtable's Institutions table any more. An edit made there after the switch stays only in Airtable, until the site's next copy of that field writes over it.
- The Collaboration Agreement still writes Airtable first, as before.

How to: [[Read the notice about Airtable's copy]]; [[Give the record back to Airtable]].

#### A lead's contact and WordPress's personal data tools

`Tools > Export Personal Data` and `Tools > Erase Personal Data` find each lead whose **Contact's email** is the address asked for, a closed one or one in the Trash too, under **Institution leads**.

- The export holds the lead's institution, contact person and email. Nothing of the notes, **Program details** or the talks.
- The eraser blanks the contact person and the email. It keeps the lead, its talks and its notes.
- For a lead with notes it says "The lead {name} keeps its notes, which may name this person. A note cannot be changed: to remove them, close and delete the lead." See [[Delete a lead]].
- A lead being saved at that moment is left as it is: "The lead {name} was being saved and was left as it is. Run the erasure again."

#### The import from Airtable

`wp wpcredits institutions_import`, run once on the server by the product owner, before the switch. It brings over the talks fields, the notes, the record comments, the Outreach Tracker's rows as leads, and the tutors. It sends no email and writes nothing to Airtable. Each school's **History** says what was brought over.

Step by step: [[Run the import from Airtable]]; [[Let the site keep the record of institutions]].

### Pages the plugin owns

Activating the plugin creates these pages when they are missing. A page already at the address is used, and its text is not changed.

| Page | Address | Who can read it |
|---|---|---|
| Student Report Card | `/student-dashboard/` | Students |
| Mentor Report Card | `/mentor-dashboard/` | Mentors |
| Institution Dashboard | `/institution-dashboard/` | Institution accounts |
| Sponsor Dashboard | `/sponsor-dashboard/` | Sponsor accounts |
| Administrator Dashboard | `/administrator-dashboard/` | Administrators |
| Institution application | `/institution-application/` | Anyone |
| Mentor application | `/become-a-mentor/` | Anyone |
| Sponsor application | `/sponsor-application/` | Anyone |
| Student registration | `/student-registration/` | Anyone, never cached |
| Partners | `/partners/` | Anyone, while **Sponsor tiers** is on |

In Pages, the three application pages are titled "Bring WordPress Credits to your institution", "Become a mentor" and "Sponsor the WordPress Credits Program".

- Administrators can read every page. `/apply/` takes a visitor to the institution application.
- If a page goes missing, re-activate the plugin. The screen that uses it, and any Settings row that switches it on, say it is missing.
- The registration form's line for a school not on the list leads to the Student Interest Form while the **Student interest form** switch is on (tab **Students and mentors**) and its page is published. Else it leads to the institution application while that page is published. With neither, it asks the student to have a faculty member or the administration office get in touch.

The plugin makes no page for the Student Interest Form: add the **Student Interest Form** block to a page. Each interest is a private record on the site, never in Airtable. A spam one is deleted 30 days after it was marked as spam, a closed one 365 days after it was closed.

The Administrator guide is at `/administrator-guide/`, and `/program-manager-guide/` leads there.

The Institution Dashboard's guide button follows a published page at `institution-guide` on this site when there is one, and the handbook's institutions page until that page exists. The Sponsor Dashboard's guide button follows a published page at `sponsor-guide` on this site when there is one, and the handbook's sponsor guide until that page exists. Each release republishes both pages from the built Institution guide and Sponsor guide, so a change made to either page by hand lasts only until the next release. Since 1.123.96 the Institution Dashboard's button is **Institution guide** under **Help** in its menu, and this site's page opens in the dashboard's frame.

The Mentor Report Card's button does the same with `mentor-guide` and the handbook's Mentor guide. The Student Report Card's does so with `student-guide` and the Student guide.

Step by step: [[Open student registrations]]; [[Put the Student Interest Form on a page]]; [[Open the institution application form]]; [[Open applications to mentor]].

### Uninstall

Uninstall is deleting the plugin, not only deactivating it. What it deletes cannot be brought back.

Kept:

- Every account. One that held only a program role becomes a Subscriber.
- Every page the plugin made, the site's posts, and Media Library files, except sponsor logos nobody approved.
- The signed agreement files of schools and sponsors, with their key. A list of them is emailed to the site's **Administration Email Address** (`Settings > General`).

Deleted:

- The settings, your email edits and the email log.
- The plugin's roles, and every **Program access** level, so gated pages become public.
- The program details on accounts: record IDs, program, mentor links, availability, sign-in times, reminders.
- The records of institutions, students, mentors and sponsors: applications, agreement records, invitations, history, semester reports, registrations, interests, calls, notes, offers, codes, claims, reports and events.
- Track Builder tracks, header notices and the scheduled jobs.
- Since 1.123.101 Need help?'s index of the guides and the handbook, with its two tables.

Step by step: [[Before you uninstall the plugin]].

### When something is wrong

| What you see | What it means | What to do |
|---|---|---|
| A student or mentor has no account | The sync makes accounts only for the statuses you chose. | Compare their Airtable status with **Currently mentoring**, **Past students** or **Mentor status to sync** (tab **Students and mentors**). |
| A Student Report Card or Mentor Report Card shows old details | It shows what the last sync stored. | Run the sync by hand. |
| A mentor sees the wrong students | The mentor link in Airtable is wrong. The page follows records, not names. | Fix the link in Airtable, then sync. |
| Nobody can book a call | The mentor set no availability. Their Mentor Report Card says so. | Ask the mentor to set it. |
| Invitations do not arrive | *Handed to the mail server* means the site passed it on. The rest is the mail service's. | Read the **Log**, with **Area** set to **Invitations**. |
| A password link says it is invalid | They opened an older invitation, or the link expired. | Ask them to use the newest email, or "Lost your password?" on the login page. |
| A gated page is read by the wrong people | Its **Program access** level or the reader's role is not as expected. | Check both. Administrators read every level. |

Step by step: [[A student the sync skipped, and a held invitation]]; [[Run a sync by hand and read its report]]; [[Find out what the site sent to someone]]; [[Make a post readable by one group]].

## Semester reports

The site drafts each institution's report for a semester once it has ended.

- A daily job drafts it when every student is finished, or after **Drafting grace** if some are not. That is 7 to 365 days, 45 by default.
- It drafts at most ten a run, only while **Drafting** is on (on by default).
- It drafts only for schools at one of the **Institution pipeline stages** (tab **Advanced**), and never where a report already exists.
- It skips a semester that ended before it first ran. Press **Draft now** on the Institutions screen's **Semester reports** tab instead, at most 20 times a day per account.
- A job's draft is emailed to **Who reviews reports**, or every Administrator when it is empty.
- These settings are in `WPCredits Program > Settings`, tab **Institutions**, section **Semester reports**.

You review the draft on the school's Institution Dashboard, in its **Semester reports** view, then press **Approve this report**.

- The school sees it from then, with **Download PDF**, and its accounts are emailed. With no account, the screen says so: send the PDF yourself.
- Approval is refused while the students' consent answers cannot be read.
- **Reopen for editing** makes it a draft again, out of the school's view.

Step by step: [[A semester report: draft, review, approve, reopen]].

## The Administrator Dashboard

The Administrator Dashboard is the page at `/administrator-dashboard/`. Only Administrators can open it. Every number on it is read when the page loads.

### The dashboard's views

The page sits in the dashboards' frame: a top bar, a menu down the side and a main area as wide as the window.

- The top bar shows the words Education Directory, a **Homepage** link, and your photo and first name with **Log out** behind them. When the theme draws its own header, the frame shows only a slim bar with the **Menu** button.
- **Collapse menu** folds the menu to its icons, and the browser remembers it. On a tablet the menu shows icons alone; on a phone it opens from **Menu**.

| View | What it holds | Its count in the menu |
|---|---|---|
| **Overview** | The figures, then what waits for a decision | Red: the decisions that wait, as "2 wait" |
| **Watch** | Cards to keep an eye on this week | Amber: how many of **Offers running low**, **Duplicated students**, **Syncs and health** and **Students gone quiet** hold something |
| **Talks** | The talks with the schools and the leads, once the site keeps the record of institutions | Amber: your own follow-ups due |
| **Cohort timeline** | The next twelve months of students against the mentor places | None |
| **AI Mentor transcripts** | The students who talked to the AI Mentor in the last 90 days, and each one's transcript | None |
| **The program** | Three cards of numbers, then **Tools from our sponsors** with every live offer | None |
| **Program updates** | The newest update for Administrators, while there is one | None |

Under **In wp-admin**, **Mentors** counts the mentor applications waiting. The Administrator guide and each program update open in the same frame and menu.

### The figures at the top

The Overview opens with how many decisions wait for you. The next line names the queue that holds the oldest: "The oldest has waited 67 days, in Semester reports." **Review the oldest** opens that card, or `Mentors > Waiting for review` for a mentor application. With nothing waiting, it reads "Nothing waits for you today".

- The total adds each queue's number. **Semester reports** adds its reports to review, or its semesters due for drafting when none waits for review. So the total can be lower than the rows added up.
- Test institutions' items are left out of the total. They are also left out of the oldest, except a test institution's application, which can still be the oldest.

Under the head come up to four figures. The two shares show only while the homepage shows them, so one can be missing:

- the share of students who graduate rather than drop out;
- the share of graduates who would recommend the program, from the final survey;
- the active mentors, Administrators left out, with how many were seen (a sign-in or a visit) in the last 30 days;
- the programs running: tracks with a student in progress, and at how many institutions.

A line under them says when the two shares were read, and that the mentors and programs are as of today. With no share shown, it says only the second.

### The dashboard's cards

**Overview**, **Watch** and **The program** are lists of cards. Each card is one row, folded until you press it.

- The number beside the title is how many things the card holds. The words after it say where it stands, such as "2 waiting".
- On the Overview, a row also shows its oldest item's wait in red, as "67 days waiting". **Mentor applications** shows none. **Students waiting to graduate** counts from its oldest **Waiting since**.
- A link in an email, a decision's way back and **Review the oldest** each open the card they land on.
- Each card that waits for a decision has a **How to do this** link to its job in this guide. So do **Upcoming cohorts**, **Duplicated students**, **Syncs and health** and **Students gone quiet**.
- Each item to decide has one **Decide** row of buttons. Some decisions act when pressed, after any question they ask. Others open a panel under the row: a note's box, marked **Required** or **Optional**, or what the act does, then the button that acts, such as **Reject the application**, and **Cancel**.
- Only one panel per item is open at a time. **Cancel** closes it, and nothing is sent.
- When the main area is narrow, as on a phone, a table reads as one block per row. Nothing scrolls sideways.

A card with a home in wp-admin ends its body with a link there. On **The program**, a folded card also shows the link under its box:

| Card | Its link opens |
|---|---|
| **Institution applications**, **Collaboration Agreements**, **Requests from institutions** | **Open on the Institutions screen**, tab **Waiting for review** |
| **Semester reports** | **Open on the Institutions screen**, tab **Semester reports** |
| **Students waiting to graduate** | **Open on the Students screen**, filtered by *Pending graduation* |
| The sponsor queues | **Open on the Sponsors screen**, tab **Waiting for review**, at that queue's own card |
| **Offers running low**, **New interests**, **Sponsor reports** | **Open on the Sponsors screen**, tab **Offers and codes**, **Interests** or **Reports** |
| **Sponsor terms ending**, **Sponsors** | **Open on the Sponsors screen**, tab **Sponsors** |
| **Duplicated students** | **Open the Student Duplicate Finder** |
| **Upcoming cohorts** | **Open the cohort timeline** |
| **Mentor engagement** | **Open the Mentors screen's Engagement tab** |

#### Limits and what is left out

- **Institution applications**, **Sponsor applications**, **Sponsor posts to review**, **Sponsor offers to review** and **Sponsor Collaboration Agreements** list the 50 oldest. A line under the list says how many more wait, "listed here as these are decided". It links nowhere.
- **Collaboration Agreements** and **Requests from institutions** list up to 200, with no such line.
- **Students waiting to graduate** lists every student waiting, with no limit. See [[The card of students waiting to graduate]].
- **Offers running low**, **New interests**, and the folds of returned, revoked or out-of-force agreements stop at 50 without a word.
- **Sponsor posts to review**, **Sponsor offers to review** and **Sponsor Collaboration Agreements** count up to 200, then read *200+*, as the Sponsors screen does. **Sponsor applications** counts every one.
- A test institution, one whose name starts with TEST, has its items listed with the **Test** mark and left out of every count.
- Test sponsors are not left out: their posts, offers, agreements and applications are counted and listed like any other.
- **Requests from institutions** shows the 20 latest closed requests under **Recently closed**.

#### The cards to watch

| Card | What it holds |
|---|---|
| **Upcoming cohorts** | Students starting in the next six months; shown once the students sync has read a roster |
| **Offers running low** | Live code offers with fewer codes than their warning, fewest first |
| **Duplicated students** | What the Student Duplicate Finder's last scan found, as of that day |
| **New interests** | What sponsors wrote on their dashboards in the last 30 days |
| **Sponsor terms ending** | Approved sponsors whose term ends in the next 60 days, soonest first |
| **Syncs and health** | The syncs, each with an **Open** link to its screen; private storage; the last emails; **Locked accounts**, one account a line |
| **Students gone quiet** | See below; shown only while **Daily list** is not *Off* |
| **Students and mentors move** | Since 1.123.114. What the last fill of the site's own record of students and mentors found. See [[The site's own record of students and mentors]] |

**Syncs and health** counts what needs a look:

- While **Automatic sync** is on: a students, mentors or institutions sync whose last run left an error, or that finished no run in six hours.
- While it is off: only a sync whose last run left an error. The row's words begin "Automatic sync is off".
- Either way: the outcome figures' weekly read, when its last read was held or failed, or its figures are more than 29 days old and the homepage shows none.

### Where each queue is decided

**Waiting for you**, on the Overview, holds the queues, oldest first in each. Only a queue with something in it is drawn, as a row with **Review**. One sentence under the rows names the empty queues, each a link to its screen.

- A queue your last decision emptied is drawn once more, open, with the outcome.
- **Events** is a queue only while **Sponsor tiers** is on. Its row stays when nothing waits, with **Open**, and the sentence does not name it.

| Queue | Where you decide it |
|---|---|
| **Institution applications**, **Collaboration Agreements**, **Requests from institutions** and the sponsor queues | On its card here |
| **Students waiting to graduate** | Not on the site: you approve the quiz in Sensei grading on Learn and set the graduation in Airtable |
| **Mentor applications** | **Review** opens `Mentors > Waiting for review` |
| **Semester reports** | **Review** opens the report, where **Approve this report** is. **Draft now** makes a draft. |
| **Sponsor reports** | **Open** opens a draft to finish. **Draft now** makes one. |

- **Approve** on an institution application creates its Airtable record and its site account. **Approve** on a sponsor application creates the sponsor record and its site account.
- **Reinstate** on an institution's Collaboration Agreement is on `Institutions > Agreements`, under **Revoked agreements**, and on this page's **Collaboration Agreements** card while a signed agreement waits. **Revoke this agreement** is on `Institutions > Agreements` only.
- An item past the 50 a card lists is decided on its wp-admin screen.

Step by step: [[A school applied]]; [[A signed Collaboration Agreement arrived]]; [[Take an agreement out of force, or put it back]]; [[A semester report: draft, review, approve, reopen]]; [[A student is waiting to graduate]]; [[A company applied to sponsor]]; [[A sponsor's annual report]]; [[Find an application or agreement past the fifty the dashboard lists]].

#### A school's request to correct its details

**Requests from institutions** holds a school's request to correct its name, website, city, country or contact's email. The school sends it from its details card with **Ask to correct these** and **Send to an Administrator**.

- A school has one such request open at a time.
- **On record now** is read when the page loads, so a change made in Airtable since the school asked shows.
- The school can press **Withdraw it** until someone decides. The people in **Who is emailed about institutions** are then emailed, or every Administrator when it is empty.
- If two Administrators decide at once, only the first press acts. The second is told so.
- The Institutions screen's **Waiting for review** tab lists it as **Details to correct**.
- Under **Recently closed** it reads *Approved*, *Declined* or *Withdrawn*. Other requests read *Handled* or *Declined*.

The card also holds *A student to add*, raised for each student a school's confirmed import creates, and any older *A mentor is wanted*. You close them with **Mark as handled** or **Decline**.

Step by step: [[A school asks to correct its details]]; [[A school's other requests (a student to add, a mentor wanted)]].

### The cohort timeline's figures

The **Cohort timeline** view shows the next twelve months, the current one first, under half-year bands. The **Upcoming cohorts** card on **Watch** shows the next six. Both only read.

- The card's number is the students starting in the next six months, confirmed and in review.
- Its words name the first short month ("2 more mentors needed by March 2027"), else the first tight month, else "The mentors cover the next six months".

| Layer | Who it counts |
|---|---|
| **Already on the program** | A student whose status is in **Currently mentoring**, with a start date today or earlier |
| **Confirmed, starting** | The same, with a start date after today |
| **Registration in review** | A Students row with no status, or a registration from the site whose student the students sync has not read yet |

**Currently mentoring** is the list of statuses in `Settings > Students and mentors`, section **Who is on the program**.

- A student counts in every month their dates overlap.
- A month is short when the confirmed students alone are more than the places, and tight when only the registrations in review take it over.
- **Mentor places** is the active mentors times **Students per mentor** (`Settings > Students and mentors`, section **Cohort planning**: 1 to 20, default 3). It is the same every month.
- **Mentors to recruit** covers the busiest of the next six months, registrations in review included. The card's "needed by" counts confirmed students only.
- With no end date, a student counts for four months from the start. With no start date, a student is not counted.
- A student still in progress after their end date counts in the current month only.
- Interested leads, `SPAM`, `Duplicated`, past statuses and test institutions are left out.

Under each month of the timeline's chart, a plus sign gives the students starting and a minus sign those finishing. A short or tight month carries a flag with how many students are over. In **Month by month**, **Balance** compares the places with every student, in review included.

Since 1.123.116 a half-year over only one or two of the chart's months shows its year; point at it for the half-year's name. The places line's value stands just past its end, clear of the flags. A month's column is never narrower than its flag, so on a narrow screen the chart scrolls sideways.

Step by step: [[Read the cohort timeline: do we need more mentors?]].

### AI Mentor transcripts

The **AI Mentor transcripts** view, after **Cohort timeline**, is for Administrators. It shows while `Tools > Need help?`, **AI Mentor for these accounts**, lists a login, or while the site keeps a conversation.

- The list holds each account with messages in the last 90 days: **Student**, **Messages** and **Last message**, newest first.
- Since 1.123.116 **Student** and a transcript's heading name the student by their account's name. The record ID stands in when the account is no longer there. When more than one account shares a record, the list names each account on its own row, and the transcript's heading shows the record ID.
- A student's name opens that account's transcript: **Time**, **From** (*Student*, *AI Mentor* or *Tool call*) and **Message**. A reply lists its sources. A tool call shows its name and what it was given and returned. Since 1.123.111 a search keeps each passage's number, title and link, not its text, and what it was given is cut to 200 characters.
- Since 1.123.115, above the transcript, a section **AI Mentor memory** shows what the site remembers about the student, read only: the four lists under their headings and **Session summaries**, each with its date, newest first. It shows only while **Remember earlier sessions** is on, and only for a listed account that has notes. When the record has more than one account, each is headed *Account #* and its number, and **From** names the account on a student's message. An Administrator cannot change or delete the notes here; the student does that on the Student Report Card.
- **All AI Mentor transcripts** goes back to the list.
- Each time you open a transcript, the site writes a row to the audit log. **Read by** under the transcript lists the last five readers with the time.
- If the row cannot be written, the transcript does not open. The list shows *This transcript could not be opened just now. Try again in a moment.*
- The site keeps a conversation for 90 days and a daily job then deletes it. With no conversation, the list says *No AI Mentor conversations in the last 90 days.*

### The quiet-students card

**Students gone quiet** lists students on a track with no activity for the **Days of quiet** (`Settings > Students and mentors`, section **Quiet students**: 7 to 60, default 14). It shows only while **Daily list** is *Preview* or *On*.

- Activity is a sign-in, a visit, a call or group session, a report saved on the site or edited in Airtable, or **We've already talked**.
- The days count from the student's last activity, or from the later of the account's creation and the track's start when nothing came after it.
- A student with a call or group session booked ahead is never listed.
- The list is made once a day at 06:00 UTC. The card's words give the count and that day.
- Rows are grouped by the Administrator the student's institution is assigned to: **Your students**, each other Administrator, then **No Administrator assigned**.
- A test institution's student has the **Test** mark and is left out of the count.

| Column | What it shows |
|---|---|
| **Last seen** | The last activity and its date, or **Track started** or **Account made** when nothing came after |
| **Mentor** | The mentor, or **No mentor** |
| **Reminder** | **Would remind** in *Preview*. After a reminder, its date and "no reply". Or why no email goes: **Not mailed: test institution**, **Not mailed: quiet before the switch went On**. |

**We've already talked** counts as activity and takes the student off the list at once. The student, their mentor or any Administrator may press it. On the Report Cards it shows only while **Daily list** is *On*.

Step by step: [[Students who have gone quiet]]; [[Try the quiet-students list in Preview]]; [[Switch the quiet-students reminders on]].

### The card of students waiting to graduate

**Students waiting to graduate** is a queue on the Overview, after **Requests from institutions**. It lists every student on the site's rosters whose **Status** in Airtable's Students table is *Pending graduation*.

- Airtable sets that status when the student submits the third feedback form. The site sees it at the next students sync.
- The student leaves the card at the first students sync after Airtable sets *Graduate*, which its automation does when the *Graduation date* comes.
- The site sends no email about it.
- Rows are oldest first by **Waiting since**, then by the earlier end date, then by name.
- A test institution's student has the **Test** mark and is left out of the card's count, the page's headline and the menu's count.
- When no student or only a test institution's waits, the card is not drawn, and the line under the queues names it.
- The red age is the oldest **Waiting since**. `WPCredits Program > Overview` lists the card in **Waiting for a decision**, linked to the Students screen filtered by *Pending graduation*.
- Since 1.123.119, once the site keeps the record, the card reads the site's record, and each row has a **Graduate** link that opens that enrollment's card with its **Graduate** panel open. **Open on the Students view** replaces **Open on the Students screen**. The Overview also has a queue, **Students waiting for a decision**, right before it, which lists each registration at **Waiting for a decision** and ends with a way to the **Students** view at that filter.

| Column | What it shows |
|---|---|
| **Student** | The name, linked to the Student Report Card when the account and the page exist; the institution under it |
| **Track** | The course, linked to Learn when it has a course there, or **Not recorded** |
| **Mentor** | The mentor, or **No mentor**; **Not recorded** when the Students row names a mentor the site has not read |
| **Hours** | The hours logged, against the track's target when it has one, as "120 of 150"; or **Not recorded** |
| **Waiting since** | The day the students sync first saw the student pending, so up to one sync late; for a status the site set, the day the student finished Feedback form 3. *Before* a date: already pending at the first sync that kept these days. Empty with no account, or when the address is on two institutions' rows. |

- A student on two tracks that are both pending is listed twice, both lines naming the same track.
- A school the site's pipeline does not know reads **Not recorded** under the name.
- **Open on the Students screen** lists by the Students Reports table, so the two counts can differ for a while.
- A very long word in a name breaks inside the table.
- Airtable finds the student by the address typed into the third feedback form. A student who types another address is never marked and never listed: look for their Students row in Airtable.

Since 1.123.95 a student who finishes Feedback form 3 on their Student Report Card is set to *Pending graduation* by the site, and is on the card at once. It is the same whether the student or an Administrator saves the form.

- The site writes the **Status** of the student's own Students row, found by its record, never by an address.
- It writes only over a track, read in Airtable first, and only a row that still holds the address of the student's Students Reports row. A *Graduate* or a drop-out is never written over.
- It sets the status once for each program. After that, a later save of the form never sets it again while the student is on the same Students Reports row and track, so a student you put back on that track stays there. A student on a new program or another track is set again when they finish its form.
- A form finished before 1.123.95 is not touched.
- The status never costs the student anything. The answers are saved first, and the status adds at most about ten seconds to the save. If Airtable is slow or refuses, the students sync sets it.
- **Waiting since** is the day the student finished the form, also when the students sync set the status later.

If the status is not set at once, the student is listed all the same, with one of three lines under the name:

- "Finished Feedback form 3 on this site. The program's records do not say Pending graduation yet: each students sync tries again." Airtable refused, was slow, or something went wrong. The students sync tries again at the end of each run. It writes only a row still on a track in Airtable, read first. A run that finds Airtable not answering stops trying and says how many students wait for the next run.
- "Finished Feedback form 3 on this site. The site finds no Students row for this student in the program's records, so the status cannot be set: check the student's row there, and the next students sync sets it." No Students row matched: there is none, the address is on two institutions' rows, or the site holds no address for the student. Check the student's row in Airtable; the next students sync sets the status.
- "Finished Feedback form 3 on this site. The Students row on their track holds an email address other than this student's, so the status was not set: correct the row in the program's records, and the next students sync sets it." The row on the student's track holds an address other than the one on their Students Reports row. Correct the row in Airtable; the next students sync sets the status.
- An owed student's **Track** and **Hours** are the track they are on today.

The student leaves the card without a write when their status is no longer a track, for example *Graduate*, or when the students sync no longer reads them.

Step by step: [[A student is waiting to graduate]].

### The program view's cards

**The program** holds three cards, each folded.

#### The Sponsors card

It shows **Approved sponsors**, **With an account**, **Live offers** and **Claims this semester**, then the Approved sponsors by tier. A voided claim is not counted. Test sponsors are counted like any other.

#### The Programs running card

The card reads the students sync's copy of the rosters, so it is as old as the last students sync. The line under the table gives the oldest read.

- Per track: students in progress, and how many signed up this semester, a start date in the current half-year.
- **Finished this semester** counts status `Graduate` with an end date in the semester, across every track. A student who dropped out is not counted.
- **Mentors** counts distinct mentor names, so two mentors with one name count once.
- **Agreement** reads *Not started*, *Template generated*, *Awaiting review*, *Returned*, *Revoked*, *Accepted* or *On file*. **Report** reads *Not drafted*, *Draft* or *Approved*.
- Test institutions are listed and left out of every total.

#### The Mentor engagement card

Active mentors are those Airtable holds as Active. Administrators who also mentor are counted apart, in a line under the figures.

| Figure | What it counts |
|---|---|
| **Seen in the last 30 days** | A sign-in or a visit in 30 days, and in 7 |
| **Took a program action** | A note, a saved schedule, a group session made or a call the mentor canceled; and how many signed in without one |
| **No sign-in on record** | No sign-in or visit since the day the site began recording them |
| **With students now** | Mentors with students, those with weekly hours and those who wrote notes |
| **Calls held** | Every one-to-one call held on the site, whoever the mentor; under it, how many have a note, how many are still to come, and the group sessions held |

Step by step: [[Find mentors who have gone quiet or have no hours]].

## Sponsors

The companies that sponsor the program, on `WPCredits Program > Sponsors`. First a sponsor's record, accounts, application, logo and agreement; then offers, posts, tiers, reports, events and test sponsors.

### The sponsor's record

Every sponsor is a record on this site, one per company. The site reads no sponsor record from Airtable. They are listed on the tab **Sponsors**, each row with **Edit** and **Manage accounts**.

A record is made one of two ways:
- You approve the company's application. The record starts as *Approved*.
- You fill in **Add a sponsor**, under the table, and press **Add the sponsor**. It starts as *In review* unless you choose another **Status**, and nothing else happens until it is *Approved* and has an account.

The record's form:
- **Name**, **Website**, **Contact person**, **Contact email**. Accounts are made at the contact email.
- **Status**: **Approved**, **In review**, **Paused**, **Not Moving Forward**, **Rejected**. Only an *Approved* sponsor can be given an account.
- **Assigned Administrator**: **Nobody yet**, or an Administrator. The sponsor's mail for the program goes to this person. Their **Booking link**, on their own WordPress profile, lets the sponsor book a call.
- **Interests**: read only, what the sponsor sent.
- **Sponsored mentors**: the mentors the sponsor funds.
- **Notes**: private, shown on this screen only.
- **Test sponsor: not listed publicly**, **Tier** and **Term ends** are explained in the parts on test sponsors and tiers.

Rules:
- An assigned Administrator who lost the role stays on the record, marked *(not an Administrator now)*. They get no mail, and the Sponsor Dashboard does not name them.
- Renaming a sponsor renames its posts' category.
- A save is refused if someone saved the record after you opened it. Your changes stay in the form.
- **Its accounts** (`WPCredits Program > Settings`, tab **Sponsors**, section **When a sponsor is no longer Approved**): what leaving *Approved* does to the accounts. Choices: **Remove its accounts from the sponsor, so they lose access to its Sponsor Dashboard**, **Leave their access in place**. Default: **Leave their access in place**.
- **Who is mailed** (same tab, section **Interest mail**): mailed when a sponsor has no assigned Administrator, and for every new application. Empty means every Administrator.

While older sponsors are still being moved onto the site, the tab shows **Moving sponsors onto the site**. The move retries by itself; **Run again** runs it now. The box names any sponsor whose Administrator was not matched, so you choose one on its Edit form, and any sponsor still waiting for its first draft offer.

The public feed `/wp-json/wpcpm/v1/sponsors` lists *Approved* sponsors and two years of monthly application counts. It has no contact details or test sponsors, and can be fifteen minutes old.

Step by step: [[Add a company that never applied]]; [[Pause or stop a sponsorship]].

### Sponsor accounts

A record and its accounts are separate. An approved application makes the first account. For any other *Approved* sponsor, use **Create account** on the tab **Accounts**, view **No account**.

- **Create account** uses the **Contact email**, at most 10 sponsors a press. The password-set link goes only to an account never invited before.
- **Manage accounts** opens one sponsor's accounts, with **Remove**, and **Attach account** for an *Approved* sponsor only.
- A removed account is never deleted. It loses the Sponsor Dashboard and the right to write posts and upload files.
- A sponsor's name on the tab **Sponsors**, and **View page** on the tab **Accounts**, open its Sponsor Dashboard as that sponsor.

On its Sponsor Dashboard, view **Your company**, a sponsor saves **Website**, **Contact person**, **Contact email** and **Anything else you would like to share**, and its logo. While **Sponsor tiers** is on, a Supporter or higher also saves **Description for the partner page**. Each save is logged with the fields changed. A new **Contact email** does not change who can sign in.

**Talk to your program contact**, shown only while **Sponsor tiers** is on, mails the assigned Administrator, else **Who is mailed**, else every Administrator. Five a day per account.

Sponsors never see a student's name: their mentors card shows names of mentors and counts of students.

Step by step: [[Give a sponsor an account, and manage its people]]; [[Open a sponsor's Sponsor Dashboard]].

### The sponsor application form

Companies apply at `/sponsor-application/`. The form is off until you tick **Applications from sponsors** (`WPCredits Program > Settings`, tab **Sponsors**, section **Applications**). While it is off, visitors read that applications are closed.

It asks the company's name, website, contact person and email, a logo in color and in white, anything else, and the privacy policy box. **Which level are you considering?** is asked only while **Sponsor tiers** is on. A website with a space, a user name or no dot is refused: *Enter a web address such as example.com.*

Checks:
- One network address can send five an hour. More are refused.
- After 40 in a day for the whole site, the rest are held.
- A filled-in hidden field, or a missing or invalid form token, marks it as spam.
- A form sent too fast, three links or more, words on the site's disallowed list, or a company name the same as the contact's, holds it.

| State | The applicant gets | Administrators get |
|---|---|---|
| *new* | An acknowledgement with a reference, such as SAPP-2026-0007 | A mail to **Who is mailed**, else to all |
| *held by the anti-spam checks* | The acknowledgement | Nothing |
| *marked as spam* | Nothing | Nothing |

The logo files stay private until the application is approved.

#### Deciding an application

Read applications on the tab **Waiting for review**, card **Sponsor applications**. Decide them on the Administrator Dashboard, card **Sponsor applications**, which lists the 50 oldest. Past those, decide on the Sponsors screen.

| Mark | What it means |
|---|---|
| *held* | The checks held it. Open it to read why. |
| *possible duplicate* | Another open application names the same company or address. Nothing is merged. |
| *already on the site* | A sponsor with this name or website exists. Approving makes a second record. |
| *already an account* | The contact address has an account. **Approve** is refused. |
| *approval half done* | **Approve** stopped partway. Press it again to finish. |

- **Send this question** takes 10 to 2,000 characters.
- While an approval is half done, **Reject**, **Reject as spam** and **Put back in the queue** are refused.
- **Recently decided**, under the list, holds applications marked as spam, rejected or approved. Open one to press **Delete for good**, or, for a spam or rejected one, **Put back in the queue**. Deleting cannot be undone.

How long applications are kept (`WPCredits Program > Settings`, tab **Advanced**, section **Applications**, shared by all the application forms):
- **Spam kept for (days)**: default 30.
- **Rejected kept for (days)**: default 365. A held application counts from its last change.
- **Approved kept for (days)**: default 0, which keeps them for ever.

A deleted application takes its logo files with it, unless it was approved.

Step by step: [[A company applied to sponsor]]; [[From application to an active sponsor: the whole path]].

### A sponsor's logo and agreement

#### The logo

A sponsor uploads a **Color logo** and a **White logo, optional** on its Sponsor Dashboard, card **Company profile and logo**.

- PNG, JPEG or WebP, at least 300 pixels wide, at most 4000 on a side. SVG is refused. The site checks the file itself, not its name.
- At most **Largest logo** (tab **Sponsors**, section **Offers**), 1024 KB by default. Five uploads a day per company.
- A logo already stored is never refused for its width.
- **Remove it** takes the logo off the site at once. The files stay in the Media Library.

#### The agreement

The Collaboration Agreement is optional. A sponsor's dashboard, offers and codes work without one.

- A sponsor uploads its signed PDF on its Sponsor Dashboard, view **Agreement**. Limits: **Largest upload (MB)**, 10 by default, and **Uploads per day**, 5 by default (tab **Advanced**, section **Agreements**).
- While it waits for review, the sponsor can press **Withdraw it**. The file is deleted at once.
- Its assigned Administrator is emailed, else **Who is mailed**, else every Administrator. Accepting, returning, taking out of force and reinstating email every account of the sponsor.
- Read it on the tab **Waiting for review**, card **Signed agreements**, with what the scan noticed. The download is saved, never opened in the browser.
- Decide it on the Administrator Dashboard, card **Sponsor Collaboration Agreements**. Take it out of force, or record a copy the program holds, on the tab **Agreements**.
- A returned file is deleted after **Discarded files kept for (days)**, 30 by default. An accepted agreement is never deleted.
- Uninstalling the plugin keeps every signed file and mails the site's admin address a list of them.

Step by step: [[A sponsor uploaded its signed agreement]]; [[A sponsor's agreement: record, take out of force, put back]].

### Offers, codes and claims

An offer is what a sponsor gives the program's students. Sponsors manage offers on their Sponsor Dashboard. You see the oldest 100 offers on `WPCredits Program > Sponsors`, tab **Offers and codes**.

Offers are separate from the sponsor tiers: a sponsor may have any number of live offers, whatever its tier.

#### What an offer is

- **Kind**: **A pool of one-time codes, one per person**, or **One code or link everyone uses**. It is fixed once the offer holds a code, a shared code or a claim.
- **Also open to**: **Mentors**, **The program team**. Current students are always in.
- **Warn me when fewer than this many codes are left**: 1 to 1000. It starts at **Low-stock warning** (`WPCredits Program > Settings`, tab **Sponsors**), 10 by default.
- **Last day (optional)**: after this day nobody sees the offer.

When a sponsor is approved or gets an account, the site makes its first offer: an empty draft with its name, marked **(primary)** on the tab. For a sponsor with an account and no offer, the tab has **Create the first offer for** and its name.

| State | What it means |
|---|---|
| *Not switched on yet* | A draft. Only the sponsor sees it. |
| *Waiting for review* | Sent to you. Only the sponsor sees it. |
| *Live* | Students and mentors it is open to see it. |
| *Paused* | Hidden. Its codes stay. |
| *Dormant* | Held back by the program. It can only be ended. |
| *Ended* | Final. Claimed codes stay with their holders. |

An offer goes live only with something to give: a code left in the pool, or a shared code.

#### Codes in a pool

The sponsor pastes codes or uploads a .txt or .csv file, in the offer's **Add codes** box or with a new offer.

- One code per line, or a CSV with the code in the first column. A code can be a whole checkout link.
- At most 200 characters a line, 5,000 codes an offer, and a file of one megabyte. A file is never stored.
- One bad line refuses the whole list. The message names the first ten bad lines and counts the rest. Repeats, and codes the offer already holds or voided, are refused.
- **Void unclaimed codes** voids every code in the pool nobody claimed. Codes waiting for review are left alone. It cannot be undone.

Codes are stored encrypted, and only the person who claimed one sees it. No email carries a code.

#### Who can claim

A person can claim only when all of these hold:

- The offer is *Live* and not past its last day.
- They are a current student, or a mentor or Administrator the offer is open to. A current student holds a status in **Currently mentoring** and not in **Past students** (`WPCredits Program > Settings`, tab **Students and mentors**). A student with no synced status yet is not current.
- The Tools section is on for them.
- The sponsor is not a test sponsor. Administrators may still claim one open to the program team.
- While **Sponsor tiers** is on, a student on a track with partners sees and claims only those partners' offers.
- They have not claimed it, and a code or shared code is left.

A second press shows the same code. A refusal says why.

#### The Tools section

**Tools from our sponsors** lists the offers open to the person, with **Get my code** or **Show me the code**. **Your codes** keeps every code they hold, from ended offers too.

- On a person's own Student Report Card: **Show the section on the Student Report Card**, on by default.
- On a person's own Mentor Report Card: **Show the section on the Mentor Report Card**, off by default.
- On `Administrator Dashboard > The program`: every live offer, always.
- The section is not drawn when the person has no offer open to them and holds no code.
- Both switches are in `WPCredits Program > Settings`, tab **Sponsors**. On your view of a student's card, the section is one line, such as *2 tools claimed*.
- Students and mentors never see a test sponsor's offers, or an empty pool unless they hold one of its codes.

#### Claims, problems and low stock

Sponsors see numbers only, on the **Usage** card, with **Download as CSV**. On the **Offers and codes** tab, **Claimed by** shows each person's name, address, date and the code's last four characters, with **Void**.

- **Report a problem with this code** sits beside each code under **Your codes**. A person can report three a day.
- **Void** lets that person claim again. The code stays void in the counts.
- Nothing about a claim reaches Airtable.

| Email (`WPCredits Program > Tools > Emails`) | Who gets it | When |
|---|---|---|
| **Problem with a claimed code** | The sponsor's assigned Administrator | A person reports a problem |
| **Codes running low** | The sponsor's accounts and its assigned Administrator | A claim drops a pool below its warning; once, until codes are added |
| **Sponsor offer returned with a note** | The person who sent it for review | You return an offer or a change |

With no assigned Administrator, the first two go to **Who is mailed** (tab **Sponsors**, section **Interest mail**), else to every Administrator. For **Codes running low**, the sponsor's accounts are mailed either way.

Step by step: [[Void a code claim]].

#### The review of an offer

A sponsor's new offer waits for your review before students and mentors see it. So does a change to an offer that is *Live*, *Paused* or *Dormant*. This holds whether **Sponsor tiers** is on or off.

- A change to the title, the texts, the link or the shared code is held. Students see the approved offer meanwhile. The sponsor can press **Discard the changes**.
- On a draft, the same change is saved at once. The draft must then be sent for review.
- Pausing, ending, the last day, the audience, the warning and voiding apply at once.

You decide on the Administrator Dashboard card **Sponsor offers to review**. The Sponsors screen's tab **Waiting for review** lists the same items.

- A return note is required, up to 2,000 characters.
- If the offer changed after you opened the page, nothing is decided. A note you typed is kept.

Step by step: [[A sponsor sent an offer for review]].

#### Codes waiting for review

Codes a sponsor adds to a *Live*, *Paused* or *Dormant* offer also wait, since a code can be a link.

- Nobody can claim them yet.
- The item lists them under **Codes added**: how many, how many are web addresses, then up to 20 as plain text.
- **Approve** makes them available. **Return it with this note** takes them out, so the sponsor can add them again. The sponsor's own **Discard the changes** takes them out too. Ending the offer takes them out too.

Codes added to a draft go in with it. A draft the program made then needs review, as after a change to its words.

When you work on a sponsor's Sponsor Dashboard, nothing you do needs review: you see **Switch on** where the sponsor sees **Send for review**.

Step by step: [[A sponsor sent an offer for review]]; [[Open a sponsor's Sponsor Dashboard]].

### Sponsor posts and email

Sponsor posts are never emailed to the site's email subscribers. Jetpack Subscriptions leaves out the *Sponsors* category and every sponsor's category under it. Each sponsor post also carries Jetpack's do-not-email mark before it goes live.

Step by step: [[A sponsor sent a post for review]].

### How the sponsor tiers work

A sponsor's tier says what its sponsorship includes. The plugin holds no amounts and the site handles no money.

#### The tier ladder

Five tiers, lowest first. Each has everything in the tier below, plus its own lines.

| Tier | Adds | Posts at a time |
|---|---|---|
| **Friend** | Company name on the partner page, a mention in the mentor feature, the annual thank you post | None |
| **Supporter** | Logo and description on the partner page, a badge, the annual program report | None |
| **Backer** | Named for the part it funds, a report on that cost line, one educational post | 1 |
| **Champion** | A second post, an invitation to the annual partners session, a co-hosted event | 2 |
| **Partner** | Named as partner of the program it funds and in launch communications, its own report, co-branding on its track | 2 |

- A sponsor with no tier set is a Friend. So is a sponsor whose term has ended.
- Offers are separate from the tiers: no tier caps live offers.

#### The Tier box

On a sponsor's Edit form, after **Assigned Administrator**: `WPCredits Program > Sponsors`, tab **Sponsors**, **Edit** on its row. **Add a sponsor** has no Tier box, so a new sponsor starts as a Friend.

- **Tier**: the sponsor's tier. Choices: **Friend**, **Supporter**, **Backer**, **Champion**, **Partner**. Default: **Friend**.
- **Term ends**: the term's last day. Empty means no term: the tier stands until you change it. A Friend's day is cleared on save.
- **Extra events this term**: for a saved Champion or Partner. Co-hosted events this term beyond the one the tier includes, 0 to 11. Without a term, nothing is saved.
- **What the sponsorship funds**: one line, at most 200 characters. The sponsor sees it from Backer up, never on the Partners page.
- **Tracks**: read only, for a sponsor that is a Partner today. The live tracks that name it, each linked to the Track Builder.

Rules you rely on:
- The last day of a term is still the tier. From the day after, the sponsor reads as a Friend. To renew, move **Term ends** forward.
- Extra events belong to one term. A renewal that leaves the box alone starts the new term with none. The box then says what the old term had, such as *2 more events were granted for the term to January 31, 2027.*
- For a term that has ended, type the number as you move the day: one save grants it to the new term.
- The tier asked for on the application shows here, such as *Requested on the application: Backer.*

The tab's **Tier** column reads, for example, *Backer until January 31, 2027*, or *Friend (Backer ended January 31, 2027)* for a lapsed term.

Step by step: [[Tiers: launch, grace, extra events]].

#### When sponsors see the tiers

Two settings decide it, at `WPCredits Program > Settings`, tab **Sponsors**, section **Tiers**.

- **Sponsor tiers**: the launch switch, **Launch the sponsor tiers**. While it is off, no sponsor sees a tier or meets a cap, and nothing goes dormant or comes back. Default: off.
- **Tier grace date**: through this day nothing goes dormant, even with the switch on. Default: December 31, 2026.

You can set tiers and terms while the switch is off. Administrators see them either way.

While **Sponsor tiers** is on, the sponsor sees:
- **Your sponsorship** on its Sponsor Dashboard: **Sponsorship**, **Events** from Champion up, **Reports** once a report is final, and **Badge** from Supporter up.
- **Description for the partner page** on **Company profile and logo**, from Supporter up, 300 characters at most.
- **Talk to your program contact** on **Sponsorship**. A press files a line such as *wants to move to Backer*, or *wants to renew as Backer* after a term ended. Five a day per account. A Partner has no button until its term has ended.

These lines are mailed as the term mail below is, and listed on `Administrator Dashboard > Watch`, card **New interests**.

#### Post caps and dormant posts

While **Sponsor tiers** is on, a tier caps the posts in review or published. Drafts are never capped.

- With posting on, a Friend or a Supporter sees a sentence in place of **Write a post**.
- A post sent beyond the cap stays a draft, and the **Posts** card says why.
- Your **Publish** is refused once the published posts fill the tier: "Not published: the sponsor's tier includes no more published posts. The tier is on the Sponsors screen."

A published post the tier no longer covers goes *Dormant* on the daily run, only while the switch is on and after the **Tier grace date**.
- It is unpublished and left out of the review queue. The newest posts go dormant first.
- It comes back by itself, oldest first, once the tier has room, usually after you set a higher tier.
- If the sponsor edits it, it becomes a new submission for review.

Step by step: [[A sponsor sent a post for review]].

#### The daily run

Once a day the site checks every Approved sponsor against its tier that day.

- With the switch on and the grace date past, it makes dormant the posts the tier does not cover.
- With the switch on, it brings back dormant posts the tier covers, and every *Dormant* offer not past its last day.
- Whatever the switch, it sends the term mail. It mails nobody about what it moved.

| Email (`WPCredits Program > Tools > Emails`) | When |
|---|---|
| **Sponsor term ending, to Administrators** | Once a term, 30 days or fewer before its last day |
| **Sponsor term ended, to Administrators** | The term ended before that mail went |

Both go to the assigned Administrator, else to **Who is mailed** (tab **Sponsors**, section **Interest mail**), else to every Administrator. A moved **Term ends** day is a new term, mailed again.

Until the grace date has passed, the **Sponsors** tab says above its table what would go dormant the day after.

#### Where Administrators see the tiers

- `Administrator Dashboard > The program`, card **Sponsors**: the Approved sponsors counted by tier.
- `Administrator Dashboard > Watch`, card **Sponsor terms ending**: terms ending in the next 60 days, soonest first.

Step by step: [[Tiers: launch, grace, extra events]]; [[Where a sponsor stands]].

### The Partners page

The public list of partners, at `/partners/`. The site makes it once, when an Administrator first opens wp-admin, with the heading **Our partners**, one sentence and the **Sponsors** block. After that the page is yours to edit. If a page already exists at `/partners/`, the site uses it and writes nothing into it.

The site's theme prints the rest of the page around this content: an introduction, the levels with each level's amount, the products and the ways to apply. Editing the page does not change those parts.

- Turning **Sponsor tiers** on publishes the page. Turning it off returns it to draft.
- While the switch is off, the page cannot be published, and visitors get a "not found" page. Administrators can still read it.

#### The Sponsors block

Only Administrators can add the **Sponsors** block. Its settings:
- **Shape**: **Full list** for the Partners page, or **Strip of logos** for the landing page.
- **Lowest tier shown**: leaves out the tiers below it. The strip ignores it.

What it shows:
- Approved sponsors, never a test sponsor, in alphabetical order, with no tier named.
- A Friend by name. From Supporter up: logo, name linked to its website, and description.
- The full list ends with **Upcoming events** while the switch is on and an event is coming.
- The strip shows the logos from Supporter up, counts the Friends, and links **All partners** while the Partners page is published.

While the switch is off, an Administrator sees the block under a note that visitors do not see it yet.

#### The badge and the Handbook listing

Both work only while **Sponsor tiers** is on.
- The badge, for each Approved sponsor from Supporter up, at `/sponsor-badge/<slug>` and `/sponsor-badge/<slug>-dark`. It names the program, the tier and the year. After a term ends, the sponsor keeps its badge, naming the year the term ended.
- The **Handbook listing** tab on the Sponsors screen: the same list as plain HTML. Press **Copy** and paste it into the handbook or the WordPress Foundation's page.

#### The level question on the application

While **Sponsor tiers** is on, the application asks, optionally, **Which level are you considering?**: the five tiers or **Not sure yet**. While it is off, the form has no section **How you would like to support the program**.

- The answer shows on the **Waiting for review** tab and the Administrator Dashboard, such as *Considering: Backer* or **Tier: not sure yet**, then in the Tier box. It never sets the tier.
- An older application may hold **How would you like to support WP Credits? (older answer, no longer asked)**. Approving copies it to **Sponsorship option**; otherwise that starts empty.

Step by step: [[A company applied to sponsor]].

### A Partner's tracks

A Partner co-brands the tracks that name it. You name them on the track's page in the Track Builder, after **Key chip color**.

- **Partners**: a box for each Approved sponsor that is a Partner today. One the track names already stays, noted *no longer a Partner* or *unknown sponsor*. With neither, the row reads "No sponsor is at the Partner tier yet." and has no box.
- **Partners' narrative**: one text for all the track's partners, rewritten each term, at most 5,000 characters. Each partner's annual report starts its track block with it, from the track as last published. The report is drafted the day after that partner's term ends, so publish the track after a rewrite.

Rules you rely on:
- **Save the track** keeps every ticked partner, qualified or not, and drops one you untick.
- A track names at most 10 partners. A copy starts with no partners and no narrative.
- **History** names a change as **Partners** or **Partners' narrative**.
- Students see the published track's partners. A partner whose term ends, or that is no longer Approved, stops showing by itself.

While **Sponsor tiers** is on, the track's students see **In partnership with** and each partner's logo and name on their Student Report Card. It sits in **My course**, else **My hours**, else **Partners of your track**. While the track names a partner that still qualifies, their **Tools from our sponsors** section offers only its partners' offers.

Step by step: [[Change a track that is live]]; [[Publish a new track]].

### Sponsor events

A Champion or a Partner plans its co-hosted webinar or event on its Sponsor Dashboard, card **Events**. You review it on the Administrator Dashboard, card **Events**. The program can also plan events of its own there.

Nothing of the events shows, and no press on them works, while **Sponsor tiers** is off (`WPCredits Program > Settings`, tab **Sponsors**, section **Tiers**, box **Launch the sponsor tiers**). Every rule below holds while it is on.

#### Who can plan an event

A sponsor's accounts plan, change and cancel its event. You can do the same for it on its Sponsor Dashboard.

- The sponsor must be *Approved*, and its tier on the day must include the co-hosted event: **Champion** or **Partner**. From the day after **Term ends**, the sponsor reads as a Friend and plans nothing.
- One event at a time: nothing new while one of its events is planned or approved and not over.
- While a term runs, the term holds one event, plus the number in **Extra events this term**. Approved events dated in the twelve months that end on the term's last day count. The start must be on or before that last day.
- A sponsor with no **Term ends** day is held only to one event at a time.
- A canceled event uses up nothing. Nor does a planned event that ended without an approval.
- The start must still be to come.
- On the Sponsor Dashboard, one account can plan, change or cancel 10 times an hour, all together.
- A plan you make for a sponsor still waits for approval, like the sponsor's own. The emails say an Administrator acted on the sponsor's behalf.
- The partners session and the launch communications are the program's to plan with the sponsor.

A sponsor set to *Paused*, or whose tier no longer has events, keeps its event on the card until it ends, with **Cancel the event** alone. An approved one reads **Approved, but no longer offered: your company's sponsorship does not include events at the moment.**

Step by step: [[Tiers: launch, grace, extra events]]; [[Open a sponsor's Sponsor Dashboard]].

#### What a plan holds

The sponsor's planner and the program's own form ask the same things.

- **Date** and **Start time**: on the clock of the person planning, which the form names. Everyone who joins sees it on their own clock.
- **Length in minutes**: 15 to 480. The form starts at 60.
- **Places**: 1 to 500, or blank for no limit. A change cannot set fewer places than the people already on the event.
- **Title**: up to 120 characters.
- **Description**: up to 2,000 characters. It is shown on the Partners page once the event is approved.
- **Call link**: an address that starts with https:// or http://, up to 500 characters. Only the sponsor, the people who join and Administrators see it.

Every box but **Places** is required. A refused plan or change comes back with what was typed.

| State | What it means |
|---|---|
| *Waiting for the program's OK* | Planned. Only the sponsor and Administrators see it. |
| *Approved* | Open to join. A later change keeps it approved. |
| *Canceled* | Returned or canceled. It cannot be undone. |

#### The review on the Administrator Dashboard

The card **Events** is on `Administrator Dashboard > Overview`, under **Waiting for you**, whether or not an event waits.

- With nothing waiting, its row reads "Nothing waiting, 2 coming up" (or "none coming up"), with **Open** and no age tag. It adds nothing to the count at the top or in the menu.
- Its last line opens the Sponsors screen, tab **Waiting for review**. That tab lists the waiting events but decides nothing.
- `WPCredits Program > Overview`, card **Waiting for a decision**, counts them as **Events waiting**.

The events are one list, the waiting ones first. Each event's tag names its part.

| Part | What it holds |
|---|---|
| **Waiting for the program's OK** | Every sponsor's planned event not over yet, the oldest plan first, with **Approve** and **Return with a note** |
| **Coming up** | Every approved event not over yet, the soonest first, the program's own included, with **Who joined** and, in its **Decide** row, your own **Join** or **Leave** and, for a sponsor's event, **Cancel with a note** |
| **Plan an event of the program's** | **Plan an event**: see the next part |

Each event shows when it runs on your clock, its places, its description and its call link. A description longer than 300 characters is folded under **Read the description**.

- **Return it with this note** cancels the event and emails the note to the sponsor's accounts. The sponsor sees the note above its planner's form until it plans again or its term is renewed.
- **Cancel with this note** asks first and cannot be undone. Everyone who joined is told. **Keep the event** closes the note.
- Both notes are required, up to 2,000 characters.
- **No longer offered** marks an event whose sponsor is not *Approved*, or has no tier with events today. Waiting, it has no **Approve**: return it with a note. Approved, it stays tagged **Coming up**, and nobody new can join it.
- **Who joined** names the people on an event. Sponsors see only how many.
- You join an event as yourself.

Step by step: [[A sponsor planned an event]].

#### Events of the program's own

An event of the program's own has no sponsor. It is named "the WordPress Credits Program" wherever a sponsor's event names its sponsor.

- **Plan the event** saves it approved at once. Nobody is mailed.
- No tier, term or one-at-a-time rule applies. The program may plan any number, for any day still to come.
- It is open to the same people as a sponsor's event. A sponsor's account may join it when that account is also a student, a mentor, an Administrator or an institution contact.
- Tagged **Coming up**, it has **Change the event**, the same form filled in, and **Cancel the event**, which needs no note. After **Cancel the event**, a panel says what canceling does; then **Cancel the event** asks first and cannot be undone, or **Keep the event** closes the panel.
- It can be planned, changed or canceled only while the card **Events** is drawn.
- It never counts toward a sponsor's events. It never shows on a Sponsor Dashboard or in a sponsor's annual report.

Step by step: [[Plan or cancel an event of the program's own]].

#### Where people see and join an event

Once approved, an event is listed for the people it is for, in the places below. On the two Report Cards the list is headed **Events from our sponsors**, or **Events from our sponsors and the program** while one of the program's own is listed. On the Institution Dashboard the **Events** view lists them under its own name, with no heading, and Administrators see them on the card **Events**.

| Who | Where |
|---|---|
| Current students | Student Report Card, under the group sessions in **My mentor call** |
| Active mentors | Mentor Report Card, under the sessions panel |
| Institution contacts, but not tutors | Institution Dashboard, the **Events** view |
| Administrators | The card **Events**, on each event tagged **Coming up**, while that card shows |

A current student holds a status in **Currently mentoring** and not in **Past students** (`WPCredits Program > Settings`, tab **Students and mentors**).

- Each item gives the title, the host, when on the person's clock, the length, the places left (a number, **Full**, or **Open to everyone** with no limit) and the description.
- **Join** shows while a place is left. A person on the event sees **You are on it.** and **Leave**. On the three pages other than the card **Events**, they also see **Join the call**; on the card, the call link is on the event, **You are on it.** is among its facts and **Join** or **Leave** is in its **Decide** row.
- Join and Leave work until the event ends. A Leave frees the place at once.
- A sponsor's own accounts never see their own event in a list. It is on their Sponsor Dashboard.
- A test sponsor's events are listed for Administrators alone.
- The list shows only on a person's own page. Through the switcher you see no list on someone else's page.
- When a sponsor stops offering events, its event leaves everyone's list. The people on it still see it, marked **No longer offered**, with **Leave** alone.

#### Events on the Partners page

The Partners page's full sponsor list ends with **Upcoming events**, for everyone, signed in or not.

- It lists every approved event not over yet, the soonest first. A sponsor's event shows while the sponsor still offers events and is not a test sponsor.
- Each gives the title, the host, the day and time on the site's clock with the zone named, the length and the description.
- Addresses that start with http://, https:// or mailto: are taken out of the description. A bare www. address or email address stays as written.
- The page never shows the call link, the places, or who is on an event.
- A visitor who is not signed in gets **Sign in to join**. A student, mentor, institution contact or Administrator gets one link, such as **Join it on your Student Report Card**. Anyone else gets nothing, and so does a person whose page is not published.
- **Join it on your Administrator Dashboard** finds the event only while the card **Events** is drawn.
- The landing page's strip and the **Handbook listing** tab hold no events.

#### Emails about events

Every email about an event is in `WPCredits Program > Tools > Emails`, area **Sponsor events**. Each is written in its recipient's language, with times on their own clock (the site's clock for a bare address). No email names the people on an event.

"The program contact" is the sponsor's assigned Administrator; with none, **Who is mailed** (tab **Sponsors**, section **Interest mail**); with none set, every Administrator.

| Email | Who gets it | When | Calendar file |
|---|---|---|---|
| **Event joined, to the person who joined**; **Program event joined, to the person who joined** | The person, with the call link | They join | Adds it |
| **Event left, to the person who left**; **Program event left, to the person who left** | The person | They leave | Takes it off |
| **Event changed, to the people on it**; **Program event changed, to the people on it** | Everyone on it | An approved event's time, length, title or call link changes | Replaces it |
| **Event canceled, to the people on it**; **Program event canceled, to the people on it** | Everyone on it | The event is canceled, by anyone | Takes it off |
| **Event reminder, to the people on it**; **Program event reminder, to the people on it** | Everyone on it, with the call link | The day before | None |
| **Event reminder, to the sponsor** | The sponsor's accounts not on it, with how many joined | The day before | None |
| **Event approved, to the sponsor** | The sponsor's accounts | You approve | Adds it |
| **Event returned with a note, to the sponsor**; **Event returned with a note, to a sponsor whose tier no longer includes events** | The sponsor's accounts | You return it; the second when the sponsor no longer offers events | None |
| **Event canceled with a note, to the sponsor** | The sponsor's accounts | You cancel it with a note | Takes it off, if it was approved |
| **Approved event changed, to the sponsor**; **Approved event changed by an Administrator, to the sponsor** | The sponsor's accounts | Its approved event is changed on the Sponsor Dashboard | Replaces it |
| **Approved event canceled, to the sponsor**; **Approved event canceled by an Administrator, to the sponsor** | The sponsor's accounts | Its approved event is canceled on the Sponsor Dashboard | Takes it off |
| **Event planned by a sponsor, to Administrators**; **Event planned for a sponsor by an Administrator, to Administrators** | The program contact | An event is planned on the Sponsor Dashboard | None |
| **Waiting event changed by its sponsor, to Administrators**; **Waiting event changed for a sponsor by an Administrator, to Administrators**; **Approved event changed by its sponsor, to Administrators**; **Approved event changed for a sponsor by an Administrator, to Administrators** | The program contact | An event is changed on the Sponsor Dashboard | None |
| **Event canceled by its sponsor, to Administrators**; **Event canceled for a sponsor by an Administrator, to Administrators** | The program contact | An event is canceled on the Sponsor Dashboard | None |

- A reply to a return or to a cancel with a note goes to the Administrator who wrote it.
- The program contact's email gives the call link, the description and how many joined.
- A change of only the description or the places tells nobody on the event.
- A save that changes nothing mails nobody and says **Nothing changed.**
- Of a change or a cancel, the first 50 people on the event are told at once, the rest 50 a minute. Meanwhile the Sponsor Dashboard's message says **Everyone who joined is being told.**

While **Sponsor tiers** is on, the daily run picks the approved events that start 12 to 36 hours later. Their reminders go out shortly after, once per event. An event whose sponsor no longer offers events gets none. An event approved less than about a day and a half before it starts may get none either.

#### What the site keeps of an event

Each plan, approval, return, change and cancel writes a record on the site's audit trail. A join or a leave writes none. The record holds the day, the start, the length, the places and how many were on the event. It never holds the title, the call link, the description, the note or a name. No screen lists these records.

A sponsor's annual report has the table **Events held in this term**, under **Your sponsorship**: **Date**, **Event** and **Joined**. It lists the approved events that ended in the report's period, whatever tier the sponsor held on its last day. With none held, there is no table. It holds no name, no link and no description.

Removing the plugin deletes every event, with the people on it and its call link. The accounts stay.

Step by step: [[A sponsor's annual report]].

### Sponsor reports

The annual sponsor report is the program's account of itself and of one sponsorship, for the twelve months ending on a term's last day. Every report is on `WPCredits Program > Sponsors`, tab **Reports**.

- Supporter and higher tiers have a report. A Friend has none.
- The daily run drafts it once, the day after the term ends, for an Approved sponsor only. It does so whether **Sponsor tiers** is on or off.
- You can draft one for any last day on which the sponsor's tier carried a report.
- No email is sent when a report is drafted or marked final.

#### The Reports tab

The tab lists each Approved sponsor with its reports, each with its state and **Open**. Under them, **Last day of the term** and **Draft a report** draft a report. Where the tier carries no report, the sponsor reads "No report for this tier." instead.

A draft is refused when a report for that day exists, or the tier on that day carries none. While another draft for the sponsor is being made, the screen says "A report for this sponsor is being drafted right now. Try again in a minute."

#### A renewed term still owes its report

When you change **Term ends** before the report exists, the old term keeps its report, whether the day moved forward or back. The daily run drafts it after the old last day, with that term's tier and funded line.

- The Edit form's Tier box shows **Report due**: "A report for the term to June 30, 2027 is still due."
- **Not a renewal** says no report is owed, for a day you only corrected. It asks first.

#### What a report holds

| Section | Tiers | What it holds |
|---|---|---|
| *The program this year* | Supporter and up | The program's figures |
| *Your sponsorship* | Supporter and up | Tier, term, what it funded, mentors, claims, posts, events |
| *The cost line* | Backer and up | Your words |
| *The track* or *The tracks* | Partner | Figures and words for each track it partners |
| *Looking ahead* | All | Your words |

- The figures: students who started, finished and were active, their hours, contributions, teams, institutions and countries. A track has no finished count.
- The hours are the total logged to date by the students active this year, not the hours inside the year.
- A Partner that partners no track has no *The track* section.
- Active means started by the last day and not ended before the first. With no end day, only a status in **Currently mentoring** counts past the period the student started in.
- Mentors are those Active and linked to the sponsor when the report is generated. Claims are counted by calendar month. No student is ever named.
- A track's words start as the track's **Partners' narrative**. After that the report keeps its own.

#### The report's editor

**Open** shows the report in the tab. **Back to the reports** returns to the list.

- The figures are read-only. Each section you write in has a box of up to 5,000 characters.
- **Save the narratives** saves the boxes. Each save that changes a box keeps a saved version.
- **Preview** opens the report as the sponsor prints it.
- **Attach the PDF**, **Replace the PDF** and **Remove the PDF** keep one PDF per report, final or not.
- **Mark final** gives the report to the sponsor. **Reopen** makes it a draft again, hidden from the sponsor.
- **Regenerate**, on a draft only, reads the figures again and keeps the saved narratives.

Save the narratives before **Mark final** or **Regenerate**: words not saved are lost.

#### The report's PDF

- Its size limit is **Largest upload (MB)** (`WPCredits Program > Settings`, tab **Advanced**), 10 by default. A password-protected PDF is refused.
- It downloads as `wordpress-credits-report-<slug>-<last day>.pdf`.
- Administrators can always open the PDF and the print page. The sponsor's members can once the report is final, while **Sponsor tiers** is on.

#### The Sponsor reports card

The Administrator Dashboard's **Sponsor reports** card has three parts.

| Part | What it lists |
|---|---|
| **Drafts to finish** | Every draft, oldest first, with **Open** |
| **Terms ended with no report** | Each term, with **Draft now** |
| **Final this semester** | Reports marked final this semester, with **Open** |

The tile **Sponsor reports to finish** counts the first two parts. With nothing in any part, the card says "Nothing to finish."

Step by step: [[A sponsor's annual report]].

### Test sponsors

A test sponsor is a record for trying the sponsor side of the site. It is never listed publicly.

- **Test sponsor: not listed publicly** is a box on the Add and Edit forms, after **Status**. It is also on an open application: in the panel **Approve** opens on the Administrator Dashboard, and beside **Approve** on the Sponsors screen.
- There, the box is ticked already for a test name: "TEST" in capitals, alone or followed by a space or a sign. "TEST", "TEST: Acme" and "TEST(1)" are test names; "TESTAMENT" and "Test Acme" are not.
- On the **Sponsors** tab its row says "(test sponsor, not listed publicly)".
- A flag you clear stays cleared.

A test sponsor is left out of:

- the Partners page, the logo strip and its count, the handbook listing and the feed at `wp-json/wpcpm/v1/sponsors`;
- everything students, mentors and institution contacts see: its offers, events and posts;
- a track's students, as a Partner. The Track Builder's partner picker still offers it.

Its posts show as not found to everyone but Administrators, its members and the author. The feed's monthly counts also leave out every company with a test name, even with the flag cleared.

Its own accounts see their Sponsor Dashboard. Administrators see it wherever they see a sponsor, and can claim its offers and join its events open to the program team.

To try the sponsor side, approve an application named such as "TEST Acme" with the box ticked, or add the sponsor with the box ticked. Give it an account on the **Accounts** tab before you sign in as it, or open its Sponsor Dashboard.

To see what a student would see, clear the flag for the trial: the sponsor is then public. Tick it again when you are done.

Step by step: [[Add a company that never applied]]; [[Give a sponsor an account, and manage its people]]; [[Open a sponsor's Sponsor Dashboard]].

### The Sponsor Dashboard's cards

You see these cards as the sponsor does when you open its Sponsor Dashboard.

#### The Your sponsorship view

Its cards are drawn only while **Sponsor tiers** is on.

| Card | Drawn |
|---|---|
| **Sponsorship** | Always |
| **Events** | While the sponsor may plan events, or has one still to come |
| **Reports** | Once it has a final report: **Open**, and **PDF** if attached |
| **Badge** | Approved, at Supporter or higher |

- The line under **Your sponsorship** names the cards drawn, such as "Your tier and what it includes."
- **See the program's partners.** links to the Partners page from **Sponsorship** once that page is published. A term that has ended shows no link.
- A tier change shows on **Badge** at once and on the sponsor's own site within an hour. The embed code stays the same.

#### The Posts card

While **Sponsor tiers** is on, at Friend and Supporter, **Posts** is drawn only while the sponsor has a draft, a returned, waiting, held-back or published post. It then says the tier includes no posts. In every other case it is always drawn.

The line under **Offers** ends "and what it wrote for them." only while **Posts** is drawn.

#### Company details and interests

- **Company profile and logo** counts three details: website, contact person and contact email.
- **Type of product** is not on the Sponsor Dashboard. It is on the Edit form and in the **Product** column, and a sponsor's own save never changes it.
- What sponsors would like to support is on the **Interests** tab (the newest 50) and the Administrator Dashboard's **New interests** (the last 30 days). The sponsor's Edit form ticks it under **Would like to support**.
- **Interests** on the Edit form lists, newest first and read-only, all the company told the program from its Sponsor Dashboard. A sponsor that told the program nothing has no such row.

Step by step: [[Open a sponsor's Sponsor Dashboard]].

## Where the plugin keeps its data

This table is for the person who maintains the site's code or database. Nobody needs it to run the program.

It lists many of the names the plugin stores things under, each with the name it has in the code. It is not complete: some stored names have no row here.

Since 1.123.101 two tables of the plugin's own hold Need help?'s index. `{prefix}wpcpm_guide_chunks` has one row a passage: its source, page, section, address and text. `{prefix}wpcpm_guide_terms` has one row a term of a passage, with how often the passage uses it, which is what the ranking reads. They are made on activation and when their version moves, and uninstall drops both.

| Option | Constant |
| --- | --- |
| `_jetpack_dont_email_post_to_subs` | `WPCPM_Sponsor_Posts::META_NO_SUBSCRIBER_MAIL` (post meta: Jetpack Subscriptions' own mark, `1` on every sponsor post, so it is never emailed to the site's subscribers) |
| `_wpcpm_enr_*` | `WPCPM_Enrollments::META_*` (post meta of a `wpcpm_enrollment` post, one row for each field of an enrollment: key, name, address, username, track, state, status, institution, mentor, tutor, dates, hours, reason, accessibility needs, answers, feedback, files, registration answers, the emails sent, the fill's hash. `_wpcpm_enr_current` is `1` only while the state is current. Written only through `WPCPM_Enrollments`) |
| `_wpcpm_erasing` | `WPCPM_People_Privacy::META_ERASING` (post meta: the eraser's mark on a record whose erasure it began, a hash of the address being erased. Every other writer refuses a marked record, and the mark comes off only once the record reads back erased whole) |
| `_wpcpm_gsnap_pair` | `WPCPM_Grad_Snapshots::META_PAIR` (post meta of a `wpcpm_grad_snapshot` post: the username and the month, `<username>|<Y-m>`, written last) |
| `_wpcpm_gsnap_row` | `WPCPM_Grad_Snapshots::META_ROW` (post meta of a `wpcpm_grad_snapshot` post: the snapshot's row, ten fields in order) |
| `_wpcpm_log_mcp` | `WPCPM_Institution_Audit::META_MCP` (post meta: marks a row of the audit trail as one call to a Claude access ability, answered, refused or failed, so no institution's, sponsor's or program's history lists it; it holds `mcp`, and the call's facts are in the row's data: the ability, the outcome and the reason, the input with every string cleaned (since 1.123.110, for the three abilities that look people up, each string only as its length and a short keyed hash, never the text), how many rows went out and their record ids (25 at most), the time taken in milliseconds, and the name and id of the application password that signed the call, never the answer and never the password; a refusal by the address's door or its password fence is a row of the same shape with no ability, no input and no rows, and a refusal by the fence also holds the route that was asked for, at most 60 rows an hour for each account (a call refused for being over the hour's, the day's or the lookups' limit counts in the same 60); the newest 100 are listed on Settings > Security under **Latest calls**, and `wp wpcredits mcp_log` lists up to 1,000; they are kept for the days of the **Keep the log for** setting, 90 by default, and the daily sweep, `wpcpm_mcp_log_sweep`, calls `WPCPM_Institution_Audit::delete_mcp_before()`, which deletes the older ones, oldest first, in batches of 500, and no row under another key) |
| `_wpcpm_log_tutor_persona` | `WPCPM_Institution_Audit::META_TUTOR_PERSONA` (post meta, since 1.123.110: marks a row of the audit trail as a save that changed **AI Mentor persona**: who, when, and the length and a short hash of the old and new text, never the text) |
| `_wpcpm_log_program` | `WPCPM_Institution_Audit::META_PROGRAM` (post meta: marks a row of the audit trail as the program's own, the plan, change or cancel of an event of the program's own, so no institution's or sponsor's history lists it; no screen lists these rows yet, so they are read from the trail itself, the `wpcpm_audit_entry` posts holding this key) |
| `_wpcpm_mapp_people_import` | `WPCPM_People_Move::META_IMPORTED` (post meta of a mentor application: the Mentors row ID it was imported from; the import's own key) |
| `_wpcpm_mrec_*` | `WPCPM_Mentor_Records::META_*` (post meta of a `wpcpm_mentor_rec` post, one row for each field of a mentor record: key, name, address, state, country, languages, expertise, hours, profile, since, application, answers, the fill's hash. `_wpcpm_mrec_before` holds the record as it stood before a fill began to change it, until that fill's history row is written, and no reader or export shows it) |
| `_wpcpm_offer_approved` | `WPCPM_Sponsor_Offers::META_APPROVED` (post meta: `1` when an offer's words have an Administrator's OK, `0` when they wait for it; an offer from before 1.123.18 has none and reads as approved while students can see it) |
| `_wpcpm_offer_codes_held` | `WPCPM_Sponsor_Offers::META_CODES_HELD` (post meta: how many codes a member added to an approved offer wait for review, the mark the review queue finds the offer by; the codes themselves are in the pool's option, `wpcpm_codes_<offer>`, under `held`) |
| `_wpcpm_offer_codes_returned` | `WPCPM_Sponsor_Offers::META_CODES_RETURNED` (post meta: how many held codes the last return took out of the offer, said on the Offers card beside the note) |
| `_wpcpm_offer_proposed` | `WPCPM_Sponsor_Offers::META_PROPOSED` (post meta: a member's change to what students see of an approved offer, held for review, its shared code sealed) |
| `_wpcpm_offer_return_note` | `WPCPM_Sponsor_Offers::META_RETURN_NOTE` (post meta: the note an Administrator returned an offer or a change with) |
| `_wpcpm_offer_returned` | `WPCPM_Sponsor_Offers::META_RETURNED` (post meta: when an Administrator returned it) |
| `_wpcpm_offer_submitted` | `WPCPM_Sponsor_Offers::META_SUBMITTED` (post meta: who sent an offer or a change for review, and when) |
| `_wpcpm_pnote_*` | `WPCPM_Person_Notes::META_*` (post meta of a `wpcpm_person_note` post: the key of the person the note is about, the author's user ID, the name it is signed with, where an imported note came from, the text) |
| `_wpcpm_req_batch` | `WPCPM_Institution_Request::META_BATCH` (post meta of a request of kind `held`: the post ID of the school's list it is about; the list holds the names and addresses, this holds none) |
| `_wpcpm_req_seen` | `WPCPM_Institution_Request::META_SEEN` (post meta of a request of kind `held`: how many rows of its list were held back or failed when it was closed) |
| `_wpcpm_spost_dormant` | `WPCPM_Sponsor_Posts::META_DORMANT` (post meta: the day the daily run put a published sponsor post back to pending) |
| `_wpcpm_sreg_confirm` | `WPCPM_Student_Registration::META_CONFIRM` (post meta of an unconfirmed registration: the hash of its link's token, when the link was made and when it stops working; the token itself is kept nowhere) |
| `_wpcpm_sreg_first` | `WPCPM_Student_Registration::META_FIRST` (post meta: the ID of the registration that holds the address, written on a filing under it) |
| `_wpcpm_sreg_queued` | `WPCPM_Student_Registration::META_QUEUED` (post meta: when the 72 hours of waiting run from, a Unix time) |
| `_wpcpm_sreg_sent_on` | `WPCPM_Student_Registration::META_SENT_ON` (post meta: when the form was sent, a Unix time, kept so the personal-data export says it) |
| `_wpcpm_sreg_settled` | `WPCPM_Student_Registration::META_SETTLED` (post meta: when the registration left `waiting`, a Unix time; absent while it waits) |
| `mcp_call` | `WPCPM_Institution_Audit::KIND_MCP_CALL` (audit kind: one call to a Claude access ability, answered, refused or failed, or one refusal by the MCP address's door or password fence; every row under `_wpcpm_log_mcp` has this kind) |
| `offer_approved` | `WPCPM_Sponsor_Offer_Review::LOG_APPROVED` (audit kind: an Administrator approved a sponsor's offer or a change to it) |
| `offer_returned` | `WPCPM_Sponsor_Offer_Review::LOG_RETURNED` (audit kind: an Administrator returned a sponsor's offer or a change to it with a note) |
| `sponsor_event_approved` | `WPCPM_Sponsor_Event::LOG_APPROVED` (audit kind: an Administrator approved a sponsor's event) |
| `sponsor_event_cancelled` | `WPCPM_Sponsor_Event::LOG_CANCELLED` (audit kind: a sponsor's event was canceled, by one of its members or an Administrator, or an event of the program's own by an Administrator) |
| `sponsor_event_changed` | `WPCPM_Sponsor_Event::LOG_CHANGED` (audit kind: a sponsor's event was changed, by one of its members or an Administrator, or an event of the program's own by an Administrator) |
| `sponsor_event_planned` | `WPCPM_Sponsor_Event::LOG_PLANNED` (audit kind: a sponsor's event was planned, by one of its members or an Administrator, or an event of the program's own by an Administrator) |
| `sponsor_event_returned` | `WPCPM_Sponsor_Event::LOG_RETURNED` (audit kind: an Administrator returned a sponsor's event with a note, which canceled it) |
| `sponsor_report_drafted` | `WPCPM_Sponsor_Report::LOG_DRAFTED` (audit kind: a sponsor report was drafted, by the daily run or an Administrator) |
| `sponsor_report_final` | `WPCPM_Sponsor_Report::LOG_FINAL` (audit kind: a sponsor report was marked final) |
| `sponsor_report_owed_cleared` | `WPCPM_Sponsor_Report::LOG_OWED_CLEARED` (audit kind: Not a renewal cleared a term's owed report) |
| `sponsor_report_pdf` | `WPCPM_Sponsor_Report::LOG_PDF` (audit kind: a sponsor report's PDF was attached, replaced or removed) |
| `sponsor_report_reopened` | `WPCPM_Sponsor_Report::LOG_REOPENED` (audit kind: a final sponsor report was reopened as a draft) |
| `sponsor_tier_run` | `WPCPM_Sponsor_Tiers_Run::LOG_KIND` (audit kind: the daily run's row for a sponsor whose posts it put to dormant, or whose offers or posts it woke; no offer has gone dormant since 1.123.18) |
| `student_pending` | `WPCPM_Student_Graduation::KIND_LOG` (audit kind, since 1.123.95: the site set a student's Students row to *Pending graduation* after a Feedback form 3 finished on the site; a row about the program's own work) |
| `wpcpm_administrator_page_id` | `WPCPM_Administrators_Dashboard::OPT_PAGE` |
| `wpcpm_administrator_page_title_fixed` | `WPCPM_Administrators_Dashboard::OPT_TITLE_FIXED` |
| `wpcpm_agreement_` | `WPCPM_Institution_Agreement::OPT_PREFIX` |
| `wpcpm_agreement_reminded` | `WPCPM_Institution_Agreement::OPT_REMINDED` |
| `wpcpm_application_log` | `WPCPM_Institutions::OPT_APP_LOG` |
| `wpcpm_application_page_id` | `WPCPM_Institution_Application::OPT_PAGE` |
| `wpcpm_application_page_moved` | `WPCPM_Institution_Application::OPT_MOVED` (the one-time move of the application form's page to its new address, 1.123.27) |
| `wpcpm_badge_rewrite` | `WPCPM_Sponsor_Badge::OPT_REWRITE` (the badge route's rewrite rule, flushed once per site) |
| `wpcpm_booking_url` | `WPCPM_Manager_Booking::META` (user meta: an Administrator's own booking link) |
| `wpcpm_checklist_ticks` | `WPCPM_Student_Checklist::META_TICKS` (user meta: the items of the first-week checklist a student ticked themself, a list of keys among `slack`, `channel` and `learn`) |
| `wpcpm_claim_` | `WPCPM_Sponsor_Codes::LOCK_PREFIX` |
| `wpcpm_claims` | `WPCPM_Sponsor_Claims::META_CLAIMS` |
| `wpcpm_codes_` | `WPCPM_Sponsor_Codes::OPT_PREFIX` |
| `wpcpm_countries` | `WPCPM_Countries::OPT_NAME` |
| `wpcpm_enrollment` | `WPCPM_Enrollments::POST_TYPE` (post type: one post for each enrollment) |
| `wpcpm_enrollments_daily` | `WPCPM_Student_Graduation::CRON_DAILY` (cron hook: the daily run of the enrollments, first at the next 00:15 UTC, then each day. It graduates, clears accessibility needs, deletes old spam and half-written enrollments, and books the rebuild) |
| `wpcpm_enrollments_rebuild` | `WPCPM_Student_Graduation::CRON_REBUILD` (cron hook: the whole rebuild of the views, booked by a daily run as an event of its own) |
| `wpcpm_grad_snapshot` | `WPCPM_Grad_Snapshots::POST_TYPE` (post type: one private snapshot for each username and month) |
| `wpcpm_guide_daily` | `WPCPM_Guide_Sources::CRON_DAILY` (cron hook, since 1.123.101: the daily run of Need help?'s index, which reads the handbook again and any of the six guide pages changed since it was indexed, and takes out a page that is gone; scheduled on `init` when it is not on the clock, taken off it on deactivation and again on uninstall) |
| `wpcpm_guide_handbook_state` | `WPCPM_Guide_Sources::OPT_HANDBOOK` (since 1.123.101: when the handbook was last read, whether that worked, what went wrong, how many of its pages the index holds, and whether the handbook holds more pages than one read takes; not autoloaded) |
| `wpcpm_guide_index_lock` | `WPCPM_Guide_Sources::LOCK` (since 1.123.101: held while a save, a page deleted for good, the daily run, a rebuild, a read of the handbook or `wp wpcredits guides reindex` writes the index, five minutes at a time, so two never write at once; uninstall removes any left behind) |
| `wpcpm_guide_index_state` | `WPCPM_Guide_Index::OPT_STATE` (since 1.123.101: what the index holds, per source: its title, its passages, the page's modified time and when it was indexed, or why it could not be written; and the plugin version the last whole rebuild ran under; not autoloaded) |
| `wpcpm_guide_index_version` | `WPCPM_Guide_Index::OPT_VERSION` (since 1.123.101: the version of the index's two tables, `wpcpm_guide_chunks` and `wpcpm_guide_terms`) |
| `wpcpm_guide_page_moved` | `WPCPM_Settings_Screen::OPT_GUIDE_MOVED` (the one-time move of the Administrator guide's page to its new address, 1.123.41) |
| `wpcpm_guide_rebuild` | `WPCPM_Guide_Sources::CRON_REBUILD` (cron hook, since 1.123.101: one rebuild of the whole index, scheduled a minute ahead on activation, when the plugin's version is not the one the index was built under, and when a save found the index busy; taken off the clock on deactivation and again on uninstall. The **Rebuild the index** button's form uses the same name, as `WPCPM_Handbook::ACTION_REBUILD`) |
| `wpcpm_handbook_counts` | `WPCPM_Handbook_Answer::OPT_COUNTS` (since 1.123.110: Need help?'s daily counts of how each question ended, by UTC day, with no question or answer; 14 days kept; not autoloaded; uninstall deletes it) |
| `wpcpm_handbook_model_check` | `WPCPM_Handbook_Answer::MODEL_CHECK` (a transient, since 1.123.101: which AI provider set up in `Settings > Connectors` offers the **Model**, or that none does, or that the provider refused or did not answer; twelve hours, fifteen minutes when it refused or did not answer; forgotten when a key changes in Connectors, **Model** changes or the Need help? settings are saved) |
| `wpcpm_handbook_page_id` | `WPCPM_Handbook_Assistant::OPT_PAGE` |
| `wpcpm_handbook_page_visible` | `WPCPM_Handbook_Assistant::OPT_APPLIED` |
| `wpcpm_hb_kept_` | `WPCPM_Handbook_Answer::KEPT_PREFIX` (transients, since 1.123.110: an answer kept ten minutes for the account, the dashboard and a hash of the question, never the question itself; uninstall deletes every name under it) |
| `wpcpm_hb_rate_` | `WPCPM_Handbook_Answer::RATE_PREFIX` (transients: Need help?'s question counters, one for each window since 1.123.101. `wpcpm_hb_rate_day_` and the UTC date for the site's day, kept a day; the user ID and the UTC hour for a person's hour, kept an hour; since 1.123.109 `wpcpm_hb_rate_pday_`, the user ID and the UTC date for a person's day, kept a day; uninstall deletes every name under the prefix) |
| `wpcpm_institution_announce_lock` | `WPCPM_Institution_Announce::LOCK` (the lock one announcement holds while it reads the record IDs already announced, posts and writes them back, so two syncs finishing together cannot announce the same institution twice; it holds for two minutes at most and a run that cannot take it announces nothing) |
| `wpcpm_institution_announced` | `WPCPM_Institution_Announce::OPT_ANNOUNCED` (the record IDs of the institutions whose arrival at Confirmed has been announced on Slack, so none is announced a second time) |
| `wpcpm_institution_modules_` | None since 1.123.96 (each institution's module order, saved with the arrows before 1.123.96; since then nothing writes or reads it, the constant that named it is gone, and uninstall deletes it by this name; the Student Report Card keeps its own order in user meta, `wpcpm_student_modules`) |
| `wpcpm_institution_page_id` | `WPCPM_Institutions_Dashboard::OPT_PAGE` |
| `wpcpm_institution_page_title_fixed` | `WPCPM_Institutions_Dashboard::OPT_TITLE_FIXED` |
| `wpcpm_institutions_index` | `WPCPM_Institutions_Index::OPT_NAME` |
| `wpcpm_institutions_index_lock` | `WPCPM_Institutions_Index::OPT_LOCK` (the lock a correction of one row holds while it rewrites the index) |
| `wpcpm_institutions_last_error` | `WPCPM_Institutions_Sync::OPT_ERROR` |
| `wpcpm_institutions_last_sync` | `WPCPM_Institutions_Sync::OPT_LAST` |
| `wpcpm_institutions_lock` | `WPCPM_Institutions_Sync::OPT_LOCK` |
| `wpcpm_institutions_report` | `WPCPM_Institutions_Sync::OPT_REPORT` |
| `wpcpm_institutions_state` | `WPCPM_Institutions_Sync::OPT_STATE` |
| `wpcpm_invite_queue_lock` | `WPCPM_Mail::QUEUE_LOCK` (a lock row while the invitation queue is written, 30 seconds at most) |
| `wpcpm_mapp_lock_` | `WPCPM_Mentor_Application::LOCK_PREFIX` (the per-application activation locks) |
| `wpcpm_mcp_log_sweep` | `WPCPM_MCP::CRON_SWEEP` (cron hook: the daily sweep of the Claude access log, which deletes the calls older than the **Keep the log for** setting, never fewer than 7 days, in batches of 500, oldest first, up to 20 batches (10,000 rows) a run and the rest the next day, whether the switch is on or off; scheduled on `init` when it is not on the clock, taken off it on deactivation and again on uninstall) |
| `wpcpm_mentees_told` | `WPCPM_Mentor_Assigned::OPT_TOLD` (for each mentor's Airtable record, the enrollments they have been emailed about or that were already on their list, past students and students of test institutions included, and every one assigned while the switch was off; Students Reports record IDs only; it only grows, so a list that shrinks and comes back emails nobody twice) |
| `wpcpm_mentor_application_counts` | `WPCPM_Mentor_Application::OPT_KEPT` |
| `wpcpm_mentor_application_log` | `WPCPM_Mentor_Application::OPT_LOG` |
| `wpcpm_mentor_application_page_id` | `WPCPM_Mentor_Application_Form::OPT_PAGE` |
| `wpcpm_mentor_page_id` | `WPCPM_Mentors_Dashboard::OPT_PAGE` |
| `wpcpm_mentor_page_title_fixed` | `WPCPM_Mentors_Dashboard::OPT_TITLE_FIXED` |
| `wpcpm_mentor_rec` | `WPCPM_Mentor_Records::POST_TYPE` (post type: one post for each mentor) |
| `wpcpm_mentors_directory` | `WPCPM_Mentor_Directory::OPTION` (the public list of active mentors: name, WordPress.org profile, country, languages, sponsored or not; written by the mentors sync, read through the filter `wpcpm_public_mentors`) |
| `wpcpm_mentors_field_meta` | `WPCPM_Mentors_Sync::OPT_FIELDS` |
| `wpcpm_mentors_last_error` | `WPCPM_Mentors_Sync::OPT_ERROR` |
| `wpcpm_mentors_last_sync` | `WPCPM_Mentors_Sync::OPT_LAST` |
| `wpcpm_mentors_lock` | `WPCPM_Mentors_Sync::OPT_LOCK` |
| `wpcpm_mentors_lookups` | `WPCPM_Mentors_Sync::OPT_LOOKUPS` |
| `wpcpm_mentors_report` | `WPCPM_Mentors_Sync::OPT_REPORT` |
| `wpcpm_mentors_sponsorship` | `WPCPM_Mentors_Sync::OPT_SPONSORSHIP` |
| `wpcpm_mentors_state` | `WPCPM_Mentors_Sync::OPT_STATE` |
| `wpcpm_mentors_unconfirmed` | `WPCPM_Mentor_Provision::OPT_UNCONFIRMED` (the mentors the sync found by an account's login alone, waiting under Needs confirming; uninstall deletes it) |
| `wpcpm_mrec_` | `WPCPM_Mentor_Records::LOCK_PREFIX` (the lock of one mentor record: this prefix and the mentor key) |
| `wpcpm_notices` | `WPCPM_Notices::OPT_NAME` |
| `wpcpm_notices_migrated` | `WPCPM_Notices::OPT_MIGRATED` |
| `wpcpm_notices_plain` | `WPCPM_Notices::OPT_PLAIN` |
| `wpcpm_offer` | `WPCPM_Sponsor_Offers::POST_TYPE` |
| `wpcpm_people_` | `WPCPM_Student_Graduation::DAILY_LOCK`, `WPCPM_People_Switch::LOCK`, `WPCPM_People_Views::VIEWS_LOCK` and others (the prefix of the options, locks and event arguments of the students' and mentors' record, which `uninstall.php` sweeps) |
| `wpcpm_people_account_` | `WPCPM_People_Accounts::LOCK_PREFIX` (the lock around one address's choice of account: this prefix and a hash of the address) |
| `wpcpm_people_account_retry` | `WPCPM_People_Accounts::RETRY` (cron hook: tries again to give an account that was refused, one argument, the enrollment's key) |
| `wpcpm_people_files` | `WPCPM_People_Files::OPT` (option: the files listed and stored, Airtable attachment ID to entry) |
| `wpcpm_people_fill_code_columns` | `WPCPM_People_Fill::OPT_CODE_COLUMNS` (option, autoload off: the certificate code columns the last complete fill of the students read) |
| `wpcpm_people_fill_runs` | `WPCPM_People_Fill::OPT_RUNS` (option: the facts of the last fills) |
| `wpcpm_people_freeze` | `WPCPM_People_Freeze::OPT` (option: the freeze, since, until, by and whether the time was moved) |
| `wpcpm_people_import_last` | `WPCPM_People_Move::OPT_LAST` (option, autoload off: completion times of the import, never held text) |
| `wpcpm_people_import_seen` | `WPCPM_People_Move::OPT_SEEN` (option, autoload off: each row's hash at the last write run, for `--since-last`; a hash only) |
| `wpcpm_people_invite_owed` | `WPCPM_People_Accounts::META_INVITE_OWED` (user meta: when an account made here was owed its invitation, until the queue holds it) |
| `wpcpm_people_kept` | `WPCPM_People_Switch::META_KEPT` (user meta: the time the way back stamped an account changed on the site after the move; neither sync takes its role, school or list of students until `wp wpcredits people_kept --clear`) |
| `wpcpm_people_list` | `WPCPM_People_Views::OPT_LIST` (option, autoload off: the list view, one row for each live enrollment and each live mentor record) |
| `wpcpm_people_mentee_owed_` | `WPCPM_Mentor_Assigned::OWED_PREFIX` (option, autoload off, one for each pair: the enrollment's key follows the prefix; holds the mentor's key and a token) |
| `wpcpm_people_mentees_tell` | `WPCPM_Mentor_Assigned::CRON_TELL` (cron hook: tells the mentors of their new students, booked a minute after a mentor is set on the site) |
| `wpcpm_people_parity` | `WPCPM_People_Parity::OPT` (option, autoload off: the report of the last fill) |
| `wpcpm_people_rebuild_last` | `WPCPM_Student_Graduation::OPT_REBUILD` (option, autoload off: when the last whole rebuild began or ended, its seconds and its outcome) |
| `wpcpm_people_stage_` | `WPCPM_People_Fill::STAGE_PREFIX` (options: the fill's staged rows and plan between its steps) |
| `wpcpm_people_switch_steps` | `WPCPM_People_Switch::OPT_STEPS` (option: each step of the switch, when and by whom it was stamped and its facts, and what the way back needs to undo it) |
| `wpcpm_people_tools_since` | `WPCPM_People_Privacy::TOOLS_SINCE` (option: when the privacy tools first ran on this site, written once; the switch's guard reads it) |
| `wpcpm_people_views_catchup` | `WPCPM_People_Views::CATCHUP` (cron hook: rebuilds one person's views a minute after their lock refused the rebuild twice, one argument, the key) |
| `wpcpm_person_` | `WPCPM_Enrollments::LOCK_PREFIX` (the lock of one person: this prefix and the account's ID, or a hash of the address for a person with no account) |
| `wpcpm_person_note` | `WPCPM_Person_Notes::POST_TYPE` (post type: one post for each Administrators' note) |
| `wpcpm_privacy_version` | `WPCPM_Privacy_Guard::OPT_VERSION` |
| `wpcpm_private_key` | `WPCPM_Secret::OPT_KEY` (aliased by `WPCPM_Private_Files::OPT_KEY`) |
| `wpcpm_private_probe` | `WPCPM_Private_Files::OPT_PROBE` |
| `wpcpm_program_figures_feed_2` | `WPCPM_Program_Figures_Feed::TRANSIENT` (transient: the feed's built answer, held 15 minutes) |
| `wpcpm_removed` | `WPCPM_People_Keys::STATUS_REMOVED` (post status: a record taken off the site's record by an Administrator's command; nothing is deleted) |
| `wpcpm_report_autodraft_since` | `WPCPM_Semester_Report::OPT_AUTODRAFT_SINCE` |
| `wpcpm_report_epoch` | `WPCPM_Semester_Report::OPT_EPOCH` |
| `wpcpm_report_log` | `WPCPM_Semester_Report::OPT_LOG` |
| `wpcpm_report_state_version` | None since 1.123.27: no longer written. It recorded the flip of semester reports marked final to approved in 1.91.0; a site that ran the flip keeps the row until uninstall, which deletes it by name |
| `wpcpm_roles_version` | `WPCPM_Roles::OPT_VERSION` |
| `wpcpm_roster_` | `WPCPM_Roster_Index::OPT_PREFIX` |
| `wpcpm_roster_counts` | `WPCPM_Roster_Index::OPT_COUNTS` |
| `wpcpm_roster_unlinked` | `WPCPM_Roster_Index::OPT_UNLINKED` |
| `wpcpm_sapp_decided_backfilled` | `WPCPM_Sponsor_Application::OPT_BACKFILL` |
| `wpcpm_sapp_lock_` | `WPCPM_Sponsor_Approval::LOCK_PREFIX` (the per-application approval locks) |
| `wpcpm_settings` | `WPCPM_Settings::OPT_NAME` |
| `wpcpm_settings_version` | `WPCPM_Settings::OPT_VERSION` |
| `wpcpm_sevent_drain` | `WPCPM_Sponsor_Event::CRON_DRAIN` (cron hook: tells the people a change or a cancel of a sponsor event left to tell, and the day before's reminders, fifty a run) |
| `wpcpm_sevent_lock_` | `WPCPM_Sponsor_Event::LOCK_PREFIX` (the per-sponsor locks every write to a sponsor's events takes, and `wpcpm_sevent_lock_program`, with `WPCPM_Sponsor_Event::PROGRAM_LOCK`, the one lock the program's own events take) |
| `wpcpm_sevent_remind_retry` | `WPCPM_Sponsor_Event::CRON_RETRY` (cron hook: the one retry of the sponsor events' reminders, five minutes after a run that found a sponsor's lock held) |
| `wpcpm_sevent_reminder_edge` | `WPCPM_Sponsor_Event::OPT_REMINDER_EDGE` (where the last complete window of the sponsor events' reminders stopped, a timestamp: the next run's window starts there when that is sooner than 12 hours on) |
| `wpcpm_sign_ins_since` | `WPCPM_Sign_Ins::OPT_SINCE` (when the sign-ins from before 1.122.26 were read; the Engagement tab's note names it) |
| `wpcpm_sign_ins_version` | `WPCPM_Sign_Ins::OPT_VERSION` |
| `wpcpm_sint_lock_<ID>` | `WPCPM_Student_Interest::LOCK_PREFIX` and the interest's ID (held while one interest's state is changed or it is deleted, 30 seconds at most, and let go after; uninstall removes any left behind) |
| `wpcpm_sponsor_agr_` | `WPCPM_Sponsor_Agreement::OPT_PREFIX` (the per-sponsor transition locks) |
| `wpcpm_sponsor_application_log` | `WPCPM_Sponsor_Application::OPT_LOG` |
| `wpcpm_sponsor_application_page_id` | `WPCPM_Sponsor_Application::OPT_PAGE` |
| `wpcpm_sponsor_co` | `WPCPM_Sponsors_Index::POST_TYPE` (one private post per sponsor; the meta keys are `_wpcpm_sponsor_key` and `_wpcpm_sponsor_row`) |
| `wpcpm_sponsor_event` | `WPCPM_Sponsor_Event::POST_TYPE` (one private post per sponsor event and per event of the program's own, which `_wpcpm_sevent_kind` tells apart, `co_hosted` or `program`, the program's with no `_wpcpm_sevent_sponsor`; its meta keys start `_wpcpm_sevent_`, the call link in `_wpcpm_sevent_link`, one `_wpcpm_sevent_person` row per person on it, one `_wpcpm_sevent_pending` row per person still to be told of a change or a cancel or reminded the day before, and `_wpcpm_sevent_reminded` once they have been written down to be reminded) |
| `wpcpm_sponsor_logo_` | `WPCPM_Sponsors_Index::OPT_LOGO_PREFIX` |
| `wpcpm_sponsor_page_id` | `WPCPM_Sponsors_Dashboard::OPT_PAGE` |
| `wpcpm_sponsor_page_title_fixed` | `WPCPM_Sponsors_Dashboard::OPT_TITLE_FIXED` |
| `wpcpm_sponsor_report` | `WPCPM_Sponsor_Report::POST_TYPE` (one private post per sponsor per term; the row keys `report_drafted_for` and `report_owed` live inside `_wpcpm_sponsor_row`) |
| `wpcpm_sponsor_tests_marked` | `WPCPM_Sponsors_Index::OPT_TESTS_MARKED` (set once the upgrade of 1.123.18 has marked the sponsors with a test name as test sponsors) |
| `wpcpm_sponsor_tiers_daily` | `WPCPM_Sponsor_Tiers_Run::CRON_HOOK` (cron hook: the tier ladder's daily run) |
| `wpcpm_sponsors_attention` | `WPCPM_Sponsors::TRANSIENT_ATTENTION` (a transient, a minute long) |
| `wpcpm_sponsors_feed` | `WPCPM_Sponsors_Feed::TRANSIENT` (the public feed's built answer, fifteen minutes) |
| `wpcpm_sponsors_migrate_lock` | `WPCPM_Sponsors_Migration::OPT_LOCK` (held while the migration runs, so two runs never overlap) |
| `wpcpm_sponsors_migrated` | `WPCPM_Sponsors_Migration::OPT_REPORT` |
| `wpcpm_sponsors_migrating` | `WPCPM_Sponsors_Migration::TRANSIENT_RUNNING` (the migration's once-a-minute guard) |
| `wpcpm_sponsors_page_id` | `WPCPM_Sponsors_Page::OPT_PAGE` |
| `wpcpm_sreg_lock_` | `WPCPM_Student_Registration::LOCK_PREFIX` (the per-address locks a registration's write takes, and the hourly job's own lock, `wpcpm_sreg_lock_run`) |
| `wpcpm_sreg_unconfirmed` | `WPCPM_Student_Registration::OPT_UNCONFIRMED` (option, autoloaded: a marker that unconfirmed registrations may remain after confirmation was turned off) |
| `wpcpm_sreport_lock_` | `WPCPM_Sponsor_Report::LOCK_PREFIX` (the per-sponsor locks a sponsor report's draft takes, so the daily run and an Administrator's draft cannot store two reports for one term) |
| `wpcpm_start_here_page_id` | `WPCPM_Start_Pages::OPT_START` (the Start here page, at /start-here/; the page stays when the plugin is deleted) |
| `wpcpm_student_checklist_on_since` | `WPCPM_Student_Checklist::OPT_ON_SINCE` (the time the first-week checklist's switch was first saved on; a student is new when the account was made after it or the track started in the 28 days before it) |
| `wpcpm_student_flags` | `WPCPM_Student_Flags::OPT_SNAPSHOT` (the daily list of quiet students the card reads; not autoloaded) |
| `wpcpm_student_flags_daily` | `WPCPM_Student_Flags::CRON_DAILY` (cron hook: the daily run that makes the list and sends the reminders, at 06:00 UTC; scheduled on `init` when it is not on the clock, taken off it on deactivation and again on uninstall) |
| `wpcpm_student_flags_lock` | `WPCPM_Student_Flags::LOCK` (held while the daily run works, ten minutes at most) |
| `wpcpm_student_flags_on_since` | `WPCPM_Student_Flags::OPT_ON_SINCE` (the time of the switch's latest move into On; a quiet stretch already past the days of quiet at that time is never mailed) |
| `wpcpm_student_flags_weekly` | `WPCPM_Student_Flags::OPT_WEEKLY` (the ISO week the Monday email last went out for) |
| `wpcpm_student_int` | `WPCPM_Student_Interest::POST_TYPE` (one private post per interest a student sent through the student interest form; its meta keys start `_wpcpm_sint_`) |
| `wpcpm_student_interest_page_id` | `WPCPM_Student_Interest_Form::OPT_PAGE` (the page an editor placed the student interest form on, kept as pages are saved; the page stays when the plugin is deleted) |
| `wpcpm_student_interests_daily` | `WPCPM_Student_Interest::CRON_DAILY` (cron hook: the daily run that deletes a spam interest after 30 days and a closed one after 365; scheduled on `init` when it is not on the clock, taken off it on deactivation and again on uninstall) |
| `wpcpm_student_languages` | `WPCPM_Student_Airtable_Row::LANGUAGES_OPTION` (the site's copy of the Airtable Languages table, record ID to name, read at most once a day, which the registration form's two language questions and the row written to Airtable use) |
| `wpcpm_student_page_id` | `WPCPM_Students_Dashboard::OPT_PAGE` |
| `wpcpm_student_page_title_fixed` | `WPCPM_Students_Dashboard::OPT_TITLE_FIXED` |
| `wpcpm_student_pending_owed` | `WPCPM_Student_Graduation::META_OWED` (user meta, since 1.123.95: a *Pending graduation* the site owes Airtable for a Feedback form 3 finished on the site, with when, who saved the form, why it was not written and which line the card shows; cleared when written, or when a students sync finds the student no longer on a track or no longer read) |
| `wpcpm_student_pending_set` | `WPCPM_Student_Graduation::META_SET` (user meta, since 1.123.95: when the site set the student's Students row to *Pending graduation*, the day the form was finished, who saved the form, as the student or an Administrator, which rows, and the Students Reports row and track it was set for; while those are the student's, a later save of the form never sets the status again) |
| `wpcpm_student_registration_page_id` | `WPCPM_Student_Registration_Form::OPT_PAGE` |
| `wpcpm_students_last_error` | `WPCPM_Students_Sync::OPT_ERROR` |
| `wpcpm_students_last_sync` | `WPCPM_Students_Sync::OPT_LAST` |
| `wpcpm_students_lock` | `WPCPM_Students_Sync::OPT_LOCK` |
| `wpcpm_students_report` | `WPCPM_Students_Sync::OPT_REPORT` |
| `wpcpm_students_state` | `WPCPM_Students_Sync::OPT_STATE` |
| `wpcpm_team_matcher_page_id` | `WPCPM_Start_Pages::OPT_MATCHER` (the Team Matcher page, at /find-your-team/; made only while the Find Your Team plugin's quiz block is available; the page stays when the plugin is deleted) |
| `wpcpm_test_institutions` | `WPCPM_Test_Institutions::OPTION` (the record IDs of the test institutions the institutions sync found, remembered after their rows leave Airtable) |
