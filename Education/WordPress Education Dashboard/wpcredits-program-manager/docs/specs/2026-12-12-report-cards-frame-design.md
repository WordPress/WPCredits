# The Mentor Report Card and the Student Report Card in the frame (design, 12 December 2026)

Plugin: WPCredits Program Manager, built on release 2 of the students' and mentors' move (`feature/people-r2` at
`1392fbc8`), with WPCredits theme 1.32.31. Branch `feature/report-cards-frame` in both repositories.

## 1. Why

The owner, 12 December 2026: "On the local docker copy I want the Student Report Card and Mentor Report Card be also
switched to the new layout like all the other report cards". The Administrator, Sponsor and Institution Dashboards
are in the frame (side menu, a view per item; 1.123.69, 1.123.78, 1.123.96). The two Report Cards are the last
dashboards outside it, as the frame's design of 10 November 2026 ordered.

The proposal of 19 November 2026 ("The Mentor Report Card and the Student Report Card in the frame", the owner's
artifact) measured both cards and proposed their views. Today the Mentor Report Card is 3,268px tall at 1280 as it
loads (6,212px on a phone), with the students starting about 1,690px down; the Student Report Card is 3,612px
(7,229px on a phone), with the report form about 1,190px down. Its fourteen questions are answered as recommended
(section 3). Nothing reaches the live site from this branch without its own yes.

## 2. Decisions the owner already made, kept here

1. Full width with a side menu, on the right in a right-to-left language.
2. A view per menu item, each with its own address (`?wpcpm_view=`); the page with no argument is the Overview, so
   every link that exists today still lands; every link to a card goes to the view that holds it; old anchors keep
   working.
3. One name per page: the head's H1 only, no back links; the menu is the way back.
4. What waits is a status tag in words on a plain card, never a colored edge. One box per card row. "Waiting for
   you" holds only what the reader can finish; the rest is "Good to know".
5. The Ask box goes down the side menu, under Help. Each card's own guide (Mentor guide, Student guide) moves into
   its frame. Program updates open in the frame.
6. The shared parts as approved on 13 November 2026, with the bar rule of 12 December (the search under the filter,
   at the start of its line). Under 800px of main area every part takes its phone form. Nothing is wider than its
   card at any width. Dates whole. A long unbroken word in a name breaks (`WPCPM_UI::breakable()`).
7. Dashboards look alike: the same parts, rhythm and words as the Institution Dashboard. Rhythm 14 / 16 / 24px,
   nothing under 12px, corners 2px, flat.
8. Secondary controls stay subtle: one small control, no Save button.
9. One field to type and pick. "Administrators", full product names ("Mentor Report Card", "Student Report Card"),
   the Education Directory, no em or en dashes.
10. No wp-admin screen, no setting, no restyle of wp-admin. Nothing links to Airtable.
11. Every other surface prints and looks exactly as before (the three dashboards in the frame, wp-admin, emails,
    the guides of the other dashboards).
12. Behavior does not change: same forms, handlers, messages, permissions, data. Words change only where a part
    needs a label a screen lacks; each is listed in the plan.
13. Every card on a view is drawn open; the disclosures inside a card keep their own state.

## 3. The owner's answers to the proposal's fourteen questions (as recommended, 12 December 2026)

1. Mentor: **Availability is a view of its own**, not inside Calls.
2. Mentor: the Overview shows **calls in the next 7 days**.
3. Mentor: **"Ending soon" is Good to know**, not a row that waits.
4. Mentor: the head's one primary action is **"Add a note"**.
5. An Administrator opening the Mentor Report Card with no mentor chosen gets **a "Choose a mentor" state**, as the
   Institution Dashboard does, in place of the first mentor A to Z.
6. Student: **the checklist ("Your first weeks") is inside the Overview** while it applies.
7. Student: **the mentor's card and the calls are one view, My mentor.**
8. Student: **"hours not logged" is Good to know**, not a row that waits.
9. Student: the head's primary action is **"Open your course"**.
10. An Administrator viewing a student's report form: **editable as today.**
11. **The language picker goes to the account menu** (the frame's photo menu in the top bar).
12. **The students' saved module order is dropped**, as the Institution Dashboard's was (the Move up and Move down
    arrows go).
13. **The My students view prints as today**: the whole list; the frame gets the print rules it needs.
14. **One release per card, the Mentor Report Card first.** For the Docker copy both are built now on one branch,
    the Mentor Report Card's tasks first in each stage; how they are released is a later yes.

**Controller's ruling (the owner's to overrule):** the Student Report Card gets the same "Choose a student" state
for an Administrator with no student chosen, on answer 5's reason (the dashboards look alike).

## 4. The views

### Mentor Report Card

| Menu item | View | What it holds |
|---|---|---|
| Overview | (none) | The head, the figures, Waiting for you, Good to know |
| My students | `students` | Search and triage, Currently mentoring, Past students |
| Calls | `calls` | Upcoming calls, group sessions and their planner |
| Availability | `availability` | The availability editor |
| Events | `events` | Sponsor events, while one is listed |
| Tools from our sponsors | `tools` | The offers, while any is listed |

Then Program updates and Help (the Mentor guide, Slack, the Ask box).

- **Waiting for you:** each student who needs a call (no note at all, or none in 30 days: today's triage rule,
  moved from the script to the server, so the script and the server answer alike); each quiet student, with
  "We've already talked"; availability not published while the mentor has students.
- **Good to know:** calls in the next 7 days; students ending within 60 days; group sessions coming up; an event or
  a tool newly offered.
- **An Administrator viewing:** no Events and no Tools from our sponsors (the mentor's own); the head names the
  mentor and never says "you"; with no mentor chosen, "Choose a mentor".

### Student Report Card

| Menu item | View | What it holds |
|---|---|---|
| Overview | (none) | The head, Waiting for you, Good to know; "Your first weeks" while it applies |
| My programs | `program` | My profile (with Earlier tracks in site mode), My course or My hours |
| Report form | `report` | The report form and the feedback forms |
| My mentor | `mentor` | The mentor's card, then My mentor call: calendar, booking, sessions |
| Events | `events` | Sponsor events, while one is listed |
| Tools from our sponsors | `tools` | The offers |

Then Program updates and Help (the Student guide, Start here, Slack, the Ask box). The AI Mentor card, today a
module, keeps its own place while it prints for the reader; the plan names the view.

- **Waiting for you:** each checklist item still to do; a feedback form unlocked and not sent; the report form not
  started; "Book your first call" (a mentor, an open slot, nothing booked); the quiet notice.
- **Good to know:** the next booked call; a session the student is on; no mentor yet; a new event or tool; hours
  not logged.
- **An Administrator viewing:** no Events and no Tools from our sponsors; the report form editable as today; every
  save brings the Administrator back to the same student's card and the view that shows its message.

## 5. Stages

- **Stage A:** the frame and the routing for both cards, the theme naming both pages (and their guides and
  updates), the Overview with its rows, every way back, old anchors, with today's markup inside each view. The
  surface `report-cards` stays off. It ends on the Docker copy and in Gate A, pictures for the owner.
- **Stage B:** every view on the shared parts, then `report-cards` turns on. It ends in Gate B, pictures.
- **Then** the guides say what the screens show, the picture scenes, the version and a review of the whole branch.

## 6. Risks the proposal named

- The triage script reads today's markup and holds the "needs a call" rule; the Overview needs the same rule on
  the server, with one source for both.
- Every save returns to a fixed anchor on the bare page; each must name the view that shows its message, and old
  addresses in emails and wp-admin tables must keep working.
- About 150 to 250 checks across thirteen suites pin today's markup and will move.
