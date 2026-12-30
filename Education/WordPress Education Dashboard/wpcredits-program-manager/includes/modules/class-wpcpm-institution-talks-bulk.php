<?php
/**
 * Partnerships: one change to several schools, reviewed before it is saved and undone for 30 days.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives several schools and leads one Administrator, one follow-up date, or both.
 *
 * - **A draft first.** The schools chosen are read and kept with what each has now, so the review page shows it and
 *   nothing is saved before the press. An account has one draft, and a press takes it, so a second press finds none.
 * - **A press works for `SECONDS`.** The schools it did not reach are kept as a new draft, to press again, and the page it
 *   was made on, still open in another tab, does nothing more. An Undo stops the same way and is pressed again.
 * - **Every save is the card's own** (`WPCPM_Institution_Talks::save()`): its locks, its checks, each school's History,
 *   and its refusal of a school somebody changed since the draft. Nobody is emailed (the owner, 29 December 2026).
 * - **Each change is kept as one private post** with the old and the new values, listed for 30 days, however many there
 *   are, and undone once within them. The daily run deletes it after that; the schools' own History keeps its lines.
 */
final class WPCPM_Institution_Talks_Bulk {

	/** The private post type of the changes made. */
	const POST_TYPE = 'wpcpm_bulk_change';

	/** Its one status. */
	const POST_STATUS = 'private';

	/**
	 * The change: `to` (the values chosen), `by` (the account that made it: a post's author changes when that account is
	 * deleted) and `rows`, the schools it changed, each written once its own save is done (key => `name`, `from`, `to`,
	 * and, once an undo has dealt with it, `settled`: `back`, or `left` as it was).
	 */
	const META_CHANGE = '_wpcpm_bulk_change';

	/** The undo, once made: `by`, `at` and `count`. */
	const META_UNDONE = '_wpcpm_bulk_undone';

	/** The account's draft, in its meta. */
	const META_DRAFT = '_wpcpm_talks_bulk_draft';

	/**
	 * The most schools one change holds: more than the site has in all, and half of the 1,000 fields PHP reads from one form,
	 * a ticked box being one. Its Undo is then some 125 KB in one post's meta.
	 */
	const MAX = 500;

	/** How many seconds one press works before it leaves the rest for another. */
	const SECONDS = 20;

	/** How many days a change is listed and can be undone. */
	const DAYS = 30;

	/** How many changes a page of the list draws. */
	const SHOWN = 20;

	/** The fields of the card a change can hold. */
	const FIELDS = array( 'assigned', 'follow_up' );

	/** The lock of one change, over its post ID: its save and its undo wait for each other. */
	const LOCK = 'talks_bulk_undo_';

	/** The lock of an account's draft, over the account's ID: it is replaced or taken, never both at once. */
	const LOCK_DRAFT = 'talks_bulk_draft_';

