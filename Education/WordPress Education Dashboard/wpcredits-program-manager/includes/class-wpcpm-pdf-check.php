<?php
/**
 * Is this a PDF, and what does a bounded scan find inside it?
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's one PDF scanner, shared by the two agreement classes.
 *
 * Grown inside `WPCPM_Institution_Agreement` and lifted out here for Phase S4 of the Sponsors
 * module (design spec of 4 September 2026, section 3 decision 1, section 8.2). Two modules
 * accept a signed PDF from somebody outside the program, and a second copy of this code would
 * be a second set of bounds to keep in step.
 *
 * Three questions, deliberately kept apart because they have different answers:
 *
 * - `named_pdf()` asks WordPress's own name-and-type map about the extension and the declared
 *   type. It is about the name, and not about the media library: an agreement never goes there.
 * - `has_magic()` and `mime_of()` ask the bytes. A renamed executable passes the first
 *   question and fails these, which is the whole reason all three are called.
 * - `inspect()` is a courtesy scan and is documented as one: two names refuse the file
 *   outright, five are recorded for the reviewer, and a bounded inflate is as far as it goes.
 *   A protected file is read only as far as its encryption dictionary (`protection()`), to tell
 *   one that opens without a password from one that needs one.
 *   What protects a reviewer is that neither module ever opens the file in a browser.
 *
 * Nothing here reads a superglobal, moves an upload or trusts a claimed type. The caller
 * holds the bytes; this class only answers about them.
 */
final class WPCPM_Pdf_Check {

	/** The five bytes every PDF begins with. */
	const MAGIC = '%PDF-';

	/** The one type either module accepts. */
	const MIME = 'application/pdf';

	/**
	 * Names whose presence refuses the file outright, and the outcome each one flashes.
	 *
	 * Two, and only two. `/Encrypt` because a document nobody can open is not a document the
	 * program can keep, and `/Launch` because it is an action whose only purpose is to run
	 * something on the reader's machine. Since Scan release 2 (IDB-01) `/Encrypt` refuses only a
	 * file that needs a password to open, or whose protection `protection()` cannot read
	 * (`REFUSE_UNREAD`): one that opens without a password, as a signed or edit-restricted PDF
	 * does, is kept with a flag. Everything else the scan finds is a flag. The two
	 * slugs are flash keys in both modules' message maps, so the scanner names the outcome
	 * once and neither caller translates.
	 */
	const SCAN_REFUSALS = array(
		'/Encrypt' => 'agreement-encrypted',
		'/Launch'  => 'agreement-launch',
	);

	/** Names recorded for the reviewer and never a refusal. */
	const SCAN_FLAGS = array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' );

	/**
	 * The outcome of a PDF whose protection this check cannot read (Scan release 2, IDB-01): a handler
	 * other than the standard one, a revision past the ones it knows, a dictionary whose parts do not fit
	 * its revision, or one it cannot find. Refused, since it may need a password to open, and said in words
	 * of its own, since it may not.
	 */
	const REFUSE_UNREAD = 'agreement-protection-unread';

	/**
	 * The revisions of the standard security handler whose empty user password this check authenticates,
	 * each proved against files that an implementation other than the plugin's wrote (bin/fixtures/pdf/):
	 * Apple's PDF writers for 3 (RC4 with a 40-bit and a 128-bit key) and 4 (AES-128), and qpdf for 2 (RC4
	 * with a 40-bit key), 5 and 6 (AES-256, 6 being the revision of PDF 2.0). A revision past them is unread.
	 */
	const OPEN_REVISIONS = array( 2, 3, 4, 5, 6 );

	/**
	 * The most rounds revision 6's hash can run (ISO 32000-2, algorithm 2.B). It stops once it has run 64 and
	 * a round's last byte is no more than the round's number less 32, which no byte can fail past round 287.
	 */
	const HASH_MAX_ROUNDS = 288;

	/** The 32 bytes every password is padded with, as the PDF standard gives them (ISO 32000-1, 7.6.3.3). */
	const PASSWORD_PAD = '28bf4e5e4e758a4164004e56fffa01082e2e00b6d0683e802f0ca9fe6453697a';

	/** How much of the file around the encryption dictionary is read to parse it. */
	const DICT_MAX = 4096;

	/**
	 * How many places the protection check looks at when it walks the file for `/Encrypt`, an object's definition or
	 * `/ID` (Scan release 2): a file that repeats one of them past this is unread. The walk keeps one match at a time,
	 * so what it costs does not grow with the file.
	 */
	const WALK_MAX_STEPS = 256;

