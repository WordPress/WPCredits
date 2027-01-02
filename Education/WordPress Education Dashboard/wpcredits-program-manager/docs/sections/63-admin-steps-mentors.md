## Mentors

1. A person applies and confirms their email address.
2. You press **Approve**. They get the link to the mentors' course.
3. They finish the course and become a mentor. The site sees to it once a day for everyone whose course it can find, and you do it for the others. It makes the account and sends the invitation.
4. You choose them on a student's card.

{{picture:workflow-mentor-joins}}

The pages for mentors are under **Mentors** in the menu of the Administrator Dashboard: **All mentors**, **Mentor applications**, **Mentor Status Checker**, **Mentor impact** and **Cohort timeline**.

### Review a mentor application

You get the email "New mentor application". An application the spam checks hold sends no email, so look at the list too.

1. Open the link in the email. Or choose **Mentor applications** on the Administrator Dashboard. When you see the list, press **Review** in the applicant's row. If you only want to approve them, press **Approve** there: the same page opens, with the question of **Approve** open.
2. Read the answers, then press the button that fits. Most of them open a box for a note first: press the button under it to finish.

**Graduate** in an applicant's row means that they finished the program as a student. Their application then has the line **Graduate of the program**, with the track, the date and the link **Open the student**. The site knows a graduate by the email address or the WordPress.org username. An applicant who gives new ones is not marked.

Is a language marked **Not on the list**? Press **Add to the list**, and the forms for mentors and institutions offer it from then on.

| Button | What happens |
|---|---|
| **Approve** | The applicant gets an email with the link to the mentors' course |
| **Ask for more information** | The applicant gets an email and replies to you |
| **Second opinion** | The application waits, with your note for a colleague. Nobody is emailed, so tell them |
| **Decline** | The applicant gets a short email |
| **Mark as spam** | Nobody is emailed |

**If it goes wrong:** **Address not confirmed** means the applicant has not opened the link in their email. You can approve them all the same if you know that the address is theirs. If you do not, press **Send the confirmation link again** and wait. **Ask for more information** and **Decline** come back once they have opened it.

### Make the applicant a mentor

Once a day the site makes a mentor of every applicant whose finished course it finds on their WordPress.org profile. Do it yourself when an applicant writes that they finished the course and it does not show there.

1. In **Mentor applications**, press **Course pending**, then the applicant's name.
2. Read what the site found on their profile. If the course does not show, check it with the applicant.
3. Press **Make active mentor**. You can add a note on how you know. Then press the button under the note.

The mentor gets an email with a link to set a password.

For several applicants, select them in the list one by one or with **Select all**, and press **Make active mentor**. The next page shows who becomes a mentor. Press the button at its end.

If an applicant writes that they are not going on, open the application and press **Withdraw**.

To check every applicant's profile at once, see [[Check who finished the mentors' course]].

**If it goes wrong:** No button? Tick **Make mentors from applications** in **Settings**, on the page **Mentors**.

### Check who finished the mentors' course

The site can read every applicant's WordPress.org profile for you.

1. On the Administrator Dashboard, choose **Mentor Status Checker** under **Mentors**.
2. Press **Check the profiles now**. Keep the page open until the check is finished. It changes nothing.
3. Under **Ready**, select the people who become mentors.
4. Press the button above the list. It says how many people it is for, such as **Make 1 person a mentor**.
5. Read what each of them gets, and confirm.

Each of them gets an account, if they have none, and an email with their invitation. You cannot recall the email.

**If it goes wrong:** Nobody can be selected? If a check is running, wait until it is finished. If none is, tick **Make mentors from applications** in **Settings**, on the page **Mentors**. If somebody stays under **Ready** with *Not made a mentor*, read the reason and what to do beside it.

### Remind applicants of the mentors' course

The site can write to approved applicants whose course does not show on their profile yet. Each gets two emails at most: one after 14 days, and one 14 days before the application closes.

1. On the Administrator Dashboard, choose **Settings**, then **Mentors**.
2. Under **Mentor applications**, read how many people would get an email in the next daily run, and on which day.
3. Tick **Email a reminder to approved applicants who have not completed the course**, and press **Save**.

The site sends 20 a day at most, and the applications that close soonest go first. To change the words, see [[Edit an email]].

Somebody listed under **Could not be read** in the **Mentor Status Checker** gets no reminder, and their application closes two days after its closing day. Check the username on their application, or write to them yourself.

If you lower **Days before an approved application closes**, no application closes before the day an email gave the applicant.

