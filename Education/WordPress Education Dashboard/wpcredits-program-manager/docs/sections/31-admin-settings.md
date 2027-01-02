## Settings

On the Administrator Dashboard, choose **Settings** in the side menu. The links under the title open its eight pages: **Public forms**, **Who is emailed**, **Students**, **Mentors**, **Institutions**, **Areas**, **Sponsors** and **Need help? and AI Mentor**. The last link, **Site checks**, has nothing to set: it shows how the site's own tasks went. See [[Read Scheduled tasks and health]].

- **Save** saves the card it is on and nothing else. If you change two cards, save each one.
- If you leave a page with a change you did not save, your browser asks first.
- A closed list or card says in its heading what is chosen. Press the heading to open it.
- If somebody else changed the same setting, theirs stays and a warning names it. Save again to use yours.
- A value the site cannot use is not saved. The old one stays, and the card says why.

Three more groups are in wp-admin, at `WPCredits Program > Settings`: **Security**, **Mail** and **Advanced**. **Security, mail, advanced** in the side menu opens them. There, **Save settings** saves the tab you are on.

Below is only what the screen does not tell you. The column *Starts as* is the value on a new site.

### Settings: public forms

| Setting | Starts as |
| --- | --- |
| **Student registration is open** | Not ticked |
| **Interest from students is open** | Ticked |
| **Mentor application is open** | Not ticked |
| **Institution application is open** | Not ticked |
| **Sponsor application is open** | Not ticked |
| **Institutions a student can choose** | **Confirmed** |

**Added languages** shows once an Administrator has added a language from an application.

Step by step: [[Open or close a public form]].

### Settings: who is emailed

**Who is emailed**

All five lists start as **Every Administrator**. A list with nobody on it is not saved.

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Remind about agreements after (days)** | 3 | A reminder goes out every day while a school's signed agreement waits longer. Schools and sponsors are told this number of working days |
| **Remind about applications after (days)** | 7 | On Monday morning one email names every application that has waited longer. Each goes to the list of its kind, or only to the institution's own Administrator if it has one |

**Emails to students and mentors**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Email each new student a link to set a password when their account is made** | Not ticked | A new mentor made from an application always gets the link |
| **Email a mentor when a student is assigned to them** | Ticked | Its words are under **Emails**, in the side menu |

**Contact address in emails**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Contact address in emails** | Empty | The footer of every email names it. It also gets the replies to emails about enrollments, student registrations, student interests and mentor applications. Other replies go to the person who acted |

Step by step: [[Choose who is emailed]], [[Change the signature, footer or contact address]].

### Settings: students

**Students on the program**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Currently mentoring**, **Past students** | The program's statuses | A student whose status is in neither list is on no mentor's list |
| **When a student leaves the program** | Remove the role | The role stays while the student has another current enrollment |

**Student Report Card**

| Setting | Starts as |
| --- | --- |
| **Open the Student Report Card when a student logs in** | Ticked |
| **Show new students the "Your first weeks" card** | Not ticked |

**Quiet students**

| Setting | Starts as |
| --- | --- |
| **Daily list** | **Off** |
| **Days of quiet** | 14 |

A student who is quiet already when you choose **On** gets no reminder until the next time they go quiet.

Step by step: [[Switch quiet-student reminders on or off]], [[Follow up students who have gone quiet]].

### Settings: mentors

**Mentor applications**

| Setting | Starts as |
| --- | --- |
| **Make mentors from applications** | Not ticked |
| **Mentors' course invitation link** | Empty |
| **Days before an approved application closes** | 90 |
| **Email a reminder to approved applicants who have not completed the course** | Not ticked |

**Mentors on the program**

| Setting | Starts as |
| --- | --- |
| **Open the Mentor Report Card when a mentor logs in** | Ticked |
| **Students per mentor** | 3 |
| **Ask mentors how many hours they gave** | Not ticked |
| **When a mentor is no longer active** | Remove the role |

