<?php
/**
 * Tool - Mentor Status Checker.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Promotes vetted mentors to Active once their WordPress.org profile shows the
 * mentor's course completion, and, since 1.122.33, makes a mentor on this site of each selected
 * mentor application whose profile shows it.
 *
 * Was the standalone "Credits Program Mentor Checker" plugin. Folded in here so
 * there is one Airtable connection, one store of settings and one place to look -
 * the runner and profile reader are that plugin's, largely unchanged; what
 * changed is that they now read the shared connection instead of their own.
 */
class WPCPM_Mentor_Checker extends WPCPM_Tool {

	/**
	 * The nonce of the script's calls. It changed when the page moved to the Administrator Dashboard: the script of a
	 * page opened before that would start a check, which empties the lists, and stop at the first answer.
	 */
	const NONCE = 'wpcpm_checker_check';

	/**
	 * Tool ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mentor-status-checker';
	}

	/**
	 * Tool label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Mentor Status Checker', 'wpcredits-program-manager' );
	}

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function description() {
		$settings = self::config();

		if ( self::site_mode() ) {
			return sprintf(
				/* translators: %s: course title. */
				__( 'Looks up everyone whose mentor application is approved on their WordPress.org profile. Anyone who has completed "%s" can be made a mentor on this site.', 'wpcredits-program-manager' ),
				$settings['course_title']
			);
		}

		return sprintf(
			/* translators: 1: source status, 2: course title, 3: target status. */
			__( 'Checks every mentor application approved on this site, and, until Stop checking mentors in Airtable is ticked, every mentor whose Airtable status is "%1$s", against their WordPress.org profile. An applicant who has completed "%2$s" is made a mentor on this site, and an Airtable mentor is moved to "%3$s".', 'wpcredits-program-manager' ),
			$settings['source_status'],
			$settings['course_title'],
			$settings['target_status']
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`): the checker then looks up
	 * the applications approved on this site and nobody else, and its words and settings are about them alone. False
	 * when the reader is not loaded.
	 *
	 * @return bool
	 */
	public static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * The most recent run as the page, the Tools card and a press that makes mentors read it.
	 *
	 * Once the site keeps the record a stored run may still be one made before: its rows about Airtable's mentors
	 * could only be refused, and its notes and its error are in Airtable's words. Those rows and
	 * that error are left out, and an application made a mentor then says so and no more. The stored run is not
	 * changed, and the next run replaces it.
	 *
	 * @return array As `WPCPM_Mentor_Checker_Runner::get_last_run()`.
	 */
	public static function shown_run() {
		$run = WPCPM_Mentor_Checker_Runner::get_last_run();

		if ( ! self::site_mode() || array() === $run ) {
			return $run;
		}

		$rows = array();

		foreach ( $run['rows'] as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['record_id'] ) || 0 === WPCPM_Mentor_Checker_Runner::application_of( $row['record_id'] ) ) {
				continue;
			}

			if ( isset( $row['action'], $row['action_note'] ) && false !== strpos( (string) $row['action_note'], 'Airtable' ) ) {
				$row['action_note'] = 'activated' === $row['action']
					? __( 'Made a mentor on this site.', 'wpcredits-program-manager' )
					: __( 'The application was not made a mentor. Open it to see why, then try again.', 'wpcredits-program-manager' );
			}

			$rows[] = $row;
		}

		$run['rows']           = $rows;
		$run['airtable_error'] = '';

		return $run;
	}

	/**
	 * The configuration the runner and profile reader expect.
	 *
	 * Deliberately shaped like the standalone plugin's settings array, so the two
	 * ported classes needed no rewriting: the Airtable connection and the Mentors
	 * table now come from the shared plugin settings, and the field names from the
	 * Mentors module, while the checker keeps its own `checker_*` options.
	 *
	 * @return array
	 */
	public static function config() {
		$settings = WPCPM_Settings::get();
		$fields   = WPCPM_Mentors_Sync::fields();

		return array(
			// Shared connection.
			'api_token'         => $settings['api_token'],
			'base_id'           => $settings['base_id'],
			'table_id'          => $settings['mentors_table'],
			'view_id'           => '',

			// Shared field names, from the Mentors module.
			'field_name'        => $fields['mentor_name'],
			'field_profile'     => $fields['mentor_profile'],
			'field_status'      => $fields['mentor_status'],

			// This tool's own settings.
			'source_status'     => $settings['checker_source_status'],
			'target_status'     => $settings['checker_target_status'],
			'course_slug'       => $settings['checker_course_slug'],
			'course_title'      => $settings['checker_course_title'],
			'completion_phrase' => $settings['checker_completion_phrase'],
			'timeline_filter'   => $settings['checker_timeline_filter'],
			'max_pages'         => $settings['checker_max_pages'],
			'batch_size'        => $settings['checker_batch_size'],
			'request_delay'     => $settings['checker_request_delay'],
			'profile_cache_ttl' => $settings['checker_cache_ttl'],
			'cron_enabled'      => $settings['checker_cron_enabled'],
			'cron_promotes'     => $settings['checker_cron_promotes'],
			'skip_airtable'     => ! empty( $settings['checker_skip_airtable'] ),
		);
	}

	/**
	 * Whether the tool can reach Airtable: whether Airtable's mentors can be read and promoted. The
	 * applications approved on this site are checked without it.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		return WPCPM_Settings::is_connected();
	}

	/**
	 * Always ready: the applications approved on this site are checked, and made mentors, without the
	 * Airtable connection (1.122.33). What is not checked without it, Airtable's mentors, is said by
	 * the status line and the screen's notice.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}

	/**
	 * Hooks.
	 */
	public function boot() {
		WPCPM_Mentor_Checker_Runner::register_cron();
		add_action( WPCPM_Mentor_Checker_Slack::RETRY_HOOK, array( 'WPCPM_Mentor_Checker_Slack', 'flush' ) );

		add_action( 'admin_post_' . WPCPM_Mentor_Checker_Press::ACTION, array( 'WPCPM_Mentor_Checker_Press', 'handle_make' ) );
		add_action( 'admin_post_wpcpm_checker_clear_results', array( $this, 'handle_clear_results' ) );

		add_action( 'wp_ajax_wpcpm_checker_start_run', array( $this, 'ajax_start_run' ) );
		add_action( 'wp_ajax_wpcpm_checker_process_batch', array( $this, 'ajax_process_batch' ) );
	}

	/**
	 * Deactivation: drop the daily schedule, a waiting try of the daily check and a waiting retry of the Slack message.
	 */
	public function deactivate() {
		WPCPM_Mentor_Checker_Runner::unschedule();
		wp_clear_scheduled_hook( WPCPM_Mentor_Checker_Slack::RETRY_HOOK );
	}

	/**
	 * Uninstall: drop stored results, the record of the daily runs, the lock of a check that died, cached profile reads and
	 * what the Slack message keeps.
	 */
	public function uninstall() {
		WPCPM_Mentor_Checker_Runner::clear_last_run();
		delete_option( WPCPM_Mentor_Checker_Runner::LOCK );
		WPCPM_Mentor_Checker_Profile::flush_cache();
		WPCPM_Mentor_Checker_Slack::forget();
		// Before the schedule goes, which would otherwise write in the record that the daily runs stop.
		delete_option( WPCPM_Mentor_Checker_Runner::DAILY_KEY );
		WPCPM_Mentor_Checker_Runner::unschedule();
	}

	/**
	 * A status line for the Tools screen: what is not checked, while Airtable is not connected, and
	 * otherwise the last run. The tool is ready all the same (`is_ready()`), so the screen prints the
	 * line as the words it is, not as a warning.
	 *
	 * @return string
	 */
	public function status_line() {
		// What is not checked comes before when it last ran: Airtable's mentors are not read without it. Nothing is
		// left unchecked once the site keeps the record, connection or none.
		if ( ! self::site_mode() && ! self::is_configured() ) {
			return __( 'Airtable is not connected: the applications approved on this site are checked, and Airtable\'s mentors are not.', 'wpcredits-program-manager' );
		}

		$run = self::shown_run();

		if ( empty( $run['started'] ) ) {
			return __( 'Never run.', 'wpcredits-program-manager' );
		}

		$summary = WPCPM_Mentor_Checker_Runner::summarize( isset( $run['rows'] ) ? $run['rows'] : array() );

		if ( $summary['waiting'] > 0 ) {
			return sprintf(
				/* translators: 1: human-readable time difference, 2: number checked, 3: number awaiting promotion, 4: number of applications waiting for Make mentors from applications to be switched on. */
				__( 'Last run %1$s ago: %2$s checked, %3$s awaiting promotion, %4$s waiting for Make mentors from applications.', 'wpcredits-program-manager' ),
				human_time_diff( (int) $run['started'], time() ),
				number_format_i18n( $summary['checked'] ),
				number_format_i18n( $summary['eligible'] ),
				number_format_i18n( $summary['waiting'] )
			);
		}

		return sprintf(
			/* translators: 1: human-readable time difference, 2: number checked, 3: number awaiting promotion. */
			__( 'Last run %1$s ago: %2$s checked, %3$s awaiting promotion.', 'wpcredits-program-manager' ),
			human_time_diff( (int) $run['started'], time() ),
			number_format_i18n( $summary['checked'] ),
			number_format_i18n( $summary['eligible'] )
		);
	}

	/**
	 * Discard the stored results of the last run.
	 */
	public function handle_clear_results() {
		self::verify_request( 'wpcpm_checker_clear_results' );

		// A check at work writes into them: it would go on with nowhere to say whom it made a mentor.
		if ( WPCPM_Mentor_Checker_Runner::running() > 0 ) {
			WPCPM_Mentor_Checker_Press::back( 'error', __( 'Nothing was cleared: a check is running. Clear the results when it is finished.', 'wpcredits-program-manager' ) );
		}

		WPCPM_Mentor_Checker_Runner::clear_last_run();
		WPCPM_Mentor_Checker_Press::back( 'success', __( 'The results are cleared.', 'wpcredits-program-manager' ) );
	}

	/**
	 * AJAX: build the queue of mentors to check, the applications approved on this site first.
	 *
	 * A run started here only reads, whatever is posted with it: mentors are made by a press for the people selected
	 * (`make()`), and by the daily check. So it starts while the record is frozen for the move too. The answer says how
	 * many there are to check and names nobody; what Airtable refused is kept with the run, and the page says it.
	 * The run reads anew every profile that was not complete at the last reading.
	 */
	public function ajax_start_run() {
		$this->verify_ajax();

		$runner = new WPCPM_Mentor_Checker_Runner();
		$start  = $runner->start( false, WPCPM_Mentor_Checker_Runner::BY_PERSON );

		if ( is_wp_error( $start ) ) {
			wp_send_json_error( array( 'message' => $start->get_error_message() ) );
		}

		wp_send_json_success( array_intersect_key( $start, array_flip( array( 'run_id', 'total' ) ) ) );
	}

	/**
	 * AJAX: check one batch of mentors. The answer is how far the run came and what this batch found, in numbers: the
	 * lists are drawn by the page that opens when the run is finished, with the sentence kept here.
	 */
	public function ajax_process_batch() {
		$this->verify_ajax();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_ajax().
		// Not sanitize_key(): it lower-cases, which would no longer match the run ID
		// the queue was stored under. Stripping to the alphanumerics is the sanitizer here -
		// phpcs does not recognize preg_replace() as one, hence the annotation.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by the preg_replace() on this line.
		$run_id = isset( $_POST['run_id'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_POST['run_id'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? (int) $_POST['offset'] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $run_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing run identifier.', 'wpcredits-program-manager' ) ) );
		}

		$runner = new WPCPM_Mentor_Checker_Runner();
		$batch  = $runner->process_batch( $run_id, $offset );

		if ( is_wp_error( $batch ) ) {
			wp_send_json_error( array( 'message' => $batch->get_error_message() ) );
		}

		$found = WPCPM_Mentor_Checker_Runner::summarize( $batch['rows'] );

		if ( $batch['done'] ) {
			WPCPM_Mentor_Checker_Press::said_finished();
		}

		wp_send_json_success(
			array(
				'next_offset' => $batch['next_offset'],
				'total'       => $batch['total'],
				'done'        => $batch['done'],
				'completed'   => $found['completed'],
				'unread'      => $found['problems'],
			)
		);
	}

	/**
	 * Make mentors of the people a press is for, each profile read again first (`verify_and_promote()`).
	 *
	 * A row that cannot be checked again, an application that has left the selected state since the run or a record
	 * Airtable will not give back, comes back failed with the reason, and is kept so in the run, so the page says it.
	 * An applicant somebody else made a mentor meanwhile has not failed: `skipped`, or `busy` while that is under way.
	 * Whoever the freeze refuses, or the time does not reach, is given back as left to do: nothing about them changed.
	 *
	 * @param string[] $ids     The rows' keys. The caller has checked that the last run left each of them ready.
	 * @param float    $seconds How long the press may take. One person is done whatever it is, so every press gets on.
	 * @return array `rows` (as they are now), `left` (the keys not done) and `why` (the freeze's line, or '').
	 */
	public static function make( array $ids, $seconds = 20.0 ) {
		$runner = new WPCPM_Mentor_Checker_Runner();
		$last   = array_column( (array) ( self::shown_run()['rows'] ?? array() ), null, 'record_id' );
		$until  = microtime( true ) + (float) $seconds;

		// Everyone of the press in one batch, so the views are rebuilt once for it.
		$done = WPCPM_Mentor_Checker_Runner::rebuilt_once(
			static function () use ( $runner, $ids, $last, $until ) {
				$done = array(
					'rows' => array(),
					'left' => array(),
					'why'  => '',
				);

				foreach ( $ids as $id ) {
					// The freeze's own row before each person: this request read the freeze before the press, and one
					// begun since refuses this person and everyone after, as `verify_and_promote()` refuses one.
					if ( '' === $done['why'] && WPCPM_Mentor_Checker_Runner::frozen_fresh() ) {
						$done['why'] = WPCPM_Mentor_Checker_Runner::frozen_refusal()->get_error_message();
					}

					if ( '' !== $done['why'] || ( array() !== $done['rows'] && microtime( true ) >= $until ) ) {
						$done['left'][] = $id;
						continue;
					}

					$row = $runner->verify_and_promote( $id );

					if ( is_wp_error( $row ) && 'wpcpm_people_frozen' === $row->get_error_code() ) {
						$done['why']    = $row->get_error_message();
						$done['left'][] = $id;
						continue;
					}

					if ( is_wp_error( $row ) ) {
						$row = array(
							'record_id'   => $id,
							'action'      => 'wpcpm_checker_mentor_already' === $row->get_error_code() ? 'skipped' : 'failed',
							'action_note' => $row->get_error_message(),
						) + self::normalize_row( (array) ( $last[ $id ] ?? array() ) );
						$runner->update_stored_row( $row );
					}

					$done['rows'][] = self::normalize_row( $row );
				}

				return $done;
			}
		);

		// One message naming everyone this press moved, not one per mentor.
		WPCPM_Mentor_Checker_Slack::flush();

		return $done;
	}

	/**
	 * The right, the method and the nonce of a press on the page. It changes something, so it is refused from an address,
	 * which can be followed or read ahead.
	 *
	 * @param string $action Nonce action.
	 */
	public static function verify_request( $action ) {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		if ( ! self::is_post() ) {
			wp_die( esc_html__( 'Use the buttons on the Mentor Status Checker page.', 'wpcredits-program-manager' ), 405 );
		}

		check_admin_referer( $action );
	}

	/**
	 * The same for the script's calls. A page opened too long ago, or before the page moved, is told to load again.
	 */
	private function verify_ajax() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ) ), 403 );
		}

		if ( ! self::is_post() ) {
			wp_send_json_error( array( 'message' => __( 'Use the buttons on the Mentor Status Checker page.', 'wpcredits-program-manager' ) ), 405 );
		}

		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'This page was opened before the site was updated, or too long ago. Load it again, then start the check.', 'wpcredits-program-manager' ) ), 403 );
		}
	}

	/**
	 * Whether the request is a form or a call of the page, not an address.
	 *
	 * @return bool
	 */
	private static function is_post(): bool {
		return 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' );
	}

	/**
	 * Fill in any keys a result row is missing.
	 *
	 * Rows come from two places - a press that makes mentors, and the stored log
	 * of an earlier run - so nothing downstream should assume a complete shape.
	 *
	 * @param array $row Result row.
	 * @return array
	 */
	public static function normalize_row( array $row ) {
		return wp_parse_args(
			$row,
			array(
				'record_id'   => '',
				'name'        => '',
				'profile'     => '',
				'username'    => '',
				'status'      => '',
				'completed'   => false,
				'state'       => 'error',
				'message'     => '',
				'timestamp'   => 0,
				'pages'       => 0,
				'cached'      => false,
				'action'      => 'none',
				'action_note' => '',
			)
		);
	}

	/**
	 * Whether the plugin this tool replaces is still active.
	 *
	 * Both would schedule their own automatic check and scrape the same profiles, so
	 * it is worth saying out loud rather than letting the work silently double.
	 *
	 * @return bool
	 */
	public static function standalone_plugin_is_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'credits-program-mentor-checker/credits-program-mentor-checker.php' );
	}

	/**
	 * Whether wp-admin lists the tool: only while the Administrator Dashboard has no page to hold it.
	 *
	 * @return bool
	 */
	public function listed() {
		return ! WPCPM_Admin_Redirects::checker_moved();
	}

	/**
	 * Render the tool's screen: the dashboard's own page, drawn in wp-admin while the dashboard has none.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to manage the program.', 'wpcredits-program-manager' ), 403 );
		}

		echo '<div class="wrap wpcpm-wrap wpcpm-wrap--checker">';
		WPCPM_Mentor_Checker_View::render( array( 'page_name' => '<h1 class="screen-reader-text">' . esc_html( $this->label() ) . '</h1>' ) );
		echo '</div>';
	}
}
