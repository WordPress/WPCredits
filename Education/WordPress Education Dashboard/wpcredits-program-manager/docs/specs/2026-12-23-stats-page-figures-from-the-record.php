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
$ones_in_program  = array();
$ones_joined      = array();
$ones_graduated   = array();
$ones_field       = array();
$ones_first       = array();
$addresses        = array();
$today            = gmdate( 'Y-m-d' );
$outcome_reports  = array();
$outcome_feedback = array();

// Students are people: the account, or the address of one who has none. An address an account also uses is that account.
$account_of = array();
foreach ( $records as $record ) {
	if ( (int) $record['user_id'] > 0 && '' !== trim( (string) $record['email'] ) ) {
		$account_of[ strtolower( trim( $record['email'] ) ) ] = (int) $record['user_id'];
	}
}
$one_of = static function ( array $record ) use ( $account_of ) {
	$email = strtolower( trim( (string) $record['email'] ) );
	if ( (int) $record['user_id'] > 0 ) {
		return 'a' . (int) $record['user_id'];
	}
	if ( '' === $email ) {
		return 'k' . $record['post_id'];
	}
	return isset( $account_of[ $email ] ) ? 'a' . $account_of[ $email ] : 'e' . $email;
};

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

	// A student has joined once the start date has come; with none, the state says it, and a graduate has joined.
	$one   = $one_of( $record );
	$begun = '' === $start_month || substr( trim( $record['start'] ), 0, 10 ) <= $today;
	if ( $is_joined && ( $begun || $is_graduate ) ) {
		$ones_joined[ $one ][] = '' === $start_month || ! $begun ? '9999-99' : $start_month;
		if ( $is_running ) {
			$ones_in_program[ $one ] = true;
		}
		$told = isset( $record['registration']['Your field of study'] ) && is_scalar( $record['registration']['Your field of study'] ) ? trim( (string) $record['registration']['Your field of study'] ) : '';
		if ( '' !== $told ) {
			$ones_field[ $one ][ ( '' === $start_month ? '0' : $record['start'] ) . sprintf( ' %09d', 999999999 - (int) $record['post_id'] ) ] = $told;
		}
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
		}
	}

	// Growth: graduated, by the month of the graduation date, or of the end date when there is none.
	if ( $is_graduate ) {
		$grad_month = $month_of( is_array( $record['graduation'] ) && isset( $record['graduation']['date'] ) ? $record['graduation']['date'] : '' );
		if ( '' === $grad_month ) {
			$grad_month = $month_of( $record['end'] );
		}
		$ones_graduated[ $one ][] = '' === $grad_month || $grad_month > $this_month ? '9999-99' : $grad_month;
		if ( '' === $grad_month ) {
			++$grad_undated;
		} elseif ( $grad_month > $this_month ) {
			++$grad_to_come;
		}
	}

	// Teams: students in the program and graduates.
	if ( ( $is_running && $begun ) || $is_graduate ) {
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
	$reflection = isset( $answers['Post Reflection: Your First Contribution'] ) ? $answers['Post Reflection: Your First Contribution'] : '';
	if ( $filled( $reflection ) && preg_match( '/\p{L}/u', is_array( $reflection ) ? implode( ' ', $reflection ) : $reflection ) ) {
		$ones_first[ $one ] = true;
	}
	$typed   = isset( $answers['Personal Website URL'] ) && is_scalar( $answers['Personal Website URL'] ) ? trim( preg_replace( '/\p{Cf}+/u', '', (string) $answers['Personal Website URL'] ) ) : '';
	$typed   = preg_match( '~https?://[^\s\])]+~i', $typed, $m ) ? $m[0] : ( preg_match( '~\s|@~', $typed ) ? '' : 'http://' . $typed );
	$address = wp_parse_url( strtolower( $typed ) );
	$host    = isset( $address['host'] ) ? preg_replace( '/^www\./', '', $address['host'] ) : '';
	if ( preg_match( '/\.\p{L}[\p{L}\p{N}-]+$/u', $host ) && ! preg_match( '/(^|\.)(profiles\.wordpress\.org|linkedin\.com|github\.com|facebook\.com|instagram\.com|x\.com|twitter\.com|docs\.google\.com|drive\.google\.com)$/', $host ) ) {
		$addresses[ $host . rtrim( preg_replace( '~/wp-(admin|login).*~', '', isset( $address['path'] ) ? $address['path'] : '' ), '/' ) ] = true;
	}

	// Impact: every counted enrollment that answered Feedback form 3's question with a number.
	$rating = null !== $form3 && isset( $form3['F3 - How impactful do you feel your contributions were?'] ) ? $form3['F3 - How impactful do you feel your contributions were?'] : null;
	if ( is_numeric( $rating ) ) {
		$impact[] = (float) $rating;
	}

	// Repeat schools: the quarters in which a school's joined students started.
	if ( $is_joined && $begun && '' !== $record['institution'] && '' !== $start_month ) {
		$school_quarters[ $school_name( $record['institution'] ) ][ $quarter_of( $start_month ) ] = true;
	}
}

// Each student once, in the month of the first start and of the first graduation; 9999-99 is no month.
$in_program      = count( $ones_in_program );
$graduates       = count( $ones_graduated );
$first           = count( $ones_first );
$sites           = count( $addresses );
$joined_by_month = array_count_values( array_map( 'min', $ones_joined ) );
$grad_by_month   = array_count_values( array_map( 'min', $ones_graduated ) );
unset( $joined_by_month['9999-99'], $grad_by_month['9999-99'] );
foreach ( array_keys( $ones_joined ) as $one ) {
	$field = 'Unspecified';
	if ( isset( $ones_field[ $one ] ) ) {
		krsort( $ones_field[ $one ], SORT_STRING );
		$field = reset( $ones_field[ $one ] );
	}
	if ( ! isset( $field_of_study[ $field ] ) ) {
		$field_of_study[ $field ] = array( 'students' => 0, 'in_program' => 0, 'graduated' => 0 );
	}
	++$field_of_study[ $field ]['students'];
	$field_of_study[ $field ]['in_program'] += isset( $ones_in_program[ $one ] ) ? 1 : 0;
	$field_of_study[ $field ]['graduated']  += isset( $ones_graduated[ $one ] ) ? 1 : 0;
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
	if ( 'Unspecified' !== $field && $counts['students'] < $small_group ) {
		foreach ( $counts as $part => $count ) {
			$field_of_study['Unspecified'][ $part ] = ( isset( $field_of_study['Unspecified'][ $part ] ) ? $field_of_study['Unspecified'][ $part ] : 0 ) + $count;
		}
		unset( $field_of_study[ $field ] );
		++$folded;
	}
}
uasort(
	$field_of_study,
	static function ( $a, $b ) {
		return $b['students'] <=> $a['students'];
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
			'joined'     => count( $ones_joined ),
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
			'students'      => array_sum( array_column( $field_of_study, 'students' ) ),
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
