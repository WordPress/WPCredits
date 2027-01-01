// Every screen and open state the UI rig photographs (snap.mjs) and measures (measure.mjs), and the steps that
// put a page in that state. Nothing here starts a browser or talks to a site: the steps are handed a page.
//
// A scene is { area, screen, state, path, login?, act?, press?, card?, panelOf?, note?, viewportOnly?, tablet? }.
// Its file is <area>-<screen>-<state>-<width>.png. A path or login may hold a token, {DESIGN_RECORD},
// {DESIGN_LOGIN} or {UNIVERSITY_LOGIN}, which snap.mjs and measure.mjs fill from seed.mjs's lookups(); so are
// {DESIGN_TUTOR_LOGIN} (the invented tutor's account), {DESIGN_STUDENT} (a student's user ID at that school) and
// {INSTITUTION_UPDATES_PATH} (the newest update institutions read) and {INSTITUTION_UPDATES_VIEWING_PATH} (the same
// address with the design school named, for an Administrator). A scene whose token the copy cannot fill is skipped.
//   act    { open: scope }        press every closed fold inside the scope, outermost first
//          { openCard: '#id' }    the card with that anchor must be on the page; it and every fold in it open
//          { openFirst: scope }   the first closed fold inside the scope opens
//          { openFold: { text, scope } } the fold whose head reads text opens (the closed folds around it first)
//          { pick: selector }     the second entry of a Viewing as list is picked (then `open` may follow)
//          { refuse: { form, fill, noValidate? } } Gate B: the form is filled and posted, to be refused, and the page it lands on is the
//                                 picture; a fill entry is [selector, value] or [selector, value, how], how 'text' (a number box retyped as
//                                 text, as a hand-made post is) or 'set' (the control's value set whatever its list holds), the folds around
//                                 each box opened first; noValidate sends the form past the browser's own checks, so the server's refusal is
//                                 photographed (a refused form keeps its typing for the one drawing that follows, so the scene
//                                 posts again at each width); only a scene whose expect names the problem under a box posts
//          { choose: { input, name, mimeType, text } } Gate B: a file is chosen in the file box, nothing posted
//   gateB, who                    Gate B's state (GATE_B_STATES) and the reader who sees it (GATE_B_READERS)
//   noScript true                 taken in a browser context with JavaScript off (snap.mjs, measure.mjs)
//   expect.texts [[sel, words]]   Gate B: each element must hold those words
//   press  { scope, text, nth? }  the opener whose words match the pattern text is pressed and must say it opened
//                                 (aria-expanded="true", or its fold open); a button that is not an opener is
//                                 never pressed, so nothing is ever posted
//   tablet true                   also taken at 768 (release 2's wp-admin tabs only)
//   widths [w, ...]               also taken at these widths, whatever --sizes says
//   onlyWidths [w, ...]           taken at these widths and no other
//   planner true                  1.123.99's planner scenes, at the Institution Dashboard's seventeen widths
//   folded true                   the dashboard frame's menu folded, as Collapse menu leaves it: the frame's
//                                 own stored state (localStorage wpcpm-frame-folded = 1), set before the page loads
//   firstPx n                     with viewportOnly: the first n px of the page instead of one screen
//   panelBuild 'after'            a scene only the new build can show (listed as "after only")
//   reader, view                  the Institution Dashboard's scenes: who looks (representative, representative-agreement-in-review,
//                                 tutor, admin-viewing-school, admin-no-school) and which view (INSTITUTION_VIEWS)
//   expect { address?, selector?, selectors?, wait? }  what must be true once the page has loaded (checkExpect()), for a
//                                 scene reached by an old address or a view the reader may not open: `address` is a text the address bar must hold (only a hash the script
//                                 moves changes it; the snapper waits up to 10 seconds for it when `wait` is true),
//                                 `selector` an element that must exist, `selectors` a list of which every one must
//                                 (a view read from the address is proved by the frame's current menu item and the view's card). A scene whose expect fails is reported, never saved as a picture.

import { createHash } from 'node:crypto';
import { LONGWORD, LONG_STUDENT, LONG_TUTOR, LONG_MENTOR, LONG_CARD_STUDENT } from './seed.mjs';

export const SIZES = [{ width: 1280, height: 800, scale: 1 }, { width: 390, height: 844, scale: 2 }, { width: 768, height: 1024, scale: 1 }];

export const REPORT_CARD_WIDTHS = [390, 601, 700, 716, 768, 782, 783, 880, 900, 927, 928, 1000, 1015, 1024, 1110, 1200, 1280];
export const MENTOR_VIEWS = ['overview', 'students', 'calls', 'availability', 'events', 'tools'];
export const STUDENT_VIEWS = ['overview', 'program', 'report', 'mentor', 'ai-mentor', 'events', 'tools'];

/**
 * Why a loaded page fails its scene's `expect`, or '' when it holds: `facts` is what the page answered, { address, found }
 * (the address bar's text, and each selector asked for with whether it exists). Names the address missing and every
 * selector missing.
 */
export function expectProblem(expect, facts = {}) {
  if (!expect) return '';
  const why = [];
  if (expect.address && !String(facts.address || '').includes(expect.address)) why.push(`the address does not hold ${expect.address} (it is ${facts.address || 'nothing'})`);
  const wanted = [...(expect.selector ? [expect.selector] : []), ...(expect.selectors || [])];
  const missing = wanted.filter(sel => !(facts.found || {})[sel]);
  if (missing.length) why.push(`missing: ${missing.join(', ')}`);
  // Gate B: what must NOT be drawn for this reader (`absent`, a list of selectors).
  const present = (expect.absent || []).filter(sel => (facts.found || {})[sel]);
  if (present.length) why.push(`drawn, and must not be: ${present.join(', ')}`);
  // Gate B: words an element must hold (`texts`, each [selector, words]), read from the element's text as the reader sees it.
  for (const [sel, words] of expect.texts || []) {
    const text = (facts.texts || {})[sel];
    if (typeof text !== 'string') why.push(`no ${sel}`);
    // Read as the reader sees it, so a tag the sheet sets in capitals ("ACCEPTED") holds its words ("Accepted").
    else if (!text.replace(/\s+/g, ' ').toLowerCase().includes(String(words).toLowerCase())) why.push(`without "${words}" in ${sel}`);
  }
  return why.join('; ');
}

/**
 * The scene's `expect` read from a loaded page: with `wait`, the address is waited for (up to `waitMs`, 10 seconds); then
 * every selector is looked for. Answers expectProblem()'s words, '' when the page holds what the scene expects.
 */
export async function checkExpect(page, scene, waitMs = 10000) {
  const e = scene.expect;
  if (!e) return '';
  if (e.address && e.wait) {
    const until = Date.now() + waitMs;
    while (!page.url().includes(e.address) && Date.now() < until) await page.waitForTimeout(200);
  }
  const wanted = [...(e.selector ? [e.selector] : []), ...(e.selectors || []), ...(e.absent || [])];
  const found = await page.evaluate(list => Object.fromEntries(list.map(sel => [sel, !!document.querySelector(sel)])), wanted);
  const texts = await page.evaluate(list => Object.fromEntries(list.map(sel => { const el = document.querySelector(sel); return [sel, el ? el.innerText || el.textContent || '' : null]; })), (e.texts || []).map(t => t[0]));
  return expectProblem(e, { address: page.url(), found, texts });
}

/** The size taken at a width: one of SIZES, or that width at 900 tall, scale 1 (2 under 600). */
export function sizeOf(width) {
  const w = Number(width);
  if (!Number.isInteger(w) || w < 320 || w > 2560) throw new Error(`not a width: ${width}`);
  return SIZES.find(s => s.width === w) || { width: w, height: 900, scale: w < 600 ? 2 : 1 };
}

/** Every width a run takes: the --sizes list (1280,390 when it is not given) and every scene's own widths. */
export function widthsOf(list, sizesArg) {
  const base = String(sizesArg || '1280,390').split(',').filter(Boolean).map(Number);
  const extra = list.flatMap(s => [...(s.widths || []), ...(s.onlyWidths || [])]);
  return { base, all: [...new Set([...base, ...extra])] };
}

// The two views whose widest tables stack by the width of the dashboard's main area (a container query at
// 880px, parts.css), taken at the widths around it, and at 1110 and 1200 again with the menu folded.
export const STACK_WIDTHS = [700, 783, 1000, 1015, 1110, 1200];
export const FOLDED_WIDTHS = [1110, 1200];
export const SPONSOR_AGREEMENT_WIDTHS = [601, 782, 1015];
// Gate 4: the widths between the phone and the desktop, where the card heads change their form by the main
// area's width (a container query at 800px, parts.css): the Overview as it loads, all open and with Institution
// applications open, Students gone quiet and The program as they load and all open, the menu as the frame draws it there.
export const MID_WIDTHS = [601, 700, 768, 782, 783, 900, 927, 928, 1000, 1024];
// The Events card at 1015 too: an item header whose call link is too long for one line; gate 7: at 601, 768, 928
// and 1024 as well, where its head takes its two forms with no event waiting.
export const EVENTS_WIDTHS = [601, 768, 928, 1015, 1024];
// Gate 7 (round 7b): the card Students waiting to graduate (a table from 880px of main area, stacked below) at every
// width the rig takes.
export const GRADUATION_WIDTHS = [601, 700, 716, 768, 782, 783, 880, 900, 927, 928, 1000, 1015, 1024, 1110, 1200];
// Gate 5: the two reports cards (wide fixed tables, the semester reports stacked below 936px of main area) and
// the Requests card (its Recently closed list in the narrow form) at the widths of the narrow form.
export const REPORTS_WIDTHS = [601, 768, 1015];
export const REQUESTS_WIDTHS = [601, 768];
// Gate 6: Students gone quiet, and Settings' Site checks with its Scheduled tasks and health, also at 716 (682px of
// main area, where their tables take four pairs a line) and 880 (their last stacked width).
export const LIST_WIDTHS = [716, 880];
// The Institution Dashboard in the dashboards' frame (the frame's design, sections 3 and 7): every view of every kind of
// reader at the seventeen widths where its menu, its head and its tables change form (the in-between widths and the
// stacking widths, with the phone and the desktop).
export const INSTITUTION_WIDTHS = [390, 601, 700, 716, 768, 782, 783, 880, 900, 927, 928, 1000, 1015, 1024, 1110, 1200, 1280];
// Gate B's no-script pass: the phone, the tablet and the desktop.
export const NOSCRIPT_WIDTHS = [390, 768, 1280];
export const INSTITUTION_VIEWS = ['overview', 'students', 'enroll', 'reports', 'institution', 'agreement', 'events', 'administrators'];
// Each reader, the account it signs in as (none: the rig's own Administrator) and the views it has, as
// WPCPM_Institutions_Dashboard::views_for() answers for it: a locked school (its agreement not settled) only the
// Overview and the Agreement; a tutor no Enroll students (ACT_ADD_STUDENT) and no Events (a school's own representatives');
// an Administrator For Administrators and no Events (it belongs to no school).
export const INSTITUTION_READERS = {
  'representative': { login: '{DESIGN_LOGIN}', views: ['overview', 'students', 'enroll', 'reports', 'institution', 'agreement', 'events'] },
  'representative-agreement-in-review': { login: '{UNIVERSITY_LOGIN}', views: ['overview', 'agreement'] },
  'tutor': { login: '{DESIGN_TUTOR_LOGIN}', views: ['overview', 'students', 'reports', 'institution', 'agreement'] },
  'admin-viewing-school': { login: '', views: ['overview', 'students', 'enroll', 'reports', 'institution', 'agreement', 'administrators'] },
  // A locked school with no agreement at all (approved, nothing generated or uploaded): the Overview and the Agreement.
  'representative-no-agreement': { login: '{NOAGREEMENT_LOGIN}', views: ['overview', 'agreement'] },
};
// The pages of a view beyond its first (1.123.145, short pages; WPCPM_Institutions_Dashboard::VIEW_PAGES), for the readers
// who have them: a tutor's Your institution is People alone, with no row of links.
export const INSTITUTION_PAGES = { institution: ['people'], administrators: ['notes', 'application', 'history'] };
/** The selector of the current link of a view's row of pages. */
export function currentPage(page) {
  return `nav.wpcpm-ui-pages a[aria-current="page"][href*="wpcpm_page=${page}"]`;
}
/** The selector of the frame's current menu item for a view (the Overview's link names no view). */
export function currentItem(view) {
  return view === 'overview' ? 'a.wpcpm-frame__item.is-current[aria-current="page"]:not([href*="wpcpm_view="])' : `a.wpcpm-frame__item.is-current[aria-current="page"][href*="wpcpm_view=${view}"]`;
}
const INSTITUTION_PAGE = '/institution-dashboard/';
/** A view's address on the Institution Dashboard, and one of its pages; an Administrator's carries the school. */
function institutionPath(view, school = false, page = '') {
  const q = [];
  if (view !== 'overview') q.push(`wpcpm_view=${view}`);
  if (page) q.push(`wpcpm_page=${page}`);
  if (school) q.push('wpcpm_institution_view={DESIGN_RECORD}');
  return INSTITUTION_PAGE + (q.length ? '?' + q.join('&') : '');
}
const mid = (more = []) => ({ widths: [...new Set([...more, ...MID_WIDTHS])].sort((a, b) => a - b) });

