# Talks in Claude access: a school's dates, next step and notes (design of 15 December 2026)

Status: approved by the product owner, 15 December 2026 ("Yes" to both parts, with email addresses and phone
numbers masked; then "Grant all the needed accesses, she's a trusted administrator like all the other
administrators", so the notes have no list of their own). It amends the Claude access design of 24 October 2026
(`docs/specs/2026-10-24-abilities-mcp-design.md`), sections 4.4, 5, 6 and 12, which said that no answer carries
notes or free text.

## 1. Why

A member of the program team asked (WordPress/WPCredits#329, 3 December, moved up on 15 December) for her AI to
read "the notes on each institution, which is where the dates and the plan are written", to plan student
onboarding for the schools assigned to her. Today `wpcpm/institution-summary` gives a school's stage, place,
agreement, members and students, and nothing of its talks.

Measured on the Docker copy of live (counts only): 355 talks notes on 295 schools and leads; 64 hold an email
address and 19 a phone number. The Talks card's own date fields are mostly empty (Follow up on on 93 of 363,
Next step on 76, First students begin on 1), so the dates are in the notes. Of the 26 schools assigned to the
person asking, 22 are institutions and 4 are leads; 34 of her 38 notes are on the institutions.

## 2. What changes

Points 1 to 6 in `wpcpm/institution-summary`, per match; point 7 is a new ability.

1. **The Talks card's fields, for every allowed account** (`talks`): whether the school is assigned to the account
   asking, to another account or to nobody (`you`, `another`, `nobody`: an account is never named); Next step
   (typed text, masked as section 4 says, cut at its own 200 characters); Follow up on, Last contact and First students begin (`Y-m-d` or
   null); Estimated students (a whole number or null); and how many talks notes the school has.
2. **The talks notes, for the same accounts** (`notes`): newest first, at most 10 a school, each with
   its date (UTC), who wrote it as a kind (`administrator` for a note added on the site, `import` for one brought
   from the earlier records; never a name), and its text with every email address replaced by `[email hidden]`
   and every phone number by `[phone hidden]`, then cleaned and cut at 1,500 characters. A school with more than
   10 says so.
3. **No list of its own.** Every account ticked under **Who may connect** gets the notes: the product owner
   trusts every Administrator alike (15 December 2026).
4. **The log** of a call that returned notes says how many went out.
5. **Typed text**: Next step and each note's text join the answer's list of fields typed by people.
6. **The sign-up form's answers** (`application`, added on the owner's "Yes add", 15 December 2026), per match of
   `wpcpm/institution-summary`: the answers the school gave on the institution form, in the form's order, each as
   the form's own question and the answer (a list of boxes joined with commas), masked as section 4 says and cut at
   1,500 characters; null when the record holds none. Asked: Department or faculty; how their internships work and
   the "Other" explanation; roughly how many students; the students' languages; why they are interested; anything
   else; their page about WordPress Credits. Never: the contact person, their email address and role, who signs
   the agreement and their title, and the privacy consent. These answers were typed by anyone who filled in the
   public form, so they are typed text as section 6 of the October design says.
7. **A new ability, `wpcpm/assigned-institutions` "Schools assigned to you"** (added the same day): every
   institution whose Talks card is assigned to the account asking, 25 a page (`page`, from 1), the follow-up
   soonest first and a school with none last, then by name; each row its record ID, name, test flag, stage,
   country, city, next step (masked), Follow up on, Last contact, First students begin, Estimated students, how
   many talks notes it has, the day of the newest, and its Institution Dashboard address. The answer gives the
   total, the page, the pages, and how many leads are assigned to the account (counted, not listed). Notes and
   the sign-up answers stay in `wpcpm/institution-summary`, asked by record ID.

## 3. What stays out

- Names. A note is kept as written apart from email addresses and phone numbers, so a contact's name written in
  a note reaches the AI provider of the account that reads it. This is the change the owner approved, for
  every account ticked under **Who may connect**.
