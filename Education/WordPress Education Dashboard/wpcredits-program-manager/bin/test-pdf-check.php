<?php
/**
 * WPCPM_Pdf_Check: is this a PDF, and what does a bounded scan find inside it?
 *
 * The scanner the Collaboration Agreement grew and the sponsor agreement now shares (design
 * spec of 4 September 2026, section 3 decision 1 and section 8.2). Four things are worth
 * pinning here rather than only through a handler:
 *
 * - **The name check and the byte check are different questions.** `named_pdf()` asks
 *   WordPress's own map about the extension and the declared type; `has_magic()` and
 *   `mime_of()` ask the bytes. A renamed file passes one and fails the other, which is the
 *   whole reason both are called.
 * - **The two refusals, and only two.** `/Encrypt` and `/Launch`. Everything else is a flag.
 * - **The two ways round a naive search.** A name written with `#` escapes, and a name hidden
 *   inside a `FlateDecode` stream. Both are undone before the search.
 * - **The budget is a budget.** A stream that would inflate past it is skipped rather than
 *   read, which is also a limit on what the scan finds, and the design says so out loud. All
 *   three bounds are run at their boundaries and the scan's memory is given a number, because
 *   two of them were asserted only as constants and a mutation that dropped the loop guard
 *   killed no suite in the battery (FSUIT-2).
 *
 * Real temporary files throughout, and the real `finfo` extension: a scanner asserted against
 * a stub of the thing it exists to double-check is a scanner asserted against nothing.
 *
 * And a fifth, since 1.122.23: **the name check is not the media library's question.** WordPress's
 * map also asks whether the person signed in may put such a file in the media library, and a
 * sponsor's member writing posts may put images there alone (`WPCPM_Sponsor_Posts::limit_mimes()`),
 * so the member's signed agreement, a valid PDF, was refused as "not a PDF". The fence is the real
 * one here, hooked as the sponsor posts hook it, and WordPress's map asks the allowed types as core
 * does.
 *
 * Run from the plugin root:  php bin/test-pdf-check.php
 *
 * @package WPCreditsProgramManager
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/stubs/temp-dir.php';
require_once __DIR__ . '/stubs/caps.php';

// Who is signed in, and who manages the program: an Administrator (1), a sponsor's member writing
// posts (60) and an institution's member (50).
$GLOBALS['uid']    = 0;
$GLOBALS['manage'] = array( 1 );
function get_current_user_id() { return (int) $GLOBALS['uid']; }
function __( $s, $d = null ) { return $s; }

// The filters as WordPress runs them: by priority, then in the order they were added.
$GLOBALS['filters'] = array();
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) {
	$GLOBALS['filters'][ $hook ][ $priority ][] = $callback;
	return true;
}
function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['filters'][ $hook ][ $priority ] ?? array() as $n => $held ) {
		if ( $held === $callback ) {
			unset( $GLOBALS['filters'][ $hook ][ $priority ][ $n ] );
			return true;
		}
	}
	return false;
}
function has_filter( $hook, $callback ) {
	foreach ( $GLOBALS['filters'][ $hook ] ?? array() as $priority => $held ) {
		if ( in_array( $callback, $held, true ) ) {
			return $priority;
		}
	}
	return false;
}
function apply_filters( $hook, $value, ...$args ) {
	$by_priority = $GLOBALS['filters'][ $hook ] ?? array();
	ksort( $by_priority );
	foreach ( $by_priority as $held ) {
		foreach ( $held as $callback ) {
			$value = call_user_func( $callback, $value, ...$args );
		}
	}
	return $value;
}

/**
 * The types the person signed in may upload, as core's `get_allowed_mime_types()` gives them: the
 * site's list, which the `upload_mimes` filter decides.
 *
 * @param mixed $user The account, or null for the one signed in.
 * @return array
 */
function get_allowed_mime_types( $user = null ) {
	return apply_filters(
		'upload_mimes',
		array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'gif'          => 'image/gif',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'mp4|m4v'      => 'video/mp4',
		),
		$user
	);
}

/**
 * WordPress's own name-and-type map, as core's `wp_check_filetype_and_ext()` asks it, over the real
 * finfo: the extension against the map given (or, with none, the types the person may upload, as the
 * media library asks it), the bytes, which must say the same type, and last, as core asks of every
 * file, a type the person signed in may upload.
 *
 * @param string     $file     Path on disk.
 * @param string     $filename The name the file came with.
 * @param array|null $mimes    The map the caller allows.
 * @return array
 */
function wp_check_filetype_and_ext( $file, $filename, $mimes = null ) {
	$ext  = false;
	$type = false;

	// A map that throws mid-question, as another plugin's filter on it can.
	if ( ! empty( $GLOBALS['map_throws'] ) ) {
		throw new RuntimeException( 'The map threw.' );
	}

	foreach ( null === $mimes ? get_allowed_mime_types() : $mimes as $extensions => $mime ) {
		if ( preg_match( '!\.(' . $extensions . ')$!i', (string) $filename, $found ) ) {
			$ext  = strtolower( $found[1] );
			$type = $mime;
			break;
		}
	}

	if ( $type && function_exists( 'finfo_open' ) && is_readable( $file ) ) {
		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		$real  = $finfo ? (string) finfo_file( $finfo, $file ) : '';

		if ( '' !== $real && $real !== $type ) {
			$ext  = false;
			$type = false;
		}
	}

	// The mime type must be allowed.
	if ( $type && ! in_array( $type, get_allowed_mime_types(), true ) ) {
		$ext  = false;
		$type = false;
	}

	return array( 'ext' => $ext, 'type' => $type, 'proper_filename' => false );
}

/** Whose member each account is: the sponsor posts' fence asks it. */
class WPCPM_Sponsor_Members {
	public static function sponsor_of( $user_id ) { return 60 === (int) $user_id ? 'recSEED0000000101' : ''; }
}

require_once __DIR__ . '/../includes/class-wpcpm-roles.php';
require_once __DIR__ . '/../includes/class-wpcpm-pdf-check.php';
require_once __DIR__ . '/../includes/modules/class-wpcpm-sponsor-posts.php';

