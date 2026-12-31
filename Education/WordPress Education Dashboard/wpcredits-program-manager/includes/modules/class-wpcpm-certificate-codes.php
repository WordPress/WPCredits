<?php
/**
 * Each track's certificate code, kept sealed, and who may read it (Students and mentors off Airtable, release 2).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The certificate codes of the tracks, and the one place a code is read in the clear.
 *
 * **A code is a secret of the program.** A student who meets their track's certificate rule is shown the track's code
 * on their Student Report Card, and nowhere else. So a code is kept only sealed (`WPCPM_Secret::seal_for_option()`),
 * in one option, track key => sealed code, autoload off; it is typed once a track by an Administrator, in the form on
 * the track's page (`WPCPM_Track_Certificate`), which never shows it again, or from standard input (`command()`), so
 * it sits in no shell's history and no process list; and nothing here prints it, logs it, puts it in an error or
 * writes it to a history row. `for_enrollment()` is the one reader that answers it in the
 * clear, to the enrollment's own account or to an Administrator.
 *
 * **Which tracks need a code.** A track asks for one when its published definition holds a `certificate` rule
 * (`WPCPM_Track_Definition`, chosen on the track's page or by `wp wpcredits track_certificate`): `missing()` lists those whose code is not
 * kept yet. `unruled()` lists the tracks with no rule while an enrollment of theirs holds an imported code of its
 * own, since such a track's students would never be given a code on the site. The move's guard asks both.
 *
 * **The rule.** `rule_met()` says whether an enrollment has answered what its track's rule asks and reached its
 * hours. A rule that asks for nothing is met by no enrollment: the definition's check refuses a rule with no question
 * and no hours or hours of 0, and hours on a track with no hours target, but a rule stored before that check, or a
 * definition changed by hand, would otherwise give every student the code.
 *
 * **A kept code is one that opens.** `has()` counts a track's code only when its stored value unseals to a code, so
 * a value that is no seal, or one sealed under a site key since replaced, is missing and is typed again; and it asks
 * only while the site's key is there, since a read with no key would make a new one (`WPCPM_Secret::key()`), under
 * which nothing sealed before would open.
 *
 * **The day a rule is met.** Once the site keeps the record, `on_changed()` hears every change of an enrollment and,
 * when a change of its answers, files or hours leaves it meeting its track's rule for the first time, records the
 * day and the track in its `graduation`. The day is written once and never moved or taken away, and from then
 * `for_enrollment()` answers the code. With the setting off the listener returns at once, nothing read. A student who
 * had done it all before the rule was saved changes nothing more, so nothing is heard: `waiting()` finds them, and
 * `show()`, a button on the track's page, records their day.
 *
 * **The imported codes.** Release 1's fill keeps a sealed code on each enrollment it imported one for.
 * `compare_imported()` lists the enrollments whose code differs from the one kept for its track, for an
 * Administrator, and only reads; `settle_imported()`, the daily run's, drops each copy that equals its track's kept
 * code, in site mode alone, from a read made just before the write, leaves the track's key where the copy was, lets go
 * of what it read once its loop ends, and answers counts. Neither answers a code, a part of one or anything made of
 * one.
 *
 * Reads the tracks from the compiled index (`WPCPM_Tracks::live()`) and each track's published copy, and the
 * enrollments from their store. Writes the one option, and an enrollment's `graduation` through
 * `WPCPM_Enrollments::patch_entries()` alone (the day and the track; an equal copy's code taken out), which writes
 * only the keys it is given, under the person's lock from its own fresh read, writes the history row and fires the
 * action: nothing here writes a row, fires an action or sends an email of its own.
 */
final class WPCPM_Certificate_Codes {

	/** Option: track key => the code, sealed by `WPCPM_Secret::seal_for_option()`. Autoload off. */
	const OPT = 'wpcpm_certificate_codes';

	/**
	 * Lock of the option while a code is kept or taken away: every track's code is in the one option, so two people at
	 * two tracks write the same row.
	 */
	const LOCK = 'wpcpm_certificate_codes_lock';

	/** How long the lock holds at most, in seconds: a request whose process was killed leaves it behind. */
	private const LOCK_TTL = 10;

	/** How often the lock is asked for, 50 thousandths of a second apart, before the write is refused. */
	private const LOCK_TRIES = 20;

	/** The states of an enrollment whose student can be shown the code: on the track, paused, waiting for graduation, graduated. */
	private const READ_STATES = array( WPCPM_Enrollment_States::ENROLLED, WPCPM_Enrollment_States::PAUSED, WPCPM_Enrollment_States::PENDING, WPCPM_Enrollment_States::GRADUATED );

	/** The fields of an enrollment a certificate rule asks: a change of any other cannot leave a rule met. */
	private const RULE_FIELDS = array( 'answers', 'files', 'hours' );

	/** An enrollment's own sealed code beside its track's kept one: it holds none. */
	private const CODE_NONE = '';

	/** The two open to the same code. */
	private const CODE_EQUAL = 'equal';

	/** The two open to different codes. */
	private const CODE_DIFFERS = 'differs';

	/** They cannot be compared: the enrollment's seal does not open, or its track keeps no code. */
	private const CODE_LEFT = 'left';

	/** The two opened to the same code, and the enrollment's own copy was dropped by this run. */
	private const CODE_DROPPED = 'dropped';

