<?php
/**
 * WP-CLI commands.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the WPCredits program from the command line.
 *
 * A CLI path matters here because the sync is cron-driven: on a site with
 * WP-Cron disabled, or when a run has to be reproduced while reading the output,
 * `wp wpcredits sync_mentors` runs every phase to completion in the foreground.
 */
class WPCPM_CLI {

	/**
	 * Sync mentors and their assigned students from Airtable.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report what the sync would read without creating or changing any account.
	 *
	 * [--accept]
	 * : Run past the count check: take the Mentor role from every linked account the run did not read, even when Airtable returned under half as many mentors as there are linked accounts. For this run only, once the base has been checked.
	 *
	 * [--restart]
	 * : Start again from the beginning while a sync is already running. Without it the command refuses a sync that is running and has not stalled.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits sync_mentors
	 *     wp wpcredits sync_mentors --dry-run
	 *     wp wpcredits sync_mentors --accept
	 *     wp wpcredits sync_mentors --restart
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sync_mentors( $args, $assoc_args ) {
		unset( $args );

		// Once the site keeps the record the sync reads nothing, its dry run included: the site's sentence, asked before
		// the freeze as the sync asks it.
		if ( class_exists( 'WPCPM_Students_Sync' ) && WPCPM_Students_Sync::site_mode() ) {
			WP_CLI::error( WPCPM_Students_Sync::site_read_line() );
		}

		// While the record is frozen for the move the sync reads nothing, its dry run included: the Sync tab's line.
		if ( class_exists( 'WPCPM_People_Freeze' ) && WPCPM_People_Freeze::holds() ) {
			WP_CLI::error( WPCPM_People_Freeze::sync_line() );
		}

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			$this->dry_run();

			return;
		}

		// There is no browser here to drive the ticks, so the CLI runs them itself. A run already
		// going is not started over unless asked (1.123.58): the command says how.
		$started = WPCPM_Mentors_Sync::start( true, ! empty( $assoc_args['accept'] ), ! empty( $assoc_args['restart'] ) );

		if ( is_wp_error( $started ) && 'wpcpm_sync_running' === $started->get_error_code() ) {
			WP_CLI::error( __( 'A sync is already running. Run the command with --restart to start it again from the beginning.', 'wpcredits-program-manager' ) );
		}

		if ( is_wp_error( $started ) ) {
			WP_CLI::error( $started->get_error_message() );
		}

		$guard = 0;
		$seen  = '';

		// A turn in which the run's fill waits (a refused read, or the fill's lock: People R1, A17b) returns at once with
		// no error written; the command waits with it until the fill's time, and that turn is not counted against the
		// 200, so the turns never run out while the run waits. The fill bounds its own waits.
		while ( WPCPM_Mentors_Sync::is_running() && $guard < 200 ) {
			$progress = WPCPM_Mentors_Sync::progress();

			// One line per slice, so a long run visibly advances instead of
			// sitting silent for minutes.
			$line = sprintf(
				'[%3d%%] %s - %s',
				(int) $progress['percent'],
				$progress['label'] ? rtrim( $progress['label'], '…' ) : $progress['phase'],
				$progress['detail']
			);

			if ( $line !== $seen ) {
				WP_CLI::log( $line );
				$seen = $line;
			}

			WPCPM_Mentors_Sync::run_tick();

			$error = get_option( WPCPM_Mentors_Sync::OPT_ERROR );
			if ( $error && ! WPCPM_Mentors_Sync::is_stopped() ) {
				WP_CLI::error( $error );
			}

			$state = get_option( WPCPM_Mentors_Sync::OPT_STATE );
			$wait  = is_array( $state ) && class_exists( 'WPCPM_People_Fill' ) ? WPCPM_People_Fill::waiting( $state ) : 0;

			if ( $wait > 0 ) {
				// One capped step (`pause_until()` sleeps 60 seconds at most, fix round 1); the next turn, uncounted, finds
				// the fill still waiting until its time has come.
				WPCPM_People_Fill::pause_until( $wait );
				continue;
			}

			++$guard;
		}

		// The count check stopped the run before it took anyone's role: said in the command's own
		// words, which name --accept where the Sync tab names Run anyway (1.123.58).
		if ( WPCPM_Mentors_Sync::is_stopped() ) {
			$stop = WPCPM_Mentors_Sync::progress()['guard'];

			WP_CLI::error( WPCPM_Sync_Guard::command_sentence( (int) $stop['read'], (int) $stop['linked'] ) );
		}

		// The turns ran out with the run still going: it is not finished, and cron moves it on (People R1, A17b).
		$going = WPCPM_Mentors_Sync::is_running();

		if ( ! $going ) {
			WP_CLI::log( '[100%] ' . __( 'Finished.', 'wpcredits-program-manager' ) );
		}

		$report = get_option( WPCPM_Mentors_Sync::OPT_REPORT );
		$stats  = ( is_array( $report ) && isset( $report['stats'] ) ) ? $report['stats'] : array();

		foreach ( $stats as $key => $value ) {
			WP_CLI::log( sprintf( '%-24s %s', $key, $value ) );
		}

		$notices = ( is_array( $report ) && ! empty( $report['notices'] ) ) ? $report['notices'] : array();
		foreach ( $notices as $notice ) {
			WP_CLI::warning( $notice );
		}

		if ( $going ) {
			WP_CLI::warning( __( 'The sync is still running. Its next step runs by cron.', 'wpcredits-program-manager' ) );

			return;
		}

		WP_CLI::success( __( 'Mentor sync complete.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Show what one mentor's page will list.
	 *
	 * ## OPTIONS
	 *
	 * <mentor>
	 * : The mentor's WordPress username, email, or WordPress.org profile URL.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits mentor mentor-one
	 *     wp wpcredits mentor https://profiles.wordpress.org/mentor-one/
	 *
	 * @param array $args Positional arguments.
	 */
	public function mentor( $args ) {
		$needle = isset( $args[0] ) ? (string) $args[0] : '';

		// The lookup the abilities share: a login, then an address, then a WordPress.org profile address.
		$user = WPCPM_Mentors_Dashboard::find_mentor( $needle );

		if ( ! $user ) {
			WP_CLI::error( sprintf( 'No account found for "%s".', $needle ) );
		}

		$mentees = WPCPM_Mentors_Dashboard::get_mentees( $user->ID );

		WP_CLI::log( sprintf( '%s (%s) - %d student(s)', $user->display_name, $user->user_login, count( $mentees ) ) );

		if ( empty( $mentees ) ) {
			return;
		}

		$rows = array();
		foreach ( $mentees as $mentee ) {
			$rows[] = array(
				'name'        => isset( $mentee['name'] ) ? $mentee['name'] : '',
				'status'      => isset( $mentee['status'] ) ? $mentee['status'] : '',
				'start'       => isset( $mentee['start'] ) ? $mentee['start'] : '',
				'end'         => isset( $mentee['end'] ) ? $mentee['end'] : '',
				'tutor'       => isset( $mentee['tutor'] ) ? $mentee['tutor'] : '',
				'institution' => isset( $mentee['institution'] ) ? $mentee['institution'] : '',
				'wporg'       => isset( $mentee['username'] ) ? $mentee['username'] : '',
				'slack'       => isset( $mentee['slack'] ) ? $mentee['slack'] : '',
				'team'        => isset( $mentee['team'] ) ? $mentee['team'] : '',
			);
		}

		WP_CLI\Utils\format_items(
			'table',
			$rows,
			array( 'name', 'status', 'start', 'end', 'tutor', 'institution', 'wporg', 'slack', 'team' )
		);
	}