// The fence, hooked for everyone as `WPCPM_Sponsor_Posts::init()` hooks it.
add_filter( 'upload_mimes', array( 'WPCPM_Sponsor_Posts', 'limit_mimes' ) );

$fail = 0; $checks = 0;

/**
 * One assertion.
 *
 * @param string $label    What is being asserted.
 * @param mixed  $actual   What the code answered.
 * @param mixed  $expected What it should have answered.
 */
function ck( $label, $actual, $expected ) {
	global $fail, $checks;
	++$checks;
	if ( $actual === $expected ) { echo "ok   $label\n"; return; }
	++$fail;
	echo "FAIL $label\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
}

/**
 * A real file on disk, in this run's own folder, which goes when the run ends.
 *
 * @param string $bytes     What to write.
 * @param string $extension The extension, without the dot.
 * @return string The path.
 */
function temp_file( $bytes, $extension = 'pdf' ) {
	$path = wpcpm_test_tempnam( 'wpcpm-pdf-', $extension );
	file_put_contents( $path, $bytes );

	return $path;
}

/**
 * A minimal PDF every check passes.
 *
 * @param string $extra Anything to append before the trailer.
 * @return string
 */
function pdf_bytes( $extra = '' ) {
	return "%PDF-1.4\n"
		. "1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
		. "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
		. "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\n"
		. $extra
		. "trailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
}

/**
 * A PDF object whose stream is deflated, so the scan has to inflate it to see inside.
 *
 * @param string $inside What the stream says once inflated.
 * @return string
 */
function pdf_flate_object( $inside ) {
	$body = gzcompress( $inside );

	return "4 0 obj<</Length " . strlen( $body ) . "/Filter/FlateDecode>>stream\n" . $body . "\nendstream endobj\n";
}

echo "=== Is this a PDF at all ===\n";
$good = temp_file( pdf_bytes() );
$text = temp_file( "Not a PDF at all.\n", 'pdf' );
$png  = temp_file( base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ), 'pdf' );

ck( 'a real PDF named .pdf passes the name check', WPCPM_Pdf_Check::named_pdf( $good, 'signed.pdf' ), true );
ck( 'the same bytes named .exe do not', WPCPM_Pdf_Check::named_pdf( $good, 'signed.exe' ), false );
ck( 'a PNG named .pdf does not: the name says one thing and the bytes another', WPCPM_Pdf_Check::named_pdf( $png, 'signed.pdf' ), false );
ck( 'the magic bytes are read off the file contents', array( WPCPM_Pdf_Check::has_magic( file_get_contents( $good ) ), WPCPM_Pdf_Check::has_magic( file_get_contents( $text ) ), WPCPM_Pdf_Check::has_magic( '' ) ), array( true, false, false ) );
ck( 'finfo names the type', WPCPM_Pdf_Check::mime_of( $good ), 'application/pdf' );
ck( 'and a host with no fileinfo answers nothing rather than a wrong type', function_exists( 'finfo_open' ) ? 'application/pdf' : '', WPCPM_Pdf_Check::mime_of( $good ) );
ck( 'an empty type agrees, because a host without fileinfo may still send an agreement', array( WPCPM_Pdf_Check::mime_agrees( '' ), WPCPM_Pdf_Check::mime_agrees( 'application/pdf' ), WPCPM_Pdf_Check::mime_agrees( 'image/png' ) ), array( true, true, false ) );
ck( 'a missing file is not a PDF and does not warn', array( WPCPM_Pdf_Check::named_pdf( '/no/such/file.pdf', 'x.pdf' ), WPCPM_Pdf_Check::mime_of( '/no/such/file.pdf' ) ), array( false, '' ) );

