# The mentor impact page and the Administrators' view: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** https://wordpresseducation.org gets a public page of mentor totals with nobody named, and the Administrator Dashboard gets the same count with the figures the page leaves out and a row per mentor.

**Architecture:** The WPCredits Program Manager gets one reader, `WPCPM_Mentor_Impact`, that walks the record once. Its public answer goes out on the filter `wpcpm_mentor_impact` and holds totals only; its totals feed a card on the Administrator Dashboard; its rows feed a new view of that dashboard and are never stored. wpcredits-theme gets one server-rendered block, `wpcredits/mentor-impact-section`, that draws the public answer in the stats page's markup; script is left for one chart.

**Tech stack:** PHP (WordPress plugin and block theme, no build step), plain PHP suites run as `php bin/test-<name>.php`, node for the theme's script harness, the Chart.js 4.4.1 the theme already bundles.

**Spec:** `docs/specs/2026-12-23-mentor-impact-design.md` (this repository, approved by the owner on 23 December 2026). The reference count beside it, `docs/specs/2026-12-23-mentor-impact-figures-from-the-record.php`, is the rules of section 6 as runnable code. Read both before any task.

**As built:** the build differs from this plan in five places, listed in the spec's section 13 (no Since column, no lone hyphen, a growth section with no month, the page's two links, a `since` after the year 9999). Where a task below says otherwise, section 13 is what was built.

## Global constraints

- Plain hyphens only, never an em dash or an en dash. US English. Sentence case. Full product names (WPCredits Program Manager, Credits Program Mentors).
- No real person's name in code, tests, fixtures or docs. Fixtures use made-up mentors and schools.
- The public answer and the page carry counts and the names of contribution areas only: no person's name, address, username, key or account, and no country or language by name.
- The row per mentor leaves the reader only through `report()`. It is never in a transient, an option, a filter, a REST route, an ability, the public feed or a page's source.
- The reader reads only: no write to the record, no email, no request to Airtable or anywhere else.
- "This month" follows UTC.
- Tests first: every new function has a check that was seen failing before the code was written.
- Commits are local, on `feature/mentor-impact` in each repository. Nothing is pushed, merged, released, deployed or edited on the live site without the owner's yes, asked for each step (Part D). No version is bumped in Parts A to C.
- The two repositories and their worktrees:
  - `~/GitHub/wpcredits-program-manager/.worktrees/mentor-impact`, branch `feature/mentor-impact`, cut from `main` at `7b6f4395`. It exists.
  - `~/GitHub/wpcredits-theme/.worktrees/mentor-impact`, branch `feature/mentor-impact`, to be cut from `refs/heads/main` at `d1e3019` at the start of Part B.
- The stats work is merged and reviewed. `WPCPM_Program_Stats`, `inc/stats.php`, `assets/css/stats.css`, `assets/js/stats.js` and `blocks/stats-section/` are read and reused, and not edited. In the theme only `functions.php` and `inc/site-menu.php` change among existing product files.
- The theme follows `~/GitHub/DESIGN.md`: EB Garamond headings over Inter, white cards on 1px hairlines, 2px corners, no shadow, no new color.
- The owner's local copy of the site (`~/Projects/wpcredits-docker`) is read only. The stack on port 8920 is another session's and is not touched.

## The contract

`apply_filters( 'wpcpm_mentor_impact', null )` answers one of three arrays.

While the site runs on Airtable's copies: `array( 'source' => 'copies' )`.

Once the record is in charge, on a request where it could not be read: `array( 'source' => 'unavailable' )`. Nothing is kept, and one line goes to PHP's error log, at most one an hour: the fault's class, the base name of its file and the line, never its message.

Once the record is in charge:

```php
array(
	'source'    => 'record',
	'built'     => 1798027200, // Unix time the figures were counted.
	'mentors'   => array( 'active' => 119, 'countries' => 31, 'languages' => 21 ),
	'mentoring' => array( 'mentored' => 1167, 'now' => 739, 'graduates' => 437 ),
	'growth'    => array(
		'months'     => array( '2025-07', '2025-08' ), // Every month from the first to this one, none skipped.
		'joined'     => array( 1, 0 ),
		'cumulative' => array( 1, 1 ),
	),
	'teams'     => array( array( 'name' => 'Community', 'mentors' => 62 ) ), // Most named first, then A to Z. Never under five.
)
```

`WPCPM_Mentor_Impact::totals()` answers `copies`, `unavailable`, or `source`, `built`, `mentoring` (as above) and `totals`:

```php
'totals' => array(
	'active' => 119, 'active_not_listed' => 0, 'inactive' => 6,
	'with_students' => 77, 'without_students' => 42, 'over_five' => 18, 'largest' => 131,
	'median' => 4.0,           // float with one decimal, or null with no mentor holding a student.
	'with_a_graduate' => 48,
	'no_active_mentor' => 26, 'naming_none' => 26, 'naming_inactive' => 0, 'naming_no_record' => 0,
	'not_started' => 132, 'of_no_record' => 0, 'graduates_of_no_record' => 0,
)
```

`WPCPM_Mentor_Impact::report()` answers `copies`, `unavailable`, or `source`, `built`, `mentoring`, `totals`, and:

```php
'rows'  => array( // The most students in the program first, then by name without regard to case, then by key.
	array( 'key' => 'mnt...', 'post_id' => 12, 'user_id' => 34, 'name' => '...', 'state' => 'active', 'since' => 1757462400,
		'now' => 3, 'to_date' => 4, 'graduated' => 1, 'left' => 0, 'schools' => 2 ),
),
'areas' => array( array( 'name' => 'Community', 'mentors' => 62, 'public' => true ) ), // Every area, the same order as teams.
```

## Review focus

Inputs the design implies and a test must pin, most likely first. Each is owned by the tasks named.

1. The filter is not answered, or answers `copies`, `unavailable` or something that is not the contract (an older plugin, a missing part, a negative count, growth lists of different lengths, months out of order, a team that is not a name and a count): the theme prints no figure, and tells only an Administrator, once a page. Tasks B1, B2.
2. A record with no mentor and no enrollment: zeros, empty lists, a `median` of null; the card and the view draw zeros and a hyphen, the page draws zeros and starts no chart; nothing is divided by zero. Tasks A1, A3, A4, B1, B3.
3. Text that came from a form (a contribution area, a mentor's name, the words typed in the view's search) holding `<script>`, quotes or an ampersand: escaped in the chips, in the view's table and in the search field. Tasks A4, B1.
4. A field of the wrong type or a date that is not one (a state that is an array, an expertise of null, a `since` of "soon", a start of "2026-13-45"): the record is counted where the field is not needed and nowhere else, with no notice. Task A1.
5. A kept answer of another shape (the transient written by an earlier version, or by something else under the same name): it is not answered and not handed to the card; the figures are counted again. Task A2.

---

# Part A: WPCredits Program Manager

Work in `~/GitHub/wpcredits-program-manager/.worktrees/mentor-impact`. The class to follow throughout is `includes/modules/class-wpcpm-program-stats.php` with its suite `bin/test-program-stats.php`.

### Task A1: The count

**Files:**
- Create: `includes/modules/class-wpcpm-mentor-impact.php`
- Create: `bin/test-mentor-impact.php`

**Interfaces:**
- Consumes: mentor records in the shape `WPCPM_Mentor_Records::get()` gives, enrollments in the shape `WPCPM_Enrollments::get()` gives; `WPCPM_Mentor_Records::ACTIVE`.
- Produces:
  - `WPCPM_Mentor_Impact::build( array $mentors, array $enrollments, array $context ): array`, a pure function. It returns `built` (`$context['now']`), `mentors`, `mentoring`, `growth`, `teams`, `totals`, `rows` and `areas`, each as the contract gives it.
  - `$context` keys: `now` (int), `test_schools` (record ID => true), `aliases` (lower-case language => lower-case language), `public` (mentor key => row with `country` and `languages`, as `WPCPM_People_Views::directory()['rows']` gives). Every key is optional and read as empty when missing or of the wrong type.
  - `WPCPM_Mentor_Impact::SMALL_AREA = 5`, `WPCPM_Mentor_Impact::MANY = 5`.

The rules are section 6 of the design. The reference count is the same rules as code: port it, do not reinterpret it.

- [ ] **Step 1: Write the failing test**

`bin/test-mentor-impact.php` stands up no WordPress for this block. Its head follows `bin/test-program-stats.php` (lines 39 to 82): the constants, `wp_json_encode()`, `remove_accents()`, `apply_filters()`, the `ck( $label, $got, $want )` helper, then it requires the classes `build()` and the stats reader need.

