<?php
/**
 * Institutions module - the pipeline index.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's copy of the Institutions table, one row per Airtable record.
 *
 * Written whole by the institutions sync's `records` phase and read by every screen that
 * lists institutions, so no page has to reach Airtable to draw the pipeline. It is also the
 * fence's roll call: `WPCPM_Institution_Members::attach()` refuses a record this index does
 * not hold, which is why the approval handler inserts its row here before it stamps an
 * account. A record the site has never read cannot acquire members.
 *
 * What a row holds is deliberately short: the columns the pipeline table, the consent
 * report and the agreement column draw, and nothing else. No department, no prose, no
 * Drive link (that lives on the per-institution agreement option), because this option is
 * read on ordinary admin requests and printed on a screen every program manager sees.
 *
 * Every read goes through `read()`, which discards a stored copy at the wrong version.
 * A shape change bumps `VERSION`, the next sync rewrites the option, and until then the
 * screens draw an empty pipeline rather than misread an old one.
 */
class WPCPM_Institutions_Index {

	const OPT_NAME = 'wpcpm_institutions_index';

	const VERSION = 1;

	/**
	 * The option the lock a patch holds while it reads and writes the index is kept under, through
	 * `WPCPM_Lock` (`patch()`). The uninstaller removes it.
	 */
	const OPT_LOCK = 'wpcpm_institutions_index_lock';

	/**
	 * How long a patch's lock holds at most, in seconds: many times one read and one write of an
	 * option, so a lock a request that died left runs out by itself.
	 */
	const LOCK_TTL = 10;

	/** How many times a patch asks for its lock before it gives up. */
	const LOCK_TRIES = 10;

	/** How long a patch waits between two asks for its lock, in microseconds: a tenth of a second. */
	const LOCK_PAUSE = 100000;

	/** How old, in minutes, the last complete read of the Institutions table may be when the setting is turned on. */
	const MOVE_READ_MINUTES = 15;

	/** How many schools a refusal of the switch names at most. */
	const MOVE_NAMES = 5;

	/**
	 * The keys every row carries, with the value each takes when Airtable has none.
	 *
	 * `name` is stored as Airtable holds it, trailing space and all: ten records end in one,
	 * and a comparison that trimmed on one side and not the other is the shape of bug this
	 * module keeps meeting. Renderers trim.
	 *
	 * @return array
	 */
	public static function empty_row() {
		return array(
			'record_id'      => '',
			'name'           => '',
			'stage'          => '',
			'country'        => '',
			'country_name'   => '',
			'city'           => '',
			'website'        => '',
			'contact_person' => '',
			'contact_email'  => '',
			'created'        => '',
			'consent'        => false,
			'confirmed_on'   => '',
			// The institution this record is part of (`WPCPM_Institution_Groups`): '' for a record that stands alone.
			'part_of'        => '',
			'agreement'      => array(
				'status'           => '',
				'kind'             => '',
				'accepted_on'      => '',
				'signed_on'        => '',
				'accepted_by'      => '',
				'submitted_on'     => '',
				'template_version' => '',
				'has_document'     => false,
			),
		);
	}

	/**
	 * Whether the site keeps the record of institutions (Institutions off Airtable, release 2).
	 *
	 * The setting `institutions_on_site`, off by default. On, nothing reads the Institutions or the
	 * Countries table: the sync builds its run from these rows and the countries map as last read, the
	 * queue's duplicate search and the approval's adoption search match these rows (`matching()`), the
	 * acceptance reads the stage from its row, and the mentors sync names institutions from them. Off,
	 * every one of those paths reads Airtable as it always did, and the next sync rewrites this index.
	 *
	 * @return bool
	 */
	public static function on_site() {
		return ! empty( WPCPM_Settings::get_value( 'institutions_on_site', false ) );
	}

