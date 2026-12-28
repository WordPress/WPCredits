<?php
/**
 * The Students Reports files, fetched while their links hold (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thirteen Students Reports columns hold files, and Airtable's links to them expire within hours, so a file is
 * listed in the tick whose read gave its link and fetched in that same tick, never from a saved read (design 7.2).
 *
 * **Listed, then fetched.** `list_page()` records each attachment of a page of rows in `OPT` under its Airtable
 * attachment ID: the row's record ID, the column, the link, and the attachment's own file name, type and size,
 * nothing more of the row. `fetch_listed()` then fetches each listed file not yet stored while the deadline holds:
 * an image through `WPCPM_Image_Upload` (private, under a generated name, author 0), any other file through
 * `WPCPM_Private_Files::store()`, encrypted at rest. The attachment ID is the key, so a file is fetched once.
 *
 * **A refusal is kept with why** and tried again only when a later `list_page()` gives the attachment a fresh
 * link: the old one has most likely expired, and asking it again would fail the same way. A failed entry keeps no
 * link, only the link's sha256 (`tried`), so the same link listed again is told from a fresh one (item 167).
 *
 * **An outside address, fetched as one.** Each file is a GET through `wp_safe_remote_get()`, which refuses an
 * address on the site's own network, over https only, from Airtable's attachment hosts only (`dl.airtable.com`, or
 * a host ending with `.airtableusercontent.com`; any other is refused as `host`, nothing requested), with a timeout
 * and a size limit. The request follows no redirect itself: the class follows one, three at most, each next address
 * held to the same rule (another host or plain http fails as `host`, never requested; a fourth fails as
 * `redirects`), streamed into a temporary file that is removed on every path, success and failure alike.
 *
 * **Never on a rehearsal or development copy.** `may_fetch()` answers false where
 * `WPCPM_Institutions_Move::rehearsal()` answers true; there every listed file stays listed and none is stored.
 *
 * **The account's own screenshots** (`WPCPM_Student_Report_Form::META_IMAGES`) are read and answered by column by
 * `copy_account_images()`, and left in place on the account (I12): nothing here writes an account's meta. One
 * enrollment's screenshots are read from its `files` by `images_of()`, for the Student Report Card once the site keeps
 * the record.
 *
 * **An archive copy keeps long sides:** up to 8000 pixels a side and 16,000,000 in all, where a student's live
 * upload is held to 4000. A stale temporary file of this class's own is swept at the start of each fetch.
 *
 * **One writer, never from an old copy.** Every change to `OPT` is made under the lock `LOCK`, entry by entry, on
 * the option read afresh from the table once the lock is held (`modify()`), then written, and the lock let go in
 * `finally`: nothing is written from a copy read before the lock was taken, so a sync that ran across an erasure
 * cannot put back an entry the erasure forgot. `list_page()` and `fetch_listed()` are two of its callers and the
 * privacy eraser (`WPCPM_People_Privacy`) the third, through `with_lock()` and `forget_entries()`. The lock is taken
 * with a short wait (`LOCK_WAIT`); still held, `list_page()` writes nothing and answers false, so its caller lists
 * that page again (the sync keeps its offset and reads it on its next tick), and `fetch_listed()` deletes the file it has just stored and stops, so the entry waits for the next run.
 * The lock is the innermost one of the plugin: nothing in this class, and nothing run under `with_lock()`, takes a
 * person's, an address's or a mentor's lock while it is held.
 *
 * **A lease, kept or lost.** The lock holds for `LOCK_TTL` seconds, and a request that works longer would lose it to
 * the next. So the holder's token is kept and moved on (`renew()`, by the lock's own `extend`) right before every write of
 * the list, and by the eraser between its file deletions; a row that no longer holds the token means the lock is
 * another request's, and nothing is written: the caller is answered as for a lock held by another. Being inside
 * `with_lock()` is never taken for holding the lock.
 *
 * **Nothing of an erased record is listed or fetched again.** Under the lock, `list_page()` adds or refreshes no
 * entry whose Students Reports row is held by an enrollment erased whole or carrying an erasure mark
 * (`WPCPM_People_Privacy::erased_rows()`, one query a page), and `fetch_listed()` deletes the file it has just stored,
 * and writes nothing, when its fresh read no longer holds the entry or holds it for such a row.
 *
 * Storage is the one option `OPT`, written with autoload off; it holds no answer and no note. No email, no
 * Airtable request, no account changed; nothing is deleted while it works but a file fetched for an entry that was
 * forgotten meanwhile. `delete_all()`, for uninstall only, forgets the stored files other than images and removes the
 * option; the images stay in the Media Library.
 */
final class WPCPM_People_Files {

	/** The files listed and stored: Airtable attachment ID => entry. */
	const OPT = 'wpcpm_people_files';

