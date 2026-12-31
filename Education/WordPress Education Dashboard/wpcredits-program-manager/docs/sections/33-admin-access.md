## Who can read what

Every post and page has a **Program access** box in the editor. **Who can read this?** sets the level.

{{image:admin-access-level|The access control sits with the post's own settings. Administrators can always read every level.}}

| Level | Who can read it |
| --- | --- |
| **Public** | Everyone. A post with no level is public |
| **Student level** | Students |
| **Mentor level** | Mentors |
| **Institution level** | Representatives and tutors |
| **Sponsor level** | A sponsor's accounts |
| **Students and mentors** | Both groups |
| **Administrators only** | Administrators |

- Administrators read every level, and an author always reads their own post.
- One level does not include another. A mentor cannot read a **Student level** page.
- A post by a sponsor is set to **Students and mentors**. You can change it.
- Anything that is not public is left out of lists, feeds and search.

Step by step: [[Make a post or a page readable by one group]].

### What an Administrator may do

Every account with the role **Administrator** in WordPress is an Administrator of the program. They can:

- open the Administrator Dashboard and decide what waits
- open the page of any student, mentor, institution or sponsor
- read every level
- change every setting

The site never invites an Administrator. To find, add or remove one, open `Users` in wp-admin and choose **Administrator** over the list.

### Program updates and announcements

An update is a post in the **Updates** category. Its level decides where it shows:

| Page | Levels it shows |
| --- | --- |
| Student Report Card | **Public**, **Student level**, **Students and mentors** |
| Mentor Report Card | **Public**, **Mentor level**, **Students and mentors** |
| Institution Dashboard | **Public**, **Institution level** |
| Sponsor Dashboard | **Public**, **Sponsor level** |
| Administrator Dashboard | **Public**, **Administrators only** and private posts |

Step by step: [[Publish a program update]].

### The details card on an institution's page

The card is under **Your institution**, on **Details**. Tutors do not see it.

| Part | Who changes it |
| --- | --- |
| **Contact and agreement** | Representatives and Administrators. It is saved at once |
| **Name and address** | Administrators. A representative sends a request, one at a time, and you approve it |
| Tracks | Administrators |
| Assigned Administrator | Administrators, on the school's Partnership card |

Step by step: [[Correct a school's details and its tracks]], [[Handle a school's request]].

### A student's card on an institution's page

Representatives and Administrators can correct a student's name, start date, end date and field of study. The change is saved at once. The end date can be up to a year after the start date. Tutors only read the card.

For anything else, see [[Change a student's mentor, track, dates, tutor or institution]].

### The For Administrators section of an institution's page

Only Administrators see this view. It has four pages: **Partnership**, **Notes**, **From the application**, which holds the school's answers, and **History**, which lists every change, the newest first.

Step by step: [[Change where a school's partnership stands]].

### A person's own language

Everybody can choose a language: they press the flag at the top of any page. For somebody who is signed in, the site's emails use it too. You can change only your own language, so ask the person to change theirs. Most of the Administrator Dashboard stays in English.

The list holds the languages in which at least 80 percent of the text is translated and approved on [translate.wordpress.org](https://translate.wordpress.org/projects/meta/credits/). Anybody with a WordPress.org account can suggest a translation there. A new language, or a corrected sentence, comes with the next release of the plugin.

### The views of an institution's page

| View | Representative | Tutor | Administrator |
| --- | --- | --- | --- |
| **Overview** | Yes | Yes | Yes |
| **Students** | Yes | Yes | Yes |
| **Enroll students** | Yes | No | Yes |
| **Semester reports** | Yes | Yes | Yes |
| **Your institution** | Yes | Yes | Yes |
| **Agreement** | Yes | Yes | Yes |
| **Events** | Yes | No | No |
| **For Administrators** | No | No | Yes |

- **Enroll students** shows only while **Let an institution enroll its students** is ticked in **Settings**.
- **Events** shows only while there is an event to join.
- Before you accept or record the school's agreement, its representatives see only **Overview**, **Agreement** and **Tools and resources**, without the links you added. Its tutors see no page.

Step by step: [[Open someone's page as they see it]].
