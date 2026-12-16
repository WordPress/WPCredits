<?php
/**
 * Administrators' notes about a person (Students and mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One private post of the type `wpcpm_person_note` per note an Administrator adds about a student or a mentor,
 * or an import brings over: dated, signed, added and never edited. In the shape of
 * `WPCPM_Institution_Talk_Notes`, a type of its own because its readers, exporter and eraser are a person's.
 *
 * **Keyed by the person's key** (`META_FOR`): an enrollment key or a mentor key (`WPCPM_People_Keys`), one the
 * site holds a live record for. The post's title is the key alone, never a name.
 *
 * **Signed by an account or by a name.** A note an Administrator adds names their account (`META_AUTHOR`); a
 * note an import brings over may be signed with the name it came with (`META_AUTHOR_NAME`). The post itself
 * names nobody as its author, so a note outlives the account of whoever wrote it.
 *
 * **The words are kept as given**, trimmed, in post meta (`META_TEXT`), so no content filter rewrites a note and
 * it reads back byte for byte in every script.
 *
 * **Dated in UTC** (`post_date_gmt`), with the site's own beside it as core keeps it.
 *
 * **Written whole or read by nobody.** The key is the last meta written: a note whose write was refused, or
 * whose request died half way, has no key, so no reader answers it and `has_source()` does not find it, and the
 * next add writes a whole one. Nothing is deleted for it then; `delete_all()` takes it at uninstall, and
 * `delete_for()` with the other notes of its key.
 *
 * **Removal is a status, never a delete.** `remove_for()` moves a key's notes to
 * `WPCPM_People_Keys::STATUS_REMOVED`, and a removed note counts as gone for every reader. Two writers delete:
 * `delete_all()`, for uninstall, and `delete_for()`, for the eraser of WordPress's privacy tools.
 *
 * **Every query names its statuses**: `READ_STATUSES` for the readers, `ALL_STATUSES` for the two deletes. Never
 * `any`, which leaves out a status registered with `exclude_from_search` true.
 *
 * Nothing calls `add()` in release 1 but its suite: notes wait for release 2 (design 6.1, I11). Private
 * everywhere: no public URL, no admin list, no REST route. No email, no Airtable request, no option.
 */
final class WPCPM_Person_Notes {

	/** One post per note. */
	const POST_TYPE = 'wpcpm_person_note';

	/** The longest note, in characters. */
	const MAX_LENGTH = 5000;

	/** Post meta: the key of the person the note is about, an enrollment key or a mentor key. */
	const META_FOR = '_wpcpm_pnote_for';

	/** Post meta: the user ID of the Administrator who wrote the note, 0 for one signed by a name. */
	const META_AUTHOR = '_wpcpm_pnote_author';

	/** Post meta: the name a note is signed with, when it came with one. */
	const META_AUTHOR_NAME = '_wpcpm_pnote_author_name';

	/** Post meta: where an imported note came from, as the import names it. */
	const META_SOURCE = '_wpcpm_pnote_source';

	/** Post meta: the note's text. */
	const META_TEXT = '_wpcpm_pnote_text';

	/** The statuses a note is read in. */
	const READ_STATUSES = array( 'private' );

	/** Every status a note can have: read, and removed (`WPCPM_People_Keys::STATUS_REMOVED`). */
	const ALL_STATUSES = array( 'private', WPCPM_People_Keys::STATUS_REMOVED );

	/**
	 * Whether mbstring measures and tests the text: null asks the extension, a bool says it.
	 *
	 * The length and the UTF-8 test read this one guard, so the two never disagree.
	 *
	 * @var bool|null
	 */
	private static $multibyte = null;

