<?php
/**
 * The mentor impact figures, counted from the site's record by the rules of the design beside this file
 * (`2026-12-23-mentor-impact-design.md`, section 6, and section 14 for the students: each student once, from
 * their start day). The reader the design describes has to give the same figures for the same record.
 *
 * Read-only: it writes nothing, sends nothing and asks Airtable nothing. It prints counts, month keys and the
 * names of the contribution areas at least five mentors name, and nothing about a person: no name, address,
 * username or key. It counts whether or not the record is in charge, and says which.
 *
 * Run: wp eval-file docs/specs/2026-12-23-mentor-impact-figures-from-the-record.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:ignoreFile -- a command-line count kept with the design, not plugin code.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WPCPM_Enrollments' ) || ! class_exists( 'WPCPM_Mentor_Records' ) || ! class_exists( 'WPCPM_People_Views' ) ) {
	echo "The WPCredits Program Manager's record classes are not loaded.\n";
	exit( 1 );
}

$now        = time();
$this_month = gmdate( 'Y-m', $now );
$running    = array( 'enrolled', 'paused', 'pending' );
$joined     = array( 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'failed' );
$left       = array( 'dropped_out', 'failed' );
$many       = 5; // A mentor with more students than this is counted apart.
$small      = 5; // A contribution area fewer mentors than this name is not public.
$aliases    = array( 'bangla' => 'bengali' );

$text = static function ( $value ) {
	return is_scalar( $value ) ? trim( (string) $value ) : '';
};

// The month of a date as the record holds one, `YYYY-MM-DD` first, or of a Unix time; '' for neither.
$month_of = static function ( $value ) {
	if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
		return (int) $value > 946684800 ? gmdate( 'Y-m', (int) $value ) : '';
	}
	$value = is_string( $value ) ? trim( $value ) : '';
	return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) && (int) $m[1] >= 2000 && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[1] . '-' . $m[2] : '';
};

// The day of a date as the record holds one, `YYYY-MM-DD`, or '' for what is no date: no day to wait for.
$day_of = static function ( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) && (int) $m[1] >= 2000 && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[0] : '';
};

$ids_of = static function ( $type, $statuses ) {
	$ids = array_map(
		'intval',
		(array) get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => $statuses,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		)
	);
	if ( array() !== $ids ) {
		_prime_post_caches( $ids, false, true );
	}
	return $ids;
};

// ---- The mentors. The public ones are the rows the record writes the Mentors page's list from.
$public = WPCPM_People_Views::directory()['rows'];

$mentors     = array(); // key => 'active' | 'inactive', every live record.
$accounts    = array(); // key => account ID, of the active ones.
$countries   = array();
$languages   = array();
$as_written  = array();
$areas       = array(); // folded name => mentors who name it.
$spelled     = array(); // folded name => the name as first met.
$by_month    = array();
$undated     = 0;

foreach ( $ids_of( WPCPM_Mentor_Records::POST_TYPE, WPCPM_Mentor_Records::READ_STATUSES ) as $id ) {
	$record = WPCPM_Mentor_Records::get( $id );
	if ( null === $record || $record['removed'] ) {
		continue;
	}

	$key             = $record['key'];
	$mentors[ $key ] = WPCPM_Mentor_Records::ACTIVE === $text( $record['state'] ) ? 'active' : 'inactive';
	if ( 'active' === $mentors[ $key ] && $record['user_id'] > 0 ) {
		$accounts[ $key ] = (int) $record['user_id'];
	}

	if ( ! isset( $public[ $key ] ) ) {
		continue;
	}

	// A cell can name more than one country, with commas between them.
	foreach ( explode( ',', $text( $public[ $key ]['country'] ) ) as $country ) {
		$country = strtolower( trim( $country ) );
		if ( '' !== $country ) {
			$countries[ $country ] = true;
		}
	}

	foreach ( (array) $public[ $key ]['languages'] as $language ) {
		$language = strtolower( $text( $language ) );
		if ( '' !== $language ) {
			$as_written[ $language ]                       = true;
			$languages[ $aliases[ $language ] ?? $language ] = true;
		}
	}

	$own = array();
	foreach ( is_array( $record['expertise'] ) ? $record['expertise'] : explode( ',', $text( $record['expertise'] ) ) as $area ) {
		$area = $text( $area );
		if ( '' !== $area && ! isset( $own[ strtolower( $area ) ] ) ) {
			$own[ strtolower( $area ) ]     = true;
			$areas[ strtolower( $area ) ]   = ( $areas[ strtolower( $area ) ] ?? 0 ) + 1;
			$spelled[ strtolower( $area ) ] = $spelled[ strtolower( $area ) ] ?? $area;
		}
	}

	$month = $month_of( $record['since'] );
	if ( '' === $month || $month > $this_month ) {
		++$undated;
	} else {
		$by_month[ $month ] = ( $by_month[ $month ] ?? 0 ) + 1;
	}
}

$growth = array(
	'months'     => array(),
	'joined'     => array(),
	'cumulative' => array(),
);
if ( array() !== $by_month ) {
	$sum   = 0;
	$month = min( array_keys( $by_month ) );
	while ( $month <= $this_month ) {
		$sum                   += $by_month[ $month ] ?? 0;
		$growth['months'][]     = $month;
		$growth['joined'][]     = $by_month[ $month ] ?? 0;
		$growth['cumulative'][] = $sum;
		$year                   = (int) substr( $month, 0, 4 );
		$number                 = (int) substr( $month, 5, 2 );
		$month                  = 12 === $number ? sprintf( '%04d-01', $year + 1 ) : sprintf( '%04d-%02d', $year, $number + 1 );
	}
}

// The public areas: at least five mentors each, the most named first, then A to Z.
$teams = array();
foreach ( $areas as $folded => $count ) {
	if ( $count >= $small ) {
		$teams[] = array(
			'name'    => $spelled[ $folded ],
			'mentors' => $count,
		);
	}
}
usort(
	$teams,
	static function ( $a, $b ) {
		return $b['mentors'] - $a['mentors'] ? $b['mentors'] - $a['mentors'] : strcasecmp( $a['name'], $b['name'] );
	}
);

// ---- The enrollments, counted as the stats page counts them: live, not spam, not at a test school, from the
// start day, and a person once whatever the number of their enrollments.
$records = array();
$people  = array();
$held    = array();
foreach ( $ids_of( WPCPM_Enrollments::POST_TYPE, WPCPM_Enrollments::READ_STATUSES ) as $id ) {
	$record = WPCPM_Enrollments::get( $id );
	if ( null === $record || $record['removed'] ) {
		continue;
	}
	$school    = $text( $record['institution'] );
	$records[] = array( $text( $record['state'] ), $school, $text( $record['mentor'] ), $day_of( $record['start'] ?? '' ) );
	$people[]  = array( (int) $record['user_id'], strtolower( $text( $record['email'] ?? '' ) ) );
	if ( '' !== $school ) {
		$held[ $school ] = true;
	}
}

$every = WPCPM_Institutions_Index::rows() + $held;
$tests = array_diff_key( $every, WPCPM_Test_Institutions::real_keys( $every ) );

// Whose each enrollment is: the account's; with no account, the one account's that holds its address among the
// counted enrollments; otherwise the address's; with neither, nobody's but its own. Who it is stays in this list.
$holders = array();
foreach ( $records as $i => list( $state, $school ) ) {
	list( $account, $email ) = $people[ $i ];
	if ( $account > 0 && '' !== $email && 'spam' !== $state && ! isset( $tests[ $school ] ) ) {
		$holders[ $email ][ $account ] = true;
	}
}
$whose = array();
foreach ( $people as $i => list( $account, $email ) ) {
	if ( 0 >= $account && isset( $holders[ $email ] ) && 1 === count( $holders[ $email ] ) ) {
		$account = (int) key( $holders[ $email ] );
	}
	$whose[ $i ] = $account > 0 ? 'a' . $account : ( '' !== $email ? 'e' . $email : 'n' . $i );
}
unset( $people, $holders );

// Each figure is a set of people, so that a student with two enrollments is in it once.
$today   = gmdate( 'Y-m-d', $now );
$set     = array_fill_keys( array( 'counted', 'in_program', 'joined', 'all_graduates', 'mentored', 'now', 'graduates', 'to_date', 'inactive_now', 'no_record_now', 'no_record', 'no_record_graduates' ), array() );
$counted = 0;
$later   = 0;
$rows    = array();
foreach ( array_keys( $mentors ) as $key ) {
	$rows[ $key ] = array( 'now' => array(), 'to_date' => array(), 'graduated' => array(), 'left' => array(), 'schools' => array() );
}

foreach ( $records as $i => list( $state, $school, $mentor, $day ) ) {
	if ( 'spam' === $state || isset( $tests[ $school ] ) ) {
		continue;
	}

	$person      = $whose[ $i ];
	$is_running  = in_array( $state, $running, true );
	$is_joined   = in_array( $state, $joined, true );
	$is_graduate = 'graduated' === $state;

	// From the start day, and a graduate whatever the day.
	$counts    = $is_joined && ( $is_graduate || '' === $day || $day <= $today );
	$under_way = $counts && $is_running;

	++$counted;
	$later                    += $is_running && ! $counts ? 1 : 0;
	$set['counted'][ $person ] = true;
	if ( $counts ) {
		$set['joined'][ $person ] = true;
	}
	if ( $under_way ) {
		$set['in_program'][ $person ] = true;
	}
	if ( $is_graduate ) {
		$set['all_graduates'][ $person ] = true;
	}

	if ( '' === $mentor || ! $is_joined ) {
		continue;
	}

	// To date counts a student whatever the start; mentored to date and the graduates count whoever the mentor was.
	$set['to_date'][ $person ] = true;
	if ( $counts ) {
		$set['mentored'][ $person ] = true;
	}
	if ( $is_graduate ) {
		$set['graduates'][ $person ] = true;
	}

	if ( ! isset( $rows[ $mentor ] ) ) {
		$set['no_record'][ $person ] = true;
		if ( $under_way ) {
			$set['no_record_now'][ $person ] = true;
		}
		if ( $is_graduate ) {
			$set['no_record_graduates'][ $person ] = true;
		}
		continue;
	}

	if ( $under_way ) {
		// A student has a mentor now only while the mentor named is active.
		$set[ 'active' === $mentors[ $mentor ] ? 'now' : 'inactive_now' ][ $person ] = true;
		$rows[ $mentor ]['now'][ $person ]                                            = true;
	}
	$rows[ $mentor ]['to_date'][ $person ] = true;
	if ( $is_graduate ) {
		$rows[ $mentor ]['graduated'][ $person ] = true;
	}
	if ( in_array( $state, $left, true ) ) {
		$rows[ $mentor ]['left'][ $person ] = true;
	}
	if ( '' !== $school ) {
		$rows[ $mentor ]['schools'][ $school ] = true;
	}
}
unset( $records, $whose );

foreach ( $rows as $key => $row ) {
	$rows[ $key ] = array_map( 'count', $row );
}

$stats   = array( 'in_program' => count( $set['in_program'] ), 'joined' => count( $set['joined'] ), 'graduates' => count( $set['all_graduates'] ) );
$figures = array( 'mentored' => count( $set['mentored'] ), 'now' => count( $set['now'] ), 'graduates' => count( $set['graduates'] ) );

// A student in the program with no active mentor is of one kind: an inactive mentor first, then one with no record.
$inactive_now  = count( array_diff_key( $set['inactive_now'], $set['now'] ) );
$no_record_now = count( array_diff_key( $set['no_record_now'], $set['now'], $set['inactive_now'] ) );
$extra         = array(
	'to_date'             => count( $set['to_date'] ),
	'no_mentor_now'       => $stats['in_program'] - $figures['now'] - $inactive_now - $no_record_now,
	'inactive_now'        => $inactive_now,
	'no_record_now'       => $no_record_now,
	'no_record'           => count( $set['no_record'] ),
	'no_record_graduates' => count( $set['no_record_graduates'] ),
);
$people_counted = count( $set['counted'] );
unset( $set );

$loads    = array();
$totals   = array(
	'active'            => 0,
	'inactive'          => 0,
	'with_students'     => 0,
	'without_students'  => 0,
	'over_five'         => 0,
	'largest'           => 0,
	'median'            => null,
	'with_a_graduate'   => 0,
	'inactive_holding'  => 0,
);
$list_sum   = 0;
$list_off   = 0;
$active_now = 0;
foreach ( $rows as $key => $row ) {
	$totals['with_a_graduate'] += $row['graduated'] > 0 ? 1 : 0;

	if ( 'active' !== $mentors[ $key ] ) {
		++$totals['inactive'];
		$totals['inactive_holding'] += $row['now'] > 0 ? 1 : 0;
		continue;
	}

	++$totals['active'];
	$active_now       += $row['now'];
	$totals['largest'] = max( $totals['largest'], $row['now'] );
	if ( $row['now'] > 0 ) {
		++$totals['with_students'];
		$loads[] = $row['now'];
	} else {
		++$totals['without_students'];
	}
	$totals['over_five'] += $row['now'] > $many ? 1 : 0;

	// The Engagement tab's Students column: the count the mentor's own list keeps on the account.
	if ( isset( $accounts[ $key ] ) ) {
		$listed    = (int) get_user_meta( $accounts[ $key ], WPCPM_Mentors_Sync::META_COUNT, true );
		$list_sum += $listed;
		$list_off += $listed === $row['now'] ? 0 : 1;
	}
}
if ( array() !== $loads ) {
	sort( $loads );
	$n                = count( $loads );
	$totals['median'] = round( ( $loads[ (int) floor( ( $n - 1 ) / 2 ) ] + $loads[ (int) ceil( ( $n - 1 ) / 2 ) ] ) / 2, 1 );
}

$stored = class_exists( 'WPCPM_Mentor_Directory' ) ? WPCPM_Mentor_Directory::rows() : null;

echo wp_json_encode(
	array(
		'as_of'          => gmdate( 'Y-m-d H:i', $now ) . ' UTC',
		'in_charge'      => WPCPM_People::on_site() ? 'record' : 'copies',
		'version'        => defined( 'WPCPM_VERSION' ) ? WPCPM_VERSION : '',
		'public'         => array(
			'mentors'   => array(
				'active'    => count( $public ),
				'countries' => count( $countries ),
				'languages' => count( $languages ),
			),
			'mentoring' => $figures,
			'growth'    => $growth,
			'teams'     => $teams,
		),
		'administrators' => $totals + array(
			'active_not_listed'              => $totals['active'] - count( $public ),
			'students_with_no_active_mentor' => $stats['in_program'] - $figures['now'],
			'of_them_naming_no_mentor'       => $extra['no_mentor_now'],
			'of_them_naming_an_inactive_one' => $extra['inactive_now'],
			'of_them_naming_no_record'       => $extra['no_record_now'],
			'students_of_no_record'          => $extra['no_record'],
			'not_started_yet'           => $extra['to_date'] - $figures['mentored'],
			'areas'                     => count( $areas ),
			'areas_under_five'          => count( $areas ) - count( $teams ),
			'mentors_in_no_month'       => $undated,
			'rows'                      => count( $rows ),
		),
		// What has to hold: each line true. A sum of rows is over its total by the students who name two mentors.
		'checks'         => array(
			'active_rows_sum_to_now_or_over'    => $active_now >= $figures['now'],
			'no_kind_is_under_nought'           => min( $extra ) >= 0,
			'rows_sum_to_graduates_or_over'     => array_sum( array_column( $rows, 'graduated' ) ) + $extra['no_record_graduates'] >= $figures['graduates'],
			'rows_sum_to_date_or_over'          => array_sum( array_column( $rows, 'to_date' ) ) + $extra['no_record'] >= $extra['to_date'],
			'no_to_date_under_one_of_its_parts' => array() === array_filter( $rows, static function ( $row ) { return $row['to_date'] < max( $row['now'], $row['graduated'], $row['left'] ); } ),
			'public_mentors_are_active'  => array() === array_diff_key( $public, array_filter( $mentors, static function ( $state ) { return 'active' === $state; } ) ),
			'mentored_within_joined'     => $figures['mentored'] <= $stats['joined'],
			'now_within_in_program'      => $figures['now'] <= $stats['in_program'],
			'graduates_within_graduates' => $figures['graduates'] <= $stats['graduates'],
			'chart_ends_on_active'       => array() === $growth['cumulative'] ? 0 === count( $public ) : end( $growth['cumulative'] ) + $undated === count( $public ),
		),
		// Beside them: the stats page's rule, how many people the enrollments are, and what the site shows today.
		'beside'         => array(
			'stats_page'                    => $stats,
			'counted_enrollments'           => $counted,
			'people_they_are'               => $people_counted,
			'running_state_starting_later'  => $later,
			'rows_sum'                      => array(
				'now'       => array_sum( array_column( $rows, 'now' ) ),
				'to_date'   => array_sum( array_column( $rows, 'to_date' ) ),
				'graduated' => array_sum( array_column( $rows, 'graduated' ) ),
				'left'      => array_sum( array_column( $rows, 'left' ) ),
			),
			'mentors_page_list_today'       => is_array( $stored ) ? count( $stored ) : null,
			'languages_as_written'          => count( $as_written ),
			'months_under_five'             => count( array_filter( $growth['joined'], static function ( $n ) { return $n > 0 && $n < 5; } ) ),
			'engagement_students_sum'       => $list_sum,
			'mentors_whose_two_counts_differ' => $list_off,
		),
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
), "\n";
