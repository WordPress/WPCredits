<?php
/**
 * The tracks an institution offers.
 *
 * An institution's representative ticks the tracks it offers, and an Administrator can (1.123.165; before it, an
 * Administrator alone). The registration form asks every student for a track. Once the school itself has answered, it
 * is one of the school's own, also when it ticked only one. Until then it is one of the school's own when two or more
 * of them can be joined, and any track a new student can join otherwise, since a school with one ticked may well offer
 * more. A track for ticked schools only (`WPCPM_Track_Choice`) is not among those where it is not ticked. The list
 * is kept on the site, in the institution's record (`WPCPM_Institution_Record`), by each track's Airtable
 * status, the key that stays when a track's name is edited. It is never written to Airtable.
 *
 * - **What the site runs.** `WPCPM_Program::labels()` (status => name, in the Track Builder's order).
 *   `runnable()` reads the stored list through it, so a track unpublished since is left out.
 * - **What a save keeps is what is ticked on the page.** A track unpublished since stays in the stored list until the
 *   school answers or an Administrator changes a tick, and is on the list again when it is published before that. Either
 *   save takes it off, whoever ticked it, since the page had no box for it.
 * - **A change is audited.** One history row, as a correction of any other detail
 *   (`WPCPM_Institution_Details::write()`), under the ground it was made on; an unchanged list writes nothing.
 * - **The school's answer.** A list saved by a representative is the school's answer to what it offers, one that changes
 *   nothing too. Beside the list the record keeps who set it last, on which day, and that the school has answered
 *   (`said()`), which a later change by an Administrator does not take back. No account is kept there: the person is in
 *   the history.
 *
 * This class decides nothing about who may change the list: the caller asks `WPCPM_Institution_Policy`.
 *
 * @package WPCredits_Program_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list of tracks an institution offers, and its audit.
 */
class WPCPM_Institution_Tracks {

	/**
	 * The details card's Tracks offered form: the admin-post action, and its nonce's name before the record.
	 */
	const ACTION_SAVE = 'wpcpm_institution_tracks_save';

	/**
	 * The posted list of statuses the form's checkboxes send.
	 */
	const FIELD = 'wpcpm_tracks_offered';

	/**
	 * The id of the outcome line, where a save lands: the line is in view and keeps the focus the script gives it.
	 */
	const OUTCOME_ID = 'wpcpm-details-tracks-outcome';

	/**
	 * The value of a posted status: one line of printable characters.
	 */
	const POSTED_VALUE = '/\A[^\x00-\x1F\x7F]{1,100}\z/u';

	/**
	 * The key in the institution's record: a list of Airtable statuses.
	 */
	const RECORD_KEY = 'tracks_offered';

	/**
	 * The key beside it: who set the list last (`by`, `BY_SCHOOL` or `BY_ADMINISTRATOR`), on which day (`on`, `Y-m-d`),
	 * and whether the school has answered (`answered`). None for a list set before 1.123.165.
	 */
	const SAID_KEY = 'tracks_said';

	/**
	 * The school set the list: a save on the member ground.
	 */
	const BY_SCHOOL = 'school';

	/**
	 * An Administrator set the list.
	 */
	const BY_ADMINISTRATOR = 'administrator';

	/**
	 * What `standings()` says of an institution with no track ticked that the site runs.
	 */
	const NONE_TICKED = 'none';

	/**
	 * The posted value that says which list the page showed (`drawn()`).
	 */
	const FIELD_DRAWN = 'wpcpm_tracks_drawn';

	/**
	 * The audit row's kind.
	 */
	const LOG_SAVED = 'tracks_saved';

	/**
	 * The posted value of "Not sure yet".
	 */
	const NOT_SURE = 'not-sure';

	/**
	 * The text written to Airtable for "Not sure yet", untranslated.
	 */
	const NOT_SURE_TEXT = 'Not sure yet';

	/**
	 * The statuses kept for an institution, in the order kept.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return string[] The statuses; an empty list for none, and for an ID that is not a record ID.
	 */
	public static function stored( $record_id ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return array();
		}

		$answers = WPCPM_Institution_Record::get( $record_id );
		$held    = isset( $answers[ self::RECORD_KEY ] ) && is_array( $answers[ self::RECORD_KEY ] ) ? $answers[ self::RECORD_KEY ] : array();
		$out     = array();

		foreach ( $held as $status ) {
			if ( is_string( $status ) && '' !== $status && ! in_array( $status, $out, true ) ) {
				$out[] = $status;
			}
		}