	/**
	 * Hooks. Called from `wpcpm_bootstrap()`.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Register the post type: invisible everywhere. The only way to read or write a note is this class.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Person notes', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Person note', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'can_export'          => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'delete_with_user'    => false,
				'supports'            => array( 'title' ),
				// A capability pair nobody is granted, so no role reaches a note through a generic post screen.
				'capability_type'     => array( 'wpcpm_person_note', 'wpcpm_person_notes' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Add a note.
	 *
	 * @param string $key       An enrollment key or a mentor key the site holds a live record for; the space
	 *                          around it is trimmed.
	 * @param string $text      The note, at most `MAX_LENGTH` characters; the space around it is trimmed.
	 * @param int    $author_id The Administrator who wrote it, or 0 for a note signed by `author_name`.
	 * @param array  $extra     `author_name` (a name for a note with no account), `date` (`Y-m-d H:i:s`, UTC;
	 *                          now when not given) and `source` (where an imported note came from).
	 * @return int|WP_Error The note's post ID, or why it was refused: `wpcpm_pnote_key`, `wpcpm_pnote_empty`,
	 *                      `wpcpm_pnote_long`, `wpcpm_pnote_author` (no account and no name),
	 *                      `wpcpm_pnote_date` (a date that is not one), `wpcpm_pnote_erasing` (the record carries
	 *                      an erasure's mark), `wpcpm_pnote_erased` (the record reads erased), both read afresh
	 *                      before the first write, or `wpcpm_pnote_write` when the database refuses a write. The
	 *                      callers hold the record's lock; this takes none.
	 */
	public static function add( $key, $text, $author_id, array $extra = array() ) {
		// Kept under the person's own key, never an old ID it was found by, so every reader finds it there.
		$key = self::clean_key( $key );
		$key = '' === $key || 0 === self::is_known( $key ) ? '' : self::own_key( $key );

		if ( '' === $key ) {
			return new WP_Error( 'wpcpm_pnote_key', __( 'The note is for nobody the site knows.', 'wpcredits-program-manager' ) );
		}

		if ( ! is_string( $text ) || ! self::is_utf8( $text ) || '' === trim( $text ) ) {
			return new WP_Error( 'wpcpm_pnote_empty', __( 'Write the note first.', 'wpcredits-program-manager' ) );
		}

		$text = trim( $text );

		if ( self::length( $text ) > self::MAX_LENGTH ) {
			return new WP_Error(
				'wpcpm_pnote_long',
				/* translators: %s: the longest note, in characters, formatted for the site's language. */
				sprintf( __( 'A note is at most %s characters.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX_LENGTH ) )
			);
		}

		$author_id   = is_numeric( $author_id ) ? (int) $author_id : 0;
		$author_name = isset( $extra['author_name'] ) && is_string( $extra['author_name'] ) && self::is_utf8( $extra['author_name'] ) ? trim( $extra['author_name'] ) : '';

		if ( $author_id > 0 && ! get_userdata( $author_id ) ) {
			$author_id = 0;
		}

		if ( $author_id <= 0 && '' === $author_name ) {
			return new WP_Error( 'wpcpm_pnote_author', __( 'A note needs the name of whoever wrote it.', 'wpcredits-program-manager' ) );
		}

		$date = isset( $extra['date'] ) ? $extra['date'] : (string) current_time( 'mysql', true );

		if ( ! self::is_date( $date ) ) {
			return new WP_Error( 'wpcpm_pnote_date', __( 'The note\'s date is not a date.', 'wpcredits-program-manager' ) );
		}

		$source = isset( $extra['source'] ) && is_scalar( $extra['source'] ) ? trim( (string) $extra['source'] ) : '';

		// The record read afresh before the first write: a record an erasure has marked, or that reads erased, takes
		// no note, whatever this request's copy of it says.
		$frozen = self::frozen_refusal( $key );

		if ( null !== $frozen ) {
			return $frozen;
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => self::POST_TYPE,
					'post_status'   => 'private',
					'post_title'    => $key,
					'post_author'   => 0,
					'post_date_gmt' => $date,
					'post_date'     => get_date_from_gmt( $date ),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return self::write_refused();
		}

		$post_id = (int) $post_id;

		// Each meta added once to a new post, never updated. Slashed because core unslashes post meta on its way in,
		// and a backslash in a note is a character. The source comes after the text, and the key last of all: until
		// the key is written no reader answers the post, so a write refused or a request cut short leaves a post
		// nobody reads, and the next add writes a whole note.
		$metas = array(
			self::META_TEXT   => wp_slash( $text ),
			self::META_AUTHOR => max( 0, $author_id ),
		);

		if ( '' !== $author_name ) {
			$metas[ self::META_AUTHOR_NAME ] = wp_slash( $author_name );
		}

		if ( '' !== $source ) {
			$metas[ self::META_SOURCE ] = wp_slash( $source );
		}

		$metas[ self::META_FOR ] = $key;

		foreach ( $metas as $meta_key => $value ) {
			if ( false === add_post_meta( $post_id, $meta_key, $value, true ) ) {
				return self::write_refused();
			}
		}

		return $post_id;
	}

	/**
	 * A person's notes, newest first; of two written at the same second, the later added first, except
	 * parts of one source, which read in part order. Removed notes are left out.
	 *
	 * @param string $key An enrollment key or a mentor key.
	 * @return array[] Each `id` (int), `text`, `author_id` (int, 0 for none), `author_name` (the name the note was
	 *                 signed with, else its account's name, else ''), `date` (`Y-m-d H:i:s`, UTC) and `source`.
	 */
	public static function for_key( $key ): array {
		$key = self::reader_key( $key );

		if ( '' === $key ) {
			return array();
		}

		$ids = self::ids_of( $key );

		if ( empty( $ids ) ) {
			return array();
		}

		update_meta_cache( 'post', $ids );

		$notes = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );

			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				continue;
			}

			$author_id = (int) get_post_meta( $id, self::META_AUTHOR, true );

			$notes[] = array(
				'id'          => (int) $post->ID,
				'text'        => (string) get_post_meta( $id, self::META_TEXT, true ),
				'author_id'   => $author_id,
				'author_name' => self::author_name( $id, $author_id ),
				'date'        => (string) $post->post_date_gmt,
				'source'      => (string) get_post_meta( $id, self::META_SOURCE, true ),
			);
		}