```php
$now = gmmktime( 12, 0, 0, 12, 23, 2026 ); // This month is 2026-12.

function men( $key, array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge( array( 'key' => $key, 'removed' => false, 'state' => 'active', 'name' => 'Mentor ' . strtoupper( substr( $key, 1 ) ), 'email' => $key . '@example.test', 'expertise' => array( 'Core' ), 'since' => 0, 'post_id' => 10 + $n, 'user_id' => 100 + $n ), $over );
}
function enr( array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge( array( 'key' => 'k' . $n, 'removed' => false, 'state' => 'enrolled', 'institution' => 'recA', 'mentor' => 'mA', 'start' => '2026-09-01', 'end' => '', 'answers' => array(), 'registration' => array(), 'graduation' => array(), 'feedback' => array() ), $over );
}

$mentors = array(
	men( 'mA', array( 'expertise' => array( 'Core', 'Docs' ), 'since' => gmmktime( 0, 0, 0, 9, 10, 2025 ) ) ),
	men( 'mB', array( 'expertise' => 'core, Polyglots, Design', 'since' => '2025-11-03' ) ),
	men( 'mC', array( 'expertise' => array( 'Core', 'Core', 'design' ), 'since' => 0, 'user_id' => 0 ) ), // No since, no account.
	men( 'mD', array( 'name' => '', 'since' => gmmktime( 0, 0, 0, 1, 5, 2026 ) ) ),                      // Active, not listed.
	men( 'mE', array( 'state' => 'inactive', 'since' => gmmktime( 0, 0, 0, 9, 20, 2025 ) ) ),
	men( 'mF', array( 'removed' => true ) ),
	men( 'mG', array( 'expertise' => array( 'Core', 'Docs' ), 'since' => (string) gmmktime( 0, 0, 0, 11, 20, 2025 ) ) ),
	men( 'mH', array( 'since' => gmmktime( 0, 0, 0, 2, 1, 2027 ) ) ),                                    // A month that has not come.
);
$public = array(
	'mA' => array( 'country' => 'Spain', 'languages' => array( 'Spanish', 'English' ) ),
	'mB' => array( 'country' => 'Spain, Portugal', 'languages' => array( 'Bangla' ) ),
	'mC' => array( 'country' => 'portugal', 'languages' => array( 'Bengali', 'english' ) ),
	'mG' => array( 'country' => 'Kenya', 'languages' => array( 'Swahili' ) ),
	'mH' => array( 'country' => '', 'languages' => array() ),
	'mE' => array( 'country' => 'Japan', 'languages' => array( 'Japanese' ) ), // A row for an inactive record: not public.
	'mZ' => array( 'country' => 'Peru', 'languages' => array( 'Quechua' ) ),   // A row with no record: not public.
);
$enrollments = array(
	enr(),
	enr( array( 'state' => 'paused', 'mentor' => ' mA ', 'institution' => 'recB', 'start' => '2026-02-10' ) ), // A key held with spaces.
	enr( array( 'state' => 'pending', 'mentor' => 'mB', 'start' => '2026-12-01' ) ),
	enr( array( 'state' => 'graduated', 'start' => '2025-09-15' ) ),
	enr( array( 'state' => 'graduated', 'mentor' => 'mE', 'start' => '2025-10-01' ) ),
	enr( array( 'state' => 'dropped_out', 'mentor' => 'mE', 'start' => '2026-03-03' ) ),
	enr( array( 'state' => 'failed', 'mentor' => 'mB', 'start' => '2026-04-04' ) ),
	enr( array( 'mentor' => 'mE', 'start' => '2026-10-10' ) ),                      // In the program, naming an inactive mentor.
	enr( array( 'mentor' => '' ) ),
	enr( array( 'mentor' => 'mNONE' ) ),                                           // A mentor with no record.
	enr( array( 'state' => 'graduated', 'mentor' => 'mF', 'start' => '2026-01-05' ) ), // A removed record is no record.
	enr( array( 'start' => '2027-01-15' ) ),                                        // A month that has not come.
	enr( array( 'mentor' => 'mB', 'start' => '' ) ),                                // No start date.
	enr( array( 'state' => 'registered' ) ),
	enr( array( 'state' => 'not_moving_forward' ) ),
	enr( array( 'state' => 'spam' ) ),
	enr( array( 'institution' => 'recD' ) ),                                        // A test school.
	enr( array( 'removed' => true ) ),
	enr( array( 'mentor' => 'mG', 'start' => '2026-13-45' ) ),                      // Not a date.
);
for ( $i = 0; $i < 6; $i++ ) {
	$enrollments[] = enr( array( 'mentor' => 'mC', 'institution' => 'recC', 'start' => '2026-11-01' ) );
}

$context = array( 'now' => $now, 'test_schools' => array( 'recD' => true ), 'aliases' => array( 'bangla' => 'bengali' ), 'public' => $public );
$got     = WPCPM_Mentor_Impact::build( $mentors, $enrollments, $context );

ck( 'the parts, in order', array_keys( $got ), array( 'built', 'mentors', 'mentoring', 'growth', 'teams', 'totals', 'rows', 'areas' ) );
ck( 'built is the clock it was handed', $got['built'], $now );
ck( 'the mentors: a public row with a live, active record; a country cell split at its commas; two spellings of a language once', $got['mentors'], array( 'active' => 5, 'countries' => 3, 'languages' => 4 ) );
ck( 'the mentoring', $got['mentoring'], array( 'mentored' => 16, 'now' => 12, 'graduates' => 3 ) );
ck( 'growth: every month from the first to this one', $got['growth']['months'], array( '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12' ) );
ck( 'growth: public mentors by the month of since, a Unix time, digits or a date; none for no since or a month not come', array( $got['growth']['joined'], $got['growth']['cumulative'] ), array( array( 1, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0 ), array( 1, 1, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3, 3 ) ) );
ck( 'areas: public mentors only, once a mentor, case aside, spelled as first met; most named first, then A to Z', $got['areas'], array(
	array( 'name' => 'Core', 'mentors' => 5, 'public' => true ),
	array( 'name' => 'Design', 'mentors' => 2, 'public' => false ),
	array( 'name' => 'Docs', 'mentors' => 2, 'public' => false ),
	array( 'name' => 'Polyglots', 'mentors' => 1, 'public' => false ),
) );
ck( 'teams: the areas at least five mentors name, a name and a count', $got['teams'], array( array( 'name' => 'Core', 'mentors' => 5 ) ) );
ck( 'the totals', $got['totals'], array(
	'active' => 6, 'active_not_listed' => 1, 'inactive' => 1, 'with_students' => 4, 'without_students' => 2, 'over_five' => 1, 'largest' => 6,
	'median' => 2.5, 'with_a_graduate' => 2, 'no_active_mentor' => 3, 'naming_none' => 1, 'naming_inactive' => 1, 'naming_no_record' => 1,
	'not_started' => 3, 'of_no_record' => 2, 'graduates_of_no_record' => 1,
) );
ck( 'the rows: every live record, the most students in the program first, then by name, then by key', array_map( static function ( $row ) {
	return array( $row['key'], $row['now'], $row['to_date'], $row['graduated'], $row['left'], $row['schools'] );
}, $got['rows'] ), array( array( 'mC', 6, 6, 0, 0, 1 ), array( 'mA', 3, 4, 1, 0, 2 ), array( 'mB', 2, 3, 0, 1, 1 ), array( 'mE', 1, 3, 1, 1, 1 ), array( 'mG', 1, 1, 0, 0, 1 ), array( 'mD', 0, 0, 0, 0, 0 ), array( 'mH', 0, 0, 0, 0, 0 ) ) );
ck( 'a row: the keys, with the record\'s own post, account, name, state and since', $got['rows'][1], array( 'key' => 'mA', 'post_id' => 11, 'user_id' => 101, 'name' => 'Mentor A', 'state' => 'active', 'since' => gmmktime( 0, 0, 0, 9, 10, 2025 ), 'now' => 3, 'to_date' => 4, 'graduated' => 1, 'left' => 0, 'schools' => 2 ) );

// What holds between the views (design, section 6).
$rows   = $got['rows'];
$active = array_filter( $rows, static function ( $row ) { return 'active' === $row['state']; } );
ck( 'the active rows\' In the program is Students with a mentor now', array_sum( array_column( $active, 'now' ) ), $got['mentoring']['now'] );
ck( 'the three kinds with no active mentor add up', $got['totals']['naming_none'] + $got['totals']['naming_inactive'] + $got['totals']['naming_no_record'], $got['totals']['no_active_mentor'] );
ck( 'the rows\' Graduated and the graduates of no record', array_sum( array_column( $rows, 'graduated' ) ) + $got['totals']['graduates_of_no_record'], $got['mentoring']['graduates'] );
ck( 'the rows\' To date and the students of no record', array_sum( array_column( $rows, 'to_date' ) ) + $got['totals']['of_no_record'], $got['mentoring']['mentored'] + $got['totals']['not_started'] );
ck( 'each row\'s To date is its three parts', array_filter( $rows, static function ( $row ) { return $row['to_date'] !== $row['now'] + $row['graduated'] + $row['left']; } ), array() );

// Beside the stats reader, for the same records.
$stats = WPCPM_Program_Stats::build( $enrollments, array( 'now' => $now, 'test_schools' => array( 'recD' => true ) ) );
ck( 'in the program is the stats page\'s: with a mentor now and with no active mentor', $got['mentoring']['now'] + $got['totals']['no_active_mentor'], $stats['scale']['in_program'] );
ck( 'never over the stats page', array( $got['mentoring']['mentored'] <= $stats['scale']['joined'], $got['mentoring']['graduates'] <= $stats['outcomes']['graduates'] ), array( true, true ) );
$all_a = array_map( static function ( $row ) { return array( 'mentor' => 'mA' ) + $row; }, $enrollments );
$same  = WPCPM_Mentor_Impact::build( $mentors, $all_a, $context );
ck( 'every enrollment naming an active mentor: the stats page\'s three figures', $same['mentoring'], array( 'mentored' => $stats['scale']['joined'], 'now' => $stats['scale']['in_program'], 'graduates' => $stats['outcomes']['graduates'] ) );

ck( 'nothing about a person leaves the public parts', 0, preg_match( '/@|Mentor [A-H]|"m[A-Z]"|spain|bengali/i', (string) wp_json_encode( array_diff_key( $got, array( 'rows' => 1 ) ) ) ) );

// Review focus 2 and 4.
$bare = WPCPM_Mentor_Impact::build( array(), array(), array() );
ck( 'an empty record: zeros, no month, no area, no row, no median', array( $bare['mentors'], $bare['mentoring'], $bare['growth'], $bare['teams'], $bare['rows'], $bare['areas'], $bare['totals']['median'], array_sum( array_diff_key( $bare['totals'], array( 'median' => 1 ) ) ), $bare['built'] ), array(
	array( 'active' => 0, 'countries' => 0, 'languages' => 0 ), array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ),
	array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ), array(), array(), array(), null, 0, 0,
) );
$raised = array();
set_error_handler( static function ( $level, $message ) use ( &$raised ) { $raised[] = $message; return true; } );
$odd = WPCPM_Mentor_Impact::build(
	array( 'not a record', men( 'mX', array( 'state' => array( 'active' ), 'name' => array( 'x' ), 'expertise' => null, 'since' => 'soon' ) ), men( 'mY', array( 'expertise' => array( array( 'x' ), ' ', 7 ), 'since' => array() ) ), array( 'removed' => false ) ),
	array( 'not a record', enr( array( 'state' => array( 'enrolled' ), 'mentor' => 'mY' ) ), enr( array( 'mentor' => array( 'mY' ), 'start' => 20260901 ) ), enr( array( 'mentor' => 'mY', 'institution' => array( 'x' ), 'start' => null ) ) ),
	array( 'now' => 'noon', 'test_schools' => 'none', 'aliases' => array( 'bangla' => array() ), 'public' => array( 'mY' => 'not a row', 'mX' => array( 'country' => array( 'x' ), 'languages' => 'Spanish' ) ) )
);
restore_error_handler();
ck( 'fields of the wrong types: no notice, and each record counted where the field is not needed', array( $raised, $odd['built'], $odd['totals']['active'], $odd['totals']['inactive'], $odd['mentors'], $odd['mentoring'], array_column( $odd['areas'], 'name' ), $odd['totals']['naming_none'] ), array( array(), 0, 1, 1, array( 'active' => 1, 'countries' => 0, 'languages' => 0 ), array( 'mentored' => 0, 'now' => 1, 'graduates' => 0 ), array( '7' ), 1 ) );
```

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-mentor-impact.php`
Expected: a fatal error, class `WPCPM_Mentor_Impact` not found.

- [ ] **Step 3: Write `WPCPM_Mentor_Impact::build()`**

The file's docblock says what the class is for, that it repeats the stats reader's who-counts rule (not removed, not spam, not at a test school) because that class keeps the rule private, and which test holds the two together. Points the reference count decides and the test pins:

- A public mentor is a key in `public` whose record is live and active. Countries, languages, areas and growth count public mentors only.
- A mentor's state is `active` when the record says so and `inactive` for anything else. A record with no key, or one that is no array, is passed over.
- An enrollment's mentor is its `mentor` field as text, trimmed. A field that is not text is no mentor.
- `since` is read as the reference count's `$month_of` reads it: a Unix time (an int, or a string of digits, after 1 January 2000), or a date that `checkdate()` accepts. A row's `since` is the Unix time when there is one, else 0.
- Months are compared as `YYYY-MM` strings.
- `median` is the reference count's: over the active mentors with at least one student in the program, the mean of the two middle values, `round( ..., 1 )`, a float; null with none.
- `no_active_mentor` is counted from the students in the program less `now`, not as the sum of its three kinds: the test holds the two together.
- Rows are sorted by `now`, largest first, then by `strcasecmp()` of the names with `remove_accents()` applied where that function exists, then by key.
- The public parts and `totals` hold ints, the month keys and the areas' names, and nothing else.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-mentor-impact.php`
Expected: every line `ok`, exit code 0.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-mentor-impact.php bin/test-mentor-impact.php
git commit -m "Mentor impact: the count of the mentor figures from the record"
```

### Task A2: The three answers

**Files:**
- Modify: `includes/modules/class-wpcpm-mentor-impact.php`
- Modify: `wpcredits-program-manager.php` (a `require_once` after line 148, the stats reader's, and `WPCPM_Mentor_Impact::init();` after line 386, its `init()`)
- Modify: `uninstall.php` (a `require_once` after line 161 and `delete_transient( WPCPM_Mentor_Impact::TRANSIENT );` after line 482)
- Modify: `bin/test-mentor-impact.php`, `bin/test-program-figures-feed.php`, `bin/test-uninstall.php`

**Interfaces:**
- Consumes: `build()`; `WPCPM_People::on_site()`; `WPCPM_Mentor_Records::POST_TYPE`, `READ_STATUSES`, `get()`; `WPCPM_Enrollments::POST_TYPE`, `READ_STATUSES`, `get()`; `WPCPM_People_Views::directory()`; `WPCPM_Institutions_Index::rows()`; `WPCPM_Test_Institutions::real_keys()`; `WPCPM_Ceiling::claim()`, `key()`.
- Produces:
  - `WPCPM_Mentor_Impact::FILTER = 'wpcpm_mentor_impact'`, `TRANSIENT = 'wpcpm_mentor_impact'`, `TTL = HOUR_IN_SECONDS`
  - `WPCPM_Mentor_Impact::init(): void`, which hooks `answer()` on the filter and nothing else
  - `WPCPM_Mentor_Impact::answer( $value ): array`, `totals(): array`, `report(): array`, the contract
  - `WPCPM_Mentor_Impact::forget(): void`, for suites: the next call stands for another request
  - the filter `wpcpm_mentor_impact_language_aliases`, default `array( 'bangla' => 'bengali' )`

- [ ] **Step 1: Write the failing tests**

In `bin/test-mentor-impact.php`, a second block on the stand-in site of `bin/test-program-stats.php` (lines 262 to 365): its `get_posts()`, `_prime_post_caches()`, `get_post()`, post meta, options, transients that keep what they are given, `set_on_site()`, `$GLOBALS['hooked']` and the ceiling's clock. `WPCPM_People_Views` is a stand-in class whose `directory()` answers `array( 'rows' => $GLOBALS['directory'] )` and counts its calls in `$GLOBALS['directory_calls']`. The stand-in site holds five mentor records (three active and listed, one active with no name, one inactive) and at least one enrollment in each of: enrolled on an active mentor, enrolled on the inactive one, enrolled with no mentor, graduated, spam, removed, at a test school. `$want` below is `build()` on the same records, so the checks compare the read, not the rules again.

```php
set_on_site( false );
ck( 'off: each answer is the source and nothing else', array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals(), WPCPM_Mentor_Impact::report() ), array_fill( 0, 3, array( 'source' => 'copies' ) ) );
ck( 'off: nothing is read and nothing is kept', array( $GLOBALS['queries'], $GLOBALS['directory_calls'], isset( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( array(), 0, false ) );

set_on_site( true );
$answer = WPCPM_Mentor_Impact::answer( 'whatever was passed in' );
ck( 'on: the public answer, key by key', array_keys( $answer ), array( 'source', 'built', 'mentors', 'mentoring', 'growth', 'teams' ) );
ck( 'on: the figures build() gives for the same records', array_diff_key( $answer, array( 'source' => 1, 'built' => 1 ) ), array_intersect_key( $want, array( 'mentors' => 1, 'mentoring' => 1, 'growth' => 1, 'teams' => 1 ) ) );
ck( 'on: one query for the mentor records and one for the enrollments, each primed once, the list asked once', array( array_column( $GLOBALS['queries'], 'post_type' ), count( $GLOBALS['primed'] ), $GLOBALS['directory_calls'] ), array( array( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Enrollments::POST_TYPE ), 2, 1 ) );
ck( 'on: kept for one hour, counts only: no row and no list of every area', array( $GLOBALS['transient_seconds'][ WPCPM_Mentor_Impact::TRANSIENT ], array_keys( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( HOUR_IN_SECONDS, array( 'source', 'built', 'mentors', 'mentoring', 'growth', 'teams', 'totals' ) ) );
ck( 'on: no name, address, key or record ID of the stand-in site is answered or kept', preg_match( '/Stand-in|standin|@|mntSITE|enrSTUDENT|recSCH/', (string) wp_json_encode( array( $answer, $GLOBALS['transients'] ) ) ), 0 );
WPCPM_Mentor_Impact::forget();
ck( 'on: the totals come from what is kept, with the three student figures', array( WPCPM_Mentor_Impact::totals(), count( $GLOBALS['queries'] ) ), array( array( 'source' => 'record', 'built' => $answer['built'], 'mentoring' => $want['mentoring'], 'totals' => $want['totals'] ), 2 ) );
WPCPM_Mentor_Impact::forget();
$report = WPCPM_Mentor_Impact::report();
ck( 'on: the report counts afresh and keeps nothing more', array( array_keys( $report ), $report['rows'], $report['areas'], count( $GLOBALS['queries'] ), array_keys( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( array( 'source', 'built', 'mentoring', 'totals', 'rows', 'areas' ), $want['rows'], $want['areas'], 4, array( 'source', 'built', 'mentors', 'mentoring', 'growth', 'teams', 'totals' ) ) );

$GLOBALS['hooked'] = array();
WPCPM_Mentor_Impact::init();
ck( 'init() adds exactly one filter, on wpcpm_mentor_impact, and no action', $GLOBALS['hooked'], array( array( 'filter', 'wpcpm_mentor_impact' ) ) );

set_on_site( false );
WPCPM_Mentor_Impact::forget();
ck( 'off again: kept figures are not answered', WPCPM_Mentor_Impact::answer( null ), array( 'source' => 'copies' ) );
set_on_site( true );

// Review focus 5: a kept answer of another shape is counted again.
foreach ( array( 'no totals' => array_diff_key( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ], array( 'totals' => 1 ) ), 'totals that are no array' => array( 'totals' => 7 ) + $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ], 'another thing' => 'kept' ) as $label => $kept ) {
	$GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] = $kept;
	$GLOBALS['queries']                                      = array();
	WPCPM_Mentor_Impact::forget();
	ck( 'kept with ' . $label . ': counted again, and whole', array( WPCPM_Mentor_Impact::totals()['totals'], count( $GLOBALS['queries'] ) ), array( $want['totals'], 2 ) );
}
```

Then the failed reads, in the shape of that suite's block "A read that fails" (lines 680 to 828), with its `logged()` helper: posts found and none read (mentor records, then enrollments); `get_transient()` throwing; `set_transient()` throwing; `WPCPM_People_Views::directory()` throwing. For each:

```php
ck( $label . ': each answer says unavailable, nothing is kept', array( WPCPM_Mentor_Impact::answer( null ), WPCPM_Mentor_Impact::totals(), WPCPM_Mentor_Impact::report(), isset( $GLOBALS['transients'][ WPCPM_Mentor_Impact::TRANSIENT ] ) ), array( array( 'source' => 'unavailable' ), array( 'source' => 'unavailable' ), array( 'source' => 'unavailable' ), false ) );
ck( $label . ': one line in the hour, with the class, the file and the line, and not the message', array( count( $lines ), 1 === preg_match( '/^WPCredits Program Manager: the mentor impact figures could not be counted \([A-Za-z\\\\]+, [A-Za-z0-9_.-]+:\d+\)\.$/', $lines[0] ), false === strpos( $lines[0], 'stand-in' ) ), array( 1, true, true ) );
```

and one check that the next request, with the fault gone, reads again and answers `record`.

In `bin/test-program-figures-feed.php`, after the line that deletes the stats transient (near line 1315), require the new class (and `includes/modules/class-wpcpm-mentor-directory.php` if `directory()` asks for it there), add the lines below, then delete the transient:

```php
$impact = WPCPM_Mentor_Impact::totals();
ck( 'the mentor impact page counts with a mentor now, and with no active mentor, exactly the students the feed counts', array( $impact['mentoring']['now'], $impact['totals']['no_active_mentor'], $impact['totals']['active'], $impact['totals']['inactive'] ), array( $site_answer['now']['mentors']['students_with_mentor'], $site_answer['now']['mentors']['students_without_mentor'], $site_answer['now']['mentors']['active'], $site_answer['now']['mentors']['inactive'] ) );
delete_transient( WPCPM_Mentor_Impact::TRANSIENT );
```

In `bin/test-uninstall.php`, beside line 828 seed `set_transient( 'wpcpm_mentor_impact', array( 'source' => 'record' ), HOUR_IN_SECONDS );` and beside line 1240 add:

```php
ck( 'the mentor impact figures are gone', get_transient( 'wpcpm_mentor_impact' ), false );
```

- [ ] **Step 2: Run them and see them fail**

Run: `php bin/test-mentor-impact.php; php bin/test-program-figures-feed.php; php bin/test-uninstall.php`
Expected: a fatal on `answer()` in the first, a fatal on the class in the second, `FAIL the mentor impact figures are gone` in the third.

- [ ] **Step 3: Write `init()`, the three answers and the private read**

- Each answer returns `array( 'source' => 'copies' )` before it touches the transient, the database or the list when `WPCPM_People::on_site()` is false.
- `answer()` and `totals()` share one private `kept_or_counted()`, remembered for the request, in the shape of the stats reader's (lines 126 to 145). A kept value is used only when it is whole: `source` is `record`, `built` is an int, and `mentors`, `mentoring`, `growth`, `teams` and `totals` are arrays. What is kept is put together key by key from what `build()` gave: those five parts with `source` and `built`, never `rows` or `areas`.
- `answer()` returns `source`, `built`, `mentors`, `mentoring`, `growth` and `teams`, again key by key, so a key `build()` gains later is not made public here.
- `report()` reads and builds afresh inside its own `try`, and neither reads nor writes the transient.
- The read is the stats reader's walk (lines 381 to 440), made twice: the IDs query with `suppress_filters`, `_prime_post_caches( $ids, false, true )`, the record class's `get()` for each. Posts found and none read throws a `\RuntimeException`, for mentor records and for enrollments. Of an enrollment only `removed`, `state`, `institution`, `mentor` and `start` are passed on. The test schools are found as that walk finds them.
- `trace()` is the stats reader's (lines 158 to 177) under the key `WPCPM_Ceiling::key( 'mentor-impact-trace', 'count' )`, with the words "the mentor impact figures could not be counted".

- [ ] **Step 4: Run them and see them pass, then the checks**

Run: `php bin/test-mentor-impact.php && php bin/test-program-figures-feed.php && php bin/test-uninstall.php && php bin/test-program-stats.php`
Expected: all pass.

Run: `php bin/check-references.php && php bin/check-spelling.php && sh bin/check-standards.sh && php bin/build-docs.php`
Expected: each ends without a finding in a file this plan touched.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-mentor-impact.php wpcredits-program-manager.php uninstall.php bin/
git commit -m "Mentor impact: the filter wpcpm_mentor_impact, the totals and the report"
```

### Task A3: The Administrator Dashboard's card

**Files:**
- Modify: `includes/modules/class-wpcpm-administrators-cards.php` (`collect()` beside line 254; a new `render_mentor_impact()` after `render_mentor_engagement()`, line 4566)
- Modify: `includes/modules/class-wpcpm-administrators-dashboard.php` (`VIEW_CARDS`, line 83; `render_reference()`, line 1380)
- Modify: `includes/class-wpcpm-return.php` (`ANCHORS`, line 40: `mentor-impact` after `mentor-engagement`)
- Modify: `bin/test-administrators-dashboard.php`

**Interfaces:**
- Consumes: `WPCPM_Mentor_Impact::totals()`; `WPCPM_Administrators_Dashboard::view_url( 'mentor-impact' )`.
- Produces: `WPCPM_Administrators_Cards::render_mentor_impact( array $impact ): void`, which takes what `totals()` answered; the key `mentor_impact` in what `collect()` returns; the card key and anchor `mentor-impact`.

The exact words:

| Place | Words |
|---|---|
| Title | Mentor impact |
| Phrase on the row | `%1$s active mentor, %2$s with students now` / `%1$s active mentors, %2$s with students now` |
| Tile 1 | Active mentors, `active`; line `%s with students now` (`with_students`) |
| Tile 2 | Without a student in the program, `without_students`; no line |
| Tile 3 | More than five students, `over_five`; line `The longest list: %s` (`largest`) |
| Tile 4 | With a graduate, `with_a_graduate`; line `%s graduates had a mentor` (`mentoring.graduates`) |
| Tile 5 | Students with a mentor, `mentoring.now`; line `%s in the program with no active mentor` (`no_active_mentor`) |
| Tile 6 | Students per mentor, `median`; line `The median, over mentors with students now` |
| Muted line | `%1$s students mentored to date. %2$s more have a mentor and have not started yet.` |
| Action and last line | Open the Mentor impact view |
| Could not be counted | The mentor impact figures could not be counted just now. PHP's error log says where. |

The median is printed with `number_format_i18n()`, with one decimal only when it is not whole (4 and 2.5), and as a hyphen when it is null.

- [ ] **Step 1: Write the failing tests**

In `bin/test-administrators-dashboard.php`, a block after the Mentor engagement card's (line 2549), with that block's helpers (`capture()`, `has()`, `card_badge()`, `card_foot()`, `ends_with()`):

```php
$mi = array(
	'source' => 'record', 'built' => 1798027200, 'mentoring' => array( 'mentored' => 1167, 'now' => 739, 'graduates' => 437 ),
	'totals' => array( 'active' => 119, 'active_not_listed' => 0, 'inactive' => 6, 'with_students' => 77, 'without_students' => 42, 'over_five' => 18, 'largest' => 131, 'median' => 4.0, 'with_a_graduate' => 48, 'no_active_mentor' => 26, 'naming_none' => 26, 'naming_inactive' => 0, 'naming_no_record' => 0, 'not_started' => 132, 'of_no_record' => 0, 'graduates_of_no_record' => 0 ),
);
$mic     = capture( static function () use ( $mi ) { WPCPM_Administrators_Cards::render_mentor_impact( $mi ); } );
$to_view = WPCPM_Administrators_Dashboard::view_url( 'mentor-impact' );
ck( 'the card is a section at its anchor, folded, its badge the active mentors', array( has( $mic, '<section class="wpcpm-administrator__card" id="wpcpm-mentor-impact">' ), card_badge( $mic ), has( $mic, '119 active mentors, 77 with students now' ) ), array( true, 119, true ) );
ck( 'six tiles in the programs card\'s markup, five with a line', array( substr_count( $mic, 'wpcpm-programs__tile' ), substr_count( $mic, 'wpcpm-programs__l' ) ), array( 6 + 1, 5 ) );
ck( 'each tile its words and number', array( has( $mic, '>42<' ), has( $mic, 'The longest list: 131' ), has( $mic, '437 graduates had a mentor' ), has( $mic, '>739<' ), has( $mic, '26 in the program with no active mentor' ), has( $mic, '>4<' ) ), array_fill( 0, 6, true ) );
ck( 'the muted line, and the way to the view as its last line', array( has( $mic, '1,167 students mentored to date. 132 more have a mentor and have not started yet.' ), ends_with( $mic, card_foot( $to_view, 'Open the Mentor impact view' ) ) ), array( true, true ) );
ck( 'a median that is not whole keeps its decimal, and none is a hyphen', array(
	has( capture( static function () use ( $mi ) { WPCPM_Administrators_Cards::render_mentor_impact( array( 'totals' => array( 'median' => 2.5 ) + $mi['totals'] ) + $mi ); } ), '>2.5<' ),
	has( capture( static function () use ( $mi ) { WPCPM_Administrators_Cards::render_mentor_impact( array( 'totals' => array( 'median' => null ) + $mi['totals'] ) + $mi ); } ), '>-<' ),
), array( true, true ) );
ck( 'no answer, the copies, and an answer with no totals draw nothing', array_map( static function ( $impact ) { return capture( static function () use ( $impact ) { WPCPM_Administrators_Cards::render_mentor_impact( $impact ); } ); }, array( array(), array( 'source' => 'copies' ), array( 'source' => 'record' ) ) ), array( '', '', '' ) );
$down = capture( static function () { WPCPM_Administrators_Cards::render_mentor_impact( array( 'source' => 'unavailable' ) ); } );
ck( 'not counted: the card with one line that names the error log, and no tile', array( has( $down, 'id="wpcpm-mentor-impact"' ), has( $down, 'could not be counted just now. PHP&#039;s error log says where.' ), substr_count( $down, 'wpcpm-programs__tile' ) ), array( true, true, 0 ) );
ck( 'a record with nobody in it: zeros, no division', has( capture( static function () use ( $mi ) { WPCPM_Administrators_Cards::render_mentor_impact( array( 'mentoring' => array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), 'totals' => array( 'median' => null ) + array_fill_keys( array_keys( $mi['totals'] ), 0 ) ) + $mi ); } ), '0 active mentors, 0 with students now' ), true );
```

Change the suite's pins of the Reference view on purpose: the `VIEW_CARDS` pin near line 3667 becomes `array( 'sponsors', 'programs', 'mentor-engagement', 'mentor-impact' )`, and the order pin near line 2534 gains `strpos( $order_src, 'render_mentor_engagement(' ) < strpos( $order_src, 'render_mentor_impact(' )`. Add one check that `collect()` holds the key `mentor_impact`, an empty array while the reader's class is not loaded.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-administrators-dashboard.php`
Expected: a fatal error, `render_mentor_impact()` not defined.

- [ ] **Step 3: Write the card**

`render_mentor_impact()` follows `render_mentor_engagement()` line for line: the same shell (`self::SHELL`, `'open' => false`), the same tiles markup, `WPCPM_UI::intro( ..., 'muted' )` for the muted line, `self::render_screen_line()` for the last line. `collect()` reads `WPCPM_Mentor_Impact::totals()` when the class is loaded, else an empty array. `render_reference()` calls the new card right after Mentor engagement.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-administrators-dashboard.php && php bin/test-return.php`
Expected: every line `ok`. If no `bin/test-return.php` exists, run the suite that pins `WPCPM_Return::ANCHORS` (find it with `grep -l "ANCHORS" bin/test-*.php`).

- [ ] **Step 5: Commit**

```bash
git add includes/ bin/test-administrators-dashboard.php
git commit -m "Administrator Dashboard: the Mentor impact card on The program"
```

### Task A4: The Mentor impact view

**Files:**
- Create: `includes/modules/class-wpcpm-mentor-impact-view.php`
- Create: `bin/test-mentor-impact-view.php`
- Modify: `wpcredits-program-manager.php` (a `require_once` after line 191, the Mentors view's), `uninstall.php` (a `require_once` after line 204)

**Interfaces:**
- Consumes: `WPCPM_Mentor_Impact::report()`; `WPCPM_Mentor_Engagement::report()['rows']` (each with `id`, `calls_held`, `sessions_held`, `notes`); `WPCPM_UI`; `WPCPM_Dates::day()`; `WPCPM_Roles::CAP_MANAGE`; `WPCPM_Administrators_Dashboard::VIEW_ARG`, `view_url()`, `ARG_MENTOR`; `WPCPM_People::on_site()`.
- Produces:
  - `WPCPM_Mentor_Impact_View::VIEW = 'mentor-impact'`, `ARG_SHOW = 'wpcpm_impact_show'`, `ARG_FIND = 'wpcpm_impact_find'`
  - `WPCPM_Mentor_Impact_View::shown(): bool`, true while the record is in charge
  - `WPCPM_Mentor_Impact_View::render( array $frame = array() ): void`, with the Mentors view's frame (`page_name`, `messages`)
  - `WPCPM_Mentor_Impact_View::counts( array $rows ): array`, the six filter counts by key
  - `WPCPM_Mentor_Impact_View::rows( array $rows, string $show, string $find ): array`, the rows of a filter that match a name

The filter, in this order, `all` the default: `all` (All, every row), `with` (With students: active, `now` over 0), `without` (Without a student: active, `now` 0), `over` (More than five students: active, `now` over `WPCPM_Mentor_Impact::MANY`), `graduate` (With a graduate: `graduated` over 0), `inactive` (Inactive). A value that is none of these is `all`.

The exact words:

| Place | Words |
|---|---|
| Title | Mentor impact |
| Lede | `%1$s active mentor; %2$s students with a mentor now.` / `%1$s active mentors; ...` |
| Totals table, caption Totals, columns Figure and Count | Active mentors; Active and not on the Mentors page; Inactive mentors; With students now; Without a student in the program; With more than five students; The longest list; Students per mentor (median); With a graduate; Students mentored to date; Students with a mentor now; Graduates who had a mentor; Students with no active mentor; of them, naming no mentor; of them, naming an inactive mentor; of them, naming a mentor with no record; Not started yet; Students of no record |
| Muted line | A student counts here from Enrolled on, and test schools are left out. The Mentors view also counts registered students and students at test schools, so its count of mentors with no current student can differ. |
| Search | label Find a mentor, hint A name., button Find |
| Mentors table, caption Mentors | Mentor, State, In the program, To date, Graduated, Left, Schools, Calls, Group sessions, Notes, Since |
| No row | No mentor matches. |
| Areas table, caption Contribution areas | Area, Mentors, On the public page (Yes, or No: fewer than five mentors) |
| Could not be counted | The mentor impact figures could not be counted just now. PHP's error log says where. |

- [ ] **Step 1: Write the failing test**

`bin/test-mentor-impact-view.php` loads the kit as `bin/test-mentors-view.php` does (its lines 640 to 700: the escaping and number stand-ins, `add_query_arg()`, `remove_accents()`, `bin/stubs/caps.php`, the stand-in `WPCPM_Administrators_Dashboard` with `ARG_MENTOR` added, then `class-wpcpm-icons.php`, `class-wpcpm-form-errors.php`, `class-wpcpm-ui.php`, `class-wpcpm-dates.php`) and that suite's `table_rows()` and `filter_counts()` helpers. `WPCPM_Mentor_Impact`, `WPCPM_Mentor_Engagement` and `WPCPM_People` are stand-in classes: `report()` answers `$GLOBALS['report']` and `$GLOBALS['engagement']`, `on_site()` answers `$GLOBALS['on_site']`, and `WPCPM_Mentor_Impact::MANY` is 5. `draw( array $get = array(), $viewer = 7 )` sets `$_GET` and the viewer and captures `render()` with the Mentors view suite's frame.

```php
$row = static function ( $key, $name, $state, $now, $to_date, $graduated, $left, $user_id = 0 ) {
	return array( 'key' => $key, 'post_id' => 1, 'user_id' => $user_id, 'name' => $name, 'state' => $state, 'since' => 'mT' === $key ? 0 : gmmktime( 0, 0, 0, 9, 10, 2025 ), 'now' => $now, 'to_date' => $to_date, 'graduated' => $graduated, 'left' => $left, 'schools' => min( 1, $to_date ) );
};
$GLOBALS['report'] = array(
	'source' => 'record', 'built' => 1798027200, 'mentoring' => array( 'mentored' => 16, 'now' => 9, 'graduates' => 3 ),
	'totals' => array( 'active' => 4, 'active_not_listed' => 1, 'inactive' => 1, 'with_students' => 2, 'without_students' => 2, 'over_five' => 1, 'largest' => 6, 'median' => 4.5, 'with_a_graduate' => 2, 'no_active_mentor' => 3, 'naming_none' => 1, 'naming_inactive' => 1, 'naming_no_record' => 1, 'not_started' => 3, 'of_no_record' => 2, 'graduates_of_no_record' => 1 ),
	'rows'   => array( $row( 'mP', 'Pădure <b>Înaltă</b>', 'active', 6, 6, 0, 0, 41 ), $row( 'mQ', 'Made-up Mentor', 'active', 3, 4, 1, 0, 42 ), $row( 'mR', 'Another Mentor', 'inactive', 1, 3, 1, 1 ), $row( 'mS', '', 'active', 0, 0, 0, 0 ), $row( 'mT', 'Quiet Mentor', 'active', 0, 0, 0, 0, 43 ) ),
	'areas'  => array( array( 'name' => 'Core & <i>more</i>', 'mentors' => 5, 'public' => true ), array( 'name' => 'Docs', 'mentors' => 2, 'public' => false ) ),
);
$GLOBALS['engagement'] = array( 'rows' => array( array( 'id' => 41, 'calls_held' => 6, 'sessions_held' => 2, 'notes' => 9 ), array( 'id' => 43, 'calls_held' => 0, 'sessions_held' => 0, 'notes' => 0 ) ), 'summary' => array() );
$GLOBALS['on_site']    = true;

$page = draw();
ck( 'the head: the title and the lede', array( 1, 1 ), array( substr_count( $page, '<p class="wpcpm-head__title">Mentor impact</p>' ), substr_count( $page, '<p class="wpcpm-head__lede">4 active mentors; 9 students with a mentor now.</p>' ) ) );
ck( 'the filter and its counts, All current', filter_counts( $page ), array( 'all' => array( 'All', '5' ), 'with' => array( 'With students', '2' ), 'without' => array( 'Without a student', '2' ), 'over' => array( 'More than five students', '1' ), 'graduate' => array( 'With a graduate', '2' ), 'inactive' => array( 'Inactive', '1' ) ) );
$tables = explode( '</table>', $page );
ck( 'three tables: the totals, the mentors, the areas', count( $tables ) - 1, 3 );
ck( 'the totals, each figure and its count, the median with its decimal', array_slice( table_rows( $tables[0] ), 0, 9 ), array( array( 'Active mentors', '4' ), array( 'Active and not on the Mentors page', '1' ), array( 'Inactive mentors', '1' ), array( 'With students now', '2' ), array( 'Without a student in the program', '2' ), array( 'With more than five students', '1' ), array( 'The longest list', '6' ), array( 'Students per mentor (median)', '4.5' ), array( 'With a graduate', '2' ) ) );
ck( 'the mentors, in the order the report gives, engagement beside the counts, a hyphen with no account or no row, a key for no name, Not recorded for no since', table_rows( $tables[1] ), array(
	array( 'Pădure <b>Înaltă</b>', 'Active', '6', '6', '0', '0', '1', '6', '2', '9', 'September 10, 2025' ),
	array( 'Made-up Mentor', 'Active', '3', '4', '1', '0', '1', '-', '-', '-', 'September 10, 2025' ),
	array( 'Another Mentor', 'Inactive', '1', '3', '1', '1', '1', '-', '-', '-', 'September 10, 2025' ),
	array( 'mS', 'Active', '0', '0', '0', '0', '0', '-', '-', '-', 'September 10, 2025' ),
	array( 'Quiet Mentor', 'Active', '0', '0', '0', '0', '0', '0', '0', '0', 'Not recorded' ),
) );
ck( 'a name is text, and the row\'s one link, to the mentor\'s card in the Mentors view', array( false === strpos( $page, '<b>Înaltă' ), substr_count( $tables[1], '<a ' ), 1 === substr_count( $tables[1], 'href="https://example.org/administrator-dashboard/?wpcpm_view=mentors&amp;wpcpm_mentor=mP"' ) ), array( true, 5, true ) );
ck( 'the areas, the small one marked, a name as text', array( table_rows( $tables[2] ), false === strpos( $page, '<i>more' ) ), array( array( array( 'Core & <i>more</i>', '5', 'Yes' ), array( 'Docs', '2', 'No: fewer than five mentors' ) ), true ) );
ck( 'the muted line on how the count differs from the Mentors view\'s, once', substr_count( $page, 'The Mentors view also counts registered students and students at test schools' ), 1 );
ck( 'read-only: one form, which gets, and no button but Find', array( substr_count( $page, '<form' ), substr_count( $page, 'method="get"' ), substr_count( $page, '<button' ) ), array( 1, 1, 1 ) );

ck( 'each filter its rows', array_map( static function ( $show ) { return array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], $show, '' ), 'key' ); }, array( 'all', 'with', 'without', 'over', 'graduate', 'inactive', 'nonsense' ) ), array( array( 'mP', 'mQ', 'mR', 'mS', 'mT' ), array( 'mP', 'mQ' ), array( 'mS', 'mT' ), array( 'mP' ), array( 'mQ', 'mR' ), array( 'mR' ), array( 'mP', 'mQ', 'mR', 'mS', 'mT' ) ) );
ck( 'find: a name, accents and case aside; never a key', array( array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'padure inalta' ), 'key' ), WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'mQ' ) ), array( array( 'mP' ), array() ) );
ck( 'find: part of a name', array_column( WPCPM_Mentor_Impact_View::rows( $GLOBALS['report']['rows'], 'all', 'MENTOR' ), 'key' ), array( 'mQ', 'mR', 'mT' ) );
$found = draw( array( 'wpcpm_impact_show' => 'with', 'wpcpm_impact_find' => 'made-up "<script>' ) );
ck( 'a search never narrows the filter\'s counts, keeps the filter, and is text in its field', array( filter_counts( $found ) === filter_counts( $page ), has( $found, 'No mentor matches.' ), false === strpos( $found, '"<script>' ), has( $found, 'name="wpcpm_impact_show" value="with"' ) ), array( true, true, true, true ) );

$GLOBALS['report'] = array( 'source' => 'unavailable' );
$down              = draw();
ck( 'not counted: the head, one line, no table', array( has( $down, 'Mentor impact' ), has( $down, 'could not be counted just now.' ), substr_count( $down, '<table' ) ), array( true, true, 0 ) );
$GLOBALS['report'] = array( 'source' => 'record', 'built' => 1, 'mentoring' => array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), 'totals' => array( 'median' => null ) + array_fill_keys( array( 'active', 'active_not_listed', 'inactive', 'with_students', 'without_students', 'over_five', 'largest', 'with_a_graduate', 'no_active_mentor', 'naming_none', 'naming_inactive', 'naming_no_record', 'not_started', 'of_no_record', 'graduates_of_no_record' ), 0 ), 'rows' => array(), 'areas' => array() );
$empty             = draw();
ck( 'nobody in the record: zeros, a hyphen for the median, No mentor matches, no areas table', array( has( $empty, '0 active mentors; 0 students with a mentor now.' ), has( $empty, 'No mentor matches.' ), substr_count( $empty, '<table' ) ), array( true, true, 1 ) );
ck( 'a viewer who does not manage the program gets nothing', draw( array(), 31 ), '' );
$GLOBALS['on_site'] = false;
ck( 'shown() follows the record', WPCPM_Mentor_Impact_View::shown(), false );
```

The `remove_accents()` stand-in of the Mentors view suite covers the letters of the first row's name. Keep five layout cases with `wpcpm_layout_keep( 'Mentor impact view: ' . $name, $html, 'administrator/mentors' )`, as the Mentors view suite does at its line 1219: all, a filter, a find with no match, not counted, and a name of one unbroken 100-letter word.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-mentor-impact-view.php`
Expected: a fatal error, class `WPCPM_Mentor_Impact_View` not found.

- [ ] **Step 3: Write the view**

Follow `WPCPM_Mentors_View` part for part: `render()` (the capability, the frame, the head, the messages, the bar, the list), `render_head()`, `render_bar()` (one `get` form with the hidden view argument, `WPCPM_UI::filter()` and `WPCPM_UI::search()` in `<div class="wpcpm-ui-bar">`). The three tables are the kit's (`table_open()`, `row_open()`, `cell()`, `table_close()`): no markup of the view's own beyond the bar. An empty name is drawn as the key, as the Mentors view draws it. Calls, group sessions and notes come from one call of `WPCPM_Mentor_Engagement::report()`, its rows indexed by `id`; a row with no account, or an account with no engagement row, gets hyphens. The report is read once a request.

- [ ] **Step 4: Run it and see it pass, with the kit's own pins**

Run: `php bin/test-mentor-impact-view.php && php bin/test-ui-parts.php && php bin/test-ui-layout.php && php bin/test-uninstall.php`
Expected: all pass. `bin/test-ui-parts.php` lists by name the files that write `wpcpm-ui-bar` by hand (near line 934) and the files that call `WPCPM_UI::breakable()` (near line 987): add the new file to each list, with a comment that names this view.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-mentor-impact-view.php wpcredits-program-manager.php uninstall.php bin/
git commit -m "Administrator Dashboard: the Mentor impact view, a row per mentor"
```

### Task A5: The view in the dashboard's menu

**Files:**
- Modify: `includes/modules/class-wpcpm-administrators-dashboard.php` (a constant beside line 72; the routing near line 394; `view()` near line 433; the menu near line 823)
- Modify: `bin/test-administrators-dashboard.php`

**Interfaces:**
- Consumes: `WPCPM_Mentor_Impact_View::shown()`, `render( array $frame )`.
- Produces: `WPCPM_Administrators_Dashboard::VIEW_MENTOR_IMPACT = 'mentor-impact'`; the menu row Mentor impact, icon `route`, right after Mentors; the view drawn at `?wpcpm_view=mentor-impact`.

- [ ] **Step 1: Write the failing tests**

In `bin/test-administrators-dashboard.php`, after the Mentors view's block (line 3189), in that block's own style. The view's class is not loaded in this suite, so first:

```php
$_GET[ WPCPM_Administrators_Dashboard::VIEW_ARG ] = 'mentor-impact';
$impact_absent = WPCPM_Administrators_Dashboard::render( array() );
ck( 'Mentor impact: with its class not loaded the address draws the Overview, and the menu has no row for it', array( has( $impact_absent, 'wpcpm-administrator--overview' ), has( $impact_absent, 'wpcpm_view=mentor-impact"' ) ), array( true, false ) );
```

then a stand-in `WPCPM_Mentor_Impact_View` (with `$calls`, `render()` printing `<p data-mentor-impact-view="1">` and calling the frame's messages, and `shown()` answering `$GLOBALS['impact_shown']`), and:

```php
$GLOBALS['impact_shown'] = false;
$impact_off              = WPCPM_Administrators_Dashboard::render( array() );
ck( 'Mentor impact: while the record is not in charge, the Overview is drawn and the menu has no row', array( has( $impact_off, 'wpcpm-administrator--overview' ), has( $impact_off, 'wpcpm_view=mentor-impact"' ) ), array( true, false ) );
$GLOBALS['impact_shown'] = true;
$impact_page             = WPCPM_Administrators_Dashboard::render( array() );
unset( $_GET[ WPCPM_Administrators_Dashboard::VIEW_ARG ] );
$impact_nav = menu_items( $impact_page );
ck( 'Mentor impact: the view is drawn named mentor-impact, with the frame the Mentors view gets, its row current', array( has( $impact_page, 'wpcpm-administrator--mentor-impact' ), has( $impact_page, 'data-mentor-impact-view="1"' ), WPCPM_Mentor_Impact_View::$calls, $impact_nav['Mentor impact']['current'] ?? null, $impact_nav['Mentors']['current'] ?? null ), array( true, true, array( array( array( 'page_name', 'messages' ), '', true ) ), true, false ) );
ck( 'Mentor impact: the row after Mentors, its icon the route, no badge, at the page\'s address with the view', array( array_slice( array_keys( $impact_nav ), 0, 6 ), $impact_nav['Mentor impact']['url'] ?? null, $impact_nav['Mentor impact']['badge'] ?? null, has( $impact_page, WPCPM_Icons::svg( 'route', 20 ) ) ), array( array( 'Overview', 'Watch', 'Students', 'Mentors', 'Mentor impact', 'The program' ), $admin_page_url . '?wpcpm_view=mentor-impact', '', true ) );
ck( 'the dashboard\'s name for the view', WPCPM_Administrators_Dashboard::VIEW_MENTOR_IMPACT, 'mentor-impact' );
unset( $GLOBALS['impact_shown'] );
```

The suite's check near line 3098 holds the Overview, Watch and Talks drawings byte for byte with the view rows taken out: widen `without_view_items()`'s pattern to `(?:students|mentors|mentor-impact)` only if a later drawing in the suite needs it. The docblock line of `view_url()` that another check reads (line 3106) is left as it is.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-administrators-dashboard.php`
Expected: FAIL on the new lines, the constant not defined.

- [ ] **Step 3: Wire the view**

`view()` answers `mentor-impact` only while the view's class is loaded and its `shown()` is true, as it answers Talks only while `talks_shown()`. The routing calls `WPCPM_Mentor_Impact_View::render( self::people_frame() )`. The menu row is added right after the Mentors row, under the same two conditions.

- [ ] **Step 4: Run every suite and every check**

Run: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done`
Expected: no line printed. The run takes a few minutes: run it in the background. A suite that fails on `main` too is reported by name and not fixed here.

Run: `php bin/check-references.php && php bin/check-spelling.php && sh bin/check-standards.sh && php bin/build-docs.php && git status --short`
Expected: each ends without a finding in a file this plan touched, and `build-docs.php` leaves no file changed. If it changes one, commit it with this task.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-administrators-dashboard.php bin/test-administrators-dashboard.php
git commit -m "Administrator Dashboard: Mentor impact in the menu, while the record is in charge"
```

---

# Part B: wpcredits-theme

Before the first task:

```bash
git -C ~/GitHub/wpcredits-theme worktree add .worktrees/mentor-impact -b feature/mentor-impact refs/heads/main
```

then, in the new worktree, run every suite once as the baseline: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done`. Expected: no line printed.

The files to follow: `inc/stats.php`, `blocks/stats-section/`, `assets/js/stats.js`, `bin/test-stats.php`, `bin/test-stats-js.php` with `bin/js/stats-harness.js`, on the WordPress of `bin/stubs/hub-wp.php`.

What the block prints, in the stats page's own scope so `assets/css/stats.css` dresses it:

```html
<div class="wpc-stats-block wpc-mentor-impact-block wpc-mentor-impact-block--mentors wp-block-wpcredits-mentor-impact-section"><div class="wpc-stats wpc-stats--section" data-section="mentors">…</div></div>
<div class="wpc-stats-block wpc-mentor-impact-block wpc-mentor-impact-block--updated wp-block-wpcredits-mentor-impact-section"><p class="wpc-stats-updated">…</p></div>
```

### Task B1: The sections the server draws

**Files:**
- Create: `inc/mentor-impact.php`
- Modify: `functions.php` (one `require_once` after line 51, `inc/stats.php`)
- Create: `bin/test-mentor-impact.php`

**Interfaces:**
- Consumes: the contract; `wpcredits_stats_are_counts()`, `wpcredits_stats_is_list()`, `wpcredits_stats_are_strings()`, `wpcredits_stats_card_html()`, `wpcredits_stats_updated_html()` of `inc/stats.php`.
- Produces:
  - `WPCREDITS_MENTOR_IMPACT_SECTIONS`, the five keys in page order: `updated`, `mentors`, `mentoring`, `growth`, `teams`
  - `wpcredits_mentor_impact_answer()`, what the filter `wpcpm_mentor_impact` answers, unchecked
  - `wpcredits_mentor_impact_is_answer( $answer ): bool`
  - `wpcredits_mentor_impact_why_not_drawn( $answer, bool $is_administrator ): string` and `wpcredits_mentor_impact_take_notice_turn(): bool`
  - `wpcredits_mentor_impact_section_html( string $section, array $answer ): string`, a section's inner HTML; `''` for a key it does not know and for `teams` with no team
  - `wpcredits_mentor_impact_data_attribute( string $section, array $answer ): string`, ` data-mentor-growth="…"` for `growth` with at least one month, built key by key from the three lists; else `''`

The exact words:

| Section | Words |
|---|---|
| mentors | label The mentors; cards Active mentors, Countries they mentor from, Languages they mentor in |
| mentoring | label The mentoring; cards Students mentored to date, Students with a mentor now, Graduates who had a mentor |
| growth | heading How the mentor community has grown; under it Today's active mentors by the month they joined; legend Joined, Cumulative; the canvas `<canvas class="wpc-mentor-growth" role="img">` with the label Bar chart of today's active mentors by the month they joined, with a line for the running total. |
| teams | label Contribution areas mentors cover; under it The areas of the WordPress project that at least five mentors name, with the number of mentors for each.; each chip `<span class="skill">Name <b class="wpc-mentor-impact__n">62</b></span>` |
| not drawn, could not be read | Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now. |
| not drawn, not the contract | Mentor impact figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read. |

Every card's figure goes through `number_format_i18n()`. The legend never says "activated".

- [ ] **Step 1: Write the failing test**

`bin/test-mentor-impact.php` loads `bin/stubs/hub-wp.php`, `inc/stats.php` and `inc/mentor-impact.php`, with the `ck()` helper and the `wp_register_script()` stand-in of `bin/test-stats.php` (its lines 28 to 57), and one callback on `wpcpm_mentor_impact` that returns `$GLOBALS['impact_answer']`.

```php
$impact = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'mentors'   => array( 'active' => 119, 'countries' => 31, 'languages' => 21 ),
	'mentoring' => array( 'mentored' => 1167, 'now' => 739, 'graduates' => 437 ),
	'growth'    => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 7, 4, 6 ), 'cumulative' => array( 109, 113, 119 ) ),
	'teams'     => array( array( 'name' => 'Community', 'mentors' => 62 ), array( 'name' => 'R&D <b>"lab"</b>', 'mentors' => 5 ) ),
);

ck( 'the five sections, in page order', WPCREDITS_MENTOR_IMPACT_SECTIONS, array( 'updated', 'mentors', 'mentoring', 'growth', 'teams' ) );
ck( 'updated: the stats page\'s own line', wpcredits_mentor_impact_section_html( 'updated', $impact ), '<p class="wpc-stats-updated">Figures last updated on <time datetime="2026-12-23">December 23, 2026</time>.</p>' );
ck( 'mentors: the label and three cards', wpcredits_mentor_impact_section_html( 'mentors', $impact ), '<div class="act-label">The mentors</div><div class="cards"><div class="card"><div class="num">119</div><div class="lbl">Active mentors</div></div><div class="card"><div class="num">31</div><div class="lbl">Countries they mentor from</div></div><div class="card"><div class="num">21</div><div class="lbl">Languages they mentor in</div></div></div>' );
ck( 'mentoring: the label and three cards, a thousand with its comma', wpcredits_mentor_impact_section_html( 'mentoring', $impact ), '<div class="act-label">The mentoring</div><div class="cards"><div class="card"><div class="num">1,167</div><div class="lbl">Students mentored to date</div></div><div class="card"><div class="num">739</div><div class="lbl">Students with a mentor now</div></div><div class="card"><div class="num">437</div><div class="lbl">Graduates who had a mentor</div></div></div>' );
$growth = wpcredits_mentor_impact_section_html( 'growth', $impact );
ck( 'growth: the stats chart\'s frame, a canvas of its own, a legend of two that never says activated', array( 0 === strpos( $growth, '<div class="chart-container"><h3>How the mentor community has grown</h3>' ), substr_count( $growth, '<canvas class="wpc-mentor-growth" role="img" aria-label="' ), substr_count( $growth, '<i class="is-joined"></i>Joined' ), substr_count( $growth, '<i class="is-line is-cumulative"></i>Cumulative' ), stripos( $growth, 'activated' ), strpos( $growth, 'wpct-growth' ) ), array( true, 1, 1, 1, false, false ) );
$teams = wpcredits_mentor_impact_section_html( 'teams', $impact );
ck( 'teams: a chip an area with its mentors, in the order answered', array( substr_count( $teams, '<span class="skill">' ), substr_count( $teams, '<span class="skill">Community <b class="wpc-mentor-impact__n">62</b></span>' ) ), array( 2, 1 ) );
ck( 'an area\'s name is text, not markup', array( strpos( $teams, '<b>"lab"' ), substr_count( $teams, 'R&amp;D &lt;b&gt;&quot;lab&quot;&lt;/b&gt;' ) ), array( false, 1 ) );
ck( 'no area at least five mentors name: the section is nothing', wpcredits_mentor_impact_section_html( 'teams', array( 'teams' => array() ) + $impact ), '' );
ck( 'a key that is no section', wpcredits_mentor_impact_section_html( 'hours', $impact ), '' );

ck( 'the chart is handed the three lists and nothing else', wpcredits_mentor_impact_data_attribute( 'growth', array( 'growth' => $impact['growth'] + array( 'names' => array( 'x' ) ) ) + $impact ), ' data-mentor-growth="' . esc_attr( '{"months":["2026-10","2026-11","2026-12"],"joined":[7,4,6],"cumulative":[109,113,119]}' ) . '"' );
ck( 'no month yet, or another section: no attribute', array( wpcredits_mentor_impact_data_attribute( 'growth', array( 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ) ) + $impact ), wpcredits_mentor_impact_data_attribute( 'mentors', $impact ) ), array( '', '' ) );

// Review focus 1: what the plugin hands over is checked whole.
ck( 'the contract is an answer', wpcredits_mentor_impact_is_answer( $impact ), true );
$not = array(
	'no plugin' => null, 'the copies' => array( 'source' => 'copies' ), 'not read' => array( 'source' => 'unavailable' ),
	'no built' => array_diff_key( $impact, array( 'built' => 1 ) ), 'a part missing' => array_diff_key( $impact, array( 'mentoring' => 1 ) ), 'a part that is no array' => array( 'teams' => 'many' ) + $impact,
	'a negative count' => array( 'mentors' => array( 'active' => -1 ) + $impact['mentors'] ) + $impact, 'a count as text' => array( 'mentoring' => array( 'now' => '739' ) + $impact['mentoring'] ) + $impact,
	'lists of two lengths' => array( 'growth' => array( 'joined' => array( 7, 4 ) ) + $impact['growth'] ) + $impact, 'months out of order' => array( 'growth' => array( 'months' => array( '2026-11', '2026-10', '2026-12' ) ) + $impact['growth'] ) + $impact,
	'a month that is none' => array( 'growth' => array( 'months' => array( '2026-10', 'soon', '2026-12' ) ) + $impact['growth'] ) + $impact, 'a keyed list' => array( 'growth' => array( 'joined' => array( 'a' => 7, 'b' => 4, 'c' => 6 ) ) + $impact['growth'] ) + $impact,
	'a team with no count' => array( 'teams' => array( array( 'name' => 'Core' ) ) ) + $impact, 'a team whose name is no text' => array( 'teams' => array( array( 'name' => array( 'x' ), 'mentors' => 5 ) ) ) + $impact, 'a team with an empty name' => array( 'teams' => array( array( 'name' => ' ', 'mentors' => 5 ) ) ) + $impact,
);
foreach ( $not as $label => $handed ) {
	ck( 'no answer to draw: ' . $label, wpcredits_mentor_impact_is_answer( $handed ), false );
}
ck( 'a record with nobody in it is an answer', wpcredits_mentor_impact_is_answer( array( 'mentors' => array( 'active' => 0, 'countries' => 0, 'languages' => 0 ), 'mentoring' => array( 'mentored' => 0, 'now' => 0, 'graduates' => 0 ), 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ), 'teams' => array() ) + $impact ), true );
ck( 'a visitor is told nothing; an Administrator why, and nothing where no figures are expected', array( wpcredits_mentor_impact_why_not_drawn( $not['not read'], false ), wpcredits_mentor_impact_why_not_drawn( $not['not read'], true ), wpcredits_mentor_impact_why_not_drawn( $not['a part missing'], true ), wpcredits_mentor_impact_why_not_drawn( null, true ), wpcredits_mentor_impact_why_not_drawn( $not['the copies'], true ), wpcredits_mentor_impact_why_not_drawn( $impact, true ) ), array( '', 'Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.', 'Mentor impact figures are not drawn: the WPCredits Program Manager answered figures this theme cannot read.', '', '', '' ) );
```

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-mentor-impact.php`
Expected: a fatal error, `inc/mentor-impact.php` not found.

- [ ] **Step 3: Write `inc/mentor-impact.php`**

Each function is its namesake in `inc/stats.php` for this answer. Every visible string goes through `esc_html__()` or `esc_html()` with the text domain `wpcredits-theme`. A month is `YYYY-MM` with a month from 01 to 12, and the months rise strictly. The data attribute is escaped as the stats one is, with `JSON_HEX_AMP`.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-mentor-impact.php && php bin/test-stats.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add inc/mentor-impact.php functions.php bin/test-mentor-impact.php
git commit -m "Mentor impact section: the sections drawn on the server from the plugin's answer"
```

### Task B2: The block

**Files:**
- Create: `blocks/mentor-impact-section/block.json`, `index.js`, `index.asset.php`, `render.php`
- Modify: `functions.php` (one `register_block_type()` line after `blocks/stats-section`, line 129)
- Modify: `bin/test-mentor-impact.php`

**Interfaces:**
- Consumes: everything Task B1 produces.
- Produces: the block `wpcredits/mentor-impact-section`, one attribute `section` (string, default `mentors`), five inserter variations (Last updated, The mentors, The mentoring, Mentor growth, Contribution areas), the supports of `wpcredits/stats-section`, title Mentor impact section, rendered as shown at the top of Part B.

- [ ] **Step 1: Write the failing test**

Add to `bin/test-mentor-impact.php`, with `render( array $attributes )` a one-line helper over `wpcredits_test_block( 'wpcredits/mentor-impact-section', $attributes )`:

```php
$GLOBALS['impact_answer'] = $impact;
ck( 'a section: the wrapper with the stats block\'s class and its own, then the stats scope', 1, preg_match( '/^<div class="[^"]*\bwpc-stats-block wpc-mentor-impact-block wpc-mentor-impact-block--mentoring\b[^"]*"><div class="wpc-stats wpc-stats--section" data-section="mentoring">.*<\/div><\/div>$/s', render( array( 'section' => 'mentoring' ) ) ) );
ck( 'the updated line in its wrapper, with no scope', 1, preg_match( '/^<div class="[^"]*\bwpc-mentor-impact-block--updated\b[^"]*"><p class="wpc-stats-updated">.*<\/p><\/div>$/s', render( array( 'section' => 'updated' ) ) ) );
ck( 'the growth section carries its lists', 1, substr_count( render( array( 'section' => 'growth' ) ), '<div class="wpc-stats wpc-stats--section" data-section="growth" data-mentor-growth="' ) );
ck( 'no section given: the mentors', 1, substr_count( render( array() ), 'data-section="mentors"' ) );
ck( 'a section the block does not know, and a teams section with no team, print nothing', array( render( array( 'section' => 'hours' ) ), ( static function () use ( $impact ) { $GLOBALS['impact_answer'] = array( 'teams' => array() ) + $impact; return render( array( 'section' => 'teams' ) ); } )() ), array( '', '' ) );

foreach ( array( 'the copies' => array( 'source' => 'copies' ), 'no plugin' => null ) as $label => $handed ) {
	$GLOBALS['impact_answer'] = $handed;
	$GLOBALS['caps']          = array( 'manage_options' );
	ck( $label . ': nothing is printed, to an Administrator too', render( array( 'section' => 'mentors' ) ), '' );
}
$GLOBALS['impact_answer'] = array( 'source' => 'unavailable' );
$GLOBALS['caps']          = array();
$GLOBALS['enqueued']      = array();
$GLOBALS['scripts']       = array();
ck( 'the record not read: a visitor sees nothing, and nothing is asked for', array( render( array( 'section' => 'growth' ) ), $GLOBALS['enqueued'], $GLOBALS['scripts'] ), array( '', array(), array() ) );
$GLOBALS['caps'] = array( 'manage_options' );
$first           = render( array( 'section' => 'mentors' ) );
ck( 'an Administrator is told once a page, in the stats page\'s own line', array( substr_count( $first, '<p class="wpc-stats-skipped">Mentor impact figures are not drawn: the WPCredits Program Manager could not read the record just now.</p>' ), render( array( 'section' => 'mentoring' ) ) ), array( 1, '' ) );
$GLOBALS['caps'] = array();

$json = json_decode( file_get_contents( WPCREDITS_THEME_DIR . 'blocks/mentor-impact-section/block.json' ), true );
ck( 'block.json: the name, the attribute, the supports', array( $json['name'], $json['attributes']['section']['default'], $json['supports']['align'], $json['supports']['html'] ), array( 'wpcredits/mentor-impact-section', 'mentors', array( 'wide', 'full' ), false ) );
ck( 'the editor script names a variation for each section', 5, preg_match_all( '/section:\s*\'(' . implode( '|', WPCREDITS_MENTOR_IMPACT_SECTIONS ) . ')\'/', (string) file_get_contents( WPCREDITS_THEME_DIR . 'blocks/mentor-impact-section/index.js' ) ) );
```

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-mentor-impact.php`
Expected: FAIL from the first new line, the block not registered.

- [ ] **Step 3: Write the block**

The four files are `blocks/stats-section/`'s, for this block's name, sections and functions. `render.php` asks the filter once, unchecked, so the figures and the reason there are none come from one answer.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-mentor-impact.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add blocks/mentor-impact-section functions.php bin/test-mentor-impact.php
git commit -m "Mentor impact section: the block wpcredits/mentor-impact-section"
```

### Task B3: The chart and the styles

**Files:**
- Create: `assets/js/mentor-impact.js`, `assets/css/mentor-impact.css`
- Modify: `inc/mentor-impact.php` (register on `init`, enqueue when a section is rendered), `blocks/mentor-impact-section/render.php`
- Create: `bin/js/mentor-impact-harness.js`, `bin/test-mentor-impact-js.php`
- Modify: `bin/test-mentor-impact.php`

**Interfaces:**
- Consumes: the `data-mentor-growth` attribute and the canvas `wpc-mentor-growth` of Task B1; the script handle `wpcredits-stats-chart` and the style handle `wpcredits-stats` that `inc/stats.php` registers.
- Produces:
  - the style `wpcredits-mentor-impact` (`assets/css/mentor-impact.css`, after `wpcredits-stats`, at `WPCREDITS_VERSION`)
  - the script `wpcredits-mentor-impact` (`assets/js/mentor-impact.js`, after `wpcredits-stats-chart` alone, at `WPCREDITS_VERSION`, deferred, in the footer)
  - `wpcredits_mentor_impact_enqueue( string $section ): void`: every section takes both stylesheets, `growth` takes the script

The stylesheet holds only what `stats.css` does not: the gap above a mentor impact block that follows another (the stats sheet's own gap, its lines 426 to 433, for `.wpc-mentor-impact-block + .wpc-mentor-impact-block`, none above `--updated`), and the count in a chip, `.wpc-stats .skill .wpc-mentor-impact__n` (Inter, weight 600, the ink color the sheet already names, 6px to the left of the name). No new color, no shadow, no radius of its own.

- [ ] **Step 1: Write the failing tests**

`bin/js/mentor-impact-harness.js` is `bin/js/stats-harness.js` with the map taken out, reading `assets/js/mentor-impact.js`. `bin/test-mentor-impact-js.php` follows `bin/test-stats-js.php`: the pages are what the block prints for `$impact` of Task B1.

```php
$whole = wpcredits_test_block( 'wpcredits/mentor-impact-section', array( 'section' => 'growth' ) );
$odd   = '<div class="wpc-stats" data-mentor-growth="%s"><canvas class="wpc-mentor-growth"></canvas></div>';
$pages = array(
	'whole' => $whole, 'nolibs' => $whole, 'still' => $whole, 'badchart' => $whole . $whole,
	'bare'   => ( static function () use ( $impact ) { $GLOBALS['impact_answer'] = array( 'growth' => array( 'months' => array(), 'joined' => array(), 'cumulative' => array() ) ) + $impact; return wpcredits_test_block( 'wpcredits/mentor-impact-section', array( 'section' => 'growth' ) ); } )(),
	'broken' => sprintf( $odd, '{not json' ), 'shapeless' => sprintf( $odd, 'null' ), 'nomonths' => sprintf( $odd, esc_attr( '{"months":[],"joined":[],"cumulative":[]}' ) ),
	'stats'  => '<div class="wpc-stats" data-growth="' . esc_attr( '{"months":["2026-12"],"joined":[1],"graduated":[0],"cumulative":[1]}' ) . '"><canvas class="wpct-growth"></canvas></div>',
);
// ... run the harness as bin/test-stats-js.php does ...
$got = $ran['whole'];
ck( 'one chart, on the mentor growth canvas', array( count( $got['charts'] ), $got['charts'][0]['canvas'] ), array( 1, 'wpc-mentor-growth' ) );
ck( 'its labels and two series: bars for Joined, a line for the running total, each on its own axis', array( $got['charts'][0]['data']['labels'], array_column( $got['charts'][0]['data']['datasets'], 'label' ), array_column( $got['charts'][0]['data']['datasets'], 'data' ), array_column( $got['charts'][0]['data']['datasets'], 'type' ), array_column( $got['charts'][0]['data']['datasets'], 'yAxisID' ) ), array( array( '2026-10', '2026-11', '2026-12' ), array( 'Joined', 'Cumulative' ), array( array( 7, 4, 6 ), array( 109, 113, 119 ) ), array( 'bar', 'line' ), array( 'y', 'y1' ) ) );
ck( 'the brand and the muted color, the page\'s own legend, Inter, the chart filling its box', array( array_column( $got['charts'][0]['data']['datasets'], 'backgroundColor' ), $got['charts'][0]['options']['plugins']['legend']['display'], 0 === strpos( $got['charts'][0]['options']['scales']['x']['ticks']['font']['family'], 'Inter' ), $got['charts'][0]['options']['maintainAspectRatio'] ), array( array( '#3858e9', '#656a71' ), false, true, false ) );
ck( 'less motion asked for: the chart does not animate', array( array_key_exists( 'animation', $got['charts'][0]['options'] ), $ran['still']['charts'][0]['options']['animation'] ?? null ), array( false, false ) );
foreach ( array( 'bare' => 'no growth section', 'broken' => 'data that is not JSON', 'nolibs' => 'no library', 'shapeless' => 'data of another shape', 'nomonths' => 'no month', 'stats' => 'the stats page\'s own chart' ) as $page => $label ) {
	ck( $label . ': no chart, no error', array( $ran[ $page ]['charts'], $ran[ $page ]['error'] ), array( array(), null ) );
}
ck( 'a chart that fails does not stop the page, and the console says what failed', array( $ran['badchart']['error'], count( $ran['badchart']['logged'] ) ), array( null, 2 ) );
```

In `bin/test-mentor-impact.php`, in the style of the stats suite's lines 353 and 397 to 402:

```php
foreach ( array( 'updated' => array(), 'mentors' => array(), 'mentoring' => array(), 'growth' => array( 'wpcredits-mentor-impact' ), 'teams' => array() ) as $section => $wanted ) {
	$GLOBALS['enqueued'] = array();
	$GLOBALS['scripts']  = array();
	render( array( 'section' => $section ) );
	ck( $section . ': the stylesheets and the script it asks for', array( $GLOBALS['enqueued'], array_keys( $GLOBALS['scripts'] ) ), array( array( 'wpcredits-stats', 'wpcredits-mentor-impact' ), $wanted ) );
}
ck( 'the sheet after the stats page\'s, the script after Chart.js alone, deferred in the footer, both at the theme\'s version', array( $GLOBALS['styles']['wpcredits-mentor-impact'][1], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][1], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][3], $GLOBALS['styles']['wpcredits-mentor-impact'][2], $GLOBALS['registered_scripts']['wpcredits-mentor-impact'][2] ), array( array( 'wpcredits-stats' ), array( 'wpcredits-stats-chart' ), array( 'strategy' => 'defer', 'in_footer' => true ), WPCREDITS_VERSION, WPCREDITS_VERSION ) );
$sheet = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/mentor-impact.css' );
ck( 'the sheet: no color of its own, no shadow, no dash that is not a hyphen', array( preg_match( '/#[0-9a-f]{3,8}\b|rgba?\(|box-shadow/i', $sheet ), preg_match( '/[\x{2013}\x{2014}]/u', $sheet ) ), array( 0, 0 ) );
```

- [ ] **Step 2: Run them and see them fail**

Run: `php bin/test-mentor-impact-js.php; php bin/test-mentor-impact.php`
Expected: the harness does not run (no script), and FAIL on the enqueue lines.

- [ ] **Step 3: Write the script, the sheet and the enqueue**

`assets/js/mentor-impact.js` is the growth half of `assets/js/stats.js`: its `draw()` over `.wpc-stats[data-mentor-growth]`, its `initGrowth()` on `.wpc-mentor-growth` with two datasets (the Graduated bars taken out, the line labelled Cumulative), the same type, colors, axes and reduced-motion rule. It never reads `data-growth`, so a page that holds both blocks draws each chart once.

- [ ] **Step 4: Run them and see them pass, then every suite and check**

Run: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done`
Expected: no line printed.

