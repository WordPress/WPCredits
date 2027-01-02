## Students

1. A student registers and confirms their email address.
2. You press **Enroll** and choose a mentor. The site sends the welcome email and a link to set a password.
3. The student works with the mentor and records hours.
4. You press **Graduate**, and the site sends the certificate email on the graduation date.

{{picture:workflow-student-joins}}

The pages for students are under **Students** in the menu of the Administrator Dashboard. Each student has an enrollment card. To open it, choose **All students**, type a name in **Find a student**, press **Show** and press the name. Press **All** to include students who finished or left.

### See who acts next on a student

Read the **State** column in **All students**.

| State | Who acts |
|---|---|
| Waiting for a decision | You: enroll the student or close the registration |
| Enrolled | The student and the mentor. You, if there is no mentor |
| Paused | You: resume when the student is ready |
| Pending graduation | You: graduate the student |
| Graduated, Dropped out, Not continuing, Did not complete, Spam | Nobody |

To list students without a mentor, set **Mentor** to **No mentor** and press **Show**.

### Review a registration

You get the email "New student registered".

1. Open the link in the email.
2. Check the track, the institution and the **Registration answers**, such as the preferred language and the expected hours. The track is the student's wish. If the school chose one, the **Track** row says so.
3. Press **Enroll**, **Not continuing** or **Mark as spam**.

**Not continuing** emails the student, the institution's contacts and the tutor. **Mark as spam** emails nobody.

**If it goes wrong:** You cannot find the student? Choose **Registrations** on the Administrator Dashboard, type the name or the email address and press **Show**. **What happened** says where the registration is:

- **Not confirmed**: the student has not opened the link in their email. The link works for three days. After that, they fill in the form again.
- **Email not sent yet**: the email with that link is still to go out. The site tries again every hour.
- **Waiting**: the site tries again by itself every hour.
- **Could not be added**: read the reason and press **Try again**.
- **Held for you**: press **Read the form**, check that the student is real, and press **Add now**.

The last two are also on **Overview**, in **Registrations to check**. Not a real student? Press **Read the form**, or their name in **Registrations**, then **Mark as spam**.

### Change several students at once

You can enroll, graduate, pause, invite or close several students together.

1. In **All students**, narrow the list, for example by **Institution**, and select the students. **Select all** takes everyone on the page. When the list has several pages, a second link takes everyone on all of them.
2. Press the button for what you want to do, such as **Graduate**. A gray button fits none of the students you selected.
3. The next page shows who it is for, who is left out and why, and who gets an email. Fill in what it asks.
4. Press the button on that page.

Nothing changes before step 4. **Go back** keeps the students selected. There is no **Undo**: to correct a student, open their card.

To leave out one student, clear their box in the list. With many students the page may say that some are still to do: press the button again until none are left.

### Enroll a student and give them a mentor

1. On the student's card, press **Enroll**.
2. Check the **Track** and the **Start date**, and pick the **Mentor**. The line under **Track** says who chose it: the student, the school or an Administrator. If the record does not say, the field is empty and you choose. The line under **Start date** says if that day has passed.
3. Press **Enroll the student**.

A new student gets two emails: the welcome email with the course link and the mentor's name, and a link to set a password. Do not send an invitation as well, because it stops the link they have. A student who already has an account gets only the welcome email. The mentor gets an email within a day.

No mentor yet? Leave **Mentor** empty. The welcome email waits until you choose one, unless you tick **Send the welcome email now, with no mentor**.

### Change a student's mentor, track, dates, tutor or institution

1. On the student's card, open **Change the details**.
2. Make the change and press **Save the details**.

A new mentor gets an email within a day. The site cancels calls booked with the former mentor within the hour and emails both people. If no call was booked, tell the former mentor yourself.

For a new institution, save it first. The **Tutor** list then shows that institution's tutors.

### Pause a student, or bring them back

1. On the student's card, press **Pause** or **Resume** and answer the question.
2. Open **Notes**, write why and until when, and press **Add the note**.

Tell the student and the mentor yourself. The site emails nobody, unless the welcome email was still waiting when you pressed **Resume**.

### Record that a student left

On the student's card, press the button that fits:

| What happened | Button | Email |
|---|---|---|
| They told you they are leaving | **Drop out**, then **Withdrew** | Yes |
| They stopped taking part | **Drop out**, then **No participation** | Yes |
| They will not go on for another reason | **Not continuing** | Yes |
| Their time ended and the work is not finished | **Did not complete** | No |