**Mentor Status Checker**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Check every day** | Not ticked | You can start a check yourself at any time |
| **Let the daily check make mentors** | Not ticked | Tick it only if nobody needs to look first. It works only while **Make mentors from applications** is ticked |

**Slack messages**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Slack webhook** | Empty | The page says if one is saved and never shows it. Type `remove` to stop the messages |
| **Channel to add new mentors to** | Empty | The message only names it. Slack posts to the channel the webhook was made for |

**How the check reads a profile**

This card is closed. Open it for two reasons:

- The mentors' course has a new title or address. Change **Course title** and **Last part of the course's address**.
- **Could not be read** names somebody with a long history. Raise **Most pages read for one person**, which starts at 15.

Step by step: [[Make the applicant a mentor]], [[Bring back an application]], [[Read the cohort timeline: do we need more mentors?]].

### Settings: institutions

**Institution accounts**

| Setting | Starts as |
| --- | --- |
| **Let an institution enroll its students** | Not ticked |
| **Make the first account of a Confirmed institution automatically** | Not ticked |
| **Open the Institution Dashboard when an institution's person logs in** | Ticked |
| **When an institution's stage says it has left the program** | Remove its people |

- The site makes a first account at its next check, within three hours.
- When a school that left is back at a pipeline stage, its agreement counts again. Add its people again.

**Agreements and reports**

| Setting | Starts as |
| --- | --- |
| **The agreement's wording** | Empty |
| **Draft each institution's semester report when the semester ends** | Ticked |
| **Days to wait for the last students** | 45 |

- Requests from institutions have their own limit, 14 days.
- The site drafts ten reports a day at most.

Step by step: [[Give a school its first account]], [[Make a semester report]].

### Settings: areas

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Regions**, **Countries with their own Administrator** | Nobody | News of an application from a place nobody has goes to the list **Institutions** under **Who is emailed** |
| **Countries by region** | The usual regions | Use it when the program counts a country in another region |

Step by step: [[Give a country or a region to an Administrator]].

### Settings: sponsors

**Sponsors' accounts and offers**

| Setting | Starts as |
| --- | --- |
| **Open the Sponsor Dashboard when a sponsor's person logs in** | Ticked |
| **When a sponsor is no longer Approved** | Leave their access |
| **Largest logo, in KB** | 1024 |
| **Warn when fewer codes than this are left** | 10 |

- A sponsor's offers stay live when it is no longer Approved, whatever you choose here.
- When you change the number for the warning, offers you already have keep their own.

**Tools from our sponsors**

| Setting | Starts as |
| --- | --- |
| **Show them on the Student Report Card** | Ticked |
| **Show them on the Mentor Report Card** | Not ticked |

**WordPress community events**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Show WordPress community events to students** | Not ticked | While it is ticked, the site reads the events from WordPress.org and the WordCamps from WordCamp.org twice a day, and the WordPress groups from the Community Team's public events dashboard once a day. When you untick it, the site stops and deletes its lists |

The card says when the last good reading was, how many events each list has, and how many WordPress groups are active. A group is active when it met in the last 90 days.

**Sponsor tiers**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Use the sponsor tiers** | Not ticked | Ticking it does not publish the Partners page |
| **Tier grace date** | 31 December 2026 | Check this date before you tick **Use the sponsor tiers** |

**Partners page**

The page starts as a draft. The site never publishes it by itself.