Run: `php bin/check-selectors.php && vendor/bin/phpcs 2>/dev/null || phpcs`
Expected: no finding in a file this plan touched. If the theme has no `phpcs` to run locally, say so in the report.

- [ ] **Step 5: Commit**

```bash
git add assets/js/mentor-impact.js assets/css/mentor-impact.css inc/mentor-impact.php blocks/mentor-impact-section/render.php bin/
git commit -m "Mentor impact section: the growth chart and the styles"
```

### Task B4: The page's pattern and the menu row

**Files:**
- Create: `patterns/mentor-impact-page.php`
- Modify: `inc/site-menu.php` (line 83: `'mentor-impact' => __( 'Mentor impact', 'wpcredits-theme' ),` after the `stats` row)
- Modify: `bin/test-site-menu.php`, `bin/test-mentor-impact.php`

**Interfaces:**
- Consumes: the block of Task B2; the pattern `wpcredits/mentors-mountain`; the stats page's hero markup (the group `wpc-hub-hero` with its two columns, `wpc-pill`, `wpc-hero__title`, `wpc-hub-lede`) and its band markup (a wide group with 48px above and below, a `wpc-hub-head` group holding an `is-style-eyebrow` paragraph and a heading).
- Produces: the pattern `wpcredits/mentor-impact-page`, title Mentor impact page, categories `wpcredits`; the Impact menu's third row, shown while a page at `mentor-impact` is published.