	/**
	 * Whether the setting may be turned from off to on now (the whole-branch wave of release 2, W1).
	 *
	 * Off, the agreement paths write Airtable and the school's agreement option, never the index row: the next
	 * sync brings the row. On, the first run rebuilds every option from its row, so a row behind its option would
	 * lock a settled school out, and nothing reads Airtable again to repair it. Three questions, asked in this
	 * order: a sync run in flight (stalled included, since it resumes); no complete read of the Institutions table
	 * in the last `MOVE_READ_MINUTES` (the index's own `read`, which only `write()` sets, and only a read of Airtable
	 * calls it: a run in site mode reads nothing and moves it not; `patch_by()` and `insert()` keep it); a row whose school's agreement
	 * option exists with an Airtable status that is not the row's agreement status, both trimmed.
	 *
	 * Asked by the settings screen's save that turns the setting on, and by nothing that turns it off or saves it
	 * already on. A write made another way (`WPCPM_Settings::patch()`, so `wp wpcredits setting`, or a direct
	 * option write) does not ask it.
	 *
	 * @return true|WP_Error `wpcpm_move_running`, `wpcpm_move_stale` or `wpcpm_move_behind`, with its sentence.
	 */
	public static function may_turn_on() {
		if ( WPCPM_Institutions_Sync::is_running() ) {
			return new WP_Error( 'wpcpm_move_running', __( 'The institutions\' record was not moved: the sync is running. Wait until it finishes, then save again.', 'wpcredits-program-manager' ) );
		}

		// The time the Institutions table was last read into this list, not the time of the last completed run.
		self::forget_cached();

		$read = (int) self::read()['read'];

		if ( $read <= 0 || time() - $read > self::MOVE_READ_MINUTES * 60 ) {
			return new WP_Error(
				'wpcpm_move_stale',
				sprintf(
					/* translators: %d: how many minutes old the last read of the Institutions table may be. */
					__( 'The institutions\' record was not moved: the site has not finished reading the Institutions table in the last %d minutes. Run the sync on Institutions > Sync and storage, then save again.', 'wpcredits-program-manager' ),
					self::MOVE_READ_MINUTES
				)
			);
		}

		$behind = array_values( self::behind_on_agreements() );
		$count  = count( $behind );

		if ( 0 === $count ) {
			return true;
		}

		if ( 1 === $count ) {
			return new WP_Error(
				'wpcpm_move_behind',
				sprintf(
					/* translators: %s: an institution's name. */
					__( 'The institutions\' record was not moved: the site\'s list is behind on the agreement of %s. Run the sync on Institutions > Sync and storage, then save again.', 'wpcredits-program-manager' ),
					$behind[0]
				)
			);
		}

		return new WP_Error(
			'wpcpm_move_behind',
			sprintf(
				/* translators: 1: how many institutions, 2: the names of the first five of them. */
				_n( 'The institutions\' record was not moved: the site\'s list is behind on the agreements of %1$d institutions (%2$s). Run the sync on Institutions > Sync and storage, then save again.', 'The institutions\' record was not moved: the site\'s list is behind on the agreements of %1$d institutions (%2$s). Run the sync on Institutions > Sync and storage, then save again.', $count, 'wpcredits-program-manager' ),
				$count,
				wp_sprintf_l( '%l', array_slice( $behind, 0, self::MOVE_NAMES ) )
			)
		);
	}

	/**
	 * The schools the site's list is behind on: those whose agreement option exists with an Airtable status that is not
	 * their row's agreement status, both trimmed, in the index's order. The switch's third question
	 * (`may_turn_on()`), and what is asked once more after the switch is saved.
	 *
	 * @return array<string, string> Record ID => the school's name, trimmed, or its record ID for a school with none.
	 */
	public static function behind_on_agreements() {
		// The table's copy, not this request's.
		self::forget_cached();

		$behind = array();

		foreach ( self::rows() as $record_id => $row ) {
			$record_id = (string) $record_id;
			$option    = WPCPM_Institution_Agreement::option( $record_id );

			if ( ! is_array( $option ) ) {
				continue;
			}

			$held   = isset( $option['airtable_status'] ) && is_scalar( $option['airtable_status'] ) ? trim( (string) $option['airtable_status'] ) : '';
			$listed = isset( $row['agreement']['status'] ) && is_scalar( $row['agreement']['status'] ) ? trim( (string) $row['agreement']['status'] ) : '';

			if ( $held !== $listed ) {
				$name                 = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
				$behind[ $record_id ] = '' !== $name ? $name : $record_id;
			}
		}

		return $behind;
	}

