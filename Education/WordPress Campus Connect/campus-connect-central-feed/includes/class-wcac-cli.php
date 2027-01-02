<?php
/**
 * WP-CLI commands.
 *
 * @package Campus_Connect_Central_Feed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Drive the Campus Connect Central Feed from the command line.
 *
 * One command group. An earlier version drove a backfill that crawled ~1,500
 * camp sites, which through WP-Cron took many
 * hours of five-minute slices; run it here instead and it finishes in one go.
 */
class WCAC_CLI {

	/**
	 * Rewrite stored settings that a newer version stores differently.
	 *
	 * wcac_maybe_upgrade() is hooked on admin_init, which never fires under
	 * WP-CLI, so a site driven entirely from the command line kept a 1.0.x
	 * source site with a "user:pass@" authority in wp_options indefinitely --
	 * through every backup and staging clone. Every read strips it, so nothing
	 * leaked either way; this is the half that gets it out of the row. A
	 * cron-only site still needs the same call on the cron path.
	 *
	 * WP-CLI never exposes a constructor as a subcommand: it skips every method
	 * whose name begins with a double underscore.
	 *
	 * @return void
	 */
	public function __construct() {
		WCAC_Settings::maybe_upgrade();
	}

	/**
	 * How many rows the stored snapshot holds.
	 *
	 * get() answers array() when nothing is stored, so subscripting ['rows']
	 * straight off it is count( null ) -- a fatal on PHP 8, on exactly the
	 * fresh-install path the deploy steps walk.
	 *
	 * @return int
	 */
	private function snapshot_rows() {
		$snap = WCAC_Campus_Snapshot::get();

		return isset( $snap['rows'] ) && is_array( $snap['rows'] ) ? count( $snap['rows'] ) : 0;
	}

	/**
	 * Show the current queue and counters.
	 *
	 * The errors counter is cumulative since the last full backfill, so a green
	 * last slice never means "Campus Connect is current" -- that is what the
	 * campus rows below are for. Those name rows CREATED separately from rows
	 * updated, because a create is the outcome nothing here can undo, and they
	 * carry the consecutive-failure counter and the block reason, which used to
	 * be readable only as a "yes" with no history behind it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wcac status
	 *
	 * @return void
	 */
	public function status() {
		$sync    = new WCAC_Sync();
		$state   = $sync->state();
		$cred    = WCAC_Settings::central_credential();
		$print   = WCAC_Settings::credential_fingerprint();
		$blocked = $this->campus_blocked( $state );

		// The same verdict the settings screen renders, in the same order and
		// the same words, because an operator reads one surface and acts on the
		// other.
		if ( $blocked ) {
			$campus = 'blocked';
		} elseif ( ! WCAC_Settings::campus_connect_ready() ) {
			// "off" alone read as "nothing works". The scheduled read is what
			// the toggle stops; an attended --from-file import is unaffected.
			$campus = 'scheduled read off; import with --from-file still works';
		} else {
			$campus = 'ready';
		}

		$gaps = array_merge(
			array_keys( (array) $this->cc( $state, 'cc_unmapped', array() ) ),
			array_keys( (array) $this->cc( $state, 'cc_absent', array() ) )
		);

		WP_CLI\Utils\format_items(
			'table',
			array(
				array( 'key' => 'configured', 'value' => WCAC_Settings::is_configured() ? 'yes' : 'no' ),
				array( 'key' => 'campus connect', 'value' => $campus ),
				array( 'key' => 'central credential', 'value' => 'none' === $cred['source'] ? 'missing' : $cred['source'] ),
				array( 'key' => 'credential fingerprint', 'value' => '' === $print ? '-' : $print ),
				array( 'key' => 'campus blocked', 'value' => $this->block_text( $state, $blocked ) ),
				array( 'key' => 'campus consecutive failures', 'value' => $this->fails_text( $state ) ),
				array( 'key' => 'campus last run', 'value' => $this->stamp( $this->cc( $state, 'cc_last_ok', 0 ) ) ),
				array( 'key' => 'campus rows read', 'value' => (int) $this->cc( $state, 'cc_last_rows', 0 ) ),
				array( 'key' => 'snapshot rows', 'value' => $this->snapshot_rows() ),
				array( 'key' => 'campus status gaps', 'value' => $gaps ? implode( ', ', $gaps ) : 'none' ),
				array( 'key' => 'campus series-event', 'value' => $this->cc( $state, 'cc_series', 0 ) ? 'syncing' : 'not returned by this credential' ),
				array( 'key' => 'campus last error', 'value' => $this->cc( $state, 'cc_last_error', '' ) ? $this->cc( $state, 'cc_last_error', '' ) : '-' ),
			),
			array( 'key', 'value' )
		);
	}