	/**
	 * The lock the list is written under. Its name starts with `wpcpm_people_`, the prefix `uninstall.php` sweeps, so a
	 * row a request left behind goes with the option.
	 */
	const LOCK = 'wpcpm_people_files_lock';

	/**
	 * How long the lock holds at most, in seconds: a holder's work is a read and a write of one option, or one
	 * enrollment's files deleted, and a request that dies holding it must not block the list for long.
	 */
	private const LOCK_TTL = 60;

	/**
	 * How long a request waits for the lock, in seconds. A holder's work is milliseconds, so two seconds rides out
	 * a normal hold; it is no longer because the sync runs in a tick with a deadline and an Administrator's erasure
	 * in a page request, and neither may be held up for a slow one. A request that still finds it held does not write
	 * and says so, and the work waits for the next run.
	 */
	private const LOCK_WAIT = 2;

	/** The pause between two tries for the lock, in microseconds. */
	private const LOCK_STEP = 50000;

	/**
	 * How many `with_lock()` calls of this request are open: above 0, this request holds the lock.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * The token of the lock this request holds while `$depth` is above 0: what the lock's own `take` answered, moved on
	 * by each `renew()`.
	 *
	 * @var string
	 */
	private static $token = '';

	/**
	 * The Students Reports attachment columns, byte for byte as Airtable names them (the refreshed
	 * `bin/fixtures/reports-table-fields.json`, its `all_types` of type `multipleAttachments`).
	 */
	private const COLUMNS = array(
		'Dev-Basic-Mod-1-Query Monitor panel ',
		'Dev-Basic-Mod-1-local-site',
		'Dev-Basic-Mod-1-wp-config.php debug settings',
		'Practical: Apply Custom CSS in the Site Editor - Screenshot',
		'Practical: Change Your Site’s Global Styles - After Screenshot',
		'Practical: Change Your Site’s Global Styles - Before Screenshot',
		'Practical: Duplicate & Explore WP Design Library - image',
		'Practical: Landing Page with Layout Blocks - Screenshot',
		'Practical: Local WordPress Environment for Design Testing - Screenshot',
		'Practical: Style Book - Screenshot',
		'Practical: Submit a Custom Block Pattern - Screenshot',
		'Practical: Test Your Site for Accessibility - Part 1 - Screenshot',
		'Practical: Test Your Site for Accessibility - Part 2 - Screenshot',
	);

	/** Airtable's one attachment host by its whole name; the other hosts end with `HOST_SUFFIX`. */
	private const HOST = 'dl.airtable.com';

	/** The end of the name of every other Airtable attachment host. */
	private const HOST_SUFFIX = '.airtableusercontent.com';

	/** The redirects a fetch follows at most, each to Airtable's hosts over https; a fourth fails as `redirects`. */
	private const MAX_REDIRECTS = 3;

	/** An Airtable attachment ID. */
	private const ATTACHMENT_PATTERN = '/\Aatt[A-Za-z0-9]{14}\z/';

	/** The largest file fetched, in bytes: 10 MB. */
	private const MAX_BYTES = 10485760;

	/** The longest a single fetch may take, in seconds. */
	private const TIMEOUT = 15;

	/** The start of each temporary file's name, under the site's temporary directory. */
	private const TEMP_PREFIX = 'wpcpm-people-file-';

	/** A temporary file of this class older than this, in seconds, was left by a request that died: swept. */
	private const TEMP_AGE = 3600;

	/**
	 * The longest side of an image kept, in pixels. A student's live upload is held to the image handler's
	 * 4000; an archive copy is not, so a full-page screenshot or a capture from a 5K display is kept.
	 */
	private const MAX_SIDE = 8000;

	/** The most pixels an image kept may hold in all, refused before it is re-saved: a large canvas costs memory. */
	private const MAX_PIXELS = 16000000;

	/**
	 * The 13 Students Reports attachment columns.
	 *
	 * @return string[]
	 */
	public static function file_columns(): array {
		return self::COLUMNS;
	}

	/**
	 * Whether this copy of the site fetches files: never on a rehearsal or development copy, read as the
	 * institutions move reads it (the environment `local` or `development`).
	 *
	 * @return bool
	 */
	public static function may_fetch(): bool {
		return ! WPCPM_Institutions_Move::rehearsal();
	}