The email goes to the student, with the institution's contacts and the tutor in copy. Tell the mentor yourself. The student can no longer open the Student Report Card.

### Bring back a student who left

1. Find the student with **All** and open their card.
2. Press **Reopen**, fill in **Why** and press **Reopen the enrollment**.
3. Check the track, the mentor and the dates.

The student's access returns at once. No **Reopen** button means the student has another current enrollment.

**If it goes wrong:** If the student's track is not on the live site, nothing is reopened. Publish the track first, then press **Reopen** again.

### Graduate a student

{{picture:workflow-student-finishes}}

**Students waiting to graduate** on **Overview** lists the 20 who have waited longest. **Show all** opens the whole list.

1. Press the student's name and read the Student Report Card.
2. Approve the student's quiz in [Sensei grading on Learn](https://learn.wordpress.org/wp-admin/admin.php?page=sensei_grading).
3. Back on the card, press **Graduate** on the student's row.
4. Choose the **Graduation date** and press **Graduate the student**.

On that date the student gets the certificate email, with the mentor in copy. A student who got that email before does not get it again.

**If it goes wrong:** The student has not finished? Press **Back to the track** on their card and tell them what is missing, because the site does not email them. Once they have finished, approve the quiz if you have not, and press **Graduate** on their card yourself. The site does not list them again. No certificate code on the Student Report Card? A required answer or some hours are missing, or the track has no code yet.

### Take a graduate off the Student Impact page

Only graduates can put themselves on the page, in their own account.

1. Open the graduate's Student Report Card and choose **My programs**.
2. Under **Student Impact page**, press **Take off the page** and confirm.

A graduate also leaves the page when their WordPress.org username changes, or when another enrollment has the same one. **Student Impact** in wp-admin says how many graduates agreed.

### Invite students

A student needs the invitation to set a password. The site sends it when you enroll a new student. Send it yourself when they never got it, or when the link no longer works.

1. Choose **All students** on the Administrator Dashboard.
2. For one student, press their name, then **Send invite** or **Resend invite**.
3. For several, choose **Never invited** under **Invitation** and press **Show**. For one school, choose it under **Institution** first.
4. Select the students in the list and press **Send invites**.
5. The next page shows who gets an email. Press the button there.

To invite people again, choose **Invited** in step 3 and press **Resend invites** in step 4. The link in the earlier email stops working.

### Check why a student cannot sign in

1. Open the student's card and look for the **Student account** row. It says why there is no account. No row means there is one: send the invitation again.
2. A student who is **Waiting for a decision** gets an account when you enroll them.
3. The address is wrong, or belongs to somebody else? Ask the student to register again with another address. Close the old enrollment with **Did not complete**, which emails nobody, and enroll the new one.

### Handle two records for one person

The site cannot join two records.

1. Keep the one with the account the student uses and the most work.
2. Close the other: **Mark as spam** if it is waiting, **Did not complete** if it is enrolled. Neither emails anybody.
3. Write on both cards, under **Notes**, which one is in use.

### Follow up students who have gone quiet

{{picture:workflow-student-gets-help}}

1. On the Administrator Dashboard, choose **Students**, then **Students gone quiet**. The longest quiet are first.
2. To see one person's students, one country's or one school's, choose an **Administrator**, a **Country** or an **Institution** and press **Show**. **You** is your own schools. **Institution** lists only the schools that have a quiet student.
3. Write to the student or ask the mentor.
4. Then press **We've already talked** in the student's row. The student leaves the list until they go quiet again.

**Download as CSV** saves everyone in what you chose as a spreadsheet file. When **Daily list** in Settings is **On**, you also get an email on Mondays.

### Answer a student whose institution is not in the program

You get the email "New interest from a student".

1. Open the link in the email. It opens **Interest from students** on **Overview**. For another student there, press the name.
2. Write to the person the student named, beside **Write to**. The site does not.
3. Press **Mark as contacted**. If there is nobody to write to, press **Close**.

Tell the student how it went, because the site sends them nothing more. The ones marked as contacted, closed or spam are at the end of the card. **Put back to New** returns one to the students waiting.

### Take a student off a group session

1. Open the Student Report Card and find the session.
2. Press **Take them off the session**.

The student gets an email that removes it from their calendar.