	/**
	 * Inspect and run the Campus Connect sync.
	 *
	 * Every mode reads the whole report in one shot: the route takes no page and
	 * no since parameter, so there is nothing to page through and nothing to
	 * resume. Under WP-CLI that read is allowed 45 seconds.
	 *
	 * ## OPTIONS
	 *
	 * [--statuses]
	 * : Reconcile every Status slug the report returns against the approved
	 *   field. Exits non-zero if anything is ABSENT or UNMAPPED.
	 *
	 * [--dry-run]
	 * : Read the report and show what it holds, without storing it. Reports the
	 *   row and coordinate counts, any unmapped keys and any dropped rows.
	 *
	 * [--run]
	 * : Read the Campus Connect report and store the result.
	 *
	 * [--accept-growth]
	 * : With --run, accept a report that has grown past the volume guard.
	 *
	 * [--clear-block]
	 * : With --run, discard a standing failure latch first. Asks for
	 *   confirmation on the terminal and cannot be answered by cron. Never put
	 *   this in a crontab line.
	 *
	 * [--snapshot]
	 * : Show the stored snapshot the dashboard reads: when Central was read,
	 *   how many event rows and coordinates it holds, and any standing refusal.
	 *   Reads nothing over the network and writes nothing.
	 *
	 * [--coords]
	 * : Read coordinates from Central's public WordCamps route and report what
	 *   came back. Sends no credential and writes nothing, so it is the way to
	 *   tell a coordinate problem apart from a report-credential problem.
	 *
	 * [--from-file=<path>]
	 * : Read the report from an exported Campus Connect Details file instead of
	 *   from Central. For when the credential cannot reach the report route and
	 *   an operator has exported it from the browser instead. Takes the tab- or
	 *   comma-separated export with its header row. Every guard still applies,
	 *   because only the source of the rows changes. Lasts for this command
	 *   only: a later cron run goes back to the network. Not valid with
	 *   --snapshot or --coords, neither of which reads the report.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wcac campus-connect --snapshot
	 *     wp wcac campus-connect --coords
	 *     wp wcac campus-connect --statuses
	 *     wp wcac campus-connect --dry-run
	 *     wp wcac campus-connect --run
	 *     wp wcac campus-connect --run --clear-block
	 *     wp wcac campus-connect --dry-run --from-file=/tmp/campus-connect.tsv
	 *     wp wcac campus-connect --run --from-file=/tmp/campus-connect.tsv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 *
	 * @subcommand campus-connect
	 */
	public function campus_connect( $args, $assoc_args ) {
		$modes = array_keys(
			array_filter(
				array(
					'statuses'  => ! empty( $assoc_args['statuses'] ),
					'dry-run'   => ! empty( $assoc_args['dry-run'] ),
					'run'       => ! empty( $assoc_args['run'] ),
					'snapshot'  => ! empty( $assoc_args['snapshot'] ),
					'coords'    => ! empty( $assoc_args['coords'] ),
				)
			)
		);

		if ( 1 !== count( $modes ) ) {
			WP_CLI::error( 'Choose exactly one of --statuses, --dry-run, --run, --snapshot or --coords. (--accept-growth and --clear-block are modifiers for --run.)' );
		}

		// A modifier silently ignored is worse than a refusal here: --clear-block
		// is the operator's acknowledgement, and a run that swallowed it would
		// leave the latch standing while the terminal said nothing about it.
		if ( ! empty( $assoc_args['clear-block'] ) && 'run' !== $modes[0] ) {
			WP_CLI::error( '--clear-block is a modifier for --run.' );
		}

		$from_file = isset( $assoc_args['from-file'] ) ? trim( (string) $assoc_args['from-file'] ) : '';

		if ( '' !== $from_file ) {

			// Same reasoning: neither mode reads the report, so accepting a
			// file would report on something the file had no part in.
			if ( 'snapshot' === $modes[0] || 'coords' === $modes[0] ) {
				WP_CLI::error( sprintf( '--from-file has no effect on --%s, which does not read the report. Run it on its own.', $modes[0] ) );
			}

			// Parsed once here so a bad file fails on the terminal, before any
			// job is queued, rather than inside a drained job where it would
			// read as a source failure and arm the latch.
			$probe = WCAC_Source::campus_connect_from_file( $from_file );

			if ( is_wp_error( $probe ) ) {
				WP_CLI::error( sprintf( 'Could not read the report file: %s', $probe->get_error_message() ) );
			}

			WCAC_Source::set_report_file( $from_file );

			WP_CLI::log(
				sprintf(
					'Reading the report from %s (%d rows). Central is not contacted; every other guard still applies.',
					$from_file,
					count( $probe )
				)
			);
		}

		/*
		 * Gate on what this invocation actually needs, not on what the
		 * scheduled job needs. campus_connect_ready() answers "will the cron
		 * run this", which folds together three unrelated things: a Central
		 * credential, the operator's toggle, and a destination table. A
		 * file-sourced import needs only the table, and the snapshot modes read
		 * the base and never the report, so requiring all three turned
		 * "stop the cron reaching for Central" into "stop importing at all".
		 */
		/*
		 * --snapshot reads a stored option, and --coords reads a public route
		 * anonymously. Neither needs a credential, and gating them on one
		 * would make the two commands that diagnose a credential problem
		 * unavailable exactly when it exists.
		 */
		$needs_central = '' === $from_file && ! in_array( $modes[0], array( 'snapshot', 'coords' ), true );
		$this->require_campus_ready( $needs_central );

		switch ( $modes[0] ) {
			case 'statuses':
				$this->campus_statuses();
				break;


			case 'dry-run':
				$this->campus_dry_run();
				break;

			case 'run':
				$this->campus_run( ! empty( $assoc_args['accept-growth'] ), ! empty( $assoc_args['clear-block'] ) );
				break;

			case 'snapshot':
				$this->campus_snapshot_show();
				break;

			case 'coords':
				$this->campus_coords_show();
				break;
		}
	}