	/**
	 * Record each attachment of a page of Students Reports rows, under its attachment ID.
	 *
	 * A listed attachment that is not stored and comes with a new link takes the new link, and a refusal it
	 * carried is cleared, so the next `fetch_listed()` tries it again. A stored one is left as it is. Only the
	 * columns of `file_columns()` are read; an attachment with no attachment ID of Airtable's shape is skipped.
	 *
	 * The page is applied to the list read afresh under the lock (`modify()`), and an attachment of a row held by an
	 * enrollment erased whole or carrying an erasure mark (`WPCPM_People_Privacy::erased_rows()`, one query for the
	 * page) is neither added nor refreshed. With the lock still held after its wait, or lost before the write, nothing is
	 * written and `false` is answered, which no page ever answers otherwise: the caller lists that page again.
	 *
	 * @param array $rows A page of Students Reports records, each `id` and `fields`.
	 * @return int|false How many attachments were new, or false when the lock was not this request's and nothing was
	 *                   written.
	 */
	public static function list_page( array $rows ) {
		$found = array();

		foreach ( $rows as $index => $record ) {
			if ( ! is_array( $record ) || ! isset( $record['fields'] ) || ! is_array( $record['fields'] ) ) {
				continue;
			}

			$row = isset( $record['id'] ) ? (string) $record['id'] : (string) $index;

			foreach ( self::COLUMNS as $column ) {
				if ( ! isset( $record['fields'][ $column ] ) || ! is_array( $record['fields'][ $column ] ) ) {
					continue;
				}

				foreach ( $record['fields'][ $column ] as $attachment ) {
					$id = is_array( $attachment ) && isset( $attachment['id'] ) && is_string( $attachment['id'] ) ? $attachment['id'] : '';

					if ( ! preg_match( self::ATTACHMENT_PATTERN, $id ) ) {
						continue;
					}

					$found[] = array(
						'id'     => $id,
						'row'    => $row,
						'column' => $column,
						'link'   => isset( $attachment['url'] ) && is_string( $attachment['url'] ) ? $attachment['url'] : '',
						'name'   => isset( $attachment['filename'] ) && is_scalar( $attachment['filename'] ) ? (string) $attachment['filename'] : '',
						'type'   => isset( $attachment['type'] ) && is_scalar( $attachment['type'] ) ? strtolower( (string) $attachment['type'] ) : '',
						'size'   => isset( $attachment['size'] ) ? (int) $attachment['size'] : 0,
					);
				}
			}
		}

		if ( array() === $found ) {
			return 0;
		}

		$done = self::modify(
			static function ( array &$all ) use ( $found ) {
				$held = self::held_rows( array_values( array_unique( array_column( $found, 'row' ) ) ) );
				$new  = 0;

				foreach ( $found as $item ) {
					if ( in_array( $item['row'], $held, true ) ) {
						continue;
					}

					$id   = $item['id'];
					$link = $item['link'];

					if ( ! isset( $all[ $id ] ) ) {
						$all[ $id ] = array(
							'row'    => $item['row'],
							'column' => $item['column'],
							'link'   => $link,
							'name'   => $item['name'],
							'type'   => $item['type'],
							'size'   => $item['size'],
						);

						++$new;
						continue;
					}

					// A failed entry keeps only the sha256 of the link it failed at: the same link again is not tried.
					if ( isset( $all[ $id ]['stored'] ) || ( isset( $all[ $id ]['link'] ) && $all[ $id ]['link'] === $link ) || ( isset( $all[ $id ]['failed'], $all[ $id ]['tried'] ) && hash( 'sha256', $link ) === $all[ $id ]['tried'] ) ) {
						continue;
					}

					$all[ $id ]['link'] = $link;
					unset( $all[ $id ]['failed'], $all[ $id ]['tried'] );
				}

				return $new;
			}
		);

		return $done['held'] ? (int) $done['value'] : false;
	}

	/**
	 * Fetch and store each listed file that is neither stored nor refused, while the deadline holds.
	 *
	 * Nothing is fetched when `may_fetch()` is false, nor while the old base is closed (`WPCPM_Airtable::is_closed()`):
	 * the files stay listed. Each file is fetched outside the lock and its result applied
	 * right after, entry by entry, to the list read afresh under the lock (`modify()`), so a tick stopped part way
	 * keeps what it stored. An entry that read afresh is gone, is stored already, or is held by an enrollment erased whole
	 * or carrying an erasure mark (`WPCPM_People_Privacy::erased_rows()`) takes nothing: the file just stored is deleted
	 * (an image attachment for good, a private file through `WPCPM_Private_Files::forget()`) and nothing is written. A
	 * refusal is applied only to the entry that still holds the link it was refused at; one a listing gave a fresher
	 * link meanwhile waits for it. The lock still held after its wait, the file just stored is deleted and the call
	 * stops: the entry waits for the next run.
	 *
	 * @param float|int $deadline A `microtime( true )` to stop at; 0 for none.
	 * @return array `fetched`, `failed` (this call's) and `left` (listed files still waiting for a fetch).
	 */
	public static function fetch_listed( $deadline ): array {
		self::sweep();

		$all      = self::all();
		$deadline = (float) $deadline;
		$fetched  = 0;
		$failed   = 0;

		if ( self::may_fetch() ) {
			foreach ( array_keys( $all ) as $id ) {
				if ( ! self::waiting( $all[ $id ] ) ) {
					continue;
				}

				if ( WPCPM_Airtable::is_closed() || ( $deadline > 0 && microtime( true ) >= $deadline ) ) {
					break;
				}

				$link   = isset( $all[ $id ]['link'] ) ? (string) $all[ $id ]['link'] : '';
				$stored = self::fetch( (string) $id, $all[ $id ], $deadline );

				$done = self::modify(
					static function ( array &$fresh ) use ( $id, $link, $stored ) {
						return self::apply_fetched( $fresh, (string) $id, $link, $stored );
					}
				);

				if ( ! $done['held'] ) {
					self::discard( $stored );
					break;
				}

				if ( 'stored' === $done['value'] ) {
					++$fetched;
				} elseif ( 'failed' === $done['value'] ) {
					++$failed;
				}
			}
		}

		$left = 0;

		foreach ( self::listed() as $entry ) {
			if ( self::waiting( $entry ) ) {
				++$left;
			}
		}

		return array(
			'fetched' => $fetched,
			'failed'  => $failed,
			'left'    => $left,
		);
	}

