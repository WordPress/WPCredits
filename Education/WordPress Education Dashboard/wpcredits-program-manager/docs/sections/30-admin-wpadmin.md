## The plugin in wp-admin

You decide things on the Administrator Dashboard. The screens under `WPCredits Program` are for the accounts of Administrators, the tools, and three groups of settings: **Security**, **Mail** and **Advanced**. Only Administrators see them.

### The words the screens use

| Word | What it means |
| --- | --- |
| Lead | A school that has not applied and is not an institution on the site yet |
| Stage | Where the partnership with a school stands |
| Due | The follow-up date is today or earlier. A closed lead is never due, nor is a school at **Confirmed**, **Student**, **Not Moving Forward** or **SPAM** |
| Pipeline | The schools at the stages ticked in [[The Advanced tab]] |
| Held | Kept for an Administrator to look at. Nothing was refused |
| Lapsed | A selected mentor applicant whose course did not show in time |
| Test | Made for trying things out, and left out of every count |
| Landing page | The page an account sees after signing in |

### Overview

You decide nothing here. The **Scheduled tasks** card lists what the site runs by itself:

| Run | What it does |
| --- | --- |
| Institutions check | Every three hours: updates each school's access, creates first accounts if you allowed it, and closes schools that left the pipeline |
| Outcome figures | Every Monday: counts the three figures on the homepage |

The homepage leaves out a figure with fewer than 30 answers. If the count is older than 29 days, it shows none.

Step by step: [[Read Scheduled tasks and health]].

### The audience screens

**Administrators** has a list of accounts.

- A search looks at the name, the username and the email address.
- A list shows 20 rows. Change that under **Screen Options**.
- The site sends 10 invitations every two minutes, and never two to one person within 15 minutes.

On the Administrator Dashboard, **Registrations** says what happened to each registration:

| If you see | It means |
| --- | --- |
| **Added** | The student is on the site's record. The line under it says their state now |
| **Registered already** | The address has a current enrollment. A paused one counts |
| **Has an account already** | The address belongs to an account on the site |
| **Not confirmed** | The student has not opened the link. The site deletes the registration 7 days after the link ends |
| **Email not sent yet** | The email with that link is still to go out. The site tries again every hour |
| **Waiting** | The site tries again every hour |
| **Held for you** | More than 200 registrations came that day. Press **Read the form**, check that it is real, then press **Add now** |
| **Could not be added** | The site tried for 72 hours. Read the reason on the row, then press **Try again** |
| **Spam** | The site deletes it after 30 days. **Put back** sends the student a link, and the registration counts once they open it |

**Needs you** lists **Held for you** and **Could not be added**.

The site deletes interest from students marked as spam after 30 days, and closed interest after a year. The same student asking about the same school within 30 days counts as a repeat.

On the Administrator Dashboard, **All mentors** finds who to write to, under **Follow up**:

| Choice | Who it finds |
| --- | --- |
| **No program action** | No note, no saved hours, no group session and no canceled call |
| **Not seen in 30 days** | Visited the site before, but not in the last 30 days |
| **No sign-in on record** | The site has never recorded a sign-in |
| **Students, no weekly hours** | Has students, who cannot book a call |

The public forms have limits, to stop spam:

| What | Limit |
| --- | --- |
| From one connection | 5 forms an hour. For student registrations, 30 |
| On the whole site | 40 of each form a day. Later ones are held, and the screen says why. Student registrations after 40 go through within the hour |
| Emails to one address | 3 a day, from all forms together |

Step by step: [[Invite students]], [[Review a registration]], [[Answer a student whose institution is not in the program]], [[Find mentors students cannot book]].

### Applications to mentor

| What | Rule |
| --- | --- |
| The list | Opens with those that need you. **All** has every one, except spam |
| **Course pending** | The line over the list says if the site makes mentors by itself. **Let the daily check make mentors** does that, in [[Settings: mentors]] |
| **Second opinion**, **Withdraw** | Need a note of 10 to 2,000 characters |
| An applicant whose username matches an account, but not the email address | The invitation waits. Check that it is the same person, then press **Send invite** on their page under **Mentors** |
| *The invitation could not be queued* | They are a mentor, but no email went out. Press **Send invite** on their page under **Mentors** |
| An applicant who is an Administrator | Becomes a mentor and gets no invitation |
| An applicant whose data was erased | Cannot be made a mentor. They have to apply again |

