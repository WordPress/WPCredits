<?php
/**
 * Students module - the student registration, as the site keeps it (1.123.54).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One private post per registration a student sent on the site: the answers, what was agreed to,
 * where the registration stands and what became of it (design of 5 November 2026, section 6).
 *
 * The record holds a stranger's answers and is reached only through the Students screen, which asks
 * the capability first; no generic screen, no REST route and no query variable reaches it. It is
 * modeled on the mentor application's record: the answers are site fields keyed by the form's
 * question keys, written as a slashed copy so a typed backslash survives core's unslashing.
 *
 * **The states.** `waiting` (kept on the site, to be written to Airtable: the form could not reach
 * it, or the process has not come to it yet), `written` (the Students row exists, or, once the site
 * keeps the students' record, the enrollment the registration made), `account` (an
 * account on the site had the address), `already` (the address is held by an earlier registration or
 * a row; an entry under an earlier registration keeps no answers once its filing is done, but one the
 * way back put back keeps them, and so may one whose filing was cut short after its state; one a
 * Students row answered keeps them), `failed` (still unwritten after the wait), `spam` (caught by the
 * guard) and `unconfirmed` (sent while the site keeps the students' record, or while it is frozen for the
 * move, its address not confirmed yet). Only `waiting` and `written` hold an address: the site keeps at most
 * one of either per address (`held_for()`), a newer waiting one yielding to an older.
 * Complete answers awaiting the address lock stay `publishing`; only publication under that lock makes them
 * unconfirmed and selectable by a link. The lock holder can publish them, or the next hourly run does so.
 *
 * **An unconfirmed registration is nobody's.** It holds no address, makes nothing and is counted by nothing
 * that reads the six other states; the one email it is owed is the link that confirms its address
 * (`META_CONFIRM` keeps the link's hash, never the link). Following the link (`confirm()`) makes it a
 * registration that waits, dated then, which the process takes as any other.
 *
 * **The outcome** is one array, replaced as it changes, never a history: the Students row written
 * (`record`), the rows an address matched (`records`), the account found (`user`), the names left
 * out of the row (`left_out`), the last error, the tries and when the last was made, when a create
 * was sent whose answer has not come back (`create_sent`, Ruling 9: set just before the create goes,
 * cleared when Airtable answers), what became of the email (`mail`), and, in site mode, the key of a
 * try at the enrollment (`enrollment_try`: kept just before the insert, so a try that died after it
 * finds its own) and the key of the enrollment made (`enrollment`, written only once it is made).
 *
 * **Retention** (`purge()`): spam after the spam days, every other settled registration after the
 * rejected days, each counted from when it settled; a registration still waiting is never removed.
 * A setting of 0 keeps that kind for ever. While an address is confirmed, an unconfirmed registration
 * is deleted `UNCONFIRMED_KEEP_DAYS` after it ends (`ends_at()`), whatever the settings say.
 *
 * Nothing here sends anything or draws anything: the form, the process and the Registrations tab
 * read and write through this class.
 */
final class WPCPM_Student_Registration {

	/**
	 * The post type. Thirteen characters: `register_post_type()` refuses a name longer than twenty,
	 * and bin/test-roles.php measures every post type the plugin declares.
	 */
	const POST_TYPE = 'wpcpm_stu_reg';

	const STATE_WAITING = 'waiting';
	const STATE_WRITTEN = 'written';
	const STATE_ACCOUNT = 'account';
	const STATE_ALREADY = 'already';
	const STATE_FAILED  = 'failed';
	const STATE_SPAM    = 'spam';

	/**
	 * Sent while the site keeps the students' record or while it is frozen for the move
	 * (`WPCPM_Student_Registration_Process::confirms()`), its address not confirmed yet: nobody's registration.
	 */
	const STATE_UNCONFIRMED = 'unconfirmed';

	/** Complete answers awaiting publication under the address lock; no link can select them yet. */
	const STATE_PUBLISHING = 'publishing';

	/** Autoloaded marker: unconfirmed registrations may remain after confirmation is turned off. */
	const OPT_UNCONFIRMED = 'wpcpm_sreg_unconfirmed';

	/**
	 * Post meta: the cleaned answers, keyed by the form's question keys. Deleted last when an `already`
	 * entry is filed under an earlier registration, but for one the way back put back; a filing cut short
	 * after its state keeps them.
	 */
	const META_FIELDS = '_wpcpm_sreg_fields';

	/** Post meta: one of the `STATE_*` values. */
	const META_STATE = '_wpcpm_sreg_state';

	/** Post meta: `wp_hash()` of the lowercased address, for the one-per-address rule and the lock. */
	const META_EMAIL = '_wpcpm_sreg_email';

	/** Post meta: the consent evidence, as `WPCPM_Form_Guard::consent_evidence()` records it. */
	const META_CONSENT = '_wpcpm_sreg_consent';

	/** Post meta: what the form's checks raised, a list of slugs. */
	const META_SIGNALS = '_wpcpm_sreg_signals';

	/**
	 * Post meta: what became of the registration, one array (`outcome_of()`): `record`, `records`,
	 * `user`, `left_out`, `error`, `tries`, `tried_at`, `create_sent` and `mail`.
	 */
	const META_OUTCOME = '_wpcpm_sreg_outcome';

	/** Post meta: when the 72 hours run from, a Unix time. */
	const META_QUEUED = '_wpcpm_sreg_queued';

	/** Post meta: when the registration left `waiting`, a Unix time; absent while it waits. */
	const META_SETTLED = '_wpcpm_sreg_settled';

	/**
	 * Post meta: the ID of the registration that holds the address, written on a filing under it before its
	 * state. Read on an `already` entry; one cut short before its state, then decided another way, may keep it.
	 */
	const META_FIRST = '_wpcpm_sreg_first';

	/**
	 * The option name an address's lock is kept under, with the address's hash after it
	 * (`lock_name()`, through `WPCPM_Lock`); the process's run lock is under the same prefix. The
	 * uninstaller sweeps the prefix.
	 */
	const LOCK_PREFIX = 'wpcpm_sreg_lock_';

	/** How long a lock holds at most, in seconds, so one a request that died left runs out by itself. */
	const LOCK_TTL = 300;

	/** How many hours a registration is tried again before it shows as could not be written. */
	const WAIT_HOURS = 72;

	/**
	 * Post meta of an unconfirmed registration: its link, as `array( 'hash' => the sha256 of the token, 'sent' => when
	 * the link was made, 'expires' => when it stops working )`. The token itself is kept nowhere. A used link keeps
	 * `sent` and `expires` and loses its hash, so it works no more.
	 */
	const META_CONFIRM = '_wpcpm_sreg_confirm';

	/** How many hours a link that confirms an address works. */
	const CONFIRM_HOURS = 72;

	/** How many days an unconfirmed registration is kept after it ends (`ends_at()`). */
	const UNCONFIRMED_KEEP_DAYS = 7;

	/** How many unconfirmed registrations `purge()` reads at a time. */
	private const PURGE_BATCH = 25;

	/** How many batches one unconfirmed retention sweep reads at most. */
	private const PURGE_MAX_BATCHES = 10;

	/** How many pending forms one hourly run publishes at most, shared with locked selection. */
	const PUBLISH_BATCH = 25;

	/** How many address-lock attempts one hourly pending sweep makes at most. */
	const PUBLISH_LOCK_ATTEMPTS = 100;

	/** How many pending rows one hourly sweep or locked selection inspects at most. */
	private const PUBLISH_SCAN_MAX = 250;

	/**
	 * Post meta: when the form was sent, Unix, kept the first time the post is dated anew (a registration confirmed, or
	 * put back from spam while an address is confirmed), so the personal-data export says when it was sent.
	 */
	const META_SENT_ON = '_wpcpm_sreg_sent_on';

	/**
	 * Post meta: when the person confirmed the registration's address, Unix. Written by `confirm()` alone, on the
	 * registration it sends on, which may not be the one its link was made for, and kept for good: a retry or the way
	 * back clears the outcome, and neither unconfirms an address.
	 */
	const META_CONFIRMED = '_wpcpm_sreg_confirmed';

	/**
	 * Hooks: the post type.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Register the post type: invisible everywhere, since a row holds a person's name, address and
	 * free text, and the only way to one is the Students screen, which asks the capability first.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Student registrations', 'wpcredits-program-manager' ),
					'singular_name' => __( 'Student registration', 'wpcredits-program-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				// A capability type no role is granted, so no generic screen reaches a row.
				'capability_type'     => array( 'wpcpm_stu_reg', 'wpcpm_stu_regs' ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * The states, including complete forms still awaiting publication.
	 *
	 * @return string[]
	 */
	public static function states() {
		return array(
			self::STATE_WAITING,
			self::STATE_WRITTEN,
			self::STATE_ACCOUNT,
			self::STATE_ALREADY,
			self::STATE_FAILED,
			self::STATE_SPAM,
			self::STATE_UNCONFIRMED,
			self::STATE_PUBLISHING,
		);
	}