	/**
	 * Hooks: the post type, and the daily run that forgets old changes, on Partnerships' own daily event.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( WPCPM_Institution_Talks_Weekly::CRON_DAILY, array( __CLASS__, 'forget_old' ) );
	}

	/**
	 * Register the post type: invisible everywhere and never exported.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array( 'name' => __( 'Changes to several schools', 'wpcredits-program-manager' ) ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'delete_with_user'    => false,
				'supports'            => array( 'title' ),
				'capability_type'     => array( 'wpcpm_bulk_change', 'wpcpm_bulk_changes' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/*
	 * The draft
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep what an Administrator is about to change, to be read before it is saved.
	 *
	 * @param string[] $keys  The schools chosen, record IDs and lead keys, in the list's order. Those the site keeps are
	 *                        taken, each once; a closed lead, which the lists leave out, is none of them. More than `MAX`
	 *                        are refused: a change that left some out by itself would look done.
	 * @param array    $to    `assigned` (an account ID, '0' for nobody, '' to keep) and `follow_up` (`Y-m-d`, '' to keep).
	 * @param int      $actor Who asks.
	 * @return array|WP_Error `id`, `to` (only what was chosen) and `rows` (key => `name`, `from`, `same` (it has the values
	 *                        already) and `drawn`); or the refusal, an earlier draft left as it was. The draft a press
	 *                        leaves of what it had no time for has `rest` too.
	 */
	public static function draft( array $keys, array $to, $actor ) {
		$chosen = self::chosen( $to );

		if ( is_wp_error( $chosen ) ) {
			return $chosen;
		}

		$all  = WPCPM_Institution_Talks::all_facts();
		$held = array();

		foreach ( $keys as $key ) {
			$key = is_scalar( $key ) ? trim( (string) $key ) : '';

			if ( isset( $all[ $key ] ) && empty( $all[ $key ]['closed'] ) ) {
				$held[ $key ] = $all[ $key ];
			}
		}

		if ( array() === $held ) {
			return new WP_Error( 'wpcpm_bulk_none', __( 'Select at least one school.', 'wpcredits-program-manager' ) );
		}

		// How many were selected is not said: of a form with more fields than PHP reads, the last ones never arrive.
		if ( count( $held ) > self::MAX ) {
			/* translators: %s: the most schools one change takes. */
			return new WP_Error( 'wpcpm_bulk_many', sprintf( __( 'You selected more than %s schools, the most one change takes. Select fewer, for example one country at a time.', 'wpcredits-program-manager' ), number_format_i18n( self::MAX ) ) );
		}

		if ( array() === $chosen ) {
			return new WP_Error( 'wpcpm_bulk_nothing', __( 'Choose a new Administrator, a new follow-up date, or both.', 'wpcredits-program-manager' ) );
		}

		$rows = array();

		foreach ( $held as $key => $facts ) {
			$from         = self::values( $facts, array_keys( $chosen ) );
			$rows[ $key ] = array(
				'name'  => '' !== (string) $facts['name'] ? (string) $facts['name'] : (string) $key,
				'from'  => $from,
				'same'  => $from === $chosen,
				'drawn' => WPCPM_Institution_Talks::drawn_for( $facts ),
			);
		}

		$draft = array(
			'id'   => wp_generate_password( 20, false ),
			'to'   => $chosen,
			'rows' => $rows,
		);

		$lock  = WPCPM_Institution_Request::LOCK_PREFIX . self::LOCK_DRAFT . (int) $actor;
		$token = WPCPM_Lock::take( $lock, MINUTE_IN_SECONDS );

		if ( '' === $token ) {
			return self::busy();
		}

		update_user_meta( (int) $actor, self::META_DRAFT, wp_slash( $draft ) );
		WPCPM_Lock::release( $lock, $token );

		return $draft;
	}

	/**
	 * An account's draft.
	 *
	 * @param string $id    The draft's id, as the review page's address names it.
	 * @param int    $actor The account.
	 * @return array|null `draft()`'s; null for another's, a used one, or none.
	 */
	public static function drafted( $id, $actor ) {
		$draft = get_user_meta( (int) $actor, self::META_DRAFT, true );

		return is_array( $draft ) && isset( $draft['id'], $draft['to'], $draft['rows'] ) && is_string( $id ) && '' !== $id && hash_equals( (string) $draft['id'], $id ) ? $draft : null;
	}