- Leads: the ability finds institutions only, as today.
- Records marked SPAM (owner, 16 December 2026): neither **One institution** nor **Schools assigned to you** returns an
  institution whose stage, trimmed, is SPAM. The one such record on live held a person's name and an 18-digit number
  as its name and city, and was assigned on its Talks card. It stays on the site as before.
- Program details, the contact person and the contact's email of the Talks card.
- From the sign-up form: the contact person, their email address and role, the signer and their title.

## 4. Masking

Revised for round 9 on 15 December 2026. Three reviews with 512 invented notes in eight languages showed that
every exception lets part of a number through, and so does every list of allowed characters: a date set aside
inside a phone number (`+48 22 12-05-24`), a year trimmed off its end (`020 7946 2024`), a separator nobody
listed (`202 | 555 | 0199`, `+48&nbsp;600`, `tel:%2B1%20%28202%29`). So a run of digits is joined across
anything that is not a letter, and judged whole: it stays only when every part of it is a date, a time or a
year, or when it is below the digit threshold: 7 digits for a signed run and 8 for an unsigned run.
Over-masking is accepted; a visible phone or address is a defect except for the known limits below.

Order: the text is cleaned first (`WPCPM_Abilities::text()` with no limit: whitespace of every kind made one
space, control and invisible characters removed). Email addresses and number runs are then found on that same
text, each without seeing the other, and every span either finds is hidden; where an address and a hidden run
overlap, their union is hidden, as `[phone hidden] [email hidden]` in the order they start. Then extensions,
then the cut. Digits of any script count everywhere, their values read for the date and time rules.

- **Email addresses**, replaced whole by `[email hidden]`. The local part is letters, marks and digits of any
  script and ``. _ % + - = ? ' ` ! # $ & * / ^ { | } ~``, a comment in round brackets inside it, or a quoted
  string in straight or curly quote pairs (`"..."`, `“...”`, `„...”` or `„...“`), with `\"` or a doubled
  quote inside. The at sign may be `@`, `＠`, `%40`,
  `%2540`, a numeric character reference for it in decimal or hex with any leading zeros, `&commat;`, or `at`
  or `@` inside any pair of square, round, curly or angle brackets, with spaces inside or not, in any case. A
  dot in the domain may be `.`, `．`, `%2E`, `%252E`, a numeric reference for it, `&period;`, or `dot` or `.`
  inside such brackets. One space or `%20` may stand on either side of the at sign, one space before a dot in
  the domain, and one space after a dot in the domain before its first dot is complete
  (`admissions@example. ORG` from a wrapped line), but not after a domain that already has a dot
  (`dean@example.org. Then` keeps `Then`). The domain is labels of letters, marks, digits and hyphens of any
  script with at least one dot, or an IP address in brackets. Matched in place: nothing outside an address is
  rewritten.
