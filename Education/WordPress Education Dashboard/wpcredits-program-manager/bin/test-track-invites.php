<?php
/**
 * WPCPM_Track_Invites: each track's private course invitation link (#298), which the student
 * welcome prints.
 *
 * What is pinned here and why:
 *
 * - is_link() keeps only an https address on learn.wordpress.org, with no credentials, port,
 *   fragment or whitespace: the link goes into an email as it is, so anything else is refused.
 * - save() stores a link by track post, clears it on '', refuses a link off Learn with nothing
 *   written, and removes the option once the last link is gone.
 * - for_status() answers the link of the live track a status names, and '' for a status that is no
 *   live track or a track with none.
 * - for_student() reads the student's program row as the Student Report Card does, a student
 *   waiting to graduate through the course they took, and answers '' for a student on no track.
 *
 * Run from the plugin root:  php bin/test-track-invites.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']  = array();
$GLOBALS['umeta'] = array();

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = null ) {
	return $text;
}

function wp_parse_url( $url ) {
	return parse_url( $url );
}

function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $name ] : $fallback;
}

// As core's: false for a value that is already stored, and false when the database refuses the write.
function update_option( $name, $value, $autoload = null ) {
	if ( ! empty( $GLOBALS['write_fails'] ) || ( array_key_exists( $name, $GLOBALS['opts'] ) && $GLOBALS['opts'][ $name ] === $value ) ) {
		return false;
	}

	$GLOBALS['opts'][ $name ] = $value;
	$GLOBALS['autoload']      = $autoload;
	$GLOBALS['writes']        = ( $GLOBALS['writes'] ?? 0 ) + 1;
	return true;
}

function delete_option( $name ) {
	if ( ! empty( $GLOBALS['write_fails'] ) || ! array_key_exists( $name, $GLOBALS['opts'] ) ) {
		return false;
	}

	unset( $GLOBALS['opts'][ $name ] );
	$GLOBALS['writes'] = ( $GLOBALS['writes'] ?? 0 ) + 1;
	return true;
}

function wp_cache_get( $key, $group = '' ) {
	return $GLOBALS['cache'][ $group ][ $key ] ?? false;
}

function wp_cache_set( $key, $value, $group = '' ) {
	$GLOBALS['cache'][ $group ][ $key ] = $value;
	return true;
}

function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['cache_dropped'][] = $key;
	unset( $GLOBALS['cache'][ $group ][ $key ] );
	return true;
}

/** The lock: refused while a check holds it; what another request finished just before it was taken is planted in `on_take`. */
class WPCPM_Lock {
	public static function take( $name, $ttl ) {
		$GLOBALS['taken'][] = $name;

		if ( ! empty( $GLOBALS['held'] ) ) {
			return '';
		}

		if ( isset( $GLOBALS['on_take'] ) && is_callable( $GLOBALS['on_take'] ) ) {
			$planted            = $GLOBALS['on_take'];
			$GLOBALS['on_take'] = null;
			$planted();
		}

		return 'token';
	}

	public static function release( $name, $token ) {
		$GLOBALS['released'][] = $name;
		return true;
	}
}

function get_user_meta( $user_id, $key, $single = false ) {
	return isset( $GLOBALS['umeta'][ $user_id ][ $key ] ) ? $GLOBALS['umeta'][ $user_id ][ $key ] : '';
}

/** The registry of emails: the text of one as it is sent now, an edit that fits or the shipped text; null for none. */
class WPCPM_Mail_Templates {
	public static function text_of( $id ) {
		return $GLOBALS['mail_text'][ $id ] ?? null;
	}
}

class WPCPM_Tracks {
	public static function live() {
		return array(
			'In Sensei'         => array( 'key' => 'base', 'post' => 11 ),
			'Developer Track'   => array( 'key' => 'dev', 'post' => 12 ),
			'Translation Track' => array( 'key' => 'translation', 'post' => 13 ),
		);
	}
}

class WPCPM_Students_Sync {
	const META_PROGRAM = 'wpcpm_student_program';
	const META_COURSE  = 'wpcpm_student_course';
}

class WPCPM_Program {
	const STATUS_PENDING = 'Pending graduation';

	public static function is_track( $status ) {
		return isset( WPCPM_Tracks::live()[ $status ] );
	}

	public static function course_status( $status, $user_id = 0 ) {
		$status = trim( (string) $status );

		if ( self::is_track( $status ) ) {
			return $status;
		}

		if ( self::STATUS_PENDING !== $status || (int) $user_id < 1 ) {
			return '';
		}

		$kept = get_user_meta( (int) $user_id, WPCPM_Students_Sync::META_COURSE, true );

		return self::is_track( $kept ) ? $kept : '';
	}
}

