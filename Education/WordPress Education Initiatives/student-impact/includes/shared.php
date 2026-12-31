<?php
/**
 * What this plugin takes from its neighbors on the site: the list of graduates, the ones among them
 * who agreed to be shown, and the public figures of the stats page, all three the WPCredits Program
 * Manager's.
 *
 * They are asked for through filters, so this plugin keeps no key and no address of its own.
 *
 * @package Student_Impact
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The program's graduates, from the WPCredits Program Manager's filter `wpcpm_graduates`, or null
 * when it gives no list that can be used: the plugin is off, the site does not keep the record
 * (`source` is not `record`), or nobody on the list has a WordPress.org username. Null means "no
 * data", never "no graduates": a sync then keeps the figures it has.
 *
 * @return array|null `count` (every graduate, with or without a profile) and `graduates` (each
 *                    `name`, `username`, `team`, once a username).
 */
function si_site_graduates() {
	$site = si_people( apply_filters( 'wpcpm_graduates', null ) );

	return null !== $site && $site['graduates'] ? $site : null;
}

/**
 * The graduates who agreed, in their own account, to be shown by name, from the WPCredits Program
 * Manager's filter `wpcpm_graduates_shown`. Ask it each time a page is drawn and store nothing of
 * the answer: a graduate can take the yes back at any time.
 *
 * Null means that the site does not say who agreed (the plugin is off, or older than the filter, or
 * the site does not keep the record). Nobody may be named then.
 *
 * @return array|null `count` (every graduate who agreed, also one who is not named because another
 *                    enrollment has the same username) and `graduates` (each `name`, `username`,
 *                    `team`, once a username).
 */
function si_agreed_graduates() {
	return si_people( apply_filters( 'wpcpm_graduates_shown', null ) );
}

/**
 * The people in an answer of the WPCredits Program Manager, or null for one that cannot be used.
 *
 * Only a plain username is taken, since an address is built from it. A graduate who worked in
 * several teams has them in one answer, "Polyglots, Photos": the first is the main one.
 *
 * @param mixed $answer What the filter gave.
 * @return array|null `count` and `graduates`, which may be empty.
 */
function si_people( $answer ) {
	if ( ! is_array( $answer ) || ! isset( $answer['source'], $answer['graduates'] ) || 'record' !== $answer['source'] || ! is_array( $answer['graduates'] ) ) {
		return null;
	}

	$people = array();
	$seen   = array();
	foreach ( $answer['graduates'] as $row ) {
		$username = is_array( $row ) && isset( $row['username'] ) && is_string( $row['username'] ) ? strtolower( $row['username'] ) : '';
		if ( 1 !== preg_match( '/^[a-z0-9._-]{1,60}\z/', $username ) || isset( $seen[ $username ] ) ) {
			continue;
		}
		$seen[ $username ] = true;

		$name  = isset( $row['name'] ) && is_string( $row['name'] ) ? trim( $row['name'] ) : '';
		$teams = isset( $row['team'] ) && is_string( $row['team'] ) ? explode( ',', $row['team'] ) : array( '' );

		$people[] = array(
			'name'     => '' !== $name ? $name : $username,
			'username' => $username,
			'team'     => trim( $teams[0] ),
		);
	}

	$count = isset( $answer['count'] ) && is_numeric( $answer['count'] ) ? (int) $answer['count'] : 0;

	return array(
		'count'     => max( $count, count( $people ) ),
		'graduates' => $people,
	);
}

/**
 * The program figures of the stats page, from the WPCredits Program Manager's filter
 * `wpcpm_program_stats`. The function and its filter keep the name they had when WPCredits-Tracker
 * gave these figures.
 *
 * Only the figures this plugin prints, each present only when the site holds a usable value, so a
 * page that shows Graduate Stats beside the stats page's figures shows one number for one thing.
 * When the site gives no figures (the plugin is off, the site does not keep the record, or the
 * record could not be read: `source` is not `record`) the function returns early with none, and
 * the filter si_tracker_figures is not applied.
 *
 * @return array {
 *     @type int $graduates           Graduates to date.
 *     @type int $first_contributions First contributions made.
 *     @type int $teams               WordPress teams contributed to.
 *     @type int $keep_pct            Percent of graduates who plan to keep contributing.
 * }
 */
function si_tracker_figures() {
	$site = apply_filters( 'wpcpm_program_stats', null );
	if ( ! is_array( $site ) || ! isset( $site['source'] ) || 'record' !== $site['source'] ) {
		return array();
	}

	$produce  = isset( $site['produce'] ) && is_array( $site['produce'] ) ? $site['produce'] : array();
	$outcomes = isset( $site['outcomes'] ) && is_array( $site['outcomes'] ) ? $site['outcomes'] : array();
	$found    = array(
		'graduates'           => $outcomes['graduates'] ?? null,
		'first_contributions' => $produce['first_contributions'] ?? null,
		'teams'               => $produce['teams'] ?? null,
		'keep_pct'            => $outcomes['keep_pct'] ?? null,
	);

	$out = array();
	foreach ( $found as $key => $value ) {
		// A share of zero is a figure; a count of zero is not.
		if ( is_numeric( $value ) && ( 'keep_pct' === $key || $value > 0 ) ) {
			$out[ $key ] = (int) $value;
		}
	}

	return apply_filters( 'si_tracker_figures', $out );
}