	/**
	 * Run a piece of work with the files lock held, taken with a short wait and let go in `finally`.
	 *
	 * Whatever the work writes to `OPT` is the writer's own (`forget_entries()`), which takes no second lock when
	 * called inside: this request already holds it, and it is asked again each time that the row still holds this
	 * request's token (`renew()`), the lease moved on. The work may read and delete files, but takes no person's,
	 * address's or mentor's lock: this one is the innermost.
	 *
	 * @param callable $work What to run.
	 * @return array `held` (false when the lock stayed held by another request, or was lost to one inside, the work not
	 *               run) and `value`, what the work returned.
	 */
	public static function with_lock( callable $work ): array {
		if ( self::$depth > 0 ) {
			// Holding the lock is not a count of calls: the row must still be this request's.
			if ( ! self::renew() ) {
				return array(
					'held'  => false,
					'value' => null,
				);
			}

			return array(
				'held'  => true,
				'value' => $work(),
			);
		}

		$token = self::take();

		if ( '' === $token ) {
			return array(
				'held'  => false,
				'value' => null,
			);
		}

		self::$token = $token;
		++self::$depth;

		try {
			$value = $work();
		} finally {
			--self::$depth;
			WPCPM_Lock::release( self::LOCK, self::$token );
			self::$token = '';
		}

		return array(
			'held'  => true,
			'value' => $value,
		);
	}

	/**
	 * Whether this request holds the lock inside a `with_lock()`, and holds it for another `LOCK_TTL`: the row is moved
	 * on only while it still holds this request's token. False once the lock ran out and another request took it, or
	 * outside `with_lock()`; whoever is told so writes nothing more of the list.
	 *
	 * @return bool
	 */
	public static function renew(): bool {
		if ( self::$depth <= 0 || '' === self::$token ) {
			return false;
		}

		$next = WPCPM_Lock::extend( self::LOCK, self::$token, self::LOCK_TTL );

		if ( '' === $next ) {
			return false;
		}

		self::$token = $next;

		return true;
	}

	/**
	 * Whether a `with_lock()` of this request is open.
	 *
	 * @return bool
	 */
	public static function holding(): bool {
		return self::$depth > 0;
	}

	/**
	 * Entries forgotten by their IDs, on a fresh read of the list under the lock, then written and read again.
	 *
	 * @param string[] $ids The attachment IDs of the entries.
	 * @return bool True when none of them is still listed afterwards; false when one is, or the lock stayed held by
	 *              another request and nothing was written.
	 */
	public static function forget_entries( array $ids ): bool {
		if ( array() === $ids ) {
			return true;
		}

		$flip = array_flip( $ids );
		$done = self::modify(
			static function ( array &$all ) use ( $flip ) {
				$all = array_diff_key( $all, $flip );

				return true;
			}
		);

		return $done['held'] && array() === array_intersect_key( self::listed(), $flip );
	}

	/**
	 * The list as the table holds it, past every copy this request holds: its entry in the object cache, and its place
	 * in WordPress's lists of options known absent and of options loaded at the start.
	 *
	 * @return array Attachment ID => entry.
	 */
	public static function listed(): array {
		wp_cache_delete( self::OPT, 'options' );

		foreach ( array( 'notoptions', 'alloptions' ) as $group ) {
			$cached = wp_cache_get( $group, 'options', true );

			if ( is_array( $cached ) && array_key_exists( self::OPT, $cached ) ) {
				unset( $cached[ self::OPT ] );
				wp_cache_set( $group, $cached, 'options' );
			}
		}

		return self::all();
	}

