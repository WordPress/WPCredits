<?php
/**
 * The reference count behind the design "The stats page on the site's own record" (section 6).
 *
 * It counts every figure of the stats page from the WPCredits Program Manager's record, by the
 * rules the design states, and prints them as JSON. It reads only: it writes nothing, sends
 * nothing, and asks Airtable nothing. It prints counts, track names and nothing about a person.
 *
 * Run on a site that has the WPCredits Program Manager active:
 *   wp eval-file docs/specs/2026-12-23-stats-page-figures-from-the-record.php
 *
 * The reader the design describes has to give these same figures for the same record.
 *
 * @package WPCredits_Tracker
 */

// phpcs:ignoreFile -- a command-line reference count, not plugin code.

if ( ! defined( 'ABSPATH' ) || ! class_exists( 'WPCPM_Enrollments' ) ) {
	exit( 1 );
}

$ids = array_map(
	'intval',
	(array) get_posts(
		array(
			'post_type'        => WPCPM_Enrollments::POST_TYPE,
			'post_status'      => WPCPM_Enrollments::READ_STATUSES,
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

// Every live enrollment, and the schools they are at.
$records = array();
$held    = array();
foreach ( $ids as $id ) {
	$record = WPCPM_Enrollments::get( $id );
	if ( null === $record || ! empty( $record['removed'] ) ) {
		continue;
	}
	$record['institution'] = is_string( $record['institution'] ) ? trim( $record['institution'] ) : '';
	$records[]             = $record;
	if ( '' !== $record['institution'] ) {
		$held[ $record['institution'] ] = true;
	}
}
$tests = array_diff_key( $held, WPCPM_Test_Institutions::real_keys( $held ) );

// The rules' fixed parts. The clock is UTC, as the tracker's is.
$this_month   = gmdate( 'Y-m' );
$this_quarter = ( (int) gmdate( 'Y' ) ) * 4 + (int) floor( ( (int) gmdate( 'n' ) - 1 ) / 3 );
$running      = array( 'enrolled', 'paused', 'pending' );
$joined       = array( 'enrolled', 'paused', 'pending', 'graduated', 'dropped_out', 'failed' );
$small_group  = 5;
// Two school records that are one school: the alias the tracker holds, lower case to lower case.
$school_alias = array( 'cnm ingenuity' => 'central new mexico community college' );
$schools      = WPCPM_Institutions_Index::rows();

$month_of = static function ( $date ) {
	$date = is_string( $date ) ? trim( $date ) : '';
	return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[1] . '-' . $m[2] : '';
};
$quarter_of = static function ( $month ) {
	return ( (int) substr( $month, 0, 4 ) ) * 4 + (int) floor( ( (int) substr( $month, 5, 2 ) - 1 ) / 3 );
};
$filled = static function ( $value ) {
	if ( is_array( $value ) ) {
		$value = implode( ' ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
	}
	return is_scalar( $value ) && '' !== trim( (string) $value );
};
$school_name = static function ( $key ) use ( $schools, $school_alias ) {
	$name = isset( $schools[ $key ]['name'] ) && is_scalar( $schools[ $key ]['name'] ) ? strtolower( trim( (string) $schools[ $key ]['name'] ) ) : '';
	if ( '' === $name ) {
		return 'key:' . $key;
	}
	return isset( $school_alias[ $name ] ) ? $school_alias[ $name ] : $name;
};

$counted          = 0;
$in_program       = 0;
$graduates        = 0;
$dropouts         = 0;
$joined_by_month  = array();
$joined_undated   = 0;
$joined_to_come   = 0;
$grad_by_month    = array();
$grad_undated     = 0;
$grad_to_come     = 0;
$field_of_study   = array();
$first            = 0;
$sites            = 0;
$teams            = array();
$impact           = array();
$school_quarters  = array();
$outcome_reports  = array();
$outcome_feedback = array();

foreach ( $records as $record ) {
	$state = is_string( $record['state'] ) ? trim( $record['state'] ) : '';

	// The published outcome figures read every live enrollment, as WPCPM_Outcome_Figures::read_record() does.
	if ( in_array( $state, array( 'graduated', 'dropped_out' ), true ) ) {
		$outcome_reports[] = array(
			'id'     => $record['key'],
			'fields' => array(
				WPCPM_Outcome_Figures::FIELD_NAME   => $record['name'],
				WPCPM_Outcome_Figures::FIELD_STATUS => WPCPM_Enrollment_States::airtable_words( $state ),
			),
		);
	}
	$form3 = is_array( $record['feedback'] ) && isset( $record['feedback']['f3']['answers'] ) && is_array( $record['feedback']['f3']['answers'] ) ? $record['feedback']['f3']['answers'] : null;
	if ( null !== $form3 ) {
		$outcome_feedback[] = array(
			'id'     => $record['key'],
			'fields' => array(
				WPCPM_Outcome_Figures::FIELD_RECOMMEND => isset( $form3['F3 - How likely are you to recommend WP Credits to another student?'] ) ? $form3['F3 - How likely are you to recommend WP Credits to another student?'] : null,
				WPCPM_Outcome_Figures::FIELD_KEEP      => isset( $form3['F3 - How likely are you to keep contributing to WordPress?'] ) ? $form3['F3 - How likely are you to keep contributing to WordPress?'] : null,
			),
		);
	}

	// Who is counted: not spam, not at a test school.
	if ( 'spam' === $state || isset( $tests[ $record['institution'] ] ) ) {
		continue;
	}
	++$counted;

	$is_running  = in_array( $state, $running, true );
	$is_joined   = in_array( $state, $joined, true );
	$is_graduate = 'graduated' === $state;
	$answers     = is_array( $record['answers'] ) ? $record['answers'] : array();
	$start_month = $month_of( $record['start'] );

	if ( $is_running ) {
		++$in_program;
	}
	if ( $is_graduate ) {
		++$graduates;
	}
	if ( 'dropped_out' === $state ) {
		++$dropouts;
	}

	// Growth: joined, by the month of the start date. A month that has not come is left out.
	if ( $is_joined ) {
		if ( '' === $start_month ) {
			++$joined_undated;
		} elseif ( $start_month > $this_month ) {
			++$joined_to_come;
		} else {
			$joined_by_month[ $start_month ] = ( isset( $joined_by_month[ $start_month ] ) ? $joined_by_month[ $start_month ] : 0 ) + 1;
		}
	}

	// Growth: graduated, by the month of the graduation date, or of the end date when there is none.
	if ( $is_graduate ) {
		$grad_month = $month_of( is_array( $record['graduation'] ) && isset( $record['graduation']['date'] ) ? $record['graduation']['date'] : '' );
		if ( '' === $grad_month ) {
			$grad_month = $month_of( $record['end'] );
		}
		if ( '' === $grad_month ) {
			++$grad_undated;
		} elseif ( $grad_month > $this_month ) {
			++$grad_to_come;
		} else {
			$grad_by_month[ $grad_month ] = ( isset( $grad_by_month[ $grad_month ] ) ? $grad_by_month[ $grad_month ] : 0 ) + 1;
		}
	}

	// Field of study and teams: students in the program and graduates.
	if ( $is_running || $is_graduate ) {
		$registration = is_array( $record['registration'] ) ? $record['registration'] : array();
		$field        = isset( $registration['Your field of study'] ) && is_scalar( $registration['Your field of study'] ) ? trim( (string) $registration['Your field of study'] ) : '';
		$field        = '' === $field ? 'Unspecified' : $field;
		if ( ! isset( $field_of_study[ $field ] ) ) {
			$field_of_study[ $field ] = array( 'in_program' => 0, 'graduated' => 0 );
		}
		++$field_of_study[ $field ][ $is_graduate ? 'graduated' : 'in_program' ];

		// The record holds the teams as one comma-joined string.
		$team_names = isset( $answers['Main Contribution Team'] ) ? $answers['Main Contribution Team'] : '';
		$team_names = is_array( $team_names ) ? $team_names : explode( ',', (string) $team_names );
		foreach ( $team_names as $team ) {
			$team = is_scalar( $team ) ? trim( (string) $team ) : '';
			if ( '' !== $team ) {
				$teams[ $team ] = true;
			}
		}
	}

	// What students produce: any state.
	if ( $filled( isset( $answers['Post Reflection: Your First Contribution'] ) ? $answers['Post Reflection: Your First Contribution'] : '' ) ) {
		++$first;
	}
	if ( $filled( isset( $answers['Personal Website URL'] ) ? $answers['Personal Website URL'] : '' ) ) {
		++$sites;
	}

	// Impact: every counted enrollment that answered Feedback form 3's question with a number.
	$rating = null !== $form3 && isset( $form3['F3 - How impactful do you feel your contributions were?'] ) ? $form3['F3 - How impactful do you feel your contributions were?'] : null;
	if ( is_numeric( $rating ) ) {
		$impact[] = (float) $rating;
	}

	// Repeat schools: the quarters in which a school's joined students started, up to this quarter.
	if ( $is_joined && '' !== $record['institution'] && '' !== $start_month && $quarter_of( $start_month ) <= $this_quarter ) {
		$school_quarters[ $school_name( $record['institution'] ) ][ $quarter_of( $start_month ) ] = true;
	}
}

ksort( $joined_by_month );
ksort( $grad_by_month );
$cumulative = array();
$sum        = 0;
foreach ( $joined_by_month as $month => $count ) {
	$sum                 += $count;
	$cumulative[ $month ] = $sum;
}

// A field of study with fewer than five students joins Unspecified.
$folded = 0;
foreach ( $field_of_study as $field => $counts ) {
	if ( 'Unspecified' !== $field && $counts['in_program'] + $counts['graduated'] < $small_group ) {
		if ( ! isset( $field_of_study['Unspecified'] ) ) {
			$field_of_study['Unspecified'] = array( 'in_program' => 0, 'graduated' => 0 );
		}
		$field_of_study['Unspecified']['in_program'] += $counts['in_program'];
		$field_of_study['Unspecified']['graduated']  += $counts['graduated'];
		unset( $field_of_study[ $field ] );
		++$folded;
	}
}
uasort(
	$field_of_study,
	static function ( $a, $b ) {
		return ( $b['in_program'] + $b['graduated'] ) <=> ( $a['in_program'] + $a['graduated'] );
	}
);

$eligible = 0;
$repeat   = 0;
foreach ( $school_quarters as $quarters ) {
	if ( min( array_keys( $quarters ) ) < $this_quarter ) {
		++$eligible;
		if ( count( $quarters ) >= 2 ) {
			++$repeat;
		}
	}
}

// Schools: confirmed and not a test.
$confirmed = array();
foreach ( $schools as $key => $row ) {
	if ( is_array( $row ) && WPCPM_Institution_Agreement::STAGE_CONFIRMED === trim( (string) ( isset( $row['stage'] ) ? $row['stage'] : '' ) ) ) {
		$confirmed[ (string) $key ] = $row;
	}
}
$confirmed = WPCPM_Test_Institutions::real_keys( $confirmed );
$countries = array();
foreach ( $confirmed as $row ) {
	$country = isset( $row['country_name'] ) && is_scalar( $row['country_name'] ) ? trim( (string) $row['country_name'] ) : '';
	if ( '' !== $country ) {
		$countries[ $country ] = true;
	}
}

echo wp_json_encode(
	array(
		'counted_as'      => gmdate( 'Y-m-d H:i' ) . ' UTC',
		'live_enrollments' => count( $records ),
		'counted'         => $counted,
		'scale'           => array(
			'in_program' => $in_program,
			'joined'     => $sum,
			'countries'  => count( $countries ),
		),
		'growth'          => array(
			'joined'                  => $joined_by_month,
			'cumulative'              => $cumulative,
			'graduated'               => $grad_by_month,
			'graduated_on_the_chart'  => array_sum( $grad_by_month ),
			'joined_with_no_start'    => $joined_undated,
			'joined_in_months_to_come' => $joined_to_come,
			'graduates_with_no_date'  => $grad_undated,
			'graduates_dated_ahead'   => $grad_to_come,
		),
		'map'             => array(
			'confirmed_schools' => count( $confirmed ),
		),
		'field_of_study'  => array(
			'students'      => $in_program + $graduates,
			'groups'        => $field_of_study,
			'groups_folded' => $folded,
		),
		'produce'         => array(
			'first_contributions' => $first,
			'sites'               => $sites,
			'teams'               => count( $teams ),
		),
		'outcomes'        => array(
			'graduates'      => $graduates,
			'dropped_out'    => $dropouts,
			'impact'         => array(
				'avg' => $impact ? round( array_sum( $impact ) / count( $impact ), 1 ) : null,
				'n'   => count( $impact ),
			),
			'published_rule' => WPCPM_Outcome_Figures::compute( $outcome_reports, $outcome_feedback ),
			'repeat_schools' => array(
				'pct'    => $eligible ? (int) round( 100 * $repeat / $eligible ) : null,
				'repeat' => $repeat,
				'total'  => $eligible,
			),
		),
	),
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
) . PHP_EOL;