		return $out;
	}

	/**
	 * Who set an institution's list last, and whether the school has answered.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return array{by: string, on: string, answered: bool} `by` is `BY_SCHOOL`, `BY_ADMINISTRATOR`, or '' where the
	 *               record does not say: a list from before 1.123.165, or none. `on` is a `Y-m-d` day, or ''.
	 */
	public static function said( $record_id ) {
		return self::said_in( WPCPM_Mentors_Sync::is_record_id( $record_id ) ? WPCPM_Institution_Record::get( $record_id ) : array() );
	}

	/**
	 * `said()` in an institution's answers, for a caller that has them.
	 *
	 * @param array $answers The institution's answers, as `WPCPM_Institution_Record` gives them.
	 * @return array{by: string, on: string, answered: bool}
	 */
	private static function said_in( array $answers ) {
		$held = isset( $answers[ self::SAID_KEY ] ) && is_array( $answers[ self::SAID_KEY ] ) ? $answers[ self::SAID_KEY ] : array();
		$by   = isset( $held['by'] ) && in_array( $held['by'], array( self::BY_SCHOOL, self::BY_ADMINISTRATOR ), true ) ? $held['by'] : '';

		return array(
			'by'       => $by,
			'on'       => '' !== $by && isset( $held['on'] ) && is_string( $held['on'] ) ? $held['on'] : '',
			'answered' => ! empty( $held['answered'] ),
		);
	}

	/**
	 * Who set the list an institution has now, and on which day. A list from before 1.123.165 was set by an Administrator,
	 * the only one who could; its day is that of the newest `LOG_SAVED` row of the institution's history when the row holds
	 * this very list, and otherwise none is known. That history is read for such a list alone, so this is for a page of
	 * one institution.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return array{by: string, on: string} `by` is `BY_SCHOOL`, `BY_ADMINISTRATOR`, or '' for a list nobody ever set; `on`
	 *               is a `Y-m-d` day, or '' for one not known.
	 */
	public static function set_by( $record_id ) {
		$said = self::said( $record_id );

		if ( '' !== $said['by'] ) {
			return array(
				'by' => $said['by'],
				'on' => $said['on'],
			);
		}

		$stored = self::stored( $record_id );
		$day    = '';

		foreach ( WPCPM_Mentors_Sync::is_record_id( $record_id ) ? WPCPM_Institution_Audit::entries_for( $record_id, 0 ) : array() as $entry ) {
			if ( self::LOG_SAVED !== $entry['kind'] ) {
				continue;
			}

			// Newest first, so this is the last save the history holds.
			if ( isset( $entry['data']['statuses'] ) && $entry['data']['statuses'] === $stored ) {
				$day = wp_date( 'Y-m-d', (int) $entry['time'] );
			}

			break;
		}

		return array(
			'by' => array() !== $stored || '' !== $day ? self::BY_ADMINISTRATOR : '',
			'on' => $day,
		);
	}

	/**
	 * `set_by()` in words, for the line under the list. It names no account: the names are in the institution's history,
	 * which Administrators alone read.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @param bool   $checker   Whether the reader is an Administrator.
	 * @return string Not escaped; '' for a list nobody ever set.
	 */
	private static function set_by_sentence( $record_id, $checker ) {
		$set = self::set_by( $record_id );
		$day = WPCPM_Dates::day( $set['on'] );

		if ( '' === $set['by'] ) {
			return '';
		}

		if ( self::BY_SCHOOL === $set['by'] ) {
			if ( '' === $day ) {
				return $checker ? __( 'The school set this list.', 'wpcredits-program-manager' ) : __( 'Your institution set this list.', 'wpcredits-program-manager' );
			}

			/* translators: %s: a day. */
			return sprintf( $checker ? __( 'The school set this list on %s.', 'wpcredits-program-manager' ) : __( 'Your institution set this list on %s.', 'wpcredits-program-manager' ), $day );
		}

		if ( '' === $day ) {
			return __( 'An Administrator set this list.', 'wpcredits-program-manager' );
		}

		return sprintf(
			array() === self::stored( $record_id )
				/* translators: %s: a day. */
				? __( 'An Administrator cleared this list on %s.', 'wpcredits-program-manager' )
				/* translators: %s: a day. */
				: __( 'An Administrator set this list on %s.', 'wpcredits-program-manager' ),
			$day
		);
	}

	/**
	 * The tracks on an institution's list that the site does not run now, which a page has no box for.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return string[] Their statuses, in the order kept.
	 */
	public static function off_site( $record_id ) {
		return array_values( array_diff( self::stored( $record_id ), array_map( 'strval', array_keys( WPCPM_Program::labels() ) ) ) );
	}

	/**
	 * What is said of the tracks a save took off the list with no box unticked (`off_site()`), on the page and in the
	 * history. By the name the Track Builder keeps for each, a published track being never deleted, and never by its key.
	 *
	 * @param string[] $statuses The statuses taken off.
	 * @return string Not escaped; '' for none.
	 */
	public static function left_out_sentence( array $statuses ) {
		if ( array() === $statuses ) {
			return '';
		}

		$named = array();

		foreach ( class_exists( 'WPCPM_Track_Store' ) ? WPCPM_Track_Store::all_ids() : array() as $post_id ) {
			$track = WPCPM_Track_Store::get( $post_id );

			if ( is_array( $track ) && ! empty( $track['status'] ) && ! empty( $track['label'] ) ) {
				$named[ (string) $track['status'] ] = (string) $track['label'];
			}
		}

		$names = array();

		foreach ( $statuses as $status ) {
			$names[] = isset( $named[ $status ] ) ? $named[ $status ] : __( 'A track with no name on record', 'wpcredits-program-manager' );
		}

		return sprintf(
			/* translators: %s: the name of a track, or of several, comma-separated. */
			_n( '%s was off the site, so it is no longer on the list.', '%s were off the site, so they are no longer on the list.', count( $names ), 'wpcredits-program-manager' ),
			implode( ', ', $names )
		);
	}

	/**
	 * Whether a list holds tracks and the site runs none of them any more. Not while the site runs no track at all.
	 *
	 * @param array                 $answers The institution's answers, as `WPCPM_Institution_Record` gives them.
	 * @param array<string, string> $labels  `WPCPM_Program::labels()`.
	 * @return bool
	 */
	private static function none_left( array $answers, array $labels ) {
		return array() !== $labels && ! empty( $answers[ self::RECORD_KEY ] ) && array() === self::runnable_in( $answers, $labels );
	}

	/**
	 * What the school's Overview says until the school has answered: with no track ticked that the site runs, that it has
	 * not said which it offers; with tracks an Administrator ticked, that it should check them. Once it has answered,
	 * nothing, whatever an Administrator does to the list after it; nor while the site runs no track to tick. A school
	 * that has answered is asked again when the site runs none of the tracks on its list any more (`none_left()`).
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @param bool   $checker   Whether the reader is an Administrator, who reads the same fact about the school.
	 * @return array<string, string> `title`, `why` and `action` (the link's words), not escaped; empty for nothing to say.
	 */
	public static function waiting( $record_id, $checker ) {
		$labels  = WPCPM_Program::labels();
		$answers = WPCPM_Mentors_Sync::is_record_id( $record_id ) ? WPCPM_Institution_Record::get( $record_id ) : null;

		if ( null === $answers || array() === $labels ) {
			return array();
		}

		if ( self::said_in( $answers )['answered'] ) {
			if ( ! self::none_left( $answers, $labels ) ) {
				return array();
			}

			return $checker ? array(
				'title'  => __( 'The school has to say again which tracks it offers', 'wpcredits-program-manager' ),
				'why'    => __( 'No track on its list is on the site now, so students who register for it see every track that is open to all schools.', 'wpcredits-program-manager' ),
				'action' => __( 'Open the tracks', 'wpcredits-program-manager' ),
			) : array(
				'title'  => __( 'Say again which tracks your institution offers', 'wpcredits-program-manager' ),
				'why'    => __( 'No track on its list is on the site now. Until it has a new list, students who register for it see every track that is open to all schools.', 'wpcredits-program-manager' ),
				'action' => __( 'Tick the tracks', 'wpcredits-program-manager' ),
			);
		}

		$offered = self::runnable_in( $answers, $labels );

		if ( array() === $offered ) {
			return $checker ? array(
				'title'  => __( 'The school has not said which tracks it offers', 'wpcredits-program-manager' ),
				'why'    => __( 'None is ticked, so students who register for it see every track that is open to all schools.', 'wpcredits-program-manager' ),
				'action' => __( 'Open the tracks', 'wpcredits-program-manager' ),
			) : array(
				'title'  => __( 'Your institution has not said which tracks it offers', 'wpcredits-program-manager' ),
				'why'    => __( 'Until it does, students who register for it see every track that is open to all schools.', 'wpcredits-program-manager' ),
				'action' => __( 'Tick the tracks', 'wpcredits-program-manager' ),
			);
		}

		$names = implode( ', ', $offered );

		return $checker ? array(
			'title'  => __( 'The school has not checked the tracks it offers', 'wpcredits-program-manager' ),
			/* translators: %s: the names of the tracks ticked for the school, comma-separated. */
			'why'    => sprintf( __( 'An Administrator ticked them: %s.', 'wpcredits-program-manager' ), $names ),
			'action' => __( 'Open the tracks', 'wpcredits-program-manager' ),
		) : array(
			'title'  => __( 'Check the tracks your institution offers', 'wpcredits-program-manager' ),
			/* translators: %s: the names of the tracks ticked for the school, comma-separated. */
			'why'    => sprintf( __( 'An Administrator ticked them: %s. Correct the list if you need to, then save it.', 'wpcredits-program-manager' ), $names ),
			'action' => __( 'Check the tracks', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * What says which list a page shows, posted back by its form, in two halves.
	 *
	 * The second is what the page shows: the kept statuses the site runs, who set the list, and whether the school has
	 * answered. `save()` changes nothing when that is not the list of that moment. It differs when a kept track is
	 * published again while the page is open: the page had no box for it, so its post would lose the tick. It differs when
	 * a school answers with the very list the page shows: what a tick does is another thing from then on (`choices()`), and
	 * the page still said the old one. The statuses are sorted, so another order in the Track Builder is no difference, and
	 * neither is a track off the site that a save took off the list: no page showed it.
	 *
	 * The first is the list as it is kept. With it `save()` tells a track that went off the site since from a list
	 * somebody changed.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return string
	 */
	public static function drawn( $record_id ) {
		$said = self::said( $record_id );
		$who  = "\n\n" . $said['by'] . "\n\n" . ( $said['answered'] ? 'answered' : '' );
		$runs = array_map( 'strval', array_keys( self::runnable( $record_id ) ) );

		sort( $runs );

		return md5( implode( "\n", self::stored( $record_id ) ) . $who ) . '-' . md5( implode( "\n", $runs ) . $who );
	}

	/**
	 * The stored tracks the site runs today, by name.
	 *
	 * @param string $record_id The institution's Airtable record ID.
	 * @return array<string, string> Status => name, in `WPCPM_Program::labels()` order.
	 */
	public static function runnable( $record_id ) {
		$stored = self::stored( $record_id );
		$out    = array();

		foreach ( WPCPM_Program::labels() as $status => $name ) {
			if ( in_array( (string) $status, $stored, true ) ) {
				$out[ $status ] = $name;
			}
		}

		return $out;
	}

	/**
	 * The tracks the site runs for each of many institutions, from one read of their records.
	 *
	 * @param string[] $record_ids The institutions' Airtable record IDs.
	 * @return array<string, array<string, string>> Record ID => `runnable()`'s list, for each
	 *                                               institution with at least one; in `labels()` order.
	 */
	public static function runnable_among( array $record_ids ) {
		$labels = WPCPM_Program::labels();
		$out    = array();

		foreach ( WPCPM_Institution_Record::answers_for( $record_ids ) as $record_id => $answers ) {
			$list = self::runnable_in( $answers, $labels );

			if ( ! empty( $list ) ) {
				$out[ $record_id ] = $list;
			}
		}

		return $out;
	}

	/**
	 * The institutions whose newest `LOG_SAVED` row in the history says that the list was cleared, from one read of the
	 * history. For a list cleared before 1.123.165, of which the record keeps no trace: `set_by()` reads the same row.
	 *
	 * @return array<string, bool> Record ID => true.
	 */
	private static function cleared() {
		$newest = array();

		foreach ( WPCPM_Institution_Audit::institution_entries( self::LOG_SAVED, 0 ) as $entry ) {
			if ( self::LOG_SAVED === $entry['kind'] && ! isset( $newest[ $entry['institution'] ] ) ) {
				$newest[ $entry['institution'] ] = isset( $entry['data']['statuses'] ) && array() === $entry['data']['statuses'];
			}
		}

		return array_filter( $newest );
	}

	/**
	 * What is said of the tracks of many institutions, from one read of their records: for the list where Administrators
	 * look for the schools that still have to answer, and its file. The history is read too, once, when a school has no
	 * list and its record names nobody (`cleared()`).
	 *
	 * @param string[] $record_ids The institutions' Airtable record IDs.
	 * @return array<string, array{says: string, tracks: array<string, string>, who: string}> Record ID => `says`, a key of
	 *               `standing_words()`; `tracks`, `runnable()`'s list; `who`, who set the list last, in words, '' for a
	 *               list nobody ever set. Each institution asked for has one, an ID that is no record ID none.
	 */
	public static function standings( array $record_ids ) {
		$ids    = array_values( array_filter( array_map( 'strval', $record_ids ), array( 'WPCPM_Mentors_Sync', 'is_record_id' ) ) );
		$labels = WPCPM_Program::labels();
		$held   = WPCPM_Institution_Record::answers_for( $ids );
		$out    = array();
		$clear  = null;

		foreach ( $ids as $record_id ) {
			$answers = isset( $held[ $record_id ] ) ? $held[ $record_id ] : array();
			$said    = self::said_in( $answers );
			$tracks  = self::runnable_in( $answers, $labels );
			$who     = '';
			$nobody  = '' === $said['by'] && empty( $answers[ self::RECORD_KEY ] );

			if ( $nobody && null === $clear ) {
				$clear = self::cleared();
			}

			if ( self::BY_SCHOOL === $said['by'] ) {
				$who = __( 'The school', 'wpcredits-program-manager' );
			} elseif ( $said['answered'] ) {
				$who = __( 'An Administrator, after the school answered', 'wpcredits-program-manager' );
			} elseif ( ! $nobody || isset( $clear[ $record_id ] ) ) {
				// A list from before 1.123.165 names nobody: only an Administrator could set or clear one then.
				$who = __( 'An Administrator', 'wpcredits-program-manager' );
			}

			if ( array() === $tracks ) {
				$says = self::NONE_TICKED;
			} else {
				$says = $said['answered'] ? self::BY_SCHOOL : self::BY_ADMINISTRATOR;
			}

			$out[ $record_id ] = array(
				'says'   => $says,
				'tracks' => $tracks,
				'who'    => $who,
			);
		}

		return $out;
	}

	/**
	 * What `standings()` can say of a school, in words: none ticked that the site runs; ticked, and the school has not
	 * answered; ticked, and it has, also when an Administrator corrected the list after it.
	 *
	 * @return array<string, string> What is said => its words, not escaped.
	 */
	public static function standing_words() {
		return array(
			self::NONE_TICKED      => __( 'None ticked', 'wpcredits-program-manager' ),
			self::BY_ADMINISTRATOR => __( 'Ticked by an Administrator', 'wpcredits-program-manager' ),
			self::BY_SCHOOL        => __( 'The school has answered', 'wpcredits-program-manager' ),
		);
	}

	/**
	 * The tracks the site runs in an institution's answers, for a caller that has them.
	 *
	 * @param array                 $answers The institution's answers, as `WPCPM_Institution_Record` gives them.
	 * @param array<string, string> $labels  `WPCPM_Program::labels()`.
	 * @return array<string, string> Status => name, in the order of `$labels`.
	 */
	private static function runnable_in( array $answers, array $labels ) {
		$held = isset( $answers[ self::RECORD_KEY ] ) && is_array( $answers[ self::RECORD_KEY ] ) ? $answers[ self::RECORD_KEY ] : array();
		$list = array();

		foreach ( $labels as $status => $name ) {
			if ( in_array( (string) $status, $held, true ) ) {
				$list[ $status ] = $name;
			}
		}

		return $list;
	}

	/**
	 * Every track a new student can join: the list **Enroll students** offers a school, so that the
	 * registration form and the school's own form agree.
	 *
	 * @return array<string, string> Status => name, in `WPCPM_Program::labels()` order.
	 */
	public static function joinable() {
		return WPCPM_Institutions::offered_programs();
	}

	/**
	 * The institutions whose students choose among other tracks than the rest (`choices( '' )`), of many, from
	 * one read of their records: those that have answered with a track a new student can join, those with two or more
	 * ticked that one can join, and those whose one ticked track is for ticked schools only.
	 *
	 * @param string[] $record_ids The institutions' Airtable record IDs.
	 * @return array<string, array<string, string>> Record ID => `choices()`'s list, in `labels()` order.
	 */
	public static function own_lists( array $record_ids ) {
		$joinable = self::joinable();
		$only     = WPCPM_Track_Choice::ticked_only();
		$labels   = WPCPM_Program::labels();
		$rest     = self::among( array(), false, $joinable, $only );
		$out      = array();

		foreach ( WPCPM_Institution_Record::answers_for( $record_ids ) as $record_id => $answers ) {
			$list = self::among( self::runnable_in( $answers, $labels ), self::said_in( $answers )['answered'], $joinable, $only );

			if ( $list !== $rest ) {
				$out[ (string) $record_id ] = $list;
			}
		}

		return $out;
	}

	/**
	 * The tracks a student who registers at this institution chooses from. Once the school itself has answered its list is
	 * complete, one track included. Until then its list may be a guess: its own when two or more are ticked, otherwise
	 * every track that is for every school, and its one ticked track. The second holds as well for a list that has no
	 * track a new student can join, so that a student always has one to choose.
	 *
	 * @param string $record_id The institution's Airtable record ID, or '' for none picked yet.
	 * @return array<string, string> Status => name, in `labels()` order; empty when the site runs no track.
	 */
	public static function choices( $record_id ) {
		return self::among( self::runnable( $record_id ), self::said( $record_id )['answered'], self::joinable(), WPCPM_Track_Choice::ticked_only() );
	}

	/**
	 * `choices()` for an institution's ticked tracks.
	 *
	 * @param array<string, string> $runnable Its ticked tracks that the site runs, status => name.
	 * @param bool                  $answered Whether the school itself has answered (`said()`).
	 * @param array<string, string> $joinable `joinable()`.
	 * @param array<string, true>   $only     `WPCPM_Track_Choice::ticked_only()`.
	 * @return array<string, string>
	 */
	private static function among( array $runnable, bool $answered, array $joinable, array $only ) {
		$own = array_intersect_key( $runnable, $joinable );

		return count( $own ) >= ( $answered ? 1 : 2 ) ? $own : array_diff_key( $joinable, array_diff_key( $only, $own ) );
	}

	/**
	 * The text to write for a posted track.
	 *
	 * @param string $record_id The institution's Airtable record ID, or '' for none picked yet.
	 * @param mixed  $posted    The posted value: a status, or `NOT_SURE`.
	 * @return string|null The track's name for a status of the institution's `choices()`,
	 *                     `NOT_SURE_TEXT` for `NOT_SURE`, and null for anything else.
	 */
	public static function answer_text( $record_id, $posted ) {
		if ( ! is_string( $posted ) || '' === $posted ) {
			return null;
		}

		if ( self::NOT_SURE === $posted ) {
			return self::NOT_SURE_TEXT;
		}

		$choices = self::choices( $record_id );

		return isset( $choices[ $posted ] ) ? (string) $choices[ $posted ] : null;
	}

	/**
	 * Keep a new list of tracks for an institution, and say so in its history.
	 *
	 * The list kept is what is ticked on the page: the posted statuses the site runs, in `WPCPM_Program::labels()` order,
	 * and nothing else. A stored track the site does not run has no box, so the save takes it off the list, and it is not
	 * ticked when it is published again. The history says so.
	 *
	 * An Administrator's save that ticks and unticks nothing writes nothing: the list stays as it is kept, in its order,
	 * such a track included. One unticked on a page from before it went off the site is a change all the same.
	 *
	 * A save on the member ground is the school's answer (`said()`). It needs a track the site runs, since a school that
	 * offers none has nothing to say, and it counts when it changes no track too: the first one is kept and is in the
	 * history. A post of the list that is kept already is never refused for an old page, since it overwrites nothing;
	 * one with a track ticked that has gone off the site since is, with words of its own.
	 *
	 * @param string      $record_id The institution's Airtable record ID.
	 * @param array       $statuses  The posted statuses.
	 * @param int         $actor     The user who made the change.
	 * @param string      $ground    The ground the policy allowed it on: `GROUND_MEMBER` for the school's own save.
	 * @param string|null $drawn     The list the page showed (`drawn()`), as posted; null for a caller with no page.
	 * @return bool|WP_Error True when the list changed, false when nothing changed (or the ID is not a
	 *                       record ID); an error, with nothing kept, for a school's save with no track ticked, for a
	 *                       page's save with a track ticked that the site does not run any more, for a list changed, or
	 *                       confirmed by the school, after the page was drawn, and when the record could not be kept.
	 */
	public static function save( $record_id, array $statuses, $actor, $ground = WPCPM_Institution_Policy::GROUND_MANAGER, $drawn = null ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return false;
		}

		$school = WPCPM_Institution_Policy::GROUND_MEMBER === $ground;
		$labels = WPCPM_Program::labels();
		$posted = array_map( 'strval', $statuses );
		$ticked = array();

		foreach ( $labels as $status => $name ) {
			if ( in_array( (string) $status, $posted, true ) ) {
				$ticked[] = (string) $status;
			}
		}

		// Ticked on a page that still had a box for it. Saving the rest would drop it without a word.
		if ( null !== $drawn && array() !== array_diff( $posted, array_map( 'strval', array_keys( $labels ) ) ) ) {
			return new WP_Error( 'wpcpm_tracks_off_site', __( 'Nothing was saved, because a track you ticked is no longer on the site. The tracks are shown here as they are now. Check them and save again.', 'wpcredits-program-manager' ) );
		}

		if ( $school && array() === $ticked ) {
			return new WP_Error( 'wpcpm_tracks_none', self::none_ticked() );
		}

		$before = self::stored( $record_id );
		$said   = self::said( $record_id );
		$gone   = self::off_site( $record_id );

		// The tracks the page has boxes for, both in the site's order: whether one was ticked or unticked, not the order kept.
		$changed = array_map( 'strval', array_keys( self::runnable( $record_id ) ) ) !== $ticked;
		$now     = null !== $drawn ? self::drawn( $record_id ) : '';
		$old     = null !== $drawn && strrchr( $now, '-' ) !== strrchr( $drawn, '-' );

		// An Administrator's page from before a track of the list went off the site had a box for it, and it was unticked:
		// ticked, the save is refused above. That is a change, and one this page may make while the list is as it showed it.
		if ( $old && ! $changed && ! $school && array() !== $gone ) {
			$changed = true;
			$old     = strtok( $now, '-' ) !== strtok( $drawn, '-' );
		}

		if ( $changed && $old ) {
			return new WP_Error( 'wpcpm_tracks_changed', __( 'Nothing was saved, because this list was changed or confirmed, or the tracks on the site changed, after you opened the page. It is shown here as it is now. Check it and save again.', 'wpcredits-program-manager' ) );
		}

		// The school's answer is what it ticked, so a track the site does not run is no part of it, whoever ticked it before.
		if ( $school && array() !== $gone ) {
			$changed = true;
		}

		// Unchanged, it is still something to keep when the school says it for the first time, or after an Administrator.
		if ( ! $changed && ( ! $school || self::BY_SCHOOL === $said['by'] ) ) {
			return false;
		}

		$new  = $changed ? $ticked : $before;
		$kept = WPCPM_Institution_Record::set(
			$record_id,
			array(
				self::RECORD_KEY => $new,
				self::SAID_KEY   => array(
					'by'       => $school ? self::BY_SCHOOL : self::BY_ADMINISTRATOR,
					'on'       => wp_date( 'Y-m-d' ),
					'answered' => $school || $said['answered'],
				),
			)
		);

		// The record answers false for a write that changes nothing too, which this one never is: the list has changed, or
		// who set it has.
		if ( ! $kept ) {
			return new WP_Error( 'wpcpm_tracks_record', __( 'The tracks could not be kept on the site, so nothing was saved. Try again in a while.', 'wpcredits-program-manager' ) );
		}

		$names = array();

		foreach ( $new as $status ) {
			$names[] = (string) $labels[ $status ];
		}

		if ( empty( $names ) ) {
			$message = __( 'Tracks offered were cleared.', 'wpcredits-program-manager' );
		} else {
			$message = sprintf(
				$changed
					/* translators: %s: the names of the tracks the institution offers, comma-separated. */
					? __( 'Tracks offered were set: %s.', 'wpcredits-program-manager' )
					/* translators: %s: the names of the tracks the institution offers, comma-separated. */
					: __( 'The institution kept the tracks offered as they were: %s.', 'wpcredits-program-manager' ),
				implode( ', ', $names )
			);
		}

		if ( array() !== $gone ) {
			$message .= ' ' . self::left_out_sentence( $gone );
		}

		WPCPM_Institution_Audit::record(
			array(
				'kind'        => self::LOG_SAVED,
				'institution' => $record_id,
				'subject'     => $record_id,
				'actor'       => (int) $actor,
				'ground'      => $ground,
				'evidence'    => WPCPM_Institution_Audit::EVIDENCE_INDEX,
				'message'     => $message,
				'data'        => array( 'statuses' => $new ),
			)
		);

		return $changed;
	}

	/**
	 * What a representative who ticked no track is told, with the program's contact address for a school that does not
	 * know yet.
	 *
	 * @return string Not escaped.
	 */
	private static function none_ticked() {
		$contact = trim( (string) WPCPM_Settings::get_value( 'mail_contact', '' ) );

		return sprintf(
			/* translators: %s: the program's contact email address. */
			__( 'Nothing was saved, because no track is ticked. Tick at least one. If you do not know yet which tracks your institution offers, write to %s.', 'wpcredits-program-manager' ),
			'' !== $contact ? $contact : WPCPM_Student_Registration_Form::CONTACT
		);
	}

	/**
	 * Draw the Tracks offered section of the details card.
	 *
	 * Everybody who reads the card reads the names of the tracks the institution offers that the site
	 * runs. A representative and an Administrator are also drawn the form: one checkbox for each
	 * track the site runs. A tutor reads the list alone.
	 *
	 * @param string     $record_id The institution's Airtable record ID.
	 * @param string     $ground    The ground the reader reads the card on: `GROUND_MANAGER`, `GROUND_MEMBER` or
	 *                              `GROUND_TUTOR`.
	 * @param array|null $message   The outcome of the last post as type and text, or null.
	 */
	public static function render( $record_id, $ground, $message = null ) {
		$record = trim( (string) $record_id );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			return;
		}

		// Drawn with the shared parts, as the card that draws this section is (Stage B, Task 19).
		self::render_parts( $record, $ground, $message );
	}

	/**
	 * Whether a reader is drawn the form: an Administrator, and a representative while the site runs a track to tick.
	 *
	 * @param string $ground The ground the reader reads the card on.
	 * @return bool
	 */
	private static function offers_form( $ground ) {
		return WPCPM_Institution_Policy::GROUND_MANAGER === $ground
			|| ( WPCPM_Institution_Policy::GROUND_MEMBER === $ground && array() !== WPCPM_Program::labels() );
	}

	/**
	 * The hint over the tracks' boxes: what a tick does, as `choices()` has it. An Administrator reads the rule that holds
	 * for this school now; a representative the one that holds once they save, which is the school's answer.
	 *
	 * @param bool $checker  Whether the reader is an Administrator.
	 * @param bool $answered Whether the school itself has answered.
	 * @return string Not escaped.
	 */
	private static function form_hint( $checker, $answered ) {
		if ( ! $checker ) {
			return __( 'Tick every track your institution offers. Students who register for your institution then choose among the ticked tracks only, or say that they are not sure yet.', 'wpcredits-program-manager' );
		}

		return $answered
			? __( 'The school has said which tracks it offers, so students who register choose among the ticked ones only, or say that they are not sure yet. With none ticked, they see every track that is open to all schools.', 'wpcredits-program-manager' )
			: __( 'With two or more ticked, students who register choose among those only. With one or none, they see every track that is open to all schools, and the ticked one. Once the school itself saves its tracks, its students see only those.', 'wpcredits-program-manager' );
	}

	/**
	 * The hidden fields the form posts after its nonce: its action, the institution and the list the page shows.
	 *
	 * @param string $record The institution's record ID.
	 * @return array<string, string>
	 */
	private static function form_fields( $record ) {
		return array(
			'action'          => self::ACTION_SAVE,
			'record'          => (string) $record,
			self::FIELD_DRAWN => self::drawn( $record ),
		);
	}

	/**
	 * Tracks offered on the shared parts (design 6.4): an in-card heading and a list of the tracks offered that the site
	 * runs, or the one muted line for none, which says so when the site runs none of the list's tracks any more; under it a
	 * muted line that says who set the list and when (`set_by_sentence()`); the outcome of the last post under the heading,
	 * where its way back lands (its id on a wrapper, since the shell's message takes none); a representative and an Administrator have the
	 * inner fold Change the tracks, a choice group of every track the site runs with its hint, and one primary. The fold
	 * stands open for a representative until the school has answered, and when it is asked again (`waiting()`), since the
	 * Overview sends them to it. For an Administrator a track for ticked schools only says so under its name until the
	 * school has answered, when every track is shown only where ticked.
	 *
	 * @param string     $record  The institution's record ID.
	 * @param string     $ground  The ground the reader reads the card on.
	 * @param array|null $message The outcome of the last post as type and text, or null.
	 */
	private static function render_parts( $record, $ground, $message ) {
		$checker = WPCPM_Institution_Policy::GROUND_MANAGER === $ground;
		$form    = self::offers_form( $ground );

		echo WPCPM_UI::heading( __( 'Tracks offered', 'wpcredits-program-manager' ), 'h4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.

		// The outcome under the heading, where its way back lands; a refusal in the open fold, directly over the form it
		// refused, its way back landing there with it (Gate B round 2, F2).
		$outcome = is_array( $message ) ? sprintf( '<div id="%1$s">%2$s</div>', esc_attr( self::OUTCOME_ID ), WPCPM_Dashboard_Card::message( $message[0], $message[1], 'wpcpm-details__message' ) ) : '';
		$refusal = $form && is_array( $message ) && 'error' === $message[0];

		if ( ! $refusal ) {
			echo $outcome; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WPCPM_Dashboard_Card::message() escapes what it prints.
		}

		$offered = self::runnable( $record );
		$gone    = self::none_left( WPCPM_Institution_Record::get( $record ), WPCPM_Program::labels() );

		if ( array() === $offered ) {
			echo WPCPM_UI::list_empty( $gone ? __( 'No track on this list is on the site now, so students who register see every track that is open to all schools.', 'wpcredits-program-manager' ) : __( 'None listed yet.', 'wpcredits-program-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
		} else {
			$list = WPCPM_UI::list_open();

			foreach ( $offered as $name ) {
				$list .= WPCPM_UI::row( array( 'name' => (string) $name ) );
			}

			echo $list . WPCPM_UI::list_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
		}

		$set_by = self::set_by_sentence( $record, $checker );

		if ( '' !== $set_by ) {
			echo WPCPM_UI::intro( $set_by, 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part.
		}

		if ( ! $form ) {
			return;
		}

		$answered = self::said( $record )['answered'];
		$options  = array();
		$only     = $checker && ! $answered ? WPCPM_Track_Choice::ticked_only() : array();

		foreach ( WPCPM_Program::labels() as $status => $name ) {
			$options[ (string) $status ] = ! isset( $only[ $status ] ) ? (string) $name : array(
				'label' => (string) $name,
				'hint'  => __( 'only shown to students where ticked', 'wpcredits-program-manager' ),
			);
		}

		$fold = WPCPM_UI::inner_open(
			array(
				'title' => __( 'Change the tracks', 'wpcredits-program-manager' ),
				'open'  => is_array( $message ) || ( ! $checker && ( ! $answered || $gone ) ),
				'id'    => 'wpcpm-details-tracks',
			)
		);

		echo $fold . ( $refusal ? $outcome : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts and in WPCPM_Dashboard_Card::message().
		printf(
			'<form method="post" action="%1$s" novalidate data-wpcpm-once data-wpcpm-busy="%2$s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Saving', 'wpcredits-program-manager' )
		);
		echo WPCPM_UI::nonce( self::ACTION_SAVE . '_' . $record ) . WPCPM_Institution_Details_Card::hidden_html( self::form_fields( $record ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the part and in hidden_html().

		$group  = WPCPM_UI::choices(
			array(
				'id'      => 'wpcpm-details-tracks-offered',
				'legend'  => __( 'Tracks offered', 'wpcredits-program-manager' ),
				'name'    => self::FIELD . '[]',
				'type'    => 'checkbox',
				'options' => $options,
				'checked' => array_map(
					static function ( $status ) {
						return (string) $status;
					},
					array_keys( $offered )
				),
				'hint'    => self::form_hint( $checker, $answered ),
			)
		);
		$button = WPCPM_UI::button(
			array(
				'label' => __( 'Save tracks', 'wpcredits-program-manager' ),
				'side'  => 'front',
			)
		);

		echo $group . WPCPM_UI::actions( array( $button ) ) . '</form>' . WPCPM_UI::inner_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the parts.
	}

	/**
	 * Save the list a representative or an Administrator posted from the details card.
	 *
	 * The order is the card's own handler: the nonce keyed to the posted record, the record's shape, the
	 * policy against the institution the form names, which allows its representatives and an Administrator, and only then
	 * `save()`, on the ground the policy allowed it and under the school's lock. Ends the request with
	 * the outcome flashed on the card's channel.
	 */
	public static function handle_save() {
		$record = WPCPM_Request::posted_text( 'record' );

		check_admin_referer( self::ACTION_SAVE . '_' . $record );

		if ( ! WPCPM_Mentors_Sync::is_record_id( $record ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		$decision = WPCPM_Institution_Policy::decide( WPCPM_Institution_Policy::ACT_EDIT_DETAILS, WPCPM_Institution_Policy::subject_institution( $record ) );

		if ( empty( $decision['allowed'] ) ) {
			wp_die( esc_html( WPCPM_Institution_Policy::refusal()->get_error_message() ), 403 );
		}

		// The record's whole answers are read and written, as the details card's save at once does under the
		// school's lock: two writers at once would each overwrite the other's keys.
		$lock  = WPCPM_Institution_Request::school_lock_name( $record );
		$token = WPCPM_Lock::take( $lock, WPCPM_Institution_Request::LOCK_TTL );

		if ( '' === $token ) {
			WPCPM_Institution_Details_Card::finish( $record, 'saving-busy', array( 'section' => 'tracks' ), self::OUTCOME_ID );
		}

		try {
			WPCPM_Institution_Record::forget_cached( $record );

			$gone  = self::off_site( $record );
			$saved = self::save( $record, WPCPM_Request::posted_list( self::FIELD, self::POSTED_VALUE ), get_current_user_id(), $decision['ground'], WPCPM_Request::posted_text( self::FIELD_DRAWN ) );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		if ( is_wp_error( $saved ) ) {
			WPCPM_Institution_Details_Card::finish(
				$record,
				'said',
				array(
					'text'    => $saved->get_error_message(),
					'section' => 'tracks',
				),
				self::OUTCOME_ID
			);
		}

		// Nothing changed: from the school that is its answer all the same.
		$unchanged = WPCPM_Institution_Policy::GROUND_MEMBER === $decision['ground'] ? 'tracks-kept' : 'nothing';

		WPCPM_Institution_Details_Card::finish(
			$record,
			$saved ? 'tracks-saved' : $unchanged,
			array(
				'section' => 'tracks',
				// A list that changed holds what was ticked, so these are off it, and the page had no box that said so.
				'more'    => $saved ? self::left_out_sentence( $gone ) : '',
			),
			self::OUTCOME_ID
		);
	}
}
