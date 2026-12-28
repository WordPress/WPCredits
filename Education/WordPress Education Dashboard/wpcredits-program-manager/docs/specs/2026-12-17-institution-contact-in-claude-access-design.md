# An institution's contact in Claude access

Status: approved by the product owner, 17 December 2026. His words on WordPress/WPCredits#329: "Allow it, what she
needs". The same day he chose the source: the Talks card's contact, else the sign-up form's. This amends the Claude
access design of 24 October 2026 and its talks amendment of 15 December 2026
(`2026-12-15-talks-in-claude-access-design.md`). Both list "the contact person and the contact's email of the Talks
card" and "from the sign-up form: the contact person, their email address" under what never leaves. Those two lines
change. The rest of both designs holds.

## Why

An Administrator does outreach to schools through Claude. Today the answer of "One institution"
(`wpcpm/institution-summary`) leaves out whom to write to, so each school costs a lookup on the site or in Airtable.
Airtable already shows Administrators this contact.

## What changes

1. **One new field per match: `contact`.** It is an object `{ "name", "email", "from" }`, or null when no source has one.
   - `name`: the contact person, cleaned (`WPCPM_Abilities::text()`), cut at 120 characters, not masked. Null when
     the source has no name.
   - `email`: the contact's address, not masked. Null when the source has none, or when what it has is not an email
     address (`is_email()` is false).
   - `from`: `talks` or `sign-up`, the source it came from.
2. **The source, whole, never mixed.**
   - First the Talks card: `WPCPM_Institution_Talks::facts()`'s `contact_person` and `contact_email` (for a school,
     the institution record's contact; for a lead, the lead's). The card is the source when it yields something:
     a name, or an address `is_email()` accepts.
   - Else the sign-up form, by the same test: the `Contact Person` and `Contact Email` fields of the same
     application `application_of()` reads (the newest linked one, trash left out).
   - Else null. So `{ name: null, email: null }` never goes out (the controller's call, 17 December, on the
     builder's question: a card holding only a rejected address has nothing to give, and falls through).
   - A name from one source is never paired with an address from the other.
3. **Still never leaves:** the contact's role (`contact_role`), the signer and their title, the person who accepted
   the agreement, and the accounts that act for the school (still counted, never named). Talks notes, next steps
   and sign-up answers stay masked as before. Email addresses and phone numbers written in any typed text are still
   hidden. Only this one field is given as it stands.
4. **Who gets it:** every account ticked under **Who may connect**, like the rest of the answer. There is no list of
   its own.
5. **Typed text:** `matches[].contact.name` and `matches[].contact.email` join the answer's list of fields typed by
   people (`WPCPM_Abilities::TYPED`).
6. **The log:** each answered call's row also records how many contacts went out, across all matches, as it counts
   the notes. It never records the contact itself, as it never records the answer.
7. **Words that change:** the docblocks above `WPCPM_Ability_Answers` and `institutions()`, the ability's description
   in `WPCPM_Abilities` ("without its contact or signer"), its output schema, the "Claude access (MCP)" part of the
   Administrator guide, and the log's meta row in the operations section (how many contacts went out).

## Approaches

- **The Talks card, else the sign-up form (chosen).** The card is the contact Administrators keep current. A school
  that signed up and has no card contact still has a contact through its form.
- The Talks card only: simpler, but a school whose card has no contact gives nothing, though its form named someone.
- Both side by side: more for Claude to choose between, and two names for one school invite the wrong one.

## Not in scope

The contact's phone, the help desk link's owner, other abilities (`wpcpm/assigned-institutions` stays as it is), and
any change to masking.