	/**
	 * Hook the listener that records the day an enrollment first meets its track's certificate rule. Called from
	 * `wpcpm_bootstrap()`; with the setting off the listener returns at once.
	 */
	public static function init(): void {
		add_action( 'wpcpm_enrollment_changed', array( __CLASS__, 'on_changed' ), 10, 3 );
	}

	/**
	 * `wpcpm_enrollment_changed`: once the site keeps the record, the day an enrollment first meets its track's
	 * certificate rule is recorded, once, with the track the code is of.
	 *
	 * Returns at once, nothing read, unless `WPCPM_People::on_site()`; then unless the change holds `answers`, `files`
	 * (a stored file answers a question) or `hours`; then while the record is frozen, since it writes. The enrollment
	 * is read again from the store by its key, trimmed, and nothing is written for one that is not found, is removed,
	 * holds a code day already or does not meet its rule (`rule_met()`). Else one `WPCPM_Enrollments::patch_entries()`
	 * of `graduation`, by nobody on the `system` ground, writing two keys: `code_date` today in UTC and `track` the
	 * enrollment's track, the one whose rule was judged, whatever track the graduation named before. Every other key
	 * stays as the store reads it under the person's lock, its date and its own sealed code among them, also one another
	 * request wrote after this listener read the enrollment. The store writes the history row, which says that the
	 * graduation changed and holds no value. A refusal is not tried again here: the next change of the three asks
	 * again. Nothing here writes a code day that is set, a day the fill brought with no track beside it among them, so
	 * the day never moves and is never taken away. The patch's own action carries `graduation`, which this listener
	 * does not act on.
	 *
	 * Only a change is heard. An enrollment that already meets its rule gets no day until its next change of answers,
	 * files or hours: a change of its mentor, its state or the graduation day chosen ahead alone records nothing, and
	 * the same holds after a patch the store refused.
	 *
	 * Whether a day is set is judged on this listener's read, before the store takes the lock: a day another request
	 * records in the moment between that read and the lock is written again, today's, with the track judged here. The
	 * store hands its listeners the graduation with the word `sealed` where a code is, never the code.
	 *
	 * @param mixed $key     The enrollment's key.
	 * @param array $changes Field => array( 'from' => mixed, 'to' => mixed ), as `WPCPM_Enrollments::patch()` answers.
	 * @param mixed $actor   Who changed it; not read.
	 * @return void
	 */
	public static function on_changed( $key, array $changes, $actor ): void {
		unset( $actor );

		// The mode first: with the setting off nothing at all is read.
		if ( ! self::on_site() ) {
			return;
		}

		// Only a change of what a rule asks can leave it met.
		if ( array() === array_intersect_key( $changes, array_flip( self::RULE_FIELDS ) ) ) {
			return;
		}

		// A writer of the record does nothing while it is frozen.
		if ( self::frozen() ) {
			return;
		}

		$post_id = WPCPM_Enrollments::find_by_key( is_scalar( $key ) ? trim( (string) $key ) : '' );
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || ! self::waits( $record ) ) {
			return;
		}