The page, top to bottom, and its words:

| Part | Content |
|---|---|
| Hero, copy column | pill The mentors' figures; title Mentor impact `<em>in <span class="wpc-hub-brush">numbers.</span></em>`; lede Mentors from the WordPress community guide WordPress Credits students to their first contribution. These are the program's own figures: who mentors, and what the mentoring adds up to.; second line Every figure is an anonymous total, counted from the program's records. Nobody is named on this page.; then the block with `section` `updated` |
| Hero, picture column | the pattern `wpcredits/mentors-mountain` |
| Band 1 | eyebrow Mentors; heading The mentor community; the blocks `mentors` and `growth` |
| Band 2 | eyebrow Mentoring; heading What the mentoring adds up to; the blocks `mentoring` and `teams` |
| Last row | two buttons: Meet the mentors, to `/mentors/`; Become a mentor, to `/become-a-mentor/`, outlined |

- [ ] **Step 1: Write the failing tests**

In `bin/test-site-menu.php`, add `page( 9, 'mentor-impact' );` beside the two `page()` calls at lines 95 and 121, and change each expectation that reads `'impact: student-impact, stats'` while all three pages are published to `'impact: student-impact, stats, mentor-impact'`. Add:

```php
unset( $GLOBALS['pages']['mentor-impact'] );
ck( 'Mentor impact is offered only while its page is published', in_array( 'impact: student-impact, stats', keys(), true ), true );
page( 9, 'mentor-impact' );
```

