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

- After the semester has ended, the site drafts a report once every student has finished, or 45 days later at the latest. **Days to wait for the last students** in Settings changes the 45.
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

### Emails

**Emails**, in the side menu, holds the texts of every email the site sends, and a log of the ones it sent. The links under the title open its three pages:

| Page | What you do there |
|---|---|
| **Email texts** | Find an email, read it as it is sent, change it, and send yourself a test |
| **Email log** | See what the site sent to someone in the last 30 days, and if it went out |
| **Signature and footer** | Change what every email ends with |

In **Email texts**, **State** says what is sent now:

| State | What it means |
|---|---|
| **Not edited** | The original text is sent |
| **Edited** | Your text is sent |
| **Original changed** | Your text is still sent, but an update changed the original. Compare the two. Then save your text again, or restore the original |
| **Edit set aside** | The original is sent, because your text no longer fits the email. The email's page says why. Correct your text and save it again |

An email in one of the last two states is also at the top of the list, under **Needs a look**.

- Some emails have a second version, for example for a mentor with no meeting link. Edit both.
- An email you edited goes out in your words to everybody. One nobody edited goes out in the person's own language, if it is translated.
- WordPress's own emails, such as a new password, are only in the **Email log**. The log keeps no text, attachments or links.

Step by step: [[Edit an email]], [[Change the signature, footer or contact address]], [[See what the site sent to someone]].

### Every email the site sends

The groups are the ones in **Email texts**. There, most names also end with the reader, such as **Call booked, to the mentor**.

{{picture:emails-student}}

| **To students** | When |
|---|---|
| **Invitation: student** | You enroll a new student, you press **Send invite**, or the school presses **Resend invitation** |
| **Track welcome:** and the track's name | They are enrolled and have a mentor |
| **Not continuing, to the student** | You press **Not continuing**. The school and the tutor get it too |
| **Dropped out, to the student** | You press **Drop out**, for any reason but **Withdrew**. The school and the tutor get it too |
| **Withdrawal, to the student** | You press **Drop out**, then **Withdrew**. The school and the tutor get it too |
| **Certificate, to the student** | The graduation date comes. The mentor gets it too |
| **Call booked** | They book a call |
| **Call canceled** | The mentor or you cancel, or they change mentor |
| **Call reminder** | The day before |
| **Group session joined** | They join one session |
| **Session series joined** | They press **Join all** |
| **Group session moved** | The time changes |
| **Left a group session** | They leave, or you take them off |
| **Place on a group session released** | They get a new mentor |
| **Consent for the semester report** | You press **Ask the students** |
| **Quiet student reminder** | Once each time they go quiet |

{{picture:emails-mentor}}

| **To mentors** | When |
|---|---|
| **Invitation: mentor** | You make them a mentor, or press **Send invite** |
| **Student assigned** | You give them a student, unless Settings has this email off |
| **Call booked** | A student books a call |
| **Call canceled** | The student or you cancel, or the student changes mentor |
| **Call reminder** | The day before |
| **Group session joined** | A student joins one session |
| **Session series joined** | A student presses **Join all** |
| **Group session moved** | You change the time |
| **Quiet students, to the mentor** | The day the reminders go out |
| **A student's question** | A student sends it from **Need help?** |

{{picture:emails-school}}

| **To institution members** | When |
|---|---|
| **Invitation: institution** | You approve the school, or press **Send invite** |
| **Invitation to join an institution** | Somebody invites a representative |
| **Invitation to an institution as a tutor** | Somebody invites a tutor |
| **Collaboration Agreement received** | They upload the signed agreement |
| **Collaboration Agreement accepted** | You accept it |
| **Collaboration Agreement returned with a note** | You return it |
| **Collaboration Agreement taken out of force** | You revoke it |
| **Collaboration Agreement back in force** | You reinstate it |
| **Correction of institution details approved** | You approve the change. Only the person who asked gets it |
| **Correction of institution details declined** | You decline the change. Only the person who asked gets it |
| **Semester report approved** | You approve the report |

| **To sponsor members** | When |
|---|---|
| **Invitation: sponsor** | You approve the sponsor, or press **Send invite** |
| **Collaboration Agreement accepted** | You accept it |
| **Collaboration Agreement returned with a note** | You return it |
| **Collaboration Agreement taken out of force** | You take it out of force |
| **Collaboration Agreement back in force** | You put it back |
| **Sponsor post returned with a note** | You return a post. Only its author gets it |
| **Sponsor offer returned with a note** | You return an offer. Only the person who sent it gets it |
| **Event reminder, to the sponsor** | The day before |
| **Event approved** | You approve it |
| **Event returned with a note** | You return it, which cancels it |
| **Event canceled with a note** | You cancel it on the Administrator Dashboard |
| **Approved event changed** | The sponsor changes it, or you do it for them |
| **Approved event canceled** | The sponsor cancels it, or you do it for them |

*Administrators* means the people you chose in [[Choose who is emailed]]. *Its Administrator* is the one assigned to the sponsor, or those same people when nobody is.

{{picture:emails-administrators}}