	/**
	 * The rows that are this institution, by name or by contact address: what the base was asked before
	 * the site kept the record (release 2), asked of the index instead.
	 *
	 * The rule: the row's name folded (`fold()`, the one fold the leads' search uses too, so a lead moved into the
	 * talks is the institution the queue said the approval would adopt: the owner's wave, round 2, L2) equals the name
	 * folded, or the row's contact address lowercase equals the address lowercase. Asked only in site mode (the
	 * approval's search and the queue's), so nothing changes while the setting is off. An empty name or
	 * address matches nothing, so a nameless application never adopts a nameless record. The index's
	 * order is kept, so "the first of them" is one row and always the same one.
	 *
	 * @param string $name  The institution's name, as typed.
	 * @param string $email The contact address.
	 * @return array[] Matching rows, keyed by record ID.
	 */
	public static function matching( $name, $email ) {
		$name    = self::fold( $name );
		$email   = self::lower( $email );
		$matches = array();

		if ( '' === $name && '' === $email ) {
			return $matches;
		}

		foreach ( self::rows() as $record_id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row_name  = isset( $row['name'] ) && is_scalar( $row['name'] ) ? self::fold( $row['name'] ) : '';
			$row_email = isset( $row['contact_email'] ) && is_scalar( $row['contact_email'] ) ? self::lower( $row['contact_email'] ) : '';

			if ( ( '' !== $name && $row_name === $name ) || ( '' !== $email && $row_email === $email ) ) {
				$matches[ (string) $record_id ] = $row;
			}
		}

		return $matches;
	}

	/**
	 * The block `WPCPM_Institution_Agreement::rebuild()` takes, from one row's agreement block and the
	 * Drive link, which the row does not hold (it says only whether there is one).
	 *
	 * The sync's records phase rebuilds every option from this, and in site mode it is the whole of
	 * what the gate is rebuilt from: the row, and the link kept in the institution's record.
	 *
	 * @param array  $row      An index row.
	 * @param string $document The Drive link, or ''.
	 * @return array
	 */
	public static function rebuild_block( array $row, $document ) {
		$block = self::shape( array_merge( $row, array( 'record_id' => '' ) ) )['agreement'];

		return array(
			'status'           => $block['status'],
			'kind'             => $block['kind'],
			'accepted_on'      => $block['accepted_on'],
			'signed_on'        => $block['signed_on'],
			'accepted_by'      => $block['accepted_by'],
			'document'         => trim( (string) $document ),
			'submitted_on'     => $block['submitted_on'],
			'template_version' => $block['template_version'],
		);
	}