/**
 * A student's program row as the Student Report Card reads it: from the site's own record once it keeps one, where an
 * account that holds no live enrollment has no row; from the account's copy before.
 */
class WPCPM_People {
	public static function program_row( $user_id ) {
		if ( ! empty( $GLOBALS['on_site'] ) ) {
			return $GLOBALS['record_rows'][ $user_id ] ?? array();
		}

		$copy = get_user_meta( $user_id, WPCPM_Students_Sync::META_PROGRAM, true );

		return is_array( $copy ) ? $copy : array();
	}
}

require_once __DIR__ . '/../includes/tracks/class-wpcpm-track-invites.php';

$failures = 0;

function check( $label, $got, $want ) {
	global $failures;

	if ( $got === $want ) {
		echo "ok   {$label}\n";
		return;
	}

	++$failures;
	echo "FAIL {$label}\n     got:  " . var_export( $got, true ) . "\n     want: " . var_export( $want, true ) . "\n";
}

echo "\n=== is_link() ===\n";

check(
	'an https address on learn.wordpress.org is a link, whatever its path and query',
	array(
		WPCPM_Track_Invites::is_link( 'https://learn.wordpress.org/?group_invite=abc123' ),
		WPCPM_Track_Invites::is_link( 'https://learn.wordpress.org/course/wordpress-credits-foundations/join/abc' ),
		WPCPM_Track_Invites::is_link( 'HTTPS://Learn.WordPress.org/x' ),
	),
	array( true, true, true )
);

check(
	'and nothing else is: http, another host, a look-alike host, credentials, a port, a fragment, whitespace, an empty string',
	array(
		WPCPM_Track_Invites::is_link( 'http://learn.wordpress.org/x' ),
		WPCPM_Track_Invites::is_link( 'https://example.test/x' ),
		WPCPM_Track_Invites::is_link( 'https://learn.wordpress.org.example.test/x' ),
		// In two pieces, so no line of this file reads as an email address.
		WPCPM_Track_Invites::is_link( 'https://user:pass' . '@learn.wordpress.org/x' ),
		WPCPM_Track_Invites::is_link( 'https://learn.wordpress.org:8443/x' ),
		WPCPM_Track_Invites::is_link( 'https://learn.wordpress.org/x#y' ),
		WPCPM_Track_Invites::is_link( "https://learn.wordpress.org/x\nBcc: a@b" ),
		WPCPM_Track_Invites::is_link( '' ),
	),
	array( false, false, false, false, false, false, false, false )
);

echo "\n=== save() ===\n";

check( 'a link is stored by track post, not autoloaded', array( WPCPM_Track_Invites::save( 11, ' https://learn.wordpress.org/?invite=base ' ), get_option( WPCPM_Track_Invites::OPTION ), $GLOBALS['autoload'] ), array( true, array( 11 => 'https://learn.wordpress.org/?invite=base' ), false ) );

WPCPM_Track_Invites::save( 12, 'https://learn.wordpress.org/?invite=dev' );
$refused = WPCPM_Track_Invites::save( 12, 'https://example.test/?invite=dev' );

check( 'a link off Learn is refused with its sentence, and the one stored stays', array( is_wp_error( $refused ), WPCPM_Track_Invites::for_post( 12 ) ), array( true, 'https://learn.wordpress.org/?invite=dev' ) );
check( 'no track is refused', is_wp_error( WPCPM_Track_Invites::save( 0, 'https://learn.wordpress.org/?invite=x' ) ), true );
check( 'an empty link clears the track\'s and leaves the others', array( WPCPM_Track_Invites::save( 12, '' ), WPCPM_Track_Invites::all() ), array( true, array( 11 => 'https://learn.wordpress.org/?invite=base' ) ) );

WPCPM_Track_Invites::save( 11, '' );
check( 'and the option goes once the last link is gone', array_key_exists( WPCPM_Track_Invites::OPTION, $GLOBALS['opts'] ), false );

echo "\n=== save(): two saves at once, and a write that fails ===\n";

// The outside review of the departments build: every link is in one option, so two Administrators saving two tracks at once each
// wrote what they had read, and the second write dropped the first one's link. A save now holds a lock and reads the
// links again inside it. And a write the database refused was reported as saved.
$base_link = 'https://learn.wordpress.org/?invite=base';
$dev_link  = 'https://learn.wordpress.org/?invite=dev';
$code_of   = static function ( $answer ) { return is_wp_error( $answer ) ? $answer->get_error_code() : $answer; };

$GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ] = array( 11 => $base_link );
$GLOBALS['taken']                               = array();
$GLOBALS['released']                            = array();
$GLOBALS['cache_dropped']                       = array();
$GLOBALS['cache']['options']['notoptions']      = array( WPCPM_Track_Invites::OPTION => true, WPCPM_Track_Invites::OPTION_COURSES => true, 'another_option' => true );
// Another Administrator's save, for another track, lands after this request read the option and before it holds the lock.
$GLOBALS['on_take'] = static function () use ( $dev_link ) { $GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ][12] = $dev_link; };
check( 'a save reads the links again inside its lock: another track\'s link saved meanwhile stays', array( WPCPM_Track_Invites::save( 11, '' ), get_option( WPCPM_Track_Invites::OPTION ) ), array( true, array( 12 => $dev_link ) ) );
check(
	'the lock is taken once and let go, and what this request\'s cache held of the two options is dropped before the read',
	array( $GLOBALS['taken'], $GLOBALS['released'], $GLOBALS['cache_dropped'], $GLOBALS['cache']['options']['notoptions'] ),
	array( array( WPCPM_Track_Invites::LOCK ), array( WPCPM_Track_Invites::LOCK ), array( WPCPM_Track_Invites::OPTION, WPCPM_Track_Invites::OPTION_COURSES ), array( 'another_option' => true ) )
);

$GLOBALS['held']     = true;
$GLOBALS['released'] = array();
check( 'while another save holds the lock, this one is told to try again: nothing written, no lock let go', array( $code_of( WPCPM_Track_Invites::save( 12, '' ) ), get_option( WPCPM_Track_Invites::OPTION ), $GLOBALS['released'] ), array( 'wpcpm_invite_busy', array( 12 => $dev_link ), array() ) );
$GLOBALS['held'] = false;

$GLOBALS['write_fails'] = true;
$GLOBALS['released']    = array();
check( 'a link the database did not keep is not reported as saved', $code_of( WPCPM_Track_Invites::save( 11, $base_link ) ), 'wpcpm_invite_not_saved' );
check( 'nor a link it did not remove; the lock is let go each time', array( $code_of( WPCPM_Track_Invites::save( 12, '' ) ), $GLOBALS['released'] ), array( 'wpcpm_invite_not_saved', array( WPCPM_Track_Invites::LOCK, WPCPM_Track_Invites::LOCK ) ) );
$GLOBALS['write_fails'] = false;

$GLOBALS['writes'] = 0;
check( 'saving the link a track already has answers yes and writes nothing', array( WPCPM_Track_Invites::save( 12, $dev_link ), $GLOBALS['writes'] ), array( true, 0 ) );
check( 'so does removing the link of a track that has none', array( WPCPM_Track_Invites::save( 11, '' ), $GLOBALS['writes'] ), array( true, 0 ) );
$GLOBALS['taken'] = array();
check( 'a refused link is refused before the lock', array( $code_of( WPCPM_Track_Invites::save( 12, 'https://example.test/?invite=dev' ) ), $GLOBALS['taken'] ), array( 'wpcpm_invite_link', array() ) );
$GLOBALS['held'] = true;
WPCPM_Track_Invites::save( 12, '' );
$GLOBALS['held'] = false;
check( 'a save tries for the lock as many times as its rule says, then gives up', count( $GLOBALS['taken'] ), WPCPM_Track_Invites::LOCK_TRIES );

$GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ] = array( 11 => 'https://learn.wordpress.org/?invite=base', 12 => 'javascript:alert(1)', 'x' => 'https://learn.wordpress.org/?invite=x' );
check( 'all() leaves out a stored value that is no link or is under no track', WPCPM_Track_Invites::all(), array( 11 => 'https://learn.wordpress.org/?invite=base' ) );

echo "\n=== for_status() and for_student() ===\n";

check(
	'the live track a status names answers its link; a track without one, an unknown status and none answer nothing',
	array( WPCPM_Track_Invites::for_status( 'In Sensei' ), WPCPM_Track_Invites::for_status( 'Developer Track' ), WPCPM_Track_Invites::for_status( 'Retired Track' ), WPCPM_Track_Invites::for_status( '' ) ),
	array( 'https://learn.wordpress.org/?invite=base', '', '', '' )
);