	/**
	 * Store one registration and answer with its ID, or 0 when WordPress refused the row.
	 *
	 * The answers and the consent are written as a slashed copy, as core unslashes what it is handed,
	 * so a backslash a student typed is kept. An `already` entry keeps no answers and no name in its
	 * title, only the hash of the address and the registration that holds it (design, section 6).
	 *
	 * An unconfirmed one is not settled: it never waited, and its address is confirmed or it ends by itself.
	 * When its address lock is busy, complete answers stay in `publishing` until a holder or the hourly run publishes them.
	 *
	 * @param array  $fields  The cleaned answers, keyed by question key.
	 * @param string $state   `waiting`, `spam`, `already` or `unconfirmed`; anything else is `waiting`.
	 * @param array  $signals What the checks raised.
	 * @param array  $consent The consent evidence.
	 * @param int    $first   For an `already` entry, the registration that holds the address.
	 * @return int
	 */
	public static function store( array $fields, $state, array $signals, array $consent, $first = 0 ) {
		$state = in_array( $state, array( self::STATE_SPAM, self::STATE_ALREADY, self::STATE_UNCONFIRMED ), true ) ? $state : self::STATE_WAITING;
		$name  = isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '';
		$email = isset( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		if ( self::STATE_ALREADY === $state ) {
			$name = '';
		}

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					// Nobody: the student has no account, and a row authored by the visitor's session
					// would read on every screen as though someone made it.
					'post_author' => 0,
					'post_title'  => '' !== $name ? $name : __( 'Registration with no name', 'wpcredits-program-manager' ),
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		$post_id = (int) $post_id;
		$now     = time();

		if ( self::STATE_ALREADY !== $state ) {
			update_post_meta( $post_id, self::META_FIELDS, wp_slash( $fields ) );
		} else {
			update_post_meta( $post_id, self::META_FIRST, (int) $first );
		}

		if ( self::STATE_UNCONFIRMED !== $state ) {
			update_post_meta( $post_id, self::META_STATE, $state );
		}

		update_post_meta( $post_id, self::META_CONSENT, wp_slash( $consent ) );
		update_post_meta( $post_id, self::META_SIGNALS, array_values( array_unique( array_map( 'strval', $signals ) ) ) );
		update_post_meta( $post_id, self::META_EMAIL, self::email_hash( $email ) );
		update_post_meta( $post_id, self::META_QUEUED, $now );

		if ( ! in_array( $state, array( self::STATE_WAITING, self::STATE_UNCONFIRMED ), true ) ) {
			update_post_meta( $post_id, self::META_SETTLED, $now );
		}

		// Publish only complete answers. A busy address leaves a durable, unselectable form for the hourly run.
		if ( self::STATE_UNCONFIRMED === $state ) {
			update_post_meta( $post_id, self::META_STATE, self::STATE_PUBLISHING );
			$busy = false;
			self::publish( $post_id, $now, $busy, false );
			update_option( self::OPT_UNCONFIRMED, true, true );
		}

		return $post_id;
	}

	/**
	 * Publish complete answers under their address lock. A busy address keeps them for the next run.
	 *
	 * @param int  $post_id      The pending registration.
	 * @param int  $now          Unix time for the send window check; 0 for now.
	 * @param bool $busy         Set true when the address lock could not be taken.
	 * @param bool $check_window Whether to refuse rows past their send window.
	 * @return bool Whether publication succeeded.
	 */
	public static function publish( $post_id, $now = 0, &$busy = false, $check_window = true ) {
		$busy = false;
		$post = self::registration( $post_id );

		if ( null === $post || self::STATE_PUBLISHING !== self::state_of( $post ) ) {
			return false;
		}

		$now = (int) $now > 0 ? (int) $now : time();

		if ( $check_window && $now > self::ends_at( $post ) ) {
			return false;
		}

		$fields  = self::fields_of( $post );
		$address = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
		$hash    = self::email_hash( $address );
		$lock    = self::lock_name( $address );
		$held    = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $held ) {
			$busy = true;

			return false;
		}

		try {
			return self::publish_locked( $post_id, $hash, $now, $check_window );
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}
	}

	/**
	 * Whether a freshly read pending row still belongs to the locked address hash and lies within its send window.
	 *
	 * @param WP_Post $post         The freshly read registration.
	 * @param string  $locked_hash  The address hash whose lock the caller holds.
	 * @param int     $now          Unix time.
	 * @param bool    $check_window Whether to require the row to be within its send window.
	 * @return bool
	 */
	private static function publishable_for_hash( WP_Post $post, $locked_hash, $now, $check_window = true ) {
		if ( self::STATE_PUBLISHING !== self::state_of( $post ) ) {
			return false;
		}

		$fields      = self::fields_of( $post );
		$address     = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
		$fields_hash = self::email_hash( $address );
		$stored_hash = self::email_of( $post );

		if ( $fields_hash !== (string) $locked_hash || $stored_hash !== (string) $locked_hash ) {
			return false;
		}

		if ( $check_window && (int) $now > self::ends_at( $post ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Finish publication while the caller holds this registration's address lock.
	 * Re-reads the row under the lock and verifies both its fresh answers and stored address match the locked hash.
	 *
	 * @param int    $post_id      The pending registration ID.
	 * @param string $locked_hash  The address hash whose lock the caller holds.
	 * @param int    $now          Unix time for the send window check; 0 for now.
	 * @param bool   $check_window Whether to refuse rows past their send window.
	 * @return bool Whether publication succeeded.
	 */
	private static function publish_locked( $post_id, $locked_hash, $now = 0, $check_window = true ) {
		$post_id = (int) $post_id;
		$now     = (int) $now > 0 ? (int) $now : time();

		self::forget_cached( $post_id );
		$post = self::registration( $post_id );

		if ( null === $post || ! self::publishable_for_hash( $post, $locked_hash, $now, $check_window ) ) {
			return false;
		}

		update_post_meta( (int) $post->ID, self::META_STATE, self::STATE_UNCONFIRMED );
		update_option( self::OPT_UNCONFIRMED, true, true );

		return true;
	}

	/**
	 * Select under the address lock, publishing complete forms that arrived during the selection read.
	 * The caller keeps that same lock through its send or confirmation. Publication shares the caller's
	 * remaining budget; if the bound stops the drain while eligible pending rows remain for this address,
	 * `$incomplete` is set true so the caller defers rather than acting on an older form.
	 *
	 * @param string   $hash       The locked address's hash.
	 * @param bool     $published  Whether publication selected a later registration.
	 * @param int|null $budget     Remaining publication slots for this run; defaults to `PUBLISH_BATCH`.
	 * @param bool     $incomplete Set true when the publication bound stopped before all eligible pending rows drained.
	 * @param int      $now        Unix time; 0 for now.
	 * @return WP_Post|null
	 */
	public static function sent_last_locked( $hash, &$published = false, &$budget = null, &$incomplete = false, $now = 0 ) {
		$published  = false;
		$incomplete = false;
		$hash       = (string) $hash;
		$now        = (int) $now > 0 ? (int) $now : time();
		$last       = self::sent_last( $hash );

		if ( '' === $hash ) {
			return $last;
		}

		$remaining = null === $budget ? self::PUBLISH_BATCH : max( 0, (int) $budget );
		$cutoff    = $now - self::CONFIRM_HOURS * HOUR_IN_SECONDS;
		$did       = false;
		$kept      = 0;
		$scanned   = 0;

		do {
			$pending = (array) get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'numberposts' => self::PUBLISH_BATCH,
					'offset'      => $kept,
					'orderby'     => array(
						'date' => 'ASC',
						'ID'   => 'ASC',
					),
					'date_query'  => array(
						array(
							'column'    => 'post_date_gmt',
							'after'     => array(
								'year'   => (int) gmdate( 'Y', $cutoff ),
								'month'  => (int) gmdate( 'n', $cutoff ),
								'day'    => (int) gmdate( 'j', $cutoff ),
								'hour'   => (int) gmdate( 'G', $cutoff ),
								'minute' => (int) gmdate( 'i', $cutoff ),
								'second' => (int) gmdate( 's', $cutoff ),
							),
							'inclusive' => true,
						),
					),
					'meta_query'  => array(
						array(
							'key'   => self::META_EMAIL,
							'value' => $hash,
						),
						array(
							'key'   => self::META_STATE,
							'value' => self::STATE_PUBLISHING,
						),
					),
				)
			);

			foreach ( $pending as $post ) {
				if ( ! $post instanceof WP_Post ) {
					++$kept;
					continue;
				}

				++$scanned;

				if ( $scanned > self::PUBLISH_SCAN_MAX ) {
					$incomplete = true;
					break 2;
				}

				$post_id = (int) $post->ID;
				self::forget_cached( $post_id );
				$fresh = self::registration( $post_id );

				if ( null === $fresh || self::STATE_PUBLISHING !== self::state_of( $fresh ) ) {
					continue;
				}

				if ( ! self::publishable_for_hash( $fresh, $hash, $now ) ) {
					++$kept;
					continue;
				}

				if ( $remaining <= 0 ) {
					$incomplete = true;
					break 2;
				}

				if ( self::publish_locked( $post_id, $hash, $now ) ) {
					$did = true;
					--$remaining;
				} else {
					++$kept;
				}
			}

			$full = self::PUBLISH_BATCH === count( $pending );
		} while ( $full );

		if ( null !== $budget ) {
			$budget = $remaining;
		}

		$selected  = $did ? self::sent_last( $hash ) : $last;
		$published = null !== $selected && ( null === $last || (int) $selected->ID > (int) $last->ID );

		return $selected;
	}

	/**
	 * Publish pending forms oldest first, scanning past busy addresses within bounded work.
	 * Shares the hourly publication budget with locked selection and skips rows past their send window.
	 *
	 * @param int      $now    Unix time; 0 for now.
	 * @param int|null $budget Remaining publication slots for this run; defaults to `PUBLISH_BATCH`.
	 * @return int How many rows were published.
	 */
	public static function publish_pending( $now = 0, &$budget = null ) {
		$now         = (int) $now > 0 ? (int) $now : time();
		$remaining   = null === $budget ? self::PUBLISH_BATCH : max( 0, (int) $budget );
		$cutoff      = $now - self::CONFIRM_HOURS * HOUR_IN_SECONDS;
		$busy_hashes = array();
		$published   = 0;
		$attempts    = 0;
		$scanned     = 0;
		$kept        = 0;

		if ( $remaining <= 0 ) {
			return 0;
		}

		do {
			$batch = (array) get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'numberposts' => self::PUBLISH_BATCH,
					'offset'      => $kept,
					'orderby'     => array(
						'date' => 'ASC',
						'ID'   => 'ASC',
					),
					'date_query'  => array(
						array(
							'column'    => 'post_date_gmt',
							'after'     => array(
								'year'   => (int) gmdate( 'Y', $cutoff ),
								'month'  => (int) gmdate( 'n', $cutoff ),
								'day'    => (int) gmdate( 'j', $cutoff ),
								'hour'   => (int) gmdate( 'G', $cutoff ),
								'minute' => (int) gmdate( 'i', $cutoff ),
								'second' => (int) gmdate( 's', $cutoff ),
							),
							'inclusive' => true,
						),
					),
					'meta_query'  => array(
						array(
							'key'     => self::META_STATE,
							'value'   => self::STATE_PUBLISHING,
							'compare' => '=',
						),
					),
				)
			);

			foreach ( $batch as $post ) {
				if ( ! $post instanceof WP_Post ) {
					++$kept;
					continue;
				}

				if ( $remaining <= 0 || $attempts >= self::PUBLISH_LOCK_ATTEMPTS || $scanned >= self::PUBLISH_SCAN_MAX ) {
					break 2;
				}

				++$scanned;
				$post_id = (int) $post->ID;

				if ( $now > self::ends_at( $post ) ) {
					++$kept;
					continue;
				}

				$hash = self::email_of( $post );

				if ( '' !== $hash && isset( $busy_hashes[ $hash ] ) ) {
					++$kept;
					continue;
				}

				++$attempts;
				$busy = false;

				if ( self::publish( $post_id, $now, $busy ) ) {
					++$published;
					--$remaining;
					continue;
				}

				if ( $busy && '' !== $hash ) {
					$busy_hashes[ $hash ] = true;
				}

				$fresh = self::registration( $post_id );

				if ( null !== $fresh && self::STATE_PUBLISHING === self::state_of( $fresh ) ) {
					++$kept;
				}
			}

			$full = self::PUBLISH_BATCH === count( $batch );
		} while ( $full && $remaining > 0 && $attempts < self::PUBLISH_LOCK_ATTEMPTS && $scanned < self::PUBLISH_SCAN_MAX );