	/**
	 * A school's name as two are compared, the one fold for the index's matching, the leads' search and their names
	 * taken (the owner's wave, round 2, L2): trimmed, runs of spaces as one, composed letters (NFC, where the intl
	 * extension offers it), lowercase.
	 *
	 * @param mixed $name A name.
	 * @return string
	 */
	public static function fold( $name ) {
		$name = is_scalar( $name ) ? trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) ) : '';

		if ( '' !== $name && function_exists( 'normalizer_normalize' ) ) {
			$normal = normalizer_normalize( $name, Normalizer::FORM_C );
			$name   = is_string( $normal ) ? $normal : $name;
		}

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * A value trimmed and lowercase, as an address is compared.
	 *
	 * @param mixed $value Candidate.
	 * @return string
	 */
	private static function lower( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value ) : strtolower( $value );
	}

	/**
	 * The stored envelope, or the empty shape when there is none worth reading.
	 *
	 * A version mismatch reads as absent on purpose: a row shape this code does not know
	 * is worse than no row, and the next sync writes a fresh copy anyway.
	 *
	 * @return array `array( 'v' => int, 'read' => int, 'rows' => array )`.
	 */
	public static function read() {
		$empty  = array(
			'v'    => self::VERSION,
			'read' => 0,
			'rows' => array(),
		);
		$stored = get_option( self::OPT_NAME );

		if ( ! is_array( $stored ) || ! isset( $stored['v'] ) || self::VERSION !== (int) $stored['v'] ) {
			return $empty;
		}

		return array(
			'v'    => self::VERSION,
			'read' => isset( $stored['read'] ) ? (int) $stored['read'] : 0,
			'rows' => ( isset( $stored['rows'] ) && is_array( $stored['rows'] ) ) ? $stored['rows'] : array(),
		);
	}

	/**
	 * Drop this request's copy of the index, so the next read is the table's.
	 *
	 * The option is read through the options cache, which holds what this request read first for the
	 * rest of it. A read under a lock, after another request may have written the index, has to be the
	 * table's, or it is the copy from before that write.
	 *
	 * WordPress asks two lists before the option's own copy: the names it knows absent (`notoptions`) and the
	 * options loaded at the start (`alloptions`). A list that names the index is dropped whole, or one another request
	 * published, from a read made while there was no index or an older one, would answer in the table's place.
	 * WordPress builds it from the table again on later reads. A list that does not name the index is left alone.
	 *
	 * A list is never written back with the name taken out: another request may change another option between the read
	 * of the list and that write, and the write would put that option's older value, or its absence, back.
	 */
	public static function forget_cached() {
		wp_cache_delete( self::OPT_NAME, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $list ) {
			$cached = wp_cache_get( $list, 'options' );

			if ( is_array( $cached ) && array_key_exists( self::OPT_NAME, $cached ) ) {
				wp_cache_delete( $list, 'options' );
			}
		}
	}

	/**
	 * Every row, keyed by Airtable record ID.
	 *
	 * @return array
	 */
	public static function rows() {
		$index = self::read();

		return $index['rows'];
	}

	/**
	 * One institution's row, or null when the index does not hold it.
	 *
	 * A malformed ID is null without a lookup: the rows are keyed by record ID, and an
	 * empty key would otherwise be one more place where "nothing" could match something.
	 *
	 * @param string $record_id Airtable record ID.
	 * @return array|null
	 */
	public static function row( $record_id ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return null;
		}

		$record_id = trim( (string) $record_id );
		$rows      = self::rows();

		return isset( $rows[ $record_id ] ) && is_array( $rows[ $record_id ] ) ? $rows[ $record_id ] : null;
	}

	/**
	 * Whether the index holds this institution.
	 *
	 * @param string $record_id Airtable record ID.
	 * @return bool
	 */
	public static function has( $record_id ) {
		return null !== self::row( $record_id );
	}

	/**
	 * Replace the whole index.
	 *
	 * The sync's only write, made once after the last page has been read, so a run that
	 * fails halfway leaves the previous index in place rather than half of a new one.
	 * Rows without a well-formed record ID are dropped: they could never be looked up.
	 * The sync remembers its test institutions (`WPCPM_Test_Institutions::remember()`) just before this write.
	 *
	 * @param array $rows Rows, keyed by or carrying their record ID.
	 * @param int   $read Unix time the table was read.
	 */
	public static function write( array $rows, $read ) {
		$clean = array();

		foreach ( $rows as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			if ( empty( $row['record_id'] ) && is_string( $key ) ) {
				$row['record_id'] = $key;
			}

			$row = self::shape( $row );

			if ( '' === $row['record_id'] ) {
				continue;
			}

			$clean[ $row['record_id'] ] = $row;
		}

		update_option(
			self::OPT_NAME,
			array(
				'v'    => self::VERSION,
				'read' => (int) $read,
				'rows' => $clean,
			),
			false
		);
	}

	/**
	 * Add or replace one row, keeping the read time.
	 *
	 * For the approval handler, which needs the new institution in the index before it
	 * can attach an account to it and cannot wait for the institutions sync, and for a lead's
	 * promotion (release 2). The read time is the table's, not this row's: the rest of the index
	 * is still as old as it was.
	 *
	 * **Under the patches' lock** (release 2, Task 14's fix round): the whole index is read and written
	 * back, so it is read from the table and not this request's copy, under `OPT_LOCK`, as `patch_by()`
	 * does; a patch landing meanwhile is kept. A lock it cannot take after the short wait is an insert not
	 * made, said false, unless the caller asks for the unlocked write this always made before
	 * (`$or_unlocked`, the approval's, which must not start refusing over it): that write is then made
	 * and the record ID logged.
	 *
	 * @param array $row         The row.
	 * @param bool  $or_unlocked Whether a lock that cannot be taken falls back to the unlocked write.
	 * @return bool Whether the index holds the row as it was given, read back from the table after the write; false
	 *              for a row with no record ID, for a lock not taken and for a write the table did not keep.
	 */
	public static function insert( array $row, $or_unlocked = false ) {
		$row = self::shape( $row );

		if ( '' === $row['record_id'] ) {
			return false;
		}

		$token = self::take_lock();

		if ( '' === $token ) {
			if ( ! $or_unlocked ) {
				return false;
			}

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A write made without the lock is said where an operator reads it; only the record ID, never a name.
			error_log( 'WPCredits Program Manager: the institutions index was written without its lock for ' . $row['record_id'] );
			self::forget_cached();

			return self::insert_unlocked( $row );
		}

		$held = false;

		try {
			self::forget_cached();

			$held = self::insert_unlocked( $row );
		} finally {
			WPCPM_Lock::release( self::OPT_LOCK, $token );
		}

		return $held;
	}

	/**
	 * The write `insert()` makes: the index as read, with the row added or replaced.
	 *
	 * @param array $row The row, shaped, with a record ID.
	 * @return bool Whether the table holds the row afterwards.
	 */
	private static function insert_unlocked( array $row ) {
		$index                              = self::read();
		$index['rows'][ $row['record_id'] ] = $row;

		update_option( self::OPT_NAME, $index, false );

		return self::holds( $row['record_id'], $row );
	}

	/**
	 * Whether the table holds one row as it was just written: the index read again from the table, not from this
	 * request's copy.
	 *
	 * The site keeps the record of institutions, so a write the database refused or dropped is repaired from nowhere
	 * else; `update_option()` also answers false for a value that did not change. The read back is the one answer
	 * that is true in both cases.
	 *
	 * The two rows are compared by value and by type (`same_stored()`). A healthy write is never refused by that:
	 * the row handed in is the shaped one, every cell a string or true or false, and it is the one just stored; the
	 * table hands an array back from its serialized text with every type as it was.
	 *
	 * @param string $record_id The row's record ID.
	 * @param array  $row       The row as it was written, shaped.
	 * @return bool
	 */
	private static function holds( $record_id, array $row ) {
		self::forget_cached();

		$index = self::read();

		return isset( $index['rows'][ $record_id ] ) && is_array( $index['rows'][ $record_id ] ) && self::same_stored( $index['rows'][ $record_id ], $row );
	}

	/**
	 * Whether two values are the same as stored: the same keys holding the same values of the same types, at every
	 * depth, in any order of keys.
	 *
	 * The type counts, because two strings that read as one number are two values here ("01" and "1" are two template
	 * versions) and a loose comparison takes them for one: a refused change from one to the other would read as kept.
	 * The order of keys does not count: it says nothing of what a row holds.
	 *
	 * @param mixed $one   A value.
	 * @param mixed $other Another.
	 * @return bool
	 */
	private static function same_stored( $one, $other ) {
		if ( ! is_array( $one ) || ! is_array( $other ) ) {
			return $one === $other;
		}

		if ( count( $one ) !== count( $other ) ) {
			return false;
		}

		foreach ( $one as $key => $value ) {
			if ( ! array_key_exists( $key, $other ) || ! self::same_stored( $value, $other[ $key ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Change a few keys of one row in place, keeping the read time and every other key.
	 *
	 * For a school's details corrected on the site (`WPCPM_Institution_Details::write()`), once
	 * Airtable has taken the same change: the row follows at once instead of waiting for the next
	 * sync, which would write it again from the base and find nothing to disagree about. The read time
	 * is the table's, and one row moving does not make the rest of the table any newer.
	 *
	 * **Only a row the index holds.** A patch never makes a row (that is `insert()`'s, for an
	 * approval), and an index of another version reads as empty (`read()`), so a patch on one finds no
	 * row and writes nothing, rather than graft a row onto a shape this code does not know. A key
	 * outside the row's contract is dropped, and `record_id` cannot be changed: the row stays the one it
	 * is. The new row is shaped as every write shapes it, so a value is typed and nothing else rides in.
	 *
	 * **One patch at a time.** A patch reads the whole index and writes it back, so two at once, of two
	 * schools, would each write the copy it read and drop the other's row. It reads and writes under a
	 * short lock of its own (`OPT_LOCK`, through `WPCPM_Lock`), reading the table and not this request's
	 * copy once it holds it. A lock it cannot take after a short wait (`LOCK_TRIES` asks, `LOCK_PAUSE`
	 * apart) is a patch not made, said as a row the index does not hold is: the change is in Airtable
	 * already, and the next sync brings it here.
	 *
	 * **A sync reading meanwhile.** The institutions sync writes the whole index from what it read of the
	 * base, and a tick that read the table before this patch writes the old values after it. So a patch
	 * made while a tick holds the sync's lock asks for one more run a few minutes later
	 * (`WPCPM_Institutions_Sync::read_again_soon()`), which reads the change from the base.
	 *
	 * @param string $record_id Airtable record ID.
	 * @param array  $fields    Keys of `empty_row()` and their new values.
	 * @return bool Whether the index held the row, and so changed it; false too when the lock could not
	 *              be taken.
	 */
	public static function patch( $record_id, array $fields ) {
		return self::patch_by(
			$record_id,
			static function () use ( $fields ) {
				return $fields;
			}
		);
	}

	/**
	 * `patch()`, with the keys worked out from the row as the table holds it, under the patch's own lock.
	 *
	 * For a change that depends on the row it lands on (Institutions off Airtable, release 2): the agreement
	 * path merges its cells into the row's agreement block and moves the stage only forward
	 * (`WPCPM_Institution_Agreement::keep_index()`), so it has to read the row it writes, and read it under the
	 * lock, or a patch made between its read and its write would be lost. `$change` is handed the row, shaped,
	 * and answers the keys to change, as `patch()` takes them; it writes nothing itself. Answered as `patch()`
	 * answers: false for a row the index does not hold and for a lock that could not be taken.
	 *
	 * @param string   $record_id Airtable record ID.
	 * @param callable $change    `function ( array $row ): array`, the keys of `empty_row()` to change.
	 * @return bool
	 */
	public static function patch_by( $record_id, callable $change ) {
		if ( ! WPCPM_Mentors_Sync::is_record_id( $record_id ) ) {
			return false;
		}

		$record_id = trim( (string) $record_id );
		$token     = self::take_lock();

		if ( '' === $token ) {
			return false;
		}

		$patched = false;

		try {
			self::forget_cached();

			$index = self::read();

			if ( isset( $index['rows'][ $record_id ] ) && is_array( $index['rows'][ $record_id ] ) ) {
				$row    = $index['rows'][ $record_id ];
				$fields = (array) call_user_func( $change, self::shape( array_merge( $row, array( 'record_id' => $record_id ) ) ) );

				foreach ( array_intersect_key( $fields, self::empty_row() ) as $key => $value ) {
					if ( 'record_id' !== $key ) {
						$row[ $key ] = $value;
					}
				}

				$row['record_id']            = $record_id;
				$index['rows'][ $record_id ] = self::shape( $row );

				update_option( self::OPT_NAME, $index, false );

				$patched = self::holds( $record_id, $index['rows'][ $record_id ] );
			}
		} finally {
			WPCPM_Lock::release( self::OPT_LOCK, $token );
		}

		if ( $patched ) {
			WPCPM_Institutions_Sync::read_again_soon();
		}

		return $patched;
	}

	/**
	 * Take the lock a patch reads and writes under, asking again a few times while another holds it.
	 *
	 * Another patch holds it for one read and one write, so a short wait is enough; a lock that stays held
	 * past it is a request that died holding it, and is taken over once its `LOCK_TTL` has passed.
	 *
	 * @return string The token `WPCPM_Lock::release()` takes, or '' when the lock could not be taken.
	 */
	private static function take_lock() {
		$tries = 0;

		while ( true ) {
			$token = WPCPM_Lock::take( self::OPT_LOCK, self::LOCK_TTL );
			++$tries;

			if ( '' !== $token || $tries >= self::LOCK_TRIES ) {
				return $token;
			}

			usleep( self::LOCK_PAUSE );
		}
	}

	/**
	 * The institutions a public form may offer, as record ID => the label to show, A to Z.
	 *
	 * One reader for every form that asks a person to name their institution: the student
	 * registration form since 1.123.54 and the mentor application form since 1.123.67
	 * (WordPress/WPCredits#302). Two copies of this rule is how one form comes to offer a school
	 * the other refuses, and the submit checks the posted record against the same list, so the
	 * rule has to be the one the page drew.
	 *
	 * A test institution is offered only when `$with_tests` says so, which the forms pass for an
	 * Administrator alone, and then it is labeled as one: a live test of a public form needs the
	 * shared test institution, and nobody else is offered it at any stage.
	 *
	 * @param string[] $stages      The stages an institution must be at to be offered.
	 * @param bool     $with_tests  Whether every test institution the index holds is added, marked.
	 * @return array<string, string>
	 */
	public static function offered_to_forms( array $stages, $with_tests ) {
		$wanted = array();

		foreach ( $stages as $stage ) {
			if ( is_scalar( $stage ) && '' !== trim( (string) $stage ) ) {
				$wanted[] = trim( (string) $stage );
			}
		}

		$names = array();
		$shown = array();

		foreach ( self::rows() as $id => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'], $row['stage'] ) || ! is_scalar( $row['name'] ) || ! is_scalar( $row['stage'] ) ) {
				continue;
			}

			$name = trim( (string) $row['name'] );

			if ( '' === $name ) {
				continue;
			}

			if ( WPCPM_Test_Institutions::is_test( $name ) ) {
				// Only an Administrator is offered one, at any stage.
				if ( ! $with_tests ) {
					continue;
				}

				$shown[ (string) $id ] = WPCPM_Test_Institutions::label( $name, $name );
			} elseif ( in_array( trim( (string) $row['stage'] ), $wanted, true ) ) {
				$shown[ (string) $id ] = $name;
			} else {
				continue;
			}

			$names[ (string) $id ] = $name;
		}

		// A to Z without regard to case, the record ID breaking a tie: `array_multisort()` and not a
		// `usort()` that keeps equal names in whatever order it likes.
		$ids   = array_map( 'strval', array_keys( $names ) );
		$lower = array_map( 'mb_strtolower', array_values( $names ) );

		array_multisort( $lower, SORT_ASC, SORT_STRING, $ids, SORT_ASC, SORT_STRING );

		$sorted = array();

		foreach ( $ids as $id ) {
			$sorted[ $id ] = $shown[ $id ];
		}

		return $sorted;
	}

	/**
	 * The rows grouped by stage, in pipeline order.
	 *
	 * The order is the agreement's `STAGE_ORDER` (the path a partnership takes), then the
	 * three terminal stages, then any stage the base has since added, then the records with
	 * no stage at all. Only stages with at least one row are present, so a screen never
	 * prints an empty heading. Within a stage the sync's order is kept.
	 *
	 * @return array<string, array>
	 */
	public static function by_stage() {
		$groups = array();

		foreach ( self::rows() as $row ) {
			$stage = isset( $row['stage'] ) ? (string) $row['stage'] : '';

			if ( ! isset( $groups[ $stage ] ) ) {
				$groups[ $stage ] = array();
			}

			$groups[ $stage ][ $row['record_id'] ] = $row;
		}

		$ordered = array();

		foreach ( array_merge( WPCPM_Institution_Agreement::STAGE_ORDER, WPCPM_Institution_Agreement::TERMINAL_STAGES ) as $stage ) {
			if ( isset( $groups[ $stage ] ) ) {
				$ordered[ $stage ] = $groups[ $stage ];
				unset( $groups[ $stage ] );
			}
		}

		// A stage neither list names is one the base grew after this shipped. Listed, not
		// hidden, after the known ones and before the empty group, in a stable order.
		$unknown = array_keys( $groups );
		sort( $unknown, SORT_STRING );

		foreach ( $unknown as $stage ) {
			if ( '' !== $stage ) {
				$ordered[ $stage ] = $groups[ $stage ];
			}
		}

		if ( isset( $groups[''] ) ) {
			$ordered[''] = $groups[''];
		}

		return $ordered;
	}

	/**
	 * Bring a row to the contract's shape: every key present, nothing else, scalars typed.
	 *
	 * The agreement block is rebuilt key by key for the same reason the row is: a caller
	 * that hands over a raw Airtable cell or a key from another table must not be able to
	 * smuggle it into an option every manager screen reads.
	 *
	 * @param array $row A row in any state of completeness.
	 * @return array
	 */
	private static function shape( array $row ) {
		$empty = self::empty_row();
		$clean = array();

		foreach ( $empty as $key => $default ) {
			if ( 'agreement' === $key ) {
				$given = ( isset( $row['agreement'] ) && is_array( $row['agreement'] ) ) ? $row['agreement'] : array();
				$block = array();

				foreach ( $default as $sub => $sub_default ) {
					$block[ $sub ] = is_bool( $sub_default )
						? ! empty( $given[ $sub ] )
						: ( isset( $given[ $sub ] ) && is_scalar( $given[ $sub ] ) ? (string) $given[ $sub ] : '' );
				}

				$clean['agreement'] = $block;
				continue;
			}

			if ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $row[ $key ] );
				continue;
			}

			$clean[ $key ] = ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ) ? (string) $row[ $key ] : '';
		}

		$clean['record_id'] = WPCPM_Mentors_Sync::is_record_id( $clean['record_id'] ) ? trim( $clean['record_id'] ) : '';

		return $clean;
	}
}