		usort(
			$notes,
			static function ( $a, $b ) {
				$by_date = strcmp( $b['date'], $a['date'] );

				return 0 !== $by_date ? $by_date : $b['id'] - $a['id'];
			}
		);

		// Reorder only the slots of one source's same-second parts, leaving every other note in its place.
		$parts = array();

		foreach ( $notes as $at => $note ) {
			if ( preg_match( '/^(.+):([1-9][0-9]*)$/D', $note['source'], $match ) ) {
				$group                      = $note['date'] . ':' . $match[1];
				$parts[ $group ]['slots'][] = $at;
				$parts[ $group ]['notes'][] = array(
					'number' => (int) $match[2],
					'note'   => $note,
				);
			}
		}

		foreach ( $parts as $part ) {
			usort(
				$part['notes'],
				static function ( $a, $b ) {
					return $a['number'] === $b['number'] ? $b['note']['id'] - $a['note']['id'] : $a['number'] <=> $b['number'];
				}
			);

			foreach ( $part['slots'] as $at => $slot ) {
				$notes[ $slot ] = $part['notes'][ $at ]['note'];
			}
		}

		return $notes;
	}

	/**
	 * Whether a whole note with this source is kept and not removed: the import's check before it writes one.
	 *
	 * @param string $source A source as `add()` was given it.
	 * @return bool False for an empty source, and for a post left half written (it has no key).
	 */
	public static function has_source( $source ): bool {
		$source = is_scalar( $source ) ? trim( (string) $source ) : '';

		if ( '' === $source ) {
			return false;
		}

		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_key'         => self::META_SOURCE,
				'meta_value'       => $source,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		if ( empty( $ids ) ) {
			return false;
		}

		update_meta_cache( 'post', $ids );

		// The database compares a meta value without regard to letter case, so the stored source is compared
		// exactly: a source that differs by case alone is another note's.
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, self::META_SOURCE, true ) === $source && '' !== self::clean_key( get_post_meta( $id, self::META_FOR, true ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The text of a whole, live note with this exact source.
	 *
	 * @param mixed $source A source as `add()` was given it.
	 * @return string|null The kept text, or null for no finished note.
	 */
	public static function text_of_source( $source ): ?string {
		$source = is_scalar( $source ) ? trim( (string) $source ) : '';

		if ( '' === $source ) {
			return null;
		}

		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_key'         => self::META_SOURCE,
				'meta_value'       => $source,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);

		$ids = array_map( 'intval', (array) $ids );
		update_meta_cache( 'post', $ids );

		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, self::META_SOURCE, true ) === $source && '' !== self::clean_key( get_post_meta( $id, self::META_FOR, true ) ) ) {
				return (string) get_post_meta( $id, self::META_TEXT, true );
			}
		}

		return null;
	}

	/**
	 * How many notes a person has, removed ones left out.
	 *
	 * @param string $key An enrollment key or a mentor key.
	 * @return int
	 */
	public static function count_for( $key ): int {
		$key = self::reader_key( $key );

		return '' === $key ? 0 : count( self::ids_of( $key ) );
	}

	/**
	 * Give every note of a person `WPCPM_People_Keys::STATUS_REMOVED`: the fill's `remove()` of the person.
	 * Nothing is deleted, and only the status is written.
	 *
	 * @param string $key An enrollment key or a mentor key.
	 * @return int How many notes it gave the status; a status the database refused is not counted.
	 */
	public static function remove_for( $key ): int {
		$key = self::reader_key( $key );

		if ( '' === $key ) {
			return 0;
		}

		$removed = 0;

		foreach ( self::ids_of( $key ) as $id ) {
			$moved = wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => WPCPM_People_Keys::STATUS_REMOVED,
				),
				true
			);

			if ( ! is_wp_error( $moved ) && $moved ) {
				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * Delete every note about one person for good, with its meta: the eraser of WordPress's privacy tools (design 13.2).
	 *
	 * The key is read as `for_key()` reads it, trimmed. Every note kept under it is deleted, a removed one too, and so
	 * is a note half written for it, which no reader answers but which may hold the words: its title is the key and it
	 * holds no key meta. The database finds a meta value and a title without regard to letter case, so each post found
	 * is kept only when its key, or a half-written one's title, is the key exactly: another person's notes, under a key
	 * one letter case apart, stay.
	 *
	 * It answers how many it deleted and how many it could not: a delete the database refused, or a note still there
	 * when read again after it. The eraser leaves the person's record as it is while any is left, and the next call
	 * deletes it.
	 *
	 * @param mixed $key An enrollment key or a mentor key.
	 * @return array{deleted: int, left: int}
	 */
	public static function delete_for( $key ): array {
		$answer = array(
			'deleted' => 0,
			'left'    => 0,
		);

		foreach ( self::all_of( self::reader_key( $key ) ) as $id ) {
			// A delete is believed only once the note is read again and is not there.
			if ( wp_delete_post( $id, true ) && ! get_post( $id ) ) {
				++$answer['deleted'];
			} else {
				++$answer['left'];
			}
		}

		return $answer;
	}

	/**
	 * Whether any note about one person is kept: one `delete_for()` would delete, a removed one or one half written
	 * among them. Reads only; the eraser asks it once a record is erased, before it calls the erasure finished.
	 *
	 * @param mixed $key An enrollment key or a mentor key.
	 * @return bool
	 */
	public static function held_for( $key ): bool {
		return array() !== self::all_of( self::reader_key( $key ) );
	}

	/**
	 * Every note about one person, as `delete_for()` finds them: kept under the key at any status, or half written for
	 * it (its title the key and no key meta), each kept only when its key, or a half-written one's title, is the key
	 * exactly, in post ID order.
	 *
	 * @param string $key The key, as `reader_key()` reads it; '' finds none.
	 * @return int[]
	 */
	private static function all_of( $key ): array {
		if ( '' === $key ) {
			return array();
		}

		$ids = array();

		// A whole note by its key, a half-written one by its title: `add()` titles every note with the key it keeps.
		$lookups = array(
			array(
				'meta_key'   => self::META_FOR,
				'meta_value' => $key,
			),
			array( 'title' => $key ),
		);

		foreach ( $lookups as $lookup ) {
			$found = get_posts(
				array_merge(
					array(
						'post_type'        => self::POST_TYPE,
						'post_status'      => self::ALL_STATUSES,
						'fields'           => 'ids',
						'numberposts'      => -1,
						'orderby'          => 'ID',
						'order'            => 'ASC',
						'suppress_filters' => true,
					),
					$lookup
				)
			);

			foreach ( (array) $found as $id ) {
				$ids[ (int) $id ] = (int) $id;
			}
		}

		ksort( $ids );

		$notes = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			$for  = get_post_meta( $id, self::META_FOR, true );

			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				continue;
			}

			// Its own key exactly, or no key at all and the key exactly as its title.
			if ( $for !== $key && ( '' !== $for || $post->post_title !== $key ) ) {
				continue;
			}

			$notes[] = $id;
		}

		return $notes;
	}

	/**
	 * Delete one note an import wrote, for good, so the import can write it again whole.
	 *
	 * The note is found by its ID and deleted only when it is kept under this key and holds exactly this source: a
	 * note typed by hand, one of another source and one of another person's are never touched. A delete is believed
	 * only once the note is read again and is not there.
	 *
	 * @param mixed  $key    The person's key, as `for_key()` reads it.
	 * @param int    $id     The note's post ID, as `add()` answered it.
	 * @param string $source The source the import gave the note.
	 * @return bool True once the note is gone; false for any other ask, or a delete that did not hold.
	 */
	public static function delete_imported( $key, $id, $source ): bool {
		$key    = self::reader_key( $key );
		$id     = is_numeric( $id ) ? (int) $id : 0;
		$source = is_scalar( $source ) ? trim( (string) $source ) : '';

		if ( '' === $key || $id <= 0 || '' === $source ) {
			return false;
		}

		$post = get_post( $id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( get_post_meta( $id, self::META_FOR, true ) !== $key || get_post_meta( $id, self::META_SOURCE, true ) !== $source ) {
			return false;
		}

		return wp_delete_post( $id, true ) && ! get_post( $id );
	}

	/**
	 * Delete every note at both statuses, half-written ones included, with its meta. Uninstall only.
	 *
	 * @return int How many notes were deleted.
	 */
	public static function delete_all(): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::ALL_STATUSES,
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		$deleted = 0;

		foreach ( (array) $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * The posts of a person's notes that are read: at `READ_STATUSES`, by their key.
	 *
	 * The database compares a meta value without regard to letter case, and two keys can differ by case alone, so
	 * every post the query finds is read again and kept only when its stored key is the key asked, byte for byte:
	 * otherwise another person's notes would be read, counted and removed with these.
	 *
	 * @param string $key A key already cleaned.
	 * @return int[]
	 */
	private static function ids_of( $key ): array {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => self::READ_STATUSES,
				'meta_key'         => self::META_FOR,
				'meta_value'       => $key,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		if ( empty( $ids ) ) {
			return array();
		}

		update_meta_cache( 'post', $ids );

		return array_values(
			array_filter(
				$ids,
				static function ( $id ) use ( $key ) {
					return get_post_meta( $id, self::META_FOR, true ) === $key;
				}
			)
		);
	}

	/**
	 * Who signed a note: the name it came with, else its account's name, else ''.
	 *
	 * @param int $post_id   The note.
	 * @param int $author_id Its account, 0 for none.
	 * @return string
	 */
	private static function author_name( $post_id, $author_id ): string {
		$name = (string) get_post_meta( $post_id, self::META_AUTHOR_NAME, true );

		if ( '' !== $name || $author_id <= 0 ) {
			return $name;
		}

		$user = get_userdata( $author_id );

		return $user && isset( $user->display_name ) ? (string) $user->display_name : '';
	}

	/**
	 * A key as a caller handed it, trimmed, or '' when it is neither an enrollment key nor a mentor key.
	 *
	 * @param mixed $key Candidate.
	 * @return string
	 */
	private static function clean_key( $key ): string {
		if ( ! is_string( $key ) ) {
			return '';
		}

		$key = trim( $key );

		return WPCPM_People_Keys::is_enrollment_key( $key ) || WPCPM_People_Keys::is_mentor_key( $key ) ? $key : '';
	}

	/**
	 * The live record the site holds for a key: an enrollment (`WPCPM_Enrollments`) or a mentor record
	 * (`WPCPM_Mentor_Records`). An Airtable record ID of a school has the shape of an enrollment key, so the shape
	 * alone does not tell a person; a removed record counts as gone.
	 *
	 * @param string $key A key already cleaned.
	 * @return int The record's post ID, 0 for none.
	 */
	private static function is_known( $key ): int {
		$record = self::lookup( $key );

		return $record['post_id'];
	}

	/**
	 * The person's own key for a key a caller handed: an enrollment found by its old Students or Students Reports ID
	 * (`WPCPM_Enrollments::find_by_key()`) answers its own key, so every note of a person is kept, and found, under
	 * one key.
	 *
	 * @param string $key A key already cleaned.
	 * @return string The live record's own key, or '' when the site holds no live record for the key.
	 */
	private static function own_key( $key ): string {
		$record = self::lookup( $key );

		if ( 0 === $record['post_id'] ) {
			return '';
		}

		$fields = call_user_func( array( $record['class'], 'get' ), $record['post_id'] );
		$own    = is_array( $fields ) && isset( $fields['key'] ) ? $fields['key'] : '';

		return self::clean_key( $own ) === $own ? $own : '';
	}

	/**
	 * The key readers look a person's notes up by. A key that is some record's own key, removed records included,
	 * stays as given: those notes are that record's, even when a live record carries the key among its old Airtable
	 * IDs. Only a key that is nobody's own key and resolves through an old ID to a live record becomes that record's
	 * key; any other key stays as given (a removed person's notes stay under the key they were kept by).
	 *
	 * @param mixed $key Candidate.
	 * @return string A cleaned key, or '' when it is neither an enrollment key nor a mentor key.
	 */
	private static function reader_key( $key ): string {
		$key = self::clean_key( $key );

		if ( '' === $key || self::is_own_key( $key ) ) {
			return $key;
		}

		$own = self::own_key( $key );

		return '' !== $own ? $own : $key;
	}

	/**
	 * Whether a record of either class, live or removed, holds this key as its own key, compared exactly.
	 *
	 * @param string $key A key already cleaned.
	 * @return bool
	 */
	private static function is_own_key( $key ): bool {
		if ( WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			$record = WPCPM_Enrollments::get( WPCPM_Enrollments::find_by_key( $key, true ) );

			if ( is_array( $record ) && $record['key'] === $key ) {
				return true;
			}
		}

		if ( ! WPCPM_People_Keys::is_mentor_key( $key ) || ! class_exists( 'WPCPM_Mentor_Records' ) ) {
			return false;
		}

		$mentor = WPCPM_Mentor_Records::get( WPCPM_Mentor_Records::find_by_key( $key, true ) );

		return is_array( $mentor ) && isset( $mentor['key'] ) && $mentor['key'] === $key;
	}

	/**
	 * Why a note may not be written for a record, read past this request's copies of its post and meta: it carries an
	 * erasure's mark (`wpcpm_pnote_erasing`, the stores' words for a record being erased), or it reads erased
	 * (`wpcpm_pnote_erased`, its store's words for an erased record). Null when neither, or on a site without the
	 * eraser.
	 *
	 * @param string $key A key the site holds a live record for, already its own.
	 * @return WP_Error|null
	 */
	private static function frozen_refusal( $key ): ?WP_Error {
		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return null;
		}

		$found = self::lookup( $key );

		if ( $found['post_id'] <= 0 ) {
			return null;
		}

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $found['post_id'], 'posts' );
			wp_cache_delete( $found['post_id'], 'post_meta' );
		}

		if ( WPCPM_People_Privacy::erasing( $found['post_id'] ) ) {
			return new WP_Error( 'wpcpm_pnote_erasing', __( 'This record is being erased. Run the erasure again in Tools > Erase Personal Data to finish it.', 'wpcredits-program-manager' ) );
		}

		$mentor = 'WPCPM_Mentor_Records' === $found['class'];
		$record = call_user_func( array( $found['class'], 'get' ), $found['post_id'] );

		if ( ! is_array( $record ) || ! WPCPM_People_Privacy::is_erased( $record, $mentor ) ) {
			return null;
		}

		return new WP_Error(
			'wpcpm_pnote_erased',
			$mentor
				? __( 'The mentor record is erased.', 'wpcredits-program-manager' )
				: __( 'This enrollment was erased at the person\'s request: what was erased is not written again.', 'wpcredits-program-manager' )
		);
	}

	/**
	 * Which class holds a live record for a key, and its post: an enrollment first, then a mentor record.
	 *
	 * @param string $key A key already cleaned.
	 * @return array `array( 'class' => string, 'post_id' => int )`, the post ID 0 for none.
	 */
	private static function lookup( $key ): array {
		if ( WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			$post_id = WPCPM_Enrollments::find_by_key( $key );

			if ( $post_id > 0 ) {
				return array(
					'class'   => 'WPCPM_Enrollments',
					'post_id' => $post_id,
				);
			}
		}

		$post_id = WPCPM_People_Keys::is_mentor_key( $key ) && class_exists( 'WPCPM_Mentor_Records' ) ? WPCPM_Mentor_Records::find_by_key( $key ) : 0;

		return array(
			'class'   => 'WPCPM_Mentor_Records',
			'post_id' => (int) $post_id,
		);
	}

	/**
	 * Whether a value is a date and time as a note keeps one: `Y-m-d H:i:s`, and a real one.
	 *
	 * @param mixed $date Candidate.
	 * @return bool
	 */
	private static function is_date( $date ): bool {
		if ( ! is_string( $date ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date ) ) {
			return false;
		}

		$parsed = DateTime::createFromFormat( '!Y-m-d H:i:s', $date, new DateTimeZone( 'UTC' ) );

		return $parsed instanceof DateTime && $parsed->format( 'Y-m-d H:i:s' ) === $date;
	}

	/**
	 * Whether a string is well-formed UTF-8.
	 *
	 * @param string $text Candidate.
	 * @return bool
	 */
	private static function is_utf8( $text ): bool {
		return self::multibyte() ? mb_check_encoding( $text, 'UTF-8' ) : 1 === preg_match( '//u', $text );
	}

	/**
	 * The length of well-formed UTF-8, in characters.
	 *
	 * @param string $text Candidate, already found well formed.
	 * @return int
	 */
	private static function length( $text ): int {
		return self::multibyte() ? mb_strlen( $text, 'UTF-8' ) : (int) preg_match_all( '/./su', $text );
	}

	/**
	 * Whether mbstring is used, asked once.
	 *
	 * @return bool
	 */
	private static function multibyte(): bool {
		if ( null === self::$multibyte ) {
			self::$multibyte = function_exists( 'mb_check_encoding' ) && function_exists( 'mb_strlen' );
		}

		return self::$multibyte;
	}

	/**
	 * The refusal for a write the database did not take.
	 *
	 * @return WP_Error
	 */
	private static function write_refused(): WP_Error {
		return new WP_Error( 'wpcpm_pnote_write', __( 'The note could not be kept. Try again in a while.', 'wpcredits-program-manager' ) );
	}
}