	/**
	 * Diagnose access to central.wordcamp.org.
	 *
	 * This is the command a 401 points at, and it is step 0 of the runbook: run
	 * it before creating anything. A 401 has three causes and they are not
	 * distinguishable from the report route alone -- the credential is wrong or
	 * revoked, the account cannot use application passwords, or something in
	 * front of Central strips the Authorization header before PHP sees it. The
	 * anonymous scheme read and the identity probe tell them apart.
	 *
	 * Never prints the username or the password. The fingerprint is twelve hex
	 * characters of a salted hash and is not reversible.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wcac central-check
	 *
	 * @return void
	 *
	 * @subcommand central-check
	 */
	public function central_check() {
		$source = new WCAC_Source();
		$cred   = WCAC_Settings::central_credential();
		$advert = $source->central_auth_advertised();

		if ( ! $advert['ok'] ) {
			$schemes = 'could not read: ' . $advert['error'];
		} elseif ( empty( $advert['schemes'] ) ) {
			$schemes = 'none advertised';
		} else {
			$schemes = implode( ', ', $advert['schemes'] );
		}

		$probe    = array( 'status' => 0, 'authenticated' => false );
		$identity = 'not run (no credential stored)';

		if ( 'none' !== $cred['source'] ) {
			$probe    = $source->central_identity_probe();
			$identity = $probe['authenticated']
				? 'authenticated'
				: sprintf( 'rejected (HTTP %d)', $probe['status'] );
		}

		$report = $source->campus_connect();
		$status = 0;
		$rows   = 0;

		if ( is_wp_error( $report ) ) {
			$status = $this->error_status( $report );
			$route  = $report->get_error_message() . ( $status ? sprintf( ' (HTTP %d)', $status ) : '' );
		} else {
			$rows  = count( $report );
			$route = sprintf( 'ok, %d row(s)', $rows );
		}

		$fingerprint = WCAC_Settings::credential_fingerprint();

		WP_CLI\Utils\format_items(
			'table',
			array(
				array( 'key' => 'source site', 'value' => WCAC_Settings::source_root() ),
				array( 'key' => 'credential source', 'value' => 'none' === $cred['source'] ? 'missing' : $cred['source'] ),
				array( 'key' => 'credential fingerprint', 'value' => '' === $fingerprint ? '-' : $fingerprint ),
				array( 'key' => 'advertised auth', 'value' => $schemes ),
				array( 'key' => 'identity probe', 'value' => $identity ),
				array( 'key' => 'report route', 'value' => $route ),
			),
			array( 'key', 'value' )
		);

		if ( ! is_wp_error( $report ) ) {
			WP_CLI::success( sprintf( 'Central access works: %d Campus Connect event(s) readable.', $rows ) );
			return;
		}

		foreach ( $this->central_advice( $report, $status, $probe, $advert ) as $line ) {
			WP_CLI::log( $line );
		}

		WP_CLI::warning( 'Campus Connect cannot sync until the report route answers.' );
		WP_CLI::halt( 1 );
	}