| **To Administrators** | Who gets it | When |
|---|---|---|
| **New student registered** | The school's own Administrator, or its area's, or all | A registration waits for a decision |
| **New student interest** | Administrators | The form passes the spam checks |
| **Quiet students this week** | Each Administrator with quiet students | Mondays |
| **New mentor application** | Administrators | The application passes the checks |
| **New institution application** | Administrators | It passes the checks and has no assigned Administrator |
| **Institution assigned** | That Administrator | The site or a colleague assigns them a school |
| **Institution follow-ups due this week** | Each Administrator with follow-ups due | Mondays at 07:00 UTC |
| **Applications that wait too long** | Administrators, each about their own kinds | Mondays at 07:00 on the site's clock |
| **Collaboration Agreement uploaded by an institution** | Administrators | A school uploads its agreement |
| **Collaboration Agreements from institutions waiting for review** | Administrators | Daily, while an agreement has waited too long |
| **Collaboration Agreement for an institution could not be generated** | Administrators | The agreement template does not work |
| **Institution has no members left** | Administrators | The last person leaves or is removed |
| **Institution details corrected** | Administrators | Somebody saves a school's details |
| **Institution asks to correct its details** | Administrators | A school asks for a change you must approve |
| **Institution withdrew its request to correct its details** | Administrators | The school takes the request back |
| **Semester report drafted** | Administrators | The site drafts one report |
| **Semester reports drafted** | Administrators | The site drafts two reports or more on one day |
| **New sponsor application** | Administrators | The application passes the checks |
| **Collaboration Agreement received** | Its Administrator | The sponsor uploads its agreement |
| **Sponsor interest** | Its Administrator | The sponsor presses **Talk to your program contact** or **Renew** |
| **Request to sponsor a mentor** | Its Administrator | The sponsor asks for a mentor |
| **Problem with a claimed code** | Its Administrator | Somebody reports a code |
| **Sponsor term ending** | Its Administrator | 30 days before the term ends |
| **Sponsor term ended** | Its Administrator | The term ended before that email went out |
| **Event planned** | Its Administrator | The sponsor plans an event, or you do it for them |
| **Waiting event changed** | Its Administrator | The sponsor changes it before you approve it, or you do it for them |
| **Approved event changed** | Its Administrator | The sponsor changes it, or you do it for them |
| **Event canceled by its sponsor** | Its Administrator | The sponsor cancels an event |
| **Event canceled for a sponsor** | Its Administrator | You cancel it on the sponsor's Sponsor Dashboard |

| **To applicants with no account** | When |
|---|---|
| **Institution application received** | A school applies |
| **Question about an institution application** | You press **Ask a question** |
| **Institution application declined** | You press **Reject** |
| **Sponsor application received** | A company applies |
| **Question about a sponsor application** | You press **Ask a question** |
| **Sponsor application declined** | You press **Reject** |
| **Mentor application received** | They apply to mentor |
| **Mentor application approved** | You press **Approve** on a mentor application |
| **More information asked of a mentor applicant** | You press **Ask for more information** |
| **Mentor application declined** | You press **Decline** |
| **Reminder of the mentors' course** | 14 days after the days for the course started, if it does not show on their profile and the reminders are on |
| **Mentor application closes soon** | 14 days before the application closes, in the same case |
| **Confirm the address of a student registration** | A student registers |
| **Student registration received** | The student confirms the address |
| **Student registration from an address already registered** | The student registers again while enrolled |
| **Student interest received** | A student sends the interest form |

**Student registration from an address with an account** is in the list, but the site never sends it.

| **To several kinds of people** | Who gets it | When |
|---|---|---|
| **Group session canceled** | Mentor and students, except who canceled | Somebody cancels the session |
| **Group session reminder** | Mentor and students | The day before |
| **Codes running low** | The sponsor's people and its Administrator | Once, until the sponsor adds codes |
| **Event joined**, **Program event joined** | The person | They join |
| **Event left**, **Program event left** | The person | They leave |
| **Event changed**, **Program event changed** | Everyone who joined | The time, length, title or link changes |
| **Event canceled**, **Program event canceled** | Everyone who joined | Somebody cancels it |
| **Event reminder**, **Program event reminder** | Everyone who joined | The day before |

### The cohort timeline's figures

- **Mentor places** adds up how many students each active mentor can take. A mentor who has not said a number counts as **Students per mentor** in Settings, which is 3 at first. A mentor away for more than half of a month gives no places that month.
- **Free now** and **mentors full** compare this month's places with the students each mentor has today. A mentor who is away this month, or takes no students for now, is counted as full too. The month table sets all places against all students, so it can show fewer free places.
- **Mentors to recruit** is the widest gap between students and places in the next six months, divided by **Students per mentor** and rounded up.
- A student with no end date counts for four months. A student with no start date is in no month, and neither is one who only waits for graduation.

See [[Read the cohort timeline: do we need more mentors?]].

### AI Mentor transcripts

Find a student by name or email address. The conversation comes first, and what the AI Mentor remembers about the student is under it.

The site records each time you open a transcript. **Read by** shows the last five readers.

### The quiet-students card

The site makes the list every day at 06:00 UTC. It leaves out students with a call booked.

| Reminder | What it means |
|---|---|
| **Not mailed: test institution** | The site never reminds these students |
| **Not mailed: already quiet** | The site reminds them the next time they go quiet |

While **Daily list** is on **Preview**, nobody is reminded, and the line over the list says so.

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