### Bring back an application

In **Mentor applications**, press **Closed**, **Declined** or **Spam**, then the applicant's name.

- Declined or closed: press **Approve**. The course link goes out again.
- Spam: press **Put back in the queue**, then decide.

The site deletes spam after 30 days, and declined or closed applications after a year.

### Change a mentor's details

1. On the Administrator Dashboard, choose **All mentors** and press the name. Press **All** to include inactive mentors.
2. Open **Change the details**, make the change and press **Save the details**. The lists of languages and expertise open when you press the line that names them.

**Students they can take** is the number the mentor says on their Mentor Report Card, under **Availability**. 0 means none for now.

To see what the mentor sees, press **Open the Mentor Report Card** on the same page.

### Invite mentors

A mentor needs the invitation to set a password. Somebody you make a mentor gets it by itself.

Only active mentors can be invited. A mentor who is also an Administrator gets no invitation, because they can sign in already.

1. Choose **All mentors** on the Administrator Dashboard.
2. For one mentor, press their name, then **Send invite** or **Resend invite**.
3. For several, choose **Never invited** under **Invitation** and press **Show**.
4. Select the mentors in the list and press **Send invites**. A gray button fits none of the mentors you selected. **Select all** takes everyone on the page. When the list has several pages, a second link takes everyone on all of them.
5. The next page shows who gets an email. Press the button at its end.

To invite people again, choose **Invited** in step 3 and press **Resend invites** in step 4. The link in the earlier email stops working.

### Pause or end a mentor's work

1. Open the mentor's card, then **Students**.
2. Give each current student a new mentor, on the student's card.
3. Back on the mentor's card, press **Make inactive**, write why and press **Make the mentor inactive**.
4. Write to the mentor. The site does not.

The mentor keeps the account and can no longer open the Mentor Report Card. To bring them back, press **Make active**. Nobody is emailed.

For several mentors, select them in the list and press **Make inactive**. The next page shows how many current students each one has.

### Find mentors students cannot book

1. Choose **All mentors** on the Administrator Dashboard.
2. Under **Follow up**, choose **Students, no hours open for calls** and press **Show**. Do the same with **Not seen in 30 days**.
3. Write to those mentors. The site does not remind them.

If a mentor does not answer, give their students another mentor.

### See what mentors do, and the hours they gave

1. On the Administrator Dashboard, choose **Mentor activity**.
2. Choose a **Period** and press **Show**. Each row says how many students, calls, group sessions and notes the mentor has, and when they last visited.
3. Read **Hours by area** for the hours mentors gave in each contribution area. Do not publish an area marked "too small to publish".

Under **Hours given**, **Not answered** means that the mentor was asked and gave no answer. **Not asked** means that nobody asked them: the question was off, they have no account, they were not active, they started later, or their record is erased.

Mentors are asked once a month, while **Ask mentors how many hours they gave** is ticked. It is under **Settings**, **Mentors**, **Mentors on the program**.

### Read Mentor impact: what the mentoring adds up to

1. On the Administrator Dashboard, choose **Mentor impact**. It opens on **Mentors**, the list.
2. Read a mentor's row: **In the program** counts their students now, then **To date**, **Graduated**, **Left** and **Schools**. **Calls**, **Group sessions** and **Notes** are counted from the mentor's account.
3. To see fewer rows, choose a filter such as **Without a student** or **More than five students**, or type a name under **Find a mentor by name** and press **Show**.
4. To sort the list, press a column's heading. To save it, press **Download as CSV**.
5. For the totals, open **Figures**. It shows how many students have a mentor, how many mentors have students, and how many of their students have graduated.
6. To see how many mentors each area has, open **Areas**. It also says which areas are on the public page.

A student counts once, from their start day. **To date** also counts students who have not started yet.

The public Mentor impact page shows totals only. Nobody is named there.

### Read the cohort timeline: do we need more mentors?

1. On the Administrator Dashboard, choose **Cohort timeline**.
2. Read **Mentors to recruit**: how many more the next six months need.
3. Open **Month by month** and read **Outlook**. **Short** means too few places for confirmed students. **Tight** means places for them, but not for everybody in review.
4. To see which institutions and tracks the new students come from, open **Intakes**.

**Mentor places** adds up how many students each active mentor can take, and a mentor away for more than half of a month gives no places that month. Make mentors who have stopped inactive.

Under the outlook you see how many applicants take the mentors' course and how many applications wait for a decision. Press a number to open the list.
