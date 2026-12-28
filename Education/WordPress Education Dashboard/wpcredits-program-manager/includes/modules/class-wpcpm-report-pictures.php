<?php
/**
 * The report's screenshots once the site keeps the record: stored encrypted, handed out one request at a time.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a student's screenshots in the private store and serves them to the people who may read the card.
 *
 * While Airtable kept the record a screenshot had to sit at an address anybody could fetch, because Airtable fetched
 * it. Once the site keeps the record nothing outside asks for it, so a new one goes where the signed agreements go
 * (`WPCPM_Private_Files`): encrypted, under a directory the host refuses, its path printed nowhere.
 *
 * An enrollment's `files` holds each as an entry of its question: `airtable` '', `path`, `sha256`, `size`, `type` (one
 * of `WPCPM_Image_Upload::TYPES`), `name`, and `small` for the copy the card shows. They sit in a folder of their own
 * (`FOLDER`), so where a file sits says whether it is a screenshot, never what an entry calls it: a stored document is
 * not shown as one, and the uninstall takes the folder and nothing beside it.
 *
 * `handle()` is the only way out. It takes an enrollment's key, a question and a size, never a path, and answers
 * whoever reads that question in the student's report (`WPCPM_Student_Report_Form::may_read_question()`): the student,
 * the enrollment's mentor, a member of its institution and an Administrator.
 *
 * A file can be left with no record naming it: a delete the disk refused, a request that ended before its save. The
 * daily run deletes those it already found so the day before (`sweep()`).
 */
class WPCPM_Report_Pictures {

	/** The admin-post action that hands one picture over. */
	const ACTION = 'wpcpm_report_picture';

	/** The folder of the private store the screenshots sit in, one of `WPCPM_Private_Files::FOLDERS`. */
	const FOLDER = 'screenshots';

	/** A file of that folder, as the store names one: `screenshots/2026/<32 hex digits>.png`. */
	private const NAMED = self::FOLDER . '/\d{4}/[0-9a-f]{32}\.(?:png|jpg|webp)';

	/** The files the daily run found with no enrollment naming them: path => the Unix time it first did. Not autoloaded. */
	const OPT_UNNAMED = 'wpcpm_report_pictures_unnamed';

	/** How long a file stays after the daily run first finds it unnamed: until the next day's, a few hours early or late. */
	private const GRACE = 20 * HOUR_IN_SECONDS;

	/** The width of the copy the card shows, so a card of ten screenshots does not load ten whole ones. */
	const SMALL_WIDTH = 600;

	/**
	 * Hook the handler. Signed out too: that request is sent to sign in rather than to a blank page.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Whether an entry of an enrollment's `files` is a picture in the private store: one of the three types, its file in
	 * the screenshots' folder.
	 *
	 * @param mixed $entry An entry.
	 * @return bool
	 */
	public static function is_picture( $entry ): bool {
		return is_array( $entry )
			&& isset( $entry['path'], $entry['type'] )
			&& self::is_path( $entry['path'] )
			&& is_string( $entry['type'] ) && isset( WPCPM_Image_Upload::TYPES[ $entry['type'] ] );
	}

	/**
	 * Whether the store still holds a picture's file.
	 *
	 * @param mixed $entry An entry.
	 * @return bool
	 */
	public static function is_held( $entry ): bool {
		return self::is_picture( $entry ) && false !== WPCPM_Private_Files::path( $entry['path'] );
	}

	/**
	 * Store an accepted picture, and the small copy the card shows, and answer the entry that names them.
	 *
	 * The accepted file is a temporary one and goes, whatever the outcome. A small copy that cannot be made is left
	 * out, and the card shows the whole picture instead.
	 *
	 * @param array  $accepted What `WPCPM_Image_Upload::accept()` answered.
	 * @param string $label    The question, which names the file for whoever saves it.
	 * @return array|WP_Error The entry.
	 */
	public static function store( array $accepted, $label ) {
		$small = WPCPM_Image_Upload::smaller( $accepted, self::SMALL_WIDTH );
		$entry = self::put( $accepted['path'], $accepted['ext'] );

		if ( is_wp_error( $entry ) ) {
			if ( '' !== $small ) {
				wp_delete_file( $small );
			}

			return $entry;
		}

		$name  = sanitize_file_name( trim( (string) $label ) );
		$entry = array( 'airtable' => '' ) + $entry + array(
			'type' => $accepted['mime'],
			'name' => ( '' === $name ? 'screenshot' : $name ) . '.' . $accepted['ext'],
		);

		if ( '' !== $small ) {
			$copy = self::put( $small, $accepted['ext'] );

			if ( ! is_wp_error( $copy ) ) {
				$entry['small'] = $copy;
			}
		}

		return $entry;
	}