In `bin/test-mentor-impact.php`:

```php
$pattern = (string) file_get_contents( WPCREDITS_THEME_DIR . 'patterns/mentor-impact-page.php' );
ck( 'the pattern: its slug, and each section once, in page order', array( substr_count( $pattern, 'Slug: wpcredits/mentor-impact-page' ), preg_match_all( '/<!-- wp:wpcredits\/mentor-impact-section \{"section":"([a-z]+)"\} \/-->/', $pattern, $m ) ? $m[1] : array() ), array( 1, array( 'updated', 'mentors', 'growth', 'mentoring', 'teams' ) ) );
ck( 'it says nobody is named, links the two mentor pages, and holds no figure of its own', array( substr_count( $pattern, 'Nobody is named on this page.' ), substr_count( $pattern, 'href="/mentors/"' ), substr_count( $pattern, 'href="/become-a-mentor/"' ), preg_match( '/>\s*[\d,]{2,}\s*</', $pattern ) ), array( 1, 1, 1, 0 ) );
ck( 'no dash that is not a hyphen, and every visible word translated', array( preg_match( '/[\x{2013}\x{2014}]/u', $pattern ), preg_match( '/<(p|h1|h2|a)[^>]*>[A-Z][a-z]/', $pattern ) ), array( 0, 0 ) );
```