- **Airtable record IDs** (`rec` and 14 letters or digits, standing alone) stay as written.
- **Number runs.** Digit groups (any script) form one run when joined by at most 8 units, where a unit is any
  one character that is not a letter, a digit or an at sign (`@`, `＠`), or a percent-encoded byte (`%2D`,
  `%C2`), or a character reference (`&nbsp;`, `&#160;`). Each plus alias below is an atomic unit, including
  `%252B`, so a plus never splits off and leaves its tail to be judged without its sign. Marks count as
  units, so `6️⃣0️⃣0️⃣` is one run. The run's parts are its pieces between units that are a space, a bracket, a comma (any script's) or a
  semicolon; other units join inside a part.
  - **Recognized parts**: a full date (day, month and year, day first, either order of day and month, a
    four-digit year or, day first only, a two-digit year; or year first with a four-digit year; month 1 to 12;
    day 1 to 31; the same separator in both places: `-`, `.`, `/`, any dash or the minus sign, or a dot and
    one space as in `15. 12. 2026` and `2026. 12. 5.`); a date with a day range (`15-20.12.2026`,
    `2026-12-15/20`); a month and year (`09.2026`, `2026-09`, any dash); a year 1900 to 2099; an academic year
    (`2026/27`, `2026-27`, any dash, the second year one after the first); a school year
    (`2025/2026`, `2025-2026`, a slash or any dash, the second year exactly one after the first,
    both years 1900 to 2099); a time with colons (`14:00`,
    `09:30:45`, fractions with a dot or comma, an offset `+02:00`, `+0200`, `−05:00` with any plus or minus,
    hour 0 to 24, minutes and seconds 0 to 59); a dotted time (`14.00`, `14.00.00`; a two-digit hour 0 to 24,
    minutes a multiple of 5, seconds `00`); an hour written `14h30`, `9h`, `10am` or `2pm` (the letters are part
    of it); and a chain of two or more parts of one kind joined by a dash, the minus sign or a slash that the
    parts do not use inside, chains of chains included (`2026-2027`, `15/12/26-20/01/27`, `14.00-15.30`,
    `2025/2026-2026/2027`, `09:00-10:30/14:00-15:30`). A part starting with a plus sign is never a date.
    A standalone plus is a sign part, even
    without digits of its own, and is never skipped when judging the run.
  - The run **stays** when it holds fewer than 7 digits if signed, or fewer than 8 if unsigned, all parts
    counted, or when it is unsigned and every part is recognized and either it is one part or at least one
    part holds a four-digit year or a time with colons. Otherwise it is hidden whole: replaced by `[phone hidden]`, the brackets, signs and encoded units inside it included. A
    letter next to a run does not protect it (`M48600100200x42` hides the number).
  - **Signs.** A run beginning with a plus in any supported form, or `00` followed by more digits,
    is a phone at 7 digits, in every numeral system the scanner reads. An unsigned run keeps the 8-digit
    threshold. Plus forms are `+`, `＋`, `﹢`, `⁺`, their decimal and hexadecimal character references
    (case insensitive, with leading zeros allowed), `&plus;`, `%2B`, `%252B`, `%EF%BC%8B`, `%EF%B9%A2`
    and `%E2%81%BA`, with percent encodings in either case. A plus stays attached to the run, including
    when it occurs between calendar parts.
    Spaces and every opening bracket that counts as a unit can stand before or after the plus without
    losing the sign: round, square, curly, angle, guillemet and Unicode opening brackets, including
    full-width forms. Literal, percent-encoded and character-reference forms count (`%7B%2B2033/2034`,
    `%2B%7B2033/2034`, `+%3C2033/2034`, `%2B%EF%BC%882033/2034`, `+&#40;2033/2034`).
    A sign part anywhere in the run prevents the calendar stay rule from passing.
  - **Whole-run decision.** A run that does not stay is hidden whole, including its signs and brackets.
    Calendar parts never divide it into smaller runs: `2026-12-15 600 100 200` and
    `2025/2026 600 100 200` both give `[phone hidden]`. A school year is only a recognized calendar
    part for this whole-run decision: `Cohort 2025/2026` stays.
- **Extensions.** Right after a hidden run, within 24 characters: optional units, at most two words of up to
  12 letters and marks each with an optional `.`, `:`, `=` or `-`, an optional `#`, then 1 to 7 digits, or a
  range or list of such numbers joined by `-`, `/` or `, `, and an optional closing bracket, are hidden with
  it (`ext. 12`, `x42`, `- ext. 12`, `nr wew. 12`, `ramal 42`, `ext #12`, `ext. 12-15`, `,123`, `;ext=1234567`,
  `(ext. 12)`). A date, colon time, academic year (`2026/27`) or consecutive school year (`2025/2026`,
  `2025-2026`, any dash) is never removed by this pass. No part of a chain or comma list of school
  years is removed, even when the general calendar parser can also read it as a chain of plain years
  (`Call 673284951 on 2033/2034-2034/2035` keeps the school years after hiding the phone).
  A number that continues as a date is protected, including the first component before a dot and space:
  `Call 673284951 on 24. 05. 2033` gives `Call [phone hidden] on 24. 05. 2033`.
  For example, `Call 600 100 200 on 2025/2026` gives `Call [phone hidden] on 2025/2026`.
  A word and a small count after a phone number are therefore hidden too.