	/**
	 * Delete those of these files no enrollment names, each on its own: a whole picture and its small copy may be named
	 * by different ones. What is named, the mode and the freeze are asked of the database right before each file goes,
	 * and when one of them cannot be read, or the site no longer keeps the record, nothing more is deleted. A file the
	 * disk would not let go of stays for the daily run.
	 *
	 * A file nothing names is not named again later: a picture's name is random and enters a record in the save that
	 * stored it, and a save that carries the others writes them only over the list it read
	 * (`WPCPM_Enrollments::patch()`'s `$expect`).
	 *
	 * @param string[] $paths Paths in the screenshots' folder; any other is left alone.
	 * @return int How many went.
	 */
	public static function forget_unnamed( array $paths ): int {
		$gone = 0;

		foreach ( array_unique( array_filter( $paths, array( __CLASS__, 'is_path' ) ) ) as $path ) {
			$named = self::may_delete() ? self::named() : null;

			if ( null === $named ) {
				break;
			}

			if ( ! isset( $named[ strtolower( $path ) ] ) && WPCPM_Private_Files::forget_in( self::FOLDER, $path ) ) {
				++$gone;
			}
		}

		return $gone;
	}

	/**
	 * The daily run's part: delete the screenshots no enrollment names and none named the day before either. The first
	 * run that finds one so only notes it (`OPT_UNNAMED`): it may be a save's that is still being made, and what a
	 * mistake took off a record can be put back that day. A file named again meanwhile is off the list.
	 *
	 * @param int $now Unix time of the run.
	 * @return int How many files went.
	 */
	public static function sweep( $now ): int {
		$named = self::may_delete() ? self::named() : null;

		if ( null === $named ) {
			return 0;
		}

		$noted = get_option( self::OPT_UNNAMED, array() );
		$noted = is_array( $noted ) ? $noted : array();
		$left  = array();
		$due   = array();

		foreach ( WPCPM_Private_Files::files_in( self::FOLDER ) as $path ) {
			if ( isset( $named[ strtolower( $path ) ] ) ) {
				continue;
			}

			// A clock set back since the file was noted starts its day again, and so does a time that is none.
			$left[ $path ] = isset( $noted[ $path ] ) && is_int( $noted[ $path ] ) && $noted[ $path ] > 0 ? min( $noted[ $path ], (int) $now ) : (int) $now;

			if ( (int) $now - $left[ $path ] >= self::GRACE ) {
				$due[] = $path;
			}
		}

		$gone = self::forget_unnamed( $due );
		$left = array_intersect_key( $left, array_flip( WPCPM_Private_Files::files_in( self::FOLDER ) ) );

		if ( array() === $left ) {
			delete_option( self::OPT_UNNAMED );
		} else {
			update_option( self::OPT_UNNAMED, $left, false );
		}

		return $gone;
	}

	/**
	 * The paths in the private store a picture's entry names: the whole picture, then the small copy.
	 *
	 * @param mixed $entry An entry.
	 * @return string[]
	 */
	public static function paths_of( $entry ): array {
		if ( ! self::is_picture( $entry ) ) {
			return array();
		}

		$paths = array( $entry['path'] );

		if ( isset( $entry['small']['path'] ) && self::is_path( $entry['small']['path'] ) ) {
			$paths[] = $entry['small']['path'];
		}

		return $paths;
	}