	/**
	 * What the scan noticed, in words an Administrator reads, each with the PDF's own name for it in
	 * brackets, the one a viewer's search finds: "an action that runs when the file is opened
	 * (/OpenAction)". In the language of the moment, so a builder asks it inside the recipient's.
	 * A name this scanner does not record, such as one stored without its slash, is given as it was
	 * stored, and a blank one is left out, so no note stands empty between two commas. Since
	 * 1.122.23; the upload notice to the Administrators printed the bare names before.
	 *
	 * @param string[] $flags The names, as `inspect()` recorded them.
	 * @return string The notes, a comma between each two; '' for none.
	 */
	public static function in_words( array $flags ) {
		$words = array(
			'/JavaScript'   => __( 'JavaScript code', 'wpcredits-program-manager' ),
			'/JS'           => __( 'JavaScript code', 'wpcredits-program-manager' ),
			'/OpenAction'   => __( 'an action that runs when the file is opened', 'wpcredits-program-manager' ),
			'/AA'           => __( 'actions that run when a page or a form field is used', 'wpcredits-program-manager' ),
			'/EmbeddedFile' => __( 'a file embedded inside it', 'wpcredits-program-manager' ),
			'/Encrypt'      => __( 'protection against changes, so the scan could not read inside it', 'wpcredits-program-manager' ),
		);
		$notes = array();

		foreach ( $flags as $flag ) {
			$flag = (string) $flag;

			if ( '' === trim( $flag ) ) {
				continue;
			}

			$notes[] = isset( $words[ $flag ] )
				? sprintf(
					/* translators: 1: what the courtesy scan noticed in a PDF, in words, such as "JavaScript code", 2: the PDF's own name for it, such as /JavaScript. */
					__( '%1$s (%2$s)', 'wpcredits-program-manager' ),
					$words[ $flag ],
					$flag
				)
				: $flag;
		}

		return implode( ', ', $notes );
	}

	/**
	 * How much of a file the courtesy scan will inflate.
	 *
	 * A few hundred bytes of zlib can expand into gigabytes, and a scan that helps an
	 * attacker exhaust the site's memory would be worse than no scan at all. Per stream and
	 * in total, both, because either alone is a way round the other.
	 */
	const SCAN_MAX_STREAMS = 200;
	const SCAN_MAX_STREAM  = 2097152;
	const SCAN_MAX_TOTAL   = 8388608;

	/**
	 * Whether the extension and the declared type together say PDF, by WordPress's own map.
	 *
	 * The question about the name. `wp_check_filetype_and_ext()` also re-reads the bytes on
	 * hosts that can, which is why it is asked first and the byte tests are asked anyway.
	 *
	 * A path with nothing behind it answers false. WordPress's map falls back to the name
	 * alone when it cannot read the file, so a missing file would otherwise be called a PDF on
	 * the strength of its extension, and the guard also keeps `finfo` from being asked about a
	 * file that is gone.
	 *
	 * WordPress's map ends with a question that is not this one: whether the person signed in
	 * may put a file of that type in the media library (`get_allowed_mime_types()`, which the
	 * `upload_mimes` filter decides). An agreement never goes to the media library, and a
	 * sponsor's member writing posts may put images there alone
	 * (`WPCPM_Sponsor_Posts::limit_mimes()`), so until 1.122.23 the member's signed agreement, a
	 * valid PDF, was refused here as not a PDF. For this one call the types an upload may have are
	 * the one asked about (`only_pdf()`), and the filter goes again before the answer is read,
	 * whatever it is: the fence keeps the media library as it was.
	 *
	 * @param string $path A readable temporary file.
	 * @param string $name The name the file came with.
	 * @return bool
	 */
	public static function named_pdf( $path, $name ) {
		$path = (string) $path;

		if ( '' === $path || ! is_readable( $path ) ) {
			return false;
		}

		add_filter( 'upload_mimes', array( __CLASS__, 'only_pdf' ), PHP_INT_MAX );

		try {
			$checked = wp_check_filetype_and_ext( $path, (string) $name, array( 'pdf' => self::MIME ) );
		} finally {
			remove_filter( 'upload_mimes', array( __CLASS__, 'only_pdf' ), PHP_INT_MAX );
		}

		$ext  = isset( $checked['ext'] ) ? $checked['ext'] : '';
		$type = isset( $checked['type'] ) ? $checked['type'] : '';

		return 'pdf' === $ext && self::MIME === $type;
	}

	/**
	 * The types an upload may have while `named_pdf()` asks its question: the one type it asks
	 * about, whatever the site or the fence allows the person signed in for the media library.
	 * Hooked last on `upload_mimes` for that one call, and taken off again.
	 *
	 * @param array $mimes The types allowed for the media library, which this question is not about.
	 * @return array
	 */
	public static function only_pdf( $mimes ) {
		unset( $mimes );

		return array( 'pdf' => self::MIME );
	}