// Gate B (the Institution Dashboard on the shared parts): every open state of the gate's list, by its key, with the view it
// is drawn on. The readers beyond B2's are the representatives of the schools the seed leaves in each agreement state and
// the long-word school, and an Administrator viewing each; a reader signs in as its account or names its school.
export const GATE_B_STATES = {
  'student-drew': 'students', 'student-sky': 'students', 'student-card': 'students', 'student-card-invited': 'students',
  'student-report-card': 'students', 'student-correct': 'students',
  'details-correct-now': 'institution', 'details-ask-checked': 'institution', 'details-correct-checked': 'institution', 'details-tracks': 'institution', 'details-assignment': 'institution',
  'reports-index': 'reports', 'reports-read': 'reports', 'reports-editor': 'reports', 'reports-section': 'reports', 'reports-prints': 'reports', 'report-revisions': 'reports',
  'invite-refused': 'institution', 'tutor-add-refused': 'institution', 'details-refused': 'institution', 'student-correct-refused': 'students',
  'agreement-none': 'agreement', 'agreement-generated': 'agreement', 'agreement-submitted': 'agreement', 'agreement-returned': 'agreement',
  'agreement-revoked': 'agreement', 'agreement-accepted': 'agreement', 'agreement-newer-copy': 'agreement',
  'enroll-check-13': 'enroll', 'enroll-list': 'enroll', 'enroll-file-chosen': 'enroll', 'agreement-file-chosen': 'agreement',
  'viewing-as': 'overview', 'long-words-overview': 'overview', 'long-words-students': 'students', 'long-words-institution': 'institution',
  'overview-contact': 'overview', 'overview-good-to-know': 'overview',
  // 1.123.98: the narrowed lists See them opens, a student's card opened from one, and the people card reading "0 people".
  'only-no-sign-in': 'students', 'only-finishing': 'students', 'only-ended-open': 'students', 'only-pending-graduation': 'students',
  'only-no-sign-in-student-card': 'students', 'people-0': 'institution',
  // 1.123.99, S1: the people card of a school whose contact's account was removed from it.
  'people-removed-contact': 'institution',
};
// Each reader of a Gate B scene: the account it signs in as, or the school an Administrator names.
export const GATE_B_READERS = {
  'representative': { login: '{DESIGN_LOGIN}' }, 'tutor': { login: '{DESIGN_TUTOR_LOGIN}' }, 'admin-viewing-school': { school: '{DESIGN_RECORD}' },
  'representative-no-agreement': { login: '{NOAGREEMENT_LOGIN}' }, 'admin-viewing-no-agreement': { school: '{NOAGREEMENT_RECORD}' },
  'representative-generated': { login: '{GENERATED_LOGIN}' }, 'admin-viewing-generated': { school: '{GENERATED_RECORD}' },
  'representative-agreement-in-review': { login: '{UNIVERSITY_LOGIN}' }, 'admin-viewing-in-review': { school: '{UNIVERSITY_RECORD}' },
  'representative-returned': { login: '{RETURNED_LOGIN}' }, 'admin-viewing-returned': { school: '{RETURNED_RECORD}' },
  'representative-revoked': { login: '{REVOKED_LOGIN}' }, 'admin-viewing-revoked': { school: '{REVOKED_RECORD}' },
  'representative-newer-copy': { login: '{INSTITUTE_LOGIN}' }, 'admin-viewing-newer-copy': { school: '{INSTITUTE_RECORD}' },
  'representative-long-words': { login: '{LONG_LOGIN}' }, 'admin-viewing-long-words': { school: '{LONG_RECORD}' },
  // 1.123.98: the settled school whose only person is its contact, with no account (seed.mjs, PEOPLE0): an Administrator alone can look.
  'admin-viewing-people0': { school: '{PEOPLE_ZERO_RECORD}' },
  // 1.123.99, S1: the settled school whose contact's account was removed (seed.mjs, REMOVED_CONTACT).
  'admin-viewing-removed-contact': { school: '{REMOVED_CONTACT_RECORD}' },
};
// The B2 scenes that are a Gate B state already, by reader and view: each reader's report index. (The agreement states and
// the compact Viewing as are scenes of their own, each expecting its own words or control, fix round 1.)
const B2_STATES = {
  'representative reports': 'reports-index', 'tutor reports': 'reports-index', 'admin-viewing-school reports': 'reports-index',
};
// 1.123.98: the narrowed lists' keys (WPCPM_Institutions_Dashboard::ONLY_KEYS) and the words each list's sentence begins
// with after its count (only_title(), class-wpcpm-institutions-dashboard.php), as the plural reads.
export const ONLY_KEYS = ['no-sign-in', 'finishing', 'ended-open', 'pending-graduation'];
export const ONLY_WORDS = { 'no-sign-in': 'students have not signed in yet', finishing: 'students finish within 30 days', 'ended-open': 'placements ended and are still open', 'pending-graduation': 'students are waiting to graduate' };
/** A Gate B scene's address: the view (none for the Overview), its own arguments, then the school an Administrator names. */
function gatePath(view, reader, args = {}) {
  const q = [];
  if (view !== 'overview') q.push(`wpcpm_view=${view}`);
  for (const [k, v] of Object.entries(args)) q.push(`${k}=${v}`);
  const school = (GATE_B_READERS[reader] || {}).school;
  if (school) q.push(`wpcpm_institution_view=${school}`);
  return '/institution-dashboard/' + (q.length ? '?' + q.join('&') : '');
}
// The design school's two students with accounts (states.php's accounts): Drew Example signed in, Sky Example invited.
const STUDENT = { wpcpm_institution_student: '{DESIGN_STUDENT}' };
// A small list for the file box: chosen, never posted.
const CSV = { name: 'students-example.csv', mimeType: 'text/csv', text: 'name,email\nAsh Example,ash.example@example.org\n' };
const PDF = { name: 'agreement-example.pdf', mimeType: 'application/pdf', text: '%PDF-1.4\n%%EOF\n' };
const R3 = ['representative', 'tutor', 'admin-viewing-school'];
const RA = ['representative', 'admin-viewing-school'];
const both = s => ['representative-' + s, 'admin-viewing-' + s];
// Each agreement state's readers, and the words that prove it: the tag (WPCPM_UI::tag(), class-wpcpm-ui.php:242-244) and the
// sentence after it, as class-wpcpm-institution-panel.php prints them (none :935; generated :1528; submitted :2407; returned
// :2414 and :1550; revoked :2414 and :1553; accepted :2707-2709; a newer copy :2664). Each is [element, words it holds].
const AGREEMENT_STATES = {
  'agreement-none': { readers: both('no-agreement'), words: [['#wpcpm-agreement', 'The program has no Collaboration Agreement recorded for your institution.']] },
  'agreement-generated': { readers: both('generated'), words: [['#wpcpm-agreement', "You generated the program's agreement on"], ['#wpcpm-agreement', 'It is not signed and uploaded yet.']] },
  'agreement-submitted': { readers: ['representative-agreement-in-review', 'admin-viewing-in-review'], words: [['#wpcpm-agreement .wpcpm-status--amber', 'Waiting for review']] },
  'agreement-returned': { readers: both('returned'), words: [['#wpcpm-agreement .wpcpm-status--red', 'Returned'], ['#wpcpm-agreement', 'An Administrator returned your agreement, with this note:']] },
  'agreement-revoked': { readers: both('revoked'), words: [['#wpcpm-agreement .wpcpm-status--red', 'Revoked'], ['#wpcpm-agreement', "The program revoked this institution's agreement."]] },
  'agreement-accepted': { readers: RA, words: [['#wpcpm-agreement .wpcpm-status--green', 'Accepted']] },
  'agreement-newer-copy': { readers: both('newer-copy'), words: [['#wpcpm-agreement .wpcpm-status--green', 'Accepted'], ['#wpcpm-agreement', 'A newer signed agreement is waiting for review.']] },
};
// The compact Viewing as: the head's first row (WPCPM_UI::head_row(), class-wpcpm-ui.php:1493), its GET form
// (viewing_open(), :1503) and the select by the name the switcher posts (WPCPM_Institution_Roster::ARG_VIEW,
// class-wpcpm-institutions-dashboard.php:2326); with no script, its Show (viewing_show(), :1517).
export const VIEWING = '.wpcpm-head .wpcpm-ui-head-row form.wpcpm-ui-viewing select[name="wpcpm_institution_view"]';
const VIEWING_SHOW = '.wpcpm-head form.wpcpm-ui-viewing .wpcpm-ui-viewing__show button';
// The Overview's head beside the school's site icon (1.123.97; seed.mjs, ICONS; render_head(),
// class-wpcpm-institutions-dashboard.php): the design school's icon loads and is the first of the head's two children;
// the long-word school's does not load and takes itself off the page, so the copy is the only child of a head that
// keeps the logo's class. An icon that did not load is never there, so the first also says the picture was answered.
export const SITE_ICON = '.wpcpm-institution > .wpcpm-head.wpcpm-head--logo > img.wpcpm-institution__icon:first-child';
export const SITE_ICON_GONE = '.wpcpm-institution > .wpcpm-head.wpcpm-head--logo > .wpcpm-head__copy:only-child';
// The long words, the seed's own (seed.mjs), each found on the page as the reader reads it.
const word40 = v => String(v || '').split(/\s+/).find(w => w.length === 40) || '';
// The refusals: each its form, the boxes it types with a value its handler refuses, and exactly the problem under that box
// (WPCPM_Form_Errors::problem(), class-wpcpm-form-errors.php:236, the box's id and `-problem`) and the box marked invalid (:213).
// The student form's End date box is `wpcpm-student-` and the key of "students|End Date" (control_id(), key(): an f and the
// md5's first twelve, class-wpcpm-institution-student-form.php:249-251 and :1667).
const END_DATE = 'wpcpm-student-f154fd4923bc1';
export const REFUSALS = {
  // An address with no dot in its domain: the browser takes it, sanitize_email() drops it, is_email() refuses it (invite-bad-email).
  'invite-refused': { form: '#wpcpm-people-invite form', fill: [['input[name="email"]', 'malformed.example@example']], problem: '#wpcpm-people-invite[open] p.wpcpm-field__problem[id^="wpcpm-invite-email-"][id$="-problem"]', invalid: '#wpcpm-people-invite[open] input[name="email"][aria-invalid="true"]' },
  // The same rule for a tutor's address (wpcpm_tutor_email, class-wpcpm-institution-tutors.php:203).
  'tutor-add-refused': { form: '#wpcpm-tutors-add form', fill: [['input[name="name"]', 'Refused Example'], ['input[name="email"]', 'refused.example@example']], problem: '#wpcpm-tutors-add[open] p.wpcpm-field__problem[id^="wpcpm-tutor-email-"][id$="-problem"]', invalid: '#wpcpm-tutors-add[open] input[name="email"][aria-invalid="true"]' },
  // An emptied required answer: Contact Person is required (class-wpcpm-institution-application.php:779), refused-now.
  'details-refused': { form: '#wpcpm-details-now form', fill: [['input[name="wpcpm_details_contact_person"]', '']], problem: '#wpcpm-details-now[open] p.wpcpm-field__problem#wpcpm-details-contact_person-problem', invalid: '#wpcpm-details-now[open] #wpcpm-details-contact_person[aria-invalid="true"]' },
  // An end date before its start date (the design school's students start 2026-02-02): both dates refused (student-form.php:1161-1166).
  'student-correct-refused': { form: '#wpcpm-student-form form', fill: [['#' + END_DATE, '2026-01-05']], problem: `#wpcpm-student-form[open] p.wpcpm-field__problem#${END_DATE}-problem`, invalid: `#wpcpm-student-form[open] #${END_DATE}[aria-invalid="true"]` },
};
/**
 * The Gate B scenes that B2 does not take already: each a state, its readers, how it is reached and what proves it.
 * `opens` is the selector that must be open (or drawn) once the act is done; every scene also proves its view.
 */
function gateScenes() {
  const out = [];
  const add = (key, readers, how) => { for (const who of readers) out.push({ key, who, ...(typeof how === 'function' ? how(who) : how) }); };
  const fold = (text, scope, opens, args = {}) => ({ args, state: 'open', act: { openFold: { text, scope } }, opens: [opens] });
  // The roster's student rows (the inner fold titled by the name; a name with an account is a link, never pressed).
  add('student-drew', R3, fold('Drew Example', '#wpcpm-roster', '#wpcpm-roster details.wpcpm-ui-fold--inner[open]'));
  add('student-sky', R3, fold('Sky Example', '#wpcpm-roster', '#wpcpm-roster details.wpcpm-ui-fold--inner[open]'));
  // The student's card (class-wpcpm-institution-student-view.php): the item header, the Student Report Card fold.
  add('student-card', R3, { args: STUDENT, state: 'as-loaded', opens: ['.wpcpm-ui-item__head', '[data-wpcpm-report]'] });
  // The invited student who has not signed in: the line with Send the invitation again (#wpcpm-student-invite), which a tutor is not drawn.
  add('student-card-invited', R3, who => ({ args: { wpcpm_institution_student: '{DESIGN_STUDENT_INVITED}' }, state: 'as-loaded', opens: ['.wpcpm-ui-item__head', ...(who === 'tutor' ? [] : ['#wpcpm-student-invite'])] }));
  add('student-report-card', R3, fold('Student Report Card', 'main', 'details[data-wpcpm-report][open]', STUDENT));
  add('student-correct', RA, fold("Correct this student.s details", 'main', '#wpcpm-student-form[open]', STUDENT));
  // Your institution's details (class-wpcpm-institution-details-card.php): each group's fold by its id, Tracks and the Assigned Administrator.
  add('details-correct-now', RA, fold('Correct these', '#wpcpm-details-now', '#wpcpm-details-now[open]'));
  add('details-ask-checked', ['representative'], fold('Ask to correct these', '#wpcpm-details-checked', '#wpcpm-details-checked[open]'));
  add('details-correct-checked', ['admin-viewing-school'], fold('Correct these', '#wpcpm-details-checked', '#wpcpm-details-checked[open]'));
  add('details-tracks', ['admin-viewing-school'], fold('Change the tracks', '#wpcpm-details', '#wpcpm-details-tracks[open]'));
  add('details-assignment', ['admin-viewing-school'], fold('Change who follows it up', '#wpcpm-details', '#wpcpm-details-assignment[open]'));
  // Semester reports (class-wpcpm-semester-report-screen.php): the approved report read, the draft in the editor, its earlier versions.
  add('reports-read', R3, { args: { wpcpm_report: '2025-H2' }, state: 'as-loaded', opens: ['#wpcpm-report'] });
  // A draft's two pages (1.123.145): Write with its sections closed, and one opened; As it prints with the document.
  add('reports-editor', ['admin-viewing-school'], { args: { wpcpm_report: '2026-H1' }, state: 'as-loaded', opens: [currentPage('write'), '#wpcpm-report form #wpcpm-report-field-overview'] });
  add('reports-section', ['admin-viewing-school'], fold('Program Overview', '#wpcpm-report', '#wpcpm-report-field-overview[open] textarea', { wpcpm_report: '2026-H1' }));
  add('reports-prints', ['admin-viewing-school'], { args: { wpcpm_page: 'prints', wpcpm_report: '2026-H1' }, state: 'as-loaded', opens: [currentPage('prints'), '#wpcpm-report .wpcpm-ui-doc'] });
  add('report-revisions', ['admin-viewing-school'], fold('Earlier versions of this report', '#wpcpm-report', '#wpcpm-report details.wpcpm-ui-fold--inner[open]', { wpcpm_report: '2026-H1' }));
  // Refused forms with their typing kept (WPCPM_Flash::keep): the scene posts the form itself at each width, as its reader,
  // and the picture is the page the refusal lands on, the problem under the box it refused (WPCPM_Form_Errors::problem()).
  const PEOPLE = { wpcpm_page: 'people' };
  const refused = (key, args = {}) => ({ args, state: 'refused', act: { refuse: { form: REFUSALS[key].form, fill: REFUSALS[key].fill } }, opens: [REFUSALS[key].problem, REFUSALS[key].invalid] });
  // An address the browser takes (type=email allows a host with no dot) and is_email() refuses: "invite-bad-email".
  add('invite-refused', RA, refused('invite-refused', PEOPLE));
  add('tutor-add-refused', RA, refused('tutor-add-refused', PEOPLE));
  // The contact's name emptied: the application's own rule refuses a required answer ("refused-now").
  add('details-refused', RA, refused('details-refused'));
  // An end date before the start date: the form's own rule refuses both dates ("Check this date against the start date").
  add('student-correct-refused', RA, refused('student-correct-refused', STUDENT));
  // The agreement in each state, for the school's representative and an Administrator viewing it: the Agreement view, and the
  // Overview of the four schools the seed adds for it (their waiting rows are new). The settled school's, the one in review's and
  // the one with none are B2's own Agreement scenes, but for an Administrator viewing the two that are not settled.
  // Each scene is skipped, not saved under the wrong name, when the seed did not reach its state: lookups() answers the
  // school's login and record only while the summary is in it (seed.mjs, inState()).
  for (const [key, { readers, words }] of Object.entries(AGREEMENT_STATES)) {
    add(key, readers, { state: 'as-loaded', act: { open: 'main' }, opens: [], texts: words });
  }
  // The compact Viewing as in the head's first row, on an Administrator's Overview as it loads.
  add('viewing-as', ['admin-viewing-school'], { state: 'as-loaded', opens: [VIEWING] });
  // The file box after a file is chosen (WPCPM_UI::file()): its name shown, nothing posted.
  add('enroll-list', RA, { args: { wpcpm_page: 'list' }, state: 'as-loaded', opens: [currentPage('list'), '#wpcpm-import-paste'] });
  add('enroll-file-chosen', RA, { args: { wpcpm_page: 'list' }, state: 'chosen', act: { choose: { input: '#wpcpm-import-file', ...CSV } }, opens: ['#wpcpm-import .wpcpm-ui-file__name:not([hidden])'] });
  add('agreement-file-chosen', both('no-agreement'), { state: 'chosen', act: { choose: { input: 'input[name="wpcpm_agreement_file"]', ...PDF } }, opens: ['.wpcpm-ui-file__name:not([hidden])'] });
  // The enrollment check: the long-word school's list of thirteen lines, checked and waiting (Create these student records).
  add('enroll-check-13', both('long-words'), { args: { wpcpm_batch: '{LONG_BATCH}' }, state: 'as-loaded', opens: ['#wpcpm-import table.wpcpm-ui-table tbody tr:nth-child(13)'] });
  // The long words: the school's name in the head and the menu, the student's on the roster, the tutor's name and address.
  // Its site icon is the one that does not load (1.123.97): the head keeps the logo's class with the copy alone in it.
  add('long-words-overview', both('long-words'), { state: 'as-loaded', opens: [SITE_ICON_GONE], texts: [['.wpcpm-head', LONGWORD.name]] });
  add('long-words-students', both('long-words'), { state: 'all-open', act: { open: 'main' }, opens: [], texts: [['#wpcpm-roster', word40(LONG_STUDENT.name)]] });
  add('long-words-institution', both('long-words'), { args: PEOPLE, state: 'all-open', act: { open: 'main' }, opens: [], texts: [['body', word40(LONG_TUTOR.name)], ['body', LONG_TUTOR.email]] });
  // The Overview's contact card, once an Administrator follows the school up, and "Good to know" with the decided request.
  // The design school's site icon is the one that loads (1.123.97): the head draws it beside the copy.
  add('overview-contact', R3, { state: 'as-loaded', opens: ['.wpcpm-institution__contact', SITE_ICON] });
  // A tutor is not given the row "Your request was decided" (1.123.96: its card is not drawn for a tutor): the tutor's scene
  // expects it absent.
  add('overview-good-to-know', ['representative', 'tutor'], who => (who === 'tutor' ? { state: 'as-loaded', opens: [], absent: ['.wpcpm-institution__news a[href*="wpcpm_view=institution"]'] } : { state: 'as-loaded', opens: ['.wpcpm-institution__news a[href*="wpcpm_view=institution"]'] }));
  // 1.123.98: each narrowed list the Overview's facts open (See them), for the reader offered it (a tutor the two lists of
  // facts alone), its sentence, Show all students and one list; a student's card opened from the list of students who have
  // not signed in yet (the invited student, with Send the invitation again); and Your institution of the settled school
  // whose only person is its contact with no account, for an Administrator: the people card's head reads "0 people".
  for (const key of ONLY_KEYS) {
    add(`only-${key}`, key === 'finishing' || key === 'pending-graduation' ? ['representative', 'tutor'] : ['representative'], { args: { wpcpm_only: key }, state: 'as-loaded', opens: ['#wpcpm-roster .wpcpm-ui-list'], texts: [['#wpcpm-roster', ONLY_WORDS[key]], ['#wpcpm-roster', 'Show all students']] });
  }
  add('only-no-sign-in-student-card', ['representative'], { args: { wpcpm_only: 'no-sign-in', wpcpm_institution_student: '{DESIGN_STUDENT_INVITED}' }, state: 'as-loaded', opens: ['.wpcpm-ui-item__head', '#wpcpm-student-invite'] });
  // 1.123.99, S1: its contact row says the account is no longer among the school's people.
  add('people-removed-contact', ['admin-viewing-removed-contact'], { args: PEOPLE, state: 'all-open', act: { open: 'main' }, opens: ['#wpcpm-people'], texts: [['#wpcpm-people', "Their account is no longer among this institution's people."]] });
  add('people-0', ['admin-viewing-people0'], { args: PEOPLE, state: 'all-open', act: { open: 'main' }, opens: ['#wpcpm-people'], texts: [['.wpcpm-ui-pages a[aria-current="page"] .wpcpm-ui-count', '0']] });
  return out;
}