Step by step: [[Review a mentor application]], [[Make the applicant a mentor]], [[Bring back an application]], [[Invite mentors]].

### Mentor Status Checker

This page of the Administrator Dashboard shows who has completed the mentors' course. It reads the WordPress.org profile of everyone under **Course pending**.

| List | Who is in it |
| --- | --- |
| **Ready** | The course shows on their profile, so you can make them mentors. With *Not made a mentor*, read the reason, then select them again |
| **Not ready** | The course does not show yet |
| **Could not be read** | The reason is beside the name. If WordPress.org has no profile with that username, check the one on the application. If the history is too long, change **Most pages read for one person** in [[Settings: mentors]] |
| **Already dealt with** | They became mentors, were mentors already, or are no longer selected for the course |

**Check the profiles now** reads again every profile that did not show the course the last time. If you close the page before the check is finished, it stops there. You can start a new one about five minutes later.

While a check runs, the daily one too, the page says how many people it has read. Until it is finished, you cannot start another one, make mentors or clear the results.

The line over the button says when the last check ran and what started it. **Clear the results** empties the lists and changes no application.

Is somebody in none of the lists? They were not selected yet when the check ran. You select people in **Mentor applications**.

The check can also run by itself once a day. You choose that in [[Settings: mentors]], and the line under the page's title says when it runs next. If another check is running at that time, it tries again ten minutes later.

Step by step: [[Check who finished the mentors' course]].

### Institutions

Everything about schools is on the Administrator Dashboard.

| Page | Good to know |
| --- | --- |
| **Overview** | Each card lists the oldest 50. An application or an agreement is overdue after 3 days, a request after 14 |
| **Accounts** | One press creates accounts for about 20 seconds. Press again for the rest. A school with no agreement recorded gets no account, and the message names it |
| **Semester reports** | The site drafts 10 reports a night. **Ask the students** emails 25 at a time, and nobody twice in 30 days |
| **Agreements** | **Reinstate** is there only for the last revoked agreement, when the school has no other. Move the school to a pipeline stage first |
| **Settings**, page **Site checks** | Under **Scheduled tasks and health**, the **Storage test** checks that nobody can open an agreement file by its address |

**No account** gives one of these reasons:

- The school is not at **Confirmed**.
- It has no contact email.
- It has no recorded agreement.
- Its contact email belongs to another account.
- It has or had an account before. Add a person on its page.

Limits for a school:

| What | Limit |
| --- | --- |
| Enrollment list | 300 students and 256 KB in one list, 5 checks an hour, 600 students a day |
| A checked list | Kept for 7 days. After that, the school checks it again |
| Invitations to colleagues | 5 a day, and 10 waiting at once |
| Too many refused actions | The account locks and opens again the next day |

To try something out, use a test school. Its name starts with TEST in capitals, then a space. It is marked **Test**, and only Administrators see it in the registration form. The site sends no reminders to its students and no email to a mentor who gets one of them. Accepting its agreement does not move it to **Confirmed**.

Step by step: [[Give a school its first account]], [[Add a person to a school, or bring one back]], [[Take an agreement out of force, or put it back]], [[Check that agreement files are safe]].

### Sponsors

Everything about sponsors is on the Administrator Dashboard.

| Page | Good to know |
| --- | --- |
| **All sponsors** | An account acts for one company only. A test company is in the list, but in no count. Under the list, **New interests** holds what sponsors wrote to the program. A sponsor can send 5 a day |
| A company's page | If someone else saved the record first, your save is refused and your text stays. **Turn posting on** lets the company's accounts write posts. It works only for an **Approved** sponsor |
| **Offers and codes** | An offer's page shows who claimed a code, and the last four characters of the code |

To try something out, tick **Test sponsor: not listed publicly** on the sponsor.

Step by step: [[Give a sponsor an account]], [[Review a sponsor's offer or post]], [[Record a sponsor's agreement, or take one out of force]].