	/**
	 * Whether these bytes begin the way a PDF begins.
	 *
	 * @param string $bytes The file's contents.
	 * @return bool
	 */
	public static function has_magic( $bytes ) {
		return self::MAGIC === substr( (string) $bytes, 0, strlen( self::MAGIC ) );
	}

	/**
	 * What the fileinfo extension says a file is, or '' when the host has none.
	 *
	 * @param string $path Path to inspect.
	 * @return string A MIME type, or ''.
	 */
	public static function mime_of( $path ) {
		$path = (string) $path;

		if ( '' === $path || ! is_readable( $path ) || ! function_exists( 'finfo_open' ) ) {
			return '';
		}

		$finfo = finfo_open( FILEINFO_MIME_TYPE );

		if ( ! $finfo ) {
			return '';
		}

		$type = finfo_file( $finfo, $path );

		// No `finfo_close()`: it has been a no-op since PHP 8.0, where the resource became an
		// object that is freed when this method returns, and the standard flags the call as
		// deprecated. Letting `$finfo` go out of scope is the supported way to close it.
		unset( $finfo );

		return is_string( $type ) ? $type : '';
	}

	/**
	 * Whether a type read off the bytes is one to go on with.
	 *
	 * An empty type is a host with no fileinfo extension, and it agrees: the magic bytes and
	 * the name map still run, so the refusal that matters still happens, and such a host is
	 * not told it may never accept an agreement.
	 *
	 * @param string $mime What `mime_of()` answered.
	 * @return bool
	 */
	public static function mime_agrees( $mime ) {
		$mime = (string) $mime;

		return '' === $mime || self::MIME === $mime;
	}

	/**
	 * What the courtesy scan finds.
	 *
	 * What it is not is evidence. A token can be hidden in ways a bounded scan will not find -
	 * an object stream inside an object stream, a filter chain this does not implement, a name
	 * split across an indirect reference - and the reviewer's actual protection is
	 * download-never-inline plus their own viewer. Every screen that shows the result says so,
	 * in those words, because a "scanned: clean" badge would move somebody from "I will open
	 * this carefully" to "the site checked it". Both agreement classes run this one scan, so
	 * there is a single set of bounds to keep in step.
	 *
	 * @param string $bytes The file's contents.
	 * @return array{ok: bool, reason: string, flags: string[]}
	 */
	public static function inspect( $bytes ) {
		$bytes    = (string) $bytes;
		$haystack = self::decode_names( $bytes );

		foreach ( self::inflated_streams( $bytes ) as $stream ) {
			$haystack .= "\n" . self::decode_names( $stream );
		}

		$protected = false;

		foreach ( self::SCAN_REFUSALS as $name => $reason ) {
			if ( ! self::names_contain( $haystack, $name ) ) {
				continue;
			}

			// A protected PDF that opens without a password, as a signed or edit-restricted one does,
			// is one an Administrator can open, so it is kept, with a flag that the scan could not see
			// inside its encrypted streams (Scan release 2, IDB-01). One that needs a password, or whose
			// protection this check cannot read, is refused, each in words that are true for it.
			// A name found with no dictionary to read behind it, as inside a compressed stream, is protection
			// this check cannot read.
			if ( '/Encrypt' === $name ) {
				$found = self::protection( $bytes );
				$opens = '' === $found['handler'] ? null : $found['opens'];

				if ( true === $opens ) {
					$protected = true;
					continue;
				}

				$reason = null === $opens ? self::REFUSE_UNREAD : $reason;
			}

			return array(
				'ok'     => false,
				'reason' => $reason,
				'flags'  => array(),
			);
		}

		$flags = $protected ? array( '/Encrypt' ) : array();

		foreach ( self::SCAN_FLAGS as $name ) {
			if ( self::names_contain( $haystack, $name ) ) {
				$flags[] = $name;
			}
		}

		return array(
			'ok'     => true,
			'reason' => '',
			'flags'  => $flags,
		);
	}

