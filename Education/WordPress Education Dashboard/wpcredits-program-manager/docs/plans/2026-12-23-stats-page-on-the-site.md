# The stats page on the site's own record: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** https://wordpresseducation.org/stats/ keeps its look and draws its figures from the WPCredits Program Manager's record, so WPCredits-Tracker can retire.

**Architecture:** The WPCredits Program Manager gets one in-process reader, `WPCPM_Program_Stats`, that answers the filter `wpcpm_program_stats` with counts only. wpcredits-theme gets one server-rendered block, `wpcredits/stats-section`, that draws the nine sections from that answer; script is left for the growth chart and the map. Student Impact reads its shared figures from the same filter.

**Tech stack:** PHP (WordPress plugin and block theme, no build step), plain PHP test suites run as `php bin/test-<name>.php`, node for the script harnesses, Chart.js 4.4.1, Leaflet 1.9.4.

**Spec:** `docs/specs/2026-12-23-stats-page-on-the-site-design.md` (this repository, approved by the owner on 23 December 2026). The reference count beside it, `docs/specs/2026-12-23-stats-page-figures-from-the-record.php`, is the rules of section 6 as runnable code. Read both before any task.

## Global constraints

- Plain hyphens only, never an em dash or an en dash. US English. Full product names (WPCredits Program Manager, WPCredits-Tracker, Student Impact).
- No real person's name in code, tests or docs. Fixtures use made-up schools and students.
- The answer and the page carry counts and public names only: no person's name, address, username or key, no free text, no link a student typed.
- The reader reads only: no write to the record, no email, no request to Airtable or anywhere else.
- "This month" and "this quarter" follow UTC.
- Tests first: every new function has a check that was seen failing before the code was written.
- Commits are local, on the feature branch of each repository. Nothing is pushed, merged, released, deployed or edited on the live site without the owner's yes, asked for each step (Part D).
- No version is bumped in Parts A to C. The version, the changelog entry and the zip belong to each release step in Part D.
- The three repositories and their branches, each cut from `main` in a worktree of its own:
  - `~/GitHub/wpcredits-program-manager`, branch `feature/program-stats`
  - `~/GitHub/wpcredits-theme`, branch `feature/stats-section`
  - `~/GitHub/Plugins/student-impact`, branch `feature/shared-figures-from-the-site`
- The WPCredits-Tracker checkout is read only for this plan: `~/GitHub/Plugins/wpcredits-tracker/.claude/worktrees/sharp-williamson-18ee6b`, called `<tracker>` below. Do not open `<tracker>/includes/token.php`.
- The theme follows `~/GitHub/DESIGN.md`. The look does not change: no new color, type or spacing.

## The contract between the three repositories

`apply_filters( 'wpcpm_program_stats', null )` answers one of three arrays.

While the site runs on Airtable's copies: `array( 'source' => 'copies' )`. A caller draws nothing new.