// ------------------------------------------------------------------ Both Report Cards on the shared parts
// Extends the Report Cards' views and six readers with every open inner fold, the compact Viewing as control, the long words
// (LONG_MENTOR and LONG_CARD_STUDENT), a refusal kept on the report form and on a feedback form, the menu folded at 1110 and
// 1200, and the no-script pass.
export const CARD_PAGES = { mentor: '/mentor-dashboard/', student: '/student-dashboard/' };
export const CARD_ARGS = { mentor: 'wpcpm_mentor', student: 'wpcpm_student_view' };
export const CARD_CHOICES = { mentor: 'Choose a mentor', student: 'Choose a student' };
export const CARD_READERS = {
  'mentor': { card: 'mentor', login: '{MENTOR_LOGIN}', views: MENTOR_VIEWS },
  'admin-viewing-mentor': { card: 'mentor', login: '', who: '{MENTOR_ID}', views: MENTOR_VIEWS.slice(0, 4) },
  'admin-no-mentor': { card: 'mentor', login: '', choice: true },
  'student': { card: 'student', login: '{STUDENT_LOGIN}', views: STUDENT_VIEWS },
  'admin-viewing-student': { card: 'student', login: '', who: '{STUDENT_ID}', views: STUDENT_VIEWS.slice(0, 5) },
  'admin-no-student': { card: 'student', login: '', choice: true },
  'long-mentor': { card: 'mentor', login: '{LONG_MENTOR_LOGIN}', views: ['overview', 'students'] },
  'admin-viewing-long-mentor': { card: 'mentor', login: '', who: '{LONG_MENTOR_ID}', views: ['overview', 'students'] },
  'long-student': { card: 'student', login: '{LONG_CARD_STUDENT_LOGIN}', views: ['overview', 'program', 'mentor'] },
  'admin-viewing-long-student': { card: 'student', login: '', who: '{LONG_CARD_STUDENT_ID}', views: ['overview', 'program', 'mentor'] },
};
export const CARD_SIX = ['mentor', 'admin-viewing-mentor', 'admin-no-mentor', 'student', 'admin-viewing-student', 'admin-no-student'];
/** A Report Card scene's address: the view (none for the Overview), its own arguments, then whom an Administrator names. */
export function cardPath(reader, view = 'overview', args = {}) {
  const r = CARD_READERS[reader];
  const q = [];
  if (view !== 'overview') q.push(`wpcpm_view=${view}`);
  for (const [k, v] of Object.entries(args)) q.push(`${k}=${v}`);
  if (r.who) q.push(`${CARD_ARGS[r.card]}=${r.who}`);
  return CARD_PAGES[r.card] + (q.length ? '?' + q.join('&') : '');
}
const M = 'mentor', AM = 'admin-viewing-mentor', S = 'student', AS = 'admin-viewing-student';
const LM = ['long-mentor', 'admin-viewing-long-mentor'], LS = ['long-student', 'admin-viewing-long-student'];
// Compact Viewing as in the head row when viewing a person, and in the choice wrapper when nobody is chosen.
export const CARD_VIEWING = card => `.wpcpm-head .wpcpm-ui-head-row form.wpcpm-ui-viewing select[name="${CARD_ARGS[card]}"]`;
export const CARD_VIEWING_SHOW = '.wpcpm-head form.wpcpm-ui-viewing .wpcpm-ui-viewing__show button';
export const CARD_CHOICE_VIEWING = card => `.wpcpm-report-card__choice form.wpcpm-ui-viewing select[name="${CARD_ARGS[card]}"]`;
export const CARD_CHOICE_SHOW = '.wpcpm-report-card__choice form.wpcpm-ui-viewing .wpcpm-ui-viewing__show button';
const md5key = name => 'f' + createHash('md5').update(name).digest('hex').slice(0, 12);
// The refusals: a rendered grade field on the report form typed as words, and form 1's select given a choice outside its list.
const HOURS_KEY = md5key('Hours');
const GRADE_KEY = md5key('Open source basics and WordPress - final grade');
const CLEAR_KEY = md5key('F1 - How clear was choosing your contribution and project?');
const F2_HOURS_KEY = md5key('F2 - Do the required hours feel achievable?');
const F3_RECOMMEND_KEY = md5key('F3 - How likely are you to recommend WP Credits to another student?');
export const CARD_REFUSALS = {
  'report-refused': {
    form: '#wpcpm-report-form form:has(input[name="wpcpm_from"][value="form"])', noValidate: true, fill: [[`#wpcpm-report-${GRADE_KEY}`, 'not a number', 'text']],
    problem: `#wpcpm-report-form p.wpcpm-field__problem#wpcpm-report-${GRADE_KEY}-problem`, invalid: `#wpcpm-report-form #wpcpm-report-${GRADE_KEY}[aria-invalid="true"]`,
  },
  'feedback-refused': {
    form: '#wpcpm-feedback-f1 form', noValidate: true, fill: [[`#wpcpm-feedback-${CLEAR_KEY}`, 'Not one of the answers', 'set']],
    problem: `#wpcpm-feedback-f1 p.wpcpm-field__problem#wpcpm-feedback-${CLEAR_KEY}-problem`, invalid: `#wpcpm-feedback-f1 #wpcpm-feedback-${CLEAR_KEY}[aria-invalid="true"]`,
  },
};
export const REPORT_CARD_STATES = {
  'student-fold': { card: 'mentor', view: 'students', readers: [M, AM] },
  'past-students': { card: 'mentor', view: 'students', readers: [M, AM] },
  'planner': { card: 'mentor', view: 'calls', readers: [M, AM] },
  'availability-editor': { card: 'mentor', view: 'availability', readers: [M, AM] },
  'viewing-as-mentor': { card: 'mentor', view: 'overview', readers: [AM] },
  'long-words-overview': { card: 'mentor', view: 'overview', readers: LM },
  'long-words-students': { card: 'mentor', view: 'students', readers: LM },
  'long-words-choice': { card: 'mentor', view: 'overview', readers: ['admin-no-mentor'] },
  'report-sections': { card: 'student', view: 'report', readers: [S, AS] },
  'feedback-f1': { card: 'student', view: 'report', readers: [S, AS] },
  'feedback-f2': { card: 'student', view: 'report', readers: [S, AS] },
  'feedback-f3': { card: 'student', view: 'report', readers: [S, AS] },
  'report-refused': { card: 'student', view: 'report', readers: [S, AS] },
  'feedback-refused': { card: 'student', view: 'report', readers: [S, AS] },
  'viewing-as-student': { card: 'student', view: 'overview', readers: [AS] },
  'long-words-student-overview': { card: 'student', view: 'overview', readers: LS },
  'long-words-student-program': { card: 'student', view: 'program', readers: LS },
  'long-words-mentor': { card: 'student', view: 'mentor', readers: LS },
  'long-words-pick': { card: 'student', view: 'overview', readers: ['admin-no-student'] },
};
/** Every open state of both Report Cards on the parts, with how each is reached and what proves it. */
function reportCardStateScenes() {
  const open = (text, scope, opens, texts = []) => ({ state: 'open', act: { openFold: { text, scope } }, opens, texts });
  const feedback = key => ({ state: 'open', act: { openFold: { text: '.', scope: `#wpcpm-feedback-${key}` } }, opens: [`details#wpcpm-feedback-${key}[open]`], texts: [] });
  const refused = key => ({ state: 'refused', act: { refuse: { form: CARD_REFUSALS[key].form, fill: CARD_REFUSALS[key].fill, noValidate: CARD_REFUSALS[key].noValidate } }, opens: [CARD_REFUSALS[key].problem, CARD_REFUSALS[key].invalid], texts: [] });
  const how = {
    'student-fold': () => open('Drew Example', 'main', ['article.wpcpm-mentee details.wpcpm-ui-fold[open]'], [['main', 'Example note: Drew picked a first ticket']]),
    'past-students': () => open('^Past students', 'section.wpcpm-group--past', ['section.wpcpm-group--past details.wpcpm-ui-fold[open]'], [['section.wpcpm-group--past', 'Xan Example']]),
    'planner': () => open('^Plan a group session', '#wpcpm-calls', ['#wpcpm-calls details.wpcpm-sessions__new[open] form.wpcpm-sessions__form']),
    'availability-editor': () => open('availability', '#wpcpm-availability', ['#wpcpm-availability details.wpcpm-availability__disclosure[open] form.wpcpm-availability__form-parts']),
    'viewing-as-mentor': () => ({ state: 'as-loaded', opens: [CARD_VIEWING('mentor')], texts: [] }),
    'long-words-overview': () => ({ state: 'as-loaded', opens: [], texts: [['.wpcpm-head', LONG_MENTOR.name]] }),
    'long-words-students': () => ({ state: 'all-open', act: { open: 'main' }, opens: [], texts: [['main', LONG_CARD_STUDENT.name]] }),
    'long-words-choice': () => ({ state: 'all-open', act: { open: 'main' }, opens: [CARD_CHOICE_VIEWING('mentor')], texts: [['main', CARD_CHOICES.mentor], ['select[name="wpcpm_mentor"]', LONG_MENTOR.name]] }),
    'report-sections': () => ({ state: 'all-open', act: { open: '#wpcpm-report-form form.wpcpm-report' }, opens: ['#wpcpm-report-form form.wpcpm-report details.wpcpm-ui-fold[open]'], texts: [] }),
    'feedback-f1': () => feedback('f1'), 'feedback-f2': () => feedback('f2'), 'feedback-f3': () => feedback('f3'),
    'report-refused': () => refused('report-refused'), 'feedback-refused': () => refused('feedback-refused'),
    'viewing-as-student': () => ({ state: 'as-loaded', opens: [CARD_VIEWING('student')], texts: [] }),
    'long-words-student-overview': () => ({ state: 'as-loaded', opens: [], texts: [['.wpcpm-head', LONG_CARD_STUDENT.name]] }),
    'long-words-student-program': () => ({ state: 'all-open', act: { open: 'main' }, opens: [], texts: [['main', LONG_CARD_STUDENT.name]] }),
    'long-words-mentor': () => ({ state: 'all-open', act: { open: 'main' }, opens: [], texts: [['main', LONG_MENTOR.name], ['main', LONG_MENTOR.email]] }),
    'long-words-pick': () => ({ state: 'all-open', act: { open: 'main' }, opens: [CARD_CHOICE_VIEWING('student')], texts: [['main', CARD_CHOICES.student], ['select[name="wpcpm_student_view"]', LONG_CARD_STUDENT.name]] }),
  };
  const out = [];
  for (const [key, { card, view, readers }] of Object.entries(REPORT_CARD_STATES)) {
    for (const who of readers) out.push({ rcState: key, rcReader: who, card, view, ...how[key](who) });
  }
  return out;
}
/**
 * Appends the open-state, folded-menu and no-script scenes for both Report Cards on the shared parts.
 * Non-refusal scenes (and their folded twins) are placed before refusal posts so a refusal's cache clear never hides a fold.
 */
function reportCardStageBScenes(existing) {
  const out = [];
  const add = (card, screen, state, path, how = {}) => out.push({ area: `${card}-report-card`, screen, state, path, panelBuild: 'after', ...how });
  // Choice states keeping a requested view.
  for (const [reader, keeps] of [['admin-no-mentor', 'students'], ['admin-no-student', 'program']]) {
    const r = CARD_READERS[reader];
    add(r.card, `${reader}-choice-keeps-${keeps}`, 'all-open', cardPath(reader, keeps), {
      rcReader: reader, rcView: keeps, choice: true, onlyWidths: REPORT_CARD_WIDTHS, act: { open: 'main' },
      expect: { selectors: [CARD_CHOICE_VIEWING(r.card)], texts: [['main', CARD_CHOICES[r.card]]] },
      note: `${reader}: nobody named, on ?wpcpm_view=${keeps}: the choice keeps the view`,
    });
  }
  const states = reportCardStateScenes();
  const buildState = g => {
    const r = CARD_READERS[g.rcReader];
    const login = r.login ? { login: r.login } : {};
    const view = r.choice ? null : g.view;
    return {
      area: `${g.card}-report-card`, screen: `${g.rcReader}-${g.rcState}`, state: g.state, path: cardPath(g.rcReader, r.choice ? 'overview' : g.view),
      panelBuild: 'after', rcState: g.rcState, rcReader: g.rcReader, rcView: g.view, ...login, ...(g.act ? { act: g.act } : {}),
      onlyWidths: REPORT_CARD_WIDTHS,
      expect: { selectors: [...(view ? [currentItem(view)] : []), ...g.opens], ...(g.texts && g.texts.length ? { texts: g.texts } : {}) },
      note: `${g.rcState}: ${g.rcReader}`,
    };
  };
  const nonRefusal = states.filter(g => !CARD_REFUSALS[g.rcState]).map(buildState);
  out.push(...nonRefusal);
  // Folded menu at 1110 and 1200 for every open view, guide, update, choice-keeps-view and non-refusal open state.
  const toFold = [
    ...existing.filter(x => ((x.reportCard && x.state === 'all-open') || x.area === 'report-card-pages') && x.onlyWidths === REPORT_CARD_WIDTHS),
    ...out,
  ];
  for (const s of toFold) {
    out.push({ ...s, state: s.state + '-menu-folded', onlyWidths: FOLDED_WIDTHS, folded: true, note: (s.note ? s.note + '; ' : '') + 'the side menu folded (Collapse menu)' });
  }
  // Refusal scenes and their folded twins after all non-refusal scenes.
  const refusalScenes = states.filter(g => CARD_REFUSALS[g.rcState]).map(buildState);
  out.push(...refusalScenes);
  for (const s of refusalScenes) {
    out.push({ ...s, state: s.state + '-menu-folded', onlyWidths: FOLDED_WIDTHS, folded: true, note: s.note + '; the side menu folded (Collapse menu)' });
  }
  // No-script pass at 390, 768 and 1280: every view as it loads, Viewing as with Show (viewing and choice), and both refusals.
  for (const reader of [M, AM, S, AS]) {
    const r = CARD_READERS[reader];
    for (const view of r.views) {
      add(r.card, `noscript-${reader}-${view}`, 'as-loaded', cardPath(reader, view), {
        noScript: true, reportCard: true, reader, view, rcState: 'noscript', rcReader: reader, rcView: view,
        ...(r.login ? { login: r.login } : {}), onlyWidths: NOSCRIPT_WIDTHS,
        expect: { selectors: [currentItem(view)] }, note: `${reader}: the ${view} view as it loads with JavaScript off`,
      });
    }
  }
  for (const reader of [AM, AS, 'admin-no-mentor', 'admin-no-student']) {
    const r = CARD_READERS[reader];
    const selectors = r.choice ? [CARD_CHOICE_VIEWING(r.card), CARD_CHOICE_SHOW] : [CARD_VIEWING(r.card), CARD_VIEWING_SHOW];
    add(r.card, `noscript-${reader}-viewing-as`, 'as-loaded', cardPath(reader), {
      noScript: true, rcState: 'noscript-viewing-as', rcReader: reader, rcView: 'overview',
      onlyWidths: NOSCRIPT_WIDTHS, expect: { selectors },
      note: `${reader}: the Viewing as select and its Show, with JavaScript off`,
    });
  }
  // No-script Viewing as GET submissions (read-only: does not change ui-ready).
  for (const [reader, view, targetId, targetName] of [
    [AM, 'students', '{MENTOR_ID}', 'Linden Example'],
    ['admin-no-mentor', 'overview', '{MENTOR_ID}', 'Linden Example'],
    [AS, 'program', '{STUDENT_ID}', 'Beginner Example'],
    ['admin-no-student', 'overview', '{STUDENT_ID}', 'Beginner Example'],
  ]) {
    const r = CARD_READERS[reader];
    const form = r.choice ? '.wpcpm-report-card__choice form.wpcpm-ui-viewing' : '.wpcpm-head form.wpcpm-ui-viewing';
    const arg = CARD_ARGS[r.card];
    add(r.card, `noscript-${reader}-viewing-as-submit`, 'submitted', cardPath(reader, view), {
      noScript: true, rcState: 'noscript-viewing-as-submit', rcForm: `${r.card}-viewing-as`, rcReader: reader, rcView: view,
      onlyWidths: NOSCRIPT_WIDTHS,
      act: { submit: { form, fill: [[`select[name="${arg}"]`, targetId, 'select']], submit: '.wpcpm-ui-viewing__show button' } },
      expect: { address: `${arg}=${targetId}`, selectors: [currentItem(view), CARD_VIEWING(r.card)], texts: [['.wpcpm-head', targetName]] },
      note: `${reader}: submit Viewing as with Show, with JavaScript off`,
    });
  }
  // No-script Help Ask box GET submissions (read-only: posts with nonce to Need help? and renders the server answer).
  for (const reader of [M, AM, 'admin-no-mentor', AS, 'admin-no-student']) {
    const r = CARD_READERS[reader];
    add(r.card, `noscript-${reader}-ask-submit`, 'submitted', cardPath(reader, 'overview'), {
      noScript: true, rcState: 'noscript-ask-submit', rcForm: `${r.card}-ask`, rcReader: reader, rcView: 'overview',
      ...(r.login ? { login: r.login } : {}), onlyWidths: NOSCRIPT_WIDTHS,
      act: { submit: { form: 'form.wpcpm-frame__ask', fill: [['#wpcpm-frame-ask', 'How do mentor calls work?']], submit: 'enter' } },
      expect: { address: `wpcpm_ask_for=${r.card}`, selectors: ['.wpcpm-handbook', '.wpcpm-handbook__answer', '.wpcpm-handbook__text'], absent: ['.wpcpm-handbook__hint'], texts: [['.wpcpm-handbook', 'Need help?']] },
      note: `${reader}: submit the sidebar Help Ask box with JavaScript off`,
    });
  }
  // No-script AI Mentor chat composer (JS-only REST form: no action attribute and no name on textarea; photographs what the reader sees with JavaScript off).
  for (const reader of [S, AS]) {
    const r = CARD_READERS[reader];
    add('student', `noscript-${reader}-tutor-composer`, 'no-script', cardPath(reader, 'ai-mentor'), {
      noScript: true, rcState: 'noscript-tutor-composer', rcForm: 'student-tutor-composer', rcReader: reader, rcView: 'ai-mentor',
      ...(r.login ? { login: r.login } : {}), onlyWidths: NOSCRIPT_WIDTHS,
      expect: { ...(reader === AS ? { address: 'wpcpm_student_view={STUDENT_ID}' } : {}), selectors: [currentItem('ai-mentor'), '#wpcpm-tutor form.wpcpm-tutor__form[method="post"]:not([action])', '#wpcpm-tutor textarea#wpcpm-tutor-message:not([name])'], texts: [['#wpcpm-tutor', 'AI Mentor'], ['#wpcpm-tutor .wpcpm-tutor__noscript', 'AI Mentor needs JavaScript']] },
      note: `${reader}: AI Mentor composer with JavaScript off (no server-side POST handler; the line shown only without JavaScript says so; photographs what the reader sees)`,
    });
  }
  for (const reader of [S, AS]) {
    const r = CARD_READERS[reader];
    for (const key of Object.keys(CARD_REFUSALS)) {
      const x = CARD_REFUSALS[key];
      add('student', `noscript-${reader}-${key}`, 'refused', cardPath(reader, 'report'), {
        noScript: true, rcState: `noscript-${key}`, rcReader: reader, rcView: 'report',
        ...(r.login ? { login: r.login } : {}), act: { refuse: { form: x.form, fill: x.fill, noValidate: x.noValidate } },
        onlyWidths: NOSCRIPT_WIDTHS, expect: { selectors: [currentItem('report'), x.problem, x.invalid] },
        note: `${reader}: ${key}, posted with JavaScript off`,
      });
    }
  }
  return out;
}