$GLOBALS['umeta'][ 5 ] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'In Sensei' ) );
$GLOBALS['umeta'][ 6 ] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'Pending graduation' ), WPCPM_Students_Sync::META_COURSE => 'In Sensei' );
$GLOBALS['umeta'][ 7 ] = array( WPCPM_Students_Sync::META_PROGRAM => array( 'program' => 'Paused' ) );

// The second outside review of the departments build: a student waiting to graduate got the link of the course the
// account still remembered, which can be a track they left. A private link is sent only for the track the row itself
// names, so a student whose row names no live track gets none.
check(
	'a student on the track gets its link; one waiting to graduate, on no track, with no program row, or no account gets none',
	array( WPCPM_Track_Invites::for_student( 5 ), WPCPM_Track_Invites::for_student( 6 ), WPCPM_Track_Invites::for_student( 7 ), WPCPM_Track_Invites::for_student( 8 ), WPCPM_Track_Invites::for_student( 0 ) ),
	array( 'https://learn.wordpress.org/?invite=base', '', '', '', '' )
);

// The outside review of the departments build: the invitation read the account's copy of the program row. Once the site keeps
// the students' record, the copy can still name the track a student left, and a resent invitation then gave the old
// track's link. It reads the row the Student Report Card reads.
$GLOBALS['opts'][ WPCPM_Track_Invites::OPTION ] = array( 11 => 'https://learn.wordpress.org/?invite=base', 12 => 'https://learn.wordpress.org/?invite=dev' );
$GLOBALS['on_site']     = true;
$on_record              = WPCPM_Tracks::live();
$dev_status             = (string) array_search( 12, array_map( static function ( $track ) { return $track['post']; }, $on_record ), true );
$GLOBALS['record_rows'] = array( 5 => array( 'program' => $dev_status ) );
check( 'the test has a second live track to move a student to', '' !== $dev_status && 'In Sensei' !== $dev_status, true );
check(
	'once the site keeps the record, a student gets the link of the track the record says, not the one the copy still names; an account with no live enrollment gets none',
	array( WPCPM_Track_Invites::for_student( 5 ), WPCPM_Track_Invites::for_student( 6 ) ),
	array( 'https://learn.wordpress.org/?invite=dev', '' )
);
$GLOBALS['record_rows'] = array( 5 => array( 'program' => 'Pending graduation' ) );
$GLOBALS['umeta'][ 5 ][ WPCPM_Students_Sync::META_COURSE ] = 'In Sensei';
check( 'the record says waiting to graduate and the account remembers an older course: no link of that course is sent', WPCPM_Track_Invites::for_student( 5 ), '' );
unset( $GLOBALS['umeta'][ 5 ][ WPCPM_Students_Sync::META_COURSE ] );
$GLOBALS['on_site'] = false;
check( 'and before that, the copy is read as it was', WPCPM_Track_Invites::for_student( 5 ), 'https://learn.wordpress.org/?invite=base' );

echo "\n=== not_printed_by() ===\n";

// The link reaches a student through two emails: the account invitation and the welcome of their track. An Administrator
// may have edited either text before the placeholder existed. The edit is what is sent, so the link is never printed
// there, and the Track Builder has to say so and not promise it (the live site's read of 29 December 2026: eight of ten
// welcomes were sent as edited).
$GLOBALS['mail_text'] = array(
	'invite-student'         => array( 'subject' => 's', 'body' => "Hi\n{course_invite_link}\n" ),
	'enrollment-welcome-dev' => array( 'subject' => 's', 'body' => "Welcome\nJoin your course on Learn WordPress:\n{course_invite_link}\n" ),
);
check( 'both emails hold the placeholder as they are sent: nothing is named', WPCPM_Track_Invites::not_printed_by( 'dev' ), array() );

$GLOBALS['mail_text']['enrollment-welcome-dev']['body'] = "Welcome, as an Administrator rewrote it.\n";
check( 'a welcome sent as edited without the placeholder is named', WPCPM_Track_Invites::not_printed_by( 'dev' ), array( 'welcome' ) );

$GLOBALS['mail_text']['invite-student']['body'] = "Hi, as an Administrator rewrote it.\n";
check( 'and the invitation beside it', WPCPM_Track_Invites::not_printed_by( 'dev' ), array( 'welcome', 'invitation' ) );

$GLOBALS['mail_text']['enrollment-welcome-dev']['body'] = "Welcome\n{course_invite_link}\n";
check( 'the invitation alone', WPCPM_Track_Invites::not_printed_by( 'dev' ), array( 'invitation' ) );