	/**
	 * The stored files of a row's cells, by column, for an enrollment's `_wpcpm_enr_files`.
	 *
	 * An attachment not stored is left out, and so is a column with none stored. With `$author` above 0, a
	 * stored image whose attachment has no author (0) is given that author; one with an author is left alone.
	 *
	 * @param array $cells  A Students Reports row's cells.
	 * @param int   $author The student's account, or 0.
	 * @return array Column => list of stored entries.
	 */
	public static function for_cells( array $cells, $author = 0 ): array {
		$all    = self::all();
		$author = (int) $author;
		$out    = array();

		foreach ( self::COLUMNS as $column ) {
			if ( ! isset( $cells[ $column ] ) || ! is_array( $cells[ $column ] ) ) {
				continue;
			}

			foreach ( $cells[ $column ] as $attachment ) {
				$id = is_array( $attachment ) && isset( $attachment['id'] ) && is_string( $attachment['id'] ) ? $attachment['id'] : '';

				if ( '' === $id || ! isset( $all[ $id ]['stored'] ) || ! is_array( $all[ $id ]['stored'] ) ) {
					continue;
				}

				$entry = $all[ $id ]['stored'];

				if ( $author > 0 && isset( $entry['attachment'] ) ) {
					self::give_author( (int) $entry['attachment'], $author );
				}

				$out[ $column ][] = $entry;
			}
		}

		return $out;
	}

	/**
	 * The account's own screenshots, by column, in the shape of a stored image. Nothing is written on the
	 * account: its map stays where it is (I12).
	 *
	 * @param int $user_id The account.
	 * @return array Column => list of entries, `airtable` '' (the site's own file has no Airtable ID).
	 */
	public static function copy_account_images( $user_id ): array {
		$map = get_user_meta( (int) $user_id, WPCPM_Student_Report_Form::META_IMAGES, true );
		$out = array();

		foreach ( is_array( $map ) ? $map : array() as $column => $attachment ) {
			$attachment = (int) $attachment;

			if ( ! is_string( $column ) || $attachment < 1 ) {
				continue;
			}

			$file = get_attached_file( $attachment );

			$out[ $column ][] = array(
				'airtable'   => '',
				'attachment' => $attachment,
				'name'       => is_string( $file ) && '' !== $file ? basename( $file ) : '',
			);
		}

		return $out;
	}

	/**
	 * One enrollment's screenshots, by column, for the Student Report Card once the site keeps the record.
	 *
	 * Of each column's list of entries, the last that is a picture: an attachment above 0, or a picture in the private
	 * store (`WPCPM_Report_Pictures::is_picture()`), which is how the card stores one. A column the fill filled from a
	 * cell of several files shows the last of them. A private file that is no picture is left out, and so is a column
	 * with no picture. Nothing is read but what is handed over, and nothing is written.
	 *
	 * @param array $files An enrollment's `files`: column => list of entries.
	 * @return array<string, int|array> Column => attachment ID, or the entry of a picture in the private store.
	 */
	public static function images_of( array $files ): array {
		$out = array();

		foreach ( $files as $column => $entries ) {
			if ( ! is_string( $column ) || ! is_array( $entries ) ) {
				continue;
			}

			foreach ( $entries as $entry ) {
				if ( is_array( $entry ) && ! isset( $entry['path'] ) && isset( $entry['attachment'] ) && is_numeric( $entry['attachment'] ) && (int) $entry['attachment'] > 0 ) {
					$out[ $column ] = (int) $entry['attachment'];
				} elseif ( class_exists( 'WPCPM_Report_Pictures' ) && WPCPM_Report_Pictures::is_picture( $entry ) ) {
					$out[ $column ] = $entry;
				}
			}
		}

		return $out;
	}

	/**
	 * Listed, stored and failed files, per column; every file column answers, an empty one with zeros.
	 *
	 * @return array Column => `listed` (int), `stored` (int), `failed` (attachment ID => why).
	 */
	public static function progress(): array {
		$out = array();

		foreach ( self::COLUMNS as $column ) {
			$out[ $column ] = self::zero();
		}

		foreach ( self::all() as $id => $entry ) {
			$column = isset( $entry['column'] ) ? (string) $entry['column'] : '';

			if ( ! isset( $out[ $column ] ) ) {
				$out[ $column ] = self::zero();
			}

			++$out[ $column ]['listed'];

			if ( isset( $entry['stored'] ) ) {
				++$out[ $column ]['stored'];
			} elseif ( isset( $entry['failed'] ) ) {
				$out[ $column ]['failed'][ $id ] = (string) $entry['failed'];
			}
		}

		return $out;
	}