echo "\n=== inspect(): two refusals, five flags, and the two ways round a naive search ===\n";
ck( 'a minimal PDF passes with nothing to report', WPCPM_Pdf_Check::inspect( pdf_bytes() ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
ck( 'an empty string is nothing to report rather than a crash', WPCPM_Pdf_Check::inspect( '' ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
ck( '/Encrypt refuses by name when its dictionary cannot be read (Scan release 2: the reason is that, not a password)', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</Encrypt 6 0 R>>endobj\n" ) ), array( 'ok' => false, 'reason' => 'agreement-protection-unread', 'flags' => array() ) );
ck( '/Launch refuses by name', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/Launch/F(calc.exe)>>endobj\n" ) ), array( 'ok' => false, 'reason' => 'agreement-launch', 'flags' => array() ) );
ck( 'a hash-escaped name is decoded first', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/L#61unch/F(calc.exe)>>endobj\n" ) )['reason'], 'agreement-launch' );
ck( 'and a fully escaped one', WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/#4C#61#75#6E#63#68>>endobj\n" ) )['reason'], 'agreement-launch' );
ck( 'a name hidden in a deflated stream is inflated first', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</S/Launch/F(calc.exe)>>' ) ) )['reason'], 'agreement-launch' );
ck( 'escaped and deflated at once', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</S/L#61unch>>' ) ) )['reason'], 'agreement-launch' );
ck( '/Encrypt in a stream refuses as well', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['ok'], false );
ck( 'a raw deflate stream with no zlib header is read too', WPCPM_Pdf_Check::inspect( pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzdeflate( '<</S/Launch>>' ) . "\nendstream endobj\n" ) )['reason'], 'agreement-launch' );

$flagged = WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</OpenAction 6 0 R/AA 7 0 R>>endobj\n6 0 obj<</S/JavaScript/JS(app.alert\\(1\\))>>endobj\n8 0 obj<</Type/Filespec/EmbeddedFile 9 0 R>>endobj\n" ) );
ck( 'the flags are recorded and never a refusal', array( $flagged['ok'], $flagged['reason'], $flagged['flags'] ), array( true, '', array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' ) ) );
ck( 'the flag names are the ones a reviewer would search for', WPCPM_Pdf_Check::SCAN_FLAGS, array( '/JavaScript', '/JS', '/OpenAction', '/AA', '/EmbeddedFile' ) );

// What the scan noticed, as the upload notice tells the Administrators: in words, each with the PDF's
// own name for it in brackets, in the order noticed; a name the scanner does not record as stored.
$in_words  = static function ( array $flags ) {
	return is_callable( array( 'WPCPM_Pdf_Check', 'in_words' ) ) ? call_user_func( array( 'WPCPM_Pdf_Check', 'in_words' ), $flags ) : null;
};
$described = array();
foreach ( WPCPM_Pdf_Check::SCAN_FLAGS as $flag ) {
	$described[ $flag ] = $in_words( array( $flag ) );
}
ck(
	'every name the scan records is told in words, with its own name in brackets',
	$described,
	array(
		'/JavaScript'   => 'JavaScript code (/JavaScript)',
		'/JS'           => 'JavaScript code (/JS)',
		'/OpenAction'   => 'an action that runs when the file is opened (/OpenAction)',
		'/AA'           => 'actions that run when a page or a form field is used (/AA)',
		'/EmbeddedFile' => 'a file embedded inside it (/EmbeddedFile)',
	)
);
ck(
	'the notes keep the order the scan noticed them in, a comma between each two; a name the scanner does not record is given as stored; and none is nothing',
	array( $in_words( $flagged['flags'] ), $in_words( array( 'OpenAction', '/Custom' ) ), $in_words( array() ) ),
	array( 'JavaScript code (/JavaScript), JavaScript code (/JS), an action that runs when the file is opened (/OpenAction), actions that run when a page or a form field is used (/AA), a file embedded inside it (/EmbeddedFile)', 'OpenAction, /Custom', '' )
);
ck(
	'a blank stored name is left out, so no note stands empty between two commas, and every other name is kept as stored',
	array( $in_words( array( '', '/OpenAction', '  ', '/AA' ) ), $in_words( array( '' ) ), $in_words( array( '<b>x</b>', '0', '/JavaScript ' ) ) ),
	array( 'an action that runs when the file is opened (/OpenAction), actions that run when a page or a form field is used (/AA)', '', '<b>x</b>, 0, /JavaScript ' )
);

$lookalikes = WPCPM_Pdf_Check::inspect( pdf_bytes( "5 0 obj<</S/JScript/X/AArgh/Y/Launcher>>endobj\n" ) );
ck( 'a name ends at a delimiter: /JSomething, /AArgh and /Launcher are not matches', array( $lookalikes['ok'], $lookalikes['flags'] ), array( true, array() ) );

echo "\n=== A protected PDF that opens without a password (Scan release 2, IDB-01) ===\n";
// The fixtures are Apple's: bin/fixtures/pdf/make-protected-pdfs.swift wrote them with CoreGraphics and PDFKit, so the
// encryption read here is an implementation that is not the plugin's. Two revisions have a real file: /R 3 (RC4,
// with a 40-bit key and with a 128-bit one) and /R 4 (AES-128). Each was written with an owner password only, which
// opens with none and protects against changes, and with a user password too, which is needed to open the file.
$fixture = static function ( $name ) {
	return (string) file_get_contents( __DIR__ . '/fixtures/pdf/' . $name . '.pdf' );
};
$read    = static function ( $name ) use ( $fixture ) {
	$found = WPCPM_Pdf_Check::protection( $fixture( $name ) );
	return array( $found['handler'], $found['v'], $found['r'], $found['opens'] );
};

ck( 'a PDF with no protection has none to read', WPCPM_Pdf_Check::protection( $fixture( 'plain' ) ), array( 'handler' => '', 'v' => 0, 'r' => 0, 'opens' => true ) );
ck( 'and passes the scan with nothing to report', WPCPM_Pdf_Check::inspect( $fixture( 'plain' ) ), array( 'ok' => true, 'reason' => '', 'flags' => array() ) );
ck( 'each fixture\'s handler, /V and /R are read off its encryption dictionary, and an owner password alone opens with the empty one', array(
	'owner-rc4-40'  => $read( 'owner-rc4-40' ),
	'owner-rc4-128' => $read( 'owner-rc4-128' ),
	'owner-aes-128' => $read( 'owner-aes-128' ),
), array(
	'owner-rc4-40'  => array( 'Standard', 2, 3, true ),
	'owner-rc4-128' => array( 'Standard', 2, 3, true ),
	'owner-aes-128' => array( 'Standard', 4, 4, true ),
) );
ck( 'a user password does not open with the empty one, at either revision', array( $read( 'user-rc4-40' ), $read( 'user-rc4-128' ), $read( 'user-aes-128' ) ), array( array( 'Standard', 2, 3, false ), array( 'Standard', 2, 3, false ), array( 'Standard', 4, 4, false ) ) );

// The revisions Apple's writers do not write have real files too (4 December 2026), written by qpdf, another
// implementation again (bin/fixtures/pdf/make-protected-pdfs-qpdf.sh): AES-256 at /R 6, the revision of PDF 2.0, and
// at /R 5 before it (both /V 5), and RC4 with a 40-bit key at /R 2 (/V 1). Each with an owner password only, and with
// a user password too.
ck( 'qpdf\'s files are read the same way: AES-256 at /R 6 and at /R 5, RC4 with 40 bits at /R 2, an owner password alone opening with the empty one', array(
	'owner-aes-256'    => $read( 'owner-aes-256' ),
	'owner-aes-256-r5' => $read( 'owner-aes-256-r5' ),
	'owner-rc4-40-r2'  => $read( 'owner-rc4-40-r2' ),
), array(
	'owner-aes-256'    => array( 'Standard', 5, 6, true ),
	'owner-aes-256-r5' => array( 'Standard', 5, 5, true ),
	'owner-rc4-40-r2'  => array( 'Standard', 1, 2, true ),
) );
ck( 'and a user password does not open with the empty one at those revisions either', array( $read( 'user-aes-256' ), $read( 'user-aes-256-r5' ), $read( 'user-rc4-40-r2' ) ), array( array( 'Standard', 5, 6, false ), array( 'Standard', 5, 5, false ), array( 'Standard', 1, 2, false ) ) );

// Revision 6's hash runs until a round says stop: from round 64 on, once the last byte of a round is no more than the
// round's number less 32 (ISO 32000-2, algorithm 2.B). A file whose hash stops well inside those limits reads right
// under a rule that is off by one, so two more of qpdf's files were picked, out of 700 it wrote, for where theirs
// stops. The rounds are worked out here again, apart from the check, and held to the file's own user string: the
// numbers below are the files', as qpdf wrote them.
$rounds = static function ( $name ) use ( $fixture ) {
	preg_match( '#/U <([0-9a-f]{96})>#i', $fixture( $name ), $m );
	$user = (string) hex2bin( $m[1] );
	$hash = hash( 'sha256', substr( $user, 32, 8 ), true );
	$last = array();
	for ( $round = 1; $round <= 288; $round++ ) {
		$out  = (string) openssl_encrypt( str_repeat( $hash, 64 ), 'aes-128-cbc', substr( $hash, 0, 16 ), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, substr( $hash, 16, 16 ) );
		$hash = hash( array( 'sha256', 'sha384', 'sha512' )[ array_sum( unpack( 'C16', $out ) ) % 3 ], $out, true );
		if ( $round >= 63 ) {
			$last[ $round ] = ord( substr( $out, -1 ) );
		}
		if ( $round >= 64 && end( $last ) <= $round - 32 ) {
			break;
		}
	}
	return array( 'answers' => hash_equals( substr( $user, 0, 32 ), substr( $hash, 0, 32 ) ), 'last bytes' => $last );
};
ck( 'two of qpdf\'s revision 6 files sit on the stop rule\'s edges: one stops at round 64 on a byte of exactly 32, one at round 67 on exactly 35, a round after a byte one over its bound, with round 63 ending on a byte that would stop a later round', array(
	'owner-aes-256-stops-64' => $rounds( 'owner-aes-256-stops-64' ),
	'owner-aes-256-stops-67' => $rounds( 'owner-aes-256-stops-67' ),
), array(
	'owner-aes-256-stops-64' => array( 'answers' => true, 'last bytes' => array( 63 => 210, 64 => 32 ) ),
	'owner-aes-256-stops-67' => array( 'answers' => true, 'last bytes' => array( 63 => 24, 64 => 36, 65 => 74, 66 => 35, 67 => 35 ) ),
) );
ck( 'and the check reads both as opening with the empty password: it looks from round 64 on, never from 63 or 65, and stops on the bound itself, never a byte before or after it', array( $read( 'owner-aes-256-stops-64' ), $read( 'owner-aes-256-stops-67' ) ), array( array( 'Standard', 5, 6, true ), array( 'Standard', 5, 6, true ) ) );

// The answer is worked out from the user string, never read off the revision: one digit changed in the string's
// hash, at its first byte or at its last, or in what the hash is made from (the validation salt at /R 5 and 6, the
// permissions at /R 2), and the empty password no longer opens the file.
$flip      = static function ( $hex ) {
	return ( '0' === $hex[0] ? '1' : '0' ) . substr( $hex, 1 );
};
$flip_last = static function ( $hex ) {
	return substr( $hex, 0, -1 ) . ( '0' === substr( $hex, -1 ) ? '1' : '0' );
};
$forged    = array();
foreach ( array( 'owner-aes-256', 'owner-aes-256-r5' ) as $name ) {
	$forged[ $name . ', the hash' ]             = preg_replace_callback( '#/U <([0-9a-f]{64})#i', static function ( $m ) use ( $flip ) { return '/U <' . $flip( $m[1] ); }, $fixture( $name ), 1 );
	$forged[ $name . ', the hash\'s last byte' ] = preg_replace_callback( '#/U <([0-9a-f]{64})#i', static function ( $m ) use ( $flip_last ) { return '/U <' . $flip_last( $m[1] ); }, $fixture( $name ), 1 );
	$forged[ $name . ', the salt' ]             = preg_replace_callback( '#/U <([0-9a-f]{64})([0-9a-f]{16})#i', static function ( $m ) use ( $flip ) { return '/U <' . $m[1] . $flip( $m[2] ); }, $fixture( $name ), 1 );
}
$forged['owner-rc4-40-r2, the string']             = preg_replace_callback( '#/U <([0-9a-f]{64})>#i', static function ( $m ) use ( $flip ) { return '/U <' . $flip( $m[1] ) . '>'; }, $fixture( 'owner-rc4-40-r2' ), 1 );
$forged['owner-rc4-40-r2, the string\'s last byte'] = preg_replace_callback( '#/U <([0-9a-f]{64})>#i', static function ( $m ) use ( $flip_last ) { return '/U <' . $flip_last( $m[1] ) . '>'; }, $fixture( 'owner-rc4-40-r2' ), 1 );
$forged['owner-rc4-40-r2, the permissions']        = str_replace( '/P -12 ', '/P -16 ', $fixture( 'owner-rc4-40-r2' ) );
$told = array();
foreach ( $forged as $case => $bytes ) {
	$told[ $case ] = array( $bytes !== $fixture( explode( ',', $case )[0] ), WPCPM_Pdf_Check::protection( $bytes )['opens'], WPCPM_Pdf_Check::inspect( $bytes )['reason'] );
}
ck( 'a user string that does not answer to the empty password is a file that needs one, whatever its revision says', $told, array_fill_keys( array_keys( $forged ), array( true, false, 'agreement-encrypted' ) ) );
ck( 'at /R 5 and 6 the file\'s ID plays no part, so a file without one is read all the same; at /R 2 it does, and there is nothing to read', array(
	WPCPM_Pdf_Check::protection( preg_replace( '#/ID\s*\[[^\]]*\]#', '', $fixture( 'owner-aes-256' ) ) )['opens'],
	WPCPM_Pdf_Check::protection( preg_replace( '#/ID\s*\[[^\]]*\]#', '', $fixture( 'owner-aes-256-r5' ) ) )['opens'],
	WPCPM_Pdf_Check::protection( preg_replace( '#/ID\s*\[[^\]]*\]#', '', $fixture( 'owner-rc4-40-r2' ) ) )['opens'],
), array( true, true, null ) );

// Revision 4 with the metadata left unencrypted puts four more bytes into the key (ISO 32000-1, algorithm 2, step f).
// qpdf wrote a file of that kind; Apple's writers do not. Read with those bytes it opens; the same file with the flag
// taken away is a key made without them, which does not answer.
ck( 'a revision 4 file whose metadata is left unencrypted is read with the four bytes that puts into the key', array(
	$read( 'owner-aes-128-clear-metadata' ),
	false !== strpos( $fixture( 'owner-aes-128-clear-metadata' ), '/EncryptMetadata false' ),
	WPCPM_Pdf_Check::protection( str_replace( '/EncryptMetadata false', '/EncryptMetadata true ', $fixture( 'owner-aes-128-clear-metadata' ) ) )['opens'],
), array( array( 'Standard', 4, 4, true ), true, false ) );

// Revision 6's hash runs AES in a loop, which PHP has through OpenSSL. On a host without it the revision is unread,
// as before; revision 5 needs one SHA-256 and is read anywhere. Tried in a PHP of its own with the function taken away.
$without = static function ( $name ) {
	$code = 'define( "ABSPATH", "/" ); function __( $t ) { return $t; } require $argv[1]; echo json_encode( array( function_exists( "openssl_encrypt" ), WPCPM_Pdf_Check::protection( (string) file_get_contents( $argv[2] ) )["opens"] ) );';
	$out  = array();
	exec( escapeshellarg( PHP_BINARY ) . ' -d disable_functions=openssl_encrypt -r ' . escapeshellarg( $code ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/includes/class-wpcpm-pdf-check.php' ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/pdf/' . $name . '.pdf' ) . ' 2>&1', $out );
	return json_decode( (string) end( $out ), true );
};
ck( 'without OpenSSL a revision 6 file is unread, never guessed, and a revision 5 file is still read', array( $without( 'owner-aes-256' ), $without( 'owner-aes-256-r5' ) ), array( array( false, null ), array( false, true ) ) );

$signed = array();
$opened = array( 'owner-rc4-40', 'owner-rc4-128', 'owner-aes-128', 'owner-aes-256', 'owner-aes-256-r5', 'owner-rc4-40-r2' );
foreach ( $opened as $name ) {
	$signed[ $name ] = WPCPM_Pdf_Check::inspect( $fixture( $name ) );
}
ck( 'a PDF protected against changes, as a signed or restricted one is, is accepted with a flag for the reviewer', $signed, array_fill_keys( $opened, array( 'ok' => true, 'reason' => '', 'flags' => array( '/Encrypt' ) ) ) );
ck( 'and the flag says, in words, that it is protected against changes and the scan could not read inside it', $in_words( array( '/Encrypt', '/OpenAction' ) ), 'protection against changes, so the scan could not read inside it (/Encrypt), an action that runs when the file is opened (/OpenAction)' );

$locked = array();
$closed = array( 'user-rc4-40', 'user-rc4-128', 'user-aes-128', 'user-aes-256', 'user-aes-256-r5', 'user-rc4-40-r2' );
foreach ( $closed as $name ) {
	$locked[ $name ] = WPCPM_Pdf_Check::inspect( $fixture( $name ) )['reason'];
}
ck( 'a PDF that needs a password to open is refused as one', $locked, array_fill_keys( $closed, 'agreement-encrypted' ) );

// A user password with no owner password, which qpdf writes at /R 5 and 6 only when told it is insecure
// (bin/fixtures/pdf/make-protected-pdfs-qpdf.sh). qpdf opens such a file with no password, as its owner, because the
// empty password is the owner's; a reader that tries the empty password as the user's alone would ask for one. The
// check tries it as the user's alone, so the file is refused: the Administrator who reviews an agreement may have a
// reader of that kind.
ck( 'a user password with no owner password is still a file that needs one: the empty password is tried as the user\'s, never as the owner\'s', array(
	'user-aes-256-no-owner'    => array( $read( 'user-aes-256-no-owner' ), WPCPM_Pdf_Check::inspect( $fixture( 'user-aes-256-no-owner' ) )['reason'] ),
	'user-aes-256-r5-no-owner' => array( $read( 'user-aes-256-r5-no-owner' ), WPCPM_Pdf_Check::inspect( $fixture( 'user-aes-256-r5-no-owner' ) )['reason'] ),
), array(
	'user-aes-256-no-owner'    => array( array( 'Standard', 5, 6, false ), 'agreement-encrypted' ),
	'user-aes-256-r5-no-owner' => array( array( 'Standard', 5, 5, false ), 'agreement-encrypted' ),
) );

ck( 'a protected PDF that also holds /Launch outside its encrypted streams is still refused for it', WPCPM_Pdf_Check::inspect( $fixture( 'owner-rc4-128' ) . "\n99 0 obj<</S/Launch/F(calc.exe)>>endobj\n" )['reason'], 'agreement-launch' );

// The same dictionary as a producer may write it: /O and /U as literal strings with their escapes, not hex.
$literal = static function ( $hex ) {
	$out = '';
	foreach ( str_split( (string) hex2bin( $hex ) ) as $byte ) {
		$code = ord( $byte );
		$out .= in_array( $byte, array( '(', ')', '\\' ), true ) ? '\\' . $byte : ( $code < 32 || $code > 126 ? sprintf( '\\%03o', $code ) : $byte );
	}
	return '(' . $out . ')';
};
$as_literal = preg_replace_callback( '#/(O|U) <([0-9a-f]{64})>#', static function ( $m ) use ( $literal ) { return '/' . $m[1] . ' ' . $literal( $m[2] ); }, $fixture( 'owner-rc4-128' ) );
ck( 'its /O and /U written as literal strings with escapes read the same', array( $as_literal !== $fixture( 'owner-rc4-128' ), WPCPM_Pdf_Check::protection( $as_literal )['opens'] ), array( true, true ) );

// What the check cannot read is refused, with a sentence of its own: a revision past the ones it knows, a dictionary
// whose parts do not fit its revision (a revision's number over another revision's strings, a key of another length,
// another cipher), a handler that is not the standard one, a dictionary it cannot find, a file with no /ID where the
// revision needs one.
$swap = static function ( $from, $to ) use ( $fixture ) {
	return str_replace( $from, $to, $fixture( 'owner-rc4-40' ) );
};
$six  = static function ( $from, $to ) use ( $fixture ) {
	return str_replace( $from, $to, $fixture( 'owner-aes-256' ) );
};
$two  = static function ( $from, $to ) use ( $fixture ) {
	return str_replace( $from, $to, $fixture( 'owner-rc4-40-r2' ) );
};
$unread = array(
	'/R 5 over an older dictionary'          => $swap( '/V 2 /R 3', '/V 5 /R 5' ),
	'/R 6 over an older dictionary'          => $swap( '/V 2 /R 3', '/V 5 /R 6' ),
	'/R 7'                                   => $six( '/R 6 ', '/R 7 ' ),
	'/R 6 at /V 4'                           => $six( '/V 5 ', '/V 4 ' ),
	'/R 6 with a cipher that is not /AESV3'  => $six( '/CFM /AESV3', '/CFM /AESV2' ),
	'/R 6 with a /U cut short'               => preg_replace( '#/U <([0-9a-f]{64})[0-9a-f]{32}>#i', '/U <$1>', $fixture( 'owner-aes-256' ) ),
	'/R 6 with a /U one byte short'          => preg_replace( '#/U <([0-9a-f]{94})[0-9a-f]{2}>#i', '/U <$1>', $fixture( 'owner-aes-256' ) ),
	'/R 5 with a /U one byte short'          => preg_replace( '#/U <([0-9a-f]{94})[0-9a-f]{2}>#i', '/U <$1>', $fixture( 'owner-aes-256-r5' ) ),
	'/R 2 at /V 2'                           => $two( '/V 1 ', '/V 2 ' ),
	'/R 2 with a longer key'                 => $two( '/Length 40 ', '/Length 128 ' ),
	'another handler'         => $swap( '/Filter /Standard', '/Filter /Adobe.PubSec' ),
	'no dictionary to be had' => pdf_bytes( "5 0 obj<</Encrypt 6 0 R>>endobj\n" ),
	'no /ID'                  => preg_replace( '#/ID \[[^\]]*\]#', '', $fixture( 'owner-rc4-40' ) ),
	'a /U of the wrong size'  => preg_replace( '#/U <([0-9a-f]{32})[0-9a-f]{32}>#', '/U <$1>', $fixture( 'owner-rc4-40' ) ),
);
$said = array();
foreach ( $unread as $case => $bytes ) {
	$said[ $case ] = array( WPCPM_Pdf_Check::protection( $bytes )['opens'], WPCPM_Pdf_Check::inspect( $bytes )['reason'] );
}
ck( 'protection the check cannot read is refused as that, never accepted and never called a password', $said, array_fill_keys( array_keys( $unread ), array( null, 'agreement-protection-unread' ) ) );
ck( 'every changed file above differs from the file it was made of', array_keys( array_filter( $unread, static function ( $bytes ) use ( $fixture ) { return in_array( $bytes, array( $fixture( 'owner-rc4-40' ), $fixture( 'owner-aes-256' ), $fixture( 'owner-aes-256-r5' ), $fixture( 'owner-rc4-40-r2' ) ), true ); } ) ), array() );
// A revision 3 file relabeled as revision 2 is a dictionary revision 2 can read, and its user string is not revision
// 2's: the empty password does not open it, so it is refused as a file that needs one.
ck( 'a revision 3 file relabeled /V 1 /R 2 no longer answers to the empty password', array( WPCPM_Pdf_Check::protection( $swap( '/V 2 /R 3', '/V 1 /R 2' ) )['opens'], WPCPM_Pdf_Check::inspect( $swap( '/V 2 /R 3', '/V 1 /R 2' ) )['reason'] ), array( false, 'agreement-encrypted' ) );
// Scan release 2, fix round: at /V 4 the key's length is the crypt filter's, and the one filter proved is AES-128.
ck( 'at /V 4, a standard crypt filter that is not /AESV2 is unread, never guessed', array(
	WPCPM_Pdf_Check::protection( str_replace( '/CFM /AESV2', '/CFM /V2', $fixture( 'owner-aes-128' ) ) )['opens'],
	WPCPM_Pdf_Check::protection( str_replace( '/CFM /AESV2', '/CFM /None', $fixture( 'owner-aes-128' ) ) )['opens'],
	WPCPM_Pdf_Check::protection( $fixture( 'owner-aes-128' ) )['opens'],
), array( null, null, true ) );

// Scan release 2, fix round: the protection check reads no more of the file than it must, whatever the file repeats.
// Each call is measured by the peak it adds, against a fixed budget, never against the suite's own memory limit.
$peak_of = static function ( $bytes ) {
	if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
		return array( WPCPM_Pdf_Check::protection( $bytes )['opens'], 0 );
	}
	memory_reset_peak_usage();
	$before = memory_get_usage();
	$opens  = WPCPM_Pdf_Check::protection( $bytes )['opens'];
	return array( $opens, memory_get_peak_usage() - $before );
};
$budget  = 1048576;
$floods  = array(
	'4 MB of /Encrypt 1 0 R'                => "%PDF-1.4\n" . str_repeat( "/Encrypt 1 0 R\n", 280000 ),
	'4 MB of 1 0 obj behind one trailer'    => "%PDF-1.4\n" . str_repeat( "1 0 obj\n", 520000 ) . "trailer<</Encrypt 1 0 R>>\n%%EOF",
	'4 MB of /ID after a readable trailer'  => $fixture( 'owner-rc4-40' ) . str_repeat( "/ID [\n", 700000 ),
);
$flooded = array();
foreach ( $floods as $case => $bytes ) {
	$measured         = $peak_of( $bytes );
	$flooded[ $case ] = array( $measured[0], $measured[1] < $budget );
	if ( getenv( 'PDF_PEAK' ) ) {
		echo '       ' . $case . ': ' . strlen( $bytes ) . ' bytes, peak added ' . $measured[1] . "\n";
	}
}
if ( function_exists( 'memory_reset_peak_usage' ) ) {
	memory_reset_peak_usage();
}
ck( 'a file that repeats /Encrypt, an object definition or /ID for megabytes comes back unread, and the call adds less than 1 MB at its peak', $flooded, array_fill_keys( array_keys( $floods ), array( null, true ) ) );

ck( '/Encrypt named inside a stream, with no dictionary the check can read, is refused the same way', WPCPM_Pdf_Check::inspect( pdf_bytes( pdf_flate_object( '<</Encrypt 9 0 R>>' ) ) )['reason'], 'agreement-protection-unread' );
ck( 'the slug is a constant beside the two refusals, which stay two', array( WPCPM_Pdf_Check::REFUSE_UNREAD, WPCPM_Pdf_Check::SCAN_REFUSALS ), array( 'agreement-protection-unread', array( '/Encrypt' => 'agreement-encrypted', '/Launch' => 'agreement-launch' ) ) );

echo "\n=== The budget ===\n";
$bomb = pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', WPCPM_Pdf_Check::SCAN_MAX_STREAM + 1024 ) . '/Launch' ) . "\nendstream endobj\n" );
$scan = WPCPM_Pdf_Check::inspect( $bomb );
ck( 'a stream that would inflate past the budget is skipped rather than read', $scan['ok'], true );
// The bound sits exactly at SCAN_MAX_STREAM: a stream that inflates to the limit, or to a little
// under it, is still read whole and its refusal found; one byte over is skipped (the bound is
// the one line most worth pinning at its boundary).
$at_limit = WPCPM_Pdf_Check::inspect( pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', WPCPM_Pdf_Check::SCAN_MAX_STREAM - 7 ) . '/Launch' ) . "\nendstream endobj\n" ) );
$under    = WPCPM_Pdf_Check::inspect( pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', WPCPM_Pdf_Check::SCAN_MAX_STREAM - 1024 ) . '/Launch' ) . "\nendstream endobj\n" ) );
$over     = WPCPM_Pdf_Check::inspect( pdf_bytes( "4 0 obj<</Filter/FlateDecode>>stream\n" . gzcompress( str_repeat( 'A', WPCPM_Pdf_Check::SCAN_MAX_STREAM - 6 ) . '/Launch' ) . "\nendstream endobj\n" ) );
ck( 'a stream inflating to exactly the budget, or under it, is still searched and refused; one byte over is skipped', array( $at_limit['reason'], $under['reason'], $over['ok'] ), array( 'agreement-launch', 'agreement-launch', true ) );
ck( 'the budget is the one the constants name', array( WPCPM_Pdf_Check::SCAN_MAX_STREAM, WPCPM_Pdf_Check::SCAN_MAX_TOTAL, WPCPM_Pdf_Check::SCAN_MAX_STREAMS ), array( 2097152, 8388608, 200 ) );
ck( 'the two refusals, and only two', WPCPM_Pdf_Check::SCAN_REFUSALS, array( '/Encrypt' => 'agreement-encrypted', '/Launch' => 'agreement-launch' ) );

// FSUIT-2: the two bounds above were asserted only as constants, which is true whether or not
// the loop reads them, and the per-stream bound was the only one exercised. The three checks
// below run the loop at both of its other boundaries and put a number on what the scan may
// cost: with the guard removed, a 600-stream file takes the process past its memory limit
// while every other check in this file still passes.
$filler  = gzcompress( 'nothing to find here' );
$carrier = gzcompress( '<</S/Launch/F(calc.exe)>>' );
$mib     = gzcompress( str_repeat( 'A', 1048576 ) );

/**
 * A PDF whose objects are the given already-deflated stream bodies, in order.
 *
 * @param string[] $bodies Deflated stream bodies.
 * @return string
 */
function pdf_of_streams( array $bodies ) {
	$out = "%PDF-1.7\n";

	foreach ( $bodies as $index => $body ) {
		$out .= ( $index + 4 ) . " 0 obj<</Length " . strlen( $body ) . "/Filter/FlateDecode>>stream\n" . $body . "\nendstream endobj\n";
	}

	return $out . "trailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
}

$last_inside = array_fill( 0, WPCPM_Pdf_Check::SCAN_MAX_STREAMS - 1, $filler );
$first_past  = array_fill( 0, WPCPM_Pdf_Check::SCAN_MAX_STREAMS, $filler );
$last_inside[] = $carrier;
$first_past[]  = $carrier;

ck( 'the last stream inside the count budget is read, and its refusal found', WPCPM_Pdf_Check::inspect( pdf_of_streams( $last_inside ) )['reason'], 'agreement-launch' );
ck( 'the first stream past it is not read at all: the scan visits SCAN_MAX_STREAMS streams and stops', WPCPM_Pdf_Check::inspect( pdf_of_streams( $first_past ) )['ok'], true );

$fits         = (int) floor( WPCPM_Pdf_Check::SCAN_MAX_TOTAL / 1048576 );
$under_total  = array_fill( 0, $fits - 1, $mib );
$over_total   = array_fill( 0, $fits, $mib );
$under_total[] = $carrier;
$over_total[]  = $carrier;

ck( 'a stream reached before the total budget is spent is read', WPCPM_Pdf_Check::inspect( pdf_of_streams( $under_total ) )['reason'], 'agreement-launch' );
ck( 'and one reached after it is not: the scan stops at SCAN_MAX_TOTAL inflated bytes', WPCPM_Pdf_Check::inspect( pdf_of_streams( $over_total ) )['ok'], true );

$flood   = array_fill( 0, 600, $mib );
$flood[] = $carrier;
$file    = pdf_of_streams( $flood );
$scanned = WPCPM_Pdf_Check::inspect( $file );
// An absolute reading and not a delta against a reading taken before the call: a delta is
// zero whenever an earlier check in this same process already peaked higher, which would
// pass on a number it never measured. 64 MiB is a ceiling the process must stay under, not
// the scan's own cost - the budget is SCAN_MAX_TOTAL (8 MiB) of inflated bytes, so a scan
// that actually stops there leaves room to spare, and one that reads all six hundred does not.
$peak = memory_get_peak_usage( true ) / 1048576;

ck( 'six hundred one-MiB streams leave the process under a 64 MiB peak and find nothing past the budget', array( strlen( $file ) < 2097152, $scanned['ok'], $peak < 64 ), array( true, true, true ) );

echo "\n=== A sponsor's member, the media library and the agreement ===\n";
// The same signed agreement, a valid PDF, asked about by an Administrator, by an institution's member,
// by a visitor, and by a sponsor's member writing posts, whom the fence lets put images alone in the
// media library: the name check answers the same for all four, since an agreement never goes there.
$asked = array();
foreach ( array( 1, 50, 0, 60 ) as $who ) {
	$GLOBALS['uid'] = $who;
	$asked[ $who ]  = WPCPM_Pdf_Check::named_pdf( $good, 'signed.pdf' );
}
ck( 'a valid PDF passes the name check for a sponsor\'s member as for anybody else', $asked, array( 1 => true, 50 => true, 0 => true, 60 => true ) );

// And the fence stands where it is for: the media library. Asked as the library asks, with no map
// of its own, the member's PDF is still refused, the member may still upload the four image kinds
// alone, and the name check left nothing behind on the filter.
$GLOBALS['uid'] = 60;
$library        = wp_check_filetype_and_ext( $good, 'signed.pdf' );
ck(
	'the fence still keeps the PDF out of the media library for the member, its four image kinds stand, and the name check leaves no filter behind',
	array( $library['type'], array_keys( get_allowed_mime_types() ), has_filter( 'upload_mimes', array( 'WPCPM_Pdf_Check', 'only_pdf' ) ), has_filter( 'upload_mimes', array( 'WPCPM_Sponsor_Posts', 'limit_mimes' ) ) ),
	array( false, array( 'jpg|jpeg|jpe', 'png', 'gif', 'webp' ), false, 10 )
);
ck(
	'and for the member the name check still refuses what it refused: the bytes of a PDF named .exe, and a PNG named .pdf',
	array( WPCPM_Pdf_Check::named_pdf( $good, 'signed.exe' ), WPCPM_Pdf_Check::named_pdf( $png, 'signed.pdf' ) ),
	array( false, false )
);
// A map that throws while the name check asks, as another plugin's filter on it can, still leaves no
// filter behind: the name check takes its own off in a `finally`, so the media library is as before.
$GLOBALS['map_throws'] = true;
$thrown                = '';
try {
	WPCPM_Pdf_Check::named_pdf( $good, 'signed.pdf' );
} catch ( RuntimeException $e ) {
	$thrown = $e->getMessage();
}
$GLOBALS['map_throws'] = false;
ck(
	'a map that throws while the name check asks still leaves no filter behind, and the library still refuses the member\'s PDF',
	array( $thrown, has_filter( 'upload_mimes', array( 'WPCPM_Pdf_Check', 'only_pdf' ) ), wp_check_filetype_and_ext( $good, 'signed.pdf' )['type'] ),
	array( 'The map threw.', false, false )
);
ck( 'while it asks, the one type an upload may have is the one it asks about', is_callable( array( 'WPCPM_Pdf_Check', 'only_pdf' ) ) ? call_user_func( array( 'WPCPM_Pdf_Check', 'only_pdf' ), array( 'png' => 'image/png' ) ) : null, array( 'pdf' => 'application/pdf' ) );

// A site whose own code keeps PDFs out of the media library for everybody, on a late priority, asks
// the agreement's question the same way: the name check is not about the media library at all. An
// Administrator and the sponsor's member alike pass, and the site's rule stays for the library.
$no_pdf = static function ( $mimes ) {
	unset( $mimes['pdf'] );
	return $mimes;
};
add_filter( 'upload_mimes', $no_pdf, 999 );
$late = array();
foreach ( array( 1, 60 ) as $who ) {
	$GLOBALS['uid'] = $who;
	$late[ $who ]   = array( WPCPM_Pdf_Check::named_pdf( $good, 'signed.pdf' ), wp_check_filetype_and_ext( $good, 'signed.pdf' )['type'] );
}
remove_filter( 'upload_mimes', $no_pdf, 999 );
ck( 'and a site that keeps PDFs out of its media library for everybody still takes a signed agreement, the library still refusing the PDF', $late, array( 1 => array( true, false ), 60 => array( true, false ) ) );
$GLOBALS['uid'] = 0;

echo "\n=== House rules ===\n";
$src = (string) file_get_contents( __DIR__ . '/../includes/class-wpcpm-pdf-check.php' );
ck( 'no em or en dash', preg_match( '/\x{2013}|\x{2014}/u', $src ), 0 );
ck( 'the scanner reads no superglobal of its own', preg_match( '/\$_FILES|\$_POST|\$_GET/', $src ), 0 );
ck( 'and never moves a file on the strength of its claimed type', preg_match( '/wp_handle_upload|move_uploaded_file/', $src ), 0 );

$agreement = (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-agreement.php' );
ck( 'the institution class holds no copy of the scan any more', preg_match( '/function (decode_names|names_contain|inflated_streams|inflate)\(/', $agreement ), 0 );
ck( 'and reaches the scanner through the extraction', substr_count( $agreement, 'WPCPM_Pdf_Check::' ) >= 4, true );

// The review's fix pass: the institutions' guide promised that every PDF protected only against changes is taken.
// This check takes the ones whose protection it can read (`protection()`), and refuses the rest as unread
// (`REFUSE_UNREAD`), so the guide says both, and what the page asks for after the refusal.
echo "\n=== The guide says what the check does ===\n";
$guide = (string) file_get_contents( __DIR__ . '/../docs/sections/50-institution-dashboard.md' );
ck( 'the upload step says a PDF protected against changes is taken when the site can check that protection, and no longer that every such PDF is', array(
	substr_count( $guide, 'One protected only against changes, as a signed PDF often is, is taken when the site can check that protection, and the Administrator reviewing it is told the check could not read inside it.' ),
	substr_count( $guide, 'as a signed PDF often is, is taken, and' ),
), array( 1, 0 ) );
ck( 'and that when the site cannot, nothing is uploaded and the page asks for a copy saved without protection, as the refusal does', array(
	substr_count( $guide, 'When the site cannot check it, nothing is uploaded and the page asks for a copy saved without protection.' ),
	false !== strpos( (string) file_get_contents( __DIR__ . '/../includes/modules/class-wpcpm-institution-panel.php' ), "'agreement-protection-unread'  => array( 'error', __( 'Nothing was uploaded. That PDF is protected in a way this site cannot check, so it may need a password to open. Save a copy without protection and upload that instead.'" ),
), array( 1, true ) );

printf( "\n%s (%d checks)\n", $fail ? "$fail FAILED" : 'ALL PASS', $checks );
exit( $fail ? 1 : 0 );