$GLOBALS['mail_text']['invite-student']['body'] = "Hi\n{course_invite_link}\n";
check( 'a track with no welcome in the registry, as one that is not live, names no welcome', WPCPM_Track_Invites::not_printed_by( 'not-live' ), array() );
check( 'no track key names nothing', WPCPM_Track_Invites::not_printed_by( '' ), array() );

// The outside review of this change: an Administrator may have typed the join address itself into the welcome, as the
// live site's welcomes of 21 December 2026 may hold it. That email carries the link, so it is not named: while the
// address typed there is the one saved for the track.
$typed = 'https://learn.wordpress.org/?invite=dev';
$GLOBALS['mail_text']['enrollment-welcome-dev']['body'] = "Welcome.\nJoin here: {$typed}\n";
check( 'a welcome whose edited text holds the saved address itself prints it, and is not named', WPCPM_Track_Invites::not_printed_by( 'dev', $typed ), array() );
check( 'while it holds another address than the one saved, it is named', WPCPM_Track_Invites::not_printed_by( 'dev', 'https://learn.wordpress.org/?invite=newer' ), array( 'welcome' ) );
check( 'and with no link saved for the track, it is named', WPCPM_Track_Invites::not_printed_by( 'dev' ), array( 'welcome' ) );
check( 'the sentence for the Administrator follows the same rule', array( array_keys( WPCPM_Track_Invites::not_printed_notes( 'dev', $typed ) ), array_keys( WPCPM_Track_Invites::not_printed_notes( 'dev', '' ) ) ), array( array(), array( 'enrollment-welcome-dev' ) ) );

echo "\n=== The course a link was saved for ===\n";

function wp_hash( $text ) { return hash_hmac( 'md5', $text, 'example-salt' ); }

$GLOBALS['opts'] = array();
$one   = array( 'course_url' => 'https://learn.wordpress.org/course/example-one/', 'learn_course_id' => 900 );
$two   = array( 'course_url' => 'https://learn.wordpress.org/course/example-two/', 'learn_course_id' => 910 );
$other = static function ( array $track, $id = 11 ) { return WPCPM_Track_Invites::for_other_course( $id, $track ); };
WPCPM_Track_Invites::save( 11, $base_link, null, $one );
check( 'the option with the links keeps its shape, and the course stands in one of its own without the link', array( get_option( WPCPM_Track_Invites::OPTION ), array_keys( get_option( WPCPM_Track_Invites::OPTION_COURSES ) ), false === strpos( serialize( get_option( WPCPM_Track_Invites::OPTION_COURSES ) ), 'invite=' ), $GLOBALS['autoload'] ), array( array( 11 => $base_link ), array( 11 ), true, false ) );
check( 'it is another course by its address and its number both, and none is no other', array( $other( $one ), $other( array( 'course_url' => 'https://learn.wordpress.org/course/example-one' ) ), $other( array( 'course_url' => 'https://learn.wordpress.org/course/renamed/' ) + $one ), $other( $two ), $other( array() ) ), array( false, false, false, true, false ) );
WPCPM_Track_Invites::save( 11, $dev_link );
check( 'a link that was saved without its course counts as right, whatever is kept of the one before', $other( $two ), false );
update_option( WPCPM_Track_Invites::OPTION, array( 11 => $dev_link, 12 => $base_link ) );
WPCPM_Track_Invites::stood_for( 12, $one );
WPCPM_Track_Invites::stood_for( 12, $two );
WPCPM_Track_Invites::stood_for( 13, $one );
check( 'one of which no course is known takes the course its track had, once, and a track without a link takes none', array( $other( $one, 12 ), $other( $two, 12 ), array_keys( get_option( WPCPM_Track_Invites::OPTION_COURSES ) ) ), array( false, true, array( 12 ) ) );
WPCPM_Track_Invites::save( 12, '' );
check( 'removed, it takes its course along', get_option( WPCPM_Track_Invites::OPTION_COURSES, 'gone' ), 'gone' );
$GLOBALS['write_fails'] = true;
check( 'and a link the database refused keeps no course', array( $code_of( WPCPM_Track_Invites::save( 12, $base_link, null, $one ) ), get_option( WPCPM_Track_Invites::OPTION_COURSES, 'gone' ) ), array( 'wpcpm_invite_not_saved', 'gone' ) );
$GLOBALS['write_fails'] = false;

echo "\n" . ( 0 === $failures ? 'All passed.' : "{$failures} failed." ) . "\n";
exit( 0 === $failures ? 0 : 1 );