	/**
	 * The address the card links or draws, for the person it is drawn for: it holds their nonce.
	 *
	 * @param string $key   The enrollment's key.
	 * @param string $field The question's form key (`WPCPM_Student_Report_Form::key()`).
	 * @param bool   $small The small copy rather than the whole picture.
	 * @return string Unescaped.
	 */
	public static function address( $key, $field, bool $small = false ): string {
		$args = array(
			'action'     => self::ACTION,
			'enrollment' => rawurlencode( (string) $key ),
			'field'      => (string) $field,
		);

		if ( $small ) {
			$args['size'] = 'small';
		}

		$args['_wpnonce'] = wp_create_nonce( self::nonce_action( $key, $field ) );

		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Hand one screenshot to somebody who may read the card it is on (`answer()`), or say why not.
	 */
	public static function handle() {
		if ( ! is_user_logged_in() ) {
			// To the card and not back here: the nonce in this address was made for the session that ended.
			wp_safe_redirect( wp_login_url( WPCPM_Students_Dashboard::card_url( 0 ) ) );
			exit;
		}

		$key   = isset( $_GET['enrollment'] ) && is_string( $_GET['enrollment'] ) ? sanitize_text_field( wp_unslash( $_GET['enrollment'] ) ) : '';
		$field = isset( $_GET['field'] ) && is_string( $_GET['field'] ) ? sanitize_key( wp_unslash( $_GET['field'] ) ) : '';

		check_admin_referer( self::nonce_action( $key, $field ) );

		$answer = self::answer( $key, $field, isset( $_GET['size'] ) && 'small' === $_GET['size'] );

		if ( is_wp_error( $answer ) ) {
			wp_die( esc_html( $answer->get_error_message() ), 'wpcpm_picture_none' === $answer->get_error_code() ? 404 : 500 );
		}

		nocache_headers();

		header( 'Content-Type: ' . $answer['type'] );
		header( 'Content-Disposition: inline; filename="' . $answer['name'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox" );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . strlen( $answer['bytes'] ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The decrypted picture itself, sent under its own Content-Type, which is one of three image types; escaping it would corrupt it.
		echo $answer['bytes'];
		exit;
	}

	/**
	 * One picture, for the account that is signed in: its bytes, its type and the name it is saved under.
	 *
	 * An enrollment nobody holds, one the reader may not open, a question with no picture and a site that does not keep
	 * the record all get the same refusal, so asking tells a stranger nothing about which is which.
	 *
	 * @param string $key   The enrollment's key, as asked.
	 * @param string $field The question's form key, as asked.
	 * @param bool   $small The small copy, when there is one.
	 * @return array{bytes: string, type: string, name: string}|WP_Error
	 */
	public static function answer( $key, $field, bool $small = false ) {
		$picture = self::readable( $key, $field );

		if ( null === $picture ) {
			return new WP_Error( 'wpcpm_picture_none', __( 'That screenshot is not one you can open.', 'wpcredits-program-manager' ) );
		}

		$paths = self::paths_of( $picture );
		$file  = $small && isset( $paths[1] ) ? $picture['small'] : $picture;
		$bytes = WPCPM_Private_Files::read( $file['path'] );

		if ( is_wp_error( $bytes ) || ! self::is_the_file( $bytes, $file, $picture['type'] ) ) {
			return new WP_Error( 'wpcpm_picture_unread', __( 'That screenshot could not be read. Tell an Administrator.', 'wpcredits-program-manager' ) );
		}

		return array(
			'bytes' => $bytes,
			'type'  => $picture['type'],
			'name'  => self::file_name( $picture ),
		);
	}

	/**
	 * Delete every screenshot in the store, named by an enrollment or not, for `uninstall.php`. The store itself stays,
	 * for the agreements, and so does one a link in the folder leads to.
	 *
	 * @return int How many files went.
	 */
	public static function delete_all(): int {
		$gone = 0;

		foreach ( WPCPM_Private_Files::files_in( self::FOLDER ) as $path ) {
			if ( WPCPM_Private_Files::forget_in( self::FOLDER, $path ) ) {
				++$gone;
			}
		}

		return $gone;
	}

	/**
	 * Whether a path is one of the screenshots' folder, in the shape `WPCPM_Private_Files::store()` gives one.
	 *
	 * @param mixed $path A path.
	 * @return bool
	 */
	private static function is_path( $path ): bool {
		return is_string( $path ) && 1 === preg_match( '#^' . self::NAMED . '\z#', $path );
	}

	/**
	 * Whether a file may be deleted at this moment: the site keeps the record and the record is not frozen, each as the
	 * database has it now. Back at Airtable, or while the record is moved, nothing is taken away.
	 *
	 * @return bool
	 */
	private static function may_delete(): bool {
		return WPCPM_People::on_site_fresh() && ! ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh() );
	}

	/**
	 * Every screenshot file the enrollments name, whoever holds them and whatever their status, read from the database
	 * and off the text it stores, so an entry in an unexpected shape still keeps its file. In small letters: a disk that
	 * takes two spellings for one file would find it by either.
	 *
	 * @return array<string, true>|null Null when the database would not say, or answered fewer rows than it counted.
	 */
	private static function named(): ?array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A file is deleted on the answer, so it must be the database's of this moment, and a query that failed must be told from one that found none.
		$read = $wpdb->query(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND LOWER( meta_value ) LIKE %s",
				WPCPM_Enrollments::META_FILES,
				'%' . $wpdb->esc_like( self::FOLDER . '/' ) . '%'
			)
		);
		$all  = false === $read ? array() : $wpdb->get_col(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The answer of the statement above; no SQL is passed.
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( false === $read || count( $all ) !== (int) $read ) {
			return null;
		}

		$named = array();

		foreach ( $all as $stored ) {
			if ( preg_match_all( '#' . self::NAMED . '#', strtolower( (string) $stored ), $found ) ) {
				$named += array_fill_keys( $found[0], true );
			}
		}

		return $named;
	}

	/**
	 * Whether what the store gave back is the file its entry records: the same size and digest, and a picture of the
	 * type it is sent as.
	 *
	 * @param string $bytes The file's contents.
	 * @param array  $file  The entry of the whole picture or of its small copy.
	 * @param string $type  The type it is sent as.
	 * @return bool
	 */
	private static function is_the_file( $bytes, array $file, $type ): bool {
		if ( ! isset( $file['size'], $file['sha256'] ) || strlen( $bytes ) !== (int) $file['size'] || ! hash_equals( (string) $file['sha256'], hash( 'sha256', $bytes ) ) ) {
			return false;
		}

		$image = getimagesizefromstring( $bytes );

		return is_array( $image ) && $image['mime'] === $type;
	}

	/**
	 * The picture a question of an enrollment holds, when the signed-in account may see it; null otherwise.
	 *
	 * @param string $key   The enrollment's key, as asked.
	 * @param string $field The question's form key, as asked.
	 * @return array|null The entry.
	 */
	private static function readable( $key, $field ): ?array {
		if ( ! WPCPM_People::on_site() || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return null;
		}

		$enrollment = WPCPM_People::enrollment( $key, WPCPM_People::SOURCE_RECORD );

		// The reader answers null for an enrollment that was removed.
		if ( null === $enrollment ) {
			return null;
		}

		foreach ( is_array( $enrollment['files'] ) ? $enrollment['files'] : array() as $column => $entries ) {
			if ( ! is_string( $column ) || ! is_array( $entries ) || WPCPM_Student_Report_Form::key( $column ) !== $field ) {
				continue;
			}

			// The report's own rule, asked for this question.
			if ( ! WPCPM_Student_Report_Form::may_read_question( $enrollment, $column ) ) {
				return null;
			}

			$pictures = array_values( array_filter( $entries, array( __CLASS__, 'is_picture' ) ) );

			return array() === $pictures ? null : $pictures[ count( $pictures ) - 1 ];
		}

		return null;
	}

	/**
	 * Encrypt a temporary file into the store, and delete it.
	 *
	 * @param string $file A temporary file.
	 * @param string $ext  Its extension.
	 * @return array|WP_Error `path`, `sha256` and `size`.
	 */
	private static function put( $file, $ext ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file the image handler has just written, not an address.
		$bytes = file_get_contents( $file );

		wp_delete_file( $file );

		return WPCPM_Private_Files::store( is_string( $bytes ) ? $bytes : '', $ext, self::FOLDER );
	}

	/**
	 * What a nonce is made for: one question of one enrollment.
	 *
	 * @param string $key   The enrollment's key.
	 * @param string $field The question's form key.
	 * @return string
	 */
	private static function nonce_action( $key, $field ): string {
		return self::ACTION . '_' . $key . '_' . $field;
	}

	/**
	 * The name a picture is saved under, safe inside a header.
	 *
	 * @param array $picture An entry.
	 * @return string
	 */
	private static function file_name( array $picture ): string {
		$name = isset( $picture['name'] ) ? (string) preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $picture['name'] ) : '';

		return '' === $name ? 'screenshot.' . WPCPM_Image_Upload::TYPES[ $picture['type'] ] : $name;
	}
}