	/**
	 * Remove what this class stored outside the Media Library, and its option. For `uninstall.php` alone.
	 *
	 * Every stored file other than an image is forgotten through `WPCPM_Private_Files::forget()`, as
	 * `WPCPM_Sponsor_Report::delete_all()` forgets its files: the private store itself is kept at uninstall for
	 * the agreements' records, and once the option is gone nothing would say these files are students'. Then the
	 * option goes.
	 *
	 * **The images are left where they are.** They are private Media Library attachments, and every Media
	 * Library file of this plugin stays at uninstall, as policy: nothing here deletes an attachment.
	 *
	 * @return int How many stored files `forget()` removed.
	 */
	public static function delete_all(): int {
		$forgotten = 0;

		// The store also holds signed agreements, so only a file this class wrote is forgotten: its stored part
		// names the entry's own attachment ID, carries the sha256 the store answered, and a path.
		foreach ( self::all() as $id => $entry ) {
			$stored = is_array( $entry ) && isset( $entry['stored'] ) && is_array( $entry['stored'] ) ? $entry['stored'] : array();

			if ( ! isset( $stored['airtable'], $stored['sha256'], $stored['path'] ) || (string) $id !== $stored['airtable'] || ! is_string( $stored['sha256'] ) || '' === $stored['sha256'] || ! is_string( $stored['path'] ) || '' === $stored['path'] ) {
				continue;
			}

			if ( true === WPCPM_Private_Files::forget( $stored['path'] ) ) {
				++$forgotten;
			}
		}

		delete_option( self::OPT );

		return $forgotten;
	}