	/**
	 * Store or remove the Central credential.
	 *
	 * The password is read from STDIN, never from argv, so it stays out of ps
	 * and out of shell history. At a terminal it is only prompted for once echo
	 * suppression has been proven to work; where it cannot be proven the command
	 * refuses to prompt and asks for the value to be piped in instead, so it
	 * never lands in scrollback or a CI job log. Nothing here prints, returns or
	 * logs the value.
	 *
	 * Storing is refused while WCAC_CENTRAL_USER and WCAC_CENTRAL_APP_PASSWORD
	 * are defined, matching the settings screen: a row those constants override
	 * is never read, so writing one only leaves a second copy to leak. Removing
	 * a database copy stays available, because that is how the copy goes away.
	 *
	 * ## OPTIONS
	 *
	 * [--user=<login>]
	 * : The login name of the account on Central.
	 *
	 * [--forget]
	 * : Remove the stored credential.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wcac central-credential --user=example
	 *     wp wcac central-credential --user=example < secret.txt
	 *     wp wcac central-credential --forget
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 *
	 * @subcommand central-credential
	 */
	public function central_credential( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['forget'] ) ) {
			WCAC_Settings::forget_central();
			WP_CLI::success( 'Stored Central credential removed. A wp-config.php constant, if you use one, is untouched.' );
			return;
		}

		// The settings screen refuses this outright when wp-config.php defines
		// the credential. Without the same guard here a CLI store writes a
		// database row the constants override: inert, never read by
		// central_credential(), and confirmed back with the CONSTANT's
		// fingerprint, because credential_fingerprint() short-circuits to it.
		// set_secret() then sees the same fingerprint either side of the write
		// and fires no action, so there is no signal of any kind. --forget is
		// deliberately outside this guard, above: a database copy must stay
		// removable while the constants are in place.
		if ( 'constant' === WCAC_Settings::central_credential()['source'] ) {
			WP_CLI::error( 'The Central credential is defined in wp-config.php on this server, so storing one here would have no effect. Remove WCAC_CENTRAL_USER and WCAC_CENTRAL_APP_PASSWORD to manage it from the command line, or run --forget to delete a database copy.' );
		}

		$user = isset( $assoc_args['user'] ) ? trim( (string) $assoc_args['user'] ) : '';

		if ( '' === $user ) {
			WP_CLI::error( 'Pass the account name with --user=<login>, or --forget to remove the stored credential.' );
		}

		if ( false !== strpos( $user, ':' ) ) {
			WP_CLI::error( 'A colon cannot be used in an HTTP Basic auth username.' );
		}

		$user = sanitize_user( $user, false );

		if ( '' === $user ) {
			WP_CLI::error( 'That user name is empty once sanitised.' );
		}

		$secret = $this->read_secret();

		if ( '' === $secret ) {
			WP_CLI::error( 'No application password was read from STDIN; nothing was stored.' );
		}

		WCAC_Settings::set_secret( 'central_user', $user );
		WCAC_Settings::set_secret( 'central_app_password', $secret );

		unset( $secret );

		WP_CLI::success( sprintf( 'Credential stored. Fingerprint: %s', WCAC_Settings::credential_fingerprint() ) );
		WP_CLI::log( 'Check it with: wp wcac central-check' );
	}

	/* ---------------------------------------------------------------------
	 * Campus Connect helpers. Private, deliberately: WP-CLI turns every public
	 * method on this class into a subcommand.
	 * ------------------------------------------------------------------ */

	/**
	 * Stop, naming what is missing, unless this invocation can proceed.
	 *
	 * Deliberately not WCAC_Settings::campus_connect_ready(), which answers a
	 * different question: whether the SCHEDULED job will run. An operator who
	 * switches the toggle off is saying "stop reaching for Central on a timer",
	 * not "refuse an attended import I am running myself".
	 *
	 * @param bool $needs_central Whether this invocation will read the report
	 *                            and for any --from-file run.
	 * @return void
	 */
	private function require_campus_ready( $needs_central ) {
		$missing = array();

		if ( $needs_central ) {
			if ( ! WCAC_Settings::central_ready() ) {
				$missing[] = 'no Central credential is stored (run: wp wcac central-credential --user=<login>)';
			}

			if ( empty( WCAC_Settings::get( 'sync_campus_connect' ) ) ) {
				$missing[] = 'the Campus Connect sync is switched off on the Campus Connect Feed screen, so this command will not reach for Central. Pass --from-file=<path> to import an export instead';
			}
		}

		if ( $missing ) {
			WP_CLI::error( 'Campus Connect is not ready: ' . implode( '; ', $missing ) . '.' );
		}
	}

	/**
	 * Show the stored snapshot the dashboard reads.
	 *
	 * @return void
	 */
	private function campus_snapshot_show() {
		$snapshot = WCAC_Campus_Snapshot::get();
		$state    = ( new WCAC_Sync() )->state();

		if ( empty( $snapshot['rows'] ) ) {
			WP_CLI::warning( 'No snapshot stored yet. It is written by a Campus Connect run: wp wcac campus-connect --run' );
		} else {
			$read_at = isset( $snapshot['read_at'] ) ? (string) $snapshot['read_at'] : '';
			$age     = $read_at ? ( time() - (int) strtotime( $read_at ) ) : 0;

			WP_CLI::log( sprintf( 'Central read:  %s%s', $read_at ? $read_at : 'unknown', $read_at ? sprintf( ' (%d day(s) ago)', (int) floor( $age / DAY_IN_SECONDS ) ) : '' ) );
			WP_CLI::log( sprintf( 'Event rows:    %d', count( $snapshot['rows'] ) ) );
			WP_CLI::log( sprintf( 'Coordinates:   %d', isset( $snapshot['coords'] ) && is_array( $snapshot['coords'] ) ? count( $snapshot['coords'] ) : 0 ) );

			$statuses = array();

			foreach ( $snapshot['rows'] as $row ) {
				$label = isset( $row['Status'] ) && '' !== $row['Status'] ? (string) $row['Status'] : '(blank)';

				$statuses[ $label ] = isset( $statuses[ $label ] ) ? $statuses[ $label ] + 1 : 1;
			}

			ksort( $statuses );

			WP_CLI::log( '' );
			WP_CLI::log( 'Statuses in the snapshot:' );

			foreach ( $statuses as $label => $count ) {
				WP_CLI::log( sprintf( '  %-46s %d', $label, $count ) );
			}
		}

		if ( ! empty( $state['cc_snapshot_error'] ) ) {
			WP_CLI::log( '' );
			WP_CLI::warning( 'Last snapshot attempt was refused: ' . $state['cc_snapshot_error'] );
		}

		// Whether a reader on this site can actually see it. A snapshot nobody
		// can reach is the failure mode worth naming out loud.
		$offered = apply_filters( WCAC_Campus_Snapshot::FILTER, null );

		WP_CLI::log( '' );
		WP_CLI::log(
			sprintf(
				'Offered through the %s filter: %s',
				WCAC_Campus_Snapshot::FILTER,
				is_array( $offered ) && ! empty( $offered['rows'] ) ? 'yes' : 'NO'
			)
		);
	}

	/**
	 * Read coordinates from the public WordCamps route and report on them.
	 *
	 * Writes nothing and sends no credential, which is the point: it separates
	 * "the map is broken" from "the report credential is broken".
	 *
	 * @return void
	 */
	private function campus_coords_show() {
		$coords = ( new WCAC_Source() )->campus_coords();

		if ( is_wp_error( $coords ) ) {
			WP_CLI::error( sprintf( 'The public WordCamps route failed: %s (%s)', $coords->get_error_message(), $coords->get_error_code() ) );
		}

		WP_CLI::log( sprintf( 'Campus Connect events with coordinates: %d', count( $coords ) ) );

		if ( empty( $coords ) ) {
			WP_CLI::error( 'The route answered but nothing in it matched a Campus Connect event. That points at the search or the name match, not at the events.' );
		}

		$no_site = 0;
		$suspect = array();

		foreach ( $coords as $id => $c ) {
			if ( '' === $c['site'] ) {
				++$no_site;
			}

			// A plausibility read, not a validation: these are the values that
			// would put a marker in the sea.
			if ( abs( $c['lat'] ) > 90 || abs( $c['lng'] ) > 180 || ( 0.0 === $c['lat'] && 0.0 === $c['lng'] ) ) {
				$suspect[] = $id;
			}
		}

		WP_CLI::log( sprintf( 'Without a site link:                    %d', $no_site ) );
		WP_CLI::log( sprintf( 'Out of range or at exactly (0, 0):      %d', count( $suspect ) ) );

		if ( ! empty( $suspect ) ) {
			WP_CLI::warning( 'Suspect WordCamp IDs: ' . implode( ', ', array_slice( $suspect, 0, 20 ) ) );
		}

		$stored = WCAC_Campus_Snapshot::get();

		if ( ! empty( $stored['coords'] ) ) {
			WP_CLI::log( sprintf( 'In the stored snapshot:                 %d', count( $stored['coords'] ) ) );
		}
	}

	private function campus_rows() {
		$rows = ( new WCAC_Source() )->campus_connect();

		if ( is_wp_error( $rows ) ) {
			$status = $this->error_status( $rows );

			WP_CLI::error(
				sprintf(
					'Could not read the Campus Connect report%s: %s Run "wp wcac central-check" to tell the causes apart.',
					$status ? sprintf( ' (HTTP %d)', $status ) : '',
					$rows->get_error_message()
				)
			);
		}

		if ( empty( $rows ) ) {
			WP_CLI::error( 'The Campus Connect report returned no rows. Nothing to inspect.' );
		}

		$this->report_key_drift( $rows );

		return $rows;
	}

	/**
	 * Warn about a report whose key set no longer matches the contract.
	 *
	 * A renamed key is otherwise a permanent, completely silent no-op: the
	 * column simply stops updating and the run still reports a clean pass.
	 *
	 * @param array $rows The report's data list.
	 * @return void
	 */
	private function report_key_drift( array $rows ) {
		$keys = WCAC_Mapper::campus_key_report( $rows );

		if ( ! empty( $keys['missing'] ) ) {
			WP_CLI::warning(
				sprintf(
					'The report is missing %d documented key(s): %s. Those columns cannot update.',
					count( $keys['missing'] ),
					implode( ', ', $keys['missing'] )
				)
			);
		}

		if ( ! empty( $keys['unexpected'] ) ) {
			WP_CLI::log(
				sprintf(
					'Note: %d key(s) the plugin does not know: %s',
					count( $keys['unexpected'] ),
					implode( ', ', $keys['unexpected'] )
				)
			);
		}

		if ( ! $keys['series'] ) {
			WP_CLI::log( 'Note: Series Event is absent from this report. That key is only sent to a caller holding manage_options.' );
		}
	}

	/**
	 * Map every report row exactly as the sync job would, and tally what it did.
	 *
	 * @param array $rows The report's data list.
	 * @return array Records keyed by merge value, plus counters.
	 */
	private function campus_map( array $rows ) {
		$allowed = WCAC_Mapper::campus_allowed_status();

		$out = array(
			'read'          => count( $rows ),
			'records'       => array(),
			'skipped'       => 0,
			'collisions'    => array(),
			'unmapped'      => array(),
			'absent'        => array(),
			'missing'       => 0,
			'date_unparsed' => 0,
			'int_unparsed'  => 0,
		);

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				$out['skipped']++;
				continue;
			}

			$mapped = WCAC_Mapper::campus_event( $row, $allowed );

			$out['date_unparsed'] += (int) $mapped['notes']['date_unparsed'];
			$out['int_unparsed']  += (int) $mapped['notes']['int_unparsed'];

			if ( 'unmapped' === $mapped['status'] || 'absent' === $mapped['status'] ) {
				$bucket = $mapped['status'];
				$slug   = '' === $mapped['slug'] ? '(blank)' : $mapped['slug'];

				$out[ $bucket ][ $slug ] = isset( $out[ $bucket ][ $slug ] ) ? $out[ $bucket ][ $slug ] + 1 : 1;
			} elseif ( 'missing' === $mapped['status'] ) {
				$out['missing']++;
			}

			if ( $mapped['id'] < 1 ) {
				$out['skipped']++;
				continue;
			}

			if ( isset( $out['records'][ $mapped['id'] ] ) ) {
				$out['collisions'][] = $mapped['id'];
			}

			// Last write wins, exactly as the job does it, so the diff shows
			// what would really be sent.
			$out['records'][ $mapped['id'] ] = $mapped['fields'];
		}

		return $out;
	}

	/**
	 * --statuses: reconcile every Status the report carries with the field.
	 *
	 * @return void
	 */
	private function campus_statuses() {
		$rows    = $this->campus_rows();
		$allowed = WCAC_Mapper::campus_allowed_status();
		$labels  = array_values( WCAC_Mapper::CAMPUS_STATUS );
		$tally   = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$raw = isset( $row['Status'] ) && is_scalar( $row['Status'] ) ? trim( (string) $row['Status'] ) : '';
			$key = '' === $raw ? '(blank)' : $raw;

			if ( isset( $tally[ $key ] ) ) {
				$tally[ $key ]['rows']++;
				continue;
			}

			$resolved = WCAC_Mapper::campus_status( $raw, $allowed );
			$verdict  = $this->status_verdict( $resolved['why'] );
			$label    = isset( WCAC_Mapper::CAMPUS_STATUS[ $raw ] ) ? WCAC_Mapper::CAMPUS_STATUS[ $raw ] : '';

			if ( '' === $label && in_array( $raw, $labels, true ) ) {
				// A display label rather than a slug. campus_status() calls that
				// UNMAPPED when the option is not present, so ABSENT is not the
				// only "add the option" signal.
				$label = $raw;
			}

			if ( null !== $resolved['label'] ) {
				$exists = 'yes';
			} elseif ( '' !== $label ) {
				$exists = 'no';
			} else {
				$exists = 'n/a';
			}

			$tally[ $key ] = array(
				'slug'           => $key,
				'rows'           => 1,
				'would write'    => null === $resolved['label'] ? '-' : $resolved['label'],
				'option exists?' => $exists,
				'verdict'        => $verdict,
				'label'          => $label,
			);
		}

		uasort(
			$tally,
			function ( $a, $b ) {
				return $b['rows'] - $a['rows'];
			}
		);

		WP_CLI\Utils\format_items(
			'table',
			array_values( $tally ),
			array( 'slug', 'rows', 'would write', 'option exists?', 'verdict' )
		);

		$blocked = array();
		$add     = array();

		foreach ( $tally as $entry ) {
			if ( 'ABSENT' !== $entry['verdict'] && 'UNMAPPED' !== $entry['verdict'] ) {
				continue;
			}

			$blocked[] = $entry['slug'];

			if ( '' !== $entry['label'] ) {
				$add[ $entry['label'] ] = true;
			}
		}

		if ( empty( $blocked ) ) {
			WP_CLI::success( sprintf( 'Every Status in the report resolves to an option this site may write (%d row(s) read).', count( $rows ) ) );
			return;
		}

		if ( ! empty( $add ) ) {
			WP_CLI::log( '' );
			WP_CLI::log( 'Add these option(s) to Approved Status options with exactly this spelling,' );
			WP_CLI::log( 'then paste the same text into Approved Status options on the settings screen:' );

			foreach ( array_keys( $add ) as $label ) {
				WP_CLI::log( '  ' . $label );
			}
		}

		WP_CLI::warning(
			sprintf(
				'%d Status value(s) would be left untouched: %s',
				count( $blocked ),
				implode( ', ', $blocked )
			)
		);

		WP_CLI::halt( 1 );
	}

	/**
	 * The operator-facing verdict for a campus_status() reason code.
	 *
	 * @param string $why Reason code.
	 * @return string
	 */
	private function status_verdict( $why ) {
		$map = array(
			''         => 'OK',
			'missing'  => 'MISSING',
			'unmapped' => 'UNMAPPED',
			'absent'   => 'ABSENT',
		);

		return isset( $map[ $why ] ) ? $map[ $why ] : 'UNKNOWN';
	}

	/**
	 * A comma list of IDs, truncated so one bad read cannot fill the terminal.
	 *
	 * @param array $ids  The IDs.
	 * @param int   $show How many to name before summarising the rest.
	 * @return string
	 */
	private function id_list( array $ids, $show = 20 ) {
		$show = max( 1, (int) $show );

		if ( count( $ids ) <= $show ) {
			return implode( ', ', $ids );
		}

		return implode( ', ', array_slice( $ids, 0, $show ) ) . sprintf( ' and %d more', count( $ids ) - $show );
	}

	private function campus_dry_run() {
		$rows   = $this->campus_rows();
		$mapped = $this->campus_map( $rows );

		$source = new WCAC_Source();
		$coords = $source->campus_coords();

		if ( is_wp_error( $coords ) ) {
			WP_CLI::error( 'Could not read venue coordinates: ' . $coords->get_error_message() );
		}

		$next = WCAC_Mapper::campus_snapshot( $mapped['records'], $coords, WCAC_Mapper::read_stamp() );
		$why  = WCAC_Campus_Snapshot::refuse_reason( $next, WCAC_Campus_Snapshot::get() );

		WP_CLI::log( sprintf( 'Report rows:   %d', (int) $mapped['read'] ) );
		WP_CLI::log( sprintf( 'Event rows:    %d', count( $next['rows'] ) ) );
		WP_CLI::log( sprintf( 'Coordinates:   %d', count( $next['coords'] ) ) );
		WP_CLI::log( sprintf( 'Skipped rows:  %d', (int) $mapped['skipped'] ) );

		foreach ( array( 'unmapped', 'absent' ) as $bucket ) {
			if ( ! empty( $mapped[ $bucket ] ) ) {
				WP_CLI::log( sprintf(
					'%s statuses: %s',
					'unmapped' === $bucket ? 'Unmapped' : 'Not allowed',
					implode( ', ', array_keys( $mapped[ $bucket ] ) )
				) );
			}
		}

		if ( ! empty( $mapped['collisions'] ) ) {
			WP_CLI::warning( sprintf( 'Two report rows share one ID: %s', $this->id_list( $mapped['collisions'] ) ) );
		}

		if ( '' === $why ) {
			WP_CLI::success( 'Dry run only. This read would be stored. Nothing was written.' );
		} else {
			WP_CLI::warning( 'This read would be refused: ' . $why );
			WP_CLI::success( 'Dry run only. Nothing was written and the stored snapshot stands.' );
		}
	}

	/**
	 * --run: read Campus Connect now.
	 *
	 * A standing failure latch stops this command dead. Running is not evidence
	 * that anything was put right, so --run on its own does not clear one: it
	 * prints the reason and exits non-zero, which is what makes the natural
	 * crontab line safe. --clear-block is the operator saying they read that
	 * reason and chose to discard it, and it prompts on the terminal, so cron
	 * cannot answer it even if the flag is pasted into the crontab.
	 *
	 * The lock is not checked here: run_daily() owns it, and checking it twice
	 * invites the two checks to disagree.
	 *
	 * @param bool $accept_growth Waive the volume guard for this run.
	 * @param bool $clear_block   Discard a standing latch, on acknowledgement.
	 * @return void
	 */
	private function campus_run( $accept_growth, $clear_block = false ) {
		$sync   = new WCAC_Sync();
		$before = $sync->state();

		// Before allow_campus_growth_once(), deliberately. That call arms a
		// state flag, and an error raised after it would leave the flag armed
		// and invisible for whatever runs next, unattended.
		if ( $this->campus_blocked( $before ) ) {
			$why = $this->cc( $before, 'cc_block_why', 'no reason recorded' );

			if ( ! $clear_block ) {
				WP_CLI::log( 'Reason: ' . $why );
				WP_CLI::error( 'Campus Connect is blocked and this command no longer clears it. Put the cause right, then run: wp wcac campus-connect --run --clear-block' );
			}

			WP_CLI::log( 'The Campus Connect sync is blocked. Reason: ' . $why );

			// One argument on purpose. WP_CLI::confirm() only skips the prompt
			// when $assoc_args['yes'] is set, so there is no --yes escape
			// hatch here: under cron STDIN is /dev/null, the read fails, the
			// answer is not "y" and WP-CLI halts non-zero. That is the
			// attended/unattended test enforced mechanically.
			WP_CLI::confirm( 'Clear that block and run now?' );
		}

		if ( $accept_growth ) {
			/*
			 * One flag waives three guards -- volume, creates and the zero-write
			 * alarm -- and it is re-armed on every invocation, so a crontab line
			 * carrying it prevents every block on every run, for ever, with no
			 * human ever seeing one. Gate it exactly as --clear-block is gated:
			 * one argument, so there is no --yes escape hatch, and under cron
			 * STDIN is /dev/null and WP-CLI halts non-zero.
			 */
			WP_CLI::log( 'This waives the volume guard and the zero-write alarm for this run. Those guards are what stop a report regression replacing a good snapshot with a bad one.' );
			WP_CLI::confirm( 'Waive them for this run?' );

			$sync->allow_campus_growth_once();
			WP_CLI::log( 'Volume guard waived for this run.' );
		}

		if ( $clear_block ) {
			// The queue used to clear the latch as it queued the job. With no
			// queue the command clears it itself, or --clear-block would confirm
			// and then change nothing.
			WP_CLI::log( $sync->discard_campus_block() ? 'Block cleared.' : 'Nothing was blocked.' );
		}

		if ( ! $sync->run_daily() ) {
			WP_CLI::error( 'Another read holds the lock. Wait for it to finish, then run this again.' );
		}

		$state = $sync->state();

		WP_CLI\Utils\format_items(
			'table',
			array(
				array( 'key' => 'rows read', 'value' => $this->cc( $state, 'cc_last_rows', 0 ) ),
				array( 'key' => 'snapshot rows', 'value' => $this->snapshot_rows() ),
				array( 'key' => 'consecutive failures', 'value' => $this->fails_text( $state ) ),
				array( 'key' => 'blocked', 'value' => $this->block_text( $state, $this->campus_blocked( $state ) ) ),
				array( 'key' => 'last ok', 'value' => $this->stamp( $this->cc( $state, 'cc_last_ok', 0 ) ) ),
				array( 'key' => 'last error', 'value' => $this->cc( $state, 'cc_last_error', '' ) ? $this->cc( $state, 'cc_last_error', '' ) : '-' ),
			),
			array( 'key', 'value' )
		);

		WP_CLI::log( 'Per-row detail is in the log: wp wcac status, or the Campus Connect Feed screen.' );


		if ( $this->campus_blocked( $state ) ) {
			WP_CLI::error( 'Campus Connect is blocked: ' . $this->cc( $state, 'cc_block_why', 'no reason recorded' ) );
		}

		if ( (int) $this->cc( $state, 'cc_last_ok', 0 ) > (int) $this->cc( $before, 'cc_last_ok', 0 ) ) {
			WP_CLI::success(
				sprintf(
					'%d row(s) read and stored in the snapshot.',
					(int) $this->cc( $state, 'cc_last_rows', 0 )
				)
			);

			return;
		}

		WP_CLI::error(
			sprintf(
				'The Campus Connect job did not finish cleanly. Consecutive failures: %d (the sync blocks itself at 5). Last error: %s',
				(int) $this->cc( $state, 'cc_fails', 0 ),
				$this->cc( $state, 'cc_last_error', 'none recorded' )
			)
		);
	}

	/**
	 * Read a state key that an older stored state may not carry yet.
	 *
	 * @param array  $state   Run state.
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	private function cc( array $state, $key, $default = '' ) {
		return array_key_exists( $key, $state ) ? $state[ $key ] : $default;
	}

	/**
	 * The consecutive-failure counter, with the number it latches on.
	 *
	 * Invisible everywhere until now, which made a run that had already failed
	 * four times look exactly like a first failure.
	 *
	 * @param array $state Run state.
	 * @return string
	 */
	private function fails_text( array $state ) {
		$fails = (int) $this->cc( $state, 'cc_fails', 0 );

		if ( $fails < 1 ) {
			return '0';
		}

		return sprintf( '%d (the sync blocks itself at 5 in a row)', $fails );
	}

	/**
	 * Whether Campus Connect is blocked, and the reason either way.
	 *
	 * A block that has since been cleared is reported too. cc_block_why outlives
	 * the block, and "no" on its own hides the fact that the sync stopped itself
	 * earlier for a reason nobody has read.
	 *
	 * @param array $state   Run state.
	 * @param bool  $blocked Whether the block is still in force.
	 * @return string
	 */
	private function block_text( array $state, $blocked ) {
		$since = (int) $this->cc( $state, 'cc_block', 0 );
		$why   = (string) $this->cc( $state, 'cc_block_why', '' );
		$why   = '' === $why ? 'no reason recorded' : $why;

		if ( $blocked ) {
			// The reason is printed verbatim and the command is fenced off
			// behind a separator rather than a full stop: several of the stored
			// reasons end in a WP-CLI flag, and a period appended to one of
			// those travels with it into the shell when it is copied.
			return sprintf( 'yes, since %s: %s | Clear it with: wp wcac campus-connect --run --clear-block', $this->stamp( $since ), $why );
		}

		if ( $since > 0 ) {
			return sprintf( 'no; a block set %s was cleared: %s', $this->stamp( $since ), $why );
		}

		return 'no';
	}

	/**
	 * Whether a Campus Connect block is in force.
	 *
	 * Delegates rather than restating the rule. This used to hand-copy a
	 * twelve-hour formula that also lived in the sync class and on the settings
	 * screen; the latch has no expiry now, and one caller of the verdict cannot
	 * drift away from the others.
	 *
	 * @param array $state Run state.
	 * @return bool
	 */
	private function campus_blocked( array $state ) {
		return WCAC_Sync::cc_block_active( $state );
	}

	/**
	 * A UTC timestamp for display.
	 *
	 * @param int $when Unix timestamp.
	 * @return string
	 */
	private function stamp( $when ) {
		$when = (int) $when;

		return $when ? gmdate( 'Y-m-d H:i:s', $when ) . ' UTC' : '-';
	}

	/**
	 * The HTTP status carried by an error, if any.
	 *
	 * @param WP_Error $error Error object.
	 * @return int Zero when the error was not an HTTP response.
	 */
	private function error_status( WP_Error $error ) {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * What a failed report read most likely means.
	 *
	 * @param WP_Error $error  The failure.
	 * @param int      $status HTTP status, zero when there was none.
	 * @param array    $probe  central_identity_probe() result.
	 * @param array    $advert central_auth_advertised() result.
	 * @return array Lines to print.
	 */
	private function central_advice( WP_Error $error, $status, array $probe, array $advert ) {
		if ( 'wcac_central_no_credential' === $error->get_error_code() ) {
			return array( 'Store one with: wp wcac central-credential --user=<login>' );
		}

		if ( 'wcac_central_insecure' === $error->get_error_code() ) {
			return array( 'The Source site setting must be an https URL before a credential is attached to it.' );
		}

		if ( 401 === $status ) {
			$lines = array(
				'A 401 has three causes and they need telling apart:',
				'  1. the username or application password is wrong, or the password was revoked;',
				'  2. that account cannot create application passwords on Central at all;',
				'  3. something in front of Central strips the Authorization header before PHP sees it.',
			);

			if ( $probe['authenticated'] ) {
				$lines[] = 'The identity probe DID authenticate, so the credential itself is good -- cause 3 is unlikely and the report route is refusing for its own reasons.';
			} elseif ( empty( $advert['schemes'] ) ) {
				$lines[] = 'Central advertises no non-cookie authentication scheme, which fits causes 2 and 3. Confirm with a human that Users -> Profile -> Application Passwords renders for them.';
			} else {
				$lines[] = 'Central does advertise a non-cookie scheme, so cause 1 is the most likely: issue a fresh application password and store it again.';
			}

			return $lines;
		}

		if ( 403 === $status ) {
			return array(
				'Authenticated, but that account holds neither the campus_connect_viewer subrole nor view_wordcamp_reports on Central.',
				'Ask for campus_connect_viewer: it grants view_campus_connect_report, which opens this one report and nothing else. Subroles are granted in $wcorg_subroles on Central.',
			);
		}

		if ( 404 === $status ) {
			return array( 'The report route is not there. It may have been renamed, or not deployed to this host.' );
		}

		if ( $status >= 300 && $status < 400 ) {
			return array( 'Central redirected the request and the credential was deliberately not followed to the new host. Check the Source site setting.' );
		}

		return array( 'No HTTP status to go on. Check the Source site setting and the plugin log.' );
	}

	/**
	 * Read one line from STDIN without echoing it.
	 *
	 * Echo suppression is proven before anything is read, never assumed. A
	 * feature test cannot settle it: shell_exec() returns null both when the
	 * function is disabled and when the command ran and printed nothing, and
	 * Windows has no stty at all -- which is how the old predicate came to
	 * print "not echoed" over a terminal that was echoing. So the probe is
	 * `stty -g`: a non-empty answer proves stty exists, runs, and hands back a
	 * state to restore afterwards. When the answer is empty at a terminal this
	 * refuses to prompt, because a password typed into scrollback cannot be
	 * taken back whereas an error can be acted on.
	 *
	 * Terminal-ness itself is settled by stream_isatty(), which is core since
	 * PHP 7.2 and present on Windows, rather than by posix_isatty() alone: the
	 * old predicate collapsed to "no terminal" on a host without ext-posix --
	 * slim Docker images and Windows both -- and read the password silently
	 * with echo left on, which is the very trigger this fix exists for.
	 *
	 * When STDIN is not a terminal -- the documented `< secret.txt` form --
	 * there is no terminal to echo to, so the value is read silently with no
	 * prompt and no stty, exactly as before.
	 *
	 * @return string The value, canonicalised; empty when nothing was read.
	 */
	private function read_secret() {
		$saved = '';

		if ( function_exists( 'stream_isatty' ) ) {
			$tty = @stream_isatty( STDIN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns on a closed or non-stream STDIN.
		} elseif ( function_exists( 'posix_isatty' ) ) {
			$tty = @posix_isatty( STDIN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns on a closed or non-stream STDIN.
		} else {
			// Neither test is available, so whether this is a terminal cannot be
			// established. Assume it is: refusing a piped secret is recoverable
			// in one command, printing a typed one into scrollback is not.
			$tty = true;
		}

		if ( $tty && function_exists( 'shell_exec' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- probe for a working stty before a single character is typed.
			$saved = trim( (string) shell_exec( 'stty -g 2>/dev/null' ) );
		}

		if ( $tty && '' === $saved ) {
			WP_CLI::error( 'This terminal cannot suppress echo, so the application password would be printed. Pipe it in instead: wp wcac central-credential --user=<login> < secret.txt' );
		}

		if ( $tty ) {
			WP_CLI::log( 'Application password (not echoed):' );

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- the only portable way to stop a terminal echoing a secret.
			shell_exec( 'stty -echo' );
		}

		try {
			$line = fgets( STDIN );
		} finally {
			if ( $tty ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- restore the exact state the probe captured, not a blanket "stty echo".
				shell_exec( 'stty ' . escapeshellarg( $saved ) );
				WP_CLI::log( '' );
			}
		}

		if ( false === $line ) {
			return '';
		}

		return WCAC_Settings::normalise_secret( $line );
	}
}
