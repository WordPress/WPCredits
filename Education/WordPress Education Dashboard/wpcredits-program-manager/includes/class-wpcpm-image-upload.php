<?php
/**
 * The plugin's one image handler.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Accepts an image by its bytes, re-saves it through WordPress's editor, stores it.
 *
 * Design spec of 4 September 2026, section 8.1, pulled forward to Phase S1 for the sponsors
 * sync, which copied each Approved sponsor's logo out of Airtable into the Media Library until
 * it went in 1.111.0: an Airtable attachment URL expires within hours, and a dashboard that
 * hotlinked one would show a broken image by the afternoon. The site's own forms are its
 * callers now: the sponsor application, the logo card and the Student Report Card's report
 * form.
 *
 * The rules, each a refusal on its own: the file exists; it is within `logo_max_kb`; the
 * MIME from `finfo` and the type from `getimagesize()` agree and are PNG, JPEG or WebP; the
 * name it came with, when one did, names the same type; the width is at least `MIN_WIDTH`
 * (or the wider floor the caller asks for with `min_width`) and no side passes `MAX_SIDE`;
 * and the bytes stored are the ones `wp_get_image_editor()`
 * wrote, so metadata is stripped and nothing the uploader put after the image data survives.
 * SVG is refused: it is a document that can carry script, and the two sponsors who hold one
 * convert it. Nothing here calls the core function that moves an upload on the strength of
 * its claimed type; every byte is re-checked instead.
 */
final class WPCPM_Image_Upload {

	/** Narrower than this and the logo box on the dashboard is mostly gap. */
	const MIN_WIDTH = 200;

	/**
	 * The floor for a logo somebody uploads, which the help beside the upload states.
	 *
	 * A rule a caller passes as `min_width`, never the default: a logo already in the Media
	 * Library, among them the ones the sponsors sync copied in before it went, was accepted under
	 * the lower floor and is never refused for being narrower than this.
	 */
	const LOGO_MIN_WIDTH = 300;

	/** Longer than this and the editor re-saving it is a memory bill, not a logo. */
	const MAX_SIDE = 4000;