		self::record_day( $post_id, $record, 0, 'system' );
	}

	/**
	 * The enrollments whose imported code differs from the code kept for its track: the rows an Administrator is
	 * shown. It only reads, with the setting off as on and while frozen: `settle_imported()` is the writer.
	 *
	 * Release 1's fill keeps a sealed code on every enrollment it imported one for. Each live enrollment that holds
	 * one is judged against the code kept for the track the code is of (the one its graduation names, else its own):
	 * both are opened, here and nowhere else, and compared in constant time. One that differs is a row; one that is
	 * equal, one whose seal does not open and one whose track keeps no code are in no row. Read in one query of the
	 * enrollments that hold a graduation, as `unruled()` reads them.
	 *
	 * @return array[] In post ID order, each `array( 'key' => the enrollment's key, 'track' => the key of the track
	 *                 whose kept code it differs from )`. No row holds a code, a part of one or anything made of one.
	 */
	public static function compare_imported(): array {
		$rows = array();

		foreach ( self::holding_graduation() as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && self::CODE_DIFFERS === self::judged( $record ) ) {
				$rows[] = array(
					'key'   => (string) $record['key'],
					'track' => self::code_track( $record ),
				);
			}
		}

		return $rows;
	}

	/**
	 * Drop each imported code that equals the code kept for its track, once the site keeps the record: a step of the
	 * enrollments' daily run (`daily()` of `WPCPM_Student_Graduation`, whose `codes` key holds this answer).
	 *
	 * With the setting off it reads the setting and nothing else, and answers the three zeros. In site mode it reads
	 * the enrollments as `compare_imported()` does and judges each the same way. An equal copy is dropped by
	 * `drop_copy()`: judged on a read of that enrollment made just before the write, by one
	 * `WPCPM_Enrollments::patch_entries()` of `graduation` that takes out its `code` and, when the graduation names no
	 * track, writes the track the code is of, every other key kept, by nobody on the `system` ground. The student goes
	 * on reading the code, the kept one of that track.
	 *
	 * A loop that writes one record after another asks the freeze afresh before each: before each enrollment it would
	 * write, and for no other, the freeze's own fresh read is asked. After a frozen answer nothing more is written
	 * and the freeze is not asked again in that run, and the loop reads on. The writes go inside one
	 * `WPCPM_People_Views::batch()`, so the people changed are rebuilt once.
	 *
	 * After its loop, frozen or not, and also when the loop stops on a fault (a listener of the store's action that
	 * throws), the request's copies of every enrollment it primed, post row and meta, are let go, reading nothing: a
	 * later step of the same daily run, or the rebuild of the people changed, then reads afresh what another request
	 * changed while this one ran. With the setting off, or no enrollment holding a graduation, nothing was primed and
	 * nothing is let go.
	 *
	 * What each count holds. `dropped`: the equal copies this run dropped. `differs` and `left`: over the whole
	 * record, frozen or not, the codes that differ from their track's kept code, and the ones that cannot be judged (a
	 * seal that does not open, a track with no kept code, an equal copy whose graduation names its track by something
	 * other than a text). An enrollment another request changed between the run's two reads of it is counted as the
	 * later read judges it: one the other request removed, or whose copy another run dropped meanwhile, holds no code
	 * and is in no count. An equal copy that was not dropped (the record frozen, its person's lock held, a write the
	 * store refused) is in no count, and the next run asks again.
	 *
	 * It never answers an error. The daily run's branch for a step that answers an error is reached by no step today;
	 * it stays for the retention step, which a later task adds.
	 *
	 * @return array `array( 'dropped' => int, 'differs' => int, 'left' => int )`. No key and no code.
	 */
	public static function settle_imported(): array {
		$answer = array(
			'dropped' => 0,
			'differs' => 0,
			'left'    => 0,
		);

		if ( ! self::on_site() ) {
			return $answer;
		}

		$work = static function () use ( &$answer ) {
			// Once the freeze has answered frozen, nothing more is written and it is not asked again: the loop reads on.
			$frozen = false;
			$ids    = self::holding_graduation();

			try {
				foreach ( $ids as $post_id ) {
					$record  = WPCPM_Enrollments::get( $post_id );
					$verdict = null === $record ? self::CODE_NONE : self::judged( $record );

					if ( self::CODE_EQUAL === $verdict ) {
						if ( $frozen ) {
							continue;
						}

						// Asked afresh before each write: a run that began before a freeze must see it begin.
						if ( self::frozen_now() ) {
							$frozen = true;

							continue;
						}

						$verdict = self::drop_copy( $post_id );
					}

					if ( self::CODE_DIFFERS === $verdict ) {
						++$answer['differs'];
					} elseif ( self::CODE_LEFT === $verdict ) {
						++$answer['left'];
					} elseif ( self::CODE_DROPPED === $verdict ) {
						++$answer['dropped'];
					}
				}
			} finally {
				// What the run primed is let go, reading nothing, so that what reads these enrollments after it in this
				// request reads them afresh.
				foreach ( $ids as $post_id ) {
					wp_cache_delete( $post_id, 'post_meta' );
					wp_cache_delete( $post_id, 'posts' );
				}
			}
		};

		if ( class_exists( 'WPCPM_People_Views' ) ) {
			WPCPM_People_Views::batch( $work );
		} else {
			$work();
		}

		return $answer;
	}

	/**
	 * Keep a track's code, sealed. A second code for a track replaces the first.
	 *
	 * The code is trimmed before it is sealed. Every refusal says nothing of the code: neither the sentence nor the
	 * error's data holds it.
	 *
	 * It is let go once it is sealed: a fault after that would log a trace, and a trace holds what each call was given.
	 *
	 * @param string      $track_key A live track's key, compared exactly.
	 * @param string      $code      The code, as typed.
	 * @param string|null $drawn     The `mark()` of the code a page was drawn from; null when none was.
	 * @return true|WP_Error `wpcpm_code_track` for a key that is no live track's; `wpcpm_code_empty` for a code that
	 *                       is empty once trimmed; `wpcpm_code_seal` when the site cannot seal it; `wpcpm_code_busy`
	 *                       while another code is being saved; `wpcpm_code_changed` when the code is another one than
	 *                       the page was drawn from. Nothing is written on a refusal.
	 */
	public static function set( $track_key, $code, $drawn = null ) {
		if ( null === self::live_row( $track_key ) ) {
			return new WP_Error( 'wpcpm_code_track', __( 'There is no live track with that key.', 'wpcredits-program-manager' ) );
		}

		$code = is_scalar( $code ) ? trim( (string) $code ) : '';

		if ( '' === $code ) {
			return new WP_Error( 'wpcpm_code_empty', __( 'Type the code on standard input: wp wpcredits certificate_code <track> < code.txt.', 'wpcredits-program-manager' ) );
		}

		try {
			$sealed = WPCPM_Secret::seal_for_option( $code );
		} catch ( \Throwable $fault ) {
			$sealed = '';
		}

		$code   = '';
		$unkept = new WP_Error( 'wpcpm_code_seal', __( 'The code was not kept: this site cannot seal it.', 'wpcredits-program-manager' ) );

		if ( is_wp_error( $sealed ) || ! is_string( $sealed ) || '' === $sealed ) {
			return $unkept;
		}

		return self::locked(
			$track_key,
			$drawn,
			static function ( array $codes ) use ( $track_key, $sealed, $unkept ) {
				$codes[ $track_key ] = $sealed;

				update_option( self::OPT, $codes, false );

				// Kept is what the option holds and opens: a write the database refused leaves the code before it, or none.
				$now = self::codes();

				return isset( $now[ $track_key ] ) && $now[ $track_key ] === $sealed && self::has( $track_key ) ? true : $unkept;
			}
		);
	}

	/**
	 * Take a track's code away. The day a student was given it stays on their enrollment, so that they read the next code
	 * kept for the track.
	 *
	 * @param string      $track_key A track's key.
	 * @param string|null $drawn     The `mark()` of the code a page was drawn from; null when none was.
	 * @return true|WP_Error True also when none was kept. `wpcpm_code_busy` and `wpcpm_code_changed` as `set()`;
	 *                       `wpcpm_code_removal` when the database refuses the write.
	 */
	public static function remove( $track_key, $drawn = null ) {
		return self::locked(
			$track_key,
			$drawn,
			static function ( array $codes ) use ( $track_key ) {
				if ( ! isset( $codes[ $track_key ] ) ) {
					return true;
				}

				unset( $codes[ $track_key ] );

				if ( array() === $codes ) {
					delete_option( self::OPT );
				} else {
					update_option( self::OPT, $codes, false );
				}

				return isset( self::codes()[ $track_key ] )
					? new WP_Error( 'wpcpm_code_removal', __( 'The code was not removed: the site could not write it down.', 'wpcredits-program-manager' ) )
					: true;
			}
		);
	}

	/**
	 * Change the codes under their lock, from what the option holds then.
	 *
	 * @param mixed       $track_key The track the change is about.
	 * @param string|null $drawn     The `mark()` of the code a page was drawn from; null when none was.
	 * @param callable    $write     Handed the codes, sealed; answers true or a refusal.
	 * @return true|WP_Error
	 */
	private static function locked( $track_key, $drawn, callable $write ) {
		$token = '';

		for ( $try = 0; '' === $token && $try < self::LOCK_TRIES; $try++ ) {
			if ( $try > 0 ) {
				usleep( 50000 );
			}

			$token = (string) WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );
		}

		if ( '' === $token ) {
			return new WP_Error( 'wpcpm_code_busy', __( 'Nothing was changed: another code is being saved right now. Try again in a moment.', 'wpcredits-program-manager' ) );
		}

		try {
			// Past what this request holds of the option, and its note that the option is not there.
			wp_cache_delete( self::OPT, 'options' );

			$absent = wp_cache_get( 'notoptions', 'options' );

			if ( is_array( $absent ) && isset( $absent[ self::OPT ] ) ) {
				unset( $absent[ self::OPT ] );
				wp_cache_set( 'notoptions', $absent, 'options' );
			}

			if ( null !== $drawn && self::mark( $track_key ) !== $drawn ) {
				return new WP_Error( 'wpcpm_code_changed', __( 'The code was changed or removed in the meantime.', 'wpcredits-program-manager' ) );
			}

			return $write( self::codes() );
		} finally {
			WPCPM_Lock::release( self::LOCK, $token );
		}
	}

	/**
	 * What a page says of the code it was drawn from, so that a press on it does not replace or remove another one.
	 *
	 * Made of the sealed value, never of the code: each sealing is another value, the same code's too, so a mark tells
	 * that a code was set since and nothing of what it is.
	 *
	 * @param mixed $track_key A track's key.
	 * @return string
	 */
	public static function mark( $track_key ): string {
		$track_key = is_string( $track_key ) ? $track_key : '';
		$sealed    = self::codes()[ $track_key ] ?? '';

		return (string) wp_hash( 'wpcpm-certificate-code|' . $track_key . '|' . ( is_string( $sealed ) ? $sealed : '' ) );
	}

	/**
	 * How many students read the code kept for a track: as many as see another one once it is replaced, none once it is
	 * removed, and one as soon as it is set.
	 *
	 * Judged as `for_enrollment()` answers a student: the enrollment is not removed, has an account and a code day, holds
	 * no code of its own, and its code is this track's. Read in one query of the enrollments that hold a graduation.
	 * Whether the track's form has a place for the code is the caller's to ask.
	 *
	 * @param string $track_key A track's key.
	 * @return int 0 while the site does not keep the record: the card reads no code here then.
	 */
	public static function readers( $track_key ): int {
		$many = 0;

		foreach ( self::on_site() ? self::holding_graduation() : array() as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && ! $record['removed'] && $record['user_id'] > 0 && '' !== self::code_day( $record ) && '' === self::own_code( $record ) && self::code_track( $record ) === $track_key ) {
				++$many;
			}
		}

		return $many;
	}

	/**
	 * The enrollments of a track that meet its rule and hold no code day: the students who had done what it asks before the
	 * rule was saved, and have changed nothing since. `on_changed()` records the day of every other. Those where nobody
	 * reads a code are left out, as `reads()` says.
	 *
	 * @param string $track_key A track's key.
	 * @return int[] Post IDs, in order. None while the site does not keep the students' record.
	 */
	public static function waiting( $track_key ): array {
		$out = array();

		foreach ( self::on_site() ? WPCPM_Enrollments::on_track( $track_key ) : array() as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null !== $record && self::waits( $record ) && self::reads( $record ) ) {
				$out[] = (int) $post_id;
			}
		}

		return $out;
	}

	/**
	 * Record today as the code day of everybody who waits for it on a track, as `on_changed()` records it: one by one, each
	 * under the person's lock, with the freeze asked afresh and the enrollment read again before each write. A run that is
	 * cut short has done those it came to, and the next one does the rest.
	 *
	 * Who may do it is the caller's to ask. Nothing here opens a code.
	 *
	 * @param string $track_key A track's key.
	 * @param int    $actor     The Administrator who asked for it, for each student's own history.
	 * @return array{shown: int, left: int}|WP_Error How many days were recorded, and how many could not be; or that the
	 *                                               record is frozen.
	 */
	public static function show( $track_key, $actor ) {
		$answer = array(
			'shown' => 0,
			'left'  => 0,
		);

		if ( ! self::on_site() ) {
			return $answer;
		}

		if ( self::frozen_now() ) {
			return new WP_Error( 'wpcpm_code_frozen', __( 'Nothing was changed: the students\' records cannot be changed right now.', 'wpcredits-program-manager' ) );
		}

		$work = static function () use ( &$answer, $track_key, $actor ) {
			$frozen = false;
			$ids    = self::waiting( $track_key );

			try {
				foreach ( $ids as $post_id ) {
					$frozen = $frozen || self::frozen_now();

					if ( $frozen ) {
						++$answer['left'];

						continue;
					}

					// Past this request's own copies: the student may have saved, moved or left since they were read.
					wp_cache_delete( $post_id, 'post_meta' );
					wp_cache_delete( $post_id, 'posts' );

					$record = WPCPM_Enrollments::get( $post_id );

					if ( null === $record || ! self::waits( $record ) || ! self::reads( $record ) ) {
						continue;
					}

					++$answer[ self::record_day( $post_id, $record, (int) $actor, 'manager' ) ? 'shown' : 'left' ];
				}
			} finally {
				foreach ( $ids as $post_id ) {
					wp_cache_delete( $post_id, 'post_meta' );
					wp_cache_delete( $post_id, 'posts' );
				}
			}
		};

		if ( class_exists( 'WPCPM_People_Views' ) ) {
			WPCPM_People_Views::batch( $work );
		} else {
			$work();
		}

		return $answer;
	}

	/**
	 * Whether a code is kept for a track, live or not: one whose stored value opens to a code.
	 *
	 * The opened code stays in this call: it is not answered, logged or printed.
	 *
	 * @param string $track_key A track's key.
	 * @return bool
	 */
	public static function has( $track_key ): bool {
		return '' !== self::kept( $track_key );
	}

	/**
	 * The live tracks whose published definition holds a certificate rule and whose code is not kept.
	 *
	 * A code kept for a track that is no longer live is neither counted nor listed.
	 *
	 * @return string[] Track keys, in `WPCPM_Tracks::live()`'s order.
	 */
	public static function missing(): array {
		$out = array();

		foreach ( WPCPM_Tracks::live() as $row ) {
			if ( null !== self::ruled( $row ) && ! self::has( (string) $row['key'] ) ) {
				$out[] = (string) $row['key'];
			}
		}

		return $out;
	}

	/**
	 * The live tracks with no certificate rule while one or more live enrollments of theirs hold an imported code of
	 * their own.
	 *
	 * Release 1's fill keeps a sealed `graduation.code` for every code it imported, and names no track beside it: a
	 * code is the track's its graduation names, else the enrollment's own track's. Read in one query of the
	 * enrollments that hold a graduation, their posts and meta primed together, never a lookup per enrollment.
	 *
	 * @return string[] Track keys, in `WPCPM_Tracks::live()`'s order.
	 */
	public static function unruled(): array {
		$ids = self::holding_graduation();

		if ( array() === $ids ) {
			return array();
		}

		$coded = array(); // Track key => true, for the tracks an enrollment holds a code of its own for.

		foreach ( $ids as $post_id ) {
			$record = WPCPM_Enrollments::get( $post_id );

			if ( null === $record || $record['removed'] || '' === self::own_code( $record ) ) {
				continue;
			}

			$coded[ self::code_track( $record ) ] = true;
		}

		$out = array();

		foreach ( WPCPM_Tracks::live() as $row ) {
			if ( isset( $coded[ (string) $row['key'] ] ) && null === self::ruled( $row ) ) {
				$out[] = (string) $row['key'];
			}
		}

		return $out;
	}

	/**
	 * Whether an enrollment meets its track's certificate rule.
	 *
	 * Every column the rule asks (`WPCPM_Track_Definition::certificate_questions()`: its own list, else the columns
	 * the track marks required) holds a text that is not empty once trimmed in `answers`, or one or more stored files
	 * in `files`, where an image question's upload is kept; and, only on a track with an hours target
	 * whose rule gives hours, the enrollment's hours, read as a number, reach them. A track with no hours target is
	 * never asked for hours. A track that is not live, or holds no rule, is met by nobody.
	 *
	 * A stored rule that asks for nothing (no column and no hours above 0 to reach) is met by nobody: the
	 * definition's check refuses such a rule, but a rule can reach the store without it, and met by every enrollment
	 * it would give every student the code. A rule in a shape that cannot be read is met by nobody either.
	 *
	 * @param array $enrollment An enrollment, as the store or the reader answers it: `track`, `answers`, `files`,
	 *                          `hours`.
	 * @return bool
	 */
	public static function rule_met( array $enrollment ): bool {
		$row        = self::live_row( isset( $enrollment['track'] ) ? $enrollment['track'] : '' );
		$definition = null === $row ? null : self::ruled( $row );

		if ( null === $definition || ! is_array( $definition['certificate'] ) ) {
			return false;
		}

		$rule      = $definition['certificate'];
		$questions = WPCPM_Track_Definition::certificate_questions( $definition );
		$target    = isset( $row['hours'] ) ? (int) $row['hours'] : 0;
		$hours     = $target > 0 && isset( $rule['hours'] ) && is_numeric( $rule['hours'] ) ? (float) $rule['hours'] : 0.0;

		if ( array() === $questions && $hours <= 0 ) {
			return false;
		}

		$answers = isset( $enrollment['answers'] ) && is_array( $enrollment['answers'] ) ? $enrollment['answers'] : array();
		$files   = isset( $enrollment['files'] ) && is_array( $enrollment['files'] ) ? $enrollment['files'] : array();

		foreach ( $questions as $column ) {
			if ( ! self::answered( isset( $answers[ $column ] ) ? $answers[ $column ] : '' ) && ! self::filed( isset( $files[ $column ] ) ? $files[ $column ] : array() ) ) {
				return false;
			}
		}

		if ( $hours > 0 ) {
			$have = isset( $enrollment['hours'] ) && is_scalar( $enrollment['hours'] ) ? trim( (string) $enrollment['hours'] ) : '';

			if ( ! is_numeric( $have ) || (float) $have < $hours ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The code an enrollment was given, in the clear, to its own account or an Administrator alone.
	 *
	 * '' unless the enrollment's code day is set and the viewer is the enrollment's own account or holds
	 * `WPCPM_Roles::CAP_MANAGE`. Then the enrollment's own sealed code when it holds one (an imported code), else the
	 * code kept for the track its graduation names, else for its own track; '' when that code does not open.
	 *
	 * The enrollment is read again from the store by its key: the reader holds the sealed code back, and the account
	 * and the day are the store's, whatever the array given says.
	 *
	 * @param array            $enrollment An enrollment: its `key` is read.
	 * @param int|WP_User|null $viewer     The account that will see the code; the current account when null.
	 * @return string
	 */
	public static function for_enrollment( array $enrollment, $viewer = null ): string {
		$post_id = WPCPM_Enrollments::find_by_key( isset( $enrollment['key'] ) ? $enrollment['key'] : '' );
		$record  = $post_id > 0 ? WPCPM_Enrollments::get( $post_id ) : null;

		if ( null === $record || $record['removed'] ) {
			return '';
		}

		if ( '' === self::code_day( $record ) ) {
			return '';
		}

		if ( null === $viewer ) {
			$viewer = get_current_user_id();
		}

		$viewer_id = $viewer instanceof WP_User ? (int) $viewer->ID : ( is_numeric( $viewer ) ? (int) $viewer : 0 );
		$own       = $record['user_id'] > 0 && $viewer_id === $record['user_id'];

		if ( ! $own && ! ( $viewer_id > 0 && user_can( $viewer_id, WPCPM_Roles::CAP_MANAGE ) ) ) {
			return '';
		}

		$sealed = self::own_code( $record );

		if ( '' === $sealed ) {
			$codes  = self::codes();
			$track  = self::code_track( $record );
			$sealed = isset( $codes[ $track ] ) && is_string( $codes[ $track ] ) ? $codes[ $track ] : '';
		}

		if ( '' === $sealed ) {
			return '';
		}

		return self::opened( $sealed );
	}

	/**
	 * `wp wpcredits certificate_code <track>`: keep a track's code, read from standard input.
	 *
	 * The code is the first line piped in, its line break and a byte order mark a text editor saved taken off. It is
	 * read from standard input alone so that it never sits in a shell's history or a process list: a code given as an
	 * argument or an option is refused before anything is read, and nothing that was typed on the command line is
	 * printed back. So is a run with WP-CLI's `--prompt`: WP-CLI would read standard input for its prompts, and print
	 * the command line it built of the answers. No line printed holds the code, a part of it or its length.
	 *
	 * @param array $args       The track's key, and nothing else.
	 * @param array $assoc_args None.
	 */
	public static function command( array $args, array $assoc_args ): void {
		if ( count( $args ) > 1 || array() !== $assoc_args || self::prompting() ) {
			WP_CLI::error( __( 'The code is read from standard input only, so that it stays out of the shell\'s history. Nothing was kept.', 'wpcredits-program-manager' ) );
			return;
		}

		$track_key = isset( $args[0] ) ? (string) $args[0] : '';
		$replacing = self::has( $track_key );
		$done      = self::set( $track_key, self::typed_line() );

		if ( is_wp_error( $done ) ) {
			WP_CLI::error( $done->get_error_message() );
			return;
		}

		$row  = self::live_row( $track_key );
		$name = null !== $row && isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : $track_key;

		if ( $replacing ) {
			/* translators: %s: a track's name. */
			WP_CLI::success( sprintf( __( 'The certificate code of %s was replaced, sealed.', 'wpcredits-program-manager' ), $name ) );
			return;
		}

		/* translators: %s: a track's name. */
		WP_CLI::success( sprintf( __( 'The certificate code of %s is kept, sealed.', 'wpcredits-program-manager' ), $name ) );
	}

	/**
	 * Forget every code, and the lock a killed request left: the uninstaller's.
	 */
	public static function delete_all(): void {
		delete_option( self::OPT );
		delete_option( self::LOCK );
	}

	/**
	 * The codes kept, sealed.
	 *
	 * @return array Track key => sealed code.
	 */
	private static function codes(): array {
		$stored = get_option( self::OPT, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The code kept for a track, opened, for `has()` and for the comparison with an imported code alone.
	 *
	 * @param mixed $track_key A track's key.
	 * @return string The code, or '' when none is kept for the track or its stored value does not open.
	 */
	private static function kept( $track_key ): string {
		$codes = self::codes();

		if ( ! is_string( $track_key ) || ! isset( $codes[ $track_key ] ) || ! is_string( $codes[ $track_key ] ) ) {
			return '';
		}

		return self::opened( $codes[ $track_key ] );
	}

	/**
	 * The live enrollments that hold a graduation, in post ID order: one query, their posts and meta primed
	 * together, never a lookup per enrollment.
	 *
	 * @return int[] Post IDs.
	 */
	private static function holding_graduation(): array {
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::READ_STATUSES,
				'meta_key'         => WPCPM_Enrollments::META_GRADUATION, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One query of the enrollments that hold a graduation, in place of one an enrollment.
				'fields'           => 'ids',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);
		$ids = array_map( 'intval', (array) $ids );

		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}

		return $ids;
	}

	/**
	 * Drop an enrollment's equal copy, from a read of it made now.
	 *
	 * The run read every enrollment at its start, and WordPress answers a post's row and meta from the request's own
	 * copies from then on, so another request may since have graduated the student, recorded the code's day, moved the
	 * student to another track, removed the enrollment or given it its student's account. This request's copies of the
	 * enrollment's meta and of its post row (its status and its author, which say whether it was removed and whose it
	 * is, and so whose lock the store takes) are let go, the enrollment is read and judged again, by its track as it is
	 * now, and only one that is still an equal copy is written: its `code` taken out and, when the graduation names no
	 * track (no key, null or an empty text), the track the copy was judged equal to written beside it, so that the
	 * student goes on reading that track's code whatever track the enrollment is moved to later. A graduation whose
	 * `track` is something other than a text is left as it is.
	 *
	 * The write is the store's `patch_entries()`: under the person's lock, from its own fresh read, so every other key,
	 * a date or a certificate day another request wrote after this judgment among them, stays. What is left of a window
	 * is the judgment's own: a code another request changes in the moment between this read and the lock is taken out
	 * as judged here, and a track another request writes there is written over with the judged one.
	 *
	 * @param int $post_id An enrollment's post.
	 * @return string `CODE_DROPPED` once the copy is dropped; `CODE_EQUAL` when the store refused the patch, so the copy
	 *                stays; else what the fresh read judged: `CODE_DIFFERS`, `CODE_LEFT` (a track that is no text
	 *                among them) or `CODE_NONE` (a removed enrollment among them).
	 */
	private static function drop_copy( $post_id ): string {
		wp_cache_delete( $post_id, 'post_meta' );
		wp_cache_delete( $post_id, 'posts' );

		$record  = WPCPM_Enrollments::get( $post_id );
		$verdict = null === $record ? self::CODE_NONE : self::judged( $record );

		if ( self::CODE_EQUAL !== $verdict ) {
			return $verdict;
		}

		// No key, null and an empty text all name no track.
		$graduation = $record['graduation'];
		$named      = isset( $graduation['track'] ) ? $graduation['track'] : '';

		if ( ! is_string( $named ) ) {
			return self::CODE_LEFT;
		}

		$track   = '' === $named ? array( 'track' => self::code_track( $record ) ) : array();
		$changes = WPCPM_Enrollments::patch_entries( $post_id, 'graduation', $track, array( 'code' ), 0, 'system' );

		return is_array( $changes ) && isset( $changes['graduation'] ) ? self::CODE_DROPPED : self::CODE_EQUAL;
	}

	/**
	 * An enrollment's own sealed code beside the code kept for its track.
	 *
	 * The two codes are opened in this call and stay in it: only which of the four it is leaves.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return string `CODE_NONE` for a removed enrollment or one that holds no code of its own; `CODE_LEFT` when its
	 *                seal does not open or its track keeps no code; else `CODE_EQUAL` or `CODE_DIFFERS`.
	 */
	private static function judged( array $record ): string {
		$sealed = $record['removed'] ? '' : self::own_code( $record );

		if ( '' === $sealed ) {
			return self::CODE_NONE;
		}

		$theirs = self::kept( self::code_track( $record ) );
		$own    = '' === $theirs ? '' : self::opened( $sealed );

		if ( '' === $own ) {
			return self::CODE_LEFT;
		}

		return hash_equals( $theirs, $own ) ? self::CODE_EQUAL : self::CODE_DIFFERS;
	}

	/**
	 * The day an enrollment's code was given, as the store holds it.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return string The day, trimmed, or '' when none is set.
	 */
	private static function code_day( array $record ): string {
		$graduation = is_array( $record['graduation'] ) ? $record['graduation'] : array();

		return isset( $graduation['code_date'] ) && is_scalar( $graduation['code_date'] ) ? trim( (string) $graduation['code_date'] ) : '';
	}

	/**
	 * Whether an enrollment meets its track's rule and holds no code day.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return bool
	 */
	private static function waits( array $record ): bool {
		return ! $record['removed'] && '' === self::code_day( $record ) && self::rule_met( $record );
	}

	/**
	 * Whether a student is there to read the code: the enrollment has an account, was not erased, and did not end without
	 * graduating. Asked where an Administrator shows the code to those who wait, and not of a student's own change.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return bool
	 */
	private static function reads( array $record ): bool {
		return (int) $record['user_id'] > 0 && in_array( $record['state'], self::READ_STATES, true ) && ! WPCPM_Enrollments::is_erased( $record );
	}

	/**
	 * Record today as an enrollment's code day, with the track it was given for: the one write of a code day there is.
	 *
	 * @param int    $post_id An enrollment's post.
	 * @param array  $record  The enrollment, read just before, which `waits()`.
	 * @param int    $actor   Who asked for it; 0 for the site itself.
	 * @param string $ground  The ground for the student's own history.
	 * @return bool Whether the store wrote it.
	 */
	private static function record_day( $post_id, array $record, $actor, $ground ): bool {
		$day     = array(
			'code_date' => gmdate( 'Y-m-d' ),
			'track'     => is_scalar( $record['track'] ) ? (string) $record['track'] : '',
		);
		$changes = WPCPM_Enrollments::patch_entries( $post_id, 'graduation', $day, array(), $actor, $ground );

		return is_array( $changes ) && isset( $changes['graduation'] );
	}

	/**
	 * Whether the site keeps the students' record.
	 *
	 * @return bool
	 */
	private static function on_site(): bool {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Whether the record is frozen for the move, as this request knows it: what a single write asks.
	 *
	 * @return bool
	 */
	private static function frozen(): bool {
		return class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds();
	}

	/**
	 * Whether the record is frozen, asked afresh: a run that began before a freeze must see it begin. The freeze's own
	 * fresh read when it has one, else `holds()`.
	 *
	 * @return bool
	 */
	private static function frozen_now(): bool {
		if ( ! class_exists( 'WPCPM_People_Freeze' ) ) {
			return false;
		}

		return (bool) WPCPM_People_Freeze::holds_fresh();
	}

	/**
	 * The compiled row of the live track a key names, compared exactly.
	 *
	 * @param mixed $track_key A track's key.
	 * @return array|null
	 */
	private static function live_row( $track_key ) {
		if ( ! is_string( $track_key ) || '' === $track_key ) {
			return null;
		}

		foreach ( WPCPM_Tracks::live() as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && $track_key === (string) $row['key'] ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * A live track's published definition, when it holds a certificate rule.
	 *
	 * @param array $row A compiled row of `WPCPM_Tracks::live()`.
	 * @return array|null The definition, or null for a track with no rule or no published copy.
	 */
	private static function ruled( array $row ) {
		$definition = isset( $row['post'] ) ? WPCPM_Track_Store::published( (int) $row['post'] ) : null;

		return is_array( $definition ) && array_key_exists( 'certificate', $definition ) ? $definition : null;
	}

	/**
	 * An enrollment's own sealed code, as the store holds it.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return string The sealed code, or '' for none.
	 */
	private static function own_code( array $record ): string {
		$graduation = is_array( $record['graduation'] ) ? $record['graduation'] : array();

		return isset( $graduation['code'] ) && is_string( $graduation['code'] ) ? $graduation['code'] : '';
	}

	/**
	 * The track an enrollment's code is of: the one its graduation names, else its own.
	 *
	 * @param array $record An enrollment, from the store.
	 * @return string A track key.
	 */
	private static function code_track( array $record ): string {
		$graduation = is_array( $record['graduation'] ) ? $record['graduation'] : array();
		$named      = isset( $graduation['track'] ) && is_scalar( $graduation['track'] ) ? (string) $graduation['track'] : '';

		return '' !== $named ? $named : ( is_scalar( $record['track'] ) ? (string) $record['track'] : '' );
	}

	/**
	 * Whether an answer holds something: a text not empty once trimmed, or a linked cell holding one such name.
	 *
	 * @param mixed $answer The answer, as the enrollment keeps it.
	 * @return bool
	 */
	private static function answered( $answer ): bool {
		foreach ( is_array( $answer ) ? $answer : array( $answer ) as $part ) {
			if ( is_scalar( $part ) && '' !== trim( (string) $part ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a column holds one or more stored files: its list of entries, as `WPCPM_People_Files` stores them.
	 *
	 * @param mixed $entries The column's files, as the enrollment keeps them.
	 * @return bool
	 */
	private static function filed( $entries ): bool {
		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			if ( is_array( $entry ) && array() !== $entry ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A stored value opened: the code, or '' when it does not open.
	 *
	 * Asked only while the site's key is there: with none, `WPCPM_Secret` would make a new key to open with, and
	 * nothing sealed before it would ever open again.
	 *
	 * @param string $sealed A stored value.
	 * @return string
	 */
	private static function opened( $sealed ): string {
		$key = get_option( WPCPM_Secret::OPT_KEY );

		if ( ! is_string( $sealed ) || '' === $sealed || ! is_string( $key ) || '' === $key ) {
			return '';
		}

		$opened = WPCPM_Secret::unseal_from_option( $sealed );

		return is_string( $opened ) ? $opened : '';
	}

	/**
	 * Whether WP-CLI was asked to prompt for the command's arguments (`--prompt`).
	 *
	 * @return bool
	 */
	private static function prompting(): bool {
		return class_exists( 'WP_CLI' ) && (bool) WP_CLI::get_config( 'prompt' );
	}

	/**
	 * The first line piped on standard input, its line break taken off, and a byte order mark at its start; '' when
	 * nothing was piped, so a command run at a terminal with no file given answers at once rather than waiting.
	 *
	 * @return string
	 */
	private static function typed_line(): string {
		if ( defined( 'STDIN' ) && function_exists( 'stream_isatty' ) && stream_isatty( STDIN ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Standard input of a command, not a file or a URL.
		$input = file_get_contents( 'php://stdin' );

		if ( ! is_string( $input ) ) {
			return '';
		}

		if ( 0 === strpos( $input, "\xEF\xBB\xBF" ) ) {
			$input = substr( $input, 3 );
		}

		$lines = preg_split( '/\r\n|\n|\r/', $input, 2 );

		return is_array( $lines ) ? (string) $lines[0] : '';
	}
}