/**
 * No-script form-submission scenes that write to ui-ready: appended at the very end of scenes()
 * so every scene in the rig that reads the seed as it was runs before any form writes.
 */
function reportCardNoScriptWriteScenes() {
  const out = [];
  const add = (card, reader, formKey, screen, view, act, expect, extra = {}) => {
    const r = CARD_READERS[reader];
    out.push({
      area: `${card}-report-card`, screen, state: 'submitted', path: cardPath(reader, view),
      panelBuild: 'after', noScript: true, rcWrite: true, rcForm: formKey, rcState: screen, rcReader: reader, rcView: view,
      ...(r.login ? { login: r.login } : {}), act, onlyWidths: NOSCRIPT_WIDTHS, expect, ...extra,
    });
  };
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-note', `noscript-${reader}-note`, 'students',
      { submit: { form: '#wpcpm-student-{MENTEE_RECORD} form.wpcpm-notes__form', fill: [['textarea[name="note"]', 'Example note posted without script.']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=students', selectors: [currentItem('students'), '#wpcpm-student-{MENTEE_RECORD} .wpcpm-notes__message.is-success'], texts: [['#wpcpm-student-{MENTEE_RECORD} .wpcpm-notes__message', 'Note saved.']] },
      { note: `${reader}: add a student note with JavaScript off` });
    add('mentor', reader, 'mentor-note-delete', `noscript-${reader}-note-delete`, 'students',
      { submit: { form: '#wpcpm-student-{MENTEE_RECORD} form.wpcpm-note__delete', fill: [] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=students', selectors: [currentItem('students'), '#wpcpm-student-{MENTEE_RECORD} .wpcpm-notes__message.is-success'], texts: [['#wpcpm-student-{MENTEE_RECORD} .wpcpm-notes__message', 'Note deleted.']] },
      { resetNote: true, note: `${reader}: delete a student note with JavaScript off` });
    add('mentor', reader, 'mentor-availability', `noscript-${reader}-availability-save`, 'availability',
      { submit: { form: '#wpcpm-availability form.wpcpm-availability__form-parts', fill: [['#wpcpm-av-1-0-start', '09:00'], ['#wpcpm-av-1-0-end', '11:00'], ['#wpcpm-av-note', 'Example availability note without script.']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=availability', selectors: [currentItem('availability'), '#wpcpm-availability .wpcpm-dashboard__message--success'], texts: [['#wpcpm-availability .wpcpm-dashboard__message--success', 'Availability saved. Students can book the slots it opens.']] },
      { note: `${reader}: save mentor availability with JavaScript off` });
    add('mentor', reader, 'mentor-days-away', `noscript-${reader}-days-away-add`, 'availability',
      { submit: { form: '#wpcpm-days-away form:has(input[name="action"][value="wpcpm_add_days_away"])', fill: [['#wpcpm-da-first', 60, 'future-date'], ['#wpcpm-da-last', 62, 'future-date']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=availability', selectors: [currentItem('availability'), '#wpcpm-days-away .wpcpm-dashboard__message--success'], texts: [['#wpcpm-days-away .wpcpm-dashboard__message--success', 'Days away added.']] },
      { resetDaysAway: 'none', note: `${reader}: add days away with JavaScript off` });
    add('mentor', reader, 'mentor-days-away-remove', `noscript-${reader}-days-away-remove`, 'availability',
      { submit: { form: '#wpcpm-days-away form:has(input[name="action"][value="wpcpm_remove_days_away"])', fill: [] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=availability', selectors: [currentItem('availability'), '#wpcpm-days-away .wpcpm-dashboard__message--success'], texts: [['#wpcpm-days-away .wpcpm-dashboard__message--success', 'Days away removed.']] },
      { resetDaysAway: 'set', note: `${reader}: remove days away with JavaScript off` });
    add('mentor', reader, 'mentor-planner', `noscript-${reader}-planner-save`, 'calls',
      { submit: { form: '#wpcpm-calls details.wpcpm-sessions__new form.wpcpm-sessions__form', fill: [['#wpcpm-session-date', reader === M ? 14 : 17, 'future-date'], ['#wpcpm-session-time', '10:00'], ['#wpcpm-session-topic', 'Example group session without script.']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=calls', selectors: [currentItem('calls'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'Your group session is created. Your students can see it and join.']] },
      { note: `${reader}: plan a group session with JavaScript off` });
  }
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-session-note', `noscript-${reader}-session-note`, 'calls',
      { submit: { form: '#wpcpm-calls form:has(input[name="action"][value="wpcpm_session_note"])', fill: [['textarea[name="note"]', reader === M ? 'Example session note posted without script.' : 'Example session note posted by Administrator without script.']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=calls', selectors: [currentItem('calls'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'Your note is saved, and it is on every card of everybody who was there.']] },
      { resetSessionAttendee: true, note: `${reader}: add a group session note with JavaScript off` });
  }
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-session-edit', `noscript-${reader}-session-edit`, 'calls',
      { submit: { form: '#wpcpm-calls form.wpcpm-sessions__form:has(input[name="action"][value="wpcpm_edit_session"])', fill: [['textarea[name="topic"]', reader === M ? 'Example group session edited without script.' : 'Example group session edited by Administrator without script.']] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=calls', selectors: [currentItem('calls'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'Your group session is updated. If the time changed, everybody on it has been emailed a new invitation.']] },
      { resetSession: true, note: `${reader}: edit a group session with JavaScript off` });
  }
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-session-cancel', `noscript-${reader}-session-cancel`, 'calls',
      { submit: { form: '#wpcpm-calls li.wpcpm-agenda__row:has(input[name="action"][value="wpcpm_edit_session"]) form.wpcpm-call__cancel', fill: [] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=calls', selectors: [currentItem('calls'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'That session is canceled, and everybody who was on it has been emailed.']] },
      { resetSession: true, note: `${reader}: cancel a group session with JavaScript off` });
  }
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-call-cancel', `noscript-${reader}-call-cancel`, 'calls',
      { submit: { form: '#wpcpm-calls li.wpcpm-agenda__row:not(:has(input[name="action"][value="wpcpm_edit_session"])) form.wpcpm-call__cancel', fill: [] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_view=calls', selectors: [currentItem('calls'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'That call is canceled and the slot is free again.']] },
      { resetMentorCall: true, note: `${reader}: cancel a one-to-one call with JavaScript off` });
  }
  add('mentor', M, 'mentor-event-join', 'noscript-mentor-event-join', 'events',
    { submit: { form: '#wpcpm-sevents form:has(input[name="action"][value="wpcpm_sevent_join"])', fill: [] } },
    { address: 'wpcpm_view=events', selectors: [currentItem('events'), '#wpcpm-sevents .wpcpm-sevent__message--success'], texts: [['#wpcpm-sevents .wpcpm-sevent__message--success', 'You joined the event.']] },
    { resetEvent: 'unjoined', note: 'mentor: join an event with JavaScript off' });
  add('mentor', M, 'mentor-event-leave', 'noscript-mentor-event-leave', 'events',
    { submit: { form: '#wpcpm-sevents form:has(input[name="action"][value="wpcpm_sevent_leave"])', fill: [] } },
    { address: 'wpcpm_view=events', selectors: [currentItem('events'), '#wpcpm-sevents .wpcpm-sevent__message--success'], texts: [['#wpcpm-sevents .wpcpm-sevent__message--success', 'You left the event, and your place is free for somebody else.']] },
    { resetEvent: 'joined', note: 'mentor: leave an event with JavaScript off' });
  add('mentor', M, 'mentor-tool-claim', 'noscript-mentor-tool-claim', 'tools',
    { submit: { form: '#wpcpm-tools form.wpcpm-tools__form:has(input[name="action"][value="wpcpm_claim_tool"])', fill: [] } },
    { address: 'wpcpm_view=tools', selectors: [currentItem('tools'), '#wpcpm-tools .wpcpm-dashboard__message--success'], texts: [['#wpcpm-tools .wpcpm-dashboard__message--success', 'Your code is below. It is yours to keep, and it stays on this page.']] },
    { resetTool: 'claimable', note: 'mentor: claim a sponsor tool code with JavaScript off' });
  add('mentor', M, 'mentor-tool-problem', 'noscript-mentor-tool-problem', 'tools',
    { submit: { form: '#wpcpm-tools form.wpcpm-tools__form--problem:has(input[name="action"][value="wpcpm_claim_problem"])', fill: [] } },
    { address: 'wpcpm_view=tools', selectors: [currentItem('tools'), '#wpcpm-tools .wpcpm-dashboard__message--success'], texts: [['#wpcpm-tools .wpcpm-dashboard__message--success', 'Thank you. Your program contact has been told and will get back to you.']] },
    { resetTool: 'claimed', note: 'mentor: report a problem with a claimed tool code with JavaScript off' });
  for (const reader of [S, AS]) {
    add('student', reader, 'student-hours', `noscript-${reader}-hours`, 'program',
      { submit: { form: 'form.wpcpm-hours', fill: [[`#wpcpm-report-${HOURS_KEY}`, reader === S ? '12' : '14']] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=program', selectors: [currentItem('program'), 'form.wpcpm-hours .wpcpm-hours__message.is-success'], texts: [['form.wpcpm-hours .wpcpm-hours__message', 'Hours saved.']] },
      { note: `${reader}: save hours on My program with JavaScript off` });
    add('student', reader, 'student-report', `noscript-${reader}-report-save`, 'report',
      { submit: { form: '#wpcpm-report-form form:has(input[name="wpcpm_from"][value="form"])', fill: [[`#wpcpm-report-${GRADE_KEY}`, '92', 'open']] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=report', selectors: [currentItem('report'), '#wpcpm-report-form .wpcpm-calls__message--success'], texts: [['#wpcpm-report-form .wpcpm-calls__message--success', 'Your report form is saved, and your mentor can see it.']] },
      { note: `${reader}: save the report form with JavaScript off` });
    add('student', reader, 'student-feedback', `noscript-${reader}-feedback-send`, 'report',
      { submit: { form: '#wpcpm-feedback-f1 form', fill: [[`#wpcpm-feedback-${CLEAR_KEY}`, 'Very clear', 'select']] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=report', selectors: [currentItem('report'), '#wpcpm-feedback-f1 .wpcpm-calls__message--success'], texts: [['#wpcpm-feedback-f1 .wpcpm-calls__message', 'Thank you. Your answers have been sent. You can change them at any time.']] },
      { note: `${reader}: send feedback form 1 with JavaScript off` });
    add('student', reader, 'student-feedback-f2', `noscript-${reader}-feedback-f2-send`, 'report',
      { submit: { form: '#wpcpm-feedback-f2 form', fill: [[`#wpcpm-feedback-${F2_HOURS_KEY}`, 'Yes', 'select']] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=report', selectors: [currentItem('report'), '#wpcpm-feedback-f2 .wpcpm-calls__message--success'], texts: [['#wpcpm-feedback-f2 .wpcpm-calls__message', 'Thank you. Your answers have been sent. You can change them at any time.']] },
      { note: `${reader}: send feedback form 2 with JavaScript off` });
    add('student', reader, 'student-feedback-f3', `noscript-${reader}-feedback-f3-send`, 'report',
      { submit: { form: '#wpcpm-feedback-f3 form', fill: [[`#wpcpm-feedback-${F3_RECOMMEND_KEY}`, 'Likely', 'select']] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=report', selectors: [currentItem('report'), '#wpcpm-feedback-f3 .wpcpm-calls__message--success'], texts: [['#wpcpm-feedback-f3 .wpcpm-calls__message', 'Thank you. Your answers have been sent. You can change them at any time.']] },
      { note: `${reader}: send feedback form 3 with JavaScript off` });
    const slackRowDone = '#wpcpm-checklist li.wpcpm-ui-list__row:has(a[href="https://make.wordpress.org/chat/"]) .wpcpm-status--green';
    add('student', reader, 'student-checklist', `noscript-${reader}-checklist`, 'overview',
      { submit: { form: '#wpcpm-checklist form:has(input[name="item"][value="slack"])', fill: [] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : '/student-dashboard/', selectors: [currentItem('overview'), slackRowDone], absent: ['#wpcpm-checklist form:has(input[name="item"][value="slack"])'], texts: [[slackRowDone, 'Done']] },
      { resetTicks: true, note: `${reader}: tick a checklist step with JavaScript off` });
  }
  add('student', S, 'student-timezone', 'noscript-student-timezone', 'mentor',
    { submit: { form: '#wpcpm-calls form.wpcpm-calls__zone', fill: [['#wpcpm-call-zone', 'UTC', 'select']], submit: '.wpcpm-ui-actions button[type="submit"]' } },
    { address: 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'Times are now shown in your timezone.']] },
    { resetStudentCall: 'none', note: 'student: save display timezone on My mentor with JavaScript off' });
  for (const reader of [S, AS]) {
    add('student', reader, 'student-book-call', `noscript-${reader}-book-call`, 'mentor',
      { submit: { form: '#wpcpm-calls form.wpcpm-slots__form', fill: [['#wpcpm-call-topic', reader === AS ? 'Example topic booked by Administrator without script.' : 'Example topic booked without script.']], submit: 'button[name="start"]' } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'Your call is booked. It is in the list above, and your mentor can see it too.']] },
      { resetStudentCall: 'none', note: `${reader}: book a one-to-one call with JavaScript off` });
    add('student', reader, 'student-call-cancel', `noscript-${reader}-call-cancel`, 'mentor',
      { submit: { form: '#wpcpm-calls form.wpcpm-call__cancel', fill: [] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'That call is canceled and the slot is free again.']] },
      { resetStudentCall: 'booked', note: `${reader}: cancel a one-to-one call with JavaScript off` });
  }
  add('student', S, 'student-session-join', 'noscript-student-session-join', 'mentor',
    { submit: { form: '#wpcpm-calls .wpcpm-sessions--student form:has(input[name="action"][value="wpcpm_join_session"])', fill: [] } },
    { address: 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'You are on the session. It is in your list above, and there is an invitation in your email.']] },
    { resetStudentSession: 'joinable', note: 'student: join a group session with JavaScript off' });
  add('student', S, 'student-series-join', 'noscript-student-series-join', 'mentor',
    { submit: { form: '#wpcpm-calls .wpcpm-sessions--student form:has(input[name="action"][value="wpcpm_join_series"])', fill: [] } },
    { address: 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'They are in your list above, and one email holds the ones you joined just now for your calendar.']] },
    { resetStudentSession: 'series', note: 'student: join a group session series with JavaScript off' });
  for (const reader of [S, AS]) {
    add('student', reader, 'student-session-leave', `noscript-${reader}-session-leave`, 'mentor',
      { submit: { form: '#wpcpm-calls .wpcpm-sessions--student form:has(input[name="action"][value="wpcpm_leave_session"])', fill: [] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : 'wpcpm_view=mentor', selectors: [currentItem('mentor'), '#wpcpm-calls .wpcpm-dashboard__message--success'], texts: [['#wpcpm-calls .wpcpm-dashboard__message--success', 'You have left that session, and your place is free for somebody else.']] },
      { resetStudentSession: 'joined', note: `${reader}: leave a group session with JavaScript off` });
  }
  add('student', S, 'student-event-join', 'noscript-student-event-join', 'events',
    { submit: { form: '#wpcpm-sevents form:has(input[name="action"][value="wpcpm_sevent_join"])', fill: [] } },
    { address: 'wpcpm_view=events', selectors: [currentItem('events'), '#wpcpm-sevents .wpcpm-sevent__message--success'], texts: [['#wpcpm-sevents .wpcpm-sevent__message--success', 'You joined the event.']] },
    { resetEvent: 'unjoined', note: 'student: join an event with JavaScript off' });
  add('student', S, 'student-event-leave', 'noscript-student-event-leave', 'events',
    { submit: { form: '#wpcpm-sevents form:has(input[name="action"][value="wpcpm_sevent_leave"])', fill: [] } },
    { address: 'wpcpm_view=events', selectors: [currentItem('events'), '#wpcpm-sevents .wpcpm-sevent__message--success'], texts: [['#wpcpm-sevents .wpcpm-sevent__message--success', 'You left the event, and your place is free for somebody else.']] },
    { resetEvent: 'joined', note: 'student: leave an event with JavaScript off' });
  add('student', S, 'student-tool-claim', 'noscript-student-tool-claim', 'tools',
    { submit: { form: '#wpcpm-tools form.wpcpm-tools__form:has(input[name="action"][value="wpcpm_claim_tool"])', fill: [] } },
    { address: 'wpcpm_view=tools', selectors: [currentItem('tools'), '#wpcpm-tools .wpcpm-dashboard__message--success'], texts: [['#wpcpm-tools .wpcpm-dashboard__message--success', 'Your code is below. It is yours to keep, and it stays on this page.']] },
    { resetTool: 'claimable', note: 'student: claim a sponsor tool code with JavaScript off' });
  add('student', S, 'student-tool-problem', 'noscript-student-tool-problem', 'tools',
    { submit: { form: '#wpcpm-tools form.wpcpm-tools__form--problem:has(input[name="action"][value="wpcpm_claim_problem"])', fill: [] } },
    { address: 'wpcpm_view=tools', selectors: [currentItem('tools'), '#wpcpm-tools .wpcpm-dashboard__message--success'], texts: [['#wpcpm-tools .wpcpm-dashboard__message--success', 'Thank you. Your program contact has been told and will get back to you.']] },
    { resetTool: 'claimed', note: 'student: report a problem with a claimed tool code with JavaScript off' });
  add('student', S, 'student-memory-forget', 'noscript-student-memory-forget', 'ai-mentor',
    { submit: { form: '#wpcpm-tutor form:has(input[name="action"][value="wpcpm_tutor_memory_forget"])', fill: [] } },
    { address: 'wpcpm_view=ai-mentor', selectors: [currentItem('ai-mentor'), '#wpcpm-tutor', '#wpcpm-tutor form:has(input[name="action"][value="wpcpm_tutor_memory_forget"])'], absent: ['#wpcpm-tutor li.wpcpm-ui-list__row:nth-child(2)'], texts: [['#wpcpm-tutor .wpcpm-ui-list__row .wpcpm-ui-list__name', 'Comfortable running the standalone PHP test suites']] },
    { resetTutorMemory: true, note: 'student: forget one AI Mentor memory item with JavaScript off' });
  add('student', S, 'student-memory-forget-all', 'noscript-student-memory-forget-all', 'ai-mentor',
    { submit: { form: '#wpcpm-tutor form:has(input[name="action"][value="wpcpm_tutor_memory_forget_all"])', fill: [], confirm: true } },
    { address: 'wpcpm_view=ai-mentor', selectors: [currentItem('ai-mentor'), '#wpcpm-tutor'], absent: ['#wpcpm-tutor form:has(input[name="action"][value="wpcpm_tutor_memory_forget_all"])', '#wpcpm-tutor form:has(input[name="action"][value="wpcpm_tutor_memory_forget"])'], texts: [['#wpcpm-tutor', 'AI Mentor']] },
    { resetTutorMemory: true, note: 'student: forget all AI Mentor memory through the no-script ask_first confirmation page' });
  for (const reader of [M, AM]) {
    add('mentor', reader, 'mentor-talked', `noscript-${reader}-talked`, 'overview',
      { submit: { form: 'main form.wpcpm-quiet__talked:has(input[name="action"][value="wpcpm_student_talked"])', fill: [] } },
      { address: reader === AM ? 'wpcpm_mentor={MENTOR_ID}' : '/mentor-dashboard/', selectors: [currentItem('overview'), '.wpcpm-quiet__notice .wpcpm-notes__message.is-success'], texts: [['.wpcpm-quiet__notice .wpcpm-notes__message.is-success', 'Noted. Nia Example is off the list until they go quiet again.']] },
      { resetQuiet: 'mentor', note: `${reader}: press We've already talked for a quiet mentee with JavaScript off` });
  }
  for (const reader of [S, AS]) {
    add('student', reader, 'student-talked', `noscript-${reader}-talked`, 'overview',
      { submit: { form: 'main form.wpcpm-quiet__talked:has(input[name="action"][value="wpcpm_student_talked"])', fill: [] } },
      { address: reader === AS ? 'wpcpm_student_view={STUDENT_ID}' : '/student-dashboard/', selectors: [currentItem('overview'), '.wpcpm-quiet__notice .wpcpm-notes__message.is-success'], texts: [['.wpcpm-quiet__notice .wpcpm-notes__message.is-success', reader === S ? 'Noted, thank you for letting us know.' : 'Noted. Beginner Example is off the list until they go quiet again.']] },
      { resetQuiet: 'student', note: `${reader}: press We've already talked on the quiet notice with JavaScript off` });
  }
  return out;
}

const DASH = '/administrator-dashboard/';
const ADMIN = (page, tab = '') => '/wp-admin/admin.php?page=' + page + (tab ? '&tab=' + tab : '');

// The Administrator Dashboard's cards, by the anchor key each has on the page (wpcpm-<key>), view by view
// (the plan's Tasks 9 to 17).
export const CARDS = {
  overview: { path: DASH, keys: ['mentor-applications', 'applications', 'agreements', 'requests', 'reports', 'sponsor-applications', 'sponsor-posts', 'sponsor-offers-review', 'sponsor-events', 'sponsor-agreements', 'sponsor-reports'] },
  'the-program': { path: DASH + '?wpcpm_view=reference', keys: ['sponsors', 'programs', 'mentor-engagement', 'tools'] },
};

// Each Decide panel, by its card and the words of the opener that opens it.
export const PANELS = [
  { card: 'applications', panel: 'ask', text: '^Ask a question' },
  { card: 'applications', panel: 'reject', text: '^Reject' },
  { card: 'agreements', panel: 'return', text: '^Return with a note' },
  { card: 'requests', panel: 'handled', text: '^Mark as handled' },
  { card: 'requests', panel: 'decline', text: '^Decline' },
  { card: 'sponsor-posts', panel: 'return', text: '^Return with a note' },
  { card: 'sponsor-offers-review', panel: 'return', text: '^Return with a note' },
  { card: 'sponsor-events', panel: 'return', text: '^Return with a note' },
  { card: 'sponsor-agreements', panel: 'return', text: '^Return with a note' },
  { card: 'sponsor-applications', panel: 'ask', text: '^Ask a question' },
  { card: 'sponsor-applications', panel: 'reject', text: '^Reject' },
  // The panels the shared parts' build gained (1.123.92): each shows only there.
  { card: 'sponsor-applications', panel: 'approve', text: '^Approve', after: true },
  { card: 'requests', panel: 'details-decline', text: '^Decline', item: 'details', after: true },
  { card: 'sponsor-events', panel: 'cancel-note', text: '^Cancel with a note', after: true },
  { card: 'sponsor-events', panel: 'change', text: '^Change the event', after: true },
  { card: 'sponsor-events', panel: 'cancel-event', text: '^Cancel the event', after: true },
];

// Release 2's wp-admin tabs (design 4.2), the only ones taken at 768 as well.
export const RELEASE_2_TABS = ['wpcpm-sponsors queue', 'wpcpm-sponsors agreements', 'wpcpm-mentors queue', 'wpcpm-students interests', 'wpcpm-institutions queue', 'wpcpm-institutions pipeline', 'wpcpm-institutions accounts', 'wpcpm-institutions agreements'];

/**
 * Every scene, in the order they are taken. `graduation` (gate 7, a students state with somebody pending) adds the
 * card Students waiting to graduate open alone and the two Report Cards of the pending student the state made
 * ({PENDING_STUDENT}, {PENDING_MENTOR}).
 */
export function scenes({ graduation = false } = {}) {
  const list = [];
  const add = (area, screen, state, path, how = {}) => list.push({ area, screen, state, path, ...how });

  // A. The Administrator Dashboard: each view closed and with every fold open, each card open alone, each
  // Decide panel pressed open.
  add('admin-dashboard', 'overview', 'closed', DASH, { note: 'as it loads', ...mid() });
  add('admin-dashboard', 'overview', 'all-open', DASH, { act: { open: 'main' }, ...mid() });
  add('admin-dashboard', 'students-quiet', 'closed', DASH + '?wpcpm_view=students-quiet', mid());
  add('admin-dashboard', 'students-quiet', 'all-open', DASH + '?wpcpm_view=students-quiet', { act: { open: 'main' }, ...mid(LIST_WIDTHS) });
  add('admin-dashboard', 'mentor-status-checker', 'closed', DASH + '?wpcpm_view=mentor-status-checker');
  add('admin-dashboard', 'mentor-status-checker', 'all-open', DASH + '?wpcpm_view=mentor-status-checker', { act: { open: 'main' } });
  add('admin-dashboard', 'the-program', 'closed', CARDS['the-program'].path, mid());
  add('admin-dashboard', 'the-program', 'all-open', CARDS['the-program'].path, { act: { open: 'main' }, ...mid(STACK_WIDTHS) });
  add('admin-dashboard', 'the-program', 'all-open-menu-folded', CARDS['the-program'].path, { act: { open: 'main' }, onlyWidths: FOLDED_WIDTHS, folded: true, note: 'the side menu folded (Collapse menu)' });
  add('admin-dashboard', 'cohort-timeline', 'closed', DASH + '?wpcpm_view=cohort-timeline');
  add('admin-dashboard', 'cohort-timeline', 'all-open', DASH + '?wpcpm_view=cohort-timeline', { act: { open: 'main' }, widths: STACK_WIDTHS });
  add('admin-dashboard', 'cohort-timeline', 'all-open-menu-folded', DASH + '?wpcpm_view=cohort-timeline', { act: { open: 'main' }, onlyWidths: FOLDED_WIDTHS, folded: true, note: 'the side menu folded (Collapse menu)' });
  // The view's other pages (1.123.145): it opens on Chart.
  for (const page of ['months', 'intakes']) {
    add('admin-dashboard', `cohort-timeline-${page}`, 'closed', DASH + `?wpcpm_view=cohort-timeline&wpcpm_page=${page}`);
  }
  // Settings: a page for each group of cards, as it opens and with every list and card open.
  for (const [name, at] of [['forms', ''], ['emails', '&wpcpm_settings=emails'], ['students', '&wpcpm_settings=students'], ['mentors', '&wpcpm_settings=mentors'], ['institutions', '&wpcpm_settings=institutions'], ['areas', '&wpcpm_settings=areas'], ['sponsors', '&wpcpm_settings=sponsors'], ['help', '&wpcpm_settings=help'], ['checks', '&wpcpm_settings=checks']]) {
    add('admin-dashboard', `settings-${name}`, 'closed', DASH + '?wpcpm_view=settings' + at);
    add('admin-dashboard', `settings-${name}`, 'all-open', DASH + '?wpcpm_view=settings' + at, { act: { open: 'main' }, ...(name === 'checks' ? { widths: LIST_WIDTHS } : {}) });
  }
  // Emails: the texts, one email's page read and with its boxes open, the log, and the signature and footer.
  for (const [name, at] of [['emails', ''], ['emails-one', '&wpcpm_emails_one=invite-institution'], ['emails-one-edit', '&wpcpm_emails_one=invite-institution&wpcpm_emails_do=edit'], ['emails-log', '&wpcpm_emails=log'], ['emails-footer', '&wpcpm_emails=footer']]) {
    add('admin-dashboard', name, 'closed', DASH + '?wpcpm_view=emails' + at);
  }
  // The Track Builder: the list, New track, each page of the Developer track, one of its questions, and a copy of it.
  const track = '&wpcpm_track={TRACK_LIVE}';
  for (const [name, at] of [['tracks', ''], ['tracks-new', '&wpcpm_new=1'], ['tracks-one', track], ['tracks-details', track + '&wpcpm_track_page=details'], ['tracks-questions', track + '&wpcpm_track_page=questions'], ['tracks-question', track + '&wpcpm_track_page=questions&wpcpm_question={TRACK_QUESTION}'], ['tracks-preview', track + '&wpcpm_track_page=preview'], ['tracks-publish', track + '&wpcpm_track_page=publish'], ['tracks-history', track + '&wpcpm_track_page=history'], ['tracks-copy', '&wpcpm_duplicate={TRACK_LIVE}']]) {
    add('admin-dashboard', name, 'closed', DASH + '?wpcpm_view=tracks' + at);
  }
  // Program updates: the list of updates, Notices, and one notice's own page.
  for (const [name, at] of [['updates', ''], ['updates-notices', '&wpcpm_updates=notices'], ['updates-notice', '&wpcpm_updates=notices&wpcpm_notice_for=mentor']]) {
    add('admin-dashboard', name, 'closed', DASH + '?wpcpm_view=updates' + at);
  }
  for (const [view, { path, keys }] of Object.entries(CARDS)) {
    for (const key of keys) {
      // The mentor applications are a row with no fold: its picture is the row as drawn.
      const state = key === 'mentor-applications' ? 'row' : 'card-open';
      // The sponsor agreements' Out of force rows (a long name beside its tag and Reinstate) at the widths around
      // the facts-under layout's thresholds as well.
      const extra = key === 'sponsor-agreements' ? { widths: SPONSOR_AGREEMENT_WIDTHS } : key === 'applications' ? mid() : key === 'sponsor-events' ? { widths: EVENTS_WIDTHS } : key === 'reports' || key === 'sponsor-reports' ? { widths: REPORTS_WIDTHS } : key === 'requests' ? { widths: REQUESTS_WIDTHS } : {};
      add('admin-dashboard', `${view}-${key}`, state, path, { card: key, act: { openCard: '#wpcpm-' + key }, note: `the card wpcpm-${key} open alone, with every fold inside it`, ...extra });
    }
  }
  for (const p of PANELS) {
    // Only the card's own fold opens first, so the picture differs from card-open (where every fold is open).
    // A panel of one kind of item (the request to correct a school's details) is pressed in that item.
    add('admin-dashboard', `overview-${p.card}`, `${p.panel}-panel-open`, DASH, { panelOf: p.card, panelBuild: p.after ? 'after' : '', act: { openHead: '#wpcpm-' + p.card }, press: { scope: '#wpcpm-' + p.card, text: p.text, item: p.item }, note: `the card's own fold and the ${p.item ? p.item + ' item' : 'first item'}'s ${p.panel} panel open, nothing else` });
  }
  // The Events card's third part, the program's own planner, is a fold of its own.
  add('admin-dashboard', 'overview-sponsor-events', 'plan-fold-open', DASH, { panelOf: 'sponsor-events', panelBuild: 'after', act: { openHead: '#wpcpm-sponsor-events', openFold: { text: '^Plan an event', scope: '#wpcpm-sponsor-events' } }, note: "the card's own fold and Plan an event of the program's open, nothing else" });

  // Gate 7: the card only a students state with somebody pending draws, on the new build only.
  if (graduation) {
    add('admin-dashboard', 'overview-graduation', 'card-open', DASH, { card: 'graduation', panelBuild: 'after', act: { openCard: '#wpcpm-graduation' }, note: 'the card wpcpm-graduation open alone, with every fold inside it', widths: GRADUATION_WIDTHS });
  }

  // B. The Institution Dashboard, as an Administrator viewing the invented school and as its representatives.
  add('institution-dashboard', 'admin-viewing-school', 'all-open', '/institution-dashboard/?wpcpm_institution_view={DESIGN_RECORD}', { act: { open: 'main' }, note: 'Example School of Design: agreement accepted, two students, a report drafted' });
  add('institution-dashboard', 'admin-viewing-school', 'report-draft-open', '/institution-dashboard/?wpcpm_report=2026-H1&wpcpm_institution_view={DESIGN_RECORD}', { act: { open: 'main' }, note: 'the January to June 2026 draft open for editing' });
  add('institution-dashboard', 'representative', 'all-open', '/institution-dashboard/', { login: '{DESIGN_LOGIN}', act: { open: 'main' }, note: "the school's own representative" });
  add('institution-dashboard', 'representative-agreement-in-review', 'all-open', '/institution-dashboard/', { login: '{UNIVERSITY_LOGIN}', act: { open: 'main' }, note: 'Example University, its signed agreement waiting for review' });

  // B2. The Institution Dashboard's every view for every kind of reader, all open, at the seventeen widths; each
  // Overview also as it loads. The four scenes above keep their names (the comparison needs them), so the Overview
  // all open is named by its view here.
  for (const [reader, { login, views }] of Object.entries(INSTITUTION_READERS)) {
    const school = reader === 'admin-viewing-school';
    for (const view of views) {
      const how = { reader, view, onlyWidths: INSTITUTION_WIDTHS, act: { open: 'main' } };
      if (login) how.login = login;
      // Gate B: the compact Viewing as is an Administrator's Overview as it loads; a B2 view that is a Gate B state is named for it.
      if (view === 'overview') add('institution-dashboard', `${reader}-overview`, 'closed', institutionPath(view, school), { ...how, act: undefined, note: 'the Overview as it loads, nothing opened' });
      const gateB = B2_STATES[`${reader} ${view}`];
      add('institution-dashboard', `${reader}-${view}`, 'all-open', institutionPath(view, school), { ...how, ...(gateB ? { gateB, who: reader } : {}), note: `${reader}: the ${view} view, every fold and panel open` });
      for (const page of (reader === 'tutor' ? [] : INSTITUTION_PAGES[view] || [])) {
        add('institution-dashboard', `${reader}-${view}-${page}`, 'all-open', institutionPath(view, school, page), { ...how, expect: { selectors: [currentItem(view), currentPage(page)] }, note: `${reader}: the ${view} view's page ${page}, every fold and panel open` });
      }
    }
  }
  // An Administrator whose address names no school: the choice, on the Overview and on a view that must be kept.
  add('institution-dashboard', 'admin-no-school-choose-an-institution', 'all-open', institutionPath('overview'), { reader: 'admin-no-school', view: 'overview', choice: true, onlyWidths: INSTITUTION_WIDTHS, act: { open: 'main' }, note: 'no school named: "Choose an institution"' });
  add('institution-dashboard', 'admin-no-school-choice-keeps-students', 'all-open', institutionPath('students'), { reader: 'admin-no-school', view: 'students', choice: true, onlyWidths: INSTITUTION_WIDTHS, act: { open: 'main' }, note: 'no school named, on ?wpcpm_view=students: the choice keeps the view' });
  // The old addresses, each of which must land on its view (the snapper asserts `expect`).
  add('institution-dashboard', 'students-card', 'old-address', INSTITUTION_PAGE + '?wpcpm_institution_student={DESIGN_STUDENT}', { login: '{DESIGN_LOGIN}', expect: { selectors: [currentItem('students'), '.wpcpm-ui-item__head', '[data-wpcpm-report]'] }, act: { open: 'main' }, note: "a student's card by the address before the frame (the design school's first student, an account since Gate B): it is drawn on Students (the address is not rewritten)" });
  add('institution-dashboard', 'reports-draft', 'old-address', INSTITUTION_PAGE + '?wpcpm_report=2026-H1&wpcpm_institution_view={DESIGN_RECORD}', { expect: { selectors: [currentItem('reports'), '#wpcpm-report'] }, act: { open: 'main' }, note: 'the January to June 2026 draft by the address before the frame (an Administrator viewing the school); it is drawn on Semester reports (the address is not rewritten)' });
  add('institution-dashboard', 'enroll-hash', 'old-address', INSTITUTION_PAGE + '#wpcpm-import', { login: '{DESIGN_LOGIN}', expect: { address: 'wpcpm_view=enroll', selector: '#wpcpm-import', wait: true }, act: { open: 'main' }, note: 'the bare page with #wpcpm-import: the script moves it to Enroll students, the scene waits for the address' });
  // A batch by the address before the frame (the design school's newest enrollment list): drawn on Enroll students.
  add('institution-dashboard', 'batch-enroll', 'old-address', INSTITUTION_PAGE + '?wpcpm_batch={DESIGN_BATCH}', { login: '{DESIGN_LOGIN}', expect: { selectors: [currentItem('enroll'), '#wpcpm-import'] }, act: { open: 'main' }, note: "a batch by the address before the frame; it is drawn on Enroll students (the address is not rewritten)" });
  // A view the reader may not open, asked for by its address: the Overview is drawn instead.
  add('institution-dashboard', 'locked-asks-students', 'refused-view', INSTITUTION_PAGE + '?wpcpm_view=students', { login: '{UNIVERSITY_LOGIN}', expect: { selectors: [currentItem('overview')] }, act: { open: 'main' }, note: 'a locked school (its copy in review) asks for Students: the Overview is drawn' });
  add('institution-dashboard', 'tutor-asks-enroll', 'refused-view', INSTITUTION_PAGE + '?wpcpm_view=enroll', { login: '{DESIGN_TUTOR_LOGIN}', expect: { selectors: [currentItem('overview')] }, act: { open: 'main' }, note: 'a tutor asks for Enroll students: the Overview is drawn' });
  // The Institution guide and one update, for a representative and for an Administrator viewing the school. The
  // guide is some 40,000px tall: its first 2,400px.
  for (const [who, login, school] of [['representative', '{DESIGN_LOGIN}', ''], ['administrator-viewing', '', '?wpcpm_institution_view={DESIGN_RECORD}']]) {
    const how = { onlyWidths: INSTITUTION_WIDTHS, ...(login ? { login } : {}) };
    add('institution-pages', `guide-${who}`, 'as-loaded', '/institution-guide/' + school, { ...how, viewportOnly: true, firstPx: 2400, note: 'the Institution guide in the frame (its first 2400px)' });
    // The Administrator's address is the update's own with the school named: a whole path of its own ({..._VIEWING_PATH}).
    add('institution-pages', `update-${who}`, 'as-loaded', login ? '{INSTITUTION_UPDATES_PATH}' : '{INSTITUTION_UPDATES_VIEWING_PATH}', { ...how, note: 'the newest update institutions read, in the frame' });
  }

  // C2. Gate B: every open state of the gate's list B2 does not take already, for each reader who can see it, at the
  // seventeen widths, each proving its view and its state (`expect`), and taken on the new build only.
  for (const g of gateScenes()) {
    const view = GATE_B_STATES[g.key];
    const r = GATE_B_READERS[g.who];
    add('institution-dashboard', `${g.who}-${g.key}`, g.state, gatePath(view, g.who, g.args), {
      gateB: g.key, who: g.who, ...(r.login ? { login: r.login } : {}), ...(g.act ? { act: g.act } : {}), onlyWidths: INSTITUTION_WIDTHS, panelBuild: 'after',
      expect: { selectors: [currentItem(view), ...g.opens], ...(g.texts ? { texts: g.texts } : {}), ...(g.absent ? { absent: g.absent } : {}) }, note: `Gate B, ${g.key}: ${g.who}`,
    });
  }

  // C3. Gate B, no script (fix round 1): a browser context with JavaScript off (`noScript`, snap.mjs), at 390, 768 and 1280.
  // Each view of the representative and of an Administrator viewing the school as it loads (nothing can be pressed: the
  // picture is what a reader without script gets, every fold as the server draws it); the Viewing as select with its Show;
  // and one refusal of each form kind, posted with no script through the same act.refuse (the form posts as a browser
  // with no script posts it, and the refusal's page is the picture).
  for (const reader of ['representative', 'admin-viewing-school']) {
    const { login, views } = INSTITUTION_READERS[reader];
    for (const view of views) {
      add('institution-dashboard', `noscript-${reader}-${view}`, 'as-loaded', institutionPath(view, reader === 'admin-viewing-school'), { noScript: true, who: reader, view, ...(login ? { login } : {}), onlyWidths: NOSCRIPT_WIDTHS, note: `${reader}: the ${view} view as it loads with JavaScript off` });
    }
  }
  add('institution-dashboard', 'noscript-admin-viewing-school-viewing-as', 'as-loaded', gatePath('overview', 'admin-viewing-school'), { noScript: true, gateB: 'viewing-as', who: 'admin-viewing-school', onlyWidths: NOSCRIPT_WIDTHS, panelBuild: 'after', expect: { selectors: [currentItem('overview'), VIEWING, VIEWING_SHOW] }, note: 'the Viewing as select and its Show, with JavaScript off' });
  for (const key of Object.keys(REFUSALS)) {
    const view = GATE_B_STATES[key];
    const r = REFUSALS[key];
    add('institution-dashboard', `noscript-representative-${key}`, 'refused', gatePath(view, 'representative', key === 'student-correct-refused' ? STUDENT : {}), { noScript: true, gateB: key, who: 'representative', login: GATE_B_READERS.representative.login, act: { refuse: { form: r.form, fill: r.fill } }, onlyWidths: NOSCRIPT_WIDTHS, panelBuild: 'after', expect: { selectors: [currentItem(view), r.problem, r.invalid] }, note: `${key}, posted with JavaScript off` });
  }

  // Every Institution Dashboard scene of the seventeen widths (each reader's views all open, the choice, the guide and the
  // update, Gate B's states) again at 1110 and 1200 with the menu folded, as Collapse menu leaves it.
  for (const s of list.filter(x => (x.reader || x.gateB || x.area === 'institution-pages') && x.state !== 'closed' && x.onlyWidths === INSTITUTION_WIDTHS)) {
    list.push({ ...s, state: s.state + '-menu-folded', onlyWidths: FOLDED_WIDTHS, folded: true, note: s.note + '; the side menu folded (Collapse menu)' });
  }

  // C. Every Sponsor Dashboard view, as the copy holds it (the first sponsor, names replaced).
  for (const [v, label] of [['', 'overview'], ['sponsorship', 'your-sponsorship'], ['offers', 'offers'], ['reached', 'students-reached'], ['mentors', 'mentors-to-sponsor'], ['company', 'your-company'], ['agreement', 'agreement']]) {
    add('sponsor-dashboard', label, 'all-open', '/sponsor-dashboard/' + (v ? `?wpcpm_view=${v}` : ''), { act: { open: 'main' }, note: "the copy's first sponsor (scrubbed, names replaced)" });
  }
  // The other pages of Your sponsorship (1.123.145). A page the sponsor has not got shows the first.
  for (const page of ['events', 'reports', 'badge']) {
    add('sponsor-dashboard', `your-sponsorship-${page}`, 'all-open', `/sponsor-dashboard/?wpcpm_view=sponsorship&wpcpm_page=${page}`, { act: { open: 'main' }, note: "the copy's first sponsor (scrubbed, names replaced); its first page where it has no such page" });
  }

  // The Report Cards' available views are read again by fill() from the seed lookups.
  const reportReaders = [
    ['mentor', 'mentor', MENTOR_VIEWS, '{MENTOR_LOGIN}'],
    ['admin-viewing-mentor', 'mentor', MENTOR_VIEWS.slice(0, 4)],
    ['admin-no-mentor', 'mentor', ['overview']],
    ['student', 'student', STUDENT_VIEWS, '{STUDENT_LOGIN}'],
    ['admin-viewing-student', 'student', STUDENT_VIEWS.slice(0, 5)],
    ['admin-no-student', 'student', ['overview']],
  ];
  for (const [reader, audience, views, login] of reportReaders) {
    for (const view of views) {
      const args = [];
      if (view !== 'overview') args.push('wpcpm_view=' + view);
      if (reader.startsWith('admin-viewing')) args.push(audience === 'mentor' ? 'wpcpm_mentor={MENTOR_ID}' : 'wpcpm_student_view={STUDENT_ID}');
      const path = `/${audience}-dashboard/` + (args.length ? '?' + args.join('&') : '');
      for (const state of ['closed', 'all-open']) {
        add(`${audience}-report-card`, `${reader}-${view}`, state, path, {
          reportCard: true, reader, view, login, choice: reader.startsWith('admin-no'), onlyWidths: REPORT_CARD_WIDTHS,
          expect: { selectors: [reader.startsWith('admin-no') ? `select[name="${audience === 'mentor' ? 'wpcpm_mentor' : 'wpcpm_student_view'}"]` : currentItem(view)] },
          ...(state === 'all-open' ? { act: { open: 'main' } } : {}),
        });
      }
    }
  }
  for (const [audience, screen, path, view, card, wait] of [
    ['mentor', 'student-old-address', '/mentor-dashboard/?wpcpm_student={MENTEE_RECORD}#wpcpm-student-{MENTEE_RECORD}', 'students', '#wpcpm-student-{MENTEE_RECORD}', false],
    ['mentor', 'month-old-address', '/mentor-dashboard/?wpcpm_month=2026-12', 'calls', '#wpcpm-calls', false],
    ['student', 'month-old-address', '/student-dashboard/?wpcpm_month=2026-12', 'mentor', '#wpcpm-calls', false],
    ['mentor', 'availability-old-address', '/mentor-dashboard/#wpcpm-availability', 'availability', '#wpcpm-availability', true],
    ['student', 'report-old-address', '/student-dashboard/#wpcpm-report-form', 'report', '#wpcpm-report-form', true],
  ]) {
    add(`${audience}-report-card`, screen, 'old-address', path, {
      reportCard: true, reader: audience, view, login: audience === 'mentor' ? '{MENTOR_LOGIN}' : '{STUDENT_LOGIN}',
      onlyWidths: REPORT_CARD_WIDTHS, act: { open: 'main' },
      expect: { selectors: [currentItem(view), card], ...(wait ? { wait: true, address: 'wpcpm_view=' + view } : {}) },
    });
  }
  for (const audience of ['mentor', 'student']) {
    const login = audience === 'mentor' ? '{MENTOR_LOGIN}' : '{STUDENT_LOGIN}';
    add('report-card-pages', `${audience}-guide`, 'as-loaded', `/${audience}-guide/`, { login, onlyWidths: REPORT_CARD_WIDTHS, viewportOnly: true, firstPx: 2400, expect: { selector: '.wpcpm-frame' } });
    add('report-card-pages', `${audience}-update`, 'as-loaded', audience === 'mentor' ? '{MENTOR_UPDATE_PATH}' : '{STUDENT_UPDATE_PATH}', { login, onlyWidths: REPORT_CARD_WIDTHS, expect: { selector: '.wpcpm-frame' } });
  }

  // D. Both Report Cards, as the Administrator viewing the second entry of the Viewing as list.
  add('mentor-report-card', 'admin-viewing-mentor', 'all-open', '/mentor-dashboard/', { act: { pick: 'select[name="wpcpm_mentor"]', open: 'main' } });
  add('student-report-card', 'admin-viewing-student', 'all-open', '/student-dashboard/', { act: { pick: 'select[name="wpcpm_student_view"]', open: 'main' } });
  // 1.123.99: the fold "Plan a group session" opened on a mentor's own Mentor Report Card (its summary pressed, nothing
  // posted), for the invented mentor with a meeting link set and for the one with none, at the Institution Dashboard's
  // seventeen widths. The fold and its form are drawn by both builds; the line over the first field by the new one alone.
  for (const [who, login] of [['link', '{PLANNER_LINK_LOGIN}'], ['none', '{PLANNER_NONE_LOGIN}']]) {
    add('mentor-report-card', `planner-${who}`, 'fold-open', '/mentor-dashboard/?wpcpm_view=calls', { login, planner: true, onlyWidths: INSTITUTION_WIDTHS, act: { openFold: { text: '^Plan a group session', scope: '.wpcpm-calls' } }, expect: { selectors: ['details.wpcpm-sessions__new[open] form.wpcpm-sessions__form'] }, note: `1.123.99: the planner open, the mentor ${who === 'link' ? 'with a meeting link set' : 'with no meeting link'}` });
  }
  // Both Report Cards as they are today, with the seed's content (seed-states.php, `report-cards`): the planner's mentor
  // Linden Example with three current students and a past one, and Drew Example, one of them. Each as its own reader and as
  // an Administrator viewing it; a fold opened only by pressing its summary, nothing posted.
  add('mentor-report-card', 'today-mentor', 'as-loaded', '/mentor-dashboard/', { login: '{PLANNER_LINK_LOGIN}', note: 'the mentor on their own card, as it loads' });
  add('mentor-report-card', 'today-mentor', 'mentee-open', '/mentor-dashboard/?wpcpm_view=students', { login: '{PLANNER_LINK_LOGIN}', act: { openFold: { text: 'Drew Example', scope: 'main' } }, note: "Drew Example's row opened, its Report form fold left closed" });
  add('mentor-report-card', 'today-admin-viewing-mentor', 'as-loaded', '/mentor-dashboard/?wpcpm_mentor={PLANNER_LINK_ID}', { note: 'an Administrator viewing the mentor, as it loads' });
  add('student-report-card', 'today-student', 'as-loaded', '/student-dashboard/', { login: '{DREW_LOGIN}', note: 'the student on their own card, as it loads' });
  add('student-report-card', 'today-student', 'report-open', '/student-dashboard/?wpcpm_view=report', { login: '{DREW_LOGIN}', act: { openFold: { text: '.', scope: 'details.wpcpm-report__disclosure' } }, note: 'the Report form fold opened' });
  add('student-report-card', 'today-admin-viewing-student', 'as-loaded', '/student-dashboard/?wpcpm_student_view={DREW_ID}', { note: 'an Administrator viewing the student, as it loads' });
  if (graduation) {
    add('student-report-card', 'admin-viewing-pending-student', 'all-open', '/student-dashboard/?wpcpm_student_view={PENDING_STUDENT}', { act: { open: 'main' }, note: 'the pending student the state made, Riley Example' });
    add('mentor-report-card', 'admin-viewing-pending-mentor', 'all-open', '/mentor-dashboard/?wpcpm_mentor={PENDING_MENTOR}', { act: { open: 'main' }, note: "the pending student's mentor, Harper Example" });
  }

  // Both Report Cards on the shared parts: open states, refusals, long words, folded menu and no-script.
  list.push(...reportCardStageBScenes(list));

  // E. Every wp-admin tab of every plugin screen, and the open states the releases change.
  for (const t of ['queue', 'pipeline', 'accounts', 'reports', 'agreements', 'sync']) add('wpadmin', `institutions-${t}`, 'default', ADMIN('wpcpm-institutions', t));
  add('wpadmin', 'institutions-accounts', 'manage-members', ADMIN('wpcpm-institutions', 'accounts') + '&wpcpm_institution={DESIGN_RECORD}', { note: 'Manage members of Example School of Design' });
  add('wpadmin', 'institutions-agreements', 'revoke-open', ADMIN('wpcpm-institutions', 'agreements'), { act: { openFold: { text: 'revoke', scope: '#wpbody-content' } }, note: "the accepted agreement's revoke fold open" });
  for (const t of ['queue', 'sponsors', 'accounts', 'offers', 'interests', 'reports', 'agreements', 'listing']) add('wpadmin', `sponsors-${t}`, 'default', ADMIN('wpcpm-sponsors', t));
  add('wpadmin', 'sponsors-agreements', 'record-row-open', ADMIN('wpcpm-sponsors', 'agreements'), { press: { scope: '#wpbody-content', text: '^Record a signed copy$' }, note: "the first row's form open" });
  add('wpadmin', 'sponsors-agreements', 'revoke-row-open', ADMIN('wpcpm-sponsors', 'agreements'), { press: { scope: '#wpbody-content', text: '^Revoke$' }, note: "the in-force row's Revoke open" });
  for (const t of ['queue', 'accounts', 'engagement', 'sync']) add('wpadmin', `mentors-${t}`, 'default', ADMIN('wpcpm-mentors', t));
  add('wpadmin', 'mentors-queue', 'ask-panel-open', ADMIN('wpcpm-mentors', 'queue'), { press: { scope: '#wpbody-content', text: '^Ask for more information$' }, note: 'Ask for more information pressed' });
  for (const t of ['accounts', 'registrations', 'interests', 'sync']) add('wpadmin', `students-${t}`, 'default', ADMIN('wpcpm-students', t));
  for (const t of ['connection', 'security', 'mail', 'advanced']) add('wpadmin', `settings-${t}`, 'details-open', ADMIN('wpcpm-settings', t), { act: { openFirst: '#wpbody-content' }, note: 'the first Details fold open' });

  // F. The Administrator guide's first screen (the page is far taller than any picture).
  add('guide', 'top', 'first-screen', '/administrator-guide/', { viewportOnly: true });
  // A job of the guide with its notes, as the audit took it: the section from its heading to the next one.
  add('guide', 'job-a-school-applied', 'with-notes', '/administrator-guide/', { act: { reveal: '#a-school-applied' }, section: '#a-school-applied', note: 'the job "A school applied", from its heading to the next heading of its level' });

  // G. The two pages the switch of the shared parts turned on, as an Administrator, inside the dashboard's frame:
  // the Administrator guide and the newest Program update (its address is the copy's: {UPDATES_PATH}).
  // The guide is some 40,000px tall: its first 2,400px, where the frame, the contents and the first jobs are.
  add('admin-pages', 'guide', 'as-loaded', '/administrator-guide/', { viewportOnly: true, firstPx: 2400, note: 'the Administrator guide in the frame, as it loads (its first 2400px)' });
  // Their "On this page" list is a button the script shows where the list is folded (a narrow main area), not a
  // details fold: it is pressed where it is shown; on a wide window the list is drawn open and nothing is pressed.
  add('admin-pages', 'guide', 'contents-open', '/administrator-guide/', { press: { scope: '.wpcpm-guide__contents', text: '^On this page', ifShown: true }, viewportOnly: true, firstPx: 2400, note: 'On this page pressed open where it is folded; drawn open on a wide window (its first 2400px)' });
  add('admin-pages', 'program-updates', 'as-loaded', '{UPDATES_PATH}', { note: 'the newest Program update in the frame, as it loads' });
  // The updates page's list is headed by its own name, Program updates.
  add('admin-pages', 'program-updates', 'fold-open', '{UPDATES_PATH}', { press: { scope: '.wpcpm-guide__contents', text: '^Program updates', ifShown: true }, note: 'the Program updates list pressed open where it is folded; drawn open on a wide window' });

  // No-script form submissions that write to ui-ready: placed last, after every scene that reads the seed as it was.
  list.push(...reportCardNoScriptWriteScenes());

  for (const s of list) {
    if (s.area !== 'wpadmin') continue;
    const q = new URLSearchParams(s.path.split('?')[1] || '');
    if (RELEASE_2_TABS.includes(`${q.get('page')} ${q.get('tab')}`)) s.tablet = true;
  }
  return list;
}

/** The box of a section: from its heading's top to the next heading of the same level or higher (page coordinates). */
export async function sectionBox(page, selector) {
  return page.evaluate(sel => {
    const h = document.querySelector(sel);
    if (!h) return null;
    const level = Number((h.tagName.match(/^H(\d)$/) || [0, 6])[1]);
    const all = [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')];
    const next = all.slice(all.indexOf(h) + 1).find(e => Number(e.tagName[1]) <= level && e.getBoundingClientRect().height > 0);
    const top = Math.max(0, h.getBoundingClientRect().top + scrollY - 16);
    const bottom = next ? next.getBoundingClientRect().top + scrollY - 8 : document.documentElement.scrollHeight;
    return { y: Math.floor(top), height: Math.ceil(bottom - top) };
  }, selector);
}

/**
 * In the page, handed the emulated window's width (never innerWidth: under phone emulation Chrome widens the
 * layout viewport to a page that is too wide, so innerWidth grows with the fault): the page's scrollWidth, every
 * card wider than its container's content box, and every element of a card or of the main area that ends past
 * its card's edge or past the window, the outermost of each run only (its parent ends inside), and nothing
 * inside a box that clips or scrolls sideways, a fixed box or a screen reader's text.
 */
export function overflowFacts(width) {
  const W = Number(width) || innerWidth;
  const desc = e => (e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (typeof e.className === 'string' && e.className.trim() ? '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.') : '') + ' "' + (e.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 40) + '"');
  const shown = e => { const r = e.getBoundingClientRect(); const c = getComputedStyle(e); return r.width > 0 && r.height > 0 && c.visibility !== 'hidden' && c.position !== 'fixed' && !e.closest('.screen-reader-text, [hidden], details:not([open]) > :not(summary)'); };
  const clips = e => getComputedStyle(e).overflowX !== 'visible';
  const clippedBetween = (e, top) => { for (let p = e.parentElement; p && p !== top; p = p.parentElement) if (clips(p)) return true; return false; };
  const contentRight = e => { const r = e.getBoundingClientRect(); const c = getComputedStyle(e); return r.right - parseFloat(c.paddingRight) - parseFloat(c.borderRightWidth); };
  const out = { scrollWidth: document.documentElement.scrollWidth, width: W, lines: [] };
  const cards = [...document.querySelectorAll('.wpcpm-ui-fold-card, .wpcpm-group, .wpcpm-sponsor__card, .wpcpm-card')].filter(c => shown(c) && !c.parentElement.closest('.wpcpm-ui-fold-card, .wpcpm-group, .wpcpm-sponsor__card, .wpcpm-card'));
  for (const card of cards) {
    const cr = card.getBoundingClientRect();
    const limit = contentRight(card.parentElement);
    if (cr.right > limit + 1) out.lines.push({ kind: 'OVERFLOW', what: 'card', el: desc(card), right: Math.round(cr.right), limit: Math.round(limit) });
    let n = 0;
    for (const e of card.querySelectorAll('*')) {
      if (n >= 4) break;
      if (!shown(e) || clippedBetween(e, card)) continue;
      const r = e.getBoundingClientRect();
      if (r.right <= cr.right + 1) continue;
      const p = e.parentElement;
      if (p !== card && p.getBoundingClientRect().right > cr.right + 1 && !clips(p)) continue; // the outermost of a run only
      out.lines.push({ kind: 'OVERFLOW', what: 'past its card', el: desc(e), right: Math.round(r.right), limit: Math.round(cr.right), card: desc(card).slice(0, 60) });
      n++;
    }
  }
  // Gate 6: every cell of a stacked table (a row not drawn as a table row: its header, its pairs, its action
  // line) whose content is wider than its box, or whose text's right edge passes the left edge of the next pair
  // on its line. A cell inside a closed fold or a hidden cell is not read.
  const textBox = el => {
    const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    let l = Infinity, r = -Infinity, node;
    while ((node = w.nextNode())) {
      if (!node.textContent.trim() || node.parentElement.closest('.screen-reader-text')) continue;
      const range = document.createRange(); range.selectNodeContents(node);
      for (const q of range.getClientRects()) if (q.width >= 0.5) { l = Math.min(l, q.left); r = Math.max(r, q.right); }
    }
    return r > l ? { left: l, right: r } : null;
  };
  let cellLines = 0;
  for (const tr of document.querySelectorAll('table.wpcpm-ui-table tr')) {
    if (cellLines >= 40) break;
    if (!shown(tr) || getComputedStyle(tr).display === 'table-row' || tr.parentElement.tagName === 'THEAD') continue;
    const cells = [...tr.children].filter(c => shown(c) && getComputedStyle(c).display !== 'none');
    cells.forEach((c, i) => {
      if (c.scrollWidth > c.clientWidth + 1) { out.lines.push({ kind: 'CELL', what: 'content wider than its box', el: desc(c), right: c.scrollWidth, limit: c.clientWidth, card: desc(tr).slice(0, 60) }); cellLines++; return; }
      const t = textBox(c);
      if (!t) return;
      const r = c.getBoundingClientRect();
      for (const o of cells.slice(i + 1)) {
        const q = o.getBoundingClientRect();
        if (Math.min(r.bottom, q.bottom) - Math.max(r.top, q.top) <= 1 || q.left < r.left) continue; // not on its line, or not after it
        if (t.right > q.left + 0.5 && t.left < q.left) { out.lines.push({ kind: 'CELL', what: 'text into the next pair', el: desc(c), right: Math.round(t.right), limit: Math.round(q.left), card: desc(tr).slice(0, 60) }); cellLines++; }
        break;
      }
    });
  }
  const main = document.querySelector('main') || document.body;
  let n = 0;
  for (const e of main.querySelectorAll('*')) {
    if (n >= 6) break;
    if (!shown(e) || clippedBetween(e, main)) continue;
    const r = e.getBoundingClientRect();
    if (r.right <= W + 1) continue;
    const p = e.parentElement;
    if (p && p !== main && p.getBoundingClientRect().right > W + 1 && !clips(p)) continue;
    if (out.lines.some(l => l.el === desc(e))) continue;
    out.lines.push({ kind: 'OVERFLOW', what: 'past the window', el: desc(e), right: Math.round(r.right), limit: W });
    n++;
  }
  return out;
}

/** The lines the overflow check writes for one picture: `H-SCROLL` when the page is wider than the window, one `OVERFLOW` per element; none when nothing is wider. */
export function overflowLines(file, facts) {
  const lines = [];
  if (facts.scrollWidth > facts.width) lines.push(`H-SCROLL ${file}: the page is ${facts.scrollWidth}px wide in a ${facts.width}px window`);
  for (const l of facts.lines || []) {
    if (l.kind === 'CELL') lines.push(`CELL ${file}: ${l.what}: ${l.el} ${l.what === 'text into the next pair' ? 'ends at' : 'is'} ${l.right}px, ${l.what === 'text into the next pair' ? 'the next pair begins at' : 'its box'} ${l.limit}px (row ${l.card})`);
    else lines.push(`OVERFLOW ${file}: ${l.what}: ${l.el} ends at ${l.right}px, its limit ${l.limit}px${l.card ? ' (card ' + l.card + ')' : ''}`);
  }
  return lines;
}

/**
 * What Gate B measures, from what measure.mjs collects on a page (its `raw`): the parts' buttons (`.wpcpm-btn`,
 * WPCPM_UI::button(), class-wpcpm-ui.php:166) all of one height; the card fold heads 56px (the shell's card fold,
 * `.wpcpm-ui-fold-card > .wpcpm-ui-fold > .wpcpm-ui-fold__head`, class-wpcpm-dashboard-card.php:668-680) and the inner fold
 * heads 44px (`.wpcpm-ui-fold--inner > summary.wpcpm-ui-fold__head`, class-wpcpm-ui.php:1081-1082); the parts' boxes
 * (`.wpcpm-ui-field__control`, field() and the combo's select, class-wpcpm-ui.php:508) all of one height, a text area
 * aside; and no row action (`.wpcpm-ui-list__act`, class-wpcpm-ui.php:1474) drawn with a border.
 */
// Each measure's test of one element, shared by gateMeasures() and gateWhy().
// The Overview's rows carry the one secondary button the design gives them (design 5): that one is not a bordered row
// action. Any other bordered one is, a second one on such a row too (Gate B's fix round).
const bordered = a => a.border > 0 && !(a.overview && a.secondary && a.alone);
// A card head is 56px; under 800px of main area its stacked form is 70px (Gate B's fix round: the parts' narrow form),
// and a head of one line, with no phrase and no tag, stays 56px there (round 2, F8; `words` false).
const cardHeadOk = h => h.h === (h.narrow && h.words !== false ? 70 : 56);
// An inner fold head of words is 44px in the one-row form, its second piece on the title's line (round 2, F1): under
// the title there only when the line has no room for both. Otherwise, and in the stacked form, it is its text
// column's lines and the head's padding (66px with a second piece stacked). A head that holds a photo is the photo
// and the head's own padding, the same above and below its content, and nothing touches the edge (Gate B, B3,
// ruled): 68px, or its stacked lines.
const innerHeadOk = h => {
  if (h.photo) return h.photo.above === h.photo.below && h.photo.above >= 8;
  if (h.lead === undefined) return h.h === 44;
  if (h.second && h.second.under && h.second.fits && !h.stacked) return false;
  // The parts' padding, 12px above and below (round 3, R1: the box model makes any head its lead plus its padding),
  // and a lead that is its lines: 20px each, and 2px between the title and a second piece drawn under it.
  const lines = h.lines === undefined ? Math.round((h.lead - (h.second && h.second.under ? 2 : 0)) / 20) : h.lines;
  const lead = 20 * lines + (h.second && h.second.under ? 2 : 0);
  // In the stacked form a status tag is the line under the text column (parts.css, task V1 ruling 1): the grid's 6px
  // row gap and the tag's 22px are part of the head (Gate B, 17 Dec retake). Only there: in the wide form the tag is on
  // the head's one row, so a tag under the title is off (Codex, rvgb1 finding 1).
  const tag = h.tagUnder ? (h.stacked && 6 === h.tagUnder.gap && 22 === h.tagUnder.h ? 28 : NaN) : 0;
  return 24 === h.pad && h.lead === lead && Math.round(h.h) === h.lead + tag + h.pad;
};
const partsButtons = r => (r.buttons || []).filter(b => b.parts);
const partsFields = r => (r.fields || []).filter(f => f.parts && f.tag !== 'textarea');

export function gateMeasures(r) {
  const nums = a => [...new Set(a)].sort((x, y) => x - y);
  const buttonHeights = nums(partsButtons(r).map(b => b.h));
  const cards = (r.heads || []).filter(h => h.kind === 'card');
  const cardHeads = nums(cards.map(h => h.h));
  const inner = (r.heads || []).filter(h => h.kind === 'inner');
  const innerHeads = nums(inner.map(h => h.h));
  const fieldHeights = nums(partsFields(r).map(f => f.h));
  const rowActionBorders = (r.rowActions || []).filter(bordered).length;
  return {
    buttonHeights, oneButtonHeight: buttonHeights.length <= 1,
    cardHeads, cardHeads56: cards.every(cardHeadOk),
    innerHeads, innerHeads44: inner.every(innerHeadOk),
    fieldHeights, oneFieldHeight: fieldHeights.length <= 1,
    rowActionBorders, rowActionsBorder0: 0 === rowActionBorders,
  };
}

/**
 * The elements behind each Gate B measure that is OFF in one page's collect() (gateMeasures()), so a run names what to
 * fix: the parts' buttons and boxes off the page's most common height (40px when no height is the most common), the card
 * and inner fold heads that miss their rule, and the bordered row actions. Each element as collect() describes it, with
 * its height (or border); at most 12 of each. An empty object when every measure holds.
 */
export function gateWhy(r) {
  const g = gateMeasures(r);
  const mode = list => {
    const n = new Map();
    for (const x of list) n.set(x, (n.get(x) || 0) + 1);
    const top = [...n.entries()].sort((a, b) => b[1] - a[1] || Math.abs(a[0] - 40) - Math.abs(b[0] - 40));
    return top.length > 1 && top[0][1] === top[1][1] ? 40 : (top[0] || [40])[0];
  };
  const cap = a => a.slice(0, 12);
  const why = {};
  if (!g.oneButtonHeight) {
    const m = mode(partsButtons(r).map(b => b.h));
    why.btn = cap(partsButtons(r).filter(b => b.h !== m).map(b => `${b.h} ${b.el}`));
  }
  if (!g.cardHeads56) why.card = cap((r.heads || []).filter(h => h.kind === 'card' && !cardHeadOk(h)).map(h => `${h.h} ${h.el}`));
  if (!g.innerHeads44) why.inner = cap((r.heads || []).filter(h => h.kind === 'inner' && !innerHeadOk(h)).map(h => `${h.h} ${h.el}`));
  if (!g.oneFieldHeight) {
    const m = mode(partsFields(r).map(f => f.h));
    why.field = cap(partsFields(r).filter(f => f.h !== m).map(f => `${f.h} ${f.el}`));
  }
  if (!g.rowActionsBorder0) why.rowbd = cap((r.rowActions || []).filter(bordered).map(a => `${a.border} ${a.el}`));
  return why;
}

/** A scene's file name at a size, without the extension. */
export function fileName(scene, size) {
  return `${scene.area}-${scene.screen}-${scene.state}-${size.width}`.toLowerCase().replace(/[^a-z0-9-]+/g, '-');
}

/**
 * Whether a scene is taken at a size: a scene with onlyWidths at those alone; 768 for release 2's wp-admin tabs
 * when --sizes lists it, and for a scene whose own widths name it; any other width when the run's --sizes lists it (`base`, 1280 and 390 by default) or the scene's own
 * widths do.
 */
export function takenAt(scene, size, base = [1280, 390]) {
  if (scene.onlyWidths) return scene.onlyWidths.includes(size.width);
  if (size.width === 768) return (base.includes(768) && !!scene.tablet) || (scene.widths || []).includes(768);
  return base.includes(size.width) || (scene.widths || []).includes(size.width);
}

/** What a context needs before the scene's page loads: the frame's menu folded, as its own stored state. */
export async function prepare(context, scene) {
  if (scene.folded) await context.addInitScript(() => { try { localStorage.setItem('wpcpm-frame-folded', '1'); } catch {} });
}

/** The scene with its tokens filled; null when a token has no value on this copy. */
export function fill(scene, values) {
  // null: the plugin has no view lists (the base of a comparison), so the view is taken as that plugin draws the address.
  if (scene.reportCard && !scene.choice && values.REPORT_CARD_VIEWS !== null && !(values.REPORT_CARD_VIEWS?.[scene.reader] || []).includes(scene.view)) return null;
  let missing = false;
  const sub = s => (typeof s === 'string' ? s.replace(/\{([A-Z_]+)\}/g, (m, k) => { if (!values[k]) missing = true; return k.endsWith('_PATH') ? String(values[k] || '') : encodeURIComponent(values[k] || ''); }) : s); // a _PATH token is a whole path
  const out = { ...scene, path: sub(scene.path), login: sub(scene.login) };
  if (scene.act && (scene.act.submit || scene.act.refuse)) {
    const subPost = p => ({
      ...p,
      form: sub(p.form),
      ...(p.submit ? { submit: sub(p.submit) } : {}),
      ...(p.fill ? { fill: p.fill.map(([sel, val, how]) => (how === undefined ? [sub(sel), sub(val)] : [sub(sel), sub(val), how])) } : {}),
    });
    out.act = {
      ...scene.act,
      ...(scene.act.submit ? { submit: subPost(scene.act.submit) } : {}),
      ...(scene.act.refuse ? { refuse: subPost(scene.act.refuse) } : {}),
    };
  }
  if (scene.expect) out.expect = {
    ...scene.expect,
    ...(scene.expect.address ? { address: sub(scene.expect.address) } : {}),
    ...(scene.expect.selector ? { selector: sub(scene.expect.selector) } : {}),
    ...(scene.expect.selectors ? { selectors: scene.expect.selectors.map(sub) } : {}),
    ...(scene.expect.absent ? { absent: scene.expect.absent.map(sub) } : {}),
    ...(scene.expect.texts ? { texts: scene.expect.texts.map(([sel, words]) => [sub(sel), sub(words)]) } : {}),
  };
  return missing ? null : out;
}

/**
 * Why a loaded page is an error page and never a picture of the screen, or '' when it is not: an answer of 400
 * or more (the proxy's 502 after a database restore among them), the proxy's own error page, WordPress's
 * wp_die() page (body#error-page) or its critical error, or no database. `page` is what the browser read:
 * { status, title, bodyId, text }.
 */
export function errorPage({ status = 0, title = '', bodyId = '', text = '' } = {}) {
  if (status >= 400) return `the page answered ${status}`;
  const head = `${title}\n${String(text).slice(0, 600)}`;
  if (/\b(?:502 Bad Gateway|503 Service (?:Temporarily )?Unavailable|504 Gateway Time-?out)\b/i.test(head)) return 'the proxy answered with an error page';
  if (bodyId === 'error-page') return "WordPress's error page (wp_die)";
  if (/There has been a critical error on this website|Error establishing a database connection/i.test(head)) return "WordPress's error page";
  return '';
}

// ------------------------------------------------------------------ the steps, handed a page

export async function settle(page) {
  try { await page.waitForLoadState('networkidle', { timeout: 15000 }); } catch {}
  // A lazy image loads now, not when a full-page capture scrolls past it; every image is waited for.
  await page.evaluate(() => {
    document.querySelectorAll('img[loading="lazy"]').forEach(i => { i.loading = 'eager'; });
    return Promise.all([...document.images].filter(i => !i.complete).map(i => new Promise(done => { i.addEventListener('load', done, { once: true }); i.addEventListener('error', done, { once: true }); setTimeout(done, 5000); })));
  }).catch(() => {});
  await page.evaluate(() => (document.fonts ? document.fonts.ready : null)).catch(() => {});
  await page.waitForTimeout(300);
}

/**
 * What a context does before any page script runs, so two runs draw the same pixels: the page's clock reads
 * the rig's frozen moment (`now`, in seconds; timers still run), and nothing animates, moves or blinks.
 */
export const STILL_CSS = '*,*::before,*::after{animation-duration:0s!important;animation-delay:0s!important;animation-iteration-count:1!important;transition:none!important;caret-color:transparent!important;scroll-behavior:auto!important}';
export async function still(context, now) {
  if (now > 0) await context.clock.setFixedTime(now * 1000);
  await context.addInitScript(css => {
    const add = () => { const s = document.createElement('style'); s.dataset.uiRig = 'still'; s.textContent = css; (document.head || document.documentElement).appendChild(s); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', add); else add();
  }, STILL_CSS);
}

/**
 * Press a fold's head. A head whose middle lies under a link (a student's name on the roster, which stands beside the
 * head and opens the student's card) is pressed on its chevron, in the page, and never on the link; any other head is
 * clicked where it is, as before.
 */
async function pressHead(h) {
  await h.scrollIntoViewIfNeeded().catch(() => {});
  const onLink = await h.evaluate(s => { const r = s.getBoundingClientRect(); const e = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2); return !!(e && e.closest('a')); });
  if (onLink) return h.evaluate(s => { const c = s.querySelector('.wpcpm-ui-fold__chev') || s.querySelector('.wpcpm-ui-fold__end') || s; c.click(); });
  return h.click({ timeout: 3000 });
}

/** Press every closed fold's head inside the scope, outermost first, until none is closed. */
export async function openAll(page, scope = 'body') {
  for (let round = 0; round < 6; round++) {
    const heads = await page.$$(`${scope} details:not([open]) > summary`);
    let pressed = 0;
    for (const h of heads) {
      const ok = await h.evaluate(s => { const r = s.getBoundingClientRect(); return r.width > 0 && r.height > 0 && !s.parentElement.open && !s.parentElement.closest('.wpcpm-frame__account'); });
      if (ok) { await pressHead(h).catch(() => {}); pressed++; await page.waitForTimeout(80); }
    }
    if (!pressed) return;
    await settle(page);
  }
}

/** Open, outermost first, every closed fold around an element (a fold inside a closed one, a form inside a closed fold). */
async function openAround(page, selector) {
  if (!(await page.locator(selector).count())) throw new Error(`${selector} is not on the page`);
  // Five seconds at most: a box that is missing fails its scene at once, never after the default thirty.
  const heads = await page.locator(selector).first().evaluate(e => { const out = []; for (let d = e.parentElement && e.parentElement.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) out.unshift(d); return out.filter(d => !d.open).length; }, null, { timeout: 5000 });
  for (let i = 0; i < heads; i++) {
    // The outermost closed fold around the element, pressed on its head; then the next.
    const head = await page.locator(selector).first().evaluateHandle(e => { let top = null; for (let d = e.parentElement && e.parentElement.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) if (!d.open) top = d; return top ? top.querySelector(':scope > summary') : null; }, null, { timeout: 5000 });
    const el = head.asElement();
    if (!el) break;
    await pressHead(el);
    await settle(page);
  }
}

/**
 * Fill and submit a form as the scene's reader: its folds opened, its boxes filled, its submit pressed, the page it
 * lands on waited for. Used both for refusal scenes (where expect names the problem under a box) and for no-script
 * submission scenes (where expect names the landed view, person kept and outcome).
 */
export async function refuse(page, { form, fill = [], submit = '[type="submit"]', noValidate = false, confirm = false }) {
  if (!(await page.locator(form).count())) throw new Error(`no form ${form} to post`);
  await openAround(page, form);
  const f = page.locator(form).first();
  if (noValidate) await f.evaluate(e => { e.noValidate = true; });
  const widthSlot = { 390: 0, 768: 1, 1280: 2 };
  let lastBox = null;
  for (const [sel, value, how] of fill) {
    // A box with a way of its own sits in a row that may be closed: the folds around it open first.
    if (how) await openAround(page, `${form} ${sel}`);
    const box = f.locator(sel).first();
    if (how === 'text') { await box.evaluate(e => { e.type = 'text'; }); await box.fill(value); }
    else if (how === 'set') await box.evaluate((e, v) => { if (e.tagName === 'SELECT') e.add(new Option(v, v)); if (e.type === 'radio' || e.type === 'checkbox') e.checked = true; e.value = v; }, value);
    else if (how === 'select') await box.selectOption(String(value));
    else if (how === 'future-date') {
      const vp = typeof page.viewportSize === 'function' ? page.viewportSize() : null;
      const offset = Number(value) + (vp && widthSlot[vp.width] !== undefined ? widthSlot[vp.width] : 0);
      const day = new Date(Date.now() + offset * 86400000).toISOString().slice(0, 10);
      await box.fill(day);
    }
    else await box.fill(value);
    lastBox = box;
  }
  page.once('dialog', d => d.accept());
  const trigger = submit === 'enter'
    ? (lastBox || f.locator('input:not([type="hidden"])').first()).press('Enter')
    : f.locator(submit).first().click();
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }), trigger]);
  await settle(page);
  if (confirm) {
    const confirmForm = page.locator('form:has(input[name="wpcpm_confirmed"][value="1"])').first();
    if (!(await confirmForm.count())) throw new Error(`no confirmation form after ${form}`);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }), confirmForm.locator('[type="submit"]').first().click()]);
    await settle(page);
  }
}

async function press(page, { scope, text, nth = 0, item = '', ifShown = false }) {
  const re = new RegExp(text);
  // An item of one kind: the request to correct a school's details is the Decide row that approves "and
  // updates the records".
  if (item === 'details') {
    const id = await page.evaluate(sc => { const e = [...document.querySelectorAll(`${sc} [id^="wpcpm-decide-req-"]`)].find(n => /Approve and update the records/.test(n.textContent)); return e ? e.id : ''; }, scope);
    if (!id) throw new Error(`no request to correct a school's details in ${scope}`);
    scope = '#' + id;
  }
  // An opener's words may go on with the item's title for a screen reader ("Return with a note <title>"), so
  // the pattern is read against the openers alone: a fold's head or a button that says whether it is open.
  const target = page.locator(`${scope} summary, ${scope} button[aria-expanded]`, { hasText: re }).nth(nth);
  if (!(await target.count())) {
    const other = page.locator(`${scope} button, ${scope} input[type=submit]`, { hasText: re });
    if (await other.count()) throw new Error(`/${text}/ in ${scope} is not an opener (pressing it would post)`);
    throw new Error(`nothing reading /${text}/ to press in ${scope}`);
  }
  // An opener the page shows only where its list is folded (ifShown) is not pressed where it is hidden.
  if (ifShown && !(await target.isVisible())) return 'nothing pressed: the opener is not shown at this width';
  // A fold the card's act opened already stays open: a press on its head would close it.
  if (await target.evaluate(e => e.tagName === 'SUMMARY' && e.parentElement.open)) return;
  await target.scrollIntoViewIfNeeded();
  await target.click();
  await page.waitForTimeout(250);
  const opened = await target.evaluate(e => (e.tagName === 'SUMMARY' ? e.parentElement.open : e.getAttribute('aria-expanded') === 'true'));
  if (!opened) throw new Error(`pressing /${text}/ opened nothing`);
}

/**
 * The pictures of the copy's own that the page drew broken (loaded, no pixels), each by its address: the sponsor
 * badge answers 429 past its ceiling of 120 an hour per caller, which a session of the rig reaches. Each is asked
 * for once more after a pause; what is still broken is answered, and the picture is not saved.
 */
export async function brokenImages(page, base, pause = 3000) {
  const broken = () => page.evaluate(b => [...document.images].filter(i => i.complete && i.naturalWidth === 0 && i.currentSrc.startsWith(b + '/') && i.getBoundingClientRect().width > 0).map(i => i.currentSrc), base);
  if (!(await broken()).length) return [];
  await page.waitForTimeout(pause);
  await page.evaluate(b => Promise.all([...document.images].filter(i => i.complete && i.naturalWidth === 0 && i.currentSrc.startsWith(b + '/')).map(i => new Promise(done => { i.addEventListener('load', done, { once: true }); i.addEventListener('error', done, { once: true }); setTimeout(done, 5000); const s = i.src; i.src = ''; i.src = s; }))), base);
  return broken();
}

/**
 * Put the page in the scene's state: load it, do its act and its press, then nothing hovered or open by
 * chance (Escape pressed, the account menu folded, the pointer parked at 0,0, nothing focused) and the view at
 * the top. Answers a short note of how it was reached. Throws when the state cannot be reached.
 */
export async function stage(page, scene, base) {
  const how = [];
  const answer = await page.goto(base + scene.path, { waitUntil: 'domcontentloaded', timeout: 60000 });
  await settle(page);
  // An error page (a 502 after a restore, a wp_die) is never a picture of the screen, as a sign-in page is not.
  const read = async () => ({ status: answer ? answer.status() : 0, ...(await page.evaluate(() => ({ title: document.title, bodyId: document.body ? document.body.id : '', text: document.body ? document.body.innerText : '' }))) });
  const failed = errorPage(await read());
  if (failed) throw new Error(`refusing the picture: ${failed}`);
  const act = scene.act || {};
  if (act.pick) {
    const value = await page.evaluate(sel => { const s = document.querySelector(sel); const o = s && [...s.options].filter(o => o.value)[1]; return o ? o.value : ''; }, act.pick);
    if (!value) throw new Error(`no second entry in ${act.pick}`);
    const name = await page.evaluate(sel => document.querySelector(sel).name, act.pick);
    await page.goto(`${base}${scene.path}?${encodeURIComponent(name)}=${encodeURIComponent(value)}`, { waitUntil: 'domcontentloaded' });
    await settle(page);
    how.push('picked the second entry of the Viewing as list');
  }
  if (act.openCard) {
    if (!(await page.locator(act.openCard).count())) throw new Error(`${act.openCard} is not on the page (the card is not drawn on this copy)`);
    await openAll(page, act.openCard);
  }
  if (act.openHead) {
    if (!(await page.locator(act.openHead).count())) throw new Error(`${act.openHead} is not on the page (the card is not drawn on this copy)`);
    const head = page.locator(`${act.openHead} details > summary`).first();
    if (await head.count() && !(await head.evaluate(s => s.parentElement.open))) { await head.click(); await settle(page); }
  }
  if (act.reveal) {
    const found = await page.evaluate(sel => { const e = document.querySelector(sel); if (!e) return false; for (let d = e.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true; return true; }, act.reveal);
    if (!found) throw new Error(`${act.reveal} is not on the page`);
    await settle(page);
  }
  if (act.open) await openAll(page, act.open);
  if (act.openFirst) {
    const s = page.locator(`${act.openFirst} details:not([open]) > summary`).first();
    if (await s.count()) { await s.scrollIntoViewIfNeeded(); await s.click(); await settle(page); }
  }
  if (act.refuse) { await refuse(page, act.refuse); how.push('posted the form to be refused'); }
  if (act.submit) { await refuse(page, act.submit); how.push('submitted the form'); }
  if (act.choose) { if (!(await page.locator(act.choose.input).count())) throw new Error(`no file box ${act.choose.input} on the page`); await openAround(page, act.choose.input); await page.locator(act.choose.input).first().setInputFiles({ name: act.choose.name, mimeType: act.choose.mimeType, buffer: Buffer.from(act.choose.text || '') }, { timeout: 5000 }); await page.waitForTimeout(250); how.push('chose a file, posted nothing'); }
  if (act.openFold) {
    const s = page.locator(`${act.openFold.scope} summary`, { hasText: new RegExp(act.openFold.text, 'i') }).first();
    if (!(await s.count())) throw new Error(`no fold reading "${act.openFold.text}" in ${act.openFold.scope}`);
    // A fold inside a closed one (a student's row inside its group) has the folds around it opened first.
    const css = `${act.openFold.scope} summary`;
    await s.evaluate(e => { e.dataset.uiRigTarget = '1'; });
    await openAround(page, `${css}[data-ui-rig-target]`);
    await s.evaluate(e => { delete e.dataset.uiRigTarget; });
    if (!(await s.evaluate(e => e.parentElement.open))) { await pressHead(s); await settle(page); }
  }
  if (scene.press) { const said = await press(page, scene.press); if (said) how.push(said); }
  // A page that sent the browser to sign in is never a picture of the screen (a sign-in lost, for example to
  // another WP-CLI process writing the same account's sessions at the same moment).
  if (await page.evaluate(() => /wp-login\.php/.test(location.pathname) || document.body.classList.contains('login'))) throw new Error('the page asked to sign in (the sign-in cookie was not accepted)');
  const after = errorPage({ ...(await read()), status: 0 });
  if (after) throw new Error(`refusing the picture: ${after}`);
  // Escape closes a Decide panel too (its keyboard rule), so a scene that pressed one open keeps it.
  if (!scene.press) await page.keyboard.press('Escape');
  await page.evaluate(() => document.querySelectorAll('details[open]').forEach(d => { if (d.closest('.wpcpm-frame__account, .wpcpm-frame__top, .global-header, #wpadminbar') || /account/.test(d.className)) d.open = false; }));
  await page.mouse.move(0, 0);
  await page.evaluate(() => { if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur(); });
  await page.waitForTimeout(200);
  await page.evaluate(() => window.scrollTo(0, 0));
  return how.join('; ');
}