	/**
	 * Run the Mentor Status Checker.
	 *
	 * Checks every mentor application approved on this site, and every mentor holding the source
	 * status in Airtable (while Airtable is connected and Stop checking mentors in Airtable is not
	 * ticked), against their WordPress.org profile for the mentor's course completion. Reports only
	 * unless --promote is given, because promoting writes to the shared Airtable base and, where Make
	 * mentors from applications is on, makes mentors on this site.
	 *
	 * ## OPTIONS
	 *
	 * [--promote]
	 * : Also move mentors who qualify to the target status in Airtable, and make a mentor of each
	 *   approved application whose course shows (when Make mentors from applications is on).
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits check_mentors
	 *     wp wpcredits check_mentors --promote
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function check_mentors( $args, $assoc_args ) {
		unset( $args );

		$promote   = ! empty( $assoc_args['promote'] );
		$began     = time();
		$settings  = WPCPM_Mentor_Checker::config();
		$runner    = new WPCPM_Mentor_Checker_Runner( $settings );
		$seen      = 0;
		$site      = class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
		$connected = WPCPM_Mentor_Checker::is_configured();
		$reads     = ! $site && $connected && empty( $settings['skip_airtable'] );
		$how       = $promote ? sprintf( ' - will promote to "%s".', $settings['target_status'] ) : ' - report only.';

		// The sources the run reads, said first: the site's applications always, Airtable's mentors while
		// it holds the record, is connected and nobody has stopped checking them.
		if ( $reads ) {
			WP_CLI::log( sprintf( 'Checking the applications approved on this site and the Airtable mentors with status "%1$s" for "%2$s"%3$s', $settings['source_status'], $settings['course_title'], $how ) );
		} else {
			WP_CLI::log( sprintf( 'Checking the applications approved on this site for "%1$s"%2$s', $settings['course_title'], $how ) );
		}

		if ( ! $site && ! $connected ) {
			WP_CLI::log( 'Airtable is not connected: only the applications approved on this site are checked.' );
		}

		// One line per mentor, so a run over ~60 profiles visibly progresses
		// instead of sitting silent for several minutes.
		$result = $runner->run_all(
			$promote,
			static function ( $row ) use ( &$seen ) {
				++$seen;
				WP_CLI::log(
					sprintf(
						'[%3d] %-28s %-16s %s',
						$seen,
						mb_substr( isset( $row['name'] ) ? $row['name'] : '', 0, 28 ),
						isset( $row['state'] ) ? $row['state'] : '',
						'' !== WPCPM_Mentor_Checker_Runner::note_of( $row ) ? WPCPM_Mentor_Checker_Runner::note_of( $row ) : ( isset( $row['message'] ) ? $row['message'] : '' )
					)
				);
			}
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		// Airtable's mentors were left out because it could not be read: the counts below are the site's.
		if ( ! empty( $result['airtable_error'] ) ) {
			WP_CLI::warning( sprintf( 'Airtable could not be read, so its mentors were left out of this run: %s', $result['airtable_error'] ) );
		}

		foreach ( $result['summary'] as $key => $value ) {
			WP_CLI::log( sprintf( '%-12s %s', $key, $value ) );
		}

		// The run's end sent what it promoted to Slack (`WPCPM_Mentor_Checker_Slack`); say how that went,
		// nothing about a message older than the run, and how many wait if its send could not go.
		$slack = WPCPM_Mentor_Checker_Slack::status_sentence( $began );

		if ( '' !== $slack ) {
			WP_CLI::log( $slack );
		}

		WP_CLI::success( __( 'Mentor status check complete.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Re-create the custom roles and their capabilities.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits roles
	 */
	public function roles() {
		WPCPM_Roles::register();

		foreach ( WPCPM_Roles::custom_roles() as $slug => $role ) {
			$exists = get_role( $slug ) instanceof WP_Role;
			WP_CLI::log( sprintf( '%-22s %s', $slug, $exists ? 'ok' : 'MISSING' ) );
		}

		WP_CLI::success( __( 'Roles registered.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Put the four original tracks into the Track Builder, from the seeds the plugin ships.
	 *
	 * Each is created published, its definition and its published copy both the seed, and the
	 * published tracks are compiled, so the site runs the four at once. A seed whose status or key the
	 * Track Builder already holds is passed over, so running this twice creates nothing the second
	 * time. A site does this once on its own, the first time it runs the Track Builder; the command is
	 * for a site that needs it again. Every seed is tried before the exit code says that one failed,
	 * since a second run creates only what is missing (the design's decision 33): a seed WordPress
	 * refused to publish is not left behind as a draft for that run to pass over.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits seed_tracks
	 */
	public function seed_tracks() {
		$failed = array();

		// `seed()` compiles once it has tried every seed, so the command compiles nothing of its own.
		foreach ( WPCPM_Track_Store::seed() as $key => $result ) {
			if ( is_wp_error( $result ) ) {
				$failed[] = (string) $key;
				WP_CLI::warning( sprintf( '%s: %s', $key, $result->get_error_message() ) );
			} elseif ( $result ) {
				WP_CLI::log( sprintf( '%-6s created as track %d and published', $key, $result ) );
			} else {
				WP_CLI::log( sprintf( '%-6s already in the Track Builder', $key ) );
			}
		}

		if ( array() !== $failed ) {
			WP_CLI::error( sprintf( 'Not created: %s. The others are in the Track Builder; run the command again once the reason is put right.', implode( ', ', $failed ) ) );
		}

		WP_CLI::success( __( 'The four original tracks are in the Track Builder, and every published track is compiled.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Fill, once, what the Institutions screens read from the site instead of Airtable.
	 *
	 * Gives each country its contact's Administrator as the area (the regions stay empty: move Administrators
	 * to regions on the Institutions settings afterwards), keeps each Administrator's booking link, assigns
	 * each institution to its country's Administrator or else to the one its Original program manager column
	 * names, and adds each school's tutors from the Tutors table. It never replaces what the site holds
	 * already (areas, a booking link, an assignee, a listed tutor), sends no email, and reads Airtable only
	 * for three tables. Run it with --dry-run first: the summary names each school it cannot assign and why.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Print what would be written, and write nothing.
	 *
	 * [--yes]
	 * : Write without asking first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits institutions_seed --dry-run
	 *     wp wpcredits institutions_seed
	 *     wp wpcredits institutions_seed --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function institutions_seed( $args, $assoc_args ) {
		unset( $args );

		$plan = WPCPM_Institution_Seed::plan( $this->seed_client() );

		if ( is_wp_error( $plan ) ) {
			WP_CLI::error( $plan->get_error_message() );
		}

		foreach ( WPCPM_Institution_Seed::summary( $plan ) as $line ) {
			WP_CLI::log( $line );
		}

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			WP_CLI::success( __( 'Dry run: nothing was written.', 'wpcredits-program-manager' ) );

			return;
		}

		WP_CLI::confirm( __( 'Write this to the site?', 'wpcredits-program-manager' ), $assoc_args );

		$done     = WPCPM_Institution_Seed::apply( $plan );
		$assigned = $done['assigned_area'] + $done['assigned_original'];
		$written  = sprintf(
			/* translators: 1: countries given an Administrator, 2: booking links added, 3: institutions assigned, 4: tutors added; each a phrase with its number. */
			__( 'Written: %1$s; %2$s; %3$s; %4$s.', 'wpcredits-program-manager' ),
			/* translators: %d: how many countries. */
			sprintf( _n( '%d country is given an Administrator', '%d countries are given an Administrator', $done['areas'], 'wpcredits-program-manager' ), $done['areas'] ),
			/* translators: %d: how many booking links. */
			sprintf( _n( '%d booking link is added', '%d booking links are added', $done['booking'], 'wpcredits-program-manager' ), $done['booking'] ),
			/* translators: %d: how many institutions. */
			sprintf( _n( '%d institution is assigned', '%d institutions are assigned', $assigned, 'wpcredits-program-manager' ), $assigned ),
			/* translators: %d: how many tutors. */
			sprintf( _n( '%d tutor is added', '%d tutors are added', $done['tutors'], 'wpcredits-program-manager' ), $done['tutors'] )
		);

		if ( array() !== $done['failed'] ) {
			WP_CLI::log( $written );
			WP_CLI::error(
				sprintf(
					/* translators: %s: one sentence for each thing that was not written, run together. */
					__( 'Not everything was written. %s', 'wpcredits-program-manager' ),
					implode( ' ', $done['failed'] )
				)
			);
		}

		WP_CLI::success( $written );
	}

	/**
	 * Bring over, once and before the switch, what Airtable alone holds of the talks.
	 *
	 * Reads the talks columns, the application's answers, Notes, Comments and the person who first handled each
	 * institution, the Outreach Tracker, the Tutors table and every record's comments, and writes them as the site's
	 * dormant record: fields only where the site has none, notes, leads, tutors and the assignments still missing.
	 * It asks for an institutions sync no older than 30 minutes and refuses once the site keeps the record. It sends
	 * no email and writes nothing to Airtable, and a second run adds nothing twice. Run it with --dry-run first: the
	 * summary names every owner and country it cannot place, for an Administrator to settle before the switch.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Print what would be written, and write nothing.
	 *
	 * [--skip-comments]
	 * : Leave the record comments unread, for a token without the data.recordComments:read scope. A later run
	 * without it brings them over.
	 *
	 * [--save=<file>]
	 * : Write what was read to this file, as JSON, for the rehearsal on a copy of the site. It holds personal data:
	 * keep it under ~/Projects/wpcredits-airtable-exit/, never in a repository or on the site. With - it goes to
	 * standard output, the summary to standard error, and nothing is written to the site.
	 *
	 * [--from=<file>]
	 * : Read a file --save wrote, instead of Airtable.
	 *
	 * [--yes]
	 * : Write without asking first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits institutions_import --dry-run
	 *     wp wpcredits institutions_import --dry-run --save="$HOME/Projects/wpcredits-airtable-exit/read.json"
	 *     wp wpcredits institutions_import --from="$HOME/Projects/wpcredits-airtable-exit/read.json"
	 *     wp wpcredits institutions_import --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function institutions_import( $args, $assoc_args ) {
		unset( $args );

		$save   = isset( $assoc_args['save'] ) ? (string) $assoc_args['save'] : '';
		$piped  = '-' === $save;
		$from   = isset( $assoc_args['from'] ) ? (string) $assoc_args['from'] : '';
		$say    = function ( $line ) use ( $piped ) {
			if ( $piped ) {
				$this->to_stderr( $line );
			} else {
				WP_CLI::log( $line );
			}
		};
		$ready  = WPCPM_Institutions_Move::ready( time() );
		$client = null;

		if ( '' === $from ) {
			if ( is_wp_error( $ready ) ) {
				WP_CLI::error( $ready->get_error_message() );
			}

			$client = $this->seed_client();
		}

		$read = '' !== $from
			? WPCPM_Institutions_Move::read_file( $from )
			: WPCPM_Institutions_Move::read( $client, array( 'comments' => empty( $assoc_args['skip-comments'] ) ) );

		if ( is_wp_error( $read ) ) {
			WP_CLI::error( $read->get_error_message() );
		}

		if ( $piped ) {
			$this->to_stdout( WPCPM_Institutions_Move::encode( $read ) );
		} elseif ( '' !== $save ) {
			$saved = WPCPM_Institutions_Move::save( $read, $save );

			if ( is_wp_error( $saved ) ) {
				WP_CLI::error( $saved->get_error_message() );
			}

			/* translators: %s: a file's path. */
			$say( sprintf( __( 'The read is saved in %s, for your account alone.', 'wpcredits-program-manager' ), $save ) );
		}

		$plan = WPCPM_Institutions_Move::plan( $read );

		if ( is_wp_error( $plan ) ) {
			WP_CLI::error( $plan->get_error_message() );
		}

		foreach ( WPCPM_Institutions_Move::summary( $plan ) as $line ) {
			$say( $line );
		}

		if ( ! empty( $assoc_args['dry-run'] ) || $piped ) {
			if ( $piped ) {
				$this->to_stderr( __( 'Dry run: nothing was written.', 'wpcredits-program-manager' ) );
			} else {
				WP_CLI::success( __( 'Dry run: nothing was written.', 'wpcredits-program-manager' ) );
			}

			return;
		}

		WP_CLI::confirm( __( 'Write this to the site?', 'wpcredits-program-manager' ), $assoc_args );

		$done = WPCPM_Institutions_Move::apply( $plan );

		if ( is_wp_error( $done ) ) {
			WP_CLI::error( $done->get_error_message() );
		}

		$written = WPCPM_Institutions_Move::written( $done );

		if ( array() !== $done['failed'] ) {
			WP_CLI::log( $written );
			WP_CLI::error(
				sprintf(
					/* translators: %s: one sentence for each thing that was not written, run together. */
					__( 'Not everything was written. %s', 'wpcredits-program-manager' ),
					implode( ' ', $done['failed'] )
				)
			);
		}

		WP_CLI::success( $written );
	}

	/**
	 * Read what the fill of the site's record does not carry of the students and mentors, and plan it.
	 *
	 * Reads every row of Students, Students Reports, Feedback and Mentors, with the columns the record takes and the
	 * mentor application's answers, and plans an application for each Mentors row at Vetted - positive that has none
	 * on the site. While the site does not yet keep the record, a run that writes puts each planned application on the
	 * site once, on the live site as on a copy, and, from a read of Airtable rather than of a saved file, the records'
	 * Notes cells and, unless --skip-comments, the record comments. A written application waits: no queue, feed,
	 * checker or lapse reaches it until the switch. The Notes cells and the record comments come with the site's
	 * privacy tools, and none is read without them. Once the site keeps the record, only --comments-only writes, and
	 * only the record comments. The held columns are read only by --archive=- --held. No certificate code is read, no
	 * email is sent, no account is made and nothing is written to Airtable.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Print what would be written, and write nothing.
	 *
	 * [--since-last]
	 * : Leave out the rows that have not changed since the last run that wrote.
	 *
	 * [--files]
	 * : On a run that writes, list the Students Reports screenshots of the rows read, and fetch them where the site
	 * may; on any other run, count them.
	 *
	 * [--save=<file>]
	 * : Write what was read to this file, as JSON, for the rehearsal on a copy of the site. It holds personal data:
	 * keep it under ~/Projects/wpcredits-airtable-exit/, never in a repository or on the site. With - it goes to
	 * standard output, the summary to standard error, and nothing is written to the site.
	 *
	 * [--from=<file>]
	 * : Read a file --save wrote, instead of Airtable.
	 *
	 * [--archive=<file>]
	 * : A run of its own, with no other option but --held: write the private archive of what does not come over, rows
	 * only and no file's bytes. With - it goes to standard output, and nothing is left on the server's disk.
	 *
	 * [--held]
	 * : With --archive=- alone, keep the held columns in the archive, on standard output only, while the site's
	 * privacy tools are loaded.
	 *
	 * [--skip-comments]
	 * : Leave the record comments unread, for a token without the data.recordComments:read scope. A later run
	 * without it brings them over.
	 *
	 * [--comments-only]
	 * : A run of its own, with --yes alone: read the record comments of every record the site holds once more, and
	 * bring over the ones not here yet. It reads no table, and it is the one run that works once the site keeps the
	 * record.
	 *
	 * [--yes]
	 * : Write without asking first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_import --dry-run
	 *     wp wpcredits people_import --dry-run --save=-
	 *     wp wpcredits people_import --from="$HOME/Projects/wpcredits-airtable-exit/people-read.json" --yes
	 *     wp wpcredits people_import --archive=-
	 *     wp wpcredits people_import --comments-only --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_import( $args, $assoc_args ) {
		WPCPM_People_Move::command( $args, $assoc_args, isset( $assoc_args['from'] ) ? null : $this->seed_client() );
	}

	/**
	 * Print the report of differences the last fill of the site's record stored.
	 *
	 * The report lists what blocks the move of the students and mentors and what is good to know, and every
	 * difference between what the site shows today and what the site's record would show. It builds nothing and
	 * writes nothing: a fill builds the report when it finishes.
	 *
	 * ## OPTIONS
	 *
	 * [--counts]
	 * : Print the counts alone, with no name, no address and no record ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_parity
	 *     wp wpcredits people_parity --counts
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_parity( $args, $assoc_args ) {
		WPCPM_People_Parity::command( $args, $assoc_args );
	}

	/**
	 * Print what the site still owes Airtable before the freeze, and with --write write every waiting or failed registration now.
	 *
	 * ## OPTIONS
	 *
	 * [--write]
	 * : Write every waiting or failed registration to Airtable now.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_owed
	 *     wp wpcredits people_owed --write
	 *
	 * @subcommand people_owed
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_owed( $args, $assoc_args ) {
		WPCPM_People_Owed::command( $args, $assoc_args );
	}

	/**
	 * Freeze the students' and mentors' record for the move, move the time the freeze ends, or lift it.
	 *
	 * While the record is frozen, every save of a student's or a mentor's row waits, with what was typed kept, and
	 * neither sync runs; everything can still be read. The freeze never lifts by itself at its time: only off, the
	 * switch's last step or its abandon ends it. It is refused while a sync is running. Its time can be moved once, by
	 * 30 minutes at most. Run it with --user, so the history names who froze the record.
	 *
	 * ## OPTIONS
	 *
	 * <on|off>
	 * : on freezes the record, or moves the time a freeze ends; off lifts it.
	 *
	 * [--until=<datetime>]
	 * : With on: the time the freeze is planned to end, in UTC, as "2026-12-28 02:00".
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_freeze on --until="2026-12-28 02:00"
	 *     wp wpcredits people_freeze off
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_freeze( $args, $assoc_args ) {
		WPCPM_People_Freeze::command( (array) $args, (array) $assoc_args );
	}

	/**
	 * Print every change the site made to the students' and mentors' record since a time, as CSV, for typing into Airtable after a way back.
	 *
	 * ## OPTIONS
	 *
	 * --since=<time>
	 * : The time to list from, in UTC, as "2026-12-28 02:00", or a Unix time.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_changes --since="2026-12-28 02:00" > changes.csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_changes( $args, $assoc_args ) {
		WPCPM_People_Changes::command( (array) $args, (array) $assoc_args );
	}

	/**
	 * Write a track's certificate rule into its stored definition and its published copy, or take it away. The rule is read from standard input as JSON. Nothing is published or compiled.
	 *
	 * ## OPTIONS
	 *
	 * <track>
	 * : The track's key.
	 *
	 * [--remove]
	 * : Take the track's rule away. Nothing is read from standard input.
	 *
	 * [--dry-run]
	 * : Check the rule and print what would be written or removed, writing nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits track_certificate track-a < rule.json
	 *     wp wpcredits track_certificate track-a --dry-run < rule.json
	 *     wp wpcredits track_certificate track-a --remove
	 *     wp wpcredits track_certificate track-a --remove --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function track_certificate( $args, $assoc_args ) {
		WPCPM_Track_Store::certificate_command( $args, $assoc_args );
	}

	/**
	 * Keep a track's certificate code, sealed.
	 *
	 * Give the track's key as the one argument and the code on standard input, for example: wp wpcredits certificate_code track-a < code.txt. The code is never taken from an argument or an option, so it stays out of the shell's history, and nothing typed after the track's key is printed back. This command declares no options on purpose: WP-CLI then checks none and prompts for none, so it cannot print what was typed.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function certificate_code( $args, $assoc_args ) {
		WPCPM_Certificate_Codes::command( $args, $assoc_args );
	}

	/**
	 * Rebuild every view of the students' and mentors' record from the record, once the site keeps it.
	 *
	 * Writes again, from the record, the list the Students and Mentors views read, every school's roster, the mentor
	 * directory and the sponsorship list, every mentor's list of students, and each student's and mentor's account
	 * keys. Run it when a view says something the record does not. It changes no record and no role, sends no email,
	 * asks Airtable nothing and fetches no profile. It prints counts only: no name, no address and no key.
	 * Cleared counts the accounts that held a student's or a mentor's keys and hold no record of that kind any more:
	 * their keys are taken away and they are marked inactive. A change saved while it runs is put right at its end, for each
	 * person the history names: that reads the record afresh only where the site's object cache lets this run forget
	 * what it read (`wp_cache_flush_runtime()`). On the live site one run makes some 20,000 to 36,000 database queries
	 * and takes some 10 to 40 seconds. Before the site keeps the record it writes nothing.
	 *
	 * ## OPTIONS
	 *
	 * --rebuild
	 * : Rebuild every view. Without --yes it says what it would do and writes nothing.
	 *
	 * [--yes]
	 * : Write the views.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_views --rebuild
	 *     wp wpcredits people_views --rebuild --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_views( $args, $assoc_args ) {
		WPCPM_People_Views::command( (array) $args, (array) $assoc_args );
	}

	/**
	 * Move the students' and mentors' record from Airtable to the site, on the day of the move, with the record frozen.
	 *
	 * Prints the Airtable steps of the day first. Then it runs the move in eight steps, in order: it compares the site's
	 * record with Airtable once more, writing nothing, and asks every condition of the move; it rebuilds the views and
	 * the accounts' keys from the record; it retires the Airtable tools; and in its seventh step the site starts keeping
	 * the record. Each step is stamped when it ends. When a step is refused, or the run is stopped, nothing after it
	 * runs: run the command again and it goes on from the first step not stamped, never doing a stamped step twice. It
	 * prints one line a step, counts only: no name, no address and no key. It writes nothing to Airtable. Only its last
	 * step sends email: it lifts the freeze and, once for each registration made during it, emails Administrators that a
	 * student registered and the student that the registration arrived (or was registered already). Run it with --user,
	 * so the steps and the history name who made the move.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Print every condition of the move as it stands now, met or not, and how many accounts' keys the move would
	 * clear. Nothing is compared with Airtable and nothing is written.
	 *
	 * [--abandon]
	 * : Give the sitting up before the site keeps the record: it undoes the steps made so far, lifts the freeze, and
	 * sends the registered already email to each student the sitting filed so with nothing sent. It prints counts and
	 * post IDs only. Run it with --user. Given with --dry-run, nothing is abandoned: it says what an abandon would do,
	 * and writes nothing.
	 *
	 * [--yes]
	 * : Confirm that the Airtable steps it prints first are done. Without it the move does not go past its first step.
	 *
	 * [--stop-after=<step>]
	 * : On a rehearsal copy only: stop once this step (1 to 8) is done, to run the command again from the next one.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_switch --dry-run
	 *     wp wpcredits people_switch --yes --user=<login>
	 *     wp wpcredits people_switch --abandon --user=<login>
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_switch( $args, $assoc_args ) {
		// An option it does not take is said before the client is built, so a site without Airtable hears the same.
		$refused = WPCPM_People_Switch::options_refusal( (array) $args, (array) $assoc_args );

		if ( '' !== $refused ) {
			WP_CLI::error( $refused );
		}

		WPCPM_People_Switch::command( (array) $args, (array) $assoc_args, isset( $assoc_args['dry-run'] ) || isset( $assoc_args['abandon'] ) ? null : $this->seed_client() );
	}

	/**
	 * List the accounts kept on the way back, or clear their stamp.
	 *
	 * When the students' and mentors' record is turned back to Airtable, every account changed on the site after the
	 * move is stamped as kept: neither sync takes its role, its school or its list of students. This prints one account
	 * ID a line, then how many. It prints IDs only: no login, no name and no address.
	 *
	 * ## OPTIONS
	 *
	 * [--clear]
	 * : Clear the stamp of every kept account, so the next sync treats each as any other and may take a role away.
	 * Without --yes it says what it would do, and clears nothing.
	 *
	 * [--yes]
	 * : With --clear: clear the stamps.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_kept
	 *     wp wpcredits people_kept --clear --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_kept( $args, $assoc_args ) {
		WPCPM_People_Switch::kept_command( (array) $args, (array) $assoc_args );
	}

	/**
	 * Fill the site's own record of students and mentors from Airtable, both groups to the end, in one go.
	 *
	 * Reads every row of the Students, Students Reports, Feedback and Mentors tables, writes the site's own record of
	 * students and mentors, and builds the report of differences. It lists the files of the Students Reports rows and
	 * fetches none. It sends no email, makes no account, changes no role and writes nothing to Airtable. What a person sees on
	 * the site does not read this record until the move. A table read short or failed writes nothing at all. It refuses
	 * while another fill is running, and prints counts only: no name, no address and no record ID.
	 *
	 * ## OPTIONS
	 *
	 * [--remove=<key>]
	 * : Remove one record from the site's record (an enrollment or a mentor record, by its key) instead of filling. It
	 * is given the removed status; nothing is deleted. Without --yes it says what would be removed, and removes nothing.
	 *
	 * [--yes]
	 * : With --remove: remove it. Run with --user, the account must be an Administrator's account.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits people_fill
	 *     wp wpcredits people_fill --remove=<key> --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function people_fill( $args, $assoc_args ) {
		unset( $args );

		// Once the site keeps the record the command reads nothing, a removal as much as a fill: the site's sentence,
		// before a client is built, so it comes before "Airtable is not configured." (`WPCPM_People_Fill::run()` refuses
		// the same for any other caller).
		if ( class_exists( 'WPCPM_Students_Sync' ) && WPCPM_Students_Sync::site_mode() ) {
			WP_CLI::error( WPCPM_Students_Sync::site_read_line() );
		}

		// --remove given selects the removal whatever its value: an empty key is refused, never a fill (fix round 1).
		$summary = isset( $assoc_args['remove'] )
			? WPCPM_People_Fill::run(
				null,
				array(
					'remove' => is_string( $assoc_args['remove'] ) ? $assoc_args['remove'] : '',
					'yes'    => ! empty( $assoc_args['yes'] ),
					'actor'  => get_current_user_id(),
				)
			)
			: WPCPM_People_Fill::run( $this->seed_client() );

		if ( is_wp_error( $summary ) ) {
			WP_CLI::error( $summary->get_error_message() );
		}

		foreach ( (array) $summary['lines'] as $line ) {
			WP_CLI::log( $line );
		}

		// A removal's preview did what was asked: its sentence, and exit code 0.
		if ( ! empty( $summary['preview'] ) ) {
			WP_CLI::log( (string) $summary['message'] );

			return;
		}

		if ( empty( $summary['complete'] ) ) {
			WP_CLI::error( (string) $summary['error'] );
		}

		WP_CLI::success( (string) $summary['message'] );
	}

	/**
	 * Write to standard output: the saved read, for `--save=-`. Not a command; a suite stands it in.
	 *
	 * @param string $text The text.
	 */
	protected function to_stdout( $text ) {
		fwrite( STDOUT, $text . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The command's own output stream.
	}

	/**
	 * Write a line to standard error, beside a read piped to standard output. Not a command; a suite stands it in.
	 *
	 * @param string $line The line.
	 */
	protected function to_stderr( $line ) {
		fwrite( STDERR, $line . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The command's own error stream.
	}

	/**
	 * The Airtable client the seed reads through, or the command's error when Airtable is not connected.
	 *
	 * Not a command: it is not public, and a suite stands it in.
	 *
	 * @return WPCPM_Airtable
	 */
	protected function seed_client() {
		if ( ! WPCPM_Settings::is_connected() ) {
			WP_CLI::error( 'Airtable is not configured.' );
		}

		return new WPCPM_Airtable( WPCPM_Settings::get() );
	}

	/**
	 * Show the outcome figures the site counts for its homepage, or read them again from Airtable.
	 *
	 * With no option, prints the stored set, when it was read, what the homepage may show of it, and
	 * the last attempt. The weekly event reads the figures every Monday after the public dashboard's
	 * build; --refresh reads them at once, without waiting for it.
	 *
	 * ## OPTIONS
	 *
	 * [--refresh]
	 * : Read Airtable now, and store the figures when every guard holds.
	 *
	 * [--dry-run]
	 * : With --refresh: print the counts, graduates (G) and dropouts (D), and for each survey question the answers of Likely (P) of every answer to it (N), and the name the base gives each of the four field IDs, and store nothing.
	 *
	 * [--accept]
	 * : With --refresh: store the figures although they fell or moved more than the guards allow, once a person has checked them. A count of zero is never stored.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits outcome_figures
	 *     wp wpcredits outcome_figures --refresh --dry-run
	 *     wp wpcredits outcome_figures --refresh
	 *     wp wpcredits outcome_figures --refresh --accept
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function outcome_figures( $args, $assoc_args ) {
		unset( $args );

		$refresh = ! empty( $assoc_args['refresh'] );
		$dry_run = ! empty( $assoc_args['dry-run'] );
		$accept  = ! empty( $assoc_args['accept'] );

		if ( ( $dry_run || $accept ) && ! $refresh ) {
			WP_CLI::error( '--dry-run and --accept go with --refresh.' );
		}

		if ( $dry_run && $accept ) {
			WP_CLI::error( 'Use --dry-run or --accept, not both.' );
		}

		if ( ! $refresh ) {
			$this->outcome_figures_stored();

			return;
		}

		$run = WPCPM_Outcome_Figures::refresh(
			array(
				'dry_run' => $dry_run,
				'accept'  => $accept,
			)
		);

		if ( 'not_connected' === $run['result'] ) {
			WP_CLI::error( 'Airtable is not configured.' );
		}

		if ( in_array( $run['result'], array( 'busy', 'failed' ), true ) ) {
			WP_CLI::error( $run['message'] );
		}

		$this->outcome_figures_counts( $run );

		if ( $dry_run ) {
			$names = WPCPM_Outcome_Figures::field_names();

			if ( is_wp_error( $names ) ) {
				WP_CLI::warning( sprintf( 'The base\'s names for the four fields could not be read: %s', $names->get_error_message() ) );
			} else {
				WP_CLI::log( 'The base\'s names for the four field IDs:' );

				foreach ( $names as $id => $name ) {
					WP_CLI::log( sprintf( '  %-20s %s', $id, '' === $name ? '(not in its table)' : $name ) );
				}
			}

			WP_CLI::success( 'Dry run complete - nothing was stored.' );

			return;
		}

		if ( 'held' === $run['result'] ) {
			// A count of zero is held whatever the flag, so --accept is no way out of it.
			$next = 'zero' === $run['reason']
				? ' Nothing was stored. --accept never stores a count of zero; a zero usually means a renamed status or answer, so check the base with --refresh --dry-run.'
				: ' Nothing was stored. Once the counts above are checked, --refresh --accept stores them.';

			WP_CLI::error( $run['message'] . $next );
		}

		WP_CLI::success( __( 'The outcome figures are stored.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Make the Start here page and the Team Matcher page, as the first-week checklist's switch does.
	 *
	 * A page that already exists, at its slug or in its option, is kept as it is. The Team Matcher page
	 * is made only while the Find Your Team plugin is active.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits start_pages
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function start_pages( $args, $assoc_args ) {
		$ids     = WPCPM_Start_Pages::ensure_pages();
		$start   = WPCPM_Start_Pages::start_url();
		$matcher = WPCPM_Start_Pages::matcher_url();

		if ( 0 < $ids['start'] ) {
			WP_CLI::log( sprintf( 'Start here: page %1$d, %2$s', $ids['start'], $start ? $start : 'not published' ) );
		} else {
			WP_CLI::warning( 'The Start here page could not be made.' );
		}

		if ( 0 < $ids['matcher'] ) {
			WP_CLI::log( sprintf( 'Team Matcher: page %1$d, %2$s', $ids['matcher'], $matcher ? $matcher : 'not published' ) );
		} else {
			WP_CLI::log( 'Team Matcher: no page, because the Find Your Team plugin is not active. Run this again once it is.' );
		}

		if ( 0 < $ids['start'] ) {
			WP_CLI::success( 'The start pages are in place.' );
		}
	}

	/**
	 * The stored set, what the homepage may show of it, and the last attempt.
	 */
	private function outcome_figures_stored() {
		$set   = WPCPM_Outcome_Figures::stored();
		$shown = WPCPM_Outcome_Figures::published();
		$last  = WPCPM_Outcome_Figures::status();

		if ( array() === $set ) {
			WP_CLI::log( 'No figures are stored yet.' );
		} else {
			WP_CLI::log( sprintf( 'Stored, read %s UTC:', gmdate( 'Y-m-d H:i', (int) $set['read'] ) ) );

			foreach ( WPCPM_Outcome_Figures::FIGURES as $key ) {
				WP_CLI::log( sprintf( '  %-11s %3d%%, %d of %d', $key, $set[ $key ]['share'], $set[ $key ]['count'], $set[ $key ]['n'] ) );
			}
		}

		WP_CLI::log( sprintf( 'Shown on the homepage: %s', array() === $shown ? 'none' : implode( ', ', array_keys( $shown['figures'] ) ) ) );

		if ( array() !== $last ) {
			// The run option is read as the syncs row reads it: a part missing, or not the type a run
			// writes (the option edited by hand, say), is left out rather than printed as a warning.
			$time    = isset( $last['time'] ) && is_int( $last['time'] ) ? $last['time'] : 0;
			$result  = is_string( $last['result'] ) ? $last['result'] : 'unknown';
			$message = isset( $last['message'] ) && is_string( $last['message'] ) ? $last['message'] : '';

			WP_CLI::log( sprintf( 'Last attempt%s: %s%s', $time > 0 ? ', ' . gmdate( 'Y-m-d H:i', $time ) . ' UTC' : '', $result, '' === $message ? '' : ' - ' . $message ) );
		}

		WP_CLI::success( 'Nothing was read or stored.' );
	}

	/**
	 * What a read counted: the four counts of the parity check, and each share.
	 *
	 * @param array $run What `WPCPM_Outcome_Figures::refresh()` returned.
	 */
	private function outcome_figures_counts( array $run ) {
		$graduation = $run['figures']['graduation'];

		WP_CLI::log( sprintf( 'Students Reports: %d rows read', $run['rows']['reports'] ) );
		WP_CLI::log( sprintf( '  Graduates (G):           %d', $graduation['count'] ) );
		WP_CLI::log( sprintf( '  Dropped out (D):         %d', $graduation['n'] - $graduation['count'] ) );
		WP_CLI::log( sprintf( '  Graduation share:        %s of %d', $this->outcome_share( $graduation['share'] ), $graduation['n'] ) );
		WP_CLI::log( sprintf( 'Feedback: %d rows read (P: the answers of Likely, N: every answer to the question)', $run['rows']['feedback'] ) );

		$questions = array(
			'recommend' => 'Would recommend',
			'keep'      => 'Keep contributing',
		);

		foreach ( $questions as $key => $label ) {
			$figure = $run['figures'][ $key ];

			WP_CLI::log( sprintf( '  %-24s P %d of N %d, %s', $label . ':', $figure['count'], $figure['n'], $this->outcome_share( $figure['share'] ) ) );
		}
	}

	/**
	 * A share as the command prints it.
	 *
	 * @param int|null $share The share, or null when nothing was counted.
	 * @return string
	 */
	private function outcome_share( $share ) {
		return null === $share ? 'no share' : $share . '%';
	}

	/**
	 * Show how each mentor uses the site: sign-ins, visits, students, schedule, notes and calls.
	 *
	 * Reads only. The figures are the Mentors screen's Engagement tab's and the Administrator
	 * Dashboard's Mentor engagement card's, counted the same way. The per-row dates are UTC.
	 *
	 * ## OPTIONS
	 *
	 * [--summary]
	 * : Print the headline figures instead of one row per mentor.
	 *
	 * [--view=<view>]
	 * : One of the Engagement tab's views: all, active, students, never, quiet, idle, no-hours, staff. Default: all.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default: table.
	 *
	 * [--now=<time>]
	 * : Count as of this Unix time (a positive whole number) instead of now.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits mentor_engagement --summary
	 *     wp wpcredits mentor_engagement --summary --format=json
	 *     wp wpcredits mentor_engagement --view=never --format=csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function mentor_engagement( $args, $assoc_args ) {
		unset( $args );

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$view   = isset( $assoc_args['view'] ) ? (string) $assoc_args['view'] : WPCPM_Mentor_Engagement::VIEW_ALL;
		$views  = WPCPM_Mentor_Engagement::views();

		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			WP_CLI::error( 'Use --format=table, json or csv.' );
		}

		if ( ! isset( $views[ $view ] ) ) {
			WP_CLI::error( sprintf( 'There is no view "%1$s". Use one of: %2$s.', $view, implode( ', ', array_keys( $views ) ) ) );
		}

		$now = 0;

		if ( isset( $assoc_args['now'] ) ) {
			$given = $assoc_args['now'];

			if ( ! ( is_int( $given ) || is_string( $given ) ) || ! ctype_digit( (string) $given ) || (int) $given <= 0 ) {
				WP_CLI::error( 'Use --now=<Unix time>.' );
			}

			$now = (int) $given;
		}

		if ( ! empty( $assoc_args['summary'] ) && isset( $assoc_args['view'] ) ) {
			WP_CLI::warning( '--view is ignored with --summary.' );
		}

		$report = WPCPM_Mentor_Engagement::report( $now );

		if ( ! empty( $assoc_args['summary'] ) ) {
			if ( 'json' === $format ) {
				WP_CLI::line( (string) wp_json_encode( $report['summary'] ) );

				return;
			}

			$items = array();

			foreach ( $report['summary'] as $figure => $value ) {
				$items[] = array(
					'figure' => $figure,
					'value'  => $value,
				);
			}

			WP_CLI\Utils\format_items( $format, $items, array( 'figure', 'value' ) );

			return;
		}

		$rows = array();

		foreach ( WPCPM_Mentor_Engagement::sorted( $report['rows'] ) as $row ) {
			if ( WPCPM_Mentor_Engagement::in_view( $row, $view ) ) {
				$rows[] = WPCPM_Mentor_Engagement::export_row( $row );
			}
		}

		WP_CLI\Utils\format_items( $format, $rows, WPCPM_Mentor_Engagement::EXPORT_FIELDS );
	}

	/**
	 * List the latest calls Claude access has logged, newest first.
	 *
	 * Reads only. The rows are the Latest calls table's on Settings > Security, which shows the newest
	 * hundred; this lists up to a thousand. Every call to an ability is a row, answered, refused or failed: the
	 * account that asked, the name of the application password it used, the ability (empty for a call the
	 * door turned away before any ability was named), the outcome and, for a refusal or a failure, the
	 * reason, how many rows of the program's records went out, and the milliseconds the answer took. The
	 * times are the site's own, in its date and time formats. JSON and CSV also say what was asked (input,
	 * as JSON) and which records went out (records, their IDs), after the reason; the table does not, to
	 * stay narrow. A row older than the Keep the log for setting is deleted by the daily sweep.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : How many calls at most, from 1 to 1000; a number outside that is held to the nearest end of it. Default: 100.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default: table. JSON and CSV add two columns after reason: input (what was asked, as JSON) and records (the IDs of the records that went out).
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits mcp_log
	 *     wp wpcredits mcp_log --limit=500 --format=csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function mcp_log( $args, $assoc_args ) {
		unset( $args );

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$limit  = 100;

		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			WP_CLI::error( 'Use --format=table, json or csv.' );
		}

		if ( isset( $assoc_args['limit'] ) ) {
			$given = $assoc_args['limit'];

			if ( ! ( is_int( $given ) || is_string( $given ) ) || 1 !== preg_match( '/^-?\d+$/', (string) $given ) ) {
				WP_CLI::error( 'Use --limit=<a whole number from 1 to 1000>.' );
			}

			$limit = max( 1, min( 1000, (int) $given ) );
		}

		// The table is eight columns wide. JSON and CSV are read by a program or a spreadsheet, which has room
		// for the two that say what was asked and what went out, right after the reason.
		$detail = 'table' !== $format;
		$fields = $detail
			? array( 'when', 'account', 'password', 'ability', 'outcome', 'reason', 'input', 'records', 'rows', 'ms' )
			: array( 'when', 'account', 'password', 'ability', 'outcome', 'reason', 'rows', 'ms' );
		$rows   = array();

		foreach ( WPCPM_Institution_Audit::mcp_entries( $limit ) as $entry ) {
			$data = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
			$user = get_userdata( (int) $entry['actor'] );

			$row = array(
				'when'     => WPCPM_Dates::moment( $entry['time'] ),
				'account'  => $user ? (string) $user->user_login : 'A removed account',
				'password' => isset( $data['password'] ) ? (string) $data['password'] : '',
				'ability'  => isset( $data['ability'] ) ? (string) $data['ability'] : '',
				'outcome'  => isset( $data['outcome'] ) ? (string) $data['outcome'] : '',
				'reason'   => isset( $data['reason'] ) ? (string) $data['reason'] : '',
				'input'    => array_key_exists( 'input', $data ) ? (string) wp_json_encode( $data['input'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '',
				'records'  => isset( $data['records'] ) && is_array( $data['records'] ) ? implode( ', ', array_map( 'strval', $data['records'] ) ) : '',
				'rows'     => isset( $data['rows'] ) ? (int) $data['rows'] : 0,
				'ms'       => isset( $data['ms'] ) ? (int) $data['ms'] : 0,
			);

			$rows[] = array_intersect_key( $row, array_flip( $fields ) );
		}

		WP_CLI\Utils\format_items( $format, $rows, $fields );
	}

	/**
	 * Read a setting, or change one the way Settings > Save does, and say what changed.
	 *
	 * `get` prints the setting: a switch as on or off, a list as its items joined by a comma and a
	 * space, an empty Who is mailed list as every Administrator account, a secret (the tokens and
	 * the Slack webhook) as the screen masks it, never as stored.
	 *
	 * `set` writes one setting through the same rules the Settings screen saves by, so a value the
	 * rule would blank is refused with the sentence the screen gives, and the setting keeps what was
	 * saved. A switch takes 1, 0, on, off, true or false; a list is comma-separated. For the five Who
	 * is mailed lists, the value everyone writes the list empty, which mails every Administrator
	 * account. A status list a track on the live site runs on is left as it was.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : get or set.
	 *
	 * <key>
	 * : The setting's key, such as mentor_applications_enabled.
	 *
	 * [<value>]
	 * : With set: the new value.
	 *
	 * [--dry-run]
	 * : With set: say what would change and write nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits setting get mentor_applications_enabled
	 *     wp wpcredits setting set mentor_lapse_days 120 --dry-run
	 *     wp wpcredits setting set agreement_notify everyone
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function setting( $args, $assoc_args ) {
		$action   = isset( $args[0] ) ? (string) $args[0] : '';
		$key      = isset( $args[1] ) ? (string) $args[1] : '';
		$defaults = WPCPM_Settings::defaults();
		$dry      = ! empty( $assoc_args['dry-run'] );

		if ( ! in_array( $action, array( 'get', 'set' ), true ) || '' === $key || ( 'set' === $action && ! isset( $args[2] ) ) ) {
			WP_CLI::error( 'Use setting get <key>, or setting set <key> <value>.' );
		}

		if ( ! array_key_exists( $key, $defaults ) ) {
			WP_CLI::error( sprintf( 'There is no setting called %s.', $key ) );
		}

		$before = WPCPM_Settings::get_value( $key, $defaults[ $key ] );
		$was    = $this->setting_shown( $key, $before );

		if ( 'get' === $action ) {
			WP_CLI::line( $was );

			return;
		}

		$typed = (string) $args[2];

		if ( 'everyone' === $typed ) {
			if ( ! in_array( $key, WPCPM_Settings::NOTIFY_LISTS, true ) ) {
				WP_CLI::error( sprintf( 'everyone is a value only for the five lists of Who is emailed: %s.', implode( ', ', WPCPM_Settings::NOTIFY_LISTS ) ) );
			}

			$value   = '';
			$changes = array(
				$key                                   => '',
				$key . WPCPM_Settings::EVERYONE_SUFFIX => true,
			);
		} else {
			$value   = $this->setting_value( $defaults[ $key ], $typed );
			$changes = array( $key => $value );
		}

		// A way back to Airtable cut short after it turned the setting off, or the setting turned off outside the switch
		// once the switch turned it on, is finished from here: the setting is already off, and only the switch's `off()`
		// writes the way back's row and puts its registrations back. A dry run says which, and that it would be finished.
		if ( 'people_on_site' === $key && false === $value && $value === $before && ( WPCPM_People_Switch::cut_short() || WPCPM_People_Switch::turned_off_outside() ) ) {
			if ( $dry ) {
				$outside = ! WPCPM_People_Switch::cut_short();

				WP_CLI::log(
					$outside
						? __( 'Dry run: the setting was turned off outside the switch; the way back would be finished. Nothing was written.', 'wpcredits-program-manager' )
						: __( 'Dry run: an earlier way back was cut short; it would be finished. Nothing was written.', 'wpcredits-program-manager' )
				);

				return;
			}

			$this->finish_people_way_back( $key, $was );

			return;
		}

		if ( $value === $before ) {
			WP_CLI::log( sprintf( '%1$s is already %2$s. Nothing was written.', $key, $was ) );

			return;
		}

		// The switch of the institutions' record goes through the module's one way of changing it, as the settings
		// screen's save does (`WPCPM_Institutions_Switch::change()`): off to on asks the guard and empties the index
		// changes owed first, on to off is always refused, and a refusal is said in its own sentence.
		if ( 'institutions_on_site' === $key ) {
			$this->set_record_switch( (bool) $value, $was, $dry );

			return;
		}

		// The switch of the students' and mentors' record goes through its one way of changing it, as the settings
		// screen's save does (`WPCPM_People_Switch::change()`): on is refused with the sentence that names the switch's
		// command, and off runs the way back.
		if ( 'people_on_site' === $key ) {
			$this->set_people_switch( (bool) $value, $was, $dry );

			return;
		}

		$saved   = WPCPM_Settings::patch( $changes, $dry );
		$refused = WPCPM_Settings::last_refused();
		$after   = isset( $saved[ $key ] ) ? $saved[ $key ] : $before;

		if ( isset( $refused[ $key ] ) ) {
			WP_CLI::error( sprintf( '%1$s was not changed: %2$s', $key, $refused[ $key ] ) );
		}

		// The status lists are left as they were when a live track runs on a status the change would take
		// out or make past (`WPCPM_Settings::patch()`): the list that comes back is the one that was there.
		if ( in_array( $key, array( 'student_statuses', 'past_statuses' ), true ) && $after === $before ) {
			WP_CLI::error( sprintf( '%s was left as it was: a track on the live site runs on a status this change would take out, or would make past. Take the track off the live site in the Track Builder first.', $key ) );
		}

		if ( $after === $before ) {
			WP_CLI::log( sprintf( '%1$s is already %2$s. Nothing was written.', $key, $was ) );

			return;
		}

		if ( $dry ) {
			// A secret that is not written is masked by the same rule the screen masks a stored one by.
			WP_CLI::log( sprintf( 'Dry run: %1$s would change from %2$s to %3$s. Nothing was written.', $key, $was, $this->setting_shown( $key, $after, true ) ) );

			return;
		}

		if ( WPCPM_Track_Live::waits() ) {
			WP_CLI::log( 'Somebody else was changing the tracks on the live site at that moment, so the tracks follow this change in a minute or two, on their own.' );
		}

		WP_CLI::success( sprintf( 'Changed %1$s from %2$s to %3$s.', $key, $was, $this->setting_shown( $key, $after ) ) );
	}

	/**
	 * `setting set institutions_on_site`: the change made through `WPCPM_Institutions_Switch::change()`, the value
	 * already known to differ from the one stored. A refusal is its sentence as the error, nothing stored; a dry
	 * run asks and says what would change.
	 *
	 * @param bool   $to  The value typed.
	 * @param string $was The stored value, as `setting_shown()` says it.
	 * @param bool   $dry Whether this is a dry run.
	 */
	private function set_record_switch( $to, $was, $dry ) {
		$after = null;
		$out   = WPCPM_Institutions_Switch::change(
			$to,
			static function ( $allowed ) use ( $to, &$after ) {
				if ( ! $allowed ) {
					return ! empty( WPCPM_Settings::get_value( 'institutions_on_site', false ) );
				}

				$after = WPCPM_Settings::patch( array( 'institutions_on_site' => $to ) );

				return ! empty( $after['institutions_on_site'] );
			},
			$dry
		);

		if ( $out['refusal'] instanceof WP_Error ) {
			WP_CLI::error( $out['refusal']->get_error_message() );
		}

		$shown = $this->setting_shown( 'institutions_on_site', $to );

		if ( $dry ) {
			WP_CLI::log( sprintf( 'Dry run: %1$s would change from %2$s to %3$s. Nothing was written.', 'institutions_on_site', $was, $shown ) );

			return;
		}

		WP_CLI::success( sprintf( 'Changed %1$s from %2$s to %3$s.', 'institutions_on_site', $was, $this->setting_shown( 'institutions_on_site', (bool) $out['stored'] ) ) );
	}

	/**
	 * `setting set people_on_site`, the value already known to differ from the one stored. A turn off runs the way back,
	 * `WPCPM_People_Switch::off()`, and says after the change how many accounts it kept and how many registrations it
	 * put back to waiting, then what else it said (made between the switch's steps 7 and 8: the registered already
	 * emails and the freeze), and, when the setting went off but the way back is not finished, why, as the error. When
	 * the switch marks its answer as nothing owed (`owed` false: another request's way back ended since this one read
	 * the setting on), it says the setting is already off and that nothing was written, as `finish_people_way_back()`
	 * does. A turn on goes through `WPCPM_People_Switch::change()`, which always refuses it, since
	 * `wp wpcredits people_switch` does that: its sentence is the error, nothing stored. A dry run of a turn off says what
	 * would change and runs nothing.
	 *
	 * @param bool   $to  The value typed.
	 * @param string $was The stored value, as `setting_shown()` says it.
	 * @param bool   $dry Whether this is a dry run.
	 */
	private function set_people_switch( $to, $was, $dry ) {
		// The way back itself, through the switch's one way off, so what it did is said after the change.
		if ( ! $to && ! $dry ) {
			$back = WPCPM_People_Switch::off( get_current_user_id() );

			if ( is_wp_error( $back ) ) {
				WP_CLI::error( $back->get_error_message() );
			}

			// Another request's way back ended since this one read the setting on: the switch found nothing owed under
			// its lock and did nothing, so this call claims no change.
			if ( isset( $back['owed'] ) && false === $back['owed'] ) {
				WP_CLI::log( sprintf( '%1$s is already %2$s. Nothing was written.', 'people_on_site', 'off' ) );

				return;
			}

			WP_CLI::success( sprintf( 'Changed %1$s from %2$s to %3$s.', 'people_on_site', $was, $this->setting_shown( 'people_on_site', WPCPM_People::on_site() ) ) );
			/* translators: %d: how many accounts the way back stamped as kept. */
			WP_CLI::log( sprintf( _n( 'Account kept by this way back: %d.', 'Accounts kept by this way back: %d.', (int) $back['kept'], 'wpcredits-program-manager' ), (int) $back['kept'] ) );
			$this->say_registrations_back( (int) $back['registrations'] );
			$this->say_way_back_rest( $back );

			return;
		}

		// The way back has turned the setting off by the time the store is called, and the command stores nothing else:
		// the store reads the setting as it is.
		$out = WPCPM_People_Switch::change(
			$to,
			static function () {
				return WPCPM_People::on_site();
			},
			$dry
		);

		if ( $out['refusal'] instanceof WP_Error ) {
			WP_CLI::error( $out['refusal']->get_error_message() );
		}

		if ( $dry ) {
			WP_CLI::log( sprintf( 'Dry run: %1$s would change from %2$s to %3$s. Nothing was written.', 'people_on_site', $was, $this->setting_shown( 'people_on_site', $to ) ) );

			return;
		}

		WP_CLI::success( sprintf( 'Changed %1$s from %2$s to %3$s.', 'people_on_site', $was, $this->setting_shown( 'people_on_site', (bool) $out['stored'] ) ) );
	}

	/**
	 * `setting set people_on_site off` while the setting is off and a way back was cut short after turning it off, or
	 * the setting was turned off outside the switch once the switch turned it on: the switch's `off()` finishes it (its
	 * row, its registrations, and between the switch's steps 7 and 8 its emails and the freeze), and the command says
	 * so; a setting turned off outside the switch was given no way back before, so this call kept its accounts, and
	 * says how many. Stopped again before the end, it says what it did and then why, as the error.
	 *
	 * Whether one is still owed is the switch's to say, from what it reads under its lock: another request may have
	 * finished the way back since the command's check. The switch then marks its answer (`owed` false), and the command
	 * says what it says of any setting already off, claiming nothing. Zeros alone cannot tell this apart, since a way
	 * back that kept no account and put none back answers zeros too.
	 *
	 * @param string $key The setting, as typed.
	 * @param string $was The stored value, as `setting_shown()` says it.
	 */
	private function finish_people_way_back( $key, $was ) {
		$outside = ! WPCPM_People_Switch::cut_short();
		$back    = WPCPM_People_Switch::off( get_current_user_id() );

		if ( is_wp_error( $back ) ) {
			WP_CLI::error( $back->get_error_message() );
		}

		if ( isset( $back['owed'] ) && false === $back['owed'] ) {
			WP_CLI::log( sprintf( '%1$s is already %2$s. Nothing was written.', $key, $was ) );

			return;
		}

		if ( ! $back['stopped'] instanceof WP_Error ) {
			WP_CLI::log(
				$outside
					? __( 'The setting was turned off outside the switch. The way back is finished now.', 'wpcredits-program-manager' )
					: __( 'An earlier way back was cut short. It is finished now.', 'wpcredits-program-manager' )
			);
		}

		if ( $outside ) {
			/* translators: %d: how many accounts the way back stamped as kept. */
			WP_CLI::log( sprintf( _n( 'Account kept by this way back: %d.', 'Accounts kept by this way back: %d.', (int) $back['kept'], 'wpcredits-program-manager' ), (int) $back['kept'] ) );
		}

		$this->say_registrations_back( (int) $back['registrations'] );
		$this->say_way_back_rest( $back );
	}

	/**
	 * What a way back said after its two counts, each on a line, then why it is not finished, as the error, when it
	 * stopped before its end.
	 *
	 * @param array $back `WPCPM_People_Switch::off()`'s answer.
	 */
	private function say_way_back_rest( array $back ) {
		foreach ( $back['lines'] as $line ) {
			WP_CLI::log( $line );
		}

		// The way back never asks for the connection, so that it can always be made. The sync it asks for next does:
		// said here, and not left for that sync to refuse.
		if ( ! WPCPM_Settings::is_connected() ) {
			WP_CLI::warning( 'The connection to Airtable has no access token or no base ID, so no sync can start yet. Add them in Settings, on the Connection tab, before you run the students sync.' );
		}

		if ( $back['stopped'] instanceof WP_Error ) {
			WP_CLI::error( $back['stopped']->get_error_message() );
		}
	}

	/**
	 * How many registrations a way back put back to waiting, said whatever the number.
	 *
	 * @param int $count The registrations.
	 */
	private function say_registrations_back( $count ) {
		/* translators: %d: how many registrations went back to waiting. */
		WP_CLI::log( sprintf( _n( 'Registration put back to waiting: %d.', 'Registrations put back to waiting: %d.', $count, 'wpcredits-program-manager' ), $count ) );
	}

	/**
	 * A setting's value as a person reads it: a switch as on or off, a list joined, a secret masked.
	 *
	 * @param string $key      The setting.
	 * @param mixed  $value    Its value.
	 * @param bool   $unsaved  Whether the value is one that was not stored, so a secret's mask is made
	 *                         from the value itself rather than read from the settings.
	 * @return string
	 */
	private function setting_shown( $key, $value, $unsaved = false ) {
		$maskers = array(
			'api_token'             => 'masked_token',
			'schema_token'          => 'masked_schema_token',
			'checker_slack_webhook' => 'masked_slack_webhook',
		);

		if ( isset( $maskers[ $key ] ) ) {
			if ( $unsaved ) {
				return '' === (string) $value ? '' : str_repeat( '•', 12 ) . substr( (string) $value, -4 );
			}

			return (string) call_user_func( array( 'WPCPM_Settings', $maskers[ $key ] ) );
		}

		// An empty Who is mailed list mails every Administrator account, so it is named, not printed
		// as nothing (1.123.58, trial T7).
		if ( in_array( $key, WPCPM_Settings::NOTIFY_LISTS, true ) && '' === trim( is_array( $value ) ? implode( '', array_map( 'strval', $value ) ) : (string) $value ) ) {
			return __( 'every Administrator account', 'wpcredits-program-manager' );
		}

		if ( is_bool( $value ) ) {
			return $value ? 'on' : 'off';
		}

		if ( is_array( $value ) ) {
			return implode( ', ', array_map( 'strval', $value ) );
		}

		return (string) $value;
	}

	/**
	 * What was typed after `setting set <key>`, read as the setting's own type: 1, 0, on, off, true or
	 * false for a switch, a comma-separated list for a list, a number for a number.
	 *
	 * @param mixed  $fallback The setting's default, whose type says what it holds.
	 * @param string $typed   What was typed.
	 * @return mixed
	 */
	private function setting_value( $fallback, $typed ) {
		if ( is_bool( $fallback ) ) {
			$word = strtolower( trim( $typed ) );

			if ( in_array( $word, array( '1', 'on', 'true' ), true ) ) {
				return true;
			}

			if ( in_array( $word, array( '0', 'off', 'false' ), true ) ) {
				return false;
			}

			WP_CLI::error( 'A switch takes 1, 0, on, off, true or false.' );
		}

		if ( is_array( $fallback ) ) {
			return array_values(
				array_filter(
					array_map( 'trim', explode( ',', $typed ) ),
					static function ( $value ) {
						return '' !== $value;
					}
				)
			);
		}

		if ( is_int( $fallback ) && is_numeric( $typed ) ) {
			return (int) $typed;
		}

		return $typed;
	}

	/**
	 * Print the Mentors row an application would write, or check that the base takes a whole row.
	 *
	 * With a reference, prints each cell the application would write to the Mentors table, as the
	 * base's columns take it, and what would be left out, with why when the base's columns could not
	 * be read. It reads Airtable and writes nothing. It prints the applicant's answers, so use it on a
	 * test application, not on a real person's.
	 *
	 * With --check, writes one synthetic row with the test mailbox's address and a Status that the
	 * mentors sync and the Mentor Status Checker do not read, reads it back, deletes it and says which
	 * columns the base kept. A create that failed in transport says it failed, never that Airtable
	 * refused it, since it may have reached the base. Run it before switching Make mentors from
	 * applications on. Nothing on this site changes.
	 *
	 * ## OPTIONS
	 *
	 * [<reference>]
	 * : The application's reference, such as MAPP-2026-0503.
	 *
	 * [--check]
	 * : Write the synthetic row, read it back and delete it.
	 *
	 * [--email=<address>]
	 * : With --check: the test mailbox's address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits mentor_airtable_row MAPP-2026-0503
	 *     wp wpcredits mentor_airtable_row --check --email=owner+check@example.test
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function mentor_airtable_row( $args, $assoc_args ) {
		if ( ! WPCPM_Settings::is_connected() ) {
			WP_CLI::error( 'Airtable is not configured.' );
		}

		if ( ! empty( $assoc_args['check'] ) ) {
			$this->mentor_airtable_check( isset( $assoc_args['email'] ) && is_string( $assoc_args['email'] ) ? trim( $assoc_args['email'] ) : '' );

			return;
		}

		$reference = isset( $args[0] ) ? trim( (string) $args[0] ) : '';

		if ( '' === $reference ) {
			WP_CLI::error( 'Give the application\'s reference, such as MAPP-2026-0503, or use --check.' );
		}

		$post = WPCPM_Mentor_Application::by_reference( $reference );

		if ( ! $post instanceof WP_Post ) {
			WP_CLI::error( sprintf( 'No mentor application has the reference %s.', $reference ) );
		}

		$row = WPCPM_Airtable::by_hand(
			static function () use ( $post ) {
				return WPCPM_Mentor_Airtable_Row::preview( $post, new WPCPM_Airtable() );
			}
		);

		foreach ( $row['cells'] as $column => $value ) {
			if ( is_bool( $value ) ) {
				$value = $value ? 'Yes' : 'No';
			} elseif ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}

			WP_CLI::log( sprintf( '%s: %s', $column, $value ) );
		}

		// With the reasons: nothing else the preview prints says why the columns could not be read.
		$left_out = WPCPM_Mentor_Airtable_Row::left_out_sentence( $row['left_out'], true );

		if ( '' !== $left_out ) {
			WP_CLI::log( $left_out );
		}

		WP_CLI::success( 'Nothing was written to Airtable.' );
	}

	/**
	 * Write one synthetic Mentors row, read it back and delete it, and say what the base kept.
	 *
	 * The command ends in an error while a row may be left in the Mentors table, and while a column
	 * did not take what the site sends, since either holds the launch.
	 *
	 * @param string $email The test mailbox's address.
	 */
	private function mentor_airtable_check( $email ) {
		if ( '' === $email ) {
			WP_CLI::error( 'Give the test mailbox\'s address as --email=<address>.' );
		}

		// Before anything is sent: a process killed in the middle leaves this line in its output,
		// naming the address to look for in the Mentors table.
		WP_CLI::log( sprintf( 'Writing the check row for %s. If this stops before it ends, look for that address in the Mentors table and delete the row by hand.', $email ) );

		$check  = WPCPM_Airtable::by_hand(
			static function () use ( $email ) {
				return WPCPM_Mentor_Airtable_Row::check_row( $email, new WPCPM_Airtable() );
			}
		);
		$record = (string) $check['record'];

		if ( '' === $record ) {
			// Nothing sent (an address, the columns, a row already holding the address) says why as it is;
			// a create that was sent and refused, or answered no record, says it was Airtable's; and one
			// that failed in transport, which may have reached Airtable, says only that it failed.
			$sent = array() === $check['found_before'] && array() !== $check['written'];

			if ( $sent && ! empty( $check['transport'] ) ) {
				WP_CLI::error( sprintf( 'The check row\'s create failed: %s', $check['error'] ) );
			}

			WP_CLI::error( $sent ? sprintf( 'Airtable refused the check row: %s', $check['error'] ) : $check['error'] );
		}

		WP_CLI::log( sprintf( 'Written: %s', implode( ', ', $check['written'] ) ) );

		if ( '' === $check['read_error'] ) {
			WP_CLI::log( sprintf( 'Kept by the base: %s', implode( ', ', $check['kept'] ) ) );
		}

		foreach ( $check['notes'] as $note ) {
			WP_CLI::log( sprintf( 'Only left out: %s', $note ) );
		}

		foreach ( $check['stops'] as $stop ) {
			WP_CLI::warning( $stop );
		}

		if ( ! $check['deleted'] ) {
			WP_CLI::error( sprintf( 'The check row %1$s was written but could not be deleted: %2$s Delete it in Airtable by hand.', $record, rtrim( (string) $check['delete_error'], '. ' ) . '.' ) );
		}

		if ( '' !== $check['read_error'] ) {
			WP_CLI::error( sprintf( 'The check row %1$s was written and deleted, but it could not be read back: %2$s Run the check again.', $record, rtrim( (string) $check['read_error'], '. ' ) . '.' ) );
		}

		if ( array() !== $check['stops'] ) {
			WP_CLI::error( sprintf( 'The check row %s was written, read back and deleted, but the live base would not take the whole row. Put that right before switching Make mentors from applications on.', $record ) );
		}

		WP_CLI::success( sprintf( 'The check row %s was written, read back and deleted. Nothing on this site changed.', $record ) );
	}

	/**
	 * Read Airtable and report the totals without writing anything.
	 */
	private function dry_run() {
		if ( ! WPCPM_Settings::is_connected() ) {
			WP_CLI::error( 'Airtable is not configured.' );
		}

		$settings = WPCPM_Settings::get();
		$airtable = new WPCPM_Airtable( $settings );
		$fields   = WPCPM_Mentors_Sync::fields();

		$mentors = $airtable->fetch_all(
			$settings['mentors_table'],
			array(
				'formula' => $airtable->formula_in( $fields['mentor_status'], array( $settings['mentor_status'] ) ),
				'fields'  => array( $fields['mentor_name'], $fields['mentor_profile'], $fields['mentor_email'] ),
			)
		);

		if ( is_wp_error( $mentors ) ) {
			WP_CLI::error( $mentors->get_error_message() );
		}

		$reports = $airtable->fetch_all(
			$settings['reports_table'],
			array(
				'formula' => $airtable->formula_in( $fields['report_status'], (array) $settings['student_statuses'] ),
				'fields'  => array( $fields['report_name'], $fields['report_mentor'], $fields['report_status'] ),
			)
		);

		if ( is_wp_error( $reports ) ) {
			WP_CLI::error( $reports->get_error_message() );
		}

		$unusable   = 0;
		$unassigned = 0;

		foreach ( $mentors as $record ) {
			$cells   = isset( $record['fields'] ) ? $record['fields'] : array();
			$profile = WPCPM_Airtable::flatten( isset( $cells[ $fields['mentor_profile'] ] ) ? $cells[ $fields['mentor_profile'] ] : '' );

			if ( '' === WPCPM_Mentors_Sync::wporg_username( $profile ) ) {
				++$unusable;
				WP_CLI::warning( sprintf( 'No username in profile value: "%s"', $profile ) );
			}
		}

		foreach ( $reports as $record ) {
			$cells = isset( $record['fields'] ) ? $record['fields'] : array();

			if ( empty( WPCPM_Airtable::link_ids( isset( $cells[ $fields['report_mentor'] ] ) ? $cells[ $fields['report_mentor'] ] : array() ) ) ) {
				++$unassigned;
			}
		}

		WP_CLI::log( sprintf( 'Active mentors:            %d', count( $mentors ) ) );
		WP_CLI::log( sprintf( '  without a usable name:  %d', $unusable ) );
		WP_CLI::log( sprintf( 'Student reports in scope:  %d', count( $reports ) ) );
		WP_CLI::log( sprintf( '  with no mentor linked:  %d', $unassigned ) );
		WP_CLI::success( 'Dry run complete - nothing was written.' );
	}

	/**
	 * Read and rebuild the index Need help? answers from: the site's guides, the FAQ and the WordPress
	 * Credits handbook.
	 *
	 * `status` lists what the index holds. `reindex` writes the six pages and the handbook again, or one
	 * source. `sync_handbook` reads the handbook alone; with --from-file it reads a saved answer of the
	 * handbook's route, for a copy that cannot reach make.wordpress.org. `search` ranks the passages a
	 * question's words match, over what an audience reads, and shows what Need help? would be given.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status, reindex, sync_handbook or search.
	 *
	 * [<words>...]
	 * : With search: the words to look for.
	 *
	 * [--source=<source>]
	 * : With reindex: page:<ID> of one of the six pages, or handbook. Without it, everything.
	 *
	 * [--from-file=<path>]
	 * : With sync_handbook: a saved answer of the handbook's route.
	 *
	 * [--as=<audience>]
	 * : With search: student, mentor, institution, sponsor, administrator or public. Default administrator.
	 *
	 * [--limit=<n>]
	 * : With search: how many passages, 1 to 20. Default 5.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpcredits guides status
	 *     wp wpcredits guides reindex --source=handbook
	 *     wp wpcredits guides sync_handbook --from-file=/tmp/handbook.json
	 *     wp wpcredits guides search "certificate" --as=student --limit=3
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function guides( $args, $assoc_args ) {
		$action  = isset( $args[0] ) ? (string) $args[0] : '';
		$allowed = array(
			'status'        => array(),
			'reindex'       => array( 'source' ),
			'sync_handbook' => array( 'from-file' ),
			'search'        => array( 'as', 'limit' ),
		);
		$usage   = 'Use guides status, guides reindex [--source=<page:ID|handbook>], guides sync_handbook [--from-file=<path>], or guides search <words> [--as=<audience>] [--limit=<n>].';

		if ( ! isset( $allowed[ $action ] ) || array() !== array_diff( array_keys( (array) $assoc_args ), $allowed[ $action ] ) ) {
			WP_CLI::error( $usage );
		}

		foreach ( $allowed[ $action ] as $option ) {
			if ( isset( $assoc_args[ $option ] ) && ( ( ! is_string( $assoc_args[ $option ] ) && ! is_int( $assoc_args[ $option ] ) ) || '' === trim( (string) $assoc_args[ $option ] ) ) ) {
				WP_CLI::error( $usage );
			}
		}

		if ( 'status' === $action ) {
			if ( count( $args ) > 1 ) {
				WP_CLI::error( $usage );
			}

			$this->guides_status();

			return;
		}

		if ( 'search' === $action ) {
			$this->guides_search( array_slice( $args, 1 ), $assoc_args, $usage );

			return;
		}

		if ( count( $args ) > 1 ) {
			WP_CLI::error( $usage );
		}

		if ( 'sync_handbook' === $action ) {
			$this->guides_sync( isset( $assoc_args['from-file'] ) ? (string) $assoc_args['from-file'] : '' );

			return;
		}

		$this->guides_reindex( isset( $assoc_args['source'] ) ? (string) $assoc_args['source'] : '' );
	}

	/**
	 * `guides status`: each source, then the handbook's last sync and the version the index was built for.
	 */
	private function guides_status() {
		$rows = array();

		foreach ( WPCPM_Guide_Index::sources() as $source => $entry ) {
			$rows[] = array(
				'source'   => (string) $source,
				'kind'     => isset( $entry['kind'] ) ? (string) $entry['kind'] : '',
				'audience' => isset( $entry['audience'] ) ? (string) $entry['audience'] : '',
				'passages' => isset( $entry['passages'] ) ? (int) $entry['passages'] : 0,
				'indexed'  => ! empty( $entry['indexed_at'] ) ? wp_date( 'Y-m-d H:i', (int) $entry['indexed_at'] ) : '',
			);
		}

		if ( array() === $rows ) {
			WP_CLI::log( 'The index holds nothing yet. Run guides reindex.' );
		} else {
			WP_CLI\Utils\format_items( 'table', $rows, array( 'source', 'kind', 'audience', 'passages', 'indexed' ) );
		}

		WP_CLI::log( sprintf( 'Passages in the index: %d', WPCPM_Guide_Index::count() ) );

		$handbook = get_option( WPCPM_Guide_Sources::OPT_HANDBOOK, array() );

		if ( ! is_array( $handbook ) || empty( $handbook['synced_at'] ) ) {
			WP_CLI::log( 'Handbook last synced: never' );
		} else {
			WP_CLI::log(
				sprintf(
					'Handbook last synced: %1$s (%2$s, %3$d pages%4$s)',
					wp_date( 'Y-m-d H:i', (int) $handbook['synced_at'] ),
					! empty( $handbook['ok'] ) ? 'ok' : ( isset( $handbook['error'] ) && '' !== (string) $handbook['error'] ? 'failed: ' . $handbook['error'] : 'failed' ),
					isset( $handbook['pages'] ) ? (int) $handbook['pages'] : 0,
					! empty( $handbook['malformed'] ) ? sprintf( ', %d incomplete', (int) $handbook['malformed'] ) : ''
				)
			);
		}

		$state = WPCPM_Guide_Index::state();

		WP_CLI::log( 'Index built for plugin version: ' . ( ! empty( $state['built_for'] ) ? (string) $state['built_for'] : 'not yet' ) );
	}

	/**
	 * `guides reindex`: one page, the handbook, or everything.
	 *
	 * @param string $source page:<ID>, handbook, or '' for every source.
	 */
	private function guides_reindex( $source ) {
		if ( 'handbook' === $source ) {
			$this->guides_sync( '' );

			return;
		}

		if ( '' !== $source ) {
			$page = 1 === preg_match( '/^page:([1-9][0-9]*)$/', $source, $found ) ? $this->guides_page( (int) $found[1] ) : null;

			if ( null === $page ) {
				WP_CLI::error( sprintf( '%s is not one of the pages the index reads. Use page:<ID> of one of them, or handbook.', $source ) );
			}

			// Under the index's lock, as every other writer is, so this page and a rebuild or the daily run
			// never write at once.
			$token = WPCPM_Lock::take( WPCPM_Guide_Sources::LOCK, WPCPM_Guide_Sources::LOCK_TTL );

			if ( '' === $token ) {
				WP_CLI::error( 'A rebuild is already running.' );
			}

			try {
				$passages = (int) WPCPM_Guide_Sources::index_page( $page );
			} finally {
				WPCPM_Lock::release( WPCPM_Guide_Sources::LOCK, $token );
			}

			WP_CLI::success( sprintf( 'Reindexed page:%1$d: %2$d passages.', (int) $page->ID, $passages ) );

			return;
		}

		$result = WPCPM_Guide_Sources::rebuild();

		if ( ! empty( $result['busy'] ) ) {
			WP_CLI::error( 'A rebuild is already running.' );
		}

		foreach ( $result as $key => $passages ) {
			if ( ! in_array( $key, array( 'lost', 'problems' ), true ) ) {
				WP_CLI::log( sprintf( '%1$s: %2$d passages', $key, (int) $passages ) );
			}
		}

		if ( ! empty( $result['lost'] ) ) {
			WP_CLI::error( 'The rebuild lost its lock before it finished. Run it again.' );
		}

		if ( ! empty( $result['problems'] ) ) {
			$missed = array_filter(
				array(
					array() !== $result['problems']['pages'] ? sprintf( 'Not written: %s.', implode( ', ', $result['problems']['pages'] ) ) : '',
					$result['problems']['handbook'],
				)
			);

			WP_CLI::error( sprintf( 'The index is not complete. %s Run it again.', implode( ' ', $missed ) ) );
		}

		WP_CLI::success( 'Rebuilt the index.' );
	}

	/**
	 * The page with this ID when it is one of the pages the index reads, or null.
	 *
	 * @param int $id The post ID.
	 * @return WP_Post|null
	 */
	private function guides_page( $id ) {
		foreach ( array_keys( WPCPM_Guide_Sources::pages() ) as $path ) {
			$page = get_page_by_path( $path, OBJECT, 'page' );

			if ( $page instanceof WP_Post && (int) $page->ID === $id ) {
				return $page;
			}
		}

		return null;
	}

	/**
	 * `guides sync_handbook`: the handbook, from its route or from a saved answer.
	 *
	 * A sync in which the database refused a page's write or removal is an error that says how many pages
	 * failed and what did change; one in which entries came incomplete succeeds and says how many were
	 * kept as the index held them.
	 *
	 * @param string $from_file A saved answer of the route, or ''.
	 */
	private function guides_sync( $from_file ) {
		$result = WPCPM_Guide_Sources::sync_handbook( $from_file );

		if ( ! empty( $result['failed'] ) ) {
			WP_CLI::error( sprintf( 'The handbook was read, but %1$d of its pages could not be updated in the index (%2$d changed, %3$d removed). Run it again.', (int) $result['failed'], (int) $result['changed'], (int) $result['removed'] ) );
		}

		if ( empty( $result['ok'] ) ) {
			WP_CLI::error( '' !== (string) $result['error'] ? (string) $result['error'] : 'The handbook could not be read.' );
		}

		$line      = sprintf( 'Handbook synced: %1$d pages, %2$d changed, %3$d removed.', (int) $result['pages'], (int) $result['changed'], (int) $result['removed'] );
		$malformed = isset( $result['malformed'] ) ? (int) $result['malformed'] : 0;

		if ( $malformed > 0 ) {
			$line .= sprintf( 1 === $malformed ? ' %d of its pages came incomplete and was kept as the index held it.' : ' %d of its pages came incomplete and were kept as the index held them.', $malformed );
		}

		WP_CLI::success( $line );
	}

	/**
	 * `guides search`: the passages a question's words would be given.
	 *
	 * @param string[] $words      The words.
	 * @param array    $assoc_args --as and --limit.
	 * @param string   $usage      The usage line.
	 */
	private function guides_search( $words, $assoc_args, $usage ) {
		$words = trim( implode( ' ', array_map( 'strval', $words ) ) );
		$as    = isset( $assoc_args['as'] ) ? (string) $assoc_args['as'] : 'administrator';
		$limit = isset( $assoc_args['limit'] ) ? (string) $assoc_args['limit'] : '5';

		if ( '' === $words ) {
			WP_CLI::error( $usage );
		}

		if ( ! in_array( $as, WPCPM_Guide_Sources::AUDIENCES, true ) ) {
			WP_CLI::error( sprintf( '--as takes one of %s.', implode( ', ', WPCPM_Guide_Sources::AUDIENCES ) ) );
		}

		if ( 1 !== preg_match( '/^[0-9]+$/', $limit ) || (int) $limit < 1 || (int) $limit > 20 ) {
			WP_CLI::error( '--limit takes a number from 1 to 20.' );
		}

		// An asker reads public and their own audience; an Administrator reads all six.
		$reads = 'administrator' === $as ? WPCPM_Guide_Sources::AUDIENCES : array_values( array_unique( array( 'public', $as ) ) );
		$home  = 'public' === $as ? '' : $as;
		$found = WPCPM_Guide_Search::rank( array( $words ), $reads, $home, (int) $limit );

		if ( array() === $found ) {
			WP_CLI::log( 'Nothing in the index matches.' );

			return;
		}

		$rows = array();

		foreach ( $found as $row ) {
			$rows[] = array(
				'score'   => sprintf( '%.2f', $row['score'] ),
				'page'    => (string) $row['title'],
				'section' => (string) $row['heading'],
				'address' => (string) $row['url'],
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'score', 'page', 'section', 'address' ) );
	}
}
