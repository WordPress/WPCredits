## Running it day to day

### Invitations

- Each new invitation cancels the link in the one before.
- The site does not send the same person a second one within 15 minutes.
- When you invite many people, ten emails go out at a time.
- A school can resend 20 invitations a day.
- The site holds a mentor's invitation when it is not sure the account is theirs. Check the account, then press **Send invite**.

See [[Invite students]].

### Who follows an institution up

A new school goes to the Administrator of its country. If the country has none, it goes to the Administrator of its region. If the region has none, nobody is assigned.

A school whose Administrator has lost the role shows no contact. Assign somebody else.

See [[Give a country or a region to an Administrator]].

### Partnerships with institutions

| Stage | What it does |
|---|---|
| *Lead* to *Agreement Sent* | Counts as due when its follow-up date comes |
| *Confirmed* | The site sets it with the agreement |
| *Student* | Never counts as due |
| *Revisit Later* | Sets the follow-up 90 days ahead, if you do not choose a date |
| *Not Moving Forward*, *SPAM* | Never counts as due |

Moving a school to *Revisit Later*, *Not Moving Forward* or *SPAM* closes its Institution Dashboard. The site asks you first.

Only Administrators see **Program details** and the notes.

See [[Change where a school's partnership stands]].

### Pages the plugin owns

| Address | Page |
|---|---|
| `/student-dashboard/` | Student Report Card |
| `/mentor-dashboard/` | Mentor Report Card |
| `/institution-dashboard/` | Institution Dashboard |
| `/sponsor-dashboard/` | Sponsor Dashboard |
| `/administrator-dashboard/` | Administrator Dashboard |
| `/student-registration/` | Students register |
| `/become-a-mentor/` | Mentors apply |
| `/institution-application/` | Schools apply |
| `/sponsor-application/` | Sponsors apply |
| `/partners/` | The public list of sponsors, while **Use the sponsor tiers** is ticked in Settings and the page is published |
| `/administrator-guide/` | This guide |

If a page is missing, deactivate the plugin and activate it again. For the form for students whose school is not in the program, add the **Student Interest Form** block to a page of your own.

Do not edit the guide pages by hand. Each release writes them again.

### Uninstall

Accounts, pages and posts stay. So do the signed agreement files, until somebody deletes them on the server.

See [[Check these things before you delete the plugin]].

### When something is wrong

| What you see | What to do |
|---|---|
| A student cannot sign in | [[Check why a student cannot sign in]] |
| An email did not arrive | [[See what the site sent to someone]] |
| A link to set a password does not work | Send a new invitation |
| Students cannot book a mentor | [[Find mentors students cannot book]] |
| A page opens for the wrong people | [[Make a post or a page readable by one group]] |
| A role you changed in WordPress changes back | Change the person's card instead. The site sets the role from it |

## Semester reports

- The site drafts a report when every student of the semester has finished, or 45 days after it ended. **Days to wait for the last students** in Settings changes the 45.
- It drafts ten reports a day at most. To have one sooner, press **Draft now** in **Semester reports**, under **Due for drafting**.
- **Ask the students** writes to each student once in 30 days at most.
- If the school has no account, nobody is emailed. Send the PDF yourself.

See [[Make a semester report]].

## The Administrator Dashboard

### The dashboard's cards

| Card | What to know |
|---|---|
| Applications, sponsor agreements, posts and offers | Lists the 50 oldest |
| **Requests from institutions** | *Overdue* means older than 14 days |
| **Students waiting to graduate** | *Before* and a date means the site does not know the exact day |
| **New interests**, in **All sponsors** | What sponsors wrote in the last 30 days, with the day and who wrote it |
| **Sponsor terms ending**, in **All sponsors** | The next 60 days |
| **Scheduled tasks and health**, in **Settings** | [[Read Scheduled tasks and health]] |
| **Emails and codes to check**, in **Settings** | [[Check emails and certificate codes]] |
| **Students and mentors move**, in **Settings** | There while the record of students and mentors is frozen: since when, until when, and the steps done |

A school whose name starts with TEST has the mark **Test** and is not counted. A test sponsor is counted.

### The cohort timeline's figures

- **Mentor places** is the number of active mentors times **Students per mentor** in Settings, which is 3 at first.
- A student with no end date counts for four months. A student with no start date does not count.

See [[Read the cohort timeline: do we need more mentors?]].

### AI Mentor transcripts

The site records each time you open a transcript. **Read by** shows the last five readers.

### The quiet-students card

The site makes the list every day at 06:00 UTC. It leaves out students with a call booked.

| Reminder | What it means |
|---|---|
| **Would remind** | **Daily list** is on **Preview**, so nothing was sent |
| **Not mailed: test institution** | The site never reminds these students |
| **Not mailed: quiet before the switch went On** | The site reminds them the next time they go quiet |

See [[Follow up students who have gone quiet]].

## More about sponsors

### The sponsor's record

Only a sponsor with the status **Approved** can get an account. A sponsor that stops being approved keeps its accounts, unless you change **When a sponsor is no longer Approved** in Settings.

### The sponsor application form

| Mark | What it means |
|---|---|
| *held* | The spam checks stopped it. Open it to read why |
| *possible duplicate* | Another open application has the same company or address |
| *already on the site* | A sponsor has this name or website. **Approve** makes a second one |
| *already an account* | The contact's address has an account, so you cannot approve |
| *approval half done* | Press **Approve** again |

See [[Review a company's application]].

### A sponsor's logo and agreement

- A logo is PNG, JPEG or WebP, 300 pixels wide or more, and 4000 at most on each side.
- An agreement is a PDF of 10 MB at most. The site deletes a returned one after 30 days.

### Offers, codes and claims

| State | What it means |
|---|---|
| *Not switched on yet* | A draft that only the sponsor sees |
| *Waiting for review* | You decide |
| *Live* | People can claim it |
| *Paused* | Hidden, and its codes stay |
| *Ended* | Closed for good. People keep the codes they claimed |

- An offer can hold 5,000 codes.
- A change to a live offer waits for you. People see the old version until you approve.
- A sponsor can have as many offers as it likes: no tier caps live offers.

See [[Review a sponsor's offer or post]].

### How the sponsor tiers work

Tiers do nothing until **Use the sponsor tiers** is ticked in Settings.

| Tier | Posts at a time | Report | Events |
|---|---|---|---|
| **Friend** | 0 | No | No |
| **Supporter** | 0 | Yes | No |
| **Backer** | 1 | Yes | No |
| **Champion** | 2 | Yes | Yes |
| **Partner** | 2 | Yes | Yes |

- A sponsor with no tier is a Friend. So is one whose term has ended.
- The last day of the term still counts.
- A sponsor with too many posts for its tier has the newest ones hidden after the **Tier grace date**.
- Students on a Partner's track see only that Partner's offers. You choose a track's partners in the Track Builder.

See [[Set a sponsor's tier, term and mentors]] and [[Publish or hide the Partners page]].

### Sponsor events

A sponsor plans one event at a time, and one in each term. **Extra events this term** on its record allows more.

See [[Review a sponsor's event]].

### Sponsor reports

The site drafts the report the day after the term ends, for every tier but Friend.

See [[Make a sponsor's annual report]].

### Test sponsors

Tick **Test sponsor: not listed publicly** to try the sponsor side. Students, mentors and visitors never see that sponsor.

## For the person who maintains the site

| Command | What it does |
|---|---|
| `wp help wpcredits` | Lists every command |
| `wp wpcredits people_views --rebuild --yes` | Builds the lists again, when a list and a card do not agree |
| `wp wpcredits seed_tracks` | Puts back a missing original track |
| `wp wpcredits guides status` | Shows what **Need help?** has read |
| `wp wpcredits mcp_log` | Lists the latest calls from Claude |

- Signed agreements are in `.wpcpm-private` in the uploads folder. They are encrypted, and the key is the option `wpcpm_private_key`. Back up both.
- A student who graduates on a later date changes state at 00:15 UTC on that day.
