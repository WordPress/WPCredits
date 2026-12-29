# Help Center: design (14 December 2026)

## What and why

The owner, 14 Dec 2026: "Create a help center style matching the design of wordpresseducation.org. It should be a floating question mark icon that will be always on and visible for logged in user and expand to something similar from the screenshot, it should have the AI mentor build into it." The screenshot was the WordPress.com Help Center: a title bar with a menu and Close, a call-to-action card, Search guides, Recommended guides, More resources and a Get help button.

Asked who opens it most: "Students mostly, open the AI Mentor to all students." On the mockup (`help-center-student.html`, then `help-center-student-v2.html`): "make the cap a setting and go ahead, make the question mark icon bigger and more visible so it gets attention".

The point: a student who is stuck finds the answer from the page they are on, without hunting for the guide or pinging an Administrator: the guide sections that matter to them, a search over the guides, the AI Mentor, and the people to ask.

## Goals

1. A floating Help Center button on every front-end page for every signed-in account, big enough to be noticed.
2. A panel like the WordPress.com one, in the Education Directory's brand (`~/GitHub/DESIGN.md`).
3. The AI Mentor inside the panel, the same conversation as its view on the Student Report Card.
4. The AI Mentor open to every student, not only to a typed list of logins, with the site's daily cap made a setting.

## Non-goals

- wp-admin and signed-out visitors: no button there.
- The dashboards' side-menu Help group stays as it is.
- No new guide content beyond a short section about the Help Center itself.
- No second chat implementation.

## Anti-goals (failure even if it works)

- A button that covers page content or a control a person needs, on a phone above all.
- A panel AI Mentor that differs from the card's (two conversations, two message counts).
- A search that spends AI Mentor messages or calls the AI provider.
- Anything that makes people ping Administrators more.

## The owner's decisions

