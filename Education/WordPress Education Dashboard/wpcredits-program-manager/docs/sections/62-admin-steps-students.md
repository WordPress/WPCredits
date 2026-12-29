## Students

1. A student registers and confirms their email address.
2. You press **Enroll** and choose a mentor. The site sends the welcome email.
3. You send the invitation, which has the link to set a password.
4. The student works with the mentor and records hours.
5. You press **Graduate**, and the site sends the certificate email.

Each student has an enrollment card. To open it, choose **Students** on the Administrator Dashboard, type a name in **Find a student**, press **Find** and press the name. Press **All** to include students who finished or left.

### See who acts next on a student

Read the **State** column in **Students**.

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
2. Check the track and the institution.
3. Press **Enroll**, **Not continuing** or **Mark as spam**.

**Not continuing** emails the student, the institution's contacts and the tutor. **Mark as spam** emails nobody.

**If it goes wrong:** You cannot find the student? Look in `WPCredits Program > Students > Registrations`. **Not confirmed yet** means the student has not opened the link in their email. The link works for three days. After that, they fill in the form again.

### Enroll a student and give them a mentor

1. On the student's card, press **Enroll**.
2. Check the **Track** and the **Start date**, and pick the **Mentor**.
3. Press **Enroll the student**.
4. Send the invitation. See [[Invite students]].

The student gets the welcome email with the course link and the mentor's name. The mentor gets an email within a day.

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

### Graduate a student

**Students waiting to graduate** on **Overview** lists the 20 who have waited longest. **Show all** opens the whole list.

1. Press the student's name and read the Student Report Card.
2. Approve the student's quiz in [Sensei grading on Learn](https://learn.wordpress.org/wp-admin/admin.php?page=sensei_grading).
3. Back on the card, press **Graduate** on the student's row.
4. Choose the **Graduation date** and press **Graduate the student**.

On that date the student gets the certificate email, with the mentor in copy.

**If it goes wrong:** The student has not finished? Press **Back to the track** on their card. No certificate code on the Student Report Card? A required answer or some hours are missing, or the track has no code yet.

### Invite students

A student needs the invitation to set a password.

1. Go to `WPCredits Program > Students > Accounts`.
2. For one student, press **Send invite** or **Resend invite** on their row.
3. For a whole institution, choose it in the list, press **Filter**, then use the button in the **Invitations** card. It leaves out anybody already invited.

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

**Students gone quiet** on **Watch** lists them. When **Daily list** in Settings is **On**, you also get an email on Mondays.

1. Start with **Your students**, who are at institutions assigned to you. To see somebody else's, choose an **Administrator** or a **Country** and press **Show**.
2. Write to the student or ask the mentor.
3. Then press **We've already talked**.

Each group shows its first 20 students. **Show all** opens the rest, and **Download as CSV** saves everyone as a spreadsheet file.

### Answer a student whose institution is not in the program

You get the email "New interest from a student".

1. Go to `WPCredits Program > Students > Interests`.
2. Write to the representative the student named. The site does not.
3. Press **Mark contacted**, and later **Close**.

Tell the student how it went, because the site sends them nothing more.

### Take a student off a group session

1. Open the Student Report Card and find the session.
2. Press **Take them off the session**.

The student gets an email that removes it from their calendar.
