<?php
/**
 * Execute the Report Cards' long-word seed branch in bin/ui/states.php with WordPress stand-ins.
 *
 * Run from the plugin root:  php bin/test-ui-long-cards.php
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- WordPress stand-ins follow the other standalone suites.
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_User {
	public $ID;
	public $user_login;
	public $user_email;
	public $display_name;
	public $first_name;
	public $last_name;
	public $user_registered;
	public $roles = array();

	public function __construct( $id, $login, $email, $display_name = '', $role = '' ) {
		$this->ID              = (int) $id;
		$this->user_login      = (string) $login;
		$this->user_email      = (string) $email;
		$this->display_name    = (string) $display_name;
		$this->first_name      = (string) $display_name;
		$this->last_name       = '';
		$this->user_registered = gmdate( 'Y-m-d H:i:s', time() );
		if ( '' !== (string) $role ) {
			$this->roles = array( (string) $role );
		}
	}
}

class WPCPM_Roles {
	const ROLE_MENTOR  = 'wpcpm_mentor';
	const ROLE_STUDENT = 'wpcpm_student';
}

class WPCPM_Mentors_Sync {
	const META_RECORD_ID = 'wpcpm_mentor_record_id';
	const META_MENTEES   = 'wpcpm_mentees';

	public static function is_record_id( $value ) {
		return 1 === preg_match( '/^rec[A-Za-z0-9]{14}$/', (string) $value );
	}
}

class WPCPM_Students_Sync {
	const META_RECORD_ID   = 'wpcpm_student_record_id';
	const META_INSTITUTION = 'wpcpm_student_institution';
	const META_PROGRAM     = 'wpcpm_student_program';
	const META_MENTOR      = 'wpcpm_student_mentor';
	const META_COURSE      = 'wpcpm_student_course';
}

class WPCPM_Sign_Ins {
	const META_SIGN_IN = 'wpcpm_first_sign_in';
	const META_VISIT   = 'wpcpm_last_visit';
}

class WPCPM_Student_Activity {
	const META_REPORT = 'wpcpm_last_report_save';
	const META_EDITED = 'wpcpm_report_edited';
	const META_TALKED = 'wpcpm_student_talked';
}

class WPCPM_Student_Flags {
	const MODE_OFF     = 'off';
	const MODE_PREVIEW = 'preview';
	const MODE_ON      = 'on';
	const OPT_SNAPSHOT = 'wpcpm_student_flags';

	public static function notice_row( $user_id, $own = false, $now = 0 ) {
		$settings = (array) get_option( 'wpcpm_settings', array() );
		if ( self::MODE_ON !== (string) ( isset( $settings['student_flags_mode'] ) ? $settings['student_flags_mode'] : '' ) ) {
			return null;
		}
		$snap = get_option( self::OPT_SNAPSHOT, array() );
		$row  = null;
		if ( is_array( $snap ) && ! empty( $snap['rows'] ) && is_array( $snap['rows'] ) ) {
			foreach ( $snap['rows'] as $r ) {
				if ( isset( $r['user_id'] ) && (int) $r['user_id'] === (int) $user_id ) {
					$row = $r;
					break;
				}
			}
		}
		if ( null === $row ) {
			return null;
		}
		if ( '' !== get_user_meta( (int) $user_id, WPCPM_Student_Activity::META_TALKED, true ) ) {
			return null;
		}
		$now = $now > 0 ? (int) $now : time();
		foreach ( WPCPM_Mentor_Calls::for_student( (int) $user_id, false ) as $c ) {
			if ( 'trash' !== $c->post_status && (int) get_post_meta( (int) $c->ID, WPCPM_Mentor_Calls::META_START, true ) > $now ) {
				return null;
			}
		}
		// As WPCPM_Student_Flags::threshold() and WPCPM_Student_Activity::clock_start(): the quiet setting kept
		// between 7 and 60 days, counted from the later of the account date and the track's start.
		$days      = isset( $settings['student_quiet_days'] ) ? (int) $settings['student_quiet_days'] : 14;
		$threshold = max( 7, min( 60, $days > 0 ? $days : 14 ) );
		$user      = get_user_by( 'id', (int) $user_id );
		$start     = $user ? (int) strtotime( $user->user_registered . ' UTC' ) : 0;
		$program   = get_user_meta( (int) $user_id, WPCPM_Students_Sync::META_PROGRAM, true );
		if ( is_array( $program ) && ! empty( $program['start'] ) ) {
			$from = strtotime( (string) $program['start'] . ' UTC' );
			if ( false !== $from && $from > $start ) {
				$start = (int) $from;
			}
		}
		if ( $start > $now - $threshold * DAY_IN_SECONDS ) {
			return null;
		}
		return $row;
	}
}

class WPCPM_Tutor_Memory {
	public static function is_enabled() {
		$settings = (array) get_option( 'wpcpm_settings', array() );
		return array_key_exists( 'tutor_memory', $settings ) ? (bool) $settings['tutor_memory'] : true;
	}

	public static function exists() {
		return ! empty( $GLOBALS['tutor_memory_installed'] );
	}

	public static function install() {
		$GLOBALS['tutor_memory_installed'] = true;
		$GLOBALS['writes']++;
	}

	public static function get_profile( $uid ) {
		return isset( $GLOBALS['tutor_profiles'][ (int) $uid ] )
			? $GLOBALS['tutor_profiles'][ (int) $uid ]
			: array( 'mastered' => array(), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() );
	}

	public static function latest_summary( $uid ) {
		return isset( $GLOBALS['tutor_summaries'][ (int) $uid ] ) ? $GLOBALS['tutor_summaries'][ (int) $uid ] : null;
	}

	public static function save_profile( $uid, $record, array $profile ) {
		$GLOBALS['tutor_profiles'][ (int) $uid ] = $profile;
		$GLOBALS['tutor_records'][ (int) $uid ]  = (string) $record;
		$GLOBALS['writes']++;
		return true;
	}

	public static function save_summary( $uid, $record, $day, $body ) {
		$GLOBALS['tutor_summaries'][ (int) $uid ] = array(
			'day'  => (string) $day,
			'body' => (string) $body,
		);
		$GLOBALS['writes']++;
		return true;
	}
}

class WPCPM_Program {
	public static function labels() {
		return array(
			'In Sensei' => 'WordPress Credits Program 150h',
			'No Target' => 'Example Track Without Target',
		);
	}

	public static function has_hours_target( $status ) {
		return 'In Sensei' === (string) $status;
	}
}

class WPCPM_Student_Feedback {
	const META_RECORD           = 'wpcpm_feedback_record';
	const META_RECORD_PLACEMENT = 'wpcpm_feedback_record_placement';
	const CACHE_PREFIX          = 'wpcpm_feedback_';
}

class WPCPM_Mentor_Calls {
	const POST_TYPE    = 'wpcpm_mentor_call';
	const META_START   = '_wpcpm_call_start';
	const META_END     = '_wpcpm_call_end';
	const META_MENTOR  = '_wpcpm_call_mentor';
	const META_STUDENT = '_wpcpm_call_student';
	const META_RECORD  = '_wpcpm_call_student_record';
	const META_NAME    = '_wpcpm_call_student_name';
	const META_ZONE    = '_wpcpm_call_zone';
	const META_CAPACITY = '_wpcpm_call_capacity';

	public static function for_mentor( $mentor_id, $upcoming = true ) {
		$out = array();
		foreach ( $GLOBALS['posts'] as $p ) {
			if ( self::POST_TYPE !== $p->post_type || 'private' !== $p->post_status ) {
				continue;
			}
			if ( (int) get_post_meta( $p->ID, self::META_MENTOR, true ) !== (int) $mentor_id ) {
				continue;
			}
			if ( $upcoming && (int) get_post_meta( $p->ID, self::META_START, true ) <= time() ) {
				continue;
			}
			$out[] = $p;
		}
		return $out;
	}

	public static function for_student( $student_id, $upcoming = true ) {
		$out = array();
		foreach ( $GLOBALS['posts'] as $p ) {
			if ( self::POST_TYPE !== $p->post_type || 'private' !== $p->post_status ) {
				continue;
			}
			$single = (int) get_post_meta( $p->ID, self::META_STUDENT, true ) === (int) $student_id;
			$multi  = in_array( (int) $student_id, self::attendees( $p->ID ), true );
			if ( ! $single && ! $multi ) {
				continue;
			}
			if ( $upcoming && (int) get_post_meta( $p->ID, self::META_START, true ) <= time() ) {
				continue;
			}
			$out[] = $p;
		}
		return $out;
	}

	public static function attendees( $call_id ) {
		$list = isset( $GLOBALS['session_attendees'][ (int) $call_id ] ) ? array_values( array_map( 'intval', (array) $GLOBALS['session_attendees'][ (int) $call_id ] ) ) : array();
		if ( empty( $list ) ) {
			$single = (int) get_post_meta( (int) $call_id, self::META_STUDENT, true );
			if ( $single > 0 ) {
				$list = array( $single );
			}
		}
		return array_values( array_unique( $list ) );
	}

	public static function has_room( $call_id ) {
		return count( self::attendees( $call_id ) ) < self::capacity( $call_id );
	}

	public static function add_attendee( $call_id, $student_id, $record, &$why = null ) {
		$why  = '';
		$list = self::attendees( $call_id );
		if ( in_array( (int) $student_id, $list, true ) ) {
			return false;
		}
		$list[] = (int) $student_id;
		$GLOBALS['session_attendees'][ (int) $call_id ] = $list;
		if ( '' !== (string) $record ) {
			$GLOBALS['session_records'][ (int) $call_id ][] = (string) $record;
		}
		$GLOBALS['writes']++;
		return true;
	}

	public static function remove_attendee( $call_id, $student_id, $record ) {
		$list = array_values(
			array_filter(
				self::attendees( $call_id ),
				static function ( $id ) use ( $student_id ) {
					return (int) $id !== (int) $student_id;
				}
			)
		);
		$GLOBALS['session_attendees'][ (int) $call_id ] = $list;
		if ( (int) get_post_meta( (int) $call_id, self::META_STUDENT, true ) === (int) $student_id ) {
			unset( $GLOBALS['pmeta'][ (int) $call_id ][ self::META_STUDENT ] );
		}
		$GLOBALS['writes']++;
	}

	public static function capacity( $call_id ) {
		$cap = (int) get_post_meta( (int) $call_id, self::META_CAPACITY, true );
		return $cap > 1 ? $cap : 1;
	}

	public static function mentor_for_student( $student_id ) {
		$mid = isset( $GLOBALS['student_mentor'][ (int) $student_id ] ) ? (int) $GLOBALS['student_mentor'][ (int) $student_id ] : 0;
		return $mid > 0 ? get_user_by( 'id', $mid ) : null;
	}

	public static function student_record( $student_id ) {
		return (string) get_user_meta( (int) $student_id, WPCPM_Students_Sync::META_RECORD_ID, true );
	}
}

class WPCPM_Mentor_Availability {
	public static function get( $mentor_id ) {
		return isset( $GLOBALS['availability'][ (int) $mentor_id ] ) ? $GLOBALS['availability'][ (int) $mentor_id ] : array( 'timezone' => 'Europe/Warsaw' );
	}

	public static function timezone( $name ) {
		return new DateTimeZone( '' !== (string) $name ? (string) $name : 'Europe/Warsaw' );
	}

	public static function viewer_timezone( $user_id ) {
		return new DateTimeZone( 'UTC' );
	}

	public static function slots( $mentor_id ) {
		return isset( $GLOBALS['slots'][ (int) $mentor_id ] ) ? $GLOBALS['slots'][ (int) $mentor_id ] : array();
	}
}

class WPCPM_Sponsor_Event {
	public static function open_for( $user ) {
		return $GLOBALS['open_events'];
	}

	public static function joined( $event, $user ) {
		$uid = $user instanceof WP_User ? (int) $user->ID : (int) $user;
		return ! empty( $GLOBALS['event_joined'][ (int) $event->ID ][ $uid ] );
	}

	public static function facts( $event ) {
		$joined = isset( $GLOBALS['event_joined'][ (int) $event->ID ] ) ? count( array_filter( $GLOBALS['event_joined'][ (int) $event->ID ] ) ) : 0;
		return array(
			'places' => 30,
			'joined' => $joined,
		);
	}

	public static function offers_events( $event ) {
		return true;
	}

	public static function join( $event, $uid ) {
		$GLOBALS['event_joined'][ (int) $event->ID ][ (int) $uid ] = true;
		$GLOBALS['writes']++;
		return true;
	}

	public static function leave( $event, $uid ) {
		unset( $GLOBALS['event_joined'][ (int) $event->ID ][ (int) $uid ] );
		$GLOBALS['writes']++;
		return true;
	}
}

class WPCPM_Sponsor_Offers {
	const KIND_CODES  = 'codes';
	const KIND_SHARED = 'shared';

	public static function read( $offer_id ) {
		return isset( $GLOBALS['offers'][ (int) $offer_id ] ) ? $GLOBALS['offers'][ (int) $offer_id ] : null;
	}
}

class WPCPM_Sponsor_Codes {
	const SHARED_INDEX = -1;
	const ST_AVAILABLE = 'available';
	const ST_CLAIMED   = 'claimed';

	public static function read( $offer_id ) {
		return isset( $GLOBALS['pools'][ (int) $offer_id ] ) ? $GLOBALS['pools'][ (int) $offer_id ] : array( 'v' => 1, 'shared' => '', 'codes' => array(), 'claims' => array(), 'held' => array() );
	}

	public static function write( $offer_id, array $pool ) {
		$GLOBALS['pools'][ (int) $offer_id ] = $pool;
		$GLOBALS['writes']++;
	}

	public static function counts( $offer_id ) {
		$pool = self::read( $offer_id );
		$avail = 0;
		foreach ( $pool['codes'] as $row ) {
			if ( isset( $row['st'] ) && self::ST_AVAILABLE === $row['st'] ) {
				++$avail;
			}
		}
		return array( 'available' => $avail );
	}

	public static function add( $offer_id, $text, $hold = false ) {
		$pool            = self::read( $offer_id );
		$pool['codes'][] = array( 's' => (string) $text, 'h' => md5( (string) $text ), 'st' => self::ST_AVAILABLE );
		self::write( $offer_id, $pool );
		return array( 'added' => 1 );
	}
}

class WPCPM_Sponsor_Claims {
	const META_CLAIMS     = 'wpcpm_claims';
	const CEILING_PROBLEM = 'claim-problem';

	public static function claims_of( $user_id ) {
		$v = get_user_meta( (int) $user_id, self::META_CLAIMS, true );
		return is_array( $v ) ? $v : array();
	}

	public static function has_claimed( $user_id, $offer_id ) {
		return isset( self::claims_of( $user_id )[ (int) $offer_id ] );
	}

	public static function claim( $offer_id, $user ) {
		$uid   = $user instanceof WP_User ? (int) $user->ID : (int) $user;
		$offer = WPCPM_Sponsor_Offers::read( $offer_id );
		if ( ! $offer ) {
			return false;
		}
		$pool  = WPCPM_Sponsor_Codes::read( $offer_id );
		$index = WPCPM_Sponsor_Codes::SHARED_INDEX;
		if ( WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] ) {
			foreach ( $pool['codes'] as $i => $row ) {
				if ( WPCPM_Sponsor_Codes::ST_AVAILABLE === $row['st'] ) {
					$pool['codes'][ $i ]['st'] = WPCPM_Sponsor_Codes::ST_CLAIMED;
					$pool['codes'][ $i ]['by'] = $uid;
					$index                     = (int) $i;
					break;
				}
			}
		}
		$pool['claims'][] = array( 'u' => $uid, 'i' => $index, 'at' => time(), 'v' => 0 );
		WPCPM_Sponsor_Codes::write( $offer_id, $pool );
		$claims                    = self::claims_of( $uid );
		$claims[ (int) $offer_id ] = array( 'i' => $index, 'at' => time() );
		update_user_meta( $uid, self::META_CLAIMS, $claims );
		return array( 'index' => $index, 'new' => true );
	}
}

class WPCPM_Sponsor_Tools {
	const AUDIENCE_STUDENTS = 'students';
	const AUDIENCE_MENTORS  = 'mentors';

	public static function offers_for( $audience, $user ) {
		return isset( $GLOBALS['audience_offers'][ (string) $audience ] ) ? $GLOBALS['audience_offers'][ (string) $audience ] : array();
	}

	public static function may_claim( $user, array $offer ) {
		$uid = $user instanceof WP_User ? (int) $user->ID : (int) $user;
		if ( WPCPM_Sponsor_Claims::has_claimed( $uid, $offer['id'] ) ) {
			return false;
		}
		if ( WPCPM_Sponsor_Offers::KIND_CODES === $offer['kind'] && WPCPM_Sponsor_Codes::counts( $offer['id'] )['available'] < 1 ) {
			return false;
		}
		return true;
	}
}

class WPCPM_Ceiling {
	public static function key( ...$parts ) {
		return implode( '|', $parts );
	}

	public static function unlock( $key, $window, $until = null ) {
		$GLOBALS['unlocked_ceilings'][] = array( (string) $key, (int) $window );
		$GLOBALS['writes']++;
		return true;
	}
}

class WPCPM_Mentor_Notes {
	const POST_TYPE         = 'wpcpm_mentor_note';
	const META_STUDENT      = '_wpcpm_note_student';
	const META_AUDIENCE     = '_wpcpm_note_audience';
	const META_STUDENT_NAME = '_wpcpm_note_student_name';
	const AUDIENCE_MENTOR   = 'mentor';

	public static function get_notes( $record, $audience, $with_need_help = false ) {
		$out = array();
		foreach ( $GLOBALS['posts'] as $p ) {
			if ( self::POST_TYPE !== $p->post_type || 'private' !== $p->post_status ) {
				continue;
			}
			if ( (string) get_post_meta( $p->ID, self::META_STUDENT, true ) === (string) $record && (string) get_post_meta( $p->ID, self::META_AUDIENCE, true ) === (string) $audience ) {
				$out[] = $p;
			}
		}
		return $out;
	}

	public static function is_mentors( $note ) {
		return empty( $note->is_need_help );
	}
}

class WPCPM_Group_Sessions {
	const META_SERIES = '_wpcpm_session_series';

	public static function for_mentor( $mentor_id ) {
		return isset( $GLOBALS['mentor_sessions'][ (int) $mentor_id ] ) ? $GLOBALS['mentor_sessions'][ (int) $mentor_id ] : array();
	}

	public static function for_student( $student_id ) {
		$mentor = WPCPM_Mentor_Calls::mentor_for_student( $student_id );
		$out    = $mentor instanceof WP_User ? self::for_mentor( $mentor->ID ) : array();
		$seen   = array();
		foreach ( $out as $s ) {
			$seen[ (int) $s->ID ] = true;
		}
		foreach ( WPCPM_Mentor_Calls::for_student( $student_id, true ) as $c ) {
			if ( ! isset( $seen[ (int) $c->ID ] ) && WPCPM_Mentor_Calls::capacity( $c->ID ) > 1 ) {
				$out[]                = $c;
				$seen[ (int) $c->ID ] = true;
			}
		}
		return $out;
	}

	public static function has_joined( $call_id, $student_id ) {
		return in_array( (int) $student_id, WPCPM_Mentor_Calls::attendees( $call_id ), true );
	}

	public static function series_of( $call_id ) {
		return (int) get_post_meta( (int) $call_id, self::META_SERIES, true );
	}

	public static function create_sessions( $mentor_id, array $starts, $minutes, $capacity, $topic, DateTimeZone $zone ) {
		$ids = array();
		foreach ( $starts as $start ) {
			$id                           = $GLOBALS['next_post_id']++;
			$GLOBALS['created_sessions'][] = array(
				'id'       => $id,
				'mentor'   => (int) $mentor_id,
				'actor'    => (int) $GLOBALS['current_uid'],
				'start'    => (int) $start,
				'minutes'  => (int) $minutes,
				'capacity' => (int) $capacity,
				'topic'    => (string) $topic,
				'zone'     => $zone->getName(),
			);
			$post = (object) array(
				'ID'           => $id,
				'post_type'    => WPCPM_Mentor_Calls::POST_TYPE,
				'post_status'  => 'private',
				'post_author'  => (int) $mentor_id,
				'post_title'   => (string) $topic,
				'post_content' => (string) $topic,
			);
			$GLOBALS['posts'][ $id ]                                      = $post;
			$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Calls::META_START ]    = (int) $start;
			$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Calls::META_MENTOR ]   = (int) $mentor_id;
			$GLOBALS['pmeta'][ $id ][ WPCPM_Mentor_Calls::META_CAPACITY ] = (int) $capacity;
			$GLOBALS['mentor_sessions'][ (int) $mentor_id ][]             = $post;
			$GLOBALS['writes']++;
			$ids[] = $id;
		}
		if ( count( $ids ) > 1 ) {
			$series_id = (int) $ids[0];
			foreach ( $ids as $sid ) {
				$GLOBALS['pmeta'][ $sid ][ self::META_SERIES ] = $series_id;
			}
		}
		return $ids;
	}
}

$GLOBALS['opts']              = array();
$GLOBALS['users']             = array();
$GLOBALS['meta']              = array();
$GLOBALS['pmeta']             = array();
$GLOBALS['posts']             = array();
$GLOBALS['transients']        = array();
$GLOBALS['availability']      = array();
$GLOBALS['slots']             = array();
$GLOBALS['student_mentor']    = array();
$GLOBALS['mentor_sessions']   = array();
$GLOBALS['created_sessions']  = array();
$GLOBALS['open_events']       = array();
$GLOBALS['event_joined']      = array();
$GLOBALS['offers']            = array();
$GLOBALS['audience_offers']   = array();
$GLOBALS['pools']             = array();
$GLOBALS['unlocked_ceilings'] = array();
$GLOBALS['removed_actions']   = array();
$GLOBALS['writes']            = 0;
$GLOBALS['flushed']           = 0;
$GLOBALS['next_uid']          = 100;
$GLOBALS['next_post_id']      = 500;
$GLOBALS['current_uid']       = 1;

function get_current_user_id() {
	return (int) $GLOBALS['current_uid'];
}

function wp_set_current_user( $uid ) {
	$GLOBALS['current_uid'] = (int) $uid;
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	$val = isset( $GLOBALS['pmeta'][ (int) $post_id ][ (string) $key ] ) ? $GLOBALS['pmeta'][ (int) $post_id ][ (string) $key ] : '';
	return $single ? $val : array( $val );
}

function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['pmeta'][ (int) $post_id ][ (string) $key ] = $value;
	$GLOBALS['writes']++;
	return true;
}

function wp_insert_post( $data, $wp_error = false ) {
	$id                      = $GLOBALS['next_post_id']++;
	$GLOBALS['posts'][ $id ] = (object) array(
		'ID'           => $id,
		'post_type'    => isset( $data['post_type'] ) ? (string) $data['post_type'] : 'post',
		'post_status'  => isset( $data['post_status'] ) ? (string) $data['post_status'] : 'private',
		'post_author'  => isset( $data['post_author'] ) ? (int) $data['post_author'] : 0,
		'post_title'   => isset( $data['post_title'] ) ? (string) $data['post_title'] : '',
		'post_content' => isset( $data['post_content'] ) ? (string) $data['post_content'] : '',
	);
	$GLOBALS['writes']++;
	return $id;
}

function wp_trash_post( $post_id ) {
	if ( isset( $GLOBALS['posts'][ (int) $post_id ] ) ) {
		$GLOBALS['posts'][ (int) $post_id ]->post_status = 'trash';
		$GLOBALS['writes']++;
		return $GLOBALS['posts'][ (int) $post_id ];
	}
	return false;
}

function wp_slash( $value ) {
	return $value;
}

function get_user_meta( $uid, $key = '', $single = false ) {
	$val = isset( $GLOBALS['meta'][ (int) $uid ][ (string) $key ] ) ? $GLOBALS['meta'][ (int) $uid ][ (string) $key ] : '';
	return $single ? $val : array( $val );
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['opts'][ (string) $key ] = $value;
	$GLOBALS['writes']++;
	return true;
}

function delete_user_meta( $uid, $key ) {
	unset( $GLOBALS['meta'][ (int) $uid ][ (string) $key ] );
	$GLOBALS['writes']++;
	return true;
}

function wp_update_user( $data ) {
	$uid = isset( $data['ID'] ) ? (int) $data['ID'] : 0;
	if ( isset( $GLOBALS['users'][ $uid ] ) ) {
		foreach ( $data as $k => $v ) {
			if ( 'ID' !== $k ) {
				$GLOBALS['users'][ $uid ]->$k = $v;
			}
		}
		$GLOBALS['writes']++;
		return $uid;
	}
	return 0;
}

function remove_all_actions( $hook ) {
	$GLOBALS['removed_actions'][] = (string) $hook;
}

function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && strtolower( $user->user_email ) === strtolower( (string) $value ) ) {
			return $user;
		}
		if ( 'id' === $field && (int) $user->ID === (int) $value ) {
			return $user;
		}
		if ( 'login' === $field && $user->user_login === (string) $value ) {
			return $user;
		}
	}
	return false;
}

function get_users( $args = array() ) {
	$out = array();
	foreach ( $GLOBALS['users'] as $user ) {
		if ( isset( $args['meta_key'] ) && (string) get_user_meta( (int) $user->ID, (string) $args['meta_key'], true ) !== (string) ( isset( $args['meta_value'] ) ? $args['meta_value'] : '' ) ) {
			continue;
		}
		$out[] = ( isset( $args['fields'] ) && 'ID' === $args['fields'] ) ? (int) $user->ID : $user;
		if ( ! empty( $args['number'] ) && count( $out ) >= (int) $args['number'] ) {
			break;
		}
	}
	return $out;
}

function wp_insert_user( $data ) {
	$uid                       = $GLOBALS['next_uid']++;
	$GLOBALS['users'][ $uid ]  = new WP_User(
		$uid,
		isset( $data['user_login'] ) ? $data['user_login'] : '',
		isset( $data['user_email'] ) ? $data['user_email'] : '',
		isset( $data['display_name'] ) ? $data['display_name'] : '',
		isset( $data['role'] ) ? $data['role'] : ''
	);
	$GLOBALS['writes']++;
	return $uid;
}

function wp_generate_password( $length = 12 ) {
	return str_repeat( 'a', (int) $length );
}

function is_wp_error( $thing ) {
	return false;
}

function update_user_meta( $uid, $key, $value ) {
	$GLOBALS['meta'][ (int) $uid ][ (string) $key ] = $value;
	$GLOBALS['writes']++;
	return true;
}

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['transients'][ (string) $key ] = array(
		'value'      => $value,
		'expiration' => (int) $expiration,
	);
	$GLOBALS['writes']++;
	return true;
}

function wp_cache_flush() {
	$GLOBALS['flushed']++;
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

$ran  = 0;
$fail = 0;

function ck( $label, $actual, $expected = true ) {
	global $ran, $fail;
	++$ran;
	$ok = $actual === $expected;
	if ( ! $ok ) {
		++$fail;
	}
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $ok ) {
		echo '       exp: ' . var_export( $expected, true ) . '  got: ' . var_export( $actual, true ) . "\n";
	}
}

function reset_store( $siteurl, $home, $with_beginner = true ) {
	$GLOBALS['opts'] = array(
		'siteurl'           => $siteurl,
		'home'              => $home,
		'wpcpm_ui_rig_now'  => 1797340800,
	);
	$GLOBALS['users'] = array();
	if ( $with_beginner ) {
		$GLOBALS['users'][42] = new WP_User( 42, 'beginner.example', 'beginner.example@example.org', 'Beginner Example', WPCPM_Roles::ROLE_STUDENT );
	}
	$GLOBALS['meta']              = array();
	$GLOBALS['pmeta']             = array();
	$GLOBALS['posts']             = array();
	$GLOBALS['transients']        = array();
	$GLOBALS['availability']      = array();
	$GLOBALS['slots']             = array();
	$GLOBALS['student_mentor']    = array();
	$GLOBALS['mentor_sessions']        = array();
	$GLOBALS['created_sessions']       = array();
	$GLOBALS['session_attendees']      = array();
	$GLOBALS['session_records']        = array();
	$GLOBALS['tutor_memory_installed'] = true;
	$GLOBALS['tutor_profiles']         = array();
	$GLOBALS['tutor_summaries']        = array();
	$GLOBALS['tutor_records']          = array();
	$GLOBALS['open_events']       = array();
	$GLOBALS['event_joined']      = array();
	$GLOBALS['offers']            = array();
	$GLOBALS['audience_offers']   = array();
	$GLOBALS['pools']             = array();
	$GLOBALS['unlocked_ceilings'] = array();
	$GLOBALS['removed_actions']   = array();
	$GLOBALS['writes']            = 0;
	$GLOBALS['flushed']           = 0;
	$GLOBALS['next_uid']          = 100;
	$GLOBALS['next_post_id']      = 500;
	$GLOBALS['current_uid']       = 1;
}

function run_states( array $payload ) {
	$args = array( json_encode( $payload ) );
	ob_start();
	include __DIR__ . '/ui/states.php';
	return (string) ob_get_clean();
}

$school_record = 'recEXA00000000001';
$valid_payload = array(
	'long_cards' => true,
	'schools'    => array( 'Example School of Design' => $school_record ),
);

// 1. Guard: WPCPM_UI_RIG missing (tested before defining the constant).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$out = run_states( $valid_payload );
ck( 'refuses when WPCPM_UI_RIG is not defined', false !== strpos( $out, 'refusing: not the prepared local copy' ) );
ck( 'writes nothing when WPCPM_UI_RIG is not defined', array( $GLOBALS['writes'], $GLOBALS['meta'], $GLOBALS['transients'] ), array( 0, array(), array() ) );

define( 'WPCPM_UI_RIG', true );

// 2. Guard: non-local siteurl or home.
foreach (
	array(
		'non-local siteurl' => array( 'https://example.org', 'http://localhost:8900' ),
		'non-local home'    => array( 'http://localhost:8900', 'https://example.org' ),
		'both non-local'    => array( 'https://example.org', 'https://example.org' ),
	) as $label => $urls
) {
	reset_store( $urls[0], $urls[1] );
	$out = run_states( $valid_payload );
	ck( "refuses on {$label}", false !== strpos( $out, 'refusing: not the prepared local copy' ) );
	ck( "writes nothing on {$label}", array( $GLOBALS['writes'], $GLOBALS['meta'], $GLOBALS['transients'] ), array( 0, array(), array() ) );
}

// 3. Guard: missing design school record ID.
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$out = run_states( array( 'long_cards' => true, 'schools' => array() ) );
ck( 'refuses when the design school record is missing', false !== strpos( $out, "refusing: the design school's record was not handed over" ) );
ck( 'writes nothing when the design school record is missing', array( $GLOBALS['writes'], $GLOBALS['meta'], $GLOBALS['transients'] ), array( 0, array(), array() ) );

// 4. Happy path on the prepared local copy.
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$out   = run_states( $valid_payload );
$lines = array_values( array_filter( explode( "\n", trim( $out ) ), static function ( $l ) { return '' !== $l; } ) );
$json  = json_decode( (string) end( $lines ), true );

ck( 'removes account and meta hooks before writing', array(), array_values( array_diff( array( 'user_register', 'profile_update', 'set_user_role', 'add_user_role', 'added_user_meta', 'updated_user_meta' ), $GLOBALS['removed_actions'] ) ) );
ck( 'returns JSON with long_cards mentor and student user IDs', is_array( $json ) && ! empty( $json['long_cards']['mentor'] ) && ! empty( $json['long_cards']['student'] ) && $json['long_cards']['mentor'] !== $json['long_cards']['student'] );

$mid = (int) $json['long_cards']['mentor'];
$sid = (int) $json['long_cards']['student'];

$mentor  = get_user_by( 'id', $mid );
$student = get_user_by( 'id', $sid );

ck( 'creates two invented Example accounts with 40-character names and example.org addresses', array(
	$mentor instanceof WP_User && 'Examplementorwithaveryveryverylongnamexy' === $mentor->display_name && 40 === strlen( $mentor->display_name ),
	$mentor instanceof WP_User && 'averyveryveryverylongmailboxname1234@example.org' === $mentor->user_email,
	$mentor instanceof WP_User && in_array( WPCPM_Roles::ROLE_MENTOR, $mentor->roles, true ),
	$student instanceof WP_User && 'Examplestudentwithaveryveryverylongnamex' === $student->display_name && 40 === strlen( $student->display_name ),
	$student instanceof WP_User && 'averyveryveryverylongstudentmailbox1@example.org' === $student->user_email,
	$student instanceof WP_User && in_array( WPCPM_Roles::ROLE_STUDENT, $student->roles, true ),
), array( true, true, true, true, true, true ) );

$mentor_record  = isset( $GLOBALS['meta'][ $mid ][ WPCPM_Mentors_Sync::META_RECORD_ID ] ) ? $GLOBALS['meta'][ $mid ][ WPCPM_Mentors_Sync::META_RECORD_ID ] : '';
$student_record = isset( $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] ) ? $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_RECORD_ID ] : '';
$student_mentor = isset( $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_MENTOR ] ) ? $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_MENTOR ] : array();
$mentor_mentees = isset( $GLOBALS['meta'][ $mid ][ WPCPM_Mentors_Sync::META_MENTEES ] ) ? $GLOBALS['meta'][ $mid ][ WPCPM_Mentors_Sync::META_MENTEES ] : array();

ck( 'mentor and student receive distinct valid record IDs', array(
	WPCPM_Mentors_Sync::is_record_id( $mentor_record ),
	WPCPM_Mentors_Sync::is_record_id( $student_record ),
	$mentor_record !== $student_record,
), array( true, true, true ) );

ck( 'the student\'s mentor record points at the mentor\'s record, not the student\'s', array(
	isset( $student_mentor['record_id'] ) ? $student_mentor['record_id'] : '',
	isset( $student_mentor['record_id'] ) && $student_mentor['record_id'] !== $student_record,
	isset( $student_mentor['name'] ) ? $student_mentor['name'] : '',
	isset( $student_mentor['email'] ) ? $student_mentor['email'] : '',
), array(
	$mentor_record,
	true,
	'Examplementorwithaveryveryverylongnamexy',
	'averyveryveryverylongmailboxname1234@example.org',
) );

ck( 'the mentor\'s mentee list holds the long-word student with the student\'s record', array(
	count( $mentor_mentees ),
	isset( $mentor_mentees[0]['record_id'] ) ? $mentor_mentees[0]['record_id'] : '',
	isset( $mentor_mentees[0]['name'] ) ? $mentor_mentees[0]['name'] : '',
	isset( $mentor_mentees[0]['email'] ) ? $mentor_mentees[0]['email'] : '',
), array(
	1,
	$student_record,
	'Examplestudentwithaveryveryverylongnamex',
	'averyveryveryverylongstudentmailbox1@example.org',
) );

ck( 'the student is linked to the design school and a track with an hours target', array(
	isset( $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_INSTITUTION ] ) ? $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_INSTITUTION ] : '',
	isset( $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_COURSE ] ) ? $GLOBALS['meta'][ $sid ][ WPCPM_Students_Sync::META_COURSE ] : '',
), array( $school_record, 'In Sensei' ) );

$fb_record    = isset( $GLOBALS['meta'][42][ WPCPM_Student_Feedback::META_RECORD ] ) ? $GLOBALS['meta'][42][ WPCPM_Student_Feedback::META_RECORD ] : '';
$fb_placement = isset( $GLOBALS['meta'][42][ WPCPM_Student_Feedback::META_RECORD_PLACEMENT ] ) ? $GLOBALS['meta'][42][ WPCPM_Student_Feedback::META_RECORD_PLACEMENT ] : '';
$cache_key    = WPCPM_Student_Feedback::CACHE_PREFIX . md5( $fb_record );
$fb_cache     = isset( $GLOBALS['transients'][ $cache_key ]['value'] ) ? $GLOBALS['transients'][ $cache_key ]['value'] : array();
$f1_keys      = array_values(
	array_filter(
		array_keys( is_array( $fb_cache ) ? $fb_cache : array() ),
		static function ( $k ) {
			return 0 === strpos( (string) $k, 'F1' );
		}
	)
);

ck( 'Beginner Example gets a valid feedback record under the design school', array(
	WPCPM_Mentors_Sync::is_record_id( $fb_record ),
	$fb_placement,
), array( true, $school_record ) );

ck( 'Beginner Example\'s feedback cache has f2 and f3 answered and f1 not answered', array(
	isset( $fb_cache['F2 - Overall experience so far'] ) ? $fb_cache['F2 - Overall experience so far'] : null,
	isset( $fb_cache['F3 - Overall experience so far'] ) ? $fb_cache['F3 - Overall experience so far'] : null,
	$f1_keys,
), array( 4, 5, array() ) );

ck( 'flushes the object cache after writing', $GLOBALS['flushed'] > 0 );

// 5. Repeat run is idempotent: reuses the same two accounts without duplicating them.
$user_count_before = count( $GLOBALS['users'] );
$out2              = run_states( $valid_payload );
$lines2            = array_values( array_filter( explode( "\n", trim( $out2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json2             = json_decode( (string) end( $lines2 ), true );

ck( 'repeat run reuses the two accounts without creating duplicates', array(
	count( $GLOBALS['users'] ),
	isset( $json2['long_cards']['mentor'] ) ? (int) $json2['long_cards']['mentor'] : 0,
	isset( $json2['long_cards']['student'] ) ? (int) $json2['long_cards']['student'] : 0,
), array( $user_count_before, $mid, $sid ) );

// 6. Group session restoration branch (ensure_session): only for invented example.org accounts, idempotent when a future session exists.
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][71] = new WP_User( 71, 'planner-link.example', 'planner-link.example@example.org', 'Linden Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][72] = new WP_User( 72, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );

$out_real = run_states( array( 'ensure_session' => true, 'mentor' => 72 ) );
ck( 'ensure_session refuses a non-example.org account and writes nothing', array(
	false !== strpos( $out_real, 'refusing: not an invented Example mentor' ),
	$GLOBALS['writes'],
	$GLOBALS['created_sessions'],
), array( true, 0, array() ) );

$out_missing = run_states( array( 'ensure_session' => true, 'mentor' => 999 ) );
ck( 'ensure_session refuses a missing mentor and writes nothing', array(
	false !== strpos( $out_missing, 'refusing: not an invented Example mentor' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

$out_make = run_states( array( 'ensure_session' => true, 'mentor' => 71 ) );
$lines_m  = array_values( array_filter( explode( "\n", trim( $out_make ) ), static function ( $l ) { return '' !== $l; } ) );
$json_m   = json_decode( (string) end( $lines_m ), true );
ck( 'ensure_session creates one future group session for an invented mentor when none exists, as that mentor', array(
	isset( $json_m['ensure_session'] ) ? (int) $json_m['ensure_session'] : 0,
	isset( $json_m['created'] ) ? (int) $json_m['created'] : -1,
	count( $GLOBALS['created_sessions'] ),
	! empty( $GLOBALS['created_sessions'][0] ) ? $GLOBALS['created_sessions'][0]['mentor'] : 0,
	! empty( $GLOBALS['created_sessions'][0] ) ? $GLOBALS['created_sessions'][0]['actor'] : 0,
	! empty( $GLOBALS['created_sessions'][0] ) ? $GLOBALS['created_sessions'][0]['minutes'] : 0,
	! empty( $GLOBALS['created_sessions'][0] ) ? $GLOBALS['created_sessions'][0]['capacity'] : 0,
	! empty( $GLOBALS['created_sessions'][0] ) ? $GLOBALS['created_sessions'][0]['topic'] : '',
	! empty( $GLOBALS['created_sessions'][0] ) && $GLOBALS['created_sessions'][0]['start'] > time(),
	$GLOBALS['current_uid'],
), array(
	71,
	1,
	1,
	71,
	71,
	60,
	6,
	'Example topic: reviewing a first patch together.',
	true,
	1,
) );

$writes_before = $GLOBALS['writes'];
$out_again     = run_states( array( 'ensure_session' => true, 'mentor' => 71 ) );
$lines_a       = array_values( array_filter( explode( "\n", trim( $out_again ) ), static function ( $l ) { return '' !== $l; } ) );
$json_a        = json_decode( (string) end( $lines_a ), true );
ck( 'ensure_session does not create a duplicate when an upcoming future session already exists', array(
	isset( $json_a['created'] ) ? (int) $json_a['created'] : -1,
	$GLOBALS['writes'],
	count( $GLOBALS['created_sessions'] ),
), array( 0, $writes_before, 1 ) );

// A session that has already started does not satisfy ensure_session: a fresh future one is made.
$GLOBALS['mentor_sessions'][71]                   = array( (object) array( 'ID' => 601 ) );
$GLOBALS['pmeta'][601][ WPCPM_Mentor_Calls::META_START ] = time() - 300;
$out_past                                         = run_states( array( 'ensure_session' => true, 'mentor' => 71 ) );
$lines_p                                          = array_values( array_filter( explode( "\n", trim( $out_past ) ), static function ( $l ) { return '' !== $l; } ) );
$json_p                                           = json_decode( (string) end( $lines_p ), true );
ck( 'ensure_session creates a future session when the only existing one has already started', array(
	isset( $json_p['created'] ) ? (int) $json_p['created'] : -1,
	count( $GLOBALS['created_sessions'] ),
), array( 1, 2 ) );

// 7. Mentor one-to-one call restoration (ensure_mentor_call).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][71] = new WP_User( 71, 'planner-link.example', 'planner-link.example@example.org', 'Linden Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][72] = new WP_User( 72, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][73] = new WP_User( 73, 'drew.example', 'drew.example@example.org', 'Drew Example', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['meta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000002';

$out_mc_real = run_states( array( 'ensure_mentor_call' => true, 'mentor' => 72 ) );
ck( 'ensure_mentor_call refuses a non-example.org mentor and writes nothing', array(
	false !== strpos( $out_mc_real, 'refusing: not an invented Example mentor' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

// A group session does not satisfy ensure_mentor_call: a one-to-one call with Drew Example is created.
$sess_id = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 71 ) );
update_post_meta( $sess_id, WPCPM_Mentor_Calls::META_MENTOR, 71 );
update_post_meta( $sess_id, WPCPM_Mentor_Calls::META_START, time() + 5 * DAY_IN_SECONDS );
update_post_meta( $sess_id, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
$out_mc_make = run_states( array( 'ensure_mentor_call' => true, 'mentor' => 71 ) );
$lines_mc    = array_values( array_filter( explode( "\n", trim( $out_mc_make ) ), static function ( $l ) { return '' !== $l; } ) );
$json_mc     = json_decode( (string) end( $lines_mc ), true );
$one_to_one  = array_values( array_filter( WPCPM_Mentor_Calls::for_mentor( 71, true ), static function ( $c ) { return WPCPM_Mentor_Calls::capacity( $c->ID ) <= 1; } ) );
ck( 'ensure_mentor_call creates one future one-to-one call with Drew Example when only a group session exists', array(
	isset( $json_mc['ensure_mentor_call'] ) ? (int) $json_mc['ensure_mentor_call'] : 0,
	isset( $json_mc['created'] ) ? (int) $json_mc['created'] : -1,
	count( $one_to_one ),
	! empty( $one_to_one[0] ) ? (int) get_post_meta( $one_to_one[0]->ID, WPCPM_Mentor_Calls::META_STUDENT, true ) : 0,
	! empty( $one_to_one[0] ) ? (string) get_post_meta( $one_to_one[0]->ID, WPCPM_Mentor_Calls::META_NAME, true ) : '',
), array( 71, 1, 1, 73, 'Drew Example' ) );

$writes_mc = $GLOBALS['writes'];
$out_mc2   = run_states( array( 'ensure_mentor_call' => true, 'mentor' => 71 ) );
$lines_mc2 = array_values( array_filter( explode( "\n", trim( $out_mc2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_mc2  = json_decode( (string) end( $lines_mc2 ), true );
ck( 'ensure_mentor_call is a no-op when a future one-to-one call already exists', array(
	isset( $json_mc2['created'] ) ? (int) $json_mc2['created'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_mc ) );

// 8. Student one-to-one call state (ensure_student_call: none / booked).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][81] = new WP_User( 81, 'nolan.example', 'planner-none.example@example.org', 'Nolan Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][82] = new WP_User( 82, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000003';
$GLOBALS['student_mentor'][42]                              = 81;
$slot_start                                                 = time() + 2 * DAY_IN_SECONDS;
$GLOBALS['slots'][81]                                       = array( array( 'start' => $slot_start, 'end' => $slot_start + 30 * MINUTE_IN_SECONDS ) );

$out_sc_real = run_states( array( 'ensure_student_call' => true, 'student' => 82, 'mode' => 'booked' ) );
ck( 'ensure_student_call refuses a non-example.org student and writes nothing', array(
	false !== strpos( $out_sc_real, 'refusing: not an invented Example student' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

$out_sc_book = run_states( array( 'ensure_student_call' => true, 'student' => 42, 'mode' => 'booked' ) );
$lines_scb   = array_values( array_filter( explode( "\n", trim( $out_sc_book ) ), static function ( $l ) { return '' !== $l; } ) );
$json_scb    = json_decode( (string) end( $lines_scb ), true );
$stu_calls   = WPCPM_Mentor_Calls::for_student( 42, true );
ck( 'ensure_student_call mode booked creates one upcoming one-to-one call from the mentor\'s open slot', array(
	isset( $json_scb['created'] ) ? (int) $json_scb['created'] : -1,
	count( $stu_calls ),
	! empty( $stu_calls[0] ) ? (int) get_post_meta( $stu_calls[0]->ID, WPCPM_Mentor_Calls::META_START, true ) : 0,
	! empty( $stu_calls[0] ) ? (int) get_post_meta( $stu_calls[0]->ID, WPCPM_Mentor_Calls::META_MENTOR, true ) : 0,
), array( 1, 1, $slot_start, 81 ) );

$writes_sc = $GLOBALS['writes'];
$out_scb2  = run_states( array( 'ensure_student_call' => true, 'student' => 42, 'mode' => 'booked' ) );
$lines_sb2 = array_values( array_filter( explode( "\n", trim( $out_scb2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sb2  = json_decode( (string) end( $lines_sb2 ), true );
ck( 'ensure_student_call mode booked is a no-op when a one-to-one call already exists', array(
	isset( $json_sb2['created'] ) ? (int) $json_sb2['created'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_sc ) );

// A second upcoming one-to-one call of the same student, with a mentor who is not an invented account: not the rig's.
$GLOBALS['users'][83] = new WP_User( 83, 'real-mentor-2', 'mentor2@elsewhere.test', 'Real Mentor Two', WPCPM_Roles::ROLE_MENTOR );
$other_call           = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Other call' ) );
update_post_meta( $other_call, WPCPM_Mentor_Calls::META_START, time() + 3 * DAY_IN_SECONDS );
update_post_meta( $other_call, WPCPM_Mentor_Calls::META_MENTOR, 83 );
update_post_meta( $other_call, WPCPM_Mentor_Calls::META_STUDENT, 42 );

$out_sc_none = run_states( array( 'ensure_student_call' => true, 'student' => 42, 'mode' => 'none' ) );
$lines_scn   = array_values( array_filter( explode( "\n", trim( $out_sc_none ) ), static function ( $l ) { return '' !== $l; } ) );
$json_scn    = json_decode( (string) end( $lines_scn ), true );
$left_calls  = array_map( static function ( $p ) { return (int) $p->ID; }, WPCPM_Mentor_Calls::for_student( 42, true ) );
ck( 'ensure_student_call mode none trashes only the rig\'s own call (both accounts invented) and keeps the other', array(
	isset( $json_scn['trashed'] ) ? (int) $json_scn['trashed'] : -1,
	isset( $json_scn['kept'] ) ? (int) $json_scn['kept'] : -1,
	$left_calls,
), array( 1, 1, array( (int) $other_call ) ) );

// 9. Event registration state (ensure_event: unjoined / joined).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][72]    = new WP_User( 72, 'real-user', 'user@elsewhere.test', 'Real User', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['open_events']  = array( (object) array( 'ID' => 901 ) );

$out_ev_real = run_states( array( 'ensure_event' => true, 'user' => 72, 'mode' => 'joined' ) );
ck( 'ensure_event refuses a non-example.org account and writes nothing', array(
	false !== strpos( $out_ev_real, 'refusing: not an invented Example account' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

$out_ev_un = run_states( array( 'ensure_event' => true, 'user' => 42, 'mode' => 'unjoined' ) );
$lines_eu  = array_values( array_filter( explode( "\n", trim( $out_ev_un ) ), static function ( $l ) { return '' !== $l; } ) );
$json_eu   = json_decode( (string) end( $lines_eu ), true );
ck( 'ensure_event mode unjoined is a no-op when an open event is already unjoined', array(
	isset( $json_eu['changed'] ) ? (int) $json_eu['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, 0 ) );

$out_ev_jn = run_states( array( 'ensure_event' => true, 'user' => 42, 'mode' => 'joined' ) );
$lines_ej  = array_values( array_filter( explode( "\n", trim( $out_ev_jn ) ), static function ( $l ) { return '' !== $l; } ) );
$json_ej   = json_decode( (string) end( $lines_ej ), true );
ck( 'ensure_event mode joined joins the first open event when none is joined', array(
	isset( $json_ej['changed'] ) ? (int) $json_ej['changed'] : -1,
	WPCPM_Sponsor_Event::joined( $GLOBALS['open_events'][0], 42 ),
), array( 1, true ) );

$out_ev_lv = run_states( array( 'ensure_event' => true, 'user' => 42, 'mode' => 'unjoined' ) );
$lines_el  = array_values( array_filter( explode( "\n", trim( $out_ev_lv ) ), static function ( $l ) { return '' !== $l; } ) );
$json_el   = json_decode( (string) end( $lines_el ), true );
ck( 'ensure_event mode unjoined leaves an event when every open event is joined', array(
	isset( $json_el['changed'] ) ? (int) $json_el['changed'] : -1,
	WPCPM_Sponsor_Event::joined( $GLOBALS['open_events'][0], 42 ),
), array( 1, false ) );

// 10. Tools claim and problem state (ensure_tool: claimable / claimed).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][72]                     = new WP_User( 72, 'real-user', 'user@elsewhere.test', 'Real User', WPCPM_Roles::ROLE_STUDENT );
$offer                                    = array( 'id' => 801, 'kind' => WPCPM_Sponsor_Offers::KIND_CODES, 'title' => 'Example Offer' );
$GLOBALS['offers'][801]                   = $offer;
$GLOBALS['audience_offers']['students']   = array( $offer );
$GLOBALS['pools'][801]                    = array(
	'v'      => 1,
	'shared' => '',
	'codes'  => array(
		array( 's' => 'EXAMPLE-CODE-1', 'h' => md5( 'EXAMPLE-CODE-1' ), 'st' => WPCPM_Sponsor_Codes::ST_AVAILABLE ),
		array( 's' => 'EXAMPLE-CODE-2', 'h' => md5( 'EXAMPLE-CODE-2' ), 'st' => WPCPM_Sponsor_Codes::ST_CLAIMED, 'by' => 99 ),
	),
	'claims' => array( array( 'u' => 99, 'i' => 1, 'at' => 1, 'v' => 0 ) ),
	'held'   => array(),
);

$out_tl_real = run_states( array( 'ensure_tool' => true, 'user' => 72, 'audience' => 'students', 'mode' => 'claimable' ) );
ck( 'ensure_tool refuses a non-example.org account and writes nothing', array(
	false !== strpos( $out_tl_real, 'refusing: not an invented Example account' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

$out_tl_cl = run_states( array( 'ensure_tool' => true, 'user' => 42, 'audience' => 'students', 'mode' => 'claimed' ) );
$lines_tc  = array_values( array_filter( explode( "\n", trim( $out_tl_cl ) ), static function ( $l ) { return '' !== $l; } ) );
$json_tc   = json_decode( (string) end( $lines_tc ), true );
ck( 'ensure_tool mode claimed clears the problem ceiling and claims an offer when none is claimed', array(
	isset( $json_tc['changed'] ) ? (int) $json_tc['changed'] : -1,
	WPCPM_Sponsor_Claims::has_claimed( 42, 801 ),
	! empty( $GLOBALS['unlocked_ceilings'] ) && $GLOBALS['unlocked_ceilings'][0] === array( 'claim-problem|42', DAY_IN_SECONDS ),
), array( 1, true, true ) );

$out_tl_un = run_states( array( 'ensure_tool' => true, 'user' => 42, 'audience' => 'students', 'mode' => 'claimable' ) );
$lines_tu  = array_values( array_filter( explode( "\n", trim( $out_tl_un ) ), static function ( $l ) { return '' !== $l; } ) );
$json_tu   = json_decode( (string) end( $lines_tu ), true );
$pool_tu = WPCPM_Sponsor_Codes::read( 801 );
ck( 'ensure_tool mode claimable unclaims an already claimed offer and restores its own code to available, adding none', array(
	isset( $json_tu['changed'] ) ? (int) $json_tu['changed'] : -1,
	WPCPM_Sponsor_Claims::has_claimed( 42, 801 ),
	$pool_tu['codes'][0],
	count( $pool_tu['codes'] ),
), array( 1, false, array( 's' => 'EXAMPLE-CODE-1', 'h' => md5( 'EXAMPLE-CODE-1' ), 'st' => WPCPM_Sponsor_Codes::ST_AVAILABLE ), 2 ) );
ck( 'ensure_tool mode claimable leaves another reader\'s code and claim as they were', array(
	$pool_tu['codes'][1],
	$pool_tu['claims'],
), array(
	array( 's' => 'EXAMPLE-CODE-2', 'h' => md5( 'EXAMPLE-CODE-2' ), 'st' => WPCPM_Sponsor_Codes::ST_CLAIMED, 'by' => 99 ),
	array( array( 'u' => 99, 'i' => 1, 'at' => 1, 'v' => 0 ) ),
) );

// 11. Mentor note restoration (ensure_note).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][71] = new WP_User( 71, 'planner-link.example', 'planner-link.example@example.org', 'Linden Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][72] = new WP_User( 72, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );

$out_nt_real = run_states( array( 'ensure_note' => true, 'mentor' => 72, 'record' => 'recEXA00000000002' ) );
ck( 'ensure_note refuses a non-example.org mentor and writes nothing', array(
	false !== strpos( $out_nt_real, 'refusing: not an invented Example mentor or student record' ),
	$GLOBALS['writes'],
), array( true, 0 ) );

$GLOBALS['users'][73] = new WP_User( 73, 'drew.example', 'drew.example@example.org', 'Drew Example', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['meta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000002';
$GLOBALS['users'][74] = new WP_User( 74, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['meta'][74][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000004';
$GLOBALS['student_mentor'][74] = 71;
$GLOBALS['users'][76] = new WP_User( 76, 'other.example', 'other.example@example.org', 'Other Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['student_mentor'][73] = 76;

$nt_refusals = array();
foreach ( array(
	'not a record'                => 'not-a-record',
	'a record nobody holds'       => 'recEXA00000000009',
	'a non-example.org student'   => 'recEXA00000000004',
	'a student of another mentor' => 'recEXA00000000002',
) as $why => $rec ) {
	$out_r                = run_states( array( 'ensure_note' => true, 'mentor' => 71, 'record' => $rec ) );
	$nt_refusals[ $why ] = false !== strpos( $out_r, 'refusing:' );
}
ck( 'ensure_note refuses a record that is not one invented student of this mentor, and writes nothing', array(
	$nt_refusals,
	$GLOBALS['writes'],
), array( array( 'not a record' => true, 'a record nobody holds' => true, 'a non-example.org student' => true, 'a student of another mentor' => true ), 0 ) );

// Two accounts holding one record is refused too.
$GLOBALS['users'][75] = new WP_User( 75, 'twin.example', 'twin.example@example.org', 'Twin Example', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['meta'][75][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000002';
$GLOBALS['student_mentor'][73] = 71;
$out_twin = run_states( array( 'ensure_note' => true, 'mentor' => 71, 'record' => 'recEXA00000000002' ) );
ck( 'ensure_note refuses a record two accounts hold, and writes nothing', array(
	false !== strpos( $out_twin, 'refusing:' ),
	$GLOBALS['writes'],
), array( true, 0 ) );
unset( $GLOBALS['users'][75], $GLOBALS['meta'][75] );

$out_nt_make = run_states( array( 'ensure_note' => true, 'mentor' => 71, 'record' => 'recEXA00000000002' ) );
$lines_nm    = array_values( array_filter( explode( "\n", trim( $out_nt_make ) ), static function ( $l ) { return '' !== $l; } ) );
$json_nm     = json_decode( (string) end( $lines_nm ), true );
$notes       = WPCPM_Mentor_Notes::get_notes( 'recEXA00000000002', WPCPM_Mentor_Notes::AUDIENCE_MENTOR, true );
ck( 'ensure_note creates one mentor note authored by the mentor when none exists', array(
	isset( $json_nm['created'] ) ? (int) $json_nm['created'] : -1,
	count( $notes ),
	! empty( $notes[0] ) ? (int) $notes[0]->post_author : 0,
), array( 1, 1, 71 ) );

$writes_nt = $GLOBALS['writes'];
$out_nt2   = run_states( array( 'ensure_note' => true, 'mentor' => 71, 'record' => 'recEXA00000000002' ) );
$lines_nm2 = array_values( array_filter( explode( "\n", trim( $out_nt2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_nm2  = json_decode( (string) end( $lines_nm2 ), true );
ck( 'ensure_note is a no-op when the mentor already has a note on the student', array(
	isset( $json_nm2['created'] ) ? (int) $json_nm2['created'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_nt ) );

// 12. Group session attendee restoration (ensure_session_attendee).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][71] = new WP_User( 71, 'planner-link.example', 'planner-link.example@example.org', 'Linden Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][72] = new WP_User( 72, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][73] = new WP_User( 73, 'drew.example', 'drew.example@example.org', 'Drew Example', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['users'][74] = new WP_User( 74, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['users'][76] = new WP_User( 76, 'other.example', 'other.example@example.org', 'Other Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['meta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000002';
$GLOBALS['meta'][74][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000004';
$GLOBALS['student_mentor'][74] = 71;
$GLOBALS['student_mentor'][73] = 76;

$sa_refusals = array();
$GLOBALS['student_mentor'][73]          = 72;
$sa_refusals['non-example mentor']      = false !== strpos( run_states( array( 'ensure_session_attendee' => true, 'mentor' => 72, 'student' => 73 ) ), 'refusing:' );
$GLOBALS['student_mentor'][73]          = 76;
$sa_refusals['non-example student']     = false !== strpos( run_states( array( 'ensure_session_attendee' => true, 'mentor' => 71, 'student' => 74 ) ), 'refusing:' );
$sa_refusals['student of other mentor'] = false !== strpos( run_states( array( 'ensure_session_attendee' => true, 'mentor' => 71, 'student' => 73 ) ), 'refusing:' );
$GLOBALS['student_mentor'][73]          = 71;
$GLOBALS['meta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = 'not-a-record';
$sa_refusals['invalid student record']  = false !== strpos( run_states( array( 'ensure_session_attendee' => true, 'mentor' => 71, 'student' => 73 ) ), 'refusing:' );
$GLOBALS['meta'][73][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000002';
ck( 'ensure_session_attendee refuses non-example mentor, non-example student, unrelated student or bad record and writes nothing', array(
	$sa_refusals,
	$GLOBALS['writes'],
), array(
	array(
		'non-example mentor'      => true,
		'non-example student'     => true,
		'student of other mentor' => true,
		'invalid student record'  => true,
	),
	0,
) );

// A session with a non-invented attendee is left completely untouched; a fresh invented session is created for Drew Example.
$foreign_sess = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 71 ) );
update_post_meta( $foreign_sess, WPCPM_Mentor_Calls::META_MENTOR, 71 );
update_post_meta( $foreign_sess, WPCPM_Mentor_Calls::META_START, time() + 4 * DAY_IN_SECONDS );
update_post_meta( $foreign_sess, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
$GLOBALS['mentor_sessions'][71]              = array( $GLOBALS['posts'][ $foreign_sess ] );
$GLOBALS['session_attendees'][ $foreign_sess ] = array( 74 );

$out_sa_make = run_states( array( 'ensure_session_attendee' => true, 'mentor' => 71, 'student' => 73 ) );
$lines_sa    = array_values( array_filter( explode( "\n", trim( $out_sa_make ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sa     = json_decode( (string) end( $lines_sa ), true );
$new_sa_id   = ! empty( $GLOBALS['created_sessions'][0]['id'] ) ? (int) $GLOBALS['created_sessions'][0]['id'] : 0;
ck( 'ensure_session_attendee leaves a session with a non-invented attendee untouched and adds the invented student to a fresh session', array(
	isset( $json_sa['ensure_session_attendee'] ) ? (int) $json_sa['ensure_session_attendee'] : 0,
	isset( $json_sa['created'] ) ? (int) $json_sa['created'] : -1,
	isset( $json_sa['added'] ) ? (int) $json_sa['added'] : -1,
	isset( $json_sa['kept'] ) ? (int) $json_sa['kept'] : -1,
	WPCPM_Mentor_Calls::attendees( $foreign_sess ),
	$new_sa_id > 0 ? WPCPM_Mentor_Calls::attendees( $new_sa_id ) : array(),
), array( 71, 1, 1, 1, array( 74 ), array( 73 ) ) );

$writes_sa = $GLOBALS['writes'];
$out_sa2   = run_states( array( 'ensure_session_attendee' => true, 'mentor' => 71, 'student' => 73 ) );
$lines_sa2 = array_values( array_filter( explode( "\n", trim( $out_sa2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sa2  = json_decode( (string) end( $lines_sa2 ), true );
ck( 'ensure_session_attendee is a no-op on a second run once the invented student is on an all-invented session', array(
	isset( $json_sa2['created'] ) ? (int) $json_sa2['created'] : -1,
	isset( $json_sa2['added'] ) ? (int) $json_sa2['added'] : -1,
	$GLOBALS['writes'],
), array( 0, 0, $writes_sa ) );

// 13. Student group session state (ensure_student_session: joinable / series / joined).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][81] = new WP_User( 81, 'nolan.example', 'planner-none.example@example.org', 'Nolan Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][82] = new WP_User( 82, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['users'][83] = new WP_User( 83, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['meta'][82][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000005';
$GLOBALS['student_mentor'][82]                              = 81;
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'not-a-record';
$GLOBALS['student_mentor'][42]                              = 83;

$ss_refusals = array();
$ss_refusals['non-example student'] = false !== strpos( run_states( array( 'ensure_student_session' => true, 'student' => 82, 'mode' => 'joinable' ) ), 'refusing:' );
$GLOBALS['student_mentor'][42]      = 81;
$ss_refusals['invalid record']      = false !== strpos( run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) ), 'refusing:' );
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000003';
$GLOBALS['student_mentor'][42]      = 83;
$ss_refusals['non-example mentor']  = false !== strpos( run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) ), 'refusing:' );
$GLOBALS['student_mentor'][42]      = 81;
ck( 'ensure_student_session refuses non-example student, invalid record or non-example mentor and writes nothing', array(
	$ss_refusals,
	$GLOBALS['writes'],
), array(
	array(
		'non-example student' => true,
		'invalid record'      => true,
		'non-example mentor'  => true,
	),
	0,
) );

// Mixed session with a non-invented attendee: mode joinable keeps it untouched and creates a fresh invented session.
$mixed_sess = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 81 ) );
update_post_meta( $mixed_sess, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $mixed_sess, WPCPM_Mentor_Calls::META_START, time() + 4 * DAY_IN_SECONDS );
update_post_meta( $mixed_sess, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
$GLOBALS['mentor_sessions'][81]            = array( $GLOBALS['posts'][ $mixed_sess ] );
$GLOBALS['session_attendees'][ $mixed_sess ] = array( 42, 82 );

$out_ss_j = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) );
$lines_sj = array_values( array_filter( explode( "\n", trim( $out_ss_j ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sj  = json_decode( (string) end( $lines_sj ), true );
$fixtures_j = array_values( array_filter( WPCPM_Group_Sessions::for_mentor( 81 ), static function ( $s ) { return 'joinable' === (string) get_post_meta( (int) $s->ID, 'wpcpm_ui_rig_fixture', true ); } ) );
ck( 'ensure_student_session mode joinable leaves a session it did not make untouched and makes and marks its own', array(
	isset( $json_sj['created'] ) ? (int) $json_sj['created'] : -1,
	isset( $json_sj['changed'] ) ? (int) $json_sj['changed'] : -1,
	WPCPM_Mentor_Calls::attendees( $mixed_sess ),
	count( $fixtures_j ),
), array( 1, 0, array( 42, 82 ), 1 ) );

$writes_sj = $GLOBALS['writes'];
$out_ss_j2 = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) );
$lines_sj2 = array_values( array_filter( explode( "\n", trim( $out_ss_j2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sj2  = json_decode( (string) end( $lines_sj2 ), true );
ck( 'ensure_student_session mode joinable is a no-op on a second run', array(
	isset( $json_sj2['created'] ) ? (int) $json_sj2['created'] : -1,
	isset( $json_sj2['changed'] ) ? (int) $json_sj2['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, 0, $writes_sj ) );

// An invented session the rig did not make keeps the student, while the rig's own session lets them go.
$unrelated = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 81 ) );
update_post_meta( $unrelated, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $unrelated, WPCPM_Mentor_Calls::META_START, time() + 5 * DAY_IN_SECONDS );
update_post_meta( $unrelated, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
$GLOBALS['mentor_sessions'][81][]             = $GLOBALS['posts'][ $unrelated ];
$GLOBALS['session_attendees'][ $unrelated ]   = array( 42 );
$GLOBALS['session_attendees'][ (int) $fixtures_j[0]->ID ] = array( 42 );
$out_ss_j3 = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) );
$lines_sj3 = array_values( array_filter( explode( "\n", trim( $out_ss_j3 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sj3  = json_decode( (string) end( $lines_sj3 ), true );
ck( 'ensure_student_session mode joinable takes the student off its own session only, never an invented session it did not make', array(
	isset( $json_sj3['created'] ) ? (int) $json_sj3['created'] : -1,
	isset( $json_sj3['changed'] ) ? (int) $json_sj3['changed'] : -1,
	WPCPM_Mentor_Calls::attendees( (int) $fixtures_j[0]->ID ),
	WPCPM_Mentor_Calls::attendees( $unrelated ),
), array( 0, 1, array(), array( 42 ) ) );
$GLOBALS['mentor_sessions'][81] = array_values( array_filter( $GLOBALS['mentor_sessions'][81], static function ( $s ) use ( $unrelated ) { return (int) $s->ID !== (int) $unrelated; } ) );

// Mode series: creates a 2-session series, no-op on second run, and leaves a mixed-attendee series untouched while unjoining an all-invented one.
$out_ss_ser = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'series' ) );
$lines_sser = array_values( array_filter( explode( "\n", trim( $out_ss_ser ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sser  = json_decode( (string) end( $lines_sser ), true );
$series_ids = array_values( array_filter( array_map( static function ( $s ) { return WPCPM_Group_Sessions::series_of( $s->ID ) > 0 ? (int) $s->ID : 0; }, WPCPM_Group_Sessions::for_mentor( 81 ) ) ) );
ck( 'ensure_student_session mode series creates a two-session series when none exists', array(
	isset( $json_sser['created'] ) ? (int) $json_sser['created'] : -1,
	count( $series_ids ),
	count( $series_ids ) === 2 && WPCPM_Group_Sessions::series_of( $series_ids[0] ) === WPCPM_Group_Sessions::series_of( $series_ids[1] ),
), array( 2, 2, true ) );

$writes_sser = $GLOBALS['writes'];
$out_ss_ser2 = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'series' ) );
$lines_sser2 = array_values( array_filter( explode( "\n", trim( $out_ss_ser2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sser2  = json_decode( (string) end( $lines_sser2 ), true );
ck( 'ensure_student_session mode series is a no-op on a second run', array(
	isset( $json_sser2['created'] ) ? (int) $json_sser2['created'] : -1,
	isset( $json_sser2['changed'] ) ? (int) $json_sser2['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, 0, $writes_sser ) );

// When the student is on all sessions of a mixed-attendee series and an all-invented series, mode series keeps the mixed one untouched and unjoins the all-invented one.
$mixed_ser_1 = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 81 ) );
$mixed_ser_2 = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_author' => 81 ) );
foreach ( array( $mixed_ser_1, $mixed_ser_2 ) as $idx => $msid ) {
	update_post_meta( $msid, WPCPM_Mentor_Calls::META_MENTOR, 81 );
	update_post_meta( $msid, WPCPM_Mentor_Calls::META_START, time() + ( 10 + $idx * 7 ) * DAY_IN_SECONDS );
	update_post_meta( $msid, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
	update_post_meta( $msid, WPCPM_Group_Sessions::META_SERIES, $mixed_ser_1 );
	$GLOBALS['session_attendees'][ $msid ] = array( 42, 82 );
}
$GLOBALS['mentor_sessions'][81] = array_merge( array( $GLOBALS['posts'][ $mixed_ser_1 ], $GLOBALS['posts'][ $mixed_ser_2 ] ), $GLOBALS['mentor_sessions'][81] );
foreach ( $series_ids as $sid_item ) {
	$GLOBALS['session_attendees'][ $sid_item ] = array( 42 );
}
$out_ss_ser3 = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'series' ) );
$lines_sser3 = array_values( array_filter( explode( "\n", trim( $out_ss_ser3 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sser3  = json_decode( (string) end( $lines_sser3 ), true );
ck( 'ensure_student_session mode series leaves a series it did not make untouched and takes the student off its own', array(
	isset( $json_sser3['created'] ) ? (int) $json_sser3['created'] : -1,
	isset( $json_sser3['changed'] ) ? (int) $json_sser3['changed'] : -1,
	WPCPM_Mentor_Calls::attendees( $mixed_ser_1 ),
	WPCPM_Mentor_Calls::attendees( $series_ids[0] ),
	WPCPM_Mentor_Calls::attendees( $series_ids[1] ),
), array( 0, 2, array( 42, 82 ), array(), array() ) );
// Clean the extra mixed series before mode joined check so student 42 is not already joined.
$GLOBALS['session_attendees'][ $mixed_ser_1 ] = array( 82 );
$GLOBALS['session_attendees'][ $mixed_ser_2 ] = array( 82 );
$GLOBALS['mentor_sessions'][81]               = array_values( array_filter( $GLOBALS['mentor_sessions'][81], static function ( $s ) use ( $mixed_ser_1, $mixed_ser_2 ) { return ! in_array( (int) $s->ID, array( $mixed_ser_1, $mixed_ser_2 ), true ); } ) );

// Mode joined: skips a session with a non-invented attendee when student is not on any session, joins an all-invented session, then no-ops.
$GLOBALS['session_attendees'][ $mixed_sess ] = array( 82 );
$out_ss_jn = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joined' ) );
$lines_sjn = array_values( array_filter( explode( "\n", trim( $out_ss_jn ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sjn  = json_decode( (string) end( $lines_sjn ), true );
ck( 'ensure_student_session mode joined puts the student on its own session only, never one it did not make', array(
	isset( $json_sjn['changed'] ) ? (int) $json_sjn['changed'] : -1,
	WPCPM_Mentor_Calls::attendees( $mixed_sess ),
	WPCPM_Mentor_Calls::attendees( (int) $fixtures_j[0]->ID ),
), array( 1, array( 82 ), array( 42 ) ) );

$writes_sjn = $GLOBALS['writes'];
$out_ss_jn2 = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joined' ) );
$lines_sjn2 = array_values( array_filter( explode( "\n", trim( $out_ss_jn2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sjn2  = json_decode( (string) end( $lines_sjn2 ), true );
ck( 'ensure_student_session mode joined is a no-op when the student is already joined to an upcoming session', array(
	isset( $json_sjn2['changed'] ) ? (int) $json_sjn2['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_sjn ) );

// The rig's own session, once a real account is on it, is left as it is and counted as kept; a fresh one is made.
$GLOBALS['session_attendees'][ (int) $fixtures_j[0]->ID ] = array( 42, 82 );
$out_ss_k = run_states( array( 'ensure_student_session' => true, 'student' => 42, 'mode' => 'joinable' ) );
$lines_sk = array_values( array_filter( explode( "\n", trim( $out_ss_k ) ), static function ( $l ) { return '' !== $l; } ) );
$json_sk  = json_decode( (string) end( $lines_sk ), true );
ck( 'ensure_student_session leaves its own session alone once a real account is on it, and makes a fresh one', array(
	isset( $json_sk['created'] ) ? (int) $json_sk['created'] : -1,
	isset( $json_sk['kept'] ) ? (int) $json_sk['kept'] : -1,
	WPCPM_Mentor_Calls::attendees( (int) $fixtures_j[0]->ID ),
), array( 1, 1, array( 42, 82 ) ) );

// 14. Quiet student state (ensure_quiet).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][81] = new WP_User( 81, 'nolan.example', 'planner-none.example@example.org', 'Nolan Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['users'][82] = new WP_User( 82, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['users'][83] = new WP_User( 83, 'real-mentor', 'mentor@elsewhere.test', 'Real Mentor', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['meta'][82][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000005';
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'not-a-record';
$GLOBALS['student_mentor'][42]                              = 83;

$q_refusals = array();
$q_refusals['non-example student'] = false !== strpos( run_states( array( 'ensure_quiet' => true, 'student' => 82 ) ), 'refusing:' );
$GLOBALS['student_mentor'][42]      = 81;
$q_refusals['invalid record']      = false !== strpos( run_states( array( 'ensure_quiet' => true, 'student' => 42 ) ), 'refusing:' );
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000003';
$GLOBALS['student_mentor'][42]      = 83;
$q_refusals['non-example mentor']  = false !== strpos( run_states( array( 'ensure_quiet' => true, 'student' => 42 ) ), 'refusing:' );
$GLOBALS['student_mentor'][42]      = 81;
ck( 'ensure_quiet refuses non-example student, invalid record or non-example mentor and writes nothing', array(
	$q_refusals,
	$GLOBALS['writes'],
), array(
	array(
		'non-example student' => true,
		'invalid record'      => true,
		'non-example mentor'  => true,
	),
	0,
) );

// Existing snapshot row for a non-invented student, an invented 1-to-1 call, an invented group session, and a call with a non-invented mentor.
$other_snap_row = array( 'user_id' => 82, 'record' => 'recEXA00000000005', 'name' => 'Real Student', 'days' => 21 );
$GLOBALS['opts']['wpcpm_settings']                   = array( 'student_flags_mode' => WPCPM_Student_Flags::MODE_PREVIEW, 'student_quiet_days' => 60, 'other' => 'kept' );
// At the longest quiet setting (60 days) an account and a track that both began 40 days ago must still end up quiet.
$GLOBALS['users'][42]->user_registered = gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS );
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_PROGRAM ] = array( 'start' => gmdate( 'Y-m-d', time() - 40 * DAY_IN_SECONDS ), 'track' => 'kept' );
$GLOBALS['opts'][ WPCPM_Student_Flags::OPT_SNAPSHOT ] = array( 'at' => 1797340000, 'rows' => array( $other_snap_row ) );
$GLOBALS['meta'][42][ WPCPM_Student_Activity::META_TALKED ] = array( 'at' => time(), 'by' => 42 );
$GLOBALS['meta'][42][ WPCPM_Sign_Ins::META_VISIT ]          = time();

$inv_call = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Invented call' ) );
update_post_meta( $inv_call, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $inv_call, WPCPM_Mentor_Calls::META_STUDENT, 42 );
update_post_meta( $inv_call, WPCPM_Mentor_Calls::META_START, time() + 2 * DAY_IN_SECONDS );

$inv_sess = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Invented session' ) );
update_post_meta( $inv_sess, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $inv_sess, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
update_post_meta( $inv_sess, WPCPM_Mentor_Calls::META_START, time() + 3 * DAY_IN_SECONDS );
$GLOBALS['session_attendees'][ $inv_sess ] = array( 42 );

$real_call = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Non-invented call' ) );
update_post_meta( $real_call, WPCPM_Mentor_Calls::META_MENTOR, 83 );
update_post_meta( $real_call, WPCPM_Mentor_Calls::META_STUDENT, 42 );
update_post_meta( $real_call, WPCPM_Mentor_Calls::META_START, 1797340800 - 10 * DAY_IN_SECONDS );

$real_att_sess = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Session with non-invented attendee' ) );
update_post_meta( $real_att_sess, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $real_att_sess, WPCPM_Mentor_Calls::META_CAPACITY, 6 );
update_post_meta( $real_att_sess, WPCPM_Mentor_Calls::META_START, 1797340800 - 10 * DAY_IN_SECONDS );
$GLOBALS['session_attendees'][ $real_att_sess ] = array( 42, 82 );

// History older than the longest quiet setting (60 days) cannot break a quiet stretch: a year-old invented call
// and a report saved 100 days ago stay as they are. Counted as the helper counts: from the rig's clock, or the real
// one where that is earlier.
$old_inv_call = wp_insert_post( array( 'post_type' => WPCPM_Mentor_Calls::POST_TYPE, 'post_status' => 'private', 'post_title' => 'Year-old invented call' ) );
update_post_meta( $old_inv_call, WPCPM_Mentor_Calls::META_MENTOR, 81 );
update_post_meta( $old_inv_call, WPCPM_Mentor_Calls::META_STUDENT, 42 );
update_post_meta( $old_inv_call, WPCPM_Mentor_Calls::META_START, min( 1797340800, time() ) - 365 * DAY_IN_SECONDS );
$old_report = min( 1797340800, time() ) - 100 * DAY_IN_SECONDS;
$GLOBALS['meta'][42][ WPCPM_Student_Activity::META_REPORT ] = $old_report;

$out_q   = run_states( array( 'ensure_quiet' => true, 'student' => 42 ) );
$lines_q = array_values( array_filter( explode( "\n", trim( $out_q ) ), static function ( $l ) { return '' !== $l; } ) );
$json_q  = json_decode( (string) end( $lines_q ), true );
$snap_q  = get_option( WPCPM_Student_Flags::OPT_SNAPSHOT, array() );
ck( 'ensure_quiet enables flags, clears invented calls and activity, preserves non-invented call, mixed-attendee session and snapshot row', array(
	isset( $json_q['changed'] ) ? (int) $json_q['changed'] : -1,
	isset( $json_q['trashed'] ) ? (int) $json_q['trashed'] : -1,
	isset( $json_q['removed'] ) ? (int) $json_q['removed'] : -1,
	isset( $json_q['kept'] ) ? (int) $json_q['kept'] : -1,
	$GLOBALS['posts'][ $inv_call ]->post_status,
	WPCPM_Mentor_Calls::attendees( $inv_sess ),
	$GLOBALS['posts'][ $real_call ]->post_status,
	WPCPM_Mentor_Calls::attendees( $real_att_sess ),
	get_option( 'wpcpm_settings' )['student_flags_mode'],
	get_option( 'wpcpm_settings' )['other'],
	isset( $snap_q['rows'][0] ) ? $snap_q['rows'][0] : null,
	null !== WPCPM_Student_Flags::notice_row( 42, false, 1797340800 ),
), array( 1, 1, 1, 2, 'trash', array(), 'private', array( 42, 82 ), WPCPM_Student_Flags::MODE_ON, 'kept', $other_snap_row, true ) );

ck( 'ensure_quiet keeps history older than 60 days: the year-old invented call and the report saved 100 days ago', array(
	$GLOBALS['posts'][ $old_inv_call ]->post_status,
	get_user_meta( 42, WPCPM_Student_Activity::META_REPORT, true ),
	get_user_meta( 42, WPCPM_Sign_Ins::META_VISIT, true ),
	get_user_meta( 42, WPCPM_Student_Activity::META_TALKED, true ),
), array( 'private', $old_report, '', '' ) );

$writes_q = $GLOBALS['writes'];
$out_q2   = run_states( array( 'ensure_quiet' => true, 'student' => 42 ) );
$lines_q2 = array_values( array_filter( explode( "\n", trim( $out_q2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_q2  = json_decode( (string) end( $lines_q2 ), true );
ck( 'ensure_quiet is a no-op on a second run once the invented student is quiet', array(
	isset( $json_q2['changed'] ) ? (int) $json_q2['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_q ) );

ck( 'ensure_quiet moves an account date and a track start inside 60 days back to 90 days and keeps the track\'s other details', array(
	(int) floor( ( min( 1797340800, time() ) - strtotime( $GLOBALS['users'][42]->user_registered . ' UTC' ) ) / DAY_IN_SECONDS ),
	(int) floor( ( min( 1797340800, time() ) - strtotime( $GLOBALS['meta'][42][ WPCPM_Students_Sync::META_PROGRAM ]['start'] . ' UTC' ) ) / DAY_IN_SECONDS ),
	$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_PROGRAM ]['track'],
), array( 90, 90, 'kept' ) );

// Dates older than the 60-day window are the student's and stay: an acknowledgement makes the student talked
// again, so the helper runs, and the 100-day-old account date and track start come out unchanged.
$old_reg   = gmdate( 'Y-m-d H:i:s', min( 1797340800, time() ) - 100 * DAY_IN_SECONDS );
$old_start = gmdate( 'Y-m-d', min( 1797340800, time() ) - 100 * DAY_IN_SECONDS );
$GLOBALS['users'][42]->user_registered                          = $old_reg;
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_PROGRAM ]['start'] = $old_start;
$GLOBALS['meta'][42][ WPCPM_Student_Activity::META_TALKED ]       = array( 'at' => time(), 'by' => 42 );
$out_q3 = run_states( array( 'ensure_quiet' => true, 'student' => 42 ) );
ck( 'ensure_quiet leaves an account date and a track start older than 60 days as they are and still makes the student quiet', array(
	$GLOBALS['users'][42]->user_registered,
	$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_PROGRAM ]['start'],
	null !== WPCPM_Student_Flags::notice_row( 42, false, 1797340800 ),
), array( $old_reg, $old_start, true ) );

// 15. AI Mentor memory state (ensure_tutor_memory).
reset_store( 'http://localhost:8900', 'http://localhost:8900' );
$GLOBALS['users'][82] = new WP_User( 82, 'real-student', 'student@elsewhere.test', 'Real Student', WPCPM_Roles::ROLE_STUDENT );
$GLOBALS['users'][84] = new WP_User( 84, 'mentor.example', 'mentor.example@example.org', 'Mentor Example', WPCPM_Roles::ROLE_MENTOR );
$GLOBALS['meta'][82][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000005';
$GLOBALS['meta'][84][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000006';
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'not-a-record';
$real_profile = array( 'mastered' => array( 'Kept real item' ), 'shaky' => array(), 'preferences' => array(), 'blockers' => array(), 'forgotten' => array() );
$GLOBALS['tutor_profiles'][82] = $real_profile;

$tm_refusals = array();
$tm_refusals['non-example student'] = false !== strpos( run_states( array( 'ensure_tutor_memory' => true, 'student' => 82 ) ), 'refusing:' );
$tm_refusals['non-student role']    = false !== strpos( run_states( array( 'ensure_tutor_memory' => true, 'student' => 84 ) ), 'refusing:' );
$tm_refusals['invalid record']      = false !== strpos( run_states( array( 'ensure_tutor_memory' => true, 'student' => 42 ) ), 'refusing:' );
$GLOBALS['meta'][42][ WPCPM_Students_Sync::META_RECORD_ID ] = 'recEXA00000000003';
ck( 'ensure_tutor_memory refuses non-example student, non-student role or invalid record and writes nothing', array(
	$tm_refusals,
	$GLOBALS['writes'],
), array(
	array(
		'non-example student' => true,
		'non-student role'    => true,
		'invalid record'      => true,
	),
	0,
) );

$out_tm   = run_states( array( 'ensure_tutor_memory' => true, 'student' => 42 ) );
$lines_tm = array_values( array_filter( explode( "\n", trim( $out_tm ) ), static function ( $l ) { return '' !== $l; } ) );
$json_tm  = json_decode( (string) end( $lines_tm ), true );
$prof_42  = WPCPM_Tutor_Memory::get_profile( 42 );
$sum_42   = WPCPM_Tutor_Memory::latest_summary( 42 );
ck( 'ensure_tutor_memory stores two profile items and a summary for the invented student while leaving a non-invented student untouched', array(
	isset( $json_tm['ensure_tutor_memory'] ) ? (int) $json_tm['ensure_tutor_memory'] : 0,
	isset( $json_tm['changed'] ) ? (int) $json_tm['changed'] : -1,
	count( $prof_42['mastered'] ),
	is_array( $sum_42 ) && '' !== $sum_42['body'],
	WPCPM_Tutor_Memory::get_profile( 82 ),
), array( 42, 1, 2, true, $real_profile ) );

$writes_tm = $GLOBALS['writes'];
$out_tm2   = run_states( array( 'ensure_tutor_memory' => true, 'student' => 42 ) );
$lines_tm2 = array_values( array_filter( explode( "\n", trim( $out_tm2 ) ), static function ( $l ) { return '' !== $l; } ) );
$json_tm2  = json_decode( (string) end( $lines_tm2 ), true );
ck( 'ensure_tutor_memory is a no-op on a second run once the fixture memory is stored', array(
	isset( $json_tm2['changed'] ) ? (int) $json_tm2['changed'] : -1,
	$GLOBALS['writes'],
), array( 0, $writes_tm ) );

echo $fail ? "\n{$fail} of {$ran} checks failed\n" : "\nall passed ({$ran} checks)\n";
exit( $fail ? 1 : 0 );