Step by step: [[Show WordPress community events to students]], [[Publish or hide the Partners page]], [[Set a sponsor's tier, term and mentors]], [[Pause or stop a sponsorship]].

### Settings: Need help? and AI Mentor

If something is wrong, the top of the page says what it is and where to put it right.

**Need help?**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Need help? is on** | Ticked | The AI Mentor works only while this is ticked |
| **Who can ask** | **Mentors and Administrators** | Nobody can ask without signing in |
| **Questions per person per hour** | 20 | 0 means no hourly limit |
| **Let a student send a question to their mentor** | Not ticked | Tell mentors before you tick it |

**AI Mentor**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **AI Mentor is on** | Ticked | Unticked, nobody can use the AI Mentor. The students' notes are kept, up to 90 days after their last message |
| **Who can use the AI Mentor** | **Every student** | With **Only the accounts listed below**, the other students lose the AI Mentor, and the next nightly run deletes their AI Mentor notes |
| **AI Mentor for these accounts** | Empty | While the list is used, empty means no student |
| **Messages a day for each student** | 30 | From 1 to 200 |
| **Messages a day for all students together** | 300 | From 1 to 10,000 |
| **Remember what each student worked on between sessions** | Ticked | Taking the tick off deletes nothing |
| **AI Mentor persona** | Empty | It is under **How the AI Mentor speaks**. Students can make the AI Mentor repeat this text |

**How answers are made**

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Model** | `gemini-helium` | Leave it as it is. It cannot be empty. If the AI provider does not offer the model, students lose the AI Mentor |
| **Backup model** | `gemini-flash-lite-latest` | Used when the model is busy or slow. It must be a model of the same AI provider. Empty turns it off |

- The AI provider's key is in WordPress, under `Settings > Connectors`.
- The site reads a guide or the FAQ again when it is saved, and the handbook once a day. **Rebuild the index** reads them all at once.
- **Need help? questions in the last 7 days** and **AI Mentor messages in the last 7 days** show how each one ended. They hold no question, answer or message.

Step by step: [[Set up Need help? and the AI Mentor]].

### The Security tab

Claude can answer questions about:

- the program's counts and what waits for an Administrator
- the students who wait for a decision, one by one
- the students gone quiet
- mentor engagement and mentor applications
- the hours mentors gave, by contribution area
- which mentors speak a language, know an area or live in a country
- one institution, with the Administrator it is assigned to
- one institution's students, group by group
- the schools assigned to you, or to another Administrator
- one student's tracks, with their languages, area of study, expected hours and the course they asked for
- one mentor's students
- what the guides say

For a student or a mentor, Claude gets a record number and a link, not a name. Open the link to see who it is.

**Latest calls** shows each question and its **Outcome**:

| Outcome | What it means |
| --- | --- |
| not_allowed | The person is not ticked under **Who may connect** |
| wrong_password | The password's name does not begin with *Claude* |
| not_manager | The account is not an Administrator |
| switch_off | **Turn it on** is not ticked |
| hour_limit, day_limit | The person used up their answers. They can ask again in the next hour or day |
| people_limit | The person looked up too many people this hour |

Step by step: [[Switch on two-factor sign-in for a role]], [[Give an Administrator Claude access, or take it away]].

### The Mail tab

You set nothing here. The tab shows the invitations that wait, and opens the email texts and the email log.

Step by step: [[See what the site sent to someone]], [[Edit an email]].

### The Advanced tab

Keep the box under **Records of students and mentors** ticked. You cannot tick it again on this screen. It has a button of its own, **Save this switch**.

| Setting | Starts as | Good to know |
| --- | --- | --- |
| **Institution starting stage** | First Contact Made | An approved application starts here |
| **Institution pipeline stages** | First Contact Made, Info Sent, Waiting on Reply, Under Review, Call Scheduled, Agreement Sent, Confirmed, Student | A school at any other stage loses its access within three hours. A school with no stage keeps it |
| **Spam kept for (days)** | 30 | From 1 to 365 |
| **Rejected kept for (days)** | 365 | From 30 to 3,650. Student registrations follow this one too |
| **Approved kept for (days)** | 0, forever | Not used for student registrations |
| **Largest upload (MB)** | 10 | From 1 to 50 |
| **Uploads per day** | 5 | For one school or sponsor |
| **Generations per day** | 10 | For one school |
| **Discarded files kept for (days)** | 30 | From 7 to 365 |
| **Settled invitations kept for (days)** | 30 | From 7 to 365 |

Step by step: [[Choose how long things are kept]].