	/** The types accepted, by the MIME `finfo` reports, and the extension each is stored under. */
	const TYPES = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
	);

	/**
	 * Check a file on disk and re-save it.
	 *
	 * @param string $path  A readable file.
	 * @param array  $rules `max_kb` (int, else the setting), `name` (the name the file came with, or ''), `min_width` (int, a floor wider than `MIN_WIDTH`; a lower one is ignored), `max_side` (int, the longest side, else `MAX_SIDE`) and `max_pixels` (int, the most pixels in all, checked before the re-save; none when not given). No live upload asks for the last two: they are for an archive copy of a file that already exists elsewhere.
	 * @return array|WP_Error `path` (the re-saved copy, the caller's to store or delete), `mime`, `ext`, `width`, `height`, `size`.
	 */
	public static function accept( $path, array $rules = array() ) {
		$path = (string) $path;

		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'wpcpm_image_missing', __( 'No file arrived.', 'wpcredits-program-manager' ) );
		}

		$size = (int) filesize( $path );

		if ( $size < 1 || $size > self::max_bytes( $rules ) ) {
			return new WP_Error( 'wpcpm_image_size', __( 'The image is larger than the site allows.', 'wpcredits-program-manager' ) );
		}

		$mime = self::type_of( $path );

		if ( '' === $mime || ! isset( self::TYPES[ $mime ] ) ) {
			return new WP_Error( 'wpcpm_image_type', __( 'The file is not a PNG, JPEG or WebP image.', 'wpcredits-program-manager' ) );
		}

		// Two readers of the bytes must agree: `finfo` on the header, `getimagesize()` on the
		// image structure. A file that fools one and not the other is not an image.
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a corrupt file is a refusal, not a warning in the log.

		if ( ! is_array( $info ) || empty( $info['mime'] ) || $info['mime'] !== $mime ) {
			return new WP_Error( 'wpcpm_image_type', __( 'The file is not a PNG, JPEG or WebP image.', 'wpcredits-program-manager' ) );
		}

		$name = isset( $rules['name'] ) ? (string) $rules['name'] : '';

		if ( '' !== $name && ! self::name_matches( $name, $mime ) ) {
			return new WP_Error( 'wpcpm_image_name', __( 'The file\'s name says one kind of image and its bytes another.', 'wpcredits-program-manager' ) );
		}

		$width     = (int) $info[0];
		$height    = (int) $info[1];
		$min_width = self::min_width( $rules );
		$max_side  = isset( $rules['max_side'] ) && (int) $rules['max_side'] > 0 ? (int) $rules['max_side'] : self::MAX_SIDE;

		if ( $width < $min_width || $width > $max_side || $height > $max_side || $height < 1 ) {
			return new WP_Error(
				'wpcpm_image_dimensions',
				sprintf(
					/* translators: 1: the least width, 2: the longest side. */
					__( 'The image must be at least %1$d pixels wide and no side may pass %2$d pixels.', 'wpcredits-program-manager' ),
					$min_width,
					$max_side
				)
			);
		}

		// A large canvas costs memory when the editor re-saves it, so a caller that takes long sides can bound
		// the whole picture too, before anything is decoded.
		$max_pixels = isset( $rules['max_pixels'] ) ? (int) $rules['max_pixels'] : 0;

		if ( $max_pixels > 0 && $width * $height > $max_pixels ) {
			return new WP_Error( 'wpcpm_image_pixels', __( 'The image holds more pixels than the site re-saves.', 'wpcredits-program-manager' ) );
		}

		$editor = wp_get_image_editor( $path );

		if ( is_wp_error( $editor ) || ! is_object( $editor ) || ! method_exists( $editor, 'save' ) ) {
			return new WP_Error( 'wpcpm_image_editor', __( 'This site cannot process images right now.', 'wpcredits-program-manager' ) );
		}

		// tempnam() creates a zero-byte file to reserve the name; the editor saves under that
		// name plus an extension, so the placeholder itself would stay behind for ever. Its
		// uniqueness is spent once the name is in hand, and the file goes.
		$placeholder = tempnam( get_temp_dir(), 'wpcpm-image-' );
		$copy        = $placeholder . '.' . self::TYPES[ $mime ];
		wp_delete_file( $placeholder );
		$saved = $editor->save( $copy, $mime );

		if ( is_wp_error( $saved ) || ! is_array( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			return new WP_Error( 'wpcpm_image_editor', __( 'The image could not be re-saved.', 'wpcredits-program-manager' ) );
		}

		return array(
			'path'   => (string) $saved['path'],
			'mime'   => $mime,
			'ext'    => self::TYPES[ $mime ],
			'width'  => $width,
			'height' => $height,
			'size'   => (int) filesize( $saved['path'] ),
		);
	}

	/**
	 * A smaller copy of an accepted image, in a temporary file of the same type.
	 *
	 * @param array $accepted What `accept()` returned; its file is read and left where it is.
	 * @param int   $width    The width of the copy; the height follows.
	 * @return string The copy's path, the caller's to store or delete; '' when the image is no wider, or no copy was made.
	 */
	public static function smaller( array $accepted, $width ): string {
		if ( (int) $accepted['width'] <= (int) $width ) {
			return '';
		}

		$editor = wp_get_image_editor( $accepted['path'] );

		if ( is_wp_error( $editor ) || ! is_object( $editor ) || is_wp_error( $editor->resize( (int) $width, null ) ) ) {
			return '';
		}

		$placeholder = tempnam( get_temp_dir(), 'wpcpm-image-' );
		wp_delete_file( $placeholder );
		$saved = $editor->save( $placeholder . '.' . $accepted['ext'], $accepted['mime'] );

		return is_array( $saved ) && ! empty( $saved['path'] ) && is_file( $saved['path'] ) ? (string) $saved['path'] : '';
	}

	/**
	 * Put an accepted image into the Media Library.
	 *
	 * Two options, both added by the S5 review for files a stranger uploaded through a public
	 * form, and both off by default so that every caller before them behaves exactly as it did.
	 * A sponsor uploading its own logo on the Sponsor Dashboard is public by design and asks
	 * for neither.
	 *
	 * - `private`: the attachment is stored with `post_status` `private` rather than `inherit`,
	 *   so it is not listed by the unauthenticated `wp/v2/media` endpoint. Whoever publishes it
	 *   later sets the status back.
	 * - `generated_name`: the file is stored as `<name>-<24 random characters>`, so the address
	 *   of a file nobody has reviewed cannot be guessed from the company's own name. The status
	 *   is what hides the record; the name is what hides the file, because a direct URL under
	 *   `/wp-content/uploads/` is served whatever the attachment's status says.
	 *
	 * @param array  $accepted What `accept()` returned.
	 * @param string $name     The base name to store under, without extension.
	 * @param int    $author   The attachment's author; 0 for a file no account owns yet, as the
	 *                         application form stores a logo until approval.
	 * @param string $title    The attachment's title, e.g. "Weglot logo (color)".
	 * @param array  $options  `private` (bool) and `generated_name` (bool); both default to off.
	 * @return int|WP_Error The attachment ID.
	 */
	public static function store( array $accepted, $name, $author, $title, array $options = array() ) {
		$upload = wp_upload_dir();

		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['path'] ) ) {
			return new WP_Error( 'wpcpm_image_store', __( 'The uploads directory is not writable.', 'wpcredits-program-manager' ) );
		}

		$base = sanitize_file_name( trim( (string) $name ) );
		$base = '' === $base ? 'image' : $base;

		// Twenty-four characters out of `wp_generate_password()`'s alphanumeric set, which is
		// far past guessing; `wp_unique_filename()` below still has the last word on collisions.
		if ( ! empty( $options['generated_name'] ) ) {
			$base .= '-' . wp_generate_password( 24, false, false );
		}

		$file = wp_unique_filename( $upload['path'], $base . '.' . $accepted['ext'] );
		$dest = trailingslashit( $upload['path'] ) . $file;

		// A copy and a delete rather than a rename: the temporary directory and the uploads
		// directory are on different filesystems on the host, where rename() fails silently.
		if ( ! copy( $accepted['path'], $dest ) ) {
			// The re-saved copy was never moved anywhere the caller can find it, and the
			// caller only holds this path to store or delete: a refusal must not leave a
			// stray file behind for nothing to clean up afterwards.
			wp_delete_file( $accepted['path'] );

			return new WP_Error( 'wpcpm_image_store', __( 'The image could not be written to the uploads directory.', 'wpcredits-program-manager' ) );
		}

		// A temporary file that may already be gone; wp_delete_file() is a no-op either way.
		wp_delete_file( $accepted['path'] );

		// The arguments as a slashed copy: core hands them to `wp_insert_post()`, which unslashes
		// them, and the title carries a company's name as it was read. The file is passed as it
		// is, as core's own callers pass it.
		$id = wp_insert_attachment(
			wp_slash(
				array(
					'post_mime_type' => $accepted['mime'],
					'post_title'     => sanitize_text_field( (string) $title ),
					'post_content'   => '',
					'post_status'    => empty( $options['private'] ) ? 'inherit' : 'private',
					'post_author'    => (int) $author,
				)
			),
			$dest,
			0,
			true
		);

		if ( is_wp_error( $id ) ) {
			// The copy is in the uploads directory and no attachment row points at it: delete it,
			// or a refused store leaves a file nothing can find (a clean-up of 1.98.1).
			wp_delete_file( $dest );

			return $id;
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		wp_update_attachment_metadata( (int) $id, wp_generate_attachment_metadata( (int) $id, $dest ) );

		return (int) $id;
	}

	/**
	 * The narrowest width accepted: the rule's `min_width` when it is wider than the base floor.
	 *
	 * A caller can only ask for a wider floor; one below `MIN_WIDTH` is read as no request, so
	 * no path through here takes an image the base floor refuses.
	 *
	 * @param array $rules The caller's rules.
	 * @return int
	 */
	public static function min_width( array $rules ) {
		$asked = isset( $rules['min_width'] ) ? (int) $rules['min_width'] : 0;

		return max( self::MIN_WIDTH, $asked );
	}

	/**
	 * The size ceiling in bytes: the rule's `max_kb`, else the `logo_max_kb` setting.
	 *
	 * @param array $rules The caller's rules.
	 * @return int
	 */
	public static function max_bytes( array $rules ) {
		$kb = isset( $rules['max_kb'] ) ? (int) $rules['max_kb'] : (int) WPCPM_Settings::get_value( 'logo_max_kb', 1024 );

		return max( 1, $kb ) * 1024;
	}

	/**
	 * The MIME type `finfo` reads off the bytes, or ''.
	 *
	 * @param string $path A readable file.
	 * @return string
	 */
	private static function type_of( $path ) {
		if ( ! class_exists( 'finfo' ) ) {
			return '';
		}

		$finfo = new finfo( FILEINFO_MIME_TYPE );
		$mime  = $finfo->file( $path );

		return is_string( $mime ) ? strtolower( $mime ) : '';
	}

	/**
	 * Whether a filename's extension names the type the bytes are.
	 *
	 * @param string $name The name the file came with.
	 * @param string $mime What the bytes are.
	 * @return bool
	 */
	private static function name_matches( $name, $mime ) {
		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( '' === $ext ) {
			return true;
		}

		$aliases = array(
			'png'  => 'image/png',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'webp' => 'image/webp',
		);

		return isset( $aliases[ $ext ] ) && $aliases[ $ext ] === $mime;
	}
}