	/**
	 * The refusal of a draft that was saved already or is not there.
	 *
	 * @return WP_Error
	 */
	public static function gone() {
		return new WP_Error( 'wpcpm_bulk_gone', __( 'This change was saved already, or is not there any more. Select the schools again.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a press made while another on the same change, or the same draft, runs.
	 *
	 * @return WP_Error
	 */
	private static function busy() {
		return new WP_Error( 'wpcpm_bulk_busy', __( 'This change is being saved or undone at this moment. Try again in a minute.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Take an account's draft, so that of two presses one finds it gone: read again under its lock, then deleted.
	 *
	 * @param string $id    The draft's id.
	 * @param int    $actor The account.
	 * @return array|WP_Error `draft()`'s; or the refusal.
	 */
	private static function take( $id, $actor ) {
		$lock  = WPCPM_Institution_Request::LOCK_PREFIX . self::LOCK_DRAFT . (int) $actor;
		$token = WPCPM_Lock::take( $lock, MINUTE_IN_SECONDS );

		if ( '' === $token ) {
			return self::busy();
		}

		wp_cache_delete( (int) $actor, 'user_meta' );
		$draft = self::drafted( $id, $actor );
		$taken = null !== $draft && delete_user_meta( (int) $actor, self::META_DRAFT );
		WPCPM_Lock::release( $lock, $token );

		return $taken ? $draft : self::gone();
	}

	/**
	 * The values chosen, checked.
	 *
	 * @param array $to `draft()`'s.
	 * @return array|WP_Error Field => value, only what is not left as it is; or the refusal.
	 */
	private static function chosen( array $to ) {
		$out  = array();
		$whom = isset( $to['assigned'] ) && is_scalar( $to['assigned'] ) ? trim( (string) $to['assigned'] ) : '';
		$day  = isset( $to['follow_up'] ) && is_scalar( $to['follow_up'] ) ? trim( (string) $to['follow_up'] ) : '';

		if ( '' !== $whom ) {
			if ( ! ctype_digit( $whom ) || ! self::can_hold( (int) $whom ) ) {
				return self::no_administrator();
			}

			$out['assigned'] = (int) $whom;
		}

		if ( '' !== $day ) {
			if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return new WP_Error( 'wpcpm_bulk_date', __( 'Follow up on must be a date.', 'wpcredits-program-manager' ) );
			}

			$out['follow_up'] = $day;
		}

		return $out;
	}

	/**
	 * Whether schools can be assigned to an account: an Administrator, or 0 for nobody.
	 *
	 * @param int $account The account.
	 * @return bool
	 */
	private static function can_hold( $account ) {
		return 0 === $account || user_can( $account, WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * The refusal of an account that is no Administrator.
	 *
	 * @return WP_Error
	 */
	private static function no_administrator() {
		return new WP_Error( 'wpcpm_bulk_assigned', __( 'Only an Administrator can be assigned a school.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What a school has now in some fields.
	 *
	 * @param array    $facts  `WPCPM_Institution_Talks::facts()`.
	 * @param string[] $fields Some of `FIELDS`.
	 * @return array Field => value: `assigned` an int, `follow_up` text.
	 */
	private static function values( array $facts, array $fields ) {
		$out = array();

		foreach ( $fields as $field ) {
			$out[ $field ] = 'assigned' === $field ? (int) $facts['assigned'] : (string) $facts['follow_up'];
		}

		return $out;
	}

	/*
	 * The press
	 * --------------------------------------------------------------------
	 */

	/**
	 * Save a draft: each school through the card's own save, nobody emailed.
	 *
	 * The change is kept before the first save, and each school is written in it once its own save is done, so a request
	 * that is cut off leaves an Undo behind for the schools it changed and for no other. Its lock is held to the end: an
	 * undo pressed meanwhile waits.
	 *
	 * @param string $id      The draft's id.
	 * @param int    $actor   Who presses.
	 * @param float  $seconds How long to work; one school is saved whatever the time.
	 * @return array|WP_Error `post` (the change's post ID, 0 when nothing changed), `changed` and `same` (keys), `skipped`
	 *                        (key => `changed`, `gone` or `busy`), `refused` (key => why), `names` (key => name), `to_do`
	 *                        (how many the time was too short for), `next` (the id of their draft, or '') and `later`
	 *                        (whether this was such a draft); or the refusal, nothing saved.
	 */
	public static function apply( $id, $actor, $seconds = self::SECONDS ) {
		$actor = (int) $actor;
		$draft = self::take( $id, $actor );

		if ( is_wp_error( $draft ) ) {
			return $draft;
		}

		if ( isset( $draft['to']['assigned'] ) && ! self::can_hold( (int) $draft['to']['assigned'] ) ) {
			return self::no_administrator();
		}

		$out  = array(
			'post'    => 0,
			'changed' => array(),
			'same'    => array(),
			'skipped' => array(),
			'refused' => array(),
			'names'   => wp_list_pluck( $draft['rows'], 'name' ),
			'to_do'   => 0,
			'next'    => '',
			'later'   => ! empty( $draft['rest'] ),
		);
		$rest = array();
		$rows = array();

		foreach ( $draft['rows'] as $key => $row ) {
			if ( ! empty( $row['same'] ) ) {
				$out['same'][] = $key;
				continue;
			}

			$rows[ $key ] = array(
				'name' => $row['name'],
				'from' => array_diff_assoc( $row['from'], $draft['to'] ),
				'to'   => array_diff_assoc( $draft['to'], $row['from'] ),
			);
		}

		if ( array() === $rows ) {
			return $out;
		}

		$change = array(
			'to'   => $draft['to'],
			'by'   => $actor,
			'rows' => array(),
		);

		$out['post'] = self::keep( $change );

		if ( $out['post'] < 1 ) {
			return new WP_Error( 'wpcpm_bulk_not_kept', __( 'The change could not be saved on the site, so nothing was changed. Try again in a while.', 'wpcredits-program-manager' ) );
		}

		$lock  = WPCPM_Institution_Request::LOCK_PREFIX . self::LOCK . $out['post'];
		$token = WPCPM_Lock::take( $lock, 10 * MINUTE_IN_SECONDS );

		// Without it an Undo could run between two schools: nothing is saved, and the draft is there to press again.
		if ( '' === $token ) {
			wp_delete_post( $out['post'], true );
			update_user_meta( $actor, self::META_DRAFT, wp_slash( $draft ) );

			return self::busy();
		}

		try {
			$rest = self::save_each( $rows, $draft['rows'], $change, $actor, microtime( true ) + $seconds, $out );
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		if ( array() === $out['changed'] ) {
			wp_delete_post( $out['post'], true );
			$out['post'] = 0;
		}

		if ( array() !== $rest ) {
			$out['to_do'] = count( $rest );
			$out['next']  = self::leave( array_intersect_key( $draft['rows'], $rest ), $draft['to'], $actor );
		}

		return $out;
	}

	/**
	 * Keep the schools a press had no time for as a draft of their own. Its id is a new one, so the page the press was made
	 * on, open in another tab, finds nothing to save.
	 *
	 * @param array[] $rows  The draft's rows for them.
	 * @param array   $to    The values chosen.
	 * @param int     $actor Whose draft it is.
	 * @return string The new draft's id.
	 */
	private static function leave( array $rows, array $to, $actor ) {
		$draft = array(
			'id'   => wp_generate_password( 20, false ),
			'to'   => $to,
			'rows' => $rows,
			'rest' => true,
		);
		$lock  = WPCPM_Institution_Request::LOCK_PREFIX . self::LOCK_DRAFT . (int) $actor;
		$token = WPCPM_Lock::take( $lock, MINUTE_IN_SECONDS );

		// Written with the lock held elsewhere too: a school left out without a word would be worse than a draft replaced.
		update_user_meta( (int) $actor, self::META_DRAFT, wp_slash( $draft ) );

		if ( '' !== $token ) {
			WPCPM_Lock::release( $lock, $token );
		}

		return $draft['id'];
	}

	/**
	 * Save a change's schools one by one, and write each in the change once its save is done.
	 *
	 * @param array[] $rows   The schools to change: key => `name`, `from` and `to`.
	 * @param array[] $drawn  The draft's rows, for what each school had when the change was reviewed.
	 * @param array   $change The change as kept: `to`, `by` and `rows`.
	 * @param int     $actor  Who presses.
	 * @param float   $until  When to stop, a Unix time with its fraction.
	 * @param array   $out    `apply()`'s answer, added to.
	 * @return array[] The schools the time was too short for, of `$rows`.
	 */
	private static function save_each( array $rows, array $drawn, array $change, $actor, $until, array &$out ) {
		$lost = array();
		$left = $rows;

		foreach ( $rows as $key => $row ) {
			if ( count( $left ) < count( $rows ) && microtime( true ) >= $until ) {
				break;
			}

			unset( $left[ $key ] );

			$saved = WPCPM_Institution_Talks::save( $key, array_map( 'strval', $row['to'] ) + array( 'drawn' => $drawn[ $key ]['drawn'] ), $actor, false );

			if ( is_wp_error( $saved ) ) {
				$why = self::skipped( $saved );

				if ( '' !== $why ) {
					$out['skipped'][ $key ] = $why;
				} else {
					$out['refused'][ $key ] = self::why( $saved );
				}

				continue;
			}

			$done = array_flip( $saved['changed'] );

			if ( array() === $done ) {
				$out['same'][] = $key;
				continue;
			}

			$out['changed'][]       = $key;
			$change['rows'][ $key ] = array(
				'name' => $row['name'],
				'from' => array_intersect_key( $row['from'], $done ),
				'to'   => array_intersect_key( $row['to'], $done ),
			);

			// Each write holds every school so far, so one that works makes good those before it.
			$lost = self::write( $out['post'], $change ) ? array() : array_merge( $lost, array( $key ) );

			// One field of two could not be kept: the school is changed, and why the rest is not is said.
			if ( count( $done ) < count( $row['to'] ) && array() !== $saved['said'] ) {
				$out['refused'][ $key ] = implode( ' ', $saved['said'] );
			}
		}

		if ( array() !== $lost && ! self::write( $out['post'], $change ) ) {
			$out['refused'] = array_fill_keys( $lost, __( 'It was changed, but the site could not keep it for Undo. To take the change back, open the school.', 'wpcredits-program-manager' ) ) + $out['refused'];
		}

		return $left;
	}

	/**
	 * Why a school was skipped, in one word; '' for a refusal that says why itself.
	 *
	 * @param WP_Error $refusal `WPCPM_Institution_Talks::save()`'s.
	 * @return string
	 */
	private static function skipped( WP_Error $refusal ) {
		$words = array(
			'wpcpm_talks_changed' => 'changed',
			'wpcpm_talks_gone'    => 'gone',
			'wpcpm_lead_gone'     => 'gone',
			'wpcpm_talks_busy'    => 'busy',
		);

		return isset( $words[ $refusal->get_error_code() ] ) ? $words[ $refusal->get_error_code() ] : '';
	}

	/**
	 * A refusal's words: those of the fields refused, else its own.
	 *
	 * @param WP_Error $refusal `WPCPM_Institution_Talks::save()`'s.
	 * @return string
	 */
	private static function why( WP_Error $refusal ) {
		$data = $refusal->get_error_data();

		return is_array( $data ) && ! empty( $data['problems'] ) ? implode( ' ', (array) $data['problems'] ) : $refusal->get_error_message();
	}

	/*
	 * The changes made
	 * --------------------------------------------------------------------
	 */

	/**
	 * Keep one change.
	 *
	 * @param array $change `META_CHANGE`'s.
	 * @return int The post's ID; 0 when it could not be kept.
	 */
	private static function keep( array $change ) {
		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => self::POST_STATUS,
				'post_author' => (int) $change['by'],
				'post_title'  => 'bulk change',
			)
		);

		if ( ! is_numeric( $post_id ) || (int) $post_id < 1 ) {
			return 0;
		}

		if ( ! self::write( (int) $post_id, $change ) ) {
			wp_delete_post( (int) $post_id, true );

			return 0;
		}

		return (int) $post_id;
	}

	/**
	 * Write a change's values.
	 *
	 * @param int   $post_id The post.
	 * @param array $change  `META_CHANGE`'s.
	 * @return bool
	 */
	private static function write( $post_id, array $change ) {
		return false !== update_post_meta( $post_id, self::META_CHANGE, wp_slash( $change ) );
	}

	/**
	 * How many changes the last 30 days hold.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::ids( array( 'numberposts' => -1 ) ) );
	}

	/**
	 * A page of the changes of the last 30 days, newest first.
	 *
	 * @param int $page The page, from 1.
	 * @return array[] Each `one()`.
	 */
	public static function changes( $page = 1 ) {
		$ids = self::ids(
			array(
				'numberposts' => self::SHOWN,
				'offset'      => ( max( 1, (int) $page ) - 1 ) * self::SHOWN,
			)
		);

		return array_values( array_filter( array_map( array( __CLASS__, 'one' ), $ids ) ) );
	}

	/**
	 * The posts of the changes the last 30 days hold, or of those older.
	 *
	 * @param array $args  `get_posts()` arguments over these.
	 * @param bool  $older Whether to list the older ones instead.
	 * @return int[]
	 */
	private static function ids( array $args, $older = false ) {
		$span = array(
			'column'    => 'post_date_gmt',
			'inclusive' => ! $older,
		);

		// In parts, which are read as they stand: a moment in words is read in the site's time zone, where the hour a clock
		// change skips does not exist and would be moved on by one.
		$span[ $older ? 'before' : 'after' ] = array_combine( array( 'year', 'month', 'day', 'hour', 'minute', 'second' ), array_map( 'intval', explode( ' ', gmdate( 'Y n j G i s', time() - self::DAYS * DAY_IN_SECONDS ) ) ) );

		return array_map(
			'intval',
			(array) get_posts(
				array_merge(
					array(
						'post_type'        => self::POST_TYPE,
						'post_status'      => self::POST_STATUS,
						'fields'           => 'ids',
						'orderby'          => array(
							'date' => 'DESC',
							'ID'   => 'DESC',
						),
						'date_query'       => array( $span ),
						'suppress_filters' => false,
					),
					$args
				)
			)
		);
	}

	/**
	 * One change, as the list draws it.
	 *
	 * @param int $post_id The post.
	 * @return array|null `id`, `by` (an account), `at` (Unix time), `to`, `count` (schools), `rows` and `undone` (null, or
	 *                    `by`, `at` and `count`); null for a post that is none.
	 */
	public static function one( $post_id ) {
		$post   = (int) $post_id > 0 ? get_post( (int) $post_id ) : null;
		$change = $post instanceof WP_Post && self::POST_TYPE === $post->post_type ? get_post_meta( $post->ID, self::META_CHANGE, true ) : null;

		if ( ! is_array( $change ) || ! isset( $change['to'], $change['by'] ) || empty( $change['rows'] ) ) {
			return null;
		}

		$undone = get_post_meta( $post->ID, self::META_UNDONE, true );

		return array(
			'id'     => (int) $post->ID,
			'by'     => (int) $change['by'],
			'at'     => (int) strtotime( $post->post_date_gmt . ' UTC' ),
			'to'     => $change['to'],
			'count'  => count( $change['rows'] ),
			'rows'   => $change['rows'],
			'undone' => is_array( $undone ) ? $undone : null,
		);
	}

	/*
	 * Undo
	 * --------------------------------------------------------------------
	 */

	/**
	 * Put back what a change replaced: each field of each school that still has the value the change gave it. What
	 * somebody changed since stays, and the school is named when nothing of it could go back. A school somebody is saving
	 * at that moment waits, and so do the ones the time was too short for: the change can be undone again, and what is done
	 * is not done twice.
	 *
	 * @param int   $post_id The change's post.
	 * @param int   $actor   Who undoes it.
	 * @param float $seconds How long to work; one school is put back whatever the time.
	 * @return array|WP_Error `undone`, `left` and `busy` (keys), `refused` (key => why), `names` (key => name) and `to_do`
	 *                        (how many the time was too short for); or the refusal.
	 */
	public static function undo( $post_id, $actor, $seconds = self::SECONDS ) {
		$change = self::one( $post_id );

		if ( null === $change || $change['at'] < time() - self::DAYS * DAY_IN_SECONDS ) {
			return new WP_Error( 'wpcpm_bulk_old', __( 'This change is not in the list any more, so it cannot be undone here.', 'wpcredits-program-manager' ) );
		}

		$lock  = WPCPM_Institution_Request::LOCK_PREFIX . self::LOCK . $change['id'];
		$token = WPCPM_Lock::take( $lock, 10 * MINUTE_IN_SECONDS );

		if ( '' === $token ) {
			return self::busy();
		}

		// As it is under the lock: another request may have saved more of it, or undone it, since it was read.
		wp_cache_delete( $change['id'], 'post_meta' );
		$change = self::one( $change['id'] );

		if ( null === $change || null !== $change['undone'] ) {
			WPCPM_Lock::release( $lock, $token );

			return new WP_Error( 'wpcpm_bulk_undone', __( 'This change was undone already.', 'wpcredits-program-manager' ) );
		}

		$out   = array(
			'undone'  => array(),
			'left'    => array(),
			'busy'    => array(),
			'refused' => array(),
			'names'   => wp_list_pluck( $change['rows'], 'name' ),
			'to_do'   => 0,
		);
		$until = microtime( true ) + $seconds;
		$tried = 0;

		try {
			foreach ( $change['rows'] as $key => $row ) {
				if ( isset( $row['settled'] ) ) {
					continue;
				}

				if ( $tried > 0 && microtime( true ) >= $until ) {
					++$out['to_do'];
					continue;
				}

				++$tried;
				self::put_back( (string) $key, $row, (int) $actor, $out );

				if ( in_array( $key, $out['busy'], true ) ) {
					continue;
				}

				$change['rows'][ $key ]['settled'] = in_array( $key, $out['undone'], true ) ? 'back' : 'left';

				self::write(
					$change['id'],
					array(
						'to'   => $change['to'],
						'by'   => $change['by'],
						'rows' => $change['rows'],
					)
				);
			}

			if ( array() === $out['busy'] && 0 === $out['to_do'] ) {
				update_post_meta(
					$change['id'],
					self::META_UNDONE,
					array(
						'by'    => (int) $actor,
						'at'    => time(),
						'count' => count( array_keys( wp_list_pluck( $change['rows'], 'settled' ), 'back', true ) ),
					)
				);
			}
		} finally {
			WPCPM_Lock::release( $lock, $token );
		}

		return $out;
	}

	/**
	 * Put one school's old values back, where it still has the new ones; without the ones the card refuses, when there
	 * are others. One that has an old value back already, as after an undo cut off, counts as put back.
	 *
	 * @param string $key   The school.
	 * @param array  $row   The change's row: `from` and `to`.
	 * @param int    $actor Who undoes it.
	 * @param array  $out   `undo()`'s answer, added to.
	 */
	private static function put_back( $key, array $row, $actor, array &$out ) {
		$facts = WPCPM_Institution_Talks::facts( $key );
		$now   = null === $facts ? array() : self::values( $facts, array_keys( $row['to'] ) );
		$back  = array_intersect_key( $row['from'], array_intersect_assoc( $now, $row['to'] ) );

		if ( array() === $back ) {
			$out[ array() === array_intersect_assoc( $now, $row['from'] ) ? 'left' : 'undone' ][] = $key;

			return;
		}

		$drawn = array( 'drawn' => WPCPM_Institution_Talks::drawn_for( $facts ) );
		$saved = WPCPM_Institution_Talks::save( $key, array_map( 'strval', $back ) + $drawn, $actor, false );

		if ( is_wp_error( $saved ) && 'wpcpm_talks_fields' === $saved->get_error_code() ) {
			$problems = (array) ( $saved->get_error_data()['problems'] ?? array() );

			$out['refused'][ $key ] = self::why( $saved );

			$back = array_diff_key( $back, $problems );

			if ( array() === $back ) {
				return;
			}

			$saved = WPCPM_Institution_Talks::save( $key, array_map( 'strval', $back ) + $drawn, $actor, false );
		}

		if ( ! is_wp_error( $saved ) ) {
			$out['undone'][] = $key;
		} elseif ( 'busy' === self::skipped( $saved ) ) {
			$out['busy'][] = $key;
		} elseif ( '' !== self::skipped( $saved ) ) {
			$out['left'][] = $key;
		} else {
			$out['refused'][ $key ] = self::why( $saved );
		}
	}

	/*
	 * What is old
	 * --------------------------------------------------------------------
	 */

	/**
	 * Delete the changes older than 30 days, 100 a run. The schools' own History keeps its lines.
	 */
	public static function forget_old() {
		foreach ( self::ids( array( 'numberposts' => 100 ), true ) as $post_id ) {
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Delete every change, in any status, with its meta. Uninstall only.
	 *
	 * @return int How many were deleted.
	 */
	public static function delete_all() {
		$deleted = 0;

		foreach ( (array) get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( self::POST_STATUS, 'trash' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		) as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}
}