	/**
	 * What protects a PDF, read off its encryption dictionary, and whether it opens without a password.
	 *
	 * `opens` is true for a file with no `/Encrypt` in its trailer, and for one whose standard security
	 * handler authenticates the empty user password at a revision in `OPEN_REVISIONS`, as the PDF standard
	 * does it: for revisions 2 to 4, ISO 32000-1, 7.6.3.3 and 7.6.3.4 (algorithms 2, 4 and 5); for revision
	 * 6, ISO 32000-2, 7.6.4.4.10 (algorithm 11, on the hash of algorithm 2.B), and for revision 5 the same
	 * with one SHA-256 for the hash. Such a file opens in any viewer and is protected against changes only.
	 * It is false when the empty password fails there: the file needs a password to open. It is null for
	 * anything this check cannot read: no dictionary to be had, another handler, another revision, parts
	 * that do not fit the revision (its `/V`, its key's length, its cipher, an `/O` or `/U` of the wrong
	 * size), a missing `/ID` where the revision uses one, or revision 6 on a host without OpenSSL. Nothing
	 * of the file is decrypted or inflated: the authentication reads a few strings and numbers from one
	 * dictionary.
	 *
	 * @param string $bytes The file's contents.
	 * @return array{handler: string, v: int, r: int, opens: bool|null}
	 */
	public static function protection( $bytes ) {
		$bytes = (string) $bytes;
		$found = array(
			'handler' => '',
			'v'       => 0,
			'r'       => 0,
			'opens'   => true,
		);

		$dict = self::encrypt_dictionary( $bytes );

		if ( null === $dict ) {
			// A raw /Encrypt the walk could not follow is unread; so is one spelled with #-escapes, found without
			// copying the file (`escaped_name()`).
			$found['opens'] = ( false !== strpos( $bytes, '/Encrypt' ) || 1 === preg_match( self::escaped_name( '/Encrypt' ), $bytes ) ) ? null : true;

			return $found;
		}

		$top = self::top_level( $dict );

		$found['handler'] = preg_match( '#/Filter\s*/([A-Za-z0-9.]+)#', $top, $m ) ? $m[1] : '';
		$found['v']       = preg_match( '#/V\s+(\d+)#', $top, $m ) ? (int) $m[1] : 0;
		$found['r']       = preg_match( '#/R\s+(\d+)#', $top, $m ) ? (int) $m[1] : 0;
		$found['opens']   = null;

		if ( 'Standard' !== $found['handler'] || ! in_array( $found['r'], self::OPEN_REVISIONS, true ) ) {
			return $found;
		}

		$user = self::string_after( $top, '/U' );

		// **Revisions 5 and 6, AES-256.** The user string is the whole question: its first 32 bytes are a hash of
		// the password and of the 8 bytes after them, the validation salt. The owner string, the permissions and
		// the file's ID take no part. The dictionary has to be the standard's own shape, /V 5 with the standard
		// crypt filter's /AESV3, or it is unread; a user string longer than its 48 bytes is read as viewers read
		// it, by its first 48. The empty password is tried as the user's alone: a file with a user password and
		// no owner password, which a tool that also tries it as the owner's opens, needs a password here.
		if ( $found['r'] >= 5 ) {
			if ( 5 !== $found['v'] || null === $user || strlen( $user ) < 48 || ! ( preg_match( '#/StdCF\s*<<(.*?)>>#s', $dict, $filter ) && preg_match( '#/CFM\s*/AESV3(?![0-9A-Za-z])#', $filter[1] ) ) ) {
				return $found;
			}

			$salt = substr( $user, 32, 8 );
			$hash = 5 === $found['r'] ? hash( 'sha256', $salt, true ) : self::hash_r6( $salt );

			if ( null !== $hash ) {
				$found['opens'] = hash_equals( substr( $user, 0, 32 ), $hash );
			}

			return $found;
		}

		$owner = self::string_after( $top, '/O' );
		$id    = self::first_id( $bytes );

		if ( ! preg_match( '#/P\s+(-?\d+)#', $top, $m ) || null === $owner || null === $user || null === $id || 32 !== strlen( $owner ) || 32 !== strlen( $user ) ) {
			return $found;
		}

		$permissions = (int) $m[1];

		// At /V 4 the key's length is the crypt filter's, and the one proved is the standard filter's AES-128
		// (`/CFM /AESV2`); any other is unread rather than guessed.
		if ( 4 === $found['v'] && ! ( preg_match( '#/StdCF\s*<<(.*?)>>#s', $dict, $filter ) && preg_match( '#/CFM\s*/AESV2(?![0-9A-Za-z])#', $filter[1] ) ) ) {
			return $found;
		}

		// The key's length: /Length in bits at /V 1 and /V 2, 40 when it is not given; 128 bits for AESV2 at /V 4.
		$bits = 4 === $found['v'] ? 128 : ( preg_match( '#/Length\s+(\d+)#', $top, $len ) ? (int) $len[1] : 40 );

		// Each revision has its own /V, and revision 2 its one length of key, 40 bits.
		if ( $bits < 40 || $bits > 128 || 0 !== $bits % 8 || ( 4 === $found['r'] && 4 !== $found['v'] ) || ( 3 === $found['r'] && 2 !== $found['v'] ) || ( 2 === $found['r'] && ( 1 !== $found['v'] || 40 !== $bits ) ) ) {
			return $found;
		}

		$metadata = 4 === $found['r'] && preg_match( '#/EncryptMetadata\s+false#', $top ) ? "\xff\xff\xff\xff" : '';
		$pad      = (string) hex2bin( self::PASSWORD_PAD );

		// Algorithm 2, with the empty password: the padding alone, then the owner string, the
		// permissions as four bytes low first, the file's first ID, and the metadata bytes at /R 4.
		$length = (int) ( $bits / 8 );
		$hash   = md5( $pad . $owner . pack( 'V', $permissions & 0xFFFFFFFF ) . $id . $metadata, true );

		// Revision 2 takes its key from this one hash; from revision 3 on it is hashed 50 times more.
		if ( $found['r'] >= 3 ) {
			for ( $round = 0; $round < 50; $round++ ) {
				$hash = md5( substr( $hash, 0, $length ), true );
			}
		}

		$key = substr( $hash, 0, $length );

		// Revision 2, algorithm 4: the padding encrypted once with the key is the whole user string.
		if ( 2 === $found['r'] ) {
			$found['opens'] = hash_equals( $user, self::rc4( $key, $pad ) );

			return $found;
		}

		// Algorithm 5: the padding and the ID hashed, then RC4 with the key, then 19 times more with the
		// key's bytes each XORed with the round. The first 16 bytes match /U when the password opens it.
		$check = self::rc4( $key, md5( $pad . $id, true ) );

		for ( $round = 1; $round <= 19; $round++ ) {
			$check = self::rc4( $key ^ str_repeat( chr( $round ), $length ), $check );
		}

		$found['opens'] = hash_equals( substr( $user, 0, 16 ), $check );

		return $found;
	}