Once the record is in charge, on a request where it could not be read: `array( 'source' => 'unavailable' )`. The reader keeps nothing, so the next request reads again, and leaves one line in PHP's error log, at most one an hour: the fault's class, file and line, never its message. A caller draws no figures. (Added on 23 December 2026 by the final review of the WPCredits Program Manager's branch.)

Once the record is in charge:

```php
array(
	'source'         => 'record',
	'built'          => 1798027200, // Unix time the figures were counted.
	'scale'          => array( 'in_program' => 765, 'joined' => 1203, 'countries' => 17 ),
	'growth'         => array(
		'months'     => array( '2025-09', '2025-10' ), // Every month from the first to this one, none skipped.
		'joined'     => array( 4, 17 ),
		'graduated'  => array( 0, 0 ),
		'cumulative' => array( 4, 21 ),
	),
	'map'            => array(
		'markers' => array( array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University' ) ) ),
		'skipped' => array( 'Nowhere, Japan' ),
	),
	'field_of_study' => array( array( 'name' => 'Technology & Engineering', 'in_program' => 572, 'graduated' => 359 ) ), // Largest first.
	'produce'        => array( 'first_contributions' => 750, 'sites' => 809, 'teams' => 20 ),
	'outcomes'       => array(
		'graduates'     => 444,
		'graduated_pct' => 78,   // int or null.
		'impact'        => 4.6,  // float or null.
		'recommend_pct' => 91,   // int or null.
		'keep_pct'      => 82,   // int or null.
		'repeat_pct'    => 53,   // int or null.
		'repeat_total'  => 30,
	),
)
```

## Review focus

Inputs the design implies and a test must pin, most likely first. Each is owned by the task named.

1. The published outcome set is withheld, aged or absent (fewer than 30 answers, older than 29 days, the class missing): the three share cards read "-" and every other section still draws. Tasks A1, B2.
2. The filter is not answered, or answers `copies`, or answers something that is not the contract (an older plugin, none, another plugin's filter): the theme prints nothing and raises no notice; Student Impact falls back to the tracker's stored data. Tasks B2, B3, C1.
3. A record with nobody in it, or nobody joined: zeros are drawn, nothing is divided by zero, the chart with no months is not started. Tasks A1, B2, B5.
4. Text that came from a form (a field of study, a school's name, a city) holding `<script>`, quotes or an ampersand: escaped in the legend, in the map's popup and in the data attribute. Tasks B2, B5.
5. A date that is not one ("2026-13-45", an empty string, a number): the enrollment is counted where no date is needed and is in no month and no quarter. Task A1.

---

# Part A: WPCredits Program Manager

Work in a worktree of `~/GitHub/wpcredits-program-manager` on `feature/program-stats`, cut from `main`. Before the first task, copy this plan to `docs/plans/`, and the design and the reference count to `docs/specs/`, and commit them as they are.

The pattern to follow throughout is `includes/modules/class-wpcpm-graduates.php` with its suite `bin/test-graduates.php`: a filter, an answer with a `source`, one query for the live enrollments, the caches primed once.

### Task A1: The count

**Files:**
- Create: `includes/modules/class-wpcpm-program-stats.php`
- Create: `bin/test-program-stats.php`

**Interfaces:**
- Consumes: a list of records in the shape `WPCPM_Enrollments::get()` gives; `WPCPM_Institution_Agreement::STAGE_CONFIRMED`.
- Produces:
  - `WPCPM_Program_Stats::build( array $records, array $context ): array`, a pure function. It returns the contract's array without `source` and with `built` set to `$context['now']`.
  - `$context` keys: `now` (int, Unix time), `schools` (record ID => row with `name`, `stage`, `country_name`, `city`, as `WPCPM_Institutions_Index::rows()` gives), `test_schools` (record ID => true), `published` (what `WPCPM_Outcome_Figures::published()` gave, or `array()`), `coords` (city key => `array( 'city', 'lat', 'lng' )`), `aliases` (lower-case school name => lower-case school name).
  - `WPCPM_Program_Stats::SMALL_GROUP = 5`.

The rules are section 6 of the design. The reference count is the same rules as code: port it, do not reinterpret it. The map part is Task A2; in this task `map` is `array( 'markers' => array(), 'skipped' => array() )`.

- [ ] **Step 1: Write the failing test**

`bin/test-program-stats.php` stands up no WordPress for this block: it defines `ABSPATH`, requires `includes/modules/class-wpcpm-institution-agreement.php` and the new class, and calls `build()` on arrays. Use the `ck( $label, $got, $want )` helper style of `bin/test-graduates.php`.

```php
$now = gmmktime( 12, 0, 0, 12, 23, 2026 ); // This month is 2026-12, this quarter 2026 Q4.

function enr( array $over = array() ) {
	static $n = 0;
	++$n;
	return array_merge(
		array(
			'key' => 'k' . $n, 'removed' => false, 'state' => 'enrolled', 'institution' => 'recA',
			'name' => 'Student ' . $n, 'email' => 's' . $n . '@example.test', 'username' => 'student' . $n,
			'start' => '2026-09-01', 'end' => '', 'answers' => array(), 'registration' => array(),
			'graduation' => array(), 'feedback' => array(),
		),
		$over
	);
}
$tech = array( 'Your field of study' => 'Technology & Engineering' );
$f3   = static function ( $impact, $recommend, $keep ) {
	return array( 'f3' => array( 'answers' => array(
		'F3 - How impactful do you feel your contributions were?' => $impact,
		'F3 - How likely are you to recommend WP Credits to another student?' => $recommend,
		'F3 - How likely are you to keep contributing to WordPress?' => $keep,
	) ) );
};

$records = array(
	enr( array( 'registration' => $tech, 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text', 'Personal Website URL' => 'https://example.test', 'Main Contribution Team' => 'Core, Docs' ) ) ),
	enr( array( 'state' => 'paused', 'start' => '2026-02-10', 'registration' => $tech, 'answers' => array( 'Main Contribution Team' => 'Docs , Polyglots' ) ) ),
	enr( array( 'state' => 'pending', 'institution' => 'recB', 'start' => '2026-12-01', 'feedback' => $f3( '5', 'Likely', 'Unlikely' ) ) ),
	enr( array( 'state' => 'graduated', 'start' => '2025-09-15', 'graduation' => array( 'date' => '2026-04-20' ), 'registration' => array( 'Your field of study' => 'Design & Creative Media' ), 'feedback' => $f3( 4, '', '' ), 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'state' => 'graduated', 'institution' => 'recB', 'start' => '2025-10-01', 'end' => '2026-05-30', 'registration' => $tech, 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) ),
	enr( array( 'state' => 'graduated', 'start' => '2026-02-01', 'registration' => $tech ) ),
	enr( array( 'state' => 'dropped_out', 'start' => '2026-09-20', 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'state' => 'failed', 'institution' => 'recB', 'start' => '2026-03-03' ) ),
	enr( array( 'state' => 'registered', 'start' => '2027-01-10' ) ),
	enr( array( 'state' => 'not_moving_forward', 'answers' => array( 'Personal Website URL' => 'https://example.test' ) ) ),
	enr( array( 'state' => 'spam', 'answers' => array( 'Post Reflection: Your First Contribution' => 'Text' ) ) ),
	enr( array( 'institution' => 'recD' ) ),                 // A test school.
	enr( array( 'start' => '2027-01-15' ) ),                 // A month that has not come.
	enr( array( 'institution' => 'recB', 'start' => '' ) ),  // No start date.
	enr( array( 'removed' => true ) ),
	enr( array( 'institution' => 'recF', 'start' => '2025-11-05' ) ),
	enr( array( 'institution' => 'recG', 'start' => '2026-05-05' ) ),
	enr( array( 'institution' => '', 'start' => '2026-10-10', 'registration' => array( 'Your field of study' => 'Rare Studies' ) ) ),
	enr( array( 'start' => '2026-13-45' ) ),                 // Not a date.
	enr( array( 'institution' => 'recC', 'start' => '2026-07-07', 'registration' => $tech ) ),
	enr( array( 'institution' => 'recE', 'start' => '2026-10-20', 'name' => 'Erased', 'email' => '', 'username' => '' ) ), // Erased: still a student.
);
for ( $i = 0; $i < 6; $i++ ) {
	$records[] = enr( array( 'start' => '2026-11-01', 'registration' => $tech ) );
}

$confirmed = WPCPM_Institution_Agreement::STAGE_CONFIRMED;
$context   = array(
	'now'          => $now,
	'schools'      => array(
		'recA' => array( 'name' => 'Example University', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'Madrid' ),
		'recB' => array( 'name' => 'Sample College', 'stage' => $confirmed, 'country_name' => 'Spain', 'city' => 'MADRID, ES' ),
		'recC' => array( 'name' => 'Demo Institute', 'stage' => $confirmed, 'country_name' => 'Japan', 'city' => 'Nowhere' ),
		'recD' => array( 'name' => 'Test School', 'stage' => $confirmed, 'country_name' => 'Brazil', 'city' => 'Recife' ),
		'recE' => array( 'name' => 'Draft Academy', 'stage' => 'In talks', 'country_name' => 'Kenya', 'city' => 'Nairobi' ),
		'recF' => array( 'name' => 'CNM Ingenuity', 'stage' => $confirmed, 'country_name' => 'United States', 'city' => 'Albuquerque' ),
		'recG' => array( 'name' => 'Central New Mexico Community College', 'stage' => $confirmed, 'country_name' => 'United States', 'city' => 'Albuquerque' ),
	),
	'test_schools' => array( 'recD' => true ),
	'published'    => array( 'read' => $now, 'figures' => array( 'graduation' => array( 'share' => 75, 'count' => 3, 'n' => 4 ), 'keep' => array( 'share' => 82, 'count' => 41, 'n' => 50 ) ) ),
	'coords'       => array(),
	'aliases'      => array( 'cnm ingenuity' => 'central new mexico community college' ),
);
$got = WPCPM_Program_Stats::build( $records, $context );

ck( 'scale: in the program, joined, countries', $got['scale'], array( 'in_program' => 17, 'joined' => 19, 'countries' => 3 ) );
ck( 'growth: every month from the first to this one', $got['growth']['months'], array( '2025-09', '2025-10', '2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12' ) );
ck( 'growth: joined', $got['growth']['joined'], array( 1, 1, 1, 0, 0, 2, 1, 0, 1, 0, 1, 0, 2, 2, 6, 1 ) );
ck( 'growth: cumulative ends on the joined card', $got['growth']['cumulative'], array( 1, 2, 3, 3, 3, 5, 6, 6, 7, 7, 8, 8, 10, 12, 18, 19 ) );
ck( 'growth: graduated by the graduation date, else the end date, else no month', $got['growth']['graduated'], array( 0, 0, 0, 0, 0, 0, 0, 1, 1, 0, 0, 0, 0, 0, 0, 0 ) );
ck( 'field of study: largest first, a group under five folded into Unspecified', $got['field_of_study'], array(
	array( 'name' => 'Technology & Engineering', 'in_program' => 9, 'graduated' => 2 ),
	array( 'name' => 'Unspecified', 'in_program' => 8, 'graduated' => 1 ),
) );
ck( 'produce: any counted state; the teams string split at its commas', $got['produce'], array( 'first_contributions' => 3, 'sites' => 3, 'teams' => 3 ) );
ck( 'outcomes', $got['outcomes'], array( 'graduates' => 3, 'graduated_pct' => 75, 'impact' => 4.5, 'recommend_pct' => null, 'keep_pct' => 82, 'repeat_pct' => 75, 'repeat_total' => 4 ) );
ck( 'built is the clock it was handed', $got['built'], $now );
ck( 'nothing about a person leaves', 0, preg_match( '/@|Student \d|student\d|"k\d+"/', (string) wp_json_encode( $got ) ) );

// Without the alias the two school records are two schools with one quarter each.
$plain = WPCPM_Program_Stats::build( $records, array( 'aliases' => array() ) + $context );
ck( 'repeat schools without the alias', array( $plain['outcomes']['repeat_pct'], $plain['outcomes']['repeat_total'] ), array( 40, 5 ) );

// Review focus 1, 3 and 5.
$bare = WPCPM_Program_Stats::build( array(), array( 'published' => array(), 'schools' => array() ) + $context );
ck( 'an empty record: zeros and nulls, no month', array( $bare['scale'], $bare['growth']['months'], $bare['field_of_study'], $bare['outcomes'] ), array(
	array( 'in_program' => 0, 'joined' => 0, 'countries' => 0 ),
	array(),
	array(),
	array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ),
) );
$odd = WPCPM_Program_Stats::build(
	array(
		enr( array( 'start' => 20260901, 'end' => array(), 'answers' => 'none', 'registration' => null, 'graduation' => 'soon', 'feedback' => 'x' ) ),
		enr( array( 'state' => array( 'enrolled' ) ) ),
	),
	$context
);
ck(
	'fields of the wrong types: counted where no date or answer is needed, and nowhere else',
	array( $odd['scale']['in_program'], $odd['scale']['joined'], $odd['growth']['months'], $odd['field_of_study'], $odd['produce'] ),
	array( 1, 0, array(), array( array( 'name' => 'Unspecified', 'in_program' => 1, 'graduated' => 0 ) ), array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ) )
);
```

Stub `wp_json_encode()` as `json_encode()` if the suite does not load it.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-program-stats.php`
Expected: a fatal error, class `WPCPM_Program_Stats` not found.

- [ ] **Step 3: Write `WPCPM_Program_Stats::build()`**

The file's docblock states what the class is for and that it holds its own who-counts rule (not removed, not spam, not at a test school) because the feed's `counted()` is private. Port the loop of the reference count. Points the reference count decides and the test pins:

- Months are compared as `YYYY-MM` strings; a date counts only when `checkdate()` accepts it.
- `growth.months` runs from the earliest month any joined or graduated enrollment falls in to this month, every month included. With none, all four lists are empty.
- Repeat schools: a school is known by `strtolower( trim( name ) )` from `schools`, through `aliases`; a school the index does not name is known by its record ID.
- `impact` is `round( mean, 1 )`; `repeat_pct` is `(int) round( 100 * repeat / total )`.
- A share from `published` is taken only when `figures[<key>]['share']` is an int.
- `field_of_study` is sorted by total, largest first, then by name.
- An erased enrollment (the name `Erased`, no address, no username) is counted like any other: what was erased is simply not there to read.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-program-stats.php`
Expected: every line `ok`, exit code 0.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-program-stats.php bin/test-program-stats.php
git commit -m "Program stats: the count of the stats page's figures from the record"
```

### Task A2: The map's markers

**Files:**
- Create: `includes/data/city-coords.json` (a copy of `<tracker>/data/city-coords.json`, byte for byte)
- Modify: `includes/modules/class-wpcpm-program-stats.php`
- Modify: `bin/test-program-stats.php`

**Interfaces:**
- Produces:
  - `WPCPM_Program_Stats::city_key( $city, $country ): string`
  - `WPCPM_Program_Stats::coords(): array`, the shipped list through the filter `wpcpm_program_stats_city_coords`
  - `build()` now fills `map` from the confirmed schools that are not tests.

Port `key()` and `build()` of `<tracker>/includes/class-wpct-markers.php`, lines 21 to 100, as they are. A school's country is its `country_name`.

- [ ] **Step 1: Write the failing test**

```php
$context['coords'] = array(
	'madrid|spain'              => array( 'city' => 'Madrid', 'lat' => 40.4168, 'lng' => -3.7038 ),
	'albuquerque|united states' => array( 'city' => 'Albuquerque', 'lat' => 35.0841, 'lng' => -106.651 ),
	'recife|brazil'             => array( 'city' => 'Recife', 'lat' => -8.0476, 'lng' => -34.877 ),
	'nairobi|kenya'             => array( 'city' => 'Nairobi', 'lat' => -1.2921, 'lng' => 36.8219 ),
);
$map = WPCPM_Program_Stats::build( $records, $context )['map'];
ck( 'map: one marker a city, two spellings of a city one marker; a test school and an unconfirmed one on none', $map['markers'], array(
	array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University', 'Sample College' ) ),
	array( 'city' => 'Albuquerque', 'country' => 'United States', 'lat' => 35.0841, 'lng' => -106.651, 'institutions' => array( 'CNM Ingenuity', 'Central New Mexico Community College' ) ),
) );
ck( 'map: a city the list does not know is named', $map['skipped'], array( 'Nowhere, Japan' ) );
ck( 'city key: lower case, no accents, nothing after a comma', WPCPM_Program_Stats::city_key( 'A Coruña, Galicia', ' Spain ' ), 'a coruna|spain' );
ck( 'city key: nothing without both parts', array( WPCPM_Program_Stats::city_key( '', 'Spain' ), WPCPM_Program_Stats::city_key( 'Madrid', null ) ), array( '', '' ) );
ck( 'the shipped list holds 53 cities, each with a latitude and a longitude', array( 53, 53 ), array( count( WPCPM_Program_Stats::coords() ), count( array_filter( WPCPM_Program_Stats::coords(), static function ( $p ) { return isset( $p['lat'], $p['lng'] ) && is_numeric( $p['lat'] ) && is_numeric( $p['lng'] ); } ) ) ) );
```

The suite needs `remove_accents()` (a stand-in that maps `ñ` to `n` is enough) and `apply_filters()`.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-program-stats.php`
Expected: FAIL on the three map lines and a fatal on `city_key`.

- [ ] **Step 3: Copy the list and write `city_key()`, `coords()` and the map part of `build()`**

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-program-stats.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add includes/data/city-coords.json includes/modules/class-wpcpm-program-stats.php bin/test-program-stats.php
git commit -m "Program stats: the map's markers, from the shipped city list"
```

### Task A3: The answer

**Files:**
- Modify: `includes/modules/class-wpcpm-program-stats.php`
- Modify: `wpcredits-program-manager.php` (beside line 147, the `require_once` of the graduates class, and beside line 382, its `init()`)
- Modify: `uninstall.php` (require the class beside line 160, where the graduates class is required, and delete the transient beside line 472, where the Airtable transients are deleted)
- Modify: `bin/test-program-stats.php`, `bin/test-program-figures-feed.php`, `bin/test-uninstall.php`

**Interfaces:**
- Consumes: `build()`, `coords()`; `WPCPM_People::on_site()`; `WPCPM_Enrollments::POST_TYPE`, `READ_STATUSES`, `get()`; `WPCPM_Institutions_Index::rows()`; `WPCPM_Test_Institutions::real_keys()`; `WPCPM_Outcome_Figures::published()`.
- Produces:
  - `WPCPM_Program_Stats::FILTER = 'wpcpm_program_stats'`, `TRANSIENT = 'wpcpm_program_stats'`, `TTL = HOUR_IN_SECONDS`
  - `WPCPM_Program_Stats::init(): void`, which hooks `answer()` on the filter and nothing else
  - `WPCPM_Program_Stats::answer( $value ): array`, the contract
  - the filter `wpcpm_program_stats_school_aliases`, default `array( 'cnm ingenuity' => 'central new mexico community college' )`

- [ ] **Step 1: Write the failing tests**

In `bin/test-program-stats.php`, a second block on a stand-in site copied from `bin/test-graduates.php`: its `get_posts()`, `_prime_post_caches()`, `get_post()`, options, `set_on_site()` and the `$GLOBALS['hooked']` record. That suite's `get_transient()` always answers false; here the pair keeps what it is given in `$GLOBALS['transients']` and the seconds in `$GLOBALS['transient_seconds']`.

```php
// Off: the copies.
set_on_site( false );
ck( 'off: the source and nothing else', WPCPM_Program_Stats::answer( null ), array( 'source' => 'copies' ) );
ck( 'off: no enrollment is read and nothing is cached', array( $GLOBALS['queries'], isset( $GLOBALS['transients'][ WPCPM_Program_Stats::TRANSIENT ] ) ), array( array(), false ) );

// On: the record.
set_on_site( true );
$answer = WPCPM_Program_Stats::answer( 'whatever was passed in' );
ck( 'on: the source, then the parts of the contract', array_keys( $answer ), array( 'source', 'built', 'scale', 'growth', 'map', 'field_of_study', 'produce', 'outcomes' ) );
ck( 'on: one query for the live enrollments, primed once', array( count( $GLOBALS['queries'] ), count( $GLOBALS['primed'] ) ), array( 1, 1 ) );
ck( 'on: the second call within the hour reads nothing', array( WPCPM_Program_Stats::answer( null ), count( $GLOBALS['queries'] ) ), array( $answer, 1 ) );
ck( 'on: kept for one hour', $GLOBALS['transient_seconds'][ WPCPM_Program_Stats::TRANSIENT ], HOUR_IN_SECONDS );
ck( 'on: nothing about a person leaves', 0, preg_match( '/@|"k\d+"/', (string) wp_json_encode( $answer ) ) );

$GLOBALS['hooked'] = array();
WPCPM_Program_Stats::init();
ck( 'init() adds exactly one filter, on wpcpm_program_stats, and no action', $GLOBALS['hooked'], array( array( 'filter', 'wpcpm_program_stats' ) ) );
```

The stand-in site holds at least one enrollment in each of: enrolled, graduated, spam, removed, and one at a test school, so the checks run on real figures.

In `bin/test-program-figures-feed.php`, after the check on `$site_answer['now']['by_track']` near line 1305, require the new class and add the line below, then delete the transient so the checks after it find the store as it was:

```php
ck( 'the stats page counts as in the program exactly the enrollments the feed counts on its tracks', WPCPM_Program_Stats::answer( null )['scale']['in_program'], array_sum( $site_answer['now']['by_track'] ) );
```

In `bin/test-uninstall.php`, set the transient with the suite's `set_transient()` before the run and check after it:

```php
ck( 'the stats page\'s figures are gone', get_transient( 'wpcpm_program_stats' ), false );
```

- [ ] **Step 2: Run them and see them fail**

Run: `php bin/test-program-stats.php && php bin/test-program-figures-feed.php`
Expected: a fatal on `answer()` in the first, a fatal on the class in the second; and, once the transient is seeded, `FAIL the stats page's figures are gone` from `php bin/test-uninstall.php`.

- [ ] **Step 3: Write `init()`, `answer()` and the private read**

`answer()` returns `array( 'source' => 'copies' )` before it touches the transient or the database when `WPCPM_People::on_site()` is false. The read is the walk `WPCPM_Outcome_Figures::read_record()` makes (lines 956 to 990 of `includes/class-wpcpm-outcome-figures.php`): the IDs query with `suppress_filters`, `_prime_post_caches( $ids, false, true )`, `WPCPM_Enrollments::get()` for each, a `null` or removed one passed over. `test_schools` is every record ID, among the schools of the index and the schools the enrollments hold, that `WPCPM_Test_Institutions::real_keys()` leaves out. `published` is `array()` when `WPCPM_Outcome_Figures` or its `published()` is missing. Wire the class in the main file, and in `uninstall.php` require it and delete the transient.

- [ ] **Step 4: Run them and see them pass, then the checks**

Run: `php bin/test-program-stats.php && php bin/test-program-figures-feed.php && php bin/test-uninstall.php && php bin/test-graduates.php`
Expected: all pass.

Run: `php bin/check-references.php && php bin/check-spelling.php && sh bin/check-standards.sh && php bin/build-docs.php`
Expected: each ends without a finding. A finding in a file this plan did not touch is reported by name and not fixed here.

Run every suite once: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done`
Expected: no line printed. A suite that fails on `main` too is reported by name.

- [ ] **Step 5: Commit**

```bash
git add includes/modules/class-wpcpm-program-stats.php wpcredits-program-manager.php uninstall.php bin/
git commit -m "Program stats: the filter wpcpm_program_stats answers the stats page's figures"
```

---

# Part B: wpcredits-theme

Work in a worktree of `~/GitHub/wpcredits-theme` on `feature/stats-section`, cut from `main`. The patterns to follow: `blocks/program-stat/` for a server-rendered block with a hand-written editor script, `inc/faq.php` for a stylesheet and a script that load on one page only, `bin/test-partners.php` with `bin/stubs/hub-wp.php` for a suite.

Today each section on the page is two nested elements, and the new block keeps both so the stylesheet carries over:

```html
<!-- today -->
<div class="wp-block-wpcredits-tracker-scale"><div class="wpct-dashboard wpct-dashboard--section" data-wpct-section="scale">…</div></div>
<div class="wp-block-wpcredits-tracker-updated"><p class="wpct-updated">…</p></div>

<!-- the theme's block -->
<div class="wpc-stats-block wpc-stats-block--scale wp-block-wpcredits-stats-section"><div class="wpc-stats wpc-stats--section" data-section="scale">…</div></div>
<div class="wpc-stats-block wpc-stats-block--updated wp-block-wpcredits-stats-section"><p class="wpc-stats-updated">…</p></div>
```

The markup inside a section keeps the class names the tracker's script prints (`cards`, `card`, `num`, `lbl`, `chart-container`, `wpct-growth`, `wpct-map`, `wpct-fos`, `fos-*`, `skills-*`, `voice*`).

### Task B1: What today's page prints, captured once

**Files:**
- Create: `bin/js/stats-capture.js`
- Create: `bin/fixtures/stats-tracker-input.json`
- Create: `bin/fixtures/stats-scale.html`, `stats-growth.html`, `stats-map.html`, `stats-field-of-study.html`, `stats-skills.html`, `stats-produce.html`, `stats-outcomes.html`, `stats-voices.html` (written by the script)

**Interfaces:**
- Produces: eight fixture files, each the inner HTML the tracker's `dashboard.js` (1.8.7) gives one section for the input file. Task B2's suite compares against them.

- [ ] **Step 1: Write the input**

`bin/fixtures/stats-tracker-input.json` holds `data`, `markers` and `voices` in the tracker's own shapes, with made-up values chosen to pin formatting:

```json
{
	"data": {
		"global": {
			"activeStudents": 765, "studentsJoined": 1203, "graduates": 444, "dropouts": 125,
			"instCountries": { "Spain": 2, "Japan": 1, "United States": 2 },
			"firstContributions": 1234, "sitesCreated": 809,
			"teamDistribution": { "Core": 5, "Docs": 3, "Polyglots": 2 },
			"repeatSchools": { "pct": 53, "total": 30 }
		},
		"feedback": { "ratings": { "impact": { "avg": 4.6 } }, "keep": { "pct": 82 } },
		"growth": { "months": [ "2026-10", "2026-11", "2026-12" ], "joined": [ 2, 6, 1 ], "graduated": [ 0, 1, 0 ], "cumulativeJoined": [ 2, 8, 9 ] },
		"fos": [
			{ "name": "Technology & Engineering", "in_program": 9, "graduated": 2 },
			{ "name": "Arts <b>& Crafts</b>", "in_program": 6, "graduated": 0 },
			{ "name": "Unspecified", "in_program": 8, "graduated": 1 }
		]
	},
	"markers": [
		{ "city": "Madrid", "country": "Spain", "lat": 40.4168, "lng": -3.7038, "institutions": [ "Example University", "Sample College" ] }
	],
	"voices": [
		{ "q": "It's the first time my work was used by other people.", "who": "Student, Example University", "country": "Spain", "cc": "ES", "lang": "" },
		{ "q": "Aprendí a pedir ayuda & a darla.", "who": "Graduate", "country": "", "cc": "", "lang": "es" }
	]
}
```

`recommend` is left out on purpose: that card must read "-". `fos` is not a tracker key: the script expands it into the tracker's `students` rows.

- [ ] **Step 2: Write the capture script**

```js
// bin/js/stats-capture.js
// Writes bin/fixtures/stats-<section>.html: what WPCredits-Tracker's page script prints for the input file.
// Run once, from the theme root:  LC_ALL=en_US.UTF-8 node bin/js/stats-capture.js <tracker>/assets/js/dashboard.js
'use strict';
const fs = require( 'fs' ), path = require( 'path' ), vm = require( 'vm' );
const fixtures = path.join( __dirname, '..', 'fixtures' );
const input = JSON.parse( fs.readFileSync( path.join( fixtures, 'stats-tracker-input.json' ), 'utf8' ) );
const data = input.data;
data.students = [];
data.fos.forEach( ( f ) => {
	for ( let i = 0; i < f.in_program; i++ ) { data.students.push( { fieldOfStudy: f.name === 'Unspecified' ? '' : f.name, is_graduate: false } ); }
	for ( let i = 0; i < f.graduated; i++ ) { data.students.push( { fieldOfStudy: f.name === 'Unspecified' ? '' : f.name, is_graduate: true } ); }
} );
delete data.fos;

const text = ( s ) => String( s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
const element = () => ( { value: '', set textContent( v ) { this.value = v; }, get innerHTML() { return text( this.value ); } } );
const keys = [ 'scale', 'growth', 'map', 'field-of-study', 'skills', 'produce', 'outcomes', 'voices' ];
const roots = keys.map( ( key ) => {
	const donut = { innerHTML: '' };
	return { key, donut, dataset: {}, innerHTML: '', getAttribute: ( n ) => ( n === 'data-wpct-section' ? key : null ), querySelector: ( s ) => ( s === '.wpct-fos' ? donut : null ) };
} );
vm.runInNewContext( fs.readFileSync( process.argv[ 2 ], 'utf8' ), {
	window: { WPCT_DATA: data, WPCT_MARKERS: input.markers, WPCT_VOICES: input.voices },
	document: { readyState: 'complete', createElement: element, querySelectorAll: () => roots, addEventListener() {} },
} );
roots.forEach( ( root ) => {
	const html = root.innerHTML.replace( '<div class="wpct-fos"></div>', '<div class="wpct-fos">' + root.donut.innerHTML + '</div>' );
	fs.writeFileSync( path.join( fixtures, 'stats-' + root.key + '.html' ), html + '\n' );
} );
```

- [ ] **Step 3: Run it and read the result**

Run: `LC_ALL=en_US.UTF-8 node bin/js/stats-capture.js ~/GitHub/Plugins/wpcredits-tracker/.claude/worktrees/sharp-williamson-18ee6b/assets/js/dashboard.js`
Expected: eight files. `stats-produce.html` holds `1,234`; `stats-scale.html` holds `1203` with no comma; `stats-outcomes.html` holds `78%`, `4.6<span class="num-of">/5</span>` and one card whose number is `-`; `stats-field-of-study.html` holds three `<circle` and `Arts &lt;b&gt;&amp; Crafts&lt;/b&gt;`; `stats-voices.html` holds `lang="es"` once and one `voice-flag`.

- [ ] **Step 4: Commit**

```bash
git add bin/js/stats-capture.js bin/fixtures/stats-*.html bin/fixtures/stats-tracker-input.json
git commit -m "Stats section: what the tracker's page prints for a known input, captured as fixtures"
```

### Task B2: The sections the server draws

**Files:**
- Create: `inc/stats.php`
- Create: `assets/data/stats-voices.json` (a copy of `<tracker>/data/voices.json`, byte for byte)
- Modify: `functions.php` (require `inc/stats.php` where the other `inc/` files are required)
- Create: `bin/test-stats.php`

**Interfaces:**
- Consumes: the contract; the fixtures of Task B1.
- Produces:
  - `WPCREDITS_STATS_SECTIONS`, the nine keys in page order: `updated`, `scale`, `growth`, `map`, `field-of-study`, `outcomes`, `produce`, `skills`, `voices`
  - `wpcredits_program_stats(): array`, the answer when it is the contract with `source` `record`, else `array()`. Read once a request.
  - `wpcredits_stats_voices(): array`, the shipped quotes, each `q`, `who`, `country`, `cc`, `lang`, cleaned by the rules of `<tracker>/includes/class-wpct-voices.php` `clean()`
  - `wpcredits_stats_section_html( string $section, array $stats ): string`, a section's inner HTML; `''` for a key it does not know

`wpcredits_program_stats()` checks what it was handed the way `wpcredits_outcome_figures()` does in `inc/template-tags.php` (line 402): every part present and an array, every count an int of zero or more, the four growth lists of one length, every share an int from 0 to 100 or null, `impact` a number from 0 to 5 or null. Anything else is `array()`.

- [ ] **Step 1: Write the failing test**

`bin/test-stats.php` loads `bin/stubs/hub-wp.php` and `inc/stats.php`. The answer it uses is the input of Task B1 in the contract's shape:

```php
$stats = array(
	'source' => 'record', 'built' => gmmktime( 9, 0, 0, 12, 23, 2026 ),
	'scale'  => array( 'in_program' => 765, 'joined' => 1203, 'countries' => 3 ),
	'growth' => array( 'months' => array( '2026-10', '2026-11', '2026-12' ), 'joined' => array( 2, 6, 1 ), 'graduated' => array( 0, 1, 0 ), 'cumulative' => array( 2, 8, 9 ) ),
	'map'    => array( 'markers' => array( array( 'city' => 'Madrid', 'country' => 'Spain', 'lat' => 40.4168, 'lng' => -3.7038, 'institutions' => array( 'Example University', 'Sample College' ) ) ), 'skipped' => array( 'Nowhere, Japan' ) ),
	'field_of_study' => array(
		array( 'name' => 'Technology & Engineering', 'in_program' => 9, 'graduated' => 2 ),
		array( 'name' => 'Unspecified', 'in_program' => 8, 'graduated' => 1 ),
		array( 'name' => 'Arts <b>& Crafts</b>', 'in_program' => 6, 'graduated' => 0 ),
	),
	'produce'  => array( 'first_contributions' => 1234, 'sites' => 809, 'teams' => 3 ),
	'outcomes' => array( 'graduates' => 444, 'graduated_pct' => 78, 'impact' => 4.6, 'recommend_pct' => null, 'keep_pct' => 82, 'repeat_pct' => 53, 'repeat_total' => 30 ),
);

// Same markup: entities decoded, white space between tags dropped, the donut's lengths rounded to one decimal.
function same_markup( $html ) {
	$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$html = preg_replace_callback( '/stroke-dash(array|offset)="([^"]*)"/', static function ( $m ) {
		return 'stroke-dash' . $m[1] . '="' . implode( ' ', array_map( static function ( $n ) { return (string) ( round( (float) $n, 1 ) + 0 ); }, explode( ' ', $m[2] ) ) ) . '"';
	}, $html );
	return trim( preg_replace( '/>\s+</', '><', $html ) );
}

$GLOBALS['stats_voices'] = json_decode( file_get_contents( __DIR__ . '/fixtures/stats-tracker-input.json' ), true )['voices'];
foreach ( array( 'scale', 'growth', 'map', 'field-of-study', 'skills', 'produce', 'outcomes', 'voices' ) as $key ) {
	ck( $key . ': what the tracker prints for the same figures', same_markup( wpcredits_stats_section_html( $key, $stats ) ), same_markup( file_get_contents( __DIR__ . '/fixtures/stats-' . $key . '.html' ) ) );
}
ck( 'updated: the day the figures were counted', wpcredits_stats_section_html( 'updated', $stats ), '<p class="wpc-stats-updated">Figures last updated on <time datetime="2026-12-23">December 23, 2026</time>.</p>' );
ck( 'a key that is no section', wpcredits_stats_section_html( 'hours', $stats ), '' );

// Review focus 4: text from a form is escaped.
ck( 'a field of study is text, not markup', false, strpos( wpcredits_stats_section_html( 'field-of-study', $stats ), '<b>' ) );

// Review focus 1 and 3: nothing published, nobody in the record.
$bare = array( 'scale' => array( 'in_program' => 0, 'joined' => 0, 'countries' => 0 ), 'growth' => array( 'months' => array(), 'joined' => array(), 'graduated' => array(), 'cumulative' => array() ), 'map' => array( 'markers' => array(), 'skipped' => array() ), 'field_of_study' => array(), 'produce' => array( 'first_contributions' => 0, 'sites' => 0, 'teams' => 0 ), 'outcomes' => array( 'graduates' => 0, 'graduated_pct' => null, 'impact' => null, 'recommend_pct' => null, 'keep_pct' => null, 'repeat_pct' => null, 'repeat_total' => 0 ) ) + $stats;
ck( 'nothing published: five cards read "-"', 5, substr_count( wpcredits_stats_section_html( 'outcomes', $bare ), '<div class="num">-</div>' ) );
ck( 'nobody yet: the donut draws no ring and divides nothing', 0, substr_count( wpcredits_stats_section_html( 'field-of-study', $bare ), '<circle' ) );

// Review focus 2: what the plugin hands over is checked.
foreach ( array( 'no plugin' => null, 'the copies' => array( 'source' => 'copies' ), 'not the contract' => array( 'source' => 'record', 'scale' => 'many' ), 'a negative count' => array( 'scale' => array( 'in_program' => -1, 'joined' => 0, 'countries' => 0 ) ) + $stats ) as $label => $handed ) {
	$GLOBALS['stats_answer'] = $handed;
	ck( 'no answer to draw: ' . $label, wpcredits_program_stats_fresh(), array() );
}
$GLOBALS['stats_answer'] = $stats;
ck( 'the contract is taken as it is', wpcredits_program_stats_fresh(), $stats );
```

The suite answers the plugin's filter through the stub's own `add_filter()`: one callback on `wpcpm_program_stats` that returns `$GLOBALS['stats_answer']`. `wpcredits_program_stats_fresh()` is the suite's own helper that clears the once-a-request memory and calls `wpcredits_program_stats()`. The quotes pass through a filter of the theme's, `wpcredits_stats_voices`, on which the suite puts `$GLOBALS['stats_voices']`; add one more check that, with no callback on it, `wpcredits_stats_voices()` returns the six shipped quotes. The stand-in's `date_format` option is `F j, Y`.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-stats.php`
Expected: a fatal error, `inc/stats.php` not found.

- [ ] **Step 3: Write `inc/stats.php`**

Each section is the PHP of one builder in `<tracker>/assets/js/dashboard.js`: `scaleHTML` (lines 31 to 46), `growthHTML` (48 to 59), `mapHTML` (61 to 63), `fosHTML` with `initFos` (65 to 67, 214 to 245), `skillsHTML` (69 to 90), `produceHTML` (92 to 99), `outcomesHTML` (101 to 119), `voicesHTML` (121 to 138). Points the fixtures pin:

- Every visible string goes through `esc_html__()` or `esc_html()` with the text domain `wpcredits-theme`.
- The scale cards and the graduates card print the bare integer; first contributions and sites go through `number_format_i18n()`.
- "Graduated from the program" is `graduated_pct`, not a division on the page.
- The donut's colors are the fixed list on line 226 of the script; a name not in it is `#979aa1`.
- The updated line is the markup of `<tracker>/includes/class-wpct-render.php` lines 69 to 87 with the class `wpc-stats-updated` and `built` for the stamp.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-stats.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add inc/stats.php assets/data/stats-voices.json functions.php bin/test-stats.php
git commit -m "Stats section: the sections drawn on the server from the plugin's answer"
```

### Task B3: The block

**Files:**
- Create: `blocks/stats-section/block.json`, `blocks/stats-section/index.js`, `blocks/stats-section/index.asset.php`, `blocks/stats-section/render.php`
- Modify: `functions.php` (one `register_block_type()` line after `blocks/program-stat`, line 127)
- Modify: `bin/test-stats.php`

**Interfaces:**
- Consumes: `wpcredits_program_stats()`, `wpcredits_stats_section_html()`, `WPCREDITS_STATS_SECTIONS`.
- Produces: the block `wpcredits/stats-section` with one attribute, `section` (string, default `scale`), nine inserter variations, and the supports the tracker's blocks have: `html` false, `align` wide and full, `spacing.margin`. Rendered as the two nested elements shown at the top of Part B: the outer one through `get_block_wrapper_attributes( array( 'class' => 'wpc-stats-block wpc-stats-block--<section>' ) )`, the inner one `<div class="wpc-stats wpc-stats--section" data-section="<section>">`; for `updated` the inner one is the paragraph.

- [ ] **Step 1: Write the failing test**

Add to `bin/test-stats.php`, with `render( array $attributes )` a one-line helper over the stub's `wpcredits_test_block( 'wpcredits/stats-section', $attributes )`:

```php
$GLOBALS['stats_answer'] = $stats;
ck( 'a section: the block wrapper with its section class, then the stats scope', 1, preg_match( '/^<div class="[^"]*\bwpc-stats-block wpc-stats-block--produce\b[^"]*"><div class="wpc-stats wpc-stats--section" data-section="produce">.*<\/div><\/div>$/s', render( array( 'section' => 'produce' ) ) ) );
ck( 'the updated line in its wrapper', 1, preg_match( '/^<div class="[^"]*\bwpc-stats-block--updated\b[^"]*"><p class="wpc-stats-updated">.*<\/p><\/div>$/s', render( array( 'section' => 'updated' ) ) ) );
ck( 'no section given: the scale', 1, substr_count( render( array() ), 'data-section="scale"' ) );
ck( 'a section the block does not know prints nothing', '', render( array( 'section' => 'hours' ) ) );
$GLOBALS['stats_answer'] = array( 'source' => 'copies' );
ck( 'while the site runs on the copies, nothing is printed', '', render( array( 'section' => 'scale' ) ) );

// The map's line for an Administrator.
$GLOBALS['stats_answer'] = $stats;
$GLOBALS['caps']         = array();
ck( 'a visitor is not told which cities are missing', false, strpos( render( array( 'section' => 'map' ) ), 'Nowhere' ) );
$GLOBALS['caps'] = array( 'manage_options' );
ck( 'an Administrator is', 1, substr_count( render( array( 'section' => 'map' ) ), '<p class="wpc-stats-skipped">Not on the map yet: Nowhere, Japan.</p></div></div>' ) );
$GLOBALS['caps'] = array();

$json = json_decode( file_get_contents( WPCREDITS_THEME_DIR . 'blocks/stats-section/block.json' ), true );
ck( 'block.json: the name, the attribute, the supports', array( $json['name'], $json['attributes']['section']['default'], $json['supports']['align'], $json['supports']['html'] ), array( 'wpcredits/stats-section', 'scale', array( 'wide', 'full' ), false ) );
ck( 'the editor script names a variation for each section', 9, preg_match_all( '/section:\s*\'(' . implode( '|', array_map( 'preg_quote', WPCREDITS_STATS_SECTIONS ) ) . ')\'/', (string) file_get_contents( WPCREDITS_THEME_DIR . 'blocks/stats-section/index.js' ) ) );
```

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-stats.php`
Expected: FAIL from the first new line, `render.php` not found.

- [ ] **Step 3: Write the block**

`index.js` and `index.asset.php` follow `blocks/program-stat/`: registered against the `wp.*` globals, `ServerSideRender` for the preview, `save` returns `null`. The Administrator's line is `render.php`'s own, not `wpcredits_stats_section_html()`'s: a `<p class="wpc-stats-skipped">` that closes the map's `.wpc-stats` element, shown when `current_user_can( 'manage_options' )` and `skipped` is not empty, the places joined by `; `.

- [ ] **Step 4: Run it and see it pass**

Run: `php bin/test-stats.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add blocks/stats-section functions.php bin/test-stats.php
git commit -m "Stats section: the block wpcredits/stats-section"
```

### Task B4: The styles

**Files:**
- Create: `assets/css/stats.css`
- Modify: `inc/stats.php` (register the style on `init`, enqueue it when a section is rendered)
- Modify: `bin/test-stats.php`

**Interfaces:**
- Produces: the style handle `wpcredits-stats`, which depends on `wpcredits-hub` (the sheet that declares EB Garamond and Inter). `wpcredits_stats_section_html()` callers do not enqueue; `render.php` does, through `wpcredits_stats_enqueue( string $section )`.

`assets/css/stats.css` is `<tracker>/assets/css/dashboard.css` (537 lines) with these changes and no other:

1. The four `@font-face` blocks (lines 15 to 50) are gone. The theme's `hub.css` declares both faces.
2. `.wpct-dashboard` reads `.wpc-stats`, `.wpct-dashboard--section` reads `.wpc-stats--section`, and `.wpct-updated` reads `.wpc-stats-updated`, everywhere. The custom properties keep their `--wpct-` names.
3. The rules only the tabbed, full dashboard and the empty notice use are gone: `.wpct-dashboard--full`, `.nav`, `.nav-item`, `.content`, `.section`, `.wpct-dashboard--empty`.
4. The rule that sets a section opening a new group 32px from the one before it (lines 524 to 530) keeps its five sections and its weight of two classes: `[class*="wp-block-wpcredits-tracker-"] + .wp-block-wpcredits-tracker-produce` reads `.wpc-stats-block + .wpc-stats-block--produce`, and so for `skills`, `outcomes`, `scale` and `voices`.
5. One new rule: `.wpc-stats-skipped` takes the updated line's color and type (lines 533 to 537).

- [ ] **Step 1: Write the failing test**

```php
$css   = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/stats.css' );
$plain = preg_replace( '#/\*.*?\*/#s', '', $css );
ck( 'no rule of the tracker\'s own scope is left', 0, preg_match( '/\.wpct-dashboard|\.wpct-updated|wp-block-wpcredits-tracker|@font-face/', $plain ) );
ck( 'no em dash or en dash', 0, preg_match( '/[\x{2013}\x{2014}]/u', $css ) );
ck( 'a section that opens a group stands off the one before it, two classes deep', 5, preg_match_all( '/\.wpc-stats-block \+ \.wpc-stats-block--(produce|skills|outcomes|scale|voices)\b/', $plain ) );

// Every class the sheet dresses is one the theme prints. A section's own class is put together when the
// block is drawn, so it passes when its stem and its section are both in the source.
preg_match_all( '/\.(-?[_a-zA-Z][\w-]*)/', preg_replace( '/url\([^)]*\)|\d\.\d/', '', $plain ), $m );
$printed = '';
foreach ( array( 'inc/stats.php', 'blocks/stats-section/render.php', 'assets/js/stats.js' ) as $file ) {
	$printed .= is_readable( WPCREDITS_THEME_DIR . $file ) ? file_get_contents( WPCREDITS_THEME_DIR . $file ) : '';
}
$missing = array();
foreach ( array_unique( $m[1] ) as $class ) {
	$whole = (bool) preg_match( '/(?<![\w-])' . preg_quote( $class, '/' ) . '(?![\w-])/', $printed );
	$built = 0 === strpos( $class, 'wpc-stats-block--' ) && false !== strpos( $printed, 'wpc-stats-block--' ) && in_array( substr( $class, 17 ), WPCREDITS_STATS_SECTIONS, true );
	if ( 0 !== strpos( $class, 'leaflet-' ) && ! $whole && ! $built ) {
		$missing[] = $class;
	}
}
ck( 'every class the sheet dresses is printed by the theme', $missing, array( 'wp-marker', 'wpct-marker' ) ); // Task B5 prints these two.

// The two faces it names are the ones the hub's sheet declares.
$hub = (string) file_get_contents( WPCREDITS_THEME_DIR . 'assets/css/hub.css' );
foreach ( array( 'EB Garamond', 'Inter' ) as $face ) {
	ck( $face . ' is declared by the hub\'s sheet', 1, preg_match( '/@font-face\s*\{[^}]*font-family:\s*"?' . preg_quote( $face, '/' ) . '"?\s*;/', $hub ) );
}
ck( 'the sheet is registered after the hub\'s', $GLOBALS['styles']['wpcredits-stats'][1], array( 'wpcredits-hub' ) );
$GLOBALS['enqueued'] = array();
render( array( 'section' => 'scale' ) );
ck( 'rendering a section asks for the sheet', true, in_array( 'wpcredits-stats', $GLOBALS['enqueued'], true ) );
$GLOBALS['stats_answer'] = array( 'source' => 'copies' );
$GLOBALS['enqueued']     = array();
render( array( 'section' => 'scale' ) );
ck( 'a section that prints nothing asks for no sheet', $GLOBALS['enqueued'], array() );
$GLOBALS['stats_answer'] = $stats;
```

The stub records a registered style as `array( $src, $deps, $ver )` and an enqueued one in `$GLOBALS['enqueued']`. Task B5 prints `wp-marker` and `wpct-marker` and turns the expected list of the classes check into `array()`.

- [ ] **Step 2: Run it and see it fail**

Run: `php bin/test-stats.php`
Expected: FAIL, `stats.css` not readable.

- [ ] **Step 3: Write the sheet and the registration**

- [ ] **Step 4: Run it and see it pass, then the theme's own check**

Run: `php bin/test-stats.php && php bin/check-selectors.php`
Expected: both pass.

- [ ] **Step 5: Commit**

```bash
git add assets/css/stats.css inc/stats.php bin/test-stats.php
git commit -m "Stats section: the tracker's stylesheet, scoped to the theme's block"
```

### Task B5: The chart and the map

**Files:**
- Create: `assets/lib/chart.umd.min.js` (copy of `<tracker>/assets/lib/chart.umd.min.js`, Chart.js 4.4.1)
- Create: `assets/lib/leaflet/` (copy of `<tracker>/assets/lib/leaflet/`, Leaflet 1.9.4, with its `images/`)
- Create: `assets/js/stats.js`
- Modify: `inc/stats.php`, `blocks/stats-section/render.php`
- Create: `bin/js/stats-harness.js`, `bin/test-stats-js.php`
- Modify: `bin/test-stats.php`

**Interfaces:**
- Consumes: `growth` and `map.markers` of the contract.
- Produces:
  - Handles: `wpcredits-stats-chart` (4.4.1, in the footer), `wpcredits-stats-leaflet` script (in the footer) and style (1.9.4), `wpcredits-stats` script (`assets/js/stats.js`, registered as `inc/faq.php` registers its script, `array( 'strategy' => 'defer' )`). `wpcredits_stats_enqueue( 'growth' )` asks for the chart and the script; `( 'map' )` for Leaflet's two and the script; any other section for neither.
  - The growth section's `.wpc-stats` element carries `data-growth`, the map's carries `data-markers`: `esc_attr( wp_json_encode( … ) )` of that part alone. The growth section prints no `data-growth` when `months` is empty.
  - `stats.js` draws the chart of `<tracker>/assets/js/dashboard.js` lines 142 to 162 in each `.wpc-stats[data-growth]` and the map of lines 164 to 198 and 211 in each `.wpc-stats[data-markers]`, with the same options, colors, tile address and attribution. Text in a popup is escaped as the tracker escapes it (lines 23 to 27).

- [ ] **Step 1: Write the failing tests**

`bin/js/stats-harness.js` runs `assets/js/stats.js` in a `vm` context with a stand-in `document`, a `Chart` that records its two arguments and an `L` that records `map`, `tileLayer`, `marker` and `bindPopup` calls, then prints what was recorded as JSON. `bin/test-stats-js.php` runs it through `bin/stubs/node-suite.php` as `bin/test-faq-js.php` runs its harness, and checks:

```php
ck( 'one chart on the growth canvas', count( $got['charts'] ), 1 );
ck( 'its labels and three series', array( $got['charts'][0]['data']['labels'], array_column( $got['charts'][0]['data']['datasets'], 'label' ), array_column( $got['charts'][0]['data']['datasets'], 'data' ) ), array( array( '2026-10', '2026-11', '2026-12' ), array( 'Joined', 'Graduated', 'Cumulative joined' ), array( array( 2, 6, 1 ), array( 0, 1, 0 ), array( 2, 8, 9 ) ) ) );
ck( 'the brand, the ink and the muted color', array_column( $got['charts'][0]['data']['datasets'], 'backgroundColor' ), array( '#3858e9', '#1e1e1e', '#656a71' ) );
ck( 'one map, on OpenStreetMap\'s tiles', array( count( $got['maps'] ), $got['tiles'][0]['url'] ), array( 1, 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' ) );
ck( 'a marker a city, numbered when it holds more than one school', array( $got['markers'][0]['latlng'], $got['markers'][0]['html'] ), array( array( 40.4168, -3.7038 ), '<div class="wpct-marker">2</div>' ) );
ck( 'a school\'s name is text in the popup', $got['popups'][1], '<h4>Lyon, France</h4><ul><li>School &lt;script&gt;alert(1)&lt;/script&gt; &amp; Co</li></ul>' );
ck( 'no growth data: no chart, no error', array( $bare['charts'], $bare['error'] ), array( array(), null ) );
ck( 'data that is not JSON: no chart, no map, no error', array( $broken['charts'], $broken['maps'], $broken['error'] ), array( array(), array(), null ) );
```

The harness is given three pages: the one of Task B2's answer plus a second marker `Lyon, France` with the school name shown above; one with no `data-growth`; one whose two attributes hold `{not json`.

In `bin/test-stats.php`:

```php
ck( 'growth: its own series and nothing else', json_decode( html_entity_decode( attr( render( array( 'section' => 'growth' ) ), 'data-growth' ) ), true ), $stats['growth'] );
ck( 'map: its own markers and nothing else', json_decode( html_entity_decode( attr( render( array( 'section' => 'map' ) ), 'data-markers' ) ), true ), $stats['map']['markers'] );
$GLOBALS['stats_answer'] = $bare;
ck( 'no months: no data attribute', false, strpos( render( array( 'section' => 'growth' ) ), 'data-growth' ) );
$GLOBALS['stats_answer'] = $stats;
foreach ( array( 'growth' => array( 'wpcredits-stats-chart', 'wpcredits-stats' ), 'map' => array( 'wpcredits-stats-leaflet', 'wpcredits-stats' ), 'scale' => array() ) as $section => $scripts ) {
	$GLOBALS['scripts'] = array();
	render( array( 'section' => $section ) );
	ck( $section . ': the scripts it asks for', array_keys( $GLOBALS['scripts'] ), $scripts );
}
$GLOBALS['enqueued'] = array();
render( array( 'section' => 'map' ) );
ck( 'map: Leaflet\'s sheet with the page\'s own', $GLOBALS['enqueued'], array( 'wpcredits-stats-leaflet', 'wpcredits-stats' ) );
```

`attr( $html, $name )` is the suite's own helper: the raw value of an attribute of the first element that has it. The stub keeps an enqueued script under its handle in `$GLOBALS['scripts']`; `wp_register_script()` gets a stand-in in the suite, as `bin/test-faq.php` gives it one.

- [ ] **Step 2: Run them and see them fail**

Run: `php bin/test-stats-js.php; php bin/test-stats.php`
Expected: the first fails on a missing `assets/js/stats.js`, the second on the missing data attributes.

- [ ] **Step 3: Copy the two libraries and write `stats.js`, the handles and the data attributes**

- [ ] **Step 4: Run them and see them pass, then every suite**

Run: `php bin/test-stats-js.php && php bin/test-stats.php && php bin/check-selectors.php`
Expected: all pass, and the expected-missing list of Task B4 is gone.

Run every suite once: `for t in bin/test-*.php; do php "$t" > /dev/null 2>&1 || echo "FAILED $t"; done`
Expected: no line printed. A suite that fails on `main` too is reported by name.

- [ ] **Step 5: Commit**

```bash
git add assets/lib assets/js/stats.js inc/stats.php blocks/stats-section/render.php bin/
git commit -m "Stats section: the growth chart and the partner map"
```

### Task B6: The look, beside today's page

**Files:**
- No product file unless the comparison finds a difference; then `assets/css/stats.css` or `inc/stats.php`, with a check added to `bin/test-stats.php` that fails before the fix.

- [ ] **Step 1: Stand the page up locally**

On a local WordPress with the theme's branch active: create a page on the `page-landing` template whose content is `<tracker>`'s saved copy of page 2127 with the nine block comments renamed as Part D, step D4, renames them, and answer the filter from a small must-use plugin with the figures on the live page today (`add_filter( 'wpcpm_program_stats', … )`). The must-use plugin is a local test aid and is not committed.

- [ ] **Step 2: Measure it against https://wordpresseducation.org/stats/**

At 1440px and at 375px, for each of the nine sections compare, with the browser's computed styles: the section's width and its gap to the next one; a card's padding, border, radius and the size, weight and family of its number and label; the chart containers' heights; the donut's size and its legend's type; a quote's type and spacing; the updated line. Take one screenshot of each page at each width.

Expected: the same values. A difference is fixed in this task, with its check, or reported with both values if it comes from the figures themselves.

- [ ] **Step 3: Read `~/GitHub/DESIGN.md` against the local page**

Expected: white cards on 1px hairlines, 2px corners, no shadow; EB Garamond headings over Inter; no dash other than a hyphen in any string; nothing overflows at 375px.

- [ ] **Step 4: Commit any fix, and report**

The report holds the two pairs of screenshots, the table of values compared, and every difference found with what was done about it.

---

# Part C: Student Impact

Work in a worktree of `~/GitHub/Plugins/student-impact` on `feature/shared-figures-from-the-site`, cut from `main` (1.7.6).

### Task C1: The shared figures come from the site

**Files:**
- Modify: `includes/shared.php` (`si_tracker_figures()`, lines 77 to 99)
- Modify: `bin/test-rank.php` (block 5, "Tracker figures")

**Interfaces:**
- Consumes: the contract.
- Produces: `si_tracker_figures()` as before: `graduates`, `first_contributions`, `teams`, `keep_pct`, each present only when usable, through the filter `si_tracker_figures`. Its source is the site when `apply_filters( 'wpcpm_program_stats', null )` is an array whose `source` is `record`; otherwise the tracker's stored data, exactly as today.

- [ ] **Step 1: Write the failing test**

`bin/test-rank.php` runs inside WordPress (`wp eval-file bin/test-rank.php` on a local site with Student Impact active). Add to block 5:

```php
$site = static function () { return array( 'source' => 'record', 'produce' => array( 'first_contributions' => 750, 'sites' => 809, 'teams' => 20 ), 'outcomes' => array( 'graduates' => 444, 'keep_pct' => 82 ) ); };
add_filter( 'pre_option_wpct_data', static function () { return array( 'global' => array( 'graduates' => 1, 'firstContributions' => 1, 'teamDistribution' => array( 'a' => 1 ) ), 'feedback' => array( 'keep' => array( 'pct' => 1 ) ) ); } );
add_filter( 'wpcpm_program_stats', $site );
$check( 'the site answers: its figures, not the tracker\'s', array( 'graduates' => 444, 'first_contributions' => 750, 'teams' => 20, 'keep_pct' => 82 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $site );

$copies = static function () { return array( 'source' => 'copies' ); };
add_filter( 'wpcpm_program_stats', $copies );
$check( 'the site still on the copies: the tracker\'s figures', array( 'graduates' => 1, 'first_contributions' => 1, 'teams' => 1, 'keep_pct' => 1 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $copies );

$partial = static function () { return array( 'source' => 'record', 'produce' => array( 'first_contributions' => 0, 'teams' => 'many' ), 'outcomes' => array( 'graduates' => 444, 'keep_pct' => null ) ); };
add_filter( 'wpcpm_program_stats', $partial );
$check( 'a figure the site cannot give is left out, not taken from the tracker', array( 'graduates' => 444 ) === si_tracker_figures() );
remove_filter( 'wpcpm_program_stats', $partial );
remove_all_filters( 'pre_option_wpct_data' );
```

- [ ] **Step 2: Run it and see it fail**

Run: `wp eval-file bin/test-rank.php`
Expected: `FAIL the site answers: its figures, not the tracker's` and `FAIL a figure the site cannot give…`; the copies line passes already.

- [ ] **Step 3: Change `si_tracker_figures()`**

The rules for a usable figure stay the function's own: a count is numeric and above zero, a share is numeric. Update the docblock: the figures are the stats page's, from the WPCredits Program Manager once the site's record is in charge, and from WPCredits-Tracker's stored data until then.

- [ ] **Step 4: Run it and see it pass**

Run: `wp eval-file bin/test-rank.php`
Expected: every line `ok`.

- [ ] **Step 5: Commit**

```bash
git add includes/shared.php bin/test-rank.php
git commit -m "Shared figures: read the stats page's figures from the site once its record is in charge"
```

---

# Part D: On the live site

Not for a subagent. Each step is one release or one change on https://wordpresseducation.org, done by the session that holds the owner's yes for that step. An earlier yes does not carry to the next step. Before each: read the live version first; after each: read it back, as a visitor where a page is involved.

- [ ] **D1. The WPCredits Program Manager release with the reader.** Ask the owner which release carries it (design, section 10). Then by that repository's own rules: version in its four places, a changelog entry in plain words, every suite and check, `bash bin/build`, stop, ask, install. With it: a row for the transient `wpcpm_program_stats` in the guide's table of stored names (`docs/sections/34-admin-operations.md`) and a line there about the filter.

- [ ] **D2. The theme release with the block.** By the theme's own rules. Installing it changes no page: no page holds the new block yet. With it: the `.pot` file (check that the scan leaves `assets/lib` out); the owner's decision on the license texts of Chart.js (MIT) and Leaflet (BSD-2-Clause), which have to be fetched and of which Leaflet's names its authors; the suites run on the PHP version the live site runs (they ran on PHP 8.6 while the floor is 7.4).

- [ ] **D3. The comparison, after the switch.** Read only. First, while the reader's transient is absent, measure one cold answer: the seconds it takes and `memory_get_peak_usage( true )` around the filter call, beside the memory limit a page request has on the host (WP-CLI's limit is usually higher, and the call fills the transient, so the first cold count in a visitor's request would otherwise happen unwatched). The read still loads every enrollment's meta into WordPress's object cache for the request; if the measurement comes close to the limit, the read is done in batches in a release of its own.

```bash
ssh wpcredits-dashboard 'wp eval "echo wp_json_encode( apply_filters( \"wpcpm_program_stats\", null ) );"' > reader.json
ssh wpcredits-dashboard 'wp eval-file -' < docs/specs/2026-12-23-stats-page-figures-from-the-record.php > reference.json
```

Expected: `source` is `record`, and each figure of `reader.json` equals its figure in `reference.json` (`scale`, `growth` month by month, `field_of_study`, `produce`, `outcomes.graduates`, `impact`, `repeat_pct` and `repeat_total`; the three shares equal `published_rule` only once the weekly outcome figures have been built from the record). Then set the reader's figures beside the tracker's last ones for the owner, each difference split into the part section 6 of the design names and the part the record gained since the switch. Show the owner the map's school and country names side by side as well: the reader shows them as the record spells them, the tracker title-cased both.

- [ ] **D4. The page edit.** With the owner's yes for this edit:

```bash
ssh wpcredits-dashboard 'wp post get 2127 --field=post_content' > page-2127-before.html
python3 -I - <<'PY'
import re, io
before = io.open( 'page-2127-before.html', encoding='utf-8' ).read()
after, n = re.subn( r'<!-- wp:wpcredits-tracker/(updated|scale|growth|map|field-of-study|outcomes|produce|skills|voices) /-->', r'<!-- wp:wpcredits/stats-section {"section":"\1"} /-->', before )
assert n == 9 and 'wpcredits-tracker/' not in after, n
io.open( 'page-2127-after.html', 'w', encoding='utf-8' ).write( after )
PY
ssh wpcredits-dashboard 'wp post update 2127 -' < page-2127-after.html
ssh wpcredits-dashboard 'wp edge-cache purge "https://wordpresseducation.org/stats/"'
```

Then read the page as a visitor: nine `wpc-stats-block` elements, the figures of D3, no `wpcredits-tracker` script or stylesheet, no error in the console, at desktop width and at 375px. The way back is the revision before the edit, for as long as WPCredits-Tracker is active.

- [ ] **D5. The Student Impact release.** By its own rules, in the same sitting as D4: until it is out, the two pages can show different graduate counts. Before it, check that `outcomes.keep_pct` in D3's `reader.json` is a number. After it, its page shows the stats page's graduates, first contributions, teams and keep share.

- [ ] **D6. WPCredits-Tracker deactivated.** Only after D4 and D5 are verified. Its stored data stays.

- [ ] **D7. Later, on a separate yes:** the plugin deleted and its data removed (design, section 7.6, step 6). With it, a Student Impact release that drops what WPCredits-Tracker leaves there: the fallback branch in `includes/shared.php`, the "until then" half of its five texts, one comment in `student-impact.php` and the suite's labels.