- [ ] **Step 2: Run them and see them fail**

Run: `php bin/test-site-menu.php; php bin/test-mentor-impact.php`
Expected: FAIL on the menu expectations and on the pattern file.

- [ ] **Step 3: Write the pattern and the menu row**

The pattern's header and escaping follow `patterns/hub-hero.php`. The hero is the stats page's hero as page 2127 holds it (read it with `~/Projects/wpcredits-docker/bin/wp post get 2127 --field=post_content`, read only), with this page's words, the updated block in place of the stats one and `<!-- wp:pattern {"slug":"wpcredits/mentors-mountain"} /-->` in the picture column. The two links are home-relative paths run through `esc_url( home_url( ... ) )` only if the other patterns do so; follow `patterns/hub-cta.php`.

- [ ] **Step 4: Run every suite and every check**

Run: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done; php bin/check-selectors.php`
Expected: no line printed, and no finding. `bin/test-translators-files.php` passes without a change: this page is a public page, which translators are not given.

- [ ] **Step 5: Commit**

```bash
git add patterns/mentor-impact-page.php inc/site-menu.php bin/
git commit -m "Mentor impact: the page's pattern and the Impact menu's third row"
```

---

# Part C: The look, in a browser

### Task C1: The page, the card and the view on a local site

**Files:**
- No product file unless a check finds a fault; then the file at fault, with a check added to its suite that fails before the fix.
- Scratch only, never committed: a Docker stack and a must-use plugin under the session's scratchpad.

- [ ] **Step 1: Stand a site up**

A WordPress of its own in the scratchpad, on a free port that is not 8900 or 8920 (the compose file of the stack on 8920 may be read as a model and is not changed), with both worktrees mounted as the plugin and the theme. A must-use plugin there answers `wpcpm_mentor_impact` with the reference figures of the design's section 6 (119, 31, 21; 1,167, 739, 437; the 18 months; the 19 areas), so the page is seen with the live numbers and no person's data is copied anywhere. The page is made from the pattern on the `page-landing` template at `/mentor-impact/`.

- [ ] **Step 2: The public page at 1440px and at 375px**

Expected, at each width: no horizontal scroll (`document.documentElement.scrollWidth <= window.innerWidth`); the six cards, the chart and the 19 chips drawn; the chart's legend reading Joined and Cumulative; the Impact menu showing Mentor impact third; no console error. Against `~/GitHub/DESIGN.md`: EB Garamond headings over Inter, white cards on 1px hairlines, 2px corners, no shadow, no dash other than a hyphen. Beside the stats page's sections on the same site: a card's padding, border and type are the same computed values. One screenshot at each width.

- [ ] **Step 3: The page with nothing to draw**

With the must-use plugin answering `copies`, then `unavailable`, then a broken answer: a visitor sees the page's words and no figure and no empty frame; an Administrator sees one line, once.

- [ ] **Step 4: The card and the view**

With the record switched on in the local site's settings and made-up mentors and enrollments seeded by a scratch script (no real person's data): the Mentor impact card on The program, folded and opened; the Mentor impact view at 1440px and at 375px with each filter, a search with no match and a 100-letter name; the menu row after Mentors. Expected: no horizontal scroll, the tables stacking at 375px as the Mentors view's do, the icon reading well beside its neighbors (if it does not, pick another of `WPCPM_Icons` and change the one check that names it).

- [ ] **Step 5: Commit any fix, and report**

The report holds the screenshots, each fault found with what was done about it, and what could not be checked.

---

# Part D: On the live site

Nothing here is done without the owner's yes, asked for each step. The steps and their order are section 7.6 of the design:

1. The stats work's own releases, or one release that carries both. Which release carries the reader is open with the owner (design, section 11).
2. The WPCredits Program Manager release: the live version read first (`ssh wpcredits-dashboard 'wp plugin get wpcredits-program-manager --field=version'`), the version bumped, a changelog entry in plain words, the zip.
3. The theme release, the same way.
4. After the switch (Monday 28 December 2026, 00:00 UTC): the reader's answer read on the live site, changing nothing, beside the reference count run at the same moment. They have to be equal.
5. The page made from the pattern at `/mentor-impact/` and published.

## What this plan leaves out

- The long lists (design, section 11): a change to the record, the owner's to make on the site. The build is the same either way.
- An export, a command or an ability for the row per mentor (design, section 2).