	/**
	 * Revision 6's hash of the empty password and a salt (ISO 32000-2, 7.6.4.3.4, algorithm 2.B), 32 bytes; null
	 * where it cannot be worked out, on a host without OpenSSL, which gives PHP its AES.
	 *
	 * The first hash is SHA-256. Each round encrypts 64 copies of the hash so far with AES-128 in CBC mode, the
	 * hash's first 16 bytes the key and its next 16 the start, and hashes the result with SHA-256, SHA-384 or
	 * SHA-512, chosen by the first 16 encrypted bytes read as one number, modulo 3. A password would be in each
	 * copy too; the empty one adds nothing. At least 64 rounds and at most `HASH_MAX_ROUNDS`, on four kilobytes
	 * at a time: what it costs does not depend on the file.
	 *
	 * @param string $salt The 8 bytes hashed with the password.
	 * @return string|null
	 */
	private static function hash_r6( $salt ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return null;
		}

		$hash = hash( 'sha256', $salt, true );

		for ( $round = 1; $round <= self::HASH_MAX_ROUNDS; $round++ ) {
			$block = str_repeat( $hash, 64 );
			$out   = openssl_encrypt( $block, 'aes-128-cbc', substr( $hash, 0, 16 ), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr( $hash, 16, 16 ) );

			if ( ! is_string( $out ) || strlen( $out ) !== strlen( $block ) ) {
				return null;
			}

			// 256 leaves 1 when divided by 3, so 16 bytes read as one number leave what their sum leaves.
			$with = array( 'sha256', 'sha384', 'sha512' );
			$hash = hash( $with[ array_sum( unpack( 'C16', $out ) ) % 3 ], $out, true );

			if ( $round >= 64 && ord( $out[ strlen( $out ) - 1 ] ) <= $round - 32 ) {
				return substr( $hash, 0, 32 );
			}
		}