	/**
	 * Remove this class's own temporary files older than `TEMP_AGE`: a request that died during a download or a
	 * re-save leaves one behind, and it may hold a student's screenshot. Only files named with `TEMP_PREFIX`,
	 * directly in the site's temporary directory, are touched; a link is never followed.
	 */
	private static function sweep() {
		$dir   = get_temp_dir();
		$found = glob( $dir . self::TEMP_PREFIX . '*' );
		$stale = time() - self::TEMP_AGE;

		foreach ( is_array( $found ) ? $found : array() as $path ) {
			if ( 0 !== strpos( basename( $path ), self::TEMP_PREFIX ) || is_link( $path ) || ! is_file( $path ) ) {
				continue;
			}

			$changed = filemtime( $path );

			if ( false !== $changed && $changed < $stale ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Fetch one listed file and store it.
	 *
	 * @param string $id       The attachment ID.
	 * @param array  $entry    Its listed entry.
	 * @param float  $deadline A `microtime( true )` to stop at; 0 for none.
	 * @return array|string The stored entry, or why it was not stored.
	 */
	private static function fetch( $id, array $entry, $deadline ) {
		$link  = isset( $entry['link'] ) ? (string) $entry['link'] : '';
		$name  = isset( $entry['name'] ) ? (string) $entry['name'] : '';
		$image = 0 === strpos( isset( $entry['type'] ) ? (string) $entry['type'] : '', 'image/' );
		$ext   = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( 0 !== strpos( $link, 'https://' ) ) {
			return 'link';
		}

		if ( ! self::airtable_host( $link ) ) {
			return 'host';
		}

		if ( isset( $entry['size'] ) && (int) $entry['size'] > self::MAX_BYTES ) {
			return 'too_large';
		}

		// A file that is no picture is stored as a document, and a PDF is the one kind there is, whatever else the store takes.
		if ( ! $image && 'pdf' !== $ext ) {
			return 'extension';
		}

		$temp = tempnam( get_temp_dir(), self::TEMP_PREFIX );

		if ( false === $temp ) {
			return 'temp';
		}

		$why = self::download( $link, $temp, $deadline );

		if ( '' !== $why ) {
			wp_delete_file( $temp );

			return $why;
		}

		if ( $image ) {
			$stored = self::store_image( $id, $temp, $name, isset( $entry['column'] ) ? (string) $entry['column'] : '' );
		} else {
			$stored = self::store_file( $id, $temp, $name, $ext );
		}

		wp_delete_file( $temp );

		return $stored;
	}

	/**
	 * Whether a link's host is one of Airtable's attachment hosts: `dl.airtable.com`, or a host that ends with
	 * `.airtableusercontent.com`, in any letter case.
	 *
	 * @param string $link An https address.
	 * @return bool
	 */
	private static function airtable_host( $link ) {
		$host = parse_url( $link, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- PHP's own parser, which wp_parse_url() wraps for PHP versions this plugin no longer runs on.
		$host = is_string( $host ) ? strtolower( $host ) : '';

		return self::HOST === $host || ( strlen( $host ) > strlen( self::HOST_SUFFIX ) && substr( $host, -strlen( self::HOST_SUFFIX ) ) === self::HOST_SUFFIX );
	}

	/**
	 * GET a link into a file.
	 *
	 * @param string $link     The https address.
	 * @param string $temp     The temporary file to write.
	 * @param float  $deadline A `microtime( true )` to stop at; 0 for none.
	 * @return string '' when the file arrived whole, else why not.
	 */
	private static function download( $link, $temp, $deadline ) {
		$timeout = self::TIMEOUT;

		if ( $deadline > 0 ) {
			$timeout = (int) min( self::TIMEOUT, max( 1, ceil( $deadline - microtime( true ) ) ) );
		}

		// No redirect is followed by the request itself, which would follow it to any host: a redirect is followed
		// here, at most `MAX_REDIRECTS` times, each next address held to https and Airtable's hosts (item 167).
		for ( $hop = 0; ; ++$hop ) {
			// The one request of this class, held to the client's rule: none once the site keeps both records.
			if ( WPCPM_Airtable::is_closed() ) {
				return 'closed';
			}

			$response = wp_safe_remote_get(
				$link,
				array(
					'timeout'             => $timeout,
					'redirection'         => 0,
					'stream'              => true,
					'filename'            => $temp,
					// One byte past the ceiling, so a file cut at the limit is told from one that fits.
					'limit_response_size' => self::MAX_BYTES + 1,
				)
			);

			if ( is_wp_error( $response ) ) {
				$code = (string) $response->get_error_code();

				return '' === $code ? 'request' : $code;
			}

			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = $status >= 300 && $status < 400 && 304 !== $status ? wp_remote_retrieve_header( $response, 'location' ) : '';
			$location = is_array( $location ) ? (string) end( $location ) : (string) $location;

			if ( '' === $location ) {
				break;
			}

			if ( $hop >= self::MAX_REDIRECTS ) {
				return 'redirects';
			}

			$next = class_exists( 'WP_Http' ) ? WP_Http::make_absolute_url( $location, $link ) : $location;

			if ( 0 !== strpos( (string) $next, 'https://' ) || ! self::airtable_host( (string) $next ) ) {
				return 'host';
			}

			$link = (string) $next;
		}

		if ( 200 !== $status ) {
			return 'http_' . $status;
		}

		clearstatcache( true, $temp );
		$size = is_file( $temp ) ? (int) filesize( $temp ) : 0;

		if ( $size < 1 ) {
			return 'empty';
		}

		if ( $size > self::MAX_BYTES ) {
			return 'too_large';
		}

		return '';
	}

	/**
	 * Store a fetched image privately in the Media Library, author 0, named after its question.
	 *
	 * @param string $id     The attachment ID.
	 * @param string $temp   The fetched file.
	 * @param string $name   The file name it came with.
	 * @param string $column Its column, the question.
	 * @return array|string The stored entry, or why not.
	 */
	private static function store_image( $id, $temp, $name, $column ) {
		$accepted = WPCPM_Image_Upload::accept(
			$temp,
			array(
				'name'       => $name,
				'max_kb'     => (int) ( self::MAX_BYTES / 1024 ),
				'max_side'   => self::MAX_SIDE,
				'max_pixels' => self::MAX_PIXELS,
			)
		);

		if ( is_wp_error( $accepted ) ) {
			return (string) $accepted->get_error_code();
		}

		// Named and titled after the question, never after the file name it came with, which may carry a
		// student's name: a file's address under the uploads directory is served whatever its status says.
		$base       = trim( $column );
		$attachment = WPCPM_Image_Upload::store(
			$accepted,
			'' === $base ? 'screenshot' : $base,
			0,
			$column,
			array(
				'private'        => true,
				'generated_name' => true,
			)
		);

		if ( is_wp_error( $attachment ) ) {
			return (string) $attachment->get_error_code();
		}

		return array(
			'airtable'   => $id,
			'attachment' => (int) $attachment,
			'name'       => $name,
		);
	}

	/**
	 * Store a fetched file other than an image in the private, encrypted store.
	 *
	 * @param string $id   The attachment ID.
	 * @param string $temp The fetched file.
	 * @param string $name The file name it came with.
	 * @param string $ext  Its extension, one the store takes.
	 * @return array|string The stored entry, or why not.
	 */
	private static function store_file( $id, $temp, $name, $ext ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file this class just wrote, not an address.
		$bytes = file_get_contents( $temp );

		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return 'empty';
		}

		if ( 'pdf' === $ext && 0 !== strpos( $bytes, '%PDF-' ) ) {
			return 'type';
		}

		$stored = WPCPM_Private_Files::store( $bytes, $ext );

		if ( is_wp_error( $stored ) ) {
			return (string) $stored->get_error_code();
		}

		return array(
			'airtable' => $id,
			'path'     => (string) $stored['path'],
			'sha256'   => (string) $stored['sha256'],
			'size'     => (int) $stored['size'],
			'name'     => $name,
		);
	}

	/**
	 * Give an image no account owns an author.
	 *
	 * @param int $attachment The attachment ID.
	 * @param int $author     The account.
	 */
	private static function give_author( $attachment, $author ) {
		$post = get_post( $attachment );

		if ( ! $post || 0 !== (int) $post->post_author ) {
			return;
		}

		wp_update_post(
			array(
				'ID'          => $attachment,
				'post_author' => $author,
			)
		);
	}

	/**
	 * Whether a listed file waits for a fetch: neither stored nor refused.
	 *
	 * @param mixed $entry A listed entry.
	 * @return bool
	 */
	private static function waiting( $entry ) {
		return is_array( $entry ) && ! isset( $entry['stored'] ) && ! isset( $entry['failed'] );
	}

	/**
	 * One column's counts, before any file.
	 *
	 * @return array
	 */
	private static function zero() {
		return array(
			'listed' => 0,
			'stored' => 0,
			'failed' => array(),
		);
	}

	/**
	 * Every listed entry.
	 *
	 * @return array Attachment ID => entry.
	 */
	private static function all() {
		$all = get_option( self::OPT, array() );

		return is_array( $all ) ? $all : array();
	}

	/**
	 * The one writer of `OPT`: the list read afresh under the lock, the change applied to it, and the list written,
	 * autoload off, only when the change altered it. Nothing is ever written from a copy read before the lock.
	 *
	 * @param callable $change Called with the fresh list by reference; its answer is handed back.
	 * @return array `held` (false when the lock stayed held by another request, nothing done) and `value`, the change's
	 *               answer.
	 */
	private static function modify( callable $change ): array {
		$lost = false;
		$done = self::with_lock(
			static function () use ( $change, &$lost ) {
				$all    = self::listed();
				$before = $all;
				$value  = $change( $all );

				if ( $all === $before ) {
					return $value;
				}

				// Right before the write: the lock is still this request's, or nothing is written.
				if ( ! self::renew() ) {
					$lost = true;

					return null;
				}

				update_option( self::OPT, $all, false );

				return $value;
			}
		);

		if ( $lost ) {
			return array(
				'held'  => false,
				'value' => null,
			);
		}

		return $done;
	}

	/**
	 * Which of these rows an enrollment erased whole or carrying an erasure mark holds. With the eraser not loaded
	 * nothing can have been erased, so no row is held.
	 *
	 * @param string[] $rows Students Reports row IDs or local keys.
	 * @return string[]
	 */
	private static function held_rows( array $rows ): array {
		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return array();
		}

		return WPCPM_People_Privacy::erased_rows( $rows );
	}

	/**
	 * A fetch's result applied to the fresh list: stored, or refused, or discarded.
	 *
	 * @param array        $fresh  The list read afresh, by reference.
	 * @param string       $id     The attachment ID.
	 * @param string       $link   The link the fetch used.
	 * @param array|string $stored The stored entry, or why it was not stored.
	 * @return string `stored`, `failed` or `discarded` (nothing written, a file stored deleted).
	 */
	private static function apply_fetched( array &$fresh, $id, $link, $stored ): string {
		$entry = isset( $fresh[ $id ] ) ? $fresh[ $id ] : null;

		if ( ! self::waiting( $entry ) || array() !== self::held_rows( array( isset( $entry['row'] ) ? (string) $entry['row'] : '' ) ) ) {
			self::discard( $stored );

			return 'discarded';
		}

		if ( is_array( $stored ) ) {
			$fresh[ $id ]['stored'] = $stored;
			unset( $fresh[ $id ]['link'], $fresh[ $id ]['failed'], $fresh[ $id ]['tried'] );

			return 'stored';
		}

		// A listing that gave a fresher link meanwhile keeps its entry waiting for it.
		if ( ( isset( $entry['link'] ) ? (string) $entry['link'] : '' ) !== $link ) {
			return 'discarded';
		}

		// The signed link is dropped: a later listing gives a fresh one (item 167).
		$fresh[ $id ]['failed'] = $stored;
		$fresh[ $id ]['tried']  = hash( 'sha256', $link );
		unset( $fresh[ $id ]['link'] );

		return 'failed';
	}

	/**
	 * Delete a file this class has just stored for an entry that took none: an image attachment for good, a private
	 * file through `WPCPM_Private_Files::forget()`. A refusal (a string) holds no file.
	 *
	 * @param array|string $stored What `fetch()` answered.
	 */
	private static function discard( $stored ): void {
		if ( ! is_array( $stored ) ) {
			return;
		}

		if ( isset( $stored['attachment'] ) && (int) $stored['attachment'] > 0 ) {
			wp_delete_attachment( (int) $stored['attachment'], true );
		} elseif ( isset( $stored['path'] ) && is_string( $stored['path'] ) && '' !== $stored['path'] ) {
			WPCPM_Private_Files::forget( $stored['path'] );
		}
	}

	/**
	 * Take the lock, waiting up to `LOCK_WAIT` seconds for another request to let it go.
	 *
	 * @return string The token, or '' while another request still holds it.
	 */
	private static function take(): string {
		$until = microtime( true ) + self::LOCK_WAIT;

		do {
			$token = WPCPM_Lock::take( self::LOCK, self::LOCK_TTL );

			if ( '' !== $token ) {
				return $token;
			}

			usleep( self::LOCK_STEP );
		} while ( microtime( true ) < $until );

		return '';
	}
}
