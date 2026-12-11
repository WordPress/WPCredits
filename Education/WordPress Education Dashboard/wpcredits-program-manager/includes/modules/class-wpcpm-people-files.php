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
 * `copy_account_images()`, and left in place on the account (I12): nothing here writes an account's meta.
 *
 * **An archive copy keeps long sides:** up to 8000 pixels a side and 16,000,000 in all, where a student's live
 * upload is held to 4000. A stale temporary file of this class's own is swept at the start of each fetch.
 *
 * Storage is the one option `OPT`, written with autoload off; it holds no answer and no note. No email, no
 * Airtable request, no account changed; nothing is deleted while it works. `delete_all()`, for uninstall only,
 * forgets the stored files other than images and removes the option; the images stay in the Media Library.
 */
final class WPCPM_People_Files {

	/** The files listed and stored: Airtable attachment ID => entry. */
	const OPT = 'wpcpm_people_files';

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
	 * @param array $rows A page of Students Reports records, each `id` and `fields`.
	 * @return int How many attachments were new.
	 */
	public static function list_page( array $rows ): int {
		$all     = self::all();
		$new     = 0;
		$changed = false;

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

					$link = isset( $attachment['url'] ) && is_string( $attachment['url'] ) ? $attachment['url'] : '';

					if ( ! isset( $all[ $id ] ) ) {
						$all[ $id ] = array(
							'row'    => $row,
							'column' => $column,
							'link'   => $link,
							'name'   => isset( $attachment['filename'] ) && is_scalar( $attachment['filename'] ) ? (string) $attachment['filename'] : '',
							'type'   => isset( $attachment['type'] ) && is_scalar( $attachment['type'] ) ? strtolower( (string) $attachment['type'] ) : '',
							'size'   => isset( $attachment['size'] ) ? (int) $attachment['size'] : 0,
						);

						++$new;
						$changed = true;
						continue;
					}

					// A failed entry keeps only the sha256 of the link it failed at: the same link again is not tried.
					if ( isset( $all[ $id ]['stored'] ) || ( isset( $all[ $id ]['link'] ) && $all[ $id ]['link'] === $link ) || ( isset( $all[ $id ]['failed'], $all[ $id ]['tried'] ) && hash( 'sha256', $link ) === $all[ $id ]['tried'] ) ) {
						continue;
					}

					$all[ $id ]['link'] = $link;
					unset( $all[ $id ]['failed'], $all[ $id ]['tried'] );
					$changed = true;
				}
			}
		}

		if ( $changed ) {
			self::save( $all );
		}

		return $new;
	}

	/**
	 * Fetch and store each listed file that is neither stored nor refused, while the deadline holds.
	 *
	 * Nothing is fetched when `may_fetch()` is false. The option is written after each file, so a tick stopped
	 * part way keeps what it stored.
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

				if ( $deadline > 0 && microtime( true ) >= $deadline ) {
					break;
				}

				$stored = self::fetch( (string) $id, $all[ $id ], $deadline );

				if ( is_array( $stored ) ) {
					$all[ $id ]['stored'] = $stored;
					unset( $all[ $id ]['link'], $all[ $id ]['failed'], $all[ $id ]['tried'] );
					++$fetched;
				} else {
					// The signed link is dropped: a later listing gives a fresh one (item 167).
					$all[ $id ]['failed'] = $stored;
					$all[ $id ]['tried']  = hash( 'sha256', isset( $all[ $id ]['link'] ) ? (string) $all[ $id ]['link'] : '' );
					unset( $all[ $id ]['link'] );
					++$failed;
				}

				self::save( $all );
			}
		}

		$left = 0;

		foreach ( $all as $entry ) {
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

		if ( ! $image && ! in_array( $ext, WPCPM_Private_Files::EXTENSIONS, true ) ) {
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
	 * Write the listed entries, autoload off.
	 *
	 * @param array $all Attachment ID => entry.
	 */
	private static function save( array $all ) {
		update_option( self::OPT, $all, false );
	}
}