- **Stay as written**: `Cohorts 2025 2026 2027`, `Cohorts 2025, 2026, 2027`, `Years 2025/26 2026/27`,
  `(2026-2027)`, year and date ranges with an en dash or the minus sign, `14.00 2026-2027`,
  `Slot 14:00-15:30`, `Call 12.01.2027 14:00 UTC`, `Rendez-vous 15/12/2026 14h30`, `10-12 students`,
  `Year 2026 30 students`, `100 000 PLN`, `1,200`, `v1.123.104`, `PHP 7.4.33`, `PL61`, `rec1234567890ABCD`, a
  date or time in Arabic, Bengali or Urdu digits.
- **Over-masking accepted**: a date, time or school year inside a run that also holds a phone or any
  part that is not a calendar part (`2026-12-15 30 students`, `14:00 600 100 200`,
  `2025/2026 600 100 200`); a year or school year next to a count (`2026-2027 100 students`);
  two dates with two-digit years or two dotted times side by side (`15.12.26 20.01.27`, `12.30 15.45`);
  a dotted time whose minutes are not a multiple of 5 next to other digits; a list or figure of 8 or more
  digits; a reference such as `MAPP-2026-0007`; a long version, IP address, ISBN or link number;
  a date written with no separators (`20261215`); the part of a link before an address in its query;
  and a word with a count right after a phone number.
- **Known limits, accepted**: an address spelled out in words (`name at example dot org`, `malpa`, `arroba`,
  `[a]`, `(la)`); the top-level domain after a wrapped line when the domain already had a dot
  (`dean@cs.example. org` shows `org`); an unsigned local number of 7 digits or fewer; a signed number of
  fewer than 7 digits; a number written so that every part reads as a date, a time or a year joined as a
  chain or next to a four-digit year (`01.02.20-03.04.20`,
  `2025 14.30`, `01.2025 02.2026`); a number divided by a `phone-context` parameter in a link.

  The following fifth-look limits are accepted too:

  - Digit groups joined by a symbol the calendar rule skips when every digit-bearing group reads as a
    calendar part: `Dial 2033 | 2034 tomorrow` stays as written (finding 1).
  - Nested comments inside an address, and quoted local parts combined with a comment or other local
    segments, can leave the whole address or a local fragment visible:
    `office(outer(inner)desk)@example.org` stays visible; `"intake desk"(office)@example.org` can leave
    `"intake desk"` before the hidden marker (finding 3).
  - Digits written in percent encoding are units, not decoded phone digits:
    `tel:%2B%36%38%33%34%37%32%38` stays visible. Numeric character references for digits can likewise
    remain visible, as in `+683 &#52;&#55;&#50;&#56;` (finding 5).

## 5. The author's calls

- In the existing ability, not a new one: the person asks about a school and gets its talks with it.
- Ten notes a school and 1,500 characters a note: the longest note on the copy is 1,463 characters and nine in
  ten are under 170.
- The people ceiling (40 an hour) does not count institution answers: five schools a call bound the names an
  answer can carry, and the ceilings of 120 an hour and 600 a day still hold.
- `you`, `another`, `nobody` rather than an account ID: the person asking needs "mine", not who else.
- The sign-up answers come from the newest application linked to the school's record (approval writes that
  link), trash left out, whatever the application's state field says: the link is what ties an application to
  the school, and an approval stopped after the link still holds the school's own answers.
- A call with no signed-in account lists no school: a school assigned to nobody holds 0.
- `page` given as a whole number in a string or as a float with no fraction (`"2"`, `2.0`) is that page;
  anything else is page 1. Schools with the same follow-up day and name keep one order on every PHP version:
  record ID A to Z.
- `leads_assigned` counts open leads only: a closed lead is not waiting on the person, and the description
  says "open leads".