		return null;
	}

	/**
	 * The encryption dictionary the file's last trailer names, as text, or null when there is none to read.
	 *
	 * The last `/Encrypt` reference wins, as the last trailer of a file updated in increments does, and
	 * the last definition of the object it names. A dictionary written in the trailer itself is read too.
	 * The dictionary is never in an object stream (ISO 32000-1, 7.5.7), so it is plain text in the file.
	 *
	 * @param string $bytes The file's contents.
	 * @return string|null
	 */
	private static function encrypt_dictionary( $bytes ) {
		// The last /Encrypt that is a reference or a dictionary, walked back from the file's end, never matched over the
		// whole file (Scan release 2): `/EncryptMetadata` and other mentions are stepped over, within WALK_MAX_STEPS.
		$last = self::last_at( $bytes, '/Encrypt', '#\G/Encrypt\s*(?:(\d+)\s+(\d+)\s+R|(<<))#' );

		if ( null === $last ) {
			return null;
		}

		if ( isset( $last[3] ) && '<<' === $last[3][0] ) {
			return self::dictionary_at( $bytes, (int) $last[3][1] );
		}

		$pattern = '#(?<![0-9])' . (int) $last[1][0] . '\s+' . (int) $last[2][0] . '\s+obj\s*#';
		$def     = null;
		$from    = 0;

		// The object's last definition, walked forward one match at a time; a file that defines it more often than
		// WALK_MAX_STEPS is unread.
		$step = 0;

		while ( 1 === preg_match( $pattern, $bytes, $hit, PREG_OFFSET_CAPTURE, $from ) ) {
			if ( ++$step > self::WALK_MAX_STEPS ) {
				return null;
			}

			$def  = $hit[0];
			$from = (int) $hit[0][1] + strlen( $hit[0][0] );
		}

		if ( null === $def ) {
			return null;
		}

		$at = (int) $def[1] + strlen( $def[0] );

		return '<<' === substr( $bytes, $at, 2 ) ? self::dictionary_at( $bytes, $at ) : null;
	}

	/**
	 * The last place a token starts where a pattern anchored at it (`\G`) matches, walked back from the file's end with
	 * `strrpos()`: the match, with its offsets, or null when there is none within WALK_MAX_STEPS tokens.
	 *
	 * @param string $bytes   The file's contents.
	 * @param string $token   The literal every match starts with.
	 * @param string $pattern The pattern, anchored with `\G`.
	 * @return array|null
	 */
	private static function last_at( $bytes, $token, $pattern ) {
		$end = strlen( $bytes );

		for ( $step = 0; $step < self::WALK_MAX_STEPS && $end > 0; $step++ ) {
			$at = strrpos( $bytes, $token, $end - strlen( $bytes ) - 1 );

			if ( false === $at ) {
				return null;
			}

			if ( preg_match( $pattern, $bytes, $hit, PREG_OFFSET_CAPTURE, $at ) ) {
				return $hit;
			}

			$end = $at;
		}

		return null;
	}

	/**
	 * A pattern for a PDF name with any of its characters written as `#` and two hex digits, ending at a delimiter, so
	 * the raw file is searched for it as `decode_names()` would find it, without a decoded copy.
	 *
	 * @param string $name The name, leading slash included.
	 * @return string
	 */
	private static function escaped_name( $name ) {
		$out = '';

		foreach ( str_split( substr( (string) $name, 1 ) ) as $char ) {
			$out .= '(?:' . preg_quote( $char, '/' ) . '|#' . sprintf( '%02x', ord( $char ) ) . ')';
		}

		return '/\/' . $out . '(?![0-9A-Za-z])/i';
	}

	/**
	 * The dictionary that opens at an offset, to its matching `>>`, within `DICT_MAX` bytes; null past them.
	 *
	 * @param string $bytes The file's contents.
	 * @param int    $at    Where its `<<` is.
	 * @return string|null
	 */
	private static function dictionary_at( $bytes, $at ) {
		$text  = substr( $bytes, $at, self::DICT_MAX );
		$depth = 0;
		$size  = strlen( $text );

		for ( $i = 0; $i < $size; $i++ ) {
			$two = substr( $text, $i, 2 );

			if ( '(' === $text[ $i ] ) {
				$i = self::literal_end( $text, $i );
			} elseif ( '<<' === $two ) {
				++$depth;
				++$i;
			} elseif ( '>>' === $two ) {
				--$depth;
				++$i;

				if ( 0 === $depth ) {
					return substr( $text, 0, $i + 1 );
				}
			}
		}

		return null;
	}

	/**
	 * A dictionary's own level: its nested dictionaries taken out, so a key is read where it belongs
	 * (the crypt filter's /Length 16 is not the dictionary's /Length).
	 *
	 * @param string $dict The dictionary, `<<` to `>>`.
	 * @return string
	 */
	private static function top_level( $dict ) {
		$out   = '';
		$depth = 0;
		$size  = strlen( $dict );

		for ( $i = 0; $i < $size; $i++ ) {
			$two = substr( $dict, $i, 2 );

			if ( '(' === $dict[ $i ] ) {
				$end = self::literal_end( $dict, $i );

				if ( $depth <= 1 ) {
					$out .= substr( $dict, $i, $end - $i + 1 );
				}

				$i = $end;
			} elseif ( '<<' === $two ) {
				++$depth;
				++$i;
				$out .= 1 === $depth ? '<<' : ' ';
			} elseif ( '>>' === $two ) {
				$out .= 1 === $depth ? '>>' : ' ';
				--$depth;
				++$i;
			} elseif ( $depth <= 1 ) {
				$out .= $dict[ $i ];
			}
		}

		return $out;
	}

	/**
	 * Where a literal string that opens at an offset ends: its balanced `)`, its escapes skipped.
	 *
	 * @param string $text Text holding the string.
	 * @param int    $at   Where its `(` is.
	 * @return int The offset of its `)`, or the text's last offset when it is not closed.
	 */
	private static function literal_end( $text, $at ) {
		$depth = 0;
		$size  = strlen( $text );

		for ( $i = $at; $i < $size; $i++ ) {
			if ( '\\' === $text[ $i ] ) {
				++$i;
			} elseif ( '(' === $text[ $i ] ) {
				++$depth;
			} elseif ( ')' === $text[ $i ] ) {
				--$depth;

				if ( 0 === $depth ) {
					return $i;
				}
			}
		}

		return $size - 1;
	}

	/**
	 * The string a key holds, as bytes: a hex string or a literal one with its escapes undone; null for
	 * none.
	 *
	 * @param string $text A dictionary's own level.
	 * @param string $key  The key, slash included.
	 * @return string|null
	 */
	private static function string_after( $text, $key ) {
		if ( ! preg_match( '#' . preg_quote( $key, '#' ) . '(?![0-9A-Za-z])\s*([<(])#', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}

		$at = (int) $m[1][1];

		if ( '<' === $m[1][0] ) {
			$end = strpos( $text, '>', $at );

			if ( false === $end ) {
				return null;
			}

			$hex = (string) preg_replace( '/\s+/', '', substr( $text, $at + 1, $end - $at - 1 ) );

			if ( ! preg_match( '/^[0-9A-Fa-f]*$/', $hex ) ) {
				return null;
			}

			return (string) hex2bin( 0 === strlen( $hex ) % 2 ? $hex : $hex . '0' );
		}

		return self::unescape( substr( $text, $at + 1, self::literal_end( $text, $at ) - $at - 1 ) );
	}

	/**
	 * A literal string's escapes undone (ISO 32000-1, 7.3.4.2): the named ones, up to three octal digits,
	 * an escaped line end that is no character, and a bare line end read as one line feed.
	 *
	 * @param string $raw The bytes between the parentheses.
	 * @return string
	 */
	private static function unescape( $raw ) {
		$named = array(
			'n' => "\n",
			'r' => "\r",
			't' => "\t",
			'b' => "\x08",
			'f' => "\x0c",
		);

		return (string) preg_replace_callback(
			'/\\\\([0-7]{1,3}|\r\n|.)|\r\n?/s',
			static function ( $m ) use ( $named ) {
				if ( '\\' !== $m[0][0] ) {
					return "\n";
				}

				$c = $m[1];

				if ( preg_match( '/^[0-7]+$/', $c ) ) {
					return chr( octdec( $c ) & 0xFF );
				}

				if ( "\r\n" === $c || "\n" === $c || "\r" === $c ) {
					return '';
				}

				return isset( $named[ $c ] ) ? $named[ $c ] : $c;
			},
			(string) $raw
		);
	}

	/**
	 * The first of the file's two IDs, from its last trailer, as bytes; null when it has none.
	 *
	 * @param string $bytes The file's contents.
	 * @return string|null
	 */
	private static function first_id( $bytes ) {
		// The last /ID, walked back from the end (Scan release 2), never matched over the whole file.
		$last = self::last_at( $bytes, '/ID', '#\G/ID\s*\[#' );

		if ( null === $last ) {
			return null;
		}

		return self::string_after( '/ID ' . substr( $bytes, (int) $last[0][1] + strlen( $last[0][0] ), 512 ), '/ID' );
	}

	/**
	 * RC4, which the standard handler's revisions 2 to 4 are built on, for the 32 bytes of a check.
	 *
	 * Written out, since OpenSSL 3 keeps the cipher in a provider most hosts do not load.
	 *
	 * @param string $key  The key, 5 to 16 bytes.
	 * @param string $data The bytes.
	 * @return string
	 */
	private static function rc4( $key, $data ) {
		$s   = range( 0, 255 );
		$j   = 0;
		$len = strlen( $key );

		for ( $i = 0; $i < 256; $i++ ) {
			$j       = ( $j + $s[ $i ] + ord( $key[ $i % $len ] ) ) % 256;
			$t       = $s[ $i ];
			$s[ $i ] = $s[ $j ];
			$s[ $j ] = $t;
		}

		$out  = '';
		$i    = 0;
		$j    = 0;
		$size = strlen( $data );

		for ( $n = 0; $n < $size; $n++ ) {
			$i       = ( $n + 1 ) % 256;
			$j       = ( $j + $s[ $i ] ) % 256;
			$t       = $s[ $i ];
			$s[ $i ] = $s[ $j ];
			$s[ $j ] = $t;
			$out    .= chr( ord( $data[ $n ] ) ^ $s[ ( $s[ $i ] + $s[ $j ] ) % 256 ] );
		}

		return $out;
	}

	/**
	 * Undo PDF's `#xx` name escapes.
	 *
	 * A name in a PDF may be written with any of its characters as `#` and two hex digits, so
	 * `/Launch` is also `/L#61unch` and `/#4C#61#75#6E#63#68`. A scan that searched the raw
	 * bytes would pass every one of those, which is why this runs first and over both the
	 * raw file and each inflated stream.
	 *
	 * @param string $bytes Anything to search.
	 * @return string
	 */
	private static function decode_names( $bytes ) {
		return (string) preg_replace_callback(
			'/#([0-9A-Fa-f]{2})/',
			static function ( $escape ) {
				return chr( hexdec( $escape[1] ) );
			},
			(string) $bytes
		);
	}

	/**
	 * Whether a haystack names a PDF name, and not merely a longer one beginning with it.
	 *
	 * `/JS` must not match inside `/JSomething`, and `/AA` must not match `/AArgh`. A PDF
	 * name ends at a delimiter, so the test is the name followed by anything that is not a
	 * name character.
	 *
	 * @param string $haystack Decoded bytes.
	 * @param string $name     The name, leading slash included.
	 * @return bool
	 */
	private static function names_contain( $haystack, $name ) {
		return 1 === preg_match( '/' . preg_quote( (string) $name, '/' ) . '(?![0-9A-Za-z])/', (string) $haystack );
	}

	/**
	 * Every `FlateDecode` stream in a file, inflated, within a budget.
	 *
	 * The interesting half of the scan. A hostile PDF does not write `/Launch` where a text
	 * search would find it; it writes it inside a compressed object stream. Each `stream`
	 * keyword is found (never `endstream`, which the lookbehind excludes), the dictionary in
	 * front of it is checked for `/FlateDecode`, and what follows is inflated.
	 *
	 * The budget is the other half. A few hundred bytes of zlib can expand into gigabytes, so
	 * a scan meant to protect the reviewer must not become the way to exhaust the site's
	 * memory: at most `SCAN_MAX_STREAMS` streams, at most `SCAN_MAX_STREAM` bytes out of each
	 * and `SCAN_MAX_TOTAL` in all. A stream that would exceed its own bound is skipped rather
	 * than partly read, and this is one of the bounds `inspect()` means when it says the scan
	 * is a courtesy and not evidence.
	 *
	 * @param string $bytes The file's contents.
	 * @return string[] The inflated streams, in file order.
	 */
	private static function inflated_streams( $bytes ) {
		$out   = array();
		$total = 0;

		if ( ! preg_match_all( '/(?<![A-Za-z])stream(\r\n|\r|\n)?/', $bytes, $hits, PREG_OFFSET_CAPTURE ) ) {
			return $out;
		}

		foreach ( $hits[0] as $index => $hit ) {
			if ( $index >= self::SCAN_MAX_STREAMS || $total >= self::SCAN_MAX_TOTAL ) {
				break;
			}

			$at   = (int) $hit[1];
			$back = min( 2048, $at );

			// A window rather than a parser. A filter named further back than this is one
			// this scan does not claim to find.
			if ( ! self::names_contain( self::decode_names( substr( $bytes, $at - $back, $back ) ), '/FlateDecode' ) ) {
				continue;
			}

			$from  = $at + strlen( $hit[0] );
			$end   = strpos( $bytes, 'endstream', $from );
			$body  = false === $end ? substr( $bytes, $from ) : substr( $bytes, $from, $end - $from );
			$plain = self::inflate( $body );

			if ( '' === $plain ) {
				continue;
			}

			$out[]  = $plain;
			$total += strlen( $plain );
		}

		return $out;
	}

	/**
	 * Inflate one stream body, bounded, whichever of the two shapes it is in.
	 *
	 * `gzuncompress()` reads the zlib wrapper nearly every producer writes; `gzinflate()`
	 * reads the raw deflate a few write instead. Both answer false for data they cannot read,
	 * which for a PDF full of images is the normal case rather than an error, so both are
	 * silenced. Both are given the output bound as well, but PHP grows its buffer in rounds
	 * and looks at the total between them, so a stream a little past the bound still comes
	 * back whole: what came back over the budget is dropped at the end rather than searched,
	 * which is what makes the budget a budget.
	 *
	 * @param string $body The compressed bytes.
	 * @return string The inflated bytes, or '' when there are none to be had.
	 */
	private static function inflate( $body ) {
		if ( '' === $body || ! function_exists( 'gzuncompress' ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A stream this scan cannot read is a normal part of a normal PDF, not a condition worth a warning in the host's log on every upload.
		$plain = @gzuncompress( $body, self::SCAN_MAX_STREAM );

		if ( ! is_string( $plain ) || '' === $plain ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As above, for the producers that write a raw deflate stream with no zlib header.
			$plain = @gzinflate( $body, self::SCAN_MAX_STREAM );
		}

		if ( ! is_string( $plain ) || strlen( $plain ) > self::SCAN_MAX_STREAM ) {
			return '';
		}

		return $plain;
	}
}