		if ( null !== $budget ) {
			$budget = $remaining;
		}

		return $published;
	}

	/**
	 * The hash an address is compared and locked by: trimmed and lowercased, so `Ada@Example.test`
	 * and `ada@example.test` are one student, and '' for no address.
	 *
	 * @param string $email An address.
	 * @return string
	 */
	public static function email_hash( $email ) {
		$email = trim( (string) $email );

		return '' === $email ? '' : wp_hash( mb_strtolower( $email ) );
	}

	/**
	 * The name of an address's lock (`WPCPM_Lock`): the submit, the process and Write it now take it,
	 * so one of them at a time works on one address.
	 *
	 * @param string $email An address.
	 * @return string
	 */
	public static function lock_name( $email ) {
		return self::LOCK_PREFIX . substr( self::email_hash( $email ), 0, 32 );
	}

	/**
	 * The name of a registration's Restore lock (`WPCPM_Lock`): serializes concurrent Restore requests
	 * for the same registration before its state is read, under `LOCK_PREFIX` so uninstall sweeps it.
	 *
	 * @param int $post_id The registration.
	 * @return string
	 */
	public static function restore_lock_name( $post_id ) {
		return self::LOCK_PREFIX . 'restore_' . (int) $post_id;
	}

	/**
	 * A registration by ID, or null when the post is not one.
	 *
	 * @param int $post_id A post ID.
	 * @return WP_Post|null
	 */
	public static function registration( $post_id ) {
		$post = get_post( (int) $post_id );

		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type ? $post : null;
	}

	/**
	 * A registration's state.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	public static function state_of( WP_Post $post ) {
		return (string) get_post_meta( (int) $post->ID, self::META_STATE, true );
	}

	/**
	 * The answers as stored, keyed by question key; empty for an `already` entry whose filing under an
	 * earlier registration is done, unless the way back had put it back.
	 *
	 * @param WP_Post $post The registration.
	 * @return array
	 */
	public static function fields_of( WP_Post $post ) {
		$fields = get_post_meta( (int) $post->ID, self::META_FIELDS, true );

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * The student's name as they typed it, or '' when the answers hold none.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	public static function name_of( WP_Post $post ) {
		$fields = self::fields_of( $post );

		return isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '';
	}

	/**
	 * The hash of the student's address, as stored.
	 *
	 * @param WP_Post $post The registration.
	 * @return string
	 */
	public static function email_of( WP_Post $post ) {
		return (string) get_post_meta( (int) $post->ID, self::META_EMAIL, true );
	}

	/**
	 * The consent evidence.
	 *
	 * @param WP_Post $post The registration.
	 * @return array
	 */
	public static function consent_of( WP_Post $post ) {
		$consent = get_post_meta( (int) $post->ID, self::META_CONSENT, true );

		return is_array( $consent ) ? $consent : array();
	}

	/**
	 * What the form's checks raised.
	 *
	 * @param WP_Post $post The registration.
	 * @return string[]
	 */
	public static function signals_of( WP_Post $post ) {
		$stored = get_post_meta( (int) $post->ID, self::META_SIGNALS, true );

		return is_array( $stored ) ? array_values( array_unique( array_filter( array_map( 'strval', $stored ), 'strlen' ) ) ) : array();
	}

	/**
	 * What became of the registration, every key present.
	 *
	 * @param WP_Post $post The registration.
	 * @return array
	 */
	public static function outcome_of( WP_Post $post ) {
		$stored = get_post_meta( (int) $post->ID, self::META_OUTCOME, true );

		return array_merge(
			array(
				'record'      => '',
				'records'     => array(),
				'found_on'    => '',
				'user'        => 0,
				'left_out'    => array(),
				'error'       => '',
				'tries'       => 0,
				'tried_at'    => 0,
				'create_sent' => 0,
				'mail'        => '',
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * The registration that holds an address against the one named: the oldest other than it with
	 * that hash that is `written`, or `waiting` with a lower ID (a newer waiting one yields to an
	 * older). Null when none does.
	 *
	 * Once the site keeps the students' record, and while it is frozen for the move, a waiting one
	 * holds the address only for `WAIT_HOURS` from when it was queued, read against `time()`: a first
	 * registration that is never made into an enrollment cannot hold an address for good. A written
	 * one holds it then only while the person it names holds a current enrollment (`names_current()`): a student
	 * whose enrollment closed can register again, and a repeat of one whose registration made their
	 * current enrollment is filed under it, even once that enrollment was given to an account of another
	 * address, which the one-current rule by address cannot see.
	 *
	 * @param string $hash       `email_hash()` of the address.
	 * @param int    $exclude_id The registration asking.
	 * @return WP_Post|null
	 */
	public static function held_for( $hash, $exclude_id ) {
		$hash = (string) $hash;

		if ( '' === $hash ) {
			return null;
		}

		$timed = ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) || ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() );

		foreach ( (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'orderby'     => array(
					'date' => 'ASC',
					'ID'   => 'ASC',
				),
				'meta_query'  => array(
					array(
						'key'     => self::META_EMAIL,
						'value'   => $hash,
						'compare' => '=',
					),
				),
			)
		) as $post ) {
			if ( ! $post instanceof WP_Post || (int) $post->ID === (int) $exclude_id ) {
				continue;
			}

			$state = self::state_of( $post );

			if ( ( self::STATE_WRITTEN === $state && ( ! $timed || self::names_current( $post ) ) ) || ( self::STATE_WAITING === $state && (int) $post->ID < (int) $exclude_id && ( ! $timed || self::still_holds( $post ) ) ) ) {
				return $post;
			}
		}

		return null;
	}

	/**
	 * Whether the person a written registration names holds a current enrollment. The enrollment it
	 * names is the one under its outcome's `enrollment` key, or, for one written to Airtable before the
	 * switch, the enrollment that came from the Students row in its outcome (`WPCPM_Enrollments::find_by_key()`
	 * takes either, and answers the lowest post ID where one row gave several, so it may be an older,
	 * closed track). It holds when that enrollment is current, or when the account that holds it holds
	 * another that is current. Not found, removed, or closed with no account: false.
	 *
	 * @param WP_Post $post The registration.
	 * @return bool
	 */
	private static function names_current( WP_Post $post ) {
		if ( ! class_exists( 'WPCPM_Enrollments' ) || ! class_exists( 'WPCPM_Enrollment_States' ) ) {
			return false;
		}

		$outcome = self::outcome_of( $post );
		$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';
		$key     = '' !== $key ? $key : trim( (string) $outcome['record'] );
		$id      = '' === $key ? 0 : WPCPM_Enrollments::find_by_key( $key );
		$found   = 0 === $id ? null : WPCPM_Enrollments::get( $id );

		if ( ! is_array( $found ) || ! empty( $found['removed'] ) ) {
			return false;
		}

		if ( WPCPM_Enrollment_States::is_current( isset( $found['state'] ) ? (string) $found['state'] : '' ) ) {
			return true;
		}

		$account = isset( $found['user_id'] ) ? (int) $found['user_id'] : 0;

		return $account > 0 && 0 !== WPCPM_Enrollments::current_of( $account );
	}

	/**
	 * Whether a waiting registration was queued less than `WAIT_HOURS` ago.
	 *
	 * @param WP_Post $post The registration.
	 * @return bool
	 */
	private static function still_holds( WP_Post $post ) {
		$queued = (int) get_post_meta( (int) $post->ID, self::META_QUEUED, true );

		return $queued > 0 && time() - $queued < self::WAIT_HOURS * HOUR_IN_SECONDS;
	}

	/**
	 * Move a registration to a state, merging what is given into its outcome. Any state but
	 * `waiting` settles it.
	 *
	 * @param int    $post_id The registration.
	 * @param string $state   One of `states()`.
	 * @param array  $outcome Keys of the outcome to set.
	 * @return bool False for a state that is not one, or a post that is no registration.
	 */
	public static function set_state( $post_id, $state, array $outcome = array() ) {
		$post = self::registration( $post_id );

		if ( null === $post || ! in_array( $state, self::states(), true ) ) {
			return false;
		}

		update_post_meta( (int) $post_id, self::META_STATE, $state );
		update_post_meta( (int) $post_id, self::META_OUTCOME, array_merge( self::outcome_of( $post ), $outcome ) );

		if ( self::STATE_WAITING !== $state ) {
			update_post_meta( (int) $post_id, self::META_SETTLED, time() );
		}

		return true;
	}

	/**
	 * Note one try at writing a registration: the count, when, and why it did not settle.
	 *
	 * @param int    $post_id The registration.
	 * @param string $error   What went wrong.
	 * @param int    $now     The time of the try.
	 */
	public static function note_try( $post_id, $error, $now ) {
		$post = self::registration( $post_id );

		if ( null === $post ) {
			return;
		}

		$outcome = self::outcome_of( $post );

		update_post_meta(
			(int) $post_id,
			self::META_OUTCOME,
			array_merge(
				$outcome,
				array(
					'tries'    => (int) $outcome['tries'] + 1,
					'tried_at' => (int) $now,
					'error'    => (string) $error,
				)
			)
		);
	}

	/**
	 * Take one signal off a registration and leave the others as they were.
	 *
	 * @param int    $post_id The registration.
	 * @param string $signal  The signal's slug.
	 */
	public static function remove_signal( $post_id, $signal ) {
		$post = self::registration( $post_id );

		if ( null === $post ) {
			return;
		}

		update_post_meta( (int) $post_id, self::META_SIGNALS, array_values( array_diff( self::signals_of( $post ), array( (string) $signal ) ) ) );
	}

	/**
	 * Put a spam registration back in the queue: waiting, queued now, not settled, its outcome cleared.
	 *
	 * Serialized per registration before reading its state so two concurrent Restore requests cannot both
	 * prepare the same row or rewind a later confirmation. While an address is confirmed
	 * (`WPCPM_Student_Registration_Process::confirms()`), a form caught as spam may hold a stranger's
	 * answers under somebody's address, so it is put back unconfirmed instead, to count once its address
	 * follows a link: it arrives anew (its post dated now, the time it was sent kept, `date_anew()`), queued now,
	 * not settled, its outcome and any link cleared, and handed off to publication under its address lock.
	 * The caller sends the link (`WPCPM_Student_Registration_Process::send_confirmation()`).
	 *
	 * @param int  $post_id The registration.
	 * @param bool $busy    Set true when the registration's Restore lock is held by another request.
	 * @return bool False when the Restore lock is busy or the registration is no longer spam.
	 */
	public static function requeue( $post_id, &$busy = false ) {
		$busy    = false;
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return false;
		}

		$lock = self::restore_lock_name( $post_id );
		$held = WPCPM_Lock::take( $lock, self::LOCK_TTL );

		if ( '' === $held ) {
			$busy = true;

			return false;
		}

		try {
			self::forget_cached( $post_id );
			$post = self::registration( $post_id );

			if ( null === $post || self::STATE_SPAM !== self::state_of( $post ) ) {
				return false;
			}

			if ( class_exists( 'WPCPM_Student_Registration_Process' ) && WPCPM_Student_Registration_Process::confirms() ) {
				$fields  = self::fields_of( $post );
				$address = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';
				$now     = time();

				self::date_anew( $post, $now );
				update_post_meta( $post_id, self::META_EMAIL, self::email_hash( $address ) );
				update_post_meta( $post_id, self::META_QUEUED, $now );
				delete_post_meta( $post_id, self::META_SETTLED );
				delete_post_meta( $post_id, self::META_OUTCOME );
				delete_post_meta( $post_id, self::META_CONFIRM );
				update_post_meta( $post_id, self::META_STATE, self::STATE_PUBLISHING );
				self::publish( $post_id, $now );
				update_option( self::OPT_UNCONFIRMED, true, true );

				return true;
			}

			update_post_meta( $post_id, self::META_STATE, self::STATE_WAITING );
			update_post_meta( $post_id, self::META_QUEUED, time() );
			delete_post_meta( $post_id, self::META_SETTLED );
			delete_post_meta( $post_id, self::META_OUTCOME );

			return true;
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}
	}

	/**
	 * Date a registration's post anew, at `$now`: when it was sent kept first (`META_SENT_ON`, unless kept already), then
	 * the post's dates. The switch's second step and the guard read when a registration arrived by its post; a date
	 * WordPress refuses leaves the one it had.
	 *
	 * @param WP_Post $post The registration.
	 * @param int     $now  Unix.
	 */
	private static function date_anew( WP_Post $post, $now ) {
		if ( '' === (string) get_post_meta( (int) $post->ID, self::META_SENT_ON, true ) ) {
			update_post_meta( (int) $post->ID, self::META_SENT_ON, (int) get_post_time( 'U', true, $post ) );
		}

		wp_update_post(
			wp_slash(
				array(
					'ID'            => (int) $post->ID,
					'post_date'     => wp_date( 'Y-m-d H:i:s', (int) $now ),
					'post_date_gmt' => gmdate( 'Y-m-d H:i:s', (int) $now ),
				)
			)
		);
	}

	/**
	 * Put a registration the site made into an enrollment back in the queue, as `requeue()` puts back a
	 * spam one: waiting, queued now, not settled, its outcome cleared. The way back and the switch's
	 * abandon call it for each registration whose enrollment they leave or remove.
	 *
	 * Only a `written` registration whose outcome holds an enrollment's key (`enrollment`, written only
	 * once the enrollment is made; a try's key is not read): one written to Airtable, whatever try it
	 * carries, one waiting, a spam one, or any other is refused and left as it is.
	 *
	 * Written in this order, so a request killed at any write leaves nothing half moved: the queued time,
	 * the settled time taken away, then the state, then the outcome in one write. Killed before the state,
	 * it is still written with its enrollment, and the way back's next call moves it; killed after, it
	 * waits with a new queued time and its old outcome, which the hourly run writes as any waiting one,
	 * telling nobody twice.
	 *
	 * The outcome it leaves is `array( 'back' => true )`, with `'mail' => 'sent'` when the student was told
	 * on the site, so they are not told again when the hourly run writes the registration; one the switch
	 * made with nothing sent is told once then.
	 *
	 * @param int $post_id The registration.
	 * @return true|WP_Error `wpcpm_sreg_back` for any other registration, or a post that is none.
	 */
	public static function back_to_waiting( $post_id ) {
		$post    = self::registration( $post_id );
		$outcome = null === $post ? array() : self::outcome_of( $post );
		$key     = isset( $outcome['enrollment'] ) && is_scalar( $outcome['enrollment'] ) ? trim( (string) $outcome['enrollment'] ) : '';

		$airtable = null === $post ? '' : trim( (string) $outcome['record'] );

		if ( null === $post || self::STATE_WRITTEN !== self::state_of( $post ) || '' !== $airtable || ! class_exists( 'WPCPM_People_Keys' ) || ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
			return new WP_Error( 'wpcpm_sreg_back', __( 'Only a registration the site made into an enrollment can go back to waiting.', 'wpcredits-program-manager' ) );
		}

		update_post_meta( (int) $post_id, self::META_QUEUED, time() );
		delete_post_meta( (int) $post_id, self::META_SETTLED );
		update_post_meta( (int) $post_id, self::META_STATE, self::STATE_WAITING );
		$left = array( 'back' => true );

		if ( 'sent' === (string) $outcome['mail'] ) {
			$left['mail'] = 'sent';
		}

		update_post_meta( (int) $post_id, self::META_OUTCOME, $left );

		return true;
	}

	/**
	 * Make the link that confirms an unconfirmed registration's address: 32 random bytes, written as 64 hexadecimal
	 * characters, of which only the sha256 is kept (`META_CONFIRM`, with when it was made and when it stops working,
	 * `CONFIRM_HOURS` later). The caller puts the token in the one email and keeps it nowhere.
	 *
	 * When the site has no source of randomness (`random_bytes()` throws) nothing is written and the answer is '': no
	 * email goes, and the registration stays unconfirmed, to end by itself.
	 *
	 * @param int $post_id An unconfirmed registration.
	 * @return string The token; '' for any other post, for a token that could not be made, or for one WordPress would
	 *                not keep.
	 */
	public static function confirm_token( $post_id ): string {
		$post = self::registration( $post_id );

		if ( null === $post || self::STATE_UNCONFIRMED !== self::state_of( $post ) ) {
			return '';
		}

		try {
			$token = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return '';
		}

		$sent = time();
		$kept = update_post_meta(
			(int) $post_id,
			self::META_CONFIRM,
			array(
				'hash'    => hash( 'sha256', $token ),
				'sent'    => $sent,
				'expires' => $sent + self::CONFIRM_HOURS * HOUR_IN_SECONDS,
			)
		);

		return false === $kept ? '' : $token;
	}

	/**
	 * Confirm an address by the token of its link, and send on the registration the link's page showed.
	 *
	 * The link's registration and the token are checked first with no lock taken and nothing else read: a token that is
	 * not 64 lowercase hexadecimal characters, a post that is no unconfirmed registration, a token whose sha256 is not the
	 * one kept (compared by `hash_equals()`) and `$now` past the link's end are each refused the same way, nothing
	 * written. A link used already answers true as its first use did, with nothing written, until its end
	 * (`used_matches()`): only its holder has the token, and a second press or a reload then says it worked. Only for a
	 * token that matches is the address's lock taken (`lock_name()`, as the process takes it), and both read again under
	 * it. Where another request holds the lock, most often a double click's first press, the press waits for it up to
	 * five seconds, the link read again every half second with no lock taken, so a press the first one finished answers
	 * as it did; the pause is the `wpcpm_form_guard_pause` filter's callable, as a second press of a form waits for its
	 * first (`WPCPM_Form_Guard::wait_for_row()`).
	 *
	 * What is confirmed is the address's unconfirmed registration sent last (`link_registration()`): a stranger may have
	 * sent the form first with somebody's address, and the person their own later, or a corrected one. Where the press
	 * names the registration its page showed (`$shown`) and one sent later arrived since, nothing is written and the
	 * answer is `wpcpm_sreg_newer`, so the page is drawn again with the later one.
	 * If selection itself published the later form, the interrupted press withdraws its stale token and keeps
	 * the original deadline for retention. The newly published form is then owed its own link by the hourly run.
	 *
	 * Then the freeze is read afresh from its own row (`WPCPM_People_Freeze::holds_fresh()`), since the link is followed
	 * days after the email went and this request may have read the freeze before another began it; then, in this
	 * order: where the registration confirmed is not the link's own, the link used first (`use_link()`), so a request
	 * killed after it confirms nothing twice; the registration dated now (`date_anew()`, the time it was sent kept),
	 * since it arrives when it is confirmed; queued now; the state `waiting`; and the link's own used, so it works no
	 * more. Killed before the state, the link's own registration is still unconfirmed and its link still works; killed
	 * after it, it waits, the hourly run takes it, and its link answers as one that does not work.
	 *
	 * Once the lock is let go, `WPCPM_Student_Registration_Process::process()` takes it, as the form's submit hands it
	 * on today: in site mode it is made an enrollment, with the setting off it is written to Airtable. Not while the
	 * record is frozen, when it waits for the switch's second step or the freeze's end as every registration of the
	 * freeze does; nor one held for an Administrator or past the day's 40, which wait as the submit leaves them.
	 *
	 * Every other unconfirmed registration of the address, the link's own among them when it is not the newest, is left
	 * as it is: one link, one confirmation, and the rest end by themselves.
	 *
	 * @param int    $post_id The registration, as the link names it.
	 * @param string $token   The token, as the link carries it.
	 * @param int    $now     When the link is followed, Unix; 0 for now.
	 * @param int    $shown   The registration the link's page showed, as its press posts it; 0 for the newest, whichever.
	 * @return true|WP_Error True when confirmed, now or by an earlier use of the same link; `wpcpm_sreg_confirm` for a
	 *                       link that does not work; `wpcpm_sreg_busy` while another request holds the address's lock
	 *                       past the wait, and `wpcpm_sreg_newer` when one sent later arrived after the page was drawn,
	 *                       without confirming anything. A newer form already published leaves the link working;
	 *                       one published by this selection withdraws it so the next run sends the new form its own.
	 */
	public static function confirm( $post_id, $token, $now = 0, $shown = 0 ) {
		$now   = (int) $now > 0 ? (int) $now : time();
		$token = is_string( $token ) ? $token : '';
		$post  = self::registration( $post_id );

		if ( ! self::is_token( $token ) || ! self::link_matches( $post, $token, $now ) ) {
			return self::used_matches( $post, $token, $now ) ? true : self::link_ended();
		}

		$fields  = self::fields_of( $post );
		$address = isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? trim( (string) $fields['email'] ) : '';

		if ( '' === $address ) {
			return self::link_ended();
		}

		$lock  = self::lock_name( $address );
		$held  = WPCPM_Lock::take( $lock, self::LOCK_TTL );
		$pause = '' === $held ? apply_filters( 'wpcpm_form_guard_pause', 'usleep' ) : 'usleep';
		$pause = is_callable( $pause ) ? $pause : 'usleep';

		// Held by another request, most often the first press of a double click: wait for it, ten times half a second,
		// reading the link again with no lock taken, so a press the first one finished answers as the first did.
		for ( $wait = 1; '' === $held && $wait <= 10; $wait++ ) {
			call_user_func( $pause, 500000 );
			self::forget_cached( $post_id );

			$post = self::registration( $post_id );

			if ( ! self::link_matches( $post, $token, $now ) ) {
				return self::used_matches( $post, $token, $now ) ? true : self::link_ended();
			}

			$held = WPCPM_Lock::take( $lock, self::LOCK_TTL );
		}

		if ( '' === $held ) {
			return new WP_Error( 'wpcpm_sreg_busy', __( 'This link could not be used at this moment. Open it again in a minute.', 'wpcredits-program-manager' ) );
		}

		try {
			// What was read before the lock may be old: another request could have used this link.
			self::forget_cached( $post_id );

			$post = self::registration( $post_id );

			if ( ! self::link_matches( $post, $token, $now ) ) {
				return self::used_matches( $post, $token, $now ) ? true : self::link_ended();
			}

			$published  = false;
			$budget     = self::PUBLISH_BATCH;
			$incomplete = false;
			$newest     = self::sent_last_locked( self::email_of( $post ), $published, $budget, $incomplete, $now );

			if ( $incomplete ) {
				return new WP_Error( 'wpcpm_sreg_busy', __( 'This link could not be used at this moment. Open it again in a minute.', 'wpcredits-program-manager' ) );
			}

			$newest = null === $newest ? $post : $newest;

			if ( (int) $shown > 0 && (int) $newest->ID !== (int) $shown ) {
				if ( $published && (int) $newest->ID !== (int) $post->ID ) {
					// An interrupted press must leave the newly published form owed its own link.
					// Keep the original deadline for retention, without treating this as a successful use.
					$link = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
					unset( $link['hash'] );
					update_post_meta( (int) $post->ID, self::META_CONFIRM, $link );
					update_post_meta( (int) $post->ID, self::META_OUTCOME, array_merge( self::outcome_of( $post ), array( 'confirm_mail' => 'superseded' ) ) );
				}

				return new WP_Error( 'wpcpm_sreg_newer', __( 'Another registration of this address arrived after this page was opened.', 'wpcredits-program-manager' ) );
			}

			$frozen = class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds_fresh();
			$other  = (int) $newest->ID !== (int) $post->ID;

			// Kept before the link is used and before anything moves on: a link is used once, so a confirmation lost here
			// could never be told again. A press after one that got this far finds it kept, which is as good.
			update_post_meta( (int) $newest->ID, self::META_CONFIRMED, $now );

			if ( ! self::address_confirmed( (int) $newest->ID ) ) {
				return new WP_Error( 'wpcpm_sreg_busy', __( 'This link could not be used at this moment. Open it again in a minute.', 'wpcredits-program-manager' ) );
			}

			if ( $other ) {
				self::use_link( (int) $post->ID );
			}

			self::date_anew( $newest, $now );
			update_post_meta( (int) $newest->ID, self::META_QUEUED, $now );
			delete_post_meta( (int) $newest->ID, self::META_SETTLED );
			update_post_meta( (int) $newest->ID, self::META_STATE, self::STATE_WAITING );

			if ( ! $other ) {
				self::use_link( (int) $post->ID );
			}
		} finally {
			WPCPM_Lock::release( $lock, $held );
		}

		$waits = class_exists( 'WPCPM_Student_Registration_Process' ) ? array( WPCPM_Student_Registration_Process::SIGNAL_HELD, WPCPM_Student_Registration_Process::SIGNAL_SITE_CEILING ) : array();

		if ( ! $frozen && array() !== $waits && array() === array_intersect( self::signals_of( $newest ), $waits ) ) {
			WPCPM_Student_Registration_Process::process( (int) $newest->ID );
		}

		return true;
	}

	/**
	 * Whether the person confirmed a registration's address by following a link (`META_CONFIRMED`). A registration sent
	 * before the site kept the record was never asked, so it has none.
	 *
	 * @param int $post_id The registration.
	 * @return bool
	 */
	public static function address_confirmed( $post_id ): bool {
		return (int) get_post_meta( (int) $post_id, self::META_CONFIRMED, true ) > 0;
	}

	/**
	 * The registration a link's page shows and its press confirms: the address's unconfirmed registration sent last
	 * (`newest_of_link()`). Read only, with no lock: nothing is written. A token that is not the link's, as `confirm()`
	 * refuses it, answers null, read no further than the registration's state and its link; so does a used link.
	 *
	 * @param int    $post_id The registration, as the link names it.
	 * @param string $token   The token, as the link carries it.
	 * @param int    $now     Unix; 0 for now.
	 * @return WP_Post|null
	 */
	public static function link_registration( $post_id, $token, $now = 0 ) {
		$now   = (int) $now > 0 ? (int) $now : time();
		$token = is_string( $token ) ? $token : '';
		$post  = self::registration( $post_id );

		if ( ! self::is_token( $token ) || ! self::link_matches( $post, $token, $now ) ) {
			return null;
		}

		return self::newest_of_link( $post );
	}

	/**
	 * Whether a token is the one of a link used already whose end has not passed (`used_matches()`): its page and its
	 * press then answer that the address is confirmed, as the first use did. Read only, with no lock.
	 *
	 * @param int    $post_id The registration, as the link names it.
	 * @param string $token   The token, as the link carries it.
	 * @param int    $now     Unix; 0 for now.
	 * @return bool
	 */
	public static function link_used( $post_id, $token, $now = 0 ) {
		$now = (int) $now > 0 ? (int) $now : time();

		return self::used_matches( self::registration( $post_id ), is_string( $token ) ? $token : '', $now );
	}

	/**
	 * Whether a value is a token as `confirm_token()` makes one: 64 lowercase hexadecimal characters, nothing else.
	 *
	 * @param mixed $token The value.
	 * @return bool
	 */
	public static function is_token( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[0-9a-f]{64}$/D', $token );
	}

	/**
	 * Whether a token is the one of a registration's link that still works: an unconfirmed registration, its hash kept
	 * and equal to the token's sha256, its end not passed. Reads the state and the link, nothing more.
	 *
	 * @param WP_Post|null $post  The registration.
	 * @param string       $token The token.
	 * @param int          $now   Unix.
	 * @return bool
	 */
	private static function link_matches( $post, $token, $now ) {
		if ( ! $post instanceof WP_Post || self::STATE_UNCONFIRMED !== self::state_of( $post ) ) {
			return false;
		}

		$link = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$link = is_array( $link ) ? $link : array();
		$hash = isset( $link['hash'] ) && is_string( $link['hash'] ) ? $link['hash'] : '';
		$ends = isset( $link['expires'] ) ? (int) $link['expires'] : 0;

		return '' !== $hash && hash_equals( $hash, hash( 'sha256', (string) $token ) ) && (int) $now <= $ends;
	}

	/**
	 * Whether a token is the one of a registration's link that was used (`use_link()`), its end not passed: the hash
	 * kept as used equal to the token's sha256. Reads the link alone, whatever the registration's state now, since the
	 * registration it confirmed may be this one or a later one of the address.
	 *
	 * @param WP_Post|null $post  The registration.
	 * @param string       $token The token.
	 * @param int          $now   Unix.
	 * @return bool
	 */
	private static function used_matches( $post, $token, $now ) {
		if ( ! $post instanceof WP_Post || ! self::is_token( $token ) ) {
			return false;
		}

		$link = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$link = is_array( $link ) ? $link : array();
		$used = isset( $link['used'] ) && is_string( $link['used'] ) ? $link['used'] : '';
		$ends = isset( $link['expires'] ) ? (int) $link['expires'] : 0;

		return '' !== $used && hash_equals( $used, hash( 'sha256', (string) $token ) ) && (int) $now <= $ends;
	}

	/**
	 * The unconfirmed registration of a link's address that was sent last (`sent_last()`). The link's own registration is
	 * one of them, so the answer is it or one sent after it.
	 *
	 * @param WP_Post $own The link's registration.
	 * @return WP_Post
	 */
	private static function newest_of_link( WP_Post $own ) {
		$last = self::sent_last( self::email_of( $own ) );

		return null === $last ? $own : $last;
	}

	/**
	 * An address's unconfirmed registration that was sent last: the one with the highest ID. A form's post is inserted
	 * the moment it is sent, so its ID rises with when it was sent; neither its post date, which Restore and `confirm()`
	 * set anew and which is on the site's clock, nor the time zone the site keeps changes that.
	 *
	 * @param string $hash `email_hash()` of the address.
	 * @return WP_Post|null Null for none, or for no address.
	 */
	public static function sent_last( $hash ) {
		$hash = (string) $hash;

		if ( '' === $hash ) {
			return null;
		}

		$last = (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => 1,
				'orderby'     => array( 'ID' => 'DESC' ),
				'meta_query'  => array(
					array(
						'key'     => self::META_EMAIL,
						'value'   => $hash,
						'compare' => '=',
					),
					array(
						'key'     => self::META_STATE,
						'value'   => self::STATE_UNCONFIRMED,
						'compare' => '=',
					),
				),
			)
		);

		return isset( $last[0] ) && $last[0] instanceof WP_Post ? $last[0] : null;
	}

	/**
	 * When a registration's form was sent: the time kept once its post was dated anew (`META_SENT_ON`), else its post's
	 * date. The Registrations tab dates each row by it.
	 *
	 * @param WP_Post $post The registration.
	 * @return int Unix.
	 */
	public static function sent_at( WP_Post $post ) {
		$sent = (int) get_post_meta( (int) $post->ID, self::META_SENT_ON, true );

		return $sent > 0 ? $sent : (int) get_post_time( 'U', true, $post );
	}

	/**
	 * Since when a registration of an account waits for a decision, for the page that tells the person so. Found by
	 * the account itself or by its own address, compared as `email_hash()` does; never by a name.
	 *
	 * Once the site keeps the record it is an enrollment at Waiting for a decision, the account's or, as the form makes
	 * it, held by the address alone. Its day is the one the Administrators' own card shows; where that card shows none
	 * (the switch made the enrollment, or it was copied from the old system), the day of the registration that names it.
	 * Before it is an enrollment it is the registration itself, `waiting` or `failed`: either way an Administrator has
	 * it next. A registration not continued, spam, or at an address nobody has confirmed is not waiting.
	 *
	 * @param WP_User $user The account.
	 * @return int|null Unix time, 0 when it waits and the site does not know since when, null when none waits.
	 */
	public static function waits_since( WP_User $user ): ?int {
		$hash = self::email_hash( $user->user_email );
		$sent = '' === $hash ? array() : (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'meta_query'  => array(
					array(
						'key'     => self::META_EMAIL,
						'value'   => $hash,
						'compare' => '=',
					),
				),
			)
		);

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			foreach ( array_merge( WPCPM_Enrollments::by_person( $user->ID ), WPCPM_Enrollments::by_email( $user->user_email ) ) as $post_id ) {
				$held = WPCPM_Enrollments::get( $post_id );

				if ( null === $held || $held['removed'] || WPCPM_Enrollment_States::REGISTERED !== $held['state'] ) {
					continue;
				}

				$made = WPCPM_Administrators_Cards::mark_enrollments(
					array(
						array(
							'key' => $held['key'],
							'at'  => (int) get_post_time( 'U', true, $post_id ),
						),
					)
				);

				if ( $made[0]['at'] > 0 ) {
					return (int) $made[0]['at'];
				}

				foreach ( $sent as $post ) {
					$outcome = self::outcome_of( $post );

					if ( isset( $outcome['enrollment'] ) && $outcome['enrollment'] === $held['key'] ) {
						return self::counts_from( $post );
					}
				}

				return 0;
			}
		}

		foreach ( $sent as $post ) {
			if ( in_array( self::state_of( $post ), array( self::STATE_WAITING, self::STATE_FAILED ), true ) ) {
				return self::counts_from( $post );
			}
		}

		return null;
	}

	/**
	 * The time a registration counts from: when its address was confirmed, else when its form was sent.
	 *
	 * @param WP_Post $post The registration.
	 * @return int Unix.
	 */
	private static function counts_from( WP_Post $post ): int {
		$confirmed = (int) get_post_meta( (int) $post->ID, self::META_CONFIRMED, true );

		return $confirmed > 0 ? $confirmed : self::sent_at( $post );
	}

	/**
	 * Use a link: its hash kept as used (`used`), so the link works no more and covers nothing, while its token answers
	 * that it worked until the link's end (`used_matches()`); when it was sent and when it ends kept.
	 *
	 * @param int $post_id The link's registration.
	 */
	private static function use_link( $post_id ) {
		$link = get_post_meta( (int) $post_id, self::META_CONFIRM, true );
		$link = is_array( $link ) ? $link : array();

		if ( isset( $link['hash'] ) ) {
			$link['used'] = $link['hash'];
		}

		unset( $link['hash'] );
		update_post_meta( (int) $post_id, self::META_CONFIRM, $link );
	}

	/**
	 * The one refusal of a link that does not work, whatever the reason: unknown, wrong, used or ended.
	 *
	 * @return WP_Error
	 */
	private static function link_ended() {
		return new WP_Error( 'wpcpm_sreg_confirm', __( 'This link does not work any more. Register again and use the new link within three days.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether another unconfirmed registration of an address holds a link that was sent and still works: an address is
	 * sent one link at a time, so a form sent again and again with somebody's address sends that address no more.
	 *
	 * @param string $hash       `email_hash()` of the address.
	 * @param int    $exclude_id The registration asking.
	 * @param int    $now        The time, Unix; 0 for now.
	 * @return bool
	 */
	public static function has_live_link( $hash, $exclude_id, $now = 0 ) {
		return self::covering_until( $hash, $exclude_id, $now ) > 0;
	}

	/**
	 * The deadline of the working link covering another form of this address, or zero.
	 *
	 * @param string $hash       The address's hash.
	 * @param int    $exclude_id The registration asking.
	 * @param int    $now        Unix; zero for now.
	 * @return int
	 */
	public static function covering_until( $hash, $exclude_id, $now = 0 ) {
		$hash = (string) $hash;
		$now  = (int) $now > 0 ? (int) $now : time();

		if ( '' === $hash ) {
			return 0;
		}

		foreach ( (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'meta_query'  => array(
					array(
						'key'     => self::META_EMAIL,
						'value'   => $hash,
						'compare' => '=',
					),
					array(
						'key'     => self::META_STATE,
						'value'   => self::STATE_UNCONFIRMED,
						'compare' => '=',
					),
				),
			)
		) as $post ) {
			if ( $post instanceof WP_Post && (int) $post->ID !== (int) $exclude_id && self::link_works( $post, $now ) ) {
				return self::ends_at( $post );
			}
		}

		return 0;
	}

	/**
	 * Whether an unconfirmed registration's link was sent and still works: its send recorded (`confirm_mail` is `sent`),
	 * its hash kept, and its end not passed. A request that died between making the link and recording its send leaves a
	 * hash nobody may have received, which covers nothing: the address's next form is sent its own link.
	 *
	 * @param WP_Post $post The registration.
	 * @param int     $now  The time, Unix.
	 * @return bool
	 */
	private static function link_works( WP_Post $post, $now ) {
		$link = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$sent = self::outcome_of( $post )['confirm_mail'] ?? '';

		return self::STATE_UNCONFIRMED === self::state_of( $post ) && 'sent' === $sent && is_array( $link ) && ! empty( $link['hash'] ) && isset( $link['expires'] ) && (int) $now <= (int) $link['expires'];
	}

	/**
	 * When an unconfirmed registration ends: at its own link's end, kept with the link (`META_CONFIRM`, a used link's
	 * too); with none (covered by another's link, stopped by the mail ceiling, or a link that could not be sent), when
	 * its post arrived (UTC) and `CONFIRM_HOURS` more. Restore and `confirm()` date the post anew, so one put back
	 * starts again; one the ceiling stopped and then sent its link ends when that link ends. `purge()` deletes it
	 * `UNCONFIRMED_KEEP_DAYS` later.
	 *
	 * @param WP_Post $post The registration.
	 * @return int Unix.
	 */
	private static function ends_at( WP_Post $post ) {
		$link    = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$expires = is_array( $link ) && isset( $link['expires'] ) ? (int) $link['expires'] : 0;

		return $expires > 0 ? $expires : (int) get_post_time( 'U', true, $post ) + self::CONFIRM_HOURS * HOUR_IN_SECONDS;
	}

	/**
	 * What will happen to an unconfirmed registration, as the Registrations tab says it, read from every registration
	 * of its address (spam left out):
	 *
	 * - `works`: it is the address's registration sent last (`sent_last()`) and the address holds a link that works
	 *   (`link_works()`), its own or another's, which confirms it; `at` is when that link ends.
	 * - `ended`: past its end (`ends_at()`); or covered by another's link that has ended since, `at` then that link's end.
	 * - `newer`: below the address's unconfirmed registration sent last, its own link used, or its send superseded,
	 *   so no link confirms this one.
	 * - `later`: still owed its link (none decided, or stopped by the ceiling) while an address is confirmed, so the
	 *   hourly run tries again until `at`, its end.
	 * - `unsent`: its link could not be sent, or a send died before it was recorded, so it cannot be confirmed.
	 *
	 * `deleted` is when `purge()` deletes it: its end and `UNCONFIRMED_KEEP_DAYS`.
	 *
	 * @param WP_Post $post An unconfirmed registration.
	 * @param int     $now  The time, Unix; 0 for now.
	 * @return array{fate: string, at: int, deleted: int}
	 */
	public static function link_fate( WP_Post $post, $now = 0 ) {
		$now     = (int) $now > 0 ? (int) $now : time();
		$ends    = self::ends_at( $post );
		$deleted = $ends + self::UNCONFIRMED_KEEP_DAYS * DAY_IN_SECONDS;
		$hash    = self::email_of( $post );
		$last    = 0;
		$works   = 0;
		$ended   = 0;
		$rows    = '' === $hash ? array( $post ) : (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'orderby'     => array( 'ID' => 'ASC' ),
				'meta_query'  => array(
					array(
						'key'     => self::META_EMAIL,
						'value'   => $hash,
						'compare' => '=',
					),
				),
			)
		);

		foreach ( $rows as $row ) {
			$state = $row instanceof WP_Post ? self::state_of( $row ) : '';

			if ( '' === $state || self::STATE_SPAM === $state ) {
				continue;
			}

			if ( self::STATE_UNCONFIRMED !== $state ) {
				continue;
			}

			$last = max( $last, (int) $row->ID );
			$link = get_post_meta( (int) $row->ID, self::META_CONFIRM, true );
			$sent = self::outcome_of( $row )['confirm_mail'] ?? '';

			if ( self::link_works( $row, $now ) ) {
				$works = max( $works, (int) $link['expires'] );
			} elseif ( 'sent' === $sent && is_array( $link ) && ! empty( $link['hash'] ) && isset( $link['expires'] ) ) {
				$ended = max( $ended, (int) $link['expires'] );
			}
		}

		$decided = self::outcome_of( $post )['confirm_mail'] ?? '';
		$covered = (int) ( self::outcome_of( $post )['covered_until'] ?? 0 );

		if ( 'covered' === $decided && $covered > 0 ) {
			$ended = $covered;
		}

		$owed  = ( empty( $decided ) || 'ceiling' === $decided ) && '' === get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$own   = get_post_meta( (int) $post->ID, self::META_CONFIRM, true );
		$newer = (int) $post->ID < $last || ( is_array( $own ) && ! empty( $own['used'] ) );

		if ( $works > 0 && (int) $post->ID === $last ) {
			$fate = array( 'works', $works );
		} elseif ( 'superseded' === $decided ) {
			$fate = array( 'newer', 0 );
		} elseif ( $now > $ends ) {
			$at   = ( 'covered' === $decided && $ended > 0 ) ? min( $ended, $ends ) : $ends;
			$at   = 'covered' === $decided && $covered > 0 ? $covered : $at;
			$fate = array( 'ended', $at );
		} elseif ( $newer ) {
			$fate = array( 'newer', 0 );
		} elseif ( $owed && class_exists( 'WPCPM_Student_Registration_Process' ) && WPCPM_Student_Registration_Process::confirms() ) {
			$fate = array( 'later', $ends );
		} elseif ( 'covered' === $decided && $ended > 0 ) {
			$fate = array( 'ended', $ended );
		} else {
			$fate = array( 'unsent', 0 );
		}

		return array(
			'fate'    => $fate[0],
			'at'      => $fate[1],
			'deleted' => $deleted,
		);
	}

	/**
	 * Preserve a covering deadline on older rows before their link holder is deleted.
	 * Only an unrecorded deadline whose link spans the form's arrival can be recovered.
	 * Never blocks deletion of the expired holder; returns how many metadata writes were refused.
	 *
	 * @param WP_Post $holder The registration about to be purged.
	 * @return int How many covering-deadline writes were refused.
	 */
	private static function keep_covering_deadlines( WP_Post $holder ) {
		$link = get_post_meta( (int) $holder->ID, self::META_CONFIRM, true );

		if ( 'sent' !== ( self::outcome_of( $holder )['confirm_mail'] ?? '' ) || ! is_array( $link ) || empty( $link['sent'] ) || empty( $link['expires'] ) ) {
			return 0;
		}

		$refused = 0;
		$rows    = (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => -1,
				'meta_query'  => array(
					array(
						'key'   => self::META_EMAIL,
						'value' => self::email_of( $holder ),
					),
				),
			)
		);

		foreach ( $rows as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$outcome = self::outcome_of( $post );
			$arrived = (int) get_post_time( 'U', true, $post );

			if ( self::STATE_UNCONFIRMED !== self::state_of( $post ) || 'covered' !== ( $outcome['confirm_mail'] ?? '' ) || ! empty( $outcome['covered_until'] ) || $arrived < (int) $link['sent'] || $arrived > (int) $link['expires'] ) {
				continue;
			}

			$outcome['covered_until'] = (int) $link['expires'];
			update_post_meta( (int) $post->ID, self::META_OUTCOME, $outcome );

			if ( (int) ( self::outcome_of( $post )['covered_until'] ?? 0 ) !== (int) $link['expires'] ) {
				++$refused;
			}
		}

		return $refused;
	}

	/**
	 * The registrations in the given states, newest first unless asked otherwise, by ID within one
	 * second.
	 *
	 * @param array  $states  States to include; anything that is not a state is dropped, and none means no rows.
	 * @param int    $limit   Most rows to read, or 0 for every one.
	 * @param string $order   `DESC` or `ASC`.
	 * @param string $without A signal the rows listed do not carry, or '' for no such rule.
	 * @return WP_Post[]
	 */
	public static function in_states( array $states, $limit = 0, $order = 'DESC', $without = '' ) {
		$found = array();

		foreach ( self::query( $states, 'all', $limit, $order, $without ) as $post ) {
			if ( $post instanceof WP_Post ) {
				$found[] = $post;
			}
		}

		return $found;
	}

	/**
	 * How many registrations are in the given states, read as IDs.
	 *
	 * @param array $states States to count.
	 * @param array $tests  The record IDs of the test institutions (`WPCPM_Test_Institutions::test_ids()`),
	 *                      whose registrations are left out of the count; none, and the query is the
	 *                      one it always was.
	 * @return int
	 */
	public static function count_in( array $states, array $tests = array() ) {
		$ids = self::query( $states, 'ids', 0, 'DESC', '' );

		if ( empty( $tests ) ) {
			return count( $ids );
		}

		if ( function_exists( 'update_meta_cache' ) && ! empty( $ids ) ) {
			update_meta_cache( 'post', array_map( 'intval', $ids ) );
		}

		$count = 0;

		foreach ( $ids as $id ) {
			$post = $id instanceof WP_Post ? $id : self::registration( (int) $id );

			if ( null !== $post && ! self::is_test_registration( $post, $tests ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Whether a registration's institution is a test institution: its stored answer is the record ID
	 * of one of the given, or a name that starts with TEST.
	 *
	 * @param WP_Post $post  The registration.
	 * @param array   $tests The record IDs of the test institutions.
	 * @return bool
	 */
	public static function is_test_registration( WP_Post $post, array $tests ) {
		$fields = self::fields_of( $post );
		$value  = isset( $fields['institution'] ) && is_scalar( $fields['institution'] ) ? trim( (string) $fields['institution'] ) : '';

		if ( '' === $value ) {
			return false;
		}

		if ( WPCPM_Mentors_Sync::is_record_id( $value ) ) {
			return in_array( $value, $tests, true );
		}

		return WPCPM_Sponsors_Index::is_test_name( $value );
	}

	/**
	 * The query behind `in_states()` and `count_in()`.
	 *
	 * A signal to leave out is read by the database: the signals are one serialized list, so the slug
	 * in its quotes is one element of it, and every registration carries the list, empty or not, since
	 * `store()` writes it. The rows a flood left are never loaded only to be passed over.
	 *
	 * @param array  $states  States to include.
	 * @param string $fields  `all` for posts, `ids` for IDs.
	 * @param int    $limit   Most rows, or 0 for every one.
	 * @param string $order   `DESC` or `ASC`.
	 * @param string $without A signal the rows do not carry, or ''.
	 * @return array
	 */
	private static function query( array $states, $fields, $limit, $order, $without ) {
		$wanted = array_values( array_intersect( self::states(), array_map( 'strval', $states ) ) );

		if ( empty( $wanted ) ) {
			return array();
		}

		$order   = 'ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC';
		$clauses = array(
			array(
				'key'     => self::META_STATE,
				'value'   => $wanted,
				'compare' => 'IN',
			),
		);

		if ( '' !== (string) $without ) {
			$clauses[] = array(
				'key'     => self::META_SIGNALS,
				'value'   => '"' . (string) $without . '"',
				'compare' => 'NOT LIKE',
			);
		}

		return (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'private',
				'numberposts' => $limit > 0 ? (int) $limit : -1,
				'orderby'     => array(
					'date' => $order,
					'ID'   => $order,
				),
				'fields'      => 'ids' === $fields ? 'ids' : '',
				'meta_query'  => $clauses,
			)
		);
	}

	/**
	 * Delete what the retention settings say to: spam after the spam days, written, account,
	 * already and failed registrations after the rejected days, each counted from when it settled
	 * (the time it was queued for a row with no settled time). A waiting registration is never
	 * removed, and a setting of 0 keeps that kind for ever.
	 *
	 * While an address is confirmed (`WPCPM_Student_Registration_Process::confirms()`) or its autoloaded marker
	 * (`OPT_UNCONFIRMED`) remains, an unconfirmed registration is deleted too, `UNCONFIRMED_KEEP_DAYS` after it ends
	 * (`ends_at()`), whatever the settings say (`purge_unconfirmed()`). It never was an enrollment, so nothing of the
	 * record goes with it.
	 *
	 * @param int $now     The time to count from, or 0 for now.
	 * @param int $refused Set to the number of refused covering-deadline writes encountered while sweeping holders.
	 * @return int How many registrations were deleted.
	 */
	public static function purge( $now = 0, &$refused = 0 ) {
		$refused   = 0;
		$now       = $now > 0 ? (int) $now : time();
		$retention = array(
			self::STATE_SPAM    => 'application_spam_days',
			self::STATE_WRITTEN => 'application_rejected_days',
			self::STATE_ACCOUNT => 'application_rejected_days',
			self::STATE_ALREADY => 'application_rejected_days',
			self::STATE_FAILED  => 'application_rejected_days',
		);
		$purged    = 0;

		foreach ( $retention as $state => $setting ) {
			$days = (int) WPCPM_Settings::get_value( $setting, 0 );

			if ( $days < 1 ) {
				continue;
			}

			foreach ( self::in_states( array( $state ), 0, 'ASC' ) as $post ) {
				$post_id = (int) $post->ID;
				$last    = (int) get_post_meta( $post_id, self::META_SETTLED, true );
				$last    = $last > 0 ? $last : (int) get_post_meta( $post_id, self::META_QUEUED, true );
				$last    = $last > 0 ? $last : (int) get_post_time( 'U', true, $post );

				if ( $last > $now - $days * DAY_IN_SECONDS ) {
					continue;
				}

				if ( self::STATE_SPAM === $state ) {
					$lock = self::restore_lock_name( $post_id );
					$held = WPCPM_Lock::take( $lock, self::LOCK_TTL );

					if ( '' === $held ) {
						continue;
					}

					try {
						wp_cache_delete( $post_id, 'posts' );
						self::forget_cached( $post_id );
						$fresh = self::registration( $post_id );

						if ( null === $fresh || self::STATE_SPAM !== self::state_of( $fresh ) ) {
							continue;
						}

						$fresh_last = (int) get_post_meta( $post_id, self::META_SETTLED, true );
						$fresh_last = $fresh_last > 0 ? $fresh_last : (int) get_post_meta( $post_id, self::META_QUEUED, true );
						$fresh_last = $fresh_last > 0 ? $fresh_last : (int) get_post_time( 'U', true, $fresh );

						if ( $fresh_last <= $now - $days * DAY_IN_SECONDS && wp_delete_post( $post_id, true ) ) {
							++$purged;
						}
					} finally {
						WPCPM_Lock::release( $lock, $held );
					}

					continue;
				}

				if ( wp_delete_post( $post_id, true ) ) {
					++$purged;
				}
			}
		}

		if ( ( class_exists( 'WPCPM_Student_Registration_Process' ) && WPCPM_Student_Registration_Process::confirms() ) || get_option( self::OPT_UNCONFIRMED, false ) ) {
			$purged += self::purge_unconfirmed( $now, $refused );
		}

		return $purged;
	}

	/**
	 * Delete each unconfirmed or publishing registration `UNCONFIRMED_KEEP_DAYS` past its end (`ends_at()`).
	 * They are read oldest post first, `PURGE_BATCH` at a time up to `PURGE_MAX_BATCHES` batches per run,
	 * never all at once, each batch after the ones kept; the reading stops at the first that arrived too
	 * lately to be past its days, since none ends before its arrival and `CONFIRM_HOURS`. Publishing rows
	 * are swept independently of their address locks. The posts are ordered on the site's clock: where the
	 * time zone moved, one may wait for a later run.
	 *
	 * @param int $now     Unix.
	 * @param int $refused Incremented for each refused covering-deadline write on an older covered row.
	 * @return int How many were deleted.
	 */
	private static function purge_unconfirmed( $now, &$refused = 0 ) {
		$keep    = self::UNCONFIRMED_KEEP_DAYS * DAY_IN_SECONDS;
		$latest  = (int) $now - $keep - self::CONFIRM_HOURS * HOUR_IN_SECONDS;
		$purged  = 0;
		$kept    = 0;
		$batches = 0;

		do {
			++$batches;
			$batch = (array) get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'numberposts' => self::PURGE_BATCH,
					'offset'      => $kept,
					'orderby'     => array(
						'date' => 'ASC',
						'ID'   => 'ASC',
					),
					'meta_query'  => array(
						array(
							'key'     => self::META_STATE,
							'value'   => array( self::STATE_UNCONFIRMED, self::STATE_PUBLISHING ),
							'compare' => 'IN',
						),
					),
				)
			);

			foreach ( $batch as $post ) {
				if ( ! $post instanceof WP_Post ) {
					++$kept;
					continue;
				}

				if ( (int) get_post_time( 'U', true, $post ) > $latest ) {
					return $purged;
				}

				if ( self::ends_at( $post ) + $keep < (int) $now ) {
					$refused += self::keep_covering_deadlines( $post );
					wp_delete_post( (int) $post->ID, true );
				}

				if ( null === get_post( (int) $post->ID ) ) {
					++$purged;
				} else {
					++$kept;
				}
			}

			$full = self::PURGE_BATCH === count( $batch );
		} while ( $full && $batches < self::PURGE_MAX_BATCHES );

		if ( 0 === $kept && empty( self::in_states( array( self::STATE_UNCONFIRMED, self::STATE_PUBLISHING ), 1 ) ) ) {
			delete_option( self::OPT_UNCONFIRMED );

			// A store after the empty read wrote its marker before the delete: read again to keep it visible.
			if ( ! empty( self::in_states( array( self::STATE_UNCONFIRMED, self::STATE_PUBLISHING ), 1 ) ) ) {
				update_option( self::OPT_UNCONFIRMED, true, true );
			}
		}

		return $purged;
	}

	/**
	 * Drop this request's copy of a registration's meta, so the next read comes from the table.
	 * Called right after the address's lock is taken, before anything under it is read: a state
	 * checked under the lock must not be the one from before it.
	 *
	 * @param int $post_id The registration.
	 */
	public static function forget_cached( $post_id ) {
		wp_cache_delete( (int) $post_id, 'post_meta' );
	}

	/**
	 * Remove every registration, whatever its status (uninstall).
	 */
	public static function delete_all() {
		foreach ( (array) get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		) as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
	}
}