1. Built for students first; every signed-in account gets the panel.
2. The AI Mentor is open to every student (with a record, as today), not only to the listed accounts.
3. The site-wide daily cap (today the code's `SITE_TURNS`, 300) becomes a setting.
4. The button is bigger and calls for attention.
5. The mockup's design, as shown: closed, open, searching, the AI Mentor inside.

## Approaches considered

- **A. An Interactivity API block the plugin prints on every front-end page for signed-in accounts (picked).** One plugin release, every page whatever its template, and it follows the owner's rule of 6 Dec 2026: new front-end interactivity is built as Interactivity API blocks (`"interactivity": true`, a `viewScriptModule`, `data-wp-interactive`).
- **B. The same block placed in the theme's footer template part.** A theme release as well, and pages that do not use the footer part would miss it.
- **C. A plain JavaScript widget.** Against the 6 Dec rule.

For the AI Mentor inside the panel: the existing AI Mentor card (its server markup and `assets/js/tutor.js`) is reused, loaded the first time the panel's AI Mentor opens, rather than a second chat written in the Interactivity store. One conversation, one tested script, the same notice, sources, hand-off and day's count.

## The design

### The button

- 68px circle, Blueberry (`#3858e9`), no border or white ring (owner, 14 Dec 2026), the floating shadow (`0 4px 14px rgba(0,0,0,.07)`), a heavy question mark (36px). Bottom right, 20px from the edges. Round by the owner's ask; everything else keeps the site's square corners.
- The button pulses all the time while the panel is closed (owner, 14 Dec 2026): a Blueberry halo grows out from behind it and fades, on a loop, with the timing of the Student Report Card climb's current dot (2.4s, opacity .35 at scale 1 to 0 at scale 2.6). The halo sits behind the question mark and never catches a click. No pulse while the panel is open, under `prefers-reduced-motion`, or on the plain link shown before the store starts. Until the account opens the panel once, the label "Help and AI Mentor" shows beside the button; after the first open it shows only on hover and focus. "Opened once" is kept per account (user meta), so it holds across devices.
- Open, the button shows a chevron down and closes the panel. Its accessible name is "Help Center", with `aria-expanded` and `aria-controls`.
- For accounts that cannot use the AI Mentor, the label is "Help".

### The panel

400px wide, up to the window's height less the button, above the button, 4px corners, the floating shadow. Under 600px wide it fills the screen and the button hides while it is open. Escape and Close shut it and put focus back on the button; opening moves focus to the panel's title.

From the top:

1. **Title bar**: "Help Center", a More menu, Close. In the AI Mentor view: Back, "AI Mentor", More, Close. More holds "What the AI Mentor remembers about you" and the AI Mentor's full page (students), and the account's own guide.
2. **A card** with the next useful step. For a student with a mentor: "Book a call with your mentor", one line naming the mentor, and "Book a call" to the My mentor view. Nobody else gets a card in this release.
3. **Search the guides**: results as the person types (from two characters, after a short pause), from the guide index the AI Mentor reads (the guides, the FAQ and the handbook the account may read), never the AI provider. Each result: the section's heading, a line of its text with the words marked, and which guide; it opens that section. The last row hands the words to the AI Mentor ("Ask the AI Mentor about ...") for those who may use it, or to Need help? for the rest.
4. **Recommended guides**: five sections of the account's own guide (lists below), each found in the guide index by its own heading, wherever it stands in the guide; a heading the index no longer has is left out, and the suite checks each one against the guides as they are built.
5. **More resources**: the account's own guide, Program updates (students and mentors), Frequently asked questions, and the account's Slack channel (external), as `WPCPM_Handbook_Assistant::guides()` names them.
6. **Footer**: one primary button. "Ask the AI Mentor" for an account that may use it; "Ask about the program" (Need help?) for an account that may ask it; no footer otherwise.

Recommended sections, by the account's own guide:

| Guide | Sections |
|---|---|
| Student | Start here; Book a call with your mentor; Send your feedback forms; Take a place in a group session; Correct your details |
| Mentor | Start here; Set your availability; Cancel or move a call; Plan a group session; Read a student's report |
| Institution | Start here; Sign the Collaboration Agreement; Enroll students; See how a student is doing; Ask the program |
| Sponsor | Start here; Upload the signed agreement; Make an offer; See how your offers are used; Plan an event |
| Administrator | The first five top-level sections of the guide; with fewer than five, its next sections fill the list |

The account's own guide: Administrator for an account that manages the program, then Student, Mentor, Institution or Sponsor by role and by which guide pages the account may read.

### The AI Mentor inside

- Pressing "Ask the AI Mentor" opens the AI Mentor view in the panel. The first time on a page, the panel fetches the AI Mentor card for the signed-in account and mounts `tutor.js` on it. From then on it is the same card: its notice, the conversation of the last 90 days, Sources, the day's messages, "Send this to your mentor".
- On the page that already shows the AI Mentor card (the Student Report Card's AI Mentor view), the panel does not load a second one: the button scrolls to the page's card and puts focus in its box, and closes the panel.
- "Ask the AI Mentor about ..." from a search fills the box with the search words; the person sends it.

### The AI Mentor's access and cap (Settings, AI Mentor)

- **Who can use the AI Mentor** (new): "Every student" or "Only the accounts listed below". Default "Every student" (the owner's decision). Administrators use it as themselves either way, as today. A student still needs a record on the site, as today.
- **AI Mentor for these accounts** stays, used when the choice above is the list. Its hint changes to say so.
- **AI Mentor turns a day for all students together** (new): the most messages the AI Mentor answers in a day for every student together. Default 300 (today's constant), from 1 to 10,000. The filter `wpcpm_tutor_site_turns` still applies after it.
- Everything that today asks "is this account on the list" asks "is the AI Mentor open to this account" instead: the gate, the card's count line, the transcripts view, and the nightly run that deletes the AI Mentor notes of accounts it is no longer open to. With "Every student", a student keeps their notes for as long as they are a student.

## Constraints

- `~/GitHub/DESIGN.md`: Blueberry, the system font stack on operate surfaces, 2px controls, 4px panels, hairlines, the two shadows only, 16/14/13/12px type, AA contrast, a 2px Blueberry focus ring with a 2px offset.
- Words: plain hyphens only, never an em or en dash; sentence case; full product names (Student Report Card, Mentor Report Card); "Administrators"; never "program manager" in a string.
- Example data in mockups, tests and pictures only.
- PHP 7.4 and 8.4; WordPress coding standards; every string translatable in `wpcredits-program-manager`.
- The owner's data rule ("Site only"): the search runs on the site; the AI Mentor is unchanged and sends what it sends today.
- No build step in the plugin: the view script is a plain ES module importing `@wordpress/interactivity`.

## Left to the builder (the session's calls, open to the owner)

- Search: from two characters, 250 ms after typing stops, at most six results, a snippet of about 160 characters around the first match, and a limit of 120 searches a minute an account.
- Not printed on: wp-admin, the login page, feeds, embeds, REST and AJAX requests, the Customizer preview, a page that already placed the block.
- The card's mentor name and the My mentor link come from the Student Report Card's own helpers; with none to name, no card.
- "Opened once" is the user meta `wpcpm_help_seen`, set by a small REST call on the first open.
